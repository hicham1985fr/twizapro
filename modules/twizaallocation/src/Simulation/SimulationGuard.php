<?php
/**
 * TWIZA Solidarity — the wall between the laboratory and the shop.
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  P17-C IS AN EXPERIMENT, NOT AN ALLOCATOR.                             │
 * │                                                                        │
 * │  Nothing in this namespace may ever choose a cooperative for a real     │
 * │  customer order. It is reachable from the command line and from the    │
 * │  test suite, and from nowhere else.                                    │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * WHY A GUARD AND NOT JUST A CONVENTION
 *
 * `src/` is autoloaded by the module, so a class here is *loadable* from a
 * web request whether or not anybody meant it to be. The guard makes the
 * intent executable: every entry point calls it, and a test walks the whole
 * module to prove no production class references this namespace at all.
 *
 * The pattern is `FixtureCleaner::isAllowedContext()`, which has guarded the
 * fixture remover since P2 for exactly the same reason.
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Solidarity\Simulation;

final class SimulationGuard
{
    /** Simulation output is stamped with this so a report can never be mistaken for a decision. */
    public const BANNER = 'EXPERIMENTAL SIMULATION — NOT A PRODUCTION ALLOCATION';

    /** CLI and the test runner. Nothing else. */
    public static function isAllowedContext(): bool
    {
        return PHP_SAPI === 'cli';
    }

    /**
     * Refuse to run anywhere a customer could be waiting.
     *
     * @throws \RuntimeException
     */
    public static function assertAllowed(): void
    {
        if (!self::isAllowedContext()) {
            throw new \RuntimeException(
                'The allocation simulator is available from the command line only. '
                . 'It is an experiment and must never run inside a request.'
            );
        }
    }
}
