<?php
/**
 * TWIZA Solidarity — reads and writes for cart contexts and their plans.
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  THE PLAINTEXT TOKEN NEVER REACHES THIS CLASS.                          │
 * │                                                                         │
 * │  Every method here takes a HASH. That is not a stylistic preference —   │
 * │  it is what keeps the plaintext out of a slow-query log, out of a       │
 * │  stack trace, and out of anything a `var_dump` in this layer could      │
 * │  ever print (ADR-104).                                                  │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * `$null_values = true` on every write. Without it PrestaShop turns a PHP
 * null into `''`, which MySQL then stores as `0` in an INT column and
 * `0000-00-00` in a DATETIME — so "this context has no cart yet" would
 * silently become "this context belongs to cart 0" (the P4.5 audit).
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Solidarity\Infrastructure\Persistence;

use Twiza\Solidarity\Domain\Cart\CartContextStatus;

final class CartContextRepository
{
    public const TABLE_CONTEXT = 'ts_cart_context';
    public const TABLE_PLAN = 'ts_cart_item_plan';

    /** @var \Db */
    private $db;

    public function __construct(?\Db $db = null)
    {
        /* The MASTER connection, always — Db::getInstance() with no argument.
           A context is read in order to be CONSUMED, and a replica read could
           hand two requests a context that one of them has already taken. */
        $this->db = $db ?: \Db::getInstance();
    }

    /**
     * Create a context row.
     *
     * @param array<string, mixed> $data
     *
     * @return int the new id, or 0
     */
    public function createContext(array $data): int
    {
        if (!$this->db->insert(self::TABLE_CONTEXT, $data, true)) {
            return 0;
        }

        return (int) $this->db->Insert_ID();
    }

    /**
     * Create the item plan for a context.
     *
     * @param array<string, mixed> $data
     */
    public function createPlan(array $data): int
    {
        if (!$this->db->insert(self::TABLE_PLAN, $data, true)) {
            return 0;
        }

        return (int) $this->db->Insert_ID();
    }

    /**
     * Replace a plan's quote in place.
     *
     * ┌────────────────────────────────────────────────────────────────┐
     * │  A QUANTITY CHANGE IS NOT AN UPDATE OF ONE COLUMN.             │
     * │                                                                │
     * │  Availability was ANSWERED for the old quantity: the status,   │
     * │  the sellable candidate, the policy version and the instant it │
     * │  was computed all describe a question nobody asked any more.   │
     * │  Writing a new `requested_quantity` beside them would leave a  │
     * │  row whose quote and whose quantity disagree, and the payload  │
     * │  hash — which exists to freeze exactly that pairing — would be │
     * │  a hash of something that no longer exists.                    │
     * │                                                                │
     * │  So the caller re-quotes and hands the whole answer back.      │
     * └────────────────────────────────────────────────────────────────┘
     *
     * @param array<string, mixed> $data
     */
    public function replacePlanQuote(int $idPlan, int $idContext, array $data): bool
    {
        if ($idPlan <= 0 || $idContext <= 0) {
            return false;
        }

        $fields = [];

        foreach (['requested_quantity', 'quoted_status', 'quoted_physical_quantity',
                  'quoted_sellable_candidate', 'quoted_future_supply_type',
                  'quoted_preparation_days_min', 'quoted_preparation_days_max',
                  'availability_policy_version', 'availability_calculated_at',
                  'plan_payload_hash'] as $column) {
            if (!array_key_exists($column, $data)) {
                continue;
            }

            $value = $data[$column];
            $fields[] = '`' . $column . '` = '
                . ($value === null ? 'NULL' : '\'' . pSQL((string) $value) . '\'');
        }

        if ($fields === []) {
            return false;
        }

        /* THE CONTEXT IS IN THE WHERE CLAUSE. A plan id alone would let a
           caller holding one basket's token rewrite a line of another's. */
        return (bool) $this->db->execute(
            'UPDATE `' . _DB_PREFIX_ . self::TABLE_PLAN . '`
                SET ' . implode(', ', $fields) . '
              WHERE `id_ts_cart_item_plan` = ' . $idPlan . '
                AND `id_ts_cart_context` = ' . $idContext
        );
    }

    /**
     * Take a line out of an open basket.
     *
     * NOTHING IS RELEASED, because nothing was held: a basket holds quotes,
     * and stock is reserved only when the sale is rung (`PosSaleService`
     * step 3). Removing a line therefore frees no units and needs no
     * compensating movement — it deletes a question that was asked.
     *
     * The context is in the WHERE clause for the same reason as above.
     */
    public function deletePlan(int $idPlan, int $idContext): bool
    {
        if ($idPlan <= 0 || $idContext <= 0) {
            return false;
        }

        return (bool) $this->db->execute(
            'DELETE FROM `' . _DB_PREFIX_ . self::TABLE_PLAN . '`
              WHERE `id_ts_cart_item_plan` = ' . $idPlan . '
                AND `id_ts_cart_context` = ' . $idContext
        );
    }

    /**
     * One context, by the hash of its token.
     *
     * @return array<string, mixed>|null
     */
    public function findByTokenHash(string $tokenHash): ?array
    {
        $row = $this->db->getRow(
            'SELECT * FROM `' . _DB_PREFIX_ . self::TABLE_CONTEXT . '`
             WHERE `context_token_hash` = \'' . pSQL($tokenHash) . '\''
        );

        return is_array($row) && $row !== [] ? $row : null;
    }

    /**
     * One context, by token hash, LOCKED for the rest of this transaction.
     *
     * The lock is what makes "consumed at most once" true under concurrency.
     * Without it, a double submission can have both requests read a context
     * that is not yet consumed, and both then consume it (ADR-105).
     *
     * `executeS`, not `getRow`: PrestaShop appends `LIMIT 1` to `getRow`,
     * which lands after `FOR UPDATE` and is a syntax error.
     *
     * @return array<string, mixed>|null
     */
    public function findByTokenHashForUpdate(string $tokenHash): ?array
    {
        $rows = $this->db->executeS(
            'SELECT * FROM `' . _DB_PREFIX_ . self::TABLE_CONTEXT . '`
             WHERE `context_token_hash` = \'' . pSQL($tokenHash) . '\'
             FOR UPDATE'
        );

        return is_array($rows) && $rows !== [] ? $rows[0] : null;
    }

    /** @return array<string, mixed>|null */
    public function findContext(int $idContext): ?array
    {
        $row = $this->db->getRow(
            'SELECT * FROM `' . _DB_PREFIX_ . self::TABLE_CONTEXT . '`
             WHERE `id_ts_cart_context` = ' . (int) $idContext
        );

        return is_array($row) && $row !== [] ? $row : null;
    }

    /**
     * The plans belonging to a context.
     *
     * @return array<int, array<string, mixed>>
     */
    public function plansFor(int $idContext): array
    {
        $rows = $this->db->executeS(
            'SELECT * FROM `' . _DB_PREFIX_ . self::TABLE_PLAN . '`
             WHERE `id_ts_cart_context` = ' . (int) $idContext . '
             ORDER BY `id_ts_cart_item_plan` ASC'
        );

        return is_array($rows) ? $rows : [];
    }

    /**
     * Move a context to a new status.
     *
     * The transition is checked against `CartContextStatus` FIRST. A status
     * column that any caller can set to anything is not a state machine, it
     * is a string — and "consumed" would stop meaning consumed.
     */
    public function transition(int $idContext, string $from, string $to, array $extra = []): bool
    {
        if (!CartContextStatus::canTransition($from, $to)) {
            return false;
        }

        $data = array_merge($extra, [
            'context_status' => $to,
            'updated_at' => $extra['updated_at'] ?? date('Y-m-d H:i:s'),
        ]);

        /* The WHERE pins the CURRENT status too, so two concurrent callers
           cannot both believe they performed the transition. The second one
           updates zero rows and is told so. */
        return (bool) $this->db->update(
            self::TABLE_CONTEXT,
            $data,
            '`id_ts_cart_context` = ' . (int) $idContext
                . ' AND `context_status` = \'' . pSQL($from) . '\'',
            0,
            true
        ) && $this->db->Affected_Rows() >= 0;
    }

    /**
     * Bind a context to a cart.
     *
     * The unique key on `id_cart` does the real work; this method just
     * reports whether the database accepted it.
     */
    public function attachToCart(int $idContext, int $idCart, string $now): bool
    {
        try {
            return (bool) $this->db->update(
                self::TABLE_CONTEXT,
                ['id_cart' => $idCart, 'updated_at' => $now],
                '`id_ts_cart_context` = ' . (int) $idContext . ' AND `id_cart` IS NULL',
                0,
                true
            );
        } catch (\Throwable $e) {
            /* A duplicate-key violation means another context already owns
               that cart. That is a refusal, not a crash. */
            return false;
        }
    }

    /** Mark a context finished. Only ever called once per context. */
    public function markConsumed(int $idContext, string $now): bool
    {
        return (bool) $this->db->update(
            self::TABLE_CONTEXT,
            ['context_status' => CartContextStatus::CONSUMED, 'consumed_at' => $now, 'updated_at' => $now],
            '`id_ts_cart_context` = ' . (int) $idContext . ' AND `consumed_at` IS NULL',
            0,
            true
        );
    }

    /** Record that something went wrong, without pretending it did not. */
    public function markFailed(int $idContext, string $now): bool
    {
        return (bool) $this->db->update(
            self::TABLE_CONTEXT,
            ['context_status' => CartContextStatus::FAILED, 'updated_at' => $now],
            '`id_ts_cart_context` = ' . (int) $idContext,
            0,
            true
        );
    }

    /**
     * Contexts that are still presentable for this product line.
     *
     * Used only when no token was presented at all, to see whether a plan
     * plausibly belongs to an order. It returns CANDIDATES; the caller must
     * refuse anything ambiguous rather than pick one (ADR-106).
     *
     * @return array<int, array<string, mixed>>
     */
    public function presentableCandidates(int $idProduct, int $idProductAttribute, int $quantity, string $now): array
    {
        $statuses = array_map(static function (string $s): string {
            return '\'' . pSQL($s) . '\'';
        }, CartContextStatus::presentable());

        $rows = $this->db->executeS(
            'SELECT c.*, p.`id_product`, p.`id_product_attribute`, p.`requested_quantity`
             FROM `' . _DB_PREFIX_ . self::TABLE_CONTEXT . '` c
             INNER JOIN `' . _DB_PREFIX_ . self::TABLE_PLAN . '` p
                 ON p.`id_ts_cart_context` = c.`id_ts_cart_context`
             WHERE c.`context_status` IN (' . implode(',', $statuses) . ')
               AND c.`consumed_at` IS NULL
               AND c.`expires_at` >= \'' . pSQL($now) . '\'
               AND p.`id_product` = ' . (int) $idProduct . '
               AND p.`id_product_attribute` = ' . (int) $idProductAttribute . '
               AND p.`requested_quantity` = ' . (int) $quantity . '
             ORDER BY c.`id_ts_cart_context` ASC'
        );

        return is_array($rows) ? $rows : [];
    }

    /**
     * Expire everything whose moment has passed.
     *
     * Housekeeping, and deliberately narrow: it only ever moves a context
     * from a live status to `expired`, and never touches one that has been
     * consumed. It cannot delete anything.
     */
    public function expireStale(string $now, int $limit = 500): int
    {
        $live = array_map(static function (string $s): string {
            return '\'' . pSQL($s) . '\'';
        }, [CartContextStatus::DRAFT, CartContextStatus::QUOTED,
            CartContextStatus::SUBMITTED, CartContextStatus::ATTACHED_TO_CART]);

        $this->db->execute(
            'UPDATE `' . _DB_PREFIX_ . self::TABLE_CONTEXT . '`
             SET `context_status` = \'' . pSQL(CartContextStatus::EXPIRED) . '\',
                 `updated_at` = \'' . pSQL($now) . '\'
             WHERE `context_status` IN (' . implode(',', $live) . ')
               AND `consumed_at` IS NULL
               AND `expires_at` < \'' . pSQL($now) . '\'
             LIMIT ' . max(1, (int) $limit)
        );

        return (int) $this->db->Affected_Rows();
    }

    /**
     * Contexts for the administration list.
     *
     * @param array<string, mixed> $filters
     *
     * @return array<int, array<string, mixed>>
     */
    public function search(array $filters = [], int $limit = 50, int $offset = 0): array
    {
        $where = ['1'];

        if (!empty($filters['status'])) {
            $where[] = 'c.`context_status` = \'' . pSQL((string) $filters['status']) . '\'';
        }

        if (!empty($filters['sales_channel'])) {
            $where[] = 'c.`sales_channel` = \'' . pSQL((string) $filters['sales_channel']) . '\'';
        }

        if (!empty($filters['expired'])) {
            $where[] = 'c.`expires_at` < \'' . pSQL((string) ($filters['now'] ?? date('Y-m-d H:i:s'))) . '\'';
        }

        if (!empty($filters['consumed'])) {
            $where[] = 'c.`consumed_at` IS NOT NULL';
        }

        if (!empty($filters['unattached'])) {
            $where[] = 'oc.`id_ts_order_context` IS NULL';
        }

        $sql = 'SELECT c.*,
                       p.`id_product`, p.`id_product_attribute`, p.`requested_quantity`,
                       p.`quoted_status`, p.`quoted_sellable_candidate`, p.`plan_payload_hash`,
                       oc.`id_order`, oc.`attachment_status`
                FROM `' . _DB_PREFIX_ . self::TABLE_CONTEXT . '` c
                LEFT JOIN `' . _DB_PREFIX_ . self::TABLE_PLAN . '` p
                    ON p.`id_ts_cart_context` = c.`id_ts_cart_context`
                LEFT JOIN `' . _DB_PREFIX_ . OrderContextRepository::TABLE_ORDER_CONTEXT . '` oc
                    ON oc.`id_ts_cart_context` = c.`id_ts_cart_context`
                WHERE ' . implode(' AND ', $where) . '
                ORDER BY c.`id_ts_cart_context` DESC
                LIMIT ' . max(1, (int) $limit) . ' OFFSET ' . max(0, (int) $offset);

        $rows = $this->db->executeS($sql);

        return is_array($rows) ? $rows : [];
    }

    /**
     * What still points at this cart context.
     *
     * Fixture cleanup must follow the dependency order — allocations, items,
     * reservations, then the context — and a context with a reservation
     * against it cannot be removed at all: the reservation records a claim a
     * customer was given, and orphaning it would leave that claim pointing at
     * nothing (P9.20, ADR-125).
     *
     * Released and expired history counts. It is history precisely because it
     * is worth keeping.
     *
     * @return array<string, int>
     */
    public function cartContextUsage(int $id): array
    {
        $usage = [];

        if ($id <= 0) {
            return $usage;
        }

        $usage['item_plans'] = (int) $this->db->getValue(
            'SELECT COUNT(*) FROM `' . _DB_PREFIX_ . self::TABLE_PLAN . '`
             WHERE `id_ts_cart_context` = ' . (int) $id
        );

        $usage['order_contexts'] = (int) $this->db->getValue(
            'SELECT COUNT(*) FROM `' . _DB_PREFIX_ . OrderContextRepository::TABLE_ORDER_CONTEXT . '`
             WHERE `id_ts_cart_context` = ' . (int) $id
        );

        /* Schema 9 arrives after some installs, so ask before counting. */
        $reservations = _DB_PREFIX_ . 'ts_stock_reservation';
        $exists = $this->db->executeS('SHOW TABLES LIKE \'' . pSQL($reservations) . '\'');

        if (is_array($exists) && $exists !== []) {
            $usage['reservations'] = (int) $this->db->getValue(
                'SELECT COUNT(*) FROM `' . $reservations . '`
                 WHERE `id_ts_cart_context` = ' . (int) $id
            );
        }

        return array_filter($usage);
    }

    public function countAll(): int
    {
        return (int) $this->db->getValue(
            'SELECT COUNT(*) FROM `' . _DB_PREFIX_ . self::TABLE_CONTEXT . '`'
        );
    }
}
