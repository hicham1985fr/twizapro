<?php
/**
 * ADR-328 §6 (step 5) — « TWIZA Gift » and « TWIZA Design » leave « Nos Univers ».
 *
 * The owner, 2026-10-04: both become collections; a univers is an origin
 * (Boujaad, Zemmour, Fès…), not a commercial line.
 *
 *   TWIZA Gift (201) JOINS « Cadeaux & Coffrets » (209):
 *     · each of its products is put in 209 (through tagProducts — shelves and
 *       the facet cache follow);
 *     · the doors placed inside it are withdrawn (switched off, kept);
 *     · it is switched off — never deleted — and its address answers 301 to
 *       209 (MergedCollections, read by twizatags' actionDispatcher).
 *   TWIZA Design (200) BECOMES a collection: it moves under « Familles
 *     commerciales » (202), last; same id, same address, same products, and
 *     the doors placed inside it stay.
 *
 *   php modules/twizatags/bin/gift-design.php            dry run
 *   php modules/twizatags/bin/gift-design.php --apply
 *   php modules/twizatags/bin/gift-design.php --rollback  puts back exactly what --apply changed
 *
 * The ledger (gift-design.applied.json) keeps every value it changed.
 * Nothing is sent outward; no price is read.
 */
define('_PS_ADMIN_DIR_', '/home/u811419378/domains/twiza.pro/public_html/adminstationa');
chdir('/home/u811419378/domains/twiza.pro/public_html');
require_once 'config/config.inc.php';
Module::getInstanceByName('twizatags');

use Twiza\Tags\Application\TagCatalogueService;
use Twiza\Tags\Infrastructure\FacetCache;
use Twiza\Tags\Infrastructure\MergedCollections;
use Twiza\Tags\Infrastructure\TagRepository;

const GIFT = 201;
const DESIGN = 200;
const GIFTS_COLLECTION = 209;

$apply = in_array('--apply', $argv, true);
$rollback = in_array('--rollback', $argv, true);
$ledgerPath = __DIR__ . '/gift-design.applied.json';
$db = Db::getInstance();
$P = _DB_PREFIX_;
$families = TagRepository::tagRoot();
$universes = TagRepository::universeRoot();

if ($families < 1 || $universes < 1) {
    exit("The tag and univers roots are not configured.\n");
}

$move = static function (int $idCategory, int $idParent, int $position): bool {
    $category = new Category($idCategory);
    $category->id_parent = $idParent;

    if (!$category->update()) {
        return false;
    }

    Db::getInstance()->update('category', ['position' => $position], '`id_category` = ' . $idCategory);
    Category::regenerateEntireNtree();

    return true;
};

if ($rollback) {
    $ledger = is_file($ledgerPath) ? json_decode((string) file_get_contents($ledgerPath), true) : null;

    if (!is_array($ledger)) {
        exit("Nothing to roll back: no ledger.\n");
    }

    MergedCollections::save($ledger['merged_before']);

    $gift = new Category(GIFT);
    $gift->active = (int) $ledger['gift_active'];
    $gift->update();

    foreach ($ledger['placements'] as $id) {
        $db->update('ts_tag_placement', ['active' => 1], '`id_ts_tag_placement` = ' . (int) $id);
    }

    if ($ledger['added'] !== []) {
        (new TagCatalogueService())->tagProducts(GIFTS_COLLECTION, $ledger['added'], false);
    }

    $move(DESIGN, (int) $ledger['design_parent'], (int) $ledger['design_position']);
    FacetCache::invalidate();
    rename($ledgerPath, $ledgerPath . '.rolled-back-' . date('Ymd-His'));
    printf("Rolled back: TWIZA Gift active=%d, %d door(s) back, %d product(s) taken out of 209, TWIZA Design under %d.\n",
        $ledger['gift_active'], count($ledger['placements']), count($ledger['added']), $ledger['design_parent']);
    exit(0);
}

if ($apply && is_file($ledgerPath)) {
    exit("Already applied (ledger present). Run --rollback first.\n");
}

$gift = new Category(GIFT);
$design = new Category(DESIGN);

if ((int) $gift->id_parent !== $universes || (int) $design->id_parent !== $universes) {
    exit(sprintf("Stopped: TWIZA Gift is under %d and TWIZA Design under %d, not under « Nos Univers » (%d).\n",
        $gift->id_parent, $design->id_parent, $universes));
}

$giftProducts = array_map('intval', array_column((array) $db->executeS(
    "SELECT `id_product` FROM `{$P}category_product` WHERE `id_category` = " . GIFT), 'id_product'));
$inGifts = array_map('intval', array_column((array) $db->executeS(
    "SELECT `id_product` FROM `{$P}category_product` WHERE `id_category` = " . GIFTS_COLLECTION), 'id_product'));
$toAdd = array_values(array_diff($giftProducts, $inGifts));
$placements = array_map('intval', array_column((array) $db->executeS(
    "SELECT `id_ts_tag_placement` FROM `{$P}ts_tag_placement` WHERE `id_context` = " . GIFT . ' AND `active` = 1'), 'id_ts_tag_placement'));
$lastFamily = (int) $db->getValue("SELECT MAX(`position`) FROM `{$P}category` WHERE `id_parent` = " . $families);

printf("%s\n", $apply ? 'APPLYING' : 'DRY RUN (add --apply)');
printf("  TWIZA Gift (%d): %d product(s), %d to put in « Cadeaux & Coffrets » (%d); %d door(s) withdrawn; switched off; its address → 301 to %d\n",
    GIFT, count($giftProducts), count($toAdd), GIFTS_COLLECTION, count($placements), GIFTS_COLLECTION);
printf("  TWIZA Design (%d): from « Nos Univers » (%d) to « Familles commerciales » (%d), position %d; same id, address and products\n",
    DESIGN, $universes, $families, $lastFamily + 1);

if (!$apply) {
    exit(0);
}

$ledger = ['applied_at' => date('Y-m-d H:i:s'), 'merged_before' => MergedCollections::map(),
    'gift_active' => (int) $gift->active, 'placements' => $placements, 'added' => [],
    'design_parent' => (int) $design->id_parent, 'design_position' => (int) $design->position];

if ($toAdd !== []) {
    $done = (new TagCatalogueService())->tagProducts(GIFTS_COLLECTION, $toAdd, true);

    if (!$done['ok']) {
        exit('Stopped: ' . $done['message'] . "\n");
    }

    $ledger['added'] = $toAdd;
}

foreach ($placements as $id) {
    $db->update('ts_tag_placement', ['active' => 0, 'updated_by_employee' => 1, 'updated_at' => date('Y-m-d H:i:s')],
        '`id_ts_tag_placement` = ' . $id);
}

$gift->active = 0;

if (!$gift->update()) {
    file_put_contents($ledgerPath, json_encode($ledger, JSON_PRETTY_PRINT));
    exit("Stopped: TWIZA Gift could not be switched off. The ledger is written: --rollback undoes the rest.\n");
}

MergedCollections::save([GIFT => GIFTS_COLLECTION] + MergedCollections::map());

if (!$move(DESIGN, $families, $lastFamily + 1)) {
    file_put_contents($ledgerPath, json_encode($ledger, JSON_PRETTY_PRINT));
    exit("Stopped: TWIZA Design could not be moved. The ledger is written: --rollback undoes the rest.\n");
}

FacetCache::invalidate();
file_put_contents($ledgerPath, json_encode($ledger, JSON_PRETTY_PRINT));
printf("  APPLIED. Ledger: %s\n", basename($ledgerPath));
