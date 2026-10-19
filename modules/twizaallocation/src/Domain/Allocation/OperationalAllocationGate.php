<?php
/**
 * TWIZA Solidarity — whether the allocator is allowed to touch this line at all.
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  TWO LOCKS, AND BOTH MUST BE OPEN.                                     │
 * │                                                                        │
 * │  1. The kill switch. Off by default, and off is the value a missing    │
 * │     configuration row resolves to.                                     │
 * │  2. The pilot scope. On its own, "enabled" allocates nothing: the      │
 * │     scope starts empty, so the first operational activation is         │
 * │     never ALL ORDERS (§38).                                            │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * This gate is deliberately NOT ObservationMode. That key decides whether a
 * research record is written; `operationalModes()` there returns an empty list
 * and a test holds it empty. Authoritative allocation is a different question
 * with different consequences, so it gets its own switch, and there is no path
 * that promotes an observing or shadowing module to an allocating one (§36).
 *
 * Pure by construction: every method takes the configured values as arguments.
 * Reading them from `Configuration` is the orchestrator's job, which keeps this
 * class testable without a database and without a shop context.
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Allocation\Domain\Allocation;

use Twiza\Solidarity\Domain\Fulfillment\FulfilmentExecutionMode;

final class OperationalAllocationGate
{
    public const VERSION = 'p17e4-operational-gate-1.0.0';

    /** The kill switch. Absent means off. */
    public const CFG_ENABLED = 'TS_ALLOCATION_OPERATIONAL_ENABLED';

    /**
     * The pilot scope: a comma-separated allowlist of opportunity ids.
     *
     * An id list rather than a percentage or a product rule, because E4 is
     * about proving the bridge, not about rollout. Choosing which orders are
     * exposed is P17-E5's decision and needs its own governance.
     */
    public const CFG_PILOT = 'TS_ALLOCATION_OPERATIONAL_PILOT';

    /** The literal that opens the scope to everything. E5's to use, not E4's. */
    public const PILOT_ALL = '*';

    /**
     * Which fulfilment execution modes rollout is allowed to touch.
     *
     * P17-E4 proved the `twiza_stock` path end to end: governed sellable,
     * scarcity against committed assignments, a row lock, and an oversell
     * race that stopped double-allocating once the lock was there.
     *
     * `direct_cooperative` has no equivalent. Its governing constraint is
     * declared capacity over a period, and no ledger counts outstanding
     * assignments against that window (ADR-281). Allocating it is not
     * wrong — it is ungoverned, which is a different and worse thing to
     * discover after the fact.
     *
     * So the rollout allowlist exists, and it defaults to the mode that has
     * been proved. Widening it is a deliberate act by somebody who has read
     * why it was narrow.
     */
    public const CFG_MODES = 'TS_ALLOCATION_OPERATIONAL_MODES';

    /** The mode P17-E4 proved. Absent configuration means this and only this. */
    public const DEFAULT_MODE = 'twiza_stock';

    /* Rollout states, derived from configuration rather than stored. A
       persisted state would be a second source of truth that could disagree
       with the switches it claims to describe. */
    public const STATE_DISABLED = 'DISABLED';
    public const STATE_PILOT = 'PILOT';
    public const STATE_GENERAL = 'GENERAL';

    /**
     * Is the kill switch on?
     *
     * Anything that is not the exact string '1' is off. A configuration value
     * of 'true', 'yes' or 'on' does not enable allocation — a typo must fail
     * closed, and the one thing worse than a switch nobody can turn on is one
     * that turns itself on.
     */
    public static function isEnabled($configured): bool
    {
        return $configured !== null && (string) $configured === '1';
    }

    /**
     * Parse the pilot allowlist.
     *
     * @return int[] opportunity ids, or [] when nothing is scoped in
     */
    public static function pilotIds($configured): array
    {
        if ($configured === null || trim((string) $configured) === '') {
            return [];
        }

        $out = [];

        foreach (explode(',', (string) $configured) as $part) {
            $part = trim($part);

            if ($part === '' || !ctype_digit($part) || (int) $part <= 0) {
                continue;
            }

            $out[(int) $part] = true;
        }

        return array_keys($out);
    }

    /** Has the operator opened the scope to every opportunity? */
    public static function pilotIsUnbounded($configured): bool
    {
        return $configured !== null && trim((string) $configured) === self::PILOT_ALL;
    }

    /**
     * Is this specific opportunity inside the pilot?
     *
     * An empty scope admits nobody. That is the difference between a switch
     * that is merely off and a switch whose default position is harmless: an
     * operator who enables allocation without naming a scope has still
     * allocated nothing.
     */
    public static function isInScope(int $idOpportunity, $configuredPilot): bool
    {
        if ($idOpportunity <= 0) {
            return false;
        }

        if (self::pilotIsUnbounded($configuredPilot)) {
            return true;
        }

        return in_array($idOpportunity, self::pilotIds($configuredPilot), true);
    }

    /**
     * The gate's verdict, as an outcome name or null when both locks are open.
     *
     * Order matters: a disabled module reports being disabled, never that the
     * opportunity was out of scope. The operator needs to know which lock
     * stopped them.
     *
     * @return string|null an OperationalOutcome constant, or null to proceed
     */
    public static function refuse(int $idOpportunity, $configuredEnabled, $configuredPilot): ?string
    {
        if (!self::isEnabled($configuredEnabled)) {
            return OperationalOutcome::OPERATIONAL_DISABLED;
        }

        if (!self::isInScope($idOpportunity, $configuredPilot)) {
            return OperationalOutcome::PILOT_SCOPE_REJECTED;
        }

        return null;
    }

    /**
     * The execution modes rollout may act on.
     *
     * An unset, empty or unparseable value yields the proved mode alone. It
     * never yields "everything": a malformed configuration must not be the way
     * authority gets widened (§28).
     *
     * @return string[]
     */
    public static function allowedModes($configured): array
    {
        if (!is_string($configured) || trim($configured) === '') {
            return [self::DEFAULT_MODE];
        }

        $out = [];

        foreach (explode(',', $configured) as $part) {
            $part = trim($part);

            /* Validated against the vocabulary, so a typo narrows to the
               default rather than naming a mode nothing implements. */
            if ($part !== '' && FulfilmentExecutionMode::isValid($part)) {
                $out[$part] = true;
            }
        }

        return $out === [] ? [self::DEFAULT_MODE] : array_keys($out);
    }

    /** May rollout act on an offer declaring this mode? */
    public static function isModeAllowed(?string $mode, $configured): bool
    {
        /* Undeclared is never allowed through here. The allocator refuses it
           separately and by name; this is not the place that decides. */
        if ($mode === null || !FulfilmentExecutionMode::isValid($mode)) {
            return false;
        }

        return in_array($mode, self::allowedModes($configured), true);
    }

    /**
     * What an operator would call the current position, derived not stored.
     *
     * DISABLED — the switch is off, whatever the scope says.
     * PILOT    — on, with a named list of opportunities.
     * GENERAL  — on, with the scope opened to everything.
     */
    public static function state($configuredEnabled, $configuredPilot): string
    {
        if (!self::isEnabled($configuredEnabled)) {
            return self::STATE_DISABLED;
        }

        if (self::pilotIsUnbounded($configuredPilot)) {
            return self::STATE_GENERAL;
        }

        return self::STATE_PILOT;
    }
    /**
     * The safe configuration this phase must leave behind (§37).
     *
     * @return array<string,string>
     */
    public static function safeDefaults(): array
    {
        return [self::CFG_ENABLED => '0', self::CFG_PILOT => '',
            self::CFG_MODES => self::DEFAULT_MODE];
    }
}
