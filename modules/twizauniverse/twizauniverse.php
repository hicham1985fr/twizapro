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

use Twiza\Universe\Geography\Infrastructure\RegionSeeder;

class TwizaUniverse extends Module
{
    public const MODULE_VERSION = '1.1.0';

    /** The geography screen. */
    public const GEOGRAPHY_TAB_CLASS = 'AdminTwizaGeography';

    /** The screen it replaces in twizasolidarity, whose access rights it inherits. */
    public const LEGACY_GEOGRAPHY_TAB_CLASS = 'AdminTsGeography';

    /** Where the screens stand: the TWIZA « Setup » menu when there is one, the localisation menu otherwise. */
    public const PARENT_TABS = ['AdminTsParentSetup', 'AdminParentLocalization'];

    /** The tables. The eight ts_geo_* are kept from twizasolidarity; the locality ones are new. */
    public const TABLES = ['ts_geo_region', 'ts_geo_region_lang', 'ts_geo_province', 'ts_geo_province_lang',
        'ts_geo_city', 'ts_geo_city_lang', 'ts_geo_alias', 'ts_geo_postcode', 'ts_geo_locality', 'ts_geo_locality_lang',
        'ts_universe', 'ts_universe_lang', 'ts_universe_place', 'ts_universe_category', 'ts_universe_product'];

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
            && $this->installTab();
    }

    /** The geography is business data — partners stand on it — so an uninstall never drops it. */
    public function uninstall()
    {
        $idTab = (int) Tab::getIdFromClassName(self::GEOGRAPHY_TAB_CLASS);

        if ($idTab > 0) {
            (new Tab($idTab))->delete();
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
