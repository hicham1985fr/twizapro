<?php
/**
 * TWIZA Solidarity — reading and writing the discounts given at a counter.
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  THE UNIQUE OPERATION KEY IS THE ENFORCEMENT.                          │
 * │                                                                        │
 * │  `pos-discount-<order>`: one discount per order however many times a   │
 * │  caller retries, refused by MySQL rather than by a check in PHP that   │
 * │  two clicks in the same second can race.                               │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * MONEY LEAVES HERE AS A STRING AND ARRIVES AS ONE, as everywhere else in
 * this module: `DECIMAL(20,6)` comes back from MySQL as a string already, and
 * nothing here casts one to a float on the way past.
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Solidarity\Infrastructure\Persistence;

use Twiza\Solidarity\Domain\Pos\CounterDiscountPolicy;

final class CounterDiscountRepository
{
    public const TABLE = 'ts_pos_discount';

    /** The table the live grants live in. */
    private const GRANTS = 'ts_sales_point_user';

    /** @var \Db */
    private $db;

    public function __construct(?\Db $db = null)
    {
        $this->db = $db ?? \Db::getInstance();
    }

    /* ── reading ──────────────────────────────────────────────────────── */

    /**
     * Who holds a live grant at this point, and may therefore authorize.
     *
     * ONE LIST, FROM THE GRANTS THEMSELVES. A screen offering names built any
     * other way would offer people the service is going to refuse — and the
     * cashier would learn that only after the customer had agreed to a price.
     *
     * @return array<int, array<string, mixed>>
     */
    public function authorizersFor(int $salesPointId): array
    {
        if ($salesPointId < 1) {
            return [];
        }

        $rows = $this->db->executeS(
            'SELECT a.`id_employee`,
                    CONCAT(e.`firstname`, \' \', e.`lastname`) AS `who`
               FROM `' . _DB_PREFIX_ . self::GRANTS . '` a
               JOIN `' . _DB_PREFIX_ . 'employee` e ON e.`id_employee` = a.`id_employee`
              WHERE a.`id_ts_sales_point` = ' . $salesPointId . '
                AND a.`revoked_at` IS NULL
                AND e.`active` = 1
              ORDER BY `who` ASC'
        );

        return is_array($rows) ? $rows : [];
    }

    /** @return array<string, mixed>|null */
    public function byOperationKey(string $key): ?array
    {
        if ($key === '') {
            return null;
        }

        $row = $this->db->getRow(
            'SELECT * FROM `' . _DB_PREFIX_ . self::TABLE . '`
              WHERE `operation_key` = \'' . pSQL($key) . '\''
        );

        return is_array($row) && $row !== [] ? $row : null;
    }

    /**
     * The discounts given at a counter, newest first, with their people.
     *
     * @return array<int, array<string, mixed>>
     */
    public function recentFor(int $salesPointId, int $limit = 50): array
    {
        if ($salesPointId < 1) {
            return [];
        }

        $rows = $this->db->executeS(
            'SELECT d.*, o.`reference` AS `order_reference`,
                    CONCAT(a.`firstname`, \' \', a.`lastname`) AS `authorized_by`,
                    CONCAT(r.`firstname`, \' \', r.`lastname`) AS `recorded_by`
               FROM `' . _DB_PREFIX_ . self::TABLE . '` d
               LEFT JOIN `' . _DB_PREFIX_ . 'orders` o ON o.`id_order` = d.`id_order`
               LEFT JOIN `' . _DB_PREFIX_ . 'employee` a ON a.`id_employee` = d.`authorized_by_employee`
               LEFT JOIN `' . _DB_PREFIX_ . 'employee` r ON r.`id_employee` = d.`recorded_by_employee`
              WHERE d.`id_ts_sales_point` = ' . $salesPointId . '
              ORDER BY d.`occurred_at` DESC, d.`id_ts_pos_discount` DESC
              LIMIT ' . max(1, min(200, $limit))
        );

        return is_array($rows) ? $rows : [];
    }

    /* ── writing ──────────────────────────────────────────────────────── */

    /** Returns the new id, or 0 when the unique key refused it. */
    public function record(
        int $salesPointId,
        int $idOrder,
        int $idCartRule,
        string $amount,
        string $saleBefore,
        string $reason,
        int $authorizer,
        int $cashier,
        string $operationKey
    ): int {
        if ($salesPointId < 1 || $idOrder < 1 || $authorizer < 1 || $cashier < 1
            || $operationKey === '' || $reason === '') {
            return 0;
        }

        $now = date('Y-m-d H:i:s');

        $fields = [
            'id_ts_sales_point' => $salesPointId,
            'id_order' => $idOrder,
            'amount' => pSQL(CounterDiscountPolicy::normalise($amount)),
            'sale_before' => pSQL(CounterDiscountPolicy::normalise($saleBefore)),
            'reason' => pSQL($reason),
            'authorized_by_employee' => $authorizer,
            'recorded_by_employee' => $cashier,
            'occurred_at' => pSQL($now),
            'operation_key' => pSQL($operationKey),
            'created_at' => pSQL($now),
        ];

        /* ABSENT, NOT ZERO. A discount whose cart rule could not be created is
           a discount that did not reach the order — and `id_cart_rule` 0 would
           read as « rule number zero » rather than « no rule ». */
        if ($idCartRule > 0) {
            $fields['id_cart_rule'] = $idCartRule;
        }

        $ok = $this->db->insert(self::TABLE, $fields, false, true, \Db::INSERT_IGNORE);

        return $ok ? (int) $this->db->Insert_ID() : 0;
    }

    public function countAt(int $salesPointId): int
    {
        if ($salesPointId < 1) {
            return 0;
        }

        return (int) $this->db->getValue(
            'SELECT COUNT(*) FROM `' . _DB_PREFIX_ . self::TABLE . '`
              WHERE `id_ts_sales_point` = ' . $salesPointId
        );
    }
}
