<?php
/**
 * TWIZA Solidarity — writing the SSP audit trail.
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  APPEND ONLY. THIS CLASS HAS NO METHOD THAT UPDATES OR DELETES AN      │
 * │  EVENT, AND THE REPOSITORY IT USES HAS NONE EITHER.                    │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * WHAT IS RECORDED, AND WHAT IS NOT
 *
 * Recorded: which customer, which cooperative, which role, which employee if
 * any, what action, what resource and id, granted or denied, why, when, and
 * under which policy version.
 *
 * Not recorded: name, email, phone, address, IP, request payload. PrestaShop
 * holds all of that and is where an erasure request is honoured (ADR-109). An
 * audit row that duplicated it would be a second place to forget.
 *
 * WHY A FAILED WRITE DOES NOT FAIL THE ACTION
 *
 * `recordResolution()` is called on every context resolution, including the
 * refusals. If a full disk or a locked table could make that throw, an audit
 * problem would become an outage — and worse, the safest response to an
 * unavailable audit (deny everything) would take the shop down with it.
 *
 * So the write is best-effort and its failure is logged, never propagated. The
 * trade is deliberate and worth naming: this trail is evidence for
 * investigation, not a control that gates access. The control is
 * `CooperativeAccessPolicy`, which needs no storage to say no.
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Solidarity\Application\Access;

use Twiza\Solidarity\Domain\Access\CooperativeAccessPolicy;
use Twiza\Solidarity\Domain\Access\CooperativeContext;
use Twiza\Solidarity\Domain\Access\SspAuditAction;
use Twiza\Solidarity\Infrastructure\Persistence\SspAuditRepository;

final class SspAuditService
{
    /** @var SspAuditRepository */
    private $repository;

    /** @var string */
    private $now;

    public function __construct(?SspAuditRepository $repository = null, ?string $now = null)
    {
        $this->repository = $repository ?: new SspAuditRepository();
        $this->now = $now ?: date('Y-m-d H:i:s');
    }

    /* ═══════════════════════ Context resolution ═══════════════════════ */

    /**
     * Record that a context was resolved, or refused.
     *
     * An anonymous visitor is NOT recorded. Every page view by a logged-out
     * person would otherwise write a row, and a table that grows with traffic
     * rather than with events is one nobody can read afterwards. "Nobody was
     * logged in" is also not a finding.
     */
    public function recordResolution(CooperativeContext $context): int
    {
        if ($context->reason() === CooperativeContext::DENIED_ANONYMOUS) {
            return 0;
        }

        return $this->append([
            'action' => $context->isGranted()
                ? SspAuditAction::CONTEXT_RESOLVED
                : SspAuditAction::CONTEXT_DENIED,
            'id_customer' => $context->idCustomer(),
            'id_ts_cooperative' => $context->idCooperative(),
            'role' => $context->role(),
            'outcome' => $context->isGranted()
                ? SspAuditRepository::OUTCOME_GRANTED
                : SspAuditRepository::OUTCOME_DENIED,
            'reason' => $context->reason(),
            'key_parts' => ['res', $context->idCustomer(), $context->idCooperative(), $context->reason()],
        ]);
    }

    /**
     * Record that a specific row was refused to a specific context.
     *
     * Only refusals. Recording every successful read would make the table a
     * traffic log, and the question this trail answers is "what was tried and
     * turned away".
     */
    public function recordAccessDenied(
        CooperativeContext $context,
        string $resourceType,
        int $resourceId,
        string $reason
    ): int {
        return $this->append([
            'action' => SspAuditAction::ACCESS_DENIED,
            'id_customer' => $context->idCustomer(),
            'id_ts_cooperative' => $context->idCooperative(),
            'role' => $context->role(),
            'resource_type' => $resourceType,
            'resource_id' => $resourceId,
            'outcome' => SspAuditRepository::OUTCOME_DENIED,
            'reason' => $reason,
            'key_parts' => ['acc', $context->idCustomer(), $resourceType, $resourceId, $reason],
        ]);
    }

    /* ═══════════════════════ Membership administration ═══════════════════════ */

    /**
     * Record an employee act on a membership.
     *
     * `$idEmployee` is required and is not defaulted, because a membership
     * change with no employee behind it is exactly the event this trail exists
     * to make impossible to hide.
     */
    public function recordMembership(
        string $action,
        int $idEmployee,
        int $idCustomer,
        int $idCooperative,
        string $role,
        string $reason = ''
    ): int {
        return $this->append([
            'action' => SspAuditAction::normalise($action),
            'id_customer' => $idCustomer,
            'id_ts_cooperative' => $idCooperative,
            'role' => $role,
            'id_employee' => $idEmployee,
            'resource_type' => \Twiza\Solidarity\Domain\Access\OwnedResource::COOPERATIVE_USER,
            'resource_id' => 0,
            'outcome' => SspAuditRepository::OUTCOME_RECORDED,
            'reason' => $reason,
            'key_parts' => [
                'mem', $action, $idEmployee, $idCustomer, $idCooperative, $role, $this->now,
            ],
        ]);
    }

    /* ═══════════════════════ Offer revisions (SSP-3B) ═══════════════════════ */

    /**
     * Record a cooperative's attempt to write a revision — granted or not.
     *
     * ┌──────────────────────────────────────────────────────────────────┐
     * │  NO COMMERCIAL VALUES. NOT THE OLD PRICE, NOT THE NEW ONE.       │
     * └──────────────────────────────────────────────────────────────────┘
     *
     * The revision row already holds the proposed terms and the offer holds
     * the current ones; `resource_id` points at the revision, so anybody
     * reading this trail can fetch both. Copying the numbers in would put
     * commercial data in a security table, duplicate the source of truth, and
     * drag a second copy of it across the privacy boundary ADR-109 drew.
     *
     * The idempotency key includes the action, the revision and the second, so
     * a double-submitted form records one event rather than two — the same
     * shape the publication path uses.
     *
     * @param string $outcome SspAuditRepository::OUTCOME_*
     */
    public function recordRevision(
        string $action,
        CooperativeContext $context,
        int $idRevision,
        string $outcome,
        string $reason = ''
    ): int {
        return $this->append([
            'action' => SspAuditAction::normalise($action),
            'id_customer' => $context->idCustomer(),
            'id_ts_cooperative' => $context->idCooperative(),
            'role' => $context->role(),
            'resource_type' => \Twiza\Solidarity\Domain\Access\OwnedResource::OFFER_REVISION,
            'resource_id' => max(0, $idRevision),
            'outcome' => $outcome,
            'reason' => $reason,
            'key_parts' => [
                'rev', $action, $context->idCustomer(), $context->idCooperative(),
                $idRevision, $outcome, $reason,
            ],
        ]);
    }

    /**
     * A refused revision write.
     *
     * Separate from `recordAccessDenied()` because that one answers "somebody
     * looked at a row they do not own". This answers "somebody tried to do
     * something their role does not allow", which is a different incident with
     * a different response.
     */
    /**
     * A cooperative declared a dispatch toward TWIZA (P17-D7).
     *
     * This is what answers "which member of which cooperative said these
     * goods were sent" WITHOUT a column on the shipment: the document names
     * the cooperative because that is the supply provenance, and the trail
     * names the person because that is the recorder. Keeping them in two
     * places is what stops a shared account from becoming the supply owner.
     */
    public function recordDispatch(
        CooperativeContext $context,
        int $idShipment,
        string $outcome,
        string $reason = ''
    ): int {
        return $this->append([
            'action' => $outcome === 'granted'
                ? SspAuditAction::DISPATCH_DECLARED
                : SspAuditAction::DISPATCH_REFUSED,
            'id_customer' => $context->idCustomer(),
            'id_ts_cooperative' => $context->idCooperative(),
            'role' => $context->role(),
            'resource_type' => \Twiza\Solidarity\Domain\Access\OwnedResource::STOCK_SHIPMENT,
            'resource_id' => max(0, $idShipment),
            'outcome' => $outcome,
            'reason' => $reason,
            'key_parts' => [
                'dispatch', $context->idCustomer(), $context->idCooperative(),
                $idShipment, $outcome, $reason,
            ],
        ]);
    }

    public function recordRevisionRefused(
        CooperativeContext $context,
        int $idRevision,
        string $reason
    ): int {
        return $this->recordRevision(
            SspAuditAction::REVISION_REFUSED,
            $context,
            $idRevision,
            SspAuditRepository::OUTCOME_DENIED,
            $reason
        );
    }

    /* ═══════════════════════ Product proposals (SSP-5) ═══════════════════════ */

    /**
     * Record a cooperative's attempt to write a proposal — granted or not.
     *
     * NO PRODUCT DESCRIPTION, NO PRICE, NO NAME. The proposal row holds all of
     * that and `resource_id` points at it. Copying a proposed product name in
     * here would duplicate commercial data into a security table, and a
     * cooperative's unannounced product idea is exactly the kind of thing that
     * should live in one place with one set of access rules.
     */
    /**
     * SSP-2B — a cooperative maintaining its own record.
     *
     * A dedicated recorder rather than `recordRevision()` reused, because the
     * resource is the COOPERATIVE and a trail that files a profile edit under
     * `offer_revision` is a trail that answers the wrong question later.
     */
    public function recordProfile(
        string $action,
        CooperativeContext $context,
        string $outcome,
        string $reason = ''
    ): int {
        return $this->append([
            'action' => SspAuditAction::normalise($action),
            'id_customer' => $context->idCustomer(),
            'id_ts_cooperative' => $context->idCooperative(),
            'role' => $context->role(),
            'id_employee' => 0,
            'resource_type' => \Twiza\Solidarity\Domain\Access\OwnedResource::COOPERATIVE,
            'resource_id' => $context->idCooperative(),
            'outcome' => $outcome,
            'reason' => $reason,
            /* The idempotency key the trail has required since SSP-1. An
               event with no key is refused by the repository, which is how
               a replayed request cannot double-record an act. */
            'key_parts' => [$action, $context->idCooperative(), $context->idCustomer(), $reason],
        ]);
    }

    /**
     * SSP-2B — TWIZA changing what a cooperative may do.
     *
     * `id_customer` is 0 and `id_employee` is required: a capability change is
     * an act of the marketplace, never of the vendor, and the trail says so
     * even when somebody later wonders whether a vendor could have done it
     * (ADR-231).
     */
    public function recordCapability(
        string $action,
        int $idEmployee,
        int $idCooperative,
        string $capability,
        string $outcome,
        string $reason = ''
    ): int {
        return $this->append([
            'action' => SspAuditAction::normalise($action),
            'id_customer' => 0,
            'id_ts_cooperative' => $idCooperative,
            'role' => '',
            'id_employee' => $idEmployee,
            'resource_type' => \Twiza\Solidarity\Domain\Access\OwnedResource::COOPERATIVE,
            'resource_id' => $idCooperative,
            'outcome' => $outcome,
            'reason' => substr($capability . ($reason === '' ? '' : ' — ' . $reason), 0, 64),
            'key_parts' => [$action, $idCooperative, $idEmployee, $capability, $reason],
        ]);
    }

    public function recordProposal(
        string $action,
        CooperativeContext $context,
        int $idProposal,
        string $outcome,
        string $reason = ''
    ): int {
        return $this->append([
            'action' => SspAuditAction::normalise($action),
            'id_customer' => $context->idCustomer(),
            'id_ts_cooperative' => $context->idCooperative(),
            'role' => $context->role(),
            'resource_type' => \Twiza\Solidarity\Domain\Access\OwnedResource::PRODUCT_PROPOSAL,
            'resource_id' => max(0, $idProposal),
            'outcome' => $outcome,
            'reason' => $reason,
            'key_parts' => [
                'prop', $action, $context->idCustomer(), $context->idCooperative(),
                $idProposal, $outcome, $reason,
            ],
        ]);
    }

    /** A refused proposal write. */
    public function recordProposalRefused(
        CooperativeContext $context,
        int $idProposal,
        string $reason
    ): int {
        return $this->recordProposal(
            SspAuditAction::PROPOSAL_REFUSED,
            $context,
            $idProposal,
            SspAuditRepository::OUTCOME_DENIED,
            $reason
        );
    }

    /**
     * An EMPLOYEE decision on a proposal.
     *
     * `id_customer` is 0 and `id_employee` names the reviewer: this is TWIZA's
     * act, not a cooperative's, and the trail should not suggest otherwise.
     * The cooperative is still recorded, because the event is about it.
     */
    /**
     * A conversation with TWIZA moved (ADR-300): opened, answered, refused,
     * closed or reopened.
     *
     * Either a partner member (customer, cooperative, role) or an employee
     * acts — never both. The words are NOT copied here: they live in the
     * thread, and a trail that repeated them would be a second copy nobody
     * could correct.
     */
    public function recordThread(
        string $action,
        int $idCooperative,
        int $idThread,
        int $idCustomer = 0,
        string $role = '',
        int $idEmployee = 0,
        string $outcome = 'granted',
        string $reason = ''
    ): int {
        return $this->append([
            'action' => SspAuditAction::normalise($action),
            'id_customer' => max(0, $idCustomer),
            'id_ts_cooperative' => max(0, $idCooperative),
            'role' => $role,
            'id_employee' => max(0, $idEmployee),
            'resource_type' => \Twiza\Solidarity\Domain\Access\OwnedResource::PARTNER_THREAD,
            'resource_id' => max(0, $idThread),
            'outcome' => $outcome,
            'reason' => $reason,
            'key_parts' => [
                'thread', $action, $idCustomer, $idEmployee, $idCooperative,
                $idThread, $outcome, $reason, microtime(true),
            ],
        ]);
    }

    /**
     * A partner-space act on a partner's own record (ADR-301): a declaration,
     * a download. The person, the partner and the role, as for every act a
     * member performs.
     */
    public function recordPartnerAct(
        string $action,
        CooperativeContext $context,
        string $resourceType,
        int $resourceId,
        string $outcome = 'granted',
        string $reason = ''
    ): int {
        return $this->append([
            'action' => SspAuditAction::normalise($action),
            'id_customer' => $context->idCustomer(),
            'id_ts_cooperative' => $context->isGranted() ? $context->idCooperative() : 0,
            'role' => $context->isGranted() ? $context->role() : '',
            'resource_type' => $resourceType,
            'resource_id' => max(0, $resourceId),
            'outcome' => $outcome,
            'reason' => $reason,
            'key_parts' => ['partner-act', $action, $context->idCustomer(), $resourceType, $resourceId, $outcome, microtime(true)],
        ]);
    }

    /**
     * An employee acted on a partner's record (ADR-301): approved or rejected
     * a profile change, published or withdrew a document. `$idCooperative`
     * is 0 for a document given to every partner.
     */
    public function recordEmployeeAct(
        string $action,
        int $idCooperative,
        string $resourceType,
        int $resourceId,
        int $idEmployee,
        string $reason = ''
    ): int {
        return $this->append([
            'action' => SspAuditAction::normalise($action),
            'id_ts_cooperative' => max(0, $idCooperative),
            'id_employee' => max(0, $idEmployee),
            'resource_type' => $resourceType,
            'resource_id' => max(0, $resourceId),
            'outcome' => 'granted',
            'reason' => mb_substr($reason, 0, 64),
            'key_parts' => ['employee-act', $action, $idEmployee, $idCooperative, $resourceType, $resourceId, microtime(true)],
        ]);
    }

    public function recordProposalDecision(
        string $action,
        int $idEmployee,
        int $idCooperative,
        int $idProposal,
        string $reason = ''
    ): int {
        return $this->append([
            'action' => SspAuditAction::normalise($action),
            'id_customer' => 0,
            'id_ts_cooperative' => $idCooperative,
            'role' => '',
            'id_employee' => $idEmployee,
            'resource_type' => \Twiza\Solidarity\Domain\Access\OwnedResource::PRODUCT_PROPOSAL,
            'resource_id' => max(0, $idProposal),
            'outcome' => SspAuditRepository::OUTCOME_RECORDED,
            'reason' => $reason,
            'key_parts' => ['propdec', $action, $idEmployee, $idCooperative, $idProposal, $reason],
        ]);
    }

    /* ═══════════════════════ Internals ═══════════════════════ */

    /**
     * @param array<string, mixed> $event
     */
    private function append(array $event): int
    {
        $keyParts = $event['key_parts'] ?? [];
        unset($event['key_parts']);

        $row = array_merge([
            'operation_key' => $this->derivedKey($keyParts),
            'action' => SspAuditAction::UNKNOWN,
            'id_customer' => 0,
            'id_ts_cooperative' => 0,
            'role' => '',
            'id_employee' => 0,
            'resource_type' => '',
            'resource_id' => 0,
            'outcome' => SspAuditRepository::OUTCOME_RECORDED,
            'reason' => '',
            'policy_version' => CooperativeAccessPolicy::VERSION,
            'occurred_at' => $this->now,
            'created_at' => $this->now,
        ], $event);

        try {
            return $this->repository->append($row);
        } catch (\Throwable $e) {
            /* Best effort, deliberately. See the header: an audit failure must
               not become an access failure. */
            if (class_exists('\PrestaShopLogger')) {
                \PrestaShopLogger::addLog(
                    'TWIZA SSP audit write failed: ' . $e->getMessage(), 2);
            }

            return 0;
        }
    }

    /**
     * A key derived from what happened.
     *
     * The same event replayed within the same second produces the same key and
     * is stored once. A different event differs in at least one part, so two
     * real events never collide.
     *
     * @param array<int, mixed> $parts
     */
    private function derivedKey(array $parts): string
    {
        if ($parts === []) {
            return '';
        }

        return 'ts_ssp_' . sha1(implode('|', array_map('strval', $parts)) . '|' . $this->now);
    }
}
