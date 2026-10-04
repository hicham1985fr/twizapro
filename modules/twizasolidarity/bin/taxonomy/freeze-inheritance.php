<?php
/**
 * ADR-328 step 1 — inheritance is retired; its links are KEPT.
 *
 * A main tag is a collection that an employee fills directly. Every link
 * ADR-323's engine holds becomes an ordinary link, exactly where it is:
 *   · each live rule is withdrawn (by employee 1, now) — WITHOUT the
 *     engine's take-back: this script writes the rows itself;
 *   · each live ledger row is released with reason `adr328_frozen`, so the
 *     engine holds nothing and can take nothing back;
 *   · each live exception (include / exclude) is withdrawn: with no rule,
 *     an include means nothing and an exclude protects against nothing.
 * Not one `category_product` row is written: the script counts the family
 * and shelf links before and after, and stops the apply if they differ.
 *
 * With no rule, no ledger and no exception, the engine's family plan is
 * empty on every product save; the shelves (ADR-326) still follow each
 * product's family link and Type, as before.
 *
 * The copper products rule 203 ← 133 brought into « Tapis & Textile » are
 * listed (copper-in-tapis.csv) for the owner, never moved here.
 *
 *   php modules/twizasolidarity/bin/taxonomy/freeze-inheritance.php            dry run
 *   php modules/twizasolidarity/bin/taxonomy/freeze-inheritance.php --apply
 *   php modules/twizasolidarity/bin/taxonomy/freeze-inheritance.php --rollback  puts back exactly what --apply changed
 *
 * The ledger (freeze-inheritance.applied.json) lists the rule, ledger and
 * exception ids it changed. Nothing is sent outward.
 */
define('_PS_ADMIN_DIR_', '/home/u811419378/domains/twiza.pro/public_html/adminstationa');
chdir('/home/u811419378/domains/twiza.pro/public_html');
require_once 'config/config.inc.php';

$apply = in_array('--apply', $argv, true);
$rollback = in_array('--rollback', $argv, true);
$ledgerPath = __DIR__ . '/freeze-inheritance.applied.json';
$csvPath = __DIR__ . '/copper-in-tapis.csv';
$db = Db::getInstance();
$P = _DB_PREFIX_;
$EMPLOYEE = 1;
$REASON = 'adr328_frozen';
$TAG_ROOT = 202;

$ids = static function (array $list): string {
    return implode(',', array_map('intval', $list ?: [0]));
};

/* Every link a family or a shelf holds, as one fingerprint. */
$links = static function () use ($db, $P, $TAG_ROOT): array {
    $row = $db->getRow("SELECT COUNT(*) AS n, COALESCE(SUM(CRC32(CONCAT(cp.`id_category`, ':', cp.`id_product`))), 0) AS h
        FROM `{$P}category_product` cp
        JOIN `{$P}category` c ON c.`id_category` = cp.`id_category`
        JOIN `{$P}category` root ON root.`id_category` = {$TAG_ROOT}
       WHERE c.`nleft` > root.`nleft` AND c.`nright` < root.`nright`");

    return ['n' => (int) $row['n'], 'h' => (string) $row['h']];
};

if ($rollback) {
    $ledger = is_file($ledgerPath) ? json_decode((string) file_get_contents($ledgerPath), true) : null;

    if (!is_array($ledger)) {
        exit("Nothing to roll back: no ledger.\n");
    }

    $db->execute("UPDATE `{$P}ts_tag_rule` SET `active` = 1 WHERE `id_ts_tag_rule` IN (" . $ids($ledger['rules']) . ')');
    $db->execute("UPDATE `{$P}ts_tag_inherited` SET `active` = 1, `released_at` = NULL, `release_reason` = NULL
        WHERE `release_reason` = '{$REASON}' AND `id_ts_tag_inherited` IN (" . $ids($ledger['held']) . ')');
    $db->execute("UPDATE `{$P}ts_tag_product_override` SET `active` = 1, `withdrawn_by_employee` = NULL, `withdrawn_at` = NULL
        WHERE `id_ts_tag_product_override` IN (" . $ids($ledger['overrides']) . ')');

    /* A rule's withdrawal stamp is put back as it was before the freeze. */
    foreach ($ledger['rule_stamps'] as $id => $stamp) {
        $db->update('ts_tag_rule', ['withdrawn_by_employee' => $stamp['by'] === null ? null : (int) $stamp['by'],
            'withdrawn_at' => $stamp['at'] === null ? null : pSQL($stamp['at'])], '`id_ts_tag_rule` = ' . (int) $id, 0, true);
    }

    rename($ledgerPath, $ledgerPath . '.rolled-back-' . date('Ymd-His'));
    printf("Rolled back: %d rule(s), %d ledger row(s), %d exception(s) live again.\n",
        count($ledger['rules']), count($ledger['held']), count($ledger['overrides']));
    exit(0);
}

if ($apply && is_file($ledgerPath)) {
    exit("Already applied (ledger present). Run --rollback first.\n");
}

$rules = (array) $db->executeS("SELECT `id_ts_tag_rule` AS id, `id_category_tag` AS tag, `id_category_source` AS src,
        `withdrawn_by_employee` AS by_, `withdrawn_at` AS at_
   FROM `{$P}ts_tag_rule` WHERE `active` = 1 ORDER BY `id_ts_tag_rule`");
$held = (array) $db->executeS("SELECT `id_ts_tag_inherited` AS id, `id_category_tag` AS tag, `origin`
   FROM `{$P}ts_tag_inherited` WHERE `active` = 1");
$overrides = (array) $db->executeS("SELECT `id_ts_tag_product_override` AS id, `mode`
   FROM `{$P}ts_tag_product_override` WHERE `active` = 1");

/* The copper list: products rule 203 ← 133 added, with their other families. */
$copper = (array) $db->executeS("SELECT i.`id_product`, pl.`name`,
        (SELECT GROUP_CONCAT(fvl.`value`) FROM `{$P}feature_product` fp
           JOIN `{$P}feature_value_lang` fvl ON fvl.`id_feature_value` = fp.`id_feature_value` AND fvl.`id_lang` = 2
          WHERE fp.`id_product` = i.`id_product` AND fp.`id_feature` = 7) AS type,
        (SELECT GROUP_CONCAT(cl.`name` ORDER BY c.`position` SEPARATOR ' ; ') FROM `{$P}category_product` cp
           JOIN `{$P}category` c ON c.`id_category` = cp.`id_category` AND c.`id_parent` = {$TAG_ROOT} AND c.`id_category` <> 203
           JOIN `{$P}category_lang` cl ON cl.`id_category` = c.`id_category` AND cl.`id_lang` = 2 AND cl.`id_shop` = 1
          WHERE cp.`id_product` = i.`id_product`) AS other_families
   FROM `{$P}ts_tag_inherited` i
   JOIN `{$P}product_lang` pl ON pl.`id_product` = i.`id_product` AND pl.`id_lang` = 2 AND pl.`id_shop` = 1
  WHERE i.`active` = 1 AND i.`id_category_tag` = 203 AND i.`id_category_source` = 133 AND i.`origin` = 'added'
  ORDER BY i.`id_product`");

$byOrigin = array_count_values(array_column($held, 'origin'));
$byMode = array_count_values(array_column($overrides, 'mode'));

printf("%s\n", $apply ? 'APPLYING' : 'DRY RUN (add --apply)');
printf("  rules withdrawn, links kept: %d\n", count($rules));

foreach ($rules as $r) {
    printf("    #%d  %d <- %d\n", $r['id'], $r['tag'], $r['src']);
}

printf("  ledger rows released (%s): %d — %d added, %d adopted\n", $REASON, count($held),
    $byOrigin['added'] ?? 0, $byOrigin['adopted'] ?? 0);
printf("  exceptions withdrawn: %d — %d include, %d exclude\n", count($overrides),
    $byMode['include'] ?? 0, $byMode['exclude'] ?? 0);
printf("  copper products in « Tapis & Textile » listed: %d (%s)\n", count($copper), basename($csvPath));

$fh = fopen($csvPath, 'w');
fwrite($fh, "\xEF\xBB\xBF");
fputcsv($fh, ['id_product', 'name_fr', 'type', 'other_families', 'proposal']);

foreach ($copper as $c) {
    fputcsv($fh, [(int) $c['id_product'], $c['name'], (string) $c['type'], (string) $c['other_families'],
        $c['other_families'] ? 'retirer de Tapis & Textile' : 'choisir une famille']);
}

fclose($fh);

if (!$apply) {
    exit(0);
}

$before = $links();
$now = date('Y-m-d H:i:s');
$ledger = ['applied_at' => $now, 'links_before' => $before, 'rules' => array_map('intval', array_column($rules, 'id')),
    'rule_stamps' => [], 'held' => array_map('intval', array_column($held, 'id')),
    'overrides' => array_map('intval', array_column($overrides, 'id'))];

foreach ($rules as $r) {
    $ledger['rule_stamps'][(int) $r['id']] = ['by' => $r['by_'], 'at' => $r['at_']];
}

$db->execute('START TRANSACTION');
$ok = $db->execute("UPDATE `{$P}ts_tag_rule` SET `active` = 0, `withdrawn_by_employee` = {$EMPLOYEE}, `withdrawn_at` = '{$now}'
        WHERE `id_ts_tag_rule` IN (" . $ids($ledger['rules']) . ')')
    && $db->execute("UPDATE `{$P}ts_tag_inherited` SET `active` = 0, `released_at` = '{$now}', `release_reason` = '{$REASON}'
        WHERE `id_ts_tag_inherited` IN (" . $ids($ledger['held']) . ')')
    && $db->execute("UPDATE `{$P}ts_tag_product_override` SET `active` = 0, `withdrawn_by_employee` = {$EMPLOYEE}, `withdrawn_at` = '{$now}'
        WHERE `id_ts_tag_product_override` IN (" . $ids($ledger['overrides']) . ')');
$after = $links();

if (!$ok || $after !== $before) {
    $db->execute('ROLLBACK');
    exit(sprintf("STOPPED, nothing written: %s; links %d/%s → %d/%s.\n",
        $ok ? 'a product link changed' : $db->getMsgError(), $before['n'], $before['h'], $after['n'], $after['h']));
}

$db->execute('COMMIT');
$ledger['links_after'] = $after;
file_put_contents($ledgerPath, json_encode($ledger, JSON_PRETTY_PRINT));
printf("  APPLIED — family and shelf links unchanged: %d. Ledger: %s\n", $after['n'], basename($ledgerPath));
