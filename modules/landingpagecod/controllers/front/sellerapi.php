<?php
/**
 * Front controller: Seller Landing Page API
 *
 * Handles AJAX requests from the ETS Marketplace seller product form:
 *   - getForm:      Returns the landing page form HTML
 *   - saveForm:     Saves landing page data
 *   - uploadImage:  Uploads feature/review images
 *   - deleteImage:  Deletes feature/review images
 *
 * Security: Verifies the logged-in customer is a registered ETS seller
 *           and owns the product being edited.
 */

if (!defined('_PS_VERSION_')) {
    exit;
}

require_once _PS_MODULE_DIR_ . 'landingpagecod/classes/LpcodProductLanding.php';

class LandingPageCodSellerApiModuleFrontController extends ModuleFrontController
{
    public function initContent()
    {
        parent::initContent();

        // Must be logged in
        if (!$this->context->customer->isLogged()) {
            $this->jsonDie(false, 'Not logged in');
        }

        // Must be an ETS Marketplace seller
        if (!Module::isEnabled('ets_marketplace')) {
            $this->jsonDie(false, 'Marketplace not enabled');
        }

        $action = Tools::getValue('action', '');
        $idProduct = (int) Tools::getValue('id_product', 0);

        // Verify seller owns this product
        if ($idProduct && !$this->sellerOwnsProduct($idProduct)) {
            $this->jsonDie(false, 'Unauthorized');
        }

        switch ($action) {
            case 'getForm':
                $this->actionGetForm($idProduct);
                break;
            case 'saveForm':
                $this->actionSaveForm($idProduct);
                break;
            case 'uploadImage':
                $this->actionUploadImage($idProduct);
                break;
            case 'deleteImage':
                $this->actionDeleteImage($idProduct);
                break;
            default:
                $this->jsonDie(false, 'Unknown action');
        }
    }

    /**
     * Return the landing page form HTML for a given product.
     */
    private function actionGetForm($idProduct)
    {
        $languages = Language::getLanguages(true);
        $defaultLang = (int) Configuration::get('PS_LANG_DEFAULT');

        $landing = LpcodProductLanding::loadByProduct($idProduct);
        $features = $landing->getFeatures();
        $reviews = $landing->getReviews();

        $uploadUrl = _MODULE_DIR_ . 'landingpagecod/uploads/';
        $ajaxUrl = $this->context->link->getModuleLink('landingpagecod', 'sellerapi');

        $this->context->smarty->assign(array(
            'id_product'   => $idProduct,
            'landing'      => $landing,
            'features'     => $features,
            'reviews'      => $reviews,
            'languages'    => $languages,
            'default_lang' => $defaultLang,
            'ajax_url'     => $ajaxUrl,
            'upload_url'   => $uploadUrl,
        ));

        $html = $this->module->display(
            $this->module->getLocalPath(),
            'views/templates/seller/landing_form.tpl'
        );

        $this->jsonDie(true, '', array('html' => $html));
    }

    /**
     * Save landing page data from seller form.
     */
    private function actionSaveForm($idProduct)
    {
        if (!$idProduct) {
            $this->jsonDie(false, 'No product ID');
        }

        $landing = LpcodProductLanding::loadByProduct($idProduct);
        $landing->id_product = $idProduct;

        $landing->enable_landing = (int) Tools::getValue('landing_enable', 0);
        $landing->hide_tabs = (int) Tools::getValue('landing_hide_tabs', 0);
        $landing->hide_related = (int) Tools::getValue('landing_hide_related', 0);
        $landing->hide_category_products = (int) Tools::getValue('landing_hide_category_products', 0);

        // Features (max 4)
        $languages = Language::getLanguages(true);
        $featuresData = array();
        $featureCount = min((int) Tools::getValue('landing_feature_count', 0), 4);

        for ($i = 0; $i < $featureCount; $i++) {
            $item = array(
                'image'       => Tools::getValue('landing_feature_image_' . $i, ''),
                'title'       => array(),
                'description' => array(),
            );
            foreach ($languages as $lang) {
                $idLang = (int) $lang['id_lang'];
                $item['title'][$idLang] = Tools::getValue('landing_feature_title_' . $i . '_' . $idLang, '');
                $item['description'][$idLang] = Tools::getValue('landing_feature_desc_' . $i . '_' . $idLang, '');
            }
            $featuresData[] = $item;
        }
        $landing->features = json_encode($featuresData);

        // Reviews (max 50)
        $reviewsData = array();
        $reviewCount = min((int) Tools::getValue('landing_review_count', 0), 50);

        for ($i = 0; $i < $reviewCount; $i++) {
            $reviewsData[] = array(
                'avatar' => Tools::getValue('landing_review_avatar_' . $i, ''),
                'name'   => Tools::getValue('landing_review_name_' . $i, ''),
                'city'   => Tools::getValue('landing_review_city_' . $i, ''),
                'rating' => max(1, min(5, (int) Tools::getValue('landing_review_rating_' . $i, 5))),
                'text'   => Tools::getValue('landing_review_text_' . $i, ''),
            );
        }
        $landing->reviews = json_encode($reviewsData);

        $result = $landing->save();

        $this->jsonDie((bool) $result, $result ? 'Saved' : 'Save failed');
    }

    /**
     * Upload a feature/review image.
     */
    private function actionUploadImage($idProduct)
    {
        if (!isset($_FILES['image_file']) || $_FILES['image_file']['error'] !== UPLOAD_ERR_OK) {
            $this->jsonDie(false, 'No file uploaded');
        }

        $file = $_FILES['image_file'];
        $allowed = array('image/jpeg', 'image/png', 'image/gif', 'image/webp');

        if (!in_array($file['type'], $allowed)) {
            $this->jsonDie(false, 'Invalid file type');
        }
        if ($file['size'] > 2 * 1024 * 1024) {
            $this->jsonDie(false, 'File too large (max 2MB)');
        }

        $imageType = Tools::getValue('image_type', 'feature');
        $imageIndex = (int) Tools::getValue('image_index', 0);
        $ext = pathinfo($file['name'], PATHINFO_EXTENSION);
        $filename = 'lp_' . $idProduct . '_' . $imageType . '_' . $imageIndex . '_' . time() . '.' . $ext;

        $uploadDir = _PS_MODULE_DIR_ . 'landingpagecod/uploads/';
        if (!is_dir($uploadDir)) {
            mkdir($uploadDir, 0755, true);
        }

        if (move_uploaded_file($file['tmp_name'], $uploadDir . $filename)) {
            $this->jsonDie(true, '', array('filename' => $filename));
        }

        $this->jsonDie(false, 'Upload failed');
    }

    /**
     * Delete a feature/review image.
     */
    private function actionDeleteImage($idProduct)
    {
        $imageType = Tools::getValue('image_type');
        $imageIndex = (int) Tools::getValue('image_index');
        $uploadDir = _PS_MODULE_DIR_ . 'landingpagecod/uploads/';

        $landing = LpcodProductLanding::loadByProduct($idProduct);
        $deleted = false;

        if ($imageType === 'feature') {
            $features = $landing->getFeatures();
            if (isset($features[$imageIndex]) && !empty($features[$imageIndex]['image'])) {
                $filePath = $uploadDir . $features[$imageIndex]['image'];
                if (file_exists($filePath)) {
                    unlink($filePath);
                }
                $features[$imageIndex]['image'] = '';
                $landing->features = json_encode($features);
                $landing->save();
                $deleted = true;
            }
        } elseif ($imageType === 'review') {
            $reviews = $landing->getReviews();
            if (isset($reviews[$imageIndex]) && !empty($reviews[$imageIndex]['avatar'])) {
                $filePath = $uploadDir . $reviews[$imageIndex]['avatar'];
                if (file_exists($filePath)) {
                    unlink($filePath);
                }
                $reviews[$imageIndex]['avatar'] = '';
                $landing->reviews = json_encode($reviews);
                $landing->save();
                $deleted = true;
            }
        }

        $this->jsonDie($deleted);
    }

    /**
     * Check if the current customer (seller) owns the given product.
     */
    private function sellerOwnsProduct($idProduct)
    {
        $idCustomer = (int) $this->context->customer->id;

        $exists = (int) Db::getInstance()->getValue(
            'SELECT COUNT(*) FROM `' . _DB_PREFIX_ . 'ets_mp_seller_product`
             WHERE `id_customer` = ' . $idCustomer . '
             AND `id_product` = ' . (int) $idProduct
        );

        return $exists > 0;
    }

    /**
     * Output JSON and exit.
     */
    private function jsonDie($success, $message = '', $extra = array())
    {
        $response = array_merge(array(
            'success' => $success,
            'message' => $message,
        ), $extra);

        header('Content-Type: application/json');
        die(json_encode($response));
    }
}
