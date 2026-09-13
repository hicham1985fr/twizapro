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

            self::SETTLEMENTS => [
                'available' => false,
                'phase' => 'SSP-7',
                'capability' => 'view_earnings',
                'paginated' => true,
                'order' => 80,
                'label' => 'What you are owed',
                'description' => 'Gated on correct tax configuration and on governance authorising cooperative participation in settlement.',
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
