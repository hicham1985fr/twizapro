<?php
/**
 * TWIZA Solidarity — the four things a cooperative may do to a revision.
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  THE COOPERATIVE PROPOSES. TWIZA DECIDES.                              │
 * │                                                                         │
 * │  Nothing here approves, rejects or promotes anything. Those belong to  │
 * │  SSP-4 and are absent on purpose, not unfinished: a submitted revision │
 * │  waiting for a reviewer who does not exist yet is the correct state    │
 * │  for this phase to leave the system in (ADR-217).                      │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * FOUR THINGS EVERY COMMAND DOES, IN THIS ORDER
 *
 *   1. resolve the tenant from the SESSION — never from the request;
 *   2. load the row and prove the tenant owns it;
 *   3. ask the policy whether this ROLE may take this ACTION on it;
 *   4. audit the outcome, granted or refused.
 *
 * Step 2 before step 3 matters: a refusal on somebody else's row must say
 * "not found", not "your role is insufficient", or the reason itself confirms
 * that another cooperative's revision exists.
 *
 * WHAT THIS CLASS CANNOT REACH
 *
 * `OfferRepository`. Not by construction, not by injection, not by accident.
 * That class's `save()` writes the whole offer row — `status`,
 * `eligibility_status` and `active` included — and a customer-facing path
 * holding a reference to it is one careless call away from letting a form
 * approve its own offer (ADR-215). A diagnostic and a test both assert the
 * absence.
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Solidarity\Application\Offer;

use Twiza\Solidarity\Application\Access\SspAuditService;
use Twiza\Solidarity\Domain\Access\CooperativeAccessPolicy;
use Twiza\Solidarity\Domain\Access\CooperativeAction;
use Twiza\Solidarity\Domain\Access\CooperativeContext;
use Twiza\Solidarity\Domain\Access\OwnedResource;
use Twiza\Solidarity\Domain\Access\SspAuditAction;
use Twiza\Solidarity\Domain\Offer\OfferRevisionStatus;
use Twiza\Solidarity\Domain\Offer\OfferRevisionValidator;
use Twiza\Solidarity\Domain\Offer\OfferTermsFingerprint;
use Twiza\Solidarity\Infrastructure\Persistence\OfferRevisionRepository;
use Twiza\Solidarity\Infrastructure\Persistence\SspAuditRepository;

final class CooperativeOfferRevisionService
{
    /* ── Refusal reasons this service adds to the policy's own ─────────── */

    /** The offer named by the request is not this cooperative's, or is gone. */
    public const REFUSED_OFFER_NOT_FOUND = 'offer_not_found';

    /** The revision named by the request is not this cooperative's, or is gone. */
    public const REFUSED_REVISION_NOT_FOUND = 'revision_not_found';

    /** Only an approved offer has operational terms worth revising. */
    public const REFUSED_OFFER_NOT_APPROVED = 'offer_not_approved';

    /** One pending revision per offer (D7) — the database said so. */
    public const REFUSED_PENDING_EXISTS = 'pending_revision_exists';

    /** A terminal revision is evidence. Nothing edits it (D8). */
    public const REFUSED_NOT_EDITABLE = 'revision_not_editable';

    /** The state machine does not allow this move. */
    public const REFUSED_TRANSITION = 'transition_not_allowed';

    /** Someone else moved the revision between the read and the write. */
    public const REFUSED_RACE_LOST = 'revision_changed_concurrently';

    /** The proposed terms are not valid. `errors` carries the sentences. */
    public const REFUSED_INVALID = 'terms_invalid';

    /** The base offer could not be fingerprinted honestly. */
    public const REFUSED_BASE_INCOMPLETE = 'base_terms_incomplete';

    /** @var OfferRevisionRepository */
    private $repository;

    /** @var SspAuditService */
    private $audit;

    public function __construct(
        ?OfferRevisionRepository $repository = null,
        ?SspAuditService $audit = null
    ) {
        $this->repository = $repository ?: new OfferRevisionRepository();
        $this->audit = $audit ?: new SspAuditService();
    }

    /* ═══════════════════════════ Commands ═══════════════════════════ */

    /**
     * Draft a proposed change to an approved offer's terms.
     *
     * @param array<string, mixed> $terms the eight revisable fields; anything
     *                                    else in the array is discarded before
     *                                    it can reach SQL
     *
     * @return array{ok: bool, reason: string, errors: string[], id: int}
     */
    public function createDraft(CooperativeContext $context, int $idOffer, array $terms): array
    {
        $gate = $this->gate($context, CooperativeAction::CREATE, 0);

        if (!$gate['ok']) {
            return $gate;
        }

        $offer = $this->repository->findBaseOffer($context->idCooperative(), $idOffer);

        if ($offer === null) {
            return $this->refuse($context, 0, self::REFUSED_OFFER_NOT_FOUND);
        }

        if (!OfferRevisionValidator::offerAcceptsRevisions($offer)) {
            return $this->refuse($context, 0, self::REFUSED_OFFER_NOT_APPROVED);
        }

        $missing = OfferTermsFingerprint::describeMissing($offer);

        if ($missing !== []) {
            return $this->refuse($context, 0, self::REFUSED_BASE_INCOMPLETE, $missing);
        }

        $errors = OfferRevisionValidator::validate($terms);

        /* Refused at submission as well as at review: a cooperative told now
           is a cooperative that can correct the figure, rather than one that
           waits for a rejection it could have been spared. */
        $belowFloor = OfferRevisionValidator::refuseBelowFloor($terms, $offer);

        if ($belowFloor !== '') {
            $errors[] = $belowFloor;
        }

        if ($errors !== []) {
            return $this->refuse($context, 0, self::REFUSED_INVALID, $errors);
        }

        $id = $this->repository->createDraft(
            $context->idCooperative(),
            $idOffer,
            OfferRevisionValidator::terms($terms),
            OfferTermsFingerprint::of(OfferTermsFingerprint::extract($offer)),
            $context->idCustomer()
        );

        if ($id === -1) {
            /* The unique index refused it. A check before the insert would
               have let two simultaneous requests both pass. */
            return $this->refuse($context, 0, self::REFUSED_PENDING_EXISTS);
        }

        if ($id <= 0) {
            return $this->refuse($context, 0, self::REFUSED_TRANSITION);
        }

        $this->audit->recordRevision(SspAuditAction::REVISION_CREATED, $context, $id,
            SspAuditRepository::OUTCOME_GRANTED);

        return ['ok' => true, 'reason' => '', 'errors' => [], 'id' => $id];
    }

    /**
     * Rewrite a draft's terms. Only a draft, and only the cooperative's own.
     *
     * @param array<string, mixed> $terms
     *
     * @return array{ok: bool, reason: string, errors: string[], id: int}
     */
    public function updateDraft(CooperativeContext $context, int $idRevision, array $terms): array
    {
        $loaded = $this->load($context, CooperativeAction::EDIT, $idRevision);

        if (!$loaded['ok']) {
            return $loaded;
        }

        if (!OfferRevisionStatus::isMutable((string) $loaded['row']['revision_status'])) {
            return $this->refuse($context, $idRevision, self::REFUSED_NOT_EDITABLE);
        }

        $errors = OfferRevisionValidator::validate($terms);

        if ($errors !== []) {
            /* Nothing was written. A validation failure must not leave half a
               revision behind, which is why validation precedes the single
               UPDATE rather than running field by field. */
            return $this->refuse($context, $idRevision, self::REFUSED_INVALID, $errors);
        }

        $ok = $this->repository->updateDraft(
            $context->idCooperative(), $idRevision, OfferRevisionValidator::terms($terms));

        if (!$ok) {
            /* The status was re-checked in the WHERE clause, so this is a
               revision somebody submitted underneath us. */
            return $this->refuse($context, $idRevision, self::REFUSED_RACE_LOST);
        }

        $this->audit->recordRevision(SspAuditAction::REVISION_UPDATED, $context, $idRevision,
            SspAuditRepository::OUTCOME_GRANTED);

        return ['ok' => true, 'reason' => '', 'errors' => [], 'id' => $idRevision];
    }

    /**
     * Hand a draft to TWIZA. Owner only (D3).
     *
     * @return array{ok: bool, reason: string, errors: string[], id: int}
     */
    public function submit(CooperativeContext $context, int $idRevision): array
    {
        return $this->move(
            $context,
            $idRevision,
            CooperativeAction::SUBMIT,
            OfferRevisionStatus::DRAFT,
            OfferRevisionStatus::SUBMITTED,
            SspAuditAction::REVISION_SUBMITTED,
            [
                'submitted_by_customer' => $context->idCustomer(),
                'submitted_at' => date('Y-m-d H:i:s'),
            ]
        );
    }

    /**
     * Take a submitted revision back. Owner only, and only before a decision.
     *
     * Terminal for that attempt (D4): a withdrawn revision is never
     * reopened, and trying again means a new revision with its own identity
     * and its own audit trail. It frees the pending slot immediately, because
     * the generated column resolves to NULL the moment the status is terminal.
     *
     * @return array{ok: bool, reason: string, errors: string[], id: int}
     */
    public function withdraw(CooperativeContext $context, int $idRevision): array
    {
        return $this->move(
            $context,
            $idRevision,
            CooperativeAction::WITHDRAW,
            OfferRevisionStatus::SUBMITTED,
            OfferRevisionStatus::WITHDRAWN,
            SspAuditAction::REVISION_WITHDRAWN,
            ['withdrawn_at' => date('Y-m-d H:i:s')]
        );
    }

    /* ═══════════════════════════ Queries ═══════════════════════════ */

    /**
     * The pending revision of an offer, or null — scoped, and role-checked.
     *
     * @return array<string, mixed>|null
     */
    public function pendingFor(CooperativeContext $context, int $idOffer): ?array
    {
        $gate = CooperativeAccessPolicy::mayPerform($context, OwnedResource::OFFER_REVISION,
            CooperativeAction::VIEW, CooperativeAccessPolicy::scopeValue($context));

        if (!$gate['allowed']) {
            return null;
        }

        return $this->repository->pendingForOffer($context->idCooperative(), $idOffer);
    }

    /**
     * The most recent DECIDED proposal for an offer, or null (SSP-4).
     *
     * A cooperative that sent a proposal and had it approved, rejected or
     * superseded must be able to read what happened — otherwise the page goes
     * quiet at exactly the moment it has something to say. The pending block
     * disappears when the decision lands, so this is what replaces it.
     *
     * Read-only, scoped, and role-checked like everything else here.
     *
     * @return array<string, mixed>|null
     */
    public function lastDecidedFor(CooperativeContext $context, int $idOffer): ?array
    {
        $gate = CooperativeAccessPolicy::mayPerform($context, OwnedResource::OFFER_REVISION,
            CooperativeAction::VIEW, CooperativeAccessPolicy::scopeValue($context));

        if (!$gate['allowed']) {
            return null;
        }

        foreach ($this->repository->historyForOffer($context->idCooperative(), $idOffer) as $revision) {
            if (OfferRevisionStatus::isTerminal((string) $revision['revision_status'])) {
                /* historyForOffer() is newest-first, so the first terminal row
                   is the latest decision. */
                return $revision;
            }
        }

        return null;
    }

    /**
     * What this actor may do to this revision right now.
     *
     * The template asks this rather than deciding for itself, so a control is
     * rendered exactly when the command behind it would succeed — and SSP-2's
     * rule holds: an action the user cannot take is not advertised as a
     * disabled promise.
     *
     * @param array<string, mixed>|null $revision
     *
     * @return array<string, bool>
     */
    public function capabilities(CooperativeContext $context, ?array $revision): array
    {
        $owner = CooperativeAccessPolicy::scopeValue($context);
        $status = $revision === null ? null : (string) $revision['revision_status'];

        $may = static function (string $action) use ($context, $owner): bool {
            return CooperativeAccessPolicy::mayPerform(
                $context, OwnedResource::OFFER_REVISION, $action, $owner)['allowed'];
        };

        return [
            'create' => $revision === null && $may(CooperativeAction::CREATE),
            'edit' => $status === OfferRevisionStatus::DRAFT && $may(CooperativeAction::EDIT),
            'submit' => $status === OfferRevisionStatus::DRAFT && $may(CooperativeAction::SUBMIT),
            'withdraw' => $status === OfferRevisionStatus::SUBMITTED && $may(CooperativeAction::WITHDRAW),
        ];
    }

    /* ═══════════════════════════ Internals ═══════════════════════════ */

    /**
     * One state move, with everything that has to be true around it.
     *
     * @param array<string, mixed> $extra
     *
     * @return array{ok: bool, reason: string, errors: string[], id: int}
     */
    private function move(
        CooperativeContext $context,
        int $idRevision,
        string $action,
        string $from,
        string $to,
        string $auditAction,
        array $extra
    ): array {
        $loaded = $this->load($context, $action, $idRevision);

        if (!$loaded['ok']) {
            return $loaded;
        }

        $current = (string) $loaded['row']['revision_status'];

        if ($current !== $from || !OfferRevisionStatus::isCooperativeTransition($from, $to)) {
            return $this->refuse($context, $idRevision, self::REFUSED_TRANSITION);
        }

        $ok = $this->repository->transition(
            $context->idCooperative(), $idRevision, $from, $to, $extra);

        if (!$ok) {
            /* The expected status was in the WHERE clause. Failing here means
               the row moved between the read and the write — a replayed form,
               or two tabs. Either way it is refused once and audited once,
               never applied twice. */
            return $this->refuse($context, $idRevision, self::REFUSED_RACE_LOST);
        }

        $this->audit->recordRevision($auditAction, $context, $idRevision,
            SspAuditRepository::OUTCOME_GRANTED);

        return ['ok' => true, 'reason' => '', 'errors' => [], 'id' => $idRevision];
    }

    /**
     * Ownership first, then role. Both audited when they refuse.
     *
     * @return array{ok: bool, reason: string, errors: string[], id: int, row?: array<string, mixed>}
     */
    private function load(CooperativeContext $context, string $action, int $idRevision): array
    {
        $gate = $this->gate($context, $action, $idRevision);

        if (!$gate['ok']) {
            return $gate;
        }

        /* Scoped by the SESSION's cooperative. A revision belonging to
           somebody else does not come back, so the refusal below cannot
           distinguish "not yours" from "does not exist". */
        $row = $this->repository->find($context->idCooperative(), $idRevision);

        if ($row === null) {
            return $this->refuse($context, $idRevision, self::REFUSED_REVISION_NOT_FOUND);
        }

        return ['ok' => true, 'reason' => '', 'errors' => [], 'id' => $idRevision, 'row' => $row];
    }

    /**
     * The policy question, with the tenant taken from the context only.
     *
     * @return array{ok: bool, reason: string, errors: string[], id: int}
     */
    private function gate(CooperativeContext $context, string $action, int $idRevision): array
    {
        if (!$context->isGranted()) {
            return $this->refuse($context, $idRevision, CooperativeAccessPolicy::REFUSED_NO_CONTEXT);
        }

        $verdict = CooperativeAccessPolicy::mayPerform(
            $context,
            OwnedResource::OFFER_REVISION,
            $action,
            /* NEVER a row-supplied owner and never a request-supplied one. The
               only cooperative this service will act for is the resolved
               context's own. */
            CooperativeAccessPolicy::scopeValue($context)
        );

        if (!$verdict['allowed']) {
            return $this->refuse($context, $idRevision, $verdict['reason']);
        }

        return ['ok' => true, 'reason' => '', 'errors' => [], 'id' => $idRevision];
    }

    /**
     * @param string[] $errors
     *
     * @return array{ok: bool, reason: string, errors: string[], id: int}
     */
    private function refuse(
        CooperativeContext $context,
        int $idRevision,
        string $reason,
        array $errors = []
    ): array {
        $this->audit->recordRevisionRefused($context, $idRevision, $reason);

        return ['ok' => false, 'reason' => $reason, 'errors' => $errors, 'id' => 0];
    }
}
