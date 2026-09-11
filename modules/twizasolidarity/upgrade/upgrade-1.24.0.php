<?php
/**
 * TWIZA Solidarity — schema 33 → 34 (a column whose name asserted something
 * nobody ever computed).
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  DROPS `ts_receiving_line.decision_status`.                            │
 * │  WRITTEN ONCE WITH A DEFAULT, READ BY NOBODY, NAMED AFTER SOMETHING    │
 * │  IT NEVER HELD.                                                        │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * WHAT IT WAS
 *
 * `varchar(32) NOT NULL DEFAULT 'pending'`, no index. One writer —
 * `ReceivingRepository::saveLine()` — and it always wrote the default, because
 * no caller in the module ever supplied the key. Zero readers in `src/`, zero
 * in the templates, zero in 22,294 assertions.
 *
 * WHY IT HAD TO GO RATHER THAN BE DOCUMENTED
 *
 * The name says « decision », and the values it carried came from
 * `InspectionStatus` — pending / in_progress / completed / cancelled, a
 * PROGRESS vocabulary. The decision itself is `InspectionDecision` — accept /
 * partial_accept / quarantine / reject — and it lives where it belongs, on
 * `ts_quality_inspection.overall_decision`.
 *
 * So after the first receipt in this module's history was committed — stock in
 * place, session `committed`, shipment `completed` — its receiving line still
 * read `decision_status = 'pending'`, and that reads as an unfinished receipt.
 * It is not a harmless unused column; it is a row that says something false to
 * whoever opens it next. It said it to me, and I reported it as a possible bug
 * before tracing it.
 *
 * NOTHING DEPENDED ON IT
 *
 * The two documents that mention it (P17D6, P17D7) list it in an inventory of
 * what the schema already provided, to argue no second receiving domain was
 * needed. Neither grants it visibility nor builds on it. Both inventories are
 * corrected in the same commit.
 *
 * WHY NO DATA IS LOST
 *
 * Every row held the default. Dropping the column removes no information that
 * was ever written, which is why this migration needs no backup table — and
 * measures that before dropping rather than asserting it.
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
function upgrade_module_1_24_0($module): bool
{
    $targetSchema = '34';
    $moduleVersion = '1.24.0';

    $db = Db::getInstance();
    $logger = new Logger();
    $prefix = _DB_PREFIX_;

    $existing = $db->executeS('SHOW COLUMNS FROM `' . $prefix . 'ts_receiving_line` LIKE \'decision_status\'');

    if (is_array($existing) && $existing !== []) {
        /* ── PROVE THE CLAIM BEFORE ACTING ON IT ──
           The whole justification is that no row ever held anything but the
           default. A migration that merely believed that would be the thing
           that lost the exception. If one exists, stop and say so: a column
           with real values in it is a different decision. */
        $divergent = (int) $db->getValue(
            'SELECT COUNT(*) FROM `' . $prefix . 'ts_receiving_line`
              WHERE `decision_status` <> \'pending\''
        );

        if ($divergent > 0) {
            $logger->error('twizasolidarity 1.24.0: ' . $divergent
                . ' receiving line(s) hold a decision_status other than the default.'
                . ' The column was not dropped — it turned out to carry data.');

            return false;
        }

        if (!$db->execute('ALTER TABLE `' . $prefix . 'ts_receiving_line` DROP COLUMN `decision_status`')) {
            $logger->error('twizasolidarity 1.24.0: decision_status could not be dropped.');

            return false;
        }

        $logger->info('twizasolidarity 1.24.0: decision_status dropped;'
            . ' every row held the default, so nothing written was lost.');
    }

    /* Recorded LAST, so a half-applied upgrade never claims to be complete. */
    $versions = new SchemaVersionRepository();

    if (!$versions->hasVersion($targetSchema)
        && !$versions->record($targetSchema, $moduleVersion,
            'Drop ts_receiving_line.decision_status — written once, read never, misnamed')) {
        $logger->error('twizasolidarity 1.24.0: the schema version could not be recorded.');

        return false;
    }

    Configuration::updateValue('TS_SCHEMA_VERSION', $targetSchema);
    Configuration::updateValue('TS_MODULE_VERSION', $moduleVersion);

    return true;
}
