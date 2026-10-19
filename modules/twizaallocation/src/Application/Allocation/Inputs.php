<?php
/**
 * TWIZA Solidarity — the allocator asks the partner core, through a hook.
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  NO ANSWER IS NOT AN EMPTY ANSWER.                                     │
 * │                                                                        │
 * │  provider() is NULL when nobody answered. Every caller then records,   │
 * │  allocates and reports NOTHING, and says why — it never treats         │
 * │  "unknown partners" as "no partners". The same rule as the univers     │
 * │  membership engine (Partners::supply()).                               │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Solidarity\Application\Allocation;

use Twiza\Solidarity\Domain\Allocation\Port\AllocationInputs;

final class Inputs
{
    public const HOOK = 'actionTwizaAllocationInputs';

    /** The reason recorded when the partner core did not answer. */
    public const UNANSWERED = 'allocation_inputs_unanswered';

    /** @var AllocationInputs|false|null null = not asked yet, false = asked, nobody answered */
    private static $provider = null;

    public static function provider(): ?AllocationInputs
    {
        if (self::$provider === null) {
            self::$provider = self::ask() ?? false;
        }

        return self::$provider ?: null;
    }

    /** Tests and harnesses only: answer in place of the hook (NULL forgets). */
    public static function override(?AllocationInputs $provider): void
    {
        self::$provider = $provider;
    }

    private static function ask(): ?AllocationInputs
    {
        if (!class_exists('\\Hook')) {
            return null;
        }

        try {
            $answers = \Hook::exec(self::HOOK, [], null, true);
        } catch (\Throwable $e) {
            return null;
        }

        foreach (is_array($answers) ? $answers : [] as $answer) {
            foreach (is_array($answer) ? $answer : [$answer] as $provider) {
                if ($provider instanceof AllocationInputs) {
                    return $provider;
                }
            }
        }

        return null;
    }
}
