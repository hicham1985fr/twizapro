<?php
/**
 * TWIZA Solidarity — mark past-due reservations expired.
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  CORRECTNESS DOES NOT DEPEND ON THIS RUNNING.                           │
 * │                                                                         │
 * │  Every query that computes free stock already treats a past-due holding │
 * │  reservation as holding nothing — the expiry is evaluated in SQL,       │
 * │  against the instant of the request (ADR-123). A shop that never runs   │
 * │  this command still sells correctly.                                    │
 * │                                                                         │
 * │  What it buys is a status column that AGREES with the arithmetic, so    │
 * │  the Back Office and the diagnostics do not tell two different stories  │
 * │  about the same row.                                                    │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * Idempotent, and it creates no stock movement. Running it twice expires
 * nothing the second time.
 *
 * Usage:
 *   php modules/twizasolidarity/cli/reservations-expire.php [--dry-run]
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
$db = Db::getInstance();
$now = (new Twiza\Solidarity\Domain\Availability\Clock())->now();

$overdue = (int) $db->getValue(
    'SELECT COUNT(*) FROM `' . _DB_PREFIX_ . 'ts_stock_reservation`
     WHERE `reservation_status` = \'active\'
       AND `expires_at` < \'' . pSQL($now) . '\''
);

printf("  evaluated at   : %s\n", $now);
printf("  past due       : %d\n", $overdue);

if ($dryRun) {
    echo "  --dry-run: nothing was written\n";
    exit(0);
}

$service = new Twiza\Solidarity\Application\Reservation\ReservationLifecycleService();
$result = $service->expireOverdue();

printf("  expired        : %d\n", $result['expired']);
printf("  movement created: %s\n", $result['movement_created'] ? 'YES — THIS IS A BUG' : 'no');
printf("  ledger changed : %s\n", $result['ledger_changed'] ? 'YES — THIS IS A BUG' : 'no');

exit(0);
