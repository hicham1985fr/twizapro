<?php
/**
 * TWIZA Universe — the univers, and the geography they are drawn on.
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  ADR-331. A univers is a geographic scope and the categories it        │
 * │  admits — Tapis de Boujaad, Cuivre de Fès, and first of all « Maroc », │
 * │  which holds everything. This module owns both halves:                 │
 * │                                                                        │
 * │   · THE GEOGRAPHY (step 1, here): region → province → city / commune → │
 * │     locality (douar, village, ksar). The ts_geo_* tables were          │
 * │     twizasolidarity's; they keep their names and data. That module     │
 * │     reads them — partners, sales points, the kiosk, the allocator's   │
 * │     proximity — and writes them only through this one.                │
 * │   · THE UNIVERS (step 2 onwards): entity, page, membership engine.    │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * NOTHING HERE SENDS ANYTHING, AND NOTHING READS A PRICE.
 *
 * @license Proprietary
 */

if (!defined('_PS_VERSION_')) {
    exit;
}

require_once __DIR__ . '/config/autoload.php';

use Twiza\Universe\Extension\Partners;
use Twiza\Universe\Geography\Infrastructure\RegionSeeder;
use Twiza\Universe\Universe\Application\MembershipEngine;
use Twiza\Universe\Universe\Application\UniverseDirectory;
use Twiza\Universe\Universe\Infrastructure\UniverseRepository;

class TwizaUniverse extends Module
{
    public const MODULE_VERSION = '1.9.0';

    /** ADR-331 step 2: the univers' addresses, and the old univers categories sent on. */
    public const HOOKS = ['moduleRoutes', 'actionDispatcher', 'actionTwizaKeywordSources'];

    /** JSON: { "old category id": univers id, or 0 for the univers index }. */
    public const CFG_REDIRECTS = 'TS_UNIVERSE_REDIRECTS';

    /** The geography screen. */
    public const GEOGRAPHY_TAB_CLASS = 'AdminTwizaGeography';

    /** The univers screen (ADR-331 step 2c), beside it, with the same access rights. */
    public const UNIVERSE_TAB_CLASS = 'AdminTwizaUniverse';

    /** The pages of the regions and cities (ADR-331 step 4), beside them. */
    public const PLACE_TAB_CLASS = 'AdminTwizaPlacePage';

    /** The screen it replaces in twizasolidarity, whose access rights it inherits. */
    public const LEGACY_GEOGRAPHY_TAB_CLASS = 'AdminTsGeography';

    /** Where the screens stand: the TWIZA « Setup » menu when there is one, the localisation menu otherwise. */
    public const PARENT_TABS = ['AdminTsParentSetup', 'AdminParentLocalization'];

    /** The tables. The eight ts_geo_* are kept from twizasolidarity; the locality ones are new. */
    public const TABLES = ['ts_geo_region', 'ts_geo_region_lang', 'ts_geo_province', 'ts_geo_province_lang',
        'ts_geo_city', 'ts_geo_city_lang', 'ts_geo_alias', 'ts_geo_postcode', 'ts_geo_locality', 'ts_geo_locality_lang',
        'ts_universe', 'ts_universe_lang', 'ts_universe_place', 'ts_universe_category', 'ts_universe_product',
        'ts_universe_exclusion', 'ts_universe_run', 'ts_universe_run_change', 'ts_universe_feature',
        'ts_place_page', 'ts_place_page_lang', 'ts_place_card', 'ts_place_card_lang'];

    public function __construct()
    {
        $this->name = 'twizauniverse';
        $this->tab = 'front_office_features';
        $this->version = self::MODULE_VERSION;
        $this->author = 'TWIZA';
        $this->need_instance = 0;
        $this->bootstrap = true;

        parent::__construct();

        $this->displayName = $this->trans('TWIZA Universe', [], 'Modules.Twizauniverse.Admin');
        $this->description = $this->trans(
            'The univers of TWIZA and the geography of Morocco they are drawn on: regions, provinces, cities and localities.',
            [],
            'Modules.Twizauniverse.Admin'
        );

        $this->ps_versions_compliancy = ['min' => '8.0.0', 'max' => '8.99.99'];
        $this->confirmUninstall = $this->trans(
            'Uninstalling removes the screens only. The geography and every univers are kept. Continue?',
            [],
            'Modules.Twizauniverse.Admin'
        );
    }

    /* ═══════════════════════════ lifecycle ═══════════════════════════ */

    public function install()
    {
        return parent::install()
            && $this->installTables()
            && $this->seedRegions()
            && $this->installPartnersHook()
            && $this->registerHook(self::HOOKS)
            && $this->installTab()
            && $this->installUniverseTab()
            && $this->installPlaceTab();
    }

    /**
     * The hook a partner module answers with a PartnerProvider (1.8.0): this
     * module asks it what the public supply is and what stands in a place,
     * instead of reading that module's tables.
     */
    public function installPartnersHook(): bool
    {
        if ((int) Hook::getIdByName(Partners::HOOK) > 0) {
            return true;
        }

        $hook = new Hook();
        $hook->name = Partners::HOOK;
        $hook->title = 'TWIZA Universe: partner providers';
        $hook->description = 'Return a Twiza\\Universe\\Extension\\PartnerProvider for the partners your module owns.';

        return (bool) $hook->add();
    }

    /** The geography is business data — partners stand on it — so an uninstall never drops it. */
    public function uninstall()
    {
        foreach ([self::PLACE_TAB_CLASS, self::UNIVERSE_TAB_CLASS, self::GEOGRAPHY_TAB_CLASS] as $class) {
            $idTab = (int) Tab::getIdFromClassName($class);

            if ($idTab > 0) {
                (new Tab($idTab))->delete();
            }
        }

        return parent::uninstall();
    }

    /** CREATE TABLE IF NOT EXISTS: on this shop the eight geography tables exist already, with their data. */
    public function installTables(): bool
    {
        $sql = (string) @file_get_contents(__DIR__ . '/sql/install.sql');
        $sql = (string) preg_replace('~/\*.*?\*/~s', '', $sql);
        $sql = str_replace(['PREFIX_', 'ENGINE_TYPE'], [_DB_PREFIX_, _MYSQL_ENGINE_], $sql);

        foreach (preg_split('/;\s*[\r\n]+/', $sql) as $statement) {
            if (trim($statement) === '') {
                continue;
            }

            if (!Db::getInstance()->execute($statement)) {
                $this->_errors[] = 'A geography table could not be created: ' . Db::getInstance()->getMsgError();

                return false;
            }
        }

        return true;
    }

    /** The 12 Moroccan regions, only those missing; a name an administrator corrected is never overwritten. */
    private function seedRegions(): bool
    {
        $seeder = new RegionSeeder();
        $seeder->seed();

        foreach ($seeder->getErrors() as $error) {
            $this->_errors[] = $error;
        }

        return $seeder->getErrors() === [];
    }

    /** The geography screen, where the old one stood, with the access rights the old one had. */
    private function installTab(): bool
    {
        $idParent = 0;

        foreach (self::PARENT_TABS as $parent) {
            $idParent = (int) Tab::getIdFromClassName($parent);

            if ($idParent > 0) {
                break;
            }
        }

        $idTab = (int) Tab::getIdFromClassName(self::GEOGRAPHY_TAB_CLASS);
        $tab = new Tab($idTab > 0 ? $idTab : null);
        $tab->class_name = self::GEOGRAPHY_TAB_CLASS;
        $tab->module = $this->name;
        $tab->id_parent = $idParent;
        $tab->active = 1;
        $tab->icon = 'public';
        $tab->name = [];

        $names = ['fr' => 'Géographie', 'ar' => 'الجغرافيا', 'en' => 'Geography'];

        foreach (Language::getLanguages(false) as $language) {
            $iso = strtolower((string) $language['iso_code']);
            $tab->name[(int) $language['id_lang']] = $names[$iso] ?? $names['en'];
        }

        $legacy = (int) Tab::getIdFromClassName(self::LEGACY_GEOGRAPHY_TAB_CLASS);

        if ($legacy > 0) {
            $tab->position = (int) (new Tab($legacy))->position;
        }

        if (!($idTab > 0 ? $tab->update() : $tab->add())) {
            return false;
        }

        $this->inheritAccess(self::LEGACY_GEOGRAPHY_TAB_CLASS, self::GEOGRAPHY_TAB_CLASS);

        return true;
    }

    /**
     * The univers screen, right after the geography one, with its rights:
     * whoever may edit the geography may edit the univers drawn on it.
     */
    public function installUniverseTab(): bool
    {
        $idGeography = (int) Tab::getIdFromClassName(self::GEOGRAPHY_TAB_CLASS);
        $idTab = (int) Tab::getIdFromClassName(self::UNIVERSE_TAB_CLASS);
        $tab = new Tab($idTab > 0 ? $idTab : null);
        $tab->class_name = self::UNIVERSE_TAB_CLASS;
        $tab->module = $this->name;
        $tab->id_parent = $idGeography > 0 ? (int) (new Tab($idGeography))->id_parent : 0;
        $tab->active = 1;
        $tab->icon = 'travel_explore';
        $tab->name = [];

        $names = ['fr' => 'Univers', 'ar' => 'العوالم', 'en' => 'Univers'];

        foreach (Language::getLanguages(false) as $language) {
            $iso = strtolower((string) $language['iso_code']);
            $tab->name[(int) $language['id_lang']] = $names[$iso] ?? $names['en'];
        }

        if (!($idTab > 0 ? $tab->update() : $tab->add())) {
            return false;
        }

        if ($idTab < 1 && $idGeography > 0) {
            $tab->updatePosition(false, (int) (new Tab($idGeography))->position + 1);
        }

        $this->inheritAccess(self::GEOGRAPHY_TAB_CLASS, self::UNIVERSE_TAB_CLASS);

        return true;
    }

    /** The pages of the places, right after the univers screen, with the geography's rights. */
    public function installPlaceTab(): bool
    {
        $idAfter = (int) Tab::getIdFromClassName(self::UNIVERSE_TAB_CLASS);
        $idTab = (int) Tab::getIdFromClassName(self::PLACE_TAB_CLASS);
        $tab = new Tab($idTab > 0 ? $idTab : null);
        $tab->class_name = self::PLACE_TAB_CLASS;
        $tab->module = $this->name;
        $tab->id_parent = $idAfter > 0 ? (int) (new Tab($idAfter))->id_parent : 0;
        $tab->active = 1;
        $tab->icon = 'place';
        $tab->name = [];

        $names = ['fr' => 'Pages des lieux', 'ar' => 'صفحات الأماكن', 'en' => 'Pages of the places'];

        foreach (Language::getLanguages(false) as $language) {
            $iso = strtolower((string) $language['iso_code']);
            $tab->name[(int) $language['id_lang']] = $names[$iso] ?? $names['en'];
        }

        if (!($idTab > 0 ? $tab->update() : $tab->add())) {
            return false;
        }

        if ($idTab < 1 && $idAfter > 0) {
            $tab->updatePosition(false, (int) (new Tab($idAfter))->position + 1);
        }

        $this->inheritAccess(self::GEOGRAPHY_TAB_CLASS, self::PLACE_TAB_CLASS);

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

    /** « Configurer » in the module manager opens the geography screen. */
    public function getContent()
    {
        Tools::redirectAdmin($this->context->link->getAdminLink(self::GEOGRAPHY_TAB_CLASS));

        return '';
    }

    /** A module asset, stamped with its own modification time. */
    public function assetUri(string $relative): string
    {
        $uri = $this->getPathUri() . ltrim($relative, '/');
        $stamp = @filemtime(_PS_MODULE_DIR_ . $this->name . '/' . ltrim($relative, '/'));

        return $stamp === false ? $uri : $uri . '?v=' . $stamp;
    }

    /* ═══════════════════════════ storefront ═══════════════════════════ */

    /**
     * /univers and /univers/{rewrite} — the index and one univers, in every
     * language (the language prefix is PrestaShop's).
     */
    public function hookModuleRoutes()
    {
        return [
            'module-twizauniverse-universes' => [
                'controller' => 'universes',
                'rule' => 'univers',
                'keywords' => [],
                'params' => ['fc' => 'module', 'module' => $this->name, 'controller' => 'universes'],
            ],
            'module-twizauniverse-universe' => [
                'controller' => 'universe',
                'rule' => 'univers/{rewrite}',
                'keywords' => ['rewrite' => ['regexp' => '[_a-zA-Z0-9-]+', 'param' => 'rewrite']],
                'params' => ['fc' => 'module', 'module' => $this->name, 'controller' => 'universe'],
            ],
            /* ADR-331 step 4 — a region's and a city's page. The id, because
               Morocco has more than one city of a name; the name, for people. */
            'module-twizauniverse-region' => [
                'controller' => 'region',
                'rule' => 'region/{id_place}-{rewrite}',
                'keywords' => ['id_place' => ['regexp' => '[0-9]+', 'param' => 'id_place'],
                    'rewrite' => ['regexp' => '[_a-zA-Z0-9-]*', 'param' => 'rewrite']],
                'params' => ['fc' => 'module', 'module' => $this->name, 'controller' => 'region'],
            ],
            'module-twizauniverse-city' => [
                'controller' => 'city',
                'rule' => 'ville/{id_place}-{rewrite}',
                'keywords' => ['id_place' => ['regexp' => '[0-9]+', 'param' => 'id_place'],
                    'rewrite' => ['regexp' => '[_a-zA-Z0-9-]*', 'param' => 'rewrite']],
                'params' => ['fc' => 'module', 'module' => $this->name, 'controller' => 'city'],
            ],
        ];
    }

    /**
     * The categories that were univers (« Nos Univers » and its children)
     * answer 301 to the univers that replaced them, in the visitor's
     * language; « Nos Univers » itself to the index. Fired before the
     * controller runs, so the switched-off category never answers 404.
     */
    /**
     * twizakeywords asks which univers exist and which products each holds,
     * so the words written on a univers reach its products (CPS §7). Nothing
     * is returned when twizakeywords is not there to define the interface.
     */
    public function hookActionTwizaKeywordSources($params)
    {
        if (!interface_exists('\\Twiza\\Keywords\\Extension\\KeywordSourceProvider')) {
            return [];
        }

        return [new \Twiza\Universe\Universe\Infrastructure\UniverseKeywordProvider()];
    }

    public function hookActionDispatcher($params)
    {
        /* ADR-331 step 3 — the membership rule, when its automatic runs are on:
           at most once an hour, on whichever request comes (no cron on this
           host). A late run is not worth a broken page. */
        try {
            (new MembershipEngine())->runIfDue(time());
        } catch (\Throwable $e) {
            PrestaShopLogger::addLog('twizauniverse: the automatic membership run failed: ' . $e->getMessage(), 2, null, 'TsUniverse', 0, true);
        }

        try {
            if ((int) ($params['controller_type'] ?? 0) !== Dispatcher::FC_FRONT
                || (string) ($params['controller_class'] ?? '') !== 'CategoryController') {
                return;
            }

            $map = json_decode((string) Configuration::get(self::CFG_REDIRECTS), true);
            $idCategory = (int) Tools::getValue('id_category');

            if (!is_array($map) || !array_key_exists((string) $idCategory, $map)) {
                return;
            }

            $idLang = (int) $this->context->language->id;
            $directory = new UniverseDirectory();
            $idUniverse = (int) $map[(string) $idCategory];
            $target = $directory->indexLink($idLang);

            if ($idUniverse > 0) {
                $row = (new UniverseRepository())->get($idUniverse, $idLang);

                if ($row !== null && (int) $row['active'] === 1) {
                    $target = $directory->link($idUniverse, (string) $row['link_rewrite'], (int) $row['is_root'] === 1, $idLang);
                }
            }

            Tools::redirect($target, __PS_BASE_URI__, null, 'HTTP/1.1 301 Moved Permanently');
        } catch (\Throwable $e) {
            /* Unmapped, the old address answers as a switched-off category does. */
        }
    }

    /* ═══════════════════════════ translation ═══════════════════════════ */

    /** A string an EMPLOYEE reads. */
    public function t(string $id, array $parameters = []): string
    {
        return $this->trans($id, $parameters, 'Modules.Twizauniverse.Admin');
    }

    /** A string a VISITOR reads. */
    public function tShop(string $id, array $parameters = []): string
    {
        return $this->trans($id, $parameters, 'Modules.Twizauniverse.Shop');
    }
}
