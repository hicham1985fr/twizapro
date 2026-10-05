<?php
/**
 * TWIZA Solidarity — ordering cooperative offers by how near they are.
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  PROXIMITY ORDERS. IT NEVER FILTERS.                                   │
 * │                                                                        │
 * │  A customer in Dakhla must still be able to buy from a cooperative in  │
 * │  Casablanca. Hiding distant products would turn a merchandising hint   │
 * │  into a commercial boundary nobody drew, and the customer would never  │
 * │  know what they were not shown.                                        │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * WHY THIS IS NOT `LocalityLadder`
 *
 * The ladder lives in `Simulation\V1` and the P17-C firewall forbids
 * production code from naming that namespace — for good reason: the simulator
 * refuses to run outside the CLI, so a storefront calling it would throw.
 *
 * Duplicating its logic would guarantee the two drift, so this deliberately
 * does something SMALLER rather than something similar. The ladder answers an
 * allocation question across city, province and region. This answers a
 * merchandising question at REGION level only, which is the granularity the
 * owner chose for proximity, and it shares the one thing that must not
 * diverge: `RegionAdjacency`.
 *
 * DISPLAY IS NOT ALLOCATION
 *
 * Nothing here decides who fulfils anything. It orders a list on a page. The
 * allocation policy reads the DELIVERY address and is unaffected by this file
 * — a customer browsing from one city and shipping to another must not have
 * their order routed by where they happened to be sitting.
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Solidarity\Domain\Geography;

use Twiza\Universe\Geography\Domain\RegionAdjacency;
final class OfferProximity
{
    public const VERSION = 'geo2c-offer-proximity-1.0.0';

    /** The customer's own region. */
    public const SAME_REGION = 0;

    /** Neither side could be placed. Not a distance — a refusal to rank. */
    public const UNKNOWN = null;

    /**
     * Borders between a customer and an offer's cooperative.
     *
     * Null when either side is unplaced, or when the adjacency map has not
     * been confirmed. Never a large number standing in for "far", because a
     * caller sorting on it would put the unknown at the bottom as though it
     * had been measured.
     */
    public static function borders(?int $customerRegion, ?int $sellerRegion): ?int
    {
        if (!RegionAdjacency::isSourced()) {
            return self::UNKNOWN;
        }

        return RegionAdjacency::distance($customerRegion, $sellerRegion);
    }

    public static function label(?int $borders): string
    {
        if ($borders === self::UNKNOWN) {
            return 'PROXIMITY_UNKNOWN';
        }

        return $borders === self::SAME_REGION
            ? 'PROXIMITY_SAME_REGION'
            : 'PROXIMITY_' . $borders . '_BORDERS';
    }

    /**
     * Order offers by nearness. Nothing is ever dropped.
     *
     * Offers whose proximity cannot be measured keep their original relative
     * order and go LAST — after every measured distance, because an unplaced
     * cooperative is not "nearby" and claiming otherwise would be the same
     * substitution this module refuses everywhere else. Last is not a
     * penalty: they are still on the page.
     *
     * Ties hold their input order (a stable sort), so a caller that arrived
     * with a deliberate secondary ordering — newest first, say — keeps it
     * within each distance band.
     *
     * @param array<int,array<string,mixed>> $offers each needs 'region' (?int)
     *
     * @return array<int,array<string,mixed>> the same rows, plus 'borders' and 'proximity'
     */
    public static function order(array $offers, ?int $customerRegion): array
    {
        $decorated = [];

        foreach (array_values($offers) as $position => $offer) {
            $region = isset($offer['region']) && $offer['region'] !== null
                ? (int) $offer['region'] : null;
            $borders = self::borders($customerRegion, $region);

            $offer['borders'] = $borders;
            $offer['proximity'] = self::label($borders);

            $decorated[] = [
                'position' => $position,
                /* Unmeasured sorts after every measured distance. PHP_INT_MAX
                   is a SORT KEY and never leaves this function — `borders`
                   stays null on the row the caller receives. */
                'key' => $borders === self::UNKNOWN ? PHP_INT_MAX : $borders,
                'offer' => $offer,
            ];
        }

        usort($decorated, static function (array $a, array $b): int {
            return $a['key'] === $b['key']
                ? $a['position'] <=> $b['position']
                : $a['key'] <=> $b['key'];
        });

        return array_column($decorated, 'offer');
    }

    /* ── the answers that must stay fixed ─────────────────────────────── */

    /**
     * May a distant offer be hidden from the customer?
     *
     * NEVER. Proximity is an ordering hint. Filtering on it would silently
     * shrink the catalogue for people far from where cooperatives happen to
     * be — which, on a marketplace built to widen access, is the exact
     * opposite of the point.
     */
    public static function excludesDistantOffers(): bool
    {
        return false;
    }

    /**
     * Does a customer whose region is unknown still see offers?
     *
     * Yes, in the list's own order. Roughly a fifth of this shop's customers
     * have no address at all, and showing them nothing would be a worse
     * failure than showing them an unsorted list.
     */
    public static function showsOffersWhenCustomerUnplaced(): bool
    {
        return true;
    }

    /**
     * Does anything here influence who fulfils an order?
     *
     * No. Allocation reads the DELIVERY address. Someone browsing in
     * Casablanca and shipping to Oujda must not have their order routed by
     * where they were sitting.
     */
    public static function affectsAllocation(): bool
    {
        return false;
    }
}
