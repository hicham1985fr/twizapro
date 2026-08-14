<?php
/**
 * TWIZA Solidarity — what an alias is an alias FOR.
 *
 * `Casa` names a city. `Chaouia` names a province. `Souss` names a region.
 * Storing them in one table without saying which kind of thing each points at
 * would make "does this alias collide?" unanswerable — `Rabat` is legitimately
 * both a city and a prefecture, and that is not a mistake to be reported.
 *
 * The scopes are also the resolver's search order: a city answer is narrower
 * than a province answer, which is narrower than a region answer, and narrower
 * evidence wins because it implies the wider fact rather than contradicting it.
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Solidarity\Domain\Geography;

final class GeoAliasScope
{
    public const CITY = 'city';
    public const PROVINCE = 'province';
    public const REGION = 'region';

    /**
     * Narrowest first — the order the resolver consults them in.
     *
     * @return string[]
     */
    public static function searchOrder(): array
    {
        return [self::CITY, self::PROVINCE, self::REGION];
    }

    public static function isValid(?string $value): bool
    {
        return $value !== null && in_array($value, self::searchOrder(), true);
    }

    /**
     * The confidence a match in this scope can support on its own.
     *
     * A province alias cannot produce `exact_city`, however certain the match
     * — the customer named a province, and inventing a city inside it would be
     * the fabrication §13 forbids.
     */
    public static function confidenceFor(string $scope): string
    {
        switch ($scope) {
            case self::CITY:
                return LocalityConfidence::EXACT_ALIAS;
            case self::PROVINCE:
                return LocalityConfidence::PROVINCE_ONLY;
            case self::REGION:
                return LocalityConfidence::REGION_ONLY;
            default:
                return LocalityConfidence::UNRESOLVED;
        }
    }
}
