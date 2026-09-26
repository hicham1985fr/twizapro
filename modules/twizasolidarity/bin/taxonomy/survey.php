<?php
/**
 * Que SONT les 887 ? Lecture seule, par famille de métier réelle.
 * Chaque produit est compté une seule fois, au premier motif qui le désigne
 * — du plus précis au plus général.
 */
define('_PS_ADMIN_DIR_', '/home/u811419378/domains/twiza.pro/public_html/adminstationa');
require_once 'config/config.inc.php';
while (ob_get_level() > 0) { ob_end_flush(); }

$db = Db::getInstance();
$P = _DB_PREFIX_;

/* Ordre = priorité. Un « savon à l'huile d'argan » est un savon. */
$kinds = [
    'Savon'        => ['savon', 'صابون'],
    'Crème'       => ['crème', 'creme', 'كريم'],
    'Huile'        => ['huile', 'زيت'],
    'Miel'         => ['miel', 'عسل'],
    'Épices'      => ['safran', 'thym', 'herbes', 'cumin', 'زعفران', 'زعتر', 'أعشاب', 'توابل'],
    'Couscous'     => ['couscous', 'كسكس'],
    'Poudre'       => ['poudre', 'مسحوق'],
    'Eau florale'  => ['eau de rose', 'distillée', 'ماء الورد'],
    'Caftan'       => ['caftan', 'قفطان'],
    'Djellaba'     => ['jellaba', 'djellaba', 'جلابة'],
    'Robe'         => ['robe', 'فستان'],
    'Veste'        => ['veste', 'سترة'],
    'Sac'          => ['sac ', 'حقيبة'],
    'Babouche'     => ['babouche', 'بلغة'],
    'Bijou'        => ['bijou', 'collier', 'bracelet', 'bague', 'مجوهرات', 'عقد', 'سوار'],
    'Plateau'      => ['plateau', 'صينية'],
    'Tapis'        => ['tapis', 'زربية'],
    'Théière'     => ['théière', 'إبريق'],
    'Lampe'        => ['lampe', 'lanterne', 'مصباح', 'فانوس'],
    'Panier'       => ['panier', 'سلة'],
    'Parfum'       => ['parfum', 'eau de parfum', 'عطر'],
    'Sérum'        => ['sérum', 'serum', 'سيروم'],
    'Gel'          => ['gel ', 'جل'],
    'Masque'       => ['masque', 'قناع'],
    'Déodorant'    => ['déodorant', 'deodorant', 'مزيل'],
    'Spray'        => ['spray', 'بخاخ'],
    'Shampoing'    => ['shampoing', 'shampooing', 'شامبو'],
    'Baume'        => ['baume', 'بلسم'],
    'Vinaigre'     => ['vinaigre', 'خل'],
    'Confiture'    => ['confiture', 'مربى'],
    'Thé'          => ['thé', 'شاي'],
    'Kimono'       => ['kimono', 'كيمونو'],
    'Ensemble'     => ['ensemble', 'طقم', 'tenue'],
    'Foulard'      => ['foulard', 'châle', 'chale', 'وشاح'],
    'Sculpture'    => ['sculpture', 'منحوتة'],
    'Poterie'      => ['poterie', 'tajine', 'طاجين', 'فخار'],
    'Miroir'       => ['miroir', 'مرآة'],
    'Coussin'      => ['coussin', 'وسادة'],
];

$rows = (array) $db->executeS(
    "SELECT p.id_product, fr.name AS fr, ar.name AS ar
       FROM `{$P}category_product` cp
       JOIN `{$P}product` p ON p.id_product = cp.id_product AND p.active = 1
       LEFT JOIN `{$P}product_lang` fr ON fr.id_product = p.id_product AND fr.id_lang = 2
       LEFT JOIN `{$P}product_lang` ar ON ar.id_product = p.id_product AND ar.id_lang = 3
      WHERE cp.id_category = 186");

$hits = array_fill_keys(array_keys($kinds), 0);
$none = [];

foreach ($rows as $row) {
    $hay = mb_strtolower(trim($row['fr'] . ' ' . $row['ar']));
    $found = null;

    foreach ($kinds as $kind => $needles) {
        foreach ($needles as $needle) {
            $re = '~(?<![\p{L}\p{N}])' . preg_quote(mb_strtolower($needle), '~') . '~u';

            if (preg_match($re, $hay) === 1) {
                $found = $kind;

                break 2;
            }
        }
    }

    if ($found === null) {
        $none[] = trim((string) $row['fr']) ?: trim((string) $row['ar']);
    } else {
        ++$hits[$found];
    }
}

arsort($hits);
$covered = array_sum($hits);

printf("sur %d produits :\n\n", count($rows));

foreach ($hits as $kind => $n) {
    if ($n > 0) {
        printf("  %-14s %4d\n", $kind, $n);
    }
}

printf("\n  %-14s %4d  (%.1f %%)\n", 'RECONNUS', $covered, 100 * $covered / count($rows));
printf("  %-14s %4d  (%.1f %%)\n\n", 'non reconnus', count($none), 100 * count($none) / count($rows));

echo "échantillon de non reconnus :\n";

foreach (array_slice($none, 0, 12) as $n) {
    echo '  · ', mb_substr($n, 0, 62), "\n";
}
