<?php
/**
 * TWIZA Solidarity — the partner core asks the allocator, through a hook.
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  NO ANSWER IS NOT AN EMPTY ANSWER.                                     │
 * │                                                                        │
 * │  provider() is NULL when no module answered. The seller facts then     │
 * │  read exactly as they did when the observation tables did not exist   │
 * │  — "no observations", never "observed nothing" — and the allocator's   │
 * │  integrity checks are not listed rather than listed as passing.        │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Solidarity\Extension;

final class Evidence
{
    public const HOOK = 'actionTwizaAllocationEvidence';

    /** @var AllocationEvidence|false|null null = not asked yet, false = asked, nobody answered */
    private static $provider = null;

    public static function provider(): ?AllocationEvidence
    {
        if (self::$provider === null) {
            self::$provider = self::ask() ?? false;
        }

        return self::$provider ?: null;
    }

    /** Tests only: answer in place of the hook (NULL forgets). */
    public static function override(?AllocationEvidence $provider): void
    {
        self::$provider = $provider;
    }

    private static function ask(): ?AllocationEvidence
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
                if ($provider instanceof AllocationEvidence) {
                    return $provider;
                }
            }
        }

        return null;
    }
}
