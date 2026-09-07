<?php
/**
 * TWIZA Solidarity — everything the cooperative space is allowed to say.
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  IT TAKES A RESOLVED CONTEXT, NOT AN IDENTIFIER.                        │
 * │                                                                         │
 * │  `build(CooperativeContext $context)` — there is no overload that takes │
 * │  an int, so no caller can pass one that came from a request. A refused  │
 * │  context returns an empty view, not an exception and not a partial one. │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * THE SHAPE THE BRIEF ASKED FOR: context → scoped query → result. Never
 * request id → repository → controller checks afterwards.
 *
 * DATA MINIMISATION IS DECIDED HERE, ONCE
 *
 * The template renders what this returns and nothing else, so "what may a
 * cooperative see" is one file rather than a habit spread over markup. Every
 * field is classified in `SSP2_PRIVACY.md`; the ones that are not here are the
 * answer to that question, not an oversight.
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Solidarity\Application\Access;

use Twiza\Solidarity\Domain\Offer\OfferLeadTime;
use Twiza\Solidarity\Domain\Access\CooperativeAccessPolicy;
use Twiza\Solidarity\Domain\Assignment\AssignmentStatus;
use Twiza\Solidarity\Domain\Access\CooperativeContext;
use Twiza\Solidarity\Domain\Access\OwnedResource;
use Twiza\Solidarity\Domain\Offer\OfferStatus;
use Twiza\Solidarity\Domain\Offer\OfferRevisionStatus;
use Twiza\Solidarity\Domain\Offer\OfferRevisionValidator;
use Twiza\Solidarity\Domain\Offer\OfferSupplyEligibility;
use Twiza\Solidarity\Domain\Offer\OfferTermsFingerprint;
use Twiza\Solidarity\Infrastructure\Persistence\CooperativeSpaceRepository;

final class CooperativeSpaceReadModel
{
    /** @var CooperativeSpaceRepository */
    private $repository;

    /** @var \Twiza\Solidarity\Application\Offer\CooperativeOfferRevisionService|null */
    private $revisions;

    /** @var \Twiza\Solidarity\Application\Proposal\CooperativeProductProposalService|null */
    private $proposals;

    /** @var \Twiza\Solidarity\Application\Shipment\CooperativeDispatchService|null */
    private $dispatches;

    /** @var \Twiza\Solidarity\Application\Inventory\CooperativeInventoryView|null */
    private $inventory;

    public function __construct(
        ?CooperativeSpaceRepository $repository = null,
        ?\Twiza\Solidarity\Application\Offer\CooperativeOfferRevisionService $revisions = null,
        ?\Twiza\Solidarity\Application\Proposal\CooperativeProductProposalService $proposals = null,
        ?\Twiza\Solidarity\Application\Shipment\CooperativeDispatchService $dispatches = null,
        ?\Twiza\Solidarity\Application\Inventory\CooperativeInventoryView $inventory = null
    ) {
        $this->repository = $repository ?: new CooperativeSpaceRepository();

        /* Left null in the dependency-free test suite. A view with no revision
           service shows no revision section rather than failing to render —
           the same reasoning that makes an unresolved context render a refusal
           instead of half a page. */
        $this->revisions = $revisions;

        /* SSP-5. Null in the dependency-free suite, exactly like the
           revision service: a view with no proposal service shows no
           proposal section rather than failing to render. */
        $this->proposals = $proposals;

        /* P17-D7.1. Null in the dependency-free suite for the same reason
           as the two above: a view with no dispatch service shows no
           dispatch section rather than failing to render. */
        $this->dispatches = $dispatches;

        /* P17-D8, null-safe like the three above. */
        $this->inventory = $inventory;
    }

    /**
     * The whole read-only view, or an empty one.
     *
     * @return array<string, mixed>
     */
    public function build(CooperativeContext $context, int $idLang): array
    {
        /* The policy decides, not this class. Asking it keeps one answer to
           "may this actor look at this", even when the answer is obvious. */
        $mayReadProfile = CooperativeAccessPolicy::mayRead(
            $context, OwnedResource::COOPERATIVE, $context->idCooperative());

        if (!$context->isGranted() || !$mayReadProfile['allowed']) {
            return self::empty();
        }

        $id = CooperativeAccessPolicy::scopeValue($context);

        if ($id < 1) {
            return self::empty();
        }

        $profile = $this->repository->profile($id, $idLang);

        if ($profile === null) {
            /* The context resolved but the cooperative is gone. Fail closed and
               say nothing rather than render half a page. */
            return self::empty();
        }

        $offers = $this->repository->offers($id, $idLang);

        return [
            'granted' => true,
            'identity' => $this->identity($profile),
            'membership' => [
                'role' => $context->role(),
                'is_owner' => $context->isOwner(),
            ],
            'offers' => $this->offerView($offers, $context),
            'stock' => $this->repository->stockSummary($id),
            'team' => $this->repository->teamSummary($id),
            'proposals' => $this->proposalView($context),
            'dispatches' => $this->dispatchView($context, $idLang),
            'inventory' => $this->inventoryView($context, $idLang),
            'orders' => $this->orderView($context, $idLang),
            'capabilities' => self::capabilities(),
        ];
    }


    /**
     * What this cooperative physically has at TWIZA, and what is on its way.
     *
     * ┌────────────────────────────────────────────────────────────────┐
     * │  `stock` (SSP-2) AND `inventory` (P17-D8) BOTH EXIST HERE.     │
     * │                                                                │
     * │  The older one is a three-number summary of the whole          │
     * │  cooperative. This one breaks the same ledger down by product  │
     * │  and by sales point and adds the in-transit column. Neither is │
     * │  a stored balance and neither can drift from the other —       │
     * │  they are two readings of the same movements.                  │
     * └────────────────────────────────────────────────────────────────┘
     *
     * @return array<string, mixed>
     */
    private function inventoryView(CooperativeContext $context, int $idLang): array
    {
        if ($this->inventory === null) {
            return \Twiza\Solidarity\Application\Inventory\CooperativeInventoryView::empty();
        }

        return $this->inventory->build($context, $idLang);
    }

    /**
     * The cooperative's own dispatches toward TWIZA, and nobody else's.
     *
     * ┌────────────────────────────────────────────────────────────────┐
     * │  DECLARED IS NOT RECEIVED.                                     │
     * │                                                                │
     * │  These rows say what the cooperative asserted it sent. None of │
     * │  it is TWIZA inventory until a receiving session commits it,   │
     * │  so this view never adds the units to a stock figure and never │
     * │  calls them available (P17-D7 §16).                            │
     * └────────────────────────────────────────────────────────────────┘
     *
     * @return array<string, mixed>
     */
    private function dispatchView(CooperativeContext $context, int $idLang): array
    {
        if ($this->dispatches === null) {
            return ['available' => false, 'may_declare' => false, 'rows' => [], 'count' => 0];
        }

        /* The tenant predicate lives in the service, which filters in SQL.
           Nothing global is fetched and narrowed here. */
        $rows = $this->dispatches->own($context, $idLang);

        return [
            'available' => true,
            'may_declare' => $this->dispatches->mayDeclare($context),
            'rows' => $rows,
            'count' => count($rows),
        ];
    }

    /**
     * The cooperative's own product proposals (SSP-5).
     *
     * Scoped by the service, which asks the policy first. A cooperative sees
     * its own and learns nothing about anybody else's — not their contents,
     * not their names, and not their number.
     *
     * @return array<string, mixed>
     */
    private function proposalView(CooperativeContext $context): array
    {
        $empty = ['total' => 0, 'open' => 0, 'lines' => [], 'may_create' => false];

        if ($this->proposals === null) {
            return $empty;
        }

        $labels = \Twiza\Solidarity\Domain\Proposal\ProductProposalStatus::labels();
        $lines = [];
        $open = 0;

        foreach ($this->proposals->listOwn($context) as $row) {
            $status = (string) $row['status'];
            $terminal = \Twiza\Solidarity\Domain\Proposal\ProductProposalStatus::isTerminal($status);

            if (!$terminal) {
                ++$open;
            }

            $lines[] = [
                'id' => (int) $row['id_ts_product_proposal'],
                'code' => (string) $row['code'],
                'name' => (string) $row['proposed_name'],
                'description' => (string) ($row['proposed_description'] ?? ''),
                'category_hint' => (string) ($row['proposed_category_hint'] ?? ''),
                'reference' => (string) ($row['cooperative_reference'] ?? ''),
                'price' => (float) $row['requested_purchase_price'],
                'currency' => (string) $row['currency_iso'],
                'preparation_days_min' => OfferLeadTime::toStorage($row['preparation_days_min'] ?? null),
                'preparation_days_max' => OfferLeadTime::toStorage($row['preparation_days_max'] ?? null),
                'capacity_quantity' => $row['production_capacity_quantity'] === null
                    ? null : (int) $row['production_capacity_quantity'],
                'capacity_period' => (string) ($row['production_capacity_period'] ?? ''),
                'supply_mode' => (string) $row['default_supply_mode'],
                'status' => $status,
                'status_label' => $labels[$status] ?? $status,
                'is_terminal' => $terminal,
                /* TWIZA's reason, which the cooperative reads. WHICH employee
                   decided is not shown — that is TWIZA's internal record. */
                'review_reason' => (string) ($row['review_reason'] ?? ''),
                'materialized' => $status === \Twiza\Solidarity\Domain\Proposal\ProductProposalStatus::MATERIALIZED,
                'resulting_offer' => $row['resulting_id_ts_cooperative_product_offer'] === null
                    ? 0 : (int) $row['resulting_id_ts_cooperative_product_offer'],
                'submitted_at' => (string) ($row['submitted_at'] ?? ''),
                'may' => $this->proposals->capabilities($context, $row),
            ];
        }

        return [
            'total' => count($lines),
            'open' => $open,
            'lines' => $lines,
            'may_create' => $this->proposals->capabilities($context, null)['create'],
        ];
    }

    /* ═══════════════════════ Sections ═══════════════════════ */

    /**
     * @param array<string, mixed> $profile
     *
     * @return array<string, mixed>
     */
    private function identity(array $profile): array
    {
        $display = (string) ($profile['display_name'] ?? '');

        return [
            'code' => (string) $profile['code'],
            'name' => $display !== '' ? $display : (string) $profile['display_name_fallback'],
            'legal_name' => (string) $profile['legal_name'],
            'region' => (string) ($profile['region_name'] ?? ''),
            'province' => (string) ($profile['province_name'] ?? ''),
            'city' => (string) ($profile['city_name'] ?? ''),
            'status' => (string) $profile['status'],
            'verification_status' => (string) $profile['verification_status'],
            'active' => (int) $profile['active'] === 1,
            'member_since' => (string) $profile['created_at'],
        ];
    }

    /**
     * @param array<int, array<string, mixed>> $rows
     *
     * @return array<string, mixed>
     */
    private function offerView(array $rows, ?CooperativeContext $context = null): array
    {
        $byStatus = array_fill_keys(OfferStatus::all(), 0);
        $lines = [];
        $supplyReady = 0;

        foreach ($rows as $row) {
            $status = (string) $row['status'];

            if (array_key_exists($status, $byStatus)) {
                ++$byStatus[$status];
            }

            /* Two DIFFERENT claims, kept apart on purpose.

               `status` / `eligibility_status` are what TWIZA has RECORDED.
               `supply_ready` is whether this offer could actually serve a
               customer right now.

               SSP-2 answered the second question here, privately, because the
               domain did not answer it at all. SSP-3A made it a domain policy,
               so this now ASKS rather than decides — and a cooperative sees
               exactly what availability and replenishment see, by construction
               rather than by two people keeping two conditions in step
               (ADR-208). */
            $decision = OfferSupplyEligibility::decide($row);
            $ready = $decision['eligible'];
            $productActive = $decision['reason'] !== OfferSupplyEligibility::REASON_PRODUCT_INACTIVE;

            if ($ready) {
                ++$supplyReady;
            }

            $lines[] = [
                /* The offer id. A form needs to name which offer it is
                   proposing terms for — and the id arriving back from that
                   form names a candidate row, never a tenant: the service
                   re-scopes it against the session's cooperative. */
                'id' => (int) $row['id_ts_cooperative_product_offer'],
                'code' => (string) $row['code'],
                'product_name' => (string) ($row['product_name'] ?? ''),
                'product_missing' => $row['product_name'] === null,
                'product_withdrawn' => !$productActive,
                'purchase_price' => (float) $row['purchase_price'],
                'currency' => (string) $row['currency_iso'],
                'supply_mode' => (string) $row['default_supply_mode'],
                'minimum_quantity' => (int) $row['minimum_quantity'],
                'maximum_quantity' => $row['maximum_quantity'] === null
                    ? null : (int) $row['maximum_quantity'],
                'preparation_days_min' => OfferLeadTime::toStorage($row['preparation_days_min'] ?? null),
                'preparation_days_max' => OfferLeadTime::toStorage($row['preparation_days_max'] ?? null),
                'capacity_quantity' => $row['production_capacity_quantity'] === null
                    ? null : (int) $row['production_capacity_quantity'],
                'capacity_period' => (string) ($row['production_capacity_period'] ?? ''),
                'status' => $status,
                'eligibility_status' => (string) $row['eligibility_status'],
                'active' => (int) $row['active'] === 1,
                'supply_ready' => $ready,
                'updated_at' => (string) $row['updated_at'],

                /* SSP-3B. Two SEPARATE claims on one line, never merged: the
                   values above are what TWIZA approved and what is supplying
                   right now; the block below is what the cooperative has
                   asked for and nobody has agreed to yet. */
                'revision' => $this->revisionView($context, $row),

                /* SSP-4. What TWIZA decided about the last proposal, once the
                   pending block has gone. A page that fell silent at the
                   moment the answer arrived would be the worst version of
                   this feature. */
                'last_decision' => $this->lastDecisionView($context, $row),

                'may' => $this->revisionCapabilities($context, $row),
            ];
        }

        $pending = 0;

        foreach ($lines as $line) {
            if ($line['revision'] !== null) {
                ++$pending;
            }
        }

        return [
            'total' => count($lines),
            'by_status' => $byStatus,
            'supply_ready' => $supplyReady,
            'pending_revisions' => $pending,
            'lines' => $lines,
        ];
    }

    /**
     * The pending proposal for one offer, or null.
     *
     * Everything here is labelled as PROPOSED. There is deliberately no shape
     * in which a proposed number can be read as an operational one — a
     * cooperative that misreads which price is in force has been misinformed
     * by the interface, not by itself.
     *
     * @param array<string, mixed> $row
     *
     * @return array<string, mixed>|null
     */
    private function revisionView(?CooperativeContext $context, array $row): ?array
    {
        if ($this->revisions === null || $context === null) {
            return null;
        }

        $revision = $this->revisions->pendingFor(
            $context, (int) $row['id_ts_cooperative_product_offer']);

        if ($revision === null) {
            return null;
        }

        $status = (string) $revision['revision_status'];
        $labels = OfferRevisionStatus::labels();

        /* Whether the offer has moved since this proposal was drafted. A fact
           for the cooperative to see, not a decision — SSP-4 recomputes the
           fingerprint under lock and decides. */
        $stale = !OfferTermsFingerprint::matches(
            (string) $revision['base_fingerprint'],
            OfferTermsFingerprint::of(OfferTermsFingerprint::extract($row)));

        return [
            'id' => (int) $revision['id_ts_offer_revision'],
            'code' => (string) $revision['code'],
            'status' => $status,
            'status_label' => $labels[$status] ?? $status,
            'is_draft' => $status === OfferRevisionStatus::DRAFT,
            'is_submitted' => $status === OfferRevisionStatus::SUBMITTED,
            'proposed' => OfferTermsFingerprint::extract($revision),
            'changed_fields' => OfferRevisionValidator::changedFields($row, $revision),
            'base_moved' => $stale,
            'submitted_at' => $revision['submitted_at'] === null
                ? '' : (string) $revision['submitted_at'],
            'created_at' => (string) $revision['created_at'],
        ];
    }

    /**
     * TWIZA's answer to the last proposal, as the cooperative may read it.
     *
     * The decision reason is shown — a rejection the cooperative cannot read
     * is a support ticket. `decided_by_employee` is NOT: which employee decided
     * is TWIZA's internal record, and the cooperative's business is the answer
     * and the reason for it.
     *
     * @param array<string, mixed> $row
     *
     * @return array<string, mixed>|null
     */
    private function lastDecisionView(?CooperativeContext $context, array $row): ?array
    {
        if ($this->revisions === null || $context === null) {
            return null;
        }

        $decided = $this->revisions->lastDecidedFor(
            $context, (int) $row['id_ts_cooperative_product_offer']);

        if ($decided === null) {
            return null;
        }

        $status = (string) $decided['revision_status'];
        $labels = OfferRevisionStatus::labels();

        return [
            'code' => (string) $decided['code'],
            'status' => $status,
            'status_label' => $labels[$status] ?? $status,
            'is_approved' => $status === OfferRevisionStatus::APPROVED,
            'is_rejected' => $status === OfferRevisionStatus::REJECTED,
            'is_conflict' => $status === OfferRevisionStatus::CONFLICT,
            'is_withdrawn' => $status === OfferRevisionStatus::WITHDRAWN,
            'reason' => (string) ($decided['decision_reason'] ?? ''),
            'decided_at' => $decided['decided_at'] === null ? '' : (string) $decided['decided_at'],
            'proposed' => OfferTermsFingerprint::extract($decided),
        ];
    }

    /**
     * What this actor may do to this offer's revision, asked of the policy.
     *
     * The template renders a control only where the command behind it would
     * succeed. SSP-2's rule holds: an action the user cannot take is not shown
     * as a disabled promise.
     *
     * @param array<string, mixed> $row
     *
     * @return array<string, bool>
     */
    private function revisionCapabilities(?CooperativeContext $context, array $row): array
    {
        $none = ['create' => false, 'edit' => false, 'submit' => false, 'withdraw' => false];

        if ($this->revisions === null || $context === null) {
            return $none;
        }

        /* Only an approved offer has operational terms worth revising, and the
           service refuses anything else — so the interface must not offer it. */
        if (!OfferRevisionValidator::offerAcceptsRevisions($row)) {
            return $none;
        }

        return $this->revisions->capabilities(
            $context,
            $this->revisions->pendingFor($context, (int) $row['id_ts_cooperative_product_offer'])
        );
    }

    /**
     * What this space can and cannot do yet, stated rather than implied.
     *
     * A greyed-out button is a promise; a sentence is a fact. SSP-2 ships
     * sentences, and the phase that ships the capability replaces the sentence
     * with the control.
     *
     * @return array<int, array{key: string, available: bool, phase: string}>
     */
    public static function capabilities(): array
    {
        return [
            ['key' => 'view_profile', 'available' => true, 'phase' => 'SSP-2'],
            ['key' => 'view_offers', 'available' => true, 'phase' => 'SSP-2'],
            ['key' => 'propose_offer_terms', 'available' => true, 'phase' => 'SSP-3B'],
            ['key' => 'twiza_reviews_proposals', 'available' => false, 'phase' => 'SSP-4'],
            ['key' => 'propose_products', 'available' => true, 'phase' => 'SSP-5'],
            ['key' => 'view_orders', 'available' => false, 'phase' => 'SSP-6'],
            ['key' => 'view_earnings', 'available' => false, 'phase' => 'SSP-7'],
        ];
    }

    /**
     * The supply requests TWIZA has placed with this cooperative.
     *
     * ┌────────────────────────────────────────────────────────────────────┐
     * │  A REQUEST TO SUPPLY, NOT A CUSTOMER'S ORDER.                      │
     * │                                                                    │
     * │  Under `twiza_stock` the cooperative never ships to a buyer: the    │
     * │  goods go to a TWIZA sales point and TWIZA fulfils from there. So   │
     * │  what belongs on this page is what was asked of THEM — a product,  │
     * │  a quantity, the terms agreed at the time — and nothing about who   │
     * │  is waiting for it. The repository selects no buyer column and no   │
     * │  order identifier (SSP2_PRIVACY.md §2 and §3).                     │
     * │                                                                    │
     * │  The terms shown are the snapshot taken when the line was assigned. │
     * │  Showing today's offer instead would quietly restate what was       │
     * │  agreed (P17-D2).                                                   │
     * └────────────────────────────────────────────────────────────────────┘
     *
     * @return array<string, mixed>
     */
    private function orderView(CooperativeContext $context, int $idLang): array
    {
        $id = CooperativeAccessPolicy::scopeValue($context);

        if ($id < 1) {
            return ['available' => false, 'open' => 0, 'lines' => []];
        }

        $lines = [];

        foreach ($this->repository->assignedOrderLines($id, $idLang) as $row) {
            $status = (string) $row['assignment_status'];

            $lines[] = [
                'reference' => (string) $row['reference'],
                'product' => (string) ($row['product_name'] ?? ''),
                'offer_code' => (string) ($row['offer_code'] ?? ''),
                'quantity' => (int) $row['assigned_quantity'],
                'price' => (float) $row['purchase_price_snapshot'],
                'currency' => (string) $row['currency_iso_snapshot'],
                'lead_min' => $row['preparation_days_min_snapshot'] === null
                    ? null : (int) $row['preparation_days_min_snapshot'],
                'lead_max' => $row['preparation_days_max_snapshot'] === null
                    ? null : (int) $row['preparation_days_max_snapshot'],
                'status' => $status,
                /* The two questions a cooperative actually asks of this list:
                   is this one still mine to make, and is it finished. */
                'is_open' => AssignmentStatus::isActive($status),
                'is_done' => $status === AssignmentStatus::FULFILLED,
                'requested_at' => (string) $row['created_at'],
            ];
        }

        $open = 0;

        foreach ($lines as $line) {
            if ($line['is_open']) {
                ++$open;
            }
        }

        return [
            'available' => true,
            'open' => $open,
            'lines' => $lines,
        ];
    }
    /** @return array<string, mixed> */
    private static function empty(): array
    {
        return [
            'granted' => false,
            'identity' => [],
            'membership' => [],
            'offers' => ['total' => 0, 'by_status' => [], 'supply_ready' => 0,
                'pending_revisions' => 0, 'lines' => []],
            'stock' => ['units' => 0, 'batches' => 0, 'locations' => 0],
            'team' => ['total' => 0, 'owners' => 0, 'operators' => 0],
            'proposals' => ['total' => 0, 'open' => 0, 'lines' => [], 'may_create' => false],
            'orders' => ['available' => false, 'open' => 0, 'lines' => []],
            'capabilities' => self::capabilities(),
        ];
    }
}
