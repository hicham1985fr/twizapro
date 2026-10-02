<?php
/**
 * Les filtres de « Tapis & Textile » et de ses cinq étagères.
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  DEUX CHOSES, ET LA SECONDE EST CELLE QU'ON OUBLIE.                     │
 * │                                                                        │
 * │  1. La famille 203 gagne une facette « Catégorie » : les cinq étagères  │
 * │     avec leur compte. C'est le groupe « Catégorie » de la maquette, et  │
 * │     il est NATIF — `ps_facetedsearch` rend les sous-catégories de la    │
 * │     catégorie courante.                                                 │
 * │                                                                        │
 * │  2. Les cinq étagères n'ont AUCUNE facette. Une catégorie sans ligne    │
 * │     dans `layered_category` affiche zéro filtre : on vient de créer     │
 * │     cinq pages de catalogue muettes. Elles héritent donc du jeu de la   │
 * │     famille, moins « Catégorie » — elles n'ont pas d'enfants.           │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * CE QUE CE SCRIPT NE FAIT PAS, ET NE PEUT PAS FAIRE
 *
 * La maquette montre aussi « Super-catégorie » (Art du Textile, du Métal…) et
 * « Univers » (Tissage Zemmour – Khémisset…). Ni l'un ni l'autre n'est une
 * sous-catégorie de 203 : ce sont des branches parallèles (186 et 194).
 * `ps_facetedsearch` ne sait rendre que les enfants de la catégorie courante,
 * et c'est un module tiers que ce projet ne modifie pas.
 *
 * Et les chiffres le disent mieux que l'architecture : les sept univers de 194
 * portent UN produit chacun, et 5 des 45 pièces de 203 appartiennent à un
 * univers. Un filtre dont chaque valeur ramène une pièce n'apprend rien.
 *
 * `filter_show_limit = 0` et `filter_type = 0` : les réglages que portent déjà
 * les facettes « category » des catégories 2, 10, 11 et 12 — lus, pas choisis.
 *
 * Usage :
 *   php .../facets-tapis-textile.php          (simulation)
 *   php .../facets-tapis-textile.php --apply  (écrit)
 */
define('_PS_ADMIN_DIR_', '/home/u811419378/domains/twiza.pro/public_html/adminstationa');
require_once 'config/config.inc.php';
while (ob_get_level() > 0) { ob_end_flush(); }

register_shutdown_function(static function (): void {
    $e = error_get_last();

    if ($e !== null && in_array($e['type'], [E_ERROR, E_PARSE, E_COMPILE_ERROR], true)) {
        fwrite(STDERR, sprintf("FATALE : %s — %s:%d\n", $e['message'], $e['file'], $e['line']));
    }
});

$apply = in_array('--apply', $argv, true);
$db = Db::getInstance();
$P = _DB_PREFIX_;

const FAMILY = 203;

$children = array_map('intval', array_column((array) $db->executeS(
    "SELECT id_category FROM `{$P}category` WHERE id_parent = " . FAMILY . " AND active = 1"), 'id_category'));

printf("famille %d · %d étagère(s) : %s\n\n", FAMILY, count($children), implode(', ', $children));

if ($children === []) {
    exit("ARRÊT : aucune étagère. Lancer split-tapis-textile.php d'abord.\n");
}

/* Le jeu de la famille, lu tel qu'il est. */
$familyFacets = (array) $db->executeS(
    "SELECT type, id_value, position, filter_show_limit, filter_type
       FROM `{$P}layered_category` WHERE id_category = " . FAMILY . " ORDER BY position");

printf("jeu de la famille : %d facette(s)\n", count($familyFacets));

$idShop = (int) Configuration::get('PS_SHOP_DEFAULT');
$planned = [];

/* 1 · « Catégorie » sur la famille, en tête — la maquette la place en haut. */
$hasCategory = (int) $db->getValue(
    "SELECT COUNT(*) FROM `{$P}layered_category`
      WHERE id_category = " . FAMILY . " AND type = 'category'");

if ($hasCategory === 0) {
    $planned[] = ['cat' => FAMILY, 'type' => 'category', 'id_value' => 0, 'position' => 0];
} else {
    echo "  « Catégorie » déjà présente sur la famille\n";
}

/* 2 · le jeu de la famille sur chaque étagère, SANS « category » : une étagère
      n'a pas d'enfants, et une facette vide est une ligne qui ne rend rien. */
foreach ($children as $idChild) {
    $existing = (int) $db->getValue(
        "SELECT COUNT(*) FROM `{$P}layered_category` WHERE id_category = {$idChild}");

    if ($existing > 0) {
        printf("  étagère %d : %d facette(s) déjà, ignorée\n", $idChild, $existing);

        continue;
    }

    foreach ($familyFacets as $facet) {
        if ((string) $facet['type'] === 'category') {
            continue;
        }

        $planned[] = [
            'cat' => $idChild,
            'type' => (string) $facet['type'],
            'id_value' => (int) $facet['id_value'],
            'position' => (int) $facet['position'],
        ];
    }
}

printf("\n%d ligne(s) à écrire\n", count($planned));

foreach ($planned as $p) {
    printf("  cat %-4d %-12s id_value=%-3d pos=%d\n", $p['cat'], $p['type'], $p['id_value'], $p['position']);
}

if (!$apply) {
    echo "\nSIMULATION — rien n'est écrit. Ajouter --apply.\n";

    exit;
}

$written = 0;

foreach ($planned as $p) {
    if ($db->insert('layered_category', [
        'id_category' => $p['cat'],
        'id_shop' => $idShop,
        /* SANS CECI, RIEN NE S AFFICHE. `ps_facetedsearch` sélectionne ses
           filtres avec `controller = 'category'` ; la colonne n a pas de
           défaut, et une ligne au controller vide est une ligne que le front
           ne lit jamais. Les 31 premières lignes écrites ici étaient dans ce
           cas : la base les contenait, la page n en montrait aucune. */
        'controller' => 'category',
        'id_value' => $p['id_value'],
        'type' => pSQL($p['type']),
        'position' => $p['position'],
        'filter_show_limit' => 0,
        'filter_type' => 0,
    ], false)) {
        ++$written;
    }
}

printf("\nÉCRIT : %d ligne(s)\n", $written);

/* Le cache des blocs est construit à l'installation et après chaque changement ;
   sans purge la page rend l'ancien jeu et on cherche la panne dans le template.

   PAR L'API DU MODULE, PAS PAR UN DELETE À NOUS. `layered_filter_block` est la
   table d'un module tiers, et un `DELETE` sans `WHERE` écrit ici serait notre
   interprétation de son cache — qui cesserait d'être vraie le jour où il change
   de clé. Une garde du projet refuse d'ailleurs les suppressions non qualifiées,
   et elle a attrapé la première version de ce script. */
$faceted = Module::getInstanceByName('ps_facetedsearch');

if ($faceted !== false && method_exists($faceted, 'invalidateLayeredFilterBlockCache')) {
    $faceted->invalidateLayeredFilterBlockCache();
    echo "cache des blocs de filtres invalidé (API du module).\n";
} else {
    echo "ATTENTION : ps_facetedsearch introuvable — purger le cache des filtres à la main.\n";
}

/* Relu depuis la base. */
echo "\nrelecture :\n";

foreach (array_merge([FAMILY], $children) as $id) {
    $types = (array) $db->executeS(
        "SELECT type FROM `{$P}layered_category` WHERE id_category = {$id} ORDER BY position");
    printf("  cat %-4d %d facette(s) : %s\n", $id, count($types),
        implode(', ', array_column($types, 'type')));
}
