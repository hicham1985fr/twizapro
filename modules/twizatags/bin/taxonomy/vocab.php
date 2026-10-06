<?php
/**
 * Phase 5, préflight — QUEL VOCABULAIRE le catalogue emploie-t-il vraiment ?
 *
 * Lecture seule, sur les 910 produits actifs, nom + descriptions en ar et fr.
 * Aucune règle d'attribut n'est écrite sans être passée par ici : une valeur
 * inventée est un attribut faux sur un vrai produit, et personne ne le voit.
 *
 * Compte les produits (pas les occurrences) par motif, à limites de mot.
 */
define('_PS_ADMIN_DIR_', '/home/u811419378/domains/twiza.pro/public_html/adminstationa');
require_once 'config/config.inc.php';
while (ob_get_level() > 0) { ob_end_flush(); }

$db = Db::getInstance();
$P = _DB_PREFIX_;

$candidates = [
    'Matière' => [
        'cuivre', 'laiton', 'argent', 'or ', 'cuir', 'laine', 'coton', 'soie',
        'lin', 'céramique', 'terre cuite', 'argile', 'bois', 'cèdre', 'thuya',
        'olivier', 'raphia', 'doum', 'osier', 'jonc', 'verre', 'fer', 'étain',
        'zellige', 'plâtre', 'marbre', 'résine', 'nacre',
        'نحاس', 'صفيح', 'فضة', 'جلد', 'صوف', 'قطن', 'حرير', 'كتان', 'خزف',
        'طين', 'خشب', 'أرز', 'عرعار', 'زجاج', 'حديد', 'رخام', 'دوم', 'قصب',
    ],
    'Technique' => [
        'martelé', 'ciselé', 'gravé', 'tissé', 'tissée', 'brodé', 'brodée',
        'tressé', 'tressée', 'tourné', 'sculpté', 'cousu', 'peint', 'peinte',
        'émaillé', 'filigrane', 'tannage', 'tanné', 'noué', 'crocheté',
        'fait main', 'fait à la main', 'artisanal', 'artisanale',
        'مطروق', 'منقوش', 'محفور', 'منسوج', 'مطرز', 'مضفور', 'مخيط', 'مدبوغ',
        'مرسوم', 'يدويا', 'يدويًا', 'حرفي', 'تقليدي',
    ],
    'Origine' => [
        'fès', 'fez', 'marrakech', 'essaouira', 'safi', 'tiznit', 'salé',
        'chefchaouen', 'tétouan', 'zagora', 'ouarzazate', 'taroudant',
        'agadir', 'rabat', 'meknès', 'tafilalet', 'sefrou', 'sefrou',
        'boujaad', 'khemisset', 'azilal', 'beni ouarain', 'taznakht', 'atlas',
        'rif', 'souss', 'sahara', 'ouarzazate',
        'فاس', 'مراكش', 'الصويرة', 'آسفي', 'تيزنيت', 'سلا', 'شفشاون',
        'تطوان', 'زاكورة', 'ورزازات', 'تارودانت', 'أكادير', 'الرباط', 'مكناس',
        'بجعد', 'الخميسات', 'أزيلال', 'بني وارين', 'تازناخت', 'الأطلس', 'الريف',
    ],
    'Style' => [
        'traditionnel', 'traditionnelle', 'contemporain', 'contemporaine',
        'moderne', 'vintage', 'signature', 'berbère', 'amazigh', 'ethnique',
        'minimaliste', 'bohème', 'classique',
        'تقليدي', 'تقليدية', 'عصري', 'عصرية', 'حديث', 'أمازيغي', 'بوهيمي',
        'كلاسيكي', 'مميز',
    ],
    'Type' => [
        'plateau', 'miroir', 'bougeoir', 'suspension', 'lampe', 'applique',
        'vase', 'table', 'console', 'lanterne', 'théière', 'plat', 'bol',
        'coussin', 'pouf', 'couverture', 'hanbel', 'zerbia', 'runner',
        'kilim', 'boucherouite', 'babouche', 'caftan', 'djellaba', 'jellaba',
        'sac', 'pochette', 'ceinture', 'collier', 'bracelet', 'bague',
        'boucles', 'savon', 'huile', 'crème', 'sérum', 'shampoing', 'miel',
        'safran', 'couscous', 'panier', 'corbeille', 'tapis',
        'صينية', 'مرآة', 'شمعدان', 'مصباح', 'فانوس', 'إبريق', 'طبق', 'وسادة',
        'حنبل', 'زربية', 'كليم', 'بلغة', 'قفطان', 'جلابة', 'حقيبة', 'حزام',
        'عقد', 'سوار', 'خاتم', 'صابون', 'زيت', 'عسل', 'زعفران', 'كسكس', 'سلة',
    ],
];

$rows = (array) $db->executeS(
    "SELECT p.id_product,
            ar.name AS n_ar, ar.description AS d_ar, ar.description_short AS s_ar,
            fr.name AS n_fr, fr.description AS d_fr, fr.description_short AS s_fr
       FROM `{$P}product` p
       LEFT JOIN `{$P}product_lang` ar ON ar.id_product = p.id_product AND ar.id_lang = 3
       LEFT JOIN `{$P}product_lang` fr ON fr.id_product = p.id_product AND fr.id_lang = 2
      WHERE p.active = 1");

$hay = [];

foreach ($rows as $row) {
    $hay[(int) $row['id_product']] = mb_strtolower(strip_tags(implode(' ', [
        $row['n_ar'], $row['d_ar'], $row['s_ar'],
        $row['n_fr'], $row['d_fr'], $row['s_fr'],
    ])));
}

echo count($hay), " produits actifs lus\n";

foreach ($candidates as $feature => $needles) {
    echo "\n== $feature\n";
    $counts = [];

    foreach ($needles as $needle) {
        $re = "~(?<![\\p{L}\\p{N}])" . preg_quote(trim($needle), "~") . "(?![\\p{L}\\p{N}])~u";
        $n = 0;

        foreach ($hay as $text) {
            if (preg_match($re, $text) === 1) { ++$n; }
        }

        if ($n > 0) { $counts[trim($needle)] = $n; }
    }

    arsort($counts);

    foreach ($counts as $needle => $n) {
        printf("  %5d  %s\n", $n, $needle);
    }
}
