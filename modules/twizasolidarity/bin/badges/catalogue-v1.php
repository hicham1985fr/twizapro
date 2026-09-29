<?php
/**
 * LE PREMIER CATALOGUE RÉEL DE BADGES PRODUIT — des descriptions tirées de ce
 * que la fiche affiche déjà, et deux certifications qui attendent leur preuve.
 *
 * POURQUOI DES CARACTÉRISTIQUES, ET PAS DES NOMS
 * Chaque badge descriptif ci-dessous répète une caractéristique que la fiche
 * produit publie déjà dans son tableau (Technique, Matière, Style) ou le rayon
 * où le produit est rangé. Le badge ne dit rien que la boutique ne dise déjà ;
 * il le dit plus haut. C'est ce qui permet de le publier dès l'assignation.
 *
 * CE QUI N'EST PAS ICI, EXPRÈS
 *   · « Fait main », « Tissé à la main », « Peint à la main » : depuis 1.39.0
 *     « fait main » est une AFFIRMATION, et ses 40 assignations attendent la
 *     décision du propriétaire (review-handmade.csv). Les rajouter par une
 *     caractéristique contournerait cette décision.
 *   · Matière « Argent » : dire « argent » d'un bijou, c'est affirmer un titre
 *     de métal. Pas une description.
 *
 * ONSSA ET BIO SONT CRÉÉS, ET POSÉS SUR RIEN
 * Ce sont des certifications : `semantics = claim`. Un badge de ce type ne
 * s'affiche qu'avec une attestation (base + référence : n° d'autorisation
 * ONSSA, certificat bio). Aucune donnée du catalogue ne les prouve — aucune
 * fiche ne cite l'ONSSA, et « bio » dans 31 descriptions n'est pas un
 * certificat. Le propriétaire les assigne et les atteste depuis l'écran des
 * badges, produit par produit.
 *
 * PAR LES SERVICES DU MODULE, PAS PAR SQL : les mêmes refus que l'écran
 * d'administration (code, portée, ton, icône, doublon) s'appliquent ici.
 *
 * USAGE
 *   php bin/badges/catalogue-v1.php              aperçu, n'écrit rien
 *   php bin/badges/catalogue-v1.php --apply      crée et assigne
 *   php bin/badges/catalogue-v1.php --rollback   retire exactement ce que --apply a créé
 *
 * Idempotent : un badge dont le code existe est réutilisé, une assignation
 * existante est laissée telle quelle. Ce que --apply crée est noté dans
 * catalogue-v1.applied.json, et --rollback ne défait que cela.
 */
define('_PS_ADMIN_DIR_', '/home/u811419378/domains/twiza.pro/public_html/adminstationa');
chdir('/home/u811419378/domains/twiza.pro/public_html');
require_once 'config/config.inc.php';
require_once _PS_MODULE_DIR_ . 'twizasolidarity/config/autoload.php';
while (ob_get_level() > 0) { ob_end_flush(); }

use Twiza\Solidarity\Application\Badge\BadgeAssignmentService;
use Twiza\Solidarity\Application\Badge\BadgeCatalogueService;
use Twiza\Solidarity\Domain\Badge\BadgeScope;
use Twiza\Solidarity\Domain\Badge\BadgeSemantics;
use Twiza\Solidarity\Infrastructure\Persistence\BadgeRepository;

$apply = in_array('--apply', $argv, true);
$rollback = in_array('--rollback', $argv, true);

/* L'employé au nom duquel les lignes sont écrites : le propriétaire. */
const EMPLOYEE = 1;
const FR = 2;
const AR = 3;

$ledger = __DIR__ . '/catalogue-v1.applied.json';
$db = Db::getInstance();
$P = _DB_PREFIX_;
$badges = new BadgeCatalogueService();
$assignments = new BadgeAssignmentService();
$repository = new BadgeRepository();

/* ── rollback ────────────────────────────────────────────────────────────── */
if ($rollback) {
    if (!is_file($ledger)) {
        exit("Rien à défaire : $ledger n'existe pas.\n");
    }

    $done = json_decode((string) file_get_contents($ledger), true);
    $removed = 0;
    $kept = 0;

    foreach ((array) ($done['assignments'] ?? []) as $idAssignment) {
        $result = $assignments->remove((int) $idAssignment);
        $result['ok'] ? ++$removed : ++$kept;
    }

    $deleted = [];

    foreach ((array) ($done['badges'] ?? []) as $code => $idBadge) {
        $result = $badges->delete((int) $idBadge);
        $deleted[] = $code . ($result['ok'] ? '' : ' (gardé : ' . $result['message'] . ')');
    }

    foreach ((array) ($done['positions'] ?? []) as $code => $position) {
        $badge = $repository->byCode((string) $code);

        if ($badge !== null) {
            $repository->update((int) $badge['id_ts_badge'], ['position' => (int) $position], EMPLOYEE);
        }
    }

    \Twiza\Solidarity\Application\Badge\BadgeDisplayService::forget();

    printf("%d assignation(s) retirée(s), %d gardée(s) (attestée(s) entre-temps).\n", $removed, $kept);
    printf("positions remises : %s\n", implode(', ', array_keys((array) ($done['positions'] ?? []))) ?: 'aucune');
    printf("badges : %s\n", implode(', ', $deleted) ?: 'aucun créé par ce script');
    rename($ledger, $ledger . '.rolled-back-' . date('Ymd-His'));
    exit(0);
}

/* ── les badges ──────────────────────────────────────────────────────────── */
/* position : l'ordre sur la fiche, et les DEUX badges d'une carte
   (CARD_MAX = 2). Le type de tapis, le geste d'abord, la matière ensuite, puis le rayon, puis
   le style — du plus distinctif au plus répandu. */
$catalogue = [
    /* Type de tapis (rug-types-v1) : le plus distinctif de tous — c'est ce
       que le visiteur cherche d'abord sur un tapis. « Tapis en cuir » n'a pas
       de badge : « En cuir » le dit déjà. */
    'PROD-TYPE-HANBEL'   => ['craft', '', 5, 'Hanbel', 'حنبل', 'feature', 'Type', 'Hanbel'],
    'PROD-TYPE-ZERBIA'   => ['craft', '', 6, 'Zerbia', 'زربية معقودة', 'feature', 'Type', 'Zerbia'],
    'PROD-TYPE-BOUCHEROUITE' => ['craft', '', 7, 'Boucherouite', 'بوشرويط', 'feature', 'Type', 'Boucherouite'],

    /* Technique : comment l'objet est fait, sans rien affirmer de la main. */
    'PROD-TECH-BRODE'    => ['craft', '', 10, 'Brodé', 'مطرّز', 'feature', 'Technique', 'Brodé'],
    'PROD-TECH-TISSE'    => ['craft', '', 11, 'Tissé', 'منسوج', 'feature', 'Technique', 'Tissé'],
    'PROD-TECH-TRESSE'   => ['craft', '', 12, 'Tressé', 'مضفور', 'feature', 'Technique', 'Tressé'],
    'PROD-TECH-MARTELE'  => ['craft', '', 13, 'Martelé', 'مطروق', 'feature', 'Technique', 'Martelé'],
    'PROD-TECH-SCULPTE'  => ['craft', '', 14, 'Sculpté', 'منحوت', 'feature', 'Technique', 'Sculpté'],
    'PROD-TECH-GRAVE'    => ['craft', '', 15, 'Gravé', 'منقوش', 'feature', 'Technique', 'Gravé'],
    'PROD-TECH-CISELE'   => ['craft', '', 16, 'Ciselé', 'مُزخرف بالإزميل', 'feature', 'Technique', 'Ciselé'],

    /* Matière. */
    'PROD-MAT-CUIR'      => ['neutral', '', 20, 'En cuir', 'من الجلد', 'feature', 'Matière', 'Cuir'],
    'PROD-MAT-LAINE'     => ['neutral', '', 21, 'En laine', 'من الصوف', 'feature', 'Matière', 'Laine'],
    'PROD-MAT-COTON'     => ['neutral', '', 22, 'En coton', 'من القطن', 'feature', 'Matière', 'Coton'],
    'PROD-MAT-CUIVRE'    => ['neutral', '', 23, 'En cuivre', 'من النحاس', 'feature', 'Matière', 'Cuivre'],
    'PROD-MAT-BOIS'      => ['neutral', '', 24, 'En bois', 'من الخشب', 'feature', 'Matière', 'Bois'],
    'PROD-MAT-VERRE'     => ['neutral', '', 25, 'En verre', 'من الزجاج', 'feature', 'Matière', 'Verre'],
    'PROD-MAT-SOIE'      => ['neutral', '', 26, 'En soie', 'من الحرير', 'feature', 'Matière', 'Soie'],
    'PROD-MAT-TERRECUITE'=> ['neutral', '', 27, 'En terre cuite', 'من الفخار', 'feature', 'Matière', 'Terre cuite'],
    'PROD-MAT-ZELLIGE'   => ['neutral', '', 28, 'En zellige', 'من الزليج', 'feature', 'Matière', 'Zellige'],

    /* Rayon. Les deux « Terroir » de l'arbre : 215 et 192. */
    'PROD-TERROIR'       => ['neutral', 'leaf', 30, 'Produit du terroir', 'منتج مجالي', 'category', null, [215, 192]],

    /* Style. */
    'PROD-STYLE-TRAD'    => ['neutral', '', 40, 'Style traditionnel', 'طابع تقليدي', 'feature', 'Style', 'Traditionnel'],
    'PROD-STYLE-CONTEMP' => ['neutral', '', 41, 'Design contemporain', 'تصميم معاصر', 'feature', 'Style', 'Contemporain'],
];

/* Les certifications : créées, jamais assignées ici. Position 1 et 2 — une
   fois attestées, ce sont elles que la carte montre. */
$claims = [
    'CERT-ONSSA' => ['verified', 'check', 1, 'Agréé ONSSA', 'معتمد من أونسا',
        'Autorisation ou agrément sanitaire de l’ONSSA, vérifié par TWIZA.',
        'ترخيص أو اعتماد صحي من المكتب الوطني للسلامة الصحية للمنتجات الغذائية، تحققت منه تويزا.'],
    'CERT-BIO' => ['verified', 'leaf', 2, 'Bio certifié', 'عضوي معتمد',
        'Certification biologique en cours de validité, vérifiée par TWIZA.',
        'شهادة إنتاج عضوي سارية المفعول، تحققت منها تويزا.'],
];

/* ── qui reçoit quoi ─────────────────────────────────────────────────────── */
/* Un STYLE décrit un objet ou un vêtement. Sur une herbe ou un savon (« Myrte
   séchée – 35g » : Style = Traditionnel) il ne dit rien d'utile, et ces
   produits portent déjà « Produit du terroir ». */
const STYLE_EXCLUDED_CATEGORIES = [215, 192, 211, 214];

$featureTargets = static function (string $feature, string $value) use ($db, $P): array {
    $exclude = $feature === 'Style'
        ? " AND NOT EXISTS (SELECT 1 FROM `{$P}category_product` x
                             WHERE x.id_product = fp.id_product
                               AND x.id_category IN (" . implode(',', STYLE_EXCLUDED_CATEGORIES) . '))'
        : '';

    return array_map('intval', array_column((array) $db->executeS(
        "SELECT DISTINCT fp.id_product
           FROM `{$P}feature_product` fp
           JOIN `{$P}product` p ON p.id_product = fp.id_product AND p.active = 1
           JOIN `{$P}feature_lang` fl ON fl.id_feature = fp.id_feature AND fl.id_lang = " . FR . "
           JOIN `{$P}feature_value_lang` vl ON vl.id_feature_value = fp.id_feature_value AND vl.id_lang = " . FR . "
          WHERE fl.name = '" . pSQL($feature) . "' AND vl.value = '" . pSQL($value) . "'" . $exclude . "
          ORDER BY fp.id_product"), 'id_product'));
};

$categoryTargets = static function (array $categories) use ($db, $P): array {
    return array_map('intval', array_column((array) $db->executeS(
        "SELECT DISTINCT cp.id_product
           FROM `{$P}category_product` cp
           JOIN `{$P}product` p ON p.id_product = cp.id_product AND p.active = 1
          WHERE cp.id_category IN (" . implode(',', array_map('intval', $categories)) . ")
          ORDER BY cp.id_product"), 'id_product'));
};

$descriptionFr = static function (string $source, ?string $feature, $rule): string {
    return $source === 'feature'
        ? "Caractéristique « $feature » de la fiche : $rule."
        : 'Rangé dans le rayon Produits du terroir.';
};

$descriptionAr = static function (string $source, ?string $feature): string {
    return $source === 'feature'
        ? 'مأخوذ من خصائص المنتج المعروضة في صفحته.'
        : 'مصنّف ضمن قسم المنتجات المجالية.';
};

/* ── aperçu / application ────────────────────────────────────────────────── */
$created = ['badges' => [], 'assignments' => []];

if ($apply && is_file($ledger)) {
    $created = json_decode((string) file_get_contents($ledger), true) + $created;
}

$ensureBadge = static function (string $code, array $input) use ($apply, $badges, $repository, &$created): int {
    $existing = $repository->byCode($code);

    if ($existing !== null) {
        return (int) $existing['id_ts_badge'];
    }

    if (!$apply) {
        return 0;
    }

    $result = $badges->create($input + ['code' => $code, 'entity_scope' => BadgeScope::PRODUCT, 'active' => 1], EMPLOYEE);

    if (!$result['ok']) {
        fwrite(STDERR, "REFUSÉ $code : {$result['message']}\n");
        exit(1);
    }

    $created['badges'][$code] = (int) $result['id'];

    return (int) $result['id'];
};

/* `--only=PROD-TYPE-HANBEL,…` — poser un ajout sans repasser tout le
   catalogue sur des fiches qui ont changé depuis. */
foreach ($argv as $arg) {
    if (strpos($arg, '--only=') === 0) {
        $catalogue = array_intersect_key($catalogue, array_flip(explode(',', substr($arg, 7))));
        $claims = [];
    }
}

$totals = [];
$perProduct = [];

foreach ($catalogue as $code => [$tone, $icon, $position, $fr, $ar, $source, $feature, $rule]) {
    $idBadge = $ensureBadge($code, [
        'semantics' => BadgeSemantics::DESCRIPTIVE,
        'display_tone' => $tone,
        'display_icon' => $icon,
        'position' => $position,
        'translations' => [
            FR => ['name' => $fr, 'short_description' => $descriptionFr($source, $feature, is_array($rule) ? '' : $rule)],
            AR => ['name' => $ar, 'short_description' => $descriptionAr($source, $feature)],
        ],
    ]);

    $targets = $source === 'feature' ? $featureTargets($feature, $rule) : $categoryTargets($rule);
    $new = 0;

    foreach ($targets as $idProduct) {
        $perProduct[$idProduct] = ($perProduct[$idProduct] ?? 0) + 1;

        if (!$apply) {
            ++$new;
            continue;
        }

        if ($repository->assignmentOf($idBadge, 'product', $idProduct) !== null) {
            continue;
        }

        $note = $source === 'feature'
            ? "catalogue-v1 · caractéristique $feature = $rule"
            : 'catalogue-v1 · rayon ' . implode('/', $rule);
        $result = $assignments->assign($idBadge, 'product', $idProduct, $note, EMPLOYEE);

        if (!$result['ok']) {
            fwrite(STDERR, "REFUSÉ $code → produit $idProduct : {$result['message']}\n");
            continue;
        }

        $created['assignments'][] = (int) $result['id'];
        ++$new;
    }

    $totals[$code] = [$fr, count($targets), $new];
}

foreach ($claims as $code => [$tone, $icon, $position, $fr, $ar, $descFr, $descAr]) {
    $ensureBadge($code, [
        'semantics' => BadgeSemantics::CLAIM,
        'display_tone' => $tone,
        'display_icon' => $icon,
        'position' => $position,
        'translations' => [
            FR => ['name' => $fr, 'short_description' => $descFr],
            AR => ['name' => $ar, 'short_description' => $descAr],
        ],
    ]);
    $totals[$code] = [$fr, 0, 0];
}

/* ── les badges de démonstration passent APRÈS ───────────────────────────── */
/* Ils étaient tous en position 0, donc devant tout ce qui précède : la carte
   (alors CARD_MAX = 1) montrait « D’une coopérative partenaire » plutôt que
   « Martelé ». Décision du propriétaire, 2026-09-26 : le catalogue réel
   d'abord. Seuls les badges qui peuvent aller sur un PRODUIT sont concernés ;
   les anciennes positions sont notées, et --rollback les remet. */
$demoAfter = ['DEMO-PROD-COOP' => 50, 'DEMO-HANDMADE' => 51, 'DEMO-LIMITED' => 52];
$moved = [];

foreach ($demoAfter as $code => $position) {
    $badge = $repository->byCode($code);

    if ($badge === null || (int) $badge['position'] === $position) {
        continue;
    }

    $moved[] = sprintf('%s %d → %d', $code, (int) $badge['position'], $position);

    if (!$apply) {
        continue;
    }

    $created['positions'][$code] = $created['positions'][$code] ?? (int) $badge['position'];
    $repository->update((int) $badge['id_ts_badge'], ['position' => $position], EMPLOYEE);
}

if ($apply && $moved !== []) {
    \Twiza\Solidarity\Application\Badge\BadgeDisplayService::forget();
}

if ($apply) {
    file_put_contents($ledger, json_encode($created, JSON_PRETTY_PRINT) . "\n");
}

printf("%s\n\n", $apply ? 'APPLIQUÉ' : 'APERÇU — rien n\'est écrit (--apply pour écrire)');
printf("%-20s %-22s %8s %8s\n", 'code', 'nom', 'cibles', $apply ? 'posées' : 'à poser');

foreach ($totals as $code => [$name, $targets, $new]) {
    printf("%-20s %-22s %8d %8d\n", $code, $name, $targets, $new);
}

$histogram = array_count_values($perProduct);
ksort($histogram);
echo "\nproduits actifs par nombre de nouveaux badges :\n";

foreach ($histogram as $count => $products) {
    printf("  %d badge(s) : %d produit(s)\n", $count, $products);
}

printf("\npositions des badges de démonstration : %s\n", $moved !== [] ? implode(', ', $moved) : 'déjà après le catalogue');
echo "\nCERT-ONSSA et CERT-BIO : créés, assignés à rien, invisibles tant qu'une attestation n'est pas enregistrée.\n";
