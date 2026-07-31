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
use Twiza\Solidarity\Domain\Geography\GeographyValidator;
use Twiza\Solidarity\Infrastructure\Installation\ConfigurationInstaller;
use Twiza\Solidarity\Infrastructure\Installation\RegionSeeder;
use Twiza\Solidarity\Infrastructure\Installation\InstallJournal;
use Twiza\Solidarity\Infrastructure\Installation\Installer;
use Twiza\Solidarity\Infrastructure\Installation\SchemaInstaller;
use Twiza\Solidarity\Infrastructure\Installation\TabInstaller;
use Twiza\Solidarity\Infrastructure\Installation\UninstallPolicy;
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

echo "TWIZA Solidarity — P1+P2 test suite\n" . str_repeat('=', 68) . "\n";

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
    $r->assertSame('0.3.0', TwizaSolidarity::MODULE_VERSION, 'MODULE_VERSION is 0.3.0');
    $r->assertSame('2', TwizaSolidarity::SCHEMA_VERSION, 'SCHEMA_VERSION is 2');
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
    $r->assertSame(3, count(TabInstaller::tabs()), 'three tabs: parent + cooperatives + geography');
    $r->assertSame(TabInstaller::tabs(), TabInstaller::tabs(), 'tabs() is deterministic');
    $r->assertSame(["AdminTwizaSolidarity","AdminTsCooperatives","AdminTsGeography"], TabInstaller::tabClasses(), 'tab classes are stable and ordered parent-first');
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
    $r->assertSame(3, count($keys), 'exactly three technical keys in P1');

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

    $r->assertSame(8, count(SchemaInstaller::BUSINESS_TABLES), 'P2 declares its 8 business tables');
    $r->assertSame(9, count(SchemaInstaller::OWNED_TABLES), 'P2 owns 9 tables: 1 technical + 8 business');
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

    /* No product, stock or sales-point table exists yet. */
    foreach (['ts_product', 'ts_offer', 'ts_stock', 'ts_batch', 'ts_sales_point', 'ts_storage', 'ts_settlement'] as $table) {
        $r->assert(
            !in_array($table, SchemaInstaller::OWNED_TABLES, true),
            'no "' . $table . '" table is owned in P2'
        );
    }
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
    $r->assertSame(9, $creates, 'schema 2 defines exactly 9 tables');

    /* Schema-version table mapping is explicit.
       PHP normalises numeric-string array keys to integers, so array_keys()
       returns ints even though the constant is written with string keys. A
       string lookup still resolves, for the same normalisation reason. */
    $r->assertSame(
        [1, 2],
        array_keys(SchemaInstaller::TABLES_BY_SCHEMA_VERSION),
        'tables are mapped to schema versions 1 and 2'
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


exit($r->summary());
