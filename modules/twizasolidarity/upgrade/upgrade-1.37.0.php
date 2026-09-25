<?php
/**
 * TWIZA Solidarity — 1.36.0 → 1.37.0 (badges reach the storefront).
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  ONE HOOK, NO SCHEMA CHANGE, NO DATA.                                  │
 * │                                                                        │
 * │  `actionProductSearchProviderRunQueryAfter` is a PREFETCH. It fires    │
 * │  with a whole result set before any product is presented, so one       │
 * │  query answers a page of badges instead of one per card.               │
 * │                                                                        │
 * │  IT IS AN OPTIMISATION AND NEVER A REQUIREMENT. If this registration   │
 * │  fails, or a surface never reaches the hook, every badge still shows   │
 * │  exactly as it should — one query at a time. Nothing a customer sees   │
 * │  depends on it, which is why this upgrade warns rather than refusing   │
 * │  when the hook cannot be registered.                                   │
 * └────────────────────────────────────────────────────────────────────────┘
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
function upgrade_module_1_37_0($module): bool
{
    $moduleVersion = '1.37.0';
    $hook = 'actionProductSearchProviderRunQueryAfter';
    $logger = new Logger();

    try {
        if (!$module->isRegisteredInHook($hook) && !$module->registerHook($hook)) {
            /* Not a failure of the upgrade. The storefront reads badges one
               product at a time without it, and reads exactly the same ones. */
            $logger->error('twizasolidarity 1.37.0: ' . $hook . ' could not be registered;'
                . ' badges will be read one product at a time.');
        }
    } catch (\Throwable $e) {
        $logger->error('twizasolidarity 1.37.0: ' . $hook . ' threw ' . $e->getMessage());
    }

    /* ── VERIFIED BY LOOKING, and reported either way ── */
    $registered = $module->isRegisteredInHook($hook);

    $logger->info('twizasolidarity 1.37.0: badges render on the product card, the'
        . ' product page, the category header and the cooperative page. Nothing is'
        . ' inherited: a product shows its own badges and no others. Prefetch hook '
        . ($registered ? 'registered.' : 'NOT registered — one query per product.'));

    Configuration::updateValue('TS_MODULE_VERSION', $moduleVersion);

    return true;
}
