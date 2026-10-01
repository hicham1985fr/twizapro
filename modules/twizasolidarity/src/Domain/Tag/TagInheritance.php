<?php
/**
 * TWIZA Solidarity — a main tag inherited from a rayon, with manual exceptions.
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  THE ENGINE REMOVES ONLY WHAT IT HOLDS, OR WHAT A PERSON EXCLUDED.     │
 * │                                                                        │
 * │  A rule says « every product of this rayon carries this tag ». Every   │
 * │  link a rule creates — or finds already there and ADOPTS — is written  │
 * │  in a ledger. When the rule goes, or the product leaves the rayon, the │
 * │  engine takes back exactly the links in its ledger, and no other. A    │
 * │  link somebody added by hand, or that families-v2 put there and no     │
 * │  rule covers, is never touched — the rule of bin/taxonomy/inherit.php: │
 * │  an inheritance engine that removes what it does not manage is a       │
 * │  machine for erasing other people's work.                              │
 * │                                                                        │
 * │    expected(p, t) = include(p, t)                                      │
 * │                  OR (p in a rule's rayon for t AND NOT exclude(p, t))  │
 * │                                                                        │
 * │  And a product never loses its DEFAULT category here, whatever any     │
 * │  rule or exclusion says: the default is where its URL lives.           │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * Pure: no database, no PrestaShop object. The service reads the five sets,
 * this decides, the service writes — so every case is testable on arrays.
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Solidarity\Domain\Tag;

if (!defined('_PS_VERSION_')) {
    exit;
}

final class TagInheritance
{
    /** An exception's two modes. */
    public const INCLUDE = 'include';
    public const EXCLUDE = 'exclude';

    /** How a ledger row came to be: the engine wrote the link, or found it. */
    public const ORIGIN_ADDED = 'added';
    public const ORIGIN_ADOPTED = 'adopted';

    /** Why the engine let go of a ledger row. */
    public const RELEASED_NOT_COVERED = 'not_covered';
    public const RELEASED_EXCLUDED = 'excluded';

    /** Why a product carries a tag — the column of the screen. */
    public const WHY_INHERITED = 'inherited';
    public const WHY_INCLUDED = 'included';
    public const WHY_UNMANAGED = 'unmanaged';
    public const WHY_EXCLUDED = 'excluded';
    public const WHY_NONE = 'none';

    public const REASON_MAX = 255;

    /* Refusals — English sources, translated where they are shown. */
    public const REFUSED_MODE = 'Choose whether the product carries the tag or never carries it.';
    public const REFUSED_REASON = 'Write why this product must never carry the tag.';
    public const REFUSED_REASON_LONG = 'The reason is too long: 255 characters at most.';
    public const REFUSED_SOURCE = 'Choose a category.';
    public const REFUSED_SOURCE_SELF = 'A tag cannot inherit from itself.';
    public const REFUSED_SOURCE_BRANCH = 'A tag inherits from a category of products, not from a commercial family or a univers.';

    /** @return string[] */
    public static function modes(): array
    {
        return [self::INCLUDE, self::EXCLUDE];
    }

    /**
     * What one run must do for ONE tag.
     *
     * @param array{
     *     covered?: array<int, int>,
     *     overrides?: array<int, string>,
     *     ledger?: array<int, bool>,
     *     carried?: array<int, bool>,
     *     defaults?: array<int, int>,
     *     active?: array<int, bool>|null,
     *     scope?: int[]|null
     * } $in
     *   covered   product => the source category of an active rule whose
     *             subtree holds it
     *   overrides product => include | exclude (active exceptions only)
     *   ledger    product => true, for the links a rule holds
     *   carried   product => true, for the links category_product has
     *   defaults  product => its default category
     *   active    product => true for the products the engine may act on;
     *             null means every product (inactive ones are left exactly
     *             as they are, as bin/taxonomy/inherit.php leaves them)
     *   scope     only these products, or null for every one
     *
     * @return array{
     *     add: array<int, string>,
     *     remove: array<int, string>,
     *     adopt: array<int, int>,
     *     ledger_add: array<int, array{source: int, origin: string}>,
     *     ledger_drop: array<int, string>,
     *     kept_default: int[]
     * }
     *   add          product => inherited | included
     *   remove       product => why (not_covered | excluded)
     *   adopt        product => source (a link already there, now held)
     *   ledger_add   product => the row to hold
     *   ledger_drop  product => why the row is let go
     *   kept_default products whose link the engine would remove, kept
     *                because the tag is their default category
     */
    public static function plan(int $idTag, array $in): array
    {
        $covered = array_map('intval', $in['covered'] ?? []);
        $overrides = $in['overrides'] ?? [];
        $ledger = $in['ledger'] ?? [];
        $carried = $in['carried'] ?? [];
        $defaults = $in['defaults'] ?? [];
        $active = $in['active'] ?? null;
        $scope = $in['scope'] ?? null;

        $out = ['add' => [], 'remove' => [], 'adopt' => [], 'ledger_add' => [],
            'ledger_drop' => [], 'kept_default' => []];

        /* A product the engine has no reason to look at is not looked at:
           carried, but neither covered, nor excepted, nor held, is somebody
           else's link. */
        $products = array_keys($covered + $overrides + $ledger);

        if ($scope !== null) {
            $products = array_values(array_intersect($products, array_map('intval', $scope)));
        }

        sort($products);

        foreach ($products as $p) {
            $p = (int) $p;

            if ($p < 1 || ($active !== null && empty($active[$p]))) {
                continue;
            }

            $mode = (string) ($overrides[$p] ?? '');
            $has = !empty($carried[$p]);
            $held = !empty($ledger[$p]);
            $isDefault = (int) ($defaults[$p] ?? 0) === $idTag;

            /* An exclusion beats every rule. */
            if ($mode === self::EXCLUDE) {
                if ($held) {
                    $out['ledger_drop'][$p] = self::RELEASED_EXCLUDED;
                }

                if ($has) {
                    if ($isDefault) {
                        $out['kept_default'][] = $p;
                    } else {
                        $out['remove'][$p] = self::RELEASED_EXCLUDED;
                    }
                }

                continue;
            }

            /* Covered by a rule: carried, and held. A link already there is
               adopted rather than written twice. */
            if (isset($covered[$p])) {
                if (!$has) {
                    $out['add'][$p] = self::WHY_INHERITED;
                }

                if (!$held) {
                    $out['ledger_add'][$p] = ['source' => $covered[$p],
                        'origin' => $has ? self::ORIGIN_ADOPTED : self::ORIGIN_ADDED];

                    if ($has) {
                        $out['adopt'][$p] = $covered[$p];
                    }
                }

                continue;
            }

            /* No rule covers it any more: the ledger lets it go… */
            if ($held) {
                $out['ledger_drop'][$p] = self::RELEASED_NOT_COVERED;
            }

            /* …unless a person said it carries the tag… */
            if ($mode === self::INCLUDE) {
                if (!$has) {
                    $out['add'][$p] = self::WHY_INCLUDED;
                }

                continue;
            }

            /* …and only a link the rule held is taken back. */
            if ($held && $has) {
                if ($isDefault) {
                    $out['kept_default'][] = $p;
                } else {
                    $out['remove'][$p] = self::RELEASED_NOT_COVERED;
                }
            }
        }

        return $out;
    }

    /**
     * Why a product carries a tag, or does not.
     *
     * @param string $mode '' | include | exclude
     */
    public static function why(bool $carried, string $mode, bool $covered, bool $held): string
    {
        if ($mode === self::EXCLUDE) {
            return self::WHY_EXCLUDED;
        }

        if (!$carried) {
            return self::WHY_NONE;
        }

        if ($covered) {
            return self::WHY_INHERITED;
        }

        if ($mode === self::INCLUDE) {
            return self::WHY_INCLUDED;
        }

        return $held ? self::WHY_INHERITED : self::WHY_UNMANAGED;
    }

    /** Why an exception cannot be recorded, or '' when it can. */
    public static function refuseOverride(string $mode, string $reason): string
    {
        if (!in_array($mode, self::modes(), true)) {
            return self::REFUSED_MODE;
        }

        if ($mode === self::EXCLUDE && trim($reason) === '') {
            return self::REFUSED_REASON;
        }

        if (mb_strlen(trim($reason)) > self::REASON_MAX) {
            return self::REFUSED_REASON_LONG;
        }

        return '';
    }

    /**
     * Why a category cannot feed a tag, or '' when it can.
     *
     * @param bool $isRoot      the tree's root or the shop's home category
     * @param bool $inTagBranch the category is « Familles commerciales » or under it
     * @param bool $inUniverse  the category is « Nos Univers » or under it
     */
    public static function refuseSource(int $idTag, int $idSource, bool $isRoot, bool $inTagBranch, bool $inUniverse): string
    {
        if ($idSource < 1 || $isRoot) {
            return self::REFUSED_SOURCE;
        }

        if ($idSource === $idTag) {
            return self::REFUSED_SOURCE_SELF;
        }

        if ($inTagBranch || $inUniverse) {
            return self::REFUSED_SOURCE_BRANCH;
        }

        return '';
    }

    /**
     * Add, remove and adopt counts of a plan — what the preview line says.
     *
     * @param array<string, array> $plan
     *
     * @return array{add: int, remove: int, adopt: int, kept_default: int}
     */
    public static function counts(array $plan): array
    {
        return [
            'add' => count($plan['add'] ?? []),
            'remove' => count($plan['remove'] ?? []),
            'adopt' => count($plan['adopt'] ?? []),
            'kept_default' => count($plan['kept_default'] ?? []),
        ];
    }
}
