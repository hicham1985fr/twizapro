<?php
/**
 * TWIZA Solidarity — 1.70.0 → 1.71.0 (the back office speaks Arabic and
 * French — the audit of 2026-10-02).
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  NO SCHEMA CHANGE. ONE TAB NAME.                                        │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * The owner, 2026-10-02: « ابدأ بترجمة الواجهة العربية للإدارة ». The role
 * list names the reseller role « بائع جامع » / « Revendeur collecteur »
 * (PartnerKind, from Profils Twiza.xlsx), but the selling-links tab, created
 * at 1.63.0, still read « روابط بيع معيدي البيع » / « Liens de vente des
 * revendeurs ». The catalogues changed in the same release; a tab NAME lives in
 * `tab_lang` and `installOne()` leaves an existing one alone, so this renames
 * that one tab to what `labelsByTab()` holds today. The class name
 * (AdminTsSellerLinks) stays: permissions hang on it.
 *
 * IDEMPOTENT: a second run finds the name already right and writes nothing.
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
function upgrade_module_1_71_0($module): bool
{
    $moduleVersion = '1.71.0';
    $logger = new Logger();

    try {
        $tabs = new TabInstaller($module->name);
        $changed = $tabs->renameToCurrentLabels([
            TabInstaller::SELLER_LINKS_TAB_CLASS,
        ]);

        if ($tabs->getErrors() !== []) {
            foreach ($tabs->getErrors() as $error) {
                $module->addUpgradeError('twizasolidarity 1.71.0: ' . $error);
            }

            return false;
        }
    } catch (\Throwable $e) {
        $module->addUpgradeError('twizasolidarity 1.71.0: renaming threw ' . $e->getMessage());
        $logger->error('twizasolidarity 1.71.0: renaming threw ' . $e->getMessage());

        return false;
    }

    $logger->info('twizasolidarity 1.71.0: ' . ($changed === []
        ? 'the selling-links tab already carried its name.'
        : 'renamed ' . implode(', ', $changed) . ' — the reseller role is « بائع جامع ».'));

    Configuration::updateValue('TS_MODULE_VERSION', $moduleVersion);

    return true;
}
