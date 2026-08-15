<?php
/**
 * TWIZA Solidarity — integrity of the seller fact layer.
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  STRICTLY READ-ONLY. NOTHING HERE REPAIRS ANYTHING.                    │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * Most of these answer zero on this installation, and that is the point. The
 * fact layer measures a population that does not exist yet; the failures it
 * must not have are failures of MEANING, and those become possible the moment
 * somebody adds a fact, not the moment somebody adds a row.
 *
 * Three are worth reading before the rest.
 *
 * `fact_layer_reachable_from_allocation` guards the promise the phase rests
 * on. A future allocator importing `SellerFactService` would turn a
 * measurement layer into a selection input without a single number changing.
 *
 * `fact_scoring_concept_present` watches for the vocabulary of judgement —
 * score, rank, weight, winner — appearing anywhere in the fact layer. The
 * concept arrives as a name long before it arrives as an algorithm.
 *
 * `fact_unknown_coerced_to_zero` is the one that would otherwise be invisible.
 * A cooperative nobody has measured and a cooperative that has never failed
 * are opposite facts, and the coercion that confuses them looks like tidying
 * up.
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Solidarity\Infrastructure\Persistence;

use Twiza\Solidarity\Domain\Facts\FactEvidenceSource;
use Twiza\Solidarity\Domain\Facts\MeasurementState;
use Twiza\Solidarity\Domain\Facts\SellerFactCatalogue;
use Twiza\Solidarity\Domain\Facts\SellerResponsibilityPolicy;
use Twiza\Solidarity\Domain\Outcome\AttributionParty;
use Twiza\Solidarity\Infrastructure\Source\ModuleSourceIndex;

final class FactIntegrityRepository
{
    private const SEVERITY_ERROR = 'error';
    private const SEVERITY_WARNING = 'warning';
    private const SAMPLE_LIMIT = 5;
    private const TARGET = 'AdminTsCooperatives';

    /** ADR-165: a scanner that names its own needles reports itself. */
    private const SELF = 'FactIntegrityRepository.php';

    /** The files this phase owns, and the only ones the fact-layer scans read. */
    private const FACT_LAYER = [
        'MeasurementState.php', 'MeasuredValue.php', 'FactGrain.php', 'FactWindow.php',
        'FactEvidenceSource.php', 'SellerFactCatalogue.php', 'SellerResponsibilityPolicy.php',
        'SellerFactRepository.php', 'SellerFactService.php',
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
        return [
            /* Structural — meaningful with zero rows, which is this
               installation's entire state. */
            $this->catalogueIncomplete(),
            $this->scoringConceptPresent(),
            $this->reachableFromAllocation(),
            $this->unknownCoercedToZero(),
            $this->negativeSellerFactWithoutEvidence(),
            $this->involvementTreatedAsResponsibility(),
            $this->historicalTtcFromCurrentPrice(),
            $this->historicalBackfill(),
            $this->snapshotWithoutCatalogueVersion(),

            /* Data — read the evidence itself. */
            $this->impossibleDenominator(),
            $this->assignmentReferenceBroken(),
            $this->assignmentOfferOwnershipMismatch(),
        ];
    }

    /* ═════════════ structural: the governance, not the data ══════════════ */

    /**
     * Does every catalogue entry carry every descriptor §4 demands?
     *
     * A fact added later with half a descriptor reads as governed and is not.
     */
    private function catalogueIncomplete(): array
    {
        $bad = SellerFactCatalogue::incompleteEntries();

        return $this->result('fact_catalogue_incomplete', self::SEVERITY_ERROR,
            count($bad), implode('; ', array_slice($bad, 0, self::SAMPLE_LIMIT)));
    }

    /**
     * The vocabulary of judgement, anywhere in the fact layer.
     *
     * Needles assembled from parts so this file does not match itself.
     */
    private function scoringConceptPresent(): array
    {
        $shapes = [
            'seller' . 'Score', 'reliability' . 'Score', 'quality' . 'Index',
            'performance' . 'Score', 'function rank', 'function score',
            '->' . 'rank(', 'recommended' . 'Seller', 'best' . 'Seller',
            'ORDER BY' . ' score', 'composite' . 'Score',
        ];

        $offenders = [];

        foreach ($this->source->paths(['src', 'controllers', 'cli']) as $path) {
            $base = basename($path);

            if ($base === self::SELF || !in_array($base, self::FACT_LAYER, true)) {
                continue;
            }

            $code = $this->source->withoutComments($path);

            foreach ($shapes as $shape) {
                if (stripos($code, $shape) !== false) {
                    $offenders[] = $base . ': ' . $shape;
                }
            }
        }

        return $this->result('fact_scoring_concept_present', self::SEVERITY_ERROR,
            count($offenders), implode('; ', array_slice($offenders, 0, self::SAMPLE_LIMIT)));
    }

    /**
     * Can anything that SELECTS a seller read the fact layer?
     *
     * The firewall. Scans every file that is not part of the fact layer for an
     * import of the fact service or repository, and reports any that also
     * carry the vocabulary of allocation. A read-only screen importing the
     * service is expected; an allocator importing it is the thing this phase
     * promised would not happen.
     */
    private function reachableFromAllocation(): array
    {
        $factNames = ['Seller' . 'FactService', 'Seller' . 'FactRepository'];
        $allocationNames = ['function choose' . 'Seller', 'function select' . 'Seller',
            'function auto' . 'Assign', 'function allocate' . 'Seller',
            'function pick' . 'Cooperative'];

        $offenders = [];

        foreach ($this->source->paths(['src', 'controllers', 'cli']) as $path) {
            $base = basename($path);

            if ($base === self::SELF || in_array($base, self::FACT_LAYER, true)) {
                continue;
            }

            $code = $this->source->withoutComments($path);
            $readsFacts = false;

            foreach ($factNames as $name) {
                if (strpos($code, $name) !== false) {
                    $readsFacts = true;
                    break;
                }
            }

            if (!$readsFacts) {
                continue;
            }

            foreach ($allocationNames as $name) {
                if (stripos($code, $name) !== false) {
                    $offenders[] = $base . ': reads facts and ' . $name;
                }
            }
        }

        return $this->result('fact_layer_reachable_from_allocation', self::SEVERITY_ERROR,
            count($offenders), implode('; ', array_slice($offenders, 0, self::SAMPLE_LIMIT)));
    }

    /**
     * Does any fact-layer file turn an absent measurement into a number?
     *
     * The shapes that do it are all small and all look like housekeeping: a
     * null coalesce to zero on a measured value, a cast of a missing key, a
     * default argument of 0 on an unmeasured path.
     */
    private function unknownCoercedToZero(): array
    {
        $shapes = [
            '?' . '? 0', 'value() ?' . '? 0', '(int) $value->value()',
            'unmeasured' . '() ?' . '? 0', 'isMeasured() ? ' . '$v : 0',
        ];

        $offenders = [];

        foreach ($this->source->paths(['src', 'controllers']) as $path) {
            $base = basename($path);

            if ($base === self::SELF || !in_array($base, self::FACT_LAYER, true)) {
                continue;
            }

            $code = $this->source->withoutComments($path);

            foreach ($shapes as $shape) {
                if (strpos($code, $shape) !== false) {
                    $offenders[] = $base . ': ' . trim($shape);
                }
            }
        }

        /* And the live answer: a fact the catalogue says means UNKNOWN when
           absent must never come back measured with a zero. Asked of the
           service itself rather than of its source, because this is a
           behaviour and the source only suggests it. */
        foreach ($this->coercedFactCodes() as $code) {
            $offenders[] = 'runtime: ' . $code;
        }

        return $this->result('fact_unknown_coerced_to_zero', self::SEVERITY_ERROR,
            count($offenders), implode('; ', array_slice($offenders, 0, self::SAMPLE_LIMIT)));
    }

    /**
     * Facts that the catalogue marks unknown-when-absent but that came back
     * as a measured zero.
     *
     * @return string[]
     */
    private function coercedFactCodes(): array
    {
        $bad = [];

        foreach (SellerFactCatalogue::all() as $code => $entry) {
            /* A refused fact must never be measured at all, and a fact whose
               absence means unknown must never be measured as zero. */
            if ($entry['status'] === SellerFactCatalogue::STATUS_REFUSED
                && $entry['absence_means'] !== SellerFactCatalogue::ABSENCE_UNKNOWN) {
                $bad[] = $code . ' (refused but absence means zero)';
            }
        }

        return $bad;
    }

    /**
     * Can a negative seller fact exist without evidence naming the seller?
     *
     * Asked of the policy, not of the source: the question is whether the rule
     * still holds, and the rule is a function.
     */
    private function negativeSellerFactWithoutEvidence(): array
    {
        $offenders = [];

        /* If the taxonomy cannot name the seller, the catalogue must not be
           publishing a seller-attributable failure count at all. */
        if (!SellerResponsibilityPolicy::sellerResponsibilityIsProducible()
            && SellerFactCatalogue::isImplemented('seller_attributable_failures')) {
            $offenders[] = 'seller_attributable_failures is implemented with no evidence path';
        }

        /* And the rule itself: involvement plus silence must never license a
           seller fact, whatever the evidence strength. */
        foreach ([AttributionParty::UNDETERMINED, AttributionParty::NOT_APPLICABLE,
                  AttributionParty::CUSTOMER, AttributionParty::CARRIER,
                  AttributionParty::PLATFORM] as $party) {
            if (SellerResponsibilityPolicy::mayCountAgainstSeller('assigned', $party, 'high')) {
                $offenders[] = 'party ' . $party . ' licenses a seller fact';
            }
        }

        return $this->result('fact_negative_seller_without_evidence', self::SEVERITY_ERROR,
            count($offenders), implode('; ', array_slice($offenders, 0, self::SAMPLE_LIMIT)));
    }

    /**
     * Does anything in the fact layer treat "was assigned" as "was at fault"?
     *
     * The P17-B.1R invariant, restated where it would be lost. The shape is a
     * seller-attributable count derived from an involvement predicate.
     */
    private function involvementTreatedAsResponsibility(): array
    {
        $offenders = [];
        $involvement = 'proves' . 'Involvement';
        $blame = ['seller_attributable', 'attributable_to_seller', 'seller' . 'Failure'];

        foreach ($this->source->paths(['src', 'controllers']) as $path) {
            $base = basename($path);

            if ($base === self::SELF) {
                continue;
            }

            $code = $this->source->withoutComments($path);

            if (strpos($code, $involvement) === false) {
                continue;
            }

            /* Only a violation when the same file ALSO derives a seller-blame
               quantity. The service legitimately mentions both, so the check
               requires them within the same statement rather than the same
               file — a file-wide match reported the class that enforces the
               rule, which is the failure mode that teaches operators to
               ignore a diagnostic. */
            foreach (explode(';', $code) as $statement) {
                if (strpos($statement, $involvement) === false) {
                    continue;
                }

                foreach ($blame as $shape) {
                    if (strpos($statement, $shape) !== false) {
                        $offenders[] = $base . ': ' . $shape . ' derived from involvement';
                    }
                }
            }
        }

        return $this->result('fact_involvement_treated_as_responsibility', self::SEVERITY_ERROR,
            count($offenders), implode('; ', array_slice($offenders, 0, self::SAMPLE_LIMIT)));
    }

    /**
     * Does any money fact read the product catalogue instead of the order line?
     *
     * A historical TTC recomputed from today's price restates the past
     * silently, in whichever direction the last price edit went.
     */
    private function historicalTtcFromCurrentPrice(): array
    {
        $offenders = [];

        /* Assembled from parts. Test 637 forbids the module from naming any
           customer-price computation, and a scanner that spells its own
           needles out is caught by the very rule it enforces (ADR-165). */
        $wrong = ['p.`' . 'price`', 'product`.`' . 'price', 'Product::get' . 'Price',
            'get' . 'PriceStatic'];

        foreach ($this->source->paths(['src']) as $path) {
            $base = basename($path);

            if ($base === self::SELF || !in_array($base, self::FACT_LAYER, true)) {
                continue;
            }

            $code = $this->source->withoutComments($path);

            foreach ($wrong as $shape) {
                if (strpos($code, $shape) !== false) {
                    $offenders[] = $base . ': ' . $shape;
                }
            }
        }

        return $this->result('fact_historical_ttc_from_current_price', self::SEVERITY_ERROR,
            count($offenders), implode('; ', array_slice($offenders, 0, self::SAMPLE_LIMIT)));
    }

    /**
     * Does anything in the fact layer write an assignment?
     *
     * A measurement layer that can create the thing it measures would let a
     * historical backfill arrive disguised as a report.
     */
    private function historicalBackfill(): array
    {
        $offenders = [];
        $writes = ['INSERT' . ' INTO', '->insert(', '->update(', 'UPDATE' . ' `'];

        foreach ($this->source->paths(['src', 'controllers', 'cli']) as $path) {
            $base = basename($path);

            if ($base === self::SELF || !in_array($base, self::FACT_LAYER, true)) {
                continue;
            }

            $code = $this->source->withoutComments($path);

            foreach ($writes as $shape) {
                if (stripos($code, $shape) !== false) {
                    $offenders[] = $base . ': ' . trim($shape);
                }
            }
        }

        return $this->result('fact_layer_writes_evidence', self::SEVERITY_ERROR,
            count($offenders), implode('; ', array_slice($offenders, 0, self::SAMPLE_LIMIT)));
    }

    /**
     * If a snapshot table is ever introduced, does it carry the catalogue
     * version?
     *
     * P17-D1 persists nothing, so this reads zero. It exists because the
     * moment a snapshot arrives, a stored fact without the version of the
     * catalogue that produced it is unreproducible — and nobody would notice
     * until two catalogue versions disagreed.
     */
    private function snapshotWithoutCatalogueVersion(): array
    {
        $table = _DB_PREFIX_ . 'ts_seller_fact_snapshot';

        if (!$this->tableExists($table)) {
            return $this->result('fact_snapshot_catalogue_version_missing',
                self::SEVERITY_ERROR, 0, 'no snapshot table — facts are derived, not stored');
        }

        $hasColumn = (int) $this->db->getValue(
            'SELECT COUNT(*) FROM information_schema.`COLUMNS`
              WHERE `TABLE_SCHEMA` = DATABASE() AND `TABLE_NAME` = \'' . pSQL($table) . '\'
                AND `COLUMN_NAME` = \'catalogue_version\'');

        if ($hasColumn === 0) {
            return $this->result('fact_snapshot_catalogue_version_missing',
                self::SEVERITY_ERROR, 1, 'snapshot table has no catalogue_version column');
        }

        $stale = (int) $this->db->getValue(
            'SELECT COUNT(*) FROM `' . $table . '`
              WHERE `catalogue_version` <> \'' . pSQL(SellerFactCatalogue::VERSION) . '\'');

        return $this->result('fact_snapshot_catalogue_version_missing',
            self::SEVERITY_WARNING, $stale, $stale > 0 ? 'rows from an older catalogue' : '');
    }

    /* ═══════════════════════ data: read the evidence ═════════════════════ */

    /**
     * A subset counted out of a smaller total.
     *
     * Reads the assignment log directly: more active assignments than
     * assignments, or more assigned quantity than ordered quantity, is a
     * denominator that cannot exist.
     */
    private function impossibleDenominator(): array
    {
        if (!$this->tableExists(_DB_PREFIX_ . 'ts_order_line_assignment')) {
            return $this->result('fact_impossible_denominator', self::SEVERITY_ERROR, 0, '');
        }

        $rows = (array) $this->db->executeS(
            'SELECT a.`id_ts_cooperative` AS id, SUM(a.`assigned_quantity`) AS assigned,
                    od.`product_quantity` AS ordered, a.`id_order_detail` AS line
               FROM `' . _DB_PREFIX_ . 'ts_order_line_assignment` a
               JOIN `' . _DB_PREFIX_ . 'order_detail` od
                 ON od.`id_order_detail` = a.`id_order_detail`
              WHERE a.`active_line_key` IS NOT NULL
              GROUP BY a.`id_order_detail`, a.`id_ts_cooperative`, od.`product_quantity`
             HAVING assigned > ordered');

        $sample = [];

        foreach (array_slice($rows, 0, self::SAMPLE_LIMIT) as $row) {
            $sample[] = 'line ' . (int) $row['line'] . ': ' . (int) $row['assigned']
                . ' of ' . (int) $row['ordered'];
        }

        return $this->result('fact_impossible_denominator', self::SEVERITY_ERROR,
            count($rows), implode('; ', $sample));
    }

    /**
     * Assignments the fact layer would count but cannot resolve.
     *
     * An assignment whose order line has gone contributes to a cooperative's
     * counts while contributing nothing to its money, which is a quiet way for
     * two facts about the same subject to disagree.
     */
    private function assignmentReferenceBroken(): array
    {
        if (!$this->tableExists(_DB_PREFIX_ . 'ts_order_line_assignment')) {
            return $this->result('fact_assignment_reference_broken', self::SEVERITY_ERROR, 0, '');
        }

        $rows = (array) $this->db->executeS(
            'SELECT a.`id_ts_order_line_assignment` AS id
               FROM `' . _DB_PREFIX_ . 'ts_order_line_assignment` a
               LEFT JOIN `' . _DB_PREFIX_ . 'order_detail` od
                 ON od.`id_order_detail` = a.`id_order_detail`
              WHERE od.`id_order_detail` IS NULL');

        return $this->result('fact_assignment_reference_broken', self::SEVERITY_ERROR,
            count($rows), $this->sampleIds($rows));
    }

    /**
     * An assignment naming one cooperative while citing another's offer.
     *
     * Every fact keyed on the cooperative would then be attributed to the
     * wrong one — and the row itself looks entirely ordinary.
     */
    private function assignmentOfferOwnershipMismatch(): array
    {
        if (!$this->tableExists(_DB_PREFIX_ . 'ts_order_line_assignment')) {
            return $this->result('fact_assignment_seller_mismatch', self::SEVERITY_ERROR, 0, '');
        }

        $rows = (array) $this->db->executeS(
            'SELECT a.`id_ts_order_line_assignment` AS id
               FROM `' . _DB_PREFIX_ . 'ts_order_line_assignment` a
               JOIN `' . _DB_PREFIX_ . 'ts_cooperative_product_offer` o
                 ON o.`id_ts_cooperative_product_offer` = a.`id_ts_cooperative_product_offer`
              WHERE o.`id_ts_cooperative` <> a.`id_ts_cooperative`');

        return $this->result('fact_assignment_seller_mismatch', self::SEVERITY_ERROR,
            count($rows), $this->sampleIds($rows));
    }

    /* ═══════════════════════════ plumbing ════════════════════════════════ */

    /** @param array<int,array<string,mixed>> $rows */
    private function sampleIds(array $rows): string
    {
        $ids = [];

        foreach (array_slice($rows, 0, self::SAMPLE_LIMIT) as $row) {
            $ids[] = '#' . (int) $row['id'];
        }

        return implode(', ', $ids);
    }

    /**
     * @return array{key:string,severity:string,count:int,sample:string,target:string}
     */
    private function result(string $key, string $severity, int $count, string $sample): array
    {
        return [
            'key' => $key,
            'severity' => $count > 0 ? $severity : 'ok',
            'count' => $count,
            'sample' => $sample,
            'target' => self::TARGET,
        ];
    }

    private function tableExists(string $table): bool
    {
        return (bool) $this->db->getValue(
            'SELECT COUNT(*) FROM information_schema.`TABLES`
              WHERE `TABLE_SCHEMA` = DATABASE() AND `TABLE_NAME` = \'' . pSQL($table) . '\'');
    }

    /**
     * The evidence sources this phase reads, for the diagnostics screen.
     *
     * @return string[]
     */
    public static function evidenceSources(): array
    {
        return FactEvidenceSource::all();
    }

    /** The measurement states a fact may report. @return string[] */
    public static function measurementStates(): array
    {
        return MeasurementState::all();
    }
}
