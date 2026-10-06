<?php
/**
 * TWIZA Solidarity — 1.74.0 → 1.75.0 (twizauniverse asks; it no longer reads).
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  NO SCHEMA CHANGE. NO ROW MOVES.                                        │
 * │                                                                         │
 * │  twizauniverse read ts_cooperative, ts_cooperative_product_offer and   │
 * │  ts_sales_point to run its membership rule, draw its place pages and   │
 * │  guard a place's deletion. It asks now, through the hook               │
 * │  actionTwizaUniversePartners, and this module answers with             │
 * │  PartnerUniverseProvider — the same rules, applied by their owner.     │
 * │                                                                         │
 * │  twizacontent loaded PublicFiguresService out of this module's files.  │
 * │  It asks too now, through actionTwizaPublicFigures.                     │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * In this order, because each step leans on the one before:
 *   1. each hook exists (twizauniverse 1.8.0 and twizacontent 1.5.0 create
 *      them; created here when those upgrades have not run yet);
 *   2. this module is registered on both.
 *
 * IDEMPOTENT: a second run finds every step done and changes nothing.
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
function upgrade_module_1_75_0($module): bool
{
    $moduleVersion = '1.75.0';
    /* hook => [the module that asks, the method that creates it] */
    $hooks = [
        'actionTwizaUniversePartners' => ['twizauniverse', 'installPartnersHook'],
        'actionTwizaPublicFigures' => ['twizacontent', 'installFiguresHook'],
    ];
    $logger = new Logger();
    $done = [];

    try {
        foreach ($hooks as $hookName => [$asker, $creator]) {
            /* 1 — the hook. */
            if ((int) Hook::getIdByName($hookName) < 1) {
                $owner = Module::getInstanceByName($asker);

                if (!$owner || !method_exists($owner, $creator) || !$owner->{$creator}()) {
                    $module->addUpgradeError('twizasolidarity 1.75.0: ' . $asker . ' is needed to create ' . $hookName . '.');

                    return false;
                }

                $done[] = $hookName . ' created';
            }

            /* 2 — this module answers it. */
            if (!$module->isRegisteredInHook($hookName)) {
                if (!$module->registerHook($hookName)) {
                    $module->addUpgradeError('twizasolidarity 1.75.0: could not register on ' . $hookName . '.');

                    return false;
                }

                $done[] = 'registered on ' . $hookName;
            }
        }
    } catch (\Throwable $e) {
        $module->addUpgradeError('twizasolidarity 1.75.0: ' . $e->getMessage());
        $logger->error('twizasolidarity 1.75.0: ' . $e->getMessage());

        return false;
    }

    $logger->info('twizasolidarity 1.75.0: ' . ($done === [] ? 'both modules already asked this one.' : implode('; ', $done) . '.'));
    Configuration::updateValue('TS_MODULE_VERSION', $moduleVersion);

    return true;
}
