<?php
/**
 * TWIZA Solidarity — what looks wrong on the reverse path.
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  IT NEVER GUESSES ABOUT STOCK OR MONEY.                                 │
 * │                                                                         │
 * │  It will not post a movement, approve a credit, execute a refund, alter │
 * │  an order, or decide how many units came back. Every one of those needs │
 * │  a person, because every one of them is a claim about the physical      │
 * │  world that only a person can make (ADR-184).                           │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * The two safe actions recompute DERIVED status from rows that already exist.
 * Everything else is reported and left alone.
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Solidarity\Application\Reversal;

use Twiza\Solidarity\Domain\Availability\Clock;
use Twiza\Solidarity\Domain\Fulfillment\FulfillmentStatus;
use Twiza\Solidarity\Domain\Reservation\ReservationStatus;
use Twiza\Solidarity\Domain\Reversal\AuthorizationStatus;
use Twiza\Solidarity\Domain\Reversal\CancellationType;
use Twiza\Solidarity\Domain\Reversal\ReturnFindingCode;
use Twiza\Solidarity\Domain\Reversal\ReturnStatus;
use Twiza\Solidarity\Domain\Reversal\ReversalPolicy;
use Twiza\Solidarity\Domain\Reversal\ReversalStatus;
use Twiza\Solidarity\Domain\SalesPoint\LocationType;
use Twiza\Solidarity\Domain\Settlement\SettlementPolicy;
use Twiza\Solidarity\Domain\Stock\MovementType;
use Twiza\Solidarity\Infrastructure\Persistence\ReversalRepository;

final class CancellationReturnReconciliationService
{
    public const SEVERITY_ERROR = 'error';
    public const SEVERITY_WARNING = 'warning';

    /* ── the twenty findings ── */
    public const CANCELLED_ORDER_ACTIVE_RESERVATION = 'cancelled_order_with_active_reservation';
    public const CANCELLED_FULFILLMENT_CONFIRMED_RESERVATION = 'cancelled_fulfillment_with_confirmed_reservation';
    public const COMPLETED_FULFILLMENT_CANCELLED_WITHOUT_RETURN = 'completed_fulfillment_cancelled_without_return';
    public const RETURN_EXCEEDS_CONSUMED = 'return_quantity_exceeds_consumed';
    public const COMMITTED_WITHOUT_MOVEMENTS = 'return_committed_without_movements';
    public const MOVEMENT_WITHOUT_RETURN = 'return_movement_without_return';
    public const WRONG_BATCH_OR_LOCATION = 'return_movement_wrong_batch_or_location';
    public const DISPOSITION_SUM_MISMATCH = 'disposition_sum_mismatch';
    public const SELLABLE_WITHOUT_INSPECTION = 'sellable_return_without_inspection';
    public const DAMAGED_IN_SELLABLE = 'damaged_return_in_sellable_location';
    public const DUPLICATE_RETURN_MOVEMENT = 'duplicate_return_movement';
    public const REVERSAL_WITHOUT_LINE = 'settlement_reversal_without_original_line';
    public const REVERSAL_EXCEEDS_LINE = 'reversal_quantity_exceeds_line';
    public const DUPLICATE_CREDIT = 'duplicate_credit_for_movement';
    public const RETURNED_WITHOUT_REVERSAL = 'returned_consignment_without_financial_reversal';
    public const REVERSAL_WITHOUT_PHYSICAL = 'financial_reversal_without_physical_event';
    public const PAID_STATEMENT_UNTREATED = 'paid_statement_reversed_without_downstream_treatment';
    public const STATUS_WITHOUT_CASE = 'cancellation_status_detected_without_case';
    public const LEGACY_ORDER_IN_WORKFLOW = 'legacy_order_in_twiza_return_workflow';
    public const PRODUCT_MISMATCH = 'product_or_combination_mismatch';

    /* ── the two safe actions ── */
    public const ACTION_REFRESH_AUTHORIZATION = 'refresh_authorization_status';
    public const ACTION_REFRESH_RETURN_READINESS = 'refresh_return_readiness';
    public const ACTION_NONE = 'none';

    /** @var ReversalRepository */
    private $repository;

    /** @var Clock */
    private $clock;

    /** @var \Db */
    private $db;

    public function __construct(
        ?ReversalRepository $repository = null,
        ?Clock $clock = null,
        ?\Db $db = null
    ) {
        $this->repository = $repository ?: new ReversalRepository();
        $this->clock = $clock ?: new Clock();
        $this->db = $db ?: \Db::getInstance();
    }

    /** @return string[] */
    public static function codes(): array
    {
        return [
            self::CANCELLED_ORDER_ACTIVE_RESERVATION,
            self::CANCELLED_FULFILLMENT_CONFIRMED_RESERVATION,
            self::COMPLETED_FULFILLMENT_CANCELLED_WITHOUT_RETURN,
            self::RETURN_EXCEEDS_CONSUMED, self::COMMITTED_WITHOUT_MOVEMENTS,
            self::MOVEMENT_WITHOUT_RETURN, self::WRONG_BATCH_OR_LOCATION,
            self::DISPOSITION_SUM_MISMATCH, self::SELLABLE_WITHOUT_INSPECTION,
            self::DAMAGED_IN_SELLABLE, self::DUPLICATE_RETURN_MOVEMENT,
            self::REVERSAL_WITHOUT_LINE, self::REVERSAL_EXCEEDS_LINE,
            self::DUPLICATE_CREDIT, self::RETURNED_WITHOUT_REVERSAL,
            self::REVERSAL_WITHOUT_PHYSICAL, self::PAID_STATEMENT_UNTREATED,
            self::STATUS_WITHOUT_CASE, self::LEGACY_ORDER_IN_WORKFLOW,
            self::PRODUCT_MISMATCH,
        ];
    }

    /**
     * Everything that looks wrong, with expected and actual beside each other.
     *
     * READ-ONLY, in every branch.
     *
     * @return array<int, array<string, mixed>>
     */
    public function analyse(int $limit = 200): array
    {
        $findings = [];

        foreach ([$this->operationalFindings($limit), $this->returnFindings($limit),
                  $this->ledgerFindings($limit), $this->financialFindings($limit)] as $group) {
            foreach ($group as $finding) {
                $findings[] = $finding;
            }
        }

        return $findings;
    }

    /** @return array<int, array<string, mixed>> */
    private function operationalFindings(int $limit): array
    {
        $p = _DB_PREFIX_;
        $out = [];

        /* 1 — a cancelled case whose reservation is still holding stock. */
        $rows = $this->db->executeS(
            'SELECT c.`id_ts_cancellation_case`, c.`code`, r.`reservation_status`
             FROM `' . $p . ReversalRepository::TABLE_CASE . '` c
             JOIN `' . $p . 'ts_stock_reservation` r
                 ON r.`id_ts_stock_reservation` = c.`id_ts_stock_reservation`
             WHERE c.`case_status` = "resolved"
               AND r.`reservation_status` IN ("' . pSQL(ReservationStatus::ACTIVE) . '", "'
                 . pSQL(ReservationStatus::PENDING) . '")
             LIMIT ' . (int) $limit
        );

        foreach ((array) $rows as $r) {
            $out[] = $this->finding(self::CANCELLED_ORDER_ACTIVE_RESERVATION, self::SEVERITY_ERROR,
                'cancellation_case', (int) $r['id_ts_cancellation_case'],
                'a released reservation', (string) $r['reservation_status'], self::ACTION_NONE,
                'The cancellation is resolved but the reservation is still holding stock, so those '
                . 'units are unavailable to anybody and nothing is going to release them.');
        }

        /* 2 — a cancelled fulfillment whose reservation is still confirmed. */
        $rows = $this->db->executeS(
            'SELECT f.`id_ts_order_fulfillment`, f.`code`, r.`reservation_status`
             FROM `' . $p . 'ts_order_fulfillment` f
             JOIN `' . $p . 'ts_stock_reservation` r
                 ON r.`id_ts_stock_reservation` = f.`id_ts_stock_reservation`
             WHERE f.`fulfillment_status` = "' . pSQL(FulfillmentStatus::CANCELLED) . '"
               AND r.`reservation_status` = "' . pSQL(ReservationStatus::CONFIRMED) . '"
             LIMIT ' . (int) $limit
        );

        foreach ((array) $rows as $r) {
            $out[] = $this->finding(self::CANCELLED_FULFILLMENT_CONFIRMED_RESERVATION, self::SEVERITY_ERROR,
                'order_fulfillment', (int) $r['id_ts_order_fulfillment'],
                'a released reservation', (string) $r['reservation_status'], self::ACTION_NONE,
                'The fulfillment was cancelled but its reservation is still confirmed. Releasing it '
                . 'needs an approved cancellation case; nothing here will do it silently.');
        }

        /* 3 — a completed fulfillment cancelled with nothing coming back. */
        $rows = $this->db->executeS(
            'SELECT c.`id_ts_cancellation_case`, c.`code`, c.`cancellation_type`
             FROM `' . $p . ReversalRepository::TABLE_CASE . '` c
             JOIN `' . $p . 'ts_order_fulfillment` f
                 ON f.`id_ts_order_fulfillment` = c.`id_ts_order_fulfillment`
             WHERE f.`fulfillment_status` IN ("' . pSQL(FulfillmentStatus::COMPLETED) . '", "'
                 . pSQL(FulfillmentStatus::PARTIALLY_COMPLETED) . '")
               AND c.`case_status` = "resolved"
               AND NOT EXISTS (SELECT 1 FROM `' . $p . ReversalRepository::TABLE_AUTHORIZATION . '` a
                   WHERE a.`id_ts_cancellation_case` = c.`id_ts_cancellation_case`)
             LIMIT ' . (int) $limit
        );

        foreach ((array) $rows as $r) {
            $out[] = $this->finding(self::COMPLETED_FULFILLMENT_CANCELLED_WITHOUT_RETURN,
                self::SEVERITY_WARNING, 'cancellation_case', (int) $r['id_ts_cancellation_case'],
                'a return authorization, or an explicit loss decision', 'neither',
                self::ACTION_NONE,
                'Goods left on this fulfillment and the case is closed with nothing coming back. '
                . 'That may be right — the goods may be lost — but it is a decision somebody has to '
                . 'make explicitly, not one to reach by silence (ADR-177).');
        }

        /* 18 — an order PrestaShop calls cancelled or refunded, with no case. */
        $rows = $this->db->executeS(
            'SELECT DISTINCT o.`id_order`, os.`id_order_state`
             FROM `' . $p . 'orders` o
             JOIN `' . $p . 'order_state` os ON os.`id_order_state` = o.`current_state`
             JOIN `' . $p . 'ts_order_context` oc ON oc.`id_order` = o.`id_order`
             WHERE (os.`logable` = 0 OR os.`paid` = 0)
               AND NOT EXISTS (SELECT 1 FROM `' . $p . ReversalRepository::TABLE_CASE . '` c
                   WHERE c.`id_order` = o.`id_order`)
             LIMIT ' . (int) $limit
        );

        foreach ((array) $rows as $r) {
            $out[] = $this->finding(self::STATUS_WITHOUT_CASE, self::SEVERITY_WARNING,
                'order', (int) $r['id_order'], 'a cancellation case', 'none', self::ACTION_NONE,
                'This order is in a state that looks like a cancellation and TWIZA has no case for '
                . 'it. A case is SUGGESTED, never opened automatically: a status can be clicked back '
                . 'and stock cannot (ADR-183).');
        }

        /* 19 — a TWIZA return workflow on an order TWIZA never fulfilled. */
        $rows = $this->db->executeS(
            'SELECT c.`id_ts_cancellation_case`, c.`code`, c.`id_order`
             FROM `' . $p . ReversalRepository::TABLE_CASE . '` c
             WHERE NOT EXISTS (SELECT 1 FROM `' . $p . 'ts_order_context` oc
                   WHERE oc.`id_order` = c.`id_order`)
             LIMIT ' . (int) $limit
        );

        foreach ((array) $rows as $r) {
            $out[] = $this->finding(self::LEGACY_ORDER_IN_WORKFLOW, self::SEVERITY_WARNING,
                'cancellation_case', (int) $r['id_ts_cancellation_case'],
                'an order TWIZA fulfilled', 'order ' . (int) $r['id_order'] . ' has no TWIZA context',
                self::ACTION_NONE,
                'This case is against an order TWIZA never fulfilled. There is no reservation, no '
                . 'allocation and no settlement line behind it, so nothing here can be reversed.');
        }

        return $out;
    }

    /** @return array<int, array<string, mixed>> */
    private function returnFindings(int $limit): array
    {
        $p = _DB_PREFIX_;
        $out = [];

        /* 4 — returned more than left. */
        $rows = $this->db->executeS(
            'SELECT ri.`id_ts_fulfillment_allocation` AS `id`,
                    SUM(ri.`returned_quantity`) AS `returned`,
                    MAX(fa.`consumed_quantity`) AS `consumed`
             FROM `' . $p . ReversalRepository::TABLE_RETURN_ITEM . '` ri
             JOIN `' . $p . 'ts_fulfillment_allocation` fa
                 ON fa.`id_ts_fulfillment_allocation` = ri.`id_ts_fulfillment_allocation`
             JOIN `' . $p . ReversalRepository::TABLE_RETURN . '` r
                 ON r.`id_ts_customer_return` = ri.`id_ts_customer_return`
             WHERE r.`return_status` <> "' . pSQL(ReturnStatus::CANCELLED) . '"
             GROUP BY ri.`id_ts_fulfillment_allocation`
             HAVING SUM(ri.`returned_quantity`) > MAX(fa.`consumed_quantity`)
             LIMIT ' . (int) $limit
        );

        foreach ((array) $rows as $r) {
            $out[] = $this->finding(self::RETURN_EXCEEDS_CONSUMED, self::SEVERITY_ERROR,
                'fulfillment_allocation', (int) $r['id'],
                'at most ' . (int) $r['consumed'] . ' returned', (string) (int) $r['returned'],
                self::ACTION_NONE,
                'More units have come back than ever left on this allocation, which means stock has '
                . 'been created out of nothing. Deciding which return is wrong is not something to '
                . 'guess at.');
        }

        /* 8 — dispositions that do not add up. */
        $rows = $this->db->executeS(
            'SELECT ri.`id_ts_customer_return_item` AS `id`, ri.`returned_quantity`,
                    (ri.`accepted_quantity` + ri.`quarantined_quantity`
                     + ri.`damaged_quantity` + ri.`rejected_quantity`) AS `sum`
             FROM `' . $p . ReversalRepository::TABLE_RETURN_ITEM . '` ri
             JOIN `' . $p . ReversalRepository::TABLE_RETURN . '` r
                 ON r.`id_ts_customer_return` = ri.`id_ts_customer_return`
             WHERE r.`return_status` IN ("' . pSQL(ReturnStatus::READY_TO_COMMIT) . '", "'
                 . pSQL(ReturnStatus::COMMITTED) . '")
               AND (ri.`accepted_quantity` + ri.`quarantined_quantity`
                    + ri.`damaged_quantity` + ri.`rejected_quantity`) <> ri.`returned_quantity`
             LIMIT ' . (int) $limit
        );

        foreach ((array) $rows as $r) {
            $out[] = $this->finding(self::DISPOSITION_SUM_MISMATCH, self::SEVERITY_ERROR,
                'customer_return_item', (int) $r['id'],
                (string) (int) $r['returned_quantity'] . ' disposed', (string) (int) $r['sum'],
                self::ACTION_NONE,
                'Every unit that came back has to be somewhere. These do not add up, which means '
                . 'somebody is holding units the system does not know about.');
        }

        /* 9 — sellable stock nobody inspected. */
        $rows = $this->db->executeS(
            'SELECT ri.`id_ts_customer_return_item` AS `id`
             FROM `' . $p . ReversalRepository::TABLE_RETURN_ITEM . '` ri
             JOIN `' . $p . 'ts_storage_location` l
                 ON l.`id_ts_storage_location` = ri.`id_ts_storage_location_accepted`
             WHERE ri.`accepted_quantity` > 0
               AND l.`location_type` = "' . pSQL(LocationType::SELLABLE) . '"
               AND NOT EXISTS (SELECT 1 FROM `' . $p . ReversalRepository::TABLE_INSPECTION . '` i
                   WHERE i.`id_ts_customer_return_item` = ri.`id_ts_customer_return_item`
                     AND i.`inspection_status` = "completed")
             LIMIT ' . (int) $limit
        );

        foreach ((array) $rows as $r) {
            $out[] = $this->finding(self::SELLABLE_WITHOUT_INSPECTION, self::SEVERITY_ERROR,
                'customer_return_item', (int) $r['id'],
                'a completed inspection', 'none', self::ACTION_NONE,
                'These units are on a shelf customers buy from and nobody looked at them. Returned '
                . 'goods are never sellable because they arrived (ADR-175).');
        }

        /* 10 — damaged units in a place customers buy from. */
        $critical = implode(',', array_map(static function (string $c): string {
            return '"' . pSQL($c) . '"';
        }, array_merge(ReturnFindingCode::critical(), ReturnFindingCode::identityMismatch())));

        $rows = $this->db->executeS(
            'SELECT DISTINCT ri.`id_ts_customer_return_item` AS `id`, f.`finding_code`
             FROM `' . $p . ReversalRepository::TABLE_RETURN_ITEM . '` ri
             JOIN `' . $p . 'ts_storage_location` l
                 ON l.`id_ts_storage_location` = ri.`id_ts_storage_location_accepted`
             JOIN `' . $p . ReversalRepository::TABLE_INSPECTION . '` i
                 ON i.`id_ts_customer_return_item` = ri.`id_ts_customer_return_item`
             JOIN `' . $p . ReversalRepository::TABLE_FINDING . '` f
                 ON f.`id_ts_return_inspection` = i.`id_ts_return_inspection`
             WHERE ri.`accepted_quantity` > 0
               AND l.`location_type` = "' . pSQL(LocationType::SELLABLE) . '"
               AND f.`finding_code` IN (' . $critical . ')
             LIMIT ' . (int) $limit
        );

        foreach ((array) $rows as $r) {
            $out[] = $this->finding(self::DAMAGED_IN_SELLABLE, self::SEVERITY_ERROR,
                'customer_return_item', (int) $r['id'],
                'not on sale', 'on sale with a "' . (string) $r['finding_code'] . '" finding',
                self::ACTION_NONE,
                'Somebody inspected these, recorded a critical finding, and they are on a shelf '
                . 'anyway. Moving them is a physical act, not a database one.');
        }

        /* 20 — the returned product is not the product that left. */
        $rows = $this->db->executeS(
            'SELECT ri.`id_ts_customer_return_item` AS `id`,
                    fi.`id_product_snapshot` AS `expected_product`,
                    b.`id_product_snapshot` AS `actual_product`
             FROM `' . $p . ReversalRepository::TABLE_RETURN_ITEM . '` ri
             JOIN `' . $p . 'ts_fulfillment_item` fi
                 ON fi.`id_ts_fulfillment_item` = ri.`id_ts_fulfillment_item`
             JOIN `' . $p . 'ts_fulfillment_allocation` fa
                 ON fa.`id_ts_fulfillment_allocation` = ri.`id_ts_fulfillment_allocation`
             JOIN `' . $p . 'ts_stock_batch` b ON b.`id_ts_stock_batch` = fa.`id_ts_stock_batch`
             WHERE fi.`id_product_snapshot` <> b.`id_product_snapshot`
                OR fi.`id_product_attribute_snapshot` <> b.`id_product_attribute_snapshot`
             LIMIT ' . (int) $limit
        );

        foreach ((array) $rows as $r) {
            $out[] = $this->finding(self::PRODUCT_MISMATCH, self::SEVERITY_ERROR,
                'customer_return_item', (int) $r['id'],
                'product ' . (int) $r['expected_product'], 'product ' . (int) $r['actual_product'],
                self::ACTION_NONE,
                'The line and the batch disagree about what product this is, so the units coming '
                . 'back are not the units that left.');
        }

        /* A return that is fully inspected but still sitting in inspection. */
        $rows = $this->db->executeS(
            'SELECT r.`id_ts_customer_return` AS `id`, r.`code`
             FROM `' . $p . ReversalRepository::TABLE_RETURN . '` r
             WHERE r.`return_status` = "' . pSQL(ReturnStatus::INSPECTION) . '"
               AND NOT EXISTS (SELECT 1 FROM `' . $p . ReversalRepository::TABLE_INSPECTION . '` i
                   WHERE i.`id_ts_customer_return` = r.`id_ts_customer_return`
                     AND i.`inspection_status` <> "completed")
               AND EXISTS (SELECT 1 FROM `' . $p . ReversalRepository::TABLE_INSPECTION . '` i2
                   WHERE i2.`id_ts_customer_return` = r.`id_ts_customer_return`)
             LIMIT ' . (int) $limit
        );

        foreach ((array) $rows as $r) {
            $out[] = $this->finding(self::COMMITTED_WITHOUT_MOVEMENTS, self::SEVERITY_WARNING,
                'customer_return', (int) $r['id'], 'ready_to_commit', ReturnStatus::INSPECTION,
                self::ACTION_REFRESH_RETURN_READINESS,
                'Every line has been inspected but the return still reads as under inspection. '
                . 'That is a derived status, so recomputing it creates nothing.');
        }

        /* An authorization whose status disagrees with what came back. */
        $rows = $this->db->executeS(
            'SELECT a.`id_ts_return_authorization` AS `id`, a.`authorization_status`,
                    a.`authorized_quantity`,
                    COALESCE((SELECT SUM(ri.`returned_quantity`)
                        FROM `' . $p . ReversalRepository::TABLE_RETURN_ITEM . '` ri
                        JOIN `' . $p . ReversalRepository::TABLE_RETURN . '` r
                            ON r.`id_ts_customer_return` = ri.`id_ts_customer_return`
                        WHERE r.`id_ts_return_authorization` = a.`id_ts_return_authorization`
                          AND r.`return_status` <> "' . pSQL(ReturnStatus::CANCELLED) . '"), 0) AS `received`
             FROM `' . $p . ReversalRepository::TABLE_AUTHORIZATION . '` a
             WHERE a.`authorization_status` IN ("' . pSQL(AuthorizationStatus::AUTHORIZED) . '", "'
                 . pSQL(AuthorizationStatus::PARTIALLY_RECEIVED) . '")
             LIMIT ' . (int) $limit
        );

        foreach ((array) $rows as $r) {
            $derived = AuthorizationStatus::derive((int) $r['authorized_quantity'], (int) $r['received']);

            if ($derived === (string) $r['authorization_status']) {
                continue;
            }

            $out[] = $this->finding(self::COMMITTED_WITHOUT_MOVEMENTS, self::SEVERITY_WARNING,
                'return_authorization', (int) $r['id'], $derived, (string) $r['authorization_status'],
                self::ACTION_REFRESH_AUTHORIZATION,
                'The authorization status disagrees with what has actually come back against it. '
                . 'The status is derived, so recomputing it moves no stock.');
        }

        return $out;
    }

    /** @return array<int, array<string, mixed>> */
    private function ledgerFindings(int $limit): array
    {
        $p = _DB_PREFIX_;
        $types = implode(',', array_map(static function (string $t): string {
            return '"' . pSQL($t) . '"';
        }, MovementType::returnTypes()));
        $out = [];

        /* 5 — committed with nothing in the ledger. */
        $rows = $this->db->executeS(
            'SELECT r.`id_ts_customer_return` AS `id`, r.`code`
             FROM `' . $p . ReversalRepository::TABLE_RETURN . '` r
             WHERE r.`return_status` = "' . pSQL(ReturnStatus::COMMITTED) . '"
               AND NOT EXISTS (SELECT 1 FROM `' . $p . 'ts_stock_movement` m
                   WHERE m.`movement_type` IN (' . $types . ')
                     AND m.`reference_type` = "customer_return"
                     AND m.`reference_id` = r.`id_ts_customer_return`)
             LIMIT ' . (int) $limit
        );

        foreach ((array) $rows as $r) {
            $out[] = $this->finding(self::COMMITTED_WITHOUT_MOVEMENTS, self::SEVERITY_ERROR,
                'customer_return', (int) $r['id'], 'at least one return movement', 'none',
                self::ACTION_NONE,
                'This return says it was committed and the ledger has nothing. Posting the missing '
                . 'movements is creating stock, and stock is created by an operator committing a '
                . 'return, never by a reconciliation.');
        }

        /* 6 — a return movement with no return behind it. */
        $rows = $this->db->executeS(
            'SELECT m.`id_ts_stock_movement` AS `id`, m.`reference_id`
             FROM `' . $p . 'ts_stock_movement` m
             WHERE m.`movement_type` IN (' . $types . ')
               AND NOT EXISTS (SELECT 1 FROM `' . $p . ReversalRepository::TABLE_RETURN_ITEM . '` ri
                   WHERE ri.`id_ts_customer_return_item` = m.`reference_line_id`)
             LIMIT ' . (int) $limit
        );

        foreach ((array) $rows as $r) {
            $out[] = $this->finding(self::MOVEMENT_WITHOUT_RETURN, self::SEVERITY_ERROR,
                'stock_movement', (int) $r['id'], 'a returned line', 'none', self::ACTION_NONE,
                'Stock entered the ledger as a return with no return behind it. The ledger is '
                . 'append-only, so this is reported and never removed.');
        }

        /* 7 — the movement landed on a batch or in a place that does not
               match what the return line said. */
        $rows = $this->db->executeS(
            'SELECT m.`id_ts_stock_movement` AS `id`, m.`movement_type`,
                    m.`id_ts_storage_location` AS `actual`,
                    ri.`id_ts_storage_location_accepted` AS `accepted`,
                    ri.`id_ts_storage_location_quarantine` AS `quarantine`,
                    ri.`id_ts_storage_location_damaged` AS `damaged`
             FROM `' . $p . 'ts_stock_movement` m
             JOIN `' . $p . ReversalRepository::TABLE_RETURN_ITEM . '` ri
                 ON ri.`id_ts_customer_return_item` = m.`reference_line_id`
             WHERE m.`movement_type` IN (' . $types . ')
             LIMIT ' . (int) $limit
        );

        foreach ((array) $rows as $r) {
            $expected = [
                MovementType::CUSTOMER_RETURN_IN => (int) $r['accepted'],
                MovementType::RETURN_QUARANTINE_IN => (int) $r['quarantine'],
                MovementType::RETURN_DAMAGED_IN => (int) $r['damaged'],
            ][(string) $r['movement_type']] ?? 0;

            if ($expected === (int) $r['actual']) {
                continue;
            }

            $out[] = $this->finding(self::WRONG_BATCH_OR_LOCATION, self::SEVERITY_ERROR,
                'stock_movement', (int) $r['id'],
                'location ' . $expected, 'location ' . (int) $r['actual'], self::ACTION_NONE,
                'The units are not where the inspection said they should be. Moving them is a '
                . 'physical act.');
        }

        /* 11 — the same disposition posted twice. */
        $rows = $this->db->executeS(
            'SELECT `reference_line_id` AS `id`, `movement_type`, COUNT(*) AS `n`
             FROM `' . $p . 'ts_stock_movement`
             WHERE `movement_type` IN (' . $types . ')
             GROUP BY `reference_line_id`, `movement_type`
             HAVING COUNT(*) > 1
             LIMIT ' . (int) $limit
        );

        foreach ((array) $rows as $r) {
            $out[] = $this->finding(self::DUPLICATE_RETURN_MOVEMENT, self::SEVERITY_ERROR,
                'customer_return_item', (int) $r['id'],
                '1 ' . (string) $r['movement_type'] . ' movement',
                (string) $r['n'] . ' movements', self::ACTION_NONE,
                'The same disposition entered the ledger more than once, so the same units were '
                . 'counted back in twice.');
        }

        return $out;
    }

    /** @return array<int, array<string, mixed>> */
    private function financialFindings(int $limit): array
    {
        $p = _DB_PREFIX_;
        $out = [];

        /* 12 — a credit whose original line is gone. */
        $rows = $this->db->executeS(
            'SELECT v.`id_ts_settlement_reversal` AS `id`, v.`code`
             FROM `' . $p . ReversalRepository::TABLE_REVERSAL . '` v
             WHERE NOT EXISTS (SELECT 1 FROM `' . $p . 'ts_settlement_line` l
                 WHERE l.`id_ts_settlement_line` = v.`id_ts_settlement_line`)
             LIMIT ' . (int) $limit
        );

        foreach ((array) $rows as $r) {
            $out[] = $this->finding(self::REVERSAL_WITHOUT_LINE, self::SEVERITY_ERROR,
                'settlement_reversal', (int) $r['id'], 'an original settlement line', 'none',
                self::ACTION_NONE,
                'This credit reverses a line that no longer exists, so the figure it credits '
                . 'cannot be checked against anything.');
        }

        /* 13 — credited more than was settled. */
        $counting = implode(',', array_map(static function (string $s): string {
            return '"' . pSQL($s) . '"';
        }, array_values(array_filter(ReversalStatus::all(), [ReversalStatus::class, 'countsAgainstLine']))));

        $rows = $this->db->executeS(
            'SELECT v.`id_ts_settlement_line` AS `id`, SUM(v.`quantity`) AS `reversed`,
                    MAX(l.`quantity`) AS `settled`
             FROM `' . $p . ReversalRepository::TABLE_REVERSAL . '` v
             JOIN `' . $p . 'ts_settlement_line` l
                 ON l.`id_ts_settlement_line` = v.`id_ts_settlement_line`
             WHERE v.`reversal_status` IN (' . $counting . ')
             GROUP BY v.`id_ts_settlement_line`
             HAVING SUM(v.`quantity`) > MAX(l.`quantity`)
             LIMIT ' . (int) $limit
        );

        foreach ((array) $rows as $r) {
            $out[] = $this->finding(self::REVERSAL_EXCEEDS_LINE, self::SEVERITY_ERROR,
                'settlement_line', (int) $r['id'],
                'at most ' . (int) $r['settled'] . ' credited', (string) (int) $r['reversed'],
                self::ACTION_NONE,
                'More units have been credited than were ever settled on this line, so a '
                . 'cooperative is being asked to give back more than it was paid for.');
        }

        /* 14 — the same return movement credited twice. */
        $rows = $this->db->executeS(
            'SELECT `id_ts_stock_movement_return` AS `id`, COUNT(*) AS `n`
             FROM `' . $p . ReversalRepository::TABLE_REVERSAL . '`
             WHERE `id_ts_stock_movement_return` IS NOT NULL
             GROUP BY `id_ts_stock_movement_return` HAVING COUNT(*) > 1
             LIMIT ' . (int) $limit
        );

        foreach ((array) $rows as $r) {
            $out[] = $this->finding(self::DUPLICATE_CREDIT, self::SEVERITY_ERROR,
                'stock_movement', (int) $r['id'], '1 credit', (string) $r['n'] . ' credits',
                self::ACTION_NONE,
                'One physical return has been credited more than once. The unique key should have '
                . 'stopped this, so if it is here the key is gone.');
        }

        /* 15 — consignment goods back in stock with nobody credited. */
        $modes = implode(',', array_map(static function (string $m): string {
            return '"' . pSQL($m) . '"';
        }, ReversalPolicy::creditableSupplyModes()));

        $rows = $this->db->executeS(
            'SELECT m.`id_ts_stock_movement` AS `id`, b.`supply_mode_snapshot`
             FROM `' . $p . 'ts_stock_movement` m
             JOIN `' . $p . 'ts_stock_batch` b ON b.`id_ts_stock_batch` = m.`id_ts_stock_batch`
             WHERE m.`movement_type` = "' . pSQL(MovementType::CUSTOMER_RETURN_IN) . '"
               AND b.`supply_mode_snapshot` IN (' . $modes . ')
               AND NOT EXISTS (SELECT 1 FROM `' . $p . ReversalRepository::TABLE_REVERSAL . '` v
                   WHERE v.`id_ts_stock_movement_return` = m.`id_ts_stock_movement`)
             LIMIT ' . (int) $limit
        );

        foreach ((array) $rows as $r) {
            $out[] = $this->finding(self::RETURNED_WITHOUT_REVERSAL, self::SEVERITY_WARNING,
                'stock_movement', (int) $r['id'], 'a financial credit', 'none', self::ACTION_NONE,
                'These ' . (string) $r['supply_mode_snapshot'] . ' units are back in stock and the '
                . 'cooperative has not been credited for them. Creating the credit is a financial '
                . 'decision with an amount attached; an operator makes it.');
        }

        /* 16 — a credit with no physical event behind it. */
        $needsMovement = implode(',', array_map(static function (string $t): string {
            return '"' . pSQL($t) . '"';
        }, \Twiza\Solidarity\Domain\Reversal\ReversalType::requiringReturnMovement()));

        $rows = $this->db->executeS(
            'SELECT `id_ts_settlement_reversal` AS `id`, `code`, `reversal_type`
             FROM `' . $p . ReversalRepository::TABLE_REVERSAL . '`
             WHERE `reversal_type` IN (' . $needsMovement . ')
               AND (`id_ts_stock_movement_return` IS NULL OR `id_ts_stock_movement_return` = 0)
             LIMIT ' . (int) $limit
        );

        foreach ((array) $rows as $r) {
            $out[] = $this->finding(self::REVERSAL_WITHOUT_PHYSICAL, self::SEVERITY_ERROR,
                'settlement_reversal', (int) $r['id'], 'a committed return movement', 'none',
                self::ACTION_NONE,
                'A ' . (string) $r['reversal_type'] . ' credit exists without the physical return '
                . 'it is supposed to answer.');
        }

        /* 17 — a paid statement credited, with the credit going nowhere. */
        $rows = $this->db->executeS(
            'SELECT v.`id_ts_settlement_reversal` AS `id`, v.`code`, s.`code` AS `statement_code`,
                    v.`amount`
             FROM `' . $p . ReversalRepository::TABLE_REVERSAL . '` v
             JOIN `' . $p . 'ts_settlement_line` l
                 ON l.`id_ts_settlement_line` = v.`id_ts_settlement_line`
             JOIN `' . $p . 'ts_settlement_statement` s
                 ON s.`id_ts_settlement_statement` = l.`id_ts_settlement_statement`
             WHERE s.`payment_status` = "paid"
               AND v.`reversal_status` = "' . pSQL(ReversalStatus::APPROVED) . '"
               AND (v.`id_ts_settlement_statement_credit` IS NULL
                    OR v.`id_ts_settlement_statement_credit` = 0)
             LIMIT ' . (int) $limit
        );

        foreach ((array) $rows as $r) {
            $out[] = $this->finding(self::PAID_STATEMENT_UNTREATED, self::SEVERITY_WARNING,
                'settlement_reversal', (int) $r['id'],
                'a downstream statement to carry the credit', 'none', self::ACTION_NONE,
                'Statement ' . (string) $r['statement_code'] . ' was already PAID, and this approved '
                . 'credit of ' . SettlementPolicy::forDisplay((string) $r['amount'])
                . ' has nowhere to go. The paid statement is never reduced — the credit belongs on '
                . 'the next open period, and directing it there is an operator decision (ADR-178).');
        }

        return $out;
    }

    /**
     * Apply ONE safe action.
     *
     * Both actions recompute a DERIVED status from rows that already exist.
     * Neither creates a movement, a credit, a batch or a payment.
     *
     * @return array<string, mixed>
     */
    public function applySafeAction(string $action, int $entityId, int $idEmployee): array
    {
        if ($idEmployee <= 0) {
            return self::refuse('employee_required', 'A repair must name the employee who ran it.');
        }

        try {
            if ($action === self::ACTION_REFRESH_AUTHORIZATION) {
                $result = (new ReturnAuthorizationService($this->repository))->refreshStatus($entityId);

                return array_merge(
                    self::accept('authorization_refreshed', (string) $result['message']),
                    ['authorization_status' => $result['authorization_status'] ?? null]
                );
            }

            if ($action === self::ACTION_REFRESH_RETURN_READINESS) {
                $result = (new CustomerReturnService($this->repository))->markReadyIfComplete($entityId);

                /* The inner result under its OWN key. Merging it over 'code'
                   made a failed lookup read as ok=true, code=return_missing. */
                return array_merge(
                    self::accept('return_readiness_refreshed', (string) $result['message']),
                    ['inner_code' => (string) $result['code'], 'ok' => !empty($result['ok'])]
                );
            }

            /* Anything else is a claim about the physical world. */
            return self::refuse('action_not_safe',
                'That is not a safe reconciliation action. Posting a movement, approving a credit, '
                . 'executing a refund, altering an order and deciding how many units came back are '
                . 'all decisions a person makes.');
        } catch (\Throwable $e) {
            return self::refuse('action_failed',
                get_class($e) . ': ' . substr($e->getMessage(), 0, 160));
        }
    }

    /** @return array<string, mixed> */
    private function finding(
        string $code, string $severity, string $entityType, int $entityId,
        string $expected, string $actual, string $action, string $explanation
    ): array {
        return [
            'issue_code' => $code,
            'severity' => $severity,
            'entity_type' => $entityType,
            'entity_id' => $entityId,
            'expected' => $expected,
            'actual' => $actual,
            'safe_action_available' => $action !== self::ACTION_NONE,
            'safe_action' => $action,
            'explanation' => $explanation,
        ];
    }

    /** @return array<string, mixed> */
    private static function accept(string $code, string $message): array
    {
        return [
            'ok' => true, 'code' => $code, 'message' => $message,
            'movements_created' => 0, 'credits_approved' => 0,
            'refunds_executed' => 0, 'orders_altered' => 0,
            'ledger_changed' => false, 'money_moved' => false,
        ];
    }

    /** @return array<string, mixed> */
    private static function refuse(string $code, string $message): array
    {
        return [
            'ok' => false, 'code' => $code, 'message' => $message,
            'movements_created' => 0, 'credits_approved' => 0,
            'refunds_executed' => 0, 'orders_altered' => 0,
            'ledger_changed' => false, 'money_moved' => false,
        ];
    }
}
