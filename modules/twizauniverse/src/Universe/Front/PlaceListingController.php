<?php
/**
 * TWIZA Universe — a region's or a city's page (ADR-331 §6, step 4): the one
 * template, its words written in the module, its products listed by the shop.
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  A ProductListingFrontController, like the univers page, and with its  │
 * │  two lessons (memory: twiza-univers-module):                           │
 * │   · it is not a ModuleFrontController — the module is fetched here;    │
 * │   · it sets NO php_self — FrontController::init would build the       │
 * │     canonical link without the id and throw (a 500 on the web only).  │
 * │  A place without a page answers 404 where it was asked; a wrong name  │
 * │  in the address answers 301 to the right one.                         │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * @license Proprietary
 */

namespace Twiza\Universe\Universe\Front;

use PrestaShop\PrestaShop\Core\Product\Search\ProductSearchQuery;
use PrestaShop\PrestaShop\Core\Product\Search\SortOrder;
use Twiza\Universe\Universe\Application\PlacePages;
use Twiza\Universe\Universe\Application\UniverseDirectory;
use Twiza\Universe\Universe\Infrastructure\PlaceProductSearchProvider;
use Twiza\Universe\Universe\Infrastructure\PlaceProductsQuery;

if (!defined('_PS_VERSION_')) {
    exit;
}

abstract class PlaceListingController extends \ProductListingFrontController
{
    /** @var \TwizaUniverse */
    public $module;

    /** @var PlacePages */
    protected $places;

    /** @var array<string, mixed>|null */
    protected $place;

    /** @var array<string, mixed> */
    protected $view = [];

    /** @var bool */
    protected $notFound = false;

    /** region | city */
    abstract protected function level(): string;

    public function __construct()
    {
        $this->module = \Module::getInstanceByName('twizauniverse');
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

        $this->places = new PlacePages();
        $idLang = (int) $this->context->language->id;
        $id = (int) \Tools::getValue('id_place');
        $this->place = $id > 0 ? $this->places->place($this->level(), $id, $idLang) : null;

        if ($this->place === null || !$this->places->exists($this->place)) {
            header('HTTP/1.1 404 Not Found');
            header('Status: 404 Not Found');
            $this->notFound = true;

            return;
        }

        if ((string) \Tools::getValue('rewrite') !== $this->place['slug']) {
            \Tools::redirect($this->places->link($this->level(), $id, $idLang), __PS_BASE_URI__, null, 'HTTP/1.1 301 Moved Permanently');
        }

        $this->view = $this->places->view($this->place, $idLang);
    }

    public function initContent()
    {
        parent::initContent();

        if ($this->notFound) {
            $this->setTemplate('errors/404');

            return;
        }

        $this->context->smarty->assign([
            'ts_place' => $this->view,
            'ts_universe_index' => (new UniverseDirectory())->indexLink((int) $this->context->language->id),
        ]);

        $this->doProductSearch('../../../modules/twizauniverse/views/templates/front/place.tpl', [
            'entity' => 'ts_place',
            'id_place' => (int) $this->place['id'],
        ]);
    }

    public function getListingLabel()
    {
        return (string) ($this->place['name'] ?? '');
    }

    protected function getProductSearchQuery()
    {
        $query = new ProductSearchQuery();
        $query->setSortOrder(new SortOrder('product', 'date_add', 'desc'));

        return $query;
    }

    protected function getDefaultProductSearchProvider()
    {
        $translator = $this->getTranslator();

        return new PlaceProductSearchProvider(new PlaceProductsQuery(), $this->level(), (int) $this->place['id'], [
            (new SortOrder('product', 'date_add', 'desc'))->setLabel($this->module->tShop('Newest first')),
            (new SortOrder('product', 'name', 'asc'))->setLabel($translator->trans('Name, A to Z', [], 'Shop.Theme.Catalog')),
        ]);
    }

    public function getCanonicalURL()
    {
        return $this->notFound ? '' : $this->places->link($this->level(), (int) $this->place['id'], (int) $this->context->language->id);
    }

    public function getBreadcrumbLinks()
    {
        $breadcrumb = parent::getBreadcrumbLinks();

        if ($this->notFound) {
            return $breadcrumb;
        }

        $idLang = (int) $this->context->language->id;
        $breadcrumb['links'][] = ['title' => $this->module->tShop('Univers'), 'url' => (new UniverseDirectory())->indexLink($idLang)];

        if (!empty($this->view['parent'])) {
            $breadcrumb['links'][] = ['title' => $this->view['parent']['name'], 'url' => $this->view['parent']['url']];
        }

        $breadcrumb['links'][] = ['title' => (string) $this->place['name'], 'url' => $this->getCanonicalURL()];

        return $breadcrumb;
    }

    public function getTemplateVarPage()
    {
        $page = parent::getTemplateVarPage();

        if ($this->notFound) {
            return $page;
        }

        $page['meta']['title'] = $this->view['meta_title'] !== '' ? $this->view['meta_title']
            : $this->module->tShop('%place%: crafts and creations', ['%place%' => (string) $this->place['name']]);

        if ($this->view['meta_description'] !== '') {
            $page['meta']['description'] = $this->view['meta_description'];
        } elseif ($this->view['tagline'] !== '') {
            $page['meta']['description'] = $this->view['tagline'];
        }

        if (!$this->view['indexable'] || !PageVisibility::isPublic()) {
            $page['meta']['robots'] = 'noindex';
        }

        $page['body_classes']['tw-place-page'] = true;
        $page['body_classes']['tw-place-' . $this->level()] = true;

        return $page;
    }
}
