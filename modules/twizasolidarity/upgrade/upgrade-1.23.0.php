<?php
/**
 * TWIZA Solidarity — schema 32 → 33 (what kind of partner each record is).
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  ONE COLUMN. SEEDED ONLY WHERE THE PARTNER'S OWN REGISTERED NAME       │
 * │  DECLARES A LEGAL FORM, AND LEFT UNSPECIFIED EVERYWHERE ELSE.          │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * WHY THE COLUMN EXISTS
 *
 * Every one of the 196 public partner pages printed « Coopérative partenaire »,
 * because that string was a literal in `detail.tpl`. 76 of those partners do
 * not say « coopérative » anywhere in the name they registered under —
 * Soufiane Bronze, Dar Fonoun, YEMMA CRAFT, Tazrart Tapis, KILIM MAROCAIN. The
 * page was asserting a legal form nobody had verified, on a marketplace whose
 * entire proposition is authenticity.
 *
 * WHY THE SEED IS NOT INFERENCE
 *
 * `PartnerKind::declaredByLegalName()` reads the legal form out of the legal
 * name. « Coopérative Al Qods » is that partner declaring what it is, in the
 * name it registered. Quoting a declaration is not the same act as guessing
 * from a resemblance, which is what `CooperativeMembershipService` forbids —
 * and the difference is that this one can be checked by reading the row.
 *
 * Measured on production before writing:
 *
 *     119  declare « coopérative » / « تعاوني »   → production_unit
 *       1  declares « association »               → association
 *      76  declare nothing                        → unspecified
 *       0  declare both                           → (no ambiguity to resolve)
 *
 * The 76 keep a page that claims nothing until a human classifies them. That
 * is the correction, not a regression: a neutral label is true, and
 * « Coopérative partenaire » was not.
 *
 * WHY NO BACKFILL BEYOND THAT
 *
 * A migration that guessed the remaining 76 would produce a column whose
 * earliest values cannot be told apart from verified ones — the same objection
 * upgrade 1.22.0 raised against inventing allocation decisions for hand-made
 * assignments.
 *
 * @license Proprietary
 */

declare(strict_types=1);

use Twiza\Solidarity\Domain\Cooperative\PartnerKind;
use Twiza\Solidarity\Infrastructure\Persistence\SchemaVersionRepository;
use Twiza\Solidarity\Infrastructure\PrestaShop\Logger;

if (!defined('_PS_VERSION_')) {
    exit;
}

/**
 * @param Module $module
 */
function upgrade_module_1_23_0($module): bool
{
    $targetSchema = '33';
    $moduleVersion = '1.23.0';

    $db = Db::getInstance();
    $logger = new Logger();
    $prefix = _DB_PREFIX_;

    /* Idempotent: an upgrade that is run twice must not fail on the column. */
    $existing = $db->executeS('SHOW COLUMNS FROM `' . $prefix . 'ts_cooperative` LIKE \'partner_kind\'');

    if (!is_array($existing) || $existing === []) {
        $sql = 'ALTER TABLE `' . $prefix . 'ts_cooperative`
                ADD COLUMN `partner_kind` VARCHAR(24) NOT NULL DEFAULT \''
                . pSQL(PartnerKind::UNSPECIFIED) . '\' AFTER `legal_name`,
                ADD KEY `idx_ts_cooperative_kind` (`partner_kind`)';

        if (!$db->execute($sql)) {
            $logger->error('twizasolidarity 1.23.0: partner_kind could not be added.');

            return false;
        }
    }

    /* ── The seed ──
       Row by row rather than one UPDATE with a LIKE, so the rule that decides
       lives in the domain class and not duplicated in SQL. 196 rows: the cost
       is irrelevant and the single source of truth is not. */
    $rows = $db->executeS(
        'SELECT `id_ts_cooperative`, `legal_name` FROM `' . $prefix . 'ts_cooperative`
          WHERE `partner_kind` = \'' . pSQL(PartnerKind::UNSPECIFIED) . '\''
    );

    $seeded = 0;

    foreach ((array) $rows as $row) {
        $declared = PartnerKind::declaredByLegalName((string) $row['legal_name']);

        if ($declared === null) {
            continue;
        }

        $ok = $db->execute(
            'UPDATE `' . $prefix . 'ts_cooperative`
                SET `partner_kind` = \'' . pSQL($declared) . '\'
              WHERE `id_ts_cooperative` = ' . (int) $row['id_ts_cooperative']
        );

        if (!$ok) {
            $logger->error('twizasolidarity 1.23.0: partner_kind could not be seeded for '
                . (int) $row['id_ts_cooperative'] . '.');

            return false;
        }

        ++$seeded;
    }

    $logger->info('twizasolidarity 1.23.0: partner_kind seeded from the declared legal name for '
        . $seeded . ' partners; the rest stay ' . PartnerKind::UNSPECIFIED . '.');

    /* Recorded LAST, so a half-applied upgrade never claims to be complete. */
    $versions = new SchemaVersionRepository();

    if (!$versions->hasVersion($targetSchema)
        && !$versions->record($targetSchema, $moduleVersion,
            'Partner kind — the directory stops calling every partner a cooperative')) {
        $logger->error('twizasolidarity 1.23.0: the schema version could not be recorded.');

        return false;
    }

    Configuration::updateValue('TS_SCHEMA_VERSION', $targetSchema);
    Configuration::updateValue('TS_MODULE_VERSION', $moduleVersion);

    return true;
}
