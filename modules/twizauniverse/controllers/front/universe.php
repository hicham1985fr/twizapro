<?php
/**
 * TWIZA Universe — one univers' page: /univers/{rewrite} (ADR-331 step 2).
 *
 * Its photo, name, line and story, the univers that lie inside it, then its
 * products through the shop's own listing (sorting, paging, cards). « Maroc »
 * is the Marketplace for now (ADR-331 §8): its address is sent there. No
 * maker is named.
 *
 * @license Proprietary
 */

use PrestaShop\PrestaShop\Core\Product\Search\ProductSearchQuery;
use PrestaShop\PrestaShop\Core\Product\Search\SortOrder;
use Twiza\Universe\Geography\Infrastructure\GeographyRepository;
use Twiza\Universe\Universe\Application\UniverseDirectory;
use Twiza\Universe\Universe\Infrastructure\UniverseProductSearchProvider;
use Twiza\Universe\Universe\Infrastructure\UniverseRepository;

if (!defined('_PS_VERSION_')) {
    exit;
}

class TwizauniverseUniverseModuleFrontController extends ProductListingFrontController
{
    /** @var TwizaUniverse */
    public $module;

    /** @var UniverseRepository */
    private $repository;

    /** @var array<string, mixed> */
    private $universe = [];

    /** An unknown or switched-off univers: answered 404 here, as CategoryController does, not redirected. */
    private $notFound = false;

    /** A product listing is not a ModuleFrontController, so the module is not handed over: fetched here. */
    public function __construct()
    {
        $this->module = Module::getInstanceByName('twizauniverse');
        parent::__construct();
    }

    public function init()
    {
        parent::init();

        /* 2026-10-12 — unpublished while TS_UNIVERSE_PAGES_PUBLIC is 0: a
           visitor gets 404, an employee logged into the back office sees it. */
        if (\Twiza\Universe\Universe\Front\PageVisibility::hiddenFromThisVisitor()) {
            header('HTTP/1.1 404 Not Found');
            header('Status: 404 Not Found');
            $this->notFound = true;

            return;
        }

        $this->repository = new UniverseRepository();
        $idLang = (int) $this->context->language->id;
        $rewrite = (string) Tools::getValue('rewrite');
        $id = $rewrite !== '' ? $this->repository->idByRewrite($rewrite, $idLang) : (int) Tools::getValue('id_universe');

        /* A link shared in another language still lands on the right univers. */
        if ($id < 1 && $rewrite !== '') {
            foreach (Language::getLanguages(true) as $language) {
                $id = $this->repository->idByRewrite($rewrite, (int) $language['id_lang']);

                if ($id > 0) {
                    break;
                }
            }
        }

        $row = $id > 0 ? $this->repository->get($id, $idLang) : null;

        if ($row === null || (int) $row['active'] !== 1) {
            header('HTTP/1.1 404 Not Found');
            header('Status: 404 Not Found');
            $this->notFound = true;

            return;
        }

        if ((int) $row['is_root'] === 1) {
            Tools::redirect($this->context->link->getCategoryLink((int) Configuration::get('PS_HOME_CATEGORY')),
                __PS_BASE_URI__, null, 'HTTP/1.1 302 Found');
        }

        $this->universe = $row;
    }

    public function initContent()
    {
        parent::initContent();

        if ($this->notFound) {
            $this->setTemplate('errors/404');

            return;
        }

        $idLang = (int) $this->context->language->id;
        $directory = new UniverseDirectory($this->repository);
        $card = $directory->card($this->universe + ['products' => $this->repository->countProducts((int) $this->universe['id_ts_universe'])], $idLang);
        $regionName = '';

        if ($card['id_region'] > 0) {
            foreach ((new GeographyRepository())->listRegions($idLang) as $region) {
                if ((int) $region['id_ts_geo_region'] === (int) $card['id_region']) {
                    $regionName = (string) $region['name'];
                }
            }
        }

        $this->context->smarty->assign([
            'ts_universe' => $card + [
                'story' => (string) ($this->universe['story'] ?? ''),
                'region' => $regionName,
                'region_url' => $card['id_region'] > 0 ? (new \Twiza\Universe\Universe\Application\PlacePages())->link('region', (int) $card['id_region'], $idLang) : '',
            ],
            'ts_universe_inside' => $directory->inside((int) $this->universe['id_ts_universe'], $idLang),
            'ts_universe_index' => $directory->indexLink($idLang),
        ]);

        /* A path RELATIVE TO THE THEME's templates: the listing controller
           resolves its template through TemplateFinder (no module: prefix). */
        $this->doProductSearch('../../../modules/twizauniverse/views/templates/front/universe.tpl', [
            'entity' => 'ts_universe',
            'id_universe' => (int) $this->universe['id_ts_universe'],
        ]);
    }

    public function getListingLabel()
    {
        return (string) ($this->universe['name'] ?? '');
    }

    protected function getProductSearchQuery()
    {
        $query = new ProductSearchQuery();
        $query->setSortOrder(new SortOrder('product', 'position', 'desc'));

        return $query;
    }

    protected function getDefaultProductSearchProvider()
    {
        $translator = $this->getTranslator();

        return new UniverseProductSearchProvider($this->repository, (int) $this->universe['id_ts_universe'], [
            (new SortOrder('product', 'position', 'desc'))->setLabel($translator->trans('Relevance', [], 'Shop.Theme.Catalog')),
            (new SortOrder('product', 'name', 'asc'))->setLabel($translator->trans('Name, A to Z', [], 'Shop.Theme.Catalog')),
            (new SortOrder('product', 'date_add', 'desc'))->setLabel($this->module->tShop('Newest first')),
        ]);
    }

    public function getBreadcrumbLinks()
    {
        $breadcrumb = parent::getBreadcrumbLinks();

        if ($this->notFound) {
            return $breadcrumb;
        }

        $directory = new UniverseDirectory($this->repository);
        $idLang = (int) $this->context->language->id;
        $breadcrumb['links'][] = ['title' => $this->module->tShop('Univers'), 'url' => $directory->indexLink($idLang)];
        $breadcrumb['links'][] = ['title' => (string) $this->universe['name'],
            'url' => $directory->link((int) $this->universe['id_ts_universe'], (string) $this->universe['link_rewrite'], false, $idLang)];

        return $breadcrumb;
    }

    public function getTemplateVarPage()
    {
        $page = parent::getTemplateVarPage();

        if ($this->notFound) {
            return $page;
        }

        $page['meta']['title'] = (string) ($this->universe['meta_title'] ?: $this->universe['name']);

        if (!empty($this->universe['meta_description'])) {
            $page['meta']['description'] = (string) $this->universe['meta_description'];
        }

        /* An employee looking at an unpublished univers page: never indexed. */
        if (!\Twiza\Universe\Universe\Front\PageVisibility::isPublic()) {
            $page['meta']['robots'] = 'noindex';
        }

        $page['body_classes']['tw-universe-page'] = true;

        return $page;
    }
}
