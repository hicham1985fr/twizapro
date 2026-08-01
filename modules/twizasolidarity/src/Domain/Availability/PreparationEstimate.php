<?php
/**
 * TWIZA Solidarity — how long a cooperative says it needs.
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  A PREPARATION ESTIMATE IS NOT A DELIVERY PROMISE.                      │
 * │                                                                         │
 * │  It is the time to make or gather the goods. It contains no carrier, no │
 * │  distance and no date, and every rendering of it says so out loud       │
 * │  (ADR-092b).                                                            │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Solidarity\Domain\Availability;

final class PreparationEstimate
{
    /** @var int */
    private $minDays;

    /** @var int */
    private $maxDays;

    public function __construct(int $minDays, int $maxDays)
    {
        $this->minDays = max(0, $minDays);
        /* A max below the min is a data error, not a negative duration. */
        $this->maxDays = max($this->minDays, max(0, $maxDays));
    }

    public function minDays(): int
    {
        return $this->minDays;
    }

    public function maxDays(): int
    {
        return $this->maxDays;
    }

    /** Widen to cover another estimate — the union, not the average. */
    public function merge(self $other): self
    {
        return new self(
            min($this->minDays, $other->minDays),
            max($this->maxDays, $other->maxDays)
        );
    }

    public function isImmediate(): bool
    {
        return $this->maxDays === 0;
    }

    /**
     * Deliberately says "calendar days" and "delivery time not included".
     *
     * A range with no unit and no disclaimer reads as a delivery date to
     * anyone who is not looking carefully.
     */
    public function describe(): string
    {
        $range = $this->minDays === $this->maxDays
            ? sprintf('%d calendar day%s', $this->minDays, $this->minDays === 1 ? '' : 's')
            : sprintf('%d–%d calendar days', $this->minDays, $this->maxDays);

        return $range . '. Delivery time not included.';
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return [
            'min_days' => $this->minDays,
            'max_days' => $this->maxDays,
            'description' => $this->describe(),
            'is_delivery_promise' => false,
        ];
    }
}
