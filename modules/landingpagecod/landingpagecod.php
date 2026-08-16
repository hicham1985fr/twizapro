<?php
/**
 * landingpagecod — Landing Page COD Module.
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

require_once dirname(__FILE__) . '/classes/LpcodProductLanding.php';
require_once dirname(__FILE__) . '/classes/AI/AIConfig.php';
require_once dirname(__FILE__) . '/classes/AI/EncryptionHelper.php';

class LandingPageCod extends Module
{   
    public function __construct()
    {
        $this->name = 'landingpagecod';
        $this->tab = 'front_office_features';
        $this->version = '1.3.0';
        $this->author = 'Hicham Hamami - StationA';
        $this->need_instance = 0;
        $this->bootstrap = true;

        parent::__construct();

        $this->displayName = $this->l('Landing Page COD');
        $this->description = $this->l(
            'Transform individual product pages into landing pages optimized for Cash On Delivery.'
        );
        $this->ps_versions_compliancy = array('min' => '1.7.0.0', 'max' => _PS_VERSION_);
    }

    /**
     * Configuration page: AI providers + general settings.
     */
    public function getContent()
    {
        require_once dirname(__FILE__) . '/classes/AI/AIProviderFactory.php';

        // Save general settings
        if (Tools::isSubmit('submitLandingAIGeneral')) {
            Configuration::updateValue('LANDINGPAGECOD_AI_ENABLED', (int) Tools::getValue('ai_enabled'));
            Configuration::updateValue('LANDINGPAGECOD_AI_LANGS', pSQL(Tools::getValue('ai_langs', 'fr,ar')));
            Configuration::updateValue('LANDINGPAGECOD_AI_REGION', pSQL(Tools::getValue('ai_region', 'maroc')));
            Configuration::updateValue('LANDINGPAGECOD_AI_DEFAULT', pSQL(Tools::getValue('ai_default_provider', 'gemini')));
            $this->context->controller->confirmations[] = $this->l('Settings saved.');
        }

        // Build providers list
        $registry = AIProviderFactory::getRegistry();
        $providersData = [];
        foreach ($registry as $key => $className) {
            $instance = new $className();
            $config = AIConfig::getProvider($key);
            $providersData[] = [
                'key'          => $key,
                'display_name' => $instance->getDisplayName(),
                'models'       => $instance->getAvailableModels(),
                'has_key'      => $config && !empty($config['api_key']),
                'masked_key'   => $config ? EncryptionHelper::mask($config['api_key']) : '',
                'model'        => $config ? $config['model'] : '',
                'is_active'    => $config ? (int) $config['is_active'] : 0,
                'is_default'   => $config ? (int) $config['is_default'] : 0,
            ];
        }

        $this->context->smarty->assign([
            'ai_enabled'        => (int) Configuration::get('LANDINGPAGECOD_AI_ENABLED'),
            'ai_langs'          => Configuration::get('LANDINGPAGECOD_AI_LANGS') ?: 'fr,ar',
            'ai_region'         => Configuration::get('LANDINGPAGECOD_AI_REGION') ?: 'maroc',
            'ai_default'        => Configuration::get('LANDINGPAGECOD_AI_DEFAULT') ?: 'gemini',
            'ai_providers'      => $providersData,
            'ai_ajax_url'       => $this->context->link->getAdminLink('AdminLandingAI'),
            'lpcod_form_action' => AdminController::$currentIndex . '&configure=' . $this->name . '&token=' . Tools::getAdminTokenLite('AdminModules'),
        ]);

        return $this->display(__FILE__, 'views/templates/admin/configure.tpl');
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
        $ok1 = $this->installSingleTab('AdminProductLanding', 'Product Landing AJAX');
        $ok2 = $this->installSingleTab('AdminLandingAI', 'Landing Page AI');
        return $ok1 && $ok2;
    }

    private function installSingleTab($className, $name)
    {
        if (Tab::getIdFromClassName($className)) {
            return true;
        }
        $tab = new Tab();
        $tab->class_name = $className;
        $tab->module = $this->name;
        $tab->active = 1;
        $tab->id_parent = -1;
        foreach (Language::getLanguages(true) as $lang) {
            $tab->name[$lang['id_lang']] = $name;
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
        $landing = LpcodProductLanding::loadByProduct($idProduct);

        $features  = $landing->getFeatures();
        $reviews   = $landing->getReviews();
        $qtyPacks  = $landing->getQtyPacks();

        // Admin AJAX endpoint for image upload/delete
        $ajaxUrl = $this->context->link->getAdminLink('AdminProductLanding');

        // Public URL to the uploads folder (for image previews)
        $uploadUrl = $this->getPathUri() . 'uploads/';

        $aiAjaxUrl = $this->context->link->getAdminLink('AdminLandingAI');
        $aiEnabled = (int) Configuration::get('LANDINGPAGECOD_AI_ENABLED');
        $aiHasProvider = (bool) AIConfig::getDefaultProvider();

        $this->context->smarty->assign(array(
            'id_product'           => $idProduct,
            'landing'              => $landing,
            'features'             => $features,
            'reviews'              => $reviews,
            'qty_packs_enabled'    => $qtyPacks['enabled'],
            'qty_packs'            => $qtyPacks['packs'],
            'languages'            => $languages,
            'default_lang'         => $defaultLang,
            'ajax_url'             => $ajaxUrl,
            'upload_url'           => $uploadUrl,
            'module_path'          => $this->getPathUri(),
            'ai_enabled'           => $aiEnabled,
            'ai_has_provider'      => $aiHasProvider,
            'ai_ajax_url'          => $aiAjaxUrl,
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

        $landing = LpcodProductLanding::loadByProduct($idProduct);
        $landing->id_product = $idProduct;

        // --- Checkboxes ---
        $landing->enable_landing = (int) Tools::getValue('landing_enable', 0);
        $landing->hide_tabs = (int) Tools::getValue('landing_hide_tabs', 0);
        $landing->hide_related = (int) Tools::getValue('landing_hide_related', 0);
        $landing->hide_category_products = (int) Tools::getValue('landing_hide_category_products', 0);
        $landing->hide_chrome = (int) Tools::getValue('landing_hide_chrome', 0);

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

        // --- Quantity Packs ---
        $qtyPacksEnabled = (int) Tools::getValue('landing_qty_packs_enabled', 0);
        $packCount = min((int) Tools::getValue('landing_pack_count', 0), 20);
        $packsData = array();

        for ($i = 0; $i < $packCount; $i++) {
            $qty = max(1, (int) Tools::getValue('landing_pack_qty_' . $i, 1));
            $label = Tools::getValue('landing_pack_label_' . $i, '');
            $reductionType = Tools::getValue('landing_pack_reduction_type_' . $i, 'none');
            if (!in_array($reductionType, array('none', 'percent', 'amount'))) {
                $reductionType = 'none';
            }
            $reductionValue = max(0, (float) Tools::getValue('landing_pack_reduction_value_' . $i, 0));
            if ($reductionType === 'percent') {
                $reductionValue = min(99, $reductionValue);
            }
            $packImage = basename(Tools::getValue('landing_pack_image_' . $i, ''));
            $packsData[] = array(
                'qty'            => $qty,
                'label'          => strip_tags($label),
                'reduction_type' => $reductionType,
                'reduction_value' => $reductionValue,
                'image'          => $packImage,
            );
        }

        $landing->qty_packs = json_encode(array(
            'enabled' => (bool) $qtyPacksEnabled,
            'packs'   => $packsData,
        ));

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
            LpcodProductLanding::deleteByProduct(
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
        // ─── Product page: inject landing CSS + optional chrome-hide flash-prevention ───
        if ($this->context->controller->php_self === 'product') {
            $idProduct = (int) Tools::getValue('id_product');
            if ($idProduct && LpcodProductLanding::isLandingEnabled($idProduct)) {
                $this->context->controller->registerStylesheet(
                    'landingpagecod-css',
                    'modules/' . $this->name . '/views/css/landing.css',
                    array('media' => 'all', 'priority' => 150)
                );

                // Flash-prevention + full landing-page layout when hide_chrome is on.
                // Injected as inline <style> in <head> — executes before browser paints,
                // eliminates all white-space flashes and layout jumps.
                $landing        = LpcodProductLanding::loadByProduct($idProduct);
                $qtyPacksCfg    = $landing->getQtyPacks();
                $packsHideCss   = (!empty($qtyPacksCfg['enabled']) && !empty($qtyPacksCfg['packs']))
                    ? '#qo-qty-wrap{display:none!important}'
                    : '';

                if ((int) $landing->hide_chrome) {
                    return '
<style id="lp-chrome-hide">' . ($packsHideCss ? $packsHideCss . "\n" : '') . '
/* ── 1. Hard-hide PS chrome before paint ── */
#header,.header-top,.header-nav,#_desktop_top_menu,#_mobile_top_menu,
nav#header,#breadcrumb,nav.breadcrumb,.breadcrumb-wrapper,
.product-tabs,.tabs,#product-infos-tabs,.scroll-box,#scroll-top,
#notifications,.notifications-container,
.block-reassurance,.alert-warning,.alert-info,.alert-success
{ display:none !important; }

/* ── 2. Zero wrapper/body margins ── */
html,body { margin-top:0 !important; padding-top:0 !important; }
#wrapper,#main,#content,#content-wrapper,.page-wrapper,section#main
{ margin-top:0 !important; padding-top:0 !important; }

/* ── 3. Mini landing header (56px, fixed top) ── */
#lp-mini-header {
    position:fixed; top:0; left:0; right:0; height:56px;
    background:#fff; box-shadow:0 2px 12px rgba(0,0,0,.10);
    display:flex; align-items:center; justify-content:space-between;
    padding:0 12px; z-index:9999;
    animation:lp-slide-down .3s ease;
}
@keyframes lp-slide-down {
    from { transform:translateY(-100%); opacity:0; }
    to   { transform:translateY(0);     opacity:1; }
}
/* Burger button — hidden on landing pages */
#lp-burger {
    width:44px; height:44px; border:none; background:none;
    cursor:pointer; display:none; align-items:center; justify-content:center;
    border-radius:8px; transition:background .15s; color:#333; flex-shrink:0;
    padding:0;
}
#lp-burger:hover { background:#f5f5f5; }
/* Logo — absolute center */
#lp-logo-link {
    position:absolute; left:50%; transform:translateX(-50%);
    display:flex; align-items:center; text-decoration:none;
}
#lp-logo-img { max-height:38px; width:auto; display:block; }
.lp-hdr-spacer { width:44px; flex-shrink:0; }
/* Cart affordance — the landing hides the site header, so without this the
   cart a customer just filled is unreachable and add-to-cart gives no feedback.
   Inner markup is the theme-skinned ps_shoppingcart widget (.tw-cart). */
/* margin-inline-start:auto, not justify-content — the burger is display:none on
   landings, so space-between would otherwise pin the cart to the start edge. */
.lp-hdr-cart { flex-shrink:0; display:flex; align-items:center; margin-inline-start:auto; }
.lp-hdr-cart .tw-cart { position:relative; }

/* ── 4. Slide-in drawer ── */
#lp-drawer {
    position:fixed; inset:0; z-index:10000;
    pointer-events:none; visibility:hidden;
}
#lp-drawer.lp-open { pointer-events:auto; visibility:visible; }
#lp-backdrop {
    position:absolute; inset:0;
    background:rgba(0,0,0,0); transition:background .3s;
}
#lp-drawer.lp-open #lp-backdrop { background:rgba(0,0,0,.45); }
#lp-panel {
    position:absolute; top:0; left:0; bottom:0;
    width:min(280px,85vw); background:#fff;
    transform:translateX(-100%);
    transition:transform .3s cubic-bezier(.4,0,.2,1);
    display:flex; flex-direction:column;
    box-shadow:4px 0 24px rgba(0,0,0,.12);
    overflow-y:auto;
}
#lp-drawer.lp-open #lp-panel { transform:translateX(0); }
.lp-panel-head {
    display:flex; align-items:center; justify-content:space-between;
    padding:10px 14px; border-bottom:1px solid #f0f0f0; min-height:56px;
}
.lp-panel-head img { max-height:32px; width:auto; }
#lp-close {
    width:36px; height:36px; border:none; background:none;
    cursor:pointer; border-radius:6px; color:#555;
    display:flex; align-items:center; justify-content:center;
    transition:background .15s; padding:0;
}
#lp-close:hover { background:#f0f0f0; }
#lp-nav {
    list-style:none; margin:0; padding:6px 0; flex:1;
}
#lp-nav li a {
    display:block; padding:14px 20px;
    color:#2d2d2d; text-decoration:none;
    font-size:15px; font-weight:500;
    border-bottom:1px solid #f8f8f8;
    transition:background .15s, color .15s;
}
#lp-nav li a:hover { background:#fff8f3; color:#e67e22; }

/* ── 5. Content offset under the 56px bar ── */
body.lp-chrome-hidden #wrapper,
body.lp-chrome-hidden #main,
body.lp-chrome-hidden section#main,
body.lp-chrome-hidden .page-wrapper { padding-top:56px !important; }

/* ── 6. Sticky CTA — bottom-right FAB, never overlaps content ── */
#lp-sticky-cta {
    position:fixed;
    bottom:80px;
    right:24px;
    left:auto;
    z-index:9998;
    pointer-events:none;
    transform:translateY(calc(100% + 40px));
    transition:transform .35s cubic-bezier(.4,0,.2,1),
               opacity .35s ease;
    opacity:0;
    white-space:nowrap;
}
#lp-sticky-cta.lp-visible {
    transform:translateY(0);
    pointer-events:auto;
    opacity:1;
}
#lp-sticky-btn {
    display:inline-flex; align-items:center; gap:7px;
    background:#e67e22;
    color:#fff !important;
    font-size:14px; font-weight:700;
    padding:12px 22px;
    border-radius:50px;
    text-decoration:none;
    letter-spacing:.3px;
    box-shadow:0 6px 20px rgba(230,126,34,.5);
    cursor:pointer;
    transition:background .18s, box-shadow .18s, transform .18s;
}
#lp-sticky-btn:hover {
    background:#cf6d17;
    box-shadow:0 8px 28px rgba(230,126,34,.6);
    transform:translateY(-2px);
}
#lp-sticky-btn:active { transform:translateY(0); }
/* Mobile: raise above browser chrome bar AND scroll-to-top button */
@media (max-width:767px) {
    #lp-sticky-cta { bottom:90px; right:16px; }
}

/* ── 7. Layout polish ── */
#content-wrapper > .row:first-child { margin-top:0 !important; }
.page-product { padding-bottom:0 !important; }

/* ── 8. Language switcher in drawer ── */
.lp-lang-switcher {
    margin-top:auto;
    padding:14px 20px 16px;
    border-top:1px solid #eee;
}
.lp-lang-label {
    display:block;
    font-size:11px;
    font-weight:600;
    color:#999;
    text-transform:uppercase;
    letter-spacing:.8px;
    margin-bottom:10px;
}
.lp-lang-list {
    display:flex;
    flex-wrap:wrap;
    gap:8px;
}
.lp-lang-item {
    display:inline-flex;
    align-items:center;
    gap:5px;
    padding:5px 10px;
    border-radius:20px;
    border:1px solid #ddd;
    font-size:12px;
    font-weight:600;
    color:#555;
    text-decoration:none;
    transition:border-color .15s, color .15s, background .15s;
}
.lp-lang-item img { border-radius:2px; vertical-align:middle; }
.lp-lang-item:hover { border-color:#e67e22; color:#e67e22; }
.lp-lang-item.lp-lang-active {
    background:#e67e22;
    border-color:#e67e22;
    color:#fff !important;
}
#lp-panel {
    display:flex;
    flex-direction:column;
}
/* ── 9. Footer links — visible but not clickable on landing pages ── */
#footer a, footer#footer a, .footer-container a, footer a {
    pointer-events:none !important;
    cursor:default !important;
}

/* ── 10. Product cover: hide zoom overlay & scroll-box arrows ── */
/* The modal it targets is removed on landing pages — hide the trigger too */
.product-cover .layer,
.product-cover .layer .zoom-in,
.scroll-box-arrows, .scroll-box-arrows.scroll {
    display:none !important;
}

/* ── 11. Product cover carousel arrows — RTL fix ── */
/* In Arabic (RTL) the prev arrow sits on the right, next on the left */
[dir="rtl"] .pcover-prev,
html[lang^="ar"] .pcover-prev {
    left:auto !important;
    right:10px !important;
    transform:translateY(-50%) scaleX(-1) !important;
}
[dir="rtl"] .pcover-next,
html[lang^="ar"] .pcover-next {
    right:auto !important;
    left:10px !important;
    transform:translateY(-50%) scaleX(-1) !important;
}

/* ── 12. Product cover: neutralise elevatezoom wrapper sizing ──
   elevatezoom (imageCrossfade mode) wraps the cover <img> in a .zoomWrapper
   div with pixel dimensions read at init time, then sets position:absolute
   on the img.  On each carousel swap, swapAction() re-measures the hidden
   thumbnail img (still at loading.gif / tiny dimensions) and shrinks the
   wrapper to those tiny pixels — every subsequent carousel frame renders
   inside that miniature box.
   Fix: reset the wrappers to 100% and put the img back in normal flow. */
.product-cover-slider .zoomWrapper,
.product-cover-slider .zoomPad,
.product-cover-slider .zoomWrapperImage {
    width:100% !important;
    height:auto !important;
    float:none !important;
    position:static !important;
}
.product-cover-slider .js-qv-product-cover,
.product-cover-slider .zoomWrapper > img,
.product-cover-slider .zoomPad > img {
    position:static !important;
    width:100% !important;
    height:auto !important;
    display:block !important;
    max-width:100% !important;
}
</style>';
                }
                /* Packs enabled but chrome NOT hidden — inject minimal style block */
                if ($packsHideCss) {
                    return '<style id="lp-packs-hide">' . $packsHideCss . '</style>';
                }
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

        if (!$idProduct || !LpcodProductLanding::isLandingEnabled($idProduct)) {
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

        if (!$idProduct || !LpcodProductLanding::isLandingEnabled($idProduct)) {
            return '';
        }

        $landing = LpcodProductLanding::loadByProduct($idProduct);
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

        return $this->fetch('module:landingpagecod/views/templates/hook/rating_bar.tpl');
    }

    public function hookDisplayFooterProduct($params)
    {
        $idProduct = $this->resolveProductId($params);

        if (!$idProduct || !LpcodProductLanding::isLandingEnabled($idProduct)) {
            return '';
        }

        $landing  = LpcodProductLanding::loadByProduct($idProduct);
        $idLang   = (int) $this->context->language->id;
        $uploadUrl = $this->getPathUri() . 'uploads/';
        $output   = '';

        // ── Product short description for landing page injection ──
        $productObj  = isset($params['product']) ? $params['product'] : null;
        $shortDesc   = '';
        if ($productObj) {
            if (!empty($productObj->description_short)) {
                $shortDesc = trim(strip_tags($productObj->description_short));
            } elseif (!empty($productObj->description)) {
                $shortDesc = trim(mb_substr(strip_tags($productObj->description), 0, 280));
                if (mb_strlen(strip_tags($productObj->description)) > 280) {
                    $shortDesc .= '...';
                }
            }
        }
        $shortDescJs = json_encode($shortDesc);

        // =================================================================
        // MINI LANDING-PAGE HEADER (when hide_chrome is ON)
        //
        // Injects a slim 56px sticky bar that replaces the removed site
        // header. Contains:
        //   - Left:  Shop name styled as brand link back to homepage
        //   - Right: "Commander maintenant" anchor CTA → scrolls to #qo-box
        //
        // The corresponding CSS for #lp-mini-header is injected earlier
        // in hookDisplayHeader via the flash-prevention <style> block.
        // If hookDisplayHeader already returned early (style block), the
        // element is ready and styled immediately on parse.
        // =================================================================
        if ((int) $landing->hide_chrome) {
            // ── Logo URL (PS_LOGO config key → /img/ directory) ──
            $logoFile  = Configuration::get('PS_LOGO');
            // getBaseURL(true), not _PS_BASE_URL_: the constant is the shop's
            // *non-SSL* base, so the mini-header logo came back as http://… on
            // an https landing page — mixed content the browser has to
            // auto-upgrade, and a broken image on any client that doesn't. It
            // already carries the base URI, so __PS_BASE_URI__ goes with it.
            $logoUrl   = $this->context->shop->getBaseURL(true) . 'img/' . $logoFile;
            $shopName  = htmlspecialchars(Configuration::get('PS_SHOP_NAME'), ENT_QUOTES, 'UTF-8');
            $homeUrl   = $this->context->link->getPageLink('index');

            // ── Top-level categories for the burger navigation ──
            $topCats   = Category::getHomeCategories($idLang, true, (int) $this->context->shop->id);
            $navItems  = '';
            if (!empty($topCats)) {
                foreach ($topCats as $cat) {
                    $catUrl  = $this->context->link->getCategoryLink(
                        (int) $cat['id_category'],
                        $cat['link_rewrite']
                    );
                    $catName = htmlspecialchars($cat['name'], ENT_QUOTES, 'UTF-8');
                    $navItems .= '<li><a href="' . $catUrl . '">' . $catName . '</a></li>';
                }
            }

            // ── CTA label: translated per active language ──
            $ctaLabels = array(
                'fr' => 'Acheter maintenant',
                'ar' => 'اشتري الآن',
                'en' => 'Buy now',
                'es' => 'Comprar ahora',
                'de' => 'Jetzt kaufen',
                'it' => 'Acquista ora',
                'pt' => 'Comprar agora',
            );
            // ── Cart widget for the mini header ──
            // The landing hides the site header, so the cart has no entry point
            // here. Rendering the real ps_shoppingcart widget (theme-skinned)
            // also gives ps_shoppingcart.js the .blockcart[data-refresh-url] it
            // needs, so add-to-cart refreshes the badge and opens its modal.
            $cartWidget = '';
            $cartModule = Module::getInstanceByName('ps_shoppingcart');
            if ($cartModule && $cartModule->active && !Configuration::isCatalogMode()) {
                $cartWidget = $cartModule->renderWidget('displayTop', array());
            }

            $langIso     = strtolower(Language::getIsoById($idLang) ?: 'fr');
            $ctaLabel    = isset($ctaLabels[$langIso]) ? $ctaLabels[$langIso] : 'Acheter maintenant';
            $ctaLabelEsc = htmlspecialchars($ctaLabel, ENT_QUOTES, 'UTF-8');

            // ── Language switcher HTML for the drawer ──
            $activeLanguages = Language::getLanguages(true, (int) $this->context->shop->id);
            $langSwitcher    = '';
            if (count($activeLanguages) > 1) {
                $switchLabel  = ($langIso === 'ar') ? 'اللغة' : 'Langue';
                $langSwitcher = '<div class="lp-lang-switcher">';
                $langSwitcher .= '<span class="lp-lang-label">' . $switchLabel . '</span>';
                $langSwitcher .= '<div class="lp-lang-list">';
                foreach ($activeLanguages as $lang) {
                    $isActive   = ((int) $lang['id_lang'] === (int) $idLang);
                    // https, for the same reason as the logo above.
                    $flagImg    = $this->context->shop->getBaseURL(true) . 'img/l/' . (int) $lang['id_lang'] . '.jpg';
                    $productUrl = $this->context->link->getProductLink(
                        $idProduct,
                        null,
                        null,
                        null,
                        (int) $lang['id_lang']
                    );
                    $isoUp     = htmlspecialchars(Tools::strtoupper($lang['iso_code']), ENT_QUOTES, 'UTF-8');
                    $langName  = htmlspecialchars($lang['name'], ENT_QUOTES, 'UTF-8');
                    $activeCls = $isActive ? ' lp-lang-active' : '';
                    $langSwitcher .= '<a href="' . $productUrl . '" class="lp-lang-item' . $activeCls . '" title="' . $langName . '">';
                    $langSwitcher .= '<img src="' . $flagImg . '" alt="' . $isoUp . '" width="20" height="14"> ';
                    $langSwitcher .= $isoUp;
                    $langSwitcher .= '</a>';
                }
                $langSwitcher .= '</div></div>';
            }

            $output .= '
<!-- landingpagecod: mini landing header -->
<div id="lp-mini-header">
    <button id="lp-burger" type="button" aria-label="Menu" aria-expanded="false" aria-controls="lp-drawer">
        <svg xmlns="http://www.w3.org/2000/svg" width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
            <line x1="3" y1="6" x2="21" y2="6"/>
            <line x1="3" y1="12" x2="21" y2="12"/>
            <line x1="3" y1="18" x2="21" y2="18"/>
        </svg>
    </button>
    <a id="lp-logo-link" href="' . $homeUrl . '" aria-label="' . $shopName . '">
        <img id="lp-logo-img" src="' . $logoUrl . '" alt="' . $shopName . '">
    </a>
    ' . ($cartWidget !== ''
        ? '<div class="lp-hdr-cart"><div class="tw-cart">' . $cartWidget . '</div></div>'
        : '<div class="lp-hdr-spacer" aria-hidden="true"></div>') . '
</div>

<!-- landingpagecod: navigation drawer -->
<div id="lp-drawer" aria-hidden="true" role="dialog" aria-modal="true" aria-label="Navigation">
    <div id="lp-backdrop" aria-hidden="true"></div>
    <nav id="lp-panel">
        <div class="lp-panel-head">
            <img src="' . $logoUrl . '" alt="' . $shopName . '">
            <button type="button" id="lp-close" aria-label="Fermer">
                <svg xmlns="http://www.w3.org/2000/svg" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" aria-hidden="true">
                    <line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/>
                </svg>
            </button>
        </div>
        <ul id="lp-nav">' . $navItems . '</ul>
        ' . $langSwitcher . '
    </nav>
</div>

<!-- landingpagecod: sticky CTA (appears after form leaves viewport) -->
<div id="lp-sticky-cta" aria-live="polite" aria-hidden="true">
    <a id="lp-sticky-btn" href="#qo-box" role="button">' . $ctaLabelEsc . '</a>
</div>';
        }

        // =================================================================
        // SECTION 1: FEATURES (rendered FIRST)
        // =================================================================
        $output .= $this->renderFeaturesSection($landing, $idLang, $uploadUrl);

        // =================================================================
        // SECTION 2: REVIEWS (rendered SECOND)
        // =================================================================
        $output .= $this->renderReviewsSection($landing, $uploadUrl);

        // =================================================================
        // SECTION 2.5: TRUST BADGES (under reviews)
        // =================================================================
        $output .= $this->renderTrustBadgesSection();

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

        if ((int) $landing->hide_chrome) {
            /*
             * Hides the PrestaShop theme chrome (header, nav, breadcrumb, footer).
             *
             * WHY DOM REMOVAL:
             *   Header and footer are hardcoded in the theme layout template
             *   (e.g. _theme/templates/layouts/layout-full-width.tpl).
             *   No PHP hook intercepts layout-level rendering — Hook::exec()
             *   only targets named hooks, not layout structure.
             *
             * FLASH PREVENTION:
             *   A <style> injected in hookDisplayHeader would be the cleanest
             *   approach, but since we are already in displayFooterProduct we
             *   use a minimal inline <style> block prepended to $output earlier.
             *   This style runs before DOMContentLoaded and hides the elements
             *   immediately, preventing any visible flash.
             *
             * SELECTOR COVERAGE (Classic theme + most PS 1.7/8 themes):
             *   #header, #_desktop_top_menu   → Classic theme header & nav
             *   .header-top, .header-nav      → popular theme variants
             *   nav#header                    → some custom themes
             *   #wrapper > .breadcrumb,
             *   nav.breadcrumb, #breadcrumb   → breadcrumb block
             *   #footer, footer#footer,
             *   .footer-container            → Classic theme footer
             */
            $domRemovals = array_merge($domRemovals, array(
                '#header',
                '.header-top',
                '.header-nav',
                '#_desktop_top_menu',
                '#_mobile_top_menu',
                'nav#header',
                '#breadcrumb',
                'nav.breadcrumb',
                '.breadcrumb-wrapper',
                // Footer kept visible (legal links: CGV, Mentions légales, etc.)
                // '#footer', 'footer#footer', '.footer-container',
                // PS product-page artifacts that have no semantic value standalone
                '.product-availability',   // "En stock" status row
                '.product-minimal-quantity',
                '.wishlist-button-add',
                '.btn-touchspin',
                '#blockcart-modal',        // cart modal not needed on landing
            ));
        }

        if (!empty($domRemovals)) {
            $selectorsJs  = json_encode($domRemovals);
            $chromeHidden = (int) $landing->hide_chrome;
            $output .= '
<script type="text/javascript">
document.addEventListener("DOMContentLoaded", function() {

    /* ── 1. DOM removal ── */
    var selectors = ' . $selectorsJs . ';
    selectors.forEach(function(sel) {
        document.querySelectorAll(sel).forEach(function(el) {
            if (el.parentNode) el.parentNode.removeChild(el);
        });
    });

    if (!' . $chromeHidden . ') return;

    /* ── 2. Body class → 56px offset CSS ── */
    document.body.classList.add("lp-chrome-hidden");

    /* ── 2b. Product short description — injected into the product info column ──
     * We anchor off the product h1 (always in the right column) to find
     * the correct column container, then insert the description after the
     * manufacturer / brand line — well above the QO form.
     */
    (function() {
        var desc = ' . $shortDescJs . ';
        if (!desc || !desc.trim()) return;

        var p = document.createElement("p");
        p.id  = "lp-product-desc";
        p.textContent = desc;
        p.style.cssText = [
            "font-size:14px",
            "line-height:1.7",
            "color:#666",
            "margin:10px 0 18px",
            "padding:0",
            "font-family:inherit",
            "width:100%",
            "display:block"
        ].join(";");

        /* Strategy 1 — insert after manufacturer/brand line in the h1 column */
        var h1 = document.querySelector("h1.h1, h1[itemprop=\'name\'], h1.product-title, .page-product h1");
        if (h1) {
            var col = h1.closest(".col-md-6, .col-sm-12, .col-lg-6, .product-information") || h1.parentNode;
            var anchor = col.querySelector(".product-manufacturer, .product-brand, .manufacturer-block");
            if (!anchor) {
                /* fallback: insert after the h1 itself */
                anchor = h1;
            }
            if (anchor && anchor.parentNode) {
                anchor.parentNode.insertBefore(p, anchor.nextSibling);
                return;
            }
        }

        /* Strategy 2 — insert after the rating widget as final fallback */
        var rating = document.querySelector(".lp-rating-bar, .star-content, .product-rating");
        if (rating && rating.parentNode) {
            rating.parentNode.insertBefore(p, rating.nextSibling);
        }
    })();

    /* ── 3. Burger drawer ── */
    var burger  = document.getElementById("lp-burger");
    var drawer  = document.getElementById("lp-drawer");
    var backdrop = document.getElementById("lp-backdrop");
    var closeBtn = document.getElementById("lp-close");

    function openDrawer() {
        if (!drawer) return;
        drawer.classList.add("lp-open");
        drawer.setAttribute("aria-hidden", "false");
        if (burger) burger.setAttribute("aria-expanded", "true");
        document.body.style.overflow = "hidden";
    }
    function closeDrawer() {
        if (!drawer) return;
        drawer.classList.remove("lp-open");
        drawer.setAttribute("aria-hidden", "true");
        if (burger) burger.setAttribute("aria-expanded", "false");
        document.body.style.overflow = "";
    }

    if (burger)   burger.addEventListener("click", openDrawer);
    if (backdrop) backdrop.addEventListener("click", closeDrawer);
    if (closeBtn) closeBtn.addEventListener("click", closeDrawer);
    document.addEventListener("keydown", function(e) {
        if (e.key === "Escape" && drawer && drawer.classList.contains("lp-open")) closeDrawer();
    });

    /* ── 4. Gap cleanup — collapse confirmed-empty #wrapper containers ──
     * Only hides a direct #wrapper child if it contains no visible text
     * and no images — meaning all its content was already removed above.
     * This avoids accidentally hiding the product container.
     */
    var wrapper = document.getElementById("wrapper");
    if (wrapper) {
        Array.prototype.forEach.call(wrapper.children, function(child) {
            var tag = child.tagName.toUpperCase();
            var id  = child.id || "";
            /* Always keep: section/main elements and our lp-* elements */
            if (tag === "MAIN" || tag === "SECTION" ||
                id === "main" || id.indexOf("lp-") === 0) return;
            /* Only collapse if genuinely empty (all real content was removed) */
            var hasText  = child.textContent.trim().length > 0;
            var hasImage = !!child.querySelector("img, picture, video");
            var hasForm  = !!child.querySelector("form, input, button");
            if (!hasText && !hasImage && !hasForm) {
                child.style.setProperty("display",  "none",   "important");
                child.style.setProperty("margin",   "0",      "important");
                child.style.setProperty("padding",  "0",      "important");
            }
        });
    }

    /* ── 5. Sticky CTA — show only after user scrolls PAST the form ── */
    var stickyCta = document.getElementById("lp-sticky-cta");
    var stickyBtn = document.getElementById("lp-sticky-btn");
    var qoForm    = document.getElementById("qo-box") ||
                    document.querySelector(".qo-form-wrapper") ||
                    document.querySelector(".quickorder-form") ||
                    document.querySelector("[class*=\'quickorder\']");

    function refreshCta(formIsVisible) {
        if (!stickyCta) return;
        stickyCta.classList.toggle("lp-visible", !formIsVisible);
        stickyCta.setAttribute("aria-hidden", formIsVisible ? "true" : "false");
    }

    if (stickyCta && qoForm && "IntersectionObserver" in window) {
        new IntersectionObserver(function(e) {
            var entry = e[0];
            var formVisible;
            if (entry.isIntersecting) {
                /* Form is partially or fully in viewport — hide CTA */
                formVisible = true;
            } else {
                /* Form is OUT of viewport.
                 * top < 0 → scrolled PAST the form → show CTA
                 * top > 0 → form not reached yet    → keep hidden */
                formVisible = entry.boundingClientRect.top > 0;
            }
            refreshCta(formVisible);
        }, { threshold: 0 }).observe(qoForm);
    }

    /* ── 6. Scroll offset fix — 56px header + 12px breathing room ──
     * scrollIntoView({ block:"start" }) ignores fixed headers — the
     * form top gets hidden behind the 56px bar. Manual scrollTo with
     * getBoundingClientRect() + pageYOffset - 68 corrects this.
     */
    if (stickyBtn) {
        stickyBtn.addEventListener("click", function(e) {
            e.preventDefault();
            var target = qoForm || document.getElementById("qo-box");
            if (target) {
                var top = target.getBoundingClientRect().top
                          + window.pageYOffset - 68;
                window.scrollTo({ top: top, behavior: "smooth" });
            }
        });
    }

    /* ── 7. Product cover — defeat elevatezoom inline sizing ──────────────
     * elevatezoom sets position:absolute on the cover <img> and a fixed
     * pixel width/height on the .zoomWrapper parent.  On every carousel
     * swap its swapAction() re-measures the hidden thumbnail (still at
     * loading.gif dimensions) and shrinks the wrapper to ~250 px.
     * CSS !important cannot win because elevatezoom rewrites the inline
     * style *after* the CSS cascade runs.
     *
     * Fix: use a MutationObserver to watch both the img and its wrapper for
     * style attribute mutations and immediately overwrite with correct values.
     * Also run inline fixes at load + after a short delay to catch init. */
    (function() {
        var coverImg = document.querySelector(".product-cover .js-qv-product-cover");
        if (!coverImg) return;

        function fixCoverSize() {
            /* Reset the wrapper (.zoomWrapper or .zoomPad) */
            var parent = coverImg.parentElement;
            if (parent && parent !== coverImg.closest(".product-cover-slider") &&
                (/zoomWrapper|zoomPad/i.test(parent.className || ""))) {
                parent.style.setProperty("width",    "100%",   "important");
                parent.style.setProperty("height",   "auto",   "important");
                parent.style.setProperty("float",    "none",   "important");
                parent.style.setProperty("display",  "block",  "important");
            }
            /* Reset the img itself */
            coverImg.style.removeProperty("position");
            coverImg.style.setProperty("width",   "100%",  "important");
            coverImg.style.setProperty("height",  "auto",  "important");
            coverImg.style.setProperty("display", "block", "important");
        }

        /* Watch for elevatezoom re-writing inline styles */
        if (window.MutationObserver) {
            var mo = new MutationObserver(function(mutations) {
                var needsFix = false;
                mutations.forEach(function(m) {
                    if (m.attributeName === "style") needsFix = true;
                });
                if (needsFix) {
                    /* defer one microtask so elevatezoom finishes its write */
                    setTimeout(fixCoverSize, 0);
                }
            });
            mo.observe(coverImg, { attributes: true, attributeFilter: ["style"] });
            if (coverImg.parentElement) {
                mo.observe(coverImg.parentElement, { attributes: true, attributeFilter: ["style"] });
            }
        }

        /* Eagerly fix on load + after elevatezoom initialises */
        fixCoverSize();
        setTimeout(fixCoverSize, 100);
        setTimeout(fixCoverSize, 500);
        setTimeout(fixCoverSize, 1500);
    })();

});
</script>';
        }

        // =================================================================
        // QUANTITY PACKS — inject inline CSS + JS (never cached, always fresh)
        // =================================================================
        $qtyPacksConfig = $landing->getQtyPacks();
        if (!empty($qtyPacksConfig['enabled']) && !empty($qtyPacksConfig['packs'])) {
            $productForPrice = new Product($idProduct, false, $idLang);
            $unitPrice       = (float) $productForPrice->getPrice(true, null, 2);
            $currencySign    = $this->context->currency->sign;

            $labelChoose  = $this->l('Choose quantity');
            $labelPiece   = $this->l('piece');
            $labelPieces  = $this->l('pieces');

            $uploadUrl  = $this->getPathUri() . 'uploads/';
            $packsJson = json_encode($qtyPacksConfig['packs']);

            /* Inline CSS — injected fresh every page, never served from browser cache.
               Overrides any theme or other module rule via !important + #qo-box scope. */
            $output .= '<style id="lpcod-packs-css">
#lpcod-packs-wrap{margin-bottom:10px}
.lpcod-packs-label{display:block!important;font-size:13px;font-weight:600;color:#333;margin-bottom:8px}
#qo-box .lpcod-pack-grid{display:flex!important;flex-wrap:wrap!important;margin:-5px!important;padding:0!important}
#qo-box .lpcod-pack-btn{
    flex:1 1 0!important;min-width:80px;margin:5px!important;
    display:flex!important;flex-direction:column!important;
    align-items:center!important;justify-content:center!important;
    gap:4px;padding:10px 8px;
    border:2px solid #e67e22!important;border-radius:6px!important;
    background:#fff!important;color:#e67e22!important;
    cursor:pointer!important;
    transition:background .18s,color .18s,box-shadow .18s!important;
    text-align:center!important;box-sizing:border-box!important;
    font-family:inherit!important;font-size:inherit!important;
    line-height:normal!important;text-transform:none!important;
    letter-spacing:normal!important;white-space:normal!important;
    vertical-align:top!important;outline:none!important
}
#qo-box .lpcod-pack-btn:hover{background:rgba(230,126,34,.08)!important}
#qo-box .lpcod-pack-btn.lpcod-pack-selected{background:#e67e22!important;color:#fff!important;box-shadow:0 3px 10px rgba(230,126,34,.40)!important}
#qo-box .lpcod-pack-qty-label{display:block!important;font-size:13px!important;font-weight:700!important;color:inherit!important;line-height:1.2!important;text-transform:none!important}
#qo-box .lpcod-pack-badge{display:inline-block!important;font-size:10px!important;font-weight:700!important;color:#fff!important;background:#e74c3c!important;border-radius:20px!important;padding:1px 7px!important;line-height:1.6!important}
#qo-box .lpcod-pack-btn.lpcod-pack-selected .lpcod-pack-badge{background:rgba(0,0,0,.18)!important}
#qo-box .lpcod-pack-price-old{display:block!important;font-size:11px!important;color:#aaa!important;text-decoration:line-through!important;line-height:1.2!important}
#qo-box .lpcod-pack-btn.lpcod-pack-selected .lpcod-pack-price-old{color:rgba(255,255,255,.65)!important}
#qo-box .lpcod-pack-price{display:block!important;font-size:14px!important;font-weight:800!important;color:inherit!important;line-height:1.2!important}
#qo-box .lpcod-pack-grid.lpcod-single .lpcod-pack-btn{flex-direction:row!important;justify-content:space-between!important}
@media(max-width:360px){#qo-box .lpcod-pack-btn{min-width:calc(50% - 10px)}}
#qo-box .lpcod-pack-img{display:block!important;width:50px!important;height:50px!important;object-fit:cover!important;border-radius:4px!important;margin:0 auto 4px!important}
#qo-box .lpcod-pack-btn.lpcod-pack-selected .lpcod-pack-img{border:2px solid rgba(255,255,255,.6)!important}
</style>';

            $output .= '
<script type="text/javascript">
(function() {
    var CFG = {
        unit_price:   ' . $unitPrice . ',
        currency:     ' . json_encode($currencySign) . ',
        upload_url:   ' . json_encode($uploadUrl) . ',
        label_choose: ' . json_encode($labelChoose) . ',
        label_piece:  ' . json_encode($labelPiece) . ',
        label_pieces: ' . json_encode($labelPieces) . ',
        packs:        ' . $packsJson . '
    };

    function round2(n) { return Math.round(n * 100) / 100; }

    function computePack(pack) {
        var base  = round2(CFG.unit_price * pack.qty);
        var after = base;
        if (pack.reduction_type === "percent" && pack.reduction_value > 0) {
            after = round2(base * (1 - pack.reduction_value / 100));
        } else if (pack.reduction_type === "amount" && pack.reduction_value > 0) {
            after = Math.max(0, round2(base - pack.reduction_value));
        }
        return { base: base, final: after };
    }

    function fmt(n) { return Math.round(n) + CFG.currency; }

    function buildPacksUI() {
        var qtyWrap  = document.getElementById("qo-qty-wrap");
        var qtyInput = document.getElementById("qo_qty");
        if (!qtyWrap || !qtyInput) return; // quickorder not present

        /* Sync unit_price with the actual price shown in the QO form price bar.
           This handles specific prices, catalog rules, tax display, etc. — whatever
           the quickorder module computed is the ground truth for the customer. */
        var priceEl = document.querySelector("#qo-box .qo-price-current");
        if (priceEl) {
            /* Strip all non-numeric except . and , then normalise decimal separator */
            var raw = priceEl.textContent.replace(/[^\d.,٠-٩]/g, "");
            /* Handle "750,00" (French) → "750.00" ; "750.00" (period) stays */
            raw = raw.replace(/,(\d{2})$/, ".$1").replace(/,/g, "");
            var parsed = parseFloat(raw);
            if (parsed > 0) { CFG.unit_price = parsed; }
        }

        /* Wrapper */
        var wrap = document.createElement("div");
        wrap.id        = "lpcod-packs-wrap";
        wrap.className = "qo-f";

        /* Label */
        var lbl = document.createElement("label");
        lbl.textContent = CFG.label_choose;
        lbl.className   = "lpcod-packs-label";
        wrap.appendChild(lbl);

        /* Grid */
        var grid = document.createElement("div");
        grid.className = "lpcod-pack-grid" + (CFG.packs.length === 1 ? " lpcod-single" : "");
        wrap.appendChild(grid);

        CFG.packs.forEach(function(pack) {
            var prices      = computePack(pack);
            var hasDisc     = prices.final < prices.base;
            var packQty     = Math.max(1, parseInt(pack.qty, 10) || 1);
            var autoLabel   = packQty === 1
                ? ("1 " + CFG.label_piece)
                : (packQty + " " + CFG.label_pieces);
            var displayLabel = (pack.label && pack.label.trim())
                ? pack.label.trim()
                : autoLabel;

            var btn = document.createElement("button");
            btn.type      = "button";
            btn.className = "lpcod-pack-btn";
            btn.setAttribute("data-qty", packQty);

            var inner = "";
            if (pack.image && pack.image.trim()) {
                inner += "<img class=\"lpcod-pack-img\" src=\"" + CFG.upload_url + pack.image.trim() + "\" alt=\"\" />";
            }
            inner += "<span class=\"lpcod-pack-qty-label\">" + displayLabel + "</span>";
            if (hasDisc) {
                var badgeText = pack.reduction_type === "percent"
                    ? ("-" + Math.round(pack.reduction_value) + "%")
                    : ("-" + fmt(pack.reduction_value));
                inner += "<span class=\"lpcod-pack-badge\">" + badgeText + "</span>";
                inner += "<span class=\"lpcod-pack-price-old\">" + fmt(prices.base) + "</span>";
            }
            inner += "<span class=\"lpcod-pack-price\">" + fmt(prices.final) + "</span>";
            btn.innerHTML = inner;

            btn.addEventListener("click", function() {
                grid.querySelectorAll(".lpcod-pack-btn").forEach(function(b) {
                    b.classList.remove("lpcod-pack-selected");
                });
                btn.classList.add("lpcod-pack-selected");
                qtyInput.value = packQty;
                updatePriceBar(prices.base, prices.final, pack);
            });

            grid.appendChild(btn);
        });

        /* Insert before qty wrap (which stays hidden so #qo_qty is still in DOM) */
        qtyWrap.parentNode.insertBefore(wrap, qtyWrap);
        qtyWrap.style.display = "none";

        /* Auto-select first pack + trigger price bar update */
        var firstBtn = grid.querySelector(".lpcod-pack-btn");
        if (firstBtn) firstBtn.click();
    }

    function updatePriceBar(base, final, pack) {
        var priceBar  = document.querySelector("#qo-box .qo-price-bar");
        var currentEl = document.querySelector("#qo-box .qo-price-current");
        var oldEl     = document.querySelector("#qo-box .qo-price-old");
        var badgeEl   = document.querySelector("#qo-box .qo-discount-badge");
        if (!currentEl) return;

        currentEl.textContent = fmt(final);

        if (base > final) {
            /* Show original total (without pack discount) */
            if (oldEl) {
                oldEl.textContent   = fmt(base);
                oldEl.style.display = "";
            } else if (priceBar) {
                oldEl = document.createElement("span");
                oldEl.className    = "qo-price-old";
                oldEl.textContent  = fmt(base);
                priceBar.insertBefore(oldEl, currentEl);
            }
            /* Discount badge */
            var pct = pack.reduction_type === "percent"
                ? Math.round(pack.reduction_value)
                : Math.round(100 - (final / base * 100));
            if (badgeEl) {
                badgeEl.textContent   = "-" + pct + "%";
                badgeEl.style.display = "";
            } else if (priceBar) {
                badgeEl = document.createElement("span");
                badgeEl.className   = "qo-discount-badge";
                badgeEl.textContent = "-" + pct + "%";
                priceBar.insertBefore(badgeEl, currentEl);
            }
        } else {
            if (oldEl)   { oldEl.style.display   = "none"; }
            if (badgeEl) { badgeEl.style.display  = "none"; }
        }
    }

    if (document.readyState === "loading") {
        document.addEventListener("DOMContentLoaded", buildPacksUI);
    } else {
        buildPacksUI();
    }
})();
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
     * @param LpcodProductLanding $landing   Landing configuration object.
     * @param int            $idLang    Current language ID.
     * @param string         $uploadUrl Public URL to the uploads directory.
     *
     * @return string Rendered HTML or empty string.
     */
    private function renderFeaturesSection(LpcodProductLanding $landing, $idLang, $uploadUrl)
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
     * @param LpcodProductLanding $landing   Landing configuration object.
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
        return $this->fetch('module:landingpagecod/views/templates/hook/trust_badges.tpl');
    }

    private function renderReviewsSection(LpcodProductLanding $landing, $uploadUrl)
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
