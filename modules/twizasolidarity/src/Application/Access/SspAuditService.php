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
