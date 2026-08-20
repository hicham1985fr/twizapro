<?php
if (!defined('_PS_VERSION_')) {
    exit;
}

require_once _PS_MODULE_DIR_ . 'cooperativemaker/classes/Cooperative.php';

class CooperativemakerDetailModuleFrontController extends ModuleFrontController
{
    public $php_self = 'cooperativemaker-detail';

    /** How many other cooperatives the page suggests at its foot. */
    const RELATED_LIMIT = 4;

    /**
     * The detail page is driven by the ?id_cooperative= query parameter.
     * PrestaShop's default canonical redirect rebuilds a "clean" URL without
     * that parameter and 302-redirects to it, which loses id_cooperative and
     * makes the controller 404. Disable canonicalisation for this controller.
     */
    public function canonicalRedirection($canonicalURL = '')
    {
        return;
    }

    public function initContent()
    {
        parent::initContent();

        $idCooperative = (int) Tools::getValue('id_cooperative');
        $cooperative = new Cooperative($idCooperative, (int) $this->context->language->id);

        if (!Validate::isLoadedObject($cooperative) || !(int) $cooperative->active) {
            Tools::redirect('index.php?controller=404');
        }

        $row = [
            'id_cooperative' => (int) $cooperative->id,
            'id_territoire' => (int) $cooperative->id_territoire,
            'name' => $cooperative->name,
            'description' => $cooperative->description,
            'link_rewrite' => $cooperative->link_rewrite,
        ];
        $prepared = $this->module->prepareCooperatives([$row]);

        $products = $this->getPresentedProducts($cooperative->getProductIds());

        $this->context->smarty->assign([
            'cooperative' => $prepared[0],
            'products' => $products,
            'products_count' => count($products),
            'related_coops' => $this->getRelatedCooperatives((int) $cooperative->id),
            'list_url' => $this->module->getListUrl(),
        ]);

        $this->setTemplate('module:cooperativemaker/views/templates/front/detail.tpl');
    }

    /**
     * Product ids → products presented the way a listing presents them, so the
     * theme's own card partial renders them: price, promo flag, the Favoris
     * heart and the add-to-cart form. The page used to hand-roll a name+photo
     * tile, which was the one card on the site that carried no price.
     *
     * Same construction — and the same per-row guard — as twizacontent's
     * presentProductIds(): one unpresentable row must not take the page down.
     */
    protected function getPresentedProducts(array $productIds)
    {
        if (!$productIds) {
            return [];
        }

        $assembler = new ProductAssembler($this->context);
        $factory = new ProductPresenterFactory($this->context);
        $settings = $factory->getPresentationSettings();
        $presenter = new PrestaShop\PrestaShop\Adapter\Presenter\Product\ProductListingPresenter(
            new PrestaShop\PrestaShop\Adapter\Image\ImageRetriever($this->context->link),
            $this->context->link,
            new PrestaShop\PrestaShop\Adapter\Product\PriceFormatter(),
            new PrestaShop\PrestaShop\Adapter\Product\ProductColorsRetriever(),
            $this->context->getTranslator()
        );

        $out = [];
        foreach (array_map('intval', $productIds) as $idProduct) {
            try {
                $presented = $presenter->present(
                    $settings,
                    $assembler->assembleProduct(['id_product' => $idProduct]),
                    $this->context->language
                );
            } catch (Throwable $e) {
                continue;
            }
            // assembleProduct() happily returns a product that is inactive or
            // not in this shop; the old hand-rolled SQL filtered both out, so
            // keep doing it rather than draw a card that 404s when clicked.
            if (empty($presented['name']) || empty($presented['active'])) {
                continue;
            }
            $out[] = $presented;
        }

        return $out;
    }

    /**
     * Four other cooperatives for the foot of the page, the ones holding the
     * most products first — a cooperative with an empty shelf is a dead end to
     * send a reader to. Deliberately NOT Cooperative::getCooperatives(): that
     * loads all ~195 records and prepareCooperatives() then runs two queries on
     * each one, to draw four cards.
     */
    protected function getRelatedCooperatives($idCooperative)
    {
        $idLang = (int) $this->context->language->id;
        $rows = Db::getInstance()->executeS(
            'SELECT c.id_cooperative, c.id_territoire, cl.name, cl.description, cl.link_rewrite,
                    COUNT(cp.id_product) AS n
             FROM `' . _DB_PREFIX_ . 'cooperative` c
             INNER JOIN `' . _DB_PREFIX_ . 'cooperative_lang` cl
                ON cl.id_cooperative = c.id_cooperative AND cl.id_lang = ' . $idLang . '
             INNER JOIN `' . _DB_PREFIX_ . 'cooperative_product` cp
                ON cp.id_cooperative = c.id_cooperative
             WHERE c.active = 1 AND c.id_cooperative != ' . (int) $idCooperative . '
             GROUP BY c.id_cooperative
             ORDER BY n DESC, c.position ASC
             LIMIT ' . (int) self::RELATED_LIMIT
        );

        return $rows ? $this->module->prepareCooperatives($rows) : [];
    }

    public function getBreadcrumbLinks()
    {
        $breadcrumb = parent::getBreadcrumbLinks();
        $breadcrumb['links'][] = [
            'title' => $this->module->l('Toutes les coopératives'),
            'url' => $this->module->getListUrl(),
        ];

        return $breadcrumb;
    }
}
