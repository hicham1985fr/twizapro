<?php
/**
 * TWIZA Solidarity — storing what was published, what it replaced, and why.
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  NOT ONE STATEMENT IN THIS FILE TOUCHES `stock_available`.              │
 * │                                                                         │
 * │  It records the plan and the outcome. The quantity itself is changed by │
 * │  `StockAvailableWriter`, which asks PrestaShop to do it (ADR-191). Two  │
 * │  files, two jobs: one that remembers and one that writes.               │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * `lockPublication()` is the reason a double-click cannot apply a publication
 * twice. It reads the row FOR UPDATE inside the caller's transaction, so the
 * second request waits for the first to commit and then sees `applied` —
 * which is not a status `apply()` accepts.
 *
 * It uses `executeS()` and not `getRow()`. PrestaShop appends `LIMIT 1` to
 * `getRow()`, and `... FOR UPDATE LIMIT 1` is a syntax error — a trap this
 * codebase has fallen into in P9, P10 and P12 (ADR-118).
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Solidarity\Infrastructure\Persistence;

use Twiza\Solidarity\Domain\Coexistence\StockPublicationPolicy;
use Twiza\Solidarity\Domain\Coexistence\StockPublicationStatus;

final class StockPublicationRepository
{
    public const TABLE_PUBLICATION = 'ts_stock_publication';
    public const TABLE_LINE = 'ts_stock_publication_line';
    public const TABLE_RECOVERY = 'ts_stock_publication_recovery';

    /** @var \Db */
    private $db;

    public function __construct(?\Db $db = null)
    {
        $this->db = $db ?: \Db::getInstance();
    }

    /* ═══════════════════════ Publications ═══════════════════════ */

    /** @param array<string, mixed> $data */
    public function create(array $data): int
    {
        return $this->db->insert(self::TABLE_PUBLICATION, $data, true)
            ? (int) $this->db->Insert_ID() : 0;
    }

    /** @return array<string, mixed>|null */
    public function findByCode(string $code): ?array
    {
        $rows = $this->db->executeS(
            'SELECT * FROM `' . _DB_PREFIX_ . self::TABLE_PUBLICATION . '`
             WHERE `code` = "' . pSQL($code) . '"'
        );

        return is_array($rows) && $rows !== [] ? $rows[0] : null;
    }

    /** @return array<string, mixed>|null */
    public function findByOperationKey(string $key): ?array
    {
        $rows = $this->db->executeS(
            'SELECT * FROM `' . _DB_PREFIX_ . self::TABLE_PUBLICATION . '`
             WHERE `operation_key` = "' . pSQL($key) . '"'
        );

        return is_array($rows) && $rows !== [] ? $rows[0] : null;
    }

    /**
     * Read one publication FOR UPDATE.
     *
     * MUST be called inside a transaction, and the caller must not start
     * another one — MySQL has no nested transactions, and a `START
     * TRANSACTION` inside an open one commits it, releasing this very lock.
     *
     * @return array<string, mixed>|null
     */
    public function lockByCode(string $code): ?array
    {
        /* executeS, not getRow. See the class docblock. */
        $rows = $this->db->executeS(
            'SELECT * FROM `' . _DB_PREFIX_ . self::TABLE_PUBLICATION . '`
             WHERE `code` = "' . pSQL($code) . '"
             FOR UPDATE'
        );

        return is_array($rows) && $rows !== [] ? $rows[0] : null;
    }

    /** @param array<string, mixed> $data */
    public function update(int $id, array $data): bool
    {
        return (bool) $this->db->update(self::TABLE_PUBLICATION, $data,
            '`id_ts_stock_publication` = ' . (int) $id, 0, true);
    }

    /**
     * Publications, newest first.
     *
     * @return array<int, array<string, mixed>>
     */
    public function recent(int $limit = 20): array
    {
        $rows = $this->db->executeS(
            'SELECT * FROM `' . _DB_PREFIX_ . self::TABLE_PUBLICATION . '`
             ORDER BY `planned_at` DESC, `id_ts_stock_publication` DESC
             LIMIT ' . max(1, min(200, $limit))
        );

        return is_array($rows) ? $rows : [];
    }

    /**
     * Is a plan already open — drafted, approved, or being applied?
     *
     * Asked before planning a new one. Two open plans would each hold a
     * `previous_quantity` read at a different moment, and applying the second
     * after the first would either be refused row by row as stale or, worse,
     * record a "previous" quantity that was itself put there by the first.
     *
     * One at a time, and the operator finishes or cancels the one they have.
     *
     * @return array<string, mixed>|null
     */
    public function openPlan(): ?array
    {
        $rows = $this->db->executeS(
            'SELECT * FROM `' . _DB_PREFIX_ . self::TABLE_PUBLICATION . '`
             WHERE `status` IN ("' . pSQL(StockPublicationStatus::DRAFT) . '",
                                "' . pSQL(StockPublicationStatus::APPROVED) . '",
                                "' . pSQL(StockPublicationStatus::APPLYING) . '")
             ORDER BY `planned_at` ASC
             LIMIT 1'
        );

        return is_array($rows) && $rows !== [] ? $rows[0] : null;
    }

    /* ═══════════════════════ Lines ═══════════════════════ */

    /** @param array<string, mixed> $data */
    public function createLine(array $data): int
    {
        return $this->db->insert(self::TABLE_LINE, $data, true)
            ? (int) $this->db->Insert_ID() : 0;
    }

    /** @return array<string, mixed>|null */
    public function findLineByOperationKey(string $key): ?array
    {
        $rows = $this->db->executeS(
            'SELECT * FROM `' . _DB_PREFIX_ . self::TABLE_LINE . '`
             WHERE `operation_key` = "' . pSQL($key) . '"'
        );

        return is_array($rows) && $rows !== [] ? $rows[0] : null;
    }

    /**
     * Every line of a publication, in a TOTAL order.
     *
     * The sort ends on the primary key on purpose. `usort` is not stable in
     * PHP and neither is MySQL's ordering of ties, and a plan that listed its
     * lines differently on each read would be impossible to review against
     * itself (ADR-131).
     *
     * @return array<int, array<string, mixed>>
     */
    public function lines(int $idPublication, int $limit = 2000): array
    {
        $rows = $this->db->executeS(
            'SELECT * FROM `' . _DB_PREFIX_ . self::TABLE_LINE . '`
             WHERE `id_ts_stock_publication` = ' . (int) $idPublication . '
             ORDER BY `decision` ASC, `id_product` ASC, `id_product_attribute` ASC,
                      `id_ts_stock_publication_line` ASC
             LIMIT ' . max(1, min(5000, $limit))
        );

        return is_array($rows) ? $rows : [];
    }

    /**
     * The lines a publication intends to write, locked.
     *
     * FOR UPDATE again, and for the same reason as the publication row: two
     * requests applying the same plan must not each read "not applied yet".
     *
     * @return array<int, array<string, mixed>>
     */
    public function lockApplicableLines(int $idPublication): array
    {
        $rows = $this->db->executeS(
            'SELECT * FROM `' . _DB_PREFIX_ . self::TABLE_LINE . '`
             WHERE `id_ts_stock_publication` = ' . (int) $idPublication . '
               AND `decision` = "' . pSQL(StockPublicationPolicy::DECISION_APPLY) . '"
               AND `applied` = 0
             ORDER BY `id_product` ASC, `id_product_attribute` ASC,
                      `id_ts_stock_publication_line` ASC
             FOR UPDATE'
        );

        return is_array($rows) ? $rows : [];
    }

    /**
     * The lines that were written and not yet restored, newest first.
     *
     * Reverse order, because restoring is undoing: the last change made is the
     * first one taken back.
     *
     * @return array<int, array<string, mixed>>
     */
    public function lockRevertibleLines(int $idPublication): array
    {
        $rows = $this->db->executeS(
            'SELECT * FROM `' . _DB_PREFIX_ . self::TABLE_LINE . '`
             WHERE `id_ts_stock_publication` = ' . (int) $idPublication . '
               AND `applied` = 1 AND `reverted` = 0
             ORDER BY `id_ts_stock_publication_line` DESC
             FOR UPDATE'
        );

        return is_array($rows) ? $rows : [];
    }

    /** @param array<string, mixed> $data */
    public function updateLine(int $id, array $data): bool
    {
        return (bool) $this->db->update(self::TABLE_LINE, $data,
            '`id_ts_stock_publication_line` = ' . (int) $id, 0, true);
    }

    /**
     * How a publication's lines came out.
     *
     * @return array<string, int>
     */
    public function lineCounts(int $idPublication): array
    {
        $rows = $this->db->executeS(
            'SELECT
                COUNT(*) AS `planned`,
                SUM(CASE WHEN `decision` = "' . pSQL(StockPublicationPolicy::DECISION_APPLY) . '"
                    THEN 1 ELSE 0 END) AS `intended`,
                SUM(CASE WHEN `applied` = 1 THEN 1 ELSE 0 END) AS `applied`,
                SUM(CASE WHEN `decision` = "' . pSQL(StockPublicationPolicy::DECISION_SKIP) . '"
                    THEN 1 ELSE 0 END) AS `skipped`,
                SUM(CASE WHEN `failure` <> "" THEN 1 ELSE 0 END) AS `failed`,
                SUM(CASE WHEN `reverted` = 1 THEN 1 ELSE 0 END) AS `reverted`,
                SUM(CASE WHEN `applied` = 1 THEN `delta` ELSE 0 END) AS `units_delta`
             FROM `' . _DB_PREFIX_ . self::TABLE_LINE . '`
             WHERE `id_ts_stock_publication` = ' . (int) $idPublication
        );

        $row = is_array($rows) && $rows !== [] ? $rows[0] : [];

        return [
            'planned' => (int) ($row['planned'] ?? 0),
            'intended' => (int) ($row['intended'] ?? 0),
            'applied' => (int) ($row['applied'] ?? 0),
            'skipped' => (int) ($row['skipped'] ?? 0),
            'failed' => (int) ($row['failed'] ?? 0),
            'reverted' => (int) ($row['reverted'] ?? 0),
            'units_delta' => (int) ($row['units_delta'] ?? 0),
        ];
    }

    /* ═══════════════════════ Recovery ═══════════════════════ */

    /** @param array<string, mixed> $data */
    public function createRecovery(array $data): int
    {
        return $this->db->insert(self::TABLE_RECOVERY, $data, true)
            ? (int) $this->db->Insert_ID() : 0;
    }

    /** @param array<string, mixed> $data */
    public function updateRecovery(int $id, array $data): bool
    {
        return (bool) $this->db->update(self::TABLE_RECOVERY, $data,
            '`id_ts_stock_publication_recovery` = ' . (int) $id, 0, true);
    }

    /** @return array<string, mixed>|null */
    public function findRecoveryByOperationKey(string $key): ?array
    {
        $rows = $this->db->executeS(
            'SELECT * FROM `' . _DB_PREFIX_ . self::TABLE_RECOVERY . '`
             WHERE `operation_key` = "' . pSQL($key) . '"'
        );

        return is_array($rows) && $rows !== [] ? $rows[0] : null;
    }

    /**
     * Every recovery attempt on one publication, oldest first.
     *
     * Oldest first because they are read as a story: what stopped, what the
     * first attempt found, what the second one had left to do.
     *
     * @return array<int, array<string, mixed>>
     */
    public function recoveries(int $idPublication, int $limit = 50): array
    {
        $rows = $this->db->executeS(
            'SELECT * FROM `' . _DB_PREFIX_ . self::TABLE_RECOVERY . '`
             WHERE `id_ts_stock_publication` = ' . (int) $idPublication . '
             ORDER BY `attempt_number` ASC, `id_ts_stock_publication_recovery` ASC
             LIMIT ' . max(1, min(200, $limit))
        );

        return is_array($rows) ? $rows : [];
    }

    /**
     * Publications that stopped and can be finished.
     *
     * `applying` is a claim nobody released. `partially_applied` is a run that
     * finished leaving lines behind. Both are only interesting here if
     * something is actually outstanding — a publication with no unapplied line
     * needs finalising, not writing, and the caller tells them apart by the
     * count this returns.
     *
     * @return array<int, array<string, mixed>>
     */
    public function recoverable(int $limit = 50): array
    {
        $rows = $this->db->executeS(
            'SELECT p.*,
                    (SELECT COUNT(*) FROM `' . _DB_PREFIX_ . self::TABLE_LINE . '` l
                      WHERE l.`id_ts_stock_publication` = p.`id_ts_stock_publication`
                        AND l.`decision` = "' . pSQL(StockPublicationPolicy::DECISION_APPLY) . '"
                        AND l.`applied` = 0) AS `lines_outstanding`
             FROM `' . _DB_PREFIX_ . self::TABLE_PUBLICATION . '` p
             WHERE p.`status` IN ("' . pSQL(StockPublicationStatus::APPLYING) . '",
                                  "' . pSQL(StockPublicationStatus::PARTIALLY_APPLIED) . '")
             ORDER BY p.`claimed_at` ASC, p.`id_ts_stock_publication` ASC
             LIMIT ' . max(1, min(200, $limit))
        );

        return is_array($rows) ? $rows : [];
    }

    /** How many publications are sitting in a claim nobody released. */
    public function countStuck(): int
    {
        return (int) $this->db->getValue(
            'SELECT COUNT(*) FROM `' . _DB_PREFIX_ . self::TABLE_PUBLICATION . '`
             WHERE `status` = "' . pSQL(StockPublicationStatus::APPLYING) . '"');
    }

    public function countRecoveries(): int
    {
        return (int) $this->db->getValue(
            'SELECT COUNT(*) FROM `' . _DB_PREFIX_ . self::TABLE_RECOVERY . '`');
    }

    /* ═══════════════════════ Codes and counts ═══════════════════════ */

    public function nextCode(string $now): string
    {
        return 'PUB-' . date('Ymd', strtotime($now)) . '-' . strtoupper(bin2hex(random_bytes(3)));
    }

    public function countPublications(): int
    {
        return (int) $this->db->getValue(
            'SELECT COUNT(*) FROM `' . _DB_PREFIX_ . self::TABLE_PUBLICATION . '`');
    }

    public function countLines(): int
    {
        return (int) $this->db->getValue(
            'SELECT COUNT(*) FROM `' . _DB_PREFIX_ . self::TABLE_LINE . '`');
    }

    /* ═══════════════════════ Usage guards ═══════════════════════ */

    /**
     * Publication lines naming one product.
     *
     * A publication is evidence that a quantity was changed and by whom. It
     * survives the product leaving TWIZA's tracking, which is exactly when
     * somebody would want to read it.
     *
     * @return array<string, int>
     */
    public function productUsage(int $idProduct): array
    {
        return ['publication_lines' => (int) $this->db->getValue(
            'SELECT COUNT(*) FROM `' . _DB_PREFIX_ . self::TABLE_LINE . '`
             WHERE `id_product` = ' . (int) $idProduct)];
    }

    /* ═══════════════════════ Fixtures ═══════════════════════ */

    /**
     * Remove one publication and its lines.
     *
     * FOR FIXTURES. There is no operator-facing delete: a publication records
     * that a customer-facing number was changed, and deleting it would remove
     * the evidence of the change while the change itself remained.
     *
     * Lines first, then the publication — the dependency order, so a failure
     * halfway leaves an empty publication rather than orphaned lines.
     */
    public function deleteForFixture(string $code): array
    {
        $publication = $this->findByCode($code);

        if ($publication === null) {
            return ['publication' => 0, 'lines' => 0, 'recoveries' => 0];
        }

        $id = (int) $publication['id_ts_stock_publication'];

        /* Recoveries first: they name the publication, and a fixture that
           removed the parent first would leave them pointing at nothing. */
        $this->db->delete(self::TABLE_RECOVERY, '`id_ts_stock_publication` = ' . $id);
        $recoveries = (int) $this->db->Affected_Rows();

        $this->db->delete(self::TABLE_LINE, '`id_ts_stock_publication` = ' . $id);
        $lines = (int) $this->db->Affected_Rows();

        $this->db->delete(self::TABLE_PUBLICATION, '`id_ts_stock_publication` = ' . $id);
        $publications = (int) $this->db->Affected_Rows();

        return ['publication' => $publications, 'lines' => $lines, 'recoveries' => $recoveries];
    }
}
