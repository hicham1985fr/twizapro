<?php
/**
 * ps_productlanding — Product Landing Page Module.
 *
 * Transforms the product page into an OPTIONAL Landing Page optimized for COD.
 * PRESENTATIONAL ONLY — no cart, order, payment, or customer logic.
 * The Quick Order (COD) form is handled by a separate module.
 *
 * Compatible with PrestaShop 1.7.x and 8.x.
 *
 * @author  Hicham Hamami - StationA
 * @license MIT
 */

if (!defined('_PS_VERSION_')) {
    exit;
}

require_once dirname(__FILE__) . '/classes/ProductLanding.php';

class Ps_ProductLanding extends Module
{
    public function __construct()
    {
        $this->name = 'ps_productlanding';
        $this->tab = 'front_office_features';
        $this->version = '1.1.0';
        $this->author = 'Hicham Hamami - StationA';
        $this->need_instance = 0;
        $this->bootstrap = true;

        parent::__construct();

        $this->displayName = $this->l('Product Landing Page');
        $this->description = $this->l(
            'Transform individual product pages into landing pages optimized for Cash On Delivery.'
        );
        $this->ps_versions_compliancy = array('min' => '1.7.0.0', 'max' => _PS_VERSION_);
    }

    // =========================================================================
    // INSTALL / UNINSTALL
    // =========================================================================

    /**
     * Install: create DB table, register hooks, install hidden admin tab.
     */
    public function install()
    {
        $result = parent::install()
            && $this->installDb()
            && $this->installTab()
            && $this->registerHook('displayAdminProductsExtra')
            && $this->registerHook('actionProductUpdate')
            && $this->registerHook('actionProductDelete')
            && $this->registerHook('displayProductExtraContent')
            && $this->registerHook('displayFooterProduct')
            && $this->registerHook('displayHeader')
            && $this->registerHook('displayProductListReviews');

        if ($result) {
            /*
             * Ensure our module executes FIRST on displayFooterProduct (position 1).
             * This guarantees Features → Reviews → Related Products render BEFORE
             * any other module's output (like ps_categoryproducts) on the same hook.
             * No JS/CSS reordering needed — the HTML is physically output first.
             */
            $this->ensureHookPosition();
        }

        return $result;
    }

    /**
     * Uninstall: remove DB table, unregister hidden admin tab.
     */
    public function uninstall()
    {
        return $this->uninstallDb()
            && $this->uninstallTab()
            && parent::uninstall();
    }

    /**
     * Run the SQL install script.
     */
    private function installDb()
    {
        $sql = array();
        include dirname(__FILE__) . '/sql/install.php';

        foreach ($sql as $query) {
            if (!Db::getInstance()->execute($query)) {
                return false;
            }
        }

        return true;
    }

    /**
     * Run the SQL uninstall script.
     */
    private function uninstallDb()
    {
        $sql = array();
        include dirname(__FILE__) . '/sql/uninstall.php';

        foreach ($sql as $query) {
            if (!Db::getInstance()->execute($query)) {
                return false;
            }
        }

        return true;
    }

    /**
     * Install a hidden admin controller tab for AJAX image uploads.
     * id_parent = -1 → no Back Office menu entry.
     */
    private function installTab()
    {
        $tab = new Tab();
        $tab->class_name = 'AdminProductLanding';
        $tab->module = $this->name;
        $tab->active = 1;
        $tab->id_parent = -1;

        foreach (Language::getLanguages(true) as $lang) {
            $tab->name[$lang['id_lang']] = 'Product Landing AJAX';
        }

        return $tab->add();
    }

    /**
     * Remove the hidden admin tab.
     */
    private function uninstallTab()
    {
        $idTab = (int) Tab::getIdFromClassName('AdminProductLanding');
        if ($idTab) {
            $tab = new Tab($idTab);

            return $tab->delete();
        }

        return true;
    }

    // =========================================================================
    // ADMIN HOOKS
    // =========================================================================

    /**
     * Hook: displayAdminProductsExtra
     *
     * Renders a dedicated "Landing Page" tab inside the BO product edit form.
     * This is the official PS 1.7+ hook for adding tabs to the product page.
     */
    public function hookDisplayAdminProductsExtra($params)
    {
        $idProduct = (int) $params['id_product'];

        if (!$idProduct) {
            return '';
        }

        $languages = Language::getLanguages(true);
        $defaultLang = (int) Configuration::get('PS_LANG_DEFAULT');

        // Load existing data or a blank model
        $landing = ProductLanding::loadByProduct($idProduct);

        $features = $landing->getFeatures();
        $reviews = $landing->getReviews();

        // Admin AJAX endpoint for image upload/delete
        $ajaxUrl = $this->context->link->getAdminLink('AdminProductLanding');

        // Public URL to the uploads folder (for image previews)
        $uploadUrl = $this->getPathUri() . 'uploads/';

        $this->context->smarty->assign(array(
            'id_product'   => $idProduct,
            'landing'      => $landing,
            'features'     => $features,
            'reviews'      => $reviews,
            'languages'    => $languages,
            'default_lang' => $defaultLang,
            'ajax_url'     => $ajaxUrl,
            'upload_url'   => $uploadUrl,
            'module_path'  => $this->getPathUri(),
        ));

        return $this->display(__FILE__, 'views/templates/admin/product_tab.tpl');
    }

    /**
     * Hook: actionProductUpdate
     *
     * Saves Landing Page settings when the BO product form is saved.
     * Fields are submitted with the normal product save action.
     */
    public function hookActionProductUpdate($params)
    {
        $idProduct = (int) $params['id_product'];

        if (!$idProduct) {
            return;
        }

        /*
         * Only process when our form fields are actually submitted.
         * This prevents accidental overwrites when other modules trigger
         * this hook without our fields present.
         */
        if (!Tools::getIsset('landing_submitted')) {
            return;
        }

        $landing = ProductLanding::loadByProduct($idProduct);
        $landing->id_product = $idProduct;

        // --- Checkboxes ---
        $landing->enable_landing = (int) Tools::getValue('landing_enable', 0);
        $landing->hide_tabs = (int) Tools::getValue('landing_hide_tabs', 0);
        $landing->hide_related = (int) Tools::getValue('landing_hide_related', 0);
        $landing->hide_category_products = (int) Tools::getValue('landing_hide_category_products', 0);

        // --- Features (max 4 items) ---
        $languages = Language::getLanguages(true);
        $featuresData = array();
        $featureCount = (int) Tools::getValue('landing_feature_count', 0);
        $featureCount = min($featureCount, 4);

        for ($i = 0; $i < $featureCount; $i++) {
            $item = array(
                'image'       => Tools::getValue('landing_feature_image_' . $i, ''),
                'title'       => array(),
                'description' => array(),
            );

            foreach ($languages as $lang) {
                $idLang = (int) $lang['id_lang'];
                $item['title'][$idLang] = Tools::getValue(
                    'landing_feature_title_' . $i . '_' . $idLang,
                    ''
                );
                $item['description'][$idLang] = Tools::getValue(
                    'landing_feature_desc_' . $i . '_' . $idLang,
                    ''
                );
            }

            $featuresData[] = $item;
        }

        $landing->features = json_encode($featuresData);

        // --- Reviews (unlimited) ---
        $reviewsData = array();
        $reviewCount = (int) Tools::getValue('landing_review_count', 0);
        $reviewCount = min($reviewCount, 50);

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

        $landing->save();
    }

    /**
     * Hook: actionProductDelete
     *
     * Cleans up landing data and uploaded images when a product is deleted.
     */
    public function hookActionProductDelete($params)
    {
        $idProduct = (int) $params['id_product'];
        if ($idProduct) {
            ProductLanding::deleteByProduct(
                $idProduct,
                dirname(__FILE__) . '/uploads/'
            );
        }
    }

    // =========================================================================
    // FRONT OFFICE HOOKS
    // =========================================================================

    /**
     * Hook: displayHeader
     *
     * Registers front-office CSS only on product pages where landing is enabled.
     */
    public function hookDisplayHeader($params)
    {
        // ─── Product page: inject landing CSS ───
        if ($this->context->controller->php_self === 'product') {
            $idProduct = (int) Tools::getValue('id_product');
            if ($idProduct && ProductLanding::isLandingEnabled($idProduct)) {
                $this->context->controller->registerStylesheet(
                    'ps-productlanding-css',
                    'modules/' . $this->name . '/views/css/landing.css',
                    array('media' => 'all', 'priority' => 150)
                );
            }
            return;
        }

        // ─── ETS Marketplace seller product form: inject Landing Page tab ───
        if (Module::isEnabled('ets_marketplace') && (Tools::isSubmit('editmp_front_products') || Tools::isSubmit('addnew'))) {
            $isEts = false;

            // Check controller
            if (
                $this->context->controller instanceof ModuleFrontController
                && isset($this->context->controller->module)
                && $this->context->controller->module
                && $this->context->controller->module->name === 'ets_marketplace'
            ) {
                $isEts = true;
            }

            // Fallback: check URL
            if (!$isEts) {
                $requestUri = isset($_SERVER['REQUEST_URI']) ? $_SERVER['REQUEST_URI'] : '';
                if (
                    strpos($requestUri, 'module=ets_marketplace') !== false
                    || strpos($requestUri, 'seller-products') !== false
                    || strpos($requestUri, 'ets_marketplace') !== false
                ) {
                    $isEts = true;
                }
            }

            if ($isEts) {
                return $this->injectSellerLandingTab();
            }
        }
    }

    /**
     * Inject the Landing Page tab into the ETS Marketplace seller product form.
     * Uses JS injection — zero modification to ETS Marketplace files.
     */
    private function injectSellerLandingTab()
    {
        $languages = Language::getLanguages(true);
        $defaultLang = (int) Configuration::get('PS_LANG_DEFAULT');
        $apiUrl = $this->context->link->getModuleLink($this->name, 'sellerapi');
        $uploadUrl = _MODULE_DIR_ . $this->name . '/uploads/';

        // Build language array for JS
        $jsLangs = array();
        foreach ($languages as $lang) {
            $jsLangs[] = array(
                'id_lang'  => (int) $lang['id_lang'],
                'iso_code' => $lang['iso_code'],
            );
        }

        $this->context->smarty->assign(array(
            'lp_api_url'     => $apiUrl,
            'lp_upload_url'  => $uploadUrl,
            'lp_languages'   => json_encode($jsLangs),
            'lp_default_lang' => $defaultLang,
            'lp_tab_label'   => $this->l('Landing Page'),
            'lp_i18n'        => json_encode(array(
                'feature'          => $this->l('Feature'),
                'review'           => $this->l('Review'),
                'remove'           => $this->l('Remove'),
                'image'            => $this->l('Image'),
                'deleteImage'      => $this->l('Delete Image'),
                'title'            => $this->l('Title'),
                'shortDescription' => $this->l('Short Description'),
                'avatarImage'      => $this->l('Avatar Image'),
                'customerName'     => $this->l('Customer Name'),
                'city'             => $this->l('City'),
                'starRating'       => $this->l('Star Rating (1-5)'),
                'reviewText'       => $this->l('Review Text'),
            )),
        ));

        return $this->display(__FILE__, 'views/templates/seller/header_inject.tpl');
    }

    /**
     * Hook: displayProductExtraContent
     *
     * When Landing Page is ACTIVE:
     *
     * 1) BLOCK RELATED PRODUCTS (Smarty variable suppression):
     *    Clears the Smarty $accessories variable so the theme's
     *    {block name='product_accessories'} renders nothing.
     *    Related Products are re-injected by hookDisplayFooterProduct()
     *    in the correct deterministic order.
     *
     * SAFETY: When Landing Page is DISABLED, returns early.
     * All Smarty variables remain untouched — default PS behavior preserved.
     */
    public function hookDisplayProductExtraContent($params)
    {
        $idProduct = (int) $params['product']->id;

        if (!$idProduct || !ProductLanding::isLandingEnabled($idProduct)) {
            return array();
        }

        /*
         * Clear $accessories to suppress Related Products in their default
         * theme location. Re-rendered by hookDisplayFooterProduct() in the
         * controlled order: Features → Reviews → Related Products.
         */
        $this->context->smarty->assign('accessories', array());

        return array();
    }

    /**
     * Hook: displayFooterProduct
     *
     * SINGLE CONTROLLED INJECTION POINT for landing page sections.
     *
     * RENDERING ORDER (deterministic, controlled by PHP output order):
     *   1) Product Features section     (always, if data exists)
     *   2) Customer Reviews section     (always, if data exists)
     *   3) Related Products section     (only if hide_related = false)
     *
     * CATEGORY PRODUCTS (ps_categoryproducts):
     *   This section is rendered by the ps_categoryproducts module, which
     *   many themes call via {widget name="ps_categoryproducts"} directly
     *   in their product.tpl template — NOT via Hook::exec().
     *
     *   Because widgets bypass the Hook dispatch system entirely, there is
     *   NO PHP hook-level mechanism to intercept or suppress widget output.
     *   Cache API manipulation, Hook position changes, and Smarty variable
     *   clearing have NO effect on widget calls.
     *
     *   When hide_category_products = true, the section is removed from
     *   the DOM via the same minimal JS approach used for native tab hiding.
     *   This is element REMOVAL (visibility control), NOT layout reordering.
     *
     * TAB HIDING:
     *   Same approach — minimal JS removes theme-hardcoded tab elements.
     */
    /**
     * Hook: displayProductListReviews
     *
     * Displays a star rating bar at the top of the product page (under the title)
     * based on the number of landing reviews configured for this product.
     */
    public function hookDisplayProductListReviews($params)
    {
        $idProduct = $this->resolveProductId($params);

        if (!$idProduct || !ProductLanding::isLandingEnabled($idProduct)) {
            return '';
        }

        $landing = ProductLanding::loadByProduct($idProduct);
        $reviews = $landing->getReviews();

        if (empty($reviews)) {
            return '';
        }

        $count = count($reviews);
        $totalRating = 0;
        foreach ($reviews as $r) {
            $totalRating += isset($r['rating']) ? (int) $r['rating'] : 5;
        }
        $avgRating = round($totalRating / $count, 1);

        $this->context->smarty->assign([
            'rating_avg'   => $avgRating,
            'rating_count' => $count,
        ]);

        return $this->fetch('module:ps_productlanding/views/templates/hook/rating_bar.tpl');
    }

    public function hookDisplayFooterProduct($params)
    {
        $idProduct = $this->resolveProductId($params);

        if (!$idProduct || !ProductLanding::isLandingEnabled($idProduct)) {
            return '';
        }

        $landing = ProductLanding::loadByProduct($idProduct);
        $idLang = (int) $this->context->language->id;
        $uploadUrl = $this->getPathUri() . 'uploads/';
        $output = '';

        // =================================================================
        // SECTION 1: FEATURES (rendered FIRST)
        // =================================================================
        $output .= $this->renderFeaturesSection($landing, $idLang, $uploadUrl);

        // =================================================================
        // SECTION 1.5: TRUST BADGES (between features and reviews)
        // =================================================================
        $output .= $this->renderTrustBadgesSection();

        // =================================================================
        // SECTION 2: REVIEWS (rendered SECOND)
        // =================================================================
        $output .= $this->renderReviewsSection($landing, $uploadUrl);

        // =================================================================
        // SECTION 3: RELATED PRODUCTS (rendered THIRD, only if not hidden)
        // =================================================================
        if (!(int) $landing->hide_related) {
            $output .= $this->renderRelatedProductsSection($idProduct);
        }

        // =================================================================
        // DOM REMOVAL SCRIPT (conditional)
        //
        // Handles elements that are hardcoded in the theme template and
        // cannot be suppressed via any PHP hook mechanism:
        // - Native tabs (Description, Product Details)
        // - Category products (rendered via widget call)
        // =================================================================
        $domRemovals = array();

        if ((int) $landing->hide_tabs) {
            $domRemovals = array_merge($domRemovals, array(
                '.product-tabs',
                '.tabs',
                '#product-infos-tabs',
                '.product-tab',
                '.product-tabs-content',
                '.tab-content',
            ));
        }

        if ((int) $landing->hide_category_products) {
            /*
             * Targets the ps_categoryproducts output section.
             *
             * WHY DOM REMOVAL IS NECESSARY:
             *   ps_categoryproducts is rendered by the theme via a Smarty
             *   {widget name="ps_categoryproducts"} call in product.tpl.
             *   Widgets bypass Hook::exec() entirely — they are direct
             *   method calls to Module::renderWidget(). No hook-level
             *   mechanism (Cache manipulation, Smarty variable clearing,
             *   hook position changes) can intercept widget output.
             *
             *   This is the same pattern used for native tab removal above.
             *   It is element REMOVAL (visibility control), not layout
             *   reordering — the element is simply absent from the visible DOM.
             *
             * SELECTOR COVERAGE:
             *   - .productscategory-products   → Classic theme / most 1.7+ themes
             *   - #products-in-the-same-category → some custom themes
             *   - .ps_categoryproducts          → some themes use module name as class
             */
            $domRemovals = array_merge($domRemovals, array(
                '.productscategory-products',
                '#products-in-the-same-category',
                '.ps_categoryproducts',
            ));
        }

        if (!empty($domRemovals)) {
            $selectorsJs = json_encode($domRemovals);
            $output .= '
<script type="text/javascript">
document.addEventListener("DOMContentLoaded", function() {
    /* ps_productlanding: Remove hidden sections from DOM */
    var selectors = ' . $selectorsJs . ';
    selectors.forEach(function(sel) {
        document.querySelectorAll(sel).forEach(function(el) {
            el.parentNode.removeChild(el);
        });
    });
});
</script>';
        }

        return $output;
    }

    // =========================================================================
    // FRONT OFFICE — SECTION RENDERING HELPERS
    // =========================================================================

    /**
     * Resolve the product ID from hook params.
     *
     * Handles differences between PS 1.7 and 8.x parameter formats.
     *
     * @param array $params Hook parameters.
     *
     * @return int Product ID or 0 if not found.
     */
    private function resolveProductId($params)
    {
        if (isset($params['product']) && is_object($params['product'])) {
            return (int) $params['product']->id;
        }

        return (int) Tools::getValue('id_product');
    }

    /**
     * Render the Features section.
     *
     * Filters features by current language and only includes items that
     * have a non-empty title in the active language.
     *
     * @param ProductLanding $landing   Landing configuration object.
     * @param int            $idLang    Current language ID.
     * @param string         $uploadUrl Public URL to the uploads directory.
     *
     * @return string Rendered HTML or empty string.
     */
    private function renderFeaturesSection(ProductLanding $landing, $idLang, $uploadUrl)
    {
        $features = $landing->getFeatures();
        $filteredFeatures = array();

        // Build ordered fallback chain: current language first, then all others
        $fallbackLangs = array($idLang);
        foreach (Language::getLanguages(true) as $lang) {
            $lid = (int) $lang['id_lang'];
            if ($lid !== $idLang) {
                $fallbackLangs[] = $lid;
            }
        }

        foreach ($features as $feat) {
            $title = $this->resolveLocalizedValue(
                isset($feat['title']) ? $feat['title'] : array(),
                $fallbackLangs
            );

            if ($title !== '') {
                /*
                 * TITLE uses $fallbackLangs so a card is always visible even if
                 * only one language is filled in (intentional cross-lang fallback).
                 *
                 * DESCRIPTION is optional supplementary text — it must only render
                 * in the language it was actually typed in. Using $fallbackLangs
                 * here would cause Arabic-only descriptions to appear on the French
                 * page and vice versa, which is the bug being fixed.
                 * Solution: restrict to array($idLang) — strict current-lang only.
                 */
                $filteredFeatures[] = array(
                    'image'       => isset($feat['image']) ? $feat['image'] : '',
                    'title'       => $title,
                    'description' => $this->resolveLocalizedValue(
                        isset($feat['description']) ? $feat['description'] : array(),
                        array($idLang)
                    ),
                );
            }
        }

        if (empty($filteredFeatures)) {
            return '';
        }

        $this->context->smarty->assign(array(
            'landing_features' => $filteredFeatures,
            'upload_url'       => $uploadUrl,
        ));

        return $this->display(__FILE__, 'views/templates/hook/features.tpl');
    }

    /**
     * Resolve a localized value using a fallback chain of language IDs.
     *
     * Tries each language in order and returns the first non-empty value.
     * This ensures content is always displayed even when a translation is
     * missing — e.g. Arabic content shows on the French version if French
     * is not filled in, and vice versa.
     *
     * @param array $localizedData Associative array keyed by language ID.
     * @param array $fallbackLangs Ordered list of language IDs to try.
     *
     * @return string The resolved value or empty string.
     */
    private function resolveLocalizedValue(array $localizedData, array $fallbackLangs)
    {
        foreach ($fallbackLangs as $lid) {
            if (isset($localizedData[$lid]) && trim($localizedData[$lid]) !== '') {
                return trim($localizedData[$lid]);
            }
        }

        return '';
    }

    /**
     * Render the Reviews section.
     *
     * @param ProductLanding $landing   Landing configuration object.
     * @param string         $uploadUrl Public URL to the uploads directory.
     *
     * @return string Rendered HTML or empty string.
     */
    /**
     * Render trust badges section (free delivery, COD, free returns).
     *
     * @return string Rendered HTML.
     */
    private function renderTrustBadgesSection()
    {
        return $this->fetch('module:ps_productlanding/views/templates/hook/trust_badges.tpl');
    }

    private function renderReviewsSection(ProductLanding $landing, $uploadUrl)
    {
        $reviews = $landing->getReviews();

        if (empty($reviews)) {
            return '';
        }

        $this->context->smarty->assign(array(
            'landing_reviews' => $reviews,
            'upload_url'      => $uploadUrl,
        ));

        return $this->display(__FILE__, 'views/templates/hook/reviews.tpl');
    }

    /**
     * Render the Related Products section.
     *
     * WHY THIS METHOD EXISTS:
     *   The theme's default Related Products block was suppressed by clearing
     *   the Smarty $accessories variable in hookDisplayProductExtraContent().
     *   This method re-fetches the same accessories from the database and
     *   renders them in our controlled position.
     *
     * HOW IT WORKS:
     *   1) Calls Product::getAccessories() — the same method PrestaShop's
     *      ProductController uses internally.
     *   2) Enriches each product with Product::getProductProperties() for
     *      cross-version compatibility (PS 1.7 + 8.x).
     *   3) Generates image URLs using Context::link methods.
     *   4) Renders via our own related.tpl template, which uses the theme's
     *      standard product miniature partial for visual consistency.
     *
     * NO DUPLICATE RENDERING:
     *   The default location was cleared → the theme rendered nothing there.
     *   This method renders them exactly once, in the controlled position.
     *
     * @param int $idProduct Product ID.
     *
     * @return string Rendered HTML or empty string.
     */
    private function renderRelatedProductsSection($idProduct)
    {
        $product = new Product((int) $idProduct, false, $this->context->language->id);
        $rawAccessories = $product->getAccessories($this->context->language->id);

        if (empty($rawAccessories) || !is_array($rawAccessories)) {
            return '';
        }

        $accessories = $this->assembleProductList($rawAccessories);

        if (empty($accessories)) {
            return '';
        }

        $this->context->smarty->assign(array(
            'landing_related_products' => $accessories,
        ));

        return $this->display(__FILE__, 'views/templates/hook/related.tpl');
    }

    /**
     * Enrich a raw product array with computed properties (prices, URLs, images).
     *
     * Shared helper used by renderRelatedProductsSection() to transform
     * raw DB data into template-ready product arrays.
     *
     * @param array $rawProducts Array of raw product data from DB queries.
     *
     * @return array Array of enriched product data ready for templates.
     */
    private function assembleProductList(array $rawProducts)
    {
        $idLang = (int) $this->context->language->id;
        $imageType = $this->getImageTypeName('home');
        $assembled = array();

        foreach ($rawProducts as $rawProduct) {
            $item = Product::getProductProperties($idLang, $rawProduct);

            $item['url'] = $this->context->link->getProductLink(
                (int) $item['id_product'],
                isset($item['link_rewrite']) ? $item['link_rewrite'] : null,
                null,
                null,
                $idLang
            );

            if (!empty($item['id_image'])) {
                $item['cover_image'] = $this->context->link->getImageLink(
                    isset($item['link_rewrite']) ? $item['link_rewrite'] : '',
                    $item['id_image'],
                    $imageType
                );
            } else {
                $item['cover_image'] = '';
            }

            $assembled[] = $item;
        }

        return $assembled;
    }

    // =========================================================================
    // HOOK POSITION MANAGEMENT
    // =========================================================================

    /**
     * Ensure our module has position 1 on displayFooterProduct hook.
     *
     * WHY THIS IS CRITICAL:
     *   On displayFooterProduct, multiple modules output their HTML sequentially.
     *   The execution order is determined by the `position` column in
     *   ps_hook_module. By setting our module to position 1, our content
     *   (Features → Reviews → Related Products) is physically OUTPUT FIRST
     *   in the HTML, before any other module's content.
     *
     *   This means ps_categoryproducts' "Products from the same category"
     *   section naturally appears AFTER our sections — no JS reordering needed.
     *
     * HOW IT WORKS:
     *   1) Shift all existing modules on this hook down by 1 position
     *   2) Set our module to position 1
     *   This preserves the relative order of all OTHER modules while
     *   ensuring ours is always first.
     *
     * WHEN CALLED:
     *   - During install() after hook registration
     *   - During upgrade to 1.2.0
     *   - NOT on every page load (would be wasteful)
     *
     *   If the admin manually reorders hooks in BO → Design → Positions,
     *   our module will respect that change. Reinstalling or upgrading
     *   the module will restore position 1.
     */
    public function ensureHookPosition()
    {
        $idHook = (int) Hook::getIdByName('displayFooterProduct');
        $idModule = (int) $this->id;

        if (!$idHook || !$idModule) {
            return;
        }

        /*
         * Apply to all shops. In a multishop setup, the hook position
         * might differ per shop. We set position 1 on all shops.
         */
        $shops = Shop::getShops(true, null, true);

        foreach ($shops as $idShop) {
            $idShop = (int) $idShop;

            // Check if our module is registered on this hook for this shop
            $exists = (bool) Db::getInstance()->getValue(
                'SELECT COUNT(*) FROM `' . _DB_PREFIX_ . 'hook_module`
                 WHERE `id_hook` = ' . $idHook . '
                 AND `id_module` = ' . $idModule . '
                 AND `id_shop` = ' . $idShop
            );

            if (!$exists) {
                continue;
            }

            // Shift all modules on this hook down by 1 position
            Db::getInstance()->execute(
                'UPDATE `' . _DB_PREFIX_ . 'hook_module`
                 SET `position` = `position` + 1
                 WHERE `id_hook` = ' . $idHook . '
                 AND `id_shop` = ' . $idShop
            );

            // Set our module to position 1
            Db::getInstance()->execute(
                'UPDATE `' . _DB_PREFIX_ . 'hook_module`
                 SET `position` = 1
                 WHERE `id_hook` = ' . $idHook . '
                 AND `id_module` = ' . $idModule . '
                 AND `id_shop` = ' . $idShop
            );
        }
    }

    /**
     * Get the formatted image type name — handles the PS method name typo.
     *
     * PrestaShop had a historical typo: some versions use getFormatedName()
     * (one 't'), others use getFormattedName() (two 't's). This helper
     * checks both for cross-version safety.
     *
     * @param string $name Base image type name (e.g. 'home', 'medium', 'large').
     *
     * @return string Formatted name (e.g. 'home_default') or the original name as fallback.
     */
    private function getImageTypeName($name)
    {
        // PS 8.x and some late PS 1.7.x use the correctly-spelled method
        if (method_exists('ImageType', 'getFormattedName')) {
            return ImageType::getFormattedName($name);
        }

        // Older PS 1.7.x versions use the single-t typo variant
        if (method_exists('ImageType', 'getFormatedName')) {
            return ImageType::getFormatedName($name);
        }

        // Ultimate fallback — standard suffix used by Classic theme
        return $name . '_default';
    }
}
