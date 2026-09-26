<?php
/**
 * E2 — LA LISTE DE CE QUI DOIT PASSER EN ARABE, dans l'ordre où ça compte.
 *
 * L'arabe est la langue par défaut de cette boutique et 889 des 910 noms de
 * produits y sont le texte FRANÇAIS recopié (`measure-ar.php`). Ce script sort
 * le travail à faire ; il n'écrit rien dans le catalogue.
 *
 * L'ORDRE EST LE SUJET. Traduire 910 fiches d'un coup n'arrivera pas ; traduire
 * celles que les clients ouvrent vraiment change la boutique dès la première
 * passe. D'où le tri :
 *   1. les ventes réelles — ce qui a été commandé, le plus commandé d'abord ;
 *   2. puis les grandes familles, les plus peuplées d'abord ;
 *   3. puis le reste, par identifiant, pour que deux passages donnent le même
 *      fichier.
 *
 * COLONNES : id_product · field · fr · ar_current · ar_proposed · status
 * `ar_proposed` est rempli DANS LA SESSION, à la main — aucun service externe
 * n'est appelé, ici ou ailleurs (contrainte 1).
 *
 * Usage : php modules/twizasolidarity/bin/i18n/export-ar.php [combien] [--all]
 *   combien   nombre de PRODUITS (pas de lignes) ; 250 par défaut
 *   --all     inclure aussi ceux qui ont déjà de l'arabe
 */
define('_PS_ADMIN_DIR_', '/home/u811419378/domains/twiza.pro/public_html/adminstationa');
require_once 'config/config.inc.php';
while (ob_get_level() > 0) { ob_end_flush(); }

register_shutdown_function(static function (): void {
    $e = error_get_last();

    if ($e !== null && in_array($e['type'], [E_ERROR, E_PARSE, E_COMPILE_ERROR], true)) {
        fwrite(STDERR, sprintf("FATALE : %s — %s:%d\n", $e['message'], $e['file'], $e['line']));
    }
});

$db = Db::getInstance();
$P = _DB_PREFIX_;
$combien = (int) ($argv[1] ?? 250);
$tout = in_array('--all', $argv, true);

/* Quatre antislashs : PHP en laisse deux, MySQL en laisse un, le moteur
   d'expressions régulières reçoit \x{0600}. Voir measure-ar.php. */
$arabe = "REGEXP '[\\\\x{0600}-\\\\x{06FF}]'";

/* La visibilité, mesurée : combien de fois ce produit a été commandé. */
$rows = (array) $db->executeS(
    "SELECT p.`id_product`,
            fr.`name` AS fr_name, ar.`name` AS ar_name,
            fr.`description_short` AS fr_short, ar.`description_short` AS ar_short,
            COALESCE(v.`ventes`, 0) AS ventes,
            COALESCE(c.`famille`, 0) AS famille
       FROM `{$P}product` p
       JOIN `{$P}product_lang` fr ON fr.`id_product` = p.`id_product` AND fr.`id_lang` = 2
       JOIN `{$P}product_lang` ar ON ar.`id_product` = p.`id_product` AND ar.`id_lang` = 3
       LEFT JOIN (
            SELECT od.`product_id`, COUNT(*) AS ventes
              FROM `{$P}order_detail` od
             GROUP BY od.`product_id`
       ) v ON v.`product_id` = p.`id_product`
       LEFT JOIN (
            SELECT cp.`id_product`, MAX(t.`total`) AS famille
              FROM `{$P}category_product` cp
              JOIN (
                   SELECT cp2.`id_category`, COUNT(*) AS total
                     FROM `{$P}category_product` cp2
                     JOIN `{$P}category` c2 ON c2.`id_category` = cp2.`id_category`
                          AND c2.`id_parent` IN (186, 202)
                    GROUP BY cp2.`id_category`
              ) t ON t.`id_category` = cp.`id_category`
             GROUP BY cp.`id_product`
       ) c ON c.`id_product` = p.`id_product`
      WHERE p.`active` = 1
      ORDER BY ventes DESC, famille DESC, p.`id_product` ASC");

$lignes = [];
$produits = 0;

foreach ($rows as $row) {
    $champs = [];

    foreach ([['name', 'fr_name', 'ar_name'], ['description_short', 'fr_short', 'ar_short']] as [$field, $f, $a]) {
        $fr = trim((string) $row[$f]);
        $ar = trim((string) $row[$a]);

        if ($fr === '') {
            continue;   /* rien à traduire */
        }

        /* Déjà en arabe ? On saute, sauf --all. */
        $aDeLArabe = preg_match('~[\x{0600}-\x{06FF}]~u', $ar) === 1;

        if ($aDeLArabe && !$tout) {
            continue;
        }

        $champs[] = [
            'id_product' => (int) $row['id_product'],
            'field' => $field,
            'ventes' => (int) $row['ventes'],
            'fr' => preg_replace('~\s+~u', ' ', strip_tags($fr)),
            'ar_current' => preg_replace('~\s+~u', ' ', strip_tags($ar)),
            'ar_proposed' => '',
            'status' => 'todo',
        ];
    }

    if ($champs === []) {
        continue;
    }

    ++$produits;

    foreach ($champs as $ligne) {
        $lignes[] = $ligne;
    }

    if ($produits >= $combien) {
        break;
    }
}

$file = __DIR__ . '/translate-ar.csv';
$handle = fopen($file, 'w');
fwrite($handle, "\xEF\xBB\xBF");
fputcsv($handle, ['id_product', 'field', 'ventes', 'fr', 'ar_current', 'ar_proposed', 'status']);

foreach ($lignes as $ligne) {
    fputcsv($handle, $ligne);
}

fclose($handle);

printf("%d produit(s) · %d ligne(s) à traduire\n", $produits, count($lignes));
printf("écrit : %s\n\n", $file);

printf("%-6s %-6s %s\n", 'fiche', 'ventes', 'nom français');

$vus = [];

foreach ($lignes as $ligne) {
    if ($ligne['field'] !== 'name' || isset($vus[$ligne['id_product']])) {
        continue;
    }

    $vus[$ligne['id_product']] = true;
    printf("%-6s %-6s %s\n", $ligne['id_product'], $ligne['ventes'], mb_substr($ligne['fr'], 0, 58));

    if (count($vus) >= 30) {
        break;
    }
}

echo "\nÀ REMPLIR : ar_proposed, puis status=approved ligne par ligne.\n";
echo "AUCUNE écriture dans le catalogue par ce script.\n";
