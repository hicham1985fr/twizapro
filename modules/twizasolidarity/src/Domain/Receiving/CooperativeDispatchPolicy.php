<?php
/**
 * TWIZA Solidarity — when a cooperative may declare a dispatch of its own goods.
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  A DISPATCH IS A DECLARATION, NOT AN ARRIVAL.                          │
 * │                                                                        │
 * │  What a cooperative asserts here is "I have sent these goods". It is   │
 * │  not evidence that a carrier collected anything, that the boxes        │
 * │  reached a TWIZA warehouse, or that TWIZA accepted them. Those are     │
 * │  three later facts with three different witnesses, and the existing    │
 * │  receiving model already records each one separately.                  │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * WHY THIS IS A POLICY AND NOT A SERVICE
 *
 * Every rule below is a pure question about values the caller has ALREADY
 * established server-side. Nothing here reads a request, looks up a row or
 * trusts an id — a policy that does its own lookups is one whose caller can be
 * fooled into passing the wrong thing (the ADR-263 lesson).
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Solidarity\Domain\Receiving;

final class CooperativeDispatchPolicy
{
    public const VERSION = 'p17d7-cooperative-dispatch-1.0.0';

    /* ── refusal reasons, each its own sentence ───────────────────────── */

    public const REFUSED_NO_TENANT = 'refused_no_tenant';
    public const REFUSED_NOT_OWN_OFFER = 'refused_not_own_offer';
    public const REFUSED_OFFER_UNUSABLE = 'refused_offer_unusable';
    public const REFUSED_NO_DESTINATION = 'refused_no_destination';
    public const REFUSED_DESTINATION_UNUSABLE = 'refused_destination_unusable';
    public const REFUSED_QUANTITY = 'refused_quantity';

    /* P17-D7.1 — the cooperative is real, the offer is theirs, and TWIZA
       has still not switched dispatching on for them. Its own reason,
       because "you may not do this yet" and "that is not your offer" must
       not read alike. */
    public const REFUSED_NO_CAPABILITY = 'refused_no_capability';

    /**
     * May this cooperative declare a dispatch of this offer's goods?
     *
     * @param int      $tenantCooperative  FROM THE AUTHENTICATED CONTEXT ONLY
     * @param int|null $offerCooperative   the offer's owner, READ FROM THE OFFER ROW
     * @param bool     $offerUsable        the offer exists and is active
     * @param int      $destinationPoint   the sales point named by the request
     * @param bool     $destinationUsable  that point exists, is active, receives stock
     * @param int      $quantity           units declared
     *
     * @return string|null the refusal reason, or null when it is permitted
     */
    public static function refuse(
        int $tenantCooperative,
        ?int $offerCooperative,
        bool $offerUsable,
        int $destinationPoint,
        bool $destinationUsable,
        int $quantity
    ): ?string {
        if ($tenantCooperative <= 0) {
            return self::REFUSED_NO_TENANT;
        }

        /* ┌──────────────────────────────────────────────────────────┐
           │  THE TENANT BOUNDARY.                                    │
           │                                                          │
           │  The offer's cooperative is read from the OFFER ROW and  │
           │  compared to the cooperative the SESSION resolved. A     │
           │  posted cooperative id never reaches this comparison,    │
           │  because neither side of it comes from the request.      │
           └──────────────────────────────────────────────────────────┘ */
        if ($offerCooperative === null || $offerCooperative <= 0
            || $offerCooperative !== $tenantCooperative) {
            return self::REFUSED_NOT_OWN_OFFER;
        }

        if (!$offerUsable) {
            return self::REFUSED_OFFER_UNUSABLE;
        }

        if ($destinationPoint <= 0) {
            return self::REFUSED_NO_DESTINATION;
        }

        if (!$destinationUsable) {
            return self::REFUSED_DESTINATION_UNUSABLE;
        }

        /* Zero is not a dispatch, and a negative one is a return wearing the
           wrong form. Neither is silently corrected. */
        if ($quantity < 1) {
            return self::REFUSED_QUANTITY;
        }

        return null;
    }

    /* ── what a dispatch does NOT prove (§15) ─────────────────────────── */

    /** Does declaring a dispatch prove a carrier collected anything? */
    public static function provesHandover(): bool
    {
        return false;
    }

    /** Does it prove the goods reached TWIZA? */
    public static function provesArrival(): bool
    {
        return false;
    }

    /** Does it prove TWIZA accepted them into stock? */
    public static function provesReception(): bool
    {
        return false;
    }

    /**
     * Does the cooperative user who declared it become the supply owner?
     *
     * No. The authenticated member is a RECORDER; the cooperative is the
     * supply provenance. Collapsing them would make a shared account able to
     * change whose goods these are (§15).
     */
    public static function recorderIsSupplyOwner(): bool
    {
        return false;
    }

    /* ── immutability after dispatch (§9) ─────────────────────────────── */

    /**
     * Fields that must not change once the declaration has left DRAFT.
     *
     * @return string[]
     */
    public static function frozenFields(): array
    {
        return ['id_ts_cooperative', 'id_ts_sales_point',
            'id_ts_cooperative_product_offer', 'expected_quantity', 'shipped_at'];
    }

    /**
     * May the declaration still be edited in this status?
     *
     * Only in DRAFT. After that a correction is a governed transition —
     * cancellation, or the remainder closure the model already has — because
     * an UPDATE in place would let a declaration quietly become whatever the
     * arriving quantity turned out to be, and the discrepancy between the two
     * is the whole point of recording both.
     */
    public static function isEditable(?string $status): bool
    {
        return $status === ShipmentStatus::DRAFT;
    }

    /**
     * The status a cooperative's own declaration enters when submitted.
     *
     * EXPECTED, not IN_TRANSIT and not ARRIVED: the cooperative is announcing
     * an intention TWIZA can plan around. Claiming transit would assert a
     * carrier event nobody witnessed, and claiming arrival would let the
     * sender decide that TWIZA has received something.
     */
    public static function submittedStatus(): string
    {
        return ShipmentStatus::EXPECTED;
    }

    /**
     * May a cooperative move its declaration into a received state?
     *
     * Never. Reception is TWIZA's to record.
     */
    public static function mayDeclareReception(): bool
    {
        return false;
    }

    /* ── the firewalls this phase must not breach (§13) ───────────────── */

    /**
     * Does dispatching change the fulfilment execution mode?
     *
     * No. Goods moving toward TWIZA is a physical event; the execution mode is
     * a commercial declaration (ADR-264). "The cooperative can dispatch,
     * therefore it fulfils directly" and "stock is at TWIZA, therefore TWIZA
     * fulfils" are the same mistake pointing in two directions.
     */
    public static function affectsFulfilmentExecutionMode(): bool
    {
        return false;
    }

    /** Nor the supply terms, nor the channel the goods will eventually sell on. */
    public static function affectsSupplyMode(): bool
    {
        return false;
    }

    public static function affectsSalesChannel(): bool
    {
        return false;
    }

    /**
     * Does a dispatch make its cooperative more or less eligible for anything?
     *
     * No. This phase moves stock; it does not decide who deserves an order.
     */
    public static function affectsEligibility(): bool
    {
        return false;
    }
}
