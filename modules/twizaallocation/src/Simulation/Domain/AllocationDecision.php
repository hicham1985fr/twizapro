<?php
/**
 * TWIZA Solidarity — why this seller, and why not the others.
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  P7A's RULE, APPLIED TO SELLERS: every candidate the engine looks at   │
 * │  leaves with a reason. A decision nobody can account for is worse than │
 * │  no decision (ADR-089).                                                │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * A score alone is not an explanation. This record stores the candidate set,
 * every exclusion with its reason, the facts each policy actually used, the
 * policy version and its parameters, and the tie-break that settled it — so
 * the question "why did A get this and not B" is answered from stored evidence
 * rather than by re-running anything.
 *
 * IN MEMORY ONLY. P17-C creates no allocation table; that is a later governed
 * phase.
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Allocation\Simulation\Domain;

final class AllocationDecision
{
    /** @var string */
    public $runId;

    /** @var string */
    public $demandId;

    /** @var string */
    public $policyId;

    /** @var string */
    public $policyVersion;

    /** @var array<string, mixed> the experimental parameters that applied */
    public $parameters;

    /** @var int simulation seconds — never wall clock */
    public $at;

    /**
     * Every candidate considered.
     *
     * @var array<int, array{seller: string, eligible: bool, reason: string, facts: array<string,mixed>}>
     */
    public $candidates = [];

    /** @var string|null null means nobody could serve this demand */
    public $selectedSeller = null;

    /** @var string */
    public $selectionReason = '';

    /** @var string */
    public $tieBreakReason = '';

    /** @var string */
    public $eligibilityPolicyVersion;

    public function __construct(
        string $runId,
        string $demandId,
        string $policyId,
        string $policyVersion,
        array $parameters,
        int $at,
        string $eligibilityPolicyVersion
    ) {
        $this->runId = $runId;
        $this->demandId = $demandId;
        $this->policyId = $policyId;
        $this->policyVersion = $policyVersion;
        $this->parameters = $parameters;
        $this->at = $at;
        $this->eligibilityPolicyVersion = $eligibilityPolicyVersion;
    }

    /** @param array<string, mixed> $facts */
    public function addCandidate(string $sellerId, bool $eligible, string $reason, array $facts = []): void
    {
        $this->candidates[] = [
            'seller' => $sellerId,
            'eligible' => $eligible,
            'reason' => $reason,
            'facts' => $facts,
        ];
    }

    /** @return array<int, string> */
    public function eligibleSellers(): array
    {
        $out = [];

        foreach ($this->candidates as $c) {
            if ($c['eligible']) {
                $out[] = $c['seller'];
            }
        }

        return $out;
    }

    /** @return array<int, array{seller: string, reason: string}> */
    public function exclusions(): array
    {
        $out = [];

        foreach ($this->candidates as $c) {
            if (!$c['eligible']) {
                $out[] = ['seller' => $c['seller'], 'reason' => $c['reason']];
            }
        }

        return $out;
    }

    /** A sentence a seller could actually be shown. */
    public function explain(): string
    {
        if ($this->selectedSeller === null) {
            return sprintf('%s: no eligible seller (%d considered, all excluded).',
                $this->demandId, count($this->candidates));
        }

        $line = sprintf('%s → %s, by %s@%s: %s',
            $this->demandId, $this->selectedSeller, $this->policyId,
            $this->policyVersion, $this->selectionReason);

        if ($this->tieBreakReason !== '') {
            $line .= ' [tie-break: ' . $this->tieBreakReason . ']';
        }

        $ex = $this->exclusions();

        if ($ex !== []) {
            $parts = [];

            foreach ($ex as $e) {
                $parts[] = $e['seller'] . '=' . $e['reason'];
            }

            $line .= ' — excluded: ' . implode(', ', $parts);
        }

        return $line;
    }
}
