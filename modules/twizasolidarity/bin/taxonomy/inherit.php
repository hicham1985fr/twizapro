<?php
/**
 * Phase 7 — LE MOTEUR D'HÉRITAGE, et l'index effectif des mots de recherche.
 *
 * C'est l'étape 3 du §16, les règles R4, R8 et R10, et le test T08. Elle avait
 * été REFUSÉE en phase 2, et la raison était juste à l'époque : le moteur
 * résout la douleur de la double saisie, et 16 produits ne l'ont pas. À 843
 * produits et 20 061 liaisons, la douleur existe — changer un synonyme de
 * « Tapis » ne se propageait à rien.
 *
 * CE QUE FAIT LE MOTEUR
 *   1. il calcule, pour chaque produit actif, l'ensemble ATTENDU de mots :
 *        · ses valeurs de caractéristiques        (Type, Matière, Technique, Origine, Style)
 *        · les synonymes de CHAQUE catégorie où il est  (§7 : catégorie, univers, famille)
 *        · moins les exclusions déclarées pour lui       (R8)
 *   2. il compare à ce que porte la base, ajoute ce qui manque,
 *      ET RETIRE ce qui ne se déduit plus de rien        (c'est ça, T08)
 *   3. il réindexe UNIQUEMENT les produits touchés       (R10)
 *
 * LA RÈGLE QUI PROTÈGE LE TRAVAIL HUMAIN
 * Le moteur ne retire QUE des mots qui appartiennent au vocabulaire qu'il
 * gère. Un tag saisi à la main par quelqu'un — donc absent de toutes les
 * listes — n'est jamais touché. Sans cette règle, un moteur d'héritage est
 * une machine à effacer le travail des autres.
 *
 * `--apply` pour écrire. `--product=N` pour n'en traiter qu'un.
 */
define('_PS_ADMIN_DIR_', '/home/u811419378/domains/twiza.pro/public_html/adminstationa');
require_once 'config/config.inc.php';
while (ob_get_level() > 0) { ob_end_flush(); }

/* LE CHARGEUR DU MODULE, sans quoi les décisions back-office sont illisibles.
   `config.inc.php` n'enregistre pas l'autoloader du module : la première
   version de ce script attrapait « Class not found », l'écrivait sur STDERR
   et continuait — donc une décision enregistrée à l'écran ne s'appliquait
   jamais, et le message qui le disait passait pour du bruit. */
Module::getInstanceByName('twizasolidarity');

$apply = in_array('--apply', $argv, true);
$only = 0;
$batch = 0;

foreach ($argv as $arg) {
    if (strpos($arg, '--product=') === 0) {
        $only = (int) substr($arg, strlen('--product='));
    }

    if (strpos($arg, '--batch=') === 0) {
        $batch = (int) substr($arg, strlen('--batch='));
    }
}

$V = require __DIR__ . '/vocabulary.php';
$db = Db::getInstance();
$P = _DB_PREFIX_;
$LANGS = [1, 2, 3];

/* PRESTASHOP NORMALISE LES TAGS : « Boujâd » devient `boujad`, « théière »
   devient `theiere`. Comparer sur la forme brute faisait redemander un mot
   déjà présent, et `Tag::addTags` lève alors une PrestaShopException sur
   doublon de clé primaire — un seul mot tuait toute la passe. La clé de
   comparaison doit être la MÊME que celle de PrestaShop. */
$norm = static function (string $word): string {
    return Tools::replaceAccentedChars(mb_strtolower(trim($word)));
};

/* ── le vocabulaire géré : tout mot qui apparaît dans une liste ─────────── */
$managed = [];

foreach ($V['synonyms'] as $words) {
    foreach ($words as $word) {
        $managed[$norm($word)] = true;
    }
}

foreach ($V['category_synonyms'] as $words) {
    foreach ($words as $word) {
        $managed[$norm($word)] = true;
    }
}

foreach ($V['name_synonyms'] ?? [] as $words) {
    foreach ($words as $word) {
        $managed[$norm($word)] = true;
    }
}

/* LE REGISTRE — et la raison pour laquelle il existe.
   La règle « ne retirer que des mots du vocabulaire » protège le travail
   humain, mais elle empêchait le moteur de RETIRER un synonyme : à peine
   sorti de la liste, un mot que le moteur avait écrit lui-même passait pour
   une saisie humaine et devenait intouchable. Or retirer un synonyme est
   précisément le T08. Donc on tient un registre de ce que le moteur a écrit ;
   `géré = vocabulaire ∪ registre`, et un tag qu'une personne a tapé n'entre
   jamais dans le registre. */
$registrePath = __DIR__ . '/managed-words.json';
$registre = [];

if (is_file($registrePath)) {
    $registre = (array) json_decode((string) file_get_contents($registrePath), true);
}

foreach ($registre as $word) {
    $managed[(string) $word] = true;
}

printf("vocabulaire géré : %d mot(s) (dont %d au registre)\n", count($managed), count($registre));

/* ── 1 · l'ensemble attendu, par produit ───────────────────────────────── */
$where = $only > 0 ? "AND p.id_product = $only" : '';

$features = array_column((array) $db->executeS(
    "SELECT f.id_feature FROM `{$P}feature` f
       JOIN `{$P}feature_lang` fl ON fl.id_feature = f.id_feature AND fl.id_lang = 2
      WHERE fl.name IN ('Matière', 'Technique', 'Origine', 'Type', 'Style')"), 'id_feature');
$ids = implode(',', $features);

$expected = [];

foreach ((array) $db->executeS(
    "SELECT fp.id_product, vl.value
       FROM `{$P}feature_product` fp
       JOIN `{$P}feature_value_lang` vl ON vl.id_feature_value = fp.id_feature_value AND vl.id_lang = 2
       JOIN `{$P}product` p ON p.id_product = fp.id_product AND p.active = 1
      WHERE fp.id_feature IN ($ids) $where") as $row) {
    foreach ($V['synonyms'][(string) $row['value']] ?? [] as $word) {
        $expected[(int) $row['id_product']][$norm($word)] = $word;
    }
}

$catIds = implode(',', array_map('intval', array_keys($V['category_synonyms'])));

foreach ((array) $db->executeS(
    "SELECT cp.id_product, cp.id_category
       FROM `{$P}category_product` cp
       JOIN `{$P}product` p ON p.id_product = cp.id_product AND p.active = 1
      WHERE cp.id_category IN ($catIds) $where") as $row) {
    foreach ($V['category_synonyms'][(int) $row['id_category']] ?? [] as $word) {
        $expected[(int) $row['id_product']][$norm($word)] = $word;
    }
}

/* ── TROISIÈME SOURCE : LE NOM DU PRODUIT (D4) ──────────────────────────
   Une matière première n'est pas un type, et « argan » attaché au type
   « Huile » tombait sur les 56 huiles du catalogue. Ici la clé doit
   apparaître dans le NOM, à limites de mot — la règle de l'extraction des
   caractéristiques, appliquée à la couche invisible.

   Le nom est lu dans TOUTES les langues : la fiche s'appelle « Huile
   d'Argan » en français et le client arabophone tape « أركان », que l'index
   translittère en `arkan`. Deux chaînes, un produit. */
foreach ($V['name_synonyms'] ?? [] as $needle => $words) {
    $re = '~(?<![\p{L}\p{N}])' . preg_quote(mb_strtolower($needle), '~') . '(?![\p{L}\p{N}])~u';

    foreach ((array) $db->executeS(
        "SELECT pl.id_product, pl.name
           FROM `{$P}product_lang` pl
           JOIN `{$P}product` p ON p.id_product = pl.id_product AND p.active = 1
          WHERE 1 $where") as $row) {
        if (preg_match($re, mb_strtolower((string) $row['name'])) !== 1) {
            continue;
        }

        foreach ($words as $word) {
            $expected[(int) $row['id_product']][$norm($word)] = $word;
        }
    }
}
/* ── Les décisions prises en back-office (CPS §16-2), lues AVANT R8 ─────────
   `inheritable = 0` retire le mot PARTOUT ; une exclusion R8 le retire d'un
   produit. Le premier est une décision sur le vocabulaire, le second sur une
   fiche, et les deux passent en dernier pour qu'aucune source — catégorie,
   valeur de caractéristique, nom — ne passe outre.

   ABSENT VEUT DIRE HÉRITABLE : la table ne contient que des décisions. */
$decisions = [];
$boExclusions = [];

try {
    $repository = new \Twiza\Solidarity\Infrastructure\Persistence\TaxonomyWordRepository();
    $decisions = $repository->inheritDecisions();
    $boExclusions = $repository->exclusions();
} catch (\Throwable $e) {
    /* Le module peut ne pas être à jour : ce script doit rester utilisable
       avant la migration qui crée les tables, sinon la seule façon de réparer
       une taxonomie serait d'avoir déjà migré. */
    fwrite(STDERR, "décisions back-office illisibles (" . $e->getMessage() . ") — aucune appliquée\n");
}

$notInheritable = 0;

foreach ($decisions as $word => $inheritable) {
    if ($inheritable) {
        continue;
    }

    foreach ($expected as $idProduct => $words) {
        if (isset($words[$word])) {
            unset($expected[$idProduct][$word]);
            ++$notInheritable;
        }
    }
}

/* R8 — les exclusions par produit, appliquées en dernier pour qu'aucune source
   ne passe outre. Les deux origines sont fusionnées : le tableau de
   `vocabulary.php` reste lu pour ne pas casser une exclusion écrite à la main
   avant que la table existe. */
$excluded = 0;

$allExclusions = $V['inherit_exclude'];

foreach ($boExclusions as $idProduct => $words) {
    foreach (array_keys($words) as $word) {
        $allExclusions[(int) $idProduct][] = $word;
    }
}

foreach ($allExclusions as $idProduct => $words) {
    foreach ($words as $word) {
        if (isset($expected[(int) $idProduct][$norm($word)])) {
            unset($expected[(int) $idProduct][$norm($word)]);
            ++$excluded;
        }
    }
}

printf("décisions back-office : %d mot(s) non héritable(s) → %d retrait(s)\n",
    count(array_filter($decisions, static function (bool $i): bool { return !$i; })),
    $notInheritable);

printf("attendu : %d produit(s) · %d exclusion(s) appliquée(s)\n", count($expected), $excluded);

/* ── 2 · ce que porte la base ──────────────────────────────────────────── */
$current = [];

foreach ((array) $db->executeS(
    "SELECT pt.id_product, pt.id_tag, t.name, t.id_lang
       FROM `{$P}product_tag` pt
       JOIN `{$P}tag` t ON t.id_tag = pt.id_tag
       JOIN `{$P}product` p ON p.id_product = pt.id_product AND p.active = 1
      WHERE 1 $where") as $row) {
    $current[(int) $row['id_product']][$norm((string) $row['name'])][(int) $row['id_lang']] = (int) $row['id_tag'];
}

/* ── 3 · le diff ───────────────────────────────────────────────────────── */
$toAdd = [];
$toRemove = [];
$kept = 0;
$humain = 0;

foreach ($expected as $idProduct => $words) {
    foreach ($words as $lower => $word) {
        $dejà = $current[$idProduct][$lower] ?? [];

        if (count($dejà) === count($LANGS)) {
            ++$kept;

            continue;
        }

        foreach ($LANGS as $idLang) {
            if (!isset($dejà[$idLang])) {
                $toAdd[$idProduct][$idLang][] = $word;
            }
        }
    }
}

foreach ($current as $idProduct => $words) {
    foreach ($words as $lower => $tags) {
        if (isset($expected[$idProduct][$lower])) {
            continue;
        }

        if (!isset($managed[$lower])) {
            /* saisi par un humain : le moteur n'y touche pas. */
            ++$humain;

            continue;
        }

        $toRemove[$idProduct][$lower] = $tags;
    }
}

printf("\nDIFF\n  en place et attendus : %d\n  à ajouter            : %d mot(s) sur %d produit(s)\n"
     . "  à retirer            : %d mot(s) sur %d produit(s)\n  saisis à la main, intouchés : %d\n",
    $kept,
    array_sum(array_map(static fn(array $p): int => array_sum(array_map('count', $p)), $toAdd)), count($toAdd),
    array_sum(array_map('count', $toRemove)), count($toRemove),
    $humain);

foreach (array_slice($toRemove, 0, 5, true) as $idProduct => $words) {
    printf("    retrait %-5s : %s\n", $idProduct, implode(' · ', array_keys($words)));
}

if (!$apply) {
    echo "\nSIMULATION — rien n'est écrit. Ajouter --apply.\n";

    exit;
}

/* MESURÉ : l'hébergeur tue un processus CLI trop long — un premier passage
   sur 833 produits est mort à 54 liaisons écrites, sans un mot. Le moteur
   travaille donc par tranches, et comme il raisonne par DIFF, le relancer
   jusqu'à « 0 à ajouter » converge. */
if ($batch > 0) {
    $toAdd = array_slice($toAdd, 0, $batch, true);
    $toRemove = array_slice($toRemove, 0, $batch, true);
    printf("\ntranche : %d produit(s) à ajouter · %d à retirer\n", count($toAdd), count($toRemove));
}

/* ── 4 · écriture ──────────────────────────────────────────────────────── */
$touched = [];

$échecs = [];

foreach ($toAdd as $idProduct => $parLangue) {
    foreach ($parLangue as $idLang => $words) {
        try {
            Tag::addTags((int) $idLang, (int) $idProduct, $words, ',');
        } catch (Throwable $e) {
            $échecs[] = $idProduct . '/' . $idLang . ' : ' . $e->getMessage();

            continue;
        }
    }

    $touched[$idProduct] = true;
}

foreach ($toRemove as $idProduct => $words) {
    foreach ($words as $tags) {
        foreach ($tags as $idTag) {
            $db->delete('product_tag', 'id_product = ' . (int) $idProduct . ' AND id_tag = ' . (int) $idTag);
        }
    }

    $touched[$idProduct] = true;
}

/* les tags orphelins : seulement quand on ne travaille pas par tranches,
   sinon on supprime un tag qu'une tranche suivante allait réutiliser. */
if ($batch === 0) {
$orphans = (int) $db->getValue(
    "SELECT COUNT(*) FROM `{$P}tag` t
      WHERE NOT EXISTS (SELECT 1 FROM `{$P}product_tag` pt WHERE pt.id_tag = t.id_tag)");
$db->execute(
    "DELETE t FROM `{$P}tag` t
      WHERE NOT EXISTS (SELECT 1 FROM `{$P}product_tag` pt WHERE pt.id_tag = t.id_tag)");

    printf("orphelins supprimés : %d tag(s)\n", $orphans);
}

printf("\nÉCRIT : %d produit(s) touchés\n", count($touched));

if ($échecs !== []) {
    printf("ÉCHECS : %d\n", count($échecs));

    foreach (array_slice($échecs, 0, 5) as $échec) {
        echo "  ", $échec, "\n";
    }
}

/* ── 5 · R10 — réindexer les touchés, eux seuls ────────────────────────── */
foreach (array_keys($touched) as $idProduct) {
    Search::indexation(false, (int) $idProduct);
}

printf("réindexés : %d produit(s)\n", count($touched));

/* le registre grandit de ce qui vient d'être écrit, jamais de ce qu'on lit */
$avant = count($registre);

foreach ($toAdd as $parLangue) {
    foreach ($parLangue as $words) {
        foreach ($words as $word) {
            $registre[$norm($word)] = $norm($word);
        }
    }
}

ksort($registre);
file_put_contents($registrePath, json_encode(array_values($registre), JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));
printf("registre : %d mot(s) (+%d)\n", count($registre), count($registre) - $avant);

/* ── 6 · relu depuis la base ───────────────────────────────────────────── */
printf("\nRELECTURE\n  product_tag : %d liaison(s) sur %d produit(s)\n  tags : %d\n",
    (int) $db->getValue("SELECT COUNT(*) FROM `{$P}product_tag`"),
    (int) $db->getValue("SELECT COUNT(DISTINCT id_product) FROM `{$P}product_tag`"),
    (int) $db->getValue("SELECT COUNT(*) FROM `{$P}tag`"));
