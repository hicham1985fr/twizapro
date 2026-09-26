<?php
/**
 * E1 — COMBIEN DE CE QUE LIT UN CLIENT ARABOPHONE EST EN ARABE ?
 *
 * L'arabe est la langue PAR DÉFAUT de cette boutique (id 3). La question n'est
 * donc pas « la traduction est-elle complète » mais « la boutique parle-t-elle
 * sa propre langue ».
 *
 * Trois états, et le deuxième est le piège : un champ peut être REMPLI et
 * contenir le texte français — la ligne existe, un audit qui compte les lignes
 * passe, et le client lit du français.
 *
 *   vide          rien du tout
 *   = français    rempli, mais identique au champ français
 *   sans arabe    rempli, différent du français, et sans un seul caractère arabe
 *
 * LECTURE SEULE. Usage : php modules/twizasolidarity/bin/i18n/measure-ar.php
 */
define('_PS_ADMIN_DIR_', '/home/u811419378/domains/twiza.pro/public_html/adminstationa');
require_once 'config/config.inc.php';
while (ob_get_level() > 0) { ob_end_flush(); }

/* PrestaShop éteint display_errors : sans ce filet une erreur fatale ne laisse
   RIEN à l'écran, et on cherche la panne là où elle n'est pas. Appris deux fois
   aujourd'hui — une fois sur `exec` désactivé, une fois ici. */
register_shutdown_function(static function (): void {
    $e = error_get_last();

    if ($e !== null && in_array($e['type'], [E_ERROR, E_PARSE, E_COMPILE_ERROR], true)) {
        fwrite(STDERR, sprintf("FATALE : %s — %s:%d\n", $e['message'], $e['file'], $e['line']));
    }
});

$db = Db::getInstance();
$P = _DB_PREFIX_;

/* Le motif qui dit « il y a au moins un caractère arabe ici ».
   QUATRE ANTISLASHS, et c'est une chaîne qui traverse DEUX analyseurs : PHP en
   laisse deux, puis l'analyseur de chaînes de MySQL en laisse un, et le moteur
   d'expressions régulières reçoit enfin `\x{0600}`. Avec deux seulement, MySQL
   mange le dernier, le moteur lit `[x{0600}-x{06FF}]` et répond « range out of
   order in character class » — une erreur qui ne parle pas d'arabe du tout. */
$arabe = "REGEXP '[\\\\x{0600}-\\\\x{06FF}]'";

/**
 * @return array{total: int, vide: int, meme: int, sansArabe: int}
 */
$etat = static function (string $table, string $key, string $field, string $extra) use ($db, $P, $arabe): array {
    $from = "FROM `{$P}{$table}` ar
             JOIN `{$P}{$table}` fr ON fr.`{$key}` = ar.`{$key}` AND fr.`id_lang` = 2
             $extra AND ar.`id_lang` = 3";

    return [
        'total' => (int) $db->getValue("SELECT COUNT(*) $from"),
        'vide' => (int) $db->getValue(
            "SELECT COUNT(*) $from AND (ar.`$field` IS NULL OR TRIM(ar.`$field`) = '')"),
        'meme' => (int) $db->getValue(
            "SELECT COUNT(*) $from AND TRIM(ar.`$field`) <> '' AND TRIM(ar.`$field`) = TRIM(fr.`$field`)"),
        'sansArabe' => (int) $db->getValue(
            "SELECT COUNT(*) $from AND TRIM(ar.`$field`) <> ''
                AND TRIM(ar.`$field`) <> TRIM(fr.`$field`) AND ar.`$field` NOT $arabe"),
    ];
};

$actifs = "JOIN `{$P}product` p ON p.`id_product` = ar.`id_product` AND p.`active` = 1 WHERE 1";
$catsActives = "JOIN `{$P}category` c ON c.`id_category` = ar.`id_category` AND c.`active` = 1 WHERE 1";

$cibles = [
    'produits · nom' => ['product_lang', 'id_product', 'name', $actifs],
    'produits · résumé' => ['product_lang', 'id_product', 'description_short', $actifs],
    'produits · description' => ['product_lang', 'id_product', 'description', $actifs],
    'catégories · nom' => ['category_lang', 'id_category', 'name', $catsActives],
    'caractéristiques' => ['feature_lang', 'id_feature', 'name', 'WHERE 1'],
    'valeurs de caractéristique' => ['feature_value_lang', 'id_feature_value', 'value', 'WHERE 1'],
];

printf("%-28s %7s %7s %11s %11s %13s\n",
    'ce que lit le client', 'total', 'vide', '= français', 'sans arabe', 'en arabe');
printf("%s\n", str_repeat('-', 82));

$totalChamps = 0;
$totalManquants = 0;

foreach ($cibles as $label => [$table, $key, $field, $extra]) {
    $e = $etat($table, $key, $field, $extra);
    $manquant = $e['vide'] + $e['meme'] + $e['sansArabe'];
    $ok = $e['total'] - $manquant;

    printf("%-28s %7d %7d %11d %11d %7d (%3.0f %%)\n",
        $label, $e['total'], $e['vide'], $e['meme'], $e['sansArabe'], $ok,
        $e['total'] > 0 ? 100 * $ok / $e['total'] : 0);

    $totalChamps += $e['total'];
    $totalManquants += $manquant;
}

printf("\nTOTAL : %d champ(s) · %d sans arabe utilisable (%.1f %%)\n",
    $totalChamps, $totalManquants,
    $totalChamps > 0 ? 100 * $totalManquants / $totalChamps : 0);

/* Ce qu'une page de liste montre vraiment : des noms. */
echo "\nexemples de noms qu'un client arabophone lit aujourd'hui :\n";

foreach ((array) $db->executeS(
    "SELECT ar.`name` FROM `{$P}product_lang` ar
       JOIN `{$P}product` p ON p.`id_product` = ar.`id_product` AND p.`active` = 1
      WHERE ar.`id_lang` = 3 AND ar.`name` NOT $arabe LIMIT 8") as $row) {
    echo '  · ', mb_substr((string) $row['name'], 0, 62), "\n";
}
