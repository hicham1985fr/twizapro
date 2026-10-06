<?php
/**
 * TWIZA Keywords — saffron is an ingredient, not a type (owner, 2026-10-06: « ok »).
 *
 * The source « Type · Épices » handed « safran / زعفران / saffron » to all 36
 * spices, so a saffron search listed cumin and pepper after the saffron — the
 * argan mistake of D4 again. The three words leave that source and are given
 * to the NAME term « safran »: a product whose name says saffron (the saffron
 * itself, the saffron soaps, creams, smen, khôl) carries them.
 *
 * ONLY THESE THREE WORDS are written to products. The rest of the engine's
 * pending plan (the 4 206 words awaiting the owner) is not touched.
 *
 *   php modules/twizakeywords/bin/saffron-v1.php             dry run
 *   php modules/twizakeywords/bin/saffron-v1.php --apply
 *   php modules/twizakeywords/bin/saffron-v1.php --rollback  sources and tags back as they were
 */
define('_PS_ADMIN_DIR_', '/home/u811419378/domains/twiza.pro/public_html/adminstationa');
require_once dirname(__DIR__, 3) . '/config/config.inc.php';
Module::getInstanceByName('twizakeywords');
while (ob_get_level() > 0) { ob_end_flush(); }

use Twiza\Keywords\Application\KeywordEngine;
use Twiza\Keywords\Domain\KeywordDiff;
use Twiza\Keywords\Domain\SourceType;
use Twiza\Keywords\Infrastructure\SourceRepository;
use Twiza\Keywords\Infrastructure\TagStore;

const KEYS = ['safran', 'zʿfran', 'saffron'];
const WORDS = ['safran', 'زعفران', 'saffron'];
const TERM = 'safran';

$apply = in_array('--apply', $argv, true);
$rollback = in_array('--rollback', $argv, true);
$ledgerPath = __DIR__ . '/saffron-v1.applied.json';
$db = Db::getInstance();
$P = _DB_PREFIX_;
$sources = new SourceRepository();
$tags = new TagStore();

if ($rollback) {
    $L = is_file($ledgerPath) ? json_decode((string) file_get_contents($ledgerPath), true) : null;
    if (!is_array($L)) { exit("Nothing to roll back: no ledger.\n"); }
    foreach ($L['tags_added'] as $t) { $tags->unlink((int) $t['product'], (int) $t['id_tag']); }
    foreach ($L['tags_removed'] as $t) {
        $db->insert('product_tag', ['id_product' => (int) $t['product'], 'id_tag' => (int) $t['id_tag'], 'id_lang' => (int) $t['lang']], false, true, Db::INSERT_IGNORE);
    }
    foreach ($L['rows_added'] as $id) { $sources->remove((int) $id, 0); }
    foreach ($L['rows_removed'] as $id) {
        $db->update('ts_keyword_source', ['removed_at' => null, 'removed_by_employee' => null], '`id_ts_keyword_source` = ' . (int) $id, 0, true);
    }
    foreach (array_unique(array_merge(array_column($L['tags_added'], 'product'), array_column($L['tags_removed'], 'product'))) as $id) { $tags->reindex((int) $id); }
    rename($ledgerPath, $ledgerPath . '.rolled-back-' . date('YmdHis'));
    exit("Rolled back.\n");
}

$idEpices = (int) $db->getValue("SELECT fv.id_feature_value FROM {$P}feature_value fv
    JOIN {$P}feature_value_lang v ON v.id_feature_value = fv.id_feature_value AND v.id_lang = 2
    JOIN {$P}feature_lang fl ON fl.id_feature = fv.id_feature AND fl.id_lang = 2
   WHERE fl.name = 'Type' AND v.value = 'Épices'");
$rows = array_map('intval', array_column((array) $db->executeS("SELECT id_ts_keyword_source FROM {$P}ts_keyword_source
   WHERE source_type = 'feature_value' AND source_id = {$idEpices} AND removed_at IS NULL
     AND word_key IN ('" . implode("','", array_map('pSQL', KEYS)) . "')"), 'id_ts_keyword_source'));
printf("Type · Épices (%d): %d of the three words still on it\n", $idEpices, count($rows));

/* the products concerned: every spice, and every product whose name says saffron */
$spices = array_map('intval', array_column((array) $db->executeS("SELECT DISTINCT id_product FROM {$P}feature_product WHERE id_feature_value = {$idEpices}"), 'id_product'));
$named = array_map('intval', array_column((array) $db->executeS("SELECT DISTINCT pl.id_product FROM {$P}product_lang pl JOIN {$P}product p USING(id_product)
   WHERE p.active = 1 AND pl.name REGEXP '(^|[^[:alpha:]])safran([^[:alpha:]]|$)'"), 'id_product'));
$concerned = array_values(array_unique(array_merge($spices, $named)));
printf("products concerned: %d (spices %d, named saffron %d)\n", count($concerned), count($spices), count($named));

if (!$apply) {
    echo "DRY RUN — add --apply.\n";
    exit;
}

$L = ['applied_at' => date('Y-m-d H:i:s'), 'rows_removed' => [], 'rows_added' => [], 'tags_added' => [], 'tags_removed' => []];
$save = static function () use (&$L, $ledgerPath): void { file_put_contents($ledgerPath, json_encode($L, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE)); };

foreach ($rows as $id) { $L['rows_removed'][] = $id; $save(); $sources->remove($id, 0); }
$term = $sources->termId(TERM);
foreach (WORDS as $w) {
    if ($sources->add(SourceType::NAME_TERM, $term, 0, $w, 0) === '') {
        $L['rows_added'][] = (int) $db->Insert_ID();
        $save();
    }
}

/* the plan for these products, kept to the three words */
$plan = (new KeywordEngine())->plan($concerned);
if ($plan === null) { exit("A provider did not answer: sources changed, NO tag written. Re-run --apply later is not needed; run the engine.\n"); }
$only = new KeywordDiff();
foreach ($plan->add as $p => $byLang) { foreach ($byLang as $lang => $words) { $keep = array_values(array_filter($words, fn($w) => in_array(\Twiza\Keywords\Domain\KeywordPolicy::normalise($w), KEYS, true))); if ($keep) { $only->add[$p][$lang] = $keep; } } }
foreach ($plan->remove as $p => $byKey) { foreach ($byKey as $key => $ids) { if (in_array($key, KEYS, true)) { $only->remove[$p][$key] = $ids; } } }

$before = $tags->current($concerned);
$langOf = [];
foreach ($before as $p => $byKey) { foreach ($byKey as $key => $byLang) { foreach ($byLang as $lang => $idTag) { $langOf[$idTag] = $lang; } } }
foreach ($only->remove as $p => $byKey) { foreach ($byKey as $ids) { foreach ($ids as $idTag) { $L['tags_removed'][] = ['product' => $p, 'id_tag' => $idTag, 'lang' => $langOf[$idTag] ?? 0]; } } }
$save();
$r = (new KeywordEngine())->apply($only, count($only->products()) ?: 1);
$after = $tags->current($concerned);
foreach ($after as $p => $byKey) { foreach (KEYS as $key) { foreach ($byKey[$key] ?? [] as $lang => $idTag) { if (!isset($before[$p][$key][$lang])) { $L['tags_added'][] = ['product' => $p, 'id_tag' => $idTag, 'lang' => $lang]; } } } }
$save();
printf("written: %d products, +%d words, -%d links\n", $r['products'], $r['added'], $r['removed']);
