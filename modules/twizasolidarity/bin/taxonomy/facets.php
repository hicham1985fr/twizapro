<?php
/**
 * Rendre les quatre caractéristiques filtrables sur les deux catégories
 * pilotes — c'est ce qui transforme une étiquette en filtre, et c'est tout
 * l'objet de la phase 1.
 *
 * Deux écritures seulement, toutes deux idempotentes :
 *   · `layered_indexable_feature` — la caractéristique a le droit d'être un filtre
 *   · `layered_category`          — elle est proposée SUR cette catégorie
 *
 * Aucune autre catégorie n'est touchée : les 887 produits de « فن المغرب »
 * n'ont aucune caractéristique, et un filtre qui ne filtre rien est pire
 * qu'un filtre absent.
 */
define('_PS_ADMIN_DIR_', '/home/u811419378/domains/twiza.pro/public_html/adminstationa');
require_once 'config/config.inc.php';
while (ob_get_level() > 0) { ob_end_flush(); }

$db = Db::getInstance();
$P = _DB_PREFIX_;

$features = [4, 5, 6, 7];      /* Matière, Technique, Origine, Type */
$categories = [133, 134];      /* Dinanderie, Tapis */
$idShop = (int) Context::getContext()->shop->id;

/* ── 1 · le droit d'être un filtre ── */
foreach ($features as $id) {
    $exists = (int) $db->getValue(
        "SELECT COUNT(*) FROM `{$P}layered_indexable_feature` WHERE id_feature = $id");

    if ($exists > 0) {
        $db->update('layered_indexable_feature', ['indexable' => 1], "id_feature = $id");
        printf("  feature %-2s : déjà déclarée, indexable remis à 1\n", $id);

        continue;
    }

    $db->insert('layered_indexable_feature', ['id_feature' => $id, 'indexable' => 1]);
    printf("  feature %-2s : déclarée indexable\n", $id);
}

echo "\n";

/* ── 2 · proposée sur ces catégories ── */
foreach ($categories as $idCategory) {
    $position = (int) $db->getValue(
        "SELECT MAX(position) FROM `{$P}layered_category`
          WHERE id_category = $idCategory AND id_shop = $idShop");

    foreach ($features as $id) {
        $exists = (int) $db->getValue(
            "SELECT COUNT(*) FROM `{$P}layered_category`
              WHERE id_category = $idCategory AND id_shop = $idShop
                AND type = 'id_feature' AND id_value = $id");

        if ($exists > 0) {
            printf("  cat %-4s feature %-2s : déjà en place\n", $idCategory, $id);

            continue;
        }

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

        printf("  cat %-4s feature %-2s : ajoutée en position %d\n", $idCategory, $id, $position);
    }
}

/* ── 3 · vérifié en relisant, pas en supposant ── */
echo "\nrelecture :\n";

foreach ($categories as $idCategory) {
    $rows = (array) $db->executeS(
        "SELECT lc.id_value, fl.name
           FROM `{$P}layered_category` lc
           JOIN `{$P}feature_lang` fl ON fl.id_feature = lc.id_value AND fl.id_lang = 3
          WHERE lc.id_category = $idCategory AND lc.type = 'id_feature'
          ORDER BY lc.position");

    printf("  cat %-4s : %s\n", $idCategory,
        implode(' · ', array_map(static function (array $r): string {
            return $r['name'] . ' (' . $r['id_value'] . ')';
        }, $rows)));
}
