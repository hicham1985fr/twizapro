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
 * Phase 2: the field in PrestaShop's category form (CategoryFormExtension).
 * Phase 3: a tag's page (/tag/{id}-{name}) with its chips, and the bar under the header.
 *
 * NOTHING HERE SENDS ANYTHING, AND NOTHING READS A PRICE.
 *
 * @license Proprietary
 */

if (!defined('_PS_VERSION_')) {
    exit;
}

require_once __DIR__ . '/config/autoload.php';

use Twiza\SuperTags\Application\CategoryFormExtension;
use Twiza\SuperTags\Application\TagPages;
use Twiza\SuperTags\Infrastructure\ThemeSupport;

class TwizaSuperTags extends Module
{
    public const MODULE_VERSION = '1.6.0';

    public const TAB_CLASS = 'AdminTwizaSuperTags';

    public const PARENT_TABS = ['AdminTsParentSetup', 'AdminCatalog'];

    public const TABLES = ['ts_stag_type', 'ts_stag_type_lang', 'ts_stag', 'ts_stag_lang', 'ts_stag_category', 'ts_stag_log'];

    public const HOOKS = [
        /* phase 2 — the field in the category form, its save, and a deletion */
        'actionCategoryFormBuilderModifier',
        'actionAfterCreateCategoryFormHandler',
        'actionAfterUpdateCategoryFormHandler',
        'displayBackOfficeCategory',
        'actionCategoryDelete',
        /* phase 3 — a tag's page and the bar under the header */
        'moduleRoutes',
        'displayHeader',
        /* 1.5.0 — on a theme that does not draw them: the bar and the Marketplace row */
        'displayWrapperTop',
        'displayContentWrapperTop',
    ];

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
        return parent::install() && $this->installTables() && $this->registerHook(self::HOOKS) && $this->installTab();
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

    /** A string a VISITOR reads. */
    public function tShop(string $id, array $parameters = []): string
    {
        return $this->trans($id, $parameters, 'Modules.Twizasupertags.Shop');
    }

    /* ═══════════════════════════ phase 3: the storefront ═══════════════════════════ */

    /** A tag's page: /tag/{id}-{name} — the id first, because two languages give two names. */
    public function hookModuleRoutes()
    {
        return [
            'module-twizasupertags-tag' => [
                'controller' => 'tag',
                'rule' => 'tag/{id_stag}-{rewrite}',
                'keywords' => [
                    'id_stag' => ['regexp' => '[0-9]+', 'param' => 'id_stag'],
                    /* PrestaShop's own Dispatcher::REWRITE_PATTERN: an Arabic name is an address too */
                    'rewrite' => ['regexp' => '[_a-zA-Z0-9\x{0600}-\x{06FF}\pL\pS-]*', 'param' => 'rewrite'],
                ],
                'params' => ['fc' => 'module', 'module' => $this->name, 'controller' => 'tag'],
            ],
        ];
    }

    /**
     * The bar under the header, on every page: the tags of a type shown
     * there. The theme includes views/templates/hook/header_bar.tpl with it.
     * NOTHING HERE MAY BREAK A PAGE.
     */
    public function hookDisplayHeader()
    {
        try {
            $current = Tools::getValue('module') === $this->name ? (int) Tools::getValue('id_stag') : 0;
            $this->context->smarty->assign('st_header_bar',
                (new TagPages())->headerBar((int) $this->context->language->id, $current));
        } catch (\Throwable $e) {
            $this->context->smarty->assign('st_header_bar', []);
        }

        /* 1.6.0 (2026-10-13) — the same tags, inside the theme's categories
           menu: per top category of the shop, the ones its products carry */
        try {
            $this->context->smarty->assign('st_menu_tags',
                (new TagPages())->menuByTop((int) $this->context->language->id, (int) Configuration::get('PS_HOME_CATEGORY')));
        } catch (\Throwable $e) {
            $this->context->smarty->assign('st_menu_tags', []);
        }

        /* phase 5 — the Marketplace (the shop's root category): the tags of a
           type placed there, in the row the theme's entry blocks keep for it */
        if (Tools::getValue('controller') === 'category'
            && (int) Tools::getValue('id_category') === (int) Configuration::get('PS_HOME_CATEGORY')) {
            try {
                $this->context->smarty->assign('st_marketplace', (new TagPages())->marketplace((int) $this->context->language->id));
            } catch (\Throwable $e) {
                $this->context->smarty->assign('st_marketplace', []);
            }
        }

        /* 1.5.0 — a theme that does not draw the bar has none of the module's
           styles either: the module brings its own copy, and the facets' toggle */
        try {
            if (!ThemeSupport::aware() && isset($this->context->controller)) {
                $this->context->controller->registerStylesheet('twizasupertags-standalone',
                    'modules/' . $this->name . '/views/css/standalone.4.css', ['media' => 'all', 'priority' => 210]);
                $this->context->controller->registerJavascript('twizasupertags-standalone',
                    'modules/' . $this->name . '/views/js/standalone.6.js', ['position' => 'bottom', 'priority' => 210]);
            }
        } catch (\Throwable $e) {
            /* silence: styles are not worth a page */
        }
    }

    /**
     * 1.5.0 — the bar under the header, on a theme that does not draw it: at
     * the top of the page, PrestaShop's own slot. Where the theme draws it
     * (twiza.pro's header.tpl) this returns nothing — never two bars.
     */
    public function hookDisplayWrapperTop()
    {
        try {
            $bar = $this->context->smarty->getTemplateVars('st_header_bar');

            if (ThemeSupport::aware() || empty($bar)) {
                return '';
            }

            $this->context->smarty->assign('bar', $bar);

            return $this->display(__FILE__, 'views/templates/hook/header_bar.tpl');
        } catch (\Throwable $e) {
            return '';
        }
    }

    /**
     * 1.5.0 — the Marketplace's row of tags, on a theme that does not draw
     * it, at the top of the page's column. Only on the shop's root
     * category, where displayHeader set the list.
     */
    public function hookDisplayContentWrapperTop()
    {
        try {
            $tags = $this->context->smarty->getTemplateVars('st_marketplace');

            if (ThemeSupport::aware() || empty($tags)) {
                return '';
            }

            $this->context->smarty->assign('tags', $tags);

            return $this->display(__FILE__, 'views/templates/hook/marketplace_row.tpl');
        } catch (\Throwable $e) {
            return '';
        }
    }
    /* ═══════════════════════════ phase 2: the category form ═══════════════════════════ */

    /** The field: every tag, grouped by type, the category's own checked. */
    public function hookActionCategoryFormBuilderModifier(array $params)
    {
        try {
            $extension = new CategoryFormExtension();
            $choices = $extension->choices((int) $this->context->language->id);

            if ($choices === []) {
                return;
            }

            $params['form_builder']->add(CategoryFormExtension::FIELD, \Symfony\Component\Form\Extension\Core\Type\ChoiceType::class, [
                'label' => $this->t('Super Tags'),
                'help' => $this->t('Only the tags of the parent category can be chosen; a category directly under the home or a container, among all. Its products carry them through their default category.'),
                'choices' => $choices,
                'multiple' => true,
                'expanded' => true,
                'required' => false,
                'data' => $extension->carried((int) ($params['id'] ?? 0)),
                'attr' => ['class' => 'tw-supertags-field'],
            ]);
        } catch (\Throwable $e) {
            PrestaShopLogger::addLog('twizasupertags: ' . $e->getMessage(), 2, null, null, null, true);
        }
    }

    public function hookActionAfterCreateCategoryFormHandler(array $params)
    {
        $this->saveField($params);
    }

    public function hookActionAfterUpdateCategoryFormHandler(array $params)
    {
        $this->saveField($params);
    }

    /** NOTHING THE TAGS DO MAY BREAK SAVING A CATEGORY. */
    private function saveField(array $params): void
    {
        $id = (int) ($params['id'] ?? 0);
        $data = $params['form_data'] ?? [];

        if ($id < 1 || !is_array($data) || !array_key_exists(CategoryFormExtension::FIELD, $data)) {
            return;
        }

        try {
            $result = (new CategoryFormExtension())->save($id, (array) $data[CategoryFormExtension::FIELD],
                (int) ($this->context->employee->id ?? 0));

            if ($result['refused'] !== []) {
                PrestaShopLogger::addLog('twizasupertags: category ' . $id . ' — tags its parent does not carry, not given: '
                    . implode(', ', $result['refused']), 1, null, 'Category', $id, true);
            }
        } catch (\Throwable $e) {
            PrestaShopLogger::addLog('twizasupertags: ' . $e->getMessage(), 2, null, 'Category', $id, true);
        }
    }

    /**
     * The script that shows, in the field, only what the chosen parent
     * carries — and follows the parent when it changes in the form's tree.
     */
    public function hookDisplayBackOfficeCategory($params)
    {
        try {
            $data = (new CategoryFormExtension())->scriptData();
        } catch (\Throwable $e) {
            return '';
        }

        $this->context->smarty->assign([
            'st_script_data' => json_encode($data),
            'st_script_none' => $this->t('The parent category carries no tag: there is nothing to choose here. Give tags to the parent first.'),
        ]);

        return $this->display(__FILE__, 'views/templates/hook/category_form.tpl');
    }

    /** A category deleted, with its children: their assignments go, logged. */
    public function hookActionCategoryDelete($params)
    {
        try {
            $ids = [];
            $category = $params['category'] ?? null;

            if (is_object($category)) {
                $ids[] = (int) $category->id;
            }

            foreach ($params['deleted_children'] ?? [] as $child) {
                $ids[] = is_object($child) ? (int) $child->id : (int) $child;
            }

            (new CategoryFormExtension())->forget($ids, (int) ($this->context->employee->id ?? 0));
        } catch (\Throwable $e) {
            PrestaShopLogger::addLog('twizasupertags: ' . $e->getMessage(), 2, null, null, null, true);
        }
    }
}
