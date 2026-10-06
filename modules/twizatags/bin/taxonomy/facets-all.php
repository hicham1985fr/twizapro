<?php
/**
 * Phase 5 — les cinq caractéristiques deviennent des filtres, LÀ OÙ ELLES
 * FILTRENT QUELQUE CHOSE.
 *
 * La règle de la phase 1 tient toujours : « un filtre qui ne filtre rien est
 * pire qu'un filtre absent ». Donc on mesure d'abord, par catégorie et par
 * caractéristique, combien de produits actifs la portent, et on n'écrit que
 * si le seuil est atteint — et seulement si la catégorie propose au moins
 * deux valeurs distinctes, parce qu'un filtre à une seule valeur ne trie rien.
 *
 * `--apply` pour écrire ; sans lui, rien n'est écrit.
 */
define('_PS_ADMIN_DIR_', '/home/u811419378/domains/twiza.pro/public_html/adminstationa');
require_once 'config/config.inc.php';
while (ob_get_level() > 0) { ob_end_flush(); }

$apply = in_array('--apply', $argv, true);
$db = Db::getInstance();
$P = _DB_PREFIX_;
$idShop = (int) Context::getContext()->shop->id;

const SEUIL_PRODUITS = 5;
const SEUIL_VALEURS = 2;

/* Les branches construites aux phases 1 à 5, plus le fourre-tout d'origine. */
$categories = [
    /* La page d'entrée et les deux branches : elles n'ont AUCUN filtre
       aujourd'hui alors que leurs pages listent les produits de leurs enfants
       (§11.1 et §11.3–11.4 du cahier). */
    2 => 'Marketplace',
    194 => 'عوالمنا · branche',
    202 => 'العائلات التجارية · branche',
    195 => 'زرابي بجعد', 196 => 'نسيج زمّور', 197 => 'زرابي أزيلال',
    198 => 'زرابي بني وارين', 199 => 'زرابي تازناخت',
    186 => 'فن المغرب',
    211 => 'العناية والجمال', 212 => 'الأزياء التقليدية', 213 => 'صناعة تقليدية',
    192 => 'المنتجات المجالية', 190 => 'الجلد', 191 => 'المجوهرات',
    133 => 'فن المعادن', 134 => 'فن الزربية',
    214 => 'العناية والجمال · famille', 215 => 'المنتجات المجالية · famille',
    203 => 'الزرابي والنسيج', 204 => 'البيت والديكور', 205 => 'فنّ المائدة',
    207 => 'الأزياء والإكسسوارات', 209 => 'الهدايا والأطقم',
    /* 2026-10-04 (ADR-328): the collections the first pass left out, and
       TWIZA Design, a univers until step 5. They get what the rule allows
       them — today only Pièces Signature has enough to filter. */
    206 => 'الإنارة', 208 => 'الأثاث', 210 => 'قطع مميّزة', 200 => 'TWIZA Design',
];

/* `--only=203,204` — une page à la fois, pour la montrer avant de généraliser.
   La règle ne change pas : on restreint la liste, pas le seuil. */
foreach ($argv as $arg) {
    if (strpos($arg, '--only=') === 0) {
        $only = array_map('intval', explode(',', substr($arg, 7)));
        $categories = array_intersect_key($categories, array_flip($only));
    }
}

$features = (array) $db->executeS(
    "SELECT f.id_feature, fl.name
       FROM `{$P}feature` f
       JOIN `{$P}feature_lang` fl ON fl.id_feature = f.id_feature AND fl.id_lang = 2
      WHERE fl.name IN ('Matière', 'Technique', 'Origine', 'Type', 'Style')
      ORDER BY f.id_feature");

/* ── 1 · le droit d'être un filtre ─────────────────────────────────────── */
foreach ($features as $feature) {
    $id = (int) $feature['id_feature'];
    $known = (int) $db->getValue(
        "SELECT COUNT(*) FROM `{$P}layered_indexable_feature` WHERE id_feature = $id");

    if (!$apply) {
        printf("  feature %-2s %-10s %s\n", $id, $feature['name'],
            $known > 0 ? 'déjà indexable' : 'à déclarer indexable');

        continue;
    }

    if ($known > 0) {
        $db->update('layered_indexable_feature', ['indexable' => 1], "id_feature = $id");
    } else {
        $db->insert('layered_indexable_feature', ['id_feature' => $id, 'indexable' => 1]);
    }

    printf("  feature %-2s %-10s indexable\n", $id, $feature['name']);
}

/* ── 2 · mesurer, puis proposer ────────────────────────────────────────── */
echo "\n";
$added = 0;
$skipped = 0;

foreach ($categories as $idCategory => $label) {
    $position = (int) $db->getValue(
        "SELECT MAX(position) FROM `{$P}layered_category`
          WHERE id_category = $idCategory AND id_shop = $idShop");

    $line = [];

    foreach ($features as $feature) {
        $id = (int) $feature['id_feature'];

        $row = $db->getRow(
            "SELECT COUNT(DISTINCT fp.id_product) AS produits,
                    COUNT(DISTINCT fp.id_feature_value) AS valeurs
               FROM `{$P}feature_product` fp
               JOIN `{$P}category_product` cp ON cp.id_product = fp.id_product AND cp.id_category = $idCategory
               JOIN `{$P}product` p ON p.id_product = fp.id_product AND p.active = 1
              WHERE fp.id_feature = $id");

        $produits = (int) ($row['produits'] ?? 0);
        $valeurs = (int) ($row['valeurs'] ?? 0);

        /* UNE BRANCHE N'A PAS DE PRODUITS À ELLE, et sa page liste pourtant
           ceux de ses enfants — 202 en affichait douze quand la requête
           ci-dessus en comptait zéro. Mesurer la ligne plutôt que la page
           laissait « Nos Univers » et « Familles commerciales » sans un seul
           filtre. */
        if ($produits === 0) {
            $row = $db->getRow(
                "SELECT COUNT(DISTINCT fp.id_product) AS produits,
                        COUNT(DISTINCT fp.id_feature_value) AS valeurs
                   FROM `{$P}feature_product` fp
                   JOIN `{$P}category_product` cp ON cp.id_product = fp.id_product
                   JOIN `{$P}category` c ON c.id_category = cp.id_category
                        AND c.id_parent = $idCategory AND c.active = 1
                   JOIN `{$P}product` p ON p.id_product = fp.id_product AND p.active = 1
                  WHERE fp.id_feature = $id");

            $produits = (int) ($row['produits'] ?? 0);
            $valeurs = (int) ($row['valeurs'] ?? 0);
        }
        $mérite = $produits >= SEUIL_PRODUITS && $valeurs >= SEUIL_VALEURS;

        $exists = (int) $db->getValue(
            "SELECT COUNT(*) FROM `{$P}layered_category`
              WHERE id_category = $idCategory AND id_shop = $idShop
                AND type = 'id_feature' AND id_value = $id");

        if (!$mérite) {
            $line[] = sprintf('%s ✗(%d/%d)', $feature['name'], $produits, $valeurs);
            ++$skipped;

            continue;
        }

        $line[] = sprintf('%s %d', $feature['name'], $produits);

        if ($exists > 0) {
            continue;
        }

        if ($apply) {
            $db->insert('layered_category', [
                'id_shop' => $idShop,
                'controller' => 'category',
                'id_category' => $idCategory,
                'id_value' => $id,
                'type' => 'id_feature',
                'position' => ++$position,
                'filter_type' => 0,
                'filter_show_limit' => 0,
            ]);
        } else {
            ++$position;
        }

        ++$added;
    }

    printf("  %-5s %-24s %s\n", $idCategory, $label, implode(' · ', $line));
}

/* ── 2 bis · LE PRIX, sur toute catégorie qui a des produits ─────────────
   Le cahier le demande dès l'état initial (§11.1-3), et il manquait partout
   sauf sur trois pages héritées. Un prix ne se mesure pas comme une
   caractéristique : il existe dès qu'il y a un produit. */
$prix = 0;

foreach ($categories as $idCategory => $label) {
    $produits = (int) $db->getValue(
        "SELECT COUNT(*) FROM `{$P}category_product` cp
           JOIN `{$P}product` p ON p.id_product = cp.id_product AND p.active = 1
          WHERE cp.id_category = " . (int) $idCategory);

    /* Une branche n'a pas de produits À ELLE : ses enfants en ont, et sa page
       les liste. Le filtre doit donc suivre les enfants, pas la ligne. */
    if ($produits === 0) {
        $produits = (int) $db->getValue(
            "SELECT COUNT(*) FROM `{$P}category_product` cp
               JOIN `{$P}product` p ON p.id_product = cp.id_product AND p.active = 1
               JOIN `{$P}category` c ON c.id_category = cp.id_category
                    AND c.id_parent = " . (int) $idCategory . " AND c.active = 1");
    }

    /* One product has one price: a slider over it filters nothing (the rule
       of phase 1). Two at least. */
    if ($produits < 2) {
        continue;
    }

    $exists = (int) $db->getValue(
        "SELECT COUNT(*) FROM `{$P}layered_category`
          WHERE id_category = " . (int) $idCategory . " AND id_shop = $idShop AND type = 'price'");

    if ($exists > 0) {
        continue;
    }

    if ($apply) {
        $position = (int) $db->getValue(
            "SELECT MAX(position) FROM `{$P}layered_category`
              WHERE id_category = " . (int) $idCategory . " AND id_shop = $idShop");

        $db->insert('layered_category', [
            'id_shop' => $idShop,
            'controller' => 'category',
            'id_category' => (int) $idCategory,
            'id_value' => 0,
            'type' => 'price',
            'position' => $position + 1,
            'filter_type' => 0,
            'filter_show_limit' => 0,
        ]);
    }

    ++$prix;
}

printf("\n%s : %d filtre(s) prix %s\n", $apply ? 'ÉCRIT' : 'SIMULATION', $prix,
    $apply ? 'ajoutés' : 'à ajouter');

/* ── 2 ter · CE QUI NE FILTRE RIEN S'EN VA ──────────────────────────────
   Mesuré sur ce catalogue : zéro produit a un fabricant, zéro a un poids, et
   `condition` n'a qu'une valeur — « new ». Les caractéristiques 1 et 2
   (Composition, Property) sont portées par zéro produit. Quatre filtres qui
   n'ont jamais trié quoi que ce soit, sur la page d'entrée et les deux pages
   de lancement. La règle est celle de la phase 1, appliquée à l'hérité. */
$inutiles = 0;
$vides = ['manufacturer', 'weight', 'condition'];

foreach ($categories as $idCategory => $label) {
    foreach ($vides as $type) {
        $has = (int) $db->getValue(
            "SELECT COUNT(*) FROM `{$P}layered_category`
              WHERE id_category = " . (int) $idCategory . " AND type = '" . pSQL($type) . "'");

        if ($has === 0) {
            continue;
        }

        if ($apply) {
            $db->delete('layered_category',
                'id_category = ' . (int) $idCategory . " AND type = '" . pSQL($type) . "'");
        }

        ++$inutiles;
    }

    /* Une caractéristique portée par AUCUN produit de cette catégorie. */
    foreach ((array) $db->executeS(
        "SELECT id_value FROM `{$P}layered_category`
          WHERE id_category = " . (int) $idCategory . " AND type = 'id_feature'") as $row) {
        $carried = (int) $db->getValue(
            "SELECT COUNT(DISTINCT fp.id_product)
               FROM `{$P}feature_product` fp
               JOIN `{$P}category_product` cp ON cp.id_product = fp.id_product
                    AND cp.id_category = " . (int) $idCategory . "
               JOIN `{$P}product` p ON p.id_product = fp.id_product AND p.active = 1
              WHERE fp.id_feature = " . (int) $row['id_value']);

        /* LA MÊME MESURE QUE L'AJOUT, sinon les deux se contredisent dans le
           même script : la première version comptait la ligne ici et la page
           plus haut, si bien que l'élagage retirait aussitôt les filtres que
           l'ajout venait de poser sur « Nos Univers » et « Familles ». */
        if ($carried === 0) {
            $carried = (int) $db->getValue(
                "SELECT COUNT(DISTINCT fp.id_product)
                   FROM `{$P}feature_product` fp
                   JOIN `{$P}category_product` cp ON cp.id_product = fp.id_product
                   JOIN `{$P}category` c ON c.id_category = cp.id_category
                        AND c.id_parent = " . (int) $idCategory . " AND c.active = 1
                   JOIN `{$P}product` p ON p.id_product = fp.id_product AND p.active = 1
                  WHERE fp.id_feature = " . (int) $row['id_value']);
        }

        if ($carried > 0) {
            continue;
        }

        if ($apply) {
            $db->delete('layered_category',
                'id_category = ' . (int) $idCategory . ' AND type = \'id_feature\' AND id_value = ' . (int) $row['id_value']);
        }

        ++$inutiles;
    }
}

printf("%s : %d filtre(s) qui ne filtraient rien %s\n", $apply ? 'ÉCRIT' : 'SIMULATION',
    $inutiles, $apply ? 'retirés' : 'à retirer');
printf("\n%s : %d filtre(s) %s · %d écarté(s) faute de matière\n",
    $apply ? 'ÉCRIT' : 'SIMULATION', $added, $apply ? 'ajoutés' : 'à ajouter', $skipped);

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

/* ── 2 quater · L'ORDRE DE LA MAQUETTE (ex_twiza.jpeg) ───────────────────
   Chaque ajout se posait après le dernier, si bien que Matière et Style
   arrivaient SOUS le prix. La maquette validée lit du plus distinctif au plus
   général : Type, Style, Matière, Technique, Origine, puis tout ce qui n'est
   pas une caractéristique, le prix en dernier. */
if ($apply) {
    $rang = ['Type' => 1, 'Style' => 2, 'Matière' => 3, 'Technique' => 4, 'Origine' => 5];
    $nomDe = array_column($features, 'name', 'id_feature');

    foreach (array_keys($categories) as $idCategory) {
        $rows = (array) $db->executeS(
            "SELECT id_layered_category, type, id_value, position FROM `{$P}layered_category`
              WHERE id_category = " . (int) $idCategory . " AND id_shop = $idShop");

        usort($rows, static function (array $a, array $b) use ($rang, $nomDe): int {
            $ra = $a['type'] === 'id_feature' ? ($rang[$nomDe[(int) $a['id_value']] ?? ''] ?? 50) : ($a['type'] === 'price' ? 99 : 60);
            $rb = $b['type'] === 'id_feature' ? ($rang[$nomDe[(int) $b['id_value']] ?? ''] ?? 50) : ($b['type'] === 'price' ? 99 : 60);

            return [$ra, (int) $a['position']] <=> [$rb, (int) $b['position']];
        });

        foreach ($rows as $i => $row) {
            $db->update('layered_category', ['position' => $i + 1],
                'id_layered_category = ' . (int) $row['id_layered_category']);
        }
    }
}

/* ── 3 · relu depuis la base ───────────────────────────────────────────── */
echo "\nRELECTURE\n";

foreach (array_keys($categories) as $idCategory) {
    $rows = (array) $db->executeS(
        "SELECT fl.name FROM `{$P}layered_category` lc
           JOIN `{$P}feature_lang` fl ON fl.id_feature = lc.id_value AND fl.id_lang = 2
          WHERE lc.id_category = $idCategory AND lc.type = 'id_feature'
          ORDER BY lc.position");

    printf("  %-5s %s\n", $idCategory, implode(' · ', array_column($rows, 'name')) ?: '—');
}

/* ── 5 · C6 — UN FILTRE À SOIXANTE ET UNE VALEURS N'EN EST PAS UN ───────
   Le §11.1-4 le dit à sa façon : ne pas déverser tous les types au
   chargement. Sur « فن المغرب » le filtre Type en affichait 61 d'un coup —
   une colonne plus haute que la page, que personne ne lit jusqu'au bout.

   `filter_show_limit` est la colonne que ps_facetedsearch lit pour n'en
   montrer qu'une partie et offrir « voir plus ». Huit, parce que c'est ce
   qu'un œil parcourt sans défiler, et seulement là où il y en a plus de dix :
   un filtre à neuf valeurs n'a rien à cacher. */
if ($apply) {
    $limites = 0;

    foreach ((array) $db->executeS(
        "SELECT lc.id_category, lc.id_value, COUNT(DISTINCT fp.id_feature_value) AS valeurs
           FROM `{$P}layered_category` lc
           JOIN `{$P}category_product` cp ON cp.id_category = lc.id_category
           JOIN `{$P}product` p ON p.id_product = cp.id_product AND p.active = 1
           JOIN `{$P}feature_product` fp ON fp.id_product = cp.id_product AND fp.id_feature = lc.id_value
          WHERE lc.type = 'id_feature' AND lc.filter_show_limit = 0
            AND lc.id_category IN (" . implode(',', array_map('intval', array_keys($categories))) . ")
          GROUP BY lc.id_category, lc.id_value
         HAVING valeurs > 10") as $row) {
        $db->update('layered_category', ['filter_show_limit' => 8],
            'id_category = ' . (int) $row['id_category']
            . " AND type = 'id_feature' AND id_value = " . (int) $row['id_value']);
        ++$limites;
    }

    printf("ÉCRIT : %d filtre(s) plafonné(s) à 8 valeurs affichées\n", $limites);

    $faceted = Module::getInstanceByName('ps_facetedsearch');

    if ($faceted !== false && method_exists($faceted, 'invalidateLayeredFilterBlockCache')) {
        $faceted->invalidateLayeredFilterBlockCache();
    }
}
