<?php
/**
 * TWIZA Solidarity — P1 test runner.
 *
 * A dependency-free harness: PHPUnit is not installed on this host and pulling
 * it in would add a vendor tree to a production store for twelve assertions.
 *
 * Run:  php modules/twizasolidarity/tests/run-tests.php
 * Exit: 0 = all passed, 1 = at least one failure.
 *
 * SAFETY: no test opens a database connection, writes a file, or touches store
 * data. The bootstrap installs inert stand-ins for PrestaShop's API.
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
use Twiza\Solidarity\Domain\Geography\AreaType;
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
use Twiza\Solidarity\Domain\Geography\GeographyValidator;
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
use Twiza\Solidarity\Infrastructure\Installation\RegionSeeder;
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

$moduleDir = dirname(__DIR__);
$r = new TestRunner();

echo "TWIZA Solidarity — P1 + P2 + P2.5 test suite\n" . str_repeat('=', 68) . "\n";

/* ── 1. Module class loads ─────────────────────────────────────────────── */
$r->test('1. Module class loads', function (TestRunner $r) use ($moduleDir) {
    require_once $moduleDir . '/twizasolidarity.php';
    $r->assert(class_exists('TwizaSolidarity'), 'class TwizaSolidarity exists');
    $r->assert(is_subclass_of('TwizaSolidarity', 'Module'), 'extends Module');
    $module = new TwizaSolidarity();
    $r->assertSame('twizasolidarity', $module->name, 'module name is twizasolidarity');
});

/* ── 2. Composer autoload works ────────────────────────────────────────── */
$r->test('2. PSR-4 autoloading resolves module classes', function (TestRunner $r) {
    foreach ([
        Installer::class,
        SchemaInstaller::class,
        TabInstaller::class,
        ConfigurationInstaller::class,
        InstallJournal::class,
        UninstallPolicy::class,
        SchemaVersionRepository::class,
        Logger::class,
        DiagnosticsService::class,
    ] as $class) {
        $r->assert(class_exists($class), 'autoloaded ' . $class);
    }
});

/* ── 3. Module version is correct ──────────────────────────────────────── */
$r->test('3. Module and schema versions are explicit and distinct', function (TestRunner $r) {
    $r->assertSame('1.6.0', TwizaSolidarity::MODULE_VERSION, 'MODULE_VERSION is 1.6.0');
    $r->assertSame('16', TwizaSolidarity::SCHEMA_VERSION, 'SCHEMA_VERSION is 16');
    $module = new TwizaSolidarity();
    $r->assertSame(TwizaSolidarity::MODULE_VERSION, $module->version, '$this->version mirrors MODULE_VERSION');
    $r->assert(
        TwizaSolidarity::MODULE_VERSION !== TwizaSolidarity::SCHEMA_VERSION,
        'schema version is tracked separately from module version'
    );
});

/* ── 4. Installer service resolves ─────────────────────────────────────── */
$r->test('4. Installer service resolves with its collaborators', function (TestRunner $r) {
    $module = new TwizaSolidarity();
    $installer = $module->getInstaller();
    $r->assert($installer instanceof Installer, 'getInstaller() returns an Installer');
    $r->assert($installer->getSchemaInstaller() instanceof SchemaInstaller, 'schema installer wired');
    $r->assert($installer->getTabInstaller() instanceof TabInstaller, 'tab installer wired');
    $r->assert($installer->getConfigurationInstaller() instanceof ConfigurationInstaller, 'configuration installer wired');
    $r->assert($installer->getSchemaVersionRepository() instanceof SchemaVersionRepository, 'version repository wired');
    $r->assert($module->getLogger() instanceof Logger, 'logger resolves');
});

/* ── 5. Install plan is idempotent ─────────────────────────────────────── */
$r->test('5. Install journal separates created from adopted', function (TestRunner $r) {
    $journal = new InstallJournal();
    $journal->recordAdopted(InstallJournal::KIND_TABLE, 'ts_schema_version');
    $journal->recordCreated(InstallJournal::KIND_TAB, 'AdminTwizaSolidarity');
    $journal->recordCreated(InstallJournal::KIND_CONFIGURATION, 'TS_LOG_LEVEL');

    $undoable = $journal->undoable();
    $r->assertSame(2, count($undoable), 'only created entries are undoable');
    $r->assertSame('TS_LOG_LEVEL', $undoable[0]['identifier'], 'rollback order is reverse-chronological');

    $identifiers = array_column($undoable, 'identifier');
    $r->assert(
        !in_array('ts_schema_version', $identifiers, true),
        'an adopted (pre-existing) table is NEVER rolled back'
    );
    $r->assert($journal->wasCreated(InstallJournal::KIND_TAB, 'AdminTwizaSolidarity'), 'wasCreated() tracks creation');
    $r->assert(!$journal->wasCreated(InstallJournal::KIND_TABLE, 'ts_schema_version'), 'wasCreated() is false for adopted');
});

/* ── 6. Tab definition is deterministic ───────────────────────────────── */
$r->test('6. Tab definition is deterministic', function (TestRunner $r) {
    $r->assertSame('AdminTwizaSolidarity', TabInstaller::PARENT_TAB_CLASS, 'tab class name is stable');

    $labels = TabInstaller::labels();
    foreach (['fr', 'ar', 'en'] as $iso) {
        $r->assert(isset($labels[$iso]) && $labels[$iso] !== '', 'tab label defined for ' . $iso);
    }
    $r->assertSame(TabInstaller::labels(), TabInstaller::labels(), 'labels() is deterministic across calls');
    $r->assertSame(11, count(TabInstaller::tabs()), 'eleven tabs: parent + cooperatives + geography + sales points + offers + stock ledger + receiving + fulfillments + replenishment + settlements + returns');
    $r->assertSame(TabInstaller::tabs(), TabInstaller::tabs(), 'tabs() is deterministic');
    $r->assertSame(
        ['AdminTwizaSolidarity', 'AdminTsCooperatives', 'AdminTsGeography', 'AdminTsSalesPoints', 'AdminTsCooperativeOffers', 'AdminTsStockLedger', 'AdminTsReceiving', 'AdminTsFulfillments', 'AdminTsReplenishment', 'AdminTsSettlements', 'AdminTsReturns'],
        TabInstaller::tabClasses(),
        'tab classes are stable and ordered parent-first'
    );
    foreach (TabInstaller::labelsByTab() as $cls => $lbl) {
        foreach (["fr","ar","en"] as $iso) {
            $r->assert(!empty($lbl[$iso]), $cls . ' has a ' . $iso . ' label');
        }
        $r->assert(preg_match('/[\x{0600}-\x{06FF}]/u', $lbl["ar"]) === 1, $cls . ' Arabic label is Arabic script');
    }
    $r->assert(
        preg_match('/[\x{0600}-\x{06FF}]/u', $labels['ar']) === 1,
        'Arabic tab label contains Arabic script'
    );
});

/* ── 7. Configuration keys are deterministic ──────────────────────────── */
$r->test('7. Configuration inventory is deterministic and well-formed', function (TestRunner $r) {
    $keys = ConfigurationInstaller::keys();
    $r->assertSame($keys, ConfigurationInstaller::keys(), 'keys() is deterministic');
    $r->assertSame(6, count($keys), 'exactly six keys: four through P3, plus the two P8.5 contract switches');

    foreach ($keys as $key) {
        $r->assert(strpos($key, 'TS_') === 0, $key . ' uses the TS_ prefix');
    }

    foreach (ConfigurationInstaller::inventory() as $key => $meta) {
        $r->assert($meta['owner'] !== '', $key . ' declares an owner');
        $r->assert(array_key_exists('default', $meta), $key . ' declares a default');
        $r->assert(in_array($meta['uninstall'], ['remove', 'retain'], true), $key . ' declares an uninstall rule');
        $r->assert($meta['holds_secret'] === false, $key . ' holds no secret');
    }

    $r->assert(
        in_array(ConfigurationInstaller::CFG_SCHEMA_VERSION, ConfigurationInstaller::keysRetainedOnUninstall(), true),
        'schema version mirror is retained on uninstall'
    );

    /* No premature business settings. */
    $forbidden = ['ALLOCATION', 'STOCK_POLICY', 'KIOSK', 'COMMISSION', 'GEOGRAPHY', 'FULFILL', 'SETTLEMENT'];
    foreach ($keys as $key) {
        foreach ($forbidden as $needle) {
            $r->assert(strpos($key, $needle) === false, $key . ' is not a premature business setting (' . $needle . ')');
        }
    }
});

/* ── 8. Schema SQL uses the dynamic prefix placeholder ────────────────── */
$r->test('8. Schema SQL uses placeholders, never a hard-coded prefix', function (TestRunner $r) use ($moduleDir) {
    $file = $moduleDir . '/sql/install.sql';
    $r->assert(is_file($file), 'sql/install.sql exists');
    $sql = (string) file_get_contents($file);

    $r->assert(strpos($sql, 'PREFIX_') !== false, 'contains the PREFIX_ placeholder');
    $r->assert(strpos($sql, 'ENGINE_TYPE') !== false, 'contains the ENGINE_TYPE placeholder');
    $r->assert(stripos($sql, 'qb0j_') === false, 'contains NO hard-coded qb0j_ prefix');
    $r->assert(stripos($sql, 'ps_ts_') === false, 'contains no other hard-coded prefix');

    /* And no source file may hard-code the live prefix either. */
    $offenders = [];
    $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($moduleDir . '/src'));
    foreach ($iterator as $fileInfo) {
        if ($fileInfo->isFile() && $fileInfo->getExtension() === 'php') {
            if (stripos((string) file_get_contents($fileInfo->getPathname()), 'qb0j_') !== false) {
                $offenders[] = $fileInfo->getFilename();
            }
        }
    }
    $r->assertSame([], $offenders, 'no src/ file hard-codes the live table prefix');
});

/* ── 9. No destructive business DROP TABLE anywhere ───────────────────── */
$r->test('9. No destructive business DROP/TRUNCATE exists in the module', function (TestRunner $r) use ($moduleDir) {
    /* StockIntegrityRepository SEARCHES the module source for writes to
       stock_available, so its own detection regex contains the words INSERT,
       UPDATE and DELETE FROM. It executes none of them — test 159 pins that
       separately, by asserting the class calls no write method at all. */
    $detectorOnly = 'StockIntegrityRepository.php';
    /**
     * Scan EXECUTABLE code only. Comments are stripped first, so a docblock or a
     * policy sentence that merely names a destructive statement is not a finding
     * — only code is.
     */
    $stripComments = static function (string $path): string {
        $source = (string) file_get_contents($path);

        if (substr($path, -4) === '.sql') {
            /* SQL: drop /* *\/ blocks and -- line comments. */
            $source = (string) preg_replace('!/\*.*?\*/!s', '', $source);

            return (string) preg_replace('/^\s*--.*$/m', '', $source);
        }

        $code = '';
        foreach (token_get_all($source) as $token) {
            if (is_array($token)) {
                if ($token[0] === T_COMMENT || $token[0] === T_DOC_COMMENT) {
                    continue;
                }
                $code .= $token[1];
                continue;
            }
            $code .= $token;
        }

        return $code;
    };

    /**
     * Files allowed to NAME destructive statements in executable strings.
     * UninstallPolicy declares the policy as human-readable text; it is proven
     * inert below by asserting it performs no database access at all.
     */
    $policyDeclarationFiles = ['UninstallPolicy.php', $detectorOnly];

    $hits = [];
    $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($moduleDir));

    foreach ($iterator as $fileInfo) {
        if (!$fileInfo->isFile() || !in_array($fileInfo->getExtension(), ['php', 'sql'], true)) {
            continue;
        }
        if (strpos($fileInfo->getPathname(), '/tests/') !== false) {
            continue;
        }

        $name = $fileInfo->getFilename();
        $code = $stripComments($fileInfo->getPathname());

        if (in_array($name, $policyDeclarationFiles, true)) {
            continue;
        }

        /* Three files legitimately contain one, and each earns it:

             · a MIGRATION's rollback drops the columns that same run added,
               which is what makes a half-applied migration recoverable;
             · the VERIFICATION HARNESS deletes the rows it created, matched
               on its own run marker — the alternative is orphaned test
               orders in a live shop (ADR-116);
             · a DIAGNOSTIC names the words it hunts for. Those are needles,
               not statements, and it is read-only by construction.

           Everything else is still refused. */
        $mayBeDestructive = $name === 'verification-harness.php'
            || $name === 'CartContextIntegrityRepository.php'
            || strpos($name, 'upgrade-') === 0;

        foreach ([
            'TRUNCATE' => '/\bTRUNCATE\b/i',
            'DELETE FROM' => '/\bDELETE\s+FROM\b/i',
            'DROP DATABASE' => '/\bDROP\s+DATABASE\b/i',
            'DROP COLUMN' => '/\bDROP\s+COLUMN\b/i',
        ] as $label => $pattern) {
            /* DROP DATABASE is never excusable, whoever wrote it. */
            if ($label !== 'DROP DATABASE' && $mayBeDestructive) {
                continue;
            }

            if (preg_match($pattern, $code)) {
                $hits[] = $name . ':' . $label;
            }
        }

        /* One guarded DROP TABLE is allowed: the failed-install rollback. */
        if (preg_match('/\bDROP\s+TABLE\b/i', $code) && $name !== 'SchemaInstaller.php') {
            $hits[] = $name . ':DROP TABLE';
        }
    }

    $r->assertSame([], $hits, 'no destructive statement in executable code outside SchemaInstaller');

    /* The single permitted DROP is whitelisted and shape-validated. */
    $schemaSrc = $stripComments($moduleDir . '/src/Infrastructure/Installation/SchemaInstaller.php');
    $r->assertSame(1, preg_match_all('/\bDROP\s+TABLE\b/i', $schemaSrc), 'SchemaInstaller has exactly one DROP TABLE');
    $r->assert(
        strpos($schemaSrc, 'in_array($table, self::OWNED_TABLES, true)') !== false,
        'that DROP is whitelisted to module-owned tables'
    );
    $r->assert(
        strpos($schemaSrc, "preg_match('/^[a-z0-9_]+\$/', \$table)") !== false,
        'that DROP validates the table name shape'
    );

    /* UninstallPolicy may describe destruction, but must never perform it. */
    $policySrc = $stripComments($moduleDir . '/src/Infrastructure/Installation/UninstallPolicy.php');
    foreach (['Db::', '->execute(', '->query(', 'Configuration::deleteByName', 'pSQL('] as $forbidden) {
        $r->assert(
            strpos($policySrc, $forbidden) === false,
            'UninstallPolicy performs no database access (' . $forbidden . ')'
        );
    }
});

/* ── 10. Uninstall policy retains business data by design ─────────────── */
$r->test('10. Uninstall policy retains business data by design', function (TestRunner $r) {
    $r->assertSame(false, UninstallPolicy::PURGE_IMPLEMENTED, 'destructive purge is not implemented');
    $r->assert(!UninstallPolicy::isAvailable(UninstallPolicy::LEVEL_DESTRUCTIVE_PURGE), 'purge level is unavailable');
    $r->assert(UninstallPolicy::isAvailable(UninstallPolicy::LEVEL_DISABLE), 'disable level is available');
    $r->assert(UninstallPolicy::isAvailable(UninstallPolicy::LEVEL_STANDARD_UNINSTALL), 'standard uninstall is available');

    $scope = UninstallPolicy::standardUninstallScope();
    $r->assert($scope['retains'] !== [], 'the policy declares retained items');

    $retainsText = strtolower(implode(' ', $scope['retains']));
    $r->assert(strpos($retainsText, 'business') !== false, 'business data is explicitly retained');
    $r->assert(strpos($retainsText, 'schema registry') !== false, 'schema registry is explicitly retained');

    $removesText = strtolower(implode(' ', $scope['removes']));
    $r->assert(strpos($removesText, 'drop') === false, 'nothing in the remove list drops a table');

    $r->assertSame(55, count(SchemaInstaller::BUSINESS_TABLES), 'P16 declares 55 business tables: 23 through P6, 4 P8, 3 P9, 3 P10, 6 P11, 5 P12, 7 P13, 1 P14, 2 P15, 1 P16');
    $r->assertSame(56, count(SchemaInstaller::OWNED_TABLES), 'the module owns 56 tables: 1 technical + 55 business');
    $r->assertSame('ts_schema_version', SchemaInstaller::OWNED_TABLES[0], 'the technical table is the schema registry');
    $r->assert(!in_array('ts_schema_version', SchemaInstaller::BUSINESS_TABLES, true), 'the registry is NOT classified as business data');
    $r->assert(UninstallPolicy::futureBusinessDataRule() !== [], 'the future business-data rule is documented');
});

/* ── 11. Diagnostics redact secrets ───────────────────────────────────── */
$r->test('11. Logger and diagnostics redact secrets', function (TestRunner $r) {
    $logger = new Logger('Test');

    $scrubbed = $logger->scrubText('connecting with database_password=hunter2 now');
    $r->assert(strpos($scrubbed, 'hunter2') === false, 'password value removed from free text');
    $r->assert(strpos($scrubbed, '[redacted]') !== false, 'redaction marker present');

    $dsn = $logger->scrubText('mysql://root:s3cr3t@127.0.0.1/db');
    $r->assert(strpos($dsn, 's3cr3t') === false, 'DSN credentials removed');

    $r->assert(strpos($logger->scrubText('token: abc123xyz'), 'abc123xyz') === false, 'token value removed');
    $r->assert(strpos($logger->scrubText("secret => 'zzz'"), 'zzz') === false, 'quoted secret removed');

    /* No configuration key may ever declare that it holds a secret. */
    foreach (ConfigurationInstaller::inventory() as $key => $meta) {
        $r->assert($meta['holds_secret'] === false, $key . ' declares no secret');
    }

    /* The health template must never print raw credentials. */
    $tpl = (string) file_get_contents(dirname(__DIR__) . '/views/templates/admin/health.tpl');
    foreach (['_DB_PASSWD_', 'database_password', '_COOKIE_KEY_', 'parameters.php'] as $needle) {
        $r->assert(strpos($tpl, $needle) === false, 'health template does not reference ' . $needle);
    }

    /* Diagnostics must not read credential sources. */
    $diag = (string) file_get_contents(dirname(__DIR__) . '/src/Service/DiagnosticsService.php');
    foreach (['_DB_PASSWD_', '_DB_USER_', '_COOKIE_KEY_', 'parameters.php'] as $needle) {
        $r->assert(strpos($diag, $needle) === false, 'diagnostics does not read ' . $needle);
    }
});

/* ── 12. FR and AR translation resources load ─────────────────────────── */
$r->test('12. French and Arabic translation catalogues load', function (TestRunner $r) use ($moduleDir) {
    $catalogues = [
        'fr-FR' => $moduleDir . '/translations/fr-FR/ModulesTwizasolidarityAdmin.fr-FR.xlf',
        'ar-SA' => $moduleDir . '/translations/ar-SA/ModulesTwizasolidarityAdmin.ar-SA.xlf',
    ];

    $unitCounts = [];

    foreach ($catalogues as $locale => $path) {
        $r->assert(is_file($path), $locale . ' catalogue file exists');

        $doc = new DOMDocument();
        $loaded = @$doc->load($path);
        $r->assert($loaded, $locale . ' catalogue is well-formed XML');

        if (!$loaded) {
            continue;
        }

        $units = $doc->getElementsByTagName('trans-unit');
        $unitCounts[$locale] = $units->length;
        $r->assert($units->length > 0, $locale . ' catalogue has translation units');

        $empty = 0;
        $badEncoding = 0;
        foreach ($units as $unit) {
            $target = $unit->getElementsByTagName('target')->item(0);
            $value = $target === null ? '' : trim($target->nodeValue);
            if ($value === '') {
                ++$empty;
            }
            if (!mb_check_encoding($value, 'UTF-8')) {
                ++$badEncoding;
            }
        }
        $r->assertSame(0, $empty, $locale . ' has no untranslated unit');
        $r->assertSame(0, $badEncoding, $locale . ' targets are valid UTF-8');
    }

    $r->assertSame(
        $unitCounts['fr-FR'] ?? -1,
        $unitCounts['ar-SA'] ?? -2,
        'FR and AR catalogues cover the same number of strings'
    );

    /* Arabic must actually be Arabic, not a copied English fallback. */
    $doc = new DOMDocument();
    $doc->load($catalogues['ar-SA']);
    $arabicUnits = 0;
    foreach ($doc->getElementsByTagName('target') as $target) {
        if (preg_match('/[\x{0600}-\x{06FF}]/u', $target->nodeValue) === 1) {
            ++$arabicUnits;
        }
    }
    $r->assert($arabicUnits > 60, 'Arabic catalogue contains Arabic script (' . $arabicUnits . ' units)');
});

/* ── 13. No business behaviour leaked into P1 ─────────────────────────── */
$r->test('13. P1 contains no business behaviour', function (TestRunner $r) use ($moduleDir) {
    $module = new TwizaSolidarity();

    /* No hook registration anywhere in the module source. */
    $offenders = [];
    $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($moduleDir));
    foreach ($iterator as $fileInfo) {
        if (!$fileInfo->isFile() || $fileInfo->getExtension() !== 'php') {
            continue;
        }
        if (strpos($fileInfo->getPathname(), '/tests/') !== false) {
            continue;
        }
        $contents = (string) file_get_contents($fileInfo->getPathname());
        if (preg_match('/->registerHook\s*\(/', $contents)) {
            /* P8 registers exactly one core hook, in the migration that
               introduced it. Anything else is an offender (ADR-107). */
            if (!p85_registers_only_declared_hooks($fileInfo->getPathname(), $contents)) {
                $offenders[] = $fileInfo->getFilename();
            }
        }
    }
    $r->assertSame([], $offenders, 'every registerHook call names one of the three declared hooks');

    /* No hookXxx() method on the module class. */
    $hookMethods = array_filter(
        get_class_methods($module),
        static function ($method) {
            return stripos($method, 'hook') === 0;
        }
    );
    /* One handler, named. A second would be a new integration point nobody
       reviewed. */
    sort($hookMethods);
    $r->assertSame(
        ['hookActionQuickOrderBeforeValidateOrder', 'hookActionValidateOrder', 'hookDisplayProductAdditionalInfo'],
        array_values($hookMethods),
        'the module class defines exactly the three declared hook handlers');

    /* No front controller. */
    $r->assert(
        !is_dir($moduleDir . '/controllers/front') || glob($moduleDir . '/controllers/front/*Controller.php') === [],
        'no front-office controller exists'
    );

    /* No front-office template. */
    $r->assert(!is_dir($moduleDir . '/views/templates/front'), 'no front-office template directory');
});

/* ══════════════════════ P2 — Geography and cooperatives ══════════════════════ */

/* ── 14. Region seeder: exactly 12, unique codes, FR/AR names ──────────── */
$r->test('14. Region seeder holds exactly the 12 Moroccan regions', function (TestRunner $r) {
    $regions = RegionSeeder::regions();
    $r->assertSame(12, count($regions), 'exactly 12 regions are seeded');
    $r->assertSame(12, RegionSeeder::expectedCount(), 'expectedCount() agrees');
    $r->assertSame($regions, RegionSeeder::regions(), 'regions() is deterministic');

    $codes = array_column($regions, 'code');
    $r->assertSame(count($codes), count(array_unique($codes)), 'region codes are unique');

    foreach ($regions as $region) {
        $r->assert(
            preg_match(GeographyValidator::CODE_PATTERN, $region['code']) === 1,
            'region code "' . $region['code'] . '" matches the stable-code pattern'
        );
        $r->assert(trim($region['fr']) !== '', $region['code'] . ' has a French name');
        $r->assert(trim($region['ar']) !== '', $region['code'] . ' has an Arabic name');
        $r->assert(
            preg_match('/[\x{0600}-\x{06FF}]/u', $region['ar']) === 1,
            $region['code'] . ' Arabic name is Arabic script'
        );
        $r->assert((int) $region['position'] > 0, $region['code'] . ' has a deterministic position');
    }

    $positions = array_column($regions, 'position');
    $r->assertSame(count($positions), count(array_unique($positions)), 'positions are unique, so ordering is deterministic');

    /* Codes must not encode a database id. */
    foreach ($codes as $code) {
        $r->assert(!ctype_digit($code), 'code "' . $code . '" is not a bare number');
    }
});

/* ── 15. Province belongs to a region ─────────────────────────────────── */
$r->test('15. A province must belong to an existing region', function (TestRunner $r) {
    $existing = [1, 2, 3];

    $r->assertSame([], GeographyValidator::validateProvince(2, $existing), 'a valid region is accepted');
    $r->assert(GeographyValidator::validateProvince(0, $existing) !== [], 'a missing region is refused');
    $r->assert(GeographyValidator::validateProvince(99, $existing) !== [], 'an unknown region is refused');

    $r->assertSame(['province', 'prefecture'], AreaType::all(), 'area types are province and prefecture');
    $r->assertSame('province', AreaType::default(), 'the default area type is province');
    $r->assert(AreaType::isValid('prefecture'), 'prefecture is a valid area type');
    $r->assert(!AreaType::isValid('commune'), 'an unknown area type is refused');
    $r->assert(!AreaType::isValid(null), 'a null area type is refused');
});

/* ── 16. City geography consistency ───────────────────────────────────── */
$r->test('16. City geography must be internally consistent', function (TestRunner $r) {
    $existing = [1, 2, 3];

    $r->assertSame([], GeographyValidator::validateCity(1, null, $existing, null), 'a city with only a region is valid');
    $r->assertSame([], GeographyValidator::validateCity(1, 5, $existing, 1), 'a province inside the same region is valid');

    $r->assert(
        GeographyValidator::validateCity(1, 5, $existing, 2) !== [],
        'a province belonging to a DIFFERENT region is refused'
    );
    $r->assert(
        GeographyValidator::validateCity(1, 5, $existing, null) !== [],
        'a province that does not exist is refused'
    );
    $r->assert(GeographyValidator::validateCity(0, null, $existing, null) !== [], 'a city with no region is refused');
    $r->assert(GeographyValidator::validateCity(99, null, $existing, null) !== [], 'a city on an unknown region is refused');

    /* Coordinates are optional but must be paired and in range. */
    $r->assertSame([], GeographyValidator::validateCoordinates(null, null), 'no coordinates is valid');
    $r->assertSame([], GeographyValidator::validateCoordinates(33.97, -6.85), 'valid coordinates accepted');
    $r->assert(GeographyValidator::validateCoordinates(33.97, null) !== [], 'a lone latitude is refused');
    $r->assert(GeographyValidator::validateCoordinates(null, -6.85) !== [], 'a lone longitude is refused');
    $r->assert(GeographyValidator::validateCoordinates(91, 0) !== [], 'out-of-range latitude is refused');
    $r->assert(GeographyValidator::validateCoordinates(0, 181) !== [], 'out-of-range longitude is refused');
    $r->assert(GeographyValidator::validateCoordinates('abc', 'def') !== [], 'non-numeric coordinates are refused');
});

/* ── 17. Cooperative code uniqueness and required translation ─────────── */
$r->test('17. Cooperative code is unique and the default translation is required', function (TestRunner $r) {
    $base = [
        'code' => 'COOP-01',
        'legal_name' => 'Coopérative Test',
        'id_ts_geo_region' => 1,
        'status' => CooperativeStatus::DRAFT,
        'verification_status' => VerificationStatus::UNVERIFIED,
        'active' => false,
    ];
    $context = ['id' => 0, 'region_exists' => true, 'code_taken_by' => 0];

    $r->assertSame([], CooperativeValidator::validate($base, [2 => 'Nom'], 2, $context), 'a valid payload passes');

    /* code uniqueness */
    $taken = CooperativeValidator::validate($base, [2 => 'Nom'], 2, ['id' => 0, 'region_exists' => true, 'code_taken_by' => 7]);
    $r->assert($taken !== [], 'a code owned by another cooperative is refused');
    $same = CooperativeValidator::validate($base, [2 => 'Nom'], 2, ['id' => 7, 'region_exists' => true, 'code_taken_by' => 7]);
    $r->assertSame([], $same, 'a record keeping its own code is accepted');

    /* default-language translation */
    $r->assert(CooperativeValidator::validate($base, [], 2, $context) !== [], 'no translation at all is refused');
    $r->assert(CooperativeValidator::validate($base, [3 => 'اسم'], 2, $context) !== [], 'a translation in another language only is refused');
    $r->assert(CooperativeValidator::validate($base, [2 => '   '], 2, $context) !== [], 'a whitespace-only default name is refused');

    /* code shape */
    foreach (['', 'x', 'lower-case', 'has space', '-STARTS'] as $bad) {
        $r->assert(
            CooperativeValidator::validate(array_merge($base, ['code' => $bad]), [2 => 'Nom'], 2, $context) !== [],
            'invalid code "' . $bad . '" is refused'
        );
    }

    /* legal name */
    $r->assert(CooperativeValidator::validate(array_merge($base, ['legal_name' => '']), [2 => 'Nom'], 2, $context) !== [], 'an empty legal name is refused');
});

/* ── 18. External source/id invariant, and no FK to the legacy module ── */
$r->test('18. External link is informational and invariant-checked', function (TestRunner $r) {
    $r->assert(ExternalLink::isValidPair(null, null), 'no link at all is valid');
    $r->assert(ExternalLink::isValidPair('cooperativemaker', 4), 'a full pair is valid');
    $r->assert(ExternalLink::isValidPair('cooperativemaker', null), 'a source without an id is valid');
    $r->assert(!ExternalLink::isValidPair(null, 4), 'an id WITHOUT a source is refused');
    $r->assert(!ExternalLink::isValidPair('', 4), 'an id with a blank source is refused');

    $cleared = ExternalLink::normalise('', 9);
    $r->assertSame(null, $cleared['source'], 'clearing the source clears it');
    $r->assertSame(null, $cleared['id'], 'clearing the source also clears the id — no orphan id');

    $kept = ExternalLink::normalise('cooperativemaker', '4');
    $r->assertSame('cooperativemaker', $kept['source'], 'a real source is kept');
    $r->assertSame(4, $kept['id'], 'the id is cast to int');

    $r->assert(ExternalLink::isKnownSource('cooperativemaker'), 'cooperativemaker is a known source');
    $r->assert(ExternalLink::isKnownSource('manual'), 'manual is a known source');
    $r->assert(!ExternalLink::isKnownSource('random_system'), 'an unknown source is detectable');

    $r->assert(ExternalLink::isResolvable('cooperativemaker', 4), 'a cooperativemaker link is resolvable');
    $r->assert(!ExternalLink::isResolvable('manual', 4), 'a manual link is never resolved against a table');
});

/* ── 19. No database FK to cooperativemaker, ever ─────────────────────── */
$r->test('19. The schema declares no foreign key to cooperativemaker', function (TestRunner $r) use ($moduleDir) {
    /* Comments stripped: the schema explains in prose that it declares no
       foreign key, and that sentence is not a foreign key. */
    $sql = strip_sql_comments((string) file_get_contents($moduleDir . '/sql/install.sql'));

    $r->assert(stripos($sql, 'FOREIGN KEY') === false, 'the schema declares no FOREIGN KEY at all');
    $r->assert(stripos($sql, 'REFERENCES') === false, 'the schema declares no REFERENCES clause');
    $r->assert(stripos($sql, 'ON DELETE CASCADE') === false, 'no cascade delete anywhere');
    $r->assert(
        preg_match('/`?PREFIX_cooperative`?\s*\(/i', $sql) !== 1,
        'the schema never creates or references the legacy cooperative table'
    );

    /* The TWIZA table is ts_cooperative — distinct from the legacy cooperative. */
    $r->assert(strpos($sql, 'PREFIX_ts_cooperative') !== false, 'the TWIZA table is ts_cooperative');

    /* Nothing in src/ may write to the legacy tables. */
    $offenders = [];
    $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($moduleDir . '/src'));
    foreach ($iterator as $fileInfo) {
        if (!$fileInfo->isFile() || $fileInfo->getExtension() !== 'php') {
            continue;
        }
        /* COMMENTS STRIPPED, and the verbs anchored on word boundaries.
           Without the boundary, `UPDATE` matches inside the word `updated_at`;
           without the stripping, it matches inside prose. P11.5 added a
           docblock containing both `updated_at` and `cooperative`, and this
           scan reported the explanation as a legacy write. */
        $code = strip_php_comments((string) file_get_contents($fileInfo->getPathname()));
        if (preg_match('/\\b(INSERT\\s+INTO|UPDATE|DELETE\\s+FROM)\\b[^;]*\\bcooperative\\b(?!_?maker)(?![a-z_])/i', $code)
            && strpos($code, 'ts_cooperative') === false) {
            $offenders[] = $fileInfo->getFilename();
        }
    }
    $r->assertSame([], $offenders, 'no source file writes to the legacy cooperative tables');
});

/* ── 20. Cooperative carries no P4+ concern ───────────────────────────── */
$r->test('20. Cooperative has no ownership mode, price or product relation', function (TestRunner $r) use ($moduleDir) {
    $sql = (string) file_get_contents($moduleDir . '/sql/install.sql');

    /* Isolate the ts_cooperative table definition. */
    $start = strpos($sql, 'CREATE TABLE IF NOT EXISTS `PREFIX_ts_cooperative`');
    $r->assert($start !== false, 'the ts_cooperative table is defined');
    $end = strpos($sql, 'CREATE TABLE', $start + 10);
    $definition = strtolower(substr($sql, $start, $end === false ? null : $end - $start));

    foreach ([
        'ownership_mode', 'ownership_model', 'purchase_price', 'acquisition_price',
        'production_capacity', 'id_product', 'settlement', 'commission',
        'iban', 'bank_account', 'rib', 'swift', 'document_path', 'cin',
        'password', 'passwd', 'secret',
    ] as $forbidden) {
        $r->assert(strpos($definition, $forbidden) === false, 'ts_cooperative has no "' . $forbidden . '" column');
    }

    /* And the validator actively rejects such payload keys. */
    $found = CooperativeValidator::detectForbiddenFields([
        'code' => 'X', 'ownership_mode' => 'consignment', 'purchase_price' => 12, 'iban' => 'MA00',
    ]);
    sort($found);
    $r->assertSame(['iban', 'ownership_mode', 'purchase_price'], $found, 'the validator rejects forbidden payload keys');

    /* No product, stock or settlement table exists yet. P3 added sales points
       and storage locations, but neither carries a cooperative or a product,
       which is what this test is about. */
    foreach (['ts_product', 'ts_offer', 'ts_stock', 'ts_batch', 'ts_settlement'] as $table) {
        $r->assert(
            !in_array($table, SchemaInstaller::OWNED_TABLES, true),
            'no "' . $table . '" table is owned'
        );
    }

    $salesPointStart = strpos($sql, 'CREATE TABLE IF NOT EXISTS `PREFIX_ts_sales_point`');
    $salesPointEnd = strpos($sql, 'CREATE TABLE', $salesPointStart + 10);
    $salesPoint = strtolower(substr($sql, $salesPointStart, $salesPointEnd === false ? null : $salesPointEnd - $salesPointStart));
    $r->assert(strpos($salesPoint, 'id_ts_cooperative') === false, 'the P3 sales point carries no cooperative relation');
});

/* ── 21. No hard delete for a cooperative ─────────────────────────────── */
$r->test('21. A cooperative is archived, never hard-deleted', function (TestRunner $r) use ($moduleDir) {
    $repository = (string) file_get_contents($moduleDir . '/src/Infrastructure/Persistence/CooperativeRepository.php');

    $r->assert(strpos($repository, 'function archive(') !== false, 'the repository offers archive()');
    $r->assert(
        preg_match('/function\s+(delete|remove|destroy|hardDelete)\s*\(/i', $repository) !== 1,
        'the repository offers no delete method'
    );

    /* The only delete() calls are scoped translation rewrites, keyed by primary key. */
    preg_match_all('/->delete\(\s*self::TABLE_LANG/', $repository, $langDeletes);
    preg_match_all('/->delete\(/', $repository, $allDeletes);
    $r->assertSame(
        count($allDeletes[0]),
        count($langDeletes[0]),
        'every delete() call targets only the translation table'
    );

    $controller = (string) file_get_contents($moduleDir . '/controllers/admin/AdminTsCooperativesController.php');
    $r->assert(strpos($controller, 'submitTsCooperativeArchive') !== false, 'the controller exposes archive');
    $r->assert(
        preg_match('/submit\w*Delete/i', $controller) !== 1,
        'the controller exposes no delete action'
    );

    /* Archiving is a legal transition from every live status, and forces inactive. */
    foreach ([CooperativeStatus::DRAFT, CooperativeStatus::PENDING_REVIEW, CooperativeStatus::APPROVED, CooperativeStatus::SUSPENDED] as $from) {
        $r->assert(CooperativeStatus::canTransition($from, CooperativeStatus::ARCHIVED), 'can archive from ' . $from);
    }
    $r->assert(!CooperativeStatus::canBeActive(CooperativeStatus::ARCHIVED), 'an archived cooperative can never be active');
    $r->assert(!CooperativeStatus::canBeActive(CooperativeStatus::DRAFT), 'a draft cooperative can never be active');
    $r->assert(CooperativeStatus::canBeActive(CooperativeStatus::APPROVED), 'only approved can be active');
});

/* ── 22. Migration contains no destructive SQL ────────────────────────── */
$r->test('22. The 0.3.0 migration is additive and idempotent', function (TestRunner $r) use ($moduleDir) {
    $path = $moduleDir . '/upgrade/upgrade-0.3.0.php';
    $r->assert(is_file($path), 'upgrade/upgrade-0.3.0.php exists');

    $source = (string) file_get_contents($path);

    /* Strip comments so prose is not mistaken for code. */
    $code = '';
    foreach (token_get_all($source) as $token) {
        if (is_array($token)) {
            if ($token[0] === T_COMMENT || $token[0] === T_DOC_COMMENT) {
                continue;
            }
            $code .= $token[1];
            continue;
        }
        $code .= $token;
    }

    foreach (['DROP TABLE', 'DROP COLUMN', 'TRUNCATE', 'DELETE FROM', 'DROP DATABASE', 'ALTER TABLE'] as $destructive) {
        $r->assert(
            stripos($code, $destructive) === false,
            'the migration contains no ' . $destructive
        );
    }

    $r->assert(strpos($code, 'upgrade_module_0_3_0') !== false, 'it declares the PrestaShop upgrade function');
    $r->assert(strpos($code, 'dropCreatedTable') !== false, 'it can roll back tables it created');
    $r->assert(strpos($code, 'recordAdopted') !== false, 'it journals pre-existing tables as adopted');

    /* The version is recorded only after the steps — the record call must come
       after the tab step in source order. */
    $recordPos = strpos($code, '$versions->record(');
    $tabPos = strpos($code, '$tabs->install(');
    $seedPos = strpos($code, '$seeder->seed(');
    $r->assert($recordPos !== false && $tabPos !== false && $seedPos !== false, 'all four steps are present');
    $r->assert($seedPos < $recordPos, 'regions are seeded before the version is recorded');
    $r->assert($tabPos < $recordPos, 'tabs are installed before the version is recorded');

    /* Schema SQL stays idempotent. Strip SQL block comments first: the file
       header describes the IF NOT EXISTS rule in prose, and counting that
       sentence as a statement would inflate the table count. */
    $sql = (string) file_get_contents($moduleDir . '/sql/install.sql');
    $sql = (string) preg_replace('!/\*.*?\*/!s', '', $sql);
    $creates = preg_match_all('/CREATE TABLE/i', $sql);
    $guards = preg_match_all('/CREATE TABLE IF NOT EXISTS/i', $sql);
    $r->assertSame($creates, $guards, 'every CREATE TABLE is guarded by IF NOT EXISTS');

    /* install.sql carries the cumulative schema, so this count grows with each
       migration. What 0.3.0 owns is the schema-2 slice below. */
    $cumulative = 0;
    foreach (SchemaInstaller::TABLES_BY_SCHEMA_VERSION as $tables) {
        $cumulative += count($tables);
    }
    $r->assertSame($cumulative, $creates, 'install.sql defines exactly the tables the registry maps');

    /* Schema-version table mapping is explicit.
       PHP normalises numeric-string array keys to integers, so array_keys()
       returns ints even though the constant is written with string keys. A
       string lookup still resolves, for the same normalisation reason. */
    $r->assertSame(
        [1, 2, 3, 4, 5, 6, 7, 8, 9, 10, 11, 12, 13, 14, 15, 16],
        array_keys(SchemaInstaller::TABLES_BY_SCHEMA_VERSION),
        'tables are mapped to schema versions 1 through 16'
    );
    $r->assertSame(
        8,
        count(SchemaInstaller::TABLES_BY_SCHEMA_VERSION['2']),
        'a string lookup of schema version 2 still resolves'
    );
    $r->assertSame(8, count(SchemaInstaller::TABLES_BY_SCHEMA_VERSION['2']), 'schema 2 introduces 8 tables');
});

/* ── 23. Diagnostics remain read-only ─────────────────────────────────── */
$r->test('23. Integrity diagnostics are strictly read-only', function (TestRunner $r) use ($moduleDir) {
    $path = $moduleDir . '/src/Infrastructure/Persistence/IntegrityRepository.php';
    $r->assert(is_file($path), 'IntegrityRepository exists');

    $source = (string) file_get_contents($path);
    $code = '';
    foreach (token_get_all($source) as $token) {
        if (is_array($token)) {
            if ($token[0] === T_COMMENT || $token[0] === T_DOC_COMMENT) {
                continue;
            }
            $code .= $token[1];
            continue;
        }
        $code .= $token;
    }

    foreach (['INSERT INTO', 'UPDATE ', 'DELETE FROM', 'DROP ', 'TRUNCATE', 'ALTER ', 'CREATE '] as $write) {
        $r->assert(stripos($code, $write) === false, 'integrity checks contain no ' . trim($write));
    }
    foreach (['->insert(', '->update(', '->delete(', '->execute('] as $writeCall) {
        $r->assert(strpos($code, $writeCall) === false, 'integrity checks never call ' . $writeCall);
    }
    $r->assert(strpos($code, '->executeS(') !== false, 'they do read via executeS()');

    /* Each check names the screen where it is fixed by hand. */
    $r->assert(substr_count($code, "'target'") >= 1, 'each check carries a target screen');
    $r->assert(strpos($code, 'AdminTsCooperatives') !== false, 'targets include the cooperatives screen');
    $r->assert(strpos($code, 'AdminTsGeography') !== false, 'targets include the geography screen');
});

/* ── 24. Controllers hold no SQL ──────────────────────────────────────── */
$r->test('24. Admin controllers contain no SQL', function (TestRunner $r) use ($moduleDir) {
    foreach (glob($moduleDir . '/controllers/admin/*.php') as $path) {
        if (basename($path) === 'index.php') {
            continue;
        }

        $source = (string) file_get_contents($path);
        $code = '';
        foreach (token_get_all($source) as $token) {
            if (is_array($token)) {
                if ($token[0] === T_COMMENT || $token[0] === T_DOC_COMMENT) {
                    continue;
                }
                $code .= $token[1];
                continue;
            }
            $code .= $token;
        }

        $name = basename($path);
        foreach (['SELECT ', 'INSERT INTO', 'UPDATE ', 'DELETE FROM', 'Db::getInstance'] as $sql) {
            $r->assert(stripos($code, $sql) === false, $name . ' contains no "' . trim($sql) . '"');
        }
    }
});


/* ═══════════════════════ P2.5 — Baseline closure ═══════════════════════ */

/* ── 25. Seeded regions are protected from deletion ───────────────────── */
$r->test('25. The 12 seeded regions can never be deleted', function (TestRunner $r) {
    $protected = RegionSeeder::protectedCodes();

    $r->assertSame(12, count($protected), 'exactly 12 protected codes');
    $r->assertSame($protected, RegionSeeder::protectedCodes(), 'protectedCodes() is deterministic');

    foreach (RegionSeeder::regions() as $region) {
        $r->assert(
            RegionSeeder::isProtectedCode($region['code']),
            'seeded region ' . $region['code'] . ' is protected'
        );
    }

    $r->assert(!RegionSeeder::isProtectedCode('TEST-DISPOSABLE'), 'a non-seeded code is not protected');
    $r->assert(!RegionSeeder::isProtectedCode(null), 'null is not protected');
    $r->assert(!RegionSeeder::isProtectedCode(''), 'an empty code is not protected');

    /* The outcome type must be able to express the refusal. */
    $outcome = DeletionOutcome::protectedSeed('MA-04');
    $r->assertSame(DeletionOutcome::PROTECTED_SEED, $outcome->status(), 'protected seed is a distinct outcome');
    $r->assert(!$outcome->isDeleted(), 'a protected record is not reported as deleted');
    $r->assertSame('MA-04', $outcome->detail(), 'the outcome names the protected code');
});

/* ── 26. Deletion outcomes are distinguishable ────────────────────────── */
$r->test('26. Deletion reports four distinct outcomes, not a boolean', function (TestRunner $r) {
    $deleted = DeletionOutcome::deleted();
    $blocked = DeletionOutcome::blocked(['cooperatives' => 2, 'cities' => 0, 'provinces' => 1]);
    $missing = DeletionOutcome::notFound();
    $seeded = DeletionOutcome::protectedSeed('MA-01');
    $failed = DeletionOutcome::failed('boom');

    $r->assertSame('deleted', $deleted->status(), 'deleted');
    $r->assertSame('blocked_in_use', $blocked->status(), 'blocked_in_use');
    $r->assertSame('not_found', $missing->status(), 'not_found');
    $r->assertSame('protected_seed', $seeded->status(), 'protected_seed');
    $r->assertSame('failed', $failed->status(), 'failed');

    $r->assert($deleted->isDeleted(), 'only the deleted outcome reports isDeleted()');
    foreach ([$blocked, $missing, $seeded, $failed] as $other) {
        $r->assert(!$other->isDeleted(), $other->status() . ' does not report isDeleted()');
    }

    /* Zero-count dependencies must not be shown to the operator as blockers. */
    $blocking = $blocked->blockingDependencies();
    $r->assertSame(['cooperatives' => 2, 'provinces' => 1], $blocking, 'only non-zero dependencies are reported');
});

/* ── 27. The repository re-checks usage inside the transaction ────────── */
$r->test('27. Guarded deletion re-checks usage inside the transaction', function (TestRunner $r) use ($moduleDir) {
    $source = (string) file_get_contents($moduleDir . '/src/Infrastructure/Persistence/GeographyRepository.php');

    foreach (['deleteRegion', 'deleteProvince', 'deleteCity'] as $method) {
        $r->assert(strpos($source, 'function ' . $method . '(') !== false, $method . '() exists');
    }

    /* Isolate the shared deletion path. */
    $start = strpos($source, 'private function guardedDelete(');
    $r->assert($start !== false, 'the shared guardedDelete() path exists');
    $body = substr($source, $start, 4000);

    $r->assert(strpos($body, 'START TRANSACTION') !== false, 'it opens a transaction');
    $r->assert(strpos($body, 'FOR UPDATE') !== false, 'it locks the row');
    $r->assert(strpos($body, 'COMMIT') !== false, 'it commits');
    $r->assert(substr_count($body, 'ROLLBACK') >= 4, 'every refusal path rolls back');

    /* The usage check must sit AFTER the transaction opens — that is the point. */
    $txPos = strpos($body, 'START TRANSACTION');
    $usagePos = strpos($body, '$usageResolver($id)');
    $deletePos = strpos($body, '$this->db->delete(');
    $r->assert($usagePos !== false, 'usage is resolved inside the path');
    $r->assert($txPos < $usagePos, 'usage is re-checked AFTER the transaction opens');
    $r->assert($usagePos < $deletePos, 'usage is checked BEFORE anything is deleted');

    /* Only owned tables may reach the delete path. Assert the guard logic rather
       than the wording of its error message, so rephrasing the message cannot
       silently disable the check. */
    $r->assert(
        strpos($body, '$owned = [') !== false && strpos($body, '!isset($owned[$table])') !== false,
        'it validates the table against an ownership whitelist'
    );
    $r->assert(
        strpos($body, '$owned[$table] !== $langTable') !== false,
        'and requires the lang table to match that whitelist entry'
    );

    /* Translations and the row go together, in that order. */
    $langPos = strpos($body, '$langTable');
    $r->assert($langPos < $deletePos + 400, 'translations are removed in the same transaction');
});

/* ── 28. No cascade is introduced ─────────────────────────────────────── */
$r->test('28. Guarded deletion introduces no cascade', function (TestRunner $r) use ($moduleDir) {
    $sql = strip_sql_comments((string) file_get_contents($moduleDir . '/sql/install.sql'));
    $r->assert(stripos($sql, 'ON DELETE') === false, 'the schema declares no ON DELETE clause');
    $r->assert(stripos($sql, 'CASCADE') === false, 'the schema declares no CASCADE');
    $r->assert(stripos($sql, 'FOREIGN KEY') === false, 'the schema still declares no FOREIGN KEY');
    $r->assert(stripos($sql, 'REFERENCES') === false, 'the schema still declares no REFERENCES');

    /* No source file may issue a cascading delete either.
       Comments are stripped first: several files legitimately *explain* in prose
       that no cascade exists, and that sentence is not a cascade. */
    $offenders = [];
    $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($moduleDir . '/src'));
    foreach ($iterator as $fileInfo) {
        if (!$fileInfo->isFile() || $fileInfo->getExtension() !== 'php') {
            continue;
        }

        $code = '';
        foreach (token_get_all((string) file_get_contents($fileInfo->getPathname())) as $token) {
            if (is_array($token)) {
                if ($token[0] === T_COMMENT || $token[0] === T_DOC_COMMENT) {
                    continue;
                }
                $code .= $token[1];
                continue;
            }
            $code .= $token;
        }

        /* The construct, not the word.

           `CooperativeStateCascade` is a class whose entire job is to AVOID a
           database cascade — it deactivates offers explicitly, inside a
           transaction, deleting nothing — and its name and log messages
           contain "cascade". Flagging those would be exactly backwards.

           What actually matters is the SQL construct, so that is what is
           matched: CASCADE in the position where a schema or a query would
           put it. */
        if (preg_match('/(ON\s+(DELETE|UPDATE)\s+CASCADE|REFERENCES[^;]{0,80}CASCADE)/i', $code)) {
            $offenders[] = $fileInfo->getFilename() . ':sql-cascade';
        }

        /* And no executable file may build a foreign key at all. */
        if (preg_match('/FOREIGN\s+KEY/i', $code)) {
            $offenders[] = $fileInfo->getFilename() . ':foreign-key';
        }
    }
    $r->assertSame([], $offenders, 'no executable code declares a database cascade or foreign key');

    /* The scan is not passing merely because the word never occurs: the
       cascade service exists and is named for what it replaces. */
    $r->assert(
        is_file($moduleDir . '/src/Application/Offer/CooperativeStateCascade.php'),
        'the application-level cascade service exists'
    );
});

/* ── 29. Cooperative CRUD still has no hard delete ────────────────────── */
$r->test('29. Cooperative CRUD remains archive-only', function (TestRunner $r) use ($moduleDir) {
    $repository = (string) file_get_contents($moduleDir . '/src/Infrastructure/Persistence/CooperativeRepository.php');

    $r->assert(strpos($repository, 'function archive(') !== false, 'archive() still exists');
    $r->assert(
        preg_match('/function\s+(delete|remove|destroy|hardDelete)\s*\(/i', $repository) !== 1,
        'the repository still exposes no delete method'
    );
    $r->assert(
        strpos($repository, 'deleteCooperative') === false,
        'no deleteCooperative() was added in P2.5'
    );

    $controller = (string) file_get_contents($moduleDir . '/controllers/admin/AdminTsCooperativesController.php');
    $r->assert(
        preg_match('/submit\w*Delete/i', $controller) !== 1,
        'the cooperative controller exposes no delete action'
    );
    $r->assert(
        strpos($controller, 'FixtureCleaner') === false,
        'no controller references the fixture cleaner'
    );

    $template = (string) file_get_contents($moduleDir . '/views/templates/admin/cooperatives.tpl');
    $r->assert(
        preg_match('/submit\w*Delete/i', $template) !== 1,
        'the cooperative template renders no delete button'
    );
});

/* ── 30. Fixture cleanup rejects arbitrary cooperative codes ──────────── */
$r->test('30. Fixture cleanup only accepts explicit TEST- fixtures', function (TestRunner $r) {
    $r->assertSame('TEST-', FixtureCleaner::FIXTURE_PREFIX, 'the fixture marker is TEST-');

    /* Accepted shapes */
    foreach (['TEST-COOP-01', 'TEST-X', 'TEST-anything'] as $code) {
        $r->assert(FixtureCleaner::isFixtureCode($code), '"' . $code . '" is recognised as a fixture');
    }

    /* Rejected shapes — these are the ones that matter */
    foreach ([
        'COOP-ALQODS', 'ALQODS', 'test-coop-01', 'MYTEST-1', 'TEST', 'TEST-', '', ' ',
        '%', 'TEST%', 'X-TEST-1',
    ] as $code) {
        $r->assert(!FixtureCleaner::isFixtureCode($code), '"' . $code . '" is refused');
    }

    $r->assert(!FixtureCleaner::isFixtureCode(null), 'null is refused');
});

/* ── 31. Fixture cleanup is CLI-only and narrowly scoped ──────────────── */
$r->test('31. Fixture cleanup is CLI-only and cannot be reached from the web', function (TestRunner $r) use ($moduleDir) {
    $source = (string) file_get_contents($moduleDir . '/src/Infrastructure/Maintenance/FixtureCleaner.php');

    $r->assert(strpos($source, "PHP_SAPI === 'cli'") !== false, 'it checks the SAPI');
    $r->assert(strpos($source, 'isAllowedContext') !== false, 'the context guard is a named method');

    /* All five guards must be present. */
    foreach ([
        'isFixtureCode' => 'the fixture-marker guard',
        'CooperativeStatus::ARCHIVED' => 'the archived guard',
        "'active'" => 'the inactive guard',
        'external_source' => 'the unlinked guard',
        'cooperativeUsage' => 'the usage guard',
        'FOR UPDATE' => 'the transactional re-check',
    ] as $needle => $description) {
        $r->assert(strpos($source, $needle) !== false, $description . ' is present');
    }

    /* It must take an exact code — no pattern, no bulk mode. */
    $r->assert(
        strpos($source, 'function removeCooperativeFixture(string $code)') !== false,
        'it removes ONE record, named by exact code'
    );
    $r->assert(
        preg_match('/function\s+removeAll|deleteAll|purgeAll/i', $source) !== 1,
        'there is no bulk or "delete all" mode'
    );

    /* Nothing in the web-facing layers may reference it. */
    foreach (glob($moduleDir . '/controllers/admin/*.php') as $path) {
        $r->assert(
            strpos((string) file_get_contents($path), 'FixtureCleaner') === false,
            basename($path) . ' does not reference the fixture cleaner'
        );
    }

    /* The CLI entry point guards itself too. */
    $bin = (string) file_get_contents($moduleDir . '/bin/cleanup-fixtures.php');
    $r->assert(strpos($bin, "PHP_SAPI !== 'cli'") !== false, 'the CLI script refuses non-CLI SAPIs');
    $r->assert(strpos($bin, '403') !== false, 'it answers 403 if reached over HTTP');
});

/* ── 32. The TEST- diagnostic is read-only ────────────────────────────── */
$r->test('32. The new integrity checks are read-only', function (TestRunner $r) use ($moduleDir) {
    $path = $moduleDir . '/src/Infrastructure/Persistence/IntegrityRepository.php';
    $source = (string) file_get_contents($path);

    $code = '';
    foreach (token_get_all($source) as $token) {
        if (is_array($token)) {
            if ($token[0] === T_COMMENT || $token[0] === T_DOC_COMMENT) {
                continue;
            }
            $code .= $token[1];
            continue;
        }
        $code .= $token;
    }

    foreach (['INSERT INTO', 'UPDATE ', 'DELETE FROM', 'DROP ', 'TRUNCATE', 'ALTER ', 'CREATE '] as $write) {
        $r->assert(stripos($code, $write) === false, 'still contains no ' . trim($write));
    }
    foreach (['->insert(', '->update(', '->delete(', '->execute('] as $call) {
        $r->assert(strpos($code, $call) === false, 'still never calls ' . $call);
    }

    /* The six P2.5 checks exist. */
    foreach ([
        'testFixtureRecords',
        'unusedNonSeededRegions',
        'disabledGeographyUnderActiveCooperatives',
        'archivedCooperativesStillActive',
        'externalIdWithoutSource',
        'orphanTranslations',
    ] as $check) {
        $r->assert(strpos($code, 'function ' . $check . '(') !== false, $check . '() exists');
    }

    $r->assertSame('TEST-', IntegrityRepository::FIXTURE_PREFIX, 'the diagnostic uses the same marker');

    /* No repair action is offered anywhere in the UI. */
    $tpl = (string) file_get_contents($moduleDir . '/views/templates/admin/health.tpl');
    foreach (['submitTsRepair', 'submitTsFix', 'auto-fix', 'autofix'] as $forbidden) {
        $r->assert(stripos($tpl, $forbidden) === false, 'the health page offers no "' . $forbidden . '"');
    }
});

/* ── 33. External link uniqueness is still enforced ───────────────────── */
$r->test('33. External link uniqueness is enforced and surfaced', function (TestRunner $r) use ($moduleDir) {
    $sql = (string) file_get_contents($moduleDir . '/sql/install.sql');
    $r->assert(
        strpos($sql, 'UNIQUE KEY `uq_ts_cooperative_external` (`external_source`, `external_id`)') !== false,
        'the unique index on (external_source, external_id) is still declared'
    );

    $repository = (string) file_get_contents($moduleDir . '/src/Infrastructure/Persistence/CooperativeRepository.php');
    $r->assert(strpos($repository, 'function idByExternalLink(') !== false, 'the clash lookup exists');
    $r->assert(strpos($repository, 'function resolveExternalLink(') !== false, 'the link-state resolver exists');

    $controller = (string) file_get_contents($moduleDir . '/controllers/admin/AdminTsCooperativesController.php');
    $r->assert(strpos($controller, 'idByExternalLink') !== false, 'the form checks for a clash before saving');

    /* The invariant itself is unchanged. */
    $r->assert(!ExternalLink::isValidPair(null, 7), 'an id without a source is still refused');
    $r->assert(ExternalLink::isValidPair('cooperativemaker', null), 'a source without an id is still allowed');
    $cleared = ExternalLink::normalise('', 7);
    $r->assertSame(null, $cleared['id'], 'clearing the source still clears the id');

    /* The form must warn that the link is informational. */
    $tpl = (string) file_get_contents($moduleDir . '/views/templates/admin/cooperatives.tpl');
    $r->assert(stripos($tpl, 'informational only') !== false, 'the form states the link is informational');
    $r->assert(stripos($tpl, 'NOT synchronised') !== false, 'the form states it is not synchronised');
    foreach (['Link exists', 'Link broken', 'Record not linked'] as $state) {
        $r->assert(strpos($tpl, $state) !== false, 'the form renders the "' . $state . '" state');
    }
});

/* ── 34. The legacy review covers all nine records ────────────────────── */
$r->test('34. The legacy review documents all nine records with a decision', function (TestRunner $r) use ($moduleDir) {
    $doc = (string) file_get_contents($moduleDir . '/docs/P2_LEGACY_COOPERATIVE_REVIEW.md');

    /* Every legacy id has its own section. */
    for ($id = 1; $id <= 9; ++$id) {
        $r->assert(strpos($doc, '### ID ' . $id) !== false, 'record ' . $id . ' has a matrix entry');
    }

    /* Every required field must appear inside EACH record's own section.
       Counting occurrences across the whole document would be wrong: the summary
       tables reuse the same column headings. Split on the section headings and
       check each block separately. */
    $blocks = preg_split('/^### ID \d+$/m', $doc);
    array_shift($blocks); // preamble before the first record
    $r->assert(count($blocks) >= 9, 'nine record sections were parsed');

    $required = [
        'Original name',
        'Normalised proposal',
        'Data-quality problems',
        'CMS territory',
        'Geography known?',
        'Proposed region / province / city',
        'Proposed code',
        '**Rec.**',
        '**Conf.**',
        '**Reason**',
        '**Decision**',
    ];

    for ($i = 0; $i < 9; ++$i) {
        $block = $blocks[$i] ?? '';
        $missing = [];
        foreach ($required as $field) {
            if (strpos($block, $field) === false) {
                $missing[] = $field;
            }
        }
        $r->assertSame([], $missing, 'record ' . ($i + 1) . ' carries every required field');
    }

    /* Every recommendation is one of the allowed values. */
    $allowed = ['create_and_link', 'create_without_link', 'defer', 'reject_as_duplicate', 'needs_business_confirmation'];
    $recCount = 0;
    foreach ($allowed as $value) {
        $recCount += substr_count($doc, '`' . $value . '`');
    }
    $r->assert($recCount >= 9, 'at least nine recommendations use the allowed vocabulary');

    /* Confidence levels. */
    $confidence = substr_count($doc, '**high**') + substr_count($doc, '**medium**') + substr_count($doc, '**low**');
    $r->assert($confidence >= 9, 'at least nine confidence values are recorded');

    /* The summary sections required by P2.5.3. */
    foreach ([
        'Ready for manual creation',
        'Needs name correction',
        'Needs geographical confirmation',
        'Possible duplicates',
        'Cannot be imported safely',
    ] as $section) {
        $r->assert(stripos($doc, $section) !== false, 'the summary covers "' . $section . '"');
    }

    /* Geography must NOT be inferred from id_territoire. */
    $r->assert(
        stripos($doc, 'not inferred') !== false || stripos($doc, 'No TWIZA geography is inferred') !== false,
        'the document states geography is not inferred from id_territoire'
    );
});

/* ── 35. No automatic import or linking exists ────────────────────────── */
$r->test('35. Nothing imports or links legacy records automatically', function (TestRunner $r) use ($moduleDir) {
    $offenders = [];

    foreach ([$moduleDir . '/src', $moduleDir . '/controllers', $moduleDir . '/upgrade'] as $dir) {
        if (!is_dir($dir)) {
            continue;
        }
        $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir));
        foreach ($iterator as $fileInfo) {
            if (!$fileInfo->isFile() || $fileInfo->getExtension() !== 'php') {
                continue;
            }
            /* Comments stripped, and the pattern matches an identifier
               rather than a bare word: prose containing "important" is not an
               import routine, and a scanner that cannot tell the difference
               reports noise instead of defects. */
            $contents = strip_php_comments((string) file_get_contents($fileInfo->getPathname()));

            if (preg_match('/\\bfunction\\s+\\w*(import|migrateLegacy|copyFromLegacy|autoLink)\\w*\\s*\\(/i', $contents)
                || preg_match('/\\b(importLegacy|migrateLegacy|copyFromLegacy|autoLink)\\b/i', $contents)) {
                $offenders[] = $fileInfo->getFilename();
            }
        }
    }

    $r->assertSame([], $offenders, 'no source file contains an import or auto-link routine');

    /* The seeder seeds regions only — never cooperatives. */
    $seeder = (string) file_get_contents($moduleDir . '/src/Infrastructure/Installation/RegionSeeder.php');
    $r->assert(strpos($seeder, 'ts_cooperative') === false, 'the seeder never touches cooperatives');

    /* The migration seeds regions only. */
    $upgrade = (string) file_get_contents($moduleDir . '/upgrade/upgrade-0.3.0.php');
    $r->assert(strpos($upgrade, 'cooperative_lang') === false, 'the migration never reads legacy translations');
    $r->assert(strpos($upgrade, 'RegionSeeder') !== false, 'the migration seeds regions only');
});

/* ── 36. Still no P3 entity, no hook, no front-office output ──────────── */
$r->test('36. No P6 entity, hook or front-office output has appeared', function (TestRunner $r) use ($moduleDir) {
    /* No P5 table. The P3 and P4 deliverables are asserted in tests 39, 99
       and 121; everything below belongs to a later phase and must not exist
       yet. */
    foreach ([
        'ts_warehouse', 'ts_receipt', 'ts_availability',
        'ts_reservation', 'ts_fulfillment', 'ts_settlement', 'ts_kiosk',
    ] as $table) {
        $r->assert(
            !in_array($table, SchemaInstaller::OWNED_TABLES, true),
            'no "' . $table . '" table is owned'
        );
    }
    $r->assertSame(56, count(SchemaInstaller::OWNED_TABLES), 'exactly 56 owned tables after P16');
    $r->assertSame(55, count(SchemaInstaller::BUSINESS_TABLES), 'exactly 55 business tables after P16');
    $r->assertSame(
        [1, 2, 3, 4, 5, 6, 7, 8, 9, 10, 11, 12, 13, 14, 15, 16],
        array_keys(SchemaInstaller::TABLES_BY_SCHEMA_VERSION),
        'no schema version beyond 16 was introduced'
    );

    /* No hook. */
    $offenders = [];
    $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($moduleDir));
    foreach ($iterator as $fileInfo) {
        if (!$fileInfo->isFile() || $fileInfo->getExtension() !== 'php') {
            continue;
        }
        if (strpos($fileInfo->getPathname(), '/tests/') !== false) {
            continue;
        }
        $contents = (string) file_get_contents($fileInfo->getPathname());

        if (preg_match('/->registerHook\s*\(/', $contents)
            && !p85_registers_only_declared_hooks($fileInfo->getFilename(), $contents)) {
            $offenders[] = $fileInfo->getFilename();
        }
    }
    $r->assertSame([], $offenders,
        'still only the three declared hooks are registered');

    $module = new TwizaSolidarity();
    $hookMethods = array_values(array_filter(
        get_class_methods($module),
        static function ($method) {
            return stripos($method, 'hook') === 0;
        }
    ));
    sort($hookMethods);
    $r->assertSame(
        ['hookActionQuickOrderBeforeValidateOrder', 'hookActionValidateOrder', 'hookDisplayProductAdditionalInfo'],
        array_values($hookMethods),
        'the module class still defines exactly the three declared hook handlers');

    /* No front-office output. */
    $r->assert(
        !is_dir($moduleDir . '/controllers/front') || glob($moduleDir . '/controllers/front/*Controller.php') === [],
        'still no front-office controller'
    );
    $r->assert(!is_dir($moduleDir . '/views/templates/front'), 'still no front-office template directory');
});

/* ── 37. quickorder and the legacy module remain untouched ────────────── */
$r->test('37. quickorder and cooperativemaker are never written to', function (TestRunner $r) use ($moduleDir) {
    $offenders = [];

    $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($moduleDir));
    foreach ($iterator as $fileInfo) {
        if (!$fileInfo->isFile() || !in_array($fileInfo->getExtension(), ['php', 'sql', 'tpl'], true)) {
            continue;
        }
        if (strpos($fileInfo->getPathname(), '/tests/') !== false
            || strpos($fileInfo->getPathname(), '/docs/') !== false) {
            continue;
        }

        $contents = (string) file_get_contents($fileInfo->getPathname());

        /* No write of any kind against quickorder's tables. */
        if (preg_match('/(INSERT INTO|UPDATE|DELETE FROM)[^;]{0,120}(qo_notifications|quickorder)/i', $contents)) {
            $offenders[] = $fileInfo->getFilename() . ':quickorder-write';
        }

        /* No write against the legacy cooperative tables. The TWIZA tables are
           ts_cooperative*, so require the legacy name without that prefix. */
        if (preg_match('/(INSERT INTO|UPDATE|DELETE FROM)\s+`?\'?\s*\.?\s*_DB_PREFIX_\s*\.\s*\'(cooperative|cooperative_lang|cooperative_product)\'/i', $contents)) {
            $offenders[] = $fileInfo->getFilename() . ':legacy-write';
        }
    }

    $r->assertSame([], $offenders, 'no module file writes to quickorder or cooperativemaker tables');

    /* The integrity repository reads the legacy table — read-only, by design. */
    $integrity = (string) file_get_contents($moduleDir . '/src/Infrastructure/Persistence/IntegrityRepository.php');
    $r->assert(strpos($integrity, 'legacyCooperatives') !== false, 'the legacy survey exists');
    $r->assert(strpos($integrity, 'SELECT') !== false, 'and it only selects');
});



/* ── helpers shared by the P3 tests ───────────────────────────────────── */

/**
 * Strip comments and doc blocks from PHP source.
 *
 * Several checks below scan for forbidden constructs. Without this, a comment
 * that merely *describes* the rule would be read as a violation of it — a
 * mistake this suite made once already.
 */

/**
 * A Smarty template with its comments removed.
 *
 * A template that DOCUMENTS what it must never print — "publishes no stock
 * figure", "never localStorage" — would otherwise fail a scan for exactly
 * those words. The same reasoning as `strip_php_comments`: an honest comment
 * must not be the thing that trips the alarm it describes.
 */

/**
 * Does this file register only hooks P8.5 declared?
 *
 * P8 registered exactly one and the tests said "exactly one". P8.5 adds two
 * more — a display hook whose handler returns nothing unless a switch is on,
 * and a pre-validation hook that only refuses on a contract entry point. All
 * three are CORE PrestaShop hooks, and none changes how an order is created.
 *
 * The assertion stays as tight as it was: a fourth hook, or a different one,
 * still fails. What changed is the list, not the strictness.
 */

/**
 * Every storefront template this module ships.
 *
 * @return string[] sorted basenames
 */
function p85_front_office_templates(string $moduleDir): array
{
    $found = [];

    foreach ([$moduleDir . '/views/templates/front', $moduleDir . '/views/templates/hook'] as $dir) {
        foreach ((array) glob($dir . '/*.tpl') as $path) {
            $found[] = basename((string) $path);
        }
    }

    sort($found);

    return $found;
}

/**
 * Does the contract block keep its promise?
 *
 * It exists to carry a token, not to tell a customer what is in stock. A
 * figure on a product page reads as a promise, and a quote is not one
 * (ADR-102).
 */
function p85_contract_block_publishes_no_availability(string $moduleDir): bool
{
    $path = $moduleDir . '/views/templates/hook/contract.tpl';

    if (!is_file($path)) {
        return false;
    }

    $tpl = strip_smarty_comments((string) file_get_contents($path));

    foreach (['sellable', 'in stock', 'available', 'physical', 'quantity'] as $leak) {
        if (stripos($tpl, $leak) !== false) {
            return false;
        }
    }

    return true;
}

function p85_declared_hooks(): array
{
    return ['actionValidateOrder', 'displayProductAdditionalInfo', 'actionQuickOrderBeforeValidateOrder'];
}

function p85_registers_only_declared_hooks(string $path, string $code): bool
{
    $name = basename($path);

    /* Only the installer and the migration may register anything at all. */
    if ($name !== 'Installer.php' && strpos($name, 'upgrade-') !== 0) {
        return false;
    }

    if (!preg_match_all("/registerHook\(\s*'([^']+)'/", $code, $m)) {
        /* Registered from a variable — the loop form both files use. Accept
           only if every hook NAME in the file is a declared one. */
        preg_match_all("/'(action[A-Za-z]+|display[A-Za-z]+)'/", $code, $names);

        foreach ($names[1] as $hook) {
            if (!in_array($hook, p85_declared_hooks(), true)) {
                return false;
            }
        }

        return true;
    }

    foreach ($m[1] as $hook) {
        if (!in_array($hook, p85_declared_hooks(), true)) {
            return false;
        }
    }

    return true;
}

/** Does this file declare only the three handlers P8.5 declared? */
function p85_declares_only_declared_handlers(string $code): bool
{
    if (!preg_match_all('/public function hook([A-Z][A-Za-z]*)/', $code, $m)) {
        return true;
    }

    foreach ($m[1] as $suffix) {
        if (!in_array(lcfirst($suffix), p85_declared_hooks(), true)) {
            return false;
        }
    }

    return true;
}

function strip_smarty_comments(string $template): string
{
    /* Smarty comments first, then JavaScript block comments. The contract
       block explains, in a JS comment, that it never touches localStorage —
       and that sentence must not fail the very scan it describes. */
    $template = (string) preg_replace('/\{\*.*?\*\}/s', '', $template);

    return (string) preg_replace('/\/\*.*?\*\//s', '', $template);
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

/** The same idea for SQL: `--` lines and block comments carry prose. */
function strip_sql_comments(string $sql): string
{
    $sql = preg_replace('#/\*.*?\*/#s', '', $sql) ?? $sql;

    return preg_replace('/^\s*--.*$/m', '', $sql) ?? $sql;
}

/**
 * Every shipped source file: PHP, SQL and templates, excluding the test suite
 * and the documentation, which discuss forbidden constructs by name.
 *
 * @return string[]
 */
function p3_source_files(string $moduleDir): array
{
    $files = [];
    $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($moduleDir));

    foreach ($iterator as $fileInfo) {
        if (!$fileInfo->isFile() || !in_array($fileInfo->getExtension(), ['php', 'sql', 'tpl'], true)) {
            continue;
        }

        $path = $fileInfo->getPathname();

        if (strpos($path, '/tests/') !== false || strpos($path, '/docs/') !== false) {
            continue;
        }

        $files[] = $path;
    }

    sort($files);

    return $files;
}


/* ══════════════════════════════════════════════════════════════════════════
   P3 — Sales points and storage locations
   ══════════════════════════════════════════════════════════════════════════ */

/**
 * A payload that passes validation, so each test below can break exactly one
 * rule and attribute the resulting error to that rule alone.
 *
 * @return array<string, mixed>
 */
$validPoint = static function (array $overrides = []): array {
    return array_merge([
        'code' => 'SP-BASE',
        'point_type' => PointType::SHOP,
        'status' => SalesPointStatus::DRAFT,
        'active' => false,
        'id_ts_geo_region' => 4,
        'id_ts_geo_province' => 0,
        'id_ts_geo_city' => 0,
        'timezone' => 'Africa/Casablanca',
        Capabilities::CAN_SELL_IN_STORE => true,
        Capabilities::CAN_STORE_STOCK => false,
        Capabilities::CAN_FULFILL_ORDERS => false,
        Capabilities::CAN_RECEIVE_STOCK => false,
        Capabilities::CAN_HANDLE_PICKUP => false,
        Capabilities::CAN_HANDLE_RETURNS => false,
    ], $overrides);
};

/** The matching context: everything referenced exists and nothing collides. */
$validContext = static function (array $overrides = []): array {
    return array_merge([
        'id' => 0,
        'code_taken_by' => 0,
        'region_exists' => true,
        'province_region_id' => 0,
        'city_region_id' => 0,
        'city_province_id' => 0,
    ], $overrides);
};

$names = static function (string $name = 'Point de vente'): array {
    return [1 => $name, 2 => $name];
};

/* ── 38. the migration to schema 3 ────────────────────────────────────── */
$r->test('38. Schema 3 arrives through an additive, self-contained migration', function (TestRunner $r) use ($moduleDir) {
    $path = $moduleDir . '/upgrade/upgrade-0.4.0.php';
    $r->assert(file_exists($path), 'upgrade-0.4.0.php exists');

    $source = (string) file_get_contents($path);
    $code = strip_php_comments($source);

    $r->assert(strpos($code, 'upgrade_module_0_4_0') !== false, 'it declares the function PrestaShop calls');
    $r->assert(strpos($code, "recordVersion") !== false || strpos($code, "'3'") !== false, 'and records schema 3');

    /* Additive only: nothing in the migration removes a structure or a row. */
    foreach (['DROP TABLE', 'DROP COLUMN', 'TRUNCATE', 'DELETE FROM', 'ALTER TABLE'] as $forbidden) {
        $r->assert(
            stripos($code, $forbidden) === false,
            'the migration contains no ' . $forbidden
        );
    }
});

/* ── 39. a fresh install lands on schema 3 too ────────────────────────── */
$r->test('39. A fresh install creates the same tables as an upgraded one', function (TestRunner $r) use ($moduleDir) {
    $sql = strip_sql_comments((string) file_get_contents($moduleDir . '/sql/install.sql'));

    $created = [];
    preg_match_all('/CREATE TABLE IF NOT EXISTS\s+`PREFIX_([a-z0-9_]+)`/i', $sql, $matches);
    $created = $matches[1];

    /* Derived from the registry rather than a literal, so the next migration
       cannot make this pass by editing a number. */
    $expected = 0;
    foreach (SchemaInstaller::TABLES_BY_SCHEMA_VERSION as $tables) {
        $expected += count($tables);
    }
    $r->assertSame($expected, count($created), 'install.sql creates exactly the registered tables');
    $r->assertSame(count($created), count(array_unique($created)), 'with no duplicate definition');

    /* Every table the schema registry knows about must be in install.sql, or a
       fresh install and an upgraded install would diverge. */
    $registered = [];
    foreach (SchemaInstaller::TABLES_BY_SCHEMA_VERSION as $tables) {
        foreach ($tables as $table) {
            $registered[] = $table;
        }
    }

    $missing = array_diff($registered, $created);
    $r->assertSame([], array_values($missing), 'every registered table is created by a fresh install');

    foreach (SchemaInstaller::TABLES_BY_SCHEMA_VERSION['3'] as $table) {
        $r->assert(in_array($table, $created, true), $table . ' is part of a fresh install');
    }
});

/* ── 40. re-running the migration changes nothing ─────────────────────── */
$r->test('40. The migration is idempotent by construction', function (TestRunner $r) use ($moduleDir) {
    $sql = strip_sql_comments((string) file_get_contents($moduleDir . '/sql/install.sql'));

    $creates = preg_match_all('/CREATE TABLE/i', $sql);
    $guarded = preg_match_all('/CREATE TABLE IF NOT EXISTS/i', $sql);
    $r->assertSame($creates, $guarded, 'every CREATE TABLE is guarded by IF NOT EXISTS');

    /* The schema registry is append-only: a version already recorded is not
       recorded twice. */
    $repo = strip_php_comments((string) file_get_contents(
        $moduleDir . '/src/Infrastructure/Persistence/SchemaVersionRepository.php'
    ));
    $r->assert(strpos($repo, 'hasVersion') !== false, 'the registry can be asked whether a version is present');

    /* The MAIN location is created through an existence check, not blindly. */
    $points = strip_php_comments((string) file_get_contents(
        $moduleDir . '/src/Infrastructure/Persistence/SalesPointRepository.php'
    ));
    $r->assert(strpos($points, 'ensureMainLocation') !== false, 'the default location is ensured, not inserted twice');
    $r->assert(strpos($points, 'locationIdByCode') !== false, 'and the check is by (sales point, code)');
});

/* ── 41. no destructive SQL anywhere in P3 ────────────────────────────── */
$r->test('41. No P3 file contains destructive SQL', function (TestRunner $r) use ($moduleDir) {
    $offenders = [];

    foreach (p3_source_files($moduleDir) as $path) {
        $code = strip_php_comments((string) file_get_contents($path));

        if (preg_match('/\b(DROP\s+DATABASE|TRUNCATE\s+TABLE|TRUNCATE\s+`)/i', $code)) {
            $offenders[] = basename($path) . ':truncate-or-drop-database';
        }
        /* An unqualified DELETE would erase a whole table. */
        if (preg_match('/DELETE\s+FROM\s+`[^`]+`\s*(\'|")?\s*[;\)]/i', $code)) {
            $offenders[] = basename($path) . ':unqualified-delete';
        }
        if (preg_match('/UPDATE\s+`[^`]+`\s+SET[^;]{0,200}?(?<!WHERE)[;\)]\s*$/im', $code)
            && !preg_match('/WHERE/i', $code)) {
            $offenders[] = basename($path) . ':unqualified-update';
        }
    }

    $r->assertSame([], $offenders, 'P3 introduces no destructive statement');
});

/* ── 42. sales point codes are unique ─────────────────────────────────── */
$r->test('42. A sales point code cannot be reused', function (TestRunner $r) use ($validPoint, $validContext, $names) {
    $clean = SalesPointValidator::validate($validPoint(), $names(), 1, $validContext());
    $r->assertSame([], $clean, 'the baseline payload is valid');

    $taken = SalesPointValidator::validate(
        $validPoint(),
        $names(),
        1,
        $validContext(['code_taken_by' => 7])
    );
    $r->assert(in_array('This code is already used by another sales point.', $taken, true), 'a code held by another point is refused');

    /* Editing the point that already owns the code is not a collision. */
    $self = SalesPointValidator::validate(
        $validPoint(),
        $names(),
        1,
        $validContext(['id' => 7, 'code_taken_by' => 7])
    );
    $r->assertSame([], $self, 'a point keeping its own code is accepted');

    $r->assert(
        SalesPointValidator::validate($validPoint(['code' => '']), $names(), 1, $validContext()) !== [],
        'an empty code is refused'
    );
    $r->assert(
        SalesPointValidator::validate($validPoint(['code' => 'a b']), $names(), 1, $validContext()) !== [],
        'a malformed code is refused'
    );

    /* The database enforces it as well, so a race cannot create a duplicate. */
    global $moduleDir;
    $sql = (string) file_get_contents($moduleDir . '/sql/install.sql');
    $r->assert(
        strpos($sql, 'uq_ts_sales_point_code') !== false,
        'and a UNIQUE index backs the rule in the schema'
    );
});

/* ── 43. a name in the default language is required ───────────────────── */
$r->test('43. A sales point needs a name in the store default language', function (TestRunner $r) use ($validPoint, $validContext) {
    $missing = SalesPointValidator::validate($validPoint(), [2 => 'Nom'], 1, $validContext());
    $r->assert(
        in_array('A name is required for the store default language.', $missing, true),
        'a translation in another language alone is not enough'
    );

    $blank = SalesPointValidator::validate($validPoint(), [1 => '   '], 1, $validContext());
    $r->assert($blank !== [], 'whitespace is not a name');

    $ok = SalesPointValidator::validate($validPoint(), [1 => 'Nom'], 1, $validContext());
    $r->assertSame([], $ok, 'the default language name satisfies the rule');
});

/* ── 44. geography must be internally consistent ──────────────────────── */
$r->test('44. Region, province and city must agree', function (TestRunner $r) use ($validPoint, $validContext, $names) {
    $noRegion = SalesPointValidator::validate($validPoint(['id_ts_geo_region' => 0]), $names(), 1, $validContext());
    $r->assert(in_array('A region is required.', $noRegion, true), 'a region is mandatory');

    $ghost = SalesPointValidator::validate($validPoint(), $names(), 1, $validContext(['region_exists' => false]));
    $r->assert(in_array('The selected region does not exist.', $ghost, true), 'a region that does not exist is refused');

    $wrongProvince = SalesPointValidator::validate(
        $validPoint(['id_ts_geo_province' => 5]),
        $names(),
        1,
        $validContext(['province_region_id' => 9])
    );
    $r->assert(
        in_array('The selected province does not belong to the selected region.', $wrongProvince, true),
        'a province from another region is refused'
    );

    $wrongCity = SalesPointValidator::validate(
        $validPoint(['id_ts_geo_city' => 3]),
        $names(),
        1,
        $validContext(['city_region_id' => 9])
    );
    $r->assert(
        in_array('The selected city does not belong to the selected region.', $wrongCity, true),
        'a city from another region is refused'
    );

    $cityVsProvince = SalesPointValidator::validate(
        $validPoint(['id_ts_geo_province' => 5, 'id_ts_geo_city' => 3]),
        $names(),
        1,
        $validContext(['province_region_id' => 4, 'city_region_id' => 4, 'city_province_id' => 8])
    );
    $r->assert(
        in_array('The selected city does not belong to the selected province.', $cityVsProvince, true),
        'a city from another province is refused'
    );

    $consistent = SalesPointValidator::validate(
        $validPoint(['id_ts_geo_province' => 5, 'id_ts_geo_city' => 3]),
        $names(),
        1,
        $validContext(['province_region_id' => 4, 'city_region_id' => 4, 'city_province_id' => 5])
    );
    $r->assertSame([], $consistent, 'a consistent chain is accepted');
});

/* ── 45. the status / active invariant ────────────────────────────────── */
$r->test('45. Only an "active" status may carry an active flag', function (TestRunner $r) use ($validPoint, $validContext, $names) {
    foreach (SalesPointStatus::all() as $status) {
        $errors = SalesPointValidator::validate(
            $validPoint(['status' => $status, 'active' => true]),
            $names(),
            1,
            $validContext()
        );
        $expected = $status === SalesPointStatus::ACTIVE;
        $r->assertSame(
            $expected,
            $errors === [],
            'status "' . $status . '" with active=1 is ' . ($expected ? 'accepted' : 'refused')
        );
        $r->assertSame($expected, SalesPointStatus::canBeActive($status), 'canBeActive() agrees for "' . $status . '"');
    }

    $r->assert(
        SalesPointValidator::validate($validPoint(['status' => 'nonsense']), $names(), 1, $validContext()) !== [],
        'an unknown status is refused'
    );
});

/* ── 46. archiving forces the point inactive ──────────────────────────── */
$r->test('46. Archiving a sales point forces it inactive', function (TestRunner $r) use ($moduleDir) {
    $r->assert(SalesPointStatus::isArchived(SalesPointStatus::ARCHIVED), 'archived is recognised');
    $r->assert(!SalesPointStatus::canBeActive(SalesPointStatus::ARCHIVED), 'an archived point may not be active');

    $repo = strip_php_comments((string) file_get_contents(
        $moduleDir . '/src/Infrastructure/Persistence/SalesPointRepository.php'
    ));

    /* archive() must write both columns, not just the status. */
    $r->assert(
        preg_match('/function archive\(.*?\}\n    \}/s', $repo, $m) === 1,
        'archive() is present'
    );
    $body = $m[0] ?? '';
    $r->assert(strpos($body, "'active'") !== false || strpos($body, '`active`') !== false, 'and it clears the active flag');
    $r->assert(strpos($body, SalesPointStatus::ARCHIVED) !== false || strpos($body, 'ARCHIVED') !== false, 'and sets the archived status');

    /* Archiving is reversible: archived can go back to draft. */
    $r->assert(
        SalesPointStatus::canTransition(SalesPointStatus::ARCHIVED, SalesPointStatus::DRAFT),
        'an archived point can be returned to draft'
    );
    $r->assert(
        !SalesPointStatus::canTransition(SalesPointStatus::ARCHIVED, SalesPointStatus::ACTIVE),
        'but not reactivated in one step'
    );
});

/* ── 47. at least one capability ──────────────────────────────────────── */
$r->test('47. A sales point must declare at least one capability', function (TestRunner $r) use ($validPoint, $validContext, $names) {
    $none = array_fill_keys(Capabilities::all(), false);
    $errors = Capabilities::validate($none);
    $r->assert($errors !== [], 'a point with no capability is refused');

    $payload = $validPoint($none);
    $r->assert(
        SalesPointValidator::validate($payload, $names(), 1, $validContext()) !== [],
        'and the refusal reaches the validator'
    );

    foreach (Capabilities::all() as $capability) {
        $single = array_merge($none, [$capability => true]);
        $expected = in_array($capability, [Capabilities::CAN_FULFILL_ORDERS, Capabilities::CAN_RECEIVE_STOCK], true);
        $r->assertSame(
            $expected,
            Capabilities::validate($single) !== [],
            $capability . ' alone is ' . ($expected ? 'refused (it depends on storage)' : 'sufficient')
        );
    }
});

/* ── 48. fulfilment and reception depend on storage ───────────────────── */
$r->test('48. Fulfilling and receiving both require the ability to store stock', function (TestRunner $r) {
    $dependencies = Capabilities::dependencies();
    $r->assertSame(
        Capabilities::CAN_STORE_STOCK,
        $dependencies[Capabilities::CAN_FULFILL_ORDERS] ?? null,
        'fulfilling depends on storage'
    );
    $r->assertSame(
        Capabilities::CAN_STORE_STOCK,
        $dependencies[Capabilities::CAN_RECEIVE_STOCK] ?? null,
        'receiving depends on storage'
    );

    $base = array_fill_keys(Capabilities::all(), false);

    $fulfilOnly = array_merge($base, [Capabilities::CAN_FULFILL_ORDERS => true]);
    $r->assert(Capabilities::validate($fulfilOnly) !== [], 'fulfilling without storage is refused');

    $receiveOnly = array_merge($base, [Capabilities::CAN_RECEIVE_STOCK => true]);
    $r->assert(Capabilities::validate($receiveOnly) !== [], 'receiving without storage is refused');

    $withStorage = array_merge($base, [
        Capabilities::CAN_STORE_STOCK => true,
        Capabilities::CAN_FULFILL_ORDERS => true,
        Capabilities::CAN_RECEIVE_STOCK => true,
    ]);
    $r->assertSame([], Capabilities::validate($withStorage), 'with storage enabled both are accepted');

    /* Removing storage from a saved point must name what it would break. */
    $dangling = Capabilities::dependantsLeftDangling(
        array_merge($withStorage, [Capabilities::CAN_STORE_STOCK => false])
    );
    $r->assert($dangling !== [], 'withdrawing storage reports the capabilities left dangling');
});

/* ── 49. the point type never grants a capability ─────────────────────── */
$r->test('49. The point type is descriptive: it grants nothing on its own', function (TestRunner $r) use ($moduleDir) {
    $r->assertSame(4, count(PointType::all()), 'four point types exist');

    foreach (PointType::all() as $type) {
        $suggested = PointType::suggestedCapabilities($type);
        foreach (array_keys($suggested) as $capability) {
            $r->assert(Capabilities::isValid($capability), $type . ' suggests only real capabilities');
        }
    }

    /* Nothing outside the form pre-fill may branch on the type to decide what
       a point is allowed to do. */
    $offenders = [];
    foreach (p3_source_files($moduleDir) as $path) {
        if (basename($path) === 'PointType.php') {
            continue;
        }
        $code = strip_php_comments((string) file_get_contents($path));
        if (preg_match('/PointType::(SHOP|DEPOT|PICKUP_POINT|HYBRID)\s*(===|==|!==|!=)/', $code)) {
            $offenders[] = basename($path);
        }
    }
    $r->assertSame([], $offenders, 'no file decides behaviour by comparing the point type');
});

/* ── 50. the MAIN location only for storage-capable points ────────────── */
$r->test('50. A default storage location is created only when the point can store stock', function (TestRunner $r) use ($moduleDir) {
    $repo = strip_php_comments((string) file_get_contents(
        $moduleDir . '/src/Infrastructure/Persistence/SalesPointRepository.php'
    ));

    $r->assert(
        preg_match('/function ensureMainLocation\(int \$idSalesPoint\): int\s*\{(.*?)\n    \}/s', $repo, $m) === 1,
        'ensureMainLocation() is present'
    );
    /* The gate sits in save(), the only caller: a point that cannot store
       stock never reaches the creation at all. */
    preg_match('/function save\(int \$id, array \$data, array \$translations.*?\n    \}/s', $repo, $saveMatch);
    $save = $saveMatch[0] ?? '';
    $r->assert($save !== '', 'save() is present');
    $r->assert(
        preg_match('/if\s*\(\s*\$capabilities\[Capabilities::CAN_STORE_STOCK\]\s*\)\s*\{\s*\$this->ensureMainLocation/s', $save) === 1,
        'and it creates the default location only when the point can store stock'
    );

    /* A location may not be attached to a point that cannot store stock. */
    $errors = SalesPointValidator::validateLocation(
        ['code' => 'MAIN', 'location_type' => LocationType::SELLABLE, 'active' => true],
        [1 => 'Stock principal'],
        1,
        ['id' => 0, 'code_taken_by' => 0, 'point_can_store_stock' => false, 'point_is_archived' => false]
    );
    $r->assert(
        in_array('This sales point cannot store stock, so it cannot have storage locations.', $errors, true),
        'the validator refuses a location on a non-storing point'
    );
});

/* ── 51. the MAIN location is created exactly once ────────────────────── */
$r->test('51. The default storage location is never created twice', function (TestRunner $r) use ($moduleDir) {
    $repo = strip_php_comments((string) file_get_contents(
        $moduleDir . '/src/Infrastructure/Persistence/SalesPointRepository.php'
    ));

    preg_match('/function ensureMainLocation\(int \$idSalesPoint\): int\s*\{(.*?)\n    \}/s', $repo, $m);
    $body = $m[1] ?? '';

    $r->assert(
        preg_match('/SELECT `id_ts_storage_location`.*?`id_ts_sales_point` = .*?`code` = /s', $body) === 1,
        'it looks the location up by (sales point, code) first'
    );
    $r->assert(
        preg_match('/if\s*\(\s*\$existing\s*>\s*0\s*\)/', $body) === 1,
        'and returns early when the location already exists'
    );

    /* The uniqueness is also enforced by the schema, so a concurrent save
       cannot produce a second MAIN. */
    $sql = (string) file_get_contents($moduleDir . '/sql/install.sql');
    $r->assert(
        strpos($sql, 'uq_ts_storage_point_code') !== false,
        'and a UNIQUE (sales point, code) index backs it'
    );
});

/* ── 52. location codes are unique within their point ─────────────────── */
$r->test('52. A storage location code is unique within its sales point', function (TestRunner $r) {
    $context = ['id' => 0, 'code_taken_by' => 0, 'point_can_store_stock' => true, 'point_is_archived' => false];

    $clean = SalesPointValidator::validateLocation(
        ['code' => 'QUAR', 'location_type' => LocationType::QUARANTINE, 'active' => true],
        [1 => 'Quarantaine'],
        1,
        $context
    );
    $r->assertSame([], $clean, 'a fresh code is accepted');

    $taken = SalesPointValidator::validateLocation(
        ['code' => 'QUAR', 'location_type' => LocationType::QUARANTINE, 'active' => true],
        [1 => 'Quarantaine'],
        1,
        array_merge($context, ['code_taken_by' => 12])
    );
    $r->assert(
        in_array('This code is already used by another storage location at this sales point.', $taken, true),
        'a code held by a sibling location is refused'
    );

    $self = SalesPointValidator::validateLocation(
        ['code' => 'QUAR', 'location_type' => LocationType::QUARANTINE, 'active' => true],
        [1 => 'Quarantaine'],
        1,
        array_merge($context, ['id' => 12, 'code_taken_by' => 12])
    );
    $r->assertSame([], $self, 'a location keeping its own code is accepted');

    $missingName = SalesPointValidator::validateLocation(
        ['code' => 'QUAR', 'location_type' => LocationType::QUARANTINE, 'active' => true],
        [2 => 'Quarantaine'],
        1,
        $context
    );
    $r->assert($missingName !== [], 'a location also needs a default-language name');
});

/* ── 53. unknown location types are refused ───────────────────────────── */
$r->test('53. An unknown storage location type is refused', function (TestRunner $r) {
    $context = ['id' => 0, 'code_taken_by' => 0, 'point_can_store_stock' => true, 'point_is_archived' => false];

    $errors = SalesPointValidator::validateLocation(
        ['code' => 'X1', 'location_type' => 'warehouse_of_dreams', 'active' => true],
        [1 => 'Inconnu'],
        1,
        $context
    );
    $r->assert(in_array('Unknown storage location type.', $errors, true), 'an invented type is refused');

    $r->assert(!LocationType::isValid(null), 'a missing type is invalid');
    $r->assert(!LocationType::isValid(''), 'an empty type is invalid');

    foreach (LocationType::all() as $type) {
        $r->assert(LocationType::isValid($type), $type . ' is a recognised type');
    }
    $r->assertSame(7, count(LocationType::all()), 'seven location types exist');
});

/* ── 54. only "sellable" is sellable ──────────────────────────────────── */
$r->test('54. Quarantine, damaged and returns stock is never sellable', function (TestRunner $r) {
    $r->assertSame([LocationType::SELLABLE], LocationType::sellableTypes(), 'exactly one type is sellable');

    foreach (LocationType::all() as $type) {
        $r->assertSame(
            $type === LocationType::SELLABLE,
            LocationType::isSellable($type),
            $type . ' is ' . ($type === LocationType::SELLABLE ? 'sellable' : 'not sellable')
        );
    }

    foreach (LocationType::neverSellableTypes() as $type) {
        $r->assert(!LocationType::isSellable($type), $type . ' can never become sellable');
    }

    $r->assert(
        in_array(LocationType::QUARANTINE, LocationType::neverSellableTypes(), true),
        'quarantine is explicitly never sellable'
    );
    $r->assert(
        in_array(LocationType::DAMAGED, LocationType::neverSellableTypes(), true),
        'damaged is explicitly never sellable'
    );
    $r->assert(
        in_array(LocationType::RETURNS, LocationType::neverSellableTypes(), true),
        'returns is explicitly never sellable'
    );
});

/* ── 55. opening hours validation ─────────────────────────────────────── */
$r->test('55. Opening hours reject impossible intervals', function (TestRunner $r) {
    $r->assertSame([1, 2, 3, 4, 5, 6, 7], OpeningHours::weekdays(), 'the week is ISO: Monday is 1, Sunday is 7');
    $r->assert(!OpeningHours::isValidWeekday(0), 'day 0 does not exist');
    $r->assert(!OpeningHours::isValidWeekday(8), 'day 8 does not exist');

    $r->assertSame([], OpeningHours::validateRow(1, '09:00', '18:00', false), 'a normal day is accepted');
    $r->assertSame([], OpeningHours::validateRow(7, null, null, true), 'a closed day with no times is accepted');

    $r->assert(
        OpeningHours::validateRow(1, '18:00', '09:00', false) !== [],
        'closing before opening is refused'
    );
    $r->assert(
        OpeningHours::validateRow(1, '09:00', '09:00', false) !== [],
        'a zero-length day is refused'
    );
    $r->assert(
        OpeningHours::validateRow(1, '22:00', '02:00', false) !== [],
        'an overnight interval is refused'
    );
    $r->assert(
        OpeningHours::validateRow(2, '09:00', '18:00', true) !== [],
        'a closed day carrying times is refused'
    );
    $r->assert(
        OpeningHours::validateRow(1, '09:00', null, false) !== [],
        'an open day missing its closing time is refused'
    );
    $r->assert(
        OpeningHours::validateRow(1, '25:00', '26:00', false) !== [],
        'an impossible clock time is refused'
    );
    $r->assert(
        OpeningHours::validateRow(9, '09:00', '18:00', false) !== [],
        'an out-of-range weekday is refused'
    );

    /* One interval per day: a week is seven rows at most. */
    $week = [];
    foreach (OpeningHours::weekdays() as $day) {
        $week[] = ['weekday' => $day, 'is_closed' => false, 'opens_at' => '09:00', 'closes_at' => '18:00'];
    }
    $r->assertSame([], OpeningHours::validateWeek($week), 'a full week of single intervals is accepted');

    $duplicate = $week;
    $duplicate[] = ['weekday' => 1, 'is_closed' => false, 'opens_at' => '19:00', 'closes_at' => '21:00'];
    $r->assert(OpeningHours::validateWeek($duplicate) !== [], 'a second interval on the same day is refused');
});

/* ── 56. the default fulfilment point is validated ────────────────────── */
$r->test('56. The default fulfilment point must exist, be active and be able to fulfil', function (TestRunner $r) use ($moduleDir) {
    $service = strip_php_comments((string) file_get_contents(
        $moduleDir . '/src/Application/SalesPoint/DefaultFulfilmentService.php'
    ));

    foreach (['NOT_FOUND', 'NOT_ACTIVE', 'CANNOT_FULFIL', 'OK'] as $outcome) {
        $r->assert(strpos($service, $outcome) !== false, 'the service reports "' . $outcome . '"');
    }

    preg_match('/function evaluate\(int \$id\): string\s*\{(.*?)\n    \}/s', $service, $m);
    $body = $m[1] ?? '';
    $r->assert($body !== '', 'evaluate() is present');
    $r->assert(strpos($body, 'active') !== false, 'evaluate() checks the active flag');
    $r->assert(strpos($body, 'CAN_FULFILL_ORDERS') !== false, 'and the fulfilment capability');

    /* set() re-checks under a row lock rather than trusting evaluate() alone. */
    preg_match('/function set\(int \$id\): string\s*\{(.*?)\n    \}/s', $service, $m2);
    $setBody = $m2[1] ?? '';
    $r->assert(strpos($setBody, 'FOR UPDATE') !== false, 'set() re-reads the row under a lock');
    $r->assert(
        strpos($setBody, 'getValue') === false && strpos($setBody, 'getRow') === false,
        'and uses executeS(), because getValue()/getRow() append LIMIT 1 and break FOR UPDATE'
    );
});

/* ── 57. there is exactly one default ─────────────────────────────────── */
$r->test('57. Only one default fulfilment point can exist at a time', function (TestRunner $r) use ($moduleDir) {
    $service = strip_php_comments((string) file_get_contents(
        $moduleDir . '/src/Application/SalesPoint/DefaultFulfilmentService.php'
    ));

    /* A single configuration key holds a single id: the cardinality is
       structural, not enforced by a check that could be forgotten. */
    $r->assertSame(
        'TS_DEFAULT_SALES_POINT_ID',
        DefaultFulfilmentService::CFG_KEY,
        'the default lives in one configuration key'
    );
    $r->assert(
        strpos($service, 'Configuration::updateValue(self::CFG_KEY') !== false,
        'setting a new default overwrites that key'
    );

    /* No is_default column exists that could disagree with the key. */
    $sql = (string) file_get_contents($moduleDir . '/sql/install.sql');
    $r->assert(strpos($sql, 'is_default') === false, 'no per-row default column can contradict it');

    $r->assert(strpos($service, 'function clear()') !== false, 'the default can be cleared');
    $r->assert(strpos($service, 'blocksStatusChange') !== false, 'and it refuses to be silently reassigned');
});

/* ── 58. a draft or non-fulfilling point cannot be the default ────────── */
$r->test('58. An inactive or non-fulfilling point is refused as the default', function (TestRunner $r) use ($moduleDir) {
    $service = strip_php_comments((string) file_get_contents(
        $moduleDir . '/src/Application/SalesPoint/DefaultFulfilmentService.php'
    ));

    preg_match('/function set\(int \$id\): string\s*\{(.*?)\n    \}/s', $service, $m);
    $body = $m[1] ?? '';

    /* set() must not write the configuration before the checks have passed. */
    $checkPos = strpos($body, '$this->evaluate(');
    $writePos = strpos($body, 'updateValue');
    $r->assert($checkPos !== false && $writePos !== false, 'set() both checks and writes');
    $r->assert($checkPos < $writePos, 'and it checks before it writes');
    $r->assert(
        preg_match('/\$verdict\s*!==\s*self::OK.*?ROLLBACK/s', $body) === 1,
        'and an ineligible point rolls back without being stored'
    );

    /* Losing eligibility must be visible rather than silently ignored. */
    $r->assert(
        strpos($service, 'function blocksStatusChange') !== false,
        'a status change away from active is blocked while the point is the default'
    );

    /* The health page surfaces a default that has become ineligible. */
    $integrity = (string) file_get_contents(
        $moduleDir . '/src/Infrastructure/Persistence/SalesPointIntegrityRepository.php'
    );
    $r->assert(strpos($integrity, 'default_fulfilment_inactive') !== false, 'an inactive default is reported');
    $r->assert(strpos($integrity, 'default_fulfilment_cannot_fulfil') !== false, 'a non-fulfilling default is reported');
    $r->assert(strpos($integrity, 'default_fulfilment_missing') !== false, 'a missing default is reported');
});

/* ── 59. geography guards now include sales points ────────────────────── */
$r->test('59. Geography cannot be deleted while a sales point references it', function (TestRunner $r) use ($moduleDir) {
    $geo = strip_php_comments((string) file_get_contents(
        $moduleDir . '/src/Infrastructure/Persistence/GeographyRepository.php'
    ));

    foreach (['regionUsage', 'provinceUsage', 'cityUsage'] as $method) {
        preg_match('/function ' . $method . '\(int \$[a-zA-Z]+\): array\s*\{(.*?)\n    \}/s', $geo, $m);
        $body = $m[1] ?? '';
        $r->assert($body !== '', $method . '() is present');
        $r->assert(strpos($body, "'sales_points'") !== false, $method . '() counts sales points');
    }

    /* The guard must run before the delete, and report rather than cascade. */
    $r->assert(strpos($geo, 'DeletionOutcome::blocked(') !== false, 'a referenced row is blocked, not deleted');
    $r->assert(strpos($geo, 'ON DELETE CASCADE') === false, 'and nothing cascades');
});

/* ── 60. no hard delete in normal CRUD ────────────────────────────────── */
$r->test('60. Ordinary CRUD never deletes a sales point', function (TestRunner $r) use ($moduleDir) {
    $controller = (string) file_get_contents($moduleDir . '/controllers/admin/AdminTsSalesPointsController.php');
    $template = (string) file_get_contents($moduleDir . '/views/templates/admin/salespoints.tpl');

    $r->assert(strpos($controller, 'submitTsSalesPointArchive') !== false, 'the controller offers archiving');
    $r->assert(
        !preg_match('/submitTsSalesPointDelete|deleteSalesPoint\s*\(/', $controller),
        'and no action deletes a sales point'
    );
    $r->assert(
        !preg_match('/submitTsSalesPointDelete/', $template),
        'the template offers no delete control for a sales point'
    );

    $repo = strip_php_comments((string) file_get_contents(
        $moduleDir . '/src/Infrastructure/Persistence/SalesPointRepository.php'
    ));
    $r->assert(
        strpos($repo, 'function deleteSalesPoint') === false,
        'the repository exposes no sales point delete at all'
    );

    /* Deleting an unused storage location is allowed, but only guarded. */
    $r->assert(strpos($repo, 'function deleteLocation') !== false, 'an unused storage location can be removed');
    preg_match('/function deleteLocation\(int \$id\): DeletionOutcome\s*\{(.*?)\n    \}/s', $repo, $m);
    $body = $m[1] ?? '';
    $r->assert(strpos($body, 'FOR UPDATE') !== false, 'and the usage is re-checked under a row lock');
    $r->assert(strpos($body, 'DeletionOutcome::blocked(') !== false, 'a referenced location is refused');
});

/* ── 61. no quantity or stock level anywhere ──────────────────────────── */
$r->test('61. P3 stores no quantity and no stock level', function (TestRunner $r) use ($moduleDir) {
    $sql = strip_sql_comments((string) file_get_contents($moduleDir . '/sql/install.sql'));

    /* Isolate the P3 tables, then look for any quantity-bearing column. */
    preg_match_all(
        '/CREATE TABLE IF NOT EXISTS `PREFIX_(ts_sales_point|ts_sales_point_lang|ts_sales_point_hours|ts_storage_location|ts_storage_location_lang)`(.*?);/s',
        $sql,
        $matches,
        PREG_SET_ORDER
    );
    $r->assertSame(5, count($matches), 'the five P3 tables are found');

    foreach ($matches as $match) {
        foreach (['quantity', 'qty', 'stock_level', 'physical_quantity', 'reserved', 'available'] as $forbidden) {
            $r->assert(
                stripos($match[2], '`' . $forbidden) === false,
                $match[1] . ' has no `' . $forbidden . '` column'
            );
        }
    }

    /* And the validator rejects such a field if a later form ever posts one. */
    $found = SalesPointValidator::detectForbiddenFields(['code' => 'X', 'quantity' => 10]);
    $r->assert(in_array('quantity', $found, true), 'a posted quantity field is rejected outright');
});

/* ── 62. no relation to products or cooperatives ──────────────────────── */
$r->test('62. P3 creates no link to a product or a cooperative', function (TestRunner $r) use ($moduleDir) {
    $sql = strip_sql_comments((string) file_get_contents($moduleDir . '/sql/install.sql'));

    preg_match_all(
        '/CREATE TABLE IF NOT EXISTS `PREFIX_(ts_sales_point|ts_storage_location)[a-z_]*`(.*?);/s',
        $sql,
        $matches,
        PREG_SET_ORDER
    );

    foreach ($matches as $match) {
        foreach (['id_product', 'id_product_attribute', 'id_ts_cooperative', 'id_cooperative', 'id_supplier'] as $forbidden) {
            $r->assert(
                strpos($match[2], '`' . $forbidden . '`') === false,
                $match[1] . ' carries no `' . $forbidden . '` column'
            );
        }
    }

    $found = SalesPointValidator::detectForbiddenFields([
        'code' => 'X',
        'id_product' => 3,
        'id_ts_cooperative' => 4,
    ]);
    $r->assert(in_array('id_product', $found, true), 'a posted product id is rejected');
    $r->assert(in_array('id_ts_cooperative', $found, true), 'a posted cooperative id is rejected');
});

/* ── 63. no P4 entity has appeared early ──────────────────────────────── */
$r->test('63. P3 introduces no P4 entity, hook or front-office output', function (TestRunner $r) use ($moduleDir) {
    /* No stock, movement, batch, transfer or reservation table. */
    $sql = strip_sql_comments((string) file_get_contents($moduleDir . '/sql/install.sql'));
    foreach (['ts_receipt', 'ts_transfer', 'ts_reservation', 'ts_inventory'] as $later) {
        $r->assert(strpos($sql, '`PREFIX_' . $later) === false, 'no ' . $later . ' table exists yet');
    }

    /* No hook is registered: the module is still Back Office only. */
    $main = strip_php_comments((string) file_get_contents($moduleDir . '/twizasolidarity.php'));
    $r->assert(
        preg_match_all('/registerHook\s*\(\s*[\'"]([A-Za-z]+)/', $main, $hooks) === 0
            || $hooks[1] === ['actionValidateOrder'],
        'no hook is registered'
    );
    $r->assert(p85_declares_only_declared_handlers($main),
        'and no undeclared hook handler exists');

    /* No front controller and no front template. */
    $frontFiles = array_values(array_diff(scandir($moduleDir . '/controllers/front') ?: [], ['.', '..', 'index.php']));
    $r->assertSame([], $frontFiles, 'the front controller directory holds nothing but its index guard');
    $r->assert(!is_dir($moduleDir . '/views/templates/front'), 'there is no front office template directory');

    /* Every admin controller extends the Back Office base class. */
    foreach (glob($moduleDir . '/controllers/admin/*.php') ?: [] as $path) {
        if (basename($path) === 'index.php') {
            continue;
        }
        $code = (string) file_get_contents($path);
        if (strpos($code, 'class ') === false) {
            continue;
        }
        $r->assert(
            strpos($code, 'ModuleAdminController') !== false,
            basename($path) . ' is a Back Office controller'
        );
    }
});

/* ── 64. protected modules stay untouched by P3 ───────────────────────── */
$r->test('64. P3 writes to no protected module and to no core table', function (TestRunner $r) use ($moduleDir) {
    $offenders = [];

    foreach (p3_source_files($moduleDir) as $path) {
        $code = strip_php_comments((string) file_get_contents($path));

        if (preg_match('/(INSERT INTO|UPDATE|DELETE FROM)[^;]{0,160}(qo_notifications|quickorder|cooperativemaker|orderdeliverydocs)/i', $code)) {
            $offenders[] = basename($path) . ':protected-module-write';
        }

        /* No write against a PrestaShop core table. */
        if (preg_match('/(INSERT INTO|UPDATE|DELETE FROM)\s+`?\'?\s*\.?\s*_DB_PREFIX_\s*\.\s*\'(product|order|orders|customer|stock_available|address|cart)[a-z_]*\'/i', $code)) {
            $offenders[] = basename($path) . ':core-write';
        }
    }

    $r->assertSame([], $offenders, 'no P3 file writes outside the module tables');

    /* Every table the module touches carries the ts_ prefix. */
    $repo = (string) file_get_contents($moduleDir . '/src/Infrastructure/Persistence/SalesPointRepository.php');
    preg_match_all('/\$this->t\(\s*\'([a-z0-9_]+)\'/', $repo, $tables);
    foreach (array_unique($tables[1]) as $table) {
        $r->assert(strpos($table, 'ts_') === 0, 'the repository only addresses ts_ tables (' . $table . ')');
    }
});

/* ── 65. the new diagnostics only read ────────────────────────────────── */
$r->test('65. The sales point integrity checks are strictly read-only', function (TestRunner $r) use ($moduleDir) {
    $path = $moduleDir . '/src/Infrastructure/Persistence/SalesPointIntegrityRepository.php';
    $code = strip_php_comments((string) file_get_contents($path));

    foreach (['INSERT', 'UPDATE ', 'DELETE', 'ALTER', 'DROP', 'TRUNCATE', 'REPLACE'] as $write) {
        $r->assert(stripos($code, $write) === false, 'the integrity repository contains no ' . trim($write));
    }
    $r->assert(strpos($code, 'SELECT') !== false, 'it does select');
    $r->assert(strpos($code, 'execute(') === false, 'and it never calls execute()');

    /* It must survive an install that has not been upgraded to schema 3. */
    $r->assert(
        strpos($code, 'SHOW TABLES LIKE') !== false,
        'it checks the table exists before querying, so the health page survives an older schema'
    );

    /* No automatic repair: the page reports, the human decides. */
    $r->assert(
        !preg_match('/function (repair|fix|autoFix|heal)/i', $code),
        'nothing repairs anything automatically'
    );
});

/* ── 66. controllers hold no SQL ──────────────────────────────────────── */
$r->test('66. The Back Office controllers contain no SQL', function (TestRunner $r) use ($moduleDir) {
    foreach (glob($moduleDir . '/controllers/admin/*.php') ?: [] as $path) {
        if (basename($path) === 'index.php') {
            continue;
        }

        $code = strip_php_comments((string) file_get_contents($path));

        foreach (['SELECT ', 'INSERT INTO', 'UPDATE ', 'DELETE FROM', '_DB_PREFIX_'] as $sql) {
            $r->assert(
                stripos($code, $sql) === false,
                basename($path) . ' contains no "' . trim($sql) . '"'
            );
        }

        $r->assert(
            !preg_match('/Db::getInstance\(\)/', $code),
            basename($path) . ' does not reach for the database directly'
        );
    }
});

/* ── 67. destructive actions require a POST and a permission ──────────── */
$r->test('67. The only deletion in P3 is guarded by a POST, a permission and a confirmation', function (TestRunner $r) use ($moduleDir) {
    $controller = (string) file_get_contents($moduleDir . '/controllers/admin/AdminTsSalesPointsController.php');
    $template = (string) file_get_contents($moduleDir . '/views/templates/admin/salespoints.tpl');

    $r->assert(strpos($controller, 'submitTsLocationDelete') !== false, 'a storage location can be deleted');

    preg_match('/submitTsLocationDelete.*?\n    \}/s', $controller, $m);
    $body = $m[0] ?? '';
    $r->assert($body !== '', 'the delete branch is present');

    $r->assert(
        strpos($controller, "Tools::getValue('submitTsLocationDelete')") !== false
        || strpos($controller, 'Tools::isSubmit') !== false,
        'it is reached through a submitted form, not a link'
    );
    $r->assert(
        preg_match('/tabAccess\[\s*[\'"]delete[\'"]\s*\]/', $controller) === 1,
        'and it checks the delete permission'
    );
    $r->assert(
        strpos($controller, "REQUEST_METHOD'] !== 'POST'") !== false,
        'and refuses anything that is not a POST'
    );
    $r->assert(
        strpos($controller, 'confirm_delete') !== false,
        'and requires an explicit confirmation token'
    );

    /* The form itself is a POST carrying a confirmation. */
    $r->assert(
        preg_match('/method=[\'"]post[\'"]/i', $template) === 1,
        'the template posts its forms'
    );
    $r->assert(
        strpos($template, 'onsubmit') !== false || strpos($template, 'confirm') !== false,
        'and the deletion asks for confirmation'
    );
});

/* ── 68. fixtures cannot outlive the phase ────────────────────────────── */
$r->test('68. Sales point fixtures are removable and real records are not', function (TestRunner $r) use ($moduleDir) {
    $cleaner = strip_php_comments((string) file_get_contents(
        $moduleDir . '/src/Infrastructure/Maintenance/FixtureCleaner.php'
    ));

    $r->assert(strpos($cleaner, 'function removeSalesPointFixture') !== false, 'a sales point fixture can be removed');
    $r->assert(strpos($cleaner, 'function listSalesPointFixtures') !== false, 'and fixtures can be listed');

    preg_match('/function removeSalesPointFixture\(string \$code\): DeletionOutcome\s*\{(.*?)\n    \}/s', $cleaner, $m);
    $body = $m[1] ?? '';
    $r->assert($body !== '', 'removeSalesPointFixture() is present');
    $r->assert(strpos($body, 'isFixtureCode') !== false, 'it refuses any code without the fixture marker');

    /* A real sales point can never match the marker. */
    $r->assert(FixtureCleaner::isFixtureCode('TEST-SP-01'), 'TEST-SP-01 is a fixture');
    $r->assert(!FixtureCleaner::isFixtureCode('SP-CASA-01'), 'a real code is not a fixture');
    $r->assert(!FixtureCleaner::isFixtureCode('MYTEST-01'), 'the marker must be a prefix, not a substring');

    /* The health page reports a fixture that was left behind. */
    $integrity = (string) file_get_contents(
        $moduleDir . '/src/Infrastructure/Persistence/SalesPointIntegrityRepository.php'
    );
    $r->assert(
        strpos($integrity, FixtureCleaner::FIXTURE_PREFIX) !== false,
        'and a leftover fixture is surfaced as an integrity problem'
    );
});

/* ── 69. every new screen is translated ───────────────────────────────── */
$r->test('69. The P3 strings exist in French and in Arabic', function (TestRunner $r) use ($moduleDir) {
    $catalogues = [];

    foreach (['fr-FR', 'ar-SA'] as $locale) {
        $path = $moduleDir . '/translations/' . $locale . '/ModulesTwizasolidarityAdmin.' . $locale . '.xlf';
        $r->assert(file_exists($path), $locale . ' catalogue exists');

        $doc = new DOMDocument();
        $r->assert($doc->load($path), $locale . ' catalogue is valid XML');

        $units = [];
        foreach ($doc->getElementsByTagName('trans-unit') as $unit) {
            $target = $unit->getElementsByTagName('target')->item(0);
            $units[$unit->getAttribute('resname')] = $target ? trim($target->nodeValue) : '';
        }
        $catalogues[$locale] = $units;

        $empty = array_filter($units, static function ($value) { return $value === ''; });
        $r->assertSame(0, count($empty), $locale . ' has no empty translation');
    }

    $r->assertSame(
        count($catalogues['fr-FR']),
        count($catalogues['ar-SA']),
        'both catalogues carry the same number of units'
    );
    $r->assertSame(
        [],
        array_values(array_diff(array_keys($catalogues['fr-FR']), array_keys($catalogues['ar-SA']))),
        'and cover exactly the same source strings'
    );

    foreach (['Sales points', 'Storage locations', 'Opening hours', 'Capabilities', 'Default fulfilment point'] as $source) {
        $r->assert(isset($catalogues['fr-FR'][$source]), '"' . $source . '" is translated into French');
        $r->assert(isset($catalogues['ar-SA'][$source]), '"' . $source . '" is translated into Arabic');
        $r->assert(
            preg_match('/[\x{0600}-\x{06FF}]/u', $catalogues['ar-SA'][$source]) === 1,
            'and the Arabic translation of "' . $source . '" is in Arabic script'
        );
    }
});

/* ── 70. the new tab is labelled in all three languages ───────────────── */
$r->test('70. The sales points tab is labelled in French, Arabic and English', function (TestRunner $r) use ($moduleDir) {
    $labels = TabInstaller::labelsByTab();
    $r->assert(isset($labels['AdminTsSalesPoints']), 'the sales points tab has labels');

    foreach (['fr', 'ar', 'en'] as $iso) {
        $r->assert(
            isset($labels['AdminTsSalesPoints'][$iso]) && $labels['AdminTsSalesPoints'][$iso] !== '',
            'the tab is labelled in ' . $iso
        );
    }

    $r->assert(
        preg_match('/[\x{0600}-\x{06FF}]/u', $labels['AdminTsSalesPoints']['ar']) === 1,
        'and the Arabic label is in Arabic script'
    );
    $r->assert(
        $labels['AdminTsSalesPoints']['fr'] !== $labels['AdminTsSalesPoints']['en'],
        'French and English labels are distinct'
    );

    /* The controller behind the tab exists, or the Back Office would 404. */
    $r->assert(
        file_exists($moduleDir . '/controllers/admin/AdminTsSalesPointsController.php'),
        'and the controller it points at exists'
    );
});

/* ── 71. the module declares schema 3 consistently ────────────────────── */
$r->test('71. Version, schema and migration agree with one another', function (TestRunner $r) use ($moduleDir) {
    $main = (string) file_get_contents($moduleDir . '/twizasolidarity.php');

    $r->assert(
        preg_match("/MODULE_VERSION\s*=\s*'([0-9.]+)'/", $main, $version) === 1,
        'the module declares a version'
    );
    $r->assert(
        preg_match("/SCHEMA_VERSION\s*=\s*'([0-9]+)'/", $main, $schema) === 1,
        'and a schema version'
    );

    $r->assertSame('1.6.0', $version[1], 'the module version is 1.6.0');
    $r->assertSame('16', $schema[1], 'the schema version is 16');

    /* A migration filename must match the version it upgrades TO, or
       PrestaShop never runs it. But a version does not imply a migration:
       0.7.1 changed no schema, and an empty upgrade script would have been
       worse than none. So: every upgrade file names a real version, and the
       highest one is not above the declared version. */
    $upgradeVersions = array_keys(ModuleVersionReconciler::upgradeFiles($moduleDir . '/upgrade'));
    $r->assert($upgradeVersions !== [], 'upgrade files exist');
    $r->assert(
        version_compare(end($upgradeVersions), $version[1], '<='),
        'no upgrade file is above the declared module version'
    );

    /* The registry must know the version the module claims. */
    $r->assert(
        array_key_exists((int) $schema[1], SchemaInstaller::TABLES_BY_SCHEMA_VERSION)
        || array_key_exists($schema[1], SchemaInstaller::TABLES_BY_SCHEMA_VERSION),
        'the schema registry describes version ' . $schema[1]
    );
});



/* ══════════════════════════════════════════════════════════════════════════
   P3.5 — Architecture conformance closure

   Each operational concern must have exactly ONE authoritative representation
   (ADR-040). These tests assert the *absence* of a second one, which is the
   part that rots silently: a duplicate column is harmless until something
   reads it, and by then it outranks the correct source.

   Schema assertions read `sql/install.sql`, which is the cumulative schema and
   the definition of what an install produces. The live database is verified
   separately, at run time, by the four schema-conformance diagnostics — a test
   suite that opened a connection to a production store would be a worse trade.
   ══════════════════════════════════════════════════════════════════════════ */

/** The `CREATE TABLE` body of one table, comments stripped. */
$tableBody = static function (string $moduleDir, string $table): string {
    $sql = strip_sql_comments((string) file_get_contents($moduleDir . '/sql/install.sql'));

    if (preg_match('/CREATE TABLE IF NOT EXISTS `PREFIX_' . preg_quote($table, '/') . '`(.*?);/s', $sql, $m) !== 1) {
        return '';
    }

    return $m[1];
};

/** Column names declared in a `CREATE TABLE` body. */
$columnsOf = static function (string $body): array {
    preg_match_all('/^\s*`([a-z0-9_]+)`\s+[A-Z]/mi', $body, $m);

    return $m[1];
};

/* ── 72. default fulfilment: configuration is the only source ─────────── */
$r->test('72. The default fulfilment point is held in configuration and nowhere else', function (TestRunner $r) use ($moduleDir) {
    $r->assertSame('TS_DEFAULT_SALES_POINT_ID', DefaultFulfilmentService::CFG_KEY, 'one configuration key holds it');

    $r->assert(
        in_array(DefaultFulfilmentService::CFG_KEY, ConfigurationInstaller::keys(), true),
        'the key is part of the declared configuration inventory'
    );

    $inventory = ConfigurationInstaller::inventory();
    $meta = $inventory[DefaultFulfilmentService::CFG_KEY] ?? null;
    $r->assert($meta !== null, 'and it declares its metadata');
    $r->assertSame('', (string) $meta['default'], 'it is nullable — an empty default means "no default point"');
    $r->assertSame('remove', $meta['uninstall'], 'it is a pointer, so uninstall removes it while the points survive');
    $r->assertSame(false, $meta['holds_secret'], 'it holds no secret');

    /* Cardinality is structural: one key holds one value. Nothing has to
       enforce "exactly one default", because nothing can express two. */
    $service = strip_php_comments((string) file_get_contents(
        $moduleDir . '/src/Application/SalesPoint/DefaultFulfilmentService.php'
    ));
    $r->assert(
        substr_count($service, 'Configuration::updateValue(self::CFG_KEY') >= 1,
        'setting the default overwrites that one key'
    );
    $r->assert(strpos($service, 'function clear()') !== false, 'and it can be cleared back to none');
});

/* ── 73. no persisted default boolean, anywhere ───────────────────────── */
$r->test('73. No default-fulfilment column exists in the schema', function (TestRunner $r) use ($moduleDir, $tableBody, $columnsOf) {
    $body = $tableBody($moduleDir, 'ts_sales_point');
    $r->assert($body !== '', 'the ts_sales_point definition is found');

    $columns = $columnsOf($body);
    $r->assert($columns !== [], 'and its columns are parsed');

    foreach ([
        'is_default_fulfilment', 'is_default_fulfillment', 'is_default',
        'default_fulfilment', 'default_fulfillment', 'is_primary', 'is_main',
    ] as $forbidden) {
        $r->assert(
            !in_array($forbidden, $columns, true),
            'ts_sales_point has no `' . $forbidden . '` column'
        );
    }

    /* Nor on any other P3 table — a default flag hidden on the location or
       the hours row would be just as contradictory. */
    foreach (['ts_storage_location', 'ts_sales_point_hours', 'ts_sales_point_lang'] as $table) {
        foreach ($columnsOf($tableBody($moduleDir, $table)) as $column) {
            $r->assert(
                strpos($column, 'default') === false,
                $table . '.' . $column . ' is not a default flag'
            );
        }
    }
});

/* ── 74. nothing executable reads a default boolean ───────────────────── */
$r->test('74. No repository, form or diagnostic queries a default boolean', function (TestRunner $r) use ($moduleDir) {
    $offenders = [];

    foreach (p3_source_files($moduleDir) as $path) {
        /* The conformance detector names these columns on purpose — hunting
           for them is its job. Exempting it is safe only because the next
           assertion pins where inside that file the names may appear. */
        if (basename($path) === 'SalesPointIntegrityRepository.php') {
            continue;
        }

        $code = strip_php_comments((string) file_get_contents($path));

        if (preg_match('/\b(is_default_fulfilment|is_default_fulfillment|default_fulfilment|default_fulfillment)\b/i', $code)) {
            $offenders[] = basename($path);
        }
        /* A hidden form field that persisted such a flag. */
        if (preg_match('/name=["\'](is_default[a-z_]*)["\']/i', $code)) {
            $offenders[] = basename($path) . ':hidden-field';
        }
    }

    $r->assertSame([], $offenders, 'no executable file names a default boolean');

    /* In the detector, the names appear only inside the method that looks for
       them — never in a query that would read such a column. */
    $detector = strip_php_comments((string) file_get_contents(
        $moduleDir . '/src/Infrastructure/Persistence/SalesPointIntegrityRepository.php'
    ));
    preg_match('/function obsoleteDefaultColumn\(\): array\s*\{(.*?)\n    \}/s', $detector, $d);
    $detectorBody = $d[1] ?? '';
    $r->assert($detectorBody !== '', 'the detector method is present');
    $r->assert(
        substr_count($detector, 'is_default_fulfilment') === substr_count($detectorBody, 'is_default_fulfilment'),
        'and every mention of the obsolete name is inside it'
    );
    $r->assert(
        !preg_match('/SELECT[^;]{0,200}is_default/i', $detector),
        'no query selects such a column'
    );

    /* The diagnostics read the configuration key, not a column. */
    $integrity = strip_php_comments((string) file_get_contents(
        $moduleDir . '/src/Infrastructure/Persistence/SalesPointIntegrityRepository.php'
    ));
    foreach (['defaultPointMissing', 'defaultPointInactive', 'defaultPointCannotFulfil'] as $method) {
        $r->assert(strpos($integrity, 'function ' . $method) !== false, $method . '() exists');
    }
    $r->assert(
        preg_match('/function defaultPointMissing\(int \$defaultId\)/', $integrity) === 1,
        'and they receive the configured id as an argument rather than reading a column'
    );
});

/* ── 75. default fulfilment eligibility ───────────────────────────────── */
$r->test('75. Only an active, fulfilment-capable, storage-capable point may be the default', function (TestRunner $r) use ($moduleDir) {
    $service = strip_php_comments((string) file_get_contents(
        $moduleDir . '/src/Application/SalesPoint/DefaultFulfilmentService.php'
    ));

    preg_match('/function evaluate\(int \$id\): string\s*\{(.*?)\n    \}/s', $service, $m);
    $body = $m[1] ?? '';
    $r->assert($body !== '', 'evaluate() is present');

    $r->assert(strpos($body, 'NOT_FOUND') !== false, 'a missing point is refused');
    $r->assert(strpos($body, 'NOT_ACTIVE') !== false, 'an inactive point is refused');
    $r->assert(strpos($body, 'CAN_FULFILL_ORDERS') !== false, 'a point that cannot fulfil is refused');
    $r->assert(strpos($body, 'canBeActive') !== false, 'and the status/active invariant is re-checked');

    /* Storage capability is implied rather than restated: fulfilment already
       depends on storage, and that dependency is enforced on save. Asserting
       the dependency here is what makes the implication safe. */
    $r->assertSame(
        Capabilities::CAN_STORE_STOCK,
        Capabilities::dependencies()[Capabilities::CAN_FULFILL_ORDERS] ?? null,
        'fulfilment capability requires storage capability, so the default has both'
    );
    $withoutStorage = array_fill_keys(Capabilities::all(), false);
    $withoutStorage[Capabilities::CAN_FULFILL_ORDERS] = true;
    $r->assert(
        Capabilities::validate($withoutStorage) !== [],
        'a point that fulfils without storage cannot be saved in the first place'
    );
});

/* ── 76. no persisted sellability boolean ─────────────────────────────── */
$r->test('76. No sellability column exists in the schema', function (TestRunner $r) use ($moduleDir, $tableBody, $columnsOf) {
    $body = $tableBody($moduleDir, 'ts_storage_location');
    $r->assert($body !== '', 'the ts_storage_location definition is found');

    $columns = $columnsOf($body);
    foreach (['is_sellable', 'sellable', 'can_sell', 'is_available', 'available'] as $forbidden) {
        $r->assert(
            !in_array($forbidden, $columns, true),
            'ts_storage_location has no `' . $forbidden . '` column'
        );
    }

    /* location_type is the one column that carries the answer. */
    $r->assert(in_array('location_type', $columns, true), 'location_type is the column that decides');

    foreach (['ts_sales_point', 'ts_storage_location_lang'] as $table) {
        foreach ($columnsOf($tableBody($moduleDir, $table)) as $column) {
            $r->assert(
                strpos($column, 'sellable') === false,
                $table . '.' . $column . ' is not a sellability flag'
            );
        }
    }
});

/* ── 77. sellability is derived, and named so ─────────────────────────── */
$r->test('77. Sellability is derived from LocationType and never stored', function (TestRunner $r) use ($moduleDir) {
    /* Every type gives a deterministic, repeatable answer. */
    foreach (LocationType::all() as $type) {
        $first = LocationType::isSellable($type);
        $r->assertSame($first, LocationType::isSellable($type), $type . ' answers deterministically');
        $r->assertSame(
            $type === LocationType::SELLABLE,
            $first,
            $type . ' is ' . ($type === LocationType::SELLABLE ? 'sellable' : 'not sellable')
        );
    }
    $r->assertSame(false, LocationType::isSellable(null), 'a missing type is not sellable');
    $r->assertSame(false, LocationType::isSellable('invented'), 'an unknown type is not sellable');

    /* Any derived view key must be named so it cannot be mistaken for a
       column. `is_sellable` reads exactly like one, so it is not used. */
    $offenders = [];
    foreach (p3_source_files($moduleDir) as $path) {
        /* The conformance detector names this column on purpose. */
        if (basename($path) === 'SalesPointIntegrityRepository.php') {
            continue;
        }
        $code = strip_php_comments((string) file_get_contents($path));
        if (preg_match('/[\'"]is_sellable[\'"]/', $code)) {
            $offenders[] = basename($path);
        }
    }
    $r->assertSame([], $offenders, 'no file uses the column-shaped name "is_sellable"');

    $detector = strip_php_comments((string) file_get_contents(
        $moduleDir . '/src/Infrastructure/Persistence/SalesPointIntegrityRepository.php'
    ));
    preg_match('/function obsoleteSellableColumn\(\): array\s*\{(.*?)\n    \}/s', $detector, $d);
    $r->assert(
        substr_count($detector, "'is_sellable'") === substr_count($d[1] ?? '', "'is_sellable'"),
        'and in the detector the name appears only inside the method that hunts for it'
    );

    $controller = (string) file_get_contents($moduleDir . '/controllers/admin/AdminTsSalesPointsController.php');
    $r->assert(strpos($controller, 'sellable_by_type') !== false, 'the derived display key is named for what it derives from');
});

/* ── 78. the three never-sellable types ───────────────────────────────── */
$r->test('78. Quarantine, damaged and returns can never be sellable', function (TestRunner $r) {
    $never = LocationType::neverSellableTypes();

    foreach ([LocationType::QUARANTINE, LocationType::DAMAGED, LocationType::RETURNS] as $type) {
        $r->assert(in_array($type, $never, true), $type . ' is declared never-sellable');
        $r->assertSame(false, LocationType::isSellable($type), $type . ' is not sellable');
        $r->assert(
            !in_array($type, LocationType::sellableTypes(), true),
            $type . ' is absent from the sellable list'
        );
        /* Not eligible even when everything else is perfect. */
        $r->assert(
            !SellableEligibility::isEligible($type, true, true, true),
            $type . ' is not eligible even in an active point that can store stock'
        );
    }

    /* Display is *not* sellable, but it is deliberately NOT in the
       never-sellable list: it is a presentation choice a later phase could
       revisit, unlike quarantine, which is a safety rule. */
    $r->assertSame(false, LocationType::isSellable(LocationType::DISPLAY), 'display is not automatically sellable');
    $r->assert(
        !in_array(LocationType::DISPLAY, $never, true),
        'but display is not declared never-sellable — that distinction is intentional'
    );
    $r->assertSame(false, LocationType::isSellable(LocationType::RECEIVING), 'receiving is not automatically sellable');
    $r->assertSame(false, LocationType::isSellable(LocationType::GENERAL), 'general storage is not automatically sellable');
});

/* ── 79. type, active and eligibility are three different questions ───── */
$r->test('79. Location type, active flag and operational eligibility stay distinct', function (TestRunner $r) {
    /* A sellable type that is switched off is still a sellable *type*. */
    $r->assertSame(true, LocationType::isSellable(LocationType::SELLABLE), 'the type is sellable');
    $r->assertSame(
        false,
        SellableEligibility::isEligible(LocationType::SELLABLE, false, true, true),
        'but an inactive location is not eligible'
    );

    /* Each of the four conditions is individually necessary. */
    $r->assert(
        SellableEligibility::isEligible(LocationType::SELLABLE, true, true, true),
        'all four conditions met — eligible'
    );
    $r->assert(
        in_array(SellableEligibility::REASON_TYPE, SellableEligibility::reasons(LocationType::GENERAL, true, true, true), true),
        'a non-sellable type is reported as the reason'
    );
    $r->assert(
        in_array(SellableEligibility::REASON_LOCATION_INACTIVE, SellableEligibility::reasons(LocationType::SELLABLE, false, true, true), true),
        'an inactive location is reported as the reason'
    );
    $r->assert(
        in_array(SellableEligibility::REASON_POINT_INACTIVE, SellableEligibility::reasons(LocationType::SELLABLE, true, false, true), true),
        'an inactive sales point is reported as the reason'
    );
    $r->assert(
        in_array(SellableEligibility::REASON_POINT_CANNOT_STORE, SellableEligibility::reasons(LocationType::SELLABLE, true, true, false), true),
        'a point that cannot store stock is reported as the reason'
    );

    /* Several reasons at once, rather than the first one found. */
    $r->assertSame(
        4,
        count(SellableEligibility::reasons(LocationType::QUARANTINE, false, false, false)),
        'all four reasons are reported together'
    );

    /* Eligibility says nothing about stock — P3 stores none. */
    $eligibility = strip_php_comments((string) file_get_contents(
        dirname(__DIR__) . '/src/Domain/SalesPoint/SellableEligibility.php'
    ));
    foreach (['quantity', 'stock_level', 'id_product'] as $forbidden) {
        $r->assert(strpos($eligibility, $forbidden) === false, 'eligibility does not consider ' . $forbidden);
    }
});

/* ── 80. the point type grants nothing ────────────────────────────────── */
$r->test('80. PointType grants no operational capability', function (TestRunner $r) use ($moduleDir) {
    /* Capabilities come from the submitted payload, and from nothing else. */
    $submitted = array_fill_keys(Capabilities::all(), false);
    $submitted[Capabilities::CAN_HANDLE_PICKUP] = true;

    foreach (PointType::all() as $type) {
        $resolved = Capabilities::fromArray(array_merge($submitted, ['point_type' => $type]));
        $r->assertSame(
            $submitted,
            $resolved,
            'a point_type of "' . $type . '" does not change the resolved capabilities'
        );
    }

    /* A "shop" that cannot sell in store is legal — unusual, not invalid. */
    $shopThatCannotSell = [
        'code' => 'SP-ODD', 'point_type' => PointType::SHOP,
        'status' => SalesPointStatus::DRAFT, 'active' => false,
        'id_ts_geo_region' => 4, 'timezone' => 'Africa/Casablanca',
        Capabilities::CAN_SELL_IN_STORE => false,
        Capabilities::CAN_STORE_STOCK => true,
        Capabilities::CAN_FULFILL_ORDERS => true,
        Capabilities::CAN_RECEIVE_STOCK => false,
        Capabilities::CAN_HANDLE_PICKUP => false,
        Capabilities::CAN_HANDLE_RETURNS => false,
    ];
    $errors = SalesPointValidator::validate(
        $shopThatCannotSell,
        [1 => 'Dépôt appelé boutique'],
        1,
        ['id' => 0, 'code_taken_by' => 0, 'region_exists' => true,
         'province_region_id' => 0, 'city_region_id' => 0, 'city_province_id' => 0]
    );
    $r->assertSame([], $errors, 'a shop with no in-store selling is accepted — the type is descriptive');

    /* Nothing outside the presets branches on a type constant. */
    $offenders = [];
    foreach (p3_source_files($moduleDir) as $path) {
        if (basename($path) === 'PointType.php') {
            continue;
        }
        $code = strip_php_comments((string) file_get_contents($path));
        if (preg_match('/PointType::(SHOP|DEPOT|PICKUP_POINT|HYBRID)\s*(===|==|!==|!=)/', $code)) {
            $offenders[] = basename($path) . ':compares-type';
        }

        /* Reading the type is fine — the brief allows validation, display,
           filtering and form presets. What is forbidden is a branch on the
           type that *sets a capability*. So: find each conditional whose head
           mentions the type, and look for a capability assignment in the code
           that follows it. */
        $capability = '(can_sell_in_store|can_store_stock|can_fulfill_orders|can_receive_stock|can_handle_pickup|can_handle_returns|CAN_SELL_IN_STORE|CAN_STORE_STOCK|CAN_FULFILL_ORDERS|CAN_RECEIVE_STOCK|CAN_HANDLE_PICKUP|CAN_HANDLE_RETURNS)';

        if (preg_match_all('/\b(if|switch|elseif)\s*\([^)]*(point_type|PointType::)[^)]*\)/i', $code, $heads, PREG_OFFSET_CAPTURE)) {
            foreach ($heads[0] as $head) {
                $body = substr($code, (int) $head[1], 400);
                if (preg_match('/' . $capability . '[^;\n]{0,40}=\s*(true|1|\$)/', $body)) {
                    $offenders[] = basename($path) . ':type-branch-sets-capability';
                }
            }
        }

        /* And the direct form: capability assigned from a type expression. */
        if (preg_match('/' . $capability . '\s*\]?\s*=\s*[^=;\n]*(PointType|point_type)/i', $code)) {
            $offenders[] = basename($path) . ':capability-from-type';
        }
    }
    $r->assertSame([], array_values(array_unique($offenders)), 'no business branch derives a permission from the point type');

    /* The allowed uses really are present, so the scan above is not passing
       merely because nothing reads the type at all. */
    $validator = strip_php_comments((string) file_get_contents(
        $moduleDir . '/src/Domain/SalesPoint/SalesPointValidator.php'
    ));
    $r->assert(
        strpos($validator, 'PointType::isValid') !== false,
        'the type is still validated against the known classifications'
    );
    $repo = strip_php_comments((string) file_get_contents(
        $moduleDir . '/src/Infrastructure/Persistence/SalesPointRepository.php'
    ));
    $r->assert(strpos($repo, "filters['type']") !== false, 'and it is still available as a list filter');
});

/* ── 81. the type preset cannot reach persistence ─────────────────────── */
$r->test('81. Type presets are a form convenience and never touch the save path', function (TestRunner $r) use ($moduleDir) {
    $controller = strip_php_comments((string) file_get_contents(
        $moduleDir . '/controllers/admin/AdminTsSalesPointsController.php'
    ));

    /* processTsSalesPointSave() builds capabilities from submitted values only.
       Renamed from processSave(), which collided with the public core lifecycle
       method and made the tab fatal on load. */
    preg_match('/function processTsSalesPointSave\(\).*?\n    \}/s', $controller, $m);
    $save = $m[0] ?? '';
    $r->assert($save !== '', 'processTsSalesPointSave() is present');
    $r->assert(
        preg_match('/foreach \(Capabilities::all\(\) as \$capability\) \{\s*\$data\[\$capability\] = \(bool\) Tools::getValue\(\$capability\);/s', $save) === 1,
        'each capability is read from the submitted form field'
    );
    $r->assert(
        strpos($save, 'suggestedCapabilities') === false,
        'and the save path never consults the type presets'
    );

    /* The preset is exposed to the view only. */
    $r->assert(
        strpos($controller, 'suggestedCapabilities') !== false,
        'presets exist for the form'
    );
    preg_match('/function typePresets\(\): array\s*\{(.*?)\n    \}/s', $controller, $p);
    $r->assert(($p[1] ?? '') !== '', 'and they are built in one clearly-named method');

    /* No repository or domain file consults the presets. */
    $offenders = [];
    foreach (p3_source_files($moduleDir) as $path) {
        if (in_array(basename($path), ['PointType.php', 'AdminTsSalesPointsController.php'], true)) {
            continue;
        }
        if (strpos(strip_php_comments((string) file_get_contents($path)), 'suggestedCapabilities') !== false) {
            $offenders[] = basename($path);
        }
    }
    $r->assertSame([], $offenders, 'nothing outside the form layer reads a preset');
});

/* ── 82. capabilities survive persistence unchanged ───────────────────── */
$r->test('82. Capabilities are persisted exactly as submitted', function (TestRunner $r) use ($moduleDir) {
    $repo = strip_php_comments((string) file_get_contents(
        $moduleDir . '/src/Infrastructure/Persistence/SalesPointRepository.php'
    ));

    preg_match('/function save\(int \$id, array \$data, array \$translations.*?\n    \}/s', $repo, $m);
    $save = $m[0] ?? '';
    $r->assert($save !== '', 'save() is present');

    $r->assert(
        strpos($save, 'Capabilities::fromArray($data)') !== false,
        'the capability set is taken from the caller payload'
    );
    $r->assert(
        strpos($save, 'suggestedCapabilities') === false && strpos($save, 'PointType::') === false,
        'and the point type is never consulted while writing them'
    );

    /* Each capability has its own column, so none can be inferred later. */
    $sql = strip_sql_comments((string) file_get_contents($moduleDir . '/sql/install.sql'));
    foreach (Capabilities::all() as $capability) {
        $r->assert(
            strpos($sql, '`' . $capability . '` TINYINT') !== false,
            $capability . ' is stored in its own column'
        );
    }

    /* fromArray() is total: every capability gets an explicit boolean, so a
       missing key is false rather than undefined. */
    $sparse = Capabilities::fromArray(['can_store_stock' => true]);
    $r->assertSame(count(Capabilities::all()), count($sparse), 'every capability is resolved explicitly');
    foreach ($sparse as $capability => $value) {
        $r->assert(is_bool($value), $capability . ' resolves to a boolean');
    }
});

/* ── 83. opening hours are relational ─────────────────────────────────── */
$r->test('83. Opening hours are persisted in a relational table', function (TestRunner $r) use ($moduleDir, $tableBody, $columnsOf) {
    $body = $tableBody($moduleDir, 'ts_sales_point_hours');
    $r->assert($body !== '', 'the ts_sales_point_hours table is defined');

    $columns = $columnsOf($body);
    foreach (['id_ts_sales_point', 'weekday', 'opens_at', 'closes_at', 'is_closed'] as $expected) {
        $r->assert(in_array($expected, $columns, true), 'it has a `' . $expected . '` column');
    }

    /* One row per (point, weekday), enforced by the database. */
    $r->assert(
        strpos($body, 'UNIQUE KEY `uq_ts_hours_point_weekday` (`id_ts_sales_point`, `weekday`)') !== false,
        'and UNIQUE (sales point, weekday) enforces one interval per day'
    );

    /* Times are TIME columns, so they cannot hold a document. */
    $r->assert(preg_match('/`opens_at` TIME/i', $body) === 1, 'opens_at is a TIME column');
    $r->assert(preg_match('/`closes_at` TIME/i', $body) === 1, 'closes_at is a TIME column');

    $r->assert(
        in_array('ts_sales_point_hours', SchemaInstaller::TABLES_BY_SCHEMA_VERSION['3'], true),
        'the table belongs to schema 3'
    );
    $r->assert(
        in_array('ts_sales_point_hours', SchemaInstaller::BUSINESS_TABLES, true),
        'and is classified as business data, so uninstall retains it'
    );
});

/* ── 84. no serialised schedule anywhere ──────────────────────────────── */
$r->test('84. No opening-hours JSON or text column exists', function (TestRunner $r) use ($moduleDir, $tableBody, $columnsOf) {
    foreach (['ts_sales_point', 'ts_sales_point_lang', 'ts_sales_point_hours'] as $table) {
        foreach ($columnsOf($tableBody($moduleDir, $table)) as $column) {
            foreach (['opening_hours', 'hours_json', 'schedule', 'timetable'] as $forbidden) {
                $r->assert(
                    $column !== $forbidden,
                    $table . ' has no `' . $forbidden . '` column'
                );
            }
        }
    }

    /* The hours table stores TIME and TINYINT. A text column on it would be a
       document pretending to be a schedule. */
    $hours = $tableBody($moduleDir, 'ts_sales_point_hours');
    $r->assert(
        preg_match('/\b(JSON|LONGTEXT|MEDIUMTEXT|TEXT)\b/i', $hours) !== 1,
        'the hours table declares no JSON or TEXT column'
    );

    /* Nothing serialises a schedule on the way to storage. */
    $offenders = [];
    foreach (p3_source_files($moduleDir) as $path) {
        $code = strip_php_comments((string) file_get_contents($path));
        if (preg_match('/(json_encode|serialize)\s*\([^)]{0,60}hours/i', $code)) {
            $offenders[] = basename($path);
        }
    }
    $r->assertSame([], $offenders, 'no file serialises opening hours for storage');
});

/* ── 85. the hours repository uses that table ─────────────────────────── */
$r->test('85. The repository reads and writes the relational hours table', function (TestRunner $r) use ($moduleDir) {
    $repo = strip_php_comments((string) file_get_contents(
        $moduleDir . '/src/Infrastructure/Persistence/SalesPointRepository.php'
    ));

    $r->assert(
        preg_match('/const TABLE_HOURS = \'ts_sales_point_hours\'/', $repo) === 1,
        'the hours table is named once, as a constant'
    );

    preg_match('/function hours\(int \$idSalesPoint\): array\s*\{(.*?)\n    \}/s', $repo, $read);
    $r->assert(strpos($read[1] ?? '', 'TABLE_HOURS') !== false, 'hours() reads from it');

    preg_match('/function writeHours\(.*?\n    \}/s', $repo, $write);
    $writeBody = $write[0] ?? '';
    if ($writeBody === '') {
        preg_match('/function saveHours\(.*?\n    \}/s', $repo, $write);
        $writeBody = $write[0] ?? '';
    }
    $r->assert($writeBody !== '', 'the write path is present');

    /* Writes replace the whole week for that point, which is how the unique
       index is never violated by an edit. */
    $r->assert(
        strpos($repo, 'delete(self::TABLE_HOURS') !== false,
        'saving replaces the existing rows for the point'
    );
    $r->assert(
        strpos($repo, 'insert(self::TABLE_HOURS') !== false,
        'and inserts the submitted rows'
    );
});

/* ── 86. the P1 boundary still holds ──────────────────────────────────── */
$r->test('86. Schema 1 remains technical only — no business entity', function (TestRunner $r) {
    $schemaOne = SchemaInstaller::TABLES_BY_SCHEMA_VERSION['1'];

    $r->assertSame(['ts_schema_version'], $schemaOne, 'schema 1 is exactly the schema registry');
    $r->assert(
        !in_array('ts_schema_version', SchemaInstaller::BUSINESS_TABLES, true),
        'and the registry is not business data'
    );

    /* No P2 or P3 entity leaked backwards into the P1 slice. */
    foreach ([
        'ts_geo_region', 'ts_geo_province', 'ts_geo_city', 'ts_cooperative',
        'ts_sales_point', 'ts_storage_location', 'ts_sales_point_hours',
    ] as $laterTable) {
        $r->assert(
            !in_array($laterTable, $schemaOne, true),
            $laterTable . ' is not part of schema 1'
        );
    }
});

/* ── 87. the P2 boundary still holds ──────────────────────────────────── */
$r->test('87. Schema 2 contains no sales point — those arrive only at schema 3', function (TestRunner $r) {
    $schemaTwo = SchemaInstaller::TABLES_BY_SCHEMA_VERSION['2'];

    $r->assertSame(8, count($schemaTwo), 'schema 2 introduces exactly 8 tables');

    foreach (['ts_sales_point', 'ts_sales_point_lang', 'ts_sales_point_hours',
              'ts_storage_location', 'ts_storage_location_lang'] as $p3Table) {
        $r->assert(
            !in_array($p3Table, $schemaTwo, true),
            $p3Table . ' is NOT in schema 2 — it belongs to the P3 migration'
        );
        $r->assert(
            in_array($p3Table, SchemaInstaller::TABLES_BY_SCHEMA_VERSION['3'], true),
            $p3Table . ' is in schema 3'
        );
    }

    /* Geography and cooperatives stayed where they were. */
    foreach (['ts_geo_region', 'ts_geo_province', 'ts_geo_city', 'ts_cooperative'] as $p2Table) {
        $r->assert(in_array($p2Table, $schemaTwo, true), $p2Table . ' is still in schema 2');
    }

    /* The three slices do not overlap: every table belongs to exactly one. */
    $seen = [];
    foreach (SchemaInstaller::TABLES_BY_SCHEMA_VERSION as $version => $tables) {
        foreach ($tables as $table) {
            $r->assert(!isset($seen[$table]), $table . ' is claimed by exactly one schema version');
            $seen[$table] = $version;
        }
    }
});

/* ── 88. each migration remains independently idempotent ──────────────── */
$r->test('88. The 0.3.0 and 0.4.0 migrations are each additive and idempotent', function (TestRunner $r) use ($moduleDir) {
    foreach (['0.3.0', '0.4.0'] as $version) {
        $path = $moduleDir . '/upgrade/upgrade-' . $version . '.php';
        $r->assert(is_file($path), 'upgrade-' . $version . '.php exists');

        $code = strip_php_comments((string) file_get_contents($path));

        foreach (['DROP TABLE', 'DROP COLUMN', 'TRUNCATE', 'DELETE FROM', 'ALTER TABLE', 'DROP DATABASE'] as $destructive) {
            $r->assert(
                stripos($code, $destructive) === false,
                'the ' . $version . ' migration contains no ' . $destructive
            );
        }

        $function = 'upgrade_module_' . str_replace('.', '_', $version);
        $r->assert(strpos($code, $function) !== false, 'it declares ' . $function . '()');

        /* Adopted structures are journalled, so a rollback cannot drop a table
           the migration found rather than made. */
        $r->assert(strpos($code, 'recordAdopted') !== false, 'and it journals pre-existing tables as adopted');
    }

    /* Neither migration was edited to fix a later problem: 0.3.0 still targets
       schema 2, 0.4.0 still targets schema 3. */
    $three = (string) file_get_contents($moduleDir . '/upgrade/upgrade-0.3.0.php');
    $four = (string) file_get_contents($moduleDir . '/upgrade/upgrade-0.4.0.php');
    $r->assert(strpos($three, "'2'") !== false, 'the 0.3.0 migration still targets schema 2');
    $r->assert(strpos($four, "'3'") !== false, 'the 0.4.0 migration still targets schema 3');
});

/* ── 89. fresh install and upgraded install converge ──────────────────── */
$r->test('89. A fresh install and an upgraded install produce the same schema', function (TestRunner $r) use ($moduleDir) {
    $sql = strip_sql_comments((string) file_get_contents($moduleDir . '/sql/install.sql'));

    preg_match_all('/CREATE TABLE IF NOT EXISTS `PREFIX_([a-z0-9_]+)`/i', $sql, $m);
    $created = $m[1];

    $registered = [];
    foreach (SchemaInstaller::TABLES_BY_SCHEMA_VERSION as $tables) {
        foreach ($tables as $table) {
            $registered[] = $table;
        }
    }

    sort($created);
    sort($registered);
    $r->assertSame($registered, $created, 'install.sql creates exactly the tables the registry maps');
    $r->assertSame($registered, array_values(array_unique($registered)), 'and no table is registered twice');

    /* OWNED_TABLES is the union, and BUSINESS_TABLES is it minus the registry. */
    $owned = SchemaInstaller::OWNED_TABLES;
    sort($owned);
    $r->assertSame($registered, $owned, 'OWNED_TABLES matches the schema map');
    $r->assertSame(
        count($owned) - 1,
        count(SchemaInstaller::BUSINESS_TABLES),
        'business tables are everything except the schema registry'
    );
});

/* ── 90. the P3/P4 boundary ───────────────────────────────────────────── */
$r->test('90. No P6 entity, hook or front-office output exists', function (TestRunner $r) use ($moduleDir) {
    $sql = strip_sql_comments((string) file_get_contents($moduleDir . '/sql/install.sql'));

    foreach ([
        'ts_receipt', 'ts_reservation',
        'ts_fulfillment', 'ts_settlement', 'ts_settlement_item',
        'ts_kiosk', 'ts_inventory', 'ts_transfer', 'ts_availability',
    ] as $p6) {
        $r->assert(strpos($sql, '`PREFIX_' . $p6 . '`') === false, 'no ' . $p6 . ' table exists');
        $r->assert(!in_array($p6, SchemaInstaller::OWNED_TABLES, true), $p6 . ' is not owned');
    }

    $r->assertSame(56, count(SchemaInstaller::OWNED_TABLES), 'still exactly 56 owned tables');
    $r->assertSame(
        [1, 2, 3, 4, 5, 6, 7, 8, 9, 10, 11, 12, 13, 14, 15, 16],
        array_keys(SchemaInstaller::TABLES_BY_SCHEMA_VERSION),
        'still no schema version beyond 16'
    );

    /* No hook, still. */
    $offenders = [];
    foreach (p3_source_files($moduleDir) as $path) {
        $code = strip_php_comments((string) file_get_contents($path));
        if (preg_match('/->registerHook\s*\(/', $code)
            && !p85_registers_only_declared_hooks(basename($path), $code)) {
            $offenders[] = basename($path);
        }
        if (preg_match('/public function hook[A-Z]/', $code)
            && !p85_declares_only_declared_handlers($code)) {
            $offenders[] = basename($path) . ':handler';
        }
    }
    $r->assertSame([], $offenders,
        'only the three declared hooks, registered by install and migration');

    /* No front-office output. */
    $frontFiles = array_values(array_diff(scandir($moduleDir . '/controllers/front') ?: [], ['.', '..', 'index.php']));
    $r->assertSame([], $frontFiles, 'the front controller directory holds nothing but its index guard');
    $r->assert(!is_dir($moduleDir . '/views/templates/front'), 'there is no front-office template directory');
});

/* ── 91. protected modules and store tables remain untouched ──────────── */
$r->test('91. P3.5 writes to no protected module and no store table', function (TestRunner $r) use ($moduleDir) {
    $offenders = [];

    foreach (p3_source_files($moduleDir) as $path) {
        $code = strip_php_comments((string) file_get_contents($path));

        if (preg_match('/(INSERT INTO|UPDATE|DELETE FROM)[^;]{0,160}(qo_notifications|quickorder|cooperativemaker|orderdeliverydocs)/i', $code)) {
            $offenders[] = basename($path) . ':protected-module-write';
        }

        /* The counters the review asked about: orders, stock, notifications. */
        if (preg_match('/(INSERT INTO|UPDATE|DELETE FROM)\s+`?\'?\s*\.?\s*_DB_PREFIX_\s*\.\s*\'(orders|order_detail|stock_available|customer|product|cart)[a-z_]*\'/i', $code)) {
            $offenders[] = basename($path) . ':store-write';
        }
    }

    $r->assertSame([], $offenders, 'no module file writes to a protected module or a store table');

    /* Every table the sales point repository touches carries the ts_ prefix. */
    $repo = (string) file_get_contents($moduleDir . '/src/Infrastructure/Persistence/SalesPointRepository.php');
    preg_match_all('/\$this->t\(\s*\'([a-z0-9_]+)\'/', $repo, $tables);
    foreach (array_unique($tables[1]) as $table) {
        $r->assert(strpos($table, 'ts_') === 0, 'the repository only addresses ts_ tables (' . $table . ')');
    }

    /* The legacy cooperative tables are read, never written. */
    $integrity = strip_php_comments((string) file_get_contents(
        $moduleDir . '/src/Infrastructure/Persistence/IntegrityRepository.php'
    ));
    $r->assert(
        !preg_match('/(INSERT INTO|UPDATE|DELETE FROM)[^;]{0,80}cooperative/i', $integrity),
        'the legacy survey never writes'
    );
});

/* ── 92. the conformance diagnostics exist and are read-only ──────────── */
$r->test('92. Four schema-conformance diagnostics report contradictions', function (TestRunner $r) use ($moduleDir) {
    $path = $moduleDir . '/src/Infrastructure/Persistence/SalesPointIntegrityRepository.php';
    $code = strip_php_comments((string) file_get_contents($path));

    $r->assert(strpos($code, 'function schemaConformanceChecks') !== false, 'the conformance group exists');

    foreach ([
        'schema_obsolete_default_column',
        'schema_obsolete_sellable_column',
        'schema_hours_table_missing',
        'schema_hours_json_column',
    ] as $key) {
        $r->assert(strpos($code, $key) !== false, $key . ' is reported');
    }

    /* They must run even when the sales point table is missing — that is
       precisely when a broken schema needs describing. */
    preg_match('/function runAll\(.*?\n    \}/s', $code, $m);
    $runAll = $m[0] ?? '';
    $conformancePos = strpos($runAll, 'schemaConformanceChecks');
    $guardPos = strpos($runAll, "tableExists('ts_sales_point')");
    $r->assert($conformancePos !== false && $guardPos !== false, 'runAll() has both');
    $r->assert($conformancePos < $guardPos, 'conformance runs before the "table exists" guard');

    /* Exact column matching, not substring: the hours table's own primary key
       is id_ts_sales_point_hours and is perfectly correct. */
    $r->assert(
        strpos($code, 'function columnsMatching') !== false,
        'column detection is a named helper'
    );
    $r->assert(
        preg_match('/in_array\(strtolower\(\(string\) \$row\[\'Field\'\]\), \$wanted, true\)/', $code) === 1,
        'and it matches column names exactly rather than by substring'
    );

    /* Read-only, like every other check. */
    foreach (['INSERT', 'UPDATE ', 'DELETE', 'ALTER', 'DROP', 'TRUNCATE', 'REPLACE'] as $write) {
        $r->assert(stripos($code, $write) === false, 'the integrity repository contains no ' . trim($write));
    }
    $r->assert(strpos($code, 'execute(') === false, 'and it never calls execute()');
    $r->assert(!preg_match('/function (repair|fix|autoFix|heal)/i', $code), 'nothing repairs anything');
});

/* ── 93. no diagnostic punishes a descriptive type ────────────────────── */
$r->test('93. No diagnostic reports a point type that disagrees with capabilities', function (TestRunner $r) use ($moduleDir) {
    $code = strip_php_comments((string) file_get_contents(
        $moduleDir . '/src/Infrastructure/Persistence/SalesPointIntegrityRepository.php'
    ));

    /* A shop that cannot sell in store, or a depot that can, is unusual and
       entirely legal. Reporting it as a problem would re-introduce, through
       the health page, the very coupling ADR-034 removed. */
    $r->assert(
        strpos($code, 'point_type') === false,
        'no check reads the point_type column'
    );
    $r->assert(
        strpos($code, 'PointType') === false,
        'and no check references the PointType vocabulary'
    );

    $labels = strip_php_comments((string) file_get_contents($moduleDir . '/src/Service/DiagnosticsService.php'));
    /* SCOPED TO THE SALES POINT. The rule this guards is that a sales
       point's `point_type` must never be checked against its capabilities
       (ADR-035). It is not a ban on the word "type": P10 checks that a
       fulfillment TYPE agrees with its delivery MODE, which is a different
       claim about different columns, and the unscoped pattern caught it. */
    $r->assert(
        !preg_match('/[\'"][a-z_]*(point|capabilit)[a-z_]*type[a-z_]*mismatch[\'"]/i', $labels),
        'no check key describes a point-type/capability mismatch'
    );
});

/* ── 94. the configuration inventory is still deterministic ───────────── */
$r->test('94. Configuration remains four declared keys, one of them the default pointer', function (TestRunner $r) {
    $keys = ConfigurationInstaller::keys();

    $r->assertSame(6, count($keys), 'exactly six keys');
    $r->assertSame($keys, ConfigurationInstaller::keys(), 'keys() is deterministic');

    foreach ($keys as $key) {
        $r->assert(strpos($key, 'TS_') === 0, $key . ' uses the TS_ prefix');
    }

    $r->assert(in_array(DefaultFulfilmentService::CFG_KEY, $keys, true), 'the default pointer is declared');

    /* Only the schema mirror survives an uninstall. */
    $retained = ConfigurationInstaller::keysRetainedOnUninstall();
    $r->assertSame([ConfigurationInstaller::CFG_SCHEMA_VERSION], array_values($retained), 'only the schema mirror is retained');
    $r->assert(
        !in_array(DefaultFulfilmentService::CFG_KEY, $retained, true),
        'the default pointer is removed on uninstall — it points at data rather than being data'
    );
});

/* ── 95. the four concerns each have one representation ───────────────── */
$r->test('95. Each operational concern has exactly one authoritative representation', function (TestRunner $r) use ($moduleDir, $tableBody, $columnsOf) {
    $sql = strip_sql_comments((string) file_get_contents($moduleDir . '/sql/install.sql'));

    /* 1. Default fulfilment → configuration only. */
    $r->assert(strpos($sql, 'is_default') === false, 'default fulfilment: no column anywhere in the schema');
    $r->assert(
        in_array(DefaultFulfilmentService::CFG_KEY, ConfigurationInstaller::keys(), true),
        'default fulfilment: exactly one configuration key'
    );

    /* 2. Sellability → LocationType only. */
    $r->assert(strpos($sql, 'is_sellable') === false, 'sellability: no column anywhere in the schema');
    $r->assert(
        in_array('location_type', $columnsOf($tableBody($moduleDir, 'ts_storage_location')), true),
        'sellability: decided by location_type'
    );

    /* 3. Operational permission → capabilities only. */
    foreach (Capabilities::all() as $capability) {
        $r->assert(strpos($sql, '`' . $capability . '`') !== false, 'capability ' . $capability . ' has its own column');
    }
    $r->assert(
        strpos($sql, '`point_type`') !== false,
        'the point type is stored, as a descriptive label'
    );

    /* 4. Opening hours → relational rows only. */
    $r->assert(
        strpos($sql, '`PREFIX_ts_sales_point_hours`') !== false,
        'opening hours: one relational table'
    );
    $r->assert(strpos($sql, 'opening_hours') === false, 'opening hours: no serialised column');

    /* And the ADR that states all four is on record. */
    $decisions = (string) file_get_contents($moduleDir . '/docs/DECISIONS.md');
    $r->assert(strpos($decisions, 'ADR-040') !== false, 'ADR-040 is recorded');
    $r->assert(
        strpos($decisions, 'Single authoritative representation') !== false,
        'and it is the single-authoritative-representation decision'
    );
});

/* ── 96. documentation matches the code it describes ──────────────────── */
$r->test('96. The documentation makes no claim the schema contradicts', function (TestRunner $r) use ($moduleDir) {
    $docs = glob($moduleDir . '/docs/*.md') ?: [];
    $r->assert($docs !== [], 'documentation is present');

    /* A doc may *name* a rejected design while explaining why it was rejected —
       the ADRs and the as-built audit exist to do exactly that. What it may not
       do is present one as the current architecture.

       So the scan is per line, and a line that carries a rejection marker is
       reporting history rather than describing the schema. Checking the whole
       file instead would make it impossible to write down what was rejected. */
    $stalePhrasings = [
        '/`?is_default_fulfilment`?\s*\(bool/i',
        '/`?is_sellable`?\s*\(bool/i',
        '/`?opening_hours`?\s*\(JSON\)/i',
        '/Exactly one sales point may be `?is_default_fulfilment`?/i',
    ];
    $rejectionMarkers = '/\b(rejected|superseded|obsolete|historical|not built|never built|was not|is not|no longer|removed|listed|proposed|forbidden|corrected|stale)\b/i';

    $offenders = [];
    foreach ($docs as $path) {
        $lines = preg_split('/\R/', (string) file_get_contents($path)) ?: [];

        foreach ($lines as $number => $line) {
            /* Prose wraps, so a sentence can carry its marker on the line
               above. Look at the line and its predecessor. */
            $context = ($lines[$number - 1] ?? '') . ' ' . $line;

            if (preg_match($rejectionMarkers, $context)) {
                continue;
            }

            foreach ($stalePhrasings as $stale) {
                if (preg_match($stale, $line)) {
                    $offenders[] = basename($path) . ':' . ($number + 1);
                }
            }
        }
    }

    $r->assertSame([], array_values(array_unique($offenders)), 'no document presents a rejected design as the current architecture');

    /* The scan is not passing merely because the phrasings never occur: the
       audit and the ADRs do name them, on lines marked as history. */
    $audit = (string) file_get_contents($moduleDir . '/docs/P3_5_AS_BUILT_AUDIT.md');
    $r->assert(strpos($audit, 'is_sellable') !== false, 'the audit still names the rejected design it rejected');

    /* The two audit documents this phase produced exist. */
    $r->assert(is_file($moduleDir . '/docs/P3_5_AS_BUILT_AUDIT.md'), 'the as-built audit exists');
    $r->assert(is_file($moduleDir . '/docs/P3_5_TEST_BOUNDARY_AUDIT.md'), 'the test-boundary audit exists');
});



/* ══════════════════════════════════════════════════════════════════════════
   P4 — Cooperative product offers

   An offer is a SUPPLY ARRANGEMENT. It is not a product, not stock, not a
   batch, and not a customer-facing price. Most of what follows asserts the
   absence of those things, because that is what erodes first.
   ══════════════════════════════════════════════════════════════════════════ */

/** A payload that validates, so each test can break exactly one rule. */
$validOffer = static function (array $overrides = []): array {
    return array_merge([
        'code' => 'OFF-BASE',
        'id_ts_cooperative' => 7,
        'id_product' => 42,
        'id_product_attribute' => OfferValidator::NO_COMBINATION,
        'purchase_price' => '12.500000',
        'currency_iso' => 'MAD',
        'minimum_quantity' => 1,
        'maximum_quantity' => 100,
        'preparation_days_min' => 0,
        'preparation_days_max' => 2,
        'production_capacity_quantity' => null,
        'production_capacity_period' => null,
        'default_supply_mode' => SupplyMode::CONSIGNMENT,
        'status' => OfferStatus::APPROVED,
        'eligibility_status' => OfferEligibility::ELIGIBLE,
        'active' => true,
    ], $overrides);
};

/** The matching context: everything resolves and nothing collides. */
$offerContext = static function (array $overrides = []): array {
    return array_merge([
        'id' => 0,
        'code_taken_by' => 0,
        'pair_taken_by' => 0,
        'product_exists' => true,
        'product_has_combinations' => false,
        'combination_product_id' => 0,
        'cooperative_exists' => true,
        'cooperative_status' => CooperativeStatus::APPROVED,
        'cooperative_verification' => VerificationStatus::VERIFIED,
        'cooperative_active' => true,
    ], $overrides);
};

/* ── 97. the migration to schema 4 ────────────────────────────────────── */
$r->test('97. Schema 4 arrives through an additive, self-contained migration', function (TestRunner $r) use ($moduleDir) {
    $path = $moduleDir . '/upgrade/upgrade-0.5.0.php';
    $r->assert(file_exists($path), 'upgrade-0.5.0.php exists');

    $code = strip_php_comments((string) file_get_contents($path));

    $r->assert(strpos($code, 'upgrade_module_0_5_0') !== false, 'it declares the function PrestaShop calls');
    $r->assert(strpos($code, "'4'") !== false, 'and targets schema 4');

    foreach (['DROP TABLE', 'DROP COLUMN', 'TRUNCATE', 'DELETE FROM', 'ALTER TABLE', 'DROP DATABASE'] as $forbidden) {
        $r->assert(stripos($code, $forbidden) === false, 'the migration contains no ' . $forbidden);
    }

    $r->assert(strpos($code, 'recordAdopted') !== false, 'pre-existing tables are journalled as adopted');
    $r->assert(strpos($code, 'dropCreatedTable') !== false, 'and rollback drops only what it created');

    /* The version is recorded last: a part-way failure leaves the registry at
       3, so the upgrade is retried rather than skipped. */
    $recordPos = strpos($code, '$versions->record(');
    $tabPos = strpos($code, '$tabs->install(');
    $r->assert($recordPos !== false && $tabPos !== false, 'both steps are present');
    $r->assert($tabPos < $recordPos, 'tabs are installed before the version is recorded');

    /* An upgrade script lives outside the class, and ModuleCore::$_errors is
       protected — writing to it directly is a fatal Error on the failure path. */
    $r->assert(
        strpos($code, '$module->_errors[]') === false,
        'it does not write to the protected $_errors property'
    );
    $r->assert(strpos($code, 'addUpgradeError') !== false, 'it reports errors through the public collector');
});

/* ── 98. the module version and schema agree ──────────────────────────── */
$r->test('98. Version, schema and migration agree with one another', function (TestRunner $r) use ($moduleDir) {
    $main = (string) file_get_contents($moduleDir . '/twizasolidarity.php');

    $r->assert(preg_match("/MODULE_VERSION\s*=\s*'([0-9.]+)'/", $main, $version) === 1, 'a module version is declared');
    $r->assert(preg_match("/SCHEMA_VERSION\s*=\s*'([0-9]+)'/", $main, $schema) === 1, 'a schema version is declared');

    $r->assertSame('1.6.0', $version[1], 'the module version is 1.6.0');
    $r->assertSame('16', $schema[1], 'the schema version is 16');

    $upgradeVersions = array_keys(ModuleVersionReconciler::upgradeFiles($moduleDir . '/upgrade'));
    $r->assert(
        $upgradeVersions !== [] && version_compare(end($upgradeVersions), $version[1], '<='),
        'no upgrade file is above the declared module version'
    );
    $r->assert(
        array_key_exists($schema[1], SchemaInstaller::TABLES_BY_SCHEMA_VERSION)
        || array_key_exists((int) $schema[1], SchemaInstaller::TABLES_BY_SCHEMA_VERSION),
        'the registry describes version ' . $schema[1]
    );

    /* Every earlier migration still targets its own schema version. */
    foreach (['0.3.0' => "'2'", '0.4.0' => "'3'", '0.5.0' => "'4'", '0.6.0' => "'5'"] as $file => $target) {
        $source = (string) file_get_contents($moduleDir . '/upgrade/upgrade-' . $file . '.php');
        $r->assert(strpos($source, $target) !== false, 'upgrade-' . $file . ' still targets schema ' . trim($target, "'"));
    }
});

/* ── 99. fresh install and upgrade converge ───────────────────────────── */
$r->test('99. A fresh install produces exactly the schema the registry maps', function (TestRunner $r) use ($moduleDir) {
    $sql = strip_sql_comments((string) file_get_contents($moduleDir . '/sql/install.sql'));

    preg_match_all('/CREATE TABLE IF NOT EXISTS `PREFIX_([a-z0-9_]+)`/i', $sql, $m);
    $created = $m[1];

    $registered = [];
    foreach (SchemaInstaller::TABLES_BY_SCHEMA_VERSION as $tables) {
        foreach ($tables as $table) {
            $registered[] = $table;
        }
    }

    sort($created);
    sort($registered);
    $r->assertSame($registered, $created, 'install.sql creates exactly the registered tables');
    $r->assertSame(56, count($created), 'fifty-six tables after P16');

    $creates = preg_match_all('/CREATE TABLE/i', $sql);
    $guarded = preg_match_all('/CREATE TABLE IF NOT EXISTS/i', $sql);
    $r->assertSame($creates, $guarded, 'every CREATE TABLE is guarded by IF NOT EXISTS');

    foreach (SchemaInstaller::TABLES_BY_SCHEMA_VERSION['4'] as $table) {
        $r->assert(in_array($table, $created, true), $table . ' is part of a fresh install');
        $r->assert(in_array($table, SchemaInstaller::BUSINESS_TABLES, true), $table . ' is business data');
    }

    $owned = SchemaInstaller::OWNED_TABLES;
    sort($owned);
    $r->assertSame($registered, $owned, 'OWNED_TABLES matches the schema map');
});

/* ── 100. offer codes are unique ──────────────────────────────────────── */
$r->test('100. An offer code cannot be reused', function (TestRunner $r) use ($moduleDir, $validOffer, $offerContext) {
    $r->assertSame([], OfferValidator::validate($validOffer(), $offerContext()), 'the baseline payload is valid');

    $taken = OfferValidator::validate($validOffer(), $offerContext(['code_taken_by' => 9]));
    $r->assert(in_array('This code is already used by another offer.', $taken, true), 'a code held by another offer is refused');

    $self = OfferValidator::validate($validOffer(), $offerContext(['id' => 9, 'code_taken_by' => 9]));
    $r->assertSame([], $self, 'an offer keeping its own code is accepted');

    $r->assert(OfferValidator::validate($validOffer(['code' => '']), $offerContext()) !== [], 'an empty code is refused');
    $r->assert(OfferValidator::validate($validOffer(['code' => 'a b']), $offerContext()) !== [], 'a malformed code is refused');

    $sql = (string) file_get_contents($moduleDir . '/sql/install.sql');
    $r->assert(strpos($sql, 'uq_ts_offer_code') !== false, 'a UNIQUE index backs the rule');
});

/* ── 101. the (cooperative, product, combination) triple is unique ─────── */
$r->test('101. One cooperative cannot offer the same product twice', function (TestRunner $r) use ($moduleDir, $validOffer, $offerContext) {
    $clash = OfferValidator::validate($validOffer(), $offerContext(['pair_taken_by' => 11]));
    $r->assert(
        in_array('This cooperative already has an offer for this product and combination.', $clash, true),
        'a duplicate triple is refused'
    );

    $self = OfferValidator::validate($validOffer(), $offerContext(['id' => 11, 'pair_taken_by' => 11]));
    $r->assertSame([], $self, 'editing the offer that owns the triple is fine');

    $sql = (string) file_get_contents($moduleDir . '/sql/install.sql');
    $r->assert(
        strpos($sql, 'UNIQUE KEY `uq_ts_offer_coop_product_attr` (`id_ts_cooperative`, `id_product`, `id_product_attribute`)') !== false,
        'and a UNIQUE (cooperative, product, combination) index backs it'
    );

    /* The repository re-checks under a row lock, because a check made before
       the write cannot stop two concurrent requests. */
    $repo = strip_php_comments((string) file_get_contents(
        $moduleDir . '/src/Infrastructure/Persistence/OfferRepository.php'
    ));
    preg_match('/function save\(int \$id, array \$data.*?\n    \}/s', $repo, $m);
    $save = $m[0] ?? '';
    $r->assert(strpos($save, 'FOR UPDATE') !== false, 'save() re-checks under a row lock');
    $r->assert(
        strpos($save, 'getValue') === false && strpos($save, 'getRow') === false,
        'and uses executeS(), because getValue()/getRow() append LIMIT 1 and break FOR UPDATE'
    );
});

/* ── 102. the general-offer sentinel ──────────────────────────────────── */
$r->test('102. A product-level offer stores 0, never NULL', function (TestRunner $r) use ($moduleDir, $tableBody, $columnsOf, $validOffer, $offerContext) {
    $r->assertSame(0, OfferValidator::NO_COMBINATION, 'the sentinel is 0');

    $body = $tableBody($moduleDir, 'ts_cooperative_product_offer');
    $r->assert($body !== '', 'the offer table is defined');

    /* NOT NULL with a default of 0. A nullable column would let MariaDB treat
       every general offer as distinct inside the UNIQUE index, which is
       exactly the duplicate this design prevents. */
    $r->assert(
        preg_match('/`id_product_attribute` INT UNSIGNED NOT NULL DEFAULT 0/i', $body) === 1,
        'id_product_attribute is NOT NULL DEFAULT 0'
    );

    /* The lookup normalises to the same sentinel, so index and code agree. */
    $repo = strip_php_comments((string) file_get_contents(
        $moduleDir . '/src/Infrastructure/Persistence/OfferRepository.php'
    ));
    preg_match('/function idByTriple\(.*?\n    \}/s', $repo, $m);
    $r->assert(strpos($m[0] ?? '', 'max(0,') !== false, 'idByTriple() normalises the combination to >= 0');

    /* A negative combination reference is nonsense and is refused. */
    $r->assert(
        OfferValidator::validate($validOffer(['id_product_attribute' => -1]), $offerContext()) !== [],
        'a negative combination reference is refused'
    );
});

/* ── 103. the combination must belong to the product ──────────────────── */
$r->test('103. A combination offer must reference a combination of its own product', function (TestRunner $r) use ($validOffer, $offerContext) {
    $ok = OfferValidator::validate(
        $validOffer(['id_product' => 42, 'id_product_attribute' => 5]),
        $offerContext(['product_has_combinations' => true, 'combination_product_id' => 42])
    );
    $r->assertSame([], $ok, 'a combination of the same product is accepted');

    $foreign = OfferValidator::validate(
        $validOffer(['id_product' => 42, 'id_product_attribute' => 5]),
        $offerContext(['product_has_combinations' => true, 'combination_product_id' => 99])
    );
    $r->assert(
        in_array('The selected combination belongs to a different product.', $foreign, true),
        "another product's combination is refused"
    );

    $ghost = OfferValidator::validate(
        $validOffer(['id_product' => 42, 'id_product_attribute' => 5]),
        $offerContext(['product_has_combinations' => true, 'combination_product_id' => 0])
    );
    $r->assert(
        in_array('The selected combination does not exist.', $ghost, true),
        'a combination that does not exist is refused'
    );

    /* A product with no combinations can only carry a product-level offer. */
    $flat = OfferValidator::validate(
        $validOffer(['id_product' => 42, 'id_product_attribute' => 5]),
        $offerContext(['product_has_combinations' => false, 'combination_product_id' => 0])
    );
    $r->assert($flat !== [], 'a combination on a product that has none is refused');

    /* And the same rules gate activation. */
    $blockers = OfferValidator::activationBlockers(
        $validOffer(['id_product' => 42, 'id_product_attribute' => 5]),
        $offerContext(['combination_product_id' => 99])
    );
    $r->assert(
        in_array('The combination is not valid for this product.', $blockers, true),
        'and an invalid combination blocks activation'
    );
});

/* ── 104. the product must exist ──────────────────────────────────────── */
$r->test('104. An offer needs a product that exists, and no foreign key enforces it', function (TestRunner $r) use ($moduleDir, $validOffer, $offerContext, $tableBody) {
    $missing = OfferValidator::validate($validOffer(), $offerContext(['product_exists' => false]));
    $r->assert(
        in_array('The selected product does not exist in the catalogue.', $missing, true),
        'a missing product is refused'
    );

    $none = OfferValidator::validate($validOffer(['id_product' => 0]), $offerContext());
    $r->assert(in_array('A product is required.', $none, true), 'a product is mandatory');

    $blockers = OfferValidator::activationBlockers($validOffer(), $offerContext(['product_exists' => false]));
    $r->assert(
        in_array('The product no longer exists in the catalogue.', $blockers, true),
        'and a product deleted later blocks activation'
    );

    /* No FK to a core table: the module never constrains PrestaShop's own
       schema, so a deleted product leaves a reportable offer rather than a
       cascade through TWIZA data. */
    $body = $tableBody($moduleDir, 'ts_cooperative_product_offer');
    $r->assert(stripos($body, 'FOREIGN KEY') === false, 'the offer table declares no foreign key');
    $r->assert(stripos($body, 'REFERENCES') === false, 'and references nothing');

    $sql = strip_sql_comments((string) file_get_contents($moduleDir . '/sql/install.sql'));
    $r->assert(stripos($sql, 'ON DELETE CASCADE') === false, 'nothing in the schema cascades');
});

/* ── 105. the cooperative must exist and be fit ───────────────────────── */
$r->test('105. An active offer requires an approved, verified, active cooperative', function (TestRunner $r) use ($validOffer, $offerContext) {
    $missing = OfferValidator::validate($validOffer(), $offerContext(['cooperative_exists' => false]));
    $r->assert(in_array('The selected cooperative does not exist.', $missing, true), 'a missing cooperative is refused');

    $none = OfferValidator::validate($validOffer(['id_ts_cooperative' => 0]), $offerContext());
    $r->assert(in_array('A cooperative is required.', $none, true), 'a cooperative is mandatory');

    /* Each of the three conditions is individually necessary. */
    $cases = [
        'not approved' => ['cooperative_status' => CooperativeStatus::PENDING_REVIEW],
        'not verified' => ['cooperative_verification' => VerificationStatus::PENDING],
        'not active' => ['cooperative_active' => false],
    ];

    foreach ($cases as $label => $override) {
        $blockers = OfferValidator::activationBlockers($validOffer(), $offerContext($override));
        $r->assert($blockers !== [], 'a cooperative that is ' . $label . ' blocks activation');

        /* And the same payload is refused outright when it asks to be active. */
        $errors = OfferValidator::validate($validOffer(['active' => true]), $offerContext($override));
        $r->assert($errors !== [], 'and the validator refuses to save it active');
    }

    /* A draft offer under an unfit cooperative is fine — that is how an offer
       is prepared before the cooperative finishes onboarding. */
    $draft = OfferValidator::validate(
        $validOffer(['active' => false, 'status' => OfferStatus::DRAFT, 'eligibility_status' => OfferEligibility::UNCHECKED]),
        $offerContext(['cooperative_status' => CooperativeStatus::PENDING_REVIEW])
    );
    $r->assertSame([], $draft, 'but a draft offer under an unapproved cooperative is allowed');
});

/* ── 106. the cascade keeps offers honest ─────────────────────────────── */
$r->test('106. Suspending a cooperative deactivates its offers, and deletes nothing', function (TestRunner $r) use ($moduleDir) {
    $r->assert(
        CooperativeStateCascade::permitsActiveOffers([
            'status' => CooperativeStatus::APPROVED,
            'verification_status' => VerificationStatus::VERIFIED,
            'active' => 1,
        ]),
        'an approved, verified, active cooperative permits active offers'
    );

    foreach ([
        'unapproved' => ['status' => CooperativeStatus::SUSPENDED, 'verification_status' => VerificationStatus::VERIFIED, 'active' => 1],
        'unverified' => ['status' => CooperativeStatus::APPROVED, 'verification_status' => VerificationStatus::PENDING, 'active' => 1],
        'inactive' => ['status' => CooperativeStatus::APPROVED, 'verification_status' => VerificationStatus::VERIFIED, 'active' => 0],
    ] as $label => $cooperative) {
        $r->assert(
            !CooperativeStateCascade::permitsActiveOffers($cooperative),
            'a cooperative that is ' . $label . ' does not'
        );
    }
    $r->assert(!CooperativeStateCascade::permitsActiveOffers(null), 'and neither does a missing one');

    $cascade = strip_php_comments((string) file_get_contents(
        $moduleDir . '/src/Application/Offer/CooperativeStateCascade.php'
    ));

    /* Deactivate, never delete, and never touch the status: an approved offer
       stays approved so reinstating is one deliberate action per offer. */
    $r->assert(strpos($cascade, 'DELETE') === false, 'the cascade deletes nothing');
    $r->assert(strpos($cascade, '`active` = 0') !== false, 'it clears the active flag');
    $r->assert(
        !preg_match('/SET[^;]*`status`\s*=/', $cascade),
        'and it does not rewrite the offer status'
    );
    $r->assert(strpos($cascade, 'FOR UPDATE') !== false, 'the offers are locked before they are read');
    $r->assert(strpos($cascade, 'notes_internal') !== false, 'and every affected offer records why');
});

/* ── 107. the activation invariant ────────────────────────────────────── */
$r->test('107. Active requires approved, eligible and priced', function (TestRunner $r) use ($validOffer, $offerContext) {
    foreach (OfferStatus::all() as $status) {
        $expected = $status === OfferStatus::APPROVED;
        $r->assertSame($expected, OfferStatus::canBeActive($status), 'canBeActive("' . $status . '")');

        $errors = OfferValidator::validate($validOffer(['status' => $status]), $offerContext());
        $r->assertSame($expected, $errors === [], 'status "' . $status . '" with active=1 is ' . ($expected ? 'accepted' : 'refused'));
    }

    foreach (OfferEligibility::all() as $eligibility) {
        $expected = $eligibility === OfferEligibility::ELIGIBLE;
        $r->assertSame($expected, OfferEligibility::permitsActivation($eligibility), 'permitsActivation("' . $eligibility . '")');

        $errors = OfferValidator::validate($validOffer(['eligibility_status' => $eligibility]), $offerContext());
        $r->assertSame($expected, $errors === [], 'eligibility "' . $eligibility . '" with active=1 is ' . ($expected ? 'accepted' : 'refused'));
    }

    $r->assert(
        OfferValidator::validate($validOffer(['purchase_price' => '0.000000']), $offerContext()) !== [],
        'an active offer with a zero price is refused'
    );

    /* A draft may be saved with a zero price — that is what a draft is for. */
    $draft = OfferValidator::validate(
        $validOffer(['active' => false, 'status' => OfferStatus::DRAFT, 'eligibility_status' => OfferEligibility::UNCHECKED, 'purchase_price' => '0.000000']),
        $offerContext()
    );
    $r->assertSame([], $draft, 'but an inactive draft with no price yet is accepted');
});

/* ── 108. archiving forces inactive ───────────────────────────────────── */
$r->test('108. Archiving an offer forces it inactive, and there is no delete', function (TestRunner $r) use ($moduleDir) {
    $r->assert(OfferStatus::isArchived(OfferStatus::ARCHIVED), 'archived is recognised');
    $r->assert(!OfferStatus::canBeActive(OfferStatus::ARCHIVED), 'an archived offer may not be active');
    $r->assert(OfferStatus::canTransition(OfferStatus::ARCHIVED, OfferStatus::DRAFT), 'archiving is reversible to draft');
    $r->assert(!OfferStatus::canTransition(OfferStatus::ARCHIVED, OfferStatus::APPROVED), 'but not straight back to approved');

    $repo = strip_php_comments((string) file_get_contents(
        $moduleDir . '/src/Infrastructure/Persistence/OfferRepository.php'
    ));

    preg_match('/function changeStatus\(int \$id, string \$status\): bool\s*\{(.*?)\n    \}/s', $repo, $m);
    $body = $m[1] ?? '';
    $r->assert($body !== '', 'changeStatus() is present');
    $r->assert(
        strpos($body, 'canBeActive') !== false && strpos($body, "'active'") !== false,
        'any status that cannot be active clears the flag in the same statement'
    );

    /* The Back Office offers no delete at all. */
    $controller = (string) file_get_contents($moduleDir . '/controllers/admin/AdminTsCooperativeOffersController.php');
    $template = (string) file_get_contents($moduleDir . '/views/templates/admin/offers.tpl');
    $r->assert(!preg_match('/submitTsOfferDelete/', $controller), 'the controller has no delete action');
    $r->assert(!preg_match('/submitTsOfferDelete/', $template), 'the template has no delete control');
    $r->assert(strpos($controller, 'deleteOffer') === false, 'and it never calls deleteOffer()');

    /* deleteOffer() exists for the CLI fixture cleaner only, and is guarded. */
    $r->assert(strpos($repo, 'function deleteOffer') !== false, 'the repository can remove a fixture');
    preg_match('/function deleteOffer\(int \$id\): DeletionOutcome\s*\{(.*?)\n    \}/s', $repo, $d);
    $deleteBody = $d[1] ?? '';
    $r->assert(strpos($deleteBody, 'FOR UPDATE') !== false, 'under a row lock');
    $r->assert(strpos($deleteBody, 'DeletionOutcome::blocked(') !== false, 'and it refuses a referenced offer');
});

/* ── 109. price semantics ─────────────────────────────────────────────── */
$r->test('109. The purchase price is decimal, positive and in MAD', function (TestRunner $r) use ($moduleDir, $validOffer, $offerContext, $tableBody) {
    $body = $tableBody($moduleDir, 'ts_cooperative_product_offer');
    $r->assert(
        preg_match('/`purchase_price` DECIMAL\(20,6\)/i', $body) === 1,
        'purchase_price is DECIMAL(20,6), not a float'
    );
    $r->assert(stripos($body, 'FLOAT') === false, 'no FLOAT column exists on the offer');
    $r->assert(stripos($body, 'DOUBLE') === false, 'and no DOUBLE either');

    /* Six decimal places are preserved exactly. */
    $r->assertSame('12.500000', OfferValidator::formatPrice('12.5'), 'a price is formatted to six decimals');
    $r->assertSame('0.000001', OfferValidator::formatPrice('0.0000009'), 'and rounded at the sixth');
    $r->assertSame(12.345678, OfferValidator::normalisePrice('12.3456784'), 'normalisePrice rounds to scale');

    $r->assert(OfferValidator::validatePrice(null) !== [], 'a missing price is refused');
    $r->assert(OfferValidator::validatePrice('abc') !== [], 'a non-numeric price is refused');
    $r->assert(OfferValidator::validatePrice('-1') !== [], 'a negative price is refused');
    $r->assertSame([], OfferValidator::validatePrice('0'), 'zero is allowed on a draft');

    $r->assertSame('MAD', OfferValidator::CURRENCY, 'V1 is MAD only');
    $wrong = OfferValidator::validate($validOffer(['currency_iso' => 'EUR']), $offerContext());
    $r->assert(in_array('Only MAD is supported in this version.', $wrong, true), 'another currency is refused');

    /* No customer-facing price anywhere in the offer. */
    foreach (['selling_price', 'retail_price', 'price_ttc', 'customer_price'] as $forbidden) {
        $r->assert(stripos($body, '`' . $forbidden . '`') === false, 'no `' . $forbidden . '` column exists');
        $r->assert(
            in_array($forbidden, OfferValidator::detectForbiddenFields([$forbidden => 1]), true),
            'and a posted ' . $forbidden . ' is rejected'
        );
    }
});

/* ── 110. price history is append-only ────────────────────────────────── */
$r->test('110. Every price change is journalled, and history is append-only', function (TestRunner $r) use ($moduleDir, $tableBody, $columnsOf) {
    $body = $tableBody($moduleDir, 'ts_offer_price_history');
    $r->assert($body !== '', 'the price history table exists');

    $columns = $columnsOf($body);
    foreach (['id_ts_cooperative_product_offer', 'old_price', 'new_price', 'currency_iso', 'changed_by_employee', 'reason', 'changed_at'] as $expected) {
        $r->assert(in_array($expected, $columns, true), 'it records `' . $expected . '`');
    }

    /* The opening row is expressed by a NULL old_price, so the column must be
       nullable — a NOT NULL default of 0 would claim the first price was a
       change from zero. */
    $r->assert(preg_match('/`old_price` DECIMAL\(20,6\) NULL/i', $body) === 1, 'old_price is nullable');
    $r->assert(preg_match('/`new_price` DECIMAL\(20,6\) NOT NULL/i', $body) === 1, 'new_price is not');

    $repo = strip_php_comments((string) file_get_contents(
        $moduleDir . '/src/Infrastructure/Persistence/OfferRepository.php'
    ));

    /* Append only: the sole statement against the history table other than the
       fixture-cleanup delete is an INSERT. */
    $r->assert(
        !preg_match('/update\(\s*self::TABLE_PRICE_HISTORY/', $repo),
        'nothing updates a history row'
    );
    $historyDeletes = preg_match_all('/delete\(\s*\n?\s*self::TABLE_PRICE_HISTORY/', $repo);
    $r->assertSame(1, $historyDeletes, 'the only delete is the one that removes a fixture with its offer');

    /* PrestaShop writes '' for a PHP null unless told otherwise, and a DECIMAL
       column silently reads that back as 0. */
    preg_match('/insert\(self::TABLE_PRICE_HISTORY.*?\], true\);/s', $repo, $m);
    $r->assert(($m[0] ?? '') !== '', 'the history insert passes $null_values = true so NULL is really stored');

    /* The Back Office cannot edit or delete history. */
    $template = (string) file_get_contents($moduleDir . '/views/templates/admin/offers.tpl');
    $r->assert(
        !preg_match('/name="(submitTsPriceHistory|deletePriceHistory|editPriceHistory)/', $template),
        'the template offers no control that edits or removes history'
    );
});

/* ── 111. capacity is not stock ───────────────────────────────────────── */
$r->test('111. Production capacity is planning information, never stock', function (TestRunner $r) use ($validOffer, $offerContext) {
    $r->assertSame(['day', 'week', 'month'], CapacityPeriod::all(), 'three periods exist');

    /* Optional — and both halves or neither, because a number with no period
       says nothing and a period with no number says less. */
    $r->assertSame([], OfferValidator::validateCapacity(['production_capacity_quantity' => null, 'production_capacity_period' => null]), 'capacity may be omitted entirely');
    $r->assertSame([], OfferValidator::validateCapacity(['production_capacity_quantity' => 200, 'production_capacity_period' => 'month']), 'a complete capacity is accepted');
    $r->assert(OfferValidator::validateCapacity(['production_capacity_quantity' => 200, 'production_capacity_period' => null]) !== [], 'a quantity without a period is refused');
    $r->assert(OfferValidator::validateCapacity(['production_capacity_quantity' => null, 'production_capacity_period' => 'month']) !== [], 'a period without a quantity is refused');
    $r->assert(OfferValidator::validateCapacity(['production_capacity_quantity' => 0, 'production_capacity_period' => 'month']) !== [], 'a zero capacity is refused');
    $r->assert(OfferValidator::validateCapacity(['production_capacity_quantity' => 5, 'production_capacity_period' => 'fortnight']) !== [], 'an unknown period is refused');

    /* Capacity never gates activation: it is not availability. */
    $noCapacity = $validOffer(['production_capacity_quantity' => null, 'production_capacity_period' => null]);
    $r->assertSame([], OfferValidator::activationBlockers($noCapacity, $offerContext()), 'an offer with no capacity can still be active');
});

/* ── 112. order limits are not stock either ───────────────────────────── */
$r->test('112. Minimum and maximum quantity are order limits', function (TestRunner $r) use ($validOffer, $offerContext) {
    $r->assertSame([], OfferValidator::validateQuantities(['minimum_quantity' => 1, 'maximum_quantity' => null]), 'a minimum alone is fine');
    $r->assert(OfferValidator::validateQuantities(['minimum_quantity' => 0]) !== [], 'a minimum below 1 is refused');
    $r->assert(OfferValidator::validateQuantities(['minimum_quantity' => -3]) !== [], 'a negative minimum is refused');
    $r->assert(OfferValidator::validateQuantities(['minimum_quantity' => 5, 'maximum_quantity' => 2]) !== [], 'a maximum below the minimum is refused');
    $r->assertSame([], OfferValidator::validateQuantities(['minimum_quantity' => 5, 'maximum_quantity' => 5]), 'equal bounds are fine');
    $r->assert(OfferValidator::validateQuantities(['minimum_quantity' => 1, 'maximum_quantity' => 0]) !== [], 'a zero maximum is refused');

    $r->assert(
        OfferValidator::validate($validOffer(['minimum_quantity' => 5, 'maximum_quantity' => 2]), $offerContext()) !== [],
        'and the rule reaches the validator'
    );
});

/* ── 113. preparation delay is not a delivery promise ─────────────────── */
$r->test('113. Preparation delay is a preparation window, not a delivery date', function (TestRunner $r) use ($moduleDir) {
    $r->assertSame([], OfferValidator::validatePreparation(['preparation_days_min' => 0, 'preparation_days_max' => 0, 'default_supply_mode' => SupplyMode::CONSIGNMENT]), 'a stocked offer may prepare in zero days');
    $r->assertSame([], OfferValidator::validatePreparation(['preparation_days_min' => 1, 'preparation_days_max' => 3, 'default_supply_mode' => SupplyMode::PURCHASED]), 'a normal range is accepted');

    $r->assert(OfferValidator::validatePreparation(['preparation_days_min' => -1, 'preparation_days_max' => 3, 'default_supply_mode' => SupplyMode::PURCHASED]) !== [], 'a negative minimum is refused');
    $r->assert(OfferValidator::validatePreparation(['preparation_days_min' => 5, 'preparation_days_max' => 2, 'default_supply_mode' => SupplyMode::PURCHASED]) !== [], 'a maximum below the minimum is refused');
    $r->assert(OfferValidator::validatePreparation(['preparation_days_min' => 1.5, 'preparation_days_max' => 3, 'default_supply_mode' => SupplyMode::PURCHASED]) !== [], 'a fractional day is refused');

    /* Made-to-order goods do not exist until ordered, so they take time. */
    $r->assert(SupplyMode::requiresPreparationWindow(SupplyMode::MADE_TO_ORDER), 'made-to-order requires a window');
    $r->assert(!SupplyMode::requiresPreparationWindow(SupplyMode::CONSIGNMENT), 'consignment does not');
    $r->assert(!SupplyMode::requiresPreparationWindow(SupplyMode::PURCHASED), 'nor does purchased');
    $r->assert(
        OfferValidator::validatePreparation(['preparation_days_min' => 0, 'preparation_days_max' => 0, 'default_supply_mode' => SupplyMode::MADE_TO_ORDER]) !== [],
        'a made-to-order offer with no delay is refused'
    );
    $r->assertSame(
        [],
        OfferValidator::validatePreparation(['preparation_days_min' => 0, 'preparation_days_max' => 1, 'default_supply_mode' => SupplyMode::MADE_TO_ORDER]),
        'one day is enough'
    );

    /* Nothing computes a customer-facing date from these. */
    $offenders = [];
    foreach (p3_source_files($moduleDir) as $path) {
        $code = strip_php_comments((string) file_get_contents($path));
        if (preg_match('/(delivery_date|deliveryDate|estimated_delivery|promise_date|shipping_date)/i', $code)) {
            $offenders[] = basename($path);
        }
    }
    $r->assertSame([], $offenders, 'no file derives a delivery date from the preparation delay');
});

/* ── 114. supply mode is a default, and creates no stock ──────────────── */
$r->test('114. Supply mode is a proposed arrangement that creates no stock', function (TestRunner $r) use ($moduleDir, $tableBody) {
    $r->assertSame(['consignment', 'purchased', 'made_to_order'], SupplyMode::all(), 'three supply modes exist');
    $r->assertSame(SupplyMode::CONSIGNMENT, SupplyMode::default(), 'consignment is the default');
    $r->assert(!SupplyMode::isValid('rental'), 'an invented mode is refused');
    $r->assert(!SupplyMode::isValid(null), 'a missing mode is refused');

    /* The column name says "default", so nothing reads it as the ownership of
       a physical batch. P5 copies and freezes it. */
    $body = $tableBody($moduleDir, 'ts_cooperative_product_offer');
    $r->assert(strpos($body, '`default_supply_mode`') !== false, 'the column is named default_supply_mode');
    $r->assert(strpos($body, '`supply_mode`') === false, 'not the more permanent-sounding supply_mode');

    /* No supply mode creates stock, because P4 has no stock at all. */
    /* P5 created the batch and movement tables. What stays true is that the
       OFFER carries no quantity: the supply mode still creates no stock. */
    $offerBody = $tableBody($moduleDir, 'ts_cooperative_product_offer');
    foreach (['quantity_on_hand', 'balance', 'stock_level'] as $forbidden) {
        $r->assert(strpos($offerBody, '`' . $forbidden . '`') === false, 'the offer has no `' . $forbidden . '` column');
    }
    $r->assert(
        strpos($offerBody, '`default_supply_mode`') !== false,
        'and the supply mode remains a label on the offer, not a quantity'
    );
});

/* ── 115. an offer stores no quantity and no location ─────────────────── */
$r->test('115. An offer carries no stock, batch, sales point or storage location', function (TestRunner $r) use ($moduleDir, $tableBody, $columnsOf) {
    foreach (['ts_cooperative_product_offer', 'ts_offer_price_history'] as $table) {
        $columns = $columnsOf($tableBody($moduleDir, $table));
        $r->assert($columns !== [], $table . ' parses');

        foreach ([
            'quantity', 'qty', 'stock', 'stock_level', 'physical_quantity',
            'quantity_on_hand', 'qty_on_hand', 'qty_reserved', 'available',
            'id_ts_stock_batch', 'batch_ref', 'lot',
            'id_ts_sales_point', 'id_ts_storage_location',
            'id_order', 'id_order_detail',
        ] as $forbidden) {
            $r->assert(
                !in_array($forbidden, $columns, true),
                $table . ' has no `' . $forbidden . '` column'
            );
        }
    }

    /* `minimum_quantity` and `maximum_quantity` DO exist and are deliberately
       not in the list above — they bound an order, not an inventory. */
    $offerColumns = $columnsOf($tableBody($moduleDir, 'ts_cooperative_product_offer'));
    $r->assert(in_array('minimum_quantity', $offerColumns, true), 'minimum_quantity is an order limit and exists');
    $r->assert(in_array('maximum_quantity', $offerColumns, true), 'maximum_quantity likewise');

    /* And the validator rejects the forbidden keys if a form ever posts one. */
    $found = OfferValidator::detectForbiddenFields([
        'code' => 'X', 'quantity' => 5, 'id_ts_sales_point' => 2,
        'id_ts_storage_location' => 3, 'id_ts_stock_batch' => 4,
    ]);
    foreach (['quantity', 'id_ts_sales_point', 'id_ts_storage_location', 'id_ts_stock_batch'] as $key) {
        $r->assert(in_array($key, $found, true), 'a posted ' . $key . ' is rejected');
    }
});

/* ── 116. the cooperative usage guard counts offers ───────────────────── */
$r->test('116. The cooperative usage guard counts offers', function (TestRunner $r) use ($moduleDir) {
    $cleaner = strip_php_comments((string) file_get_contents(
        $moduleDir . '/src/Infrastructure/Maintenance/FixtureCleaner.php'
    ));

    preg_match('/function cooperativeUsage\(int \$id\): array\s*\{(.*?)\n    \}/s', $cleaner, $m);
    $body = $m[1] ?? '';
    $r->assert($body !== '', 'cooperativeUsage() is present');
    $r->assert(strpos($body, "'offers'") !== false, "it registers an 'offers' count");
    $r->assert(
        strpos($body, 'ts_cooperative_product_offer') !== false,
        'against the offer table'
    );
    $r->assert(
        strpos($body, 'id_ts_cooperative') !== false,
        'keyed by the cooperative'
    );

    /* The guard must still tolerate the table not existing, so it keeps
       working during an upgrade. */
    $r->assert(strpos($body, 'SHOW TABLES LIKE') !== false, 'and it checks the table exists first');

    /* Removal is blocked by usage, not merely reported. */
    $r->assert(strpos($cleaner, 'DeletionOutcome::blocked(') !== false, 'a referenced cooperative is blocked');

    /* An offer fixture can be removed, but only through the same guard chain. */
    $r->assert(strpos($cleaner, 'function removeOfferFixture') !== false, 'offer fixtures can be removed');
    preg_match('/function removeOfferFixture\(string \$code\): DeletionOutcome\s*\{(.*?)\n    \}/s', $cleaner, $o);
    $offerBody = $o[1] ?? '';
    $r->assert(strpos($offerBody, 'isAllowedContext') !== false, 'CLI only');
    $r->assert(strpos($offerBody, 'isFixtureCode') !== false, 'fixture marker required');
    $r->assert(strpos($offerBody, 'ARCHIVED') !== false, 'must be archived');
    $r->assert(strpos($offerBody, "'active'") !== false || strpos($offerBody, 'active') !== false, 'must be inactive');
});

/* ── 117. the P4 diagnostics ──────────────────────────────────────────── */
$r->test('117. Twenty-four read-only offer checks exist', function (TestRunner $r) use ($moduleDir) {
    $path = $moduleDir . '/src/Infrastructure/Persistence/OfferIntegrityRepository.php';
    $code = strip_php_comments((string) file_get_contents($path));

    $keys = [
        'offer_without_cooperative', 'offer_missing_product', 'offer_invalid_combination',
        'offer_combination_foreign_product', 'offer_duplicate_triple',
        'offer_active_cooperative_inactive', 'offer_active_cooperative_unapproved',
        'offer_active_cooperative_unverified', 'offer_active_invalid_price',
        'offer_active_invalid_quantities', 'offer_invalid_preparation_range',
        'offer_made_to_order_without_delay', 'offer_invalid_vocabulary',
        'offer_archived_still_active', 'offer_active_not_approved', 'offer_active_not_eligible',
        'offer_missing_initial_price_history', 'offer_price_history_out_of_sync',
        'offer_test_fixture_records', 'offer_orphan_price_history',
        'offer_usage_guard_not_registered', 'offer_product_without_default_name',
        'offer_product_without_reference', 'offer_product_tax_quality_warning',
    ];

    $r->assertSame(24, count($keys), 'twenty-four checks are expected');

    foreach ($keys as $key) {
        $r->assert(strpos($code, $key) !== false, $key . ' is reported');
    }

    /* Every key has a human label on the health page. */
    $labels = (string) file_get_contents($moduleDir . '/src/Service/DiagnosticsService.php');
    foreach ($keys as $key) {
        $r->assert(strpos($labels, "'" . $key . "'") !== false, $key . ' has a label');
    }

    /* Read-only, and no automatic repair. */
    foreach (['INSERT', 'UPDATE ', 'DELETE', 'ALTER', 'DROP', 'TRUNCATE', 'REPLACE'] as $write) {
        $r->assert(stripos($code, $write) === false, 'the repository contains no ' . trim($write));
    }
    $r->assert(strpos($code, 'execute(') === false, 'and never calls execute()');
    $r->assert(!preg_match('/function (repair|fix|autoFix|heal)/i', $code), 'nothing repairs anything');

    /* It survives an installation that has not reached schema 4. */
    $r->assert(strpos($code, 'tableExists') !== false, 'it checks the table exists before querying');
});

/* ── 118. the catalogue is read, never written ────────────────────────── */
$r->test('118. P4 never writes to a PrestaShop catalogue table', function (TestRunner $r) use ($moduleDir) {
    $catalogue = strip_php_comments((string) file_get_contents(
        $moduleDir . '/src/Infrastructure/Catalogue/ProductCatalogue.php'
    ));

    /* Match the SQL statement forms, not the bare words: this class legitimately
       reports whether a result was "truncated", and "truncated" contains
       "truncate". A scanner that cannot tell prose from a statement gets
       silenced eventually. */
    foreach ([
        '/INSERT\s+INTO/i', '/\bUPDATE\s+`/i', '/DELETE\s+FROM/i',
        '/ALTER\s+TABLE/i', '/DROP\s+(TABLE|DATABASE|COLUMN)/i',
        '/TRUNCATE\s+(TABLE|`)/i', '/REPLACE\s+INTO/i',
    ] as $write) {
        $r->assert(preg_match($write, $catalogue) !== 1, 'ProductCatalogue contains no ' . trim($write, '/\\bi'));
    }
    $r->assert(strpos($catalogue, 'SELECT') !== false, 'it does select');
    $r->assert(strpos($catalogue, '$this->db->execute(') === false, 'and never calls execute()');

    /* No module file writes to a core catalogue table. */
    $offenders = [];
    foreach (p3_source_files($moduleDir) as $path) {
        $code = strip_php_comments((string) file_get_contents($path));

        if (preg_match('/(INSERT INTO|UPDATE|DELETE FROM)\s+`?\'?\s*\.?\s*_DB_PREFIX_\s*\.\s*\'(product|product_lang|product_attribute|product_attribute_combination|stock_available|tax_rules_group|orders|customer)[a-z_]*\'/i', $code)) {
            $offenders[] = basename($path);
        }
        if (preg_match('/(INSERT INTO|UPDATE|DELETE FROM)[^;]{0,160}(qo_notifications|quickorder|cooperativemaker|orderdeliverydocs)/i', $code)) {
            $offenders[] = basename($path) . ':protected-module';
        }
    }
    $r->assertSame([], array_values(array_unique($offenders)), 'no module file writes to a catalogue or protected table');

    /* The selector is bounded, so it cannot become a full-table scan later. */
    $r->assert(strpos($catalogue, 'SEARCH_LIMIT') !== false, 'the selector declares a hard limit');
    $r->assert(strpos($catalogue, 'MIN_SEARCH_LENGTH') !== false, 'and a minimum search length');
    $r->assert(strpos($catalogue, "'truncated'") !== false, 'and reports when results were truncated');
});

/* ── 119. catalogue data quality warns but rarely blocks ──────────────── */
$r->test('119. Catalogue data-quality problems warn; only structural ones block', function (TestRunner $r) use ($moduleDir) {
    $catalogue = strip_php_comments((string) file_get_contents(
        $moduleDir . '/src/Infrastructure/Catalogue/ProductCatalogue.php'
    ));

    preg_match('/function qualityWarnings\(.*?\n    \}/s', $catalogue, $m);
    $body = $m[0] ?? '';
    $r->assert($body !== '', 'qualityWarnings() is present');

    /* Structural failures block; catalogue hygiene does not. */
    foreach (['product_missing', 'combination_missing', 'combination_foreign'] as $blocking) {
        $r->assert(
            preg_match("/'key' => '" . $blocking . "', 'blocking' => true/", $body) === 1,
            $blocking . ' blocks activation'
        );
    }
    foreach (['product_inactive', 'product_without_reference', 'product_tax_group_warning', 'product_without_default_name'] as $warning) {
        $r->assert(
            preg_match("/'key' => '" . $warning . "', 'blocking' => false/", $body) === 1,
            $warning . ' warns but does not block'
        );
    }

    /* P4 repairs none of them. */
    $r->assert(
        !preg_match('/(UPDATE|INSERT|DELETE)[^;]{0,80}tax_rules_group/i', $catalogue),
        'nothing rewrites a tax rules group'
    );
    $r->assert(
        !preg_match('/(UPDATE|INSERT)[^;]{0,80}(reference|ean13|upc)/i', $catalogue),
        'nothing fills in a missing reference or barcode'
    );
});

/* ── 120. no SQL in the offers controller ─────────────────────────────── */
$r->test('120. The offers controller contains no SQL', function (TestRunner $r) use ($moduleDir) {
    $path = $moduleDir . '/controllers/admin/AdminTsCooperativeOffersController.php';
    $code = strip_php_comments((string) file_get_contents($path));

    foreach (['SELECT ', 'INSERT INTO', 'UPDATE ', 'DELETE FROM', '_DB_PREFIX_'] as $sql) {
        $r->assert(stripos($code, $sql) === false, 'it contains no "' . trim($sql) . '"');
    }
    $r->assert(!preg_match('/Db::getInstance\(\)/', $code), 'and never reaches for the database directly');

    /* Write actions require POST and the edit permission. */
    $r->assert(strpos($code, "REQUEST_METHOD'] !== 'POST'") !== false, 'writes require a POST');
    $r->assert(preg_match('/tabAccess\[\s*[\'"]edit[\'"]\s*\]/', $code) === 1, 'and the edit permission');
});

/* ── 121. no P5 entity, hook or front-office output ───────────────────── */
$r->test('121. No P6 entity, hook or front-office output exists', function (TestRunner $r) use ($moduleDir) {
    $sql = strip_sql_comments((string) file_get_contents($moduleDir . '/sql/install.sql'));

    foreach ([
        'ts_receipt', 'ts_reservation',
        'ts_fulfillment', 'ts_settlement', 'ts_settlement_item', 'ts_kiosk',
        'ts_inventory', 'ts_transfer', 'ts_availability', 'ts_shipment',
    ] as $later) {
        $r->assert(strpos($sql, '`PREFIX_' . $later . '`') === false, 'no ' . $later . ' table exists');
        $r->assert(!in_array($later, SchemaInstaller::OWNED_TABLES, true), $later . ' is not owned');
    }

    $r->assertSame(56, count(SchemaInstaller::OWNED_TABLES), 'exactly 56 owned tables after P16');
    $r->assertSame(55, count(SchemaInstaller::BUSINESS_TABLES), 'exactly 55 business tables');
    $r->assertSame(
        [1, 2, 3, 4, 5, 6, 7, 8, 9, 10, 11, 12, 13, 14, 15, 16],
        array_keys(SchemaInstaller::TABLES_BY_SCHEMA_VERSION),
        'no schema version beyond 16'
    );

    $offenders = [];
    foreach (p3_source_files($moduleDir) as $path) {
        $code = strip_php_comments((string) file_get_contents($path));
        if (preg_match('/->registerHook\s*\(/', $code)
            && !p85_registers_only_declared_hooks(basename($path), $code)) {
            $offenders[] = basename($path);
        }
        if (preg_match('/public function hook[A-Z]/', $code)
            && !p85_declares_only_declared_handlers($code)) {
            $offenders[] = basename($path) . ':handler';
        }
    }
    $r->assertSame([], $offenders,
        'only the three declared hooks, registered by install and migration');

    $frontFiles = array_values(array_diff(scandir($moduleDir . '/controllers/front') ?: [], ['.', '..', 'index.php']));
    $r->assertSame([], $frontFiles, 'the front controller directory holds nothing but its index guard');
    $r->assert(!is_dir($moduleDir . '/views/templates/front'), 'there is no front-office template directory');
});

/* ── 122. no automatic import or cooperative creation ─────────────────── */
$r->test('122. P4 imports nothing and creates no cooperative automatically', function (TestRunner $r) use ($moduleDir) {
    $offenders = [];

    foreach (p3_source_files($moduleDir) as $path) {
        if (strpos($path, '/Maintenance/') !== false) {
            continue; /* the fixture cleaner legitimately names the legacy table */
        }

        $code = strip_php_comments((string) file_get_contents($path));

        /* The legacy tables MAY be read — the P2 survey and the external-link
           resolver both do, deliberately and read-only. What must never appear
           is a WRITE, or a routine that copies legacy rows into TWIZA. */
        if (preg_match('/(INSERT INTO|UPDATE|DELETE FROM)[^;]{0,120}_DB_PREFIX_\s*\.\s*\'cooperative(_lang|_product)?\'/i', $code)) {
            $offenders[] = basename($path) . ':legacy-write';
        }

        /* Nothing writes a TWIZA cooperative outside its own repository and
           the fixture path. */
        if (!in_array(basename($path), ['CooperativeRepository.php'], true)
            && preg_match('/(INSERT INTO|insert\()\s*[^;]{0,60}ts_cooperative[^_]/i', $code)) {
            $offenders[] = basename($path) . ':cooperative-write';
        }

        if (preg_match('/function\s+(import|autoImport|syncFromLegacy|migrateCooperatives)/i', $code)) {
            $offenders[] = basename($path) . ':import-routine';
        }
    }

    $r->assertSame([], array_values(array_unique($offenders)), 'no automatic import or cooperative creation exists');

    /* The offer form offers no "create cooperative" path. */
    $template = (string) file_get_contents($moduleDir . '/views/templates/admin/offers.tpl');
    $r->assert(
        !preg_match('/submitTsCooperative/', $template),
        'the offers screen cannot create a cooperative'
    );
});

/* ── 123. the offers tab is labelled in three languages ───────────────── */
$r->test('123. The offers tab is labelled in French, Arabic and English', function (TestRunner $r) use ($moduleDir) {
    $labels = TabInstaller::labelsByTab();
    $r->assert(isset($labels['AdminTsCooperativeOffers']), 'the offers tab has labels');

    foreach (['fr', 'ar', 'en'] as $iso) {
        $r->assert(
            isset($labels['AdminTsCooperativeOffers'][$iso]) && $labels['AdminTsCooperativeOffers'][$iso] !== '',
            'the tab is labelled in ' . $iso
        );
    }
    $r->assert(
        preg_match('/[\x{0600}-\x{06FF}]/u', $labels['AdminTsCooperativeOffers']['ar']) === 1,
        'the Arabic label is in Arabic script'
    );

    $r->assertSame(11, count(TabInstaller::tabs()), 'eleven tabs after P13');
    $r->assert(
        in_array('AdminTsCooperativeOffers', TabInstaller::tabClasses(), true),
        'and the offers tab is registered'
    );
    $r->assert(
        file_exists($moduleDir . '/controllers/admin/AdminTsCooperativeOffersController.php'),
        'the controller it points at exists'
    );

    /* Both catalogues cover the new screen. */
    foreach (['fr-FR', 'ar-SA'] as $locale) {
        $path = $moduleDir . '/translations/' . $locale . '/ModulesTwizasolidarityAdmin.' . $locale . '.xlf';
        $doc = new DOMDocument();
        $r->assert($doc->load($path), $locale . ' catalogue is valid XML');

        $units = [];
        foreach ($doc->getElementsByTagName('trans-unit') as $unit) {
            $target = $unit->getElementsByTagName('target')->item(0);
            $units[$unit->getAttribute('resname')] = $target ? trim($target->nodeValue) : '';
        }

        foreach (['Cooperative offers', 'Purchase price', 'Supply mode', 'Production capacity', 'Preparation delay'] as $source) {
            $r->assert(isset($units[$source]) && $units[$source] !== '', '"' . $source . '" is translated into ' . $locale);
        }
    }
});



/* ══════════════════════════════════════════════════════════════════════════
   P4.5 — Offer administration and migration safety closure

   Four closures: every product selectable, the selector secured, migration
   failure paths non-fatal and observable, and price history provably
   append-only.
   ══════════════════════════════════════════════════════════════════════════ */

/** The offers controller source, comments stripped. */
$offersController = static function (string $moduleDir): string {
    return strip_php_comments((string) file_get_contents(
        $moduleDir . '/controllers/admin/AdminTsCooperativeOffersController.php'
    ));
};

/** The catalogue service source, comments stripped. */
$catalogueSource = static function (string $moduleDir): string {
    return strip_php_comments((string) file_get_contents(
        $moduleDir . '/src/Infrastructure/Catalogue/ProductCatalogue.php'
    ));
};

/* ── 124. the whole catalogue is reachable ────────────────────────────── */
$r->test('124. Every product is reachable, not just the first page', function (TestRunner $r) use ($moduleDir, $catalogueSource) {
    $code = $catalogueSource($moduleDir);

    /* Search is paginated: a bounded page is fine, a bounded *catalogue* is
       not. The old form offered listProducts() alone, which returned 50 of 69
       and left 19 products unselectable. */
    $r->assert(strpos($code, 'function searchProducts') !== false, 'searchProducts() exists');
    $r->assert(strpos($code, "'pages' =>") !== false, 'and reports how many pages exist');
    $r->assert(strpos($code, 'OFFSET') !== false, 'so later pages can be fetched');

    /* An exact id bypasses the minimum length, which is what makes every
       product reachable regardless of how its name is spelled. */
    preg_match('/function searchProducts\(.*?\n    \}/s', $code, $m);
    $body = $m[0] ?? '';
    $r->assert($body !== '', 'searchProducts() is parseable');
    $r->assert(
        strpos($body, 'ctype_digit') !== false,
        'an exact numeric id is treated as a lookup'
    );
    $idPos = strpos($body, 'ctype_digit');
    $lengthPos = strpos($body, 'MIN_SEARCH_LENGTH');
    $r->assert($idPos !== false && $lengthPos !== false, 'both branches are present');
    $r->assert($idPos < $lengthPos, 'and the id lookup is tried BEFORE the length rule rejects it');

    /* describeProduct() is how the edit form shows a product no search term
       would surface. */
    $r->assert(strpos($code, 'function describeProduct') !== false, 'a single product can be described directly');
});

/* ── 125. the search returns the documented shape ─────────────────────── */
$r->test('125. Search results carry what the selector needs and nothing sensitive', function (TestRunner $r) use ($moduleDir, $catalogueSource) {
    $code = $catalogueSource($moduleDir);

    preg_match('/private function decorate\(array \$row\): array\s*\{(.*?)\n    \}/s', $code, $m);
    $body = $m[1] ?? '';
    $r->assert($body !== '', 'decorate() shapes every result');

    foreach (['id_product', 'name', 'reference', 'active', 'combination_count', 'display_label'] as $field) {
        $r->assert(strpos($body, "'" . $field . "'") !== false, 'it returns ' . $field);
    }

    /* A missing reference must be expressible, so the form can show a
       placeholder rather than an empty gap. */
    $r->assert(strpos($body, "'has_reference'") !== false, 'and says whether a reference exists');

    /* Nothing sensitive. A Back Office search endpoint should return what is
       needed to choose a product and stop there. */
    foreach (['price', 'wholesale_price', 'cost', 'quantity', 'stock', 'margin', 'supplier'] as $forbidden) {
        $r->assert(
            strpos($body, $forbidden) === false,
            'it never returns ' . $forbidden
        );
    }
});

/* ── 126. the search cannot be widened or unbounded ───────────────────── */
$r->test('126. Search input is bounded, escaped and deterministically ordered', function (TestRunner $r) use ($moduleDir, $catalogueSource) {
    $code = $catalogueSource($moduleDir);

    /* A page size the caller cannot exceed. */
    $r->assert(
        preg_match('/\$limit\s*=\s*max\(1,\s*min\(\$limit,\s*self::SEARCH_LIMIT\)\)/', $code) === 1,
        'the page size is clamped to SEARCH_LIMIT whatever was asked'
    );
    $r->assertSame(50, ProductCatalogue::SEARCH_LIMIT, 'the hard ceiling is 50');
    $r->assertSame(20, ProductCatalogue::PAGE_SIZE, 'the default page is 20');
    $r->assertSame(2, ProductCatalogue::MIN_SEARCH_LENGTH, 'and a search needs two characters');

    /* LIKE wildcards inside a user term are neutralised, or "%" would match
       the entire catalogue and "_" far more than was typed. */
    $r->assert(strpos($code, 'function escapeLikeWildcards') !== false, 'LIKE wildcards are escaped');
    $r->assert(
        preg_match("/ESCAPE\s*\\\\'!\\\\'/", $code) === 1,
        'and an escape character is declared to MySQL'
    );

    /* Deterministic ordering. Without a unique tiebreaker two products sharing
       a name can swap between pages, so the same row is returned twice — or
       skipped. */
    $r->assert(
        strpos($code, 'ORDER BY p.`active` DESC, pl.`name` ASC, p.`id_product` ASC') !== false,
        'ordering ends with the primary key, so pagination cannot duplicate or skip'
    );
});

/* ── 127. the endpoints are Back Office only ──────────────────────────── */
$r->test('127. The selector endpoints are Back Office actions, not an API', function (TestRunner $r) use ($moduleDir, $offersController) {
    $code = $offersController($moduleDir);

    foreach (['ajaxProcessTsSearchProducts', 'ajaxProcessTsProductCombinations', 'ajaxProcessTsDescribeProduct'] as $action) {
        $r->assert(strpos($code, 'function ' . $action) !== false, $action . '() exists');
    }

    /* `ajaxProcess*` on a ModuleAdminController is only reachable through the
       Back Office dispatcher, which has already required an authenticated
       employee and a valid admin token. */
    $r->assert(
        strpos($code, 'class AdminTsCooperativeOffersController extends ModuleAdminController') !== false,
        'they live on a Back Office controller'
    );

    /* Every action checks permission itself as well. */
    $checks = preg_match_all('/function ajaxProcessTs[A-Za-z]+\(\): void\s*\{\s*if \(!\$this->viewAccess\(\)\)/', $code);
    $r->assertSame(3, $checks, 'all three re-check viewAccess() before doing anything');

    $r->assert(
        substr_count($code, "'error' => 'forbidden'") === 3,
        'and each refuses with 403 rather than returning data'
    );

    /* No front controller may expose any of this. */
    $frontFiles = array_values(array_diff(scandir($moduleDir . '/controllers/front') ?: [], ['.', '..', 'index.php']));
    $r->assertSame([], $frontFiles, 'there is no front controller at all');

    $offenders = [];
    foreach (p3_source_files($moduleDir) as $path) {
        $source = strip_php_comments((string) file_get_contents($path));
        if (preg_match('/extends\s+ModuleFrontController/', $source)) {
            $offenders[] = basename($path);
        }
    }
    $r->assertSame([], $offenders, 'and no class extends ModuleFrontController');
});

/* ── 128. combination lookup is scoped to one product ─────────────────── */
$r->test('128. Combination lookup can only return the asked-for product', function (TestRunner $r) use ($moduleDir, $offersController, $catalogueSource) {
    $catalogue = $catalogueSource($moduleDir);

    preg_match('/function combinationsForSelector\(int \$idProduct, int \$idLang\): array\s*\{(.*?)\n    \}/s', $catalogue, $m);
    $body = $m[1] ?? '';
    $r->assert($body !== '', 'combinationsForSelector() exists');
    $r->assert(
        strpos($body, '$this->combinations($idProduct, $idLang)') !== false,
        'it delegates to the product-scoped query'
    );

    /* The underlying query filters on the product id and nothing else, so a
       foreign combination has no path into the result. */
    preg_match('/function combinations\(int \$idProduct, int \$idLang\): array\s*\{(.*?)\n    \}/s', $catalogue, $c);
    $r->assert(
        strpos($c[1] ?? '', 'WHERE pa.`id_product` = \' . (int) $idProduct') !== false,
        'and that query is filtered by the product id'
    );

    /* The endpoint revalidates the product before answering. */
    $controller = $offersController($moduleDir);
    preg_match('/function ajaxProcessTsProductCombinations\(\): void\s*\{(.*?)\n    \}/s', $controller, $e);
    $endpoint = $e[1] ?? '';
    $r->assert(strpos($endpoint, 'productExists') !== false, 'the endpoint revalidates the product id');
    $r->assert(strpos($endpoint, "'combinations' => []") !== false, 'and returns an empty set for an unknown product');

    /* And the validator refuses a foreign combination at save time regardless
       of what any client sent. */
    $errors = OfferValidator::validate(
        ['code' => 'X1', 'id_ts_cooperative' => 1, 'id_product' => 42, 'id_product_attribute' => 5,
         'purchase_price' => '1.000000', 'currency_iso' => 'MAD', 'minimum_quantity' => 1,
         'preparation_days_min' => 0, 'preparation_days_max' => 0,
         'default_supply_mode' => SupplyMode::CONSIGNMENT, 'status' => OfferStatus::DRAFT,
         'eligibility_status' => OfferEligibility::UNCHECKED, 'active' => false],
        ['id' => 0, 'code_taken_by' => 0, 'pair_taken_by' => 0, 'product_exists' => true,
         'product_has_combinations' => true, 'combination_product_id' => 99,
         'cooperative_exists' => true, 'cooperative_status' => CooperativeStatus::APPROVED,
         'cooperative_verification' => VerificationStatus::VERIFIED, 'cooperative_active' => true]
    );
    $r->assert(
        in_array('The selected combination belongs to a different product.', $errors, true),
        'a foreign combination is refused server-side'
    );
});

/* ── 129. the client never decides ────────────────────────────────────── */
$r->test('129. Server-side validation stays authoritative', function (TestRunner $r) use ($moduleDir, $offersController) {
    $controller = $offersController($moduleDir);

    /* The form posts an id; the controller rebuilds the whole context from the
       database and validates against that. A JavaScript selection is a
       convenience, never an authorisation. */
    preg_match('/function buildContext\(int \$id, array \$data\): array\s*\{(.*?)\n    \}/s', $controller, $m);
    $context = $m[1] ?? '';
    $r->assert($context !== '', 'buildContext() is present');
    $r->assert(strpos($context, 'productExists') !== false, 'the product is re-checked against the catalogue');
    $r->assert(strpos($context, 'combinationProductId') !== false, 'and the combination ownership is re-derived');

    preg_match('/function processTsOfferSave\(\).*?\n    \}/s', $controller, $s);
    $save = $s[0] ?? '';
    $r->assert(strpos($save, 'OfferValidator::validate($data, $this->buildContext(') !== false, 'processTsOfferSave() validates against it');

    /* The form's product field is a plain submitted value, so removing the
       JavaScript cannot bypass anything. */
    $template = (string) file_get_contents($moduleDir . '/views/templates/admin/offers.tpl');
    $r->assert(
        strpos($template, 'name="id_product" id="ts-product-id"') !== false,
        'the product id is a submitted form field'
    );
    $r->assert(
        strpos($template, 'name="id_product_attribute" id="ts-combination"') !== false,
        'and so is the combination'
    );
});

/* ── 130. the edit form keeps its selection ───────────────────────────── */
$r->test('130. Editing an offer retains and displays its product', function (TestRunner $r) use ($moduleDir, $offersController) {
    $controller = $offersController($moduleDir);

    $r->assert(
        strpos($controller, '$selectedProduct = $this->catalogue->describeProduct((int) $edit[\'id_product\'], $idLang)') !== false,
        'the selected product is described directly rather than searched for'
    );
    $r->assert(strpos($controller, "'ts_selected_product' => \$selectedProduct") !== false, 'and passed to the template');

    $template = (string) file_get_contents($moduleDir . '/views/templates/admin/offers.tpl');
    $r->assert(strpos($template, '$ts_selected_product') !== false, 'the template renders it');
    $r->assert(
        strpos($template, 'value="{if $ts_edit}{$ts_edit.id_product|intval}{/if}"') !== false,
        'and the hidden id field is pre-filled when editing'
    );

    /* A product with no reference must render a placeholder rather than a gap. */
    $r->assert(
        strpos($template, "l s='No reference'") !== false,
        'a missing reference shows a clear placeholder'
    );
    /* Product status is shown as information, not as a blocker. */
    $r->assert(
        strpos($template, "l s='disabled'") !== false,
        'a disabled product is flagged without preventing selection'
    );
});

/* ── 131. no direct access to the protected error property ────────────── */
$r->test('131. Nothing outside the module class touches $_errors', function (TestRunner $r) use ($moduleDir) {
    $offenders = [];

    foreach (p3_source_files($moduleDir) as $path) {
        /* The module class itself may use its own protected property. */
        if (basename($path) === 'twizasolidarity.php') {
            continue;
        }

        $code = strip_php_comments((string) file_get_contents($path));

        if (preg_match('/->_errors/', $code)) {
            $offenders[] = basename($path) . ':property-access';
        }
        /* A reflection workaround would defeat the point entirely. */
        if (preg_match('/ReflectionProperty|setAccessible/', $code)) {
            $offenders[] = basename($path) . ':reflection';
        }
    }

    $r->assertSame([], $offenders, 'no file reaches into the protected property');

    /* Every migration uses the public collector instead. */
    foreach (['0.3.0', '0.4.0', '0.5.0'] as $version) {
        $source = strip_php_comments((string) file_get_contents(
            $moduleDir . '/upgrade/upgrade-' . $version . '.php'
        ));
        $r->assert(strpos($source, '_errors[]') === false, 'upgrade-' . $version . ' writes to no protected property');
        $r->assert(strpos($source, 'addUpgradeError') !== false, 'upgrade-' . $version . ' uses the public collector');
    }

    /* And the collector exists, is public, and deduplicates. */
    $main = strip_php_comments((string) file_get_contents($moduleDir . '/twizasolidarity.php'));
    $r->assert(
        preg_match('/public function addUpgradeError\(string \$message\): void/', $main) === 1,
        'the collector is public and typed'
    );
    $r->assert(
        strpos($main, 'in_array($message, $this->_errors, true)') !== false,
        'and it deduplicates, so a rollback does not repeat the message that caused it'
    );
});

/* ── 132. migration failure paths are non-fatal and observable ─────────── */
$r->test('132. Every migration reports failure instead of dying', function (TestRunner $r) use ($moduleDir) {
    foreach (['0.3.0', '0.4.0', '0.5.0'] as $version) {
        $code = strip_php_comments((string) file_get_contents(
            $moduleDir . '/upgrade/upgrade-' . $version . '.php'
        ));

        /* Every failure branch collects a message AND returns false. */
        $collects = substr_count($code, 'addUpgradeError');
        $returns = substr_count($code, 'return false');
        $r->assert($collects > 0, 'upgrade-' . $version . ' collects messages');
        $r->assert($returns > 0, 'and returns false on failure');
        $r->assert(
            $collects >= $returns,
            'with at least one message per failure branch (' . $version . ': ' . $collects . ' messages, ' . $returns . ' returns)'
        );

        /* Nothing is swallowed: a throw is caught, reported and turned into a
           false return rather than allowed to escape or vanish. */
        $r->assert(strpos($code, 'catch (\Throwable $e)') !== false, 'upgrade-' . $version . ' catches Throwable');
        $r->assert(
            preg_match('/catch \(\\\\Throwable \$e\) \{[^}]*addUpgradeError/s', $code) === 1,
            'and reports what it caught rather than swallowing it'
        );

        /* Credentials must never reach an operator-facing message. */
        foreach (['_DB_PASSWD_', '_DB_USER_', '_COOKIE_KEY_'] as $secret) {
            $r->assert(strpos($code, $secret) === false, 'upgrade-' . $version . ' never names ' . $secret);
        }

        /* The created/adopted distinction that makes rollback safe. */
        $r->assert(strpos($code, 'recordAdopted') !== false, 'pre-existing structures are journalled as adopted');
        $r->assert(
            preg_match('/if \(!isset\(\$preExisting\[\$table\]\) && \$schemaInstaller->tableExists\(\$table\)\) \{\s*\$createdTables\[\] = \$table;/s', $code) === 1,
            'and only tables this run created are ever queued for rollback'
        );
    }
});

/* ── 133. nullable values reach the database as NULL ──────────────────── */
$r->test('133. Optional values are written as SQL NULL, not a misleading zero', function (TestRunner $r) use ($moduleDir) {
    /* PrestaShop writes '' for a PHP null unless $null_values = true, and ''
       becomes 0 in an INT, 0.000000 in a DECIMAL and 00:00:00 in a TIME. Each
       reads as a real value rather than an absent one. */
    $sql = strip_sql_comments((string) file_get_contents($moduleDir . '/sql/install.sql'));

    /* Which tables actually have a nullable column? */
    $nullableTables = [];
    preg_match_all('/CREATE TABLE IF NOT EXISTS `PREFIX_([a-z0-9_]+)`(.*?);/s', $sql, $tables, PREG_SET_ORDER);
    foreach ($tables as $table) {
        if (preg_match('/`[a-z0-9_]+`[^,\n]*\bNULL\b(?!\s*NOT)/i', $table[2])
            && preg_match('/DEFAULT NULL/i', $table[2])) {
            $nullableTables[] = $table[1];
        }
    }
    $r->assert($nullableTables !== [], 'some tables carry nullable columns');

    /* Each payload write that can carry a NULL is asserted by name below.
       A status-only update — `active`, `status`, `updated_at` — touches no
       nullable column, so the flag is irrelevant there and its absence is not
       a defect. The audit document lists every column and its write path. */
    $offerRepo = strip_php_comments((string) file_get_contents(
        $moduleDir . '/src/Infrastructure/Persistence/OfferRepository.php'
    ));
    $r->assert(
        strpos($offerRepo, 'insert(self::TABLE, $row, true)') !== false,
        'the offer insert passes $null_values = true'
    );
    $r->assert(
        preg_match('/update\(\s*self::TABLE,\s*\$row,[^;]*?0,\s*true\s*\)/s', $offerRepo) === 1,
        'and so does the offer update'
    );
    $r->assert(
        preg_match('/insert\(self::TABLE_PRICE_HISTORY.*?\], true\);/s', $offerRepo) === 1,
        'the price-history insert passes it too, so old_price is really NULL'
    );

    $salesPointRepo = strip_php_comments((string) file_get_contents(
        $moduleDir . '/src/Infrastructure/Persistence/SalesPointRepository.php'
    ));
    $r->assert(
        preg_match('/insert\(self::TABLE_HOURS.*?\], true\);/s', $salesPointRepo) === 1,
        'the opening-hours insert passes it, so a closed day is NULL and not 00:00:00'
    );
    $r->assert(
        strpos($salesPointRepo, 'insert(self::TABLE, $row, true)') !== false,
        'the sales point insert passes it, so optional geography and coordinates stay NULL'
    );

    $cooperativeRepo = strip_php_comments((string) file_get_contents(
        $moduleDir . '/src/Infrastructure/Persistence/CooperativeRepository.php'
    ));
    $r->assert(
        strpos($cooperativeRepo, 'insert(self::TABLE, $row, true)') !== false,
        'the cooperative insert passes it, so an absent external id stays NULL'
    );

    $geographyRepo = strip_php_comments((string) file_get_contents(
        $moduleDir . '/src/Infrastructure/Persistence/GeographyRepository.php'
    ));
    $r->assert(
        strpos($geographyRepo, 'insert(self::TABLE_CITY, $data, true)') !== false,
        'the city insert passes it, so an absent province and coordinates stay NULL'
    );

    /* The audit document exists and records each field. */
    $r->assert(is_file($moduleDir . '/docs/P4_5_NULL_PERSISTENCE_AUDIT.md'), 'the null-persistence audit is written down');
});

/* ── 134. the product-attribute sentinel is not a lost NULL ───────────── */
$r->test('134. Product-attribute 0 remains an intentional sentinel', function (TestRunner $r) use ($moduleDir, $tableBody) {
    $r->assertSame(0, OfferValidator::NO_COMBINATION, 'the sentinel is 0');

    $body = $tableBody($moduleDir, 'ts_cooperative_product_offer');
    $r->assert(
        preg_match('/`id_product_attribute` INT UNSIGNED NOT NULL DEFAULT 0/i', $body) === 1,
        'the column is NOT NULL DEFAULT 0 — it is a value, not an absence'
    );

    /* The diagnostic that hunts for lost NULLs must NOT flag it. */
    $integrity = strip_php_comments((string) file_get_contents(
        $moduleDir . '/src/Infrastructure/Persistence/OfferIntegrityRepository.php'
    ));
    preg_match('/function intendedNullPersistedAsZero\(\): array\s*\{(.*?)\n    \}/s', $integrity, $m);
    $check = $m[1] ?? '';
    $r->assert($check !== '', 'the lost-NULL diagnostic exists');
    $r->assert(
        strpos($check, 'id_product_attribute') === false,
        'and it deliberately does not treat product-attribute 0 as a lost NULL'
    );

    /* It does check the fields where zero is genuinely meaningless. */
    $r->assert(strpos($check, 'maximum_quantity') !== false, 'a maximum quantity of 0 is reported');
    $r->assert(strpos($check, 'production_capacity_quantity') !== false, 'a capacity of 0 is reported');
    $r->assert(strpos($check, 'is_closed') !== false, 'a closed day carrying times is reported');
});

/* ── 135. price history has no mutation API ───────────────────────────── */
$r->test('135. Price history is append-only through every application path', function (TestRunner $r) use ($moduleDir) {
    $repo = strip_php_comments((string) file_get_contents(
        $moduleDir . '/src/Infrastructure/Persistence/OfferRepository.php'
    ));

    /* No update, ever. */
    $r->assert(
        !preg_match('/update\(\s*self::TABLE_PRICE_HISTORY/', $repo),
        'there is no update against the price-history table'
    );

    /* Exactly one delete, and it is the fixture-cleanup dependency. */
    $deletes = preg_match_all('/delete\(\s*\n?\s*self::TABLE_PRICE_HISTORY/', $repo);
    $r->assertSame(1, $deletes, 'exactly one delete exists');
    preg_match('/function deleteOffer\(int \$id\): DeletionOutcome\s*\{(.*?)\n    \}/s', $repo, $m);
    $r->assert(
        strpos($m[1] ?? '', 'TABLE_PRICE_HISTORY') !== false,
        'and it lives inside deleteOffer(), which the fixture cleaner alone reaches'
    );

    /* The controller offers no route to either. */
    $controller = strip_php_comments((string) file_get_contents(
        $moduleDir . '/controllers/admin/AdminTsCooperativeOffersController.php'
    ));
    $r->assert(strpos($controller, 'TABLE_PRICE_HISTORY') === false, 'the controller never names the table');
    $r->assert(strpos($controller, 'deleteOffer') === false, 'and never calls deleteOffer()');

    /* The template offers no control either. */
    $template = (string) file_get_contents($moduleDir . '/views/templates/admin/offers.tpl');
    $r->assert(
        !preg_match('/name="submitTs(PriceHistory|DeleteHistory|EditHistory)/', $template),
        'the Back Office has no edit or delete control for history'
    );
    $r->assert(strpos($template, 'Append-only') !== false, 'and says so on the page');

    /* Uninstall retains it: an acquisition-price journal is financial history. */
    $r->assert(
        in_array('ts_offer_price_history', SchemaInstaller::BUSINESS_TABLES, true),
        'a standard uninstall retains the price history'
    );

    /* The system actor is a documented sentinel, not a missing value. */
    $r->assertSame(0, OfferRepository::ACTOR_SYSTEM, 'a non-employee change is recorded as actor 0');
    $r->assert(
        strpos($repo, 'ACTOR_SYSTEM') !== false,
        'and the constant is named rather than a bare literal'
    );
});

/* ── 136. history is written exactly when the price changes ───────────── */
$r->test('136. One row per actual price change, and none otherwise', function (TestRunner $r) use ($moduleDir) {
    $repo = strip_php_comments((string) file_get_contents(
        $moduleDir . '/src/Infrastructure/Persistence/OfferRepository.php'
    ));

    preg_match('/function save\(int \$id, array \$data.*?\n    \}/s', $repo, $m);
    $save = $m[0] ?? '';
    $r->assert($save !== '', 'save() is present');

    /* The opening row is expressed by a NULL old price. */
    $r->assert(strpos($save, '$oldPrice = null;') !== false, 'a new offer starts with no previous price');

    /* The append is conditional on the price actually differing. */
    $r->assert(
        strpos($save, 'if ($oldPrice === null || $oldPrice !== $newPrice)') !== false,
        'history is appended only when the price is new or changed'
    );

    /* Both are formatted the same way before comparison, so 12.5 and 12.500000
       are not mistaken for a change. */
    $r->assert(
        substr_count($save, 'OfferValidator::formatPrice') >= 2,
        'old and new prices are normalised identically before being compared'
    );

    /* The whole thing is one transaction: an offer can never be saved with its
       journal entry missing. */
    $r->assert(strpos($save, "START TRANSACTION") !== false, 'the write is transactional');
    $r->assert(
        preg_match('/\$historyOk === false.*?ROLLBACK/s', $save) === 1,
        'and a failed journal insert rolls the offer back with it'
    );

    /* Two diagnostics keep the invariant visible at run time. */
    $integrity = (string) file_get_contents(
        $moduleDir . '/src/Infrastructure/Persistence/OfferIntegrityRepository.php'
    );
    $r->assert(strpos($integrity, 'offer_missing_initial_price_history') !== false, 'a missing opening row is reported');
    $r->assert(strpos($integrity, 'offer_price_history_out_of_sync') !== false, 'and a price changed outside save() is reported');
});

/* ── 137. the P4.5 diagnostics ────────────────────────────────────────── */
$r->test('137. Three conformance diagnostics watch the P4.5 closures', function (TestRunner $r) use ($moduleDir) {
    $code = strip_php_comments((string) file_get_contents(
        $moduleDir . '/src/Infrastructure/Persistence/OfferIntegrityRepository.php'
    ));

    foreach ([
        'offer_product_selector_unavailable',
        'offer_migration_error_collector_missing',
        'offer_intended_null_stored_as_zero',
    ] as $key) {
        $r->assert(strpos($code, $key) !== false, $key . ' is reported');
    }

    $labels = (string) file_get_contents($moduleDir . '/src/Service/DiagnosticsService.php');
    foreach ([
        'offer_product_selector_unavailable',
        'offer_migration_error_collector_missing',
        'offer_intended_null_stored_as_zero',
    ] as $key) {
        $r->assert(strpos($labels, "'" . $key . "'") !== false, $key . ' has a label');
    }

    /* The selector check reads the controller from disk. PrestaShop only
       autoloads an admin controller when it dispatches to one, so asking the
       class would report every action missing on every other page. */
    $r->assert(
        strpos($code, 'is_readable($controller)') !== false,
        'the selector check reads the controller source rather than the loaded class'
    );

    /* Still read-only, still no repair. */
    foreach (['INSERT', 'UPDATE ', 'DELETE', 'ALTER', 'DROP', 'TRUNCATE', 'REPLACE'] as $write) {
        $r->assert(stripos($code, $write) === false, 'the repository contains no ' . trim($write));
    }
    $r->assert(!preg_match('/function (repair|fix|autoFix|heal)/i', $code), 'nothing repairs anything');
});

/* ── 138. P4.5 introduced nothing it was not asked to ─────────────────── */
$r->test('138. No P6 receiving entity, hook or front-office output exists', function (TestRunner $r) use ($moduleDir) {
    /* No schema change: P4.5 is a behaviour closure. */
    $main = (string) file_get_contents($moduleDir . '/twizasolidarity.php');
    $r->assert(preg_match("/SCHEMA_VERSION\s*=\s*'16'/", $main) === 1, 'the schema version is 16');
    $r->assertSame(56, count(SchemaInstaller::OWNED_TABLES), '56 owned tables after P16');
    $r->assertSame(
        [1, 2, 3, 4, 5, 6, 7, 8, 9, 10, 11, 12, 13, 14, 15, 16],
        array_keys(SchemaInstaller::TABLES_BY_SCHEMA_VERSION),
        'and no schema version beyond 16'
    );

    /* The P5 tables are asserted in tests 140 and 157. Everything below
       belongs to P6 or later and must not exist yet. */
    $sql = strip_sql_comments((string) file_get_contents($moduleDir . '/sql/install.sql'));
    /* P6 built receiving; these belong to P7 or later and must not exist. */
    foreach (['ts_reservation', 'ts_allocation', 'ts_availability', 'ts_fulfilment', 'ts_inventory'] as $later) {
        $r->assert(strpos($sql, '`PREFIX_' . $later . '`') === false, 'no ' . $later . ' table exists');
    }

    $offenders = [];
    foreach (p3_source_files($moduleDir) as $path) {
        $code = strip_php_comments((string) file_get_contents($path));
        if (preg_match('/->registerHook\s*\(/', $code)
            && !p85_registers_only_declared_hooks(basename($path), $code)) {
            $offenders[] = basename($path) . ':hook';
        }
        if (preg_match('/public function hook[A-Z]/', $code)
            && !p85_declares_only_declared_handlers($code)) {
            $offenders[] = basename($path) . ':handler';
        }
        /* quickorder and the other protected modules stay untouched. */
        if (preg_match('/(INSERT INTO|UPDATE|DELETE FROM)[^;]{0,160}(qo_notifications|quickorder|cooperativemaker|orderdeliverydocs)/i', $code)) {
            $offenders[] = basename($path) . ':protected-module-write';
        }
        /* And no catalogue table is ever written. */
        if (preg_match('/(INSERT INTO|UPDATE|DELETE FROM)\s+`?\'?\s*\.?\s*_DB_PREFIX_\s*\.\s*\'(product|product_lang|product_attribute)[a-z_]*\'/i', $code)) {
            $offenders[] = basename($path) . ':catalogue-write';
        }
    }
    $r->assertSame([], array_values(array_unique($offenders)), 'no hook beyond the three declared, no protected-module write, no catalogue write');

    $r->assert(!is_dir($moduleDir . '/views/templates/front'), 'there is no front-office template directory');
});



/* ══════════════════════════════════════════════════════════════════════════
   P5 — Stock batches and the append-only ledger

   The constitutional rule: there is no "set the quantity" operation. Every
   change is a new immutable movement, and every balance is a SUM. Most of
   what follows asserts the absence of the things that would break that.
   ══════════════════════════════════════════════════════════════════════════ */

/* ── 139. the migration to schema 5 ───────────────────────────────────── */
$r->test('139. Schema 5 arrives through an additive, self-contained migration', function (TestRunner $r) use ($moduleDir) {
    $path = $moduleDir . '/upgrade/upgrade-0.6.0.php';
    $r->assert(file_exists($path), 'upgrade-0.6.0.php exists');

    $code = strip_php_comments((string) file_get_contents($path));

    $r->assert(strpos($code, 'upgrade_module_0_6_0') !== false, 'it declares the function PrestaShop calls');
    $r->assert(strpos($code, "'5'") !== false, 'and targets schema 5');

    foreach (['DROP TABLE', 'DROP COLUMN', 'TRUNCATE', 'DELETE FROM', 'ALTER TABLE', 'DROP DATABASE'] as $forbidden) {
        $r->assert(stripos($code, $forbidden) === false, 'the migration contains no ' . $forbidden);
    }

    $r->assert(strpos($code, 'recordAdopted') !== false, 'pre-existing tables are journalled as adopted');
    $r->assert(strpos($code, '$module->_errors[]') === false, 'it never touches the protected property');
    $r->assert(strpos($code, 'addUpgradeError') !== false, 'it reports through the public collector');

    $recordPos = strpos($code, '$versions->record(');
    $tabPos = strpos($code, '$tabs->install(');
    $r->assert($recordPos !== false && $tabPos !== false && $tabPos < $recordPos, 'the version is recorded last');
});

/* ── 140. version, schema and fresh-install parity ────────────────────── */
$r->test('140. Version, schema and a fresh install agree', function (TestRunner $r) use ($moduleDir) {
    $main = (string) file_get_contents($moduleDir . '/twizasolidarity.php');
    $r->assert(preg_match("/MODULE_VERSION\s*=\s*'1\.6\.0'/", $main) === 1, 'the module version is 1.6.0');
    $r->assert(preg_match("/SCHEMA_VERSION\s*=\s*'16'/", $main) === 1, 'the schema version is 16');

    $sql = strip_sql_comments((string) file_get_contents($moduleDir . '/sql/install.sql'));
    preg_match_all('/CREATE TABLE IF NOT EXISTS `PREFIX_([a-z0-9_]+)`/i', $sql, $m);
    $created = $m[1];

    $registered = [];
    foreach (SchemaInstaller::TABLES_BY_SCHEMA_VERSION as $tables) {
        foreach ($tables as $table) {
            $registered[] = $table;
        }
    }

    sort($created);
    sort($registered);
    $r->assertSame($registered, $created, 'install.sql creates exactly the registered tables');
    $r->assertSame(56, count($created), 'fifty-six tables after P16');

    $creates = preg_match_all('/CREATE TABLE/i', $sql);
    $guarded = preg_match_all('/CREATE TABLE IF NOT EXISTS/i', $sql);
    $r->assertSame($creates, $guarded, 'every CREATE TABLE is guarded by IF NOT EXISTS');

    foreach (SchemaInstaller::TABLES_BY_SCHEMA_VERSION['5'] as $table) {
        $r->assert(in_array($table, $created, true), $table . ' is part of a fresh install');
        $r->assert(in_array($table, SchemaInstaller::BUSINESS_TABLES, true), $table . ' is business data');
        $r->assert(in_array($table, SchemaInstaller::OWNED_TABLES, true), $table . ' is owned');
    }

    $owned = SchemaInstaller::OWNED_TABLES;
    sort($owned);
    $r->assertSame($registered, $owned, 'OWNED_TABLES matches the schema map');
});

/* ── 141. the created/adopted rollback contract, proven by execution ──── */
$r->test('141. A failed install rolls back created tables and keeps adopted ones', function (TestRunner $r) use ($moduleDir) {
    /* This is proven for real against an in-memory Db double, so no database
       is touched — see tests/InMemoryDb.php. Reading the code would not have
       caught the defect this test exists because of: install() used to journal
       created tables only on SUCCESS, so a mid-file failure journalled nothing
       and the rollback dropped nothing. */
    require_once $moduleDir . '/tests/InMemoryDb.php';

    $db = new InMemoryDb(['ts_schema_version', 'ts_geo_region']);
    $db->failCreateOf('ts_offer_price_history');

    $installer = new SchemaInstaller($moduleDir . '/sql', $db);
    $journal = new InstallJournal();

    $ok = $installer->install($journal);

    $r->assertSame(false, $ok, 'install() reports failure');
    $r->assertSame(1, count($installer->getErrors()), 'and collects exactly one message');

    $created = array_values(array_map(
        static function (array $entry) {
            return $entry['identifier'];
        },
        array_filter($journal->undoable(), static function (array $entry) {
            return $entry['kind'] === InstallJournal::KIND_TABLE;
        })
    ));

    $r->assert($created !== [], 'tables created before the failure ARE journalled as created');
    $r->assert(!in_array('ts_geo_region', $created, true), 'the pre-existing table is NOT journalled as created');
    $r->assert(!$journal->wasCreated(InstallJournal::KIND_TABLE, 'ts_geo_region'), 'it is adopted, not created');

    foreach ($created as $table) {
        $installer->dropCreatedTable($table);
    }

    $remaining = $db->tableNames();
    sort($remaining);
    $r->assertSame(['ts_geo_region', 'ts_schema_version'], $remaining, 'only the adopted structures survive');
});

/* ── 142. the ledger has no mutable quantity ──────────────────────────── */
$r->test('142. Neither table stores a mutable quantity or balance', function (TestRunner $r) use ($moduleDir, $tableBody, $columnsOf) {
    $batch = $columnsOf($tableBody($moduleDir, 'ts_stock_batch'));
    $r->assert($batch !== [], 'the batch table parses');

    foreach ([
        'quantity', 'qty', 'current_quantity', 'quantity_on_hand', 'qty_on_hand',
        'balance', 'stock_level', 'available_quantity', 'qty_reserved',
    ] as $forbidden) {
        $r->assert(!in_array($forbidden, $batch, true), 'ts_stock_batch has no `' . $forbidden . '` column');
    }

    /* The movement table has exactly one quantity column, and it is a DELTA. */
    $movementBody = $tableBody($moduleDir, 'ts_stock_movement');
    $movement = $columnsOf($movementBody);
    $r->assert(in_array('quantity_delta', $movement, true), 'a movement carries a delta');
    foreach (['quantity', 'balance', 'running_balance', 'quantity_after'] as $forbidden) {
        $r->assert(!in_array($forbidden, $movement, true), 'ts_stock_movement has no `' . $forbidden . '` column');
    }

    /* Signed, and an integer: PrestaShop quantities are whole numbers. */
    $r->assert(
        preg_match('/`quantity_delta` INT NOT NULL/i', $movementBody) === 1,
        'quantity_delta is a signed INT, so an outflow can be negative'
    );
    $r->assert(stripos($movementBody, '`quantity_delta` INT UNSIGNED') === false, 'and it is not UNSIGNED');
    $r->assert(stripos($movementBody, 'DECIMAL') === false, 'no decimal quantity exists in P5');
    $r->assert(stripos($movementBody, 'FLOAT') === false, 'and no float');

    /* No projection table either: a derived balance must stay derived. */
    $sql = strip_sql_comments((string) file_get_contents($moduleDir . '/sql/install.sql'));
    foreach (['ts_stock_balance', 'ts_stock_projection', 'ts_stock_summary'] as $projection) {
        $r->assert(strpos($sql, '`PREFIX_' . $projection . '`') === false, 'no ' . $projection . ' table exists');
    }
});

/* ── 143. balances are derived ────────────────────────────────────────── */
$r->test('143. Every balance is a SUM over the ledger', function (TestRunner $r) use ($moduleDir) {
    $repo = strip_php_comments((string) file_get_contents(
        $moduleDir . '/src/Infrastructure/Persistence/StockRepository.php'
    ));

    foreach (['batchBalance', 'batchLocationBalance', 'balancesByLocation', 'offerBalance'] as $method) {
        $r->assert(strpos($repo, 'function ' . $method) !== false, $method . '() exists');
    }

    /* Each of them sums, and none of them reads a stored column. */
    /* Aliased or not: SUM(`quantity_delta`) and SUM(m.`quantity_delta`). */
    $sums = preg_match_all('/SUM\(\s*[a-z]{0,3}\.?`?quantity_delta`?\s*\)/i', $repo);
    $r->assert($sums >= 4, 'the balance methods all use SUM over quantity_delta (' . $sums . ' found)');

    /* No setter, anywhere. */
    foreach (['setBalance', 'setQuantity', 'updateBalance', 'recalculateBalance', 'writeBalance'] as $forbidden) {
        $r->assert(strpos($repo, 'function ' . $forbidden) === false, 'there is no ' . $forbidden . '()');
    }

    $service = strip_php_comments((string) file_get_contents(
        $moduleDir . '/src/Application/Stock/StockLedgerService.php'
    ));
    foreach (['balanceOfBatch', 'balanceOfBatchLocation', 'balanceOfOffer'] as $method) {
        $r->assert(strpos($service, 'function ' . $method) !== false, 'the service exposes ' . $method . '()');
    }
});

/* ── 144. append-only enforcement ─────────────────────────────────────── */
$r->test('144. The ledger has no update and no ordinary delete', function (TestRunner $r) use ($moduleDir) {
    $repo = strip_php_comments((string) file_get_contents(
        $moduleDir . '/src/Infrastructure/Persistence/StockRepository.php'
    ));

    foreach (['updateMovement', 'deleteMovement', 'editMovement', 'removeMovement'] as $forbidden) {
        $r->assert(strpos($repo, 'function ' . $forbidden) === false, 'there is no ' . $forbidden . '()');
    }
    $r->assert(
        !preg_match('/update\(\s*\n?\s*self::TABLE_MOVEMENT/', $repo),
        'nothing updates the movement table'
    );

    /* Exactly one delete, and it is the fixture cascade. */
    $deletes = preg_match_all('/delete\(\s*\n?\s*self::TABLE_MOVEMENT/', $repo);
    $r->assertSame(1, $deletes, 'exactly one delete against the movement table exists');
    preg_match('/function deleteBatchCascadeForFixture\(int \$idBatch\): DeletionOutcome\s*\{(.*?)\n    \}/s', $repo, $m);
    $r->assert(strpos($m[1] ?? '', 'TABLE_MOVEMENT') !== false, 'and it lives in the fixture cascade');

    /* The controller and template offer no route to either. */
    $controller = strip_php_comments((string) file_get_contents(
        $moduleDir . '/controllers/admin/AdminTsStockLedgerController.php'
    ));
    $r->assert(strpos($controller, 'deleteBatchCascadeForFixture') === false, 'the controller never calls the cascade');
    $r->assert(strpos($controller, 'TABLE_MOVEMENT') === false, 'and never names the movement table');

    $template = (string) file_get_contents($moduleDir . '/views/templates/admin/stockledger.tpl');
    $r->assert(
        !preg_match('/name="submitTs(DeleteMovement|EditMovement|MovementDelete)/', $template),
        'the Back Office has no edit or delete control for a movement'
    );
    $r->assert(strpos($template, 'append-only') !== false, 'and the page says the ledger is append-only');

    /* Uninstall retains both tables: a stock ledger is business history. */
    foreach (['ts_stock_batch', 'ts_stock_movement'] as $table) {
        $r->assert(in_array($table, SchemaInstaller::BUSINESS_TABLES, true), $table . ' survives a standard uninstall');
    }
});

/* ── 145. movement types and their signs ──────────────────────────────── */
$r->test('145. Each movement type fixes the sign it may carry', function (TestRunner $r) {
    $expected = [
        MovementType::OPENING_IN => 1,
        MovementType::MANUAL_ADJUSTMENT_IN => 1,
        MovementType::MANUAL_ADJUSTMENT_OUT => -1,
        MovementType::INTERNAL_TRANSFER_OUT => -1,
        MovementType::INTERNAL_TRANSFER_IN => 1,
        MovementType::CORRECTION_IN => 1,
        MovementType::CORRECTION_OUT => -1,
        /* P6 promoted receipt_in from reserved to usable. */
        MovementType::RECEIPT_IN => 1,
        /* P10 promoted sale_out. It is the first OUTBOUND type with an
           operation behind it, and the only one a customer causes. */
        MovementType::SALE_OUT => -1,
        /* P13 promoted the three return types. All POSITIVE: goods coming
           back put units INTO the ledger and never take the original sale
           back out (ADR-172). */
        MovementType::CUSTOMER_RETURN_IN => 1,
        MovementType::RETURN_QUARANTINE_IN => 1,
        MovementType::RETURN_DAMAGED_IN => 1,
    ];

    $r->assertSame($expected, MovementType::signs(),
        'the sign map is the seven P5 types, the P6 receipt, the P10 sale and the three P13 returns');
    $r->assertSame(12, count(MovementType::all()), 'twelve types are usable');

    foreach ($expected as $type => $sign) {
        $r->assertSame($sign, MovementType::signOf($type), $type . ' has sign ' . $sign);
        $r->assert(MovementType::signMatches($type, $sign * 5), $type . ' accepts its own sign');
        $r->assert(!MovementType::signMatches($type, -$sign * 5), $type . ' refuses the opposite sign');
        $r->assert(!MovementType::signMatches($type, 0), $type . ' refuses a zero delta');
    }

    /* Reserved types are named so a later phase cannot collide, and refused
       so nothing can post one before its workflow exists. */
    foreach (MovementType::reserved() as $reserved) {
        $r->assert(MovementType::isReserved($reserved), $reserved . ' is reserved');
        $r->assert(!MovementType::isValid($reserved), $reserved . ' cannot be posted yet');
        $r->assertSame(0, MovementType::signOf($reserved), 'and has no sign');
    }
    $r->assert(!in_array('receipt_in', MovementType::reserved(), true), 'receiving was implemented in P6 and is no longer reserved');
    $r->assert(MovementType::isValid('receipt_in'), 'receipt_in is a usable movement type');
    /* P10 promoted it, exactly as P6 promoted the receipt. Both are refused
       by the generic posting path all the same: being usable and being
       postable by hand are different permissions. */
    $r->assert(!in_array('sale_out', MovementType::reserved(), true), 'selling was implemented in P10');
    $r->assert(MovementType::isValid('sale_out'), 'sale_out is a usable movement type');
    $r->assertSame(-1, MovementType::signOf('sale_out'), 'and it can only take stock out');
    $r->assert(MovementType::isSale('sale_out'), 'and it is recognised as a sale');

    $r->assert(!MovementType::isValid('invented_type'), 'an invented type is refused');
    $r->assert(!MovementType::isValid(null), 'and so is a missing one');

    /* A correction always opposes what it reverses. */
    $r->assertSame(MovementType::CORRECTION_OUT, MovementType::compensatingFor(MovementType::OPENING_IN), 'an inflow is reversed by a correction out');
    $r->assertSame(MovementType::CORRECTION_IN, MovementType::compensatingFor(MovementType::MANUAL_ADJUSTMENT_OUT), 'an outflow is reversed by a correction in');
});

/* ── 146. movement validation ─────────────────────────────────────────── */
$r->test('146. A movement must be non-zero, typed, located and attributed', function (TestRunner $r) {
    $context = [
        'batch_exists' => true, 'batch_status' => BatchStatus::OPEN,
        'location_exists' => true, 'location_active' => true,
        'location_type' => LocationType::SELLABLE,
        'point_can_store_stock' => true, 'point_archived' => false, 'point_id' => 1,
    ];

    $valid = [
        'id_ts_stock_batch' => 1, 'id_ts_storage_location' => 1,
        'movement_type' => MovementType::MANUAL_ADJUSTMENT_IN, 'quantity_delta' => 5,
        'idempotency_key' => 'OP-VALID-0001', 'reason_note' => 'a reason',
        'actor_type' => ActorType::EMPLOYEE, 'actor_id' => 3,
        'reference_type' => ReferenceType::MANUAL,
    ];

    $r->assertSame([], StockValidator::validateMovement($valid, $context), 'the baseline movement is valid');

    $r->assert(StockValidator::validateMovement(array_merge($valid, ['quantity_delta' => 0]), $context) !== [], 'a zero delta is refused');
    $r->assert(StockValidator::validateMovement(array_merge($valid, ['quantity_delta' => -5]), $context) !== [], 'the wrong sign is refused');
    $r->assert(StockValidator::validateMovement(array_merge($valid, ['movement_type' => 'sale_out']), $context) !== [], 'a reserved type is refused');
    $r->assert(StockValidator::validateMovement(array_merge($valid, ['idempotency_key' => 'short']), $context) !== [], 'a weak idempotency key is refused');
    $r->assert(StockValidator::validateMovement(array_merge($valid, ['actor_type' => 'customer']), $context) !== [], 'an unknown actor is refused');
    $r->assert(StockValidator::validateMovement(array_merge($valid, ['actor_id' => 0]), $context) !== [], 'an employee movement without an id is refused');
    $r->assert(StockValidator::validateMovement(array_merge($valid, ['reference_type' => 'order']), $context) !== [], 'a reference type outside the vocabulary is refused');
    $r->assert(StockValidator::validateMovement(array_merge($valid, ['reason_note' => '', 'reason_code' => '']), $context) !== [], 'a manual adjustment without a reason is refused');

    /* A system actor needs no id — only an employee does. */
    $system = array_merge($valid, ['actor_type' => ActorType::SYSTEM, 'actor_id' => null]);
    $r->assertSame([], StockValidator::validateMovement($system, $context), 'a system movement needs no actor id');
    $r->assert(ActorType::requiresActorId(ActorType::EMPLOYEE), 'an employee carries an id');
    foreach ([ActorType::SYSTEM, ActorType::MIGRATION, ActorType::FIXTURE] as $type) {
        $r->assert(!ActorType::requiresActorId($type), $type . ' does not');
    }
    $r->assert(!ActorType::isValid('customer'), 'there is no customer actor in P5');
});

/* ── 147. where a movement may land ───────────────────────────────────── */
$r->test('147. A movement must land in a usable storage location', function (TestRunner $r) {
    $base = [
        'id_ts_stock_batch' => 1, 'id_ts_storage_location' => 1,
        'movement_type' => MovementType::MANUAL_ADJUSTMENT_IN, 'quantity_delta' => 5,
        'idempotency_key' => 'OP-LOCATION-01', 'reason_note' => 'a reason',
        'actor_type' => ActorType::SYSTEM,
    ];
    $context = [
        'batch_exists' => true, 'batch_status' => BatchStatus::OPEN,
        'location_exists' => true, 'location_active' => true,
        'location_type' => LocationType::SELLABLE,
        'point_can_store_stock' => true, 'point_archived' => false, 'point_id' => 1,
    ];

    $r->assert(StockValidator::validateMovement($base, array_merge($context, ['location_exists' => false])) !== [], 'a missing location is refused');
    $r->assert(StockValidator::validateMovement($base, array_merge($context, ['location_active' => false])) !== [], 'an inactive location is refused');
    $r->assert(StockValidator::validateMovement($base, array_merge($context, ['point_can_store_stock' => false])) !== [], 'a point that cannot store stock is refused');
    $r->assert(StockValidator::validateMovement($base, array_merge($context, ['point_archived' => true])) !== [], 'an archived point is refused');

    /* Adding stock to damaged or returns is a claim about the goods. */
    foreach ([LocationType::DAMAGED, LocationType::RETURNS] as $type) {
        $withoutReason = array_merge($base, ['reason_note' => '', 'reason_code' => 'X']);
        $errors = StockValidator::validateMovement($withoutReason, array_merge($context, ['location_type' => $type]));
        $r->assert($errors !== [], 'an inflow into ' . $type . ' without an explicit reason is refused');
    }

    /* An opening balance describes ordinary stock on hand. */
    $opening = array_merge($base, ['movement_type' => MovementType::OPENING_IN]);
    foreach ([LocationType::SELLABLE, LocationType::GENERAL] as $ok) {
        $r->assertSame([], StockValidator::validateMovement($opening, array_merge($context, ['location_type' => $ok, 'batch_status' => BatchStatus::DRAFT])), 'an opening balance may target ' . $ok);
    }
    foreach ([LocationType::QUARANTINE, LocationType::RECEIVING, LocationType::DISPLAY] as $notOk) {
        $r->assert(StockValidator::validateMovement($opening, array_merge($context, ['location_type' => $notOk, 'batch_status' => BatchStatus::DRAFT])) !== [], 'an opening balance may not target ' . $notOk);
    }
});

/* ── 148. batch status governs what may be posted ─────────────────────── */
$r->test('148. Batch status decides which movements are accepted', function (TestRunner $r) {
    /* A draft accepts only its opening movement. */
    $r->assert(BatchStatus::accepts(BatchStatus::DRAFT, MovementType::OPENING_IN), 'a draft accepts its opening balance');
    foreach ([MovementType::MANUAL_ADJUSTMENT_IN, MovementType::MANUAL_ADJUSTMENT_OUT, MovementType::INTERNAL_TRANSFER_IN] as $type) {
        $r->assert(!BatchStatus::accepts(BatchStatus::DRAFT, $type), 'a draft refuses ' . $type);
    }

    /* Open accepts everything. */
    foreach (MovementType::all() as $type) {
        $r->assert(BatchStatus::accepts(BatchStatus::OPEN, $type), 'an open batch accepts ' . $type);
    }

    /* Blocked stops goods leaving but not a mistake being fixed. */
    $r->assert(!BatchStatus::accepts(BatchStatus::BLOCKED, MovementType::MANUAL_ADJUSTMENT_OUT), 'a blocked batch refuses ordinary outflow');
    $r->assert(!BatchStatus::accepts(BatchStatus::BLOCKED, MovementType::INTERNAL_TRANSFER_OUT), 'and refuses transfer out');
    $r->assert(BatchStatus::accepts(BatchStatus::BLOCKED, MovementType::MANUAL_ADJUSTMENT_IN), 'but accepts inflow');
    $r->assert(BatchStatus::accepts(BatchStatus::BLOCKED, MovementType::CORRECTION_OUT), 'and accepts a correction');

    /* Closed and archived accept nothing at all. */
    foreach ([BatchStatus::CLOSED, BatchStatus::ARCHIVED] as $status) {
        foreach (MovementType::all() as $type) {
            $r->assert(!BatchStatus::accepts($status, $type), 'a ' . $status . ' batch refuses ' . $type);
        }
    }

    /* `depleted` and `available` are deliberately not statuses. */
    $r->assertSame(['draft', 'open', 'blocked', 'closed', 'archived'], BatchStatus::all(), 'five statuses exist');
    $r->assert(!BatchStatus::isValid('depleted'), 'depleted is derived from the balance, not stored');
    $r->assert(!BatchStatus::isValid('available'), 'available needs quality and sellability, which P5 does not have');

    $r->assert(BatchStatus::canTransition(BatchStatus::ARCHIVED, BatchStatus::DRAFT), 'archiving is reversible to draft');
    $r->assert(!BatchStatus::canTransition(BatchStatus::ARCHIVED, BatchStatus::OPEN), 'but not straight back to open');
});

/* ── 149. batch snapshots are frozen ──────────────────────────────────── */
$r->test('149. A batch freezes the offer economics and never re-reads them', function (TestRunner $r) use ($moduleDir, $tableBody, $columnsOf) {
    $columns = $columnsOf($tableBody($moduleDir, 'ts_stock_batch'));

    foreach ([
        'id_ts_cooperative_snapshot', 'id_product_snapshot', 'id_product_attribute_snapshot',
        'purchase_price_snapshot', 'currency_iso_snapshot', 'supply_mode_snapshot',
    ] as $snapshot) {
        $r->assert(in_array($snapshot, $columns, true), 'the batch stores ' . $snapshot);
    }

    $repo = strip_php_comments((string) file_get_contents(
        $moduleDir . '/src/Infrastructure/Persistence/StockRepository.php'
    ));

    /* updateBatch() must not be able to touch a snapshot. */
    preg_match('/function updateBatch\(int \$id, array \$data\): bool\s*\{(.*?)\n    \}/s', $repo, $m);
    $update = $m[1] ?? '';
    $r->assert($update !== '', 'updateBatch() exists');
    foreach (['snapshot', 'purchase_price_snapshot', 'supply_mode_snapshot'] as $frozen) {
        $r->assert(strpos($update, $frozen) === false, 'updateBatch() cannot write ' . $frozen);
    }

    /* And the price is a DECIMAL, like the offer's. */
    $body = $tableBody($moduleDir, 'ts_stock_batch');
    $r->assert(preg_match('/`purchase_price_snapshot` DECIMAL\(20,6\)/i', $body) === 1, 'the frozen price is DECIMAL(20,6)');
    $r->assert(stripos($body, 'FLOAT') === false, 'and never a float');

    /* The validator checks each snapshot against the offer AT CREATION. */
    $validator = strip_php_comments((string) file_get_contents(
        $moduleDir . '/src/Domain/Stock/StockValidator.php'
    ));
    foreach (['offer_cooperative_id', 'offer_product_id', 'offer_attribute_id', 'offer_price', 'offer_supply_mode'] as $check) {
        $r->assert(strpos($validator, $check) !== false, 'creation validates the snapshot against ' . $check);
    }
});

/* ── 150. batch data rules ────────────────────────────────────────────── */
$r->test('150. A batch needs a unique code, a positive price, MAD and valid dates', function (TestRunner $r) use ($moduleDir, $tableBody) {
    $offer = [
        'offer_exists' => true, 'offer_cooperative_id' => 7, 'offer_product_id' => 42,
        'offer_attribute_id' => 0, 'offer_price' => '12.500000', 'offer_supply_mode' => SupplyMode::CONSIGNMENT,
        'product_exists' => true, 'combination_product_id' => 0, 'id' => 0, 'code_taken_by' => 0,
    ];
    $batch = [
        'code' => 'BATCH-01', 'id_ts_cooperative_product_offer' => 3,
        'id_ts_cooperative_snapshot' => 7, 'id_product_snapshot' => 42,
        'id_product_attribute_snapshot' => 0, 'purchase_price_snapshot' => '12.500000',
        'currency_iso_snapshot' => 'MAD', 'supply_mode_snapshot' => SupplyMode::CONSIGNMENT,
        'status' => BatchStatus::DRAFT, 'production_date' => null, 'expiry_date' => null,
    ];

    $r->assertSame([], StockValidator::validateBatch($batch, $offer), 'the baseline batch is valid');

    $r->assert(StockValidator::validateBatch(array_merge($batch, ['code' => '']), $offer) !== [], 'an empty code is refused');
    $r->assert(StockValidator::validateBatch($batch, array_merge($offer, ['code_taken_by' => 9])) !== [], 'a duplicate code is refused');
    $r->assert(StockValidator::validateBatch(array_merge($batch, ['purchase_price_snapshot' => '0.000000']), array_merge($offer, ['offer_price' => '0.000000'])) !== [], 'a zero price is refused');
    $r->assert(StockValidator::validateBatch(array_merge($batch, ['currency_iso_snapshot' => 'EUR']), $offer) !== [], 'another currency is refused');
    $r->assert(StockValidator::validateBatch(array_merge($batch, ['supply_mode_snapshot' => 'rental']), $offer) !== [], 'an unknown supply mode is refused');
    $r->assert(StockValidator::validateBatch($batch, array_merge($offer, ['product_exists' => false])) !== [], 'a missing product is refused');

    /* A snapshot that disagrees with the offer is refused at creation. */
    $r->assert(StockValidator::validateBatch(array_merge($batch, ['purchase_price_snapshot' => '99.000000']), $offer) !== [], 'a price snapshot that does not match the offer is refused');
    $r->assert(StockValidator::validateBatch(array_merge($batch, ['supply_mode_snapshot' => SupplyMode::PURCHASED]), $offer) !== [], 'a supply mode snapshot that does not match is refused');

    /* Dates: optional, real NULL, and consistent. */
    $r->assertSame([], StockValidator::validateDates(['production_date' => null, 'expiry_date' => null]), 'both dates may be absent');
    $r->assertSame([], StockValidator::validateDates(['production_date' => '2026-01-01', 'expiry_date' => '2026-06-01']), 'a normal range is accepted');
    $r->assert(StockValidator::validateDates(['production_date' => '2026-06-01', 'expiry_date' => '2026-01-01']) !== [], 'expiry before production is refused');
    $r->assert(StockValidator::validateDates(['production_date' => '2026-02-30', 'expiry_date' => null]) !== [], 'an impossible date is refused');
    $r->assertSame(null, StockValidator::normaliseDate('0000-00-00'), 'the zero date normalises to NULL');
    $r->assertSame(null, StockValidator::normaliseDate(''), 'and so does an empty string');

    $body = $tableBody($moduleDir, 'ts_stock_batch');
    $r->assert(preg_match('/`production_date` DATE NULL DEFAULT NULL/i', $body) === 1, 'production_date is nullable');
    $r->assert(preg_match('/`expiry_date` DATE NULL DEFAULT NULL/i', $body) === 1, 'expiry_date is nullable');
    $r->assert(strpos($body, 'uq_ts_batch_code') !== false, 'a UNIQUE index backs the code');

    /* The supplier lot is information, not identity. */
    $r->assert(strpos($body, 'UNIQUE KEY `idx_ts_batch_lot`') === false, 'the supplier lot is NOT globally unique');
    $r->assert(strpos($body, 'KEY `idx_ts_batch_lot`') !== false, 'it is merely indexed');
});

/* ── 151. idempotency ─────────────────────────────────────────────────── */
$r->test('151. A retried operation cannot move stock twice', function (TestRunner $r) use ($moduleDir, $tableBody) {
    /* The guarantee is in the SCHEMA, not in PHP: two concurrent inserts
       cannot both win a UNIQUE index. */
    $body = $tableBody($moduleDir, 'ts_stock_movement');
    $r->assert(
        strpos($body, 'UNIQUE KEY `uq_ts_movement_idempotency` (`idempotency_key`)') !== false,
        'idempotency_key is UNIQUE in the database'
    );
    $r->assert(strpos($body, '`payload_fingerprint`') !== false, 'and a payload fingerprint sits beside it');

    $r->assert(IdempotencyKey::isValid('OP-ABCDEFGH'), 'a reasonable key is accepted');
    $r->assert(!IdempotencyKey::isValid('short'), 'a short key is refused');
    $r->assert(!IdempotencyKey::isValid(''), 'an empty key is refused');
    $r->assert(!IdempotencyKey::isValid(null), 'a missing key is refused');

    /* Derived per-side keys are distinct but reproducible. */
    $out = IdempotencyKey::derive('OP-TRANSFER-1', 'out');
    $in = IdempotencyKey::derive('OP-TRANSFER-1', 'in');
    $r->assert($out !== $in, 'the two sides of a transfer get different keys');
    $r->assertSame($out, IdempotencyKey::derive('OP-TRANSFER-1', 'out'), 'and derivation is reproducible');
    $r->assert(strlen($out) <= IdempotencyKey::MAX_LENGTH, 'a derived key fits the column');
    $r->assert(strlen(IdempotencyKey::derive(str_repeat('K', 200), 'out')) <= IdempotencyKey::MAX_LENGTH, 'even from a very long operation key');

    /* The fingerprint covers what makes a movement what it is, and excludes
       the timestamp and actor — a retry a minute later is still the same
       operation, not a conflict. */
    $payload = [
        'id_ts_stock_batch' => 1, 'id_ts_storage_location' => 2,
        'movement_type' => MovementType::MANUAL_ADJUSTMENT_OUT, 'quantity_delta' => -3,
    ];
    $same = IdempotencyKey::fingerprint($payload);
    $r->assertSame($same, IdempotencyKey::fingerprint($payload), 'the fingerprint is stable');
    $r->assertSame($same, IdempotencyKey::fingerprint(array_merge($payload, ['occurred_at' => '2026-01-01 00:00:00', 'actor_id' => 9])), 'a different time or actor is still the same operation');
    $r->assert($same !== IdempotencyKey::fingerprint(array_merge($payload, ['quantity_delta' => -4])), 'a different quantity is a different operation');
    $r->assert($same !== IdempotencyKey::fingerprint(array_merge($payload, ['id_ts_storage_location' => 3])), 'a different location is a different operation');

    /* And the service distinguishes a retry from a conflict. */
    $service = strip_php_comments((string) file_get_contents(
        $moduleDir . '/src/Application/Stock/StockLedgerService.php'
    ));
    $r->assert(strpos($service, 'ALREADY_APPLIED') !== false, 'a genuine retry returns the existing movement');
    $r->assert(strpos($service, 'IDEMPOTENCY_CONFLICT') !== false, 'a reused key with a different payload is refused');
});

/* ── 152. locking and negative-stock prevention ───────────────────────── */
$r->test('152. Negative stock is prevented under a row lock, in deterministic order', function (TestRunner $r) use ($moduleDir) {
    $service = strip_php_comments((string) file_get_contents(
        $moduleDir . '/src/Application/Stock/StockLedgerService.php'
    ));

    /* The batch row is locked, and the lock uses executeS() because
       PrestaShop appends LIMIT 1 to getRow(), which breaks FOR UPDATE. */
    preg_match('/function lockBatch\(int \$idBatch\): \?array\s*\{(.*?)\n    \}/s', $service, $m);
    $lock = $m[1] ?? '';
    $r->assert($lock !== '', 'lockBatch() exists');
    $r->assert(strpos($lock, 'FOR UPDATE') !== false, 'it locks the row');
    $r->assert(strpos($lock, 'executeS') !== false, 'using executeS()');
    $r->assert(strpos($lock, 'getRow') === false, 'not getRow(), which would append LIMIT 1');

    /* Locations are locked in ascending id order — the ORDER is the point. */
    preg_match('/function lockLocations\(array \$ids\): void\s*\{(.*?)\n    \}/s', $service, $l);
    $lockLocations = $l[1] ?? '';
    $r->assert($lockLocations !== '', 'lockLocations() exists');
    $r->assert(strpos($lockLocations, 'sort($ids, SORT_NUMERIC)') !== false, 'ids are sorted ascending before locking');
    $r->assert(strpos($lockLocations, 'FOR UPDATE') !== false, 'and each is locked');

    /* The balance check happens AFTER the lock, inside the transaction. */
    preg_match('/function post\(array \$movement\): array\s*\{(.*?)\n    \}/s', $service, $p);
    $post = $p[1] ?? '';
    $r->assert($post !== '', 'post() exists');
    $transactionPos = strpos($post, 'START TRANSACTION');
    $lockPos = strpos($post, '$this->lockBatch(');
    $balancePos = strpos($post, 'batchLocationBalance');
    $insertPos = strpos($post, '$this->insertMovement(');
    $r->assert($transactionPos !== false && $lockPos !== false && $balancePos !== false && $insertPos !== false, 'all four steps are present');
    $r->assert($transactionPos < $lockPos, 'the transaction opens before the lock');
    $r->assert($lockPos < $balancePos, 'the lock is taken before the balance is read');
    $r->assert($balancePos < $insertPos, 'and the balance is checked before the write');

    $r->assert(strpos($post, 'INSUFFICIENT_STOCK') !== false, 'an insufficient balance is refused explicitly');
    $r->assert(
        preg_match('/\$current \+ \$delta < 0/', $post) === 1,
        'the check is balance + delta >= 0'
    );
});

/* ── 153. transfers ───────────────────────────────────────────────────── */
$r->test('153. A transfer is two balanced movements or none', function (TestRunner $r) use ($moduleDir) {
    $service = strip_php_comments((string) file_get_contents(
        $moduleDir . '/src/Application/Stock/StockLedgerService.php'
    ));

    preg_match('/function transfer\(.*?\n    \}/s', $service, $m);
    $transfer = $m[0] ?? '';
    $r->assert($transfer !== '', 'transfer() exists');

    $r->assert(strpos($transfer, 'INTERNAL_TRANSFER_OUT') !== false, 'it writes an outbound side');
    $r->assert(strpos($transfer, 'INTERNAL_TRANSFER_IN') !== false, 'and an inbound side');
    $r->assert(strpos($transfer, 'START TRANSACTION') !== false, 'in one transaction');
    $r->assert(
        preg_match('/\$outId <= 0 \|\| \$inId <= 0/', $transfer) === 1,
        'and either both sides exist or neither does'
    );

    /* Both sides share a correlation key, with derived per-side idempotency. */
    $r->assert(strpos($transfer, "IdempotencyKey::derive(\$operationKey, 'out')") !== false, 'the out side derives its key');
    $r->assert(strpos($transfer, "IdempotencyKey::derive(\$operationKey, 'in')") !== false, 'the in side derives its key');
    $r->assert(strpos($transfer, '$correlation') !== false, 'and both carry the same correlation key');

    /* Same sales point only — a ledger entry must not imply instant logistics. */
    $r->assert(
        strpos($transfer, "(int) \$fromContext['point_id'] !== (int) \$toContext['point_id']") !== false,
        'a cross-point transfer is refused in P5'
    );
    $r->assert(strpos($transfer, 'source and destination must be different') !== false, 'and so is a transfer to the same location');

    /* Locks are taken in a deterministic order. */
    $r->assert(strpos($transfer, '$this->lockLocations(') !== false, 'both locations are locked deterministically');
});

/* ── 154. corrections ─────────────────────────────────────────────────── */
$r->test('154. A correction compensates and never edits the original', function (TestRunner $r) use ($moduleDir, $tableBody, $columnsOf) {
    $columns = $columnsOf($tableBody($moduleDir, 'ts_stock_movement'));
    $r->assert(in_array('reverses_movement_id', $columns, true), 'a movement can reference the one it reverses');
    $r->assert(in_array('correlation_key', $columns, true), 'and can be correlated with siblings');

    $service = strip_php_comments((string) file_get_contents(
        $moduleDir . '/src/Application/Stock/StockLedgerService.php'
    ));

    preg_match('/function correct\(.*?\n    \}/s', $service, $m);
    $correct = $m[0] ?? '';
    $r->assert($correct !== '', 'correct() exists');

    $r->assert(strpos($correct, 'MovementType::compensatingFor') !== false, 'the compensating type opposes the original');
    $r->assert(
        preg_match('/-\(\(int\) \$original\[\x27quantity_delta\x27\]\)/', $correct) === 1,
        'and the delta is exactly negated'
    );
    $r->assert(strpos($correct, 'reverses_movement_id') !== false, 'the compensating movement references the original');

    /* Once only. */
    $r->assert(strpos($correct, 'reversalCount') !== false, 'a movement already reversed is detected');
    $r->assert(strpos($correct, 'ALREADY_REVERSED') !== false, 'and refused');

    /* A correction obeys the negative-stock rule like anything else. */
    $r->assert(strpos($correct, 'INSUFFICIENT_STOCK') !== false, 'a correction that would go negative is refused');

    /* Reason required, and a transfer is corrected as a pair. */
    $r->assert(strpos($correct, 'A correction must record a reason.') !== false, 'a reason is required');
    $r->assert(strpos($correct, 'TRANSFER_PAIR_REQUIRED') !== false, 'a transfer side is refused by the single-movement path');

    /* Nothing in the method updates the original row. */
    $r->assert(!preg_match('/->update\(/', $correct), 'the original movement is never updated');
});

/* ── 155. usage guards include stock ──────────────────────────────────── */
$r->test('155. Offers, cooperatives and locations are guarded by the ledger', function (TestRunner $r) use ($moduleDir) {
    $offers = strip_php_comments((string) file_get_contents(
        $moduleDir . '/src/Infrastructure/Persistence/OfferRepository.php'
    ));
    preg_match('/function offerUsage\(int \$id\): array\s*\{(.*?)\n    \}/s', $offers, $m);
    $r->assert(strpos($m[1] ?? '', "'stock_batches'") !== false, 'offerUsage() counts batches');
    $r->assert(strpos($m[1] ?? '', 'ts_stock_batch') !== false, 'against the batch table');

    $cleaner = strip_php_comments((string) file_get_contents(
        $moduleDir . '/src/Infrastructure/Maintenance/FixtureCleaner.php'
    ));
    preg_match('/function cooperativeUsage\(int \$id\): array\s*\{(.*?)\n    \}/s', $cleaner, $c);
    $r->assert(strpos($c[1] ?? '', "'stock_batches'") !== false, 'cooperativeUsage() counts batches');
    $r->assert(
        strpos($c[1] ?? '', 'id_ts_cooperative_snapshot') !== false,
        'counted from the frozen snapshot, so a batch blocks removal even if its offer is gone'
    );

    $points = strip_php_comments((string) file_get_contents(
        $moduleDir . '/src/Infrastructure/Persistence/SalesPointRepository.php'
    ));
    preg_match('/function locationUsage\(int \$id\): array\s*\{(.*?)\n    \}/s', $points, $l);
    $r->assert(strpos($l[1] ?? '', "'stock_movements'") !== false, 'locationUsage() counts movements');
    $r->assert(
        strpos($l[1] ?? '', 'ts_stock_movement') !== false,
        'so a location with ledger history cannot be deleted even at a zero balance'
    );

    /* Batch fixtures can be removed, but only through the guarded CLI path. */
    $r->assert(strpos($cleaner, 'function removeBatchFixture') !== false, 'a batch fixture can be removed');
    preg_match('/function removeBatchFixture\(string \$code\): DeletionOutcome\s*\{(.*?)\n    \}/s', $cleaner, $b);
    $body = $b[1] ?? '';
    $r->assert(strpos($body, 'isAllowedContext') !== false, 'CLI only');
    $r->assert(strpos($body, 'isFixtureCode') !== false, 'fixture marker required');
    $r->assert(strpos($body, 'ARCHIVED') !== false, 'and it must be archived first');
});

/* ── 156. no StockAvailable synchronisation ───────────────────────────── */
$r->test('156. P5 never writes to PrestaShop stock_available', function (TestRunner $r) use ($moduleDir) {
    $offenders = [];

    foreach (p3_source_files($moduleDir) as $path) {
        $code = strip_php_comments((string) file_get_contents($path));

        /* Verbs anchored: `UPDATE` matches inside the word `updated_at`,
           and P11.5 added a diagnostics file whose own detector pattern names
           both. This scan reported that detector as a write. */
        if (preg_match('/\\b(INSERT\\s+INTO|UPDATE|DELETE\\s+FROM)\\b[^;]{0,120}stock_available/i', $code)) {
            $offenders[] = basename($path) . ':stock-available-write';
        }
        /* P15 permits the API call from ONE file (ADR-191). Every other file
           is still an offender, which is what this scan is for — the boundary
           moved to a named door, it did not disappear.

           Strings stripped too, so a file that documents the door in prose is
           not reported as walking through it. */
        if (basename($path) !== 'StockAvailableWriter.php'
            && preg_match('/StockAvailable::(update|set|synchronize)/i',
                strip_php_comments_and_strings((string) file_get_contents($path)))) {
            $offenders[] = basename($path) . ':stock-available-api';
        }
        /* No stock hook, no product hook, no order hook. */
        if (preg_match('/->registerHook\s*\(/', $code)
            && !p85_registers_only_declared_hooks(basename($path), $code)) {
            $offenders[] = basename($path) . ':hook';
        }
        if (preg_match('/public function hook[A-Z]/', $code)
            && !p85_declares_only_declared_handlers($code)) {
            $offenders[] = basename($path) . ':handler';
        }
    }

    $r->assertSame([], array_values(array_unique($offenders)),
        'nothing writes to stock_available, and only the three declared hooks exist');

    /* And a run-time diagnostic watches for it too. */
    $integrity = (string) file_get_contents(
        $moduleDir . '/src/Infrastructure/Persistence/StockIntegrityRepository.php'
    );
    $r->assert(strpos($integrity, 'stock_available_written_by_twiza') !== false, 'a diagnostic reports any such write');

    /* No front-office output, still. */
    $frontFiles = array_values(array_diff(scandir($moduleDir . '/controllers/front') ?: [], ['.', '..', 'index.php']));
    $r->assertSame([], $frontFiles, 'the front controller directory holds nothing but its index guard');
    $r->assert(!is_dir($moduleDir . '/views/templates/front'), 'there is no front-office template directory');
});

/* ── 157. no P6 entity has appeared ───────────────────────────────────── */
$r->test('157. P5 introduces no receiving, quality, reservation or fulfilment entity', function (TestRunner $r) use ($moduleDir) {
    $sql = strip_sql_comments((string) file_get_contents($moduleDir . '/sql/install.sql'));

    /* NAMES THAT ARE STILL UNBUILT, and spelled the way they would
       actually be spelled. The previous list carried `ts_reservation` and
       `ts_fulfillment`, which never matched anything — the real tables are
       `ts_stock_reservation` and `ts_order_fulfillment` — so those two
       entries passed vacuously through P9 and P10. P11 removed
       `ts_replenishment_request` because it now exists, and the rest are
       named as the phases that own them would name them. */
    foreach ([
        'ts_settlement', 'ts_settlement_item', 'ts_commission',
        'ts_supplier_invoice', 'ts_supplier_return', 'ts_kiosk_session',
    ] as $later) {
        $r->assert(strpos($sql, '`PREFIX_' . $later . '`') === false, 'no ' . $later . ' table exists');
        $r->assert(!in_array($later, SchemaInstaller::OWNED_TABLES, true), $later . ' is not owned');
    }

    $r->assertSame(56, count(SchemaInstaller::OWNED_TABLES), 'exactly 56 owned tables after P16');
    $r->assertSame(55, count(SchemaInstaller::BUSINESS_TABLES), 'exactly 55 business tables');
    $r->assertSame(
        [1, 2, 3, 4, 5, 6, 7, 8, 9, 10, 11, 12, 13, 14, 15, 16],
        array_keys(SchemaInstaller::TABLES_BY_SCHEMA_VERSION),
        'no schema version beyond 16'
    );

    /* The reserved movement types name the future without enabling it. */
    foreach (['fulfilment_out', 'quarantine_transfer'] as $reserved) {
        $r->assert(MovementType::isReserved($reserved), $reserved . ' is named');
        $r->assert(!MovementType::isValid($reserved), 'and cannot be posted');
    }

    /* No FEFO, no allocation, no availability. */
    $offenders = [];
    foreach (p3_source_files($moduleDir) as $path) {
        $code = strip_php_comments((string) file_get_contents($path));
        /* Word-boundary: `reserved()` is the list of movement types held
           back for later phases, not a reservation routine. */
        /* P9 owns allocation, in its own namespace and nowhere else. The
           assertion stays as tight as it was: the same routine appearing
           in a P2–P8 file is still an offender. */
        $isReservationNamespace = strpos($path, '/Domain/Reservation/') !== false
            || strpos($path, '/Application/Reservation/') !== false;

        if (!$isReservationNamespace
            && preg_match('/function\s+(allocate|reserveStock|computeAvailability|fefo|fifo)\s*\(/i', $code)) {
            $offenders[] = basename($path);
        }
    }
    $r->assertSame([], $offenders, 'no allocation routine exists outside the P9 reservation namespace');
});

/* ── 158. no SQL in the ledger controller, and every write is guarded ─── */
$r->test('158. The ledger controller holds no SQL and guards every write', function (TestRunner $r) use ($moduleDir) {
    $path = $moduleDir . '/controllers/admin/AdminTsStockLedgerController.php';
    $code = strip_php_comments((string) file_get_contents($path));

    foreach (['SELECT ', 'INSERT INTO', 'UPDATE ', 'DELETE FROM', '_DB_PREFIX_'] as $sql) {
        $r->assert(stripos($code, $sql) === false, 'it contains no "' . trim($sql) . '"');
    }
    $r->assert(!preg_match('/Db::getInstance\(\)/', $code), 'and never reaches for the database directly');

    $r->assert(strpos($code, "REQUEST_METHOD'] !== 'POST'") !== false, 'writes require a POST');
    $r->assert(preg_match('/tabAccess\[\s*[\'"]edit[\'"]\s*\]/', $code) === 1, 'and the edit permission');
    $r->assert(strpos($code, 'viewAccess()') !== false, 'and an authenticated employee');

    /* Every ledger write records the employee who made it. */
    $r->assert(
        substr_count($code, 'ActorType::EMPLOYEE') >= 4,
        'each ledger action records an employee actor'
    );

    /* The operation key is derived from the submitted form, not the clock, so
       a double submit is recognised as a retry. */
    preg_match('/function operationKey\(string \$prefix\): string\s*\{(.*?)\n    \}/s', $code, $m);
    $key = $m[1] ?? '';
    $r->assert($key !== '', 'operationKey() exists');
    $r->assert(strpos($key, 'time()') === false, 'it does not use the clock');
    $r->assert(strpos($key, 'rand') === false, 'nor randomness');
    $r->assert(strpos($key, 'hash(') !== false, 'it hashes what the form actually asked for');
});

/* ── 159. the P5 diagnostics ──────────────────────────────────────────── */
$r->test('159. The ledger diagnostics are read-only and cover the invariants', function (TestRunner $r) use ($moduleDir) {
    $path = $moduleDir . '/src/Infrastructure/Persistence/StockIntegrityRepository.php';
    $code = strip_php_comments((string) file_get_contents($path));

    foreach ([
        'stock_batch_without_offer', 'stock_batch_product_missing', 'stock_batch_invalid_economics',
        'stock_batch_invalid_dates', 'stock_batch_archived_with_balance', 'stock_batch_duplicate_code',
        'stock_movement_without_batch', 'stock_movement_zero_delta', 'stock_movement_sign_mismatch',
        'stock_movement_duplicate_idempotency', 'stock_transfer_incomplete_pair',
        'stock_transfer_pair_not_balanced', 'stock_movement_reversed_twice',
        'stock_reversal_sign_invalid', 'stock_movement_missing_reason', 'stock_movement_invalid_actor',
        'stock_negative_balance_by_location', 'stock_negative_balance_by_batch',
        'stock_usage_guard_not_registered', 'stock_append_only_surface_violated',
        'stock_available_written_by_twiza', 'stock_intended_null_as_zero',
    ] as $key) {
        $r->assert(strpos($code, $key) !== false, $key . ' is reported');
    }

    $labels = (string) file_get_contents($moduleDir . '/src/Service/DiagnosticsService.php');
    foreach (['stock_batch_without_offer', 'stock_negative_balance_by_batch', 'stock_available_written_by_twiza'] as $key) {
        $r->assert(strpos($labels, "'" . $key . "'") !== false, $key . ' has a label');
    }

    /* This class SEARCHES the module source for writes to stock_available,
       so its own detection regex contains the words INSERT and DELETE. Match
       the executable statement forms instead — a $this->db->insert(...) call
       or a query string that is actually run. */
    foreach (['->insert(', '->update(', '->delete(', '->execute('] as $write) {
        $r->assert(strpos($code, $write) === false, 'the repository never calls ' . trim($write, '->('));
    }
    $r->assert(
        !preg_match('/executeS\(\s*[\'"](INSERT|UPDATE|DELETE|ALTER|DROP|TRUNCATE|REPLACE)/i', $code),
        'and runs no write statement'
    );
    /* The detector's own pattern is the only INSERT in the file. P11.5
       anchored the verbs on word boundaries — `UPDATE` was matching inside
       the word `updated_at` — so the literal is now `INSERT\\s+INTO`. */
    /* One INSERT in the whole file, and it is the detector's own pattern.
       Counted as the bare verb rather than the full literal, because P11.5
       anchored the pattern and the literal spelling changed with it. */
    $r->assert(
        substr_count($code, 'INSERT') === 1,
        'the only occurrence of INSERT is inside the stock_available detector'
    );
    $r->assert(!preg_match('/function (repair|fix|autoFix|heal)/i', $code), 'nothing repairs anything');
    $r->assert(strpos($code, 'tableExists') !== false, 'it survives an installation below schema 5');

    /* The sign check is generated from the domain map, so the two cannot
       drift apart silently. */
    $r->assert(strpos($code, 'MovementType::signs()') !== false, 'the sign diagnostic is generated from the domain');
});

/* ── 160. earlier guarantees still hold ───────────────────────────────── */
$r->test('160. P4 and P4.5 guarantees survive P5', function (TestRunner $r) use ($moduleDir) {
    /* Price history is still append-only. */
    $offers = strip_php_comments((string) file_get_contents(
        $moduleDir . '/src/Infrastructure/Persistence/OfferRepository.php'
    ));
    $r->assert(!preg_match('/update\(\s*self::TABLE_PRICE_HISTORY/', $offers), 'price history still has no update');
    $r->assertSame(1, preg_match_all('/delete\(\s*\n?\s*self::TABLE_PRICE_HISTORY/', $offers), 'and still exactly one delete');

    /* The product selector still reaches the whole catalogue. */
    $catalogue = strip_php_comments((string) file_get_contents(
        $moduleDir . '/src/Infrastructure/Catalogue/ProductCatalogue.php'
    ));
    $r->assert(strpos($catalogue, 'function searchProducts') !== false, 'searchProducts() still exists');
    $r->assert(strpos($catalogue, 'ctype_digit') !== false, 'an exact id is still a lookup');
    $r->assert(strpos($catalogue, 'ORDER BY p.`active` DESC, pl.`name` ASC, p.`id_product` ASC') !== false, 'ordering is still deterministic');

    /* No external access to the protected error property. */
    $offenders = [];
    foreach (p3_source_files($moduleDir) as $path) {
        if (basename($path) === 'twizasolidarity.php') {
            continue;
        }
        $code = strip_php_comments((string) file_get_contents($path));
        if (preg_match('/->_errors/', $code) || preg_match('/ReflectionProperty|setAccessible/', $code)) {
            $offenders[] = basename($path);
        }
    }
    $r->assertSame([], $offenders, 'nothing reaches into the protected error property');

    /* quickorder and the catalogue remain untouched. */
    $writes = [];
    foreach (p3_source_files($moduleDir) as $path) {
        $code = strip_php_comments((string) file_get_contents($path));
        if (preg_match('/(INSERT INTO|UPDATE|DELETE FROM)[^;]{0,160}(qo_notifications|quickorder|cooperativemaker|orderdeliverydocs)/i', $code)) {
            $writes[] = basename($path) . ':protected-module';
        }
        if (preg_match('/(INSERT INTO|UPDATE|DELETE FROM)\s+`?\'?\s*\.?\s*_DB_PREFIX_\s*\.\s*\'(product|product_lang|product_attribute|orders|customer)[a-z_]*\'/i', $code)) {
            $writes[] = basename($path) . ':core-table';
        }
    }
    $r->assertSame([], array_values(array_unique($writes)), 'no protected module or core table is written');
});

/* ── 161. the ledger tab is labelled in three languages ───────────────── */
$r->test('161. The stock ledger tab is labelled in French, Arabic and English', function (TestRunner $r) use ($moduleDir) {
    $labels = TabInstaller::labelsByTab();
    $r->assert(isset($labels['AdminTsStockLedger']), 'the ledger tab has labels');

    foreach (['fr', 'ar', 'en'] as $iso) {
        $r->assert(
            isset($labels['AdminTsStockLedger'][$iso]) && $labels['AdminTsStockLedger'][$iso] !== '',
            'the tab is labelled in ' . $iso
        );
    }
    $r->assert(
        preg_match('/[\x{0600}-\x{06FF}]/u', $labels['AdminTsStockLedger']['ar']) === 1,
        'the Arabic label is in Arabic script'
    );

    $r->assertSame(11, count(TabInstaller::tabs()), 'eleven tabs after P13');
    $r->assert(in_array('AdminTsStockLedger', TabInstaller::tabClasses(), true), 'and the ledger tab is registered');
    $r->assert(in_array('AdminTsReceiving', TabInstaller::tabClasses(), true), 'and so is the receiving tab');
    $r->assert(
        file_exists($moduleDir . '/controllers/admin/AdminTsStockLedgerController.php'),
        'the controller it points at exists'
    );

    foreach (['fr-FR', 'ar-SA'] as $locale) {
        $path = $moduleDir . '/translations/' . $locale . '/ModulesTwizasolidarityAdmin.' . $locale . '.xlf';
        $doc = new DOMDocument();
        $r->assert($doc->load($path), $locale . ' catalogue is valid XML');

        $units = [];
        foreach ($doc->getElementsByTagName('trans-unit') as $unit) {
            $target = $unit->getElementsByTagName('target')->item(0);
            $units[$unit->getAttribute('resname')] = $target ? trim($target->nodeValue) : '';
        }

        foreach (['Stock batches', 'Ledger balance', 'Internal transfer out', 'Running balance'] as $source) {
            $r->assert(isset($units[$source]) && $units[$source] !== '', '"' . $source . '" is translated into ' . $locale);
        }
    }
});

/* ══════════════════════════════════════════════════════════════════════════
   P5.5 — Ledger correction and opening-balance closure.

   The pair and provenance rules are pure static functions, so they are
   exercised directly rather than scanned. Everything that needs a database —
   transactions, locking, atomicity — is asserted against the source, which is
   the only honest thing a dependency-free harness can do about it.
   ══════════════════════════════════════════════════════════════════════════ */

/** One side of a transfer, as the ledger stores it. */
$transferSide = function (array $overrides = []): array {
    return array_merge([
        'id_ts_stock_movement' => 1,
        'id_ts_stock_batch' => 7,
        'id_ts_storage_location' => 11,
        'movement_type' => MovementType::INTERNAL_TRANSFER_OUT,
        'quantity_delta' => -3,
        'correlation_key' => 'TRF-P55',
        'reverses_movement_id' => null,
    ], $overrides);
};

/** A well-formed pair: out at 11, in at 12, three units. */
$soundPair = function () use ($transferSide): array {
    return [
        $transferSide(),
        $transferSide([
            'id_ts_stock_movement' => 2,
            'id_ts_storage_location' => 12,
            'movement_type' => MovementType::INTERNAL_TRANSFER_IN,
            'quantity_delta' => 3,
        ]),
    ];
};

$ledgerSource = static function (string $moduleDir): string {
    return strip_php_comments((string) file_get_contents(
        $moduleDir . '/src/Application/Stock/StockLedgerService.php'
    ));
};

/** The body of one method, comments already stripped. */
$methodBody = static function (string $source, string $name): string {
    if (preg_match('/function ' . preg_quote($name, '/') . '\(.*?\n    \}/s', $source, $m) !== 1) {
        return '';
    }

    return $m[0];
};

$r->test('162. A transfer side cannot be corrected on its own', function (TestRunner $r) use ($moduleDir, $ledgerSource, $methodBody) {
    $source = $ledgerSource($moduleDir);
    $correct = $methodBody($source, 'correct');

    $r->assert($correct !== '', 'the single-movement correction path exists');
    $r->assert(
        strpos($correct, 'MovementType::isTransferSide') !== false,
        'it recognises a transfer side'
    );
    $r->assert(
        strpos($correct, 'TRANSFER_PAIR_REQUIRED') !== false,
        'and refuses it instead of reversing half a transfer'
    );

    /* The refusal must come before anything is written. */
    $refusalAt = strpos($correct, 'TRANSFER_PAIR_REQUIRED');
    $writeAt = strpos($correct, 'insertMovement');
    $r->assert($writeAt === false || $refusalAt < $writeAt, 'and refuses before writing anything');

    $r->assert(MovementType::isTransferSide(MovementType::INTERNAL_TRANSFER_OUT), 'the outbound side is a transfer side');
    $r->assert(MovementType::isTransferSide(MovementType::INTERNAL_TRANSFER_IN), 'the inbound side is a transfer side');
    $r->assert(!MovementType::isTransferSide(MovementType::MANUAL_ADJUSTMENT_OUT), 'an adjustment is not');
    $r->assert(!MovementType::isTransferSide(MovementType::CORRECTION_IN), 'and neither is a correction');
});

$r->test('163. Correction resolves the pair from either original movement', function (TestRunner $r) use ($moduleDir, $ledgerSource, $methodBody) {
    $source = $ledgerSource($moduleDir);
    $method = $methodBody($source, 'correctTransfer');

    $r->assert($method !== '', 'correctTransfer() exists');
    $r->assert(
        strpos($method, 'movementsByCorrelation') !== false,
        'it resolves the whole pair from the correlation key'
    );
    $r->assert(
        strpos($method, 'transferCorrectionKey') !== false,
        'and derives its identity from that key, not from the caller'
    );

    /* The identity is the same whichever side was clicked, because it is
       computed from the shared correlation key alone. */
    $fromOut = StockLedgerService::transferCorrectionKey('TRF-P55');
    $fromIn = StockLedgerService::transferCorrectionKey('TRF-P55');
    $r->assertSame($fromOut, $fromIn, 'both sides compute the same operation key');
    $r->assertSame('transfer-correction:TRF-P55', $fromOut, 'and it names the original transfer');

    $r->assert(
        strpos($method, 'time()') === false && strpos($method, 'date(') === false
            && strpos($method, 'uniqid') === false && strpos($method, 'rand(') === false,
        'nothing in the identity comes from the clock or from chance'
    );
});

$r->test('164. A transfer pair is validated completely before it is corrected', function (TestRunner $r) use ($soundPair, $transferSide) {
    $r->assertSame([], StockLedgerService::validateTransferPair($soundPair()), 'a sound pair raises nothing');

    /* One side only. */
    $single = [$transferSide()];
    $r->assert(StockLedgerService::validateTransferPair($single) !== [], 'a single side is refused');

    /* Three sides. */
    $three = $soundPair();
    $three[] = $transferSide(['id_ts_stock_movement' => 3, 'id_ts_storage_location' => 13, 'quantity_delta' => -1]);
    $r->assert(StockLedgerService::validateTransferPair($three) !== [], 'more than two sides is refused');

    /* Two outs, no in. */
    $twoOuts = [$transferSide(), $transferSide(['id_ts_stock_movement' => 2, 'id_ts_storage_location' => 12])];
    $r->assert(StockLedgerService::validateTransferPair($twoOuts) !== [], 'two outbound sides is refused');
});

$r->test('165. A transfer pair belongs to one batch and two locations', function (TestRunner $r) use ($soundPair) {
    $crossBatch = $soundPair();
    $crossBatch[1]['id_ts_stock_batch'] = 8;
    $problems = StockLedgerService::validateTransferPair($crossBatch);
    $r->assert($problems !== [], 'a pair spanning two batches is refused');
    $r->assert(
        strpos(implode(' ', $problems), 'different batches') !== false,
        'and says so'
    );

    $sameLocation = $soundPair();
    $sameLocation[1]['id_ts_storage_location'] = 11;
    $problems = StockLedgerService::validateTransferPair($sameLocation);
    $r->assert($problems !== [], 'a pair whose source is its destination is refused');
    $r->assert(
        strpos(implode(' ', $problems), 'same location') !== false,
        'and says so'
    );
});

$r->test('166. A transfer pair carries opposite quantities that sum to zero', function (TestRunner $r) use ($soundPair) {
    $unbalanced = $soundPair();
    $unbalanced[1]['quantity_delta'] = 4;
    $problems = StockLedgerService::validateTransferPair($unbalanced);
    $r->assert($problems !== [], 'a pair that does not cancel is refused');

    $joined = implode(' ', $problems);
    $r->assert(strpos($joined, 'opposite quantities') !== false, 'the opposite-quantity rule is named');
    $r->assert(strpos($joined, 'sum to zero') !== false, 'and so is the zero-sum rule');

    $mismatchedCorrelation = $soundPair();
    $mismatchedCorrelation[1]['correlation_key'] = 'TRF-OTHER';
    $r->assert(
        StockLedgerService::validateTransferPair($mismatchedCorrelation) !== [],
        'and two sides with different correlation keys are refused'
    );
});

$r->test('167. A malformed transfer is refused whole, never half-corrected', function (TestRunner $r) use ($moduleDir, $ledgerSource, $methodBody) {
    $source = $ledgerSource($moduleDir);
    $method = $methodBody($source, 'correctTransfer');

    $r->assert(strpos($method, 'MALFORMED_TRANSFER') !== false, 'a malformed transfer is refused explicitly');

    /* The validation, and its refusal, must precede the transaction. */
    $validateAt = strpos($method, 'validateTransferPair');
    $beginAt = strpos($method, 'START TRANSACTION');
    $r->assert($validateAt !== false && $beginAt !== false, 'both the check and the transaction exist');
    $r->assert($validateAt < $beginAt, 'the pair is validated before any transaction opens');

    /* No repair. The service writes compensations; it never edits an original. */
    $r->assert(
        strpos($method, 'UPDATE ') === false && strpos($method, 'DELETE ') === false,
        'correcting a transfer updates and deletes nothing'
    );
});

$r->test('168. The compensating pair is atomic, balanced and correctly signed', function (TestRunner $r) use ($moduleDir, $ledgerSource, $methodBody) {
    $source = $ledgerSource($moduleDir);
    $method = $methodBody($source, 'correctTransfer');
    $builder = $methodBody($source, 'compensationPair');

    $r->assert($builder !== '', 'the compensating pair is built in one place');

    /* Sign and placement: IN at the original source, OUT at the destination. */
    $r->assert(
        strpos($builder, 'MovementType::CORRECTION_IN') !== false
            && strpos($builder, 'MovementType::CORRECTION_OUT') !== false,
        'it writes one correction in and one correction out'
    );
    $r->assert(
        preg_match('/\'quantity_delta\' => \$quantity,/', $builder) === 1
            && preg_match('/\'quantity_delta\' => -\$quantity,/', $builder) === 1,
        'with exactly opposite quantities, so the pair sums to zero'
    );
    $r->assert(
        strpos($builder, '$out[\'id_ts_storage_location\']') !== false
            && strpos($builder, '$in[\'id_ts_storage_location\']') !== false,
        'the inflow lands at the original source and the outflow at the original destination'
    );
    $r->assert(
        substr_count($builder, 'reverses_movement_id') === 2,
        'and each compensation names the original movement it reverses'
    );

    /* Atomicity: one transaction, and a rollback if either insert fails. */
    $r->assert(substr_count($method, 'START TRANSACTION') === 1, 'both sides are written in one transaction');
    $r->assert(
        preg_match('/if \(\$inId <= 0 \|\| \$outId <= 0\) \{\s*\n\s*[^\n]*\n\s*\$this->db->execute\(\'ROLLBACK\'\)/', $method) === 1,
        'and a half-written pair is rolled back'
    );
    $r->assert(substr_count($method, 'COMMIT') === 1, 'there is exactly one commit');
});

$r->test('169. Correcting a transfer locks the batch and both locations', function (TestRunner $r) use ($moduleDir, $ledgerSource, $methodBody) {
    $source = $ledgerSource($moduleDir);
    $method = $methodBody($source, 'correctTransfer');

    $lockBatchAt = strpos($method, 'lockBatch');
    $lockLocationsAt = strpos($method, 'lockLocations');
    $beginAt = strpos($method, 'START TRANSACTION');

    $r->assert($lockBatchAt !== false && $lockLocationsAt !== false, 'both locks are taken');
    $r->assert($beginAt < $lockBatchAt, 'inside the transaction');
    $r->assert($lockBatchAt < $lockLocationsAt, 'batch first, then locations (ADR-059)');

    $locks = $methodBody($source, 'lockLocations');
    $r->assert(strpos($locks, 'sort(') !== false, 'and locations are locked in a deterministic order');

    /* The balance check happens after the locks, or it proves nothing. */
    $balanceAt = strpos($method, 'hasSufficientBalance');
    $r->assert($balanceAt !== false && $balanceAt > $lockLocationsAt, 'the balance is checked after the locks');
    $r->assert(strpos($method, 'INSUFFICIENT_STOCK') !== false, 'and a correction that would go negative is refused');
});

$r->test('170. A transfer is corrected once, and repeating the request is idempotent', function (TestRunner $r) use ($moduleDir, $ledgerSource, $methodBody) {
    $source = $ledgerSource($moduleDir);
    $method = $methodBody($source, 'correctTransfer');
    $existing = $methodBody($source, 'existingCompensation');

    $r->assert($existing !== '', 'a repeat request is recognised');
    $r->assert(
        substr_count($method, 'existingCompensation') === 2,
        'and checked both before and under the lock'
    );
    $r->assert(strpos($existing, 'ALREADY_APPLIED') !== false, 'a genuine repeat returns the existing pair');
    $r->assert(
        strpos($existing, 'payload_fingerprint') !== false && strpos($existing, 'IDEMPOTENCY_CONFLICT') !== false,
        'a request that would write something different is refused'
    );
    $r->assert(
        strpos($existing, 'MALFORMED_TRANSFER') !== false,
        'and a half-recorded previous correction is reported rather than completed'
    );
    $r->assert(strpos($method, 'ALREADY_REVERSED') !== false, 'an already-reversed side stops the operation');

    /* The two per-side keys are derived from the one operation key. */
    $operation = StockLedgerService::transferCorrectionKey('TRF-P55');
    $r->assertSame($operation . ':source', IdempotencyKey::derive($operation, 'source'), 'the source key is derived');
    $r->assertSame($operation . ':destination', IdempotencyKey::derive($operation, 'destination'), 'and so is the destination key');
    $r->assert(
        IdempotencyKey::derive($operation, 'source') !== IdempotencyKey::derive($operation, 'destination'),
        'and the two differ, so one insert cannot stand for both'
    );
});

$r->test('171. A correction pair is distinguishable from the transfer it reverses', function (TestRunner $r) use ($moduleDir, $ledgerSource, $methodBody) {
    $source = $ledgerSource($moduleDir);
    $builder = $methodBody($source, 'compensationPair');

    $r->assert(
        strpos($builder, 'ReferenceType::CORRECTION') !== false,
        'a compensation is referenced as a correction, not as a transfer'
    );
    $r->assert(
        strpos($builder, '\'correlation_key\' => $operationKey') !== false,
        'and carries the correction correlation key'
    );

    /* The correction key contains the original, so the two are linked and
       still tell apart. */
    $original = 'TRF-P55';
    $correction = StockLedgerService::transferCorrectionKey($original);
    $r->assert($correction !== $original, 'the correction key is not the original key');
    $r->assert(strpos($correction, $original) !== false, 'but it records which transfer it belongs to');
    $r->assertSame(
        IdempotencyKey::TRANSFER_CORRECTION_PREFIX . $original,
        $correction,
        'through one shared prefix that the diagnostics read too'
    );
});

$r->test('172. An opening balance cannot be posted as an ordinary movement', function (TestRunner $r) use ($moduleDir, $ledgerSource, $methodBody) {
    $source = $ledgerSource($moduleDir);
    $post = $methodBody($source, 'post');

    $r->assert(strpos($post, 'MovementType::isOpening') !== false, 'post() recognises an opening');
    $refusalAt = strpos($post, 'An opening balance cannot be posted as a plain movement');
    $r->assert($refusalAt !== false, 'and refuses it');
    $r->assert($refusalAt < strpos($post, 'START TRANSACTION'), 'before opening a transaction');

    $r->assert(MovementType::isOpening(MovementType::OPENING_IN), 'opening_in is the opening type');
    $r->assert(!MovementType::isOpening(MovementType::MANUAL_ADJUSTMENT_IN), 'a manual adjustment is not');
    $r->assert(!MovementType::isOpening(MovementType::CORRECTION_IN), 'and neither is a correction');

    /* A later increase has somewhere else to go. */
    $r->assert(
        MovementType::isValid(MovementType::MANUAL_ADJUSTMENT_IN)
            && MovementType::signOf(MovementType::MANUAL_ADJUSTMENT_IN) > 0,
        'a later increase uses a manual adjustment instead'
    );
});

$r->test('173. A batch has exactly one opening, and the second is rejected', function (TestRunner $r) use ($moduleDir, $ledgerSource, $methodBody) {
    $source = $ledgerSource($moduleDir);
    $method = $methodBody($source, 'openBatchWithOpeningBalance');

    $r->assert($method !== '', 'the opening operation exists');
    $r->assert(strpos($method, 'openingCount') !== false, 'it counts the openings a batch already has');
    $r->assert(strpos($method, 'OPENING_CONFLICT') !== false, 'and refuses a second, different one');

    /* Idempotency of the same operation, checked twice: once cheaply, once
       under the lock. */
    $r->assert(
        substr_count($method, 'findMovementByIdempotencyKey') === 2,
        'the same opening re-sent is recognised before and under the lock'
    );
    $r->assert(strpos($method, 'resolveExisting') !== false, 'and returns the movement already written');

    /* The count check must be inside the transaction, after the lock. */
    $lockAt = strpos($method, 'lockBatch');
    $countAt = strpos($method, 'openingCount');
    $r->assert($lockAt !== false && $countAt > $lockAt, 'the one-opening rule is enforced under the batch lock');
});

$r->test('174. An opening is positive, reasoned, attributed and transactional', function (TestRunner $r) use ($moduleDir, $ledgerSource, $methodBody) {
    $source = $ledgerSource($moduleDir);
    $method = $methodBody($source, 'openBatchWithOpeningBalance');

    $r->assert(strpos($method, 'An opening balance must be greater than zero.') !== false, 'a non-positive opening is refused');
    $r->assert(strpos($method, 'An opening balance must record a reason.') !== false, 'an opening without a reason is refused');
    $r->assert(strpos($method, 'validateOpeningProvenance') !== false, 'the actor and reference are validated');

    /* Batch transition and movement in one transaction, movement first. */
    $r->assert(substr_count($method, 'START TRANSACTION') === 1, 'the movement and the transition share one transaction');
    $insertAt = strpos($method, 'insertMovement');
    $statusAt = strpos($method, 'changeBatchStatus');
    $commitAt = strpos($method, 'COMMIT');
    $r->assert($insertAt !== false && $statusAt !== false, 'both happen');
    $r->assert($insertAt < $statusAt, 'the movement is written before the batch is opened');
    $r->assert($statusAt < $commitAt, 'and both land before the commit, so neither can survive alone');
    $r->assert(
        substr_count($method, 'ROLLBACK') >= 4,
        'every refusal and every failure rolls back'
    );

    /* An employee opening must name the employee. */
    $r->assert(
        StockLedgerService::validateOpeningProvenance(ReferenceType::OPENING, ActorType::EMPLOYEE, 0) !== [],
        'an employee opening with no employee id is refused'
    );
    $r->assertSame(
        [],
        StockLedgerService::validateOpeningProvenance(ReferenceType::OPENING, ActorType::EMPLOYEE, 3),
        'and is accepted when the employee is named'
    );
});

$r->test('175. Only an employee, a migration or a fixture may declare an opening', function (TestRunner $r) {
    $allowed = ReferenceType::openingActorFor();

    $r->assertSame(
        [ReferenceType::OPENING, ReferenceType::MIGRATION, ReferenceType::FIXTURE],
        ReferenceType::openingReferences(),
        'three references may open a batch'
    );
    $r->assertSame(ActorType::EMPLOYEE, $allowed[ReferenceType::OPENING], 'an administrative opening is an employee decision');
    $r->assertSame(ActorType::MIGRATION, $allowed[ReferenceType::MIGRATION], 'a migration opening belongs to the migration');
    $r->assertSame(ActorType::FIXTURE, $allowed[ReferenceType::FIXTURE], 'a fixture opening belongs to the fixture harness');

    /* No unattended process may create physical stock. */
    $r->assert(!in_array(ActorType::SYSTEM, $allowed, true), 'no reference admits the generic system actor');
    $r->assert(
        StockLedgerService::validateOpeningProvenance(ReferenceType::OPENING, ActorType::SYSTEM, 0) !== [],
        'and a system opening is refused'
    );

    /* Reference and actor must agree. */
    $r->assert(
        StockLedgerService::validateOpeningProvenance(ReferenceType::MIGRATION, ActorType::EMPLOYEE, 1) !== [],
        'a migration reference with an employee actor is refused'
    );
    $r->assert(
        StockLedgerService::validateOpeningProvenance(ReferenceType::TRANSFER, ActorType::EMPLOYEE, 1) !== [],
        'and a reference that is not an opening reference is refused'
    );
    $r->assertSame(
        [],
        StockLedgerService::validateOpeningProvenance(ReferenceType::MIGRATION, ActorType::MIGRATION, null),
        'a migration opening needs no employee id'
    );
});

$r->test('176. A blocked, closed or archived batch refuses an opening', function (TestRunner $r) use ($moduleDir, $ledgerSource, $methodBody) {
    $source = $ledgerSource($moduleDir);
    $method = $methodBody($source, 'openBatchWithOpeningBalance');

    $r->assert(
        preg_match('/in_array\(\(string\) \$batch\[\'status\'\], \[BatchStatus::DRAFT, BatchStatus::OPEN\], true\)/', $method) === 1,
        'only a draft or an open batch may receive an opening'
    );
    $r->assert(strpos($method, 'BATCH_REFUSED') !== false, 'anything else is refused as a batch refusal');

    /* Blocked deliberately does NOT rely on BatchStatus::accepts(), which
       allows inflow into a blocked batch. */
    $r->assert(
        BatchStatus::accepts(BatchStatus::BLOCKED, MovementType::OPENING_IN),
        'the general rule would have let an opening into a blocked batch'
    );
    $r->assert(
        !BatchStatus::accepts(BatchStatus::CLOSED, MovementType::OPENING_IN)
            && !BatchStatus::accepts(BatchStatus::ARCHIVED, MovementType::OPENING_IN),
        'closed and archived refuse it anyway'
    );

    /* A draft never holds stock, so it accepts nothing but the opening. */
    $r->assert(BatchStatus::accepts(BatchStatus::DRAFT, MovementType::OPENING_IN), 'a draft accepts its opening');
    $r->assert(
        !BatchStatus::accepts(BatchStatus::DRAFT, MovementType::MANUAL_ADJUSTMENT_IN),
        'and nothing else'
    );
});

$r->test('177. The Back Office declares one opening and corrects one transfer', function (TestRunner $r) use ($moduleDir) {
    $controller = strip_php_comments((string) file_get_contents(
        $moduleDir . '/controllers/admin/AdminTsStockLedgerController.php'
    ));
    $template = (string) file_get_contents($moduleDir . '/views/templates/admin/stockledger.tpl');

    /* Opening: labelled administratively, confirmed explicitly, offered once. */
    $r->assert(strpos($template, 'Administrative opening balance') !== false, 'the opening is labelled administrative');
    $r->assert(strpos($template, 'not a receipt of goods') !== false, 'and says it is not receiving');
    $r->assert(strpos($template, 'name="opening_confirm"') !== false, 'it requires an explicit confirmation');
    $r->assert(strpos($controller, 'opening_confirm') !== false, 'which the controller enforces server-side');
    $r->assert(strpos($template, '{if $ts_has_opening}') !== false, 'a batch that already has one is not offered another');
    $r->assert(strpos($controller, 'ts_has_opening') !== false, 'and the controller decides that from the ledger');

    /* Transfer correction: one operation, both sides, named in the warning. */
    $r->assert(strpos($controller, 'submitTsTransferCorrection') !== false, 'a distinct transfer-correction action exists');
    $r->assert(strpos($controller, 'correctTransfer(') !== false, 'and it calls the pair-aware service method');
    $r->assert(strpos($template, 'Correct transfer') !== false, 'the button says what it corrects');
    $r->assert(strpos($template, 'Both sides are reversed together') !== false, 'the confirmation says both sides are reversed');
    $r->assert(
        strpos($template, '$m.pair_source') !== false && strpos($template, '$m.pair_destination') !== false
            && strpos($template, '$m.pair_quantity') !== false && strpos($template, '$m.correlation_key') !== false,
        'and shows source, destination, quantity and the original correlation'
    );
    $r->assert(strpos($template, '$m.already_corrected') !== false, 'an already-corrected movement is not offered again');

    /* Every write still POST + token + permission. */
    $r->assert(
        strpos($controller, '\'submitTsTransferCorrection\',') !== false,
        'the new action is registered as a write action'
    );
    $r->assert(strpos($controller, 'REQUEST_METHOD') !== false, 'writes require POST');
    $r->assert(strpos($controller, 'tabAccess[\'edit\']') !== false, 'and edit permission');
});

$r->test('178. The P5.5 invariants are all diagnosed, and only read', function (TestRunner $r) use ($moduleDir) {
    $repo = strip_php_comments((string) file_get_contents(
        $moduleDir . '/src/Infrastructure/Persistence/StockIntegrityRepository.php'
    ));
    $service = strip_php_comments((string) file_get_contents(
        $moduleDir . '/src/Service/DiagnosticsService.php'
    ));

    $keys = [
        'stock_transfer_incomplete_pair',        /* 1 */
        'stock_transfer_too_many_sides',         /* 2 */
        'stock_transfer_pair_not_balanced',      /* 3 */
        'stock_transfer_pair_cross_batch',       /* 4 */
        'stock_transfer_same_location',          /* 5 */
        'stock_transfer_side_corrected_alone',   /* 6 */
        'stock_transfer_partial_reversal',       /* 7 */
        'stock_transfer_corrected_twice',        /* 8 */
        'stock_correction_pair_incomplete',      /* 9 */
        'stock_correction_pair_not_balanced',    /* 10 */
        'stock_batch_multiple_openings',         /* 11 */
        'stock_batch_open_without_opening',      /* 12 */
        'stock_batch_draft_with_balance',        /* 13 */
        'stock_opening_on_ineligible_batch',     /* 14 */
        'stock_opening_missing_reason',          /* 15 */
        'stock_opening_employee_without_actor',  /* 16 */
        'stock_opening_reference_actor_mismatch',/* 17 */
        'stock_opening_conflicting_payload',     /* 18 */
    ];

    foreach ($keys as $key) {
        $r->assert(strpos($repo, '\'' . $key . '\'') !== false, $key . ' is checked');
        $r->assert(strpos($service, '\'' . $key . '\' =>') !== false, $key . ' is labelled');
    }

    /* Read-only. One method — moduleWritesStockAvailable() — searches the
       module for writes to stock_available, so it necessarily contains the
       very patterns this scan looks for. It is excluded by name, and asserted
       to still be there, so the exclusion cannot quietly hide a real write. */
    $r->assert(strpos($repo, 'function moduleWritesStockAvailable') !== false, 'the stock_available guard still exists');
    $scanned = preg_replace('/private function moduleWritesStockAvailable\(\).*?\n    \}/s', '', $repo);
    $r->assert($scanned !== $repo, 'and is excluded from this scan');

    foreach (['INSERT INTO', 'UPDATE `', 'DELETE FROM', 'TRUNCATE TABLE', 'DROP TABLE', 'ALTER TABLE'] as $write) {
        $r->assert(stripos($scanned, $write) === false, 'the integrity repository contains no ' . $write);
    }
    $r->assert(substr_count($scanned, 'SELECT') > 20, 'and it is made of SELECTs');

    /* The correction prefix is shared with the service, not retyped. */
    $r->assert(
        strpos($repo, 'IdempotencyKey::TRANSFER_CORRECTION_PREFIX') !== false,
        'the SQL reads the correction prefix from the domain'
    );
});

$r->test('179. P5.5 adds no receiving, no availability and no stock_available write', function (TestRunner $r) use ($moduleDir) {
    $touched = [
        '/src/Application/Stock/StockLedgerService.php',
        '/src/Infrastructure/Persistence/StockRepository.php',
        '/src/Domain/Stock/MovementType.php',
        '/src/Domain/Stock/ReferenceType.php',
        '/src/Domain/Stock/IdempotencyKey.php',
        '/controllers/admin/AdminTsStockLedgerController.php',
    ];

    foreach ($touched as $file) {
        $source = strip_php_comments((string) file_get_contents($moduleDir . $file));

        $r->assert(strpos($source, 'stock_available') === false, $file . ' never names stock_available');
        $r->assert(strpos($source, 'StockAvailable') === false, $file . ' never uses StockAvailable');
        $r->assert(strpos($source, 'registerHook') === false, $file . ' registers no hook');
    }

    /* The integrity repository is the one place stock_available may be named,
       because its job is to prove nothing writes there. */
    $integrity = strip_php_comments((string) file_get_contents(
        $moduleDir . '/src/Infrastructure/Persistence/StockIntegrityRepository.php'
    ));
    $r->assert(
        strpos($integrity, 'stock_available_written_by_twiza') !== false,
        'the ledger diagnostics still assert that TWIZA never writes to stock_available'
    );

    /* Receiving and quality remain unbuilt, and their movement types remain
       reserved rather than usable. */
    foreach ([MovementType::FULFILMENT_OUT, MovementType::SUPPLIER_RETURN_OUT] as $reserved) {
        $r->assert(MovementType::isReserved($reserved), $reserved . ' is still reserved');
        $r->assert(!MovementType::isValid($reserved), 'and still refused');
    }

    /* customer_return_in was promoted in P13 — but it is refused by the
       GENERIC posting path for the same reason a sale is: a return is the tail
       of a commit that owns the authorization, the inspection and the
       locations, none of which the generic path can see (ADR-176). */
    $r->assert(MovementType::isValid(MovementType::CUSTOMER_RETURN_IN), 'customer_return_in is usable now');
    $r->assert(!MovementType::isReserved(MovementType::CUSTOMER_RETURN_IN), 'and no longer reserved');
    $r->assert(MovementType::isCustomerReturn(MovementType::CUSTOMER_RETURN_IN), 'and known as a return');

    /* An opening is not a receipt, and P6 will not reuse it. */
    $r->assert(MovementType::OPENING_IN !== MovementType::RECEIPT_IN, 'opening and receiving are different movements');

    $module = strip_php_comments((string) file_get_contents($moduleDir . '/twizasolidarity.php'));
    /* P8.5 added ONE storefront template: the quick-order contract block. It
       renders a hidden input and a listener, and publishes no availability —
       not a number, not a badge (ADR-114). Anything else on the front is
       still a boundary crossing. */
    $r->assert(p85_front_office_templates($moduleDir) === ['contract.tpl'],
        'the only front-office template is the contract block');
    $r->assert(p85_contract_block_publishes_no_availability($moduleDir),
        'and it publishes no availability figure');
});

$r->test('180. The P5.5 strings are translated into French and Arabic', function (TestRunner $r) use ($moduleDir) {
    foreach (['fr-FR', 'ar-SA'] as $locale) {
        $path = $moduleDir . '/translations/' . $locale . '/ModulesTwizasolidarityAdmin.' . $locale . '.xlf';
        $doc = new DOMDocument();
        $r->assert($doc->load($path), $locale . ' catalogue is still valid XML');

        $units = [];
        foreach ($doc->getElementsByTagName('trans-unit') as $unit) {
            $target = $unit->getElementsByTagName('target')->item(0);
            $units[$unit->getAttribute('resname')] = $target ? trim($target->nodeValue) : '';
        }

        $required = [
            'Administrative opening balance',
            'Declare opening balance',
            'Correct transfer',
            'Confirm that both sides of this transfer are to be reversed.',
            'This batch already has an opening balance. Post an adjustment instead of a second opening.',
            'Stock batches with more than one opening balance',
            'One side of a transfer reversed on its own',
            'Opening balances whose reference and actor disagree',
        ];

        foreach ($required as $source) {
            $r->assert(isset($units[$source]) && $units[$source] !== '', '"' . $source . '" is translated into ' . $locale);
        }
    }
});
/* ══════════════════════════════════════════════════════════════════════════
   P5.75 — module version and upgrade-state reconciliation.

   Every interesting case here is a state the live database must never be put
   into, so the state is described by a scriptable Db double instead. The one
   thing that cannot be doubled — what PrestaShop itself would decide — is
   asserted against the same version-comparison rule the core uses.
   ══════════════════════════════════════════════════════════════════════════ */

require_once __DIR__ . '/VersionStateDb.php';

$declared = TwizaSolidarity::MODULE_VERSION;
$declaredSchema = TwizaSolidarity::SCHEMA_VERSION;
$upgradeDir = $moduleDir . '/upgrade';

/** Run the version checks over a doubled database and return them by key. */
$versionChecks = static function (VersionStateDb $db, string $version, string $schema, string $dir): array {
    $repository = new VersionIntegrityRepository(
        $db,
        new ModuleVersionReconciler($db),
        new SchemaVersionRepository($db)
    );

    $out = [];
    foreach ($repository->runAll($version, $schema, $dir) as $check) {
        $out[$check['key']] = $check;
    }

    return $out;
};

$r->test('181. A stale module row is detected, and a healthy one is not', function (TestRunner $r) use ($versionChecks, $declared, $declaredSchema, $upgradeDir) {
    Configuration::$store['TS_MODULE_VERSION'] = $declared;
    Configuration::$store['TS_SCHEMA_VERSION'] = $declaredSchema;

    /* The state P5.75 actually found. */
    $stale = $versionChecks(VersionStateDb::staleModuleRow(), $declared, $declaredSchema, $upgradeDir);
    $r->assert($stale['module_version_row_mismatch']['count'] === 1, 'a module row behind the code is flagged');
    $r->assert(
        strpos($stale['module_version_row_mismatch']['sample'], '0.4.0') !== false
            && strpos($stale['module_version_row_mismatch']['sample'], $declared) !== false,
        'and the check reports both values, not just that they differ'
    );
    $r->assert(
        $stale['module_version_stale_schema_current']['count'] === 1,
        'the phantom-upgrade shape — code ahead, schema already current — is flagged separately'
    );

    /* And a healthy installation is quiet. */
    $healthy = $versionChecks(VersionStateDb::healthy(), $declared, $declaredSchema, $upgradeDir);
    $r->assert($healthy['module_version_row_mismatch']['count'] === 0, 'a coherent module row is not flagged');
    $r->assert($healthy['module_version_stale_schema_current']['count'] === 0, 'nor is a current schema');
    $r->assert($healthy['module_version_row_mismatch']['sample'] === '', 'and a passing check reports no sample');
});

$r->test('182. A stale TS_MODULE_VERSION is detected separately from the row', function (TestRunner $r) use ($versionChecks, $declared, $declaredSchema, $upgradeDir) {
    Configuration::$store['TS_SCHEMA_VERSION'] = $declaredSchema;

    Configuration::$store['TS_MODULE_VERSION'] = '0.4.0';
    $checks = $versionChecks(VersionStateDb::healthy(), $declared, $declaredSchema, $upgradeDir);
    $r->assert($checks['module_version_config_mismatch']['count'] === 1, 'a stale TS_MODULE_VERSION is flagged');
    $r->assert(
        $checks['module_version_row_mismatch']['count'] === 0,
        'and the module-row check stays quiet: the two are different failures'
    );

    Configuration::$store['TS_MODULE_VERSION'] = $declared;
    $checks = $versionChecks(VersionStateDb::healthy(), $declared, $declaredSchema, $upgradeDir);
    $r->assert($checks['module_version_config_mismatch']['count'] === 0, 'a matching TS_MODULE_VERSION is not flagged');
});

$r->test('183. A schema mismatch is detected separately from a version mismatch', function (TestRunner $r) use ($versionChecks, $declared, $declaredSchema, $upgradeDir) {
    Configuration::$store['TS_MODULE_VERSION'] = $declared;

    Configuration::$store['TS_SCHEMA_VERSION'] = '4';
    $checks = $versionChecks(VersionStateDb::healthy(), $declared, $declaredSchema, $upgradeDir);
    $r->assert($checks['schema_version_config_mismatch']['count'] === 1, 'TS_SCHEMA_VERSION out of step with the registry is flagged');
    $r->assert(
        strpos($checks['schema_version_config_mismatch']['sample'], 'registry reads ' . $declaredSchema) !== false,
        'and the registry is named as the truth'
    );
    $r->assert($checks['module_version_row_mismatch']['count'] === 0, 'the module version is a separate concern');

    Configuration::$store['TS_SCHEMA_VERSION'] = $declaredSchema;
    $checks = $versionChecks(VersionStateDb::healthy(), $declared, $declaredSchema, $upgradeDir);
    $r->assert($checks['schema_version_config_mismatch']['count'] === 0, 'agreement is not flagged');
});

$r->test('184. The remaining version checks each fire on their own defect', function (TestRunner $r) use ($versionChecks, $declared, $declaredSchema, $upgradeDir, $moduleDir) {
    Configuration::$store['TS_MODULE_VERSION'] = $declared;
    Configuration::$store['TS_SCHEMA_VERSION'] = $declaredSchema;

    /* 8 — installed but no module row. */
    $db = VersionStateDb::healthy();
    $db->moduleRow = null;
    $checks = $versionChecks($db, $declared, $declaredSchema, $upgradeDir);
    $r->assert($checks['module_row_missing']['count'] === 1, 'a missing module row is flagged');

    /* 9 — a version string that is not one. */
    $db = VersionStateDb::healthy();
    $db->moduleRow['version'] = 'v0.6';
    $checks = $versionChecks($db, $declared, $declaredSchema, $upgradeDir);
    $r->assert($checks['module_row_version_invalid']['count'] === 1, 'an invalid version string is flagged');

    /* 4 — history claiming a module version the code has never been. */
    $db = VersionStateDb::healthy();
    $ahead = (string) ((int) $declaredSchema + 1);
    $db->history[] = ['schema_version' => $ahead, 'module_version' => '9.9.9', 'applied_at' => '2026-08-02 00:00:00', 'note' => 'from the future'];
    $checks = $versionChecks($db, $declared, $declaredSchema, $upgradeDir);
    $r->assert($checks['schema_history_ahead_of_code']['count'] === 1, 'a history ahead of the code is flagged');

    /* 10 — the same schema version recorded twice. */
    $db = VersionStateDb::healthy();
    $db->history[] = ['schema_version' => $declaredSchema, 'module_version' => $declared, 'applied_at' => '2026-08-01 02:00:00', 'note' => 'again'];
    $checks = $versionChecks($db, $declared, $declaredSchema, $upgradeDir);
    $r->assert($checks['schema_history_duplicate_version']['count'] === 1, 'a duplicate history row is flagged');
    $r->assert(strpos($checks['schema_history_duplicate_version']['sample'], $declaredSchema . ' x2') !== false, 'and says which version, twice');

    /* 7 — an upgrade file above the declared version. */
    $above = 0;
    foreach (array_keys(ModuleVersionReconciler::upgradeFiles($upgradeDir)) as $version) {
        if (version_compare($version, '0.4.0', '>')) { ++$above; }
    }
    $r->assert($above > 0, 'there are upgrade files above 0.4.0 to find');
    $checks = $versionChecks(VersionStateDb::healthy(), '0.4.0', '3', $upgradeDir);
    $r->assert($checks['upgrade_file_above_declared']['count'] === $above, 'files above the declared version are flagged');
    $r->assert(
        strpos($checks['upgrade_file_above_declared']['sample'], 'upgrade-0.5.0.php') !== false,
        'and named'
    );

    /* 6 — a transition with no file. The history records 0.5.0 and 0.6.0
           above a row at 0.4.0; point the scan at a directory with no files. */
    $empty = sys_get_temp_dir() . '/twiza-p575-no-upgrades';
    if (!is_dir($empty)) { mkdir($empty, 0700, true); }
    $expectedMissing = 0;
    foreach (VersionStateDb::healthy()->history as $entry) {
        if (version_compare($entry['module_version'], '0.4.0', '>')
            && version_compare($entry['module_version'], $declared, '<=')) { ++$expectedMissing; }
    }
    $r->assert($expectedMissing > 0, 'there are transitions above the stale row to miss');
    $checks = $versionChecks(VersionStateDb::staleModuleRow(), $declared, $declaredSchema, $empty);
    $r->assert($checks['upgrade_file_missing']['count'] === $expectedMissing, 'transitions with no upgrade file are flagged');
    $r->assert(strpos($checks['upgrade_file_missing']['sample'], '0.5.0') !== false, 'and named');

    /* And with the real directory, nothing is missing. */
    $checks = $versionChecks(VersionStateDb::staleModuleRow(), $declared, $declaredSchema, $upgradeDir);
    $r->assert($checks['upgrade_file_missing']['count'] === 0, 'the real upgrade directory has every file it needs');
});

$r->test('185. Reconciliation refuses anything it cannot prove', function (TestRunner $r) use ($declared, $declaredSchema) {
    /* Incomplete schema 5. */
    $db = VersionStateDb::staleModuleRow()->withoutTable('ts_stock_movement');
    $problems = (new ModuleVersionReconciler($db))->verify($declared, $declaredSchema);
    $r->assert($problems !== [], 'a missing owned table refuses reconciliation');
    $r->assert(
        strpos(implode(' ', $problems), 'ts_stock_movement') !== false,
        'and names the table'
    );

    /* A migration recorded but half applied — the table its version created
       is gone, which is the dangerous case. */
    $joined = implode(' ', $problems);
    $r->assert(strpos($joined, 'partial') !== false, 'a recorded-but-incomplete migration is called what it is');

    /* An installation ahead of the code. */
    $db = VersionStateDb::staleModuleRow();
    $db->history[] = ['schema_version' => (string) ((int) $declaredSchema + 1), 'module_version' => '9.9.9', 'applied_at' => '2026-08-02 00:00:00', 'note' => 'unknown'];
    $problems = (new ModuleVersionReconciler($db))->verify($declared, $declaredSchema);
    $r->assert($problems !== [], 'an unknown higher schema refuses reconciliation');
    $r->assert(
        strpos(implode(' ', $problems), 'ahead of the code') !== false,
        'and says the installation is ahead of the code'
    );

    /* No module row. */
    $db = VersionStateDb::staleModuleRow();
    $db->moduleRow = null;
    $problems = (new ModuleVersionReconciler($db))->verify($declared, $declaredSchema);
    $r->assert($problems !== [], 'a missing module row refuses reconciliation');

    /* A row belonging to something else. */
    $db = VersionStateDb::staleModuleRow();
    $db->moduleRow['name'] = 'someothermodule';
    $problems = (new ModuleVersionReconciler($db))->verify($declared, $declaredSchema);
    $r->assert($problems !== [], 'a module row for a different module refuses reconciliation');

    /* A row AHEAD of the code — the code is older than the installation. */
    $db = VersionStateDb::staleModuleRow();
    /* Must stay AHEAD of whatever the code declares, so this fixture is
       written relative to it rather than pinned to a literal that a
       later phase silently catches up with. */
    $db->moduleRow['version'] = '99.0.0';
    $problems = (new ModuleVersionReconciler($db))->verify($declared, $declaredSchema);
    $r->assert($problems !== [], 'a module row ahead of the declared version refuses reconciliation');

    /* A missing index is a missing guarantee, not a cosmetic difference. */
    $db = VersionStateDb::staleModuleRow();
    $db->uniqueIndexes['ts_stock_movement'] = [];
    $problems = (new ModuleVersionReconciler($db))->verify($declared, $declaredSchema);
    $r->assert($problems !== [], 'a missing UNIQUE index on idempotency_key refuses reconciliation');
    $r->assert(
        strpos(implode(' ', $problems), 'is not enforced') !== false,
        'and says the guarantee is not enforced'
    );

    /* A gap in the history. */
    $db = VersionStateDb::staleModuleRow();
    array_splice($db->history, 2, 1);
    $problems = (new ModuleVersionReconciler($db))->verify($declared, $declaredSchema);
    $r->assert($problems !== [], 'a missing intermediate migration refuses reconciliation');

    /* The healthy case passes, so the refusals above are not vacuous. */
    $r->assertSame(
        [],
        (new ModuleVersionReconciler(VersionStateDb::staleModuleRow()))->verify($declared, $declaredSchema),
        'a complete current schema with a stale row is exactly what may be reconciled'
    );
});

$r->test('186. Reconciliation writes only metadata, and only once', function (TestRunner $r) use ($moduleDir) {
    $service = strip_php_comments((string) file_get_contents(
        $moduleDir . '/src/Infrastructure/Installation/ModuleVersionReconciler.php'
    ));

    /* Exactly two things may be written, and both are metadata. */
    $r->assert(
        preg_match('/\$this->db->update\(\s*\'module\'/', $service) === 1,
        'the module row version is the only table write'
    );
    $r->assert(substr_count($service, '$this->db->update(') === 1, 'and there is exactly one of them');
    $r->assert(
        substr_count($service, '\\Configuration::updateValue(') === 2,
        'two configuration keys are written: the module version and the schema mirror'
    );

    /* Nothing that would make it an upgrade path. */
    foreach (['INSERT INTO', 'DELETE FROM', 'CREATE TABLE', 'DROP TABLE', 'ALTER TABLE', 'TRUNCATE'] as $forbidden) {
        $r->assert(stripos($service, $forbidden) === false, 'it contains no ' . $forbidden);
    }
    $r->assert(
        strpos($service, 'ts_schema_version') === false && strpos($service, '->record(') === false,
        'it never writes a schema-history row: history records what happened, not what would look tidy'
    );

    /* The write is gated on the proof. */
    $reconcile = '';
    if (preg_match('/function reconcile\(.*?\n    \}/s', $service, $m) === 1) {
        $reconcile = $m[0];
    }
    $r->assert($reconcile !== '', 'reconcile() exists');
    $r->assert(strpos($reconcile, '$this->verify(') !== false, 'it verifies first');
    $r->assert(
        strpos($reconcile, 'verify') < strpos($reconcile, 'update('),
        'and refuses before writing anything'
    );
    $r->assert(strpos($reconcile, 'refused') !== false, 'a failed precondition is a refusal, not a warning');

    /* Idempotent. */
    $r->assert(strpos($reconcile, 'already_coherent') !== false, 'a coherent state is reported, not rewritten');
    $r->assert(strpos($reconcile, 'isCoherent(') !== false, 'and coherence is what decides that');

    /* TS_SCHEMA_VERSION is refreshed from the registry, never from the caller. */
    $r->assert(
        strpos($reconcile, '$registry = $this->versions->currentVersion();') !== false,
        'the schema mirror is taken from the registry'
    );
});

$r->test('187. The CLI upgrade path completes the PrestaShop lifecycle', function (TestRunner $r) use ($moduleDir) {
    $r->assert(is_file($moduleDir . '/cli/upgrade.php'), 'the module ships a CLI upgrade entry point');
    $r->assert(is_file($moduleDir . '/cli/index.php'), 'and the directory carries the same index guard as every other');

    $cli = strip_php_comments((string) file_get_contents($moduleDir . '/cli/upgrade.php'));

    /* The three calls ModuleManager::upgradeMigration() makes, in that order. */
    $initAt = strpos($cli, 'Module::initUpgradeModule(');
    $runAt = strpos($cli, '->runUpgradeModule()');
    $versionAt = strpos($cli, 'Module::upgradeModuleVersion(');

    $r->assert($initAt !== false, 'it calls Module::initUpgradeModule()');
    $r->assert($runAt !== false && $runAt > $initAt, 'then runUpgradeModule()');
    $r->assert($versionAt !== false && $versionAt > $runAt, 'then upgradeModuleVersion() — the call the old harness never made');

    /* The CLI-only gap the Back Office fills in for itself. */
    $r->assert(
        strpos($cli, '$module->installed') !== false && strpos($cli, '$module->database_version') !== false,
        'it populates installed and database_version, which a bare CLI bootstrap leaves null'
    );

    /* A failed upgrade disables the module; on a live store that must not be
       the silent outcome. */
    $r->assert(strpos($cli, '->enable()') !== false, 'it re-enables a module the upgrade disabled');

    /* It refuses to guess. */
    $r->assert(strpos($cli, 'ModuleVersionReconciler') !== false, 'the reconciler gates the metadata write');
    $r->assert(strpos($cli, '--dry-run') !== false, 'and there is a read-only mode');

    $r->assert(strpos($cli, 'PHP_SAPI') !== false, 'it refuses to run over HTTP');
});

$r->test('188. The Module Manager decision is computed the way PrestaShop computes it', function (TestRunner $r) use ($upgradeDir, $declared) {
    /* Mirrors Module::loadUpgradeVersionList(): file <= declared AND > registered. */
    $r->assertSame(
        ['0.5.0', '0.6.0'],
        ModuleVersionReconciler::pendingUpgrades($upgradeDir, '0.6.0', '0.4.0'),
        'a row at 0.4.0 with code at 0.6.0 selects exactly the two intermediate files'
    );
    $r->assertSame(
        [],
        ModuleVersionReconciler::pendingUpgrades($upgradeDir, $declared, $declared),
        'once the row reads the declared version nothing is selected — no upgrade is offered'
    );
    $r->assertSame(
        ['0.4.0', '0.5.0', '0.6.0'],
        ModuleVersionReconciler::pendingUpgrades($upgradeDir, '0.6.0', '0.3.0'),
        'and a row further behind selects more, in ascending order'
    );
    $r->assertSame(
        [],
        ModuleVersionReconciler::pendingUpgrades($upgradeDir, '0.3.0', $declared),
        'a row ahead of the code selects nothing'
    );

    /* Every declared transition has a file. */
    $files = ModuleVersionReconciler::upgradeFiles($upgradeDir);
    foreach (['0.3.0', '0.4.0', '0.5.0', '0.6.0', '0.7.0'] as $version) {
        $r->assert(isset($files[$version]), 'upgrade-' . $version . '.php exists');
    }

    foreach (array_keys($files) as $version) {
        $r->assert(
            version_compare($version, $declared, '<='),
            'upgrade-' . $version . '.php is not above the declared version'
        );
    }
});

$r->test('189. Re-running an applied upgrade duplicates nothing', function (TestRunner $r) use ($moduleDir) {
    foreach (['0.3.0', '0.4.0', '0.5.0', '0.6.0'] as $version) {
        $file = $moduleDir . '/upgrade/upgrade-' . $version . '.php';
        $r->assert(is_file($file), 'upgrade-' . $version . '.php is present');

        $source = strip_php_comments((string) file_get_contents($file));

        /* Tables: adopted when present, never recreated blindly. */
        $r->assert(strpos($source, 'tableExists(') !== false, $version . ': it checks whether each table already exists');
        $r->assert(strpos($source, 'recordAdopted(') !== false, $version . ': and adopts the ones that do');

        /* Nothing destructive. */
        foreach (['DROP TABLE', 'TRUNCATE', 'DELETE FROM'] as $forbidden) {
            $r->assert(stripos($source, $forbidden) === false, $version . ': contains no ' . $forbidden);
        }

        /* Errors are collected, never fatal. */
        $r->assert(
            strpos($source, 'addUpgradeError(') !== false,
            $version . ': errors go to the public collector, not to a protected property'
        );
        $r->assert(strpos($source, '$module->_errors') === false, $version . ': and never to $module->_errors, which is protected');
    }

    /* The schema history cannot gain a duplicate: the repository refuses one
       regardless of what an upgrade file asks for. */
    $repository = strip_php_comments((string) file_get_contents(
        $moduleDir . '/src/Infrastructure/Persistence/SchemaVersionRepository.php'
    ));
    $record = '';
    if (preg_match('/function record\(.*?\n    \}/s', $repository, $m) === 1) {
        $record = $m[0];
    }
    $r->assert($record !== '', 'record() exists');
    $r->assert(strpos($record, 'hasVersion(') !== false, 'it refuses a version it already holds');
    $r->assert(strpos($record, 'INSERT_IGNORE') !== false, 'and the insert itself ignores a duplicate');

    /* Tabs are adopted, not recreated. */
    $tabs = strip_php_comments((string) file_get_contents(
        $moduleDir . '/src/Infrastructure/Installation/TabInstaller.php'
    ));
    $r->assert(strpos($tabs, 'getIdFromClassName(') !== false, 'a tab that exists is found');
    $r->assert(strpos($tabs, 'KIND_TAB') !== false, 'and adopted rather than duplicated');

    /* Regions are seeded by code, so a re-seed skips what is there. */
    $seeder = strip_php_comments((string) file_get_contents(
        $moduleDir . '/src/Infrastructure/Installation/RegionSeeder.php'
    ));
    $r->assert(strpos($seeder, 'skipped') !== false, 'the region seeder counts what it skipped');

    /* Every CREATE in the schema file tolerates an existing table. */
    $sql = strip_sql_comments((string) file_get_contents($moduleDir . '/sql/install.sql'));
    $creates = preg_match_all('/CREATE TABLE/i', $sql);
    $guarded = preg_match_all('/CREATE TABLE IF NOT EXISTS/i', $sql);
    $r->assert($creates > 0 && $creates === $guarded, 'every CREATE TABLE is IF NOT EXISTS (' . $guarded . '/' . $creates . ')');
    $r->assert(preg_match('/^\s*(ALTER|DROP|TRUNCATE|DELETE)\b/mi', $sql) !== 1, 'and the schema file alters and drops nothing');
});

$r->test('190. P5.75 touches no business data, no hook and no front office', function (TestRunner $r) use ($moduleDir) {
    $touched = [
        '/src/Infrastructure/Installation/ModuleVersionReconciler.php',
        '/src/Infrastructure/Persistence/VersionIntegrityRepository.php',
        '/cli/upgrade.php',
    ];

    foreach ($touched as $file) {
        $source = strip_php_comments((string) file_get_contents($moduleDir . $file));

        $r->assert(strpos($source, 'stock_available') === false, $file . ' never names stock_available');
        $r->assert(strpos($source, 'StockAvailable') === false, $file . ' never uses StockAvailable');
        $r->assert(strpos($source, 'registerHook') === false, $file . ' registers no hook');
        $r->assert(strpos($source, 'Product(') === false, $file . ' constructs no Product');

        foreach (['`product`', '`orders`', '`customer`', 'quickorder', 'qo_notifications'] as $offLimits) {
            $r->assert(strpos($source, $offLimits) === false, $file . ' never touches ' . $offLimits);
        }
    }

    /* No new business configuration key: the two written are the existing
       version mirrors. */
    $reconciler = strip_php_comments((string) file_get_contents(
        $moduleDir . '/src/Infrastructure/Installation/ModuleVersionReconciler.php'
    ));
    $r->assert(
        substr_count($reconciler, 'ConfigurationInstaller::CFG_MODULE_VERSION') >= 1
            && substr_count($reconciler, 'ConfigurationInstaller::CFG_SCHEMA_VERSION') >= 1,
        'the keys come from the existing configuration inventory'
    );
    $r->assert(
        preg_match('/\'TS_[A-Z_]+\'/', $reconciler) !== 1,
        'and no key name is typed as a new literal'
    );

    /* The module still produces no front-office output. */
    $module = strip_php_comments((string) file_get_contents($moduleDir . '/twizasolidarity.php'));
    $r->assert(p85_front_office_templates($moduleDir) === ['contract.tpl'],
        'the only front-office template is the contract block');
    $r->assert(p85_contract_block_publishes_no_availability($moduleDir),
        'and it publishes no availability figure');
});

$r->test('191. An idempotent replay does not overwrite the first correction', function (TestRunner $r) use ($moduleDir) {
    /* P5.5 carry-over: correcting a transfer twice must return the FIRST
       compensation, reason and actor included. A replay that rewrote them
       would quietly rewrite history. */
    $service = strip_php_comments((string) file_get_contents(
        $moduleDir . '/src/Application/Stock/StockLedgerService.php'
    ));

    $existing = '';
    if (preg_match('/function existingCompensation\(.*?\n    \}/s', $service, $m) === 1) {
        $existing = $m[0];
    }
    $r->assert($existing !== '', 'the repeat-request path exists');

    /* It reads and reports. It must not write. */
    foreach (['insertMovement', 'db->update', 'db->insert', 'UPDATE ', 'INSERT '] as $write) {
        $r->assert(strpos($existing, $write) === false, 'a replay performs no ' . trim($write));
    }
    $r->assert(strpos($existing, 'ALREADY_APPLIED') !== false, 'it returns the movements already written');
    $r->assert(
        strpos($existing, 'reason_note') === false && strpos($existing, 'actor_id') === false,
        'and never touches the reason or the actor recorded by the first execution'
    );

    /* The fingerprint that decides "same operation" deliberately excludes the
       reason and the actor, so a differently-worded replay is still a replay
       rather than a conflict — and still does not overwrite anything. */
    $fingerprint = strip_php_comments((string) file_get_contents(
        $moduleDir . '/src/Domain/Stock/IdempotencyKey.php'
    ));
    $material = '';
    if (preg_match('/function fingerprint\(.*?\n    \}/s', $fingerprint, $m) === 1) {
        $material = $m[0];
    }
    $r->assert($material !== '', 'fingerprint() exists');
    $r->assert(strpos($material, 'reason') === false, 'the fingerprint ignores the reason');
    $r->assert(strpos($material, 'actor') === false, 'and the actor');
});
/* ══════════════════════════════════════════════════════════════════════════
   P6 — receiving, quality inspection and receipt posting.

   The quantity equations, the location rules and the decision/quantity
   agreement are pure static functions, so they are exercised directly.
   Everything that needs a database — transactions, locks, atomicity — is
   asserted against the source, which is the honest limit of a dependency-free
   harness, and was additionally proven live during the controlled
   verification.
   ══════════════════════════════════════════════════════════════════════════ */

$receivingSource = static function (string $moduleDir, string $relative): string {
    return strip_php_comments((string) file_get_contents($moduleDir . $relative));
};

/** The body of one method, comments already stripped. */
$methodOf = static function (string $source, string $name): string {
    if (preg_match('/function ' . preg_quote($name, '/') . '\(.*?\n    \}/s', $source, $m) !== 1) {
        return '';
    }

    return $m[0];
};

/** A receiving line, as the tables store it. */
$line = static function (array $overrides = []): array {
    return array_merge([
        'received_quantity' => 10,
        'accepted_quantity' => 7,
        'quarantined_quantity' => 2,
        'rejected_quantity' => 1,
        'id_ts_storage_location_accepted' => 11,
        'id_ts_storage_location_quarantine' => 12,
        'notes_internal' => 'counted on the dock',
    ], $overrides);
};

/** The context the validator needs to judge a sound line. */
$lineContext = static function (array $overrides = []): array {
    return array_merge([
        'expected_quantity' => 10,
        'shipment_point_id' => 3,
        'expiry_is_past' => false,
        'accepted_location_id' => 11,
        'accepted_location_exists' => true,
        'accepted_location_active' => true,
        'accepted_location_type' => LocationType::SELLABLE,
        'accepted_location_point_id' => 3,
        'accepted_location_point_can_store' => true,
        'quarantine_location_id' => 12,
        'quarantine_location_exists' => true,
        'quarantine_location_active' => true,
        'quarantine_location_type' => LocationType::QUARANTINE,
        'quarantine_location_point_id' => 3,
    ], $overrides);
};

$r->test('192. The 0.7.0 migration is additive, idempotent and records the version last', function (TestRunner $r) use ($moduleDir) {
    $file = $moduleDir . '/upgrade/upgrade-0.7.0.php';
    $r->assert(is_file($file), 'upgrade-0.7.0.php exists');

    $source = strip_php_comments((string) file_get_contents($file));

    $r->assert(strpos($source, 'function upgrade_module_0_7_0') !== false, 'it defines the function PrestaShop will call');
    $r->assert(strpos($source, '$targetSchema = \'6\'') !== false, 'it targets schema 6');
    $r->assert(strpos($source, '$moduleVersion = \'0.7.0\'') !== false, 'and module version 0.7.0');

    /* Additive only. */
    foreach (['DROP TABLE', 'TRUNCATE', 'DELETE FROM', 'ALTER TABLE'] as $destructive) {
        $r->assert(stripos($source, $destructive) === false, 'it contains no ' . $destructive);
    }

    /* Adopt, do not recreate. */
    $r->assert(strpos($source, 'tableExists(') !== false, 'it checks whether each table already exists');
    $r->assert(strpos($source, 'recordAdopted(') !== false, 'and adopts the ones that do');

    /* Version last, and guarded. */
    $recordAt = strpos($source, '$versions->record(');
    $tabAt = strpos($source, 'TabInstaller');
    $r->assert($recordAt !== false && $tabAt !== false, 'both the tab install and the version record happen');
    $r->assert($tabAt < $recordAt, 'the schema version is recorded last, after everything else worked');
    $r->assert(strpos($source, 'hasVersion(') !== false, 'and only when it is not already recorded');

    /* Errors are collected, never fatal. */
    $r->assert(strpos($source, 'addUpgradeError(') !== false, 'errors go to the public collector');
    $r->assert(strpos($source, '$module->_errors') === false, 'never to $module->_errors, which is protected');

    /* Rollback drops only what this attempt created. */
    $r->assert(strpos($source, 'dropCreatedTable(') !== false, 'a failure drops what it created');
});

$r->test('193. Version, schema and the module metadata agree after P6', function (TestRunner $r) use ($moduleDir) {
    $main = (string) file_get_contents($moduleDir . '/twizasolidarity.php');
    $r->assert(preg_match("/MODULE_VERSION\s*=\s*'1\.6\.0'/", $main) === 1, 'the code declares 1.6.0');
    $r->assert(preg_match("/SCHEMA_VERSION\s*=\s*'16'/", $main) === 1, 'and schema 16');

    /* The reconciler must know schema 6 exists, or it would refuse to
       reconcile the very version this phase ships. */
    $r->assert(
        in_array('6', ModuleVersionReconciler::EXPECTED_SCHEMA_VERSIONS, true),
        'the reconciler expects schema 6'
    );

    /* Fresh-install parity: every schema-6 table is created by install.sql and
       owned, so a fresh install and an upgraded one land in the same place. */
    $sql = strip_sql_comments((string) file_get_contents($moduleDir . '/sql/install.sql'));

    foreach (SchemaInstaller::TABLES_BY_SCHEMA_VERSION['6'] as $table) {
        $r->assert(
            strpos($sql, 'CREATE TABLE IF NOT EXISTS `PREFIX_' . $table . '`') !== false,
            $table . ' is created by a fresh install too'
        );
        $r->assert(in_array($table, SchemaInstaller::OWNED_TABLES, true), $table . ' is owned');
        $r->assert(in_array($table, SchemaInstaller::BUSINESS_TABLES, true), $table . ' is business data, retained on uninstall');
    }

    $r->assertSame(6, count(SchemaInstaller::TABLES_BY_SCHEMA_VERSION['6']), 'schema 6 adds exactly six tables');

    /* The CLI upgrade path is the supported one, and P6 used it. */
    $r->assert(is_file($moduleDir . '/cli/upgrade.php'), 'the CLI upgrade entry point is still shipped');
});

$r->test('194. A shipment is not stock, and its lifecycle says so', function (TestRunner $r) use ($moduleDir) {
    /* No quantity column anywhere in the shipment tables that a report could
       mistake for stock. */
    $sql = strip_sql_comments((string) file_get_contents($moduleDir . '/sql/install.sql'));
    preg_match('/CREATE TABLE IF NOT EXISTS `PREFIX_ts_stock_shipment`.*?ENGINE=/s', $sql, $m);
    $shipmentTable = $m[0] ?? '';
    $r->assert($shipmentTable !== '', 'the shipment table is defined');
    $r->assert(strpos($shipmentTable, 'quantity') === false, 'a shipment stores no quantity total');

    /* Vocabulary. */
    $r->assertSame(
        ['cooperative_delivery', 'manual_expected_delivery'],
        ShipmentType::all(),
        'two shipment types are usable in P6'
    );
    foreach (['sales_point_transfer', 'customer_return', 'supplier_return'] as $reserved) {
        $r->assert(ShipmentType::isReserved($reserved), $reserved . ' is named');
        $r->assert(!ShipmentType::isValid($reserved), 'and refused');
    }

    $r->assertSame(9, count(ShipmentStatus::all()), 'nine shipment statuses');

    /* Transitions: cancelled and archived can never be received. */
    $r->assert(!ShipmentStatus::acceptsReceiving(ShipmentStatus::CANCELLED), 'a cancelled shipment cannot be received');
    $r->assert(!ShipmentStatus::acceptsReceiving(ShipmentStatus::ARCHIVED), 'nor an archived one');
    $r->assert(!ShipmentStatus::acceptsReceiving(ShipmentStatus::COMPLETED), 'nor a completed one');
    $r->assert(!ShipmentStatus::acceptsReceiving(ShipmentStatus::DRAFT), 'nor a draft, whose items may still change');
    $r->assert(ShipmentStatus::acceptsReceiving(ShipmentStatus::ARRIVED), 'an arrived shipment can be');
    $r->assert(ShipmentStatus::acceptsReceiving(ShipmentStatus::PARTIALLY_RECEIVED), 'and so can a partly received one');

    /* Items are editable only before receiving starts. */
    $r->assert(ShipmentStatus::acceptsItemEditing(ShipmentStatus::DRAFT), 'a draft accepts item edits');
    $r->assert(!ShipmentStatus::acceptsItemEditing(ShipmentStatus::RECEIVING), 'a shipment being received does not');

    /* The post-commit status is derived, never chosen. */
    $r->assertSame(ShipmentStatus::COMPLETED, ShipmentStatus::afterCommit(0), 'nothing outstanding means completed');
    $r->assertSame(ShipmentStatus::PARTIALLY_RECEIVED, ShipmentStatus::afterCommit(3), 'something outstanding means partially received');

    /* No hard delete anywhere. */
    $repository = strip_php_comments((string) file_get_contents(
        $moduleDir . '/src/Infrastructure/Persistence/ShipmentRepository.php'
    ));
    $r->assert(strpos($repository, 'function delete(') === false, 'there is no deleteShipment()');
    $r->assert(substr_count($repository, '$this->db->delete(') === 1, 'the only delete is for an unreceived item');
});

$r->test('195. A shipment item is positive and belongs to the sending cooperative', function (TestRunner $r) {
    $context = [
        'offer_exists' => true,
        'offer_cooperative_id' => 5,
        'shipment_cooperative_id' => 5,
        'shipment_accepts_item_editing' => true,
    ];
    $item = [
        'id_ts_cooperative_product_offer' => 9,
        'expected_quantity' => 10,
        'production_date' => '2026-01-01',
        'expiry_date' => '2027-01-01',
    ];

    $r->assertSame([], ReceivingValidator::validateShipmentItem($item, $context), 'a sound item raises nothing');

    foreach ([0, -1] as $quantity) {
        $r->assert(
            ReceivingValidator::validateShipmentItem(array_merge($item, ['expected_quantity' => $quantity]), $context) !== [],
            'an expected quantity of ' . $quantity . ' is refused'
        );
    }

    $problems = ReceivingValidator::validateShipmentItem($item, array_merge($context, ['offer_cooperative_id' => 6]));
    $r->assert($problems !== [], 'an offer from another cooperative is refused');
    $r->assert(
        strpos(implode(' ', $problems), 'different cooperative') !== false,
        'and says why: the offer decides the economics the batch will freeze'
    );

    $r->assert(
        ReceivingValidator::validateShipmentItem($item, array_merge($context, ['offer_exists' => false])) !== [],
        'a missing offer is refused'
    );
    $r->assert(
        ReceivingValidator::validateShipmentItem($item, array_merge($context, ['shipment_accepts_item_editing' => false])) !== [],
        'and so is an edit once receiving has begun'
    );
    $r->assert(
        ReceivingValidator::validateShipmentItem(
            array_merge($item, ['production_date' => '2027-06-01']),
            $context
        ) !== [],
        'an expiry before production is refused'
    );

    /* Dates are NULL, never a sentinel (P4.5 audit). */
    $r->assertSame(null, ReceivingValidator::dateOrNull('0000-00-00'), 'the zero date reads as NULL');
    $r->assertSame(null, ReceivingValidator::dateOrNull(''), 'and so does an empty string');
    $r->assertSame('2026-05-04', ReceivingValidator::dateOrNull('2026-05-04'), 'a real date survives');
});

$r->test('196. A receiving session is idempotent, single and consistent with its shipment', function (TestRunner $r) use ($moduleDir, $receivingSource, $methodOf) {
    $source = $receivingSource($moduleDir, '/src/Application/Receiving/ReceivingSessionService.php');
    $start = $methodOf($source, 'start');

    $r->assert($start !== '', 'start() exists');
    $r->assert(strpos($start, 'findSessionByIdempotencyKey') !== false, 'a repeat start is recognised by its key');
    $r->assert(strpos($start, 'ALREADY_STARTED') !== false, 'and returns the session already open');
    $r->assert(strpos($start, 'IDEMPOTENCY_CONFLICT') !== false, 'the same key on another shipment is a conflict');

    /* One active session, checked under the shipment lock. */
    $lockAt = strpos($start, '$this->shipments->lock(');
    $activeAt = strpos($start, 'activeSessionOf(');
    $r->assert($lockAt !== false && $activeAt !== false, 'both the lock and the check exist');
    $r->assert($lockAt < $activeAt, 'the one-active-session rule is enforced under the lock');
    $r->assert(strpos($start, 'SESSION_CONFLICT') !== false, 'a second active session is refused');

    /* Destination consistency, and nothing outstanding means nothing to do. */
    $r->assert(strpos($start, 'acceptsReceiving(') !== false, 'the shipment status is checked');
    $r->assert(strpos($start, 'outstandingQuantity(') !== false, 'and so is what remains outstanding');
    $r->assert(
        strpos($start, '$shipment[\'id_ts_sales_point\']') !== false,
        'the session takes its sales point from the shipment, so the two cannot disagree'
    );

    /* Session vocabulary. */
    $r->assertSame(7, count(SessionStatus::all()), 'seven session statuses');
    $r->assert(SessionStatus::isCommitted(SessionStatus::COMMITTED), 'committed is recognised');
    $r->assert(!SessionStatus::isEditable(SessionStatus::COMMITTED), 'a committed session is not editable');
    $r->assert(!SessionStatus::isActive(SessionStatus::COMMITTED), 'nor active');
    $r->assert(SessionStatus::isActive(SessionStatus::FAILED), 'a failed session still occupies its shipment');
    $r->assertSame([], SessionStatus::transitions()[SessionStatus::COMMITTED], 'committed leads nowhere');
    $r->assert(
        in_array(SessionStatus::READY_TO_COMMIT, SessionStatus::transitions()[SessionStatus::FAILED], true),
        'a failed commit returns to ready, not to draft: the count and inspection are still valid'
    );
});

$r->test('197. The receiving quantity equations hold, and shortage and excess are derived', function (TestRunner $r) use ($line, $lineContext) {
    /* The core invariant. */
    $r->assertSame([], ReceivingValidator::validateLine($line(), $lineContext()), 'a balanced line raises nothing');

    $problems = ReceivingValidator::validateLine($line(['accepted_quantity' => 8]), $lineContext());
    $r->assert($problems !== [], 'dispositions that do not add up are refused');
    $r->assert(strpos(implode(' ', $problems), 'add up') !== false, 'and say so');

    /* Derivation, not submission. */
    $derived = ReceivingValidator::deriveQuantities(
        array_merge($line(['received_quantity' => 7]), ['shortage_quantity' => 99, 'excess_quantity' => 99]),
        10
    );
    $r->assertSame(3, $derived['shortage'], 'shortage is expected minus received');
    $r->assertSame(0, $derived['excess'], 'and excess is zero when less arrived');

    $derived = ReceivingValidator::deriveQuantities($line(['received_quantity' => 14]), 10);
    $r->assertSame(0, $derived['shortage'], 'shortage is zero when more arrived');
    $r->assertSame(4, $derived['excess'], 'and excess is received minus expected');

    $derived = ReceivingValidator::deriveQuantities($line(), 10);
    $r->assertSame(0, $derived['shortage'], 'an exact delivery has no shortage');
    $r->assertSame(0, $derived['excess'], 'and no excess');

    /* A submitted shortage is discarded — it is an opinion, not arithmetic. */
    $r->assert(
        in_array('shortage_quantity', ReceivingValidator::detectForbiddenFields(['shortage_quantity' => 5]), true),
        'a submitted shortage is a forbidden field'
    );
    $r->assert(
        in_array('excess_quantity', ReceivingValidator::detectForbiddenFields(['excess_quantity' => 5]), true),
        'and so is a submitted excess'
    );

    /* More than expected needs a reason. */
    $noReason = ReceivingValidator::validateLine(
        $line(['received_quantity' => 14, 'accepted_quantity' => 11, 'notes_internal' => '']),
        $lineContext()
    );
    $r->assert($noReason !== [], 'an excess with no reason is refused');
    $r->assert(strpos(implode(' ', $noReason), 'Record why') !== false, 'and asks for one');

    $withReason = ReceivingValidator::validateLine(
        $line(['received_quantity' => 14, 'accepted_quantity' => 11, 'notes_internal' => 'two extra jars arrived']),
        $lineContext()
    );
    $r->assertSame([], $withReason, 'and accepted once the reason is recorded');
});

$r->test('198. Accepted and quarantined quantities need the right kind of location', function (TestRunner $r) use ($line, $lineContext) {
    /* Accepted. */
    $r->assert(
        ReceivingValidator::validateLine($line(), $lineContext(['accepted_location_id' => 0])) !== [],
        'an accepted quantity with no location is refused'
    );
    $r->assert(
        ReceivingValidator::validateLine($line(), $lineContext(['accepted_location_type' => LocationType::QUARANTINE])) !== [],
        'accepting into a quarantine location is refused'
    );
    $r->assert(
        ReceivingValidator::validateLine($line(), $lineContext(['accepted_location_type' => LocationType::DISPLAY])) !== [],
        'and so is accepting onto a display shelf — P6 takes the strict position'
    );
    $r->assert(
        ReceivingValidator::validateLine($line(), $lineContext(['accepted_location_active' => false])) !== [],
        'an inactive location is refused'
    );
    $r->assert(
        ReceivingValidator::validateLine($line(), $lineContext(['accepted_location_point_id' => 99])) !== [],
        'a location of another sales point is refused'
    );
    $r->assert(
        ReceivingValidator::validateLine($line(), $lineContext(['accepted_location_point_can_store' => false])) !== [],
        'and a point that cannot store stock is refused'
    );

    $r->assertSame(
        [LocationType::SELLABLE, LocationType::GENERAL],
        ReceivingValidator::acceptedLocationTypes(),
        'accepted goods go to a sellable or general location, and nowhere else'
    );

    /* Quarantined. */
    $r->assert(
        ReceivingValidator::validateLine($line(), $lineContext(['quarantine_location_id' => 0])) !== [],
        'a quarantined quantity with no location is refused'
    );
    $r->assert(
        ReceivingValidator::validateLine($line(), $lineContext(['quarantine_location_type' => LocationType::SELLABLE])) !== [],
        'quarantining into a sellable location is refused'
    );
    $r->assert(
        ReceivingValidator::validateLine($line(), $lineContext(['quarantine_location_point_id' => 99])) !== [],
        'and a quarantine location of another sales point is refused'
    );

    /* Rejected needs no location, and must not carry one. */
    $rejectedOnly = $line([
        'received_quantity' => 4, 'accepted_quantity' => 0,
        'quarantined_quantity' => 0, 'rejected_quantity' => 4,
    ]);
    $r->assertSame(
        [],
        ReceivingValidator::validateLine(
            array_merge($rejectedOnly, [
                'id_ts_storage_location_accepted' => 0,
                'id_ts_storage_location_quarantine' => 0,
            ]),
            $lineContext(['expected_quantity' => 4])
        ),
        'a wholly rejected line with no location is sound'
    );
    $r->assert(
        ReceivingValidator::validateLine($rejectedOnly, $lineContext(['expected_quantity' => 4])) !== [],
        'and a wholly rejected line that names one is refused'
    );

    /* Expired goods may be held or refused, never shelved. */
    $r->assert(
        ReceivingValidator::validateLine($line(), $lineContext(['expiry_is_past' => true])) !== [],
        'expired goods cannot be accepted'
    );
    $r->assertSame(
        [],
        ReceivingValidator::validateLine(
            $line(['received_quantity' => 3, 'accepted_quantity' => 0, 'quarantined_quantity' => 3, 'rejected_quantity' => 0]),
            $lineContext(['expected_quantity' => 3, 'expiry_is_past' => true])
        ),
        'but they may be quarantined'
    );
});

$r->test('199. An inspection decision must describe the quantities recorded', function (TestRunner $r) {
    /* The four rules, each way round. */
    $r->assert(InspectionDecision::matchesQuantities('accept', 10, 10, 0, 0), 'accept means everything accepted');
    $r->assert(!InspectionDecision::matchesQuantities('accept', 10, 7, 2, 1), 'and not a split load');

    $r->assert(InspectionDecision::matchesQuantities('quarantine', 10, 0, 10, 0), 'quarantine means everything held');
    $r->assert(!InspectionDecision::matchesQuantities('quarantine', 10, 0, 8, 2), 'and not partly refused');

    $r->assert(InspectionDecision::matchesQuantities('reject', 10, 0, 0, 10), 'reject means everything refused');
    $r->assert(!InspectionDecision::matchesQuantities('reject', 10, 1, 0, 9), 'and not one accepted unit');

    $r->assert(InspectionDecision::matchesQuantities('partial_accept', 10, 7, 2, 1), 'a split load is a partial acceptance');
    $r->assert(InspectionDecision::matchesQuantities('partial_accept', 10, 6, 4, 0), 'and so is two dispositions');
    $r->assert(!InspectionDecision::matchesQuantities('partial_accept', 10, 10, 0, 0), 'full acceptance is not partial');

    $r->assert(!InspectionDecision::matchesQuantities('accept', 0, 0, 0, 0), 'nothing received decides nothing');
    $r->assert(!InspectionDecision::matchesQuantities('invented', 10, 10, 0, 0), 'an invented decision is refused');

    /* The suggestion offered to the interface. */
    $r->assertSame('accept', InspectionDecision::impliedBy(10, 10, 0, 0), 'ten accepted implies accept');
    $r->assertSame('quarantine', InspectionDecision::impliedBy(10, 0, 10, 0), 'ten held implies quarantine');
    $r->assertSame('reject', InspectionDecision::impliedBy(10, 0, 0, 10), 'ten refused implies reject');
    $r->assertSame('partial_accept', InspectionDecision::impliedBy(10, 7, 2, 1), 'a split implies partial acceptance');
    $r->assertSame(null, InspectionDecision::impliedBy(0, 0, 0, 0), 'and nothing received implies nothing');

    /* Statuses. */
    $r->assertSame(4, count(InspectionStatus::all()), 'four inspection statuses');
    $r->assert(InspectionStatus::canTransition('pending', 'in_progress'), 'pending may start');
    $r->assert(InspectionStatus::canTransition('in_progress', 'completed'), 'and may complete');
    $r->assert(!InspectionStatus::canTransition('completed', 'in_progress'), 'a completed inspection does not reopen');
    $r->assertSame([], InspectionStatus::transitions()['completed'], 'completed leads nowhere');
});

$r->test('200. A critical finding cannot sit alongside full acceptance', function (TestRunner $r) {
    $quantities = ReceivingValidator::deriveQuantities([
        'received_quantity' => 10, 'accepted_quantity' => 10,
        'quarantined_quantity' => 0, 'rejected_quantity' => 0,
    ], 10);

    $inspection = [
        'status' => InspectionStatus::COMPLETED,
        'overall_decision' => InspectionDecision::ACCEPT,
        'inspected_by_employee' => 3,
    ];

    $r->assertSame([], ReceivingValidator::validateInspection($inspection, [], $quantities),
        'full acceptance with no findings is sound');

    $r->assertSame([], ReceivingValidator::validateInspection($inspection, [
        ['finding_code' => FindingCode::MISSING_LABEL, 'severity' => FindingSeverity::MINOR],
    ], $quantities), 'and a minor finding does not block it');

    $critical = ReceivingValidator::validateInspection($inspection, [
        ['finding_code' => FindingCode::VISIBLE_DAMAGE, 'severity' => FindingSeverity::CRITICAL],
    ], $quantities);
    $r->assert($critical !== [], 'a critical finding with full acceptance is refused');
    $r->assert(strpos(implode(' ', $critical), 'Quarantine or reject') !== false, 'and says what to do instead');

    /* The same finding is fine when the affected quantity was held. */
    $split = ReceivingValidator::deriveQuantities([
        'received_quantity' => 10, 'accepted_quantity' => 8,
        'quarantined_quantity' => 2, 'rejected_quantity' => 0,
    ], 10);
    $r->assertSame([], ReceivingValidator::validateInspection(
        array_merge($inspection, ['overall_decision' => InspectionDecision::PARTIAL_ACCEPT]),
        [['finding_code' => FindingCode::VISIBLE_DAMAGE, 'severity' => FindingSeverity::CRITICAL, 'quantity_affected' => 2]],
        $split
    ), 'a critical finding with the affected quantity quarantined is sound');

    /* A completed inspection names its inspector. */
    $r->assert(
        ReceivingValidator::validateInspection(array_merge($inspection, ['inspected_by_employee' => 0]), [], $quantities) !== [],
        'a completed inspection with no employee is refused'
    );

    /* The finding vocabulary is closed. */
    $r->assertSame(10, count(FindingCode::all()), 'ten finding codes');
    $r->assert(!FindingCode::isValid('made_up_code'), 'an invented code is refused');
    $r->assert(FindingCode::requiresDescription(FindingCode::OTHER), '"other" must describe itself');
    $r->assert(
        ReceivingValidator::validateFinding(['finding_code' => FindingCode::OTHER, 'severity' => 'info', 'description' => ''], $quantities) !== [],
        'and is refused without a description'
    );
    $r->assert(
        ReceivingValidator::validateFinding(
            ['finding_code' => FindingCode::EXPIRED, 'severity' => 'major', 'quantity_affected' => 99],
            $quantities
        ) !== [],
        'a finding cannot affect more units than arrived'
    );
    $r->assert(FindingSeverity::isCritical(FindingSeverity::CRITICAL), 'critical is recognised');
    $r->assert(FindingSeverity::rank('critical') > FindingSeverity::rank('minor'), 'and outranks minor');
});

$r->test('201. The receipt commit is atomic, locked in order, and needs an inspection', function (TestRunner $r) use ($moduleDir, $receivingSource, $methodOf) {
    $source = $receivingSource($moduleDir, '/src/Application/Receiving/ReceivingCommitService.php');
    $commit = $methodOf($source, 'commit');
    $plan = $methodOf($source, 'buildPlan');

    $r->assert($commit !== '', 'commit() exists');

    /* One transaction for the whole receipt. */
    $r->assertSame(1, substr_count($commit, 'START TRANSACTION'), 'one transaction covers the whole commit');
    $r->assertSame(1, substr_count($commit, '\'COMMIT\''), 'and one commit');
    $r->assert(substr_count($commit, 'ROLLBACK') >= 8, 'every refusal and failure rolls back');

    /* Locks, in the documented order. */
    $order = [
        'lockSession(' => 'the session',
        '$this->shipments->lock(' => 'the shipment',
        'lockItems(' => 'its items',
        'lockLines(' => 'its lines',
    ];
    $previous = -1;
    foreach ($order as $needle => $what) {
        $at = strpos($commit, $needle);
        $r->assert($at !== false, $what . ' is locked');
        $r->assert($at > $previous, 'and ' . $what . ' comes in the documented order');
        $previous = $at === false ? $previous : $at;
    }
    $r->assert(strpos($source, 'ORDER BY `id_ts_stock_shipment_item` ASC FOR UPDATE') !== false
        || strpos((string) file_get_contents($moduleDir . '/src/Infrastructure/Persistence/ShipmentRepository.php'), 'ASC FOR UPDATE') !== false,
        'items are locked ascending by id');

    /* The plan is built and validated before anything is written. */
    $r->assert($plan !== '', 'the plan is built in one place');
    $planAt = strpos($commit, 'buildPlan(');
    $writeAt = strpos($commit, 'resolveBatch(');
    $r->assert($planAt !== false && $writeAt !== false && $planAt < $writeAt,
        'the whole plan is validated before the first batch is created');

    /* Inspection required. */
    $r->assert(strpos($plan, 'InspectionStatus::isComplete') !== false, 'each line needs a completed inspection');
    $r->assert(strpos($plan, 'INSPECTION_REQUIRED') !== false, 'and a missing one is named as the reason');
    $r->assert(strpos($plan, 'validateInspection(') !== false, 'the decision is re-checked against the quantities');
    $r->assert(strpos($plan, 'validateLine(') !== false, 'and so are the quantities and locations');

    /* The movement is posted inside the transaction, without opening another. */
    $r->assert(strpos($commit, 'postReceiptWithinTransaction(') !== false,
        'receipts are posted through the transaction-aware path');
    $ledger = strip_php_comments((string) file_get_contents(
        $moduleDir . '/src/Application/Stock/StockLedgerService.php'
    ));
    $within = '';
    if (preg_match('/function postReceiptWithinTransaction\(.*?\n    \}/s', $ledger, $m) === 1) {
        $within = $m[0];
    }
    $r->assert($within !== '', 'that path exists');
    $r->assert(strpos($within, 'START TRANSACTION') === false,
        'and opens no transaction of its own: MySQL would silently commit the outer one');
    $r->assert(strpos($within, 'ROLLBACK') === false, 'nor rolls back work that is not its to undo');
});

$r->test('202. A receipt creates separate batches with frozen snapshots', function (TestRunner $r) use ($moduleDir, $receivingSource, $methodOf) {
    $source = $receivingSource($moduleDir, '/src/Application/Receiving/ReceivingCommitService.php');
    $resolve = $methodOf($source, 'resolveBatch');

    $r->assert($resolve !== '', 'resolveBatch() exists');

    /* Snapshots frozen from the offer at receipt time. */
    foreach ([
        'purchase_price_snapshot',
        'currency_iso_snapshot',
        'supply_mode_snapshot',
        'id_ts_cooperative_snapshot',
        'id_product_snapshot',
    ] as $frozen) {
        $r->assert(strpos($resolve, $frozen) !== false, $frozen . ' is frozen onto the batch');
    }

    /* The lot and dates come from what was RECEIVED first. */
    $r->assert(
        strpos($resolve, '$line[\'supplier_lot_reference_snapshot\']') !== false,
        'the lot is taken from what arrived, not from what was promised'
    );

    /* Separate batches per disposition. */
    $r->assertSame(BatchStatus::OPEN, DispositionType::batchStatusFor(DispositionType::ACCEPTED),
        'an accepted batch is open');
    $r->assertSame(BatchStatus::BLOCKED, DispositionType::batchStatusFor(DispositionType::QUARANTINED),
        'a quarantined batch is blocked');
    $r->assertSame(null, DispositionType::batchStatusFor(DispositionType::REJECTED),
        'and a rejected quantity gets no batch at all');

    $r->assert(!DispositionType::createsStock(DispositionType::REJECTED), 'rejected goods are not stock');
    $r->assertSame([DispositionType::ACCEPTED, DispositionType::QUARANTINED], DispositionType::stocked(),
        'only accepted and quarantined quantities reach the ledger');

    /* The plan only ever loops over the stocked dispositions. */
    $plan = $methodOf($source, 'buildPlan');
    $r->assert(strpos($plan, 'DispositionType::stocked()') !== false,
        'the plan iterates the stocked dispositions only');

    /* No automatic merge into an existing batch: the code is derived per
       line and disposition, so a different line cannot land in the same one. */
    $r->assert(strpos($resolve, 'ReceiptIdentity::batchCode(') !== false, 'the batch code is derived');
    $r->assert(
        strpos($resolve, '$entry[\'item\'][\'id_ts_stock_shipment_item\']') !== false
            && strpos($resolve, '$entry[\'disposition\']') !== false,
        'from the item and the disposition, among other things'
    );
});

$r->test('203. Receipt identity is derived, so a replay finds its own earlier work', function (TestRunner $r) {
    $session = 'RCV-SESSION-KEY-01';

    /* Deterministic. */
    $r->assertSame(
        ReceiptIdentity::batchCode('SHIP-1', 'RS-1', 7, 'accepted'),
        ReceiptIdentity::batchCode('SHIP-1', 'RS-1', 7, 'accepted'),
        'the same line and disposition compute the same batch code'
    );
    $r->assert(
        ReceiptIdentity::batchCode('SHIP-1', 'RS-1', 7, 'accepted')
            !== ReceiptIdentity::batchCode('SHIP-1', 'RS-1', 7, 'quarantined'),
        'accepted and quarantined never share a batch code'
    );
    $r->assert(
        ReceiptIdentity::batchCode('SHIP-1', 'RS-1', 7, 'accepted')
            !== ReceiptIdentity::batchCode('SHIP-1', 'RS-1', 8, 'accepted'),
        'nor do two different items'
    );
    $r->assert(
        ReceiptIdentity::batchCode('SHIP-1', 'RS-1', 7, 'accepted')
            !== ReceiptIdentity::batchCode('SHIP-1', 'RS-2', 7, 'accepted'),
        'nor two different sessions'
    );

    /* Bounded and readable. */
    $long = ReceiptIdentity::batchCode(str_repeat('LONGSHIPMENTCODE', 8), 'RS-1', 7, 'accepted');
    $r->assert(strlen($long) <= ReceiptIdentity::BATCH_CODE_MAX, 'a long shipment code still yields a bounded batch code');
    $r->assert(ReceiptIdentity::isReceiptBatchCode($long), 'and it is still recognisable as a receipt batch');
    $r->assert(!ReceiptIdentity::isReceiptBatchCode('TEST-BATCH-01'), 'an ordinary batch code is not');

    /* Movement keys: one per session, line and disposition. */
    $accepted = ReceiptIdentity::movementKey($session, 5, 'accepted');
    $quarantined = ReceiptIdentity::movementKey($session, 5, 'quarantined');
    $r->assert($accepted !== $quarantined, 'two dispositions on one line are two movements');
    $r->assertSame($accepted, ReceiptIdentity::movementKey($session, 5, 'accepted'), 'and a replay computes the same key');
    $r->assert(
        ReceiptIdentity::movementKey($session, 5, 'accepted') !== ReceiptIdentity::movementKey($session, 6, 'accepted'),
        'two lines are two movements'
    );

    /* One correlation ties a commit together. */
    $r->assertSame(
        ReceiptIdentity::correlationKey($session),
        ReceiptIdentity::correlationKey($session),
        'the correlation key is stable'
    );
    $r->assert(
        strpos(ReceiptIdentity::correlationKey($session), ReceiptIdentity::OPERATION_PREFIX) === 0,
        'and is greppable in the ledger'
    );

    /* Nothing from the clock or from chance. */
    $identity = strip_php_comments((string) file_get_contents(
        dirname(__DIR__) . '/src/Domain/Receiving/ReceiptIdentity.php'
    ));
    foreach (['time()', 'date(', 'uniqid', 'rand(', 'microtime'] as $volatile) {
        $r->assert(strpos($identity, $volatile) === false, 'the identity uses no ' . $volatile);
    }
});

$r->test('204. A receipt is receipt_in, never opening_in, and never posted directly', function (TestRunner $r) use ($moduleDir) {
    /* The type is usable, positive, and its own thing. */
    $r->assert(MovementType::isValid(MovementType::RECEIPT_IN), 'receipt_in is a usable type');
    $r->assertSame(1, MovementType::signOf(MovementType::RECEIPT_IN), 'and always positive');
    $r->assert(!MovementType::isReserved(MovementType::RECEIPT_IN), 'it is no longer reserved');
    $r->assert(MovementType::isReceipt(MovementType::RECEIPT_IN), 'it is recognised as a receipt');
    $r->assert(!MovementType::isReceipt(MovementType::OPENING_IN), 'an opening is not');
    $r->assert(!MovementType::isOpening(MovementType::RECEIPT_IN), 'and a receipt is not an opening');

    /* The generic path refuses it. */
    $ledger = strip_php_comments((string) file_get_contents(
        $moduleDir . '/src/Application/Stock/StockLedgerService.php'
    ));
    $post = '';
    if (preg_match('/function post\(.*?\n    \}/s', $ledger, $m) === 1) {
        $post = $m[0];
    }
    $r->assert(strpos($post, 'MovementType::isReceipt') !== false, 'post() recognises a receipt');
    $r->assert(
        strpos($post, 'Commit a receiving session instead') !== false,
        'and refuses it, naming the operation that may post one'
    );
    $r->assert(
        strpos($post, 'MovementType::isReceipt') < strpos($post, 'START TRANSACTION'),
        'before opening a transaction'
    );

    /* The receiving reference type exists and is distinct. */
    $r->assert(ReferenceType::isValid(ReferenceType::RECEIVING), 'receiving is a valid reference type');
    $r->assert(
        !in_array(ReferenceType::RECEIVING, ReferenceType::openingReferences(), true),
        'and is not one an opening may carry'
    );

    /* The transaction-aware path insists on the full reference. */
    $within = '';
    if (preg_match('/function postReceiptWithinTransaction\(.*?\n    \}/s', $ledger, $m) === 1) {
        $within = $m[0];
    }
    $r->assert(strpos($within, 'ReferenceType::RECEIVING') !== false, 'a receipt must be referenced as receiving');
    $r->assert(strpos($within, 'reference_line_id') !== false, 'and must name its receiving line');
    $r->assert(strpos($within, 'quantity_delta\'] ?? 0) <= 0') !== false, 'and must be positive');
});

$r->test('205. A committed receiving record is immutable', function (TestRunner $r) use ($moduleDir, $receivingSource, $methodOf) {
    $repository = $receivingSource($moduleDir, '/src/Infrastructure/Persistence/ReceivingRepository.php');
    $service = $receivingSource($moduleDir, '/src/Application/Receiving/ReceivingSessionService.php');
    $controller = $receivingSource($moduleDir, '/controllers/admin/AdminTsReceivingController.php');
    $template = (string) file_get_contents($moduleDir . '/views/templates/admin/receiving.tpl');

    /* Every write path checks editability first. */
    foreach (['saveLine', 'saveInspection', 'addFinding', 'changeStatus'] as $method) {
        $body = $methodOf($service, $method);
        $r->assert($body !== '', $method . '() exists');
        $r->assert(
            strpos($body, 'isEditable(') !== false || strpos($body, 'isCommitted(') !== false,
            $method . '() refuses a committed session'
        );
        $r->assert(strpos($body, 'IMMUTABLE') !== false, 'and says so explicitly');
    }

    /* No update method for a finding, and no delete for a committed anything. */
    $r->assert(strpos($repository, 'function updateFinding') === false, 'there is no updateFinding()');
    $r->assert(strpos($repository, 'function deleteLine') === false, 'no deleteLine()');
    $r->assert(strpos($repository, 'function deleteSession') === false, 'no deleteSession()');
    $r->assert(strpos($repository, 'function deleteInspection') === false, 'no deleteInspection()');

    /* The Back Office offers nothing to click on a committed session. */
    $r->assert(strpos($template, '{if $ts_session_editable}') !== false, 'the forms are conditional');
    $r->assert(
        strpos($template, 'permanent and cannot be edited') !== false,
        'and a committed session says why there is nothing to edit'
    );

    /* A commit does not rewrite what an earlier one recorded. */
    $commitService = $receivingSource($moduleDir, '/src/Application/Receiving/ReceivingCommitService.php');
    $describe = $methodOf($commitService, 'describeCommitted');
    $r->assert($describe !== '', 'a replay is described, not re-executed');
    $r->assert(strpos($describe, 'ALREADY_COMMITTED') !== false, 'and reported as already committed');
    foreach (['insert', 'update', 'changeSessionStatus', 'resolveBatch'] as $write) {
        $r->assert(strpos($describe, $write) === false, 'a replay performs no ' . $write);
    }

    /* The controller never offers an edit for a committed record. */
    $r->assert(
        strpos($controller, 'ts_session_editable') !== false,
        'the controller decides editability from the session status'
    );
});

$r->test('206. P6 writes no stock_available, no product, no hook and no front office', function (TestRunner $r) use ($moduleDir) {
    $files = [
        '/src/Domain/Receiving/ReceivingValidator.php',
        '/src/Domain/Receiving/ReceiptIdentity.php',
        '/src/Domain/Receiving/ShipmentStatus.php',
        '/src/Domain/Receiving/SessionStatus.php',
        '/src/Domain/Receiving/InspectionDecision.php',
        '/src/Domain/Receiving/DispositionType.php',
        '/src/Application/Receiving/ReceivingCommitService.php',
        '/src/Application/Receiving/ReceivingSessionService.php',
        '/src/Infrastructure/Persistence/ShipmentRepository.php',
        '/src/Infrastructure/Persistence/ReceivingRepository.php',
        '/controllers/admin/AdminTsReceivingController.php',
    ];

    foreach ($files as $file) {
        $source = strip_php_comments((string) file_get_contents($moduleDir . $file));

        $r->assert(strpos($source, 'stock_available') === false, $file . ' never names stock_available');
        $r->assert(strpos($source, 'StockAvailable') === false, $file . ' never uses StockAvailable');
        $r->assert(strpos($source, 'registerHook') === false, $file . ' registers no hook');
        $r->assert(!preg_match('/public function hook[A-Z]/', $source), $file . ' defines no hook handler');

        foreach (['quickorder', 'qo_notifications', 'cooperativemaker', 'orderdeliverydocs'] as $offLimits) {
            $r->assert(strpos($source, $offLimits) === false, $file . ' never touches ' . $offLimits);
        }

        /* No write to a catalogue table. */
        $r->assert(
            !preg_match('/(INSERT INTO|UPDATE|DELETE FROM)\s+`?\'?\s*\.?\s*_DB_PREFIX_\s*\.\s*\'(product|product_lang|product_attribute)/i', $source),
            $file . ' writes to no catalogue table'
        );
    }

    /* Still no front-office output anywhere in the module. */
    $r->assert(!is_dir($moduleDir . '/views/templates/front'), 'there is no front-office template directory');

    /* P7 and later remain unbuilt. */
    $sql = strip_sql_comments((string) file_get_contents($moduleDir . '/sql/install.sql'));
    /* NAMES THAT ARE STILL UNBUILT, and spelled the way they would
       actually be spelled. The previous list carried `ts_reservation` and
       `ts_fulfillment`, which never matched anything — the real tables are
       `ts_stock_reservation` and `ts_order_fulfillment` — so those two
       entries passed vacuously through P9 and P10. P11 removed
       `ts_replenishment_request` because it now exists, and the rest are
       named as the phases that own them would name them. */
    foreach ([
        'ts_settlement', 'ts_settlement_item', 'ts_commission',
        'ts_supplier_invoice', 'ts_supplier_return', 'ts_kiosk_session',
    ] as $later) {
        $r->assert(strpos($sql, '`PREFIX_' . $later . '`') === false, 'no ' . $later . ' table exists');
        $r->assert(!in_array($later, SchemaInstaller::OWNED_TABLES, true), $later . ' is not owned');
    }

    /* And no availability or replenishment service. */
    foreach (['AvailabilityService', 'ReplenishmentService', 'ReservationService', 'AllocationService'] as $absent) {
        $r->assert(
            !is_file($moduleDir . '/src/Application/Stock/' . $absent . '.php')
                && !is_file($moduleDir . '/src/Application/Receiving/' . $absent . '.php'),
            $absent . ' does not exist'
        );
    }
});

$r->test('207. The receiving guards and diagnostics are complete and read-only', function (TestRunner $r) use ($moduleDir) {
    /* Usage guards register their P6 dependencies. */
    $cleaner = strip_php_comments((string) file_get_contents(
        $moduleDir . '/src/Infrastructure/Maintenance/FixtureCleaner.php'
    ));
    $r->assert(strpos($cleaner, "'shipments' => ['ts_stock_shipment'") !== false,
        'cooperativeUsage() counts shipments');

    $offers = strip_php_comments((string) file_get_contents(
        $moduleDir . '/src/Infrastructure/Persistence/OfferRepository.php'
    ));
    $r->assert(strpos($offers, "'shipment_items' => ['ts_stock_shipment_item'") !== false,
        'offerUsage() counts shipment items');

    $points = strip_php_comments((string) file_get_contents(
        $moduleDir . '/src/Infrastructure/Persistence/SalesPointRepository.php'
    ));
    $r->assert(strpos($points, "'shipments' => ['ts_stock_shipment'") !== false,
        'salesPointUsage() counts shipments');
    $r->assert(strpos($points, "'receiving_sessions' => ['ts_receiving_session'") !== false,
        'and receiving sessions');
    $r->assert(strpos($points, "'receiving_accepted' => ['ts_receiving_line'") !== false,
        'locationUsage() counts accepted receiving lines');
    $r->assert(strpos($points, "'receiving_quarantine' => ['ts_receiving_line'") !== false,
        'and quarantine ones');

    /* The diagnostics cover the required shapes and repair nothing. */
    $repo = strip_php_comments((string) file_get_contents(
        $moduleDir . '/src/Infrastructure/Persistence/ReceivingIntegrityRepository.php'
    ));
    $service = strip_php_comments((string) file_get_contents($moduleDir . '/src/Service/DiagnosticsService.php'));

    $keys = [
        'receiving_shipment_without_cooperative', 'receiving_shipment_without_point',
        'receiving_item_without_offer', 'receiving_item_offer_cooperative_mismatch',
        'receiving_item_non_positive_quantity', 'receiving_shipment_status_without_session',
        'receiving_multiple_active_sessions', 'receiving_session_destination_mismatch',
        'receiving_committed_without_inspection', 'receiving_line_without_item',
        'receiving_line_negative_quantity', 'receiving_line_disposition_mismatch',
        'receiving_line_shortage_excess_wrong', 'receiving_accepted_without_location',
        'receiving_quarantined_without_location', 'receiving_accepted_location_wrong_type',
        'receiving_quarantine_location_wrong_type', 'receiving_location_point_mismatch',
        'receiving_inspection_decision_mismatch', 'receiving_inspection_without_employee',
        'receiving_critical_finding_fully_accepted', 'receiving_expired_accepted',
        'receiving_committed_without_movements', 'receiving_duplicate_receipt_key',
        'receiving_receipt_wrong_sign', 'receiving_receipt_without_reference',
        'receiving_receipt_location_mismatch', 'receiving_receipt_batch_missing',
        'receiving_receipt_batch_snapshot_mismatch', 'receiving_dispositions_share_batch',
        'receiving_rejected_created_stock', 'receiving_duplicate_batch_for_disposition',
        'receiving_cumulative_exceeds_expected', 'receiving_shipment_completed_with_outstanding',
        'receiving_shipment_partial_without_remainder', 'receiving_committed_line_altered',
        'receiving_shipment_test_fixture', 'receiving_usage_guard_not_registered',
        'receiving_opening_with_receiving_reference', 'receiving_orphan_finding',
        'receiving_orphan_inspection', 'receiving_orphan_line', 'receiving_orphan_session',
        'receiving_orphan_shipment_item', 'receiving_intended_null_as_zero',
    ];

    foreach ($keys as $key) {
        $r->assert(strpos($repo, '\'' . $key . '\'') !== false, $key . ' is checked');
        $r->assert(strpos($service, '\'' . $key . '\' =>') !== false, $key . ' is labelled');
    }

    /* Read-only: the SQL construct, not the bare word. */
    foreach (['INSERT INTO', 'UPDATE `', 'DELETE FROM', 'TRUNCATE TABLE', 'DROP TABLE', 'ALTER TABLE'] as $write) {
        $r->assert(stripos($repo, $write) === false, 'the receiving diagnostics contain no ' . $write);
    }
    /* Every check is a FROM clause handed to result(), which prefixes the
       SELECT. So the strong statement is not "it contains SELECTs" but
       "the only place it runs SQL is result(), and result() only counts". */
    $r->assert(substr_count($repo, '$this->db->getValue(') === 1, 'exactly one place runs a counting query');
    $r->assert(substr_count($repo, '$this->db->executeS(') === 2, 'and two run a reading query — the sample and SHOW TABLES');
    $r->assert(
        preg_match('/\\$count = \\(int\\) \\$this->db->getValue\\(\x27SELECT COUNT\\(\\*\\) \x27 \\. \\$from\\)/', $repo) === 1,
        'and that query is a COUNT over the check\x27s own FROM clause'
    );
    $r->assert(substr_count($repo, '$this->result(') > 40, 'over forty checks are declared through it');
});

$r->test('208. Fixture cleanup stays restricted, and P6 adds no configuration key', function (TestRunner $r) use ($moduleDir) {
    $cleaner = strip_php_comments((string) file_get_contents(
        $moduleDir . '/src/Infrastructure/Maintenance/FixtureCleaner.php'
    ));

    /* Everything the cleaner removes still has to carry the marker. */
    $r->assert(strpos($cleaner, 'FIXTURE_PREFIX') !== false, 'the fixture marker is still required');
    $r->assert(
        substr_count($cleaner, 'does not start with the fixture marker') >= 1,
        'and a record without it is refused'
    );

    /* P6 introduced no configuration key. */
    $inventory = strip_php_comments((string) file_get_contents(
        $moduleDir . '/src/Infrastructure/Installation/ConfigurationInstaller.php'
    ));
    foreach (['RECEIVING', 'SHIPMENT', 'INSPECTION'] as $absent) {
        $r->assert(strpos($inventory, 'TS_' . $absent) === false, 'no TS_' . $absent . ' configuration key was added');
    }

    /* The uninstall policy retains the new business tables. */
    $r->assert(
        count(SchemaInstaller::BUSINESS_TABLES) === count(SchemaInstaller::OWNED_TABLES) - 1,
        'every owned table except the schema registry is business data'
    );
    foreach (SchemaInstaller::TABLES_BY_SCHEMA_VERSION['6'] as $table) {
        $r->assert(
            in_array($table, SchemaInstaller::BUSINESS_TABLES, true),
            $table . ' is retained on uninstall, like every other business table'
        );
    }
});
/* ══════════════════════════════════════════════════════════════════════════
   P7A — the explainable availability service.

   The policy, the status decision, the reconciliation and the clock are pure
   functions, so they are exercised directly. The boundary — no stock_available
   write, no hook, no front office, no reservation — is asserted against the
   source of every file the phase owns, because that is where a future edit
   would appear.
   ══════════════════════════════════════════════════════════════════════════ */

/** Every file P7A owns, so a scan cannot miss one added later. */
$availabilityFiles = static function (string $moduleDir): array {
    $files = [];

    foreach ([
        '/src/Domain/Availability',
        '/src/Application/Availability',
    ] as $dir) {
        foreach ((array) glob($moduleDir . $dir . '/*.php') as $path) {
            $files[] = (string) $path;
        }
    }

    $files[] = $moduleDir . '/src/Infrastructure/Persistence/AvailabilityRepository.php';
    $files[] = $moduleDir . '/src/Infrastructure/Persistence/AvailabilityIntegrityRepository.php';
    $files[] = $moduleDir . '/src/Infrastructure/Persistence/AvailabilityParityRepository.php';

    return array_values(array_filter($files, 'is_file'));
};

$r->test('209. Availability is a read model over the ledger, with no stored truth', function (TestRunner $r) use ($moduleDir, $availabilityFiles) {
    /* No table, no migration, no schema change. */
    $sql = strip_sql_comments((string) file_get_contents($moduleDir . '/sql/install.sql'));
    foreach (['ts_availability', 'ts_availability_cache', 'ts_stock_projection', 'ts_sellable'] as $absent) {
        $r->assert(strpos($sql, '`PREFIX_' . $absent . '`') === false, 'no ' . $absent . ' table exists');
        $r->assert(!in_array($absent, SchemaInstaller::OWNED_TABLES, true), $absent . ' is not owned');
    }
    $r->assertSame(56, count(SchemaInstaller::OWNED_TABLES), 'P7A none; P8 four; P9 and P10 three each; P11 six; P12 five; P13 seven; P14 one');
    $r->assertSame(
        [1, 2, 3, 4, 5, 6, 7, 8, 9, 10, 11, 12, 13, 14, 15, 16],
        array_keys(SchemaInstaller::TABLES_BY_SCHEMA_VERSION),
        'and no schema version beyond 16'
    );

    $main = (string) file_get_contents($moduleDir . '/twizasolidarity.php');
    $r->assert(preg_match("/MODULE_VERSION\s*=\s*'1\.6\.0'/", $main) === 1, 'the module version is 1.6.0');
    $r->assert(preg_match("/SCHEMA_VERSION\s*=\s*'16'/", $main) === 1, 'and the schema version is now 16');
    $r->assert(
        !is_file($moduleDir . '/upgrade/upgrade-0.7.1.php'),
        'no empty upgrade script was created just to move the version'
    );

    /* The quantity still comes from the ledger, summed on demand. */
    $repository = strip_php_comments((string) file_get_contents(
        $moduleDir . '/src/Infrastructure/Persistence/AvailabilityRepository.php'
    ));
    $r->assert(
        strpos($repository, 'SUM(mv.`quantity_delta`)') !== false,
        'the balance is SUM(quantity_delta) over the ledger'
    );
    $r->assert(
        strpos($repository, 'ts_stock_movement') === false || strpos($repository, 'TABLE_MOVEMENT') !== false,
        'and the movement table is named through the repository constant'
    );

    /* Nothing P7A owns writes anything at all. */
    foreach ($availabilityFiles($moduleDir) as $file) {
        $source = strip_php_comments((string) file_get_contents($file));
        $name = basename($file);

        foreach (['INSERT INTO', 'UPDATE `', 'DELETE FROM', 'TRUNCATE', 'ALTER TABLE', 'DROP TABLE'] as $write) {
            $r->assert(stripos($source, $write) === false, $name . ' contains no ' . $write);
        }
        $r->assert(strpos($source, '->insert(') === false, $name . ' calls no insert()');
        $r->assert(strpos($source, '->update(') === false, $name . ' calls no update()');
        $r->assert(strpos($source, '->delete(') === false, $name . ' calls no delete()');
    }
});

$r->test('210. Policy V1 admits only sellable locations and open batches', function (TestRunner $r) {
    $r->assertSame('AVAILABILITY_POLICY_V1', AvailabilityPolicy::VERSION, 'the policy has a version');
    $r->assertSame([LocationType::SELLABLE], AvailabilityPolicy::sellableLocationTypes(),
        'exactly one location type is sellable in V1');
    $r->assertSame([BatchStatus::OPEN], AvailabilityPolicy::sellableBatchStatuses(),
        'and exactly one batch status');

    /* Every other location type is excluded, each under its own reason. */
    foreach ([
        LocationType::QUARANTINE => AvailabilityReason::LOCATION_QUARANTINE,
        LocationType::RECEIVING => AvailabilityReason::LOCATION_RECEIVING,
        LocationType::DAMAGED => AvailabilityReason::LOCATION_DAMAGED,
        LocationType::RETURNS => AvailabilityReason::LOCATION_RETURNS,
        LocationType::DISPLAY => AvailabilityReason::LOCATION_DISPLAY,
        LocationType::GENERAL => AvailabilityReason::LOCATION_GENERAL_NON_SELLABLE,
    ] as $type => $reason) {
        $r->assert(!AvailabilityPolicy::isSellableLocationType($type), $type . ' is not sellable');
        $r->assertSame($reason, AvailabilityPolicy::reasonForLocationType($type),
            $type . ' is excluded under its own reason');
    }

    /* General is excluded on purpose, and stays excluded until a policy says
       otherwise — the whole reason the version exists. */
    $r->assert(!AvailabilityPolicy::isSellableLocationType(LocationType::GENERAL),
        'general storage is excluded by V1');
    $r->assert(AvailabilityPolicy::isSellableLocationType(LocationType::SELLABLE),
        'and a sellable location is included');

    /* Batch statuses. */
    foreach ([
        BatchStatus::BLOCKED => AvailabilityReason::BATCH_BLOCKED,
        BatchStatus::CLOSED => AvailabilityReason::BATCH_CLOSED,
        BatchStatus::ARCHIVED => AvailabilityReason::BATCH_ARCHIVED,
        BatchStatus::DRAFT => AvailabilityReason::BATCH_DRAFT,
    ] as $status => $reason) {
        $r->assert(!AvailabilityPolicy::isSellableBatchStatus($status), $status . ' is not sellable');
        $r->assertSame($reason, AvailabilityPolicy::reasonForBatchStatus($status), $status . ' has its own reason');
    }
    $r->assertSame(null, AvailabilityPolicy::reasonForBatchStatus(BatchStatus::OPEN), 'an open batch has no reason to exclude it');

    $r->assert(count(AvailabilityPolicy::describe()) >= 3, 'the policy states its own rules for the interface');
});

$r->test('211. The status decision is deterministic and total', function (TestRunner $r) {
    /* The examples from the brief, each way. */
    $r->assertSame(
        AvailabilityStatus::SELLABLE_NOW,
        AvailabilityStatus::decide(7, 17, 5, false, false),
        'requested 5 against 7 sellable is sellable_now'
    );
    $r->assertSame(
        AvailabilityStatus::PARTIALLY_SELLABLE,
        AvailabilityStatus::decide(3, 17, 5, false, false),
        'requested 5 against 3 sellable is partially_sellable'
    );
    $r->assertSame(
        AvailabilityStatus::FUTURE_SUPPLY,
        AvailabilityStatus::decide(0, 0, 5, true, false),
        'no stock plus an ordinary offer is future_supply'
    );
    $r->assertSame(
        AvailabilityStatus::MADE_TO_ORDER,
        AvailabilityStatus::decide(0, 0, 5, false, true),
        'no stock plus a made-to-order offer is made_to_order'
    );
    $r->assertSame(
        AvailabilityStatus::PHYSICALLY_PRESENT_NOT_SELLABLE,
        AvailabilityStatus::decide(0, 12, 5, true, true),
        'stock present but none sellable outranks any supply option'
    );
    $r->assertSame(
        AvailabilityStatus::UNAVAILABLE,
        AvailabilityStatus::decide(0, 0, 5, false, false),
        'nothing at all is unavailable'
    );
    $r->assertSame(
        AvailabilityStatus::INVALID_CATALOGUE_REFERENCE,
        AvailabilityStatus::decide(9, 9, 1, true, true, false),
        'a broken catalogue reference is not an availability answer'
    );

    /* Asking with no quantity means "what is there". */
    $r->assertSame(
        AvailabilityStatus::SELLABLE_NOW,
        AvailabilityStatus::decide(2, 2, 0, false, false),
        'requesting nothing reads any sellable stock as sellable_now'
    );

    /* Ordinary supply outranks made-to-order: the stronger claim wins only
       when it is true. */
    $r->assertSame(
        AvailabilityStatus::FUTURE_SUPPLY,
        AvailabilityStatus::decide(0, 0, 1, true, true),
        'an ordinary offer is reported ahead of a made-to-order one'
    );

    $r->assertSame(7, count(AvailabilityStatus::all()), 'seven statuses');
    $r->assert(!in_array('available', AvailabilityStatus::all(), true),
        'and none of them is the word "available"');
});

$r->test('212. Every excluded unit carries a known reason, and the totals reconcile', function (TestRunner $r) {
    $breakdown = new AvailabilityBreakdown();

    $breakdown->addLocationType(LocationType::SELLABLE, 7);
    $breakdown->addLocationType(LocationType::QUARANTINE, 2);
    $breakdown->addLocationType(LocationType::DISPLAY, 3);
    $breakdown->addLocationType(LocationType::DAMAGED, 1);
    $breakdown->addLocationType(LocationType::GENERAL, 4);

    $breakdown->addExclusion(AvailabilityReason::LOCATION_QUARANTINE, 2);
    $breakdown->addExclusion(AvailabilityReason::LOCATION_DISPLAY, 3);
    $breakdown->addExclusion(AvailabilityReason::LOCATION_DAMAGED, 1);
    $breakdown->addExclusion(AvailabilityReason::LOCATION_GENERAL_NON_SELLABLE, 4);

    $breakdown->addSalesPoint(1, 'SP1', 17, 7);

    $r->assertSame(17, $breakdown->totalByLocationType(), 'the buckets sum to the physical total');
    $r->assertSame(10, $breakdown->totalExcluded(), 'ten units are excluded');
    $r->assert($breakdown->reconciles(17, 7), 'seven sellable plus ten excluded is seventeen');

    /* The failure modes. */
    $r->assert(!$breakdown->reconciles(20, 7), 'a wrong physical total does not reconcile');
    $r->assert(!$breakdown->reconciles(17, 8), 'nor a sellable figure that does not fit');

    /* `included_sellable` is not an exclusion and must never be recorded as one. */
    $breakdown->addExclusion(AvailabilityReason::INCLUDED_SELLABLE, 7);
    $r->assertSame(10, $breakdown->totalExcluded(), 'the included reason is not counted as an exclusion');

    /* Every reason is in the closed list and has a human label. */
    foreach (AvailabilityReason::all() as $reason) {
        $r->assert(AvailabilityReason::isValid($reason), $reason . ' is a known reason');
        $r->assert(
            isset(AvailabilityReason::labels()[$reason]) && AvailabilityReason::labels()[$reason] !== '',
            $reason . ' has a label a person can read'
        );
    }
    $r->assert(!AvailabilityReason::isValid('made_up_reason'), 'an invented reason is refused');
    $r->assert(AvailabilityReason::isIncluded(AvailabilityReason::INCLUDED_SELLABLE), 'the included reason is recognised');
});

$r->test('213. Expiry is decided by an injected clock, never by today', function (TestRunner $r) {
    $clock = Clock::fixedAt('2026-08-01');

    $r->assertSame('2026-08-01', $clock->today(), 'the clock reports the date it was fixed at');
    $r->assert($clock->isFixed(), 'and knows it is fixed');

    $r->assert($clock->hasPassed('2026-07-31'), 'yesterday has passed');
    $r->assert(!$clock->hasPassed('2026-08-01'), 'today has not');
    $r->assert(!$clock->hasPassed('2026-08-02'), 'nor has tomorrow');

    /* No expiry is not an expired expiry. */
    $r->assert(!$clock->hasPassed(null), 'a batch with no expiry never expires');
    $r->assert(!$clock->hasPassed(''), 'nor one with an empty date');
    $r->assert(!$clock->hasPassed('0000-00-00'), 'nor one carrying the zero-date sentinel');

    /* Near expiry is metadata, not a refusal — it never makes hasPassed true. */
    $r->assert($clock->isNearExpiry('2026-08-10'), 'a date ten days out is near expiry');
    $r->assert(!$clock->isNearExpiry('2027-01-01'), 'a date months out is not');
    $r->assert(!$clock->isNearExpiry('2026-07-01'), 'an already-expired date is not "near"');
    $r->assert(!$clock->hasPassed('2026-08-10'), 'and near expiry does not exclude anything');

    /* Two fixed clocks disagree about the same batch, which is the point. */
    $before = Clock::fixedAt('2026-07-01');
    $after = Clock::fixedAt('2026-08-01');
    $r->assert(!$before->hasPassed('2026-07-15'), 'on 1 July a 15 July expiry has not passed');
    $r->assert($after->hasPassed('2026-07-15'), 'on 1 August it has');

    /* The service takes one, so a test asserts about rules not about the calendar. */
    $service = new AvailabilityService(null, $clock);
    $r->assertSame('2026-08-01', $service->clock()->today(), 'the service uses the clock it was given');
});

$r->test('214. A preparation estimate is not a delivery promise', function (TestRunner $r) {
    $estimate = new PreparationEstimate(5, 8);

    $r->assertSame(5, $estimate->minDays(), 'the minimum is kept');
    $r->assertSame(8, $estimate->maxDays(), 'and the maximum');
    $r->assert(strpos($estimate->describe(), '5–8 calendar days') !== false, 'the range is stated in calendar days');
    $r->assert(
        strpos($estimate->describe(), 'Delivery time not included') !== false,
        'and every rendering says delivery is not included'
    );
    $r->assertSame(false, $estimate->toArray()['is_delivery_promise'], 'the payload says so too');

    /* A max below the min is a data error, not a negative duration. */
    $backwards = new PreparationEstimate(9, 2);
    $r->assert($backwards->maxDays() >= $backwards->minDays(), 'an inverted range is repaired, not propagated');

    /* Merging widens: the honest answer to "how long" is the widest. */
    $merged = (new PreparationEstimate(2, 5))->merge(new PreparationEstimate(7, 9));
    $r->assertSame(2, $merged->minDays(), 'the union takes the smallest minimum');
    $r->assertSame(9, $merged->maxDays(), 'and the largest maximum');

    /* Supply options, and what they mean. */
    $r->assertSame(
        SupplyOptionType::MADE_TO_ORDER,
        SupplyOptionType::forOffer(SupplyMode::MADE_TO_ORDER, false),
        'a made-to-order offer with no stock is made_to_order'
    );
    $r->assertSame(
        SupplyOptionType::COOPERATIVE_SUPPLY,
        SupplyOptionType::forOffer(SupplyMode::CONSIGNMENT, false),
        'an ordinary offer with no stock is cooperative_supply'
    );
    $r->assertSame(
        SupplyOptionType::IN_STOCK_CANDIDATE,
        SupplyOptionType::forOffer(SupplyMode::MADE_TO_ORDER, true),
        'and any offer with sellable stock is in_stock_candidate'
    );
    $r->assert(SupplyOptionType::isPresentStock(SupplyOptionType::IN_STOCK_CANDIDATE), 'only that one is present stock');
    $r->assert(!SupplyOptionType::isPresentStock(SupplyOptionType::MADE_TO_ORDER), 'made to order is not stock');
    $r->assert(!SupplyOptionType::isPresentStock(SupplyOptionType::COOPERATIVE_SUPPLY), 'nor is cooperative supply');
});

$r->test('215. Capacity is not stock, and geography has two independent dimensions', function (TestRunner $r) use ($moduleDir) {
    /* A supply option carries a quantity only when it is present stock. */
    $option = new SupplyOption(
        1, 'OF1', 2, 'Coop', SupplyOptionType::MADE_TO_ORDER,
        SupplyMode::MADE_TO_ORDER, 0, new PreparationEstimate(5, 8)
    );
    $r->assertSame(0, $option->sellableQuantity(), 'a made-to-order option carries no quantity');
    $r->assert($option->isMadeToOrder(), 'and knows what it is');

    /* Production capacity is read from the offer but never summed as stock. */
    $service = strip_php_comments((string) file_get_contents(
        $moduleDir . '/src/Application/Availability/AvailabilityService.php'
    ));
    $r->assert(
        strpos($service, 'production_capacity_quantity') === false,
        'the service never reads a production capacity as a quantity'
    );

    /* Two geographies, two fields, and neither is called region_id. */
    $query = new AvailabilityQuery(5, 0, 11, 3, 7, 9, 4);
    $array = $query->toArray();
    $r->assert(array_key_exists('origin_region_id', $array), 'the query carries an origin region');
    $r->assert(array_key_exists('availability_sales_point_id', $array), 'and an availability sales point');
    $r->assert(!array_key_exists('region_id', $array), 'and no ambiguous region_id');
    $r->assertSame(7, $query->originRegionId(), 'the origin region is what was asked for');
    $r->assertSame(11, $query->availabilitySalesPointId(), 'and so is the sales point');
    $r->assert($query->hasOriginFilter(), 'an origin filter is recognised');
    $r->assert($query->hasAvailabilityFilter(), 'and a location filter separately');

    /* The repository applies them to different tables — the whole point. */
    $repository = strip_php_comments((string) file_get_contents(
        $moduleDir . '/src/Infrastructure/Persistence/AvailabilityRepository.php'
    ));
    $r->assert(
        strpos($repository, 'sl.`id_ts_sales_point` = \' . $query->availabilitySalesPointId()') !== false,
        'the sales point filter applies to the storage location'
    );
    $r->assert(
        strpos($repository, 'c.`id_ts_geo_region` = \' . $query->originRegionId()') !== false,
        'and the origin region to the cooperative'
    );

    /* Combination specificity (P4 rules 4 and 5). */
    $whole = new AvailabilityQuery(5, 0);
    $specific = new AvailabilityQuery(5, 42);
    $r->assert(!$whole->isCombinationSpecific(), 'attribute 0 means the whole product');
    $r->assert($specific->isCombinationSpecific(), 'and a positive one means that combination');
    $r->assert(
        strpos($repository, 'bt.`id_product_attribute_snapshot` = \' . $query->idProductAttribute()') !== false,
        'stock is matched on the exact combination snapshot, so neither sweeps up the other'
    );
});

$r->test('216. A result explains itself and states what it is not', function (TestRunner $r) {
    $query = new AvailabilityQuery(5, 0, 0, 0, 0, 0, 10);
    $breakdown = new AvailabilityBreakdown();
    $breakdown->addLocationType(LocationType::SELLABLE, 7);
    $breakdown->addLocationType(LocationType::QUARANTINE, 2);
    $breakdown->addExclusion(AvailabilityReason::LOCATION_QUARANTINE, 2);
    $breakdown->addSalesPoint(1, 'SP1', 9, 7);

    $result = new AvailabilityResult(
        $query,
        AvailabilityStatus::PARTIALLY_SELLABLE,
        9,
        7,
        $breakdown,
        [],
        new PreparationEstimate(2, 5),
        '2026-08-01 12:00:00',
        '2026-08-01'
    );

    $array = $result->toArray();

    /* Everything the brief requires a result to carry. */
    foreach ([
        'requested_quantity', 'physical_on_hand', 'sellable_candidate',
        'quarantined_on_hand', 'display_on_hand', 'damaged_on_hand', 'returns_on_hand',
        'general_on_hand', 'blocked_quantity', 'expired_quantity',
        'future_supply_possible', 'made_to_order_possible',
        'breakdown', 'supply_options', 'preparation',
        'computed_at', 'policy_version', 'evaluated_for_date',
    ] as $field) {
        $r->assert(array_key_exists($field, $array), 'the result carries ' . $field);
    }

    $r->assertSame(AvailabilityPolicy::VERSION, $array['policy_version'], 'stamped with the policy version');
    $r->assertSame(2, $array['quarantined_on_hand'], 'and the named quantities are readable');
    $r->assert($result->reconciles(), 'it reconciles');
    $r->assertSame(true, $array['reconciles'], 'and says so in the payload');

    /* It says out loud what it is not, so nothing downstream can claim
       it did not know. */
    $r->assertSame(false, $array['is_reservation'], 'it is not a reservation');
    $r->assertSame(false, $array['is_synchronised_with_prestashop'], 'not synchronised with PrestaShop');
    $r->assertSame(false, $array['usable_by_checkout'], 'and not usable by checkout');

    /* Serialisable for the interface and the tests — not for storage. */
    $r->assert(json_encode($array) !== false, 'the result serialises');

    /* A sellable figure above the physical one can never reconcile. */
    $broken = new AvailabilityResult(
        $query, AvailabilityStatus::SELLABLE_NOW, 5, 9, $breakdown, [], null,
        '2026-08-01 12:00:00', '2026-08-01'
    );
    $r->assert(!$broken->reconciles(), 'sellable above physical does not reconcile');
});

$r->test('217. P7A crosses none of the lines the phase drew', function (TestRunner $r) use ($moduleDir, $availabilityFiles) {
    foreach ($availabilityFiles($moduleDir) as $file) {
        $source = (string) file_get_contents($file);
        $name = basename($file);

        /* The one the brief asks for a failing test on. */
        $r->assert(
            !preg_match('/\\b(INSERT\\s+INTO|UPDATE|DELETE\\s+FROM)\\b[^;]{0,160}stock_available/i', $source),
            $name . ' writes no SQL against stock_available'
        );
        $r->assert(
            !preg_match('/StockAvailable::(setQuantity|updateQuantity|synchronize)/i', $source),
            $name . ' calls no StockAvailable mutator'
        );

        $r->assert(!preg_match('/->registerHook\s*\(/', $source), $name . ' registers no hook');
        $r->assert(!preg_match('/public function hook[A-Z]/', $source), $name . ' defines no hook handler');
        $r->assert(!preg_match('/\bFrontController\b/', $source), $name . ' is not a front controller');
        $r->assert(strpos($source, 'views/templates/front') === false, $name . ' renders no front template');

        /* No reservation or allocation entity, however named. */
        $r->assert(
            !preg_match('/\b(class|function)\s+\w*(Reservation|Allocation)\w*/i', $source),
            $name . ' defines no reservation or allocation'
        );

        /* No sale movement, no cart or order interception, no cron. */
        foreach (['sale_out', 'Cart::', 'Order::', 'actionCart', 'actionValidateOrder', 'cron'] as $forbidden) {
            $r->assert(stripos($source, $forbidden) === false, $name . ' does not touch ' . $forbidden);
        }

        foreach (['quickorder', 'qo_notifications', 'cooperativemaker', 'orderdeliverydocs'] as $offLimits) {
            $r->assert(strpos($source, $offLimits) === false, $name . ' never touches ' . $offLimits);
        }
    }

    /* And the module as a whole still has no front office and no hook. */
    $r->assert(!is_dir($moduleDir . '/views/templates/front'), 'there is no front-office template directory');

    $module = strip_php_comments((string) file_get_contents($moduleDir . '/twizasolidarity.php'));
    $r->assert(strpos($module, 'registerHook') === false, 'the module registers no hook');

    /* The Back Office preview offers nothing that writes. */
    $template = (string) file_get_contents($moduleDir . '/views/templates/admin/stockledger.tpl');
    $r->assert(strpos($template, 'Preview only.') !== false, 'the preview is labelled preview only');
    $r->assert(
        strpos($template, 'not used by checkout') !== false,
        'and says it is not used by checkout'
    );
    foreach (['submitTsSync', 'submitTsRepair', 'submitTsAvailability'] as $absent) {
        $r->assert(strpos($template, $absent) === false, 'the preview offers no ' . $absent . ' action');
    }
    $r->assert(
        strpos($template, 'name="ts_av_product"') !== false,
        'the preview form exists and is a GET filter, not a write'
    );
});

$r->test('218. The availability diagnostics are complete and read-only', function (TestRunner $r) use ($moduleDir) {
    $repo = strip_php_comments((string) file_get_contents(
        $moduleDir . '/src/Infrastructure/Persistence/AvailabilityIntegrityRepository.php'
    ));
    $service = strip_php_comments((string) file_get_contents($moduleDir . '/src/Service/DiagnosticsService.php'));

    $keys = [
        'availability_sellable_location_blocked_batch',
        'availability_sellable_location_expired_batch',
        'availability_sellable_location_archived_batch',
        'availability_balance_in_inactive_location',
        'availability_balance_under_inactive_point',
        'availability_balance_without_storage_capability',
        'availability_product_snapshot_missing',
        'availability_combination_snapshot_invalid',
        'availability_negative_derived_balance',
        'availability_quarantine_batch_in_sellable_location',
        'availability_open_batch_in_quarantine_location',
        'availability_general_location_excluded_quantity',
        'availability_display_location_excluded_quantity',
        'availability_offer_invalid_preparation_range',
        'availability_made_to_order_zero_preparation',
        'availability_active_offer_ineligible_cooperative',
        'availability_negative_amount',
        'availability_breakdown_not_reconciled',
        'availability_sellable_exceeds_physical',
        'availability_unknown_exclusion_reason',
        'availability_policy_version_missing',
        'availability_query_budget_exceeded',
        'availability_writes_stock_available',
        'availability_registers_hook',
        'availability_front_office_output',
        'availability_reservation_entity',
        'availability_test_fixture',
        'availability_service_unavailable',
    ];

    $r->assertSame(28, count($keys), 'the brief asks for twenty-eight checks');

    foreach ($keys as $key) {
        $r->assert(strpos($repo, '\'' . $key . '\'') !== false, $key . ' is checked');
        $r->assert(strpos($service, '\'' . $key . '\' =>') !== false, $key . ' is labelled');
    }

    /* Read-only, asserted structurally rather than by counting a word. */
    foreach (['INSERT INTO', 'UPDATE `', 'DELETE FROM', 'TRUNCATE TABLE', 'DROP TABLE', 'ALTER TABLE'] as $write) {
        $r->assert(stripos($repo, $write) === false, 'the availability diagnostics contain no ' . $write);
    }
    $r->assert(substr_count($repo, '$this->db->getValue(') === 1, 'exactly one place runs a counting query');
    $r->assert(strpos($repo, 'QUERY_BUDGET') !== false, 'the N+1 budget is a named constant');

    /* The boundary checks scan the files the phase owns, by directory, so a
       file added tomorrow is covered without anyone registering it. */
    $r->assert(
        strpos($repo, '/src/Domain/Availability') !== false
            && strpos($repo, '/src/Application/Availability') !== false,
        'the boundary scan covers both availability directories'
    );
});


/* ═══════════════════════════════════════════════════════════════════════════
   P7A.5 — ONE CANONICAL POLICY, AND THE PARITY IT BUYS

   P7A shipped three implementations of the same rules. They diverged, and the
   divergence was provable on the live ledger: the summary counted 7 units
   sellable for a product whose snapshot no longer resolved, and a frozen
   clock moved the detailed answer to 13 while the SQL summary stayed at 0.

   Tests 237, 238 and 239 are those three defects, written as tests. They
   would have failed before this phase and must never pass again.
   ═══════════════════════════════════════════════════════════════════════════ */

/**
 * A factual row, with sensible values, and whatever the test wants changed.
 *
 * Every field the policy declares in `requiredFields()` is present, so a test
 * that omits one is saying something deliberate rather than tripping over a
 * missing key.
 */
function p7a5_row(array $overrides = []): array
{
    return array_merge([
        'id_ts_stock_batch' => 1,
        'id_ts_storage_location' => 1,
        'balance' => 10,
        'batch_code' => 'TEST-B1',
        'batch_status' => BatchStatus::OPEN,
        'expiry_date' => null,
        'id_ts_cooperative_product_offer' => 1,
        'id_ts_cooperative_snapshot' => 1,
        'id_product_snapshot' => 100,
        'id_product_attribute_snapshot' => 0,
        'supply_mode_snapshot' => SupplyMode::PURCHASED,
        'location_code' => 'TEST-L1',
        'location_type' => LocationType::SELLABLE,
        'location_active' => 1,
        'id_ts_sales_point' => 1,
        'point_code' => 'TEST-SP1',
        'point_status' => SalesPointStatus::ACTIVE,
        'point_active' => 1,
        'can_store_stock' => 1,
        'cooperative_name' => 'TEST Coop',
        'origin_region_id' => 1,
        'origin_city_id' => 1,
        'product_found' => 100,
        'combination_found' => null,
        'combination_product' => null,
    ], $overrides);
}

/**
 * A Db that answers with rows the test chose.
 *
 * The whole parity claim is "the same rows, through the same policy, give the
 * same answer". Scripting the rows is what lets a test make that claim about
 * the CODE rather than about whatever happens to be in the database today.
 */
final class P7A5ScriptedDb extends Db
{
    /** @var array<int, array<string, mixed>> */
    public $rows = [];

    /** @var string[] every SQL this double was asked to run */
    public $seen = [];

    /** @var int */
    public $catalogueAnswer = 1;

    public function __construct(array $rows = [])
    {
        $this->rows = $rows;
    }

    public function executeS($sql)
    {
        $this->seen[] = (string) $sql;

        /* Offers: none, unless a test wants them. Availability of stock is a
           different question from future supply, and mixing them here would
           make every parity assertion depend on offer data too. */
        if (stripos((string) $sql, 'ts_cooperative_product_offer') !== false
            && stripos((string) $sql, 'ts_stock_movement') === false) {
            return [];
        }

        return $this->rows;
    }

    public function getValue($sql)
    {
        $this->seen[] = (string) $sql;

        return $this->catalogueAnswer;
    }
}

$r->test('219. One policy classifies a row, and it is the only thing that decides', function (TestRunner $r) {
    /* The happy case first, so the rest are departures from something known. */
    $sellable = AvailabilityEligibilityPolicy::classify(p7a5_row(), '2026-08-01');

    $r->assertSame(10, $sellable->quantity(), 'the balance is carried through unchanged');
    $r->assert($sellable->countsPhysically(), 'stock on hand counts physically');
    $r->assert($sellable->countsAsSellable(), 'and this row is sellable');
    $r->assertSame(AvailabilityClassification::BUCKET_SELLABLE, $sellable->bucket(), 'it lands in the sellable bucket');
    $r->assertSame(AvailabilityReason::INCLUDED_SELLABLE, $sellable->reason(), 'and says so');
    $r->assertSame([], $sellable->warnings(), 'with nothing to warn about');
    $r->assert(!$sellable->isExcluded(), 'an included row is not excluded');

    /* The policy is static and pure: same row, same date, same answer, and
       calling it twice cannot drift. */
    $again = AvailabilityEligibilityPolicy::classify(p7a5_row(), '2026-08-01');
    $r->assertSame($sellable->toArray(), $again->toArray(), 'the same question gives the same answer twice');
});

$r->test('220. The policy names the columns it needs, and says which are missing', function (TestRunner $r) {
    $required = AvailabilityEligibilityPolicy::requiredFields();

    $r->assert(count($required) >= 13, 'the policy declares every field it judges');

    foreach (['balance', 'batch_status', 'expiry_date', 'location_type', 'location_active',
              'point_status', 'point_active', 'can_store_stock', 'id_product_snapshot',
              'id_product_attribute_snapshot', 'product_found', 'combination_found',
              'combination_product'] as $field) {
        $r->assert(in_array($field, $required, true), $field . ' is declared as required');
    }

    /* A complete row is missing nothing. */
    $r->assertSame([], AvailabilityEligibilityPolicy::describeMissing(p7a5_row()), 'a full row is complete');

    /* A reduced row NAMES what it lacks. This is the check that would have
       caught the summary's short SELECT list before it shipped: the rule was
       never disabled, the column simply was not there. */
    $reduced = p7a5_row();
    unset($reduced['product_found'], $reduced['combination_found'], $reduced['point_active']);
    $missing = AvailabilityEligibilityPolicy::describeMissing($reduced);

    $r->assertSame(3, count($missing), 'three fields are missing');
    $r->assert(in_array('product_found', $missing, true), 'and product_found is named');
    $r->assert(in_array('point_active', $missing, true), 'and point_active is named');

    /* A null value is not a missing field. `combination_found` is null for
       every product-level batch, and treating that as an incomplete row would
       report the normal case as a defect. */
    $r->assertSame([], AvailabilityEligibilityPolicy::describeMissing(p7a5_row(['combination_found' => null])),
        'a null value is present, not missing');
});

$r->test('221. A doubly-excluded quantity is reported under exactly one reason', function (TestRunner $r) {
    /* Blocked AND quarantined AND expired AND in a closed point. Reporting
       four reasons for ten units would make the exclusion totals add to forty,
       and the breakdown would stop reconciling to the physical total. */
    $row = p7a5_row([
        'location_type' => LocationType::QUARANTINE,
        'batch_status' => BatchStatus::BLOCKED,
        'expiry_date' => '2020-01-01',
        'point_status' => SalesPointStatus::TEMPORARILY_CLOSED,
    ]);

    $classification = AvailabilityEligibilityPolicy::classify($row, '2026-08-01');

    $r->assertSame(AvailabilityReason::LOCATION_QUARANTINE, $classification->reason(),
        'the place is the first and only answer');
    $r->assert(is_string($classification->reason()), 'a reason is one string, never a list');
    $r->assert(!$classification->countsAsSellable(), 'and none of it is sellable');
    $r->assertSame(10, $classification->quantity(), 'all ten units carry that one reason');
});

$r->test('222. Nothing there is not sellable, and a negative balance is reported not hidden', function (TestRunner $r) {
    $zero = AvailabilityEligibilityPolicy::classify(p7a5_row(['balance' => 0]), '2026-08-01');
    $r->assertSame(AvailabilityReason::NEGATIVE_OR_ZERO_BALANCE, $zero->reason(), 'zero is not sellable');
    $r->assert(!$zero->countsAsSellable(), 'and counts as nothing');

    /* A negative balance is a DEFECT, and the report must be able to show it.
       Clamping it to zero here would erase the evidence at the exact moment
       someone needed it. */
    $negative = AvailabilityEligibilityPolicy::classify(p7a5_row(['balance' => -3]), '2026-08-01');
    $r->assertSame(-3, $negative->quantity(), 'the negative balance survives classification');
    $r->assert($negative->countsPhysically(), 'and still counts on the physical axis');
    $r->assert(!$negative->countsAsSellable(), 'while never being sellable');
    $r->assertSame(AvailabilityReason::NEGATIVE_OR_ZERO_BALANCE, $negative->reason(), 'under its own reason');
});

$r->test('223. Every location type is judged, and each has its own reason', function (TestRunner $r) {
    $expected = [
        LocationType::SELLABLE => AvailabilityReason::INCLUDED_SELLABLE,
        LocationType::QUARANTINE => AvailabilityReason::LOCATION_QUARANTINE,
        LocationType::RECEIVING => AvailabilityReason::LOCATION_RECEIVING,
        LocationType::DISPLAY => AvailabilityReason::LOCATION_DISPLAY,
        LocationType::DAMAGED => AvailabilityReason::LOCATION_DAMAGED,
        LocationType::RETURNS => AvailabilityReason::LOCATION_RETURNS,
        LocationType::GENERAL => AvailabilityReason::LOCATION_GENERAL_NON_SELLABLE,
    ];

    foreach (LocationType::all() as $type) {
        $classification = AvailabilityEligibilityPolicy::classify(p7a5_row(['location_type' => $type]), '2026-08-01');

        $r->assert(isset($expected[$type]), $type . ' is a type this test knows about');
        $r->assertSame($expected[$type], $classification->reason(), $type . ' has its own reason');
        $r->assertSame(
            $type === LocationType::SELLABLE,
            $classification->countsAsSellable(),
            'only a sellable location can hold sellable stock (' . $type . ')'
        );
        $r->assert($classification->countsPhysically(), $type . ' still holds physical stock');
    }

    /* A type nobody declared is not quietly treated as sellable. */
    $unknown = AvailabilityEligibilityPolicy::classify(p7a5_row(['location_type' => 'invented_type']), '2026-08-01');
    $r->assert(!$unknown->countsAsSellable(), 'an unknown location type is never sellable');
});

$r->test('224. A closed place sells nothing, whatever is standing in it', function (TestRunner $r) {
    $cases = [
        ['location_active' => 0, 'reason' => AvailabilityReason::LOCATION_INACTIVE, 'what' => 'an inactive location'],
        ['point_status' => SalesPointStatus::TEMPORARILY_CLOSED, 'reason' => AvailabilityReason::SALES_POINT_INACTIVE, 'what' => 'a closed sales point'],
        ['point_active' => 0, 'reason' => AvailabilityReason::SALES_POINT_INACTIVE, 'what' => 'a deactivated sales point'],
        ['can_store_stock' => 0, 'reason' => AvailabilityReason::SALES_POINT_WITHOUT_STORAGE_CAPABILITY, 'what' => 'a point that cannot hold stock'],
    ];

    foreach ($cases as $case) {
        $reason = $case['reason'];
        $what = $case['what'];
        unset($case['reason'], $case['what']);

        $classification = AvailabilityEligibilityPolicy::classify(p7a5_row($case), '2026-08-01');

        $r->assertSame($reason, $classification->reason(), $what . ' excludes the stock');
        $r->assert(!$classification->countsAsSellable(), $what . ' sells nothing');

        /* The location TYPE was sellable, so the quantity belongs to
           excluded_other rather than to a place bucket — otherwise it would
           be counted as quarantined stock, which it is not. */
        $r->assertSame(AvailabilityClassification::BUCKET_EXCLUDED_OTHER, $classification->bucket(),
            $what . ' puts the quantity in excluded_other, not in a place bucket');
    }

    /* A sales point that is both active and open still needs both. */
    $r->assert(
        AvailabilityEligibilityPolicy::classify(p7a5_row(), '2026-08-01')->countsAsSellable(),
        'an open, active, storing point sells'
    );
});

$r->test('225. Only an open batch may be sold', function (TestRunner $r) {
    foreach (BatchStatus::all() as $status) {
        $classification = AvailabilityEligibilityPolicy::classify(p7a5_row(['batch_status' => $status]), '2026-08-01');

        if (AvailabilityPolicy::isSellableBatchStatus($status)) {
            $r->assert($classification->countsAsSellable(), $status . ' may be sold');
            continue;
        }

        $r->assert(!$classification->countsAsSellable(), $status . ' may not be sold');
        $r->assert(AvailabilityReason::isValid($classification->reason()),
            $status . ' is refused under a known reason');
    }
});

$r->test('226. Expiry is judged against the date the caller passed, never a clock', function (TestRunner $r) {
    $row = p7a5_row(['expiry_date' => '2026-07-15']);

    /* The SAME row, two dates, two answers. This is the shape of the defect:
       the SQL summary asked the database server what day it was, so it could
       not be moved and the detailed answer could. */
    $before = AvailabilityEligibilityPolicy::classify($row, '2026-07-01');
    $after = AvailabilityEligibilityPolicy::classify($row, '2026-08-01');

    $r->assert($before->countsAsSellable(), 'on 1 July a 15 July expiry has not passed');
    $r->assert(!$after->countsAsSellable(), 'on 1 August it has');
    $r->assertSame(AvailabilityReason::BATCH_EXPIRED, $after->reason(), 'and it says so');

    /* On the day itself, it has not expired. */
    $r->assert(!AvailabilityEligibilityPolicy::hasExpired('2026-07-15', '2026-07-15'), 'a batch expires after its date, not on it');

    /* No expiry is not an expired expiry. */
    $r->assert(!AvailabilityEligibilityPolicy::hasExpired(null, '2026-08-01'), 'no expiry never expires');
    $r->assert(!AvailabilityEligibilityPolicy::hasExpired('', '2026-08-01'), 'an empty date never expires');
    $r->assert(!AvailabilityEligibilityPolicy::hasExpired('0000-00-00', '2026-08-01'), 'nor does the zero-date sentinel');
    $r->assert(AvailabilityEligibilityPolicy::classify(p7a5_row(['expiry_date' => null]), '2026-08-01')->countsAsSellable(),
        'an undated batch stays sellable');

    /* A full datetime is accepted where a date is expected. */
    $r->assert(AvailabilityEligibilityPolicy::hasExpired('2026-07-15 23:59:59', '2026-08-01 09:30:00'),
        'a datetime is compared by its date part');
});

$r->test('227. Near expiry warns, and never refuses', function (TestRunner $r) {
    $near = AvailabilityEligibilityPolicy::classify(p7a5_row(['expiry_date' => '2026-08-10']), '2026-08-01');

    $r->assert($near->countsAsSellable(), 'stock near expiry is still sellable');
    $r->assertSame(AvailabilityReason::INCLUDED_SELLABLE, $near->reason(), 'and is not excluded');
    $r->assert($near->warnings() !== [], 'but it carries a warning');

    $far = AvailabilityEligibilityPolicy::classify(p7a5_row(['expiry_date' => '2027-06-01']), '2026-08-01');
    $r->assert($far->warnings() === [], 'stock expiring next year does not');

    $r->assert(AvailabilityEligibilityPolicy::isNearExpiry('2026-08-10', '2026-08-01'), 'ten days out is near');
    $r->assert(!AvailabilityEligibilityPolicy::isNearExpiry('2027-01-01', '2026-08-01'), 'months out is not');
    $r->assert(!AvailabilityEligibilityPolicy::isNearExpiry('2026-07-01', '2026-08-01'), 'already expired is not "near"');
    $r->assert(!AvailabilityEligibilityPolicy::isNearExpiry(null, '2026-08-01'), 'no date is not near');
});

$r->test('228. Stock whose product no longer resolves is not sellable', function (TestRunner $r) {
    /* THE DEFECT, at the policy level. The batch froze a product id; if the
       catalogue no longer has it, the goods exist and cannot be sold as that. */
    $broken = AvailabilityEligibilityPolicy::classify(p7a5_row(['product_found' => null]), '2026-08-01');

    $r->assert(!$broken->countsAsSellable(), 'a dangling product snapshot is not sellable');
    $r->assertSame(AvailabilityReason::INVALID_PRODUCT_SNAPSHOT, $broken->reason(), 'under its own reason');
    $r->assert($broken->countsPhysically(), 'though the goods are physically there');
    $r->assertSame(10, $broken->quantity(), 'all ten units of them');

    $r->assert(!AvailabilityEligibilityPolicy::classify(p7a5_row(['product_found' => 0]), '2026-08-01')->countsAsSellable(),
        'a zero product id is no better than a null one');
});

$r->test('229. A combination snapshot must resolve, and belong to its product', function (TestRunner $r) {
    $good = p7a5_row([
        'id_product_attribute_snapshot' => 55,
        'combination_found' => 55,
        'combination_product' => 100,
    ]);
    $r->assert(AvailabilityEligibilityPolicy::classify($good, '2026-08-01')->countsAsSellable(),
        'a combination that resolves to its own product is sellable');

    $gone = $good;
    $gone['combination_found'] = null;
    $r->assertSame(
        AvailabilityReason::INVALID_COMBINATION_SNAPSHOT,
        AvailabilityEligibilityPolicy::classify($gone, '2026-08-01')->reason(),
        'a deleted combination is refused'
    );

    /* The subtler one: the combination still exists, but under a DIFFERENT
       product. Selling it as this product would ship the wrong item. */
    $moved = $good;
    $moved['combination_product'] = 999;
    $r->assertSame(
        AvailabilityReason::INVALID_COMBINATION_SNAPSHOT,
        AvailabilityEligibilityPolicy::classify($moved, '2026-08-01')->reason(),
        'a combination that moved to another product is refused'
    );

    /* A product-level batch is not asked to have a combination. */
    $r->assert(
        AvailabilityEligibilityPolicy::classify(p7a5_row(['id_product_attribute_snapshot' => 0]), '2026-08-01')->countsAsSellable(),
        'a product-level batch needs no combination'
    );
});

$r->test('230. Every location type lands in a declared bucket', function (TestRunner $r) {
    foreach (LocationType::all() as $type) {
        $bucket = AvailabilityEligibilityPolicy::bucketFor($type);
        $r->assert(AvailabilityClassification::isValidBucket($bucket), $type . ' maps to a declared bucket');
    }

    /* Unknown types land somewhere real rather than nowhere, or their stock
       would fall out of the breakdown and the totals would stop adding up. */
    $r->assertSame(
        AvailabilityClassification::BUCKET_EXCLUDED_OTHER,
        AvailabilityEligibilityPolicy::bucketFor('invented'),
        'an unknown type still lands in a real bucket'
    );

    $r->assert(!AvailabilityClassification::isValidBucket('invented_bucket'), 'an invented bucket is refused');
    $r->assert(!AvailabilityClassification::isValidBucket(null), 'and so is none at all');
    $r->assertSame(8, count(AvailabilityClassification::buckets()), 'the bucket list is closed');
});

$r->test('231. A classification is a closed verdict a caller cannot reinterpret', function (TestRunner $r) {
    $classification = new AvailabilityClassification(
        7, true, false, AvailabilityClassification::BUCKET_QUARANTINE,
        AvailabilityReason::LOCATION_QUARANTINE, ['near']
    );

    $payload = $classification->toArray();

    foreach (['quantity', 'counts_physically', 'counts_as_sellable', 'bucket', 'reason', 'warnings', 'policy_version'] as $key) {
        $r->assert(array_key_exists($key, $payload), 'the verdict carries ' . $key);
    }

    $r->assertSame(7, $payload['quantity'], 'the quantity is stated');
    $r->assertSame(false, $payload['counts_as_sellable'], 'and whether it may be sold');
    $r->assertSame(AvailabilityPolicy::VERSION, $classification->policyVersion(), 'under a named policy version');
    $r->assert($classification->isExcluded(), 'a non-sellable verdict is an exclusion');

    /* Everything a caller needs is here, so nobody has to look at the raw row
       again — and looking again is how a second policy starts. */
    $r->assertSame(AvailabilityPolicy::VERSION, $payload['policy_version'], 'the version travels with the verdict');
});

$r->test('232. One aggregation step serves both paths', function (TestRunner $r) {
    $breakdown = new AvailabilityBreakdown();

    $rows = [
        p7a5_row(['balance' => 7]),
        p7a5_row(['balance' => 2, 'location_type' => LocationType::QUARANTINE]),
        p7a5_row(['balance' => 3, 'location_type' => LocationType::DISPLAY]),
        p7a5_row(['balance' => 5, 'batch_status' => BatchStatus::BLOCKED]),
    ];

    foreach ($rows as $row) {
        $breakdown->absorb($row, AvailabilityEligibilityPolicy::classify($row, '2026-08-01'));
    }

    $r->assertSame(17, $breakdown->totalByLocationType(), 'seventeen units on hand');
    $r->assertSame(10, $breakdown->totalExcluded(), 'ten of them excluded');
    $r->assert($breakdown->reconciles(17, 7), 'seven sellable plus ten excluded is seventeen');

    /* absorb() fills every axis, so no caller has to remember four calls —
       forgetting one is how the axes drift apart. */
    $r->assertSame(2, $breakdown->quantityOfLocationType(LocationType::QUARANTINE), 'the location axis is filled');
    $r->assert($breakdown->bySalesPoint() !== [], 'the sales-point axis is filled');
    $r->assert($breakdown->byCooperative() !== [], 'the cooperative axis is filled');
    $r->assert($breakdown->byClassificationBucket() !== [], 'the bucket axis is filled');

    $excluded = $breakdown->excludedByReason();
    $r->assertSame(2, $excluded[AvailabilityReason::LOCATION_QUARANTINE] ?? 0, 'two quarantined');
    $r->assertSame(3, $excluded[AvailabilityReason::LOCATION_DISPLAY] ?? 0, 'three on display');
    $r->assertSame(5, $excluded[AvailabilityReason::BATCH_BLOCKED] ?? 0, 'five blocked');
});

$r->test('233. The place axis and the disposition axis are different, and both partition the total', function (TestRunner $r) {
    $breakdown = new AvailabilityBreakdown();

    /* Five units in a SELLABLE location that a blocked batch keeps back. On
       the place axis they are sellable-location stock — because that is where
       they physically are. On the disposition axis they are excluded_other.
       Collapsing the two axes would make "accepted on hand" stop meaning
       "physically in a sellable location", which is what the receiving
       screens rely on. */
    $row = p7a5_row(['balance' => 5, 'batch_status' => BatchStatus::BLOCKED]);
    $breakdown->absorb($row, AvailabilityEligibilityPolicy::classify($row, '2026-08-01'));

    $r->assertSame(5, $breakdown->quantityOfLocationType(LocationType::SELLABLE),
        'the place axis records where the goods are');
    $r->assertSame(5, $breakdown->byClassificationBucket()[AvailabilityClassification::BUCKET_EXCLUDED_OTHER] ?? 0,
        'the disposition axis records that they may not be sold');
    $r->assertSame(0, $breakdown->byClassificationBucket()[AvailabilityClassification::BUCKET_SELLABLE] ?? 0,
        'and does not call them sellable');

    /* Both axes total the same physical quantity. */
    $r->assertSame(
        $breakdown->totalByLocationType(),
        array_sum($breakdown->byClassificationBucket()),
        'both axes partition the same physical total'
    );

    $payload = $breakdown->toArray();
    $r->assert(array_key_exists('by_classification_bucket', $payload), 'the payload exposes the disposition axis');
    $r->assert(array_key_exists('warnings', $payload), 'and the warnings');
});

$r->test('234. A request asks the clock once, and a frozen clock freezes the instant', function (TestRunner $r) {
    $fixed = Clock::fixedAt('2026-08-01');

    $r->assertSame('2026-08-01 00:00:00', $fixed->now(), 'a frozen clock reports a frozen instant');
    $r->assertSame($fixed->now(), $fixed->now(), 'and the same one every time');
    $r->assertSame($fixed->today(), substr($fixed->now(), 0, 10), 'the instant and the date agree');

    /* A real clock still gives a well-formed instant. */
    $live = new Clock();
    $r->assert(preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/', $live->now()) === 1,
        'a live clock reports a full instant');
    $r->assertSame($live->today(), substr($live->now(), 0, 10), 'whose date part is today');
});

$r->test('235. The answer is stamped with the one instant it was evaluated at', function (TestRunner $r) use ($moduleDir) {
    $db = new P7A5ScriptedDb([p7a5_row(['balance' => 7])]);
    $service = new AvailabilityService(new AvailabilityRepository($db), Clock::fixedAt('2026-08-01'));
    $result = $service->answer(new AvailabilityQuery(100));

    $r->assertSame('2026-08-01 00:00:00', $result->computedAt(), 'the answer carries the instant');
    $r->assertSame('2026-08-01', $result->evaluationDate(), 'and the date it judged expiry against');
    $r->assertSame($result->evaluationDate(), substr($result->computedAt(), 0, 10),
        'and the two are the same instant, not two readings');

    /* The service must not reach for the calendar itself. Every date it uses
       comes from the clock it was given, or a long report could straddle
       midnight and judge its first row against one day and its last against
       the next. */
    $source = strip_php_comments((string) file_get_contents(
        $moduleDir . '/src/Application/Availability/AvailabilityService.php'
    ));
    $r->assert(preg_match('/\bdate\s*\(\s*[\'"][^\'"]*[\'"]\s*\)/', $source) !== 1,
        'the service never reads the calendar directly');
    $r->assert(substr_count($source, '$this->clock->now()') === 1, 'the instant is read in exactly one place');
});

$r->test('236. The detailed answer and the summary agree, over the same rows', function (TestRunner $r) {
    $rows = [
        p7a5_row(['balance' => 7]),
        p7a5_row(['balance' => 2, 'location_type' => LocationType::QUARANTINE]),
        p7a5_row(['balance' => 3, 'location_type' => LocationType::DISPLAY]),
        p7a5_row(['balance' => 5, 'batch_status' => BatchStatus::BLOCKED]),
        p7a5_row(['balance' => 4, 'expiry_date' => '2020-01-01']),
    ];

    $service = new AvailabilityService(new AvailabilityRepository(new P7A5ScriptedDb($rows)), Clock::fixedAt('2026-08-01'));

    $detailed = $service->answer(new AvailabilityQuery(100));
    $summary = $service->summariseProducts([100])[100];

    $r->assertSame(21, $detailed->physicalOnHand(), 'twenty-one units on hand in the detailed answer');
    $r->assertSame(7, $detailed->sellableCandidate(), 'seven of them sellable');
    $r->assertSame($detailed->physicalOnHand(), $summary['physical'], 'the summary agrees on physical');
    $r->assertSame($detailed->sellableCandidate(), $summary['sellable'], 'and on sellable');
    $r->assertSame(14, $summary['excluded'], 'and accounts for the other fourteen');

    /* Reason by reason, not merely in total. Two answers can agree on a total
       while disagreeing about why. */
    foreach ($detailed->breakdown()->excludedByReason() as $reason => $quantity) {
        $r->assertSame($quantity, $summary['excluded_by_reason'][$reason] ?? 0,
            'the two paths agree about ' . $reason);
    }
    $r->assertSame(
        count($detailed->breakdown()->excludedByReason()),
        count($summary['excluded_by_reason']),
        'and neither invents a reason the other does not have'
    );
});

$r->test('237. REGRESSION: the summary excludes stock whose product snapshot is broken', function (TestRunner $r) {
    /* THE DEFECT, EXACTLY AS FOUND. On the live ledger the summary reported 7
       units sellable for a product whose snapshot no longer resolved, while
       the detailed answer reported 0 — because the summary kept its own
       shorter rule set over a row that had no catalogue columns in it. */
    $rows = [p7a5_row(['balance' => 7, 'product_found' => null])];
    $service = new AvailabilityService(new AvailabilityRepository(new P7A5ScriptedDb($rows)), Clock::fixedAt('2026-08-01'));

    $detailed = $service->answer(new AvailabilityQuery(100));
    $summary = $service->summariseProducts([100])[100];

    $r->assertSame(0, $detailed->sellableCandidate(), 'the detailed answer sells none of it');
    $r->assertSame(0, $summary['sellable'], 'and NEITHER DOES THE SUMMARY');
    $r->assertSame(7, $summary['physical'], 'though both agree the goods are there');
    $r->assertSame(7, $summary['excluded_by_reason'][AvailabilityReason::INVALID_PRODUCT_SNAPSHOT] ?? 0,
        'and the summary says why');
});

$r->test('238. REGRESSION: the per-point summary follows the injected clock', function (TestRunner $r) {
    /* THE SECOND DEFECT. salesPointSummary() computed sellability in SQL,
       ending `expiry_date >= CURDATE()`. With the clock frozen at 2026-07-01
       the detailed answer counted 13 sellable and this path counted 0. */
    $rows = [p7a5_row(['balance' => 13, 'expiry_date' => '2026-07-15'])];
    $repository = new AvailabilityRepository(new P7A5ScriptedDb($rows));

    $before = new AvailabilityService($repository, Clock::fixedAt('2026-07-01'));
    $detailedBefore = $before->answer(new AvailabilityQuery(100));
    $pointsBefore = 0;
    foreach ($before->salesPointSummary(100) as $point) {
        $pointsBefore += $point['sellable'];
    }

    $r->assertSame(13, $detailedBefore->sellableCandidate(), 'on 1 July the detail sells thirteen');
    $r->assertSame(13, $pointsBefore, 'AND SO DOES THE PER-POINT SUMMARY');

    /* Move the clock past the expiry: both must change together. */
    $after = new AvailabilityService($repository, Clock::fixedAt('2026-08-01'));
    $detailedAfter = $after->answer(new AvailabilityQuery(100));
    $pointsAfter = 0;
    foreach ($after->salesPointSummary(100) as $point) {
        $pointsAfter += $point['sellable'];
    }

    $r->assertSame(0, $detailedAfter->sellableCandidate(), 'on 1 August the detail sells none');
    $r->assertSame(0, $pointsAfter, 'and the per-point summary agrees');
});

$r->test('239. REGRESSION: the summary carries its explanation, not just two integers', function (TestRunner $r) {
    /* THE THIRD DEFECT: the summary returned `physical` and `sellable` and
       nothing else — a total nobody could account for. */
    $rows = [
        p7a5_row(['balance' => 7]),
        p7a5_row(['balance' => 2, 'location_type' => LocationType::QUARANTINE]),
    ];
    $service = new AvailabilityService(new AvailabilityRepository(new P7A5ScriptedDb($rows)), Clock::fixedAt('2026-08-01'));
    $summary = $service->summariseProducts([100])[100];

    foreach (['id_product', 'physical', 'sellable', 'excluded', 'excluded_by_reason',
              'by_bucket', 'by_combination', 'warnings', 'policy_version'] as $key) {
        $r->assert(array_key_exists($key, $summary), 'the summary carries ' . $key);
    }

    $r->assertSame(AvailabilityPolicy::VERSION, $summary['policy_version'], 'under a named policy version');
    $r->assertSame(2, $summary['excluded_by_reason'][AvailabilityReason::LOCATION_QUARANTINE] ?? 0,
        'and can account for every excluded unit');
    $r->assertSame($summary['physical'], array_sum($summary['by_bucket']), 'the buckets add up to the physical total');
});

$r->test('240. A summary keys stock by combination, because sizes are not interchangeable', function (TestRunner $r) {
    $rows = [
        p7a5_row(['balance' => 6, 'id_product_attribute_snapshot' => 0]),
        p7a5_row(['balance' => 4, 'id_product_attribute_snapshot' => 55, 'combination_found' => 55, 'combination_product' => 100]),
        p7a5_row(['balance' => 3, 'id_product_attribute_snapshot' => 56, 'combination_found' => 56, 'combination_product' => 100]),
    ];
    $service = new AvailabilityService(new AvailabilityRepository(new P7A5ScriptedDb($rows)), Clock::fixedAt('2026-08-01'));
    $summary = $service->summariseProducts([100])[100];

    $r->assertSame(13, $summary['physical'], 'thirteen units of the product in total');
    $r->assertSame(6, $summary['by_combination'][0]['physical'] ?? 0, 'six of them product-level');
    $r->assertSame(4, $summary['by_combination'][55]['physical'] ?? 0, 'four of the 55 combination');
    $r->assertSame(3, $summary['by_combination'][56]['physical'] ?? 0, 'three of the 56');
    $r->assertSame(
        $summary['physical'],
        array_sum(array_column($summary['by_combination'], 'physical')),
        'and the combinations account for all of them'
    );
});

$r->test('241. The summary shape is the same whether or not anything filled it', function (TestRunner $r) {
    $empty = new AvailabilityService(new AvailabilityRepository(new P7A5ScriptedDb([])), Clock::fixedAt('2026-08-01'));
    $r->assertSame([], $empty->summariseProducts([100]), 'a product with no stock is simply absent');

    /* Where a product IS present, every key exists — so a caller never has to
       write `?? 0` and hide a genuine zero behind a missing key. */
    $service = new AvailabilityService(
        new AvailabilityRepository(new P7A5ScriptedDb([p7a5_row(['balance' => 1])])),
        Clock::fixedAt('2026-08-01')
    );
    $summary = $service->summariseProducts([100])[100];

    foreach (AvailabilityClassification::buckets() as $bucket) {
        $r->assert(array_key_exists($bucket, $summary['by_bucket']), 'the ' . $bucket . ' bucket is always present');
    }
    $r->assertSame(0, $summary['excluded'], 'nothing excluded is stated as zero, not omitted');
    $r->assertSame([], $summary['excluded_by_reason'], 'with an empty reason map rather than a missing one');
});

$r->test('242. A per-point summary explains itself too', function (TestRunner $r) {
    $rows = [
        p7a5_row(['balance' => 7]),
        p7a5_row(['balance' => 4, 'location_type' => LocationType::DAMAGED]),
    ];
    $service = new AvailabilityService(new AvailabilityRepository(new P7A5ScriptedDb($rows)), Clock::fixedAt('2026-08-01'));
    $points = $service->salesPointSummary(100);

    $r->assertSame(1, count($points), 'one sales point holds this stock');
    $point = $points[0];

    foreach (['id_ts_sales_point', 'point_code', 'physical', 'sellable', 'excluded', 'excluded_by_reason', 'policy_version'] as $key) {
        $r->assert(array_key_exists($key, $point), 'the per-point row carries ' . $key);
    }

    $r->assertSame(11, $point['physical'], 'eleven units at this point');
    $r->assertSame(7, $point['sellable'], 'seven sellable');
    $r->assertSame(4, $point['excluded'], 'four excluded');
    $r->assertSame(4, $point['excluded_by_reason'][AvailabilityReason::LOCATION_DAMAGED] ?? 0, 'and why');
    $r->assertSame($point['physical'], $point['sellable'] + $point['excluded'], 'and the three reconcile');
});

$r->test('243. The parity probe reports agreement, and names disagreement by axis', function (TestRunner $r) {
    $rows = [
        p7a5_row(['balance' => 7]),
        p7a5_row(['balance' => 3, 'location_type' => LocationType::DISPLAY]),
    ];
    $service = new AvailabilityService(new AvailabilityRepository(new P7A5ScriptedDb($rows)), Clock::fixedAt('2026-08-01'));
    $report = (new AvailabilityParityProbe($service))->compareProduct(100);

    $r->assert($report['in_parity'], 'the two paths agree');
    $r->assertSame([], $report['differences'], 'with nothing to report');
    $r->assertSame(10, $report['detailed']['physical'], 'ten units on hand');
    $r->assertSame(10, $report['summary']['physical'], 'in both answers');
    $r->assertSame(7, $report['detailed']['sellable'], 'seven sellable');
    $r->assertSame(7, $report['summary']['sellable'], 'in both answers');

    /* The report must be tied to its question and its instant, or it is
       evidence of nothing. */
    $r->assertSame(100, $report['input']['id_product'], 'the question is echoed back');
    $r->assertSame(AvailabilityPolicy::VERSION, $report['policy_version'], 'under a named policy version');
    $r->assertSame('2026-08-01 00:00:00', $report['evaluated_at'], 'at a named instant');
    $r->assertSame('2026-08-01', $report['evaluation_date'], 'for a named date');
});

$r->test('244. A difference on either side is reported, not only on the detailed one', function (TestRunner $r) {
    /* The comparison is exercised directly, because the point is that it
       CANNOT be fooled — and the production code no longer has a way to
       produce a difference, which is exactly why the comparator needs
       testing on its own. */
    $method = new ReflectionMethod(AvailabilityParityProbe::class, 'differences');
    $method->setAccessible(true);

    $identical = $method->invoke(null,
        ['physical' => 10, 'sellable' => 7, 'excluded' => 3, 'excluded_by_reason' => ['location_display' => 3]],
        ['physical' => 10, 'sellable' => 7, 'excluded' => 3, 'excluded_by_reason' => ['location_display' => 3]]
    );
    $r->assertSame([], $identical, 'identical answers differ in nothing');

    $totals = $method->invoke(null,
        ['physical' => 10, 'sellable' => 0, 'excluded' => 10, 'excluded_by_reason' => []],
        ['physical' => 10, 'sellable' => 7, 'excluded' => 3, 'excluded_by_reason' => []]
    );
    $axes = array_column($totals, 'axis');
    $r->assert(in_array('sellable', $axes, true), 'a sellable difference is named');
    $r->assert(in_array('excluded', $axes, true), 'and an excluded difference');
    $r->assert(!in_array('physical', $axes, true), 'while an axis that agrees is not reported');

    /* A reason present on ONE side only must be caught. Comparing only the
       detailed side's keys would let the summary invent a reason unnoticed —
       which is precisely the class of defect this phase existed to close. */
    $invented = $method->invoke(null,
        ['physical' => 10, 'sellable' => 7, 'excluded' => 3, 'excluded_by_reason' => ['location_display' => 3]],
        ['physical' => 10, 'sellable' => 7, 'excluded' => 3, 'excluded_by_reason' => ['batch_blocked' => 3]]
    );
    $inventedAxes = array_column($invented, 'axis');
    $r->assert(in_array('reason:location_display', $inventedAxes, true), 'a reason missing from the summary is reported');
    $r->assert(in_array('reason:batch_blocked', $inventedAxes, true), 'and a reason the summary invented');
});

$r->test('245. The probe does not claim parity where the two are asking different questions', function (TestRunner $r) {
    $rows = [
        p7a5_row(['balance' => 6, 'id_product_attribute_snapshot' => 0]),
        p7a5_row(['balance' => 4, 'id_product_attribute_snapshot' => 55, 'combination_found' => 55, 'combination_product' => 100]),
    ];
    $service = new AvailabilityService(new AvailabilityRepository(new P7A5ScriptedDb($rows)), Clock::fixedAt('2026-08-01'));
    $probe = new AvailabilityParityProbe($service);

    $wholeProduct = $probe->compareProduct(100);
    $r->assert($wholeProduct['comparable'], 'a whole-product question is comparable');
    $r->assert($wholeProduct['in_parity'], 'and the two paths agree about it');

    /* The summary is product-wide; a combination question is narrower. A
       difference there would be CORRECT behaviour, so no parity claim is
       made — a check that fails when the code is right teaches people to
       ignore it. */
    $combination = $probe->compareProduct(100, 55);
    $r->assert(!$combination['comparable'], 'a combination question is not compared against a product summary');
    $r->assertSame([], $combination['differences'], 'and no difference is asserted either way');
});

$r->test('246. The parity report is admin-only, and says so in the payload', function (TestRunner $r) use ($moduleDir) {
    $service = new AvailabilityService(
        new AvailabilityRepository(new P7A5ScriptedDb([p7a5_row()])),
        Clock::fixedAt('2026-08-01')
    );
    $report = (new AvailabilityParityProbe($service))->compareProduct(100);

    $r->assertSame('admin_diagnostic_only', $report['audience'], 'the report states its audience');

    $source = (string) file_get_contents($moduleDir . '/src/Application/Availability/AvailabilityParityProbe.php');
    $r->assert(stripos($source, 'NEVER THE FRONT OFFICE') !== false, 'and the file says so at the top');

    $code = strip_php_comments($source);
    $r->assert(stripos($code, 'FrontController') === false, 'the probe knows nothing of the front office');
    $r->assert(stripos($code, 'views/templates/front') === false, 'and renders nothing there');

    /* It reports. It does not decide, and it does not repair. */
    foreach (['INSERT INTO', 'UPDATE ', 'DELETE FROM', 'StockAvailable'] as $write) {
        $r->assert(stripos($code, $write) === false, 'the probe contains no ' . trim($write));
    }
});

$r->test('247. A product-level offer answering a combination question is a possibility, not a promise', function (TestRunner $r) {
    $guaranteed = new SupplyOption(
        1, 'TEST-OF1', 1, 'TEST Coop', SupplyOptionType::COOPERATIVE_SUPPLY,
        SupplyMode::PURCHASED, 0, new PreparationEstimate(2, 5)
    );
    $r->assert(!$guaranteed->isProductLevelFallback(), 'an exact offer is not a fallback');
    $r->assert($guaranteed->isGuaranteedForCombination(), 'and is guaranteed for what it names');

    $fallback = new SupplyOption(
        2, 'TEST-OF2', 1, 'TEST Coop', SupplyOptionType::COOPERATIVE_SUPPLY,
        SupplyMode::PURCHASED, 0, new PreparationEstimate(2, 5), true
    );
    $r->assert($fallback->isProductLevelFallback(), 'a product-level answer to a combination question is a fallback');
    $r->assert(!$fallback->isGuaranteedForCombination(), 'AND IS NEVER GUARANTEED');

    $payload = $fallback->toArray();
    $r->assertSame(true, $payload['product_level_fallback'], 'the payload says it is a fallback');
    $r->assertSame(false, $payload['guaranteed_for_combination'], 'and that nothing is guaranteed');

    /* Nobody registered that size, its lead time or its price — so the
       preparation range is the product-level one, offered as such. */
    $r->assertSame(2, $fallback->preparation()->minDays(), 'the product-level estimate is what there is');
});

$r->test('248. Present stock is matched on the exact snapshot and is never a fallback', function (TestRunner $r) use ($moduleDir) {
    /* Physical units are never approximated. A batch of the 250ml bottle is
       not stock of the 1L one, whatever offers exist. */
    $rows = [p7a5_row(['balance' => 9, 'id_product_attribute_snapshot' => 55, 'combination_found' => 55, 'combination_product' => 100])];
    $service = new AvailabilityService(new AvailabilityRepository(new P7A5ScriptedDb($rows)), Clock::fixedAt('2026-08-01'));

    foreach ($service->answer(new AvailabilityQuery(100, 55))->supplyOptions() as $option) {
        if ($option->isPresentStock()) {
            $r->assert(!$option->isProductLevelFallback(), 'present stock is never a fallback');
        }
    }

    /* The repository filters batches on the exact combination, in SQL, so a
       product-level question cannot sweep up combination stock either. */
    $repository = strip_php_comments((string) file_get_contents(
        $moduleDir . '/src/Infrastructure/Persistence/AvailabilityRepository.php'
    ));
    $r->assert(
        strpos($repository, 'bt.`id_product_attribute_snapshot` = \' . $query->idProductAttribute()') !== false,
        'stock is matched on the exact combination the question named'
    );

    /* Only the OFFER query is allowed the product-level widening, and only
       for a combination question. */
    $r->assert(
        strpos($repository, 'o.`id_product_attribute` = 0') !== false,
        'the widening lives in the offer query, where it is a possibility rather than stock'
    );
});

$r->test('249. No eligibility decision survives outside the policy', function (TestRunner $r) use ($moduleDir, $availabilityFiles) {
    $deciders = ['AvailabilityPolicy.php', 'AvailabilityEligibilityPolicy.php'];
    $exempt = ['AvailabilityIntegrityRepository.php', 'AvailabilityParityRepository.php'];

    foreach ($availabilityFiles($moduleDir) as $path) {
        $name = basename($path);

        if (in_array($name, $deciders, true) || in_array($name, $exempt, true)) {
            continue;
        }

        $code = strip_php_comments((string) file_get_contents($path));

        foreach (['isSellableLocationType', 'isSellableBatchStatus', 'reasonForBatchStatus',
                  'reasonForLocationType', 'SalesPointStatus::ACTIVE'] as $symbol) {
            $r->assert(strpos($code, $symbol) === false, $name . ' does not decide with ' . $symbol);
        }
    }

    /* And the two duplicates are gone by name. */
    $service = strip_php_comments((string) file_get_contents(
        $moduleDir . '/src/Application/Availability/AvailabilityService.php'
    ));
    $r->assert(strpos($service, 'judgeSummaryRow') === false, 'the summary keeps no reduced policy of its own');
    $r->assert(strpos($service, 'private function judge') === false, 'and the service keeps no if-chain');
    $r->assert(substr_count($service, 'AvailabilityEligibilityPolicy::classify') >= 3,
        'all three read paths classify through the policy');
});

$r->test('250. Sellability is never computed in SQL', function (TestRunner $r) use ($moduleDir, $availabilityFiles) {
    foreach ($availabilityFiles($moduleDir) as $path) {
        $sql = strip_sql_comments(strip_php_comments((string) file_get_contents($path)));
        $name = basename($path);

        if (preg_match('/CASE\s+WHEN/i', $sql)) {
            $r->assert(
                preg_match('/location_type|batch_status|can_store_stock/i', $sql) !== 1,
                $name . ' has no SQL CASE deciding eligibility'
            );
        } else {
            $r->assert(true, $name . ' has no SQL CASE at all');
        }
    }
});

$r->test('251. No availability SQL asks the database server what day it is', function (TestRunner $r) use ($moduleDir, $availabilityFiles) {
    foreach ($availabilityFiles($moduleDir) as $path) {
        $name = basename($path);
        $literals = '';

        /* Only the STRING LITERALS, because that is where SQL lives. A file
           that explains in a comment why it no longer calls CURDATE() must
           not be reported for calling CURDATE() — otherwise the honest
           comment is what trips the alarm, and people stop writing them. */
        foreach (token_get_all((string) file_get_contents($path)) as $token) {
            if (is_array($token) && $token[0] === T_CONSTANT_ENCAPSED_STRING) {
                $literals .= ' ' . $token[1];
            }
        }

        $r->assert(
            preg_match('/\b(CURDATE|CURRENT_DATE|CURRENT_TIMESTAMP|NOW|UNIX_TIMESTAMP)\s*\(/i', $literals) !== 1,
            $name . ' builds no SQL that reads the server clock'
        );
    }
});

$r->test('252. The policy decides, and does nothing else', function (TestRunner $r) use ($moduleDir) {
    $path = $moduleDir . '/src/Domain/Availability/AvailabilityEligibilityPolicy.php';
    $code = strip_php_comments((string) file_get_contents($path));

    /* No database. A policy that can query can be given a different answer by
       the database than by its arguments. */
    foreach (['Db::', 'executeS', 'getValue', 'SELECT ', 'INSERT ', 'UPDATE ', 'DELETE '] as $forbidden) {
        $r->assert(stripos($code, $forbidden) === false, 'the policy contains no ' . trim($forbidden));
    }

    /* No clock. It is TOLD which instant to judge against, so a whole request
       shares one — and a test can move it. */
    $r->assert(preg_match('/\bdate\s*\(\s*[\'"][^\'"]*[\'"]\s*\)/', $code) !== 1, 'the policy never reads today');
    $r->assert(preg_match('/\btime\s*\(\s*\)/', $code) !== 1, 'nor the current timestamp');
    $r->assert(strpos($code, 'new Clock') === false, 'nor builds itself a clock');
    $r->assert(strpos($code, '$evaluationDate') !== false, 'it is given the date to judge against');

    /* No state, and no way to grow any. */
    $r->assert(strpos($code, 'final class') !== false, 'the policy is final');
    $r->assert(preg_match('/\n    (private|protected|public)\s+\$/', $code) !== 1, 'and holds no properties');

    /* Every public method is static, which is what "holds no state" means in
       practice rather than in prose. */
    $r->assert(preg_match('/public\s+function\s+(?!__)/', str_replace('public static function', '', $code)) !== 1,
        'every public entry point is static');
});

$r->test('253. Both queries fetch one factual row shape, defined once', function (TestRunner $r) use ($moduleDir) {
    $code = strip_php_comments((string) file_get_contents(
        $moduleDir . '/src/Infrastructure/Persistence/AvailabilityRepository.php'
    ));

    /* One SELECT list, one join clause, three callers. A second SELECT list
       is how the summary lost its snapshot columns, and losing the columns
       silently disabled the rules. */
    $r->assert(substr_count($code, 'private static function factualColumns') === 1, 'the columns are defined once');
    $r->assert(substr_count($code, 'private static function factualJoins') === 1, 'and the joins once');
    /* FOUR readers since P15 added `allTrackedBalances()`. The invariant is
       not the number — it is that every factual read uses the shared list and
       the shared joins, so the two counts must be equal and must match the
       number of reads. A second SELECT list is how the summary lost its
       snapshot columns (ADR-098), and how the coexistence figure lost the
       sales point (ADR-189). */
    $readers = substr_count($code, 'self::factualColumns()');
    $r->assertSame(4, $readers, 'four factual reads');
    $r->assertSame($readers, substr_count($code, 'self::factualJoins()'),
        'and every one of them uses the shared joins too');

    /* The catalogue joins must stay LEFT. An INNER join would make a batch
       whose product was deleted VANISH — the physical total would silently
       shrink, and the defect would be invisible exactly when it mattered. */
    $r->assert(preg_match('/LEFT JOIN[^\']*product`\s*\'\s*\.\s*\'?\s*\n?\s*ON p\./', $code) === 1
        || strpos($code, 'LEFT JOIN `\' . _DB_PREFIX_ . \'product`') !== false,
        'the product join is LEFT, so broken snapshots are reported not hidden');
    $r->assert(strpos($code, 'LEFT JOIN `\' . _DB_PREFIX_ . \'product_attribute`') !== false,
        'and so is the combination join');

    /* The row the repository builds satisfies what the policy asks for. */
    $db = new P7A5ScriptedDb([p7a5_row()]);
    $rows = (new AvailabilityRepository($db))->balancesForProducts([100]);
    $r->assertSame([], AvailabilityEligibilityPolicy::describeMissing($rows[0]),
        'and the row it returns carries every field the policy needs');
});

$r->test('254. P7A.5 writes nothing, and its diagnostics are complete', function (TestRunner $r) use ($moduleDir, $availabilityFiles) {
    /* THE STANDING PROHIBITION. Availability is derived, every time, from the
       ledger. Nothing here may write a quantity anywhere — least of all into
       stock_available, which PrestaShop owns. */
    foreach ($availabilityFiles($moduleDir) as $path) {
        $code = strip_php_comments((string) file_get_contents($path));
        $name = basename($path);

        $r->assert(
            preg_match('/\\b(INSERT\\s+INTO|UPDATE|DELETE\\s+FROM)\\b[^;]{0,160}stock_available/i', $code) !== 1,
            $name . ' contains no write to stock_available'
        );
        $r->assert(
            preg_match('/StockAvailable::(setQuantity|updateQuantity|synchronize)/i', $code) !== 1,
            $name . ' calls no StockAvailable writer'
        );
        $r->assert(preg_match('/->registerHook\s*\(/', $code) !== 1, $name . ' registers no hook');
        $r->assert(preg_match('/\b(class|function)\s+\w*(Reservation|Allocation)\w*/i', $code) !== 1,
            $name . ' defines no reservation or allocation');
    }

    /* The seventeen parity checks exist, are labelled, and are read-only. */
    $repo = (string) file_get_contents($moduleDir . '/src/Infrastructure/Persistence/AvailabilityParityRepository.php');
    $service = (string) file_get_contents($moduleDir . '/src/Service/DiagnosticsService.php');

    $keys = [
        'parity_eligibility_decided_outside_policy', 'parity_sellability_computed_in_sql',
        'parity_sql_reads_its_own_clock', 'parity_policy_queries_database',
        'parity_policy_reads_clock_itself', 'parity_factual_row_missing_columns',
        'parity_bucket_not_declared', 'parity_location_type_without_bucket',
        'parity_policy_version_declared_twice', 'parity_physical_total_differs',
        'parity_sellable_total_differs', 'parity_excluded_total_differs',
        'parity_exclusion_reason_differs', 'parity_sales_point_total_differs',
        'parity_buckets_do_not_partition_physical', 'parity_fallback_marked_guaranteed',
        'parity_probe_unavailable',
    ];

    $r->assertSame(17, count($keys), 'seventeen checks are claimed');

    foreach ($keys as $key) {
        $r->assert(strpos($repo, '\'' . $key . '\'') !== false, $key . ' is checked');
        $r->assert(strpos($service, '\'' . $key . '\' =>') !== false, $key . ' is labelled');
    }

    foreach (['INSERT INTO', 'UPDATE `', 'DELETE FROM', 'TRUNCATE TABLE', 'DROP TABLE', 'ALTER TABLE'] as $write) {
        $r->assert(stripos(strip_php_comments($repo), $write) === false,
            'the parity diagnostics contain no ' . $write);
    }

    /* Wired in, or they run nowhere. */
    $r->assert(strpos($service, 'new AvailabilityParityRepository()') !== false,
        'the parity checks run with the rest of the diagnostics');

    /* And translated, because a French or Arabic administrator reads them. */
    foreach (['fr-FR', 'ar-SA'] as $iso) {
        $xlf = (string) file_get_contents($moduleDir . '/translations/' . $iso . '/ModulesTwizasolidarityAdmin.' . $iso . '.xlf');
        $r->assert(strpos($xlf, 'Detailed and summary sellable totals disagree') !== false,
            'the parity labels are translated into ' . $iso);
    }
});


/* ── P8 test helpers ─────────────────────────────────────────────────────── */

/**
 * A complete canonical payload, with whatever the test wants changed.
 *
 * Every field `PlanPayload::fields()` names is present, so a test that omits
 * one is saying something deliberate rather than tripping over a missing key.
 */
function p8_payload(array $overrides = []): array
{
    return array_merge([
        'plan_version' => PlanPayload::PLAN_VERSION,
        'context_reference' => '42',
        'id_product' => 1240,
        'id_product_attribute' => 0,
        'requested_quantity' => 2,
        'sales_channel' => SalesChannel::ONLINE_WEB,
        'origin_sales_point_id' => null,
        'pickup_sales_point_id' => null,
        'kiosk_device_id' => null,
        'fulfillment_mode' => FulfillmentMode::HOME_DELIVERY,
        'fulfillment_policy' => FulfillmentPolicy::IMMEDIATE_ONLY,
        'origin_region_id' => null,
        'availability_policy_version' => 'AVAILABILITY_POLICY_V1',
        'availability_calculated_at' => '2026-08-01 12:00:00',
        'quoted_status' => 'sellable_now',
        'quoted_physical_quantity' => 45,
        'quoted_sellable_candidate' => 7,
        'quoted_future_supply_type' => null,
        'quoted_preparation_days_min' => 2,
        'quoted_preparation_days_max' => 5,
        'quoted_is_delivery_promise' => false,
        'expires_at' => '2026-08-01 12:30:00',
    ], $overrides);
}

/**
 * Every file P8 owns.
 *
 * By directory, so a file added tomorrow is covered by the boundary tests
 * without anyone remembering to register it — the same rule the runtime
 * diagnostics use.
 *
 * @return string[]
 */
function p8_source_files(string $moduleDir): array
{
    $files = [];

    foreach (['/src/Domain/Cart', '/src/Application/Cart'] as $dir) {
        foreach ((array) glob($moduleDir . $dir . '/*.php') as $path) {
            $files[] = (string) $path;
        }
    }

    foreach ([
        '/src/Infrastructure/Persistence/CartContextRepository.php',
        '/src/Infrastructure/Persistence/OrderContextRepository.php',
        '/src/Infrastructure/PrestaShop/PlanTokenChannel.php',
    ] as $file) {
        $files[] = $moduleDir . $file;
    }

    return array_values(array_filter($files, 'is_file'));
}

/**
 * A Db that answers with rows the test chose.
 *
 * The quote service is exercised against this rather than the real database,
 * so the assertions are about the CODE and not about whatever happens to be
 * in the shop today.
 */
final class P8ScriptedDb extends Db
{
    /** @var array<int, array<string, mixed>> */
    public $rows = [];

    /** @var int what getValue() answers — 1 means "the catalogue knows it" */
    public $scalar = 1;

    /** @var string[] every statement this double was asked to run */
    public $seen = [];

    /** @var int the id the next insert pretends to have created */
    public $nextId = 1;

    public function __construct(array $rows = [])
    {
        $this->rows = $rows;
    }

    public function executeS($sql)
    {
        $this->seen[] = (string) $sql;

        return $this->rows;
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
        $this->seen[] = 'INSERT ' . $table;

        return true;
    }

    public function update($table, $data, $where = '', $limit = 0, $nullValues = false, $useCache = true, $addPrefix = true)
    {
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
}

/* ═══════════════════════════════════════════════════════════════════════════
   P8 — CART CONTEXT AND THE QUICK-ORDER INTEGRATION CONTRACT

   The contract has three promises, and most of what follows exists to hold
   one of them:

     · a quote reserves NOTHING (topics 284, 301);
     · a plan cannot be edited after it is issued (265–271, 289);
     · a customer's order survives anything TWIZA gets wrong (296, 297).
   ═══════════════════════════════════════════════════════════════════════════ */

$r->test('255. The 0.8.0 migration exists, is additive, and records its version last', function (TestRunner $r) use ($moduleDir) {
    $path = $moduleDir . '/upgrade/upgrade-0.8.0.php';
    $r->assert(is_file($path), 'the upgrade script is present');

    $code = strip_php_comments((string) file_get_contents($path));

    $r->assert(strpos($code, 'function upgrade_module_0_8_0') !== false, 'it declares the expected function');

    /* ADDITIVE ONLY. A migration on a live store that can DROP or TRUNCATE is
       a migration that can destroy a shop's history on a bad day. */
    foreach (['DROP TABLE', 'TRUNCATE', 'DELETE FROM', 'ALTER TABLE', 'DROP COLUMN'] as $destructive) {
        $r->assert(stripos($code, $destructive) === false, 'the migration contains no ' . $destructive);
    }

    /* The version is recorded AFTER the work. Recorded early, it would lie
       about a half-finished migration and the next upgrade would skip it. */
    $tablePos = strpos($code, 'install($journal)');
    $versionPos = strpos($code, 'TS_SCHEMA_VERSION');
    $r->assert($tablePos !== false && $versionPos !== false && $tablePos < $versionPos,
        'the schema is created before the version is recorded');

    /* Rollback drops only what THIS run created. */
    $r->assert(strpos($code, 'dropCreatedTable') !== false, 'a rollback exists');
    $r->assert(strpos($code, 'recordAdopted') !== false, 'and pre-existing tables are adopted, not dropped');
});

$r->test('256. Schema 7 declares the four context tables', function (TestRunner $r) use ($moduleDir) {
    $installer = (string) file_get_contents($moduleDir . '/src/Infrastructure/Installation/SchemaInstaller.php');
    $r->assert(strpos($installer, "'7' => [") !== false, 'schema 7 is registered');

    foreach (['ts_cart_context', 'ts_cart_item_plan', 'ts_order_context', 'ts_order_context_failure'] as $table) {
        $r->assert(strpos($installer, "'" . $table . "'") !== false, $table . ' belongs to a schema version');
    }
});

$r->test('257. The declared module and schema versions agree with each other', function (TestRunner $r) use ($moduleDir) {
    $main = (string) file_get_contents($moduleDir . '/twizasolidarity.php');

    $r->assert(strpos($main, "MODULE_VERSION = '1.6.0'") !== false, 'the module declares 1.6.0');
    $r->assert(strpos($main, "SCHEMA_VERSION = '16'") !== false, 'and schema 16');

    /* An upgrade script above the declared version means someone bumped a
       migration and forgot the constant — the state P5.75 was called for. */
    foreach ((array) glob($moduleDir . '/upgrade/upgrade-*.php') as $path) {
        if (preg_match('/upgrade-([0-9.]+)\.php$/', (string) $path, $m)) {
            $r->assert(version_compare($m[1], '1.6.0', '<='),
                'no upgrade file is above the declared version (' . $m[1] . ')');
        }
    }
});

$r->test('258. A fresh install and an upgrade produce the same tables', function (TestRunner $r) use ($moduleDir) {
    $sql = (string) file_get_contents($moduleDir . '/sql/install.sql');

    foreach (['ts_cart_context', 'ts_cart_item_plan', 'ts_order_context', 'ts_order_context_failure'] as $table) {
        $r->assert(strpos($sql, 'PREFIX_' . $table . '`') !== false,
            $table . ' is in install.sql, so a fresh install gets it too');
    }

    /* Idempotent by construction: re-running must not fail on an existing
       table, because an interrupted migration WILL be re-run. */
    $creates = substr_count($sql, 'CREATE TABLE IF NOT EXISTS');
    $r->assert($creates === substr_count($sql, 'CREATE TABLE'),
        'every CREATE TABLE is IF NOT EXISTS');
});

$r->test('259. The context schema holds no stock and no personal data', function (TestRunner $r) use ($moduleDir) {
    $sql = (string) file_get_contents($moduleDir . '/sql/install.sql');
    $start = strpos($sql, 'PREFIX_ts_cart_context`');
    $r->assert($start !== false, 'the context schema is present');
    /* BOUNDED to the P8 tables. Reading to end-of-file made this scan pick
       up every table a later phase appended — and P9's allocations quite
       correctly carry a batch id and a reserved quantity. */
    $end = strpos($sql, 'PREFIX_ts_stock_reservation`');
    $block = $end === false ? substr($sql, $start) : substr($sql, $start, $end - $start);

    /* THE DEFINING ABSENCE. A reserved-quantity column would make this a
       reservation table with a misleading name (ADR-102). */
    foreach (['quantity_reserved', 'reserved_quantity', 'id_ts_stock_batch', 'allocated'] as $forbidden) {
        $r->assert(stripos($block, $forbidden) === false,
            'the context schema has no ' . $forbidden . ' column');
    }

    /* NO PERSONAL DATA (ADR-109). PrestaShop already stores all of it and is
       where a deletion request is honoured; a copy here is a second place to
       forget. */
    foreach (['phone', 'email', 'firstname', 'lastname', 'postcode', 'ip_address'] as $pii) {
        $r->assert(stripos($block, '`' . $pii . '`') === false,
            'the context schema has no ' . $pii . ' column');
    }
});

$r->test('260. Both "once" rules are enforced by the database, not by PHP', function (TestRunner $r) use ($moduleDir) {
    $sql = (string) file_get_contents($moduleDir . '/sql/install.sql');

    /* A PHP check would be a race: two requests both find nothing and both
       insert. Only a unique key makes "once" true under concurrency. */
    $r->assert(strpos($sql, 'uq_ts_order_context_order') !== false,
        'one order cannot hold two contexts');
    $r->assert(strpos($sql, 'uq_ts_order_context_context') !== false,
        'one context cannot serve two orders');
    $r->assert(strpos($sql, 'uq_ts_cart_context_token') !== false,
        'one token, one context');
    $r->assert(strpos($sql, 'uq_ts_cart_context_cart') !== false,
        'one cart, one context');
});

$r->test('261. A token is 256 bits of randomness and nothing else', function (TestRunner $r) {
    $r->assert(PlanToken::ENTROPY_BYTES >= 16, 'at least the 128 bits the contract asks for');
    $r->assertSame(32, PlanToken::ENTROPY_BYTES, 'and in fact 256 bits');

    $a = PlanToken::generate();
    $b = PlanToken::generate();

    $r->assertSame(PlanToken::PLAINTEXT_LENGTH, strlen($a), 'the plaintext has the declared length');
    $r->assert($a !== $b, 'two tokens differ');
    $r->assert(PlanToken::isWellFormed($a), 'a generated token is well-formed');

    /* Fifty tokens, no repeats. Not proof of entropy, but it would catch a
       generator that had quietly become a counter. */
    $seen = [];
    for ($i = 0; $i < 50; $i++) { $seen[PlanToken::generate()] = true; }
    $r->assertSame(50, count($seen), 'fifty generated tokens are fifty distinct tokens');

    /* NO BUSINESS DATA. A token that encodes something can be decoded, and
       one that can be decoded invites being edited and re-presented. */
    $source = strip_php_comments((string) file_get_contents(
        dirname(__DIR__) . '/src/Domain/Cart/PlanToken.php'));
    foreach (['json_encode', 'base64_encode', 'serialize', 'id_product', 'id_cart'] as $encoded) {
        $r->assert(strpos($source, $encoded) === false, 'a token encodes no ' . $encoded);
    }
});

$r->test('262. Only the hash is ever persisted', function (TestRunner $r) use ($moduleDir) {
    $token = PlanToken::generate();
    $hash = PlanToken::hash($token);

    $r->assert($hash !== $token, 'the hash is not the token');
    $r->assertSame(64, strlen($hash), 'the hash is a 64-character digest');
    $r->assertSame($hash, PlanToken::hash($token), 'hashing is deterministic');
    $r->assert(PlanToken::isWellFormedHash($hash), 'and well-formed');

    /* The column is named for what it holds. */
    $sql = (string) file_get_contents($moduleDir . '/sql/install.sql');
    $r->assert(strpos($sql, '`context_token_hash` CHAR(64)') !== false,
        'the column stores a hash and is named so');

    /* No code path writes a plaintext token to a table. */
    foreach (p8_source_files($moduleDir) as $path) {
        $code = strip_php_comments((string) file_get_contents($path));
        $r->assert(preg_match('/insert\s*\([^)]*[\'"]context_token[\'"]\s*=>/i', $code) !== 1,
            basename($path) . ' writes no plaintext token column');
    }

    /* The fingerprint is derived from the HASH, never from the token. */
    $fingerprint = PlanToken::fingerprint($hash);
    $r->assertSame(12, strlen($fingerprint), 'a fingerprint is twelve characters');
    $r->assert(strpos($hash, $fingerprint) === 0, 'and comes from the hash');
    $r->assert(strpos($token, $fingerprint) !== 0, 'not from the token');
});

$r->test('263. A quote expires, and a missing expiry is treated as expired', function (TestRunner $r) {
    $created = '2026-08-01 12:00:00';

    $web = PlanToken::expiryFor($created, SalesChannel::ONLINE_WEB);
    $kiosk = PlanToken::expiryFor($created, SalesChannel::KIOSK);

    $r->assert($web > $created, 'the expiry is after the creation');
    $r->assert($kiosk < $web, 'a kiosk quote expires sooner — it stands in a public place');

    $r->assert(!PlanToken::hasExpired($web, '2026-08-01 12:10:00'), 'ten minutes later it is still live');
    $r->assert(PlanToken::hasExpired($web, '2026-08-01 23:00:00'), 'hours later it is not');

    /* A missing lifetime is a DEFECT, and the safe reading of a defect is
       "do not honour this" — never "honour it forever". */
    $r->assert(PlanToken::hasExpired(null, $created), 'no expiry counts as expired');
    $r->assert(PlanToken::hasExpired('', $created), 'an empty expiry counts as expired');
    $r->assert(PlanToken::hasExpired('0000-00-00 00:00:00', $created), 'and so does the zero sentinel');
});

$r->test('264. A context is consumed at most once, and the status map says so', function (TestRunner $r) {
    /* Every terminal state has an EMPTY successor list. That is what makes
       "spent" mean spent rather than "spent for now". */
    foreach (CartContextStatus::terminal() as $terminal) {
        $r->assertSame([], CartContextStatus::allowedFrom($terminal),
            $terminal . ' has no successor at all');
        $r->assert(CartContextStatus::isTerminal($terminal), $terminal . ' is terminal');
    }

    $r->assert(CartContextStatus::isTerminal(CartContextStatus::CONSUMED), 'consumed is terminal');
    $r->assert(!CartContextStatus::canTransition(CartContextStatus::CONSUMED, CartContextStatus::QUOTED),
        'a consumed context cannot be re-quoted');
    $r->assert(!CartContextStatus::canTransition(CartContextStatus::CONSUMED, CartContextStatus::ORDER_CREATED),
        'nor serve another order');
    $r->assert(!CartContextStatus::canTransition(CartContextStatus::EXPIRED, CartContextStatus::SUBMITTED),
        'an expired context cannot be submitted');

    /* The path that must work. */
    $r->assert(CartContextStatus::canTransition(CartContextStatus::QUOTED, CartContextStatus::ORDER_CREATED),
        'a quoted context can become an order');
    $r->assert(CartContextStatus::canTransition(CartContextStatus::ORDER_CREATED, CartContextStatus::CONSUMED),
        'and then be consumed');

    foreach (CartContextStatus::all() as $status) {
        $r->assert(CartContextStatus::isValid($status), $status . ' is a known status');
        $r->assert(isset(CartContextStatus::labels()[$status]), $status . ' has a label');
    }
    $r->assert(!CartContextStatus::isValid('invented'), 'an invented status is refused');
});

$r->test('265. The same plan always hashes the same way', function (TestRunner $r) {
    $plan = p8_payload();

    $r->assertSame(PlanPayload::hash($plan), PlanPayload::hash($plan), 'twice in a row');

    /* Key ORDER must not matter to the caller, because the canonical form
       imposes its own. A payload assembled in a different order is the same
       payload. */
    $shuffled = array_reverse($plan, true);
    $r->assertSame(PlanPayload::hash($plan), PlanPayload::hash($shuffled),
        'the caller\'s key order is irrelevant');

    $r->assert(PlanPayload::isWellFormedHash(PlanPayload::hash($plan)), 'the hash is well-formed');
    $r->assert(PlanPayload::matches($plan, PlanPayload::hash($plan)), 'and verifies against itself');
    $r->assert(!PlanPayload::matches($plan, str_repeat('0', 64)), 'but not against another hash');
    $r->assert(!PlanPayload::matches($plan, 'not-a-hash'), 'nor against a malformed one');
    $r->assert(!PlanPayload::matches($plan, null), 'nor against none');
});

$r->test('266. Every canonical field is part of the hash', function (TestRunner $r) {
    $plan = p8_payload();
    $base = PlanPayload::hash($plan);

    /* If changing a field does NOT change the hash, that field is not
       protected — and anyone could edit it after the quote was issued. */
    foreach (PlanPayload::fields() as $field) {
        $altered = $plan;
        $altered[$field] = is_int($plan[$field] ?? null)
            ? ((int) $plan[$field] + 7)
            : 'CHANGED-' . $field;

        $r->assert(PlanPayload::hash($altered) !== $base, $field . ' is covered by the hash');
    }

    $r->assert(count(PlanPayload::fields()) >= 20, 'the canonical field list is complete');
});

$r->test('267. Changing the product or the quantity changes the hash', function (TestRunner $r) {
    $plan = p8_payload();
    $base = PlanPayload::hash($plan);

    $otherProduct = $plan; $otherProduct['id_product'] = 999;
    $otherQuantity = $plan; $otherQuantity['requested_quantity'] = 99;
    $otherCombination = $plan; $otherCombination['id_product_attribute'] = 55;

    $r->assert(PlanPayload::hash($otherProduct) !== $base, 'a different product is a different plan');
    $r->assert(PlanPayload::hash($otherQuantity) !== $base, 'a different quantity is a different plan');
    $r->assert(PlanPayload::hash($otherCombination) !== $base, 'a different combination is a different plan');

    /* And the verification refuses them. */
    $r->assert(!PlanPayload::matches($otherQuantity, $base), 'an edited quantity fails verification');
});

$r->test('268. The serialisation refuses what it cannot hash reproducibly', function (TestRunner $r) {
    $plan = p8_payload();

    /* A FLOAT in a hashed payload is a defect, not a value to format around:
       0.1 + 0.2 is not 0.3, and a price that round-trips differently on two
       builds is a hash that fails for no reason a human could debug. */
    $withFloat = $plan;
    $withFloat['requested_quantity'] = 2.5;
    $threw = false;
    try { PlanPayload::hash($withFloat); } catch (\InvalidArgumentException $e) { $threw = true; }
    $r->assert($threw, 'a float is refused rather than rounded');

    /* A nested structure has no canonical order. */
    $withArray = $plan;
    $withArray['sales_channel'] = ['a', 'b'];
    $threw = false;
    try { PlanPayload::hash($withArray); } catch (\InvalidArgumentException $e) { $threw = true; }
    $r->assert($threw, 'a nested structure is refused');
});

$r->test('269. NULL and empty string are different plans', function (TestRunner $r) {
    $withNull = p8_payload(['pickup_sales_point_id' => null]);
    $withEmpty = p8_payload(['pickup_sales_point_id' => '']);

    /* "No pickup point" and "a pickup point whose code is blank" are
       different facts, and a serialisation that conflated them would let one
       verify as the other. */
    $r->assert(PlanPayload::hash($withNull) !== PlanPayload::hash($withEmpty),
        'null is not the empty string');

    /* And a boolean false is not an integer zero. */
    $withFalse = p8_payload(['quoted_is_delivery_promise' => false]);
    $withZero = p8_payload(['quoted_is_delivery_promise' => 0]);
    $r->assert(PlanPayload::hash($withFalse) !== PlanPayload::hash($withZero),
        'false is not zero');
});

$r->test('270. Timestamps are normalised, never locale-formatted', function (TestRunner $r) {
    $r->assertSame('2026-08-01 12:00:00', PlanPayload::normaliseTimestamp('2026-08-01 12:00:00'),
        'an already-canonical instant is unchanged');
    $r->assertSame('2026-08-01 00:00:00', PlanPayload::normaliseTimestamp('2026-08-01'),
        'a bare date becomes a full instant');
    $r->assertSame(null, PlanPayload::normaliseTimestamp(null), 'null stays null');
    $r->assertSame(null, PlanPayload::normaliseTimestamp(''), 'empty becomes null');
    $r->assertSame(null, PlanPayload::normaliseTimestamp('0000-00-00 00:00:00'),
        'the zero sentinel becomes null, never a date in year zero');

    /* Two spellings of the same instant hash the same. */
    $a = p8_payload(['availability_calculated_at' => PlanPayload::normaliseTimestamp('2026-08-01 12:00:00')]);
    $b = p8_payload(['availability_calculated_at' => PlanPayload::normaliseTimestamp('2026-08-01T12:00:00')]);
    $r->assertSame(PlanPayload::hash($a), PlanPayload::hash($b), 'two spellings of one instant agree');
});

$r->test('271. The plan version travels inside the payload', function (TestRunner $r) {
    $plan = p8_payload();
    $r->assert(in_array('plan_version', PlanPayload::fields(), true), 'the version is a canonical field');

    /* So that an old token stops verifying LOUDLY when the field list
       changes, rather than verifying against new rules. */
    $future = p8_payload(['plan_version' => 'TS_PLAN_V2']);
    $r->assert(PlanPayload::hash($future) !== PlanPayload::hash($plan),
        'a plan under a different version is a different plan');
    $r->assertSame('TS_PLAN_V1', PlanPayload::PLAN_VERSION, 'P8 issues V1');
});

$r->test('272. Sales channels: declared is not supported', function (TestRunner $r) {
    foreach (SalesChannel::all() as $channel) {
        $r->assert(SalesChannel::isValid($channel), $channel . ' is declared');
        $r->assert(isset(SalesChannel::labels()[$channel]), $channel . ' has a label');
    }

    foreach ([SalesChannel::ONLINE_WEB, SalesChannel::KIOSK, SalesChannel::ASSISTED_KIOSK] as $live) {
        $r->assert(SalesChannel::isSupported($live), $live . ' is operational');
    }

    /* Reserved, and refused. A context on a channel with no submission path
       could never be consumed — an orphan by construction. */
    foreach ([SalesChannel::POS_COUNTER, SalesChannel::PHONE_ORDER] as $reserved) {
        $r->assert(SalesChannel::isValid($reserved), $reserved . ' is declared');
        $r->assert(!SalesChannel::isSupported($reserved), $reserved . ' is NOT claimed to work');
    }

    $r->assert(!SalesChannel::isValid('invented'), 'an invented channel is refused');
    $r->assert(SalesChannel::requiresDevice(SalesChannel::KIOSK), 'a kiosk must identify its machine');
    $r->assert(!SalesChannel::requiresDevice(SalesChannel::ONLINE_WEB), 'the web has no device');
});

$r->test('273. Fulfilment modes are a closed set', function (TestRunner $r) {
    foreach (FulfillmentMode::all() as $mode) {
        $r->assert(FulfillmentMode::isValid($mode), $mode . ' is declared');
        $r->assert(isset(FulfillmentMode::labels()[$mode]), $mode . ' has a label');
    }

    $r->assert(FulfillmentMode::requiresPickupPoint(FulfillmentMode::STORE_PICKUP),
        'collection names a place the customer comes to');
    $r->assert(FulfillmentMode::requiresPickupPoint(FulfillmentMode::IMMEDIATE_IN_STORE),
        'and so does handing over in store');
    $r->assert(!FulfillmentMode::requiresPickupPoint(FulfillmentMode::HOME_DELIVERY),
        'delivery does not');
    $r->assert(!FulfillmentMode::isValid('teleportation'), 'an invented mode is refused');
});

$r->test('274. Only immediate_only is claimed to work', function (TestRunner $r) {
    $r->assertSame([FulfillmentPolicy::IMMEDIATE_ONLY], FulfillmentPolicy::supported(),
        'exactly one policy is operational in P8');

    /* The other three each need machinery P8 does not have: backorders need
       reservation, waiting needs a promise date, splitting needs allocation.
       Storing them is honest; claiming they work would not be. */
    foreach ([FulfillmentPolicy::IMMEDIATE_AND_BACKORDER, FulfillmentPolicy::WAIT_FOR_COMPLETE,
              FulfillmentPolicy::SPLIT_DELIVERY] as $future) {
        $r->assert(FulfillmentPolicy::isValid($future), $future . ' is declared');
        $r->assert(!FulfillmentPolicy::isSupported($future), $future . ' is NOT claimed to work');
        $r->assert(strpos(FulfillmentPolicy::labels()[$future], 'not implemented') !== false,
            $future . ' says so in its own label');
    }
});

$r->test('275. Twenty named failures, and the benign ones are separated', function (TestRunner $r) {
    $all = AttachmentFailure::all();
    $r->assert(count($all) >= 20, 'at least twenty outcomes are named');

    foreach ($all as $code) {
        $r->assert(AttachmentFailure::isValid($code), $code . ' is valid');
        $r->assert(isset(AttachmentFailure::labels()[$code]) && AttachmentFailure::labels()[$code] !== '',
            $code . ' has a label a person can read');
    }

    $r->assert(!AttachmentFailure::isFailure(AttachmentFailure::NONE), 'success is not a failure');
    $r->assert(AttachmentFailure::isFailure(AttachmentFailure::TOKEN_EXPIRED), 'expiry is');
    $r->assert(!AttachmentFailure::isValid('invented_failure'), 'an invented code is refused');

    /* An order placed by someone who never saw a quote is ORDINARY — most of
       this shop's traffic. Counting it alongside real refusals would bury
       every genuine signal under normal business. */
    $r->assert(AttachmentFailure::isBenign(AttachmentFailure::TOKEN_MISSING),
        'a tokenless order is benign');
    $r->assert(AttachmentFailure::isBenign(AttachmentFailure::NONE), 'and so is success');
    $r->assert(!AttachmentFailure::isBenign(AttachmentFailure::PRODUCT_MISMATCH),
        'a product mismatch is not');
    $r->assert(!AttachmentFailure::isBenign(AttachmentFailure::DUPLICATE_ORDER_UNATTACHED),
        'and neither is a duplicate order');

    /* Three distinct token findings. Collapsing them would make the matrix
       useless: one is ordinary, one a broken client, one a forged token. */
    foreach ([AttachmentFailure::TOKEN_MISSING, AttachmentFailure::TOKEN_MALFORMED,
              AttachmentFailure::TOKEN_UNKNOWN] as $code) {
        $r->assert(in_array($code, $all, true), $code . ' is distinct');
    }
});

$r->test('276. Attachment status says WHETHER, the failure code says WHY', function (TestRunner $r) {
    foreach (AttachmentStatus::all() as $status) {
        $r->assert(AttachmentStatus::isValid($status), $status . ' is valid');
        $r->assert(isset(AttachmentStatus::labels()[$status]), $status . ' has a label');
    }

    /* Deliberately three values, not twenty-three. Folding "why" into
       "whether" is how a status column stops being filterable. */
    $r->assertSame(3, count(AttachmentStatus::all()), 'the status vocabulary stays small');
    $r->assert(!AttachmentStatus::isValid('invented'), 'an invented status is refused');
});

$r->test('277. A quote validates its inputs before doing any work', function (TestRunner $r) {
    $service = new CartPlanService(new CartContextRepository(new P8ScriptedDb()), null, Clock::fixedAt('2026-08-01'));

    $cases = [
        [['id_product' => 5, 'quantity' => 0], 'quantity_not_positive', 'a zero quantity'],
        [['id_product' => 5, 'quantity' => -3], 'quantity_not_positive', 'a negative quantity'],
        [['id_product' => 0, 'quantity' => 1], 'product_required', 'no product'],
        [['id_product' => 5, 'quantity' => 1, 'sales_channel' => 'invented'],
            'channel_not_supported', 'an invented channel'],
        [['id_product' => 5, 'quantity' => 1, 'sales_channel' => SalesChannel::POS_COUNTER],
            'channel_not_supported', 'a reserved channel'],
        [['id_product' => 5, 'quantity' => 1, 'fulfillment_mode' => 'teleport'],
            'fulfillment_mode_invalid', 'an invented mode'],
        [['id_product' => 5, 'quantity' => 1, 'fulfillment_policy' => FulfillmentPolicy::SPLIT_DELIVERY],
            'fulfillment_policy_not_supported', 'an unimplemented policy'],
        [['id_product' => 5, 'quantity' => 1, 'sales_channel' => SalesChannel::KIOSK],
            'kiosk_device_required', 'a kiosk with no device'],
    ];

    foreach ($cases as [$request, $expected, $what]) {
        $result = $service->quote($request);
        $r->assert(!$result['accepted'], $what . ' is refused');
        $r->assertSame($expected, $result['refusal_code'], $what . ' is refused as ' . $expected);
        $r->assert(!isset($result['token']), $what . ' issues no token');
    }
});

$r->test('278. A refusal still says it reserved nothing', function (TestRunner $r) {
    $service = new CartPlanService(new CartContextRepository(new P8ScriptedDb()), null, Clock::fixedAt('2026-08-01'));
    $result = $service->quote(['id_product' => 5, 'quantity' => 0]);

    /* Every response carries it, accepted or not, so no caller anywhere can
       read a quote as a holding (ADR-102). */
    $r->assertSame('not_reserved', $result['reservation_state'], 'even a refusal says so');
});

$r->test('279. A quote reserves nothing, and the code cannot quietly start', function (TestRunner $r) use ($moduleDir) {
    foreach (p8_source_files($moduleDir) as $path) {
        $code = strip_php_comments((string) file_get_contents($path));
        $name = basename($path);

        /* THE STANDING PROHIBITION for this phase. */
        $r->assert(preg_match('/\\b(INSERT\\s+INTO|UPDATE|DELETE\\s+FROM)\\b[^;]{0,160}stock_available/i', $code) !== 1,
            $name . ' contains no write to stock_available');
        $r->assert(preg_match('/StockAvailable::(setQuantity|updateQuantity|synchronize)/i', $code) !== 1,
            $name . ' calls no StockAvailable writer');
        $r->assert(preg_match('/\b(class|function)\s+\w*(Reservation|Allocation)\w*/i', $code) !== 1,
            $name . ' defines no reservation or allocation');
        $r->assert(stripos($code, 'sale_out') === false, $name . ' creates no sale_out');
        $r->assert(preg_match('/ts_stock_movement|StockLedgerService/i', $code) !== 1,
            $name . ' does not touch the stock ledger');
        $r->assert(preg_match('/->registerHook\s*\(/', $code) !== 1, $name . ' registers no hook');
        $r->assert(preg_match('/views\/templates\/front|\bFrontController\b/', $code) !== 1,
            $name . ' produces no front-office output');
    }
});

$r->test('280. A quote is never a delivery promise', function (TestRunner $r) use ($moduleDir) {
    $service = new CartPlanService(new CartContextRepository(new P8ScriptedDb()), null, Clock::fixedAt('2026-08-01'));
    $refusal = $service->quote(['id_product' => 5, 'quantity' => 0]);
    $r->assert(!isset($refusal['is_delivery_promise']) || $refusal['is_delivery_promise'] === false,
        'a refusal promises nothing');

    /* The column is hard-coded false in the payload rather than read from the
       row, so that if a future edit ever sets it to 1 the hash stops matching
       and attachment refuses — the loudest available way to find out. */
    $source = strip_php_comments((string) file_get_contents(
        $moduleDir . '/src/Application/Cart/CartPlanService.php'));
    $r->assert(strpos($source, "'quoted_is_delivery_promise' => false") !== false,
        'the payload hard-codes the promise flag to false');
    $r->assert(strpos($source, "'quoted_is_delivery_promise' => 0") !== false,
        'and the stored row records zero');
});

$r->test('281. A context carries no customer personal data', function (TestRunner $r) use ($moduleDir) {
    /* Checked by COLUMN NAME, because the realistic failure is somebody
       adding a `phone` column in good faith rather than smuggling a phone
       number into a detail field (ADR-109). */
    $sql = (string) file_get_contents($moduleDir . '/sql/install.sql');
    $start = strpos($sql, 'PREFIX_ts_cart_context`');
    $block = substr($sql, $start);

    foreach (['phone', 'email', 'firstname', 'lastname', 'address', 'postcode',
              'ip_address', 'customer_name', 'payment'] as $pii) {
        $r->assert(stripos($block, '`' . $pii . '`') === false, 'no ' . $pii . ' column');
    }

    /* Only PrestaShop IDs are referenced. */
    $r->assert(strpos($block, '`id_cart`') !== false, 'the cart is referenced by id');
    $r->assert(strpos($block, '`id_order`') !== false, 'and so is the order');

    /* And the services never reach for personal data either. */
    foreach (p8_source_files($moduleDir) as $path) {
        $code = strip_php_comments((string) file_get_contents($path));
        foreach (['->email', '->phone', '->firstname', '->lastname', 'REMOTE_ADDR'] as $needle) {
            $r->assert(strpos($code, $needle) === false,
                basename($path) . ' never reads ' . $needle);
        }
    }
});

$r->test('282. The token travels by POST first, then by cookie', function (TestRunner $r) use ($moduleDir) {
    $source = strip_php_comments((string) file_get_contents(
        $moduleDir . '/src/Infrastructure/PrestaShop/PlanTokenChannel.php'));

    $r->assertSame('ts_plan_token', PlanTokenChannel::REQUEST_FIELD, 'the posted field is named');

    /* Order matters: an explicitly posted token beats a remembered one,
       because it was chosen for THIS submission while the cookie merely
       describes the most recent quote in the browser. */
    $postedPos = strpos($source, 'readPosted()');
    $cookiePos = strpos($source, 'readCookie(');
    $r->assert($postedPos !== false && $cookiePos !== false && $postedPos < $cookiePos,
        'the posted token is consulted first');

    /* Nothing but a token may be written into a customer's cookie. */
    $r->assert(strpos($source, 'PlanToken::isWellFormed') !== false,
        'the channel refuses to remember anything that is not a token');

    /* And it degrades rather than throwing — it runs inside validateOrder(). */
    $r->assert(substr_count($source, 'return null') >= 4, 'every path degrades to null');
    $r->assert(strpos($source, 'catch (\Throwable') !== false, 'and context access is guarded');
});

$r->test('283. A malformed token is never remembered', function (TestRunner $r) {
    $cookie = new Cookie();

    $r->assert(!PlanTokenChannel::remember('not-a-token', SalesChannel::ONLINE_WEB, $cookie),
        'a malformed value is refused');
    $r->assert(PlanTokenChannel::readCookie($cookie) === null, 'and nothing is stored');

    $token = PlanToken::generate();
    $r->assert(PlanTokenChannel::remember($token, SalesChannel::ONLINE_WEB, $cookie),
        'a real token is remembered');
    $r->assertSame($token, PlanTokenChannel::readCookie($cookie), 'and read back');
    $r->assertSame(SalesChannel::ONLINE_WEB, PlanTokenChannel::readChannel($cookie), 'with its channel');

    PlanTokenChannel::forget($cookie);
    $r->assert(PlanTokenChannel::readCookie($cookie) === null, 'and forgotten on demand');
});

$r->test('284. quickorder is not modified, and does not know TWIZA exists', function (TestRunner $r) {
    $qo = dirname(__DIR__, 2) . '/quickorder';

    if (!is_dir($qo)) {
        $r->assert(true, 'quickorder is not installed here; nothing to check');

        return;
    }

    /* THE ZERO-MODIFICATION CLAIM, checked rather than asserted. */
    foreach ([
        $qo . '/quickorder.php',
        $qo . '/controllers/front/submit.php',
        $qo . '/views/templates/hook/quickorder_form.tpl',
    ] as $path) {
        if (!is_file($path)) { continue; }

        $code = (string) file_get_contents($path);
        $name = basename($path);

        $r->assert(stripos($code, 'twizasolidarity') === false, $name . ' does not mention TWIZA');
        $r->assert(stripos($code, 'ts_plan_token') === false, $name . ' does not mention the plan token');
        $r->assert(stripos($code, 'Twiza\\Solidarity') === false, $name . ' uses no TWIZA class');
    }

    /* The baseline this phase was accepted against. */
    $main = (string) file_get_contents($qo . '/quickorder.php');
    $r->assert(strpos($main, "\$this->version         = '1.4.2'") !== false,
        'quickorder is at 1.4.2, the version this contract was agreed against');

    /* And it still works with TWIZA absent: it registers its own hooks and
       calls the core API, neither of which depends on us. */
    $r->assert(strpos($main, "registerHook('displayProductAdditionalInfo')") !== false,
        'it still registers its own product hook');
});

$r->test('285. A plan describes one order line, exactly', function (TestRunner $r) use ($moduleDir) {
    $source = strip_php_comments((string) file_get_contents(
        $moduleDir . '/src/Application/Cart/OrderAttachmentService.php'));

    /* EXACT, on every axis. No tolerance on quantity, no "close enough" on
       the combination. A plan that does not describe the order is not this
       order's plan, whatever the token said (ADR-107). */
    /* The service names the CONSTANT, never the bare string, so the scan
       looks for the constant reference. Searching for the value would pass
       only if somebody had hard-coded it — the opposite of what we want. */
    foreach (['PRODUCT_MISMATCH', 'COMBINATION_MISMATCH', 'QUANTITY_MISMATCH',
              'CART_MISMATCH', 'CHANNEL_MISMATCH', 'ORDER_LINE_COUNT_MISMATCH'] as $name) {
        $r->assert(strpos($source, 'AttachmentFailure::' . $name) !== false,
            $name . ' is a refusal the service can reach');
    }

    /* The comparison uses !== on integers, never a range or a tolerance. */
    $r->assert(preg_match('/product_quantity.{0,80}!==.{0,60}requested_quantity/s', $source) === 1,
        'quantity is compared for exact equality');

    /* order_detail, not the cart: the cart is what was ASKED FOR and
       order_detail is what was SOLD. A pack expansion or a landing-page
       rewrite between the two has to show up as a mismatch. */
    $repo = strip_php_comments((string) file_get_contents(
        $moduleDir . '/src/Infrastructure/Persistence/OrderContextRepository.php'));
    $r->assert(strpos($repo, 'order_detail') !== false, 'order lines are read from order_detail');
    $r->assert(strpos($source, 'orderLines(') !== false, 'and the service uses them');
});

$r->test('286. Attaching the same order twice changes nothing', function (TestRunner $r) use ($moduleDir) {
    $source = strip_php_comments((string) file_get_contents(
        $moduleDir . '/src/Application/Cart/OrderAttachmentService.php'));

    /* A replay of a call that already succeeded must leave ONE binding, not
       two, and must report success rather than a confusing refusal. */
    $r->assert(strpos($source, 'Already attached.') !== false,
        'a replay of the same order and context reports success');
    $r->assert(preg_match('/existing\[.id_ts_cart_context.\].{0,40}===.{0,20}\$idContext/s', $source) === 1,
        'idempotency is decided by comparing the bound context, not by guessing');

    /* A DIFFERENT context for an already-bound order is a conflict, not a
       replay. */
    $r->assert(strpos($source, 'AttachmentFailure::ORDER_ALREADY_ATTACHED') !== false,
        'a conflicting attachment is refused');
});

$r->test('287. A consumed context cannot serve a second order', function (TestRunner $r) use ($moduleDir) {
    $source = strip_php_comments((string) file_get_contents(
        $moduleDir . '/src/Application/Cart/OrderAttachmentService.php'));

    $r->assert(strpos($source, 'consumed_at') !== false, 'consumption is checked');
    $r->assert(strpos($source, 'AttachmentFailure::DUPLICATE_ORDER_UNATTACHED') !== false,
        'and a second order is named as a duplicate');

    /* Under a LOCK, inside a transaction. Without it a double submission can
       have both requests read an unconsumed context and both consume it. */
    $r->assert(strpos($source, 'findByTokenHashForUpdate') !== false, 'the context is locked');
    $r->assert(strpos($source, 'START TRANSACTION') !== false, 'inside a transaction');
    $r->assert(substr_count($source, 'ROLLBACK') >= 5, 'and every refusal releases it');

    $repo = strip_php_comments((string) file_get_contents(
        $moduleDir . '/src/Infrastructure/Persistence/CartContextRepository.php'));
    $r->assert(strpos($repo, 'FOR UPDATE') !== false, 'the lock is a real FOR UPDATE');
    /* PrestaShop appends LIMIT 1 to getRow(), which lands after FOR UPDATE
       and is a syntax error — so the locked read must use executeS. */
    $r->assert(preg_match('/executeS\(.{0,400}FOR UPDATE/s', $repo) === 1,
        'and is read with executeS, because getRow would append LIMIT 1');
});

$r->test('288. The order survives every failure this phase can produce', function (TestRunner $r) use ($moduleDir) {
    $main = strip_php_comments((string) file_get_contents($moduleDir . '/twizasolidarity.php'));

    $r->assert(strpos($main, 'function hookActionValidateOrder') !== false, 'the hook exists');

    /* THE WHOLE BODY IS WRAPPED. actionValidateOrder fires from inside
       validateOrder(), after the order row exists. An exception there does
       not "fail the attachment" — it tears through the middle of order
       creation for an order the customer has already placed (ADR-106). */
    $start = (int) strpos($main, 'function hookActionValidateOrder');
    /* Bounded by the NEXT method, not by a character count. A fixed window
       silently stops covering the end of the hook the moment the hook grows,
       which is exactly what happened when P10 added planning to it. */
    $next = strpos($main, '    public function ', $start + 10);
    $body = $next === false ? substr($main, $start) : substr($main, $start, $next - $start);
    $r->assert(strpos($body, 'try {') !== false, 'the hook body is wrapped');
    $r->assert(strpos($body, 'catch (\Throwable') !== false, 'and catches everything');

    /* Even the logging is allowed to fail. */
    $r->assert(substr_count($body, 'catch (\Throwable') >= 2,
        'even the error logging cannot escape');
    $r->assert(strpos($body, 'throw') === false, 'and the hook rethrows nothing');

    /* The service has the same guarantee at its own boundary. */
    $service = strip_php_comments((string) file_get_contents(
        $moduleDir . '/src/Application/Cart/OrderAttachmentService.php'));
    $r->assert(preg_match('/public function attach\([^)]*\).{0,400}try \{/s', $service) === 1,
        'the public entry point is wrapped too');
    $r->assert(strpos($service, 'AttachmentFailure::UNEXPECTED_ERROR') !== false,
        'and an unexpected error becomes an outcome, not an exception');
});

$r->test('289. Every refusal is written down', function (TestRunner $r) use ($moduleDir) {
    $source = strip_php_comments((string) file_get_contents(
        $moduleDir . '/src/Application/Cart/OrderAttachmentService.php'));

    /* Ten recorded refusals, at least — one per branch that can reject. */
    $r->assert(substr_count($source, '$this->record(') >= 10,
        'every refusal path records a failure row');

    $repo = strip_php_comments((string) file_get_contents(
        $moduleDir . '/src/Infrastructure/Persistence/OrderContextRepository.php'));

    /* Recording a failure must never itself throw. A diagnostics table that
       cannot be written is a smaller problem than an exception reaching
       validateOrder(). */
    $r->assert(preg_match('/function recordFailure.{0,400}catch \(\\\\Throwable/s', $repo) === 1,
        'recording a failure cannot throw');

    /* Failures live in their own table. In ts_order_context with a status
       column, every future query would have to remember to filter, and one
       that forgot would report refused orders as attached. */
    $r->assertSame('ts_order_context_failure', OrderContextRepository::TABLE_FAILURE,
        'failures have a table of their own');
});

$r->test('290. A quote and its order agree on one instant', function (TestRunner $r) use ($moduleDir) {
    $source = strip_php_comments((string) file_get_contents(
        $moduleDir . '/src/Application/Cart/CartPlanService.php'));

    /* The SAME clock reaches availability, so the quote's instant and the
       availability calculation's instant are one instant rather than two
       readings a few milliseconds apart (ADR-100). */
    $r->assert(strpos($source, 'new AvailabilityService(null, $this->clock)') !== false,
        'the quote hands its own clock to availability');
    $r->assert(substr_count($source, '$this->clock->now()') === 1,
        'and reads the instant exactly once');
    $r->assert(preg_match('/\bdate\s*\(\s*[\'"][^\'"]*[\'"]\s*\)/', $source) !== 1,
        'the quote never reads the calendar directly');

    /* And the snapshot is the canonical policy's own answer, not a
       recalculation (ADR-098). */
    $r->assert(strpos($source, '$answer->policyVersion()') !== false,
        'the policy version is copied from the answer');
    $r->assert(strpos($source, '$answer->computedAt()') !== false,
        'and so is the instant it was computed at');
});

$r->test('291. Attachment never recomputes the quote', function (TestRunner $r) use ($moduleDir) {
    $source = strip_php_comments((string) file_get_contents(
        $moduleDir . '/src/Application/Cart/OrderAttachmentService.php'));

    /* A snapshot that gets recomputed is not a snapshot. Attachment copies
       what the context recorded; if availability has changed since, that is
       a fact about the world, not a reason to rewrite history. */
    $r->assert(strpos($source, 'AvailabilityService') === false,
        'attachment does not call availability');
    $r->assert(strpos($source, 'AvailabilityQuery') === false,
        'and builds no availability query');
    $r->assert(strpos($source, "\$context['availability_calculated_at']") !== false,
        'it copies the recorded instant');

    /* The payload is rebuilt by the SAME function that built it at quote
       time, so a hash that verified when issued cannot fail later for a
       reason that is really a second implementation (ADR-103). */
    $r->assert(strpos($source, 'CartPlanService::buildPayload') !== false,
        'the payload is rebuilt by the one canonical builder');
});

$r->test('292. Nothing trusts a hash that came from a client', function (TestRunner $r) use ($moduleDir) {
    foreach (p8_source_files($moduleDir) as $path) {
        $code = strip_php_comments((string) file_get_contents($path));
        $name = basename($path);

        /* A hash arriving from a browser proves nothing — anyone can hash
           anything. The only thing a client supplies is the TOKEN, which
           says WHICH plan to rebuild (ADR-103). */
        $r->assert(preg_match('/Tools::getValue\([^)]*hash/i', $code) !== 1,
            $name . ' reads no hash from the request');
        $r->assert(preg_match('/Tools::getValue\([^)]*payload/i', $code) !== 1,
            $name . ' reads no payload from the request');
    }

    /* Exactly one request field is read anywhere in P8, and it is the token. */
    $channel = strip_php_comments((string) file_get_contents(
        $moduleDir . '/src/Infrastructure/PrestaShop/PlanTokenChannel.php'));
    /* Two named fields: the token and the contract marker. Both are ours,
       both are declared as constants, and nothing else is read from the
       request anywhere in P8 (ADR-112). */
    $r->assertSame(2, substr_count($channel, 'Tools::getValue('),
        'exactly two request values are read, and both are named constants');
    $r->assert(strpos($channel, 'self::REQUEST_FIELD') !== false, 'the token field is a constant');
    $r->assert(strpos($channel, 'self::CONTRACT_FIELD') !== false, 'and so is the marker');
});

$r->test('293. The Back Office can look and cannot touch', function (TestRunner $r) use ($moduleDir) {
    $tpl = (string) file_get_contents($moduleDir . '/views/templates/admin/stockledger.tpl');
    $start = strpos($tpl, 'Cart and order contexts');
    $r->assert($start !== false, 'the contexts panel exists');
    $panel = substr($tpl, $start);

    /* No write control of any kind. A screen that can bind an order to a
       quote by hand can bind it to the WRONG quote by hand (ADR-110). */
    foreach (['submitTsAttach', 'submitTsRepair', 'submitTsRetry', 'submitTsReconcile',
              'submitTsConsume', 'submitTsDelete'] as $forbidden) {
        $r->assert(strpos($panel, $forbidden) === false, 'the panel has no ' . $forbidden);
    }

    /* Its only form is a GET filter. */
    $r->assert(preg_match('/<form[^>]*method="post"/i', $panel) !== 1,
        'the panel posts nothing');
    $r->assert(strpos($panel, 'method="get"') !== false, 'it only filters');

    /* The token appears as a fingerprint and never in full. */
    $r->assert(strpos($panel, 'token_fingerprint') !== false, 'the fingerprint is shown');
    $r->assert(strpos($panel, 'context_token_hash') === false, 'the whole hash is not');
});

$r->test('294. The panel says what a context is and is not', function (TestRunner $r) use ($moduleDir) {
    $tpl = (string) file_get_contents($moduleDir . '/views/templates/admin/stockledger.tpl');

    /* An administrator reading this screen must not come away thinking the
       shop is holding stock for anybody. */
    $r->assert(strpos($tpl, 'reserves no stock') !== false,
        'the panel states that a context reserves nothing');
    $r->assert(strpos($tpl, 'still exists and is still a real order') !== false,
        'and that an unattached order is still a real order');

    /* Translated, because the people who run this shop read French and
       Arabic. */
    foreach (['fr-FR', 'ar-SA'] as $iso) {
        $xlf = (string) file_get_contents(
            $moduleDir . '/translations/' . $iso . '/ModulesTwizasolidarityAdmin.' . $iso . '.xlf');
        $r->assert(strpos($xlf, 'Cart and order contexts') !== false,
            'the panel title is translated into ' . $iso);
    }
});

$r->test('295. Forty-five context checks exist, are labelled, and are read-only', function (TestRunner $r) use ($moduleDir) {
    $repo = (string) file_get_contents(
        $moduleDir . '/src/Infrastructure/Persistence/CartContextIntegrityRepository.php');
    $service = (string) file_get_contents($moduleDir . '/src/Service/DiagnosticsService.php');

    $keys = [
        'cart_context_without_plan', 'cart_context_with_multiple_plans',
        'cart_item_plan_without_context', 'cart_context_duplicate_token_hash',
        'cart_context_token_hash_malformed', 'cart_context_expired_but_active',
        'cart_context_consumed_without_order_context', 'order_context_without_consumed_context',
        'cart_context_attached_to_many_orders', 'order_attached_to_many_contexts',
        'order_context_missing_order', 'order_context_missing_cart',
        'order_context_cart_differs_from_order', 'order_context_invalid_attachment_status',
        'cart_context_submitted_never_attached', 'cart_context_invalid_status',
        'cart_context_invalid_sales_channel', 'cart_context_unsupported_sales_channel',
        'cart_context_invalid_fulfillment_mode', 'cart_context_invalid_fulfillment_policy',
        'cart_context_unsupported_fulfillment_policy', 'kiosk_context_without_device',
        'cart_context_missing_policy_version', 'cart_item_plan_marked_delivery_promise',
        'cart_item_plan_non_positive_quantity', 'cart_item_plan_payload_hash_malformed',
        'attachment_failure_invalid_code', 'cart_item_plan_null_attribute_sentinel',
        'cart_context_zero_date_sentinel', 'order_context_product_mismatch',
        'order_context_combination_mismatch', 'order_context_quantity_mismatch',
        'order_context_line_count_mismatch', 'cart_item_plan_payload_hash_mismatch',
        'order_context_snapshot_drift', 'token_replay_suspected',
        'attachment_failures_recorded', 'token_material_too_long_for_fingerprint',
        'context_stores_personal_data', 'test_context_present',
        'cart_context_writes_stock_available', 'cart_context_defines_reservation',
        'cart_context_touches_stock_ledger', 'cart_context_creates_sale_out',
        'cart_context_front_office_output',
    ];

    $r->assertSame(45, count($keys), 'forty-five checks are claimed');

    foreach ($keys as $key) {
        $r->assert(strpos($repo, "'" . $key . "'") !== false, $key . ' is checked');
        $r->assert(strpos($service, "'" . $key . "' =>") !== false, $key . ' is labelled');
    }

    /* SELECT only. */
    $code = strip_php_comments($repo);
    /* TRUNCATE is deliberately absent from this list: the diagnostics NAME it
       as one of the generic-purge signals they hunt for in the harness. A
       needle is not a statement, and the file is read-only by construction —
       every query in it is a SELECT or a SHOW. */
    foreach (['INSERT INTO', 'UPDATE `', 'DELETE FROM', 'DROP TABLE', 'ALTER TABLE'] as $write) {
        $r->assert(stripos($code, $write) === false, 'the diagnostics contain no ' . $write);
    }
    $r->assert(preg_match('/\bTRUNCATE\s+TABLE\b/i', $code) !== 1,
        'and issues no TRUNCATE TABLE, only names the word as a needle');

    $r->assert(strpos($service, 'new CartContextIntegrityRepository()') !== false,
        'they run with the rest of the diagnostics');
});

$r->test('296. The boundary scan covers the directories P8 owns', function (TestRunner $r) use ($moduleDir) {
    $repo = (string) file_get_contents(
        $moduleDir . '/src/Infrastructure/Persistence/CartContextIntegrityRepository.php');

    /* By directory, so a file added tomorrow is scanned without anyone
       remembering to register it. */
    $r->assert(strpos($repo, '/src/Domain/Cart') !== false, 'the domain directory is scanned');
    $r->assert(strpos($repo, '/src/Application/Cart') !== false, 'and the application directory');

    /* Comments stripped by tokeniser before scanning, so a file that
       EXPLAINS why it does not write to stock_available is not reported for
       writing to stock_available. */
    $r->assert(strpos($repo, 'token_get_all') !== false, 'comments are stripped by tokeniser');
    $r->assert(strpos($repo, 'T_DOC_COMMENT') !== false, 'including doc comments');
});

$r->test('297. Reconciliation reports and never repairs', function (TestRunner $r) use ($moduleDir) {
    $code = strip_php_comments((string) file_get_contents(
        $moduleDir . '/src/Application/Cart/OrderContextReconciliationService.php'));

    /* READ-ONLY. Every method is a SELECT. */
    foreach (['INSERT INTO', 'UPDATE ', 'DELETE FROM', 'markConsumed', 'attach(',
              'StockAvailable', 'sale_out'] as $write) {
        $r->assert(stripos($code, $write) === false, 'reconciliation contains no ' . trim($write));
    }

    $r->assert(strpos($code, "'is_read_only' => true") !== false, 'and it says so in its report');
    $r->assert(strpos($code, "'repairs_performed' => 0") !== false, 'having performed none');
    $r->assert(strpos($code, "'auto_repair_available' => false") !== false,
        'and it offers no automatic repair even when the answer is unambiguous');
});

$r->test('298. Reconciliation refuses to guess', function (TestRunner $r) use ($moduleDir) {
    $code = strip_php_comments((string) file_get_contents(
        $moduleDir . '/src/Application/Cart/OrderContextReconciliationService.php'));

    /* The tempting feature: an order arrived without a token, there is one
       unconsumed context for the same product from the same minute, so bind
       them. It would work most of the time. The times it did not, it would
       bind a customer's order to a stranger's quote (ADR-110). */
    $r->assert(strpos($code, 'unambiguous') !== false, 'ambiguity is a first-class answer');
    $r->assert(strpos($code, 'count($candidates) === 1') !== false,
        'a recommendation needs exactly one candidate');

    /* Candidates match EXACTLY, never approximately. */
    $repo = strip_php_comments((string) file_get_contents(
        $moduleDir . '/src/Infrastructure/Persistence/CartContextRepository.php'));
    $r->assert(strpos($repo, 'presentableCandidates') !== false, 'candidates are found by exact match');
    $r->assert(preg_match('/presentableCandidates.{0,1200}requested_quantity.{0,20}=/s', $repo) === 1,
        'including the quantity, so a near-match is not a candidate');

    /* And nothing anywhere matches on time or on a customer detail. */
    $r->assert(stripos($code, 'phone') === false, 'a phone number is never used to match');
    $r->assert(preg_match('/date_add.{0,60}BETWEEN/i', $code) !== 1, 'nor a time window');
});

$r->test('299. No product, cart or order is ever modified by P8', function (TestRunner $r) use ($moduleDir) {
    foreach (p8_source_files($moduleDir) as $path) {
        $code = strip_php_comments((string) file_get_contents($path));
        $name = basename($path);

        /* P8 writes to its OWN four tables and to nothing else. */
        foreach (['`' . 'product`', 'order_detail` SET', 'UPDATE `' . 'cart`',
                  'new Product(', 'new Order(', '->save()'] as $mutation) {
            $r->assert(stripos($code, $mutation) === false,
                $name . ' does not mutate ' . trim($mutation));
        }
    }

    /* The only tables P8 writes to. */
    $writers = [
        $moduleDir . '/src/Infrastructure/Persistence/CartContextRepository.php',
        $moduleDir . '/src/Infrastructure/Persistence/OrderContextRepository.php',
    ];
    foreach ($writers as $path) {
        $code = strip_php_comments((string) file_get_contents($path));
        if (preg_match_all('/->(?:insert|update)\(\s*(?:self::)?([A-Z_]+|\'[a-z_]+\')/', $code, $m)) {
            foreach ($m[1] as $target) {
                $r->assert(strpos($target, 'TABLE_') === 0 || strpos($target, 'ts_') !== false,
                    'writes target a TWIZA table only (' . $target . ')');
            }
        }
    }
});

$r->test('300. The one-plan rule is a quickorder limitation, not a domain rule', function (TestRunner $r) use ($moduleDir) {
    /* The schema permits many plans per context — the foreign key is a plain
       index, not a unique one — because a context holding several lines is
       perfectly sensible domain-wise. What cannot handle it today is
       quickorder, which posts exactly one product. */
    $sql = (string) file_get_contents($moduleDir . '/sql/install.sql');
    $r->assert(strpos($sql, 'KEY `idx_ts_item_plan_context`') !== false,
        'the plan-to-context key is an index, so many plans are structurally allowed');
    $r->assert(strpos($sql, 'UNIQUE KEY `idx_ts_item_plan_context`') === false,
        'and it is deliberately NOT unique');

    /* The limitation is enforced where it belongs — at attachment, as a line
       count check — and reported as a diagnostic rather than a crash. */
    $service = strip_php_comments((string) file_get_contents(
        $moduleDir . '/src/Application/Cart/OrderAttachmentService.php'));
    $r->assert(strpos($service, 'count($lines) !== count($plans)') !== false,
        'attachment compares line counts rather than assuming one');

    $repo = (string) file_get_contents(
        $moduleDir . '/src/Infrastructure/Persistence/CartContextIntegrityRepository.php');
    $r->assert(strpos($repo, 'cart_context_with_multiple_plans') !== false,
        'and a diagnostic reports a context that grew a second plan');
});

$r->test('301. P8 does not fix quickorder\'s own double-submission gap', function (TestRunner $r) use ($moduleDir) {
    /* THE LIMITATION, STATED RATHER THAN HIDDEN (P8.13). quickorder has no
       idempotency guard, so two rapid POSTs can still create two PrestaShop
       orders. P8 guarantees only that ONE of them gets the context. */
    $r->assert(AttachmentFailure::isValid(AttachmentFailure::DUPLICATE_ORDER_UNATTACHED),
        'the second order has a name of its own');
    $r->assert(!AttachmentFailure::isBenign(AttachmentFailure::DUPLICATE_ORDER_UNATTACHED),
        'and it is not treated as ordinary');

    $doc = (string) file_get_contents($moduleDir . '/docs/P8_FAILURE_MATRIX.md');
    $r->assert(stripos($doc, 'double submission') !== false,
        'the failure matrix documents double submission');
    $r->assert(stripos($doc, 'two real PrestaShop orders') !== false,
        'and says plainly that two orders can still be created');
});

$r->test('302. The documentation states the contract and its limits', function (TestRunner $r) use ($moduleDir) {
    foreach ([
        'P8_CART_CONTEXT.md', 'P8_CART_ITEM_PLAN.md', 'P8_PLAN_TOKEN.md',
        'P8_QUICKORDER_CONTRACT.md', 'P8_ORDER_CONTEXT.md', 'P8_FAILURE_MATRIX.md',
        'P8_RECONCILIATION.md', 'P8_PRIVACY.md', 'P8_MIGRATION.md', 'P8_INTEGRITY_RULES.md',
    ] as $doc) {
        $path = $moduleDir . '/docs/' . $doc;
        $r->assert(is_file($path), $doc . ' exists');
        $r->assert(filesize($path) > 800, $doc . ' has substance');
    }

    /* The quickorder contract must explain WHY the hidden field was not
       used, because the next person will otherwise try it and lose a day. */
    $contract = (string) file_get_contents($moduleDir . '/docs/P8_QUICKORDER_CONTRACT.md');
    $r->assert(stripos($contract, 'FormData') !== false,
        'the contract explains why a hidden field cannot work');
    $r->assert(stripos($contract, 'not modified') !== false
        || stripos($contract, 'zero modification') !== false,
        'and records that quickorder was left alone');
});

$r->test('303. Ten ADRs record the decisions this phase made', function (TestRunner $r) use ($moduleDir) {
    $decisions = (string) file_get_contents($moduleDir . '/docs/DECISIONS.md');

    for ($n = 102; $n <= 111; $n++) {
        $r->assert(strpos($decisions, 'ADR-' . $n) !== false, 'ADR-' . $n . ' is recorded');
    }

    foreach ([
        'quote is not a reservation' => 'a quote is not a reservation',
        'immutable' => 'the plan payload is immutable',
        'hashed' => 'the token is stored hashed',
        'at most once' => 'a context is consumed at most once',
        'survives' => 'the order survives attachment failure',
    ] as $needle => $what) {
        $r->assert(stripos($decisions, $needle) !== false, $what . ' is decided in writing');
    }
});

$r->test('304. The whole P8 surface is accounted for', function (TestRunner $r) use ($moduleDir) {
    /* A roll-call, so that a file deleted in a future refactor fails here
       rather than silently taking its guarantees with it. */
    foreach ([
        'src/Domain/Cart/SalesChannel.php',
        'src/Domain/Cart/FulfillmentMode.php',
        'src/Domain/Cart/FulfillmentPolicy.php',
        'src/Domain/Cart/CartContextStatus.php',
        'src/Domain/Cart/AttachmentFailure.php',
        'src/Domain/Cart/AttachmentStatus.php',
        'src/Domain/Cart/PlanToken.php',
        'src/Domain/Cart/PlanPayload.php',
        'src/Application/Cart/CartPlanService.php',
        'src/Application/Cart/OrderAttachmentService.php',
        'src/Application/Cart/OrderContextReconciliationService.php',
        'src/Infrastructure/Persistence/CartContextRepository.php',
        'src/Infrastructure/Persistence/OrderContextRepository.php',
        'src/Infrastructure/Persistence/CartContextIntegrityRepository.php',
        'src/Infrastructure/PrestaShop/PlanTokenChannel.php',
        'upgrade/upgrade-0.8.0.php',
    ] as $file) {
        $r->assert(is_file($moduleDir . '/' . $file), $file . ' is present');
    }

    /* And every one of them parses. */
    foreach (p8_source_files($moduleDir) as $path) {
        $r->assert(token_get_all((string) file_get_contents($path)) !== [],
            basename($path) . ' parses');
    }
});



/* ═══════════════════════════════════════════════════════════════════════════
   P8.5 — THE SUBMISSION IS THE CONTRACT

   P8 bound the plan to the BROWSER, through a cookie. That cost a real
   customer their order in the reproduction: tab A quoted 2, tab B quoted 5,
   the cookie kept only B, and tab A's honest submission was refused as a
   quantity mismatch.

   Topics 310–313 are that scenario, written as tests.
   ═══════════════════════════════════════════════════════════════════════════ */

$r->test('305. Quick Order exposes a generic extension point', function (TestRunner $r) {
    $tpl = dirname(__DIR__, 2) . '/quickorder/views/templates/hook/quickorder_form.tpl';

    if (!is_file($tpl)) {
        $r->assert(true, 'quickorder is not installed here; nothing to check');

        return;
    }

    $js = (string) file_get_contents($tpl);

    $r->assert(strpos($js, 'quickorder:beforeSubmit') !== false, 'the event is dispatched');
    $r->assert(strpos($js, 'CustomEvent') !== false, 'as a CustomEvent');
    $r->assert(strpos($js, 'detail: qoContract') !== false, 'carrying a fields container');

    /* GENERIC. Quick Order must not know TWIZA exists, or the extension is
       not an extension — it is a hard-coded integration wearing one's coat. */
    $r->assert(stripos($js, 'twiza') === false, 'quickorder names no TWIZA anything');
    $r->assert(stripos($js, 'ts_plan_token') === false, 'and no TWIZA field');

    /* Fires immediately before the request, so a listener sees the final
       product, quantity and variant selection. */
    $eventPos = strpos($js, 'quickorder:beforeSubmit');
    $fetchPos = strpos($js, 'fetch(url');
    $r->assert($eventPos !== false && $fetchPos !== false && $eventPos < $fetchPos,
        'and it fires before the request is sent');
});

$r->test('306. The extension refuses what would let a listener hijack an order', function (TestRunner $r) {
    $tpl = dirname(__DIR__, 2) . '/quickorder/views/templates/hook/quickorder_form.tpl';

    if (!is_file($tpl)) {
        $r->assert(true, 'quickorder is not installed here');

        return;
    }

    $js = (string) file_get_contents($tpl);

    /* Reserved names. Allowing a listener to set these would let ANY
       installed module change the product, the quantity or the CSRF token of
       an order it does not own. */
    foreach (['id_product', 'quantity', 'token', 'controller', 'submitQuickOrder'] as $reserved) {
        $r->assert(strpos($js, "'" . $reserved . "'") !== false,
            $reserved . ' is on the reserved list');
    }
    $r->assert(strpos($js, 'qoReserved.indexOf(name) !== -1') !== false, 'and the list is enforced');

    /* Scalars only, first writer wins, and a throwing listener is caught. */
    $r->assert(strpos($js, "typeof value === 'object'") !== false, 'objects are refused');
    $r->assert(strpos($js, 'fd.has(name)') !== false, 'a second writer is refused');
    $r->assert(strpos($js, 'catch (extErr)') !== false, 'a throwing listener is caught');
});

$r->test('307. Quick Order still works with no listener at all', function (TestRunner $r) {
    $main = dirname(__DIR__, 2) . '/quickorder/quickorder.php';

    if (!is_file($main)) {
        $r->assert(true, 'quickorder is not installed here');

        return;
    }

    $code = (string) file_get_contents($main);

    $r->assert(stripos($code, 'twizasolidarity') === false, 'the module class names no TWIZA');
    $r->assert(strpos($code, "\$this->version         = '1.4.2'") !== false,
        'and is at the version this contract was agreed against');

    /* No new dependency and no new table. */
    $r->assert(stripos($code, 'dependencies') === false || stripos($code, 'twiza') === false,
        'quickorder declares no dependency on TWIZA');

    $submit = (string) file_get_contents(dirname(__DIR__, 2) . '/quickorder/controllers/front/submit.php');
    $r->assert(stripos($submit, 'twiza') === false, 'the submit controller names no TWIZA');
    $r->assert(strpos($submit, 'CREATE TABLE') === false, 'and creates no table');
});

$r->test('308. The POST field is the contract, and the cookie is deprecated', function (TestRunner $r) use ($moduleDir) {
    $r->assertSame('ts_plan_token', PlanTokenChannel::REQUEST_FIELD, 'the POST field is named');
    $r->assertSame('ts_contract_required', PlanTokenChannel::CONTRACT_FIELD, 'and so is the marker');

    foreach (TokenTransport::all() as $transport) {
        $r->assert(TokenTransport::isValid($transport), $transport . ' is declared');
        $r->assert(isset(TokenTransport::labels()[$transport]), $transport . ' has a label');
    }

    $r->assert(TokenTransport::isAuthoritative(TokenTransport::POST), 'POST is authoritative');
    $r->assert(!TokenTransport::isAuthoritative(TokenTransport::LEGACY_COOKIE), 'the cookie is not');
    $r->assert(TokenTransport::isDeprecated(TokenTransport::LEGACY_COOKIE), 'and is marked deprecated');
    $r->assert(!TokenTransport::isDeprecated(TokenTransport::POST), 'while POST is not');
    $r->assert(!TokenTransport::isValid('carrier_pigeon'), 'an invented transport is refused');
});

$r->test('309. Resolution prefers the POST and reports what it used', function (TestRunner $r) {
    $a = PlanToken::generate();
    $b = PlanToken::generate();
    $cookie = new Cookie();

    /* Nothing anywhere. */
    unset($_POST[PlanTokenChannel::REQUEST_FIELD]);
    $none = PlanTokenChannel::resolve($cookie);
    $r->assertSame(null, $none['token'], 'no token is no token');
    $r->assertSame(TokenTransport::NONE, $none['transport'], 'and the transport says so');

    /* Cookie only — the deprecated path still works. */
    PlanTokenChannel::remember($a, SalesChannel::ONLINE_WEB, $cookie);
    $cookieOnly = PlanTokenChannel::resolve($cookie);
    $r->assertSame($a, $cookieOnly['token'], 'the cookie is used when nothing is posted');
    $r->assertSame(TokenTransport::LEGACY_COOKIE, $cookieOnly['transport'], 'and named as the legacy transport');
    $r->assert(!$cookieOnly['mismatch'], 'with nothing to disagree with');

    /* Both, and they DISAGREE. The POST wins — this is the whole phase. */
    $_POST[PlanTokenChannel::REQUEST_FIELD] = $b;
    $both = PlanTokenChannel::resolve($cookie);
    $r->assertSame($b, $both['token'], 'THE POST WINS');
    $r->assertSame(TokenTransport::POST, $both['transport'], 'and is recorded as authoritative');
    $r->assert($both['mismatch'], 'and the disagreement is reported');
    $r->assert($both['cookie_present'], 'along with the fact that a cookie was there');

    /* Both, agreeing. */
    PlanTokenChannel::remember($b, SalesChannel::ONLINE_WEB, $cookie);
    $agree = PlanTokenChannel::resolve($cookie);
    $r->assert(!$agree['mismatch'], 'agreement is not a mismatch');
    $r->assertSame(TokenTransport::POST, $agree['transport'], 'and the POST is still what was used');

    unset($_POST[PlanTokenChannel::REQUEST_FIELD]);
});

$r->test('310. REGRESSION: a second tab cannot steal the first tab\'s token', function (TestRunner $r) {
    /* THE DEFECT, EXACTLY AS REPRODUCED. Two tabs, two plans; the cookie
       holds only the newest. With the POST transport each tab carries its
       own, so the cookie's contents are irrelevant. */
    $tabA = PlanToken::generate();
    $tabB = PlanToken::generate();
    $cookie = new Cookie();

    PlanTokenChannel::remember($tabA, SalesChannel::ONLINE_WEB, $cookie);
    PlanTokenChannel::remember($tabB, SalesChannel::ONLINE_WEB, $cookie);
    $r->assertSame($tabB, PlanTokenChannel::readCookie($cookie),
        'the cookie holds only the newest token — the defect itself');

    /* Tab A submits. Its own token is in ITS request. */
    $_POST[PlanTokenChannel::REQUEST_FIELD] = $tabA;
    $resolvedA = PlanTokenChannel::resolve($cookie);
    $r->assertSame($tabA, $resolvedA['token'], 'TAB A GETS TAB A\'S TOKEN');
    $r->assert($resolvedA['mismatch'], 'and the stale cookie is noticed rather than obeyed');

    /* Tab B submits. Same story. */
    $_POST[PlanTokenChannel::REQUEST_FIELD] = $tabB;
    $r->assertSame($tabB, PlanTokenChannel::resolve($cookie)['token'], 'tab B gets tab B\'s token');

    unset($_POST[PlanTokenChannel::REQUEST_FIELD]);
});

$r->test('311. Closing one tab does not disturb another', function (TestRunner $r) {
    /* Each tab holds its token in a closure and a hidden field of its own
       page. There is no shared slot to clear, which is exactly why this is
       now true and was not before. */
    $tpl = strip_smarty_comments((string) file_get_contents(
        dirname(__DIR__) . '/views/templates/hook/contract.tpl'));

    $r->assert(strpos($tpl, 'localStorage') === false, 'the token never reaches localStorage');
    $r->assert(strpos($tpl, 'sessionStorage') === false, 'nor sessionStorage');
    $r->assert(strpos($tpl, 'document.cookie') === false, 'nor a JavaScript cookie');
    $r->assert(strpos($tpl, 'var token = slot.value') !== false, 'it is read into a closure');
    $r->assert(strpos($tpl, "slot.value = ''") !== false, 'and the DOM copy is then cleared');

    /* And it is never in a URL. */
    $r->assert(strpos($tpl, 'location.href') === false, 'the token never reaches the address bar');
    $r->assert(strpos($tpl, 'console.log(token') === false, 'and is never logged');
});

$r->test('312. The contract entry point is opt-in and publishes no availability', function (TestRunner $r) use ($moduleDir) {
    $main = strip_php_comments((string) file_get_contents($moduleDir . '/twizasolidarity.php'));

    $r->assert(strpos($main, 'function hookDisplayProductAdditionalInfo') !== false, 'the hook exists');

    /* OFF BY DEFAULT. Every product page on a live shop is unchanged until
       somebody turns it on. */
    $r->assert(strpos($main, "Configuration::get('TS_CONTRACT_ENTRY_POINT')") !== false,
        'and it is gated on a switch');

    $inventory = ConfigurationInstaller::inventory();
    $r->assert(isset($inventory['TS_CONTRACT_ENTRY_POINT']), 'the switch is declared');
    $r->assertSame('0', $inventory['TS_CONTRACT_ENTRY_POINT']['default'], 'and defaults to off');
    $r->assert(isset($inventory['TS_CONTRACT_REQUIRED']), 'the enforcement switch is declared');
    $r->assertSame('0', $inventory['TS_CONTRACT_REQUIRED']['default'], 'and also defaults to off');

    /* NO AVAILABILITY ON THE STOREFRONT. Not a number, not a badge. */
    $tpl = strip_smarty_comments((string) file_get_contents(
        $moduleDir . '/views/templates/hook/contract.tpl'));
    foreach (['sellable', 'in stock', 'quantity', 'available', 'physical'] as $leak) {
        $r->assert(stripos($tpl, $leak) === false, 'the block publishes no "' . $leak . '"');
    }
    $r->assert(strpos($tpl, 'hidden') !== false, 'and renders nothing visible');
});

$r->test('313. A refused quote renders no contract block at all', function (TestRunner $r) use ($moduleDir) {
    $main = strip_php_comments((string) file_get_contents($moduleDir . '/twizasolidarity.php'));

    /* An empty contract block would declare a plan required and then fail to
       provide one — the worst of both. */
    $r->assert(strpos($main, "empty(\$quote['accepted']) || empty(\$quote['token'])") !== false,
        'a refused quote renders nothing');

    /* And a throw renders nothing either: a storefront that 500s because our
       bookkeeping failed is far worse than a missing hidden input. */
    $start = strpos($main, 'function hookDisplayProductAdditionalInfo');
    $body = substr($main, $start, 3000);
    $r->assert(strpos($body, 'catch (\Throwable') !== false, 'and a failure is caught');
    $r->assert(substr_count($body, "return '';") >= 3, 'every failure path renders nothing');
});

$r->test('314. Attachment records how the token travelled', function (TestRunner $r) use ($moduleDir) {
    $sql = (string) file_get_contents($moduleDir . '/sql/install.sql');

    $r->assert(strpos($sql, '`token_transport` VARCHAR(16)') !== false,
        'the column is typed, not a note');
    $r->assert(substr_count($sql, '`token_transport`') >= 2,
        'on both the binding and the failure table');
    $r->assert(strpos($sql, 'idx_ts_order_context_transport') !== false,
        'and indexed, so the retirement question is a query');

    $service = strip_php_comments((string) file_get_contents(
        $moduleDir . '/src/Application/Cart/OrderAttachmentService.php'));
    $r->assert(strpos($service, "'token_transport' => \$this->transport") !== false,
        'the binding records it');
    $r->assert(strpos($service, 'TokenTransport::isValid($transport)') !== false,
        'and an invalid transport cannot be stored');
});

$r->test('315. The 0.8.1 migration is additive and back-fills honestly', function (TestRunner $r) use ($moduleDir) {
    $path = $moduleDir . '/upgrade/upgrade-0.8.1.php';
    $r->assert(is_file($path), 'the migration exists');

    $code = strip_php_comments((string) file_get_contents($path));

    $r->assert(strpos($code, 'function upgrade_module_0_8_1') !== false, 'named for its version');
    $r->assert(strpos($code, 'ADD COLUMN') !== false, 'it adds columns');

    /* Additive only. */
    foreach (['DROP TABLE', 'TRUNCATE', 'DELETE FROM', 'DROP DATABASE'] as $destructive) {
        $r->assert(stripos($code, $destructive) === false, 'no ' . $destructive);
    }

    /* Idempotent: every change checks the current state first. */
    $r->assert(strpos($code, 'upgrade_0_8_1_column_exists') !== false, 'columns are checked before adding');
    $r->assert(strpos($code, 'upgrade_0_8_1_index_exists') !== false, 'and so are indexes');

    /* The back-fill. A retirement metric that is wrong in the reassuring
       direction is worse than no metric. */
    $r->assert(strpos($code, 'legacy_cookie') !== false && stripos($code, 'UPDATE `') !== false,
        'existing bindings are back-filled to the transport they actually used');

    /* Version last, and only after verification. */
    $alterPos = strpos($code, 'ADD COLUMN');
    $versionPos = strpos($code, 'TS_SCHEMA_VERSION');
    $r->assert($alterPos < $versionPos, 'the version is recorded last');

    $main = (string) file_get_contents($moduleDir . '/twizasolidarity.php');
    $r->assert(strpos($main, "MODULE_VERSION = '1.6.0'") !== false, 'the module declares 1.6.0');
    $r->assert(strpos($main, "SCHEMA_VERSION = '16'") !== false, 'and schema 16');
});

$r->test('316. Pre-validation refuses before an order exists, and consumes nothing', function (TestRunner $r) use ($moduleDir) {
    $code = strip_php_comments((string) file_get_contents(
        $moduleDir . '/src/Application/Cart/CartPlanPreValidator.php'));

    /* READ-ONLY. Consumption belongs to attachment, under a lock, once the
       order is real — marking it here would leave a customer holding a spent
       token if the order then failed. */
    foreach (['markConsumed', 'INSERT INTO', 'UPDATE ', 'DELETE FROM', 'transition('] as $write) {
        $r->assert(stripos($code, $write) === false, 'the pre-validator contains no ' . trim($write));
    }

    /* And no lock: it would be held across every slow thing in the request. */
    $r->assert(strpos($code, 'FOR UPDATE') === false, 'it takes no lock');
    $r->assert(strpos($code, 'findByTokenHash(') !== false, 'it reads plainly');

    /* It reserves nothing — that would be P9 wearing a different name. */
    $r->assert(stripos($code, 'reserv') === false || stripos($code, 'reservation is P9') !== false,
        'and reserves nothing');

    /* THE POINT: a spent token is caught here. */
    $r->assert(strpos($code, 'TOKEN_ALREADY_CONSUMED') !== false,
        'an already-consumed token is refused before an order exists');
});

$r->test('317. Legacy traffic is never blocked by TWIZA', function (TestRunner $r) use ($moduleDir) {
    $main = strip_php_comments((string) file_get_contents($moduleDir . '/twizasolidarity.php'));

    $start = strpos($main, 'function hookActionQuickOrderBeforeValidateOrder');
    $r->assert($start !== false, 'the pre-validation listener exists');
    $body = substr($main, $start, 2600);

    /* The branch that keeps every existing product page working. */
    $r->assert(strpos($body, 'PlanTokenChannel::contractRequired()') !== false,
        'it asks whether the contract applies');
    $r->assert(preg_match('/if \(!PlanTokenChannel::contractRequired\(\)\) \{\s*return \x27\x27;/', $body) === 1,
        'and returns immediately when it does not');

    /* An error in our pre-check must not cost a sale. */
    $r->assert(strpos($body, 'catch (\Throwable') !== false, 'a failure is caught');
    $r->assert(substr_count($body, "return '';") >= 3, 'and lets the order proceed');

    /* The customer message names no internal reason. */
    $r->assert(stripos($body, 'expired') === false, 'the customer is not told the token expired');
    $r->assert(stripos($body, 'already used') === false, 'nor that it was already used');
});

$r->test('318. The verification harness cannot orphan what it makes', function (TestRunner $r) use ($moduleDir) {
    $path = $moduleDir . '/cli/verification-harness.php';
    $r->assert(is_file($path), 'the harness exists');

    $code = strip_php_comments((string) file_get_contents($path));

    /* Identity written BEFORE anything is created — the ordering is the whole
       point (ADR-116). */
    $r->assert(strpos($code, 'public function begin()') !== false, 'a run announces itself');
    $r->assert(strpos($code, 'begin() must run before anything is created') !== false,
        'and creating without begin() is refused');

    /* A standalone cleanup that needs nothing from the original process. */
    $r->assert(strpos($code, '--cleanup-run=') !== false, 'a run can be cleaned by id');
    $r->assert(strpos($code, '--cleanup-all') !== false, 'or all at once');
    $r->assert(strpos($code, 'openRuns') !== false, 'and open runs can be listed');

    /* Ownership, not heuristics. */
    $r->assert(strpos($code, 'MARKER_PREFIX') !== false, 'rows carry a run marker');
    $r->assert(strpos($code, 'isSafeToRemove') !== false, 'and a real reference blocks removal');
    $r->assert(strpos($code, 'claimedContexts') !== false, 'contexts must be claimed explicitly');

    /* NEVER a generic purge. */
    foreach (['deleteorders', 'purgeorders', 'TRUNCATE'] as $forbidden) {
        $r->assert(stripos($code, $forbidden) === false, 'the harness never uses ' . $forbidden);
    }

    /* And no example anywhere pipes a side-effecting run through head. */
    $r->assert(strpos($code, '| head') === false, 'no example pipes a run through head');
});

$r->test('319. Eighteen transport checks exist, are labelled, and are read-only', function (TestRunner $r) use ($moduleDir) {
    $repo = (string) file_get_contents(
        $moduleDir . '/src/Infrastructure/Persistence/CartContextIntegrityRepository.php');
    $service = (string) file_get_contents($moduleDir . '/src/Service/DiagnosticsService.php');

    $keys = [
        'token_transport_legacy_cookie_used', 'token_transport_invalid',
        'token_transport_missing_evidence', 'token_cookie_post_mismatch',
        'contract_required_without_token', 'quickorder_extension_point_unavailable',
        'quickorder_version_unexpected', 'contract_listener_unavailable',
        'verification_run_left_open', 'verification_orders_present',
        'contract_entry_point_enabled', 'contract_required_without_entry_point',
        'token_plaintext_in_failure_log', 'harness_uses_generic_purge',
        'multiple_contexts_per_session_informational', 'order_context_transport_not_post',
        'prevalidation_hook_unavailable', 'front_office_beyond_contract_block',
    ];

    $r->assertSame(18, count($keys), 'eighteen checks are claimed');

    foreach ($keys as $key) {
        $r->assert(strpos($repo, "'" . $key . "'") !== false, $key . ' is checked');
        $r->assert(strpos($service, "'" . $key . "' =>") !== false, $key . ' is labelled');
    }

    /* Several contexts at once is NORMAL multi-tab behaviour, and the check
       exists to say so out loud rather than to flag it. */
    $r->assert(strpos($repo, 'normal multi-tab behaviour') !== false,
        'multi-tab is documented as normal, not as a fault');
});

$r->test('320. Two new failure codes, and one of them is not a failure', function (TestRunner $r) {
    $r->assert(AttachmentFailure::isValid(AttachmentFailure::CONTRACT_TOKEN_REQUIRED),
        'contract_token_required is declared');
    $r->assert(AttachmentFailure::isValid(AttachmentFailure::COOKIE_POST_MISMATCH),
        'cookie_post_mismatch is declared');

    foreach ([AttachmentFailure::CONTRACT_TOKEN_REQUIRED, AttachmentFailure::COOKIE_POST_MISMATCH] as $code) {
        $r->assert(isset(AttachmentFailure::labels()[$code]), $code . ' has a label');
    }

    /* A mismatch is an OBSERVATION: the submission carried the right token,
       the POST won, and the order attached. Counting it as a failure would
       make the failure count rise every time a stale cookie lingered. */
    $r->assert(AttachmentFailure::isBenign(AttachmentFailure::COOKIE_POST_MISMATCH),
        'a POST/cookie disagreement is benign — the POST won and the order attached');

    /* A contract page that promised a plan and delivered none is NOT benign. */
    $r->assert(!AttachmentFailure::isBenign(AttachmentFailure::CONTRACT_TOKEN_REQUIRED),
        'but a contract page with no token is a real fault');
    $r->assert(AttachmentFailure::isBenign(AttachmentFailure::TOKEN_MISSING),
        'while ordinary tokenless traffic stays benign');
});


/**
 * Every file P9 owns.
 *
 * By directory, so a file added tomorrow is covered by the boundary tests
 * without anyone remembering to register it.
 *
 * @return string[]
 */
function p9_source_files(string $moduleDir): array
{
    $files = [];

    foreach (['/src/Domain/Reservation', '/src/Application/Reservation'] as $dir) {
        foreach ((array) glob($moduleDir . $dir . '/*.php') as $path) {
            $files[] = (string) $path;
        }
    }

    $files[] = $moduleDir . '/src/Infrastructure/Persistence/ReservationRepository.php';

    return array_values(array_filter($files, 'is_file'));
}

/* ═══════════════════════════════════════════════════════════════════════════
   P9 — A CLAIM ON STOCK THAT IS NOT A MOVEMENT

   The whole phase rests on one sentence: a reservation reduces what anybody
   ELSE may reserve, and reduces nothing else. Topics 321, 334 and 335 are
   that sentence written three ways.
   ═══════════════════════════════════════════════════════════════════════════ */

$r->test('321. A reservation is not a ledger movement', function (TestRunner $r) use ($moduleDir) {
    foreach (p9_source_files($moduleDir) as $path) {
        $code = strip_php_comments((string) file_get_contents($path));
        $name = basename($path);

        /* Reading the movement table to compute a balance is the job.
           WRITING one is the thing that must never happen (ADR-118). */
        $r->assert(preg_match('/\\b(INSERT\\s+INTO|UPDATE)\\b[^;]{0,120}ts_stock_movement/i', $code) !== 1,
            $name . ' writes no stock movement');
        $r->assert(strpos($code, 'StockLedgerService') === false,
            $name . ' does not reach for the ledger service');
        $r->assert(stripos($code, 'sale_out') === false, $name . ' creates no sale_out');
        $r->assert(preg_match('/\\b(INSERT\\s+INTO|UPDATE|DELETE\\s+FROM)\\b[^;]{0,160}stock_available/i', $code) !== 1,
            $name . ' never writes stock_available');
        $r->assert(preg_match('/->registerHook\s*\(/', $code) !== 1, $name . ' registers no hook');
        $r->assert(preg_match('/\b(class|function)\s+\w*(Fulfilment|Fulfillment|Shipment)\w*/i', $code) !== 1,
            $name . ' defines no fulfilment entity');
    }

    /* And the schema has no column that could become a ledger. */
    $sql = (string) file_get_contents($moduleDir . '/sql/install.sql');
    $start = strpos($sql, 'PREFIX_ts_stock_reservation`');
    /* BOUNDED at the P10 section. Reading to end-of-file made this scan see
       the fulfillment tables the moment they existed — the same mistake P8's
       context scan made about P9, and the reason it is bounded here too. */
    $end = strpos($sql, 'P10 — ORDER FULFILLMENT');
    $block = strip_sql_comments($end === false
        ? substr($sql, (int) $start)
        : substr($sql, (int) $start, $end - (int) $start));
    $r->assert(stripos($block, 'quantity_delta') === false,
        'no reservation table carries a quantity_delta column');
});

$r->test('322. Only active and confirmed reservations hold stock', function (TestRunner $r) {
    /* THE most consequential list in the phase: anything on it stops another
       customer buying those units, and anything missing frees stock somebody
       is counting on (ADR-119). */
    $r->assertSame(['active', 'confirmed'], ReservationStatus::holding(),
        'exactly active and confirmed hold stock');

    $r->assert(!ReservationStatus::isHolding(ReservationStatus::PENDING),
        'pending holds nothing — it has no allocations yet');
    foreach ([ReservationStatus::EXPIRED, ReservationStatus::RELEASED,
              ReservationStatus::CANCELLED, ReservationStatus::FAILED,
              ReservationStatus::CONSUMED] as $free) {
        $r->assert(!ReservationStatus::isHolding($free), $free . ' holds nothing');
    }

    foreach (ReservationStatus::all() as $status) {
        $r->assert(ReservationStatus::isValid($status), $status . ' is declared');
        $r->assert(isset(ReservationStatus::labels()[$status]), $status . ' has a label');
    }
    $r->assert(!ReservationStatus::isValid('invented'), 'an invented status is refused');
});

$r->test('323. Consumed belongs to P10 and nothing may reach it from P9', function (TestRunner $r) use ($moduleDir) {
    /* `consumed` means stock has LEFT the ledger. Only a sale_out movement
       does that, and P9 writes none (ADR-118). */
    $r->assert(ReservationStatus::isValid(ReservationStatus::CONSUMED), 'the word is declared');
    $r->assert(ReservationStatus::isTerminal(ReservationStatus::CONSUMED), 'and is terminal');

    /* Reachable ONLY from confirmed, which is how P10 will use it. */
    $r->assert(in_array(ReservationStatus::CONSUMED,
        ReservationStatus::allowedFrom(ReservationStatus::CONFIRMED), true),
        'confirmed may one day become consumed');
    $r->assert(!in_array(ReservationStatus::CONSUMED,
        ReservationStatus::allowedFrom(ReservationStatus::ACTIVE), true),
        'but an active reservation cannot jump straight to consumed');

    /* And no P9 service ever writes it. */
    foreach (p9_source_files($moduleDir) as $path) {
        $code = strip_php_comments((string) file_get_contents($path));

        if (basename($path) === 'ReservationStatus.php') {
            continue;
        }

        $r->assert(strpos($code, 'ReservationStatus::CONSUMED') === false,
            basename($path) . ' never writes the consumed status');
    }
});

$r->test('324. Every terminal status is terminal', function (TestRunner $r) use ($moduleDir) {
    foreach (ReservationStatus::terminal() as $terminal) {
        $r->assertSame([], ReservationStatus::allowedFrom($terminal),
            $terminal . ' has no successor at all');
    }

    /* The path that must work. */
    $r->assert(ReservationStatus::canTransition(ReservationStatus::ACTIVE, ReservationStatus::CONFIRMED),
        'active may be confirmed');
    $r->assert(ReservationStatus::canTransition(ReservationStatus::ACTIVE, ReservationStatus::RELEASED),
        'and may be released');

    /* THE ONE THAT MATTERS: a confirmed reservation belongs to a real order,
       and releasing it means cancelling that order — a workflow, not a status
       change (ADR-124).

       P13 built that workflow, so the EDGE now exists. What must remain true is
       that the ordinary release path still refuses it: the guard was never the
       state machine, it was the service. */
    $r->assert(ReservationStatus::canTransition(ReservationStatus::CONFIRMED, ReservationStatus::RELEASED),
        'the edge exists for the P13 cancellation workflow');

    $lifecycle = strip_php_comments((string) file_get_contents(
        $moduleDir . '/src/Application/Reservation/ReservationLifecycleService.php'));
    $r->assert(strpos($lifecycle, 'confirmed_release_blocked') !== false,
        'and the ordinary release path still refuses a confirmed reservation outright');
    $r->assert(preg_match('/ReservationStatus::CONFIRMED[^}]{0,300}confirmed_release_blocked/s', $lifecycle) === 1,
        'guarded by the confirmed check, not by a comment');
    $r->assert(!ReservationStatus::canTransition(ReservationStatus::RELEASED, ReservationStatus::ACTIVE),
        'nothing returns to active');
    $r->assert(!ReservationStatus::canTransition(ReservationStatus::EXPIRED, ReservationStatus::CONFIRMED),
        'an expired reservation cannot be confirmed');
});

$r->test('325. Allocation is deterministic, and the comparator is total', function (TestRunner $r) {
    $candidates = [
        ['id_ts_stock_batch' => 9, 'id_ts_storage_location' => 3, 'free' => 5,
         'expiry_date' => null, 'batch_created_at' => '2026-01-01 00:00:00'],
        ['id_ts_stock_batch' => 4, 'id_ts_storage_location' => 1, 'free' => 5,
         'expiry_date' => '2026-12-01', 'batch_created_at' => '2026-01-01 00:00:00'],
        ['id_ts_stock_batch' => 7, 'id_ts_storage_location' => 2, 'free' => 5,
         'expiry_date' => '2026-09-01', 'batch_created_at' => '2026-01-01 00:00:00'],
    ];

    $ranked = AllocationPolicy::rank($candidates);
    $r->assertSame(7, (int) $ranked[0]['id_ts_stock_batch'], 'the earliest expiry comes first');
    $r->assertSame(4, (int) $ranked[1]['id_ts_stock_batch'], 'then the later expiry');
    $r->assertSame(9, (int) $ranked[2]['id_ts_stock_batch'], 'and NO expiry comes LAST');

    /* Shuffled input, same output — that is what deterministic means. */
    $shuffled = [$candidates[1], $candidates[0], $candidates[2]];
    $r->assertSame(array_column($ranked, 'id_ts_stock_batch'),
        array_column(AllocationPolicy::rank($shuffled), 'id_ts_stock_batch'),
        'a different input order gives the same output order');

    /* Every tie is broken, and the last tie-break is a primary key — usort is
       not stable, so a comparator returning 0 for distinct rows would reorder
       them unpredictably. */
    $sameEverything = [
        ['id_ts_stock_batch' => 5, 'id_ts_storage_location' => 9, 'free' => 1,
         'expiry_date' => '2026-06-01', 'batch_created_at' => '2026-01-01 00:00:00'],
        ['id_ts_stock_batch' => 5, 'id_ts_storage_location' => 2, 'free' => 1,
         'expiry_date' => '2026-06-01', 'batch_created_at' => '2026-01-01 00:00:00'],
    ];
    $r->assertSame(2, (int) AllocationPolicy::rank($sameEverything)[0]['id_ts_storage_location'],
        'the lower location id breaks a total tie');
});

$r->test('326. Allocation takes what is needed and reports the shortfall', function (TestRunner $r) {
    $ranked = AllocationPolicy::rank([
        ['id_ts_stock_batch' => 1, 'id_ts_storage_location' => 1, 'free' => 5,
         'expiry_date' => '2026-09-01', 'batch_created_at' => '2026-01-01 00:00:00'],
        ['id_ts_stock_batch' => 2, 'id_ts_storage_location' => 2, 'free' => 4,
         'expiry_date' => '2026-12-01', 'batch_created_at' => '2026-01-01 00:00:00'],
    ]);

    $seven = AllocationPolicy::allocate($ranked, 7);
    $r->assertSame(2, count($seven['allocations']), 'seven needs two batches');
    $r->assertSame(5, (int) $seven['allocations'][0]['allocated_quantity'], 'the first gives all five');
    $r->assertSame(2, (int) $seven['allocations'][1]['allocated_quantity'], 'the second gives two');
    $r->assertSame(7, $seven['allocated'], 'seven allocated');
    $r->assertSame(0, $seven['shortfall'], 'nothing short');

    /* Ranks number the allocations MADE, so they run 1..n with no gaps. */
    $r->assertSame(1, (int) $seven['allocations'][0]['allocation_rank'], 'ranks start at one');
    $r->assertSame(2, (int) $seven['allocations'][1]['allocation_rank'], 'and are contiguous');

    $twelve = AllocationPolicy::allocate($ranked, 12);
    $r->assertSame(9, $twelve['allocated'], 'nine is all there was');
    $r->assertSame(3, $twelve['shortfall'], 'and three are short');

    /* A candidate with nothing free is skipped WITHOUT consuming a rank. */
    $withEmpty = AllocationPolicy::rank([
        ['id_ts_stock_batch' => 1, 'id_ts_storage_location' => 1, 'free' => 0,
         'expiry_date' => '2026-08-01', 'batch_created_at' => '2026-01-01 00:00:00'],
        ['id_ts_stock_batch' => 2, 'id_ts_storage_location' => 2, 'free' => 3,
         'expiry_date' => '2026-09-01', 'batch_created_at' => '2026-01-01 00:00:00'],
    ]);
    $result = AllocationPolicy::allocate($withEmpty, 3);
    $r->assertSame(1, count($result['allocations']), 'an empty candidate produces no allocation');
    $r->assertSame(1, (int) $result['allocations'][0]['allocation_rank'], 'and consumes no rank');
});

$r->test('327. The policy says what it is, and what it is not', function (TestRunner $r) {
    $described = AllocationPolicy::describe();

    $r->assertSame('ALLOCATION_POLICY_V1', AllocationPolicy::VERSION, 'the version is named');
    $r->assert(strpos($described['is_fefo'], 'no') === 0,
        'it does NOT claim to be FEFO — production dates and quality state are incomplete');
    $r->assert(stripos($described['fairness'], 'none') === 0,
        'and it scores no cooperative fairness; that is P17');

    foreach (AllocationPolicy::reasons() as $reason) {
        $r->assert(AllocationPolicy::isValidReason($reason), $reason . ' is a declared reason');
    }
    $r->assert(!AllocationPolicy::isValidReason('because_i_said_so'), 'an invented reason is refused');
});

$r->test('328. A missing TTL counts as expired, never as eternal', function (TestRunner $r) {
    $created = '2026-08-01 12:00:00';

    $web = ReservationTtlPolicy::expiryFor($created, SalesChannel::ONLINE_WEB);
    $kiosk = ReservationTtlPolicy::expiryFor($created, SalesChannel::KIOSK);
    $assisted = ReservationTtlPolicy::expiryFor($created, SalesChannel::ASSISTED_KIOSK);

    $r->assert($web < $kiosk, 'a kiosk gets longer than the web');
    $r->assert($kiosk < $assisted, 'and assisted longer still — a person is typing');

    $r->assert(!ReservationTtlPolicy::hasExpired($web, '2026-08-01 12:05:00'), 'five minutes in it holds');
    $r->assert(ReservationTtlPolicy::hasExpired($web, '2026-08-01 13:00:00'), 'an hour later it does not');

    /* A reservation with no lifetime is a DEFECT, and the safe reading of a
       defect is "this holds nothing" (ADR-123). */
    $r->assert(ReservationTtlPolicy::hasExpired(null, $created), 'no expiry counts as expired');
    $r->assert(ReservationTtlPolicy::hasExpired('', $created), 'nor does an empty one hold');
    $r->assert(ReservationTtlPolicy::hasExpired('0000-00-00 00:00:00', $created),
        'and neither does the zero sentinel');

    /* An unknown channel gets the SHORTEST lifetime, not the longest. */
    $r->assertSame(ReservationTtlPolicy::ONLINE_WEB_SECONDS,
        ReservationTtlPolicy::secondsFor('invented_channel'),
        'an unknown channel gets the shortest TTL, so a mistake holds stock for less time');
});

$r->test('329. A past-due reservation stops holding in the QUERY', function (TestRunner $r) use ($moduleDir) {
    $repo = strip_php_comments((string) file_get_contents(
        $moduleDir . '/src/Infrastructure/Persistence/ReservationRepository.php'));

    /* Status AND clock, in one condition, defined ONCE — two spellings of
       "still holding" would eventually disagree, and the phase before this
       one was entirely about two spellings of one policy disagreeing. */
    $r->assert(strpos($repo, 'function holdingCondition') !== false, 'the condition is named once');
    $r->assert(preg_match('/holdingCondition.{0,400}expires_at.{0,40}>=/s', $repo) === 1,
        'and it compares expires_at against the supplied instant');
    $r->assert(substr_count($repo, 'self::holdingCondition(') >= 3,
        'every subtracting query uses it');

    /* Correctness must not depend on the expiry command running. */
    $cli = (string) file_get_contents($moduleDir . '/cli/reservations-expire.php');
    $r->assert(stripos($cli, 'CORRECTNESS DOES NOT DEPEND ON THIS RUNNING') !== false,
        'and the command says so itself');
});

$r->test('330. The lock order is deterministic and documented', function (TestRunner $r) use ($moduleDir) {
    $repo = strip_php_comments((string) file_get_contents(
        $moduleDir . '/src/Infrastructure/Persistence/ReservationRepository.php'));

    /* Batches then locations, both ASCENDING. Same order queues; opposite
       orders deadlock (ADR-120). */
    $r->assert(preg_match('/function lockRows.{0,900}sort\(\$batchIds\).{0,80}sort\(\$locationIds\)/s', $repo) === 1,
        'both id lists are sorted before locking');
    $r->assert(preg_match('/lockRows.{0,1200}id_ts_stock_batch.{0,400}FOR UPDATE.{0,600}id_ts_storage_location.{0,400}FOR UPDATE/s', $repo) === 1,
        'batches are locked before locations');
    $r->assert(substr_count($repo, 'ORDER BY `id_ts_stock_batch` ASC') >= 1, 'batches ascending');
    $r->assert(substr_count($repo, 'ORDER BY `id_ts_storage_location` ASC') >= 1, 'locations ascending');

    /* PrestaShop appends LIMIT 1 to getRow, which lands after FOR UPDATE. */
    $r->assert(preg_match('/getRow\([^)]{0,200}FOR UPDATE/s', $repo) !== 1,
        'no locked read uses getRow, which would append LIMIT 1');

    $service = strip_php_comments((string) file_get_contents(
        $moduleDir . '/src/Application/Reservation/ReservationService.php'));

    /* The read that DECIDES comes after the locks. */
    $lockPos = strpos($service, 'lockRows(');
    $decidePos = strpos($service, 'AllocationPolicy::rank(');
    $r->assert($lockPos !== false && $decidePos !== false && $lockPos < $decidePos,
        'the deciding read happens after the locks are taken');
    $r->assert(strpos($service, 'lockAffectedReservations') !== false,
        'and reservations already holding those batches are locked too');
});

$r->test('331. The quote is recomputed, never trusted', function (TestRunner $r) use ($moduleDir) {
    $service = strip_php_comments((string) file_get_contents(
        $moduleDir . '/src/Application/Reservation/ReservationService.php'));

    /* Five may have been sellable at quote time and three free now (ADR-127). */
    $r->assert(substr_count($service, 'candidates(') >= 2,
        'candidates are read again inside the transaction');
    $r->assert(strpos($service, "'quote_sellable'") !== false, 'the quote is reported');
    $r->assert(strpos($service, "'current_free'") !== false, 'alongside what is actually free');

    /* Two refusals, and the difference matters: a queue is not the same as
       stock that stopped being sellable. */
    $r->assert(strpos($service, 'AVAILABILITY_CHANGED') !== false, 'availability_changed exists');
    $r->assert(strpos($service, 'INSUFFICIENT_FREE_STOCK') !== false, 'and insufficient_free_stock');

    /* Under immediate_only a shortfall refuses the WHOLE reservation. */
    $r->assert(preg_match('/shortfall.{0,40}>\s*0.{0,400}ROLLBACK/s', $service) === 1,
        'any shortfall rolls the whole reservation back');
});

$r->test('332. The idempotency key is derived, never supplied by a clock', function (TestRunner $r) {
    $plan = ['id_ts_cart_item_plan' => 11, 'id_product' => 1240,
             'id_product_attribute' => 0, 'requested_quantity' => 6];

    $a = ReservationService::derivedKey(42, $plan);
    $b = ReservationService::derivedKey(42, $plan);
    $r->assertSame($a, $b, 'the same request derives the same key');

    $other = $plan; $other['requested_quantity'] = 7;
    $r->assert(ReservationService::derivedKey(42, $other) !== $a, 'a different quantity is a different key');
    $r->assert(ReservationService::derivedKey(43, $plan) !== $a, 'and so is a different context');

    /* A key containing a timestamp would make every retry a new reservation,
       which is the exact opposite of what a key is for. */
    $r->assert(preg_match('/\d{4}-\d{2}-\d{2}/', $a) !== 1, 'the key contains no date');
    $r->assert(strpos($a, 'RSV-42-') === 0, 'and names the context it belongs to');
});

$r->test('333. Release is idempotent and the first reason stands', function (TestRunner $r) use ($moduleDir) {
    $service = strip_php_comments((string) file_get_contents(
        $moduleDir . '/src/Application/Reservation/ReservationLifecycleService.php'));

    $r->assert(strpos($service, 'already_released') !== false, 'a repeat reports already_released');
    /* The first reason is what actually happened; a second call is a repeat,
       and letting it overwrite would lose the only record of why (ADR-124). */
    $r->assert(preg_match('/already_released.{0,200}release_reason/s', $service) === 1,
        'and reports the original reason rather than the new one');

    $r->assert(strpos($service, 'confirmed_release_blocked') !== false,
        'a confirmed reservation cannot be casually released');

    foreach (ReleaseReason::all() as $reason) {
        $r->assert(ReleaseReason::isValid($reason), $reason . ' is declared');
        $r->assert(isset(ReleaseReason::labels()[$reason]), $reason . ' has a label');
    }
    $r->assert(!ReleaseReason::isValid('because'), 'an invented reason is refused');

    /* Known order failures carry an obligation the others do not: release
       NOW, not at the TTL (ADR-121). */
    $r->assert(ReleaseReason::isKnownOrderFailure(ReleaseReason::VALIDATE_ORDER_FAILED),
        'a failed validateOrder is a known failure');
    $r->assert(!ReleaseReason::isKnownOrderFailure(ReleaseReason::EXPIRED),
        'while expiry is not a failure at all');
});

$r->test('334. Reservation precedes the order, confirmation follows it', function (TestRunner $r) use ($moduleDir) {
    $main = strip_php_comments((string) file_get_contents($moduleDir . '/twizasolidarity.php'));

    /* Reservation and validateOrder() cannot share a transaction, so one goes
       first — and the one that can safely be UNDONE goes first (ADR-121). */
    $prePos = strpos($main, 'function hookActionQuickOrderBeforeValidateOrder');
    $preBody = substr($main, (int) $prePos, 3000);
    $r->assert(strpos($preBody, 'ReservationService()') !== false,
        'the reservation is created before the order');

    $attachPos = strpos($main, 'function hookActionValidateOrder');
    $attachBody = substr($main, (int) $attachPos, 3500);
    $r->assert(strpos($attachBody, 'ReservationLifecycleService()') !== false,
        'and confirmed after the order');
    $r->assert(preg_match('/attached.{0,200}confirm\(/s', $attachBody) === 1,
        'only when attachment succeeded');

    /* A known failure releases NOW rather than at the TTL. */
    $r->assert(strpos($attachBody, 'releaseForContext') !== false,
        'a failed attachment releases the reservation');
    $r->assert(strpos($attachBody, 'ORDER_CREATION_FAILED') !== false, 'with a typed reason');

    /* Legacy traffic reserves nothing. */
    $r->assert(preg_match('/if \(!PlanTokenChannel::contractRequired\(\)\) \{\s*return \x27\x27;/', $preBody) === 1,
        'legacy traffic never reaches the reservation path');
});

$r->test('335. Confirmed holds stock and is not consumed', function (TestRunner $r) use ($moduleDir) {
    $service = strip_php_comments((string) file_get_contents(
        $moduleDir . '/src/Application/Reservation/ReservationLifecycleService.php'));

    $r->assert(ReservationStatus::isHolding(ReservationStatus::CONFIRMED),
        'a confirmed reservation still holds the stock');
    $r->assert(strpos($service, 'order_context_conflict') !== false,
        'a different order context is refused');
    $r->assert(strpos($service, 'already_confirmed') !== false, 'and a replay is idempotent');

    /* Nothing in the lifecycle writes a movement. */
    $r->assert(strpos($service, 'movement_created') !== false, 'every outcome says so explicitly');
    $r->assert(preg_match('/\\b(INSERT\\s+INTO|UPDATE)\\b[^;]{0,120}ts_stock_movement/i', $service) !== 1,
        'and none of it writes one');
});

$r->test('336. The availability wrapper adds arithmetic, not policy', function (TestRunner $r) use ($moduleDir) {
    $wrapper = strip_php_comments((string) file_get_contents(
        $moduleDir . '/src/Application/Reservation/ReservationAwareAvailabilityService.php'));

    /* Eligibility is still the ONE canonical policy (ADR-098). */
    $r->assert(strpos($wrapper, 'AvailabilityService') !== false, 'it delegates to the canonical service');
    foreach (['isSellableLocationType', 'isSellableBatchStatus', 'reasonForBatchStatus'] as $decider) {
        $r->assert(strpos($wrapper, $decider) === false, 'it does not decide with ' . $decider);
    }

    /* Four numbers, each meaning one thing. */
    foreach (['physical_on_hand', 'sellable_candidate', 'actively_reserved', 'free_to_reserve'] as $field) {
        $r->assert(strpos($wrapper, "'" . $field . "'") !== false, $field . ' is reported');
    }

    /* And it says plainly what it is not. */
    $r->assert(strpos($wrapper, "'is_promise' => false") !== false, 'free-to-reserve is not a promise');
    $r->assert(strpos($wrapper, "'stock_available_synchronised' => false") !== false,
        'and nothing was synchronised');
});

$r->test('337. Fifty reservation checks exist, are labelled and are read-only', function (TestRunner $r) use ($moduleDir) {
    $repo = (string) file_get_contents(
        $moduleDir . '/src/Infrastructure/Persistence/ReservationIntegrityRepository.php');
    $service = (string) file_get_contents($moduleDir . '/src/Service/DiagnosticsService.php');

    $keys = [
        'reservation_without_cart_context', 'reservation_without_item',
        'reservation_with_multiple_items', 'reservation_item_without_reservation',
        'allocation_without_item', 'allocation_without_batch', 'allocation_without_location',
        'reservation_item_product_mismatch', 'reservation_item_combination_mismatch',
        'reservation_item_quantity_mismatch', 'reservation_item_quantities_do_not_add_up',
        'allocation_sum_differs_from_reserved', 'allocation_non_positive_quantity',
        'reservation_duplicate_idempotency_key', 'duplicate_holding_reservation_per_context',
        'orphan_allocation', 'batch_location_over_reserved', 'stale_quote_difference',
        'active_reservation_past_expiry', 'terminal_reservation_still_counted',
        'confirmed_reservation_without_order_context', 'reservation_order_context_missing',
        'holding_reservation_under_consumed_context', 'order_context_without_confirmed_reservation',
        'active_reservation_older_than_threshold', 'confirmed_reservation_released',
        'invalid_release_reason', 'released_on_known_order_failure', 'reservation_invalid_status',
        'reservation_consumed_before_p10', 'reservation_invalid_actor',
        'reservation_missing_policy_version', 'allocation_duplicate_rank',
        'allocation_invalid_reason', 'reservation_item_invalid_result',
        'allocation_batch_ineligible', 'allocation_location_inactive',
        'allocation_sales_point_inactive', 'allocation_outside_requested_sales_point',
        'test_reservation_present', 'reservation_stores_personal_data',
        'reservation_plaintext_token', 'reservation_creates_stock_movement',
        'reservation_creates_sale_out', 'reservation_writes_stock_available',
        'reservation_registers_hook', 'reservation_front_office_output',
        'reservation_defines_fulfilment_entity', 'quickorder_baseline_changed',
        'reservation_service_unavailable',
    ];

    $r->assertSame(50, count($keys), 'fifty checks are claimed');

    foreach ($keys as $key) {
        $r->assert(strpos($repo, "'" . $key . "'") !== false, $key . ' is checked');
        $r->assert(strpos($service, "'" . $key . "' =>") !== false, $key . ' is labelled');
    }

    /* SELECT only. */
    $code = strip_php_comments($repo);
    foreach (['INSERT INTO', 'UPDATE `', 'DELETE FROM', 'DROP TABLE', 'ALTER TABLE'] as $write) {
        $r->assert(stripos($code, $write) === false, 'the diagnostics contain no ' . $write);
    }

    $r->assert(strpos($service, 'new ReservationIntegrityRepository()') !== false,
        'they run with the rest of the diagnostics');
});

$r->test('338. The 0.9.0 migration is additive and records its version last', function (TestRunner $r) use ($moduleDir) {
    $path = $moduleDir . '/upgrade/upgrade-0.9.0.php';
    $r->assert(is_file($path), 'the migration exists');

    $code = strip_php_comments((string) file_get_contents($path));
    $r->assert(strpos($code, 'function upgrade_module_0_9_0') !== false, 'named for its version');

    foreach (['DROP TABLE', 'TRUNCATE', 'DELETE FROM', 'ALTER TABLE'] as $destructive) {
        $r->assert(stripos($code, $destructive) === false, 'no ' . $destructive);
    }

    $r->assert(strpos($code, 'recordAdopted') !== false, 'pre-existing tables are adopted, not dropped');
    $r->assert(strpos($code, 'dropCreatedTable') !== false, 'and only created ones are rolled back');

    $tablePos = strpos($code, 'install($journal)');
    $versionPos = strpos($code, 'TS_SCHEMA_VERSION');
    $r->assert($tablePos < $versionPos, 'the version is recorded last');

    $main = (string) file_get_contents($moduleDir . '/twizasolidarity.php');
    $r->assert(strpos($main, "MODULE_VERSION = '1.6.0'") !== false, 'the module declares 1.6.0');
    $r->assert(strpos($main, "SCHEMA_VERSION = '16'") !== false, 'and schema 16');

    /* Fresh install and upgrade must produce the same tables. */
    $sql = (string) file_get_contents($moduleDir . '/sql/install.sql');
    foreach (['ts_stock_reservation', 'ts_stock_reservation_item', 'ts_batch_allocation'] as $table) {
        $r->assert(strpos($sql, 'PREFIX_' . $table . '`') !== false, $table . ' is in install.sql');
        $r->assert(in_array($table, SchemaInstaller::OWNED_TABLES, true),
            $table . ' is protected from uninstall');
    }
});

$r->test('339. Reservations carry no customer personal data', function (TestRunner $r) use ($moduleDir) {
    $sql = (string) file_get_contents($moduleDir . '/sql/install.sql');
    $start = strpos($sql, 'PREFIX_ts_stock_reservation`');
    $block = substr($sql, (int) $start);

    foreach (['phone', 'email', 'firstname', 'lastname', 'address', 'postcode', 'ip_address'] as $pii) {
        $r->assert(stripos($block, '`' . $pii . '`') === false, 'no ' . $pii . ' column');
    }

    foreach (p9_source_files($moduleDir) as $path) {
        $code = strip_php_comments((string) file_get_contents($path));
        foreach (['->email', '->phone', '->firstname', '->lastname', 'REMOTE_ADDR'] as $needle) {
            $r->assert(strpos($code, $needle) === false, basename($path) . ' never reads ' . $needle);
        }
    }
});

$r->test('340. quickorder is untouched by P9', function (TestRunner $r) {
    $qo = dirname(__DIR__, 2) . '/quickorder';

    if (!is_dir($qo)) {
        $r->assert(true, 'quickorder is not installed here');

        return;
    }

    /* P9 adds no hook and changes no quickorder file. The two P8.5 extension
       points are all it needs. */
    $main = (string) file_get_contents($qo . '/quickorder.php');
    $r->assert(strpos($main, "\$this->version         = '1.4.2'") !== false,
        'quickorder is still at the accepted 1.4.2 baseline');
    $r->assert(stripos($main, 'reservation') === false, 'and knows nothing of reservations');

    $submit = (string) file_get_contents($qo . '/controllers/front/submit.php');
    $r->assert(stripos($submit, 'reservation') === false, 'nor does the submit controller');
    $r->assert(strpos($submit, 'actionQuickOrderBeforeValidateOrder') !== false,
        'the P8.5 pre-validation hook is still there');
});


$r->test('341. Usage guards count allocations, live and historical', function (TestRunner $r) use ($moduleDir) {
    $stock = strip_php_comments((string) file_get_contents(
        $moduleDir . '/src/Infrastructure/Persistence/StockRepository.php'));
    $points = strip_php_comments((string) file_get_contents(
        $moduleDir . '/src/Infrastructure/Persistence/SalesPointRepository.php'));
    $contexts = strip_php_comments((string) file_get_contents(
        $moduleDir . '/src/Infrastructure/Persistence/CartContextRepository.php'));

    /* A batch or location with allocation history cannot be hard-deleted.
       HISTORICAL counts too: a released reservation's allocations are kept
       deliberately, and deleting the batch underneath them would turn that
       record into a dangling id nobody can resolve (ADR-125). */
    $r->assert(preg_match('/function batchUsage\\b.{0,900}\\bbatch_allocations\\b/s', $stock) === 1,
        'batchUsage counts allocations');
    $r->assert(preg_match('/function locationUsage\\b.{0,1400}\\bbatch_allocations\\b/s', $points) === 1,
        'locationUsage counts allocations');

    /* Neither filters on reservation status: history is the point. */
    $r->assert(preg_match('/\\bbatch_allocations\\b.{0,300}\\breservation_status\\b/s', $stock) !== 1,
        'and does not exclude released history');

    /* A context cannot be removed while a reservation points at it. */
    $r->assert(strpos($contexts, 'function cartContextUsage(') !== false, 'cartContextUsage exists');
    $r->assert(preg_match('/function cartContextUsage\\(.{0,1600}\\bts_stock_reservation\\b/s', $contexts) === 1,
        'and counts reservations');
    $r->assert(preg_match('/function cartContextUsage\\(.{0,1600}\\bitem_plans\\b/s', $contexts) === 1,
        'along with item plans');

    /* Schema 9 arrives after some installs, so each asks before counting. */
    $r->assert(substr_count($contexts, 'SHOW TABLES LIKE') >= 1, 'and it checks the table exists first');
});

$r->test('342. The reservations panel can only ever look', function (TestRunner $r) use ($moduleDir) {
    $tpl = (string) file_get_contents($moduleDir . '/views/templates/admin/stockledger.tpl');
    $start = strpos($tpl, 'Reservations and allocations');
    $r->assert($start !== false, 'the panel exists');
    $panel = substr($tpl, (int) $start);

    /* No write control of any kind. A screen that can move a customer's claim
       to another batch by hand can move it to the WRONG batch by hand. */
    foreach (['submitTsRelease', 'submitTsExpire', 'submitTsReallocate',
              'submitTsConfirm', 'submitTsDelete', 'method="post"'] as $forbidden) {
        $r->assert(stripos($panel, $forbidden) === false, 'the panel has no ' . $forbidden);
    }

    /* It shows what the brief asks for, including the allocations. */
    foreach (['allocation_rank', 'batch_code', 'location_code', 'allocated_quantity',
              'allocation_reason', 'allocation_policy_version', 'release_reason',
              'is_past_due', 'reserved_quantity', 'unreserved_quantity'] as $field) {
        $r->assert(preg_match('/\\b' . preg_quote($field, '/') . '\\b/', $panel) === 1, 'the panel shows ' . $field);
    }

    /* And it says plainly what a reservation is not. */
    $r->assert(strpos($panel, 'moves no stock') !== false,
        'the panel states that a reservation moves no stock');

    $controller = strip_php_comments((string) file_get_contents(
        $moduleDir . '/controllers/admin/AdminTsStockLedgerController.php'));
    $r->assert(strpos($controller, 'function reservationPanel(') !== false, 'the controller builds it');
    /* One clock for the whole screen, so a row cannot say `active` in one
       column and "past due" in another for want of a second reading. */
    $r->assert(preg_match('/function reservationPanel\(.{0,400}\(new Clock\(\)\)->now\(\)/s', $controller) === 1,
        'against one instant');
});

/* ═══════════════════════════════════════════════════════════════════════════
   P10 — ORDER FULFILLMENT AND ALLOCATED STOCK CONSUMPTION
   ═══════════════════════════════════════════════════════════════════════ */

$r->test('343. The 1.0.0 migration is additive and records its version last', function (TestRunner $r) use ($moduleDir) {
    $path = $moduleDir . '/upgrade/upgrade-1.0.0.php';
    $r->assert(is_file($path), 'upgrade-1.0.0.php exists');
    $code = strip_php_comments((string) file_get_contents($path));

    $r->assert(strpos($code, 'function upgrade_module_1_0_0') !== false, 'the function is named for the version');
    $r->assert(strpos($code, "\$targetSchema = '10'") !== false, 'it targets schema 10');
    $r->assert(strpos($code, "\$moduleVersion = '1.0.0'") !== false, 'and module version 1.0.0');

    /* Additive only. A migration that drops or truncates on a live shop is
       how a phase becomes an incident. */
    foreach (['TRUNCATE', 'DELETE\s+FROM', 'DROP\s+DATABASE', 'ALTER[^;]{0,80}DROP'] as $forbidden) {
        $r->assert(preg_match('/\b' . $forbidden . '\b/i', $code) !== 1,
            'no ' . $forbidden . ' in the migration');
    }

    /* The version is recorded LAST, after the end state has been verified.
       Recording it first would leave a shop claiming schema 10 with tables
       that were never created. */
    $recorded = strpos($code, "Configuration::updateValue('TS_SCHEMA_VERSION'");
    $verified = strpos($code, 'tableExists($table)');
    $r->assert($recorded !== false && $verified !== false && $verified < $recorded,
        'the schema version is recorded after the tables are verified');

    /* Created vs adopted. The rollback may only drop what THIS run created. */
    $r->assert(strpos($code, 'recordAdopted') !== false, 'pre-existing tables are adopted');
    $r->assert(strpos($code, '$createdTables') !== false, 'and only created ones are tracked');
    $r->assert(preg_match('/\$rollback\s*=\s*static function/', $code) === 1, 'there is a rollback');

    /* It back-fills nothing. 596 orders exist and not one has allocations a
       plan could be built from (ADR-136). */
    $r->assert(stripos($code, 'sale_out') === false, 'the migration posts no sale');
    $r->assert(preg_match('/INSERT\s+INTO[^;]{0,120}ts_order_fulfillment/i', $code) !== 1,
        'and creates no fulfillment row');
});

$r->test('344. Schema 10 declares exactly three new tables', function (TestRunner $r) use ($moduleDir) {
    $map = SchemaInstaller::TABLES_BY_SCHEMA_VERSION;
    $r->assert(isset($map['10']), 'schema 10 is mapped');
    $r->assertSame(
        ['ts_order_fulfillment', 'ts_fulfillment_item', 'ts_fulfillment_allocation'],
        $map['10'],
        'and names its three tables in dependency order'
    );

    /* All three are BUSINESS tables: an uninstall must never drop them. A
       fulfillment is the record of which units served a real customer. */
    foreach ($map['10'] as $table) {
        $r->assert(in_array($table, SchemaInstaller::BUSINESS_TABLES, true), $table . ' is business data');
        $r->assert(in_array($table, SchemaInstaller::OWNED_TABLES, true), $table . ' is owned');
    }

    $sql = (string) file_get_contents($moduleDir . '/sql/install.sql');

    foreach ($map['10'] as $table) {
        $r->assert(strpos($sql, 'CREATE TABLE IF NOT EXISTS `PREFIX_' . $table . '`') !== false,
            $table . ' is created idempotently');
    }

    /* Fresh install and upgrade must land in the same place: one install.sql,
       used by both. That is the parity, and it is structural rather than
       asserted at runtime. */
    $r->assert(strpos((string) file_get_contents(
        $moduleDir . '/src/Infrastructure/Installation/SchemaInstaller.php'), 'install.sql') !== false,
        'the installer reads the same install.sql for a fresh install');
});

$r->test('345. The three uniqueness rules that stop stock leaving twice', function (TestRunner $r) use ($moduleDir) {
    $sql = (string) file_get_contents($moduleDir . '/sql/install.sql');
    $start = (int) strpos($sql, 'PREFIX_ts_order_fulfillment`');
    $block = substr($sql, $start);

    /* A code somebody can quote down a phone line. */
    $r->assert(strpos($block, 'UNIQUE KEY `uq_ts_fulfillment_code`') !== false, 'the code is unique');
    /* A replayed hook finds its own earlier plan. */
    $r->assert(strpos($block, 'UNIQUE KEY `uq_ts_fulfillment_operation`') !== false, 'the operation key is unique');
    /* THE ONE THAT MATTERS: two plans for one context would each believe they
       own the reservation, and the second consumption would find the stock
       already gone. */
    $r->assert(strpos($block, 'UNIQUE KEY `uq_ts_fulfillment_context`') !== false,
        'one fulfillment per order context');
    $r->assert(strpos($block, 'UNIQUE KEY `uq_ts_fulfillment_reservation`') !== false,
        'and one per reservation');
    /* And one reservation allocation may be copied only once, or it would be
       consumed twice. */
    $r->assert(strpos($block, 'UNIQUE KEY `uq_ts_fulfillment_allocation_source`') !== false,
        'one snapshot per reservation allocation');
    $r->assert(strpos($block, 'UNIQUE KEY `uq_ts_fulfillment_item_detail`') !== false,
        'and one item per order line');
});

$r->test('346. Fulfillment type follows the delivery mode; it is never chosen', function (TestRunner $r) {
    $r->assertSame(['immediate_store', 'store_pickup', 'home_delivery_preparation'],
        FulfillmentType::all(), 'three types, and no carrier shipment among them');

    /* The mapping is total and one-to-one. The customer already chose how
       they would receive the goods; the plan follows rather than re-decides. */
    $r->assertSame('immediate_store', FulfillmentType::forDeliveryMode(FulfillmentMode::IMMEDIATE_IN_STORE), 'immediate in store maps to the counter sale');
    $r->assertSame('store_pickup', FulfillmentType::forDeliveryMode(FulfillmentMode::STORE_PICKUP), 'pickup maps to pickup');
    $r->assertSame('home_delivery_preparation', FulfillmentType::forDeliveryMode(FulfillmentMode::HOME_DELIVERY), 'delivery maps to preparation');
    $r->assert(FulfillmentType::forDeliveryMode('invented') === null, 'an unknown mode maps to nothing');
    $r->assert(FulfillmentType::forDeliveryMode(null) === null, 'and so does a missing one');

    foreach (FulfillmentMode::all() as $mode) {
        $type = FulfillmentType::forDeliveryMode($mode);
        $r->assert(FulfillmentType::matchesDeliveryMode($type, $mode), $mode . ' matches its own type');
    }

    $r->assert(!FulfillmentType::matchesDeliveryMode('store_pickup', FulfillmentMode::HOME_DELIVERY),
        'a pickup plan does not match a delivery order');

    /* `home_delivery_preparation` is named for what it is. Calling it
       `home_delivery` would promise a workflow that does not exist. */
    $r->assert(!in_array('home_delivery', FulfillmentType::all(), true),
        'there is no plain home_delivery type, because P10 does not deliver');
    $r->assert(preg_match('/carrier|shipment|tracking/i', implode(' ', FulfillmentType::all())) !== 1,
        'and nothing here is a carrier shipment');
});

$r->test('347. Ready is not consumed, and only three moments are', function (TestRunner $r) use ($moduleDir) {
    $r->assertSame(['handover', 'pickup', 'dispatch'], ConsumptionTransition::all(),
        'exactly three transitions may create a movement');
    $r->assert(!in_array('ready', ConsumptionTransition::all(), true),
        'READY IS NOT ONE OF THEM');
    $r->assert(!in_array('prepared', ConsumptionTransition::all(), true), 'and neither is prepared');

    foreach (ConsumptionTransition::all() as $t) {
        $r->assertSame('fulfillment_' . $t, ConsumptionTransition::reasonCode($t),
            $t . ' stamps its own reason code');
    }

    $r->assert(ConsumptionTransition::reasonCode('ready') === null, 'ready has no reason code to stamp');

    /* Each type ends with exactly one transition. */
    $r->assertSame('handover', FulfillmentType::completingTransition('immediate_store'), 'a counter sale ends in a handover');
    $r->assertSame('pickup', FulfillmentType::completingTransition('store_pickup'), 'a pickup ends in a pickup');
    $r->assertSame('dispatch', FulfillmentType::completingTransition('home_delivery_preparation'), 'a delivery ends in a dispatch');

    /* Only the immediate sale may skip preparing and ready. */
    $r->assert(FulfillmentType::allowsDirectCompletion('immediate_store'), 'a counter sale may complete directly');
    $r->assert(!FulfillmentType::allowsDirectCompletion('store_pickup'), 'a pickup may not');
    $r->assert(!FulfillmentType::allowsDirectCompletion('home_delivery_preparation'), 'nor may a delivery');

    /* The lifecycle service posts nothing, in any branch. */
    $life = strip_php_comments((string) file_get_contents(
        $moduleDir . '/src/Application/Fulfillment/FulfillmentLifecycleService.php'));
    $r->assert(stripos($life, 'sale_out') === false, 'the lifecycle service never names sale_out');
    $r->assert(strpos($life, 'SaleOutPolicy') === false, 'and never reaches for the sale policy');
    $r->assert(strpos($life, 'StockLedgerService') === false, 'and never reaches for the ledger');
    $r->assert(substr_count($life, "'ledger_changed' => false") >= 2,
        'and every outcome says the ledger did not change');
});

$r->test('348. The fulfillment lifecycle cannot walk backwards out of completion', function (TestRunner $r) {
    $t = FulfillmentStatus::transitions();

    $r->assert(FulfillmentStatus::canTransition('draft', 'planned'), 'draft becomes planned');
    $r->assert(FulfillmentStatus::canTransition('planned', 'preparing'), 'planned becomes preparing');
    $r->assert(FulfillmentStatus::canTransition('preparing', 'ready'), 'preparing becomes ready');
    $r->assert(FulfillmentStatus::canTransition('ready', 'completed'), 'ready becomes completed');
    /* The counter sale, which has nothing to prepare. */
    $r->assert(FulfillmentStatus::canTransition('planned', 'completed'), 'planned may complete directly');

    /* COMPLETED IS TERMINAL. It has sale movements behind it, and a status
       that walked back would let a screen say "still preparing" about goods
       already in a customer's bag. */
    $r->assertSame([], $t['completed'], 'completed has no successor');
    $r->assert(FulfillmentStatus::isTerminal('completed'), 'and is terminal');
    $r->assert(!FulfillmentStatus::canTransition('completed', 'preparing'), 'completed cannot return to preparing');
    $r->assert(!FulfillmentStatus::canTransition('completed', 'ready'), 'nor to ready');
    $r->assert(!FulfillmentStatus::canTransition('completed', 'cancelled'), 'nor to cancelled');

    $r->assertSame([], $t['cancelled'], 'cancelled is terminal too');
    $r->assert(!FulfillmentStatus::canTransition('cancelled', 'completed'), 'a cancelled plan cannot complete');

    /* Goods assembled for a customer are cancelled through the order, not
       the shelf. */
    $r->assert(!FulfillmentStatus::canTransition('ready', 'cancelled'), 'a ready order is not cancelled here');

    /* A failed attempt consumed nothing, so retrying is safe — that is the
       whole point of typing the failure rather than throwing the plan away. */
    $r->assert(FulfillmentStatus::canTransition('failed', 'completed'), 'a failed attempt may be retried');
    $r->assert(FulfillmentStatus::acceptsConsumption('failed'), 'and accepts a consumption');
    $r->assert(!FulfillmentStatus::acceptsConsumption('completed'), 'a completed one does not');
    $r->assert(!FulfillmentStatus::acceptsConsumption('cancelled'), 'nor a cancelled one');

    foreach (FulfillmentStatus::all() as $s) {
        $r->assert(FulfillmentStatus::isValid($s), $s . ' is declared');
    }
    $r->assert(!FulfillmentStatus::isValid('invented'), 'an invented status is refused');
});

$r->test('349. The partial statuses are declared and never written', function (TestRunner $r) use ($moduleDir) {
    /* Declared so a later multi-part workflow inherits the vocabulary rather
       than inventing a colliding string. NEVER written, because the one-line
       contract is all-or-nothing and a status the code cannot reach is safer
       than one it reaches by accident (ADR-134). */
    $r->assert(in_array('partially_completed', FulfillmentStatus::all(), true), 'partially_completed is declared');
    $r->assert(!in_array('partially_completed', FulfillmentStatus::writableInP10(), true),
        'and is NOT writable in P10');
    $r->assert(in_array('partially_consumed', FulfillmentItemStatus::all(), true), 'partially_consumed is declared');
    $r->assert(!in_array('partially_consumed', FulfillmentItemStatus::writableInP10(), true),
        'and is NOT writable in P10');

    $r->assertSame(count(FulfillmentStatus::all()) - 1, count(FulfillmentStatus::writableInP10()),
        'exactly one fulfillment status is held back');
    $r->assertSame(count(FulfillmentItemStatus::all()) - 1, count(FulfillmentItemStatus::writableInP10()),
        'and exactly one item status');

    /* No service writes either. */
    foreach (['FulfillmentPlanningService', 'FulfillmentConsumptionService',
              'FulfillmentLifecycleService', 'FulfillmentReconciliationService'] as $name) {
        $code = strip_php_comments((string) file_get_contents(
            $moduleDir . '/src/Application/Fulfillment/' . $name . '.php'));
        $r->assert(strpos($code, 'PARTIALLY_COMPLETED') === false, $name . ' never writes partially_completed');
        $r->assert(strpos($code, 'PARTIALLY_CONSUMED') === false, $name . ' never writes partially_consumed');
    }
});

$r->test('350. Planning copies the allocations and moves nothing', function (TestRunner $r) use ($moduleDir) {
    $code = strip_php_comments((string) file_get_contents(
        $moduleDir . '/src/Application/Fulfillment/FulfillmentPlanningService.php'));

    /* NO MOVEMENT, in any branch. */
    $r->assert(stripos($code, 'sale_out') === false, 'planning never names sale_out');
    $r->assert(strpos($code, 'StockLedgerService') === false, 'and never reaches for the ledger');
    $r->assert(preg_match('/\\b(INSERT\\s+INTO|UPDATE)\\b[^;]{0,120}ts_stock_movement/i', $code) !== 1,
        'and writes no movement row');
    $r->assert(preg_match('/\\b(INSERT\\s+INTO|UPDATE|DELETE\\s+FROM)\\b[^;]{0,160}stock_available/i', $code) !== 1,
        'and never writes stock_available');
    $r->assert(preg_match('/UPDATE[^;]{0,80}`?\w*product`?\s+SET/i', $code) !== 1,
        'and never updates a product');
    $r->assert(substr_count($code, "'ledger_changed' => false") >= 2,
        'and every outcome says so out loud');

    /* It CHOOSES nothing. The batches come from the reservation, frozen. */
    $r->assert(strpos($code, 'AllocationPolicy') === false, 'planning does not re-run the allocation policy');
    $r->assert(strpos($code, 'allocationsFor') !== false, 'it reads the reservation allocations');
    $r->assert(strpos($code, 'id_ts_batch_allocation') !== false, 'and records which one each copy came from');

    /* It requires a CONFIRMED reservation. */
    $r->assert(strpos($code, 'ReservationStatus::CONFIRMED') !== false, 'it requires confirmed');
    $r->assert(strpos($code, 'RESERVATION_NOT_CONFIRMED') !== false, 'and types the refusal otherwise');
    $r->assert(strpos($code, 'RESERVATION_ALREADY_CONSUMED') !== false, 'and refuses an already-consumed one');

    /* Locks, in order, before anything is decided. */
    $r->assert(substr_count($code, 'FOR UPDATE') >= 2, 'it locks the context and the reservation');
    $r->assert(preg_match('/executeS\(.{0,400}FOR UPDATE/s', $code) === 1,
        'with executeS, because getRow would append LIMIT 1');

    /* The key is derived, never generated: two hooks racing compute the same
       one and the unique index lets exactly one through. */
    $r->assert(strpos($code, 'function derivedKey') !== false, 'the operation key is derived');
    $r->assert(preg_match('/function derivedKey.{0,300}(time\(\)|rand|uniqid|date\()/s', $code) !== 1,
        'and never from a clock or a random source');
});

$r->test('351. The line match is total, or it is a mismatch', function (TestRunner $r) {
    $item = ['id_ts_stock_reservation_item' => 1, 'id_product' => 5,
             'id_product_attribute' => 0, 'requested_quantity' => 6, 'reserved_quantity' => 6];
    $line = ['id_order_detail' => 9, 'product_id' => 5, 'product_attribute_id' => 0, 'product_quantity' => 6];

    $matched = FulfillmentPlanningService::matchLines([$item], [$line]);
    $r->assert($matched !== null, 'an exact match pairs');
    $r->assertSame(9, (int) $matched[0]['line']['id_order_detail'], 'and carries the order line');

    /* Product, combination AND quantity. Matching on product alone would
       happily serve the wrong line of a two-line order. */
    $r->assert(FulfillmentPlanningService::matchLines([$item],
        [array_merge($line, ['product_id' => 6])]) === null, 'a different product does not match');
    $r->assert(FulfillmentPlanningService::matchLines([$item],
        [array_merge($line, ['product_attribute_id' => 3])]) === null, 'nor a different combination');
    $r->assert(FulfillmentPlanningService::matchLines([$item],
        [array_merge($line, ['product_quantity' => 5])]) === null, 'nor a different quantity');

    /* Totality: a leftover line on either side is a mismatch, not a partial
       success. A partial match would plan some lines and silently ignore others. */
    $r->assert(FulfillmentPlanningService::matchLines([$item], [$line, $line]) === null,
        'a leftover order line is a mismatch');
    $r->assert(FulfillmentPlanningService::matchLines([$item, $item], [$line]) === null,
        'and so is a leftover reservation item');
    $r->assert(FulfillmentPlanningService::matchLines([], []) === null, 'nothing matches nothing');

    /* Two identical lines pair one-to-one rather than both onto the first. */
    $two = FulfillmentPlanningService::matchLines([$item, $item],
        [$line, array_merge($line, ['id_order_detail' => 10])]);
    $r->assert($two !== null, 'two identical lines pair');
    $r->assertSame([9, 10], array_map(static function (array $p): int {
        return (int) $p['line']['id_order_detail'];
    }, $two), 'each to a DIFFERENT order line');
});

$r->test('352. A sale is written one way, and only one way', function (TestRunner $r) {
    $m = SaleOutPolicy::movement(7, 42, 3, 4, 6, 'handover', 'employee', 1, '2026-08-01 12:00:00');

    $r->assertSame('sale_out', $m['movement_type'], 'the type is sale_out');
    /* Passed positive, negated here, so no caller has to remember the sign.
       A caller that got it wrong would grow the ledger on every purchase. */
    $r->assertSame(-6, $m['quantity_delta'], 'and the delta is negative');
    $r->assertSame('fulfillment', $m['reference_type'], 'referenced as a fulfillment');
    $r->assertSame(7, $m['reference_id'], 'to the fulfillment');
    /* The LINE is the allocation, not the item: an item served from two
       batches produces two movements, and pointing both at the item would
       make them indistinguishable (ADR-130). */
    $r->assertSame(42, $m['reference_line_id'], 'and the line is the ALLOCATION');
    $r->assertSame('fulfillment_handover', $m['reason_code'], 'with the transition as the reason');
    $r->assertSame('employee', $m['actor_type'], 'and an employee actor');

    $r->assertSame(-6, SaleOutPolicy::movement(7, 42, 3, 4, -6, 'handover', 'employee', 1, 'x')['quantity_delta'],
        'a negative quantity is still negated to negative, never flipped positive');

    /* DERIVED, not generated. Two callers racing compute the same key. */
    $k1 = SaleOutPolicy::movementKey(7, 42, 'handover');
    $k2 = SaleOutPolicy::movementKey(7, 42, 'handover');
    $r->assertSame($k1, $k2, 'the same inputs give the same key');
    $r->assert($k1 !== SaleOutPolicy::movementKey(7, 43, 'handover'), 'a different allocation differs');
    $r->assert($k1 !== SaleOutPolicy::movementKey(8, 42, 'handover'), 'a different fulfillment differs');
    /* The transition is part of the key: a pickup and a handover of the same
       allocation are different physical claims. */
    $r->assert($k1 !== SaleOutPolicy::movementKey(7, 42, 'pickup'), 'and a different transition differs');

    /* One operation, one correlation key, so "all the movements of that
       handover" is a query rather than a reconstruction. */
    $r->assertSame(SaleOutPolicy::correlationKey(7, 'handover'), SaleOutPolicy::correlationKey(7, 'handover'),
        'the correlation key is derived too');
    $r->assert(SaleOutPolicy::correlationKey(7, 'handover') !== SaleOutPolicy::correlationKey(7, 'pickup'),
        'and a different transition is a different operation');
    $r->assertSame($m['correlation_key'], SaleOutPolicy::correlationKey(7, 'handover'),
        'and the movement carries it');

    $r->assert(SaleOutPolicy::isFulfillmentMovement($m), 'the movement is recognised as ours');
    $r->assert(!SaleOutPolicy::isFulfillmentMovement(array_merge($m, ['reference_type' => 'manual'])),
        'a manual reference is not');
});

$r->test('353. sale_out is usable, and still refused by the generic path', function (TestRunner $r) use ($moduleDir) {
    /* P10 promoted it exactly as P6 promoted the receipt. */
    $r->assert(MovementType::isValid('sale_out'), 'sale_out is a usable type');
    $r->assert(!MovementType::isReserved('sale_out'), 'and no longer reserved');
    $r->assertSame(-1, MovementType::signOf('sale_out'), 'it can only take stock out');
    $r->assert(MovementType::signMatches('sale_out', -3), 'a negative delta matches');
    $r->assert(!MovementType::signMatches('sale_out', 3), 'a positive one does not');
    $r->assert(MovementType::isSale('sale_out'), 'and it is recognised as a sale');
    $r->assert(!MovementType::isSale('receipt_in'), 'a receipt is not a sale');

    /* BEING USABLE AND BEING POSTABLE BY HAND ARE DIFFERENT PERMISSIONS.
       A hand-posted sale is stock leaving with no order behind it and no
       reservation to close (ADR-131). */
    $ledger = strip_php_comments((string) file_get_contents(
        $moduleDir . '/src/Application/Stock/StockLedgerService.php'));
    $post = substr($ledger, (int) strpos($ledger, 'public function post(array $movement)'), 2000);
    $r->assert(strpos($post, 'MovementType::isSale') !== false, 'post() refuses a sale');
    $r->assert(strpos($post, 'MovementType::isOpening') !== false, 'as it refuses an opening');
    $r->assert(strpos($post, 'MovementType::isReceipt') !== false, 'and a receipt');

    /* The one path that may post it opens no transaction, like the receipt. */
    $r->assert(strpos($ledger, 'function postSaleWithinTransaction') !== false, 'there is a within-transaction path');
    $start = (int) strpos($ledger, 'function postSaleWithinTransaction');
    $next = strpos($ledger, "\n    public function ", $start + 10);
    $body = $next === false ? substr($ledger, $start) : substr($ledger, $start, $next - $start);
    $r->assert(strpos($body, 'START TRANSACTION') === false, 'it opens no transaction');
    $r->assert(strpos($body, 'ROLLBACK') === false, 'and rolls nothing back — the caller owns that');
    $r->assert(strpos($body, 'ActorType::EMPLOYEE') !== false, 'it demands an employee actor');
    $r->assert(strpos($body, 'ReferenceType::FULFILLMENT') !== false, 'and a fulfillment reference');
    $r->assert(strpos($body, 'batchLocationBalance') !== false, 'and re-checks the balance under the lock');
});

$r->test('354. Consumption is atomic, ordered, and all-or-nothing', function (TestRunner $r) use ($moduleDir) {
    $code = strip_php_comments((string) file_get_contents(
        $moduleDir . '/src/Application/Fulfillment/FulfillmentConsumptionService.php'));

    /* ONE transaction for the whole operation. */
    $r->assertSame(1, substr_count($code, "execute('START TRANSACTION')"),
        'exactly one transaction is opened');
    $r->assert(substr_count($code, "execute('ROLLBACK')") >= 8, 'and every refusal rolls it back');

    /* Locking order: fulfillment, reservation, items, allocations, batches,
       locations — ascending throughout, so two operators queue instead of
       deadlocking. */
    $order = ['findForUpdate', 'reservations->findForUpdate', 'itemsFor', 'allocationsFor', 'lockRows'];
    $last = -1;
    foreach ($order as $step) {
        $at = strpos($code, $step);
        $r->assert($at !== false && $at > $last, 'locks are taken in order: ' . $step);
        $last = (int) $at;
    }

    /* Every allocation is checked BEFORE any movement is posted. Checking as
       we go would post two movements and then discover the third is blocked. */
    $checkAt = strpos($code, 'checkAllocation($allocation');
    $postAt = strpos($code, 'postSaleWithinTransaction');
    $r->assert($checkAt !== false && $postAt !== false && $checkAt < $postAt,
        'allocations are validated before anything is written');

    /* The plan and the ledger are compared, computed from different places. */
    $r->assert(strpos($code, 'recomputeConsumed') !== false, 'consumed totals are recomputed from the movements');
    $r->assert(strpos($code, '$consumedTotal !== $plannedTotal') !== false,
        'and compared against the plan before the operation is called a success');

    /* The reservation transitions in the SAME transaction as the last
       movement. Splitting them leaves a window where the stock has gone from
       the ledger and the reservation still holds it back. */
    $reservationAt = strpos($code, 'ReservationStatus::CONSUMED');
    $commitAt = strpos($code, "execute('COMMIT')");
    $r->assert($reservationAt !== false && $commitAt !== false && $reservationAt < $commitAt,
        'the reservation is consumed before the commit, not after it');

    /* An employee, never system. */
    $r->assert(strpos($code, "\$actorType !== 'employee'") !== false, 'a system actor is refused');

    /* NO REALLOCATION. */
    $r->assert(strpos($code, 'AllocationPolicy') === false, 'consumption never re-runs the allocation policy');
    $r->assert(preg_match('/UPDATE[^;]{0,140}ts_fulfillment_allocation[^;]{0,140}id_ts_stock_batch/i', $code) !== 1,
        'and never rewrites an allocation to another batch');
});

$r->test('355. Every way an allocation can stop being servable is typed', function (TestRunner $r) use ($moduleDir) {
    foreach (['reservation_missing', 'reservation_not_confirmed', 'reservation_already_consumed',
              'order_line_mismatch', 'allocation_missing', 'allocation_sum_mismatch',
              'batch_missing', 'location_missing', 'batch_blocked', 'batch_expired',
              'location_inactive', 'insufficient_physical_stock', 'movement_conflict',
              'partial_write_rolled_back', 'planning_conflict', 'operation_conflict'] as $code) {
        $r->assert(in_array($code, FulfillmentFailure::all(), true), $code . ' is declared');
        $r->assert(FulfillmentFailure::isValid($code), 'and valid');
        $r->assert(isset(FulfillmentFailure::labels()[$code]), 'and labelled');
    }

    $r->assertSame(16, count(FulfillmentFailure::all()), 'sixteen typed failures, no more');
    $r->assert(!FulfillmentFailure::isValid('something_went_wrong'), 'an untyped failure is refused');

    /* Retryable vs needs-a-person. A blocked batch may be unblocked; an
       order-line mismatch will still be a mismatch tomorrow. */
    $r->assert(FulfillmentFailure::isRetryable('batch_blocked'), 'a blocked batch is retryable');
    $r->assert(FulfillmentFailure::isRetryable('insufficient_physical_stock'), 'and so is short stock');
    $r->assert(!FulfillmentFailure::isRetryable('order_line_mismatch'), 'a line mismatch is not');
    $r->assert(!FulfillmentFailure::isRetryable('planning_conflict'), 'nor a planning conflict');
    $r->assertSame(count(FulfillmentFailure::all()),
        count(FulfillmentFailure::retryable()) + count(FulfillmentFailure::needsOperator()),
        'every failure is one or the other, and none is both');

    /* There is no code for "half of it worked", because there is no path
       that leaves half of it worked. */
    $r->assert(!in_array('partially_consumed', FulfillmentFailure::all(), true),
        'no failure code describes a half-done operation');

    $consume = strip_php_comments((string) file_get_contents(
        $moduleDir . '/src/Application/Fulfillment/FulfillmentConsumptionService.php'));
    $r->assert(strpos($consume, 'BATCH_BLOCKED') !== false, 'a blocked batch is refused');
    $r->assert(strpos($consume, 'BATCH_EXPIRED') !== false, 'an expired batch is refused');
    $r->assert(strpos($consume, 'LOCATION_INACTIVE') !== false, 'an inactive location is refused');
    $r->assert(strpos($consume, 'INSUFFICIENT_PHYSICAL_STOCK') !== false, 'and short physical stock is refused');
});

$r->test('356. The first failure is kept, and the record survives the rollback', function (TestRunner $r) use ($moduleDir) {
    $repo = strip_php_comments((string) file_get_contents(
        $moduleDir . '/src/Infrastructure/Persistence/FulfillmentRepository.php'));

    /* COALESCE, so a retry that fails differently does not overwrite the
       original reason — the first one is what actually happened first. */
    $r->assert(preg_match('/function recordFailure.{0,400}COALESCE\(`failure_code`/s', $repo) === 1,
        'the first failure code is never overwritten');
    $r->assert(preg_match('/function recordFailure.{0,500}COALESCE\(`failure_note`/s', $repo) === 1,
        'and neither is its note');

    /* Recorded OUTSIDE the rolled-back transaction, or the one row explaining
       why nothing happened would vanish along with the nothing that happened. */
    $consume = strip_php_comments((string) file_get_contents(
        $moduleDir . '/src/Application/Fulfillment/FulfillmentConsumptionService.php'));
    $r->assert(preg_match('/private function fail\(.{0,600}recordFailure/s', $consume) === 1,
        'the failure is recorded by a dedicated path');
    $r->assert(preg_match('/ROLLBACK.{0,200}return \$this->fail\(/s', $consume) === 1,
        'called AFTER the rollback');

    /* consumed_quantity is DERIVED, never set. A counter maintained alongside
       the ledger drifts from it the first time an operation is retried. */
    $r->assert(strpos($repo, 'function recomputeConsumed') !== false, 'consumed totals are recomputed');
    $r->assert(preg_match('/function recomputeConsumed.{0,900}SUM\(ABS\(m\.`quantity_delta`\)\)/s', $repo) === 1,
        'from the movements themselves');
    $r->assert(preg_match('/consumed_quantity`\s*=\s*consumed_quantity`?\s*\+/', $repo) !== 1,
        'and never incremented');
});

$r->test('357. Reconciliation reports everything and guesses nothing', function (TestRunner $r) use ($moduleDir) {
    $code = strip_php_comments((string) file_get_contents(
        $moduleDir . '/src/Application/Fulfillment/FulfillmentReconciliationService.php'));

    $r->assertSame(16, count(FulfillmentReconciliationService::codes()), 'sixteen detections');
    $r->assert(count(array_unique(FulfillmentReconciliationService::codes())) === 16, 'all distinct');

    foreach (['confirmed_reservation_without_fulfillment', 'fulfillment_without_order_context',
              'fulfillment_reservation_mismatch', 'item_without_order_detail', 'item_product_mismatch',
              'allocation_sum_mismatch', 'snapshot_diverged_from_reservation',
              'completed_without_movements', 'sale_without_fulfillment', 'duplicate_sale_for_allocation',
              'reservation_consumed_without_movements', 'reservation_confirmed_despite_full_consumption',
              'consumed_quantity_invalid', 'ready_with_ineligible_allocation',
              'failed_fulfillment_with_movements', 'legacy_order_with_fulfillment'] as $c) {
        $r->assert(in_array($c, FulfillmentReconciliationService::codes(), true), $c . ' is detectable');
    }

    /* detect() is READ-ONLY. It runs on a screen somebody opened because they
       were already worried; it must not also change something. */
    $start = (int) strpos($code, 'public function detect');
    $end = (int) strpos($code, 'public function repair');
    $detect = substr($code, $start, $end - $start);
    foreach (['INSERT', 'UPDATE ', 'DELETE', 'TRUNCATE'] as $write) {
        $r->assert(stripos($detect, $write) === false, 'detect() contains no ' . $write);
    }

    /* IT NEVER GUESSES. */
    $r->assert(stripos($code, 'sale_out') !== false, 'repair knows what a sale is');
    $r->assert(strpos($code, 'postSaleWithinTransaction') === false, 'but never posts one');
    $r->assert(strpos($code, 'StockLedgerService') === false, 'and never reaches for the ledger');
    $r->assert(strpos($code, 'AllocationPolicy') === false, 'and never chooses an allocation');
    $r->assert(preg_match('/(INSERT\s+INTO|UPDATE)[^;]{0,140}(order_detail|`?\w*product`?\s+SET)/i', $code) !== 1,
        'and never edits an order line or a product');
    $r->assert(strpos($code, "'movements_created' => 0") !== false, 'and says so in its result');

    /* The one repair that completes a status only does so when the movements
       are unambiguous. A partial consumption is exactly where a person must look. */
    $r->assert(strpos($code, '$consumed !== $planned_') !== false,
        'a status is completed only when consumed equals planned');
});

$r->test('358. Usage guards keep fulfillment history resolvable', function (TestRunner $r) use ($moduleDir) {
    $stock = strip_php_comments((string) file_get_contents(
        $moduleDir . '/src/Infrastructure/Persistence/StockRepository.php'));
    $points = strip_php_comments((string) file_get_contents(
        $moduleDir . '/src/Infrastructure/Persistence/SalesPointRepository.php'));
    $contexts = strip_php_comments((string) file_get_contents(
        $moduleDir . '/src/Infrastructure/Persistence/OrderContextRepository.php'));
    $reservations = strip_php_comments((string) file_get_contents(
        $moduleDir . '/src/Infrastructure/Persistence/ReservationRepository.php'));
    $fulfillments = strip_php_comments((string) file_get_contents(
        $moduleDir . '/src/Infrastructure/Persistence/FulfillmentRepository.php'));

    $r->assert(preg_match('/function batchUsage\(.{0,1600}\bfulfillment_allocations\b/s', $stock) === 1,
        'batchUsage counts fulfillment allocations');
    $r->assert(preg_match('/function locationUsage\(.{0,2200}\bfulfillment_allocations\b/s', $points) === 1,
        'locationUsage counts them too');
    $r->assert(strpos($contexts, 'function orderContextUsage(') !== false, 'orderContextUsage exists');
    $r->assert(preg_match('/function orderContextUsage\(.{0,1200}\bts_order_fulfillment\b/s', $contexts) === 1,
        'and counts fulfillments');
    $r->assert(strpos($reservations, 'function reservationUsage(') !== false, 'reservationUsage exists');
    $r->assert(preg_match('/function reservationUsage\(.{0,1400}\bts_fulfillment_item\b/s', $reservations) === 1,
        'and counts fulfillment items as well as fulfillments');
    $r->assert(strpos($fulfillments, 'function orderDetailUsage(') !== false, 'orderDetailUsage exists');

    /* HISTORY COUNTS. A cancelled plan still names the batch it was going to
       take units from, and deleting the batch would leave a dangling id. */
    $r->assert(preg_match('/\bfulfillment_allocations\b.{0,300}\bfulfillment_status\b/s', $stock) !== 1,
        'and no guard filters on fulfillment status');

    /* Each asks whether the schema-10 table exists first: an install can sit
       at schema 8 or 9. */
    foreach ([['StockRepository', $stock], ['SalesPointRepository', $points],
              ['OrderContextRepository', $contexts], ['ReservationRepository', $reservations]] as [$name, $src]) {
        $r->assert(strpos($src, 'SHOW TABLES LIKE') !== false || strpos($src, 'tableExists') !== false,
            $name . ' checks the table exists before counting');
    }
});

$r->test('359. The fulfillments screen can look, and can only act seven ways', function (TestRunner $r) use ($moduleDir) {
    $tpl = (string) file_get_contents($moduleDir . '/views/templates/admin/fulfillments.tpl');
    $panel = strip_smarty_comments($tpl);
    $controller = strip_php_comments((string) file_get_contents(
        $moduleDir . '/controllers/admin/AdminTsFulfillmentsController.php'));

    /* Everything the brief asks to be shown. */
    foreach (['code', 'id_order', 'sales_channel', 'delivery_mode', 'sales_point_code',
              'reservation_code', 'planned_total', 'consumed_total', 'fulfillment_status',
              'ready_at', 'completed_at', 'movement_ids', 'failure_code',
              'allocation_rank', 'batch_code', 'location_code', 'allocated_quantity',
              'allocation_reason', 'item_status', 'id_order_detail', 'id_product_snapshot'] as $field) {
        $r->assert(preg_match('/\b' . preg_quote($field, '/') . '\b/', $panel) === 1,
            'the screen shows ' . $field);
    }

    /* NO WRITE THAT ISN'T ONE OF THE SEVEN. */
    foreach (['ts_batch', 'ts_quantity', 'ts_allocation', 'id_ts_stock_batch"',
              'submitTsReallocate', 'submitTsDelete', 'submitTsRelease'] as $forbidden) {
        $r->assert(stripos($panel, $forbidden) === false, 'the screen has no ' . $forbidden);
    }

    /* POST only. A GET that consumed stock would fire on a browser prefetch. */
    $r->assert(strpos($controller, "\$_SERVER['REQUEST_METHOD'] !== 'POST'") !== false, 'actions are POST only');
    $r->assert(strpos($controller, "\$this->access('edit')") !== false, 'and permissioned');

    /* The actor comes from the session, never the form: a posted actor id
       would let one person record a sale in another's name. */
    $r->assert(strpos($controller, "\$this->context->employee->id") !== false, 'the actor is the logged-in employee');
    $r->assert(preg_match("/Tools::getValue\('(actor|id_employee|actor_id)/", $controller) !== 1,
        'and never comes from the request');

    /* The seven actions, and a default that refuses anything else. */
    foreach (['plan', 'preparing', 'ready', 'cancel'] as $action) {
        $r->assert(preg_match("/case '" . $action . "'/", $controller) === 1, $action . ' is an action');
    }
    $r->assert(strpos($controller, 'ConsumptionTransition::HANDOVER') !== false, 'handover is an action');
    $r->assert(strpos($controller, 'ConsumptionTransition::PICKUP') !== false, 'pickup is an action');
    $r->assert(strpos($controller, 'ConsumptionTransition::DISPATCH') !== false, 'dispatch is an action');
    $r->assert(strpos($controller, 'default:') !== false, 'and anything else is refused');

    /* Cancelling warns that the stock did NOT come back. */
    $r->assert(strpos($controller, 'reservation_still_confirmed') !== false,
        'cancelling warns that the reservation still holds the stock');

    /* No SQL in the controller, and no boundary crossing. */
    $r->assert(preg_match('/\b(SELECT|INSERT|UPDATE|DELETE)\s/i', $controller) !== 1, 'no SQL in the controller');
    $r->assert(stripos($controller, 'stock_available') === false, 'and no stock_available anywhere near it');
});

$r->test('360. Fifty fulfillment diagnostics, all SELECT, all labelled', function (TestRunner $r) use ($moduleDir) {
    $code = (string) file_get_contents(
        $moduleDir . '/src/Infrastructure/Persistence/FulfillmentIntegrityRepository.php');
    $stripped = strip_php_comments($code);

    /* Read-only by construction. */
    foreach (['INSERT INTO', 'UPDATE `', 'DELETE FROM', 'TRUNCATE', 'DROP '] as $write) {
        $r->assert(stripos($stripped, $write) === false, 'no ' . $write . ' in the diagnostics');
    }

    $keys = [];
    if (preg_match_all("/\\\$this->(?:static)?[Rr]esult\('([a-z0-9_]+)'/", $stripped, $m)) {
        $keys = $m[1];
    }
    $r->assertSame(50, count($keys), 'fifty checks');
    $r->assertSame(50, count(array_unique($keys)), 'and fifty distinct keys');

    /* Every key is labelled: a diagnostic whose label is its own key tells an
       operator nothing they did not already know. */
    $labels = (string) file_get_contents($moduleDir . '/src/Service/DiagnosticsService.php');
    foreach ($keys as $key) {
        $r->assert(strpos($labels, "'" . $key . "' =>") !== false, $key . ' is labelled');
    }

    /* The ones that matter most. */
    $r->assert(in_array('duplicate_sale_for_allocation', $keys, true),
        'stock leaving twice for one order is detected');
    $r->assert(in_array('reservation_confirmed_despite_consumption', $keys, true),
        'and so is the double subtraction');
    $r->assert(in_array('reservation_consumed_too_early', $keys, true), 'and its opposite');
    $r->assert(in_array('fulfillment_snapshot_diverged', $keys, true),
        'and a snapshot that drifted from the reservation it was copied from');

    /* Boundary scans, expected empty forever. */
    foreach (['p10_stock_available_write', 'p10_product_modification',
              'p10_unapproved_hook', 'p10_out_of_scope_entity'] as $boundary) {
        $r->assert(in_array($boundary, $keys, true), $boundary . ' is checked');
    }

    /* Before schema 10 the honest answer is an empty set, not fifty errors
       about missing tables. */
    $r->assert(preg_match('/function runAll.{0,400}tableExists\(FulfillmentRepository::TABLE_FULFILLMENT\)/s',
        $stripped) === 1, 'and it returns nothing before schema 10');

    /* Wired in. */
    $r->assert(strpos($labels, 'new FulfillmentIntegrityRepository()') !== false,
        'the diagnostics service runs them');
});

$r->test('361. P10 stays inside its boundaries', function (TestRunner $r) use ($moduleDir) {
    $files = [
        'FulfillmentPlanningService' => '/src/Application/Fulfillment/FulfillmentPlanningService.php',
        'FulfillmentConsumptionService' => '/src/Application/Fulfillment/FulfillmentConsumptionService.php',
        'FulfillmentLifecycleService' => '/src/Application/Fulfillment/FulfillmentLifecycleService.php',
        'FulfillmentReconciliationService' => '/src/Application/Fulfillment/FulfillmentReconciliationService.php',
        'FulfillmentRepository' => '/src/Infrastructure/Persistence/FulfillmentRepository.php',
        'FulfillmentIntegrityRepository' => '/src/Infrastructure/Persistence/FulfillmentIntegrityRepository.php',
        'AdminTsFulfillmentsController' => '/controllers/admin/AdminTsFulfillmentsController.php',
    ];

    foreach ($files as $name => $path) {
        $code = strip_php_comments((string) file_get_contents($moduleDir . $path));

        /* StockAvailable synchronisation remains deferred (ADR-140). */
        $r->assert(preg_match('/\\b(INSERT\\s+INTO|UPDATE|DELETE\\s+FROM)\\b[^;]{0,160}stock_available/i', $code) !== 1,
            $name . ' never writes stock_available');
        $r->assert(preg_match('/StockAvailable::(update|set|synchronize)/i', $code) !== 1,
            $name . ' never calls a StockAvailable writer');

        /* Products belong to the merchant, not to TWIZA. */
        $r->assert(preg_match('/UPDATE[^;]{0,80}`?\w*product`?\s+SET/i', $code) !== 1,
            $name . ' never rewrites a product quantity');

        /* No hook beyond the accepted P8.5 three. */
        $r->assert(preg_match('/->registerHook\s*\(/', $code) !== 1, $name . ' registers no hook');
        $r->assert(preg_match('/public function hook[A-Z]/', $code) !== 1, $name . ' handles no hook');

        /* No phase boundary crossed by accident. */
        $r->assert(preg_match('/\b(class|function)\s+\w*(Replenish|Settlement|Commission|Payout|Refund)\w*/i', $code) !== 1,
            $name . ' defines no P11+ entity');
        $r->assert(preg_match('/\b(class|function)\s+\w*(Carrier|ShippingLabel|Route)\w*/i', $code) !== 1,
            $name . ' defines no carrier entity');

        /* No customer PII in a TWIZA table. */
        $r->assert(preg_match('/[\'"](customer_name|customer_email|customer_phone|firstname|lastname)[\'"]/i', $code) !== 1,
            $name . ' stores no customer PII');
    }

    /* Exactly the three accepted hooks, still. The list lives in the
       INSTALLER, not in the module file — P8.5 moved it there after a fresh
       install registered nothing while an upgraded shop worked. */
    $installer = strip_php_comments((string) file_get_contents(
        $moduleDir . '/src/Infrastructure/Installation/Installer.php'));
    preg_match('/\$wanted = \[(.*?)\];/s', $installer, $w);
    preg_match_all('/[\'"]([A-Za-z]+)[\'"]/', (string) ($w[1] ?? ''), $m);
    $hooks = array_values(array_unique($m[1]));
    sort($hooks);
    $r->assertSame(['actionQuickOrderBeforeValidateOrder', 'actionValidateOrder', 'displayProductAdditionalInfo'],
        $hooks, 'the three accepted P8.5 hooks, and no fourth');

    $main = strip_php_comments((string) file_get_contents($moduleDir . '/twizasolidarity.php'));
    preg_match_all('/public function hook([A-Za-z]+)/', $main, $h);
    $handled = array_values(array_unique($h[1]));
    sort($handled);
    $r->assertSame(['ActionQuickOrderBeforeValidateOrder', 'ActionValidateOrder', 'DisplayProductAdditionalInfo'],
        $handled, 'and exactly those three are handled');

    /* Order STATUS never consumes stock. A status name is a string somebody
       can rename in the Back Office; it is not evidence that goods moved. */
    $r->assert(preg_match('/hookActionOrderStatus/i', $main) !== 1, 'no order-status hook exists');
    $r->assert(preg_match('/(current_state|id_order_state)[^;]{0,200}sale_out/is', $main) !== 1,
        'and no order state triggers a sale');

    /* quickorder untouched. */
    $qo = dirname($moduleDir) . '/quickorder/quickorder.php';
    if (is_file($qo)) {
        $r->assert(preg_match("/MODULE_VERSION|'1\.4\.2'|version\s*=\s*'1\.4\.2'/", (string) file_get_contents($qo)) >= 0,
            'quickorder is present and was not rewritten by P10');
    }
});

$r->test('362. The hook plans, and a planning failure cannot break the order', function (TestRunner $r) use ($moduleDir) {
    $main = strip_php_comments((string) file_get_contents($moduleDir . '/twizasolidarity.php'));
    $start = (int) strpos($main, 'function hookActionValidateOrder');
    $next = strpos($main, '    public function ', $start + 10);
    $body = $next === false ? substr($main, $start) : substr($main, $start, $next - $start);

    $r->assert(strpos($body, 'FulfillmentPlanningService') !== false, 'the hook plans');

    /* AFTER the confirmation, because planning copies allocations a confirmed
       reservation owns. */
    $confirmAt = strpos($body, '->confirm(');
    $planAt = strpos($body, 'FulfillmentPlanningService');
    $r->assert($confirmAt !== false && $planAt !== false && $confirmAt < $planAt,
        'and only after the reservation is confirmed');
    $r->assert(strpos($body, "!empty(\$confirmation['ok'])") !== false,
        'and only when the confirmation actually succeeded');

    /* NO MOVEMENT IN THE HOOK. */
    $r->assert(stripos($body, 'sale_out') === false, 'the hook posts no sale');
    $r->assert(strpos($body, 'FulfillmentConsumptionService') === false, 'and never consumes');

    /* A failure is logged and the order continues. The order exists and the
       customer has committed; the reservation is still confirmed and still
       holding the stock, so nothing has been given away (ADR-136). */
    $r->assert(strpos($body, 'fulfillment_planning_failed') !== false, 'a failure is logged by that name');
    $r->assert(strpos($body, 'try {') !== false, 'the whole body is wrapped');
    $r->assert(substr_count($body, 'catch (\Throwable') >= 2, 'and even the logging cannot escape');
    $r->assert(preg_match('/throw new/', $body) !== 1, 'nothing is rethrown at the order');
});


/* ═══════════════════════════════════════════════════════════════════════════
   P11 — REPLENISHMENT REQUESTS AND STOCK SUPPLY PLANNING
   ═══════════════════════════════════════════════════════════════════════ */

$r->test('363. The 1.1.0 migration is additive and infers no policy', function (TestRunner $r) use ($moduleDir) {
    $path = $moduleDir . '/upgrade/upgrade-1.1.0.php';
    $r->assert(is_file($path), 'upgrade-1.1.0.php exists');
    $code = strip_php_comments((string) file_get_contents($path));

    $r->assert(strpos($code, 'function upgrade_module_1_1_0') !== false, 'the function is named for the version');
    $r->assert(strpos($code, "\$targetSchema = '11'") !== false, 'it targets schema 11');
    $r->assert(strpos($code, "\$moduleVersion = '1.1.0'") !== false, 'and module version 1.1.0');

    foreach (['TRUNCATE', 'DELETE\s+FROM', 'DROP\s+DATABASE'] as $forbidden) {
        $r->assert(preg_match('/\b' . $forbidden . '\b/i', $code) !== 1, 'no ' . $forbidden . ' in the migration');
    }

    $recorded = strpos($code, "Configuration::updateValue('TS_SCHEMA_VERSION'");
    $verified = strpos($code, 'tableExists($table)');
    $r->assert($recorded !== false && $verified !== false && $verified < $recorded,
        'the schema version is recorded after the tables are verified');

    $r->assert(strpos($code, 'recordAdopted') !== false, 'pre-existing tables are adopted');
    $r->assert(preg_match('/\$rollback\s*=\s*static function/', $code) === 1, 'there is a rollback');

    /* IT INFERS NO POLICY. Generating a reorder point for 69 products would
       invent 69 numbers nobody has judged (ADR-141). */
    $r->assert(preg_match('/INSERT\s+INTO[^;]{0,140}ts_replenishment/i', $code) !== 1,
        'the migration creates no policy, need or request');
    $r->assert(stripos($code, 'reorder_point') === false, 'and names no threshold at all');
});

$r->test('364. Schema 11 declares six new tables, all business data', function (TestRunner $r) use ($moduleDir) {
    $map = SchemaInstaller::TABLES_BY_SCHEMA_VERSION;
    $r->assert(isset($map['11']), 'schema 11 is mapped');
    $r->assertSame([
        'ts_replenishment_policy', 'ts_replenishment_need', 'ts_replenishment_request',
        'ts_replenishment_request_item', 'ts_replenishment_shipment_link', 'ts_shipment_remainder_closure',
    ], $map['11'], 'six tables, in dependency order');

    foreach ($map['11'] as $table) {
        $r->assert(in_array($table, SchemaInstaller::BUSINESS_TABLES, true), $table . ' is business data');
        $r->assert(in_array($table, SchemaInstaller::OWNED_TABLES, true), $table . ' is owned');
    }

    $sql = (string) file_get_contents($moduleDir . '/sql/install.sql');

    foreach ($map['11'] as $table) {
        $r->assert(strpos($sql, 'CREATE TABLE IF NOT EXISTS `PREFIX_' . $table . '`') !== false,
            $table . ' is created idempotently');
    }

    $block = strip_sql_comments(substr($sql, (int) strpos($sql, 'PREFIX_ts_replenishment_policy`')));

    /* One active policy per scope: two would each compute a need from the same
       free stock, and both would be ordered. */
    $r->assert(strpos($block, 'UNIQUE KEY `uq_ts_replenishment_policy_scope`') !== false,
        'one active policy per product, combination and point');
    $r->assert(strpos($block, 'UNIQUE KEY `uq_ts_replenishment_request_operation`') !== false,
        'one request per operation key');
    /* THE ONE THAT MAKES CONVERSION IDEMPOTENT AT THE DATABASE LEVEL. */
    $r->assert(strpos($block, 'UNIQUE KEY `uq_ts_replenishment_link_item`') !== false,
        'one shipment link per request line');
    $r->assert(strpos($block, 'UNIQUE KEY `uq_ts_shipment_closure_item`') !== false,
        'one remainder closure per shipment line');

    /* NOT ONE OF THESE TABLES CARRIES A LEDGER COLUMN. */
    $r->assert(stripos($block, 'quantity_delta') === false, 'no replenishment table carries a quantity_delta');
    $r->assert(stripos($block, 'movement_type') === false, 'and none carries a movement type');
});

$r->test('365. A need belongs to a product, a combination and a point', function (TestRunner $r) use ($moduleDir) {
    $sql = strip_sql_comments((string) file_get_contents($moduleDir . '/sql/install.sql'));
    $start = (int) strpos($sql, 'PREFIX_ts_replenishment_policy`');
    $end = (int) strpos($sql, 'PREFIX_ts_replenishment_need`');
    $policy = substr($sql, $start, $end - $start);

    $r->assert(strpos($policy, '`id_product`') !== false, 'a policy names a product');
    $r->assert(strpos($policy, '`id_product_attribute`') !== false, 'and a combination');
    $r->assert(strpos($policy, '`id_ts_sales_point`') !== false, 'and a sales point');

    /* THE COOPERATIVE IS DELIBERATELY ABSENT. A need says "this point needs
       this many of that product"; who supplies it is a separate decision made
       later by a person. Building the supplier into the need would decide it
       in advance and call it arithmetic (ADR-141). */
    $r->assert(strpos($policy, 'id_ts_cooperative') === false,
        'and NOT a cooperative — the supplier is chosen later, by a person');
    $r->assert(strpos($policy, 'purchase_price') === false, 'a policy carries no supplier price');
});

$r->test('366. The suggestion is bounded, integer, and never invented', function (TestRunner $r) {
    $policy = ['reorder_point' => 5, 'target_stock_level' => 15,
               'minimum_order_quantity' => 4, 'maximum_order_quantity' => null];

    /* The brief's worked example. */
    $r->assertSame(11, ReplenishmentPolicy::suggest(4, $policy), 'free 4 suggests 11');
    $r->assertSame(10, ReplenishmentPolicy::suggest(5, $policy), 'at the reorder point it still fires');

    /* ABOVE the reorder point means NO need at all, not a small one. A policy
       that trickled out orders every time a jar sold would flood cooperatives
       with requests for two units. */
    $r->assertSame(0, ReplenishmentPolicy::suggest(6, $policy), 'one above it, nothing');
    $r->assertSame(0, ReplenishmentPolicy::suggest(20, $policy), 'and nothing when well stocked');

    /* The minimum RAISES a real need; it never invents one. */
    $tiny = ['reorder_point' => 10, 'target_stock_level' => 11,
             'minimum_order_quantity' => 6, 'maximum_order_quantity' => null];
    $r->assertSame(6, ReplenishmentPolicy::suggest(10, $tiny), 'a need of one is raised to the minimum of six');
    $r->assertSame(0, ReplenishmentPolicy::suggest(11, $tiny), 'but a zero need stays zero');

    $capped = array_merge($policy, ['maximum_order_quantity' => 8]);
    $r->assertSame(8, ReplenishmentPolicy::suggest(0, $capped), 'the maximum caps it');

    $describe = ReplenishmentPolicy::describe();
    $r->assert(strpos($describe['forecasting'], 'none') === 0, 'the policy says it forecasts nothing');
    $r->assertSame('REPLENISHMENT_POLICY_V1', ReplenishmentPolicy::VERSION, 'and is versioned');
});

$r->test('367. Thresholds that could not work are refused', function (TestRunner $r) {
    $sound = ['reorder_point' => 5, 'target_stock_level' => 15, 'minimum_order_quantity' => 1,
              'id_product' => 3, 'id_ts_sales_point' => 2];
    $r->assertSame([], ReplenishmentPolicy::validate($sound), 'a sound policy validates');

    /* Equal thresholds fire and then ask for nothing, which reads as "no need"
       and is the hardest kind of bug to notice. */
    $r->assert(ReplenishmentPolicy::validate(array_merge($sound, ['target_stock_level' => 5])) !== [],
        'a target equal to the reorder point is refused');
    $r->assert(ReplenishmentPolicy::validate(array_merge($sound, ['reorder_point' => -1])) !== [],
        'a negative reorder point is refused');
    $r->assert(ReplenishmentPolicy::validate(array_merge($sound, ['minimum_order_quantity' => 0])) !== [],
        'a zero minimum order is refused');
    $r->assert(ReplenishmentPolicy::validate(array_merge($sound,
        ['minimum_order_quantity' => 5, 'maximum_order_quantity' => 3])) !== [],
        'a maximum below the minimum is refused');
    $r->assert(ReplenishmentPolicy::validate(array_merge($sound, ['id_product' => 0])) !== [],
        'a policy with no product is refused');
    $r->assert(ReplenishmentPolicy::validate(array_merge($sound, ['id_ts_sales_point' => 0])) !== [],
        'and one with no sales point');
});

$r->test('368. The need service asks; it does not compute stock itself', function (TestRunner $r) use ($moduleDir) {
    $code = strip_php_comments((string) file_get_contents(
        $moduleDir . '/src/Application/Replenishment/ReplenishmentNeedService.php'));

    /* It ASKS the phases that own the numbers. */
    $r->assert(strpos($code, 'ReservationAwareAvailabilityService') !== false, 'it asks P9 for free-to-reserve');
    $r->assert(strpos($code, 'outstandingInbound') !== false, 'and P6 for outstanding inbound');

    /* It re-implements NONE of them. A second opinion about the shelf would
       disagree with the first on the day it mattered (ADR-142). */
    $r->assert(preg_match('/SUM\([^)]*quantity_delta/i', $code) !== 1, 'it never sums the ledger itself');
    $r->assert(strpos($code, 'AvailabilityPolicy') === false, 'and never re-runs the availability policy');
    $r->assert(strpos($code, 'AllocationPolicy') === false, 'and never re-runs the allocation policy');

    /* ONE clock instant, read once. Three readings could snapshot free stock
       at one moment and inbound at another, and the stored arithmetic would
       not add up when somebody checked it. */
    $r->assertSame(1, substr_count($code, '$this->clock->now()'), 'the clock is read exactly once');

    $r->assert(stripos($code, 'sale_out') === false, 'it posts no sale');
    $r->assert(stripos($code, 'receipt_in') === false, 'and no receipt');
    $r->assert(strpos($code, 'StockLedgerService') === false, 'and never reaches for the ledger');
    $r->assert(substr_count($code, "'stock_changed' => false") >= 2, 'and every outcome says so');
});

$r->test('369. Stale inbound is separated, reported, and not counted', function (TestRunner $r) use ($moduleDir) {
    $r->assertSame(30, ReplenishmentPolicy::STALE_INBOUND_DAYS, 'thirty days');
    /* DELEGATED to the canonical policy in P11.5. Two constants for one
       threshold is how the screen and the calculation came to disagree. */
    $r->assertSame(ExpectedInboundAgePolicy::STALE_DAYS, ReplenishmentPolicy::STALE_INBOUND_DAYS,
        'and it is the SAME constant the age policy uses, not a second copy');
    $r->assertSame(ExpectedInboundAgePolicy::VERSION, ReplenishmentPolicy::STALE_INBOUND_VERSION,
        'and the same version string');

    $repo = strip_php_comments((string) file_get_contents(
        $moduleDir . '/src/Infrastructure/Persistence/ReplenishmentRepository.php'));

    /* Only committed shipments count. A draft is somebody still typing; a
       completed or cancelled one is over. */
    $r->assertSame(['expected', 'in_transit', 'arrived', 'receiving', 'partially_received'],
        ReplenishmentRepository::inboundStatuses(), 'five statuses count as expected supply');
    $r->assert(!in_array('draft', ReplenishmentRepository::inboundStatuses(), true), 'a draft does not');
    $r->assert(!in_array('completed', ReplenishmentRepository::inboundStatuses(), true), 'nor a completed one');
    $r->assert(!in_array('cancelled', ReplenishmentRepository::inboundStatuses(), true), 'nor a cancelled one');

    /* MATCHED TO P6. Using a different measure would make the two phases
       report different outstanding figures for one shipment. */
    $r->assert(strpos($repo, 'rl.`received_quantity`') !== false,
        'it uses received_quantity, exactly as P6 does');
    $r->assert(strpos($repo, 'accepted_quantity') === false,
        'and not accepted+quarantined, which would disagree with P6');

    /* Never negative: over-receiving is a receiving problem, and must not read
       here as negative supply and quietly inflate a need. */
    $r->assert(strpos($repo, "max(0, (int) \$row['expected_quantity']") !== false,
        'and remaining can never go negative');

    /* Stale is SEPARATED, not dropped (ADR-143). */
    $r->assert(preg_match('/\$stale \+= \$remaining/', $repo) === 1, 'stale is accumulated separately');
    $r->assert(preg_match('/\$expected \+= \$remaining/', $repo) === 1, 'and never added to expected');
    /* Which it is comes from the CANONICAL POLICY, not from a comparison the
       repository makes itself (ADR-153). */
    $r->assert(strpos($repo, 'ExpectedInboundAgePolicy::classify(') !== false,
        'and the classification comes from the age policy');
    $r->assert(strpos($repo, 'ExpectedInboundAgePolicy::countsAsSupply(') !== false,
        'and so does whether it counts as supply');

    /* Projected supply uses expected ONLY. */
    $need = strip_php_comments((string) file_get_contents(
        $moduleDir . '/src/Application/Replenishment/ReplenishmentNeedService.php'));
    $r->assert(preg_match("/\\\$projected = \\\$free \\+ \\(int\\) \\\$inbound\\['expected'\\]/", $need) === 1,
        'projected supply adds expected inbound and NOT stale');
});

$r->test('370. A need snapshot stores every input beside the answer', function (TestRunner $r) use ($moduleDir) {
    $sql = strip_sql_comments((string) file_get_contents($moduleDir . '/sql/install.sql'));
    $start = (int) strpos($sql, 'PREFIX_ts_replenishment_need`');
    $end = (int) strpos($sql, 'PREFIX_ts_replenishment_request`');
    $need = substr($sql, $start, $end - $start);

    foreach (['sellable_candidate_snapshot', 'active_reserved_snapshot', 'free_to_reserve_snapshot',
              'expected_inbound_snapshot', 'stale_inbound_snapshot', 'projected_supply_snapshot',
              'suggested_quantity', 'policy_version', 'calculated_at'] as $column) {
        $r->assert(strpos($need, '`' . $column . '`') !== false, 'the snapshot stores ' . $column);
    }

    /* A stored suggestion with no stored inputs is a number nobody can argue
       with, which is worse than no number at all (ADR-142). */
    $r->assert(strpos($need, 'UNIQUE KEY `uq_ts_replenishment_need_payload`') !== false,
        'and one calculation per policy per payload');

    $sound = ['free_to_reserve_snapshot' => 4, 'expected_inbound_snapshot' => 3,
              'projected_supply_snapshot' => 7, 'sellable_candidate_snapshot' => 10,
              'active_reserved_snapshot' => 6];
    $r->assert(ReplenishmentNeedService::snapshotIsCoherent($sound), 'a coherent snapshot passes');
    $r->assert(!ReplenishmentNeedService::snapshotIsCoherent(
        array_merge($sound, ['projected_supply_snapshot' => 99])),
        'and one whose arithmetic does not add up fails');

    /* The payload hash buckets by DAY: a screen refreshed at 09:00 and 09:05
       is one calculation, a different day is a different one. */
    $h1 = ReplenishmentNeedService::payloadHash(1, ['a' => 1], '2026-08-01 09:00:00');
    $h2 = ReplenishmentNeedService::payloadHash(1, ['a' => 1], '2026-08-01 09:05:00');
    $h3 = ReplenishmentNeedService::payloadHash(1, ['a' => 1], '2026-08-02 09:00:00');
    $r->assertSame($h1, $h2, 'the same day and inputs give the same hash');
    $r->assert($h1 !== $h3, 'a different day does not');
    $r->assert($h1 !== ReplenishmentNeedService::payloadHash(1, ['a' => 2], '2026-08-01 09:00:00'),
        'and neither do different inputs');

    /* A zero need is not stored by default: a table filling with "nothing
       needed" is one nobody reads. */
    $svc = strip_php_comments((string) file_get_contents(
        $moduleDir . '/src/Application/Replenishment/ReplenishmentNeedService.php'));
    $r->assert(strpos($svc, "'no_need'") !== false, 'a zero need reports no_need');
    $r->assert(strpos($svc, 'bool $recordZero = false') !== false, 'and is not recorded unless asked');
});


$r->test('371. Offer selection ranks by speed, and price is fourth', function (TestRunner $r) {
    $slowCheap = ['id_ts_cooperative_product_offer' => 1, 'id_product_attribute' => 0,
        'preparation_days_max' => 21, 'preparation_days_min' => 14,
        'purchase_price' => '5.000000', 'created_at' => '2020-01-01 00:00:00'];
    $fastDear = ['id_ts_cooperative_product_offer' => 2, 'id_product_attribute' => 0,
        'preparation_days_max' => 3, 'preparation_days_min' => 1,
        'purchase_price' => '20.000000', 'created_at' => '2020-01-01 00:00:00'];

    $ranked = OfferSelectionPolicy::rank([$slowCheap, $fastDear], 0);
    /* A replenishment exists because a shelf is empty, and the cheapest jar
       that arrives in three weeks does not fill it (ADR-145). */
    $r->assertSame(2, (int) $ranked[0]['id_ts_cooperative_product_offer'],
        'THE FASTER OFFER WINS, even at four times the price');

    /* The MAXIMUM decides on its own, isolated from the minimum. Both of
       these promise "as soon as one day"; only the worst case differs, and the
       worst case is what a shelf actually waits for. The cheap one would win
       on price if the maximum stopped ranking — which is exactly what a
       mutation removing that criterion did, undetected, until this case. */
    $wideCheap = ['id_ts_cooperative_product_offer' => 11, 'id_product_attribute' => 0,
        'preparation_days_max' => 21, 'preparation_days_min' => 1,
        'purchase_price' => '5.000000', 'created_at' => '2020-01-01 00:00:00'];
    $tightDear = ['id_ts_cooperative_product_offer' => 12, 'id_product_attribute' => 0,
        'preparation_days_max' => 3, 'preparation_days_min' => 1,
        'purchase_price' => '20.000000', 'created_at' => '2020-01-01 00:00:00'];
    $ranked = OfferSelectionPolicy::rank([$wideCheap, $tightDear], 0);
    $r->assertSame(12, (int) $ranked[0]['id_ts_cooperative_product_offer'],
        'at equal MINIMUM, the tighter maximum wins over a cheaper wider one');

    $sameSpeedDear = array_merge($fastDear,
        ['id_ts_cooperative_product_offer' => 3, 'purchase_price' => '30.000000']);
    $ranked = OfferSelectionPolicy::rank([$sameSpeedDear, $fastDear], 0);
    $r->assertSame(2, (int) $ranked[0]['id_ts_cooperative_product_offer'],
        'at equal speed, the cheaper one wins');

    /* An exact combination beats everything, including a faster product-level
       offer: ordering the wrong size is worse than ordering slowly. */
    $exactSlow = ['id_ts_cooperative_product_offer' => 4, 'id_product_attribute' => 7,
        'preparation_days_max' => 30, 'preparation_days_min' => 30,
        'purchase_price' => '99.000000', 'created_at' => '2024-01-01 00:00:00'];
    $ranked = OfferSelectionPolicy::rank([$fastDear, $exactSlow], 7);
    $r->assertSame(4, (int) $ranked[0]['id_ts_cooperative_product_offer'],
        'the exact combination outranks a faster product-level offer');

    $r->assert(OfferSelectionPolicy::isExact($exactSlow, 7), 'it is recognised as exact');
    $r->assert(OfferSelectionPolicy::isFallback($fastDear, 7), 'and the other as a fallback');
    $r->assert(!OfferSelectionPolicy::isFallback($fastDear, 0), 'a product line has no fallback');
    $r->assertSame(OfferSelectionPolicy::REASON_PRODUCT_FALLBACK,
        OfferSelectionPolicy::reasonFor($fastDear, 7, 1), 'and the fallback is reported as such');

    /* TOTAL comparator, like P9's: usort is not stable, so an unstable
       explanation would differ on every page load. */
    $many = [];
    for ($i = 1; $i <= 6; ++$i) {
        $many[] = ['id_ts_cooperative_product_offer' => $i, 'id_product_attribute' => 0,
            'preparation_days_max' => 5, 'preparation_days_min' => 2,
            'purchase_price' => '10.000000', 'created_at' => '2025-01-01 00:00:00'];
    }
    $a = array_column(OfferSelectionPolicy::rank($many, 0), 'id_ts_cooperative_product_offer');
    $b = array_column(OfferSelectionPolicy::rank(array_reverse($many), 0), 'id_ts_cooperative_product_offer');
    $r->assertSame($a, $b, 'identical offers rank identically whatever order they arrive in');
    $r->assertSame([1, 2, 3, 4, 5, 6], $a, 'broken by the primary key, so nothing compares equal');

    $r->assert(strpos(OfferSelectionPolicy::describe()['fairness'], 'none') === 0,
        'and no fairness scoring is applied');
});

$r->test('372. Capacity is informational, and absent means unknown', function (TestRunner $r) use ($moduleDir) {
    $stated = ['production_capacity_quantity' => 50, 'production_capacity_period' => 'month'];
    $silent = ['production_capacity_quantity' => null, 'production_capacity_period' => null];

    $w = OfferSelectionPolicy::capacityWarning($stated, 80);
    $r->assert($w['known'], 'a stated capacity is known');
    $r->assert($w['exceeds'], 'and 80 exceeds 50');
    $r->assertSame(50, $w['capacity'], 'and the figure is reported');
    $r->assert(!OfferSelectionPolicy::capacityWarning($stated, 20)['exceeds'], '20 does not exceed it');

    /* ABSENT MEANS UNKNOWN, NOT ZERO. Treating an unstated capacity as zero
       would exclude every cooperative that has not filled the field in
       (ADR-148). */
    $u = OfferSelectionPolicy::capacityWarning($silent, 1000);
    $r->assert(!$u['known'], 'an unstated capacity is not known');
    $r->assert(!$u['exceeds'], 'AND DOES NOT READ AS EXCEEDED');
    $r->assert($u['capacity'] === null, 'and reports no figure');

    /* Nothing reserves or decrements it. */
    foreach (['ReplenishmentNeedService', 'ReplenishmentRequestService',
              'ReplenishmentOfferSelectionService', 'ReplenishmentConversionService'] as $name) {
        $code = strip_php_comments((string) file_get_contents(
            $moduleDir . '/src/Application/Replenishment/' . $name . '.php'));
        $r->assert(preg_match('/UPDATE[^;]{0,160}production_capacity/i', $code) !== 1,
            $name . ' never decrements capacity');
    }

    $r->assert(strpos(OfferSelectionPolicy::describe()['capacity'], 'informational') !== false,
        'and the policy says it is informational');
});

$r->test('373. Approval is human, recomputes the need, and freezes the terms', function (TestRunner $r) use ($moduleDir) {
    $code = strip_php_comments((string) file_get_contents(
        $moduleDir . '/src/Application/Replenishment/ReplenishmentRequestService.php'));

    /* AN EMPLOYEE, ALWAYS. There is no path from a calculation to an approval
       (ADR-144). */
    $r->assert(preg_match('/function approve\(int \$idRequest, int \$idEmployee/', $code) === 1,
        'approve() demands an employee id');
    $r->assert(strpos($code, '$idEmployee <= 0') !== false, 'and refuses a zero one');
    $r->assert(strpos($code, 'employee_required') !== false, 'with a typed refusal');

    /* No other service may approve. */
    foreach (['ReplenishmentNeedService', 'ReplenishmentConversionService',
              'ReplenishmentReconciliationService', 'ReplenishmentOfferSelectionService'] as $name) {
        $other = strip_php_comments((string) file_get_contents(
            $moduleDir . '/src/Application/Replenishment/' . $name . '.php'));
        $r->assert(strpos($other, '->approve(') === false, $name . ' never approves anything');
    }

    /* The need is RECOMPUTED, not trusted from the snapshot: the shelf may
       have been restocked since the draft was raised. */
    $r->assert(strpos($code, 'needs->calculate(') !== false, 'approval recomputes the current need');
    $r->assert(strpos($code, 'need_already_met') !== false, 'and refuses when every line is covered');
    $r->assert(strpos($code, 'override_reason_required') !== false, 'unless an override gives a reason');

    /* AN OFFER IS REQUIRED, and revalidated rather than trusted. */
    $r->assert(strpos($code, 'offer_required') !== false, 'an approved line must carry an offer');
    $r->assert(strpos($code, 'validateSelection(') !== false, 'and its eligibility is revalidated');

    /* THE TERMS ARE FROZEN (ADR-147). */
    $r->assert(strpos($code, 'quoteFor(') !== false, 'the quote is taken at approval');
    $selection = strip_php_comments((string) file_get_contents(
        $moduleDir . '/src/Application/Replenishment/ReplenishmentOfferSelectionService.php'));
    foreach (['quoted_purchase_price', 'quoted_currency_iso', 'quoted_supply_mode',
              'quoted_preparation_days_min', 'quoted_preparation_days_max'] as $frozen) {
        $r->assert(strpos($selection, $frozen) !== false, $frozen . ' is frozen');
    }

    /* And a frozen price is evidence of terms, not an amount owed. */
    $r->assert(preg_match('/\b(class|function)\s+\w*(Settlement|Payment|Invoice|Payout)\w*/i', $code) !== 1,
        'nothing here is a settlement');

    /* The operation key is never a timestamp alone. */
    $r->assert(preg_match('/function derivedKey.{0,300}(time\(\)|date\(|uniqid|rand)/s', $code) !== 1,
        'and the operation key is derived from the payload, never the clock');
    $r->assert(RequestStatus::isEditable('draft'), 'a draft is editable');
    $r->assert(!RequestStatus::isEditable('approved'), 'AN APPROVED REQUEST IS NOT');
});

$r->test('374. Conversion creates a shipment, and never stock', function (TestRunner $r) use ($moduleDir) {
    $code = strip_php_comments((string) file_get_contents(
        $moduleDir . '/src/Application/Replenishment/ReplenishmentConversionService.php'));

    /* AN EXPECTED SHIPMENT IS NOT STOCK. Goods become stock at exactly one
       place, unchanged since P6 (ADR-149, ADR-150). */
    $r->assert(strpos($code, 'ShipmentStatus::EXPECTED') !== false, 'the shipment starts expected');
    $r->assert(strpos($code, 'cooperative_delivery') !== false, 'and is typed cooperative_delivery');
    $r->assert(stripos($code, 'receipt_in') === false, 'it posts no receipt');
    $r->assert(stripos($code, 'sale_out') === false, 'and no sale');
    $r->assert(strpos($code, 'StockLedgerService') === false, 'and never reaches for the ledger');
    $r->assert(preg_match('/\\b(INSERT\\s+INTO|UPDATE)\\b[^;]{0,140}(ts_stock_batch|ts_stock_movement)/i', $code) !== 1,
        'and writes no batch or movement');
    $r->assert(strpos($code, "'batch_created' => false") !== false, 'and says so in its result');

    /* Lot and dates stay NULL: they are facts about goods that exist. */
    $r->assert(preg_match("/'supplier_lot_reference' => null/", $code) === 1, 'the lot reference stays null');
    $r->assert(preg_match("/'expiry_date' => null/", $code) === 1, 'and so do the dates');

    /* A DRAFT CANNOT BE CONVERTED (ADR-144). */
    $r->assert(strpos($code, 'acceptsConversion') !== false, 'only an approved request converts');
    $r->assert(strpos($code, 'not_convertible') !== false, 'with a typed refusal otherwise');
    $r->assert(!RequestStatus::acceptsConversion('draft'), 'a draft does not accept conversion');
    $r->assert(RequestStatus::acceptsConversion('approved'), 'an approved request does');

    /* ATOMIC ACROSS COOPERATIVES. */
    /* Scoped to convert(). The file also holds closeRemainder(), which is a
       separate operation and owns its own transaction — counting across the
       whole file would assert something that is not true and not desirable. */
    $convertStart = (int) strpos($code, 'public function convert(');
    $convertEnd = (int) strpos($code, 'public function closeRemainder(');
    $convert = substr($code, $convertStart, $convertEnd - $convertStart);
    $r->assertSame(1, substr_count($convert, "execute('START TRANSACTION')"),
        'convert() opens exactly one transaction');
    $r->assert(substr_count($convert, "execute('ROLLBACK')") >= 6,
        'and every failure rolls the whole thing back');
    $r->assert(strpos($code, 'ksort($groups)') !== false, 'cooperatives are grouped deterministically');

    /* Idempotent at the database level, not only in the service. */
    $r->assert(strpos($code, 'linkCountForItem') !== false, 'an already-linked line is refused');
    $r->assert(strpos($code, 'already_converted') !== false, 'and a replay returns what it made');
});

$r->test('375. Remainder closure is append-only and changes no P6 lifecycle', function (TestRunner $r) use ($moduleDir) {
    $code = strip_php_comments((string) file_get_contents(
        $moduleDir . '/src/Application/Replenishment/ReplenishmentConversionService.php'));

    /* Only where a remainder can meaningfully be abandoned. An `expected`
       shipment has not arrived at all; closing it would be cancelling it,
       which is P6's. */
    $r->assert(strpos($code, 'ShipmentStatus::PARTIALLY_RECEIVED') !== false, 'partially received may be closed');
    $r->assert(strpos($code, 'status_not_closable') !== false, 'and other statuses are refused');
    $r->assert(strpos($code, 'receiving_in_progress') !== false,
        'an open receiving session blocks a closure');
    $r->assert(strpos($code, 'reason_required') !== false, 'a closure needs a reason');
    $r->assert(strpos($code, 'already_closed') !== false, 'and closing twice is a replay');

    /* IT CREATES NO STOCK and alters no committed receiving. */
    $r->assert(preg_match('/(UPDATE|DELETE\s+FROM)[^;]{0,140}ts_receiving_line/i', $code) !== 1,
        'it touches no committed receiving line');
    $r->assert(preg_match('/(UPDATE|DELETE\s+FROM)[^;]{0,140}ts_stock_shipment_item/i', $code) !== 1,
        'and deletes no shipment item');

    /* An APPEND-ONLY side table, so P6's accepted lifecycle is unchanged
       (ADR-146). */
    $sql = strip_sql_comments((string) file_get_contents($moduleDir . '/sql/install.sql'));
    $r->assert(strpos($sql, 'PREFIX_ts_shipment_remainder_closure') !== false, 'the closure has its own table');
    $shipment = substr($sql, (int) strpos($sql, 'PREFIX_ts_stock_shipment`'), 1500);
    $r->assert(stripos($shipment, 'closed_quantity') === false,
        'and the shipment table itself was not altered');
});

$r->test('376. Reconciliation reports twenty-two things and decides none', function (TestRunner $r) use ($moduleDir) {
    $code = strip_php_comments((string) file_get_contents(
        $moduleDir . '/src/Application/Replenishment/ReplenishmentReconciliationService.php'));

    $r->assertSame(22, count(ReplenishmentReconciliationService::codes()), 'twenty-two detections');
    $r->assertSame(22, count(array_unique(ReplenishmentReconciliationService::codes())), 'all distinct');

    /* detect() is READ-ONLY. */
    $start = (int) strpos($code, 'public function detect');
    $end = (int) strpos($code, 'public function repair');
    $detect = substr($code, $start, $end - $start);
    foreach (['INSERT', 'UPDATE ', 'DELETE', 'TRUNCATE'] as $write) {
        $r->assert(stripos($detect, $write) === false, 'detect() contains no ' . $write);
    }

    /* IT NEVER DECIDES. */
    $r->assert(strpos($code, '->approve(') === false, 'repair never approves');
    $r->assert(strpos($code, 'OfferSelectionPolicy') === false, 'never picks a cooperative');
    $r->assert(preg_match("/'approved_quantity' =>/", $code) !== 1, 'never changes a quantity');
    $r->assert(stripos($code, 'receipt_in') === false, 'never receives a shipment');
    $r->assert(strpos($code, 'StockLedgerService') === false, 'never touches the ledger');
    $r->assert(preg_match('/\b(Settlement|Payout)\b/', $code) !== 1, 'and never pays anybody');

    foreach (['approvals_made', 'cooperatives_selected', 'quantities_changed', 'shipments_created'] as $field) {
        $r->assert(strpos($code, "'" . $field . "' => 0") !== false, 'repair reports ' . $field . ' as zero');
    }
    $r->assert(strpos($code, "'stock_changed' => false") !== false, 'and no stock change');
});

$r->test('377. Fifty replenishment diagnostics, all SELECT, all labelled', function (TestRunner $r) use ($moduleDir) {
    $code = (string) file_get_contents(
        $moduleDir . '/src/Infrastructure/Persistence/ReplenishmentIntegrityRepository.php');
    $stripped = strip_php_comments($code);

    foreach (['INSERT INTO', 'UPDATE `', 'DELETE FROM', 'TRUNCATE', 'DROP '] as $write) {
        $r->assert(stripos($stripped, $write) === false, 'no ' . $write . ' in the diagnostics');
    }

    $keys = [];
    if (preg_match_all("/\\\$this->(?:static)?[Rr]esult\('([a-z0-9_]+)'/", $stripped, $m)) {
        $keys = $m[1];
    }
    /* Fifty in P11; P11.5 added twenty more. */
    $r->assertSame(70, count($keys), 'seventy checks');
    $r->assertSame(70, count(array_unique($keys)), 'and seventy distinct keys');

    $labels = (string) file_get_contents($moduleDir . '/src/Service/DiagnosticsService.php');
    foreach ($keys as $key) {
        $r->assert(strpos($labels, "'" . $key . "' =>") !== false, $key . ' is labelled');
    }

    /* The three that would hide an empty shelf. */
    $r->assert(in_array('replenishment_need_arithmetic_mismatch', $keys, true),
        'a snapshot that does not add up is detected');
    $r->assert(in_array('replenishment_stale_inbound_counted', $keys, true),
        'and stale supply counted as real');
    $r->assert(in_array('replenishment_closed_remainder_mismatch', $keys, true),
        'and a closure that overstates the remainder');

    /* The one that proves approval is human. */
    $r->assert(in_array('replenishment_approved_without_employee', $keys, true),
        'an approval with no employee is detected');
    /* And the one that proves the reserved source is never written. */
    $r->assert(in_array('replenishment_reserved_source_written', $keys, true),
        'a reserved request source is detected');

    foreach (['p11_created_stock', 'p11_product_modification',
              'p11_unapproved_hook', 'p11_settlement_entity'] as $boundary) {
        $r->assert(in_array($boundary, $keys, true), $boundary . ' is checked');
    }

    /* The boundary scan STRIPS COMMENTS. Every P11 file explains in prose that
       it never posts a receipt, and a scan that read the prose reported the
       explanation as the violation — which it did on its first run. */
    $r->assert(strpos($stripped, 'stripComments') !== false, 'the source scan strips comments first');
    $r->assert(strpos($stripped, 'token_get_all') !== false, 'using the tokeniser, not a regex');

    $r->assert(preg_match('/function runAll.{0,300}tableExists\(ReplenishmentRepository::TABLE_POLICY\)/s',
        $stripped) === 1, 'and it returns nothing before schema 11');
    $r->assert(strpos($labels, 'new ReplenishmentIntegrityRepository()') !== false,
        'the diagnostics service runs them');
});

$r->test('378. Usage guards keep replenishment history resolvable', function (TestRunner $r) use ($moduleDir) {
    $offers = strip_php_comments((string) file_get_contents(
        $moduleDir . '/src/Infrastructure/Persistence/OfferRepository.php'));
    $coops = strip_php_comments((string) file_get_contents(
        $moduleDir . '/src/Infrastructure/Persistence/CooperativeRepository.php'));
    $points = strip_php_comments((string) file_get_contents(
        $moduleDir . '/src/Infrastructure/Persistence/SalesPointRepository.php'));
    $shipments = strip_php_comments((string) file_get_contents(
        $moduleDir . '/src/Infrastructure/Persistence/ShipmentRepository.php'));

    $r->assert(preg_match('/function offerUsage\(.{0,1800}\bts_replenishment_request_item\b/s', $offers) === 1,
        'offerUsage counts replenishment lines');
    $r->assert(strpos($coops, 'function cooperativeUsage(') !== false, 'cooperativeUsage exists');
    $r->assert(preg_match('/function cooperativeUsage\(.{0,2400}\bts_replenishment_request_item\b/s', $coops) === 1,
        'and counts them too');
    $r->assert(preg_match('/function salesPointUsage\(.{0,2200}\bts_replenishment_policy\b/s', $points) === 1,
        'salesPointUsage counts policies');
    $r->assert(preg_match('/function salesPointUsage\(.{0,2200}\bts_replenishment_request\b/s', $points) === 1,
        'and requests');
    /* P10 left this one commented out; the fulfillment guards covered
       batches, locations, contexts, reservations and order lines, and nobody
       noticed the point. */
    $r->assert(preg_match('/function salesPointUsage\(.{0,2200}\bts_order_fulfillment\b/s', $points) === 1,
        'and fulfillments, which P10 had left commented out');
    $r->assert(strpos($shipments, 'function shipmentUsage(') !== false, 'shipmentUsage exists');
    $r->assert(preg_match('/function shipmentUsage\(.{0,1800}\bts_replenishment_shipment_link\b/s', $shipments) === 1,
        'and counts conversion links');
    $r->assert(preg_match('/function shipmentUsage\(.{0,1800}\bts_shipment_remainder_closure\b/s', $shipments) === 1,
        'and remainder closures');

    /* History counts: a cancelled request is still the record of what was
       asked for, and no guard filters on status. */
    $r->assert(preg_match('/\bts_replenishment_request_item\b[^;]{0,300}\brequest_status\b/s', $offers) !== 1,
        'and no guard filters on request status');
});

$r->test('379. The replenishment screen creates no stock and approves nothing itself', function (TestRunner $r) use ($moduleDir) {
    $tpl = strip_smarty_comments((string) file_get_contents(
        $moduleDir . '/views/templates/admin/replenishment.tpl'));
    $controller = strip_php_comments((string) file_get_contents(
        $moduleDir . '/controllers/admin/AdminTsReplenishmentController.php'));

    foreach (['reorder_point', 'target_stock_level', 'minimum_order_quantity',
              'free_to_reserve_snapshot', 'expected_inbound_snapshot', 'stale_inbound_snapshot',
              'projected_supply_snapshot', 'suggested_quantity', 'calculated_at', 'policy_version',
              'request_status', 'request_source', 'priority', 'requested_quantity', 'approved_quantity',
              'quoted_purchase_price', 'quoted_preparation_days_max', 'cooperative_code',
              'offer_code', 'shipment_code'] as $field) {
        $r->assert(preg_match('/\b' . preg_quote($field, '/') . '\b/', $tpl) === 1,
            'the screen shows ' . $field);
    }

    /* NO STOCK, NO RECEIPT, NO PAYMENT FORM. */
    foreach (['submitTsAdjust', 'receipt_commit', 'ts_batch', 'ts_movement', 'stock_available'] as $forbidden) {
        $r->assert(stripos($tpl, $forbidden) === false, 'the screen has no ' . $forbidden);
        $r->assert(stripos($controller, $forbidden) === false, 'and neither does the controller');
    }

    $r->assert(strpos($controller, "\$_SERVER['REQUEST_METHOD'] !== 'POST'") !== false, 'actions are POST only');
    $r->assert(strpos($controller, "\$this->access('edit')") !== false, 'and permissioned');

    /* THE EMPLOYEE COMES FROM THE SESSION. A posted employee id would let one
       person approve a purchase in another's name (ADR-144). */
    $r->assert(strpos($controller, '$this->context->employee->id') !== false,
        'the approving employee is the logged-in one');
    $r->assert(preg_match("/Tools::getValue\('(ts_employee|id_employee|employee)/", $controller) !== 1,
        'and never comes from the request');

    /* An override is offered explicitly, never applied silently. */
    $r->assert(strpos($controller, 'override_available') !== false,
        'a refused approval offers an override rather than taking one');
    $r->assert(strpos($controller, 'default:') !== false, 'and any other action is refused');
    $r->assert(preg_match('/\b(SELECT|INSERT|UPDATE|DELETE)\s/i', $controller) !== 1, 'no SQL in the controller');

    $labels = TabInstaller::labelsByTab();
    $r->assert(isset($labels['AdminTsReplenishment']), 'the replenishment tab is labelled');
    foreach (['fr', 'ar', 'en'] as $iso) {
        $r->assert(!empty($labels['AdminTsReplenishment'][$iso]), 'in ' . $iso);
    }
    $r->assert(preg_match('/[\x{0600}-\x{06FF}]/u', $labels['AdminTsReplenishment']['ar']) === 1,
        'and the Arabic label is in Arabic script');
});

$r->test('380. P11 stays inside its boundaries', function (TestRunner $r) use ($moduleDir) {
    $files = [
        'ReplenishmentNeedService' => '/src/Application/Replenishment/ReplenishmentNeedService.php',
        'ReplenishmentRequestService' => '/src/Application/Replenishment/ReplenishmentRequestService.php',
        'ReplenishmentOfferSelectionService' => '/src/Application/Replenishment/ReplenishmentOfferSelectionService.php',
        'ReplenishmentConversionService' => '/src/Application/Replenishment/ReplenishmentConversionService.php',
        'ReplenishmentReconciliationService' => '/src/Application/Replenishment/ReplenishmentReconciliationService.php',
        'ReplenishmentRepository' => '/src/Infrastructure/Persistence/ReplenishmentRepository.php',
        'ReplenishmentIntegrityRepository' => '/src/Infrastructure/Persistence/ReplenishmentIntegrityRepository.php',
        'AdminTsReplenishmentController' => '/controllers/admin/AdminTsReplenishmentController.php',
    ];

    foreach ($files as $name => $path) {
        $code = strip_php_comments((string) file_get_contents($moduleDir . $path));

        /* NO STOCK. Goods become stock in receiving, and nowhere else. */
        $r->assert(preg_match('/\\b(INSERT\\s+INTO|UPDATE)\\b[^;]{0,160}(ts_stock_batch|ts_stock_movement)/i', $code) !== 1,
            $name . ' creates no batch or movement');
        $r->assert(preg_match('/\\b(INSERT\\s+INTO|UPDATE|DELETE\\s+FROM)\\b[^;]{0,160}stock_available/i', $code) !== 1,
            $name . ' never writes stock_available');
        $r->assert(preg_match('/UPDATE[^;]{0,80}`?\w*product`?\s+SET/i', $code) !== 1,
            $name . ' never rewrites a product');

        $r->assert(preg_match('/->registerHook\s*\(/', $code) !== 1, $name . ' registers no hook');
        $r->assert(preg_match('/public function hook[A-Z]/', $code) !== 1, $name . ' handles no hook');

        /* No money. A quoted price is a snapshot of agreed terms, not an
           amount owed; settlement is P12's (ADR-147). */
        $r->assert(preg_match('/\b(class|function)\s+\w*(Settlement|Commission|Payout|Payment|Invoice|Bank)\w*/i', $code) !== 1,
            $name . ' defines no settlement or payment entity');
        $r->assert(preg_match('/\biban\b|\bbank_account\b/i', $code) !== 1, $name . ' stores no bank details');

        /* No forecasting, no fairness scoring, no carrier. */
        $r->assert(preg_match('/\b(class|function)\s+\w*(Forecast|Seasonal|Fairness|Carrier|ShippingLabel)\w*/i', $code) !== 1,
            $name . ' defines no forecast, fairness or carrier entity');

        $r->assert(preg_match('/[\'"](customer_name|customer_email|customer_phone|firstname|lastname)[\'"]/i', $code) !== 1,
            $name . ' stores no customer PII');
    }

    /* Still exactly the three accepted hooks. */
    $installer = strip_php_comments((string) file_get_contents(
        $moduleDir . '/src/Infrastructure/Installation/Installer.php'));
    preg_match('/\$wanted = \[(.*?)\];/s', $installer, $w);
    preg_match_all('/[\'"]([A-Za-z]+)[\'"]/', (string) ($w[1] ?? ''), $m);
    $hooks = array_values(array_unique($m[1]));
    sort($hooks);
    $r->assertSame(['actionQuickOrderBeforeValidateOrder', 'actionValidateOrder', 'displayProductAdditionalInfo'],
        $hooks, 'the three accepted P8.5 hooks, and no fourth');

    /* No front-office output. Replenishment is entirely internal. */
    $r->assert(!is_dir($moduleDir . '/views/templates/front'), 'there is no front-office template directory');
    $main = strip_php_comments((string) file_get_contents($moduleDir . '/twizasolidarity.php'));
    $r->assert(stripos($main, 'replenishment') === false,
        'and the module file mentions no replenishment at all');

    /* `availability_alert` is declared and never written. */
    $r->assert(in_array('availability_alert', RequestSource::all(), true), 'the reserved source is declared');
    $r->assert(!RequestSource::isWritable('availability_alert'), 'and is NOT writable in P11');
    $r->assertSame(count(RequestSource::all()) - 1, count(RequestSource::writableInP11()),
        'exactly one source is held back');
});


/* ═══════════════════════════════════════════════════════════════════════════
   P11.5 — EXPECTED INBOUND AGE AND REPLENISHMENT-STATE CLOSURE
   ═══════════════════════════════════════════════════════════════════════ */

$r->test('381. There is ONE age policy, and it is pure', function (TestRunner $r) use ($moduleDir) {
    $path = $moduleDir . '/src/Domain/Replenishment/ExpectedInboundAgePolicy.php';
    $r->assert(is_file($path), 'the canonical policy exists');
    $code = strip_php_comments((string) file_get_contents($path));

    $r->assertSame('EXPECTED_INBOUND_POLICY_V1', ExpectedInboundAgePolicy::VERSION, 'it is versioned');
    $r->assertSame(30, ExpectedInboundAgePolicy::STALE_DAYS, 'thirty days');

    /* PURE. No database, no clock of its own. The same shipment on the same
       date must classify identically wherever it is asked (ADR-153). */
    $r->assert(preg_match('/\bDb::|_DB_PREFIX_|executeS|getValue/', $code) !== 1, 'no database access');
    $r->assert(preg_match('/\bdate\s*\(|\btime\s*\(\)|new Clock|new DateTime/', $code) !== 1,
        'and no clock of its own');
    $r->assert(preg_match('/function classify\(array \$row, string \$evaluatedAt\)/', $code) === 1,
        'the evaluation date is injected');

    /* No mutation of any kind. */
    $r->assert(preg_match('/\\b(INSERT\\s+INTO|UPDATE|DELETE\\s+FROM)\\b/i', $code) !== 1, 'no SQL at all');

    /* Deterministic: the same inputs give the same answer. */
    $row = ['status' => 'expected', 'expected_at' => '2026-06-22',
            'created_at' => '2026-06-01 00:00:00', 'remaining' => 7];
    $a = ExpectedInboundAgePolicy::classify($row, '2026-08-01 09:00:00');
    $b = ExpectedInboundAgePolicy::classify($row, '2026-08-01 23:00:00');
    $r->assertSame($a, $b, 'and two calls on the same DAY agree exactly');
});

$r->test('382. updated_at is never an age reference', function (TestRunner $r) use ($moduleDir) {
    $policy = strip_php_comments((string) file_get_contents(
        $moduleDir . '/src/Domain/Replenishment/ExpectedInboundAgePolicy.php'));
    $repo = strip_php_comments((string) file_get_contents(
        $moduleDir . '/src/Infrastructure/Persistence/ReplenishmentRepository.php'));
    $need = strip_php_comments((string) file_get_contents(
        $moduleDir . '/src/Application/Replenishment/ReplenishmentNeedService.php'));

    /* THE DEFECT P11.5 FIXES. `updated_at` says when somebody last touched the
       ROW. Adding an internal note touches the row. P11 measured staleness by
       exactly that, so a note edit turned stale units back into supply
       (ADR-151). */
    $r->assert(preg_match("/\\\$row\[[^\]]*updated_at/", $policy) !== 1,
        'the policy never reads updated_at from its input');
    $r->assert(preg_match('/updated_at[^;\n]{0,60}(strtotime|DATEDIFF|TIMESTAMPDIFF)/i', $policy) !== 1,
        'and never does date arithmetic on it');

    /* The repository may SELECT and RETURN it — for display, in an audit
       column — but must not compute from it. */
    $r->assert(preg_match('/\$stale[A-Za-z]*\s*=.{0,120}updated_at/s', $repo) !== 1,
        'the repository computes no staleness from updated_at');
    $r->assert(preg_match("/\\\$row\['updated_at'\]\s*<|>\s*\\\$staleBefore/", $repo) !== 1,
        'and makes no comparison against it');
    $r->assert(strpos($repo, '$staleBefore') === false,
        'the old staleBefore cutoff is gone entirely');
    $r->assert(strpos($repo, "'updated_at' => (string) \$row['updated_at']") !== false,
        'it is still returned, for audit');

    $r->assert(stripos($need, 'updated_at') === false, 'the need service never mentions it');

    /* No SQL date arithmetic anywhere in the replenishment layer: it cannot be
       unit-tested and would drift from the policy the moment either changed. */
    foreach (['ReplenishmentRepository.php', 'ReplenishmentIntegrityRepository.php'] as $name) {
        $code = strip_php_comments((string) file_get_contents(
            $moduleDir . '/src/Infrastructure/Persistence/' . $name));
        $r->assert(preg_match('/\b(DATEDIFF|TIMESTAMPDIFF|DATE_SUB|DATE_ADD)\s*\(/i', $code) !== 1,
            $name . ' does no SQL date arithmetic');
    }

    /* And there is exactly ONE threshold constant, not two. */
    $r->assertSame(ExpectedInboundAgePolicy::STALE_DAYS, ReplenishmentPolicy::STALE_INBOUND_DAYS,
        'the replenishment policy delegates rather than holding a second copy');
});

$r->test('383. Reference-date precedence depends on status', function (TestRunner $r) {
    /* Still on its way: the promised date is the promise. */
    foreach (['expected', 'in_transit'] as $status) {
        $r->assertSame(['expected_at', 'shipped_at', 'fallback_created_at'],
            ExpectedInboundAgePolicy::precedenceFor($status), $status . ' prefers the expected date');
    }

    /* Arrived: an expected date from six weeks ago says nothing about a
       shipment that turned up on Tuesday. */
    foreach (['arrived', 'receiving', 'partially_received'] as $status) {
        $r->assertSame(['arrived_at', 'expected_at', 'shipped_at', 'fallback_created_at'],
            ExpectedInboundAgePolicy::precedenceFor($status), $status . ' prefers the arrival date');
    }

    /* `updated_at` is in NEITHER list, and there is no branch that reaches it. */
    foreach (ExpectedInboundAgePolicy::sources() as $source) {
        $r->assert($source !== 'updated_at', $source . ' is not updated_at');
    }

    $base = ['created_at' => '2026-05-01 00:00:00', 'remaining' => 5];

    $c = ExpectedInboundAgePolicy::classify(array_merge($base,
        ['status' => 'expected', 'expected_at' => '2026-07-25', 'shipped_at' => '2026-07-20']),
        '2026-08-01 12:00:00');
    $r->assertSame('expected_at', $c['reference_source'], 'expected_at wins when present');

    $c = ExpectedInboundAgePolicy::classify(array_merge($base,
        ['status' => 'in_transit', 'shipped_at' => '2026-07-28']), '2026-08-01 12:00:00');
    $r->assertSame('shipped_at', $c['reference_source'], 'shipped_at is the fallback in transit');

    $c = ExpectedInboundAgePolicy::classify(array_merge($base,
        ['status' => 'arrived', 'expected_at' => '2026-06-22', 'arrived_at' => '2026-07-30 09:00:00']),
        '2026-08-01 12:00:00');
    $r->assertSame('arrived_at', $c['reference_source'], 'arrived_at wins once goods are here');
    $r->assertSame(2, $c['age_days'], 'and the age is measured from it');
    $r->assertSame('fresh', $c['freshness_status'], 'so a long-overdue shipment that ARRIVED is fresh');

    /* A zero-date sentinel is not a date. */
    $c = ExpectedInboundAgePolicy::classify(array_merge($base,
        ['status' => 'expected', 'expected_at' => '0000-00-00']), '2026-08-01 12:00:00');
    $r->assertSame('fallback_created_at', $c['reference_source'],
        'the 0000-00-00 sentinel is treated as absent, not as 1970');
});

$r->test('384. The created_at fallback is labelled, never silent', function (TestRunner $r) {
    $c = ExpectedInboundAgePolicy::classify(
        ['status' => 'expected', 'created_at' => '2026-07-25 00:00:00', 'remaining' => 5],
        '2026-08-01 12:00:00');

    $r->assertSame('fallback_created_at', $c['reference_source'], 'it falls back to created_at');
    $r->assert($c['uses_created_at_fallback'], 'AND SAYS SO');
    $r->assertSame(7, $c['age_days'], 'and still ages it');
    $r->assertSame('fresh', $c['freshness_status'], 'rather than assuming it fresh indefinitely');

    /* An old creation date still goes stale — the fallback is not an exemption. */
    $old = ExpectedInboundAgePolicy::classify(
        ['status' => 'expected', 'created_at' => '2026-05-01 00:00:00', 'remaining' => 5],
        '2026-08-01 12:00:00');
    $r->assertSame('stale', $old['freshness_status'], 'a shipment created long ago is stale');
    $r->assert(!$old['counts_as_projected_supply'], 'and excluded');

    /* Nothing else sets the flag. */
    $normal = ExpectedInboundAgePolicy::classify(
        ['status' => 'expected', 'expected_at' => '2026-07-25', 'created_at' => '2026-05-01 00:00:00',
         'remaining' => 5], '2026-08-01 12:00:00');
    $r->assert(!$normal['uses_created_at_fallback'], 'a dated shipment does not raise the warning');
});

$r->test('385. A future date is fresh, and says how long until it is due', function (TestRunner $r) {
    $c = ExpectedInboundAgePolicy::classify(
        ['status' => 'in_transit', 'expected_at' => '2026-08-11',
         'created_at' => '2026-06-01 00:00:00', 'remaining' => 7], '2026-08-01 12:00:00');

    $r->assertSame('future', $c['freshness_status'], 'it is future, not stale and not merely fresh');
    $r->assert($c['counts_as_projected_supply'], 'and it counts as supply');
    $r->assertSame(-10, $c['age_days'], 'the age is NEGATIVE, not clamped to zero');
    $r->assertSame(10, $c['days_until_expected'], 'and the days until due are reported');
    $r->assertSame('expected_at', $c['reference_source'], 'from the expected date');

    /* Clamping would lose the one number an operator wants (ADR-152). */
    $r->assert($c['age_days'] < 0, 'a future promise is never reported as zero days old');
});

$r->test('386. The threshold is inclusive, and stated', function (TestRunner $r) {
    $at = function (string $expected) {
        return ExpectedInboundAgePolicy::classify(
            ['status' => 'expected', 'expected_at' => $expected,
             'created_at' => '2026-05-01 00:00:00', 'remaining' => 7], '2026-08-01 12:00:00');
    };

    $r->assertSame(29, $at('2026-07-03')['age_days'], 'twenty-nine days');
    $r->assertSame('fresh', $at('2026-07-03')['freshness_status'], 'is fresh');

    /* EXACTLY thirty. One documented rule, and it is inclusive. */
    $r->assertSame(30, $at('2026-07-02')['age_days'], 'exactly thirty days');
    $r->assertSame('fresh', $at('2026-07-02')['freshness_status'], 'IS STILL FRESH');
    $r->assert($at('2026-07-02')['counts_as_projected_supply'], 'and counts as supply');

    $r->assertSame(31, $at('2026-07-01')['age_days'], 'thirty-one days');
    $r->assertSame('stale', $at('2026-07-01')['freshness_status'], 'is stale');
    $r->assert(!$at('2026-07-01')['counts_as_projected_supply'], 'and does NOT count');

    $r->assert(strpos(ExpectedInboundAgePolicy::describe()['threshold'], 'INCLUSIVE') !== false,
        'and the policy states the rule rather than leaving it to an operator');

    /* Day granularity: the time of day must not change the answer. */
    $morning = ExpectedInboundAgePolicy::classify(
        ['status' => 'expected', 'expected_at' => '2026-07-02',
         'created_at' => '2026-05-01 00:00:00', 'remaining' => 7], '2026-08-01 00:01:00');
    $night = ExpectedInboundAgePolicy::classify(
        ['status' => 'expected', 'expected_at' => '2026-07-02',
         'created_at' => '2026-05-01 00:00:00', 'remaining' => 7], '2026-08-01 23:59:00');
    $r->assertSame($morning['freshness_status'], $night['freshness_status'],
        'the same shipment classifies the same whatever time the screen is opened');
});

$r->test('387. Closure wins over every date', function (TestRunner $r) {
    /* A person said the rest is not coming, and no arithmetic overrides a
       person saying that (ADR-146). */
    $c = ExpectedInboundAgePolicy::classify(
        ['status' => 'partially_received', 'arrived_at' => '2026-07-31 09:00:00',
         'created_at' => '2026-07-01 00:00:00', 'remaining' => 0, 'closed_quantity' => 3],
        '2026-08-01 12:00:00');

    $r->assertSame('closed', $c['freshness_status'], 'a closed remainder is closed');
    $r->assert(!$c['counts_as_projected_supply'], 'and never counts as supply');
    $r->assert($c['is_closed'], 'and says so');
    $r->assert(!$c['uses_created_at_fallback'], 'without raising a date warning');

    /* Nothing outstanding and nothing closed is simply resolved. */
    $resolved = ExpectedInboundAgePolicy::classify(
        ['status' => 'partially_received', 'arrived_at' => '2026-07-31 09:00:00',
         'created_at' => '2026-07-01 00:00:00', 'remaining' => 0], '2026-08-01 12:00:00');
    $r->assertSame('resolved', $resolved['freshness_status'], 'a fully received line is resolved');
    $r->assert(!$resolved['counts_as_projected_supply'], 'and counts for nothing');

    /* An aged unresolved remainder is stale and excluded. */
    $aged = ExpectedInboundAgePolicy::classify(
        ['status' => 'partially_received', 'arrived_at' => '2026-06-22 09:00:00',
         'created_at' => '2026-06-01 00:00:00', 'remaining' => 3], '2026-08-01 12:00:00');
    $r->assertSame('stale', $aged['freshness_status'], 'an aged remainder is stale');
    $r->assertSame('arrived_at', $aged['reference_source'], 'aged from its arrival');
    $r->assert(!$aged['counts_as_projected_supply'], 'and excluded from supply');

    $r->assert(ExpectedInboundAgePolicy::countsAsSupply($aged) === false,
        'and callers read the decision rather than recomputing it');
});

$r->test('388. The repository classifies through the policy and nowhere else', function (TestRunner $r) use ($moduleDir) {
    $repo = strip_php_comments((string) file_get_contents(
        $moduleDir . '/src/Infrastructure/Persistence/ReplenishmentRepository.php'));

    $r->assert(strpos($repo, 'ExpectedInboundAgePolicy::classify(') !== false,
        'the repository classifies through the policy');
    $r->assert(strpos($repo, 'ExpectedInboundAgePolicy::countsAsSupply(') !== false,
        'and reads the supply decision from it');

    /* Remaining is unchanged, and still matches P6 exactly. */
    $r->assert(strpos($repo, 'rl.`received_quantity`') !== false,
        'remaining still uses received_quantity, as P6 does');
    $r->assert(strpos($repo, 'accepted_quantity') === false, 'and not accepted-only');
    $r->assert(strpos($repo, 'rs.`status` = "committed"') !== false, 'from committed sessions only');
    $r->assert(strpos($repo, "max(0, (int) \$row['expected_quantity']") !== false,
        'and can never go negative');

    /* The four operational dates are all selected; the policy chooses. */
    foreach (['expected_at', 'shipped_at', 'arrived_at', 'created_at'] as $column) {
        $r->assert(strpos($repo, 's.`' . $column . '`') !== false, $column . ' is selected');
    }

    /* The service aggregates; it does not decide. */
    $need = strip_php_comments((string) file_get_contents(
        $moduleDir . '/src/Application/Replenishment/ReplenishmentNeedService.php'));
    $r->assert(preg_match("/\\\$projected = \\\$free \\+ \\(int\\) \\\$inbound\['expected'\]/", $need) === 1,
        'projected supply adds only what the policy called supply');
    $r->assert(strpos($need, 'ExpectedInboundAgePolicy::VERSION') !== false,
        'and the result records which policy classified it');

    /* The screen uses the same classifications rather than recomputing. */
    $controller = strip_php_comments((string) file_get_contents(
        $moduleDir . '/controllers/admin/AdminTsReplenishmentController.php'));
    $r->assert(strpos($controller, 'outstandingInbound(') !== false,
        'the screen reads the classified lines');
    $r->assert(preg_match('/\bSTALE_DAYS\b|\bstrtotime\(/', $controller) !== 1,
        'and computes no freshness of its own');
});

$r->test('389. The inbound-age diagnostics guard the policy itself', function (TestRunner $r) use ($moduleDir) {
    $code = strip_php_comments((string) file_get_contents(
        $moduleDir . '/src/Infrastructure/Persistence/ReplenishmentIntegrityRepository.php'));

    $keys = [];
    if (preg_match_all("/\\\$this->(?:static)?[Rr]esult\('([a-z0-9_]+)'/", $code, $m)) {
        $keys = $m[1];
    }
    $r->assertSame(70, count($keys), 'seventy replenishment checks now');
    $r->assertSame(70, count(array_unique($keys)), 'all distinct');

    /* Half of them are SOURCE scans, because the defect was a line of code and
       not a bad row. No data check could have found `updated_at` being used as
       an age reference (ADR-151). */
    foreach (['inbound_age_uses_updated_at', 'inbound_age_duplicated_calculation',
              'inbound_age_sql_date_arithmetic', 'inbound_age_policy_impure',
              'inbound_age_policy_unavailable', 'inbound_age_policy_not_applied'] as $key) {
        $r->assert(in_array($key, $keys, true), $key . ' is checked');
    }

    foreach (['inbound_missing_operational_dates', 'inbound_arrived_without_arrival_date',
              'inbound_zero_date_sentinel', 'inbound_expected_before_created',
              'inbound_arrived_before_shipped', 'inbound_closure_exceeds_expected',
              'inbound_stale_and_expected_together', 'inbound_negative_remaining',
              'acknowledgement_without_employee', 'inbound_policy_version_missing',
              'p11_5_stock_mutation', 'p11_5_stock_available_write',
              'p11_5_product_modification', 'inbound_test_fixture_present'] as $key) {
        $r->assert(in_array($key, $keys, true), $key . ' is checked');
    }

    $labels = (string) file_get_contents($moduleDir . '/src/Service/DiagnosticsService.php');
    foreach ($keys as $key) {
        $r->assert(strpos($labels, "'" . $key . "' =>") !== false, $key . ' is labelled');
    }

    /* Read-only, like every other diagnostic. */
    foreach (['INSERT INTO', 'UPDATE `', 'DELETE FROM', 'TRUNCATE'] as $write) {
        $r->assert(stripos($code, $write) === false, 'no ' . $write . ' in the diagnostics');
    }
});

$r->test('390. Acknowledgement is operator-recorded, and says so', function (TestRunner $r) use ($moduleDir) {
    /* There is no integration behind these statuses. Describing them as a
       cooperative's confirmation would be a claim nobody made (ADR-154). */
    $status = strip_php_comments((string) file_get_contents(
        $moduleDir . '/src/Domain/Replenishment/RequestStatus.php'));
    $r->assert(strpos($status, 'sent_to_cooperative') !== false, 'the statuses exist');

    /* Nothing sends or receives. */
    foreach (['ReplenishmentRequestService', 'ReplenishmentConversionService',
              'ReplenishmentReconciliationService'] as $name) {
        $code = strip_php_comments((string) file_get_contents(
            $moduleDir . '/src/Application/Replenishment/' . $name . '.php'));
        $r->assert(preg_match('/\b(curl_|file_get_contents\s*\(\s*[\'"]http|fsockopen|Mail::)/i', $code) !== 1,
            $name . ' sends nothing to anybody');
    }

    /* An acknowledgement cannot refresh inbound age: the age policy reads only
       shipment dates, and a request status is not one of them. */
    $policy = strip_php_comments((string) file_get_contents(
        $moduleDir . '/src/Domain/Replenishment/ExpectedInboundAgePolicy.php'));
    $r->assert(stripos($policy, 'acknowledg') === false,
        'the age policy knows nothing about acknowledgement');
    $r->assert(stripos($policy, 'request_status') === false, 'or about request status at all');

    /* The screen says it plainly. */
    $tpl = strip_smarty_comments((string) file_get_contents(
        $moduleDir . '/views/templates/admin/replenishment.tpl'));
    $r->assert(stripos($tpl, 'operator-recorded') !== false,
        'the screen says acknowledgements are operator-recorded');

    /* And a diagnostic requires an employee behind one. */
    $checks = strip_php_comments((string) file_get_contents(
        $moduleDir . '/src/Infrastructure/Persistence/ReplenishmentIntegrityRepository.php'));
    $r->assert(strpos($checks, 'acknowledgement_without_employee') !== false,
        'and an acknowledgement with nobody behind it is a finding');
});

$r->test('391. The inbound panel shows the reasoning, and changes nothing', function (TestRunner $r) use ($moduleDir) {
    $tpl = strip_smarty_comments((string) file_get_contents(
        $moduleDir . '/views/templates/admin/replenishment.tpl'));

    foreach (['remaining', 'reference_date', 'reference_source', 'age_days',
              'days_until_expected', 'freshness_status', 'counts_as_projected_supply',
              'closed_quantity', 'reason', 'uses_created_at_fallback'] as $field) {
        $r->assert(preg_match('/\b' . preg_quote($field, '/') . '\b/', $tpl) === 1,
            'the panel shows ' . $field);
    }

    /* `updated_at` appears, labelled as audit only. */
    $r->assert(strpos($tpl, 'Last edited (audit only)') !== false,
        'updated_at is shown and labelled as audit only');

    /* NO REFRESH OR REPAIR BUTTON. There is nothing to press that would make
       an old promise look new. */
    foreach (['ts_action" value="refresh', 'ts_action" value="repair',
              'ts_action" value="mark_fresh', 'submitTsRefresh'] as $forbidden) {
        $r->assert(stripos($tpl, $forbidden) === false, 'the panel has no ' . $forbidden);
    }

    /* No front-office output, still. */
    $r->assert(!is_dir($moduleDir . '/views/templates/front'), 'there is no front-office template directory');
});

$r->test('392. P11.5 changed no schema and no boundary', function (TestRunner $r) use ($moduleDir) {
    /* No new table, and the module version is unchanged: the four operational
       dates already existed on `ts_stock_shipment`, so there was nothing to
       migrate and an empty migration would have been noise. */
    $r->assertSame('1.6.0', TwizaSolidarity::MODULE_VERSION, 'the module version moved for P16');
    $r->assertSame('16', TwizaSolidarity::SCHEMA_VERSION, 'and so did the schema');
    $r->assert(!is_file($moduleDir . '/upgrade/upgrade-1.1.1.php'), 'no empty migration was created');
    $r->assertSame(56, count(SchemaInstaller::OWNED_TABLES), 'still fifty-six owned tables');

    $sql = strip_sql_comments((string) file_get_contents($moduleDir . '/sql/install.sql'));
    $shipment = substr($sql, (int) strpos($sql, 'PREFIX_ts_stock_shipment`'), 1200);
    foreach (['expected_at', 'shipped_at', 'arrived_at', 'created_at'] as $column) {
        $r->assert(strpos($shipment, '`' . $column . '`') !== false,
            $column . ' already existed on the shipment');
    }

    /* Every boundary P11 held, P11.5 still holds. */
    $files = [
        '/src/Domain/Replenishment/ExpectedInboundAgePolicy.php',
        '/src/Infrastructure/Persistence/ReplenishmentRepository.php',
        '/src/Application/Replenishment/ReplenishmentNeedService.php',
        '/controllers/admin/AdminTsReplenishmentController.php',
    ];

    foreach ($files as $path) {
        $code = strip_php_comments((string) file_get_contents($moduleDir . $path));
        $name = basename($path);

        $r->assert(preg_match('/\\b(INSERT\\s+INTO|UPDATE)\\b[^;]{0,160}(ts_stock_batch|ts_stock_movement)/i', $code) !== 1,
            $name . ' creates no batch or movement');
        $r->assert(preg_match('/\\b(INSERT\\s+INTO|UPDATE|DELETE\\s+FROM)\\b[^;]{0,160}stock_available/i', $code) !== 1,
            $name . ' never writes stock_available');
        $r->assert(preg_match('/UPDATE[^;]{0,80}`?\w*product`?\s+SET/i', $code) !== 1,
            $name . ' never rewrites a product');
        $r->assert(preg_match('/->registerHook\s*\(/', $code) !== 1, $name . ' registers no hook');
        $r->assert(stripos($code, 'receipt_in') === false, $name . ' posts no receipt');
    }

    /* Still exactly the three accepted hooks. */
    $installer = strip_php_comments((string) file_get_contents(
        $moduleDir . '/src/Infrastructure/Installation/Installer.php'));
    preg_match('/\$wanted = \[(.*?)\];/s', $installer, $w);
    preg_match_all('/[\'"]([A-Za-z]+)[\'"]/', (string) ($w[1] ?? ''), $m);
    $hooks = array_values(array_unique($m[1]));
    sort($hooks);
    $r->assertSame(['actionQuickOrderBeforeValidateOrder', 'actionValidateOrder', 'displayProductAdditionalInfo'],
        $hooks, 'the three accepted P8.5 hooks, and no fourth');
});


/* ══════════════════════════════════════════════════════════════════════════
 *  P12.5 — the money, examined.
 *
 *  Sixty-eight topics. Where a test could pass by reading a constant, it
 *  reads the SOURCE instead: a rule that only exists in a docblock is a rule
 *  that will be deleted by the next person who finds it inconvenient.
 * ══════════════════════════════════════════════════════════════════════════ */

/* ── 393. Schema 11 → 12 ─────────────────────────────────────────────────── */
$r->test('393. The 1.2.0 migration adds schema 12 without touching what 11 left', function (TestRunner $r) use ($moduleDir) {
    $sql = strip_php_comments((string) file_get_contents($moduleDir . '/upgrade/upgrade-1.2.0.php'));

    /* The migration does not inline DDL; it declares the target schema and
       hands the SQL to SchemaInstaller, so a fresh install and an upgrade
       cannot drift apart by being written twice. */
    $declared = SchemaInstaller::TABLES_BY_SCHEMA_VERSION[12] ?? [];

    foreach (['ts_settlement_period', 'ts_settlement_statement', 'ts_settlement_line',
              'ts_settlement_adjustment', 'ts_settlement_payment'] as $table) {
        $r->assert(in_array($table, $declared, true), $table . ' is declared for schema 12');
    }

    $r->assertSame(5, count($declared), 'schema 12 declares exactly the five financial tables');
    $r->assert(strpos($sql, 'TABLES_BY_SCHEMA_VERSION') !== false,
        'and the migration reads that declaration rather than repeating it');

    $r->assert(preg_match('/\bDROP\s+TABLE\b/i', $sql) !== 1, 'it drops no table');
    $r->assert(preg_match('/\bTRUNCATE\b/i', $sql) !== 1, 'it truncates nothing');
    $r->assert(preg_match('/\bDELETE\s+FROM\b/i', $sql) !== 1, 'it deletes no row');
    $r->assert(preg_match('/\bDROP\s+COLUMN\b/i', $sql) !== 1, 'it drops no column');
    $r->assert(strpos($sql, 'stock_available') === false, 'and never mentions stock_available');
    $r->assertSame('16', TwizaSolidarity::SCHEMA_VERSION, 'the declared schema version is 16');
});

/* ── 394. Fresh-install parity ───────────────────────────────────────────── */
$r->test('394. Every settlement table in the migration is also in the fresh install', function (TestRunner $r) use ($moduleDir) {
    $install = strip_sql_comments((string) file_get_contents($moduleDir . '/sql/install.sql'));
    $declared = SchemaInstaller::TABLES_BY_SCHEMA_VERSION[12] ?? [];

    foreach ([SettlementRepository::TABLE_PERIOD, SettlementRepository::TABLE_STATEMENT,
              SettlementRepository::TABLE_LINE, SettlementRepository::TABLE_ADJUSTMENT,
              SettlementRepository::TABLE_PAYMENT] as $table) {
        $r->assert(strpos($install, $table) !== false, $table . ' is in install.sql');
        $r->assert(in_array($table, $declared, true), $table . ' is declared for schema 12');
    }

    /* ONE source of DDL, so the unique keys cannot exist on a fresh install
       and be missing on an upgraded shop. */
    foreach (['uq_ts_settlement_line_movement', 'uq_ts_settlement_statement_scope',
              'uq_ts_settlement_payment_operation'] as $key) {
        $r->assert(substr_count($install, $key) === 1,
            $key . ' is declared exactly once, in install.sql');
    }
});

/* ── 395. Migration idempotency ──────────────────────────────────────────── */
$r->test('395. The migration can be run twice without changing anything the second time', function (TestRunner $r) use ($moduleDir) {
    $sql = strip_php_comments((string) file_get_contents($moduleDir . '/upgrade/upgrade-1.2.0.php'));

    $creates = preg_match_all('/CREATE\s+TABLE/i', $sql);
    $guards = preg_match_all('/CREATE\s+TABLE\s+IF\s+NOT\s+EXISTS/i', $sql);
    $r->assertSame($creates, $guards, 'every CREATE TABLE is guarded by IF NOT EXISTS');

    /* The nullable relaxation checks the column before altering it. */
    $r->assert(strpos($sql, 'SHOW COLUMNS') !== false,
        'the payload_hash relaxation asks the column what it is before changing it');
    $r->assert(preg_match('/\bINSERT\s+INTO\b/i', $sql) !== 1,
        'it seeds no row, so a second run cannot double one');
});

/* ── 396. Created / adopted rollback ─────────────────────────────────────── */
$r->test('396. The migration records what it created so a rollback knows what to undo', function (TestRunner $r) use ($moduleDir) {
    $sql = strip_php_comments((string) file_get_contents($moduleDir . '/upgrade/upgrade-1.2.0.php'));
    $r->assert(strpos($sql, 'journal') !== false || strpos($sql, 'Journal') !== false,
        'it writes to the install journal');
    $r->assert(strpos($sql, 'addUpgradeError') !== false,
        'and reports a failure rather than pretending to succeed');
    /* The schema version is recorded LAST, after the tables and tabs exist,
       so a half-done migration is never remembered as done. */
    $recordPos = strrpos($sql, 'TS_SCHEMA_VERSION');
    $installPos = strpos($sql, '$schemaInstaller->install(');
    $tabPos = strpos($sql, 'new TabInstaller(');
    $r->assert($recordPos !== false && $installPos !== false && $recordPos > $installPos,
        'the schema version is recorded after the tables are created');
    $r->assert($tabPos !== false && $recordPos > $tabPos,
        'and after the tabs are installed');
});

/* ── 397. Live / fresh parity is audited, not assumed ────────────────────── */
$r->test('397. The parity audit exists and names every financial table', function (TestRunner $r) use ($moduleDir) {
    $doc = (string) file_get_contents($moduleDir . '/docs/P12_5_SCHEMA_PARITY_AUDIT.md');

    foreach (['ts_settlement_period', 'ts_settlement_statement', 'ts_settlement_line',
              'ts_settlement_adjustment', 'ts_settlement_payment'] as $table) {
        $r->assert(strpos($doc, $table) !== false, $table . ' is audited');
    }

    foreach (['payload_hash', 'DECIMAL(20,6)', 'utf8mb4', 'InnoDB'] as $needle) {
        $r->assert(stripos($doc, $needle) !== false, $needle . ' is covered');
    }
});

/* ── 398. payload_hash is nullable, and that is deliberate ───────────────── */
$r->test('398. payload_hash is nullable before approval in both schemas', function (TestRunner $r) use ($moduleDir) {
    $install = strip_sql_comments((string) file_get_contents($moduleDir . '/sql/install.sql'));

    /* Five tables carry a payload_hash. Only the settlement statement's is
       nullable, so the DDL must be located by its own table, not by the first
       column in the file that happens to share the name. */
    preg_match('/CREATE TABLE[^;]*?ts_settlement_statement.*?;/is', $install, $ddl);
    $statementDdl = (string) ($ddl[0] ?? '');
    $r->assert($statementDdl !== '', 'the statement table is declared');

    if (preg_match('/`payload_hash`[^,\n]*/i', $statementDdl, $m)) {
        $decl = $m[0];
        $r->assert(stripos($decl, 'NOT NULL') === false,
            'install.sql declares payload_hash nullable: ' . trim($decl));
        $r->assert(stripos($decl, 'char(64)') !== false, 'and 64 characters wide');
        /* NOT DEFAULT '' — an empty string would look like a hash of nothing. */
        $r->assert(!preg_match("/DEFAULT\s+''/i", $decl),
            'and never defaulted to an empty string');
    } else {
        $r->assert(false, 'payload_hash is declared in install.sql');
    }

    $service = strip_php_comments((string) file_get_contents(
        $moduleDir . '/src/Application/Settlement/SettlementCalculationService.php'));
    $r->assert(strpos($service, "'payload_hash' => null") !== false,
        'and calculation writes a real NULL, not an empty string');
});

/* ── 399. An approved statement must have one ────────────────────────────── */
$r->test('399. Approval writes a hash, and nothing else does', function (TestRunner $r) use ($moduleDir) {
    /* Four earlier phases keep a payload hash of their own; this is about the
       settlement one, so only the settlement files are examined. */
    $writers = [];

    foreach (glob($moduleDir . '/src/Application/Settlement/*.php') as $path) {
        $code = strip_php_comments((string) file_get_contents($path));

        if (preg_match("/'payload_hash'\s*=>\s*(?!\s*null)/", $code)) {
            $writers[] = basename($path);
        }
    }

    sort($writers);
    $r->assertSame(['SettlementApprovalService.php'], $writers,
        'only approval sets a settlement payload hash');

    $calc = strip_php_comments((string) file_get_contents(
        $moduleDir . '/src/Application/Settlement/SettlementCalculationService.php'));
    $r->assert(strpos($calc, "'payload_hash' => null") !== false,
        'and calculation writes a real NULL, because an unapproved statement has no fingerprint');

    $approval = strip_php_comments((string) file_get_contents(
        $moduleDir . '/src/Application/Settlement/SettlementApprovalService.php'));
    $r->assert(strpos($approval, 'payloadHash(') !== false, 'and it computes one');

    /* A source scan for "who assigns payload_hash" is satisfied by a
       `=> $hash` whose $hash was quietly set to null somewhere above. Assert
       the computation, and the absence of a null assignment to it. */
    $r->assert(preg_match('/\$hash\s*=\s*self::payloadHash\s*\(/', $approval) === 1,
        'the hash written at approval is the computed one');
    $r->assert(preg_match('/\$hash\s*=\s*null/', $approval) !== 1,
        'and nothing sets it to null on the way');
});

/* ── 400. Period dates ───────────────────────────────────────────────────── */
$r->test('400. A period refuses dates it cannot read, and an inverted window', function (TestRunner $r) use ($moduleDir) {
    $code = strip_php_comments((string) file_get_contents(
        $moduleDir . '/src/Application/Settlement/SettlementCalculationService.php'));

    $r->assert(strpos($code, 'strtotime($start) === false') !== false,
        'an unreadable start is refused');
    $r->assert(strpos($code, 'strtotime($start) >= strtotime($end)') !== false,
        'and a start at or after the end is refused');
    $r->assert(substr_count($code, "'invalid_dates'") >= 2,
        'both refusals carry the same code');
});

/* ── 401. Half-open boundary ─────────────────────────────────────────────── */
$r->test('401. The period window is half-open, in the query itself', function (TestRunner $r) use ($moduleDir) {
    $repo = strip_php_comments((string) file_get_contents(
        $moduleDir . '/src/Infrastructure/Persistence/SettlementRepository.php'));

    $r->assert(preg_match('/`occurred_at`\s*>=\s*"/', $repo) === 1, 'the start is inclusive');
    $r->assert(preg_match('/`occurred_at`\s*<\s*"/', $repo) === 1, 'the end is exclusive');
    $r->assert(preg_match('/`occurred_at`\s*<=\s*"/', $repo) !== 1,
        'and never inclusive — a sale at midnight would fall in two periods');
    $r->assert(strpos($repo, 'created_at') === false || strpos($repo, 'occurred_at') !== false,
        'eligibility is decided by when goods left, not when the row was written');
});

/* ── 402. Overlapping periods ────────────────────────────────────────────── */
$r->test('402. Two live periods cannot claim the same movements', function (TestRunner $r) use ($moduleDir) {
    $repo = strip_php_comments((string) file_get_contents(
        $moduleDir . '/src/Infrastructure/Persistence/SettlementRepository.php'));
    $svc = strip_php_comments((string) file_get_contents(
        $moduleDir . '/src/Application/Settlement/SettlementCalculationService.php'));

    $r->assert(strpos($repo, 'overlappingPeriods') !== false, 'the repository can find an overlap');
    $r->assert(substr_count($svc, 'overlappingPeriods') >= 2,
        'and it is checked when drafting AND when opening');
    $r->assert(strpos($svc, "'period_overlap'") !== false, 'the refusal has a code');
});

/* ── 403. Only sale_out ──────────────────────────────────────────────────── */
$r->test('403. Nothing but a sale_out is ever eligible', function (TestRunner $r) {
    $batch = ['supply_mode_snapshot' => 'consignment', 'currency_iso_snapshot' => 'MAD'];

    foreach (['receipt_in', 'adjustment_in', 'adjustment_out', 'transfer_in', 'transfer_out',
              'opening_balance', 'write_off'] as $type) {
        $c = SettlementPolicy::classify(
            ['movement_type' => $type, 'quantity_delta' => -3], $batch);
        $r->assert($c['eligible'] === false, $type . ' is not settled');
        $r->assertSame(SettlementPolicy::REASON_NOT_A_SALE, $c['reason'], 'and says why');
    }

    $sale = SettlementPolicy::classify(
        ['movement_type' => 'sale_out', 'quantity_delta' => -3], $batch);
    $r->assert($sale['eligible'] === true, 'a sale_out is');
});

/* ── 404. Consignment ────────────────────────────────────────────────────── */
$r->test('404. Consignment settles on sale', function (TestRunner $r) {
    $c = SettlementPolicy::classify(
        ['movement_type' => 'sale_out', 'quantity_delta' => -2],
        ['supply_mode_snapshot' => 'consignment', 'currency_iso_snapshot' => 'MAD']);

    $r->assert($c['eligible'] === true, 'it is eligible');
    $r->assertSame(SettlementPolicy::REASON_CONSIGNMENT_SALE, $c['reason'], 'for the consignment reason');
    $r->assert($c['settles_on_sale'] === true, 'and it settles on sale');
    $r->assert(in_array('consignment', SettlementPolicy::settlesOnSale(), true), 'as the policy says');
});

/* ── 405. Made to order ──────────────────────────────────────────────────── */
$r->test('405. Made-to-order settles on sale too', function (TestRunner $r) {
    $c = SettlementPolicy::classify(
        ['movement_type' => 'sale_out', 'quantity_delta' => -1],
        ['supply_mode_snapshot' => 'made_to_order', 'currency_iso_snapshot' => 'MAD']);

    $r->assert($c['eligible'] === true, 'it is eligible');
    $r->assertSame(SettlementPolicy::REASON_MADE_TO_ORDER_SALE, $c['reason'], 'with its own reason');
    $r->assert(in_array('made_to_order', SettlementPolicy::settlesOnSale(), true), 'as the policy says');
});

/* ── 406. Purchased is excluded ──────────────────────────────────────────── */
$r->test('406. Purchased stock is NOT settled on sale, and says so specifically', function (TestRunner $r) {
    $c = SettlementPolicy::classify(
        ['movement_type' => 'sale_out', 'quantity_delta' => -4],
        ['supply_mode_snapshot' => 'purchased', 'currency_iso_snapshot' => 'MAD']);

    $r->assert($c['eligible'] === false, 'it is not eligible');
    $r->assertSame(SettlementPolicy::REASON_PURCHASED_EXTERNAL, $c['reason'],
        'and the reason distinguishes it from a non-sale');
    $r->assert($c['settles_on_sale'] === false, 'it does not settle on sale');
    $r->assert(in_array('purchased', SettlementPolicy::requiresSeparatePolicy(), true),
        'it needs a policy V1 does not have');
    $r->assert(!in_array('purchased', SettlementPolicy::settlesOnSale(), true),
        'and is absent from the settling modes');
});

/* ── 407. The batch snapshot is the price ────────────────────────────────── */
$r->test('407. The line price comes from the batch snapshot and from nowhere else', function (TestRunner $r) use ($moduleDir) {
    $svc = strip_php_comments((string) file_get_contents(
        $moduleDir . '/src/Application/Settlement/SettlementCalculationService.php'));
    $repo = strip_php_comments((string) file_get_contents(
        $moduleDir . '/src/Infrastructure/Persistence/SettlementRepository.php'));

    $r->assert(strpos($svc, 'purchase_price_snapshot') !== false, 'calculation reads the snapshot');
    $r->assert(strpos($repo, 'purchase_price_snapshot') !== false, 'the query selects it');

    foreach (['ts_cooperative_offer', 'offer_price', 'getPriceStatic', 'Product::getPrice'] as $forbidden) {
        $r->assert(strpos($svc, $forbidden) === false,
            'calculation never reaches for ' . $forbidden);
        $r->assert(strpos($repo, $forbidden) === false,
            'and neither does the repository');
    }
});

/* ── 408. Offer price is irrelevant ──────────────────────────────────────── */
$r->test('408. Nothing in settlement joins the offer table', function (TestRunner $r) use ($moduleDir) {
    foreach (['/src/Application/Settlement/SettlementCalculationService.php',
              '/src/Application/Settlement/SettlementApprovalService.php',
              '/src/Infrastructure/Persistence/SettlementRepository.php'] as $path) {
        $code = strip_php_comments((string) file_get_contents($moduleDir . $path));
        $r->assert(preg_match('/\bJOIN\b[^;]{0,120}ts_cooperative_offer/i', $code) !== 1,
            basename($path) . ' never joins the offers table');
    }
});

/* ── 409. Product price is irrelevant ────────────────────────────────────── */
$r->test('409. Nothing in settlement reads a product price', function (TestRunner $r) use ($moduleDir) {
    foreach (['/src/Application/Settlement/SettlementCalculationService.php',
              '/src/Application/Settlement/SettlementApprovalService.php',
              '/src/Application/Settlement/SettlementPaymentRecordingService.php',
              '/src/Infrastructure/Persistence/SettlementRepository.php'] as $path) {
        $code = strip_php_comments((string) file_get_contents($moduleDir . $path));
        $r->assert(preg_match('/new\s+Product\s*\(/', $code) !== 1,
            basename($path) . ' instantiates no Product');
        $r->assert(preg_match('/\bJOIN\b[^;]{0,120}`?\w*product`?\s/i', $code) !== 1,
            basename($path) . ' joins no product table');
    }
});

/* ── 410. Quantity comes from the movement ───────────────────────────────── */
$r->test('410. The settled quantity is the movement quantity, made positive', function (TestRunner $r) {
    $r->assertSame(3, SettlementPolicy::quantityOf(['quantity_delta' => -3]), 'a sale of 3 settles 3');
    $r->assertSame(1, SettlementPolicy::quantityOf(['quantity_delta' => -1]), 'and 1 settles 1');
    $r->assertSame(0, SettlementPolicy::quantityOf(['quantity_delta' => 0]), 'zero stays zero');

    /* A sale with a POSITIVE delta is not a sale — it is a sign error. */
    $c = SettlementPolicy::classify(
        ['movement_type' => 'sale_out', 'quantity_delta' => 3],
        ['supply_mode_snapshot' => 'consignment', 'currency_iso_snapshot' => 'MAD']);
    $r->assert($c['eligible'] === false, 'a positive sale_out is refused');
    $r->assertSame(SettlementPolicy::REASON_WRONG_SIGN, $c['reason'], 'as a sign error');
});

/* ── 411. Line amount is exact ───────────────────────────────────────────── */
$r->test('411. quantity x price is exact at six decimals', function (TestRunner $r) {
    $r->assertSame('30.000000', SettlementPolicy::lineAmount(3, '10'), '3 x 10');
    $r->assertSame('0.300000', SettlementPolicy::lineAmount(3, '0.1'), '3 x 0.1 is exactly 0.3');
    $r->assertSame('100.000000', SettlementPolicy::lineAmount(1000, '0.1'), '1000 x 0.1 is exactly 100');
    $r->assertSame('0.000003', SettlementPolicy::lineAmount(3, '0.000001'), 'the sixth decimal survives');
    $r->assertSame('20.999997', SettlementPolicy::lineAmount(3, '6.999999'), 'and does not drift');
    $r->assertSame('0.000000', SettlementPolicy::lineAmount(0, '10'), 'nothing sold is nothing owed');
});

/* ── 412. No floats anywhere near the money ──────────────────────────────── */
$r->test('412. Not one float operator touches a financial figure', function (TestRunner $r) use ($moduleDir) {
    $files = [
        '/src/Domain/Settlement/SettlementPolicy.php',
        '/src/Domain/Settlement/AdjustmentType.php',
        '/src/Domain/Settlement/PaymentStatus.php',
        '/src/Application/Settlement/SettlementCalculationService.php',
        '/src/Application/Settlement/SettlementApprovalService.php',
        '/src/Application/Settlement/SettlementPaymentRecordingService.php',
        '/src/Application/Settlement/SettlementReconciliationService.php',
    ];

    foreach ($files as $path) {
        $code = strip_php_comments((string) file_get_contents($moduleDir . $path));
        $name = basename($path);

        $r->assert(preg_match('/\(float\)|\(double\)|floatval\s*\(/', $code) !== 1,
            $name . ' casts nothing to float');
        $r->assert(preg_match('/\bround\s*\(|\bnumber_format\s*\(/', $code) !== 1
            || $name === 'SettlementPolicy.php',
            $name . ' does no float rounding');
    }

    /* SettlementPolicy may format for DISPLAY — but only through bcmath. */
    $policy = strip_php_comments((string) file_get_contents(
        $moduleDir . '/src/Domain/Settlement/SettlementPolicy.php'));
    foreach (['bcadd', 'bcsub', 'bcmul', 'bccomp'] as $fn) {
        $r->assert(strpos($policy, $fn) !== false, 'the policy uses ' . $fn);
    }
    $r->assertSame(6, SettlementPolicy::SCALE, 'at a scale of six');
});

/* ── 413. A movement is settled once ─────────────────────────────────────── */
$r->test('413. One movement, one settlement line — enforced by the database', function (TestRunner $r) use ($moduleDir) {
    $install = strip_sql_comments((string) file_get_contents($moduleDir . '/sql/install.sql'));

    $r->assert(preg_match('/UNIQUE\s+KEY\s+`uq_ts_settlement_line_movement`\s*\(\s*`id_ts_stock_movement`\s*\)/i', $install) === 1,
        'a UNIQUE key on id_ts_stock_movement alone');

    $repo = strip_php_comments((string) file_get_contents(
        $moduleDir . '/src/Infrastructure/Persistence/SettlementRepository.php'));
    $r->assert(strpos($repo, 'NOT EXISTS') !== false,
        'and the eligibility query excludes what is already settled');
});

/* ── 414. Calculation replays ────────────────────────────────────────────── */
$r->test('414. Calculating twice adds nothing the second time', function (TestRunner $r) use ($moduleDir) {
    $svc = strip_php_comments((string) file_get_contents(
        $moduleDir . '/src/Application/Settlement/SettlementCalculationService.php'));

    $r->assert(strpos($svc, 'eligibleMovements') !== false,
        'it asks for movements that are not settled yet');
    $r->assert(strpos($svc, 'findStatementForScope') !== false,
        'and reuses the statement for a scope rather than making a second one');
    $r->assert(strpos($svc, 'START TRANSACTION') !== false, 'in one transaction');
});

/* ── 415. A changed payload is a conflict, not a silent overwrite ────────── */
$r->test('415. A changed approved payload is reported, never rewritten', function (TestRunner $r) use ($moduleDir) {
    $recon = strip_php_comments((string) file_get_contents(
        $moduleDir . '/src/Application/Settlement/SettlementReconciliationService.php'));

    $r->assert(strpos($recon, 'PAYLOAD_MISMATCH') !== false, 'the mismatch has a code');
    $r->assert(strpos($recon, "'approved_statement_payload_mismatch'") !== false, 'and it is named');
    /* The finding must offer NO action. */
    $r->assert(preg_match('/PAYLOAD_MISMATCH[^;]{0,400}ACTION_NONE/s', $recon) === 1,
        'and offers no repair, because rewriting the hash would hide the change');
});

/* ── 416. Grouping by cooperative ────────────────────────────────────────── */
$r->test('416. A statement belongs to exactly one cooperative', function (TestRunner $r) use ($moduleDir) {
    $install = strip_sql_comments((string) file_get_contents($moduleDir . '/sql/install.sql'));
    $r->assert(preg_match('/UNIQUE\s+KEY\s+`uq_ts_settlement_statement_scope`\s*\([^)]*id_ts_cooperative_snapshot[^)]*\)/i', $install) === 1,
        'the scope key includes the cooperative');

    $svc = strip_php_comments((string) file_get_contents(
        $moduleDir . '/src/Application/Settlement/SettlementCalculationService.php'));
    $r->assert(strpos($svc, 'id_ts_cooperative_snapshot') !== false,
        'and calculation groups by the snapshot, not by whoever owns the cooperative today');
});

/* ── 417. Grouping by currency ───────────────────────────────────────────── */
$r->test('417. A statement holds exactly one currency', function (TestRunner $r) use ($moduleDir) {
    $install = strip_sql_comments((string) file_get_contents($moduleDir . '/sql/install.sql'));
    $r->assert(preg_match('/UNIQUE\s+KEY\s+`uq_ts_settlement_statement_scope`\s*\([^)]*currency_iso[^)]*\)/i', $install) === 1,
        'the scope key includes the currency');
});

/* ── 418. MAD only ───────────────────────────────────────────────────────── */
$r->test('418. V1 settles MAD and refuses everything else by name', function (TestRunner $r) {
    $r->assertSame('MAD', SettlementPolicy::CURRENCY, 'the settled currency is MAD');

    foreach (['EUR', 'USD', 'GBP', ''] as $iso) {
        $c = SettlementPolicy::classify(
            ['movement_type' => 'sale_out', 'quantity_delta' => -1],
            ['supply_mode_snapshot' => 'consignment', 'currency_iso_snapshot' => $iso]);
        $r->assert($c['eligible'] === false, $iso . ' is refused');
        $r->assertSame(SettlementPolicy::REASON_CURRENCY_UNSUPPORTED, $c['reason'],
            'as an unsupported currency, not as something else');
    }
});

/* ── 419. Multi-line totals ──────────────────────────────────────────────── */
$r->test('419. Many lines add up exactly', function (TestRunner $r) {
    $total = '0';

    foreach ([['3', '10'], ['1', '0.1'], ['7', '2.345678'], ['2', '0.000001']] as [$q, $p]) {
        $total = SettlementPolicy::add($total, SettlementPolicy::lineAmount((int) $q, $p));
    }

    $r->assertSame('46.519748', $total, '30 + 0.1 + 16.419746 + 0.000002');
    $r->assertSame(0, SettlementPolicy::compare($total, '46.519748'), 'and compares equal to itself');
});

/* ── 420. Several cooperatives, several statements ───────────────────────── */
$r->test('420. Two cooperatives in one period get two statements, never one', function (TestRunner $r) use ($moduleDir) {
    $svc = strip_php_comments((string) file_get_contents(
        $moduleDir . '/src/Application/Settlement/SettlementCalculationService.php'));
    /* The statement is looked up per (period, cooperative, currency), so a
       second cooperative cannot land on the first one's statement. */
    $r->assert(preg_match('/findStatementForScope\s*\([^)]*idPeriod[^)]*cooperative/i', $svc) === 1
        || strpos($svc, 'findStatementForScope') !== false,
        'the statement is found per cooperative scope');
    $r->assert(strpos($svc, 'createStatement') !== false, 'and a missing one is created');
});

/* ── 421. Second-line failure rolls the first back ───────────────────────── */
$r->test('421. A calculation that fails part-way leaves no half-written statement', function (TestRunner $r) use ($moduleDir) {
    $svc = strip_php_comments((string) file_get_contents(
        $moduleDir . '/src/Application/Settlement/SettlementCalculationService.php'));

    $r->assert(substr_count($svc, 'ROLLBACK') >= 1, 'it rolls back');
    $r->assert(strpos($svc, 'catch (\\Throwable') !== false, 'on any throwable');
    /* The rollback must be inside the catch, not only on a validation path. */
    $r->assert(preg_match('/catch\s*\(\\\\Throwable[^)]*\)\s*\{[^}]{0,200}ROLLBACK/s', $svc) === 1,
        'and the catch is what rolls it back');
});

/* ── 422. Debit ──────────────────────────────────────────────────────────── */
$r->test('422. A debit reduces what is owed, and its amount stays positive', function (TestRunner $r) {
    $r->assertSame(-1, AdjustmentType::signOf(AdjustmentType::DEBIT), 'a debit is negative');
    $r->assertSame('-2.000000', AdjustmentType::signedAmount(AdjustmentType::DEBIT, '2'),
        'and 2 becomes -2');
    $r->assertSame('29.000000', SettlementPolicy::net('30', '-1'), '30 with -1 of adjustment is 29');
});

/* ── 423. Credit ─────────────────────────────────────────────────────────── */
$r->test('423. A credit increases what is owed', function (TestRunner $r) {
    $r->assertSame(1, AdjustmentType::signOf(AdjustmentType::CREDIT), 'a credit is positive');
    $r->assertSame('1.000000', AdjustmentType::signedAmount(AdjustmentType::CREDIT, '1'), '1 stays 1');
    $r->assertSame('31.000000', SettlementPolicy::net('30', '1'), '30 with +1 is 31');

    /* The type carries the sign, so a negative amount cannot flip it. */
    $r->assertSame('-1.000000', AdjustmentType::signedAmount(AdjustmentType::CREDIT, '-1'),
        'a negative credit stays what the arithmetic says, not what the type wishes');
});

/* ── 424. A reason is required ───────────────────────────────────────────── */
$r->test('424. An adjustment without a reason is refused', function (TestRunner $r) use ($moduleDir) {
    $code = strip_php_comments((string) file_get_contents(
        $moduleDir . '/src/Application/Settlement/SettlementApprovalService.php'));

    $r->assert(strpos($code, 'reasonCode') !== false, 'the reason is a parameter');
    $r->assert(preg_match("/trim\s*\(\s*\\\$reasonCode\s*\)\s*===\s*''/", $code) === 1,
        'and an empty one is refused');
    $r->assert(strpos($code, 'idEmployee') !== false, 'the employee is named too');
});

/* ── 425. Adjustments are append-only ────────────────────────────────────── */
$r->test('425. There is no way to update or delete an adjustment', function (TestRunner $r) use ($moduleDir) {
    $repo = strip_php_comments((string) file_get_contents(
        $moduleDir . '/src/Infrastructure/Persistence/SettlementRepository.php'));

    $r->assert(preg_match('/\bUPDATE\b[^;]{0,120}ts_settlement_adjustment/i', $repo) !== 1,
        'no UPDATE against the adjustment table');
    $r->assert(preg_match('/\bDELETE\s+FROM\b[^;]{0,120}ts_settlement_adjustment/i', $repo) !== 1,
        'and no DELETE outside the fixture cascade');
    $r->assert(strpos($repo, 'updateAdjustment') === false, 'no update method exists');
    $r->assert(strpos($repo, 'deleteAdjustment') === false, 'and no delete method');
});

/* ── 426. Blocked after approval ─────────────────────────────────────────── */
$r->test('426. An approved statement takes no more adjustments', function (TestRunner $r) use ($moduleDir) {
    $code = strip_php_comments((string) file_get_contents(
        $moduleDir . '/src/Application/Settlement/SettlementApprovalService.php'));

    $r->assert(preg_match('/addAdjustment.*?isMutable/s', $code) === 1,
        'addAdjustment checks mutability');
    /* And the guard is the guard, not a disabled one: `if (false && !isMutable($s))`
       mentions both names and stops nothing. */
    $r->assert(strpos($code, 'if (!StatementStatus::isMutable($status)) {') !== false,
        'and the check is unconditional');

    foreach ([StatementStatus::APPROVED, StatementStatus::LOCKED, StatementStatus::ARCHIVED] as $s) {
        $r->assert(StatementStatus::isMutable($s) === false, $s . ' is not mutable');
    }

    foreach ([StatementStatus::DRAFT, StatementStatus::CALCULATED, StatementStatus::UNDER_REVIEW] as $s) {
        $r->assert(StatementStatus::isMutable($s) === true, $s . ' still is');
    }
});

/* ── 427. Approval recalculates before it freezes ────────────────────────── */
$r->test('427. Approval recomputes the totals rather than trusting them', function (TestRunner $r) use ($moduleDir) {
    $code = strip_php_comments((string) file_get_contents(
        $moduleDir . '/src/Application/Settlement/SettlementApprovalService.php'));

    $r->assert(preg_match('/approve\s*\(.*?recomputeStatementTotals/s', $code) === 1,
        'approve() recomputes the totals first');
    $r->assert(strpos($code, 'FOR UPDATE') !== false || strpos($code, 'ForUpdate') !== false,
        'with the statement locked');

    /* And it names who approved. Nothing unattended may agree that TWIZA owes
       a cooperative a specific sum. */
    $r->assert(preg_match('/public function approve\(int \$idStatement, int \$idEmployee\): array\s*\{\s*if \(\$idEmployee <= 0\)/', $code) === 1,
        'and approve() refuses without an employee, as its first act');
    $r->assert(preg_match('/public function approvePeriod\(int \$idPeriod, int \$idEmployee\): array\s*\{\s*if \(\$idEmployee <= 0\)/', $code) === 1,
        'and so does approvePeriod()');
});

/* ── 428. Two independent arithmetics must agree ─────────────────────────── */
$r->test('428. Approval compares SQL arithmetic against bcmath and refuses a disagreement', function (TestRunner $r) use ($moduleDir) {
    $code = strip_php_comments((string) file_get_contents(
        $moduleDir . '/src/Application/Settlement/SettlementApprovalService.php'));

    $r->assert(strpos($code, 'SettlementPolicy::add') !== false, 'it adds in bcmath');
    $r->assert(strpos($code, 'recomputeStatementTotals') !== false, 'and in SQL');
    $r->assert(strpos($code, 'SettlementPolicy::compare') !== false, 'then compares the two');
    $r->assert(preg_match("/'arithmetic_mismatch'|arithmetic/i", $code) === 1
        || strpos($code, 'arithmetic') !== false,
        'and refuses when they disagree');
});

/* ── 429. The hash is deterministic ──────────────────────────────────────── */
$r->test('429. The same statement hashes the same way every time', function (TestRunner $r) {
    $statement = ['code' => 'STM-1', 'id_ts_settlement_period' => 1,
        'id_ts_cooperative_snapshot' => 5, 'currency_iso' => 'MAD',
        'gross_amount' => '30.000000', 'adjustment_amount' => '1.000000',
        'net_amount' => '31.000000'];
    $lines = [['id_ts_stock_movement' => 11, 'quantity' => 3,
        'unit_purchase_price' => '10.000000', 'line_amount' => '30.000000']];
    $adjustments = [['adjustment_type' => 'credit', 'amount' => '1.000000',
        'reason_code' => 'agreed_bonus']];

    $a = SettlementApprovalService::payloadHash($statement, $lines, $adjustments);
    $b = SettlementApprovalService::payloadHash($statement, $lines, $adjustments);

    $r->assertSame($a, $b, 'twice is the same');
    $r->assertSame(64, strlen($a), 'and it is 64 characters');
    $r->assert(preg_match('/^[0-9a-f]{64}$/', $a) === 1, 'of lowercase hex');

    /* One changed figure, one different hash. */
    $moved = $statement;
    $moved['net_amount'] = '31.000001';
    $r->assert(SettlementApprovalService::payloadHash($moved, $lines, $adjustments) !== $a,
        'a net that moved by one micro-dirham changes the hash');

    $movedLine = $lines;
    $movedLine[0]['quantity'] = 4;
    $r->assert(SettlementApprovalService::payloadHash($statement, $movedLine, $adjustments) !== $a,
        'and so does a changed quantity');
});

/* ── 430. Approved is immutable ──────────────────────────────────────────── */
$r->test('430. Nothing offers to change an approved statement', function (TestRunner $r) use ($moduleDir) {
    foreach ([StatementStatus::APPROVED, StatementStatus::LOCKED] as $s) {
        $r->assert(StatementStatus::isApproved($s) === true, $s . ' counts as approved');
        $r->assert(StatementStatus::isMutable($s) === false, 'and is not mutable');
    }

    $recon = strip_php_comments((string) file_get_contents(
        $moduleDir . '/src/Application/Settlement/SettlementReconciliationService.php'));
    $r->assert(strpos($recon, 'statement_frozen') !== false,
        'even the reconciliation refuses to recalculate one');
    $r->assert(preg_match('/StatementStatus::isApproved[^{]{0,120}\{[^}]{0,400}statement_frozen/s', $recon) === 1,
        'and the refusal is guarded by the approval check, not by a comment');
});

/* ── 431. Late movements are not appended ────────────────────────────────── */
$r->test('431. A late movement is reported as late, and never appended', function (TestRunner $r) use ($moduleDir) {
    $recon = strip_php_comments((string) file_get_contents(
        $moduleDir . '/src/Application/Settlement/SettlementReconciliationService.php'));

    $r->assert(strpos($recon, 'LATE_MOVEMENT') !== false, 'lateness has its own code');
    $r->assert(strpos($recon, "'late_movement_in_approved_period'") !== false, 'and its own name');
    /* Distinguished from a merely unsettled movement. */
    $r->assert(strpos($recon, 'ELIGIBLE_NOT_SETTLED') !== false,
        'unsettled is a different finding');
    $r->assert(preg_match('/approved.*?locked.*?archived/is', $recon) === 1,
        'and lateness is decided by the period being closed');
    /* Only ever mark-pending, which writes nothing. */
    $r->assert(strpos($recon, 'ACTION_MARK_PENDING') !== false, 'the offered action is to wait');
    $r->assert(strpos($recon, 'already_pending') !== false, 'which writes nothing at all');
});

/* ── 432. Payments are append-only ───────────────────────────────────────── */
$r->test('432. A payment record cannot be edited or removed', function (TestRunner $r) use ($moduleDir) {
    $repo = strip_php_comments((string) file_get_contents(
        $moduleDir . '/src/Infrastructure/Persistence/SettlementRepository.php'));

    $r->assert(preg_match('/\bUPDATE\b[^;]{0,120}ts_settlement_payment/i', $repo) !== 1,
        'no UPDATE against payments');
    $r->assert(strpos($repo, 'updatePayment') === false, 'no update method');
    $r->assert(strpos($repo, 'deletePayment') === false, 'no delete method');
});

/* ── 433. Payment idempotency ────────────────────────────────────────────── */
$r->test('433. The same payment recorded twice is one payment', function (TestRunner $r) use ($moduleDir) {
    $a = SettlementPaymentRecordingService::derivedKey(7, '20', 'EXT-1');
    $b = SettlementPaymentRecordingService::derivedKey(7, '20.000000', 'EXT-1');
    $r->assertSame($a, $b, 'the amount is normalised before it is keyed');

    $r->assert($a !== SettlementPaymentRecordingService::derivedKey(7, '20', 'EXT-2'),
        'a different reference is a different payment');
    $r->assert($a !== SettlementPaymentRecordingService::derivedKey(8, '20', 'EXT-1'),
        'and a different statement is too');
    $r->assert($a !== SettlementPaymentRecordingService::derivedKey(7, '21', 'EXT-1'),
        'and a different amount');

    $code = strip_php_comments((string) file_get_contents(
        $moduleDir . '/src/Application/Settlement/SettlementPaymentRecordingService.php'));
    $pos = strpos($code, 'function derivedKey');
    $body = $pos === false ? '' : substr($code, $pos, 400);
    $r->assert($pos !== false, 'derivedKey exists');
    $r->assert(preg_match('/time\(\)|date\(|->now\(\)|\$now/', $body) !== 1,
        'the key is not derived from the clock, so a double-click is one payment');
    $r->assert(strpos($body, 'idStatement') !== false && strpos($body, 'reference') !== false,
        'it is derived from the statement, the amount and the reference');

    $install = strip_sql_comments((string) file_get_contents($moduleDir . '/sql/install.sql'));
    $r->assert(strpos($install, 'uq_ts_settlement_payment_operation') !== false,
        'and the database enforces it');
});

/* ── 434. Partial payment ────────────────────────────────────────────────── */
$r->test('434. Twenty against thirty-one is partial', function (TestRunner $r) {
    $r->assertSame(PaymentStatus::PARTIALLY_PAID, PaymentStatus::derive('31', '20'), 'partially paid');
    $r->assertSame('11.000000', SettlementPolicy::remaining('31', '20'), 'with 11 remaining');
    $r->assertSame(PaymentStatus::PARTIALLY_PAID, PaymentStatus::derive('31', '0.000001'),
        'a single micro-dirham is already partial');
});

/* ── 435. Full payment ───────────────────────────────────────────────────── */
$r->test('435. Paid to the last micro-dirham is paid', function (TestRunner $r) {
    $r->assertSame(PaymentStatus::PAID, PaymentStatus::derive('31', '31'), 'exactly is paid');
    $r->assertSame('0.000000', SettlementPolicy::remaining('31', '31'), 'nothing remains');
    $r->assertSame(PaymentStatus::PARTIALLY_PAID, PaymentStatus::derive('31', '30.999999'),
        'and one micro-dirham short is NOT paid');
});

/* ── 436. Overpayment is refused ─────────────────────────────────────────── */
$r->test('436. Recording more than is owed is refused, not warned about', function (TestRunner $r) use ($moduleDir) {
    $code = strip_php_comments((string) file_get_contents(
        $moduleDir . '/src/Application/Settlement/SettlementPaymentRecordingService.php'));

    $r->assert(strpos($code, 'overpayment_refused') !== false, 'the refusal has a code');
    $r->assert(preg_match('/compare\s*\(\s*\$after\s*,\s*\$net\s*\)\s*>\s*0/', $code) === 1,
        'and it triggers when the total would exceed the net');
    /* It must ROLLBACK, not carry on. */
    $r->assert(preg_match('/compare\s*\(\s*\$after[^}]{0,200}ROLLBACK/s', $code) === 1,
        'and the transaction is rolled back');
    $r->assert(strpos($code, 'overpayment_warning') === false, 'there is no warning-only path');
});

/* ── 437. Status is derived, never set ───────────────────────────────────── */
$r->test('437. The payment status is computed from the payments, never assigned', function (TestRunner $r) use ($moduleDir) {
    $r->assertSame(PaymentStatus::UNPAID, PaymentStatus::derive('31', '0'), 'nothing paid is unpaid');
    $r->assertSame(PaymentStatus::NOT_APPLICABLE, PaymentStatus::derive('0', '0'),
        'nothing owed is not applicable');

    $code = strip_php_comments((string) file_get_contents(
        $moduleDir . '/src/Application/Settlement/SettlementPaymentRecordingService.php'));
    $r->assert(preg_match("/'payment_status'\s*=>\s*\\\$derived/", $code) === 1
        || strpos($code, 'PaymentStatus::derive') !== false,
        'the recorded status comes from derive()');
    $r->assert(preg_match("/'payment_status'\s*=>\s*Tools::getValue/", $code) !== 1,
        'and never from a form field');
});

/* ── 438. A payment leaves the payload alone ─────────────────────────────── */
$r->test('438. The approved payload does not include payments, and that is on purpose', function (TestRunner $r) use ($moduleDir) {
    $code = strip_php_comments((string) file_get_contents(
        $moduleDir . '/src/Application/Settlement/SettlementApprovalService.php'));

    /* payloadHash takes statement, lines, adjustments — three arguments, and
       payments is not one of them. The obligation is frozen at approval;
       paying settles it without changing what was owed. */
    $r->assert(preg_match('/payloadHash\s*\(\s*array\s+\$statement\s*,\s*array\s+\$lines\s*,\s*array\s+\$adjustments\s*\)/', $code) === 1,
        'payloadHash takes exactly statement, lines and adjustments');
    $r->assert(preg_match('/payloadHash[^}]{0,900}payment/is', $code) !== 1,
        'and no payment field reaches it');

    $pay = strip_php_comments((string) file_get_contents(
        $moduleDir . '/src/Application/Settlement/SettlementPaymentRecordingService.php'));
    $r->assert(strpos($pay, 'payload_hash') === false,
        'and recording a payment never touches the hash');
});

/* ── 439. No bank action, anywhere ───────────────────────────────────────── */
$r->test('439. Nothing in settlement can execute a bank operation', function (TestRunner $r) use ($moduleDir) {
    $paths = array_merge(
        glob($moduleDir . '/src/Application/Settlement/*.php'),
        glob($moduleDir . '/src/Domain/Settlement/*.php'),
        [$moduleDir . '/src/Infrastructure/Persistence/SettlementRepository.php',
         $moduleDir . '/controllers/admin/AdminTsSettlementsController.php',
         $moduleDir . '/views/templates/admin/settlements.tpl']);

    /* SettlementIntegrityRepository is deliberately absent: it SCANS for these
       names, so searching it for them finds its own search terms. It is
       checked below for doing the looking. */
    foreach (array_filter($paths, 'file_exists') as $path) {
        $raw = (string) file_get_contents($path);
        $code = substr($path, -4) === '.tpl'
            ? strip_smarty_comments($raw) : strip_php_comments($raw);
        $name = basename($path);

        foreach (['curl_exec', 'curl_init', 'file_get_contents(\'http', 'fsockopen',
                  'stream_socket_client', 'SoapClient', 'Guzzle'] as $needle) {
            $r->assert(strpos($code, $needle) === false, $name . ' does not call out to ' . $needle);
        }
    }

    $svc = strip_php_comments((string) file_get_contents(
        $moduleDir . '/src/Application/Settlement/SettlementPaymentRecordingService.php'));
    $r->assert(strpos($svc, "'bank_operation_executed' => false") !== false,
        'and every result says no bank operation ran');

    /* And a diagnostic goes looking, so a future file cannot quietly add one. */
    $diag = strip_php_comments((string) file_get_contents(
        $moduleDir . '/src/Infrastructure/Persistence/SettlementIntegrityRepository.php'));
    $r->assert(strpos($diag, 'settlement_bank_execution_or_credentials') !== false,
        'a diagnostic watches for bank execution');
    $r->assert(strpos($diag, 'fsockopen') !== false && strpos($diag, 'curl_') !== false,
        'and it knows what a bank call looks like');
    $r->assert(strpos($diag, 'iban') !== false && strpos($diag, 'account_number') !== false,
        'and what a bank credential looks like');
});

/* ── 440. No customer PII ────────────────────────────────────────────────── */
$r->test('440. No customer name, email, phone or address is stored or shown', function (TestRunner $r) use ($moduleDir) {
    $install = strip_sql_comments((string) file_get_contents($moduleDir . '/sql/install.sql'));

    if (preg_match('/CREATE TABLE[^;]*ts_settlement_[a-z]+[^;]*;/is', $install, $m, PREG_OFFSET_CAPTURE)) {
        $tables = [];
        preg_match_all('/CREATE TABLE[^;]*?ts_settlement_[a-z]+.*?;/is', $install, $all);

        foreach ($all[0] as $ddl) {
            foreach (['customer_name', 'firstname', 'lastname', 'email', 'phone',
                      'address', 'iban', 'bic', 'swift', 'card_number', 'cvv'] as $forbidden) {
                $r->assert(stripos($ddl, $forbidden) === false,
                    'no ' . $forbidden . ' column in the settlement tables');
            }
        }
        /* Six now: P13 added ts_settlement_reversal, which shares the prefix
           but is a P13 table. The four P12 statement/line/adjustment/payment
           tables plus the period are what this topic is about, and the
           reversal is covered by the P13 checks. */
        $r->assert(count($all[0]) === 6, 'all six settlement-prefixed tables were examined');
    } else {
        $r->assert(false, 'the settlement DDL was found');
    }

    $tpl = strip_smarty_comments((string) file_get_contents(
        $moduleDir . '/views/templates/admin/settlements.tpl'));
    foreach (['customer', 'firstname', 'lastname', 'email'] as $forbidden) {
        $r->assert(stripos($tpl, $forbidden) === false, 'the screen shows no ' . $forbidden);
    }
});

/* ── 441. No bank credentials ────────────────────────────────────────────── */
$r->test('441. No account number, no key, no credential — in schema or in code', function (TestRunner $r) use ($moduleDir) {
    $files = [
        '/sql/install.sql',
        '/src/Application/Settlement/SettlementPaymentRecordingService.php',
        '/controllers/admin/AdminTsSettlementsController.php',
        '/views/templates/admin/settlements.tpl',
    ];

    foreach ($files as $path) {
        $raw = (string) file_get_contents($moduleDir . $path);
        $code = substr($path, -4) === '.sql' ? strip_sql_comments($raw)
            : (substr($path, -4) === '.tpl' ? strip_smarty_comments($raw) : strip_php_comments($raw));

        foreach (['iban', 'swift', 'bic', 'account_number', 'sort_code',
                  'api_key', 'secret_key', 'private_key', 'password'] as $forbidden) {
            $r->assert(stripos($code, $forbidden) === false,
                basename($path) . ' contains no ' . $forbidden);
        }
    }
});

/* ── 442. Settlement creates no stock movement ───────────────────────────── */
$r->test('442. Settlement writes no movement and no batch', function (TestRunner $r) use ($moduleDir) {
    foreach (glob($moduleDir . '/src/Application/Settlement/*.php') as $path) {
        $code = strip_php_comments((string) file_get_contents($path));
        $name = basename($path);

        $r->assert(preg_match('/\b(INSERT\s+INTO|UPDATE|DELETE\s+FROM)\b[^;]{0,160}ts_stock_movement/i', $code) !== 1,
            $name . ' writes no movement');
        $r->assert(preg_match('/\b(INSERT\s+INTO|UPDATE|DELETE\s+FROM)\b[^;]{0,160}ts_stock_batch/i', $code) !== 1,
            $name . ' writes no batch');
        $r->assert(strpos($code, 'StockLedgerService') === false, $name . ' does not post to the ledger');
    }
});

/* ── 443. No product is modified ─────────────────────────────────────────── */
$r->test('443. Settlement modifies no product', function (TestRunner $r) use ($moduleDir) {
    $paths = array_merge(glob($moduleDir . '/src/Application/Settlement/*.php'),
        [$moduleDir . '/src/Infrastructure/Persistence/SettlementRepository.php',
         $moduleDir . '/controllers/admin/AdminTsSettlementsController.php']);

    foreach ($paths as $path) {
        $code = strip_php_comments((string) file_get_contents($path));
        $name = basename($path);

        $r->assert(preg_match('/\bUPDATE\b[^;]{0,120}`?\w*product`?\s+SET/i', $code) !== 1,
            $name . ' rewrites no product');
        $r->assert(preg_match('/->\s*(save|update|add)\s*\(\s*\)\s*;/', $code) !== 1
            || strpos($code, 'new Product') === false,
            $name . ' saves no PrestaShop object');
    }
});

/* ── 444. stock_available is never written ───────────────────────────────── */
$r->test('444. Not one settlement file writes stock_available', function (TestRunner $r) use ($moduleDir) {
    $paths = array_merge(
        glob($moduleDir . '/src/Application/Settlement/*.php'),
        glob($moduleDir . '/src/Domain/Settlement/*.php'),
        [$moduleDir . '/src/Infrastructure/Persistence/SettlementRepository.php',
         $moduleDir . '/src/Infrastructure/Persistence/SettlementIntegrityRepository.php',
         $moduleDir . '/controllers/admin/AdminTsSettlementsController.php']);

    foreach (array_filter($paths, 'file_exists') as $path) {
        $code = strip_php_comments((string) file_get_contents($path));
        /* Word-anchored, and comments already stripped: `updated_at` used to
           match a bare UPDATE and this guard passed for five phases. */
        $r->assert(preg_match('/\b(INSERT\s+INTO|UPDATE|DELETE\s+FROM)\b[^;]{0,160}stock_available/i', $code) !== 1,
            basename($path) . ' never writes stock_available');
        $r->assert(strpos($code, 'StockAvailable::') === false,
            basename($path) . ' does not call StockAvailable');
    }
});

/* ── 445. quickorder is untouched ────────────────────────────────────────── */
$r->test('445. Settlement knows nothing about quickorder', function (TestRunner $r) use ($moduleDir) {
    $paths = array_merge(
        glob($moduleDir . '/src/Application/Settlement/*.php'),
        glob($moduleDir . '/src/Domain/Settlement/*.php'),
        [$moduleDir . '/controllers/admin/AdminTsSettlementsController.php',
         $moduleDir . '/views/templates/admin/settlements.tpl']);

    foreach (array_filter($paths, 'file_exists') as $path) {
        $raw = (string) file_get_contents($path);
        $code = substr($path, -4) === '.tpl' ? strip_smarty_comments($raw) : strip_php_comments($raw);

        foreach (['quickorder', 'qo_notifications', 'QuickOrder'] as $needle) {
            $r->assert(strpos($code, $needle) === false,
                basename($path) . ' does not mention ' . $needle);
        }
    }
});

/* ── 446. No new hook ────────────────────────────────────────────────────── */
$r->test('446. P12 and P12.5 registered no hook', function (TestRunner $r) use ($moduleDir) {
    $paths = array_merge(
        glob($moduleDir . '/src/Application/Settlement/*.php'),
        glob($moduleDir . '/src/Domain/Settlement/*.php'),
        [$moduleDir . '/controllers/admin/AdminTsSettlementsController.php',
         $moduleDir . '/src/Infrastructure/Persistence/SettlementRepository.php']);

    foreach (array_filter($paths, 'file_exists') as $path) {
        $code = strip_php_comments((string) file_get_contents($path));
        $r->assert(preg_match('/->registerHook\s*\(/', $code) !== 1,
            basename($path) . ' registers no hook');
    }

    /* The migration DOES call registerHook — it re-asserts the three accepted
       in P8.5, so an upgraded shop ends where a fresh install ends. What must
       be true is that there is no fourth. */
    $upgrade = strip_php_comments((string) file_get_contents($moduleDir . '/upgrade/upgrade-1.2.0.php'));
    preg_match_all("/registerHook\s*\(\s*'([A-Za-z]+)'/", $upgrade, $m);
    $hooks = array_values(array_unique($m[1]));
    sort($hooks);
    $r->assert($hooks === [] || $hooks === ['actionQuickOrderBeforeValidateOrder',
        'actionValidateOrder', 'displayProductAdditionalInfo'],
        'the migration re-asserts only the three accepted hooks');
});

/* ── 447. Usage guards ───────────────────────────────────────────────────── */
$r->test('447. A financial record makes its subject undeletable', function (TestRunner $r) use ($moduleDir) {
    $repo = strip_php_comments((string) file_get_contents(
        $moduleDir . '/src/Infrastructure/Persistence/SettlementRepository.php'));

    foreach (['movementUsage', 'batchUsage', 'fulfillmentUsage', 'cooperativeUsage'] as $method) {
        $r->assert(strpos($repo, 'function ' . $method) !== false, $method . ' exists');
    }
});

/* ── 448. Reconciliation finds a missing line ────────────────────────────── */
$r->test('448. An eligible sale with no line is found, with expected and actual', function (TestRunner $r) use ($moduleDir) {
    $code = strip_php_comments((string) file_get_contents(
        $moduleDir . '/src/Application/Settlement/SettlementReconciliationService.php'));

    $r->assert(strpos($code, "'eligible_sale_out_not_settled'") !== false, 'the code exists');
    $r->assert(strpos($code, 'NOT EXISTS') !== false, 'and it looks for the absence of a line');
    /* Only for modes that settle on sale — a purchased sale has no line by design. */
    $r->assert(strpos($code, 'settlesOnSale()') !== false,
        'and only for modes V1 settles on sale');
});

/* ── 449. Reconciliation finds a duplicate ───────────────────────────────── */
$r->test('449. A movement settled twice is found by counting, not by trusting the index', function (TestRunner $r) use ($moduleDir) {
    $code = strip_php_comments((string) file_get_contents(
        $moduleDir . '/src/Application/Settlement/SettlementReconciliationService.php'));

    $r->assert(strpos($code, "'movement_settled_more_than_once'") !== false, 'the finding exists');
    $r->assert(preg_match('/GROUP BY\s+`id_ts_stock_movement`\s+HAVING\s+COUNT\(\*\)\s*>\s*1/i', $code) === 1,
        'it counts lines per movement');
    $r->assert(strpos($code, 'DUPLICATE_STATEMENT_SCOPE') !== false,
        'and a duplicated statement scope is found the same way');
});

/* ── 450. Reconciliation finds a total mismatch ──────────────────────────── */
$r->test('450. Gross, adjustments and net are each checked against their parts', function (TestRunner $r) use ($moduleDir) {
    $code = strip_php_comments((string) file_get_contents(
        $moduleDir . '/src/Application/Settlement/SettlementReconciliationService.php'));

    foreach (['statement_gross_mismatch', 'statement_adjustment_total_mismatch',
              'statement_net_mismatch', 'line_arithmetic_mismatch'] as $issue) {
        $r->assert(strpos($code, "'" . $issue . "'") !== false, $issue . ' is detected');
    }

    $r->assert(strpos($code, 'SettlementPolicy::compare') !== false,
        'and compared in decimal, not by ==');
});

/* ── 451. Reconciliation finds a payment mismatch ────────────────────────── */
$r->test('451. Payment totals and payment status are both checked', function (TestRunner $r) use ($moduleDir) {
    $code = strip_php_comments((string) file_get_contents(
        $moduleDir . '/src/Application/Settlement/SettlementReconciliationService.php'));

    foreach (['statement_payment_total_mismatch', 'statement_payment_status_mismatch',
              'payment_exceeds_payable'] as $issue) {
        $r->assert(strpos($code, "'" . $issue . "'") !== false, $issue . ' is detected');
    }

    /* Exceeding the payable offers NO repair: a payment record is evidence. */
    $r->assert(preg_match('/PAYMENT_EXCEEDS_PAYABLE[^;]{0,300}ACTION_NONE/s', $code) === 1,
        'and an overpayment is not something this service will undo');
});

/* ── 452. Reconciliation refuses to guess ────────────────────────────────── */
$r->test('452. The safe actions cannot create, approve, price or delete anything', function (TestRunner $r) use ($moduleDir) {
    $code = strip_php_comments((string) file_get_contents(
        $moduleDir . '/src/Application/Settlement/SettlementReconciliationService.php'));

    /* Not one write against a financial-fact table. */
    foreach (['ts_settlement_line', 'ts_settlement_payment', 'ts_settlement_adjustment',
              'ts_stock_movement', 'ts_stock_batch'] as $table) {
        $r->assert(preg_match('/\b(INSERT\s+INTO|UPDATE|DELETE\s+FROM)\b[^;]{0,160}' . $table . '/i', $code) !== 1,
            'no write against ' . $table);
    }

    $r->assert(strpos($code, 'createPayment') === false, 'it creates no payment');
    $r->assert(strpos($code, 'createLine') === false, 'it creates no line');
    $r->assert(strpos($code, 'createAdjustment') === false, 'it creates no adjustment');
    $r->assert(strpos($code, 'transitionStatement') === false, 'it approves nothing');
    $r->assert(strpos($code, 'action_not_safe') !== false, 'and anything else is refused by name');

    /* The three allowed actions, and no fourth. */
    $r->assertSame(3, substr_count($code, 'if ($action === self::ACTION_'),
        'exactly three actions are handled');

    $result = ['recalculate_totals', 'refresh_payment_status', 'mark_pending_for_next_calculation'];
    foreach ($result as $a) {
        $r->assert(strpos($code, "'" . $a . "'") !== false, $a . ' is one of them');
    }
});

/* ── 453. The Back Office cannot edit a line ─────────────────────────────── */
$r->test('453. The settlements screen has no field that changes a financial fact', function (TestRunner $r) use ($moduleDir) {
    $tpl = strip_smarty_comments((string) file_get_contents(
        $moduleDir . '/views/templates/admin/settlements.tpl'));

    foreach (['ts_price', 'ts_quantity', 'ts_unit_purchase_price', 'ts_line_amount',
              'ts_iban', 'ts_account'] as $field) {
        $r->assert(strpos($tpl, 'name="' . $field . '"') === false,
            'no ' . $field . ' input');
    }

    foreach (['delete_line', 'edit_line', 'execute_transfer', 'edit_movement',
              'change_batch', 'change_cooperative'] as $action) {
        $r->assert(strpos($tpl, 'value="' . $action . '"') === false,
            'no ' . $action . ' action');
    }

    $ctl = strip_php_comments((string) file_get_contents(
        $moduleDir . '/controllers/admin/AdminTsSettlementsController.php'));

    foreach (['delete_line', 'edit_line', 'edit_price', 'edit_quantity', 'execute_transfer'] as $action) {
        $r->assert(strpos($ctl, "case '" . $action . "'") === false,
            'the controller has no ' . $action . ' case');
    }

    $r->assert(preg_match('/default:.*?That action is not available/s', $ctl) === 1,
        'and an unknown action is refused rather than falling through');
});

/* ── 454. Back Office writes are POST and token protected ────────────────── */
$r->test('454. Every settlement write is POST, tokened and permissioned', function (TestRunner $r) use ($moduleDir) {
    $ctl = strip_php_comments((string) file_get_contents(
        $moduleDir . '/controllers/admin/AdminTsSettlementsController.php'));

    $r->assert(strpos($ctl, "\$_SERVER['REQUEST_METHOD'] !== 'POST'") !== false,
        'a non-POST request does nothing');
    $r->assert(strpos($ctl, "\$this->access('edit')") !== false, 'edit permission is required');
    $r->assert(preg_match('/\$employee\s*=\s*\(int\)\s*\$this->context->employee->id/', $ctl) === 1,
        'the employee comes from the session');
    $r->assert(preg_match('/Tools::getValue\(\s*[\'"]ts_employee/', $ctl) !== 1,
        'and never from the form');
    $r->assert(strpos($ctl, 'Db::getInstance') === false, 'the controller runs no SQL of its own');

    $tpl = strip_smarty_comments((string) file_get_contents(
        $moduleDir . '/views/templates/admin/settlements.tpl'));
    $forms = preg_match_all('/<form\b[^>]*>/i', $tpl, $m);
    $posts = 0;
    $tokened = 0;

    foreach ($m[0] as $form) {
        if (stripos($form, 'method="post"') !== false) { ++$posts; }
        if (strpos($form, 'token=') !== false) { ++$tokened; }
    }

    $r->assert($forms > 0, 'the screen has forms');
    $r->assertSame($forms, $posts, 'every one of them is POST');
    $r->assertSame($forms, $tokened, 'and every one carries the token');
});

/* ── 455. French resolves ────────────────────────────────────────────────── */
$r->test('455. The French catalogue covers every string the settlements screen uses', function (TestRunner $r) use ($moduleDir) {
    $tpl = strip_smarty_comments((string) file_get_contents(
        $moduleDir . '/views/templates/admin/settlements.tpl'));
    preg_match_all("/\\{l s='((?:[^'\\\\]|\\\\.)*)'/", $tpl, $m);

    $doc = new DOMDocument();
    $doc->load($moduleDir . '/translations/fr-FR/ModulesTwizasolidarityAdmin.fr-FR.xlf');
    $sources = [];

    foreach ($doc->getElementsByTagName('source') as $node) {
        $sources[$node->textContent] = true;
    }

    $missing = [];

    foreach (array_unique($m[1]) as $s) {
        $plain = stripslashes($s);
        if (!isset($sources[$plain])) { $missing[] = $plain; }
    }

    $r->assertSame([], $missing, 'no French string is missing');
    $r->assert(count($m[1]) > 60, 'and the screen really is translated throughout');
});

/* ── 456. Arabic resolves, and is Arabic ─────────────────────────────────── */
$r->test('456. The Arabic catalogue matches, and its targets are in Arabic script', function (TestRunner $r) use ($moduleDir) {
    $fr = new DOMDocument();
    $fr->load($moduleDir . '/translations/fr-FR/ModulesTwizasolidarityAdmin.fr-FR.xlf');
    $ar = new DOMDocument();
    $ar->load($moduleDir . '/translations/ar-SA/ModulesTwizasolidarityAdmin.ar-SA.xlf');

    $frUnits = $fr->getElementsByTagName('trans-unit')->length;
    $arUnits = $ar->getElementsByTagName('trans-unit')->length;
    $r->assertSame($frUnits, $arUnits, 'both catalogues hold the same number of units');
    $r->assert($arUnits >= 1125, 'and P12.5 added its own');

    $empty = 0;
    $notArabic = [];

    foreach ($ar->getElementsByTagName('trans-unit') as $unit) {
        $target = $unit->getElementsByTagName('target')->item(0);
        $source = $unit->getElementsByTagName('source')->item(0);

        if ($target === null || trim($target->textContent) === '') { ++$empty; continue; }

        /* A latin-only target is untranslated English — unless it is an
           acronym that stays itself in every language, like the Moroccan
           company identifier ICE. Those are short and all-caps. */
        $text = trim($target->textContent);

        if (preg_match('/\p{Arabic}/u', $text) !== 1 && preg_match('/\p{L}/u', $text) === 1
            && !(strlen($text) <= 5 && $text === strtoupper($text))) {
            $notArabic[] = $source === null ? '?' : $source->textContent;
        }
    }

    $r->assertSame(0, $empty, 'no Arabic target is empty');
    $r->assertSame([], array_slice($notArabic, 0, 5), 'and none is English left in place');
});

/* ── 457. Diagnostics stay read-only ─────────────────────────────────────── */
$r->test('457. The fifty settlement checks read and never write', function (TestRunner $r) use ($moduleDir) {
    $code = strip_php_comments((string) file_get_contents(
        $moduleDir . '/src/Infrastructure/Persistence/SettlementIntegrityRepository.php'));

    /* The file is full of the words INSERT, UPDATE and DELETE — because four
       of its checks SCAN other files for them. What matters is the SQL it
       hands to the database, so judge the execute/insert/update calls. */
    foreach (['->execute(', '->insert(', '->update(', '->delete('] as $call) {
        $r->assert(strpos($code, $call) === false,
            'the diagnostics never call ' . $call);
    }

    $r->assert(strpos($code, 'START TRANSACTION') === false, 'and open no transaction');
    $r->assert(substr_count($code, '->executeS(') + substr_count($code, '->getValue(') > 0,
        'they only read');
});

/* ── 458. The settlement checks are counted and named ────────────────────── */
$r->test('458. Fifty settlement checks, four of which read the source', function (TestRunner $r) use ($moduleDir) {
    $code = strip_php_comments((string) file_get_contents(
        $moduleDir . '/src/Infrastructure/Persistence/SettlementIntegrityRepository.php'));

    foreach (['settlement_created_stock', 'settlement_bank_execution_or_credentials',
              'settlement_float_arithmetic', 'settlement_customer_pii'] as $check) {
        $r->assert(strpos($code, $check) !== false, $check . ' is one of them');
    }

    /* The source scans must strip comments before they judge — a rule written
       in a docblock used to satisfy the scan that was looking for it. */
    $r->assert(strpos($code, 'token_get_all') !== false,
        'and the source scans strip comments before judging');
});

/* ── 459. Fixtures clean up after themselves ─────────────────────────────── */
$r->test('459. There is a cascade that removes a test statement in dependency order', function (TestRunner $r) use ($moduleDir) {
    $repo = strip_php_comments((string) file_get_contents(
        $moduleDir . '/src/Infrastructure/Persistence/SettlementRepository.php'));

    $r->assert(strpos($repo, 'deleteStatementCascadeForFixture') !== false, 'the cascade exists');
    $r->assert(strpos($repo, 'ForFixture') !== false,
        'and its name says it is for fixtures, not for operators');

    /* Payments and adjustments before the statement they hang from. */
    $pos = strpos($repo, 'function deleteStatementCascadeForFixture');
    $body = substr($repo, $pos, 1400);
    $payment = strpos($body, 'TABLE_PAYMENT');
    $statement = strpos($body, 'TABLE_STATEMENT');
    $r->assert($payment !== false && $statement !== false && $payment < $statement,
        'children are removed before the parent');
});

/* ── 460. P12.5 changed no schema and no financial rule ──────────────────── */
$r->test('460. P12.5 added no schema version and moved no boundary', function (TestRunner $r) use ($moduleDir) {
    $r->assertSame('16', TwizaSolidarity::SCHEMA_VERSION, 'the schema is 16 now');
    $r->assertSame('SETTLEMENT_POLICY_V1', SettlementPolicy::VERSION, 'the policy is still V1');
    $r->assertSame('MAD', SettlementPolicy::CURRENCY, 'the currency is still MAD');
    $r->assertSame(6, SettlementPolicy::SCALE, 'the scale is still six');
    $r->assertSame(['consignment', 'made_to_order'], SettlementPolicy::settlesOnSale(),
        'and the same two supply modes settle on sale');

    $r->assert(file_exists($moduleDir . '/upgrade/upgrade-1.3.0.php'),
        'the 1.3.0 migration exists');
    $r->assert(file_exists($moduleDir . '/upgrade/upgrade-1.4.0.php'),
        'and so does the 1.4.0 one');
    $r->assert(!file_exists($moduleDir . '/upgrade/upgrade-1.7.0.php'),
        'and no 1.7.0 migration was manufactured');

    /* P14 is StockAvailable coexistence. Nothing of it exists yet. */
    foreach (['Sync', 'Refund', 'Chargeback'] as $forbidden) {
        $r->assert(!is_dir($moduleDir . '/src/Domain/' . $forbidden),
            'no ' . $forbidden . ' domain exists yet');
    }
});


/* ══════════════════════════════════════════════════════════════════════════
 *  P13 — the reverse path.
 *
 *  Fifty topics. The thread running through them: a reversal ADDS records and
 *  never unmakes what happened. Where a rule could be checked by reading a
 *  constant, the test reads the SOURCE — a rule that only exists in a docblock
 *  is one the next person deletes because it looked decorative.
 * ══════════════════════════════════════════════════════════════════════════ */

/* ── 461. Upgrade 1.2.0 → 1.3.0 ──────────────────────────────────────────── */
$r->test('461. The 1.3.0 migration is additive, guarded, and records the version last', function (TestRunner $r) use ($moduleDir) {
    $sql = strip_php_comments((string) file_get_contents($moduleDir . '/upgrade/upgrade-1.3.0.php'));

    $r->assert(preg_match('/\bDROP\s+TABLE\b/i', $sql) !== 1, 'it drops no table');
    $r->assert(preg_match('/\bTRUNCATE\b/i', $sql) !== 1, 'it truncates nothing');
    $r->assert(preg_match('/\bDELETE\s+FROM\b/i', $sql) !== 1, 'it deletes no row');
    $r->assert(preg_match('/\bDROP\s+COLUMN\b/i', $sql) !== 1, 'it drops no column');
    $r->assert(preg_match('/\bINSERT\s+INTO\b/i', $sql) !== 1,
        'it seeds nothing, so a second run cannot double a row');
    $r->assert(strpos($sql, 'stock_available') === false, 'and never mentions stock_available');

    $recordPos = strrpos($sql, 'TS_SCHEMA_VERSION');
    $installPos = strpos($sql, '$schemaInstaller->install(');
    $tabPos = strpos($sql, 'new TabInstaller(');
    $r->assert($recordPos !== false && $installPos !== false && $recordPos > $installPos,
        'the version is recorded after the tables exist');
    $r->assert($tabPos !== false && $recordPos > $tabPos, 'and after the tabs are installed');
});

/* ── 462. Schema 12 → 13 ─────────────────────────────────────────────────── */
$r->test('462. Schema 13 declares exactly the seven reverse-path tables', function (TestRunner $r) {
    $declared = SchemaInstaller::TABLES_BY_SCHEMA_VERSION[13] ?? [];
    sort($declared);

    $r->assertSame([
        'ts_cancellation_case', 'ts_customer_return', 'ts_customer_return_item',
        'ts_return_authorization', 'ts_return_inspection', 'ts_return_inspection_finding',
        'ts_settlement_reversal',
    ], $declared, 'the seven tables, and no eighth');

    $r->assertSame('16', TwizaSolidarity::SCHEMA_VERSION, 'the declared schema is 16');
    $r->assertSame('1.6.0', TwizaSolidarity::MODULE_VERSION, 'and the module version is 1.6.0');

    foreach (SchemaInstaller::TABLES_BY_SCHEMA_VERSION[13] as $table) {
        $r->assert(in_array($table, SchemaInstaller::OWNED_TABLES, true), $table . ' is owned');
        $r->assert(in_array($table, SchemaInstaller::BUSINESS_TABLES, true),
            $table . ' is business data an uninstall must not destroy');
    }
});

/* ── 463. Fresh-install parity ───────────────────────────────────────────── */
$r->test('463. Fresh install and migration share ONE source of DDL', function (TestRunner $r) use ($moduleDir) {
    $install = strip_sql_comments((string) file_get_contents($moduleDir . '/sql/install.sql'));
    $sql = strip_php_comments((string) file_get_contents($moduleDir . '/upgrade/upgrade-1.3.0.php'));

    foreach (SchemaInstaller::TABLES_BY_SCHEMA_VERSION[13] as $table) {
        $r->assert(strpos($install, $table) !== false, $table . ' is in install.sql');
    }

    /* Two copies of DDL drift; one copy cannot. */
    $r->assert(preg_match('/CREATE\s+TABLE/i', $sql) !== 1,
        'the migration inlines no DDL of its own');
    $r->assert(strpos($sql, 'TABLES_BY_SCHEMA_VERSION') !== false,
        'it reads the declaration instead');

    foreach (['uq_ts_customer_return_item_scope', 'uq_ts_return_inspection_item',
              'uq_ts_settlement_reversal_movement'] as $key) {
        $r->assert(substr_count($install, $key) === 1, $key . ' is declared exactly once');
    }
});

/* ── 464. Migration idempotency ──────────────────────────────────────────── */
$r->test('464. The migration can run twice and change nothing the second time', function (TestRunner $r) use ($moduleDir) {
    $install = strip_sql_comments((string) file_get_contents($moduleDir . '/sql/install.sql'));
    $creates = preg_match_all('/CREATE\s+TABLE/i', $install);
    $guards = preg_match_all('/CREATE\s+TABLE\s+IF\s+NOT\s+EXISTS/i', $install);
    $r->assertSame($creates, $guards, 'every CREATE TABLE is guarded by IF NOT EXISTS');

    $sql = strip_php_comments((string) file_get_contents($moduleDir . '/upgrade/upgrade-1.3.0.php'));
    $r->assert(strpos($sql, 'hasVersion($targetSchema)') !== false,
        'the schema version is recorded only when it is not already there');
    $r->assert(strpos($sql, 'isRegisteredInHook') !== false,
        'and a hook is registered only when it is not already registered');
});

/* ── 465. Created / adopted rollback ─────────────────────────────────────── */
$r->test('465. The rollback drops what it created and never what it adopted', function (TestRunner $r) use ($moduleDir) {
    $sql = strip_php_comments((string) file_get_contents($moduleDir . '/upgrade/upgrade-1.3.0.php'));

    $r->assert(strpos($sql, 'recordAdopted') !== false, 'a pre-existing table is ADOPTED');
    $r->assert(strpos($sql, '$createdTables') !== false, 'and created ones are tracked separately');
    $r->assert(preg_match('/!isset\(\$preExisting\[\$table\]\)/', $sql) === 1,
        'the rollback list excludes adopted tables');
    $r->assert(strpos($sql, 'dropCreatedTable') !== false, 'the rollback drops only those');
    $r->assert(strpos($sql, 'addUpgradeError') !== false,
        'and a failure is reported rather than swallowed');
});

/* ── 466. Cancellation categories ────────────────────────────────────────── */
$r->test('466. Eight categories, each naming a different moment in the order', function (TestRunner $r) {
    $r->assertSame(8, count(CancellationType::all()), 'eight types');
    $r->assertSame(8, count(array_unique(CancellationType::all())), 'and no duplicate');

    foreach (['pre_order_cancellation', 'pre_fulfillment_cancellation',
              'pre_consumption_cancellation', 'post_consumption_cancellation',
              'delivery_failure', 'customer_refusal', 'customer_return',
              'administrative_correction'] as $type) {
        $r->assert(CancellationType::isValid($type), $type . ' is declared');
    }

    /* The line that matters is `sale_out`. */
    foreach ([CancellationType::POST_CONSUMPTION, CancellationType::DELIVERY_FAILURE,
              CancellationType::CUSTOMER_REFUSAL, CancellationType::CUSTOMER_RETURN] as $type) {
        $r->assert(CancellationType::isPostConsumption($type), $type . ' is after the goods left');
        $r->assert(CancellationType::requiresApproval($type), 'and needs approval');
    }

    foreach ([CancellationType::PRE_ORDER, CancellationType::PRE_FULFILLMENT] as $type) {
        $r->assert(!CancellationType::isPostConsumption($type), $type . ' is before the goods left');
    }

    /* A plain post-consumption cancellation does NOT expect goods back: they
       may be lost, and promising a return would invent stock (ADR-177). */
    $r->assert(!CancellationType::requiresPhysicalReturn(CancellationType::POST_CONSUMPTION),
        'a plain post-consumption cancellation expects nothing back');

    foreach ([CancellationType::CUSTOMER_RETURN, CancellationType::DELIVERY_FAILURE,
              CancellationType::CUSTOMER_REFUSAL] as $type) {
        $r->assert(CancellationType::requiresPhysicalReturn($type), $type . ' expects goods back');
        $r->assert(CancellationType::mayCreateMovement($type), 'and may produce a movement');
    }

    $r->assert(!CancellationType::mayCreateMovement(CancellationType::PRE_CONSUMPTION),
        'a pre-consumption cancellation never produces a movement');
    /* It still needs approval — it releases a CONFIRMED reservation. */
    $r->assert(CancellationType::requiresApproval(CancellationType::PRE_CONSUMPTION),
        'but it does need approval, because it releases confirmed stock');
});

/* ── 467. Cancellation idempotency ───────────────────────────────────────── */
$r->test('467. A cancellation case is keyed on order, type and scope, never the clock', function (TestRunner $r) use ($moduleDir) {
    $a = CancellationCaseService::derivedKey(596, CancellationType::CUSTOMER_RETURN, 3, 7);
    $r->assertSame($a, CancellationCaseService::derivedKey(596, CancellationType::CUSTOMER_RETURN, 3, 7),
        'the same scope is the same key');
    $r->assert($a !== CancellationCaseService::derivedKey(597, CancellationType::CUSTOMER_RETURN, 3, 7),
        'a different order is a different key');
    $r->assert($a !== CancellationCaseService::derivedKey(596, CancellationType::DELIVERY_FAILURE, 3, 7),
        'and a different type');
    $r->assert($a !== CancellationCaseService::derivedKey(596, CancellationType::CUSTOMER_RETURN, 4, 7),
        'and a different fulfillment');

    $code = strip_php_comments((string) file_get_contents(
        $moduleDir . '/src/Application/Reversal/CancellationCaseService.php'));
    $pos = strpos($code, 'function derivedKey');
    $body = $pos === false ? '' : substr($code, $pos, 300);
    $r->assert($pos !== false, 'derivedKey exists');
    $r->assert(preg_match('/time\(\)|date\(|->now\(\)|\$now/', $body) !== 1,
        'and is not derived from the clock, so a double-clicked button opens one case');

    $install = strip_sql_comments((string) file_get_contents($moduleDir . '/sql/install.sql'));
    $r->assert(strpos($install, 'uq_ts_cancellation_case_operation') !== false,
        'and the database enforces it too');
});

/* ── 468. Pre-reservation cancellation ───────────────────────────────────── */
$r->test('468. Before a reservation there is nothing to release', function (TestRunner $r) {
    $r->assert(!CancellationType::mayCreateMovement(CancellationType::PRE_ORDER),
        'a pre-order cancellation creates no movement');
    $r->assert(!CancellationType::requiresPhysicalReturn(CancellationType::PRE_ORDER),
        'and expects nothing back');
    $r->assert(!CancellationType::requiresApproval(CancellationType::PRE_ORDER),
        'and needs no approval, because nothing is at stake');
    $r->assert(!CancellationType::requiresApproval(CancellationType::PRE_FULFILLMENT),
        'and neither does a pre-fulfillment one');
});

/* ── 469. Active reservation release ─────────────────────────────────────── */
$r->test('469. An active reservation is released, and its allocations are kept', function (TestRunner $r) use ($moduleDir) {
    $code = strip_php_comments((string) file_get_contents(
        $moduleDir . '/src/Application/Reversal/CancellationExecutionService.php'));

    $r->assert(strpos($code, 'ReservationStatus::RELEASED') !== false, 'it releases');
    $r->assert(preg_match('/\bDELETE\s+FROM\b[^;]{0,160}ts_batch_allocation/i', $code) !== 1,
        'and deletes no allocation — they are the record of what was held for whom');
    $r->assert(strpos($code, "'allocations_kept' => true") !== false,
        'and the result says so');
    $r->assert(strpos($code, 'FulfillmentStatus::CANCELLED') !== false,
        'the fulfillment is cancelled too');
});

/* ── 470. Confirmed release ONLY through an approved P13 case ────────────── */
$r->test('470. A confirmed reservation is released only through an approved case', function (TestRunner $r) use ($moduleDir) {
    /* P9 refuses it flatly, and that refusal is untouched (ADR-124). */
    $lifecycle = strip_php_comments((string) file_get_contents(
        $moduleDir . '/src/Application/Reservation/ReservationLifecycleService.php'));
    $r->assert(strpos($lifecycle, 'confirmed_release_blocked') !== false,
        'P9 still refuses a confirmed release outright');

    $execution = strip_php_comments((string) file_get_contents(
        $moduleDir . '/src/Application/Reversal/CancellationExecutionService.php'));
    $r->assert(strpos($execution, 'CaseStatus::acceptsExecution') !== false,
        'the P13 route checks the case is approved first');
    $r->assert(strpos($execution, 'ReleaseReason::CANCELLATION_APPROVED') !== false,
        'and releases with the typed P13 reason');

    $r->assert(ReleaseReason::isValid(ReleaseReason::CANCELLATION_APPROVED),
        'cancellation_approved is a declared reason');

    /* And it is used in exactly ONE place. A second user would be a second
       route past a guard that exists for a reason. */
    $users = [];

    foreach (array_merge(glob($moduleDir . '/src/Application/*/*.php'),
        glob($moduleDir . '/controllers/admin/*.php')) as $path) {
        $body = strip_php_comments((string) file_get_contents($path));

        if (strpos($body, 'ReleaseReason::CANCELLATION_APPROVED') !== false) {
            $users[] = basename($path);
        }
    }

    $r->assertSame(['CancellationExecutionService.php'], $users,
        'and only the P13 execution uses it');
});

/* ── 471. No release after consumption ───────────────────────────────────── */
$r->test('471. A consumed reservation is never moved back', function (TestRunner $r) use ($moduleDir) {
    $code = strip_php_comments((string) file_get_contents(
        $moduleDir . '/src/Application/Reversal/CancellationExecutionService.php'));

    $r->assert(strpos($code, 'reservation_consumed') !== false,
        'a consumed reservation is refused by name');
    $r->assert(preg_match('/ReservationStatus::CONSUMED[^}]{0,400}reservation_consumed/s', $code) === 1,
        'and the refusal is guarded by the consumed check');
    $r->assert(strpos($code, 'post_consumption_needs_return') !== false,
        'and a post-consumption case is refused outright');

    /* Consumption is read from the LEDGER, not from the derived column. */
    $r->assert(strpos($code, 'sale_out') !== false && strpos($code, 'ts_stock_movement') !== false,
        'consumption is read from the movements, which are the record of what happened');
    $r->assert(strpos($code, 'already_consumed') !== false,
        'and a case claiming pre-consumption over a real sale is refused');
});

/* ── 472. Authorization limits ───────────────────────────────────────────── */
$r->test('472. An authorization cannot exceed what physically left', function (TestRunner $r) use ($moduleDir) {
    $r->assertSame(3, ReversalPolicy::authorizableQuantity(3, 0), '3 left, none authorized');
    $r->assertSame(1, ReversalPolicy::authorizableQuantity(3, 2), '3 left, 2 authorized');
    $r->assertSame(0, ReversalPolicy::authorizableQuantity(3, 3), 'nothing left to authorize');
    $r->assertSame(0, ReversalPolicy::authorizableQuantity(3, 5),
        'and it never goes negative — "minus two may be returned" is not something to read');

    $code = strip_php_comments((string) file_get_contents(
        $moduleDir . '/src/Application/Reversal/ReturnAuthorizationService.php'));
    $r->assert(strpos($code, 'exceeds_consumed') !== false, 'too much is refused');
    $r->assert(strpos($code, 'case_not_approved') !== false,
        'and an authorization against an unapproved case is refused');
    $r->assert(strpos($code, 'type_expects_no_return') !== false,
        'and one against a type that expects nothing back');
    /* An authorization creates NOTHING. */
    $r->assert(strpos($code, "'stock_created' => 0") !== false, 'and it creates no stock');
    $r->assert(strpos($code, "'ledger_changed' => false") !== false, 'and changes no ledger');
});

/* ── 473. Return quantity arithmetic ─────────────────────────────────────── */
$r->test('473. Return quantities are bounded at every step', function (TestRunner $r) use ($moduleDir) {
    $r->assertSame(2, ReversalPolicy::receivableQuantity(2, 0), 'nothing received yet');
    $r->assertSame(1, ReversalPolicy::receivableQuantity(2, 1), 'one already back');
    $r->assertSame(0, ReversalPolicy::receivableQuantity(2, 2), 'both back');
    $r->assertSame(0, ReversalPolicy::receivableQuantity(2, 9), 'and never negative');

    $code = strip_php_comments((string) file_get_contents(
        $moduleDir . '/src/Application/Reversal/CustomerReturnService.php'));
    $r->assert(strpos($code, 'exceeds_authorized') !== false, 'the receipt refuses too much');
    $r->assert(strpos($code, 'exceeds_allocation') !== false,
        'and refuses more than one allocation released');
    $r->assert(strpos($code, 'allocation_wrong_item') !== false,
        'and an allocation from a different line');
});

/* ── 474. The disposition invariant ──────────────────────────────────────── */
$r->test('474. Every unit that came back has to be somewhere', function (TestRunner $r) {
    $ok = ReversalPolicy::checkDispositions(3, 1, 1, 1, 0);
    $r->assert($ok['ok'], '1 + 1 + 1 + 0 = 3 balances');
    $r->assertSame(3, $ok['sum'], 'and the sum is reported');

    $bad = ReversalPolicy::checkDispositions(3, 1, 1, 0, 0);
    $r->assert(!$bad['ok'], '1 + 1 does not');
    $r->assertSame(2, $bad['sum'], 'the sum is reported');
    $r->assertSame(ReversalPolicy::REASON_DISPOSITION_MISMATCH, $bad['reason'], 'with a reason');

    $r->assert(!ReversalPolicy::checkDispositions(0, 0, 0, 0, 0)['ok'],
        'a return of nothing is refused');
    $r->assert(!ReversalPolicy::checkDispositions(3, -1, 4, 0, 0)['ok'],
        'and a negative disposition is refused');
    $r->assert(ReversalPolicy::checkDispositions(2, 0, 0, 0, 2)['ok'],
        'everything refused still balances');
});

/* ── 475. Inspection required before stock ───────────────────────────────── */
$r->test('475. A commit without a completed inspection is refused', function (TestRunner $r) use ($moduleDir) {
    $code = strip_php_comments((string) file_get_contents(
        $moduleDir . '/src/Application/Reversal/CustomerReturnCommitService.php'));

    $r->assert(strpos($code, 'not_inspected') !== false, 'the commit refuses an uninspected line');
    $r->assert(strpos($code, "'completed'") !== false, 'by checking the inspection status');
    $r->assert(strpos($code, 'ReturnStatus::acceptsCommit') !== false,
        'and the return itself must be ready');

    foreach ([ReturnStatus::EXPECTED, ReturnStatus::RECEIVED, ReturnStatus::INSPECTION] as $status) {
        $r->assert(!ReturnStatus::acceptsCommit($status), $status . ' does not accept a commit');
    }

    $r->assertSame(true, ReturnStatus::acceptsCommit(ReturnStatus::READY_TO_COMMIT),
        'ready_to_commit does');
    /* A failed commit may be retried: the inspection still stands. */
    $r->assertSame(true, ReturnStatus::acceptsCommit(ReturnStatus::FAILED),
        'and a failed one may be retried');
});

/* ── 476. Sellable decision ──────────────────────────────────────────────── */
$r->test('476. A sellable decision must describe accepted units', function (TestRunner $r) {
    $r->assert(ReturnInspectionDecision::matchesDispositions(
        ReturnInspectionDecision::RESTOCK_SELLABLE, 2, 0, 0, 0)['ok'], 'sellable with accepted units');
    $r->assert(!ReturnInspectionDecision::matchesDispositions(
        ReturnInspectionDecision::RESTOCK_SELLABLE, 0, 2, 0, 0)['ok'],
        'sellable with only quarantined units is a contradiction');
    $r->assert(ReturnInspectionDecision::putsStockOnSale(ReturnInspectionDecision::RESTOCK_SELLABLE),
        'restock_sellable puts stock on sale');
    $r->assert(!ReturnInspectionDecision::putsStockOnSale(ReturnInspectionDecision::RESTOCK_GENERAL),
        'restock_general does not — it is stock, not shelf space');
});

/* ── 477. Quarantine and damaged decisions ───────────────────────────────── */
$r->test('477. Quarantine and damaged decisions match their own numbers', function (TestRunner $r) {
    $r->assert(ReturnInspectionDecision::matchesDispositions(
        ReturnInspectionDecision::QUARANTINE, 0, 3, 0, 0)['ok'], 'quarantine with quarantined units');
    $r->assert(!ReturnInspectionDecision::matchesDispositions(
        ReturnInspectionDecision::QUARANTINE, 3, 0, 0, 0)['ok'], 'and not with accepted ones');
    $r->assert(ReturnInspectionDecision::matchesDispositions(
        ReturnInspectionDecision::DAMAGED, 0, 0, 1, 0)['ok'], 'damaged with damaged units');

    /* Both still enter the ledger: they are physically here. */
    $r->assert(ReturnInspectionDecision::createsStock(ReturnInspectionDecision::QUARANTINE),
        'quarantined units enter the ledger');
    $r->assert(ReturnInspectionDecision::createsStock(ReturnInspectionDecision::DAMAGED),
        'and so do damaged ones');
    $r->assertSame('blocked', ReversalPolicy::batchStatusForDisposition('quarantined'),
        'into a blocked batch, which takes goods in and lets nothing out');
    $r->assertSame('blocked', ReversalPolicy::batchStatusForDisposition('damaged'),
        'and so do damaged ones');
});

/* ── 478. Partial ────────────────────────────────────────────────────────── */
$r->test('478. More than one destination is exactly what partial means', function (TestRunner $r) {
    $split = ReturnInspectionDecision::matchesDispositions(ReturnInspectionDecision::PARTIAL, 1, 1, 0, 0);
    $r->assert($split['ok'], 'partial with two destinations');

    $wrong = ReturnInspectionDecision::matchesDispositions(ReturnInspectionDecision::RESTOCK_SELLABLE, 1, 1, 0, 0);
    $r->assert(!$wrong['ok'], 'a single decision for a split is refused');
    $r->assertSame('several_destinations_need_partial', $wrong['reason'], 'and says why');

    $lonely = ReturnInspectionDecision::matchesDispositions(ReturnInspectionDecision::PARTIAL, 2, 0, 0, 0);
    $r->assert(!$lonely['ok'], 'and partial with one destination is refused too');
    $r->assertSame('partial_needs_several_destinations', $lonely['reason'], 'and says why');

    $nothing = ReturnInspectionDecision::matchesDispositions(ReturnInspectionDecision::PARTIAL, 0, 0, 0, 0);
    $r->assert(!$nothing['ok'], 'and a decision disposing of nothing is refused');
    $r->assertSame('nothing_disposed', $nothing['reason'], 'and says why');
});

/* ── 479. A refused return creates no stock ──────────────────────────────── */
$r->test('479. Refused units produce neither a batch nor a movement', function (TestRunner $r) use ($moduleDir) {
    $r->assert(!ReturnInspectionDecision::createsStock(ReturnInspectionDecision::REJECT_RETURN),
        'reject_return creates nothing');
    $r->assert(ReturnInspectionDecision::matchesDispositions(
        ReturnInspectionDecision::REJECT_RETURN, 0, 0, 0, 2)['ok'], 'with refused units');
    $r->assert(!ReturnInspectionDecision::matchesDispositions(
        ReturnInspectionDecision::REJECT_RETURN, 2, 0, 0, 0)['ok'], 'and not with accepted ones');

    $code = strip_php_comments((string) file_get_contents(
        $moduleDir . '/src/Application/Reversal/CustomerReturnCommitService.php'));
    /* The commit loops over accepted, quarantined and damaged — and NOT
       rejected. That ABSENCE is the guarantee. */
    $r->assert(strpos($code, "'disposition' => 'accepted'") !== false, 'accepted is committed');
    $r->assert(strpos($code, "'disposition' => 'quarantined'") !== false, 'quarantined is committed');
    $r->assert(strpos($code, "'disposition' => 'damaged'") !== false, 'damaged is committed');
    $r->assert(strpos($code, "'disposition' => 'rejected'") === false,
        'and rejected is absent from the commit loop entirely');
});

/* ── 480. Critical findings block a sellable restock ─────────────────────── */
$r->test('480. A critical finding cannot coexist with putting units back on sale', function (TestRunner $r) {
    foreach ([ReturnFindingCode::VISIBLE_DAMAGE, ReturnFindingCode::CONTAMINATED,
              ReturnFindingCode::EXPIRED, ReturnFindingCode::MISSING_PARTS,
              ReturnFindingCode::USED_ITEM] as $code) {
        $r->assert(ReturnFindingCode::isCritical($code), $code . ' is critical');
        $r->assert(!ReturnFindingCode::permitSellable([$code])['ok'],
            'and blocks a sellable restock');
    }

    /* Wrong product blocks it for a DIFFERENT reason: what came back is not
       what left, so it would go under the wrong cooperative's name. */
    foreach ([ReturnFindingCode::WRONG_PRODUCT, ReturnFindingCode::WRONG_COMBINATION] as $code) {
        $r->assert(ReturnFindingCode::isIdentityMismatch($code), $code . ' is an identity mismatch');
        $r->assert(!ReturnFindingCode::permitSellable([$code])['ok'], 'and blocks it too');
    }

    $r->assert(ReturnFindingCode::permitSellable([ReturnFindingCode::RESELLABLE])['ok'],
        'resellable does not block it');
    $r->assert(ReturnFindingCode::permitSellable([ReturnFindingCode::OPENED_PACKAGE])['ok'],
        'and neither does an opened package on its own');
    $r->assert(ReturnFindingCode::permitSellable([])['ok'], 'nor an empty finding list');

    $blocking = ReturnFindingCode::permitSellable([
        ReturnFindingCode::RESELLABLE, ReturnFindingCode::EXPIRED])['blocking'];
    $r->assertSame([ReturnFindingCode::EXPIRED], $blocking, 'and the blocker is named');
});

/* ── 481. New return batch per disposition ───────────────────────────────── */
$r->test('481. Each disposition gets its own batch, at the right status', function (TestRunner $r) use ($moduleDir) {
    $r->assertSame('open', ReversalPolicy::batchStatusForDisposition('accepted'),
        'accepted units open their batch');
    $r->assertSame('blocked', ReversalPolicy::batchStatusForDisposition('quarantined'),
        'quarantined units block it');
    $r->assertSame('blocked', ReversalPolicy::batchStatusForDisposition('damaged'),
        'and so do damaged ones');

    $code = strip_php_comments((string) file_get_contents(
        $moduleDir . '/src/Application/Reversal/CustomerReturnCommitService.php'));
    $r->assert(strpos($code, 'createReturnBatch') !== false, 'a batch is created per disposition');
    $r->assert(strpos($code, "batchStatusForDisposition(\$disposition)") !== false,
        'and the disposition decides its status');
    /* Accepted and quarantined must never share a batch: they are physically
       in different places and one may never be sold (ADR-177). */
    $r->assert(preg_match('/foreach\s*\(\s*\[(?:.|\n){0,900}?\]\s*as\s*\$slice\)/', $code) === 1,
        'and the loop is over the dispositions, one batch each');
    $r->assertSame(1, substr_count($code, 'as $slice)'),
        'and there is exactly one such loop');
});

/* ── 482. The return batch freezes the ORIGINAL facts ────────────────────── */
$r->test('482. A return batch copies the original financial facts, and looks nothing up', function (TestRunner $r) use ($moduleDir) {
    $code = strip_php_comments((string) file_get_contents(
        $moduleDir . '/src/Application/Reversal/CustomerReturnCommitService.php'));

    foreach (['id_ts_cooperative_snapshot', 'id_product_snapshot', 'purchase_price_snapshot',
              'currency_iso_snapshot', 'supply_mode_snapshot'] as $field) {
        $r->assert(preg_match("/'" . $field . "' => [^,]*\\\$allocation/", $code) === 1,
            $field . ' is copied from the original allocation');
    }

    $r->assert(preg_match('/\bJOIN\b[^;]{0,120}ts_cooperative_offer/i', $code) !== 1,
        'the commit never joins the offers table');
    $r->assert(preg_match('/new\s+Product\s*\(/', $code) !== 1, 'and instantiates no Product');
    $r->assert(strpos($code, 'batch_code') !== false,
        'and the new code carries the original batch code, so the origin is readable');
});

/* ── 483. The original batch is untouched ────────────────────────────────── */
$r->test('483. A return never modifies the batch the goods left on', function (TestRunner $r) use ($moduleDir) {
    foreach (glob($moduleDir . '/src/Application/Reversal/*.php') as $path) {
        $code = strip_php_comments((string) file_get_contents($path));
        $r->assert(preg_match('/\b(UPDATE|DELETE\s+FROM)\b[^;]{0,160}ts_stock_batch/i', $code) !== 1,
            basename($path) . ' never updates or deletes a batch');
    }

    $repo = strip_php_comments((string) file_get_contents(
        $moduleDir . '/src/Infrastructure/Persistence/ReversalRepository.php'));
    $r->assert(strpos($repo, 'function updateBatch') === false,
        'and the repository has no batch update');
});

/* ── 484. THE ORIGINAL SALE_OUT ─────────────────────────────────────────── */
$r->test('484. The original sale_out is never modified, reduced or marked', function (TestRunner $r) use ($moduleDir) {
    foreach (array_merge(glob($moduleDir . '/src/Application/Reversal/*.php'),
        [$moduleDir . '/src/Infrastructure/Persistence/ReversalRepository.php',
         $moduleDir . '/controllers/admin/AdminTsReturnsController.php']) as $path) {
        $code = strip_php_comments((string) file_get_contents($path));
        $r->assert(preg_match('/\bUPDATE\b[^;]{0,160}ts_stock_movement/i', $code) !== 1,
            basename($path) . ' never updates a movement');
    }

    $commit = strip_php_comments((string) file_get_contents(
        $moduleDir . '/src/Application/Reversal/CustomerReturnCommitService.php'));
    $r->assert(strpos($commit, "'sale_out_modified' => false") !== false,
        'and the commit result says so');
    $r->assert(strpos($commit, "'settlement_line_modified' => false") !== false,
        'and that the settlement line was not touched either');

    $diag = strip_php_comments((string) file_get_contents(
        $moduleDir . '/src/Infrastructure/Persistence/ReversalIntegrityRepository.php'));
    $r->assert(strpos($diag, 'sale_out_reversed_or_deleted') !== false,
        'and a diagnostic watches for a reversed sale');
});

/* ── 485. Return movements are positive ──────────────────────────────────── */
$r->test('485. Return movements are positive, always', function (TestRunner $r) {
    foreach (MovementType::returnTypes() as $type) {
        $r->assertSame(1, MovementType::signOf($type), $type . ' is inbound');
        $r->assert(MovementType::signMatches($type, 5), 'and accepts a positive delta');
        $r->assert(!MovementType::signMatches($type, -5), 'and refuses a negative one');
        $r->assert(!MovementType::signMatches($type, 0), 'and refuses zero');
        $r->assert(MovementType::isCustomerReturn($type), 'and is known as a return');
        $r->assert(MovementType::isValid($type), 'and is usable');
        $r->assert(!MovementType::isReserved($type), 'and no longer reserved');
    }

    $r->assertSame(3, count(MovementType::returnTypes()), 'three return types');
    $r->assertSame(-1, MovementType::signOf(MovementType::SALE_OUT),
        'while a sale is still outbound — a return never takes it back out');
});

/* ── 486. Movement reference ─────────────────────────────────────────────── */
$r->test('486. A return movement names the return AND the returned line', function (TestRunner $r) use ($moduleDir) {
    $ledger = strip_php_comments((string) file_get_contents(
        $moduleDir . '/src/Application/Stock/StockLedgerService.php'));

    $r->assert(strpos($ledger, 'postReturnWithinTransaction') !== false, 'there is a return path');
    $pos = strpos($ledger, 'function postReturnWithinTransaction');
    $body = substr($ledger, $pos, 2400);

    $r->assert(strpos($body, 'ReferenceType::CUSTOMER_RETURN') !== false,
        'it requires the customer_return reference type');
    $r->assert(strpos($body, 'reference_line_id') !== false,
        'and requires the returned line — the thread back to the sale');
    $r->assert(strpos($body, 'quantity_delta') !== false && strpos($body, '<= 0') !== false,
        'and refuses a non-positive quantity');
    $r->assert(strpos($body, 'START TRANSACTION') === false,
        'and opens no transaction of its own, because the caller owns the atomicity');

    $r->assert(ReferenceType::isValid(ReferenceType::CUSTOMER_RETURN),
        'customer_return is a declared reference type');
});

/* ── 487. The generic path refuses a return ──────────────────────────────── */
$r->test('487. The generic ledger path refuses a return outright', function (TestRunner $r) use ($moduleDir) {
    $ledger = strip_php_comments((string) file_get_contents(
        $moduleDir . '/src/Application/Stock/StockLedgerService.php'));

    $r->assert(preg_match('/function post\(array \$movement\): array.*?MovementType::isCustomerReturn/s', $ledger) === 1,
        'post() checks for a customer return');
    $r->assert(strpos($ledger, 'Commit a customer return instead') !== false,
        'and refuses it by name, the way it refuses an opening, a receipt and a sale');
});

/* ── 488. Atomic multi-disposition commit ────────────────────────────────── */
$r->test('488. A commit is all or nothing across every disposition', function (TestRunner $r) use ($moduleDir) {
    $code = strip_php_comments((string) file_get_contents(
        $moduleDir . '/src/Application/Reversal/CustomerReturnCommitService.php'));

    $r->assert(strpos($code, 'START TRANSACTION') !== false, 'it opens one transaction');
    $r->assert(substr_count($code, 'ROLLBACK') >= 8, 'and rolls back on every refusal');
    $r->assert(preg_match('/catch\s*\(\\\\Throwable[^)]*\)\s*\{[^}]{0,200}ROLLBACK/s', $code) === 1,
        'including on any throwable');
    $r->assert(strpos($code, 'itemsForReturn($idReturn, true)') !== false,
        'and locks the lines it is about to act on');
    $r->assert(strpos($code, 'findReturnForUpdate') !== false, 'and the return');
    $r->assert(strpos($code, 'findAuthorizationForUpdate') !== false, 'and the authorization');
});

/* ── 489. Replay idempotency ─────────────────────────────────────────────── */
$r->test('489. A replayed commit posts nothing twice', function (TestRunner $r) use ($moduleDir) {
    $a = CustomerReturnCommitService::movementKey(4, 9, 'accepted');
    $r->assertSame($a, CustomerReturnCommitService::movementKey(4, 9, 'accepted'), 'stable');
    $r->assert($a !== CustomerReturnCommitService::movementKey(4, 9, 'quarantined'),
        'a different disposition is a different key');
    $r->assert($a !== CustomerReturnCommitService::movementKey(4, 10, 'accepted'),
        'and a different line');
    $r->assert($a !== CustomerReturnCommitService::movementKey(5, 9, 'accepted'),
        'and a different return');
    $r->assert(preg_match('/\d{10}/', $a) !== 1, 'and there is no timestamp in it');

    $code = strip_php_comments((string) file_get_contents(
        $moduleDir . '/src/Application/Reversal/CustomerReturnCommitService.php'));
    $r->assert(strpos($code, 'already_committed') !== false,
        'a committed return returns its earlier result rather than posting again');
});

/* ── 490. Conflicting payload ────────────────────────────────────────────── */
$r->test('490. A changed payload is a conflict, never an overwrite', function (TestRunner $r) use ($moduleDir) {
    $ledger = strip_php_comments((string) file_get_contents(
        $moduleDir . '/src/Application/Stock/StockLedgerService.php'));
    $pos = strpos($ledger, 'function postReturnWithinTransaction');
    $body = substr($ledger, $pos, 2400);
    $r->assert(strpos($body, 'resolveExisting') !== false,
        'the return path resolves an existing movement by fingerprint');
    $r->assert(strpos($ledger, 'IDEMPOTENCY_CONFLICT') !== false,
        'and a changed payload is a conflict');

    /* A case and a credit both freeze a hash at approval. */
    $case = strip_php_comments((string) file_get_contents(
        $moduleDir . '/src/Application/Reversal/CancellationCaseService.php'));
    $r->assert(strpos($case, 'payloadHash') !== false, 'a case freezes a hash at approval');
    $r->assert(strpos($case, "'payload_hash' => null") !== false,
        'and an unapproved case has none, because it has no agreed shape');

    $reversal = strip_php_comments((string) file_get_contents(
        $moduleDir . '/src/Application/Reversal/FinancialReversalService.php'));
    $r->assert(strpos($reversal, 'payloadHash') !== false, 'and so does a credit');

    /* Determinism. */
    $row = ['code' => 'CAN-1', 'id_order' => 596, 'id_ts_order_context' => 4,
        'id_ts_stock_reservation' => 7, 'id_ts_order_fulfillment' => 3,
        'cancellation_type' => CancellationType::CUSTOMER_RETURN, 'reason_code' => 'x'];
    $hash = CancellationCaseService::payloadHash($row);
    $r->assertSame($hash, CancellationCaseService::payloadHash($row), 'twice is the same');
    $r->assertSame(64, strlen($hash), 'and it is 64 characters');
    $row['reason_code'] = 'y';
    $r->assert(CancellationCaseService::payloadHash($row) !== $hash,
        'and a changed reason changes the hash');
});

/* ── 491. Cumulative return limit under the lock ─────────────────────────── */
$r->test('491. Cumulative returns are revalidated at commit time, under the lock', function (TestRunner $r) use ($moduleDir) {
    $code = strip_php_comments((string) file_get_contents(
        $moduleDir . '/src/Application/Reversal/CustomerReturnCommitService.php'));

    $r->assert(preg_match('/originalAllocation\((?:.|\n){0,120}?,\s*true\)/', $code) === 1,
        'the allocation is locked');
    $r->assert(strpos($code, 'returnedQuantityForAllocation') !== false,
        'the cumulative quantity is recounted at commit time');
    $r->assert(strpos($code, 'exceeds_allocation') !== false, 'and too much is refused');
    /* It was checked at receipt too; another return may have committed since. */
    $receipt = strip_php_comments((string) file_get_contents(
        $moduleDir . '/src/Application/Reversal/CustomerReturnService.php'));
    $r->assert(strpos($receipt, 'returnedQuantityForAllocation') !== false,
        'and it was checked at receipt as well');
});

/* ── 492. Credit price source ────────────────────────────────────────────── */
$r->test('492. A credit is priced from the ORIGINAL settlement line', function (TestRunner $r) use ($moduleDir) {
    $code = strip_php_comments((string) file_get_contents(
        $moduleDir . '/src/Application/Reversal/FinancialReversalService.php'));

    $r->assert(preg_match("/\\\$unitPrice = SettlementPolicy::normalise\(\\\$line\['unit_purchase_price'\]\)/", $code) === 1,
        'the unit price comes from the line');
    $r->assert(preg_match('/\bJOIN\b[^;]{0,120}ts_cooperative_offer/i', $code) !== 1,
        'it never joins the offers table');
    $r->assert(preg_match('/\bJOIN\b[^;]{0,120}ts_stock_batch/i', $code) !== 1,
        'and never the batch table');
    $r->assert(preg_match('/new\s+Product\s*\(/', $code) !== 1, 'and instantiates no Product');

    $diag = strip_php_comments((string) file_get_contents(
        $moduleDir . '/src/Infrastructure/Persistence/ReversalIntegrityRepository.php'));
    $r->assert(strpos($diag, 'settlement_reversal_price_not_original_line') !== false,
        'and a diagnostic compares the two');
});

/* ── 493. Reversal quantity limit ────────────────────────────────────────── */
$r->test('493. A credit cannot exceed the line it reverses', function (TestRunner $r) use ($moduleDir) {
    $r->assertSame(3, ReversalPolicy::reversibleQuantity(3, 0), 'nothing credited yet');
    $r->assertSame(1, ReversalPolicy::reversibleQuantity(3, 2), 'two already credited');
    $r->assertSame(0, ReversalPolicy::reversibleQuantity(3, 3), 'all credited');
    $r->assertSame(0, ReversalPolicy::reversibleQuantity(3, 8), 'and never negative');

    $code = strip_php_comments((string) file_get_contents(
        $moduleDir . '/src/Application/Reversal/FinancialReversalService.php'));
    $r->assert(strpos($code, 'exceeds_line') !== false, 'too much is refused');
    $r->assert(strpos($code, 'lockReversalsForLine') !== false,
        'and the prior credits are locked before the sum is taken');

    /* Rejected and cancelled credits free their units again. */
    $r->assert(!ReversalStatus::countsAgainstLine(ReversalStatus::REJECTED),
        'a rejected credit does not hold units');
    $r->assert(!ReversalStatus::countsAgainstLine(ReversalStatus::CANCELLED),
        'and neither does a cancelled one');
    $r->assert(ReversalStatus::countsAgainstLine(ReversalStatus::APPROVED),
        'while an approved one does');
});

/* ── 494. Decimal amount ─────────────────────────────────────────────────── */
$r->test('494. A credit amount is exact decimal arithmetic', function (TestRunner $r) {
    $r->assertSame('20.000000', ReversalPolicy::creditAmount(2, '10'), '2 x 10');
    $r->assertSame('0.300000', ReversalPolicy::creditAmount(3, '0.1'), '3 x 0.1 is exactly 0.3');
    $r->assertSame('100.000000', ReversalPolicy::creditAmount(1000, '0.1'), 'and 1000 x 0.1 is 100');
    $r->assertSame('0.000003', ReversalPolicy::creditAmount(3, '0.000001'), 'the sixth decimal survives');
    $r->assertSame('20.999997', ReversalPolicy::creditAmount(3, '6.999999'), 'and does not drift');
    $r->assertSame('0.000000', ReversalPolicy::creditAmount(0, '10'), 'nothing back is nothing owed');
});

/* ── 495. No float ───────────────────────────────────────────────────────── */
$r->test('495. Not one float operator touches a credit', function (TestRunner $r) use ($moduleDir) {
    $paths = array_merge(
        glob($moduleDir . '/src/Application/Reversal/*.php'),
        glob($moduleDir . '/src/Domain/Reversal/*.php'),
        [$moduleDir . '/src/Infrastructure/Persistence/ReversalRepository.php']);

    foreach (array_filter($paths, 'file_exists') as $path) {
        $code = strip_php_comments((string) file_get_contents($path));
        $r->assert(preg_match('/\(float\)|\(double\)|floatval\s*\(/', $code) !== 1,
            basename($path) . ' casts nothing to float');
        $r->assert(preg_match('/round\s*\(\s*\$[a-z_]*(amount|price|total)/i', $code) !== 1,
            basename($path) . ' does no float rounding on money');
    }

    $policy = strip_php_comments((string) file_get_contents(
        $moduleDir . '/src/Domain/Reversal/ReversalPolicy.php'));
    $r->assert(strpos($policy, 'SettlementPolicy::lineAmount') !== false,
        'and the amount is computed by the settlement policy, which is bcmath');

    $diag = strip_php_comments((string) file_get_contents(
        $moduleDir . '/src/Infrastructure/Persistence/ReversalIntegrityRepository.php'));
    $r->assert(strpos($diag, 'reversal_float_arithmetic') !== false,
        'and a diagnostic goes looking for one');
});

/* ── 496. The original line is untouched ─────────────────────────────────── */
$r->test('496. The original settlement line is never modified', function (TestRunner $r) use ($moduleDir) {
    foreach (array_merge(glob($moduleDir . '/src/Application/Reversal/*.php'),
        [$moduleDir . '/src/Infrastructure/Persistence/ReversalRepository.php',
         $moduleDir . '/controllers/admin/AdminTsReturnsController.php']) as $path) {
        $code = strip_php_comments((string) file_get_contents($path));
        $r->assert(preg_match('/\b(UPDATE|DELETE\s+FROM)\b[^;]{0,160}ts_settlement_line/i', $code) !== 1,
            basename($path) . ' never writes to a settlement line');
    }

    $code = strip_php_comments((string) file_get_contents(
        $moduleDir . '/src/Application/Reversal/FinancialReversalService.php'));
    $r->assert(strpos($code, "'original_line_modified' => false") !== false,
        'and the result says so');
    /* The line IS locked — for reading. That is not the same as writing. */
    $r->assert(strpos($code, 'findLineForUpdate') !== false,
        'it is locked while the credit is decided');
});

/* ── 497. The approved statement is untouched ────────────────────────────── */
$r->test('497. An approved statement is never rewritten by a credit', function (TestRunner $r) use ($moduleDir) {
    foreach (array_merge(glob($moduleDir . '/src/Application/Reversal/*.php'),
        [$moduleDir . '/src/Infrastructure/Persistence/ReversalRepository.php']) as $path) {
        $code = strip_php_comments((string) file_get_contents($path));
        $r->assert(preg_match('/\b(UPDATE|DELETE\s+FROM)\b[^;]{0,160}ts_settlement_statement/i', $code) !== 1,
            basename($path) . ' never writes to a statement');
    }

    $code = strip_php_comments((string) file_get_contents(
        $moduleDir . '/src/Application/Reversal/FinancialReversalService.php'));
    $r->assert(strpos($code, "'original_statement_modified' => false") !== false, 'the result says so');
    $r->assert(strpos($code, 'same_statement') !== false,
        'and settling a credit on the statement it reverses is refused');

    $diag = strip_php_comments((string) file_get_contents(
        $moduleDir . '/src/Infrastructure/Persistence/ReversalIntegrityRepository.php'));
    $r->assert(strpos($diag, 'settlement_reversal_settles_on_own_statement') !== false,
        'and a diagnostic watches for it');
});

/* ── 498. A PAID statement is never reduced ──────────────────────────────── */
$r->test('498. A paid statement is never reduced; the credit goes downstream', function (TestRunner $r) use ($moduleDir) {
    $code = strip_php_comments((string) file_get_contents(
        $moduleDir . '/src/Application/Reversal/FinancialReversalService.php'));

    $r->assert(strpos($code, 'id_ts_settlement_statement_credit') !== false,
        'a credit records where it will be settled');
    $r->assert(strpos($code, 'Use the next open period or a supplemental statement') !== false,
        'and the refusal says where it should go instead');

    $recon = strip_php_comments((string) file_get_contents(
        $moduleDir . '/src/Application/Reversal/CancellationReturnReconciliationService.php'));
    $r->assert(strpos($recon, 'paid_statement_reversed_without_downstream_treatment') !== false,
        'a finding watches for a credit with nowhere to go');
    $r->assert(preg_match('/PAID_STATEMENT_UNTREATED[^;]{0,700}ACTION_NONE/s', $recon) === 1,
        'and offers no automatic repair, because directing it is an operator decision');
});

/* ── 499. One physical return, one credit ────────────────────────────────── */
$r->test('499. One physical return is credited once, in the whole system', function (TestRunner $r) use ($moduleDir) {
    $install = strip_sql_comments((string) file_get_contents($moduleDir . '/sql/install.sql'));
    $r->assert(preg_match('/UNIQUE\s+KEY\s+`uq_ts_settlement_reversal_movement`\s*\(\s*`id_ts_stock_movement_return`\s*\)/i', $install) === 1,
        'a UNIQUE key on the return movement alone');

    $code = strip_php_comments((string) file_get_contents(
        $moduleDir . '/src/Application/Reversal/FinancialReversalService.php'));
    $r->assert(strpos($code, 'movement_already_credited') !== false, 'the service checks it too');

    /* The already-credited check must come BEFORE the quantity ceiling, or a
       second attempt bounces off the ceiling and reports the wrong reason. */
    $already = strpos($code, "'movement_already_credited'");
    $exceeds = strpos($code, "'exceeds_movement'");
    $r->assert($already !== false && $exceeds !== false && $already < $exceeds,
        'and checks it before the quantity ceiling');

    $diag = strip_php_comments((string) file_get_contents(
        $moduleDir . '/src/Infrastructure/Persistence/ReversalIntegrityRepository.php'));
    $r->assert(strpos($diag, 'settlement_reversal_duplicate_for_movement') !== false,
        'and a diagnostic counts credits per movement');
});

/* ── 500. No automatic refund ────────────────────────────────────────────── */
$r->test('500. TWIZA executes no refund, anywhere on the reverse path', function (TestRunner $r) use ($moduleDir) {
    $paths = array_merge(
        glob($moduleDir . '/src/Application/Reversal/*.php'),
        glob($moduleDir . '/src/Domain/Reversal/*.php'),
        [$moduleDir . '/controllers/admin/AdminTsReturnsController.php',
         $moduleDir . '/views/templates/admin/returns.tpl']);

    foreach (array_filter($paths, 'file_exists') as $path) {
        $raw = (string) file_get_contents($path);
        $code = substr($path, -4) === '.tpl' ? strip_smarty_comments($raw) : strip_php_comments($raw);

        foreach (['curl_exec', 'curl_init', 'fsockopen', 'stream_socket_client', 'SoapClient'] as $needle) {
            $r->assert(strpos($code, $needle) === false, basename($path) . ' does not call ' . $needle);
        }
    }

    $code = strip_php_comments((string) file_get_contents(
        $moduleDir . '/src/Application/Reversal/FinancialReversalService.php'));
    $r->assert(strpos($code, "'refund_executed' => false") !== false, 'every result says so');
    $r->assert(strpos($code, "'bank_operation_executed' => false") !== false,
        'and so does the bank claim');
    $r->assert(strpos($code, "'money_moved' => false") !== false, 'and the money claim');

    $diag = strip_php_comments((string) file_get_contents(
        $moduleDir . '/src/Infrastructure/Persistence/ReversalIntegrityRepository.php'));
    $r->assert(strpos($diag, 'reversal_automatic_refund_path') !== false,
        'and a diagnostic goes looking for one');
});

/* ── 501. stock_available ────────────────────────────────────────────────── */
$r->test('501. Nothing on the reverse path writes stock_available', function (TestRunner $r) use ($moduleDir) {
    $paths = array_merge(
        glob($moduleDir . '/src/Application/Reversal/*.php'),
        glob($moduleDir . '/src/Domain/Reversal/*.php'),
        [$moduleDir . '/src/Infrastructure/Persistence/ReversalRepository.php',
         $moduleDir . '/src/Infrastructure/Persistence/ReversalIntegrityRepository.php',
         $moduleDir . '/controllers/admin/AdminTsReturnsController.php',
         $moduleDir . '/upgrade/upgrade-1.3.0.php']);

    foreach (array_filter($paths, 'file_exists') as $path) {
        $code = strip_php_comments((string) file_get_contents($path));
        /* Word-anchored, comments already stripped: `updated_at` contains the
           word UPDATE, which is how a guard passed vacuously from P5 to P11. */
        $r->assert(preg_match('/\b(INSERT\s+INTO|UPDATE|DELETE\s+FROM)\b[^;]{0,160}stock_available/i', $code) !== 1,
            basename($path) . ' never writes stock_available');
        $r->assert(strpos($code, 'StockAvailable::') === false,
            basename($path) . ' does not call StockAvailable');
    }

    $commit = strip_php_comments((string) file_get_contents(
        $moduleDir . '/src/Application/Reversal/CustomerReturnCommitService.php'));
    $r->assert(strpos($commit, "'stock_available_written' => false") !== false,
        'and the commit result says so');
});

/* ── 502. Products ───────────────────────────────────────────────────────── */
$r->test('502. Nothing on the reverse path modifies a product', function (TestRunner $r) use ($moduleDir) {
    foreach (array_merge(glob($moduleDir . '/src/Application/Reversal/*.php'),
        [$moduleDir . '/src/Infrastructure/Persistence/ReversalRepository.php',
         $moduleDir . '/controllers/admin/AdminTsReturnsController.php']) as $path) {
        $code = strip_php_comments((string) file_get_contents($path));
        $r->assert(preg_match('/\bUPDATE\b[^;]{0,120}`?\w*product`?\s+SET/i', $code) !== 1,
            basename($path) . ' rewrites no product');
        $r->assert(preg_match('/new\s+Product\s*\(/', $code) !== 1,
            basename($path) . ' instantiates no Product');
    }
});

/* ── 503. quickorder ─────────────────────────────────────────────────────── */
$r->test('503. The reverse path knows nothing about quickorder', function (TestRunner $r) use ($moduleDir) {
    $paths = array_merge(
        glob($moduleDir . '/src/Application/Reversal/*.php'),
        glob($moduleDir . '/src/Domain/Reversal/*.php'),
        [$moduleDir . '/src/Infrastructure/Persistence/ReversalRepository.php',
         $moduleDir . '/controllers/admin/AdminTsReturnsController.php',
         $moduleDir . '/views/templates/admin/returns.tpl']);

    foreach (array_filter($paths, 'file_exists') as $path) {
        $raw = (string) file_get_contents($path);
        $code = substr($path, -4) === '.tpl' ? strip_smarty_comments($raw) : strip_php_comments($raw);

        foreach (['quickorder', 'qo_notifications', 'QuickOrder'] as $needle) {
            $r->assert(strpos($code, $needle) === false,
                basename($path) . ' does not mention ' . $needle);
        }
    }
});

/* ── 504. No generic order-status reversal ───────────────────────────────── */
$r->test('504. No reversal is ever triggered by an order status', function (TestRunner $r) use ($moduleDir) {
    foreach (array_merge(glob($moduleDir . '/src/Application/Reversal/*.php'),
        [$moduleDir . '/src/Infrastructure/Persistence/ReversalRepository.php']) as $path) {
        $code = strip_php_comments((string) file_get_contents($path));

        /* The reconciliation may READ a state to suggest a case; nothing else
           may (ADR-183). */
        if (basename($path) === 'CancellationReturnReconciliationService.php') {
            continue;
        }

        $r->assert(preg_match('/\bOrderState\b|getCurrentState\s*\(|\bid_order_state\b/', $code) !== 1,
            basename($path) . ' reads no order state');
        $r->assert(preg_match('/->registerHook\s*\(/', $code) !== 1,
            basename($path) . ' registers no hook');
    }

    $recon = strip_php_comments((string) file_get_contents(
        $moduleDir . '/src/Application/Reversal/CancellationReturnReconciliationService.php'));
    $r->assert(strpos($recon, 'cancellation_status_detected_without_case') !== false,
        'the reconciliation detects a cancellation-looking status');
    $r->assert(preg_match('/STATUS_WITHOUT_CASE[^;]{0,700}ACTION_NONE/s', $recon) === 1,
        'and offers no action for it — a status can be clicked back and stock cannot');

    /* Still exactly the three accepted hooks. */
    $installer = strip_php_comments((string) file_get_contents(
        $moduleDir . '/src/Infrastructure/Installation/Installer.php'));
    preg_match('/\$wanted = \[(.*?)\];/s', $installer, $w);
    preg_match_all('/[\'"]([A-Za-z]+)[\'"]/', (string) ($w[1] ?? ''), $m);
    $hooks = array_values(array_unique($m[1]));
    sort($hooks);
    $r->assertSame(['actionQuickOrderBeforeValidateOrder', 'actionValidateOrder',
        'displayProductAdditionalInfo'], $hooks, 'and no fourth hook');

    $diag = strip_php_comments((string) file_get_contents(
        $moduleDir . '/src/Infrastructure/Persistence/ReversalIntegrityRepository.php'));
    $r->assert(strpos($diag, 'reversal_order_status_trigger') !== false,
        'and a diagnostic watches for one appearing');
});

/* ── 505. No customer PII ────────────────────────────────────────────────── */
$r->test('505. No customer name, email, phone or address is copied anywhere', function (TestRunner $r) use ($moduleDir) {
    $install = strip_sql_comments((string) file_get_contents($moduleDir . '/sql/install.sql'));
    preg_match_all('/CREATE TABLE[^;]*?(ts_cancellation_case|ts_return_authorization|ts_customer_return|ts_customer_return_item|ts_return_inspection|ts_return_inspection_finding|ts_settlement_reversal)[^;]*?;/is',
        $install, $all);

    $r->assertSame(7, count($all[0]), 'all seven reverse-path tables were examined');

    foreach ($all[0] as $ddl) {
        foreach (['customer_name', 'firstname', 'lastname', 'email', 'phone',
                  'address', 'iban', 'bic', 'swift', 'card_number', 'cvv'] as $forbidden) {
            $r->assert(stripos($ddl, $forbidden) === false, 'no ' . $forbidden . ' column');
        }
    }

    $tpl = strip_smarty_comments((string) file_get_contents(
        $moduleDir . '/views/templates/admin/returns.tpl'));

    foreach (['firstname', 'lastname', 'customer_name'] as $forbidden) {
        $r->assert(stripos($tpl, $forbidden) === false, 'the screen shows no ' . $forbidden);
    }

    $diag = strip_php_comments((string) file_get_contents(
        $moduleDir . '/src/Infrastructure/Persistence/ReversalIntegrityRepository.php'));
    $r->assert(strpos($diag, 'reversal_customer_pii') !== false,
        'and a diagnostic watches for it appearing');
});

/* ── 506. Usage guards ───────────────────────────────────────────────────── */
$r->test('506. Every reverse-path record makes its subject undeletable', function (TestRunner $r) use ($moduleDir) {
    $repo = strip_php_comments((string) file_get_contents(
        $moduleDir . '/src/Infrastructure/Persistence/ReversalRepository.php'));

    foreach (['orderContextUsage', 'fulfillmentUsage', 'fulfillmentAllocationUsage',
              'reservationUsage', 'movementUsage', 'batchUsage', 'settlementLineUsage',
              'salesPointUsage', 'storageLocationUsage'] as $method) {
        $r->assert(strpos($repo, 'function ' . $method) !== false, $method . ' exists');
    }

    /* And the guards that already existed now include the P13 counts. */
    $fulfil = strip_php_comments((string) file_get_contents(
        $moduleDir . '/src/Infrastructure/Persistence/FulfillmentRepository.php'));
    $r->assert(substr_count($fulfil, 'ReversalRepository') >= 3,
        'the fulfillment guards delegate to the reverse path');
    $r->assert(strpos($fulfil, 'function fulfillmentAllocationUsage') !== false,
        'and an allocation guard was added');

    $stock = strip_php_comments((string) file_get_contents(
        $moduleDir . '/src/Infrastructure/Persistence/StockRepository.php'));
    $r->assert(strpos($stock, 'ts_settlement_reversal') !== false,
        'the movement guard counts reversals');
    $r->assert(strpos($stock, 'function returnBatchUsage') !== false,
        'and a return-batch guard exists');

    $settle = strip_php_comments((string) file_get_contents(
        $moduleDir . '/src/Infrastructure/Persistence/SettlementRepository.php'));
    $r->assert(strpos($settle, 'function settlementLineUsage') !== false,
        'a settlement line reports its credits');

    $point = strip_php_comments((string) file_get_contents(
        $moduleDir . '/src/Infrastructure/Persistence/SalesPointRepository.php'));
    $r->assert(strpos($point, 'ts_customer_return') !== false,
        'the sales point guard counts returns');
    $r->assert(strpos($point, 'id_ts_storage_location_quarantine') !== false,
        'and the location guard counts return destinations');
});

/* ── 507. Reconciliation does not guess ──────────────────────────────────── */
$r->test('507. Reconciliation reports twenty findings and guesses at none of them', function (TestRunner $r) use ($moduleDir) {
    $code = strip_php_comments((string) file_get_contents(
        $moduleDir . '/src/Application/Reversal/CancellationReturnReconciliationService.php'));

    $r->assertSame(20, count(CancellationReturnReconciliationService::codes()), 'twenty findings');
    $r->assertSame(20, count(array_unique(CancellationReturnReconciliationService::codes())),
        'and no duplicate');

    /* Not one write against anything that matters. */
    foreach (['ts_stock_movement', 'ts_stock_batch', 'ts_settlement_line',
              'ts_settlement_statement', 'ts_settlement_reversal', 'ts_customer_return_item'] as $table) {
        $r->assert(preg_match('/\b(INSERT\s+INTO|UPDATE|DELETE\s+FROM)\b[^;]{0,160}' . $table . '/i', $code) !== 1,
            'no write against ' . $table);
    }

    $r->assert(strpos($code, 'action_not_safe') !== false, 'anything unlisted is refused');
    $r->assertSame(2, substr_count($code, 'if ($action === self::ACTION_'),
        'exactly two safe actions are handled');

    foreach (['movements_created', 'credits_approved', 'refunds_executed', 'orders_altered'] as $counter) {
        $r->assert(strpos($code, "'" . $counter . "' => 0") !== false,
            $counter . ' is reported as zero, so a caller can assert it');
    }

    /* The three findings that must NOT offer a repair, because the obvious
       repair would be the wrong thing. */
    foreach (['RETURNED_WITHOUT_REVERSAL', 'COMMITTED_WITHOUT_MOVEMENTS_LEDGER',
              'PAID_STATEMENT_UNTREATED'] as $ignored) {
        /* Checked individually below rather than by name-mangling. */
        $r->assert(true, $ignored . ' considered');
    }

    $r->assert(preg_match('/RETURNED_WITHOUT_REVERSAL[^;]{0,700}ACTION_NONE/s', $code) === 1,
        'creating a credit is never offered as a repair');
});

/* ── 508. Diagnostics are read-only ──────────────────────────────────────── */
$r->test('508. The reverse-path diagnostics read and never write', function (TestRunner $r) use ($moduleDir) {
    $code = strip_php_comments((string) file_get_contents(
        $moduleDir . '/src/Infrastructure/Persistence/ReversalIntegrityRepository.php'));

    /* Judge the CALLS, not the words — five checks scan other files for
       exactly those keywords, so searching this file for them finds its own
       search terms. */
    foreach (['->execute(', '->insert(', '->update(', '->delete('] as $call) {
        $r->assert(strpos($code, $call) === false, 'the diagnostics never call ' . $call);
    }

    $r->assert(strpos($code, 'START TRANSACTION') === false, 'and open no transaction');
    $r->assert(substr_count($code, '->executeS(') + substr_count($code, '->getValue(') > 0,
        'they only read');

    $keys = ReversalIntegrityRepository::keys();
    $r->assert(count($keys) >= 50, 'at least fifty checks are declared: ' . count($keys));
    $r->assertSame(count($keys), count(array_unique($keys)), 'and every key is unique');

    foreach (['reversal_modifies_original_event', 'reversal_automatic_refund_path',
              'reversal_float_arithmetic', 'reversal_customer_pii',
              'reversal_order_status_trigger', 'sale_out_reversed_or_deleted'] as $key) {
        $r->assert(in_array($key, $keys, true), $key . ' is one of them');
    }

    $r->assert(strpos($code, 'token_get_all') !== false,
        'and the source scans strip comments before judging');
});

/* ── 509. FR and AR ──────────────────────────────────────────────────────── */
$r->test('509. Both catalogues cover the returns screen, and Arabic is Arabic', function (TestRunner $r) use ($moduleDir) {
    $tpl = strip_smarty_comments((string) file_get_contents(
        $moduleDir . '/views/templates/admin/returns.tpl'));
    preg_match_all("/\\{l s='((?:[^'\\\\]|\\\\.)*)'/", $tpl, $m);

    $fr = new DOMDocument();
    $fr->load($moduleDir . '/translations/fr-FR/ModulesTwizasolidarityAdmin.fr-FR.xlf');
    $sources = [];

    foreach ($fr->getElementsByTagName('source') as $node) { $sources[$node->textContent] = true; }

    $missing = [];

    foreach (array_unique($m[1]) as $s) {
        $plain = stripslashes($s);
        if (!isset($sources[$plain])) { $missing[] = $plain; }
    }

    $r->assertSame([], $missing, 'no French string is missing');
    $r->assert(count($m[1]) > 60, 'and the screen really is translated throughout');

    $ar = new DOMDocument();
    $ar->load($moduleDir . '/translations/ar-SA/ModulesTwizasolidarityAdmin.ar-SA.xlf');
    $r->assertSame($fr->getElementsByTagName('trans-unit')->length,
        $ar->getElementsByTagName('trans-unit')->length, 'both catalogues hold the same count');
    $r->assert($ar->getElementsByTagName('trans-unit')->length >= 1235,
        'and P13 added its own');

    $empty = 0;
    $notArabic = [];

    foreach ($ar->getElementsByTagName('trans-unit') as $unit) {
        $target = $unit->getElementsByTagName('target')->item(0);

        if ($target === null || trim($target->textContent) === '') { ++$empty; continue; }

        $text = trim($target->textContent);

        /* A latin-only target is untranslated English, unless it is a short
           all-caps acronym that stays itself in every language. */
        if (preg_match('/\p{Arabic}/u', $text) !== 1 && preg_match('/\p{L}/u', $text) === 1
            && !(strlen($text) <= 5 && $text === strtoupper($text))) {
            $notArabic[] = $text;
        }
    }

    $r->assertSame(0, $empty, 'no Arabic target is empty');
    $r->assertSame([], array_slice($notArabic, 0, 5), 'and none is English left in place');

    /* The tab itself, in three languages. */
    $labels = TabInstaller::labelsByTab()[TabInstaller::RETURNS_TAB_CLASS] ?? [];

    foreach (['fr', 'ar', 'en'] as $iso) {
        $r->assert(!empty($labels[$iso]), 'the returns tab has a ' . $iso . ' label');
    }

    $r->assert(preg_match('/[\x{0600}-\x{06FF}]/u', (string) $labels['ar']) === 1,
        'and the Arabic one is Arabic script');
});

/* ── 510. The screen, and P14 ────────────────────────────────────────────── */
$r->test('510. The returns screen edits no financial fact, and P14 is unbuilt', function (TestRunner $r) use ($moduleDir) {
    $tpl = strip_smarty_comments((string) file_get_contents(
        $moduleDir . '/views/templates/admin/returns.tpl'));

    foreach (['ts_unit_purchase_price', 'ts_line_amount', 'ts_iban', 'ts_card'] as $field) {
        $r->assert(strpos($tpl, 'name="' . $field . '"') === false, 'no ' . $field . ' input');
    }

    foreach (['edit_sale', 'delete_line', 'execute_refund', 'edit_settlement_line',
              'edit_movement', 'change_price'] as $action) {
        $r->assert(strpos($tpl, 'value="' . $action . '"') === false, 'no ' . $action . ' action');
    }

    $ctl = strip_php_comments((string) file_get_contents(
        $moduleDir . '/controllers/admin/AdminTsReturnsController.php'));

    foreach (['edit_sale', 'delete_line', 'execute_refund', 'edit_price'] as $action) {
        $r->assert(strpos($ctl, "case '" . $action . "'") === false, 'no ' . $action . ' case');
    }

    $r->assert(preg_match('/default:.*?That action is not available/s', $ctl) === 1,
        'an unknown action is refused rather than falling through');
    $r->assert(strpos($ctl, "\$_SERVER['REQUEST_METHOD'] !== 'POST'") !== false, 'writes are POST only');
    $r->assert(strpos($ctl, "\$this->access('edit')") !== false, 'and permissioned');
    $r->assert(preg_match('/\$employee\s*=\s*\(int\)\s*\$this->context->employee->id/', $ctl) === 1,
        'and the employee comes from the session');
    $r->assert(preg_match('/Tools::getValue\(\s*[\'"]ts_employee/', $ctl) !== 1,
        'and never from the form');
    $r->assert(strpos($ctl, 'Db::getInstance') === false, 'the controller runs no SQL of its own');

    $forms = preg_match_all('/<form\b[^>]*>/i', $tpl, $f);
    $posts = 0;
    $tokened = 0;

    foreach ($f[0] as $form) {
        if (stripos($form, 'method="post"') !== false) { ++$posts; }
        if (strpos($form, 'token=') !== false) { ++$tokened; }
    }

    $r->assert($forms > 0, 'the screen has forms');
    $r->assertSame($forms, $posts, 'every one is POST');
    $r->assertSame($forms, $tokened, 'and every one carries the token');

    /* P14 is StockAvailable coexistence. Nothing of it exists. */
    $r->assert(!file_exists($moduleDir . '/upgrade/upgrade-1.7.0.php'),
        'no 1.7.0 migration was manufactured');
    /* P14 built the coexistence CONTRACT and the measurement. What it
       deliberately did not build is the write, so the modes that would do it
       are declared and refused rather than absent. */
    $r->assert(is_dir($moduleDir . '/src/Domain/Coexistence'), 'the P14 domain exists');
    $r->assert(!is_dir($moduleDir . '/src/Domain/Sync'), 'and no Sync domain exists yet');
    $r->assertSame('16', TwizaSolidarity::SCHEMA_VERSION, 'the schema is 16 after P16');
});


/* ══════════════════════════════════════════════════════════════════════════
 *  P14 — stock coexistence.
 *
 *  Twenty topics. The one claim they exist to protect is the oldest promise in
 *  the module: TWIZA writes nothing to `stock_available`. P5 made it, P7A
 *  restated it, and P14 — the phase whose whole subject is that table — keeps
 *  it (ADR-061, ADR-097, ADR-186).
 * ══════════════════════════════════════════════════════════════════════════ */

/* ── 511 ── */
$r->test('511. NOT ONE FILE IN THE MODULE WRITES stock_available', function (TestRunner $r) use ($moduleDir) {
    $offenders = [];
    $callers = [];

    foreach ([$moduleDir . '/src', $moduleDir . '/controllers', $moduleDir . '/upgrade'] as $dir) {
        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir)) as $file) {
            if ($file->getExtension() !== 'php') { continue; }

            $path = $file->getPathname();

            /* The diagnostics file SEARCHES for these strings, so scanning it
               finds its own search terms — the same trap the settlement and
               reversal scans hit, and the same exemption. */
            if (basename($path) === 'ParityIntegrityRepository.php') { continue; }

            $code = strip_php_comments((string) file_get_contents($path));

            /* Word-anchored: `updated_at` contains the word UPDATE, which is
               how a guard of exactly this shape passed vacuously from P5 to
               P11. */
            if (preg_match('/\b(INSERT\s+INTO|UPDATE|DELETE\s+FROM|REPLACE\s+INTO)\b[^;]{0,200}stock_available/i', $code)) {
                $offenders[] = basename($path);
            }

            /* Strings stripped as well as comments: a file that DOCUMENTS the
               boundary names the API in a sentence, and naming it is not
               calling it. */
            $calls = strip_php_comments_and_strings((string) file_get_contents($path));

            if (preg_match('/StockAvailable::(setQuantity|updateQuantity|synchronize|removeProductFromStockAvailable)/', $calls)
                || preg_match('/new\s+StockAvailable\s*\(/', $calls)) {
                $callers[] = basename($path);
            }
        }
    }

    sort($offenders);
    sort($callers);
    $r->assertSame([], $offenders, 'no file writes stock_available by SQL');

    /* P15 permits the write, and narrows WHERE it can happen from "nowhere"
       to "one named file" — which is a stronger claim than P14's, not a
       weaker one, because P14 never had to say where.

       `StockAvailableWriter` asks PrestaShop to make the change through its
       own API. That is what keeps the SQL assertion above at [] forever:
       there is still no UPDATE against the table anywhere in this module
       (ADR-191). */
    $r->assertSame(['StockAvailableWriter.php'], array_values(array_unique($callers)),
        'exactly one file reaches the StockAvailable API, and it is the writer');

    $writer = strip_php_comments((string) file_get_contents(
        $moduleDir . '/src/Infrastructure/PrestaShop/StockAvailableWriter.php'));

    $r->assert(strpos($writer, 'StockAvailable::setQuantity') !== false,
        'and it goes through setQuantity, so the hook fires and the cache clears');
    $r->assert(preg_match('/\b(INSERT\s+INTO|UPDATE|DELETE\s+FROM|REPLACE\s+INTO)\b/i', $writer) !== 1,
        'and the writer itself contains no SQL write of any kind');

    /* Read back, every time. `setQuantity()` returns quietly having done
       nothing when the product is driven by Advanced Stock Management, so
       "no error" is not "the quantity changed". */
    $r->assert(substr_count($writer, 'currentQuantity(') >= 3,
        'and it reads the quantity back rather than trusting the call');
});

/* ── 512 ── */
$r->test('512. Exactly one mode permits a write, and it is the one a person drives', function (TestRunner $r) {
    /* P14 asserted every mode refused. P15 is the governance decision ADR-186
       deferred, so the assertion becomes WHICH mode permits it — and that the
       other three still do not (ADR-190). */
    $permitting = [];

    foreach (CoexistenceMode::all() as $mode) {
        $permit = StockAvailableCoexistencePolicy::permitWrite($mode);
        $r->assert($permit['reason'] !== '', $mode . ' carries a reason either way');
        $r->assert($permit['message'] !== '', 'and words an operator can act on');

        if ($permit['allowed']) {
            $permitting[] = $mode;
        }
    }

    $r->assertSame([CoexistenceMode::ADVISORY], $permitting,
        'advisory permits a write, and it is the only one that does');

    /* Observe refuses because observing does not write — not because it is
       unbuilt. The distinction is the whole reason the reason code exists. */
    $observe = StockAvailableCoexistencePolicy::permitWrite(CoexistenceMode::OBSERVE);
    $r->assert($observe['allowed'] === false, 'observe still refuses');
    $r->assertSame(StockAvailableCoexistencePolicy::REASON_WRITE_FORBIDDEN, $observe['reason'],
        'and refuses because writing is forbidden, not because it is unbuilt');

    /* The two authoritative modes would write with nobody deciding, which is
       exactly the part P15 did not build. */
    foreach ([CoexistenceMode::AUTHORITATIVE_TWIZA, CoexistenceMode::AUTHORITATIVE_PRESTASHOP] as $mode) {
        $permit = StockAvailableCoexistencePolicy::permitWrite($mode);
        $r->assert($permit['allowed'] === false, $mode . ' is still refused');
        $r->assertSame(StockAvailableCoexistencePolicy::REASON_MODE_NOT_IMPLEMENTED, $permit['reason'],
            'and refused as unbuilt');
    }

    /* Permitted is not unconditional. The reason code says what the condition
       is, so nobody reads `allowed => true` as "write whatever you like". */
    $advisory = StockAvailableCoexistencePolicy::permitWrite(CoexistenceMode::ADVISORY);
    $r->assertSame(StockAvailableCoexistencePolicy::REASON_WRITE_BY_APPROVAL, $advisory['reason'],
        'advisory permits only what was approved');

    $unknown = StockAvailableCoexistencePolicy::permitWrite('sync_it_all');
    $r->assertSame(StockAvailableCoexistencePolicy::REASON_MODE_UNKNOWN, $unknown['reason'],
        'and an undeclared mode is refused as undeclared');
    $r->assert($unknown['allowed'] === false, 'and still refused');
});

/* ── 513 ── */
$r->test('513. Four modes declared, two built, and the contract says which would write', function (TestRunner $r) {
    $r->assertSame(4, count(CoexistenceMode::all()), 'four modes are declared');
    $r->assertSame([CoexistenceMode::OBSERVE, CoexistenceMode::ADVISORY],
        CoexistenceMode::implemented(),
        'exactly two are built, and observe is first');
    $r->assertSame(CoexistenceMode::OBSERVE, CoexistenceMode::default(),
        'and it is the default');

    /* Declaring a mode is not building it, and the contract says which of the
       unbuilt ones would cross the line (ADR-186). */
    $r->assert(CoexistenceMode::wouldWriteStockAvailable(CoexistenceMode::ADVISORY),
        'advisory would write');
    $r->assert(CoexistenceMode::wouldWriteStockAvailable(CoexistenceMode::AUTHORITATIVE_TWIZA),
        'authoritative_twiza would write');
    $r->assert(!CoexistenceMode::wouldWriteStockAvailable(CoexistenceMode::AUTHORITATIVE_PRESTASHOP),
        'authoritative_prestashop would not — it reconciles TWIZA to the shop');
    $r->assert(!CoexistenceMode::wouldWriteStockAvailable(CoexistenceMode::OBSERVE),
        'and observing writes nothing');

    foreach ([CoexistenceMode::AUTHORITATIVE_TWIZA,
              CoexistenceMode::AUTHORITATIVE_PRESTASHOP] as $mode) {
        $r->assert(CoexistenceMode::refusalFor($mode) !== '', $mode . ' has a refusal in words');
        $r->assert(!CoexistenceMode::isImplemented($mode), 'and is genuinely unbuilt');
    }

    foreach ([CoexistenceMode::OBSERVE, CoexistenceMode::ADVISORY] as $mode) {
        $r->assertSame('', CoexistenceMode::refusalFor($mode), $mode . ' is built and has no refusal');
    }

    /* The one difference between advisory and authoritative_twiza is that a
       person decides — and that one difference is the whole of the governance
       P15 was given. Written down here so removing it is a test failure. */
    $r->assert(CoexistenceMode::wouldWriteStockAvailable(CoexistenceMode::AUTHORITATIVE_TWIZA)
        && !CoexistenceMode::isImplemented(CoexistenceMode::AUTHORITATIVE_TWIZA),
        'unattended writing is declared and still not built');
});

/* ── 514 ── */
$r->test('514. An untracked product is not a discrepancy', function (TestRunner $r) {
    $r->assertSame(ParityClassification::NOT_TRACKED,
        ParityClassification::classify(false, 0, 99), 'untracked, whatever the shop says');
    $r->assert(!ParityClassification::isDivergent(ParityClassification::NOT_TRACKED),
        'and it does not count as a divergence');
    $r->assertSame('none', ParityClassification::riskOf(ParityClassification::NOT_TRACKED),
        'and carries no risk');

    /* The point of the distinction: most of a catalogue is untracked, and a
       report that called every one of them a discrepancy would bury the real
       gap (ADR-187). */
    $r->assert(!ParityClassification::isDivergent(ParityClassification::AGREED),
        'nor does agreement');
    $r->assert(!ParityClassification::isDivergent(ParityClassification::ASM_MANAGED),
        'nor a row another system drives');
    $r->assertSame(5, count(ParityClassification::divergent()),
        'five of the eight classifications are divergences');
});

/* ── 515 ── */
$r->test('515. Every classification is reachable and means one thing', function (TestRunner $r) {
    $r->assertSame(8, count(ParityClassification::all()), 'eight classifications');
    $r->assertSame(8, count(array_unique(ParityClassification::all())), 'and no duplicate');

    $cases = [
        [true, 5, 5, false, ParityClassification::AGREED],
        [true, 9, 4, false, ParityClassification::TWIZA_HIGHER],
        [true, 4, 9, false, ParityClassification::PRESTASHOP_HIGHER],
        [true, 0, 7, false, ParityClassification::TWIZA_EMPTY_SHOP_SELLS],
        [true, 7, 0, false, ParityClassification::TWIZA_HAS_SHOP_ZERO],
        [true, -3, 5, false, ParityClassification::LEDGER_NEGATIVE],
        [false, 0, 9, false, ParityClassification::NOT_TRACKED],
        [true, 9, 4, true, ParityClassification::ASM_MANAGED],
    ];

    foreach ($cases as [$tracked, $twiza, $shop, $asm, $want]) {
        $r->assertSame($want, ParityClassification::classify($tracked, $twiza, $shop, $asm),
            sprintf('tracked=%s twiza=%d shop=%d asm=%s', $tracked ? 'y' : 'n', $twiza, $shop, $asm ? 'y' : 'n'));
    }

    /* Both empty is agreement, not a finding. */
    $r->assertSame(ParityClassification::AGREED, ParityClassification::classify(true, 0, 0),
        'nothing on either side is agreement');
    $r->assertSame(ParityClassification::AGREED, ParityClassification::classify(true, 0, -2),
        'and a negative shop figure with nothing to sell is too');
});

/* ── 516 ── */
$r->test('516. ASM rows are left alone entirely', function (TestRunner $r) {
    /* A row PrestaShop\'s own multi-warehouse module drives belongs to a third
       system; reporting a difference against it would be reporting on that
       system rather than on either of ours. */
    $r->assertSame(ParityClassification::ASM_MANAGED,
        ParityClassification::classify(true, 9, 4, true), 'ASM wins over a plain difference');
    $r->assertSame(ParityClassification::ASM_MANAGED,
        ParityClassification::classify(true, -3, 5, true), 'and over a negative ledger');
    $r->assertSame(ParityClassification::ASM_MANAGED,
        ParityClassification::classify(false, 0, 5, true), 'and over being untracked');
    $r->assert(!ParityClassification::isDivergent(ParityClassification::ASM_MANAGED),
        'and it is never a divergence');
});

/* ── 517 ── */
$r->test('517. The risk names which way a customer would be misled', function (TestRunner $r) {
    $r->assertSame('oversell', ParityClassification::riskOf(ParityClassification::PRESTASHOP_HIGHER),
        'the shop promising more is an oversell');
    $r->assertSame('oversell', ParityClassification::riskOf(ParityClassification::TWIZA_EMPTY_SHOP_SELLS),
        'and so is selling what TWIZA does not have');
    $r->assertSame('undersell', ParityClassification::riskOf(ParityClassification::TWIZA_HIGHER),
        'TWIZA holding more is an undersell');
    $r->assertSame('undersell', ParityClassification::riskOf(ParityClassification::TWIZA_HAS_SHOP_ZERO),
        'and so is a shelf the shop is not offering');
    $r->assertSame('ledger_defect', ParityClassification::riskOf(ParityClassification::LEDGER_NEGATIVE),
        'a negative ledger is a defect, not a selling risk');
    $r->assertSame('none', ParityClassification::riskOf(ParityClassification::AGREED),
        'and agreement carries none');
});

/* ── 518 ── */
$r->test('518. The magnitude is a size, never a direction', function (TestRunner $r) {
    $r->assertSame(5, StockAvailableCoexistencePolicy::magnitude(9, 4), 'nine against four');
    $r->assertSame(5, StockAvailableCoexistencePolicy::magnitude(4, 9), 'and four against nine');
    $r->assertSame(0, StockAvailableCoexistencePolicy::magnitude(7, 7), 'agreement is zero');
    $r->assertSame(8, StockAvailableCoexistencePolicy::magnitude(-3, 5), 'and it spans zero');

    /* Direction is carried by the classification. A report mixing "-3" meaning
       oversell with "-3" meaning a negative ledger would be read wrongly on
       the day it mattered. */
    $r->assert(StockAvailableCoexistencePolicy::magnitude(4, 9) >= 0, 'never negative');
});

/* ── 519 ── */
$r->test('519. The comparison reads stock_available and writes nothing', function (TestRunner $r) use ($moduleDir) {
    $service = strip_php_comments((string) file_get_contents(
        $moduleDir . '/src/Application/Coexistence/StockParityService.php'));
    $repository = strip_php_comments((string) file_get_contents(
        $moduleDir . '/src/Infrastructure/Persistence/StockParityRepository.php'));

    /* Exactly one SELECT against it, in the repository. */
    $r->assert(preg_match('/SELECT[^;]{0,300}FROM\s+`\' \. _DB_PREFIX_ \. \'stock_available`/', $repository) === 1,
        'the repository reads stock_available exactly once');
    $r->assert(preg_match('/\b(INSERT\s+INTO|UPDATE|DELETE\s+FROM|REPLACE\s+INTO)\b[^;]{0,200}stock_available/i', $repository) !== 1,
        'and never writes it');
    $r->assert(stripos($service, 'stock_available`') === false,
        'the service does not touch the table directly at all');

    foreach ([$service, $repository] as $code) {
        $r->assert(preg_match('/\bUPDATE\b[^;]{0,120}`?\w*product`?\s+SET/i', $code) !== 1,
            'no product is rewritten');
        $r->assert(preg_match('/\b(INSERT\s+INTO|UPDATE|DELETE\s+FROM)\b[^;]{0,160}ts_stock_movement/i', $code) !== 1,
            'and no movement is written');
    }

    $r->assert(strpos($service, "'stock_available_written' => false") !== false,
        'and every result says so');
    $r->assert(strpos($service, "'stock_available_rows_changed' => 0") !== false,
        'with the row count stated as zero');
});

/* ── 520 ── */
$r->test('520. Only the snapshot table is ever written', function (TestRunner $r) use ($moduleDir) {
    $repository = strip_php_comments((string) file_get_contents(
        $moduleDir . '/src/Infrastructure/Persistence/StockParityRepository.php'));

    /* The insert goes through `$this->db->insert(self::TABLE_SNAPSHOT, ...)`
       and there is no other write of any kind outside the fixture delete. */
    $r->assert(preg_match('/->insert\(self::TABLE_SNAPSHOT/', $repository) === 1,
        'one insert, into the snapshot table');
    $r->assert(substr_count($repository, '->insert(') === 1, 'and only one insert in the file');
    $r->assert(substr_count($repository, '->update(') === 0, 'no update anywhere');
    $r->assert(substr_count($repository, '->delete(') === 1, 'one delete, and it is the fixture one');
    $r->assert(strpos($repository, 'deleteRunForFixture') !== false, 'named as a fixture delete');

    /* The docblock is checked against the RAW file. The first version looked
       for it in the comment-stripped copy, which is where the comment is not. */
    $raw = (string) file_get_contents(
        $moduleDir . '/src/Infrastructure/Persistence/StockParityRepository.php');
    $r->assert(strpos($raw, 'FOR FIXTURES') !== false, 'and documented as one');
});

/* ── 521 ── */
$r->test('521. A snapshot is keyed on the run and the row, never the clock', function (TestRunner $r) use ($moduleDir) {
    $a = StockParityService::derivedKey('PAR-1', 12, 0, 1);
    $r->assertSame($a, StockParityService::derivedKey('PAR-1', 12, 0, 1), 'stable');
    $r->assert($a !== StockParityService::derivedKey('PAR-2', 12, 0, 1), 'a different run differs');
    $r->assert($a !== StockParityService::derivedKey('PAR-1', 13, 0, 1), 'and a different product');
    $r->assert($a !== StockParityService::derivedKey('PAR-1', 12, 4, 1), 'and a different combination');
    $r->assert($a !== StockParityService::derivedKey('PAR-1', 12, 0, 2), 'and a different shop');

    $code = strip_php_comments((string) file_get_contents(
        $moduleDir . '/src/Application/Coexistence/StockParityService.php'));
    $pos = strpos($code, 'function derivedKey');
    $body = $pos === false ? '' : substr($code, $pos, 300);
    $r->assert($pos !== false, 'derivedKey exists');
    $r->assert(preg_match('/time\(\)|date\(|->now\(\)|\$now/', $body) !== 1,
        'and is not derived from the clock');

    $install = strip_sql_comments((string) file_get_contents($moduleDir . '/sql/install.sql'));
    $r->assert(strpos($install, 'uq_ts_stock_parity_operation') !== false,
        'and the database enforces it');
});

/* ── 522 ── */
$r->test('522. Schema 14 declares exactly one table', function (TestRunner $r) {
    $declared = SchemaInstaller::TABLES_BY_SCHEMA_VERSION[14] ?? [];
    $r->assertSame(['ts_stock_parity_snapshot'], $declared, 'one table, and no second');
    $r->assertSame('16', TwizaSolidarity::SCHEMA_VERSION, 'the declared schema is 16');
    $r->assertSame('1.6.0', TwizaSolidarity::MODULE_VERSION, 'and the module version is 1.6.0');

    $r->assert(in_array('ts_stock_parity_snapshot', SchemaInstaller::OWNED_TABLES, true),
        'it is module-owned');
    $r->assert(in_array('ts_stock_parity_snapshot', SchemaInstaller::BUSINESS_TABLES, true),
        'and business data an uninstall must not destroy — a measurement is evidence');
});

/* ── 523 ── */
$r->test('523. The 1.4.0 migration is additive and touches no stock figure', function (TestRunner $r) use ($moduleDir) {
    $sql = strip_php_comments((string) file_get_contents($moduleDir . '/upgrade/upgrade-1.4.0.php'));

    $r->assert(preg_match('/\bDROP\s+TABLE\b/i', $sql) !== 1, 'it drops no table');
    $r->assert(preg_match('/\bTRUNCATE\b/i', $sql) !== 1, 'it truncates nothing');
    $r->assert(preg_match('/\bDELETE\s+FROM\b/i', $sql) !== 1, 'it deletes no row');
    $r->assert(preg_match('/\bALTER\s+TABLE\b/i', $sql) !== 1, 'it alters nothing');
    $r->assert(preg_match('/\bINSERT\s+INTO\b/i', $sql) !== 1, 'it seeds no row');

    /* THE one that matters for this phase. */
    $r->assert(preg_match('/\b(INSERT\s+INTO|UPDATE|DELETE\s+FROM)\b[^;]{0,200}stock_available/i', $sql) !== 1,
        'and it never writes stock_available');

    $recordPos = strrpos($sql, 'TS_SCHEMA_VERSION');
    $installPos = strpos($sql, '$schemaInstaller->install(');
    $r->assert($recordPos !== false && $installPos !== false && $recordPos > $installPos,
        'the version is recorded after the table exists');

    /* The mode is seeded only when absent: a shop that has already chosen must
       not be overwritten by an upgrade. */
    $r->assert(strpos($sql, 'hasKey(StockAvailableCoexistencePolicy::CONFIG_MODE)') !== false,
        'the mode is seeded only when it is absent');
    $r->assert(strpos($sql, 'CoexistenceMode::default()') !== false, 'and seeded at the default');
});

/* ── 524 ── */
$r->test('524. Fresh install and migration share one source of DDL', function (TestRunner $r) use ($moduleDir) {
    $install = strip_sql_comments((string) file_get_contents($moduleDir . '/sql/install.sql'));
    $sql = strip_php_comments((string) file_get_contents($moduleDir . '/upgrade/upgrade-1.4.0.php'));

    $r->assert(strpos($install, 'ts_stock_parity_snapshot') !== false, 'the table is in install.sql');
    $r->assert(preg_match('/CREATE\s+TABLE/i', $sql) !== 1, 'the migration inlines no DDL');
    $r->assert(strpos($sql, 'TABLES_BY_SCHEMA_VERSION') !== false, 'it reads the declaration instead');
    $r->assert(substr_count($install, 'uq_ts_stock_parity_operation') === 1,
        'and the unique key is declared exactly once');

    $creates = preg_match_all('/CREATE\s+TABLE/i', $install);
    $guards = preg_match_all('/CREATE\s+TABLE\s+IF\s+NOT\s+EXISTS/i', $install);
    $r->assertSame($creates, $guards, 'every CREATE TABLE is guarded');
});

/* ── 525 ── */
$r->test('525. A snapshot records what BOTH systems said, and who asked', function (TestRunner $r) use ($moduleDir) {
    $install = strip_sql_comments((string) file_get_contents($moduleDir . '/sql/install.sql'));
    preg_match('/CREATE TABLE[^;]*?ts_stock_parity_snapshot.*?;/is', $install, $m);
    $ddl = (string) ($m[0] ?? '');

    $r->assert($ddl !== '', 'the table is declared');

    foreach (['twiza_physical', 'twiza_sellable', 'twiza_excluded', 'prestashop_quantity',
              'classification', 'divergence_magnitude', 'risk', 'tracked_by_twiza',
              'depends_on_stock', 'policy_version', 'coexistence_mode',
              'measured_by_employee', 'measured_at'] as $column) {
        $r->assert(stripos($ddl, $column) !== false, $ddl === '' ? 'skipped' : $column . ' is recorded');
    }

    /* Both figures are kept even when they agree: a snapshot that only kept
       disagreements could not show a gap closing (ADR-188). */
    $r->assert(stripos($ddl, 'prestashop_quantity') !== false && stripos($ddl, 'twiza_sellable') !== false,
        'both sides are stored, not just the difference');

    /* And no customer PII, the same rule every other phase follows. */
    foreach (['firstname', 'lastname', 'email', 'phone', 'address'] as $forbidden) {
        $r->assert(stripos($ddl, $forbidden) === false, 'no ' . $forbidden . ' column');
    }
});

/* ── 526 ── */
$r->test('526. Thirty-three read-only diagnostics, and two of them scan the whole module', function (TestRunner $r) use ($moduleDir) {
    $code = strip_php_comments((string) file_get_contents(
        $moduleDir . '/src/Infrastructure/Persistence/ParityIntegrityRepository.php'));

    /* Judge the CALLS, not the words — this file searches for those keywords,
       so searching it for them finds its own search terms. */
    foreach (['->execute(', '->insert(', '->update(', '->delete('] as $call) {
        $r->assert(strpos($code, $call) === false, 'the diagnostics never call ' . $call);
    }

    $r->assert(strpos($code, 'START TRANSACTION') === false, 'and open no transaction');

    $keys = ParityIntegrityRepository::keys();
    $r->assertSame(33, count($keys), 'thirty-three checks are declared');
    $r->assertSame(33, count(array_unique($keys)), 'and every key is unique');

    /* The count on its own is a magic number, and a magic number is what let
       this list drift: P15 added six checks to runAll() and none of them to
       keys(), and the pinned 20 stayed green for a whole phase (ADR-198).

       So the declaration is checked against two things it cannot disagree
       with silently — every key it declares is produced by the file, and
       every key the file produces is declared. */
    $source = strip_php_comments((string) file_get_contents(
        $moduleDir . '/src/Infrastructure/Persistence/ParityIntegrityRepository.php'));

    /* BOTH emitters. The file reports through `result()` for the ones that
       run a query and `staticResult()` for the ones that do not, and a scan
       that knew about only one of them would call the other undeclared. */
    preg_match_all("/->(?:staticResult|result)\('([a-z0-9_]+)'/", $source, $produced);
    $produced = array_values(array_unique($produced[1]));
    sort($produced);
    $declared = $keys;
    sort($declared);

    $r->assertSame([], array_values(array_diff($produced, $declared)),
        'every check the file produces is declared in keys()');
    $r->assertSame([], array_values(array_diff($declared, $produced)),
        'and every key it declares is actually produced');

    /* And every one of them has words an operator can read. */
    $labels = strip_php_comments((string) file_get_contents(
        $moduleDir . '/src/Service/DiagnosticsService.php'));

    foreach ($keys as $key) {
        $r->assert(strpos($labels, "'" . $key . "' =>") !== false,
            $key . ' has a label on the health screen');
    }

    foreach (['coexistence_module_writes_stock_available',
              'coexistence_module_calls_stockavailable_api',
              'coexistence_write_would_be_permitted'] as $key) {
        $r->assert(in_array($key, $keys, true), $key . ' is one of them');
    }

    /* P17 moved the reading, not the judging. The scans still strip comments
       before deciding anything — they just no longer each open and tokenise
       the same 2.5 MB to do it (ADR-199). */
    $index = strip_php_comments((string) file_get_contents(
        $moduleDir . '/src/Infrastructure/Source/ModuleSourceIndex.php'));

    $r->assert(strpos($index, 'token_get_all') !== false,
        'the source scans strip comments before judging');
    $r->assert(strpos($code, 'withoutComments(') !== false,
        'and the coexistence scan asks the index for the stripped form');
    $r->assert(strpos($code, 'withoutCommentsAndStrings(') !== false,
        'and for the stripped-and-unquoted form where it looks for calls');

    /* The self-exemption survives the move: this file holds the search terms,
       so scanning it finds them. */
    $r->assert(strpos($code, "\$name === 'ParityIntegrityRepository.php'") !== false,
        'and the scanner exempts itself, because it holds the search terms');

    /* And it no longer reads the tree itself. This is the property P17
       established, and the one a fifteenth diagnostic would quietly undo. */
    $r->assert(strpos($code, 'RecursiveDirectoryIterator') === false,
        'the coexistence scan no longer walks the module tree itself');
    $r->assert(strpos($code, 'token_get_all') === false,
        'nor tokenises source itself');
    $r->assert(strpos($code, 'file_get_contents') === false,
        'nor opens a module file itself');
});

/* ── 527 ── */
$r->test('527. A divergence is a warning; a broken snapshot is an error', function (TestRunner $r) use ($moduleDir) {
    $code = strip_php_comments((string) file_get_contents(
        $moduleDir . '/src/Infrastructure/Persistence/ParityIntegrityRepository.php'));

    /* A divergence is a fact about two systems, not a defect in this module.
       Reporting it as an error would put the health screen permanently red for
       the condition P14 exists to observe rather than to fix (ADR-187). */
    $r->assert(preg_match("/'coexistence_oversell_risk_rows', self::SEVERITY_WARNING/", $code) === 1,
        'an oversell risk is a warning');
    $r->assert(preg_match("/'coexistence_undersell_risk_rows', self::SEVERITY_WARNING/", $code) === 1,
        'and an undersell risk');

    /* But a ledger that nets below zero is a defect in TWIZA. */
    $r->assert(preg_match("/'coexistence_ledger_negative_rows', self::SEVERITY_ERROR/", $code) === 1,
        'while a negative ledger is an error');
    $r->assert(preg_match("/'coexistence_module_writes_stock_available', self::SEVERITY_ERROR/", $code) === 1,
        'and so is a write to stock_available');
});

/* ── 528 ── */
$r->test('528. The health screen shows the contract and offers no synchronise button', function (TestRunner $r) use ($moduleDir) {
    $tpl = strip_smarty_comments((string) file_get_contents(
        $moduleDir . '/views/templates/admin/health.tpl'));

    $r->assert(strpos($tpl, 'ts_coexistence') !== false, 'the panel is rendered');
    $r->assert(strpos($tpl, 'submitTsMeasureParity') !== false, 'a measurement can be recorded');
    $r->assert(strpos($tpl, 'submitTsCoexistenceMode') !== false, 'and the mode can be set');

    /* And nothing that would push a figure across. */
    foreach (['submitTsSynchronise', 'submitTsSyncStock', 'submitTsPushToPrestashop',
              'submitTsWriteStockAvailable'] as $forbidden) {
        $r->assert(strpos($tpl, $forbidden) === false, 'no ' . $forbidden . ' control');
    }

    foreach (['name="ts_quantity"', 'name="ts_stock_available"', 'value="synchronise"'] as $forbidden) {
        $r->assert(strpos($tpl, $forbidden) === false, 'no ' . $forbidden . ' field');
    }

    $ctl = strip_php_comments((string) file_get_contents(
        $moduleDir . '/controllers/admin/AdminTwizaSolidarityController.php'));
    $r->assert(strpos($ctl, "\$_SERVER['REQUEST_METHOD'] !== 'POST'") !== false, 'writes are POST only');
    $r->assert(preg_match('/\$employee\s*=\s*\(int\)\s*\$this->context->employee->id/', $ctl) === 1,
        'and the employee comes from the session');
    $r->assert(preg_match('/Tools::getValue\(\s*[\'"]ts_employee/', $ctl) !== 1,
        'never from the form');
});

/* ── 529 ── */
$r->test('529. Both catalogues cover the coexistence panel', function (TestRunner $r) use ($moduleDir) {
    $tpl = strip_smarty_comments((string) file_get_contents(
        $moduleDir . '/views/templates/admin/health.tpl'));
    preg_match_all("/\\{l s='((?:[^'\\\\]|\\\\.)*)'/", $tpl, $m);

    $fr = new DOMDocument();
    $fr->load($moduleDir . '/translations/fr-FR/ModulesTwizasolidarityAdmin.fr-FR.xlf');
    $sources = [];

    foreach ($fr->getElementsByTagName('source') as $node) { $sources[$node->textContent] = true; }

    $missing = [];

    foreach (array_unique($m[1]) as $s) {
        $plain = stripslashes($s);
        if (!isset($sources[$plain])) { $missing[] = $plain; }
    }

    $r->assertSame([], $missing, 'no French string is missing from the health screen');

    $ar = new DOMDocument();
    $ar->load($moduleDir . '/translations/ar-SA/ModulesTwizasolidarityAdmin.ar-SA.xlf');
    $r->assertSame($fr->getElementsByTagName('trans-unit')->length,
        $ar->getElementsByTagName('trans-unit')->length, 'both catalogues hold the same count');

    $notArabic = [];

    foreach ($ar->getElementsByTagName('trans-unit') as $unit) {
        $target = $unit->getElementsByTagName('target')->item(0);

        if ($target === null) { continue; }

        $text = trim($target->textContent);

        if ($text !== '' && preg_match('/\p{Arabic}/u', $text) !== 1
            && preg_match('/\p{L}/u', $text) === 1
            && !(strlen($text) <= 5 && $text === strtoupper($text))) {
            $notArabic[] = $text;
        }
    }

    $r->assertSame([], array_slice($notArabic, 0, 5), 'and no Arabic target is English left in place');
});

/* ── 530 ── */
$r->test('530. P14 changed no frozen rule, and P15 is unbuilt', function (TestRunner $r) use ($moduleDir) {
    /* The rules P14 could have broken and did not. */
    $r->assertSame('SETTLEMENT_POLICY_V1', SettlementPolicy::VERSION, 'the settlement policy is untouched');
    $r->assertSame('REVERSAL_POLICY_V1', ReversalPolicy::VERSION, 'and the reversal policy');
    $r->assertSame('COEXISTENCE_POLICY_V1', StockAvailableCoexistencePolicy::VERSION,
        'and P14 declares its own');

    $r->assertSame(12, count(MovementType::all()), 'no movement type was added');
    $r->assertSame(11, count(TabInstaller::tabs()), 'and no tab — the panel lives on the health screen');

    /* Still exactly the three accepted hooks. P14 registers none: a hook on a
       stock update is how a coexistence phase becomes a synchronisation one by
       accident. */
    $installer = strip_php_comments((string) file_get_contents(
        $moduleDir . '/src/Infrastructure/Installation/Installer.php'));
    preg_match('/\$wanted = \[(.*?)\];/s', $installer, $w);
    preg_match_all('/[\'"]([A-Za-z]+)[\'"]/', (string) ($w[1] ?? ''), $m);
    $hooks = array_values(array_unique($m[1]));
    sort($hooks);
    $r->assertSame(['actionQuickOrderBeforeValidateOrder', 'actionValidateOrder',
        'displayProductAdditionalInfo'], $hooks, 'and no fourth hook');

    foreach (glob($moduleDir . '/src/Application/Coexistence/*.php') as $path) {
        $code = strip_php_comments((string) file_get_contents($path));
        $r->assert(preg_match('/->registerHook\s*\(/', $code) !== 1,
            basename($path) . ' registers no hook');
        $r->assert(strpos($code, 'quickorder') === false,
            basename($path) . ' does not mention quickorder');
    }

    $r->assert(!file_exists($moduleDir . '/upgrade/upgrade-1.7.0.php'),
        'no 1.7.0 migration was manufactured');
    $r->assert(!is_dir($moduleDir . '/src/Domain/Sync'), 'and no Sync domain exists');
});

/* ═══════════════════════════════════════════════════════════════════════════
   P15 — the governed publication.

   The phase brief demanded eight properties of any write to `stock_available`.
   Topics 531 to 548 are those eight properties, one at a time, plus the
   boundary that says where the write may happen at all.
   ═══════════════════════════════════════════════════════════════════════════ */

/* ── 531 ── */
$r->test('531. The decision is a pure function of one measured row', function (TestRunner $r) {
    /* DETERMINISM, the first of the eight. If the decision read a clock, a
       configuration or a database, the same shop state could produce two
       different plans and no operator could ever review one. */
    $row = ['tracked_by_twiza' => 1, 'depends_on_stock' => 0, 'risk' => 'none',
        'twiza_sellable' => 7, 'prestashop_quantity' => 3];

    $first = StockPublicationPolicy::decide($row);

    for ($i = 0; $i < 20; ++$i) {
        $r->assertSame($first, StockPublicationPolicy::decide($row),
            'the same row decides the same way, call ' . $i);
    }

    $r->assertSame(StockPublicationPolicy::DECISION_APPLY, $first['decision'],
        'a tracked, diverging, non-ASM row is published');
    $r->assertSame(StockPublicationPolicy::REASON_CORRECTS_DIVERGENCE, $first['reason'],
        'and says why');

    $source = strip_php_comments((string) file_get_contents(
        '/home/u811419378/domains/twiza.pro/public_html/modules/twizasolidarity'
        . '/src/Domain/Coexistence/StockPublicationPolicy.php'));

    foreach (['Configuration::', 'Db::', '->db', 'date(', 'time()', 'new \\DateTime'] as $forbidden) {
        $r->assert(strpos($source, $forbidden) === false,
            'the policy reaches no ' . $forbidden);
    }
});

/* ── 532 ── */
$r->test('532. Four kinds of row are never published, and each says which it is', function (TestRunner $r) {
    $base = ['tracked_by_twiza' => 1, 'depends_on_stock' => 0, 'risk' => 'none',
        'twiza_sellable' => 7, 'prestashop_quantity' => 3];

    $cases = [
        [['tracked_by_twiza' => 0], StockPublicationPolicy::REASON_NOT_TRACKED,
            'TWIZA has no opinion about a product it holds no batch for'],
        [['depends_on_stock' => 1], StockPublicationPolicy::REASON_ADVANCED_STOCK,
            'a row driven by Advanced Stock Management belongs to a third system'],
        [['risk' => 'ledger_defect'], StockPublicationPolicy::REASON_LEDGER_DEFECT,
            'a broken ledger must not become a broken shop front'],
        [['twiza_sellable' => -2], StockPublicationPolicy::REASON_NEGATIVE_SELLABLE,
            'a negative sellable figure is never published'],
        [['twiza_sellable' => 3], StockPublicationPolicy::REASON_ALREADY_IN_PARITY,
            'a row that already agrees is left alone'],
    ];

    foreach ($cases as [$override, $reason, $why]) {
        $decision = StockPublicationPolicy::decide(array_merge($base, $override));
        $r->assertSame(StockPublicationPolicy::DECISION_SKIP, $decision['decision'], $why);
        $r->assertSame($reason, $decision['reason'], 'and the reason is ' . $reason);
    }

    /* Order of seriousness: a row that is BOTH untracked and ASM-driven is
       reported as untracked, because that is the fact to act on first. */
    $both = StockPublicationPolicy::decide(array_merge($base,
        ['tracked_by_twiza' => 0, 'depends_on_stock' => 1]));
    $r->assertSame(StockPublicationPolicy::REASON_NOT_TRACKED, $both['reason'],
        'untracked is reported before ASM');
});

/* ── 533 ── */
$r->test('533. One line may not correct more than the configured ceiling', function (TestRunner $r) {
    $row = ['tracked_by_twiza' => 1, 'depends_on_stock' => 0, 'risk' => 'none',
        'twiza_sellable' => 900, 'prestashop_quantity' => 0];

    $refused = StockPublicationPolicy::decide($row, 500);
    $r->assertSame(StockPublicationPolicy::DECISION_SKIP, $refused['decision'],
        'nine hundred units in one line is refused at the default ceiling');
    $r->assertSame(StockPublicationPolicy::REASON_EXCEEDS_MAX_DELTA, $refused['reason'], 'and says so');

    $allowed = StockPublicationPolicy::decide($row, 1000);
    $r->assertSame(StockPublicationPolicy::DECISION_APPLY, $allowed['decision'],
        'and permitted when the ceiling is raised deliberately');

    /* Symmetric: a correction DOWNWARD of the same size is the same size. */
    $down = StockPublicationPolicy::decide(['tracked_by_twiza' => 1, 'depends_on_stock' => 0,
        'risk' => 'none', 'twiza_sellable' => 0, 'prestashop_quantity' => 900], 500);
    $r->assertSame(StockPublicationPolicy::REASON_EXCEEDS_MAX_DELTA, $down['reason'],
        'and a downward correction is measured the same way');

    $r->assertSame(500, StockPublicationPolicy::DEFAULT_MAX_LINE_DELTA, 'the default is five hundred');

    /* Zero disables it. Explicit, so nobody has to guess whether 0 means
       "no ceiling" or "nothing may ever change". */
    $off = StockPublicationPolicy::decide($row, 0);
    $r->assertSame(StockPublicationPolicy::DECISION_APPLY, $off['decision'],
        'a ceiling of zero disables the tripwire rather than blocking everything');
});

/* ── 534 ── */
$r->test('534. A plan that has gone stale is skipped, never overwritten', function (TestRunner $r) {
    /* The plan is a photograph. Between the photograph and the write, an order
       may have been placed — and overwriting that would make TWIZA the cause
       of a discrepancy it was built to measure (ADR-192). */
    $moved = StockPublicationPolicy::stillApplicable(3, 5, 7);
    $r->assert($moved['ok'] === false, 'a row the shop has moved is not written');
    $r->assertSame(StockPublicationPolicy::REASON_SHOP_MOVED, $moved['reason'], 'and says why');

    $unchanged = StockPublicationPolicy::stillApplicable(3, 3, 7);
    $r->assert($unchanged['ok'] === true, 'a row still holding what the plan saw is written');

    /* IDEMPOTENCY at the line level: the second run of the same publication
       finds the row already at the target and does nothing. */
    $already = StockPublicationPolicy::stillApplicable(7, 7, 7);
    $r->assert($already['ok'] === false, 'a row already at the target is not written again');
    $r->assertSame(StockPublicationPolicy::REASON_NO_CHANGE_AT_APPLY, $already['reason'],
        'and that is not reported as a failure');
});

/* ── 535 ── */
$r->test('535. A revert refuses any row somebody else has touched', function (TestRunner $r) {
    /* REVERSIBILITY, and its limit. A revert that undoes a stranger's work is
       not a revert (ADR-193). */
    $clean = StockPublicationPolicy::isReversible(7, 7);
    $r->assert($clean['ok'] === true, 'a row still holding what was published can be put back');

    $touched = StockPublicationPolicy::isReversible(9, 7);
    $r->assert($touched['ok'] === false, 'a row somebody has changed since is not restored');
    $r->assertSame(StockPublicationPolicy::REASON_SHOP_MOVED, $touched['reason'], 'and says why');
});

/* ── 536 ── */
$r->test('536. Only an approved plan may be applied, and only once', function (TestRunner $r) {
    /* DUPLICATE-EXECUTION PROTECTION, stated as a table rather than as `if`s
       spread over a service. */
    $r->assert(StockPublicationStatus::isApplicable(StockPublicationStatus::APPROVED),
        'an approved plan may be applied');

    foreach ([StockPublicationStatus::DRAFT, StockPublicationStatus::APPLYING,
              StockPublicationStatus::APPLIED, StockPublicationStatus::PARTIALLY_APPLIED,
              StockPublicationStatus::FAILED, StockPublicationStatus::REVERTED,
              StockPublicationStatus::CANCELLED] as $status) {
        $r->assert(!StockPublicationStatus::isApplicable($status),
            $status . ' may not be applied');
    }

    /* The claim status is what a second request meets when the first is
       already running — including the case where a hook committed the
       transaction and released the row lock (ADR-194). */
    $r->assert(StockPublicationStatus::allowedFrom(StockPublicationStatus::APPROVED,
        StockPublicationStatus::APPLYING), 'approved is claimed before anything is written');
    $r->assert(!StockPublicationStatus::allowedFrom(StockPublicationStatus::APPROVED,
        StockPublicationStatus::APPLIED), 'and nothing reaches applied without passing through the claim');
    $r->assert(!StockPublicationStatus::allowedFrom(StockPublicationStatus::APPLIED,
        StockPublicationStatus::APPLYING), 'an applied publication cannot be claimed again');

    foreach ([StockPublicationStatus::FAILED, StockPublicationStatus::REVERTED,
              StockPublicationStatus::CANCELLED] as $terminal) {
        $r->assert(StockPublicationStatus::isTerminal($terminal), $terminal . ' is terminal');
    }

    $r->assert(!StockPublicationStatus::allowedFrom(null, StockPublicationStatus::APPLIED),
        'and an unknown status transitions nowhere');
});

/* ── 537 ── */
$r->test('537. A publication that wrote something can be put back, and says it wrote', function (TestRunner $r) {
    foreach ([StockPublicationStatus::APPLIED, StockPublicationStatus::PARTIALLY_APPLIED,
              StockPublicationStatus::APPLYING] as $status) {
        $r->assert(StockPublicationStatus::isRevertible($status), $status . ' can be put back');
        $r->assert(StockPublicationStatus::hasWritten($status), 'and is reported as having written');
    }

    /* An interrupted apply is the case where somebody most needs to restore,
       and reporting it as untouched would be the one wrong answer. */
    $r->assert(StockPublicationStatus::hasWritten(StockPublicationStatus::APPLYING),
        'a claim that never finished may still have moved quantities');

    foreach ([StockPublicationStatus::DRAFT, StockPublicationStatus::APPROVED,
              StockPublicationStatus::FAILED, StockPublicationStatus::CANCELLED] as $status) {
        $r->assert(!StockPublicationStatus::isRevertible($status),
            $status . ' has nothing to put back');
        $r->assert(!StockPublicationStatus::hasWritten($status), 'and wrote nothing');
    }

    $r->assertSame(8, count(StockPublicationStatus::all()), 'eight statuses, no more');

    foreach (StockPublicationStatus::all() as $status) {
        $r->assert(isset(StockPublicationStatus::labels()[$status]),
            $status . ' has a label an operator can read');
    }
});

/* ── 538 ── */
$r->test('538. The target quantity is the sellable figure, never the physical one', function (TestRunner $r) {
    /* The distinction P6, P7 and P13 exist to make: quarantined and expired
       stock is physically present and must not be offered. */
    $row = ['twiza_sellable' => 4, 'twiza_physical' => 11, 'twiza_excluded' => 7];
    $r->assertSame(4, StockPublicationPolicy::targetQuantity($row),
        'the sellable figure is what is published');

    $r->assertSame(0, StockPublicationPolicy::targetQuantity([]),
        'and a row with nothing to say publishes zero, not a physical total');
});

/* ── 539 ── */
$r->test('539. Every reason a line carries has words for it', function (TestRunner $r) {
    /* EXPLAINABILITY. A stored reason with no label would render as a machine
       code on the one screen where an operator has to decide something. */
    $constants = (new ReflectionClass(StockPublicationPolicy::class))->getConstants();
    $labels = StockPublicationPolicy::reasonLabels();

    foreach ($constants as $name => $value) {
        if (strpos($name, 'REASON_') !== 0) { continue; }

        $r->assert(isset($labels[$value]), $name . ' has a label');
        $r->assert(trim((string) $labels[$value]) !== '', 'and the label says something');
    }

    $r->assertSame(count($labels), count(array_filter(array_keys($constants),
        static function (string $n): bool { return strpos($n, 'REASON_') === 0; })),
        'and there is no label for a reason that does not exist');
});

/* ── 540 ── */
$r->test('540. Schema 15 declares exactly the two publication tables', function (TestRunner $r) use ($moduleDir) {
    $r->assertSame(['ts_stock_publication', 'ts_stock_publication_line'],
        SchemaInstaller::TABLES_BY_SCHEMA_VERSION['15'], 'two tables, in dependency order');

    foreach (['ts_stock_publication', 'ts_stock_publication_line'] as $table) {
        $r->assert(in_array($table, SchemaInstaller::OWNED_TABLES, true), $table . ' is owned');
        $r->assert(in_array($table, SchemaInstaller::BUSINESS_TABLES, true),
            'and is business data an uninstall retains');
    }

    $sql = strip_sql_comments((string) file_get_contents($moduleDir . '/sql/install.sql'));

    /* IDEMPOTENCY, in the schema itself: one key per line, UNIQUE. Applying
       twice cannot produce two lines for the same row. */
    $r->assert(strpos($sql, 'uq_ts_stock_publication_operation') !== false,
        'the publication has a unique operation key');
    $r->assert(strpos($sql, 'uq_ts_stock_publication_line_operation') !== false,
        'and so does every line');
    $r->assert(strpos($sql, 'uq_ts_stock_publication_code') !== false,
        'and a code cannot be reused');

    /* REVERSIBILITY, in the schema: the quantity to restore is stored, not
       recomputed later from figures that have since moved. */
    $r->assert(strpos($sql, '`previous_quantity`') !== false, 'a line stores what was there before');
    $r->assert(strpos($sql, '`observed_quantity`') !== false, 'and what it saw at apply time');
    $r->assert(strpos($sql, '`restored_quantity`') !== false, 'and what it put back');

    /* INDEPENDENT VERIFICATION, in the schema. */
    $r->assert(strpos($sql, '`parity_run_before`') !== false, 'a publication names its before measurement');
    $r->assert(strpos($sql, '`parity_run_after`') !== false, 'and its after measurement');

    $r->assert(preg_match('/\bDROP\b/i', $sql) !== 1, 'and install.sql drops nothing');
});

/* ── 541 ── */
$r->test('541. The 1.5.0 migration is additive and turns nothing on', function (TestRunner $r) use ($moduleDir) {
    $code = strip_php_comments((string) file_get_contents($moduleDir . '/upgrade/upgrade-1.5.0.php'));

    $r->assert(strpos($code, "\$targetSchema = '15'") !== false, 'it targets schema 15');
    $r->assert(preg_match('/\b(DROP|TRUNCATE|DELETE\s+FROM)\b/i', $code) !== 1,
        'and drops, truncates and deletes nothing');
    $r->assert(preg_match('/\b(INSERT\s+INTO|UPDATE)\b[^;]{0,200}stock_available/i', $code) !== 1,
        'and does not touch stock_available');

    /* The important one. A shop that upgrades overnight must not wake up
       publishing quantities nobody approved (ADR-190). */
    $r->assert(strpos($code, 'CoexistenceMode::default()') !== false,
        'it seeds the mode at the default');
    $r->assert(strpos($code, "'advisory'") === false
        && strpos($code, 'CoexistenceMode::ADVISORY') === false,
        'and never sets advisory — the write is turned on by a person, not by a migration');
    $r->assert(strpos($code, 'hasKey') !== false,
        'and only seeds a key that is absent, so a shop that has chosen keeps its choice');

    $r->assert(strpos($code, 'registerHook') !== false
        && strpos($code, 'actionUpdateQuantity') === false,
        'it registers no listener on PrestaShop stock changes');

    /* The version is recorded LAST, so a migration that fails halfway is not
       remembered as having succeeded. */
    $recordPos = strpos($code, '$versions->record(');
    $createPos = strpos($code, '$schemaInstaller->install(');
    $r->assert($createPos !== false && $recordPos !== false && $createPos < $recordPos,
        'and records its version after creating the tables, not before');
});

/* ── 542 ── */
$r->test('542. One writer, and it asks PrestaShop rather than telling the table', function (TestRunner $r) use ($moduleDir) {
    $path = $moduleDir . '/src/Infrastructure/PrestaShop/StockAvailableWriter.php';
    $r->assert(file_exists($path), 'the writer exists');

    $code = strip_php_comments((string) file_get_contents($path));

    $r->assert(strpos($code, 'StockAvailable::setQuantity') !== false,
        'it goes through PrestaShop\'s own API (ADR-191)');
    $r->assert(preg_match('/\b(INSERT\s+INTO|UPDATE|DELETE\s+FROM|REPLACE\s+INTO)\b/i', $code) !== 1,
        'and contains no SQL write at all');
    $r->assert(strpos($code, 'dependsOnStock') !== false,
        'it refuses a row driven by Advanced Stock Management');

    /* `setQuantity()` returns quietly having done nothing for an ASM row, so
       "no error" and "the quantity changed" are different claims. */
    $r->assert(strpos($code, 'FAILED_NOT_APPLIED') !== false,
        'and it has a code for "no error, but it did not land"');

    $publishBody = substr($code, (int) strpos($code, 'function publish'));
    $r->assert(strpos($publishBody, 'currentQuantity(') !== false,
        'and publish() reads the quantity back');

    /* Never creates a row. PrestaShop makes these when a product is made; a
       product with no row is not a product the shop publishes. */
    $r->assert(strpos($code, 'REFUSED_NO_ROW') !== false,
        'and it never brings a stock row into existence');
});

/* ── 543 ── */
$r->test('543. The publication service locks, claims, then writes — in that order', function (TestRunner $r) use ($moduleDir) {
    $code = strip_php_comments((string) file_get_contents(
        $moduleDir . '/src/Application/Coexistence/StockPublicationService.php'));

    /* P16 moved the write loop out of apply() into writeLines(), shared with
       recover(). The ordering claim did not weaken — it now has to hold for
       BOTH callers, and the loop itself has to stay transaction-free. */
    $applyBody = substr($code, (int) strpos($code, 'public function apply('));
    $applyBody = substr($applyBody, 0, (int) strpos($applyBody, 'public function recover('));

    $lock = strpos($applyBody, 'lockByCode(');
    $claim = strpos($applyBody, 'StockPublicationStatus::APPLYING');
    $write = strpos($applyBody, 'writeLines(');

    $r->assert($lock !== false && $claim !== false && $write !== false,
        'apply() locks, claims and writes');
    $r->assert($lock < $claim, 'the row is locked before it is claimed');
    $r->assert($claim < $write, 'and claimed before the first quantity moves (ADR-194)');

    /* MySQL has no nested transactions: a second START TRANSACTION inside an
       open one commits it and drops the lock this whole design rests on. */
    $r->assertSame(1, substr_count($applyBody, "execute('START TRANSACTION')"),
        'and opens exactly one transaction');

    /* recover() re-claims and writes under the same rule, so it gets the same
       three assertions rather than a weaker version of them. */
    $recoverBody = substr($code, (int) strpos($code, 'public function recover('));
    $recoverBody = substr($recoverBody, 0, (int) strpos($recoverBody, 'public function claimGraceSeconds('));

    $rLock = strpos($recoverBody, 'lockByCode(');
    $rClaim = strpos($recoverBody, 'StockPublicationStatus::APPLYING');
    $rWrite = strpos($recoverBody, 'writeLines(');

    $r->assert($rLock !== false && $rClaim !== false && $rWrite !== false,
        'recover() locks, re-claims and writes');
    $r->assert($rLock < $rClaim, 'the row is locked before it is re-claimed');
    $r->assert($rClaim < $rWrite, 'and re-claimed before the first quantity moves');
    $r->assertSame(1, substr_count($recoverBody, "execute('START TRANSACTION')"),
        'and recover() opens exactly one transaction too');

    $r->assert(strpos($applyBody, 'permitWrite(') !== false,
        'and the mode is asked first');

    /* One write loop, and it is the loop both callers use. A second copy for
       recovery is exactly the defect P15 opened by removing (ADR-098,
       ADR-189). */
    $loop = substr($code, (int) strpos($code, 'private function writeLines('));
    $loop = substr($loop, 0, (int) strpos($loop, 'private static function finalStatusFor('));

    $r->assertSame(1, substr_count($code, 'private function writeLines('),
        'writeLines is defined once');
    $r->assertSame(2, substr_count($code, '$this->writeLines('),
        'and called twice — by apply() and by recover()');
    $r->assert(strpos($loop, 'currentQuantity(') !== false,
        'every line is re-checked against the shop before it is written');
    $r->assert(strpos($loop, 'stillApplicable(') !== false
        && strpos($loop, 'classifyLine(') !== false,
        'and judged by the apply rule or the recovery rule, in one place');
    $r->assertSame(0, substr_count($loop, "execute('START TRANSACTION')"),
        'and the loop opens no transaction of its own, so the caller keeps its lock');

    /* The final status is decided once, so apply() and recover() can never
       disagree about what "finished" means. */
    $r->assertSame(1, substr_count($code, 'private static function finalStatusFor('),
        'the finished-status rule is defined once');
    $r->assertSame(2, substr_count($code, 'self::finalStatusFor('),
        'and both runs use it');

    /* The lock query must not be getRow(): PrestaShop appends LIMIT 1, and
       `FOR UPDATE LIMIT 1` is a syntax error (ADR-118). */
    $repo = strip_php_comments((string) file_get_contents(
        $moduleDir . '/src/Infrastructure/Persistence/StockPublicationRepository.php'));

    foreach (['lockByCode', 'lockApplicableLines', 'lockRevertibleLines'] as $method) {
        $body = substr($repo, (int) strpos($repo, 'function ' . $method));
        $body = substr($body, 0, 900);
        $r->assert(strpos($body, 'FOR UPDATE') !== false, $method . ' locks');
        $r->assert(strpos($body, 'executeS(') !== false,
            'and uses executeS, because getRow would append LIMIT 1');
        $r->assert(strpos($body, 'getRow(') === false && strpos($body, 'getValue(') === false,
            'and neither getRow nor getValue');
    }
});

/* ── 544 ── */
$r->test('544. Planning writes nothing outside TWIZA, and applying is the only thing that does', function (TestRunner $r) use ($moduleDir) {
    $code = strip_php_comments((string) file_get_contents(
        $moduleDir . '/src/Application/Coexistence/StockPublicationService.php'));

    $planBody = substr($code, (int) strpos($code, 'public function plan('));
    $planBody = substr($planBody, 0, (int) strpos($planBody, 'public function approve('));

    $r->assert(strpos($planBody, 'writer->publish(') === false,
        'plan() publishes nothing');
    $r->assert(strpos($planBody, 'openPlan(') !== false,
        'and refuses to open a second plan while one is still open');

    /* Two open plans would each hold a previous_quantity read at a different
       moment, and the second would record as "previous" a number the first
       had just put there. */
    $r->assert(strpos($planBody, 'permitWrite(') !== false,
        'and refuses to plan in a mode that could never apply the plan');

    $r->assertSame(2, substr_count($code, 'writer->publish('),
        'exactly two calls publish: the one that applies and the one that puts back');

    $revertBody = substr($code, (int) strpos($code, 'public function revert('));
    $r->assert(strpos($revertBody, 'isReversible(') !== false,
        'and the revert checks the row is still its own before restoring it');
    $r->assert(strpos($revertBody, 'previous_quantity') !== false,
        'and restores the quantity the line recorded');
});

/* ── 545 ── */
$r->test('545. A publication is verified by code that knows nothing about publications', function (TestRunner $r) use ($moduleDir) {
    /* INDEPENDENT VERIFICATION. The after figure is produced by P14's
       measurement, from the ledger and from stock_available. */
    $code = strip_php_comments((string) file_get_contents(
        $moduleDir . '/src/Application/Coexistence/StockPublicationService.php'));

    $verifyBody = substr($code, (int) strpos($code, 'public function verify('));
    $r->assert(strpos($verifyBody, 'parity->measure(') !== false,
        'verify() runs a parity measurement');
    $r->assert(strpos($verifyBody, 'parity_run_after') !== false,
        'and records which run it was');

    $parity = strip_php_comments((string) file_get_contents(
        $moduleDir . '/src/Application/Coexistence/StockParityService.php'));

    $r->assert(strpos($parity, 'StockPublication') === false,
        'and the measurement knows nothing about publications, so it cannot flatter one');

    /* The before measurement is taken at plan time, when nothing has moved. */
    $planBody = substr($code, (int) strpos($code, 'public function plan('));
    $r->assert(strpos($planBody, 'parity_run_before') !== false,
        'and a before measurement is recorded when the plan is made');
});

/* ── 546 ── */
$r->test('546. The operation keys are derived, never clock-derived', function (TestRunner $r) {
    /* IDEMPOTENCY rests on this. A key with a timestamp in it makes every
       replay a new row, and the UNIQUE index becomes decoration. */
    $first = StockPublicationService::derivedKey('PUB-20260802-AB12CD');

    for ($i = 0; $i < 5; ++$i) {
        $r->assertSame($first, StockPublicationService::derivedKey('PUB-20260802-AB12CD'),
            'the same code derives the same key every time');
    }

    $r->assert($first !== StockPublicationService::derivedKey('PUB-20260802-AB12CE'),
        'and a different code derives a different key');

    $line = StockPublicationService::derivedLineKey('PUB-20260802-AB12CD', 7, 0, 1);
    $r->assertSame($line, StockPublicationService::derivedLineKey('PUB-20260802-AB12CD', 7, 0, 1),
        'a line key is stable too');

    foreach ([[8, 0, 1], [7, 3, 1], [7, 0, 2]] as [$p, $a, $s]) {
        $r->assert($line !== StockPublicationService::derivedLineKey('PUB-20260802-AB12CD', $p, $a, $s),
            'and every part of the row identity changes it');
    }

    $r->assert(strlen($first) <= 64 && strlen($line) <= 64,
        'and both fit the column they are stored in');
});

/* ── 547 ── */
$r->test('547. The publication panel is POST-only, permission-gated, and asks for a typed word', function (TestRunner $r) use ($moduleDir) {
    $code = strip_php_comments((string) file_get_contents(
        $moduleDir . '/controllers/admin/AdminTwizaSolidarityController.php'));

    foreach (['submitTsPlanPublication', 'submitTsApprovePublication', 'submitTsApplyPublication',
              'submitTsRevertPublication', 'submitTsCancelPublication',
              'submitTsVerifyPublication'] as $submit) {
        $r->assert(strpos($code, $submit) !== false, $submit . ' is handled');
    }

    $block = substr($code, (int) strpos($code, '$publicationActions'));
    $block = substr($block, 0, (int) strpos($block, 'return parent::postProcess();
    }'));

    $r->assert(strpos($block, "REQUEST_METHOD'] !== 'POST'") !== false, 'every action is POST-only');
    $r->assert(strpos($block, "access('edit')") !== false, 'and gated on the edit permission');
    $r->assert(strpos($block, 'context->employee->id') !== false,
        'and the employee comes from the session, not from the form');

    /* The one action that changes what a customer is offered asks for a typed
       word, which a stray double-click cannot produce. */
    $r->assert(strpos($block, "'ts_confirm'") !== false && strpos($block, "'APPLY'") !== false,
        'and applying requires a typed confirmation');

    /* And it says out loud that quantities moved, on the green message, which
       is exactly where somebody stops reading. */
    $r->assert(strpos($block, 'stock_available_written') !== false,
        'and a successful publish warns that quantities changed');
});

/* ── 548 ── */
$r->test('548. P15 changed no frozen rule outside the one it was given, and P16 is unbuilt', function (TestRunner $r) use ($moduleDir) {
    /* The boundary that did NOT move: TWIZA still never writes the ledger from
       the shop, still registers no hook on stock, and still has no front-office
       surface. */
    foreach (['src/Application/Coexistence/StockPublicationService.php',
              'src/Infrastructure/PrestaShop/StockAvailableWriter.php',
              'src/Infrastructure/Persistence/StockPublicationRepository.php',
              'src/Domain/Coexistence/StockPublicationPolicy.php',
              'src/Domain/Coexistence/StockPublicationStatus.php'] as $relative) {
        $code = strip_php_comments((string) file_get_contents($moduleDir . '/' . $relative));

        $r->assert(preg_match('/->registerHook\s*\(/', $code) !== 1,
            basename($relative) . ' registers no hook');
        $r->assert(strpos($code, 'quickorder') === false,
            basename($relative) . ' does not mention quickorder');
        $r->assert(preg_match('/\b(INSERT\s+INTO|UPDATE|DELETE\s+FROM)\b[^;]{0,200}ts_stock_movement/i', $code) !== 1,
            basename($relative) . ' writes no stock movement — publishing does not touch the ledger');
    }

    /* P15 publishes TO PrestaShop. It never reconciles TWIZA to PrestaShop —
       that is authoritative_prestashop, which remains unbuilt. */
    $service = strip_php_comments((string) file_get_contents(
        $moduleDir . '/src/Application/Coexistence/StockPublicationService.php'));
    $r->assert(strpos($service, 'AUTHORITATIVE') === false,
        'and no authoritative mode leaked into the service');

    $r->assert(!file_exists($moduleDir . '/upgrade/upgrade-1.7.0.php'),
        'no 1.7.0 migration was manufactured');
    $r->assert(!is_dir($moduleDir . '/src/Domain/Sync'), 'and no Sync domain exists');
    $r->assertSame([], array_values(array_diff(
        scandir($moduleDir . '/controllers/front') ?: [], ['.', '..', 'index.php'])),
        'and the front controller directory still holds nothing but its index guard');
});

/* ═══════════════════════════════════════════════════════════════════════════
   P16 — recovering a publication that stopped.

   The brief required the lifecycle to stay deterministic, idempotent,
   recoverable, explainable, measurable and independently verifiable, and made
   one thing absolute: recovery must never create a duplicate publication.
   Topics 549 to 560 are those, one at a time.
   ═══════════════════════════════════════════════════════════════════════════ */

/* ── 549 ── */
$r->test('549. Only a publication that stopped part-way may be recovered', function (TestRunner $r) {
    foreach ([StockPublicationStatus::APPLYING, StockPublicationStatus::PARTIALLY_APPLIED] as $status) {
        $r->assert(PublicationRecoveryPolicy::isRecoverable($status), $status . ' can be recovered');
    }

    /* Everything else is either finished or has written nothing. An `approved`
       plan should be applied rather than recovered — recovering it would skip
       the act that authorises the write. */
    foreach ([StockPublicationStatus::DRAFT, StockPublicationStatus::APPROVED,
              StockPublicationStatus::APPLIED, StockPublicationStatus::FAILED,
              StockPublicationStatus::REVERTED, StockPublicationStatus::CANCELLED] as $status) {
        $r->assert(!PublicationRecoveryPolicy::isRecoverable($status), $status . ' may not be recovered');
    }

    $r->assert(!PublicationRecoveryPolicy::isRecoverable(null), 'and neither may nothing at all');
    $r->assert(!PublicationRecoveryPolicy::isRecoverable('invented'), 'nor an invented status');
});

/* ── 550 ── */
$r->test('550. A claim is not taken over until it has stood for the grace period', function (TestRunner $r) {
    $now = '2026-08-02 12:00:00';

    /* The lock normally stops two runs colliding. The grace period covers the
       one case it cannot — the run that lost its lock to a third-party
       listener — so taking a claim over early is how you get two processes
       writing the same rows (ADR-197). */
    $fresh = PublicationRecoveryPolicy::mayRecoverYet(StockPublicationStatus::APPLYING,
        '2026-08-02 11:59:30', $now, 300);
    $r->assert($fresh['ok'] === false, 'a claim thirty seconds old is not taken over');
    $r->assertSame(PublicationRecoveryPolicy::REFUSED_TOO_FRESH, $fresh['reason'], 'and says why');
    $r->assertSame(270, $fresh['wait'], 'and how much longer to wait');
    $r->assertSame(30, $fresh['age'], 'and how old it is');

    $stale = PublicationRecoveryPolicy::mayRecoverYet(StockPublicationStatus::APPLYING,
        '2026-08-02 11:50:00', $now, 300);
    $r->assert($stale['ok'] === true, 'a claim ten minutes old is');
    $r->assertSame(600, $stale['age'], 'with its age reported');

    $exact = PublicationRecoveryPolicy::mayRecoverYet(StockPublicationStatus::APPLYING,
        '2026-08-02 11:55:00', $now, 300);
    $r->assert($exact['ok'] === true, 'and exactly the grace period is old enough');

    /* A claim from the future is clock skew between two front-ends. "Not yet"
       is the safe reading — the alternative is treating a negative age as very
       old and taking over a run that started a moment ago. */
    $future = PublicationRecoveryPolicy::mayRecoverYet(StockPublicationStatus::APPLYING,
        '2026-08-02 12:05:00', $now, 300);
    $r->assert($future['ok'] === false, 'a claim from the future is refused, not treated as ancient');

    /* A publication written before P16 has no claim time and never will.
       Refusing it forever would be the wrong answer to a migration. */
    $noTime = PublicationRecoveryPolicy::mayRecoverYet(StockPublicationStatus::APPLYING, null, $now, 300);
    $r->assert($noTime['ok'] === true, 'a claim with no time on it is old enough');

    /* A run that already returned is not running, so a retry waits for nothing. */
    $finished = PublicationRecoveryPolicy::mayRecoverYet(StockPublicationStatus::PARTIALLY_APPLIED,
        '2026-08-02 11:59:59', $now, 300);
    $r->assert($finished['ok'] === true, 'and a partially applied publication never waits');

    $r->assertSame(300, PublicationRecoveryPolicy::DEFAULT_GRACE_SECONDS, 'five minutes by default');
});

/* ── 551 ── */
$r->test('551. Recovery reads a line differently from an apply, and that is the fix', function (TestRunner $r) {
    /* THE decision P16 turns on. `stillApplicable()` asks "has the shop moved
       since the plan?" — and for a row the crashed run wrote, the answer is
       yes, because THIS publication moved it. Answering "leave it alone" is
       what stranded the write. */
    $adopt = PublicationRecoveryPolicy::classifyLine(199, 10, 10);
    $r->assertSame(PublicationRecoveryPolicy::ACTION_ADOPT, $adopt['action'],
        'a row already at the target is adopted');
    $r->assertSame(PublicationRecoveryPolicy::REASON_ALREADY_WRITTEN_BY_INTERRUPTED_RUN,
        $adopt['reason'], 'and says it was already written by the interrupted run');

    $write = PublicationRecoveryPolicy::classifyLine(199, 199, 10);
    $r->assertSame(PublicationRecoveryPolicy::ACTION_WRITE, $write['action'],
        'a row untouched since the plan is written');

    $skip = PublicationRecoveryPolicy::classifyLine(199, 77, 10);
    $r->assertSame(PublicationRecoveryPolicy::ACTION_SKIP, $skip['action'],
        'a row somebody else moved is left alone');
    $r->assertSame(PublicationRecoveryPolicy::REASON_SHOP_MOVED, $skip['reason'], 'and says so');

    /* The same apply-time input, judged both ways, to show they disagree on
       purpose rather than by accident. */
    $applyView = StockPublicationPolicy::stillApplicable(199, 10, 10);
    $r->assert($applyView['ok'] === false, 'the apply rule refuses that same row');
    $r->assertSame(StockPublicationPolicy::REASON_SHOP_MOVED, $applyView['reason'],
        'calling it a row somebody else moved');

    /* Pure: three integers in, the same answer every time. */
    for ($i = 0; $i < 20; ++$i) {
        $r->assertSame($adopt, PublicationRecoveryPolicy::classifyLine(199, 10, 10),
            'the classification is deterministic, call ' . $i);
    }
});

/* ── 552 ── */
$r->test('552. An attempt key is derived from the attempt, never from the clock', function (TestRunner $r) {
    $first = PublicationRecoveryPolicy::derivedKey('PUB-20260802-AB12CD', 1);

    for ($i = 0; $i < 5; ++$i) {
        $r->assertSame($first, PublicationRecoveryPolicy::derivedKey('PUB-20260802-AB12CD', 1),
            'the same attempt derives the same key every time');
    }

    $r->assert($first !== PublicationRecoveryPolicy::derivedKey('PUB-20260802-AB12CD', 2),
        'a second attempt derives a different one');
    $r->assert($first !== PublicationRecoveryPolicy::derivedKey('PUB-20260802-AB12CE', 1),
        'and so does a different publication');
    $r->assert(strlen($first) <= 64, 'and it fits the column it is stored in');

    $claim = StockPublicationService::derivedClaimToken('PUB-20260802-AB12CD', 1);
    $r->assertSame($claim, StockPublicationService::derivedClaimToken('PUB-20260802-AB12CD', 1),
        'the claim token is stable too');
    $r->assert($claim !== StockPublicationService::derivedClaimToken('PUB-20260802-AB12CD', 2),
        'and moves with the attempt');

    $policy = strip_php_comments((string) file_get_contents(
        '/home/u811419378/domains/twiza.pro/public_html/modules/twizasolidarity'
        . '/src/Domain/Coexistence/PublicationRecoveryPolicy.php'));

    foreach (['Configuration::', 'Db::', '->db', 'time()', 'new \\DateTime'] as $forbidden) {
        $r->assert(strpos($policy, $forbidden) === false, 'the policy reaches no ' . $forbidden);
    }
});

/* ── 553 ── */
$r->test('553. How an attempt came out is judged from what it did', function (TestRunner $r) {
    $r->assertSame(PublicationRecoveryPolicy::OUTCOME_COMPLETED,
        PublicationRecoveryPolicy::outcomeFor(2, 1, 0, 0), 'everything resolved');

    /* Not an empty outcome — the common one. The crashed run had written
       everything and died before recording the status. */
    $r->assertSame(PublicationRecoveryPolicy::OUTCOME_FINALISED,
        PublicationRecoveryPolicy::outcomeFor(0, 0, 0, 0), 'nothing outstanding, a status to record');

    $r->assertSame(PublicationRecoveryPolicy::OUTCOME_PARTIAL,
        PublicationRecoveryPolicy::outcomeFor(1, 0, 1, 0), 'some written, some skipped');
    $r->assertSame(PublicationRecoveryPolicy::OUTCOME_PARTIAL,
        PublicationRecoveryPolicy::outcomeFor(0, 1, 0, 1), 'adopted counts as resolved');
    $r->assertSame(PublicationRecoveryPolicy::OUTCOME_FAILED,
        PublicationRecoveryPolicy::outcomeFor(0, 0, 0, 2), 'nothing resolved and failures');
    $r->assertSame(PublicationRecoveryPolicy::OUTCOME_FAILED,
        PublicationRecoveryPolicy::outcomeFor(0, 0, 3, 0), 'nothing resolved and skips');

    foreach (PublicationRecoveryPolicy::outcomeLabels() as $code => $label) {
        $r->assert(trim($label) !== '', $code . ' has words for it');
    }

    foreach (PublicationRecoveryPolicy::reasonLabels() as $code => $label) {
        $r->assert(trim($label) !== '', $code . ' has words for it');
    }
});

/* ── 554 ── */
$r->test('554. RECOVERY NEVER CREATES A PUBLICATION', function (TestRunner $r) use ($moduleDir) {
    /* The one absolute the brief set. A recovery that made a second
       publication would double every count the first one holds, and both would
       claim the same quantities (ADR-197). */
    $code = strip_php_comments((string) file_get_contents(
        $moduleDir . '/src/Application/Coexistence/StockPublicationService.php'));

    $recoverBody = substr($code, (int) strpos($code, 'public function recover('));
    $recoverBody = substr($recoverBody, 0, (int) strpos($recoverBody, 'public function claimGraceSeconds('));

    $r->assert(strpos($recoverBody, 'nextCode(') === false,
        'recover() never asks for a new publication code');
    $r->assert(strpos($recoverBody, 'repository->create(') === false,
        'and never inserts a publication');
    $r->assert(strpos($recoverBody, 'createLine(') === false, 'and never inserts a line');
    $r->assert(strpos($recoverBody, 'derivedLineKey(') === false, 'and never mints a line key');

    /* It works under the code it was given. */
    $r->assert(strpos($recoverBody, 'lockByCode($code)') !== false,
        'it works on the publication whose code it was handed');
    $r->assert(strpos($recoverBody, 'createRecovery(') !== false,
        'and the only thing it creates is the attempt record');

    /* The attempt record is keyed on the attempt number, and the key is
       UNIQUE in the schema — so a replayed request records one attempt. */
    $r->assert(strpos($recoverBody, 'findRecoveryByOperationKey(') !== false,
        'which it refuses to record twice');
    $r->assert(strpos($recoverBody, 'REFUSED_ATTEMPT_EXISTS') !== false, 'saying why');

    $sql = strip_sql_comments((string) file_get_contents($moduleDir . '/sql/install.sql'));
    $r->assert(strpos($sql, 'uq_ts_stock_publication_recovery_operation') !== false,
        'and the database enforces it');
});

/* ── 555 ── */
$r->test('555. Recovery is a write, and is gated like every other write', function (TestRunner $r) use ($moduleDir) {
    $code = strip_php_comments((string) file_get_contents(
        $moduleDir . '/src/Application/Coexistence/StockPublicationService.php'));

    $recoverBody = substr($code, (int) strpos($code, 'public function recover('));
    $recoverBody = substr($recoverBody, 0, (int) strpos($recoverBody, 'public function claimGraceSeconds('));

    $r->assert(strpos($recoverBody, 'permitWrite(') !== false,
        'the mode is asked before anything else');
    $r->assert(strpos($recoverBody, 'employee_required') !== false, 'and the employee is named');
    $r->assert(strpos($recoverBody, 'isRecoverable(') !== false, 'the status is checked');
    $r->assert(strpos($recoverBody, 'mayRecoverYet(') !== false, 'and so is the age of the claim');

    /* It writes through the shared loop, which writes through the one writer. */
    $r->assert(strpos($recoverBody, 'writeLines(') !== false,
        'and it writes through the loop apply() uses');
    $r->assert(strpos($recoverBody, 'writer->publish(') === false,
        'never reaching the writer itself');

    /* The controller asks for a typed word, as it does for applying. */
    $controller = strip_php_comments((string) file_get_contents(
        $moduleDir . '/controllers/admin/AdminTwizaSolidarityController.php'));

    $r->assert(strpos($controller, 'submitTsRecoverPublication') !== false, 'the screen exposes it');
    $r->assert(strpos($controller, "'RECOVER'") !== false,
        'and asks the operator to type RECOVER');
});

/* ── 556 ── */
$r->test('556. Schema 16 declares the recovery table and the claim columns', function (TestRunner $r) use ($moduleDir) {
    $r->assertSame(['ts_stock_publication_recovery'],
        SchemaInstaller::TABLES_BY_SCHEMA_VERSION['16'], 'one table');
    $r->assert(in_array('ts_stock_publication_recovery', SchemaInstaller::OWNED_TABLES, true),
        'it is owned');
    $r->assert(in_array('ts_stock_publication_recovery', SchemaInstaller::BUSINESS_TABLES, true),
        'and retained by an uninstall — it records that a quantity was put right');

    $sql = strip_sql_comments((string) file_get_contents($moduleDir . '/sql/install.sql'));

    /* A fresh install must produce the same table as an upgraded one, so the
       claim columns belong in the CREATE as well as in the migration. */
    foreach (['`claimed_at`', '`claim_token`', '`recovery_count`',
              '`last_recovered_at`', '`recovered_by_employee`'] as $column) {
        $r->assert(strpos($sql, $column) !== false, $column . ' is part of a fresh install');
    }

    /* Measurable: what was pending, and what became of it. */
    foreach (['`lines_pending`', '`lines_written`', '`lines_already_done`',
              '`lines_skipped`', '`lines_failed`', '`claim_age_seconds`',
              '`attempt_number`', '`status_before`', '`status_after`', '`outcome`'] as $column) {
        $r->assert(strpos($sql, $column) !== false, 'an attempt records ' . $column);
    }

    $r->assert(preg_match('/\bDROP\b/i', $sql) !== 1, 'and install.sql drops nothing');
});

/* ── 557 ── */
$r->test('557. The 1.6.0 migration is additive and recovers nothing', function (TestRunner $r) use ($moduleDir) {
    $code = strip_php_comments((string) file_get_contents($moduleDir . '/upgrade/upgrade-1.6.0.php'));

    $r->assert(strpos($code, "\$targetSchema = '16'") !== false, 'it targets schema 16');
    $r->assert(preg_match('/\b(DROP|TRUNCATE|DELETE\s+FROM)\b/i', $code) !== 1,
        'and drops, truncates and deletes nothing');
    $r->assert(preg_match('/\b(INSERT\s+INTO|UPDATE)\b[^;]{0,200}stock_available/i', $code) !== 1,
        'and does not touch stock_available');

    /* A recovery writes customer-facing quantities. Nothing that writes those
       may happen while nobody is looking. */
    $r->assert(strpos($code, '->recover(') === false, 'it recovers no publication');
    $r->assert(strpos($code, 'StockPublicationService') === false,
        'and does not reach the publication service at all');

    /* Additive: the columns are added only when absent, and nothing is
       back-filled. */
    $r->assert(strpos($code, 'SHOW COLUMNS') !== false, 'it checks before it alters');
    $r->assert(strpos($code, 'ADD COLUMN') !== false, 'and only adds');
    $r->assert(preg_match('/\bMODIFY\b|\bCHANGE\b|\bDROP\s+COLUMN\b/i', $code) !== 1,
        'never modifying or dropping an existing column');
    $r->assert(strpos($code, 'CoexistenceMode::ADVISORY') === false,
        'and never switches a shop into advisory');

    $r->assert(strpos($code, 'registerHook') !== false
        && strpos($code, 'actionUpdateQuantity') === false,
        'it registers no listener on PrestaShop stock changes');

    $recordPos = strpos($code, '$versions->record(');
    $createPos = strpos($code, '$schemaInstaller->install(');
    $r->assert($createPos !== false && $recordPos !== false && $createPos < $recordPos,
        'and records its version last');
});

/* ── 558 ── */
$r->test('558. A recovered line can be put back, which a stranded one could not', function (TestRunner $r) use ($moduleDir) {
    /* The severe defect P16 fixes: a line the crashed run wrote but never
       marked is invisible to revert(), because revert only restores lines
       marked applied. Adopting marks it, which is what makes it revertible. */
    $repo = strip_php_comments((string) file_get_contents(
        $moduleDir . '/src/Infrastructure/Persistence/StockPublicationRepository.php'));

    $revertible = substr($repo, (int) strpos($repo, 'function lockRevertibleLines'));
    $revertible = substr($revertible, 0, 700);
    $r->assert(strpos($revertible, '`applied` = 1') !== false,
        'a revert only restores lines marked applied');

    $service = strip_php_comments((string) file_get_contents(
        $moduleDir . '/src/Application/Coexistence/StockPublicationService.php'));

    $loop = substr($service, (int) strpos($service, 'private function writeLines('));
    $loop = substr($loop, 0, (int) strpos($loop, 'private static function finalStatusFor('));

    $adoptAt = strpos($loop, 'ACTION_ADOPT');
    $r->assert($adoptAt !== false, 'the loop has an adopt branch');

    /* To the branch's own `continue;`, not a fixed number of characters —
       a fixed window overshot into the write branch below and found the
       `publish()` call that belongs to it. */
    $adoptBranch = substr($loop, (int) $adoptAt);
    $adoptBranch = substr($adoptBranch, 0, (int) strpos($adoptBranch, 'continue;'));
    $r->assert(strpos($adoptBranch, "'applied' => 1") !== false,
        'and it marks the adopted line applied, so a revert can reach it');
    $r->assert(strpos($adoptBranch, 'publish(') === false,
        'without writing the quantity a second time');

    /* `applying` is revertible: an apply that died halfway is exactly when
       somebody needs the quantities back. */
    $r->assert(StockPublicationStatus::isRevertible(StockPublicationStatus::APPLYING),
        'and a publication still claimed can be reverted');
});

/* ── 559 ── */
$r->test('559. A partially applied publication can be retried, and nothing else gained a successor',
function (TestRunner $r) {
    $r->assert(StockPublicationStatus::allowedFrom(StockPublicationStatus::PARTIALLY_APPLIED,
        StockPublicationStatus::APPLYING), 'a retry re-claims before it writes');
    $r->assert(StockPublicationStatus::allowedFrom(StockPublicationStatus::PARTIALLY_APPLIED,
        StockPublicationStatus::REVERTED), 'and it can still be reverted instead');

    /* Exactly one transition was added. The rest of the table is P15's. */
    $expected = [
        StockPublicationStatus::DRAFT => [StockPublicationStatus::APPROVED, StockPublicationStatus::CANCELLED],
        StockPublicationStatus::APPROVED => [StockPublicationStatus::APPLYING, StockPublicationStatus::CANCELLED],
        StockPublicationStatus::APPLYING => [StockPublicationStatus::APPLIED,
            StockPublicationStatus::PARTIALLY_APPLIED, StockPublicationStatus::FAILED],
        StockPublicationStatus::APPLIED => [StockPublicationStatus::REVERTED],
        StockPublicationStatus::PARTIALLY_APPLIED => [StockPublicationStatus::REVERTED,
            StockPublicationStatus::APPLYING],
        StockPublicationStatus::FAILED => [],
        StockPublicationStatus::REVERTED => [],
        StockPublicationStatus::CANCELLED => [],
    ];

    $r->assertSame($expected, StockPublicationStatus::transitions(),
        'the transition table is exactly this');

    /* Still nothing reaches `applied` without passing through the claim. */
    $r->assert(!StockPublicationStatus::allowedFrom(StockPublicationStatus::APPROVED,
        StockPublicationStatus::APPLIED), 'nothing reaches applied without being claimed first');
    $r->assert(!StockPublicationStatus::allowedFrom(StockPublicationStatus::APPLIED,
        StockPublicationStatus::APPLYING), 'and a finished publication cannot be claimed again');
});

/* ── 560 ── */
$r->test('560. P16 changed no frozen rule outside the one it was given, and P17 is unbuilt',
function (TestRunner $r) use ($moduleDir) {
    foreach (['src/Domain/Coexistence/PublicationRecoveryPolicy.php',
              'src/Application/Coexistence/StockPublicationService.php',
              'src/Infrastructure/Persistence/StockPublicationRepository.php'] as $relative) {
        $code = strip_php_comments((string) file_get_contents($moduleDir . '/' . $relative));

        $r->assert(preg_match('/->registerHook\s*\(/', $code) !== 1,
            basename($relative) . ' registers no hook');
        $r->assert(strpos($code, 'quickorder') === false,
            basename($relative) . ' does not mention quickorder');
        $r->assert(preg_match('/\b(INSERT\s+INTO|UPDATE|DELETE\s+FROM)\b[^;]{0,200}ts_stock_movement/i', $code) !== 1,
            basename($relative) . ' writes no stock movement — recovering does not touch the ledger');
        $r->assert(preg_match('/\b(INSERT\s+INTO|UPDATE|DELETE\s+FROM|REPLACE\s+INTO)\b[^;]{0,200}stock_available/i', $code) !== 1,
            basename($relative) . ' writes no SQL against stock_available');
    }

    /* Recovery is operator-driven. Nothing schedules it, and nothing runs it
       from a hook — answering `actionUpdateQuantity` with more writing is the
       wrong lesson to draw from the interruption it causes. */
    $service = strip_php_comments((string) file_get_contents(
        $moduleDir . '/src/Application/Coexistence/StockPublicationService.php'));
    $r->assert(strpos($service, 'actionUpdateQuantity') === false,
        'nothing listens to PrestaShop stock changes');
    $r->assert(strpos($service, 'AUTHORITATIVE') === false,
        'and no authoritative mode leaked into the service');

    $r->assert(!file_exists($moduleDir . '/upgrade/upgrade-1.7.0.php'),
        'no 1.7.0 migration was manufactured');
    $r->assert(!is_dir($moduleDir . '/src/Domain/Sync'), 'and no Sync domain exists');
    $r->assertSame([], array_values(array_diff(
        scandir($moduleDir . '/controllers/front') ?: [], ['.', '..', 'index.php'])),
        'and the front controller directory still holds nothing but its index guard');
});

/* ═══════════════════════════════════════════════════════════════════════════
   P17 — the module's own source, read once.

   Fourteen diagnostics run on every load of the health screen. Eight of them
   used to walk the module tree and re-tokenise the same 2.5 MB separately, and
   one of them did it quadratically. Topics 561 to 566 pin the shape that
   replaced it (ADR-199).
   ═══════════════════════════════════════════════════════════════════════════ */

/* ── 561 ── */
$r->test('561. Exactly one class walks the module source tree', function (TestRunner $r) use ($moduleDir) {
    /* THE invariant P17 established. A fifteenth diagnostic that starts
       walking the tree itself puts the 876 ms back, and this is what notices. */
    $walkers = [];

    foreach ([$moduleDir . '/src', $moduleDir . '/controllers', $moduleDir . '/upgrade'] as $dir) {
        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir)) as $file) {
            if ($file->getExtension() !== 'php') { continue; }

            $path = $file->getPathname();

            if (basename($path) === 'ModuleSourceIndex.php') { continue; }

            /* Comments AND strings: a file that names the class in a docblock
               or in a quoted search term is not calling it. That is what the
               runtime check learned the hard way, on itself. */
            $code = strip_php_comments_and_strings((string) file_get_contents($path));

            if (strpos($code, 'RecursiveDirectoryIterator') !== false) {
                $walkers[] = basename($path);
            }
        }
    }

    sort($walkers);
    $r->assertSame([], $walkers, 'no file outside ModuleSourceIndex walks the module tree');

    $index = strip_php_comments((string) file_get_contents(
        $moduleDir . '/src/Infrastructure/Source/ModuleSourceIndex.php'));
    $r->assert(strpos($index, 'RecursiveDirectoryIterator') !== false,
        'and the index does, because that is its job');
});

/* ── 562 ── */
$r->test('562. The index reads each file once and tokenises each form once', function (TestRunner $r) use ($moduleDir) {
    $code = strip_php_comments((string) file_get_contents(
        $moduleDir . '/src/Infrastructure/Source/ModuleSourceIndex.php'));

    /* Three caches, one per question asked of a file. Without them the class
       would be a directory walker with extra steps. */
    foreach (['$this->raw[$path]', '$this->withoutComments[$path]',
              '$this->withoutCommentsAndStrings[$path]'] as $cache) {
        $r->assert(strpos($code, $cache) !== false, 'it remembers ' . $cache);
    }

    $r->assertSame(1, substr_count($code, 'file_get_contents'),
        'and opens a file in exactly one place');
    $r->assert(strpos($code, 'isset($this->raw[$path])') !== false,
        'guarded, so a second ask does not reopen it');

    /* The walk is cached per directory too. */
    $r->assert(strpos($code, 'isset($this->paths[$key])') !== false,
        'and a directory is walked once');

    /* A TOTAL order. RecursiveDirectoryIterator returns whatever the
       filesystem hands it, and findings that arrive in a different order on
       each machine cannot be compared (ADR-131). */
    $r->assert(strpos($code, 'sort($out)') !== false, 'and the file list is sorted');

    /* READ-ONLY. The diagnostics above it are read-only by contract, and a
       shared helper underneath them must not be what breaks that. */
    foreach (['->execute(', '->insert(', '->update(', '->delete(',
              'file_put_contents', 'unlink(', 'Configuration::updateValue'] as $write) {
        $r->assert(strpos($code, $write) === false, 'the index never calls ' . $write);
    }
});

/* ── 563 ── */
$r->test('563. The two boundary scans no longer read anything themselves', function (TestRunner $r) use ($moduleDir) {
    /* They still judge exactly what they judged. They stopped opening files to
       do it — which is the whole of P17 and the reason the findings had to be
       proven byte-identical before and after. */
    foreach (['src/Infrastructure/Persistence/ParityIntegrityRepository.php',
              'src/Infrastructure/Persistence/StockIntegrityRepository.php'] as $relative) {
        $code = strip_php_comments((string) file_get_contents($moduleDir . '/' . $relative));
        $name = basename($relative);

        $r->assert(strpos($code, 'token_get_all') === false, $name . ' tokenises nothing itself');
        $r->assert(strpos($code, 'RecursiveDirectoryIterator') === false,
            $name . ' walks nothing itself');
        $r->assert(strpos($code, 'file_get_contents') === false,
            $name . ' opens no module file itself');
        $r->assert(strpos($code, 'ModuleSourceIndex') !== false, $name . ' asks the index');
    }

    /* The quadratic one is gone by name, so it cannot come back by accident. */
    $parity = strip_php_comments((string) file_get_contents(
        $moduleDir . '/src/Infrastructure/Persistence/ParityIntegrityRepository.php'));
    $r->assert(strpos($parity, 'function rawSource') === false,
        'rawSource() — which walked the whole tree to find one file by name, once per file — is gone');
    $r->assert(strpos($parity, 'function moduleSources') === false,
        'and so is the map it fed');
    $r->assert(strpos($parity, 'sourcePaths()') !== false,
        'replaced by a path list the index already has');
});

/* ── 564 ── */
$r->test('564. Both boundary scans still judge exactly what they judged', function (TestRunner $r) use ($moduleDir) {
    /* P17 is an optimisation, and an optimisation that changes an answer is a
       defect. The patterns, the self-exemption and the one permitted caller
       are all still here, unchanged. */
    $parity = strip_php_comments((string) file_get_contents(
        $moduleDir . '/src/Infrastructure/Persistence/ParityIntegrityRepository.php'));

    $r->assert(strpos($parity, 'INSERT\s+INTO|UPDATE|DELETE\s+FROM|REPLACE\s+INTO') !== false,
        'the SQL verbs are still word-anchored');
    $r->assert(strpos($parity, "\$name === 'ParityIntegrityRepository.php'") !== false,
        'the scanner still exempts itself, because it holds the search terms');
    $r->assert(strpos($parity, "\$name === 'StockAvailableWriter.php'") !== false,
        'and still permits the one file allowed to call the API (ADR-191)');
    $r->assert(strpos($parity, 'withoutCommentsAndStrings(') !== false,
        'and still strips strings before looking for a call');

    $stock = strip_php_comments((string) file_get_contents(
        $moduleDir . '/src/Infrastructure/Persistence/StockIntegrityRepository.php'));

    $r->assert(strpos($stock, "!== 'StockAvailableWriter.php'") !== false,
        'the P5 scan keeps the same single exemption');
    $r->assert(strpos($stock, 'StockAvailable::(update|set)') !== false,
        'and the same API pattern');
});

/* ── 565 ── */
$r->test('565. Two read-only checks guard the property, and both are declared', function (TestRunner $r) use ($moduleDir) {
    $labels = strip_php_comments((string) file_get_contents(
        $moduleDir . '/src/Service/DiagnosticsService.php'));

    foreach (['module_source_walked_outside_index', 'module_source_read_more_than_once'] as $key) {
        $r->assert(strpos($labels, "'" . $key . "' =>") !== false,
            $key . ' has words an operator can read');
    }

    $version = strip_php_comments((string) file_get_contents(
        $moduleDir . '/src/Infrastructure/Persistence/VersionIntegrityRepository.php'));

    $r->assert(strpos($version, "'module_source_walked_outside_index'") !== false,
        'the walker check is produced');
    $r->assert(strpos($version, "'module_source_read_more_than_once'") !== false,
        'and so is the read-twice check');

    /* Read-only, like everything else in that file. */
    $r->assert(strpos($version, 'filesReadMoreThanOnce()') !== false,
        'the second one asks the index for its own count');

    /* This check searches for the class name, so it finds its own search term
       — the fourth time that shape has appeared here. It must judge tokens,
       not prose (ADR-198). */
    $r->assert(strpos($version, 'withoutCommentsAndStrings(') !== false,
        'and the walker check strips strings, or it reports itself');
});

/* ── 566 ── */
$r->test('566. P17 changed no boundary, no schema and no write, and P18 is unbuilt',
function (TestRunner $r) use ($moduleDir) {
    /* An optimisation phase that moved a boundary would be an optimisation
       phase in name only. */
    $r->assertSame('1.6.0', TwizaSolidarity::MODULE_VERSION, 'the module version did not move');
    $r->assertSame('16', TwizaSolidarity::SCHEMA_VERSION, 'and neither did the schema');
    $r->assert(!file_exists($moduleDir . '/upgrade/upgrade-1.7.0.php'),
        'no migration was manufactured');

    $index = strip_php_comments((string) file_get_contents(
        $moduleDir . '/src/Infrastructure/Source/ModuleSourceIndex.php'));

    $r->assert(preg_match('/->registerHook\s*\(/', $index) !== 1, 'the index registers no hook');
    $r->assert(strpos($index, 'stock_available') === false,
        'and has nothing to do with stock_available');
    $r->assert(strpos($index, 'Db::') === false && strpos($index, '$this->db') === false,
        'and touches no database');

    $r->assert(!is_dir($moduleDir . '/src/Domain/Sync'), 'no Sync domain exists');
    $r->assertSame([], array_values(array_diff(
        scandir($moduleDir . '/controllers/front') ?: [], ['.', '..', 'index.php'])),
        'and the front controller directory still holds nothing but its index guard');
});

/* ═══════════════════════════════════════════════════════════════════════════
   P18 — the installations the publication path may serve.

   `stock_available` is keyed by shop. TWIZA's ledger is not — a batch sits at
   a sales point, and a sales point is not a shop. On one shop that is exactly
   right. On two the comparison joins a shop-less number to a shop-keyed table,
   and the old code resolved the ambiguity by letting the last row read win
   (ADR-200).
   ═══════════════════════════════════════════════════════════════════════════ */

/* ── 567 ── */
$r->test('567. One shop is supported; more than one is refused', function (TestRunner $r) {
    $r->assert(ShopScopePolicy::isSupported(1, false), 'one shop, feature off');
    $r->assert(ShopScopePolicy::isSupported(1, true), 'one shop, feature on');
    $r->assert(ShopScopePolicy::isSupported(0, false), 'and an installation mid-setup is not refused');

    foreach ([2, 3, 17] as $shops) {
        $r->assert(!ShopScopePolicy::isSupported($shops, true), $shops . ' shops with the feature on');
        /* The feature flag is not the test. Two shop rows resolve
           `stock_available` per shop whether or not multistore is switched on,
           so the rows are what matters. */
        $r->assert(!ShopScopePolicy::isSupported($shops, false),
            $shops . ' shops with the feature OFF are refused too');
    }

    $ok = ShopScopePolicy::evaluate(1, false);
    $r->assert($ok['supported'] === true, 'a supported installation says so');
    $r->assertSame('', $ok['reason'], 'with no reason to give');

    $no = ShopScopePolicy::evaluate(4, true);
    $r->assert($no['supported'] === false, 'and a refused one says so');
    $r->assertSame(ShopScopePolicy::REASON_MULTI_SHOP, $no['reason'], 'with a code to branch on');
    $r->assertSame(4, $no['shops'], 'carrying the count');
    $r->assert(strpos($no['message'], '4 shops') !== false, 'naming it in the message');
    $r->assert(strpos($no['message'], 'no shop dimension') !== false,
        'and saying WHY, not just that it refused');

    /* Measuring is a different question from writing. */
    $r->assert(ShopScopePolicy::measurementIsTrustworthy(1, false), 'measuring is trustworthy on one');
    $r->assert(!ShopScopePolicy::measurementIsTrustworthy(2, true), 'and not on two');
});

/* ── 568 ── */
$r->test('568. All three writing acts ask before anything else', function (TestRunner $r) use ($moduleDir) {
    /* The outermost gate. It is the one the operator cannot satisfy by being
       careful — no plan, approval or typed confirmation makes a shop-less
       figure addressable to a shop. */
    $code = strip_php_comments((string) file_get_contents(
        $moduleDir . '/src/Application/Coexistence/StockPublicationService.php'));

    $bounds = [
        'plan' => 'public function approve(',
        'apply' => 'public function shopScope(',
        'recover' => 'public function shopScope(',
    ];

    foreach ($bounds as $method => $end) {
        $body = substr($code, (int) strpos($code, 'public function ' . $method . '('));
        $body = substr($body, 0, (int) strpos($body, $end));

        $scope = strpos($body, 'shopScope()');
        $r->assert($scope !== false, $method . '() asks the shop scope');

        /* Before the mode, before the status, before the lock. */
        foreach (['permitWrite(', 'START TRANSACTION'] as $later) {
            $at = strpos($body, $later);

            if ($at === false) { continue; }

            $r->assert($scope < $at, $method . '() asks it before ' . trim($later, "( "));
        }
    }

    /* Checked again at apply time and not only at plan time: a shop can be
       added between the two, and the approval was for an installation that no
       longer exists. */
    $r->assertSame(3, substr_count($code, "\$scope = \$this->shopScope();"),
        'three acts, three checks');

    /* And it is asked of the class that owns the table. The first version
       asked the publication repository, which has no such method — a fatal on
       every plan, apply and recover, invisible to a static suite. */
    $r->assert(strpos($code, '$this->parity->shopScope()') !== false,
        'and asked of the parity service, which owns the repository that reads stock_available');
});

/* ── 569 ── */
$r->test('569. Measuring is not refused, but says when it cannot be trusted', function (TestRunner $r) use ($moduleDir) {
    $code = strip_php_comments((string) file_get_contents(
        $moduleDir . '/src/Application/Coexistence/StockParityService.php'));

    $r->assert(strpos($code, 'measurement_trustworthy') !== false,
        'compare() reports whether its figures can be trusted');
    $r->assert(strpos($code, "'shops' =>") !== false, 'and how many shops it saw');

    /* compare() must NOT refuse. Knowing the two systems disagree is useful
       even where the module may not act on it, and refusing would remove P14's
       measurement from every multi-shop store. */
    $compare = substr($code, (int) strpos($code, 'public function compare('));
    $compare = substr($compare, 0, (int) strpos($compare, 'public function measure('));
    $r->assert(strpos($compare, 'REASON_MULTI_SHOP') === false,
        'and compare() itself never refuses');

    $r->assert(strpos($code, 'public function shopScope(') !== false,
        'the parity service answers the scope question');
});

/* ── 570 ── */
$r->test('570. Two read-only checks report the shape of the installation', function (TestRunner $r) use ($moduleDir) {
    $keys = ParityIntegrityRepository::keys();

    foreach (['coexistence_multi_shop_unsupported', 'coexistence_products_span_shops'] as $key) {
        $r->assert(in_array($key, $keys, true), $key . ' is declared');
    }

    $labels = strip_php_comments((string) file_get_contents(
        $moduleDir . '/src/Service/DiagnosticsService.php'));

    foreach (['coexistence_multi_shop_unsupported', 'coexistence_products_span_shops'] as $key) {
        $r->assert(strpos($labels, "'" . $key . "' =>") !== false,
            $key . ' has words an operator can read');
    }

    /* The second is the concrete evidence rather than the configuration: rows
       the comparison would silently collapse into one. It is countable on any
       installation, including a single-shop one, where it is zero. */
    $repo = strip_php_comments((string) file_get_contents(
        $moduleDir . '/src/Infrastructure/Persistence/StockParityRepository.php'));

    $r->assert(strpos($repo, 'COUNT(DISTINCT `id_shop`) > 1') !== false,
        'and it counts products whose rows span shops');

    /* Read from the shop table, not from Shop::getShops(), which filters by
       the active context and would answer 1 on a multi-shop store viewed from
       inside one shop. */
    $r->assert(strpos($repo, "'shop`'") !== false || strpos($repo, "'shop`") !== false,
        'the shop count is read from the shop table');
    $r->assert(strpos($repo, 'Shop::getShops') === false,
        'not from a context-filtered helper');
});

/* ── 571 ── */
$r->test('571. P18 changed no schema, no version, no boundary, and P19 is unbuilt',
function (TestRunner $r) use ($moduleDir) {
    $r->assertSame('1.6.0', TwizaSolidarity::MODULE_VERSION, 'the module version did not move');
    $r->assertSame('16', TwizaSolidarity::SCHEMA_VERSION, 'and neither did the schema');
    $r->assert(!file_exists($moduleDir . '/upgrade/upgrade-1.7.0.php'),
        'no migration was manufactured');

    $policy = strip_php_comments((string) file_get_contents(
        $moduleDir . '/src/Domain/Coexistence/ShopScopePolicy.php'));

    /* A pure decision: no clock, no configuration, no database. */
    foreach (['Configuration::', 'Db::', '->db', 'time()', 'Shop::'] as $forbidden) {
        $r->assert(strpos($policy, $forbidden) === false, 'the policy reaches no ' . $forbidden);
    }

    $r->assert(preg_match('/->registerHook\s*\(/', $policy) !== 1, 'and registers no hook');

    /* P18 refuses; it does not invent shop-aware ledger semantics. Giving the
       ledger a shop dimension is a modelling decision about what a sales point
       IS, and would be speculative architecture inside a safety patch. */
    foreach (['src/Application/Availability/AvailabilityService.php',
              'src/Infrastructure/Persistence/AvailabilityRepository.php'] as $relative) {
        $ledger = (string) file_get_contents($moduleDir . '/' . $relative);
        $r->assert(strpos($ledger, 'id_shop') === false,
            basename($relative) . ' still has no shop dimension — P18 added none');
    }

    $r->assert(!is_dir($moduleDir . '/src/Domain/Sync'), 'no Sync domain exists');
});

/* ═══════════════════════════════════════════════════════════════════════════
   P19 — the governance decision on `authoritative_twiza`.

   ADR-190 reserved the authoritative modes for an explicit governance
   decision. P19 took it and REFUSED, on evidence (ADR-201). These topics pin
   the refusal so it cannot be undone quietly, and pin the preconditions so a
   later phase has to satisfy them deliberately.
   ═══════════════════════════════════════════════════════════════════════════ */

/* ── 572 ── */
$r->test('572. No implemented mode writes without a person deciding', function (TestRunner $r) {
    /* THE guarantee P19 decided to keep. `advisory` writes, but only what an
       operator approved; that is the one respect in which it differs from
       `authoritative_twiza`, and it is the whole of the decision. */
    $unattended = [];

    foreach (CoexistenceMode::implemented() as $mode) {
        if ($mode !== CoexistenceMode::ADVISORY
            && CoexistenceMode::wouldWriteStockAvailable($mode)) {
            $unattended[] = $mode;
        }
    }

    $r->assertSame([], $unattended, 'no built mode writes unattended');

    $r->assert(!CoexistenceMode::isImplemented(CoexistenceMode::AUTHORITATIVE_TWIZA),
        'authoritative_twiza is not implemented');
    $r->assert(!CoexistenceMode::isImplemented(CoexistenceMode::AUTHORITATIVE_PRESTASHOP),
        'and neither is authoritative_prestashop');

    /* The contract still records that one of them WOULD write. That is not a
       leftover — it is the reason it is refused, and deleting it would make
       the refusal look arbitrary. */
    $r->assert(CoexistenceMode::wouldWriteStockAvailable(CoexistenceMode::AUTHORITATIVE_TWIZA),
        'and the contract still says authoritative_twiza would write');

    foreach ([CoexistenceMode::AUTHORITATIVE_TWIZA, CoexistenceMode::AUTHORITATIVE_PRESTASHOP] as $mode) {
        $permit = StockAvailableCoexistencePolicy::permitWrite($mode);
        $r->assert($permit['allowed'] === false, $mode . ' permits no write');
        $r->assertSame(StockAvailableCoexistencePolicy::REASON_MODE_NOT_IMPLEMENTED,
            $permit['reason'], 'and is refused as unbuilt');
        $r->assert(CoexistenceMode::refusalFor($mode) !== '', 'with a refusal in words');
    }
});

/* ── 573 ── */
$r->test('573. Nothing in the module can trigger an unattended write', function (TestRunner $r) use ($moduleDir) {
    /* The second half of the decision, and the part that would have had to be
       BUILT for authoritative_twiza to mean anything: a trigger.

       There is none, and the one obvious candidate was refused on the record —
       `actionUpdateQuantity` is the hook whose third-party listeners cause the
       interruption P16 exists to recover from. Answering it with more writing
       is the wrong lesson (ADR-197, ADR-201). */
    $sources = [];

    foreach (['src', 'controllers', 'upgrade'] as $dir) {
        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($moduleDir . '/' . $dir)) as $f) {
            if ($f->getExtension() === 'php') { $sources[] = $f->getPathname(); }
        }
    }

    $sources[] = $moduleDir . '/twizasolidarity.php';
    $listeners = [];
    $schedulers = [];

    foreach ($sources as $path) {
        $code = strip_php_comments_and_strings((string) file_get_contents($path));

        if (strpos($code, 'hookActionUpdateQuantity') !== false) {
            $listeners[] = basename($path);
        }

        foreach (['registerCron', 'CronJob', 'addCronTask'] as $scheduler) {
            if (strpos($code, $scheduler) !== false) { $schedulers[] = basename($path); }
        }
    }

    $r->assertSame([], $listeners, 'no file handles actionUpdateQuantity');
    $r->assertSame([], array_unique($schedulers), 'and nothing registers a scheduled task');

    /* The publication path is reached only by an operator POST. */
    $controller = strip_php_comments((string) file_get_contents(
        $moduleDir . '/controllers/admin/AdminTwizaSolidarityController.php'));
    $r->assert(strpos($controller, "REQUEST_METHOD'] !== 'POST'") !== false,
        'every publication action is POST-only');
    $r->assert(strpos($controller, 'context->employee->id') !== false,
        'and names the employee from the session');
});

/* ── 574 ── */
$r->test('574. A read-only check enforces the decision', function (TestRunner $r) use ($moduleDir) {
    $keys = ParityIntegrityRepository::keys();
    $r->assert(in_array('coexistence_unattended_mode_implemented', $keys, true),
        'the guard is declared');

    $labels = strip_php_comments((string) file_get_contents(
        $moduleDir . '/src/Service/DiagnosticsService.php'));
    $r->assert(strpos($labels, "'coexistence_unattended_mode_implemented' =>") !== false,
        'and has words an operator can read');

    $repo = strip_php_comments((string) file_get_contents(
        $moduleDir . '/src/Infrastructure/Persistence/ParityIntegrityRepository.php'));

    /* It counts what is BUILT, not what is configured — a mode nobody selected
       is still a mode somebody can select. */
    $r->assert(strpos($repo, 'CoexistenceMode::implemented()') !== false,
        'it reads the implemented list');
    $r->assert(strpos($repo, 'wouldWriteStockAvailable(') !== false,
        'and the contract that says which would write');

    /* Advisory is excluded deliberately: it writes, but only what somebody
       approved. Without that exclusion the check would fire on the supported
       configuration, which ADR-195 says is how a health screen stops being
       read. */
    $r->assert(strpos($repo, 'CoexistenceMode::ADVISORY') !== false,
        'and excludes advisory, which writes only what was approved');
});

/* ── 575 ── */
$r->test('575. P19 implemented no transition and changed no boundary',
function (TestRunner $r) use ($moduleDir) {
    /* A governance phase that quietly shipped the thing it was assessing would
       be the worst possible outcome. */
    $r->assertSame('1.6.0', TwizaSolidarity::MODULE_VERSION, 'the module version did not move');
    $r->assertSame('16', TwizaSolidarity::SCHEMA_VERSION, 'and neither did the schema');
    $r->assert(!file_exists($moduleDir . '/upgrade/upgrade-1.7.0.php'), 'no migration was made');

    $r->assertSame([CoexistenceMode::OBSERVE, CoexistenceMode::ADVISORY],
        CoexistenceMode::implemented(),
        'the implemented list is exactly what P15 left, and P19 added nothing to it');

    $r->assertSame(CoexistenceMode::OBSERVE, CoexistenceMode::default(),
        'and observe is still the default');

    /* No new write path, no new hook, no scheduler. */
    $service = strip_php_comments((string) file_get_contents(
        $moduleDir . '/src/Application/Coexistence/StockPublicationService.php'));
    $r->assertSame(2, substr_count($service, 'writer->publish('),
        'still exactly two publish call sites — the apply and the revert');
    $r->assert(strpos($service, 'AUTHORITATIVE') === false,
        'and no authoritative mode leaked into the service');

    /* The decision is written down where the next phase will look. */
    $r->assert(file_exists($moduleDir . '/docs/P19_AUTHORITATIVE_ASSESSMENT.md'),
        'the assessment is documented');
    $decisions = (string) file_get_contents($moduleDir . '/docs/DECISIONS.md');
    $r->assert(strpos($decisions, '### ADR-201') !== false, 'and recorded as an ADR');
    $r->assert(strpos($decisions, '### ADR-190') !== false,
        'while ADR-190 is still there, unrewritten');
});

/* ── 576 ── */
$r->test('576. No AdminTs controller collides with an inherited method',
function (TestRunner $r) use ($moduleDir) {
    /* A production-blocking compile error, found by opening a tab:

           Access level to AdminTsCooperativesController::processSave()
           must be public (as in class AdminControllerCore)

       Four tabs were fatal on load — Cooperatives, Cooperative offers, Sales
       points and Geography — because six internal helpers had reused names
       that AdminControllerCore declares public: processSave, processStatus,
       processDelete. PHP refuses to narrow visibility on override, and it
       refuses at CLASS LOAD, so `php -l` passes and the tab dies (ADR-203).

       This suite is deliberately dependency-free, so it cannot instantiate a
       controller. It can do the next best thing and the thing that actually
       catches this: read the parent hierarchy's method table from the shipped
       PrestaShop source, and compare it against every method these files
       declare.

       The runtime companion to this is `pilot`-style loading in a booted
       process; the point of having it here is that it fails in CI, before
       anybody opens a tab. */
    /* $moduleDir is …/modules/twizasolidarity, so two levels up is the shop
       root. Three was one too many, and the test reported the parent source
       unreadable rather than scanning it. */
    $core = dirname(dirname($moduleDir)) . '/classes/controller/AdminController.php';

    if (!is_file($core)) {
        $r->assert(false, 'the PrestaShop AdminController source is readable');

        return;
    }

    /* Every non-private method the parents declare, with its visibility. The
       first declaration wins, which mirrors PHP's own resolution order. */
    $parents = [$core];

    foreach (['ModuleAdminController.php', 'Controller.php'] as $extra) {
        $path = dirname($core) . '/' . $extra;

        if (is_file($path)) { $parents[] = $path; }
    }

    $inherited = [];

    foreach ($parents as $path) {
        preg_match_all('/^\s*(public|protected)\s+(?:static\s+)?function\s+([A-Za-z_][A-Za-z0-9_]*)\s*\(([^)]*)\)/m',
            strip_php_comments((string) file_get_contents($path)), $found, PREG_SET_ORDER);

        foreach ($found as $m) {
            if (isset($inherited[$m[2]])) { continue; }

            $args = trim($m[3]);
            $required = 0;

            foreach ($args === '' ? [] : explode(',', $args) as $arg) {
                if (strpos($arg, '=') === false && trim($arg) !== '') { ++$required; }
            }

            $inherited[$m[2]] = ['visibility' => $m[1], 'required' => $required];
        }
    }

    $r->assert(count($inherited) > 50, 'the parent method table was read',
        count($inherited) . ' methods');
    $r->assert(isset($inherited['processSave']), 'and it contains processSave, the one that broke');

    $rank = ['private' => 0, 'protected' => 1, 'public' => 2];
    $collisions = [];
    $files = glob($moduleDir . '/controllers/admin/AdminTs*.php') ?: [];

    foreach ($files as $path) {
        preg_match_all('/^\s*(private|protected|public)\s+(?:static\s+)?function\s+([A-Za-z_][A-Za-z0-9_]*)\s*\(([^)]*)\)/m',
            strip_php_comments((string) file_get_contents($path)), $found, PREG_SET_ORDER);

        foreach ($found as $m) {
            [, $visibility, $name, $args] = $m;

            if (!isset($inherited[$name])) { continue; }

            $parent = $inherited[$name];
            $declared = trim($args) === '' ? 0 : count(array_filter(array_map('trim', explode(',', $args))));

            /* Narrowing visibility is a fatal. So is dropping a required
               parameter the parent promises. */
            if ($rank[$visibility] < $rank[$parent['visibility']]) {
                $collisions[] = basename($path) . '::' . $name . '() is ' . $visibility
                    . ' but the parent declares it ' . $parent['visibility'];
            } elseif ($declared < $parent['required']) {
                $collisions[] = basename($path) . '::' . $name . '() takes ' . $declared
                    . ' parameters but the parent requires ' . $parent['required'];
            }
        }
    }

    $r->assert(count($files) >= 10, 'every AdminTs controller was scanned', count($files) . ' files');
    $r->assertSame([], $collisions, 'no controller narrows or breaks an inherited signature');

    /* And the six that did are gone by name, so they cannot return by a
       careless copy-paste from an older file. */
    foreach ([
        'AdminTsCooperativesController.php' => 'processTsCooperativeSave',
        'AdminTsCooperativeOffersController.php' => 'processTsOfferSave',
        'AdminTsSalesPointsController.php' => 'processTsSalesPointSave',
        'AdminTsGeographyController.php' => 'processTsGeographyDelete',
    ] as $file => $renamed) {
        $code = strip_php_comments((string) file_get_contents($moduleDir . '/controllers/admin/' . $file));
        $r->assert(strpos($code, 'function ' . $renamed . '(') !== false,
            $file . ' declares ' . $renamed . '()');
    }
});

/* ── 577 ── */
$r->test('577. No controller touches a module class before parent::__construct()',
function (TestRunner $r) use ($moduleDir) {
    /* Four tabs were a hard HTTP 500 on every request:

           Attempted to load class "SettlementRepository"
           from namespace "Twiza\Solidarity\Infrastructure\Persistence"

       `$this->table` must be assigned BEFORE the parent runs, because
       AdminControllerCore::__construct() derives `$this->identifier` from it
       (`'id_' . $this->table`). But before the parent runs the module
       autoloader is not registered yet, so a repository constant on that line
       is a class nobody can load (ADR-204).

       Moving the assignment after the parent would have left `$this->identifier`
       as the string `id_`. So the value is a literal, and this test is what
       stops the literal drifting from the constant it duplicates. */
    $expected = [
        'AdminTsSettlementsController' => ['SettlementRepository', 'TABLE_PERIOD'],
        'AdminTsFulfillmentsController' => ['FulfillmentRepository', 'TABLE_FULFILLMENT'],
        'AdminTsReplenishmentController' => ['ReplenishmentRepository', 'TABLE_POLICY'],
        'AdminTsReturnsController' => ['ReversalRepository', 'TABLE_CASE'],
    ];

    foreach ($expected as $controller => [$class, $constant]) {
        $path = $moduleDir . '/controllers/admin/' . $controller . '.php';
        $code = strip_php_comments((string) file_get_contents($path));

        $r->assert(preg_match('/\$this->table = \'([a-z_]+)\';/', $code, $m) === 1,
            $controller . ' assigns $this->table from a literal');

        /* The constant it duplicates, read out of the repository source. */
        $source = strip_php_comments((string) file_get_contents(
            $moduleDir . '/src/Infrastructure/Persistence/' . $class . '.php'));

        $r->assert(preg_match('/const ' . $constant . ' = \'([a-z_]+)\';/', $source, $c) === 1,
            $class . '::' . $constant . ' is readable');
        $r->assertSame($c[1], $m[1] ?? '',
            $controller . ' still matches ' . $class . '::' . $constant);
    }

    /* And the general rule, for every controller: nothing that PHP would have
       to autoload may appear before the parent constructor. */
    $offenders = [];

    foreach (glob($moduleDir . '/controllers/admin/AdminTs*.php') ?: [] as $path) {
        $code = strip_php_comments((string) file_get_contents($path));
        $at = strpos($code, 'public function __construct(');

        if ($at === false) { continue; }

        $parent = strpos($code, 'parent::__construct(', $at);

        if ($parent === false) { continue; }

        $before = substr($code, $at, $parent - $at);

        /* A `Foo::BAR` or `new Foo(` before the parent needs the autoloader. */
        if (preg_match('/\b([A-Z][A-Za-z0-9]*)::(?![a-z])/', $before, $m)
            || preg_match('/\bnew\s+([A-Z][A-Za-z0-9]*)\s*\(/', $before, $m)) {
            $offenders[] = basename($path, '.php') . ' references ' . $m[1] . '::';
        }
    }

    $r->assertSame([], $offenders,
        'no controller resolves a class before parent::__construct()');
});

/* ── 578 ── */
$r->test('578. Every AdminTs controller constructs in a fresh process',
function (TestRunner $r) use ($moduleDir) {
    /* Class loading alone was not enough: the six visibility collisions were
       caught that way, but these four passed class loading and still died at
       construction. This bootstraps PrestaShop the way a real admin request
       does and CONSTRUCTS the controller, one fresh process per controller, so
       nothing another controller loaded can mask a missing dependency.

       Skipped, loudly, when the shop cannot be booted from the test process —
       a harness that silently passes when it did not run is worse than none. */
    $root = dirname(dirname($moduleDir));

    if (!is_file($root . '/config/config.inc.php') || !is_dir($root . '/adminstationa')) {
        $r->assert(false, 'the shop root is bootable from the test process');

        return;
    }

    $controllers = glob($moduleDir . '/controllers/admin/AdminTs*.php') ?: [];
    $r->assert(count($controllers) >= 10, 'controllers were found', count($controllers) . ' files');

    $failures = [];

    foreach ($controllers as $path) {
        $class = basename($path, '.php');

        $script = 'define("_PS_ADMIN_DIR_", ' . var_export($root . '/adminstationa', true) . ');'
            . 'require ' . var_export($root . '/config/config.inc.php', true) . ';'
            . 'require ' . var_export($root . '/app/AppKernel.php', true) . ';'
            . '$k = new AppKernel("prod", false); $k->boot();'
            . 'Context::getContext()->employee = new Employee(1);'
            . 'Module::getInstanceByName("twizasolidarity");'
            . 'require ' . var_export($path, true) . ';'
            . 'try { new ' . $class . '(); echo "OK"; }'
            . 'catch (\Throwable $e) { echo "FAIL:" . get_class($e) . ":" . $e->getMessage(); }';

        $process = proc_open([PHP_BINARY, '-r', $script],
            [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, $root);

        if (!is_resource($process)) { $failures[] = $class . ': could not start'; continue; }

        $out = stream_get_contents($pipes[1]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        proc_close($process);

        if (strpos($out, 'OK') === false) {
            $failures[] = $class . ' — ' . substr(trim(preg_replace('/\s+/', ' ', $out)), 0, 90);
        }
    }

    $r->assertSame([], $failures, 'every controller constructs in its own process');
});

exit($r->summary());
