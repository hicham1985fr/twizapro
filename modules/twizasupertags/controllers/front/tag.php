<?php
/**
 * TWIZA Super Tags — a tag's page: /tag/{id}-{name}, its products, above
 * them the chips that narrow it (phase 3), beside them the filter (phase 4:
 * Univers, Type, Matière, Prix — the category page's layout, left column).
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
use PrestaShop\PrestaShop\Core\Product\Search\ProductSearchResult;
use PrestaShop\PrestaShop\Core\Product\Search\SortOrder;
use Twiza\SuperTags\Application\TagFacets;
use Twiza\SuperTags\Application\TagPages;
use Twiza\SuperTags\Domain\TagFilters;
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

    /** @var TagFilters|null */
    private $filters = null;

    /** @var TagFacets|null */
    private $facets = null;

    /** @var array<string, mixed>|null the panel, built once for the facets and the chips */
    private $facetView = null;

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
            /* a renamed tag: same page under its new name — the chip, the
               filters, the sort and the page travel with it */
            $keep = array_diff_key($_GET, array_flip(['fc', 'module', 'controller', 'id_stag', 'rewrite', 'isolang', 'id_lang']));
            $to = $this->pages->link($id, $idLang);
            Tools::redirect($keep === [] ? $to : $to . (strpos($to, '?') === false ? '?' : '&') . http_build_query($keep),
                __PS_BASE_URI__, null, 'HTTP/1.1 301 Moved Permanently');
        }

        /* a chip that is not one of this page's is ignored, never an empty page */
        $chip = (int) Tools::getValue('chip');
        $chips = array_column($this->pages->chips($id, 0, $idLang), 'id');
        $this->chip = in_array($chip, $chips, true) ? $chip : 0;

        $this->facets = new TagFacets(null, $this->pages);
        $this->filters = $this->facets->filters($_GET, $id, $this->chip, $idLang);
    }

    /** The category page's layout: the filter in the left column (right, in Arabic). */
    public function getLayout()
    {
        return $this->notFound ? parent::getLayout() : $this->context->shop->theme->getLayoutPath('layout-left-column');
    }

    /**
     * The filter panel, where PrestaShop puts a category's: in
     * $listing.rendered_facets — so the theme's « show the filters » button,
     * its phone drawer and its ajax refresh all work as on a category page.
     */
    protected function renderFacets(ProductSearchResult $result)
    {
        $view = $this->facetView();

        if ($view === null || ($view['facets'] === [] && $view['price'] === null && !$view['any'])) {
            return '';
        }

        return $this->context->smarty->fetch('module:twizasupertags/views/templates/front/facets.tpl');
    }

    /** What narrows the page, as chips above the products — where a category page puts them. */
    protected function renderActiveFilters(ProductSearchResult $result)
    {
        if ($this->facetView() === null) {
            return '';
        }

        return $this->context->smarty->fetch('module:twizasupertags/views/templates/front/active-filters.tpl');
    }

    /** @return array<string, mixed>|null */
    private function facetView()
    {
        if ($this->notFound || $this->facets === null) {
            return null;
        }

        if ($this->facetView === null) {
            $this->facetView = $this->facets->view((int) $this->tag['id'], $this->chip, $this->filters, (int) $this->context->language->id, [
                'categorie' => $this->module->tShop('Category'),
                'univers' => $this->module->tShop('Univers'),
                'type' => $this->module->tShop('Type'),
                'matiere' => $this->module->tShop('Material'),
                'price' => $this->module->tShop('Price'),
            ], (string) Tools::getValue('order'));
            $this->context->smarty->assign('st_facets', $this->facetView);
        }

        return $this->facetView;
    }

    public function setMedia()
    {
        parent::setMedia();
        $this->registerStylesheet('twizasupertags-tag', 'modules/twizasupertags/views/css/tag.1.css', ['media' => 'all', 'priority' => 200]);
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
        ], $this->filters ? $this->filters->forQuery(TagFacets::FACETS) : []);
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
        if ($this->chip > 0 || ($this->filters && !$this->filters->isEmpty())) {
            $page['meta']['robots'] = 'noindex';
        }

        $page['body_classes']['tw-stag-page'] = true;

        return $page;
    }
}
