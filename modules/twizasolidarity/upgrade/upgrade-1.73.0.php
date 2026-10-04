<?php
/**
 * TWIZA Solidarity — 1.72.0 → 1.73.0 (main tags leave for twizatags, ADR-328).
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  NO SCHEMA CHANGE. NO ROW MOVES.                                        │
 * │                                                                         │
 * │  `ts_tag_placement` keeps its name and data; twizatags reads and       │
 * │  writes it now. The three inheritance tables stay here as history      │
 * │  (frozen by ADR-328 step 1). What moves is the code, the screen, the   │
 * │  storefront strips and the shelf sync on a product's save.             │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * In this order, because each step leans on the one before:
 *   1. twizatags is installed (and enabled) when it is not — its screen
 *      inherits the access rights of AdminTsTags, which must still exist;
 *   2. this module stops answering a product's save (twizatags does);
 *   3. the old screen, AdminTsTags, is deleted.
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
function upgrade_module_1_73_0($module): bool
{
    $moduleVersion = '1.73.0';
    $logger = new Logger();
    $done = [];

    try {
        /* 1 — twizatags, installed and on. */
        $tags = Module::getInstanceByName('twizatags');

        if (!$tags) {
            $module->addUpgradeError('twizasolidarity 1.73.0: modules/twizatags is not on disk.');

            return false;
        }

        if (!Module::isInstalled('twizatags')) {
            if (!$tags->install()) {
                $module->addUpgradeError('twizasolidarity 1.73.0: twizatags could not be installed: '
                    . implode(' ', (array) $tags->getErrors()));

                return false;
            }

            $done[] = 'twizatags installed';
        } elseif (!Module::isEnabled('twizatags')) {
            $tags->enable();
            $done[] = 'twizatags enabled';
        }

        /* 2 — a product's save is twizatags' (its shelves). */
        foreach (['actionAfterUpdateProductFormHandler', 'actionAdminProductsControllerSaveAfter'] as $hook) {
            if ($module->isRegisteredInHook($hook)) {
                $module->unregisterHook($hook);
                $done[] = $hook . ' handed over';
            }
        }

        /* 3 — the old screen, now that the new one holds its rights. */
        $idOld = (int) Tab::getIdFromClassName(TabInstaller::TAGS_TAB_CLASS);

        if ($idOld > 0) {
            if ((int) Tab::getIdFromClassName('AdminTwizaTags') < 1) {
                $module->addUpgradeError('twizasolidarity 1.73.0: AdminTwizaTags is missing, so AdminTsTags is kept.');

                return false;
            }

            (new Tab($idOld))->delete();
            $done[] = 'AdminTsTags deleted';
        }
    } catch (\Throwable $e) {
        $module->addUpgradeError('twizasolidarity 1.73.0: ' . $e->getMessage());
        $logger->error('twizasolidarity 1.73.0: ' . $e->getMessage());

        return false;
    }

    $logger->info('twizasolidarity 1.73.0: ' . ($done === [] ? 'main tags were already twizatags\'.' : implode('; ', $done) . '.'));

    Configuration::updateValue('TS_MODULE_VERSION', $moduleVersion);

    return true;
}
