<?php
/**
 * TWIZA Solidarity — integrity of the declared fulfilment execution mode.
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  STRICTLY READ-ONLY. NOTHING HERE DECLARES A MODE FOR ANYBODY.         │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * An UNDECLARED mode is not a fault. Every offer on this installation is
 * undeclared, deliberately, and a check that warned about it would be red from
 * the day it shipped until somebody switched the screen off (§27).
 *
 * `mode_snapshot_read_from_offer` is the one worth reading twice. An assignment
 * carries its own snapshot precisely so a later offer edit cannot restate what
 * a past assignment meant — and a single join to the offer would undo that
 * while looking like a tidy simplification.
 *
 * `mode_inferred_from_stock` is the second. "A batch exists therefore TWIZA
 * fulfils" is the inference this whole phase exists to refuse (ADR-260),
 * and `made_to_order → direct_cooperative` is its plausible cousin.
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Solidarity\Infrastructure\Persistence;

use Twiza\Solidarity\Domain\Cart\FulfillmentMode;
use Twiza\Solidarity\Domain\Fulfillment\FulfilmentExecutionMode;
use Twiza\Solidarity\Domain\Offer\OfferTermsFingerprint;
use Twiza\Solidarity\Domain\Offer\SupplyMode;
use Twiza\Solidarity\Infrastructure\Source\ModuleSourceIndex;

final class FulfilmentModeIntegrityRepository
{
    private const SEVERITY_ERROR = 'error';
    private const SAMPLE_LIMIT = 5;
    /* The screen this check sends the operator to. It named a class that
       has no tab, so the row rendered a link that led nowhere. */
    private const TARGET = 'AdminTsCooperativeOffers';

    /** ADR-165: a scanner that names its own needles reports itself. */
    private const SELF = 'FulfilmentModeIntegrityRepository.php';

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
            $this->inferredFromStock(),
            $this->mergedWithAnotherMode(),
            $this->snapshotReadFromOffer(),
            $this->vocabularyWidened(),
        ];

        if (!$this->columnExists('ts_cooperative_product_offer', 'fulfilment_execution_mode')) {
            return $checks;
        }

        return array_merge($checks, [
            $this->offerModeInvalid(),
            $this->assignmentSnapshotInvalid(),
            $this->assignmentSnapshotMissing(),
        ]);
    }

    /* ═══════════ structural: meaningful with nothing declared ═══════════ */

    /**
     * Does anything DEDUCE the mode from inventory — or from supply terms?
     *
     * Both directions of the stock inference are forbidden. The supply-mode
     * one gets its own needles because it is the plausible mistake:
     * `made_to_order` and `direct_cooperative` share a shape, and one `if`
     * would enrol every made-to-order cooperative in doing its own deliveries.
     */
    private function inferredFromStock(): array
    {
        $offenders = [];

        if (FulfilmentExecutionMode::mayInferFromStock()) {
            $offenders[] = 'the domain permits inferring the mode from stock';
        }

        foreach (SupplyMode::all() as $supplyMode) {
            if (FulfilmentExecutionMode::mayInferFromSupplyMode($supplyMode)) {
                $offenders[] = 'the domain derives a mode from supply mode ' . $supplyMode;
            }
        }

        $shapes = ['function infer' . 'ExecutionMode', 'function mode' . 'FromBatch',
            'function mode' . 'FromStock', 'function execution' . 'ModeFromSupply',
            'function derive' . 'ExecutionMode'];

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

        return $this->result('mode_inferred_from_stock', self::SEVERITY_ERROR,
            count($offenders), implode('; ', array_slice($offenders, 0, self::SAMPLE_LIMIT)));
    }

    /**
     * Has the execution mode been collapsed into one of the other three?
     *
     * Four vocabularies answer four questions. Sharing a value between any two
     * would make a screen that reads "twiza_stock" ambiguous forever.
     */
    private function mergedWithAnotherMode(): array
    {
        $offenders = [];

        if (FulfilmentExecutionMode::isSameQuestionAsSupplyMode()) {
            $offenders[] = 'execution mode is declared the same question as supply mode';
        }

        if (FulfilmentExecutionMode::isSameQuestionAsSalesChannel()) {
            $offenders[] = 'execution mode is declared the same question as the sales channel';
        }

        if (FulfilmentExecutionMode::isSameQuestionAsDeliveryMethod()) {
            $offenders[] = 'execution mode is declared the same question as the delivery method';
        }

        foreach ([SupplyMode::all(), FulfillmentMode::all()] as $other) {
            foreach (array_intersect(FulfilmentExecutionMode::all(), $other) as $shared) {
                $offenders[] = 'the value "' . $shared . '" belongs to two vocabularies';
            }
        }

        /* And declaring a mode must never become proof it happened (§17). */
        if (FulfilmentExecutionMode::provesExecution()) {
            $offenders[] = 'a declared mode is treated as evidence of execution';
        }

        return $this->result('mode_merged_with_another_concept', self::SEVERITY_ERROR,
            count($offenders), implode('; ', array_slice($offenders, 0, self::SAMPLE_LIMIT)));
    }

    /**
     * Does the assignment layer read the OFFER's mode instead of its snapshot?
     *
     * The snapshot exists so a later offer edit cannot restate what a past
     * assignment meant. A join to the offer here would undo that silently, and
     * the restatement would look exactly like a correction.
     */
    private function snapshotReadFromOffer(): array
    {
        $offenders = [];

        if (FulfilmentExecutionMode::offerChangeRewritesHistory()) {
            $offenders[] = 'an offer change is permitted to rewrite assignment history';
        }

        /* A divergence between snapshot and current offer is the record
           working. Calling it a fault would report every legitimate commercial
           change as an error. */
        if (FulfilmentExecutionMode::snapshotDivergenceIsFault()) {
            $offenders[] = 'a snapshot differing from the current offer is treated as a fault';
        }

        $shapes = ['function assignment' . 'ModeFromOffer', 'function refresh' . 'ModeSnapshot',
            'function sync' . 'ModeSnapshot', 'function backfill' . 'ModeSnapshot'];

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

        /* An UPDATE of the snapshot column anywhere is the same defect with a
           different spelling: the value is written once, at acceptance. */
        foreach ($this->source->paths(['src', 'controllers', 'cli']) as $path) {
            if (basename($path) === self::SELF) {
                continue;
            }

            $code = $this->source->withoutComments($path);

            if (preg_match('/UPD' . 'ATE[^;]{0,400}fulfilment_execution_mode_snapshot/is', $code)) {
                $offenders[] = basename($path) . ': updates the assignment snapshot';
            }
        }

        return $this->result('mode_snapshot_read_from_offer', self::SEVERITY_ERROR,
            count($offenders), implode('; ', array_slice($offenders, 0, self::SAMPLE_LIMIT)));
    }

    /**
     * Has the vocabulary grown values nobody governs?
     *
     * A hybrid marketplace is different offers using different modes — it does
     * not need a HYBRID value, and adding one would make every consumer guess
     * what half-and-half means (§9).
     */
    private function vocabularyWidened(): array
    {
        $offenders = [];
        $governed = [FulfilmentExecutionMode::TWIZA_STOCK, FulfilmentExecutionMode::DIRECT_COOPERATIVE];

        foreach (FulfilmentExecutionMode::all() as $value) {
            if (!in_array($value, $governed, true)) {
                $offenders[] = 'ungoverned mode value "' . $value . '"';
            }
        }

        if (FulfilmentExecutionMode::hasDefault()) {
            $offenders[] = 'a default mode has appeared, so the schema now chooses the business model';
        }

        /* The field must stay inside the revision fingerprint, or two
           concurrent revisions could each change it unnoticed. */
        if (!in_array('fulfilment_execution_mode', OfferTermsFingerprint::fields(), true)) {
            $offenders[] = 'the mode has left the offer-terms fingerprint';
        }

        return $this->result('mode_vocabulary_widened', self::SEVERITY_ERROR,
            count($offenders), implode('; ', array_slice($offenders, 0, self::SAMPLE_LIMIT)));
    }

    /* ═════════════════════ data: read the declarations ═════════════════ */

    /** An offer carrying something outside the governed vocabulary. */
    private function offerModeInvalid(): array
    {
        $rows = (array) $this->db->executeS(
            'SELECT `code` AS id FROM `' . _DB_PREFIX_ . 'ts_cooperative_product_offer`
              WHERE `fulfilment_execution_mode` IS NOT NULL
                AND `fulfilment_execution_mode` NOT IN (' . $this->quotedModes() . ')');

        return $this->result('mode_offer_value_invalid', self::SEVERITY_ERROR,
            count($rows), $this->sampleCodes($rows));
    }

    /** And an assignment whose frozen value is not one either. */
    private function assignmentSnapshotInvalid(): array
    {
        if (!$this->columnExists('ts_order_line_assignment', 'fulfilment_execution_mode_snapshot')) {
            return $this->result('mode_snapshot_value_invalid', self::SEVERITY_ERROR, 0, '');
        }

        $rows = (array) $this->db->executeS(
            'SELECT `id_ts_order_line_assignment` AS id
               FROM `' . _DB_PREFIX_ . 'ts_order_line_assignment`
              WHERE `fulfilment_execution_mode_snapshot` IS NOT NULL
                AND `fulfilment_execution_mode_snapshot` NOT IN (' . $this->quotedModes() . ')');

        return $this->result('mode_snapshot_value_invalid', self::SEVERITY_ERROR,
            count($rows), $this->sampleIds($rows));
    }

    /**
     * An assignment made against an offer that HAD declared a mode, but which
     * recorded none.
     *
     * Scoped to that pair deliberately: an assignment against an undeclared
     * offer legitimately has no snapshot, and reporting those would be the
     * legacy noise §27 forbids. This reports the one case that means the
     * capture path stopped working.
     */
    private function assignmentSnapshotMissing(): array
    {
        if (!$this->columnExists('ts_order_line_assignment', 'fulfilment_execution_mode_snapshot')) {
            return $this->result('mode_snapshot_missing', self::SEVERITY_ERROR, 0, '');
        }

        $rows = (array) $this->db->executeS(
            'SELECT a.`id_ts_order_line_assignment` AS id
               FROM `' . _DB_PREFIX_ . 'ts_order_line_assignment` a
               INNER JOIN `' . _DB_PREFIX_ . 'ts_cooperative_product_offer` o
                       ON o.`id_ts_cooperative_product_offer` = a.`id_ts_cooperative_product_offer`
              WHERE a.`fulfilment_execution_mode_snapshot` IS NULL
                AND o.`fulfilment_execution_mode` IS NOT NULL');

        return $this->result('mode_snapshot_missing', self::SEVERITY_ERROR,
            count($rows), $this->sampleIds($rows));
    }

    /* ═══════════════════════════ plumbing ══════════════════════════════ */

    private function quotedModes(): string
    {
        $quoted = [];

        foreach (FulfilmentExecutionMode::all() as $mode) {
            $quoted[] = '\'' . pSQL($mode) . '\'';
        }

        return implode(', ', $quoted);
    }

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
    private function sampleCodes(array $rows): string
    {
        $codes = [];

        foreach (array_slice($rows, 0, self::SAMPLE_LIMIT) as $row) {
            $codes[] = (string) $row['id'];
        }

        return implode(', ', $codes);
    }

    /** @return array{key:string,severity:string,count:int,sample:string,target:string} */
    private function result(string $key, string $severity, int $count, string $sample): array
    {
        return ['key' => $key, 'severity' => $severity, 'count' => $count,
            'sample' => $sample, 'target' => self::TARGET];
    }

    private function columnExists(string $table, string $column): bool
    {
        return (bool) $this->db->getValue(
            'SELECT COUNT(*) FROM information_schema.`COLUMNS`
              WHERE `TABLE_SCHEMA` = DATABASE()
                AND `TABLE_NAME` = \'' . pSQL(_DB_PREFIX_ . $table) . '\'
                AND `COLUMN_NAME` = \'' . pSQL($column) . '\'');
    }
}
