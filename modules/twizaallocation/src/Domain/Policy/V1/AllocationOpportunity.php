<?php
/**
 * TWIZA Solidarity — one thing to be allocated, in the simulator.
 *
 * `key` is the IMMUTABLE identity the deterministic tie-break hashes. It must
 * be derivable from the opportunity itself (in production: the order-line
 * identity), never from row order, never from the clock, and never from the
 * candidate set — otherwise adding an unrelated candidate would silently
 * re-roll a tie that had already been decided.
 *
 * The customer locality is carried at three administrative levels because
 * P17-B resolves three. Any of them may be null, which is UNKNOWN and never
 * "somewhere else" (owner decision E-D).
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Allocation\Domain\Policy\V1;

final class AllocationOpportunity
{
    /** @var string immutable identity — the hash input, never row order */
    public $key;

    /** @var string */
    public $productId;

    /** @var int */
    public $quantity;

    /** @var string|null */
    public $customerCity;

    /** @var string|null */
    public $customerProvince;

    /** @var string|null */
    public $customerRegion;

    /** @var int simulation clock, seconds */
    public $at;

    /** @var float */
    public $value;

    public function __construct(
        string $key,
        string $productId,
        int $quantity,
        ?string $customerCity,
        ?string $customerProvince,
        ?string $customerRegion,
        int $at = 0,
        float $value = 0.0
    ) {
        if (trim($key) === '') {
            throw new \InvalidArgumentException(
                'An opportunity needs an immutable key: the tie-break hashes it, '
                . 'and an empty one would make every tie hash identically.'
            );
        }

        $this->key = $key;
        $this->productId = $productId;
        $this->quantity = $quantity;
        $this->customerCity = $customerCity;
        $this->customerProvince = $customerProvince;
        $this->customerRegion = $customerRegion;
        $this->at = $at;
        $this->value = $value;
    }
}
