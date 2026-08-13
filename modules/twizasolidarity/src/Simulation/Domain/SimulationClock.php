<?php
/**
 * TWIZA Solidarity — time, as a value the experiment controls.
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  A POLICY THAT READS THE WALL CLOCK CANNOT BE REPLAYED.                │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * Rolling windows, "time since last allocation", newcomer status and
 * starvation are all statements about time. If any of them consults `time()`
 * the same run produces a different answer tomorrow, and the counterfactual
 * comparison in §18 of the brief becomes meaningless.
 *
 * So the simulation carries its own clock, advanced explicitly, and a test
 * asserts that no policy names a wall-clock function.
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Solidarity\Simulation\Domain;

final class SimulationClock
{
    /** Seconds since an arbitrary epoch. Arbitrary is the point: it is not now. */
    private $now;

    /** @var int */
    private $origin;

    public function __construct(int $startSeconds = 0)
    {
        $this->now = $startSeconds;
        $this->origin = $startSeconds;
    }

    public function now(): int
    {
        return $this->now;
    }

    /** Days elapsed since the run began — what a rolling window is measured in. */
    public function dayIndex(): int
    {
        return intdiv($this->now - $this->origin, 86400);
    }

    public function advanceSeconds(int $seconds): void
    {
        if ($seconds < 0) {
            throw new \InvalidArgumentException('A simulation clock never runs backwards.');
        }

        $this->now += $seconds;
    }

    public function advanceDays(int $days): void
    {
        $this->advanceSeconds($days * 86400);
    }

    public function reset(): void
    {
        $this->now = $this->origin;
    }
}
