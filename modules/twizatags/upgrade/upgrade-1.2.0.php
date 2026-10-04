<?php
/**
 * TWIZA Tags — 1.1.0 → 1.2.0 (ADR-328 §6: a merged category answers 301).
 *
 * Registers `actionDispatcher`. No row is written: which category merged
 * into which collection is set by bin/gift-design.php, on the owner's
 * decision. IDEMPOTENT.
 *
 * @license Proprietary
 */

if (!defined('_PS_VERSION_')) {
    exit;
}

/**
 * @param Module $module
 */
function upgrade_module_1_2_0($module): bool
{
    if ($module->isRegisteredInHook('actionDispatcher')) {
        return true;
    }

    if (!$module->registerHook('actionDispatcher')) {
        $module->addUpgradeError('twizatags 1.2.0: actionDispatcher could not be registered.');

        return false;
    }

    return true;
}
