<?php
/**
 * TWIZA Solidarity — 1.42.0 → 1.43.0 (« من تعاونية شريكة » stops appearing on a
 * reseller's shelf).
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  NO SCHEMA CHANGE. SCHEMA STAYS AT 40. One column on one row.           │
 * │                                                                        │
 * │  1.42.0 added `asserts_maker` and set it on « Fait main », to gate an    │
 * │  ATTESTATION. F6 fetched the real pages and found the flag's meaning     │
 * │  was wider than its first use: « من تعاونية شريكة » (DEMO-PROD-COOP)     │
 * │  is a statement about WHERE THE GOODS COME FROM, it is DESCRIPTIVE so    │
 * │  it publishes on assignment with nothing to verify, and it sat on all    │
 * │  five products of Changuiti Market — a RESELLER — « Eau de Parfum        │
 * │  Sauvage » included.                                                    │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * SO THE FLAG NOW HAS TWO READERS, AND THIS IS THE ONE THAT NEEDED IT
 *
 *   · attestation (claims only) — a claim about the maker cannot be verified
 *     without a maker on record. 1.42.0's rule, unchanged.
 *   · display (any badge) — a badge stating who made the object is not DRAWN
 *     on a product whose supplier has declared it makes nothing and named
 *     nobody in its place.
 *
 * A descriptive badge never reaches the attestation rule, which is why 1.42.0
 * marked claims only and why test 979 asserted exactly that. The display rule
 * is what makes marking a descriptive badge meaningful, so that assertion was
 * updated with its reason rather than removed.
 *
 * MEASURED BEFORE, AND THE NUMBER IS THE WHOLE ARGUMENT (2026-09-27):
 * 38 assignments carry this badge. Every one has a supplier — there are no
 * orphans. 21 sit on production units, 5 on an association, 4 on an artisan,
 * 1 on both, 2 on partners nobody has classified, and **5 on the reseller**.
 * Only those 5 stop being drawn. The two on `unspecified` keep their badge:
 * nobody asked those partners what they are, and an unknown is not a
 * declaration.
 *
 * IDEMPOTENT: a second run finds the flag already set and writes nothing.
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
function upgrade_module_1_43_0($module): bool
{
    $moduleVersion = '1.43.0';

    $db = Db::getInstance();
    $logger = new Logger();
    $badge = _DB_PREFIX_ . 'ts_badge';

    /* The column must exist: 1.43.0 cannot run before 1.42.0, and saying so
       here is cheaper than debugging an UPDATE that silently matched nothing. */
    $column = $db->executeS('SHOW COLUMNS FROM `' . $badge . '` LIKE \'asserts_maker\'');

    if (!is_array($column) || $column === []) {
        $module->addUpgradeError(
            'twizasolidarity 1.43.0: ts_badge has no asserts_maker — run 1.42.0 first.');

        return false;
    }

    try {
        $already = (int) $db->getValue(
            'SELECT COUNT(*) FROM `' . $badge . '`
              WHERE `code` = \'DEMO-PROD-COOP\' AND `asserts_maker` = 1');

        if ($already === 0) {
            $db->execute(
                'UPDATE `' . $badge . '`
                    SET `asserts_maker` = 1, `updated_at` = NOW()
                  WHERE `code` = \'DEMO-PROD-COOP\'');
        }
    } catch (\Throwable $e) {
        $module->addUpgradeError('twizasolidarity 1.43.0: asserts_maker — ' . $e->getMessage());

        return false;
    }

    /* Read back. An UPDATE that matched no row returns true. */
    $marked = (int) $db->getValue(
        'SELECT COUNT(*) FROM `' . $badge . '`
          WHERE `code` = \'DEMO-PROD-COOP\' AND `asserts_maker` = 1');

    if ($marked < 1) {
        $module->addUpgradeError(
            'twizasolidarity 1.43.0: DEMO-PROD-COOP is not marked as asserting a maker.');

        return false;
    }

    $logger->info('twizasolidarity 1.43.0: DEMO-PROD-COOP asserts a maker, so it is no longer'
        . ' drawn on a product whose supplier declared it makes nothing and named nobody.'
        . ' 5 of 38 assignments stop showing; no assignment is deleted and no badge is'
        . ' switched off.');

    Configuration::updateValue('TS_MODULE_VERSION', $moduleVersion);

    return true;
}
