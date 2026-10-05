<?php
/**
 * TWIZA Universe — a univers' geographic scope, and what it contains (ADR-331).
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  A SCOPE IS A SET OF PLACES, AT ANY LEVEL.                             │
 * │                                                                        │
 * │  « Maroc » is the whole country; « Tapis Beni Ouarain » two provinces; │
 * │  « Cuivre de Fès » one city; a univers may stand on a single douar.    │
 * │  A place is [level, id]; every place knows its ancestors (its region,  │
 * │  province, city), so containment is a question of ancestry:           │
 * │                                                                        │
 * │    a point (a partner's city, a locality) is IN a scope when the      │
 * │    scope holds the point itself or one of its ancestors;              │
 * │    a scope B is INSIDE a scope A when every place of B is in A.       │
 * │                                                                        │
 * │  The second is how univers nest — Tapis d'Azilal inside « Maroc » —   │
 * │  without anybody declaring a parent.                                   │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * Pure: the caller resolves ancestors from the geography tables.
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Universe\Universe\Domain;

if (!defined('_PS_VERSION_')) {
    exit;
}

final class Scope
{
    public const COUNTRY = 'country';
    public const REGION = 'region';
    public const PROVINCE = 'province';
    public const CITY = 'city';
    public const LOCALITY = 'locality';

    /** Coarsest first. */
    public static function levels(): array
    {
        return [self::COUNTRY, self::REGION, self::PROVINCE, self::CITY, self::LOCALITY];
    }

    public static function isLevel(string $level): bool
    {
        return in_array($level, self::levels(), true);
    }

    /** The key a place is known by: « province:131 », « country:0 ». */
    public static function key(string $level, int $id): string
    {
        return $level . ':' . ($level === self::COUNTRY ? 0 : $id);
    }

    /**
     * Is a point inside a scope?
     *
     * @param string[] $scopeKeys     the scope's places, as keys
     * @param string[] $pointLineage  the point and all its ancestors, as keys
     *                                (« city:2153 », « province:131 », « region:5 », « country:0 »)
     */
    public static function holds(array $scopeKeys, array $pointLineage): bool
    {
        return array_intersect($scopeKeys, $pointLineage) !== [];
    }

    /**
     * Is scope B inside scope A? Every place of B must be held by A. An empty
     * scope is inside nothing.
     *
     * @param string[]                 $a
     * @param array<string, string[]>  $bLineages each place of B => its lineage
     */
    public static function inside(array $a, array $bLineages): bool
    {
        if ($bLineages === []) {
            return false;
        }

        foreach ($bLineages as $lineage) {
            if (!self::holds($a, $lineage)) {
                return false;
            }
        }

        return true;
    }

    /**
     * The places of a scope that another of its places already covers —
     * Khémisset beside its own province adds nothing.
     *
     * @param array<string, string[]> $lineages each place => its lineage (the place first)
     *
     * @return string[] the redundant places' keys
     */
    public static function redundant(array $lineages): array
    {
        $out = [];

        foreach ($lineages as $key => $lineage) {
            foreach (array_keys($lineages) as $other) {
                if ($other !== $key && in_array($other, $lineage, true)) {
                    $out[] = (string) $key;
                    break;
                }
            }
        }

        return $out;
    }
}
