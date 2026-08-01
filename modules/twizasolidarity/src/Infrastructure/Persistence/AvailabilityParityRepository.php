<?php
/**
 * TWIZA Solidarity — seventeen checks that one policy is still one policy.
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  READ-ONLY. SELECT AND file_get_contents(), NOTHING ELSE.              │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * P7A.5 removed two duplicate implementations of the availability rules. That
 * is a one-off fix; these checks are the part that lasts. Roughly half of them
 * read the source rather than the data, because the danger is not the code as
 * it stands today — it is the reasonable-looking edit six months from now that
 * adds "just one condition" to a summary and quietly forks the policy again.
 *
 * Every check is phrased so that ZERO is the healthy answer, and every one
 * names what it found. "Parity failed" tells nobody anything; "the summary
 * counts 7 sellable that the detail excludes under invalid_product_snapshot"
 * can be acted on before opening a file.
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Solidarity\Infrastructure\Persistence;

use Twiza\Solidarity\Application\Availability\AvailabilityParityProbe;
use Twiza\Solidarity\Application\Availability\AvailabilityService;
use Twiza\Solidarity\Domain\Availability\AvailabilityClassification;
use Twiza\Solidarity\Domain\Availability\AvailabilityEligibilityPolicy;
use Twiza\Solidarity\Domain\Availability\AvailabilityPolicy;
use Twiza\Solidarity\Domain\Availability\AvailabilityQuery;
use Twiza\Solidarity\Domain\SalesPoint\LocationType;

final class AvailabilityParityRepository
{
    public const SEVERITY_ERROR = 'error';
    public const SEVERITY_WARNING = 'warning';

    /**
     * The only two files allowed to decide eligibility.
     *
     * `AvailabilityPolicy` holds the vocabulary — which location types and
     * batch statuses mean what. `AvailabilityEligibilityPolicy` applies it.
     * Any OTHER availability file reaching for that vocabulary is reaching to
     * decide something, and deciding is what this phase centralised (ADR-098).
     */
    private const DECIDERS = [
        'AvailabilityPolicy.php',
        'AvailabilityEligibilityPolicy.php',
    ];

    /**
     * Symbols that only a decider has any business naming.
     *
     * Deliberately all VERBS and constants, no column names. A repository that
     * selects `can_store_stock` is doing its job — the policy cannot judge a
     * column nobody fetched. What matters is who COMPARES it, so the list
     * names the acts of judgement, not the data they judge.
     */
    private const DECISION_VOCABULARY = [
        'isSellableLocationType',
        'isSellableBatchStatus',
        'reasonForBatchStatus',
        'reasonForLocationType',
        'SalesPointStatus::ACTIVE',
        'BatchStatus::OPEN',
    ];

    /**
     * Files that answer a different question and are exempt from check 1.
     *
     * `AvailabilityIntegrityRepository` hunts anomalies — "is there stock in a
     * sellable location under a closed sales point?" — which necessarily names
     * the same vocabulary without ever computing a sellable total. It is not a
     * second policy; it is a search for places the policy would exclude. It is
     * NOT exempt from the clock check below, because an anomaly hunt still has
     * to agree with the answer about what day it is.
     */
    private const NOT_A_DECIDER = [
        'AvailabilityIntegrityRepository.php',
        'AvailabilityParityRepository.php',
    ];

    /** How many products the runtime parity sweep will cover in one pass. */
    private const SWEEP_LIMIT = 40;

    /** @var \Db */
    private $db;

    public function __construct(?\Db $db = null)
    {
        $this->db = $db ?: \Db::getInstance(_PS_USE_SQL_SLAVE_);
    }

    /**
     * @return array<int, array{key:string, severity:string, count:int, sample:string, target:string}>
     */
    public function runAll(): array
    {
        return array_merge($this->singularityChecks(), $this->parityChecks());
    }

    /* ═══════════════════ Is there still only one policy? ═══════════════════ */

    /**
     * Nine checks over the SOURCE. None of them reads the ledger.
     *
     * @return array<int, array<string, mixed>>
     */
    private function singularityChecks(): array
    {
        $secondPolicy = [];
        $sqlDecides = [];
        $sqlClock = [];
        $policyQueries = [];
        $policyClock = [];

        foreach ($this->availabilitySourceFiles() as $path) {
            $name = basename($path);
            $raw = (string) file_get_contents($path);

            /* Comments are stripped before every scan below. A file that
               EXPLAINS why it no longer calls CURDATE() must not be reported
               for calling CURDATE() — otherwise the honest comment is the
               thing that trips the alarm, and people stop writing them. */
            $code = self::withoutComments($raw);
            $sql = self::stringLiterals($raw);

            /* 1 — eligibility vocabulary outside the two deciders. */
            if (!in_array($name, self::DECIDERS, true) && !in_array($name, self::NOT_A_DECIDER, true)) {
                foreach (self::DECISION_VOCABULARY as $symbol) {
                    if (strpos($code, $symbol) !== false) {
                        $secondPolicy[] = $name . ':' . $symbol;
                    }
                }
            }

            /* 2 — sellability computed in SQL. The `CASE WHEN sl.location_type
               = 'sellable' AND ... THEN quantity_delta` this replaced was a
               whole second policy written in a language the tests could not
               reach (ADR-098). */
            if (preg_match('/CASE\s+WHEN/i', $sql)
                && preg_match('/location_type|batch_status|can_store_stock/i', $sql)) {
                $sqlDecides[] = $name;
            }

            /* 3 — SQL reading its own clock. The database server's calendar is
               not the instant the request chose (ADR-100). */
            if (preg_match('/\b(CURDATE|CURRENT_DATE|CURRENT_TIMESTAMP|NOW|UNIX_TIMESTAMP)\s*\(/i', $sql)) {
                $sqlClock[] = $name;
            }

            if (in_array($name, self::DECIDERS, true)) {
                /* 4 — a policy that can query can be given a different answer
                   by the database than by its arguments. It must not query. */
                if (preg_match('/\bDb::|->executeS\s*\(|->getValue\s*\(|\bSELECT\s/i', $code)) {
                    $policyQueries[] = $name;
                }

                /* 5 — a policy that reads the clock cannot be told which
                   instant to judge against, and two calls a second apart can
                   disagree (ADR-100).
                
                   READING the clock is the offence, not touching a date.
                   `date('Y-m-d', $timestamp)` is arithmetic on a value the
                   caller supplied and is entirely deterministic; `date('Y-m-d')`
                   with no second argument asks the machine what day it is. The
                   pattern below draws that line, so the policy can still do
                   date arithmetic on the instant it was handed. */
                if (preg_match('/\bnew\s+Clock\b/', $code)
                    || preg_match('/\btime\s*\(\s*\)/', $code)
                    || preg_match('/\bdate\s*\(\s*[\'"][^\'"]*[\'"]\s*\)/', $code)
                    || preg_match('/\b(?:DateTime|DateTimeImmutable)\s*\(\s*(?:\)|[\'"]now)/i', $code)
                    || preg_match('/\bstrtotime\s*\(\s*[\'"]now/i', $code)) {
                    $policyClock[] = $name;
                }
            }
        }

        /* 6 — the row the repository fetches must satisfy what the policy
           says it needs. A rule cannot be applied to a column that was never
           selected, which is precisely how the summary lost the snapshot
           checks: it did not disable them, it simply never had the data. */
        $missingColumns = $this->missingFactualColumns();

        /* 7 — the buckets the policy can return must all be declared. */
        $undeclared = [];

        foreach (AvailabilityClassification::buckets() as $bucket) {
            if (!AvailabilityClassification::isValidBucket($bucket)) {
                $undeclared[] = $bucket;
            }
        }

        /* 8 — every location type must map to a bucket that exists, or stock
           in it lands nowhere and the breakdown stops reconciling. */
        $unmapped = [];

        foreach (LocationType::all() as $type) {
            if (!AvailabilityClassification::isValidBucket(AvailabilityEligibilityPolicy::bucketFor((string) $type))) {
                $unmapped[] = (string) $type;
            }
        }

        /* 9 — one declared policy version, named in one place. */
        $versions = [];

        foreach ($this->availabilitySourceFiles() as $path) {
            $code = self::withoutComments((string) file_get_contents($path));

            if (preg_match('/const\s+VERSION\s*=/', $code) && basename($path) !== 'AvailabilityPolicy.php') {
                $versions[] = basename($path);
            }
        }

        return [
            /* 1 */ $this->staticResult('parity_eligibility_decided_outside_policy', self::SEVERITY_ERROR,
                count($secondPolicy), implode(', ', $secondPolicy)),
            /* 2 */ $this->staticResult('parity_sellability_computed_in_sql', self::SEVERITY_ERROR,
                count($sqlDecides), implode(', ', $sqlDecides)),
            /* 3 */ $this->staticResult('parity_sql_reads_its_own_clock', self::SEVERITY_ERROR,
                count($sqlClock), implode(', ', $sqlClock)),
            /* 4 */ $this->staticResult('parity_policy_queries_database', self::SEVERITY_ERROR,
                count($policyQueries), implode(', ', $policyQueries)),
            /* 5 */ $this->staticResult('parity_policy_reads_clock_itself', self::SEVERITY_ERROR,
                count($policyClock), implode(', ', $policyClock)),
            /* 6 */ $this->staticResult('parity_factual_row_missing_columns', self::SEVERITY_ERROR,
                count($missingColumns), implode(', ', $missingColumns)),
            /* 7 */ $this->staticResult('parity_bucket_not_declared', self::SEVERITY_ERROR,
                count($undeclared), implode(', ', $undeclared)),
            /* 8 */ $this->staticResult('parity_location_type_without_bucket', self::SEVERITY_ERROR,
                count($unmapped), implode(', ', $unmapped)),
            /* 9 */ $this->staticResult('parity_policy_version_declared_twice', self::SEVERITY_ERROR,
                count($versions), implode(', ', $versions)),
        ];
    }

    /* ═══════════════════ Do the two paths actually agree? ═══════════════════ */

    /**
     * Eight checks that run BOTH paths over the real ledger and compare.
     *
     * The source checks above can only prove the shape of the code. These
     * prove the answers, which is the claim anyone actually cares about.
     *
     * @return array<int, array<string, mixed>>
     */
    private function parityChecks(): array
    {
        $physical = [];
        $sellable = [];
        $excluded = [];
        $reasons = [];
        $points = [];
        $buckets = [];
        $fallbacks = [];
        $unavailable = 0;
        $detail = '';

        try {
            /* ONE service, so ONE clock, for both paths and every product. Two
               services would each read the calendar, and a sweep that straddled
               midnight would report a difference where the code was correct. */
            $service = new AvailabilityService(new AvailabilityRepository($this->db));
            $probe = new AvailabilityParityProbe($service);

            foreach ($this->stockedProducts() as $idProduct) {
                $report = $probe->compareProduct($idProduct);

                foreach ($report['differences'] as $difference) {
                    $note = $idProduct . ':' . $difference['axis']
                        . ' detail=' . $difference['detailed'] . ' summary=' . $difference['summary'];

                    if ($difference['axis'] === 'physical') {
                        $physical[] = $note;
                    } elseif ($difference['axis'] === 'sellable') {
                        $sellable[] = $note;
                    } elseif ($difference['axis'] === 'excluded') {
                        $excluded[] = $note;
                    } else {
                        $reasons[] = $note;
                    }
                }

                /* 14 — the third path. Totalled per sales point, it must still
                   come to the same numbers. */
                $pointPhysical = 0;
                $pointSellable = 0;

                foreach ($service->salesPointSummary($idProduct) as $point) {
                    $pointPhysical += (int) $point['physical'];
                    $pointSellable += (int) $point['sellable'];
                }

                if ($pointPhysical !== (int) $report['summary']['physical']
                    || $pointSellable !== (int) $report['summary']['sellable']) {
                    $points[] = $idProduct . ': points=' . $pointPhysical . '/' . $pointSellable
                        . ' summary=' . $report['summary']['physical'] . '/' . $report['summary']['sellable'];
                }

                /* 15 — the buckets partition the physical total. If they do
                   not, some quantity was counted twice or not at all, and the
                   breakdown has stopped explaining the number above it. */
                $summaries = $service->summariseProducts([$idProduct]);
                $summary = $summaries[$idProduct] ?? null;

                if ($summary !== null) {
                    $bucketTotal = array_sum($summary['by_bucket']);

                    if ($bucketTotal !== (int) $summary['physical']) {
                        $buckets[] = $idProduct . ': buckets=' . $bucketTotal
                            . ' physical=' . $summary['physical'];
                    }

                    /* 16 — the summary must carry its explanation, or a caller
                       has a total with nothing behind it (ADR-099). */
                    foreach (['excluded', 'excluded_by_reason', 'by_bucket', 'by_combination', 'policy_version'] as $key) {
                        if (!array_key_exists($key, $summary)) {
                            $reasons[] = $idProduct . ': summary lacks ' . $key;
                        }
                    }
                }

                /* 17 — a product-level offer answering a combination question
                   must never come back marked as guaranteed (ADR-101). */
                foreach ($this->combinationsOf($idProduct) as $idAttribute) {
                    $answer = $service->answer(new AvailabilityQuery($idProduct, $idAttribute));

                    foreach ($answer->supplyOptions() as $option) {
                        if ($option->isProductLevelFallback() && $option->isGuaranteedForCombination()) {
                            $fallbacks[] = $idProduct . '/' . $idAttribute . ':' . $option->offerCode();
                        }
                    }
                }
            }
        } catch (\Throwable $e) {
            $unavailable = 1;
            $detail = get_class($e) . ': ' . substr($e->getMessage(), 0, 120);
        }

        return [
            /* 10 */ $this->staticResult('parity_physical_total_differs', self::SEVERITY_ERROR,
                count($physical), implode(' | ', $physical)),
            /* 11 */ $this->staticResult('parity_sellable_total_differs', self::SEVERITY_ERROR,
                count($sellable), implode(' | ', $sellable)),
            /* 12 */ $this->staticResult('parity_excluded_total_differs', self::SEVERITY_ERROR,
                count($excluded), implode(' | ', $excluded)),
            /* 13 */ $this->staticResult('parity_exclusion_reason_differs', self::SEVERITY_ERROR,
                count($reasons), implode(' | ', $reasons)),
            /* 14 */ $this->staticResult('parity_sales_point_total_differs', self::SEVERITY_ERROR,
                count($points), implode(' | ', $points)),
            /* 15 */ $this->staticResult('parity_buckets_do_not_partition_physical', self::SEVERITY_ERROR,
                count($buckets), implode(' | ', $buckets)),
            /* 16 */ $this->staticResult('parity_fallback_marked_guaranteed', self::SEVERITY_ERROR,
                count($fallbacks), implode(', ', $fallbacks)),
            /* 17 */ $this->staticResult('parity_probe_unavailable', self::SEVERITY_ERROR,
                $unavailable, $detail),
        ];
    }

    /* ═══════════════════════════ Internals ═══════════════════════════ */

    /**
     * Fields the policy requires that the repository's row does not carry.
     *
     * Asked of a REAL row where one exists, because a SELECT list can satisfy
     * a static check and still not produce the column — an alias renamed in
     * one place and not the other, for instance. When there is no stock at
     * all there is nothing to inspect, and the check reports zero rather than
     * inventing a failure.
     *
     * @return string[]
     */
    private function missingFactualColumns(): array
    {
        try {
            $repository = new AvailabilityRepository($this->db);
            $products = $this->stockedProducts();

            if ($products === []) {
                return [];
            }

            $rows = $repository->balancesForProducts($products);

            if ($rows === []) {
                return [];
            }

            return AvailabilityEligibilityPolicy::describeMissing($rows[0]);
        } catch (\Throwable $e) {
            return ['probe failed: ' . substr($e->getMessage(), 0, 80)];
        }
    }

    /**
     * Products that actually hold stock.
     *
     * @return int[]
     */
    private function stockedProducts(): array
    {
        $rows = $this->db->executeS(
            'SELECT DISTINCT bt.`id_product_snapshot`
             FROM `' . _DB_PREFIX_ . StockRepository::TABLE_BATCH . '` bt
             INNER JOIN `' . _DB_PREFIX_ . StockRepository::TABLE_MOVEMENT . '` mv
                 ON mv.`id_ts_stock_batch` = bt.`id_ts_stock_batch`
             WHERE bt.`id_product_snapshot` > 0
             LIMIT ' . self::SWEEP_LIMIT
        );

        if (!is_array($rows)) {
            return [];
        }

        return array_map(static function (array $row): int {
            return (int) $row['id_product_snapshot'];
        }, $rows);
    }

    /**
     * Combinations this product holds stock for.
     *
     * @return int[]
     */
    private function combinationsOf(int $idProduct): array
    {
        $rows = $this->db->executeS(
            'SELECT DISTINCT bt.`id_product_attribute_snapshot`
             FROM `' . _DB_PREFIX_ . StockRepository::TABLE_BATCH . '` bt
             WHERE bt.`id_product_snapshot` = ' . (int) $idProduct . '
               AND bt.`id_product_attribute_snapshot` > 0
             LIMIT 5'
        );

        if (!is_array($rows)) {
            return [];
        }

        return array_map(static function (array $row): int {
            return (int) $row['id_product_attribute_snapshot'];
        }, $rows);
    }

    /**
     * The source this phase is responsible for.
     *
     * By directory, so a file added tomorrow is scanned without anyone
     * remembering to register it.
     *
     * @return string[]
     */
    private function availabilitySourceFiles(): array
    {
        $base = _PS_MODULE_DIR_ . 'twizasolidarity';
        $files = [];

        foreach ([$base . '/src/Domain/Availability', $base . '/src/Application/Availability'] as $dir) {
            if (is_dir($dir)) {
                foreach ((array) glob($dir . '/*.php') as $path) {
                    $files[] = (string) $path;
                }
            }
        }

        foreach (['AvailabilityRepository.php', 'AvailabilityIntegrityRepository.php'] as $name) {
            $path = $base . '/src/Infrastructure/Persistence/' . $name;

            if (is_file($path)) {
                $files[] = $path;
            }
        }

        return $files;
    }

    /**
     * The code with every comment removed.
     *
     * Tokenised rather than regexed: a `//` inside a string literal is not a
     * comment, and a naive strip would silently mangle a WHERE clause.
     */
    private static function withoutComments(string $code): string
    {
        $out = '';

        foreach (token_get_all($code) as $token) {
            if (is_array($token)) {
                if ($token[0] === T_COMMENT || $token[0] === T_DOC_COMMENT) {
                    continue;
                }

                $out .= $token[1];
                continue;
            }

            $out .= $token;
        }

        return $out;
    }

    /**
     * Only the string literals — where the SQL lives.
     *
     * Scanning the whole file for `CURDATE(` would flag the comment that
     * explains why it was removed. Scanning only literals asks the question
     * that matters: does any SQL this file BUILDS read the server's clock?
     */
    private static function stringLiterals(string $code): string
    {
        $out = '';

        foreach (token_get_all($code) as $token) {
            if (is_array($token)
                && ($token[0] === T_CONSTANT_ENCAPSED_STRING || $token[0] === T_ENCAPSED_AND_WHITESPACE)) {
                $out .= ' ' . $token[1];
            }
        }

        return $out;
    }

    /** @return array{key:string, severity:string, count:int, sample:string, target:string} */
    private function staticResult(string $key, string $severity, int $count, string $sample): array
    {
        return [
            'key' => $key,
            'severity' => $severity,
            'count' => $count,
            'sample' => $count > 0 ? substr($sample, 0, 500) : '',
            'target' => 'AdminTsStockLedger',
        ];
    }
}
