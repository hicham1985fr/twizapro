<?php
/**
 * TWIZA Solidarity — one unit of synthetic customer demand.
 *
 * NOT a PrestaShop Cart, Order or OrderDetail. The simulator never constructs
 * one, which is what makes "thousands of allocations" a distribution rather
 * than a database.
 *
 * The grain is an ORDER LINE, the grain the architecture review recommended
 * and the grain the real downstream chain already uses.
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Solidarity\Simulation\Domain;

final class SimDemand
{
    /** @var string e.g. `SIM-DEMAND-000417` */
    public $id;

    /** @var string */
    public $productId;

    /** @var int */
    public $quantity;

    /** @var string abstract customer region */
    public $customerRegion;

    /** @var int simulation seconds */
    public $at;

    /** Economic value of the line — kept separate from quantity, per scenario F. */
    public $value;

    /** Optional grouping id, so a future phase can ask about splitting one order. */
    public $orderGroupId;

    public function __construct(
        string $id,
        string $productId,
        int $quantity,
        string $customerRegion,
        int $at,
        float $value,
        ?string $orderGroupId = null
    ) {
        $this->id = $id;
        $this->productId = $productId;
        $this->quantity = $quantity;
        $this->customerRegion = $customerRegion;
        $this->at = $at;
        $this->value = $value;
        $this->orderGroupId = $orderGroupId;
    }
}
