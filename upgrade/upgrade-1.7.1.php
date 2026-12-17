<?php
/**
 * 1.7.1: back-office AWB ajax moves from a public front controller (shop-wide token only) to
 * AdminGlobinaryAwbAjaxController, which requires a logged-in employee and an admin token.
 */
if (!defined('_PS_VERSION_')) {
    exit;
}

function upgrade_module_1_7_1($module)
{
    return $module->installBoAjaxTab();
}
