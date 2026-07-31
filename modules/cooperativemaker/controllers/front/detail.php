<?php
if (!defined('_PS_VERSION_')) {
    exit;
}

require_once _PS_MODULE_DIR_ . 'cooperativemaker/classes/Cooperative.php';

class CooperativemakerDetailModuleFrontController extends ModuleFrontController
{
    public $php_self = 'cooperativemaker-detail';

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

        $this->context->smarty->assign([
            'cooperative' => $prepared[0],
            'products' => $this->getPresentedProducts($cooperative->getProductIds()),
        ]);

        $this->setTemplate('module:cooperativemaker/views/templates/front/detail.tpl');
    }

    protected function getPresentedProducts(array $productIds)
    {
        if (!$productIds) {
            return [];
        }

        $idLang = (int) $this->context->language->id;
        $idShop = (int) $this->context->shop->id;
        $products = [];
        foreach (array_map('intval', $productIds) as $idProduct) {
            $row = Db::getInstance()->getRow(
                'SELECT p.id_product, pl.name
                 FROM `' . _DB_PREFIX_ . 'product` p
                 INNER JOIN `' . _DB_PREFIX_ . 'product_shop` ps
                    ON ps.id_product = p.id_product AND ps.id_shop = ' . $idShop . ' AND ps.active = 1
                 INNER JOIN `' . _DB_PREFIX_ . 'product_lang` pl
                    ON pl.id_product = p.id_product AND pl.id_lang = ' . $idLang . ' AND pl.id_shop = ' . $idShop . '
                 WHERE p.id_product = ' . (int) $idProduct
            );
            if (!$row) {
                continue;
            }

            $cover = Image::getCover((int) $idProduct);
            $imageUrl = '';
            if (!empty($cover['id_image'])) {
                $imageUrl = $this->context->link->getImageLink(
                    Tools::link_rewrite($row['name']),
                    (int) $idProduct . '-' . (int) $cover['id_image'],
                    ImageType::getFormattedName('large')
                );
            }

            $products[] = [
                'id_product' => (int) $idProduct,
                'name' => $row['name'],
                'url' => $this->context->link->getProductLink((int) $idProduct),
                'image_url' => $imageUrl,
            ];
        }

        return $products;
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
