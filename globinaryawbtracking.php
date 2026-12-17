<?php
/**
 * 2007-2026 PrestaShop
 *
 * NOTICE OF LICENSE
 *
 * This source file is subject to the Academic Free License (AFL 3.0)
 * that is bundled with this package in the file LICENSE.txt.
 * It is also available through the world-wide-web at this URL:
 * http://opensource.org/licenses/afl-3.0.php
 */

if (!defined('_PS_VERSION_')) {
    exit;
}

class Globinaryawbtracking extends Module
{
    /** Front office: județ + localitate picker on the address forms (opt-in). */
    const FO_PICKER_KEY = 'GLOBINARYAWB_FO_LOCALITY_PICKER';
    /** Front office: phone must be 10 digits starting with 0, spaces etc. stripped (opt-in). */
    const FO_PHONE_KEY = 'GLOBINARYAWB_FO_PHONE_STRICT';
    /** Hidden address-form field carrying the DPD site id picked in the FO. */
    const FO_SITE_FIELD = 'gawb_dpd_site_id';

    /** Hooks used by the front-office address features (registered on install and in upgrade-1.7.0). */
    const FO_HOOKS = array(
        'actionFrontControllerSetMedia',
        'additionalCustomerAddressFields',
        'actionValidateCustomerAddressForm',
        'actionObjectAddressAddAfter',
        'actionObjectAddressUpdateAfter',
    );

    /** Hidden back-office tab behind the AWB ajax controller (employee login + admin token). */
    const BO_AJAX_TAB = 'AdminGlobinaryAwbAjax';

    protected $config_form = false;

    public function __construct()
    {
        $this->name = 'globinaryawbtracking';
        $this->tab = 'shipping_logistics';
        $this->version = '1.7.1';
        $this->author = 'Globinary';
        $this->need_instance = 0;
        $this->bootstrap = true;

        parent::__construct();

        $this->displayName = $this->l('GLOBINARY AWB România');
        $this->description = $this->l('AWB multi-curier, urmărire colete, sincronizare status și actualizare comenzi pentru România — gestionat integral în PrestaShop.');
        $this->confirmUninstall = $this->l('Sigur dorești să dezinstalezi modulul GLOBINARY AWB România?');
        $this->ps_versions_compliancy = array('min' => '8.0', 'max' => _PS_VERSION_);
    }

    public function install()
    {
        $prevHandler = set_error_handler(function ($errno, $errstr, $errfile, $errline) {
            if (strpos($errstr, 'Undefined array key') !== false) {
                Logger::addLog('[Globinary AWB] Warning during install: ' . $errstr . ' in ' . $errfile . ':' . $errline, 3);
                return true;
            }
            return false;
        }, E_WARNING);

        if (extension_loaded('curl') == false) {
            $this->_errors[] = $this->l('Extensia cURL trebuie activată pentru a instala acest modul.');
            if ($prevHandler !== null) {
                restore_error_handler();
            }
            return false;
        }

        Configuration::updateValue('GLOBINARYAWB_LIVE_MODE', false);
        Configuration::updateValue('GLOBINARYAWB_DPD_LIVE_USER', '');
        Configuration::updateValue('GLOBINARYAWB_DPD_LIVE_PASS', '');
        Configuration::updateValue('GLOBINARYAWB_DPD_TEST_USER', '');
        Configuration::updateValue('GLOBINARYAWB_DPD_TEST_PASS', '');
        Configuration::updateValue('GLOBINARYAWB_DPD_PICKUP_START', '15:00');
        Configuration::updateValue('GLOBINARYAWB_DPD_PICKUP_END', '15:30');
        Configuration::updateValue('GLOBINARYAWB_SHIPMENT_CONTENTS', '');
        Configuration::updateValue('GLOBINARYAWB_DPD_LAST_SYNC', '');
        Configuration::updateValue('GLOBINARYAWB_DPD_IMPORT_OK', false);
        Configuration::updateValue('GLOBINARYAWB_DPD_IMPORT_LAST_ERROR', '');
        Configuration::updateValue('GLOBINARYAWB_EMAIL_NOTIF', false);
        Configuration::updateValue('GLOBINARYAWB_ISSUE_ORDER_STATE', 0);
        Configuration::updateValue('GLOBINARYAWB_CRON_SKIP_ORDER_STATES', '');
        Configuration::updateValue('GLOBINARYAWB_CRON_LOOKBACK_DAYS', 30);
        Configuration::updateValue('GLOBINARYAWB_STATUS_HISTORY_TOKEN', Tools::passwdGen(32));
        Configuration::updateValue('GLOBINARYAWB_SMARTBILL_AUTO', false);
        Configuration::updateValue('GLOBINARYAWB_DSC_LIVE_USER', '');
        Configuration::updateValue('GLOBINARYAWB_DSC_LIVE_PASS', '');
        Configuration::updateValue('GLOBINARYAWB_DSC_TEST_USER', '');
        Configuration::updateValue('GLOBINARYAWB_DSC_TEST_PASS', '');
        Configuration::updateValue('GLOBINARYAWB_SAMEDAY_LIVE_USER', '');
        Configuration::updateValue('GLOBINARYAWB_SAMEDAY_LIVE_PASS', '');
        Configuration::updateValue('GLOBINARYAWB_SAMEDAY_TEST_USER', '');
        Configuration::updateValue('GLOBINARYAWB_SAMEDAY_TEST_PASS', '');
        Configuration::updateValue('GLOBINARYAWB_SAMEDAY_SERVICE_ID', '7');
        Configuration::updateValue('GLOBINARYAWB_SAMEDAY_PICKUP_POINT_ID', '');
        Configuration::updateValue('GLOBINARYAWB_SAMEDAY_CONTACT_PERSON_ID', '');
        Configuration::updateValue('GLOBINARYAWB_SAMEDAY_RETURN_LOCATION_ID', '');
        Configuration::updateValue('GLOBINARYAWB_SAMEDAY_TOKEN', '');
        Configuration::updateValue('GLOBINARYAWB_SAMEDAY_TOKEN_EXPIRES', '');
        Configuration::updateValue('GLOBINARYAWB_SAMEDAY_TEST_TOKEN', '');
        Configuration::updateValue('GLOBINARYAWB_SAMEDAY_TEST_TOKEN_EXPIRES', '');
        Configuration::updateValue('GLOBINARYAWB_SAMEDAY_IMPORT_OK', false);
        Configuration::updateValue('GLOBINARYAWB_SAMEDAY_IMPORT_LAST_ERROR', '');
        Configuration::updateValue('GLOBINARYAWB_SAMEDAY_LAST_SYNC', '');
        Configuration::updateValue(self::FO_PICKER_KEY, false);
        Configuration::updateValue(self::FO_PHONE_KEY, false);

        foreach ($this->getDpdStatusCodes() as $code => $label) {
            Configuration::updateValue($this->getDpdStatusConfigKey($code), '');
        }
        foreach ($this->getSamedayStatusCodes() as $code => $label) {
            Configuration::updateValue($this->getSamedayStatusConfigKey($code), '');
        }
        foreach ($this->getDscStatusCodes() as $code => $label) {
            Configuration::updateValue($this->getDscStatusConfigKey($code), '');
        }

        include(dirname(__FILE__) . '/sql/install.php');
        if (Db::getInstance()->getNumberError()) {
            $this->_errors[] = $this->l('Eroare la crearea tabelei: ') . Db::getInstance()->getMsgError();
            return false;
        }

        if (!$this->importDpdSitesFromCsv()) {
            Configuration::updateValue('GLOBINARYAWB_DPD_IMPORT_OK', false);
            Logger::addLog('[Globinary AWB] DPD localities import skipped during install. Manual sync remains available from module settings.', 2);
        } else {
            Configuration::updateValue('GLOBINARYAWB_DPD_IMPORT_OK', true);
            Configuration::updateValue('GLOBINARYAWB_DPD_LAST_SYNC', date('Y-m-d H:i:s'));
        }

        if (!$this->importSamedaySitesFromDb()) {
            Configuration::updateValue('GLOBINARYAWB_SAMEDAY_IMPORT_OK', false);
            Logger::addLog('[Globinary AWB] Sameday localities import skipped during install. Manual sync remains available from module settings.', 2);
        } else {
            Configuration::updateValue('GLOBINARYAWB_SAMEDAY_IMPORT_OK', true);
            Configuration::updateValue('GLOBINARYAWB_SAMEDAY_LAST_SYNC', date('Y-m-d H:i:s'));
        }

        $result = parent::install()
            && $this->registerHook('displayAdminOrderTabLink')
            && $this->registerHook('displayAdminOrderTabContent')
            && $this->registerHook('displayAdminOrderSide')
            && $this->registerHook(self::FO_HOOKS)
            && $this->installBoAjaxTab();

        if ($prevHandler !== null) {
            restore_error_handler();
        }

        return $result;
    }

    public function uninstall()
    {
        Configuration::deleteByName('GLOBINARYAWB_LIVE_MODE');
        Configuration::deleteByName('GLOBINARYAWB_DPD_LIVE_USER');
        Configuration::deleteByName('GLOBINARYAWB_DPD_LIVE_PASS');
        Configuration::deleteByName('GLOBINARYAWB_DPD_TEST_USER');
        Configuration::deleteByName('GLOBINARYAWB_DPD_TEST_PASS');
        Configuration::deleteByName('GLOBINARYAWB_DPD_PICKUP_START');
        Configuration::deleteByName('GLOBINARYAWB_DPD_PICKUP_END');
        Configuration::deleteByName('GLOBINARYAWB_SHIPMENT_CONTENTS');
        Configuration::deleteByName('GLOBINARYAWB_DPD_LAST_SYNC');
        Configuration::deleteByName('GLOBINARYAWB_DPD_IMPORT_OK');
        Configuration::deleteByName('GLOBINARYAWB_DPD_IMPORT_LAST_ERROR');
        Configuration::deleteByName('GLOBINARYAWB_EMAIL_NOTIF');
        Configuration::deleteByName('GLOBINARYAWB_ISSUE_ORDER_STATE');
        Configuration::deleteByName('GLOBINARYAWB_CRON_SKIP_ORDER_STATES');
        Configuration::deleteByName('GLOBINARYAWB_CRON_LOOKBACK_DAYS');
        Configuration::deleteByName('GLOBINARYAWB_STATUS_HISTORY_TOKEN');
        Configuration::deleteByName('GLOBINARYAWB_SMARTBILL_AUTO');
        Configuration::deleteByName('GLOBINARYAWB_DSC_LIVE_USER');
        Configuration::deleteByName('GLOBINARYAWB_DSC_LIVE_PASS');
        Configuration::deleteByName('GLOBINARYAWB_DSC_TEST_USER');
        Configuration::deleteByName('GLOBINARYAWB_DSC_TEST_PASS');
        Configuration::deleteByName('GLOBINARYAWB_SAMEDAY_LIVE_USER');
        Configuration::deleteByName('GLOBINARYAWB_SAMEDAY_LIVE_PASS');
        Configuration::deleteByName('GLOBINARYAWB_SAMEDAY_TEST_USER');
        Configuration::deleteByName('GLOBINARYAWB_SAMEDAY_TEST_PASS');
        Configuration::deleteByName('GLOBINARYAWB_SAMEDAY_SERVICE_ID');
        Configuration::deleteByName('GLOBINARYAWB_SAMEDAY_PICKUP_POINT_ID');
        Configuration::deleteByName('GLOBINARYAWB_SAMEDAY_CONTACT_PERSON_ID');
        Configuration::deleteByName('GLOBINARYAWB_SAMEDAY_RETURN_LOCATION_ID');
        Configuration::deleteByName('GLOBINARYAWB_SAMEDAY_TOKEN');
        Configuration::deleteByName('GLOBINARYAWB_SAMEDAY_TOKEN_EXPIRES');
        Configuration::deleteByName('GLOBINARYAWB_SAMEDAY_TEST_TOKEN');
        Configuration::deleteByName('GLOBINARYAWB_SAMEDAY_TEST_TOKEN_EXPIRES');
        Configuration::deleteByName('GLOBINARYAWB_SAMEDAY_IMPORT_OK');
        Configuration::deleteByName('GLOBINARYAWB_SAMEDAY_IMPORT_LAST_ERROR');
        Configuration::deleteByName('GLOBINARYAWB_SAMEDAY_LAST_SYNC');
        Configuration::deleteByName(self::FO_PICKER_KEY);
        Configuration::deleteByName(self::FO_PHONE_KEY);

        foreach ($this->getDpdStatusCodes() as $code => $label) {
            Configuration::deleteByName($this->getDpdStatusConfigKey($code));
        }
        foreach ($this->getSamedayStatusCodes() as $code => $label) {
            Configuration::deleteByName($this->getSamedayStatusConfigKey($code));
        }
        foreach ($this->getDscStatusCodes() as $code => $label) {
            Configuration::deleteByName($this->getDscStatusConfigKey($code));
        }

        include(dirname(__FILE__) . '/sql/uninstall.php');

        $idTab = (int)Tab::getIdFromClassName(self::BO_AJAX_TAB);
        if ($idTab) {
            (new Tab($idTab))->delete();
        }

        return parent::uninstall();
    }

    public function getContent()
    {
        $output = '';

        if (((bool)Tools::isSubmit('submitGlobinaryAwbSyncDpdSites')) == true) {
            if ($this->syncDpdSitesFromCsv(true)) {
                $output .= $this->displayConfirmation($this->l('Localitățile DPD au fost sincronizate.'));
            } else {
                $output .= $this->displayError($this->l('Sincronizarea localităților DPD a eșuat.'));
            }
        }
        if (((bool)Tools::isSubmit('submitGlobinaryAwbSyncSamedaySites')) == true) {
            if ($this->syncSamedaySitesFromDb(true)) {
                $output .= $this->displayConfirmation($this->l('Localitățile Sameday au fost sincronizate.'));
            } else {
                $output .= $this->displayError($this->l('Sincronizarea localităților Sameday a eșuat.'));
            }
        }

        if (((bool)Tools::isSubmit('submitGlobinaryAwbTrackingModule')) == true) {
            $form_values = $this->getConfigFormValues();
            $passwordKeys = array(
                'GLOBINARYAWB_DPD_LIVE_PASS',
                'GLOBINARYAWB_DPD_TEST_PASS',
                'GLOBINARYAWB_SAMEDAY_LIVE_PASS',
                'GLOBINARYAWB_SAMEDAY_TEST_PASS',
                'GLOBINARYAWB_DSC_LIVE_PASS',
                'GLOBINARYAWB_DSC_TEST_PASS',
            );
            foreach (array_keys($form_values) as $key) {
                if (substr($key, -2) === '[]') {
                    continue;
                }
                $value = Tools::getValue($key);
                if ($key === 'GLOBINARYAWB_CRON_SKIP_ORDER_STATES') {
                    $value = $this->normalizeOrderStateIds($value);
                    Configuration::updateValue($key, implode(',', $value));
                    continue;
                }
                if ($key === 'GLOBINARYAWB_CRON_LOOKBACK_DAYS') {
                    Configuration::updateValue($key, $this->getCronLookbackDays($value));
                    continue;
                }
                if ($key === 'GLOBINARYAWB_SHIPMENT_CONTENTS') {
                    Configuration::updateValue($key, $this->normalizeShipmentContents($value));
                    continue;
                }
                if (in_array($key, $passwordKeys, true)) {
                    if ($value === '' || $value === null) {
                        continue;
                    }
                }
                Configuration::updateValue($key, $value);
            }
            $output .= $this->displayConfirmation($this->l('Setările au fost salvate.'));
        }

        if (empty($this->getCronSkippedOrderStateIds())) {
            $output .= $this->displayWarning($this->l('Actualizarea automată AWB nu va rula până când alegi cel puțin un status de comandă exclus de la verificare, de exemplu Livrată sau Anulată.'));
        }

        $this->context->smarty->assign('module_dir', $this->_path);
        $this->context->smarty->assign('dpd_last_sync', Configuration::get('GLOBINARYAWB_DPD_LAST_SYNC', ''));
        $this->context->smarty->assign('dpd_import_ok', Configuration::get('GLOBINARYAWB_DPD_IMPORT_OK', false));
        $this->context->smarty->assign('dpd_import_last_error', Configuration::get('GLOBINARYAWB_DPD_IMPORT_LAST_ERROR', ''));
        $this->context->smarty->assign('sameday_last_sync', Configuration::get('GLOBINARYAWB_SAMEDAY_LAST_SYNC', ''));
        $this->context->smarty->assign('sameday_import_ok', Configuration::get('GLOBINARYAWB_SAMEDAY_IMPORT_OK', false));
        $this->context->smarty->assign('sameday_import_last_error', Configuration::get('GLOBINARYAWB_SAMEDAY_IMPORT_LAST_ERROR', ''));

        $output .= $this->context->smarty->fetch($this->local_path . 'views/templates/admin/configure.tpl');

        return $output . $this->renderForm();
    }

    protected function renderForm()
    {
        $helper = new HelperForm();

        $helper->show_toolbar = false;
        $helper->table = $this->table;
        $helper->module = $this;
        $helper->default_form_language = $this->context->language->id;
        $helper->allow_employee_form_lang = Configuration::get('PS_BO_ALLOW_EMPLOYEE_FORM_LANG', 0);

        $helper->identifier = $this->identifier;
        $helper->submit_action = 'submitGlobinaryAwbTrackingModule';
        $helper->currentIndex = $this->context->link->getAdminLink('AdminModules', false)
            . '&configure=' . $this->name . '&tab_module=' . $this->tab . '&module_name=' . $this->name;
        $helper->token = Tools::getAdminTokenLite('AdminModules');

        $helper->tpl_vars = array(
            'fields_value' => $this->getConfigFormValues(),
            'languages' => $this->context->controller->getLanguages(),
            'id_language' => $this->context->language->id,
        );

        return $helper->generateForm(array($this->getConfigForm()));
    }

    protected function getConfigForm()
    {
        $inputs = array(
            array(
                'type' => 'switch',
                'label' => $this->l('Mod live'),
                'name' => 'GLOBINARYAWB_LIVE_MODE',
                'tab' => 'general',
                'is_bool' => true,
                'desc' => $this->l('Folosește datele live ale curierului.'),
                'values' => array(
                    array(
                        'id' => 'active_on',
                        'value' => true,
                        'label' => $this->l('Activ')
                    ),
                    array(
                        'id' => 'active_off',
                        'value' => false,
                        'label' => $this->l('Test')
                    )
                ),
            ),
            array(
                'type' => 'text',
                'name' => 'GLOBINARYAWB_DPD_LIVE_USER',
                'label' => $this->l('DPD utilizator (live)'),
                'tab' => 'dpd',
                'required' => false
            ),
            array(
                'type' => 'password',
                'name' => 'GLOBINARYAWB_DPD_LIVE_PASS',
                'label' => $this->l('DPD parolă (live)'),
                'tab' => 'dpd',
                'required' => false
            ),
            array(
                'type' => 'text',
                'name' => 'GLOBINARYAWB_DPD_TEST_USER',
                'label' => $this->l('DPD utilizator (test)'),
                'tab' => 'dpd',
                'required' => false
            ),
            array(
                'type' => 'password',
                'name' => 'GLOBINARYAWB_DPD_TEST_PASS',
                'label' => $this->l('DPD parolă (test)'),
                'tab' => 'dpd',
                'required' => false
            ),
            array(
                'type' => 'text',
                'name' => 'GLOBINARYAWB_SAMEDAY_LIVE_USER',
                'label' => $this->l('Sameday utilizator (live)'),
                'tab' => 'sameday',
                'required' => false
            ),
            array(
                'type' => 'password',
                'name' => 'GLOBINARYAWB_SAMEDAY_LIVE_PASS',
                'label' => $this->l('Sameday parolă (live)'),
                'tab' => 'sameday',
                'required' => false
            ),
            array(
                'type' => 'text',
                'name' => 'GLOBINARYAWB_SAMEDAY_TEST_USER',
                'label' => $this->l('Sameday utilizator (test)'),
                'tab' => 'sameday',
                'required' => false
            ),
            array(
                'type' => 'password',
                'name' => 'GLOBINARYAWB_SAMEDAY_TEST_PASS',
                'label' => $this->l('Sameday parolă (test)'),
                'tab' => 'sameday',
                'required' => false
            ),
            array(
                'type' => 'text',
                'name' => 'GLOBINARYAWB_SAMEDAY_SERVICE_ID',
                'label' => $this->l('Sameday service ID'),
                'tab' => 'sameday',
                'desc' => $this->l('Ex: 7 (Nextday 24H), 15 (Locker Nextday), 57 (PUDO Nextday)'),
                'required' => false
            ),
            array(
                'type' => 'text',
                'name' => 'GLOBINARYAWB_SAMEDAY_PICKUP_POINT_ID',
                'label' => $this->l('Sameday pickup point ID'),
                'tab' => 'sameday',
                'required' => false
            ),
            array(
                'type' => 'text',
                'name' => 'GLOBINARYAWB_SAMEDAY_CONTACT_PERSON_ID',
                'label' => $this->l('Sameday contact person ID'),
                'tab' => 'sameday',
                'required' => false
            ),
            array(
                'type' => 'text',
                'name' => 'GLOBINARYAWB_SAMEDAY_RETURN_LOCATION_ID',
                'label' => $this->l('Sameday return location ID (opțional)'),
                'tab' => 'sameday',
                'required' => false
            ),
            array(
                'type' => 'text',
                'name' => 'GLOBINARYAWB_DSC_LIVE_USER',
                'label' => $this->l('DSC live username'),
                'tab' => 'dsc',
                'required' => false
            ),
            array(
                'type' => 'password',
                'name' => 'GLOBINARYAWB_DSC_LIVE_PASS',
                'label' => $this->l('DSC live password'),
                'tab' => 'dsc',
                'required' => false
            ),
            array(
                'type' => 'text',
                'name' => 'GLOBINARYAWB_DSC_TEST_USER',
                'label' => $this->l('DSC test username'),
                'tab' => 'dsc',
                'required' => false
            ),
            array(
                'type' => 'password',
                'name' => 'GLOBINARYAWB_DSC_TEST_PASS',
                'label' => $this->l('DSC test password'),
                'tab' => 'dsc',
                'required' => false
            ),
            array(
                'type' => 'text',
                'name' => 'GLOBINARYAWB_DPD_PICKUP_START',
                'label' => $this->l('Ora start ridicare curier'),
                'tab' => 'general',
                'desc' => $this->l('Format HH:MM, ex. 15:00.'),
                'required' => false
            ),
            array(
                'type' => 'text',
                'name' => 'GLOBINARYAWB_DPD_PICKUP_END',
                'label' => $this->l('Ora final ridicare curier'),
                'tab' => 'general',
                'desc' => $this->l('Format HH:MM, ex. 15:30.'),
                'required' => false
            ),
            array(
                'type' => 'text',
                'name' => 'GLOBINARYAWB_SHIPMENT_CONTENTS',
                'label' => $this->l('Descriere conținut colet'),
                'tab' => 'general',
                'placeholder' => 'PRODUSE NUME SITE',
                'desc' => $this->l('Text opțional trimis curierului ca descriere generală a conținutului coletului. Lasă gol dacă nu vrei să trimiți o descriere.'),
                'required' => false
            ),
            array(
                'type' => 'switch',
                'label' => $this->l('Notificări email către client'),
                'name' => 'GLOBINARYAWB_EMAIL_NOTIF',
                'tab' => 'general',
                'is_bool' => true,
                'desc' => $this->l('Trimite email când statusul AWB este actualizat.'),
                'values' => array(
                    array(
                        'id' => 'email_on',
                        'value' => true,
                        'label' => $this->l('Activ')
                    ),
                    array(
                        'id' => 'email_off',
                        'value' => false,
                        'label' => $this->l('Dezactivat')
                    )
                ),
            ),
            array(
                'type' => 'switch',
                'label' => $this->l('Emitere automată factură SmartBill după AWB'),
                'name' => 'GLOBINARYAWB_SMARTBILL_AUTO',
                'tab' => 'general',
                'is_bool' => true,
                'desc' => $this->l('Această setare este valabilă doar dacă aveți instalat modulul oficial SmartBill.'),
                'values' => array(
                    array(
                        'id' => 'smartbill_on',
                        'value' => true,
                        'label' => $this->l('Activ')
                    ),
                    array(
                        'id' => 'smartbill_off',
                        'value' => false,
                        'label' => $this->l('Dezactivat')
                    )
                ),
            ),
            array(
                'type' => 'select',
                'label' => $this->l('Setare status comandă după emitere AWB'),
                'name' => 'GLOBINARYAWB_ISSUE_ORDER_STATE',
                'tab' => 'general',
                'options' => array(
                    'query' => $this->getIssueOrderStateOptions(),
                    'id' => 'id_order_state',
                    'name' => 'name',
                ),
                'desc' => $this->l('Dacă este setat, statusul comenzii se schimbă imediat după emiterea AWB.'),
            ),
            array(
                'type' => 'select',
                'label' => $this->l('Nu verifica AWB pentru comenzile cu aceste statusuri'),
                'name' => 'GLOBINARYAWB_CRON_SKIP_ORDER_STATES[]',
                'id' => 'GLOBINARYAWB_CRON_SKIP_ORDER_STATES',
                'tab' => 'general',
                'multiple' => true,
                'options' => array(
                    'query' => $this->getOrderStateOptions(),
                    'id' => 'id_order_state',
                    'name' => 'name',
                ),
                'desc' => $this->l('Alege statusurile finale pentru care cronul nu mai interoghează curierul. Recomandat: Livrată, Anulată, Rambursată. Cronul nu rulează dacă lista este goală.'),
            ),
            array(
                'type' => 'text',
                'label' => $this->l('Verifică AWB doar pentru comenzile din ultimele X zile'),
                'name' => 'GLOBINARYAWB_CRON_LOOKBACK_DAYS',
                'tab' => 'general',
                'desc' => $this->l('Implicit 30 zile. Comenzile mai vechi sunt ignorate automat. Valoare permisă: 1-365.'),
                'required' => false,
            ),
            array(
                'type' => 'switch',
                'label' => $this->l('Selector județ + localitate în formularul de adresă'),
                'name' => self::FO_PICKER_KEY,
                'tab' => 'frontoffice',
                'is_bool' => true,
                'desc' => $this->l('Clienții (cont sau vizitator) aleg localitatea din nomenclatorul DPD al județului ales, în checkout și în Contul meu > Adrese. Codul poștal se completează automat unde localitatea are un singur cod. Localitatea trebuie aleasă din listă; adresa nu se poate salva cu o localitate care nu există în nomenclator.'),
                'values' => array(
                    array('id' => 'fo_picker_on', 'value' => true, 'label' => $this->l('Activ')),
                    array('id' => 'fo_picker_off', 'value' => false, 'label' => $this->l('Dezactivat')),
                ),
            ),
            array(
                'type' => 'switch',
                'label' => $this->l('Telefon obligatoriu în format 07xxxxxxxx'),
                'name' => self::FO_PHONE_KEY,
                'tab' => 'frontoffice',
                'is_bool' => true,
                'desc' => $this->l('În formularul de adresă: spațiile, punctele și cratimele se elimină automat, +40 / 0040 devine 0, iar numărul trebuie să aibă 10 cifre și să înceapă cu 0 (ex. 0712 345 678 → 0712345678).'),
                'values' => array(
                    array('id' => 'fo_phone_on', 'value' => true, 'label' => $this->l('Activ')),
                    array('id' => 'fo_phone_off', 'value' => false, 'label' => $this->l('Dezactivat')),
                ),
            ),
        );

        $orderStates = $this->getOrderStateOptions();
        foreach ($this->getDpdStatusCodes() as $code => $label) {
            $inputs[] = array(
                'type' => 'select',
                'label' => $this->l('DPD ') . $code . ' - ' . $this->l($label),
                'name' => $this->getDpdStatusConfigKey($code),
                'options' => array(
                    'query' => $orderStates,
                    'id' => 'id_order_state',
                    'name' => 'name',
                ),
                'desc' => $this->l('Alege statusul PrestaShop pentru acest cod DPD (opțional).'),
                'tab' => 'dpd'
            );
        }

        foreach ($this->getSamedayStatusCodes() as $code => $label) {
            $inputs[] = array(
                'type' => 'select',
                'label' => 'Sameday ' . $code . ' - ' . $label,
                'name' => $this->getSamedayStatusConfigKey($code),
                'options' => array(
                    'query' => $orderStates,
                    'id' => 'id_order_state',
                    'name' => 'name',
                ),
                'desc' => $this->l('Alege statusul PrestaShop pentru acest status Sameday (opțional).'),
                'tab' => 'sameday'
            );
        }

        foreach ($this->getDscStatusCodes() as $code => $label) {
            $inputs[] = array(
                'type' => 'select',
                'label' => 'DSC ' . $code . ' - ' . $label,
                'name' => $this->getDscStatusConfigKey($code),
                'options' => array(
                    'query' => $orderStates,
                    'id' => 'id_order_state',
                    'name' => 'name',
                ),
                'desc' => $this->l('Alege statusul PrestaShop pentru acest status DSC (opțional).'),
                'tab' => 'dsc'
            );
        }

        return array(
            'form' => array(
                'legend' => array(
                    'title' => $this->l('Setări'),
                    'icon' => 'icon-cogs',
                ),
                'tabs' => array(
                    'general' => $this->l('General'),
                    'dpd' => $this->l('DPD'),
                    'sameday' => $this->l('Sameday'),
                    'dsc' => $this->l('DSC'),
                    'frontoffice' => $this->l('Front office'),
                ),
                'input' => $inputs,
                'submit' => array(
                    'title' => $this->l('Salvează'),
                ),
            ),
        );
    }

    protected function getConfigFormValues()
    {
        $values = array(
            'GLOBINARYAWB_LIVE_MODE' => Configuration::get('GLOBINARYAWB_LIVE_MODE', false),
            'GLOBINARYAWB_DPD_LIVE_USER' => Configuration::get('GLOBINARYAWB_DPD_LIVE_USER', ''),
            'GLOBINARYAWB_DPD_LIVE_PASS' => Configuration::get('GLOBINARYAWB_DPD_LIVE_PASS', ''),
            'GLOBINARYAWB_DPD_TEST_USER' => Configuration::get('GLOBINARYAWB_DPD_TEST_USER', ''),
            'GLOBINARYAWB_DPD_TEST_PASS' => Configuration::get('GLOBINARYAWB_DPD_TEST_PASS', ''),
            'GLOBINARYAWB_SAMEDAY_LIVE_USER' => Configuration::get('GLOBINARYAWB_SAMEDAY_LIVE_USER', ''),
            'GLOBINARYAWB_SAMEDAY_LIVE_PASS' => Configuration::get('GLOBINARYAWB_SAMEDAY_LIVE_PASS', ''),
            'GLOBINARYAWB_SAMEDAY_TEST_USER' => Configuration::get('GLOBINARYAWB_SAMEDAY_TEST_USER', ''),
            'GLOBINARYAWB_SAMEDAY_TEST_PASS' => Configuration::get('GLOBINARYAWB_SAMEDAY_TEST_PASS', ''),
            'GLOBINARYAWB_SAMEDAY_SERVICE_ID' => Configuration::get('GLOBINARYAWB_SAMEDAY_SERVICE_ID', '7'),
            'GLOBINARYAWB_SAMEDAY_PICKUP_POINT_ID' => Configuration::get('GLOBINARYAWB_SAMEDAY_PICKUP_POINT_ID', ''),
            'GLOBINARYAWB_SAMEDAY_CONTACT_PERSON_ID' => Configuration::get('GLOBINARYAWB_SAMEDAY_CONTACT_PERSON_ID', ''),
            'GLOBINARYAWB_SAMEDAY_RETURN_LOCATION_ID' => Configuration::get('GLOBINARYAWB_SAMEDAY_RETURN_LOCATION_ID', ''),
            'GLOBINARYAWB_DSC_LIVE_USER' => Configuration::get('GLOBINARYAWB_DSC_LIVE_USER', ''),
            'GLOBINARYAWB_DSC_LIVE_PASS' => Configuration::get('GLOBINARYAWB_DSC_LIVE_PASS', ''),
            'GLOBINARYAWB_DSC_TEST_USER' => Configuration::get('GLOBINARYAWB_DSC_TEST_USER', ''),
            'GLOBINARYAWB_DSC_TEST_PASS' => Configuration::get('GLOBINARYAWB_DSC_TEST_PASS', ''),
            'GLOBINARYAWB_DPD_PICKUP_START' => Configuration::get('GLOBINARYAWB_DPD_PICKUP_START', '15:00'),
            'GLOBINARYAWB_DPD_PICKUP_END' => Configuration::get('GLOBINARYAWB_DPD_PICKUP_END', '15:30'),
            'GLOBINARYAWB_SHIPMENT_CONTENTS' => $this->getShipmentContentsText(),
            'GLOBINARYAWB_EMAIL_NOTIF' => Configuration::get('GLOBINARYAWB_EMAIL_NOTIF', false),
            'GLOBINARYAWB_ISSUE_ORDER_STATE' => Configuration::get('GLOBINARYAWB_ISSUE_ORDER_STATE', 0),
            'GLOBINARYAWB_CRON_SKIP_ORDER_STATES' => $this->getCronSkippedOrderStateIds(),
            'GLOBINARYAWB_CRON_SKIP_ORDER_STATES[]' => $this->getCronSkippedOrderStateIds(),
            'GLOBINARYAWB_CRON_LOOKBACK_DAYS' => $this->getCronLookbackDays(),
            'GLOBINARYAWB_SMARTBILL_AUTO' => Configuration::get('GLOBINARYAWB_SMARTBILL_AUTO', false),
            self::FO_PICKER_KEY => Configuration::get(self::FO_PICKER_KEY, false),
            self::FO_PHONE_KEY => Configuration::get(self::FO_PHONE_KEY, false),
        );

        foreach ($this->getDpdStatusCodes() as $code => $label) {
            $values[$this->getDpdStatusConfigKey($code)] = Configuration::get($this->getDpdStatusConfigKey($code), '');
        }
        foreach ($this->getSamedayStatusCodes() as $code => $label) {
            $values[$this->getSamedayStatusConfigKey($code)] = Configuration::get($this->getSamedayStatusConfigKey($code), '');
        }
        foreach ($this->getDscStatusCodes() as $code => $label) {
            $values[$this->getDscStatusConfigKey($code)] = Configuration::get($this->getDscStatusConfigKey($code), '');
        }

        return $values;
    }

    /** Hidden tab for the BO ajax controller; profiles that can see orders get the same access. */
    public function installBoAjaxTab()
    {
        $idTab = (int)Tab::getIdFromClassName(self::BO_AJAX_TAB);
        $tab = new Tab($idTab ?: null);
        $tab->class_name = self::BO_AJAX_TAB;
        $tab->module = $this->name;
        $tab->id_parent = -1;
        $tab->active = 1;
        foreach (Language::getLanguages(false) as $lang) {
            $tab->name[(int)$lang['id_lang']] = 'Globinary AWB ajax';
        }
        if (!$tab->save()) {
            return false;
        }

        $db = Db::getInstance();
        $ordersSlug = 'ROLE_MOD_TAB_ADMINORDERS_';
        $ownSlug = 'ROLE_MOD_TAB_' . strtoupper(self::BO_AJAX_TAB) . '_';
        foreach (array('CREATE', 'READ', 'UPDATE', 'DELETE') as $action) {
            $own = (int)$db->getValue('SELECT `id_authorization_role` FROM `' . _DB_PREFIX_ . 'authorization_role` WHERE `slug` = "' . pSQL($ownSlug . $action) . '"');
            $orders = (int)$db->getValue('SELECT `id_authorization_role` FROM `' . _DB_PREFIX_ . 'authorization_role` WHERE `slug` = "' . pSQL($ordersSlug . $action) . '"');
            if ($own && $orders) {
                $db->execute('INSERT IGNORE INTO `' . _DB_PREFIX_ . 'access` (`id_profile`, `id_authorization_role`)
                    SELECT `id_profile`, ' . $own . ' FROM `' . _DB_PREFIX_ . 'access` WHERE `id_authorization_role` = ' . $orders);
            }
        }

        return true;
    }

    /** Back-office AWB actions, reached only through AdminGlobinaryAwbAjaxController. */
    public function handleBoAjax($action)
    {
        switch ($action) {
            case 'issue_awb':
                return $this->processIssueAwb();
            case 'delete_awb':
                return $this->deleteAwb();
            case 'call_courier':
                return $this->callCourier();
            case 'call_courier_list':
                return $this->callCourierList();
            case 'print_awb':
                return $this->printAwb();
            case 'update_awb_status':
                return $this->updateAwbStatus();
            case 'get_right_site_id':
                return $this->getRightSiteId();
            case 'get_all_cities':
                return $this->getAllCities();
            case 'calculate_price':
                return $this->calculatePrice();
            default:
                return json_encode(array('success' => false, 'message' => 'Unknown action'));
        }
    }

    public function hookDisplayOrderDetail($params)
    {
        return '';
    }

    /* ------------------------------------------------------------------ */
    /*  Front office: județ + localitate picker, phone normalisation        */
    /* ------------------------------------------------------------------ */

    public function isFoLocalityPickerEnabled()
    {
        return (bool)Configuration::get(self::FO_PICKER_KEY) && $this->hasDpdSites();
    }

    public function isFoPhoneStrictEnabled()
    {
        return (bool)Configuration::get(self::FO_PHONE_KEY);
    }

    private function hasDpdSites()
    {
        static $has = null;
        if ($has === null) {
            // Db::getValue() appends its own LIMIT 1.
            $has = (bool)Db::getInstance()->getValue('SELECT 1 FROM `' . _DB_PREFIX_ . 'globinary_awb_dpd_sites`');
        }

        return $has;
    }

    /** Address forms live on these two front controllers (checkout and My account > Addresses). */
    private function isFoAddressPage()
    {
        $controller = $this->context->controller;

        return $controller instanceof FrontController
            && in_array((string)($controller->php_self ?? ''), array('order', 'address'), true);
    }

    public function hookActionFrontControllerSetMedia($params)
    {
        if (!$this->isFoAddressPage()) {
            return;
        }
        $picker = $this->isFoLocalityPickerEnabled();
        $phone = $this->isFoPhoneStrictEnabled();
        if (!$picker && !$phone) {
            return;
        }

        Media::addJsDef(array('gawbFo' => array(
            'picker' => $picker,
            'phone' => $phone,
            'countryId' => (int)Country::getByIso('RO'),
            'siteField' => self::FO_SITE_FIELD,
            'url' => $this->context->link->getModuleLink($this->name, 'localities', array(), true),
            'i18n' => array(
                'chooseCounty' => $this->l('Alegeți mai întâi județul'),
                'loading' => $this->l('Se încarcă localitățile...'),
                'noMatch' => $this->l('Nu am găsit localitatea în listă. Verificați scrierea și alegeți localitatea din listă.'),
                'notPicked' => $this->getCityPickErrorMessage(),
                'hint' => $this->l('Începeți să scrieți și alegeți din listă'),
                'results' => $this->l('%d localități găsite'),
                'phoneInvalid' => $this->getPhoneErrorMessage(),
            ),
        )));
        $this->context->controller->registerStylesheet(
            'module-globinaryawbtracking-fo-address',
            'modules/' . $this->name . '/views/css/front-address.css',
            array('media' => 'all', 'priority' => 200)
        );
        $this->context->controller->registerJavascript(
            'module-globinaryawbtracking-fo-address',
            'modules/' . $this->name . '/views/js/front-address.js',
            array('position' => 'bottom', 'priority' => 200)
        );
    }

    /**
     * Puts Județ before Localitate and the postcode after it (the RO address format lists them the
     * other way round), and adds the hidden DPD site id field. Only the FO formatter calls this hook,
     * so invoices, e-mails and the BO keep the stored address format.
     *
     * @param array $params ['fields' => &FormField[]]
     */
    public function hookAdditionalCustomerAddressFields($params)
    {
        if (!$this->isFoLocalityPickerEnabled() || !isset($params['fields']) || !is_array($params['fields'])) {
            return array();
        }

        $format = &$params['fields'];
        if (isset($format['id_state'], $format['city'])) {
            $group = array('id_state', 'city');
            if (isset($format['postcode'])) {
                $group[] = 'postcode';
            }
            $present = array_values(array_intersect(array_keys($format), $group));
            $first = $present[0];
            $reordered = array();
            foreach ($format as $key => $field) {
                if (in_array($key, $group, true)) {
                    if ($key === $first) {
                        foreach ($group as $groupKey) {
                            $reordered[$groupKey] = $format[$groupKey];
                        }
                    }
                    continue;
                }
                $reordered[$key] = $field;
            }
            $format = $reordered;
        }

        $field = new FormField();
        $field->setName(self::FO_SITE_FIELD);
        $field->setType('hidden');
        $siteId = $this->getEditedAddressSiteId();
        $field->setValue($siteId ? (string)$siteId : '');

        return array($field);
    }

    /** DPD site id stored for the address being edited (only the customer's own address). */
    private function getEditedAddressSiteId()
    {
        $idAddress = (int)Tools::getValue('id_address');
        if (!$idAddress || empty($this->context->customer->id)) {
            return 0;
        }
        $address = new Address($idAddress);
        if (!Validate::isLoadedObject($address) || (int)$address->id_customer !== (int)$this->context->customer->id) {
            return 0;
        }

        return $this->getAddressDpdSiteId($address);
    }

    /**
     * Phone: strip everything but digits, turn +40 / 0040 into 0, require 07xxxxxxxx-style 10 digits.
     * City: store the DPD spelling of the picked locality. Unknown localities stay as typed (soft check).
     * Field errors are enough: AbstractForm::validate() fails on any of them.
     *
     * @param array $params ['form' => CustomerAddressForm]
     */
    public function hookActionValidateCustomerAddressForm($params)
    {
        if (empty($params['form'])) {
            return;
        }
        $form = $params['form'];

        if ($this->isFoPhoneStrictEnabled()) {
            foreach (array('phone', 'phone_mobile') as $name) {
                $field = $form->getField($name);
                if (!$field || trim((string)$field->getValue()) === '') {
                    continue;
                }
                $normalized = self::normalizeRoPhone((string)$field->getValue());
                $field->setValue($normalized);
                if (!self::isValidRoPhone($normalized)) {
                    $field->addError($this->getPhoneErrorMessage());
                }
            }
        }

        if ($this->isFoLocalityPickerEnabled()) {
            $city = $form->getField('city');
            $state = $form->getField('id_state');
            $country = $form->getField('id_country');
            if ($city && $state && (!$country || (int)$country->getValue() === (int)Country::getByIso('RO'))) {
                $site = $this->resolveDpdSite((string)$city->getValue(), (int)$state->getValue(), (int)Tools::getValue(self::FO_SITE_FIELD));
                // Store the DPD spelling, unless the text is more precise than DPD (e.g. "Sector 3" in Bucuresti).
                if ($site && $this->normalizeDpdCityForMatch($site['name']) === $this->normalizeDpdCityForMatch((string)$city->getValue())) {
                    $city->setValue($this->formatLocalityName($site['name']));
                }
                $hidden = $form->getField($this->name . '_' . self::FO_SITE_FIELD);
                if ($hidden) {
                    $hidden->setValue($site ? (string)(int)$site['id'] : '');
                }
                // Strict: the locality must be one of the county's DPD localities (picked from the list).
                if (!$site && trim((string)$city->getValue()) !== '' && $this->getDpdRegionForState((int)$state->getValue()) !== '') {
                    $city->addError($this->getCityPickErrorMessage());
                }
            }
        }
    }

    public function hookActionObjectAddressAddAfter($params)
    {
        $this->syncAddressDpdSite($params['object'] ?? null);
    }

    public function hookActionObjectAddressUpdateAfter($params)
    {
        $this->syncAddressDpdSite($params['object'] ?? null);
    }

    /**
     * Keeps globinary_awb_address_site in line with the saved address: the FO-picked site when it
     * still matches the city/county, otherwise a unique name match in the county, otherwise nothing.
     * Also runs for BO edits, so a stale mapping never survives a changed city.
     */
    private function syncAddressDpdSite($address)
    {
        if (!($address instanceof Address) || !$address->id || !Configuration::get(self::FO_PICKER_KEY)) {
            return;
        }
        $db = Db::getInstance();
        $table = _DB_PREFIX_ . 'globinary_awb_address_site';
        $roId = (int)Country::getByIso('RO');

        $site = null;
        if ((int)$address->id_country === $roId && $this->hasDpdSites()) {
            $posted = $this->isFoAddressPage() ? (int)Tools::getValue(self::FO_SITE_FIELD) : 0;
            if (!$posted) {
                $posted = (int)$db->getValue('SELECT `dpd_site_id` FROM `' . $table . '` WHERE `id_address` = ' . (int)$address->id);
            }
            $site = $this->resolveDpdSite((string)$address->city, (int)$address->id_state, $posted);
        }

        if ($site) {
            $db->execute('REPLACE INTO `' . $table . '` (`id_address`, `dpd_site_id`, `date_upd`) VALUES ('
                . (int)$address->id . ', ' . (int)$site['id'] . ', "' . pSQL(date('Y-m-d H:i:s')) . '")');
        } else {
            $db->delete('globinary_awb_address_site', '`id_address` = ' . (int)$address->id);
        }
    }

    /**
     * DPD site id for an address, only while it still matches the address city and county.
     *
     * @param Address|null $address
     * @return int
     */
    public function getAddressDpdSiteId($address)
    {
        if (!($address instanceof Address) || !$address->id) {
            return 0;
        }
        $siteId = (int)Db::getInstance()->getValue('SELECT `dpd_site_id` FROM `' . _DB_PREFIX_
            . 'globinary_awb_address_site` WHERE `id_address` = ' . (int)$address->id);
        if (!$siteId) {
            return 0;
        }
        $site = $this->getDpdSiteById($siteId);
        if (!$site || !$this->siteMatches($site, (string)$address->city, $this->getDpdRegionForState((int)$address->id_state))) {
            return 0;
        }

        return $siteId;
    }

    /**
     * The DPD site for a city typed/picked in a county: the given id if it matches, else the only
     * site in that county with that name. Null when unknown or ambiguous.
     */
    private function resolveDpdSite($city, $idState, $siteId = 0)
    {
        $region = $this->getDpdRegionForState($idState);
        if ($region === '' || trim($city) === '') {
            return null;
        }
        if ($siteId) {
            $site = $this->getDpdSiteById($siteId);
            if ($site && $this->siteMatches($site, $city, $region)) {
                return $site;
            }
        }

        $target = $this->normalizeDpdCityForMatch($city);
        $sites = (array)$this->getDpdSitesByRegion($region);
        if (count($sites) === 1) {
            return $this->getDpdSiteById((int)$sites[0]['id']);
        }
        $found = array();
        foreach ($sites as $site) {
            if ($this->normalizeDpdCityForMatch($site['name']) === $target) {
                $found[] = $site;
            }
        }

        return count($found) === 1 ? $this->getDpdSiteById((int)$found[0]['id']) : null;
    }

    private function siteMatches(array $site, $city, $region)
    {
        if ($region === '' || (string)$site['region'] !== $region) {
            return false;
        }
        // Counties with a single DPD locality (Bucuresti): any city text there (e.g. "Sector 3") is that site.
        if ($this->countDpdSitesInRegion($region) === 1) {
            return true;
        }

        return $this->normalizeDpdCityForMatch($site['name']) === $this->normalizeDpdCityForMatch($city);
    }

    private function countDpdSitesInRegion($region)
    {
        static $counts = array();
        if (!isset($counts[$region])) {
            $counts[$region] = (int)Db::getInstance()->getValue('SELECT COUNT(*) FROM `' . _DB_PREFIX_
                . 'globinary_awb_dpd_sites` WHERE `region` = "' . pSQL($region) . '"');
        }

        return $counts[$region];
    }

    /** DPD region (e.g. "BISTRITA-NASAUD") for a PrestaShop state id, '' when none. */
    public function getDpdRegionForState($idState)
    {
        static $regions = null;
        static $cache = array();
        $idState = (int)$idState;
        if (!$idState) {
            return '';
        }
        if (isset($cache[$idState])) {
            return $cache[$idState];
        }
        if ($regions === null) {
            $regions = array();
            foreach ((array)Db::getInstance()->executeS('SELECT DISTINCT `region` FROM `' . _DB_PREFIX_ . 'globinary_awb_dpd_sites`') as $row) {
                $regions[$this->normalizeDpdCityForMatch($row['region'])] = $row['region'];
            }
        }
        $stateName = (string)Db::getInstance()->getValue('SELECT `name` FROM `' . _DB_PREFIX_ . 'state` WHERE `id_state` = ' . $idState);
        $key = $this->normalizeDpdCityForMatch($stateName);

        return $cache[$idState] = ($key !== '' && isset($regions[$key])) ? $regions[$key] : '';
    }

    /**
     * Localities of one county for the FO picker: [id, name, municipality, postcode, isTown].
     * The postcode is only given for localities with a single postcode (no street nomenclature).
     */
    public function getFoLocalities($idState)
    {
        $region = $this->getDpdRegionForState($idState);
        if ($region === '') {
            return array();
        }
        $rows = Db::getInstance()->executeS('
            SELECT `id`, `name`, `municipality`, `post_code`, `address_nomenclature`, `type`
            FROM `' . _DB_PREFIX_ . 'globinary_awb_dpd_sites`
            WHERE `region` = "' . pSQL($region) . '"
            ORDER BY `name` ASC
        ');
        $items = array();
        foreach ((array)$rows as $row) {
            $items[] = array(
                (int)$row['id'],
                $this->formatLocalityName($row['name']),
                $this->formatLocalityName((string)$row['municipality']),
                (int)$row['address_nomenclature'] === 0 ? (string)$row['post_code'] : '',
                strpos((string)$row['type'], 'or') === 0 ? 1 : 0,
            );
        }

        return $items;
    }

    /** "CAMPULUNG MOLDOVENESC" -> "Campulung Moldovenesc", "COM. ALBESTI-PALEOLOGU" -> "Com. Albesti-Paleologu". */
    public function formatLocalityName($name)
    {
        $name = Tools::strtolower(trim((string)$name));

        $name = preg_replace_callback('/(^|[\s\-\.\(])([a-z])/u', function ($m) {
            return $m[1] . Tools::strtoupper($m[2]);
        }, $name);

        // Romanian connectors stay lowercase inside a name: "Curtea de Arges", "Sat de Sus", "Valea lui Mihai".
        return preg_replace_callback('/(?<=\s)(De|Din|La|Pe|Cu|Sub|Lui|Si)(?=\s)/u', function ($m) {
            return Tools::strtolower($m[1]);
        }, $name);
    }

    /** "0712 345 678" -> "0712345678", "+40 712 345 678" / "0040712345678" -> "0712345678". */
    public static function normalizeRoPhone($phone)
    {
        $digits = preg_replace('/\D+/', '', (string)$phone);
        if (strpos($digits, '0040') === 0) {
            $digits = '0' . substr($digits, 4);
        } elseif (strpos($digits, '40') === 0 && strlen($digits) === 11) {
            $digits = '0' . substr($digits, 2);
        }

        return $digits;
    }

    public static function isValidRoPhone($phone)
    {
        return (bool)preg_match('/^0\d{9}$/', (string)$phone);
    }

    private function getCityPickErrorMessage()
    {
        return $this->l('Alegeți localitatea din listă (scrieți primele litere și selectați-o).');
    }

    private function getPhoneErrorMessage()
    {
        return $this->l('Numărul de telefon trebuie să aibă 10 cifre și să înceapă cu 0, de exemplu 0712345678.');
    }

    public function hookDisplayAdminOrderTabLink($params)
    {
        $orderId = (int)$params['id_order'];
        $awbNumber = $this->getFirstAwbNumberByOrderId($orderId);

        $this->context->smarty->assign(array(
            'awb_number' => $awbNumber,
        ));

        return $this->display(__FILE__, 'views/templates/hook/admin_order_tab.tpl');
    }

    public function hookDisplayAdminOrderSide($params)
    {
        return '';
    }

public function hookDisplayAdminOrderTabContent($params)
    {
        $orderId = (int)($params['id_order'] ?? Tools::getValue('id_order'));
        $db = Db::getInstance();

        $awbList = $db->executeS('
            SELECT * FROM `' . _DB_PREFIX_ . 'globinary_awb_tracking`
            WHERE `order_id` = ' . (int)$orderId . ' ORDER BY `awb_date_added` ASC
        ');

        $awbData = array();
        if ($awbList) {
            foreach ($awbList as $awb) {
                $parcelNumber = '';
                $awbNumber = $awb['awb_number'];
                if (!empty($awb['backup_field_three']) && strpos($awb['backup_field_three'], '(') !== false) {
                    $awbNumber = substr($awb['backup_field_three'], strpos($awb['backup_field_three'], '(') + 1, -1);
                    $parcelNumber = $awb['awb_number'];
                }

                $awbData[] = array(
                    'awb_number' => $awbNumber,
                    'awb_date_added' => isset($awb['awb_date_added']) ? date('d.m.Y H:i', strtotime($awb['awb_date_added'])) : null,
                    'current_status' => $awb['current_status'] ?? '-',
                    'operation_code' => $awb['operation_code'] ?? '-',
                    'last_status_change' => isset($awb['last_status_change']) ? date('d.m.Y H:i', strtotime($awb['last_status_change'])) : '-',
                    'tracking_url' => $this->buildTrackingUrl((string)($awb['backup_field_six'] ?? 'DPD'), (string)$awbNumber),
                    'parcel_number' => $parcelNumber,
                    'courier_code' => $awb['backup_field_six'] ?? 'DPD',
                    'options_info' => $this->formatAwbOptionsInfo($awb['backup_field_seven'] ?? ''),
                );
            }
        }

        $order = new Order($orderId);
        $products = array();
        $deliveryAddress = null;
        $customer = null;
        $country = null;
        $rambursValue = 0.0;
        $orderTotalValue = 0.0;
        $insuranceDefaultValue = 0.0;
        $carrierName = '';
        $carrierNames = array();

        if (Validate::isLoadedObject($order)) {
            $orderProducts = $order->getProducts();
            $customer = new Customer($order->id_customer);
            $deliveryAddress = new Address($order->id_address_delivery);
            if (Validate::isLoadedObject($deliveryAddress) && $deliveryAddress->id_country) {
                $country = new Country((int)$deliveryAddress->id_country);
            }
            $orderTotalValue = (float)$order->total_paid;

            if ($order->module === 'ps_cashondelivery') {
                $rambursValue = (float)$order->total_paid;
                $rambursValue = number_format($rambursValue, 2, '.', '');
            }
            $insuranceDefaultValue = (float)$rambursValue > 0 ? (float)$rambursValue : $orderTotalValue;
            $insuranceDefaultValue = number_format($insuranceDefaultValue, 2, '.', '');

            if (is_array($orderProducts)) {
                foreach ($orderProducts as $product) {
                    $products[] = array(
                        'name' => $product['product_name'] ?? 'Unknown product',
                        'reference' => $product['reference'] ?? '',
                        'quantity' => (int)($product['product_quantity'] ?? 1),
                        'weight' => (float)($product['weight'] ?? 0),
                        'height' => (float)($product['height'] ?? 0),
                        'width' => (float)($product['width'] ?? 0),
                        'depth' => (float)($product['depth'] ?? 0),
                    );
                }
            }

            $shippingRows = $order->getShipping();
            if (!empty($shippingRows)) {
                foreach ($shippingRows as $row) {
                    if (!empty($row['carrier_name'])) {
                        $name = (string)$row['carrier_name'];
                        if (!in_array($name, $carrierNames, true)) {
                            $carrierNames[] = $name;
                        }
                    }
                }
            }

            if (empty($carrierNames) && (int)$order->id_carrier) {
                $carrier = new Carrier((int)$order->id_carrier, (int)$this->context->language->id);
                if (Validate::isLoadedObject($carrier) && !empty($carrier->name)) {
                    $carrierNames[] = (string)$carrier->name;
                }
            }

            $carrierName = implode(', ', $carrierNames);
        }

        $stateName = '';
        if (isset($deliveryAddress->id_state) && $deliveryAddress->id_state) {
            $state = new State((int)$deliveryAddress->id_state);
            if (Validate::isLoadedObject($state)) {
                $stateName = (string)$state->name;
            }
        }

        $cityName = '';
        if (!empty($deliveryAddress->city)) {
            $cityName = (string)$deliveryAddress->city;
        }

        $maxHeight = 0;
        $maxWidth = 0;
        $maxDepth = 0;
        $totalWeight = 0;

        foreach ($products as $product) {
            $weight = (float)($product['weight'] ?? 0);
            $quantity = (int)($product['quantity'] ?? 1);
            $height = (float)($product['height'] ?? 15);
            $width = (float)($product['width'] ?? 15);
            $depth = (float)($product['depth'] ?? 15);

            $totalWeight += ($weight * $quantity);
            $maxHeight = max($maxHeight, $height);
            $maxWidth = max($maxWidth, $width);
            $maxDepth = max($maxDepth, $depth);
        }

        $totalWeight = max($totalWeight, 1);
        $maxHeight = max($maxHeight, 15);
        $maxWidth = max($maxWidth, 15);
        $maxDepth = max($maxDepth, 15);

        $this->context->smarty->assign(array(
            'order_id' => $orderId,
            'awb_list' => $awbData,
            'products' => $products,
            'customer' => $customer,
            'address' => $deliveryAddress,
            'state_name' => $stateName,
            'city_name' => $cityName,
            'dpd_site_id' => $this->getAddressDpdSiteId($deliveryAddress),
            'total_weight' => $totalWeight,
            'max_height' => $maxHeight,
            'max_width' => $maxWidth,
            'max_depth' => $maxDepth,
            'country' => $country ?: null,
            'ramburs_value' => $rambursValue ?? null,
            'order_total_value' => number_format((float)$orderTotalValue, 2, '.', ''),
            'insurance_default_value' => $insuranceDefaultValue,
            'carrier_name' => $carrierName,
            'carrier_names' => $carrierNames,
            'awb_recipient_name' => $this->buildAwbRecipientName($deliveryAddress),
            'smartbill_auto' => (bool)Configuration::get('GLOBINARYAWB_SMARTBILL_AUTO', false),
            'awb_ajax_url' => $this->context->link->getAdminLink(self::BO_AJAX_TAB),
            'awb_ajax_token' => Tools::getAdminTokenLite(self::BO_AJAX_TAB),
        ));

        return $this->display(__FILE__, 'views/templates/hook/admin_order_content.tpl');
    }

    
    public function processIssueAwb()
    {
        // Mapping is optional; only used for auto order state updates.

        $orderId = (int)Tools::getValue('id_order');
        if (!$orderId) {
            return json_encode(['success' => false, 'message' => $this->l('ID comandă lipsă.')]);
        }

        $issueButtonIs = Tools::getValue('issueButtonIs', 'dpd');
        if (!in_array($issueButtonIs, array('dpd', 'sameday', 'dsc'), true)) {
            return json_encode(['success' => false, 'message' => $this->l('Curierul selectat nu este disponibil încă.')]);
        }

        $recipientName = $this->sanitizeAwbRecipientName((string)Tools::getValue('dpd_client_name'), $orderId);
        $dpdClientName = $recipientName['client_name'];
        $dpdContactName = $recipientName['contact_name'];
        if ($dpdClientName === '') {
            return json_encode(['success' => false, 'message' => $this->l('Nume client invalid.')]);
        }

        $parcelsCount = (int)Tools::getValue('dpd_parcels_count', 1);
        $extraPackages = $this->normalizeExtraPackages(Tools::getValue('extra_packages'), $parcelsCount);

        $data = array(
            'orderId' => $orderId,
            'dpd_service_id' => (int)Tools::getValue('dpd_service_id'),
            'dpd_parcels_count' => $parcelsCount,
            'dpd_total_weight' => (float)Tools::getValue('dpd_total_weight', 1),
            'dpd_length' => (float)Tools::getValue('dpd_length', 10),
            'dpd_width' => (float)Tools::getValue('dpd_width', 10),
            'dpd_height' => (float)Tools::getValue('dpd_height', 10),
            'dpd_private_person' => (bool)Tools::getValue('dpd_private_person', false),
            'dpd_saturday_delivery' => (bool)Tools::getValue('dpd_saturday_delivery', false),
            'dpd_insurance' => (bool)Tools::getValue('dpd_insurance', false),
            'dpd_fragile' => (bool)Tools::getValue('dpd_fragile', false),
            'dpd_open_package' => (bool)Tools::getValue('dpd_open_package', false),
            'awb_swap' => (bool)Tools::getValue('awb_swap', false),
            'dsc_urgency' => (bool)Tools::getValue('dsc_urgency', false),
            'dsc_sms' => (bool)Tools::getValue('dsc_sms', false),
            'dpd_courier_payer' => Tools::getValue('dpd_courier_payer', 'SENDER'),
            'dpd_client_name' => $dpdClientName,
            'dpd_contact_name' => $dpdContactName,
            'dpd_phone' => Tools::getValue('dpd_phone'),
            'dpd_email' => Tools::getValue('dpd_email'),
            'dpd_city' => Tools::getValue('dpd_city'),
            'dpd_county' => Tools::getValue('dpd_county'),
            'dpd_street_address' => Tools::getValue('dpd_street_address'),
            'dpd_ramburs_value' => $this->normalizeMoneyAmount(Tools::getValue('dpd_ramburs', 0)),
            'dpd_insured_value' => $this->normalizeMoneyAmount(Tools::getValue('dpd_insured_value', 0)),
            'dpd_shipment_note' => Tools::getValue('dpd_shipment_note'),
            'extra_packages' => $extraPackages,
        );

        $validation = $this->validateDpdRequest($data);
        if (!$validation['success']) {
            return json_encode(['success' => false, 'message' => $validation['message']]);
        }

        if ($issueButtonIs === 'dpd' && (int)$validation['data']['dpd_parcels_count'] > 10) {
            return json_encode([
                'success' => false,
                'message' => $this->l('DPD permite maximum 10 pachete pe un AWB. Reduce numărul de pachete sau emite mai multe AWB-uri.'),
            ]);
        }

        if ($issueButtonIs === 'sameday') {
            $samedayCredentials = $this->getSamedayCredentials();
            if (!$samedayCredentials['success']) {
                return json_encode(['success' => false, 'message' => $samedayCredentials['message']]);
            }

            $payloadRes = $this->prepareSamedayPayload($validation['data'], false);
            if (!$payloadRes['success']) {
                return json_encode(['success' => false, 'message' => $payloadRes['message']]);
            }

            $samedayPayload = $payloadRes['payload'];
            $response = $this->requestSamedayApi('POST', '/api/awb', $samedayPayload);
            // A deleted AWB drops its row here but Sameday keeps its reference reserved,
            // so on a uniqueness rejection move on to the next free -N suffix.
            if (!empty($samedayPayload['clientInternalReference'])) {
                $baseReference = preg_replace('/-\d+$/', '', $samedayPayload['clientInternalReference']);
                $suffix = preg_match('/-(\d+)$/', $samedayPayload['clientInternalReference'], $m) ? (int)$m[1] : 1;
                for ($attempt = 0; $attempt < 10 && !$response['success']
                    && stripos((string)$response['message'], 'client_internal_reference') !== false; $attempt++) {
                    $suffix++;
                    $samedayPayload['clientInternalReference'] = $baseReference . '-' . $suffix;
                    $response = $this->requestSamedayApi('POST', '/api/awb', $samedayPayload);
                }
            }
            if (!$response['success']) {
                return json_encode(['success' => false, 'message' => $response['message']]);
            }

            $responseJson = $response['data'];
            $mainAwb = $responseJson['awbNumber'] ?? '';
            if ($mainAwb === '') {
                return json_encode(['success' => false, 'message' => $this->l('AWB Sameday nu a fost emis.')]);
            }

            $parcelNumbers = array();
            if (!empty($responseJson['parcels']) && is_array($responseJson['parcels'])) {
                foreach ($responseJson['parcels'] as $parcel) {
                    if (!empty($parcel['awbNumber'])) {
                        $candidate = (string)$parcel['awbNumber'];
                        if ($candidate !== '' && $candidate !== (string)$mainAwb) {
                            $parcelNumbers[] = $candidate;
                        }
                    }
                }
            }
            $parcelNumbers = array_values(array_unique($parcelNumbers));
            // For single-parcel shipments, keep a single AWB row in BO.
            if ((int)$validation['data']['dpd_parcels_count'] <= 1) {
                $parcelNumbers = array();
            }

            $db = Db::getInstance();
            $dateNow = date('Y-m-d H:i:s');
            $this->insertAwbGroup(
                $db,
                $orderId,
                $mainAwb,
                $parcelNumbers,
                $this->l('AWB Sameday emis.'),
                'SMD',
                $samedayCredentials['live_mode'] ? 'true' : 'false',
                $validation['data']['dpd_county'],
                $validation['data']['dpd_city'],
                'SAMEDAY',
                $dateNow,
                $this->buildAwbOptionsJson(
                    'SAMEDAY',
                    $validation['data'],
                    (float)$samedayPayload['packageWeight'],
                    (int)$samedayPayload['packageNumber'],
                    (string)($responseJson['returnAwbs'][0]['awbNumber'] ?? '')
                )
            );

            $orderCarrierId = $db->getValue('
                SELECT `id_order_carrier`
                FROM `' . _DB_PREFIX_ . 'order_carrier`
                WHERE `id_order` = ' . (int)$orderId . '
                ORDER BY `id_order_carrier` DESC
            ');
            if ($orderCarrierId) {
                $db->update(
                    'order_carrier',
                    array('tracking_number' => pSQL($mainAwb)),
                    '`id_order_carrier` = ' . (int)$orderCarrierId
                );
            }
            $this->updateOrderStatusAfterIssue($orderId);

            return json_encode(array(
                'success' => true,
                'message' => $this->l('AWB Sameday emis cu succes.'),
                'awb_numbers' => array($mainAwb),
            ));
        }

        if ($issueButtonIs === 'dsc') {
            if (!empty($validation['data']['awb_swap'])) {
                return json_encode(['success' => false, 'message' => $this->l('Colet la schimb nu este disponibil pentru DSC.')]);
            }
            $dscCredentials = $this->getDscCredentials();
            if (!$dscCredentials['success']) {
                return json_encode(['success' => false, 'message' => $dscCredentials['message']]);
            }

            $dscCity = (string)$validation['data']['dpd_city'];
            $dscCounty = (string)$validation['data']['dpd_county'];
            if (ctype_digit($dscCity)) {
                $dpdSite = $this->getDpdSiteById((int)$dscCity);
                if ($dpdSite) {
                    $dscCity = (string)($dpdSite['name'] ?? $dscCity);
                    $dscCounty = (string)($dpdSite['region'] ?? $dscCounty);
                }
            }

            $destPays = strtoupper((string)$validation['data']['dpd_courier_payer']) === 'RECIPIENT' ? 1 : 0;
            $totalWeight = (float)$validation['data']['dpd_total_weight'];
            $extraPkgs = $validation['data']['extra_packages'] ?? array();
            if (!empty($extraPkgs)) {
                $totalWeight = 0.0;
                $parcels = $this->buildDpdParcels($extraPkgs, $validation['data']);
                foreach ($parcels as $parcel) {
                    $totalWeight += (float)$parcel['weight'];
                }
                if ($totalWeight <= 0) {
                    $totalWeight = (float)$validation['data']['dpd_total_weight'];
                }
            }

            $payload = array(
                'judet' => $dscCounty,
                'localitate' => $dscCity,
                'destinatar' => (string)$validation['data']['dpd_client_name'],
                'contact' => (string)$validation['data']['dpd_contact_name'],
                'telefon' => (string)$validation['data']['dpd_phone'],
                'adresa' => (string)$validation['data']['dpd_street_address'],
                'tipExpeditie' => 'colet',
                'nrColete' => (int)$validation['data']['dpd_parcels_count'],
                'greutate' => round($totalWeight, 3),
                'platitorEsteDestinatarul' => $destPays,
                'valoareRamburs' => (float)$validation['data']['dpd_ramburs_value'],
                'tipPlata' => 'cash',
                'valoareAsigurare' => $validation['data']['dpd_insurance'] ? (float)$validation['data']['dpd_insured_value'] : 0,
                'tarifUrgenta' => $validation['data']['dsc_urgency'] ? 1 : 0,
                'tarifSambata' => $validation['data']['dpd_saturday_delivery'] ? 1 : 0,
                'livrareSediu' => 0,
                'observatii' => $this->buildAwbObservations($orderId, $validation['data']['dpd_shipment_note']),
                'deschidereColet' => $validation['data']['dpd_open_package'] ? 1 : 0,
                'sms' => $validation['data']['dsc_sms'] ? 1 : 0,
            );

            $issueRes = $this->requestDscIssueAwb($payload, $dscCredentials);
            if (empty($issueRes['success'])) {
                return json_encode([
                    'success' => false,
                    'message' => $this->l('Eroare emitere AWB DSC: ') . (string)($issueRes['message'] ?? $this->l('Răspuns invalid de la DSC.')),
                    'dsc_debug' => $issueRes['debug'] ?? [],
                ]);
            }

            $mainAwb = (string)$issueRes['awb'];
            $confirmRes = $this->confirmDscAwbExists($mainAwb, $dscCredentials);
            if (empty($confirmRes['success'])) {
                return json_encode([
                    'success' => false,
                    'message' => $this->l('DSC nu a confirmat încă AWB-ul emis. Te rugăm încearcă din nou în câteva secunde.'),
                    'dsc_debug' => array(
                        'issue' => $issueRes['debug'] ?? array(),
                        'confirm' => $confirmRes['debug'] ?? array(),
                    ),
                ]);
            }

            $db = Db::getInstance();
            $dateNow = date('Y-m-d H:i:s');
            $this->insertAwbGroup(
                $db,
                $orderId,
                $mainAwb,
                array(),
                $this->l('AWB DSC emis.'),
                'DSCINIT',
                $dscCredentials['live_mode'] ? 'true' : 'false',
                $dscCounty,
                $dscCity,
                'DSC',
                $dateNow,
                $this->buildAwbOptionsJson('DSC', $validation['data'], $totalWeight, (int)$validation['data']['dpd_parcels_count'])
            );

            $orderCarrierId = $db->getValue('
                SELECT `id_order_carrier`
                FROM `' . _DB_PREFIX_ . 'order_carrier`
                WHERE `id_order` = ' . (int)$orderId . '
                ORDER BY `id_order_carrier` DESC
            ');
            if ($orderCarrierId) {
                $db->update(
                    'order_carrier',
                    array('tracking_number' => pSQL($mainAwb)),
                    '`id_order_carrier` = ' . (int)$orderCarrierId
                );
            }

            $this->updateOrderStatusAfterIssue($orderId);

            return json_encode(array(
                'success' => true,
                'message' => $this->l('AWB DSC emis cu succes.'),
                'awb_numbers' => array($mainAwb),
            ));
        }

        if (!empty($validation['data']['awb_swap']) && !in_array((int)$validation['data']['dpd_service_id'], array(2505, 2005), true)) {
            return json_encode(['success' => false, 'message' => $this->l('Colet la schimb la DPD este disponibil doar pentru STANDARD și CARGO.')]);
        }

        $credentials = $this->getDpdCredentials();
        if (!$credentials['success']) {
            return json_encode(['success' => false, 'message' => $credentials['message']]);
        }

        $siteId = $this->resolveSiteId($validation['data']['dpd_city'], $validation['data']['dpd_county']);
        if (!$siteId) {
            return json_encode(['success' => false, 'message' => $this->l('Localitatea nu a fost găsită în baza DPD.')]);
        }

        $parcels = $this->buildDpdParcels($validation['data']['extra_packages'], $validation['data']);
        $totalWeight = 0.0;
        foreach ($parcels as $parcel) {
            $totalWeight += (float)$parcel['weight'];
        }

        $payload = $this->prepareDpdPayload($validation['data'], $siteId, $credentials, false);
        $payload['content']['parcels'] = $parcels;
        $payload['content']['parcelsCount'] = count($parcels);
        $payload['content']['totalWeight'] = round($totalWeight, 3);

        $response = $this->requestDpdApi('POST', 'https://api.dpd.ro/v1/shipment', $payload);
        if (!$response['success']) {
            return json_encode(['success' => false, 'message' => $response['message']]);
        }

        $responseJson = $response['data'];
        if (isset($responseJson['error'])) {
            if ($this->isDpdLocalityError($responseJson)) {
                $altCity = $this->toggleHyphenInCity($validation['data']['dpd_city']);
                if ($altCity !== $validation['data']['dpd_city']) {
                    $altSiteId = $this->resolveSiteId($altCity, $validation['data']['dpd_county']);
                    if ($altSiteId && $altSiteId !== $siteId) {
                        $payload = $this->prepareDpdPayload($validation['data'], $altSiteId, $credentials, false);
                        $payload['content']['parcels'] = $parcels;
                        $payload['content']['parcelsCount'] = count($parcels);
                        $payload['content']['totalWeight'] = round($totalWeight, 3);

                        $retry = $this->requestDpdApi('POST', 'https://api.dpd.ro/v1/shipment', $payload);
                        if ($retry['success']) {
                            $responseJson = $retry['data'];
                        }
                    }
                }
            }

            if (isset($responseJson['error'])) {
                $rawError = (string)($responseJson['error']['message'] ?? '');
                $friendly = $this->mapDpdIssueErrorMessage($rawError);
                return json_encode(['success' => false, 'message' => $friendly !== '' ? $friendly : ($rawError !== '' ? $rawError : $this->l('Eroare emitere AWB.'))]);
            }
        }

        $shipmentId = $responseJson['id'] ?? '';
        if ($shipmentId === '') {
            return json_encode(['success' => false, 'message' => $this->l('AWB nu a fost emis.')]);
        }

        $parcelIds = array();
        if (!empty($responseJson['parcels']) && is_array($responseJson['parcels'])) {
            foreach ($responseJson['parcels'] as $parcel) {
                if (!empty($parcel['id'])) {
                    $parcelIds[] = $parcel['id'];
                }
            }
        }

        $db = Db::getInstance();
        $dateNow = date('Y-m-d H:i:s');
        $operationCode = $responseJson['operationCode'] ?? '148';
        $this->insertAwbGroup(
            $db,
            $orderId,
            $shipmentId,
            $parcelIds,
            $responseJson['status'] ?? $this->l('Expedierea ta a fost înregistrată de către expeditor.'),
            $operationCode,
            $credentials['live_mode'] ? 'true' : 'false',
            $validation['data']['dpd_county'],
            $validation['data']['dpd_city'],
            'DPD',
            $dateNow,
            $this->buildAwbOptionsJson('DPD', $validation['data'], $payload['content']['totalWeight'], $payload['content']['parcelsCount'])
        );

        $orderCarrierId = $db->getValue('
            SELECT `id_order_carrier`
            FROM `' . _DB_PREFIX_ . 'order_carrier`
            WHERE `id_order` = ' . (int)$orderId . '
            ORDER BY `id_order_carrier` DESC
        ');
        if ($orderCarrierId) {
            $db->update(
                'order_carrier',
                array('tracking_number' => pSQL($shipmentId)),
                '`id_order_carrier` = ' . (int)$orderCarrierId
            );
        }

        $this->updateOrderStatusAfterIssue($orderId);
        $this->updatePrestaShopOrderStatus($orderId, $operationCode, array($shipmentId));

        return json_encode(array(
            'success' => true,
            'message' => $this->l('AWB emis cu succes.'),
            'awb_numbers' => array($shipmentId),
        ));
    }
    

    public function deleteAwb()
    {
        $orderId = (int)Tools::getValue('id_order');
        $awbNumber = trim((string)Tools::getValue('awb_number'));

        if (!$orderId || $awbNumber === '') {
            return json_encode(['success' => false, 'message' => $this->l('Parametri invalizi.')]);
        }

        $db = Db::getInstance();
        $row = $db->getRow('
            SELECT `order_id`, `awb_number`, `backup_field_six`
            FROM `' . _DB_PREFIX_ . 'globinary_awb_tracking`
            WHERE `order_id` = ' . (int)$orderId . '
              AND (`awb_number` = "' . pSQL($awbNumber) . '" OR `backup_field_three` LIKE "%(' . pSQL($awbNumber) . ')%")
            ORDER BY `id_globinary_awb_tracking` DESC
        ');

        if (!$row) {
            return json_encode(['success' => false, 'message' => $this->l('AWB-ul nu a fost găsit.')]);
        }

        $mainAwb = (string)$row['awb_number'];
        $courier = strtoupper((string)($row['backup_field_six'] ?? 'DPD'));

        if ($courier === 'SAMEDAY') {
            $resp = $this->requestSamedayApi('DELETE', '/api/awb/' . urlencode($mainAwb));
            if (!$resp['success']) {
                return json_encode(['success' => false, 'message' => $resp['message']]);
            }
        } elseif ($courier === 'DSC') {
            $credentials = $this->getDscCredentials();
            if (!$credentials['success']) {
                return json_encode(['success' => false, 'message' => $credentials['message']]);
            }

            $deletedRemotely = false;
            $lastDeleteError = '';
            foreach ($this->buildDscAwbCandidates($mainAwb) as $candidateAwb) {
                $resp = $this->requestDscDeleteAwb($candidateAwb, $credentials);
                if (!empty($resp['success'])) {
                    $deletedRemotely = true;
                    break;
                }
                if (!empty($resp['message'])) {
                    $lastDeleteError = (string)$resp['message'];
                }
            }

            if (!$deletedRemotely) {
                if ($lastDeleteError === '') {
                    $lastDeleteError = $this->l('Eroare ștergere AWB DSC.');
                }
                return json_encode(['success' => false, 'message' => $lastDeleteError]);
            }
        } else {
            $credentials = $this->getDpdCredentials();
            if (!$credentials['success']) {
                return json_encode(['success' => false, 'message' => $credentials['message']]);
            }

            $payload = array(
                'userName' => $credentials['user'],
                'password' => $credentials['pass'],
                'shipmentId' => $mainAwb,
                'comment' => 'Deleted by user',
            );

            $resp = $this->requestDpdApi('DELETE', 'https://api.dpd.ro/v1/shipment', $payload);
            if (!$resp['success']) {
                return json_encode(['success' => false, 'message' => $resp['message']]);
            }
            if (!empty($resp['data']['error']['message'])) {
                return json_encode(['success' => false, 'message' => $resp['data']['error']['message']]);
            }
        }

        $deleted = $db->delete(
            'globinary_awb_tracking',
            '`order_id` = ' . (int)$orderId . ' AND `awb_number` = "' . pSQL($mainAwb) . '"'
        );

        if (!$deleted) {
            return json_encode(['success' => false, 'message' => $this->l('A apărut o eroare. Vă rog încercați din nou.')]);
        }

        $orderCarrierId = $db->getValue('
            SELECT `id_order_carrier`
            FROM `' . _DB_PREFIX_ . 'order_carrier`
            WHERE `id_order` = ' . (int)$orderId . '
            ORDER BY `id_order_carrier` DESC
        ');
        if ($orderCarrierId) {
            $db->update('order_carrier', array('tracking_number' => ''), '`id_order_carrier` = ' . (int)$orderCarrierId);
        }

        return json_encode(['success' => true, 'message' => $this->l('AWB șters cu succes.')]);
    }

    public function getRightSiteId()
    {
        $dpdCity = (string)Tools::getValue('dpd_city');
        $dpdCounty = (string)Tools::getValue('dpd_county');

        if ($dpdCity === '' || $dpdCounty === '') {
            return json_encode(['success' => false, 'message' => $this->l('City and county are required.')]);
        }

        $db = Db::getInstance();
        $countyRows = $db->executeS('SELECT DISTINCT `region` FROM `' . _DB_PREFIX_ . 'globinary_awb_dpd_sites` ORDER BY `region` ASC');
        $countyList = array();
        foreach ($countyRows as $row) {
            if (!empty($row['region'])) {
                $countyList[] = $row['region'];
            }
        }

        $selectedCounty = '';
        $normTarget = $this->normalizeDpdCityForMatch($dpdCounty);
        foreach ($countyList as $county) {
            if ($this->normalizeDpdCityForMatch($county) === $normTarget) {
                $selectedCounty = $county;
                break;
            }
        }
        if ($selectedCounty === '' && !empty($countyList)) {
            $selectedCounty = $countyList[0];
        }
        // A DPD site id (stored when the customer picked the locality in the FO) wins over the county text.
        if (is_numeric($dpdCity)) {
            $pickedSite = $this->getDpdSiteById((int)$dpdCity);
            if ($pickedSite && !empty($pickedSite['region'])) {
                $selectedCounty = $pickedSite['region'];
            }
        }

        $cityRows = $db->executeS('SELECT `id`, `name`, `municipality` FROM `' . _DB_PREFIX_ . 'globinary_awb_dpd_sites` WHERE `region` = "' . pSQL($selectedCounty) . '" ORDER BY `name` ASC');
        $cityList = array();
        foreach ($cityRows as $row) {
            $cityList[] = array(
                'site_id' => (int)$row['id'],
                'site_name' => $row['name'],
                'site_name_display' => $this->formatDpdSiteDisplayName($row),
                'municipality' => $row['municipality'] ?? '',
            );
        }

        $selectedCityDisplay = '';
        $selectedCityId = null;
        $mapped = false;

        if (is_numeric($dpdCity)) {
            $site = $this->getDpdSiteById((int)$dpdCity);
            if ($site) {
                $selectedCityDisplay = $this->formatDpdSiteDisplayName($site);
                $selectedCityId = (int)$site['id'];
                $mapped = true;
            }
        } else {
            $target = $this->normalizeDpdCityForMatch($dpdCity);
            foreach ($cityList as $city) {
                $candNorm = $this->normalizeDpdCityForMatch($city['site_name']);
                if ($candNorm !== '' && $candNorm === $target) {
                    $selectedCityDisplay = $city['site_name_display'];
                    $selectedCityId = (int)$city['site_id'];
                    $mapped = true;
                    break;
                }
            }
            if (!$mapped) {
                foreach ($cityList as $city) {
                    $candNorm = $this->normalizeDpdCityForMatch($city['site_name_display']);
                    if ($candNorm !== '' && $candNorm === $target) {
                        $selectedCityDisplay = $city['site_name_display'];
                        $selectedCityId = (int)$city['site_id'];
                        $mapped = true;
                        break;
                    }
                }
            }
        }

        if (!$mapped) {
            $selectedCityDisplay = '';
            $selectedCityId = null;
        }

        return json_encode([
            'success' => true,
            'site_id' => $selectedCityId,
            'selected_city_id' => $selectedCityId,
            'selected_city' => $selectedCityDisplay,
            'selected_county' => $selectedCounty,
            'county_list' => $countyList,
            'city_list' => $cityList,
            'mapped_city' => $mapped,
            'message' => $mapped ? '' : $this->l('Localitatea nu a fost mapată automat. Te rugăm selectează manual.'),
        ]);
    }


    public function getAllCities()
    {
        $dpdCounty = (string)Tools::getValue('county');
        if ($dpdCounty === '') {
            return json_encode(['success' => false, 'message' => $this->l('County is required.'), 'cities' => []]);
        }

        $db = Db::getInstance();
        $rows = $db->executeS('SELECT `id`, `name`, `municipality` FROM `' . _DB_PREFIX_ . 'globinary_awb_dpd_sites` WHERE `region` = "' . pSQL($dpdCounty) . '" ORDER BY `name` ASC');
        $cities = array();
        foreach ($rows as $row) {
            $cities[] = array(
                'site_id' => (int)$row['id'],
                'site_name' => $this->formatDpdSiteDisplayName($row),
            );
        }

        return json_encode(['success' => true, 'cities' => $cities]);
    }

public function calculatePrice()
    {
        // Mapping is optional; only used for auto order state updates.

        $dpdCredentials = $this->getDpdCredentials();

        $orderId = (int)Tools::getValue('id_order');
        $recipientName = $this->sanitizeAwbRecipientName((string)Tools::getValue('dpd_client_name'), $orderId);
        $dpdClientName = $recipientName['client_name'];
        $dpdContactName = $recipientName['contact_name'];

        $parcelsCount = (int)Tools::getValue('dpd_parcels_count', 1);
        $extraPackages = $this->normalizeExtraPackages(Tools::getValue('extra_packages'), $parcelsCount);

        $data = array(
            'orderId' => $orderId,
            'dpd_service_id' => (int)Tools::getValue('dpd_service_id'),
            'dpd_parcels_count' => $parcelsCount,
            'dpd_total_weight' => (float)Tools::getValue('dpd_total_weight', 1),
            'dpd_length' => (float)Tools::getValue('dpd_length', 10),
            'dpd_width' => (float)Tools::getValue('dpd_width', 10),
            'dpd_height' => (float)Tools::getValue('dpd_height', 10),
            'dpd_private_person' => (bool)Tools::getValue('dpd_private_person', false),
            'dpd_saturday_delivery' => (bool)Tools::getValue('dpd_saturday_delivery', false),
            'dpd_insurance' => (bool)Tools::getValue('dpd_insurance', false),
            'dpd_fragile' => (bool)Tools::getValue('dpd_fragile', false),
            'dpd_open_package' => (bool)Tools::getValue('dpd_open_package', false),
            'awb_swap' => (bool)Tools::getValue('awb_swap', false),
            'dsc_urgency' => (bool)Tools::getValue('dsc_urgency', false),
            'dsc_sms' => (bool)Tools::getValue('dsc_sms', false),
            'dpd_courier_payer' => Tools::getValue('dpd_courier_payer', 'SENDER'),
            'dpd_client_name' => $dpdClientName,
            'dpd_contact_name' => $dpdContactName,
            'dpd_phone' => Tools::getValue('dpd_phone'),
            'dpd_email' => Tools::getValue('dpd_email'),
            'dpd_city' => Tools::getValue('dpd_city'),
            'dpd_county' => Tools::getValue('dpd_county'),
            'dpd_street_address' => Tools::getValue('dpd_street_address'),
            'dpd_ramburs_value' => $this->normalizeMoneyAmount(Tools::getValue('dpd_ramburs', 0)),
            'dpd_insured_value' => $this->normalizeMoneyAmount(Tools::getValue('dpd_insured_value', 0)),
            'dpd_shipment_note' => Tools::getValue('dpd_shipment_note'),
            'extra_packages' => $extraPackages,
        );

        $validation = $this->validateDpdRequest($data);
        if (!$validation['success']) {
            return json_encode(['success' => false, 'message' => $validation['message']]);
        }

        $dpdResponse = array('has_data' => false, 'cost' => 0, 'message' => $this->l('Credențialele DPD nu sunt configurate.'));
        if ((int)$validation['data']['dpd_parcels_count'] > 10) {
            $dpdResponse = array(
                'has_data' => false,
                'cost' => 0,
                'message' => $this->l('DPD permite maximum 10 pachete pe un AWB.'),
            );
        } elseif ($dpdCredentials['success']) {
            $siteId = $this->resolveSiteId($validation['data']['dpd_city'], $validation['data']['dpd_county']);
            if (!$siteId) {
                return json_encode(['success' => false, 'message' => $this->l('Localitatea nu a fost găsită în baza DPD.')]);
            }

            $payload = $this->prepareDpdPayload($validation['data'], $siteId, $dpdCredentials, true);
            $response = $this->requestDpdApi('POST', 'https://api.dpd.ro/v1/calculate', $payload);
            if ($response['success']) {
                $json = $response['data'];
                if (isset($json['error']) && $this->isDpdLocalityError($json)) {
                    $altCity = $this->toggleHyphenInCity($validation['data']['dpd_city']);
                    if ($altCity !== $validation['data']['dpd_city']) {
                        $altSiteId = $this->resolveSiteId($altCity, $validation['data']['dpd_county']);
                        if ($altSiteId && $altSiteId !== $siteId) {
                            $payload = $this->prepareDpdPayload($validation['data'], $altSiteId, $dpdCredentials, true);
                            $retry = $this->requestDpdApi('POST', 'https://api.dpd.ro/v1/calculate', $payload);
                            if ($retry['success']) {
                                $json = $retry['data'];
                            }
                        }
                    }
                }

                if (!empty($json['calculations'][0]['price'])) {
                    $price = $json['calculations'][0]['price'];
                    $dpdResponse = array(
                        'has_data' => true,
                        'cost' => $price['total'],
                        'message' => '(' . $price['amount'] . ' + TVA ' . $price['vat'] . ')',
                    );
                } elseif (!empty($json['calculations'][0]['error']['message'])) {
                    $dpdResponse = array(
                        'has_data' => false,
                        'cost' => 0,
                        'message' => $json['calculations'][0]['error']['message'],
                    );
                }
            } else {
                $dpdResponse = array('has_data' => false, 'cost' => 0, 'message' => $response['message']);
            }
        }

        $samedayResponse = array('has_data' => false, 'cost' => 0, 'message' => $this->l('Credențialele Sameday nu sunt configurate.'));
        $samedayCredentials = $this->getSamedayCredentials();
        if ($samedayCredentials['success']) {
            $payloadRes = $this->prepareSamedayPayload($validation['data'], true);
            if ($payloadRes['success']) {
                $responseSameday = $this->requestSamedayApi('POST', '/api/awb/estimate-cost', $payloadRes['payload']);
                if ($responseSameday['success']) {
                    $json = $responseSameday['data'];
                    if (isset($json['amount'])) {
                        $amount = (float)$json['amount'];
                        $amountWithVat = $amount * (1 + ($this->getShippingVatRate($orderId) / 100));
                        $samedayResponse = array(
                            'has_data' => true,
                            'cost' => number_format($amountWithVat, 2, '.', ''),
                            'message' => number_format($amount, 2, '.', '') . ' fără TVA',
                        );
                    } else {
                        $samedayResponse = array('has_data' => false, 'cost' => 0, 'message' => $this->l('Eroare la calcularea prețului Sameday.'));
                    }
                } else {
                    $samedayResponse = array('has_data' => false, 'cost' => 0, 'message' => $responseSameday['message']);
                }
            } else {
                $samedayResponse = array('has_data' => false, 'cost' => 0, 'message' => $payloadRes['message']);
            }
        } else {
            $samedayResponse = array('has_data' => false, 'cost' => 0, 'message' => $samedayCredentials['message']);
        }

        $dscResponse = array('has_data' => false, 'cost' => 0, 'message' => $this->l('Credențialele DSC nu sunt configurate.'));
        $dscDebug = array();
        $dscCredentials = $this->getDscCredentials();
        if ($dscCredentials['success']) {
            $dscCity = (string)$validation['data']['dpd_city'];
            $dscCounty = (string)$validation['data']['dpd_county'];
            if (ctype_digit($dscCity)) {
                $dpdSite = $this->getDpdSiteById((int)$dscCity);
                if ($dpdSite) {
                    $dscCity = (string)($dpdSite['name'] ?? $dscCity);
                    $dscCounty = (string)($dpdSite['region'] ?? $dscCounty);
                }
            }

            $destPays = strtoupper((string)$validation['data']['dpd_courier_payer']) === 'RECIPIENT' ? 1 : 0;
            $totalWeight = (float)$validation['data']['dpd_total_weight'];
            $extraPkgs = $validation['data']['extra_packages'] ?? array();
            if (!empty($extraPkgs)) {
                $totalWeight = 0.0;
                $parcels = $this->buildDpdParcels($extraPkgs, $validation['data']);
                foreach ($parcels as $parcel) {
                    $totalWeight += (float)$parcel['weight'];
                }
                if ($totalWeight <= 0) {
                    $totalWeight = (float)$validation['data']['dpd_total_weight'];
                }
            }
            $payload = array(
                'judet' => $dscCounty,
                'localitate' => $dscCity,
                'destinatar' => (string)$validation['data']['dpd_client_name'],
                'contact' => (string)$validation['data']['dpd_contact_name'],
                'telefon' => (string)$validation['data']['dpd_phone'],
                'adresa' => (string)$validation['data']['dpd_street_address'],
                'tipExpeditie' => 'colet',
                'nrColete' => (int)$validation['data']['dpd_parcels_count'],
                'greutate' => round($totalWeight, 2),
                'platitorEsteDestinatarul' => $destPays,
                'valoareRamburs' => (float)$validation['data']['dpd_ramburs_value'],
                'tipPlata' => 'cash',
                'valoareAsigurare' => $validation['data']['dpd_insurance'] ? (float)$validation['data']['dpd_insured_value'] : 0,
                'tarifUrgenta' => $validation['data']['dsc_urgency'] ? 1 : 0,
                'tarifSambata' => $validation['data']['dpd_saturday_delivery'] ? 1 : 0,
                'livrareSediu' => 0,
                'observatii' => (string)$validation['data']['dpd_shipment_note'],
                'deschidereColet' => $validation['data']['dpd_open_package'] ? 1 : 0,
                'sms' => $validation['data']['dsc_sms'] ? 1 : 0,
            );

            $responseDsc = $this->requestDscApi('POST', 'https://app.curierdragonstar.ro/awb/cost', $payload, $dscCredentials);
            $dscDebug = isset($responseDsc['debug']) && is_array($responseDsc['debug']) ? $responseDsc['debug'] : array();
            if ($responseDsc['success']) {
                $json = $responseDsc['data'];
                if (isset($json['totalNet'])) {
                    // DSC returns `totalNet` without VAT, unlike DPD/Sameday which quote
                    // the gross price. Add `tva` so all three headline costs are gross and
                    // the cheapest/medium/priciest ranking compares like with like.
                    $dscGross = (float)$json['totalNet'] + (float)($json['tva'] ?? 0);
                    $dscResponse = array(
                        'has_data' => true,
                        'cost' => number_format($dscGross, 2, '.', ''),
                        'message' => 'Cost KM=' . ($json['costKm'] ?? '-') . ', KG=' . ($json['costGreutate'] ?? '-') . ', TVA=' . ($json['tva'] ?? '-'),
                    );
                } else {
                    $dscResponse = array('has_data' => false, 'cost' => 0, 'message' => $this->l('Eroare la calcularea prețului DSC.'));
                }
            } else {
                $dscResponse = array('has_data' => false, 'cost' => 0, 'message' => $responseDsc['message']);
            }
        } else {
            $dscResponse = array('has_data' => false, 'cost' => 0, 'message' => $dscCredentials['message']);
        }

        return json_encode(array(
            'success' => true,
            'dpd_price' => $dpdResponse,
            'sameday_price' => $samedayResponse,
            'dsc_price' => $dscResponse,
            'message' => $this->l('Cost calculat cu succes.'),
        ));
    }


    private function getAwbRowsByOrderId($orderId)
    {
        return Db::getInstance()->executeS('
            SELECT `awb_number`, `current_status`
            FROM `' . _DB_PREFIX_ . 'globinary_awb_tracking`
            WHERE `order_id` = ' . (int)$orderId . '
        ');
    }

    private function getFirstAwbNumberByOrderId($orderId)
    {
        return Db::getInstance()->getValue('
            SELECT `awb_number` FROM `' . _DB_PREFIX_ . 'globinary_awb_tracking`
            WHERE `order_id` = ' . (int)$orderId . '
            ORDER BY `awb_date_added` ASC
        ');
    }

    /**
     * Compact record of what was actually sent to the courier for an AWB (stored in backup_field_seven,
     * shown as a tooltip in the AWB list). Only options the courier's API receives are recorded.
     */
    private function buildAwbOptionsJson($courier, array $data, $weight, $parcelsCount, $returnAwb = '')
    {
        $o = array(
            'cod' => (float)($data['dpd_ramburs_value'] ?? 0),
            'ins' => !empty($data['dpd_insurance']) ? (float)$data['dpd_insured_value'] : 0,
            'op' => !empty($data['dpd_open_package']) ? 1 : 0,
            'kg' => round((float)$weight, 2),
            'n' => (int)$parcelsCount,
        );
        if ($courier === 'DPD' || $courier === 'SAMEDAY') {
            $o['pf'] = !empty($data['dpd_private_person']) ? 1 : 0;
            $o['sw'] = !empty($data['awb_swap']) ? 1 : 0;
        }
        if ($courier === 'DPD' || $courier === 'DSC') {
            $o['sat'] = !empty($data['dpd_saturday_delivery']) ? 1 : 0;
            $o['pay'] = strtoupper((string)($data['dpd_courier_payer'] ?? '')) === 'RECIPIENT' ? 'D' : 'E';
        }
        if ($courier === 'DPD') {
            $o['fr'] = !empty($data['dpd_fragile']) ? 1 : 0;
            $o['svc'] = (int)($data['dpd_service_id'] ?? 0);
        }
        if ($courier === 'DSC') {
            $o['urg'] = !empty($data['dsc_urgency']) ? 1 : 0;
            $o['sms'] = !empty($data['dsc_sms']) ? 1 : 0;
        }
        if ($returnAwb !== '') {
            $o['ret'] = (string)$returnAwb;
        }

        return (string)json_encode($o);
    }

    private function formatAwbOptionsInfo($json)
    {
        $o = json_decode((string)$json, true);
        if (!is_array($o)) {
            return '';
        }
        $services = array(2505 => 'STANDARD', 2005 => 'CARGO', 2412 => 'PALLET ONE');
        $lines = array();
        if (!empty($o['svc'])) {
            $lines[] = $this->l('Serviciu:') . ' ' . ($services[(int)$o['svc']] ?? (int)$o['svc']);
        }
        $lines[] = $this->l('Ramburs:') . ' ' . number_format((float)$o['cod'], 2, '.', '') . ' lei';
        $lines[] = $this->l('Colete:') . ' ' . (int)$o['n'] . ' · ' . $o['kg'] . ' kg';
        if (isset($o['pay'])) {
            $lines[] = $this->l('Plătitor:') . ' ' . ($o['pay'] === 'D' ? 'DEST' : 'EXP');
        }
        $flags = array(
            'pf' => $this->l('Pers. fizică'),
            'sat' => $this->l('Sâmbătă'),
            'fr' => $this->l('Fragil'),
            'op' => $this->l('Deschidere colet'),
            'sw' => $this->l('Colet la schimb'),
            'urg' => $this->l('Tarif Urgență'),
            'sms' => $this->l('SMS'),
        );
        $on = array();
        if ((float)$o['ins'] > 0) {
            $on[] = $this->l('Asigurare') . ' ' . number_format((float)$o['ins'], 2, '.', '') . ' lei';
        }
        foreach ($flags as $key => $label) {
            if (!empty($o[$key])) {
                $on[] = $label;
            }
        }
        $lines[] = $this->l('Opțiuni:') . ' ' . ($on ? implode(', ', $on) : '-');
        if (!empty($o['ret'])) {
            $lines[] = $this->l('AWB retur:') . ' ' . $o['ret'];
        }

        return implode("\n", $lines);
    }

    private function insertAwbGroup(
        Db $db,
        int $orderId,
        string $mainAwb,
        array $parcelList,
        string $status,
        string $operation,
        string $liveMode,
        string $countyName,
        string $siteId,
        string $courierName,
        string $dateAdded,
        string $optionsJson = ''
    ) {
        $db->insert(
            'globinary_awb_tracking',
            array(
                'order_id' => (int)$orderId,
                'awb_number' => pSQL($mainAwb),
                'current_status' => pSQL($status),
                'operation_code' => pSQL($operation),
                'awb_date_added' => pSQL($dateAdded),
                'backup_field_one' => 'courier_not_called',
                'backup_field_two' => pSQL($liveMode),
                'backup_field_three' => '',
                'backup_field_four' => pSQL($countyName),
                'backup_field_five' => pSQL($siteId),
                'backup_field_six' => pSQL($courierName),
                'backup_field_seven' => pSQL($optionsJson),
            )
        );

        foreach ($parcelList as $parcel) {
            $parcel = (string)$parcel;
            if ($parcel === '' || $parcel === $mainAwb) {
                continue;
            }
            $db->insert(
                'globinary_awb_tracking',
                array(
                    'order_id' => (int)$orderId,
                    'awb_number' => pSQL($mainAwb),
                    'current_status' => pSQL($status),
                    'operation_code' => pSQL($operation),
                    'awb_date_added' => pSQL($dateAdded),
                    'backup_field_one' => 'courier_not_called',
                    'backup_field_two' => pSQL($liveMode),
                    'backup_field_three' => pSQL($mainAwb . ' (' . $parcel . ')'),
                    'backup_field_four' => pSQL($countyName),
                    'backup_field_five' => pSQL($siteId),
                    'backup_field_six' => pSQL($courierName),
                    'backup_field_seven' => pSQL($optionsJson),
                )
            );
        }
    }

    private function mapDpdIssueErrorMessage($raw)
    {
        $msg = trim((string)$raw);
        if ($msg === '') {
            return '';
        }
        $lower = Tools::strtolower($msg);

        if (strpos($lower, 'street no/block no') !== false || strpos($lower, 'address note field is required') !== false) {
            return $this->l('Adresa destinatarului este incompletă pentru DPD. Completează strada și numărul în câmpul Adresă (ex: Str Exemplu Nr 10) și încearcă din nou.');
        }

        return '';
    }

    private function normalizeExtraPackages($json, $parcelsCount)
    {
        $out = array();
        if (empty($json)) {
            return array();
        }
        $arr = json_decode($json, true);
        if (!is_array($arr)) {
            return array();
        }

        foreach ($arr as $item) {
            if (!is_array($item)) {
                continue;
            }
            $weight = isset($item['weight']) ? (float)$item['weight'] : 0.0;
            $height = isset($item['height']) ? (float)$item['height'] : 0.0;
            $length = isset($item['length']) ? (float)$item['length'] : 0.0;
            $width = isset($item['width']) ? (float)$item['width'] : 0.0;
            $obs = isset($item['observations']) ? (string)$item['observations'] : '';

            $out[] = array(
                'weight' => $weight,
                'height' => $height,
                'length' => $length,
                'width' => $width,
                'observations' => $obs,
            );
        }

        $target = max(0, (int)$parcelsCount - 1);
        if (count($out) > $target) {
            $out = array_slice($out, 0, $target);
        } elseif (count($out) < $target) {
            while (count($out) < $target) {
                $out[] = array('weight' => 0, 'height' => 0, 'length' => 0, 'width' => 0, 'observations' => '');
            }
        }

        return $out;
    }

    private function getDpdCredentials()
    {
        $liveMode = (bool)Configuration::get('GLOBINARYAWB_LIVE_MODE');
        $user = $liveMode ? Configuration::get('GLOBINARYAWB_DPD_LIVE_USER') : Configuration::get('GLOBINARYAWB_DPD_TEST_USER');
        $pass = $liveMode ? Configuration::get('GLOBINARYAWB_DPD_LIVE_PASS') : Configuration::get('GLOBINARYAWB_DPD_TEST_PASS');

        if (empty($user) || empty($pass)) {
            return array('success' => false, 'message' => $this->l('Credențialele DPD nu sunt configurate.'));
        }

        return array(
            'success' => true,
            'user' => $user,
            'pass' => $pass,
            'live_mode' => $liveMode,
        );
    }

    private function getDscCredentials()
    {
        $liveMode = (bool)Configuration::get('GLOBINARYAWB_LIVE_MODE');
        $user = $liveMode ? Configuration::get('GLOBINARYAWB_DSC_LIVE_USER') : Configuration::get('GLOBINARYAWB_DSC_TEST_USER');
        $pass = $liveMode ? Configuration::get('GLOBINARYAWB_DSC_LIVE_PASS') : Configuration::get('GLOBINARYAWB_DSC_TEST_PASS');

        if (empty($user) || empty($pass)) {
            return array('success' => false, 'message' => $this->l('Credențialele DSC nu sunt configurate.'));
        }

        return array(
            'success' => true,
            'user' => $user,
            'pass' => $pass,
            'live_mode' => $liveMode,
        );
    }

    private function getSamedayBaseUrl($liveMode)
    {
        return $liveMode ? 'https://api.sameday.ro' : 'https://sameday-api.demo.zitec.com';
    }

    private function getSamedayCredentials()
    {
        $liveMode = (bool)Configuration::get('GLOBINARYAWB_LIVE_MODE');
        $user = $liveMode ? Configuration::get('GLOBINARYAWB_SAMEDAY_LIVE_USER') : Configuration::get('GLOBINARYAWB_SAMEDAY_TEST_USER');
        $pass = $liveMode ? Configuration::get('GLOBINARYAWB_SAMEDAY_LIVE_PASS') : Configuration::get('GLOBINARYAWB_SAMEDAY_TEST_PASS');

        if (empty($user) || empty($pass)) {
            return array('success' => false, 'message' => $this->l('Credențialele Sameday nu sunt configurate.'));
        }

        return array(
            'success' => true,
            'user' => $user,
            'pass' => $pass,
            'live_mode' => $liveMode,
        );
    }

    private function logSamedayRequest($method, $url, $payload, $httpCode, $response)
    {
        $logDir = _PS_CACHE_DIR_ . 'globinaryawbtracking_logs';
        if (!is_dir($logDir)) {
            @mkdir($logDir, 0755, true);
        }
        $entry = array(
            'ts' => date('Y-m-d H:i:s'),
            'method' => $method,
            'url' => $url,
            'http_code' => $httpCode,
            'payload' => $payload,
            'response' => $response,
        );
        @file_put_contents($logDir . '/sameday_api.log', json_encode($entry, JSON_UNESCAPED_UNICODE) . "
", FILE_APPEND);
    }

    private function getSamedayToken($credentials)
    {
        $liveMode = (bool)$credentials['live_mode'];
        $tokenKey = $liveMode ? 'GLOBINARYAWB_SAMEDAY_TOKEN' : 'GLOBINARYAWB_SAMEDAY_TEST_TOKEN';
        $expKey = $liveMode ? 'GLOBINARYAWB_SAMEDAY_TOKEN_EXPIRES' : 'GLOBINARYAWB_SAMEDAY_TEST_TOKEN_EXPIRES';

        $token = Configuration::get($tokenKey);
        $expiresAt = Configuration::get($expKey);

        if (!empty($token) && !empty($expiresAt)) {
            $expTs = strtotime($expiresAt);
            if ($expTs && $expTs > (time() + 3600)) {
                return array('success' => true, 'token' => $token);
            }
        }

        $baseUrl = $this->getSamedayBaseUrl($liveMode);
        $url = $baseUrl . '/api/authenticate?remember_me=1';

        $ch = curl_init($url);
        curl_setopt_array($ch, array(
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HTTPHEADER => array(
                'X-AUTH-USERNAME: ' . $credentials['user'],
                'X-AUTH-PASSWORD: ' . $credentials['pass'],
                'Accept: application/json',
            ),
            CURLOPT_CUSTOMREQUEST => 'POST',
            CURLOPT_CONNECTTIMEOUT => 8,
            CURLOPT_TIMEOUT => 20,
        ));
        $response = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $curlErr = curl_error($ch);
        curl_close($ch);

        $this->logSamedayRequest('POST', $url, null, $httpCode, $response);

        if ($response === false || $httpCode < 200 || $httpCode >= 300) {
            return array('success' => false, 'message' => $curlErr ? $curlErr : ($this->l('Sameday API a returnat eroare: ') . $response));
        }

        $data = json_decode($response, true);
        if (!is_array($data) || empty($data['token'])) {
            return array('success' => false, 'message' => $this->l('Răspuns invalid de la Sameday (token lipsă).'));
        }

        Configuration::updateValue($tokenKey, $data['token']);
        if (!empty($data['expire_at'])) {
            Configuration::updateValue($expKey, $data['expire_at']);
        } elseif (!empty($data['expire_at_utc'])) {
            Configuration::updateValue($expKey, $data['expire_at_utc']);
        }

        return array('success' => true, 'token' => $data['token']);
    }

    private function requestSamedayApi($method, $path, $payload = null, $isBinary = false)
    {
        $credentials = $this->getSamedayCredentials();
        if (!$credentials['success']) {
            return array('success' => false, 'message' => $credentials['message']);
        }

        $tokenResponse = $this->getSamedayToken($credentials);
        if (!$tokenResponse['success']) {
            return array('success' => false, 'message' => $tokenResponse['message']);
        }

        $baseUrl = $this->getSamedayBaseUrl($credentials['live_mode']);
        $url = $baseUrl . $path;

        $headers = array(
            'X-AUTH-TOKEN: ' . $tokenResponse['token'],
            $isBinary ? 'Accept: application/pdf' : 'Accept: application/json',
        );
        if ($payload !== null) {
            $headers[] = 'Content-Type: application/json';
        }

        $ch = curl_init($url);
        curl_setopt_array($ch, array(
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HTTPHEADER => $headers,
            CURLOPT_CUSTOMREQUEST => $method,
            // DSC endpoint is sensitive to DNS/IPv6 routing on some hosts.
            CURLOPT_IPRESOLVE => CURL_IPRESOLVE_V4,
            CURLOPT_CONNECTTIMEOUT => 20,
            CURLOPT_TIMEOUT => 45,
        ));
        if ($payload !== null) {
            curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($payload));
        }

        $response = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $curlErr = curl_error($ch);
        curl_close($ch);

        $this->logSamedayRequest($method, $url, $payload, $httpCode, $isBinary ? '[binary]' : $response);

        if ($response === false || $httpCode < 200 || $httpCode >= 300) {
            return array('success' => false, 'message' => $curlErr ? $curlErr : ($this->l('Sameday API a returnat eroare: ') . $response));
        }

        if ($isBinary) {
            return array('success' => true, 'raw' => $response);
        }

        $data = json_decode($response, true);
        if ($data === null) {
            if (trim((string)$response) === '') {
                return array('success' => true, 'data' => array());
            }
            return array('success' => false, 'message' => $this->l('Răspuns invalid de la Sameday.'));
        }

        return array('success' => true, 'data' => $data);
    }

    /**
     * Sameday extra options (e.g. OPCG = Deschidere colet) are sent as account-specific IDs in serviceTaxes,
     * one ID per packageType. They come from GET /api/client/services; cached for a day.
     */
    private function getSamedayOptionalTaxId($serviceId, $taxCode, $packageType)
    {
        $cacheKey = 'GLOBINARYAWB_SAMEDAY_OPT_TAXES';
        $cached = json_decode((string)Configuration::get($cacheKey), true);
        $taxes = null;
        if (is_array($cached) && isset($cached['ts'], $cached['taxes']) && (time() - (int)$cached['ts']) < 86400) {
            $taxes = $cached['taxes'];
        }

        if ($taxes === null) {
            $res = $this->requestSamedayApi('GET', '/api/client/services?countPerPage=100');
            if (!$res['success']) {
                return null;
            }
            $taxes = array();
            foreach ((array)($res['data']['data'] ?? array()) as $service) {
                foreach ((array)($service['serviceOptionalTaxes'] ?? array()) as $tax) {
                    $taxes[] = array(
                        'service' => (int)$service['id'],
                        'code' => (string)$tax['taxCode'],
                        'type' => (int)$tax['packageType'],
                        'id' => (int)$tax['id'],
                    );
                }
            }
            Configuration::updateValue($cacheKey, json_encode(array('ts' => time(), 'taxes' => $taxes)));
        }

        foreach ($taxes as $tax) {
            if ($tax['service'] === (int)$serviceId && $tax['code'] === $taxCode && $tax['type'] === (int)$packageType) {
                return $tax['id'];
            }
        }

        return null;
    }

    private function buildSamedayParcels($data)
    {
        $parcels = array();

        $parcels[] = array(
            'weight' => (string)round((float)$data['dpd_total_weight'], 3),
            'width' => (string)round((float)$data['dpd_width'], 1),
            'length' => (string)round((float)$data['dpd_length'], 1),
            'height' => (string)round((float)$data['dpd_height'], 1),
        );

        if (!empty($data['extra_packages']) && is_array($data['extra_packages'])) {
            foreach ($data['extra_packages'] as $pkg) {
                if (empty($pkg)) {
                    continue;
                }
                $parcels[] = array(
                    'weight' => (string)round((float)($pkg['weight'] ?? $data['dpd_total_weight']), 3),
                    'width' => (string)round((float)($pkg['width'] ?? $data['dpd_width']), 1),
                    'length' => (string)round((float)($pkg['length'] ?? $data['dpd_length']), 1),
                    'height' => (string)round((float)($pkg['height'] ?? $data['dpd_height']), 1),
                );
            }
        }

        return $parcels;
    }

    private function prepareSamedayPayload($data, $isEstimate = false)
    {
        list($countyId, $cityId) = $this->findSamedayLocationIds($data['dpd_county'], $data['dpd_city']);
        if (!$cityId) {
            return array('success' => false, 'message' => $this->l('Localitatea nu a fost găsită în baza Sameday.'));
        }

        $site = Db::getInstance()->getRow('SELECT `postal_code` FROM `' . _DB_PREFIX_ . 'globinary_awb_sameday_sites` WHERE `id` = ' . (int)$cityId);
        $postalCode = $site && !empty($site['postal_code']) ? $site['postal_code'] : '';

        $serviceId = Configuration::get('GLOBINARYAWB_SAMEDAY_SERVICE_ID');
        $pickupPointId = Configuration::get('GLOBINARYAWB_SAMEDAY_PICKUP_POINT_ID');
        $contactPersonId = Configuration::get('GLOBINARYAWB_SAMEDAY_CONTACT_PERSON_ID');
        $returnLocationId = Configuration::get('GLOBINARYAWB_SAMEDAY_RETURN_LOCATION_ID');

        if (empty($pickupPointId)) {
            return array('success' => false, 'message' => $this->l('Pickup Point Sameday nu este configurat.'));
        }

        $parcels = $this->buildSamedayParcels($data);
        $totalWeight = 0.0;
        foreach ($parcels as $parcel) {
            $totalWeight += (float)$parcel['weight'];
        }

        $packageType = $totalWeight > 1.0 ? 0 : 1;

        $insuredValue = 0.0;
        if (!empty($data['dpd_insurance'])) {
            $insuredValue = (float)$data['dpd_insured_value'] > 0 ? (float)$data['dpd_insured_value'] : 0.0;
        }
        $cashOnDelivery = (float)$data['dpd_ramburs_value'] > 0 ? (float)$data['dpd_ramburs_value'] : 0.0;

        $clientName = $data['dpd_contact_name'] ?: $data['dpd_client_name'];
        if ($clientName === '') {
            return array('success' => false, 'message' => $this->l('Nume client invalid.'));
        }

        $personType = !empty($data['dpd_private_person']) ? 0 : 1;

        $payload = array(
            'pickupPoint' => (string)$pickupPointId,
            'service' => (string)$serviceId,
            'awbRecipient' => array(
                'name' => $clientName,
                'phoneNumber' => $data['dpd_phone'],
                'county' => (string)$countyId,
                'city' => (string)$cityId,
                'address' => $data['dpd_street_address'],
                'postalCode' => (string)$postalCode,
                'personType' => (string)$personType,
            ),
            'packageType' => (string)$packageType,
            'packageNumber' => (string)count($parcels),
            'packageWeight' => (string)round($totalWeight, 3),
            'parcels' => $parcels,
            'insuredValue' => (string)$insuredValue,
            'cashOnDelivery' => (string)$cashOnDelivery,
            'awbPayment' => '1',
            'thirdPartyPickup' => '0',
        );

        // Sameday has no fragile option; open-package (OPCG) and swap (SWAP) are account extra options.
        if (!empty($data['dpd_open_package'])) {
            $openPackageTaxId = $this->getSamedayOptionalTaxId($serviceId, 'OPCG', $packageType);
            if (!$openPackageTaxId) {
                return array('success' => false, 'message' => $this->l('Opțiunea Deschidere colet (OPCG) nu este activă pe contul Sameday pentru acest serviciu.'));
            }
            $payload['serviceTaxes'][] = (string)$openPackageTaxId;
        }
        if (!empty($data['awb_swap'])) {
            $swapTaxId = $this->getSamedayOptionalTaxId($serviceId, 'SWAP', $packageType);
            if (!$swapTaxId) {
                return array('success' => false, 'message' => $this->l('Opțiunea Colet la schimb (SWAP) nu este activă pe contul Sameday pentru acest serviciu.'));
            }
            $payload['serviceTaxes'][] = (string)$swapTaxId;
        }

        // Only on a real issue: an estimate must not consume/collide with a unique reference.
        if (!$isEstimate) {
            $clientReference = $this->buildSamedayClientReference($data['orderId'] ?? 0);
            if ($clientReference !== '') {
                $payload['clientInternalReference'] = $clientReference;
            }

            $observation = $this->buildAwbObservations($data['orderId'] ?? 0, $data['dpd_shipment_note'] ?? '');
            if ($observation !== '') {
                $payload['observation'] = $observation;
            }
        }

        if (!empty($contactPersonId)) {
            $payload['contactPerson'] = (string)$contactPersonId;
        }
        if (!empty($returnLocationId)) {
            $payload['returnLocationId'] = (string)$returnLocationId;
        }
        if ($personType === 1) {
            $payload['awbRecipient']['companyName'] = $clientName;
        }

        return array('success' => true, 'payload' => $payload);
    }



    private function logDpdRequest($method, $url, $payload, $httpCode, $response)
    {
        $logDir = _PS_CACHE_DIR_ . 'globinaryawbtracking_logs';
        if (!is_dir($logDir)) {
            @mkdir($logDir, 0755, true);
        }
        $entry = array(
            'ts' => date('Y-m-d H:i:s'),
            'method' => $method,
            'url' => $url,
            'http_code' => $httpCode,
            'payload' => is_array($payload) ? array_diff_key($payload, array('userName' => 1, 'password' => 1)) : $payload,
            'response' => $response,
        );
        @file_put_contents($logDir . '/dpd_api.log', json_encode($entry, JSON_UNESCAPED_UNICODE) . "
", FILE_APPEND);
    }

    private function requestDpdApi($method, $url, $payload, $isBinary = false)
    {
        $ch = curl_init($url);
        $accept = 'application/json';
        curl_setopt_array($ch, array(
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HTTPHEADER => array('Content-Type: application/json', 'Accept: ' . $accept),
            CURLOPT_CUSTOMREQUEST => $method,
            CURLOPT_POSTFIELDS => json_encode($payload),
            CURLOPT_CONNECTTIMEOUT => 8,
            CURLOPT_TIMEOUT => 20,
        ));
        $response = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $contentType = (string)curl_getinfo($ch, CURLINFO_CONTENT_TYPE);
        $this->logDpdRequest($method, $url, $payload, $httpCode, $isBinary ? '[binary]' : $response);
        $curlErr = curl_error($ch);
        curl_close($ch);

        if ($response === false || $httpCode < 200 || $httpCode >= 300) {
            return array(
                'success' => false,
                'message' => $curlErr ? $curlErr : ($this->l('DPD API a returnat eroare: ') . $response),
            );
        }

        if ($isBinary) {
            return array('success' => true, 'raw' => $response, 'content_type' => $contentType);
        }

        $data = json_decode($response, true);
        if ($data === null) {
            return array('success' => false, 'message' => $this->l('Răspuns invalid de la DPD.'));
        }

        return array('success' => true, 'data' => $data);
    }

    private function requestDscApi($method, $url, $payload, $credentials, $isBinary = false)
    {
        $host = (string)parse_url($url, PHP_URL_HOST);
        $resolvedIp = $host !== '' ? gethostbyname($host) : '';
        $auth = base64_encode($credentials['user'] . ':' . $credentials['pass']);
        $headers = array(
            'Authorization: Basic ' . $auth,
            'Content-Type: application/json',
        );
        if ($isBinary) {
            $headers[] = 'Accept: application/pdf';
        }

        $ch = curl_init($url);
        curl_setopt_array($ch, array(
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HTTPHEADER => $headers,
            CURLOPT_CUSTOMREQUEST => $method,
            CURLOPT_IPRESOLVE => CURL_IPRESOLVE_V4,
            CURLOPT_CONNECTTIMEOUT => 20,
            CURLOPT_TIMEOUT => 45,
        ));
        if ($payload !== null) {
            curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($payload));
        }
        $response = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $contentType = (string)curl_getinfo($ch, CURLINFO_CONTENT_TYPE);
        $primaryIp = (string)curl_getinfo($ch, CURLINFO_PRIMARY_IP);
        $localIp = defined('CURLINFO_LOCAL_IP') ? (string)curl_getinfo($ch, CURLINFO_LOCAL_IP) : '';
        $curlErrNo = curl_errno($ch);
        $curlErr = curl_error($ch);
        curl_close($ch);

        $debug = array(
            'method' => $method,
            'url' => $url,
            'http_code' => (int)$httpCode,
            'curl_errno' => (int)$curlErrNo,
            'curl_error' => (string)$curlErr,
            'live_mode' => !empty($credentials['live_mode']),
            'host' => $host,
            'resolved_ip' => $resolvedIp,
            'primary_ip' => $primaryIp,
            'local_ip' => $localIp,
            'connect_timeout' => 20,
            'timeout' => 45,
        );

        if ($response === false || $httpCode < 200 || $httpCode >= 300) {
            return array(
                'success' => false,
                'message' => $curlErr ? $curlErr : ($this->l('DSC API a returnat eroare: ') . $response),
                'debug' => $debug,
            );
        }

        if ($isBinary) {
            return array('success' => true, 'raw' => $response, 'content_type' => $contentType, 'debug' => $debug);
        }

        $data = json_decode($response, true);
        if ($data === null) {
            return array('success' => false, 'message' => $this->l('Răspuns invalid de la DSC.'), 'debug' => $debug);
        }

        return array('success' => true, 'data' => $data, 'debug' => $debug);
    }

    private function buildDscAwbCandidates($awb)
    {
        $raw = trim((string)$awb);
        $candidates = array($raw);

        // Common legacy/display formats:
        // - prefix form: DSC12345678 / EE2026...
        // - numeric form only.
        if (preg_match('/^[A-Za-z]+(.+)$/', $raw, $m) && !empty($m[1])) {
            $candidates[] = trim((string)$m[1]);
        }
        $digitsOnly = preg_replace('/\D+/', '', $raw);
        if (is_string($digitsOnly) && $digitsOnly !== '') {
            $candidates[] = $digitsOnly;
        }

        $filtered = array();
        foreach ($candidates as $candidate) {
            if (!is_string($candidate)) {
                continue;
            }
            $candidate = trim($candidate);
            if ($candidate === '') {
                continue;
            }
            $filtered[$candidate] = $candidate;
        }

        return array_values($filtered);
    }

    private function requestDscDeleteAwb($awb, $credentials)
    {
        $url = 'https://app.curierdragonstar.ro/awb/' . urlencode((string)$awb);
        $auth = base64_encode($credentials['user'] . ':' . $credentials['pass']);

        $ch = curl_init($url);
        curl_setopt_array($ch, array(
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HTTPHEADER => array(
                'Authorization: Basic ' . $auth,
                'Content-Type: application/x-www-form-urlencoded',
                'Accept: application/json',
            ),
            CURLOPT_CUSTOMREQUEST => 'DELETE',
            CURLOPT_IPRESOLVE => CURL_IPRESOLVE_V4,
            CURLOPT_CONNECTTIMEOUT => 20,
            CURLOPT_TIMEOUT => 45,
            CURLOPT_POSTFIELDS => '',
        ));

        $response = curl_exec($ch);
        $httpCode = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $curlErr = curl_error($ch);
        curl_close($ch);

        if ($response === false || $httpCode < 200 || $httpCode >= 300) {
            return array(
                'success' => false,
                'message' => $curlErr ? $curlErr : ($this->l('DSC API a returnat eroare: ') . (string)$response),
            );
        }

        $json = json_decode((string)$response, true);
        if (!is_array($json)) {
            return array('success' => false, 'message' => $this->l('Răspuns invalid de la DSC la ștergere AWB.'));
        }

        $message = trim((string)($json['message'] ?? ''));
        $msgLower = Tools::strtolower($message);
        if ($msgLower === 'deleted' || strpos($msgLower, 'deleted') !== false || strpos($msgLower, 'sters') !== false) {
            return array('success' => true, 'message' => $message);
        }

        if ($message === '') {
            $message = $this->l('Ștergerea AWB DSC nu a fost confirmată de API.');
        }

        return array('success' => false, 'message' => $message);
    }


    /**
     * Prefixes the order reference onto the operator note for couriers whose only
     * free-text field is an observations field: DSC `observatii` (API v2.0.5 has no
     * dedicated reference field) and Sameday `observation`. DPD carries it in `ref1`.
     */
    private function buildAwbObservations($orderId, $note)
    {
        $note = trim((string)$note);

        $reference = '';
        if ((int)$orderId > 0) {
            $order = new Order((int)$orderId);
            if (Validate::isLoadedObject($order)) {
                $reference = trim((string)$order->reference);
            }
        }

        if ($reference === '') {
            return $note;
        }

        // Operator already typed the reference - do not duplicate it.
        if ($note !== '' && stripos($note, $reference) !== false) {
            return $note;
        }

        $prefix = 'Comanda ' . $reference;

        return $note === '' ? $prefix : $prefix . ' - ' . $note;
    }

    /**
     * Sameday's estimate-cost endpoint returns the net `amount` only - it has no VAT
     * field, unlike DPD (`vat`) and DSC (`tva`). The rate is therefore resolved from
     * PrestaShop's carrier tax rules for the order's delivery address instead of being
     * hardcoded, so it follows any future VAT change on its own.
     */
    private function getShippingVatRate($orderId)
    {
        $rate = 0.0;

        if ((int)$orderId > 0) {
            $order = new Order((int)$orderId);
            if (Validate::isLoadedObject($order)) {
                $rate = (float)Tax::getCarrierTaxRate(
                    (int)$order->id_carrier,
                    (int)$order->id_address_delivery
                );
            }
        }

        // Carrier has no tax rules group: fall back to the shop's standard (highest) rate.
        if ($rate <= 0) {
            $rate = (float)Db::getInstance()->getValue(
                'SELECT MAX(`rate`) FROM `' . _DB_PREFIX_ . 'tax` WHERE `active` = 1'
            );
        }

        return $rate > 0 ? $rate : 21.0;
    }

    /**
     * Sameday `clientInternalReference` (API v3.3) is shown in the cash-on-delivery
     * ledger and must always be unique, so a re-issued AWB for the same order gets a
     * -2, -3, ... suffix instead of colliding with the previous one.
     */
    private function buildSamedayClientReference($orderId)
    {
        if ((int)$orderId <= 0) {
            return '';
        }

        $order = new Order((int)$orderId);
        if (!Validate::isLoadedObject($order)) {
            return '';
        }

        $reference = trim((string)$order->reference);
        if ($reference === '') {
            return '';
        }

        $issued = (int)Db::getInstance()->getValue('
            SELECT COUNT(*) FROM `' . _DB_PREFIX_ . 'globinary_awb_tracking`
            WHERE `order_id` = ' . (int)$orderId);

        return $issued > 0 ? $reference . '-' . ($issued + 1) : $reference;
    }

    private function requestDscIssueAwb($payload, $credentials)
    {
        $resp = $this->requestDscApi('POST', 'https://app.curierdragonstar.ro/awb/send', $payload, $credentials);
        if (empty($resp['success'])) {
            return array(
                'success' => false,
                'message' => (string)($resp['message'] ?? $this->l('Eroare emitere AWB DSC.')),
                'debug' => $resp['debug'] ?? array(),
            );
        }

        $httpCode = (int)($resp['debug']['http_code'] ?? 0);
        if ($httpCode !== 201) {
            return array(
                'success' => false,
                'message' => $this->l('DSC a răspuns neașteptat la emitere (cod HTTP diferit de 201).'),
                'debug' => $resp['debug'] ?? array(),
            );
        }

        $data = (array)($resp['data'] ?? array());
        $awb = trim((string)($data['awb'] ?? ''));
        if ($awb === '' || !preg_match('/^[0-9]+$/', $awb)) {
            return array(
                'success' => false,
                'message' => $this->l('DSC a răspuns fără număr AWB valid.'),
                'debug' => $resp['debug'] ?? array(),
            );
        }

        return array(
            'success' => true,
            'awb' => $awb,
            'data' => $data,
            'debug' => $resp['debug'] ?? array(),
        );
    }

    private function confirmDscAwbExists($awb, $credentials, $attempts = 3, $sleepMs = 700)
    {
        $attempts = max(1, (int)$attempts);
        $sleepMs = max(0, (int)$sleepMs);
        $lastMessage = '';
        $lastDebug = array();

        for ($i = 0; $i < $attempts; $i++) {
            $resp = $this->requestDscApi(
                'GET',
                'https://app.curierdragonstar.ro/awb/status/' . urlencode((string)$awb),
                null,
                $credentials
            );

            $lastDebug = $resp['debug'] ?? array();
            if (!empty($resp['success'])) {
                $data = (array)($resp['data'] ?? array());
                $status = trim((string)($data['status'] ?? $data['message'] ?? ''));
                if ($status !== '') {
                    return array('success' => true, 'debug' => $lastDebug);
                }
                $lastMessage = $this->l('DSC nu a întors status pentru AWB după emitere.');
            } else {
                $lastMessage = (string)($resp['message'] ?? $this->l('Nu s-a putut confirma AWB-ul emis la DSC.'));
            }

            if ($i < $attempts - 1 && $sleepMs > 0) {
                usleep($sleepMs * 1000);
            }
        }

        if ($lastMessage === '') {
            $lastMessage = $this->l('Nu s-a putut confirma AWB-ul emis la DSC.');
        }

        return array('success' => false, 'message' => $lastMessage, 'debug' => $lastDebug);
    }

    private function normalizeMoneyAmount($value)
    {
        $normalized = trim((string)$value);
        $normalized = str_replace(array("\xc2\xa0", ' '), '', $normalized);
        $normalized = str_replace(',', '.', $normalized);
        $normalized = preg_replace('/[^0-9.\-]/', '', $normalized);

        if ($normalized === '' || $normalized === '-' || $normalized === '.') {
            return 0.0;
        }

        return (float)$normalized;
    }

    private function isCnpLikeValue($value)
    {
        return (bool)preg_match('/^\d{13}$/', trim((string)$value));
    }

    private function buildAwbRecipientName($address)
    {
        if (!Validate::isLoadedObject($address)) {
            return '';
        }

        $personName = trim((string)$address->firstname . ' ' . (string)$address->lastname);
        $company = trim((string)$address->company);
        if ($company !== '' && !$this->isCnpLikeValue($company)) {
            return trim($company . ' (' . $personName . ')');
        }

        return $personName;
    }

    private function sanitizeAwbRecipientName($value, $orderId = 0)
    {
        $clientName = trim((string)$value);
        $contactName = '';
        if (strpos($clientName, '(') !== false && strpos($clientName, ')') !== false) {
            preg_match('/\((.*?)\)/', $clientName, $m);
            if (!empty($m[1])) {
                $contactName = trim($m[1]);
                $clientName = trim(str_replace('(' . $contactName . ')', '', $clientName));
            }
        }

        if ($this->isCnpLikeValue($clientName)) {
            if ($contactName !== '') {
                $clientName = $contactName;
                $contactName = '';
            } else {
                $clientName = $this->getOrderDeliveryPersonName((int)$orderId);
            }
        }

        return array(
            'client_name' => trim($clientName),
            'contact_name' => trim($contactName),
        );
    }

    private function getOrderDeliveryPersonName($orderId)
    {
        if ($orderId <= 0) {
            return '';
        }

        $order = new Order((int)$orderId);
        if (!Validate::isLoadedObject($order)) {
            return '';
        }

        $address = new Address((int)$order->id_address_delivery);
        if (!Validate::isLoadedObject($address)) {
            return '';
        }

        return trim((string)$address->firstname . ' ' . (string)$address->lastname);
    }

    private function validateDpdRequest($data)
    {
        $required = array('dpd_service_id', 'dpd_parcels_count', 'dpd_total_weight', 'dpd_length', 'dpd_width', 'dpd_height', 'dpd_client_name', 'dpd_phone', 'dpd_email', 'dpd_city', 'dpd_county');
        foreach ($required as $field) {
            if (!isset($data[$field]) || $data[$field] === '') {
                return array('success' => false, 'message' => $this->l('Câmp lipsă: ') . $field);
            }
        }

        if (!Validate::isEmail($data['dpd_email'])) {
            return array('success' => false, 'message' => $this->l('Email invalid.'));
        }

        if (!empty($data['dpd_insurance']) && (float)($data['dpd_insured_value'] ?? 0) <= 0) {
            return array('success' => false, 'message' => $this->l('Suma asigurată trebuie să fie mai mare decât 0.'));
        }

        $street = $this->extractStreetNameAndNumber($data['dpd_street_address']);
        $data['street_name'] = $street['street_name'];
        $data['street_number'] = $street['street_number'];

        $data['dpd_city'] = $this->removeDiacritics($data['dpd_city']);
        $data['dpd_county'] = $this->removeDiacritics($data['dpd_county']);

        return array('success' => true, 'message' => 'ok', 'data' => $data);
    }

    private function buildDpdParcels($extraPackages, $data)
    {
        $parcels = array();
        $idx = 1;

        $mainWeight = (float)($data['dpd_total_weight'] ?? 1);
        if ($mainWeight <= 0) {
            $mainWeight = 1.0;
        }
        $parcels[] = array(
            'seqNo' => $idx++,
            'weight' => $mainWeight,
            'size' => array(
                'width' => (int)$data['dpd_width'],
                'height' => (int)$data['dpd_height'],
                'depth' => (int)$data['dpd_length'],
            ),
            'ref1' => substr((string)($data['dpd_shipment_note'] ?? ''), 0, 20),
        );

        $extraPackages = array_slice((array)$extraPackages, 0, 9);
        foreach ($extraPackages as $pkg) {
            $weight = (float)($pkg['weight'] ?? 0);
            if ($weight <= 0) {
                $weight = 1.0;
            }
            $parcels[] = array(
                'seqNo' => $idx++,
                'weight' => $weight,
                'size' => array(
                    'width' => (int)($pkg['width'] ?? 0),
                    'height' => (int)($pkg['height'] ?? 0),
                    'depth' => (int)($pkg['length'] ?? 0),
                ),
                'ref1' => substr((string)($pkg['observations'] ?? ''), 0, 20),
            );
        }

        return $parcels;
    }

    private function prepareDpdPayload($data, $siteId, $credentials, $isPriceCalculation)
    {
        $parcels = $this->buildDpdParcels($data['extra_packages'] ?? array(), $data);
        $totalWeight = 0.0;
        foreach ($parcels as $parcel) {
            $totalWeight += (float)$parcel['weight'];
        }

        $payload = array(
            'userName' => $credentials['user'],
            'password' => $credentials['pass'],
            'service' => array(
                'autoAdjustPickupDate' => true,
                'saturdayDelivery' => (bool)$data['dpd_saturday_delivery'],
                'additionalServices' => array(),
            ),
            'content' => array(
                'parcelsCount' => count($parcels),
                'totalWeight' => round($totalWeight, 3),
                'contents' => $this->getShipmentContentsText(),
                'package' => 'CUTIE',
                'parcels' => $parcels,
            ),
            'payment' => array('courierServicePayer' => $data['dpd_courier_payer']),
            'recipient' => array(
                'phone1' => array('number' => $data['dpd_phone']),
                'privatePerson' => (bool)$data['dpd_private_person'],
                'clientName' => $data['dpd_client_name'],
                'contactName' => $data['dpd_contact_name'],
                'email' => $data['dpd_email'],
            ),
            'shipmentNote' => $data['dpd_shipment_note'],
            'ref1' => (string)($data['orderId'] ?? ''),
        );

        if ($isPriceCalculation) {
            $payload['service']['serviceIds'] = array((int)$data['dpd_service_id']);
            $payload['recipient']['addressLocation'] = array('siteId' => $siteId);
        } else {
            $payload['service']['serviceId'] = (int)$data['dpd_service_id'];
            $payload['recipient']['address'] = array(
                'siteId' => $siteId,
                'streetName' => $data['street_name'],
                'streetNo' => $data['street_number'],
            );
        }

        if ((float)$data['dpd_ramburs_value'] > 0) {
            $payload['service']['additionalServices']['cod'] = array(
                'amount' => (float)$data['dpd_ramburs_value'],
                'currency' => 'RON',
                'processingType' => 'CASH',
            );
        }
        if (!empty($data['dpd_insurance'])) {
            $payload['service']['additionalServices']['declaredValue'] = array(
                'amount' => (float)$data['dpd_insured_value'],
            );
        }
        if (!empty($data['dpd_fragile'])) {
            if (!isset($payload['service']['additionalServices']['declaredValue'])) {
                $payload['service']['additionalServices']['declaredValue'] = array();
            }
            $payload['service']['additionalServices']['declaredValue']['fragile'] = true;
        }
        if (!empty($data['dpd_open_package'])) {
            $returnServiceId = (int)$data['dpd_service_id'];
            if ($isPriceCalculation && !empty($payload['service']['serviceIds'][0])) {
                $returnServiceId = (int)$payload['service']['serviceIds'][0];
            }
            $payload['service']['additionalServices']['obpd'] = array(
                'option' => 'OPEN',
                'returnShipmentServiceId' => $returnServiceId,
                'returnShipmentPayer' => 'SENDER',
            );
        }

        if (!empty($data['awb_swap'])) {
            $swapServiceId = $isPriceCalculation ? (int)$payload['service']['serviceIds'][0] : (int)$payload['service']['serviceId'];
            $payload['service']['additionalServices']['returns'] = array(
                'swap' => array('serviceId' => $swapServiceId, 'parcelsCount' => 1),
            );
        }

        // DPD calculate/create expects an object here, not an empty array.
        if (empty($payload['service']['additionalServices'])) {
            $payload['service']['additionalServices'] = (object)array();
        }

        return $payload;
    }

    private function resolveSiteId($city, $county)
    {
        if (ctype_digit($city)) {
            return (int)$city;
        }

        $sites = $this->getDpdSitesByRegion($county);
        if (empty($sites)) {
            return null;
        }

        $match = $this->findBestCityMatch($city, $sites);
        return $match ? (int)$match['id'] : null;
    }

    private function findBestCityMatch($city, $sites)
    {
        $city = $this->removeDiacritics($city);
        $cityClean = $this->removeComLocOrasFromCity($city);

        foreach ($sites as $site) {
            if ($site['name'] === $cityClean) {
                return $site;
            }
        }

        $cityToggled = $this->toggleHyphenInCity($cityClean);
        foreach ($sites as $site) {
            if ($site['name'] === $cityToggled) {
                return $site;
            }
        }

        $extract = $this->extractCityAndMunicipality($city);
        if (!empty($extract['city'])) {
            $candidates = array();
            foreach ($sites as $site) {
                if ($site['name'] === $extract['city']) {
                    $candidates[] = $site;
                }
            }
            if (count($candidates) === 1) {
                return $candidates[0];
            }
            if (count($candidates) > 1 && !empty($extract['municipality'])) {
                $mun = $this->removeDiacritics($extract['municipality']);
                foreach ($candidates as $site) {
                    if (!empty($site['municipality']) && strpos($this->removeDiacritics($site['municipality']), $mun) !== false) {
                        return $site;
                    }
                }
                return $candidates[0];
            }
        }

        return null;
    }

    private function getDpdCountyList()
    {
        $rows = Db::getInstance()->executeS('SELECT DISTINCT `region` FROM `' . _DB_PREFIX_ . 'globinary_awb_dpd_sites` ORDER BY `region` ASC');
        $counties = array();
        foreach ($rows as $row) {
            $counties[] = $row['region'];
        }
        return $counties;
    }

    private function getDpdSitesByRegion($region)
    {
        return Db::getInstance()->executeS('
            SELECT `id`, `name`, `municipality`, `region`
            FROM `' . _DB_PREFIX_ . 'globinary_awb_dpd_sites`
            WHERE `region` = "' . pSQL($region) . '"
            ORDER BY `name` ASC
        ');
    }

    private function getDpdSiteById($id)
    {
        return Db::getInstance()->getRow('
            SELECT `id`, `name`, `municipality`, `region`, `post_code`
            FROM `' . _DB_PREFIX_ . 'globinary_awb_dpd_sites`
            WHERE `id` = ' . (int)$id . '
        ');
    }

    private function formatDpdSiteDisplayName($site)
    {
        $name = $site['name'] ?? '';
        $municipality = $site['municipality'] ?? '';
        if ($municipality && $municipality !== $name) {
            return $name . ' (' . $municipality . ')';
        }
        return $name;
    }

    private function normalizeDpdCityForMatch($value)
    {
        $value = (string)$value;
        if ($value === '') {
            return '';
        }
        $value = $this->removeComLocOrasFromCity($value);
        $value = preg_replace('/\([^\)]*\)/', '', $value);
        $value = $this->removeDiacritics($value);
        $value = preg_replace('/[^A-Z0-9\s-]/', ' ', $value);
        $value = str_replace('-', ' ', $value);
        $value = preg_replace('/\s+/', ' ', $value);
        return trim($value);
    }



    private function getSamedaySitesByCounty($county)
    {
        $county = trim((string)$county);
        if ($county === '') {
            return array();
        }
        $countySafe = pSQL($county);
        return Db::getInstance()->executeS('
            SELECT `id`, `county_id`, `county_name`, `county_latin_name`, `name`, `latin_name`, `village`, `postal_code`
            FROM `' . _DB_PREFIX_ . 'globinary_awb_sameday_sites`
            WHERE `county_name` = "' . $countySafe . '"
               OR `county_latin_name` = "' . $countySafe . '"
               OR `county_code` = "' . $countySafe . '"
            ORDER BY `name` ASC
        ');
    }

    private function findSamedayLocationIds($county, $city, $postalCode = null)
    {
        $countyName = (string)$county;
        $cityName = (string)$city;
        $postalCode = $postalCode ? (string)$postalCode : null;

        if (is_numeric($cityName)) {
            $dpdSite = $this->getDpdSiteById((int)$cityName);
            if ($dpdSite) {
                $cityName = (string)$dpdSite['name'];
                $countyName = (string)$dpdSite['region'];
                if (!empty($dpdSite['post_code'])) {
                    $postalCode = (string)$dpdSite['post_code'];
                }
            }
        }

        $sites = $this->getSamedaySitesByCounty($countyName);
        if (empty($sites)) {
            return array(null, null);
        }

        $cityNameClean = $this->removeComLocOrasFromCity($cityName);
        $variants = array_filter(array_unique(array(
            $cityName,
            $cityNameClean,
            $this->toggleHyphenInCity($cityName),
            $this->toggleHyphenInCity($cityNameClean),
        )));

        $normalizedVariants = array();
        foreach ($variants as $variant) {
            $normalizedVariants[] = $this->removeDiacritics($variant);
        }

        foreach ($sites as $site) {
            $siteName = $this->removeDiacritics($site['name'] ?? '');
            $siteLatin = $this->removeDiacritics($site['latin_name'] ?? '');
            $siteVillage = $this->removeDiacritics($site['village'] ?? '');
            $sitePostal = $site['postal_code'] ?? '';

            if ($postalCode && $sitePostal !== '' && $sitePostal !== $postalCode) {
                continue;
            }

            foreach ($normalizedVariants as $variant) {
                if ($variant === '' || $variant === null) {
                    continue;
                }
                if ($variant === $siteName || $variant === $siteLatin || $variant === $siteVillage) {
                    return array((int)$site['county_id'], (int)$site['id']);
                }
            }
        }

        return array(null, null);
    }

    private function getSamedayDbPath()
    {
        return _PS_MODULE_DIR_ . 'globinaryawbtracking/data/globinary_website_v2.db';
    }

    private function getSamedayImportLogFilePath()
    {
        $dir = _PS_MODULE_DIR_ . 'globinaryawbtracking/logs';
        if (!is_dir($dir)) {
            @mkdir($dir, 0755, true);
        }
        return $dir . '/sameday_import.log';
    }

    private function setSamedayImportError($message)
    {
        Configuration::updateValue('GLOBINARYAWB_SAMEDAY_IMPORT_LAST_ERROR', (string)$message);
        Logger::addLog('[Globinary AWB] Sameday import error: ' . $message, 3);
        $logFile = $this->getSamedayImportLogFilePath();
        @file_put_contents($logFile, date('Y-m-d H:i:s') . ' ' . $message . "
", FILE_APPEND);
    }

    public function importSamedaySitesFromDb($force = false)
    {
        $db = Db::getInstance();
        $table = _DB_PREFIX_ . 'globinary_awb_sameday_sites';
        $dbPath = $this->getSamedayDbPath();
        $logFile = $this->getSamedayImportLogFilePath();

        if (!file_exists($dbPath)) {
            $this->setSamedayImportError('SQLite DB missing: ' . $dbPath);
            return false;
        }

        if (!class_exists('SQLite3')) {
            $this->setSamedayImportError('SQLite3 extension missing on server.');
            return false;
        }

        $existingCount = (int)$db->getValue('SELECT COUNT(*) FROM `' . pSQL($table) . '`');
        if ($existingCount > 0 && !$force) {
            return true;
        }

        if ($force && $existingCount > 0) {
            $db->execute('TRUNCATE TABLE `' . pSQL($table) . '`');
        }

        $sqlite = null;
        try {
            $sqlite = new SQLite3($dbPath, SQLITE3_OPEN_READONLY);
        } catch (Exception $e) {
            $this->setSamedayImportError('SQLite open failed: ' . $e->getMessage());
            return false;
        }

        $columns = array(
            'id',
            'sameday_delivery_agency_id',
            'sameday_delivery_agency',
            'sameday_pickup_gency',
            'next_day_delivery_agencyId',
            'next_day_delivery_agency',
            'next_day_pickup_agency',
            'white_delivery_agency_id',
            'white_delivery_agency',
            'white_pickup_agency',
            'logistic_circle',
            'country_id',
            'country_name',
            'country_code',
            'sameday_id',
            'name',
            'county_id',
            'county_name',
            'county_code',
            'county_latin_name',
            'postal_code',
            'extra_KM',
            'village',
            'broker_delivery',
            'latin_name'
        );

        $query = 'SELECT ' . implode(', ', $columns) . ' FROM sameday_sites';
        $result = $sqlite->query($query);
        if ($result === false) {
            $this->setSamedayImportError('SQLite query failed: ' . $sqlite->lastErrorMsg());
            $sqlite->close();
            return false;
        }

        $parsedRows = 0;
        $insertedTotal = 0;

        while ($row = $result->fetchArray(SQLITE3_ASSOC)) {
            if (!is_array($row) || empty($row['id'])) {
                continue;
            }
            $parsedRows++;

            $insertRow = array(
                'id' => (int)$row['id'],
                'sameday_delivery_agency_id' => $row['sameday_delivery_agency_id'] !== null && $row['sameday_delivery_agency_id'] !== '' ? (int)$row['sameday_delivery_agency_id'] : null,
                'sameday_delivery_agency' => $row['sameday_delivery_agency'] !== null && $row['sameday_delivery_agency'] !== '' ? pSQL($row['sameday_delivery_agency']) : null,
                'sameday_pickup_gency' => $row['sameday_pickup_gency'] !== null && $row['sameday_pickup_gency'] !== '' ? pSQL($row['sameday_pickup_gency']) : null,
                'next_day_delivery_agencyId' => $row['next_day_delivery_agencyId'] !== null && $row['next_day_delivery_agencyId'] !== '' ? (int)$row['next_day_delivery_agencyId'] : null,
                'next_day_delivery_agency' => $row['next_day_delivery_agency'] !== null && $row['next_day_delivery_agency'] !== '' ? pSQL($row['next_day_delivery_agency']) : null,
                'next_day_pickup_agency' => $row['next_day_pickup_agency'] !== null && $row['next_day_pickup_agency'] !== '' ? pSQL($row['next_day_pickup_agency']) : null,
                'white_delivery_agency_id' => $row['white_delivery_agency_id'] !== null && $row['white_delivery_agency_id'] !== '' ? (int)$row['white_delivery_agency_id'] : null,
                'white_delivery_agency' => $row['white_delivery_agency'] !== null && $row['white_delivery_agency'] !== '' ? pSQL($row['white_delivery_agency']) : null,
                'white_pickup_agency' => $row['white_pickup_agency'] !== null && $row['white_pickup_agency'] !== '' ? pSQL($row['white_pickup_agency']) : null,
                'logistic_circle' => $row['logistic_circle'] !== null && $row['logistic_circle'] !== '' ? pSQL($row['logistic_circle']) : null,
                'country_id' => $row['country_id'] !== null && $row['country_id'] !== '' ? (int)$row['country_id'] : null,
                'country_name' => $row['country_name'] !== null && $row['country_name'] !== '' ? pSQL($row['country_name']) : null,
                'country_code' => $row['country_code'] !== null && $row['country_code'] !== '' ? pSQL($row['country_code']) : null,
                'sameday_id' => $row['sameday_id'] !== null && $row['sameday_id'] !== '' ? (int)$row['sameday_id'] : null,
                'name' => $row['name'] !== null && $row['name'] !== '' ? pSQL($row['name']) : null,
                'county_id' => $row['county_id'] !== null && $row['county_id'] !== '' ? (int)$row['county_id'] : null,
                'county_name' => $row['county_name'] !== null && $row['county_name'] !== '' ? pSQL($row['county_name']) : null,
                'county_code' => $row['county_code'] !== null && $row['county_code'] !== '' ? pSQL($row['county_code']) : null,
                'county_latin_name' => $row['county_latin_name'] !== null && $row['county_latin_name'] !== '' ? pSQL($row['county_latin_name']) : null,
                'postal_code' => $row['postal_code'] !== null && $row['postal_code'] !== '' ? pSQL($row['postal_code']) : null,
                'extra_KM' => $row['extra_KM'] !== null && $row['extra_KM'] !== '' ? (float)$row['extra_KM'] : null,
                'village' => $row['village'] !== null && $row['village'] !== '' ? pSQL($row['village']) : null,
                'broker_delivery' => $row['broker_delivery'] !== null && $row['broker_delivery'] !== '' ? (int)$row['broker_delivery'] : null,
                'latin_name' => $row['latin_name'] !== null && $row['latin_name'] !== '' ? pSQL($row['latin_name']) : null,
            );

            if ($db->insert('globinary_awb_sameday_sites', $insertRow, true, true)) {
                $insertedTotal += 1;
            } else {
                @file_put_contents($logFile, date('Y-m-d H:i:s') . ' row insert failed: ' . $db->getMsgError() . "
", FILE_APPEND);
            }
        }

        $sqlite->close();

        if ($parsedRows === 0) {
            $this->setSamedayImportError('No data rows parsed from SQLite database.');
            return false;
        }

        if ($insertedTotal <= 0) {
            $this->setSamedayImportError('No rows inserted from SQLite database.');
            return false;
        }

        return true;
    }

    public function syncSamedaySitesFromDb($force = false)
    {
        if ($this->importSamedaySitesFromDb($force)) {
            Configuration::updateValue('GLOBINARYAWB_SAMEDAY_IMPORT_OK', true);
            Configuration::updateValue('GLOBINARYAWB_SAMEDAY_LAST_SYNC', date('Y-m-d H:i:s'));
            Configuration::updateValue('GLOBINARYAWB_SAMEDAY_IMPORT_LAST_ERROR', '');
            return true;
        }

        Configuration::updateValue('GLOBINARYAWB_SAMEDAY_IMPORT_OK', false);
        return false;
    }


    private function formatCityList($sites)
    {
        $list = array();
        foreach ($sites as $site) {
            $list[] = array(
                'site_id' => $site['id'],
                'site_name_display' => $site['name'] . (!empty($site['municipality']) ? ' (' . $site['municipality'] . ')' : ''),
                'site_name' => $site['name'],
            );
        }
        return $list;
    }

    private function removeDiacritics($name)
    {
        if ($name === null || $name === '') {
            return '';
        }
        $name = strtr($name, array(
            'ă' => 'a', 'â' => 'a', 'î' => 'i', 'ș' => 's', 'ş' => 's', 'ţ' => 't', 'ț' => 't',
            'Ă' => 'A', 'Â' => 'A', 'Î' => 'I', 'Ș' => 'S', 'Ş' => 'S', 'Ţ' => 'T', 'Ț' => 'T',
        ));
        $name = iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $name);
        return strtoupper($name);
    }

    private function isDpdLocalityError($responseJson)
    {
        if (!isset($responseJson['error'])) {
            return false;
        }
        $context = $responseJson['error']['context'] ?? '';
        return strpos($context, 'valid-locality-id') !== false;
    }

    private function removeComLocOrasFromCity($cityName)
    {
        if (!$cityName) {
            return $cityName;
        }
        return trim(preg_replace('/^(com\.?|comuna|loc\.?|localitatea|oras\.?|mun\.?)\s+/i', '', $cityName));
    }

    private function extractCityAndMunicipality($cityRaw)
    {
        if (!$cityRaw) {
            return array('city' => '', 'municipality' => '');
        }

        $cityRaw = $this->removeDiacritics($cityRaw);
        $tokens = preg_split('/\s+/', preg_replace('/\b(comuna|com\.?|sat\.?|loc\.?|localitatea|oras\.?|mun\.?)\b/i', '', $cityRaw));
        $tokens = array_values(array_filter(array_map('trim', $tokens)));
        if (count($tokens) === 1) {
            return array('city' => $tokens[0], 'municipality' => '');
        }
        if (count($tokens) > 1) {
            $city = $tokens[count($tokens) - 1];
            $municipality = implode(' ', array_slice($tokens, 0, -1));
            return array('city' => $city, 'municipality' => $municipality);
        }

        return array('city' => '', 'municipality' => '');
    }

    private function toggleHyphenInCity($cityName)
    {
        if (!$cityName) {
            return '';
        }
        if (strpos($cityName, '-') !== false) {
            return str_replace('-', ' ', $cityName);
        }
        return str_replace(' ', '-', $cityName);
    }

    private function extractStreetNameAndNumber($address)
    {
        if (!$address || !is_string($address)) {
            return array('street_name' => '', 'street_number' => '');
        }
        $address = trim($address);
        $pattern = '/^(.*?)(\b(?:nr|numar|casa|bloc|bl|scara|sc|apartament|ap|etaj|et|flat|suite|unit|building|bldg|tower|floor)\b.*)?$/i';
        if (preg_match($pattern, $address, $matches)) {
            $streetName = trim($matches[1]);
            $streetNumber = '';
            if (!empty($matches[2])) {
                $streetNumber = trim($matches[2]);
            }
            if (strlen($streetNumber) > 10) {
                $streetNumber = substr($streetNumber, 0, 10);
            }
            return array('street_name' => $streetName, 'street_number' => $streetNumber);
        }
        return array('street_name' => $address, 'street_number' => '');
    }

    private function getDpdStatusCodes()
    {
        return array(
            '148' => 'Shipment data received',
            '-14' => 'Delivered',
            '111' => 'Return to Sender',
            '124' => 'Delivered Back to Sender',
            '1' => 'Arrival Scan',
            '2' => 'Departure Scan',
            '11' => 'Received in Office',
            '12' => 'Out for Delivery',
            '21' => 'Processed in Office',
            '38' => 'Returned to Office',
            '39' => 'Courier Pick-up',
            '44' => 'Unsuccessful Delivery',
            '69' => 'Deferred delivery',
            '112' => 'Processed to the Insurance dept.',
            '114' => 'Processed for Destruction',
            '115' => 'Redirected',
            '116' => 'Forwarded',
            '121' => 'Stopped by Sender',
            '123' => 'Refused by recipient',
            '125' => 'Destroyed',
            '127' => 'Theft/Burglary',
            '128' => 'Canceled',
            '129' => 'Administrative Closure',
            '134' => 'Prepared for Self-collecting Consignee',
            '136' => 'Clarify shipment delivery',
            '144' => 'Handover for contents check/test',
            '164' => 'Unsuccessful shipment pickup',
            '169' => 'Delivery capacity reached (tour/office)',
            '175' => 'Predict',
            '176' => 'Export to foreign provider',
            '181' => 'Unexpected delay',
            '190' => 'Postponed delivery due to inaccurate/incomplete address',
            '195' => 'Refuse contents check/test',
            '217' => 'Handover to midway carrier',
            '1134' => 'Notification sent for parcel in office/locker',
        );
    }


    private function getSamedayStatusCodes()
    {
        $file = dirname(__FILE__) . '/data/sameday-statuses.json';
        $codes = array();

        if (is_readable($file)) {
            $raw = @file_get_contents($file);
            $json = $raw ? json_decode($raw, true) : null;
            if (is_array($json) && !empty($json['data']) && is_array($json['data'])) {
                foreach ($json['data'] as $row) {
                    $id = isset($row['id']) ? (int)$row['id'] : 0;
                    $label = isset($row['label']) ? trim((string)$row['label']) : '';
                    if ($id > 0 && $label !== '' && !isset($codes[$id])) {
                        $codes[$id] = $label;
                    }
                }
            }
        }

        if (empty($codes)) {
            $codes = array(
                1 => 'Expedierea a fost înregistrată.',
                9 => 'Coletul a fost livrat cu succes.',
                29 => 'Coletul îți va fi returnat.',
                16 => 'Ți-am returnat coletul cu succes.',
            );
        }

        // Top 4 first (aligned to DPD required mapping flow), then all remaining statuses.
        $priority = array(1, 9, 29, 16);
        $ordered = array();
        foreach ($priority as $id) {
            if (isset($codes[$id])) {
                $ordered[(string)$id] = $codes[$id];
                unset($codes[$id]);
            }
        }
        foreach ($codes as $id => $label) {
            $ordered[(string)$id] = $label;
        }

        return $ordered;
    }

    private function getDscStatusCodes()
    {
        return array(
            'Livrat' => 'Livrat',
        );
    }

    private function getSamedayStatusConfigKey($code)
    {
        return 'GLOBINARYAWB_SAMEDAY_STATUS_' . (string)$code;
    }

    private function getDscStatusConfigKey($code)
    {
        $code = preg_replace('/[^A-Za-z0-9_]+/', '_', (string)$code);
        $code = trim($code, '_');
        if ($code === '') {
            $code = 'UNKNOWN';
        }

        return 'GLOBINARYAWB_DSC_STATUS_' . Tools::strtoupper($code);
    }

    private function getDpdStatusConfigKey($code)
    {
        if ($code === '-14') {
            return 'GLOBINARYAWB_DPD_STATUS_NEG14';
        }
        return 'GLOBINARYAWB_DPD_STATUS_' . $code;
    }

    private function getDpdStatusConfigKeys($code)
    {
        if ((string)$code === '-14') {
            return array(
                'GLOBINARYAWB_DPD_STATUS_NEG14',
                'GLOBINARYAWB_DPD_STATUS_-14',
            );
        }

        return array($this->getDpdStatusConfigKey($code));
    }

    private function getOrderStateOptions()
    {
        $states = OrderState::getOrderStates($this->context->language->id);
        array_unshift($states, array('id_order_state' => 0, 'name' => $this->l('-- Selectează --')));
        return $states;
    }

    private function getIssueOrderStateOptions()
    {
        $states = OrderState::getOrderStates($this->context->language->id);
        array_unshift($states, array('id_order_state' => 0, 'name' => $this->l('Nu schimba status comanda')));
        return $states;
    }

    private function isStatusMappingConfigured()
    {
        return empty($this->getMissingRequiredMappings());
    }

    private function getMissingRequiredMappings()
    {
        $required = array('148', '-14', '111', '124');
        $missing = array();
        foreach ($required as $code) {
            $hasMapping = false;
            foreach ($this->getDpdStatusConfigKeys($code) as $key) {
                $raw = Configuration::get($key);
                $val = is_numeric($raw) ? (int)$raw : 0;
                if ($val > 0) {
                    $hasMapping = true;
                    break;
                }
            }
            if (!$hasMapping) {
                $missing[] = $code;
            }
        }
        return $missing;
    }

    private function getMappedOrderStateId($operationCode, $courier = 'DPD')
    {
        $courier = strtoupper((string)$courier);
        if ($courier === 'SAMEDAY') {
            $keys = array($this->getSamedayStatusConfigKey($operationCode));
        } elseif ($courier === 'DSC') {
            $keys = array($this->getDscStatusConfigKey($operationCode));
        } else {
            $keys = $this->getDpdStatusConfigKeys($operationCode);
        }
        foreach ($keys as $key) {
            $val = (int)Configuration::get($key);
            if ($val > 0) {
                return $val;
            }
        }
        return null;
    }

    private function updatePrestaShopOrderStatus($orderId, $operationCode, $awbNumbers, $courier = 'DPD')
    {
        $newOrderStatus = $this->getMappedOrderStateId($operationCode, $courier);
        if (!$newOrderStatus) {
            return "Skipped status update for operation code $operationCode (courier: $courier).";
        }

        $order = new Order($orderId);
        if (!Validate::isLoadedObject($order)) {
            return 'Invalid order, cannot update status.';
        }

        // Avoid duplicate history entries when status is already set.
        if ((int)$order->current_state === (int)$newOrderStatus) {
            return "Order #$orderId already has PrestaShop status ID: $newOrderStatus (no change).";
        }

        $history = new OrderHistory();
        $history->id_order = $orderId;
        $history->changeIdOrderState($newOrderStatus, $orderId);
        $history->add();

        if (Configuration::get('GLOBINARYAWB_EMAIL_NOTIF')) {
            $this->sendCustomerEmail($orderId, $operationCode, $awbNumbers);
        }

        return "Order #$orderId status updated to PrestaShop status ID: $newOrderStatus.";
    }

    private function updateOrderStatusAfterIssue($orderId)
    {
        $targetStatus = (int)Configuration::get('GLOBINARYAWB_ISSUE_ORDER_STATE');
        if ($targetStatus <= 0) {
            return 'No issue status configured.';
        }

        $order = new Order($orderId);
        if (!Validate::isLoadedObject($order)) {
            return 'Invalid order, cannot update status.';
        }

        if ((int)$order->current_state === (int)$targetStatus) {
            return "Order #$orderId already has configured issue status ID: $targetStatus (no change).";
        }

        $history = new OrderHistory();
        $history->id_order = $orderId;
        $history->changeIdOrderState($targetStatus, $orderId);
        $history->add();

        return "Order #$orderId status updated on AWB issue to PrestaShop status ID: $targetStatus.";
    }


    public function printAwb()
    {
        $awbNumber = (string)Tools::getValue('awb_number');
        $format = (string)Tools::getValue('format', 'A6');
        if ($awbNumber === '') {
            return json_encode(['success' => false, 'message' => $this->l('Număr AWB invalid.')]);
        }

        $db = Db::getInstance();
        $row = $db->getRow('SELECT `order_id`, `awb_number`, `backup_field_three`, `backup_field_six` FROM `' . _DB_PREFIX_ . 'globinary_awb_tracking` WHERE `awb_number` = "' . pSQL($awbNumber) . '" OR `backup_field_three` LIKE "%(' . pSQL($awbNumber) . ')%" ORDER BY `id_globinary_awb_tracking` DESC');
        if (!$row) {
            return json_encode(['success' => false, 'message' => $this->l('AWB-ul nu a fost găsit.')]);
        }
        $courier = strtoupper((string)($row['backup_field_six'] ?? 'DPD'));
        $paperSize = in_array($format, array('A4', 'A6'), true) ? $format : 'A6';

        if ($courier === 'SAMEDAY') {
            $resp = $this->requestSamedayApi('GET', '/api/awb/download/' . urlencode($awbNumber) . '/' . $paperSize, null, true);
            if (!$resp['success']) {
                return json_encode(['success' => false, 'message' => $resp['message']]);
            }
            header('Content-Type: application/pdf');
            echo $resp['raw'];
            exit;
        }

        if ($courier === 'DSC') {
            $credentials = $this->getDscCredentials();
            if (!$credentials['success']) {
                return json_encode(['success' => false, 'message' => $credentials['message']]);
            }

            $awbCandidates = array((string)$awbNumber);
            if (preg_match('/^[A-Za-z]{3}(.+)$/', (string)$awbNumber, $m) && !empty($m[1])) {
                $awbCandidates[] = trim((string)$m[1]);
            }
            $awbCandidates = array_values(array_unique(array_filter($awbCandidates)));

            $lastError = $this->l('Eroare la tipărirea AWB DSC.');
            foreach ($awbCandidates as $candidateAwb) {
                $resp = $this->requestDscApi(
                    'GET',
                    'https://app.curierdragonstar.ro/awb/print/' . urlencode($candidateAwb),
                    null,
                    $credentials,
                    true
                );
                if (!$resp['success']) {
                    $lastError = $resp['message'] ?? $lastError;
                    continue;
                }
                $raw = (string)($resp['raw'] ?? '');
                if (trim($raw) === '') {
                    $lastError = $this->l('Răspuns gol de la DSC pentru tipărire.');
                    continue;
                }
                header('Content-Type: application/pdf');
                echo $raw;
                exit;
            }

            return json_encode(['success' => false, 'message' => $lastError]);
        }

        $credentials = $this->getDpdCredentials();
        if (!$credentials['success']) {
            return json_encode(['success' => false, 'message' => $credentials['message']]);
        }

        $awbRows = $db->executeS('SELECT `awb_number`, `backup_field_three` FROM `' . _DB_PREFIX_ . 'globinary_awb_tracking` WHERE `order_id` = ' . (int)$row['order_id'] . ' AND `awb_number` = "' . pSQL($row['awb_number']) . '"');
        $awbIds = array();
        foreach ($awbRows as $r) {
            if (!empty($r['backup_field_three']) && strpos($r['backup_field_three'], '(') !== false) {
                if (preg_match('/\(([^\)]+)\)/', $r['backup_field_three'], $m2)) {
                    $awbIds[] = $m2[1];
                }
            } else {
                $awbIds[] = $r['awb_number'];
            }
        }
        $awbIds = array_values(array_unique(array_filter($awbIds)));
        if (empty($awbIds)) {
            $awbIds = array($awbNumber);
        }

        $parcels = array();
        foreach ($awbIds as $id) {
            $parcels[] = array('parcel' => array('id' => $id));
        }

        $payload = array(
            'userName' => $credentials['user'],
            'password' => $credentials['pass'],
            'parcels' => $parcels,
            'paperSize' => $paperSize,
        );

        $response = $this->requestDpdApi('POST', 'https://api.dpd.ro/v1/print', $payload, true);
        if (!$response['success']) {
            return json_encode(['success' => false, 'message' => $response['message']]);
        }

        $raw = $response['raw'];
        $contentType = strtolower((string)($response['content_type'] ?? ''));
        $rawString = (string)$raw;
        $isPdfByHeader = (strpos($rawString, '%PDF-') !== false);
        $isPdfByContentType = (strpos($contentType, 'application/pdf') !== false);
        if (!$isPdfByContentType && !$isPdfByHeader) {
            $maybeJson = json_decode($rawString, true);
            if (is_array($maybeJson)) {
                // Some APIs return base64-encoded PDF in JSON payload.
                $base64Candidates = array(
                    $maybeJson['pdf'] ?? null,
                    $maybeJson['file'] ?? null,
                    $maybeJson['content'] ?? null,
                    $maybeJson['label'] ?? null,
                    isset($maybeJson['data']) && is_array($maybeJson['data']) ? ($maybeJson['data']['pdf'] ?? $maybeJson['data']['file'] ?? $maybeJson['data']['content'] ?? null) : null,
                );
                foreach ($base64Candidates as $candidate) {
                    if (!is_string($candidate) || $candidate === '') {
                        continue;
                    }
                    $decoded = base64_decode($candidate, true);
                    if ($decoded !== false && strpos($decoded, '%PDF-') !== false) {
                        $rawString = $decoded;
                        $isPdfByHeader = true;
                        break;
                    }
                }
                if (!$isPdfByHeader) {
                    $msg = $maybeJson['message'] ?? ($maybeJson['error']['message'] ?? $this->l('Eroare la tipărirea AWB.'));
                    return json_encode(['success' => false, 'message' => $msg]);
                }
            } else {
                // Fallback: some providers return plain base64 directly (not wrapped in JSON).
                $decodedRaw = base64_decode($rawString, true);
                if ($decodedRaw !== false && strpos($decodedRaw, '%PDF-') !== false) {
                    $rawString = $decodedRaw;
                    $isPdfByHeader = true;
                } else {
                    $snippet = trim(substr(preg_replace('/\s+/', ' ', $rawString), 0, 220));
                    $msg = $this->l('Eroare la tipărirea AWB. Răspuns invalid de la DPD.');
                    if ($snippet !== '') {
                        $msg .= ' ' . $this->l('Detalii:') . ' ' . $snippet;
                    }
                    return json_encode(['success' => false, 'message' => $msg]);
                }
            }
        }
        if (trim($rawString) === '') {
            return json_encode(['success' => false, 'message' => $this->l('Eroare la tipărirea AWB. Răspuns gol de la DPD.')]);
        }

        header('Content-Type: application/pdf');
        echo $rawString;
        exit;
    }

    public function updateAwbStatus()
    {
        $awbNumber = (string)Tools::getValue('awb_number');
        if ($awbNumber === '') {
            return json_encode(['success' => false, 'message' => $this->l('Număr AWB invalid.')]);
        }

        $db = Db::getInstance();
        $row = $db->getRow('SELECT `order_id`, `awb_number`, `backup_field_six` FROM `' . _DB_PREFIX_ . 'globinary_awb_tracking` WHERE `awb_number` = "' . pSQL($awbNumber) . '" OR `backup_field_three` LIKE "%(' . pSQL($awbNumber) . ')%" ORDER BY `id_globinary_awb_tracking` DESC');
        if (!$row) {
            return json_encode(['success' => false, 'message' => $this->l('AWB-ul nu a fost găsit.')]);
        }

        $mainAwb = (string)$row['awb_number'];
        $orderId = (int)$row['order_id'];
        $courier = strtoupper((string)($row['backup_field_six'] ?? 'DPD'));

        $statusRes = null;
        if ($courier === 'SAMEDAY') {
            $statusRes = $this->getSamedayStatusForAwb($awbNumber);
        } elseif ($courier === 'DSC') {
            $statusRes = $this->getDscStatusForAwb($awbNumber);
        } else {
            $credentials = $this->getDpdCredentials();
            if (!$credentials['success']) {
                return json_encode(['success' => false, 'message' => $credentials['message']]);
            }
            $statusRes = $this->getAwbStatusFromApi($credentials, $awbNumber);
        }

        if (!$statusRes || empty($statusRes['success'])) {
            $message = is_array($statusRes) && !empty($statusRes['message'])
                ? (string)$statusRes['message']
                : $this->l('Nu s-a putut actualiza statusul AWB.');

            return json_encode(['success' => false, 'message' => $message]);
        }

        $now = date('Y-m-d H:i:s');
        $operationCode = (string)($statusRes['operation_code'] ?? '');
        $where = $this->buildAwbMainWhereClause($orderId, $mainAwb);
        $updateData = array(
            'current_status' => pSQL($statusRes['status'] ?? '-'),
            'last_status_change' => pSQL($now),
        );
        if ($operationCode !== '') {
            $updateData['operation_code'] = pSQL($operationCode);
        }

        $updated = $db->update('globinary_awb_tracking', $updateData, $where);
        if (!$updated) {
            return json_encode(['success' => false, 'message' => $this->l('Nu s-a putut salva statusul AWB în baza de date.')]);
        }

        if ($operationCode !== '') {
            $this->updatePrestaShopOrderStatus($orderId, $operationCode, array($mainAwb), $courier);
        }

        return json_encode(['success' => true, 'message' => $this->l('Status actualizat cu succes.')]);
    }

    public function updateAllAwbStatuses()
    {
        $this->ensureAwbTrackingQueueColumns();
        $this->ensureStatusHistoryTable();

        $runId = date('YmdHis') . '-' . Tools::passwdGen(6);
        $this->logStatusHistory(array(
            'run_id' => $runId,
            'event_type' => 'run_start',
            'success' => 1,
            'message' => 'Cron status sync started.',
        ));

        $skipStates = $this->getCronSkippedOrderStateIds();
        if (empty($skipStates)) {
            Logger::addLog('[Globinary AWB] Cron status update skipped: no excluded order statuses configured.', 2);
            $this->logStatusHistory(array(
                'run_id' => $runId,
                'event_type' => 'run_skipped',
                'success' => 0,
                'action' => 'missing_skip_statuses',
                'message' => 'Cron skipped: no excluded order statuses configured.',
            ));
            return 0;
        }

        $db = Db::getInstance();
        $lookbackDays = $this->getCronLookbackDays();
        $cronStartDate = '2026-05-06 00:00:00';
        $batchLimit = 50;
        $skipSql = implode(',', array_map('intval', $skipStates));

        $rows = $db->executeS(
            'SELECT DISTINCT a.`order_id`, a.`awb_number`, a.`backup_field_six`, a.`failure_count`
            FROM `' . _DB_PREFIX_ . 'globinary_awb_tracking` a
            INNER JOIN `' . _DB_PREFIX_ . 'orders` o ON o.`id_order` = a.`order_id`
            WHERE a.`awb_number` <> ""
                AND o.`date_add` >= DATE_SUB(NOW(), INTERVAL ' . (int)$lookbackDays . ' DAY)
                AND o.`date_add` >= "' . pSQL($cronStartDate) . '"
                AND o.`current_state` NOT IN (' . $skipSql . ')
                AND (a.`tracking_closed` IS NULL OR a.`tracking_closed` = 0)
                AND (a.`next_check_at` IS NULL OR a.`next_check_at` <= NOW())
            ORDER BY COALESCE(a.`next_check_at`, a.`awb_date_added`, o.`date_add`) ASC
            LIMIT ' . (int)$batchLimit
        );

        $this->logStatusHistory(array(
            'run_id' => $runId,
            'event_type' => 'run_selection',
            'success' => 1,
            'message' => 'Eligible AWBs selected for this run: ' . count($rows),
            'details_json' => array(
                'lookback_days' => $lookbackDays,
                'cron_start_date' => $cronStartDate,
                'batch_limit' => $batchLimit,
                'skip_order_states' => $skipStates,
            ),
        ));

        $updated = 0;
        foreach ($rows as $row) {
            $mainAwb = (string)$row['awb_number'];
            $orderId = (int)$row['order_id'];
            $courier = strtoupper((string)($row['backup_field_six'] ?? 'DPD'));
            $where = $this->buildAwbMainWhereClause($orderId, $mainAwb);
            $order = new Order($orderId);
            $orderStatusBefore = Validate::isLoadedObject($order) ? (int)$order->current_state : null;

            $statusRes = null;
            if ($courier === 'SAMEDAY') {
                $statusRes = $this->getSamedayStatusForAwb($mainAwb);
            } elseif ($courier === 'DSC') {
                $statusRes = $this->getDscStatusForAwb($mainAwb);
            } else {
                $credentials = $this->getDpdCredentials();
                if (!$credentials['success']) {
                    $this->markAwbStatusCheckFailed($where, (int)($row['failure_count'] ?? 0));
                    $this->logStatusHistory(array(
                        'run_id' => $runId,
                        'event_type' => 'awb_failed',
                        'order_id' => $orderId,
                        'awb_number' => $mainAwb,
                        'courier' => $courier,
                        'order_status_before' => $orderStatusBefore,
                        'order_status_before_name' => $this->getOrderStateName($orderStatusBefore),
                        'action' => 'credentials_failed',
                        'success' => 0,
                        'message' => (string)($credentials['message'] ?? 'Courier credentials unavailable.'),
                    ));
                    continue;
                }
                $statusRes = $this->getAwbStatusFromApi($credentials, $mainAwb);
            }

            if (!$statusRes || empty($statusRes['success'])) {
                $this->markAwbStatusCheckFailed($where, (int)($row['failure_count'] ?? 0));
                $this->logStatusHistory(array(
                    'run_id' => $runId,
                    'event_type' => 'awb_failed',
                    'order_id' => $orderId,
                    'awb_number' => $mainAwb,
                    'courier' => $courier,
                    'order_status_before' => $orderStatusBefore,
                    'order_status_before_name' => $this->getOrderStateName($orderStatusBefore),
                    'action' => 'status_api_failed',
                    'success' => 0,
                    'message' => is_array($statusRes) && !empty($statusRes['message'])
                        ? (string)$statusRes['message']
                        : 'Courier status API failed.',
                    'details_json' => is_array($statusRes) ? $statusRes : null,
                ));
                continue;
            }

            $now = date('Y-m-d H:i:s');
            $operationCode = (string)($statusRes['operation_code'] ?? '');
            $mappedOrderStatus = $operationCode !== '' ? $this->getMappedOrderStateId($operationCode, $courier) : null;
            $trackingClosed = $mappedOrderStatus !== null && in_array((int)$mappedOrderStatus, $skipStates, true);

            $updateData = array(
                'current_status' => pSQL($statusRes['status'] ?? '-'),
                'last_status_change' => pSQL($now),
                'last_checked_at' => pSQL($now),
                'next_check_at' => pSQL(date('Y-m-d H:i:s', strtotime('+30 minutes'))),
                'tracking_closed' => $trackingClosed ? 1 : 0,
                'failure_count' => 0,
            );
            if ($operationCode !== '') {
                $updateData['operation_code'] = pSQL($operationCode);
            }

            $db->update('globinary_awb_tracking', $updateData, $where);

            if ($operationCode !== '') {
                $statusMessage = $this->updatePrestaShopOrderStatus($orderId, $operationCode, array($mainAwb), $courier);
            } else {
                $statusMessage = 'No courier operation code returned; order status not changed.';
            }

            $orderAfter = new Order($orderId);
            $orderStatusAfter = Validate::isLoadedObject($orderAfter) ? (int)$orderAfter->current_state : null;
            $action = $trackingClosed ? 'status_updated_tracking_closed' : 'status_updated';
            if ((int)$orderStatusBefore !== (int)$orderStatusAfter) {
                $action .= '_order_changed';
            }

            $this->logStatusHistory(array(
                'run_id' => $runId,
                'event_type' => 'awb_checked',
                'order_id' => $orderId,
                'awb_number' => $mainAwb,
                'courier' => $courier,
                'awb_status' => (string)($statusRes['status'] ?? '-'),
                'operation_code' => $operationCode,
                'order_status_before' => $orderStatusBefore,
                'order_status_before_name' => $this->getOrderStateName($orderStatusBefore),
                'mapped_order_status' => $mappedOrderStatus,
                'mapped_order_status_name' => $this->getOrderStateName($mappedOrderStatus),
                'order_status_after' => $orderStatusAfter,
                'order_status_after_name' => $this->getOrderStateName($orderStatusAfter),
                'action' => $action,
                'success' => 1,
                'message' => $statusMessage,
                'details_json' => array(
                    'tracking_closed' => $trackingClosed,
                    'next_check_at' => $updateData['next_check_at'],
                    'status_response' => $statusRes,
                ),
            ));

            $updated++;
        }

        $this->logStatusHistory(array(
            'run_id' => $runId,
            'event_type' => 'run_end',
            'success' => 1,
            'message' => 'Cron status sync finished. AWBs checked: ' . $updated,
            'details_json' => array('checked' => $updated),
        ));

        return $updated;
    }

    private function ensureAwbTrackingQueueColumns()
    {
        $columns = array(
            'last_checked_at' => 'DATETIME DEFAULT NULL',
            'next_check_at' => 'DATETIME DEFAULT NULL',
            'tracking_closed' => 'TINYINT(1) NOT NULL DEFAULT 0',
            'failure_count' => 'INT(11) NOT NULL DEFAULT 0',
        );

        foreach ($columns as $column => $definition) {
            $exists = Db::getInstance()->getValue(
                'SELECT COUNT(*)
                FROM INFORMATION_SCHEMA.COLUMNS
                WHERE TABLE_SCHEMA = DATABASE()
                    AND TABLE_NAME = "' . pSQL(_DB_PREFIX_ . 'globinary_awb_tracking') . '"
                    AND COLUMN_NAME = "' . pSQL($column) . '"'
            );
            if (!$exists) {
                Db::getInstance()->execute(
                    'ALTER TABLE `' . _DB_PREFIX_ . 'globinary_awb_tracking` ADD `' . bqSQL($column) . '` ' . $definition
                );
            }
        }
    }

    private function markAwbStatusCheckFailed($where, $currentFailureCount)
    {
        $nextFailureCount = max(0, (int)$currentFailureCount) + 1;
        $delayMinutes = min(1440, 30 * (int)pow(2, min($nextFailureCount - 1, 5)));
        $now = date('Y-m-d H:i:s');

        Db::getInstance()->update(
            'globinary_awb_tracking',
            array(
                'last_checked_at' => pSQL($now),
                'next_check_at' => pSQL(date('Y-m-d H:i:s', strtotime('+' . $delayMinutes . ' minutes'))),
                'failure_count' => (int)$nextFailureCount,
            ),
            $where
        );
    }

    public function ensureStatusHistoryTable()
    {
        return Db::getInstance()->execute(
            'CREATE TABLE IF NOT EXISTS `' . _DB_PREFIX_ . 'globinary_awb_status_history` (
                `id_globinary_awb_status_history` int(11) NOT NULL AUTO_INCREMENT,
                `run_id` varchar(64) DEFAULT NULL,
                `created_at` datetime NOT NULL,
                `event_type` varchar(32) NOT NULL,
                `order_id` int(11) DEFAULT NULL,
                `awb_number` varchar(255) DEFAULT NULL,
                `courier` varchar(32) DEFAULT NULL,
                `awb_status` varchar(255) DEFAULT NULL,
                `operation_code` varchar(64) DEFAULT NULL,
                `order_status_before` int(11) DEFAULT NULL,
                `order_status_before_name` varchar(255) DEFAULT NULL,
                `mapped_order_status` int(11) DEFAULT NULL,
                `mapped_order_status_name` varchar(255) DEFAULT NULL,
                `order_status_after` int(11) DEFAULT NULL,
                `order_status_after_name` varchar(255) DEFAULT NULL,
                `action` varchar(64) DEFAULT NULL,
                `success` tinyint(1) NOT NULL DEFAULT 0,
                `message` text DEFAULT NULL,
                `details_json` text DEFAULT NULL,
                PRIMARY KEY (`id_globinary_awb_status_history`),
                INDEX `idx_run_id` (`run_id`),
                INDEX `idx_created_at` (`created_at`),
                INDEX `idx_order_id` (`order_id`),
                INDEX `idx_awb_number` (`awb_number`)
            ) ENGINE=' . _MYSQL_ENGINE_ . ' DEFAULT CHARSET=utf8;'
        );
    }

    private function logStatusHistory(array $data)
    {
        $this->ensureStatusHistoryTable();

        $details = $data['details_json'] ?? null;
        if (is_array($details) || is_object($details)) {
            $details = json_encode($details, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        }

        return Db::getInstance()->insert('globinary_awb_status_history', array(
            'run_id' => pSQL((string)($data['run_id'] ?? '')),
            'created_at' => pSQL((string)($data['created_at'] ?? date('Y-m-d H:i:s'))),
            'event_type' => pSQL((string)($data['event_type'] ?? 'event')),
            'order_id' => isset($data['order_id']) ? (int)$data['order_id'] : null,
            'awb_number' => isset($data['awb_number']) ? pSQL((string)$data['awb_number']) : null,
            'courier' => isset($data['courier']) ? pSQL((string)$data['courier']) : null,
            'awb_status' => isset($data['awb_status']) ? pSQL((string)$data['awb_status']) : null,
            'operation_code' => isset($data['operation_code']) ? pSQL((string)$data['operation_code']) : null,
            'order_status_before' => isset($data['order_status_before']) ? (int)$data['order_status_before'] : null,
            'order_status_before_name' => isset($data['order_status_before_name']) ? pSQL((string)$data['order_status_before_name']) : null,
            'mapped_order_status' => isset($data['mapped_order_status']) ? (int)$data['mapped_order_status'] : null,
            'mapped_order_status_name' => isset($data['mapped_order_status_name']) ? pSQL((string)$data['mapped_order_status_name']) : null,
            'order_status_after' => isset($data['order_status_after']) ? (int)$data['order_status_after'] : null,
            'order_status_after_name' => isset($data['order_status_after_name']) ? pSQL((string)$data['order_status_after_name']) : null,
            'action' => isset($data['action']) ? pSQL((string)$data['action']) : null,
            'success' => !empty($data['success']) ? 1 : 0,
            'message' => isset($data['message']) ? pSQL((string)$data['message']) : null,
            'details_json' => $details !== null ? pSQL((string)$details) : null,
        ));
    }

    private function getOrderStateName($orderStateId)
    {
        $orderStateId = (int)$orderStateId;
        if ($orderStateId <= 0) {
            return null;
        }

        $state = new OrderState($orderStateId, (int)Configuration::get('PS_LANG_DEFAULT'));
        return Validate::isLoadedObject($state) ? (string)$state->name : null;
    }

    public function getStatusHistoryToken()
    {
        $token = (string)Configuration::get('GLOBINARYAWB_STATUS_HISTORY_TOKEN', '');
        if ($token === '') {
            $token = Tools::passwdGen(32);
            Configuration::updateValue('GLOBINARYAWB_STATUS_HISTORY_TOKEN', $token);
        }

        return $token;
    }

    private function getCronSkippedOrderStateIds()
    {
        return $this->normalizeOrderStateIds(Configuration::get('GLOBINARYAWB_CRON_SKIP_ORDER_STATES', ''));
    }

    private function normalizeOrderStateIds($value)
    {
        if (is_string($value)) {
            $value = trim($value);
            if ($value === '') {
                return array();
            }
            $value = explode(',', $value);
        }

        if (!is_array($value)) {
            return array();
        }

        $ids = array();
        foreach ($value as $id) {
            $id = (int)$id;
            if ($id > 0) {
                $ids[] = $id;
            }
        }

        return array_values(array_unique($ids));
    }

    private function getCronLookbackDays($value = null)
    {
        if ($value === null) {
            $value = Configuration::get('GLOBINARYAWB_CRON_LOOKBACK_DAYS', 30);
        }

        $days = (int)$value;
        if ($days < 1) {
            return 30;
        }
        if ($days > 365) {
            return 365;
        }

        return $days;
    }

    private function getShipmentContentsText()
    {
        return $this->normalizeShipmentContents(Configuration::get('GLOBINARYAWB_SHIPMENT_CONTENTS', ''));
    }

    private function normalizeShipmentContents($value)
    {
        $value = trim((string)$value);
        $value = preg_replace('/\s+/', ' ', $value);
        if ($value === null) {
            return '';
        }

        return Tools::substr($value, 0, 100);
    }

    private function getSamedayStatusForAwb($awbNumber)
    {
        $historyRes = $this->getSamedayStatusFromParcelHistory($awbNumber);
        if (!empty($historyRes['success'])) {
            return $historyRes;
        }

        // Fallback for older/alternative endpoints; useful for cron and legacy accounts.
        $fromTs = time() - 7200;
        $toTs = time();
        $syncRes = $this->requestSamedayStatusSync($fromTs, $toTs);
        if (empty($syncRes['success'])) {
            return array(
                'success' => false,
                'message' => (string)($historyRes['message'] ?? $syncRes['message'] ?? $this->l('Nu s-a putut interoga statusul Sameday.')),
            );
        }

        $match = $this->extractSamedayStatusFromResponse($syncRes['data'], $awbNumber);
        if (!$match) {
            return array(
                'success' => false,
                'message' => $this->l('Statusul Sameday nu a fost găsit pentru AWB-ul selectat.'),
            );
        }

        return array(
            'success' => true,
            'status' => $match['status'] ?? '-',
            'operation_code' => (string)($match['operation_code'] ?? ''),
        );
    }

    private function getDscStatusForAwb($awbNumber)
    {
        $credentials = $this->getDscCredentials();
        if (!$credentials['success']) {
            return array('success' => false, 'message' => $credentials['message']);
        }

        $resp = $this->requestDscApi(
            'GET',
            'https://app.curierdragonstar.ro/awb/status/' . urlencode($awbNumber),
            null,
            $credentials
        );

        if (empty($resp['success'])) {
            return array(
                'success' => false,
                'message' => (string)($resp['message'] ?? $this->l('Nu s-a putut interoga statusul DSC.')),
            );
        }

        $data = (array)($resp['data'] ?? array());
        $status = trim((string)($data['status'] ?? ''));
        if ($status === '') {
            $apiMessage = trim((string)($data['message'] ?? ''));
            return array(
                'success' => false,
                'message' => $apiMessage !== ''
                    ? ($this->l('DSC nu a confirmat statusul AWB: ') . $apiMessage)
                    : $this->l('Răspuns invalid de la DSC (status lipsă).')
            );
        }

        return array(
            'success' => true,
            'status' => $status,
            'operation_code' => (string)($data['statusCode'] ?? $data['status_code'] ?? $status),
        );
    }

    private function requestSamedayStatusSync($fromTs, $toTs)
    {
        $attempts = array(
            array('startTimestamp' => $fromTs, 'endTimestamp' => $toTs),
            array('startTimestamp' => $fromTs * 1000, 'endTimestamp' => $toTs * 1000),
            array('fromDate' => date('Y-m-d H:i:s', $fromTs), 'toDate' => date('Y-m-d H:i:s', $toTs)),
            array('fromDate' => date('Y-m-d\TH:i:s', $fromTs), 'toDate' => date('Y-m-d\TH:i:s', $toTs)),
            array('fromTimestamp' => $fromTs, 'toTimestamp' => $toTs),
            array('startDate' => date('Y-m-d H:i:s', $fromTs), 'endDate' => date('Y-m-d H:i:s', $toTs)),
            array('fromDate' => $fromTs * 1000, 'toDate' => $toTs * 1000),
        );

        $endpoints = array('/api/client/status-sync', '/api/client/xb-status-sync');
        $lastMessage = '';
        $mergedItems = array();

        foreach ($endpoints as $endpoint) {
            foreach ($attempts as $params) {
                $page = 1;
                $maxPages = 25;
                $countPerPage = 100;
                while ($page <= $maxPages) {
                    $query = $params;
                    $query['page'] = $page;
                    $query['countPerPage'] = $countPerPage;

                    $path = $endpoint . '?' . http_build_query($query);
                    $resp = $this->requestSamedayApi('GET', $path, null);
                    if (empty($resp['success']) || !isset($resp['data'])) {
                        if (!empty($resp['message'])) {
                            $lastMessage = (string)$resp['message'];
                        }
                        break;
                    }

                    $data = $resp['data'];
                    $items = array();
                    if (isset($data['data']) && is_array($data['data'])) {
                        $items = $data['data'];
                    } elseif (isset($data['items']) && is_array($data['items'])) {
                        $items = $data['items'];
                    } elseif (isset($data['results']) && is_array($data['results'])) {
                        $items = $data['results'];
                    } elseif (isset($data[0]) && is_array($data)) {
                        $items = $data;
                    }

                    if (!empty($items)) {
                        $mergedItems = array_merge($mergedItems, $items);
                    }

                    $pages = (int)($data['pages'] ?? $data['totalPages'] ?? $data['lastPage'] ?? 1);
                    if ($pages <= 0) {
                        $pages = 1;
                    }
                    if ($page >= $pages) {
                        break;
                    }
                    $page++;
                }
            }
        }

        if (!empty($mergedItems)) {
            return array('success' => true, 'data' => array('data' => $mergedItems));
        }

        if ($lastMessage === '') {
            $lastMessage = $this->l('Nu s-a putut interoga endpoint-ul de status Sameday.');
        }

        return array('success' => false, 'message' => $lastMessage);
    }


    private function getSamedayStatusFromParcelHistory($awbNumber)
    {
        $lastMessage = '';
        foreach ($this->buildSamedayParcelAwbCandidates($awbNumber) as $candidateAwb) {
            $resp = $this->requestSamedayApi('GET', '/api/client/parcel/' . urlencode($candidateAwb) . '/status-history', null);
            if (empty($resp['success'])) {
                if (!empty($resp['message'])) {
                    $lastMessage = (string)$resp['message'];
                }
                continue;
            }

            $match = $this->extractSamedayStatusFromHistoryResponse($resp['data'] ?? array());
            if ($match) {
                return array(
                    'success' => true,
                    'status' => $match['status'] ?? '-',
                    'operation_code' => (string)($match['operation_code'] ?? ''),
                );
            }

            $lastMessage = $this->l('Răspuns invalid de la Sameday pentru status history.');
        }

        if ($lastMessage === '') {
            $lastMessage = $this->l('Statusul Sameday nu a fost găsit pentru AWB-ul selectat.');
        }

        return array('success' => false, 'message' => $lastMessage);
    }

    private function buildSamedayParcelAwbCandidates($awbNumber)
    {
        $raw = trim((string)$awbNumber);
        if ($raw === '') {
            return array();
        }

        $candidates = array($raw);

        if (preg_match('/001$/', $raw)) {
            $base = substr($raw, 0, -3);
            if ($base !== '') {
                $candidates[] = $base;
            }
        } else {
            $candidates[] = $raw . '001';
        }

        $digitsOnly = preg_replace('/[^0-9]/', '', $raw);
        if ($digitsOnly !== '') {
            $candidates[] = $digitsOnly;
            if (preg_match('/001$/', $digitsOnly)) {
                $digitsBase = substr($digitsOnly, 0, -3);
                if ($digitsBase !== '') {
                    $candidates[] = $digitsBase;
                }
            } else {
                $candidates[] = $digitsOnly . '001';
            }
        }

        $unique = array();
        foreach ($candidates as $candidate) {
            $candidate = trim((string)$candidate);
            if ($candidate === '' || isset($unique[$candidate])) {
                continue;
            }
            $unique[$candidate] = true;
        }

        return array_keys($unique);
    }

    private function extractSamedayStatusFromHistoryResponse($data)
    {
        $summary = isset($data['expeditionStatus']) && is_array($data['expeditionStatus']) ? $data['expeditionStatus'] : array();
        if (!empty($summary)) {
            $status = $summary['statusLabel'] ?? $summary['status'] ?? $summary['statusState'] ?? '';
            $code = $summary['statusId'] ?? $summary['status_id'] ?? $summary['statusCode'] ?? '';
            if ((string)$status !== '' || (string)$code !== '') {
                return array(
                    'status' => (string)$status !== '' ? (string)$status : '-',
                    'operation_code' => (string)$code,
                );
            }
        }

        $history = isset($data['parcelHistory']) && is_array($data['parcelHistory']) ? $data['parcelHistory'] : array();
        if (empty($history)) {
            return null;
        }

        $latest = null;
        $latestTs = 0;
        foreach ($history as $item) {
            if (!is_array($item)) {
                continue;
            }
            $date = (string)($item['statusDate'] ?? '');
            $ts = $date !== '' ? (int)strtotime($date) : 0;
            if ($latest === null || $ts >= $latestTs) {
                $latest = $item;
                $latestTs = $ts;
            }
        }

        if (!is_array($latest)) {
            return null;
        }

        $status = $latest['statusLabel'] ?? $latest['status'] ?? $latest['statusState'] ?? '';
        $code = $latest['statusId'] ?? $latest['status_id'] ?? $latest['statusCode'] ?? '';

        if ((string)$status === '' && (string)$code === '') {
            return null;
        }

        return array(
            'status' => (string)$status !== '' ? (string)$status : '-',
            'operation_code' => (string)$code,
        );
    }

    private function extractSamedayStatusFromResponse($data, $awbNumber)
    {
        $items = array();
        if (isset($data['data']) && is_array($data['data'])) {
            $items = $data['data'];
        } elseif (isset($data['items']) && is_array($data['items'])) {
            $items = $data['items'];
        } elseif (isset($data['results']) && is_array($data['results'])) {
            $items = $data['results'];
        } elseif (isset($data[0]) && is_array($data)) {
            $items = $data;
        }

        foreach ($items as $item) {
            if (!is_array($item)) {
                continue;
            }
            $itemAwb = $item['awbNumber'] ?? $item['awb_number'] ?? $item['awb'] ?? null;
            if ($itemAwb === null && isset($item['awb']) && is_array($item['awb'])) {
                $itemAwb = $item['awb']['awbNumber'] ?? $item['awb']['awb_number'] ?? null;
            }
            if ($itemAwb !== null && (string)$itemAwb !== (string)$awbNumber) {
                continue;
            }
            if ($itemAwb === null) {
                continue;
            }
            $status = $item['status'] ?? $item['statusLabel'] ?? $item['statusName'] ?? $item['status_name'] ?? $item['statusDescription'] ?? null;
            $code = $item['statusId'] ?? $item['status_id'] ?? $item['statusCode'] ?? '';

            return array(
                'status' => $status ?: '-',
                'operation_code' => (string)$code,
            );
        }

        return null;
    }

    private function getAwbStatusFromApi($credentials, $awbNumber)
    {
        $payload = array(
            'userName' => $credentials['user'],
            'password' => $credentials['pass'],
            'parcels' => array(array('id' => $awbNumber)),
        );

        $response = $this->requestDpdApi('POST', 'https://api.dpd.ro/v1/track', $payload);
        if (!$response['success']) {
            return array('success' => false);
        }

        $data = $response['data'];
        if (isset($data['error'])) {
            return array('success' => false);
        }

        $operations = $data['parcels'][0]['operations'] ?? array();
        if (empty($operations)) {
            return array('success' => false);
        }

        $lastOperation = end($operations);
        return array(
            'success' => true,
            'status' => $lastOperation['description'] ?? '-',
            'operation_code' => (string)($lastOperation['operationCode'] ?? ''),
        );
    }


    private function buildAwbMainWhereClause($orderId, $mainAwb)
    {
        $escapedAwb = pSQL((string)$mainAwb);

        return ' `order_id` = ' . (int)$orderId
            . ' AND (`awb_number` = "' . $escapedAwb . '" OR `backup_field_three` LIKE "' . $escapedAwb . ' (%)%")';
    }

    private function buildTrackingUrl($courier, $awbNumber)
    {
        $awb = urlencode((string)$awbNumber);
        $courierCode = strtoupper((string)$courier);

        if ($courierCode === 'SAMEDAY') {
            return 'https://sameday.ro/#awb=' . $awb;
        }

        if ($courierCode === 'DSC') {
            return 'https://dragonstarcurier.ro/tracking-awb?awb=' . $awb;
        }

        return 'https://tracking.dpd.ro/?shipmentNumber=' . $awb;
    }

    private function sendCustomerEmail($orderId, $operationCode, $awbNumbers)
    {
        $order = new Order($orderId);
        if (!Validate::isLoadedObject($order)) {
            return false;
        }

        $customer = new Customer($order->id_customer);
        if (!Validate::isLoadedObject($customer) || !Validate::isEmail($customer->email)) {
            return false;
        }

        $messages = $this->getDpdStatusMessageMap();
        $message = isset($messages[$operationCode]) ? $messages[$operationCode] : $this->l('Statusul comenzii tale a fost actualizat.');

        $trackingLinks = '';
        foreach ($awbNumbers as $awbNumber) {
            $trackingUrl = $this->buildTrackingUrl('DPD', $awbNumber);
            $trackingLinks .= '<p>AWB: <strong>' . $awbNumber . '</strong> - <a href="' . $trackingUrl . '">Urmărește coletul</a></p>' . "\n";
        }

        $templateVars = array(
            '{firstname}' => pSQL($customer->firstname),
            '{lastname}' => pSQL($customer->lastname),
            '{order_id}' => (int)$orderId,
            '{message}' => $message,
            '{awb_list}' => $trackingLinks,
            '{shop_name}' => Configuration::get('PS_SHOP_NAME'),
            '{shop_url}' => _PS_BASE_URL_,
            '{customer_account_url}' => _PS_BASE_URL_ . '/index.php?controller=identity',
            '{order_url}' => _PS_BASE_URL_ . '/index.php?controller=order-detail&id_order=' . (int)$orderId,
            '{shop_logo}' => _PS_IMG_ . Configuration::get('PS_LOGO'),
        );

        return Mail::Send(
            (int)$order->id_lang,
            'awb_status_update',
            Mail::l('Actualizare comandă', (int)$order->id_lang),
            $templateVars,
            $customer->email,
            $customer->firstname . ' ' . $customer->lastname,
            null,
            null,
            null,
            null,
            _PS_MODULE_DIR_ . 'globinaryawbtracking/mails/',
            false,
            (int)$order->id_shop
        );
    }

    private function getDpdStatusMessageMap()
    {
        return array(
            '148' => $this->l('Expedierea ta a fost înregistrată de către expeditor.'),
            '-14' => $this->l('Comanda ta a fost livrată.'),
            '111' => $this->l('Coletul este în curs de retur către expeditor.'),
            '124' => $this->l('Coletul a fost livrat înapoi către expeditor.'),
        );
    }

    private function syncDpdSitesFromCsv($force = false)
    {
        $result = $this->importDpdSitesFromCsv($force);
        if ($result) {
            Configuration::updateValue('GLOBINARYAWB_DPD_LAST_SYNC', date('Y-m-d H:i:s'));
        }
        return $result;
    }

    private function getImportLogFilePath()
    {
        $dir = _PS_CACHE_DIR_ . 'globinaryawbtracking_logs';
        if (!is_dir($dir)) {
            @mkdir($dir, 0755, true);
        }
        if (!is_dir($dir)) {
            $dir = sys_get_temp_dir();
        }
        return rtrim($dir, '/\\') . DIRECTORY_SEPARATOR . 'dpd_import.log';
    }

    private function setDpdImportError($message)
    {
        Configuration::updateValue('GLOBINARYAWB_DPD_IMPORT_LAST_ERROR', $message);
        Logger::addLog('[Globinary AWB] DPD import error: ' . $message, 3);
        $logFile = $this->getImportLogFilePath();
        @file_put_contents($logFile, date('Y-m-d H:i:s') . ' ' . $message . "\n", FILE_APPEND);
    }

private function importDpdSitesFromCsv($force = false)
    {
        $db = Db::getInstance();
        $table = _DB_PREFIX_ . 'globinary_awb_dpd_sites';
        $csvPath = _PS_MODULE_DIR_ . 'globinaryawbtracking/data/dpd_counties.csv';
        $logFile = $this->getImportLogFilePath();

        if (!file_exists($csvPath)) {
            $this->setDpdImportError('CSV missing: ' . $csvPath);
            return false;
        }

        $existingCount = (int)$db->getValue('SELECT COUNT(*) FROM `' . pSQL($table) . '`');
        if ($existingCount > 0 && !$force) {
            return true;
        }

        if ($force && $existingCount > 0) {
            $db->execute('TRUNCATE TABLE `' . pSQL($table) . '`');
        }

        $contents = @file_get_contents($csvPath);
        if ($contents === false) {
            $this->setDpdImportError('CSV read failed: ' . $csvPath);
            return false;
        }
        $contents = str_replace("\r\n", "\n", $contents);
        $contents = str_replace("\r", "\n", $contents);
        $handle = fopen('php://temp', 'r+');
        if ($handle === false) {
            $this->setDpdImportError('CSV temp stream open failed.');
            return false;
        }
        fwrite($handle, $contents);
        rewind($handle);

        $header = fgetcsv($handle, 0, ',', '"', '\\');
        if (!$header || count($header) < 5) {
            $this->setDpdImportError('CSV header invalid or delimiter mismatch.');
            fclose($handle);
            return false;
        }

        if (isset($header[0])) {
            $header[0] = preg_replace('/^\\xEF\\xBB\\xBF/', '', $header[0]);
        }

        $expected = array(
            'id', 'countryId', 'mainSiteId', 'type', 'typeEn',
            'name', 'nameEn', 'municipality', 'municipalityEn',
            'region', 'regionEn', 'postCode', 'addressNomenclature',
            'x', 'y', 'servingDays', 'servingOfficeId', 'servingHubOfficeId'
        );

        $map = array();
        foreach ($header as $idx => $col) {
            $col = trim($col);
            if (in_array($col, $expected, true)) {
                $map[$col] = $idx;
            }
        }

        if (!isset($map['id']) || !isset($map['name']) || !isset($map['region'])) {
            $this->setDpdImportError('CSV header missing required columns.');
            fclose($handle);
            return false;
        }

        $insertedTotal = 0;
        $parsedRows = 0;

        while (($data = fgetcsv($handle, 0, ',', '"', '\\')) !== false) {
            if (!is_array($data) || (count($data) === 1 && $data[0] === null)) {
                continue;
            }

            $parsedRows++;

            if (!isset($data[$map['id']]) || $data[$map['id']] === '') {
                continue;
            }

            $row = array(
                'id' => (int)$data[$map['id']],
                'country_id' => isset($map['countryId']) ? (int)$data[$map['countryId']] : 0,
                'main_site_id' => (isset($map['mainSiteId']) && $data[$map['mainSiteId']] !== '') ? (int)$data[$map['mainSiteId']] : null,
                'type' => (isset($map['type']) && $data[$map['type']] !== '') ? pSQL($data[$map['type']]) : null,
                'type_en' => (isset($map['typeEn']) && $data[$map['typeEn']] !== '') ? pSQL($data[$map['typeEn']]) : null,
                'name' => pSQL($data[$map['name']]),
                'name_en' => (isset($map['nameEn']) && $data[$map['nameEn']] !== '') ? pSQL($data[$map['nameEn']]) : null,
                'municipality' => (isset($map['municipality']) && $data[$map['municipality']] !== '') ? pSQL($data[$map['municipality']]) : null,
                'municipality_en' => (isset($map['municipalityEn']) && $data[$map['municipalityEn']] !== '') ? pSQL($data[$map['municipalityEn']]) : null,
                'region' => pSQL($data[$map['region']]),
                'region_en' => (isset($map['regionEn']) && $data[$map['regionEn']] !== '') ? pSQL($data[$map['regionEn']]) : null,
                'post_code' => (isset($map['postCode']) && $data[$map['postCode']] !== '') ? pSQL($data[$map['postCode']]) : null,
                'address_nomenclature' => (isset($map['addressNomenclature']) && $data[$map['addressNomenclature']] !== '') ? (int)$data[$map['addressNomenclature']] : null,
                'x' => (isset($map['x']) && $data[$map['x']] !== '') ? (float)$data[$map['x']] : null,
                'y' => (isset($map['y']) && $data[$map['y']] !== '') ? (float)$data[$map['y']] : null,
                'serving_days' => (isset($map['servingDays']) && $data[$map['servingDays']] !== '') ? pSQL($data[$map['servingDays']]) : null,
                'serving_office_id' => (isset($map['servingOfficeId']) && $data[$map['servingOfficeId']] !== '') ? (int)$data[$map['servingOfficeId']] : null,
                'serving_hub_office_id' => (isset($map['servingHubOfficeId']) && $data[$map['servingHubOfficeId']] !== '') ? (int)$data[$map['servingHubOfficeId']] : null,
            );
            if ($db->insert('globinary_awb_dpd_sites', $row, true, true)) {
                $insertedTotal += 1;
            } else {
                @file_put_contents($logFile, date('Y-m-d H:i:s') . ' row insert failed: ' . $db->getMsgError() . "
", FILE_APPEND);
            }
        }

        fclose($handle);

        if ($parsedRows === 0) {
            $this->setDpdImportError('No data rows parsed. Check CSV delimiter/encoding.');
            return false;
        }

        if ($insertedTotal <= 0) {
            $this->setDpdImportError('No rows inserted. Check CSV header/encoding and permissions.');
            return false;
        }

        return true;
    }


    private function getDpdPickupWindow()
    {
        $start = (string)Configuration::get('GLOBINARYAWB_DPD_PICKUP_START', '15:00');
        $end = (string)Configuration::get('GLOBINARYAWB_DPD_PICKUP_END', '15:30');

        if (!preg_match('/^\\d{2}:\\d{2}$/', $start)) {
            $start = '15:00';
        }
        if (!preg_match('/^\\d{2}:\\d{2}$/', $end)) {
            $end = '15:30';
        }

        return array('start' => $start, 'end' => $end);
    }
}
