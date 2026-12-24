<?php

if (!defined('_PS_VERSION_')) {
    exit;
}

function upgrade_module_1_2_0($module)
{
    // The texts of the banner are now written in each language
    $done = $module->copyTextsToLanguages();

    // Notice of new versions on the dashboard
    return $done && (bool) $module->registerHook('displayDashboardTop');
}
