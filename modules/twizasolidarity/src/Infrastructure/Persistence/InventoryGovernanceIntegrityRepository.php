<?php
/**
 * TWIZA Solidarity — the inventory model's meaning, guarded.
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  STRICTLY READ-ONLY. NOTHING HERE REPAIRS ANYTHING.                    │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * P17-D5 added no storage, so there is no new data to police. What these
 * checks defend is a set of DISTINCTIONS that cost nothing to hold and are
 * expensive to recover once lost:
 *
 *   · goods stored at a TWIZA sales point are not TWIZA's goods;
 *   · the batch carries provenance, the ledger carries location, and neither
 *     may learn to answer for the other;
 *   · there is ONE quantity — a second one, however convenient, is the
 *     beginning of a drift nobody can adjudicate;
 *   · the fulfilment mode is declared by a human decision, never deduced from
 *     whether a shelf happens to be full.
 *
 * `inventory_second_quantity_system` is the one worth reading twice. A column
 * called `cooperative_quantity` or `online_quantity` would look like a
 * performance improvement on the day it is added, and like an unreconcilable
 * discrepancy every day after.
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Solidarity\Infrastructure\Persistence;

use Twiza\Solidarity\Domain\Stock\InventoryFacts;
use Twiza\Solidarity\Infrastructure\Source\ModuleSourceIndex;

final class InventoryGovernanceIntegrityRepository
{
    private const SEVERITY_ERROR = 'error';
    private const SAMPLE_LIMIT = 5;
    /* The screen this check sends the operator to. It named a class that
       has no tab, so the row rendered a link that led nowhere. */
    private const TARGET = 'AdminTsStockLedger';

    /** ADR-165: a scanner that names its own needles reports itself. */
    private const SELF = 'InventoryGovernanceIntegrityRepository.php';

    /** @var \Db */
    private $db;

    /** @var ModuleSourceIndex */
    private $source;

    public function __construct(?\Db $db = null, ?ModuleSourceIndex $source = null)
    {
        $this->db = $db ?? \Db::getInstance();
        $this->source = $source ?? new ModuleSourceIndex();
    }

    /** @return array<int,array{key:string,severity:string,count:int,sample:string,target:string}> */
    public function runAll(): array
    {
        $checks = [
            $this->modeInferredFromStock(),
            $this->locationTreatedAsProvenance(),
            $this->allocationProblemsMerged(),
        ];

        if (!$this->tableExists('ts_stock_batch')) {
            return $checks;
        }

        return array_merge($checks, [
            $this->secondQuantitySystem(),
            $this->batchCarriesLocation(),
            $this->provenanceLost(),
        ]);
    }

    /* ═══════════ structural: meaningful with one pilot batch ═══════════ */

    /**
     * Does anything DEDUCE the fulfilment mode from stock?
     *
     * Both directions are forbidden. "A batch exists therefore TWIZA fulfils"
     * quietly gives the platform work it may not have agreed to; "no batch
     * therefore the cooperative fulfils" quietly gives a cooperative work it
     * certainly has not. An empty shelf is an operational accident, not a
     * commercial arrangement (ADR-260).
     */
    private function modeInferredFromStock(): array
    {
        $offenders = [];

        if (InventoryFacts::mayInferModeFromStock()) {
            $offenders[] = 'the domain permits inferring the mode from stock';
        }

        $shapes = ['function infer' . 'FulfilmentMode', 'function infer' . 'FulfillmentMode',
            'function mode' . 'FromStock', 'function detect' . 'FulfilmentMode',
            'function resolve' . 'ModeFromStock'];

        foreach ($this->source->paths(['src', 'controllers', 'cli']) as $path) {
            if (basename($path) === self::SELF) {
                continue;
            }

            $code = $this->source->withoutComments($path);

            foreach ($shapes as $shape) {
                if (stripos($code, $shape) !== false) {
                    $offenders[] = basename($path) . ': ' . $shape;
                }
            }
        }

        return $this->result('inventory_mode_inferred_from_stock', self::SEVERITY_ERROR,
            count($offenders), implode('; ', array_slice($offenders, 0, self::SAMPLE_LIMIT)));
    }

    /**
     * Does anything answer "whose goods?" with "where are they?"
     *
     * The sales point is a TWIZA facility with no cooperative column, so a
     * function deriving an owner from a location could only be inventing one —
     * and it would invent TWIZA, for goods TWIZA is merely storing.
     */
    private function locationTreatedAsProvenance(): array
    {
        $offenders = [];

        if (InventoryFacts::areSameFact(InventoryFacts::FACT_SUPPLY_PROVENANCE,
            InventoryFacts::FACT_PHYSICAL_LOCATION)) {
            $offenders[] = 'provenance and location are declared the same fact';
        }

        $shapes = ['function owner' . 'FromLocation', 'function cooperative' . 'FromSalesPoint',
            'function cooperative' . 'FromLocation', 'function owner' . 'OfSalesPoint',
            'function sales' . 'PointCooperative'];

        foreach ($this->source->paths(['src', 'controllers', 'cli']) as $path) {
            if (basename($path) === self::SELF) {
                continue;
            }

            $code = $this->source->withoutComments($path);

            foreach ($shapes as $shape) {
                if (stripos($code, $shape) !== false) {
                    $offenders[] = basename($path) . ': ' . $shape;
                }
            }
        }

        return $this->result('inventory_location_treated_as_provenance', self::SEVERITY_ERROR,
            count($offenders), implode('; ', array_slice($offenders, 0, self::SAMPLE_LIMIT)));
    }

    /**
     * Has restocking a shelf been merged with serving a customer?
     *
     * They share a verb and nothing else: one is triggered by a buyer and ends
     * with goods leaving, the other is triggered by a threshold and ends with
     * goods arriving. A single function answering both would eventually need
     * one policy to govern two decisions.
     */
    private function allocationProblemsMerged(): array
    {
        $offenders = [];

        if (!InventoryFacts::problemsAreSeparate()) {
            $offenders[] = 'the two allocation problems are declared identical';
        }

        $shapes = ['function allocate' . 'OrderToSupplier', 'function choose' . 'SupplierForOrder',
            'function allocate' . 'ReplenishmentToOrder', 'function assign' . 'OrderAndRestock'];

        foreach ($this->source->paths(['src', 'controllers', 'cli']) as $path) {
            if (basename($path) === self::SELF) {
                continue;
            }

            $code = $this->source->withoutComments($path);

            foreach ($shapes as $shape) {
                if (stripos($code, $shape) !== false) {
                    $offenders[] = basename($path) . ': ' . $shape;
                }
            }
        }

        return $this->result('inventory_allocation_problems_merged', self::SEVERITY_ERROR,
            count($offenders), implode('; ', array_slice($offenders, 0, self::SAMPLE_LIMIT)));
    }

    /* ═════════════════════ schema: read the database ═══════════════════ */

    /**
     * A SECOND place where a quantity lives.
     *
     * Every quantity in this module is derived from the append-only ledger.
     * A stored per-cooperative, per-sales-point or per-channel figure would be
     * a cache that nobody refreshes on the one day it matters, and the
     * discrepancy would have no arbiter: two numbers, both written by us.
     */
    private function secondQuantitySystem(): array
    {
        $suspects = ['cooperative_quantity', 'owner_quantity', 'online_quantity',
            'sales_point_quantity', 'channel_quantity', 'location_quantity'];

        $rows = (array) $this->db->executeS(
            'SELECT CONCAT(`TABLE_NAME`, \'.\', `COLUMN_NAME`) AS id
               FROM information_schema.`COLUMNS`
              WHERE `TABLE_SCHEMA` = DATABASE()
                AND `TABLE_NAME` LIKE \'' . pSQL(_DB_PREFIX_) . 'ts\\_%\'
                AND `COLUMN_NAME` IN (\'' . implode('\', \'', array_map('pSQL', $suspects)) . '\')');

        return $this->result('inventory_second_quantity_system', self::SEVERITY_ERROR,
            count($rows), $this->sampleNames($rows));
    }

    /**
     * Has the batch acquired a location?
     *
     * It must not. Location on the batch would mean one batch can only be in
     * one place, and the day stock is split between two sales points the
     * system would need a second batch — which is a second quantity wearing a
     * different hat (ADR-259).
     */
    private function batchCarriesLocation(): array
    {
        $rows = (array) $this->db->executeS(
            'SELECT `COLUMN_NAME` AS id
               FROM information_schema.`COLUMNS`
              WHERE `TABLE_SCHEMA` = DATABASE()
                AND `TABLE_NAME` = \'' . pSQL(_DB_PREFIX_ . 'ts_stock_batch') . '\'
                AND `COLUMN_NAME` IN (\'id_ts_storage_location\', \'id_ts_sales_point\')');

        return $this->result('inventory_batch_carries_location', self::SEVERITY_ERROR,
            count($rows), $this->sampleNames($rows));
    }

    /**
     * A batch whose supplier is unknown.
     *
     * The column is NOT NULL, so a zero is the only way to lose provenance —
     * and losing it makes the goods unattributable to anyone but the warehouse
     * they sit in, which is exactly the conclusion this phase exists to
     * prevent.
     */
    private function provenanceLost(): array
    {
        $rows = (array) $this->db->executeS(
            'SELECT `id_ts_stock_batch` AS id
               FROM `' . _DB_PREFIX_ . 'ts_stock_batch`
              WHERE `id_ts_cooperative_snapshot` = 0');

        return $this->result('inventory_provenance_lost', self::SEVERITY_ERROR,
            count($rows), $this->sampleIds($rows));
    }

    /* ═══════════════════════════ plumbing ══════════════════════════════ */

    /** @param array<int,array<string,mixed>> $rows */
    private function sampleIds(array $rows): string
    {
        $ids = [];

        foreach (array_slice($rows, 0, self::SAMPLE_LIMIT) as $row) {
            $ids[] = '#' . (int) $row['id'];
        }

        return implode(', ', $ids);
    }

    /** @param array<int,array<string,mixed>> $rows */
    private function sampleNames(array $rows): string
    {
        $names = [];

        foreach (array_slice($rows, 0, self::SAMPLE_LIMIT) as $row) {
            $names[] = (string) $row['id'];
        }

        return implode(', ', $names);
    }

    /** @return array{key:string,severity:string,count:int,sample:string,target:string} */
    private function result(string $key, string $severity, int $count, string $sample): array
    {
        return ['key' => $key, 'severity' => $severity, 'count' => $count,
            'sample' => $sample, 'target' => self::TARGET];
    }

    private function tableExists(string $table): bool
    {
        return (bool) $this->db->getValue(
            'SELECT COUNT(*) FROM information_schema.`TABLES`
              WHERE `TABLE_SCHEMA` = DATABASE()
                AND `TABLE_NAME` = \'' . pSQL(_DB_PREFIX_ . $table) . '\'');
    }
}
