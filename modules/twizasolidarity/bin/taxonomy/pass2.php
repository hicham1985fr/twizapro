<?php
/**
 * Deuxième passe sur les 261 — en lisant les DESCRIPTIONS, pas seulement
 * les noms.
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  LA PREMIÈRE PASSE NE LISAIT QUE LE NOM. C'ÉTAIT LA LIMITE.            │
 * │                                                                        │
 * │  « Huile de Lin » ne dit rien. Sa description dit « nourrir la peau et │
 * │  les cheveux secs ». Les 42 huiles restées sans métier ont toutes une  │
 * │  description, et toutes parlent de soin.                               │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * ET QUAND DEUX SIGNAUX SE DISPUTENT, ON NE TRANCHE PAS.
 *
 * « Huile de Coco Vierge » nourrit la peau ET « convient aussi à un usage
 * culinaire ». On compte les signaux de chaque métier ; il faut une avance
 * NETTE pour décider. À égalité ou presque, le produit reste à trancher —
 * c'est le cas où un humain sait et la machine devine.
 *
 * `--apply` pour écrire.
 */
define('_PS_ADMIN_DIR_', '/home/u811419378/domains/twiza.pro/public_html/adminstationa');
require_once 'config/config.inc.php';
while (ob_get_level() > 0) { ob_end_flush(); }

$apply = in_array('--apply', $argv, true);
$db = Db::getInstance();
$P = _DB_PREFIX_;

$CATS = [
    'beaute'       => 211,
    'habillement'  => 212,
    'artisanat'    => 213,
    'maroquinerie' => 190,
    'bijouterie'   => 191,
    'terroir'      => 192,
];

/* Signaux forts : ce que le produit dit de son USAGE. */
$signals = [
    'beaute' => ['peau', 'cheveux', 'cutané', 'cutanée', 'capillaire', 'corporel',
        'démaquill', 'hydrate', 'hydratant', 'beauté', 'soin ', 'soins', 'visage',
        'anti-âge', 'vieillissement', 'rides', 'teint', 'masque', 'gommage', 'savon',
        'shampoing', 'sérum', 'crème', 'baume', 'parfum', 'blush', 'maquillage',
        'blanchissante', 'nila', 'ongles', 'البشرة', 'الشعر', 'العناية', 'ترطيب'],
    'terroir' => ['culinaire', 'cuisine', 'recette', 'saveur', 'goût', 'consommer',
        'tisane', 'assaisonn', 'épice', 'comestible', 'alimentaire', 'gingembre',
        'curcuma', 'piment', 'ail ', 'cumin', 'amande', 'séchées', 'séchés', 'terroir',
        'miel', 'thé', 'infusion', 'المطبخ', 'الطبخ', 'توابل', 'غذائي'],
    /* NI « tenue » NI « porter » : le premier désigne autant un vêtement
       qu un maintien — il a classé « Chaîne en argent » en habillement — et
       le second est partout. Des noms de vêtements, rien d autre. */
    'habillement' => ['jalaba', 'jalabas', 'takchita', 'tunique', 'gandoura', 'caftan',
        'jellaba', 'djellaba', 'robe', 'kimono', 'vêtement', 'satin', 'burnous',
        'selham', 'mansouria', 'deux pièces', 'abaya',
        'قفطان', 'جلابة', 'تكشيطة', 'فستان', 'عباية'],
    'artisanat' => ['plaid', 'nappe', 'bougie', 'bougeoir', 'salon marocain', 'coussin',
        'tapis', 'décoration', 'décorer', 'table basse', 'plateau', 'vase', 'zellige',
        'poterie', 'céramique', 'زربية', 'ديكور', 'وسادة'],
    'maroquinerie' => ['cuir', 'maroquinerie', 'جلد'],
    'bijouterie'   => ['bijou', 'collier', 'bracelet', 'bague', 'chaîne', 'chaine',
        'pendentif', 'boucles d', 'khamsa', 'argent massif',
        'مجوهرات', 'سلسلة', 'خلخال'],
];

/* Avance nécessaire pour décider. 2 = il faut deux signaux de plus que le
   deuxième métier ; en dessous, on laisse à l'humain. */
$MARGE = 2;

$rows = (array) $db->executeS(
    "SELECT p.id_product, fr.name AS nfr, fr.description AS dfr, fr.description_short AS sfr,
            ar.name AS nar, ar.description AS dar, ar.description_short AS sar
       FROM `{$P}category_product` cp
       JOIN `{$P}product` p ON p.id_product = cp.id_product AND p.active = 1
       LEFT JOIN `{$P}product_lang` fr ON fr.id_product = p.id_product AND fr.id_lang = 2
       LEFT JOIN `{$P}product_lang` ar ON ar.id_product = p.id_product AND ar.id_lang = 3
      WHERE cp.id_category = 186
        AND p.id_product NOT IN (
            SELECT id_product FROM `{$P}category_product`
             WHERE id_category IN (" . implode(',', $CATS) . "))");

printf("%d produits à reprendre\n\n", count($rows));

$decided = array_fill_keys(array_keys($CATS), 0);
$written = 0;
$left = [];

foreach ($rows as $row) {
    $hay = mb_strtolower(preg_replace('/\s+/u', ' ', strip_tags(implode(' ', [
        $row['nfr'], $row['dfr'], $row['sfr'], $row['nar'], $row['dar'], $row['sar'],
    ]))));

    $score = [];

    foreach ($signals as $trade => $needles) {
        $n = 0;

        foreach ($needles as $needle) {
            if (preg_match('~(?<![\p{L}\p{N}])' . preg_quote(mb_strtolower($needle), '~') . '~u', $hay) === 1) {
                ++$n;
            }
        }

        if ($n > 0) {
            $score[$trade] = $n;
        }
    }

    arsort($score);
    $best = array_key_first($score);
    $top = $best === null ? 0 : $score[$best];
    $second = count($score) > 1 ? array_values($score)[1] : 0;

    /* Un signal unique et INCONTESTÉ décide : rien ne le conteste, il n y a
       rien à arbitrer. Dès qu un second métier parle, il faut une avance
       nette — c est là que la machine devine et que l humain sait. */
    $tranche = $best !== null && ($second === 0 || $top - $second >= $MARGE);

    if (!$tranche) {
        $left[] = [(int) $row['id_product'], trim((string) ($row['nfr'] ?: $row['nar'])),
            $best === null ? 'aucun signal' : implode(' / ', array_map(
                static function ($k, $v) { return "$k:$v"; },
                array_keys($score), $score))];

        continue;
    }

    ++$decided[$best];
    $id = $CATS[$best];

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

arsort($decided);

foreach ($decided as $trade => $n) {
    if ($n > 0) {
        printf("  %-14s %3d\n", $trade, $n);
    }
}

printf("\n  %-14s %3d   ← signaux trop serrés ou absents\n", 'restent', count($left));
printf("\n%s : %d rattachement(s)\n", $apply ? 'ÉCRIT' : 'SIMULATION', $written);

file_put_contents(__DIR__ . '/a-trancher.csv',
    "id_product;nom;signaux\n" . implode("\n", array_map(
        static function (array $r): string {
            return $r[0] . ';' . str_replace(';', ',', $r[1]) . ';' . $r[2];
        }, $left)));

printf("liste mise à jour : a-trancher.csv (%d lignes)\n", count($left));
