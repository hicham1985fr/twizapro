<?php
/**
 * TWIZA Badges — the pills a product, a partner or a category carries.
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  ADR-327. Badges left twizasolidarity to stand on their own.           │
 * │                                                                         │
 * │  This module owns the badge, its names and icon, who may hold it, what │
 * │  it is (a description or a claim), its attestations and their expiry,  │
 * │  and how it is drawn (two pills at most on a card). It knows products  │
 * │  and categories. A partner is another module's: it is resolved through │
 * │  the `actionTwizaBadgesProviders` hook (Extension\HolderProvider).     │
 * │                                                                         │
 * │  The storefront contract is unchanged from the move: a presented       │
 * │  product carries `ts_badges` and `ts_badges_card`, a category page     │
 * │  gets `ts_category_badges`, and every surface includes                 │
 * │  views/templates/hook/badges.tpl.                                      │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * NOTHING HERE SENDS ANYTHING (twiza.pro sends nothing outward).
 *
 * @license Proprietary
 */

if (!defined('_PS_VERSION_')) {
    exit;
}

require_once __DIR__ . '/config/autoload.php';

use Twiza\Badges\Application\BadgeDisplayService;
use Twiza\Badges\Domain\BadgeEntityType;
use Twiza\Badges\Extension\Providers;

class TwizaBadges extends Module
{
    public const MODULE_VERSION = '1.8.0';

    /** The back-office screen. */
    public const TAB_CLASS = 'AdminTwizaBadges';

    /** The screen it replaces in twizasolidarity, whose access rights it inherits. */
    public const LEGACY_TAB_CLASS = 'AdminTsBadges';

    /** Where the screen stands: the TWIZA « Setup » menu when there is one, the catalogue otherwise. */
    public const PARENT_TABS = ['AdminTsParentSetup', 'AdminCatalog'];

    /** The tables. Their names are kept from twizasolidarity: the data did not move (ADR-327). */
    public const TABLES = ['ts_badge', 'ts_badge_lang', 'ts_badge_assignment', 'ts_badge_attestation',
        'ts_badge_field', 'ts_badge_field_lang', 'ts_badge_request', 'ts_badge_request_value'];

    public const HOOKS = [
        'actionPresentProduct',
        'actionPresentProductListing',
        'actionProductSearchProviderRunQueryAfter',
        'displayHeader',
        /* what a product template may give (twizatemplates, 2026-10-12) */
        'actionTwizaTemplateElements',
        /* a deleted product takes its badges with it (2026-10-12) */
        'actionProductDelete',
    ];

    public function __construct()
    {
        $this->name = 'twizabadges';
        $this->tab = 'front_office_features';
        $this->version = self::MODULE_VERSION;
        $this->author = 'TWIZA';
        $this->need_instance = 0;
        $this->bootstrap = true;

        parent::__construct();

        $this->displayName = $this->trans('TWIZA Badges', [], 'Modules.Twizabadges.Admin');
        $this->description = $this->trans(
            'The badges a product, a partner or a category carries: their names, icons, attestations and expiry, and how a customer sees them.',
            [],
            'Modules.Twizabadges.Admin'
        );

        $this->ps_versions_compliancy = ['min' => '8.0.0', 'max' => '8.99.99'];
        $this->confirmUninstall = $this->trans(
            'Uninstalling removes the screen and the hooks only. Every badge, assignment and attestation is kept. Continue?',
            [],
            'Modules.Twizabadges.Admin'
        );
    }

    /* ═══════════════════════════ lifecycle ═══════════════════════════ */

    public function install()
    {
        return parent::install()
            && $this->installTables()
            && $this->installProviderHook()
            && $this->registerHook(self::HOOKS)
            && $this->installTab();
    }

    /**
     * The tables are business data — who said a product was certified, and
     * who stood behind it — so an uninstall never drops them.
     */
    public function uninstall()
    {
        $idTab = (int) Tab::getIdFromClassName(self::TAB_CLASS);

        if ($idTab > 0) {
            (new Tab($idTab))->delete();
        }

        return parent::uninstall();
    }

    /** CREATE TABLE IF NOT EXISTS: on this shop they exist already, with their data. */
    private function installTables(): bool
    {
        $sql = (string) @file_get_contents(__DIR__ . '/sql/install.sql');
        $sql = str_replace(['PREFIX_', 'ENGINE_TYPE'], [_DB_PREFIX_, _MYSQL_ENGINE_], $sql);

        foreach (preg_split('/;\s*[\r\n]+/', $sql) as $statement) {
            if (trim($statement) === '') {
                continue;
            }

            if (!Db::getInstance()->execute($statement)) {
                $this->_errors[] = 'A badge table could not be created: ' . Db::getInstance()->getMsgError();

                return false;
            }
        }

        return true;
    }

    /** The hook other modules answer with a HolderProvider. */
    private function installProviderHook(): bool
    {
        if ((int) Hook::getIdByName(Providers::HOOK) > 0) {
            return true;
        }

        $hook = new Hook();
        $hook->name = Providers::HOOK;
        $hook->title = 'TWIZA Badges: holder providers';
        $hook->description = 'Return a Twiza\\Badges\\Extension\\HolderProvider for the badge holders your module owns.';

        return (bool) $hook->add();
    }

    /**
     * The screen, under « Setup » where the old one stood, named in every
     * language, with the access rights the old screen had: an employee who
     * could verify a claim yesterday still can.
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

        $names = ['fr' => 'Vignettes produits', 'ar' => 'شارات المنتجات', 'en' => 'Product badges'];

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

    /**
     * « Configurer » in the module manager opens the badges screen: every
     * setting of this module lives there, and a second page would only
     * repeat it.
     */
    public function getContent()
    {
        Tools::redirectAdmin($this->context->link->getAdminLink(self::TAB_CLASS));

        return '';
    }

    /* ═══════════════════════════ translation ═══════════════════════════ */

    /** A string an EMPLOYEE reads. */
    public function t(string $id, array $parameters = []): string
    {
        return $this->trans($id, $parameters, 'Modules.Twizabadges.Admin');
    }

    /** A string a VISITOR reads. */
    public function tShop(string $id, array $parameters = []): string
    {
        return $this->trans($id, $parameters, 'Modules.Twizabadges.Shop');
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
     * One query for a whole page of badges, before anything asks for one.
     *
     * `actionPresentProductListing` fires once per product; this fires once
     * with the whole result set BEFORE them, so the cards that follow are
     * answered from memory. An optimisation, never a requirement.
     */
    public function hookActionProductSearchProviderRunQueryAfter($params)
    {
        try {
            $result = $params['result'] ?? null;

            if (!is_object($result) || !method_exists($result, 'getProducts')) {
                return;
            }

            $ids = [];

            foreach ((array) $result->getProducts() as $product) {
                $id = 0;

                if (is_array($product)) {
                    $id = (int) ($product['id_product'] ?? $product['id'] ?? 0);
                } elseif (is_object($product)) {
                    $id = (int) ($product->id_product ?? $product->id ?? 0);
                }

                if ($id > 0) {
                    $ids[$id] = $id;
                }
            }

            if ($ids !== []) {
                (new BadgeDisplayService())->prime(BadgeEntityType::PRODUCT, $ids, (int) $this->context->language->id);
            }
        } catch (\Throwable $e) {
            /* Unprimed, each card asks for itself: slower and identical. */
        }
    }

    public function hookActionPresentProductListing($params)
    {
        $this->addBadgesToPresentedProduct($params);
    }

    public function hookActionPresentProduct($params)
    {
        $this->addBadgesToPresentedProduct($params);
    }

    /**
     * Every published badge on the product page, CARD_MAX on the card. The
     * cut is made here, in PHP, because four surfaces include the same
     * partial — a limit written in one template is a limit three others lack.
     */
    protected function addBadgesToPresentedProduct(&$params)
    {
        if (empty($params['presentedProduct'])) {
            return;
        }

        $idProduct = (int) ($params['presentedProduct']['id_product'] ?? $params['presentedProduct']['id'] ?? 0);

        if ($idProduct < 1) {
            return;
        }

        try {
            $display = new BadgeDisplayService();
            $badges = $display->forEntity(BadgeEntityType::PRODUCT, $idProduct, (int) $this->context->language->id);
        } catch (\Throwable $e) {
            return;
        }

        if ($badges === []) {
            return;
        }

        $params['presentedProduct']['ts_badges'] = $badges;
        $params['presentedProduct']['ts_badges_card'] = $display->forCard($badges);
        /* 2026-10-12 — at most two verified institutional badges, hung on
           the photo as medals; read from the same rows, no query of their own. */
        $params['presentedProduct']['ts_medals'] = $display->medals($badges);
    }

    /**
     * A category's own badges, for its header. They say something about the
     * CATEGORY and stop there: nothing reads them down onto its products.
     */
    /**
     * twizatemplates asks what a product template may give: descriptive
     * product badges, through the assignment service (see
     * Infrastructure\TemplateBadgeProvider). Only called when twizatemplates
     * is installed, which is what loads its interface.
     */
    public function hookActionTwizaTemplateElements($params)
    {
        if (!interface_exists('Twiza\\Templates\\Extension\\TemplateElementProvider')) {
            return null;
        }

        return new \Twiza\Badges\Infrastructure\TemplateBadgeProvider();
    }

    /**
     * PrestaShop fires this once the product is gone from every shop — not
     * when it only leaves one shop of several. Its badges follow it; a
     * verified one stays, as `remove()` decides (see forgetEntity).
     * Never blocks the deletion: a failure here is a row of litter, which
     * the integrity check already lists.
     */
    public function hookActionProductDelete($params)
    {
        try {
            (new \Twiza\Badges\Application\BadgeAssignmentService())
                ->forgetEntity(\Twiza\Badges\Domain\BadgeEntityType::PRODUCT, (int) ($params['id_product'] ?? 0));
        } catch (\Throwable $e) {
            PrestaShopLogger::addLog('twizabadges: badges of deleted product #' . (int) ($params['id_product'] ?? 0)
                . ' not removed: ' . $e->getMessage(), 2, null, 'Product', (int) ($params['id_product'] ?? 0));
        }
    }

    public function hookDisplayHeader()
    {
        try {
            if (!($this->context->controller instanceof CategoryController)) {
                return '';
            }

            $idCategory = (int) Tools::getValue('id_category');

            if ($idCategory < 1) {
                return '';
            }

            $badges = (new BadgeDisplayService())->forEntity(
                BadgeEntityType::CATEGORY, $idCategory, (int) $this->context->language->id);

            if ($badges !== []) {
                $this->context->smarty->assign('ts_category_badges', $badges);
            }
        } catch (\Throwable $e) {
            /* A category page must render. */
        }

        return '';
    }
}
