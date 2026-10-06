<?php
/**
 * TWIZA Super Tags — tags as an index over the categories.
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  Owner, 2026-10-06 (TWIZA Tags principaux switched off, kept aside):   │
 * │                                                                        │
 * │   · a TAG has a name in every language and belongs to one TYPE; the   │
 * │     type says where its tags are shown (the Marketplace, the bar      │
 * │     under the header, the chips of a tag page);                       │
 * │   · a tag is given to CATEGORIES, never to a product: a product       │
 * │     carries the tags of its DEFAULT category;                         │
 * │   · a category chooses among its PARENT's tags — a top category       │
 * │     among all — and the rule holds at every level;                    │
 * │   · a tag's page lists its products with a filter of this module's    │
 * │     own, and above them, as chips, the tags of the child categories.  │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * Phase 1: the types, the tags, the screen that gives them to categories.
 *
 * NOTHING HERE SENDS ANYTHING, AND NOTHING READS A PRICE.
 *
 * @license Proprietary
 */

if (!defined('_PS_VERSION_')) {
    exit;
}

require_once __DIR__ . '/config/autoload.php';

class TwizaSuperTags extends Module
{
    public const MODULE_VERSION = '1.0.0';

    public const TAB_CLASS = 'AdminTwizaSuperTags';

    public const PARENT_TABS = ['AdminTsParentSetup', 'AdminCatalog'];

    public const TABLES = ['ts_stag_type', 'ts_stag_type_lang', 'ts_stag', 'ts_stag_lang', 'ts_stag_category', 'ts_stag_log'];

    public function __construct()
    {
        $this->name = 'twizasupertags';
        $this->tab = 'front_office_features';
        $this->version = self::MODULE_VERSION;
        $this->author = 'TWIZA';
        $this->need_instance = 0;
        $this->bootstrap = true;

        parent::__construct();

        $this->displayName = $this->trans('TWIZA Super Tags', [], 'Modules.Twizasupertags.Admin');
        $this->description = $this->trans(
            'Tags given to categories, chosen among the parent category\'s, grouped by types that say where they are shown.',
            [],
            'Modules.Twizasupertags.Admin'
        );
        $this->ps_versions_compliancy = ['min' => '8.0.0', 'max' => '8.99.99'];
        $this->confirmUninstall = $this->trans(
            'Uninstalling removes the screen only. Every type, tag and assignment is kept. Continue?',
            [],
            'Modules.Twizasupertags.Admin'
        );
    }

    public function install()
    {
        return parent::install() && $this->installTables() && $this->installTab();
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
                $this->_errors[] = 'A super-tag table could not be created: ' . Db::getInstance()->getMsgError();

                return false;
            }
        }

        return true;
    }

    public function installTab(): bool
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
        $tab->icon = 'sell';
        $tab->name = [];
        $names = ['fr' => 'Super Tags', 'ar' => 'الوسوم الفائقة', 'en' => 'Super Tags'];

        foreach (Language::getLanguages(false) as $language) {
            $iso = strtolower((string) $language['iso_code']);
            $tab->name[(int) $language['id_lang']] = $names[$iso] ?? $names['en'];
        }

        return (bool) ($idTab > 0 ? $tab->update() : $tab->add());
    }

    public function getContent()
    {
        Tools::redirectAdmin($this->context->link->getAdminLink(self::TAB_CLASS));

        return '';
    }

    public function t(string $id, array $parameters = []): string
    {
        return $this->trans($id, $parameters, 'Modules.Twizasupertags.Admin');
    }
}
