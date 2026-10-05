<?php
/**
 * ADR-331 step 3 — the owner's option 1 (2026-10-05): a univers admits product
 * types beside its categories. « زرابي أزيلال يقبل نوع زربية فقط ».
 *
 * The five carpet univers stop admitting « Univers du Tapis » (134) — a
 * boucherouite sits in it — and admit the types their craft is known for;
 * « Cuivre de Fès » keeps « Univers du Cuivre » (133) and admits the matter
 * « Cuivre ». Types are found by their feature's name and their value, never
 * by an id. Everything stays editable in the univers screen.
 *
 *   php modules/twizauniverse/bin/univers-types.php            dry run
 *   php modules/twizauniverse/bin/univers-types.php --apply
 *   php modules/twizauniverse/bin/univers-types.php --rollback  puts back exactly what --apply changed
 *
 * This script changes what each univers ADMITS; it writes no membership.
 * The rule is then run by bin/membership.php. Nothing is sent outward.
 */
define('_PS_ADMIN_DIR_', '/home/u811419378/domains/twiza.pro/public_html/adminstationa');
chdir('/home/u811419378/domains/twiza.pro/public_html');
require_once 'config/config.inc.php';
Module::getInstanceByName('twizauniverse');

use Twiza\Universe\Universe\Infrastructure\UniverseRepository;

const PLAN = [
    'tapis-de-boujaad' => ['types' => [['Type', 'Zerbia']], 'drop' => [134]],
    'tissage-zemmour-khemisset' => ['types' => [['Type', 'Zerbia'], ['Type', 'Hanbel']], 'drop' => [134]],
    'tapis-d-azilal' => ['types' => [['Type', 'Zerbia']], 'drop' => [134]],
    'tapis-beni-ouarain' => ['types' => [['Type', 'Zerbia']], 'drop' => [134]],
    'tapis-de-taznakht' => ['types' => [['Type', 'Zerbia'], ['Type', 'Hanbel']], 'drop' => [134]],
    'cuivre-de-fes' => ['types' => [['Matière', 'Cuivre']], 'drop' => []],
];

$apply = in_array('--apply', $argv, true);
$rollback = in_array('--rollback', $argv, true);
$ledgerPath = __DIR__ . '/univers-types.applied.json';
$repo = new UniverseRepository();
$idLang = (int) Configuration::get('PS_LANG_DEFAULT');

if ($rollback) {
    $ledger = is_file($ledgerPath) ? json_decode((string) file_get_contents($ledgerPath), true) : null;

    if (!is_array($ledger)) {
        exit("Nothing to roll back: no ledger.\n");
    }

    foreach ($ledger['before'] as $id => $b) {
        $repo->setFeatures((int) $id, $b['types']);
        $repo->setCategories((int) $id, $b['categories']);
    }

    rename($ledgerPath, $ledgerPath . '.rolled-back-' . date('Ymd-His'));
    printf("Rolled back: %d univers admit again what they admitted before.\n", count($ledger['before']));
    exit(0);
}

if ($apply && is_file($ledgerPath)) {
    exit("Already applied (ledger present). Run --rollback first.\n");
}

$valueId = static function (string $feature, string $value) use ($idLang): int {
    return (int) Db::getInstance()->getValue('SELECT fv.`id_feature_value`
          FROM `' . _DB_PREFIX_ . 'feature_value` fv
          JOIN `' . _DB_PREFIX_ . 'feature_lang` fl ON fl.`id_feature` = fv.`id_feature` AND fl.`id_lang` = ' . $idLang . '
          JOIN `' . _DB_PREFIX_ . 'feature_value_lang` fvl ON fvl.`id_feature_value` = fv.`id_feature_value` AND fvl.`id_lang` = ' . $idLang . '
         WHERE fv.`custom` = 0 AND fl.`name` = \'' . pSQL($feature) . '\' AND fvl.`value` = \'' . pSQL($value) . '\'
         ORDER BY fv.`id_feature_value`');
};

$todo = [];

foreach (PLAN as $code => $p) {
    $id = $repo->idByCode($code);

    if ($id < 1) {
        exit("Stopped: no univers « $code ».\n");
    }

    $types = [];

    foreach ($p['types'] as [$feature, $value]) {
        $v = $valueId($feature, $value);

        if ($v < 1) {
            exit("Stopped: no product type « $feature : $value ».\n");
        }

        $types[] = $v;
    }

    $before = ['types' => $repo->features($id), 'categories' => $repo->categories($id)];
    $after = ['types' => array_values(array_unique(array_merge($before['types'], $types))),
        'categories' => array_values(array_diff($before['categories'], $p['drop']))];
    $todo[$id] = ['code' => $code, 'before' => $before, 'after' => $after];
}

printf("%s\n", $apply ? 'APPLYING' : 'DRY RUN (add --apply)');

foreach ($todo as $id => $t) {
    printf("  %-26s types %s → %s | categories %s → %s\n", $t['code'], json_encode($t['before']['types']), json_encode($t['after']['types']),
        json_encode($t['before']['categories']), json_encode($t['after']['categories']));
}

if (!$apply) {
    exit(0);
}

file_put_contents($ledgerPath, json_encode(['applied_at' => date('Y-m-d H:i:s'),
    'before' => array_map(static function (array $t): array { return $t['before']; }, $todo)], JSON_PRETTY_PRINT));

foreach ($todo as $id => $t) {
    $repo->setFeatures($id, $t['after']['types']);
    $repo->setCategories($id, $t['after']['categories']);
}

printf("  APPLIED. Ledger: %s. Next: bin/membership.php (dry run).\n", basename($ledgerPath));
