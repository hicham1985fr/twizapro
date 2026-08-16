<?php
/**
 * TWIZA — the favourites endpoint behind the header drawer and the card hearts.
 *
 * WHY THIS EXISTS RATHER THAN blockwishlist's OWN CONTROLLER
 * ---------------------------------------------------------
 * blockwishlist stores the data well and presents it badly for this shop: its
 * hearts are injected by a Vue bundle whose modals arrive through
 * `displayFooter`, a hook the TWIZA theme's bespoke footer does not call (it
 * cannot: ps_linklist, ps_customeraccountlinks and ps_contactinfo sit on the
 * same hook and would re-inject three duplicate footer columns). The result on
 * the live site was a heart that did nothing at all — no request, no state
 * change, no error. And its add flow asks the customer to choose a named list,
 * which is not what the 13 August UX report describes.
 *
 * So: blockwishlist stays the STORE — its tables, its model class, its account
 * page — and this controller is the door the theme knocks on. One implicit
 * list per customer, created on first use, exactly as its own
 * getAllWishListAction does.
 *
 * ACTIONS
 *   state   GET  → {logged, count, ids[]}      paint the hearts already on screen
 *   toggle  POST → {logged, added, count}      one click adds, the next removes
 *   drawer  GET  → {logged, count, html}       the rows for the header drawer
 *
 * Every reply is JSON and every reply is a 200: a guest is `logged:false`, not
 * an error, because the drawer's job is to invite them to sign in.
 */

if (!defined('_PS_VERSION_')) {
    exit;
}

class TwizacontentFavoritesModuleFrontController extends ModuleFrontController
{
    /** @var bool tells FrontController not to render a page around us */
    public $ajax = true;

    /** @var bool */
    public $ssl = true;

    public function postProcess()
    {
        $action = (string) Tools::getValue('fav_action');

        /* Mutations carry the front static token. A forged add-to-favourites is
           hardly a catastrophe, but the check is one line and the alternative
           is a state-changing endpoint any other site can call. */
        if ($action === 'toggle' && !$this->tokenIsValid()) {
            $this->reply(['ok' => false, 'error' => 'bad_token']);
        }

        if (!$this->storeIsAvailable()) {
            /* blockwishlist uninstalled or its class missing: the layer goes
               quiet rather than fatal, and the theme simply shows no hearts. */
            $this->reply(['ok' => false, 'error' => 'unavailable', 'logged' => false, 'count' => 0, 'ids' => []]);
        }

        switch ($action) {
            case 'state':
                $this->reply($this->buildState());
                break;

            case 'toggle':
                $this->reply($this->toggle((int) Tools::getValue('id_product'), (int) Tools::getValue('id_product_attribute')));
                break;

            case 'drawer':
                $this->reply($this->buildDrawer());
                break;

            default:
                $this->reply(['ok' => false, 'error' => 'unknown_action']);
        }
    }

    /* =====================================================================
       ACTIONS
       ===================================================================== */

    private function buildState()
    {
        if (!$this->isLogged()) {
            return ['ok' => true, 'logged' => false, 'count' => 0, 'ids' => []];
        }

        $ids = $this->favouriteProductIds();

        return ['ok' => true, 'logged' => true, 'count' => count($ids), 'ids' => array_values($ids)];
    }

    /**
     * One click adds, the next removes. The report asks for exactly this and
     * for no page change, so the answer carries the new state and the new
     * count and the caller repaints from them.
     */
    private function toggle($idProduct, $idProductAttribute)
    {
        if (!$this->isLogged()) {
            return ['ok' => true, 'logged' => false, 'count' => 0];
        }

        if ($idProduct <= 0) {
            return ['ok' => false, 'error' => 'no_product', 'logged' => true];
        }

        $product = new Product($idProduct);
        if (!Validate::isLoadedObject($product)) {
            return ['ok' => false, 'error' => 'no_product', 'logged' => true];
        }

        $idWishlist = $this->defaultWishlistId();
        if (!$idWishlist) {
            return ['ok' => false, 'error' => 'no_list', 'logged' => true];
        }

        $idCustomer = (int) $this->context->customer->id;
        $already = in_array($idProduct, $this->favouriteProductIds(), true);

        if ($already) {
            /* Remove every combination of this product, not only the one the
               card happened to name: the card shows one heart per product and
               a second click has to empty it. */
            foreach ($this->favouriteRows() as $row) {
                if ((int) $row['id_product'] === $idProduct) {
                    WishList::removeProduct(
                        (int) $row['id_wishlist'],
                        $idCustomer,
                        $idProduct,
                        (int) $row['id_product_attribute']
                    );
                }
            }
            $added = false;
        } else {
            WishList::addProduct($idWishlist, $idCustomer, $idProduct, (int) $idProductAttribute, 1);
            $added = true;
        }

        $ids = $this->favouriteProductIds();

        return [
            'ok' => true,
            'logged' => true,
            'added' => $added,
            'count' => count($ids),
            'ids' => array_values($ids),
        ];
    }

    private function buildDrawer()
    {
        $logged = $this->isLogged();
        $products = $logged ? $this->presentFavourites() : [];

        /* postProcess() runs before FrontController::initContent(), which is
           what assigns $language, $urls and $static_token — so nothing global
           can be relied on inside the template and every value it needs is
           handed over here, the language direction included. */
        $this->context->smarty->assign([
            'fav_rtl' => ($this->context->language->iso_code === 'ar'),
            'fav_logged' => $logged,
            'fav_products' => $products,
            'fav_login_url' => $this->context->link->getPageLink('authentication', true),
            'fav_register_url' => $this->context->link->getPageLink('authentication', true, null, ['create_account' => 1]),
            'fav_shop_url' => $this->context->link->getCategoryLink(
                (int) Configuration::get('PS_HOME_CATEGORY'),
                null,
                (int) $this->context->language->id
            ),
            'fav_cart_url' => $this->context->link->getPageLink('cart', true),
            'fav_token' => Tools::getToken(false),
        ]);

        return [
            'ok' => true,
            'logged' => $logged,
            'count' => count($products),
            'html' => $this->context->smarty->fetch(
                'module:twizacontent/views/templates/front/favorites-rows.tpl'
            ),
        ];
    }

    /* =====================================================================
       THE STORE
       ===================================================================== */

    /**
     * blockwishlist's WishList model, or nothing.
     *
     * The class normally resolves through PrestaShop's module autoloader, but
     * a cold class_index makes that a coin toss on the first request after a
     * cache clear — so it is required explicitly when it is not already here.
     */
    private function storeIsAvailable()
    {
        if (class_exists('WishList')) {
            return true;
        }

        $path = _PS_MODULE_DIR_ . 'blockwishlist/classes/WishList.php';

        if (!file_exists($path)) {
            return false;
        }

        require_once $path;

        return class_exists('WishList');
    }

    /**
     * The customer's one list, created in silence on first use.
     *
     * Same shape as blockwishlist's own getAllWishListAction, so a list made
     * here is indistinguishable from one made by the module and its account
     * page keeps working.
     */
    private function defaultWishlistId()
    {
        $idCustomer = (int) $this->context->customer->id;
        $lists = WishList::getAllWishlistsByIdCustomer($idCustomer);

        if (!empty($lists)) {
            foreach ($lists as $list) {
                if (!empty($list['default'])) {
                    return (int) $list['id_wishlist'];
                }
            }

            return (int) $lists[0]['id_wishlist'];
        }

        $wishlist = new WishList();
        $wishlist->id_shop = (int) $this->context->shop->id;
        $wishlist->id_shop_group = (int) $this->context->shop->id_shop_group;
        $wishlist->id_customer = $idCustomer;
        $wishlist->name = Configuration::get('blockwishlist_WishlistDefaultTitle', (int) $this->context->language->id);

        if (!$wishlist->name) {
            $wishlist->name = $this->module->l('Mes favoris', 'favorites');
        }

        $wishlist->token = strtoupper(substr(
            sha1(uniqid((string) rand(), true) . _COOKIE_KEY_ . $idCustomer),
            0,
            16
        ));
        $wishlist->default = 1;

        if (!$wishlist->add()) {
            return 0;
        }

        return (int) $wishlist->id;
    }

    /** Every favourited row across the customer's lists, newest list first. */
    private function favouriteRows()
    {
        $rows = WishList::getAllProductByCustomer(
            (int) $this->context->customer->id,
            (int) $this->context->shop->id
        );

        return is_array($rows) ? $rows : [];
    }

    /** Distinct product ids, which is what a heart cares about. */
    private function favouriteProductIds()
    {
        $ids = [];

        foreach ($this->favouriteRows() as $row) {
            $id = (int) $row['id_product'];
            if (!in_array($id, $ids, true)) {
                $ids[] = $id;
            }
        }

        return $ids;
    }

    /**
     * Favourites as presented listing products — image, price, url, and
     * whatever else the hooks add (CooperativeMaker puts the cooperative on
     * every presented product, so the drawer names it for free).
     */
    private function presentFavourites()
    {
        $ids = $this->favouriteProductIds();

        if (!$ids) {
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

        foreach ($ids as $id) {
            /* A product deleted or disabled since it was favourited must not
               take the drawer down with it. */
            try {
                $presented = $presenter->present(
                    $settings,
                    $assembler->assembleProduct(['id_product' => (int) $id]),
                    $this->context->language
                );
            } catch (Throwable $e) {
                continue;
            }

            if (!empty($presented['name'])) {
                $out[] = $presented;
            }
        }

        return $out;
    }

    /* =====================================================================
       PLUMBING
       ===================================================================== */

    private function isLogged()
    {
        return isset($this->context->customer) && $this->context->customer->isLogged();
    }

    private function tokenIsValid()
    {
        return (string) Tools::getValue('fav_token') === (string) Tools::getToken(false);
    }

    /**
     * JSON out, and stop. `ajaxRender` is what sets the content type and
     * bypasses the layout; anything after it would be appended to the body.
     */
    private function reply(array $payload)
    {
        /* ajaxRender sends no content type of its own — only cache headers. */
        if (!headers_sent()) {
            header('Content-Type: application/json; charset=utf-8');
        }

        $this->ajaxRender(json_encode($payload));
        exit;
    }
}
