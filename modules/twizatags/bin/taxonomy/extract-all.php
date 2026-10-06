<?php
/**
 * Phase 5 — ce que les 910 produits ACTIFS disent d'eux-mêmes.
 *
 * Même règle que la phase 1, étendue de 16 produits à toute la boutique :
 * une valeur n'est retenue que si le produit l'énonce. Lecture seule ;
 * produit `extracted-all.json`, que `features-all.php` écrira ensuite.
 *
 * Le vocabulaire et les politiques d'arbitrage vivent dans `vocabulary.php`.
 */
define('_PS_ADMIN_DIR_', '/home/u811419378/domains/twiza.pro/public_html/adminstationa');
require_once 'config/config.inc.php';
while (ob_get_level() > 0) { ob_end_flush(); }

$V = require __DIR__ . '/vocabulary.php';
$db = Db::getInstance();
$P = _DB_PREFIX_;

/** Limites de mot : « set » vivait dans « Khemisset ». */
$says = static function (string $text, string $needle): bool {
    $re = '~(?<![\p{L}\p{N}])' . preg_quote(mb_strtolower($needle), '~') . '(?![\p{L}\p{N}])~u';

    return preg_match($re, $text) === 1;
};

$rows = (array) $db->executeS(
    "SELECT p.id_product,
            ar.name AS n_ar, ar.description AS d_ar, ar.description_short AS s_ar,
            fr.name AS n_fr, fr.description AS d_fr, fr.description_short AS s_fr
       FROM `{$P}product` p
       LEFT JOIN `{$P}product_lang` ar ON ar.id_product = p.id_product AND ar.id_lang = 3
       LEFT JOIN `{$P}product_lang` fr ON fr.id_product = p.id_product AND fr.id_lang = 2
      WHERE p.active = 1
      ORDER BY p.id_product");

$found = [];
$conflicts = ['Matière' => 0, 'Style' => 0];

foreach ($rows as $row) {
    $name = mb_strtolower(strip_tags((string) $row['n_ar'] . ' ' . (string) $row['n_fr']));
    $all = mb_strtolower(strip_tags(implode(' ', [
        $row['n_ar'], $row['d_ar'], $row['s_ar'],
        $row['n_fr'], $row['d_fr'], $row['s_fr'],
    ])));

    $got = [];

    foreach ($V['rules'] as $feature => $values) {
        $text = $V['source'][$feature] === 'name' ? $name : $all;
        $matched = [];

        foreach ($values as $value => $needles) {
            foreach ($needles as $needle) {
                if ($says($text, $needle)) {
                    $matched[] = $value;

                    break;
                }
            }
        }

        if ($matched === []) {
            continue;
        }

        switch ($V['policy'][$feature]) {
            case 'unique':
                /* Deux matières annoncées = aucune écrite. Le doute reste doute. */
                if (count($matched) > 1) {
                    ++$conflicts['Matière'];

                    continue 2;
                }

                $got[$feature] = $matched[0];
                break;

            case 'style':
                /* Vintage est le plus spécifique et gagne. Traditionnel ET
                   Contemporain ensemble — 27 produits — ne donnent rien. */
                if (in_array('Vintage', $matched, true)) {
                    $got[$feature] = 'Vintage';
                } elseif (count($matched) > 1) {
                    ++$conflicts['Style'];
                } else {
                    $got[$feature] = $matched[0];
                }

                break;

            default:
                /* La liste va du précis au général : le premier gagne. */
                $got[$feature] = $matched[0];
        }
    }

    if ($got !== []) {
        $found[(int) $row['id_product']] = $got;
    }
}

file_put_contents(__DIR__ . '/extracted-all.json',
    json_encode($found, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));

$total = count($rows);

echo "$total produits actifs lus\n\nCOUVERTURE\n";

foreach (array_keys($V['rules']) as $feature) {
    $n = 0;
    $byValue = [];

    foreach ($found as $got) {
        if (isset($got[$feature])) {
            ++$n;
            $byValue[$got[$feature]] = ($byValue[$got[$feature]] ?? 0) + 1;
        }
    }

    printf("  %-10s %3d / %d  (%.1f %%)  %d valeur(s)\n",
        $feature, $n, $total, 100 * $n / $total, count($byValue));
}

printf("\n  produits avec au moins une valeur : %d (%.1f %%)\n",
    count($found), 100 * count($found) / $total);
printf("  écartés par ambiguïté — matière : %d · style : %d\n",
    $conflicts['Matière'], $conflicts['Style']);

echo "\nVALEURS RETENUES, par caractéristique\n";

foreach (array_keys($V['rules']) as $feature) {
    $byValue = [];

    foreach ($found as $got) {
        if (isset($got[$feature])) {
            $byValue[$got[$feature]] = ($byValue[$got[$feature]] ?? 0) + 1;
        }
    }

    arsort($byValue);
    echo "  $feature : ";
    $parts = [];

    foreach ($byValue as $value => $n) {
        $parts[] = "$value $n";
    }

    echo implode(' · ', $parts), "\n";
}
