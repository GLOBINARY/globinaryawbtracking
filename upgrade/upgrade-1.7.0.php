<?php
/**
 * 1.7.0: front-office address helpers (both opt-in, off by default):
 * - județ + localitate picker fed by the DPD nomenclator, with the picked DPD site stored per address;
 * - phone normalisation/validation (10 digits, starting with 0).
 */
if (!defined('_PS_VERSION_')) {
    exit;
}

function upgrade_module_1_7_0($module)
{
    $ok = Db::getInstance()->execute('CREATE TABLE IF NOT EXISTS `' . _DB_PREFIX_ . 'globinary_awb_address_site` (
        `id_address` INT(10) UNSIGNED NOT NULL,
        `dpd_site_id` BIGINT(20) NOT NULL,
        `date_upd` DATETIME NOT NULL,
        PRIMARY KEY (`id_address`)
    ) ENGINE=' . _MYSQL_ENGINE_ . ' DEFAULT CHARSET=utf8;');

    if (Configuration::get(Globinaryawbtracking::FO_PICKER_KEY) === false) {
        Configuration::updateValue(Globinaryawbtracking::FO_PICKER_KEY, false);
    }
    if (Configuration::get(Globinaryawbtracking::FO_PHONE_KEY) === false) {
        Configuration::updateValue(Globinaryawbtracking::FO_PHONE_KEY, false);
    }

    return $ok && $module->registerHook(Globinaryawbtracking::FO_HOOKS);
}
