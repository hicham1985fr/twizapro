<?php
/**
 * Ce que les 16 produits pilotes DISENT d'eux-mêmes — rien de plus.
 *
 * Lecture seule. Une valeur n'est retenue que si elle apparaît littéralement
 * dans le nom ou la description du produit, dans l'une des deux langues.
 * Ce qui n'y est pas reste vide et sera listé comme « à saisir ».
 */
define('_PS_ADMIN_DIR_', '/home/u811419378/domains/twiza.pro/public_html/adminstationa');
require_once 'config/config.inc.php';
while (ob_get_level() > 0) { ob_end_flush(); }

$db = Db::getInstance();
$P = _DB_PREFIX_;

/* Chaque règle : valeur => motifs qui la prouvent, dans le texte du produit. */
$rules = [
    'Matière' => [
        'Cuivre' => ['cuivre', 'نحاس'],
        'Textile recyclé' => ['tissus recyclés', 'textile recyclé'],
    ],
    'Technique' => [
        'Martelé' => ['martelé', 'martelée', 'مطروق'],
        'Tissé à la main' => ['tissé à la main', 'tissée à la main', 'tissées à la main'],
        'Fait main' => ['fait main', 'façonnée à la main', 'façonné à la main', 'مصنوع يدويا', 'يدويا'],
    ],
    'Origine' => [
        'Boujaad' => ['boujaad', 'boujad', 'بجعد'],
        'Khémisset' => ['khemisset', 'khémisset', 'الخميسات'],
        'Azilal' => ['azilal', 'أزيلال'],
        'Beni Ouarain' => ['beni ouarain', 'béni ouarain', 'بني وارين'],
        'Taznakht' => ['taznakht', 'تازناخت'],
    ],
    'Type' => [
        /* du plus précis au plus général : le premier motif trouvé gagne */
        'Boucherouite' => ['boucherouite'],
        'Coffret' => ['set', 'coffret'],
        'Théière' => ['théière', 'cafetière', 'إبريق'],
        'Bracelet' => ['bracelet', 'سوار'],
        'Mug' => ['mug', 'كوب'],
        'Gobelet' => ['gobelet'],
        'Gourde' => ['gourde', 'قنينة', 'bouteille'],
        'Tapis' => ['tapis', 'زربية'],
    ],
];

$found = [];
$rows = (array) $db->executeS(
    "SELECT cp.id_category, p.id_product,
            ar.name AS n_ar, ar.description AS d_ar, ar.description_short AS s_ar,
            fr.name AS n_fr, fr.description AS d_fr, fr.description_short AS s_fr
       FROM `{$P}category_product` cp
       JOIN `{$P}product` p ON p.id_product = cp.id_product AND p.active = 1
       LEFT JOIN `{$P}product_lang` ar ON ar.id_product = p.id_product AND ar.id_lang = 3
       LEFT JOIN `{$P}product_lang` fr ON fr.id_product = p.id_product AND fr.id_lang = 2
      WHERE cp.id_category IN (133, 134)
      ORDER BY cp.id_category, p.id_product");

printf("%-5s %-36s %-16s %-18s %-14s %s\n", 'id', 'produit', 'Matière', 'Technique', 'Origine', 'Type');
printf("%s\n", str_repeat('-', 118));

foreach ($rows as $row) {
    $hay = mb_strtolower(strip_tags(implode(' ', [
        $row['n_ar'], $row['d_ar'], $row['s_ar'],
        $row['n_fr'], $row['d_fr'], $row['s_fr'],
    ])));

    $got = [];

    foreach ($rules as $feature => $values) {
        foreach ($values as $value => $needles) {
            foreach ($needles as $needle) {
                /* LIMITES DE MOT. « set  » se trouvait dans « Khemisset », et
                   un tapis est devenu un Set. Une sous-chaîne sur un vrai
                   catalogue, c'est un attribut faux sur un vrai produit. */
                $re = "~(?<![\\p{L}\\p{N}])" . preg_quote(mb_strtolower($needle), "~")
                    . "(?![\\p{L}\\p{N}])~u";

                if (preg_match($re, $hay) === 1) {
                    /* Le Type le plus précis gagne : « Tapis » ne doit pas
                       écraser « Boucherouite ». Premier motif trouvé = le
                       plus précis, car l'ordre des règles va du précis au
                       général. */
                    if (!isset($got[$feature])) {
                        $got[$feature] = $value;
                    }

                    break;
                }
            }
        }
    }

    $found[(int) $row['id_product']] = $got;

    printf("%-5s %-36s %-16s %-18s %-14s %s\n",
        $row['id_product'],
        mb_substr((string) ($row['n_fr'] ?: $row['n_ar']), 0, 34),
        $got['Matière'] ?? '—',
        $got['Technique'] ?? '—',
        $got['Origine'] ?? '—',
        $got['Type'] ?? '—');
}

/* Ce qui manque, compté */
echo "\nCouverture sur ", count($rows), " produits :\n";

foreach (array_keys($rules) as $feature) {
    $n = 0;

    foreach ($found as $got) {
        if (isset($got[$feature])) { ++$n; }
    }

    printf("  %-12s %2d / %2d\n", $feature, $n, count($rows));
}

file_put_contents(__DIR__ . '/extracted.json', json_encode($found, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));
