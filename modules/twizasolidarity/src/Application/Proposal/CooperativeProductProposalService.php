<?php
/**
 * TWIZA Solidarity — what a cooperative may do with a product proposal.
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  THE COOPERATIVE DESCRIBES. TWIZA DECIDES. AN EMPLOYEE MATERIALISES.   │
 * │                                                                         │
 * │  Nothing here approves, rejects or links a catalogue product. Those    │
 * │  are `ProductProposalReviewService`, employee-side, and this class     │
 * │  cannot reach it (ADR-207, ADR-221).                                   │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * FOUR THINGS EVERY COMMAND DOES, IN THIS ORDER
 *
 *   1. resolve the tenant from the SESSION — never from the request;
 *   2. load the row and prove the tenant owns it;
 *   3. ask the policy whether this ROLE may take this ACTION on it;
 *   4. audit the outcome, granted or refused.
 *
 * Step 2 before step 3, as SSP-3B established: a refusal on somebody else's
 * row must say "not found", or the reason itself confirms it exists.
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Solidarity\Application\Proposal;

use Twiza\Solidarity\Application\Access\SspAuditService;
use Twiza\Solidarity\Domain\Access\CooperativeAccessPolicy;
use Twiza\Solidarity\Domain\Access\CooperativeAction;
use Twiza\Solidarity\Domain\Access\CooperativeContext;
use Twiza\Solidarity\Domain\Access\OwnedResource;
use Twiza\Solidarity\Domain\Access\SspAuditAction;
use Twiza\Solidarity\Domain\Cooperative\PartnerKind;
use Twiza\Solidarity\Domain\Proposal\ProductProposalStatus;
use Twiza\Solidarity\Domain\Proposal\ProductProposalValidator;
use Twiza\Solidarity\Infrastructure\Persistence\PartnerRoleRepository;
use Twiza\Solidarity\Infrastructure\Persistence\ProductProposalRepository;
use Twiza\Solidarity\Infrastructure\Persistence\SspAuditRepository;

final class CooperativeProductProposalService
{
    /* ── Refusal reasons this service adds to the policy's own ─────────── */

    public const REFUSED_NOT_FOUND = 'proposal_not_found';
    public const REFUSED_NOT_EDITABLE = 'proposal_not_editable';
    public const REFUSED_TRANSITION = 'transition_not_allowed';
    public const REFUSED_RACE_LOST = 'proposal_changed_concurrently';
    public const REFUSED_INVALID = 'proposal_invalid';
    public const REFUSED_OPEN_EXISTS = 'open_proposal_with_this_name_exists';
    public const REFUSED_COOPERATIVE_NOT_ELIGIBLE = 'cooperative_not_eligible';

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

    /* ═══════════════════════════ Commands ═══════════════════════════ */

    /**
     * Draft a product TWIZA does not carry yet.
     *
     * @param array<string, mixed> $fields anything; only the editable ones survive
     *
     * @return array{ok: bool, reason: string, errors: string[], id: int}
     */
    public function createDraft(CooperativeContext $context, array $fields): array
    {
        $gate = $this->gate($context, CooperativeAction::CREATE, 0);

        if (!$gate['ok']) {
            return $gate;
        }

        $errors = ProductProposalValidator::validate($fields);

        if ($errors !== []) {
            return $this->refuse($context, 0, self::REFUSED_INVALID, $errors);
        }

        $id = $this->repository->createDraft(
            $context->idCooperative(),
            $this->makerOnlyForIntermediaries($context, ProductProposalValidator::fields($fields)),
            $context->idCustomer()
        );

        if ($id === -1) {
            /* The unique index refused it: this cooperative already has an
               open proposal under this name. A check before the insert would
               have let two simultaneous requests both pass. */
            return $this->refuse($context, 0, self::REFUSED_OPEN_EXISTS);
        }

        if ($id <= 0) {
            return $this->refuse($context, 0, self::REFUSED_TRANSITION);
        }

        $this->audit->recordProposal(SspAuditAction::PROPOSAL_CREATED, $context, $id,
            SspAuditRepository::OUTCOME_GRANTED);

        return ['ok' => true, 'reason' => '', 'errors' => [], 'id' => $id];
    }

    /**
     * Rewrite an editable proposal.
     *
     * Editable means `draft` or `changes_requested` — the second is the point
     * of that state: TWIZA asked for a correction and the cooperative makes it.
     *
     * @param array<string, mixed> $fields
     *
     * @return array{ok: bool, reason: string, errors: string[], id: int}
     */
    public function update(CooperativeContext $context, int $idProposal, array $fields): array
    {
        $loaded = $this->load($context, CooperativeAction::EDIT, $idProposal);

        if (!$loaded['ok']) {
            return $loaded;
        }

        if (!ProductProposalStatus::isMutable((string) $loaded['row']['status'])) {
            return $this->refuse($context, $idProposal, self::REFUSED_NOT_EDITABLE);
        }

        $errors = ProductProposalValidator::validate($fields);

        if ($errors !== []) {
            /* Nothing was written. Validation precedes the single UPDATE so a
               failure cannot leave half a proposal behind. */
            return $this->refuse($context, $idProposal, self::REFUSED_INVALID, $errors);
        }

        $ok = $this->repository->updateEditable(
            $context->idCooperative(), $idProposal,
            $this->makerOnlyForIntermediaries($context, ProductProposalValidator::fields($fields)));

        if (!$ok) {
            /* The status was re-checked in the WHERE clause, so this is a
               proposal somebody submitted underneath us. */
            return $this->refuse($context, $idProposal, self::REFUSED_RACE_LOST);
        }

        $this->audit->recordProposal(SspAuditAction::PROPOSAL_UPDATED, $context, $idProposal,
            SspAuditRepository::OUTCOME_GRANTED);

        return ['ok' => true, 'reason' => '', 'errors' => [], 'id' => $idProposal];
    }

    /**
     * Hand it to TWIZA. Owner only.
     *
     * Reachable from `draft` and from `changes_requested`, which is how a
     * corrected proposal re-enters the queue.
     *
     * @return array{ok: bool, reason: string, errors: string[], id: int}
     */
    public function submit(CooperativeContext $context, int $idProposal): array
    {
        $loaded = $this->load($context, CooperativeAction::SUBMIT, $idProposal);

        if (!$loaded['ok']) {
            return $loaded;
        }

        $from = (string) $loaded['row']['status'];

        if (!ProductProposalStatus::isCooperativeTransition($from, ProductProposalStatus::SUBMITTED)) {
            return $this->refuse($context, $idProposal, self::REFUSED_TRANSITION);
        }

        /* A proposal TWIZA cannot decide on is not submittable. The same rules
           that validated it are asked again here, because `changes_requested`
           let the cooperative edit it since. */
        $incomplete = array_merge(
            ProductProposalValidator::describeIncomplete($loaded['row']),
            ProductProposalValidator::describeMissingMaker($loaded['row'], $this->suppliesWhatOthersMake($context))
        );

        if ($incomplete !== []) {
            return $this->refuse($context, $idProposal, self::REFUSED_INVALID, $incomplete);
        }

        $ok = $this->repository->transition(
            $idProposal, $from, ProductProposalStatus::SUBMITTED,
            [
                'submitted_by_customer' => $context->idCustomer(),
                'submitted_at' => date('Y-m-d H:i:s'),
            ],
            $context->idCooperative()
        );

        if (!$ok) {
            return $this->refuse($context, $idProposal, self::REFUSED_RACE_LOST);
        }

        $this->audit->recordProposal(SspAuditAction::PROPOSAL_SUBMITTED, $context, $idProposal,
            SspAuditRepository::OUTCOME_GRANTED);

        return ['ok' => true, 'reason' => '', 'errors' => [], 'id' => $idProposal];
    }

    /**
     * Take it back. Owner only, and terminal.
     *
     * Reachable from `draft` and `submitted` — not from `under_review`, where
     * an employee already has it open, and not from any decided state.
     *
     * @return array{ok: bool, reason: string, errors: string[], id: int}
     */
    public function withdraw(CooperativeContext $context, int $idProposal): array
    {
        $loaded = $this->load($context, CooperativeAction::WITHDRAW, $idProposal);

        if (!$loaded['ok']) {
            return $loaded;
        }

        $from = (string) $loaded['row']['status'];

        if (!ProductProposalStatus::isCooperativeTransition($from, ProductProposalStatus::WITHDRAWN)) {
            return $this->refuse($context, $idProposal, self::REFUSED_TRANSITION);
        }

        $ok = $this->repository->transition(
            $idProposal, $from, ProductProposalStatus::WITHDRAWN,
            ['withdrawn_at' => date('Y-m-d H:i:s')],
            $context->idCooperative()
        );

        if (!$ok) {
            return $this->refuse($context, $idProposal, self::REFUSED_RACE_LOST);
        }

        $this->audit->recordProposal(SspAuditAction::PROPOSAL_WITHDRAWN, $context, $idProposal,
            SspAuditRepository::OUTCOME_GRANTED);

        return ['ok' => true, 'reason' => '', 'errors' => [], 'id' => $idProposal];
    }

    /* ═══════════════════════════ Queries ═══════════════════════════ */

    /**
     * This cooperative's proposals, and nobody else's.
     *
     * @return array<int, array<string, mixed>>
     */
    public function listOwn(CooperativeContext $context): array
    {
        $gate = CooperativeAccessPolicy::mayPerform($context, OwnedResource::PRODUCT_PROPOSAL,
            CooperativeAction::VIEW, CooperativeAccessPolicy::scopeValue($context));

        if (!$gate['allowed']) {
            return [];
        }

        return $this->repository->listForCooperative($context->idCooperative());
    }

    /**
     * What this actor may do to this proposal right now.
     *
     * The template asks rather than deciding, so a control appears exactly
     * where the command behind it would succeed — and an action the user
     * cannot take is not rendered as a disabled promise (the SSP-2 rule).
     *
     * @param array<string, mixed>|null $proposal
     *
     * @return array<string, bool>
     */
    public function capabilities(CooperativeContext $context, ?array $proposal): array
    {
        $owner = CooperativeAccessPolicy::scopeValue($context);
        $status = $proposal === null ? null : (string) $proposal['status'];

        $may = static function (string $action) use ($context, $owner): bool {
            return CooperativeAccessPolicy::mayPerform(
                $context, OwnedResource::PRODUCT_PROPOSAL, $action, $owner)['allowed'];
        };

        return [
            'create' => $proposal === null && $may(CooperativeAction::CREATE),
            'edit' => ProductProposalStatus::isMutable($status) && $may(CooperativeAction::EDIT),
            'submit' => $status !== null
                && ProductProposalStatus::isCooperativeTransition($status, ProductProposalStatus::SUBMITTED)
                && $may(CooperativeAction::SUBMIT),
            'withdraw' => $status !== null
                && ProductProposalStatus::isCooperativeTransition($status, ProductProposalStatus::WITHDRAWN)
                && $may(CooperativeAction::WITHDRAW),
        ];
    }

    /* ═══════════════════════════ Internals ═══════════════════════════ */

    /**
     * A partner that makes what it proposes names nobody else as the maker:
     * the field is kept for a revendeur or an agrégateur and emptied for
     * everyone else, whatever was posted (schema 48).
     *
     * @param array<string, mixed> $fields
     *
     * @return array<string, mixed>
     */
    private function makerOnlyForIntermediaries(CooperativeContext $context, array $fields): array
    {
        if (!$this->suppliesWhatOthersMake($context)) {
            $fields['proposed_maker_name'] = null;
        }

        return $fields;
    }

    private function suppliesWhatOthersMake(CooperativeContext $context): bool
    {
        return PartnerKind::suppliesWhatOthersMake(
            (new PartnerRoleRepository())->kindOf($context->idCooperative()));
    }

    /**
     * Ownership first, then role. Both audited when they refuse.
     *
     * @return array{ok: bool, reason: string, errors: string[], id: int, row?: array<string, mixed>}
     */
    private function load(CooperativeContext $context, string $action, int $idProposal): array
    {
        $gate = $this->gate($context, $action, $idProposal);

        if (!$gate['ok']) {
            return $gate;
        }

        /* Scoped by the SESSION's cooperative. Another tenant's proposal does
           not come back, so the refusal cannot distinguish "not yours" from
           "does not exist". */
        $row = $this->repository->find($context->idCooperative(), $idProposal);

        if ($row === null) {
            return $this->refuse($context, $idProposal, self::REFUSED_NOT_FOUND);
        }

        return ['ok' => true, 'reason' => '', 'errors' => [], 'id' => $idProposal, 'row' => $row];
    }

    /**
     * @return array{ok: bool, reason: string, errors: string[], id: int}
     */
    private function gate(CooperativeContext $context, string $action, int $idProposal): array
    {
        if (!$context->isGranted()) {
            return $this->refuse($context, $idProposal, CooperativeAccessPolicy::REFUSED_NO_CONTEXT);
        }

        $verdict = CooperativeAccessPolicy::mayPerform(
            $context,
            OwnedResource::PRODUCT_PROPOSAL,
            $action,
            /* NEVER a request-supplied owner. The only cooperative this service
               acts for is the resolved context's own. */
            CooperativeAccessPolicy::scopeValue($context)
        );

        if (!$verdict['allowed']) {
            return $this->refuse($context, $idProposal, $verdict['reason']);
        }

        return ['ok' => true, 'reason' => '', 'errors' => [], 'id' => $idProposal];
    }

    /**
     * @param string[] $errors
     *
     * @return array{ok: bool, reason: string, errors: string[], id: int}
     */
    private function refuse(
        CooperativeContext $context,
        int $idProposal,
        string $reason,
        array $errors = []
    ): array {
        $this->audit->recordProposalRefused($context, $idProposal, $reason);

        return ['ok' => false, 'reason' => $reason, 'errors' => $errors, 'id' => 0];
    }
}
