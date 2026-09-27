<?php
/**
 * TWIZA Solidarity — 1.41.0 → 1.42.0 (a middleman is not a maker, and the
 * shop now refuses to say otherwise).
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  SCHEMA 39 → 40. ONE NEW TABLE, THREE NEW COLUMNS, ONE NEW KIND.       │
 * │                                                                        │
 * │  Not one of the 199 partners, 915 offers or 871 badge assignments      │
 * │  changes value. Every column added carries a default that reproduces   │
 * │  today's behaviour, and the two rules seeded are the first thing in    │
 * │  this module that can refuse an employee's action on grounds of        │
 * │  honesty rather than of data integrity.                                │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * WHAT THE RULES WILL AND WILL NOT CATCH, MEASURED BEFORE SEEDING THEM
 * (2026-09-27, on this database):
 *
 *   · `requires_actual_producer` applies to `reseller` and `aggregator`.
 *     One partner is a reseller — Changuiti Market, CM-0123 — with five
 *     approved offers. No partner is an aggregator yet. So the rule refuses
 *     FUTURE approvals and re-approvals, and nothing on the shop changes
 *     today.
 *   · It deliberately does NOT apply to `unspecified`, where 74 partners hold
 *     297 offers. Nobody asked them what they are; answering an unknown with
 *     a demand for a producer's name would be an accusation, not a rule.
 *   · `forbids_unbacked_maker_claim` applies to every maker-asserting badge.
 *     « Fait main » is the only one, it became a CLAIM in 1.39.0, it carries
 *     40 assignments, and BOTH attestations in the table are withdrawn — so
 *     zero are published and the rule, again, refuses only what comes next.
 *
 * BOTH SEED AS `block`, WHICH IS THE POINT OF MEASURING FIRST. A rule landing
 * on data that already fails it must arrive as `warn`; neither of these does,
 * so neither needs the ramp. The column exists for the rule that will.
 *
 * IDEMPOTENT: a second run finds the table, the columns and the rows already
 * there and writes nothing.
 *
 * @license Proprietary
 */

declare(strict_types=1);

use Twiza\Solidarity\Domain\Cooperative\PartnerKind;
use Twiza\Solidarity\Domain\Cooperative\ProducerDisclosure;
use Twiza\Solidarity\Infrastructure\Persistence\PartnerKindRuleRepository;
use Twiza\Solidarity\Infrastructure\Persistence\SchemaVersionRepository;
use Twiza\Solidarity\Infrastructure\PrestaShop\Logger;

if (!defined('_PS_VERSION_')) {
    exit;
}

/**
 * @param Module $module
 */
function upgrade_module_1_42_0($module): bool
{
    $targetSchema = '40';
    $moduleVersion = '1.42.0';

    $db = Db::getInstance();
    $logger = new Logger();

    $rules = _DB_PREFIX_ . PartnerKindRuleRepository::TABLE;
    $cooperative = _DB_PREFIX_ . 'ts_cooperative';
    $badge = _DB_PREFIX_ . 'ts_badge';

    /* ── 1. the table ── */
    try {
        $exists = $db->executeS('SHOW TABLES LIKE \'' . pSQL($rules) . '\'');

        if (!is_array($exists) || $exists === []) {
            $created = $db->execute(
                'CREATE TABLE IF NOT EXISTS `' . $rules . '` (
                    `id_ts_partner_kind_rule` INT UNSIGNED NOT NULL AUTO_INCREMENT,
                    `partner_kind` VARCHAR(24) NOT NULL DEFAULT \'\',
                    `rule_code` VARCHAR(48) NOT NULL,
                    `enforcement` VARCHAR(16) NOT NULL DEFAULT \'block\',
                    `policy_version` VARCHAR(32) NOT NULL DEFAULT \'\',
                    `note_internal` VARCHAR(255) NOT NULL DEFAULT \'\',
                    `active` TINYINT(1) UNSIGNED NOT NULL DEFAULT 1,
                    `created_at` DATETIME NOT NULL,
                    `updated_at` DATETIME NOT NULL,
                    PRIMARY KEY (`id_ts_partner_kind_rule`),
                    UNIQUE KEY `uq_ts_partner_kind_rule` (`rule_code`, `partner_kind`),
                    KEY `idx_ts_partner_kind_rule_lookup` (`rule_code`, `active`)
                ) ENGINE=' . _MYSQL_ENGINE_ . ' DEFAULT CHARSET=utf8mb4');

            if (!$created) {
                $module->addUpgradeError('twizasolidarity 1.42.0: ' . $rules . ' could not be created.');

                return false;
            }
        }
    } catch (\Throwable $e) {
        $module->addUpgradeError('twizasolidarity 1.42.0: ' . $rules . ' — ' . $e->getMessage());

        return false;
    }

    /* Looked at, not inferred from the absence of an error: `CREATE TABLE IF
       NOT EXISTS` returns true for a statement the engine silently declined
       (the lesson of 1.35.0). */
    $present = $db->executeS('SHOW TABLES LIKE \'' . pSQL($rules) . '\'');

    if (!is_array($present) || $present === []) {
        $module->addUpgradeError('twizasolidarity 1.42.0: ' . $rules . ' is absent after creation.');

        return false;
    }

    /* ── 2. the columns ── */
    $columns = [
        $cooperative => [
            'actual_producer_name' =>
                'ALTER TABLE `' . $cooperative . '`
                   ADD COLUMN `actual_producer_name` VARCHAR(255) NOT NULL DEFAULT \'\'
                   AFTER `display_name_fallback`',
            'actual_producer_partner_id' =>
                'ALTER TABLE `' . $cooperative . '`
                   ADD COLUMN `actual_producer_partner_id` INT UNSIGNED NULL DEFAULT NULL
                   AFTER `actual_producer_name`',
        ],
        $badge => [
            'asserts_maker' =>
                'ALTER TABLE `' . $badge . '`
                   ADD COLUMN `asserts_maker` TINYINT(1) UNSIGNED NOT NULL DEFAULT 0
                   AFTER `semantics`',
        ],
    ];

    foreach ($columns as $table => $definitions) {
        foreach ($definitions as $column => $sql) {
            try {
                $has = $db->executeS(
                    'SHOW COLUMNS FROM `' . $table . '` LIKE \'' . pSQL($column) . '\'');

                if (is_array($has) && $has !== []) {
                    continue;
                }

                if (!$db->execute($sql)) {
                    $module->addUpgradeError(
                        'twizasolidarity 1.42.0: ' . $table . '.' . $column . ' could not be added.');

                    return false;
                }
            } catch (\Throwable $e) {
                $module->addUpgradeError(
                    'twizasolidarity 1.42.0: ' . $table . '.' . $column . ' — ' . $e->getMessage());

                return false;
            }
        }
    }

    foreach ($columns as $table => $definitions) {
        foreach (array_keys($definitions) as $column) {
            $has = $db->executeS(
                'SHOW COLUMNS FROM `' . $table . '` LIKE \'' . pSQL($column) . '\'');

            if (!is_array($has) || $has === []) {
                $module->addUpgradeError(
                    'twizasolidarity 1.42.0: ' . $table . '.' . $column . ' is absent after ALTER.');

                return false;
            }
        }
    }

    /* ── 3. « Fait main » is the maker-asserting badge, and the only one ──

       Matched on `semantics = claim` AND the code, not on the code alone: a
       DESCRIPTIVE badge marked as asserting a maker would be published on
       assignment with the new rule never consulted, which is worse than not
       marking it. 1.39.0 made this one a claim; if that migration were ever
       rolled back, this UPDATE would correctly match nothing. */
    try {
        $marked = (int) $db->getValue(
            'SELECT COUNT(*) FROM `' . $badge . '`
              WHERE `code` = \'DEMO-HANDMADE\' AND `semantics` = \'claim\' AND `asserts_maker` = 1');

        if ($marked === 0) {
            $db->execute(
                'UPDATE `' . $badge . '`
                    SET `asserts_maker` = 1, `updated_at` = NOW()
                  WHERE `code` = \'DEMO-HANDMADE\' AND `semantics` = \'claim\'');
        }
    } catch (\Throwable $e) {
        $module->addUpgradeError('twizasolidarity 1.42.0: asserts_maker — ' . $e->getMessage());

        return false;
    }

    /* ── 4. the two rules ── */
    $now = date('Y-m-d H:i:s');

    $seed = [
        [PartnerKind::RESELLER, ProducerDisclosure::RULE_REQUIRES_ACTUAL_PRODUCER,
            'A reseller declares it did not make the goods, so it must say who did.'
            . ' One partner, five approved offers, measured 2026-09-27.'],
        [PartnerKind::AGGREGATOR, ProducerDisclosure::RULE_REQUIRES_ACTUAL_PRODUCER,
            'An aggregator supplies in the name of producers it does not own.'
            . ' No partner carries this kind yet; the rule waits for the first.'],
        [PartnerKindRuleRepository::KIND_ANY, ProducerDisclosure::RULE_FORBIDS_UNBACKED_MAKER_CLAIM,
            'A badge asserting WHO MADE the object needs a maker on record.'
            . ' 32 of the 40 « Fait main » assignments sit on products with no'
            . ' supplier at all, measured 2026-09-27.'],
    ];

    foreach ($seed as [$kind, $rule, $note]) {
        try {
            $already = (int) $db->getValue(
                'SELECT COUNT(*) FROM `' . $rules . '`
                  WHERE `rule_code` = \'' . pSQL($rule) . '\'
                    AND `partner_kind` = \'' . pSQL($kind) . '\'');

            if ($already > 0) {
                continue;
            }

            $ok = $db->insert(PartnerKindRuleRepository::TABLE, [
                'partner_kind' => pSQL($kind),
                'rule_code' => pSQL($rule),
                'enforcement' => pSQL(ProducerDisclosure::ENFORCEMENT_BLOCK),
                'policy_version' => pSQL(ProducerDisclosure::VERSION),
                'note_internal' => pSQL($note),
                'active' => 1,
                'created_at' => pSQL($now),
                'updated_at' => pSQL($now),
            ], false);   /* $null_values = false: KIND_ANY is the empty string,
                              and `true` here turns it into NULL against a
                              NOT NULL column. Caught by the migration's own
                              error path on the first run. */

            if (!$ok) {
                $module->addUpgradeError(
                    'twizasolidarity 1.42.0: rule ' . $rule . '/' . ($kind === '' ? 'any' : $kind)
                    . ' could not be seeded.');

                return false;
            }
        } catch (\Throwable $e) {
            $module->addUpgradeError('twizasolidarity 1.42.0: rule ' . $rule . ' — ' . $e->getMessage());

            return false;
        }
    }

    /* Read back. A rule the repository cannot find answers `block` by design,
       which would be safe and silent — and a seed that failed would then look
       exactly like a seed that worked. */
    $seeded = (int) $db->getValue(
        'SELECT COUNT(*) FROM `' . $rules . '` WHERE `active` = 1');

    if ($seeded < count($seed)) {
        $module->addUpgradeError(
            'twizasolidarity 1.42.0: ' . $seeded . ' rule(s) present, ' . count($seed) . ' expected.');

        return false;
    }

    $logger->info('twizasolidarity 1.42.0: partner_kind gains `aggregator`; ts_cooperative gains'
        . ' actual_producer_name and actual_producer_partner_id (both governance-only);'
        . ' ts_badge gains asserts_maker; ts_partner_kind_rule seeds two rules at `block`.'
        . ' No partner, offer or badge assignment changed value.');

    $versions = new SchemaVersionRepository();

    if (!$versions->hasVersion($targetSchema)
        && !$versions->record($targetSchema, $moduleVersion,
            'Producer disclosure — a partner that declares it does not make the goods must name who does')) {
        $logger->error('twizasolidarity 1.42.0: the schema version could not be recorded.');

        return false;
    }

    Configuration::updateValue('TS_SCHEMA_VERSION', $targetSchema);
    Configuration::updateValue('TS_MODULE_VERSION', $moduleVersion);

    return true;
}
