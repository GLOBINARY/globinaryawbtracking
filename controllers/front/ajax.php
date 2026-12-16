<?php

class GlobinaryawbtrackingAjaxModuleFrontController extends ModuleFrontController
{
    public $ajax = true;

    protected function displayMaintenancePage()
    {
        return;
    }

    public function postProcess()
    {
        require_once _PS_MODULE_DIR_ . 'globinaryawbtracking/ajax.php';
        exit;
    }
}
