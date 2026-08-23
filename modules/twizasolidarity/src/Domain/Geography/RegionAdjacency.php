<?php
/**
 * TWIZA Solidarity — which of Morocco's twelve regions touch each other.
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  "NEAREST REGION" WITHOUT A SINGLE COORDINATE.                         │
 * │                                                                        │
 * │  The owner asked for "same region, or the nearest region". The obvious │
 * │  implementation is a centroid per region and a distance in kilometres. │
 * │  Measured: `ts_geo_region` carries no coordinates at all, and 0 of the │
 * │  1 803 reference cities carry any either — so a distance model would   │
 * │  have to begin by inventing twelve numbers.                            │
 * │                                                                        │
 * │  Adjacency needs none. "Do these two regions share a border?" is a     │
 * │  discrete administrative fact somebody can check on a map, and the     │
 * │  full ordering is DERIVED from it as the number of borders crossed.    │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * WHY DERIVED DISTANCE IS BETTER HERE THAN KILOMETRES
 *
 * A centroid distance would rank Dakhla-Oued Ed-Dahab as "close" to Souss-Massa
 * because the desert between them is empty. Borders crossed answers the
 * question a customer actually has — how far away is this cooperative in terms
 * of getting goods to me — without pretending to a precision nobody measured.
 *
 * It is also explainable, which the allocation policy requires: "your region is
 * two borders from the customer's" is a sentence a cooperative can be told.
 *
 * PROVENANCE
 *
 * GEO-DATA-1B established this module's norm: geographic data carries its
 * source or it does not ship. This map was assembled from the 2015 territorial
 * division, shipped INERT with `isSourced()` returning false, and confirmed by
 * the owner on 2026-08-23. `SOURCE` records that; `isSourced()` reports it.
 *
 * What the TESTS verify is still only structure — symmetry, no self-borders,
 * all twelve present, one connected country. Those catch a typo and **cannot
 * catch a genuinely wrong border**. The confirmation above is what covers that,
 * and it is a human claim rather than a computed one. Nothing in a green suite
 * should be read as independent evidence that these borders are right.
 *
 * If the territorial division changes, this map is wrong until somebody says
 * otherwise: bump `VERSION`, restate `SOURCE`, and re-verify.
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Solidarity\Domain\Geography;

final class RegionAdjacency
{
    public const VERSION = 'geo2-region-adjacency-1.0.0';

    /**
     * WHO confirmed this map, and WHEN.
     *
     * "Sourced" is not a boolean somebody set; it is a claim with an author.
     * Recording the author here means a future reader can weigh the claim
     * instead of inheriting it, and can see how old it is — Morocco's
     * territorial division has changed before and will change again.
     */
    public const SOURCE = 'Owner verification, 2026-08-23, against the 2015 '
        . 'territorial division (ISO 3166-2:MA, twelve regions).';

    /** Same region: nothing is nearer. */
    public const SAME = 0;

    /** No path could be computed — one side is unknown. Never a big number. */
    public const UNKNOWN = null;

    /**
     * Region id => the ids it shares a land border with.
     *
     * Ids are `ts_geo_region.id_ts_geo_region`, which run 1..12 in the same
     * order as ISO 3166-2:MA codes MA-01..MA-12, north to south.
     *
     * @return array<int,int[]>
     */
    public static function borders(): array
    {
        return [
            /*  1 Tanger-Tétouan-Al Hoceïma */ 1 => [2, 3, 4],
            /*  2 L'Oriental               */ 2 => [1, 3, 8],
            /*  3 Fès-Meknès               */ 3 => [1, 2, 4, 5, 8],
            /*  4 Rabat-Salé-Kénitra       */ 4 => [1, 3, 5, 6],
            /*  5 Béni Mellal-Khénifra     */ 5 => [3, 4, 6, 7, 8],
            /*  6 Casablanca-Settat        */ 6 => [4, 5, 7],
            /*  7 Marrakech-Safi           */ 7 => [5, 6, 8, 9],
            /*  8 Drâa-Tafilalet           */ 8 => [2, 3, 5, 7, 9],
            /*  9 Souss-Massa              */ 9 => [7, 8, 10],
            /* 10 Guelmim-Oued Noun        */ 10 => [9, 11],
            /* 11 Laâyoune-Sakia El Hamra  */ 11 => [10, 12],
            /* 12 Dakhla-Oued Ed-Dahab     */ 12 => [11],
        ];
    }

    /**
     * Has the adjacency been confirmed by somebody with standing?
     *
     * YES, since 2026-08-23 — see `SOURCE` for who and against what. While
     * this returned false the map was built, tested and completely inert;
     * `LocalityLadder::rank()` returned exactly what it had always returned.
     * Flipping it is the whole activation, and it is one line on purpose.
     */
    public static function isSourced(): bool
    {
        return true;
    }

    /**
     * Borders crossed between two regions, or UNKNOWN.
     *
     * Breadth-first, so the answer is the FEWEST borders and the map's own
     * structure decides it. No weights, no coordinates, no tie-breaking —
     * a symmetric integer either side can reproduce.
     */
    public static function distance(?int $from, ?int $to): ?int
    {
        if ($from === null || $to === null) {
            return self::UNKNOWN;
        }

        $borders = self::borders();

        if (!isset($borders[$from], $borders[$to])) {
            return self::UNKNOWN;
        }

        if ($from === $to) {
            return self::SAME;
        }

        $seen = [$from => true];
        $frontier = [$from];
        $steps = 0;

        while ($frontier !== []) {
            ++$steps;
            $next = [];

            foreach ($frontier as $node) {
                foreach ($borders[$node] as $neighbour) {
                    if ($neighbour === $to) {
                        return $steps;
                    }

                    if (!isset($seen[$neighbour])) {
                        $seen[$neighbour] = true;
                        $next[] = $neighbour;
                    }
                }
            }

            $frontier = $next;
        }

        return self::UNKNOWN;
    }

    /** Do these two regions share a border? */
    public static function areAdjacent(?int $a, ?int $b): bool
    {
        return self::distance($a, $b) === 1;
    }

    /**
     * Regions ordered by nearness to one region, nearest first.
     *
     * The region itself comes first at distance 0. Ties keep ascending id
     * order so the sequence is reproducible — but a CALLER must not read that
     * as a preference between two equally near regions; it is only a stable
     * order, and the allocation policy breaks such ties with its own hash.
     *
     * @return array<int,int> region id => borders crossed
     */
    public static function nearestTo(?int $region): array
    {
        if ($region === null || !isset(self::borders()[$region])) {
            return [];
        }

        $out = [];

        foreach (array_keys(self::borders()) as $other) {
            $d = self::distance($region, $other);

            if ($d !== self::UNKNOWN) {
                $out[$other] = $d;
            }
        }

        asort($out);

        return $out;
    }

    /* ── structural checks: what CAN be verified without a source ────── */

    /**
     * A border that only one side admits to.
     *
     * The commonest way to mistype this table, and invisible in review.
     *
     * @return string[]
     */
    public static function asymmetricBorders(): array
    {
        $bad = [];
        $borders = self::borders();

        foreach ($borders as $a => $neighbours) {
            foreach ($neighbours as $b) {
                if (!isset($borders[$b]) || !in_array($a, $borders[$b], true)) {
                    $bad[] = $a . '→' . $b;
                }
            }
        }

        return $bad;
    }

    /** A region listed as bordering itself, or a duplicate edge. @return string[] */
    public static function malformedEntries(): array
    {
        $bad = [];

        foreach (self::borders() as $a => $neighbours) {
            if (in_array($a, $neighbours, true)) {
                $bad[] = 'region ' . $a . ' borders itself';
            }

            if (count($neighbours) !== count(array_unique($neighbours))) {
                $bad[] = 'region ' . $a . ' lists a border twice';
            }

            foreach ($neighbours as $b) {
                if (!isset(self::borders()[$b])) {
                    $bad[] = 'region ' . $a . ' borders unknown region ' . $b;
                }
            }
        }

        return $bad;
    }

    /**
     * Is the country one connected whole?
     *
     * Morocco is. A region unreachable from any other would mean an edge was
     * dropped, and "nearest region" would silently return UNKNOWN for it
     * rather than failing.
     */
    public static function isConnected(): bool
    {
        $ids = array_keys(self::borders());

        if ($ids === []) {
            return false;
        }

        foreach ($ids as $id) {
            if (self::distance($ids[0], $id) === self::UNKNOWN) {
                return false;
            }
        }

        return true;
    }
}
