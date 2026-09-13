<?php
/**
 * TWIZA Solidarity — what a drawer must never be.
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  EVERY OTHER MONEY SURFACE IN THIS MODULE HAS THESE. A TILL WITHOUT    │
 * │  THEM IS A TILL WHOSE NUMBERS NOBODY WILL TRUST THE FIRST TIME THEY    │
 * │  DISAGREE.                                                             │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * THE DIVISION BETWEEN ERROR AND WARNING
 *
 * An ERROR is a contradiction in the data — a row that says two things at
 * once, or a figure that does not follow from the rows it was computed from.
 * Somebody has to look at those.
 *
 * A WARNING is work that has not been done: a drawer still open from
 * yesterday, a sale nobody counted. Those go down on their own as the shop is
 * used, and turning them red would teach people to ignore red.
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Solidarity\Infrastructure\Persistence;

use Twiza\Solidarity\Domain\Till\TillMovementType;
use Twiza\Solidarity\Domain\Till\TillPolicy;
use Twiza\Solidarity\Domain\Till\TillSessionStatus;

final class TillIntegrityRepository
{
    private const SEVERITY_ERROR = 'error';
    private const SEVERITY_WARNING = 'warning';

    /** A drawer left open longer than this is a warning, not a fault. */
    private const STALE_HOURS = 24;

    /** @var \Db */
    private $db;

    public function __construct(?\Db $db = null)
    {
        $this->db = $db ?? \Db::getInstance();
    }

    /** @return array<int, array{key:string,severity:string,count:int,sample:string,target:string}> */
    public function runAll(): array
    {
        if (!$this->tableExists(TillRepository::SESSION_TABLE)) {
            return [];
        }

        return [
            $this->closedWithoutCount(),
            $this->differenceWithoutReason(),
            $this->differenceDoesNotFollow(),
            $this->openCarryingClosure(),
            $this->movementOnClosedSession(),
            $this->movementWithNoSession(),
            $this->unknownMovementType(),
            $this->negativeAmount(),
            $this->changeDoesNotFollow(),
            $this->staleOpenSession(),
            $this->counterSaleWithNoMovement(),
        ];
    }

    /* ── errors: a row saying two things at once ──────────────────────── */

    /** Closed, and nobody wrote down what was in it. */
    private function closedWithoutCount(): array
    {
        return $this->count('till_closed_without_count', self::SEVERITY_ERROR,
            'FROM `' . _DB_PREFIX_ . TillRepository::SESSION_TABLE . '`
             WHERE `session_status` = \'' . pSQL(TillSessionStatus::CLOSED) . '\'
               AND (`counted_amount` IS NULL OR `closed_by_employee` IS NULL
                    OR `closed_at` IS NULL)',
            '`id_ts_till_session`');
    }

    /**
     * A difference with nothing said about it.
     *
     * The service refuses this, in either direction. A row that carries one
     * anyway was written around the service.
     */
    private function differenceWithoutReason(): array
    {
        return $this->count('till_difference_without_reason', self::SEVERITY_ERROR,
            'FROM `' . _DB_PREFIX_ . TillRepository::SESSION_TABLE . '`
             WHERE `session_status` = \'' . pSQL(TillSessionStatus::CLOSED) . '\'
               AND `difference` IS NOT NULL
               AND `difference` <> 0
               AND (`difference_reason` IS NULL OR `difference_reason` = \'\')',
            '`id_ts_till_session`');
    }

    /**
     * The arithmetic that was written down does not follow from the two
     * figures beside it.
     *
     * counted − expected = difference, and if it does not, one of the three
     * was edited after the fact.
     */
    private function differenceDoesNotFollow(): array
    {
        return $this->count('till_difference_does_not_follow', self::SEVERITY_ERROR,
            'FROM `' . _DB_PREFIX_ . TillRepository::SESSION_TABLE . '`
             WHERE `session_status` = \'' . pSQL(TillSessionStatus::CLOSED) . '\'
               AND `counted_amount` IS NOT NULL
               AND `expected_amount` IS NOT NULL
               AND `difference` IS NOT NULL
               AND ABS((`counted_amount` - `expected_amount`) - `difference`) > 0.000001',
            '`id_ts_till_session`');
    }

    /**
     * Open, and carrying the marks of having been closed.
     *
     * `open_point_key` must hold the point while open and NULL once closed;
     * a row that is open with it NULL has escaped the unique index, which
     * means a second drawer could be opened at the same counter.
     */
    private function openCarryingClosure(): array
    {
        return $this->count('till_open_carrying_closure', self::SEVERITY_ERROR,
            'FROM `' . _DB_PREFIX_ . TillRepository::SESSION_TABLE . '`
             WHERE `session_status` = \'' . pSQL(TillSessionStatus::OPEN) . '\'
               AND (`closed_at` IS NOT NULL OR `closed_by_employee` IS NOT NULL
                    OR `counted_amount` IS NOT NULL OR `open_point_key` IS NULL)',
            '`id_ts_till_session`');
    }

    /** A movement against a drawer somebody had already counted and signed for. */
    private function movementOnClosedSession(): array
    {
        if (!$this->tableExists(TillRepository::MOVEMENT_TABLE)) {
            return $this->result('till_movement_on_closed_session', self::SEVERITY_ERROR, 0, '',
                '`id_ts_till_movement`');
        }

        return $this->count('till_movement_on_closed_session', self::SEVERITY_ERROR,
            'FROM `' . _DB_PREFIX_ . TillRepository::MOVEMENT_TABLE . '` m
             JOIN `' . _DB_PREFIX_ . TillRepository::SESSION_TABLE . '` s
               ON s.`id_ts_till_session` = m.`id_ts_till_session`
             WHERE s.`session_status` = \'' . pSQL(TillSessionStatus::CLOSED) . '\'
               AND m.`occurred_at` > s.`closed_at`',
            'm.`id_ts_till_movement`');
    }

    /** A movement naming a session that does not exist. */
    private function movementWithNoSession(): array
    {
        if (!$this->tableExists(TillRepository::MOVEMENT_TABLE)) {
            return $this->result('till_movement_without_session', self::SEVERITY_ERROR, 0, '',
                '`id_ts_till_movement`');
        }

        return $this->count('till_movement_without_session', self::SEVERITY_ERROR,
            'FROM `' . _DB_PREFIX_ . TillRepository::MOVEMENT_TABLE . '` m
             LEFT JOIN `' . _DB_PREFIX_ . TillRepository::SESSION_TABLE . '` s
               ON s.`id_ts_till_session` = m.`id_ts_till_session`
             WHERE s.`id_ts_till_session` IS NULL',
            'm.`id_ts_till_movement`');
    }

    /**
     * A movement whose type the domain does not know.
     *
     * `TillPolicy::expectedAmount()` THROWS on one of these rather than
     * guessing a direction, so a single such row makes every Z report at that
     * point fail loudly. Better to see it here first.
     */
    private function unknownMovementType(): array
    {
        if (!$this->tableExists(TillRepository::MOVEMENT_TABLE)) {
            return $this->result('till_movement_unknown_type', self::SEVERITY_ERROR, 0, '',
                '`id_ts_till_movement`');
        }

        $known = [];

        foreach (TillMovementType::all() as $type) {
            $known[] = '\'' . pSQL($type) . '\'';
        }

        return $this->count('till_movement_unknown_type', self::SEVERITY_ERROR,
            'FROM `' . _DB_PREFIX_ . TillRepository::MOVEMENT_TABLE . '`
             WHERE `movement_type` NOT IN (' . implode(', ', $known) . ')',
            '`id_ts_till_movement`');
    }

    /**
     * A negative amount.
     *
     * The sign is carried by the TYPE. A negative amount on a sale behaves as
     * a refund and is indistinguishable from one somebody meant.
     */
    private function negativeAmount(): array
    {
        if (!$this->tableExists(TillRepository::MOVEMENT_TABLE)) {
            return $this->result('till_negative_amount', self::SEVERITY_ERROR, 0, '',
                '`id_ts_till_movement`');
        }

        return $this->count('till_negative_amount', self::SEVERITY_ERROR,
            'FROM `' . _DB_PREFIX_ . TillRepository::MOVEMENT_TABLE . '`
             WHERE `amount` < 0
                OR `tender_amount` < 0
                OR `change_amount` < 0',
            '`id_ts_till_movement`');
    }

    /**
     * What went back across the counter does not follow from what came
     * over it.
     *
     * tender − change = amount, always: that is what `TillPolicy::
     * changeDue()` computes and it is the whole arithmetic of a handover.
     * A row where they disagree means the drawer holds something other
     * than the sale says — and unlike a miscount, this one is written
     * down as if it were correct.
     *
     * Only rows carrying BOTH figures are judged. A sale rung without a
     * tender has neither, and absent is not zero.
     */
    private function changeDoesNotFollow(): array
    {
        if (!$this->tableExists(TillRepository::MOVEMENT_TABLE)) {
            return $this->result('till_change_does_not_follow', self::SEVERITY_ERROR, 0, '',
                '`id_ts_till_movement`');
        }

        return $this->count('till_change_does_not_follow', self::SEVERITY_ERROR,
            'FROM `' . _DB_PREFIX_ . TillRepository::MOVEMENT_TABLE . '`
             WHERE `tender_amount` IS NOT NULL
               AND `change_amount` IS NOT NULL
               AND ABS((`tender_amount` - `change_amount`) - `amount`) > 0.000001',
            '`id_ts_till_movement`');
    }

    /* ── warnings: work that has not been done ────────────────────────── */

    /** A drawer nobody closed. */
    private function staleOpenSession(): array
    {
        return $this->count('till_open_too_long', self::SEVERITY_WARNING,
            'FROM `' . _DB_PREFIX_ . TillRepository::SESSION_TABLE . '`
             WHERE `session_status` = \'' . pSQL(TillSessionStatus::OPEN) . '\'
               AND `opened_at` < DATE_SUB(NOW(), INTERVAL ' . self::STALE_HOURS . ' HOUR)',
            '`id_ts_till_session`');
    }

    /**
     * A counter sale that no drawer counted.
     *
     * The cost of an ADVISORY session (owner decision D-2), stated rather
     * than hidden: it goes down by one every time somebody remembers to open
     * a till, and it will be the number that decides whether the session
     * should become mandatory.
     */
    private function counterSaleWithNoMovement(): array
    {
        if (!$this->tableExists(TillRepository::MOVEMENT_TABLE)) {
            return $this->result('till_counter_sale_uncounted', self::SEVERITY_WARNING, 0, '',
                'o.`id_order`');
        }

        return $this->count('till_counter_sale_uncounted', self::SEVERITY_WARNING,
            'FROM `' . _DB_PREFIX_ . 'orders` o
             JOIN `' . _DB_PREFIX_ . 'ts_cart_context` c ON c.`id_cart` = o.`id_cart`
             WHERE c.`sales_channel` = \'pos_counter\'
               AND NOT EXISTS (
                   SELECT 1 FROM `' . _DB_PREFIX_ . TillRepository::MOVEMENT_TABLE . '` m
                    WHERE m.`id_order` = o.`id_order`)',
            'o.`id_order`');
    }

    /* ── plumbing ─────────────────────────────────────────────────────── */

    /** @return array{key:string,severity:string,count:int,sample:string,target:string} */
    private function count(string $key, string $severity, string $from, string $idExpression): array
    {
        $rows = (array) $this->db->executeS(
            'SELECT ' . $idExpression . ' AS `id` ' . $from . ' LIMIT 25');

        return $this->result($key, $severity, count($rows),
            implode(', ', array_map('strval', array_column($rows, 'id'))), $idExpression);
    }

    /** @return array{key:string,severity:string,count:int,sample:string,target:string} */
    private function result(string $key, string $severity, int $count, string $sample, string $target): array
    {
        return [
            'key' => $key,
            'severity' => $severity,
            'count' => $count,
            'sample' => $sample,
            'target' => $target,
            'policy_version' => TillPolicy::VERSION,
        ];
    }

    private function tableExists(string $table): bool
    {
        $found = $this->db->executeS(
            'SHOW TABLES LIKE \'' . pSQL(_DB_PREFIX_ . $table) . '\'');

        return is_array($found) && $found !== [];
    }
}
