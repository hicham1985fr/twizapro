<?php
/**
 * E3 — ÉCRIRE LES TRADUCTIONS APPROUVÉES, et rien d'autre.
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  SEULES LES LIGNES `status=approved` SONT ÉCRITES.                     │
 * │                                                                        │
 * │  `proposed` veut dire « quelqu'un a écrit une proposition » ; seul un  │
 * │  humain la fait passer à `approved`. Le script ne promeut jamais une   │
 * │  ligne lui-même, et `--dry-run` est le DÉFAUT : il faut écrire         │
 * │  `--apply` pour toucher le catalogue.                                  │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * ET IL RÉINDEXE APRÈS. `product_lang` est ce que l'index de recherche lit :
 * changer un nom sans réindexer laisse la recherche répondre sur l'ancien
 * texte. La vague D a appris cette leçon à ses dépens — 20 000 tags écrits
 * n'avaient rendu aucun produit trouvable — et elle vaut ici mot pour mot.
 * `Search::indexation(false)` SANS identifiant ne réindexe rien : on boucle.
 *
 * Usage :
 *   php modules/twizasolidarity/bin/i18n/import-ar.php            (simulation)
 *   php modules/twizasolidarity/bin/i18n/import-ar.php --apply    (écrit)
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
$file = __DIR__ . '/translate-ar.csv';

if (!is_file($file)) {
    exit("translate-ar.csv introuvable — lancer export-ar.php\n");
}

$handle = fopen($file, 'r');
fread($handle, 3);                    /* BOM */
$head = fgetcsv($handle);
$index = array_flip((array) $head);

foreach (['id_product', 'field', 'ar_proposed', 'status'] as $needed) {
    if (!isset($index[$needed])) {
        exit("colonne manquante dans le CSV : $needed\n");
    }
}

/* Les seuls champs que ce script accepte d'écrire. Une colonne `field` qui
   dirait `price` ne doit pas pouvoir devenir une écriture de prix. */
$autorises = ['name' => true, 'description_short' => true, 'description' => true];

$aEcrire = [];
$parStatut = [];
$refus = [];

while (($row = fgetcsv($handle)) !== false) {
    $status = trim((string) ($row[$index['status']] ?? ''));
    $parStatut[$status] = ($parStatut[$status] ?? 0) + 1;

    if ($status !== 'approved') {
        continue;
    }

    $idProduct = (int) ($row[$index['id_product']] ?? 0);
    $field = trim((string) ($row[$index['field']] ?? ''));
    $texte = trim((string) ($row[$index['ar_proposed']] ?? ''));

    if ($idProduct < 1 || !isset($autorises[$field])) {
        $refus[] = "ligne ignorée : produit $idProduct, champ « $field »";

        continue;
    }

    if ($texte === '') {
        $refus[] = "produit $idProduct / $field : approuvé mais vide";

        continue;
    }

    /* Approuver une ligne qui ne contient pas d'arabe serait recopier le
       français une deuxième fois — c'est exactement l'état qu'on répare. */
    if (preg_match('~[\x{0600}-\x{06FF}]~u', $texte) !== 1) {
        $refus[] = "produit $idProduct / $field : approuvé sans un seul caractère arabe";

        continue;
    }

    $aEcrire[] = ['id' => $idProduct, 'field' => $field, 'text' => $texte];
}

fclose($handle);

echo "état du fichier :\n";

foreach ($parStatut as $status => $n) {
    printf("  %-12s %d ligne(s)\n", $status === '' ? '(vide)' : $status, $n);
}

printf("\n%d ligne(s) approuvée(s) et écrivable(s)\n", count($aEcrire));

foreach ($refus as $message) {
    echo "  ⚠ ", $message, "\n";
}

if (!$apply) {
    echo "\nSIMULATION — rien n'est écrit. Ajouter --apply.\n";

    exit;
}

if ($aEcrire === []) {
    echo "\nrien à écrire.\n";

    exit;
}

$touches = [];

foreach ($aEcrire as $ligne) {
    $db->update('product_lang',
        [$ligne['field'] => pSQL($ligne['text'], true)],
        'id_product = ' . (int) $ligne['id'] . ' AND id_lang = 3');
    $touches[$ligne['id']] = true;
}

printf("\nÉCRIT : %d champ(s) sur %d produit(s)\n", count($aEcrire), count($touches));

/* La réindexation, produit par produit — voir l'en-tête. */
foreach (array_keys($touches) as $idProduct) {
    Search::indexation(false, (int) $idProduct);
}

printf("réindexés : %d produit(s)\n", count($touches));

/* Relu depuis la base, jamais supposé. */
$enArabe = 0;

foreach (array_keys($touches) as $idProduct) {
    $nom = (string) $db->getValue(
        "SELECT `name` FROM `{$P}product_lang` WHERE id_product = " . (int) $idProduct . ' AND id_lang = 3');

    if (preg_match('~[\x{0600}-\x{06FF}]~u', $nom) === 1) {
        ++$enArabe;
    }
}

printf("relecture : %d produit(s) portent maintenant un nom arabe\n", $enArabe);
