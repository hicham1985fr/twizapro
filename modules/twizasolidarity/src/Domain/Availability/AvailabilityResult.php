<?php
/**
 * TWIZA Solidarity — the answer, with everything needed to check it.
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  NOT STORED, AND NOT A PROMISE.                                         │
 * │                                                                         │
 * │  P7A computes this and forgets it. There is no availability table, no   │
 * │  cache and no projection — the ledger is the only truth, and a second   │
 * │  copy would eventually disagree with it (ADR-086).                      │
 * │                                                                         │
 * │  It is serialisable so the Back Office can render it and tests can      │
 * │  assert on it, not so it can be persisted.                              │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * Every result carries the policy version that produced it, so a report read
 * next year can still be explained after the rules change.
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Solidarity\Domain\Availability;

use Twiza\Solidarity\Domain\SalesPoint\LocationType;

final class AvailabilityResult
{
    /** @var AvailabilityQuery */
    private $query;

    /** @var string one of AvailabilityStatus */
    private $status;

    /** @var int every unit the ledger holds, wherever and whatever it is */
    private $physicalOnHand;

    /** @var int the units policy V1 would let a shop sell */
    private $sellableCandidate;

    /** @var AvailabilityBreakdown */
    private $breakdown;

    /** @var SupplyOption[] */
    private $supplyOptions;

    /** @var PreparationEstimate|null */
    private $preparation;

    /** @var string when this was computed */
    private $computedAt;

    /** @var string the store date the expiry rule was evaluated against */
    private $evaluatedFor;

    /** @var string[] */
    private $notes;

    /**
     * @param SupplyOption[] $supplyOptions
     * @param string[]       $notes
     */
    public function __construct(
        AvailabilityQuery $query,
        string $status,
        int $physicalOnHand,
        int $sellableCandidate,
        AvailabilityBreakdown $breakdown,
        array $supplyOptions,
        ?PreparationEstimate $preparation,
        string $computedAt,
        string $evaluatedFor,
        array $notes = []
    ) {
        $this->query = $query;
        $this->status = $status;
        $this->physicalOnHand = max(0, $physicalOnHand);
        $this->sellableCandidate = max(0, $sellableCandidate);
        $this->breakdown = $breakdown;
        $this->supplyOptions = $supplyOptions;
        $this->preparation = $preparation;
        $this->computedAt = $computedAt;
        $this->evaluatedFor = $evaluatedFor;
        $this->notes = $notes;
    }

    public function query(): AvailabilityQuery
    {
        return $this->query;
    }

    public function status(): string
    {
        return $this->status;
    }

    public function physicalOnHand(): int
    {
        return $this->physicalOnHand;
    }

    public function sellableCandidate(): int
    {
        return $this->sellableCandidate;
    }

    public function breakdown(): AvailabilityBreakdown
    {
        return $this->breakdown;
    }

    /** @return SupplyOption[] */
    public function supplyOptions(): array
    {
        return $this->supplyOptions;
    }

    public function preparation(): ?PreparationEstimate
    {
        return $this->preparation;
    }

    /** The single instant the whole answer was evaluated at (ADR-100). */
    public function computedAt(): string
    {
        return $this->computedAt;
    }

    /** The store date the expiry rule was applied for. */
    public function evaluationDate(): string
    {
        return $this->evaluatedFor;
    }

    public function policyVersion(): string
    {
        return AvailabilityPolicy::VERSION;
    }

    /* ── the named quantities, so no caller has to know the buckets ── */

    public function quarantinedOnHand(): int
    {
        return $this->breakdown->quantityOfLocationType(LocationType::QUARANTINE);
    }

    public function displayOnHand(): int
    {
        return $this->breakdown->quantityOfLocationType(LocationType::DISPLAY);
    }

    public function damagedOnHand(): int
    {
        return $this->breakdown->quantityOfLocationType(LocationType::DAMAGED);
    }

    public function returnsOnHand(): int
    {
        return $this->breakdown->quantityOfLocationType(LocationType::RETURNS);
    }

    public function generalOnHand(): int
    {
        return $this->breakdown->quantityOfLocationType(LocationType::GENERAL);
    }

    public function receivingOnHand(): int
    {
        return $this->breakdown->quantityOfLocationType(LocationType::RECEIVING);
    }

    /** Physical stock in sellable locations, before the batch rules apply. */
    public function acceptedOnHand(): int
    {
        return $this->breakdown->quantityOfLocationType(LocationType::SELLABLE);
    }

    /** Held back by a batch status rather than by where it is. */
    public function blockedQuantity(): int
    {
        $excluded = $this->breakdown->excludedByReason();

        return (int) ($excluded[AvailabilityReason::BATCH_BLOCKED] ?? 0)
            + (int) ($excluded[AvailabilityReason::BATCH_CLOSED] ?? 0)
            + (int) ($excluded[AvailabilityReason::BATCH_ARCHIVED] ?? 0)
            + (int) ($excluded[AvailabilityReason::BATCH_DRAFT] ?? 0);
    }

    public function expiredQuantity(): int
    {
        return (int) ($this->breakdown->excludedByReason()[AvailabilityReason::BATCH_EXPIRED] ?? 0);
    }

    public function futureSupplyPossible(): bool
    {
        foreach ($this->supplyOptions as $option) {
            if ($option->type() === SupplyOptionType::COOPERATIVE_SUPPLY) {
                return true;
            }
        }

        return false;
    }

    public function madeToOrderPossible(): bool
    {
        foreach ($this->supplyOptions as $option) {
            if ($option->isMadeToOrder()) {
                return true;
            }
        }

        return false;
    }

    /** Does everything add up? A false here means the report is lying. */
    public function reconciles(): bool
    {
        if ($this->sellableCandidate > $this->physicalOnHand) {
            return false;
        }

        return $this->breakdown->reconciles($this->physicalOnHand, $this->sellableCandidate);
    }

    /** @return string[] */
    public function notes(): array
    {
        return $this->notes;
    }

    /**
     * Everything needed to re-check the answer by hand.
     *
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        $options = [];
        foreach ($this->supplyOptions as $option) {
            $options[] = $option->toArray();
        }

        return [
            'policy_version' => $this->policyVersion(),
            'computed_at' => $this->computedAt,
            'evaluated_for_date' => $this->evaluatedFor,
            'query' => $this->query->toArray(),
            'status' => $this->status,
            'requested_quantity' => $this->query->requestedQuantity(),

            'physical_on_hand' => $this->physicalOnHand,
            'accepted_on_hand' => $this->acceptedOnHand(),
            'quarantined_on_hand' => $this->quarantinedOnHand(),
            'display_on_hand' => $this->displayOnHand(),
            'damaged_on_hand' => $this->damagedOnHand(),
            'returns_on_hand' => $this->returnsOnHand(),
            'general_on_hand' => $this->generalOnHand(),
            'receiving_on_hand' => $this->receivingOnHand(),
            'sellable_candidate' => $this->sellableCandidate,
            'blocked_quantity' => $this->blockedQuantity(),
            'expired_quantity' => $this->expiredQuantity(),

            'future_supply_possible' => $this->futureSupplyPossible(),
            'made_to_order_possible' => $this->madeToOrderPossible(),

            'breakdown' => $this->breakdown->toArray(),
            'supply_options' => $options,
            'preparation' => $this->preparation === null ? null : $this->preparation->toArray(),

            'reconciles' => $this->reconciles(),
            'notes' => $this->notes,

            /* Said in the payload itself, so nothing downstream can claim it
               did not know (ADR-094). */
            'is_reservation' => false,
            'is_synchronised_with_prestashop' => false,
            'usable_by_checkout' => false,
        ];
    }
}
