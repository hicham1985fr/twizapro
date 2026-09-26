<?php
/**
 * A9 — OÙ LE TEXTE FAIT DE LA COOPÉRATIVE LE VENDEUR.
 *
 * Principe 10 : TWIZA est le vendeur, la coopérative est un fournisseur payé
 * équitablement. Une fiche qui dit « proposé par la Coopérative X » déplace la
 * vente vers elle — ce qui est faux juridiquement, et ce que le client lit.
 *
 * DÉTECTION SEULE. Rien n'est réécrit : une description est du contenu
 * éditorial, et un script qui réécrit la prose d'un catalogue produit des
 * phrases que personne n'a relues. Le fichier sort avec une proposition par
 * ligne, à valider ou à corriger par un humain.
 *
 * Produit `seller-wording.csv`.
 */
define('_PS_ADMIN_DIR_', '/home/u811419378/domains/twiza.pro/public_html/adminstationa');
require_once 'config/config.inc.php';
while (ob_get_level() > 0) { ob_end_flush(); }

$db = Db::getInstance();
$P = _DB_PREFIX_;

/* Les tournures qui font du fournisseur un vendeur, et leur remplacement
   proposé. L'ordre compte : la première qui correspond décrit la ligne. */
$patterns = [
    'proposé par'   => 'fabriqué par',
    'proposée par'  => 'fabriquée par',
    'proposés par'  => 'fabriqués par',
    'vendu par'     => 'fabriqué par',
    'vendue par'    => 'fabriquée par',
    'en vente par'  => 'fabriqué par',
    'تقترحه'        => 'من إنتاج',
    'تقترحها'       => 'من إنتاج',
    'يبيعه'         => 'من إنتاج',
    'تبيعه'         => 'من إنتاج',
];

$fields = ['name', 'description_short', 'description'];
$rows = [];

foreach ($patterns as $needle => $suggested) {
    foreach ($fields as $field) {
        $found = (array) $db->executeS(
            "SELECT pl.id_product, pl.id_lang, pl.`$field` AS body, p.active
               FROM `{$P}product_lang` pl
               JOIN `{$P}product` p ON p.id_product = pl.id_product
              WHERE pl.`$field` LIKE '%" . pSQL($needle) . "%'");

        foreach ($found as $row) {
            $body = strip_tags((string) $row['body']);
            $at = mb_stripos($body, $needle);
            $sentence = $at === false
                ? mb_substr($body, 0, 160)
                : trim(mb_substr($body, max(0, $at - 70), 180));

            $key = $row['id_product'] . '|' . $row['id_lang'] . '|' . $field . '|' . $needle;

            $rows[$key] = [
                'id_product' => (int) $row['id_product'],
                'active' => (int) $row['active'],
                'id_lang' => (int) $row['id_lang'],
                'field' => $field,
                'found' => $needle,
                'sentence' => preg_replace('~\s+~u', ' ', $sentence),
                'suggested_replacement' => $suggested,
                'decision' => '',
            ];
        }
    }
}

ksort($rows);

$file = __DIR__ . '/seller-wording.csv';
$handle = fopen($file, 'w');
fwrite($handle, "\xEF\xBB\xBF");

$header = ['id_product', 'active', 'id_lang', 'field', 'found', 'sentence', 'suggested_replacement', 'decision'];
fputcsv($handle, $header);

foreach ($rows as $row) {
    fputcsv($handle, $row);
}

fclose($handle);

printf("%d occurrence(s) sur %d produit(s)\n", count($rows),
    count(array_unique(array_column($rows, 'id_product'))));
printf("écrit : %s\n\n", $file);

foreach ($rows as $row) {
    printf("  produit %-5s lang %d · %-17s « %s »\n    → « %s »  trouvé : %s\n",
        $row['id_product'], $row['id_lang'], $row['field'],
        mb_substr($row['sentence'], 0, 90), $row['suggested_replacement'], $row['found']);
}

echo "\nÀ TRANCHER PAR UN HUMAIN : decision = apply | keep | rewrite\n";
echo "RIEN N'A ÉTÉ MODIFIÉ par ce script.\n";
