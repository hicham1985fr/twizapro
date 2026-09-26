<?php
/**
 * Éclater « فن المغرب » (186) en six catégories de métier.
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  L'AMBIGUÏTÉ RESTE AMBIGUË.                                            │
 * │                                                                        │
 * │  « Huile d'Argan Alimentaire 500 ml » et « Huile d'Argan Cosmétique    │
 * │  100 ml » existent tous deux dans ce catalogue. Une règle              │
 * │  « huile → cosmétique » en classerait un des deux de travers, et       │
 * │  personne ne le verrait. Donc : un marqueur explicite décide ; sans    │
 * │  marqueur, le produit N'EST PAS classé et figure dans la liste à       │
 * │  traiter.                                                              │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * NON DESTRUCTIF. Le produit est AJOUTÉ à sa catégorie de métier et reste
 * dans 186 : aucune page ne se vide, aucune URL ne bouge, et
 * `id_category_default` n'est pas touché. Revenir en arrière, c'est
 * supprimer les lignes ajoutées.
 *
 * TROIS CATÉGORIES EXISTENT DÉJÀ, VIDES, et sont réutilisées : Cuir (190),
 * Bijoux (191), Terroir (192). Trois manquent et sont créées. Les quatre
 * autres sous-catégories de 186 — Poterie, Textile, Vannerie, Autres —
 * sont une subdivision plus fine que quelqu'un a commencée ; elles sont
 * laissées telles quelles.
 *
 * `--apply` pour écrire.
 */
define('_PS_ADMIN_DIR_', '/home/u811419378/domains/twiza.pro/public_html/adminstationa');
require_once 'config/config.inc.php';
while (ob_get_level() > 0) { ob_end_flush(); }

$apply = in_array('--apply', $argv, true);
$db = Db::getInstance();
$P = _DB_PREFIX_;
$LANGS = [1 => 'en', 2 => 'fr', 3 => 'ar'];
$PARENT = 186;

/* Les six métiers, dans l'ordre de priorité de décision. */
$trades = [
    'beaute' => [
        'cat' => null,
        'new' => ['fr' => 'Beauté & Soin', 'ar' => 'العناية والجمال', 'en' => 'Beauty & Care', 'slug' => 'beaute-soin'],
        'needles' => ['savon', 'crème', 'creme', 'sérum', 'serum', 'masque', 'shampoing',
            'shampooing', 'déodorant', 'deodorant', 'baume', 'parfum', 'gel ', 'henné',
            'cosmétique', 'capillaire', 'cheveux', 'visage', 'peau', 'corps', 'nilaa',
            'dentifrice', 'lotion', 'gommage', 'eau de rose', 'eau florale', 'distillat',
            'صابون', 'كريم', 'عطر', 'شامبو', 'قناع', 'سيروم'],
    ],
    'terroir' => [
        'cat' => 192,
        'needles' => ['miel', 'couscous', 'safran', 'thym', 'épices', 'epices', 'herbes',
            'vinaigre', 'confiture', 'thé ', 'dattes', 'amlou', 'berkoukes', 'oignons',
            'olive', 'alimentaire', 'comestible', 'عسل', 'كسكس', 'زعفران', 'تمر', 'غذائي'],
    ],
    'habillement' => [
        'cat' => null,
        'new' => ['fr' => 'Habillement traditionnel', 'ar' => 'الأزياء التقليدية', 'en' => 'Traditional clothing', 'slug' => 'habillement-traditionnel'],
        'needles' => ['caftan', 'jellaba', 'djellaba', 'robe', 'veste', 'kimono', 'foulard',
            'châle', 'chale', 'tenue', 'babouche', 'gandoura', 'burnous',
            'قفطان', 'جلابة', 'فستان', 'سترة', 'بلغة'],
    ],
    'maroquinerie' => [
        'cat' => 190,
        'needles' => ['sac ', 'pochette', 'portefeuille', 'ceinture', 'cuir', 'حقيبة', 'جلد'],
    ],
    'bijouterie' => [
        'cat' => 191,
        'needles' => ['bijou', 'collier', 'bracelet', 'bague', 'boucle d', 'مجوهرات', 'عقد', 'سوار'],
    ],
    'artisanat' => [
        'cat' => null,
        'new' => ['fr' => 'Artisanat & Objets', 'ar' => 'صناعة تقليدية', 'en' => 'Craft & Objects', 'slug' => 'artisanat-objets'],
        'needles' => ['tapis', 'plateau', 'panier', 'théière', 'theiere', 'lampe', 'lanterne',
            'miroir', 'coussin', 'poterie', 'tajine', 'céramique', 'ceramique', 'sculpture',
            'bol ', 'bols', 'tasse', 'vase', 'zellige',
            'زربية', 'صينية', 'سلة', 'فخار', 'مرآة'],
    ],
];

$category = static function (array $def, int $parent) use ($db, $P, $LANGS, $apply): int {
    $existing = (int) $db->getValue(
        "SELECT c.id_category FROM `{$P}category` c
           JOIN `{$P}category_lang` cl ON cl.id_category = c.id_category AND cl.id_lang = 2
          WHERE cl.link_rewrite = '" . pSQL($def['slug']) . "'");

    if ($existing > 0 || !$apply) {
        return $existing;
    }

    $c = new Category();
    $c->id_parent = $parent;
    $c->active = 1;

    foreach ($LANGS as $idLang => $iso) {
        $c->name[$idLang] = $def[$iso];
        $c->link_rewrite[$idLang] = $def['slug'];
    }

    $c->add();

    return (int) $c->id;
};

foreach ($trades as $key => &$trade) {
    if ($trade['cat'] === null) {
        $trade['cat'] = $category($trade['new'], $PARENT);
    }
}
unset($trade);

$rows = (array) $db->executeS(
    "SELECT p.id_product, fr.name AS fr, ar.name AS ar
       FROM `{$P}category_product` cp
       JOIN `{$P}product` p ON p.id_product = cp.id_product AND p.active = 1
       LEFT JOIN `{$P}product_lang` fr ON fr.id_product = p.id_product AND fr.id_lang = 2
       LEFT JOIN `{$P}product_lang` ar ON ar.id_product = p.id_product AND ar.id_lang = 3
      WHERE cp.id_category = $PARENT");

$counts = array_fill_keys(array_keys($trades), 0);
$written = 0;
$unclassified = [];

foreach ($rows as $row) {
    $hay = mb_strtolower(trim($row['fr'] . ' ' . $row['ar']));
    $decided = null;

    foreach ($trades as $key => $trade) {
        foreach ($trade['needles'] as $needle) {
            if (preg_match('~(?<![\p{L}\p{N}])' . preg_quote(mb_strtolower($needle), '~') . '~u', $hay) === 1) {
                $decided = $key;

                break 2;
            }
        }
    }

    if ($decided === null) {
        $unclassified[] = [(int) $row['id_product'], trim((string) ($row['fr'] ?: $row['ar']))];

        continue;
    }

    ++$counts[$decided];
    $id = $trades[$decided]['cat'];

    if ($id < 1) {
        continue;
    }

    $already = (int) $db->getValue(
        "SELECT COUNT(*) FROM `{$P}category_product`
          WHERE id_category = $id AND id_product = " . (int) $row['id_product']);

    if ($already > 0) {
        continue;
    }

    if ($apply) {
        $position = (int) $db->getValue(
            "SELECT IFNULL(MAX(position), -1) + 1 FROM `{$P}category_product` WHERE id_category = $id");

        $db->insert('category_product', [
            'id_category' => $id,
            'id_product' => (int) $row['id_product'],
            'position' => $position,
        ]);
    }

    ++$written;
}

printf("« فن المغرب » : %d produits\n\n", count($rows));

foreach ($trades as $key => $trade) {
    printf("  %-14s cat=%-5s %4d\n", $key, $trade['cat'] ?: '(à créer)', $counts[$key]);
}

printf("\n  %-14s %10d   ← restent dans 186 seulement\n", 'à trancher', count($unclassified));
printf("\n%s : %d rattachement(s)\n", $apply ? 'ÉCRIT' : 'SIMULATION', $written);

file_put_contents(__DIR__ . '/a-trancher.csv',
    "id_product;nom\n" . implode("\n", array_map(
        static function (array $r): string { return $r[0] . ';' . str_replace(';', ',', $r[1]); },
        $unclassified)));

printf("liste écrite : a-trancher.csv (%d lignes)\n", count($unclassified));

if ($apply) {
    Category::regenerateEntireNtree();
    echo "arbre régénéré\n";
}
