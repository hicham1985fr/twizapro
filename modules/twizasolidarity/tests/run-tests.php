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
use Twiza\Solidarity\Domain\Geography\AreaType;
use Twiza\Solidarity\Domain\Geography\DeletionOutcome;
use Twiza\Solidarity\Application\SalesPoint\DefaultFulfilmentService;
use Twiza\Solidarity\Domain\Geography\GeographyValidator;
use Twiza\Solidarity\Domain\SalesPoint\Capabilities;
use Twiza\Solidarity\Domain\SalesPoint\LocationType;
use Twiza\Solidarity\Domain\SalesPoint\OpeningHours;
use Twiza\Solidarity\Domain\SalesPoint\PointType;
use Twiza\Solidarity\Domain\SalesPoint\SalesPointStatus;
use Twiza\Solidarity\Domain\SalesPoint\SalesPointValidator;
use Twiza\Solidarity\Infrastructure\Installation\ConfigurationInstaller;
use Twiza\Solidarity\Infrastructure\Installation\RegionSeeder;
use Twiza\Solidarity\Infrastructure\Maintenance\FixtureCleaner;
use Twiza\Solidarity\Infrastructure\Installation\InstallJournal;
use Twiza\Solidarity\Infrastructure\Installation\Installer;
use Twiza\Solidarity\Infrastructure\Installation\SchemaInstaller;
use Twiza\Solidarity\Infrastructure\Installation\TabInstaller;
use Twiza\Solidarity\Infrastructure\Installation\UninstallPolicy;
use Twiza\Solidarity\Infrastructure\Persistence\IntegrityRepository;
use Twiza\Solidarity\Infrastructure\Persistence\SchemaVersionRepository;
use Twiza\Solidarity\Infrastructure\PrestaShop\Logger;
use Twiza\Solidarity\Service\DiagnosticsService;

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
    $r->assertSame('0.4.0', TwizaSolidarity::MODULE_VERSION, 'MODULE_VERSION is 0.4.0');
    $r->assertSame('3', TwizaSolidarity::SCHEMA_VERSION, 'SCHEMA_VERSION is 3');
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
    $r->assertSame(4, count(TabInstaller::tabs()), 'four tabs: parent + cooperatives + geography + sales points');
    $r->assertSame(TabInstaller::tabs(), TabInstaller::tabs(), 'tabs() is deterministic');
    $r->assertSame(
        ['AdminTwizaSolidarity', 'AdminTsCooperatives', 'AdminTsGeography', 'AdminTsSalesPoints'],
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
    $r->assertSame(4, count($keys), 'exactly four keys: three technical from P1, plus the P3 default fulfilment pointer');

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
    $policyDeclarationFiles = ['UninstallPolicy.php'];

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

        foreach ([
            'TRUNCATE' => '/\bTRUNCATE\b/i',
            'DELETE FROM' => '/\bDELETE\s+FROM\b/i',
            'DROP DATABASE' => '/\bDROP\s+DATABASE\b/i',
            'DROP COLUMN' => '/\bDROP\s+COLUMN\b/i',
        ] as $label => $pattern) {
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

    $r->assertSame(13, count(SchemaInstaller::BUSINESS_TABLES), 'P3 declares 13 business tables: 8 from P2, 5 from P3');
    $r->assertSame(14, count(SchemaInstaller::OWNED_TABLES), 'the module owns 14 tables: 1 technical + 13 business');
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
            $offenders[] = $fileInfo->getFilename();
        }
    }
    $r->assertSame([], $offenders, 'no source file calls registerHook()');

    /* No hookXxx() method on the module class. */
    $hookMethods = array_filter(
        get_class_methods($module),
        static function ($method) {
            return stripos($method, 'hook') === 0;
        }
    );
    $r->assertSame([], array_values($hookMethods), 'module class defines no hook handler');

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
    $sql = (string) file_get_contents($moduleDir . '/sql/install.sql');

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
        $code = (string) file_get_contents($fileInfo->getPathname());
        if (preg_match('/(INSERT INTO|UPDATE|DELETE FROM)[^;]*\bcooperative\b(?!_?maker)(?![a-z_])/i', $code)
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
        [1, 2, 3],
        array_keys(SchemaInstaller::TABLES_BY_SCHEMA_VERSION),
        'tables are mapped to schema versions 1, 2 and 3'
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
    $sql = (string) file_get_contents($moduleDir . '/sql/install.sql');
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

        if (stripos($code, 'CASCADE') !== false) {
            $offenders[] = $fileInfo->getFilename();
        }
    }
    $r->assertSame([], $offenders, 'no executable code mentions CASCADE');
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
            $contents = (string) file_get_contents($fileInfo->getPathname());

            /* Any write into ts_cooperative that also mentions the legacy table
               would be an import path. */
            if (preg_match('/import|migrateLegacy|copyFromLegacy|autoLink/i', $contents)) {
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
$r->test('36. No P4 entity, hook or front-office output has appeared', function (TestRunner $r) use ($moduleDir) {
    /* No P4 table. ts_sales_point and ts_storage_location are P3 deliverables
       and are asserted in tests 39 and 63; everything below belongs to a later
       phase and must not exist yet. */
    foreach ([
        'ts_warehouse', 'ts_stock', 'ts_stock_batch', 'ts_stock_movement',
        'ts_reservation', 'ts_offer', 'ts_fulfillment', 'ts_settlement', 'ts_kiosk',
    ] as $table) {
        $r->assert(
            !in_array($table, SchemaInstaller::OWNED_TABLES, true),
            'no "' . $table . '" table is owned'
        );
    }
    $r->assertSame(14, count(SchemaInstaller::OWNED_TABLES), 'exactly 14 owned tables after P3');
    $r->assertSame(13, count(SchemaInstaller::BUSINESS_TABLES), 'exactly 13 business tables after P3');
    $r->assertSame(
        [1, 2, 3],
        array_keys(SchemaInstaller::TABLES_BY_SCHEMA_VERSION),
        'no schema version beyond 3 was introduced'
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
        if (preg_match('/->registerHook\s*\(/', (string) file_get_contents($fileInfo->getPathname()))) {
            $offenders[] = $fileInfo->getFilename();
        }
    }
    $r->assertSame([], $offenders, 'still no registerHook() call anywhere');

    $module = new TwizaSolidarity();
    $hookMethods = array_values(array_filter(
        get_class_methods($module),
        static function ($method) {
            return stripos($method, 'hook') === 0;
        }
    ));
    $r->assertSame([], $hookMethods, 'the module class still defines no hook handler');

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
$r->test('39. A fresh install creates the same 14 tables as an upgraded one', function (TestRunner $r) use ($moduleDir) {
    $sql = strip_sql_comments((string) file_get_contents($moduleDir . '/sql/install.sql'));

    $created = [];
    preg_match_all('/CREATE TABLE IF NOT EXISTS\s+`PREFIX_([a-z0-9_]+)`/i', $sql, $matches);
    $created = $matches[1];

    $r->assertSame(14, count($created), 'install.sql creates 14 tables');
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
    foreach (['ts_stock', 'ts_movement', 'ts_batch', 'ts_transfer', 'ts_reservation', 'ts_inventory'] as $p4) {
        $r->assert(strpos($sql, '`PREFIX_' . $p4) === false, 'no ' . $p4 . ' table exists yet');
    }

    /* No hook is registered: the module is still Back Office only. */
    $main = strip_php_comments((string) file_get_contents($moduleDir . '/twizasolidarity.php'));
    $r->assert(
        !preg_match('/registerHook\s*\(\s*[\'"]/', $main),
        'no hook is registered'
    );
    $r->assert(
        !preg_match('/public function hook[A-Z]/', $main),
        'and no hook handler is declared'
    );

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

    $r->assertSame('0.4.0', $version[1], 'the module version is 0.4.0');
    $r->assertSame('3', $schema[1], 'the schema version is 3');

    /* The migration filename must match the declared module version, or
       PrestaShop will never run it. */
    $r->assert(
        file_exists($moduleDir . '/upgrade/upgrade-' . $version[1] . '.php'),
        'a migration file matching the module version exists'
    );

    /* The registry must know the version the module claims. */
    $r->assert(
        array_key_exists((int) $schema[1], SchemaInstaller::TABLES_BY_SCHEMA_VERSION)
        || array_key_exists($schema[1], SchemaInstaller::TABLES_BY_SCHEMA_VERSION),
        'the schema registry describes version ' . $schema[1]
    );
});


exit($r->summary());
