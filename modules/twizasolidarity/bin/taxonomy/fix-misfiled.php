<?php
/**
 * Phase 7 — les huit produits que l'audit a trouvés, corrigés un par un.
 *
 * `audit-schema.php` a recoupé deux mesures indépendantes — le rayon, écrit
 * par `split186.php`, et le Type, écrit par `features-all.php` — et a sorti
 * huit produits dont le Type n'a rien à faire dans leur rayon. Sept sont sans
 * ambiguïté ; le huitième est un arbitrage et RESTE en place.
 *
 * Chaque déplacement est DÉCLARÉ ici avec sa preuve, jamais déduit d'une
 * boucle : un script qui reclasse tout seul ce qu'il croit mal classé finira
 * par déplacer un produit que personne n'a regardé.
 *
 * Le produit est AJOUTÉ à son rayon et RETIRÉ du rayon faux — il reste dans
 * 186 comme tous les autres, et `id_category_default` n'est pas touché (c'est
 * lui qui porte l'URL canonique).
 *
 * `--apply` pour écrire.
 */
define('_PS_ADMIN_DIR_', '/home/u811419378/domains/twiza.pro/public_html/adminstationa');
require_once 'config/config.inc.php';
while (ob_get_level() > 0) { ob_end_flush(); }

$apply = in_array('--apply', $argv, true);
$db = Db::getInstance();
$P = _DB_PREFIX_;

/* id_product => [depuis, vers, la preuve] */
$moves = [
    1546 => [211, 212, 'Qamis Marocain Homme — un vêtement en Beauté & Soin'],
    1352 => [211, 212, 'Quemisse traditionnel — idem'],
    1353 => [211, 212, 'Quemisse traditionnel — idem'],
    1715 => [211, 212, 'Manteau long en laine kaki — un manteau en Beauté & Soin'],
    1927 => [211, 190, 'Pochette en cuir et peau naturelle — maroquinerie en Beauté & Soin'],
    2052 => [192, 212, 'Jellaba Vert Olive — une jellaba en Terroir, prise pour une olive'],
    1560 => [213, 212, 'Ensemble en Broderie Orientale — un vêtement en Artisanat'],
];

/* NON DÉPLACÉ, ET C'EST UN CHOIX :
   1930 « Tapis en cuir et peau naturelle » est un tapis ET du cuir. Le rayon
   Cuir n'admet pas Tapis, le rayon Artisanat l'admet mais ignore le cuir.
   C'est un arbitrage de rayon, donc une décision de propriétaire. */
$laissé = [1930 => 'Tapis en cuir et peau naturelle — tapis ou cuir : arbitrage'];

$fait = 0;
$déjà = 0;

foreach ($moves as $idProduct => [$depuis, $vers, $preuve]) {
    $nom = (string) $db->getValue(
        "SELECT name FROM `{$P}product_lang` WHERE id_product = " . (int) $idProduct . " AND id_lang = 2");
    $défaut = (int) $db->getValue(
        "SELECT id_category_default FROM `{$P}product` WHERE id_product = " . (int) $idProduct);
    $dansDepuis = (int) $db->getValue(
        "SELECT COUNT(*) FROM `{$P}category_product` WHERE id_product = " . (int) $idProduct . " AND id_category = $depuis");
    $dansVers = (int) $db->getValue(
        "SELECT COUNT(*) FROM `{$P}category_product` WHERE id_product = " . (int) $idProduct . " AND id_category = $vers");

    printf("  %-5s %-34s %d → %d", $idProduct, mb_substr($nom, 0, 32), $depuis, $vers);

    if ($défaut === $depuis) {
        /* retirer la catégorie par défaut déplacerait l'URL canonique. */
        echo "  ⚠ REFUSÉ : c'est sa catégorie par défaut\n";

        continue;
    }

    if ($dansDepuis === 0 && $dansVers > 0) {
        echo "  déjà fait\n";
        ++$déjà;

        continue;
    }

    if (!$apply) {
        echo "  à faire\n";
        ++$fait;

        continue;
    }

    if ($dansVers === 0) {
        $position = (int) $db->getValue(
            "SELECT MAX(position) FROM `{$P}category_product` WHERE id_category = $vers");
        $db->insert('category_product', [
            'id_category' => $vers,
            'id_product' => (int) $idProduct,
            'position' => $position + 1,
        ]);
    }

    $db->delete('category_product', 'id_product = ' . (int) $idProduct . " AND id_category = $depuis");
    echo "  fait\n";
    ++$fait;
}

printf("\n%s : %d déplacement(s) · %d déjà en place\n",
    $apply ? 'ÉCRIT' : 'SIMULATION', $fait, $déjà);

echo "\nLAISSÉ EN PLACE — décision de propriétaire :\n";

foreach ($laissé as $idProduct => $pourquoi) {
    printf("  %-5s %s\n", $idProduct, $pourquoi);
}

/* ── relu depuis la base ────────────────────────────────────────────────── */
echo "\nRELECTURE — effectifs des rayons\n";

foreach ([211, 212, 213, 192, 190, 191] as $idCategory) {
    printf("  %-5s %-24s %d\n", $idCategory,
        (string) $db->getValue("SELECT name FROM `{$P}category_lang` WHERE id_category = $idCategory AND id_lang = 3"),
        (int) $db->getValue(
            "SELECT COUNT(*) FROM `{$P}category_product` cp
               JOIN `{$P}product` p ON p.id_product = cp.id_product AND p.active = 1
              WHERE cp.id_category = $idCategory"));
}
