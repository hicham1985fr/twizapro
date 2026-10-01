<?php
/**
 * Les 910 produits actifs rangés dans l'arbre des MÉTIERS proposé pour les
 * spécialités (docs/TAXONOMY_SPECIALITIES_PROPOSAL.md). Lecture seule :
 * aucun INSERT, UPDATE ni DELETE.
 *
 *   php modules/twizasolidarity/bin/taxonomy/specialities-survey.php [--list=CODE]
 *
 * --list=C1 imprime les produits d'une feuille ; --list=? ceux que les règles
 * ne savent pas ranger.
 */
define('_PS_ADMIN_DIR_', '/home/u811419378/domains/twiza.pro/public_html/adminstationa');
require_once 'config/config.inc.php';
while (ob_get_level() > 0) { ob_end_flush(); }

$db = Db::getInstance();
$P = _DB_PREFIX_;
$list = null;
foreach (array_slice($argv, 1) as $arg) {
    if (strpos($arg, '--list=') === 0) {
        $list = substr($arg, 7);
    }
}

/** Today's trade leaves: the children of « Art du Maroc » (186), plus 133 and 134. */
$trade = '187,188,189,190,191,192,193,211,212,213,133,134';

$rows = (array) $db->executeS("SELECT p.id_product AS id, pl.name,
        (SELECT GROUP_CONCAT(cp.id_category) FROM `{$P}category_product` cp
          WHERE cp.id_product = p.id_product AND cp.id_category IN ($trade)) AS t,
        (SELECT v.value FROM `{$P}feature_product` fp
           JOIN `{$P}feature_value_lang` v ON v.id_feature_value = fp.id_feature_value AND v.id_lang = 1
          WHERE fp.id_product = p.id_product AND fp.id_feature = 7 LIMIT 1) AS ty
       FROM `{$P}product` p
       JOIN `{$P}product_lang` pl ON pl.id_product = p.id_product AND pl.id_lang = 1 AND pl.id_shop = 1
      WHERE p.active = 1");

$has = static function (string $s, string $re): bool {
    return preg_match('/' . $re . '/iu', $s) === 1;
};

$clothes = ['Djellaba', 'Caftan', 'Outfit', 'Dress', 'Jacket', 'Gandoura', 'Kimono', 'Takchita', 'Qamis', 'Pyjamas'];

$leaf = static function (array $r) use ($has, $clothes): string {
    $n = (string) $r['name'];
    $t = (string) $r['t'];
    $ty = $r['ty'];

    if ($has($n, 'maillot|blouse m[ée]dicale|sweat|disney|cadre photo num|t-shirt')) { return 'X'; }
    if ($has($n, 'portrait|regards? (intemporel|berb)|intensit. du regard|sur toile|peinture|tableau')) { return 'A1'; }
    if ($has($n, 'bougie')) { return 'B1'; }
    if ($has($n, 'amlou')) { return 'P5'; }
    if ($has($n, 'argan')) { return $t === '192' ? 'P4' : 'C1'; }
    if ($has($n, 'zell?ige|zelij')) { return 'T2'; }
    if ($has($n, 'tapis|zerbia|hanbel|boucherouite') || in_array($ty, ['Knotted rug', 'Rug', 'Hanbel (flatweave)', 'Boucherouite', 'Leather rug'], true)) { return 'F1'; }
    if ($has($n, 'brod|broderie|crochet|punch needle|tirz') && $t !== '212' && !in_array($ty, $clothes, true)) { return 'F3'; }
    if ($t === '212' || in_array($ty, $clothes, true) || $has($n, 'djl?[ae]?ba|jalaba|tunique|gilet|cape pour|caftan')) { return 'F4'; }
    if ($t === '190' || $has($n, '^sac |sac ')) { return 'L1'; }
    if (in_array($ty, ['Blanket', 'Tablecloth', 'Cushion', 'Fabric', 'Hayk', 'Scarf'], true) || $has($n, 'plaid|nappe|coussin|tissu|hayk|[ée]charpe')) { return 'F2'; }
    if ($has($n, 'cuir|babouche|sandale|maroquin') && !$has($n, 'huile|cr[èe]me')) { return 'L1'; }
    if ($t === '191' || in_array($ty, ['Necklace', 'Ring', 'Chain', 'Jewellery', 'Bracelet'], true) || $has($n, 'collier|bague|bracelet|parure|boucles')) { return 'M2'; }
    if ($t === '133' || in_array($ty, ['Teapot', 'Flask'], true) || $has($n, 'cuivre|laiton|th[ée]i[èe]re|m[ée]tal|plateau.*argent|lanterne')) { return 'M1'; }
    if (!$has($n, '[ée]pice') && ($has($n, 'c[ée]ramique|terre cuite|poterie|tajine|tagine') || in_array($ty, ['Pottery', 'Bowl', 'Mug'], true))) { return 'T1'; }
    if ($ty === 'Basket' || $has($n, 'panier|doum|vannerie|tress')) { return 'W1'; }
    if ($ty === 'Sculpture' || $has($n, 'salon|fauteuil|salle [àa] manger|bois|table d.appoint')) { return 'W2'; }
    if ($has($n, 'savon|tabrima|tebrima|ghassoul|gommage|akar|hammam|sels de bain|bakhour|mkhmaria|encens') || in_array($ty, ['Soap', 'Scrub'], true)) { return 'C4'; }
    if ($has($n, 'eau de|hydrolat|maa warde|floral') || $ty === 'Floral water') { return 'C3'; }
    if (($ty === 'Oil' || $has($n, 'huile|black oil')) && $t !== '192') { return 'C2'; }
    if ($has($n, 'rose') && ($ty === 'Dried plants' || $has($n, 's[ée]ch'))) { return 'P3'; }
    if ($t === '211' || in_array($ty, ['Cream', 'Serum', 'Shampoo', 'Mask', 'Gel', 'Spray', 'Deodorant', 'Henna', 'Perfume', 'Balm'], true)
        || $has($n, 'cr[eè]me|shamp|blush|lotion|lait corporel|coloration|dentifrice|bain de bouche|cils|perfume|parfum')) { return 'C5'; }
    if ($ty === 'Honey' || $has($n, 'miel|pollen')) { return 'P1'; }
    if (in_array($ty, ['Couscous', 'Cereals'], true) || $has($n, 'couscous|farine|berkoukch|berkoulch|boulgour|dchicha|granola|psyllium|s[ée]same|orge')) { return 'P2'; }
    if (in_array($ty, ['Spices', 'Dried plants', 'Powder', 'Tea', 'Coffee'], true) || $has($n, 'ras el|hanout|[ée]pice|poivre|gingembre|coriandre|s[ée]ch|moringa|th[ée]|infusion|verveine')) { return 'P3'; }
    if (in_array($ty, ['Oil', 'Vinegar'], true) || $has($n, 'olive|vinaigre')) { return 'P4'; }
    if (in_array($ty, ['Dates', 'Jam', 'Spread'], true) || $has($n, 'figue|datte|amande|confiture|caroube|shriha|citron')) { return 'P5'; }
    if ($has($n, 'bo[iî]te|coffret')) { return 'B1'; }

    return '?';
};

$names = [
    'F1' => 'Art du Textile › Tapis', 'F2' => 'Art du Textile › Tissage & linge de maison',
    'F3' => 'Art du Textile › Broderie', 'F4' => 'Couture traditionnelle',
    'L1' => 'Art du Cuir › Maroquinerie & babouches',
    'M1' => 'Art du Métal › Dinanderie', 'M2' => 'Art du Métal › Bijouterie',
    'T1' => 'Art de la Terre › Poterie & céramique', 'T2' => 'Art de la Terre › Zellige',
    'W1' => 'Bois & fibres › Vannerie', 'W2' => 'Bois & fibres › Bois & ameublement',
    'A1' => 'Art pictural', 'B1' => 'Bougies & objets décoratifs',
    'C1' => 'Cosmétique › Argan', 'C2' => 'Cosmétique › Huiles végétales & essentielles',
    'C3' => 'Cosmétique › Eaux florales', 'C4' => 'Cosmétique › Savons & rituels du hammam',
    'C5' => 'Cosmétique › Soins visage, corps & cheveux',
    'P1' => 'Terroir › Miel & ruche', 'P2' => 'Terroir › Couscous, céréales & farines',
    'P3' => 'Terroir › Épices, herbes & plantes', 'P4' => 'Terroir › Huiles alimentaires',
    'P5' => 'Terroir › Fruits secs, dattes & confits',
    'X' => 'À examiner : hors artisanat', '?' => 'Non rangé par les règles',
];

$of = [];
$count = [];
foreach ($rows as $r) {
    $code = $leaf($r);
    $of[(int) $r['id']] = $code;
    $count[$code] = ($count[$code] ?? 0) + 1;
    if ($list !== null && $code === $list) {
        printf("%5d  %s\n", $r['id'], mb_substr((string) $r['name'], 0, 70));
    }
}
if ($list !== null) {
    exit(0);
}

/** Who makes what: real producers' non-archived offers (demo partners left out, ADR-303). */
$producers = [];
foreach ((array) $db->executeS("SELECT o.id_ts_cooperative AS pid, o.id_product AS id
        FROM `{$P}ts_cooperative_product_offer` o
        JOIN `{$P}ts_cooperative` c ON c.id_ts_cooperative = o.id_ts_cooperative AND c.code NOT LIKE 'DEMO-%'
       WHERE o.status <> 'archived'") as $o) {
    if (isset($of[(int) $o['id']])) {
        $producers[$of[(int) $o['id']]][(int) $o['pid']] = true;
        $per[(int) $o['pid']][$of[(int) $o['id']]] = true;
    }
}

printf("%d produits actifs — feuille proposée · produits · producteurs\n\n", count($rows));
foreach ($names as $code => $name) {
    printf("  %-3s %-48s %4d %4d\n", $code, $name, $count[$code] ?? 0, count($producers[$code] ?? []));
}

$spread = [];
foreach ($per ?? [] as $leaves) {
    $k = count($leaves);
    $spread[$k] = ($spread[$k] ?? 0) + 1;
}
ksort($spread);
printf("\n%d producteurs réels — feuilles par producteur : %s\n", count($per ?? []), json_encode($spread));
