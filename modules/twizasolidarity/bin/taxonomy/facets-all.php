<?php
/**
 * Phase 5 — les cinq caractéristiques deviennent des filtres, LÀ OÙ ELLES
 * FILTRENT QUELQUE CHOSE.
 *
 * La règle de la phase 1 tient toujours : « un filtre qui ne filtre rien est
 * pire qu'un filtre absent ». Donc on mesure d'abord, par catégorie et par
 * caractéristique, combien de produits actifs la portent, et on n'écrit que
 * si le seuil est atteint — et seulement si la catégorie propose au moins
 * deux valeurs distinctes, parce qu'un filtre à une seule valeur ne trie rien.
 *
 * `--apply` pour écrire ; sans lui, rien n'est écrit.
 */
define('_PS_ADMIN_DIR_', '/home/u811419378/domains/twiza.pro/public_html/adminstationa');
require_once 'config/config.inc.php';
while (ob_get_level() > 0) { ob_end_flush(); }

$apply = in_array('--apply', $argv, true);
$db = Db::getInstance();
$P = _DB_PREFIX_;
$idShop = (int) Context::getContext()->shop->id;

const SEUIL_PRODUITS = 5;
const SEUIL_VALEURS = 2;

/* Les branches construites aux phases 1 à 5, plus le fourre-tout d'origine. */
$categories = [
    186 => 'فن المغرب',
    211 => 'العناية والجمال', 212 => 'الأزياء التقليدية', 213 => 'صناعة تقليدية',
    192 => 'المنتجات المجالية', 190 => 'الجلد', 191 => 'المجوهرات',
    133 => 'فن المعادن', 134 => 'فن الزربية',
    214 => 'العناية والجمال · famille', 215 => 'المنتجات المجالية · famille',
    203 => 'الزرابي والنسيج', 204 => 'البيت والديكور', 205 => 'فنّ المائدة',
    207 => 'الأزياء والإكسسوارات', 209 => 'الهدايا والأطقم',
];

$features = (array) $db->executeS(
    "SELECT f.id_feature, fl.name
       FROM `{$P}feature` f
       JOIN `{$P}feature_lang` fl ON fl.id_feature = f.id_feature AND fl.id_lang = 2
      WHERE fl.name IN ('Matière', 'Technique', 'Origine', 'Type', 'Style')
      ORDER BY f.id_feature");

/* ── 1 · le droit d'être un filtre ─────────────────────────────────────── */
foreach ($features as $feature) {
    $id = (int) $feature['id_feature'];
    $known = (int) $db->getValue(
        "SELECT COUNT(*) FROM `{$P}layered_indexable_feature` WHERE id_feature = $id");

    if (!$apply) {
        printf("  feature %-2s %-10s %s\n", $id, $feature['name'],
            $known > 0 ? 'déjà indexable' : 'à déclarer indexable');

        continue;
    }

    if ($known > 0) {
        $db->update('layered_indexable_feature', ['indexable' => 1], "id_feature = $id");
    } else {
        $db->insert('layered_indexable_feature', ['id_feature' => $id, 'indexable' => 1]);
    }

    printf("  feature %-2s %-10s indexable\n", $id, $feature['name']);
}

/* ── 2 · mesurer, puis proposer ────────────────────────────────────────── */
echo "\n";
$added = 0;
$skipped = 0;

foreach ($categories as $idCategory => $label) {
    $position = (int) $db->getValue(
        "SELECT MAX(position) FROM `{$P}layered_category`
          WHERE id_category = $idCategory AND id_shop = $idShop");

    $line = [];

    foreach ($features as $feature) {
        $id = (int) $feature['id_feature'];

        $row = $db->getRow(
            "SELECT COUNT(DISTINCT fp.id_product) AS produits,
                    COUNT(DISTINCT fp.id_feature_value) AS valeurs
               FROM `{$P}feature_product` fp
               JOIN `{$P}category_product` cp ON cp.id_product = fp.id_product AND cp.id_category = $idCategory
               JOIN `{$P}product` p ON p.id_product = fp.id_product AND p.active = 1
              WHERE fp.id_feature = $id");

        $produits = (int) ($row['produits'] ?? 0);
        $valeurs = (int) ($row['valeurs'] ?? 0);
        $mérite = $produits >= SEUIL_PRODUITS && $valeurs >= SEUIL_VALEURS;

        $exists = (int) $db->getValue(
            "SELECT COUNT(*) FROM `{$P}layered_category`
              WHERE id_category = $idCategory AND id_shop = $idShop
                AND type = 'id_feature' AND id_value = $id");

        if (!$mérite) {
            $line[] = sprintf('%s ✗(%d/%d)', $feature['name'], $produits, $valeurs);
            ++$skipped;

            continue;
        }

        $line[] = sprintf('%s %d', $feature['name'], $produits);

        if ($exists > 0) {
            continue;
        }

        if ($apply) {
            $db->insert('layered_category', [
                'id_shop' => $idShop,
                'controller' => 'category',
                'id_category' => $idCategory,
                'id_value' => $id,
                'type' => 'id_feature',
                'position' => ++$position,
                'filter_type' => 0,
                'filter_show_limit' => 0,
            ]);
        } else {
            ++$position;
        }

        ++$added;
    }

    printf("  %-5s %-24s %s\n", $idCategory, $label, implode(' · ', $line));
}

printf("\n%s : %d filtre(s) %s · %d écarté(s) faute de matière\n",
    $apply ? 'ÉCRIT' : 'SIMULATION', $added, $apply ? 'ajoutés' : 'à ajouter', $skipped);

if ($apply) {
    $blocks = (int) $db->getValue("SELECT COUNT(*) FROM `{$P}layered_filter_block`");

    /* Le cache des blocs de filtres appartient à ps_facetedsearch, qui expose
       son invalidation. On la lui demande au lieu d'écrire du SQL destructeur
       dans ce module — le garde 9 a raison, et PrestaShop vidait déjà ce cache
       tout seul en voyant arriver de nouvelles valeurs de caractéristique. */
    $faceted = Module::getInstanceByName('ps_facetedsearch');

    if ($faceted !== false && method_exists($faceted, 'invalidateLayeredFilterBlockCache')) {
        $faceted->invalidateLayeredFilterBlockCache();
        printf("  cache des blocs de filtres invalidé (%d ligne(s) avant)\n", $blocks);
    } else {
        printf("  ⚠ ps_facetedsearch absent : cache non invalidé (%d ligne(s))\n", $blocks);
    }
}

/* ── 3 · relu depuis la base ───────────────────────────────────────────── */
echo "\nRELECTURE\n";

foreach (array_keys($categories) as $idCategory) {
    $rows = (array) $db->executeS(
        "SELECT fl.name FROM `{$P}layered_category` lc
           JOIN `{$P}feature_lang` fl ON fl.id_feature = lc.id_value AND fl.id_lang = 2
          WHERE lc.id_category = $idCategory AND lc.type = 'id_feature'
          ORDER BY lc.position");

    printf("  %-5s %s\n", $idCategory, implode(' · ', array_column($rows, 'name')) ?: '—');
}
