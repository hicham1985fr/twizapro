<?php
/**
 * TWIZA Solidarity — 1.77.0 → 1.78.0 (the fair allocator leaves for twizaallocation, ADR-343).
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  NO SCHEMA CHANGE. NO ROW MOVES. NO SETTING CHANGES.                    │
 * │                                                                         │
 * │  ts_allocation_opportunity, _candidate, _shadow and _decision keep      │
 * │  their names and their rows; the five TS_ALLOCATION_* settings keep     │
 * │  their values. twizaallocation adopts them (CREATE … IF NOT EXISTS,     │
 * │  a default written only where none is set). The observation keeps its  │
 * │  mode, and the operational allocator stays off.                         │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * In this order, because each step leans on the one before:
 *   1. twizaallocation is installed (and enabled) when it is not — it then
 *      observes every order, BEFORE this module on actionValidateOrder;
 *   2. this module leaves the two hooks it no longer answers:
 *      actionOrderStatusPostUpdate (its only work there was the observation)
 *      and actionTwizaAllocationEvidence (twizaallocation answers it now).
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
function upgrade_module_1_78_0($module): bool
{
    $moduleVersion = '1.78.0';
    $logger = new Logger();
    $done = [];

    try {
        /* 1 — twizaallocation, installed and on. */
        $allocation = Module::getInstanceByName('twizaallocation');

        if (!$allocation) {
            $module->addUpgradeError('twizasolidarity 1.78.0: modules/twizaallocation is not on disk.');

            return false;
        }

        if (!Module::isInstalled('twizaallocation')) {
            if (!$allocation->install()) {
                $module->addUpgradeError('twizasolidarity 1.78.0: twizaallocation could not be installed: '
                    . implode(' ', (array) $allocation->getErrors()));

                return false;
            }

            $done[] = 'twizaallocation installed';
        } elseif (!Module::isEnabled('twizaallocation')) {
            $allocation->enable();
            $done[] = 'twizaallocation enabled';
        }

        if (!$allocation->isRegisteredInHook('actionValidateOrder')) {
            $module->addUpgradeError('twizasolidarity 1.78.0: twizaallocation does not observe actionValidateOrder.');

            return false;
        }

        $allocation->orderHooks();

        /* 2 — the hooks this module no longer answers, now that the other does. */
        foreach (['actionOrderStatusPostUpdate', 'actionTwizaAllocationEvidence'] as $hook) {
            if ($module->isRegisteredInHook($hook)) {
                $module->unregisterHook($hook);
                $done[] = $hook . ' left';
            }
        }
    } catch (\Throwable $e) {
        $module->addUpgradeError('twizasolidarity 1.78.0: ' . $e->getMessage());
        $logger->error('twizasolidarity 1.78.0: ' . $e->getMessage());

        return false;
    }

    $logger->info('twizasolidarity 1.78.0: ' . ($done === [] ? 'the allocator was already twizaallocation\'s.' : implode('; ', $done) . '.'));
    Configuration::updateValue('TS_MODULE_VERSION', $moduleVersion);

    return true;
}
