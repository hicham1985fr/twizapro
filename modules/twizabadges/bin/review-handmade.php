<?php
/**
 * A5b — LA LISTE QUE LE PROPRIÉTAIRE DOIT TRANCHER, et rien d'autre.
 *
 * Depuis la migration 1.39.0, « Fait main » est une AFFIRMATION (claim) : ses 40
 * assignations attendent chacune une attestation avec sa base de vérification,
 * et aucune ne s'affiche en attendant. Ce script n'en retire ni n'en atteste
 * aucune — il les met en face l'une de l'autre pour qu'un humain décide.
 *
 * LECTURE SEULE. Produit `review-handmade.csv`.
 *
 * LE SIGNAL « invraisemblable » N'EST PAS UN VERDICT. Il dit seulement : ce
 * produit est rangé dans un rayon (Terroir, Beauté & Soin) où « fait main »
 * décrit rarement l'objet — du cumin, des dattes, du couscous ne sont pas
 * façonnés à la main au sens où une zerbia l'est. Certains le seront quand
 * même : un savon coulé et coupé à la main l'est. D'où une colonne, pas une
 * suppression.
 *
 * AUCUNE DONNÉE PERSONNELLE : identifiant, nom public, rayon, type. Rien
 * d'autre ne sort.
 */
define('_PS_ADMIN_DIR_', '/home/u811419378/domains/twiza.pro/public_html/adminstationa');
require_once 'config/config.inc.php';
while (ob_get_level() > 0) { ob_end_flush(); }

$db = Db::getInstance();
$P = _DB_PREFIX_;

/* Les rayons où « fait main » décrit rarement l'objet vendu. */
$suspectRayons = [192 => 'Terroir', 211 => 'Beauté & Soin'];

$rows = (array) $db->executeS(
    "SELECT a.id_ts_badge_assignment AS assignment, a.entity_id AS id_product,
            pl.name AS name_fr, ar.name AS name_ar,
            vl.value AS type_value,
            a.created_at, a.assigned_by_employee,
            (SELECT COUNT(*) FROM `{$P}ts_badge_attestation` t
              WHERE t.id_ts_badge_assignment = a.id_ts_badge_assignment
                AND t.withdrawn_at IS NULL) AS attested
       FROM `{$P}ts_badge_assignment` a
       JOIN `{$P}ts_badge` b ON b.id_ts_badge = a.id_ts_badge AND b.code = 'DEMO-HANDMADE'
       JOIN `{$P}product` p ON p.id_product = a.entity_id AND p.active = 1
       LEFT JOIN `{$P}product_lang` pl ON pl.id_product = a.entity_id AND pl.id_lang = 2
       LEFT JOIN `{$P}product_lang` ar ON ar.id_product = a.entity_id AND ar.id_lang = 3
       LEFT JOIN `{$P}feature_product` fp ON fp.id_product = a.entity_id
            AND fp.id_feature = (SELECT f.id_feature FROM `{$P}feature` f
                                   JOIN `{$P}feature_lang` fl ON fl.id_feature = f.id_feature AND fl.id_lang = 2
                                  WHERE fl.name = 'Type')
       LEFT JOIN `{$P}feature_value_lang` vl ON vl.id_feature_value = fp.id_feature_value AND vl.id_lang = 2
      WHERE a.entity_type = 'product'
      ORDER BY a.entity_id");

$out = [];
$suspect = 0;

foreach ($rows as $row) {
    $idProduct = (int) $row['id_product'];

    $rayons = array_column((array) $db->executeS(
        "SELECT cp.id_category FROM `{$P}category_product` cp
          WHERE cp.id_product = $idProduct AND cp.id_category IN (" . implode(',', array_keys($suspectRayons)) . ')'),
        'id_category');

    $labels = [];

    foreach ($rayons as $idCategory) {
        $labels[] = $suspectRayons[(int) $idCategory];
    }

    $implausible = $labels !== [];

    if ($implausible) {
        ++$suspect;
    }

    $out[] = [
        'id_assignment' => (int) $row['assignment'],
        'id_product' => $idProduct,
        'name_fr' => (string) $row['name_fr'],
        'name_ar' => (string) $row['name_ar'],
        'type' => (string) ($row['type_value'] ?? ''),
        'rayon_suspect' => implode(' + ', $labels),
        'implausible' => $implausible ? 'yes' : 'no',
        'attested' => ((int) $row['attested']) > 0 ? 'yes' : 'no',
        'decision' => '',
        'basis_if_attested' => '',
    ];
}

/* Les invraisemblables d'abord : c'est là que la décision est urgente. */
usort($out, static function (array $a, array $b): int {
    if ($a['implausible'] !== $b['implausible']) {
        return $a['implausible'] === 'yes' ? -1 : 1;
    }

    return $a['id_product'] <=> $b['id_product'];
});

$file = __DIR__ . '/review-handmade.csv';
$handle = fopen($file, 'w');

fwrite($handle, "\xEF\xBB\xBF");   /* BOM : Excel lit l'arabe correctement */
fputcsv($handle, array_keys($out[0] ?? ['id_assignment' => '']));

foreach ($out as $line) {
    fputcsv($handle, $line);
}

fclose($handle);

printf("%d assignation(s) « Fait main » sur produit actif · %d dans un rayon où c'est invraisemblable\n",
    count($out), $suspect);
printf("écrit : %s\n\n", $file);
printf("%-6s %-9s %-46s %-16s %s\n", 'assig', 'produit', 'nom', 'type', 'rayon');

foreach (array_slice($out, 0, 22) as $line) {
    printf("%-6s %-9s %-46s %-16s %s\n",
        $line['id_assignment'], $line['id_product'],
        mb_substr($line['name_fr'], 0, 44), $line['type'], $line['rayon_suspect']);
}

echo "\nÀ REMPLIR PAR UN HUMAIN : decision = remove | attest | keep-pending\n";
echo "  et basis_if_attested quand decision = attest.\n";
echo "AUCUNE assignation n'a été touchée par ce script.\n";
