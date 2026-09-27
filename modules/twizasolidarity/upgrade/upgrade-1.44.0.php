<?php
/**
 * TWIZA Solidarity — 1.43.0 → 1.44.0 (a producer's floor becomes a number the
 * system can hold somebody to).
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  SCHEMA 40 → 41. ONE NULLABLE COLUMN. NOT ONE ROW CHANGES VALUE.        │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * `Profils Twiza.xlsx`, Unité de production artisanale:
 *
 *   « Une tarification par volume peut être prévue SANS DESCENDRE SOUS LE PRIX
 *     MINIMUM ACCEPTÉ PAR L'UNITÉ. »
 *
 * Volume pricing was already possible — every offer carries its own
 * `purchase_price`. What was missing was the second half of the sentence: the
 * figure the producer accepted, and a rule that refuses to go under it.
 *
 * NULL IS THE ONLY HONEST DEFAULT, AND IT IS WHY THIS MIGRATION CHANGES NOTHING
 *
 * 875 of the 915 offers carry a purchase price of 0 because nobody has priced
 * the catalogue yet (⛔ with the owner). A default of `0.000000` would read as
 * « this producer accepts nothing », and `ProducerPriceFloor` would then find a
 * stated floor on all 915 and refuse nothing — a rule that is on, applies
 * everywhere, and bites nowhere. `NULL` says « nobody has stated one », which
 * is true of every row today.
 *
 * SO WHAT SHIPS HERE IS THE COLUMN AND THE RULE, AND ZERO REFUSALS. The first
 * refusal happens the day somebody records a figure, which is the day it should.
 *
 * IDEMPOTENT: a second run finds the column and writes nothing.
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
function upgrade_module_1_44_0($module): bool
{
    $targetSchema = '41';
    $moduleVersion = '1.44.0';

    $db = Db::getInstance();
    $logger = new Logger();
    $offers = _DB_PREFIX_ . 'ts_cooperative_product_offer';

    try {
        $has = $db->executeS(
            'SHOW COLUMNS FROM `' . $offers . '` LIKE \'minimum_accepted_price\'');

        if (!is_array($has) || $has === []) {
            $ok = $db->execute(
                'ALTER TABLE `' . $offers . '`
                   ADD COLUMN `minimum_accepted_price` DECIMAL(20,6) NULL DEFAULT NULL
                   AFTER `purchase_price`');

            if (!$ok) {
                $module->addUpgradeError(
                    'twizasolidarity 1.44.0: minimum_accepted_price could not be added.');

                return false;
            }
        }
    } catch (\Throwable $e) {
        $module->addUpgradeError('twizasolidarity 1.44.0: minimum_accepted_price — ' . $e->getMessage());

        return false;
    }

    /* Looked at, and looked at for the RIGHT SHAPE: a column that arrived NOT
       NULL with a default of 0 would pass a mere existence check and turn the
       rule into one that never fires. */
    $column = $db->executeS(
        'SHOW COLUMNS FROM `' . $offers . '` LIKE \'minimum_accepted_price\'');

    if (!is_array($column) || $column === []) {
        $module->addUpgradeError(
            'twizasolidarity 1.44.0: minimum_accepted_price is absent after ALTER.');

        return false;
    }

    if (strtoupper((string) ($column[0]['Null'] ?? '')) !== 'YES') {
        $module->addUpgradeError(
            'twizasolidarity 1.44.0: minimum_accepted_price is NOT NULL, so every offer'
            . ' would carry a stated floor and the rule would refuse nothing.');

        return false;
    }

    /* And nothing was invented: every row must still say « nobody has stated ». */
    $stated = (int) $db->getValue(
        'SELECT COUNT(*) FROM `' . $offers . '` WHERE `minimum_accepted_price` IS NOT NULL');

    if ($stated > 0) {
        $logger->error('twizasolidarity 1.44.0: ' . $stated . ' offer(s) already carry a floor'
            . ' — this migration did not write one.');
    }

    $logger->info('twizasolidarity 1.44.0: ts_cooperative_product_offer gains'
        . ' minimum_accepted_price (nullable). Volume pricing may not go below a floor a'
        . ' producer stated; no floor is stated on any of the 915 offers, so no save is'
        . ' refused today. Compared with bcmath — ProducerPriceFloor.');

    $versions = new SchemaVersionRepository();

    if (!$versions->hasVersion($targetSchema)
        && !$versions->record($targetSchema, $moduleVersion,
            'Producer price floor — volume pricing may not go below what the unit accepted')) {
        $logger->error('twizasolidarity 1.44.0: the schema version could not be recorded.');

        return false;
    }

    Configuration::updateValue('TS_SCHEMA_VERSION', $targetSchema);
    Configuration::updateValue('TS_MODULE_VERSION', $moduleVersion);

    return true;
}
