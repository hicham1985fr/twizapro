<?php
/**
 * LE TYPE DE TAPIS — « Tapis » se divise en Hanbel, Zerbia et Tapis en cuir.
 *
 * D'OÙ VIENT CHAQUE LIGNE
 * Aucune des 24 fiches ne nomme sa technique : « hanbel », « flatweave »,
 * « noué » n'apparaissent dans aucune description. Le classement ci-dessous
 * vient donc des PHOTOS de couverture — un velours noué et un tissage plat se
 * distinguent à l'œil — et le propriétaire l'a validé le 2026-09-29 (« ok »).
 * Les cas douteux (1261, 1949, 2022…2025) restent « Tapis » jusqu'à ce que
 * l'artisan tranche : une fiche vague vaut mieux qu'une fiche fausse, et un
 * visiteur qui filtre « flatweave » ne doit pas tomber sur un velours.
 *
 * Exemple de référence : Exemple_Taxonomie_Hanbel_Zemmour_TWIZA.docx — 1245
 * (Khémisset / Zemmour) est bien un hanbel sur sa photo.
 *
 * USAGE
 *   php bin/taxonomy/rug-types-v1.php              aperçu, n'écrit rien
 *   php bin/taxonomy/rug-types-v1.php --apply      crée les valeurs, reclasse
 *   php bin/taxonomy/rug-types-v1.php --rollback   remet chaque produit sur sa valeur d'avant
 *
 * Ensuite : synonyms-all.php --apply, inherit.php --apply, reindex.php.
 */
define('_PS_ADMIN_DIR_', '/home/u811419378/domains/twiza.pro/public_html/adminstationa');
chdir('/home/u811419378/domains/twiza.pro/public_html');
require_once 'config/config.inc.php';
while (ob_get_level() > 0) { ob_end_flush(); }

$apply = in_array('--apply', $argv, true);
$rollback = in_array('--rollback', $argv, true);
$V = require __DIR__ . '/vocabulary.php';
$db = Db::getInstance();
$P = _DB_PREFIX_;
$ledger = __DIR__ . '/rug-types-v1.applied.json';
$LANG = [1 => 'en', 2 => 'fr', 3 => 'ar'];

/* Relu, pas supposé : l'id de « Type » et celui de « Tapis ». */
$idType = (int) $db->getValue(
    "SELECT id_feature FROM `{$P}feature_lang` WHERE id_lang = 2 AND name = 'Type'");
$valueId = static function (string $fr) use ($db, $P, $idType): int {
    return (int) $db->getValue(
        "SELECT v.id_feature_value FROM `{$P}feature_value` v
           JOIN `{$P}feature_value_lang` l ON l.id_feature_value = v.id_feature_value AND l.id_lang = 2
          WHERE v.id_feature = $idType AND v.custom = 0 AND l.value = '" . pSQL($fr) . "'");
};

/* ── rollback ────────────────────────────────────────────────────────────── */
if ($rollback) {
    if (!is_file($ledger)) {
        exit("Rien à défaire : $ledger n'existe pas.\n");
    }

    $done = json_decode((string) file_get_contents($ledger), true);

    foreach ((array) ($done['moved'] ?? []) as $idProduct => $move) {
        $db->update('feature_product', ['id_feature_value' => (int) $move['from']],
            'id_product = ' . (int) $idProduct . " AND id_feature = $idType"
            . ' AND id_feature_value = ' . (int) $move['to']);
    }

    foreach ((array) ($done['values'] ?? []) as $fr => $id) {
        $left = (int) $db->getValue(
            "SELECT COUNT(*) FROM `{$P}feature_product` WHERE id_feature_value = " . (int) $id);

        if ($left === 0) {
            (new FeatureValue((int) $id))->delete();
        } else {
            printf("  valeur « %s » gardée : %d produit(s) la portent encore\n", $fr, $left);
        }
    }

    printf("%d produit(s) remis sur leur valeur d'avant.\n", count((array) ($done['moved'] ?? [])));
    rename($ledger, $ledger . '.rolled-back-' . date('Ymd-His'));
    exit(0);
}

/* ── le classement validé ────────────────────────────────────────────────── */
$classement = [
    'Zerbia' => [1244, 1251, 1256, 1262, 1263, 1264, 1265, 1266, 1267, 1440, 1948, 2021],
    'Hanbel' => [1245, 1257, 1302, 1303],
    'Boucherouite' => [1396],
    'Tapis en cuir' => [1930],
];

$done = is_file($ledger) ? json_decode((string) file_get_contents($ledger), true) : [];
$done += ['values' => [], 'moved' => []];
$idTapis = $valueId('Tapis');

foreach ($classement as $fr => $products) {
    $labels = $V['values'][$fr] ?? null;

    if ($labels === null) {
        exit("« $fr » n'a pas de libellé dans vocabulary.php — rien n'est écrit.\n");
    }

    $idValue = $valueId($fr);

    if ($idValue === 0) {
        if ($apply) {
            $value = new FeatureValue();
            $value->id_feature = $idType;
            $value->custom = 0;

            foreach ($LANG as $idLang => $iso) {
                $value->value[$idLang] = $labels[$iso];
            }

            $value->add();
            $idValue = (int) $value->id;
            $done['values'][$fr] = $idValue;
        }

        printf("  valeur %-14s %s\n", $fr, $apply ? "créée (#$idValue)" : 'à créer');
    }

    foreach ($products as $idProduct) {
        $current = (int) $db->getValue(
            "SELECT id_feature_value FROM `{$P}feature_product`
              WHERE id_product = " . (int) $idProduct . " AND id_feature = $idType");

        if ($current === $idValue && $idValue > 0) {
            continue;
        }

        /* On ne déplace QUE ce qui est encore « Tapis ». Une valeur posée à la
           main entre-temps est une décision plus récente que ce script. */
        if ($current !== $idTapis) {
            printf("  %d laissé : son Type n'est plus « Tapis » (#%d)\n", $idProduct, $current);

            continue;
        }

        if ($apply) {
            $db->update('feature_product', ['id_feature_value' => $idValue],
                'id_product = ' . (int) $idProduct . " AND id_feature = $idType");
            $done['moved'][$idProduct] = ['from' => $current, 'to' => $idValue];
        }

        printf("  %-5d Tapis → %s\n", $idProduct, $fr);
    }
}

if ($apply) {
    file_put_contents($ledger, json_encode($done, JSON_PRETTY_PRINT) . "\n");

    $faceted = Module::getInstanceByName('ps_facetedsearch');

    if ($faceted !== false && method_exists($faceted, 'invalidateLayeredFilterBlockCache')) {
        $faceted->invalidateLayeredFilterBlockCache();
    }
}

/* ── relu depuis la base ─────────────────────────────────────────────────── */
echo "\nRELECTURE — Type, sur les tapis\n";

foreach ((array) $db->executeS(
    "SELECT l.value, COUNT(*) AS n, GROUP_CONCAT(fp.id_product ORDER BY fp.id_product) AS ids
       FROM `{$P}feature_product` fp
       JOIN `{$P}feature_value_lang` l ON l.id_feature_value = fp.id_feature_value AND l.id_lang = 2
      WHERE fp.id_feature = $idType
        AND l.value IN ('Tapis', 'Hanbel', 'Zerbia', 'Boucherouite', 'Tapis en cuir')
      GROUP BY l.value") as $row) {
    printf("  %-14s %2d  %s\n", $row['value'], $row['n'], $row['ids']);
}

printf("\n%s\n", $apply ? 'ÉCRIT' : 'SIMULATION — rien n\'est écrit. --apply pour écrire.');
