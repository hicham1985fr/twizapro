<?php
/**
 * TWIZA Super Tags — a tag's page: /tag/{id}-{name}, its products, and above
 * them the chips that narrow it (phase 3).
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  A ProductListingFrontController, with the univers pages' two lessons:  │
 * │   · it is not a ModuleFrontController — the module is fetched here;    │
 * │   · it sets NO php_self — FrontController::init would build the       │
 * │     canonical link without the id and throw (a 500 on the web only).  │
 * │  An unknown or switched-off tag answers 404; a wrong name in the       │
 * │  address answers 301 to the right one.                                 │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * @license Proprietary
 */

if (!defined('_PS_VERSION_')) {
    exit;
}

require_once _PS_MODULE_DIR_ . 'twizasupertags/config/autoload.php';

use PrestaShop\PrestaShop\Core\Product\Search\ProductSearchQuery;
use PrestaShop\PrestaShop\Core\Product\Search\SortOrder;
use Twiza\SuperTags\Application\TagPages;
use Twiza\SuperTags\Infrastructure\TagProductSearchProvider;
use Twiza\SuperTags\Infrastructure\TagProductsQuery;

class TwizasupertagsTagModuleFrontController extends ProductListingFrontController
{
    /** @var TwizaSuperTags */
    public $module;

    /** @var TagPages */
    private $pages;

    /** @var array<string, mixed>|null */
    private $tag;

    /** @var int */
    private $chip = 0;

    /** @var bool */
    private $notFound = false;

    public function __construct()
    {
        $this->module = Module::getInstanceByName('twizasupertags');
        parent::__construct();
    }

    public function init()
    {
        parent::init();
        $this->pages = new TagPages();
        $idLang = (int) $this->context->language->id;
        $id = (int) Tools::getValue('id_stag');
        $this->tag = $id > 0 ? $this->pages->tag($id, $idLang) : null;

        if ($this->tag === null) {
            header('HTTP/1.1 404 Not Found');
            header('Status: 404 Not Found');
            $this->notFound = true;

            return;
        }

        if ((string) Tools::getValue('rewrite') !== $this->tag['rewrite']) {
            Tools::redirect($this->pages->link($id, $idLang), __PS_BASE_URI__, null, 'HTTP/1.1 301 Moved Permanently');
        }

        /* a chip that is not one of this page's is ignored, never an empty page */
        $chip = (int) Tools::getValue('chip');
        $chips = array_column($this->pages->chips($id, 0, $idLang), 'id');
        $this->chip = in_array($chip, $chips, true) ? $chip : 0;
    }

    public function initContent()
    {
        parent::initContent();

        if ($this->notFound) {
            $this->setTemplate('errors/404');

            return;
        }

        $idLang = (int) $this->context->language->id;
        $this->context->smarty->assign([
            'st_tag' => $this->tag + ['count' => $this->pages->count((int) $this->tag['id'])],
            'st_chips' => $this->pages->chips((int) $this->tag['id'], $this->chip, $idLang),
            'st_all_url' => $this->pages->link((int) $this->tag['id'], $idLang),
            'st_chip' => $this->chip,
        ]);

        $this->doProductSearch('../../../modules/twizasupertags/views/templates/front/tag.tpl', [
            'entity' => 'ts_stag',
            'id_stag' => (int) $this->tag['id'],
        ]);
    }

    public function getListingLabel()
    {
        return (string) ($this->tag['name'] ?? '');
    }

    protected function getProductSearchQuery()
    {
        $query = new ProductSearchQuery();
        $query->setSortOrder(new SortOrder('product', 'date_add', 'desc'));

        return $query;
    }

    protected function getDefaultProductSearchProvider()
    {
        return new TagProductSearchProvider(new TagProductsQuery(), (int) $this->tag['id'], $this->chip, [
            (new SortOrder('product', 'date_add', 'desc'))->setLabel($this->module->tShop('Newest first')),
            (new SortOrder('product', 'name', 'asc'))->setLabel($this->getTranslator()->trans('Name, A to Z', [], 'Shop.Theme.Catalog')),
        ]);
    }

    public function getCanonicalURL()
    {
        return $this->notFound ? '' : $this->pages->link((int) $this->tag['id'], (int) $this->context->language->id);
    }

    public function getBreadcrumbLinks()
    {
        $breadcrumb = parent::getBreadcrumbLinks();

        if (!$this->notFound) {
            $breadcrumb['links'][] = ['title' => (string) $this->tag['name'], 'url' => $this->getCanonicalURL()];
        }

        return $breadcrumb;
    }

    public function getTemplateVarPage()
    {
        $page = parent::getTemplateVarPage();

        if ($this->notFound) {
            return $page;
        }

        $page['meta']['title'] = $this->tag['meta_title'] !== '' ? $this->tag['meta_title'] : (string) $this->tag['name'];

        if ($this->tag['meta_description'] !== '') {
            $page['meta']['description'] = $this->tag['meta_description'];
        }

        /* a narrowed page is the same page: one address for search engines */
        if ($this->chip > 0) {
            $page['meta']['robots'] = 'noindex';
        }

        $page['body_classes']['tw-stag-page'] = true;

        return $page;
    }
}
