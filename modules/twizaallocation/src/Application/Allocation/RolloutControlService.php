<?php
/**
 * TWIZA Solidarity — changing where the allocator is allowed to act.
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  EVERY CHANGE HERE IS A GOVERNANCE EVENT, NOT A SETTING.               │
 * │                                                                        │
 * │  Turning the allocator on decides that a machine may commit real       │
 * │  orders to real cooperatives. So the change requires an identified,    │
 * │  active employee, and it is written to PrestaShop's employee log with  │
 * │  the old value beside the new one.                                     │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * It writes configuration and nothing else. It cannot assign, cannot reach an
 * assignment repository, and cannot choose a seller — a test asserts all
 * three, because the surface that opens the gate must never also be able to
 * walk through it.
 *
 * Values are canonicalised on write. Malformed input is REFUSED rather than
 * stored, so the configuration inventory always shows something an operator
 * can read back and recognise. Refusal and narrowing both fail closed; the
 * difference is that a refusal tells somebody.
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Solidarity\Application\Allocation;

use Twiza\Solidarity\Domain\Allocation\OperationalAllocationGate;
use Twiza\Solidarity\Domain\Fulfillment\FulfilmentExecutionMode;
use Twiza\Solidarity\Infrastructure\PrestaShop\Logger;

final class RolloutControlService
{
    public const VERSION = 'p17e5-rollout-control-1.0.0';

    /** @var \Db */
    private $db;

    /** @var Logger|null */
    private $logger;

    public function __construct(?\Db $db = null, ?Logger $logger = null)
    {
        $this->db = $db ?: \Db::getInstance();
        $this->logger = $logger;
    }

    /**
     * Turn automatic operational allocation on or off.
     *
     * Turning it OFF stops FUTURE automatic allocation and nothing else. It
     * does not delete an assignment, release a reservation, reverse fulfilled
     * work or touch a historical decision — the kill switch governs the
     * allocator's authority from this moment, not what was already decided
     * under it (§9).
     *
     * @return array{changed:bool,reason:string,from:string,to:string,message:string}
     */
    public function setEnabled(bool $on, int $idEmployee): array
    {
        if (!$this->mayAct($idEmployee)) {
            return $this->refuse('actor_unknown',
                'The operational switch may only be changed by an identified, active employee.');
        }

        $from = (string) \Configuration::get(OperationalAllocationGate::CFG_ENABLED);
        $to = $on ? '1' : '0';

        \Configuration::updateValue(OperationalAllocationGate::CFG_ENABLED, $to);
        $this->record('operational_switch', $from, $to, $idEmployee);

        return ['changed' => $from !== $to, 'reason' => '', 'from' => $from, 'to' => $to,
            'message' => 'Automatic operational allocation is now ' . ($on ? 'ENABLED' : 'DISABLED')
                . '. Existing assignments are unaffected.'];
    }

    /**
     * Set the rollout scope.
     *
     * Accepts a comma-separated list of opportunity ids, the empty string
     * (which admits nobody), or `*` (which admits everything). Anything that
     * names nothing valid is refused, because storing it would leave a
     * configuration row an operator would later read as meaningful.
     *
     * @return array{changed:bool,reason:string,from:string,to:string,message:string}
     */
    public function setScope(string $scope, int $idEmployee): array
    {
        if (!$this->mayAct($idEmployee)) {
            return $this->refuse('actor_unknown',
                'The rollout scope may only be changed by an identified, active employee.');
        }

        $trimmed = trim($scope);
        $from = (string) \Configuration::get(OperationalAllocationGate::CFG_PILOT);

        if ($trimmed === '') {
            $to = '';
        } elseif ($trimmed === OperationalAllocationGate::PILOT_ALL) {
            $to = OperationalAllocationGate::PILOT_ALL;
        } else {
            $ids = OperationalAllocationGate::pilotIds($trimmed);

            if ($ids === []) {
                return $this->refuse('scope_names_nothing',
                    'That scope names no valid opportunity. Refusing to store it — an '
                    . 'unreadable scope is worse than an empty one, which at least says '
                    . 'plainly that it admits nobody.');
            }

            /* Canonical: sorted, de-duplicated, no stray spaces. */
            sort($ids);
            $to = implode(',', $ids);
        }

        \Configuration::updateValue(OperationalAllocationGate::CFG_PILOT, $to);
        $this->record('rollout_scope', $from, $to, $idEmployee);

        return ['changed' => $from !== $to, 'reason' => '', 'from' => $from, 'to' => $to,
            'message' => $to === '' ? 'Scope cleared; no opportunity is admitted.'
                : ($to === OperationalAllocationGate::PILOT_ALL
                    ? 'Scope opened to ALL opportunities.'
                    : 'Scope set to opportunities ' . $to . '.')];
    }

    /**
     * Set which fulfilment execution modes rollout may act on.
     *
     * P17-E4 proved `twiza_stock` end to end. `direct_cooperative` has no
     * governed capacity commitment ledger (ADR-281), so widening to it is a
     * deliberate act that this method makes an operator perform explicitly and
     * leaves a log entry for.
     *
     * @return array{changed:bool,reason:string,from:string,to:string,message:string}
     */
    public function setModes(string $modes, int $idEmployee): array
    {
        if (!$this->mayAct($idEmployee)) {
            return $this->refuse('actor_unknown',
                'The rollout execution modes may only be changed by an identified, active employee.');
        }

        $requested = [];

        foreach (explode(',', $modes) as $part) {
            $part = trim($part);

            if ($part === '') {
                continue;
            }

            if (!FulfilmentExecutionMode::isValid($part)) {
                return $this->refuse('unknown_execution_mode',
                    '"' . $part . '" is not a fulfilment execution mode. Refusing rather than '
                    . 'narrowing silently, so a typo cannot look like a policy.');
            }

            $requested[$part] = true;
        }

        if ($requested === []) {
            return $this->refuse('modes_name_nothing',
                'That names no execution mode. To return to the proved default, set it to '
                . OperationalAllocationGate::DEFAULT_MODE . ' explicitly.');
        }

        $from = (string) \Configuration::get(OperationalAllocationGate::CFG_MODES);
        $to = implode(',', array_keys($requested));

        \Configuration::updateValue(OperationalAllocationGate::CFG_MODES, $to);
        $this->record('rollout_execution_modes', $from, $to, $idEmployee);

        $warning = in_array(FulfilmentExecutionMode::DIRECT_COOPERATIVE, array_keys($requested), true)
            ? ' WARNING: direct_cooperative has no governed capacity commitment ledger '
                . '(ADR-281); allocation under it carries no capacity guarantee.'
            : '';

        return ['changed' => $from !== $to, 'reason' => '', 'from' => $from, 'to' => $to,
            'message' => 'Rollout execution modes set to ' . $to . '.' . $warning];
    }

    /**
     * The current position, for display.
     *
     * @return array<string,mixed>
     */
    public function current(): array
    {
        $enabled = \Configuration::get(OperationalAllocationGate::CFG_ENABLED);
        $pilot = \Configuration::get(OperationalAllocationGate::CFG_PILOT);
        $modes = \Configuration::get(OperationalAllocationGate::CFG_MODES);

        return [
            'state' => OperationalAllocationGate::state($enabled, $pilot),
            'enabled' => OperationalAllocationGate::isEnabled($enabled),
            'scope_raw' => (string) $pilot,
            'scope_ids' => OperationalAllocationGate::pilotIds($pilot),
            'scope_unbounded' => OperationalAllocationGate::pilotIsUnbounded($pilot),
            'execution_modes' => OperationalAllocationGate::allowedModes($modes),
        ];
    }

    /** Restore the configuration this module installs with (§60). */
    public function restoreSafeDefaults(int $idEmployee): array
    {
        if (!$this->mayAct($idEmployee)) {
            return $this->refuse('actor_unknown', 'Only an active employee may reset rollout.');
        }

        $before = $this->current();

        foreach (OperationalAllocationGate::safeDefaults() as $key => $value) {
            $from = (string) \Configuration::get($key);
            \Configuration::updateValue($key, $value);
            $this->record('rollout_reset:' . $key, $from, $value, $idEmployee);
        }

        return ['changed' => true, 'reason' => '', 'from' => $before['state'],
            'to' => OperationalAllocationGate::STATE_DISABLED,
            'message' => 'Rollout reset to the installed safe default: switch off, empty scope, '
                . OperationalAllocationGate::DEFAULT_MODE . ' only.'];
    }

    /**
     * An identified, active employee.
     *
     * Tab-level permission is PrestaShop's to enforce at the controller, which
     * is where every other administrative surface in this module leaves it.
     * What must not happen here is a change with nobody behind it.
     */
    private function mayAct(int $idEmployee): bool
    {
        if ($idEmployee <= 0) {
            return false;
        }

        return (bool) $this->db->getValue(
            'SELECT `id_employee` FROM `' . _DB_PREFIX_ . 'employee`
              WHERE `id_employee` = ' . $idEmployee . ' AND `active` = 1');
    }

    /**
     * Write the governance event where employee actions already live.
     *
     * PrestaShop's own log, not a parallel audit table. The SSP audit trail is
     * scoped to a cooperative and a customer; a module-wide switch has
     * neither, and forcing it in there would pollute a record whose whole
     * meaning is "who did what to which cooperative".
     */
    private function record(string $what, string $from, string $to, int $idEmployee): void
    {
        $logger = $this->logger ?: new Logger();

        /* A rollout change is worth a WARNING, not an info line: it is the
           entry somebody will search for after an incident, and info is where
           entries go to be scrolled past. */
        $logger->warning(sprintf(
            'P17-E5 rollout change: %s "%s" -> "%s" by employee %d',
            $what, $from, $to, $idEmployee));
    }

    /** @return array{changed:bool,reason:string,from:string,to:string,message:string} */
    private function refuse(string $reason, string $message): array
    {
        return ['changed' => false, 'reason' => $reason, 'from' => '', 'to' => '',
            'message' => $message];
    }
}
