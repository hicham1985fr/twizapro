<?php
/**
 * Phase 7 — LE SCHÉMA D'ATTRIBUTS PAR CATÉGORIE, mis à l'épreuve du catalogue.
 *
 * Le CPS (R7, §16-5, §13 étape 2) veut que la catégorie détermine les
 * attributs proposés. Le schéma est déclaré dans `vocabulary.php` ; ce script
 * le CONFRONTE aux données et sort quatre listes :
 *
 *   1. produits dont le Type n'appartient pas au schéma de leur rayon
 *      → ce sont des ERREURS DE CLASSEMENT, trouvées par recoupement de deux
 *        mesures indépendantes : le rayon (split186) et le Type (phase 5).
 *   2. caractéristiques portées hors schéma (bruit, pas faute)
 *   3. valeurs de Type déclarées au schéma et jamais utilisées dans le rayon
 *   4. filtres proposés sur un rayon pour une caractéristique hors schéma
 *
 * LECTURE SEULE. Ce script ne corrige rien : reclasser un produit est une
 * décision commerciale, pas une conséquence de script.
 */
define('_PS_ADMIN_DIR_', '/home/u811419378/domains/twiza.pro/public_html/adminstationa');
require_once 'config/config.inc.php';
while (ob_get_level() > 0) { ob_end_flush(); }

$V = require __DIR__ . '/vocabulary.php';
$db = Db::getInstance();
$P = _DB_PREFIX_;

$featureIds = [];

foreach ((array) $db->executeS(
    "SELECT f.id_feature, fl.name FROM `{$P}feature` f
       JOIN `{$P}feature_lang` fl ON fl.id_feature = f.id_feature AND fl.id_lang = 2
      WHERE fl.name IN ('Matière', 'Technique', 'Origine', 'Type', 'Style')") as $row) {
    $featureIds[(string) $row['name']] = (int) $row['id_feature'];
}

$horsType = [];
$horsFeature = [];
$inutilisés = [];
$filtresHorsSchema = [];

foreach ($V['category_schema'] as $idCategory => $schema) {
    $nom = (string) $db->getValue(
        "SELECT name FROM `{$P}category_lang` WHERE id_category = " . (int) $idCategory . " AND id_lang = 3");

    /* ── 1 · les Types portés dans ce rayon ─────────────────────────────── */
    $rows = (array) $db->executeS(
        "SELECT fp.id_product, vl.value, pl.name
           FROM `{$P}category_product` cp
           JOIN `{$P}product` p ON p.id_product = cp.id_product AND p.active = 1
           JOIN `{$P}feature_product` fp ON fp.id_product = p.id_product AND fp.id_feature = " . $featureIds['Type'] . "
           JOIN `{$P}feature_value_lang` vl ON vl.id_feature_value = fp.id_feature_value AND vl.id_lang = 2
           JOIN `{$P}product_lang` pl ON pl.id_product = p.id_product AND pl.id_lang = 2
          WHERE cp.id_category = " . (int) $idCategory);

    $vus = [];

    foreach ($rows as $row) {
        $vus[(string) $row['value']] = ($vus[(string) $row['value']] ?? 0) + 1;

        if (!in_array((string) $row['value'], $schema['types'], true)) {
            $horsType[$idCategory][] = [
                'id' => (int) $row['id_product'],
                'type' => (string) $row['value'],
                'nom' => (string) $row['name'],
            ];
        }
    }

    foreach ($schema['types'] as $type) {
        if (!isset($vus[$type])) {
            $inutilisés[$idCategory][] = $type;
        }
    }

    /* ── 2 · les caractéristiques hors schéma ───────────────────────────── */
    foreach ($featureIds as $nomFeature => $id) {
        if (in_array($nomFeature, $schema['features'], true)) {
            continue;
        }

        $n = (int) $db->getValue(
            "SELECT COUNT(DISTINCT fp.id_product)
               FROM `{$P}feature_product` fp
               JOIN `{$P}category_product` cp ON cp.id_product = fp.id_product AND cp.id_category = " . (int) $idCategory . "
               JOIN `{$P}product` p ON p.id_product = fp.id_product AND p.active = 1
              WHERE fp.id_feature = $id");

        if ($n > 0) {
            $horsFeature[$idCategory][$nomFeature] = $n;
        }

        /* ── 4 · un filtre proposé pour une caractéristique hors schéma ─── */
        $filtre = (int) $db->getValue(
            "SELECT COUNT(*) FROM `{$P}layered_category`
              WHERE id_category = " . (int) $idCategory . " AND type = 'id_feature' AND id_value = $id");

        if ($filtre > 0) {
            $filtresHorsSchema[$idCategory][] = $nomFeature;
        }
    }

    printf("  %-5s %-22s %3d produit(s) typés · %2d type(s) vus · %2d au schéma\n",
        $idCategory, $nom, count($rows), count($vus), count($schema['types']));
}

/* ── le rapport ────────────────────────────────────────────────────────── */
echo "\n══ 1 · TYPE HORS SCHÉMA — erreurs de classement probables\n";

$total = 0;

foreach ($horsType as $idCategory => $list) {
    $nom = (string) $db->getValue(
        "SELECT name FROM `{$P}category_lang` WHERE id_category = " . (int) $idCategory . " AND id_lang = 3");
    printf("\n  %s (%d) — %d produit(s)\n", $nom, $idCategory, count($list));
    $total += count($list);

    $parType = [];

    foreach ($list as $item) {
        $parType[$item['type']][] = $item;
    }

    ksort($parType);

    foreach ($parType as $type => $items) {
        printf("    %-18s %2d : ", $type, count($items));
        $noms = array_map(static fn(array $i): string => $i['id'] . ' ' . mb_substr($i['nom'], 0, 28), array_slice($items, 0, 3));
        echo implode(' | ', $noms), count($items) > 3 ? ' …' : '', "\n";
    }
}

printf("\n  TOTAL : %d produit(s) dont le Type ne correspond pas à leur rayon\n", $total);

echo "\n══ 2 · CARACTÉRISTIQUE PORTÉE HORS SCHÉMA — bruit, pas faute\n";

foreach ($horsFeature as $idCategory => $list) {
    printf("  %-5s : ", $idCategory);
    $parts = [];

    foreach ($list as $nomFeature => $n) {
        $parts[] = "$nomFeature $n";
    }

    echo implode(' · ', $parts), "\n";
}

echo $horsFeature === [] ? "  aucune\n" : '';

echo "\n══ 3 · TYPE DÉCLARÉ ET JAMAIS UTILISÉ DANS LE RAYON\n";

foreach ($inutilisés as $idCategory => $list) {
    printf("  %-5s : %s\n", $idCategory, implode(' · ', $list));
}

echo $inutilisés === [] ? "  aucun\n" : '';

echo "\n══ 4 · FILTRE PROPOSÉ POUR UNE CARACTÉRISTIQUE HORS SCHÉMA\n";

foreach ($filtresHorsSchema as $idCategory => $list) {
    printf("  %-5s : %s\n", $idCategory, implode(' · ', $list));
}

echo $filtresHorsSchema === [] ? "  aucun\n" : '';
