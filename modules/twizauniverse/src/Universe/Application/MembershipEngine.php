<?php
/**
 * TWIZA Universe — the membership engine (ADR-331 step 3).
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  PLAN, THEN WRITE. `plan()` changes nothing: per univers, what the     │
 * │  rule finds (with the partners behind each product), what it would     │
 * │  add and take out, what a person already put in, what is excluded.    │
 * │  `run()` writes those plans in one transaction with their ledger.     │
 * │                                                                        │
 * │  AUTOMATIC (owner: « يتم ربط العالم بطريقة تلقائية »):                  │
 * │   · the univers screen runs it for a univers whose scope or           │
 * │     categories it has just changed;                                    │
 * │   · and every request may run it for all — at most once an hour,       │
 * │     never allowed to break a page (there is no cron on this host).    │
 * │  Undoing a run PAUSES the automatic runs — or the next hour would      │
 * │  write the same thing again. They resume when switched back on.       │
 * │                                                                        │
 * │  « Maroc », the root, is the Marketplace: it is never run.             │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Universe\Universe\Application;

use Configuration;
use Twiza\Universe\Universe\Domain\MembershipPlan;
use Twiza\Universe\Universe\Infrastructure\MembershipRepository;
use Twiza\Universe\Universe\Infrastructure\MembershipRuleQuery;
use Twiza\Universe\Universe\Infrastructure\OriginSync;
use Twiza\Universe\Universe\Infrastructure\UniverseRepository;

if (!defined('_PS_VERSION_')) {
    exit;
}

final class MembershipEngine
{
    /** '1' = the automatic runs are on. Off until the first run is applied by a person; off again after an undo. */
    public const CFG_AUTO = 'TS_UNIVERSE_AUTO';

    /** When the automatic run last looked (a timestamp). */
    public const CFG_CHECKED = 'TS_UNIVERSE_RULE_CHECKED';

    public const CHECK_EVERY = 3600;

    /** @var UniverseRepository */
    private $universes;

    /** @var MembershipRepository */
    private $members;

    /** @var MembershipRuleQuery */
    private $rule;

    public function __construct(?UniverseRepository $universes = null, ?MembershipRepository $members = null, ?MembershipRuleQuery $rule = null)
    {
        $this->universes = $universes ?: new UniverseRepository();
        $this->members = $members ?: new MembershipRepository();
        $this->rule = $rule ?: new MembershipRuleQuery();
    }

    /**
     * What the rule would do — every univers but the root, or one. NOTHING
     * when the partners could not be asked in full (Partners::ready()): a
     * plan built on silence would take every product out.
     *
     * @return array<int, array{plan: MembershipPlan, evidence: array<int, array<int, string>>, places: int, categories: int, types: int}>
     */
    public function plan(?int $only = null): array
    {
        $out = [];

        foreach ($this->universes->all((int) Configuration::get('PS_LANG_DEFAULT')) as $row) {
            $id = (int) $row['id_ts_universe'];

            if ((int) $row['is_root'] === 1 || ($only !== null && $id !== $only)) {
                continue;
            }

            $places = $this->universes->places($id);
            $categories = $this->universes->categories($id);
            $types = $this->universes->features($id);
            $found = $this->rule->find($places, $categories, $types);

            if ($found === null) {
                return [];
            }

            $out[$id] = [
                'plan' => MembershipPlan::of(array_keys($found), $this->members->current($id), $this->members->excludedIds($id)),
                'evidence' => $found,
                'places' => count($places),
                'categories' => count($categories),
                'types' => count($types),
            ];
        }

        return $out;
    }

    /** Write the plans. @return int the run, 0 when nothing changed */
    public function run(string $trigger, int $employee, ?int $only = null): int
    {
        $plans = [];

        foreach ($this->plan($only) as $id => $p) {
            $plans[$id] = $p['plan'];
        }

        $run = $this->members->apply($plans, $trigger, $employee);

        /* The « Univers » filter follows (step 3b) — after the transaction, never inside it. */
        if ($run > 0) {
            (new OriginSync())->sync();
        }

        return $run;
    }

    public static function isAutomatic(): bool
    {
        return (string) Configuration::get(self::CFG_AUTO) === '1';
    }

    public static function setAutomatic(bool $on): void
    {
        Configuration::updateValue(self::CFG_AUTO, $on ? '1' : '0');
    }

    /** The request's call: run for all, when on, at most once every CHECK_EVERY seconds. */
    public function runIfDue(int $now): int
    {
        if (!self::isAutomatic() || $now - (int) Configuration::get(self::CFG_CHECKED) < self::CHECK_EVERY) {
            return 0;
        }

        /* Marked before running: two requests in the same second do not both run. */
        Configuration::updateValue(self::CFG_CHECKED, (string) $now);

        $run = $this->run('auto', 0);

        /* And the hourly repair: an « Origine » changed by hand on a product page is put back. */
        if ($run === 0) {
            (new OriginSync())->sync();
        }

        return $run;
    }

    /** @return array{ok: bool, undone: int, skipped: int} */
    public function rollback(int $idRun, int $employee): array
    {
        $result = $this->members->rollback($idRun, $employee);

        if ($result['ok']) {
            self::setAutomatic(false);
            (new OriginSync())->sync();
        }

        return $result;
    }
}
