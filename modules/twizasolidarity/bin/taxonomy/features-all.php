<?php
/**
 * Phase 5 — écrire sur toute la boutique ce que `extract-all.php` a mesuré.
 *
 * Idempotent : une caractéristique, une valeur ou une liaison déjà en place
 * est réutilisée, jamais dupliquée. Relancer ne double rien.
 *
 * `--apply` pour écrire ; sans lui, rien n'est écrit.
 *
 * NE TOUCHE PAS aux 43 liaisons de la phase 1 : la liaison n'est écrite que
 * si ce produit n'a encore AUCUNE valeur pour cette caractéristique.
 */
define('_PS_ADMIN_DIR_', '/home/u811419378/domains/twiza.pro/public_html/adminstationa');
require_once 'config/config.inc.php';
while (ob_get_level() > 0) { ob_end_flush(); }

$apply = in_array('--apply', $argv, true);
$V = require __DIR__ . '/vocabulary.php';
$found = json_decode((string) file_get_contents(__DIR__ . '/extracted-all.json'), true);

if (!is_array($found) || $found === []) {
    exit("extracted-all.json introuvable ou vide — relancer extract-all.php\n");
}

$db = Db::getInstance();
$P = _DB_PREFIX_;
$L = [2 => 'fr', 3 => 'ar', 1 => 'en'];

/* ── 1 · les caractéristiques ──────────────────────────────────────────── */
$features = [];

foreach ($V['features'] as $key => $labels) {
    $id = (int) $db->getValue(
        "SELECT f.id_feature FROM `{$P}feature` f
           JOIN `{$P}feature_lang` fl ON fl.id_feature = f.id_feature AND fl.id_lang = 2
          WHERE fl.name = '" . pSQL($labels['fr']) . "'");

    if ($id < 1 && $apply) {
        $feature = new Feature();

        foreach ($L as $idLang => $iso) {
            $feature->name[$idLang] = $labels[$iso];
        }

        $feature->add();
        $id = (int) $feature->id;
        printf("  caractéristique %-10s CRÉÉE id=%d\n", $key, $id);
    } else {
        printf("  caractéristique %-10s %s\n", $key, $id > 0 ? "id=$id" : '(à créer)');
    }

    /* Sans --apply, rien n'est créé. Un id négatif veut dire « serait créée »
       — sans ça, la SIMULATION annonçait 57 liaisons pour 1 400 réelles. */
    $features[$key] = $id > 0 ? $id : -1;
}

/* ── 2 · les valeurs, puis les liaisons ────────────────────────────────── */
$valueCache = [];

$valueId = static function (int $idFeature, string $key) use (&$valueCache, $db, $P, $V, $L, $apply): int {
    if ($idFeature === 0 || !isset($V['values'][$key])) {
        return 0;
    }

    if ($idFeature < 0) {
        return -1;   /* la caractéristique elle-même serait créée */
    }

    $ck = $idFeature . '|' . $key;

    if (isset($valueCache[$ck])) {
        return $valueCache[$ck];
    }

    $id = (int) $db->getValue(
        "SELECT v.id_feature_value FROM `{$P}feature_value` v
           JOIN `{$P}feature_value_lang` vl ON vl.id_feature_value = v.id_feature_value AND vl.id_lang = 2
          WHERE v.id_feature = $idFeature AND vl.value = '" . pSQL($V['values'][$key]['fr']) . "'");

    if ($id < 1 && $apply) {
        $value = new FeatureValue();
        $value->id_feature = $idFeature;

        foreach ($L as $idLang => $iso) {
            $value->value[$idLang] = $V['values'][$key][$iso];
        }

        $value->add();
        $id = (int) $value->id;
    }

    return $valueCache[$ck] = $id > 0 ? $id : -1;
};

$written = 0;
$already = 0;
$unlabelled = [];
$createdValues = 0;
$before = (int) $db->getValue("SELECT COUNT(*) FROM `{$P}feature_value`");

foreach ($found as $idProduct => $got) {
    foreach ($got as $featureKey => $valueKey) {
        $idFeature = $features[$featureKey] ?? 0;
        $idValue = $valueId($idFeature, $valueKey);

        if (!isset($V['values'][$valueKey])) {
            /* Écrire 1 406 liaisons et en taire 9 : « Gommage » avait une règle
               et pas de libellé, et la relecture seule l'a révélé. */
            $unlabelled[$featureKey . ' = ' . $valueKey] = ($unlabelled[$featureKey . ' = ' . $valueKey] ?? 0) + 1;

            continue;
        }

        if ($idFeature === 0 || $idValue === 0) {
            continue;
        }

        /* Un id négatif = « serait créé ». Rien ne peut exister pour lui. */
        $has = $idFeature < 0 ? 0 : (int) $db->getValue(
            "SELECT COUNT(*) FROM `{$P}feature_product`
              WHERE id_product = " . (int) $idProduct . " AND id_feature = $idFeature");

        if ($has > 0) {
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

$createdValues = (int) $db->getValue("SELECT COUNT(*) FROM `{$P}feature_value`") - $before;

printf("\n%s : %d liaison(s) %s · %d déjà en place · %d valeur(s) créée(s)\n",
    $apply ? 'ÉCRIT' : 'SIMULATION',
    $written,
    $apply ? 'écrites' : 'à écrire',
    $already,
    $createdValues);

if ($unlabelled !== []) {
    echo "\nVALEURS EXTRAITES SANS LIBELLÉ — non écrites :\n";

    foreach ($unlabelled as $what => $n) {
        printf("  %-28s %d produit(s)\n", $what, $n);
    }
}

/* ── 3 · le cache des blocs de filtres, sinon la boutique montre l'ancien ─ */
if ($apply) {
    $blocks = (int) $db->getValue("SELECT COUNT(*) FROM `{$P}layered_filter_block`");
    /* Le cache des blocs de filtres appartient à ps_facetedsearch, qui expose
       son invalidation. On la lui demande au lieu d'écrire du SQL destructeur
       dans ce module — le garde 9 a raison, et PrestaShop vidait déjà ce cache
       tout seul en voyant arriver de nouvelles valeurs de caractéristique. */
    $faceted = Module::getInstanceByName('ps_facetedsearch');

    if ($faceted !== false && method_exists($faceted, 'invalidateLayeredFilterBlockCache')) {
        $faceted->invalidateLayeredFilterBlockCache();
        printf("  cache des blocs de filtres invalidé (%d ligne(s) avant)\n", $blocks);
    } else {
        printf("  ⚠ ps_facetedsearch absent : cache non invalidé (%d ligne(s))\n", $blocks);
    }
}

/* ── 4 · relu depuis la base, pas supposé ──────────────────────────────── */
echo "\nRELECTURE\n";

foreach ($V['features'] as $key => $labels) {
    $id = $features[$key];

    if ($id < 1) {
        printf("  %-10s pas encore créée\n", $key);

        continue;
    }

    printf("  %-10s %4d produit(s) · %2d valeur(s) utilisée(s)\n",
        $key,
        (int) $db->getValue("SELECT COUNT(DISTINCT id_product) FROM `{$P}feature_product` WHERE id_feature = $id"),
        (int) $db->getValue("SELECT COUNT(DISTINCT id_feature_value) FROM `{$P}feature_product` WHERE id_feature = $id"));
}

printf("\n  produits porteurs d'au moins une caractéristique : %d\n",
    (int) $db->getValue("SELECT COUNT(DISTINCT id_product) FROM `{$P}feature_product`"));
