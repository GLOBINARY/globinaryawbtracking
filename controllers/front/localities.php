<?php
/**
 * Public, read-only list of DPD localities for one county, used by the front-office address picker.
 * Exposes only the public DPD nomenclator (name, commune, single postcode). No token, no write action,
 * nothing about orders or customers. Answers 404 while the picker toggle is off.
 *
 * GET /module/globinaryawbtracking/localities?id_state=360
 */
if (!defined('_PS_VERSION_')) {
    exit;
}

class GlobinaryawbtrackingLocalitiesModuleFrontController extends ModuleFrontController
{
    public $ssl = true;
    public $ajax = true;

    protected function displayMaintenancePage()
    {
        return;
    }

    /**
     * Emits JSON and stops (otherwise the front controller goes on to render a page without a template).
     */
    private function respond(array $payload, $status = 200, $cacheSeconds = 0)
    {
        http_response_code($status);
        header('Content-Type: application/json; charset=utf-8');
        header('X-Robots-Tag: noindex');
        if ($cacheSeconds > 0) {
            header('Cache-Control: public, max-age=' . (int)$cacheSeconds);
        } else {
            header('Cache-Control: no-store');
        }
        echo json_encode($payload);
        exit;
    }

    public function initContent()
    {
        /** @var Globinaryawbtracking $module */
        $module = $this->module;
        if (!$module->isFoLocalityPickerEnabled()) {
            $this->respond(array('ok' => false), 404);
        }

        $idState = (int)Tools::getValue('id_state');
        if ($idState <= 0) {
            $this->respond(array('ok' => false), 400);
        }

        $items = $module->getFoLocalities($idState);
        $this->respond(array('ok' => true, 'items' => $items), 200, $items ? 86400 : 0);
    }
}
