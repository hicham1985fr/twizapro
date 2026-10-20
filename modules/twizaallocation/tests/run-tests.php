<?php
/**
 * TWIZA Allocation — its own test runner (ADR-343 step 4).
 *
 * These topics lived in twizasolidarity's runner until the fair allocator
 * left it at 1.78.0; their numbers are kept so the decision log still
 * points at them. Inside a topic, $moduleDir still names twizasolidarity —
 * the partner core these topics read beside the allocator — and
 * twiza_allocation_dir() names this module.
 *
 * Run:  php modules/twizaallocation/tests/run-tests.php
 * Exit: 0 = all passed, 1 = at least one failure.
 *
 * SAFETY: no test opens a database connection, writes a file, or touches
 * store data. The bootstrap installs inert stand-ins for PrestaShop's API.
 * The live harnesses (tests/harness) are a different thing: see their README.
 *
 * Topics: 638–650, 658, 659, 727 (P17-B, P17-C), 824–892 (P17-E0…E5, GEO-2F),
 * 1029 (the badge preference), 1114 (nobody answering)
 *
 * @license Proprietary
 */

declare(strict_types=1);

require_once __DIR__ . '/bootstrap.php';

use Twiza\Solidarity\Domain\Cooperative\CooperativeStatus;
use Twiza\Solidarity\Domain\Cooperative\CooperativeValidator;
use Twiza\Solidarity\Domain\Cooperative\ExternalLink;
use Twiza\Solidarity\Domain\Cooperative\VerificationStatus;
use Twiza\Solidarity\Domain\Receiving\DispositionType;
use Twiza\Solidarity\Domain\Receiving\FindingCode;
use Twiza\Solidarity\Domain\Receiving\FindingSeverity;
use Twiza\Solidarity\Domain\Receiving\InspectionDecision;
use Twiza\Solidarity\Domain\Receiving\InspectionStatus;
use Twiza\Solidarity\Domain\Receiving\ReceiptIdentity;
use Twiza\Solidarity\Domain\Receiving\ReceivingValidator;
use Twiza\Solidarity\Domain\Receiving\SessionStatus;
use Twiza\Solidarity\Domain\Receiving\ShipmentStatus;
use Twiza\Solidarity\Domain\Receiving\ShipmentType;
use Twiza\Universe\Geography\Domain\AreaType;
use Twiza\Solidarity\Domain\Geography\DeletionOutcome;
use Twiza\Solidarity\Application\SalesPoint\DefaultFulfilmentService;
use Twiza\Solidarity\Application\Availability\AvailabilityService;
use Twiza\Solidarity\Application\Availability\AvailabilityParityProbe;
use Twiza\Solidarity\Application\Cart\CartPlanService;
use Twiza\Solidarity\Domain\Cart\AttachmentFailure;
use Twiza\Solidarity\Domain\Cart\AttachmentStatus;
use Twiza\Solidarity\Domain\Cart\CartContextStatus;
use Twiza\Solidarity\Domain\Cart\FulfillmentMode;
use Twiza\Solidarity\Domain\Cart\FulfillmentPolicy;
use Twiza\Solidarity\Domain\Cart\PlanPayload;
use Twiza\Solidarity\Domain\Cart\PlanToken;
use Twiza\Solidarity\Domain\Cart\SalesChannel;
use Twiza\Solidarity\Domain\Cart\TokenTransport;
use Twiza\Solidarity\Application\Reservation\ReservationService;
use Twiza\Solidarity\Domain\Reservation\AllocationPolicy;
use Twiza\Solidarity\Domain\Reservation\ReleaseReason;
use Twiza\Solidarity\Domain\Reservation\ReservationStatus;
use Twiza\Solidarity\Domain\Reservation\ReservationTtlPolicy;
use Twiza\Solidarity\Infrastructure\Persistence\CartContextRepository;
use Twiza\Solidarity\Infrastructure\Persistence\OrderContextRepository;
use Twiza\Solidarity\Infrastructure\PrestaShop\PlanTokenChannel;
use Twiza\Solidarity\Domain\Availability\AvailabilityBreakdown;
use Twiza\Solidarity\Domain\Availability\AvailabilityClassification;
use Twiza\Solidarity\Domain\Availability\AvailabilityEligibilityPolicy;
use Twiza\Solidarity\Domain\Availability\AvailabilityPolicy;
use Twiza\Solidarity\Domain\Availability\AvailabilityQuery;
use Twiza\Solidarity\Domain\Availability\AvailabilityReason;
use Twiza\Solidarity\Domain\Availability\AvailabilityResult;
use Twiza\Solidarity\Domain\Availability\AvailabilityStatus;
use Twiza\Solidarity\Domain\Availability\Clock;
use Twiza\Solidarity\Domain\Availability\PreparationEstimate;
use Twiza\Solidarity\Domain\Availability\SupplyOption;
use Twiza\Solidarity\Domain\Availability\SupplyOptionType;
use Twiza\Solidarity\Application\Offer\CooperativeStateCascade;
use Twiza\Solidarity\Application\Stock\StockLedgerService;
use Twiza\Universe\Geography\Domain\GeographyValidator;
use Twiza\Solidarity\Domain\Offer\CapacityPeriod;
use Twiza\Solidarity\Domain\Offer\OfferEligibility;
use Twiza\Solidarity\Domain\Offer\OfferStatus;
use Twiza\Solidarity\Domain\Offer\OfferValidator;
use Twiza\Solidarity\Domain\Offer\SupplyMode;
use Twiza\Solidarity\Infrastructure\Catalogue\ProductCatalogue;
use Twiza\Solidarity\Infrastructure\Persistence\AvailabilityRepository;
use Twiza\Solidarity\Infrastructure\Persistence\OfferRepository;
use Twiza\Solidarity\Domain\Stock\ActorType;
use Twiza\Solidarity\Domain\Stock\BatchStatus;
use Twiza\Solidarity\Domain\Stock\IdempotencyKey;
use Twiza\Solidarity\Domain\Stock\MovementType;
use Twiza\Solidarity\Domain\Stock\ReferenceType;
use Twiza\Solidarity\Domain\Stock\StockValidator;
use Twiza\Solidarity\Domain\SalesPoint\Capabilities;
use Twiza\Solidarity\Domain\SalesPoint\LocationType;
use Twiza\Solidarity\Domain\SalesPoint\OpeningHours;
use Twiza\Solidarity\Domain\SalesPoint\PointType;
use Twiza\Solidarity\Domain\SalesPoint\SalesPointStatus;
use Twiza\Solidarity\Domain\SalesPoint\SalesPointValidator;
use Twiza\Solidarity\Domain\SalesPoint\SellableEligibility;
use Twiza\Solidarity\Infrastructure\Installation\ConfigurationInstaller;
use Twiza\Universe\Geography\Infrastructure\RegionSeeder;
use Twiza\Solidarity\Infrastructure\Maintenance\FixtureCleaner;
use Twiza\Solidarity\Infrastructure\Installation\InstallJournal;
use Twiza\Solidarity\Infrastructure\Installation\Installer;
use Twiza\Solidarity\Infrastructure\Installation\SchemaInstaller;
use Twiza\Solidarity\Infrastructure\Installation\TabInstaller;
use Twiza\Solidarity\Infrastructure\Installation\UninstallPolicy;
use Twiza\Solidarity\Application\Fulfillment\FulfillmentPlanningService;
use Twiza\Solidarity\Application\Fulfillment\FulfillmentReconciliationService;
use Twiza\Solidarity\Domain\Fulfillment\ConsumptionTransition;
use Twiza\Solidarity\Domain\Fulfillment\FulfillmentFailure;
use Twiza\Solidarity\Domain\Fulfillment\FulfillmentItemStatus;
use Twiza\Solidarity\Domain\Fulfillment\FulfillmentStatus;
use Twiza\Solidarity\Domain\Fulfillment\FulfillmentType;
use Twiza\Solidarity\Domain\Fulfillment\SaleOutPolicy;
use Twiza\Solidarity\Application\Replenishment\ReplenishmentNeedService;
use Twiza\Solidarity\Application\Replenishment\ReplenishmentReconciliationService;
use Twiza\Solidarity\Domain\Replenishment\ExpectedInboundAgePolicy;
use Twiza\Solidarity\Domain\Replenishment\OfferSelectionPolicy;
use Twiza\Solidarity\Domain\Replenishment\ReplenishmentPolicy;
use Twiza\Solidarity\Domain\Replenishment\RequestSource;
use Twiza\Solidarity\Domain\Replenishment\RequestStatus;
use Twiza\Solidarity\Infrastructure\Persistence\ReplenishmentRepository;
use Twiza\Solidarity\Infrastructure\Persistence\IntegrityRepository;
use Twiza\Solidarity\Infrastructure\Installation\ModuleVersionReconciler;
use Twiza\Solidarity\Infrastructure\Persistence\SchemaVersionRepository;
use Twiza\Solidarity\Infrastructure\Persistence\VersionIntegrityRepository;
use Twiza\Solidarity\Infrastructure\PrestaShop\Logger;
use Twiza\Solidarity\Service\DiagnosticsService;
use Twiza\Solidarity\Application\Settlement\SettlementApprovalService;
use Twiza\Solidarity\Application\Settlement\SettlementPaymentRecordingService;
use Twiza\Solidarity\Application\Settlement\SettlementReconciliationService;
use Twiza\Solidarity\Domain\Settlement\AdjustmentType;
use Twiza\Solidarity\Domain\Settlement\PaymentStatus;
use Twiza\Solidarity\Domain\Settlement\PeriodStatus;
use Twiza\Solidarity\Domain\Settlement\SettlementPolicy;
use Twiza\Solidarity\Domain\Settlement\StatementStatus;
use Twiza\Solidarity\Infrastructure\Persistence\SettlementRepository;
use Twiza\Solidarity\Application\Reversal\CancellationCaseService;
use Twiza\Solidarity\Application\Reversal\CancellationReturnReconciliationService;
use Twiza\Solidarity\Application\Reversal\CustomerReturnCommitService;
use Twiza\Solidarity\Domain\Reversal\AuthorizationStatus;
use Twiza\Solidarity\Domain\Reversal\CancellationType;
use Twiza\Solidarity\Domain\Reversal\CaseStatus;
use Twiza\Solidarity\Domain\Reversal\InspectionDecision as ReturnInspectionDecision;
use Twiza\Solidarity\Domain\Reversal\ReturnFindingCode;
use Twiza\Solidarity\Domain\Reversal\ReturnStatus;
use Twiza\Solidarity\Domain\Reversal\ReversalPolicy;
use Twiza\Solidarity\Domain\Reversal\ReversalStatus;
use Twiza\Solidarity\Domain\Reversal\ReversalType;
use Twiza\Solidarity\Infrastructure\Persistence\ReversalIntegrityRepository;
use Twiza\Solidarity\Infrastructure\Persistence\ReversalRepository;
use Twiza\Solidarity\Application\Coexistence\StockParityService;
use Twiza\Solidarity\Domain\Coexistence\CoexistenceMode;
use Twiza\Solidarity\Domain\Coexistence\ParityClassification;
use Twiza\Solidarity\Domain\Coexistence\StockAvailableCoexistencePolicy;
use Twiza\Solidarity\Application\Coexistence\StockPublicationService;
use Twiza\Solidarity\Domain\Coexistence\PublicationRecoveryPolicy;
use Twiza\Solidarity\Domain\Coexistence\ShopScopePolicy;
use Twiza\Solidarity\Domain\Coexistence\StockPublicationPolicy;
use Twiza\Solidarity\Domain\Coexistence\StockPublicationStatus;
use Twiza\Solidarity\Infrastructure\Persistence\ParityIntegrityRepository;

/** This module. */
function twiza_allocation_dir(): string
{
    return dirname(__DIR__);
}

/** The partner core, which these topics read beside the allocator. */
function twiza_solidarity_dir(): string
{
    return dirname(__DIR__, 2) . '/twizasolidarity';
}

/** ADR-331 — the geography is twizauniverse's. */
function twiza_universe_dir(): string
{
    return dirname(__DIR__, 2) . '/twizauniverse';
}

final class TestRunner
{
    private int $passed = 0;
    private int $failed = 0;
    private string $current = '';
    /** @var string[] */
    private array $failures = [];

    public function test(string $name, callable $body): void
    {
        $this->current = $name;
        echo "\n  " . $name . "\n";

        try {
            $body($this);
        } catch (\Throwable $e) {
            $this->fail('threw ' . get_class($e) . ': ' . $e->getMessage());
        }
    }

    public function assert(bool $condition, string $description): void
    {
        if ($condition) {
            ++$this->passed;
            echo "    PASS  " . $description . "\n";

            return;
        }

        $this->fail($description);
    }

    public function assertSame($expected, $actual, string $description): void
    {
        $ok = $expected === $actual;
        $this->assert(
            $ok,
            $description . ($ok ? '' : sprintf(' (expected %s, got %s)', var_export($expected, true), var_export($actual, true)))
        );
    }

    private function fail(string $description): void
    {
        ++$this->failed;
        $this->failures[] = $this->current . ' :: ' . $description;
        echo "    FAIL  " . $description . "\n";
    }

    public function summary(): int
    {
        $total = $this->passed + $this->failed;
        echo "\n" . str_repeat('-', 68) . "\n";
        echo sprintf("  Assertions: %d   Passed: %d   Failed: %d\n", $total, $this->passed, $this->failed);

        if ($this->failed > 0) {
            echo "\n  Failures:\n";
            foreach ($this->failures as $failure) {
                echo "    - " . $failure . "\n";
            }
            echo "\n  RESULT: FAILED\n";

            return 1;
        }

        echo "  RESULT: ALL PASSED\n";

        return 0;
    }
}

/**
 * Comments AND string literals removed.
 *
 * For scans that ask "does this file CALL something", where a mention inside a
 * quoted string is not a call. `StockPublicationPolicy::describe()` says, in
 * words meant for an operator, that the write goes "Through PrestaShop's own
 * StockAvailable::setQuantity(), never by SQL" — and a scanner reading that
 * sentence as a call reported the one file in the module that documents the
 * boundary as the file that crosses it.
 *
 * The same shape caught the P14 refund scan on `ReversalPolicy::describe()`.
 * Stripping the strings fixes the class of defect rather than exempting this
 * file and waiting for the next one.
 */
function strip_php_comments_and_strings(string $source): string
{
    $out = '';

    foreach (token_get_all($source) as $token) {
        if (is_array($token)) {
            if (in_array($token[0], [T_COMMENT, T_DOC_COMMENT,
                T_CONSTANT_ENCAPSED_STRING, T_ENCAPSED_AND_WHITESPACE], true)) {
                /* A placeholder, so `'a' . 'b'` cannot become the token `ab`. */
                $out .= ' "" ';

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
 * Every PHP file under a directory, or [] when it does not exist.
 *
 * @return string[]
 */
function ts_source_files_under(string $directory): array
{
    if (!is_dir($directory)) {
        return [];
    }

    $out = [];
    $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($directory));

    foreach ($iterator as $info) {
        if ($info->isFile() && $info->getExtension() === 'php') {
            $out[] = $info->getPathname();
        }
    }

    sort($out);

    return $out;
}

function strip_php_comments(string $source): string
{
    $out = '';

    foreach (token_get_all($source) as $token) {
        if (is_array($token)) {
            if (in_array($token[0], [T_COMMENT, T_DOC_COMMENT], true)) {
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
 * One method's body, sliced out of already-comment-stripped source.
 *
 * Whole-file assertions are the reason five SSP-3A mutations survived their
 * first run: a `use` statement at the top of the file satisfied "this file
 * mentions the policy" long after the call site below it had been deleted, and
 * a LEFT JOIN in one query vouched for an INNER JOIN in the next. A rule about
 * a method has to be read against that method.
 *
 * The slice runs to the next declaration of ANY visibility, with no upper
 * bound — topic 597 shipped a 1600-character window and it expired the moment
 * a method grew.
 */
function php_method_body(string $code, string $method): string
{
    $start = strpos($code, 'function ' . $method . '(');

    if ($start === false) {
        return '';
    }

    $rest = substr($code, $start);

    if (preg_match('/\n    (?:(?:final|abstract|public|private|protected|static)\s+)+function /',
        $rest, $m, PREG_OFFSET_CAPTURE, 1) === 1) {
        return substr($rest, 0, $m[0][1]);
    }

    return $rest;
}

/** The same idea for SQL: `--` lines and block comments carry prose. */
function strip_sql_comments(string $sql): string
{
    $sql = preg_replace('#/\*.*?\*/#s', '', $sql) ?? $sql;

    return preg_replace('/^\s*--.*$/m', '', $sql) ?? $sql;
}


final class GeoScriptedDb extends Db
{
    /** @var array<int, array<string, mixed>> */
    public $regions = [];

    /** @var array<int, array<string, mixed>> */
    public $provinces = [];

    /** @var array<int, array<string, mixed>> */
    public $cities = [];

    /** @var array<int, array<string, mixed>> */
    public $aliases = [];

    /** @var array<int, array<string, mixed>> */
    public $postcodes = [];

    /** @var array<int, array<string, mixed>> */
    public $addresses = [];

    /** @var int */
    public $moroccoId = 151;

    /** @var mixed */
    public $scalar = 0;

    /** @var string[] */
    public $seen = [];

    /** @var array<int, array{table: string, data: array<string, mixed>}> */
    public $written = [];

    /** @var int */
    public $nextId = 1;

    /**
     * Make one query explode.
     *
     * `CustomerLocalityResolver` is `final` — the same lesson `SspAuditService`
     * taught at SSP-2B — so a throwing resolver cannot be built by
     * subclassing. The failure has to be injected where a real one would
     * happen: at the database.
     *
     * @var string
     */
    public $throwOn = '';

    public function executeS($sql, $array = true, $useCache = true)
    {
        $sql = (string) $sql;
        $this->seen[] = $sql;

        if ($this->throwOn !== '' && stripos($sql, $this->throwOn) !== false) {
            throw new \RuntimeException('reference exploded');
        }

        if (stripos($sql, 'SHOW TABLES') !== false || stripos($sql, 'SHOW INDEX') !== false) {
            return [['t' => 'present', 'Non_unique' => 0]];
        }

        if (stripos($sql, 'iso_code') !== false && stripos($sql, 'country') !== false) {
            return $this->moroccoId > 0 ? [['id_country' => $this->moroccoId]] : [];
        }

        /* ── `idByCode()` HONOURS ITS WHERE CLAUSE.
              A double that ignored it returned the first row of the table for
              every code, so `MA-06-CAS` resolved to the Rabat province and a
              cross-region hierarchy validated cleanly — the test named the
              guard and never reached it. */
        if (preg_match('/`code` = \'([^\']*)\'/', $sql, $codeMatch)) {
            foreach ($this->bucketFor($sql) as $row) {
                if (strcasecmp((string) ($row['code'] ?? ''), $codeMatch[1]) === 0) {
                    return [['id' => (int) $row['id']]];
                }
            }

            return [];
        }

        if (stripos($sql, 'ts_geo_postcode') !== false) {
            return $this->postcodes;
        }

        if (stripos($sql, 'ts_geo_alias') !== false) {
            return $this->aliases;
        }

        if (stripos($sql, 'ts_geo_city') !== false) {
            return $this->byCode($sql, $this->cities);
        }

        if (stripos($sql, 'ts_geo_province') !== false) {
            return $this->byCode($sql, $this->provinces);
        }

        if (stripos($sql, 'ts_geo_region') !== false) {
            return $this->byCode($sql, $this->regions);
        }

        if (stripos($sql, 'address') !== false) {
            return $this->addresses;
        }

        if (stripos($sql, 'lang') !== false) {
            return [['id_lang' => 2, 'iso_code' => 'fr'], ['id_lang' => 3, 'iso_code' => 'ar']];
        }

        return [];
    }

    /**
     * Which reference the statement is asking about.
     *
     * Same precedence trap as `executeS()`: the city query names
     * `id_ts_geo_province` in its SELECT list, so city must be tested first.
     *
     * @return array<int, array<string, mixed>>
     */
    private function bucketFor(string $sql): array
    {
        if (stripos($sql, 'ts_geo_city') !== false) {
            return $this->cities;
        }

        if (stripos($sql, 'ts_geo_province') !== false) {
            return $this->provinces;
        }

        if (stripos($sql, 'ts_geo_region') !== false) {
            return $this->regions;
        }

        return [];
    }

    /**
     * Honour `WHERE \`code\` = '…'` instead of ignoring it.
     *
     * ┌──────────────────────────────────────────────────────────────────┐
     * │  ADDED BECAUSE THE DOUBLE WAS LYING, AND THE TEST BELIEVED IT.    │
     * └──────────────────────────────────────────────────────────────────┘
     *
     * `idByCode()` asks for one row by code. A double that returned the whole
     * list handed back the FIRST province for every code, so the fixture
     * naming a province in another region resolved to one in the right region
     * and `verifyHierarchy()` was never reached — the assertion passed on
     * `province_unknown` reasoning it had never exercised.
     *
     * @param array<int, array<string, mixed>> $rows
     *
     * @return array<int, array<string, mixed>>
     */
    private function byCode(string $sql, array $rows): array
    {
        if (!preg_match('/`code`\s*=\s*\'([^\']*)\'/i', $sql, $match)) {
            return $rows;
        }

        $wanted = $match[1];
        $out = [];

        foreach ($rows as $row) {
            if (isset($row['code']) && (string) $row['code'] === $wanted) {
                $out[] = $row;
            }
        }

        return $out;
    }

    public function getRow($sql, $useCache = true)
    {
        $this->seen[] = (string) $sql;

        return false;
    }

    public function getValue($sql, $useCache = true)
    {
        $this->seen[] = (string) $sql;

        return $this->scalar;
    }

    public function insert($table, $data, $nullValues = false, $useCache = true, $type = 0, $addPrefix = true)
    {
        $this->written[] = ['table' => (string) $table, 'data' => $data];
        $this->seen[] = 'INSERT ' . $table;

        return true;
    }

    public function update($table, $data, $where = '', $limit = 0, $nullValues = false, $useCache = true, $addPrefix = true)
    {
        $this->written[] = ['table' => (string) $table, 'data' => $data];
        $this->seen[] = 'UPDATE ' . $table;

        return true;
    }

    public function delete($table, $where = '', $limit = 0, $useCache = true, $addPrefix = true)
    {
        $this->written[] = ['table' => (string) $table, 'data' => ['__delete' => $where]];
        $this->seen[] = 'DELETE ' . $table;

        return true;
    }

    public function execute($sql, $useCache = true)
    {
        $this->seen[] = (string) $sql;

        return true;
    }

    public function Insert_ID()
    {
        return $this->nextId++;
    }

    public function Affected_Rows()
    {
        return 1;
    }

    /** A reference wired for the tests: two regions, two provinces, three cities. */
    public static function withReference(): self
    {
        $db = new self();

        $db->regions = [
            ['id' => 4, 'code' => 'MA-04', 'name' => 'Rabat-Salé-Kénitra'],
            ['id' => 6, 'code' => 'MA-06', 'name' => 'Casablanca-Settat'],
        ];

        $db->provinces = [
            ['id' => 40, 'region' => 4, 'code' => 'MA-04-RAB', 'name' => 'Rabat'],
            ['id' => 60, 'region' => 6, 'code' => 'MA-06-CAS', 'name' => 'Casablanca'],
        ];

        /* `Tahanaout` exists twice on purpose — once in each region — because
           ambiguity is the case the resolver must REFUSE rather than break. */
        $db->cities = [
            ['id' => 400, 'region' => 4, 'province' => 40, 'code' => 'RABAT', 'name' => 'Rabat'],
            ['id' => 600, 'region' => 6, 'province' => 60, 'code' => 'CASABLANCA', 'name' => 'Casablanca'],
            ['id' => 401, 'region' => 4, 'province' => 40, 'code' => 'TAHA-R', 'name' => 'Tahanaout'],
            ['id' => 601, 'region' => 6, 'province' => 60, 'code' => 'TAHA-C', 'name' => 'Tahanaout'],
        ];

        $db->aliases = [
            ['scope' => 'city', 'id_target' => 600, 'alias_normalised' => 'casa'],
            ['scope' => 'city', 'id_target' => 600, 'alias_normalised' => 'الدار البيضاء'],
            ['scope' => 'city', 'id_target' => 400, 'alias_normalised' => 'rbat ville'],
        ];

        $db->postcodes = [
            ['postcode' => '10000', 'id_ts_geo_region' => 4, 'id_ts_geo_province' => 40,
                'id_ts_geo_city' => 400, 'is_ambiguous' => 0],
            ['postcode' => '20000', 'id_ts_geo_region' => 6, 'id_ts_geo_province' => 60,
                'id_ts_geo_city' => null, 'is_ambiguous' => 1],
        ];

        return $db;
    }
}

/** Fresh maps and a fresh country id for every fixture. */
function ts_geo_reset(): void
{
    \Twiza\Universe\Geography\Infrastructure\GeoReferenceRepository::forgetCache();
    \Twiza\Universe\Geography\Application\CustomerLocalityResolver::forgetCountryCache();
}

/** Deterministic synthetic offer row. Never written anywhere. */
function e2offer(int $coop, int $offer, bool $eligible = true, string $reason = ''): array
{
    return [
        'id_ts_cooperative' => $coop,
        'id_ts_cooperative_product_offer' => $offer,
        'is_eligible' => $eligible ? 1 : 0,
        'eligibility_reason' => $reason,
    ];
}

$moduleDir = twiza_solidarity_dir();
$r = new TestRunner();

echo "TWIZA Allocation — the fair allocator's suite\n" . str_repeat('=', 68) . "\n";

$r->test('638. THE SIMULATION IS A LABORATORY: it cannot reach production',
function (TestRunner $r) use ($moduleDir) {
    /* ┌──────────────────────────────────────────────────────────────────┐
       │  P17-C BUILDS AN EXPERIMENT, NOT AN ALLOCATOR.                   │
       │                                                                  │
       │  The danger is not that the simulator is wrong. It is that       │
       │  something one day calls it with a real order.                   │
       └──────────────────────────────────────────────────────────────────┘ */
    $G = \Twiza\Allocation\Simulation\SimulationGuard::class;
    $r->assert(method_exists($G, 'assertAllowed'), 'the guard exists');
    $r->assert($G::isAllowedContext(), 'and permits the CLI, which is where tests run');

    /* NOTHING OUTSIDE THE NAMESPACE MAY NAME IT. A grep is the only honest
       way to state "unreachable" for an autoloaded class. */
    $offenders = [];
    $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($moduleDir));

    foreach ($iterator as $file) {
        if (!$file->isFile() || $file->getExtension() !== 'php') {
            continue;
        }

        $path = $file->getPathname();

        /* The simulation itself, the CLI runner that drives it, the test file
           that proves all this, and the DIAGNOSTIC that watches for exactly
           the same thing, are the only places allowed to name it.

           The diagnostic was the eleventh time ADR-165 has been paid for in
           this module: it was written, and this check immediately reported
           the watchman as the intruder. */
        if (strpos($path, '/src/Simulation/') !== false
            || strpos($path, '/cli/allocation-simulation.php') !== false
            || strpos($path, '/cli/solidarity-v1-simulation.php') !== false
            || strpos($path, '/cli/shadow-v1.php') !== false
            || strpos($path, '/cli/allocation-shadow.php') !== false
            || strpos($path, '/tests/') !== false
            || basename($path) === 'OfferIntegrityRepository.php') {
            continue;
        }

        $code = strip_php_comments((string) file_get_contents($path));

        foreach (['Simulation\\', 'SimulationEngine', 'PolicyComparison',
                  'ScenarioCatalogue', 'AllocationPolicyInterface'] as $needle) {
            if (strpos($code, $needle) !== false) {
                $offenders[] = basename($path) . ' names ' . $needle;
            }
        }
    }

    $r->assertSame([], $offenders, 'no production file references the simulation namespace');

    /* AND THE SIMULATION WRITES NOTHING. Not a table, not a fixture, not a row. */
    $writes = [];

    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator(twiza_allocation_dir() . '/src/Simulation')) as $file) {
        if (!$file->isFile() || $file->getExtension() !== 'php') {
            continue;
        }

        $code = strip_php_comments((string) file_get_contents($file->getPathname()));

        foreach (['INSERT INTO', 'UPDATE `', 'DELETE FROM', 'Db::getInstance', '->executeS(',
                  '->insert(', '->update(', 'pSQL(', '_DB_PREFIX_', 'Configuration::updateValue',
                  'new Cart', 'new Order', 'validateOrder'] as $write) {
            if (strpos($code, $write) !== false) {
                $writes[] = basename($file->getPathname()) . ': ' . $write;
            }
        }
    }

    $r->assertSame([], $writes, 'the simulation touches no database and no PrestaShop order object');

    /* NO WALL CLOCK. A policy that reads time() cannot be replayed. */
    $clocks = [];

    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator(twiza_allocation_dir() . '/src/Simulation')) as $file) {
        if (!$file->isFile() || $file->getExtension() !== 'php') {
            continue;
        }

        $code = strip_php_comments((string) file_get_contents($file->getPathname()));

        /* WORD-BOUNDED, because `date(` is a substring of `addCandidate(`
           and `rand(` is a substring of plenty. The first version of this
           check reported the explainability record as a wall-clock
           dependency — ADR-165's lesson arriving from a new direction: a
           needle can match something that merely spells like it. */
        foreach (['time', 'date', 'microtime', 'DateTime', 'mt_rand', 'rand',
                  'shuffle', 'array_rand', 'random_int'] as $nd) {
            if (preg_match('/(?<![A-Za-z0-9_])' . preg_quote($nd, '/') . '\s*\(/', $code) === 1) {
                $clocks[] = basename($file->getPathname()) . ': ' . $nd;
            }
        }
    }

    $r->assertSame([], $clocks, 'no wall-clock and no unseeded randomness anywhere in the simulation');
});

$r->test('639. Eligibility is the PRODUCTION rule, and it is a filter not a term',
function (TestRunner $r) {
    $E = \Twiza\Allocation\Simulation\Domain\SimEligibility::class;
    $Canon = \Twiza\Solidarity\Domain\Offer\OfferSupplyEligibility::class;
    $C = \Twiza\Allocation\Simulation\ScenarioCatalogue::class;

    /* THE ADAPTER DELEGATES. If production ever adds a ninth fact, the field
       lists stop agreeing and this fails — which is the point. */
    $described = $E::describe();
    $r->assertSame($Canon, $described['delegates_to'], 'the adapter delegates to the canonical rule');
    $r->assertSame($Canon::VERSION, $described['policy_version'], 'and reports its version');
    $r->assertSame($Canon::requiredFields(), $described['fields'], 'with exactly the production fact list');

    $seller = $C::approvedSeller('SIM-SELLER-01', 'REGION-A');
    $offer = $C::approvedOffer('SIM-SELLER-01');

    $facts = $E::factsFor($seller, $offer, true);
    $r->assertSame([], $Canon::describeMissing($facts), 'the adapter supplies every required fact');
    $r->assert($E::decide($seller, $offer, true)['eligible'], 'an approved seller on an approved offer is eligible');

    /* EVERY REFUSAL PATH, IN THE PRODUCTION VOCABULARY. */
    $cases = [
        ['active', 0, $Canon::REASON_COOPERATIVE_INACTIVE],
        ['status', 'pending', $Canon::REASON_COOPERATIVE_NOT_APPROVED],
        ['verificationStatus', 'unverified', $Canon::REASON_COOPERATIVE_NOT_VERIFIED],
    ];

    foreach ($cases as [$field, $value, $reason]) {
        $s = $C::approvedSeller('SIM-SELLER-01', 'REGION-A');
        $s->$field = $value;
        $verdict = $E::decide($s, $offer, true);
        $r->assert(!$verdict['eligible'], 'a seller with ' . $field . '=' . $value . ' is refused');
        $r->assertSame($reason, $verdict['reason'], 'and the reason is the production one');
    }

    foreach ([['active', 0, $Canon::REASON_OFFER_INACTIVE],
              ['status', 'suspended', $Canon::REASON_OFFER_NOT_APPROVED],
              ['eligibilityStatus', 'unchecked', $Canon::REASON_OFFER_NOT_ELIGIBLE]] as [$field, $value, $reason]) {
        $o = $C::approvedOffer('SIM-SELLER-01');
        $o->$field = $value;
        $verdict = $E::decide($seller, $o, true);
        $r->assert(!$verdict['eligible'], 'an offer with ' . $field . '=' . $value . ' is refused');
        $r->assertSame($reason, $verdict['reason'], 'with the production reason');
    }

    $r->assertSame($Canon::REASON_PRODUCT_INACTIVE, $E::decide($seller, $offer, false)['reason'],
        'and an inactive product is refused by the catalogue rule');
});

$r->test('640. SCENARIO B: an ineligible seller NEVER wins, however good it looks',
function (TestRunner $r) {
    $C = \Twiza\Allocation\Simulation\ScenarioCatalogue::class;
    $state = new \Twiza\Allocation\Simulation\Domain\SimulationState(
        new \Twiza\Allocation\Simulation\Domain\SimulationClock(0));
    $state->addProduct($C::PRODUCT, true);

    /* A seller that every fairness policy would adore: never allocated,
       in the customer's region, perfect reliability, no workload — and
       NOT VERIFIED. It must lose every single time. */
    $star = $C::approvedSeller('SIM-SELLER-AAA', 'REGION-A');
    $star->verificationStatus = 'unverified';
    $star->completionRatio = 1.0;
    $star->onTimeRatio = 1.0;
    $state->addSeller($star);
    $state->addOffer($C::approvedOffer('SIM-SELLER-AAA'));

    $plain = $C::approvedSeller('SIM-SELLER-ZZZ', 'REGION-B');
    $plain->allocatedCount = 500;
    $plain->allocatedValue = 500000.0;
    $plain->completionRatio = 0.6;
    $state->addSeller($plain);
    $state->addOffer($C::approvedOffer('SIM-SELLER-ZZZ'));

    $demands = $C::demandStream(40, 7, ['REGION-A'], [100.0]);

    foreach ([new \Twiza\Allocation\Simulation\Policy\LeastServedPolicy(),
              new \Twiza\Allocation\Simulation\Policy\ValueDeficitPolicy(),
              new \Twiza\Allocation\Simulation\Policy\DeficitRoundRobinPolicy(),
              new \Twiza\Allocation\Simulation\Policy\LexicographicSolidarityPolicy(),
              new \Twiza\Allocation\Simulation\Policy\NaiveBestPerformancePolicy()] as $policy) {
        $engine = new \Twiza\Allocation\Simulation\SimulationEngine('T640');
        $run = $engine->run($demands, $policy, $state->copy());

        $r->assertSame(0, $run['eligibility_violations'],
            $policy->id() . ' produced no eligibility violation');

        $wins = 0;
        $excluded = 0;

        foreach ($run['decisions'] as $d) {
            if ($d->selectedSeller === 'SIM-SELLER-AAA') {
                ++$wins;
            }

            foreach ($d->exclusions() as $e) {
                if ($e['seller'] === 'SIM-SELLER-AAA'
                    && $e['reason'] === \Twiza\Solidarity\Domain\Offer\OfferSupplyEligibility::REASON_COOPERATIVE_NOT_VERIFIED) {
                    ++$excluded;
                }
            }
        }

        $r->assertSame(0, $wins, $policy->id() . ' never chose the unverified seller');
        $r->assertSame(40, $excluded, 'and excluded it every time, with the production reason');
    }
});

$r->test('641. Determinism and policy isolation — the two things that make a comparison valid',
function (TestRunner $r) {
    $C = \Twiza\Allocation\Simulation\ScenarioCatalogue::class;
    $P = \Twiza\Allocation\Simulation\PolicyComparison::class;

    $build = static function () use ($C) {
        $state = $C::uniformWorld(6);
        $state->seller('SIM-SELLER-01')->allocatedCount = 12;
        $state->seller('SIM-SELLER-01')->allocatedValue = 3000.0;

        return $state;
    };

    $demands = $C::demandStream(60, 4242, ['REGION-A', 'REGION-B'], [100.0, 900.0]);
    $policies = static function () {
        return [
            new \Twiza\Allocation\Simulation\Policy\LeastServedPolicy(),
            new \Twiza\Allocation\Simulation\Policy\ValueDeficitPolicy(),
            new \Twiza\Allocation\Simulation\Policy\DeficitRoundRobinPolicy(),
            new \Twiza\Allocation\Simulation\Policy\LexicographicSolidarityPolicy(),
        ];
    };

    /* ── DETERMINISM. Same dataset, same policies, same seed, same answer. ── */
    $first = $P::run('T641', $build(), $demands, $policies());
    $second = $P::run('T641', $build(), $demands, $policies());

    foreach ($first['results'] as $id => $a) {
        $b = $second['results'][$id];
        $r->assertSame($a['metrics']['allocations_per_seller'], $b['metrics']['allocations_per_seller'],
            $id . ' allocates identically on replay');
        $r->assertSame($a['metrics']['jain_opportunity'], $b['metrics']['jain_opportunity'],
            'and reports the same Jain index');

        $seqA = [];
        $seqB = [];

        foreach ($a['decisions'] as $d) {
            $seqA[] = $d->selectedSeller;
        }

        foreach ($b['decisions'] as $d) {
            $seqB[] = $d->selectedSeller;
        }

        $r->assertSame($seqA, $seqB, 'and the whole decision SEQUENCE is identical, not merely the totals');
    }

    /* ── ISOLATION. §18: policy B must not inherit policy A's history. ── */
    $baseline = $build();
    $before = [];

    foreach ($baseline->sellers() as $id => $s) {
        $before[$id] = $s->allocatedCount;
    }

    $report = $P::run('T641b', $baseline, $demands, $policies());

    foreach ($baseline->sellers() as $id => $s) {
        $r->assertSame($before[$id], $s->allocatedCount,
            'the baseline seller ' . $id . ' was never mutated by any run');
    }

    /* Every policy started from the same place: each allocated exactly the
       demands it could serve, from the same opening counts. */
    foreach ($report['results'] as $id => $res) {
        $total = array_sum($res['metrics']['allocations_per_seller']);
        $r->assertSame(60 + 12, $total,
            $id . ' ends with the opening 12 plus its own 60 — no inheritance');
    }

    /* And a clone really is deep. */
    $clone = $baseline->copy();
    $clone->seller('SIM-SELLER-02')->allocatedCount = 999;
    $r->assertSame(0, $baseline->seller('SIM-SELLER-02')->allocatedCount,
        'mutating a clone leaves the baseline untouched');

    /* ── POLICY-LOCAL MEMORY MUST NOT LEAK BETWEEN RUNS. ── */
    $drr = new \Twiza\Allocation\Simulation\Policy\DeficitRoundRobinPolicy();
    $engine1 = new \Twiza\Allocation\Simulation\SimulationEngine('T641c');
    $run1 = $engine1->run($demands, $drr, $build());
    $engine2 = new \Twiza\Allocation\Simulation\SimulationEngine('T641c');
    $run2 = $engine2->run($demands, $drr, $build());

    $s1 = [];
    $s2 = [];

    foreach ($run1['decisions'] as $d) {
        $s1[] = $d->selectedSeller;
    }

    foreach ($run2['decisions'] as $d) {
        $s2[] = $d->selectedSeller;
    }

    $r->assertSame($s1, $s2, 'the same policy object reused gives the same sequence — its credit is reset');
});

$r->test('642. Capacity, stock, and the wall between them (ADR-091)',
function (TestRunner $r) {
    $C = \Twiza\Allocation\Simulation\ScenarioCatalogue::class;
    $M = \Twiza\Solidarity\Domain\Offer\SupplyMode::class;

    /* MADE-TO-ORDER IS NOT STOCK. An offer with capacity and zero stock can
       serve; the same offer as consignment cannot. Same numbers, opposite
       answers — which is the invariant stated as behaviour. */
    $mto = $C::approvedOffer('SIM-SELLER-01', $M::MADE_TO_ORDER, 0, 5);
    $r->assert($mto->canServe(3)['ok'], 'a made-to-order offer serves from capacity');
    $r->assertSame(5, $mto->remainingCapacity(), 'and its capacity is what remains');
    $r->assertSame(0, $mto->physicalStock, 'while its physical stock stays zero');

    $stocked = $C::approvedOffer('SIM-SELLER-01', $M::CONSIGNMENT, 0, 5);
    $r->assert(!$stocked->canServe(3)['ok'], 'a stock-backed offer with no stock cannot serve');
    $r->assertSame('insufficient_stock', $stocked->canServe(3)['reason'],
        'and says so as stock, never as capacity');

    /* COMMITTING GOES TO THE RIGHT SIDE. */
    $mto->commit(3);
    $r->assertSame(2, $mto->remainingCapacity(), 'capacity is consumed');
    $r->assertSame(0, $mto->physicalStock, 'and stock is STILL zero — capacity never became stock');

    $s2 = $C::approvedOffer('SIM-SELLER-01', $M::CONSIGNMENT, 10, 0);
    $s2->commit(4);
    $r->assertSame(6, $s2->physicalStock, 'stock is consumed');
    $r->assertSame(0, $s2->remainingCapacity(), 'and capacity is untouched');

    /* SCENARIO Q — SATURATION. The fairness-favoured seller runs out and the
       engine must move on rather than over-allocate. */
    $state = new \Twiza\Allocation\Simulation\Domain\SimulationState(
        new \Twiza\Allocation\Simulation\Domain\SimulationClock(0));
    $state->addProduct($C::PRODUCT, true);

    $small = $C::approvedSeller('SIM-SELLER-01', 'REGION-A');
    $state->addSeller($small);
    $state->addOffer($C::approvedOffer('SIM-SELLER-01', $M::MADE_TO_ORDER, 0, 3));

    $big = $C::approvedSeller('SIM-SELLER-02', 'REGION-A');
    $big->allocatedCount = 50;
    $big->allocatedValue = 5000.0;
    $state->addSeller($big);
    $state->addOffer($C::approvedOffer('SIM-SELLER-02', $M::CONSIGNMENT, 100, 0));

    $demands = $C::demandStream(20, 11, ['REGION-A'], [100.0]);
    $engine = new \Twiza\Allocation\Simulation\SimulationEngine('T642');
    $run = $engine->run($demands, new \Twiza\Allocation\Simulation\Policy\LeastServedPolicy(), $state);

    $r->assertSame(0, $run['capacity_violations'], 'no capacity violation, ever');

    $toSmall = 0;

    foreach ($run['decisions'] as $d) {
        if ($d->selectedSeller === 'SIM-SELLER-01') {
            ++$toSmall;
        }
    }

    $r->assertSame(3, $toSmall, 'the favoured small seller received exactly its capacity, and not one more');
    $r->assertSame(17, 20 - $toSmall, 'and the rest went to the seller that could actually serve them');

    /* Once saturated it is EXCLUDED WITH A REASON, not silently skipped. */
    $late = $run['decisions'][19];
    $found = false;

    foreach ($late->exclusions() as $e) {
        if ($e['seller'] === 'SIM-SELLER-01' && $e['reason'] === 'insufficient_capacity') {
            $found = true;
        }
    }

    $r->assert($found, 'and the saturated seller is excluded by name and reason');
});

$r->test('643. Cold start, starvation, locality and ties — the solidarity behaviours',
function (TestRunner $r) {
    $C = \Twiza\Allocation\Simulation\ScenarioCatalogue::class;

    /* ── SCENARIO D/O — a seller with no history, against an incumbent. ── */
    $state = $C::uniformWorld(3);
    $state->seller('SIM-SELLER-01')->allocatedCount = 200;
    $state->seller('SIM-SELLER-01')->allocatedValue = 60000.0;
    $state->seller('SIM-SELLER-02')->allocatedCount = 150;
    $state->seller('SIM-SELLER-02')->allocatedValue = 45000.0;
    $r->assert($state->seller('SIM-SELLER-03')->hasNeverBeenAllocated(), 'seller 03 has never been allocated');

    $demands = $C::demandStream(30, 99, ['REGION-A'], [100.0]);

    foreach ([new \Twiza\Allocation\Simulation\Policy\LeastServedPolicy(),
              new \Twiza\Allocation\Simulation\Policy\ValueDeficitPolicy(),
              new \Twiza\Allocation\Simulation\Policy\LexicographicSolidarityPolicy()] as $policy) {
        $engine = new \Twiza\Allocation\Simulation\SimulationEngine('T643');
        $run = $engine->run($demands, $policy, $state->copy());
        $r->assertSame('SIM-SELLER-03', $run['decisions'][0]->selectedSeller,
            $policy->id() . ' gives the very first opportunity to the seller with none');
    }

    /* THE CONTROL DOES NOT. That is the finding, not a defect. */
    $engine = new \Twiza\Allocation\Simulation\SimulationEngine('T643c');
    $ctrl = $engine->run($demands, new \Twiza\Allocation\Simulation\Policy\NaiveBestPerformancePolicy(), $state->copy());
    $newcomerWins = 0;

    foreach ($ctrl['decisions'] as $d) {
        if ($d->selectedSeller === 'SIM-SELLER-03') {
            ++$newcomerWins;
        }
    }

    $r->assertSame(0, $newcomerWins,
        'while the performance-only control never reaches the newcomer at all');

    /* ── SCENARIO N — STARVATION IS DETECTED, not assumed away. ── */
    $metrics = \Twiza\Allocation\Simulation\SimulationMetrics::compute(
        $ctrl['decisions'], $state->copy(), $state);
    $r->assert($metrics['starvation'], 'the control starves somebody, and the metric says so');

    $fair = new \Twiza\Allocation\Simulation\SimulationEngine('T643f');
    $fairState = $state->copy();
    $fairRun = $fair->run($demands, new \Twiza\Allocation\Simulation\Policy\LeastServedPolicy(), $fairState);
    $fairMetrics = \Twiza\Allocation\Simulation\SimulationMetrics::compute(
        $fairRun['decisions'], $fairState, $state);
    $r->assert(!$fairMetrics['starvation'], 'and least-served starves nobody');
    $r->assertSame(0, $fairMetrics['zero_opportunity_sellers'], 'zero sellers left with nothing');

    /* ── SCENARIO C — LOCALITY, measured rather than assumed. ── */
    $geo = $C::uniformWorld(2);
    $geo->seller('SIM-SELLER-02')->region = 'REGION-B';
    $localDemands = $C::demandStream(20, 5, ['REGION-B'], [100.0]);

    $withLocality = new \Twiza\Allocation\Simulation\SimulationEngine('T643l');
    $runL = $withLocality->run($localDemands,
        new \Twiza\Allocation\Simulation\Policy\LexicographicSolidarityPolicy(0.5, 0.1, 0.1, null, true),
        $geo->copy());
    $mL = \Twiza\Allocation\Simulation\SimulationMetrics::compute($runL['decisions'], $geo->copy(), $geo);

    $without = new \Twiza\Allocation\Simulation\SimulationEngine('T643n');
    $runN = $without->run($localDemands,
        new \Twiza\Allocation\Simulation\Policy\LexicographicSolidarityPolicy(0.5, 0.1, 0.1, null, false),
        $geo->copy());
    $mN = \Twiza\Allocation\Simulation\SimulationMetrics::compute($runN['decisions'], $geo->copy(), $geo);

    $r->assert($mL['local_allocation_ratio'] > $mN['local_allocation_ratio'],
        'switching the locality tier on raises the local ratio ('
        . $mL['local_allocation_ratio'] . '% vs ' . $mN['local_allocation_ratio'] . '%)');

    /* ── SCENARIO M — AN EXACT TIE RESOLVES DETERMINISTICALLY AND SAYS SO. ── */
    $tied = $C::uniformWorld(3);
    $tieDemands = $C::demandStream(1, 1, ['REGION-A'], [100.0]);
    $tieEngine = new \Twiza\Allocation\Simulation\SimulationEngine('T643t');
    $tieRun = $tieEngine->run($tieDemands, new \Twiza\Allocation\Simulation\Policy\LeastServedPolicy(), $tied->copy());
    $d = $tieRun['decisions'][0];
    $r->assertSame('SIM-SELLER-01', $d->selectedSeller, 'a three-way tie goes to the lowest id');
    $r->assertSame('lowest_seller_id', $d->tieBreakReason, 'and the record says WHY it was a tie-break');
});

$r->test('644. Opportunity fairness and VALUE fairness are different numbers',
function (TestRunner $r) {
    $M = \Twiza\Allocation\Simulation\SimulationMetrics::class;

    /* Jain: bounded 1/n … 1, and DEFINED at the small n TWIZA actually has —
       which is why it carries the comparison and Gini does not. */
    $r->assertSame(1.0, $M::jain([5, 5, 5, 5]), 'perfect equality is 1');
    $r->assertSame(0.25, $M::jain([10, 0, 0, 0]), 'one taker among four is 1/n');
    $r->assertSame(1.0, $M::jain([0, 0, 0]), 'nobody served reads as equal — which is why it is never read alone');
    $r->assert($M::jain([5, 4, 6, 5]) > $M::jain([9, 1, 8, 2]), 'and it orders distributions sensibly');

    /* Gini: reported, but undefined below two and unstable below five. */
    $r->assertSame(0.0, $M::gini([7]), 'Gini of one seller is meaningless and returns 0');
    $r->assert($M::gini([10, 0, 0, 0]) > $M::gini([3, 2, 3, 2]), 'it still orders correctly when it is defined');

    /* ── SCENARIO E/F — COUNT AND VALUE DIVERGE, and a policy can be good at
          one while being bad at the other. This is the tension the owner
          asked to see EXPOSED rather than averaged away. ── */
    $C = \Twiza\Allocation\Simulation\ScenarioCatalogue::class;
    $state = $C::uniformWorld(4);
    $demands = $C::demandStream(80, 31337, ['REGION-A'], [50.0, 50.0, 50.0, 4000.0]);

    $byCount = new \Twiza\Allocation\Simulation\SimulationEngine('T644a');
    $sc = $state->copy();
    $runC = $byCount->run($demands, new \Twiza\Allocation\Simulation\Policy\LeastServedPolicy(), $sc);
    $mc = $M::compute($runC['decisions'], $sc, $state);

    $byValue = new \Twiza\Allocation\Simulation\SimulationEngine('T644b');
    $sv = $state->copy();
    $runV = $byValue->run($demands, new \Twiza\Allocation\Simulation\Policy\ValueDeficitPolicy(null, true), $sv);
    $mv = $M::compute($runV['decisions'], $sv, $state);

    $r->assert($mc['jain_opportunity'] >= $mv['jain_opportunity'],
        'the count policy is at least as fair on OPPORTUNITY ('
        . $mc['jain_opportunity'] . ' vs ' . $mv['jain_opportunity'] . ')');
    $r->assert($mv['jain_value'] > $mc['jain_value'],
        'and the value policy is fairer on VALUE ('
        . $mv['jain_value'] . ' vs ' . $mc['jain_value'] . ')');

    $r->assert($mc['jain_opportunity'] !== $mc['jain_value'],
        'the two fairness questions genuinely have different answers');
});

$r->test('645. Every decision explains itself, including the ones nobody won',
function (TestRunner $r) {
    $C = \Twiza\Allocation\Simulation\ScenarioCatalogue::class;
    $state = $C::uniformWorld(3);

    /* One eligible, one not verified, one with a suspended offer — so a
       single decision carries a winner and two DIFFERENT exclusion reasons. */
    $state->seller('SIM-SELLER-02')->verificationStatus = 'unverified';

    foreach ($state->offersForProduct($C::PRODUCT) as $o) {
        if ($o->sellerId === 'SIM-SELLER-03') {
            $o->status = 'suspended';
        }
    }

    $demands = $C::demandStream(1, 3, ['REGION-A'], [250.0]);
    $engine = new \Twiza\Allocation\Simulation\SimulationEngine('T645');
    $policy = new \Twiza\Allocation\Simulation\Policy\LexicographicSolidarityPolicy();
    $run = $engine->run($demands, $policy, $state);
    $d = $run['decisions'][0];

    $r->assertSame('T645', $d->runId, 'the record carries its run');
    $r->assertSame('SIM-DEMAND-000001', $d->demandId, 'and its demand');
    $r->assertSame($policy->id(), $d->policyId, 'and the policy');
    $r->assertSame($policy->version(), $d->policyVersion, 'and the POLICY VERSION');
    $r->assertSame($policy->parameters(), $d->parameters, 'and the parameters that applied');
    $r->assertSame(\Twiza\Solidarity\Domain\Offer\OfferSupplyEligibility::VERSION,
        $d->eligibilityPolicyVersion, 'and the eligibility policy version');
    $r->assertSame(0, $d->at, 'and the SIMULATION timestamp');

    $r->assertSame(3, count($d->candidates), 'all three candidates were considered');
    $r->assertSame(['SIM-SELLER-01'], $d->eligibleSellers(), 'one was eligible');
    $r->assertSame(2, count($d->exclusions()), 'and two were excluded');

    $reasons = [];

    foreach ($d->exclusions() as $e) {
        $reasons[$e['seller']] = $e['reason'];
    }

    $r->assertSame('cooperative_not_verified', $reasons['SIM-SELLER-02'], 'each with its OWN reason');
    $r->assertSame('offer_not_approved', $reasons['SIM-SELLER-03'], 'not a generic one');
    $r->assertSame('SIM-SELLER-01', $d->selectedSeller, 'the eligible one won');
    $r->assert($d->selectionReason !== '', 'and the selection carries a reason, not only a score');

    /* THE SENTENCE A SELLER COULD BE SHOWN. */
    $line = $d->explain();
    $r->assert(strpos($line, 'SIM-SELLER-01') !== false, 'the explanation names the winner');
    $r->assert(strpos($line, 'SIM-SELLER-02=cooperative_not_verified') !== false,
        'and names each loser WITH its reason');
    $r->assert(strpos($line, $policy->version()) !== false, 'and the policy version');

    /* AND WHEN NOBODY CAN SERVE, THAT IS ALSO EXPLAINED. */
    $none = $C::uniformWorld(1);
    $none->seller('SIM-SELLER-01')->active = 0;
    $e2 = new \Twiza\Allocation\Simulation\SimulationEngine('T645b');
    $run2 = $e2->run($demands, $policy, $none);
    $d2 = $run2['decisions'][0];
    $r->assertSame(null, $d2->selectedSeller, 'no seller was chosen');
    $r->assert(strpos($d2->explain(), 'no eligible seller') !== false,
        'and the record says so rather than being silently absent');
});

$r->test('646. The three invariants mutation proved were NOT covered',
function (TestRunner $r) {
    /* ┌──────────────────────────────────────────────────────────────────┐
       │  WRITTEN BECAUSE THREE MUTATIONS SURVIVED.                       │
       │                                                                  │
       │  Every assertion above passed while: made-to-order capacity was  │
       │  merged with physical stock, the newcomer tier was deleted, and   │
       │  the lexicographic tie-break was neutralised. Each was invisible  │
       │  because the FIXTURE never distinguished the two branches.        │
       └──────────────────────────────────────────────────────────────────┘ */
    $C = \Twiza\Allocation\Simulation\ScenarioCatalogue::class;
    $M = \Twiza\Solidarity\Domain\Offer\SupplyMode::class;

    /* ── M3. ADR-091, ISOLATED. A made-to-order offer that ALSO carries
          physical stock must still be limited by capacity alone. Every
          earlier case had stock = 0, so adding the two together changed
          nothing and the mutation lived. ── */
    $both = $C::approvedOffer('SIM-SELLER-01', $M::MADE_TO_ORDER, 500, 2);
    $r->assertSame(500, $both->physicalStock, 'the offer really does hold stock');
    $r->assertSame(2, $both->remainingCapacity(), 'and a much smaller capacity');
    $r->assert($both->canServe(2)['ok'], 'it serves up to its CAPACITY');
    $r->assert(!$both->canServe(3)['ok'], 'and refuses beyond it, though 500 units sit there');
    $r->assertSame('insufficient_capacity', $both->canServe(3)['reason'],
        'the refusal is capacity, never stock — the two are never summed');

    $both->commit(2);
    $r->assertSame(0, $both->remainingCapacity(), 'capacity is spent');
    $r->assertSame(500, $both->physicalStock, 'and the stock is UNTOUCHED — it was never the constraint');

    /* The mirror: a stock-backed offer with huge declared capacity is still
       limited by stock. Capacity never becomes sellable units. */
    $mirror = $C::approvedOffer('SIM-SELLER-02', $M::CONSIGNMENT, 2, 500);
    $r->assert($mirror->canServe(2)['ok'], 'a stock offer serves its stock');
    $r->assert(!$mirror->canServe(3)['ok'], 'and refuses beyond it despite 500 capacity');
    $r->assertSame('insufficient_stock', $mirror->canServe(3)['reason'], 'as stock, not capacity');

    /* ── M5. THE NEWCOMER TIER, ISOLATED. Two sellers with IDENTICAL
          deficit, identical reliability, identical workload, identical
          region — differing only in whether they have ever been allocated.
          Earlier the newcomer also had the largest deficit, so deleting the
          tier changed no outcome. ── */
    $state = new \Twiza\Allocation\Simulation\Domain\SimulationState(
        new \Twiza\Allocation\Simulation\Domain\SimulationClock(0));
    $state->addProduct($C::PRODUCT, true);

    $veteran = $C::approvedSeller('SIM-SELLER-01', 'REGION-A');
    $veteran->allocatedCount = 3;
    $veteran->allocatedValue = 0.0;          /* zero VALUE — so the deficit tier ties */
    $veteran->completionRatio = 1.0;
    $state->addSeller($veteran);
    $state->addOffer($C::approvedOffer('SIM-SELLER-01'));

    $newcomer = $C::approvedSeller('SIM-SELLER-02', 'REGION-A');
    $newcomer->allocatedValue = 0.0;
    $newcomer->completionRatio = 1.0;
    $state->addSeller($newcomer);
    $state->addOffer($C::approvedOffer('SIM-SELLER-02'));

    $r->assertSame(0.0, $veteran->allocatedValue, 'both have received the same VALUE');
    $r->assertSame(0.0, $newcomer->allocatedValue, 'so the deficit tier cannot separate them');
    $r->assert(!$veteran->hasNeverBeenAllocated(), 'but one has been allocated before');
    $r->assert($newcomer->hasNeverBeenAllocated(), 'and one never has');

    /* Seller 01 sorts first on id, so if the newcomer tier is gone the
       tie-break hands it to 01. Only the newcomer tier can produce 02. */
    $one = $C::demandStream(1, 2, ['REGION-A'], [100.0]);
    $engine = new \Twiza\Allocation\Simulation\SimulationEngine('T646');
    $run = $engine->run($one, new \Twiza\Allocation\Simulation\Policy\LexicographicSolidarityPolicy(), $state->copy());
    $r->assertSame('SIM-SELLER-02', $run['decisions'][0]->selectedSeller,
        'the newcomer wins on the newcomer tier ALONE, against the lower id');

    /* ── M8. THE LEXICOGRAPHIC TIE-BREAK, ISOLATED. Three sellers identical
          in every tier. `usort` is not stable, so without the final strcmp
          the winner is an implementation detail. ── */
    $tied = new \Twiza\Allocation\Simulation\Domain\SimulationState(
        new \Twiza\Allocation\Simulation\Domain\SimulationClock(0));
    $tied->addProduct($C::PRODUCT, true);

    foreach (['SIM-SELLER-07', 'SIM-SELLER-03', 'SIM-SELLER-05'] as $id) {
        $s = $C::approvedSeller($id, 'REGION-A');
        $s->completionRatio = 0.9;
        $tied->addSeller($s);
        $tied->addOffer($C::approvedOffer($id));
    }

    $e2 = new \Twiza\Allocation\Simulation\SimulationEngine('T646b');
    $run2 = $e2->run($one, new \Twiza\Allocation\Simulation\Policy\LexicographicSolidarityPolicy(), $tied->copy());
    $d = $run2['decisions'][0];
    $r->assertSame('SIM-SELLER-03', $d->selectedSeller,
        'a total tie goes to the lowest id, whatever order the sellers were added in');
    $r->assertSame('lowest_seller_id', $d->tieBreakReason, 'and the record names the tie-break');

    /* Repeat with the SAME sellers added in a different order: a stable
       answer here is what "deterministic" actually means. */
    $tied2 = new \Twiza\Allocation\Simulation\Domain\SimulationState(
        new \Twiza\Allocation\Simulation\Domain\SimulationClock(0));
    $tied2->addProduct($C::PRODUCT, true);

    foreach (['SIM-SELLER-05', 'SIM-SELLER-07', 'SIM-SELLER-03'] as $id) {
        $s = $C::approvedSeller($id, 'REGION-A');
        $s->completionRatio = 0.9;
        $tied2->addSeller($s);
        $tied2->addOffer($C::approvedOffer($id));
    }

    $e3 = new \Twiza\Allocation\Simulation\SimulationEngine('T646c');
    $run3 = $e3->run($one, new \Twiza\Allocation\Simulation\Policy\LexicographicSolidarityPolicy(), $tied2->copy());
    $r->assertSame('SIM-SELLER-03', $run3['decisions'][0]->selectedSeller,
        'insertion order changes nothing — the comparator is total');
});

/* ══════════════ P17-B — the real allocation opportunity record ══════════════ */

$r->test('647. OBSERVING IS NOT ASSIGNING, and the code cannot express the second',
function (TestRunner $r) use ($moduleDir) {
    /* ┌──────────────────────────────────────────────────────────────────┐
       │  P17-B RECORDS THAT A DEMAND EXISTED AND WHO COULD HAVE SERVED   │
       │  IT. Nobody was chosen, and no column, method or mode says       │
       │  otherwise (ADR-226).                                            │
       └──────────────────────────────────────────────────────────────────┘ */
    $M = \Twiza\Allocation\Domain\Allocation\ObservationMode::class;

    $r->assertSame(['off', 'observe'], $M::all(), 'two modes, and neither allocates');
    $r->assertSame($M::OFF, $M::normalise('automatic'), 'an unknown mode falls back to OFF');
    $r->assertSame($M::OFF, $M::normalise(null), 'and so does an absent one');
    $r->assert(!$M::writesRecords($M::OFF), 'off writes nothing');
    $r->assert($M::writesRecords($M::OBSERVE), 'observe writes records');

    /* THE LIST THAT MUST STAY EMPTY. Adding `automatic` means deleting an
       assertion that says why you should not. */
    $r->assertSame([], $M::operationalModes(),
        'there is NO mode in which this module chooses a seller for a real order');

    /* No column anywhere in the three tables implies an assignment. */
    /* ADR-343 — the observation tables are twizaallocation's. */
    $sql = strip_sql_comments((string) file_get_contents(twiza_allocation_dir() . '/sql/install.sql'));
    $block = substr($sql, (int) strpos($sql, 'ts_allocation_opportunity'));

    foreach (['`assigned_seller', '`assigned_id_ts_cooperative', '`selected_seller',
              '`winner', '`allocated_to'] as $forbidden) {
        $r->assert(strpos($block, $forbidden) === false,
            'no column named ' . $forbidden . ' exists');
    }

    /* The one column that names a cooperative on the shadow table says, in its
       own name, that it selected nobody. */
    $r->assert(strpos($block, '`would_select_id_ts_cooperative`') !== false,
        'the shadow column is named `would_select_…`, which cannot be misread');

    /* And the repository has no method that records a decision. */
    $repo = strip_php_comments((string) file_get_contents(
        twiza_allocation_dir() . '/src/Infrastructure/Persistence/AllocationOpportunityRepository.php'));

    foreach (['function assign', 'function select', 'function allocate', 'function decide',
              'function delete', 'function save'] as $forbidden) {
        $r->assert(strpos($repo, $forbidden) === false,
            'the repository has no ' . $forbidden . '()');
    }
});

$r->test('648. The observer reuses the canonical rule and records every exclusion',
function (TestRunner $r) use ($moduleDir) {
    $observer = strip_php_comments((string) file_get_contents(
        twiza_allocation_dir() . '/src/Application/Allocation/AllocationOpportunityObserver.php'));

    /* CANONICAL ELIGIBILITY, NOT A COPY (ADR-212). */
    $r->assert(strpos($observer, 'OfferSupplyEligibility::decide(') !== false,
        'the observer asks the canonical rule');
    $r->assert(strpos($observer, 'OfferSupplyEligibility::VERSION') !== false,
        'and records which version answered');

    /* It must not restate the conjunction the rule already owns. */
    $discovery = php_method_body($observer, 'discoverCandidates');

    foreach (['CooperativeStatus::APPROVED', 'VerificationStatus::VERIFIED',
              'OfferStatus::APPROVED', 'OfferEligibility::ELIGIBLE'] as $restated) {
        $r->assert(strpos($discovery, $restated) === false,
            'candidate discovery never restates ' . $restated);
    }

    /* AN INELIGIBLE CANDIDATE IS RETAINED, NOT DROPPED. A record that lists
       only the winners cannot answer "why not me". */
    $r->assert(strpos($discovery, 'CandidateOutcome::NOT_ELIGIBLE') !== false,
        'an ineligible candidate gets an outcome rather than a `continue`');
    $r->assert(preg_match('/if\s*\(\s*!\s*\$verdict\[[\'"]eligible[\'"]\]\s*\)\s*\{\s*continue/', $discovery) !== 1,
        'and is never skipped before being recorded');

    /* GEOGRAPHY IS NEVER INVENTED. */
    $geo = php_method_body($observer, 'customerGeography');

    foreach (['city', 'Region::', 'geo_city', 'geo_province', 'levenshtein', 'similar_text'] as $fabrication) {
        $r->assert(stripos($geo, $fabrication) === false,
            'no region is inferred from ' . $fabrication);
    }

    /* NO PII. The opportunity is a research record, not a second customer table. */
    /* ADR-343 — the observation tables are twizaallocation's. */
    $sql = strip_sql_comments((string) file_get_contents(twiza_allocation_dir() . '/sql/install.sql'));
    $block = substr($sql, (int) strpos($sql, 'ts_allocation_opportunity'));
    $block = substr($block, 0, (int) strpos($block, 'ts_allocation_candidate'));

    foreach (['firstname', 'lastname', 'email', 'phone', 'address1', 'address2',
              '`city`', 'id_customer'] as $pii) {
        $r->assert(stripos($block, $pii) === false,
            'the opportunity table carries no ' . $pii);
    }
});

$r->test('649. The observer cannot break a checkout, and cannot touch the shop',
function (TestRunner $r) use ($moduleDir) {
    /* ┌──────────────────────────────────────────────────────────────────┐
       │  A RESEARCH RECORD IS NOT WORTH ONE BROKEN ORDER (ADR-228).      │
       └──────────────────────────────────────────────────────────────────┘ */
    /* ADR-343 — the observation is twizaallocation's own validate hook. It
       sees every order, in its OWN try/catch, and it runs BEFORE
       twizasolidarity's, which reserves stock the observer measures. */
    $main = strip_php_comments((string) file_get_contents(twiza_allocation_dir() . '/twizaallocation.php'));
    $hook = php_method_body($main, 'hookActionValidateOrder');
    $obsAt = strpos($hook, 'AllocationOpportunityObserver');
    $r->assert($obsAt !== false && strpos($hook, 'catch (\Throwable') > $obsAt, 'the validate hook observes');
    $r->assert(strpos($hook, 'return') === false && strpos($main, '&& $this->orderHooks()') !== false
        && strpos(php_method_body($main, 'orderHooks'), '$this->updatePosition($idHook, false, $corePosition)') !== false,
        'and it observes every order, positioned before twizasolidarity on the hook');
    $core = strip_php_comments((string) file_get_contents($moduleDir . '/twizasolidarity.php'));
    $r->assert(strpos(php_method_body($core, 'hookActionValidateOrder'), 'AllocationOpportunityObserver') === false,
        'and twizasolidarity no longer observes it itself');

    foreach (['AllocationOpportunityObserver', 'AllocationOutcomeObserver'] as $class) {
        $file = twiza_allocation_dir() . '/src/Application/Allocation/' . $class . '.php';
        $code = strip_php_comments((string) file_get_contents($file));

        /* NO OPERATIONAL WRITE. Not stock, not orders, not reservations.

           READING the ledger is legitimate and necessary — sellable stock is
           `SUM(quantity_delta)` and there is no other honest way to ask. The
           invariant is that nothing here WRITES, so the check is on the verbs
           rather than on the table names, which is the difference between a
           reader and a participant. */
        foreach (['stock_available', 'ReservationService', 'sale_out',
                  'FulfillmentPlanningService', 'validateOrder', 'new Order', 'new Cart',
                  "insert('orders'", "update('orders'", "insert('product'", "update('product'",
                  "insert('ts_stock_movement'", "update('ts_stock_movement'",
                  "insert('ts_stock_batch'", "update('ts_stock_batch'"] as $write) {
            $r->assert(strpos($code, $write) === false,
                $class . ' never touches ' . $write);
        }

        /* And no write statement of any shape reaches an operational table. */
        $r->assert(preg_match('/(INSERT INTO|UPDATE|DELETE FROM)[^;]{0,120}'
            . '(ts_stock_movement|ts_stock_batch|ts_stock_reservation|orders|order_detail|product)`/i',
            $code) !== 1, $class . ' issues no write against an operational table');

        /* IT CANNOT THROW OUT. Every public entry point catches. */
        $r->assert(substr_count($code, 'catch (\Throwable') >= 1,
            $class . ' catches Throwable');
        $r->assert(strpos($code, 'throw ') === false,
            $class . ' throws nothing at its caller');

        /* AND IT NEVER VETOES. The quickorder bridge treats a non-empty
           string return as a refusal; an observer must not be able to
           produce one. */
        $r->assert(strpos($code, 'return $this->t(') === false,
            $class . ' returns no customer-facing refusal string');
    }

    /* AND IT NEVER *SELECTS* PII EITHER.

       Not storing a customer name is not the same as not asking for one:
       a query that selects it has already put it in memory, in a log, and
       one careless column away from the table. A mutation that added
       firstname, lastname and phone to the geography query passed every
       other assertion in this suite. */
    foreach (['AllocationOpportunityObserver', 'AllocationOutcomeObserver'] as $class) {
        $code = strip_php_comments((string) file_get_contents(
            twiza_allocation_dir() . '/src/Application/Allocation/' . $class . '.php'));

        foreach (['firstname', 'lastname', '`email`', '`phone`', 'phone_mobile',
                  'address1', 'address2', '`city`', 'dni', 'vat_number'] as $pii) {
            $r->assert(stripos($code, $pii) === false,
                $class . ' never even SELECTS ' . $pii);
        }
    }

    /* The status hook is wrapped too. */
    $statusHook = php_method_body((string) file_get_contents(twiza_allocation_dir() . '/twizaallocation.php'), 'hookActionOrderStatusPostUpdate');
    $r->assert(strpos($statusHook, 'catch (\Throwable') !== false,
        'the order-status hook cannot fail an order state change');
});

/**
 * A database that answers scripted rows and REMEMBERS EVERY ROW IT WAS ASKED
 * TO WRITE — because P17-B's invariants are about what reaches MySQL, and six
 * mutations survived a suite that only read the source.
 */
final class P17BScriptedDb extends Db
{
    /** @var array<int, array<string, mixed>> */
    public $rows = [];

    /** @var array<int, array<string, mixed>> */
    public $orderLines = [];

    /** @var array<int, array<string, mixed>> */
    public $addresses = [];

    /** @var array<int, array<string, mixed>> existing opportunities, for idempotency */
    public $opportunities = [];

    /** @var mixed */
    public $scalar = 0;

    /** @var string[] */
    public $seen = [];

    /** @var array<int, array{table: string, data: array<string, mixed>, null_values: bool}> */
    public $written = [];

    /** @var int */
    public $nextId = 1;

    public function __construct(array $rows = [])
    {
        $this->rows = $rows;
    }

    /**
     * Routed by what the SQL is ASKING FOR, not by call order.
     *
     * A queue broke the moment `tableExists()` was added ahead of the
     * first real query — the double answered the wrong question and the
     * test blamed the observer. Routing on the statement keeps the double
     * honest when the code around it changes.
     */
    public function executeS($sql, $array = true, $useCache = true)
    {
        $sql = (string) $sql;
        $this->seen[] = $sql;

        if (stripos($sql, 'SHOW TABLES') !== false) {
            return [['t' => 'present']];
        }

        if (stripos($sql, 'order_detail') !== false && stripos($sql, 'product_quantity') !== false) {
            return $this->orderLines;
        }

        if (stripos($sql, 'address') !== false) {
            return $this->addresses;
        }

        /* Checked BEFORE the offer route, because `ts_cooperative_capability`
           and `ts_cooperative_product_offer` both begin `ts_cooperative` and a
           looser order sent the capability query to the wrong answer — which
           made a non-delegable refusal look like an ordinary default refusal,
           and quietly stopped the test exercising the guard it names. */
        if (stripos($sql, 'ts_cooperative_capability') !== false) {
            return $this->rows;
        }

        if (stripos($sql, 'ts_cooperative_product_offer') !== false) {
            return $this->rows;
        }

        if (stripos($sql, 'ts_allocation_candidate') !== false) {
            return [['n' => 0, 's' => 0]];
        }

        if (stripos($sql, 'ts_allocation_opportunity') !== false) {
            return $this->opportunities;
        }

        return [];
    }

    public function getRow($sql, $useCache = true)
    {
        $this->seen[] = (string) $sql;

        return $this->rows === [] ? false : $this->rows[0];
    }

    public function getValue($sql, $useCache = true)
    {
        $this->seen[] = (string) $sql;

        return $this->scalar;
    }

    public function insert($table, $data, $nullValues = false, $useCache = true, $type = 0, $addPrefix = true)
    {
        $this->written[] = ['table' => (string) $table, 'data' => $data, 'null_values' => (bool) $nullValues];
        $this->seen[] = 'INSERT ' . $table;

        return true;
    }

    public function update($table, $data, $where = '', $limit = 0, $nullValues = false, $useCache = true, $addPrefix = true)
    {
        $this->written[] = ['table' => (string) $table, 'data' => $data, 'null_values' => (bool) $nullValues];
        $this->seen[] = 'UPDATE ' . $table;

        return true;
    }

    public function execute($sql, $useCache = true)
    {
        $this->seen[] = (string) $sql;

        return true;
    }

    public function Insert_ID()
    {
        return $this->nextId++;
    }

    public function Affected_Rows()
    {
        return 1;
    }

    /** Every row written to one table. */
    public function writesTo(string $table): array
    {
        $out = [];

        foreach ($this->written as $w) {
            if ($w['table'] === $table) {
                $out[] = $w['data'];
            }
        }

        return $out;
    }
}

$r->test('650. Behaviour, not shape: what the observer actually writes',
function (TestRunner $r) {
    /* ┌──────────────────────────────────────────────────────────────────┐
       │  WRITTEN BECAUSE SIX MUTATIONS SURVIVED.                          │
       │                                                                  │
       │  Marking every candidate eligible, letting a replay duplicate an │
       │  opportunity, renaming the shadow column to `assigned_seller`,   │
       │  giving the observer an `assignSeller()`, narrowing the catch,   │
       │  and copying a city into the postcode — all six left the source  │
       │  looking exactly right. The same lesson as topics 620, 624, 636  │
       │  and 637, arriving once more.                                    │
       └──────────────────────────────────────────────────────────────────┘ */
    $Obs = \Twiza\Allocation\Application\Allocation\AllocationOpportunityObserver::class;
    $Repo = \Twiza\Allocation\Infrastructure\Persistence\AllocationOpportunityRepository::class;
    $Canon = \Twiza\Solidarity\Domain\Offer\OfferSupplyEligibility::class;

    /* One approved+verified offer and one whose cooperative is unverified. */
    $offers = [
        ['id_ts_cooperative_product_offer' => 11, 'id_ts_cooperative' => 101,
            'offer_active' => 1, 'offer_status' => 'approved', 'offer_eligibility_status' => 'eligible',
            'purchase_price' => '40.000000', 'default_supply_mode' => 'made_to_order',
            'minimum_quantity' => 1, 'maximum_quantity' => null,
            'preparation_days_min' => 1, 'preparation_days_max' => 3,
            'production_capacity_quantity' => 50, 'production_capacity_period' => 'month',
            'cooperative_active' => 1, 'cooperative_status' => 'approved',
            'cooperative_verification_status' => 'verified', 'seller_region' => 6,
            'product_found' => 1, 'product_active' => 1],
        ['id_ts_cooperative_product_offer' => 12, 'id_ts_cooperative' => 102,
            'offer_active' => 1, 'offer_status' => 'approved', 'offer_eligibility_status' => 'eligible',
            'purchase_price' => '55.000000', 'default_supply_mode' => 'made_to_order',
            'minimum_quantity' => 1, 'maximum_quantity' => null,
            'preparation_days_min' => 1, 'preparation_days_max' => 3,
            'production_capacity_quantity' => 50, 'production_capacity_period' => 'month',
            'cooperative_active' => 1, 'cooperative_status' => 'approved',
            'cooperative_verification_status' => 'unverified', 'seller_region' => 7,
            'product_found' => 1, 'product_active' => 1],
    ];

    $db = new P17BScriptedDb($offers);
    $observer = new $Obs($db, null, null, null, null, new \Twiza\Solidarity\Infrastructure\Allocation\CoreAllocationInputs($db));
    $candidates = $observer->discoverCandidates(1253, 0, 1, null);

    $r->assertSame(2, count($candidates), 'both offers were considered');

    $byCoop = [];

    foreach ($candidates as $c) {
        $byCoop[(int) $c['id_ts_cooperative']] = $c;
    }

    /* M2 — THE VERDICT IS THE CANONICAL RULE'S, NOT A CONSTANT. */
    /* Stored as 1/0, because that is what reaches a TINYINT column. */
    $r->assertSame(1, (int) $byCoop[101]['is_eligible'], 'the verified cooperative is eligible');
    $r->assertSame(0, (int) $byCoop[102]['is_eligible'], 'and the unverified one is NOT');
    $r->assertSame($Canon::REASON_COOPERATIVE_NOT_VERIFIED, $byCoop[102]['eligibility_reason'],
        'carrying the production reason verbatim');
    $r->assertSame('not_eligible', $byCoop[102]['outcome'], 'and an outcome, so it is RETAINED');
    $r->assertSame('', (string) $byCoop[101]['eligibility_reason'],
        'an eligible candidate carries no exclusion reason');

    /* M8 — THE SNAPSHOT IS THE OFFER'S FACTS, and nothing customer-shaped. */
    $r->assertSame('40.000000', $byCoop[101]['snapshot_purchase_price'], 'the price is snapshotted');
    $r->assertSame('made_to_order', $byCoop[101]['snapshot_supply_mode'], 'and the supply mode');

    foreach ($candidates as $c) {
        foreach (array_keys($c) as $key) {
            /* WORD-BOUNDED. `capacity` contains `city`, and the first
               version of this check reported the production-capacity
               snapshot as customer data — the same substring trap as
               `addCandidate` containing `date(`. */
            $r->assert(preg_match('/(?<![a-z])(name|email|phone|street|address|city)(?![a-z])/i', $key) !== 1,
                'no candidate field is customer-shaped: ' . $key);
        }
    }

    /* M3 — IDEMPOTENCY IS BEHAVIOURAL. A second record() with the same key
       must write nothing, and the double remembers whether it did. */
    $existing = new P17BScriptedDb([]);
    $existing->opportunities = [['id_ts_allocation_opportunity' => 7, 'operation_key' => 'k1']];
    $repo = new $Repo($existing);
    $id = $repo->record(['operation_key' => 'k1', 'source_type' => 'order_line',
        'id_product' => 1253, 'observation_mode' => 'observe',
        'observation_policy_version' => 'v', 'eligibility_policy_version' => 'e',
        'integration_version' => 'i'], [['id_ts_cooperative' => 1,
            'id_ts_cooperative_product_offer' => 1, 'outcome' => 'serveable']]);

    $r->assertSame(0, $id, 'a duplicate operation key records nothing');
    $r->assertSame([], $existing->writesTo('ts_allocation_opportunity'),
        'and no opportunity row reached the database');
    $r->assertSame([], $existing->writesTo('ts_allocation_candidate'),
        'and no candidate row either');

    /* M4 — THE SHADOW COLUMN NAMES ITSELF HONESTLY. */
    $shadowDb = new P17BScriptedDb([]);
    $shadowRepo = new $Repo($shadowDb);
    $shadowRepo->addShadow(7, ['policy_id' => 'A', 'policy_version' => 'V1',
        'would_select_id_ts_cooperative' => 42, 'outcome' => 'selected']);
    $written = $shadowDb->writesTo('ts_allocation_shadow');
    $r->assertSame(1, count($written), 'one shadow row was written');
    $r->assert(array_key_exists('would_select_id_ts_cooperative', $written[0]),
        'and the column says it would SELECT, not that it assigned');

    foreach (array_keys($written[0]) as $column) {
        $r->assert(preg_match('/^assigned|^selected_seller|^allocated_to|^winner/', $column) !== 1,
            'no shadow column claims an assignment: ' . $column);
    }

    /* M5 — NO CLASS IN THE ALLOCATION NAMESPACE CAN BE ASKED TO ASSIGN. */
    foreach ([$Obs, \Twiza\Allocation\Application\Allocation\AllocationOutcomeObserver::class, $Repo] as $class) {
        foreach (get_class_methods($class) as $method) {
            $r->assert(preg_match('/^(assign|allocate|select|choose|decide)/i', $method) !== 1,
                $class . ' has no method named ' . $method);
        }
    }

    /* M7 — EVERY PUBLIC ENTRY POINT CATCHES Throwable, not a narrower type. */
    $moduleDir = twiza_solidarity_dir();

    foreach (['AllocationOpportunityObserver' => ['observeOrder', 'observeLine'],
              'AllocationOutcomeObserver' => ['observeStateChange']] as $class => $methods) {
        $code = strip_php_comments((string) file_get_contents(
            twiza_allocation_dir() . '/src/Application/Allocation/' . $class . '.php'));

        foreach ($methods as $method) {
            $body = php_method_body($code, $method);

            if (strpos($body, 'catch') === false) {
                continue;
            }

            $r->assert(strpos($body, 'catch (\Throwable') !== false,
                $class . '::' . $method . '() catches Throwable, not a narrower type');
        }
    }
    /* ── M16 — THE MODE IS THE GATE, and it is behavioural. Setting our own
          configuration key and restoring it is the only way to prove that a
          switched-off observer writes nothing, because the guard is a
          runtime read rather than a shape. ── */
    $key = \Twiza\Allocation\Application\Allocation\AllocationOpportunityObserver::CFG_MODE;
    $restore = \Configuration::get($key);

    \Configuration::updateValue($key, \Twiza\Allocation\Domain\Allocation\ObservationMode::OFF);
    $offDb = new P17BScriptedDb($offers);
    $offDb->orderLines = [['id_order_detail' => 1, 'product_id' => 1253, 'product_attribute_id' => 0,
        'product_quantity' => 1, 'total_price_tax_excl' => '10.000000']];
    $offResult = (new $Obs($offDb, null, null, null, null, new \Twiza\Solidarity\Infrastructure\Allocation\CoreAllocationInputs($offDb)))->observeOrder(1406);

    $r->assertSame(0, (int) $offResult['observed'], 'a switched-off observer observes nothing');
    $r->assertSame('observation_off', $offResult['reason'], 'and says why');
    $r->assertSame([], $offDb->written, 'and NOT ONE ROW reached the database');

    /* ── M11 / M15 — WHAT ACTUALLY REACHES THE HEADER ROW. ── */
    \Configuration::updateValue($key, \Twiza\Allocation\Domain\Allocation\ObservationMode::OBSERVE);
    $onDb = new P17BScriptedDb([]);
    /* order line, then geography, then the offers, then prior counts. */
    $onDb->rows = $offers;
    $onDb->orderLines = [['id_order_detail' => 5501, 'product_id' => 1253,
        'product_attribute_id' => 0, 'product_quantity' => 1, 'total_price_tax_excl' => '100.000000']];
    (new $Obs($onDb, null, null, null, null, new \Twiza\Solidarity\Infrastructure\Allocation\CoreAllocationInputs($onDb)))->observeOrder(1406);
    $headers = $onDb->writesTo(\Twiza\Allocation\Infrastructure\Persistence\AllocationOpportunityRepository::TABLE);

    $r->assert($headers !== [], 'an enabled observer writes a header');
    $header = $headers[0];

    $r->assert(trim((string) $header['observation_policy_version']) !== '',
        'the header carries a POLICY VERSION, so an old observation stays legible');
    $r->assert(trim((string) $header['eligibility_policy_version']) !== '',
        'and the eligibility policy version that judged it');
    $r->assertSame(null, $header['customer_region_resolved'],
        'and the customer region is NULL — no resolver exists, so none is invented');
    $r->assertSame('unresolved', $header['locality_resolution'],
        'with the locality honestly recorded as unresolved');
    $r->assertSame('observe', $header['observation_mode'],
        'and the mode it was written under, so a row can never claim it was written while off');

    \Configuration::updateValue($key, $restore === false ? \Twiza\Allocation\Domain\Allocation\ObservationMode::OFF : $restore);

    /* ── M12 — THE OUTCOME IS WRITE-ONCE, and the `IS NULL` is what makes it
          so. A second confirmation must not be able to move the first
          timestamp, and the guard lives in the statement. ── */
    $outDb = new P17BScriptedDb([]);
    $outDb->opportunities = [['id_ts_allocation_opportunity' => 9, 'stage' => 'demand_seen']];
    $outRepo = new $Repo($outDb);
    $outRepo->recordOutcome(1406, \Twiza\Allocation\Domain\Allocation\ObservationStage::DEMAND_CONFIRMED, 2);

    $updates = array_values(array_filter($outDb->seen,
        static function ($sql) { return stripos($sql, 'UPDATE') === 0 || stripos($sql, 'UPDATE') !== false; }));
    $found = false;

    foreach ($updates as $sql) {
        if (stripos($sql, 'confirmed_at') !== false && stripos($sql, 'IS NULL') !== false) {
            $found = true;
        }
    }

    $r->assert($found, 'the outcome UPDATE carries `IS NULL`, so it can fill but never rewrite');

    /* ── M13 — AN IMPOSSIBLE STAGE SEQUENCE IS REFUSED. ── */
    $S = \Twiza\Allocation\Domain\Allocation\ObservationStage::class;
    $r->assert($S::canFollow($S::DEMAND_SEEN, $S::DEMAND_CONFIRMED), 'seen → confirmed is possible');
    $r->assert($S::canFollow($S::DEMAND_CONFIRMED, $S::DEMAND_DELIVERED), 'confirmed → delivered is possible');
    $r->assert($S::canFollow($S::DEMAND_CONFIRMED, $S::DEMAND_CANCELLED),
        'and confirmed → cancelled, because 43 of this shop\'s cancellations happen after confirmation');

    foreach ($S::terminal() as $terminal) {
        foreach ($S::all() as $anything) {
            $r->assert(!$S::canFollow($terminal, $anything),
                $terminal . ' leads nowhere, including to ' . $anything);
        }
    }

    $r->assert(!$S::canFollow($S::DEMAND_SEEN, $S::DEMAND_SEEN), 'and an opening stage never repeats');
});

/* ═══════════════ SSP-2B — the vendor foundation ═══════════════ */

$r->test('658. Behaviour: the resolver reads, and the address it read is unchanged',
function (TestRunner $r) {
    $Res = \Twiza\Universe\Geography\Application\CustomerLocalityResolver::class;
    $Resolution = \Twiza\Universe\Geography\Domain\LocalityResolution::class;

    ts_geo_reset();
    $db = GeoScriptedDb::withReference();
    $db->addresses = [['id_country' => 151, 'postcode' => '10000', 'city' => 'Rabat', 'id_state' => 0]];
    $resolver = new $Res($db);

    /* ── §16 — MEASURED, NOT ASSERTED FROM THE SOURCE. Every resolution the
          suite can think of, then a count of the rows that would have
          reached MySQL. ── */
    foreach ([
        ['id_country' => 151, 'postcode' => '10000', 'city' => 'Rabat'],
        ['id_country' => 151, 'postcode' => '00000', 'city' => '-'],
        ['id_country' => 151, 'postcode' => '', 'city' => 'Tahanaout'],
        ['id_country' => 151, 'postcode' => 'XX', 'city' => 'Casa'],
        ['id_country' => 8, 'postcode' => '75001', 'city' => 'Paris'],
    ] as $address) {
        $resolver->resolve($address);
    }

    $resolver->resolveForOrder(1406);
    $resolver->suggest('Rbat');

    $r->assertSame([], $db->written,
        'NOT ONE ROW was written by any resolution — no normalised city written back, ever');

    $writes = 0;

    foreach ($db->seen as $statement) {
        if (preg_match('/^\s*(INSERT|UPDATE|DELETE|REPLACE|ALTER|DROP|TRUNCATE)/i', $statement)) {
            ++$writes;
        }
    }

    $r->assertSame(0, $writes, 'and not one statement the resolver issued was a write');

    /* ── A RESOLUTION CANNOT EXIST WITHOUT ITS REASON (§15). ── */
    $ordered = $resolver->resolve(['id_country' => 151, 'postcode' => '10000', 'city' => 'Rabat']);
    $r->assert($ordered->reason() !== '', 'a resolved answer carries a reason');
    $r->assert($ordered->source() !== '', 'and a source');
    $array = $ordered->toArray();

    foreach (['confidence', 'source', 'reason', 'id_region', 'country_supported'] as $key) {
        $r->assert(array_key_exists($key, $array), 'the record shape carries ' . $key);
    }

    /* And the constructor REFUSES a region without a resolving confidence,
       rather than trusting the caller to have got it right. */
    $contradiction = $Resolution::resolved(151, 4, null, null, null,
        \Twiza\Universe\Geography\Domain\LocalityConfidence::UNRESOLVED, 'x', 'y');
    $r->assertSame(null, $contradiction->idRegion(),
        'a region offered with a non-resolving confidence is DROPPED, not stored');

    $noRegion = $Resolution::resolved(151, null, 40, 400, null,
        \Twiza\Universe\Geography\Domain\LocalityConfidence::EXACT_CITY, 'city', 'z');
    $r->assertSame(null, $noRegion->idCity(),
        'and a city with no region behind it is dropped too — no half-answers');

    /* ── §18 — the same-region fact, which is a FACT and not a ranking. ── */
    $Fact = \Twiza\Allocation\Domain\Allocation\LocalityFact::class;
    $r->assertSame($Fact::SAME_REGION, $Fact::compare(4, 4), 'same region');
    $r->assertSame($Fact::DIFFERENT_REGION, $Fact::compare(4, 6), 'different region');
    $r->assertSame($Fact::CUSTOMER_UNRESOLVED, $Fact::compare(null, 6), 'customer unknown');
    $r->assertSame($Fact::SELLER_UNRESOLVED, $Fact::compare(4, null), 'seller unknown');
    $r->assertSame($Fact::UNRESOLVED, $Fact::compare(null, null), 'both unknown');
    $r->assert($Fact::compare(null, null) !== $Fact::SAME_REGION,
        'AND "BOTH UNKNOWN" IS NEVER "SAME REGION" — two unknowns are not a match');
    $r->assert($Fact::compare(0, 0) !== $Fact::SAME_REGION, 'nor are two zeroes');

    foreach ($Fact::all() as $value) {
        $r->assert(strpos($value, 'priority') === false && strpos($value, 'score') === false
            && strpos($value, 'prefer') === false && strpos($value, 'rank') === false,
            'no locality fact is a ranking word: ' . $value);
    }

    ts_geo_reset();
});

$r->test('659. Behaviour: the observer records locality, and never depends on it',
function (TestRunner $r) {
    $Obs = \Twiza\Allocation\Application\Allocation\AllocationOpportunityObserver::class;
    $Repo = \Twiza\Allocation\Infrastructure\Persistence\AllocationOpportunityRepository::class;
    $Res = \Twiza\Universe\Geography\Application\CustomerLocalityResolver::class;

    $offers = [
        ['id_ts_cooperative_product_offer' => 11, 'id_ts_cooperative' => 101,
            'offer_active' => 1, 'offer_status' => 'approved', 'offer_eligibility_status' => 'eligible',
            'purchase_price' => '10.000000', 'default_supply_mode' => 'stock',
            'minimum_quantity' => 1, 'maximum_quantity' => null,
            'preparation_days_min' => null, 'preparation_days_max' => null,
            'production_capacity_quantity' => null, 'production_capacity_period' => null,
            'cooperative_active' => 1, 'cooperative_status' => 'approved',
            'cooperative_verification_status' => 'verified', 'seller_region' => 6,
            'product_found' => 1253, 'product_active' => 1],
    ];

    /* ── AN UNRESOLVED LOCALITY STILL PRODUCES AN OPPORTUNITY. This is the
          §20/§21 invariant, and it matters more than any other assertion in
          this topic: 99% of this shop's addresses are unresolved, so an
          observer that skipped them would record a biased sample and the
          bias would be invisible. ── */
    ts_geo_reset();
    $obsDb = new P17BScriptedDb($offers);
    $obsDb->orderLines = [['id_order_detail' => 5001, 'product_id' => 1253,
        'product_attribute_id' => 0, 'product_quantity' => 1, 'total_price_tax_excl' => '100.00']];
    $obsDb->addresses = [['id_country' => 151, 'postcode' => '00000', 'city' => '-', 'id_state' => 0]];

    $geoDb = GeoScriptedDb::withReference();
    $geoDb->addresses = [['id_country' => 151, 'postcode' => '00000', 'city' => '-']];

    $observer = new $Obs($obsDb, new $Repo($obsDb), null, 'observe', new $Res($geoDb), new \Twiza\Solidarity\Infrastructure\Allocation\CoreAllocationInputs($obsDb));
    $result = $observer->observeOrder(1406);

    $r->assertSame(1, $result['observed'], 'an order whose locality is unknown IS observed');
    $headers = $obsDb->writesTo($Repo::TABLE);
    $r->assertSame(1, count($headers), 'and exactly one opportunity header was written');

    $header = $headers[0];
    $r->assertSame(null, $header['customer_region_resolved'], 'with NO region, because none was resolvable');
    $r->assertSame('unresolved', $header['locality_resolution'], 'the confidence class says unresolved');
    $r->assertSame('address_carries_only_software_defaults', $header['locality_reason'],
        'and the REASON names the cause — which is what makes the record readable later');
    $r->assertSame($Res::VERSION, $header['locality_resolver_version'],
        'the resolver that produced it is on the row');
    $r->assert($header['locality_resolution'] !== 'same_region',
        'AND NEVER `same_region` AT HEADER LEVEL — no seller is in view there');

    /* ── A RESOLVED LOCALITY lands with its whole provenance. ── */
    ts_geo_reset();
    $resolvedDb = new P17BScriptedDb($offers);
    $resolvedDb->orderLines = [['id_order_detail' => 5002, 'product_id' => 1253,
        'product_attribute_id' => 0, 'product_quantity' => 1, 'total_price_tax_excl' => '100.00']];
    $resolvedDb->addresses = [['id_country' => 151, 'postcode' => '20000', 'city' => 'Casablanca', 'id_state' => 0]];

    $geoDb2 = GeoScriptedDb::withReference();
    $geoDb2->addresses = [['id_country' => 151, 'postcode' => '20000', 'city' => 'Casablanca']];

    (new $Obs($resolvedDb, new $Repo($resolvedDb), null, 'observe', new $Res($geoDb2), new \Twiza\Solidarity\Infrastructure\Allocation\CoreAllocationInputs($resolvedDb)))
        ->observeOrder(1407);

    $resolvedHeader = $resolvedDb->writesTo($Repo::TABLE)[0];
    $r->assertSame(6, $resolvedHeader['customer_region_resolved'], 'the resolved region is stored');
    $r->assertSame(600, $resolvedHeader['customer_city_resolved'], 'and the city');
    $r->assertSame('exact_city', $resolvedHeader['locality_resolution'], 'with its confidence class');
    $r->assert(!empty($resolvedHeader['locality_source']), 'AND NEVER A REGION WITHOUT A SOURCE');
    $r->assert(!empty($resolvedHeader['locality_reason']), 'nor without a reason');

    /* The candidate row is where the two sides meet, and the seller is in
       region 6 too — so the FACT is same_region, and it is only a fact. */
    $candidates = $resolvedDb->writesTo(\Twiza\Allocation\Infrastructure\Persistence\AllocationOpportunityRepository::TABLE_CANDIDATE);
    $r->assertSame(1, count($candidates), 'one candidate was snapshotted');
    $r->assertSame('same_region', $candidates[0]['locality_fact'],
        'and the customer/seller comparison lives on the CANDIDATE, not the header');
    $r->assertSame(6, $candidates[0]['snapshot_seller_region'], 'with the seller region it compared against');
    $r->assert(!array_key_exists('priority', $candidates[0])
        && !array_key_exists('rank', $candidates[0])
        && !array_key_exists('score', $candidates[0]),
        'AND THE CANDIDATE CARRIES NO PRIORITY, RANK OR SCORE — this phase allocates nothing');

    /* ── THE SELLER REGION COMES FROM THE DATABASE, NEVER THE REQUEST.
          ┌──────────────────────────────────────────────────────────────┐
          │  ADDED BECAUSE A MUTATION SURVIVED.                          │
          └──────────────────────────────────────────────────────────────┘
          Reading `$_GET['region']` ahead of the offer row left every existing
          assertion green — the fixture simply never set one. A request
          parameter deciding a seller's region is the exact shape the standing
          rule forbids, and on an observation record it would poison the
          fairness data rather than break anything visibly. ── */
    ts_geo_reset();
    $forgedGet = $_GET;
    $_GET['region'] = 999;
    $_REQUEST['region'] = 999;

    $forgeDb = new P17BScriptedDb($offers);
    $forgeDb->orderLines = [['id_order_detail' => 5004, 'product_id' => 1253,
        'product_attribute_id' => 0, 'product_quantity' => 1, 'total_price_tax_excl' => '100.00']];
    $forgeDb->addresses = [['id_country' => 151, 'postcode' => '20000', 'city' => 'Casablanca', 'id_state' => 0]];

    $forgeGeo = GeoScriptedDb::withReference();
    $forgeGeo->addresses = [['id_country' => 151, 'postcode' => '20000', 'city' => 'Casablanca']];

    (new $Obs($forgeDb, new $Repo($forgeDb), null, 'observe', new $Res($forgeGeo), new \Twiza\Solidarity\Infrastructure\Allocation\CoreAllocationInputs($forgeDb)))
        ->observeOrder(1409);

    $forged = $forgeDb->writesTo(\Twiza\Allocation\Infrastructure\Persistence\AllocationOpportunityRepository::TABLE_CANDIDATE);
    $r->assertSame(6, $forged[0]['snapshot_seller_region'],
        'the seller region is the one on the OFFER ROW, not the one in the request');
    $r->assert($forged[0]['snapshot_seller_region'] !== 999,
        'a forged region parameter reaches the record nowhere');
    $r->assertSame('same_region', $forged[0]['locality_fact'],
        'and the locality fact is computed from the real region');

    $_GET = $forgedGet;
    unset($_REQUEST['region']);

    /* ── A THROWING RESOLVER DOES NOT STOP OBSERVATION (§21). ── */
    ts_geo_reset();
    $throwDb = new P17BScriptedDb($offers);
    $throwDb->orderLines = [['id_order_detail' => 5003, 'product_id' => 1253,
        'product_attribute_id' => 0, 'product_quantity' => 1, 'total_price_tax_excl' => '100.00']];
    $throwDb->addresses = [['id_country' => 151, 'postcode' => '10000', 'city' => 'Rabat', 'id_state' => 0]];

    /* The resolver is `final`, so the failure is injected at the database —
       which is where a real one would come from anyway. */
    $explodingDb = GeoScriptedDb::withReference();
    $explodingDb->throwOn = 'id_address_delivery';

    $survivor = (new $Obs($throwDb, new $Repo($throwDb), null, 'observe', new $Res($explodingDb), new \Twiza\Solidarity\Infrastructure\Allocation\CoreAllocationInputs($throwDb)))
        ->observeOrder(1408);

    $r->assertSame(1, $survivor['observed'],
        'A RESOLVER THAT THROWS STILL LEAVES AN OBSERVATION — it is not a veto');
    $r->assertSame('', $survivor['reason'], 'and the observation reports no failure of its own');
    $survivorHeader = $throwDb->writesTo($Repo::TABLE)[0];
    $r->assertSame(null, $survivorHeader['customer_region_resolved'], 'the region is unknown');
    $r->assertSame('resolver_exception', $survivorHeader['locality_reason'],
        'and the reason records exactly what went wrong');

    ts_geo_reset();
});

$r->test('727. P17-B observation and P17-C simulation cannot create assignments',
function (TestRunner $r) use ($moduleDir) {
    $names = ['OrderLineAssignmentRepository', 'OrderLineAssignmentService',
        'AssignmentPolicy', 'AssignmentStatus', 'ts_order_line_assignment'];

    $directories = [twiza_allocation_dir() . '/src/Application/Allocation', twiza_allocation_dir() . '/src/Domain/Allocation',
        twiza_allocation_dir() . '/src/Simulation', twiza_allocation_dir() . '/src/Simulation/Policy',
        twiza_allocation_dir() . '/src/Simulation/Domain'];

    /* The title still holds: OBSERVATION and SIMULATION cannot create
       assignments. P17-E4 added a third thing to these directories which is
       neither — the governed operational allocator the owner authorised to
       make a solidarity decision authoritative.

       It is exempted by exact filename rather than by pattern, so a second
       file cannot acquire the permission by resembling the first, and adding
       one means deleting an assertion that says why it should not. */
    $mayAssign = 'OperationalAllocationService.php';

    foreach ($directories as $directory) {
        foreach (glob($directory . '/*.php') ?: [] as $path) {
            if (basename($path) === $mayAssign) {
                continue;
            }

            $code = strip_php_comments((string) file_get_contents($path));

            foreach ($names as $needle) {
                $r->assert(strpos($code, $needle) === false,
                    basename($path) . ' cannot reach ' . $needle);
            }
        }
    }

    /* Exactly one file holds it, and it is the one named. Since ADR-343 no
       allocation file names the assignment layer at all: the one write goes
       through the partner core's port, as `assignAsSystem(`. */
    $exempted = array_values(array_filter(
        glob(twiza_allocation_dir() . '/src/Application/Allocation/*.php') ?: [],
        static function (string $p) use ($names): bool {
            $c = strip_php_comments((string) file_get_contents($p));
            foreach (array_merge($names, ['assignAsSystem(']) as $n) {
                if (strpos($c, $n) !== false) { return true; }
            }
            return false;
        }));
    $r->assertSame(1, count($exempted), 'one allocation file reaches the assignment layer');
    $r->assertSame($mayAssign, basename((string) ($exempted[0] ?? '')),
        'and it is the operational allocator, not the observer');

    /* Even that one may not write the table itself: it goes through the
       service, so the revalidation a human's assignment gets is the same
       revalidation the automatic one gets. */
    $allocator = strip_php_comments((string) file_get_contents(
        twiza_allocation_dir() . '/src/Application/Allocation/' . $mayAssign));
    $r->assert(strpos($allocator, 'INSERT') === false
        && strpos($allocator, 'UPDATE `') === false,
        'the allocator writes no assignment SQL of its own');
    $r->assert(strpos($allocator, 'assignAsSystem(') !== false,
        'it assigns through the service that revalidates');

    /* And the reason/outcome layers must not assign either. */
    foreach (array_merge(glob($moduleDir . '/src/Domain/Reason/*.php') ?: [],
        glob($moduleDir . '/src/Domain/Outcome/*.php') ?: []) as $path) {
        $code = strip_php_comments((string) file_get_contents($path));

        $r->assert(strpos($code, 'ts_order_line_assignment') === false,
            basename($path) . ' does not write assignments');
    }
});

/* ── 728. Seller identity is never rewritten ────────────────────────────── */
$r->test('824. A feature cannot declare itself admissible',
function (TestRunner $r) {
    $F = \Twiza\Allocation\Domain\Policy\AllocationFeature::class;
    $A = \Twiza\Allocation\Domain\Policy\FeatureAdmissibility::class;
    $C = \Twiza\Solidarity\Domain\Facts\SellerFactCatalogue::class;

    /* The registry entry carries no verdict of its own. If it ever does, an
       inconvenient feature can be marked usable by hand and the gate becomes
       decorative — so the ABSENCE of the key is the assertion. */
    foreach ($F::all() as $code => $entry) {
        $r->assert(!array_key_exists('admissible', $entry),
            $code . ' does not declare its own admissibility');
        $r->assert(!array_key_exists('verdict', $entry),
            $code . ' does not carry a verdict');
        $r->assert(!array_key_exists('refused', $entry),
            $code . ' does not carry a refusal marker');
    }

    /* Every refusal must be traceable to the catalogue, not to this registry. */
    foreach ($A::refusedCodes() as $code) {
        $fact = $A::resolve($code)['fact'];
        $r->assert(is_string($fact) && $C::has($fact),
            $code . ' is refused because of a catalogued fact');
        $r->assert(!$C::isImplemented($fact),
            'and that fact genuinely has no evidence path');
    }
});

$r->test('825. Unknown and zero are different answers',
function (TestRunner $r) {
    $A = \Twiza\Allocation\Domain\Policy\FeatureAdmissibility::class;

    /* assignments_recorded: absence IS zero — a cooperative with no
       allocations has zero allocations, and the number is small, not
       missing. So the feature reads it directly. */
    $r->assertSame($A::ADMISSIBLE, $A::resolve('never_allocated')['verdict'],
        'a governed zero is read directly');
    $r->assert(!$A::requiresAbstention('never_allocated'),
        'and needs no abstention');

    /* seller_region_known: absence is UNKNOWN. Scoring it zero would
       penalise a cooperative for an incomplete profile while calling the
       result proximity. */
    $r->assertSame($A::ADMISSIBLE_WITH_ABSTENTION,
        $A::resolve('same_region_as_customer')['verdict'],
        'an unknown demands abstention');
    $r->assert($A::requiresAbstention('same_region_as_customer'),
        'and says so through the question a policy author actually asks');
    $r->assert($A::isUsable('same_region_as_customer'),
        'while remaining usable — abstention is not refusal');

    /* The two prohibitions that make abstention meaningful rather than a
       label: no substituted value, and no silent exclusion. */
    $r->assert(!$A::mayDefaultAMissingValue(),
        'a missing measurement is never replaced by a default');
    $r->assert(!$A::abstentionExcludesFromCandidacy(),
        'and abstaining on one comparison never drops a cooperative from the allocation');
});

$r->test('826. Performance and reputation are refused for V1',
function (TestRunner $r) {
    $V = \Twiza\Allocation\Domain\Policy\SolidarityAllocationPolicyV1::class;
    $A = \Twiza\Allocation\Domain\Policy\FeatureAdmissibility::class;

    /* The finding of the phase, asserted rather than described. Each of
       these rests on a fact this installation cannot produce, and every one
       of them is a judgement about how well a cooperative performs. */
    foreach (['acceptance_rate', 'execution_reliability', 'dispatch_speed',
              'delivery_speed', 'seller_fault_rate', 'realised_turnover',
              'customer_satisfaction'] as $code) {
        $r->assertSame($A::REFUSED_NO_EVIDENCE_PATH, $A::resolve($code)['verdict'],
            $code . ' has no evidence path');
        $r->assert(!$A::isUsable($code), 'so V1 may not read ' . $code);
    }

    $r->assert(!$V::performanceIsAvailable(),
        'V1 therefore cannot rank on execution performance');
    $r->assert(!$V::ratingIsAvailable(),
        'nor on a seller rating, because no rating system names a seller');

    /* And the refusal is derived: it would flip the day the facts became
       measurable, which is what makes it a finding and not an opinion. */
    $r->assert(count($V::refusedFeatures()) === 7,
        'seven features are refused, each named with the fact that refuses it');
});

$r->test('827. Fairness signals ARE available, and rest on governed zeros',
function (TestRunner $r) {
    $V = \Twiza\Allocation\Domain\Policy\SolidarityAllocationPolicyV1::class;
    $A = \Twiza\Allocation\Domain\Policy\FeatureAdmissibility::class;

    /* The other half of the finding: refusing performance does not leave V1
       with nothing. Turn-taking, value share and being passed over are all
       measurable today, because each counts what the PLATFORM did rather
       than what the cooperative achieved. */
    foreach (['never_allocated', 'allocation_count_deficit',
              'allocated_value_deficit', 'passed_over_exposure',
              'settled_turnover'] as $code) {
        $r->assertSame($A::ADMISSIBLE, $A::resolve($code)['verdict'],
            $code . ' is admissible on measured evidence');
    }

    $r->assert(in_array('passed_over_exposure', $V::availableFeatures(), true),
        'and the sharpest fairness signal survives: eligible, and not chosen');

    /* Deficit is legitimately relative; performance-based demotion is not,
       and the distinction is the whole reason one survives and one does not. */
    $r->assert($V::deficitMayBeRelative(), 'a deficit is meaningless in isolation');
    $r->assert(!$V::mayPenaliseForUnbuiltEvidence(),
        'but nobody is marked down for evidence TWIZA never built a way to collect');
});

$r->test('828. Hard constraints never rest on history, and never abstain',
function (TestRunner $r) {
    $F = \Twiza\Allocation\Domain\Policy\AllocationFeature::class;
    $A = \Twiza\Allocation\Domain\Policy\FeatureAdmissibility::class;
    $V = \Twiza\Allocation\Domain\Policy\SolidarityAllocationPolicyV1::class;

    $r->assertSame([], $F::hardFeaturesRestingOnFacts(),
        'an eligibility rule reading a behavioural fact would refuse every '
        . 'cooperative on its first day for having no record');
    $r->assertSame([], $A::hardFeaturesThatCouldAbstain(),
        'and eligibility can never be decided by an unknown');

    foreach ($F::hardCodes() as $code) {
        $r->assertSame($A::ADMISSIBLE_STRUCTURAL, $A::resolve($code)['verdict'],
            $code . ' is decided from current state');
        $r->assertSame(null, $F::entry($code)['fact'],
            $code . ' names no seller fact');
    }

    /* The invariant that stops fairness selling goods that do not exist. */
    $r->assert(!$V::softMayOverrideHard(),
        'a cooperative owed a turn is still a cooperative with no stock');
});

$r->test('829. The registry is closed, and its sources exist',
function (TestRunner $r) {
    $F = \Twiza\Allocation\Domain\Policy\AllocationFeature::class;
    $A = \Twiza\Allocation\Domain\Policy\FeatureAdmissibility::class;
    $V = \Twiza\Allocation\Domain\Policy\SolidarityAllocationPolicyV1::class;

    $r->assertSame([], $F::danglingSources(),
        'every soft feature names a published fact and every hard one a source');

    /* An input nobody registered may not enter a policy, however sensible
       it looks — which is exactly how an ungoverned score starts. */
    $r->assertSame($A::REFUSED_UNREGISTERED, $A::resolve('best_seller_bonus')['verdict'],
        'an unregistered feature is refused');
    $r->assertSame($A::REFUSED_UNREGISTERED, $A::resolve(null)['verdict'],
        'and so is nothing at all');
    $r->assert(!$A::isUsable('best_seller_bonus'), 'and it is not usable');
    $r->assert(!$V::mayReadUnregisteredFeature(), 'the specification agrees');

    /* A REGISTERED feature naming a fact that does not exist is a different
       defect from an unregistered feature, and gets its own verdict so the
       two are never confused in a report. The condition itself is
       unreachable while danglingSources() is empty — which is precisely
       what the first assertion of this test proves — so what is asserted
       here is that the two verdicts remain distinguishable, not that the
       defect currently exists. */
    $r->assert($A::REFUSED_UNKNOWN_FACT !== $A::REFUSED_UNREGISTERED,
        'a registered feature with a bad fact is not the same defect as an unregistered one');
});

$r->test('830. Nothing in P17-E0 can allocate anything',
function (TestRunner $r) {
    $V = \Twiza\Allocation\Domain\Policy\SolidarityAllocationPolicyV1::class;

    $r->assert(!$V::isOperational(), 'V1 is a specification, not an allocator');
    $r->assert(!$V::mayRunOnRequestPath(), 'and never runs where a customer waits');
    $r->assert(!$V::mayAssignSeller(), 'and never chooses a cooperative');

    /* The weights are absent on purpose. Coefficients written as an
       illustration are quoted back as the design, and afterwards nobody can
       tell which numbers were measured and which were typed. */
    $r->assert(!$V::hasWeights(), 'the weights are an owner decision, not a placeholder');

    /* Ties are the NORMAL state here: every cooperative has an identical
       empty record, so the tie-break IS the allocation. */
    $r->assert($V::tieBreakMustBeDeterministic(),
        'so it must be reproducible, never a random draw');
    $r->assert($V::decisionMustNameItsFeatures(),
        'and a cooperative not chosen is entitled to the reason');
    $r->assert(!$V::mayCiteSimulationAsEvidence(),
        'a synthetic seller performing well is not evidence about a real one');

    $r->assertSame([], $V::violatedInvariants(), 'every declared invariant holds');
    $r->assert(count($V::invariants()) >= 12, 'and there are twelve of them to hold');
});

$r->test('831. The gate is wired into diagnostics and can actually fire',
function (TestRunner $r) {
    $R = new \Twiza\Allocation\Infrastructure\Persistence\AllocationPolicyIntegrityRepository();
    $checks = $R->runAll();

    $r->assertSame(7, count($checks), 'seven checks guard the vocabulary');

    $keys = array_column($checks, 'key');
    foreach (['allocation_policy_invariant_violated',
              'allocation_feature_dangling_source',
              'allocation_hard_feature_rests_on_measurement',
              'allocation_hard_feature_could_abstain',
              'allocation_refused_feature_consumed',
              'allocation_weights_introduced',
              'allocation_policy_became_operational'] as $key) {
        $r->assert(in_array($key, $keys, true), $key . ' is among them');
    }

    foreach ($checks as $c) {
        $r->assertSame(0, (int) $c['count'], $c['key'] . ' reports clean: ' . $c['sample']);
        $r->assertSame('error', $c['severity'], $c['key'] . ' is an error, not a warning');
    }
});
/* ══════════════════════════════════════════════════════════════════════════
   P17-E1 — SOLIDARITY V1 OFFLINE SIMULATION

   The behavioural assertions live HERE and not in the diagnostics repository.
   The first draft put them there, and the module's own P17-C firewall
   rejected it correctly: diagnostics run in the back office, the simulator
   refuses to run outside the CLI, and every behavioural check would have
   thrown on the screen it was meant to reassure.
   ══════════════════════════════════════════════════════════════════════════ */

$r->test('832. A missing measurement cannot become a number',
function (TestRunner $r) {
    $F = \Twiza\Allocation\Domain\Policy\V1\FeatureValue::class;

    $r->assert($F::measured(7)->isComparable(), 'a measurement is comparable');
    $r->assert($F::governedZero()->isComparable(), 'and so is a governed zero');
    $r->assertSame(0, $F::governedZero()->value(), 'which really is the number zero');

    $r->assert(!$F::abstain()->isComparable(), 'an abstention is not comparable');
    $r->assert(!$F::refused()->isComparable(), 'nor is a refused fact');

    /* The whole protection: reaching for the value must fail loudly rather
       than return something plausible. */
    foreach ([$F::abstain(), $F::refused()] as $absent) {
        $threw = false;

        try {
            $absent->value();
        } catch (\LogicException $e) {
            $threw = true;
        }

        $r->assert($threw, $absent->state() . ' throws instead of yielding a number');
    }

    $r->assert($F::abstain()->isAbstaining(), 'and abstention is distinguishable from refusal');
    $r->assert($F::refused()->isRefused(), 'in both directions');
});

$r->test('833. Exposure changes who is behind (§5)',
function (TestRunner $r) {
    $C = \Twiza\Allocation\Domain\Policy\V1\AllocationCandidate::class;
    $D = \Twiza\Allocation\Domain\Policy\V1\DeficitFormula::class;

    /* A won half of the two chances it ever had; B won five of a hundred.
       Raw count says A is behind, which would keep handing orders to the
       cooperative that already wins half of everything it is considered for. */
    $pool = [$C::of('A', 1, 2), $C::of('B', 5, 100)];

    $raw = $D::compare($pool)[$D::RAW_COUNT];
    $r->assert($raw['A'] > $raw['B'], 'raw count calls A disadvantaged');

    foreach ([$D::ASSIGNMENT_RATE, $D::SHARE_GAP, $D::EXPECTED_SHORTFALL] as $formula) {
        $d = $D::compare($pool)[$formula];
        $r->assert($d['B'] > $d['A'], $formula . ' calls B disadvantaged');
    }

    /* Owner decision E-C, obtained from arithmetic: no exposure, no claim. */
    $r->assertSame(0.0, $D::deficit($D::EXPECTED_SHORTFALL,
        $C::of('GHOST', 0, 0), [$C::of('GHOST', 0, 0), $C::of('REAL', 4, 8)]),
        'a cooperative that has never been eligible is owed nothing');

    /* And the measured LIMIT of the recommended formula, asserted rather than
       hidden: at bootstrap the pool rate is 0 and every deficit is 0, which
       is exactly why the cold-start tier is a separate stage. */
    $bootstrap = [$C::of('NO_EXPOSURE', 0, 0), $C::of('PASSED_OVER', 0, 5)];
    $b = $D::compare($bootstrap);
    $r->assertSame(0.0, $b[$D::EXPECTED_SHORTFALL]['PASSED_OVER'],
        'expected shortfall cannot separate them before the first allocation');
    $r->assert($b[$D::SHARE_GAP]['PASSED_OVER'] > $b[$D::SHARE_GAP]['NO_EXPOSURE'],
        'while share gap can — the trade-off the owner is asked to settle');

    /* Platform-side counts are never unknown, and coercing one is refused. */
    $threw = false;

    try {
        $D::deficit($D::RAW_COUNT, new \Twiza\Allocation\Domain\Policy\V1\AllocationCandidate(
            'X', 'X-1', \Twiza\Allocation\Domain\Policy\V1\FeatureValue::abstain(),
            \Twiza\Allocation\Domain\Policy\V1\FeatureValue::governedZero(),
            \Twiza\Allocation\Domain\Policy\V1\FeatureValue::abstain(),
            \Twiza\Allocation\Domain\Policy\V1\FeatureValue::abstain(),
            \Twiza\Allocation\Domain\Policy\V1\FeatureValue::abstain(),
            \Twiza\Allocation\Domain\Policy\V1\FeatureValue::abstain(),
            \Twiza\Allocation\Domain\Policy\V1\FeatureValue::abstain(),
            \Twiza\Allocation\Domain\Policy\V1\FeatureValue::measured(10)), []);
    } catch (\LogicException $e) {
        $threw = true;
    }

    $r->assert($threw, 'an unknown allocation count is a defect, not a zero');
});

$r->test('834. Unknown geography abstains and is never penalised (E-D)',
function (TestRunner $r) {
    $C = \Twiza\Allocation\Domain\Policy\V1\AllocationCandidate::class;
    $L = \Twiza\Allocation\Domain\Policy\V1\LocalityLadder::class;
    $O = \Twiza\Allocation\Domain\Policy\V1\AllocationOpportunity::class;

    $o = new $O('T834', 'P1', 1, 'CITY-1', 'PROV-1', 'REG-1');

    $r->assertSame($L::SAME_CITY, $L::rank($C::of('A', 0, 0, null, 'CITY-1', 'PROV-1', 'REG-1', 2, 10), $o),
        'same city is the closest rung');
    $r->assertSame($L::SAME_REGION, $L::rank($C::of('B', 0, 0, null, 'CITY-7', 'PROV-7', 'REG-1', 2, 10), $o),
        'same region is a coarser match');
    $r->assertSame($L::KNOWN_DIFFERENT, $L::rank($C::of('C', 0, 0, null, 'CITY-9', 'PROV-9', 'REG-9', 2, 10), $o),
        'known elsewhere is a MEASUREMENT and ranks last');
    $r->assertSame(null, $L::rank($C::of('D', 0, 0, null, null, null, null, 2, 10), $o),
        'unknown is not a rung at all');

    /* The invariant that matters: an abstainer survives a stage it could not
       answer, and is never ranked below a seller who IS known to be remote. */
    $pool = [$C::of('LOCAL', 0, 0, null, 'CITY-1', 'PROV-1', 'REG-1', 2, 10),
             $C::of('REMOTE', 0, 0, null, 'CITY-9', 'PROV-9', 'REG-9', 2, 10),
             $C::of('UNKNOWN', 0, 0, null, null, null, null, 2, 10)];

    $kept = array_map(static function ($c) { return $c->cooperativeId; },
        $L::narrow($pool, $o)['kept']);

    $r->assert(in_array('UNKNOWN', $kept, true), 'the abstainer is kept');
    $r->assert(in_array('LOCAL', $kept, true), 'beside the local seller it did not beat');
    $r->assert(!in_array('REMOTE', $kept, true), 'while a measured-remote seller is narrowed out');
});

$r->test('835. Hard eligibility fails closed; soft signals never rescue',
function (TestRunner $r) {
    $C = \Twiza\Allocation\Domain\Policy\V1\AllocationCandidate::class;
    $O = \Twiza\Allocation\Domain\Policy\V1\AllocationOpportunity::class;
    $P = new \Twiza\Allocation\Domain\Policy\V1\SolidarityV1Policy();

    $o = new $O('T835', 'P1', 5, 'CITY-1', 'PROV-1', 'REG-1');

    /* The most deserving cooperative in the world, with one unit. */
    $result = $P->choose([$C::of('STARVED', 0, 99, null, 'CITY-1', 'PROV-1', 'REG-1', 1, 1)], $o);
    $r->assertSame(null, $result['winner'], 'a fairness claim does not conjure stock');

    /* Unknown quantity fails CLOSED — the one place an abstention may not
       pass, because the customer is who finds out. */
    $unknownStock = $C::of('MYSTERY', 0, 99, null, 'CITY-1', 'PROV-1', 'REG-1', 2, null);
    $r->assertSame(null, $P->choose([$unknownStock], $o)['winner'],
        'and an unknown quantity is refused rather than assumed');

    $r->assert($P->choose([$C::of('STOCKED', 9, 9, 1, 'CITY-1', 'PROV-1', 'REG-1', 2, 50)], $o)['winner'] !== null,
        'while a candidate that can actually serve it is eligible');
});

$r->test('836. The tie-break is stable, positional-blind and not a seniority rule',
function (TestRunner $r) {
    $C = \Twiza\Allocation\Domain\Policy\V1\AllocationCandidate::class;
    $O = \Twiza\Allocation\Domain\Policy\V1\AllocationOpportunity::class;
    $T = \Twiza\Allocation\Domain\Policy\V1\StableTieBreak::class;
    $V = \Twiza\Allocation\Domain\Policy\V1\SolidarityV1Policy::VERSION;

    $candidates = [];

    foreach (['ALPHA', 'BRAVO', 'CHARLIE', 'DELTA'] as $id) {
        $candidates[] = $C::of($id, 0, 0, null, 'CITY-1', 'PROV-1', 'REG-1', 2, 10);
    }

    $o = new $O('T836', 'P1', 1, 'CITY-1', 'PROV-1', 'REG-1');

    $r->assert($T::isOrderIndependent($V, $o, $candidates),
        'reversing the candidate list does not change the winner');
    $r->assertSame($T::pick($V, $o, $candidates)->cooperativeId,
        $T::pick($V, $o, $candidates)->cooperativeId, 'and the same call twice agrees');

    /* Not lowest id: over many opportunities the winner must move around,
       or the hash is a sort with extra steps. */
    $winners = [];

    for ($i = 1; $i <= 50; ++$i) {
        $winners[$T::pick($V, new $O('T836-' . $i, 'P1', 1, 'CITY-1', 'PROV-1', 'REG-1'),
            $candidates)->cooperativeId] = true;
    }

    $r->assert(count($winners) > 1, 'the lowest id does not win every tie');

    /* The version is inside the digest, so a new version may break ties
       differently without rewriting what an old decision meant. */
    $r->assert($T::ticket($V, $o, $candidates[0]) !== $T::ticket('other-version', $o, $candidates[0]),
        'a different policy version draws a different ticket');
    $r->assert($T::ticket($V, $o, $candidates[0]) !== $T::ticket($V,
        new $O('T836-OTHER', 'P1', 1, 'CITY-1', 'PROV-1', 'REG-1'), $candidates[0]),
        'and so does a different opportunity');
});

$r->test('837. A run is reproducible and order-invariant (§15)',
function (TestRunner $r) {
    $S = \Twiza\Allocation\Simulation\V1\ScenarioLibrary::class;
    $R = \Twiza\Allocation\Simulation\V1\SimulationRun::class;
    $P = \Twiza\Allocation\Domain\Policy\V1\SolidarityV1Policy::class;

    foreach (['S2', 'S17', 'S20', 'S21'] as $name) {
        $sc = $S::get($name);

        $a = $R::run($sc['world'], $sc['stream'], new $P(), $sc['eligible_for']);
        $b = $R::run($sc['world'], $sc['stream'], new $P(), $sc['eligible_for']);

        $r->assertSame(json_encode($a['decisions']), json_encode($b['decisions']),
            $name . ' produces byte-identical decisions on a second run');

        /* A permutation of the SQL row order must not change anything. */
        $permuted = $R::run(array_reverse($sc['world']), $sc['stream'], new $P(), $sc['eligible_for']);
        $r->assertSame($a['fairness']['per_seller'], $permuted['fairness']['per_seller'],
            $name . ' is unchanged when the candidate rows arrive in the opposite order');
    }
});

$r->test('838. The policy never mutates what it was given',
function (TestRunner $r) {
    $S = \Twiza\Allocation\Simulation\V1\ScenarioLibrary::class;
    $P = new \Twiza\Allocation\Domain\Policy\V1\SolidarityV1Policy();

    $sc = $S::get('S3');
    $before = json_encode(array_map(static function ($c) {
        return [$c->cooperativeId, $c->assignments->state(), $c->assignments->forDisplay(),
            $c->eligibleOpportunities->forDisplay(), $c->lastAllocatedAt->state()];
    }, $sc['world']));

    foreach ($sc['stream'] as $o) {
        $P->choose($sc['world'], $o);
    }

    $after = json_encode(array_map(static function ($c) {
        return [$c->cooperativeId, $c->assignments->state(), $c->assignments->forDisplay(),
            $c->eligibleOpportunities->forDisplay(), $c->lastAllocatedAt->state()];
    }, $sc['world']));

    $r->assertSame($before, $after, 'ten decisions later the candidates are untouched');

    /* History advances by producing a NEW candidate, never by editing one. */
    $c = \Twiza\Allocation\Domain\Policy\V1\AllocationCandidate::of('A', 2, 4, 1);
    $next = $c->withAllocation(9);
    $r->assertSame(2, $c->assignments->value(), 'the original still reads two');
    $r->assertSame(3, $next->assignments->value(), 'and the copy reads three');
});

$r->test('839. Duplicate offers buy nothing (§16)',
function (TestRunner $r) {
    $C = \Twiza\Allocation\Domain\Policy\V1\AllocationCandidate::class;
    $O = \Twiza\Allocation\Domain\Policy\V1\AllocationOpportunity::class;
    $P = new \Twiza\Allocation\Domain\Policy\V1\SolidarityV1Policy();

    $world = [
        $C::of('DUP', 0, 0, null, 'CITY-1', 'PROV-1', 'REG-1', 2, 10, 'DUP-1'),
        $C::of('DUP', 0, 0, null, 'CITY-1', 'PROV-1', 'REG-1', 2, 10, 'DUP-2'),
        $C::of('DUP', 0, 0, null, 'CITY-1', 'PROV-1', 'REG-1', 2, 10, 'DUP-3'),
        $C::of('SOLO', 0, 0, null, 'CITY-1', 'PROV-1', 'REG-1', 2, 10, 'SOLO-1'),
    ];

    $wins = ['DUP' => 0, 'SOLO' => 0];

    for ($i = 1; $i <= 20; ++$i) {
        $winner = $P->choose($world, new $O('T839-' . $i, 'P1', 1, 'CITY-1', 'PROV-1', 'REG-1'))['winner'];
        ++$wins[$winner->cooperativeId];

        foreach ($world as $k => $c) {
            if ($c->cooperativeId === $winner->cooperativeId) {
                $world[$k] = $c->withAllocation($i);
            }
        }
    }

    $r->assert(abs($wins['DUP'] - $wins['SOLO']) <= 2,
        'three offers against one still splits evenly: ' . json_encode($wins));
});

$r->test('840. Cold start requires exposure, and refused facts stay out (E-C, §10)',
function (TestRunner $r) {
    $C = \Twiza\Allocation\Domain\Policy\V1\AllocationCandidate::class;
    $O = \Twiza\Allocation\Domain\Policy\V1\AllocationOpportunity::class;
    $Pc = \Twiza\Allocation\Domain\Policy\V1\SolidarityV1Policy::class;

    $o = new $O('T840', 'P1', 1, 'CITY-1', 'PROV-1', 'REG-1');

    /* 0 allocations and 0 exposure has NOT been passed over. */
    $ghost = $C::of('GHOST', 0, 0, null, 'CITY-1', 'PROV-1', 'REG-1', 2, 10);
    $passed = $C::of('PASSED', 0, 20, null, 'CITY-1', 'PROV-1', 'REG-1', 2, 10);
    $busy = $C::of('BUSY', 12, 20, 3, 'CITY-1', 'PROV-1', 'REG-1', 2, 10);

    $result = (new $Pc(['cold_start_threshold' => 1]))->choose([$ghost, $passed, $busy], $o);
    $r->assertSame('PASSED', $result['winner']->cooperativeId,
        'the genuinely passed-over cooperative wins the cold-start tier');
    $r->assert(in_array($Pc::R_COLD_START_TIER, $result['reasons'], true),
        'and says so in the trace');

    /* Raise the bar above what PASSED has, and the tier stops firing. */
    $high = (new $Pc(['cold_start_threshold' => 50]))->choose([$ghost, $passed, $busy], $o);
    $r->assert(!in_array($Pc::R_COLD_START_TIER, $high['reasons'], true),
        'a threshold nobody meets separates nobody');

    /* §19: only reasons that actually decided are emitted. */
    foreach ($result['reasons'] as $reason) {
        $r->assert($reason !== $Pc::R_LEAD_TIME_LOWER && $reason !== $Pc::R_CAPACITY_MARGIN,
            'a stage that is switched off contributes no reason: ' . $reason);
    }

    /* §10: the refused features are absent from the policy's whole vocabulary. */
    $source = file_get_contents(_PS_MODULE_DIR_ . 'twizaallocation/src/Domain/Policy/V1/SolidarityV1Policy.php');
    $stripped = preg_replace('!/\*.*?\*/!s', '', $source);

    foreach (['execution_' . 'reliability', 'acceptance_' . 'rate', 'seller_fault_' . 'rate',
              'customer_' . 'satisfaction', 'settled_' . 'turnover'] as $refused) {
        $r->assert(strpos($stripped, $refused) === false,
            'the policy never names ' . $refused);
    }
});

$r->test('841. Every scenario and every baseline runs, and the metrics agree',
function (TestRunner $r) {
    $S = \Twiza\Allocation\Simulation\V1\ScenarioLibrary::class;
    $R = \Twiza\Allocation\Simulation\V1\SimulationRun::class;
    $B = \Twiza\Allocation\Simulation\V1\BaselinePolicy::class;
    $P = \Twiza\Allocation\Domain\Policy\V1\SolidarityV1Policy::class;

    $r->assertSame(25, count($S::all()), 'twenty-five scenarios');
    $r->assertSame(6, count($B::all()), 'and six baselines to beat');

    foreach ($S::names() as $name) {
        $sc = $S::get($name);
        $run = $R::run($sc['world'], $sc['stream'], new $P(), $sc['eligible_for']);
        $f = $run['fairness'];

        $r->assertSame($sc['label'], $S::SYNTHETIC, $name . ' is labelled synthetic');
        $r->assert($f['rounds'] === count($sc['stream']),
            $name . ' decided every opportunity in the stream');
        $r->assert($f['allocated'] + $f['unallocated'] === $f['rounds'],
            $name . ' allocated or explicitly did not, with nothing lost');

        /* Every allocation went to a cooperative that could actually serve it. */
        foreach ($run['decisions'] as $d) {
            if ($d['winner'] !== null) {
                $r->assert($d['winner_covers_demand'],
                    $name . ' round ' . $d['round'] . ' chose a cooperative with the goods');
                $r->assert(in_array($d['winner'], $d['eligible'], true),
                    $name . ' round ' . $d['round'] . ' chose from the eligible set');
            }
        }
    }

    foreach ($B::all() as $mode) {
        $sc = $S::get('S21');
        $run = $R::run($sc['world'], $sc['stream'], new $B($mode), $sc['eligible_for']);
        $r->assert($run['fairness']['rounds'] === count($sc['stream']), $mode . ' runs to completion');
    }
});

$r->test('842. The policy version moves when its meaning moves (§21)',
function (TestRunner $r) {
    $P = \Twiza\Allocation\Domain\Policy\V1\SolidarityV1Policy::class;

    $r->assertSame('solidarity-v1-offline-1', $P::VERSION, 'the shadow version is explicit');
    $r->assert(strpos((new $P())->identity(), $P::VERSION) === 0, 'and every result carries it');

    $base = (new $P())->identity();

    foreach ([['cold_start_threshold' => 9], ['locality_before_fairness' => true],
              ['use_lead_time' => true], ['deficit_formula' => 'raw_count']] as $changed) {
        $r->assert((new $P($changed))->identity() !== $base,
            'changing ' . implode(',', array_keys($changed)) . ' produces a different identity');
    }

    $r->assertSame($base, (new $P())->identity(), 'while the default identity is stable');
});

$r->test('843. Nothing offline can allocate, write or reserve anything (§22, §31)',
function (TestRunner $r) {
    $checks = (new \Twiza\Allocation\Infrastructure\Persistence\SimulationPolicyIntegrityRepository())
        ->runAll();

    $r->assertSame(10, count($checks), 'ten checks guard the offline policy');

    foreach ($checks as $c) {
        $r->assertSame(0, (int) $c['count'], $c['key'] . ' reports clean: ' . $c['sample']);
        $r->assertSame('error', $c['severity'], $c['key'] . ' is an error, not a warning');
    }

    /* The governance settings are deliberately NOT asserted here. This suite
       runs against test_ stubs with no production database, so
       Configuration::get() answers for the stub — a green assertion would
       have said nothing true about the shop. They are verified live at
       closure instead, which is the only place the answer is real. */
});
/* ── Three mutation survivors, each a genuine hole in the tests above ───── */

$r->test('844. The approved stage ordering is fairness-first, and cannot flip quietly',
function (TestRunner $r) {
    $C = \Twiza\Allocation\Domain\Policy\V1\AllocationCandidate::class;
    $O = \Twiza\Allocation\Domain\Policy\V1\AllocationOpportunity::class;
    $P = \Twiza\Allocation\Domain\Policy\V1\SolidarityV1Policy::class;

    /* §7: "Do not silently change the approved ordering." A mutation that
       promoted locality above fairness survived every other test in this
       file, because nothing asserted which order the default runs in. */
    $r->assertSame(false, (new $P())->parameters()['locality_before_fairness'],
        'the default policy compares fairness before locality');

    /* And behaviourally, not just as a flag. A local seller who has already
       had everything must NOT beat a remote seller who has had nothing. */
    $o = new $O('T844', 'P1', 1, 'CITY-1', 'PROV-1', 'REG-1');
    $localHog = $C::of('LOCAL_HOG', 20, 20, 5, 'CITY-1', 'PROV-1', 'REG-1', 2, 10);
    $remoteStarved = $C::of('REMOTE_STARVED', 0, 20, null, 'CITY-9', 'PROV-9', 'REG-9', 2, 10);

    $r->assertSame('REMOTE_STARVED',
        (new $P())->choose([$localHog, $remoteStarved], $o)['winner']->cooperativeId,
        'solidarity outranks proximity under the approved ordering');

    /* The alternative is still measurable — that is what §7 asked for — and
       it must genuinely differ, or the comparison the owner is being shown
       would be two names for one policy. */
    $r->assertSame('LOCAL_HOG',
        (new $P(['locality_before_fairness' => true]))
            ->choose([$localHog, $remoteStarved], $o)['winner']->cooperativeId,
        'while locality-first reverses it, which is the trade-off being quantified');
});

$r->test('845. The least-recently-allocated stage actually decides something',
function (TestRunner $r) {
    $C = \Twiza\Allocation\Domain\Policy\V1\AllocationCandidate::class;
    $O = \Twiza\Allocation\Domain\Policy\V1\AllocationOpportunity::class;
    $P = \Twiza\Allocation\Domain\Policy\V1\SolidarityV1Policy::class;

    /* Deleting this stage entirely survived the suite: fairness usually
       decides first, and when it ties the hash resolves it, so no test ever
       observed the stage doing work. This one does. */
    $o = new $O('T845', 'P1', 1, 'CITY-1', 'PROV-1', 'REG-1');

    /* Identical deficit, identical locality — only the clock differs. */
    $long = $C::of('WAITING_LONGEST', 4, 8, 1, 'CITY-1', 'PROV-1', 'REG-1', 2, 10);
    $recent = $C::of('SERVED_RECENTLY', 4, 8, 99, 'CITY-1', 'PROV-1', 'REG-1', 2, 10);

    $result = (new $P())->choose([$long, $recent], $o);

    $r->assertSame('WAITING_LONGEST', $result['winner']->cooperativeId,
        'the cooperative that has waited longest wins the tie');
    $r->assert(in_array($P::R_LEAST_RECENTLY_ALLOCATED, $result['reasons'], true),
        'and the reason trace names the stage that decided it');
    $r->assert(!in_array($P::R_STABLE_HASH_TIEBREAK, $result['reasons'], true),
        'so the hash is never consulted — it is the LAST word, not the first');

    /* Reversed input, same answer: the stage is not reading row order. */
    $r->assertSame('WAITING_LONGEST',
        (new $P())->choose([$recent, $long], $o)['winner']->cooperativeId,
        'and it does not depend on which row came back first');

    /* With no history at all the stage abstains and the hash decides — never
       treating "never allocated" as "waiting since the beginning of time",
       which would duplicate the cold-start tier without its exposure rule. */
    $fresh = (new $P())->choose([
        $C::of('A', 4, 8, null, 'CITY-1', 'PROV-1', 'REG-1', 2, 10),
        $C::of('B', 4, 8, null, 'CITY-1', 'PROV-1', 'REG-1', 2, 10)], $o);

    $r->assert(in_array($P::R_STABLE_HASH_TIEBREAK, $fresh['reasons'], true),
        'with no allocation history the stage abstains and the hash decides');
});

$r->test('846. The simulation guard still consults the SAPI',
function (TestRunner $r) {
    $G = \Twiza\Allocation\Simulation\SimulationGuard::class;

    /* ┌──────────────────────────────────────────────────────────────────┐
       │  WHY THIS ONE IS SOURCE-SHAPED, AND SAYS SO.                     │
       │                                                                  │
       │  Replacing the guard body with `return true` survived every test │
       │  in this module: the suite runs in the CLI, where the honest     │
       │  answer is also true, so no behavioural assertion could tell the │
       │  two apart. PHP_SAPI cannot be changed in-process, so the only   │
       │  available proof is that the implementation still asks.          │
       └──────────────────────────────────────────────────────────────────┘ */
    $r->assert($G::isAllowedContext(), 'the CLI is permitted, which is where tests run');

    $source = preg_replace('!/\*.*?\*/!s', '',
        file_get_contents(_PS_MODULE_DIR_ . 'twizaallocation/src/Simulation/SimulationGuard.php'));

    $r->assert(strpos($source, 'PHP_' . 'SAPI') !== false,
        'and the guard decides by asking the SAPI, not by agreeing with everybody');
    $r->assert(preg_match('/function isAllowedContext\(\): bool\s*\{\s*return true;/', $source) === 0,
        'it is not a constant true wearing a guard\'s name');
    $r->assert(strpos($source, 'throw new \\RuntimeException') !== false,
        'and assertAllowed still refuses rather than warning');
});
$r->test('847. A rolling fairness window forgets an inherited imbalance (E7)',
function (TestRunner $r) {
    $S = \Twiza\Allocation\Simulation\V1\ScenarioLibrary::class;
    $R = \Twiza\Allocation\Simulation\V1\SimulationRun::class;
    $P = \Twiza\Allocation\Domain\Policy\V1\SolidarityV1Policy::class;

    /* S5 seeds a cooperative that was eligible forty times and chosen none,
       beside one that won twenty. Under LIFETIME counters the policy spends
       the whole run correcting that. Under any rolling window the seed is
       outside the window, both start level, and the forty times nobody chose
       it are simply forgotten. */
    $sc = $S::get('S5');

    $lifetime = $R::run($sc['world'], $sc['stream'], new $P(), $sc['eligible_for'], null);
    $rolling = $R::run($sc['world'], $sc['stream'], new $P(), $sc['eligible_for'], 20);

    $r->assertSame(10, $lifetime['fairness']['per_seller']['PASSED_OVER']['assignments'],
        'lifetime counters let the passed-over cooperative catch up');
    $r->assertSame(5, $rolling['fairness']['per_seller']['PASSED_OVER']['assignments'],
        'a rolling window splits evenly instead, as if the history never happened');

    /* Where there is no inherited imbalance the two agree, which is what makes
       the disagreement above attributable to the seed rather than to noise. */
    $long = $S::get('S23');
    $a = $R::run($long['world'], $long['stream'], new $P(), $long['eligible_for'], null);
    $b = $R::run($long['world'], $long['stream'], new $P(), $long['eligible_for'], 50);
    $r->assertSame($a['fairness']['gini'], $b['fairness']['gini'],
        'with no seeded imbalance a window of 50 is indistinguishable from lifetime');

    /* And a window short enough to be noisy is measurably WORSE, so nothing
       is bought by shortening it. */
    $short = $R::run($long['world'], $long['stream'], new $P(), $long['eligible_for'], 10);
    $r->assert($short['fairness']['longest_starvation_run']
        > $a['fairness']['longest_starvation_run'],
        'while a window of 10 starves cooperatives longer than lifetime does');

    /* The window never mutates the caller's world. */
    $r->assertSame(0, $sc['world'][0]->assignments->value(),
        'and the seeded world is untouched by either run');
});
/* ══════════════════════════════════════════════════════════════════════════
   GEO-2A — "nearest region" without a single coordinate.

   These tests verify STRUCTURE, not geography. They catch a mistyped border;
   they cannot catch a border that is wrong on the ground, and the class says
   so itself by reporting isSourced() === false.
   ══════════════════════════════════════════════════════════════════════════ */
$r->test('852. GEO-2F — the locality ladder grades distance by borders crossed',
function (TestRunner $r) {
    $C = \Twiza\Allocation\Domain\Policy\V1\AllocationCandidate::class;
    $O = \Twiza\Allocation\Domain\Policy\V1\AllocationOpportunity::class;
    $L = \Twiza\Allocation\Domain\Policy\V1\LocalityLadder::class;
    $A = \Twiza\Universe\Geography\Domain\RegionAdjacency::class;

    /* Customer in Casablanca-Settat, region 6. */
    $o = new $O('T852', 'P1', 1, 'CITY-1', 'PROV-1', '6');
    $seller = static function (string $region) use ($C) {
        return $C::of('S' . $region, 0, 0, null, 'CITY-9', 'PROV-9', $region, 2, 10);
    };

    /* ┌──────────────────────────────────────────────────────────────────┐
       │  THE MAP WAS CONFIRMED ON 2026-08-23, SO rank() NOW GRADES.      │
       │                                                                  │
       │  Until then this block asserted the opposite — that every        │
       │  non-matching region came back as a flat KNOWN_DIFFERENT — and   │
       │  it FAILED the moment isSourced() flipped. That failure was the  │
       │  activation working: one line changed a domain constant and the  │
       │  ladder's public entry point started answering differently.      │
       └──────────────────────────────────────────────────────────────────┘ */
    $r->assert($A::isSourced(), 'the map is confirmed');

    foreach ([['4', 1], ['7', 1], ['3', 2], ['2', 3], ['12', 5]] as [$elsewhere, $borders]) {
        $r->assertSame($L::SAME_REGION - $borders, $L::rank($seller($elsewhere), $o),
            'region ' . $elsewhere . ' now grades to ' . $borders . ' border(s) through rank()');
    }

    $r->assertSame($L::SAME_REGION, $L::rank($seller('6'), $o),
        'and a matching region is unaffected either way');

    /* rank() and gradedRank() must agree now that the map is sourced —
       otherwise one of them is reading a different world. */
    foreach (['6', '4', '3', '2', '12', '99'] as $region) {
        $r->assertSame($L::rank($seller($region), $o), $L::gradedRank($seller($region), $o),
            'rank() and gradedRank() agree for region ' . $region);
    }

    /* ── the graded scale, asserted directly ─────────────────────────── */
    $r->assertSame($L::SAME_REGION, $L::gradedRank($seller('6'), $o), 'same region stays top');

    foreach ([['4', 1], ['7', 1], ['3', 2], ['2', 3], ['10', 3], ['12', 5]] as [$region, $borders]) {
        $r->assertSame($L::SAME_REGION - $borders, $L::gradedRank($seller($region), $o),
            'region ' . $region . ' grades to ' . $borders . ' border(s)');
        $r->assertSame('LOCALITY_REGION_PLUS_' . $borders,
            $L::label($L::SAME_REGION - $borders), 'and labels itself readably');
    }

    /* ── THE COLLISION THAT THE FIRST ATTEMPT HAD ────────────────────── */
    $r->assert($L::SAME_REGION - 1 !== $L::KNOWN_DIFFERENT,
        'a neighbouring region is NOT the same rank as an unmeasurable one — '
        . 'the tier spacing exists precisely to keep those apart');
    $r->assert($L::SAME_REGION - 12 > $L::KNOWN_DIFFERENT,
        'and even the furthest measurable region outranks an unmeasured one, '
        . 'because unmeasured is not "very far", it is unknown');

    /* An unknown region id is measured as different, never graded. */
    $r->assertSame($L::KNOWN_DIFFERENT, $L::gradedRank($seller('99'), $o),
        'a region the map has never heard of falls to the floor');

    /* ── ABSTENTION IS UNTOUCHED BY ALL OF THIS (owner decision E-D) ─── */
    $noGeo = $C::of('BLANK', 0, 0, null, null, null, null, 2, 10);
    $r->assertSame($L::ABSTAIN, $L::rank($noGeo, $o), 'unknown geography still abstains');
    $r->assertSame($L::ABSTAIN, $L::gradedRank($noGeo, $o), 'in graded mode too');
    $r->assertSame(null, $L::ABSTAIN, 'and abstention is still null, never a number');

    /* The ordering the whole feature exists to produce. */
    $order = [];
    foreach (['6', '4', '3', '2', '12', '99'] as $region) {
        $order[$region] = $L::gradedRank($seller($region), $o);
    }
    $sorted = $order;
    arsort($sorted);
    /* PHP casts numeric string keys to integers, so the expectation is
       written as integers — the first version compared strings and failed
       for a reason that had nothing to do with geography. */
    $r->assertSame([6, 4, 3, 2, 12, 99], array_keys($sorted),
        'nearest to furthest: same, 1 border, 2, 3, 5, then unmeasured');
});

$r->test('853. Grading never disturbs a candidate that already matched',
function (TestRunner $r) {
    $C = \Twiza\Allocation\Domain\Policy\V1\AllocationCandidate::class;
    $O = \Twiza\Allocation\Domain\Policy\V1\AllocationOpportunity::class;
    $L = \Twiza\Allocation\Domain\Policy\V1\LocalityLadder::class;

    $o = new $O('T853', 'P1', 1, 'CITY-1', 'PROV-1', '6');

    /* City and province matches sit above every graded distance, so a seller
       in the customer's own city can never be beaten by one merely in a
       neighbouring region — which would be the obvious way to break this. */
    $sameCity = $C::of('CITY', 0, 0, null, 'CITY-1', 'PROV-1', '6', 2, 10);
    $sameProv = $C::of('PROV', 0, 0, null, 'CITY-8', 'PROV-1', '6', 2, 10);
    $oneBorder = $C::of('NEAR', 0, 0, null, 'CITY-9', 'PROV-9', '4', 2, 10);

    $r->assertSame($L::SAME_CITY, $L::gradedRank($sameCity, $o), 'same city ranks top');
    $r->assertSame($L::SAME_PROVINCE, $L::gradedRank($sameProv, $o), 'same province next');
    $r->assert($L::gradedRank($sameProv, $o) > $L::gradedRank($oneBorder, $o),
        'and a neighbouring region never outranks the customer\'s own province');
    $r->assert($L::SAME_REGION > $L::SAME_REGION - 1,
        'nor does a neighbour outrank the region itself');

    /* narrow() still keeps abstainers and never eliminates them (E-D). */
    $blank = $C::of('BLANK', 0, 0, null, null, null, null, 2, 10);
    $kept = array_map(static function ($c) { return $c->cooperativeId; },
        $L::narrow([$sameCity, $oneBorder, $blank], $o)['kept']);

    $r->assert(in_array('BLANK', $kept, true), 'the abstainer survives the stage');
    $r->assert(in_array('CITY', $kept, true), 'beside the best measured candidate');
    $r->assert(!in_array('NEAR', $kept, true), 'while a measurably worse one is narrowed out');
});
$r->test('859. Reason codes are identifiers, never sentences',
function (TestRunner $r) {
    $C = \Twiza\Allocation\Domain\Allocation\CandidateReason::class;

    $r->assert(count($C::all()) >= 18, 'the vocabulary is populated');

    foreach ($C::all() as $code) {
        $r->assert($C::isWellFormed($code), $code . ' is a namespaced identifier');
        $r->assert(strpos($code, ' ') === false, $code . ' contains no spaces');
        $r->assert(strtoupper($code) === $code, $code . ' is uppercase');
    }

    /* Four namespaces answering four different questions. Collapsing any two
       would undo work several phases exist to protect. */
    foreach (['ELIGIBILITY.', 'FACT.', 'ABSTAIN.', 'REFUSED.', 'SOURCE.'] as $ns) {
        $r->assert(count(array_filter($C::all(), static function ($c) use ($ns) {
            return strpos($c, $ns) === 0;
        })) > 0, $ns . ' is populated');
    }

    $r->assert($C::isExclusion($C::EXCLUDED_INSUFFICIENT_SELLABLE), 'an exclusion is recognised');
    $r->assert(!$C::isExclusion($C::ELIGIBLE), 'and passing is not an exclusion');
    $r->assert(!$C::isWellFormed('Le stock est insuffisant'),
        'a translated sentence is refused as an identifier');
});

$r->test('860. A snapshot is immutable and cooperative-grained',
function (TestRunner $r) {
    $S = \Twiza\Allocation\Domain\Allocation\CandidateSnapshot::class;
    $O = \Twiza\Allocation\Domain\Allocation\OpportunityInput::class;
    $C = \Twiza\Allocation\Domain\Allocation\CandidateReason::class;
    $MV = \Twiza\Solidarity\Domain\Facts\MeasuredValue::class;

    $facts = ['x' => $MV::measured(1, null, 'test', 'lifetime')];

    /* Offer ids are sorted and deduplicated, so identical marketplace facts
       produce byte-identical evidence whatever order SQL returned them in. */
    $a = new $S(303, [9, 3, 9, 7], true, [$C::ELIGIBLE], $facts);
    $r->assertSame([3, 7, 9], $a->offerIds(), 'offer evidence is sorted and deduplicated');
    $r->assertSame(3, $a->supportingOfferCount(), 'and counted for audit');

    /* A raw number cannot carry measured-vs-unobserved, so it is refused. */
    $threw = false;
    try { new $S(1, [1], true, [$C::ELIGIBLE], ['x' => 7]); }
    catch (\InvalidArgumentException $e) { $threw = true; }
    $r->assert($threw, 'a fact must be a MeasuredValue, never a bare number');

    /* Reason codes are validated at the boundary. */
    $threw = false;
    try { new $S(1, [1], true, ['stock trop faible'], $facts); }
    catch (\InvalidArgumentException $e) { $threw = true; }
    $r->assert($threw, 'a sentence is refused as a reason code');

    /* ONE COOPERATIVE, ONE CANDIDATE — enforced at the set boundary too. */
    $threw = false;
    try {
        new $O(1, 'k', 1, 0, 1, null, null, null,
            [new $S(303, [1], true, [$C::ELIGIBLE], $facts),
             new $S(303, [2], true, [$C::ELIGIBLE], $facts)]);
    } catch (\InvalidArgumentException $e) { $threw = true; }
    $r->assert($threw, 'the same cooperative cannot appear twice in one candidate set');
});

$r->test('861. Zero, one and many are all valid results',
function (TestRunner $r) {
    $M = new \Twiza\Allocation\Application\Allocation\CandidateMaterialiser(null, new \Twiza\Solidarity\Infrastructure\Allocation\CoreAllocationInputs());
    $C = \Twiza\Allocation\Domain\Allocation\CandidateReason::class;
    $syn = $C::SOURCE_SYNTHETIC;

    /* ZERO — a legitimate answer, not a failure and not a reason to invent
       a fallback. It is also the state of every opportunity this shop has. */
    $zero = $M->materialiseFrom([], 0, 'z', 1, 0, 1, 6, null, null, 2, $syn, [], []);
    $r->assertSame('ZERO', $zero->cardinality(), 'no offers means no candidates');
    $r->assertSame(0, $zero->eligibleCount(), 'and nothing eligible');
    $r->assert(in_array($C::EXCLUDED_NO_MATCHING_OFFER, $zero->reasons(), true),
        'with the reason stated');

    /* ONE — do not invent competition. */
    $one = $M->materialiseFrom([e2offer(11, 101)], 0, 'o', 1, 0, 1, 6, null, null, 2,
        $syn, [11 => [101 => 5]], []);
    $r->assertSame('ONE', $one->cardinality(), 'one cooperative is one candidate');
    $r->assertSame(1, $one->eligibleCount(), 'and it is eligible');

    /* MANY — every identity represented exactly once. */
    $rows = [];
    $stock = [];
    for ($i = 1; $i <= 10; ++$i) { $rows[] = e2offer($i, 100 + $i); $stock[$i] = [100 + $i => 5]; }
    $many = $M->materialiseFrom($rows, 0, 'm', 1, 0, 1, 6, null, null, 2, $syn, $stock, []);
    $r->assertSame('MANY', $many->cardinality(), 'ten cooperatives are many');
    $r->assertSame(10, $many->eligibleCount(), 'all ten eligible');
    $r->assertSame(10, count(array_unique(array_map(static function ($c) {
        return $c->cooperativeId(); }, $many->all()))), 'each identity exactly once');
});

$r->test('862. Duplicate offers buy no extra fairness identity',
function (TestRunner $r) {
    $M = new \Twiza\Allocation\Application\Allocation\CandidateMaterialiser(null, new \Twiza\Solidarity\Infrastructure\Allocation\CoreAllocationInputs());
    $C = \Twiza\Allocation\Domain\Allocation\CandidateReason::class;

    /* One cooperative, ten equivalent offers, against one with a single
       offer. The candidate count must be two, not eleven. */
    $rows = [e2offer(20, 900)];
    $stock = [20 => [900 => 5], 21 => []];
    for ($i = 1; $i <= 10; ++$i) { $rows[] = e2offer(21, 800 + $i); $stock[21][800 + $i] = 5; }

    $in = $M->materialiseFrom($rows, 0, 'd', 1, 0, 1, 6, null, null, 2,
        $C::SOURCE_SYNTHETIC, $stock, []);

    $r->assertSame(2, count($in->all()), 'eleven offers collapse to two cooperatives');
    $r->assertSame(2, $in->eligibleCount(), 'both eligible');

    $byId = [];
    foreach ($in->all() as $c) { $byId[$c->cooperativeId()] = $c; }
    $r->assertSame(10, $byId[21]->supportingOfferCount(), 'the evidence is kept');
    $r->assertSame(1, $byId[20]->supportingOfferCount(), 'for both');

    /* The count is evidence, never weight — no policy stage may read it. */
    $policy = file_get_contents(_PS_MODULE_DIR_ . 'twizaallocation/src/Domain/Policy/V1/SolidarityV1Policy.php');
    $r->assert(strpos($policy, 'supportingOfferCount') === false,
        'no policy stage reads the offer count');
});

$r->test('863. Hard eligibility fails closed, and every exclusion names a code',
function (TestRunner $r) {
    $M = new \Twiza\Allocation\Application\Allocation\CandidateMaterialiser(null, new \Twiza\Solidarity\Infrastructure\Allocation\CoreAllocationInputs());
    $C = \Twiza\Allocation\Domain\Allocation\CandidateReason::class;
    $syn = $C::SOURCE_SYNTHETIC;

    /* Sellable below demand. */
    $short = $M->materialiseFrom([e2offer(30, 300)], 0, 's', 1, 0, 5, 6, null, null, 2,
        $syn, [30 => [300 => 2]], []);
    $r->assertSame(0, $short->eligibleCount(), 'two units cannot serve five');
    $r->assert($short->all()[0]->hasReason($C::EXCLUDED_INSUFFICIENT_SELLABLE),
        'and the reason is named');

    /* Sellable UNKNOWN fails CLOSED — the one place an abstention may not
       pass, because the customer is who discovers nobody had the goods. */
    $unknown = $M->materialiseFrom([e2offer(31, 310)], 0, 'u', 1, 0, 1, 6, null, null, 2,
        $syn, [31 => []], []);
    $r->assertSame(0, $unknown->eligibleCount(), 'unknown stock is refused, not assumed');
    $r->assert($unknown->all()[0]->hasReason($C::EXCLUDED_SELLABLE_UNKNOWN),
        'with its own distinct code — not confused with "insufficient"');

    /* The canonical offer rule refuses, and its verdict is carried through. */
    $rule = $M->materialiseFrom([e2offer(32, 320, false, 'offer_not_approved')],
        0, 'r', 1, 0, 1, 6, null, null, 2, $syn, [32 => [320 => 99]], []);
    $r->assertSame(0, $rule->eligibleCount(), 'an unapproved offer is not eligible');
    $r->assert($rule->all()[0]->hasReason($C::EXCLUDED_OFFER_RULE), 'named as the offer rule');

    /* An excluded candidate is still CONSIDERED and its facts loaded, so the
       exclusion stays explainable rather than becoming an absence. */
    $r->assertSame(1, count($short->all()), 'the excluded candidate is still in the set');
    $r->assert(count($short->all()[0]->facts()) >= 6, 'with its facts loaded');
});

$r->test('864. Unknown is never a zero, and the state survives loading',
function (TestRunner $r) {
    $M = new \Twiza\Allocation\Application\Allocation\CandidateMaterialiser(null, new \Twiza\Solidarity\Infrastructure\Allocation\CoreAllocationInputs());
    $C = \Twiza\Allocation\Domain\Allocation\CandidateReason::class;
    $Mat = \Twiza\Allocation\Application\Allocation\CandidateMaterialiser::class;

    $in = $M->materialiseFrom([e2offer(40, 400)], 0, 'n', 1, 0, 1, 6, null, null, 2,
        $C::SOURCE_SYNTHETIC, [40 => [400 => 5]], []);
    $c = $in->all()[0];

    /* A synthetic cooperative has no governed history: the facts must come
       back UNOBSERVED, never as a measured zero. */
    foreach ([$Mat::F_ALLOCATIONS, $Mat::F_EXPOSURE, $Mat::F_LAST_ALLOCATED] as $key) {
        $fact = $c->fact($key);
        $r->assert($fact !== null, $key . ' is loaded');
        $r->assert(!$fact->isMeasured(), $key . ' is unobserved, not a measured zero');
    }

    /* Never allocated is not "allocated infinitely long ago". */
    $r->assert($c->hasReason($C::ABSTAIN_NEVER_ALLOCATED),
        'no allocation history abstains rather than reporting a date');

    /* Reaching for an unmeasured value throws rather than yielding a number. */
    $threw = false;
    try { $c->factValue($Mat::F_LAST_ALLOCATED); }
    catch (\LogicException $e) { $threw = true; }
    $r->assert($threw, 'an unmeasured fact throws instead of defaulting');

    /* Geography absent → unobserved and abstaining, not "far away". */
    $r->assert(!$c->fact($Mat::F_REGION)->isMeasured(), 'unknown region stays unknown');
    $r->assert($c->hasReason($C::ABSTAIN_REGION_UNKNOWN), 'and says so');
});

$r->test('865. The snapshot does not depend on the order rows arrived in',
function (TestRunner $r) {
    $M = new \Twiza\Allocation\Application\Allocation\CandidateMaterialiser(null, new \Twiza\Solidarity\Infrastructure\Allocation\CoreAllocationInputs());
    $C = \Twiza\Allocation\Domain\Allocation\CandidateReason::class;

    $rows = []; $stock = [];
    foreach ([7, 3, 11, 5] as $coop) {
        $rows[] = e2offer($coop, $coop * 10);
        $rows[] = e2offer($coop, $coop * 10 + 1);
        $stock[$coop] = [$coop * 10 => 4, $coop * 10 + 1 => 9];
    }

    $a = $M->materialiseFrom($rows, 0, 'p', 1, 0, 1, 6, null, null, 2, $C::SOURCE_SYNTHETIC, $stock, []);
    $b = $M->materialiseFrom(array_reverse($rows), 0, 'p', 1, 0, 1, 6, null, null, 2,
        $C::SOURCE_SYNTHETIC, $stock, []);

    $r->assertSame(json_encode($a->toArray()), json_encode($b->toArray()),
        'reversing the SQL row order produces an identical snapshot');
    $r->assertSame([3, 5, 7, 11], array_map(static function ($c) {
        return $c->cooperativeId(); }, $a->all()), 'the set is ordered stably by identity');
});

$r->test('866. E2 writes nothing and the policy reads nothing',
function (TestRunner $r) {
    $dir = _PS_MODULE_DIR_ . 'twizaallocation/src/';
    $strip = static function (string $p) {
        return preg_replace('!//.*!', '', preg_replace('!/\*.*?\*/!s', '',
            file_get_contents($p))); };

    /* No writer anywhere in the E2 classes. */
    foreach (['Application/Allocation/CandidateMaterialiser.php',
              'Domain/Allocation/CandidateSnapshot.php',
              'Domain/Allocation/OpportunityInput.php',
              'Domain/Allocation/CandidateReason.php'] as $file) {
        $code = $strip($dir . $file);
        foreach (['INSERT ', 'UPDATE ', 'DELETE ', '->insert(', '->update(', '->delete(',
                  '->execute('] as $writer) {
            $r->assert(strpos($code, $writer) === false,
                basename($file) . ' contains no ' . trim($writer));
        }
    }

    /* The allocation layer may not reach the assignment table at all — the
       guard that caught the first draft of this phase. */
    $mat = $strip($dir . 'Application/Allocation/CandidateMaterialiser.php');
    $r->assert(strpos($mat, 'ts_order_line' . '_assignment') === false,
        'the materialiser does not name the assignment table');

    /* The P17-C firewall: production code may not name the laboratory. */
    foreach (['Application/Allocation/CandidateMaterialiser.php',
              'Domain/Allocation/CandidateSnapshot.php',
              'Domain/Allocation/OpportunityInput.php'] as $file) {
        $r->assert(strpos($strip($dir . $file), 'Simulation' . '\\') === false,
            basename($file) . ' does not name the Simulation namespace');
    }

    /* And the policy still performs no loading of its own. */
    $policy = $strip($dir . 'Domain/Policy/V1/SolidarityV1Policy.php');
    foreach (['Db::', 'executeS', 'getValue', 'Repository', 'Context::'] as $needle) {
        $r->assert(strpos($policy, $needle) === false,
            'the policy does not reach for ' . $needle);
    }
});

$r->test('868. The production path loads the GOVERNED sellable figure',
function (TestRunner $r) {
    /* ┌──────────────────────────────────────────────────────────────────┐
       │  WHY THIS IS SOURCE-SHAPED, AND SAYS SO.                         │
       │                                                                  │
       │  Every other E2 test injects sellable quantities, which is what   │
       │  makes 0/1/N testable without production data — and it left the   │
       │  real loader uncovered. A mutation replacing it with an empty     │
       │  array survived the whole suite.                                 │
       │                                                                  │
       │  This suite has no production database, so the behaviour cannot   │
       │  be exercised here. What CAN be asserted is that the production   │
       │  path reaches the governed repository and not something else.     │
       └──────────────────────────────────────────────────────────────────┘ */
    $code = preg_replace('!/\*.*?\*/!s', '', file_get_contents(_PS_MODULE_DIR_ . 'twizaallocation/src/Application/Allocation/CandidateMaterialiser.php'));

    /* ADR-343 — the partner core answers, through the port. */
    $core = preg_replace('!/\*.*?\*/!s', '', file_get_contents(_PS_MODULE_DIR_
        . 'twizasolidarity/src/Infrastructure/Allocation/CoreAllocationInputs.php'));
    $r->assert(strpos($code, '$this->inputs()->governedSellable(') !== false
        && strpos($core, '$this->inventory->sellableByPoint(') !== false,
        'the production path calls the governed sellableByPoint (P17-D8.1)');
    $r->assert(strpos($code, '$this->sellableFor($cooperativeId, $idLang)') !== false,
        'and the materialiser actually invokes it when no override is supplied');

    /* It must NOT fall back to the observer's older movement sum, which
       predates P17-D8.1 and does not subtract held reservations — using it
       would let a cooperative pass on units already promised elsewhere. */
    $r->assert(strpos($code, 'sellableStockFor') === false,
        'and never the observer\'s pre-D8.1 movement sum');

    /* public_sellable, not raw_sellable: the floored figure is the one a
       customer could actually be sold. */
    $r->assert(strpos($code, "'public_sellable'") !== false,
        'the floored public figure is what eligibility uses');
    $r->assert(strpos($code, "'raw_sellable'") === false,
        'not the signed raw figure, which may be negative');
});
$r->test('867. The approved policy identity is unchanged by E2',
function (TestRunner $r) {
    $V = \Twiza\Allocation\Domain\Policy\V1\SolidarityV1Policy::class;

    /* If loading ever changes policy semantics, this is where it shows. */
    $r->assertSame('solidarity-v1-offline-1/1743361d8a95', (new $V())->identity(),
        'the owner-approved fingerprint still holds after E2');
    $r->assert(!\Twiza\Allocation\Domain\Policy\SolidarityAllocationPolicyV1::isOperational(),
        'and nothing became operational — the spec class, not the simulation policy');
});
/* ══════════════════════════════════════════════════════════════════════════
   P17-E3 — SHADOW POLICY RUNNER

   Shadow is EVIDENCE, never AUTHORITY. Every test below asks whether the
   answer is honest and whether it can leak into a real decision.
   ══════════════════════════════════════════════════════════════════════════ */

function e3snapshot(array $coops, int $quantity = 1, string $key = 'E3-KEY'): object
{
    $M = new \Twiza\Allocation\Application\Allocation\CandidateMaterialiser(null, new \Twiza\Solidarity\Infrastructure\Allocation\CoreAllocationInputs());
    $C = \Twiza\Allocation\Domain\Allocation\CandidateReason::class;
    $rows = []; $stock = []; $geo = [];

    foreach ($coops as $id => $spec) {
        $rows[] = ['id_ts_cooperative' => $id,
            'id_ts_cooperative_product_offer' => 9000 + $id,
            'is_eligible' => ($spec['eligible'] ?? true) ? 1 : 0,
            'eligibility_reason' => $spec['reason'] ?? ''];
        $stock[$id] = [9000 + $id => $spec['stock'] ?? 10];
        $geo[$id] = ['region' => $spec['region'] ?? 6,
            'province' => $spec['province'] ?? null, 'city' => $spec['city'] ?? null];
    }

    return $M->materialiseFrom($rows, 0, $key, 1, 0, $quantity, 6, 106, 2299, 2,
        $C::SOURCE_SYNTHETIC, $stock, $geo);
}

$r->test('869. Shadow answers zero, one and many honestly',
function (TestRunner $r) {
    $R = new \Twiza\Allocation\Simulation\V1\ShadowRunner();
    $S = \Twiza\Allocation\Simulation\V1\ShadowRunner::class;

    /* ZERO — not an error, not a fabricated seller. */
    $zero = $R->evaluate(e3snapshot([]));
    $r->assertSame($S::NO_ELIGIBLE_CANDIDATE, $zero['outcome'], 'nobody eligible');
    $r->assertSame(null, $zero['selected'], 'and nobody is invented');
    $r->assert(!$zero['competitive'], 'it is not a competitive decision');

    /* "No candidate existed" and "the policy declined" are different facts,
       and only the first carries E2's reasons explaining WHY nobody could
       serve it. A mutation collapsing the two survived until this asserted
       the trace rather than only the outcome. */
    $r->assert(in_array('RESULT.NO_ELIGIBLE_CANDIDATE', $zero['reasons'], true),
        'the zero case is named as no-candidate');
    $r->assert(!in_array('RESULT.POLICY_SELECTED_NONE', $zero['reasons'], true),
        'and NOT as the policy having declined');
    $r->assert(in_array('ELIGIBILITY.NO_MATCHING_OFFER', $zero['reasons'], true),
        'carrying E2\'s explanation of why nobody was eligible');

    /* ONE — a foregone conclusion, and labelled as one. Reporting it as a
       fairness outcome would claim the stages did work they never did. */
    $one = $R->evaluate(e3snapshot([501 => []]));
    $r->assertSame($S::SINGLE_ELIGIBLE, $one['outcome'], 'one eligible candidate');
    $r->assertSame(501, $one['selected'], 'and it is the one');
    $r->assert(!$one['competitive'], 'still NOT competitive');
    $r->assert(in_array('RESULT.NON_COMPETITIVE', $one['reasons'], true),
        'and the trace says so explicitly');

    /* MANY — the policy actually chose. */
    $many = $R->evaluate(e3snapshot([501 => [], 502 => [], 503 => []]));
    $r->assertSame($S::WOULD_SELECT, $many['outcome'], 'three candidates compete');
    $r->assert($many['selected'] !== null, 'a winner is named');
    $r->assert($many['competitive'], 'and it IS competitive');
    $r->assertSame(3, $many['candidates'], 'with the pool size recorded');
});

$r->test('870. Every result carries the approved policy identity',
function (TestRunner $r) {
    $R = new \Twiza\Allocation\Simulation\V1\ShadowRunner();

    foreach ([[], [501 => []], [501 => [], 502 => []]] as $coops) {
        $out = $R->evaluate(e3snapshot($coops));
        $r->assertSame('solidarity-v1-offline-1/1743361d8a95', $out['policy_id'],
            'the approved fingerprint is recorded, not merely "v1"');
        $r->assertSame('solidarity-v1-offline-1', $out['policy_version'], 'and the version');
        $r->assert($out['policy_parameters'] !== '', 'and the parameters that produced it');
        $r->assert(strlen($out['snapshot_fingerprint']) === 16,
            'with a fingerprint of what was evaluated');
    }
});

$r->test('871. The snapshot fingerprint is deterministic and order-independent',
function (TestRunner $r) {
    $R = new \Twiza\Allocation\Simulation\V1\ShadowRunner();
    $coops = [503 => [], 501 => [], 502 => []];

    $a = $R->evaluate(e3snapshot($coops));
    $b = $R->evaluate(e3snapshot($coops));
    $r->assertSame($a['snapshot_fingerprint'], $b['snapshot_fingerprint'],
        'the same facts fingerprint identically');
    $r->assertSame($a['selected'], $b['selected'], 'and select the same cooperative');

    /* Reordering the cooperatives must not change either. */
    $c = $R->evaluate(e3snapshot([501 => [], 502 => [], 503 => []]));
    $r->assertSame($a['snapshot_fingerprint'], $c['snapshot_fingerprint'],
        'row order does not change the fingerprint');
    $r->assertSame($a['selected'], $c['selected'], 'nor the winner');

    /* Different facts must fingerprint differently, or the identity is
       useless as provenance. */
    $d = $R->evaluate(e3snapshot([501 => [], 502 => []]));
    $r->assert($a['snapshot_fingerprint'] !== $d['snapshot_fingerprint'],
        'a different candidate set fingerprints differently');
});

$r->test('872. Unknown stays unknown all the way through the adapter',
function (TestRunner $r) {
    $A = \Twiza\Allocation\Domain\Policy\V1\ProductionSnapshotAdapter::class;
    $M = \Twiza\Allocation\Application\Allocation\CandidateMaterialiser::class;
    $F = \Twiza\Allocation\Domain\Policy\V1\FeatureValue::class;
    $MV = \Twiza\Solidarity\Domain\Facts\MeasuredValue::class;
    $MS = \Twiza\Solidarity\Domain\Facts\MeasurementState::class;

    /* The catalogue decides what absence means — not a list in the adapter. */
    $r->assert($A::absenceMeansZero($M::F_ALLOCATIONS),
        'no allocations IS zero allocations — small, not missing');
    $r->assert($A::absenceMeansZero($M::F_EXPOSURE), 'and so is no exposure');
    $r->assert(!$A::absenceMeansZero($M::F_REGION),
        'but an unrecorded region is not region zero');
    $r->assert(!$A::absenceMeansZero($M::F_LAST_ALLOCATED),
        'and never-allocated is not "allocated long ago"');

    $unobserved = $MV::unmeasured($MS::NO_OBSERVATIONS, 'test', 'lifetime');
    $r->assertSame($F::GOVERNED_ZERO,
        $A::translate($unobserved, $M::F_ALLOCATIONS)->state(), 'zero-absence becomes a governed zero');
    $r->assertSame($F::ABSTAIN_UNKNOWN,
        $A::translate($unobserved, $M::F_REGION)->state(), 'unknown-absence abstains');
    $r->assertSame($F::REFUSED_NO_EVIDENCE_PATH,
        $A::translate($MV::unmeasured($MS::NO_EVIDENCE_PATH, 't', 'lifetime'), $M::F_ALLOCATIONS)->state(),
        'no evidence path is refused, never zero');
    $r->assertSame($F::ABSTAIN_UNKNOWN, $A::translate(null, $M::F_REGION)->state(),
        'and a missing fact abstains rather than defaulting');

    /* Owner decisions E4 and E5: excluded features are ABSTAINED, not zeroed. */
    $cands = $A::candidates(e3snapshot([501 => []]));
    $r->assertSame($F::ABSTAIN_UNKNOWN, $cands[0]->declaredLeadTimeDays->state(),
        'lead time is excluded by abstaining, never by a zero (E4)');
});

$r->test('873. Shadow failure is isolated and leaks nothing',
function (TestRunner $r) {
    /* A policy that throws must not propagate: a shadow evaluation may never
       roll back an order, block a payment or stop a confirmation. */
    $exploding = new class {
        public function identity(): string { return 'solidarity-v1-offline-1/1743361d8a95'; }
        public function parameters(): array { return []; }
        public function choose(array $candidates, $opportunity): array
        {
            throw new \RuntimeException('customer email hicham@example.com leaked here');
        }
    };

    $out = (new \Twiza\Allocation\Simulation\V1\ShadowRunner($exploding))
        ->evaluate(e3snapshot([501 => [], 502 => []]));

    $r->assertSame(\Twiza\Allocation\Simulation\V1\ShadowRunner::SHADOW_FAILED,
        $out['outcome'], 'the failure is classified, not thrown');
    $r->assertSame(null, $out['selected'], 'and nobody is selected');
    $r->assert(in_array('ERROR.RUNTIMEEXCEPTION', $out['reasons'], true),
        'the class is recorded');
    $r->assert(strpos($out['explanation'], 'hicham@example.com') === false,
        'but the message is NOT — it could carry customer data');
    $r->assert($out['policy_id'] !== '', 'and the result is still traceable');
});

$r->test('874. Shadow is evidence, never authority',
function (TestRunner $r) {
    $checks = (new \Twiza\Allocation\Infrastructure\Persistence\ShadowIntegrityRepository())->runAll();
    $r->assertSame(6, count($checks), 'six checks guard the boundary');

    $byKey = [];
    foreach ($checks as $c) { $byKey[$c['key']] = $c; }

    foreach (['shadow_read_as_authority', 'shadow_writes_assignment',
              'shadow_row_without_policy_identity', 'shadow_idempotency_key_missing',
              'shadow_operational_mode_reachable'] as $key) {
        $r->assert(isset($byKey[$key]), $key . ' is present');
        $r->assertSame(0, (int) $byKey[$key]['count'], $key . ': ' . $byKey[$key]['sample']);
        $r->assertSame('error', $byKey[$key]['severity'], $key . ' is an error');
    }

    /* The explanation column is varchar(255); a trace must be compacted, not
       silently truncated into a broken token. */
    $R = new \Twiza\Allocation\Simulation\V1\ShadowRunner();
    foreach ([[], [501 => []], [501 => [], 502 => [], 503 => []]] as $coops) {
        $out = $R->evaluate(e3snapshot($coops));
        $r->assert(strlen($out['explanation']) <= 255,
            'the explanation fits the column (' . strlen($out['explanation']) . ')');
    }
});
$r->test('875. Shadow metrics report exposure first and Gini last',
function (TestRunner $r) {
    /* SOURCE-SHAPED, and therefore weaker than a behavioural assertion: the
       unit suite runs against stubs with no ts_allocation_shadow table, so
       the live branch below cannot fire here. The source assertions run
       unconditionally so this test cannot report health without having
       checked anything. */
    $code = preg_replace('!/\*.*?\*/!s', '', file_get_contents(_PS_MODULE_DIR_ . 'twizaallocation/src/Infrastructure/Persistence/ShadowObservationRepository.php'));

    /* Gini must never appear under a bare name that could be quoted as a
       fairness verdict; P17-E1 measured it reporting an exposure-normalised
       policy as LESS equal than a naive one. */
    $r->assert(strpos($code, "'gini_SECONDARY'") !== false,
        'the Gini key names its own rank');
    $r->assert(preg_match("/'gini'\s*=>/", $code) === 0,
        'and no unqualified "gini" key exists to quote out of context');
    /* The key existing is not enough — it must actually warn. A mutation
       that turned the text into 'OK …' survived an existence check. */
    $r->assert(preg_match("/'gini_warning'\s*=>\s*'SECONDARY/", $code) === 1,
        'the warning beside it opens by naming itself SECONDARY');
    $r->assert(stripos($code, 'ignores exposure') !== false,
        'and says WHY raw Gini misleads, not merely that it does');

    /* Exposure comes from observation, never from the shadow ledger, or the
       metric would measure E3 looking rather than the shop selling. */
    $r->assert(strpos($code, 'expected_shortfall') !== false,
        'per-seller shortfall is reported');
    $r->assert(strpos($code, 'NATURAL_PRODUCTION') !== false,
        'output is labelled natural evidence');

    /* Read-only: the reporter may not carry a writing verb at all. */
    foreach (['INSERT', 'UPDATE ', 'DELETE', 'REPLACE'] as $verb) {
        $r->assert(stripos($code, $verb) === false,
            'the reporter contains no ' . trim($verb));
    }

    /* Zero competition must read as INSUFFICIENT, not as a clean bill. */
    $r->assert(strpos($code, 'INSUFFICIENT') !== false,
        'insufficiency is a stated outcome');

    /* CALL-SITE GUARD, and weaker than test 878 on purpose. 878 proves the
       predicate classifies correctly; nothing in this suite can prove the
       aggregation loop USES it, because that loop needs a shadow table and
       the stubs have no database. A mutation replacing the call with a
       literal true survived every behavioural assertion available here. */
    $r->assert(strpos($code, 'self::isCompetitive($id, $trace)') !== false,
        'the aggregation loop classifies via the tested predicate');
    $r->assert(preg_match("/RESULT\.NON_COMPETITIVE'\)\s*!==\s*false\)\s*\{\s*\+\+\\\$nonCompetitive/", $code) === 0,
        'and does not re-derive the marker test inline beside it');

    $m = (new \Twiza\Allocation\Infrastructure\Persistence\ShadowObservationRepository())
        ->metrics();

    if (empty($m['available'])) {
        $r->assert(isset($m['reason']),
            'with no table, unavailability is explained rather than reported as zero');

        return;
    }

    foreach (['competitive_decisions', 'non_competitive_decisions', 'no_selection',
              'cold_start_incidence', 'tie_break_invoked', 'per_seller',
              'locality', 'calibration', 'gini_SECONDARY'] as $key) {
        $r->assert(array_key_exists($key, $m), $key . ' is reported');
    }
    if ((int) $m['competitive_decisions'] === 0) {
        $r->assert(strpos($m['calibration'], 'INSUFFICIENT') === 0,
            'zero competitive decisions reads as INSUFFICIENT');
    }
});

$r->test('876. The shadow CLI refuses a drifted policy and never writes on its own',
function (TestRunner $r) {
    $cli = preg_replace('!/\*.*?\*/!s', '', file_get_contents(
        _PS_MODULE_DIR_ . 'twizaallocation/cli/shadow-v1.php'));

    /* A shadow row is worthless unless it can be proved to have come from the
       approved parameter set, so drift refuses rather than recording under a
       name that no longer means what it meant. */
    $r->assert(strpos($cli, '$identity !== $approved') !== false,
        'the CLI compares the running identity against the approved one');
    $r->assert(strpos($cli, 'REFUSING TO RUN') !== false, 'and refuses on drift');
    $r->assert(strpos($cli, 'solidarity-v1-offline-1/1743361d8a95') !== false,
        'against the frozen fingerprint, written out in full');

    /* Writing requires an explicit operator flag. Default is dry run. */
    $r->assert(strpos($cli, "isset(\$opts['write'])") !== false,
        'writing is gated by an explicit --write');
    $r->assert(strpos($cli, 'if (!$write) {') !== false,
        'and the persistence call is skipped without it');

    /* CLI only — the guard, not merely a comment. */
    $r->assert(strpos($cli, "PHP_SAPI !== 'cli'") !== false, 'it refuses a web SAPI');
    $r->assert(strpos($cli, 'SimulationGuard::assertAllowed()') !== false,
        'and asserts the laboratory guard as well');

    /* It must not reach any operational writer. */
    foreach (['ts_order_line' . '_assignment', 'ts_stock' . '_movement',
              'ts_' . 'reservation'] as $forbidden) {
        $r->assert(strpos($cli, $forbidden) === false,
            'the CLI does not name ' . $forbidden);
    }
});

$r->test('877. E3 preserves the policy trace rather than re-deriving it',
function (TestRunner $r) {
    /* The stage ORDERING — cold start, fairness deficit, locality, least
       recently allocated, stable hash — is proven exhaustively in P17-E1
       across 25 scenarios and is deliberately NOT re-proven here. What E3
       must show is that it consumes that behaviour instead of
       reimplementing it, and that the trace survives into the record. */
    $runner = preg_replace('!/\*.*?\*/!s', '', file_get_contents(
        _PS_MODULE_DIR_ . 'twizaallocation/src/Simulation/V1/ShadowRunner.php'));

    foreach (['COLD_START', 'FAIRNESS_DEFICIT', 'LOCALITY', 'expected_shortfall',
              'cold_start_threshold'] as $reimplemented) {
        $r->assert(strpos($runner, $reimplemented) === false,
            'the runner does not reimplement ' . $reimplemented);
    }

    $r->assert(strpos($runner, "'STAGE.' . \$r") !== false,
        'it prefixes and preserves whatever stages the policy reports');

    /* And the trace does reach the result for a real decision. */
    $out = (new \Twiza\Allocation\Simulation\V1\ShadowRunner())
        ->evaluate(e3snapshot([601 => [], 602 => []]));
    $stages = array_filter($out['reasons'], static function (string $x): bool {
        return strpos($x, 'STAGE.') === 0;
    });
    $r->assert($stages !== [], 'a competitive decision carries its stage trace');
    $r->assert(in_array('STAGE.ELIGIBLE', $stages, true), 'starting with eligibility');
});
$r->test('878. A foregone conclusion is not evidence about fairness',
function (TestRunner $r) {
    $C = '\Twiza\Allocation\Infrastructure\Persistence\ShadowObservationRepository';

    /* This is the headline number an owner would read to decide whether V1
       has been validated, so it is asserted behaviourally rather than by
       source shape. A mutation merging the two counts survived an earlier
       source-only check. */

    /* Selected, with no NON_COMPETITIVE marker: somebody was passed over. */
    $r->assertSame(true, $C::isCompetitive(7,
        'STAGE.ELIGIBLE|STAGE.FAIRNESS_DEFICIT|RESULT.POLICY_SELECTED'),
        'choosing between rivals is a fairness outcome');

    /* Selected, but it was the only eligible candidate. Nobody lost. */
    $r->assertSame(false, $C::isCompetitive(7,
        'STAGE.ELIGIBLE|RESULT.NON_COMPETITIVE|RESULT.POLICY_SELECTED'),
        'a sole eligible candidate is a foregone conclusion, not evidence');

    /* Nothing selected — not competition either way. */
    $r->assertSame(false, $C::isCompetitive(null, 'RESULT.NO_ELIGIBLE_CANDIDATE'),
        'no selection is not a competitive decision');
    $r->assertSame(false, $C::isCompetitive(null, 'RESULT.POLICY_SELECTED_NONE'),
        'and neither is the policy declining to select');

    /* The marker must be read, not merely the selection: a null winner with a
       competitive-looking trace still counts as nothing. */
    $r->assertSame(false, $C::isCompetitive(null,
        'STAGE.FAIRNESS_DEFICIT|STAGE.STABLE_HASH_TIEBREAK'),
        'a rich trace without a winner is still not a decision');
});
/* ═══════════════ P17-E4 — the governed operational allocator ═══════════════ */

/** A candidate with everything measured unless the caller says otherwise. */
function e4_candidate(string $id, array $o = [])
{
    $F = '\Twiza\Allocation\Domain\Policy\V1\FeatureValue';
    $v = static function ($x) use ($F) {
        return $x === null ? $F::abstain() : $F::measured($x);
    };

    return new \Twiza\Allocation\Domain\Policy\V1\AllocationCandidate(
        $id, 'offer-' . $id,
        $v($o['assignments'] ?? 0),
        $v($o['exposure'] ?? 0),
        array_key_exists('last', $o) && $o['last'] === null ? $F::abstain() : $v($o['last'] ?? 0),
        $v($o['city'] ?? null), $v($o['province'] ?? null), $v($o['region'] ?? null),
        $F::refused(), $v($o['sellable'] ?? 10));
}

function e4_opportunity(array $o = [])
{
    return new \Twiza\Allocation\Domain\Policy\V1\AllocationOpportunity(
        $o['key'] ?? 'op-1', $o['product'] ?? 'p-1', $o['qty'] ?? 1,
        $o['city'] ?? null, $o['province'] ?? null, $o['region'] ?? null);
}

$r->test('879. The operational allocator runs the frozen policy, unchanged',
function (TestRunner $r) {
    $S = '\Twiza\Allocation\Application\Allocation\OperationalAllocationService';
    $policy = new \Twiza\Allocation\Domain\Policy\V1\SolidarityV1Policy();

    /* The identity the allocator refuses to run without is the identity the
       policy actually has. A constant that drifted from the object it guards
       would be a gate that opens for anything. */
    $r->assertSame($policy->identity(), $S::APPROVED_POLICY_IDENTITY,
        'the approved identity is the running identity');
    $r->assertSame('solidarity-v1-offline-1/1743361d8a95', $S::APPROVED_POLICY_IDENTITY,
        'and it is the fingerprint the owner froze');

    /* §46, §48 — the frozen owner decisions, read off the live parameters
       rather than restated. */
    $p = $policy->parameters();
    $r->assertSame('expected_shortfall', $p['deficit_formula'],
        'E3: expected_shortfall is the operational fairness input');
    $r->assertSame(1, $p['cold_start_threshold'], 'E2: cold start threshold is 1');
    $r->assertSame(false, $p['locality_before_fairness'], 'E1: fairness comes before locality');
    $r->assertSame(false, $p['use_lead_time'], 'E4: lead time is excluded');
    $r->assertSame(false, $p['use_capacity_margin'], 'E5: capacity margin is excluded');

    /* share_gap exists, and is not what runs. */
    $r->assert(in_array('share_gap', \Twiza\Allocation\Domain\Policy\V1\DeficitFormula::all(), true),
        'share_gap is still available as a diagnostic');
    $r->assertSame('expected_shortfall',
        \Twiza\Allocation\Domain\Policy\V1\DeficitFormula::recommended(),
        'but expected_shortfall is the recommended one');
});

$r->test('880. D/E  Fairness deficit picks the cooperative that has been served least',
function (TestRunner $r) {
    $policy = new \Twiza\Allocation\Domain\Policy\V1\SolidarityV1Policy();

    /* Both past cold start, so the fairness stage is what speaks. B has been
       exposed as often as A but allocated far less: its expected shortfall is
       larger, and expected shortfall is what E3 froze as primary. */
    $out = $policy->choose([
        e4_candidate('A', ['assignments' => 8, 'exposure' => 10, 'region' => 'R1']),
        e4_candidate('B', ['assignments' => 2, 'exposure' => 10, 'region' => 'R1']),
    ], e4_opportunity(['region' => 'R1']));

    $r->assertSame('B', $out['winner']->cooperativeId,
        'the disadvantaged cooperative wins on deficit');
    $r->assert(in_array('FAIRNESS_DEFICIT_HIGHER', $out['reasons'], true),
        'and the decision says fairness is why: ' . implode(',', $out['reasons']));
});

$r->test('881. F  Locality never speaks before fairness has finished',
function (TestRunner $r) {
    $policy = new \Twiza\Allocation\Domain\Policy\V1\SolidarityV1Policy();

    /* A is in the customer's own region and would win any proximity contest.
       B is a region away and carries the larger shortfall. Fairness first
       means B, and a module that answered A would have quietly reordered the
       stages the owner approved. */
    $out = $policy->choose([
        e4_candidate('A', ['assignments' => 9, 'exposure' => 10, 'region' => 'R1']),
        e4_candidate('B', ['assignments' => 1, 'exposure' => 10, 'region' => 'R2']),
    ], e4_opportunity(['region' => 'R1']));

    $r->assertSame('B', $out['winner']->cooperativeId,
        'the further, more-deserving cooperative wins');
    $r->assert(!in_array('LOCALITY', $out['reasons'], true),
        'and locality never got to speak');

    /* Now make the fairness stage a tie. Locality decides, and only then. */
    $tied = $policy->choose([
        e4_candidate('A', ['assignments' => 5, 'exposure' => 10, 'region' => 'R1']),
        e4_candidate('B', ['assignments' => 5, 'exposure' => 10, 'region' => 'R2']),
    ], e4_opportunity(['region' => 'R1']));

    $r->assertSame('A', $tied['winner']->cooperativeId, 'the nearer one wins a fairness tie');
    $r->assert(in_array('LOCALITY_SAME_REGION', $tied['reasons'], true),
        'and the reason names the TIER it matched, not just "locality": '
        . implode(',', $tied['reasons']));
});

$r->test('882. Unknown geography abstains — neither rewarded nor punished',
function (TestRunner $r) {
    $policy = new \Twiza\Allocation\Domain\Policy\V1\SolidarityV1Policy();

    /* A has no region on file; B is in the customer's own region.
       I expected B to win outright. The ladder deliberately does something
       narrower, and it is right: an abstainer is KEPT in the pool beside the
       best-located candidate rather than eliminated. Unknown must not become
       zero distance — it must also not become a disqualification, because the
       cooperative did nothing wrong by having a fact nobody has measured. */
    $out = $policy->choose([
        e4_candidate('A', ['assignments' => 5, 'exposure' => 10, 'region' => null]),
        e4_candidate('B', ['assignments' => 5, 'exposure' => 10, 'region' => 'R1']),
    ], e4_opportunity(['region' => 'R1']));

    /* What must NOT happen: the abstainer winning ON PROXIMITY, which is what
       treating null as zero distance would produce. */
    $r->assert(!in_array('LOCALITY_SAME_CITY', $out['reasons'], true)
        && !in_array('LOCALITY_SAME_PROVINCE', $out['reasons'], true)
        && !in_array('LOCALITY_SAME_REGION', $out['reasons'], true),
        'locality did not claim to decide between a known and an unknown: '
        . implode(',', $out['reasons']));

    /* Both survive, so the deterministic tie-break settles it. */
    $r->assert(in_array('STABLE_HASH_TIEBREAK', $out['reasons'], true)
        || in_array('LEAST_RECENTLY_ALLOCATED', $out['reasons'], true),
        'and the decision falls to the deterministic tie-break');

    /* And an abstainer is not silently dropped from consideration. */
    $ladder = \Twiza\Allocation\Domain\Policy\V1\LocalityLadder::narrow([
        e4_candidate('A', ['region' => null]),
        e4_candidate('B', ['region' => 'R1']),
    ], e4_opportunity(['region' => 'R1']));

    $r->assertSame(2, count($ladder['kept']), 'the abstainer stays in the pool');
    $r->assertSame(1, $ladder['abstained'], 'and is counted as having abstained');
});

$r->test('883. G/H  A tie falls to least-recently-allocated, then to a stable hash',
function (TestRunner $r) {
    $policy = new \Twiza\Allocation\Domain\Policy\V1\SolidarityV1Policy();

    /* Identical on fairness and locality; A was served more recently. */
    $lra = $policy->choose([
        e4_candidate('A', ['assignments' => 5, 'exposure' => 10, 'region' => 'R1', 'last' => 2000]),
        e4_candidate('B', ['assignments' => 5, 'exposure' => 10, 'region' => 'R1', 'last' => 1000]),
    ], e4_opportunity(['region' => 'R1']));

    $r->assertSame('B', $lra['winner']->cooperativeId, 'the one waiting longest wins');
    $r->assert(in_array('LEAST_RECENTLY_ALLOCATED', $lra['reasons'], true),
        'named: ' . implode(',', $lra['reasons']));

    /* Identical on everything, including when they were last served. */
    $make = static function () {
        return [e4_candidate('A', ['assignments' => 5, 'exposure' => 10, 'region' => 'R1', 'last' => 1000]),
            e4_candidate('B', ['assignments' => 5, 'exposure' => 10, 'region' => 'R1', 'last' => 1000])];
    };

    $first = $policy->choose($make(), e4_opportunity(['region' => 'R1']));
    $r->assert(in_array('STABLE_HASH_TIEBREAK', $first['reasons'], true),
        'the hash breaks a total tie');

    /* §49 — same input, same answer; and reversing the list must not change it. */
    for ($i = 0; $i < 5; $i++) {
        $again = $policy->choose($make(), e4_opportunity(['region' => 'R1']));
        $r->assertSame($first['winner']->cooperativeId, $again['winner']->cooperativeId,
            'repeated evaluation returns the same winner');
    }

    $reversed = $policy->choose(array_reverse($make()), e4_opportunity(['region' => 'R1']));
    $r->assertSame($first['winner']->cooperativeId, $reversed['winner']->cooperativeId,
        'and permuting the candidates does not change it');
});

$r->test('884. E  Cold start lifts the passed-over, never the merely absent',
function (TestRunner $r) {
    $policy = new \Twiza\Allocation\Domain\Policy\V1\SolidarityV1Policy();

    /* B has been eligible three times and served none. A has been exposed
       nine times and served eight.

       I first wrote B with ZERO exposure and expected cold start to lift
       it. The policy refuses, deliberately: the stage requires exposure
       >= threshold AND no allocations, so a cooperative nobody has ever
       been able to choose gets no priority at all. Otherwise registering
       a shell cooperative would be the cheapest way to buy the front of
       the queue — and "never exposed" would be read as "repeatedly
       passed over", which is exactly what §45 forbids. */
    $out = $policy->choose([
        e4_candidate('A', ['assignments' => 8, 'exposure' => 9, 'region' => 'R1']),
        e4_candidate('B', ['assignments' => 0, 'exposure' => 3, 'region' => 'R1']),
    ], e4_opportunity(['region' => 'R1']));

    $r->assertSame('B', $out['winner']->cooperativeId, 'the newcomer is brought in');
    $r->assert(in_array('COLD_START_TIER', $out['reasons'], true),
        'and the reason names cold start: ' . implode(',', $out['reasons']));

    /* Threshold 1: one exposure is enough to leave the tier, so "never
       exposed" and "passed over once" are not the same thing. */
    $r->assertSame(1, $policy->parameters()['cold_start_threshold'],
        'the approved threshold is 1');

    /* The other half of §45, asserted rather than described: a cooperative
       with no exposure at all is NOT lifted. */
    $never = $policy->choose([
        e4_candidate('A', ['assignments' => 8, 'exposure' => 9, 'region' => 'R1']),
        e4_candidate('C', ['assignments' => 0, 'exposure' => 0, 'region' => 'R1']),
    ], e4_opportunity(['region' => 'R1']));

    $r->assert(!in_array('COLD_START_TIER', $never['reasons'], true),
        'no exposure is not the same as being passed over: '
        . implode(',', $never['reasons']));
});
$r->test('885. Only a committed allocation may become fairness history',
function (TestRunner $r) {
    $O = '\Twiza\Allocation\Domain\Allocation\OperationalOutcome';

    /* The whole point of the vocabulary: two outcomes wrote something, and
       twelve did not. If a failed attempt could count, a cooperative could be
       credited for allocations it never received — and retrying would be the
       cheapest way to inflate a fairness record. */
    $committed = [];

    foreach ($O::all() as $outcome) {
        if ($O::isCommitted($outcome)) { $committed[] = $outcome; }
    }

    $r->assertSame([$O::SINGLE_ELIGIBLE, $O::SELECTED], array_values(array_intersect(
        [$O::SINGLE_ELIGIBLE, $O::SELECTED], $committed)), 'both committing outcomes count');
    $r->assertSame(2, count($committed), 'and nothing else does: ' . implode(',', $committed));

    foreach ([$O::REVALIDATION_FAILED, $O::CONCURRENT_CONFLICT, $O::RETRY_EXHAUSTED,
              $O::RESERVATION_FAILED, $O::ALREADY_ASSIGNED, $O::DRY_RUN,
              $O::OPERATIONAL_DISABLED, $O::PILOT_SCOPE_REJECTED,
              $O::NO_ELIGIBLE_CANDIDATE, $O::INVALID_EXECUTION_MODE] as $no) {
        $r->assert(!$O::isCommitted($no), $no . ' is not fairness history');
    }

    /* Competitive is narrower than committed: a sole candidate committed, but
       nobody was passed over, so it is not evidence about fairness. */
    $r->assert($O::isCompetitive($O::SELECTED), 'a contested decision is competitive');
    $r->assert(!$O::isCompetitive($O::SINGLE_ELIGIBLE),
        'a sole eligible candidate is committed but NOT competitive');

    /* Retry only where a fresh snapshot could honestly change the answer. */
    foreach ([$O::REVALIDATION_FAILED, $O::CONCURRENT_CONFLICT, $O::RESERVATION_FAILED] as $yes) {
        $r->assert($O::mayRetry($yes), $yes . ' may be retried — the world moved');
    }

    foreach ([$O::OPERATIONAL_DISABLED, $O::PILOT_SCOPE_REJECTED, $O::ALREADY_ASSIGNED,
              $O::INVALID_EXECUTION_MODE, $O::NO_ELIGIBLE_CANDIDATE, $O::RETRY_EXHAUSTED,
              $O::DRY_RUN, $O::OPPORTUNITY_MISSING, $O::LINE_NOT_ALLOCATABLE] as $no) {
        $r->assert(!$O::mayRetry($no),
            $no . ' says the same thing next time — retrying it is a loop');
    }

    $r->assert(!$O::isValid('assigned'), 'an unnamed outcome is refused');
    $r->assert(!$O::isValid(null), 'and so is none at all');
});

$r->test('886. Both locks default closed, and the second one admits nobody',
function (TestRunner $r) {
    $G = '\Twiza\Allocation\Domain\Allocation\OperationalAllocationGate';
    $O = '\Twiza\Allocation\Domain\Allocation\OperationalOutcome';

    /* Off is what a missing configuration row means, and off is what anything
       that is not exactly '1' means. A switch that reads 'true' as enabled
       turns itself on for a typo. */
    foreach ([null, false, '', '0', 'true', 'yes', 'on', 'TRUE', ' 1'] as $notEnabled) {
        $r->assert(!$G::isEnabled($notEnabled),
            var_export($notEnabled, true) . ' does not enable allocation');
    }

    $r->assert($G::isEnabled('1'), "the string '1' opens it");

    /* A numeric one opens it too, and that is deliberate. What the gate
       guards against is a value that merely LOOKS affirmative — 'true',
       'yes', 'on' — because those are how a typo or a half-remembered
       convention turns a switch on by accident. An actual 1 is not that. */
    $r->assert($G::isEnabled(1), 'and so does an integer one');
    $r->assert($G::isEnabled(1.0), 'and a float one');

    /* An empty scope admits nobody — so enabling without scoping allocates
       nothing, which is the difference between a default that is merely off
       and one that is harmless. */
    foreach ([null, false, '', '   ', ',', '0', 'all', 'abc'] as $empty) {
        $r->assertSame([], $G::pilotIds($empty),
            var_export($empty, true) . ' scopes in nobody');
        $r->assert(!$G::isInScope(14, $empty), 'and admits no opportunity');
    }

    $r->assertSame([14, 15], $G::pilotIds('14,15'), 'a list is parsed');
    $r->assertSame([14], $G::pilotIds('14,14, 14 '), 'duplicates and spaces collapse');
    $r->assertSame([14], $G::pilotIds('14,-2,0,x'), 'and rubbish is dropped, not guessed');
    $r->assert($G::isInScope(14, '14,15'), 'a named opportunity is in scope');
    $r->assert(!$G::isInScope(16, '14,15'), 'an unnamed one is not');
    $r->assert(!$G::isInScope(0, '*'), 'and there is no opportunity zero');

    /* The unbounded scope exists for E5 to use deliberately. */
    $r->assert($G::isInScope(999, '*'), 'the wildcard opens everything');
    $r->assert(!$G::pilotIsUnbounded('14'), 'a list is not the wildcard');

    /* Order matters: the operator must learn WHICH lock stopped them. */
    $r->assertSame($O::OPERATIONAL_DISABLED, $G::refuse(14, '0', '14'),
        'a disabled module reports being disabled, not out of scope');
    $r->assertSame($O::PILOT_SCOPE_REJECTED, $G::refuse(14, '1', ''),
        'an enabled module with an empty scope reports the scope');
    $r->assertSame(null, $G::refuse(14, '1', '14'), 'both open means proceed');

    /* What this phase must leave behind (§37). */
    /* P17-E5 added the third lock: which execution modes rollout may commit.
       All three are absent-safe by design — a fresh install declares none of
       them and the gate still reads off, empty and twiza_stock-only. That is
       why they are not in the configuration inventory, which tests 7 and 94
       hold to six keys. */
    $r->assertSame(['TS_ALLOCATION_OPERATIONAL_ENABLED' => '0',
        'TS_ALLOCATION_OPERATIONAL_PILOT' => '',
        'TS_ALLOCATION_OPERATIONAL_MODES' => 'twiza_stock'], $G::safeDefaults(),
        'the safe default is off, empty, and the one proved mode');

    /* Absence must behave exactly like the declared default. */
    $r->assert(!$G::isEnabled(false), 'an absent switch is off');
    $r->assertSame([], $G::pilotIds(false), 'an absent scope admits nobody');
    $r->assertSame(['twiza_stock'], $G::allowedModes(false),
        'and an absent mode list is the proved mode alone');

    /* It is NOT the observation switch. */
    $r->assertSame([], \Twiza\Allocation\Domain\Allocation\ObservationMode::operationalModes(),
        'observation still has no mode that allocates');
    $r->assert($G::CFG_ENABLED !== \Twiza\Allocation\Application\Allocation\AllocationOpportunityObserver::CFG_MODE,
        'and the two switches are different keys');
});

$r->test('887. The allocator cannot read shadow, and shadow cannot assign',
function (TestRunner $r) {
    $code = strip_php_comments((string) file_get_contents(_PS_MODULE_DIR_ . 'twizaallocation/src/Application/Allocation/OperationalAllocationService.php'));

    /* §8 — operational selection comes from current governed facts, never from
       what a policy once said it would have done. Assembled from parts so this
       assertion does not become the thing it is looking for (ADR-165). */
    foreach (['ts_allocation' . '_shadow', 'Shadow' . 'Runner', 'Shadow' . 'ObservationRepository',
              'would_select'] as $needle) {
        $r->assert(strpos($code, $needle) === false,
            'the allocator does not reach ' . $needle);
    }

    /* And it does not name the laboratory either — the P17-C firewall covers
       the whole of src/, and E4 is the reason the policy left it. */
    $r->assert(strpos($code, 'Simulation\\') === false,
        'nor the simulation namespace');
    $r->assert(strpos($code, 'Domain\Policy\V1\SolidarityV1Policy') !== false,
        'it uses the promoted domain policy');

    /* The shadow runner, conversely, still cannot assign. */
    $shadow = strip_php_comments((string) file_get_contents(_PS_MODULE_DIR_ . 'twizaallocation/src/Simulation/V1/ShadowRunner.php'));

    foreach (['OrderLineAssignment', 'ts_order_line' . '_assignment',
              'ts_allocation' . '_decision'] as $needle) {
        $r->assert(strpos($shadow, $needle) === false,
            'the shadow runner still cannot reach ' . $needle);
    }
});
/* ═══════════════ P17-E5 — rollout governance and monitoring ═══════════════ */

$r->test('888. The third lock narrows to what was proved, and never widens',
function (TestRunner $r) {
    $G = '\Twiza\Allocation\Domain\Allocation\OperationalAllocationGate';
    $M = '\Twiza\Solidarity\Domain\Fulfillment\FulfilmentExecutionMode';

    /* P17-E4 proved twiza_stock end to end: governed sellable, scarcity
       against committed assignments, a row lock, and an oversell race that
       stopped double-allocating once the lock existed. direct_cooperative has
       none of that (ADR-281). So absence of configuration means the proved
       mode, and malformed configuration means the proved mode. It must never
       mean "all" — that is how a typo grants authority. */
    foreach ([null, false, '', '   ', ',', 'garbage', 'ALL', '*', 'twiza-stock', 0] as $bad) {
        $r->assertSame([$M::TWIZA_STOCK], $G::allowedModes($bad),
            var_export($bad, true) . ' narrows to the proved mode');
    }

    $r->assertSame([$M::TWIZA_STOCK], $G::allowedModes('twiza_stock'), 'the proved mode alone');
    $r->assertSame([$M::DIRECT_COOPERATIVE], $G::allowedModes('direct_cooperative'),
        'widening is possible, deliberately, by naming it');
    $r->assertSame([$M::TWIZA_STOCK, $M::DIRECT_COOPERATIVE],
        $G::allowedModes('twiza_stock,direct_cooperative'), 'or both');
    $r->assertSame([$M::TWIZA_STOCK], $G::allowedModes('twiza_stock,twiza_stock, twiza_stock '),
        'duplicates and spaces collapse');
    $r->assertSame([$M::TWIZA_STOCK], $G::allowedModes('twiza_stock,teleport'),
        'and one bad name does not drag the good one down with it');

    /* Undeclared is refused here and named elsewhere. This is not the place
       that explains why an offer has no mode. */
    $r->assert(!$G::isModeAllowed(null, 'twiza_stock'), 'an undeclared mode is not allowed');
    $r->assert(!$G::isModeAllowed('', 'twiza_stock'), 'nor an empty one');
    $r->assert(!$G::isModeAllowed('teleport', 'twiza_stock'), 'nor an invented one');
    $r->assert($G::isModeAllowed('twiza_stock', null), 'the proved mode passes with no config');
    $r->assert(!$G::isModeAllowed('direct_cooperative', null),
        'and the ungoverned one does not');
});

$r->test('889. The rollout state is derived, never stored',
function (TestRunner $r) {
    $G = '\Twiza\Allocation\Domain\Allocation\OperationalAllocationGate';

    /* A persisted state would be a second source of truth that could disagree
       with the switches it claims to describe — and the disagreement would
       always be discovered at the worst moment. */
    $r->assertSame($G::STATE_DISABLED, $G::state('0', '*'), 'off outranks any scope');
    $r->assertSame($G::STATE_DISABLED, $G::state('0', '14'), 'however narrow');
    $r->assertSame($G::STATE_DISABLED, $G::state(null, '*'), 'and absence is off');
    $r->assertSame($G::STATE_PILOT, $G::state('1', '14,15'), 'a named list is a pilot');
    $r->assertSame($G::STATE_PILOT, $G::state('1', ''), 'so is an empty one — it admits nobody');
    $r->assertSame($G::STATE_GENERAL, $G::state('1', '*'), 'only the wildcard is general');

    $code = strip_php_comments((string) file_get_contents(_PS_MODULE_DIR_ . 'twizaallocation/src/Domain/Allocation/OperationalAllocationGate.php'));
    $r->assert(strpos($code, 'CFG_STATE') === false,
        'there is no configuration key holding a state to drift');
});

$r->test('890. Rollout control refuses, records, and cannot allocate',
function (TestRunner $r) {
    $code = strip_php_comments((string) file_get_contents(_PS_MODULE_DIR_ . 'twizaallocation/src/Application/Allocation/RolloutControlService.php'));

    /* The surface that opens the gate must never also be able to walk
       through it. Assembled from parts so this assertion is not the thing it
       looks for (ADR-165). */
    foreach (['ts_order_line' . '_assignment', 'OrderLine' . 'AssignmentService',
              'OrderLine' . 'AssignmentRepository', 'ts_allocation' . '_decision',
              'ts_stock' . '_movement', 'choose('] as $forbidden) {
        $r->assert(strpos($code, $forbidden) === false,
            'rollout control cannot reach ' . $forbidden);
    }

    /* Every mutating entry point authenticates. */
    foreach (['setEnabled', 'setScope', 'setModes', 'restoreSafeDefaults'] as $method) {
        $r->assert(preg_match('/function ' . $method . '\([^)]*\)[^{]*\{\s*if \(!\$this->mayAct/', $code) === 1,
            $method . '() checks the actor before doing anything');
    }

    $r->assert(strpos($code, 'AND `active` = 1') !== false,
        'and the actor must be an ACTIVE employee, not merely a row that exists');

    /* Governance events are written where employee actions already live. */
    $r->assert(strpos($code, '$logger->warning(') !== false,
        'a rollout change is logged at warning, not buried at info');
    $r->assert(strpos($code, '"%s" -> "%s"') !== false,
        'and the log carries the old value beside the new one');

    /* Widening to the ungoverned mode must say so out loud. */
    $r->assert(strpos($code, 'ADR-281') !== false,
        'widening to direct_cooperative warns about the missing capacity ledger');
});

$r->test('891. Monitoring reads; it never writes, ranks or decides',
function (TestRunner $r) {
    $path = _PS_MODULE_DIR_ . 'twizaallocation/src/Infrastructure/Persistence/OperationalHealthRepository.php';
    $code = strip_php_comments((string) file_get_contents($path));

    /* A monitoring query that created an exposure row would change the facts
       the next allocation is judged against. Looking must not be an event. */
    foreach (['INSERT', 'UPDATE ', 'DELETE', 'REPLACE', 'TRUNCATE'] as $write) {
        $r->assert(stripos($code, $write) === false,
            'the health reporter contains no ' . trim($write));
    }

    /* It reports; it does not rank. No score may leave this class. */
    foreach (['usort', 'uasort', 'arsort', 'rank', 'score', 'weight'] as $ranking) {
        $r->assert(stripos($code, $ranking) === false,
            'and does not ' . $ranking . ' anything');
    }

    /* It must not be able to assign. */
    $r->assert(strpos($code, 'OrderLine' . 'AssignmentService') === false,
        'monitoring cannot reach the assignment service');

    /* The E3/E4 distinction survives into reporting (§15). */
    $r->assert(strpos($code, 'competitive_committed') !== false
        && strpos($code, 'non_competitive_committed') !== false,
        'committed decisions are split by whether anybody was passed over');
    $r->assert(strpos($code, "'zero_candidate'") !== false
        && strpos($code, "'one_candidate'") !== false
        && strpos($code, "'competitive'") !== false,
        'and opportunities keep the three-bucket distribution');

    /* Natural calibration must exclude fixtures. This once read SUFFICIENT
       because a test had just run. */
    $core = strip_php_comments((string) file_get_contents(_PS_MODULE_DIR_
        . 'twizasolidarity/src/Infrastructure/Allocation/CoreAllocationInputs.php'));
    $r->assert(strpos($code, 'testCooperativeIds()') !== false && strpos($core, 'TEST-%') !== false,
        'fixture cooperatives are excluded from natural calibration');
    $r->assert(strpos($code, 'competitiveNatural') !== false,
        'and the natural count has its own method rather than reusing the raw one');
    $r->assert(strpos($code, 'NATURAL_VALIDATION_PENDING_ONBOARD_1') !== false,
        'the pending marker is stated in the report itself');
});

$r->test('892. A shadow/operational difference is reported, never corrected',
function (TestRunner $r) {
    $code = strip_php_comments((string) file_get_contents(_PS_MODULE_DIR_ . 'twizaallocation/src/Infrastructure/Persistence/OperationalHealthRepository.php'));

    /* Comparison exists and classifies. */
    foreach (['MATCH', 'DIFFER', 'NOT_COMPARABLE'] as $verdict) {
        $r->assert(strpos($code, $verdict) !== false, $verdict . ' is a reported verdict');
    }

    /* But it must not feed back. No write, no policy change, no fallback —
       the comparison is an observation of two records, and if disagreeing
       with shadow could change an allocation, shadow would have become
       authority by the back door (§21). */
    $r->assert(strpos($code, 'updateValue') === false,
        'comparison changes no configuration');
    $r->assert(strpos($code, 'SolidarityV1Policy(') === false
        || strpos($code, '->choose(') === false,
        'and never re-runs the policy to second-guess a recorded decision');

    /* A committed non-match must not be counted as an error anywhere. */
    $r->assert(strpos($code, 'whyDiffer') !== false,
        'a difference carries a stated legitimate reason');
});
$r->test('1029. A preferring badge tips a near tie and never decides — and the approved policy is untouched', function (TestRunner $r) use ($moduleDir) {
    $P = '\\Twiza\\Allocation\\Domain\\Policy\\V1\\SolidarityV1Policy';
    $C = '\\Twiza\\Allocation\\Domain\\Policy\\V1\\AllocationCandidate';
    $O = '\\Twiza\\Allocation\\Domain\\Policy\\V1\\AllocationOpportunity';
    $o = new $O('op-badge', '1', 1, null, null, null, 0, 0.0);
    $band = new $P(['badge_band' => $P::BADGE_BAND_NARROW]);
    $win = static function ($policy, array $cs) use ($o): array {
        $res = $policy->choose($cs, $o);

        return [$res['winner']->cooperativeId, $res['reasons']];
    };

    /* ── 1. THE APPROVED POLICY IS UNCHANGED ── */
    $r->assertSame('solidarity-v1-offline-1/1743361d8a95', (new $P())->identity(),
        'without the band the policy keeps the identity the owner approved');
    $r->assert($band->identity() !== (new $P())->identity(),
        'with the band it is a DIFFERENT identity, so its results can never pass for the approved ones');
    $r->assertSame(1.0, $P::BADGE_BAND_NARROW, 'the band is the owner\'s « narrow »: less than one assignment owed');

    /* ── 2. NEARLY LEVEL: THE HOLDER IS PREFERRED ── */
    [$w, $why] = $win($band, [$C::of('A', 1, 10, null, null, null, null, null, 5),
        $C::of('B', 1, 9, null, null, null, null, null, 5, null, true)]);
    $r->assertSame('B', $w, 'a holder 0.1 assignment behind is preferred');
    $r->assert(in_array($P::R_BADGE_PREFERENCE, $why, true), 'and the reason says the badge decided');
    [$w] = $win(new $P(), [$C::of('A', 1, 10, null, null, null, null, null, 5),
        $C::of('B', 1, 9, null, null, null, null, null, 5, null, true)]);
    $r->assertSame('A', $w, 'the approved policy, the same pool: fairness alone, A');

    /* ── 3. CLEARLY BEHIND: FAIRNESS WINS ── */
    [$w, $why] = $win($band, [$C::of('A', 1, 20, null, null, null, null, null, 5),
        $C::of('B', 5, 20, null, null, null, null, null, 5, null, true)]);
    $r->assertSame('A', $w, 'a holder four assignments behind never wins');
    $r->assert(!in_array($P::R_BADGE_PREFERENCE, $why, true), 'and the badge is not named as a reason');

    /* ── 4. THE MOST OWED IS THE HOLDER: FAIRNESS IS THE REASON ── */
    [$w, $why] = $win($band, [$C::of('A', 1, 10, null, null, null, null, null, 5, null, true),
        $C::of('B', 2, 10, null, null, null, null, null, 5)]);
    $r->assertSame('A', $w, 'the most owed holder wins');
    $r->assert(in_array($P::R_FAIRNESS_DEFICIT_HIGHER, $why, true) && !in_array($P::R_BADGE_PREFERENCE, $why, true),
        'and fairness, not the badge, is recorded as deciding');

    /* ── 5. A THRESHOLD, NEVER A WEIGHT; A FACT, NEVER A SCORE ── */
    $policy = strip_php_comments((string) file_get_contents(twiza_allocation_dir() . '/src/Domain/Policy/V1/SolidarityV1Policy.php'));
    $r->assert(strpos($policy, '($best - $deficits[$i]) < $band - 1e-9') !== false,
        'the band is a comparison against the best deficit — nothing is multiplied or added');
    $materialiser = strip_php_comments((string) file_get_contents(twiza_allocation_dir() . '/src/Application/Allocation/CandidateMaterialiser.php'));
    $r->assert(strpos($materialiser, "MeasuredValue::measured(\$preferred ? 1 : 0, null, 'ts_badge', 'current')") !== false,
        'the preference reaches the policy as a measured 1 or 0');
    $core = strip_php_comments((string) file_get_contents($moduleDir . '/src/Infrastructure/Allocation/CoreAllocationInputs.php'));
    $r->assert(strpos($materialiser, '$this->inputs()->badgePreferred($idProduct,') !== false
        && strpos($core, 'BadgesModule::preferred(') !== false,
        'asked once per opportunity, of twizabadges');

    /* ── 6. OBSERVED IN THE SHADOW, NEVER WRITTEN THERE ── */
    $cli = (string) file_get_contents(twiza_allocation_dir() . '/cli/shadow-v1.php');
    $r->assert(strpos($cli, "'compare-badge-band'") !== false
        && strpos($cli, 'a comparison is never written to the shadow ledger') !== false,
        'the shadow comparison runs both policies and writes nothing');
    $r->assertSame('solidarity-v1-offline-1/1743361d8a95',
        \Twiza\Allocation\Application\Allocation\OperationalAllocationService::APPROVED_POLICY_IDENTITY,
        'and real orders still run only the approved policy until the owner approves the new identity');
});

/* ── 1030. A partner's badges on its own page; a demo partner seen only in an employee's preview ── */

$r->test('1114. The allocator, with nobody answering: it records nothing, refuses, and reports nothing — never « nobody can serve » (ADR-343)', function (TestRunner $r) {
    \Twiza\Allocation\Application\Allocation\Inputs::override(null);
    $obs = new \Twiza\Allocation\Application\Allocation\AllocationOpportunityObserver(
        new P17BScriptedDb([]), null, null, 'observe');
    $res = $obs->observeOrder(1406);
    $r->assertSame(\Twiza\Allocation\Application\Allocation\Inputs::UNANSWERED, $res['reason'],
        'the observer records nothing and says the core did not answer');
    $threw = '';
    try {
        (new \Twiza\Allocation\Application\Allocation\CandidateMaterialiser(new P17BScriptedDb([])))
            ->build(1, 'k', 5, 0, 1, null, null, null);
    } catch (\RuntimeException $e) {
        $threw = $e->getMessage();
    }
    $r->assertSame(\Twiza\Allocation\Application\Allocation\Inputs::UNANSWERED, $threw,
        'the materialiser refuses rather than return zero candidates');
    $r->assertSame([], (new \Twiza\Allocation\Infrastructure\Persistence\OperationalHealthRepository(new P17BScriptedDb([])))->assignments(),
        'monitoring reports no assignment counts rather than zeros');

});

$r->test('1115. The criteria screen describes the policy that decides, read from it — never written down (owner, 2026-10-19)', function (TestRunner $r) {
    $D = \Twiza\Allocation\Application\Allocation\PolicyDescription::class;
    $P = \Twiza\Allocation\Domain\Policy\V1\SolidarityV1Policy::class;
    $settings = ['TS_ALLOCATION_OBSERVATION_MODE' => 'observe', 'TS_ALLOCATION_OPERATIONAL_ENABLED' => '0',
        'TS_ALLOCATION_OPERATIONAL_PILOT' => '', 'TS_ALLOCATION_OPERATIONAL_MODES' => 'twiza_stock',
        'TS_ALLOCATION_SHADOW_POLICIES' => '0'];
    $read = static function (array $values) {
        return static function (string $key) use ($values) { return $values[$key] ?? false; };
    };
    $counts = ['total' => 42, 'zero_candidate' => 11, 'one_candidate' => 23, 'competitive' => 8];

    /* ── 1. THE APPROVED POLICY, AS IT IS ── */
    $d = (new $D(null, $read($settings), $counts))->describe();
    $r->assert($d['policy']['matches'] && $d['policy']['running'] === $d['policy']['approved'],
        'the running policy is the approved one, and the description says so');
    $states = [];
    foreach ($d['stages'] as $st) {
        $states[$st['key']] = [$st['order'], $st['state'], $st['value']];
    }
    $r->assertSame(['eligibility', 'duplicate_collapse', 'cold_start', 'fairness', 'badge_band', 'locality',
        'lead_time', 'capacity_margin', 'tie_break'], array_keys($states), 'the stages, in the order the policy applies them');
    $r->assertSame(['1', 'value', 1], $states['cold_start'], 'cold start: one eligible opportunity');
    $r->assertSame(['2', 'value', 'expected_shortfall'], $states['fairness'], 'fairness: the expected shortfall');
    $r->assertSame('off', $states['badge_band'][1], 'the badge band is off in the approved policy');
    $r->assertSame('after_fairness', $states['locality'][1], 'locality comes after fairness');
    $r->assertSame('off', $states['lead_time'][1], 'declared lead time: off');
    $r->assertSame('off', $states['capacity_margin'][1], 'capacity margin: off');
    $r->assertSame(\Twiza\Allocation\Domain\Policy\FeatureAdmissibility::refusedCodes(), $d['refused'],
        'the refused features are the registry\'s');
    $r->assertSame(7, count($d['refused']), 'seven of them');
    $r->assertSame('observe', $d['settings']['observation'], 'observation: recording');
    $r->assert($d['settings']['operational'] === false && $d['settings']['pilot_ids'] === []
        && $d['settings']['pilot_unbounded'] === false, 'operational off, nobody in the pilot');
    $r->assertSame(['twiza_stock'], $d['settings']['modes'], 'TWIZA-held stock only');
    $r->assertSame($counts, $d['opportunities'], 'the opportunity counts are passed through');

    /* ── 2. CHANGE A PARAMETER, AND THE DESCRIPTION FOLLOWS ── */
    $moved = (new $D(new $P(['use_lead_time' => true, 'use_capacity_margin' => true, 'badge_band' => $P::BADGE_BAND_NARROW,
        'locality_before_fairness' => true, 'cold_start_threshold' => 3, 'deficit_formula' => 'share_gap']),
        $read(['TS_ALLOCATION_OPERATIONAL_ENABLED' => '1', 'TS_ALLOCATION_OPERATIONAL_PILOT' => '12,13'] + $settings), $counts))->describe();
    $m = [];
    foreach ($moved['stages'] as $st) {
        $m[$st['key']] = [$st['state'], $st['value']];
    }
    $r->assertSame(false, $moved['policy']['matches'], 'a moved parameter is no longer the approved policy — and the screen can say so');
    $r->assertSame([['value', 3], ['value', 'share_gap'], ['on', 1.0], ['before_fairness', null], ['on', null], ['on', null]],
        [$m['cold_start'], $m['fairness'], $m['badge_band'], $m['locality'], $m['lead_time'], $m['capacity_margin']],
        'every stage reads its parameter');
    $r->assert($moved['settings']['operational'] === true && $moved['settings']['pilot_ids'] === [12, 13],
        'and the settings are read, not assumed');

    /* ── 3. A PARAMETER IT DOES NOT DESCRIBE FAILS HERE ── */
    $policy = strip_php_comments((string) file_get_contents(twiza_allocation_dir() . '/src/Domain/Policy/V1/SolidarityV1Policy.php'));
    preg_match_all("/\\\$this->params\\['([a-z_]+)'\\]|array_key_exists\\('([a-z_]+)', \\\$this->params\\)/", $policy, $pm);
    $read = array_values(array_unique(array_filter(array_merge($pm[1], $pm[2]))));
    $r->assertSame([], array_values(array_diff(array_merge(array_keys((new $P())->parameters()), $read), $D::DESCRIBED_PARAMETERS)),
        'every parameter the policy declares or reads is described (' . implode(', ', $read) . ')');

    /* ── 4. IT READS, AND NOTHING ELSE ── */
    $src = strip_php_comments((string) file_get_contents(twiza_allocation_dir() . '/src/Application/Allocation/PolicyDescription.php'));
    foreach (['updateValue', '->insert(', '->update(', '->execute(', 'DELETE', 'INSERT', 'UPDATE ', 'assignAsSystem', 'allocateOrderLine'] as $w) {
        $r->assert(strpos($src, $w) === false, 'the description never ' . trim($w));
    }

    /* ── 5. THE SHADOW FLAG IS RESERVED — UNTIL SOMETHING READS IT ── */
    $readers = [];
    foreach ([twiza_allocation_dir() . '/src', twiza_allocation_dir() . '/cli', twiza_allocation_dir() . '/controllers', twiza_solidarity_dir() . '/src'] as $dir) {
        foreach (ts_source_files_under($dir) as $f) {
            $c = strip_php_comments((string) file_get_contents($f));
            if (preg_match('/CFG_SHADOW\b|TS_ALLOCATION_SHADOW_POLICIES/', $c)) {
                $readers[] = basename($f);
            }
        }
    }
    sort($readers);
    $r->assertSame(['AllocationOpportunityObserver.php', 'PolicyDescription.php'], $readers,
        'only the constant and this description name the shadow flag: nothing runs the shadow on its own');
    $r->assertSame(false, $d['settings']['shadow_automatic'], 'so the description says the shadow is never automatic');
});

$r->test('1116. The criteria screen speaks French and Arabic, offers no control, and takes every state from the description (owner, 2026-10-19)', function (TestRunner $r) {
    $tpl = (string) file_get_contents(twiza_allocation_dir() . '/views/templates/admin/allocation.tpl');
    preg_match_all("/\\{l s='((?:[^'\\\\\\\\]|\\\\\\\\.)*)' d='Modules\\.Twizaallocation\\.Admin'/", $tpl, $m);
    $sources = array_values(array_unique($m[1]));
    $r->assert(count($sources) > 80, 'the screen\'s strings are found (' . count($sources) . ')');
    $r->assertSame([], array_values(array_filter($sources, static function (string $x): bool {
        return strpos($x, "\\'") !== false; })), 'no source string escapes an apostrophe (the translation check cannot see those)');
    foreach (['fr-FR', 'ar-SA'] as $locale) {
        $xlf = (string) file_get_contents(twiza_allocation_dir() . '/translations/' . $locale . '/ModulesTwizaallocationAdmin.' . $locale . '.xlf');
        $missing = [];
        foreach ($sources as $src) {
            $id = sha1($src);
            if (!preg_match('/<trans-unit id="' . $id . '"[^>]*>\s*<source>[^<]*<\/source>\s*<target>[^<]+<\/target>/', $xlf)) {
                $missing[] = $src;
            }
        }
        $r->assertSame([], array_slice($missing, 0, 5), 'every string has a ' . $locale . ' unit (' . count($missing) . ' missing)');
    }

    /* The criteria section: read-only, no control of any kind. */
    $start = strpos($tpl, 'id="ts-allocation-criteria"');
    $end = strpos($tpl, 'P17-B — OBSERVED ALLOCATION OPPORTUNITIES');
    $section = $start === false || $end === false ? '' : substr($tpl, $start, $end - $start);
    $r->assert($section !== '', 'the criteria section exists, above the opportunities panel');
    foreach (['<form', '<input', '<button', '<select', '<textarea', 'href='] as $control) {
        $r->assert(stripos($section, $control) === false, 'the criteria section has no ' . trim($control, '<='));
    }
    /* Every state is the description's: no « On »/« Off » outside a state branch. */
    foreach (['policy.matches', 'st.state', 'st.value', 'settings.observation', 'settings.operational', 'settings.pilot_unbounded',
              'settings.modes', 'settings.shadow_policies_value', 'refused', 'opportunities.competitive'] as $key) {
        $r->assert(strpos($section, '$ts_criteria.' . $key) !== false || strpos($section, '$' . $key) !== false, 'the section reads ' . $key);
    }

    $ctl = strip_php_comments((string) file_get_contents(twiza_allocation_dir() . '/controllers/admin/AdminTwizaAllocationController.php'));
    $r->assert(strpos($ctl, '(new PolicyDescription())->describe()') !== false && strpos($ctl, "'ts_criteria' => \$criteria") !== false,
        'the controller assigns the live description');
    $r->assert(strpos($ctl, 'postProcess') === false && strpos($ctl, 'Tools::isSubmit') === false && strpos($ctl, 'updateValue') === false,
        'and handles no submission');

    /* The contrast fixes are scoped to this screen. */
    $css = (string) file_get_contents(twiza_allocation_dir() . '/views/css/admin.css');
    preg_match_all('/(^|\})\s*([^{}@]+)\{/', preg_replace('!/\*.*?\*/!s', '', $css), $sel);
    $unscoped = array_values(array_filter(array_map('trim', explode(',', implode(',', $sel[2]))), static function (string $x): bool {
        return $x !== '' && strpos($x, '.ts-alloc') === false; }));
    $r->assertSame([], $unscoped, 'every CSS rule is scoped to .ts-alloc');
});

$r->test('1117. Policies built in the back office — the model, the definition and SOLIDARITY_V1 as version 1 (ADR-344 step 1, owner 2026-10-19)', function (TestRunner $r) {
    $Def = \Twiza\Allocation\Domain\Policy\Builder\PolicyDefinition::class;
    $Cat = \Twiza\Allocation\Domain\Policy\Builder\CriterionCatalogue::class;
    $V1 = \Twiza\Allocation\Domain\Policy\Builder\V1Definition::class;
    $P = \Twiza\Allocation\Domain\Policy\V1\SolidarityV1Policy::class;

    /* ── 1. THE TABLES ── */
    $sql = strip_sql_comments((string) file_get_contents(twiza_allocation_dir() . '/sql/install.sql'));
    $new = ['ts_allocation_policy', 'ts_allocation_policy_lang', 'ts_allocation_policy_version', 'ts_allocation_policy_scope',
        'ts_allocation_policy_activation', 'ts_allocation_factor', 'ts_allocation_factor_lang', 'ts_allocation_factor_value'];
    foreach ($new as $t) {
        $r->assert(strpos($sql, 'CREATE TABLE IF NOT EXISTS `PREFIX_' . $t . '`') !== false, $t . ' is created, IF NOT EXISTS');
    }
    $main = strip_php_comments((string) file_get_contents(twiza_allocation_dir() . '/twizaallocation.php'));
    foreach ($new as $t) {
        $r->assert(strpos($main, "'" . $t . "'") !== false, $t . ' is one of the module\'s tables');
    }
    $r->assert(stripos(php_method_body($main, 'uninstall'), 'DROP') === false, 'an uninstall drops none of them');
    $r->assert(strpos($main, '&& $this->seedDefaultPolicy()') !== false, 'install records the default policy');

    /* ── 2. V1 IS TRANSLATED FROM ITS OWN PARAMETERS ── */
    $v1 = $V1::from();
    $kinds = array_map(static function (array $s): string { return $s['kind'] . ':' . $s['criterion']; }, $v1->steps());
    $r->assertSame(['filter:eligibility', 'collapse:one_per_partner', 'rank:cold_start', 'rank:fairness', 'rank:locality',
        'tie_break:least_recently_allocated', 'tie_break:stable_hash'], $kinds, 'V1 is seven steps, in the order choose() applies them');
    $params = (new $P())->parameters();
    $steps = $v1->steps();
    $r->assertSame($params['cold_start_threshold'], $steps[2]['params']['threshold'], 'the cold-start threshold is the policy\'s');
    $r->assertSame($params['deficit_formula'], $steps[3]['params']['formula'], 'the fairness formula is the policy\'s');
    $r->assertSame((new $P())->version(), $steps[6]['params']['salt'], 'the tie-break hash is salted as StableTieBreak is');
    $moved = $V1::from(new $P(['locality_before_fairness' => true, 'use_lead_time' => true, 'use_capacity_margin' => true]));
    $mk = array_map(static function (array $s): string { return $s['criterion']; }, $moved->steps());
    $r->assertSame(['eligibility', 'one_per_partner', 'locality', 'cold_start', 'fairness', 'lead_time', 'capacity_margin',
        'least_recently_allocated', 'stable_hash'], $mk, 'a moved parameter moves the definition: it is read, never retyped');
    $r->assert($moved->identity() !== $v1->identity(), 'and its identity changes');

    /* ── 3. A DEFINITION'S IDENTITY IS ITS CONTENT ── */
    $a = $Def::fromArray(['schema' => 1, 'steps' => [['kind' => 'filter', 'criterion' => 'eligibility'],
        ['kind' => 'score', 'terms' => [['criterion' => 'fairness', 'weight' => 2], ['criterion' => 'factor:priority', 'weight' => 1]]]]]);
    $b = $Def::fromArray(['steps' => [['criterion' => 'eligibility', 'kind' => 'filter'],
        ['terms' => [['weight' => 2, 'criterion' => 'fairness'], ['weight' => 1, 'criterion' => 'factor:priority']], 'kind' => 'score']], 'schema' => 1]);
    $r->assertSame($a->identity(), $b->identity(), 'the same policy written in another key order has one identity');
    $c = $Def::fromArray(['schema' => 1, 'steps' => [['kind' => 'filter', 'criterion' => 'eligibility'],
        ['kind' => 'score', 'terms' => [['criterion' => 'fairness', 'weight' => 3], ['criterion' => 'factor:priority', 'weight' => 1]]]]]);
    $r->assert($a->identity() !== $c->identity(), 'one changed weight is another identity');
    $swapped = $Def::fromArray(['schema' => 1, 'steps' => [['kind' => 'filter', 'criterion' => 'eligibility'],
        ['kind' => 'rank', 'criterion' => 'locality'], ['kind' => 'rank', 'criterion' => 'fairness']]]);
    $straight = $Def::fromArray(['schema' => 1, 'steps' => [['kind' => 'filter', 'criterion' => 'eligibility'],
        ['kind' => 'rank', 'criterion' => 'fairness'], ['kind' => 'rank', 'criterion' => 'locality']]]);
    $r->assert($swapped->identity() !== $straight->identity(), 'and the order of steps is part of the policy');
    $r->assertSame($a->identity(), $Def::fromJson($a->toJson())->identity(), 'a stored definition reads back to the same identity');

    /* ── 4. WHAT A DEFINITION MAY SAY ── */
    $err = static function (array $d) use ($Def): array { return $Def::errors($d); };
    $r->assert(in_array('eligibility_must_come_first', $err(['schema' => 1, 'steps' => [['kind' => 'rank', 'criterion' => 'fairness']]]), true),
        'every policy begins with eligibility: an ineligible partner is never chosen');
    $r->assert(in_array('step_2:criterion_unknown', $err(['schema' => 1, 'steps' => [['kind' => 'filter', 'criterion' => 'eligibility'],
        ['kind' => 'rank', 'criterion' => 'astrology']]]), true), 'an unknown criterion is refused, by name');
    $r->assert(in_array('step_2:score_needs_terms_or_formula', $err(['schema' => 1, 'steps' => [['kind' => 'filter', 'criterion' => 'eligibility'],
        ['kind' => 'score']]]), true), 'a score step needs weights or a formula');
    $r->assert(in_array('schema_unknown', $err(['schema' => 2, 'steps' => [['kind' => 'filter', 'criterion' => 'eligibility']]]), true),
        'a schema it does not know is refused');
    $perf = $Def::fromArray(['schema' => 1, 'steps' => [['kind' => 'filter', 'criterion' => 'eligibility'],
        ['kind' => 'rank', 'criterion' => 'delivery_speed'], ['kind' => 'score', 'formula' => 'fairness + 1']]]);
    $r->assertSame(['delivery_speed'], $perf->performanceCriteria(), 'a performance criterion is allowed, and named for its warning (owner)');
    $r->assertSame(\Twiza\Allocation\Domain\Policy\FeatureAdmissibility::refusedCodes(), $Cat::performance(),
        'the performance criteria are the seven P17-E0 refused');
    $r->assert($Cat::isKnown('factor:women_cooperative') && !$Cat::isKnown('factor:Bad Code'), 'a TWIZA factor is named factor:<code>');

    /* ── 5. A PUBLISHED VERSION IS NEVER WRITTEN AGAIN ── */
    $repo = strip_php_comments((string) file_get_contents(twiza_allocation_dir() . '/src/Infrastructure/Persistence/PolicyRepository.php'));
    $r->assert(stripos($repo, 'UPDATE') === false && strpos($repo, '->update(') === false && stripos($repo, 'DELETE') === false,
        'the repository updates and deletes nothing in step 1');
    $r->assert(strpos(php_method_body($repo, 'seedDefault'), '$this->findByCode(V1Definition::POLICY_CODE)') !== false,
        'and seeding is idempotent: a seeded policy is left as it is');
    $r->assert(strpos($repo, "'legacy_identity' => pSQL(OperationalAllocationService::APPROVED_POLICY_IDENTITY)") !== false,
        'version 1 keeps the approved identity of the frozen policy beside its own');

    /* ── 6. NOTHING DECIDES DIFFERENTLY YET ── */
    $svc = strip_php_comments((string) file_get_contents(twiza_allocation_dir() . '/src/Application/Allocation/OperationalAllocationService.php'));
    $r->assert(strpos($svc, 'PolicyRepository') === false && strpos($svc, 'PolicyDefinition') === false
        && strpos($svc, 'ActivePolicySource') !== false,
        'since step 6 the operational allocator runs the policy in force, through ActivePolicySource only — never reading the tables itself');
});

$r->test('1118. The engine runs any composed policy, and SOLIDARITY_V1 through it decides exactly as V1 (ADR-344 step 2)', function (TestRunner $r) {
    $F = \Twiza\Allocation\Domain\Policy\Builder\Formula::class;
    $Def = \Twiza\Allocation\Domain\Policy\Builder\PolicyDefinition::class;
    $V1Def = \Twiza\Allocation\Domain\Policy\Builder\V1Definition::class;
    $DP = \Twiza\Allocation\Domain\Policy\Builder\DefinedPolicy::class;
    $Ctx = \Twiza\Allocation\Domain\Policy\Builder\PolicyContext::class;
    $P = \Twiza\Allocation\Domain\Policy\V1\SolidarityV1Policy::class;
    $Lib = \Twiza\Allocation\Simulation\V1\ScenarioLibrary::class;
    $Run = \Twiza\Allocation\Simulation\V1\SimulationRun::class;

    /* ── 1. PARITY: V1's definition decides as V1, round by round ── */
    $variants = ['approved' => [], 'share_gap' => ['deficit_formula' => 'share_gap'], 'cold_3' => ['cold_start_threshold' => 3],
        'locality_first' => ['locality_before_fairness' => true], 'everything' => ['locality_before_fairness' => true,
        'use_lead_time' => true, 'use_capacity_margin' => true, 'badge_band' => 1.0]];
    $compared = 0;
    $differ = [];
    foreach ($variants as $vn => $params) {
        $v1 = new $P($params);
        $engine = new $DP($V1Def::from($v1));
        foreach ($Lib::names() as $name) {
            $sc = $Lib::get($name);
            $a = $Run::run($sc['world'], $sc['stream'], $v1, $sc['eligible_for'])['decisions'];
            $b = $Run::run($sc['world'], $sc['stream'], $engine, $sc['eligible_for'])['decisions'];
            foreach ($a as $i => $d) {
                ++$compared;
                if ($d['winner'] !== $b[$i]['winner'] || $d['reasons'] !== $b[$i]['reasons']) {
                    $differ[] = $vn . ' ' . $name . ' round ' . $d['round'];
                }
            }
        }
    }
    $r->assert($compared > 5000, 'the comparison is large (' . $compared . ' decisions)');
    $r->assertSame([], array_slice($differ, 0, 5), 'the same winner and the same reasons in every round, for the approved policy and four variants');

    /* ── 2. THE FORMULA LANGUAGE: arithmetic, and nothing else ── */
    $r->assertSame(14.0, $F::parse('2 + 3 * 4')->evaluate([]), 'precedence: × before +');
    $r->assertSame(20.0, $F::parse('(2 + 3) * 4')->evaluate([]), 'brackets');
    $r->assertSame(-8.0, $F::parse('-2 ^ 3')->evaluate([]), 'a power binds tighter than a minus on its left');
    $r->assertSame(7.0, $F::parse('max(fairness, 2) + min(1, factor_priority)')->evaluate(['fairness' => 6.0, 'factor:priority' => 3.0]),
        'criteria are names; factor_x reads factor:x');
    $r->assertSame(['fairness', 'factor:priority'], $F::parse('max(fairness, 2) + min(1, factor_priority)')->criteria(), 'and it names what it reads');
    $r->assertSame(5.0, $F::parse('if(factor_women - 0.5, 5, 1)')->evaluate(['factor:women' => 1.0]), 'if(): true above zero');
    $r->assertSame(null, $F::parse('fairness / (cold_start - 1)')->evaluate(['fairness' => 1.0, 'cold_start' => 1.0]),
        'a division by zero is unknown, never a number');
    $r->assertSame(null, $F::parse('log(fairness)')->evaluate(['fairness' => -1.0]), 'the log of a negative is unknown');
    $r->assertSame(null, $F::parse('fairness + 1')->evaluate([]), 'a missing value is unknown, never a silent zero');
    foreach (['system(1)', 'phpinfo()', '`ls`', '$x + 1', '1; 2', 'fairness +', 'astrology * 2', 'exec("rm")', 'FAIRNESS', '__construct()'] as $bad) {
        $threw = false;
        try { $F::parse($bad); } catch (\InvalidArgumentException $e) { $threw = true; }
        $r->assert($threw, 'refused: ' . $bad);
    }
    $src = strip_php_comments((string) file_get_contents(twiza_allocation_dir() . '/src/Domain/Policy/Builder/Formula.php'));
    foreach (['eval(', 'create_function', 'call_user_func', 'include', 'require', '$$', '${'] as $never) {
        $r->assert(strpos($src, $never) === false, 'the formula code never uses ' . $never);
    }
    $r->assert(in_array('step_2:formula_criterion_unknown:astrology',
        $Def::errors(['schema' => 1, 'steps' => [['kind' => 'filter', 'criterion' => 'eligibility'], ['kind' => 'score', 'formula' => 'astrology']]]), true),
        'a broken formula is refused when the policy is written, not when an order arrives');

    /* ── 3. WHAT TWIZA COMPOSES BEYOND V1 ── */
    $o = new \Twiza\Allocation\Domain\Policy\V1\AllocationOpportunity('o1', 'p1', 1, null, null, null, 1);
    $C = \Twiza\Allocation\Domain\Policy\V1\AllocationCandidate::class;
    $pool = [$C::of('A', 3, 10, null, null, null, null, null, 5), $C::of('B', 1, 10, null, null, null, null, null, 5),
        $C::of('C', 2, 10, null, null, null, null, null, 5)];
    $ctx = new $Ctx(['factor:priority' => ['A' => 5, 'B' => 1], 'factor:women' => ['C' => true]]);
    $pick = static function (array $steps, string $missing = 'neutral') use ($Def, $DP, $ctx, $pool, $o) {
        $d = $Def::fromArray(['schema' => 1, 'missing_value' => $missing, 'steps' => array_merge([['kind' => 'filter', 'criterion' => 'eligibility']], $steps)]);
        $res = (new $DP($d, $ctx))->choose($pool, $o);
        return $res['winner'] === null ? null : $res['winner']->cooperativeId;
    };
    $r->assertSame('B', $pick([['kind' => 'rank', 'criterion' => 'fairness']]), 'fairness alone: the least served (B) wins');
    $r->assertSame('A', $pick([['kind' => 'rank', 'criterion' => 'factor:priority']], 'exclude'), 'a TWIZA priority: A wins');
    $r->assertSame('C', $pick([['kind' => 'filter', 'criterion' => 'factor:women'], ['kind' => 'rank', 'criterion' => 'fairness']], 'exclude'),
        'a TWIZA condition (women\'s cooperative) narrows the field first');
    $r->assertSame('A', $pick([['kind' => 'score', 'terms' => [['criterion' => 'factor:priority', 'weight' => 1], ['criterion' => 'fairness', 'weight' => 1]]]], 'exclude'),
        'weights: priority 5 outweighs a small fairness gap');
    $r->assertSame('B', $pick([['kind' => 'score', 'terms' => [['criterion' => 'factor:priority', 'weight' => 1], ['criterion' => 'fairness', 'weight' => 10]]]], 'exclude'),
        'a heavier fairness weight turns it round');
    $r->assertSame('B', $pick([['kind' => 'score', 'formula' => 'fairness * 10 + factor_priority']], 'exclude'), 'a formula says the same');
    $r->assertSame('C', $pick([['kind' => 'rank', 'criterion' => 'quota', 'params' => ['targets' => ['A' => 0.4, 'C' => 0.6]]]], 'exclude'),
        'a quota: C is furthest below its target share (B, with no target, excluded)');
    $d = $Def::fromArray(['schema' => 1, 'missing_value' => 'neutral', 'steps' => [['kind' => 'filter', 'criterion' => 'eligibility'],
        ['kind' => 'rank', 'criterion' => 'quota', 'params' => ['targets' => ['A' => 0.4, 'C' => 0.6]]]]]);
    $trace = (new $DP($d, $ctx))->choose($pool, $o)['trace'];
    $rank = array_values(array_filter($trace, static function (array $t): bool { return ($t['name'] ?? '') === 'RANK'; }))[0];
    $r->assert($rank['out'] === 2 && $rank['unknown'] === 1,
        'neutral: B, with no target, is neither rewarded nor dropped — it stays beside the best (C), and the tie break settles it');
    $nobody = $pick([['kind' => 'filter', 'criterion' => 'factor:unknown_factor']], 'exclude');
    $r->assert($nobody !== null, 'a TWIZA condition that matches nobody never leaves an order without a supplier');
    $r->assertSame($pick([]), $pick([]), 'with no tie break written, the answer is still the same every time');
    $r->assertSame('A', $pick([['kind' => 'rank', 'criterion' => 'delivery_speed'], ['kind' => 'rank', 'criterion' => 'factor:priority']], 'exclude'),
        'a performance criterion with no measurement decides nothing (nobody measured), and the next step decides');

    /* ── 4. PURE ── */
    $eng = strip_php_comments((string) file_get_contents(twiza_allocation_dir() . '/src/Domain/Policy/Builder/PolicyEngine.php'));
    foreach (['Db::', '_DB_PREFIX_', 'Configuration::', 'date(', 'time(', 'rand(', 'mt_rand', 'random_', 'Tools::'] as $never) {
        $r->assert(strpos($eng, $never) === false, 'the engine never touches ' . $never);
    }
    $v1src = (string) file_get_contents(twiza_allocation_dir() . '/src/Domain/Policy/V1/SolidarityV1Policy.php');
    $r->assertSame((new $P())->identity(), \Twiza\Allocation\Application\Allocation\OperationalAllocationService::APPROVED_POLICY_IDENTITY,
        'the frozen V1 is untouched: its identity is still the approved one');
});

$r->test('1119. TWIZA factors — named by TWIZA, valued per partner, every change logged, read by policies (ADR-344 step 3, owner 2026-10-20)', function (TestRunner $r) {
    $R = \Twiza\Allocation\Domain\Policy\Builder\FactorRules::class;
    $Def = \Twiza\Allocation\Domain\Policy\Builder\PolicyDefinition::class;

    /* ── 1. WHAT A FACTOR MAY BE ── */
    $r->assert($R::codeIsValid('women_cooperative') && !$R::codeIsValid('Women') && !$R::codeIsValid('9lives') && !$R::codeIsValid('a'),
        'a code is lower-case, starts with a letter, two characters at least');
    $r->assert(\Twiza\Allocation\Domain\Policy\Builder\CriterionCatalogue::isFactor('factor:women_cooperative'),
        'and every valid code is a criterion a policy can name');
    $r->assertSame([], $R::errors('priority', 'number', '1', '0', '5', 'Priorité'), 'a number with bounds and a default inside them');
    $r->assert(in_array('min_above_max', $R::errors('priority', 'number', null, '5', '1', 'P'), true), 'bounds the wrong way round are refused');
    $r->assert(in_array('default_above_max', $R::errors('priority', 'number', '9', '0', '5', 'P'), true), 'a default outside the bounds is refused');
    $r->assert(in_array('bounds_for_number_only', $R::errors('women', 'boolean', '0', '0', null, 'W'), true), 'yes/no has no bounds');
    $r->assert(in_array('name_required', $R::errors('women', 'boolean', null, null, null, ' '), true), 'a name in the default language is required');
    $r->assertSame('not_yes_no', $R::valueError('boolean', '2', null, null), 'yes/no is 1 or 0');
    $r->assertSame('below_min', $R::valueError('number', '-1', '0', null), 'a value below the minimum is refused');
    $r->assertSame(['3.5', '1', '0', null, '10'], [$R::normalise('number', ' 3,5 '), $R::normalise('boolean', 'oui'), $R::normalise('boolean', 'non'),
        $R::normalise('number', '  '), $R::normalise('number', '10.000')], 'what a form types becomes a stored value; empty is no value');

    /* ── 2. A CODE AND A TYPE NEVER CHANGE; EVERY VALUE CHANGE IS LOGGED ── */
    $repo = strip_php_comments((string) file_get_contents(twiza_allocation_dir() . '/src/Infrastructure/Persistence/FactorRepository.php'));
    $update = php_method_body($repo, 'update');
    $r->assert(strpos($update, "'code'") === false && strpos($update, "'value_type'") === false,
        'update() cannot change a code or a type: a published policy names a factor by its code');
    $set = php_method_body($repo, 'setValues');
    $r->assert(substr_count($set, 'self::TABLE_LOG') === 1 && strpos($set, "'old_value'") !== false && strpos($set, "'id_employee'") !== false,
        'every value written, changed or cleared is logged with its before, after and employee');
    $r->assert(strpos($set, 'if ($old === $value') !== false, 'and only what actually changes is written');
    $r->assert(stripos($repo, 'TABLE_LOG . \'` SET') === false && strpos($repo, 'delete(self::TABLE_LOG') === false,
        'the log is never rewritten nor deleted');
    $ctx = php_method_body($repo, 'context');
    $r->assert(strpos($ctx, '`active` = 1') !== false && strpos($ctx, "\$f['default_value']") !== false,
        'policies read active factors only, a partner without a value taking the default');

    /* ── 3. THE SCREEN ── */
    $ctl = strip_php_comments((string) file_get_contents(twiza_allocation_dir() . '/controllers/admin/AdminTwizaAllocationFactorsController.php'));
    $r->assert(strpos($ctl, "\$_SERVER['REQUEST_METHOD'] !== 'POST'") !== false && strpos($ctl, '$this->access(') !== false,
        'every write is POST and permission-checked');
    $r->assert(substr_count($ctl, 'redirect_after') >= 2 && strpos($ctl, 'PrestaShopLogger::addLog') !== false,
        'answered by a redirect, and logged');
    $r->assert(strpos($ctl, '_DB_PREFIX_') === false && strpos($ctl, 'Db::getInstance') === false, 'the controller holds no SQL');
    $r->assert(strpos($ctl, '->partners(') !== false && strpos($ctl, 'Inputs::provider()') !== false,
        'the partners come from the partner core, through the port');
    $core = strip_php_comments((string) file_get_contents(twiza_solidarity_dir() . '/src/Infrastructure/Allocation/CoreAllocationInputs.php'));
    $r->assert(strpos(php_method_body($core, 'partners'), "PublicVisibility::notDemoSql('c')") !== false,
        'and demonstration partners are not listed: they are never chosen');
    $tpl = (string) file_get_contents(twiza_allocation_dir() . '/views/templates/admin/factors.tpl');
    preg_match_all('/<(input|select|textarea)\b[^>]*>/', $tpl, $fields);
    foreach ($fields[0] as $field) {
        if (strpos($field, 'type="checkbox"') !== false || strpos($field, 'type="hidden"') !== false) { continue; }
        preg_match('/\bid="([^"]+)"/', $field, $idm);
        $r->assert(isset($idm[1]) && (strpos($tpl, 'for="' . $idm[1] . '"') !== false), 'every field has a label (' . ($idm[1] ?? '?') . ')');
    }
    $r->assert(strpos($tpl, '<script src') === false && preg_match('/https?:\/\//', $tpl) !== 1, 'no outside script, no outside address');
    preg_match_all("/\\{l s='((?:[^'\\\\\\\\]|\\\\\\\\.)*)' d='Modules\\.Twizaallocation\\.Admin'/", $tpl, $m);
    $sources = array_unique($m[1]);
    preg_match_all("/=> '((?:[^'\\\\\\\\]|\\\\\\\\.)*)'/", substr($ctl, strpos($ctl, 'private const DONE'), strpos($ctl, 'private $factors') - strpos($ctl, 'private const DONE')), $c1);
    preg_match_all("/->t\\('((?:[^'\\\\\\\\]|\\\\\\\\.)*)'/", $ctl, $c2);
    $sources = array_values(array_unique(array_merge($sources, $c1[1], $c2[1])));
    $r->assert(count($sources) > 60, 'the screen\'s strings are found (' . count($sources) . ')');
    foreach (['fr-FR', 'ar-SA'] as $locale) {
        $xlf = (string) file_get_contents(twiza_allocation_dir() . '/translations/' . $locale . '/ModulesTwizaallocationAdmin.' . $locale . '.xlf');
        $missing = array_values(array_filter($sources, static function (string $x) use ($xlf): bool {
            return !preg_match('/<trans-unit id="' . sha1($x) . '"[^>]*>\s*<source>[^<]*<\/source>\s*<target>[^<]+<\/target>/', $xlf);
        }));
        $r->assertSame([], array_slice($missing, 0, 5), 'every string has a ' . $locale . ' unit (' . count($missing) . ' missing)');
    }

    /* ── 4. QUOTAS LIVE IN THE DEFINITION, AND ADD UP ── */
    $q = static function ($targets) use ($Def): array { return $Def::quotaErrors($targets); };
    $r->assertSame([], $q(['1513' => 0.4, '1645' => 0.3]), 'shares between 0 and 1, adding up to 70%: accepted');
    $r->assert(in_array('quota_shares_above_100_percent', $q(['1513' => 0.7, '1645' => 0.4]), true), 'shares above 100% are refused');
    $r->assert(in_array('quota_share_not_between_0_and_1', $q(['1513' => 1.5]), true), 'a share above 1 is refused');
    $r->assert(in_array('quota_targets_missing', $q([]), true), 'a quota with no target is refused');
    $r->assert(in_array('step_2:quota_targets_missing', $Def::errors(['schema' => 1, 'steps' => [['kind' => 'filter', 'criterion' => 'eligibility'],
        ['kind' => 'rank', 'criterion' => 'quota']]]), true), 'and the definition says which step');

    /* ── 5. SCHEMA ── */
    $sql = strip_sql_comments((string) file_get_contents(twiza_allocation_dir() . '/sql/install.sql'));
    $r->assert(strpos($sql, 'CREATE TABLE IF NOT EXISTS `PREFIX_ts_allocation_factor_value_log`') !== false
        && strpos($sql, '`min_value` DECIMAL(20,6) NULL') !== false, 'the value log and the bounds exist on a fresh install');
    $up = (string) file_get_contents(twiza_allocation_dir() . '/upgrade/upgrade-1.2.0.php');
    $r->assert(strpos($up, 'SHOW COLUMNS FROM') !== false && strpos($up, 'installFactorsTab()') !== false,
        'and the upgrade adds them only where absent, with the screen');
});

$r->test('1120. The policy editor — a draft is the only thing written, a form round trip keeps the policy, every write guarded (ADR-344 step 4, owner 2026-10-20)', function (TestRunner $r) {
    $F = \Twiza\Allocation\Application\Allocation\PolicyForm::class;
    $Def = \Twiza\Allocation\Domain\Policy\Builder\PolicyDefinition::class;
    $v1 = \Twiza\Allocation\Domain\Policy\Builder\V1Definition::from();

    /* ── 1. THE FORM ROUND TRIP KEEPS THE POLICY ── */
    $back = $F::toDefinition($F::fromDefinition($v1->toArray()));
    $r->assertSame($v1->identity(), $Def::fromArray($back)->identity(), 'SOLIDARITY_V1 through the form and back is the same policy (same identity)');
    $starter = $F::starter();
    $r->assertSame([], $Def::errors($starter), 'the starter is a valid policy');
    $r->assertSame($Def::fromArray($starter)->identity(), $Def::fromArray($F::toDefinition($F::fromDefinition($starter)))->identity(),
        'and so is its round trip');
    $rows = $F::fromDefinition($starter)['steps'];
    $r->assertSame($F::BLANK_ROWS, count($rows[0]['targets']), 'blank rows are offered, so a target or a term is added without a script');
    $r->assertSame([], array_filter(array_column($F::toDefinition(['steps' => $rows])['steps'], 'params'), static function ($p) {
        return isset($p['targets']) && $p['targets'] !== [];
    }), 'and blank rows are dropped on the way back');

    /* ── 2. WHAT A PERSON TYPES ── */
    $q = $F::toDefinition(['steps' => [['kind' => 'filter', 'criterion' => 'eligibility'],
        ['kind' => 'rank', 'criterion' => 'quota', 'targets' => [['partner' => '1513', 'share' => '40'], ['partner' => '1645', 'share' => '0,3']]]]]);
    $r->assertSame(['1513' => 0.4, '1645' => 0.3], $q['steps'][1]['params']['targets'], 'a share as « 40 » or « 0,3 » is a fraction');
    $s = $F::toDefinition(['steps' => [['kind' => 'filter', 'criterion' => 'eligibility'],
        ['kind' => 'score', 'score_mode' => 'formula', 'expr' => ' fairness * 2 ', 'normalise' => '1']]]);
    $r->assertSame(['kind' => 'score', 'formula' => 'fairness * 2', 'params' => ['normalise' => true]], $s['steps'][1], 'a formula score');
    $w = $F::toDefinition(['steps' => [['kind' => 'score', 'score_mode' => 'terms',
        'terms' => [['criterion' => 'locality', 'weight' => '2,5'], ['criterion' => '', 'weight' => '1'], ['criterion' => 'lead_time', 'weight' => 'x']]]]]);
    $r->assertSame([['criterion' => 'locality', 'weight' => 2.5]], $w['steps'][0]['terms'], 'a term needs a criterion and a number');
    $r->assert(in_array('eligibility_must_come_first', $Def::errors($w), true), 'and what the form makes is still validated');

    /* ── 3. THE BUTTONS ── */
    $ids = static function (array $d): array { return array_column($d['steps'], 'criterion'); };
    $r->assertSame(['eligibility', 'fairness', 'one_per_partner', 'least_recently_allocated', 'stable_hash'], $ids($F::apply($starter, 'down:1')), 'down');
    $r->assertSame(['eligibility', 'fairness', 'one_per_partner', 'least_recently_allocated', 'stable_hash'], $ids($F::apply($starter, 'up:2')), 'up');
    $r->assertSame($ids($starter), $ids($F::apply($starter, 'up:0')), 'the first step does not go up');
    $r->assertSame($ids($starter), $ids($F::apply($starter, 'down:4')), 'the last does not go down');
    $r->assertSame(['eligibility', 'fairness', 'least_recently_allocated', 'stable_hash'], $ids($F::apply($starter, 'remove:1')), 'remove');
    $r->assertSame(6, count($F::apply($starter, 'add')['steps']), 'add');
    $r->assertSame($ids($starter), $ids($F::apply($starter, 'remove:99')), 'an unknown step is ignored');
    $r->assertSame($ids($starter), $ids($F::apply($starter, 'drop table')), 'and so is an unknown button');

    /* ── 4. ONLY A DRAFT IS EVER WRITTEN ── */
    $repo = strip_php_comments((string) file_get_contents(twiza_allocation_dir() . '/src/Infrastructure/Persistence/PolicyEditRepository.php'));
    foreach (['updateDraft', 'deleteDraft', 'draftOf'] as $m) {
        $r->assert(strpos(php_method_body($repo, $m), 'self::DRAFT_ONLY') !== false, $m . '() matches a draft only, in its own WHERE');
    }
    $r->assertSame(1, substr_count($repo, '->update('), 'one UPDATE in the class, and it is the draft\'s');
    $r->assertSame(3, substr_count($repo, '->delete('), 'three DELETEs: a text, a draft, a scope');
    $r->assert(strpos(php_method_body($repo, 'createDraft'), "throw new \\RuntimeException('draft_exists')") !== false, 'one draft per policy at a time');
    $r->assert(strpos(php_method_body($repo, 'createDraft'), 'PolicyRepository::STATUS_DRAFT') !== false, 'and a new version is born a draft');
    $r->assert(stripos($repo, "'status' => PolicyRepository::STATUS_PUBLISHED") === false && stripos($repo, "'published'") === false
        && stripos($repo, 'TABLE_ACTIVATION') === false, 'nothing here publishes or activates (step 6)');
    $sc = php_method_body($repo, 'scopeIsEditable');
    $r->assert(strpos($sc, "is_default'] === 0") !== false && strpos($sc, '($byOwner || $this->read->activeVersion($idPolicy) === null)') !== false,
        'the default policy\'s scope never changes, and an active one\'s only by the owner (step 6)');
    foreach (['addScope', 'removeScope'] as $m) {
        $r->assert(strpos(php_method_body($repo, $m), '!$this->scopeIsEditable($idPolicy, $byOwner)') !== false, $m . '() asks first');
    }
    $r->assert($F === \Twiza\Allocation\Application\Allocation\PolicyForm::class
        && \Twiza\Allocation\Infrastructure\Persistence\PolicyEditRepository::codeIsValid('women-first')
        && !\Twiza\Allocation\Infrastructure\Persistence\PolicyEditRepository::codeIsValid('Women')
        && !\Twiza\Allocation\Infrastructure\Persistence\PolicyEditRepository::codeIsValid('x'), 'a policy code is lower-case letters, digits and dashes');
    $form = strip_php_comments((string) file_get_contents(twiza_allocation_dir() . '/src/Application/Allocation/PolicyForm.php'));
    $r->assert(strpos($form, 'Db::') === false && strpos($form, 'Tools::') === false && strpos($form, '_DB_PREFIX_') === false,
        'the form is pure: no request, no database');

    /* ── 5. THE SCREEN ── */
    $ctl = strip_php_comments((string) file_get_contents(twiza_allocation_dir() . '/controllers/admin/AdminTwizaAllocationPoliciesController.php'));
    $r->assert(strpos($ctl, "\$_SERVER['REQUEST_METHOD'] !== 'POST'") !== false && strpos($ctl, '$this->access(') !== false,
        'every write is POST and permission-checked');
    $r->assert(strpos($ctl, 'redirect_after') !== false && strpos($ctl, 'PrestaShopLogger::addLog') !== false, 'answered by a redirect, and logged');
    $r->assert(strpos($ctl, '_DB_PREFIX_') === false && strpos($ctl, 'Db::getInstance') === false, 'the controller holds no SQL');
    $r->assert(strpos($ctl, 'PolicyDefinition::errors(') !== false || strpos($ctl, 'Def::errors(') !== false, 'a draft is checked and its faults shown');
    $r->assert(strpos($ctl, 'new Product(') === false && strpos($ctl, 'Product::existsInDatabase(') !== false,
        'a product scope is checked by a read, never by loading a catalogue object (proposal_module_writes_catalogue)');
    $r->assert(strpos($ctl, 'eval(') === false && strpos($ctl, 'unserialize(') === false, 'nothing typed is executed');
    $r->assert(strpos($ctl, 'performance') !== false, 'a performance criterion is warned about, not hidden (owner)');
    $r->assert(strpos($ctl, "array_map([\$this, 'performanceName'], \$warnings)") !== false && strpos($ctl, 'self::CRITERIA[$c]') === false,
        'and the warning names it in words, from the same template as the menus — not by its code');
    $tpl = (string) file_get_contents(twiza_allocation_dir() . '/views/templates/admin/policies.tpl');
    preg_match_all('/<(input|select|textarea)\b[^>]*>/', $tpl, $fields);
    foreach ($fields[0] as $field) {
        if (strpos($field, 'type="checkbox"') !== false || strpos($field, 'type="hidden"') !== false || strpos($field, 'type="submit"') !== false || strpos($field, 'type="radio"') !== false) { continue; }
        preg_match('/\bid="([^"]+)"/', $field, $idm);
        $r->assert(isset($idm[1]) && (strpos($tpl, 'for="' . $idm[1] . '"') !== false), 'every field has a label (' . ($idm[1] ?? '?') . ')');
    }
    $r->assert(strpos($tpl, '<script src') === false && preg_match('/https?:\/\//', $tpl) !== 1, 'no outside script, no outside address');
    $r->assertSame(2, preg_match_all('/<label class="radio-inline"><input type="radio"/', $tpl), 'the two score modes are radios inside their labels');
    $r->assert(strpos($ctl, "in_array(\$action, ['submitTsPolicyPublish', 'submitTsPolicyActivate', 'submitTsPolicyDeactivate'], true) && !\$this->isOwner()") !== false,
        'publishing, activating and taking out of force are refused to anyone but an owner (step 6)');
    preg_match_all("/\\{l s='((?:[^'\\\\\\\\]|\\\\\\\\.)*)' d='Modules\\.Twizaallocation\\.Admin'/", $tpl, $m);
    $sources = array_unique($m[1]);
    $consts = substr($ctl, strpos($ctl, 'private const DONE'), strpos($ctl, 'public function __construct') - strpos($ctl, 'private const DONE'));
    preg_match_all("/=> '((?:[^'\\\\\\\\]|\\\\\\\\.)*)'/", $consts, $c1);
    preg_match_all("/->t\\('((?:[^'\\\\\\\\]|\\\\\\\\.)*)'/", $ctl, $c2);
    $sources = array_values(array_unique(array_merge($sources, $c1[1], $c2[1])));
    $sources = array_map('stripslashes', $sources);
    $r->assert(count($sources) > 100, 'the screen\'s strings are found (' . count($sources) . ')');
    foreach (['fr-FR', 'ar-SA'] as $locale) {
        $xlf = (string) file_get_contents(twiza_allocation_dir() . '/translations/' . $locale . '/ModulesTwizaallocationAdmin.' . $locale . '.xlf');
        $missing = array_values(array_filter($sources, static function (string $x) use ($xlf): bool {
            return !preg_match('/<trans-unit id="' . sha1($x) . '"[^>]*>\s*<source>[^<]*<\/source>\s*<target>[^<]+<\/target>/', $xlf);
        }));
        $r->assertSame([], array_slice($missing, 0, 5), 'every string has a ' . $locale . ' unit (' . count($missing) . ' missing)');
    }

    /* ── 6. THE MODULE ── */
    $main = strip_php_comments((string) file_get_contents(twiza_allocation_dir() . '/twizaallocation.php'));
    $r->assert(strpos($main, "'AdminTwizaAllocationPolicies'") !== false && strpos($main, 'installPoliciesTab()') !== false, 'the screen is a tab');
    $r->assert(strpos(php_method_body($main, 'uninstall'), 'POLICIES_TAB_CLASS') !== false, 'and uninstall removes it');
    $r->assert(strpos((string) file_get_contents(twiza_allocation_dir() . '/upgrade/upgrade-1.3.0.php'), 'installPoliciesTab()') !== false,
        'the 1.3.0 upgrade adds it');
});

$r->test('1121. Trying a policy on the observed demands — read only, the allocator\'s own path, the scope as the gate will read it (ADR-344 step 5, owner 2026-10-20)', function (TestRunner $r) {
    require_once twiza_solidarity_dir() . '/tests/InMemoryDb.php';
    $S = \Twiza\Allocation\Domain\Policy\Builder\ScopeMatch::class;
    $Def = \Twiza\Allocation\Domain\Policy\Builder\PolicyDefinition::class;

    /* ── 1. WHAT A SCOPE COVERS ── */
    $when = '2027-03-01 10:00:00';
    $r->assert($S::covers(['scope_type' => 'all', 'active' => 1], 5, [], $when), 'all covers every demand');
    $r->assert($S::covers(['scope_type' => 'category', 'id_target' => 12, 'active' => 1], 5, [2, 12], $when)
        && !$S::covers(['scope_type' => 'category', 'id_target' => 12, 'active' => 1], 5, [2, 13], $when), 'a category covers its products only');
    $r->assert($S::covers(['scope_type' => 'product', 'id_target' => 5, 'active' => 1], 5, [], $when)
        && !$S::covers(['scope_type' => 'product', 'id_target' => 6, 'active' => 1], 5, [], $when), 'a product covers itself only');
    $period = ['scope_type' => 'all', 'active' => 1, 'date_from' => '2027-02-15 00:00:00', 'date_to' => '2027-03-20 23:59:59'];
    $r->assert($S::covers($period, 5, [], $when) && $S::covers($period, 5, [], '2027-03-20 23:59:59')
        && !$S::covers($period, 5, [], '2027-03-21 00:00:00') && !$S::covers($period, 5, [], '2027-02-14 23:59:59'),
        'a period is closed at both ends');
    $r->assert(!$S::covers(['scope_type' => 'all', 'active' => 0], 5, [], $when), 'an inactive scope covers nothing');
    $r->assert(!$S::covers(['scope_type' => 'region', 'id_target' => 1, 'active' => 1], 5, [], $when)
        && !$S::covers(['scope_type' => 'category', 'id_target' => 0, 'active' => 1], 5, [0], $when), 'an unknown or empty scope covers nothing');
    $r->assert(!$S::coversAny([], 5, [], $when) && $S::coversAny([['scope_type' => 'product', 'id_target' => 6], ['scope_type' => 'all']], 5, [], $when),
        'several scopes: any one is enough');
    $src = strip_php_comments((string) file_get_contents(twiza_allocation_dir() . '/src/Domain/Policy/Builder/ScopeMatch.php'));
    $r->assert(strpos($src, '\\Db') === false && strpos($src, 'Db::') === false && strpos($src, '\\Product') === false && strpos($src, 'Tools::') === false,
        'pure: the caller reads the categories');

    /* ── 2. THE REPLAY ON SYNTHETIC DEMANDS ── */
    $M = new \Twiza\Allocation\Application\Allocation\CandidateMaterialiser(null, new \Twiza\Solidarity\Infrastructure\Allocation\CoreAllocationInputs());
    $syn = \Twiza\Allocation\Domain\Allocation\CandidateReason::SOURCE_SYNTHETIC;
    $inputs = [
        1 => $M->materialiseFrom([], 1, 'a', 7, 0, 1, 6, null, null, 2, $syn, [], []),
        2 => $M->materialiseFrom([e2offer(11, 101)], 2, 'b', 7, 0, 1, 6, null, null, 2, $syn, [11 => [101 => 5]], []),
        3 => $M->materialiseFrom([e2offer(11, 101), e2offer(12, 102)], 3, 'c', 8, 0, 1, 6, null, null, 2, $syn, [11 => [101 => 5], 12 => [102 => 5]], []),
        4 => $M->materialiseFrom([e2offer(11, 101), e2offer(12, 102)], 4, 'd', 8, 0, 1, 6, null, null, 2, $syn, [11 => [101 => 5], 12 => [102 => 5]], []),
    ];
    $asked = [];
    $fake = new class($inputs, $asked) {
        private $inputs; public $asked;
        public function __construct(array $inputs, array &$asked) { $this->inputs = $inputs; $this->asked = &$asked; }
        public function forOpportunity(int $id, int $idLang = 2) { $this->asked[] = $id; return $this->inputs[$id] ?? null; }
    };
    $db = new \InMemoryDb();
    $db->seed('FROM `' . _DB_PREFIX_ . 'ts_allocation_opportunity`', [
        ['id' => 4, 'id_product' => 8, 'seen' => '2027-03-01 10:00:00'], ['id' => 3, 'id_product' => 8, 'seen' => '2026-10-01 10:00:00'],
        ['id' => 2, 'id_product' => 7, 'seen' => '2026-10-01 10:00:00'], ['id' => 1, 'id_product' => 7, 'seen' => '2026-10-01 10:00:00']]);
    $replay = new \Twiza\Allocation\Application\Allocation\PolicyReplay($fake, $db, new \Twiza\Allocation\Infrastructure\Persistence\FactorRepository($db),
        static function (int $p): array { return $p === 8 ? [2, 40] : [2]; });
    $v1 = \Twiza\Allocation\Domain\Policy\Builder\V1Definition::from();
    $hashA = $Def::fromArray(['schema' => 1, 'steps' => [['kind' => 'filter', 'criterion' => 'eligibility'],
        ['kind' => 'tie_break', 'criterion' => 'stable_hash', 'params' => ['salt' => 'a']]]]);

    $same = $replay->compare($v1, $v1, null, 2);
    $r->assertSame([4, 1, 1, 2, 3, 0, 0], [$same['tried'], $same['no_eligible'], $same['single'], $same['competitive'], $same['same'], $same['different'], $same['errors']],
        'a policy beside itself: every demand counted, none differs');
    $r->assertSame($same['single'] + $same['competitive'], $same['same'] + $same['different'] + $same['errors'], 'every demand with a partner is compared');
    $r->assertSame(3, $same['partners'][11]['eligible'] ?? null, 'a partner\'s chances are counted where it could supply');
    $r->assertSame(array_sum(array_column($same['partners'], 'base')), array_sum(array_column($same['partners'], 'trial')),
        'and both sides hand out the same number of demands');
    $r->assertSame([], $db->writes(), 'nothing is written');
    $found = false;
    foreach ($db->statements() as $sql) {
        $found = $found || preg_match('/^\s*(INSERT|UPDATE|DELETE|REPLACE|CREATE|DROP|ALTER|TRUNCATE)\b/i', $sql) === 1;
    }
    $r->assert(!$found, 'not even by a raw statement');

    $scoped = $replay->compare($v1, $hashA, [['scope_type' => 'category', 'id_target' => 40, 'active' => 1, 'date_from' => '2027-01-01 00:00:00']], 2);
    $r->assertSame([1, 3], [$scoped['tried'], $scoped['out_of_scope']], 'a scope tries only what it covers: category and period');
    $r->assertSame($scoped['tried'], $scoped['no_eligible'] + $scoped['single'] + $scoped['competitive'], 'and the counts still add up');
    $diffs = 0;
    foreach (['a', 'b', 'c', 'd', 'e', 'f'] as $salt) {
        $h = $Def::fromArray(['schema' => 1, 'steps' => [['kind' => 'filter', 'criterion' => 'eligibility'],
            ['kind' => 'tie_break', 'criterion' => 'stable_hash', 'params' => ['salt' => $salt]]]]);
        $x = $replay->compare($v1, $h, null, 2);
        $diffs += $x['different'];
        foreach ($x['differences'] as $d) {
            $r->assert($d['base'] !== $d['trial'] && $d['eligible'] >= 2, 'a listed difference names two different partners, where there was a choice');
        }
    }
    $r->assert($diffs > 0, 'a different policy is seen to differ (' . $diffs . ' over six draws)');

    /* ── 3. THE SOURCE ── */
    $rp = strip_php_comments((string) file_get_contents(twiza_allocation_dir() . '/src/Application/Allocation/PolicyReplay.php'));
    $r->assert(strpos($rp, 'Simulation' . '\\') === false, 'it does not name the laboratory (ADR-278): it runs where the allocator runs');
    $r->assert(strpos($rp, 'ProductionSnapshotAdapter::candidates(') !== false && strpos($rp, 'forOpportunity(') !== false,
        'and through the allocator\'s own path: the materialiser, then the snapshot adapter');
    foreach (['->insert(', '->update(', '->delete(', '->execute(', 'INSERT', 'UPDATE `', 'DELETE', 'Configuration::updateValue', 'addLog'] as $w) {
        $r->assert(strpos($rp, $w) === false, 'it never writes (' . $w . ')');
    }
    $r->assert(strpos($rp, 'LIMIT \' . self::LIMIT') !== false, 'and it reads a bounded number of demands');

    /* ── 4. THE SCREEN ── */
    $ctl = strip_php_comments((string) file_get_contents(twiza_allocation_dir() . '/controllers/admin/AdminTwizaAllocationPoliciesController.php'));
    $body = php_method_body($ctl, 'replay');
    $r->assert(strpos($body, "(int) \$version['id_ts_allocation_policy'] !== \$idPolicy") !== false, 'only a version of this policy is tried');
    $r->assert(strpos($body, 'PolicyDefinition::errors($data)') !== false && strpos($body, "'faults'") !== false, 'a faulty version is refused, with its faults');
    $r->assert(strpos($body, '$this->read->findDefault()') !== false, 'beside the policy in force: its own active version, or the default policy\'s');
    $r->assert(strpos($body, "(int) \$policy['is_default'] === 1 || \$scopes === []") !== false, 'the default policy, or one without a scope, is tried everywhere');
    $r->assert(strpos($ctl, "Tools::isSubmit('tstry')") === false && strpos($body, 'redirect_after') === false, 'trying is a plain read: no submit, no redirect');
    $repo = strip_php_comments((string) file_get_contents(twiza_allocation_dir() . '/src/Infrastructure/Persistence/PolicyRepository.php'));
    $r->assert(strpos(php_method_body($repo, 'findDefault'), '`is_default` = 1') !== false, 'the default policy is the one marked so');
    $tpl = (string) file_get_contents(twiza_allocation_dir() . '/views/templates/admin/policies.tpl');
    $r->assert(strpos($tpl, 'id="ts-try"') !== false && strpos($tpl, "today’s catalogue, stock and history") !== false,
        'the screen says the candidates are today\'s');
    $r->assert(strpos($tpl, "there is nothing to compare") !== false, 'and does not call « the same » what could not be compared');
});

$r->test('1122. The owner publishes, activates and rolls back; the allocator runs what is in force, held to its identity (ADR-344 step 6, owner 2026-10-20)', function (TestRunner $r) {
    $O = \Twiza\Allocation\Application\Allocation\OwnerRule::class;
    $R = \Twiza\Allocation\Domain\Policy\Builder\PolicyResolver::class;
    $A = \Twiza\Allocation\Application\Allocation\ActivePolicySource::class;
    $Def = \Twiza\Allocation\Domain\Policy\Builder\PolicyDefinition::class;

    /* ── 1. WHO THE OWNER IS ── */
    $r->assert($O::isOwnerProfile($O::adminProfile(), true), 'an active SuperAdmin account is an owner (owner, 2026-10-20)');
    $r->assert(!$O::isOwnerProfile($O::adminProfile(), false), 'an inactive one is not');
    $r->assert(!$O::isOwnerProfile($O::adminProfile() + 1, true), 'nor any other profile');
    $r->assert(!$O::isOwner(null), 'nor nobody');
    $r->assertSame(1, $O::adminProfile(), 'PrestaShop\'s administrator profile');

    /* ── 2. WHICH VERSION APPLIES ── */
    $when = '2027-03-01 10:00:00';
    $def = ['id_ts_allocation_policy' => 1, 'is_default' => 1, 'id_ts_allocation_policy_activation' => 1, 'id_ts_allocation_policy_version' => 1];
    $a = ['id_ts_allocation_policy' => 2, 'is_default' => 0, 'id_ts_allocation_policy_activation' => 5, 'id_ts_allocation_policy_version' => 20];
    $b = ['id_ts_allocation_policy' => 3, 'is_default' => 0, 'id_ts_allocation_policy_activation' => 6, 'id_ts_allocation_policy_version' => 30];
    $cat = static function (int $id, int $prio, array $extra = []): array { return ['scope_type' => 'category', 'id_target' => $id, 'priority' => $prio, 'active' => 1] + $extra; };
    $v = static function ($row): ?int { return $row === null ? null : (int) $row['id_ts_allocation_policy_version']; };
    $r->assertSame(1, $v($R::choose([$def, $a], [2 => [$cat(40, 10)]], 7, [2], $when)), 'nothing covers it: the default');
    $r->assertSame(20, $v($R::choose([$def, $a], [2 => [$cat(40, 10)]], 7, [2, 40], $when)), 'a covering scope wins over the default');
    $r->assertSame(1, $v($R::choose([$def, $a], [], 7, [40], $when)), 'a policy without a scope covers nothing');
    $r->assertSame(30, $v($R::choose([$def, $a, $b], [2 => [$cat(40, 10)], 3 => [$cat(40, 20)]], 7, [40], $when)), 'the higher priority wins');
    $r->assertSame(30, $v($R::choose([$a, $def, $b], [2 => [$cat(40, 10)], 3 => [$cat(40, 10)]], 7, [40], $when)), 'on equal priority, the later activation');
    $r->assertSame(30, $v($R::choose([$b, $a, $def], [2 => [$cat(40, 10)], 3 => [$cat(40, 10)]], 7, [40], $when)), 'whatever the order of the rows');
    $r->assertSame(1, $v($R::choose([$def, $a], [2 => [$cat(40, 10, ['date_to' => '2027-02-01 00:00:00'])]], 7, [40], $when)), 'a period over: the default again');
    $r->assertSame(null, $v($R::choose([$a], [2 => [$cat(40, 10)]], 7, [2], $when)), 'no default in force and nothing covers it: nothing');
    $res = strip_php_comments((string) file_get_contents(twiza_allocation_dir() . '/src/Domain/Policy/Builder/PolicyResolver.php'));
    $r->assert(strpos($res, 'ScopeMatch::covers(') !== false && strpos($res, 'Db') === false, 'pure, and through the same ScopeMatch as the replay');

    /* ── 3. WHAT RUNS, AND THE IDENTITY IT IS HELD TO ── */
    $F = new \Twiza\Allocation\Infrastructure\Persistence\FactorRepository(new \InMemoryDb());
    $none = $A::build(null, $F);
    $r->assertSame([null, $A::NO_POLICY], [$none['policy'], $none['refusal']], 'nothing in force: a refusal, never a fallback');
    $v1 = \Twiza\Allocation\Domain\Policy\Builder\V1Definition::from();
    $legacy = ['id_ts_allocation_policy_version' => 1, 'identity' => $v1->identity(), 'definition' => $v1->toJson(),
        'legacy_identity' => \Twiza\Allocation\Application\Allocation\OperationalAllocationService::APPROVED_POLICY_IDENTITY];
    $run = $A::build($legacy, $F);
    $r->assert($run['policy'] instanceof \Twiza\Allocation\Domain\Policy\V1\SolidarityV1Policy, 'SOLIDARITY_V1 runs as the frozen code, not through the engine');
    $r->assertSame([$run['policy']->identity(), ''], [$run['expected'], $run['refusal']], 'held to the identity the owner froze, which it has');
    $r->assertSame($A::DRIFTED, $A::build(['identity' => str_repeat('0', 64)] + $legacy, $F)['refusal'], 'a legacy version whose definition moved is refused');
    $starter = $Def::fromArray(\Twiza\Allocation\Application\Allocation\PolicyForm::starter());
    $composed = ['id_ts_allocation_policy_version' => 9, 'identity' => $starter->identity(), 'definition' => $starter->toJson(), 'legacy_identity' => null];
    $run = $A::build($composed, $F);
    $r->assert($run['policy'] instanceof \Twiza\Allocation\Application\Allocation\FactorAwarePolicy, 'any other version runs through the engine, reading the factors');
    $r->assertSame([$starter->identity(), $starter->identity(), ''], [$run['policy']->identity(), $run['expected'], $run['refusal']],
        'held to the identity fixed when it was published');
    $r->assertSame($A::DRIFTED, $A::build(['definition' => str_replace('stable_hash', 'least_recently_allocated', $starter->toJson())] + $composed, $F)['refusal'],
        'a definition changed after publication is refused, never repaired');
    $r->assertSame($A::DRIFTED, $A::build(['definition' => '{not json'] + $composed, $F)['refusal'], 'and so is an unreadable one');
    $r->assertSame(\Twiza\Allocation\Domain\Policy\Builder\PolicyEngine::VERSION, $run['policy']->version(), 'its decisions name the engine version');

    /* ── 4. THE OWNER'S ACTS ── */
    $lc = strip_php_comments((string) file_get_contents(twiza_allocation_dir() . '/src/Infrastructure/Persistence/PolicyLifecycleRepository.php'));
    $pub = php_method_body($lc, 'publish');
    $r->assert(strpos($pub, "AND `status` = \\'draft\\'") !== false && strpos($pub, 'PolicyDefinition::errors($data) !== []') !== false,
        'only a valid draft is published: the status is in the UPDATE\'s own WHERE');
    $r->assert(strpos($pub, "'identity' => pSQL(\$identity)") !== false && strpos($pub, "'identical_to_version:'") !== false,
        'its identity is fixed then, and a copy of a published version is refused');
    $act = php_method_body($lc, 'activate');
    $r->assert(strpos($act, 'STATUS_PUBLISHED') !== false && strpos($act, "'reason_required'") !== false && strpos($act, "'identity_mismatch'") !== false,
        'only a published version, with a reason, still matching its identity, is activated');
    $r->assert(strpos($act, "(int) \$version['id_ts_allocation_policy'] !== \$idPolicy") !== false, 'and only for its own policy');
    $r->assert(strpos($act, 'SELECT @@in_transaction') !== false && strpos($act, "'ROLLBACK'") !== false,
        'closing the old and opening the new are one transaction — joining the caller\'s when there is one');
    $r->assert(strpos(php_method_body($lc, 'deactivate'), "'default_stays_active'") !== false, 'the default policy is never left without a version in force');
    $r->assertSame(1, substr_count($lc, '->update(PolicyRepository::TABLE_ACTIVATION'), 'an activation is updated in one place only');
    $r->assert(strpos(php_method_body($lc, 'close'), 'self::OPEN') !== false && strpos($lc, '->delete(') === false,
        'which closes the open row and nothing else; nothing is ever deleted');
    $ctl = strip_php_comments((string) file_get_contents(twiza_allocation_dir() . '/controllers/admin/AdminTwizaAllocationPoliciesController.php'));
    $r->assert(strpos($ctl, 'OwnerRule::isOwner($this->context->employee)') !== false && strpos($ctl, "addLog('twizaallocation: policy ' . \$action . ' refused, not an owner', 2") !== false,
        'the screen asks OwnerRule, and logs a refusal');
    $fac = strip_php_comments((string) file_get_contents(twiza_allocation_dir() . '/controllers/admin/AdminTwizaAllocationFactorsController.php'));
    $r->assert(strpos($fac, "\$this->inForce((string) \$factor['code']) && !OwnerRule::isOwner(\$this->context->employee)") !== false,
        'a factor read by a policy in force is changed by an owner only (owner, 2026-10-20)');
    $src = strip_php_comments((string) file_get_contents(twiza_allocation_dir() . '/src/Application/Allocation/ActivePolicySource.php'));
    $r->assert(strpos(php_method_body($src, 'factorCodesInForce'), '->criteria()') !== false, 'every criterion of a version in force counts, formulas included');

    /* ── 5. THE ALLOCATOR ── */
    $svc = strip_php_comments((string) file_get_contents(twiza_allocation_dir() . '/src/Application/Allocation/OperationalAllocationService.php'));
    $r->assert(strpos($svc, '$this->source = $policy === null ? ($source ?: new ActivePolicySource()) : null;') !== false,
        'no policy handed in: the one in force for each demand');
    $r->assert(strpos($svc, '$this->source->forOpportunity($opportunity)') !== false && substr_count($svc, '$this->identityRefusal()') === 2,
        'held to its identity, as the frozen policy always was');
    $r->assert(strpos($svc, "'policy_version' => \$this->policyVersion()") !== false, 'and each decision records which code decided');

    $crit = strip_php_comments((string) file_get_contents(twiza_allocation_dir() . '/controllers/admin/AdminTwizaAllocationController.php'));
    $body = php_method_body($crit, 'policiesInForce');
    $r->assert(strpos($body, '$read->activeVersions()') !== false && strpos($body, "'legacy_identity'") !== false,
        'the criteria screen knows when other policies are in force, or the default no longer runs V1');
    $atpl = (string) file_get_contents(twiza_allocation_dir() . '/views/templates/admin/allocation.tpl');
    $r->assert(strpos($atpl, '!$ts_default_is_v1') !== false && strpos($atpl, '$ts_other_policies|@count > 0') !== false,
        'and says so, rather than presenting V1 as what decides everything');

    /* ── 6. SCHEMA ── */
    $sql = strip_sql_comments((string) file_get_contents(twiza_allocation_dir() . '/sql/install.sql'));
    $r->assert(strpos($sql, '`deactivation_reason` TEXT NULL') !== false, 'taking a version out of force says why, on a fresh install');
    $up = (string) file_get_contents(twiza_allocation_dir() . '/upgrade/upgrade-1.4.0.php');
    $r->assert(strpos($up, "LIKE \\'deactivation_reason\\'") !== false, 'and the upgrade adds it only where absent');
});

exit($r->summary());
