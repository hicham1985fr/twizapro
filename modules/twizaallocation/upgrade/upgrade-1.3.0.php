<?php
/**
 * TWIZA Allocation — 1.2.0 → 1.3.0 (the policy editor, ADR-344 step 4).
 *
 * ONE SCREEN, NO SCHEMA CHANGE. « Politiques de répartition » joins the two
 * other screens, with the same rights. Nothing is published or activated
 * here; the allocator still runs the frozen V1 and stays OFF.
 *
 * IDEMPOTENT: the tab is updated in place.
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
function upgrade_module_1_3_0($module): bool
{
    if (!$module->installPoliciesTab()) {
        $module->addUpgradeError('twizaallocation 1.3.0: the policy editor tab could not be installed.');

        return false;
    }

    return true;
}
