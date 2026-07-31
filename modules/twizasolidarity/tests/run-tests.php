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

use Twiza\Solidarity\Infrastructure\Installation\ConfigurationInstaller;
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

echo "TWIZA Solidarity — P1 test suite\n" . str_repeat('=', 68) . "\n";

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
    $r->assertSame('0.2.0', TwizaSolidarity::MODULE_VERSION, 'MODULE_VERSION is 0.2.0');
    $r->assertSame('1', TwizaSolidarity::SCHEMA_VERSION, 'SCHEMA_VERSION is 1');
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

    $r->assertSame([], SchemaInstaller::BUSINESS_TABLES, 'P1 declares zero business tables');
    $r->assertSame(1, count(SchemaInstaller::OWNED_TABLES), 'P1 owns exactly one technical table');
    $r->assertSame('ts_schema_version', SchemaInstaller::OWNED_TABLES[0], 'that table is the schema registry');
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

exit($r->summary());
