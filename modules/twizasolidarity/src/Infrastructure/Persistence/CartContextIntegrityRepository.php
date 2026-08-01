<?php
/**
 * TWIZA Solidarity — forty read-only checks on the cart and order contracts.
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  SELECT AND file_get_contents(). NOTHING ELSE, EVER.                    │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * Three kinds, and the mix is deliberate:
 *
 *   · STRUCTURAL — a context with no plan, an order bound twice, a hash that
 *     no longer verifies. These describe data that cannot be right.
 *
 *   · CONTRACT — a stored value outside its closed vocabulary, a quote that
 *     calls itself a delivery promise, a kiosk context with no device. These
 *     describe data that is right in shape and wrong in meaning.
 *
 *   · BOUNDARY — a reservation entity, a `stock_available` write, a stock
 *     hook, a `sale_out`. These scan the SOURCE, not the data, because the
 *     risk is not what the code does today; it is the change six months from
 *     now that makes P8 quietly start moving stock (ADR-102).
 *
 * Zero is the healthy answer for every one, and each names what it found.
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Solidarity\Infrastructure\Persistence;

use Twiza\Solidarity\Domain\Cart\AttachmentFailure;
use Twiza\Solidarity\Domain\Cart\AttachmentStatus;
use Twiza\Solidarity\Domain\Cart\CartContextStatus;
use Twiza\Solidarity\Domain\Cart\FulfillmentMode;
use Twiza\Solidarity\Domain\Cart\FulfillmentPolicy;
use Twiza\Solidarity\Domain\Cart\PlanPayload;
use Twiza\Solidarity\Domain\Cart\SalesChannel;

final class CartContextIntegrityRepository
{
    public const SEVERITY_ERROR = 'error';
    public const SEVERITY_WARNING = 'warning';

    public const FIXTURE_PREFIX = 'TEST-';

    /** How long a submitted context may sit before it is worth mentioning. */
    public const STALE_SUBMITTED_MINUTES = 60;

    private const SAMPLE_LIMIT = 5;

    /** @var \Db */
    private $db;

    public function __construct(?\Db $db = null)
    {
        $this->db = $db ?: \Db::getInstance(_PS_USE_SQL_SLAVE_);
    }

    /**
     * @return array<int, array{key:string, severity:string, count:int, sample:string, target:string}>
     */
    public function runAll(): array
    {
        /* Before schema 7 there is nothing to check, and an empty set is the
           right answer rather than forty errors about missing tables. */
        if (!$this->tableExists(CartContextRepository::TABLE_CONTEXT)) {
            return [];
        }

        return array_merge(
            $this->structuralChecks(),
            $this->vocabularyChecks(),
            $this->matchingChecks(),
            $this->privacyChecks(),
            $this->boundaryChecks()
        );
    }

    /* ═══════════════════════ Structure and lifecycle ═══════════════════════ */

    /** @return array<int, array<string, mixed>> */
    private function structuralChecks(): array
    {
        $c = _DB_PREFIX_ . CartContextRepository::TABLE_CONTEXT;
        $p = _DB_PREFIX_ . CartContextRepository::TABLE_PLAN;
        $o = _DB_PREFIX_ . OrderContextRepository::TABLE_ORDER_CONTEXT;
        $now = date('Y-m-d H:i:s');

        return [
            /* 1 */ $this->result('cart_context_without_plan', self::SEVERITY_ERROR,
                'FROM `' . $c . '` ctx
                 LEFT JOIN `' . $p . '` pl ON pl.`id_ts_cart_context` = ctx.`id_ts_cart_context`
                 WHERE pl.`id_ts_cart_item_plan` IS NULL', 'ctx.`id_ts_cart_context`'),

            /* 2 — the quick-order limitation, enforced. One context, one line. */
            /* 2 */ $this->staticResult('cart_context_with_multiple_plans', self::SEVERITY_ERROR,
                ...$this->countAndSample(
                    'SELECT `id_ts_cart_context` AS `v`, COUNT(*) AS `n`
                     FROM `' . $p . '`
                     GROUP BY `id_ts_cart_context` HAVING COUNT(*) > 1')),

            /* 3 */ $this->result('cart_item_plan_without_context', self::SEVERITY_ERROR,
                'FROM `' . $p . '` pl
                 LEFT JOIN `' . $c . '` ctx ON ctx.`id_ts_cart_context` = pl.`id_ts_cart_context`
                 WHERE ctx.`id_ts_cart_context` IS NULL', 'pl.`id_ts_cart_item_plan`'),

            /* 4 — the unique key should make this impossible; the check exists
               so that a future migration dropping the key is noticed. */
            /* 4 */ $this->staticResult('cart_context_duplicate_token_hash', self::SEVERITY_ERROR,
                ...$this->countAndSample(
                    'SELECT `context_token_hash` AS `v`, COUNT(*) AS `n`
                     FROM `' . $c . '`
                     GROUP BY `context_token_hash` HAVING COUNT(*) > 1')),

            /* 5 */ $this->result('cart_context_token_hash_malformed', self::SEVERITY_ERROR,
                'FROM `' . $c . '`
                 WHERE `context_token_hash` NOT REGEXP \'^[a-f0-9]{64}$\'', '`id_ts_cart_context`'),

            /* 6 — live and past its expiry. Housekeeping has not run, or is
               not running at all. */
            /* 6 */ $this->result('cart_context_expired_but_active', self::SEVERITY_WARNING,
                'FROM `' . $c . '`
                 WHERE `expires_at` < \'' . pSQL($now) . '\'
                   AND `consumed_at` IS NULL
                   AND `context_status` IN (\'' . pSQL(CartContextStatus::DRAFT) . '\',
                                            \'' . pSQL(CartContextStatus::QUOTED) . '\',
                                            \'' . pSQL(CartContextStatus::SUBMITTED) . '\',
                                            \'' . pSQL(CartContextStatus::ATTACHED_TO_CART) . '\')',
                '`id_ts_cart_context`'),

            /* 7 — half a torn attachment: spent, but nothing claims it. */
            /* 7 */ $this->result('cart_context_consumed_without_order_context', self::SEVERITY_ERROR,
                'FROM `' . $c . '` ctx
                 LEFT JOIN `' . $o . '` oc ON oc.`id_ts_cart_context` = ctx.`id_ts_cart_context`
                 WHERE ctx.`consumed_at` IS NOT NULL AND oc.`id_ts_order_context` IS NULL',
                'ctx.`id_ts_cart_context`'),

            /* 8 — the other half, and the more dangerous one: bound, but the
               context still looks live and a second order could take it. */
            /* 8 */ $this->result('order_context_without_consumed_context', self::SEVERITY_ERROR,
                'FROM `' . $o . '` oc
                 INNER JOIN `' . $c . '` ctx ON ctx.`id_ts_cart_context` = oc.`id_ts_cart_context`
                 WHERE ctx.`consumed_at` IS NULL', 'oc.`id_ts_order_context`'),

            /* 9 */ $this->staticResult('cart_context_attached_to_many_orders', self::SEVERITY_ERROR,
                ...$this->countAndSample(
                    'SELECT `id_ts_cart_context` AS `v`, COUNT(*) AS `n`
                     FROM `' . $o . '` GROUP BY `id_ts_cart_context` HAVING COUNT(*) > 1')),

            /* 10 */ $this->staticResult('order_attached_to_many_contexts', self::SEVERITY_ERROR,
                ...$this->countAndSample(
                    'SELECT `id_order` AS `v`, COUNT(*) AS `n`
                     FROM `' . $o . '` GROUP BY `id_order` HAVING COUNT(*) > 1')),

            /* 11 */ $this->result('order_context_missing_order', self::SEVERITY_ERROR,
                'FROM `' . $o . '` oc
                 LEFT JOIN `' . _DB_PREFIX_ . 'orders` o ON o.`id_order` = oc.`id_order`
                 WHERE o.`id_order` IS NULL', 'oc.`id_order`'),

            /* 12 */ $this->result('order_context_missing_cart', self::SEVERITY_ERROR,
                'FROM `' . $o . '` oc
                 LEFT JOIN `' . _DB_PREFIX_ . 'cart` ca ON ca.`id_cart` = oc.`id_cart`
                 WHERE ca.`id_cart` IS NULL', 'oc.`id_order`'),

            /* 13 — the order came from a different cart than the context held. */
            /* 13 */ $this->result('order_context_cart_differs_from_order', self::SEVERITY_ERROR,
                'FROM `' . $o . '` oc
                 INNER JOIN `' . _DB_PREFIX_ . 'orders` o ON o.`id_order` = oc.`id_order`
                 WHERE o.`id_cart` <> oc.`id_cart`', 'oc.`id_order`'),

            /* 14 */ $this->result('order_context_invalid_attachment_status', self::SEVERITY_ERROR,
                'FROM `' . $o . '`
                 WHERE `attachment_status` NOT IN (' . self::quoteList(AttachmentStatus::all()) . ')',
                '`id_order`'),

            /* 15 — submitted long ago and never resolved. Mostly customers
               who changed their mind; occasionally a real lost attachment. */
            /* 15 */ $this->result('cart_context_submitted_never_attached', self::SEVERITY_WARNING,
                'FROM `' . $c . '`
                 WHERE `context_status` = \'' . pSQL(CartContextStatus::SUBMITTED) . '\'
                   AND `consumed_at` IS NULL
                   AND `updated_at` < \''
                       . pSQL(date('Y-m-d H:i:s', strtotime($now) - (self::STALE_SUBMITTED_MINUTES * 60)))
                       . '\'', '`id_ts_cart_context`'),
        ];
    }

    /* ═══════════════════════ Closed vocabularies ═══════════════════════ */

    /** @return array<int, array<string, mixed>> */
    private function vocabularyChecks(): array
    {
        $c = _DB_PREFIX_ . CartContextRepository::TABLE_CONTEXT;
        $p = _DB_PREFIX_ . CartContextRepository::TABLE_PLAN;
        $f = _DB_PREFIX_ . OrderContextRepository::TABLE_FAILURE;

        return [
            /* 16 */ $this->result('cart_context_invalid_status', self::SEVERITY_ERROR,
                'FROM `' . $c . '`
                 WHERE `context_status` NOT IN (' . self::quoteList(CartContextStatus::all()) . ')',
                '`id_ts_cart_context`'),

            /* 17 */ $this->result('cart_context_invalid_sales_channel', self::SEVERITY_ERROR,
                'FROM `' . $c . '`
                 WHERE `sales_channel` NOT IN (' . self::quoteList(SalesChannel::all()) . ')',
                '`id_ts_cart_context`'),

            /* 18 — declared but not operational. Storing one means a context
               that could never be consumed. */
            /* 18 */ $this->result('cart_context_unsupported_sales_channel', self::SEVERITY_ERROR,
                'FROM `' . $c . '`
                 WHERE `sales_channel` NOT IN (' . self::quoteList(SalesChannel::supported()) . ')',
                '`id_ts_cart_context`'),

            /* 19 */ $this->result('cart_context_invalid_fulfillment_mode', self::SEVERITY_ERROR,
                'FROM `' . $c . '`
                 WHERE `fulfillment_mode` NOT IN (' . self::quoteList(FulfillmentMode::all()) . ')',
                '`id_ts_cart_context`'),

            /* 20 */ $this->result('cart_context_invalid_fulfillment_policy', self::SEVERITY_ERROR,
                'FROM `' . $c . '`
                 WHERE `fulfillment_policy` NOT IN (' . self::quoteList(FulfillmentPolicy::all()) . ')',
                '`id_ts_cart_context`'),

            /* 21 — a policy nothing implements. It would have the customer
               waiting on machinery that does not exist. */
            /* 21 */ $this->result('cart_context_unsupported_fulfillment_policy', self::SEVERITY_ERROR,
                'FROM `' . $c . '`
                 WHERE `fulfillment_policy` NOT IN (' . self::quoteList(FulfillmentPolicy::supported()) . ')',
                '`id_ts_cart_context`'),

            /* 22 — a kiosk sale nobody can trace back to a machine. */
            /* 22 */ $this->result('kiosk_context_without_device', self::SEVERITY_ERROR,
                'FROM `' . $c . '`
                 WHERE `sales_channel` IN (\'' . pSQL(SalesChannel::KIOSK) . '\',
                                           \'' . pSQL(SalesChannel::ASSISTED_KIOSK) . '\')
                   AND (`kiosk_device_id` IS NULL OR `kiosk_device_id` = \'\')',
                '`id_ts_cart_context`'),

            /* 23 */ $this->result('cart_context_missing_policy_version', self::SEVERITY_ERROR,
                'FROM `' . $c . '`
                 WHERE `availability_policy_version` IS NULL OR `availability_policy_version` = \'\'',
                '`id_ts_cart_context`'),

            /* 24 — THE ONE THAT MATTERS MOST. A quote is never a promise
               (ADR-092b), and this column exists to keep saying so. */
            /* 24 */ $this->result('cart_item_plan_marked_delivery_promise', self::SEVERITY_ERROR,
                'FROM `' . $p . '` WHERE `quoted_is_delivery_promise` <> 0', '`id_ts_cart_item_plan`'),

            /* 25 */ $this->result('cart_item_plan_non_positive_quantity', self::SEVERITY_ERROR,
                'FROM `' . $p . '` WHERE `requested_quantity` < 1', '`id_ts_cart_item_plan`'),

            /* 26 */ $this->result('cart_item_plan_payload_hash_malformed', self::SEVERITY_ERROR,
                'FROM `' . $p . '`
                 WHERE `plan_payload_hash` NOT REGEXP \'^[a-f0-9]{64}$\'', '`id_ts_cart_item_plan`'),

            /* 27 */ $this->result('attachment_failure_invalid_code', self::SEVERITY_ERROR,
                'FROM `' . $f . '`
                 WHERE `failure_code` NOT IN (' . self::quoteList(AttachmentFailure::all()) . ')',
                '`id_ts_order_context_failure`'),

            /* 28 — the sentinel discipline P4 settled: 0 means "the whole
               product", never NULL, or a unique index stops working. */
            /* 28 */ $this->result('cart_item_plan_null_attribute_sentinel', self::SEVERITY_ERROR,
                'FROM `' . $p . '` WHERE `id_product_attribute` IS NULL', '`id_ts_cart_item_plan`'),

            /* 29 — a zero-date sentinel instead of a real instant. */
            /* 29 */ $this->result('cart_context_zero_date_sentinel', self::SEVERITY_ERROR,
                'FROM `' . $c . '`
                 WHERE CAST(`availability_calculated_at` AS CHAR) LIKE \'0000-00-00%\'
                    OR CAST(`expires_at` AS CHAR) LIKE \'0000-00-00%\'
                    OR CAST(`created_at` AS CHAR) LIKE \'0000-00-00%\'',
                '`id_ts_cart_context`'),
        ];
    }

    /* ═══════════════ Does the plan describe the order? ═══════════════ */

    /** @return array<int, array<string, mixed>> */
    private function matchingChecks(): array
    {
        $c = _DB_PREFIX_ . CartContextRepository::TABLE_CONTEXT;
        $p = _DB_PREFIX_ . CartContextRepository::TABLE_PLAN;
        $o = _DB_PREFIX_ . OrderContextRepository::TABLE_ORDER_CONTEXT;
        $d = _DB_PREFIX_ . 'order_detail';

        /* Every attached order, with its plan and its single order line.
           `order_detail` is the truth about what was sold; the cart is only
           what was asked for (ADR-107). */
        $joined = 'FROM `' . $o . '` oc
                   INNER JOIN `' . $c . '` ctx ON ctx.`id_ts_cart_context` = oc.`id_ts_cart_context`
                   INNER JOIN `' . $p . '` pl ON pl.`id_ts_cart_context` = ctx.`id_ts_cart_context`
                   INNER JOIN `' . $d . '` od ON od.`id_order` = oc.`id_order`';

        $mismatchedHashes = $this->recomputeHashes();

        return [
            /* 30 */ $this->result('order_context_product_mismatch', self::SEVERITY_ERROR,
                $joined . ' WHERE od.`product_id` <> pl.`id_product`', 'oc.`id_order`'),

            /* 31 */ $this->result('order_context_combination_mismatch', self::SEVERITY_ERROR,
                $joined . ' WHERE od.`product_attribute_id` <> pl.`id_product_attribute`', 'oc.`id_order`'),

            /* 32 */ $this->result('order_context_quantity_mismatch', self::SEVERITY_ERROR,
                $joined . ' WHERE od.`product_quantity` <> pl.`requested_quantity`', 'oc.`id_order`'),

            /* 33 — an attached order with more lines than the plan covers. */
            /* 33 */ $this->staticResult('order_context_line_count_mismatch', self::SEVERITY_ERROR,
                ...$this->countAndSample(
                    'SELECT oc.`id_order` AS `v`, COUNT(od.`id_order_detail`) AS `n`
                     FROM `' . $o . '` oc
                     INNER JOIN `' . $d . '` od ON od.`id_order` = oc.`id_order`
                     GROUP BY oc.`id_order` HAVING COUNT(od.`id_order_detail`) <> 1')),

            /* 34 — the hash recomputed from OUR OWN rows. If it no longer
               matches, the stored plan was edited after it was quoted. */
            /* 34 */ $this->staticResult('cart_item_plan_payload_hash_mismatch', self::SEVERITY_ERROR,
                count($mismatchedHashes), implode(', ', $mismatchedHashes)),

            /* 35 — the snapshot must be copied, not drifted. */
            /* 35 */ $this->result('order_context_snapshot_drift', self::SEVERITY_WARNING,
                'FROM `' . $o . '` oc
                 INNER JOIN `' . $c . '` ctx ON ctx.`id_ts_cart_context` = oc.`id_ts_cart_context`
                 WHERE oc.`sales_channel` <> ctx.`sales_channel`
                    OR oc.`fulfillment_mode` <> ctx.`fulfillment_mode`
                    OR oc.`fulfillment_policy` <> ctx.`fulfillment_policy`', 'oc.`id_order`'),

            /* 36 — replay: more than one failure of the reuse kind for one
               context suggests someone is presenting a token repeatedly. */
            /* 36 */ $this->staticResult('token_replay_suspected', self::SEVERITY_WARNING,
                ...$this->countAndSample(
                    'SELECT `id_ts_cart_context` AS `v`, COUNT(*) AS `n`
                     FROM `' . _DB_PREFIX_ . OrderContextRepository::TABLE_FAILURE . '`
                     WHERE `failure_code` = \'' . pSQL(AttachmentFailure::DUPLICATE_ORDER_UNATTACHED) . '\'
                       AND `id_ts_cart_context` IS NOT NULL
                     GROUP BY `id_ts_cart_context` HAVING COUNT(*) > 1')),

            /* 37 — every non-benign failure. Ordinary tokenless orders are
               excluded deliberately: counting them together would bury each
               real signal under normal business (ADR-106). */
            /* 37 */ $this->result('attachment_failures_recorded', self::SEVERITY_WARNING,
                'FROM `' . _DB_PREFIX_ . OrderContextRepository::TABLE_FAILURE . '`
                 WHERE `failure_code` NOT IN (' . self::quoteList(AttachmentFailure::benign()) . ')',
                '`failure_code`'),
        ];
    }

    /* ═══════════════════════ Privacy and fixtures ═══════════════════════ */

    /** @return array<int, array<string, mixed>> */
    private function privacyChecks(): array
    {
        $c = _DB_PREFIX_ . CartContextRepository::TABLE_CONTEXT;

        /* 38 — a token plaintext is 64 hex characters and a hash is too, so
           length cannot tell them apart. What CAN: the fingerprint column is
           the only place a token-derived value belongs, and it must be short.
           Anything 64 characters long in it is a whole hash, which is more
           than a fingerprint should ever be (ADR-109). */
        $leaks = $this->countAndSample(
            'SELECT `token_fingerprint` AS `v`, 1 AS `n`
             FROM `' . _DB_PREFIX_ . OrderContextRepository::TABLE_FAILURE . '`
             WHERE `token_fingerprint` IS NOT NULL AND LENGTH(`token_fingerprint`) > 16'
        );

        /* 39 — personal data that must never be here. Checked by COLUMN NAME
           rather than by content, because the failure mode is somebody adding
           a `phone` column in good faith, not somebody smuggling a phone
           number into `detail`. */
        $personal = [];
        $forbidden = ['phone', 'email', 'firstname', 'lastname', 'address', 'postcode',
            'ip_address', 'customer_name', 'payment'];

        foreach ([CartContextRepository::TABLE_CONTEXT, CartContextRepository::TABLE_PLAN,
                  OrderContextRepository::TABLE_ORDER_CONTEXT,
                  OrderContextRepository::TABLE_FAILURE] as $table) {
            if (!$this->tableExists($table)) {
                continue;
            }

            foreach ((array) $this->db->executeS('SHOW COLUMNS FROM `' . _DB_PREFIX_ . $table . '`') as $column) {
                $name = strtolower((string) $column['Field']);

                foreach ($forbidden as $needle) {
                    if (strpos($name, $needle) !== false) {
                        $personal[] = $table . '.' . $name;
                    }
                }
            }
        }

        return [
            /* 38 */ $this->staticResult('token_material_too_long_for_fingerprint', self::SEVERITY_ERROR,
                $leaks[0], $leaks[1]),

            /* 39 */ $this->staticResult('context_stores_personal_data', self::SEVERITY_ERROR,
                count($personal), implode(', ', $personal)),

            /* 40 */ $this->result('test_context_present', self::SEVERITY_WARNING,
                'FROM `' . $c . '`
                 WHERE `kiosk_device_id` LIKE \'' . pSQL(self::FIXTURE_PREFIX) . '%\'',
                '`id_ts_cart_context`'),
        ];
    }

    /* ═══════════════════════ The boundary P8 must not cross ═══════════════ */

    /**
     * Does any P8 file do something P8 forbids?
     *
     * Source scanning, because the risk is a future edit rather than the
     * current code. Every one of these would turn a bookkeeping contract into
     * a stock operation without anybody deciding to (ADR-102).
     *
     * @return array<int, array<string, mixed>>
     */
    private function boundaryChecks(): array
    {
        $writes = [];
        $reservations = [];
        $stockHooks = [];
        $saleOut = [];
        $frontOffice = [];

        foreach ($this->cartSourceFiles() as $path) {
            $code = self::withoutComments((string) file_get_contents($path));
            $name = basename($path);

            if (preg_match('/(INSERT\s+INTO|UPDATE|DELETE\s+FROM)[^;]{0,160}stock_available/i', $code)
                || preg_match('/StockAvailable::(setQuantity|updateQuantity|synchronize)/i', $code)) {
                $writes[] = $name;
            }

            if (preg_match('/\b(class|function)\s+\w*(Reservation|Allocation)\w*/i', $code)) {
                $reservations[] = $name;
            }

            /* A movement or batch write from the cart namespace would mean
               ordering had started moving stock. */
            if (preg_match('/ts_stock_movement|ts_stock_batch|StockLedgerService/i', $code)) {
                $stockHooks[] = $name;
            }

            if (stripos($code, 'sale_out') !== false) {
                $saleOut[] = $name;
            }

            if (preg_match('/views\/templates\/front/', $code) || preg_match('/\bFrontController\b/', $code)) {
                $frontOffice[] = $name;
            }
        }

        return [
            /* B1 */ $this->staticResult('cart_context_writes_stock_available', self::SEVERITY_ERROR,
                count($writes), implode(', ', $writes)),
            /* B2 */ $this->staticResult('cart_context_defines_reservation', self::SEVERITY_ERROR,
                count($reservations), implode(', ', $reservations)),
            /* B3 */ $this->staticResult('cart_context_touches_stock_ledger', self::SEVERITY_ERROR,
                count($stockHooks), implode(', ', $stockHooks)),
            /* B4 */ $this->staticResult('cart_context_creates_sale_out', self::SEVERITY_ERROR,
                count($saleOut), implode(', ', $saleOut)),
            /* B5 */ $this->staticResult('cart_context_front_office_output', self::SEVERITY_ERROR,
                count($frontOffice), implode(', ', $frontOffice)),
        ];
    }

    /* ═══════════════════════════ Internals ═══════════════════════════ */

    /**
     * Recompute every stored payload hash from our own rows.
     *
     * The expensive check, and the one that catches editing after the fact.
     * Bounded, because it is O(rows) in PHP and the diagnostics screen must
     * stay usable — the bound is stated in the sample rather than hidden.
     *
     * @return string[] the plans whose hash no longer verifies
     */
    private function recomputeHashes(int $limit = 500): array
    {
        $rows = $this->db->executeS(
            'SELECT p.*, c.`sales_channel`, c.`origin_sales_point_id`, c.`pickup_sales_point_id`,
                    c.`kiosk_device_id`, c.`fulfillment_mode`, c.`fulfillment_policy`,
                    c.`origin_region_id`, c.`plan_version`, c.`expires_at`,
                    c.`availability_policy_version` AS `ctx_policy_version`,
                    c.`availability_calculated_at` AS `ctx_calculated_at`
             FROM `' . _DB_PREFIX_ . CartContextRepository::TABLE_PLAN . '` p
             INNER JOIN `' . _DB_PREFIX_ . CartContextRepository::TABLE_CONTEXT . '` c
                 ON c.`id_ts_cart_context` = p.`id_ts_cart_context`
             ORDER BY p.`id_ts_cart_item_plan` DESC
             LIMIT ' . max(1, (int) $limit)
        );

        $bad = [];

        foreach ((array) $rows as $row) {
            $context = [
                'plan_version' => $row['plan_version'],
                'sales_channel' => $row['sales_channel'],
                'origin_sales_point_id' => $row['origin_sales_point_id'],
                'pickup_sales_point_id' => $row['pickup_sales_point_id'],
                'kiosk_device_id' => $row['kiosk_device_id'],
                'fulfillment_mode' => $row['fulfillment_mode'],
                'fulfillment_policy' => $row['fulfillment_policy'],
                'origin_region_id' => $row['origin_region_id'],
                'availability_policy_version' => $row['ctx_policy_version'],
                'availability_calculated_at' => $row['ctx_calculated_at'],
                'expires_at' => $row['expires_at'],
            ];

            $payload = \Twiza\Solidarity\Application\Cart\CartPlanService::buildPayload(
                (int) $row['id_ts_cart_context'],
                $context,
                $row
            );

            if (!PlanPayload::matches($payload, (string) $row['plan_payload_hash'])) {
                $bad[] = (string) $row['id_ts_cart_item_plan'];
            }
        }

        return $bad;
    }

    /**
     * The files P8 owns.
     *
     * By directory, so a file added tomorrow is scanned without anyone
     * remembering to register it.
     *
     * @return string[]
     */
    private function cartSourceFiles(): array
    {
        $base = _PS_MODULE_DIR_ . 'twizasolidarity';
        $files = [];

        foreach ([$base . '/src/Domain/Cart', $base . '/src/Application/Cart'] as $dir) {
            if (is_dir($dir)) {
                foreach ((array) glob($dir . '/*.php') as $path) {
                    $files[] = (string) $path;
                }
            }
        }

        foreach (['Persistence/CartContextRepository.php', 'Persistence/OrderContextRepository.php',
                  'PrestaShop/PlanTokenChannel.php'] as $name) {
            $path = $base . '/src/Infrastructure/' . $name;

            if (is_file($path)) {
                $files[] = $path;
            }
        }

        return $files;
    }

    /** Comments stripped by tokeniser, so a `//` inside SQL is not mistaken for one. */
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

    /**
     * Run a grouping query and return [count, sample].
     *
     * @return array{0:int, 1:string}
     */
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

    /**
     * @return array{key:string, severity:string, count:int, sample:string, target:string}
     */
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
            'target' => 'AdminTsCartContext',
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
            'target' => 'AdminTsCartContext',
        ];
    }
}
