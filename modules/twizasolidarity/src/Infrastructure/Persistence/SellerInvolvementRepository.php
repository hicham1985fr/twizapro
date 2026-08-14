<?php
/**
 * TWIZA Solidarity — was a seller genuinely involved in this order, and which?
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  THE ANSWER IS QUERIED, NEVER ASSUMED — AND IT COMES WITH ITS REASON.  │
 * │                                                                        │
 * │  §14 forbids attributing an outcome to a seller that was never         │
 * │  involved. That rule is worth only as much as the evidence behind the  │
 * │  word "involved", so this class returns the BASIS alongside the answer │
 * │  and never returns a bare false that could mean four different things. │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * WHAT THE SCHEMA ACTUALLY OFFERS, MEASURED
 *
 * Exactly two tables can connect an order to a seller:
 *
 *   · `ts_order_fulfillment` → `id_ts_sales_point`. A sales point is NOT a
 *     seller. `ts_sales_point` carries no owner column at all, and the only
 *     one that exists in production is a platform warehouse. Fulfilment
 *     therefore establishes that goods moved, never whose goods they were.
 *
 *   · `ts_settlement_line` → `id_ts_cooperative_snapshot`. This is the only
 *     column in the schema that could name a seller for an order — and the
 *     table it points at DOES NOT EXIST in this database. The reference is
 *     dangling.
 *
 * Both tables are empty, so the question is presently moot for all 602 orders.
 * It is asked properly anyway, because the day one of them fills is the day
 * the answer must already be trustworthy.
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Solidarity\Infrastructure\Persistence;

final class SellerInvolvementRepository
{
    /** No operational record connects this order to anything. */
    public const BASIS_NONE = 'none';

    /** A settlement line names a seller. The only basis that yields an id. */
    public const BASIS_SETTLEMENT_LINE = 'settlement_line';

    /**
     * Goods moved through a sales point, which does not identify a seller.
     *
     * Involvement is FALSE under this basis. A sales point in this schema has
     * no owner, so reading fulfilment as seller involvement would attribute
     * outcomes to whoever happened to hold the stock — including the
     * platform's own warehouse.
     */
    public const BASIS_FULFILMENT_WITHOUT_SELLER_IDENTITY = 'fulfilment_without_seller_identity';

    /** The settlement chain exists but its snapshot table is absent. */
    public const BASIS_SELLER_IDENTITY_UNRESOLVABLE = 'seller_identity_unresolvable';

    /** @var \Db */
    private $db;

    public function __construct(?\Db $db = null)
    {
        $this->db = $db ?? \Db::getInstance();
    }

    /**
     * @return array{involved:bool,id_seller:?int,basis:string}
     */
    public function forOrder(int $idOrder): array
    {
        if ($idOrder <= 0) {
            return $this->answer(false, null, self::BASIS_NONE);
        }

        $settlementLines = $this->tableExists('ts_settlement_line')
            ? (array) $this->db->executeS(
                'SELECT `id_ts_cooperative_snapshot` FROM `' . _DB_PREFIX_ . 'ts_settlement_line`
                  WHERE `id_order` = ' . (int) $idOrder)
            : [];

        if ($settlementLines !== []) {
            $idSeller = $this->resolveSnapshotToSeller($settlementLines);

            /* A settlement line whose seller cannot be resolved proves that
               SOMETHING was settled, and refuses to say for whom. That is not
               involvement anyone may be attributed with. */
            return $idSeller === null
                ? $this->answer(false, null, self::BASIS_SELLER_IDENTITY_UNRESOLVABLE)
                : $this->answer(true, $idSeller, self::BASIS_SETTLEMENT_LINE);
        }

        $fulfilments = $this->tableExists('ts_order_fulfillment')
            ? (array) $this->db->executeS(
                'SELECT `id_ts_sales_point` FROM `' . _DB_PREFIX_ . 'ts_order_fulfillment`
                  WHERE `id_order` = ' . (int) $idOrder)
            : [];

        if ($fulfilments !== []) {
            return $this->answer(false, null, self::BASIS_FULFILMENT_WITHOUT_SELLER_IDENTITY);
        }

        return $this->answer(false, null, self::BASIS_NONE);
    }

    /**
     * Orders for which any seller involvement can be established at all.
     *
     * @return int[]
     */
    public function ordersWithSellerInvolvement(): array
    {
        if (!$this->tableExists('ts_settlement_line')) {
            return [];
        }

        $orders = [];

        foreach ((array) $this->db->executeS(
            'SELECT DISTINCT `id_order` FROM `' . _DB_PREFIX_ . 'ts_settlement_line`
              WHERE `id_order` > 0') as $row) {
            $answer = $this->forOrder((int) $row['id_order']);

            if ($answer['involved']) {
                $orders[] = (int) $row['id_order'];
            }
        }

        return $orders;
    }

    /**
     * @param array<int,array<string,mixed>> $lines
     */
    private function resolveSnapshotToSeller(array $lines): ?int
    {
        if (!$this->tableExists('ts_cooperative_snapshot')) {
            return null;
        }

        foreach ($lines as $line) {
            $idSnapshot = (int) ($line['id_ts_cooperative_snapshot'] ?? 0);

            if ($idSnapshot <= 0) {
                continue;
            }

            /* ADR-118: no explicit LIMIT on getValue(). */
            $idSeller = (int) $this->db->getValue(
                'SELECT `id_ts_cooperative` FROM `' . _DB_PREFIX_ . 'ts_cooperative_snapshot`
                  WHERE `id_ts_cooperative_snapshot` = ' . $idSnapshot);

            if ($idSeller > 0) {
                return $idSeller;
            }
        }

        return null;
    }

    private function tableExists(string $table): bool
    {
        $found = $this->db->executeS(
            'SHOW TABLES LIKE \'' . pSQL(_DB_PREFIX_ . $table) . '\'');

        return is_array($found) && $found !== [];
    }

    /**
     * @return array{involved:bool,id_seller:?int,basis:string}
     */
    private function answer(bool $involved, ?int $idSeller, string $basis): array
    {
        return ['involved' => $involved, 'id_seller' => $idSeller, 'basis' => $basis];
    }
}
