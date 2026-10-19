<?php
/**
 * TWIZA Solidarity — 1.76.0 → 1.77.0 (the fair allocator's two ports, ADR-343).
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  NO SCHEMA CHANGE. NO ROW MOVES. NO SETTING CHANGES.                    │
 * │                                                                         │
 * │  The allocator stops reading the partner core's tables and asks         │
 * │  through actionTwizaAllocationInputs; the core stops reading the        │
 * │  allocator's tables and asks through actionTwizaAllocationEvidence.     │
 * │  Both are answered by this module until the allocator leaves for        │
 * │  twizaallocation. The observation mode stays as it is, and the          │
 * │  operational allocator stays off.                                       │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * IDEMPOTENT: a second run finds both hooks registered and changes nothing.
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
function upgrade_module_1_77_0($module): bool
{
    $moduleVersion = '1.77.0';
    $logger = new Logger();
    $done = [];

    try {
        foreach (['actionTwizaAllocationInputs', 'actionTwizaAllocationEvidence'] as $hook) {
            if ($module->isRegisteredInHook($hook)) {
                continue;
            }

            if (!$module->registerHook($hook)) {
                $module->addUpgradeError('twizasolidarity 1.77.0: the hook ' . $hook . ' could not be registered.');

                return false;
            }

            $done[] = $hook . ' registered';
        }
    } catch (\Throwable $e) {
        $module->addUpgradeError('twizasolidarity 1.77.0: ' . $e->getMessage());
        $logger->error('twizasolidarity 1.77.0: ' . $e->getMessage());

        return false;
    }

    $logger->info('twizasolidarity 1.77.0: ' . ($done === [] ? 'both allocator ports were already registered.' : implode('; ', $done) . '.'));
    Configuration::updateValue('TS_MODULE_VERSION', $moduleVersion);

    return true;
}
