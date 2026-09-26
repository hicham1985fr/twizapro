<?php
/**
 * Phase 6 — la couche de recherche invisible, sur tout le catalogue.
 *
 * AUCUNE TABLE NOUVELLE : `ps_tag` porte déjà la couche invisible depuis la
 * phase 2. Ce qui change, c'est l'assiette : 16 produits → tous ceux que la
 * phase 5 a documentés.
 *
 * LES SYNONYMES VIENNENT DES CARACTÉRISTIQUES, PAS DE L'INSPIRATION.
 * Chaque produit reçoit les variantes des valeurs qu'il porte RÉELLEMENT,
 * relues depuis la base. Un produit sans Origine ne reçoit aucun synonyme
 * d'origine : la couche invisible ne peut rien affirmer que la couche
 * structurée n'affirme déjà.
 *
 * Et une valeur assignée sans liste de synonymes est ANNONCÉE, pas ignorée —
 * c'est la leçon des neuf « Gommage » silencieux de la phase 5.
 *
 * `--apply` pour écrire.
 */
define('_PS_ADMIN_DIR_', '/home/u811419378/domains/twiza.pro/public_html/adminstationa');
require_once 'config/config.inc.php';
while (ob_get_level() > 0) { ob_end_flush(); }

$apply = in_array('--apply', $argv, true);
$V = require __DIR__ . '/vocabulary.php';
$db = Db::getInstance();
$P = _DB_PREFIX_;

/* Toutes les variantes dans TOUTES les langues : un visiteur du site arabe
   tape souvent en latin, et l'index de recherche est par langue. */
$LANGS = [1, 2, 3];

$features = (array) $db->executeS(
    "SELECT f.id_feature FROM `{$P}feature` f
       JOIN `{$P}feature_lang` fl ON fl.id_feature = f.id_feature AND fl.id_lang = 2
      WHERE fl.name IN ('Matière', 'Technique', 'Origine', 'Type', 'Style')");
$ids = implode(',', array_column($features, 'id_feature'));

$rows = (array) $db->executeS(
    "SELECT fp.id_product, vl.value
       FROM `{$P}feature_product` fp
       JOIN `{$P}feature_value_lang` vl
            ON vl.id_feature_value = fp.id_feature_value AND vl.id_lang = 2
       JOIN `{$P}product` p ON p.id_product = fp.id_product AND p.active = 1
      WHERE fp.id_feature IN ($ids)
      ORDER BY fp.id_product");

$byProduct = [];
$noList = [];

foreach ($rows as $row) {
    $value = (string) $row['value'];

    if (!isset($V['synonyms'][$value])) {
        $noList[$value] = ($noList[$value] ?? 0) + 1;

        continue;
    }

    foreach ($V['synonyms'][$value] as $word) {
        $byProduct[(int) $row['id_product']][mb_strtolower($word)] = $word;
    }
}

printf("%d produit(s) porteurs · %d liaison(s) caractéristique lues\n",
    count($byProduct), count($rows));

if ($noList !== []) {
    echo "\nVALEURS ASSIGNÉES SANS LISTE DE SYNONYMES — aucun tag écrit pour elles :\n";
    arsort($noList);

    foreach ($noList as $value => $n) {
        printf("  %-22s %d produit(s)\n", $value, $n);
    }
}

/* ── écriture ───────────────────────────────────────────────────────────── */
$touched = 0;
$skipped = 0;
$words = 0;

foreach ($byProduct as $idProduct => $list) {
    /* Les 16 produits de la phase 2 ont déjà leurs tags : on ne repasse pas
       dessus, `Tag::addTags` ne duplique pas mais la relecture doit rester
       lisible. */
    $existing = (int) $db->getValue(
        "SELECT COUNT(*) FROM `{$P}product_tag` WHERE id_product = " . (int) $idProduct);

    if ($existing > 0) {
        ++$skipped;

        continue;
    }

    if ($apply) {
        foreach ($LANGS as $idLang) {
            Tag::addTags($idLang, (int) $idProduct, array_values($list), ',');
        }
    }

    ++$touched;
    $words += count($list);
}

printf("\n%s : %d produit(s) %s · %d mot(s) distincts au total · %d produit(s) déjà tagués\n",
    $apply ? 'ÉCRIT' : 'SIMULATION',
    $touched,
    $apply ? 'tagués' : 'à taguer',
    $words,
    $skipped);

/* ── relu depuis la base ────────────────────────────────────────────────── */
echo "\nRELECTURE\n";

foreach ($LANGS as $idLang) {
    printf("  lang %d : %5d tag(s)\n", $idLang,
        (int) $db->getValue("SELECT COUNT(*) FROM `{$P}tag` WHERE id_lang = $idLang"));
}

printf("  product_tag : %d liaison(s) sur %d produit(s)\n",
    (int) $db->getValue("SELECT COUNT(*) FROM `{$P}product_tag`"),
    (int) $db->getValue("SELECT COUNT(DISTINCT id_product) FROM `{$P}product_tag`"));

/* Le thème ne rend aucun tag : c'est CE fait qui rend la couche
   invisible, pas une promesse. Vérifié ici, pas supposé — et sur le motif
   exact `product.tags`, pas sur le mot « tags » qui vit dans tout le JS. */
$dirs = ['themes/twiza/templates', 'themes/classic/templates'];

echo "\nCOUCHE INVISIBLE — gabarits qui rendent product.tags :\n";

foreach ($dirs as $dir) {
    $path = _PS_ROOT_DIR_ . '/' . $dir;

    if (!is_dir($path)) {
        printf("  %-28s (absent)\n", $dir);

        continue;
    }

    /* `exec` est DÉSACTIVÉE sur cet hôte (comme passthru, shell_exec et
       system). La première version de ce contrôle l'appelait : il ne renvoyait
       rien, l'écran affichait « aucun », et j'en ai tiré une preuve dans le
       rapport de la phase 6. Un contrôle qui ne peut pas échouer ne prouve
       rien. Il marche donc en PHP, et compte les fichiers qu'il a lus. */
    $hits = [];
    $seen = 0;
    $walk = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($path, FilesystemIterator::SKIP_DOTS));

    foreach ($walk as $file) {
        if (!$file->isFile() || $file->getExtension() !== 'tpl') {
            continue;
        }

        ++$seen;

        if (strpos((string) file_get_contents($file->getPathname()), 'product.tags') !== false) {
            $hits[] = $file->getFilename();
        }
    }

    printf("  %-28s %d gabarit(s) lus · %s\n", $dir, $seen,
        $hits === [] ? 'aucun ne rend product.tags' : implode(', ', $hits));
}
