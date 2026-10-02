<?php
/**
 * TWIZA Solidarity — Back Office tab installation.
 *
 * P1 installed one parent tab. P2 added Cooperatives and Geography; P3 adds
 * Sales points. Each child carries independent PrestaShop employee permissions.
 *
 * Idempotency: a tab with the same class_name is adopted, never duplicated, so a
 * reinstall preserves the permission rows attached to it.
 *
 * @license Proprietary
 */

namespace Twiza\Solidarity\Infrastructure\Installation;

if (!defined('_PS_VERSION_')) {
    exit;
}

class TabInstaller
{
    /** Stable technical class names. Renaming one would orphan employee permissions. */
    public const PARENT_TAB_CLASS = 'AdminTwizaSolidarity';
    public const COOPERATIVES_TAB_CLASS = 'AdminTsCooperatives';
    public const GEOGRAPHY_TAB_CLASS = 'AdminTsGeography';
    public const SALES_POINTS_TAB_CLASS = 'AdminTsSalesPoints';
    public const OFFERS_TAB_CLASS = 'AdminTsCooperativeOffers';
    public const LEDGER_TAB_CLASS = 'AdminTsStockLedger';
    public const RECEIVING_TAB_CLASS = 'AdminTsReceiving';
    public const FULFILLMENTS_TAB_CLASS = 'AdminTsFulfillments';
    public const REPLENISHMENT_TAB_CLASS = 'AdminTsReplenishment';
    public const SETTLEMENTS_TAB_CLASS = 'AdminTsSettlements';
    public const RETURNS_TAB_CLASS = 'AdminTsReturns';

    /* SSP-1. The only back-office surface the phase adds: an employee grants
       and revokes cooperative memberships here, and nowhere else. */
    public const COOPERATIVE_USERS_TAB_CLASS = 'AdminTsCooperativeUsers';

    /* P17-B.1. Read-only. It shows how each of this store's order states is
       being read, and which readings the owner has still to settle — the one
       decision this phase deliberately does not take on anybody's behalf. */
    public const ORDER_OUTCOMES_TAB_CLASS = 'AdminTsOrderOutcomes';

    /* P18. The counter. It is a WRITE surface — the only tab in this module
       an employee uses to move stock in real time rather than to record
       something that already happened — so it carries its own permission row
       and is granted separately from the rest. */
    public const POS_TAB_CLASS = 'AdminTsPos';

    /** POS-CASH-4. Beside the counter, because it is what the counter
        produces — and separate from it, because one is read standing up
        with a customer waiting and the other sitting down. */
    public const TILL_TAB_CLASS = 'AdminTsTill';

    /** POS-TERMINAL T1. The screen a cashier stands at — full width, no
        chrome. `AdminTsPos` stays the back-office view of a counter; this
        IS the counter. */
    public const TERMINAL_TAB_CLASS = 'AdminTsTerminal';

    /** BADGE-1. What TWIZA says about a product, a cooperative or a
        category, and who stood behind the claims. It sits in الإعداد
        because the catalogue is written once and read often, not edited
        daily — and its four permission rows do real work here:
        `add` assigns a badge, `edit` verifies what it claims. */
    public const BADGES_TAB_CLASS = 'AdminTsBadges';

    /* CPS §16-2 — « gestion back-office des tags avec visible_front /
       searchable / inheritable / language ».

       It sits in الإعداد for the same reason the badge catalogue does: the
       vocabulary is decided rarely and read constantly. And it is a screen for
       DECISIONS, not an inventory — the only flag it writes is `inheritable`,
       because the other three are answered without a column (see
       `TaxonomyWordPolicy::flags()`). */
    public const TAXONOMY_TAB_CLASS = 'AdminTsTaxonomy';

    /* The main tags (أوسمة, CPS §5 Super Tags): which exist, where each one is
       offered as a door, and which products carry it. In الإعداد beside the
       badges and the keywords — the three ways the catalogue is described. */
    public const TAGS_TAB_CLASS = 'AdminTsTags';

    /* ADR-292 — commission agreements and the entitlements they generate,
       recorded only. In الشركاء beside the settlements they ride on. */
    public const COMMISSIONS_TAB_CLASS = 'AdminTsCommissions';

    /* ADR-300 — the conversations partners open from their space (messages
       and reported problems), answered here. In الشركاء, first: it is the
       screen that waits on TWIZA. */
    public const MESSAGES_TAB_CLASS = 'AdminTsPartnerMessages';

    /* ADR-301 — the partner's proposed legal and bank details and its
       declarations, checked here; and the documents TWIZA gives partners. */
    public const PROFILES_TAB_CLASS = 'AdminTsPartnerProfiles';
    public const DOCUMENTS_TAB_CLASS = 'AdminTsPartnerDocuments';

    /* ADR-305 — the producer files référenceurs send, read and decided here. */
    public const REFERRALS_TAB_CLASS = 'AdminTsReferrals';

    /* ADR-307 — shelf counts and restock requests from the showroom partners. */
    public const POINT_REPORTS_TAB_CLASS = 'AdminTsPointReports';

    /* ADR-310 — a product put out to producers, and their answers. */
    public const SUPPLY_CALLS_TAB_CLASS = 'AdminTsSupplyCalls';

    /* ADR-312 — advances asked by artisans and production units. */
    public const ADVANCES_TAB_CLASS = 'AdminTsAdvances';

    /* ADR-314 — production units' workshops and floor prices. */
    public const PRODUCTION_UNITS_TAB_CLASS = 'AdminTsProductionUnits';

    /* ADR-315 — revendeurs' selling links and the orders they brought. */
    public const SELLER_LINKS_TAB_CLASS = 'AdminTsSellerLinks';

    /* ── THREE GROUPS, AND NO CONTROLLER BEHIND ANY OF THEM ──
       `AdminParentOrders`, `AdminParentCustomer` and the rest of the
       core's groups have no file on disk either: a group tab is a row
       that holds children, and PrestaShop's menu renders three levels
       — the group gets a collapse arrow and its children sit under it.

       Sixteen tabs listed flat in the order they happened to be built
       is what « I feel lost » looks like. Nobody uses sixteen: a
       cashier opens one, a showroom manager five, the owner six. */
    public const SHOWROOM_GROUP_CLASS = 'AdminTsParentShowroom';
    public const PARTNERS_GROUP_CLASS = 'AdminTsParentPartners';
    public const SETUP_GROUP_CLASS = 'AdminTsParentSetup';

    /** @var string */
    private $moduleName;

    /** @var string[] */
    private $errors = [];

    public function __construct(string $moduleName)
    {
        $this->moduleName = $moduleName;
    }

    /** @return string[] */
    public function getErrors(): array
    {
        return $this->errors;
    }

    /**
     * Every tab this module owns, in creation order (parent first).
     *
     * ── THIS ORDER GOVERNS CREATION, NOT DISPLAY ──
     * A parent must exist before a child names it, which is what the
     * order is for. Inside a group PrestaShop orders by `position`, and
     * it assigns those by ARRIVAL: a tab moved into a group lands at the
     * end of it regardless of where it sits here. Found on 2026-09-24,
     * by declaring receiving first in الإعداد and watching it render
     * last. The list below is kept in the order the menu actually
     * shows, so reading it is not misleading — but it is a mirror, not
     * a cause.
     *
     * @return array<int, array{class:string, parent:string|null, icon:string}>
     */
    public static function tabs(): array
    {
        return [
            ['class' => self::PARENT_TAB_CLASS, 'parent' => null, 'icon' => 'store'],

            /* ── THE GROUPS, CREATED BEFORE ANYTHING POINTS AT THEM ── */
            ['class' => self::SHOWROOM_GROUP_CLASS, 'parent' => self::PARENT_TAB_CLASS, 'icon' => 'storefront'],
            ['class' => self::PARTNERS_GROUP_CLASS, 'parent' => self::PARENT_TAB_CLASS, 'icon' => 'groups'],
            ['class' => self::SETUP_GROUP_CLASS, 'parent' => self::PARENT_TAB_CLASS, 'icon' => 'tune'],

            /* ── المعرض · what happens in a building with goods in it ──
               In the order a day runs: sell, count the drawer, look at the
               shelf, take delivery, serve what was ordered, take something
               back. */
            ['class' => self::TERMINAL_TAB_CLASS, 'parent' => self::SHOWROOM_GROUP_CLASS, 'icon' => 'storefront'],
            ['class' => self::POS_TAB_CLASS, 'parent' => self::SHOWROOM_GROUP_CLASS, 'icon' => 'point_of_sale'],
            ['class' => self::TILL_TAB_CLASS, 'parent' => self::SHOWROOM_GROUP_CLASS, 'icon' => 'savings'],
            ['class' => self::LEDGER_TAB_CLASS, 'parent' => self::SHOWROOM_GROUP_CLASS, 'icon' => 'inventory'],
            ['class' => self::FULFILLMENTS_TAB_CLASS, 'parent' => self::SHOWROOM_GROUP_CLASS, 'icon' => 'assignment_turned_in'],
            ['class' => self::RETURNS_TAB_CLASS, 'parent' => self::SHOWROOM_GROUP_CLASS, 'icon' => 'assignment_return'],
            ['class' => self::ORDER_OUTCOMES_TAB_CLASS, 'parent' => self::SHOWROOM_GROUP_CLASS, 'icon' => 'fact_check'],

            /* ── التعاونيات · the people who supply, and what they are owed ── */
            ['class' => self::COOPERATIVES_TAB_CLASS, 'parent' => self::PARTNERS_GROUP_CLASS, 'icon' => 'groups'],
            ['class' => self::OFFERS_TAB_CLASS, 'parent' => self::PARTNERS_GROUP_CLASS, 'icon' => 'local_offer'],
            ['class' => self::COOPERATIVE_USERS_TAB_CLASS, 'parent' => self::PARTNERS_GROUP_CLASS, 'icon' => 'badge'],
            ['class' => self::SETTLEMENTS_TAB_CLASS, 'parent' => self::PARTNERS_GROUP_CLASS, 'icon' => 'account_balance_wallet'],

            ['class' => self::COMMISSIONS_TAB_CLASS, 'parent' => self::PARTNERS_GROUP_CLASS, 'icon' => 'percent'],
            ['class' => self::MESSAGES_TAB_CLASS, 'parent' => self::PARTNERS_GROUP_CLASS, 'icon' => 'forum'],
            ['class' => self::PROFILES_TAB_CLASS, 'parent' => self::PARTNERS_GROUP_CLASS, 'icon' => 'fact_check'],
            ['class' => self::DOCUMENTS_TAB_CLASS, 'parent' => self::PARTNERS_GROUP_CLASS, 'icon' => 'folder'],
            ['class' => self::REFERRALS_TAB_CLASS, 'parent' => self::PARTNERS_GROUP_CLASS, 'icon' => 'person_add'],
            ['class' => self::POINT_REPORTS_TAB_CLASS, 'parent' => self::PARTNERS_GROUP_CLASS, 'icon' => 'inventory'],
            ['class' => self::SUPPLY_CALLS_TAB_CLASS, 'parent' => self::PARTNERS_GROUP_CLASS, 'icon' => 'campaign'],
            ['class' => self::ADVANCES_TAB_CLASS, 'parent' => self::PARTNERS_GROUP_CLASS, 'icon' => 'payments'],
            ['class' => self::PRODUCTION_UNITS_TAB_CLASS, 'parent' => self::PARTNERS_GROUP_CLASS, 'icon' => 'factory'],
            ['class' => self::SELLER_LINKS_TAB_CLASS, 'parent' => self::PARTNERS_GROUP_CLASS, 'icon' => 'link'],
            ['class' => self::REPLENISHMENT_TAB_CLASS, 'parent' => self::PARTNERS_GROUP_CLASS, 'icon' => 'autorenew'],

            /* ── الإعداد · set once, read rarely ── */
            ['class' => self::SALES_POINTS_TAB_CLASS, 'parent' => self::SETUP_GROUP_CLASS, 'icon' => 'store'],
            ['class' => self::GEOGRAPHY_TAB_CLASS, 'parent' => self::SETUP_GROUP_CLASS, 'icon' => 'public'],
            ['class' => self::RECEIVING_TAB_CLASS, 'parent' => self::SETUP_GROUP_CLASS, 'icon' => 'local_shipping'],
            ['class' => self::BADGES_TAB_CLASS, 'parent' => self::SETUP_GROUP_CLASS, 'icon' => 'sell'],
            ['class' => self::TAXONOMY_TAB_CLASS, 'parent' => self::SETUP_GROUP_CLASS, 'icon' => 'label'],
            ['class' => self::TAGS_TAB_CLASS, 'parent' => self::SETUP_GROUP_CLASS, 'icon' => 'local_offer'],
        ];
    }

    /** @return string[] */
    public static function tabClasses(): array
    {
        return array_map(
            static function (array $tab) {
                return $tab['class'];
            },
            self::tabs()
        );
    }

    /**
     * Localised labels per tab class. Arabic and French are the store's active
     * languages; English is inactive here but supplied as a safe fallback.
     *
     * @return array<string, array<string, string>> class => iso => label
     */
    public static function labelsByTab(): array
    {
        return [
            self::PARENT_TAB_CLASS => [
                'fr' => 'TWIZA Solidarité',
                'ar' => 'تويزا للتضامن',
                'en' => 'TWIZA Solidarity',
            ],
            /* ── THE THREE GROUPS ──
               Named for what a person is DOING, not for the tables
               underneath. « المعرض » is where goods and customers are;
               « التعاونيات » is the supply relationship; « الإعداد » is
               what you set once and rarely open again. */
            self::SHOWROOM_GROUP_CLASS => [
                'fr' => 'Le showroom',
                'ar' => 'المعرض',
                'en' => 'The showroom',
            ],
            self::PARTNERS_GROUP_CLASS => [
                'fr' => 'Les partenaires',
                'ar' => 'الشركاء',
                'en' => 'The partners',
            ],
            self::SETUP_GROUP_CLASS => [
                'fr' => 'Configuration',
                'ar' => 'الإعداد',
                'en' => 'Setup',
            ],

            self::COOPERATIVES_TAB_CLASS => [
                'fr' => 'Partenaires',
                'ar' => 'الشركاء',
                'en' => 'Partners',
            ],
            self::GEOGRAPHY_TAB_CLASS => [
                'fr' => 'Géographie',
                'ar' => 'الجغرافيا',
                'en' => 'Geography',
            ],
            self::SALES_POINTS_TAB_CLASS => [
                'fr' => 'Points de vente',
                'ar' => 'مرافق تويزا',
                'en' => 'Sales points',
            ],
            self::OFFERS_TAB_CLASS => [
                'fr' => 'Offres partenaires',
                'ar' => 'عروض الشركاء',
                'en' => 'Partner offers',
            ],
            self::LEDGER_TAB_CLASS => [
                'fr' => 'Registre des stocks',
                'ar' => 'سجل المخزون',
                'en' => 'Stock ledger',
            ],
            self::RECEIVING_TAB_CLASS => [
                'fr' => 'Réceptions',
                'ar' => 'الاستلامات',
                'en' => 'Receiving',
            ],
            /* « Vignettes » rather than « Badges »: a badge in French is
               what a person wears, and the coopérative accounts tab already
               carries that icon. These are labels on a shelf.
               « شارات » rather than « أوسمة » (owner, 2026-09-27): a وسم is
               a TAG — the commercial families a visitor browses and filters
               by — and these pills are not that. */
            self::BADGES_TAB_CLASS => [
                'fr' => 'Vignettes produits',
                'ar' => 'شارات المنتجات',
                'en' => 'Product badges',
            ],
            /* « Mots-clés » rather than « Tags »: the screen is about the
               vocabulary the search inherits, and a « tag » in this shop is
               invisible to customers — no template renders one. */
            self::TAXONOMY_TAB_CLASS => [
                'fr' => 'Mots-clés et héritage',
                'ar' => 'الكلماتُ المفتاحيّة والتوارث',
                'en' => 'Keywords and inheritance',
            ],
            self::PROFILES_TAB_CLASS => [
                'fr' => 'Profils à vérifier',
                'ar' => 'ملفات الشركاء للمراجعة',
                'en' => 'Profiles to check',
            ],
            self::DOCUMENTS_TAB_CLASS => [
                'fr' => 'Documents des partenaires',
                'ar' => 'وثائق الشركاء',
                'en' => 'Partner documents',
            ],
            self::SUPPLY_CALLS_TAB_CLASS => [
                'fr' => 'Produits proposés aux producteurs',
                'ar' => 'طرح المنتجات على المنتِجين',
                'en' => 'Products put out to producers',
            ],
            self::ADVANCES_TAB_CLASS => [
                'fr' => 'Acomptes des producteurs',
                'ar' => 'عرابين المنتِجين',
                'en' => 'Producer advances',
            ],
            self::PRODUCTION_UNITS_TAB_CLASS => [
                'fr' => 'Ateliers et prix planchers des unités',
                'ar' => 'ورش وحدات الإنتاج وأسعارها الدنيا',
                'en' => 'Production units: workshops and floor prices',
            ],
            self::SELLER_LINKS_TAB_CLASS => [
                'fr' => 'Liens de vente des revendeurs collecteurs',
                'ar' => 'روابط بيع الباعة الجامعين',
                'en' => 'Resellers\' selling links',
            ],
            self::POINT_REPORTS_TAB_CLASS => [
                'fr' => 'Comptages et réassorts des points',
                'ar' => 'جرد المرافق وطلبات تزويدها',
                'en' => 'Point counts and restock requests',
            ],
            self::REFERRALS_TAB_CLASS => [
                'fr' => 'Dossiers des référenceurs',
                'ar' => 'ملفات المُحيلين',
                'en' => 'Referrers\' files',
            ],
            self::MESSAGES_TAB_CLASS => [
                'fr' => 'Messages des partenaires',
                'ar' => 'مراسلات الشركاء',
                'en' => 'Partner messages',
            ],
            self::COMMISSIONS_TAB_CLASS => [
                'fr' => 'Commissions',
                'ar' => 'العمولات',
                'en' => 'Commissions',
            ],
            self::TAGS_TAB_CLASS => [
                'fr' => 'Tags principaux',
                'ar' => 'الأوسمة الرئيسية',
                'en' => 'Main tags',
            ],
            self::FULFILLMENTS_TAB_CLASS => [
                'fr' => 'Exécutions de commande',
                'ar' => 'تنفيذ الطلبات',
                'en' => 'Fulfillments',
            ],
            self::REPLENISHMENT_TAB_CLASS => [
                'fr' => 'Réapprovisionnement',
                'ar' => 'إعادة التموين',
                'en' => 'Replenishment',
            ],
            self::SETTLEMENTS_TAB_CLASS => [
                'fr' => 'Règlements partenaires',
                'ar' => 'تسويات الشركاء',
                'en' => 'Partner settlements',
            ],
            self::RETURNS_TAB_CLASS => [
                'fr' => 'Annulations et retours',
                'ar' => 'الإلغاءات والمرتجعات',
                'en' => 'Cancellations and returns',
            ],
            self::COOPERATIVE_USERS_TAB_CLASS => [
                'fr' => 'Comptes partenaires',
                'ar' => 'حسابات الشركاء',
                'en' => 'Partner accounts',
            ],
            self::ORDER_OUTCOMES_TAB_CLASS => [
                'fr' => 'Résultats de commande',
                'ar' => 'نتائج الطلبات',
                'en' => 'Order outcomes',
            ],
            self::POS_TAB_CLASS => [
                'fr' => 'Comptoir',
                'ar' => 'البيع على المنضدة',
                'en' => 'Counter',
            ],
            self::TILL_TAB_CLASS => [
                'fr' => 'Caisse',
                'ar' => 'الصندوق',
                'en' => 'Till',
            ],
            self::TERMINAL_TAB_CLASS => [
                'fr' => 'Terminal de vente',
                'ar' => 'طرفية البيع',
                'en' => 'Terminal',
            ],
        ];
    }

    /**
     * Labels for the parent tab.
     *
     * @return array<string, string>
     */
    public static function labels(): array
    {
        return self::labelsByTab()[self::PARENT_TAB_CLASS];
    }

    public function tabExists(): bool
    {
        return (int) \Tab::getIdFromClassName(self::PARENT_TAB_CLASS) > 0;
    }

    /**
     * Create every tab, or adopt those that already exist.
     *
     * Order matters: the parent must exist before a child can reference it.
     */
    public function install(InstallJournal $journal): bool
    {
        foreach (self::tabs() as $definition) {
            if (!$this->installOne($definition, $journal)) {
                return false;
            }
        }

        return true;
    }

    /**
     * @param array{class:string, parent:string|null, icon:string} $definition
     */
    private function installOne(array $definition, InstallJournal $journal): bool
    {
        $class = $definition['class'];
        $existingId = (int) \Tab::getIdFromClassName($class);

        $idParent = 0;
        if ($definition['parent'] !== null) {
            $idParent = (int) \Tab::getIdFromClassName($definition['parent']);

            if ($idParent <= 0) {
                $this->errors[] = sprintf(
                    'Parent tab "%s" is missing, so "%s" cannot be created.',
                    $definition['parent'],
                    $class
                );

                return false;
            }
        }

        if ($existingId > 0) {
            /* Retained from a previous installation — re-point it at this module
               and make it visible again, but do NOT recreate it. */
            $journal->recordAdopted(InstallJournal::KIND_TAB, $class);

            try {
                $tab = new \Tab($existingId);
                $tab->module = $this->moduleName;
                $tab->id_parent = $idParent;
                $tab->active = 1;
                $tab->update();
            } catch (\Throwable $e) {
                $this->errors[] = sprintf(
                    'Existing tab "%s" could not be re-activated: %s',
                    $class,
                    $e->getMessage()
                );

                return false;
            }

            return true;
        }

        try {
            $tab = new \Tab();
            $tab->class_name = $class;
            $tab->module = $this->moduleName;
            $tab->id_parent = $idParent;
            $tab->active = 1;
            $tab->icon = $definition['icon'];
            $tab->name = $this->buildNamePerLanguage($class);

            if (!$tab->add()) {
                $this->errors[] = sprintf('Tab "%s" could not be created.', $class);

                return false;
            }
        } catch (\Throwable $e) {
            $this->errors[] = sprintf('Tab "%s" creation threw: %s', $class, $e->getMessage());

            return false;
        }

        $journal->recordCreated(InstallJournal::KIND_TAB, $class, ['id_tab' => (int) $tab->id]);

        return true;
    }

    /**
     * Remove every tab this module owns, children before the parent.
     *
     * Removing a tab destroys no business data — it is a pure navigation entry —
     * so this is safe at uninstall time.
     */
    public function remove(): bool
    {
        $ok = true;

        foreach (array_reverse(self::tabClasses()) as $class) {
            if (!$this->removeOne($class)) {
                $ok = false;
            }
        }

        return $ok;
    }

    /**
     * Give EXISTING tabs the names `labelsByTab()` holds today.
     *
     * `installOne()` adopts a tab that already exists and deliberately leaves
     * its name alone, so a label changed in this file never reaches a shop
     * that installed the old one. A migration that renames something calls
     * this with the classes it renames — named, never « all »: a tab this
     * migration has no opinion about keeps the name it has.
     *
     * @param string[] $classes
     *
     * @return string[] the classes whose name actually changed
     */
    public function renameToCurrentLabels(array $classes): array
    {
        $changed = [];

        foreach ($classes as $class) {
            if (!in_array($class, self::tabClasses(), true)) {
                $this->errors[] = sprintf('Refused to rename unmanaged tab "%s".', $class);

                continue;
            }

            $id = (int) \Tab::getIdFromClassName($class);

            if ($id <= 0) {
                continue;
            }

            $tab = new \Tab($id);
            $wanted = $this->buildNamePerLanguage($class);

            if ((array) $tab->name == $wanted) {
                continue;
            }

            $tab->name = $wanted;

            if ($tab->update()) {
                $changed[] = $class;
            } else {
                $this->errors[] = sprintf('Tab "%s" could not be renamed.', $class);
            }
        }

        return $changed;
    }

    /**
     * Remove a single owned tab. Guarded against removing a tab this module does
     * not own — no wildcard deletion.
     */
    public function removeOne(string $class): bool
    {
        if (!in_array($class, self::tabClasses(), true)) {
            $this->errors[] = sprintf('Refused to remove unmanaged tab "%s".', $class);

            return false;
        }

        $id = (int) \Tab::getIdFromClassName($class);

        if ($id <= 0) {
            return true; // already absent — idempotent
        }

        try {
            $tab = new \Tab($id);

            if (!\Validate::isLoadedObject($tab)) {
                return true;
            }

            return (bool) $tab->delete();
        } catch (\Throwable $e) {
            $this->errors[] = sprintf('Tab "%s" could not be removed: %s', $class, $e->getMessage());

            return false;
        }
    }

    /**
     * Number of tab rows carrying a given class name. Anything other than 0 or 1
     * means a duplication bug, which the lifecycle test asserts against.
     */
    public function countTabRows(?string $class = null): int
    {
        $class = $class ?: self::PARENT_TAB_CLASS;

        return (int) \Db::getInstance()->getValue(
            'SELECT COUNT(*) FROM `' . _DB_PREFIX_ . 'tab`'
            . ' WHERE `class_name` = \'' . pSQL($class) . '\''
        );
    }

    /**
     * Row counts for every owned tab.
     *
     * @return array<string, int>
     */
    public function countAllTabRows(): array
    {
        $counts = [];

        foreach (self::tabClasses() as $class) {
            $counts[$class] = $this->countTabRows($class);
        }

        return $counts;
    }

    /**
     * Tab names keyed by id_lang, for every installed language.
     *
     * @return array<int, string>
     */
    private function buildNamePerLanguage(string $class): array
    {
        $labels = self::labelsByTab()[$class] ?? self::labelsByTab()[self::PARENT_TAB_CLASS];
        $names = [];

        foreach (\Language::getLanguages(false) as $language) {
            $iso = strtolower((string) $language['iso_code']);
            $names[(int) $language['id_lang']] = $labels[$iso] ?? $labels['en'];
        }

        if ($names === []) {
            $names[(int) \Configuration::get('PS_LANG_DEFAULT')] = $labels['en'];
        }

        return $names;
    }
}
