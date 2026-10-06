<?php
/**
 * « Couleur principale » et « Dimensions » pour les tapis (étagère 217), à la
 * demande du propriétaire, 2026-10-02 : « أضف خانتي اللون والمقاس للزرابي ».
 *
 * LA COULEUR est lue sur la photo principale de chaque tapis (planche des 24
 * photos regardée le 2026-10-02) et, quand le nom la dit (« Tapis Rouge »,
 * « Vert à lignes blanches »), sur le nom. C'est la couleur DOMINANTE, pas
 * une liste : un tapis à motifs de toutes couleurs est « Multicolore ».
 *
 * LES DIMENSIONS ne sont écrites que là où la fiche les donne (7 tapis sur 24,
 * « 380 × 77 cm » dans la description). Rien n'est estimé d'après une photo :
 * un tapis sans mesure n'a pas de valeur, et le filtre ne le montre pas.
 * Classes : Petit (côté long < 150 cm) · Moyen (150–239) · Grand (≥ 240) ·
 * Couloir (longueur ≥ 2,5 × largeur, prioritaire).
 *
 *   php bin/catalog/rug-colour-size.php            simulation
 *   php bin/catalog/rug-colour-size.php --apply    écrit (registre d'abord)
 *   php bin/catalog/rug-colour-size.php --rollback retire ce que --apply a écrit
 */
define('_PS_ADMIN_DIR_', '/home/u811419378/domains/twiza.pro/public_html/adminstationa');
chdir('/home/u811419378/domains/twiza.pro/public_html');
require_once 'config/config.inc.php';

$apply = in_array('--apply', $argv, true);
$rollback = in_array('--rollback', $argv, true);
$ledgerPath = __DIR__ . '/rug-colour-size.applied.json';
$db = Db::getInstance();
$P = _DB_PREFIX_;
const LANG = ['en' => 1, 'fr' => 2, 'ar' => 3];

$features = [
    'colour' => ['fr' => 'Couleur principale', 'ar' => 'اللون الرئيسي', 'en' => 'Main colour'],
    'size' => ['fr' => 'Dimensions', 'ar' => 'المقاس', 'en' => 'Size'],
];
$values = [
    'colour' => [
        'multi' => ['fr' => 'Multicolore', 'ar' => 'متعدّد الألوان', 'en' => 'Multicolour'],
        'rouge' => ['fr' => 'Rouge & bordeaux', 'ar' => 'أحمر وعنّابي', 'en' => 'Red & burgundy'],
        'orange' => ['fr' => 'Orange & terracotta', 'ar' => 'برتقالي وطوبي', 'en' => 'Orange & terracotta'],
        'jaune' => ['fr' => 'Jaune', 'ar' => 'أصفر', 'en' => 'Yellow'],
        'vert' => ['fr' => 'Vert', 'ar' => 'أخضر', 'en' => 'Green'],
        'bleu' => ['fr' => 'Bleu', 'ar' => 'أزرق', 'en' => 'Blue'],
        'ecru' => ['fr' => 'Écru & blanc', 'ar' => 'عاجي وأبيض', 'en' => 'Ecru & white'],
        'noirblanc' => ['fr' => 'Noir & blanc', 'ar' => 'أسود وأبيض', 'en' => 'Black & white'],
    ],
    'size' => [
        'petit' => ['fr' => 'Petit (moins de 150 cm)', 'ar' => 'صغير (أقلّ من 150 سم)', 'en' => 'Small (under 150 cm)'],
        'moyen' => ['fr' => 'Moyen (150 à 239 cm)', 'ar' => 'متوسّط (من 150 إلى 239 سم)', 'en' => 'Medium (150–239 cm)'],
        'grand' => ['fr' => 'Grand (240 cm et plus)', 'ar' => 'كبير (240 سم فأكثر)', 'en' => 'Large (240 cm and over)'],
        'couloir' => ['fr' => 'Couloir', 'ar' => 'زربية ممرّ', 'en' => 'Runner'],
    ],
];
/* id => couleur dominante, lue sur la photo (et le nom quand il la dit). */
$colour = [1244 => 'multi', 1245 => 'rouge', 1250 => 'rouge', 1251 => 'ecru', 1256 => 'ecru', 1257 => 'orange',
    1261 => 'orange', 1262 => 'bleu', 1263 => 'multi', 1264 => 'ecru', 1265 => 'noirblanc', 1266 => 'ecru',
    1267 => 'rouge', 1302 => 'multi', 1303 => 'multi', 1396 => 'multi', 1440 => 'rouge', 1948 => 'ecru',
    1949 => 'ecru', 2021 => 'jaune', 2022 => 'ecru', 2023 => 'jaune', 2024 => 'rouge', 2025 => 'vert'];
/* id => [long, large] en cm, recopiés de la description de la fiche. */
$dims = [1261 => [380, 77], 1262 => [250, 240], 1263 => [165, 110], 1264 => [295, 95], 1265 => [190, 180],
    1266 => [153, 103], 1267 => [208, 147]];
$sizeOf = static function (array $d): string {
    [$l, $w] = $d;
    if ($l >= 2.5 * $w) { return 'couloir'; }
    return $l < 150 ? 'petit' : ($l < 240 ? 'moyen' : 'grand');
};
$facetCats = [203, 217]; // la famille et l'étagère Tapis

if ($rollback) {
    $led = json_decode((string) @file_get_contents($ledgerPath), true) ?: exit("Rien à retirer.\n");
    foreach ($led['links'] as [$p, $f, $v]) { $db->delete('feature_product', 'id_product=' . (int) $p . ' AND id_feature=' . (int) $f . ' AND id_feature_value=' . (int) $v); }
    foreach ($led['facets'] as $id) { $db->delete('layered_category', 'id_layered_category=' . (int) $id); }
    foreach ($led['features'] as $id) { (new Feature((int) $id))->delete(); $db->delete('layered_indexable_feature', 'id_feature=' . (int) $id); }
    @unlink($ledgerPath);
    $f = Module::getInstanceByName('ps_facetedsearch'); if ($f && method_exists($f, 'invalidateLayeredFilterBlockCache')) { $f->invalidateLayeredFilterBlockCache(); }
    exit("Retiré.\n");
}

$plan = [];
foreach ($colour as $id => $c) { $plan[] = [$id, 'colour', $c]; }
foreach ($dims as $id => $d) { $plan[] = [$id, 'size', $sizeOf($d)]; }
foreach ($plan as [$id, $k, $v]) { printf("  %d  %-6s %s\n", $id, $k, $values[$k][$v]['fr']); }
printf("\n%d couleur(s), %d dimension(s) sur 24 tapis.\n", count($colour), count($dims));
if (!$apply) { exit("SIMULATION — ajouter --apply.\n"); }
if (is_file($ledgerPath)) { exit("Déjà appliqué (registre présent). --rollback d'abord.\n"); }

$led = ['features' => [], 'values' => [], 'links' => [], 'facets' => []];
$save = static function () use (&$led, $ledgerPath) { file_put_contents($ledgerPath, json_encode($led, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE) . "\n"); };
$save();
$ids = [];
foreach ($features as $k => $names) {
    $f = new Feature();
    foreach (LANG as $iso => $l) { $f->name[$l] = $names[$iso]; }
    $f->add() or exit("ARRÊT : caractéristique $k\n");
    $ids[$k] = (int) $f->id; $led['features'][] = $ids[$k]; $save();
    $db->insert('layered_indexable_feature', ['id_feature' => $ids[$k], 'indexable' => 1]);
    foreach ($values[$k] as $slug => $vn) {
        $fv = new FeatureValue(); $fv->id_feature = $ids[$k]; $fv->custom = 0;
        foreach (LANG as $iso => $l) { $fv->value[$l] = $vn[$iso]; }
        $fv->add() or exit("ARRÊT : valeur $slug\n");
        $values[$k][$slug]['id'] = (int) $fv->id; $led['values'][] = (int) $fv->id;
    }
    $save();
}
foreach ($plan as [$id, $k, $v]) {
    Product::addFeatureProductImport($id, $ids[$k], $values[$k][$v]['id']);
    $led['links'][] = [$id, $ids[$k], $values[$k][$v]['id']];
}
$save();
foreach ($facetCats as $cat) {
    /* After Matière, before Prix: shift the price row down. */
    $max = (int) $db->getValue("SELECT MAX(position) FROM {$P}layered_category WHERE id_category=$cat AND type<>'price'");
    $pos = $max;
    foreach (['colour', 'size'] as $k) {
        $db->insert('layered_category', ['id_shop' => 1, 'controller' => 'category', 'id_category' => $cat, 'id_value' => $ids[$k],
            'type' => 'id_feature', 'position' => ++$pos, 'filter_type' => 0, 'filter_show_limit' => 0]);
        $led['facets'][] = (int) $db->Insert_ID();
    }
    $db->update('layered_category', ['position' => $pos + 1], "id_category=$cat AND type='price'");
}
$save();
$f = Module::getInstanceByName('ps_facetedsearch');
if ($f) { if (method_exists($f, 'indexFeatures')) { $f->indexFeatures(); } if (method_exists($f, 'invalidateLayeredFilterBlockCache')) { $f->invalidateLayeredFilterBlockCache(); } }
echo "Écrit. Registre : " . basename($ledgerPath) . "\n";
