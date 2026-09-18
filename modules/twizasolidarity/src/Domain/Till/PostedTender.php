<?php
/**
 * TWIZA Solidarity — reading what a cashier typed into the tender boxes.
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  AN EMPTY BOX IS NOT A TENDER OF ZERO.                                 │
 * │                                                                        │
 * │  A cashier who types nothing has not said the customer gave nothing;   │
 * │  they have said nothing. So an empty box produces NO part, and a sale  │
 * │  with no parts at all records no tender rather than a tender of        │
 * │  0.000000 — which is what every sale rung before D-4 did, and those    │
 * │  rows stay legal.                                                      │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * ── WHY THIS IS NOT IN A CONTROLLER ──
 * It was, twice. `AdminTsPos` and `AdminTsTerminal` each carried a copy, 99%
 * identical, differing only in the names of the three form fields — and this
 * is the code that decides what a customer handed over. Two copies of that,
 * one line apart, is how a terminal comes to accept what a counter refused.
 *
 * The RULE moved here; the FIELD NAMES stayed with the forms that own them,
 * because a form field's name belongs to its form.
 *
 * ── AND THIS DECIDES NOTHING ──
 * Whether the parts cover the price, whether a card was overpaid, whether a
 * method is real: `TillPolicy::refuseTenders()` answers all three and is the
 * only thing that does. This reads boxes. No arithmetic happens here — the
 * amounts are passed on as the strings they arrived as, at full scale.
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Solidarity\Domain\Till;

final class PostedTender
{
    /**
     * The parts of a payment, from the three boxes a counter screen shows.
     *
     * @return array<int, array{method: string, amount: string, reference?: string}>
     */
    public static function fromBoxes(string $cash, string $card, string $reference = ''): array
    {
        $tenders = [];
        $cash = trim($cash);

        if ($cash !== '') {
            $tenders[] = ['method' => PaymentMethod::CASH, 'amount' => $cash];
        }

        $card = trim($card);

        if ($card !== '') {
            $tenders[] = [
                'method' => PaymentMethod::CARD,
                'amount' => $card,
                /* Typed off the card terminal's own slip. Unverifiable here —
                   nothing in this module talks to a gateway — and recorded
                   anyway, because it is the only string that lets a person
                   match this sale against a terminal's end-of-day list. */
                'reference' => trim($reference),
            ];
        }

        return $tenders;
    }
}
