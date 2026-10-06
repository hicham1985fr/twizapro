<?php
/**
 * Les filtres d'une famille commerciale et de ses étagères — la méthode de
 * facets-tapis-textile.php, pour toute famille (207, 214, 215…).
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  DEUX CHOSES, ET LA SECONDE EST CELLE QU'ON OUBLIE.                     │
 * │                                                                        │
 * │  1. La famille gagne une facette « Catégories » en tête : ses étagères  │
 * │     avec leur compte. Elle est NATIVE — `ps_facetedsearch` rend les     │
 * │     sous-catégories de la catégorie courante.                           │
 * │                                                                        │
 * │  2. Une étagère neuve n'a AUCUNE facette : sans ligne dans              │
 * │     `layered_category`, la page est muette. Chacune hérite donc du jeu  │
 * │     de la famille, moins « Catégories » — elle n'a pas d'enfants.       │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * `controller = 'category'` sur CHAQUE ligne : sans lui, la base contient les
 * filtres et le front n'en lit aucun (le piège du 2026-10-02 sur 203).
 *
 * Le cache des blocs est invalidé par l'API du module, jamais par un DELETE.
 *
 * Idempotent : une étagère qui a déjà des facettes est laissée telle quelle,
 * et « Catégories » n'est ajoutée qu'une fois.
 *
 * Usage :
 *   php .../facets-family.php --family=207          (simulation)
 *   php .../facets-family.php --family=207 --apply  (écrit)
 */
define('_PS_ADMIN_DIR_', '/home/u811419378/domains/twiza.pro/public_html/adminstationa');
require_once dirname(__DIR__, 4) . '/config/config.inc.php';
while (ob_get_level() > 0) { ob_end_flush(); }

register_shutdown_function(static function (): void {
    $e = error_get_last();

    if ($e !== null && in_array($e['type'], [E_ERROR, E_PARSE, E_COMPILE_ERROR], true)) {
        fwrite(STDERR, sprintf("FATALE : %s — %s:%d\n", $e['message'], $e['file'], $e['line']));
    }
});

const FAMILIES_ROOT = 202;

$apply = in_array('--apply', $argv, true);
$family = 0;

foreach (array_slice($argv, 1) as $arg) {
    if (strpos($arg, '--family=') === 0) {
        $family = (int) substr($arg, 9);
    }
}

$db = Db::getInstance();
$P = _DB_PREFIX_;

if ($family < 1 || (int) $db->getValue("SELECT id_parent FROM `{$P}category` WHERE id_category = {$family}") !== FAMILIES_ROOT) {
    exit("Préciser --family=ID, une famille commerciale (enfant de " . FAMILIES_ROOT . ").\n");
}

$children = array_map('intval', array_column((array) $db->executeS(
    "SELECT id_category FROM `{$P}category` WHERE id_parent = {$family} AND active = 1 ORDER BY id_category"), 'id_category'));

printf("famille %d · %d étagère(s) : %s\n\n", $family, count($children), implode(', ', $children));

if ($children === []) {
    exit("ARRÊT : aucune étagère. Lancer split-family.php d'abord.\n");
}

$familyFacets = (array) $db->executeS(
    "SELECT type, id_value, position FROM `{$P}layered_category`
      WHERE id_category = {$family} AND controller = 'category' ORDER BY position");

printf("jeu de la famille : %d facette(s)\n", count($familyFacets));

if ($familyFacets === []) {
    exit("ARRÊT : la famille n'a aucune facette à transmettre.\n");
}

$idShop = (int) Configuration::get('PS_SHOP_DEFAULT');
$planned = [];

if ((int) $db->getValue("SELECT COUNT(*) FROM `{$P}layered_category`
      WHERE id_category = {$family} AND type = 'category'") === 0) {
    $planned[] = ['cat' => $family, 'type' => 'category', 'id_value' => 0, 'position' => 0];
} else {
    echo "  « Catégories » déjà présente sur la famille\n";
}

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

        $planned[] = ['cat' => $idChild, 'type' => (string) $facet['type'],
            'id_value' => (int) $facet['id_value'], 'position' => (int) $facet['position']];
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

$faceted = Module::getInstanceByName('ps_facetedsearch');

if ($faceted !== false && method_exists($faceted, 'invalidateLayeredFilterBlockCache')) {
    $faceted->invalidateLayeredFilterBlockCache();
    echo "cache des blocs de filtres invalidé (API du module).\n";
} else {
    echo "ATTENTION : ps_facetedsearch introuvable — purger le cache des filtres à la main.\n";
}

echo "\nrelecture :\n";

foreach (array_merge([$family], $children) as $id) {
    $types = (array) $db->executeS(
        "SELECT type FROM `{$P}layered_category`
          WHERE id_category = {$id} AND controller = 'category' ORDER BY position");
    printf("  cat %-4d %d facette(s) : %s\n", $id, count($types), implode(', ', array_column($types, 'type')));
}
