<?php
/**
 * TWIZA Solidarity — the append-only record of what the allocator decided.
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  IT RECORDS REFUSALS, NOT ONLY COMMITS.                                │
 * │                                                                        │
 * │  A revalidation that stopped a stale winner, and a race that was lost  │
 * │  to another process, are the evidence that the safety machinery ran.   │
 * │  A table holding only successes would make the allocator's most        │
 * │  important behaviour invisible.                                        │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * Nothing here ranks, chooses or revalidates. It writes down what already
 * happened, inside the caller's transaction, and reads it back for audit.
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Solidarity\Infrastructure\Persistence;

use Twiza\Solidarity\Domain\Allocation\OperationalOutcome;

final class AllocationDecisionRepository
{
    public const VERSION = 'p17e4-allocation-decision-repository-1.0.0';

    public const TABLE = 'ts_allocation_decision';

    /** @var \Db */
    private $db;

    public function __construct(?\Db $db = null)
    {
        $this->db = $db ?: \Db::getInstance();
    }

    public function tableName(): string
    {
        return _DB_PREFIX_ . self::TABLE;
    }

    public function tableExists(): bool
    {
        return (bool) $this->db->executeS(
            'SHOW TABLES LIKE "' . pSQL($this->tableName()) . '"');
    }

    /**
     * Write one decision.
     *
     * Called inside the orchestrator's transaction so a rolled-back commit
     * takes its provenance row with it: a decision row claiming an assignment
     * that does not exist would be worse than no row at all.
     *
     * @param array<string,mixed> $decision
     */
    public function record(array $decision): int
    {
        $outcome = (string) ($decision['outcome'] ?? '');

        if (!OperationalOutcome::isValid($outcome)) {
            throw new \InvalidArgumentException(
                'Refusing to record an unnamed allocation outcome: ' . $outcome);
        }

        $committed = OperationalOutcome::isCommitted($outcome);
        $assignment = isset($decision['id_assignment']) ? (int) $decision['id_assignment'] : 0;

        /* A committed outcome without an assignment id, or an assignment id on
           an outcome that committed nothing, would each make the table lie
           about what happened. Both are refused rather than normalised. */
        if ($committed && $assignment <= 0) {
            throw new \InvalidArgumentException(
                'A committed decision must name the assignment it created.');
        }

        if (!$committed && $assignment > 0) {
            throw new \InvalidArgumentException(
                'Only a committed decision may name an assignment.');
        }

        $row = [
            'id_ts_allocation_opportunity' => (int) $decision['id_opportunity'],
            'id_order' => (int) ($decision['id_order'] ?? 0),
            'id_order_detail' => (int) ($decision['id_order_detail'] ?? 0),
            'id_ts_order_line_assignment' => $assignment > 0 ? $assignment : null,
            'selected_id_ts_cooperative' => empty($decision['selected_cooperative'])
                ? null : (int) $decision['selected_cooperative'],
            'selected_id_ts_cooperative_product_offer' => empty($decision['selected_offer'])
                ? null : (int) $decision['selected_offer'],
            'policy_id' => pSQL((string) ($decision['policy_id'] ?? '')),
            'policy_version' => pSQL((string) ($decision['policy_version'] ?? '')),
            'policy_parameters' => isset($decision['policy_parameters'])
                ? pSQL(substr((string) $decision['policy_parameters'], 0, 255)) : null,
            'snapshot_fingerprint' => pSQL((string) ($decision['snapshot_fingerprint'] ?? '')),
            'candidate_count' => max(0, (int) ($decision['candidate_count'] ?? 0)),
            'eligible_count' => max(0, (int) ($decision['eligible_count'] ?? 0)),

            /* Never inferred from the counts: the orchestrator says whether the
               policy actually chose between rivals, because a candidate that was
               eligible at snapshot time may have been refused at revalidation. */
            'competitive' => !empty($decision['competitive']) ? 1 : 0,

            'outcome' => pSQL($outcome),
            'explanation' => isset($decision['explanation'])
                ? pSQL(substr((string) $decision['explanation'], 0, 255)) : null,
            'attempt' => max(1, (int) ($decision['attempt'] ?? 1)),
            'fulfilment_execution_mode_snapshot' => empty($decision['execution_mode'])
                ? null : pSQL((string) $decision['execution_mode']),
            'created_by_actor_type' => pSQL((string) ($decision['actor_type'] ?? 'system')),
            'created_by_actor_id' => max(0, (int) ($decision['actor_id'] ?? 0)),
            'created_at' => pSQL(date('Y-m-d H:i:s')),
        ];

        if (!$this->db->insert(self::TABLE, $row, true)) {
            throw new \PrestaShopDatabaseException(
                'The allocation decision could not be recorded.');
        }

        return (int) $this->db->Insert_ID();
    }

    /** @return array<string,mixed>|null */
    public function forAssignment(int $idAssignment): ?array
    {
        if ($idAssignment <= 0 || !$this->tableExists()) {
            return null;
        }

        $row = $this->db->getRow(
            'SELECT * FROM `' . $this->tableName() . '`
              WHERE `id_ts_order_line_assignment` = ' . $idAssignment);

        return is_array($row) && $row !== [] ? $row : null;
    }

    /** @return array<int,array<string,mixed>> */
    public function forOpportunity(int $idOpportunity): array
    {
        if ($idOpportunity <= 0 || !$this->tableExists()) {
            return [];
        }

        return (array) $this->db->executeS(
            'SELECT * FROM `' . $this->tableName() . '`
              WHERE `id_ts_allocation_opportunity` = ' . $idOpportunity . '
              ORDER BY `id_ts_allocation_decision` ASC');
    }

    /** @return array<int,array<string,mixed>> */
    public function forLine(int $idOrderDetail): array
    {
        if ($idOrderDetail <= 0 || !$this->tableExists()) {
            return [];
        }

        return (array) $this->db->executeS(
            'SELECT * FROM `' . $this->tableName() . '`
              WHERE `id_order_detail` = ' . $idOrderDetail . '
              ORDER BY `id_ts_allocation_decision` ASC');
    }

    public function count(): int
    {
        if (!$this->tableExists()) {
            return 0;
        }

        return (int) $this->db->getValue('SELECT COUNT(*) FROM `' . $this->tableName() . '`');
    }

    /**
     * How many authoritative allocations each cooperative has received.
     *
     * The ONLY committed outcomes count (§23). A retried attempt, a failed
     * revalidation and a lost race contribute nothing, so no amount of
     * retrying can inflate a cooperative's fairness history.
     *
     * @return array<int,int> cooperative id => committed allocations
     */
    public function committedPerCooperative(): array
    {
        if (!$this->tableExists()) {
            return [];
        }

        $committed = [];

        foreach (OperationalOutcome::all() as $outcome) {
            if (OperationalOutcome::isCommitted($outcome)) {
                $committed[] = '"' . pSQL($outcome) . '"';
            }
        }

        $out = [];

        foreach ((array) $this->db->executeS(
            'SELECT `selected_id_ts_cooperative` AS id, COUNT(*) AS n
               FROM `' . $this->tableName() . '`
              WHERE `outcome` IN (' . implode(',', $committed) . ')
                AND `selected_id_ts_cooperative` IS NOT NULL
              GROUP BY `selected_id_ts_cooperative`') as $row) {
            $out[(int) $row['id']] = (int) $row['n'];
        }

        return $out;
    }
}
