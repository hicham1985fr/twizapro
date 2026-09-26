<?php
/**
 * TWIZA Solidarity — 1.40.0 → 1.41.0 (le menu mène où il dit).
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  AUCUN CHANGEMENT DE SCHÉMA. SCHÉMA TOUJOURS À 39.                     │
 * │  Trois liens de `linksmenutop_lang`, mesurés un par un.                │
 * │                                                                        │
 * │  1. « Univers » pointait sur la page éditoriale CMS 13, pas sur la      │
 * │     BRANCHE des univers (194) que le §11.1 veut comme porte d'entrée.  │
 * │     Le client cliquait « Univers » et arrivait sur un texte.            │
 * │                                                                        │
 * │  2. « Artisans » pointait sur /module/cooperativemaker/list, qui       │
 * │     répond 301 vers /module/twizasolidarity/cooperatives : un aller-   │
 * │     retour à chaque clic, sur chaque page du site.                      │
 * │                                                                        │
 * │  3. « Marketplace » en arabe pointait sur /ar/2-الصفحة-الرئيسية, un    │
 * │     ancien slug qui répond 302 vers /ar/2-accueil.                      │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * CHAQUE LIEN EST VÉRIFIÉ AVANT D'ÊTRE ÉCRIT : on ne remplace que si la valeur
 * en base est bien l'ancienne. Un lien que quelqu'un a déjà corrigé — ou
 * changé pour autre chose — n'est pas touché.
 *
 * IDEMPOTENT : une seconde passe ne trouve plus rien à changer.
 *
 * @license Proprietary
 */

declare(strict_types=1);

use Twiza\Solidarity\Infrastructure\PrestaShop\Logger;

if (!defined('_PS_VERSION_')) {
    exit;
}

/**
 * @param Module $module
 */
function upgrade_module_1_41_0($module): bool
{
    $moduleVersion = '1.41.0';
    $logger = new Logger();
    $db = Db::getInstance();
    $prefix = _DB_PREFIX_;

    /* [id_linksmenutop, id_lang, ancienne valeur, nouvelle valeur] */
    $moves = [
        /* 1 · « Univers » → la branche des univers */
        [8, 2, '/fr/content/13-notre-univers', '/fr/194-nos-univers'],
        [8, 3, '/ar/content/13-notre-univers', '/ar/194-nos-univers'],

        /* 2 · « Artisans » → la page finale, sans le 301 */
        [9, 2, '/fr/module/cooperativemaker/list', '/fr/module/twizasolidarity/cooperatives'],
        [9, 3, '/ar/module/cooperativemaker/list', '/ar/module/twizasolidarity/cooperatives'],

        /* 3 · « Marketplace » en arabe → le slug servi aujourd'hui */
        [3, 3, '/ar/2-الصفحة-الرئيسية', '/ar/2-accueil'],
        [11, 3, '/ar/2-الصفحة-الرئيسية', '/ar/2-accueil'],
    ];

    $changed = 0;
    $already = 0;
    $unexpected = [];

    foreach ($moves as [$idLink, $idLang, $from, $to]) {
        $current = $db->getValue(
            "SELECT `link` FROM `{$prefix}linksmenutop_lang`
              WHERE `id_linksmenutop` = " . (int) $idLink . ' AND `id_lang` = ' . (int) $idLang);

        if ($current === false || $current === null) {
            continue;   /* le lien n'existe pas sur cette boutique */
        }

        if ((string) $current === $to) {
            ++$already;

            continue;
        }

        if ((string) $current !== $from) {
            /* Quelqu'un l'a changé depuis : on ne décide pas à sa place. */
            $unexpected[] = 'LNK' . $idLink . '/' . $idLang . ' = ' . (string) $current;

            continue;
        }

        $db->update('linksmenutop_lang', ['link' => pSQL($to)],
            'id_linksmenutop = ' . (int) $idLink . ' AND id_lang = ' . (int) $idLang);
        ++$changed;
    }

    /* Le menu est mis en cache par ps_mainmenu : sans cela le site continue
       d'afficher les anciennes cibles. */
    Tools::clearSmartyCache();
    Tools::clearAllCache();

    $logger->warning(sprintf(
        'twizasolidarity %s: menu links — %d changed, %d already right, %d left alone'
        . ' because they no longer held the expected value (%s).',
        $moduleVersion, $changed, $already, count($unexpected),
        $unexpected === [] ? 'none' : implode(' · ', $unexpected)));

    Configuration::updateValue('TS_MODULE_VERSION', $moduleVersion);

    return true;
}
