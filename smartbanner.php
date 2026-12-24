<?php
/**
 * Smart Banner for PrestaShop, based on smartbanner.js by Ain Tohvri and contributors.
 *
 * @author    Jose Manuel Pedraja - SurMod
 * @license   https://www.gnu.org/licenses/gpl-3.0.html GNU General Public License v3.0
 */

if (!defined('_PS_VERSION_')) {
    exit;
}

require_once __DIR__ . '/classes/SmartBannerUpdater.php';

class SmartBanner extends Module
{
    /** The texts the customers read: one per language */
    const LANG_KEYS = [
        'SMARTBANNER_TITLE',
        'SMARTBANNER_AUTHOR',
        'SMARTBANNER_PRICE',
        'SMARTBANNER_PRICE_SUFFIX_APPLE',
        'SMARTBANNER_PRICE_SUFFIX_GOOGLE',
        'SMARTBANNER_BUTTON',
        'SMARTBANNER_BUTTON_APPLE',
        'SMARTBANNER_BUTTON_GOOGLE',
        'SMARTBANNER_CLOSE_LABEL',
    ];

    public function __construct()
    {
        $this->name = 'smartbanner';
        $this->tab = 'front_office_features';
        $this->version = '1.2.0';
        $this->author = 'Jose Manuel Pedraja';
        $this->need_instance = 0;
        $this->ps_versions_compliancy = ['min' => '8.0.0', 'max' => _PS_VERSION_];
        $this->bootstrap = true;

        parent::__construct();

        $this->displayName = $this->l('Smart Banner');
        $this->description = $this->l('Customisable smart app banner for iOS and Android.');

        $this->confirmUninstall = $this->l('Are you sure you want to uninstall?');
    }

    /**
     * Every setting of the module with its default value.
     *
     * @param string|null $iso language of the texts, the one of the employee by default
     */
    public function getDefaults($iso = null)
    {
        $texts = $this->getTranslations($iso);

        return [
            'SMARTBANNER_TITLE' => (string) Configuration::get('PS_SHOP_NAME'),
            'SMARTBANNER_AUTHOR' => (string) Configuration::get('PS_SHOP_NAME'),
            'SMARTBANNER_PRICE' => $texts['Free'],
            'SMARTBANNER_PRICE_SUFFIX_APPLE' => $texts['- On the App Store'],
            'SMARTBANNER_PRICE_SUFFIX_GOOGLE' => $texts['- On Google Play'],
            'SMARTBANNER_ICON_APPLE' => '',
            'SMARTBANNER_ICON_GOOGLE' => '',
            'SMARTBANNER_BUTTON' => $texts['View'],
            'SMARTBANNER_BUTTON_APPLE' => '',
            'SMARTBANNER_BUTTON_GOOGLE' => '',
            'SMARTBANNER_URL_APPLE' => '',
            'SMARTBANNER_URL_GOOGLE' => '',
            'SMARTBANNER_PLATFORMS' => 'android,ios',
            'SMARTBANNER_CLOSE_LABEL' => $texts['Close'],
            'SMARTBANNER_HIDE_TTL' => '',
            'SMARTBANNER_HIDE_PATH' => '',
            'SMARTBANNER_DISABLE_POSITIONING' => '0',
            'SMARTBANNER_USER_AGENT_REGEX' => '',
        ];
    }

    /**
     * The default texts in a language. The translation function of PrestaShop
     * mixes them up when several languages are read in the same request.
     */
    protected function getTranslations($iso)
    {
        global $_MODULE;

        $texts = [
            'Free' => $this->l('Free'),
            '- On the App Store' => $this->l('- On the App Store'),
            '- On Google Play' => $this->l('- On Google Play'),
            'View' => $this->l('View'),
            'Close' => $this->l('Close'),
        ];
        if ($iso === null) {
            return $texts;
        }

        $before = $_MODULE;
        $_MODULE = [];
        $file = __DIR__ . '/translations/' . basename($iso) . '.php';
        if (is_file($file)) {
            include $file;
        }
        foreach (array_keys($texts) as $text) {
            $key = '<{smartbanner}prestashop>smartbanner_' . md5($text);
            $texts[$text] = isset($_MODULE[$key]) ? stripslashes($_MODULE[$key]) : $text;
        }
        $_MODULE = $before;

        return $texts;
    }

    public function install()
    {
        if (!parent::install() || !$this->registerHook(['displayHeader', 'displayDashboardTop'])) {
            return false;
        }

        $this->saveMissingSettings();

        return true;
    }

    /**
     * Gives a default value to the settings that were never saved.
     */
    public function saveMissingSettings()
    {
        $byLanguage = [];
        foreach (Language::getLanguages(false) as $language) {
            foreach ($this->getDefaults($language['iso_code']) as $key => $value) {
                $byLanguage[$key][(int) $language['id_lang']] = $value;
            }
        }

        foreach ($this->getDefaults() as $key => $value) {
            if (Configuration::get($key) === false && !Configuration::isLangKey($key)) {
                Configuration::updateValue($key, in_array($key, self::LANG_KEYS, true) ? $byLanguage[$key] : $value);
            }
        }
    }

    /**
     * Before version 1.2.0 there was one text for all the languages: it is copied to each one, in every shop.
     */
    public function copyTextsToLanguages()
    {
        $done = Db::getInstance()->execute(
            'INSERT INTO `' . _DB_PREFIX_ . 'configuration_lang` (`id_configuration`, `id_lang`, `value`, `date_upd`)
            SELECT c.`id_configuration`, l.`id_lang`, c.`value`, NOW()
            FROM `' . _DB_PREFIX_ . 'configuration` c
            CROSS JOIN `' . _DB_PREFIX_ . 'lang` l
            LEFT JOIN `' . _DB_PREFIX_ . 'configuration_lang` cl
                ON cl.`id_configuration` = c.`id_configuration` AND cl.`id_lang` = l.`id_lang`
            WHERE c.`name` IN (\'' . implode('\', \'', self::LANG_KEYS) . '\')
                AND c.`value` IS NOT NULL AND cl.`id_configuration` IS NULL'
        );
        Configuration::loadConfiguration();

        return $done;
    }

    public function uninstall()
    {
        foreach (array_keys($this->getDefaults()) as $key) {
            Configuration::deleteByName($key);
        }
        Configuration::deleteByName(SmartBannerUpdater::CACHE_KEY);

        return parent::uninstall();
    }

    public function getContent()
    {
        $output = $this->renderUpdate();
        if (Tools::isSubmit('submit' . $this->name)) {
            $errors = $this->validateForm();
            if ($errors) {
                $output .= $this->displayError($errors);
            } else {
                foreach (array_keys($this->getDefaults()) as $key) {
                    Configuration::updateValue($key, $this->getSubmitted($key));
                }
                $output .= $this->displayConfirmation($this->l('Settings updated'));
            }
        }

        if (!Configuration::get('SMARTBANNER_URL_APPLE') && !Configuration::get('SMARTBANNER_URL_GOOGLE')) {
            $output .= $this->displayWarning($this->l('The banner is shown once you enter the address of your app in the App Store, in Google Play or in both.'));
        }

        return $output . $this->renderForm();
    }

    /**
     * The notice of a new version, with the button that installs it.
     */
    protected function renderUpdate()
    {
        $updater = new SmartBannerUpdater($this);
        $page = $this->context->link->getAdminLink('AdminModules', true, [], ['configure' => $this->name]);

        if ($updater->isHalfDone() && $updater->isAllowed()) {
            try {
                $done = $updater->finish();
            } catch (Exception $e) {
                $done = false;
            }
            if (!$done) {
                return $this->displayError($this->l('The new version is copied but the update did not finish. Go to the module manager and press "Upgrade".'));
            }
            Tools::redirectAdmin($page . '&smartbanner_updated=1');
        }

        $output = Tools::getValue('smartbanner_updated')
            ? $this->displayConfirmation(sprintf($this->l('Updated to version %s'), $this->version))
            : '';

        if (Tools::isSubmit('smartbanner_update')) {
            try {
                $updater->copyFiles();
                Tools::redirectAdmin($page);
            } catch (RuntimeException $e) {
                $messages = [
                    'denied' => $this->l('Your employee account cannot install modules.'),
                    'none' => $this->l('There is no new version to install.'),
                    'download' => $this->l('The new version could not be downloaded. Try again later.'),
                    'check' => $this->l('The downloaded file is not the original one, so nothing was changed.'),
                    'files' => $this->l('The server does not allow writing in the module folder. Download the ZIP and upload it by hand.'),
                ];
                $output .= $this->displayError($messages[$e->getMessage()] ?? $messages['download']);
            }
        }

        $update = $updater->getUpdate();
        if (!$update) {
            return $output;
        }

        $this->context->smarty->assign([
            'update_title' => sprintf($this->l('Version %1$s is available. You have %2$s.'), $update['version'], $this->version),
            'update_action' => $page,
            'update_submit' => 'smartbanner_update',
            'update_button' => $update['sha256'] !== '' && $updater->isAllowed() ? $this->l('Update now') : '',
            'update_page' => $update['page'],
            'update_news' => $this->l('See what is new'),
        ]);

        return $output . $this->display(__FILE__, 'views/templates/admin/update.tpl');
    }

    /**
     * On the dashboard, only a line that leads to the module.
     */
    public function hookDisplayDashboardTop()
    {
        $controller = $this->context->controller;
        if (!$controller || $controller->controller_name !== 'AdminDashboard') {
            return '';
        }

        $updater = new SmartBannerUpdater($this);
        $update = $updater->isAllowed() ? $updater->getUpdate() : null;
        if (!$update) {
            return '';
        }

        $page = $this->context->link->getAdminLink('AdminModules', true, [], ['configure' => $this->name]);

        return '<div class="alert alert-info"><a href="' . Tools::safeOutput($page) . '">'
            . Tools::safeOutput($this->displayName . ': ' . sprintf($this->l('Version %1$s is available. You have %2$s.'), $update['version'], $this->version))
            . '</a></div>';
    }

    /**
     * @return string[]
     */
    protected function validateForm()
    {
        $errors = [];

        if ($this->getSubmitted('SMARTBANNER_TITLE')[(int) Configuration::get('PS_LANG_DEFAULT')] === '') {
            $errors[] = $this->l('The title is required.');
        }

        foreach (['SMARTBANNER_URL_APPLE', 'SMARTBANNER_URL_GOOGLE', 'SMARTBANNER_ICON_APPLE', 'SMARTBANNER_ICON_GOOGLE'] as $key) {
            $value = trim((string) Tools::getValue($key));
            if ($value !== '' && !preg_match('#^(https?:)?//|^/#i', $value)) {
                $errors[] = sprintf($this->l('This address is not valid: %s'), Tools::safeOutput($value));
            }
        }

        $ttl = trim((string) Tools::getValue('SMARTBANNER_HIDE_TTL'));
        if ($ttl !== '' && !ctype_digit($ttl)) {
            $errors[] = $this->l('The time it stays hidden must be a number.');
        }

        return $errors;
    }

    /**
     * What the form sends: a text, or one per language.
     *
     * @return string|string[]
     */
    protected function getSubmitted($key)
    {
        if (!in_array($key, self::LANG_KEYS, true)) {
            return trim((string) Tools::getValue($key));
        }

        $values = [];
        foreach (Language::getIDs(false) as $id) {
            $values[(int) $id] = trim((string) Tools::getValue($key . '_' . (int) $id, Configuration::get($key, $id)));
        }

        return $values;
    }

    protected function renderForm()
    {
        $fields_form = [
            'form' => [
                'legend' => [
                    'title' => $this->l('Settings'),
                    'icon' => 'icon-cogs',
                ],
                'input' => [
                    [
                        'type' => 'text',
                        'label' => $this->l('Title'),
                        'name' => 'SMARTBANNER_TITLE',
                        'required' => true,
                        'desc' => $this->l('The texts can be different in each language. Leave one empty to use the one of the default language.'),
                    ],
                    [
                        'type' => 'text',
                        'label' => $this->l('Author'),
                        'name' => 'SMARTBANNER_AUTHOR',
                    ],
                    [
                        'type' => 'text',
                        'label' => $this->l('Price'),
                        'name' => 'SMARTBANNER_PRICE',
                    ],
                    [
                        'type' => 'text',
                        'label' => $this->l('Price Suffix (Apple)'),
                        'name' => 'SMARTBANNER_PRICE_SUFFIX_APPLE',
                    ],
                    [
                        'type' => 'text',
                        'label' => $this->l('Price Suffix (Google)'),
                        'name' => 'SMARTBANNER_PRICE_SUFFIX_GOOGLE',
                    ],
                    [
                        'type' => 'text',
                        'label' => $this->l('Apple Icon URL'),
                        'name' => 'SMARTBANNER_ICON_APPLE',
                        'desc' => $this->l('Leave it empty to use the logo of the shop.'),
                    ],
                    [
                        'type' => 'text',
                        'label' => $this->l('Google Icon URL'),
                        'name' => 'SMARTBANNER_ICON_GOOGLE',
                        'desc' => $this->l('Leave it empty to use the logo of the shop.'),
                    ],
                    [
                        'type' => 'text',
                        'label' => $this->l('Button Text'),
                        'name' => 'SMARTBANNER_BUTTON',
                    ],
                    [
                        'type' => 'text',
                        'label' => $this->l('Button Text (Apple)'),
                        'name' => 'SMARTBANNER_BUTTON_APPLE',
                    ],
                    [
                        'type' => 'text',
                        'label' => $this->l('Button Text (Google)'),
                        'name' => 'SMARTBANNER_BUTTON_GOOGLE',
                    ],
                    [
                        'type' => 'text',
                        'label' => $this->l('Apple URL'),
                        'name' => 'SMARTBANNER_URL_APPLE',
                        'desc' => $this->l('For example: https://apps.apple.com/app/id123456789'),
                    ],
                    [
                        'type' => 'text',
                        'label' => $this->l('Google URL'),
                        'name' => 'SMARTBANNER_URL_GOOGLE',
                        'desc' => $this->l('For example: https://play.google.com/store/apps/details?id=com.example.app'),
                    ],
                    [
                        'type' => 'text',
                        'label' => $this->l('Enabled Platforms'),
                        'name' => 'SMARTBANNER_PLATFORMS',
                        'desc' => $this->l('Comma-separated list: android,ios'),
                    ],
                    [
                        'type' => 'text',
                        'label' => $this->l('Close Label Text'),
                        'name' => 'SMARTBANNER_CLOSE_LABEL',
                    ],
                    [
                        'type' => 'text',
                        'label' => $this->l('Hide TTL (milliseconds)'),
                        'name' => 'SMARTBANNER_HIDE_TTL',
                        'desc' => $this->l('How long the banner stays hidden after closing it. One day is 86400000. Empty: until the browser is closed.'),
                    ],
                    [
                        'type' => 'text',
                        'label' => $this->l('Hide Path'),
                        'name' => 'SMARTBANNER_HIDE_PATH',
                    ],
                    [
                        'type' => 'switch',
                        'label' => $this->l('Disable Positioning'),
                        'name' => 'SMARTBANNER_DISABLE_POSITIONING',
                        'values' => [
                            [
                                'id' => 'active_on',
                                'value' => 1,
                                'label' => $this->l('Enabled')
                            ],
                            [
                                'id' => 'active_off',
                                'value' => 0,
                                'label' => $this->l('Disabled')
                            ]
                        ]
                    ],
                    [
                        'type' => 'text',
                        'label' => $this->l('User Agent Regex'),
                        'name' => 'SMARTBANNER_USER_AGENT_REGEX',
                    ],
                ],
                'submit' => [
                    'title' => $this->l('Save'),
                    'class' => 'btn btn-default pull-right',
                ]
            ],
        ];

        $helper = new HelperForm();
        $helper->module = $this;
        $helper->name_controller = $this->name;
        $helper->token = Tools::getAdminTokenLite('AdminModules');
        $helper->currentIndex = AdminController::$currentIndex . '&configure=' . $this->name;
        $helper->default_form_language = (int) Configuration::get('PS_LANG_DEFAULT');
        $helper->allow_employee_form_lang = Configuration::get('PS_BO_ALLOW_EMPLOYEE_FORM_LANG') ? Configuration::get('PS_BO_ALLOW_EMPLOYEE_FORM_LANG') : 0;
        $helper->title = $this->displayName;
        $helper->submit_action = 'submit' . $this->name;

        $helper->languages = $this->context->controller->getLanguages();
        $helper->id_language = $this->context->language->id;

        foreach ($fields_form['form']['input'] as &$input) {
            $input['lang'] = in_array($input['name'], self::LANG_KEYS, true);
            $helper->fields_value[$input['name']] = $input['lang']
                ? $this->getSubmitted($input['name'])
                : Tools::getValue($input['name'], Configuration::get($input['name']));
        }
        unset($input);

        return $helper->generateForm([$fields_form]);
    }

    public function hookDisplayHeader($params)
    {
        $options = $this->getBannerOptions();
        if (!$options) {
            return '';
        }

        $this->context->controller->registerStylesheet(
            'modules-smartbanner',
            'modules/' . $this->name . '/views/css/smartbanner.css',
            ['media' => 'all', 'priority' => 150]
        );
        $this->context->controller->registerJavascript(
            'modules-smartbanner',
            'modules/' . $this->name . '/views/js/smartbanner.js',
            ['position' => 'bottom', 'priority' => 150]
        );

        $this->context->smarty->assign('smartbanner_options', $options);

        return $this->display(__FILE__, 'views/templates/hook/smartbanner.tpl');
    }

    /**
     * Options for smartbanner.js, or an empty array when there is no app to show.
     */
    protected function getBannerOptions()
    {
        $c = [];
        foreach (array_keys($this->getDefaults()) as $key) {
            $c[$key] = trim((string) Configuration::get($key, $this->context->language->id));
            if ($c[$key] === '' && in_array($key, self::LANG_KEYS, true)) {
                $c[$key] = trim((string) Configuration::get($key, Configuration::get('PS_LANG_DEFAULT')));
            }
        }

        // Only the platforms that are enabled and have an address
        $wanted = array_filter(array_map('trim', explode(',', strtolower($c['SMARTBANNER_PLATFORMS'] ?: 'android,ios'))));
        $urls = ['android' => $c['SMARTBANNER_URL_GOOGLE'], 'ios' => $c['SMARTBANNER_URL_APPLE']];
        $platforms = [];
        foreach ($urls as $platform => $url) {
            if ($url !== '' && in_array($platform, $wanted, true)) {
                $platforms[] = $platform;
            }
        }
        if (!$platforms) {
            return [];
        }

        $icon = $c['SMARTBANNER_ICON_APPLE'] ?: ($c['SMARTBANNER_ICON_GOOGLE'] ?: $this->getShopIcon());

        // smartbanner.js prints "undefined" when one of these is missing
        $options = [
            'title' => $c['SMARTBANNER_TITLE'] ?: (string) Configuration::get('PS_SHOP_NAME'),
            'author' => $c['SMARTBANNER_AUTHOR'] ?: ' ',
            'price' => $c['SMARTBANNER_PRICE'] ?: ' ',
            'price-suffix-apple' => $this->withSpace($c['SMARTBANNER_PRICE_SUFFIX_APPLE']),
            'price-suffix-google' => $this->withSpace($c['SMARTBANNER_PRICE_SUFFIX_GOOGLE']),
            'icon-apple' => $c['SMARTBANNER_ICON_APPLE'] ?: $icon,
            'icon-google' => $c['SMARTBANNER_ICON_GOOGLE'] ?: $icon,
            'button' => $c['SMARTBANNER_BUTTON'] ?: $this->l('View'),
            'button-apple' => $c['SMARTBANNER_BUTTON_APPLE'],
            'button-google' => $c['SMARTBANNER_BUTTON_GOOGLE'],
            'button-url-apple' => $c['SMARTBANNER_URL_APPLE'],
            'button-url-google' => $c['SMARTBANNER_URL_GOOGLE'],
            'enabled-platforms' => implode(',', $platforms),
            'close-label' => $c['SMARTBANNER_CLOSE_LABEL'] ?: $this->l('Close'),
            'hide-ttl' => $c['SMARTBANNER_HIDE_TTL'],
            'hide-path' => $c['SMARTBANNER_HIDE_PATH'],
            'disable-positioning' => $c['SMARTBANNER_DISABLE_POSITIONING'] ? 'true' : '',
            'include-user-agent-regex' => $c['SMARTBANNER_USER_AGENT_REGEX'],
        ];

        return array_filter($options, function ($value) {
            return $value !== '';
        });
    }

    protected function withSpace($suffix)
    {
        return $suffix === '' ? '' : ' ' . $suffix;
    }

    protected function getShopIcon()
    {
        $logo = (string) Configuration::get('PS_LOGO');

        return $logo === '' ? '' : $this->context->link->getMediaLink(_PS_IMG_ . $logo);
    }
}
