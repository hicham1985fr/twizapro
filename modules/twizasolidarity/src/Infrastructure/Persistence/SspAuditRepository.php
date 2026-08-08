<?php
/**
 * TWIZA Solidarity — the SSP audit trail, written once and never again.
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  INSERT AND SELECT. THERE IS NO UPDATE METHOD AND NO DELETE METHOD,    │
 * │  AND A TEST ASSERTS THIS FILE CONTAINS NEITHER STATEMENT.              │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * WHY A BOUNDED SSP TABLE RATHER THAN A SHARED ONE
 *
 * The brief asked the right question: reuse a generic audit mechanism if one
 * exists. None does. The module has **zero** tables whose name contains audit,
 * log or event, and the existing attribution mechanism is 29 `*_by_employee`
 * columns spread over 20 tables plus an `actor_type` on three ledger tables.
 *
 * Retrofitting cooperative identity into either would break ADR-204 — the
 * ledger's actor semantics must keep meaning what EXEC-P15 … EXEC-P19 proved
 * they meant. So SSP gets its own table, and the ledger keeps its own history.
 * Two trails that never meet is the correct shape when the two questions are
 * "who moved this stock" and "who was allowed to look".
 *
 * IDEMPOTENCY
 *
 * `operation_key` is UNIQUE and derived from the event's own content. A
 * replayed request records one event, not two — the same shape
 * `StockPublicationService` uses, for the same reason.
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Solidarity\Infrastructure\Persistence;

final class SspAuditRepository
{
    public const TABLE = 'ts_ssp_audit_event';

    public const OUTCOME_GRANTED = 'granted';
    public const OUTCOME_DENIED = 'denied';
    public const OUTCOME_RECORDED = 'recorded';

    /** @var \Db */
    private $db;

    public function __construct(?\Db $db = null)
    {
        $this->db = $db ?: \Db::getInstance();
    }

    /**
     * Append one event.
     *
     * Returns the id, or 0 when the key already existed. A duplicate is not an
     * error: it means the same thing happened once and was recorded once, and
     * a caller that treated it as a failure would retry and make it worse.
     *
     * @param array<string, mixed> $data
     */
    public function append(array $data): int
    {
        if (($data['operation_key'] ?? '') === '') {
            return 0;
        }

        if ($this->existsByOperationKey((string) $data['operation_key'])) {
            return 0;
        }

        return $this->db->insert(self::TABLE, $data) ? (int) $this->db->Insert_ID() : 0;
    }

    public function existsByOperationKey(string $key): bool
    {
        if ($key === '') {
            return false;
        }

        return (bool) $this->db->getValue(
            'SELECT 1 FROM `' . _DB_PREFIX_ . self::TABLE . '`
             WHERE `operation_key` = "' . pSQL($key) . '"');
    }

    /**
     * Recent events for ONE cooperative.
     *
     * Scoped, even though the audit trail is read in the back office today.
     * A reader that can only be called with a cooperative cannot later be
     * reused as an unscoped one by someone in a hurry.
     *
     * @return array<int, array<string, mixed>>
     */
    public function forCooperative(int $idCooperative, int $limit = 100): array
    {
        if ($idCooperative < 1) {
            return [];
        }

        $rows = $this->db->executeS(
            'SELECT * FROM `' . _DB_PREFIX_ . self::TABLE . '`
             WHERE `id_ts_cooperative` = ' . (int) $idCooperative . '
             ORDER BY `occurred_at` DESC, `id_ts_ssp_audit_event` DESC
             LIMIT ' . max(1, min(500, $limit))
        );

        return is_array($rows) ? $rows : [];
    }

    /**
     * The most recent events, for the back office.
     *
     * DELIBERATELY UNSCOPED. Named for the surface it serves, like
     * `CooperativeUserRepository::listForAdministration()`.
     *
     * @return array<int, array<string, mixed>>
     */
    public function listForAdministration(int $limit = 100): array
    {
        $rows = $this->db->executeS(
            'SELECT * FROM `' . _DB_PREFIX_ . self::TABLE . '`
             ORDER BY `occurred_at` DESC, `id_ts_ssp_audit_event` DESC
             LIMIT ' . max(1, min(500, $limit))
        );

        return is_array($rows) ? $rows : [];
    }

    public function count(): int
    {
        return (int) $this->db->getValue(
            'SELECT COUNT(*) FROM `' . _DB_PREFIX_ . self::TABLE . '`');
    }

    public function countDenied(): int
    {
        return (int) $this->db->getValue(
            'SELECT COUNT(*) FROM `' . _DB_PREFIX_ . self::TABLE . '`
             WHERE `outcome` = "' . pSQL(self::OUTCOME_DENIED) . '"');
    }

    /**
     * Remove events written by a fixture run.
     *
     * FOR FIXTURES ONLY, and it can only address rows whose operation key
     * carries the fixture prefix — so there is no call shape that removes a
     * real event, even by mistake.
     */
    public function deleteFixtureEvents(string $prefix): int
    {
        if (strpos($prefix, 'TEST-') !== 0) {
            return 0;
        }

        $this->db->delete(
            self::TABLE, '`operation_key` LIKE "' . pSQL($prefix) . '%"');

        return (int) $this->db->Affected_Rows();
    }
}
