<?php

if (!defined('_PS_VERSION_')) {
    exit;
}

function upgrade_module_1_1_0($module)
{
    $dir = _PS_MODULE_DIR_ . $module->name . '/';

    // This file blocked the CSS and JS of the module itself
    $files = ['.htaccess', 'config_es.xml', 'sql/install.php', 'sql/uninstall.php', 'sql/index.php'];
    foreach ($files as $file) {
        if (is_file($dir . $file)) {
            @unlink($dir . $file);
        }
    }
    if (is_dir($dir . 'sql')) {
        @rmdir($dir . 'sql');
    }

    $module->saveMissingSettings();

    // The options now go in the page head
    $module->unregisterHook('displayTop');

    return (bool) $module->registerHook('displayHeader');
}
