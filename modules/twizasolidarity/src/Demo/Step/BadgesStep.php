<?php
/**
 * TWIZA-DEMO-2026 · step 11 — what TWIZA says about its own catalogue.
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  DESCRIPTIONS EVERYWHERE, CLAIMS ALMOST NOWHERE.                       │
 * │                                                                        │
 * │  Every badge this step puts on a category or a product is DESCRIPTIVE. │
 * │  A seeder that attached « certified » to eleven categories would be    │
 * │  fabricating verifications at scale, and a demo that fabricates the    │
 * │  one thing the feature exists to control teaches the opposite of the   │
 * │  feature. The claims stay where a person put them by hand: two         │
 * │  cooperatives, one verified and one deliberately left waiting.         │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * ONE CATEGORY IS LEFT BARE ON PURPOSE. « أخرى / Autres » carries nothing,
 * so the empty state is visible on a real page rather than only imaginable.
 * A demo where everything is decorated cannot show what undecorated looks
 * like, and that is the state most of a real catalogue will be in.
 *
 * SIX BADGES FOR ELEVEN CATEGORIES AND A SPREAD OF PRODUCTS. Reused rather
 * than multiplied: « لا تنشئ عشرات الأوسمة الافتراضية » is the brief's
 * instruction and also the right shape — a vocabulary is small by nature,
 * and a badge that names one shelf is a badge nobody will ever reuse.
 *
 * PRODUCTS ARE SAMPLED, NOT SWEPT. `فن المغرب` holds 896 of them; badging
 * all of them would be this seeder deciding something about a catalogue it
 * has not read. Six per category, oldest first so the selection is stable
 * across runs and a second run finds its own work rather than doing more.
 *
 * Everything it writes goes through the real services, so every refusal in
 * `BadgeAssignmentService` applies to the seeder exactly as it applies to
 * the screen.
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Solidarity\Demo\Step;

use Twiza\Solidarity\Application\Badge\BadgeAssignmentService;
use Twiza\Solidarity\Application\Badge\BadgeCatalogueService;
use Twiza\Solidarity\Demo\DemoSeedGuard;
use Twiza\Solidarity\Demo\DemoStep;
use Twiza\Solidarity\Domain\Badge\BadgeEntityType;
use Twiza\Solidarity\Domain\Badge\BadgeIcon;
use Twiza\Solidarity\Domain\Badge\BadgeScope;
use Twiza\Solidarity\Domain\Badge\BadgeSemantics;
use Twiza\Solidarity\Domain\Badge\BadgeTone;
use Twiza\Solidarity\Infrastructure\Persistence\BadgeRepository;

final class BadgesStep implements DemoStep
{
    private const EMPLOYEE = 1;

    /** The marker every assignment carries, so all of this is findable. */
    private const NOTE = 'TWIZA-DEMO-2026';

    /**
     * How many products of one category are sampled.
     *
     * Twenty-four covers the two small craft categories entirely and the
     * first page of `فن المغرب`, which holds 887 — so a visitor who opens
     * any category meets badges rather than a rumour of them. Sweeping all
     * 887 would be this seeder deciding something about a catalogue it has
     * not read.
     */
    private const PRODUCTS_PER_CATEGORY = 24;

    /** Of those, how many carry the scarcity badge. See `productTargets()`. */
    private const LIMITED_PER_CATEGORY = 2;

    private const AR = 3;
    private const FR = 2;

    /** @var BadgeCatalogueService */
    private $catalogue;

    /** @var BadgeAssignmentService */
    private $assignments;

    /** @var BadgeRepository */
    private $repository;

    /** @var \Db */
    private $db;

    public function __construct()
    {
        $this->catalogue = new BadgeCatalogueService();
        $this->assignments = new BadgeAssignmentService();
        $this->repository = new BadgeRepository();
        $this->db = \Db::getInstance();
    }

    public function key(): string
    {
        return 'badges';
    }

    public function title(): string
    {
        return 'A badge vocabulary, every category covered but one, and a sample of products';
    }

    /**
     * The catalogue this step keeps.
     *
     * `DEMO-SEASONAL`, `DEMO-HANDMADE`, `DEMO-LIMITED`, `DEMO-COOP-VERIFIED`
     * and `DEMO-COOP-WOMEN` were created by hand while the feature was being
     * built; they are declared here so a fresh database gets the same set and
     * an existing one is left exactly as it is.
     *
     * @return array<int, array<string, mixed>>
     */
    public static function definitions(): array
    {
        return [
            [
                'code' => 'DEMO-HANDMADE',
                'scope' => ['product', 'category'],
                'semantics' => BadgeSemantics::DESCRIPTIVE,
                'tone' => BadgeTone::CRAFT,
                'icon' => BadgeIcon::HAND,
                'ar' => ['صناعة يدوية', 'شُغل اليد لدى حرفي شريك'],
                'fr' => ['Fait main', 'Façonné à la main par un artisan partenaire'],
            ],
            [
                'code' => 'DEMO-LIMITED',
                'scope' => ['product'],
                'semantics' => BadgeSemantics::DESCRIPTIVE,
                'tone' => BadgeTone::SEASONAL,
                'icon' => BadgeIcon::BOX,
                'ar' => ['كمية محدودة', 'قطع معدودة لا تُعاد'],
                'fr' => ['Série limitée', 'Quelques pièces, non renouvelées'],
            ],
            [
                'code' => 'DEMO-PROD-COOP',
                'scope' => ['product'],
                'semantics' => BadgeSemantics::DESCRIPTIVE,
                'tone' => BadgeTone::NEUTRAL,
                'icon' => BadgeIcon::GROUP,
                'ar' => ['من شريك تويزا', 'يعرضه شريكٌ لتويزا بعرضٍ معتمد'],
                'fr' => ['D’un partenaire TWIZA', 'Proposé par un partenaire TWIZA, sur une offre approuvée'],
            ],
            [
                'code' => 'DEMO-SEASONAL',
                'scope' => ['category'],
                'semantics' => BadgeSemantics::DESCRIPTIVE,
                'tone' => BadgeTone::SEASONAL,
                'icon' => BadgeIcon::LEAF,
                'ar' => ['منتجات موسمية', 'تتغيّر بتغيّر الموسم'],
                'fr' => ['Produits de saison', 'Varient avec la saison'],
            ],
            [
                'code' => 'DEMO-CAT-CRAFT',
                'scope' => ['category'],
                'semantics' => BadgeSemantics::DESCRIPTIVE,
                'tone' => BadgeTone::CRAFT,
                'icon' => BadgeIcon::HAND,
                'ar' => ['حرفة تقليدية', 'مهاراتٌ تُورَّث جيلًا بعد جيل'],
                'fr' => ['Artisanat traditionnel', 'Des savoir-faire transmis de génération en génération'],
            ],
            [
                'code' => 'DEMO-CAT-TERROIR',
                'scope' => ['category'],
                'semantics' => BadgeSemantics::DESCRIPTIVE,
                'tone' => BadgeTone::NEUTRAL,
                'icon' => BadgeIcon::LEAF,
                'ar' => ['منتجات مجالية', 'من مجالٍ بعينه ومن ناسه'],
                'fr' => ['Produits du terroir', 'D’un territoire précis et de ses habitants'],
            ],
            [
                'code' => 'DEMO-CAT-GIFT',
                'scope' => ['category'],
                'semantics' => BadgeSemantics::DESCRIPTIVE,
                'tone' => BadgeTone::NEUTRAL,
                'icon' => BadgeIcon::BOX,
                'ar' => ['أفكار هدايا', 'يصلح للإهداء'],
                'fr' => ['Idées cadeaux', 'À offrir'],
            ],
            [
                'code' => 'DEMO-COOP-VERIFIED',
                'scope' => ['cooperative'],
                'semantics' => BadgeSemantics::CLAIM,
                'tone' => BadgeTone::VERIFIED,
                'icon' => BadgeIcon::CHECK,
                'ar' => ['شريك موثَّق', 'تحقّقت تويزا من وثائق تسجيله'],
                'fr' => ['Partenaire vérifié', 'TWIZA a vérifié ses documents d’enregistrement'],
            ],
            [
                'code' => 'DEMO-COOP-SUPPLIER',
                'scope' => ['cooperative'],
                'semantics' => BadgeSemantics::DESCRIPTIVE,
                'tone' => BadgeTone::NEUTRAL,
                'icon' => BadgeIcon::BOX,
                'ar' => ['تزوّد تويزا اليوم', 'لها عرضٌ معتمدٌ ونشِط في الكتالوج'],
                'fr' => ['Fournit TWIZA aujourd’hui', 'Une offre approuvée et active au catalogue'],
            ],
            [
                'code' => 'DEMO-COOP-WOMEN',
                'scope' => ['cooperative'],
                'semantics' => BadgeSemantics::DESCRIPTIVE,
                'tone' => BadgeTone::CRAFT,
                'icon' => BadgeIcon::GROUP,
                'ar' => ['تديره نساء', 'تديره وتعمل فيه نساء'],
                'fr' => ['Porté par des femmes', 'Dirigé et animé par des femmes'],
            ],
        ];
    }

    /**
     * Which badge belongs on which category, by the category's French name.
     *
     * BY NAME AND NOT BY ID. The ids differ between this shop and any other,
     * and a seeder keyed on them puts « المجوهرات » on whatever happens to be
     * category 191 elsewhere. A name that matches nothing is skipped and
     * SAID, which is a better failure than a badge on the wrong shelf.
     *
     * « Autres » is absent on purpose: a demo where everything is decorated
     * cannot show what undecorated looks like.
     *
     * @return array<string, array<int, string>>
     */
    public static function categoryPlan(): array
    {
        return [
            'Univers du Cuivre' => ['DEMO-CAT-CRAFT'],
            'Univers du Tapis' => ['DEMO-CAT-CRAFT', 'DEMO-CAT-GIFT'],
            'Univers du Maroc' => ['DEMO-CAT-CRAFT'],
            'Cuisine' => ['DEMO-CAT-GIFT'],
            'Poterie & Céramique' => ['DEMO-CAT-CRAFT'],
            'Textile' => ['DEMO-CAT-CRAFT'],
            'Vannerie' => ['DEMO-CAT-CRAFT', 'DEMO-SEASONAL'],
            'Cuir' => ['DEMO-CAT-CRAFT'],
            'Bijoux' => ['DEMO-CAT-GIFT'],
            'Terroir' => ['DEMO-CAT-TERROIR', 'DEMO-SEASONAL'],
        ];
    }

    /** @return array<string, mixed> */
    public function existing(): array
    {
        $badges = [];

        foreach (self::definitions() as $definition) {
            $row = $this->repository->byCode((string) $definition['code']);

            if ($row !== null) {
                $badges[(string) $definition['code']] = (int) $row['id_ts_badge'];
            }
        }

        return [
            'badges' => $badges,
            'missing_badges' => count(self::definitions()) - count($badges),
            'category_assignments' => $this->assignedCount(BadgeEntityType::CATEGORY),
            'product_assignments' => $this->assignedCount(BadgeEntityType::PRODUCT),
            'cooperative_assignments' => $this->assignedCount(BadgeEntityType::COOPERATIVE),
        ];
    }

    /** @return array<int, string> */
    public function plan(): array
    {
        $state = $this->existing();
        $plan = [];

        foreach (self::definitions() as $definition) {
            if (!isset($state['badges'][(string) $definition['code']])) {
                $plan[] = 'create the badge ' . (string) $definition['code']
                    . ' (' . (string) $definition['semantics'] . ')';
            }
        }

        foreach ($this->categoryTargets() as $target) {
            foreach ($target['codes'] as $code) {
                if (!$this->alreadyOn($code, BadgeEntityType::CATEGORY, $target['id'])) {
                    $plan[] = 'put ' . $code . ' on the category ' . $target['name'];
                }
            }
        }

        foreach ($this->productTargets() as $target) {
            if (!$this->alreadyOn($target['code'], BadgeEntityType::PRODUCT, $target['id'])) {
                $plan[] = 'put ' . $target['code'] . ' on the product ' . $target['id'];
            }
        }

        foreach ($this->cooperativeTargets() as $target) {
            if (!$this->alreadyOn($target['code'], BadgeEntityType::COOPERATIVE, $target['id'])) {
                $plan[] = 'put ' . $target['code'] . ' on the cooperative ' . $target['id'];
            }
        }

        return $plan;
    }

    /** @return array{written: array<int, string>, refused: array<int, string>} */
    public function apply(): array
    {
        DemoSeedGuard::forbid();

        $written = [];
        $refused = [];

        /* ── the vocabulary ── */
        foreach (self::definitions() as $definition) {
            $code = (string) $definition['code'];

            if ($this->repository->byCode($code) !== null) {
                continue;
            }

            $result = $this->catalogue->create([
                'code' => $code,
                'entity_scope' => BadgeScope::of((array) $definition['scope']),
                'semantics' => (string) $definition['semantics'],
                'display_tone' => (string) $definition['tone'],
                'display_icon' => (string) $definition['icon'],
                'active' => true,
                'translations' => [
                    self::AR => ['name' => $definition['ar'][0], 'short_description' => $definition['ar'][1]],
                    self::FR => ['name' => $definition['fr'][0], 'short_description' => $definition['fr'][1]],
                ],
            ], self::EMPLOYEE);

            if (empty($result['ok'])) {
                $refused[] = $code . ': ' . (string) $result['message'];

                continue;
            }

            $written[] = 'badge ' . $code . ' created';
        }

        /* ── the shelves ── */
        foreach ($this->categoryTargets() as $target) {
            foreach ($target['codes'] as $code) {
                $written = array_merge($written, $this->put(
                    $code, BadgeEntityType::CATEGORY, $target['id'],
                    'category ' . $target['name'], $refused));
            }
        }

        /* ── a sample of what is on them ── */
        foreach ($this->productTargets() as $target) {
            $written = array_merge($written, $this->put(
                $target['code'], BadgeEntityType::PRODUCT, $target['id'],
                'product ' . $target['id'], $refused));
        }

        /* ── and the people who supply them ── */
        foreach ($this->cooperativeTargets() as $target) {
            $written = array_merge($written, $this->put(
                $target['code'], BadgeEntityType::COOPERATIVE, $target['id'],
                'cooperative ' . $target['id'], $refused));
        }

        return ['written' => $written, 'refused' => $refused];
    }

    /* ═════════════════════════════ internals ═════════════════════════════ */

    /**
     * @param array<int, string> $refused
     *
     * @return array<int, string>
     */
    private function put(string $code, string $entityType, int $entityId, string $what, array &$refused): array
    {
        if ($this->alreadyOn($code, $entityType, $entityId)) {
            return [];
        }

        $badge = $this->repository->byCode($code);

        if ($badge === null) {
            $refused[] = $code . ' does not exist, so it could not go on ' . $what;

            return [];
        }

        $result = $this->assignments->assign(
            (int) $badge['id_ts_badge'], $entityType, $entityId, self::NOTE, self::EMPLOYEE);

        if (empty($result['ok'])) {
            $refused[] = $code . ' on ' . $what . ': ' . (string) $result['message'];

            return [];
        }

        return [$code . ' → ' . $what];
    }

    private function alreadyOn(string $code, string $entityType, int $entityId): bool
    {
        $badge = $this->repository->byCode($code);

        if ($badge === null) {
            return false;
        }

        return $this->repository->assignmentOf(
            (int) $badge['id_ts_badge'], $entityType, $entityId) !== null;
    }

    private function assignedCount(string $entityType): int
    {
        return (int) $this->db->getValue(
            'SELECT COUNT(*) FROM `' . _DB_PREFIX_ . BadgeRepository::TABLE_ASSIGNMENT . '`
              WHERE `entity_type` = \'' . pSQL($entityType) . '\'');
    }

    /**
     * The categories named in the plan, resolved to ids on THIS shop.
     *
     * @return array<int, array{id: int, name: string, codes: array<int, string>}>
     */
    private function categoryTargets(): array
    {
        $targets = [];

        foreach (self::categoryPlan() as $name => $codes) {
            $id = (int) $this->db->getValue(
                'SELECT c.`id_category`
                   FROM `' . _DB_PREFIX_ . 'category` c
                   JOIN `' . _DB_PREFIX_ . 'category_lang` l
                        ON l.`id_category` = c.`id_category` AND l.`id_lang` = ' . self::FR . '
                  WHERE c.`active` = 1 AND c.`id_parent` > 1
                    AND l.`name` = \'' . pSQL((string) $name) . '\''
            );

            if ($id < 1) {
                continue;
            }

            $targets[] = ['id' => $id, 'name' => (string) $name, 'codes' => $codes];
        }

        return $targets;
    }

    /**
     * Which badge goes on which cooperative — and why each one is allowed to.
     *
     * ┌──────────────────────────────────────────────────────────────────┐
     * │  A DESCRIPTION IS A STATEMENT ABOUT A REAL ORGANISATION.         │
     * │                                                                  │
     * │  These are 199 actual Moroccan cooperatives with public pages.   │
     * │  Putting « تعاونية نسائية » on one because a seeder needed        │
     * │  variety would be TWIZA asserting something about it that nobody │
     * │  checked — in its own name, on its page. That a badge is         │
     * │  DESCRIPTIVE rather than a CLAIM does not make it free to        │
     * │  invent; it only means nobody has to sign it.                     │
     * │                                                                  │
     * │  So there are exactly two sources here:                           │
     * │                                                                  │
     * │   · DERIVED — « تزوّد تويزا اليوم » is true of a cooperative with  │
     * │     an approved, active offer, and is read from the offers        │
     * │     table rather than decided. Twelve of the 199 qualify, which   │
     * │     is also what makes it worth showing.                          │
     * │                                                                  │
     * │   · DEMO RECORDS — « تعاونية نسائية » goes only on the three      │
     * │     `DEMO-` cooperatives, which exist for this demo. Saying      │
     * │     something about them costs nobody anything.                   │
     * └──────────────────────────────────────────────────────────────────┘
     *
     * AND THE CLAIM IS ASSIGNED WIDELY BUT ATTESTED ALMOST NOWHERE. Every
     * supplier gets « تعاونية موثَّقة » and none of them shows it: that is
     * the queue an employee is meant to work through, visible in the admin
     * and invisible to a customer, which is the whole point of the state.
     * All 199 records happen to read `verification_status = verified`, so
     * attesting from that column would be citing a field that distinguishes
     * nothing — a circle, not evidence.
     *
     * @return array<int, array{id: int, code: string}>
     */
    private function cooperativeTargets(): array
    {
        $targets = [];

        /* DERIVED: it supplies, therefore it supplies. */
        $suppliers = (array) $this->db->executeS(
            'SELECT DISTINCT o.`id_ts_cooperative`
               FROM `' . _DB_PREFIX_ . 'ts_cooperative_product_offer` o
               JOIN `' . _DB_PREFIX_ . 'ts_cooperative` c
                    ON c.`id_ts_cooperative` = o.`id_ts_cooperative`
              WHERE o.`active` = 1 AND o.`status` = \'approved\'
                AND c.`active` = 1
              ORDER BY o.`id_ts_cooperative` ASC'
        );

        foreach ($suppliers as $row) {
            $id = (int) $row['id_ts_cooperative'];

            $targets[] = ['id' => $id, 'code' => 'DEMO-COOP-SUPPLIER'];

            /* Assigned, and left waiting. An employee verifies it or it
               never shows — which is the queue this demo is illustrating. */
            $targets[] = ['id' => $id, 'code' => 'DEMO-COOP-VERIFIED'];
        }

        /* DEMO RECORDS: anything may be said about a cooperative invented
           for a demo, and nothing invented may be said about the others.
           The three demo COOPERATIVES only — named, not « DEMO-% »: since
           1.49.0 that pattern also matches a référenceur, two showroom
           partners, an agrégateur and a revendeur, and « coopérative de
           femmes » is not true of any of them (2026-09-30). */
        $codes = array_map(static function (array $d): string {
            return '\'' . pSQL((string) $d['code']) . '\'';
        }, CooperativesStep::definitions());
        $demo = (array) $this->db->executeS(
            'SELECT `id_ts_cooperative` FROM `' . _DB_PREFIX_ . 'ts_cooperative`
              WHERE `code` IN (' . implode(',', $codes) . ') ORDER BY `id_ts_cooperative` ASC'
        );

        foreach ($demo as $row) {
            $targets[] = ['id' => (int) $row['id_ts_cooperative'], 'code' => 'DEMO-COOP-WOMEN'];
        }

        return $targets;
    }

    /**
     * A sample of the products on each badged category.
     *
     * Oldest first, so the same run picks the same products and a second run
     * finds its own work rather than badging six more. Alternating between
     * the two product badges, so a category page shows both.
     *
     * @return array<int, array{id: int, code: string}>
     */
    private function productTargets(): array
    {
        $targets = [];
        $seen = [];

        foreach ($this->categoryTargets() as $category) {
            $rows = (array) $this->db->executeS(
                'SELECT p.`id_product`
                   FROM `' . _DB_PREFIX_ . 'category_product` cp
                   JOIN `' . _DB_PREFIX_ . 'product` p ON p.`id_product` = cp.`id_product`
                  WHERE cp.`id_category` = ' . (int) $category['id'] . '
                    AND p.`active` = 1
                  ORDER BY p.`id_product` ASC
                  LIMIT ' . self::PRODUCTS_PER_CATEGORY
            );

            $index = 0;

            foreach ($rows as $row) {
                $id = (int) $row['id_product'];

                /* A product in two badged categories is badged once. */
                if (isset($seen[$id])) {
                    continue;
                }

                $seen[$id] = true;

                /* « كمية محدودة » asserts scarcity about a real product, and
                   nothing in this database knows whether it is true. Two per
                   category, so the badge exists on a page somebody can look
                   at, and not one more. The rest carry « صناعة يدوية », which
                   is what the shop's own category copy already says of these
                   shelves. */
                $code = $index < self::LIMITED_PER_CATEGORY ? 'DEMO-LIMITED' : 'DEMO-HANDMADE';
                ++$index;

                /* ── A CLAIM IS NEVER SEEDED ONTO A NEW PRODUCT ──
                   A4/A5 turned both badges into CLAIMS (hidden until attested).
                   The sample is « the first 24 of each category », so when the
                   taxonomy moved products between shelves (2026-09-29) it slid
                   onto 59 products nobody had looked at, and the step wanted
                   to put an unattested « handmade » on each. The rows already
                   written stay for bin/badges/review-handmade.php to judge;
                   none is added. */
                if ($this->isClaim($code)) {
                    continue;
                }

                $targets[] = ['id' => $id, 'code' => $code];
            }
        }

        /* ── DERIVED, AND SCATTERED THROUGH THE WHOLE CATALOGUE ──
           « من تعاونية شريكة » is read from the offers table, not decided:
           38 of the 910 active products carry an approved, active
           cooperative offer. Not limited per category, because the fact is
           not a sample — it is either true of a product or it is not. */
        $supplied = (array) $this->db->executeS(
            'SELECT DISTINCT o.`id_product`
               FROM `' . _DB_PREFIX_ . 'ts_cooperative_product_offer` o
               JOIN `' . _DB_PREFIX_ . 'product` p ON p.`id_product` = o.`id_product`
              WHERE o.`active` = 1 AND o.`status` = \'approved\'
                AND p.`active` = 1
              ORDER BY o.`id_product` ASC'
        );


        foreach ($supplied as $row) {
            $targets[] = ['id' => (int) $row['id_product'], 'code' => 'DEMO-PROD-COOP'];
        }

        return $targets;
    }

    /** What the database says the badge is now — not what it was when seeded. */
    private function isClaim(string $code): bool
    {
        $badge = $this->repository->byCode($code);

        return $badge !== null && (string) $badge['semantics'] === BadgeSemantics::CLAIM;
    }
}
