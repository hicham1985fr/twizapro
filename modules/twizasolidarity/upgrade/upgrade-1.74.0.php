<?php
/**
 * TWIZA Solidarity — 1.73.0 → 1.74.0 (the geography leaves for twizauniverse, ADR-331).
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  NO SCHEMA CHANGE HERE. NO ROW MOVES.                                   │
 * │                                                                         │
 * │  The eight ts_geo_* tables keep their names and data; twizauniverse    │
 * │  owns them now and adds the locality level. This module still READS   │
 * │  them — partners, sales points, the kiosk, the allocator's proximity — │
 * │  and writes them only through twizauniverse.                           │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * In this order, because each step leans on the one before:
 *   1. twizauniverse is installed (and enabled) when it is not — its screen
 *      inherits the access rights of AdminTsGeography, which must still exist;
 *   2. the old screen, AdminTsGeography, is deleted.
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
function upgrade_module_1_74_0($module): bool
{
    $moduleVersion = '1.74.0';
    $logger = new Logger();
    $done = [];

    try {
        /* 1 — twizauniverse, installed and on. */
        $universe = Module::getInstanceByName('twizauniverse');

        if (!$universe) {
            $module->addUpgradeError('twizasolidarity 1.74.0: modules/twizauniverse is not on disk.');

            return false;
        }

        if (!Module::isInstalled('twizauniverse')) {
            if (!$universe->install()) {
                $module->addUpgradeError('twizasolidarity 1.74.0: twizauniverse could not be installed: '
                    . implode(' ', (array) $universe->getErrors()));

                return false;
            }

            $done[] = 'twizauniverse installed';
        } elseif (!Module::isEnabled('twizauniverse')) {
            $universe->enable();
            $done[] = 'twizauniverse enabled';
        }

        /* 2 — the old screen, now that the new one holds its rights. */
        $idOld = (int) Tab::getIdFromClassName(TabInstaller::GEOGRAPHY_TAB_CLASS);

        if ($idOld > 0) {
            if ((int) Tab::getIdFromClassName('AdminTwizaGeography') < 1) {
                $module->addUpgradeError('twizasolidarity 1.74.0: AdminTwizaGeography is missing, so AdminTsGeography is kept.');

                return false;
            }

            (new Tab($idOld))->delete();
            $done[] = 'AdminTsGeography deleted';
        }
    } catch (\Throwable $e) {
        $module->addUpgradeError('twizasolidarity 1.74.0: ' . $e->getMessage());
        $logger->error('twizasolidarity 1.74.0: ' . $e->getMessage());

        return false;
    }

    $logger->info('twizasolidarity 1.74.0: ' . ($done === [] ? 'the geography was already twizauniverse\'s.' : implode('; ', $done) . '.'));

    Configuration::updateValue('TS_MODULE_VERSION', $moduleVersion);

    return true;
}
