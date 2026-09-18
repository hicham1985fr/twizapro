<?php
/**
 * TWIZA Solidarity — what to say when a drawer is counted.
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  A REFUSAL FOR WANT OF A REASON CARRIES THE THREE FIGURES.             │
 * │                                                                        │
 * │  `close()` refuses a count that differs from the expectation until     │
 * │  somebody says why. Asking a cashier to explain a difference NOBODY    │
 * │  HAS SHOWN THEM is asking them to guess, so the refusal states what    │
 * │  was expected, what was counted, and how far apart they are.           │
 * │                                                                        │
 * │  The counter has said this since POS-CASH. The terminal now closes a   │
 * │  drawer too, and a second copy of this sentence is a second chance for │
 * │  the two screens to describe the same missing dirham differently.      │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * The figures are the SERVICE's, printed as it returned them. Nothing here
 * computes, rounds or reformats an amount: `TillPolicy` decided them, and a
 * screen that recomputed a figure it was handed would be reconciling against
 * itself.
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Solidarity\Application\Till;

use Twiza\Solidarity\Domain\Settlement\SettlementPolicy;

final class TillSentence
{
    /**
     * The sentence a `TillSessionService::close()` outcome deserves.
     *
     * @param array<string, mixed> $result   what the service returned
     * @param callable             $t        the caller's translator
     */
    public static function forClosing(array $result, callable $t): string
    {
        $say = static function (string $source) use ($t): string {
            return (string) call_user_func($t, $source);
        };

        /* No difference in the answer means the answer is not about money:
           an unauthorized employee, a count that is not a number, no till
           open at all. Those speak for themselves. */
        if (!isset($result['difference'])) {
            return $say((string) ($result['message'] ?? 'The till could not be closed.'));
        }

        $figures = static function (string $template) use ($result, $say): string {
            /* Six places is how an amount is STORED. A cashier being asked
               to explain a difference reads it out loud, and « ناقص
               20.000000 » is not a sentence anybody says. `forDisplay()`
               rounds half-up in bcmath at the edge only — the service's
               figures are not recomputed, only printed. */
            return sprintf(
                $say($template),
                SettlementPolicy::forDisplay((string) $result['expected']),
                SettlementPolicy::forDisplay((string) $result['counted']),
                SettlementPolicy::forDisplay((string) $result['difference'])
            );
        };

        if (empty($result['ok'])) {
            return $say((string) ($result['message'] ?? 'The till could not be closed.'))
                . ' ' . $figures('Expected %1$s, counted %2$s, difference %3$s.');
        }

        return $figures('The till is closed. Expected %1$s, counted %2$s, difference %3$s.');
    }
}
