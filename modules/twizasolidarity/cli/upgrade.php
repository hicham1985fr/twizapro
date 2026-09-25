<?php
/**
 * TWIZA Solidarity — the supported way to upgrade this module from the CLI.
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  USE THIS. DO NOT CALL upgrade_module_*() DIRECTLY.                     │
 * │                                                                         │
 * │  Calling the upgrade function directly runs the migration and updates   │
 * │  the module's own bookkeeping — but NOT `PREFIX_module`.`version`,      │
 * │  which only `Module::upgradeModuleVersion()` writes. PrestaShop then    │
 * │  still believes the old version is installed and offers an upgrade      │
 * │  that has already happened. That is exactly how P4 and P5 left the      │
 * │  row at 0.4.0 while the code was at 0.6.0 (ADR-070).                    │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * What it does, in order:
 *
 *   1. boots PrestaShop and the Symfony kernel, which the module's services need;
 *   2. populates `installed` and `database_version` on the module instance —
 *      the Back Office fills these in when it builds the module list, and a
 *      bare CLI bootstrap leaves them null (a PrestaShop constraint, not a
 *      module defect);
 *   3. delegates to `Module::initUpgradeModule()` and `runUpgradeModule()` —
 *      PrestaShop's own machinery, the same calls `ModuleManager::upgrade()`
 *      makes;
 *   4. re-enables the module if an upgrade failure disabled it, because on a
 *      live store a silently disabled module is worse than a loud error;
 *   5. reconciles the metadata explicitly if the lifecycle left it stale, and
 *      only after `ModuleVersionReconciler` has proved the schema is complete.
 *
 * Usage:
 *   php modules/twizasolidarity/cli/upgrade.php [--dry-run]
 *
 * @license Proprietary
 */

declare(strict_types=1);

use Twiza\Solidarity\Infrastructure\Installation\ModuleVersionReconciler;

if (PHP_SAPI !== 'cli') {
    exit('This script is CLI-only.');
}

$root = dirname(__DIR__, 3);

if (!defined('_PS_ADMIN_DIR_')) {
    /* Any existing admin directory satisfies the constant; nothing is written
       there. Detected rather than hard-coded so the script survives a rename. */
    $adminDir = null;

    foreach ((array) glob($root . '/*', GLOB_ONLYDIR) as $candidate) {
        if (is_file($candidate . '/index.php') && is_dir($candidate . '/themes')) {
            $adminDir = $candidate;
            break;
        }
    }

    define('_PS_ADMIN_DIR_', $adminDir ?: $root . '/admin');
}

require_once $root . '/config/config.inc.php';
require_once $root . '/app/AppKernel.php';

global $kernel;
$kernel = new AppKernel('prod', false);
$kernel->boot();

/* The module registers its own PSR-4 loader when it is instantiated, which is
   too late for the class this script needs before it has a module instance. */
require_once __DIR__ . '/../config/autoload.php';

$dryRun = in_array('--dry-run', $argv, true);
$name = ModuleVersionReconciler::MODULE_NAME;
$db = Db::getInstance();

$module = Module::getInstanceByName($name);

if (!($module instanceof Module)) {
    fwrite(STDERR, "  the module could not be loaded\n");
    exit(1);
}

$reconciler = new ModuleVersionReconciler($db);
$row = $reconciler->moduleRow();

if ($row === null) {
    fwrite(STDERR, "  the module is not installed — install it instead of upgrading it\n");
    exit(1);
}

$declared = (string) $module->version;
$schema = TwizaSolidarity::SCHEMA_VERSION;
$registered = (string) $row['version'];
$upgradeDir = _PS_MODULE_DIR_ . $name . '/upgrade';

printf("  declared version   : %s   (schema %s)\n", $declared, $schema);
printf("  registered version : %s   (%smodule.version)\n", $registered, _DB_PREFIX_);

$pending = ModuleVersionReconciler::pendingUpgrades($upgradeDir, $declared, $registered);
printf("  pending upgrades   : %s\n", $pending === [] ? 'none' : implode(', ', $pending));

if ($dryRun) {
    $problems = $reconciler->verify($declared, $schema);
    printf("  preconditions      : %s\n", $problems === [] ? 'all pass' : count($problems) . ' problem(s)');

    foreach ($problems as $problem) {
        printf("      - %s\n", $problem);
    }

    printf("  coherent           : %s\n", $reconciler->isCoherent($declared, $schema) ? 'yes' : 'no');
    echo "  --dry-run: nothing was written\n";
    exit($problems === [] ? 0 : 1);
}

$wasEnabled = (bool) Module::isEnabled($name);

/* ── Step 1: PrestaShop's own lifecycle ─────────────────────────────────── */

if ($pending !== []) {
    $module->id = (int) $row['id_module'];
    $module->installed = true;
    $module->database_version = $registered;

    if (Module::initUpgradeModule($module)) {
        /* THE SAME OBJECT, and that is the fix.
           This used to build a second instance here and run the upgrade on
           it — but the three fields above (`id`, `installed`,
           `database_version`) were set on $module, and a bare CLI bootstrap
           leaves them null on anything else, which is the whole reason this
           file sets them at all. The upgrade still RAN and still succeeded;
           what was wrong was the report, which read the half-initialised
           object and printed success=false over a clean upgrade. A file
           that exists to stop a misleading version report should not have
           been producing one. Found on 1.37.0. */
        $instance = $module;
        $instance->runUpgradeModule();

        /* What ModuleManager::upgradeMigration() does next, and for the same
           reason: the row must end at the version now on disk. */
        Module::upgradeModuleVersion($name, $declared);

        foreach ((array) $instance->getErrors() as $error) {
            printf("      lifecycle error: %s\n", strip_tags((string) $error));
        }

        printf("  lifecycle          : ran %s, success=%s\n",
            implode(', ', $pending),
            Module::getUpgradeStatus($name) ? 'true' : 'false');
    } else {
        echo "  lifecycle          : PrestaShop reported nothing to upgrade\n";
    }
} else {
    echo "  lifecycle          : nothing pending\n";
}

/* ── Step 2: a failed upgrade disables the module. Undo that. ───────────── */

if ($wasEnabled && !Module::isEnabled($name)) {
    $module->enable();
    printf("  re-enabled         : the upgrade had disabled a module that was enabled before\n");
}

/* ── Step 3: reconcile the metadata, with proof ─────────────────────────── */

$result = $reconciler->reconcile($declared, $schema);

printf("  reconciliation     : %s\n", $result['status']);

foreach ($result['changed'] as $change) {
    printf("      %s\n", $change);
}

foreach ($result['problems'] as $problem) {
    printf("      refused: %s\n", $problem);
}

/* ── Step 4: report the end state ───────────────────────────────────────── */

$state = $reconciler->state($declared, $schema);

printf("\n  declared=%s  %smodule.version=%s  TS_MODULE_VERSION=%s  TS_SCHEMA_VERSION=%s  registry=%s\n",
    $state['declared'], _DB_PREFIX_, (string) $state['module_row'],
    (string) $state['config_module'], (string) $state['config_schema'], (string) $state['registry']);

$coherent = $reconciler->isCoherent($declared, $schema);
printf("  coherent           : %s\n", $coherent ? 'yes' : 'NO');

exit($coherent && $result['status'] !== 'refused' && $result['status'] !== 'failed' ? 0 : 1);
