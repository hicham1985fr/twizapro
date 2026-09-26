<?php
/**
 * Phase 1 — les caractéristiques structurées, sur les deux catégories de
 * lancement que le CPS nomme lui-même au §17 : Tapis et Dinanderie.
 *
 * N'ÉCRIT QUE CE QUE LE PRODUIT DIT DE LUI-MÊME. Les valeurs viennent de
 * `extracted.json`, produit par une extraction à limites de mot sur le nom et
 * les descriptions, dans les deux langues. Ce qui n'y figure pas reste vide et
 * est listé à la fin : c'est du travail humain, pas une valeur à deviner.
 *
 * Idempotent : une caractéristique ou une valeur déjà présente est réutilisée,
 * jamais recréée. Relancer ne double rien.
 *
 * `--apply` pour écrire ; sans lui, rien n'est écrit.
 */
define('_PS_ADMIN_DIR_', '/home/u811419378/domains/twiza.pro/public_html/adminstationa');
require_once 'config/config.inc.php';
while (ob_get_level() > 0) { ob_end_flush(); }

$apply = in_array('--apply', $argv, true);
$found = json_decode((string) file_get_contents(__DIR__ . '/extracted.json'), true);

if (!is_array($found)) {
    exit("extracted.json introuvable — relancer extract.php\n");
}

/* fr / ar / en pour chaque libellé. L'anglais est inactif sur cette boutique
   mais PrestaShop exige une valeur par langue installée. */
$L = [2 => 'fr', 3 => 'ar', 1 => 'en'];

$featureNames = [
    'Matière'   => ['fr' => 'Matière',   'ar' => 'المادّة',   'en' => 'Material'],
    'Technique' => ['fr' => 'Technique', 'ar' => 'التقنية',   'en' => 'Technique'],
    'Origine'   => ['fr' => 'Origine',   'ar' => 'المنشأ',     'en' => 'Origin'],
    'Type'      => ['fr' => 'Type',      'ar' => 'النوع',      'en' => 'Type'],
];

$valueNames = [
    'Cuivre'           => ['fr' => 'Cuivre',           'ar' => 'نحاس',                'en' => 'Copper'],
    'Textile recyclé'  => ['fr' => 'Textile recyclé',  'ar' => 'نسيج مُعاد تدويره',  'en' => 'Recycled textile'],
    'Martelé'          => ['fr' => 'Martelé',          'ar' => 'مطروق',               'en' => 'Hammered'],
    'Tissé à la main'  => ['fr' => 'Tissé à la main',  'ar' => 'منسوج يدويًّا',        'en' => 'Hand-woven'],
    'Fait main'        => ['fr' => 'Fait main',        'ar' => 'صناعة يدوية',         'en' => 'Handmade'],
    'Boujaad'          => ['fr' => 'Boujaad',          'ar' => 'بجعد',                'en' => 'Boujaad'],
    'Khémisset'        => ['fr' => 'Khémisset',        'ar' => 'الخميسات',           'en' => 'Khemisset'],
    'Azilal'           => ['fr' => 'Azilal',           'ar' => 'أزيلال',              'en' => 'Azilal'],
    'Beni Ouarain'     => ['fr' => 'Beni Ouarain',     'ar' => 'بني وارين',          'en' => 'Beni Ouarain'],
    'Taznakht'         => ['fr' => 'Taznakht',         'ar' => 'تازناخت',            'en' => 'Taznakht'],
    'Tapis'            => ['fr' => 'Tapis',            'ar' => 'زربية',               'en' => 'Rug'],
    'Boucherouite'     => ['fr' => 'Boucherouite',     'ar' => 'بوشرويط',            'en' => 'Boucherouite'],
    'Coffret'          => ['fr' => 'Coffret',          'ar' => 'طقم',                 'en' => 'Set'],
    'Théière'          => ['fr' => 'Théière',          'ar' => 'إبريق',               'en' => 'Teapot'],
    'Bracelet'         => ['fr' => 'Bracelet',         'ar' => 'سوار',                'en' => 'Bracelet'],
    'Mug'              => ['fr' => 'Mug',              'ar' => 'كوب',                 'en' => 'Mug'],
    'Gobelet'          => ['fr' => 'Gobelet',          'ar' => 'قدح',                 'en' => 'Cup'],
    'Gourde'           => ['fr' => 'Gourde',           'ar' => 'قنينة',               'en' => 'Flask'],
];

$db = Db::getInstance();
$P = _DB_PREFIX_;

/** La caractéristique, réutilisée si elle existe déjà sous ce nom français. */
$featureId = static function (string $key) use ($db, $P, $featureNames, $L, $apply): int {
    $existing = (int) $db->getValue(
        "SELECT f.id_feature FROM `{$P}feature` f
           JOIN `{$P}feature_lang` fl ON fl.id_feature = f.id_feature AND fl.id_lang = 2
          WHERE fl.name = '" . pSQL($featureNames[$key]['fr']) . "'");

    if ($existing > 0) {
        return $existing;
    }

    if (!$apply) {
        return 0;
    }

    $feature = new Feature();

    foreach ($L as $idLang => $iso) {
        $feature->name[$idLang] = $featureNames[$key][$iso];
    }

    $feature->add();

    return (int) $feature->id;
};

/** La valeur, réutilisée si elle existe déjà sur cette caractéristique. */
$valueId = static function (int $idFeature, string $key) use ($db, $P, $valueNames, $L, $apply): int {
    if ($idFeature < 1) {
        return 0;
    }

    $existing = (int) $db->getValue(
        "SELECT v.id_feature_value FROM `{$P}feature_value` v
           JOIN `{$P}feature_value_lang` vl ON vl.id_feature_value = v.id_feature_value AND vl.id_lang = 2
          WHERE v.id_feature = $idFeature AND vl.value = '" . pSQL($valueNames[$key]['fr']) . "'");

    if ($existing > 0) {
        return $existing;
    }

    if (!$apply) {
        return 0;
    }

    $value = new FeatureValue();
    $value->id_feature = $idFeature;

    foreach ($L as $idLang => $iso) {
        $value->value[$idLang] = $valueNames[$key][$iso];
    }

    $value->add();

    return (int) $value->id;
};

$features = [];

foreach (array_keys($featureNames) as $key) {
    $features[$key] = $featureId($key);
    printf("  caractéristique %-10s id=%s\n", $key, $features[$key] ?: '(à créer)');
}

echo "\n";

$written = 0;
$already = 0;
$missing = [];

foreach ($found as $idProduct => $got) {
    foreach ($featureNames as $key => $ignored) {
        if (!isset($got[$key])) {
            $missing[$key][] = (int) $idProduct;

            continue;
        }

        $idFeature = $features[$key];
        $idValue = $valueId($idFeature, $got[$key]);

        if ($idFeature < 1 || $idValue < 1) {
            continue;
        }

        $link = (int) $db->getValue(
            "SELECT COUNT(*) FROM `{$P}feature_product`
              WHERE id_product = " . (int) $idProduct . " AND id_feature = $idFeature");

        if ($link > 0) {
            ++$already;

            continue;
        }

        if ($apply) {
            $db->insert('feature_product', [
                'id_feature' => $idFeature,
                'id_product' => (int) $idProduct,
                'id_feature_value' => $idValue,
            ]);
        }

        ++$written;
    }
}

printf("%s : %d liaison(s) %s, %d déjà en place\n",
    $apply ? 'ÉCRIT' : 'SIMULATION', $written, $apply ? 'écrites' : 'à écrire', $already);

echo "\nÀ SAISIR PAR UN HUMAIN — le texte du produit ne le dit pas :\n";

foreach ($missing as $key => $ids) {
    printf("  %-10s %2d produit(s) : %s\n", $key, count($ids), implode(', ', $ids));
}
