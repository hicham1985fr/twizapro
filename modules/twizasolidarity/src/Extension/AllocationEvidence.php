<?php
/**
 * TWIZA Solidarity — what the partner core asks the fair allocator.
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  THE OBSERVATION LOG IS NOT THE CORE'S.                                │
 * │                                                                        │
 * │  The seller facts used to read ts_allocation_opportunity and           │
 * │  ts_allocation_candidate directly, and three integrity checks did the  │
 * │  same. Those tables belong to the allocator, which is leaving for a    │
 * │  module of its own (ADR-343): the core asks now, and a core with no    │
 * │  allocator still works — it simply has no observation to report.       │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * A provider is returned from the hook `actionTwizaAllocationEvidence`
 * (Evidence::HOOK). The allocator answers with AllocationEvidenceRepository.
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Solidarity\Extension;

interface AllocationEvidence
{
    /**
     * Every observed candidacy of these partners, joined to its opportunity.
     *
     * @param int[] $cooperativeIds
     *
     * @return array<int, array{id_ts_cooperative: int, is_eligible: int, id_order_detail: int}>
     */
    public function candidacies(array $cooperativeIds): array;

    /**
     * The two regions seen at observation time, per candidacy of these partners.
     *
     * @param int[] $cooperativeIds
     *
     * @return array<int, array{id_ts_cooperative: int, id_order_detail: int,
     *     customer_region_resolved: ?int, snapshot_seller_region: ?int}>
     */
    public function observedRegions(array $cooperativeIds): array;

    /** Rows in the candidate log — the « opportunity_log » evidence source. */
    public function candidateCount(): int;

    /**
     * The allocator's own integrity checks, by group, in the order the
     * diagnostics page has always listed them: `observation` (with the offer
     * checks), `locality` (with the geography checks), `policy`, `simulation`
     * and `shadow`.
     *
     * @return array<int, array{key: string, severity: string, count: int, sample: string, target: string}>
     */
    public function integrity(string $group): array;
}
