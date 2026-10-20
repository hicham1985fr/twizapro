<?php
/**
 * TWIZA Solidarity — what the fair allocator needs to know, and may not read.
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  THE PARTNERS, THEIR OFFERS, THEIR STOCK AND THEIR ASSIGNMENTS ARE     │
 * │  NOT THE ALLOCATOR'S.                                                  │
 * │                                                                        │
 * │  They belong to the partner core. The allocator used to read their     │
 * │  tables directly; it asks now, through this port, so that it can      │
 * │  leave for a module of its own (ADR-343) without taking a single      │
 * │  core table with it.                                                   │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * A provider is returned from the hook `actionTwizaAllocationInputs`
 * (Inputs::HOOK). The partner core answers with CoreAllocationInputs.
 *
 * Every method answers what the core's own query used to answer, row for
 * row: the port moved the questions, it did not change them.
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Allocation\Domain\Allocation\Port;

interface AllocationInputs
{
    /**
     * The offers on one product, demonstration partners excluded (ADR-311),
     * in offer id order — the facts the canonical eligibility rule judges.
     *
     * @return array<int, array<string, mixed>>
     */
    public function offerRows(int $idProduct, int $idAttribute): array;

    /** Units the stock ledger holds for an offer's open batches; NULL = unreadable. */
    public function movementStock(int $idOffer): ?int;

    /** Why a partner may not supply a badge-gated product, or '' (ADR-327 §4). */
    public function supplierRefusal(int $idProduct, int $idCooperative): string;

    /**
     * Which of these partners hold, valid, a badge preferring them for the product.
     *
     * @param int[] $cooperativeIds
     *
     * @return array<int, bool>
     */
    public function badgePreferred(int $idProduct, array $cooperativeIds): array;

    /** @return array{region: ?int, province: ?int, city: ?int} */
    public function cooperativeGeography(int $idCooperative): array;

    /**
     * Governed sellable stock of one partner, per sales point (P17-D8.1).
     *
     * @return array<int, array<string, mixed>>
     */
    public function governedSellable(int $idCooperative, int $idLang): array;

    /**
     * The governed seller facts of several partners.
     *
     * @param int[] $cooperativeIds
     *
     * @return array<int, array<string, mixed>>
     */
    public function sellerFacts(array $cooperativeIds, string $window): array;

    /** @return array<string, mixed>|null the line's active assignment */
    public function activeAssignmentForLine(int $idOrderDetail): ?array;

    /**
     * Write the automatic assignment of one line — the allocator's only write
     * outside its own tables.
     *
     * @return array<string, mixed>
     */
    public function assignAsSystem(int $idOrderDetail, int $idCooperative, int $idOffer, int $quantity): array;

    /** @return array{id_product: int, id_product_attribute: int, fulfilment_execution_mode: ?string}|null */
    public function offerTerms(int $idOffer): ?array;

    /** Lock one partner's stock batches FOR UPDATE, inside the caller's transaction. */
    public function lockCooperativeStock(int $idCooperative): void;

    /** Units of one product already promised by a partner's active assignments. */
    public function owedQuantity(int $idCooperative, int $idProduct, int $idAttribute): int;

    /** @return array<string, int> total, active, automatic, manual — [] when there is no ledger */
    public function assignmentCounts(): array;

    /**
     * The test fixtures among the partners (code TEST-…).
     *
     * @return int[]|null NULL when the partner table is unreadable
     */
    public function testCooperativeIds(): ?array;

    /**
     * Which of these partners exist.
     *
     * @param int[] $cooperativeIds
     *
     * @return int[]|null NULL when the partner table is unreadable
     */
    public function existingCooperativeIds(array $cooperativeIds): ?array;

    /**
     * Every partner a policy may concern — demonstration partners left out,
     * since they are never candidates (ADR-311) — for the factor screen
     * (ADR-344 step 3). Ordered by name.
     *
     * @return array<int, array{id: int, code: string, name: string, kind: string, active: bool}>
     */
    public function partners(int $idLang): array;
}
