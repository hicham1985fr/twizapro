<?php
/**
 * TWIZA Solidarity — main tags inherited from rayons, from the command line
 * (ADR-323).
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  A DRY RUN UNLESS --apply. EVERY RUN PRINTS WHAT IT WOULD DO, WITH THE │
 * │  PRODUCT IDS, BEFORE IT DOES ANYTHING.                                 │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * It reads the rules and exceptions recorded in Catalogue ▸ Main tags and
 * makes the links agree with them: a product a rule covers carries the tag
 * (a link already there is adopted into the ledger); a link the ledger holds
 * and no rule covers any more is taken back; an exclusion removes, an
 * inclusion adds. A link nobody manages is never touched, and a product
 * never loses its default category. Only active products are read.
 *
 * Then the shelves (ADR-326), in the same run: a product that loses a family
 * leaves that family's shelves; within a family it is in, it goes on the
 * shelf its Type maps to (shelve), off a shelf its Type contradicts
 * (unshelve), or both (move). A product without a Type is never touched.
 * Products on a shelf without its family, that this run did not cause, are
 * listed as orphans and left alone.
 *
 * Usage:
 *   php modules/twizasolidarity/cli/tag-inheritance.php [--apply] [--tag=ID] [--product=ID[,ID…]]
 *   php modules/twizasolidarity/cli/tag-inheritance.php --suppose=SOURCE:TAG [--suppose=…]
 *
 *   --suppose  plans a rule as if it were recorded — the rayon SOURCE feeding
 *              the tag TAG — without recording it. Dry run only: with
 *              --apply it is refused.
 *
 * Exit: 0 = done, 1 = refused or a write failed.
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

$apply = false;
$tag = null;
$products = null;
$suppose = [];

foreach (array_slice((array) ($argv ?? []), 1) as $arg) {
    if ($arg === '--apply') {
        $apply = true;
    } elseif (strpos($arg, '--tag=') === 0) {
        $tag = (int) substr($arg, 6);
    } elseif (strpos($arg, '--product=') === 0) {
        $products = array_merge($products ?? [], array_map('intval', explode(',', substr($arg, 10))));
    } elseif (strpos($arg, '--suppose=') === 0 && preg_match('~^(\d+):(\d+)$~', substr($arg, 10), $m)) {
        $suppose[(int) $m[2]][] = (int) $m[1];
    } else {
        fwrite(STDERR, "unknown argument: $arg\n");
        exit(1);
    }
}

$names = [];

foreach ((array) Db::getInstance()->executeS(
    'SELECT `id_category`, `name` FROM `' . _DB_PREFIX_ . 'category_lang`
      WHERE `id_lang` = 2 AND `id_shop` = ' . (int) Context::getContext()->shop->id) as $row) {
    $names[(int) $row['id_category']] = (string) $row['name'];
}

$name = static function (int $id) use ($names): string {
    return ($names[$id] ?? '?') . ' (' . $id . ')';
};

$ids = static function (array $list): string {
    $list = array_map('intval', $list);
    sort($list);

    return $list === [] ? '—' : wordwrap(implode(' ', $list), 100, "\n                   ");
};

$report = (new Twiza\Solidarity\Application\Tag\TagInheritanceService())->run($apply, $tag, $products, $suppose);

if ($report['refused'] !== '') {
    fwrite(STDERR, $report['refused'] . "\n");
    exit(1);
}

echo $apply ? "WRITTEN\n" : "DRY RUN — nothing written. Add --apply to write.\n";

if ($suppose !== []) {
    foreach ($suppose as $idTag => $sources) {
        printf("  supposed rule(s), never recorded: %s ← %s\n", $name((int) $idTag),
            implode(' + ', array_map($name, $sources)));
    }
}

if ($report['tags'] === []) {
    echo "  no tag in play: no rule, no exception, nothing held.\n";
}

foreach ($report['tags'] as $idTag => $plan) {
    $c = Twiza\Solidarity\Domain\Tag\TagInheritance::counts($plan);
    printf("\n%s\n  inherits from   : %s\n  covered         : %d active product(s)\n",
        $name((int) $idTag),
        $plan['sources'] === [] ? 'no category (exceptions only)' : implode(' + ', array_map($name, $plan['sources'])),
        (int) $plan['covered']);
    printf("  add       %4d : %s\n", $c['add'], $ids(array_keys($plan['add'])));
    printf("  adopt     %4d : %s\n", $c['adopt'], $ids(array_keys($plan['adopt'])));
    printf("  remove    %4d : %s\n", $c['remove'], $ids(array_keys($plan['remove'])));
    printf("  let go    %4d : %s\n", count($plan['ledger_drop']), $ids(array_keys($plan['ledger_drop'])));
    printf("  kept (default category) %d : %s\n", $c['kept_default'], $ids($plan['kept_default']));
}

/* ── the shelves ── */
$shelves = $report['shelves'];

foreach ($shelves['refused'] as $why) {
    printf("\nSHELVES REFUSED: %s\n", $why);
}

foreach ($shelves['families'] as $idFamily => $plan) {
    $moves = array_intersect_key($plan['add'], $plan['remove']);
    $fmt = static function (array $pairs): string {
        ksort($pairs);

        return $pairs === [] ? '—' : wordwrap(implode(' ', $pairs), 100, "\n                   ");
    };
    $shelve = $unshelve = $move = [];

    foreach ($plan['add'] as $p => $s) {
        if (!isset($moves[$p])) {
            $shelve[$p] = $p . '→' . $s;
        }
    }

    foreach ($plan['remove'] as $p => $from) {
        $what = $p . '@' . implode('+', array_keys($from)) . ' (' . implode(', ', array_unique($from)) . ')';

        if (isset($moves[$p])) {
            $move[$p] = $p . ' ' . implode('+', array_keys($from)) . '→' . $plan['add'][$p];
        } else {
            $unshelve[$p] = $what;
        }
    }

    $kept = [];

    foreach ($plan['kept_default'] as $p => $s) {
        $kept[$p] = $p . '@' . $s;
    }

    $orphans = [];

    foreach ($plan['orphans'] as $p => $on) {
        $orphans[$p] = $p . '@' . implode('+', $on);
    }

    printf("\n%s — shelves\n  on the family   : %d product(s)\n", $name((int) $idFamily), (int) $plan['members']);
    printf("  shelve    %4d : %s\n", count($shelve), $fmt($shelve));
    printf("  unshelve  %4d : %s\n", count($unshelve), $fmt($unshelve));
    printf("  move      %4d : %s\n", count($move), $fmt($move));
    printf("  kept (default category) %d : %s\n", count($kept), $fmt($kept));
    printf("  orphans (not touched)   %d : %s\n", count($orphans), $fmt($orphans));
}

$t = $report['totals'];
printf("\nTOTAL  add %d · adopt %d · remove %d · let go %d · kept by default %d\n",
    $t['add'], $t['adopt'], $t['remove'], $t['ledger_drop'], $t['kept_default']);
$st = $shelves['totals'];
printf("TOTAL  shelve %d · unshelve %d · move %d · shelf kept by default %d · orphans %d\n",
    $st['shelve'], $st['unshelve'], $st['move'], $st['kept_default'], $st['orphans']);

if ($report['failed'] !== []) {
    printf("FAILED %d:\n  %s\n", count($report['failed']), implode("\n  ", $report['failed']));
    exit(1);
}

exit(0);
