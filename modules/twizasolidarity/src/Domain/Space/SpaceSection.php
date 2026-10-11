<?php
/**
 * TWIZA Solidarity — what the cooperative space is made of, as a closed list.
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  ONE PAGE BECAME SEVEN SECTIONS, AND A SECTION NOBODY DECLARED HERE    │
 * │  CANNOT BE REACHED.                                                    │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * WHY THIS FILE EXISTS
 *
 * The space was a single template of 627 lines that built and rendered every
 * panel on every load. Measured on three real accounts, the offers panel alone
 * was 94% of the payload — 20 881 bytes of a 22 217-byte view — and it was
 * built whether or not the visitor had come to look at their stock. The
 * repository capped offers at 200 rows and said nothing when it truncated.
 *
 * Neither of those is a bug in a panel. They are what happens when a page has
 * no notion of where the visitor is, so the only safe answer is "everywhere at
 * once".
 *
 * WHY A CLOSED LIST RATHER THAN A CONVENTION
 *
 * The same reasoning as `OwnedResource`, for the same reason. "Route to
 * whatever `?section=` says, and let the read model work it out" fails by
 * reaching something — an unfinished view, a panel meant for employees — and
 * it fails silently. A closed list fails by refusing, and the person adding a
 * section is the person best placed to say what it is.
 *
 * AVAILABLE, AND PLANNED
 *
 * A section is `available` when its phase has shipped, and `planned` when the
 * domain behind it exists but its gate has not opened — `SSP_BOUNDARIES.md` §6
 * holds those gates. A planned section is declared here and is NOT routable and
 * NOT shown: the seam is written and tested before the door, never after. That
 * is deliberately the same discipline `OwnedResource` used to classify every
 * resource one phase before the first screen existed.
 *
 * Declaring one is therefore not a promise to a cooperative. Nothing renders
 * until `available` turns true, and `routable()` is what decides.
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Solidarity\Domain\Space;

final class SpaceSection
{
    /* ── The sections that exist today ──────────────────────────────── */

    public const OVERVIEW = 'overview';
    public const OFFERS = 'offers';
    public const PROPOSALS = 'proposals';
    public const STOCK = 'stock';
    public const DISPATCHES = 'dispatches';
    public const ORDERS = 'orders';
    public const TEAM = 'team';

    /** The partners a référenceur brought (Profils Twiza.xlsx, 2026-09-27). */
    public const REFERRALS = 'referrals';

    /** An agrégateur's producers, and the files it sends to add one (ADR-308). */
    public const NETWORK = 'network';

    /** Products TWIZA put out to this producer, and its answers (ADR-310). */
    public const CALLS = 'calls';

    /** An artisan's or a production unit's advances (ADR-312). */
    public const ADVANCES = 'advances';

    /** A production unit's workshop and its floor prices (ADR-314). */
    public const WORKSHOP = 'workshop';

    /** A revendeur's selling link and what it brought (ADR-315). */
    public const SELLING = 'selling';

    /** The sales point a vendeur exposant or an exploitant runs. */
    public const PLACE = 'place';

    /* ADR-300 — what every role shares: the news, a conversation with TWIZA,
       and a problem reported. Seen by all seven roles and by an unspecified
       partner alike: talking to TWIZA is not a supplier's privilege. */
    public const NOTICES = 'notices';
    public const MESSAGES = 'messages';
    public const REPORTS = 'reports';

    /* ADR-301 — the rest of what every role shares: its own profile, the
       documents TWIZA gives it, and the record of what was done here. */
    public const PROFILE = 'profile';
    public const DOCUMENTS = 'documents';
    public const ACTIVITY = 'activity';

    /* 2026-10-11 — its badges, and asking TWIZA for one (owner: « مكان ما في
       مساحته الخاصة مخصصة لإرسال طلب الحصول عليها »). Every role's. */
    public const BADGES = 'badges';

    /* ADR-302 — the terms a partner works under. Its dues are SETTLEMENTS,
       declared since SSP-2 and opened by the same decision. */
    public const AGREEMENT = 'agreement';

    /* ── Declared, gated, not reachable ─────────────────────────────── */

    /** SSP-7 — gated on tax configuration and on governance (ADR-209). */
    public const SETTLEMENTS = 'settlements';

    /** SSP-7 — the return side of the same gate; no cooperative row exists. */
    public const RETURNS = 'returns';

    /**
     * Where a visitor lands when they name no section, and where an
     * unrecognised section is sent rather than refused with an error — a
     * mistyped query string is not an incident.
     */
    public const DEFAULT_SECTION = self::OVERVIEW;

    /**
     * How many rows of a paginated section are shown at once.
     *
     * The old code had no page at all and a hidden `LIMIT 200` in the
     * repository, so a cooperative with 240 offers saw 200 of them and was
     * told nothing. A page size is only honest when the page count is shown
     * beside it.
     */
    public const PAGE_SIZE = 25;

    /**
     * The matrix.
     *
     * `capability` names an entry in `CooperativeSpaceReadModel::capabilities()`
     * when the section needs more than membership, and is null when being a
     * granted member of the cooperative is the whole of the requirement — which
     * is true of everything SSP-2 shipped.
     *
     * `paginated` says whether the section takes a page number. A section that
     * shows a fixed handful of figures does not.
     *
     * `label` and `description` are catalogue sources, translated at render
     * time by the read model, never here: this class knows no language and no
     * Smarty.
     *
     * @return array<string, array{
     *     available: bool, phase: string, capability: ?string,
     *     paginated: bool, order: int, label: string, description: string
     * }>
     */
    public static function matrix(): array
    {
        return [
            self::OVERVIEW => [
                'available' => true,
                'phase' => 'SSP-2',
                'capability' => null,
                'paginated' => false,
                'order' => 10,
                'label' => 'Overview',
                'description' => 'Who you are here, and where everything else stands.',
            ],
            self::OFFERS => [
                'available' => true,
                'phase' => 'SSP-2',
                'capability' => 'view_offers',
                'paginated' => true,
                'order' => 20,
                'label' => 'Your product offers',
                'description' => 'What TWIZA has agreed to buy from you, and the terms it was agreed on.',
            ],
            self::PROPOSALS => [
                'available' => true,
                'phase' => 'SSP-5',
                'capability' => 'propose_products',
                'paginated' => true,
                'order' => 30,
                'label' => 'Products you have proposed',
                'description' => 'A product TWIZA does not carry yet. Proposing one creates no catalogue entry and no stock.',
            ],
            self::STOCK => [
                'available' => true,
                'phase' => 'SSP-2',
                'capability' => null,
                'paginated' => true,
                'order' => 40,
                'label' => 'Your stock at TWIZA',
                'description' => 'What the TWIZA ledger records as yours, product by product.',
            ],
            self::DISPATCHES => [
                'available' => true,
                'phase' => 'P17-D7.1',
                'capability' => null,
                'paginated' => true,
                'order' => 50,
                'label' => 'Your dispatches to TWIZA',
                'description' => 'What you have declared as sent, and what has been counted on arrival.',
            ],
            self::ORDERS => [
                'available' => true,
                'phase' => 'P17-D2',
                'capability' => null,
                'paginated' => true,
                'order' => 60,
                'label' => 'What TWIZA has asked you to supply',
                'description' => 'A request to supply, on the terms frozen when it was made.',
            ],
            self::NOTICES => [
                'available' => true,
                'phase' => 'PARTNER-SHARED',
                'capability' => null,
                'paginated' => false,
                'order' => 17,
                'label' => 'News from TWIZA',
                'description' => 'What TWIZA did that concerns you, newest first.',
            ],
            self::MESSAGES => [
                'available' => true,
                'phase' => 'PARTNER-SHARED',
                'capability' => null,
                'paginated' => false,
                'order' => 18,
                'label' => 'Messages with TWIZA',
                'description' => 'Write to TWIZA and read its answers. Nothing is sent by email or SMS: answers arrive here.',
            ],
            self::REPORTS => [
                'available' => true,
                'phase' => 'PARTNER-SHARED',
                'capability' => null,
                'paginated' => false,
                'order' => 19,
                'label' => 'Report a problem',
                'description' => 'Tell TWIZA about a stockout, a difficulty, a delay, a loss — and follow its answer.',
            ],
            self::PROFILE => [
                'available' => true,
                'phase' => 'PARTNER-SHARED',
                'capability' => null,
                'paginated' => false,
                'order' => 65,
                'label' => 'Your profile',
                'description' => 'Who you are for TWIZA: contact details you change yourselves, and legal and bank details TWIZA checks before they apply.',
            ],
            self::BADGES => [
                'available' => true,
                'phase' => 'BADGE-REQUESTS',
                'capability' => null,
                'paginated' => false,
                'order' => 65,
                'label' => 'Your badges',
                'description' => 'What TWIZA says about you, and asking TWIZA for a badge from its list.',
            ],
            self::DOCUMENTS => [
                'available' => true,
                'phase' => 'PARTNER-SHARED',
                'capability' => null,
                'paginated' => false,
                'order' => 66,
                'label' => 'Documents from TWIZA',
                'description' => 'The charter, criteria, procedures and your own contract — as TWIZA published them.',
            ],
            self::ACTIVITY => [
                'available' => true,
                'phase' => 'PARTNER-SHARED',
                'capability' => null,
                'paginated' => false,
                'order' => 75,
                'label' => 'Activity log',
                'description' => 'What was done in this space, by whom and when.',
            ],
            self::CALLS => [
                'available' => true,
                'phase' => 'SUPPLY-CALLS',
                'capability' => null,
                'paginated' => false,
                'order' => 25,
                'label' => 'Products put out to you',
                'description' => 'Products TWIZA asks you to make: answer with your price, time, capacity and quantity.',
            ],
            self::SELLING => [
                'available' => true,
                'phase' => 'PARTNER-ROLES',
                'capability' => null,
                'paginated' => false,
                'order' => 28,
                'label' => 'Selling for TWIZA',
                'description' => 'Your selling link, TWIZA products ready to share, and the orders your link brought.',
            ],
            self::WORKSHOP => [
                'available' => true,
                'phase' => 'PARTNER-ROLES',
                'capability' => null,
                'paginated' => false,
                'order' => 27,
                'label' => 'Your workshop',
                'description' => 'Your workshop, its equipment and the people in it, as TWIZA checked them — and the lowest price you accept on each offer.',
            ],
            self::ADVANCES => [
                'available' => true,
                'phase' => 'PARTNER-ROLES',
                'capability' => null,
                'paginated' => false,
                'order' => 62,
                'label' => 'Advances',
                'description' => 'Ask TWIZA for an advance to buy raw materials or start a custom order, and follow it until it is deducted.',
            ],
            self::NETWORK => [
                'available' => true,
                'phase' => 'PARTNER-ROLES',
                'capability' => null,
                'paginated' => false,
                'order' => 14,
                'label' => 'Your producers',
                'description' => 'The producers of your network that TWIZA verified, and the files you send to add one.',
            ],
            self::REFERRALS => [
                'available' => true,
                'phase' => 'PARTNER-ROLES',
                'capability' => null,
                'paginated' => false,
                'order' => 15,
                'label' => 'Partners you referred',
                'description' => 'The producers you brought to TWIZA, and where each one stands.',
            ],
            self::PLACE => [
                'available' => true,
                'phase' => 'PARTNER-ROLES',
                'capability' => null,
                'paginated' => false,
                'order' => 16,
                'label' => 'Your sales point',
                'description' => 'The TWIZA point you run: what is on its shelves and how many sales it recorded.',
            ],
            self::TEAM => [
                'available' => true,
                'phase' => 'SSP-1',
                'capability' => null,
                'paginated' => false,
                'order' => 70,
                'label' => 'People with access',
                'description' => 'Who can open this space, and in which role.',
            ],

            /* ── Declared and closed. See the header. ──────────────────── */

            self::AGREEMENT => [
                'available' => true,
                'phase' => 'SSP-7',
                'capability' => null,
                'paginated' => false,
                'order' => 63,
                'label' => 'Your agreement',
                'description' => 'How your role is paid, and the terms TWIZA signed with you.',
            ],
            /* OPEN since ADR-302 (2026-09-29): both SSP-7 gates cleared — the
               catalogue carries a Moroccan tax group and the tax warning is
               zero (ADR-209), and the owner authorised partners to see their
               dues. Owners read it; an operator is told why not. */
            self::SETTLEMENTS => [
                'available' => true,
                'phase' => 'SSP-7',
                'capability' => 'view_earnings',
                'paginated' => false,
                'order' => 64,
                'label' => 'What you are owed',
                'description' => 'Your statements: what TWIZA owes you, what it has recorded as paid, and the commission waiting for your next statement.',
            ],
            self::RETURNS => [
                'available' => false,
                'phase' => 'SSP-7',
                'capability' => 'view_earnings',
                'paginated' => true,
                'order' => 90,
                'label' => 'Returns that affect you',
                'description' => 'Gated with settlement: a reversal is only meaningful once there is something to reverse.',
            ],
        ];
    }

    /**
     * Every declared key, in display order — available and planned alike.
     *
     * @return array<int, string>
     */
    public static function all(): array
    {
        $matrix = self::matrix();

        uasort($matrix, static function (array $a, array $b): int {
            return $a['order'] <=> $b['order'];
        });

        return array_keys($matrix);
    }

    /**
     * The keys a visitor may actually be sent to, in display order.
     *
     * @return array<int, string>
     */
    public static function routable(): array
    {
        return array_values(array_filter(self::all(), static function (string $key): bool {
            return self::matrix()[$key]['available'];
        }));
    }

    /**
     * WHICH PARTNER SEES WHICH SECTION.
     *
     * Profils Twiza.xlsx names seven roles, and they do different work: a
     * producer supplies, a référenceur brings producers, a vendeur exposant or
     * an exploitant runs a point. One space showing a référenceur « your
     * product offers » is a space built for somebody else.
     *
     * The supplier sections are refused to the three kinds that supply
     * nothing (PartnerKind::nonSupplying()); REFERRALS belongs to the
     * référenceur, PLACE to the two who run a point; OVERVIEW and TEAM to all.
     * UNSPECIFIED keeps the supplier view: an unknown is not a declaration.
     */
    public static function isForKind(string $section, string $kind): bool
    {
        switch ($section) {
            case self::OVERVIEW:
            case self::TEAM:
            case self::NOTICES:
            case self::MESSAGES:
            case self::REPORTS:
            case self::PROFILE:
            case self::BADGES:
            case self::DOCUMENTS:
            case self::ACTIVITY:
            case self::AGREEMENT:
            case self::SETTLEMENTS:
                return true;

            case self::NETWORK:
                return $kind === \Twiza\Solidarity\Domain\Cooperative\PartnerKind::AGGREGATOR;

            /* ADR-312 — the owner: an artisan or a production unit asks. */
            /* ADR-314 — « Déclarer l'atelier… »: the production unit's. */
            /* ADR-315 — the revendeur also sells (owner, 2026-09-30). */
            case self::SELLING:
                return \Twiza\Solidarity\Domain\SellerLink\SellerLinkRules::sells($kind);

            case self::WORKSHOP:
                return \Twiza\Solidarity\Domain\ProductionUnit\ProductionUnitRules::declares($kind);

            case self::ADVANCES:
                return \Twiza\Solidarity\Domain\Advance\AdvanceRules::mayAsk($kind);

            case self::REFERRALS:
                return $kind === \Twiza\Solidarity\Domain\Cooperative\PartnerKind::REFERRER;

            case self::PLACE:
                return \Twiza\Solidarity\Domain\Cooperative\PartnerKind::runsAPlace($kind);

            default:
                return \Twiza\Solidarity\Domain\Cooperative\PartnerKind::supplies($kind);
        }
    }

    /** @return string[] the routable sections this kind of partner sees, in order */
    public static function routableFor(string $kind): array
    {
        return array_values(array_filter(self::routable(), static function (string $key) use ($kind): bool {
            return self::isForKind($key, $kind);
        }));
    }

    /** Like normalise(), but a section this kind does not see is the overview. */
    public static function normaliseFor(?string $section, string $kind): string
    {
        $section = self::normalise($section);

        return self::isForKind($section, $kind) ? $section : self::DEFAULT_SECTION;
    }

    public static function isDeclared(string $section): bool
    {
        return isset(self::matrix()[$section]);
    }

    public static function isRoutable(string $section): bool
    {
        return self::isDeclared($section) && self::matrix()[$section]['available'];
    }

    public static function isPaginated(string $section): bool
    {
        return self::isDeclared($section) && self::matrix()[$section]['paginated'];
    }

    /**
     * What a request actually asked for.
     *
     * A query string is not a claim about anything; it is a stranger's text.
     * Anything unroutable — unknown, misspelt, or declared-but-closed — becomes
     * the default, because sending somebody to the front page is a kinder and
     * safer answer than an error page that confirms a section exists.
     */
    public static function normalise(?string $section): string
    {
        $section = trim((string) $section);

        return self::isRoutable($section) ? $section : self::DEFAULT_SECTION;
    }

    /**
     * Which page of a paginated section a request asked for, clamped.
     *
     * Clamped at both ends, and against the real total, so that no arithmetic
     * downstream can produce a negative OFFSET or a page beyond the last one.
     */
    public static function normalisePage(?string $page, int $total): int
    {
        $page = max(1, (int) $page);
        $last = max(1, (int) ceil($total / self::PAGE_SIZE));

        return min($page, $last);
    }

    /** The SQL OFFSET for a page already put through `normalisePage()`. */
    public static function offsetFor(int $page): int
    {
        return max(0, ($page - 1) * self::PAGE_SIZE);
    }

    public static function lastPage(int $total): int
    {
        return max(1, (int) ceil($total / self::PAGE_SIZE));
    }

    /**
     * The capability a section needs, or null when membership is the whole
     * requirement.
     */
    public static function capabilityFor(string $section): ?string
    {
        return self::isDeclared($section) ? self::matrix()[$section]['capability'] : null;
    }

    public static function phaseFor(string $section): string
    {
        return self::isDeclared($section) ? self::matrix()[$section]['phase'] : '';
    }

    /* ── 2026-10-11 · the navigation in groups (owner: « أعد تطوير واجهة
       مساحة الشركاء بطريقة احترافية ») ──────────────────────────────────
       Nineteen sections in one flat strip wrapped into three rows on a
       desktop and ELEVEN on a phone — 690px of buttons before the first
       line of content. Grouped by what the partner is doing (the task
       grouping of a dashboard's side navigation), each group a heading the
       eye can skip. Order of groups is the order here; order within a group
       is the matrix's. A section with no group falls under « account ». */
    public const GROUPS = [
        'home' => 'Home',
        'supply' => 'What you supply',
        'sell' => 'Selling and welcoming',
        'money' => 'Money',
        'talk' => 'With TWIZA',
        'account' => 'Your account',
    ];

    private const GROUP_OF = [
        self::OVERVIEW => 'home',
        self::NOTICES => 'home',
        self::OFFERS => 'supply',
        self::CALLS => 'supply',
        self::PROPOSALS => 'supply',
        self::STOCK => 'supply',
        self::DISPATCHES => 'supply',
        self::ORDERS => 'supply',
        self::WORKSHOP => 'supply',
        self::NETWORK => 'supply',
        self::SELLING => 'sell',
        self::PLACE => 'sell',
        self::REFERRALS => 'sell',
        self::ADVANCES => 'money',
        self::AGREEMENT => 'money',
        self::SETTLEMENTS => 'money',
        self::RETURNS => 'money',
        self::MESSAGES => 'talk',
        self::REPORTS => 'talk',
        self::DOCUMENTS => 'talk',
        self::PROFILE => 'account',
        self::BADGES => 'account',
        self::TEAM => 'account',
        self::ACTIVITY => 'account',
    ];

    public static function groupFor(string $section): string
    {
        return self::GROUP_OF[$section] ?? 'account';
    }

    /** The untranslated catalogue source for a section's name. */
    public static function labelFor(string $section): string
    {
        return self::isDeclared($section) ? self::matrix()[$section]['label'] : '';
    }

    /** The untranslated catalogue source for a section's one-line explanation. */
    public static function descriptionFor(string $section): string
    {
        return self::isDeclared($section) ? self::matrix()[$section]['description'] : '';
    }
}
