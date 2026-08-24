<?php
/**
 * TWIZA Solidarity — "products from your region", assembled.
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  IT ORDERS A LIST. IT DECIDES NOTHING.                                 │
 * │                                                                        │
 * │  No stock is reserved, no cooperative is chosen, no order is routed.   │
 * │  A customer sees nearer products first and can still buy every other   │
 * │  one on the page.                                                      │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * WHERE THE CUSTOMER'S REGION COMES FROM
 *
 * Their SAVED DELIVERY ADDRESS, through the existing resolver. Measured on
 * this shop: 1 421 of 1 815 customers have one, and every one of the 1 526
 * addresses carries a usable city — so this is the source with the best
 * coverage, the highest accuracy and no consent cost at all.
 *
 * No browser geolocation, no IP lookup. Both were considered and measured:
 * the browser prompt is declined by most people and would yield a position
 * this module cannot compare to anything, and Moroccan IP allocation resolves
 * most addresses to Casablanca or Rabat regardless of where the person is.
 *
 * WHAT AN ABSENT ADDRESS MEANS
 *
 * Nothing bad. The list comes back in its own order, complete. Roughly a
 * fifth of customers have no address, and showing them an unsorted catalogue
 * is a better failure than showing them none.
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Solidarity\Application\Discovery;

use Twiza\Solidarity\Application\Geography\CustomerLocalityResolver;
use Twiza\Solidarity\Domain\Geography\OfferProximity;
use Twiza\Solidarity\Infrastructure\Persistence\PublishableOfferRepository;

final class NearbyOffersView
{
    public const VERSION = 'geo2c-nearby-offers-1.0.0';

    /** @var PublishableOfferRepository */
    private $offers;

    /** @var CustomerLocalityResolver */
    private $resolver;

    public function __construct(
        ?PublishableOfferRepository $offers = null,
        ?CustomerLocalityResolver $resolver = null
    ) {
        $this->offers = $offers ?? new PublishableOfferRepository();
        $this->resolver = $resolver ?? new CustomerLocalityResolver();
    }

    /**
     * Offers ordered for one customer, given the address they already gave us.
     *
     * The address is passed IN rather than looked up here, so the caller
     * decides which of a customer's addresses is the relevant one and this
     * class stays testable without a database.
     *
     * @param array<string,mixed>|null $address a PrestaShop address row, or null
     *
     * @return array{
     *     offers: array<int,array<string,mixed>>,
     *     customer_region: ?int,
     *     locality_source: string,
     *     ordered: bool
     * }
     */
    public function forAddress(?array $address, int $limit = 60): array
    {
        $region = null;
        $source = 'no_address';

        if ($address !== null) {
            $resolution = $this->resolver->resolve($address);

            /* Ambiguity resolves to nothing, exactly as the resolver decided:
               two cities of one name in two regions must not become the first
               row. An unordered list is honest; a wrong region is not. */
            if ($resolution->isResolved() && !$resolution->isAmbiguous()) {
                $region = $resolution->idRegion();
            }

            $source = $resolution->source();
        }

        $rows = $this->offers->publishable($limit);
        $ordered = OfferProximity::order($rows, $region);

        return [
            'offers' => $ordered,
            'customer_region' => $region,
            'locality_source' => $source,
            /* False when nothing could be ordered — so a template can choose
               not to promise "from your region" over a list that is not. */
            'ordered' => $region !== null,
        ];
    }

    /** Does this view ever hide an offer? No — see OfferProximity. */
    public static function hidesDistantOffers(): bool
    {
        return OfferProximity::excludesDistantOffers();
    }
}
