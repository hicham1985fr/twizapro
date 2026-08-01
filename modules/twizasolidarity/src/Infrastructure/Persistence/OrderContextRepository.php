<?php
/**
 * TWIZA Solidarity — the binding between an order and the context it came from.
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  THE DATABASE ENFORCES "ONCE", NOT THIS CODE.                           │
 * │                                                                         │
 * │  Two unique keys — one on `id_order`, one on `id_ts_cart_context` —     │
 * │  make a replayed token impossible rather than merely unlikely. A PHP    │
 * │  check would be a race: two requests can both find nothing and both     │
 * │  insert. Here the second insert is refused by MySQL, and `attach()`     │
 * │  reports that as an outcome instead of letting it throw (ADR-105).      │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Solidarity\Infrastructure\Persistence;

use Twiza\Solidarity\Domain\Cart\AttachmentFailure;

final class OrderContextRepository
{
    public const TABLE_ORDER_CONTEXT = 'ts_order_context';
    public const TABLE_FAILURE = 'ts_order_context_failure';

    /** @var \Db */
    private $db;

    public function __construct(?\Db $db = null)
    {
        $this->db = $db ?: \Db::getInstance();
    }

    /**
     * Write the binding.
     *
     * @param array<string, mixed> $data
     *
     * @return int the new id, 0 if the database refused it
     */
    public function attach(array $data): int
    {
        try {
            if (!$this->db->insert(self::TABLE_ORDER_CONTEXT, $data, true)) {
                return 0;
            }
        } catch (\Throwable $e) {
            /* Almost certainly a unique-key violation: this order or this
               context is already bound. Either way the answer is the same —
               we did not create a binding, and the caller must not pretend
               we did. */
            return 0;
        }

        return (int) $this->db->Insert_ID();
    }

    /** @return array<string, mixed>|null */
    public function findByOrder(int $idOrder): ?array
    {
        $row = $this->db->getRow(
            'SELECT * FROM `' . _DB_PREFIX_ . self::TABLE_ORDER_CONTEXT . '`
             WHERE `id_order` = ' . (int) $idOrder
        );

        return is_array($row) && $row !== [] ? $row : null;
    }

    /** @return array<string, mixed>|null */
    public function findByContext(int $idContext): ?array
    {
        $row = $this->db->getRow(
            'SELECT * FROM `' . _DB_PREFIX_ . self::TABLE_ORDER_CONTEXT . '`
             WHERE `id_ts_cart_context` = ' . (int) $idContext
        );

        return is_array($row) && $row !== [] ? $row : null;
    }

    /**
     * Record an attachment that did not happen.
     *
     * ALWAYS succeeds as far as the caller is concerned. A failure to record
     * a failure must never escalate into an exception that reaches
     * `validateOrder()` — the order exists, and the customer's order is worth
     * more than our diagnostics (ADR-106).
     *
     * @param array<string, mixed> $data
     */
    public function recordFailure(array $data): bool
    {
        try {
            if (!AttachmentFailure::isValid((string) ($data['failure_code'] ?? ''))) {
                $data['failure_code'] = AttachmentFailure::UNEXPECTED_ERROR;
            }

            return (bool) $this->db->insert(self::TABLE_FAILURE, $data, true);
        } catch (\Throwable $e) {
            return false;
        }
    }

    /**
     * Failures, most recent first.
     *
     * @return array<int, array<string, mixed>>
     */
    public function failures(array $filters = [], int $limit = 50): array
    {
        $where = ['1'];

        if (!empty($filters['failure_code'])) {
            $where[] = '`failure_code` = \'' . pSQL((string) $filters['failure_code']) . '\'';
        }

        if (!empty($filters['id_order'])) {
            $where[] = '`id_order` = ' . (int) $filters['id_order'];
        }

        $rows = $this->db->executeS(
            'SELECT * FROM `' . _DB_PREFIX_ . self::TABLE_FAILURE . '`
             WHERE ' . implode(' AND ', $where) . '
             ORDER BY `id_ts_order_context_failure` DESC
             LIMIT ' . max(1, (int) $limit)
        );

        return is_array($rows) ? $rows : [];
    }

    /**
     * How many failures of each kind.
     *
     * @return array<string, int>
     */
    public function failureCounts(): array
    {
        $rows = $this->db->executeS(
            'SELECT `failure_code`, COUNT(*) AS `n`
             FROM `' . _DB_PREFIX_ . self::TABLE_FAILURE . '`
             GROUP BY `failure_code`'
        );

        $out = [];

        foreach ((array) $rows as $row) {
            $out[(string) $row['failure_code']] = (int) $row['n'];
        }

        return $out;
    }

    /**
     * The order's product lines, as PrestaShop recorded them.
     *
     * Read from `order_detail` rather than from the cart: the cart is what
     * was asked for, and the order detail is what was actually sold. If
     * anything transformed the contents between the two — a pack expansion,
     * a landing-page rewrite — the difference must show up here, because
     * that is precisely the mismatch attachment exists to catch (ADR-107).
     *
     * @return array<int, array<string, mixed>>
     */
    public function orderLines(int $idOrder): array
    {
        $rows = $this->db->executeS(
            'SELECT `id_order_detail`, `product_id`, `product_attribute_id`, `product_quantity`
             FROM `' . _DB_PREFIX_ . 'order_detail`
             WHERE `id_order` = ' . (int) $idOrder . '
             ORDER BY `id_order_detail` ASC'
        );

        return is_array($rows) ? $rows : [];
    }

    /**
     * What still points at this order context.
     *
     * A context is the record of what a customer was told and which order it
     * became. Once a reservation or a fulfillment names it, removing it would
     * leave those rows pointing at nothing — and they are precisely the rows
     * somebody consults when an order goes wrong (ADR-125).
     *
     * @return array<string, int>
     */
    public function orderContextUsage(int $id): array
    {
        $usage = [];

        if ($id <= 0) {
            return $usage;
        }

        foreach ([
            'reservations' => ['ts_stock_reservation', 'id_ts_order_context'],
            'fulfillments' => ['ts_order_fulfillment', 'id_ts_order_context'],
        ] as $label => [$table, $column]) {
            $full = _DB_PREFIX_ . $table;

            /* Asked, not assumed: an install can sit at schema 8 or 9. */
            if (!$this->db->executeS('SHOW TABLES LIKE \'' . pSQL($full) . '\'')) {
                continue;
            }

            $usage[$label] = (int) $this->db->getValue(
                'SELECT COUNT(*) FROM `' . $full . '` WHERE `' . bqSQL($column) . '` = ' . (int) $id
            );
        }

        return $usage;
    }

    public function countAll(): int
    {
        return (int) $this->db->getValue(
            'SELECT COUNT(*) FROM `' . _DB_PREFIX_ . self::TABLE_ORDER_CONTEXT . '`'
        );
    }
}
