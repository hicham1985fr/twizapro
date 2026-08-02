<?php
/**
 * TWIZA Solidarity — what an inspector decided about returned goods.
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  RETURNED GOODS ARE NEVER SELLABLE BECAUSE THEY ARRIVED.                │
 * │                                                                         │
 * │  They are sellable because somebody looked at them and said so, and     │
 * │  said so with their name attached. A jar that came back from a          │
 * │  customer's kitchen is not the same jar that left the shelf, and the    │
 * │  only thing that can tell the difference is a person (ADR-175).         │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Solidarity\Domain\Reversal;

final class InspectionDecision
{
    /** Back on the shelf, buyable. */
    public const RESTOCK_SELLABLE = 'restock_sellable';

    /** Back in stock, but not in a place customers buy from. */
    public const RESTOCK_GENERAL = 'restock_general';

    /** Held pending a decision somebody else has to make. */
    public const QUARANTINE = 'quarantine';

    /** Physically back, commercially finished. */
    public const DAMAGED = 'damaged';

    /** Not accepted at all. Nothing enters the ledger. */
    public const REJECT_RETURN = 'reject_return';

    /** Different units, different answers. */
    public const PARTIAL = 'partial';

    /** @return string[] */
    public static function all(): array
    {
        return [
            self::RESTOCK_SELLABLE, self::RESTOCK_GENERAL, self::QUARANTINE,
            self::DAMAGED, self::REJECT_RETURN, self::PARTIAL,
        ];
    }

    public static function isValid(?string $value): bool
    {
        return $value !== null && in_array($value, self::all(), true);
    }

    /**
     * Decisions that put units somewhere customers can buy from.
     *
     * @return string[]
     */
    public static function sellableDecisions(): array
    {
        return [self::RESTOCK_SELLABLE];
    }

    public static function putsStockOnSale(?string $value): bool
    {
        return $value === self::RESTOCK_SELLABLE;
    }

    /** Does this decision put anything into the ledger at all? */
    public static function createsStock(?string $value): bool
    {
        return $value !== null && $value !== self::REJECT_RETURN;
    }

    /**
     * Do the dispositions agree with the decision?
     *
     * This is what stops "decision: reject" arriving with three accepted
     * units attached to it. The decision is a summary of the numbers, and a
     * summary that disagrees with them is worse than no summary.
     *
     * @return array{ok: bool, reason: string}
     */
    public static function matchesDispositions(
        ?string $decision, int $accepted, int $quarantined, int $damaged, int $rejected
    ): array {
        if (!self::isValid($decision)) {
            return ['ok' => false, 'reason' => 'decision_invalid'];
        }

        $kinds = ($accepted > 0 ? 1 : 0) + ($quarantined > 0 ? 1 : 0)
            + ($damaged > 0 ? 1 : 0) + ($rejected > 0 ? 1 : 0);

        if ($kinds === 0) {
            return ['ok' => false, 'reason' => 'nothing_disposed'];
        }

        /* More than one destination is exactly what `partial` means. */
        if ($kinds > 1) {
            return $decision === self::PARTIAL
                ? ['ok' => true, 'reason' => 'partial_matches_several_destinations']
                : ['ok' => false, 'reason' => 'several_destinations_need_partial'];
        }

        if ($decision === self::PARTIAL) {
            return ['ok' => false, 'reason' => 'partial_needs_several_destinations'];
        }

        $expected = [
            self::RESTOCK_SELLABLE => $accepted > 0,
            self::RESTOCK_GENERAL => $accepted > 0,
            self::QUARANTINE => $quarantined > 0,
            self::DAMAGED => $damaged > 0,
            self::REJECT_RETURN => $rejected > 0,
        ];

        return ($expected[$decision] ?? false)
            ? ['ok' => true, 'reason' => 'decision_matches_dispositions']
            : ['ok' => false, 'reason' => 'decision_contradicts_dispositions'];
    }

    /** @return array<string, string> */
    public static function labels(): array
    {
        return [
            self::RESTOCK_SELLABLE => 'Back on sale',
            self::RESTOCK_GENERAL => 'Back in stock, not on sale',
            self::QUARANTINE => 'Quarantine',
            self::DAMAGED => 'Damaged',
            self::REJECT_RETURN => 'Return refused',
            self::PARTIAL => 'Split between destinations',
        ];
    }
}
