<?php
/**
 * TWIZA Solidarity — 1.46.0 → 1.47.0 (a supplier is a partner).
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  NO SCHEMA CHANGE. FIVE TAB NAMES.                                      │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * The owner, 2026-09-27: « coopérative » no longer names who TWIZA works
 * with. Profils Twiza.xlsx defines PARTNERS in seven roles — artisan
 * producteur, unité de production, référenceur, agrégateur, revendeur
 * collecteur, vendeur exposant, exploitant — and a production unit whose legal
 * form is a cooperative says so in its own registered name, not in TWIZA's
 * menu.
 *
 * The catalogues changed in the same release. What a catalogue cannot reach
 * is a tab NAME, stored in `tab_lang` when the tab was created and left alone
 * by `installOne()` since — so this renames the five that said coopératives:
 * the group, the directory, offers, settlements and accounts. The CLASS names
 * (AdminTsCooperatives…) stay: they are addresses, and permissions hang on them.
 *
 * IDEMPOTENT: a second run finds the names already right and writes nothing.
 *
 * @license Proprietary
 */

declare(strict_types=1);

use Twiza\Solidarity\Infrastructure\Installation\TabInstaller;
use Twiza\Solidarity\Infrastructure\PrestaShop\Logger;

if (!defined('_PS_VERSION_')) {
    exit;
}

/**
 * @param Module $module
 */
function upgrade_module_1_47_0($module): bool
{
    $moduleVersion = '1.47.0';
    $logger = new Logger();

    try {
        $tabs = new TabInstaller($module->name);
        $changed = $tabs->renameToCurrentLabels([
            TabInstaller::PARTNERS_GROUP_CLASS,
            TabInstaller::COOPERATIVES_TAB_CLASS,
            TabInstaller::OFFERS_TAB_CLASS,
            TabInstaller::SETTLEMENTS_TAB_CLASS,
            TabInstaller::COOPERATIVE_USERS_TAB_CLASS,
        ]);

        if ($tabs->getErrors() !== []) {
            foreach ($tabs->getErrors() as $error) {
                $module->addUpgradeError('twizasolidarity 1.47.0: ' . $error);
            }

            return false;
        }
    } catch (\Throwable $e) {
        $module->addUpgradeError('twizasolidarity 1.47.0: renaming threw ' . $e->getMessage());
        $logger->error('twizasolidarity 1.47.0: renaming threw ' . $e->getMessage());

        return false;
    }

    $logger->info('twizasolidarity 1.47.0: ' . ($changed === []
        ? 'the partner tabs already carried their names.'
        : 'renamed ' . implode(', ', $changed) . ' — a supplier is a partner.'));

    Configuration::updateValue('TS_MODULE_VERSION', $moduleVersion);

    return true;
}
