<?php
/**
 * TWIZA Solidarity — integrity of fulfilment → cooperative attribution.
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  STRICTLY READ-ONLY. NOTHING HERE REPAIRS ANYTHING.                    │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * The evidence this phase relies on is already immutable, so most of these
 * guard the READING of it rather than the data: the failures that matter are
 * a mutable offer creeping into a historical answer, a mismatch being silently
 * repaired, or the vocabulary of judgement arriving in a layer that exists to
 * measure.
 *
 * `attribution_reads_mutable_offer` is the one worth reading twice. The batch
 * carries the cooperative captured at receipt; the OFFER carries whoever owns
 * it today. A single join to the offer would make today's catalogue able to
 * restate who fulfilled an order last spring — and the restatement would look
 * exactly like a correction.
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Solidarity\Infrastructure\Persistence;

use Twiza\Solidarity\Domain\Fulfillment\FulfilmentAttribution;
use Twiza\Solidarity\Domain\Fulfillment\FulfilmentExecution;
use Twiza\Solidarity\Infrastructure\Source\ModuleSourceIndex;

final class FulfilmentAttributionIntegrityRepository
{
    private const SEVERITY_ERROR = 'error';
    private const SAMPLE_LIMIT = 5;
    private const TARGET = 'AdminTsFulfillments';

    /** ADR-165: a scanner that names its own needles reports itself. */
    private const SELF = 'FulfilmentAttributionIntegrityRepository.php';

    /** The files this phase owns. */
    private const ATTRIBUTION_LAYER = [
        'FulfilmentAttribution.php',
        'FulfilmentAttributionRepository.php',
    ];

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
            $this->readsMutableOffer(),
            $this->mismatchAutoRepaired(),
            $this->scoringConceptPresent(),
            $this->attributionWritesEvidence(),
            $this->executorInventedWithoutEvidence(),
            $this->recorderTreatedAsExecutor(),
        ];

        if (!$this->tableExists('ts_fulfillment_allocation')
            || !$this->tableExists('ts_stock_batch')) {
            return $checks;
        }

        return array_merge($checks, [
            $this->allocationWithoutCooperative(),
            $this->attributedBeyondFulfilled(),
            $this->fulfilledItemWithoutAllocation(),
        ]);
    }

    /* ═══════════ structural: meaningful with zero fulfilments ═══════════ */

    /**
     * Does the attribution layer reach the OFFER for a historical answer?
     *
     * The batch snapshot is immutable; the offer is not. Reading the offer
     * here would reintroduce exactly the mutable reconstruction this phase
     * exists to avoid.
     */
    private function readsMutableOffer(): array
    {
        $offenders = [];
        $offerTable = 'ts_cooperative_product' . '_offer';

        foreach ($this->source->paths(['src']) as $path) {
            $base = basename($path);

            if ($base === self::SELF || !in_array($base, self::ATTRIBUTION_LAYER, true)) {
                continue;
            }

            $code = $this->source->withoutComments($path);

            /* The TABLE, not a column whose NAME contains it — the
               P17-D2 lesson: `id_ts_cooperative_product_offer` is a
               legitimate foreign key and contains the table's name. */
            if (preg_match('/(?<!id_)' . preg_quote($offerTable, '/') . '`/', $code)) {
                $offenders[] = $base . ': joins the mutable offer table';
            }
        }

        return $this->result('attribution_reads_mutable_offer', self::SEVERITY_ERROR,
            count($offenders), implode('; ', $offenders));
    }

    /**
     * Does anything CORRECT an assignment to agree with a fulfilment?
     *
     * A disagreement between who was chosen and whose stock went out is the
     * only signal that the two ever differed. Repairing it destroys the
     * measurement and calls the destruction a fix.
     */
    private function mismatchAutoRepaired(): array
    {
        $offenders = [];
        $shapes = ['function repairAssignment', 'function reconcileSeller',
            'function correctAssignment', 'function syncAssignmentTo'];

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

        return $this->result('attribution_mismatch_auto_repaired', self::SEVERITY_ERROR,
            count($offenders), implode('; ', $offenders));
    }

    /**
     * The vocabulary of judgement, inside a layer that measures.
     */
    private function scoringConceptPresent(): array
    {
        $offenders = [];
        $shapes = ['seller' . 'Reliability', 'seller' . 'PerformanceScore',
            'cooperative' . 'Score', 'failure' . 'Rate', 'preferred' . 'Seller',
            'recommended' . 'Seller', 'function rank', 'penalty', 'bonus'];

        foreach ($this->source->paths(['src']) as $path) {
            $base = basename($path);

            if ($base === self::SELF || !in_array($base, self::ATTRIBUTION_LAYER, true)) {
                continue;
            }

            $code = $this->source->withoutComments($path);

            foreach ($shapes as $shape) {
                if (stripos($code, $shape) !== false) {
                    $offenders[] = $base . ': ' . $shape;
                }
            }
        }

        return $this->result('attribution_scoring_concept_present', self::SEVERITY_ERROR,
            count($offenders), implode('; ', $offenders));
    }

    /**
     * Does the attribution layer WRITE anything?
     *
     * It is a read model over evidence other phases wrote. A write here would
     * let a report create the fact it reports.
     */
    private function attributionWritesEvidence(): array
    {
        $offenders = [];
        $writes = ['INSERT' . ' INTO', 'UPDATE' . ' `', '->insert(', '->update(',
            'DELE' . 'TE FROM'];

        foreach ($this->source->paths(['src']) as $path) {
            $base = basename($path);

            if ($base === self::SELF || !in_array($base, self::ATTRIBUTION_LAYER, true)) {
                continue;
            }

            $code = $this->source->withoutComments($path);

            foreach ($writes as $shape) {
                if (stripos($code, $shape) !== false) {
                    $offenders[] = $base . ': ' . trim($shape);
                }
            }
        }

        return $this->result('attribution_layer_writes_evidence', self::SEVERITY_ERROR,
            count($offenders), implode('; ', $offenders));
    }

    /**
     * An executing COOPERATIVE named where nothing can evidence one.
     *
     * No sales point belongs to a cooperative and `consume()` accepts only an
     * employee actor, so a cooperative executor cannot currently be observed.
     * A column or constant claiming otherwise would invent the very fact this
     * phase went looking for and did not find.
     */
    private function executorInventedWithoutEvidence(): array
    {
        $offenders = [];

        if (FulfilmentExecution::cooperativeExecutionIsEvidenced()) {
            $offenders[] = 'cooperative execution is claimed producible';
        }

        /* A persisted executing-cooperative column would be that invention
           given a place to live. */
        $shapes = ['executing_cooperative_id', 'id_ts_executing_cooperative'];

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

        return $this->result('attribution_executor_without_evidence', self::SEVERITY_ERROR,
            count($offenders), implode('; ', array_slice($offenders, 0, self::SAMPLE_LIMIT)));
    }

    /**
     * Does anything treat the RECORDER as the executing party?
     *
     * An employee pressing complete proves TWIZA recorded it, not who carried
     * the box. The two are modelled apart so that the day a cooperative gains
     * a fulfilment action, the evidence does not silently keep naming the
     * platform.
     */
    private function recorderTreatedAsExecutor(): array
    {
        $offenders = [];

        if (FulfilmentExecution::recorderProvesExecutor(FulfilmentExecution::RECORDER_EMPLOYEE)) {
            $offenders[] = 'a recorder is treated as proof of the executor';
        }

        return $this->result('attribution_recorder_treated_as_executor', self::SEVERITY_ERROR,
            count($offenders), implode('; ', $offenders));
    }
    /* ═══════════════════════ data: read the evidence ═══════════════════ */

    /**
     * A consumption that resolves to no cooperative.
     *
     * Both columns are NOT NULL, so this should be impossible — and that is
     * why it is checked: a schema change that made it possible would silently
     * halve the attributable history.
     */
    private function allocationWithoutCooperative(): array
    {
        $rows = (array) $this->db->executeS(
            'SELECT fa.`id_ts_fulfillment_allocation` AS id
               FROM `' . _DB_PREFIX_ . 'ts_fulfillment_allocation` fa
               LEFT JOIN `' . _DB_PREFIX_ . 'ts_stock_batch` b
                      ON b.`id_ts_stock_batch` = fa.`id_ts_stock_batch`
              WHERE b.`id_ts_stock_batch` IS NULL
                 OR b.`id_ts_cooperative_snapshot` = 0');

        return $this->result('attribution_allocation_without_cooperative',
            self::SEVERITY_ERROR, count($rows), $this->sampleIds($rows));
    }

    /**
     * Parts that exceed their whole.
     *
     * A line's units may come from several batches, but the attributed
     * quantities may never add up to more than the item consumed.
     */
    private function attributedBeyondFulfilled(): array
    {
        $rows = (array) $this->db->executeS(
            'SELECT fi.`id_ts_fulfillment_item` AS id
               FROM `' . _DB_PREFIX_ . 'ts_fulfillment_item` fi
               INNER JOIN `' . _DB_PREFIX_ . 'ts_fulfillment_allocation` fa
                       ON fa.`id_ts_fulfillment_item` = fi.`id_ts_fulfillment_item`
              GROUP BY fi.`id_ts_fulfillment_item`, fi.`consumed_quantity`
             HAVING SUM(fa.`consumed_quantity`) > fi.`consumed_quantity`');

        return $this->result('attribution_quantity_exceeds_fulfilled',
            self::SEVERITY_ERROR, count($rows), $this->sampleIds($rows));
    }

    /**
     * Execution nobody can attribute.
     *
     * A completed item with no allocation would be a fulfilment whose
     * cooperative is unknowable — the made-to-order gap, if it ever
     * materialises. Only COMPLETED items count: a planned-but-unfinished item
     * legitimately has nothing consumed yet.
     */
    private function fulfilledItemWithoutAllocation(): array
    {
        $rows = (array) $this->db->executeS(
            'SELECT fi.`id_ts_fulfillment_item` AS id
               FROM `' . _DB_PREFIX_ . 'ts_fulfillment_item` fi
               LEFT JOIN `' . _DB_PREFIX_ . 'ts_fulfillment_allocation` fa
                      ON fa.`id_ts_fulfillment_item` = fi.`id_ts_fulfillment_item`
              WHERE fa.`id_ts_fulfillment_allocation` IS NULL
                AND fi.`consumed_quantity` > 0');

        return $this->result('attribution_fulfilled_item_without_evidence',
            self::SEVERITY_ERROR, count($rows), $this->sampleIds($rows));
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

    /** The evidence kinds this installation can actually produce. @return string[] */
    public static function producibleEvidenceKinds(): array
    {
        return array_values(array_filter(FulfilmentAttribution::evidenceKinds(),
            static function (string $kind): bool {
                return FulfilmentAttribution::isProducible($kind);
            }));
    }
}
