<?php
/**
 * « Maison & Décoration » (204) — the Type of the products that had none,
 * before its shelves are made (owner, 2026-10-05: « طبّق رفوف Maison & Décoration »).
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  The shelves range products by their `Type` (ShelfMap, ADR-326); 48 of │
 * │  the family's 125 had none. Each Type below was proposed product by    │
 * │  product from its name AND its description, shown to the owner, and   │
 * │  approved with the shelves. One correction: 2133 is a side table, not  │
 * │  a tray. Thirteen Type values are new (FR, AR, EN).                    │
 * │                                                                        │
 * │  NOT TYPED, ON PURPOSE (questions still with the owner): 1999 « Cadre │
 * │  photo numérique », 1930 « Tapis en cuir » (already typed). The three │
 * │  « Coffret » keep their Type and no shelf, as in every family.         │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * A product that has a Type by the time this runs is left alone: the list
 * completes the Type, it never contradicts it (except 2133, named here).
 *
 *   php …/types-maison-deco.php            dry run
 *   php …/types-maison-deco.php --apply
 *   php …/types-maison-deco.php --rollback  removes what --apply wrote, puts 2133 back
 */
define('_PS_ADMIN_DIR_', '/home/u811419378/domains/twiza.pro/public_html/adminstationa');
require_once dirname(__DIR__, 4) . '/config/config.inc.php';

const FEATURE_TYPE = 7;
const LANG_FR = 2;

/* The new values: FR => [ar, en]. */
const NEW_VALUES = [
    'Tableau' => ['لوحة', 'Painting'], 'Bougie' => ['شمعة', 'Candle'], 'Boîte' => ['علبة', 'Box'],
    'Porte-menu' => ['حامل قائمة الطعام', 'Menu holder'], 'Salon' => ['صالون', 'Lounge set'],
    'Fauteuil' => ['أريكة فردية', 'Armchair'], 'Salle à manger' => ['طقم غرفة الطعام', 'Dining set'],
    'Pouf' => ['بوف', 'Pouf'], 'Table' => ['طاولة', 'Table'], 'Banc' => ['مقعد', 'Bench'],
    'Revêtement' => ['تكسية', 'Tiling'], 'Tajine' => ['طاجين', 'Tagine'], 'Ustensile' => ['أدوات المطبخ', 'Utensils'],
];

/* id_product => Type (FR), as approved. */
const TYPES = [
    1584 => 'Coussin', 1585 => 'Coussin', 1586 => 'Coussin', 1587 => 'Coussin', 1950 => 'Coussin', 1562 => 'Coussin', 1588 => 'Coussin',
    2034 => 'Panier', 2031 => 'Panier', 2032 => 'Panier',
    1742 => 'Tableau', 1743 => 'Tableau', 1744 => 'Tableau', 1745 => 'Tableau', 2016 => 'Tableau', 1973 => 'Tableau', 1996 => 'Tableau', 1997 => 'Tableau',
    2035 => 'Bougie', 2036 => 'Bougie', 2037 => 'Bougie', 2038 => 'Bougie', 2039 => 'Bougie',
    1915 => 'Boîte', 1916 => 'Boîte', 1929 => 'Boîte', 1912 => 'Porte-menu',
    1707 => 'Salon', 1708 => 'Salon', 1709 => 'Salon', 1710 => 'Salon', 1868 => 'Salon', 1870 => 'Salon',
    1871 => 'Fauteuil', 1869 => 'Salle à manger', 1873 => 'Salle à manger', 1624 => 'Pouf', 2068 => 'Banc',
    2065 => 'Revêtement', 2066 => 'Revêtement', 2067 => 'Revêtement',
    2134 => 'Plateau', 2069 => 'Plateau', 1771 => 'Nappe', 2137 => 'Gourde', 2135 => 'Tajine', 1884 => 'Ustensile',
];

/* The one correction: a side table typed « Plateau ». */
const RETYPE = [2133 => ['from' => 'Plateau', 'to' => 'Table']];

$apply = in_array('--apply', $argv, true);
$rollback = in_array('--rollback', $argv, true);
$ledgerPath = __DIR__ . '/types-maison-deco.applied.json';
$db = Db::getInstance();
$P = _DB_PREFIX_;

$valueId = static function (string $fr) use ($db, $P): int {
    return (int) $db->getValue("SELECT fv.id_feature_value FROM `{$P}feature_value` fv
        JOIN `{$P}feature_value_lang` l ON l.id_feature_value = fv.id_feature_value AND l.id_lang = " . LANG_FR . "
        WHERE fv.id_feature = " . FEATURE_TYPE . " AND fv.custom = 0 AND l.value = '" . pSQL($fr) . "' ORDER BY fv.id_feature_value");
};
$typeOf = static function (int $id) use ($db, $P): array {
    return array_map('intval', array_column((array) $db->executeS("SELECT id_feature_value FROM `{$P}feature_product`
        WHERE id_feature = " . FEATURE_TYPE . " AND id_product = {$id}"), 'id_feature_value'));
};

if ($rollback) {
    $ledger = is_file($ledgerPath) ? json_decode((string) file_get_contents($ledgerPath), true) : null;
    if (!is_array($ledger)) {
        exit("Nothing to roll back: no ledger.\n");
    }
    foreach ($ledger['written'] as $w) {
        $db->delete('feature_product', 'id_feature = ' . FEATURE_TYPE . ' AND id_product = ' . (int) $w['product'] . ' AND id_feature_value = ' . (int) $w['value']);
    }
    foreach ($ledger['retyped'] as $r) {
        $db->delete('feature_product', 'id_feature = ' . FEATURE_TYPE . ' AND id_product = ' . (int) $r['product'] . ' AND id_feature_value = ' . (int) $r['to']);
        $db->insert('feature_product', ['id_feature' => FEATURE_TYPE, 'id_product' => (int) $r['product'], 'id_feature_value' => (int) $r['from']]);
    }
    foreach ($ledger['created_values'] as $v) {
        if ((int) $db->getValue("SELECT COUNT(*) FROM `{$P}feature_product` WHERE id_feature_value = " . (int) $v) === 0) {
            (new FeatureValue((int) $v))->delete();
        }
    }
    rename($ledgerPath, $ledgerPath . '.rolled-back-' . date('Ymd-His'));
    printf("Rolled back: %d Type(s) removed, %d retype(s) undone, %d new value(s) deleted when unused.\n",
        count($ledger['written']), count($ledger['retyped']), count($ledger['created_values']));
    exit(0);
}

if ($apply && is_file($ledgerPath)) {
    exit("Already applied (ledger present). Run --rollback first.\n");
}

$inFamily = array_map('intval', array_column((array) $db->executeS("SELECT id_product FROM `{$P}category_product` WHERE id_category = 204"), 'id_product'));
$plan = [];
$skipped = [];

foreach (TYPES as $id => $type) {
    if (!in_array($id, $inFamily, true)) {
        $skipped[] = "$id (not in the family any more)";
    } elseif ($typeOf($id) !== []) {
        $skipped[] = "$id (has a Type now)";
    } else {
        $plan[$id] = $type;
    }
}

$retype = [];
foreach (RETYPE as $id => $r) {
    $current = $typeOf($id);
    if ($current === [$valueId($r['from'])]) {
        $retype[$id] = $r;
    } else {
        $skipped[] = "$id (its Type is no longer « {$r['from']} »)";
    }
}

$missing = array_values(array_filter(array_keys(NEW_VALUES), static function ($v) use ($valueId) { return $valueId($v) < 1; }));
$count = array_count_values($plan);
arsort($count);

printf("%s\n  new Type values to create: %s\n  products to type: %d — %s\n  retype: %s\n  skipped: %s\n",
    $apply ? 'APPLYING' : 'DRY RUN (add --apply)', $missing ? implode(', ', $missing) : 'none', count($plan),
    implode(', ', array_map(static function ($t, $n) { return "$t $n"; }, array_keys($count), $count)),
    $retype ? implode(', ', array_map(static function ($id, $r) { return "$id {$r['from']} → {$r['to']}"; }, array_keys($retype), $retype)) : 'none',
    $skipped ? implode('; ', $skipped) : 'none');

if (!$apply) {
    exit(0);
}

$ledger = ['applied_at' => date('Y-m-d H:i:s'), 'created_values' => [], 'written' => [], 'retyped' => []];
$save = static function () use (&$ledger, $ledgerPath): void {
    if (file_put_contents($ledgerPath, json_encode($ledger, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE)) === false) {
        exit("STOPPED: the ledger could not be written.\n");
    }
};
$save();

$languages = Language::getLanguages(false);
foreach ($missing as $fr) {
    $value = new FeatureValue();
    $value->id_feature = FEATURE_TYPE;
    $value->custom = 0;
    foreach ($languages as $l) {
        $iso = strtolower((string) $l['iso_code']);
        $value->value[(int) $l['id_lang']] = $iso === 'ar' ? NEW_VALUES[$fr][0] : ($iso === 'en' ? NEW_VALUES[$fr][1] : $fr);
    }
    if (!$value->add()) {
        exit("STOPPED: the value « $fr » could not be created. The ledger holds what was done.\n");
    }
    $ledger['created_values'][] = (int) $value->id;
    $save();
}

foreach ($plan as $id => $type) {
    $v = $valueId($type);
    $ledger['written'][] = ['product' => $id, 'value' => $v];
    $save();
    $db->insert('feature_product', ['id_feature' => FEATURE_TYPE, 'id_product' => $id, 'id_feature_value' => $v], false, true, Db::INSERT_IGNORE);
}

foreach ($retype as $id => $r) {
    $from = $valueId($r['from']);
    $to = $valueId($r['to']);
    $ledger['retyped'][] = ['product' => $id, 'from' => $from, 'to' => $to];
    $save();
    $db->delete('feature_product', 'id_feature = ' . FEATURE_TYPE . " AND id_product = {$id} AND id_feature_value = {$from}");
    $db->insert('feature_product', ['id_feature' => FEATURE_TYPE, 'id_product' => $id, 'id_feature_value' => $to]);
}

printf("  APPLIED: %d value(s) created, %d product(s) typed, %d retyped. Ledger: %s\n",
    count($ledger['created_values']), count($ledger['written']), count($ledger['retyped']), basename($ledgerPath));
