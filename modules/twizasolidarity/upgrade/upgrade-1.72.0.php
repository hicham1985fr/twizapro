<?php
/**
 * TWIZA Solidarity — 1.71.0 → 1.72.0 (badges leave for twizabadges, ADR-327).
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  NO SCHEMA CHANGE. NO ROW MOVES.                                        │
 * │                                                                         │
 * │  The four badge tables keep their names and their data; twizabadges    │
 * │  reads and writes them now. What moves is the code, the screen and the │
 * │  storefront hooks.                                                     │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * In this order, because each step leans on the one before:
 *   1. twizabadges is installed (and enabled) when it is not — its screen
 *      inherits the access rights of AdminTsBadges, which must still exist;
 *   2. this module answers `actionTwizaBadgesProviders` (a partner is ours);
 *   3. it stops priming badges on listings (twizabadges does it now);
 *   4. the old screen, AdminTsBadges, is deleted.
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
function upgrade_module_1_72_0($module): bool
{
    $moduleVersion = '1.72.0';
    $logger = new Logger();
    $done = [];

    try {
        /* 1 — twizabadges, installed and on. */
        $badges = Module::getInstanceByName('twizabadges');

        if (!$badges) {
            $module->addUpgradeError('twizasolidarity 1.72.0: modules/twizabadges is not on disk.');

            return false;
        }

        if (!Module::isInstalled('twizabadges')) {
            if (!$badges->install()) {
                $module->addUpgradeError('twizasolidarity 1.72.0: twizabadges could not be installed: '
                    . implode(' ', (array) $badges->getErrors()));

                return false;
            }

            $done[] = 'twizabadges installed';
        } elseif (!Module::isEnabled('twizabadges')) {
            $badges->enable();
            $done[] = 'twizabadges enabled';
        }

        /* 2 — a partner is ours: answer for it. */
        if (!$module->isRegisteredInHook('actionTwizaBadgesProviders')) {
            if (!$module->registerHook('actionTwizaBadgesProviders')) {
                $module->addUpgradeError('twizasolidarity 1.72.0: actionTwizaBadgesProviders could not be registered.');

                return false;
            }

            $done[] = 'provider hook registered';
        }

        /* 3 — listings are primed by twizabadges now. */
        if ($module->isRegisteredInHook('actionProductSearchProviderRunQueryAfter')) {
            $module->unregisterHook('actionProductSearchProviderRunQueryAfter');
            $done[] = 'listing priming handed over';
        }

        /* 4 — the old screen, now that the new one holds its rights. */
        $idOld = (int) Tab::getIdFromClassName(TabInstaller::BADGES_TAB_CLASS);

        if ($idOld > 0) {
            if ((int) Tab::getIdFromClassName('AdminTwizaBadges') < 1) {
                $module->addUpgradeError('twizasolidarity 1.72.0: AdminTwizaBadges is missing, so AdminTsBadges is kept.');

                return false;
            }

            (new Tab($idOld))->delete();
            $done[] = 'AdminTsBadges deleted';
        }
    } catch (\Throwable $e) {
        $module->addUpgradeError('twizasolidarity 1.72.0: ' . $e->getMessage());
        $logger->error('twizasolidarity 1.72.0: ' . $e->getMessage());

        return false;
    }

    $logger->info('twizasolidarity 1.72.0: ' . ($done === [] ? 'badges were already twizabadges\'.' : implode('; ', $done) . '.'));

    Configuration::updateValue('TS_MODULE_VERSION', $moduleVersion);

    return true;
}
