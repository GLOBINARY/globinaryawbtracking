<?php
/**
 * Back-office AJAX for the AWB tab on the order page (issue / delete / print AWB, prices, localities...).
 *
 * As a ModuleAdminController it only answers to a logged-in employee with a valid admin token and
 * view access to this (hidden) tab; PrestaShop checks all of that before postProcess().
 */
if (!defined('_PS_VERSION_')) {
    exit;
}

class AdminGlobinaryAwbAjaxController extends ModuleAdminController
{
    public function __construct()
    {
        $this->bootstrap = false;
        $this->ajax = true;
        parent::__construct();
    }

    public function postProcess()
    {
        if (!$this->checkToken() || !$this->access('view')) {
            $this->respond(json_encode(array('success' => false, 'message' => 'Access denied')), 403);
        }

        /** @var Globinaryawbtracking $module */
        $module = $this->module;
        $this->respond($module->handleBoAjax((string)Tools::getValue('action')));
    }

    private function respond($body, $status = 200)
    {
        http_response_code($status);
        echo $body;
        exit;
    }
}
