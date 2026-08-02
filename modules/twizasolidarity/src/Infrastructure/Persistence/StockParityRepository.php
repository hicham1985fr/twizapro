<?php
/**
 * TWIZA Solidarity — reading both stock figures, and recording what they said.
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  `stock_available` IS READ HERE, AND NOWHERE WRITTEN.                   │
 * │                                                                         │
 * │  There is exactly one SELECT against it in this file and no INSERT,     │
 * │  UPDATE or DELETE — in this class or any other (ADR-061, ADR-097,       │
 * │  ADR-186).                                                              │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Solidarity\Infrastructure\Persistence;

use Twiza\Solidarity\Domain\Coexistence\ParityClassification;

final class StockParityRepository
{
    public const TABLE_SNAPSHOT = 'ts_stock_parity_snapshot';

    /** @var \Db */
    private $db;

    public function __construct(?\Db $db = null)
    {
        $this->db = $db ?: \Db::getInstance();
    }

    /* ═══════════════════════ Reading both sides ═══════════════════════ */

    /**
     * PrestaShop's published quantity, per (product, combination).
     *
     * The ONLY read of `stock_available` in the module, and it is a SELECT.
     * `depends_on_stock` comes back with it because a row driven by Advanced
     * Stock Management belongs to a third system and is left alone entirely.
     *
     * @return array<string, array{quantity: int, depends_on_stock: int, id_shop: int}>
     */
    public function shopQuantities(int $idShop = 0): array
    {
        $rows = $this->db->executeS(
            'SELECT `id_product`, `id_product_attribute`, `id_shop`,
                    `quantity`, `depends_on_stock`
             FROM `' . _DB_PREFIX_ . 'stock_available`'
            . ($idShop > 0 ? ' WHERE `id_shop` = ' . (int) $idShop : '')
            . ' ORDER BY `id_product` ASC, `id_product_attribute` ASC'
        );

        $out = [];

        foreach ((array) $rows as $row) {
            $key = (int) $row['id_product'] . ':' . (int) $row['id_product_attribute'];
            $out[$key] = [
                'quantity' => (int) $row['quantity'],
                'depends_on_stock' => (int) $row['depends_on_stock'],
                'id_shop' => (int) $row['id_shop'],
            ];
        }

        return $out;
    }

    /*
     * `ledgerBalances()` USED TO LIVE HERE, and it decided sellability itself:
     * a SQL CASE over location type, location active, batch status and expiry.
     *
     * Four columns. The authoritative policy decides it from thirteen, and the
     * nine it did not check included whether the sales point was active, whether
     * it was suspended, and whether it could store stock at all. Stock at a
     * deactivated sales point was counted sellable — and P15 was about to
     * publish that number to `stock_available` (ADR-189).
     *
     * The sellable figure now comes from `AvailabilityService::sellableTotals()`,
     * which classifies through `AvailabilityEligibilityPolicy` like every other
     * read in the module. There is no second implementation left to drift.
     */
    /**
     * One row's published quantity, read from the database.
     *
     * The same read as `shopQuantities()`, narrowed to a single row — one
     * class owning "what does PrestaShop say", so the bulk figure the plan is
     * built from and the single figure the write is gated on cannot drift
     * apart (ADR-189).
     *
     * It exists because `new StockAvailable($id)` cannot be trusted for this
     * question: PrestaShop's `EntityMapper` caches loaded entities for the
     * life of the request, and a `ROLLBACK` does not evict them, so a failed
     * apply left the object reporting a quantity the database never held
     * (ADR-196).
     *
     * Returns null when there is no such row, because "no row" and "zero" are
     * different answers.
     */
    public function shopQuantityById(int $idStockAvailable): ?int
    {
        if ($idStockAvailable <= 0) {
            return null;
        }

        $rows = $this->db->executeS(
            'SELECT `quantity` FROM `' . _DB_PREFIX_ . 'stock_available`
             WHERE `id_stock_available` = ' . (int) $idStockAvailable
        );

        return is_array($rows) && $rows !== [] ? (int) $rows[0]['quantity'] : null;
    }

    /**
     * How many shops this installation has.
     *
     * Read from the shop table rather than from `Shop::getShops()`, which
     * filters by the active context and would answer 1 on a multi-shop store
     * viewed from inside one shop — exactly the reading that makes the defect
     * invisible (ADR-200).
     */
    public function shopCount(): int
    {
        return (int) $this->db->getValue(
            'SELECT COUNT(*) FROM `' . _DB_PREFIX_ . 'shop`');
    }

    /**
     * Products whose `stock_available` rows span more than one shop.
     *
     * The concrete evidence of the ambiguity, countable on any installation.
     * Zero on a single-shop store; on a multi-shop store it is the number of
     * rows the comparison would have silently collapsed.
     */
    public function productsSpanningShops(): int
    {
        return (int) $this->db->getValue(
            'SELECT COUNT(*) FROM (
                SELECT `id_product`, `id_product_attribute`
                FROM `' . _DB_PREFIX_ . 'stock_available`
                GROUP BY `id_product`, `id_product_attribute`
                HAVING COUNT(DISTINCT `id_shop`) > 1
             ) AS spanning');
    }

    /**
     * Products TWIZA holds any batch for at all.
     *
     * The distinction that keeps the report readable: a product TWIZA has
     * never received is not a discrepancy, it is a product TWIZA has never
     * received (ADR-187).
     *
     * @return array<string, bool>
     */
    public function trackedProducts(): array
    {
        $rows = $this->db->executeS(
            'SELECT DISTINCT `id_product_snapshot` AS `id_product`,
                    `id_product_attribute_snapshot` AS `id_product_attribute`
             FROM `' . _DB_PREFIX_ . 'ts_stock_batch`'
        );

        $out = [];

        foreach ((array) $rows as $row) {
            $out[(int) $row['id_product'] . ':' . (int) $row['id_product_attribute']] = true;
        }

        return $out;
    }

    /* ═══════════════════════ Snapshots ═══════════════════════ */

    /** @param array<string, mixed> $data */
    public function createSnapshot(array $data): int
    {
        return $this->db->insert(self::TABLE_SNAPSHOT, $data, true) ? (int) $this->db->Insert_ID() : 0;
    }

    /** @return array<string, mixed>|null */
    public function findSnapshotByOperationKey(string $key): ?array
    {
        $rows = $this->db->executeS(
            'SELECT * FROM `' . _DB_PREFIX_ . self::TABLE_SNAPSHOT . '`
             WHERE `operation_key` = "' . pSQL($key) . '"'
        );

        return is_array($rows) && $rows !== [] ? $rows[0] : null;
    }

    /**
     * Every row of one measurement run.
     *
     * @return array<int, array<string, mixed>>
     */
    public function snapshotRun(string $code, int $limit = 500): array
    {
        $rows = $this->db->executeS(
            'SELECT * FROM `' . _DB_PREFIX_ . self::TABLE_SNAPSHOT . '`
             WHERE `code` = "' . pSQL($code) . '"
             ORDER BY `divergence_magnitude` DESC, `id_product` ASC
             LIMIT ' . max(1, min(2000, $limit))
        );

        return is_array($rows) ? $rows : [];
    }

    /**
     * The measurement runs, newest first, with what each one found.
     *
     * @return array<int, array<string, mixed>>
     */
    public function runs(int $limit = 20): array
    {
        $divergent = implode(',', array_map(static function (string $c): string {
            return '"' . pSQL($c) . '"';
        }, ParityClassification::divergent()));

        $rows = $this->db->executeS(
            'SELECT `code`, `coexistence_mode`, `policy_version`,
                    MIN(`measured_at`) AS `measured_at`,
                    MAX(`measured_by_employee`) AS `measured_by_employee`,
                    COUNT(*) AS `rows_measured`,
                    SUM(CASE WHEN `classification` IN (' . $divergent . ') THEN 1 ELSE 0 END) AS `divergent`,
                    SUM(CASE WHEN `classification` IN (' . $divergent . ')
                        THEN `divergence_magnitude` ELSE 0 END) AS `total_magnitude`,
                    SUM(CASE WHEN `risk` = "oversell" THEN 1 ELSE 0 END) AS `oversell`,
                    SUM(CASE WHEN `risk` = "undersell" THEN 1 ELSE 0 END) AS `undersell`,
                    SUM(`tracked_by_twiza`) AS `tracked`
             FROM `' . _DB_PREFIX_ . self::TABLE_SNAPSHOT . '`
             GROUP BY `code`, `coexistence_mode`, `policy_version`
             ORDER BY MIN(`measured_at`) DESC
             LIMIT ' . max(1, min(200, $limit))
        );

        return is_array($rows) ? $rows : [];
    }

    /**
     * The divergent rows of the most recent run.
     *
     * @return array<int, array<string, mixed>>
     */
    public function latestDivergences(int $limit = 100): array
    {
        $code = (string) $this->db->getValue(
            'SELECT `code` FROM `' . _DB_PREFIX_ . self::TABLE_SNAPSHOT . '`
             ORDER BY `measured_at` DESC, `id_ts_stock_parity_snapshot` DESC'
        );

        if ($code === '') {
            return [];
        }

        $divergent = implode(',', array_map(static function (string $c): string {
            return '"' . pSQL($c) . '"';
        }, ParityClassification::divergent()));

        $rows = $this->db->executeS(
            'SELECT * FROM `' . _DB_PREFIX_ . self::TABLE_SNAPSHOT . '`
             WHERE `code` = "' . pSQL($code) . '"
               AND `classification` IN (' . $divergent . ')
             ORDER BY `divergence_magnitude` DESC, `id_product` ASC
             LIMIT ' . max(1, min(500, $limit))
        );

        return is_array($rows) ? $rows : [];
    }

    public function countSnapshots(): int
    {
        return (int) $this->db->getValue(
            'SELECT COUNT(*) FROM `' . _DB_PREFIX_ . self::TABLE_SNAPSHOT . '`');
    }

    public function countRuns(): int
    {
        return (int) $this->db->getValue(
            'SELECT COUNT(DISTINCT `code`) FROM `' . _DB_PREFIX_ . self::TABLE_SNAPSHOT . '`');
    }

    public function nextRunCode(string $now): string
    {
        return 'PAR-' . date('Ymd', strtotime($now)) . '-' . strtoupper(bin2hex(random_bytes(3)));
    }

    /* ═══════════════════════ Usage guards ═══════════════════════ */

    /**
     * Snapshots naming one product.
     *
     * A measurement is evidence of what two systems said on a day. It survives
     * the product being removed from TWIZA's tracking, which is exactly when
     * somebody would want to read it.
     *
     * @return array<string, int>
     */
    public function productUsage(int $idProduct): array
    {
        return ['parity_snapshots' => (int) $this->db->getValue(
            'SELECT COUNT(*) FROM `' . _DB_PREFIX_ . self::TABLE_SNAPSHOT . '`
             WHERE `id_product` = ' . (int) $idProduct)];
    }

    /* ═══════════════════════ Fixtures ═══════════════════════ */

    /**
     * Remove one measurement run.
     *
     * FOR FIXTURES. There is no operator-facing delete for a snapshot: it is a
     * record of what was measured, and deleting it would remove the evidence
     * that a gap once existed.
     */
    public function deleteRunForFixture(string $code): int
    {
        /* Written plainly. The first version put a cast and a ternary on one
           line, which worked but made "did it delete?" and "how many?" the
           same expression — and when a stray run turned up during verification
           that was the first thing that had to be ruled out. */
        $this->db->delete(self::TABLE_SNAPSHOT, '`code` = "' . pSQL($code) . '"');

        return (int) $this->db->Affected_Rows();
    }
}
