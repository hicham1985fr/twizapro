<?php
/**
 * TWIZA Solidarity — what the offer said at the instant the line was assigned.
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  A SNAPSHOT IS AN OBSERVATION, NOT A LOOKUP.                           │
 * │                                                                        │
 * │  It is the value read from the governed source in the one offer read   │
 * │  the assignment decision performed. It is NOT the offer's value today, │
 * │  not a reconstruction, not the cooperative's usual figure, and not a   │
 * │  default standing in for something nobody recorded.                    │
 * │                                                                        │
 * │  If it was not observed, it is NULL — and NULL never becomes 0.        │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * WHY THE CAPACITY PERIOD TRAVELS WITH THE CAPACITY
 *
 * "50" is not a capacity. Fifty per day and fifty per month are different
 * facts about a cooperative's ability to serve, and this store's one offer
 * carries a period of `month` against a quantity of NULL — so the two columns
 * genuinely vary independently. Snapshotting the quantity alone would preserve
 * a number whose meaning had been left behind.
 *
 * WHY LEAD TIME IS A PAIR
 *
 * The offer model has no scalar lead time. It has `preparation_days_min` and
 * `preparation_days_max`, and the live offer says 1–3 days. Snapshotting one
 * end would silently turn a range into a promise.
 *
 * THE ZERO THAT CANNOT BE TRUSTED, AND IS RECORDED ANYWAY
 *
 * `preparation_days_min`/`max` are NOT NULL with DEFAULT 0 at source, so a
 * cooperative that never filled them in is indistinguishable from one that
 * genuinely prepares same-day. The snapshot records 0 faithfully, because 0 is
 * what the source said and what the operator was shown. Reading that 0 as
 * "same-day delivery" is an interpretation this layer does not make and
 * `isTrustworthyLeadTime()` refuses to license.
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Solidarity\Domain\Assignment;

use Twiza\Solidarity\Domain\Offer\CapacityPeriod;

final class AssignmentTermsSnapshot
{
    public const VERSION = 'p17d2-assignment-terms-snapshot-1.0.0';

    /**
     * The offer columns this snapshot observes.
     *
     * Named here so that the ONE offer read the assignment performs can be
     * checked against the list, rather than the two drifting apart until a
     * snapshot silently starts recording NULL for a column nobody selected.
     *
     * @return string[]
     */
    public static function observedOfferFields(): array
    {
        return [
            'production_capacity_quantity',
            'production_capacity_period',
            'preparation_days_min',
            'preparation_days_max',
        ];
    }

    /**
     * The assignment columns those observations are written to.
     *
     * @return array<string,string> offer field => assignment column
     */
    public static function columnMap(): array
    {
        return [
            'production_capacity_quantity' => 'capacity_quantity_snapshot',
            'production_capacity_period' => 'capacity_period_snapshot',
            'preparation_days_min' => 'preparation_days_min_snapshot',
            'preparation_days_max' => 'preparation_days_max_snapshot',
        ];
    }

    /**
     * Turn one observed offer row into the values to persist.
     *
     * ┌────────────────────────────────────────────────────────────────┐
     * │  ABSENT MEANS NULL. IT NEVER MEANS ZERO.                       │
     * │                                                                │
     * │  A key the offer read did not select, or a column the offer    │
     * │  genuinely left empty, both yield NULL — "nobody observed      │
     * │  this" — rather than a zero that reads as a measured capacity  │
     * │  of none.                                                      │
     * └────────────────────────────────────────────────────────────────┘
     *
     * @param array<string,mixed> $offer the row the assignment decision used
     *
     * @return array{capacity_quantity:int|null,capacity_period:string|null,preparation_days_min:int|null,preparation_days_max:int|null}
     */
    public static function observe(array $offer): array
    {
        return [
            'capacity_quantity' => self::observeInt($offer, 'production_capacity_quantity'),
            'capacity_period' => self::observePeriod($offer),
            'preparation_days_min' => self::observeInt($offer, 'preparation_days_min'),
            'preparation_days_max' => self::observeInt($offer, 'preparation_days_max'),
        ];
    }

    /**
     * A non-negative integer, or null when nothing was observed.
     *
     * A negative value is not a smaller capacity; it is a broken read, and
     * recording it would put an impossible number beyond the reach of every
     * later question. It becomes null — unobserved — which is the truth.
     *
     * @param array<string,mixed> $offer
     */
    private static function observeInt(array $offer, string $field): ?int
    {
        if (!array_key_exists($field, $offer) || $offer[$field] === null || $offer[$field] === '') {
            return null;
        }

        $value = (int) $offer[$field];

        return $value >= 0 ? $value : null;
    }

    /**
     * The capacity period, validated against the governed vocabulary.
     *
     * An unrecognised period is discarded rather than stored: a quantity
     * qualified by a unit nobody defines is less useful than a quantity
     * honestly marked unqualified.
     *
     * @param array<string,mixed> $offer
     */
    private static function observePeriod(array $offer): ?string
    {
        if (!array_key_exists('production_capacity_period', $offer)) {
            return null;
        }

        $period = $offer['production_capacity_period'];

        if ($period === null || $period === '') {
            return null;
        }

        return CapacityPeriod::isValid((string) $period) ? (string) $period : null;
    }

    /**
     * Is the captured capacity readable as a rate?
     *
     * Both halves are needed. A quantity with no period, or a period with no
     * quantity — which is exactly what this store's one offer carries — is
     * not a capacity fact, and must not be reported as one.
     */
    public static function isReadableCapacity(?int $quantity, ?string $period): bool
    {
        return $quantity !== null && $period !== null && CapacityPeriod::isValid($period);
    }

    /**
     * Is the captured lead time a range a reader may rely on?
     *
     * A max below the min is incoherent. And a 0–0 range is refused as
     * TRUSTWORTHY — not discarded, but not presented as a measured same-day
     * capability either, because the source column defaults to 0 and cannot
     * tell an unfilled field from a genuine promise.
     */
    public static function isTrustworthyLeadTime(?int $min, ?int $max): bool
    {
        if ($min === null || $max === null || $max < $min) {
            return false;
        }

        return !($min === 0 && $max === 0);
    }

    /**
     * Was anything observed at all?
     *
     * Distinguishes an assignment recorded before this evidence existed —
     * every column null — from one whose offer simply had little to say.
     */
    public static function isEmpty(
        ?int $capacityQuantity,
        ?string $capacityPeriod,
        ?int $preparationMin,
        ?int $preparationMax
    ): bool {
        return $capacityQuantity === null && $capacityPeriod === null
            && $preparationMin === null && $preparationMax === null;
    }
}
