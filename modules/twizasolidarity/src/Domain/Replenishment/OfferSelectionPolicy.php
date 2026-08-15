<?php
/**
 * TWIZA Solidarity — which cooperative could supply this, and why that one.
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  IT RECOMMENDS. A PERSON CHOOSES.                                       │
 * │                                                                         │
 * │  This returns a ranked list with an explanation for each rank. It does  │
 * │  not attach an offer to an approved request, and nothing downstream     │
 * │  treats rank 1 as a decision. Choosing a cooperative is choosing whose  │
 * │  work gets bought, and that is not arithmetic (ADR-145).                │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * PRICE IS NOT FIRST. Speed comes first, because a replenishment exists
 * because a shelf is empty, and the cheapest jar that arrives in three weeks
 * does not fill it. Ranking by price first would also, quietly, become the
 * cheapest-cooperative-always rule — and no fairness policy has been decided
 * yet (that is P17).
 *
 * NO FAIRNESS SCORING. Nothing here balances work between cooperatives. A
 * scoring function invented in a supply phase would become the policy.
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Solidarity\Domain\Replenishment;

use Twiza\Solidarity\Domain\Offer\OfferLeadTime;
final class OfferSelectionPolicy
{
    public const VERSION = 'OFFER_SELECTION_POLICY_V1';

    /* Why a candidate ranked where it did — reported per offer. */
    public const REASON_EXACT_COMBINATION = 'exact_combination';
    public const REASON_PRODUCT_FALLBACK = 'product_level_fallback';
    public const REASON_FASTEST_PREPARATION = 'fastest_preparation';
    public const REASON_LOWEST_PRICE = 'lowest_price';
    public const REASON_OLDEST_OFFER = 'oldest_offer';

    /** @return string[] */
    public static function reasons(): array
    {
        return [
            self::REASON_EXACT_COMBINATION, self::REASON_PRODUCT_FALLBACK,
            self::REASON_FASTEST_PREPARATION, self::REASON_LOWEST_PRICE,
            self::REASON_OLDEST_OFFER,
        ];
    }

    public static function isValidReason(?string $value): bool
    {
        return $value !== null && in_array($value, self::reasons(), true);
    }

    /**
     * Order candidates, most-preferred first.
     *
     * TOTAL, like the P9 allocation comparator and for the same reason:
     * `usort` is not stable in PHP, so a comparator returning 0 for distinct
     * rows would reorder them unpredictably and the "explanation" would be a
     * different explanation on every page load.
     *
     * The last tie-break is a primary key, so no two distinct offers can ever
     * compare equal.
     *
     * @param array<int, array<string, mixed>> $candidates
     *
     * @return array<int, array<string, mixed>>
     */
    public static function rank(array $candidates, int $idProductAttribute): array
    {
        usort($candidates, static function (array $a, array $b) use ($idProductAttribute): int {
            /* 1. An offer for THIS combination beats a product-level one.
                  A product-level offer for a 500g jar might be a 1kg jar, and
                  ordering the wrong size is worse than ordering slowly. */
            $aExact = self::isExact($a, $idProductAttribute) ? 0 : 1;
            $bExact = self::isExact($b, $idProductAttribute) ? 0 : 1;

            if ($aExact !== $bExact) {
                return $aExact <=> $bExact;
            }

            /* 2. Then the shortest MAXIMUM preparation. The worst case is what
                  a shelf actually waits for; the best case is a hope.

                  P17-D2.1 — AN UNDECLARED LEAD TIME IS NOT THE FASTEST. This
                  read `(int) ($row[…] ?? 0)`, which was harmless while the
                  column could not be NULL and became a real defect the moment
                  it could: an offer that had declared nothing would have
                  sorted ahead of one promising one-day preparation, purely for
                  saying nothing. `speedRank()` puts silence last.

                  No existing ordering changes: every offer in this
                  installation has a declared pair, and a declared value ranks
                  exactly as it did before. */
            $aMax = OfferLeadTime::speedRank(OfferLeadTime::toStorage($a['preparation_days_max'] ?? null));
            $bMax = OfferLeadTime::speedRank(OfferLeadTime::toStorage($b['preparation_days_max'] ?? null));

            if ($aMax !== $bMax) {
                return $aMax <=> $bMax;
            }

            /* 3. Then the shortest minimum. */
            $aMin = OfferLeadTime::speedRank(OfferLeadTime::toStorage($a['preparation_days_min'] ?? null));
            $bMin = OfferLeadTime::speedRank(OfferLeadTime::toStorage($b['preparation_days_min'] ?? null));

            if ($aMin !== $bMin) {
                return $aMin <=> $bMin;
            }

            /* 4. THEN price. Fourth, not first. */
            $aPrice = (string) ($a['purchase_price'] ?? '0');
            $bPrice = (string) ($b['purchase_price'] ?? '0');
            $cmp = bccomp($aPrice, $bPrice, 6);

            if ($cmp !== 0) {
                return $cmp;
            }

            /* 5. Then the older offer, so a long-standing arrangement is not
                  displaced by a new identical one. */
            $aCreated = (string) ($a['created_at'] ?? '');
            $bCreated = (string) ($b['created_at'] ?? '');

            if ($aCreated !== $bCreated) {
                return $aCreated <=> $bCreated;
            }

            /* 6. And the lower id. Arbitrary, and that is the point. */
            return (int) ($a['id_ts_cooperative_product_offer'] ?? 0)
                <=> (int) ($b['id_ts_cooperative_product_offer'] ?? 0);
        });

        return $candidates;
    }

    /** Does this offer name the exact combination that is needed? */
    public static function isExact(array $offer, int $idProductAttribute): bool
    {
        return (int) ($offer['id_product_attribute'] ?? 0) === $idProductAttribute
            && $idProductAttribute > 0;
    }

    /**
     * Is this a product-level offer standing in for a combination?
     *
     * Reported as a FLAG rather than silently accepted, because it is the one
     * case where the recommendation might be the wrong physical item.
     */
    public static function isFallback(array $offer, int $idProductAttribute): bool
    {
        return $idProductAttribute > 0 && (int) ($offer['id_product_attribute'] ?? 0) === 0;
    }

    /** The rule that put this offer where it is. */
    public static function reasonFor(array $offer, int $idProductAttribute, int $rank): string
    {
        if (self::isFallback($offer, $idProductAttribute)) {
            return self::REASON_PRODUCT_FALLBACK;
        }

        if (self::isExact($offer, $idProductAttribute)) {
            return self::REASON_EXACT_COMBINATION;
        }

        return $rank === 1 ? self::REASON_FASTEST_PREPARATION : self::REASON_OLDEST_OFFER;
    }

    /**
     * Does the request exceed one period of stated capacity?
     *
     * A WARNING, never a refusal and never a reservation. Capacity is what a
     * cooperative said it can usually make; it is not a balance, nothing
     * decrements it, and absent capacity means UNKNOWN rather than zero —
     * treating an unstated capacity as zero would exclude every cooperative
     * that has not filled the field in (ADR-148).
     *
     * @return array{exceeds: bool, known: bool, capacity: int|null, period: string|null}
     */
    public static function capacityWarning(array $offer, int $quantity): array
    {
        $capacity = $offer['production_capacity_quantity'] ?? null;

        if ($capacity === null || $capacity === '' || (int) $capacity <= 0) {
            return ['exceeds' => false, 'known' => false, 'capacity' => null, 'period' => null];
        }

        return [
            'exceeds' => $quantity > (int) $capacity,
            'known' => true,
            'capacity' => (int) $capacity,
            'period' => (string) ($offer['production_capacity_period'] ?? ''),
        ];
    }

    /** @return array<string, string> */
    public static function describe(): array
    {
        return [
            'version' => self::VERSION,
            'ordering' => 'exact combination first, then shortest maximum preparation, then shortest minimum, then price, then oldest offer, then lowest id',
            'price_is_not_first' => 'yes — a replenishment exists because a shelf is empty, and the cheapest jar that arrives in three weeks does not fill it',
            'fairness' => 'none — cooperative fairness is deliberately not scored in V1',
            'capacity' => 'informational warning only; never reserved, never decremented, and absent means unknown rather than zero',
            'authority' => 'recommendation only — an employee attaches the offer and approves',
        ];
    }
}
