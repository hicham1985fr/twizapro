<?php
/**
 * TWIZA Templates — product templates.
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  Owner, 2026-10-12: many products share their category, their Type,   │
 * │  their collections, their badges. A template says those once; a new    │
 * │  product made from it only asks what differs — names, price, photos.  │
 * │                                                                        │
 * │  Decided with the owner:                                               │
 * │   · every element of a template is optional;                          │
 * │   · a template is COPIED onto a product when it is made, once; the     │
 * │     product remembers which template, and « Réappliquer » brings a    │
 * │     changed template back onto its products after a preview;          │
 * │   · chosen from a screen of its own AND from PrestaShop's product page;│
 * │   · it can be applied to existing products, with a preview and undo.  │
 * │  Step 1 (this version): the templates themselves.                     │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * It owns its four tables and nothing else. Badges and collections belong
 * to twizabadges and twizatags: they answer the hook
 * `actionTwizaTemplateElements` this module creates (see
 * src/Extension/TemplateElements.php).
 *
 * NOTHING HERE SENDS ANYTHING.
 *
 * @license Proprietary
 */

if (!defined('_PS_VERSION_')) {
    exit;
}

require_once __DIR__ . '/config/autoload.php';

use Twiza\Templates\Extension\TemplateElements;

class TwizaTemplates extends Module
{
    public const MODULE_VERSION = '1.0.0';

    public const TAB_CLASS = 'AdminTwizaTemplates';

    /** Who may manage products may manage templates: the tab copies its rights. */
    public const RIGHTS_FROM = 'AdminProducts';

    public const TABLES = ['ts_product_template', 'ts_product_template_lang', 'ts_product_template_item', 'ts_product_template_product'];

    public function __construct()
    {
        $this->name = 'twizatemplates';
        $this->tab = 'administration';
        $this->version = self::MODULE_VERSION;
        $this->author = 'TWIZA';
        $this->need_instance = 0;
        $this->bootstrap = true;
        $this->ps_versions_compliancy = ['min' => '8.0.0', 'max' => '8.99.99'];

        parent::__construct();

        $this->displayName = $this->trans('TWIZA — Product templates', [], 'Modules.Twizatemplates.Admin');
        $this->description = $this->trans('Templates that set a product\'s categories, features, collections, badges and settings at once.', [], 'Modules.Twizatemplates.Admin');
        $this->confirmUninstall = $this->trans('Uninstalling removes the screen only. Every template is kept. Continue?', [], 'Modules.Twizatemplates.Admin');
    }

    public function isUsingNewTranslationSystem()
    {
        return true;
    }

    public function install()
    {
        return parent::install()
            && $this->installTables()
            && $this->installHook()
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

    public function installTables(): bool
    {
        $sql = (string) @file_get_contents(__DIR__ . '/sql/install.sql');
        $sql = (string) preg_replace('~/\*.*?\*/~s', '', $sql);
        $sql = str_replace(['PREFIX_', 'ENGINE_TYPE'], [_DB_PREFIX_, _MYSQL_ENGINE_], $sql);

        foreach (preg_split('/;\s*[\r\n]+/', $sql) as $statement) {
            $statement = trim($statement);

            if ($statement !== '' && !Db::getInstance()->execute($statement)) {
                return false;
            }
        }

        return true;
    }

    /** The hook other modules answer with what they offer a template. */
    public function installHook(): bool
    {
        if ((int) Hook::getIdByName(TemplateElements::HOOK) > 0) {
            return true;
        }

        $hook = new Hook();
        $hook->name = TemplateElements::HOOK;
        $hook->title = 'TWIZA — what a product template may set';
        $hook->description = 'Answer with a Twiza\\Templates\\Extension\\TemplateElementProvider.';

        return (bool) $hook->add();
    }

    /** « Modèles de produits », under Catalogue, beside « Produits ». */
    public function installTab(): bool
    {
        $idTab = (int) Tab::getIdFromClassName(self::TAB_CLASS);
        $tab = new Tab($idTab > 0 ? $idTab : null);
        $tab->class_name = self::TAB_CLASS;
        $tab->module = $this->name;
        $tab->id_parent = (int) Tab::getIdFromClassName('AdminCatalog');
        $tab->active = 1;
        $tab->icon = 'content_copy';
        $tab->name = [];

        $names = ['fr' => 'Modèles de produits', 'ar' => 'قوالب المنتجات', 'en' => 'Product templates'];

        foreach (Language::getLanguages(false) as $language) {
            $iso = strtolower((string) $language['iso_code']);
            $tab->name[(int) $language['id_lang']] = $names[$iso] ?? $names['en'];
        }

        if (!($idTab > 0 ? $tab->update() : $tab->add())) {
            return false;
        }

        /* Just after « Produits » in the Catalogue menu. */
        $products = (int) Tab::getIdFromClassName(self::RIGHTS_FROM);

        if ($products > 0) {
            $db = Db::getInstance();
            $mine = (int) Tab::getIdFromClassName(self::TAB_CLASS);
            $parent = (int) Tab::getIdFromClassName('AdminCatalog');
            $after = (int) $db->getValue('SELECT `position` FROM `' . _DB_PREFIX_ . 'tab` WHERE `id_tab` = ' . $products);
            $db->execute('UPDATE `' . _DB_PREFIX_ . 'tab` SET `position` = `position` + 1
                WHERE `id_parent` = ' . $parent . ' AND `position` > ' . $after . ' AND `id_tab` <> ' . $mine);
            $db->execute('UPDATE `' . _DB_PREFIX_ . 'tab` SET `position` = ' . ($after + 1) . ' WHERE `id_tab` = ' . $mine);
        }

        $this->inheritAccess(self::RIGHTS_FROM, self::TAB_CLASS);

        return true;
    }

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

    public function getContent()
    {
        Tools::redirectAdmin($this->context->link->getAdminLink(self::TAB_CLASS));

        return '';
    }
}
