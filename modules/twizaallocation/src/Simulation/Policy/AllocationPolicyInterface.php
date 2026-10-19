<?php
/**
 * TWIZA Solidarity — what an EXPERIMENTAL allocation policy must be able to do.
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  NONE OF THESE IS TWIZA POLICY. They are hypotheses being measured.     │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * A policy receives ONLY sellers the engine has already found eligible and
 * able to serve the demand. It cannot admit a candidate, and it is never
 * shown one it could admit by mistake — eligibility is a filter applied
 * before this interface is reached, not a term inside it.
 *
 * A policy MUST NOT mutate state. History is written by the engine, once, so
 * that "policy forgot to record the allocation" is impossible rather than
 * merely tested for.
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Allocation\Simulation\Policy;

use Twiza\Allocation\Simulation\Domain\SimDemand;
use Twiza\Allocation\Simulation\Domain\SimulationState;

interface AllocationPolicyInterface
{
    public function id(): string;

    public function version(): string;

    /**
     * The experimental parameters this policy used.
     *
     * EXPERIMENTAL. No value here is owner-approved, and the report prints
     * them beside every result so no number can be mistaken for a decision.
     *
     * @return array<string, mixed>
     */
    public function parameters(): array;

    /**
     * Choose among candidates that are ALREADY eligible and ALREADY able to serve.
     *
     * @param array<int, array{seller: string, facts: array<string, mixed>}> $candidates
     *
     * @return array{seller: string, reason: string, tie_break: string}
     */
    public function choose(array $candidates, SimDemand $demand, SimulationState $state): array;
}
