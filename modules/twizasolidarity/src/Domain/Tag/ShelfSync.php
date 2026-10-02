<?php
/**
 * TWIZA Solidarity — a family's shelves follow its link and the product's Type.
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  A SHELF IS DERIVED FROM THE FAMILY LINK, SO IT FOLLOWS IT (ADR-326).  │
 * │                                                                        │
 * │  When a family link is taken away — a rule withdrawn, a product moved  │
 * │  to another rayon, an exclusion, the main-tags screen's removal — the  │
 * │  product leaves that family's shelves with it. Otherwise it is an      │
 * │  « orphan »: on « Huiles » but not on « Beauté & Soin ».               │
 * │                                                                        │
 * │  Within a family it is in, the product's Type decides:                 │
 * │    · a Type the map ranges onto shelf S: it is on S, and on no other   │
 * │      shelf that accepts Types — a changed Type MOVES it;               │
 * │    · NO Type: nothing is touched. Its shelf came from the owner's      │
 * │      approved list, which only ever placed products without a Type;    │
 * │    · a Type the map ranges nowhere (« Coffret »): it is placed on      │
 * │      nothing, and a shelf that accepts other Types is taken back —     │
 * │      that link contradicts the Type a person entered.                  │
 * │  A shelf that accepts no Type (« Poufs ») is filled by hand only, and  │
 * │  never touched here.                                                   │
 * │                                                                        │
 * │  And a product never loses its DEFAULT category, whatever is said.     │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * Pure: no database, no PrestaShop object — arrays in, actions out.
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Solidarity\Domain\Tag;

if (!defined('_PS_VERSION_')) {
    exit;
}

final class ShelfSync
{
    /** Why a shelf link is taken back. */
    public const WHY_FAMILY_REMOVED = 'family_removed';
    public const WHY_CONTRADICTS_TYPE = 'contradicts_type';

    /**
     * What one run must do on ONE family's shelves.
     *
     * @param array<int, string[]> $shelves shelf id => the Types it accepts
     * @param array{
     *     members?: array<int, bool>,
     *     released?: array<int, bool>,
     *     types?: array<int, string>,
     *     links?: array<int, array<int, bool>>,
     *     defaults?: array<int, int>,
     *     active?: array<int, bool>|null,
     *     scope?: int[]|null
     * } $in
     *   members  product => true, on the family once this run's family links
     *            are written
     *   released product => true, whose family link this run takes away
     *   types    product => its Type as entered ('' or absent: none)
     *   links    product => [shelf => true], its links to THIS family's shelves
     *   defaults product => its default category
     *   active   product => true for those the engine may act on; null = all
     *   scope    only these products, or null for every one
     *
     * @return array{
     *     add: array<int, int>,
     *     remove: array<int, array<int, string>>,
     *     kept_default: array<int, int>,
     *     orphans: array<int, int[]>
     * }
     *   add          product => the shelf it is put on
     *   remove       product => [shelf => why]
     *   kept_default product => the shelf kept because it is its default
     *   orphans      product => shelves it sits on without the family, that
     *                this run did not cause — reported, never touched
     */
    public static function plan(array $shelves, array $in): array
    {
        $members = $in['members'] ?? [];
        $released = $in['released'] ?? [];
        $types = $in['types'] ?? [];
        $links = $in['links'] ?? [];
        $defaults = $in['defaults'] ?? [];
        $active = $in['active'] ?? null;
        $scope = $in['scope'] ?? null;

        $out = ['add' => [], 'remove' => [], 'kept_default' => [], 'orphans' => []];

        $products = array_keys($members + $released + $links);

        if ($scope !== null) {
            $products = array_values(array_intersect($products, array_map('intval', $scope)));
        }

        sort($products);

        foreach ($products as $p) {
            $p = (int) $p;

            if ($p < 1 || ($active !== null && empty($active[$p]))) {
                continue;
            }

            $on = array_keys(array_filter($links[$p] ?? []));
            sort($on);
            $default = (int) ($defaults[$p] ?? 0);

            /* Off the family: its shelves go with it — if this run took it off. */
            if (empty($members[$p])) {
                if (!empty($released[$p])) {
                    foreach ($on as $s) {
                        self::take($out, $p, (int) $s, $default, self::WHY_FAMILY_REMOVED);
                    }
                } elseif ($on !== []) {
                    $out['orphans'][$p] = array_map('intval', $on);
                }

                continue;
            }

            $type = (string) ($types[$p] ?? '');

            /* No Type: the approved list placed it, and nothing here overrules it. */
            if ($type === '') {
                continue;
            }

            $target = 0;

            foreach ($shelves as $s => $accepted) {
                if (in_array($type, $accepted, true)) {
                    $target = (int) $s;
                    break;
                }
            }

            foreach ($on as $s) {
                $s = (int) $s;

                /* A shelf filled by hand, or one this map does not know, is
                   not the Type's to judge. */
                if ($s === $target || !isset($shelves[$s]) || $shelves[$s] === []) {
                    continue;
                }

                self::take($out, $p, $s, $default, self::WHY_CONTRADICTS_TYPE);
            }

            if ($target > 0 && !in_array($target, array_map('intval', $on), true)) {
                $out['add'][$p] = $target;
            }
        }

        return $out;
    }

    /**
     * Shelve, unshelve and move counts — a product both put on a shelf and
     * taken off another is ONE move.
     *
     * @param array<string, array> $plan
     *
     * @return array{shelve: int, unshelve: int, move: int, kept_default: int, orphans: int}
     */
    public static function counts(array $plan): array
    {
        $add = $plan['add'] ?? [];
        $remove = $plan['remove'] ?? [];
        $move = count(array_intersect_key($add, $remove));

        return [
            'shelve' => count($add) - $move,
            'unshelve' => count($remove) - $move,
            'move' => $move,
            'kept_default' => count($plan['kept_default'] ?? []),
            'orphans' => count($plan['orphans'] ?? []),
        ];
    }

    /** @param array<string, array> $out */
    private static function take(array &$out, int $p, int $s, int $default, string $why): void
    {
        if ($s === $default) {
            $out['kept_default'][$p] = $s;

            return;
        }

        $out['remove'][$p][$s] = $why;
    }
}
