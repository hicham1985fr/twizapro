<?php
/**
 * TWIZA Keywords — the invisible search words a product inherits.
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  CPS §7. A customer types « Hanbal », « Boujaad », « tapis berbère »;  │
 * │  the product page says none of it. The words come from where the      │
 * │  product STANDS — its categories (the business tree, the collections), │
 * │  its Type and other values, a term in its name, its univers — and a    │
 * │  person writes each list once, on a screen, instead of on every       │
 * │  product:                                                             │
 * │                                                                        │
 * │    effective words = union of every source − doublons                  │
 * │                    − words declared not inheritable − R8 exclusions    │
 * │                                                                        │
 * │  They reach PrestaShop's search as ps_tag rows (weight                 │
 * │  PS_SEARCH_WEIGHT_TAG), which no template renders: what can be FOUND   │
 * │  changes, never what is shown.                                         │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * It takes over from twizasolidarity the screen « Mots-clés et héritage »,
 * its two tables (names and rows kept) and the engine that ran by hand
 * (bin/taxonomy/inherit.php, kept in bin/legacy as history).
 *
 * NOTHING HERE SENDS ANYTHING, AND NOTHING READS A PRICE.
 *
 * @license Proprietary
 */

if (!defined('_PS_VERSION_')) {
    exit;
}

require_once __DIR__ . '/config/autoload.php';

use Twiza\Keywords\Application\KeywordEngine;
use Twiza\Keywords\Domain\SourceType;
use Twiza\Keywords\Extension\KeywordSources;
use Twiza\Keywords\Infrastructure\VocabularySeeder;

class TwizaKeywords extends Module
{
    public const MODULE_VERSION = '1.2.0';

    public const TAB_CLASS = 'AdminTwizaKeywords';

    /** The screen it replaces in twizasolidarity, whose access rights it inherits. */
    public const LEGACY_TAB_CLASS = 'AdminTsTaxonomy';

    public const PARENT_TABS = ['AdminTsParentSetup', 'AdminCatalog'];

    public const TABLES = ['ts_taxonomy_word', 'ts_taxonomy_exclusion', 'ts_keyword_source', 'ts_keyword_term', 'ts_keyword_managed'];

    public const HOOKS = [
        /* a product saved — AFTER the form wrote its categories and features:
           its words follow, when the engine is switched on */
        'actionAfterUpdateProductFormHandler',
        'actionAdminProductsControllerSaveAfter',
        /* the background pass, in the back office only */
        'actionDispatcher',
        /* « Tags hérités », read-only, on the product page (CPS §13) */
        'displayAdminProductsExtra',
    ];

    /** One product at a time: a write inside the engine fires no second pass. */
    private static $running = false;

    public function __construct()
    {
        $this->name = 'twizakeywords';
        $this->tab = 'search_filter';
        $this->version = self::MODULE_VERSION;
        $this->author = 'TWIZA';
        $this->need_instance = 0;
        $this->bootstrap = true;

        parent::__construct();

        $this->displayName = $this->trans('TWIZA Keywords', [], 'Modules.Twizakeywords.Admin');
        $this->description = $this->trans(
            'The invisible search words a product inherits from its categories, its features, its name and its univers, written once per source.',
            [],
            'Modules.Twizakeywords.Admin'
        );
        $this->ps_versions_compliancy = ['min' => '8.0.0', 'max' => '8.99.99'];
        $this->confirmUninstall = $this->trans(
            'Uninstalling removes the screen and the hooks only. Every source, word, decision and tag is kept. Continue?',
            [],
            'Modules.Twizakeywords.Admin'
        );
    }

    /* ═══════════════════════════ lifecycle ═══════════════════════════ */

    public function install()
    {
        return parent::install()
            && $this->installTables()
            && $this->installConfiguration()
            && $this->installSourcesHook()
            && $this->registerHook(self::HOOKS)
            && $this->installTab()
            && $this->seed();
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
                $this->_errors[] = 'A keyword table could not be created: ' . Db::getInstance()->getMsgError();

                return false;
            }
        }

        return true;
    }

    /** OFF when installed: the first pass is the owner's to look at, then to switch on. */
    private function installConfiguration(): bool
    {
        if (Configuration::get(KeywordEngine::CFG_AUTO) === false) {
            Configuration::updateValue(KeywordEngine::CFG_AUTO, '0');
        }

        if (Configuration::get(KeywordEngine::CFG_CATEGORY_SCOPE) === false) {
            Configuration::updateValue(KeywordEngine::CFG_CATEGORY_SCOPE, SourceType::SCOPE_SUBTREE);
        }

        return true;
    }

    /** The hook another module answers with a KeywordSourceProvider. */
    public function installSourcesHook(): bool
    {
        if ((int) Hook::getIdByName(KeywordSources::HOOK) > 0) {
            return true;
        }

        $hook = new Hook();
        $hook->name = KeywordSources::HOOK;
        $hook->title = 'TWIZA Keywords: source providers';
        $hook->description = 'Return a Twiza\\Keywords\\Extension\\KeywordSourceProvider for the kinds of source your module owns.';

        return (bool) $hook->add();
    }

    /** Once, from the vocabulary inherit.php read. A table that holds a row is never re-seeded. */
    public function seed(): bool
    {
        (new VocabularySeeder())->seed(__DIR__ . '/data/seed-vocabulary.php', __DIR__ . '/bin/legacy/managed-words.json');

        return true;
    }

    /** The screen, where the old one stood, with the old one's access rights. */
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
        $tab->icon = 'label';
        $tab->name = [];

        $names = ['fr' => 'Mots-clés et héritage', 'ar' => 'الكلماتُ المفتاحيّة والتوارث', 'en' => 'Keywords and inheritance'];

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

    public function getContent()
    {
        Tools::redirectAdmin($this->context->link->getAdminLink(self::TAB_CLASS));

        return '';
    }

    /* ═══════════════════════════ translation ═══════════════════════════ */

    public function t(string $id, array $parameters = []): string
    {
        return $this->trans($id, $parameters, 'Modules.Twizakeywords.Admin');
    }

    /* ═══════════════════════════ hooks ═══════════════════════════ */

    /** The product page (v2): fired once the whole form is saved. */
    public function hookActionAfterUpdateProductFormHandler($params)
    {
        $this->followProduct((int) ($params['id'] ?? 0));
    }

    /** The legacy product page: fired once processSave() has written the categories. */
    public function hookActionAdminProductsControllerSaveAfter($params)
    {
        $product = $params['return'] ?? null;

        if (!is_object($product) && isset($params['controller']) && is_object($params['controller'])) {
            $product = $params['controller']->object ?? null;
        }

        $this->followProduct(is_object($product) ? (int) ($product->id ?? 0) : 0);
    }

    /** A product saved: its words follow — only when switched on, never breaking the save. */
    private function followProduct(int $idProduct): void
    {
        if (self::$running || $idProduct < 1 || !KeywordEngine::isAutomatic()) {
            return;
        }

        self::$running = true;

        try {
            (new KeywordEngine())->applyProduct($idProduct);
        } catch (\Throwable $e) {
            PrestaShopLogger::addLog('twizakeywords: ' . $e->getMessage(), 2, null, 'Product', $idProduct, true);
        } finally {
            self::$running = false;
        }
    }

    /** The background pass: back office only, so no visitor ever waits for it. */
    public function hookActionDispatcher($params)
    {
        if (!defined('_PS_ADMIN_DIR_') || self::$running) {
            return;
        }

        self::$running = true;

        try {
            (new KeywordEngine())->runIfDue(time());
        } catch (\Throwable $e) {
            PrestaShopLogger::addLog('twizakeywords: ' . $e->getMessage(), 2, null, null, null, true);
        } finally {
            self::$running = false;
        }
    }

    /**
     * « Tags hérités » (CPS §13): the words this product should carry, each
     * with its source, READ-ONLY — so nobody types again a word that already
     * comes from the Type or the category.
     */
    public function hookDisplayAdminProductsExtra($params)
    {
        $idProduct = (int) ($params['id_product'] ?? Tools::getValue('id_product'));

        if ($idProduct < 1) {
            return '';
        }

        try {
            $explained = (new KeywordEngine())->explain($idProduct);
            $labels = $explained === null ? [] : (new \Twiza\Keywords\Infrastructure\SourceLabels())
                ->forKeys($this->sourceKeysOf($explained), (int) $this->context->language->id);
        } catch (\Throwable $e) {
            $explained = null;
            $labels = [];
        }

        $this->context->smarty->assign([
            'tk_explained' => $explained,
            'tk_labels' => $labels,
            'tk_auto' => KeywordEngine::isAutomatic(),
            'tk_screen' => $this->context->link->getAdminLink(self::TAB_CLASS) . '&tk_product=' . $idProduct,
        ]);

        return $this->display(__FILE__, 'views/templates/hook/product_keywords.tpl');
    }

    /** @return string[] */
    private function sourceKeysOf(array $explained): array
    {
        $keys = [];

        foreach ($explained['expected'] as $entry) {
            foreach ($entry['sources'] as $key) {
                $keys[$key] = true;
            }
        }

        return array_keys($keys);
    }
}
