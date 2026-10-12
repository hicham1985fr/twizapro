<?php
/**
 * TWIZA Keywords — the suggestions under the search box, as JSON
 * (owner, 2026-10-12, Marketplace step 4). Read-only, GET only.
 *
 * Asked by the theme's custom.4.js ▸ searchSuggest while a shopper types;
 * everything it answers is built by SuggestionService.
 *
 * @license Proprietary
 */
require_once dirname(__DIR__, 2) . '/config/autoload.php';

use Twiza\Keywords\Application\SuggestionService;

if (!defined('_PS_VERSION_')) {
    exit;
}

class TwizaKeywordsSuggestModuleFrontController extends ModuleFrontController
{
    /** @var bool */
    public $ssl = true;

    public function __construct()
    {
        parent::__construct();
        // FrontController sets `ajax` from the request; this answer is JSON
        // whatever the URL says, so it is set after.
        $this->ajax = true;
    }

    public function displayAjax()
    {
        $q = (string) Tools::getValue('q', '');

        try {
            $data = (new SuggestionService($this->context))->suggest($q);
        } catch (\Throwable $e) {
            $data = ['q' => $q, 'words' => [], 'categories' => [], 'products' => [], 'total' => 0];
        }

        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: private, max-age=60');
        header('X-Robots-Tag: noindex');
        $this->ajaxRender(json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    }
}
