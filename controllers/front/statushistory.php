<?php

class GlobinaryawbtrackingStatushistoryModuleFrontController extends ModuleFrontController
{
    public $ajax = true;
    public $ssl = true;

    protected function displayMaintenancePage()
    {
        return;
    }

    public function postProcess()
    {
        require_once _PS_MODULE_DIR_ . 'globinaryawbtracking/check-status-history.php';
        exit;
    }
}
