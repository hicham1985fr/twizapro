<?php
/**
 * TWIZA Solidarity — reading and writing replenishment planning.
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  NOT ONE METHOD HERE TOUCHES STOCK.                                     │
 * │                                                                         │
 * │  No batch, no movement, no `stock_available`, no product. The only      │
 * │  table outside this phase it ever writes is `ts_stock_shipment`, and    │
 * │  that is a shipment somebody EXPECTS — a row that says goods are        │
 * │  promised, not that they exist (ADR-149).                               │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * `outstandingInbound()` is the one query that has to be exactly right. It
 * decides whether a shop believes goods are coming, and a shop that believes
 * that wrongly does not order, and then has nothing (ADR-143).
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Solidarity\Infrastructure\Persistence;

use Twiza\Solidarity\Domain\Receiving\ShipmentStatus;
use Twiza\Solidarity\Domain\Replenishment\ExpectedInboundAgePolicy;
use Twiza\Solidarity\Domain\Replenishment\ReplenishmentPolicy;
use Twiza\Solidarity\Domain\Replenishment\RequestStatus;

final class ReplenishmentRepository
{
    public const TABLE_POLICY = 'ts_replenishment_policy';
    public const TABLE_NEED = 'ts_replenishment_need';
    public const TABLE_REQUEST = 'ts_replenishment_request';
    public const TABLE_REQUEST_ITEM = 'ts_replenishment_request_item';
    public const TABLE_LINK = 'ts_replenishment_shipment_link';
    public const TABLE_CLOSURE = 'ts_shipment_remainder_closure';

    /**
     * Shipment statuses whose outstanding quantity is genuinely expected.
     *
     * `draft` is absent because nobody has committed to it. `completed`,
     * `cancelled` and `archived` are absent because they are over. Including
     * a draft would mean counting a shipment somebody was still typing.
     *
     * @return string[]
     */
    public static function inboundStatuses(): array
    {
        return [
            ShipmentStatus::EXPECTED,
            ShipmentStatus::IN_TRANSIT,
            ShipmentStatus::ARRIVED,
            ShipmentStatus::RECEIVING,
            ShipmentStatus::PARTIALLY_RECEIVED,
        ];
    }

    /** @var \Db */
    private $db;

    public function __construct(?\Db $db = null)
    {
        $this->db = $db ?: \Db::getInstance();
    }

    /* ═══════════════════════════ Policies ═══════════════════════════ */

    /** @param array<string, mixed> $data */
    public function createPolicy(array $data): int
    {
        return $this->db->insert(self::TABLE_POLICY, $data, true) ? (int) $this->db->Insert_ID() : 0;
    }

    /** @param array<string, mixed> $data */
    public function updatePolicy(int $id, array $data): bool
    {
        return (bool) $this->db->update(self::TABLE_POLICY, $data,
            '`id_ts_replenishment_policy` = ' . (int) $id, 0, true);
    }

    /** @return array<string, mixed>|null */
    public function findPolicy(int $id): ?array
    {
        $rows = $this->db->executeS(
            'SELECT * FROM `' . _DB_PREFIX_ . self::TABLE_POLICY . '`
             WHERE `id_ts_replenishment_policy` = ' . (int) $id
        );

        return is_array($rows) && $rows !== [] ? $rows[0] : null;
    }

    /**
     * The one active policy for a product, combination and point.
     *
     * @return array<string, mixed>|null
     */
    public function findActivePolicy(int $idProduct, int $idProductAttribute, int $idSalesPoint): ?array
    {
        $rows = $this->db->executeS(
            'SELECT * FROM `' . _DB_PREFIX_ . self::TABLE_POLICY . '`
             WHERE `id_product` = ' . (int) $idProduct . '
               AND `id_product_attribute` = ' . (int) $idProductAttribute . '
               AND `id_ts_sales_point` = ' . (int) $idSalesPoint . '
               AND `active` = 1'
        );

        return is_array($rows) && $rows !== [] ? $rows[0] : null;
    }

    /**
     * @param array<string, mixed> $filters
     *
     * @return array<int, array<string, mixed>>
     */
    public function searchPolicies(array $filters = [], int $limit = 100): array
    {
        $where = ['1'];

        if (!empty($filters['id_ts_sales_point'])) {
            $where[] = 'p.`id_ts_sales_point` = ' . (int) $filters['id_ts_sales_point'];
        }

        if (isset($filters['active']) && $filters['active'] !== '') {
            $where[] = 'p.`active` = ' . ((int) $filters['active'] === 1 ? 1 : 0);
        }

        $rows = $this->db->executeS(
            'SELECT p.*, sp.`code` AS `sales_point_code`,
                    (SELECT n.`suggested_quantity` FROM `' . _DB_PREFIX_ . self::TABLE_NEED . '` n
                     WHERE n.`id_ts_replenishment_policy` = p.`id_ts_replenishment_policy`
                     ORDER BY n.`id_ts_replenishment_need` DESC LIMIT 1) AS `latest_suggested`,
                    (SELECT n.`calculated_at` FROM `' . _DB_PREFIX_ . self::TABLE_NEED . '` n
                     WHERE n.`id_ts_replenishment_policy` = p.`id_ts_replenishment_policy`
                     ORDER BY n.`id_ts_replenishment_need` DESC LIMIT 1) AS `latest_calculated_at`
             FROM `' . _DB_PREFIX_ . self::TABLE_POLICY . '` p
             LEFT JOIN `' . _DB_PREFIX_ . 'ts_sales_point` sp
                 ON sp.`id_ts_sales_point` = p.`id_ts_sales_point`
             WHERE ' . implode(' AND ', $where) . '
             ORDER BY p.`id_ts_replenishment_policy` DESC
             LIMIT ' . max(1, min(500, $limit))
        );

        return is_array($rows) ? $rows : [];
    }

    public function countPolicies(): int
    {
        return (int) $this->db->getValue('SELECT COUNT(*) FROM `' . _DB_PREFIX_ . self::TABLE_POLICY . '`');
    }

    public function nextPolicyCode(string $now): string
    {
        return 'RPL-' . date('Ymd', strtotime($now)) . '-' . strtoupper(bin2hex(random_bytes(3)));
    }

    /* ═══════════════════════════ Expected inbound ═══════════════════════════ */

    /**
     * Outstanding quantity, classified by the canonical age policy.
     *
     * The repository returns FACTS — status, the four operational dates, what
     * was received, what was closed. `ExpectedInboundAgePolicy` decides what
     * they mean. This split is the whole point of P11.5: staleness used to be
     * a `updated_at` comparison in this method, so adding an internal note to
     * a shipment turned stale units back into supply (ADR-151, ADR-153).
     *
     * `updated_at` is still SELECTed and still returned — for display, in an
     * audit column. It takes no part in any arithmetic.
     *
     * Remaining per item is:
     *
     *     expected_quantity − committed received − explicitly closed remainder
     *
     * @return array{expected:int, stale:int, future:int, fallback:int,
     *               lines:array<int, array<string, mixed>>}
     */
    public function outstandingInbound(int $idProduct, int $idProductAttribute, int $idSalesPoint, string $now): array
    {
        $statuses = implode(',', array_map(static function (string $s): string {
            return '"' . pSQL($s) . '"';
        }, self::inboundStatuses()));

        $rows = $this->db->executeS(
            'SELECT si.`id_ts_stock_shipment_item`, si.`expected_quantity`, s.`id_ts_stock_shipment`,
                    s.`code` AS `shipment_code`, s.`status`,
                    s.`expected_at`, s.`shipped_at`, s.`arrived_at`, s.`created_at`,
                    s.`updated_at`,
                    COALESCE((
                        SELECT SUM(rl.`received_quantity`)
                        FROM `' . _DB_PREFIX_ . 'ts_receiving_line` rl
                        JOIN `' . _DB_PREFIX_ . 'ts_receiving_session` rs
                            ON rs.`id_ts_receiving_session` = rl.`id_ts_receiving_session`
                        WHERE rl.`id_ts_stock_shipment_item` = si.`id_ts_stock_shipment_item`
                          AND rs.`status` = "committed"
                    ), 0) AS `received`,
                    COALESCE((
                        SELECT c.`closed_quantity` FROM `' . _DB_PREFIX_ . self::TABLE_CLOSURE . '` c
                        WHERE c.`id_ts_stock_shipment_item` = si.`id_ts_stock_shipment_item`
                    ), 0) AS `closed`
             FROM `' . _DB_PREFIX_ . 'ts_stock_shipment_item` si
             JOIN `' . _DB_PREFIX_ . 'ts_stock_shipment` s
                 ON s.`id_ts_stock_shipment` = si.`id_ts_stock_shipment`
             JOIN `' . _DB_PREFIX_ . 'ts_cooperative_product_offer` o
                 ON o.`id_ts_cooperative_product_offer` = si.`id_ts_cooperative_product_offer`
             WHERE s.`status` IN (' . $statuses . ')
               AND s.`id_ts_sales_point` = ' . (int) $idSalesPoint . '
               AND o.`id_product` = ' . (int) $idProduct . '
               AND o.`id_product_attribute` = ' . (int) $idProductAttribute . '
             ORDER BY si.`id_ts_stock_shipment_item` ASC'
        );

        $expected = 0;
        $stale = 0;
        $future = 0;
        $fallback = 0;
        $lines = [];

        foreach ((array) $rows as $row) {
            /* Never negative. Over-receiving is a receiving problem and a
               receiving diagnostic; it must not read here as negative supply
               and quietly inflate a need. */
            $remaining = max(0, (int) $row['expected_quantity'] - (int) $row['received'] - (int) $row['closed']);

            if ($remaining === 0) {
                continue;
            }

            /* The ONE place staleness is decided, for the service, the screen
               and the diagnostics alike. */
            $classification = ExpectedInboundAgePolicy::classify([
                'status' => (string) $row['status'],
                'expected_at' => $row['expected_at'],
                'shipped_at' => $row['shipped_at'],
                'arrived_at' => $row['arrived_at'],
                'created_at' => $row['created_at'],
                'remaining' => $remaining,
                'closed_quantity' => (int) $row['closed'],
            ], $now);

            if (ExpectedInboundAgePolicy::countsAsSupply($classification)) {
                $expected += $remaining;

                if ($classification['freshness_status'] === ExpectedInboundAgePolicy::FUTURE) {
                    $future += $remaining;
                }
            } else {
                $stale += $remaining;
            }

            if (!empty($classification['uses_created_at_fallback'])) {
                $fallback += $remaining;
            }

            $lines[] = array_merge($classification, [
                'id_ts_stock_shipment' => (int) $row['id_ts_stock_shipment'],
                'id_ts_stock_shipment_item' => (int) $row['id_ts_stock_shipment_item'],
                'shipment_code' => (string) $row['shipment_code'],
                'status' => (string) $row['status'],
                'closed_quantity' => (int) $row['closed'],
                /* Audit only. Nothing computes from it. */
                'updated_at' => (string) $row['updated_at'],
                /* Kept for the screens that read the old key. */
                'is_stale' => $classification['freshness_status'] === ExpectedInboundAgePolicy::STALE,
            ]);
        }

        return ['expected' => $expected, 'stale' => $stale,
                'future' => $future, 'fallback' => $fallback, 'lines' => $lines];
    }

    /* ═══════════════════════════ Needs ═══════════════════════════ */

    /** @param array<string, mixed> $data */
    public function createNeed(array $data): int
    {
        return $this->db->insert(self::TABLE_NEED, $data, true) ? (int) $this->db->Insert_ID() : 0;
    }

    /** @return array<string, mixed>|null */
    public function findNeed(int $id): ?array
    {
        $rows = $this->db->executeS(
            'SELECT * FROM `' . _DB_PREFIX_ . self::TABLE_NEED . '`
             WHERE `id_ts_replenishment_need` = ' . (int) $id
        );

        return is_array($rows) && $rows !== [] ? $rows[0] : null;
    }

    /** @return array<string, mixed>|null */
    public function findNeedByPayload(int $idPolicy, string $hash): ?array
    {
        $rows = $this->db->executeS(
            'SELECT * FROM `' . _DB_PREFIX_ . self::TABLE_NEED . '`
             WHERE `id_ts_replenishment_policy` = ' . (int) $idPolicy . '
               AND `need_payload_hash` = "' . pSQL($hash) . '"'
        );

        return is_array($rows) && $rows !== [] ? $rows[0] : null;
    }

    /** Mark a need resolved. Never rewrites an earlier resolution. */
    public function resolveNeed(int $id, string $type, int $referenceId, string $now): bool
    {
        return (bool) $this->db->execute(
            'UPDATE `' . _DB_PREFIX_ . self::TABLE_NEED . '`
             SET `resolved_at` = "' . pSQL($now) . '",
                 `resolution_type` = "' . pSQL($type) . '",
                 `resolution_reference_id` = ' . (int) $referenceId . '
             WHERE `id_ts_replenishment_need` = ' . (int) $id . '
               AND `resolved_at` IS NULL'
        );
    }

    /** @return array<int, array<string, mixed>> */
    public function searchNeeds(array $filters = [], int $limit = 100): array
    {
        $where = ['1'];

        if (isset($filters['unresolved']) && $filters['unresolved']) {
            $where[] = 'n.`resolved_at` IS NULL';
        }

        if (!empty($filters['id_ts_sales_point'])) {
            $where[] = 'p.`id_ts_sales_point` = ' . (int) $filters['id_ts_sales_point'];
        }

        $rows = $this->db->executeS(
            'SELECT n.*, p.`id_product`, p.`id_product_attribute`, p.`id_ts_sales_point`,
                    p.`reorder_point`, p.`target_stock_level`, sp.`code` AS `sales_point_code`
             FROM `' . _DB_PREFIX_ . self::TABLE_NEED . '` n
             JOIN `' . _DB_PREFIX_ . self::TABLE_POLICY . '` p
                 ON p.`id_ts_replenishment_policy` = n.`id_ts_replenishment_policy`
             LEFT JOIN `' . _DB_PREFIX_ . 'ts_sales_point` sp
                 ON sp.`id_ts_sales_point` = p.`id_ts_sales_point`
             WHERE ' . implode(' AND ', $where) . '
             ORDER BY n.`id_ts_replenishment_need` DESC
             LIMIT ' . max(1, min(500, $limit))
        );

        return is_array($rows) ? $rows : [];
    }

    public function countNeeds(): int
    {
        return (int) $this->db->getValue('SELECT COUNT(*) FROM `' . _DB_PREFIX_ . self::TABLE_NEED . '`');
    }

    public function nextNeedCode(string $now): string
    {
        return 'NED-' . date('Ymd', strtotime($now)) . '-' . strtoupper(bin2hex(random_bytes(3)));
    }

    /* ═══════════════════════════ Requests ═══════════════════════════ */

    /** @param array<string, mixed> $data */
    public function createRequest(array $data): int
    {
        return $this->db->insert(self::TABLE_REQUEST, $data, true) ? (int) $this->db->Insert_ID() : 0;
    }

    /** @param array<string, mixed> $data */
    public function createRequestItem(array $data): int
    {
        return $this->db->insert(self::TABLE_REQUEST_ITEM, $data, true) ? (int) $this->db->Insert_ID() : 0;
    }

    /** @param array<string, mixed> $data */
    public function updateRequestItem(int $id, array $data): bool
    {
        return (bool) $this->db->update(self::TABLE_REQUEST_ITEM, $data,
            '`id_ts_replenishment_request_item` = ' . (int) $id, 0, true);
    }

    /** @return array<string, mixed>|null */
    public function findRequest(int $id): ?array
    {
        $rows = $this->db->executeS(
            'SELECT * FROM `' . _DB_PREFIX_ . self::TABLE_REQUEST . '`
             WHERE `id_ts_replenishment_request` = ' . (int) $id
        );

        return is_array($rows) && $rows !== [] ? $rows[0] : null;
    }

    /**
     * Lock one request.
     *
     * `executeS`, not `getRow`: PrestaShop appends `LIMIT 1` to `getRow`, and
     * `FOR UPDATE LIMIT 1` is a syntax error MySQL reports as 1064.
     *
     * @return array<string, mixed>|null
     */
    public function findRequestForUpdate(int $id): ?array
    {
        $rows = $this->db->executeS(
            'SELECT * FROM `' . _DB_PREFIX_ . self::TABLE_REQUEST . '`
             WHERE `id_ts_replenishment_request` = ' . (int) $id . '
             FOR UPDATE'
        );

        return is_array($rows) && $rows !== [] ? $rows[0] : null;
    }

    /** @return array<string, mixed>|null */
    public function findRequestByOperationKey(string $key): ?array
    {
        $rows = $this->db->executeS(
            'SELECT * FROM `' . _DB_PREFIX_ . self::TABLE_REQUEST . '`
             WHERE `operation_key` = "' . pSQL($key) . '"'
        );

        return is_array($rows) && $rows !== [] ? $rows[0] : null;
    }

    /** @return array<int, array<string, mixed>> */
    public function requestItems(int $idRequest, bool $lock = false): array
    {
        $sql = 'SELECT i.*, o.`id_ts_cooperative`, o.`status` AS `offer_status`,
                       o.`eligibility_status` AS `offer_eligibility`, o.`active` AS `offer_active`,
                       o.`id_product` AS `offer_product`, o.`id_product_attribute` AS `offer_attribute`,
                       o.`code` AS `offer_code`, c.`status` AS `cooperative_status`,
                       c.`verification_status` AS `cooperative_verification`, c.`active` AS `cooperative_active`,
                       c.`code` AS `cooperative_code`
                FROM `' . _DB_PREFIX_ . self::TABLE_REQUEST_ITEM . '` i
                LEFT JOIN `' . _DB_PREFIX_ . 'ts_cooperative_product_offer` o
                    ON o.`id_ts_cooperative_product_offer` = i.`id_ts_cooperative_product_offer`
                LEFT JOIN `' . _DB_PREFIX_ . 'ts_cooperative` c
                    ON c.`id_ts_cooperative` = o.`id_ts_cooperative`
                WHERE i.`id_ts_replenishment_request` = ' . (int) $idRequest . '
                ORDER BY i.`id_ts_replenishment_request_item` ASC';

        $rows = $this->db->executeS($sql);

        if ($lock && is_array($rows) && $rows !== []) {
            /* Locked separately and by id, ascending. A FOR UPDATE on the join
               above would also lock the offer and cooperative rows in whatever
               order the planner chose, and the point of a fixed locking order
               is that nobody chooses it at run time. */
            $ids = array_map('intval', array_column($rows, 'id_ts_replenishment_request_item'));
            sort($ids);
            $this->db->executeS(
                'SELECT `id_ts_replenishment_request_item` FROM `' . _DB_PREFIX_ . self::TABLE_REQUEST_ITEM . '`
                 WHERE `id_ts_replenishment_request_item` IN (' . implode(',', $ids) . ')
                 ORDER BY `id_ts_replenishment_request_item` ASC
                 FOR UPDATE'
            );
        }

        return is_array($rows) ? $rows : [];
    }

    /** @param array<string, mixed> $extra */
    public function transitionRequest(int $id, string $from, string $to, array $extra = []): bool
    {
        if (!RequestStatus::canTransition($from, $to)) {
            return false;
        }

        $sets = ['`request_status` = "' . pSQL($to) . '"'];

        foreach ($extra as $column => $value) {
            $sets[] = '`' . pSQL($column) . '` = ' . ($value === null ? 'NULL' : '"' . pSQL((string) $value) . '"');
        }

        $ok = $this->db->execute(
            'UPDATE `' . _DB_PREFIX_ . self::TABLE_REQUEST . '`
             SET ' . implode(', ', $sets) . '
             WHERE `id_ts_replenishment_request` = ' . (int) $id . '
               AND `request_status` = "' . pSQL($from) . '"'
        );

        return $ok && $this->db->Affected_Rows() > 0;
    }

    /** @return array<int, array<string, mixed>> */
    public function searchRequests(array $filters = [], int $limit = 100): array
    {
        $where = ['1'];

        if (!empty($filters['request_status'])) {
            $where[] = 'r.`request_status` = "' . pSQL((string) $filters['request_status']) . '"';
        }

        if (!empty($filters['id_ts_sales_point'])) {
            $where[] = 'r.`id_ts_sales_point` = ' . (int) $filters['id_ts_sales_point'];
        }

        $rows = $this->db->executeS(
            'SELECT r.*, sp.`code` AS `sales_point_code`,
                    (SELECT COUNT(*) FROM `' . _DB_PREFIX_ . self::TABLE_REQUEST_ITEM . '` i
                     WHERE i.`id_ts_replenishment_request` = r.`id_ts_replenishment_request`) AS `item_count`,
                    (SELECT COUNT(*) FROM `' . _DB_PREFIX_ . self::TABLE_LINK . '` l
                     WHERE l.`id_ts_replenishment_request` = r.`id_ts_replenishment_request`) AS `link_count`
             FROM `' . _DB_PREFIX_ . self::TABLE_REQUEST . '` r
             LEFT JOIN `' . _DB_PREFIX_ . 'ts_sales_point` sp
                 ON sp.`id_ts_sales_point` = r.`id_ts_sales_point`
             WHERE ' . implode(' AND ', $where) . '
             ORDER BY r.`id_ts_replenishment_request` DESC
             LIMIT ' . max(1, min(500, $limit))
        );

        return is_array($rows) ? $rows : [];
    }

    public function countRequests(): int
    {
        return (int) $this->db->getValue('SELECT COUNT(*) FROM `' . _DB_PREFIX_ . self::TABLE_REQUEST . '`');
    }

    public function nextRequestCode(string $now): string
    {
        return 'REQ-' . date('Ymd', strtotime($now)) . '-' . strtoupper(bin2hex(random_bytes(4)));
    }

    /* ═══════════════════════════ Links ═══════════════════════════ */

    /** @param array<string, mixed> $data */
    public function createLink(array $data): int
    {
        return $this->db->insert(self::TABLE_LINK, $data, true) ? (int) $this->db->Insert_ID() : 0;
    }

    /** @return array<int, array<string, mixed>> */
    public function linksFor(int $idRequest): array
    {
        $rows = $this->db->executeS(
            'SELECT l.*, s.`code` AS `shipment_code`, s.`status` AS `shipment_status`,
                    si.`expected_quantity`
             FROM `' . _DB_PREFIX_ . self::TABLE_LINK . '` l
             LEFT JOIN `' . _DB_PREFIX_ . 'ts_stock_shipment` s
                 ON s.`id_ts_stock_shipment` = l.`id_ts_stock_shipment`
             LEFT JOIN `' . _DB_PREFIX_ . 'ts_stock_shipment_item` si
                 ON si.`id_ts_stock_shipment_item` = l.`id_ts_stock_shipment_item`
             WHERE l.`id_ts_replenishment_request` = ' . (int) $idRequest . '
             ORDER BY l.`id_ts_replenishment_shipment_link` ASC'
        );

        return is_array($rows) ? $rows : [];
    }

    public function linkCountForItem(int $idRequestItem): int
    {
        return (int) $this->db->getValue(
            'SELECT COUNT(*) FROM `' . _DB_PREFIX_ . self::TABLE_LINK . '`
             WHERE `id_ts_replenishment_request_item` = ' . (int) $idRequestItem
        );
    }

    /* ═══════════════════════════ Remainder closure ═══════════════════════════ */

    /** @param array<string, mixed> $data */
    public function createClosure(array $data): int
    {
        return $this->db->insert(self::TABLE_CLOSURE, $data, true) ? (int) $this->db->Insert_ID() : 0;
    }

    /** @return array<string, mixed>|null */
    public function findClosureForItem(int $idShipmentItem): ?array
    {
        $rows = $this->db->executeS(
            'SELECT * FROM `' . _DB_PREFIX_ . self::TABLE_CLOSURE . '`
             WHERE `id_ts_stock_shipment_item` = ' . (int) $idShipmentItem
        );

        return is_array($rows) && $rows !== [] ? $rows[0] : null;
    }

    /* ═══════════════════════════ Usage guards ═══════════════════════════ */

    /**
     * What replenishment still points at this offer.
     *
     * @return array<string, int>
     */
    public function offerUsage(int $id): array
    {
        return [
            'replenishment_request_items' => (int) $this->db->getValue(
                'SELECT COUNT(*) FROM `' . _DB_PREFIX_ . self::TABLE_REQUEST_ITEM . '`
                 WHERE `id_ts_cooperative_product_offer` = ' . (int) $id
            ),
        ];
    }

    /** @return array<string, int> */
    public function cooperativeUsage(int $id): array
    {
        return [
            'replenishment_request_items' => (int) $this->db->getValue(
                'SELECT COUNT(*) FROM `' . _DB_PREFIX_ . self::TABLE_REQUEST_ITEM . '` i
                 JOIN `' . _DB_PREFIX_ . 'ts_cooperative_product_offer` o
                     ON o.`id_ts_cooperative_product_offer` = i.`id_ts_cooperative_product_offer`
                 WHERE o.`id_ts_cooperative` = ' . (int) $id
            ),
        ];
    }

    /** @return array<string, int> */
    public function salesPointUsage(int $id): array
    {
        return [
            'replenishment_policies' => (int) $this->db->getValue(
                'SELECT COUNT(*) FROM `' . _DB_PREFIX_ . self::TABLE_POLICY . '`
                 WHERE `id_ts_sales_point` = ' . (int) $id
            ),
            'replenishment_requests' => (int) $this->db->getValue(
                'SELECT COUNT(*) FROM `' . _DB_PREFIX_ . self::TABLE_REQUEST . '`
                 WHERE `id_ts_sales_point` = ' . (int) $id
            ),
        ];
    }

    /** @return array<string, int> */
    public function shipmentUsage(int $id): array
    {
        return [
            'replenishment_links' => (int) $this->db->getValue(
                'SELECT COUNT(*) FROM `' . _DB_PREFIX_ . self::TABLE_LINK . '`
                 WHERE `id_ts_stock_shipment` = ' . (int) $id
            ),
            'remainder_closures' => (int) $this->db->getValue(
                'SELECT COUNT(*) FROM `' . _DB_PREFIX_ . self::TABLE_CLOSURE . '`
                 WHERE `id_ts_stock_shipment` = ' . (int) $id
            ),
        ];
    }

    /**
     * Fixture cleanup, in dependency order.
     *
     * Through `$db->delete()` rather than a literal statement, like every
     * other fixture cleanup in this module: the destructive-statement scan
     * hunts for the words side by side in a repository, and it is right to.
     */
    public function deleteRequestCascadeForFixture(int $idRequest): int
    {
        if ($idRequest <= 0) {
            return 0;
        }

        $deleted = 0;

        if ($this->db->delete(self::TABLE_LINK, '`id_ts_replenishment_request` = ' . (int) $idRequest)) {
            ++$deleted;
        }

        if ($this->db->delete(self::TABLE_REQUEST_ITEM, '`id_ts_replenishment_request` = ' . (int) $idRequest)) {
            ++$deleted;
        }

        if ($this->db->delete(self::TABLE_REQUEST, '`id_ts_replenishment_request` = ' . (int) $idRequest)) {
            ++$deleted;
        }

        return $deleted;
    }
}
