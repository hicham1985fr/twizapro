<?php
/**
 * TWIZA Solidarity — 1.75.0 → 1.76.0 (the keywords leave for twizakeywords).
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  NO SCHEMA CHANGE. NO ROW MOVES.                                        │
 * │                                                                         │
 * │  ts_taxonomy_word and ts_taxonomy_exclusion keep their names and their │
 * │  rows; twizakeywords reads and writes them now, beside its own sources │
 * │  table and the engine that used to be bin/taxonomy/inherit.php.        │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * In this order, because each step leans on the one before:
 *   1. twizakeywords is installed (and enabled) when it is not — its screen
 *      inherits the access rights of AdminTsTaxonomy, which must still exist;
 *   2. the old screen, AdminTsTaxonomy, is deleted.
 *
 * IDEMPOTENT: a second run finds every step done and changes nothing.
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
function upgrade_module_1_76_0($module): bool
{
    $moduleVersion = '1.76.0';
    $logger = new Logger();
    $done = [];

    try {
        /* 1 — twizakeywords, installed and on. */
        $keywords = Module::getInstanceByName('twizakeywords');

        if (!$keywords) {
            $module->addUpgradeError('twizasolidarity 1.76.0: modules/twizakeywords is not on disk.');

            return false;
        }

        if (!Module::isInstalled('twizakeywords')) {
            if (!$keywords->install()) {
                $module->addUpgradeError('twizasolidarity 1.76.0: twizakeywords could not be installed: '
                    . implode(' ', (array) $keywords->getErrors()));

                return false;
            }

            $done[] = 'twizakeywords installed';
        } elseif (!Module::isEnabled('twizakeywords')) {
            $keywords->enable();
            $done[] = 'twizakeywords enabled';
        }

        /* 2 — the old screen, now that the new one holds its rights. */
        $idOld = (int) Tab::getIdFromClassName(TabInstaller::TAXONOMY_TAB_CLASS);

        if ($idOld > 0) {
            if ((int) Tab::getIdFromClassName('AdminTwizaKeywords') < 1) {
                $module->addUpgradeError('twizasolidarity 1.76.0: AdminTwizaKeywords is missing, so AdminTsTaxonomy is kept.');

                return false;
            }

            (new Tab($idOld))->delete();
            $done[] = 'AdminTsTaxonomy deleted';
        }
    } catch (\Throwable $e) {
        $module->addUpgradeError('twizasolidarity 1.76.0: ' . $e->getMessage());
        $logger->error('twizasolidarity 1.76.0: ' . $e->getMessage());

        return false;
    }

    $logger->info('twizasolidarity 1.76.0: ' . ($done === [] ? 'the keywords were already twizakeywords\'.' : implode('; ', $done) . '.'));
    Configuration::updateValue('TS_MODULE_VERSION', $moduleVersion);

    return true;
}
