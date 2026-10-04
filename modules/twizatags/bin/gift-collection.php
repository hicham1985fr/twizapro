<?php
/**
 * ADR-328 §6, amended — « TWIZA Gift » becomes a collection of its own.
 *
 * The owner, 2026-10-04: « اجعل TWIZA Gift مجموعة مستقلة ». Step 5 had
 * merged it into « Cadeaux & Coffrets » (gift-design.php); this undoes the
 * merge for TWIZA Gift only and treats it as TWIZA Design was treated:
 *   · the 301 to « Cadeaux & Coffrets » is lifted (MergedCollections);
 *   · it moves from « Nos Univers » to « Familles commerciales », last; same
 *     id, address and product (1244 stays in « Cadeaux & Coffrets » too);
 *   · it is switched on again;
 *   · the doors step 5 switched off inside it are switched back on.
 * TWIZA Design is not touched.
 *
 *   php modules/twizatags/bin/gift-collection.php            dry run
 *   php modules/twizatags/bin/gift-collection.php --apply
 *   php modules/twizatags/bin/gift-collection.php --rollback  puts back exactly what --apply changed
 *
 * Nothing is sent outward; no price is read.
 */
define('_PS_ADMIN_DIR_', '/home/u811419378/domains/twiza.pro/public_html/adminstationa');
chdir('/home/u811419378/domains/twiza.pro/public_html');
require_once 'config/config.inc.php';
Module::getInstanceByName('twizatags');

use Twiza\Tags\Infrastructure\FacetCache;
use Twiza\Tags\Infrastructure\MergedCollections;
use Twiza\Tags\Infrastructure\TagRepository;

const GIFT = 201;

$apply = in_array('--apply', $argv, true);
$rollback = in_array('--rollback', $argv, true);
$ledgerPath = __DIR__ . '/gift-collection.applied.json';
$stepFive = __DIR__ . '/gift-design.applied.json';
$db = Db::getInstance();
$families = TagRepository::tagRoot();

$move = static function (int $idCategory, int $idParent, int $position): bool {
    $category = new Category($idCategory);
    $category->id_parent = $idParent;

    if (!$category->update()) {
        return false;
    }

    /* Both tables: the back office reads category_shop, the bar reads category. */
    Db::getInstance()->update('category', ['position' => $position], '`id_category` = ' . $idCategory);
    Db::getInstance()->update('category_shop', ['position' => $position], '`id_category` = ' . $idCategory);
    Category::regenerateEntireNtree();

    return true;
};

$setPlacements = static function (array $ids, int $active) use ($db): void {
    foreach ($ids as $id) {
        $db->update('ts_tag_placement', ['active' => $active, 'updated_by_employee' => 1, 'updated_at' => date('Y-m-d H:i:s')],
            '`id_ts_tag_placement` = ' . (int) $id);
    }
};

if ($rollback) {
    $ledger = is_file($ledgerPath) ? json_decode((string) file_get_contents($ledgerPath), true) : null;

    if (!is_array($ledger)) {
        exit("Nothing to roll back: no ledger.\n");
    }

    $setPlacements($ledger['placements'], 0);
    $gift = new Category(GIFT);
    $gift->active = (int) $ledger['active'];
    $gift->update();
    $move(GIFT, (int) $ledger['parent'], (int) $ledger['position']);
    MergedCollections::save($ledger['merged_before']);
    FacetCache::invalidate();
    rename($ledgerPath, $ledgerPath . '.rolled-back-' . date('Ymd-His'));
    printf("Rolled back: TWIZA Gift under %d, active=%d, merged again into %s.\n",
        $ledger['parent'], $ledger['active'], json_encode($ledger['merged_before']));
    exit(0);
}

if ($apply && is_file($ledgerPath)) {
    exit("Already applied (ledger present). Run --rollback first.\n");
}

$gift = new Category(GIFT);

if ((int) $gift->id_parent === $families) {
    exit("TWIZA Gift is already a collection.\n");
}

$placements = [];

if (is_file($stepFive)) {
    $five = json_decode((string) file_get_contents($stepFive), true);
    $placements = array_map('intval', (array) ($five['placements'] ?? []));
}

$lastFamily = (int) $db->getValue('SELECT MAX(`position`) FROM `' . _DB_PREFIX_ . 'category` WHERE `id_parent` = ' . $families);
$merged = MergedCollections::map();

printf("%s\n", $apply ? 'APPLYING' : 'DRY RUN (add --apply)');
printf("  TWIZA Gift (%d): from %d to « Familles commerciales » (%d), position %d; switched on; its 301 lifted; %d door(s) back on\n",
    GIFT, $gift->id_parent, $families, $lastFamily + 1, count($placements));

if (!$apply) {
    exit(0);
}

$ledger = ['applied_at' => date('Y-m-d H:i:s'), 'merged_before' => $merged, 'active' => (int) $gift->active,
    'parent' => (int) $gift->id_parent, 'position' => (int) $gift->position, 'placements' => $placements];
file_put_contents($ledgerPath, json_encode($ledger, JSON_PRETTY_PRINT));

unset($merged[GIFT]);
MergedCollections::save($merged);

if (!$move(GIFT, $families, $lastFamily + 1)) {
    exit("Stopped: TWIZA Gift could not be moved. The ledger is written: --rollback undoes the rest.\n");
}

$gift = new Category(GIFT);
$gift->active = 1;

if (!$gift->update()) {
    exit("Stopped: TWIZA Gift could not be switched on. The ledger is written: --rollback undoes the rest.\n");
}

$setPlacements($placements, 1);
FacetCache::invalidate();
printf("  APPLIED. Ledger: %s\n", basename($ledgerPath));
