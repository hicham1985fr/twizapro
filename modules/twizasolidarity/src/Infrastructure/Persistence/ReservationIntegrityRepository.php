<?php
/**
 * TWIZA Solidarity — fifty read-only checks on reservations and allocations.
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  SELECT AND file_get_contents(). NOTHING ELSE, EVER.                    │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * Four kinds:
 *
 *   · STRUCTURE — an allocation with no item, a sum that does not add up.
 *   · ARITHMETIC — the one that matters most: a batch reserved beyond its
 *     ledger balance means two customers have been sold the same jar.
 *   · LIFECYCLE — a confirmed reservation with no order, a released one still
 *     counted, an active one long past its expiry.
 *   · BOUNDARY — a source scan for the movement, the `sale_out`, the
 *     `stock_available` write that P9 must never grow (ADR-118).
 *
 * Zero is the healthy answer for every one.
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Solidarity\Infrastructure\Persistence;

use Twiza\Solidarity\Domain\Availability\AvailabilityPolicy;
use Twiza\Solidarity\Domain\Reservation\AllocationPolicy;
use Twiza\Solidarity\Domain\Reservation\ReleaseReason;
use Twiza\Solidarity\Domain\Reservation\ReservationOutcome;
use Twiza\Solidarity\Domain\Reservation\ReservationStatus;

final class ReservationIntegrityRepository
{
    public const SEVERITY_ERROR = 'error';
    public const SEVERITY_WARNING = 'warning';

    /** How long an active reservation may sit before it is worth mentioning. */
    public const STALE_ACTIVE_MINUTES = 60;

    private const SAMPLE_LIMIT = 5;

    /** @var \Db */
    private $db;

    /** @var string */
    private $now;

    public function __construct(?\Db $db = null, ?string $now = null)
    {
        $this->db = $db ?: \Db::getInstance(_PS_USE_SQL_SLAVE_);
        $this->now = $now ?: date('Y-m-d H:i:s');
    }

    /**
     * @return array<int, array{key:string, severity:string, count:int, sample:string, target:string}>
     */
    public function runAll(): array
    {
        /* Before schema 9 there is nothing to check, and an empty set is the
           right answer rather than fifty errors about missing tables. */
        if (!$this->tableExists(ReservationRepository::TABLE_RESERVATION)) {
            return [];
        }

        return array_merge(
            $this->structureChecks(),
            $this->arithmeticChecks(),
            $this->lifecycleChecks(),
            $this->policyChecks(),
            $this->boundaryChecks()
        );
    }

    /* ═══════════════════════ Structure ═══════════════════════ */

    /** @return array<int, array<string, mixed>> */
    private function structureChecks(): array
    {
        $r = _DB_PREFIX_ . ReservationRepository::TABLE_RESERVATION;
        $i = _DB_PREFIX_ . ReservationRepository::TABLE_ITEM;
        $a = _DB_PREFIX_ . ReservationRepository::TABLE_ALLOCATION;
        $c = _DB_PREFIX_ . CartContextRepository::TABLE_CONTEXT;
        $p = _DB_PREFIX_ . CartContextRepository::TABLE_PLAN;

        return [
            /* 1 */ $this->result('reservation_without_cart_context', self::SEVERITY_ERROR,
                'FROM `' . $r . '` rs
                 LEFT JOIN `' . $c . '` ctx ON ctx.`id_ts_cart_context` = rs.`id_ts_cart_context`
                 WHERE ctx.`id_ts_cart_context` IS NULL', 'rs.`code`'),

            /* 2 */ $this->result('reservation_without_item', self::SEVERITY_ERROR,
                'FROM `' . $r . '` rs
                 LEFT JOIN `' . $i . '` it ON it.`id_ts_stock_reservation` = rs.`id_ts_stock_reservation`
                 WHERE it.`id_ts_stock_reservation_item` IS NULL', 'rs.`code`'),

            /* 3 — was « one line per reservation, while quickorder posts one
                   product ». A reservation now holds a BASKET, so the error
                   is no longer a second item but the same ARTICLE twice:
                   both items draw from the same candidate rows, so each is
                   satisfiable alone and together they hold the same units
                   twice — a double-count the arithmetic never reports. */
            /* 3 */ $this->staticResult('reservation_with_duplicate_item', self::SEVERITY_ERROR,
                ...$this->countAndSample(
                    'SELECT `id_ts_stock_reservation` AS `v`, COUNT(*) AS `n`
                     FROM `' . $i . '`
                     GROUP BY `id_ts_stock_reservation`, `id_product`, `id_product_attribute`
                     HAVING COUNT(*) > 1')),

            /* 4 */ $this->result('reservation_item_without_reservation', self::SEVERITY_ERROR,
                'FROM `' . $i . '` it
                 LEFT JOIN `' . $r . '` rs ON rs.`id_ts_stock_reservation` = it.`id_ts_stock_reservation`
                 WHERE rs.`id_ts_stock_reservation` IS NULL', 'it.`id_ts_stock_reservation_item`'),

            /* 5 */ $this->result('allocation_without_item', self::SEVERITY_ERROR,
                'FROM `' . $a . '` al
                 LEFT JOIN `' . $i . '` it ON it.`id_ts_stock_reservation_item` = al.`id_ts_stock_reservation_item`
                 WHERE it.`id_ts_stock_reservation_item` IS NULL', 'al.`id_ts_batch_allocation`'),

            /* 6 */ $this->result('allocation_without_batch', self::SEVERITY_ERROR,
                'FROM `' . $a . '` al
                 LEFT JOIN `' . _DB_PREFIX_ . StockRepository::TABLE_BATCH . '` bt
                     ON bt.`id_ts_stock_batch` = al.`id_ts_stock_batch`
                 WHERE bt.`id_ts_stock_batch` IS NULL', 'al.`id_ts_batch_allocation`'),

            /* 7 */ $this->result('allocation_without_location', self::SEVERITY_ERROR,
                'FROM `' . $a . '` al
                 LEFT JOIN `' . _DB_PREFIX_ . 'ts_storage_location` sl
                     ON sl.`id_ts_storage_location` = al.`id_ts_storage_location`
                 WHERE sl.`id_ts_storage_location` IS NULL', 'al.`id_ts_batch_allocation`'),

            /* 8 */ $this->result('reservation_item_product_mismatch', self::SEVERITY_ERROR,
                'FROM `' . $i . '` it
                 INNER JOIN `' . $p . '` pl ON pl.`id_ts_cart_item_plan` = it.`id_ts_cart_item_plan`
                 WHERE pl.`id_product` <> it.`id_product`', 'it.`id_ts_stock_reservation_item`'),

            /* 9 */ $this->result('reservation_item_combination_mismatch', self::SEVERITY_ERROR,
                'FROM `' . $i . '` it
                 INNER JOIN `' . $p . '` pl ON pl.`id_ts_cart_item_plan` = it.`id_ts_cart_item_plan`
                 WHERE pl.`id_product_attribute` <> it.`id_product_attribute`',
                'it.`id_ts_stock_reservation_item`'),

            /* 10 */ $this->result('reservation_item_quantity_mismatch', self::SEVERITY_ERROR,
                'FROM `' . $i . '` it
                 INNER JOIN `' . $p . '` pl ON pl.`id_ts_cart_item_plan` = it.`id_ts_cart_item_plan`
                 WHERE pl.`requested_quantity` <> it.`requested_quantity`',
                'it.`id_ts_stock_reservation_item`'),

            /* 11 — reserved + unreserved must equal requested, always. */
            /* 11 */ $this->result('reservation_item_quantities_do_not_add_up', self::SEVERITY_ERROR,
                'FROM `' . $i . '`
                 WHERE `reserved_quantity` + `unreserved_quantity` <> `requested_quantity`',
                '`id_ts_stock_reservation_item`'),

            /* 12 — the allocations must add to what the line says it holds. */
            /* 12 */ $this->staticResult('allocation_sum_differs_from_reserved', self::SEVERITY_ERROR,
                ...$this->countAndSample(
                    'SELECT it.`id_ts_stock_reservation_item` AS `v`, 1 AS `n`
                     FROM `' . $i . '` it
                     LEFT JOIN (
                        SELECT `id_ts_stock_reservation_item`, SUM(`allocated_quantity`) AS `s`
                        FROM `' . $a . '` GROUP BY `id_ts_stock_reservation_item`
                     ) al ON al.`id_ts_stock_reservation_item` = it.`id_ts_stock_reservation_item`
                     WHERE COALESCE(al.`s`, 0) <> it.`reserved_quantity`')),

            /* 13 */ $this->result('allocation_non_positive_quantity', self::SEVERITY_ERROR,
                'FROM `' . $a . '` WHERE `allocated_quantity` < 1', '`id_ts_batch_allocation`'),

            /* 14 — the unique key should make this impossible; the check
               exists so a future migration dropping it is noticed. */
            /* 14 */ $this->staticResult('reservation_duplicate_idempotency_key', self::SEVERITY_ERROR,
                ...$this->countAndSample(
                    'SELECT `idempotency_key` AS `v`, COUNT(*) AS `n`
                     FROM `' . $r . '` GROUP BY `idempotency_key` HAVING COUNT(*) > 1')),

            /* 15 — TWO LIVE CLAIMS FOR ONE CONTEXT would double-count stock. */
            /* 15 */ $this->staticResult('duplicate_holding_reservation_per_context', self::SEVERITY_ERROR,
                ...$this->countAndSample(
                    'SELECT rs.`id_ts_cart_context` AS `v`, COUNT(*) AS `n`
                     FROM `' . $r . '` rs
                     WHERE ' . ReservationRepository::holdingCondition('rs', $this->now) . '
                     GROUP BY rs.`id_ts_cart_context` HAVING COUNT(*) > 1')),

            /* 40 */ $this->result('orphan_allocation', self::SEVERITY_ERROR,
                'FROM `' . $a . '` al
                 LEFT JOIN `' . $r . '` rs ON rs.`id_ts_stock_reservation` = al.`id_ts_stock_reservation`
                 WHERE rs.`id_ts_stock_reservation` IS NULL', 'al.`id_ts_batch_allocation`'),
        ];
    }

    /* ═══════════════════════ The arithmetic that matters ═══════════════════ */

    /** @return array<int, array<string, mixed>> */
    private function arithmeticChecks(): array
    {
        $r = _DB_PREFIX_ . ReservationRepository::TABLE_RESERVATION;
        $a = _DB_PREFIX_ . ReservationRepository::TABLE_ALLOCATION;
        $m = _DB_PREFIX_ . StockRepository::TABLE_MOVEMENT;

        /* Live allocations against ledger balance, per batch and location.
           THIS IS THE CHECK. If it ever fires, two customers have been
           promised the same units, and everything else is detail. */
        $overbooked = 'SELECT CONCAT(al.`id_ts_stock_batch`, \'/\', al.`id_ts_storage_location`) AS `v`,
                             SUM(al.`allocated_quantity`) AS `n`
                      FROM `' . $a . '` al
                      INNER JOIN `' . $r . '` rs
                          ON rs.`id_ts_stock_reservation` = al.`id_ts_stock_reservation`
                      WHERE ' . ReservationRepository::holdingCondition('rs', $this->now) . '
                      GROUP BY al.`id_ts_stock_batch`, al.`id_ts_storage_location`
                      HAVING SUM(al.`allocated_quantity`) > (
                          SELECT COALESCE(SUM(mv.`quantity_delta`), 0)
                          FROM `' . $m . '` mv
                          WHERE mv.`id_ts_stock_batch` = al.`id_ts_stock_batch`
                            AND mv.`id_ts_storage_location` = al.`id_ts_storage_location`
                      )';

        return [
            /* 27, 28, 29 — one query answers all three: a batch reserved
               beyond its balance IS a negative free-to-reserve, and IS two
               reservations exceeding the ledger. Reporting it once, loudly,
               beats three checks that all fire together and look like three
               problems. */
            $this->staticResult('batch_location_over_reserved', self::SEVERITY_ERROR,
                ...$this->countAndSample($overbooked)),

            /* 30 — a quote that promised more than is now free. Informational:
               it is exactly what a stale quote looks like, and the reservation
               path already refuses it (ADR-127). */
            $this->staticResult('stale_quote_difference', self::SEVERITY_WARNING,
                ...$this->countAndSample(
                    'SELECT pl.`id_ts_cart_item_plan` AS `v`, 1 AS `n`
                     FROM `' . _DB_PREFIX_ . CartContextRepository::TABLE_PLAN . '` pl
                     INNER JOIN `' . _DB_PREFIX_ . CartContextRepository::TABLE_CONTEXT . '` ctx
                         ON ctx.`id_ts_cart_context` = pl.`id_ts_cart_context`
                     LEFT JOIN `' . $r . '` rs
                         ON rs.`id_ts_cart_context` = ctx.`id_ts_cart_context`
                     WHERE rs.`id_ts_stock_reservation` IS NULL
                       AND ctx.`context_status` = \'' . pSQL(\Twiza\Solidarity\Domain\Cart\CartContextStatus::ORDER_CREATED) . '\'')),
        ];
    }

    /* ═══════════════════════ Lifecycle ═══════════════════════ */

    /** @return array<int, array<string, mixed>> */
    private function lifecycleChecks(): array
    {
        $r = _DB_PREFIX_ . ReservationRepository::TABLE_RESERVATION;
        $oc = _DB_PREFIX_ . OrderContextRepository::TABLE_ORDER_CONTEXT;
        $c = _DB_PREFIX_ . CartContextRepository::TABLE_CONTEXT;
        $stale = date('Y-m-d H:i:s', strtotime($this->now) - (self::STALE_ACTIVE_MINUTES * 60));

        return [
            /* 16 — active by status, expired by the clock. Harmless for
               correctness (every query already ignores it) but it means the
               expiry command is not running, and the screens will disagree
               with the arithmetic (ADR-123). */
            $this->result('active_reservation_past_expiry', self::SEVERITY_WARNING,
                'FROM `' . $r . '`
                 WHERE `reservation_status` = \'' . pSQL(ReservationStatus::ACTIVE) . '\'
                   AND `expires_at` < \'' . pSQL($this->now) . '\'', '`code`'),

            /* 17, 18 — a terminal reservation must hold nothing. If one has
               live allocations counted, the free-stock sum is wrong. */
            $this->staticResult('terminal_reservation_still_counted', self::SEVERITY_ERROR,
                ...$this->countAndSample(
                    'SELECT rs.`code` AS `v`, 1 AS `n`
                     FROM `' . $r . '` rs
                     WHERE rs.`reservation_status` IN (\'' . pSQL(ReservationStatus::RELEASED) . '\',
                                                       \'' . pSQL(ReservationStatus::EXPIRED) . '\',
                                                       \'' . pSQL(ReservationStatus::CANCELLED) . '\')
                       AND ' . ReservationRepository::holdingCondition('rs', $this->now))),

            /* 19 */ $this->result('confirmed_reservation_without_order_context', self::SEVERITY_ERROR,
                'FROM `' . $r . '` rs
                 WHERE rs.`reservation_status` = \'' . pSQL(ReservationStatus::CONFIRMED) . '\'
                   AND (rs.`id_ts_order_context` IS NULL OR rs.`id_ts_order_context` = 0)', 'rs.`code`'),

            /* 20 */ $this->result('reservation_order_context_missing', self::SEVERITY_ERROR,
                'FROM `' . $r . '` rs
                 LEFT JOIN `' . $oc . '` oc ON oc.`id_ts_order_context` = rs.`id_ts_order_context`
                 WHERE rs.`id_ts_order_context` IS NOT NULL AND oc.`id_ts_order_context` IS NULL',
                'rs.`code`'),

            /* 21 — a live claim under a context that has already been spent. */
            $this->result('holding_reservation_under_consumed_context', self::SEVERITY_ERROR,
                'FROM `' . $r . '` rs
                 INNER JOIN `' . $c . '` ctx ON ctx.`id_ts_cart_context` = rs.`id_ts_cart_context`
                 WHERE ctx.`consumed_at` IS NOT NULL
                   AND rs.`reservation_status` = \'' . pSQL(ReservationStatus::ACTIVE) . '\'', 'rs.`code`'),

            /* 22 — an order was created against a contract context and no
               reservation confirmed. Warning, because legacy traffic reserves
               nothing and this only matters where the contract applied. */
            $this->result('order_context_without_confirmed_reservation', self::SEVERITY_WARNING,
                'FROM `' . $oc . '` oc
                 LEFT JOIN `' . $r . '` rs ON rs.`id_ts_order_context` = oc.`id_ts_order_context`
                 WHERE rs.`id_ts_stock_reservation` IS NULL', 'oc.`id_order`'),

            /* 31 */ $this->result('active_reservation_older_than_threshold', self::SEVERITY_WARNING,
                'FROM `' . $r . '`
                 WHERE `reservation_status` = \'' . pSQL(ReservationStatus::ACTIVE) . '\'
                   AND `created_at` < \'' . pSQL($stale) . '\'', '`code`'),

            /* 33 */ $this->result('confirmed_reservation_released', self::SEVERITY_ERROR,
                'FROM `' . $r . '`
                 WHERE `confirmed_at` IS NOT NULL
                   AND `reservation_status` = \'' . pSQL(ReservationStatus::RELEASED) . '\'', '`code`'),

            /* 34 */ $this->result('invalid_release_reason', self::SEVERITY_ERROR,
                'FROM `' . $r . '`
                 WHERE `release_reason` IS NOT NULL
                   AND `release_reason` NOT IN (' . self::quoteList(ReleaseReason::all()) . ')', '`code`'),

            /* 32 — released at the moment of a known failure, or left to rot.
               Counts reservations released for a known order failure, which
               is the healthy signal that the release path is working. */
            $this->result('released_on_known_order_failure', self::SEVERITY_WARNING,
                'FROM `' . $r . '`
                 WHERE `release_reason` IN (' . self::quoteList(ReleaseReason::knownOrderFailures()) . ')',
                '`code`'),
        ];
    }

    /* ═══════════════════════ Vocabulary and policy ═══════════════════════ */

    /** @return array<int, array<string, mixed>> */
    private function policyChecks(): array
    {
        $r = _DB_PREFIX_ . ReservationRepository::TABLE_RESERVATION;
        $i = _DB_PREFIX_ . ReservationRepository::TABLE_ITEM;
        $a = _DB_PREFIX_ . ReservationRepository::TABLE_ALLOCATION;

        return [
            /* 35 */ $this->result('reservation_invalid_status', self::SEVERITY_ERROR,
                'FROM `' . $r . '`
                 WHERE `reservation_status` NOT IN (' . self::quoteList(ReservationStatus::all()) . ')',
                '`code`'),

            /* ┌────────────────────────────────────────────────────────────┐
               │  THIS SAID « NO RESERVATION MAY BE CONSUMED ».             │
               │                                                            │
               │  Written when P9 shipped and P10 did not exist: `consumed` │
               │  was a word nothing was allowed to write yet, so the rule  │
               │  could be « none of them, ever » (ADR-118).                │
               │                                                            │
               │  P10 exists. Consumption is now the ORDINARY end of a      │
               │  reservation, and this rule has been reporting every        │
               │  successful counter sale as an error since the first one.  │
               │  I read it three times and called it pre-existing debris   │
               │  twice before tracing it.                                  │
               │                                                            │
               │  The intent survives, stated properly: the word may be     │
               │  written, but only by something that actually consumed the │
               │  stock. A reservation marked consumed with no completed    │
               │  fulfilment behind it is the defect the old rule was       │
               │  reaching for.                                             │
               └────────────────────────────────────────────────────────────┘ */
            $this->result('reservation_consumed_without_fulfillment', self::SEVERITY_ERROR,
                'FROM `' . $r . '` rs
                 WHERE rs.`reservation_status` = \'' . pSQL(ReservationStatus::CONSUMED) . '\'
                   AND NOT EXISTS (
                       SELECT 1 FROM `' . _DB_PREFIX_ . 'ts_order_fulfillment` f
                        WHERE f.`id_ts_stock_reservation` = rs.`id_ts_stock_reservation`
                          AND f.`fulfillment_status` = \'completed\')', 'rs.`code`'),

            /* 35b */ $this->result('reservation_invalid_actor', self::SEVERITY_ERROR,
                'FROM `' . $r . '`
                 WHERE `created_by_actor_type` NOT IN (\'system\', \'employee\', \'customer\', \'cron\')',
                '`code`'),

            /* 36 */ $this->result('reservation_missing_policy_version', self::SEVERITY_ERROR,
                'FROM `' . $r . '`
                 WHERE `availability_policy_version` <> \'' . pSQL(AvailabilityPolicy::VERSION) . '\'
                    OR `allocation_policy_version` <> \'' . pSQL(AllocationPolicy::VERSION) . '\'', '`code`'),

            /* 37 — the rank is unique within an ITEM, not within a
                    reservation. `AllocationPolicy` ranks each line's
                    candidates from 1, so a two-line basket legitimately has
                    two allocations at rank 1 — and grouping by the
                    reservation reported the module's own correct output as a
                    duplicate the first time a basket was reserved. */
            /* 37 */ $this->staticResult('allocation_duplicate_rank', self::SEVERITY_ERROR,
                ...$this->countAndSample(
                    'SELECT CONCAT(`id_ts_stock_reservation_item`, \'/\', `allocation_rank`) AS `v`, COUNT(*) AS `n`
                     FROM `' . $a . '`
                     GROUP BY `id_ts_stock_reservation_item`, `allocation_rank` HAVING COUNT(*) > 1')),

            /* 38 */ $this->result('allocation_invalid_reason', self::SEVERITY_ERROR,
                'FROM `' . $a . '`
                 WHERE `allocation_reason` NOT IN (' . self::quoteList(AllocationPolicy::reasons()) . ')',
                '`id_ts_batch_allocation`'),

            $this->result('reservation_item_invalid_result', self::SEVERITY_ERROR,
                'FROM `' . $i . '`
                 WHERE `reservation_result` NOT IN (' . self::quoteList(ReservationOutcome::all()) . ')',
                '`id_ts_stock_reservation_item`'),

            /* 23, 24, 25 — an allocation pointing at stock the canonical
               policy would now exclude. Warning, not error: a batch blocked
               AFTER confirmation is a real operational event, and P9
               deliberately does not reallocate (ADR-125). It must be VISIBLE,
               not silently corrected. */
            $this->result('allocation_batch_ineligible', self::SEVERITY_WARNING,
                'FROM `' . $a . '` al
                 INNER JOIN `' . $r . '` rs ON rs.`id_ts_stock_reservation` = al.`id_ts_stock_reservation`
                 INNER JOIN `' . _DB_PREFIX_ . StockRepository::TABLE_BATCH . '` bt
                     ON bt.`id_ts_stock_batch` = al.`id_ts_stock_batch`
                 WHERE ' . ReservationRepository::holdingCondition('rs', $this->now) . '
                   AND (bt.`status` <> \'open\'
                        OR (bt.`expiry_date` IS NOT NULL AND bt.`expiry_date` < \''
                            . pSQL(substr($this->now, 0, 10)) . '\'))', 'rs.`code`'),

            $this->result('allocation_location_inactive', self::SEVERITY_WARNING,
                'FROM `' . $a . '` al
                 INNER JOIN `' . $r . '` rs ON rs.`id_ts_stock_reservation` = al.`id_ts_stock_reservation`
                 INNER JOIN `' . _DB_PREFIX_ . 'ts_storage_location` sl
                     ON sl.`id_ts_storage_location` = al.`id_ts_storage_location`
                 WHERE ' . ReservationRepository::holdingCondition('rs', $this->now) . '
                   AND (sl.`active` <> 1 OR sl.`location_type` <> \'sellable\')', 'rs.`code`'),

            $this->result('allocation_sales_point_inactive', self::SEVERITY_WARNING,
                'FROM `' . $a . '` al
                 INNER JOIN `' . $r . '` rs ON rs.`id_ts_stock_reservation` = al.`id_ts_stock_reservation`
                 INNER JOIN `' . _DB_PREFIX_ . 'ts_storage_location` sl
                     ON sl.`id_ts_storage_location` = al.`id_ts_storage_location`
                 INNER JOIN `' . _DB_PREFIX_ . 'ts_sales_point` sp
                     ON sp.`id_ts_sales_point` = sl.`id_ts_sales_point`
                 WHERE ' . ReservationRepository::holdingCondition('rs', $this->now) . '
                   AND (sp.`active` <> 1 OR sp.`status` <> \'active\' OR sp.`can_store_stock` <> 1)',
                'rs.`code`'),

            /* 26 — allocated outside the sales point the customer asked for. */
            $this->result('allocation_outside_requested_sales_point', self::SEVERITY_ERROR,
                'FROM `' . $a . '` al
                 INNER JOIN `' . $r . '` rs ON rs.`id_ts_stock_reservation` = al.`id_ts_stock_reservation`
                 INNER JOIN `' . _DB_PREFIX_ . CartContextRepository::TABLE_CONTEXT . '` ctx
                     ON ctx.`id_ts_cart_context` = rs.`id_ts_cart_context`
                 INNER JOIN `' . _DB_PREFIX_ . 'ts_storage_location` sl
                     ON sl.`id_ts_storage_location` = al.`id_ts_storage_location`
                 WHERE ctx.`pickup_sales_point_id` IS NOT NULL
                   AND sl.`id_ts_sales_point` <> ctx.`pickup_sales_point_id`', 'rs.`code`'),

            /* 39 */ $this->result('test_reservation_present', self::SEVERITY_WARNING,
                'FROM `' . $r . '` WHERE `code` LIKE \'TEST-%\'', '`code`'),

            /* 41 — no personal data, checked by COLUMN NAME. The realistic
               failure is somebody adding a `phone` column in good faith. */
            $this->staticResult('reservation_stores_personal_data', self::SEVERITY_ERROR,
                count($this->personalDataColumns()), implode(', ', $this->personalDataColumns())),

            /* 42 — a plan token must never reach a reservation row. */
            $this->result('reservation_plaintext_token', self::SEVERITY_ERROR,
                'FROM `' . $r . '`
                 WHERE `idempotency_key` REGEXP \'^[a-f0-9]{64}$\'
                    OR `code` REGEXP \'[a-f0-9]{64}\'', '`code`'),
        ];
    }

    /* ═══════════════════════ The boundary ═══════════════════════ */

    /**
     * Does any P9 file do something P9 forbids?
     *
     * Source scanning, because the risk is not today's code — it is the
     * change that makes a reservation quietly start moving stock (ADR-118).
     *
     * @return array<int, array<string, mixed>>
     */
    private function boundaryChecks(): array
    {
        $movement = [];
        $saleOut = [];
        $stockAvailable = [];
        $hooks = [];
        $frontOffice = [];
        $fulfilment = [];

        foreach ($this->reservationSourceFiles() as $path) {
            $code = self::withoutComments((string) file_get_contents($path));
            $name = basename($path);

            /* A reservation may READ the movement table to compute a balance.
               What it must never do is WRITE one. */
            if (preg_match('/(INSERT\s+INTO|UPDATE)[^;]{0,120}ts_stock_movement/i', $code)
                || preg_match('/StockLedgerService|->post\s*\(\s*\[/i', $code)) {
                $movement[] = $name;
            }

            if (stripos($code, 'sale_out') !== false) {
                $saleOut[] = $name;
            }

            if (preg_match('/(INSERT\s+INTO|UPDATE|DELETE\s+FROM)[^;]{0,160}stock_available/i', $code)
                || preg_match('/StockAvailable::(setQuantity|updateQuantity|synchronize)/i', $code)) {
                $stockAvailable[] = $name;
            }

            if (preg_match('/->registerHook\s*\(/', $code) || preg_match('/public function hook[A-Z]/', $code)) {
                $hooks[] = $name;
            }

            if (preg_match('/views\/templates\/front|\bFrontController\b/', $code)) {
                $frontOffice[] = $name;
            }

            /* P10's vocabulary must not appear here. */
            if (preg_match('/\b(class|function)\s+\w*(Fulfilment|Fulfillment|Shipment)\w*/i', $code)) {
                $fulfilment[] = $name;
            }
        }

        $qoVersion = $this->quickorderVersion();

        return [
            /* 43 */ $this->staticResult('reservation_creates_stock_movement', self::SEVERITY_ERROR,
                count($movement), implode(', ', $movement)),
            /* 47 */ $this->staticResult('reservation_creates_sale_out', self::SEVERITY_ERROR,
                count($saleOut), implode(', ', $saleOut)),
            /* 44 */ $this->staticResult('reservation_writes_stock_available', self::SEVERITY_ERROR,
                count($stockAvailable), implode(', ', $stockAvailable)),
            /* 45 */ $this->staticResult('reservation_registers_hook', self::SEVERITY_ERROR,
                count($hooks), implode(', ', $hooks)),
            /* 46 */ $this->staticResult('reservation_front_office_output', self::SEVERITY_ERROR,
                count($frontOffice), implode(', ', $frontOffice)),
            /* 48 */ $this->staticResult('reservation_defines_fulfilment_entity', self::SEVERITY_ERROR,
                count($fulfilment), implode(', ', $fulfilment)),
            /* 49 — baseline moved 1.4.2 → 1.5.0 at QO-GEO-1. The constant is
                    resolved rather than repeated so the two guards cannot
                    drift apart and disagree about what the baseline is. */
            /* 49 */ $this->staticResult('quickorder_baseline_changed', self::SEVERITY_WARNING,
                $qoVersion === CartContextIntegrityRepository::EXPECTED_QUICKORDER_VERSION ? 0 : 1,
                $qoVersion),
            /* 50 */ $this->staticResult('reservation_service_unavailable', self::SEVERITY_ERROR,
                $this->serviceUnavailable() ? 1 : 0, 'ReservationService'),
        ];
    }

    /* ═══════════════════════ Internals ═══════════════════════ */

    /** @return string[] */
    private function personalDataColumns(): array
    {
        $found = [];
        $forbidden = ['phone', 'email', 'firstname', 'lastname', 'address', 'postcode',
            'ip_address', 'customer_name', 'payment'];

        foreach ([ReservationRepository::TABLE_RESERVATION, ReservationRepository::TABLE_ITEM,
                  ReservationRepository::TABLE_ALLOCATION] as $table) {
            if (!$this->tableExists($table)) {
                continue;
            }

            foreach ((array) $this->db->executeS('SHOW COLUMNS FROM `' . _DB_PREFIX_ . $table . '`') as $column) {
                $name = strtolower((string) $column['Field']);

                foreach ($forbidden as $needle) {
                    if (strpos($name, $needle) !== false) {
                        $found[] = $table . '.' . $name;
                    }
                }
            }
        }

        return $found;
    }

    private function serviceUnavailable(): bool
    {
        try {
            return !class_exists('\Twiza\Solidarity\Application\Reservation\ReservationService');
        } catch (\Throwable $e) {
            return true;
        }
    }

    private function quickorderVersion(): string
    {
        $path = _PS_MODULE_DIR_ . 'quickorder/quickorder.php';

        if (!is_file($path)) {
            return 'absent';
        }

        if (preg_match("/\\\$this->version\\s*=\\s*'([^']+)'/", (string) file_get_contents($path), $m)) {
            return $m[1];
        }

        return 'unknown';
    }

    /** @return string[] */
    private function reservationSourceFiles(): array
    {
        $base = _PS_MODULE_DIR_ . 'twizasolidarity';
        $files = [];

        foreach ([$base . '/src/Domain/Reservation', $base . '/src/Application/Reservation'] as $dir) {
            if (is_dir($dir)) {
                foreach ((array) glob($dir . '/*.php') as $path) {
                    $files[] = (string) $path;
                }
            }
        }

        $repo = $base . '/src/Infrastructure/Persistence/ReservationRepository.php';

        if (is_file($repo)) {
            $files[] = $repo;
        }

        return $files;
    }

    private static function withoutComments(string $code): string
    {
        $out = '';

        foreach (token_get_all($code) as $token) {
            if (is_array($token)) {
                if ($token[0] === T_COMMENT || $token[0] === T_DOC_COMMENT) {
                    continue;
                }

                $out .= $token[1];
                continue;
            }

            $out .= $token;
        }

        return $out;
    }

    /** @param string[] $values */
    private static function quoteList(array $values): string
    {
        return implode(',', array_map(static function (string $v): string {
            return '\'' . pSQL($v) . '\'';
        }, $values));
    }

    /** @return array{0:int, 1:string} */
    private function countAndSample(string $sql): array
    {
        $rows = $this->db->executeS($sql);

        if (!is_array($rows) || $rows === []) {
            return [0, ''];
        }

        $sample = array_slice(array_map(static function (array $row): string {
            return (string) $row['v'];
        }, $rows), 0, self::SAMPLE_LIMIT);

        return [count($rows), implode(', ', $sample)];
    }

    private function tableExists(string $table): bool
    {
        $rows = $this->db->executeS('SHOW TABLES LIKE \'' . pSQL(_DB_PREFIX_ . $table) . '\'');

        return is_array($rows) && $rows !== [];
    }

    /** @return array{key:string, severity:string, count:int, sample:string, target:string} */
    private function result(string $key, string $severity, string $from, string $sampleColumn): array
    {
        $count = (int) $this->db->getValue('SELECT COUNT(*) ' . $from);
        $sample = '';

        if ($count > 0) {
            $rows = $this->db->executeS('SELECT ' . $sampleColumn . ' ' . $from . ' LIMIT ' . self::SAMPLE_LIMIT);

            if (is_array($rows) && $rows !== []) {
                $sample = implode(', ', array_map(static function (array $row) {
                    return (string) reset($row);
                }, $rows));
            }
        }

        return [
            'key' => $key,
            'severity' => $severity,
            'count' => $count,
            'sample' => $sample,
            'target' => 'AdminTsStockLedger',
        ];
    }

    /** @return array{key:string, severity:string, count:int, sample:string, target:string} */
    private function staticResult(string $key, string $severity, int $count, string $sample): array
    {
        return [
            'key' => $key,
            'severity' => $severity,
            'count' => $count,
            'sample' => $count > 0 ? substr($sample, 0, 500) : '',
            'target' => 'AdminTsStockLedger',
        ];
    }
}
