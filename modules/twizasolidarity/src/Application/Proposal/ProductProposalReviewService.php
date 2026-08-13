<?php
/**
 * TWIZA Solidarity — reviewing a proposal, and linking the product by hand.
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  THIS CLASS DOES NOT INSERT INTO `ps_product`. NOTHING IN THIS MODULE  │
 * │  DOES, AND SSP-5 IS NOT WHERE THAT STARTS.                             │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * D1 and ADR-207 settled it with three measured reasons: the module has never
 * written to `ps_product`; the store is live; and every active product sits on
 * a US-DC 6% tax group that a code-created product would silently inherit and
 * then produce arithmetically wrong settlements from. A person creating a
 * product sees the tax field. A script does not.
 *
 * So materialisation here is LINKING. An employee creates or chooses the
 * canonical product in PrestaShop's own catalogue screens, comes back, and
 * names its id. This service verifies the product exists, records who linked
 * it and when, and seeds a DRAFT offer from the accepted terms.
 *
 * WHAT `materialized` DOES NOT MEAN
 *
 * Not an approved offer. Not an eligible one. Not stock, not a publication, not
 * a price a customer will ever see. It means a catalogue product now exists and
 * this proposal is why — and the offer it seeded still has to pass the ordinary
 * independent review, which is the third of the three approvals ADR-205 froze.
 *
 * THE ORDER, INSIDE ONE TRANSACTION
 *
 *   BEGIN → lock the proposal → re-read it → check the state → verify the
 *   product exists → refuse if this cooperative already has an offer for it →
 *   seed the draft offer → close the proposal as `materialized`, guarded by the
 *   state it was locked in → COMMIT, or ROLLBACK everything.
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Solidarity\Application\Proposal;

use Twiza\Solidarity\Application\Access\SspAuditService;
use Twiza\Solidarity\Domain\Access\SspAuditAction;
use Twiza\Solidarity\Domain\Proposal\ProductProposalStatus;
use Twiza\Solidarity\Domain\Proposal\ProductProposalValidator;
use Twiza\Solidarity\Infrastructure\Persistence\ProductProposalRepository;

final class ProductProposalReviewService
{
    /* ── Outcomes. Three decide; three explain why nothing happened. ───── */

    public const OUTCOME_RECORDED = 'recorded';
    public const OUTCOME_ALREADY_DECIDED = 'already_decided';
    public const OUTCOME_INVALID_STATE = 'invalid_state';
    public const OUTCOME_FAILED = 'failed';

    /* ── Refusal reasons ────────────────────────────────────────────────── */

    public const REASON_NOT_FOUND = 'proposal_not_found';
    public const REASON_NO_EMPLOYEE = 'employee_required';
    public const REASON_REASON_REQUIRED = 'reason_required';
    public const REASON_NOT_SUBMITTED = 'proposal_not_in_reviewable_state';
    public const REASON_NOT_APPROVED = 'proposal_not_approved';
    public const REASON_PRODUCT_MISSING = 'catalogue_product_missing';
    public const REASON_OFFER_EXISTS = 'cooperative_already_has_an_offer_for_this_product';
    public const REASON_PRODUCT_TAKEN = 'product_already_materialised_from_another_proposal';
    public const REASON_WRITE_FAILED = 'write_failed';

    /** @var ProductProposalRepository */
    private $repository;

    /** @var SspAuditService */
    private $audit;

    public function __construct(
        ?ProductProposalRepository $repository = null,
        ?SspAuditService $audit = null
    ) {
        $this->repository = $repository ?: new ProductProposalRepository();
        $this->audit = $audit ?: new SspAuditService();
    }

    /* ═══════════════════════════ Review ═══════════════════════════ */

    /**
     * Take a submitted proposal off the queue and start reading it.
     *
     * @return array{outcome: string, reason: string, errors: string[], id: int}
     */
    public function beginReview(int $idProposal, int $idEmployee): array
    {
        return $this->decide($idProposal, $idEmployee,
            ProductProposalStatus::SUBMITTED, ProductProposalStatus::UNDER_REVIEW, '');
    }

    /**
     * Ask the cooperative for changes. A reason is required.
     *
     * @return array{outcome: string, reason: string, errors: string[], id: int}
     */
    public function requestChanges(int $idProposal, int $idEmployee, string $reason): array
    {
        $invalid = ProductProposalValidator::validateReason($reason);

        if ($invalid !== []) {
            return $this->fail(self::OUTCOME_FAILED, self::REASON_REASON_REQUIRED, $idProposal, $invalid);
        }

        return $this->decide($idProposal, $idEmployee,
            ProductProposalStatus::UNDER_REVIEW, ProductProposalStatus::CHANGES_REQUESTED, trim($reason));
    }

    /**
     * TWIZA wants the product.
     *
     * **No catalogue product is created.** The proposal now waits for an
     * employee to link one.
     *
     * @return array{outcome: string, reason: string, errors: string[], id: int}
     */
    public function approve(int $idProposal, int $idEmployee, string $note = ''): array
    {
        return $this->decide($idProposal, $idEmployee,
            ProductProposalStatus::UNDER_REVIEW, ProductProposalStatus::APPROVED, trim($note));
    }

    /**
     * TWIZA does not want the product. A reason is required, and it is what
     * the cooperative reads.
     *
     * @return array{outcome: string, reason: string, errors: string[], id: int}
     */
    public function reject(int $idProposal, int $idEmployee, string $reason): array
    {
        $invalid = ProductProposalValidator::validateReason($reason);

        if ($invalid !== []) {
            return $this->fail(self::OUTCOME_FAILED, self::REASON_REASON_REQUIRED, $idProposal, $invalid);
        }

        return $this->decide($idProposal, $idEmployee,
            ProductProposalStatus::UNDER_REVIEW, ProductProposalStatus::REJECTED, trim($reason));
    }

    /* ═══════════════════════ Materialisation ═══════════════════════ */

    /**
     * Link the canonical product an employee created or chose, and seed the
     * draft offer.
     *
     * `$idProduct` is a deliberate employee choice, typed or picked from a
     * search. Nothing is inferred: two products with similar names are not the
     * same product, and this service never decides that they are.
     *
     * @return array{outcome: string, reason: string, errors: string[], id: int,
     *               id_product: int, id_offer: int}
     */
    public function materialize(int $idProposal, int $idEmployee, int $idProduct): array
    {
        if ($idEmployee <= 0) {
            return $this->materialisationResult(
                $this->fail(self::OUTCOME_FAILED, self::REASON_NO_EMPLOYEE, $idProposal), 0, 0);
        }

        if ($idProduct <= 0) {
            return $this->materialisationResult(
                $this->fail(self::OUTCOME_FAILED, self::REASON_PRODUCT_MISSING, $idProposal), 0, 0);
        }

        $this->repository->begin();

        try {
            $proposal = $this->repository->lockForReview($idProposal);

            if ($proposal === null) {
                $this->repository->rollback();

                return $this->materialisationResult(
                    $this->fail(self::OUTCOME_FAILED, self::REASON_NOT_FOUND, $idProposal), 0, 0);
            }

            $status = (string) $proposal['status'];

            if (!ProductProposalStatus::isMaterializable($status)) {
                $this->repository->rollback();

                /* A proposal already materialised reads differently from one
                   that was never approved, and a reviewer should be told which. */
                $outcome = $status === ProductProposalStatus::MATERIALIZED
                    ? self::OUTCOME_ALREADY_DECIDED
                    : self::OUTCOME_INVALID_STATE;

                return $this->materialisationResult(
                    $this->fail($outcome, self::REASON_NOT_APPROVED, $idProposal),
                    (int) ($proposal['resulting_id_product'] ?? 0),
                    (int) ($proposal['resulting_id_ts_cooperative_product_offer'] ?? 0));
            }

            /* The product must exist NOW. An employee may have typed an id, or
               deleted the product since approving. Read-only either way. */
            if (!$this->repository->catalogueProductExists($idProduct)) {
                $this->repository->rollback();

                return $this->materialisationResult(
                    $this->fail(self::OUTCOME_FAILED, self::REASON_PRODUCT_MISSING, $idProposal), 0, 0);
            }

            $idCooperative = (int) $proposal['id_ts_cooperative'];

            /* ONE OFFER PER COOPERATIVE PER PRODUCT PER COMBINATION (ADR-205).
               If this cooperative already supplies this product, materialising
               here would either duplicate the offer or silently adopt terms
               nobody proposed. It REFUSES and names the offer instead — the
               fail-closed half of the choice, and the one that destroys
               nothing. Whether linking to the existing offer should be allowed
               is an owner decision this phase deliberately does not take. */
            $existing = $this->repository->existingOfferFor($idCooperative, $idProduct);

            if ($existing !== null) {
                $this->repository->rollback();

                return $this->materialisationResult(
                    $this->fail(self::OUTCOME_FAILED, self::REASON_OFFER_EXISTS, $idProposal,
                        ['An offer already exists for this cooperative and product: '
                            . (string) $existing['code'] . '.']), 0, 0);
            }

            /* The draft offer. `draft`, `unchecked`, `active = 0` — written as
               literals by a narrow writer, never copied from anything. */
            $idOffer = $this->repository->seedDraftOffer($proposal, $idProduct);

            if ($idOffer === -1) {
                $this->repository->rollback();

                return $this->materialisationResult(
                    $this->fail(self::OUTCOME_FAILED, self::REASON_OFFER_EXISTS, $idProposal), 0, 0);
            }

            if ($idOffer <= 0) {
                $this->repository->rollback();

                return $this->materialisationResult(
                    $this->fail(self::OUTCOME_FAILED, self::REASON_WRITE_FAILED, $idProposal), 0, 0);
            }

            $closed = $this->repository->transition(
                $idProposal,
                ProductProposalStatus::APPROVED,
                ProductProposalStatus::MATERIALIZED,
                [
                    'resulting_id_product' => $idProduct,
                    'resulting_id_ts_cooperative_product_offer' => $idOffer,
                    'materialized_by_employee' => $idEmployee,
                    'materialized_at' => date('Y-m-d H:i:s'),
                ]
            );

            if (!$closed) {
                /* Somebody materialised it between the lock and here, or the
                   unique index refused a product another proposal already
                   claims. Everything above is rolled back, including the offer
                   — which is why it is one transaction. */
                $this->repository->rollback();

                return $this->materialisationResult(
                    $this->fail(self::OUTCOME_ALREADY_DECIDED, self::REASON_PRODUCT_TAKEN, $idProposal), 0, 0);
            }

            $this->repository->commit();

            $this->audit->recordProposalDecision(SspAuditAction::PROPOSAL_MATERIALIZED,
                $idEmployee, $idCooperative, $idProposal,
                'product ' . $idProduct . ', draft offer ' . $idOffer);

            return [
                'outcome' => self::OUTCOME_RECORDED,
                'reason' => '',
                'errors' => [],
                'id' => $idProposal,
                'id_product' => $idProduct,
                'id_offer' => $idOffer,
            ];
        } catch (\Throwable $e) {
            $this->repository->rollback();

            return $this->materialisationResult(
                $this->fail(self::OUTCOME_FAILED, self::REASON_WRITE_FAILED, $idProposal), 0, 0);
        }
    }

    /* ═══════════════════════════ Reading ═══════════════════════════ */

    /** @return array<int, array<string, mixed>> */
    public function queue(): array
    {
        return $this->repository->queueForReview();
    }

    /** @return array<string, mixed>|null */
    public function find(int $idProposal): ?array
    {
        return $this->repository->findForReview($idProposal);
    }

    /* ═══════════════════════════ Internals ═══════════════════════════ */

    /**
     * One guarded employee transition, in a transaction, locked and re-read.
     *
     * @return array{outcome: string, reason: string, errors: string[], id: int}
     */
    private function decide(
        int $idProposal,
        int $idEmployee,
        string $from,
        string $to,
        string $reason
    ): array {
        if ($idEmployee <= 0) {
            /* No transaction is opened. A decision with nobody behind it is
               the one thing this record exists to make impossible. */
            return $this->fail(self::OUTCOME_FAILED, self::REASON_NO_EMPLOYEE, $idProposal);
        }

        if (!ProductProposalStatus::isEmployeeTransition($from, $to)) {
            return $this->fail(self::OUTCOME_FAILED, self::REASON_NOT_SUBMITTED, $idProposal);
        }

        $this->repository->begin();

        try {
            $proposal = $this->repository->lockForReview($idProposal);

            if ($proposal === null) {
                $this->repository->rollback();

                return $this->fail(self::OUTCOME_FAILED, self::REASON_NOT_FOUND, $idProposal);
            }

            $current = (string) $proposal['status'];

            if ($current !== $from) {
                $this->repository->rollback();

                $outcome = ProductProposalStatus::isTerminal($current)
                    ? self::OUTCOME_ALREADY_DECIDED
                    : self::OUTCOME_INVALID_STATE;

                return $this->fail($outcome, self::REASON_NOT_SUBMITTED, $idProposal);
            }

            $extra = [
                'reviewed_by_employee' => $idEmployee,
                'reviewed_at' => date('Y-m-d H:i:s'),
            ];

            /* `beginReview` carries no reason and must not blank the one a
               previous round left. Everything else replaces it deliberately. */
            if ($reason !== '' || $to !== ProductProposalStatus::UNDER_REVIEW) {
                $extra['review_reason'] = $reason;
            }

            $ok = $this->repository->transition($idProposal, $from, $to, $extra);

            if (!$ok) {
                $this->repository->rollback();

                return $this->fail(self::OUTCOME_ALREADY_DECIDED, self::REASON_NOT_SUBMITTED, $idProposal);
            }

            $this->repository->commit();

            $this->audit->recordProposalDecision(SspAuditAction::PROPOSAL_REVIEWED,
                $idEmployee, (int) $proposal['id_ts_cooperative'], $idProposal, $to);

            return ['outcome' => self::OUTCOME_RECORDED, 'reason' => '', 'errors' => [], 'id' => $idProposal];
        } catch (\Throwable $e) {
            $this->repository->rollback();

            return $this->fail(self::OUTCOME_FAILED, self::REASON_WRITE_FAILED, $idProposal);
        }
    }

    /**
     * @param string[] $errors
     *
     * @return array{outcome: string, reason: string, errors: string[], id: int}
     */
    private function fail(string $outcome, string $reason, int $idProposal, array $errors = []): array
    {
        return ['outcome' => $outcome, 'reason' => $reason, 'errors' => $errors, 'id' => $idProposal];
    }

    /**
     * @param array{outcome: string, reason: string, errors: string[], id: int} $result
     *
     * @return array{outcome: string, reason: string, errors: string[], id: int,
     *               id_product: int, id_offer: int}
     */
    private function materialisationResult(array $result, int $idProduct, int $idOffer): array
    {
        return array_merge($result, ['id_product' => $idProduct, 'id_offer' => $idOffer]);
    }
}
