<?php
if (!defined('_PS_VERSION_')) {
    exit;
}

class TwizasolidarityCooperativeModuleFrontController extends ModuleFrontController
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
        /* Read from twizasolidarity. The ObjectModel is bound to the retired
           `cooperative` table, and loading a twizasolidarity id through it
           would silently find nothing and 404 every page. */
        $directory = new \Twiza\Solidarity\Application\Directory\CooperativeDirectoryService();
        $row = $directory->one($idCooperative, (int) $this->context->language->id);

        if ($row === null) {
            Tools::redirect('index.php?controller=404');
        }

        $prepared = $directory->prepareCooperatives([$row]);

        $products = $this->getPresentedProducts(
            $directory->productIds($idCooperative));

        $this->context->smarty->assign([
            'cooperative' => $prepared[0],
            'products' => $products,
            'products_count' => count($products),
            'related_coops' => $this->getRelatedCooperatives((int) $cooperative->id),
            'list_url' => $directory->getListUrl(),
        ]);

        $this->setTemplate('module:twizasolidarity/views/templates/front/detail.tpl');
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
        $directory = new \Twiza\Solidarity\Application\Directory\CooperativeDirectoryService();

        /* Ordered by how much each one actually offers, so "related" means a
           cooperative with something to show rather than the next id along. */
        $rows = Db::getInstance()->executeS(
            'SELECT c.`id_ts_cooperative` AS id_cooperative, 0 AS id_territoire,
                    COALESCE(NULLIF(TRIM(cl.`display_name`), \'\'), c.`legal_name`) AS name,
                    cl.`short_description` AS description,
                    COUNT(o.`id_ts_cooperative_product_offer`) AS n
               FROM `' . _DB_PREFIX_ . 'ts_cooperative` c
               LEFT JOIN `' . _DB_PREFIX_ . 'ts_cooperative_lang` cl
                      ON cl.`id_ts_cooperative` = c.`id_ts_cooperative`
                     AND cl.`id_lang` = ' . $idLang . '
               INNER JOIN `' . _DB_PREFIX_ . 'ts_cooperative_product_offer` o
                       ON o.`id_ts_cooperative` = c.`id_ts_cooperative`
              WHERE c.`active` = 1
                AND c.`id_ts_cooperative` != ' . (int) $idCooperative . '
              GROUP BY c.`id_ts_cooperative`
              ORDER BY n DESC, c.`legal_name` ASC
              LIMIT ' . (int) self::RELATED_LIMIT);

        if (!$rows) {
            return [];
        }

        foreach ($rows as &$row) {
            $row['link_rewrite'] = Tools::link_rewrite((string) $row['name']);
        }

        return $directory->prepareCooperatives($rows);
    }

    public function getBreadcrumbLinks()
    {
        $breadcrumb = parent::getBreadcrumbLinks();
        $breadcrumb['links'][] = [
            'title' => $this->module->l('Toutes les coopératives'),
            'url' => (new \Twiza\Solidarity\Application\Directory\CooperativeDirectoryService())->getListUrl(),
        ];

        return $breadcrumb;
    }
}
