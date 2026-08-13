<?php
/**
 * TWIZA Solidarity — a synthetic supply offer.
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  CAPACITY IS NOT STOCK (ADR-091), AND THIS CLASS KEEPS THEM IN TWO      │
 * │  SEPARATE FIELDS THAT ARE NEVER ADDED TOGETHER.                        │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * `physicalStock` is units that exist. `declaredCapacity` is what the seller
 * says it could make in a period — planning information, and the module has
 * refused to project it into `stock_available` since P7A. The simulator keeps
 * that refusal literal: `remainingCapacity()` and `physicalStock` are read by
 * different branches of `canServe()` and never summed.
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Solidarity\Simulation\Domain;

use Twiza\Solidarity\Domain\Offer\SupplyMode;

final class SimOffer
{
    /** @var string seller id */
    public $sellerId;

    /** @var string synthetic product id, e.g. `SIM-PRODUCT-2` */
    public $productId;

    /** @var string synthetic category, e.g. `SIM-CAT-RUG` */
    public $category;

    /** @var int */
    public $active = 1;

    /** @var string OfferStatus vocabulary */
    public $status;

    /** @var string OfferEligibility vocabulary */
    public $eligibilityStatus;

    /** @var string SupplyMode vocabulary */
    public $supplyMode;

    /** Units that physically exist. Only meaningful for a stock-backed mode. */
    public $physicalStock = 0;

    /** What the seller says it can produce in the period. PLANNING INFORMATION. */
    public $declaredCapacity = 0;

    /** How much of that the simulation has already committed. */
    public $committedCapacity = 0;

    /** @var int */
    public $leadTimeDaysMin = 0;

    /** @var int */
    public $leadTimeDaysMax = 0;

    /** @var int */
    public $minimumQuantity = 1;

    /** @var int|null */
    public $maximumQuantity = null;

    public function __construct(
        string $sellerId,
        string $productId,
        string $category,
        string $status,
        string $eligibilityStatus,
        string $supplyMode
    ) {
        $this->sellerId = $sellerId;
        $this->productId = $productId;
        $this->category = $category;
        $this->status = $status;
        $this->eligibilityStatus = $eligibilityStatus;
        $this->supplyMode = $supplyMode;
    }

    public function isMadeToOrder(): bool
    {
        return $this->supplyMode === SupplyMode::MADE_TO_ORDER;
    }

    /** Capacity left in the period. NEVER added to physical stock. */
    public function remainingCapacity(): int
    {
        return max(0, $this->declaredCapacity - $this->committedCapacity);
    }

    /**
     * Can this offer serve this quantity right now?
     *
     * Two disjoint branches, and that is the ADR-091 invariant expressed as
     * control flow: a made-to-order offer is limited by capacity and knows
     * nothing about stock; a stock-backed offer is limited by stock and its
     * capacity is irrelevant to the question.
     *
     * @return array{ok: bool, reason: string}
     */
    public function canServe(int $quantity): array
    {
        if ($quantity < $this->minimumQuantity) {
            return ['ok' => false, 'reason' => 'below_minimum_quantity'];
        }

        if ($this->maximumQuantity !== null && $quantity > $this->maximumQuantity) {
            return ['ok' => false, 'reason' => 'above_maximum_quantity'];
        }

        if ($this->isMadeToOrder()) {
            if ($this->remainingCapacity() < $quantity) {
                return ['ok' => false, 'reason' => 'insufficient_capacity'];
            }

            return ['ok' => true, 'reason' => ''];
        }

        if ($this->physicalStock < $quantity) {
            return ['ok' => false, 'reason' => 'insufficient_stock'];
        }

        return ['ok' => true, 'reason' => ''];
    }

    /** Consume, on the correct side of the wall. */
    public function commit(int $quantity): void
    {
        if ($this->isMadeToOrder()) {
            $this->committedCapacity += $quantity;

            return;
        }

        $this->physicalStock -= $quantity;
    }

    public function copy(): self
    {
        $c = new self($this->sellerId, $this->productId, $this->category,
            $this->status, $this->eligibilityStatus, $this->supplyMode);
        $c->active = $this->active;
        $c->physicalStock = $this->physicalStock;
        $c->declaredCapacity = $this->declaredCapacity;
        $c->committedCapacity = $this->committedCapacity;
        $c->leadTimeDaysMin = $this->leadTimeDaysMin;
        $c->leadTimeDaysMax = $this->leadTimeDaysMax;
        $c->minimumQuantity = $this->minimumQuantity;
        $c->maximumQuantity = $this->maximumQuantity;

        return $c;
    }
}
