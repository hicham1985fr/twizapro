<?php
/**
 * TWIZA Solidarity — reading and writing till sessions and their movements.
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  THE UNIQUE INDEX IS THE ENFORCEMENT, NOT THIS CLASS.                  │
 * │                                                                        │
 * │  `open_point_key` carries the sales point id while a session is open   │
 * │  and NULL once it closes, under `uq_ts_till_open_point`. So a second   │
 * │  open drawer at one counter is refused by MySQL — a check in PHP can   │
 * │  be raced by two cashiers pressing « open » in the same second, and    │
 * │  the losing one would get a session nobody could reconcile.            │
 * │                                                                        │
 * │  `openFor()` below is a CONVENIENCE for screens. It is never the       │
 * │  protection.                                                           │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * MONEY LEAVES HERE AS A STRING AND ARRIVES AS ONE. `DECIMAL(20,6)` comes
 * back from MySQL as a string already; nothing in this file casts one to a
 * float on the way past, because `TillPolicy` compares amounts by identity as
 * well as by value and a round trip through a float loses that.
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Solidarity\Infrastructure\Persistence;

use Twiza\Solidarity\Domain\Till\PaymentMethod;
use Twiza\Solidarity\Domain\Till\TillMovementType;
use Twiza\Solidarity\Domain\Till\TillPolicy;
use Twiza\Solidarity\Domain\Till\TillSessionStatus;

final class TillRepository
{
    public const SESSION_TABLE = 'ts_till_session';
    public const MOVEMENT_TABLE = 'ts_till_movement';
    public const TENDER_TABLE = 'ts_till_tender';

    /** @var \Db */
    private $db;

    public function __construct(?\Db $db = null)
    {
        $this->db = $db ?? \Db::getInstance();
    }

    /* ── reading ──────────────────────────────────────────────────────── */

    /**
     * The open session at a point, or null.
     *
     * @return array<string, mixed>|null
     */
    public function openFor(int $salesPointId): ?array
    {
        if ($salesPointId < 1) {
            return null;
        }

        $row = $this->db->getRow(
            'SELECT * FROM `' . _DB_PREFIX_ . self::SESSION_TABLE . '`
              WHERE `id_ts_sales_point` = ' . $salesPointId . '
                AND `session_status` = \'' . pSQL(TillSessionStatus::OPEN) . '\''
        );

        return is_array($row) && $row !== [] ? $row : null;
    }

    /** @return array<string, mixed>|null */
    public function find(int $id): ?array
    {
        if ($id < 1) {
            return null;
        }

        $row = $this->db->getRow(
            'SELECT * FROM `' . _DB_PREFIX_ . self::SESSION_TABLE . '`
              WHERE `id_ts_till_session` = ' . $id
        );

        return is_array($row) && $row !== [] ? $row : null;
    }

    /**
     * The movements of one session, oldest first.
     *
     * Oldest first because a Z report is read down the page in the order the
     * day happened, and because `TillPolicy::expectedAmount()` sums them in
     * whatever order it is given — the order is for the reader, not the sum.
     *
     * @return array<int, array<string, mixed>>
     */
    public function movementsFor(int $sessionId): array
    {
        if ($sessionId < 1) {
            return [];
        }

        $rows = $this->db->executeS(
            'SELECT * FROM `' . _DB_PREFIX_ . self::MOVEMENT_TABLE . '`
              WHERE `id_ts_till_session` = ' . $sessionId . '
              ORDER BY `occurred_at` ASC, `id_ts_till_movement` ASC'
        );

        return is_array($rows) ? $rows : [];
    }

    /**
     * Sessions at a point, newest first, for the list a screen shows.
     *
     * @return array<int, array<string, mixed>>
     */
    public function recentFor(int $salesPointId, int $limit = 20): array
    {
        if ($salesPointId < 1) {
            return [];
        }

        $rows = $this->db->executeS(
            'SELECT s.*,
                    CONCAT(o.`firstname`, \' \', o.`lastname`) AS `opened_by`,
                    CONCAT(c.`firstname`, \' \', c.`lastname`) AS `closed_by`,
                    (SELECT COUNT(*) FROM `' . _DB_PREFIX_ . self::MOVEMENT_TABLE . '` m
                      WHERE m.`id_ts_till_session` = s.`id_ts_till_session`) AS `movement_count`
               FROM `' . _DB_PREFIX_ . self::SESSION_TABLE . '` s
               LEFT JOIN `' . _DB_PREFIX_ . 'employee` o ON o.`id_employee` = s.`opened_by_employee`
               LEFT JOIN `' . _DB_PREFIX_ . 'employee` c ON c.`id_employee` = s.`closed_by_employee`
              WHERE s.`id_ts_sales_point` = ' . $salesPointId . '
              ORDER BY s.`opened_at` DESC
              LIMIT ' . max(1, min(100, $limit))
        );

        return is_array($rows) ? $rows : [];
    }

    /**
     * The id of the most recent session at a point, open or closed.
     *
     * Read for ONE purpose: to tell « the same click, twice » apart from
     * « opened, closed, and opened again ». See the operation key in
     * `TillSessionService::open()`.
     */
    public function lastSessionIdAt(int $salesPointId): int
    {
        if ($salesPointId < 1) {
            return 0;
        }

        return (int) $this->db->getValue(
            'SELECT `id_ts_till_session` FROM `' . _DB_PREFIX_ . self::SESSION_TABLE . '`
              WHERE `id_ts_sales_point` = ' . $salesPointId . '
              ORDER BY `id_ts_till_session` DESC'
        );
    }

    /** Has this operation key already been used for a session? */
    public function sessionByOperationKey(string $key): ?array
    {
        if ($key === '') {
            return null;
        }

        $row = $this->db->getRow(
            'SELECT * FROM `' . _DB_PREFIX_ . self::SESSION_TABLE . '`
              WHERE `operation_key` = \'' . pSQL($key) . '\''
        );

        return is_array($row) && $row !== [] ? $row : null;
    }

    /** And for a movement? */
    public function movementByOperationKey(string $key): ?array
    {
        if ($key === '') {
            return null;
        }

        $row = $this->db->getRow(
            'SELECT * FROM `' . _DB_PREFIX_ . self::MOVEMENT_TABLE . '`
              WHERE `operation_key` = \'' . pSQL($key) . '\''
        );

        return is_array($row) && $row !== [] ? $row : null;
    }

    /**
     * One session's movements, with the names a reader needs.
     *
     * `movementsFor()` returns the rows and nothing else, and the arithmetic
     * uses that — a policy must not be able to see an employee's name or an
     * order reference and quietly start depending on one. THIS is the reading
     * for a screen, and the extra columns are LEFT JOINed so a movement whose
     * order was since deleted still appears rather than vanishing from a
     * report that is supposed to account for everything.
     *
     * @return array<int, array<string, mixed>>
     */
    public function movementDetailsFor(int $sessionId): array
    {
        if ($sessionId < 1) {
            return [];
        }

        $rows = $this->db->executeS(
            'SELECT m.*,
                    o.`reference` AS `order_reference`,
                    CONCAT(e.`firstname`, \' \', e.`lastname`) AS `recorded_by`
               FROM `' . _DB_PREFIX_ . self::MOVEMENT_TABLE . '` m
               LEFT JOIN `' . _DB_PREFIX_ . 'orders` o ON o.`id_order` = m.`id_order`
               LEFT JOIN `' . _DB_PREFIX_ . 'employee` e ON e.`id_employee` = m.`recorded_by_employee`
              WHERE m.`id_ts_till_session` = ' . $sessionId . '
              ORDER BY m.`occurred_at` ASC, m.`id_ts_till_movement` ASC'
        );

        return is_array($rows) ? $rows : [];
    }

    /**
     * The counter sales at one point that no drawer counted.
     *
     * The global count already exists for diagnostics. This is the LIST, and
     * it belongs on the Z report rather than beside it: a report that showed
     * only what a session caught would be flattering, and the number it left
     * out is the one that decides whether the session should become mandatory
     * (owner decision D-2).
     *
     * @return array<int, array<string, mixed>>
     */
    public function unattachedCounterSalesFor(int $salesPointId, int $limit = 50): array
    {
        if ($salesPointId < 1) {
            return [];
        }

        $rows = $this->db->executeS(
            'SELECT o.`id_order`, o.`reference`, o.`total_paid`, o.`date_add`
               FROM `' . _DB_PREFIX_ . 'orders` o
               JOIN `' . _DB_PREFIX_ . 'ts_cart_context` c ON c.`id_cart` = o.`id_cart`
              WHERE c.`sales_channel` = \'pos_counter\'
                AND c.`origin_sales_point_id` = ' . $salesPointId . '
                AND NOT EXISTS (
                    SELECT 1 FROM `' . _DB_PREFIX_ . self::MOVEMENT_TABLE . '` m
                     WHERE m.`id_order` = o.`id_order`)
              ORDER BY o.`id_order` DESC
              LIMIT ' . max(1, min(200, $limit))
        );

        return is_array($rows) ? $rows : [];
    }

    /* ── writing ──────────────────────────────────────────────────────── */

    /**
     * Open a drawer.
     *
     * Returns the new id, or 0 when the insert was refused — which on this
     * table almost always means the unique index caught a second open session
     * at the same point. The caller reads that as « somebody else has it »,
     * not as a database error, because that is what it is.
     */
    public function open(int $salesPointId, int $employeeId, string $openingFloat, string $operationKey): int
    {
        if ($salesPointId < 1 || $employeeId < 1 || $operationKey === '') {
            return 0;
        }

        $now = date('Y-m-d H:i:s');

        $ok = $this->db->insert(self::SESSION_TABLE, [
            'id_ts_sales_point' => $salesPointId,
            'session_status' => pSQL(TillSessionStatus::OPEN),
            'opening_float' => pSQL(TillPolicy::normalise($openingFloat)),
            'opened_by_employee' => $employeeId,
            'opened_at' => pSQL($now),
            /* The point id WHILE OPEN, so the unique index bites. */
            'open_point_key' => pSQL((string) $salesPointId),
            'operation_key' => pSQL($operationKey),
            'created_at' => pSQL($now),
            'updated_at' => pSQL($now),
        ], false, true, \Db::INSERT_IGNORE);

        return $ok ? (int) $this->db->Insert_ID() : 0;
    }

    /**
     * Close it, with everything the count produced.
     *
     * `open_point_key` goes to NULL in the same statement that sets the
     * status, so the index releases the point at the instant the drawer does.
     * Two statements would leave a window in which the counter has no open
     * session and cannot be opened either.
     */
    public function close(
        int $sessionId,
        int $employeeId,
        string $counted,
        string $expected,
        string $difference,
        string $reason
    ): bool {
        if ($sessionId < 1 || $employeeId < 1) {
            return false;
        }

        $now = date('Y-m-d H:i:s');

        return (bool) $this->db->execute(
            'UPDATE `' . _DB_PREFIX_ . self::SESSION_TABLE . '`
                SET `session_status` = \'' . pSQL(TillSessionStatus::CLOSED) . '\',
                    `counted_amount` = \'' . pSQL(TillPolicy::normalise($counted)) . '\',
                    `expected_amount` = \'' . pSQL(TillPolicy::normalise($expected)) . '\',
                    `difference` = \'' . pSQL(TillPolicy::normalise($difference)) . '\',
                    `difference_reason` = ' . ($reason === '' ? 'NULL' : '\'' . pSQL($reason) . '\'') . ',
                    `closed_by_employee` = ' . $employeeId . ',
                    `closed_at` = \'' . pSQL($now) . '\',
                    `open_point_key` = NULL,
                    `updated_at` = \'' . pSQL($now) . '\'
              WHERE `id_ts_till_session` = ' . $sessionId . '
                AND `session_status` = \'' . pSQL(TillSessionStatus::OPEN) . '\''
        );
    }

    /**
     * Record a movement against an open session.
     *
     * `INSERT IGNORE` on a unique operation key: a retried sale must not
     * produce a second row, and the caller finds the first one by asking
     * `movementByOperationKey()` rather than by counting affected rows.
     */
    public function recordMovement(
        int $sessionId,
        string $type,
        string $amount,
        int $employeeId,
        string $operationKey,
        ?int $idOrder = null,
        ?string $tender = null,
        ?string $change = null,
        string $method = 'cash',
        string $note = '',
        ?string $cash = null,
        array $tenders = []
    ): int {
        if ($sessionId < 1 || $employeeId < 1 || $operationKey === '') {
            return 0;
        }

        if (!TillMovementType::isValid($type)) {
            return 0;
        }

        $now = date('Y-m-d H:i:s');

        $fields = [
            'id_ts_till_session' => $sessionId,
            'movement_type' => pSQL($type),
            'amount' => pSQL(TillPolicy::normalise($amount)),
            'payment_method' => pSQL($method),
            'recorded_by_employee' => $employeeId,
            'occurred_at' => pSQL($now),
            'operation_key' => pSQL($operationKey),
            'created_at' => pSQL($now),
        ];

        /* ABSENT AND ZERO STAY DISTINCT. A sale rung before the screen asked
           for a tender has neither figure, and writing 0.000000 would claim a
           customer handed over nothing and got nothing back. */
        if ($idOrder !== null && $idOrder > 0) {
            $fields['id_order'] = $idOrder;
        }

        if ($tender !== null) {
            $fields['tender_amount'] = pSQL(TillPolicy::normalise($tender));
        }

        if ($change !== null) {
            $fields['change_amount'] = pSQL(TillPolicy::normalise($change));
        }

        /* WHAT OF THIS SALE REACHED THE DRAWER. Null on a movement that
           predates D-4, and `TillPolicy::expectedAmount()` falls back to
           the amount for those — which is what they were. Writing the
           amount here instead would make a legacy row indistinguishable
           from one a counter computed. */
        if ($cash !== null) {
            $fields['cash_amount'] = pSQL(TillPolicy::normalise($cash));
        }

        if ($note !== '') {
            $fields['note'] = pSQL($note);
        }

        $ok = $this->db->insert(self::MOVEMENT_TABLE, $fields, false, true, \Db::INSERT_IGNORE);

        if (!$ok) {
            return 0;
        }

        $id = (int) $this->db->Insert_ID();

        /* ── THE PARTS, AFTER THE MOVEMENT AND KEYED TO IT ──
           Written only when the movement was, so a refused INSERT IGNORE
           (a retried sale) leaves no orphan parts behind. A second
           attempt finds the first movement by its operation key and never
           reaches here. */
        if ($id > 0 && $tenders !== []) {
            $this->recordTenders($id, $tenders);
        }

        return $id;
    }

    /**
     * The parts one payment was made of.
     *
     * @param array<int, array{method: string, amount: string, reference?: string}> $tenders
     */
    public function recordTenders(int $movementId, array $tenders): int
    {
        if ($movementId < 1) {
            return 0;
        }

        $now = date('Y-m-d H:i:s');
        $written = 0;

        foreach ($tenders as $tender) {
            $method = (string) ($tender['method'] ?? '');

            if (!PaymentMethod::isValid($method)) {
                continue;
            }

            $fields = [
                'id_ts_till_movement' => $movementId,
                'payment_method' => pSQL($method),
                'amount' => pSQL(TillPolicy::normalise((string) ($tender['amount'] ?? '0'))),
                'created_at' => pSQL($now),
            ];

            /* ABSENT, not ''. A cash tender has no reference to give and
               an empty string would read as « a reference nobody typed »,
               which is a different fact about a card. */
            $reference = trim((string) ($tender['reference'] ?? ''));

            if ($reference !== '' && PaymentMethod::carriesReference($method)) {
                $fields['reference'] = pSQL($reference);
            }

            if ($this->db->insert(self::TENDER_TABLE, $fields)) {
                ++$written;
            }
        }

        return $written;
    }

    /**
     * The parts of one movement, or of many at once.
     *
     * @param array<int, int> $movementIds
     *
     * @return array<int, array<int, array<string, mixed>>> keyed by movement id
     */
    public function tendersFor(array $movementIds): array
    {
        $ids = array_values(array_unique(array_map('intval', $movementIds)));
        $ids = array_values(array_filter($ids, static function (int $id): bool {
            return $id > 0;
        }));

        if ($ids === []) {
            return [];
        }

        $rows = $this->db->executeS(
            'SELECT * FROM `' . _DB_PREFIX_ . self::TENDER_TABLE . '`
              WHERE `id_ts_till_movement` IN (' . implode(', ', $ids) . ')
              ORDER BY `id_ts_till_tender` ASC'
        );

        $byMovement = [];

        foreach (is_array($rows) ? $rows : [] as $row) {
            $byMovement[(int) $row['id_ts_till_movement']][] = $row;
        }

        return $byMovement;
    }

    /* ── counting, for screens and diagnostics ────────────────────────── */

    public function countOpen(): int
    {
        return (int) $this->db->getValue(
            'SELECT COUNT(*) FROM `' . _DB_PREFIX_ . self::SESSION_TABLE . '`
              WHERE `session_status` = \'' . pSQL(TillSessionStatus::OPEN) . '\''
        );
    }

    /** Counter sales that named no session at all — the advisory cost. */
    public function unattachedCounterSales(): int
    {
        return (int) $this->db->getValue(
            'SELECT COUNT(*) FROM `' . _DB_PREFIX_ . 'orders` o
               JOIN `' . _DB_PREFIX_ . 'ts_cart_context` c ON c.`id_cart` = o.`id_cart`
              WHERE c.`sales_channel` = \'pos_counter\'
                AND NOT EXISTS (
                    SELECT 1 FROM `' . _DB_PREFIX_ . self::MOVEMENT_TABLE . '` m
                     WHERE m.`id_order` = o.`id_order`)'
        );
    }
}
