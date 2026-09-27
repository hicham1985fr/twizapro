<?php
/**
 * TWIZA Solidarity — one main tag, opened inside one place.
 *
 * /module/twizasolidarity/tag?id_tag=209&id_context=195 is « هدايا » within
 * « زرابي بجعد ». With no context the tag's own category page is the right
 * answer, and this controller sends the visitor there rather than drawing a
 * second copy of it.
 *
 * It extends ProductListingFrontController — the same base as a category page
 * — so sorting, paging and the product cards are the shop's own; the only
 * thing supplied here is WHICH products (TagProductSearchProvider).
 *
 * @license Proprietary
 */

use PrestaShop\PrestaShop\Core\Product\Search\ProductSearchQuery;
use PrestaShop\PrestaShop\Core\Product\Search\SortOrder;
use Twiza\Solidarity\Infrastructure\Persistence\TagRepository;
use Twiza\Solidarity\Infrastructure\Search\TagProductSearchProvider;

if (!defined('_PS_VERSION_')) {
    exit;
}

class TwizasolidarityTagModuleFrontController extends ProductListingFrontController
{
    /**
     * Public because the core treats this as a module front controller and
     * other modules look for the property (blockwishlist carries the same note).
     *
     * @var TwizaSolidarity
     */
    public $module;

    /** @var Category */
    private $tag;

    /** @var Category */
    private $place;

    /** @var TagRepository */
    private $repository;

    public function __construct()
    {
        /** @var TwizaSolidarity $module */
        $module = Module::getInstanceByName('twizasolidarity');
        $this->module = $module;

        parent::__construct();

        $this->controller_type = 'modulefront';
    }

    public function init()
    {
        parent::init();

        $this->repository = new TagRepository();
        $idLang = (int) $this->context->language->id;
        $idTag = (int) Tools::getValue('id_tag');
        $idContext = (int) Tools::getValue('id_context');

        if (!$this->repository->isTag($idTag)) {
            Tools::redirect('index.php?controller=404');
        }

        $this->tag = new Category($idTag, $idLang);

        if (!$this->tag->active) {
            Tools::redirect('index.php?controller=404');
        }

        if ($idContext < 1) {
            Tools::redirect($this->context->link->getCategoryLink($this->tag));
        }

        $this->place = new Category($idContext, $idLang);

        if (!Validate::isLoadedObject($this->place) || !$this->place->active) {
            Tools::redirect($this->context->link->getCategoryLink($this->tag));
        }
    }

    public function initContent()
    {
        parent::initContent();

        $this->context->smarty->assign([
            'ts_tag' => ['id' => (int) $this->tag->id, 'name' => $this->tag->name,
                'url' => $this->context->link->getCategoryLink($this->tag)],
            'ts_place' => ['id' => (int) $this->place->id, 'name' => $this->place->name,
                'url' => $this->context->link->getCategoryLink($this->place)],
            /* The other doors of the same place, so a visitor can move from
               « هدايا » to « فنّ المائدة » without going back. */
            'ts_tag_strip' => $this->module->tagStripFor((int) $this->place->id, (int) $this->tag->id),
        ]);

        /* A path RELATIVE TO THE THEME's templates, not « module:… »: the
           listing controller resolves its template through TemplateFinder,
           which knows no module: prefix (blockwishlist does the same). */
        $this->doProductSearch('../../../modules/twizasolidarity/views/templates/front/tag.tpl', [
            'entity' => 'ts_tag',
            'id_tag' => (int) $this->tag->id,
            'id_context' => (int) $this->place->id,
        ]);
    }

    public function getListingLabel()
    {
        return sprintf('%s — %s', $this->tag->name, $this->place->name);
    }

    protected function getProductSearchQuery()
    {
        $query = new ProductSearchQuery();
        $query->setSortOrder(new SortOrder('product', 'position', 'asc'));

        return $query;
    }

    protected function getDefaultProductSearchProvider()
    {
        /* No price sort, on purpose: this module never reads a selling price
           (topic 9 — PrestaShop owns what a customer pays). The tag's own
           category page, one click away, sorts by price. */
        $translator = $this->getTranslator();
        $sortOrders = [
            (new SortOrder('product', 'position', 'asc'))
                ->setLabel($translator->trans('Relevance', [], 'Shop.Theme.Catalog')),
            (new SortOrder('product', 'name', 'asc'))
                ->setLabel($translator->trans('Name, A to Z', [], 'Shop.Theme.Catalog')),
            (new SortOrder('product', 'date_add', 'desc'))
                ->setLabel($translator->trans('Newest', [], 'Shop.Theme.Catalog')),
        ];

        return new TagProductSearchProvider($this->repository, (int) $this->tag->id,
            (int) $this->place->id, $sortOrders);
    }

    public function getBreadcrumbLinks()
    {
        $breadcrumb = parent::getBreadcrumbLinks();
        $breadcrumb['links'][] = ['title' => $this->place->name,
            'url' => $this->context->link->getCategoryLink($this->place)];
        $breadcrumb['links'][] = ['title' => $this->tag->name,
            'url' => $this->context->link->getModuleLink('twizasolidarity', 'tag',
                ['id_tag' => (int) $this->tag->id, 'id_context' => (int) $this->place->id])];

        return $breadcrumb;
    }

    public function getTemplateVarPage()
    {
        $page = parent::getTemplateVarPage();
        $page['meta']['title'] = $this->getListingLabel();
        $page['meta']['robots'] = 'noindex';
        $page['body_classes']['tw-tag-page'] = true;

        return $page;
    }
}
