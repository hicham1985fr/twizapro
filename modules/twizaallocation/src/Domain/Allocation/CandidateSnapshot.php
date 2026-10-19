<?php
/**
 * TWIZA Solidarity — one cooperative's governed facts for one opportunity.
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  THE FAIRNESS IDENTITY IS THE COOPERATIVE.                             │
 * │                                                                        │
 * │  Not the offer, not the batch, not the sales point, not the shipment,  │
 * │  not the employee. A cooperative publishing ten equivalent offers is   │
 * │  ONE candidate, and the collapse happens before any comparison, so     │
 * │  offer count can never become fairness weight.                         │
 * │                                                                        │
 * │  Offer-level evidence is not lost: the offers that established         │
 * │  eligibility are carried, because "which offer made this cooperative   │
 * │  eligible" is a question an audit will ask.                            │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * IMMUTABLE, AND NAMESPACE-NEUTRAL ON PURPOSE
 *
 * Every property is readonly-by-discipline: the constructor is the only
 * writer and there are no setters. P17-E3 receives this and adapts it to
 * whatever the policy consumes.
 *
 * It deliberately does NOT use `Domain\Policy\V1\AllocationCandidate`, even
 * though that is the type the policy eventually wants. The P17-C firewall
 * forbids production code from naming the `Simulation\` namespace, and for a
 * good reason — `SimulationGuard` refuses to run outside the CLI, so a
 * request-path class importing it would throw. The adaptation belongs to E3,
 * which owns orchestration and runs off the request path (ADR-278).
 *
 * FACTS ARE `MeasuredValue`, NOT NUMBERS
 *
 * `Domain\Facts\MeasuredValue` already carries the state a raw int cannot:
 * measured, no observations, no evidence path. Reusing it keeps one
 * vocabulary for measurement across the module instead of inventing a second.
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Allocation\Domain\Allocation;

use Twiza\Solidarity\Domain\Facts\MeasuredValue;

final class CandidateSnapshot
{
    /** @var int the fairness identity */
    private $cooperativeId;

    /** @var int[] every offer that established eligibility — evidence, not weight */
    private $offerIds;

    /** @var bool */
    private $eligible;

    /** @var string[] reason codes, in the order they were decided */
    private $reasons;

    /** @var array<string,MeasuredValue> */
    private $facts;

    /** @var string NATURAL_PRODUCTION or SYNTHETIC_TEST */
    private $provenance;

    /**
     * @param int[]                    $offerIds
     * @param string[]                 $reasons
     * @param array<string,MeasuredValue> $facts
     */
    public function __construct(
        int $cooperativeId,
        array $offerIds,
        bool $eligible,
        array $reasons,
        array $facts,
        string $provenance = CandidateReason::SOURCE_NATURAL
    ) {
        if ($cooperativeId <= 0) {
            throw new \InvalidArgumentException(
                'A candidate without a cooperative has no fairness identity.');
        }

        foreach ($reasons as $reason) {
            if (!CandidateReason::isWellFormed((string) $reason)) {
                throw new \InvalidArgumentException(
                    'Reason codes are namespaced identifiers, never sentences: ' . $reason);
            }
        }

        foreach ($facts as $key => $value) {
            if (!$value instanceof MeasuredValue) {
                throw new \InvalidArgumentException(
                    'Fact "' . $key . '" must be a MeasuredValue. A raw number cannot carry '
                    . 'the difference between measured, unobserved and unmeasurable.');
            }
        }

        $this->cooperativeId = $cooperativeId;
        /* Sorted and deduplicated so two runs over the same marketplace facts
           produce byte-identical evidence regardless of SQL row order. */
        $offerIds = array_values(array_unique(array_map('intval', $offerIds)));
        sort($offerIds);
        $this->offerIds = $offerIds;
        $this->eligible = $eligible;
        $this->reasons = array_values($reasons);
        $this->facts = $facts;
        $this->provenance = $provenance;
    }

    public function cooperativeId(): int
    {
        return $this->cooperativeId;
    }

    /** @return int[] */
    public function offerIds(): array
    {
        return $this->offerIds;
    }

    /**
     * How many offers established eligibility.
     *
     * Reported for audit and explicitly NOT a comparison input: a diagnostic
     * asserts no policy stage reads it, because the day it does, publishing
     * duplicate offers starts paying.
     */
    public function supportingOfferCount(): int
    {
        return count($this->offerIds);
    }

    public function isEligible(): bool
    {
        return $this->eligible;
    }

    /** @return string[] */
    public function reasons(): array
    {
        return $this->reasons;
    }

    public function hasReason(string $code): bool
    {
        return in_array($code, $this->reasons, true);
    }

    /** @return array<string,MeasuredValue> */
    public function facts(): array
    {
        return $this->facts;
    }

    public function fact(string $key): ?MeasuredValue
    {
        return $this->facts[$key] ?? null;
    }

    /**
     * A fact's value, or an exception.
     *
     * ┌──────────────────────────────────────────────────────────────────┐
     * │  THE SNAPSHOT IS STRICTER THAN `MeasuredValue`, ON PURPOSE.      │
     * │                                                                  │
     * │  `MeasuredValue::value()` returns the raw value — null when the   │
     * │  fact was never observed. That is fine where it is used for       │
     * │  display, and dangerous here: null in PHP arithmetic is zero, so  │
     * │  an unobserved allocation count would silently become a measured  │
     * │  zero one line later. That is the `?? 0` defect wearing a         │
     * │  different hat.                                                   │
     * │                                                                  │
     * │  A caller wanting a default must ask `isMeasured()` and decide    │
     * │  deliberately.                                                   │
     * └──────────────────────────────────────────────────────────────────┘
     */
    public function factValue(string $key)
    {
        $fact = $this->fact($key);

        if ($fact === null) {
            throw new \LogicException('No fact loaded for ' . $key);
        }

        if (!$fact->isMeasured()) {
            throw new \LogicException(
                'Fact "' . $key . '" is ' . $fact->state() . ' and has no value. Ask '
                . 'isMeasured() first — substituting one here is the defect this '
                . 'snapshot exists to prevent.');
        }

        return $fact->value();
    }

    public function provenance(): string
    {
        return $this->provenance;
    }

    public function isSynthetic(): bool
    {
        return $this->provenance === CandidateReason::SOURCE_SYNTHETIC;
    }

    /** @return array<string,mixed> */
    public function toArray(): array
    {
        $facts = [];

        foreach ($this->facts as $key => $value) {
            $facts[$key] = ['state' => $value->state(),
                'value' => $value->isMeasured() ? $value->value() : null];
        }

        return [
            'cooperative' => $this->cooperativeId,
            'offers' => $this->offerIds,
            'eligible' => $this->eligible,
            'reasons' => $this->reasons,
            'facts' => $facts,
            'provenance' => $this->provenance,
        ];
    }
}
