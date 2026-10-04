<?php
/**
 * TWIZA Tags — the shelves of every collection, checked and (with --apply) put right.
 *
 * A collection's shelves follow each product's link to it and its Type
 * (ADR-326, after ADR-328). A product's save does this for that product; this
 * script does it for all of them — after an import, say — and is a DRY RUN
 * unless told --apply.
 *
 *   php modules/twizatags/cli/shelves.php                     dry run, every collection
 *   php modules/twizatags/cli/shelves.php --family=203        one collection
 *   php modules/twizatags/cli/shelves.php --product=1242,1253  these products
 *   php modules/twizatags/cli/shelves.php --apply
 *
 * Nothing is sent outward; no price is read.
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
Module::getInstanceByName('twizatags');

use Twiza\Tags\Application\ShelfSyncService;
use Twiza\Tags\Infrastructure\FacetCache;

$apply = false;
$family = null;
$products = null;

foreach (array_slice((array) ($argv ?? []), 1) as $arg) {
    if ($arg === '--apply') {
        $apply = true;
    } elseif (strpos($arg, '--family=') === 0) {
        $family = (int) substr($arg, 9);
    } elseif (strpos($arg, '--product=') === 0) {
        $products = array_merge($products ?? [], array_map('intval', explode(',', substr($arg, 10))));
    } else {
        fwrite(STDERR, "unknown argument: $arg\n");
        exit(1);
    }
}

$report = (new ShelfSyncService())->sync($apply, [], $family, $products);

foreach ($report['refused'] as $why) {
    printf("REFUSED  %s\n", $why);
}

foreach ($report['families'] as $idFamily => $plan) {
    printf("family %d — %d member(s)\n", $idFamily, (int) $plan['members']);

    foreach (['add' => 'shelve', 'remove' => 'unshelve'] as $key => $label) {
        $ids = array_keys((array) ($plan[$key] ?? []));
        printf("  %-9s %d%s\n", $label, count($ids), $ids === [] ? '' : ' : ' . implode(', ', array_slice($ids, 0, 30)));
    }
}

$t = $report['totals'];
printf("%s  shelve %d · unshelve %d · move %d · shelf kept by default %d · orphans %d\n",
    $apply ? 'APPLIED' : 'DRY RUN', $t['shelve'], $t['unshelve'], $t['move'], $t['kept_default'], $t['orphans']);

if ($apply && (int) $report['written'] > 0) {
    FacetCache::invalidate();
}

foreach ($report['failed'] as $failure) {
    printf("FAILED   %s\n", $failure);
}

exit($report['failed'] === [] && $report['refused'] === [] ? 0 : 1);
