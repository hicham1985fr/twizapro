<?php
/**
 * TWIZA Solidarity — who is EXPECTED to perform the fulfilment.
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  THIS IS THE FOURTH "MODE" IN THE CODEBASE AND IT IS NONE OF THE       │
 * │  OTHER THREE. Naming it carelessly would have been the whole defect:   │
 * │                                                                        │
 * │   SupplyMode          consignment / purchased / made_to_order          │
 * │                       → ON WHAT TERMS does TWIZA hold the goods        │
 * │   FulfillmentMode     store_pickup / home_delivery / immediate         │
 * │                       → HOW does the customer receive them             │
 * │   SalesChannel        online_web / kiosk / pos_counter / …             │
 * │                       → WHERE did the sale originate                   │
 * │   FulfilmentExecutionMode (this)                                       │
 * │                       → WHO is expected to carry it out                │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * WHY IT CANNOT BE DERIVED FROM ANY OF THEM
 *
 * The tempting shortcut is `made_to_order → direct_cooperative`, because both
 * sentences contain a cooperative doing something after an order exists. They
 * are still different questions: a cooperative can make goods to order and
 * ship them to a TWIZA warehouse for TWIZA to hand over. Supply terms say who
 * owns the goods while they wait; this says who stands at the counter.
 *
 * AND NOT FROM INVENTORY, EVER
 *
 * "A batch exists therefore TWIZA fulfils" and "no batch therefore the
 * cooperative fulfils" are both refused (ADR-260, carried forward). An empty
 * shelf is an operational accident; this is a commercial arrangement.
 *
 * WHAT IT IS NOT EVIDENCE OF
 *
 * A declared mode is an EXPECTATION. `FulfilmentExecution` (P17-D4) is the
 * evidence layer, and it still answers that no cooperative has ever executed
 * anything. A DIRECT_COOPERATIVE assignment does not mean a cooperative
 * fulfilled it, any more than a timetable means the train ran.
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Solidarity\Domain\Fulfillment;

use Twiza\Solidarity\Domain\Offer\SupplyMode;

final class FulfilmentExecutionMode
{
    public const VERSION = 'p17d61-fulfilment-execution-mode-1.0.0';

    /* ── the two governed modes ───────────────────────────────────────── */

    /**
     * Cooperative-provenance goods, physically at TWIZA, handed over by TWIZA.
     *
     * The path that exists today. Provenance still belongs to the cooperative
     * (P17-D5) — this says nothing about who owns the goods.
     */
    public const TWIZA_STOCK = 'twiza_stock';

    /**
     * The assigned cooperative prepares and hands over the order itself.
     *
     * DECLARABLE FROM TODAY, EXECUTABLE FROM NOWHERE. P17-D4 proved no
     * cooperative-facing fulfilment action exists, so an assignment may carry
     * this expectation while nothing can yet satisfy it — which is exactly why
     * expectation and evidence are separate layers.
     */
    public const DIRECT_COOPERATIVE = 'direct_cooperative';

    /** @return string[] */
    public static function all(): array
    {
        return [self::TWIZA_STOCK, self::DIRECT_COOPERATIVE];
    }

    public static function isValid(?string $value): bool
    {
        return $value !== null && in_array($value, self::all(), true);
    }

    /**
     * Is this a value the system will store?
     *
     * NULL is accepted here and means UNKNOWN — an offer that predates the
     * field and has never been declared. It is deliberately NOT the same as a
     * declared TWIZA_STOCK, because the current workflow happening to use
     * TWIZA stock is an observation about today, not a decision anybody made
     * about that offer.
     */
    public static function isStorable(?string $value): bool
    {
        return $value === null || self::isValid($value);
    }

    /** Has a mode actually been declared for this offer or assignment? */
    public static function isDeclared(?string $value): bool
    {
        return self::isValid($value);
    }

    /**
     * There is no default, and asking for one is the question to refuse.
     *
     * A SQL DEFAULT would let the schema choose the business model quietly,
     * and the first cooperative to leave the field blank would be enrolled in
     * an operational obligation nobody discussed (§11).
     */
    public static function hasDefault(): bool
    {
        return false;
    }

    /* ── the inferences that are forbidden ────────────────────────────── */

    /**
     * May the presence or absence of stock decide the mode?
     *
     * No, in either direction (ADR-260).
     */
    public static function mayInferFromStock(): bool
    {
        return false;
    }

    /**
     * May the SUPPLY MODE decide it?
     *
     * No — and this one deserves its own answer because it is the plausible
     * mistake. `made_to_order` and `direct_cooperative` share a shape, and a
     * single `if` would silently enrol every made-to-order cooperative in
     * doing its own deliveries.
     */
    public static function mayInferFromSupplyMode(?string $supplyMode): bool
    {
        return false;
    }

    /**
     * Are these two questions the same question?
     *
     * Never. Every combination is coherent: consignment stock handed over by
     * TWIZA, consignment stock handed over by the cooperative, made-to-order
     * shipped in for TWIZA to hand over, made-to-order handed over directly.
     */
    public static function isSameQuestionAsSupplyMode(): bool
    {
        return false;
    }

    /** Nor the sales channel: an online sale may be executed either way (§18). */
    public static function isSameQuestionAsSalesChannel(): bool
    {
        return false;
    }

    /** Nor the delivery method: `FulfillmentMode` says how, not who (§18). */
    public static function isSameQuestionAsDeliveryMethod(): bool
    {
        return false;
    }

    /**
     * Does declaring a mode prove the fulfilment happened that way?
     *
     * No. P17-D4's evidence layer is untouched by anything declared here
     * (§17), and this returns false so a caller reaching for a shortcut finds
     * the answer already written down.
     */
    public static function provesExecution(): bool
    {
        return false;
    }

    /* ── change semantics ─────────────────────────────────────────────── */

    /**
     * Does changing an offer's mode change what an existing assignment meant?
     *
     * No. The assignment carries its own snapshot, taken from the offer row
     * that was judged at the moment the assignment was accepted, and no later
     * edit reaches back (§20).
     */
    public static function offerChangeRewritesHistory(): bool
    {
        return false;
    }

    /**
     * Does an active assignment block an offer from changing its mode?
     *
     * No restriction is invented (§21). The minimum invariant is that history
     * keeps its own snapshot, and that is enforced by the snapshot existing —
     * not by forbidding the seller to change their commercial terms.
     */
    public static function activeAssignmentBlocksChange(): bool
    {
        return false;
    }

    /**
     * Is a difference between an assignment's snapshot and the offer's current
     * mode a fault?
     *
     * NO — and a diagnostic that called it one would report every legitimate
     * commercial change as an error until somebody switched the screen off
     * (§27). It is the historical record working.
     */
    public static function snapshotDivergenceIsFault(): bool
    {
        return false;
    }

    /* ── labels ───────────────────────────────────────────────────────── */

    /**
     * Neutral operational descriptions. No ranking, no "recommended" (§23).
     *
     * @return array<string,string>
     */
    public static function labels(): array
    {
        return [
            self::TWIZA_STOCK => 'TWIZA stock',
            self::DIRECT_COOPERATIVE => 'Direct cooperative',
        ];
    }

    /**
     * What a declared mode implies about supply compatibility (§22).
     *
     * ANALYSIS ONLY — nothing consumes this as an eligibility rule, because
     * P17-D6.1 is not the allocation phase and inventing an eligibility
     * condition to make the field feel useful is how a governed fact becomes
     * an accidental allocator (§15).
     */
    public static function expectsStockAtTwiza(?string $mode): bool
    {
        return $mode === self::TWIZA_STOCK;
    }

    /**
     * Does a mode currently gate assignment eligibility?
     *
     * No. Declared, governed, snapshotted — and consumed by no decision.
     */
    public static function affectsEligibility(): bool
    {
        return false;
    }

    /** Every supply mode remains compatible with every execution mode. */
    public static function isCoherentWithSupplyMode(?string $mode, ?string $supplyMode): bool
    {
        return self::isStorable($mode)
            && ($supplyMode === null || SupplyMode::isValid($supplyMode));
    }
}
