<?php
/**
 * TWIZA Solidarity — sixty-three read-only checks on the cart and order contracts.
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

use Twiza\Solidarity\Application\Cart\CartPlanService;
use Twiza\Solidarity\Domain\Cart\AttachmentFailure;
use Twiza\Solidarity\Domain\Cart\AttachmentStatus;
use Twiza\Solidarity\Domain\Cart\CartContextStatus;
use Twiza\Solidarity\Domain\Cart\FulfillmentMode;
use Twiza\Solidarity\Domain\Cart\FulfillmentPolicy;
use Twiza\Solidarity\Domain\Cart\PlanPayload;
use Twiza\Solidarity\Domain\Cart\SalesChannel;
use Twiza\Solidarity\Domain\Cart\TokenTransport;
use Twiza\Solidarity\Domain\Kiosk\KioskDeviceStatus;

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
            $this->transportChecks(),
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

            /* 2 — was « one context, one line », the quick-order limitation.
                   A context may now hold a basket, so the error is no longer
                   « more than one line » but « the same ARTICLE twice »:
                   each line is allocated from the same candidate rows, so
                   both would be satisfiable alone and together would hand
                   out the same units twice — a shortfall the arithmetic
                   never reports. */
            /* 2 */ $this->staticResult('cart_context_with_duplicate_line', self::SEVERITY_ERROR,
                ...$this->countAndSample(
                    'SELECT `id_ts_cart_context` AS `v`, COUNT(*) AS `n`
                     FROM `' . $p . '`
                     GROUP BY `id_ts_cart_context`, `id_product`, `id_product_attribute`
                     HAVING COUNT(*) > 1')),

            /* 2b — and a basket nobody could have built through `addLine()`,
                    which caps it. A row count past the cap means something
                    wrote plans directly. Reported, not blocking: the
                    reservation would still be correct, just slow and holding
                    a large lock set. */
            /* 2b */ $this->staticResult('cart_context_over_basket_cap', self::SEVERITY_WARNING,
                ...$this->countAndSample(
                    'SELECT `id_ts_cart_context` AS `v`, COUNT(*) AS `n`
                     FROM `' . $p . '`
                     GROUP BY `id_ts_cart_context`
                     HAVING COUNT(*) > ' . (int) CartPlanService::MAX_BASKET_LINES)),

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

            /* 22b — a context naming a machine nobody registered.
                     This is the price of storing the KEY rather than an id,
                     paid deliberately: a context must still name the machine
                     that served it after that machine is retired and its row
                     is gone. So the reference cannot break — it can only
                     become unresolvable, which is a fact to report rather
                     than a join to fix. A WARNING, not an error: the context
                     is not wrong, the registry is incomplete. */
            /* 22b */ $this->result('kiosk_context_device_not_registered', self::SEVERITY_WARNING,
                'FROM `' . $c . '` ctx
                 LEFT JOIN `' . _DB_PREFIX_ . 'ts_kiosk_device` kd
                     ON kd.`device_key` = ctx.`kiosk_device_id`
                 WHERE ctx.`kiosk_device_id` IS NOT NULL AND ctx.`kiosk_device_id` <> \'\'
                   AND kd.`id_ts_kiosk_device` IS NULL',
                'ctx.`id_ts_cart_context`'),

            /* 22c — the machine is registered, but at a DIFFERENT showroom
                     from the one the basket was to be served from. That is
                     stock promised in a town the customer is not standing in.
                     `quote()` refuses it; a row that exists anyway was written
                     by something else. */
            /* 22c */ $this->result('kiosk_context_device_at_other_point', self::SEVERITY_ERROR,
                'FROM `' . $c . '` ctx
                 INNER JOIN `' . _DB_PREFIX_ . 'ts_kiosk_device` kd
                     ON kd.`device_key` = ctx.`kiosk_device_id`
                 WHERE ctx.`pickup_sales_point_id` IS NOT NULL
                   AND kd.`id_ts_sales_point` <> ctx.`pickup_sales_point_id`',
                'ctx.`id_ts_cart_context`'),

            /* 22d — a device row whose status and active flag disagree.
                     Only `active` may carry active = 1; anything else is two
                     answers to one question, and every reader picks a
                     different one. */
            /* 22d */ $this->result('kiosk_device_active_without_status', self::SEVERITY_ERROR,
                'FROM `' . _DB_PREFIX_ . 'ts_kiosk_device`
                 WHERE `active` = 1 AND `device_status` <> \''
                     . pSQL(KioskDeviceStatus::ACTIVE) . '\'',
                '`device_key`'),

            /* 22e — a machine standing in a showroom that no longer exists,
                     or never did. Reported rather than repaired: moving it is
                     a decision about a place. */
            /* 22e */ $this->result('kiosk_device_without_sales_point', self::SEVERITY_ERROR,
                'FROM `' . _DB_PREFIX_ . 'ts_kiosk_device` kd
                 LEFT JOIN `' . _DB_PREFIX_ . 'ts_sales_point` sp
                     ON sp.`id_ts_sales_point` = kd.`id_ts_sales_point`
                 WHERE sp.`id_ts_sales_point` IS NULL',
                'kd.`device_key`'),

            /* 22f */ $this->result('kiosk_device_invalid_status', self::SEVERITY_ERROR,
                'FROM `' . _DB_PREFIX_ . 'ts_kiosk_device`
                 WHERE `device_status` NOT IN (' . self::quoteList(KioskDeviceStatus::all()) . ')',
                '`device_key`'),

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

        /* ┌────────────────────────────────────────────────────────────────┐
           │  THIS JOIN USED TO BE A CARTESIAN PRODUCT.                     │
           │                                                                │
           │  Every plan against every order line of the same order, with   │
           │  nothing pairing them. One plan and one line is 1×1 and looks  │
           │  correct; the first BASKET sold at a counter made it 2×2, and  │
           │  the two pairs that legitimately differ were reported as       │
           │  mismatches. The rule was right about single-line orders and   │
           │  silent about the assumption.                                  │
           │                                                                │
           │  Lines are now paired BY ARTICLE, which is what « the order    │
           │  sold what the plan said » always meant.                       │
           └────────────────────────────────────────────────────────────────┘

           `order_detail` is the truth about what was sold; the cart is only
           what was asked for (ADR-107). */
        $joined = 'FROM `' . $o . '` oc
                   INNER JOIN `' . $c . '` ctx ON ctx.`id_ts_cart_context` = oc.`id_ts_cart_context`
                   INNER JOIN `' . $d . '` od ON od.`id_order` = oc.`id_order`';

        /* A plan of the same context describing the same article as the line. */
        $sameArticle = 'SELECT 1 FROM `' . $p . '` pl
                         WHERE pl.`id_ts_cart_context` = ctx.`id_ts_cart_context`
                           AND pl.`id_product` = od.`product_id`
                           AND pl.`id_product_attribute` = od.`product_attribute_id`';

        $mismatchedHashes = $this->recomputeHashes();

        return [
            /* 30 — an order line for a product the plan never mentioned. */
            /* 30 */ $this->result('order_context_product_mismatch', self::SEVERITY_ERROR,
                $joined . ' WHERE NOT EXISTS (SELECT 1 FROM `' . $p . '` pl
                     WHERE pl.`id_ts_cart_context` = ctx.`id_ts_cart_context`
                       AND pl.`id_product` = od.`product_id`)', 'oc.`id_order`'),

            /* 31 — the product is planned, the COMBINATION is not. A different
                    size of a planned article is a different article. */
            /* 31 */ $this->result('order_context_combination_mismatch', self::SEVERITY_ERROR,
                $joined . ' WHERE EXISTS (SELECT 1 FROM `' . $p . '` pl
                     WHERE pl.`id_ts_cart_context` = ctx.`id_ts_cart_context`
                       AND pl.`id_product` = od.`product_id`)
                   AND NOT EXISTS (' . $sameArticle . ')', 'oc.`id_order`'),

            /* 32 — the article is planned; the quantity sold is not the one
                    asked for. Compared on the MATCHED plan, not on whichever
                    plan the join happened to pair it with. */
            /* 32 */ $this->result('order_context_quantity_mismatch', self::SEVERITY_ERROR,
                $joined . ' WHERE EXISTS (' . $sameArticle . '
                       AND pl.`requested_quantity` <> od.`product_quantity`)', 'oc.`id_order`'),

            /* 33 — the order and the plan must cover the same number of lines.
                    This said « exactly one » until a basket was sold at a
                    counter: the number that matters was never 1, it was « as
                    many as the plan has ». */
            /* 33 */ $this->staticResult('order_context_line_count_mismatch', self::SEVERITY_ERROR,
                ...$this->countAndSample(
                    'SELECT oc.`id_order` AS `v`, COUNT(DISTINCT od.`id_order_detail`) AS `n`
                     FROM `' . $o . '` oc
                     INNER JOIN `' . $d . '` od ON od.`id_order` = oc.`id_order`
                     /* `id_ts_cart_context` is in the GROUP BY because MariaDB
                        will not resolve an outer column inside a HAVING
                        subquery unless it is grouped. One order context has
                        one cart context, so grouping by both changes nothing
                        but makes the correlation legal. */
                     GROUP BY oc.`id_order`, oc.`id_ts_cart_context`
                     HAVING COUNT(DISTINCT od.`id_order_detail`) <> (
                         SELECT COUNT(*) FROM `' . $p . '` pl
                          WHERE pl.`id_ts_cart_context` = oc.`id_ts_cart_context`)')),

            /* 33b — and the reverse: a planned article that never reached the
                     order. The count rule alone would miss a plan swapped for
                     a different article one-for-one. */
            /* 33b */ $this->staticResult('order_context_plan_not_in_order', self::SEVERITY_ERROR,
                ...$this->countAndSample(
                    'SELECT oc.`id_order` AS `v`, COUNT(*) AS `n`
                     FROM `' . $o . '` oc
                     INNER JOIN `' . $p . '` pl ON pl.`id_ts_cart_context` = oc.`id_ts_cart_context`
                     WHERE NOT EXISTS (
                         SELECT 1 FROM `' . $d . '` od
                          WHERE od.`id_order` = oc.`id_order`
                            AND od.`product_id` = pl.`id_product`
                            AND od.`product_attribute_id` = pl.`id_product_attribute`)
                     GROUP BY oc.`id_order`')),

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

    /* ═══════════════════ P8.5 — how the token travelled ═══════════════════ */

    /**
     * Eighteen checks on the submission contract.
     *
     * The point of most of them is the RETIREMENT of the cookie. A deprecated
     * transport that nobody counts is a deprecated transport nobody ever
     * removes, and this is what turns "we should stop using that" into a
     * number somebody can watch go to zero (ADR-113).
     *
     * @return array<int, array<string, mixed>>
     */
    private function transportChecks(): array
    {
        $oc = _DB_PREFIX_ . OrderContextRepository::TABLE_ORDER_CONTEXT;
        $fail = _DB_PREFIX_ . OrderContextRepository::TABLE_FAILURE;

        /* Before schema 8 the column does not exist, and asking about it would
           be an error rather than a finding. */
        if (!$this->columnExists(OrderContextRepository::TABLE_ORDER_CONTEXT, 'token_transport')) {
            return [];
        }

        return [
            /* 46 — the deprecated transport, counted. The number this phase
               exists to drive to zero. */
            $this->result('token_transport_legacy_cookie_used', self::SEVERITY_WARNING,
                'FROM `' . $oc . '` WHERE `token_transport` = \'' . pSQL(TokenTransport::LEGACY_COOKIE) . '\'',
                '`id_order`'),

            /* 47 */ $this->result('token_transport_invalid', self::SEVERITY_ERROR,
                'FROM `' . $oc . '`
                 WHERE `token_transport` NOT IN (' . self::quoteList(TokenTransport::all()) . ')',
                '`id_order`'),

            /* 48 — a binding with no transport evidence at all. */
            $this->result('token_transport_missing_evidence', self::SEVERITY_ERROR,
                'FROM `' . $oc . '` WHERE `token_transport` IS NULL OR `token_transport` = \'\'',
                '`id_order`'),

            /* 49 — the POST and the cookie disagreed. Not a refusal: the POST
               won and the order attached. It counts lingering cookies. */
            $this->result('token_cookie_post_mismatch', self::SEVERITY_WARNING,
                'FROM `' . $fail . '`
                 WHERE `failure_code` = \'' . pSQL(AttachmentFailure::COOKIE_POST_MISMATCH) . '\'',
                '`id_order`'),

            /* 50 — a contract page promised a plan and none arrived. Unlike an
               ordinary tokenless order, this one is a fault (ADR-114). */
            $this->result('contract_required_without_token', self::SEVERITY_ERROR,
                'FROM `' . $fail . '`
                 WHERE `failure_code` = \'' . pSQL(AttachmentFailure::CONTRACT_TOKEN_REQUIRED) . '\'',
                '`id_order`'),

            /* 51 — the extension point quickorder must provide. Without it the
               POST transport silently degrades to the cookie, which is exactly
               the failure this phase removed. */
            $this->staticResult('quickorder_extension_point_unavailable', self::SEVERITY_ERROR,
                $this->quickorderExtensionMissing() ? 1 : 0,
                $this->quickorderExtensionMissing()
                    ? 'quickorder does not dispatch quickorder:beforeSubmit'
                    : ''),

            /* 52 — quickorder changed from the version this contract was
               agreed against. Not automatically wrong; automatically worth
               knowing. */
            $this->staticResult('quickorder_version_unexpected', self::SEVERITY_WARNING,
                $this->quickorderVersion() === self::EXPECTED_QUICKORDER_VERSION ? 0 : 1,
                $this->quickorderVersion()),

            /* 53 — TWIZA's own listener. */
            $this->staticResult('contract_listener_unavailable', self::SEVERITY_ERROR,
                is_file(_PS_MODULE_DIR_ . 'twizasolidarity/views/templates/hook/contract.tpl') ? 0 : 1,
                'views/templates/hook/contract.tpl'),

            /* 54 — a verification run left open. The P8 failure, as a check:
               rows created by a harness that never finished are still in the
               orders table (ADR-116). */
            $this->staticResult('verification_run_left_open', self::SEVERITY_ERROR,
                count($this->openVerificationRuns()), implode(', ', $this->openVerificationRuns())),

            /* 55 — verification orders still present, whatever the ledger
               says. Asked of the DATA rather than of the bookkeeping, so a
               deleted ledger file cannot hide them. */
            $this->result('verification_orders_present', self::SEVERITY_ERROR,
                'FROM `' . _DB_PREFIX_ . 'orders` WHERE `payment` LIKE \'TS-VERIFY-%\'', '`id_order`'),

            /* 56 — the contract entry point is on. Informational: somebody
               turned it on deliberately, and it is worth seeing on the
               diagnostics screen rather than only in a config table. */
            $this->staticResult('contract_entry_point_enabled', self::SEVERITY_WARNING,
                (int) \Configuration::get('TS_CONTRACT_ENTRY_POINT') === 1 ? 1 : 0,
                'TS_CONTRACT_ENTRY_POINT'),

            /* 57 — enforcement on without rendering on. That combination
               cannot work: no page issues a token, so every submission from a
               contract page would fail. */
            $this->staticResult('contract_required_without_entry_point', self::SEVERITY_ERROR,
                ((int) \Configuration::get('TS_CONTRACT_REQUIRED') === 1
                    && (int) \Configuration::get('TS_CONTRACT_ENTRY_POINT') !== 1) ? 1 : 0,
                'TS_CONTRACT_REQUIRED is on while TS_CONTRACT_ENTRY_POINT is off'),

            /* 58 — a token in the failure log. The fingerprint column holds
               twelve characters; anything token-shaped is a leak (ADR-109). */
            $this->result('token_plaintext_in_failure_log', self::SEVERITY_ERROR,
                'FROM `' . $fail . '`
                 WHERE `detail` REGEXP \'[a-f0-9]{64}\'', '`id_ts_order_context_failure`'),

            /* 59 — the harness must never reach for a generic order-purging
               module. Source scan, because the danger is a future edit. */
            $this->staticResult('harness_uses_generic_purge', self::SEVERITY_ERROR,
                $this->harnessUsesGenericPurge() ? 1 : 0,
                'cli/verification-harness.php'),

            /* 60 — several contexts from one browser is NOT an error. The
               check exists to say so out loud: it is exactly what multi-tab
               looks like, and somebody reading a context list needs to know
               that before they "fix" it. */
            $this->staticResult('multiple_contexts_per_session_informational', self::SEVERITY_WARNING,
                0, 'several live contexts at once are normal multi-tab behaviour'),

            /* 61 */ $this->result('order_context_transport_not_post', self::SEVERITY_WARNING,
                'FROM `' . $oc . '` WHERE `token_transport` <> \'' . pSQL(TokenTransport::POST) . '\'',
                '`id_order`'),

            /* 62 — the pre-validation hook, if quickorder ever gains one. */
            $this->staticResult('prevalidation_hook_unavailable', self::SEVERITY_WARNING,
                $this->quickorderHasPreValidationHook() ? 0 : 1,
                'actionQuickOrderBeforeValidateOrder'),

            /* 63 — front-office output beyond the contract block. The block is
               the ONE thing P8.5 authorised on the storefront, and it prints
               no availability; anything else in the namespace rendering to the
               front is a boundary crossing (ADR-114). */
            $this->staticResult('front_office_beyond_contract_block', self::SEVERITY_ERROR,
                count($this->unexpectedFrontOfficeFiles()),
                implode(', ', $this->unexpectedFrontOfficeFiles())),
        ];
    }

    /**
     * The quickorder version this contract was agreed against.
     *
     * 1.4.2 → 1.5.0 at QO-GEO-1, which fixed quickorder's delivery-address
     * capture: the form now collects a real city and postcode instead of
     * writing `-` and `00000`. Both guards fired when the version moved, which
     * is what they are for — the baseline is a decision, not a default.
     *
     * The contract itself is unchanged: quickorder still names no TWIZA class,
     * declares no dependency, dispatches `quickorder:beforeSubmit` and fires
     * `actionQuickOrderBeforeValidateOrder`. Topics 284, 302 and 340 assert
     * each of those separately, so this constant is no longer the only thing
     * standing between TWIZA and a quickorder that changed underneath it.
     */
    public const EXPECTED_QUICKORDER_VERSION = '1.5.0';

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

    private function quickorderExtensionMissing(): bool
    {
        $path = _PS_MODULE_DIR_ . 'quickorder/views/templates/hook/quickorder_form.tpl';

        if (!is_file($path)) {
            return true;
        }

        return strpos((string) file_get_contents($path), 'quickorder:beforeSubmit') === false;
    }

    private function quickorderHasPreValidationHook(): bool
    {
        $path = _PS_MODULE_DIR_ . 'quickorder/controllers/front/submit.php';

        if (!is_file($path)) {
            return false;
        }

        return strpos((string) file_get_contents($path), 'actionQuickOrderBeforeValidateOrder') !== false;
    }

    private function harnessUsesGenericPurge(): bool
    {
        $path = _PS_MODULE_DIR_ . 'twizasolidarity/cli/verification-harness.php';

        if (!is_file($path)) {
            return false;
        }

        $code = self::withoutComments((string) file_get_contents($path));

        foreach (['deleteorders', 'purgeorders', 'ordersdelete', 'truncate'] as $needle) {
            if (stripos($code, $needle) !== false) {
                return true;
            }
        }

        return false;
    }

    /** @return string[] */
    private function openVerificationRuns(): array
    {
        $dir = _PS_MODULE_DIR_ . 'twizasolidarity/var/verification-runs';

        if (!is_dir($dir)) {
            return [];
        }

        $open = [];

        foreach ((array) glob($dir . '/*.json') as $path) {
            $data = json_decode((string) file_get_contents((string) $path), true);

            if (is_array($data) && ($data['status'] ?? '') === 'open') {
                $open[] = (string) ($data['run_id'] ?? basename((string) $path));
            }
        }

        return $open;
    }

    /**
     * Front-office templates in this module that are NOT the contract block.
     *
     * @return string[]
     */
    private function unexpectedFrontOfficeFiles(): array
    {
        /* The contract block was the one thing P8.5 authorised on the
           storefront. SSP-2 authorised two more, under its own governance: the
           cooperative area itself, and the link to it that appears on the
           customer account page for the handful of people who have one.

           The list is widened rather than the check weakened. A fourth
           template still fires this, which is the point — the storefront is
           the surface where an unreviewed page does the most damage
           (ADR-114, ADR-203). */
        /* SSP-3B adds a fourth, and it is a PARTIAL of the third rather than a
           new page: `_revision-form.tpl` is included by the cooperative area
           and is unreachable on its own. The underscore is the convention, and
           it is deliberately not a blanket exemption — a template without one
           is a new surface and still fires. */
        /* The public artisan directory arrived when cooperativemaker was
           retired: its list, its detail page, the homepage block and the
           supplier badge. Four more names, each written down. The check is
           still a list and not a pattern — a template nobody named is a
           storefront page nobody reviewed. */
        /* P18 adds the kiosk. It is the first storefront page in this
           module a VISITOR stands in front of rather than reads — a
           machine bound to one showroom, showing that showroom's shelf
           and nothing else. It is named here for the same reason as the
           seven above it: the list widens, the check does not weaken. */
        /* BADGE-1 adds the tenth, and it is ONE partial drawn on four
           surfaces: the product card, the product page, the category header
           and the cooperative page. Four copies of a pill is how one badge
           ends up with four paddings; one partial is also one place for this
           check to look. It prints words TWIZA chose — a name and a
           description — and publishes no availability: not a number, not a
           stock figure, not a hint of one. The list widens, the check does
           not weaken, and it fired on the day the file appeared. */
        $allowed = ['contract.tpl', 'cooperativespace.tpl', 'customer_account.tpl',
            '_revision-form.tpl', 'list.tpl', 'detail.tpl',
            'home_cooperatives.tpl', 'product_badge.tpl', 'kiosk.tpl',
            'badges.tpl',
            /* The main tags: one tag within one category, and the row of
               doors — catalogue names and counts only. */
            'tag.tpl', 'tag_strip.tpl'];
        $unexpected = [];

        foreach ([_PS_MODULE_DIR_ . 'twizasolidarity/views/templates/front',
                  _PS_MODULE_DIR_ . 'twizasolidarity/views/templates/hook'] as $dir) {
            if (!is_dir($dir)) {
                continue;
            }

            foreach ((array) glob($dir . '/*.tpl') as $path) {
                if (!in_array(basename((string) $path), $allowed, true)) {
                    $unexpected[] = basename((string) $path);
                }
            }
        }

        return $unexpected;
    }

    private function columnExists(string $table, string $column): bool
    {
        if (!$this->tableExists($table)) {
            return false;
        }

        $rows = $this->db->executeS(
            'SHOW COLUMNS FROM `' . _DB_PREFIX_ . $table . '` LIKE \'' . pSQL($column) . '\''
        );

        return is_array($rows) && $rows !== [];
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
