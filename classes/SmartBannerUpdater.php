<?php
/**
 * Tells when there is a new version on GitHub and installs it from the back office.
 *
 * Two steps on purpose: the first request copies the new files and the second one, already
 * running the new code, lets PrestaShop run the upgrade scripts.
 *
 * @author    Jose Manuel Pedraja - SurMod
 * @license   https://www.gnu.org/licenses/gpl-3.0.html GNU General Public License v3.0
 */

if (!defined('_PS_VERSION_')) {
    exit;
}

class SmartBannerUpdater
{
    const API_URL = 'https://api.github.com/repos/SurMod/smartbanner/releases/latest';
    const DOWNLOAD_URL = 'https://github.com/SurMod/smartbanner/releases/download/';
    const PAGE_URL = 'https://github.com/SurMod/smartbanner/releases/tag/';
    const CACHE_KEY = 'SMARTBANNER_UPDATE_CHECK';
    const MAX_SIZE = 20971520;

    /** @var Module */
    private $module;

    public function __construct(Module $module)
    {
        $this->module = $module;
    }

    /**
     * The new version, or null when the module is up to date or GitHub does not answer.
     *
     * @return array|null version, page, zip, sha256
     */
    public function getUpdate()
    {
        $cache = json_decode((string) Configuration::getGlobalValue(self::CACHE_KEY), true);
        if (!is_array($cache) || (int) ($cache['next'] ?? 0) < time()) {
            $cache = $this->ask();
            Configuration::updateGlobalValue(self::CACHE_KEY, json_encode($cache));
        }

        $version = (string) ($cache['version'] ?? '');

        return $version !== '' && version_compare($version, $this->module->version, '>') ? $cache : null;
    }

    /**
     * Only the employees who may install modules.
     */
    public function isAllowed()
    {
        $employee = Context::getContext()->employee;

        return Validate::isLoadedObject($employee) && $employee->can('add', 'AdminModulessf');
    }

    /**
     * The files are already new but PrestaShop has not run the upgrade scripts yet.
     */
    public function isHalfDone()
    {
        $installed = (string) Db::getInstance()->getValue(
            'SELECT `version` FROM `' . _DB_PREFIX_ . 'module` WHERE `name` = \'' . pSQL($this->module->name) . '\'',
            false
        );

        return $installed !== '' && version_compare($installed, $this->module->version, '<');
    }

    /**
     * Step 1: downloads the new version, checks it and copies its files.
     *
     * @throws RuntimeException with one of the codes: denied, none, download, check, files
     */
    public function copyFiles()
    {
        if (!$this->isAllowed()) {
            throw new RuntimeException('denied');
        }

        $update = $this->getUpdate();
        if (!$update || $update['zip'] === '' || $update['sha256'] === '') {
            throw new RuntimeException('none');
        }

        $file = tempnam(_PS_CACHE_DIR_, 'mod');
        if ($file === false) {
            throw new RuntimeException('files');
        }

        try {
            $content = $this->get($update['zip'], 60);
            if ($content === null || file_put_contents($file, $content) === false) {
                throw new RuntimeException('download');
            }
            if (!hash_equals($update['sha256'], hash_file('sha256', $file))) {
                throw new RuntimeException('check');
            }
            $this->extract($file);
        } finally {
            @unlink($file);
        }
    }

    /**
     * Step 2: PrestaShop runs the upgrade scripts and notes down the new version.
     *
     * @return bool
     */
    public function finish()
    {
        return $this->isAllowed()
            && \PrestaShop\PrestaShop\Core\Addon\Module\ModuleManagerBuilder::getInstance()->build()->upgrade($this->module->name);
    }

    private function extract($file)
    {
        $name = $this->module->name;
        $zip = new ZipArchive();
        if ($zip->open($file) !== true) {
            throw new RuntimeException('check');
        }

        $php = [];
        $main = false;
        for ($i = 0; $i < $zip->numFiles; ++$i) {
            $entry = (string) $zip->getNameIndex($i);
            if (strpos($entry, $name . '/') !== 0 || strpos($entry, '..') !== false || strpos($entry, '\\') !== false) {
                $zip->close();
                throw new RuntimeException('check');
            }
            $main = $main || $entry === $name . '/' . $name . '.php';
            $path = _PS_MODULE_DIR_ . $entry;
            if (file_exists($path) && !is_writable($path)) {
                $zip->close();
                throw new RuntimeException('files');
            }
            if (substr($entry, -4) === '.php') {
                $php[] = $path;
            }
        }

        $done = $main && $zip->extractTo(_PS_MODULE_DIR_);
        $zip->close();
        if (!$main) {
            throw new RuntimeException('check');
        }
        if (!$done) {
            throw new RuntimeException('files');
        }

        // Otherwise the next request could still run the old code
        clearstatcache();
        if (function_exists('opcache_invalidate')) {
            foreach ($php as $path) {
                @opcache_invalidate($path, true);
            }
        }
    }

    /**
     * Once a day, or again in an hour when GitHub fails.
     */
    private function ask()
    {
        $found = ['next' => time() + 3600, 'version' => '', 'page' => '', 'zip' => '', 'sha256' => ''];

        $release = json_decode((string) $this->get(self::API_URL, 5), true);
        $tag = is_array($release) ? (string) ($release['tag_name'] ?? '') : '';
        if (!preg_match('/^v?\d+(\.\d+)+$/', $tag)) {
            return $found;
        }

        $found['next'] = time() + 86400;
        $found['version'] = ltrim($tag, 'v');
        $found['page'] = self::PAGE_URL . $tag;

        foreach ((array) ($release['assets'] ?? []) as $asset) {
            $url = (string) ($asset['browser_download_url'] ?? '');
            if (($asset['name'] ?? '') === $this->module->name . '.zip' && strpos($url, self::DOWNLOAD_URL) === 0) {
                $found['zip'] = $url;
                if (preg_match('/^sha256:([0-9a-f]{64})$/', (string) ($asset['digest'] ?? ''), $match)) {
                    $found['sha256'] = $match[1];
                }
            }
        }

        return $found;
    }

    /**
     * @return string|null
     */
    private function get($url, $timeout)
    {
        $curl = curl_init($url);
        curl_setopt_array($curl, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_MAXREDIRS => 3,
            CURLOPT_PROTOCOLS => CURLPROTO_HTTPS,
            CURLOPT_REDIR_PROTOCOLS => CURLPROTO_HTTPS,
            CURLOPT_CONNECTTIMEOUT => 5,
            CURLOPT_TIMEOUT => $timeout,
            CURLOPT_USERAGENT => $this->module->name . '-prestashop',
            CURLOPT_NOPROGRESS => false,
            CURLOPT_PROGRESSFUNCTION => function ($curl, $total, $now) {
                return $now > self::MAX_SIZE ? 1 : 0;
            },
        ]);
        $body = curl_exec($curl);
        $ok = $body !== false && (int) curl_getinfo($curl, CURLINFO_HTTP_CODE) === 200;

        return $ok ? $body : null;
    }
}
