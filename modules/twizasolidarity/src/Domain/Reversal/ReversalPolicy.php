<?php
/**
 * TWIZA Solidarity — the rules of the reverse path.
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  A REVERSAL NEVER ERASES THE ORIGINAL EVENT.                            │
 * │                                                                         │
 * │  The `sale_out` stays. The settlement line stays. The approved          │
 * │  statement stays, paid or not. What P13 adds is a SECOND set of records │
 * │  that explain what happened afterwards (ADR-172).                       │
 * │                                                                         │
 * │  This is not fastidiousness. A shop that deletes the sale when goods    │
 * │  come back cannot answer "how many did we actually sell in July", and   │
 * │  a cooperative that is paid from that number cannot check it.           │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Solidarity\Domain\Reversal;

use Twiza\Solidarity\Domain\Settlement\SettlementPolicy;

final class ReversalPolicy
{
    public const VERSION = 'REVERSAL_POLICY_V1';

    /** Reasons a physical return can be refused before it becomes stock. */
    public const REASON_NOT_AUTHORIZED = 'no_authorization_for_this_quantity';
    public const REASON_EXCEEDS_CONSUMED = 'exceeds_the_quantity_that_left';
    public const REASON_EXCEEDS_AUTHORIZED = 'exceeds_the_authorized_quantity';
    public const REASON_NOT_INSPECTED = 'inspection_not_completed';
    public const REASON_DISPOSITION_MISMATCH = 'dispositions_do_not_sum_to_returned';
    public const REASON_SELLABLE_BLOCKED = 'critical_finding_blocks_sellable_restock';
    public const REASON_LOCATION_WRONG_KIND = 'location_is_the_wrong_kind';

    /** Reasons a financial reversal can be refused. */
    public const REASON_NO_PHYSICAL_EVENT = 'no_committed_return_or_approved_cancellation';
    public const REASON_EXCEEDS_LINE = 'exceeds_the_original_line_quantity';
    public const REASON_ALREADY_CREDITED = 'this_return_movement_is_already_credited';
    public const REASON_SUPPLY_MODE_EXTERNAL = 'purchased_supply_is_settled_outside_twiza';

    /* ══════════════════════ Physical quantity rules ══════════════════════ */

    /**
     * How many units may still be authorized for return.
     *
     * Consumed, minus everything already authorized. Never negative — "minus
     * two units may be returned" is not something an operator should read.
     */
    public static function authorizableQuantity(int $consumed, int $alreadyAuthorized): int
    {
        return max(0, $consumed - $alreadyAuthorized);
    }

    /**
     * How many units may still physically come back on an authorization.
     */
    public static function receivableQuantity(int $authorized, int $alreadyReceived): int
    {
        return max(0, $authorized - $alreadyReceived);
    }

    /**
     * THE disposition invariant.
     *
     * accepted + quarantined + damaged + rejected = returned.
     *
     * Not "should roughly equal". Every unit that came back has to be
     * somewhere, and a line where they do not add up means somebody has units
     * in their hands that the system does not know about.
     *
     * @return array{ok: bool, sum: int, returned: int, reason: string}
     */
    public static function checkDispositions(
        int $returned, int $accepted, int $quarantined, int $damaged, int $rejected
    ): array {
        $sum = $accepted + $quarantined + $damaged + $rejected;

        if ($returned <= 0) {
            return ['ok' => false, 'sum' => $sum, 'returned' => $returned,
                'reason' => 'returned_quantity_must_be_positive'];
        }

        if ($accepted < 0 || $quarantined < 0 || $damaged < 0 || $rejected < 0) {
            return ['ok' => false, 'sum' => $sum, 'returned' => $returned,
                'reason' => 'no_disposition_may_be_negative'];
        }

        return $sum === $returned
            ? ['ok' => true, 'sum' => $sum, 'returned' => $returned, 'reason' => 'dispositions_balance']
            : ['ok' => false, 'sum' => $sum, 'returned' => $returned,
                'reason' => self::REASON_DISPOSITION_MISMATCH];
    }

    /**
     * What STATUS a return batch starts in, by disposition.
     *
     * Accepted units go to an OPEN batch — they may be sold again, if the
     * inspection put them in a sellable place. Quarantined and damaged units
     * go to a BLOCKED one: a blocked batch takes goods IN and lets nothing
     * out, which is exactly what "physically here, commercially not available"
     * means. The same mapping receiving uses for the same reason (ADR-177).
     */
    public static function batchStatusForDisposition(string $disposition): string
    {
        return $disposition === 'accepted' ? 'open' : 'blocked';
    }

    /* ══════════════════════ Financial rules ══════════════════════ */

    /**
     * How many units of an original settlement line may still be credited.
     */
    public static function reversibleQuantity(int $lineQuantity, int $alreadyReversed): int
    {
        return max(0, $lineQuantity - $alreadyReversed);
    }

    /**
     * The credit for a returned quantity.
     *
     * `$unitPrice` MUST be the price on the ORIGINAL settlement line. Not the
     * current offer price, not the batch price looked up today, not anything
     * recomputed. The price that was owed is the price that is credited, and
     * anything else means a cooperative is credited a different amount from
     * the one it was charged (ADR-179).
     */
    public static function creditAmount(int $quantity, string $originalUnitPrice): string
    {
        return SettlementPolicy::lineAmount($quantity, $originalUnitPrice);
    }

    /**
     * Which supply modes get a financial credit when goods come back?
     *
     * The same two that settle on sale in the first place. Purchased stock was
     * settled outside TWIZA when it was received, and inventing a supplier
     * recovery for it would be guessing at somebody else's contract
     * (ADR-158, out of scope by the P13 brief).
     *
     * @return string[]
     */
    public static function creditableSupplyModes(): array
    {
        return SettlementPolicy::settlesOnSale();
    }

    public static function isCreditable(?string $supplyMode): bool
    {
        return $supplyMode !== null
            && in_array($supplyMode, self::creditableSupplyModes(), true);
    }

    /**
     * May a financial reversal be created at all?
     *
     * ONLY from a committed physical return, or from an approved cancellation
     * that never produced a `sale_out`. Never from a request, never from an
     * authorization, never from a customer saying something, and never from
     * somebody changing an order's status (ADR-176).
     *
     * @return array{ok: bool, reason: string}
     */
    public static function permitFinancialReversal(
        bool $hasCommittedReturn, bool $hasApprovedCancellation, ?string $supplyMode
    ): array {
        if (!$hasCommittedReturn && !$hasApprovedCancellation) {
            return ['ok' => false, 'reason' => self::REASON_NO_PHYSICAL_EVENT];
        }

        if (!self::isCreditable($supplyMode)) {
            return ['ok' => false, 'reason' => self::REASON_SUPPLY_MODE_EXTERNAL];
        }

        return ['ok' => true, 'reason' => 'reversal_permitted'];
    }

    /** @return array<string, string> */
    public static function describe(): array
    {
        return [
            'version' => self::VERSION,
            'principle' => 'A reversal never erases the original event.',
            'sale_out' => 'The original sale_out is never modified or deleted.',
            'settlement_line' => 'The original settlement line is never modified or deleted.',
            'approved_statement' => 'An approved statement is never rewritten, paid or not.',
            'stock' => 'Stock returns to the ledger only when goods physically come back '
                . 'and an inspection says where they go.',
            'money' => 'A credit follows a committed physical return, or an approved '
                . 'cancellation that never produced a sale_out. Nothing else.',
            'price' => 'A credit is priced from the ORIGINAL settlement line.',
            'refund' => 'TWIZA executes no refund. There is no gateway and no bank operation.',
        ];
    }
}
