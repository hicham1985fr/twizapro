<?php
/**
 * TWIZA Solidarity — what is being asked, and about where.
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  TWO GEOGRAPHIES, NEVER ONE FIELD.                                      │
 * │                                                                         │
 * │  "Made in Fès" and "in stock in Fès" are different questions. A single  │
 * │  `region_id` would silently answer whichever the implementation felt    │
 * │  like, so the query carries `originRegionId` (about the cooperative)    │
 * │  and `availabilitySalesPointId` (about where the goods are), and the    │
 * │  service never lets one stand in for the other (ADR-093).               │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * The query stores nothing and is immutable once built.
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Solidarity\Domain\Availability;

final class AvailabilityQuery
{
    /** @var int the product asked about — the only required dimension */
    private $idProduct;

    /** @var int combination, or 0 meaning "the product as a whole" */
    private $idProductAttribute;

    /** @var int restrict to one sales point, or 0 for all of them */
    private $availabilitySalesPointId;

    /** @var int restrict to one cooperative, or 0 for all */
    private $idCooperative;

    /** @var int where the goods COME FROM, not where they are */
    private $originRegionId;

    /** @var int where the goods COME FROM, not where they are */
    private $originCityId;

    /** @var int how many are wanted; 0 means "just tell me what there is" */
    private $requestedQuantity;

    public function __construct(
        int $idProduct,
        int $idProductAttribute = 0,
        int $availabilitySalesPointId = 0,
        int $idCooperative = 0,
        int $originRegionId = 0,
        int $originCityId = 0,
        int $requestedQuantity = 0
    ) {
        $this->idProduct = max(0, $idProduct);
        /* 0 is the sentinel for "whole product", never NULL: MariaDB treats
           NULLs as distinct in a UNIQUE index, and P4 settled this. */
        $this->idProductAttribute = max(0, $idProductAttribute);
        $this->availabilitySalesPointId = max(0, $availabilitySalesPointId);
        $this->idCooperative = max(0, $idCooperative);
        $this->originRegionId = max(0, $originRegionId);
        $this->originCityId = max(0, $originCityId);
        $this->requestedQuantity = max(0, $requestedQuantity);
    }

    public function idProduct(): int
    {
        return $this->idProduct;
    }

    public function idProductAttribute(): int
    {
        return $this->idProductAttribute;
    }

    /** Is this a question about one combination, or about the whole product? */
    public function isCombinationSpecific(): bool
    {
        return $this->idProductAttribute > 0;
    }

    public function availabilitySalesPointId(): int
    {
        return $this->availabilitySalesPointId;
    }

    public function idCooperative(): int
    {
        return $this->idCooperative;
    }

    public function originRegionId(): int
    {
        return $this->originRegionId;
    }

    public function originCityId(): int
    {
        return $this->originCityId;
    }

    public function requestedQuantity(): int
    {
        return $this->requestedQuantity;
    }

    public function isValid(): bool
    {
        return $this->idProduct > 0;
    }

    /** Does this query restrict by where the goods physically are? */
    public function hasAvailabilityFilter(): bool
    {
        return $this->availabilitySalesPointId > 0;
    }

    /** Does this query restrict by where the goods come from? */
    public function hasOriginFilter(): bool
    {
        return $this->idCooperative > 0 || $this->originRegionId > 0 || $this->originCityId > 0;
    }

    /** @return array<string, int> */
    public function toArray(): array
    {
        return [
            'id_product' => $this->idProduct,
            'id_product_attribute' => $this->idProductAttribute,
            'availability_sales_point_id' => $this->availabilitySalesPointId,
            'id_cooperative' => $this->idCooperative,
            'origin_region_id' => $this->originRegionId,
            'origin_city_id' => $this->originCityId,
            'requested_quantity' => $this->requestedQuantity,
        ];
    }
}
