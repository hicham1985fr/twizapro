<?php
/**
 * TWIZA Solidarity — the commission pass, from the command line (ADR-292).
 *
 * Reads the events the module already records — partners activated, goods
 * accepted at reception, counter sales and refunds — and appends the
 * entitlement each one owes under a signed agreement. Every entitlement is
 * keyed `trigger:agreement:source` and that key is UNIQUE, so running this
 * from cron every hour writes each event once and nothing on the next run.
 *
 * It records; it never pays. There is no balance and no transfer.
 *
 * Usage:
 *   php modules/twizasolidarity/cli/commission-pass.php [--dry-run]
 *
 * @license Proprietary
 */

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    exit('This script is CLI-only.');
}

$root = dirname(__DIR__, 3);

if (!defined('_PS_ADMIN_DIR_')) {
    foreach ((array) glob($root . '/*/ajax-tab.php') as $probe) {
        define('_PS_ADMIN_DIR_', dirname((string) $probe));
        break;
    }
}

require_once $root . '/config/config.inc.php';
require_once $root . '/app/AppKernel.php';

global $kernel;
$kernel = new AppKernel('prod', false);
$kernel->boot();

Module::getInstanceByName('twizasolidarity');

$dryRun = in_array('--dry-run', (array) ($argv ?? []), true);
$report = (new Twiza\Solidarity\Application\Commission\CommissionAccrualPass())->run(!$dryRun);

echo $dryRun ? "DRY RUN — nothing written\n" : "WRITTEN\n";

foreach ($report as $event => $count) {
    printf("  %-24s %d\n", $event, $count);
}
