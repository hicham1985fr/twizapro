<?php
/**
 * TWIZA Tags — which collection a product is probably missing (ADR-328 §3).
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  A SUGGESTION, NEVER A RULE.                                           │
 * │                                                                        │
 * │  « Products of this Type are usually in … »: the product's PEERS — the │
 * │  active products of the same Type, or, with no Type, of the same      │
 * │  default category — are counted per collection. A collection most of  │
 * │  them are in, and this product is not, is offered. An employee        │
 * │  accepts it with one click or ignores it; nothing is written until    │
 * │  then, and an ignored suggestion is simply offered again.              │
 * │                                                                        │
 * │  It only speaks when the evidence is clear: at least MIN_PEERS peers,  │
 * │  and at least MIN_SHARE of them in that collection. Measured on        │
 * │  2026-10-04: 10 suggestions on 754 typed products at 5 / 70 %.         │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * Pure: no database, no PrestaShop.
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Tags\Domain;

if (!defined('_PS_VERSION_')) {
    exit;
}

final class CollectionSuggestion
{
    /** Fewer peers than this and a majority means nothing. */
    public const MIN_PEERS = 5;

    /** The share of peers in a collection from which it is offered. */
    public const MIN_SHARE = 0.7;

    /** The peers share the product's Type. */
    public const BASIS_TYPE = 'type';

    /** No Type: the peers share its default category. */
    public const BASIS_CATEGORY = 'category';

    /**
     * The collections to offer one product.
     *
     * @param array<int, true> $own        the collections the product is in
     * @param array<int, int>  $peerCounts collection => how many peers are in it
     * @param int              $peers      how many peers there are (the product excluded)
     *
     * @return array<int, float> collection => share, highest first
     */
    public static function offer(array $own, array $peerCounts, int $peers): array
    {
        if ($peers < self::MIN_PEERS) {
            return [];
        }

        $out = [];

        foreach ($peerCounts as $idCollection => $count) {
            $share = (int) $count / $peers;

            if ($share >= self::MIN_SHARE && empty($own[(int) $idCollection])) {
                $out[(int) $idCollection] = round($share, 2);
            }
        }

        arsort($out);

        return $out;
    }

    /**
     * The peers a product is compared with: its Type when it has one, else
     * its default category.
     *
     * @return array{0: string, 1: int} [basis, key]
     */
    public static function basisOf(int $idTypeValue, int $idDefaultCategory): array
    {
        return $idTypeValue > 0
            ? [self::BASIS_TYPE, $idTypeValue]
            : [self::BASIS_CATEGORY, $idDefaultCategory];
    }
}
