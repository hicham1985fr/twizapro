<?php
/**
 * TWIZA Tags — the main tags (Super Tags): collections a customer browses by.
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  ADR-328. A main tag is a COLLECTION: products of any category,        │
 * │  gathered around what the customer wants (offer, set a table, light a  │
 * │  room). An employee puts a product in it directly; no rule from a      │
 * │  rayon does. It stays a PrestaShop category under « Familles           │
 * │  commerciales », so its page, image, description, filters and manual   │
 * │  order are the shop's own.                                             │
 * │                                                                        │
 * │  This module owns what a category does not know: which categories are  │
 * │  collections, where each is offered as a door (TagContext), its        │
 * │  shelves (ADR-326), the screen that fills it, and the storefront       │
 * │  strips. It left twizasolidarity at 1.73.0; the tables kept their      │
 * │  names and their data.                                                 │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * The storefront contract is unchanged from the move: `ts_tag_strip`,
 * `ts_families`, `ts_shelf_strip` and `ts_internal_crumbs` reach the theme,
 * which includes views/templates/hook/tag_strip.tpl.
 *
 * NOTHING HERE SENDS ANYTHING, AND NOTHING READS A PRICE: the Marketplace
 * showcase (ADR-329) hands product ids to PrestaShop's own presenter.
 *
 * @license Proprietary
 */

if (!defined('_PS_VERSION_')) {
    exit;
}

require_once __DIR__ . '/config/autoload.php';

use Twiza\Tags\Application\MarketplaceShowcase;
use Twiza\Tags\Application\SeasonService;
use Twiza\Tags\Application\ShelfSyncService;
use Twiza\Tags\Domain\FacetQuery;
use Twiza\Tags\Domain\ShelfMap;
use Twiza\Tags\Infrastructure\CollectionSearchProvider;
use Twiza\Tags\Infrastructure\CollectionTypesRepository;
use Twiza\Tags\Infrastructure\FacetedCollectionSearchProvider;
use Twiza\Tags\Infrastructure\FacetCache;
use Twiza\Tags\Infrastructure\MergedCollections;
use Twiza\Tags\Infrastructure\TagRepository;
use Twiza\Tags\Infrastructure\TopRowRepository;

class TwizaTags extends Module
{
    public const MODULE_VERSION = '1.6.0';

    /** The back-office screen. */
    public const TAB_CLASS = 'AdminTwizaTags';

    /** The screen it replaces in twizasolidarity, whose access rights it inherits. */
    public const LEGACY_TAB_CLASS = 'AdminTsTags';

    /** Where the screen stands: the TWIZA « Setup » menu when there is one, the catalogue otherwise. */
    public const PARENT_TABS = ['AdminTsParentSetup', 'AdminCatalog'];

    /** « Familles commerciales »: the branch the collections live in. */
    public const FAMILIES_ROOT = 202;

    public const HOOKS = [
        'displayHeader',
        'actionAfterUpdateProductFormHandler',
        'actionAdminProductsControllerSaveAfter',
        /* ADR-328 §6: a merged category answers 301 to its collection. */
        'actionDispatcher',
        /* ADR-328 §6: a search narrowed by collection, as Etsy refines one. */
        'productSearchProvider',
        /* the collections a product template may put a product in (twizatemplates, 2026-10-12) */
        'actionTwizaTemplateElements',
    ];

    /** One save at a time: a shelf written during a save fires no second sync. */
    private static $syncing = false;

    public function __construct()
    {
        $this->name = 'twizatags';
        $this->tab = 'front_office_features';
        $this->version = self::MODULE_VERSION;
        $this->author = 'TWIZA';
        $this->need_instance = 0;
        $this->bootstrap = true;

        parent::__construct();

        $this->displayName = $this->trans('TWIZA Tags', [], 'Modules.Twizatags.Admin');
        $this->description = $this->trans(
            'The main tags: collections of products from any category, where each is offered, its shelves, and the strips a customer browses by.',
            [],
            'Modules.Twizatags.Admin'
        );

        $this->ps_versions_compliancy = ['min' => '8.0.0', 'max' => '8.99.99'];
        $this->confirmUninstall = $this->trans(
            'Uninstalling removes the screen and the hooks only. Every collection, product link and placement is kept. Continue?',
            [],
            'Modules.Twizatags.Admin'
        );
    }

    /* ═══════════════════════════ lifecycle ═══════════════════════════ */

    public function install()
    {
        return parent::install()
            && $this->installTables()
            && $this->registerHook(self::HOOKS)
            && $this->searchProviderFirst()
            && $this->installTab();
    }

    /** The tables are business data: an uninstall never drops them. */
    public function uninstall()
    {
        $idTab = (int) Tab::getIdFromClassName(self::TAB_CLASS);

        if ($idTab > 0) {
            (new Tab($idTab))->delete();
        }

        return parent::uninstall();
    }

    /** CREATE TABLE IF NOT EXISTS: on this shop the table exists already, with its data. */
    private function installTables(): bool
    {
        $sql = (string) @file_get_contents(__DIR__ . '/sql/install.sql');
        $sql = str_replace(['PREFIX_', 'ENGINE_TYPE'], [_DB_PREFIX_, _MYSQL_ENGINE_], $sql);

        foreach (preg_split('/;\s*[\r\n]+/', $sql) as $statement) {
            if (trim($statement) === '') {
                continue;
            }

            if (!Db::getInstance()->execute($statement)) {
                $this->_errors[] = 'A tag table could not be created: ' . Db::getInstance()->getMsgError();

                return false;
            }
        }

        return true;
    }

    /**
     * The screen, under « Setup » where the old one stood, named in every
     * language, with the access rights the old screen had.
     */
    private function installTab(): bool
    {
        $idParent = 0;

        foreach (self::PARENT_TABS as $parent) {
            $idParent = (int) Tab::getIdFromClassName($parent);

            if ($idParent > 0) {
                break;
            }
        }

        $idTab = (int) Tab::getIdFromClassName(self::TAB_CLASS);
        $tab = new Tab($idTab > 0 ? $idTab : null);
        $tab->class_name = self::TAB_CLASS;
        $tab->module = $this->name;
        $tab->id_parent = $idParent;
        $tab->active = 1;
        $tab->icon = 'local_offer';
        $tab->name = [];

        $names = ['fr' => 'Tags principaux', 'ar' => 'الأوسمة الرئيسية', 'en' => 'Main tags'];

        foreach (Language::getLanguages(false) as $language) {
            $iso = strtolower((string) $language['iso_code']);
            $tab->name[(int) $language['id_lang']] = $names[$iso] ?? $names['en'];
        }

        $legacy = (int) Tab::getIdFromClassName(self::LEGACY_TAB_CLASS);

        if ($legacy > 0) {
            $tab->position = (int) (new Tab($legacy))->position;
        }

        if (!($idTab > 0 ? $tab->update() : $tab->add())) {
            return false;
        }

        $this->inheritAccess(self::LEGACY_TAB_CLASS, self::TAB_CLASS);

        return true;
    }

    /** Every profile that held a right on the old screen gets the same right on this one. */
    private function inheritAccess(string $fromClass, string $toClass): void
    {
        $db = Db::getInstance();

        foreach (['CREATE', 'READ', 'UPDATE', 'DELETE'] as $right) {
            $from = (int) $db->getValue('SELECT `id_authorization_role` FROM `' . _DB_PREFIX_ . 'authorization_role`
                 WHERE `slug` = \'' . pSQL('ROLE_MOD_TAB_' . strtoupper($fromClass) . '_' . $right) . '\'');
            $to = (int) $db->getValue('SELECT `id_authorization_role` FROM `' . _DB_PREFIX_ . 'authorization_role`
                 WHERE `slug` = \'' . pSQL('ROLE_MOD_TAB_' . strtoupper($toClass) . '_' . $right) . '\'');

            if ($from < 1 || $to < 1) {
                continue;
            }

            $db->execute('INSERT IGNORE INTO `' . _DB_PREFIX_ . 'access` (`id_profile`, `id_authorization_role`)
                SELECT `id_profile`, ' . $to . ' FROM `' . _DB_PREFIX_ . 'access`
                 WHERE `id_authorization_role` = ' . $from);
        }
    }

    /** « Configurer » in the module manager opens the main-tags screen. */
    public function getContent()
    {
        Tools::redirectAdmin($this->context->link->getAdminLink(self::TAB_CLASS));

        return '';
    }

    /* ═══════════════════════════ translation ═══════════════════════════ */

    /** A string an EMPLOYEE reads. */
    public function t(string $id, array $parameters = []): string
    {
        return $this->trans($id, $parameters, 'Modules.Twizatags.Admin');
    }

    /** A string a VISITOR reads. */
    public function tShop(string $id, array $parameters = []): string
    {
        return $this->trans($id, $parameters, 'Modules.Twizatags.Shop');
    }

    /* ═══════════════════════════ a product's save ═══════════════════════════ */

    /**
     * The Symfony product page. FormHandler::handleFormUpdate() fires this
     * AFTER every command of the form — the categories included — so the
     * links read are the ones just saved.
     */
    public function hookActionAfterUpdateProductFormHandler($params)
    {
        $this->syncShelves((int) ($params['id'] ?? 0));
    }

    /** The legacy product page: fired once processSave() has written the categories. */
    public function hookActionAdminProductsControllerSaveAfter($params)
    {
        $product = $params['return'] ?? null;

        if (!is_object($product) && isset($params['controller']) && is_object($params['controller'])) {
            $product = $params['controller']->object ?? null;
        }

        $this->syncShelves(is_object($product) ? (int) ($product->id ?? 0) : 0);
    }

    /**
     * ADR-326 after ADR-328: the saved product's shelves follow its collection
     * links and its Type. NOTHING A SHELF DOES MAY BREAK SAVING A PRODUCT.
     */
    private function syncShelves(int $idProduct): void
    {
        if ($idProduct < 1 || self::$syncing) {
            return;
        }

        self::$syncing = true;

        try {
            $report = (new ShelfSyncService())->sync(true, [], null, [$idProduct]);

            if ((int) $report['written'] > 0) {
                FacetCache::invalidate();
            }
        } catch (\Throwable $e) {
            try {
                PrestaShopLogger::addLog('twizatags: shelves on the save of product ' . $idProduct
                    . ' failed: ' . $e->getMessage(), 3);
            } catch (\Throwable $ignored) {
                /* Not even the log may stop the save. */
            }
        } finally {
            self::$syncing = false;
        }
    }

    /* ═══════════════════════════ storefront ═══════════════════════════ */

    /**
     * ADR-328 §6 — the search page, refined by collection. Only a SEARCH
     * query is taken (a category's stays ps_facetedsearch's); the provider
     * wraps the shop's own search, so the matches and their order are
     * unchanged, and falls back to it on any failure.
     *
     * ADR-340 (owner, 2026-10-13): when ps_facetedsearch has filters for the
     * search page, its provider is the one wrapped, so the page gets its
     * filters; « Le plus pertinent » stays the shop's own ranking. This hook
     * therefore answers BEFORE ps_facetedsearch (position 1, upgrade 1.5.0):
     * the first provider returned is the one used.
     */
    public function hookProductSearchProvider($params)
    {
        $query = $params['query'] ?? null;

        if (!$query instanceof \PrestaShop\PrestaShop\Core\Product\Search\ProductSearchQuery
            || $query->getQueryType() !== 'search' || (string) $query->getSearchString() === '') {
            return null;
        }

        $filters = $this->filtersProvider($query);
        $search = new CollectionSearchProvider(
            new \PrestaShop\PrestaShop\Adapter\Search\SearchProductSearchProvider($this->context->getTranslator()),
            new TagRepository(),
            max(0, (int) Tools::getValue(CollectionSearchProvider::PARAM)),
            $filters
        );

        /* With filters, ps_facetedsearch draws them (the theme's facets.tpl),
           not the core's fallback markup. */
        return $filters instanceof \PrestaShop\PrestaShop\Core\Product\Search\FacetsRendererInterface
            ? new FacetedCollectionSearchProvider($search, $filters)
            : $search;
    }

    /**
     * ps_facetedsearch's provider for this search, or null: the module is off,
     * or no filter set is attached to the search page (it then answers null
     * itself), or it failed.
     */
    private function filtersProvider(\PrestaShop\PrestaShop\Core\Product\Search\ProductSearchQuery $query)
    {
        try {
            if (!Module::isEnabled('ps_facetedsearch')) {
                return null;
            }

            $filters = Module::getInstanceByName('ps_facetedsearch');
            $provider = $filters ? $filters->hookProductSearchProvider(['query' => $query]) : null;

            return $provider instanceof \PrestaShop\PrestaShop\Core\Product\Search\ProductSearchProviderInterface ? $provider : null;
        } catch (\Throwable $e) {
            return null;
        }
    }

    /**
     * This module's search provider answers before ps_facetedsearch's: first
     * on the hook in every shop, the others keep their order behind it.
     */
    public function searchProviderFirst(): bool
    {
        $idHook = (int) Hook::getIdByName('productSearchProvider');

        if ($idHook < 1 || (int) $this->id < 1) {
            return true;
        }

        $db = Db::getInstance();
        $t = _DB_PREFIX_ . 'hook_module';

        return $db->execute('UPDATE `' . $t . '` SET `position` = `position` + 1 WHERE `id_hook` = ' . $idHook
                . ' AND `id_module` <> ' . (int) $this->id)
            && $db->execute('UPDATE `' . $t . '` SET `position` = 1 WHERE `id_hook` = ' . $idHook
                . ' AND `id_module` = ' . (int) $this->id);
    }

    /**
     * ADR-328 §6 — the address of a category merged into a collection
     * (« TWIZA Gift » → « Cadeaux & Coffrets ») is sent on, permanently, in
     * the visitor's language. Fired by the Dispatcher before the controller
     * runs, so the switched-off category never answers 404 first.
     */
    public function hookActionDispatcher($params)
    {
        try {
            if ((int) ($params['controller_type'] ?? 0) !== Dispatcher::FC_FRONT
                || (string) ($params['controller_class'] ?? '') !== 'CategoryController') {
                return;
            }

            $target = MergedCollections::target((int) Tools::getValue('id_category'));

            if ($target > 0) {
                Tools::redirect($this->context->link->getCategoryLink($target, null, (int) $this->context->language->id),
                    __PS_BASE_URI__, null, 'HTTP/1.1 301 Moved Permanently');
            }
        } catch (\Throwable $e) {
            /* Unmapped, the old address answers as a switched-off category does. */
        }
    }

    /**
     * twizatemplates asks which collections a product template may put a
     * product in — through TagCatalogueService, so the family's shelves
     * follow (see Infrastructure\TemplateCollectionProvider).
     */
    public function hookActionTwizaTemplateElements($params)
    {
        if (!interface_exists('Twiza\\Templates\\Extension\\TemplateElementProvider')) {
            return null;
        }

        return new \Twiza\Tags\Infrastructure\TemplateCollectionProvider();
    }
    public function hookDisplayHeader()
    {
        /* ADR-328 §5 — a seasonal collection opens and closes on its days.
           Looked at most once every ten minutes; never allowed to break a page. */
        try {
            (new SeasonService())->applyIfDue(time());
        } catch (\Throwable $e) {
            /* A season a few minutes late is not worth a 500. */
        }

        $this->assignFamilies();
        $this->assignTagStrip();
        $this->assignShowcase();
        $this->assignCollectionBar();
        $this->assignTopRow();

        return '';
    }

    /**
     * ADR-341 (owner, 2026-10-14) — the row of collections between the header
     * and the page, as Etsy's row of links under its own: the collections
     * chosen in « Bande sous l'en-tête », in that order, on the category pages
     * (the Marketplace is one) and the search results. The one being read —
     * or whose shelf is being read — is marked. Empty choice, empty row.
     * Silent on failure: a page without the row is still a page.
     */
    protected function assignTopRow()
    {
        try {
            $controller = (string) Tools::getValue('controller');

            if (!in_array($controller, ['category', 'search'], true)) {
                return;
            }

            $idLang = (int) $this->context->language->id;
            $current = $controller === 'category' ? (int) Tools::getValue('id_category') : 0;
            $parent = $current > 0 ? (new TagRepository())->parentOf($current) : 0;
            $row = [];

            foreach ((new TopRowRepository())->entries($idLang) as $entry) {
                $row[] = [
                    'name' => $entry['name'],
                    'url' => $this->context->link->getCategoryLink($entry['id'], $entry['link_rewrite'], $idLang),
                    'current' => $entry['id'] === $current || $entry['id'] === $parent,
                ];
            }

            $this->context->smarty->assign('ts_top_row', $row);
        } catch (\Throwable $e) {
            /* silence: see the docblock */
        }
    }

    /**
     * The main tags offered on this page, as a row of doors.
     *
     * Home page: the tags placed on the home page, each opening the tag's own
     * category page. A category page: the tags placed THERE, each opening the
     * tag within that category (« هدايا » inside « زرابي بجعد »). A tag holding
     * nothing in a place is not offered there — see TagRepository::stripFor().
     *
     * Silent on failure: a row of links is not worth a 500.
     */
    protected function assignTagStrip()
    {
        try {
            $controller = (string) Tools::getValue('controller');
            $idContext = -1;

            if ($controller === 'index') {
                $idContext = 0;
            } elseif ($controller === 'category') {
                $idContext = (int) Tools::getValue('id_category');
            }

            $this->context->smarty->assign('ts_tag_strip',
                $idContext >= 0 ? $this->tagStripFor($idContext) : []);
        } catch (\Throwable $e) {
            /* silence: see the docblock */
        }
    }

    /**
     * ADR-329 — the Marketplace page opened as Etsy opens its home: only on
     * that page, only on its first page and with no filter chosen; a visitor
     * who filters or pages is shown the listing as before. Silent on failure:
     * the listing below still renders.
     */
    protected function assignShowcase()
    {
        try {
            if (Tools::getValue('controller') !== 'category'
                || (int) Tools::getValue('id_category') !== (int) Configuration::get('PS_HOME_CATEGORY')
                || (int) Tools::getValue('page', 1) > 1 || (string) Tools::getValue('q') !== '') {
                return;
            }

            $this->context->smarty->assign('ts_market',
                (new MarketplaceShowcase())->build((int) $this->context->language->id));
        } catch (\Throwable $e) {
            /* The listing is the page; the showcase is a welcome. */
        }
    }

    /**
     * ADR-330 — the collections as a bar under the header, as Etsy lists its
     * sections under its own: every active collection holding a visible
     * product, in the order of the categories in the back office (so the
     * owner orders the bar by moving them), the one being read — or the one
     * whose shelf is being read — marked. Beside PrestaShop's main menu,
     * never instead of it. Silent on failure: a page without the bar is
     * still a page.
     */
    protected function assignCollectionBar()
    {
        try {
            $idLang = (int) $this->context->language->id;
            $current = Tools::getValue('controller') === 'category' ? (int) Tools::getValue('id_category') : 0;
            $rows = Db::getInstance()->executeS(
                'SELECT c.`id_category`, cl.`name`, cl.`link_rewrite`
                   FROM `' . _DB_PREFIX_ . 'category` c
                   JOIN `' . _DB_PREFIX_ . 'category_lang` cl
                        ON cl.`id_category` = c.`id_category` AND cl.`id_lang` = ' . $idLang . '
                       AND cl.`id_shop` = ' . (int) $this->context->shop->id . '
                  WHERE c.`id_parent` = ' . self::FAMILIES_ROOT . ' AND c.`active` = 1
                    AND EXISTS (SELECT 1 FROM `' . _DB_PREFIX_ . 'category_product` cp
                                  JOIN `' . _DB_PREFIX_ . 'product` p ON p.`id_product` = cp.`id_product`
                                       AND p.`active` = 1 AND p.`visibility` IN (\'both\', \'catalog\')
                                 WHERE cp.`id_category` = c.`id_category`)
                  ORDER BY c.`position` ASC, c.`id_category` ASC');
            $parent = $current > 0 ? (int) Db::getInstance()->getValue('SELECT `id_parent` FROM `' . _DB_PREFIX_ . 'category`
                 WHERE `id_category` = ' . $current) : 0;
            $bar = [];

            foreach (is_array($rows) ? $rows : [] as $row) {
                $id = (int) $row['id_category'];
                $bar[] = [
                    'name' => (string) $row['name'],
                    'url' => $this->context->link->getCategoryLink($id, (string) $row['link_rewrite'], $idLang),
                    'current' => $id === $current || $id === $parent,
                ];
            }

            $this->context->smarty->assign('ts_collection_bar', $bar);
        } catch (\Throwable $e) {
            /* silence: see the docblock */
        }
    }

    public function tagStripFor(int $idContext, int $currentTag = 0): array
    {
        $idLang = (int) $this->context->language->id;
        $link = $this->context->link;
        $out = [];

        foreach ((new TagRepository())->stripFor($idContext, $idLang) as $row) {
            $idTag = (int) $row['id_category_tag'];
            $out[] = [
                'id' => $idTag,
                'name' => (string) $row['name'],
                'products' => (int) $row['products'],
                'current' => $idTag === $currentTag,
                'url' => $idContext === 0
                    ? $link->getCategoryLink($idTag, (string) $row['link_rewrite'], $idLang)
                    : $link->getModuleLink($this->name, 'tag',
                        ['id_tag' => $idTag, 'id_context' => $idContext], null, $idLang),
            ];
        }

        return $out;
    }

    /**
     * The collections, as entry blocks; the shelves of the collection being
     * read; and « Familles commerciales » named as a crumb the theme drops.
     */
    protected function assignFamilies()
    {
        try {
            $idLang = (int) $this->context->language->id;

            $this->context->smarty->assign('ts_families', $this->branchChildren(self::FAMILIES_ROOT, $idLang));
            $this->context->smarty->assign('ts_shelf_strip', $this->shelfStrip($idLang));
            $this->context->smarty->assign('ts_type_circles', $this->typeCircles($idLang));

            /* « Familles commerciales » groups the families for the catalogue;
               it is not a place a visitor goes, and its name means nothing to
               one. The theme's breadcrumb drops any crumb listed here and puts
               « Marketplace » in its stead. Handed over as URLs, so the theme
               compares links and names no category id. */
            $this->context->smarty->assign('ts_internal_crumbs', [
                $this->context->link->getCategoryLink(self::FAMILIES_ROOT, null, $idLang),
            ]);
        } catch (\Throwable $e) {
            /* silence: a list of links is not worth a 500 */
        }
    }

    /**
     * The shelf strip under a family's hero. On a family (child of
     * FAMILIES_ROOT) it lists that family's shelves; on a shelf it lists its
     * SIBLINGS, the one being read marked active. Empty shelves keep a tile.
     */
    protected function shelfStrip(int $idLang): array
    {
        if (Tools::getValue('controller') !== 'category') {
            return [];
        }

        $current = (int) Tools::getValue('id_category');

        if ($current < 1) {
            return [];
        }

        $db = Db::getInstance();

        $parent = (int) $db->getValue(
            'SELECT `id_parent` FROM `' . _DB_PREFIX_ . 'category`
              WHERE `id_category` = ' . $current);

        /* On a family: its own shelves. On a shelf: the family's shelves.
           Anything else: nothing. */
        if ($parent === self::FAMILIES_ROOT) {
            $branch = $current;
            $active = 0;
        } elseif ((int) $db->getValue(
            'SELECT `id_parent` FROM `' . _DB_PREFIX_ . 'category`
              WHERE `id_category` = ' . $parent) === self::FAMILIES_ROOT) {
            $branch = $parent;
            $active = $current;
        } else {
            return [];
        }

        /* LEFT JOIN, so a shelf with nothing on it still has a tile. */
        $rows = $db->executeS(
            'SELECT c.`id_category`, cl.`name`, cl.`link_rewrite`,
                    COUNT(DISTINCT p.`id_product`) AS total
               FROM `' . _DB_PREFIX_ . 'category` c
               JOIN `' . _DB_PREFIX_ . 'category_lang` cl
                    ON cl.`id_category` = c.`id_category` AND cl.`id_lang` = ' . $idLang . '
               LEFT JOIN `' . _DB_PREFIX_ . 'category_product` cp
                    ON cp.`id_category` = c.`id_category`
               LEFT JOIN `' . _DB_PREFIX_ . 'product` p
                    ON p.`id_product` = cp.`id_product` AND p.`active` = 1
              WHERE c.`id_parent` = ' . (int) $branch . ' AND c.`active` = 1
              GROUP BY c.`id_category`, cl.`name`, cl.`link_rewrite`
              ORDER BY total DESC, cl.`name` ASC');

        $out = [];

        foreach ((array) $rows as $row) {
            $out[] = [
                'id' => (int) $row['id_category'],
                'name' => (string) $row['name'],
                /* The icon is keyed on this, not on the translated name: the
                   Arabic site must draw the same pictures as the French one. */
                'slug' => (string) $row['link_rewrite'],
                'count' => (int) $row['total'],
                'active' => (int) $row['id_category'] === $active,
                'url' => $this->context->link->getCategoryLink(
                    (int) $row['id_category'], (string) $row['link_rewrite'], $idLang),
            ];
        }

        return $out;
    }

    /**
     * ADR-328 §6 — « Parcourir par type », as Etsy opens a category: a round
     * photo for each Type the collection holds, its name and count, each
     * opening THIS page filtered by that Type (the « Type » filter's own
     * `q=`), so the left filters and the chips agree. Only on a collection
     * with no shelves: a shelved one already has its strip of icons. Fewer
     * than two Types say nothing worth a row.
     *
     * @return array<int, array<string, mixed>>
     */
    protected function typeCircles(int $idLang): array
    {
        if (Tools::getValue('controller') !== 'category') {
            return [];
        }

        $idCollection = (int) Tools::getValue('id_category');

        if ($idCollection < 1 || ShelfMap::hasShelves($idCollection)
            || (int) Db::getInstance()->getValue('SELECT `id_parent` FROM `' . _DB_PREFIX_ . 'category`
                 WHERE `id_category` = ' . $idCollection) !== self::FAMILIES_ROOT) {
            return [];
        }

        $repository = new CollectionTypesRepository();
        $types = $repository->typesIn($idCollection, $idLang);

        if (count($types) < 2) {
            return [];
        }

        $label = $repository->typeLabel($idLang);
        $query = (string) Tools::getValue('q');
        $base = $this->context->link->getCategoryLink($idCollection, null, $idLang);
        $out = [];

        foreach ($types as $type) {
            $out[] = [
                'name' => $type['name'],
                'count' => $type['products'],
                'image' => $type['id_image'] > 0
                    ? $this->context->link->getImageLink($type['link_rewrite'], (string) $type['id_image'], 'home_default')
                    : '',
                'url' => $base . (strpos($base, '?') === false ? '?' : '&')
                    . 'q=' . urlencode(FacetQuery::serialize([$label => [$type['name']]])),
                'active' => $label !== '' && FacetQuery::selects($query, $label, $type['name']),
            ];
        }

        return $out;
    }

    /** The active children of a branch that hold an active product, most products first. */
    protected function branchChildren(int $idParent, int $idLang): array
    {
        $rows = Db::getInstance()->executeS(
            'SELECT c.`id_category`, cl.`name`, cl.`link_rewrite`,
                    COUNT(DISTINCT cp.`id_product`) AS total
               FROM `' . _DB_PREFIX_ . 'category` c
               JOIN `' . _DB_PREFIX_ . 'category_lang` cl
                    ON cl.`id_category` = c.`id_category` AND cl.`id_lang` = ' . (int) $idLang . '
               JOIN `' . _DB_PREFIX_ . 'category_product` cp ON cp.`id_category` = c.`id_category`
               JOIN `' . _DB_PREFIX_ . 'product` p
                    ON p.`id_product` = cp.`id_product` AND p.`active` = 1
              WHERE c.`id_parent` = ' . (int) $idParent . ' AND c.`active` = 1
              GROUP BY c.`id_category`
              ORDER BY total DESC');

        $out = [];

        foreach ((array) $rows as $row) {
            $out[] = [
                'id' => (int) $row['id_category'],
                'name' => (string) $row['name'],
                'count' => (int) $row['total'],
                'url' => $this->context->link->getCategoryLink(
                    (int) $row['id_category'], (string) $row['link_rewrite'], $idLang),
            ];
        }

        return $out;
    }
}
