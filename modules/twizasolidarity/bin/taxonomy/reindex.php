<?php
/**
 * Phase 6 — réindexer, sinon la couche invisible n'existe que dans la base.
 *
 * MESURÉ : écrire 20 061 liaisons `product_tag` ne rend AUCUN produit
 * trouvable. `Tag::addTags` ne touche pas `product.indexed`, donc l'index de
 * recherche continue de servir l'ancien contenu et « beldi » ne ramène que
 * les 3 produits qui portent le mot dans leur texte.
 *
 * C'est aussi le R10 du CPS — « Réindexation » — et le mécanisme du T08.
 *
 * Incrémental par défaut : on marque à réindexer les produits qui ont des
 * tags, et PrestaShop ne retraite que ceux-là. `--full` reconstruit tout.
 *
 * `--apply` pour écrire.
 */
define('_PS_ADMIN_DIR_', '/home/u811419378/domains/twiza.pro/public_html/adminstationa');
require_once 'config/config.inc.php';
while (ob_get_level() > 0) { ob_end_flush(); }

$apply = in_array('--apply', $argv, true);
$full = in_array('--full', $argv, true);
$db = Db::getInstance();
$P = _DB_PREFIX_;

$avant = [
    'words' => (int) $db->getValue("SELECT COUNT(*) FROM `{$P}search_word`"),
    'index' => (int) $db->getValue("SELECT COUNT(*) FROM `{$P}search_index`"),
    'prods' => (int) $db->getValue("SELECT COUNT(DISTINCT id_product) FROM `{$P}search_index`"),
];

$aFaire = (int) $db->getValue(
    "SELECT COUNT(DISTINCT pt.id_product)
       FROM `{$P}product_tag` pt
       JOIN `{$P}product` p ON p.id_product = pt.id_product AND p.active = 1");

printf("avant : %d mot(s) · %d entrée(s) · %d produit(s) indexés\n", $avant['words'], $avant['index'], $avant['prods']);
printf("produits porteurs de tags : %d\n", $aFaire);

if (!$apply) {
    echo "\nSIMULATION — rien n'est réindexé. Ajouter --apply.\n";

    exit;
}

if ($full) {
    Search::indexation(true);
    echo "\nreconstruction COMPLÈTE effectuée\n";
} else {
    /* MESURÉ : `Search::indexation(false)` SANS id de produit ne réindexe rien
       ici — elle rend `true` et l'index ne bouge pas d'une entrée. Appelée
       produit par produit, elle écrit. Donc on boucle, et on le prouve en
       relisant le drapeau `indexed`. */
    $db->execute(
        "UPDATE `{$P}product` p
            SET p.indexed = 0
          WHERE p.active = 1
            AND EXISTS (SELECT 1 FROM `{$P}product_tag` pt WHERE pt.id_product = p.id_product)");

    $ids = array_column((array) $db->executeS(
        "SELECT id_product FROM `{$P}product` WHERE active = 1 AND indexed = 0"), 'id_product');

    printf("\n%d produit(s) à réindexer\n", count($ids));

    $fait = 0;

    foreach ($ids as $idProduct) {
        Search::indexation(false, (int) $idProduct);
        ++$fait;

        if ($fait % 100 === 0) {
            printf("  %d / %d\n", $fait, count($ids));
        }
    }

    printf("réindexation produit par produit : %d fait(s)\n", $fait);
}

$apres = [
    'words' => (int) $db->getValue("SELECT COUNT(*) FROM `{$P}search_word`"),
    'index' => (int) $db->getValue("SELECT COUNT(*) FROM `{$P}search_index`"),
    'prods' => (int) $db->getValue("SELECT COUNT(DISTINCT id_product) FROM `{$P}search_index`"),
];

printf("après : %d mot(s) · %d entrée(s) · %d produit(s) indexés\n", $apres['words'], $apres['index'], $apres['prods']);
printf("delta : %+d mot(s) · %+d entrée(s)\n",
    $apres['words'] - $avant['words'], $apres['index'] - $avant['index']);

/* ── les mots que le CPS nomme dans ses tests, relus dans l'index ────────
   DISTINCT id_product : l'index a une entrée PAR LANGUE, et compter les
   lignes annonçait « beldi 870 produits » sur un catalogue de 910. */
echo "\nMOTS DE TEST, RELUS DANS L'INDEX (T05/T06)\n";

foreach (['beldi', 'zerbia', 'rhassoul', 'ghassoul', 'kesksou', 'amlou', 'boujaad',
          'boujad', 'hanbel', 'kaftan', 'jelaba', 'balgha', 'randa', 'dinanderie'] as $mot) {
    $n = (int) $db->getValue(
        "SELECT COUNT(DISTINCT si.id_product) FROM `{$P}search_index` si
           JOIN `{$P}search_word` sw ON sw.id_word = si.id_word
          WHERE sw.word = '" . pSQL($mot) . "'");
    printf("  %-14s %4d produit(s)\n", $mot, $n);
}
