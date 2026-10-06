<?php
/** Les 887 regroupés par MÉTIER, pas par type. Lecture seule. */
define('_PS_ADMIN_DIR_', '/home/u811419378/domains/twiza.pro/public_html/adminstationa');
require_once 'config/config.inc.php';
while (ob_get_level() > 0) { ob_end_flush(); }

$db = Db::getInstance();
$P = _DB_PREFIX_;

$trades = [
    'Cosmétique / soin' => ['savon', 'crème', 'creme', 'sérum', 'serum', 'gel ', 'masque',
        'déodorant', 'spray', 'shampoing', 'baume', 'parfum', 'huile', 'poudre', 'distill',
        'eau de rose', 'henné', 'nilaa', 'capillaire', 'صابون', 'كريم', 'زيت', 'عطر'],
    'Terroir / alimentaire' => ['miel', 'couscous', 'safran', 'thym', 'herbes', 'épices',
        'vinaigre', 'confiture', 'thé', 'dattes', 'amlou', 'berkoukes', 'oignons', 'olive',
        'عسل', 'كسكس', 'زعفران', 'تمر'],
    'Habillement' => ['caftan', 'jellaba', 'djellaba', 'robe', 'veste', 'kimono', 'foulard',
        'châle', 'tenue', 'ensemble', 'babouche', 'قفطان', 'جلابة', 'فستان'],
    'Maroquinerie' => ['sac ', 'pochette', 'portefeuille', 'ceinture', 'cuir', 'حقيبة', 'جلد'],
    'Artisanat objet' => ['tapis', 'plateau', 'panier', 'théière', 'lampe', 'lanterne',
        'miroir', 'coussin', 'poterie', 'tajine', 'céramique', 'sculpture', 'bol', 'tasse',
        'زربية', 'صينية', 'سلة', 'فخار'],
    'Bijouterie' => ['bijou', 'collier', 'bracelet', 'bague', 'boucle', 'مجوهرات', 'عقد'],
];

$rows = (array) $db->executeS(
    "SELECT p.id_product, fr.name AS fr, ar.name AS ar
       FROM `{$P}category_product` cp
       JOIN `{$P}product` p ON p.id_product = cp.id_product AND p.active = 1
       LEFT JOIN `{$P}product_lang` fr ON fr.id_product = p.id_product AND fr.id_lang = 2
       LEFT JOIN `{$P}product_lang` ar ON ar.id_product = p.id_product AND ar.id_lang = 3
      WHERE cp.id_category = 186");

$hits = array_fill_keys(array_keys($trades), 0);
$none = 0;

foreach ($rows as $row) {
    $hay = mb_strtolower(trim($row['fr'] . ' ' . $row['ar']));
    $found = false;

    foreach ($trades as $trade => $needles) {
        foreach ($needles as $needle) {
            if (preg_match('~(?<![\p{L}\p{N}])' . preg_quote(mb_strtolower($needle), '~') . '~u', $hay) === 1) {
                ++$hits[$trade];
                $found = true;

                break 2;
            }
        }
    }

    if (!$found) {
        ++$none;
    }
}

arsort($hits);
$t = count($rows);

printf("« فن المغرب » — %d produits, par métier :\n\n", $t);

foreach ($hits as $trade => $n) {
    printf("  %-24s %4d   %5.1f %%\n", $trade, $n, 100 * $n / $t);
}

printf("  %-24s %4d   %5.1f %%\n", 'non classés', $none, 100 * $none / $t);
