<?php
/**
 * TWIZA Solidarity — 1.45.0 → 1.46.0 (a شارة is not a وسم).
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  NO SCHEMA CHANGE. ONE TAB NAME.                                        │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * The owner, 2026-09-27: « أوسمة » names the TAGS a visitor browses and
 * filters by — « هدايا », shown on the home page, a rayon, a commercial family
 * or a univers. The pills this module draws on a product (« مطرّز », « من
 * الجلد ») are not that, and calling both « أوسمة » would make the tag screen
 * and the badge screen the same word in the Arabic back office.
 *
 * So the pills are « شارات » in Arabic. French keeps « Vignettes »/« badge »,
 * which never collided. The catalogues changed in the same release; the one
 * thing a catalogue cannot reach is the tab NAME, stored in `tab_lang` when the
 * tab was created and left alone by `installOne()` ever since.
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
function upgrade_module_1_46_0($module): bool
{
    $moduleVersion = '1.46.0';
    $logger = new Logger();

    try {
        $tabs = new TabInstaller($module->name);
        $changed = $tabs->renameToCurrentLabels([TabInstaller::BADGES_TAB_CLASS]);

        if ($tabs->getErrors() !== []) {
            foreach ($tabs->getErrors() as $error) {
                $module->addUpgradeError('twizasolidarity 1.46.0: ' . $error);
            }

            return false;
        }
    } catch (\Throwable $e) {
        $module->addUpgradeError('twizasolidarity 1.46.0: renaming threw ' . $e->getMessage());
        $logger->error('twizasolidarity 1.46.0: renaming threw ' . $e->getMessage());

        return false;
    }

    $logger->info('twizasolidarity 1.46.0: ' . ($changed === []
        ? 'the badges tab already carried its name.'
        : 'the badges tab is « شارات المنتجات » — « أوسمة » now means tags.'));

    Configuration::updateValue('TS_MODULE_VERSION', $moduleVersion);

    return true;
}
