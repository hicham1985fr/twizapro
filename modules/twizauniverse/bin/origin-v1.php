<?php
/**
 * ADR-331 step 3b — the « Origine » filter (shown by the theme as « Univers »)
 * starts mirroring the univers.
 *
 *   · the feature is found by its name, « Origine », and recorded
 *     (TS_UNIVERSE_ORIGIN_FEATURE);
 *   · the five existing values are adopted by the five carpet univers, their
 *     names kept (Boujaad, Khémisset, Azilal, Beni Ouarain, Taznakht);
 *   · the first sync then makes the filter equal to the univers' members.
 *     « Cuivre de Fès » gets its value when it has its first member.
 *
 * A product carrying « Origine » without being in that univers loses it — on
 * 2026-10-05 one: #2004 « Miel de Daghmous » (Origine = Azilal), a honey that
 * does not belong in « Tapis d'Azilal » and would show among its rugs under
 * the « Univers » filter. The ledger keeps every « Origine » row as it was.
 *
 *   php modules/twizauniverse/bin/origin-v1.php            dry run
 *   php modules/twizauniverse/bin/origin-v1.php --apply
 *   php modules/twizauniverse/bin/origin-v1.php --rollback  puts every « Origine » row, value and mapping back
 *
 * Nothing is sent outward; no price is read.
 */
define('_PS_ADMIN_DIR_', '/home/u811419378/domains/twiza.pro/public_html/adminstationa');
chdir('/home/u811419378/domains/twiza.pro/public_html');
require_once 'config/config.inc.php';
Module::getInstanceByName('twizauniverse');

use Twiza\Universe\Universe\Domain\OriginPlan;
use Twiza\Universe\Universe\Infrastructure\OriginSync;
use Twiza\Universe\Universe\Infrastructure\UniverseRepository;

const ADOPT = [
    'tapis-de-boujaad' => 'Boujaad',
    'tissage-zemmour-khemisset' => 'Khémisset',
    'tapis-d-azilal' => 'Azilal',
    'tapis-beni-ouarain' => 'Beni Ouarain',
    'tapis-de-taznakht' => 'Taznakht',
];

$apply = in_array('--apply', $argv, true);
$rollback = in_array('--rollback', $argv, true);
$ledgerPath = __DIR__ . '/origin-v1.applied.json';
$db = Db::getInstance();
$P = _DB_PREFIX_;
$repo = new UniverseRepository();
$idLang = (int) Configuration::get('PS_LANG_DEFAULT');

if ($rollback) {
    $ledger = is_file($ledgerPath) ? json_decode((string) file_get_contents($ledgerPath), true) : null;

    if (!is_array($ledger)) {
        exit("Nothing to roll back: no ledger.\n");
    }

    $feature = (int) $ledger['feature'];
    $db->delete('feature_product', '`id_feature` = ' . $feature);

    foreach ($ledger['rows'] as $row) {
        $db->insert('feature_product', ['id_feature' => $feature, 'id_product' => (int) $row['id_product'],
            'id_feature_value' => (int) $row['id_feature_value']]);
    }

    $before = array_map('intval', $ledger['values']);

    foreach (array_map('intval', array_column((array) $db->executeS('SELECT `id_feature_value` FROM `' . $P . 'feature_value` WHERE `id_feature` = '
        . $feature), 'id_feature_value')) as $value) {
        if (!in_array($value, $before, true)) {
            (new FeatureValue($value))->delete();
        }
    }

    foreach ($ledger['mapping'] as $id => $value) {
        $db->update('ts_universe', ['id_feature_value' => $value === null ? null : (int) $value], '`id_ts_universe` = ' . (int) $id, 0, true);
    }

    Configuration::updateValue(OriginSync::CFG_FEATURE, (string) $ledger['config']);
    OriginSync::invalidateFacets();
    rename($ledgerPath, $ledgerPath . '.rolled-back-' . date('Ymd-His'));
    printf("Rolled back: %d « Origine » row(s) as they were, the mapping and the setting.\n", count($ledger['rows']));
    exit(0);
}

if ($apply && is_file($ledgerPath)) {
    exit("Already applied (ledger present). Run --rollback first.\n");
}

$feature = (int) $db->getValue('SELECT `id_feature` FROM `' . $P . 'feature_lang` WHERE `id_lang` = ' . $idLang . ' AND `name` = \'Origine\'');

if ($feature < 1) {
    exit("Stopped: no product feature named « Origine ».\n");
}

$mapping = [];

foreach (ADOPT as $code => $name) {
    $id = $repo->idByCode($code);
    $value = (int) $db->getValue('SELECT fv.`id_feature_value` FROM `' . $P . 'feature_value` fv
          JOIN `' . $P . 'feature_value_lang` fvl ON fvl.`id_feature_value` = fv.`id_feature_value` AND fvl.`id_lang` = ' . $idLang . '
         WHERE fv.`id_feature` = ' . $feature . ' AND fvl.`value` = \'' . pSQL($name) . '\'');

    if ($id < 1 || $value < 1) {
        exit("Stopped: « $code » or the value « $name » is missing.\n");
    }

    $mapping[$id] = $value;
}

printf("%s\n  feature « Origine » = %d\n", $apply ? 'APPLYING' : 'DRY RUN (add --apply)', $feature);

foreach ($mapping as $id => $value) {
    $u = $repo->get($id, $idLang);
    $members = array_map('intval', array_column($repo->products($id), 'id_product'));
    $carrying = array_map('intval', array_column((array) $db->executeS('SELECT `id_product` FROM `' . $P . 'feature_product` WHERE `id_feature` = '
        . $feature . ' AND `id_feature_value` = ' . $value), 'id_product'));
    $plan = OriginPlan::of($members, $carrying, (int) $u['active'] === 1);
    printf("  %-28s ← value %d · carry it: %s · +%s -%s\n", $u['name'], $value, json_encode($carrying), json_encode($plan->add), json_encode($plan->remove));
}

if (!$apply) {
    exit(0);
}

$ledger = [
    'applied_at' => date('Y-m-d H:i:s'),
    'feature' => $feature,
    'config' => (string) Configuration::get(OriginSync::CFG_FEATURE),
    'rows' => (array) $db->executeS('SELECT `id_product`, `id_feature_value` FROM `' . $P . 'feature_product` WHERE `id_feature` = ' . $feature),
    'values' => array_column((array) $db->executeS('SELECT `id_feature_value` FROM `' . $P . 'feature_value` WHERE `id_feature` = ' . $feature), 'id_feature_value'),
    'mapping' => array_column((array) $db->executeS('SELECT `id_ts_universe`, `id_feature_value` FROM `' . $P . 'ts_universe`'), 'id_feature_value', 'id_ts_universe'),
];
file_put_contents($ledgerPath, json_encode($ledger, JSON_PRETTY_PRINT));

Configuration::updateValue(OriginSync::CFG_FEATURE, (string) $feature);

foreach ($mapping as $id => $value) {
    $db->update('ts_universe', ['id_feature_value' => $value], '`id_ts_universe` = ' . $id);
}

$result = (new OriginSync())->sync();
printf("  APPLIED: +%d -%d, %d value(s) created. Ledger: %s\n", $result['added'], $result['removed'], $result['values_created'], basename($ledgerPath));
