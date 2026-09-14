<?php
/**
 * TWIZA Solidarity — schema 37 → 38 (a discount is a decision somebody took).
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  OWNER DECISION D-5, 2026-09-14: BY AUTHORIZATION, NO CEILING.         │
 * │  « The responsibility is a name in the ledger rather than a number in  │
 * │  a policy. » This table is that ledger.                                │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * WHY A TABLE AND NOT JUST A PRESTASHOP CART RULE
 *
 * The cart rule is how the ORDER charges less — PrestaShop owns the price, so
 * PrestaShop applies the reduction and `total_discounts` is its arithmetic,
 * not this module's. But a cart rule records no reason and no authorizer: it
 * is a price mechanism, and D-5 is about accountability. So the rule makes the
 * order right and this table says who decided and why.
 *
 * `id_cart_rule` is kept beside them so the two can never be told apart later
 * by guesswork.
 *
 * WHAT IT DOES NOT DO: REACH SETTLEMENT.
 *
 * §4 of POS-CASH-1 worried that a discount threatens settlement's independence
 * from the sale price. It does not, and the reason is structural:
 * `SettlementCalculationService` reads `unit_purchase_price` off the batch
 * snapshot and no settlement path reads an order total, a catalogue price or a
 * cart rule. A counter may sell at a loss without the cooperative being paid
 * one dirham less. That is asserted in the suite, not assumed here.
 *
 * @license Proprietary
 */

declare(strict_types=1);

use Twiza\Solidarity\Infrastructure\Persistence\SchemaVersionRepository;
use Twiza\Solidarity\Infrastructure\PrestaShop\Logger;

if (!defined('_PS_VERSION_')) {
    exit;
}

/**
 * @param Module $module
 */
function upgrade_module_1_30_0($module): bool
{
    $targetSchema = '38';
    $moduleVersion = '1.30.0';

    $db = Db::getInstance();
    $logger = new Logger();

    $discounts = _DB_PREFIX_ . 'ts_pos_discount';

    try {
        $exists = $db->executeS('SHOW TABLES LIKE \'' . pSQL($discounts) . '\'');

        if (!is_array($exists) || $exists === []) {
            $created = $db->execute(
                'CREATE TABLE IF NOT EXISTS `' . $discounts . '` (
                  `id_ts_pos_discount` INT UNSIGNED NOT NULL AUTO_INCREMENT,
                  `id_ts_sales_point` INT UNSIGNED NOT NULL,
                  `id_order` INT UNSIGNED NULL DEFAULT NULL,
                  `id_cart_rule` INT UNSIGNED NULL DEFAULT NULL,
                  `amount` DECIMAL(20,6) NOT NULL,
                  /* The sale BEFORE the reduction, so a reader never has to
                     reconstruct it from an order that already carries the
                     discount. Two figures, no arithmetic to trust. */
                  `sale_before` DECIMAL(20,6) NOT NULL,
                  `reason` VARCHAR(255) NOT NULL,
                  /* THE WHOLE OF D-5. Not nullable: a discount nobody
                     authorized is the one thing this table exists to make
                     impossible. */
                  `authorized_by_employee` INT UNSIGNED NOT NULL,
                  `recorded_by_employee` INT UNSIGNED NOT NULL,
                  `occurred_at` DATETIME NOT NULL,
                  `operation_key` VARCHAR(64) NOT NULL,
                  `created_at` DATETIME NOT NULL,
                  PRIMARY KEY (`id_ts_pos_discount`),
                  UNIQUE KEY `uq_ts_pos_discount_operation` (`operation_key`),
                  KEY `idx_ts_pos_discount_point` (`id_ts_sales_point`),
                  KEY `idx_ts_pos_discount_order` (`id_order`),
                  KEY `idx_ts_pos_discount_authorizer` (`authorized_by_employee`)
                ) ENGINE=' . _MYSQL_ENGINE_ . ' DEFAULT CHARSET=utf8mb4'
            );

            if (!$created) {
                $module->addUpgradeError('twizasolidarity 1.30.0: ts_pos_discount could not be created.');

                return false;
            }
        }
    } catch (\Throwable $e) {
        $module->addUpgradeError('twizasolidarity 1.30.0: ' . $e->getMessage());

        return false;
    }

    /* Verified, not assumed. */
    $present = $db->executeS('SHOW TABLES LIKE \'' . pSQL($discounts) . '\'');

    if (!is_array($present) || $present === []) {
        $module->addUpgradeError('twizasolidarity 1.30.0: ts_pos_discount is absent after creation.');

        return false;
    }

    $logger->info('twizasolidarity 1.30.0: counter discounts are recorded with an authorizer and a reason;'
        . ' no ceiling, by owner decision D-5.');

    $versions = new SchemaVersionRepository();

    if (!$versions->hasVersion($targetSchema)
        && !$versions->record($targetSchema, $moduleVersion,
            'Counter discounts — by authorization, no ceiling, and never near settlement')) {
        $logger->error('twizasolidarity 1.30.0: the schema version could not be recorded.');

        return false;
    }

    Configuration::updateValue('TS_SCHEMA_VERSION', $targetSchema);
    Configuration::updateValue('TS_MODULE_VERSION', $moduleVersion);

    return true;
}
