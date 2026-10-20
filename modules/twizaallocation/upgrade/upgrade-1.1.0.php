<?php
/**
 * TWIZA Allocation — 1.0.0 → 1.1.0 (policies built in the back office, ADR-344 step 1).
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  NEW TABLES, ONE SEED, NO BEHAVIOUR CHANGE.                             │
 * │                                                                         │
 * │  Eight tables for policies, their versions, scopes and activations,    │
 * │  and TWIZA's own factors. SOLIDARITY_V1 is recorded as version 1 of    │
 * │  the default policy — published and active, because it is the policy   │
 * │  in force. The operational allocator still runs the frozen V1 and      │
 * │  stays OFF; no setting changes.                                        │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * IDEMPOTENT: CREATE … IF NOT EXISTS, and a seeded policy is left as it is.
 *
 * @license Proprietary
 */

declare(strict_types=1);

if (!defined('_PS_VERSION_')) {
    exit;
}

/**
 * @param TwizaAllocation $module
 */
function upgrade_module_1_1_0($module): bool
{
    if (!$module->installTables()) {
        $module->addUpgradeError('twizaallocation 1.1.0: ' . implode(' ', (array) $module->getErrors()));

        return false;
    }

    if (!$module->seedDefaultPolicy()) {
        $module->addUpgradeError('twizaallocation 1.1.0: ' . implode(' ', (array) $module->getErrors()));

        return false;
    }

    return true;
}
