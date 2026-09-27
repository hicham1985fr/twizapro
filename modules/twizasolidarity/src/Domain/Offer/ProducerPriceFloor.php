<?php
/**
 * TWIZA Solidarity — the price a producer said it will not go below.
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  ONE SENTENCE FROM `Profils Twiza.xlsx`, AND IT IS A FLOOR:            │
 * │                                                                        │
 * │  « Une tarification par volume peut être prévue SANS DESCENDRE SOUS    │
 * │    LE PRIX MINIMUM ACCEPTÉ PAR L'UNITÉ. »                              │
 * │                                                                        │
 * │  Volume pricing is allowed. The floor is what makes it allowed: a      │
 * │  producer that agreed to a lower unit price for a bigger order has     │
 * │  agreed to a NUMBER, and the system had no way to hold anyone to it.   │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * BCMATH, NOT FLOAT, AND THE COMPARISON IS THE WHOLE POINT
 *
 * `OfferValidator::normalisePrice()` returns a float, which is right for the
 * checks it does — « is this a number », « is it in range ». It is wrong here.
 * `85.10 >= 85.10` is the question a producer would ask, and in binary floating
 * point a value that arrived through two `round()` calls can answer it `false`.
 * `bccomp` on the stored representation answers it the way an invoice does
 * (ADR-159's rule, applied to a comparison rather than to a sum).
 *
 * NO FLOOR IS NOT A FLOOR OF ZERO. A null or empty `minimum_accepted_price`
 * means nobody has stated one, and nothing is refused — 875 of the 915 offers
 * carry a purchase price of 0 today, and inventing a floor for them would
 * refuse every save on a catalogue nobody has priced yet.
 *
 * PURE. No database, no clock, no mutation.
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Solidarity\Domain\Offer;

if (!defined('_PS_VERSION_')) {
    exit;
}

final class ProducerPriceFloor
{
    public const VERSION = 'producer-price-floor-1.0.0';

    /** The same scale as the column and as `SettlementPolicy`. */
    public const SCALE = 6;

    /**
     * Is there a stated floor at all?
     *
     * @param mixed $floor
     */
    public static function isStated($floor): bool
    {
        return $floor !== null && $floor !== '' && is_numeric($floor);
    }

    /**
     * Why this purchase price may not be saved — or '' when it may.
     *
     * Returns '' for an unstated floor, for a non-numeric price (that is
     * `validatePrice()`'s error to report, and reporting it twice would put two
     * messages on one field), and for a price at or above the floor.
     *
     * @param mixed $price
     * @param mixed $floor
     */
    public static function refuse($price, $floor): string
    {
        if (!self::isStated($floor) || !is_numeric($price)) {
            return '';
        }

        $priceText = self::normalise($price);
        $floorText = self::normalise($floor);

        /* At the floor is allowed. « sans descendre SOUS » — below, not at. */
        if (bccomp($priceText, $floorText, self::SCALE) >= 0) {
            return '';
        }

        return sprintf(
            'This purchase price (%s) is below the minimum this producer accepts (%s).'
            . ' Volume pricing is allowed down to that figure and no further.',
            self::trim($priceText),
            self::trim($floorText)
        );
    }

    /**
     * A floor that a negative number would make meaningless.
     *
     * @param mixed $floor
     *
     * @return string[]
     */
    public static function validateFloor($floor): array
    {
        if (!self::isStated($floor)) {
            return [];   /* unstated is the normal case */
        }

        if (bccomp(self::normalise($floor), '0', self::SCALE) < 0) {
            return ['The minimum accepted price cannot be negative.'];
        }

        return [];
    }

    /**
     * Exact decimal text at the column's scale, from whatever arrived.
     *
     * ┌────────────────────────────────────────────────────────────────────┐
     * │  THE FIRST VERSION OF THIS METHOD MADE `bccomp` DECORATIVE.         │
     * │                                                                    │
     * │  It read `number_format((float) $value, 6)`, so both operands went  │
     * │  through a binary float BEFORE the exact comparison. Every pair then │
     * │  collapsed identically and `bccomp` could not disagree with `>=` on  │
     * │  any input — which a mutation proved by swapping the comparison for  │
     * │  a float operator and surviving the whole suite.                    │
     * │                                                                    │
     * │  `12345678901234.999999` is inside DECIMAL(20,6) and outside a       │
     * │  double: the cast returned `12345678901235.000000`, six millionths   │
     * │  of a dirham ABOVE a floor the price was below. `bcadd($v, '0', 6)`  │
     * │  pads and truncates the DIGITS instead, and never converts.         │
     * └────────────────────────────────────────────────────────────────────┘
     *
     * A float or int argument is still converted — there is nothing else to do
     * with one — but a value that arrived as a decimal string, which is how the
     * column and every form field deliver it, keeps every digit it came with.
     *
     * @param mixed $value
     */
    public static function normalise($value): string
    {
        if (!is_numeric($value)) {
            return '0.' . str_repeat('0', self::SCALE);
        }

        /* A decimal string, kept as digits. `bcadd` with '0' is the idiom for
           « re-scale without converting »: it parses base ten and pads or
           truncates to the scale asked for. */
        if (is_string($value) && preg_match('~^\s*[+-]?\d*(\.\d*)?\s*$~', $value) === 1) {
            return bcadd(trim($value), '0', self::SCALE);
        }

        /* Scientific notation, an int, or a float: there is no decimal text to
           preserve, so a conversion loses nothing that was ever there. */
        return number_format((float) $value, self::SCALE, '.', '');
    }

    /** For a message a human reads: 85.100000 → 85.10, 85.000000 → 85. */
    public static function trim(string $decimal): string
    {
        if (strpos($decimal, '.') === false) {
            return $decimal;
        }

        return rtrim(rtrim($decimal, '0'), '.');
    }
}
