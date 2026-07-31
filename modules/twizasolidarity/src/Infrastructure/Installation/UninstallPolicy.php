<?php
/**
 * TWIZA Solidarity — the three-level lifecycle policy (ADR-021).
 *
 *   LEVEL 1  DISABLE            removes nothing
 *   LEVEL 2  STANDARD UNINSTALL removes technical registrations only
 *   LEVEL 3  DESTRUCTIVE PURGE  NOT IMPLEMENTED IN P1
 *
 * ─────────────────────────────────────────────────────────────────────────────
 *  Level 3 is deliberately unreachable. This class declares the policy and
 *  answers questions about it; it contains no destructive code path.
 *
 *  There is:
 *    - no accessible destructive button,
 *    - no automatic table drop,
 *    - no query parameter that enables one,
 *    - no hidden configuration that activates one,
 *    - no DROP TABLE statement against a business table anywhere in this module.
 *
 *  `dropCreatedTable()` in SchemaInstaller is NOT a purge: it is guarded by a
 *  whitelist of module-owned technical tables and is reachable only from the
 *  failed-install rollback path, within a single install attempt.
 * ─────────────────────────────────────────────────────────────────────────────
 *
 * @license Proprietary
 */

namespace Twiza\Solidarity\Infrastructure\Installation;

if (!defined('_PS_VERSION_')) {
    exit;
}

final class UninstallPolicy
{
    public const LEVEL_DISABLE = 1;
    public const LEVEL_STANDARD_UNINSTALL = 2;
    public const LEVEL_DESTRUCTIVE_PURGE = 3;

    /** Destructive purge is not available in P1, under any circumstance. */
    public const PURGE_IMPLEMENTED = false;

    /**
     * Is a level available for execution right now?
     */
    public static function isAvailable(int $level): bool
    {
        if ($level === self::LEVEL_DESTRUCTIVE_PURGE) {
            return false;
        }

        return in_array($level, [self::LEVEL_DISABLE, self::LEVEL_STANDARD_UNINSTALL], true);
    }

    /**
     * What a standard uninstall removes. Business tables are absent from this
     * list by design, and will remain absent when P2+ introduces them.
     *
     * @return array{removes:string[], retains:string[]}
     */
    public static function standardUninstallScope(): array
    {
        return [
            'removes' => [
                'Hook registrations owned by this module (P1 registers none)',
                'Back Office tab "' . TabInstaller::PARENT_TAB_CLASS . '"',
                'Configuration keys: ' . implode(', ', ConfigurationInstaller::keysRemovedOnUninstall()),
                'The module row in the module table (handled by PrestaShop core)',
            ],
            'retains' => [
                'Every business table and every business row (P1 has none — P2+ will)',
                'The schema registry table "' . SchemaInstaller::OWNED_TABLES[0] . '" and its history',
                'Configuration keys: ' . implode(', ', ConfigurationInstaller::keysRetainedOnUninstall()),
                'Employee permission rows for retained tabs, where PrestaShop keeps them',
            ],
        ];
    }

    /**
     * How the policy will apply once business tables exist (P2 onward).
     * Recorded here so the rule is fixed BEFORE there is data to lose.
     *
     * @return string[]
     */
    public static function futureBusinessDataRule(): array
    {
        return [
            'A business table is any table holding cooperative, sales point, offer, batch, movement, reservation, fulfilment or settlement data.',
            'Standard uninstall MUST NOT drop, truncate or empty any business table.',
            'Standard uninstall MUST leave the schema registry intact so a reinstall recognises the retained schema and skips already-applied migrations.',
            'Reinstall MUST adopt retained tables rather than recreating them; every CREATE is IF NOT EXISTS and every column addition is guarded by an information-schema check.',
            'Only a Level 3 destructive purge may remove business data, and only through a dedicated administrative screen requiring an explicit configuration flag plus a typed confirmation.',
            'A destructive purge MUST be refused outright while any settlement row exists.',
            'Migrations remain additive only: no DROP COLUMN, no DROP TABLE, no destructive UPDATE.',
        ];
    }

    /**
     * Explanation shown wherever a user might look for a purge action.
     */
    public static function purgeUnavailableReason(): string
    {
        return 'Destructive purge is not implemented. P1 creates no business data, and the operation is reserved for a dedicated, separately-approved administrative screen.';
    }
}
