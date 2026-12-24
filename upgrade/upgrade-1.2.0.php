<?php

if (!defined('_PS_VERSION_')) {
    exit;
}

function upgrade_module_1_2_0($module)
{
    // Notice of new versions on the dashboard
    return (bool) $module->registerHook('displayDashboardTop');
}
