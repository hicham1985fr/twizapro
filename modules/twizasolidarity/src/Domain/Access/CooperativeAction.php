<?php
/**
 * TWIZA Solidarity — what a cooperative user is trying to DO, as a domain word.
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  SSP-1 ANSWERED `role × resource`. SSP-3B NEEDS `role × resource ×    │
 * │  action`, AND NOTHING WIDER.                                           │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * `CooperativeRole::mayReach()` can say "an operator may reach an offer". It
 * cannot say "an operator may edit a draft revision but may not submit it",
 * because reaching is not doing. That distinction is the whole of D2/D3, and
 * the governance review found no way to express it in the existing policy.
 *
 * WHY DOMAIN WORDS AND NOT HTTP VERBS
 *
 * `POST` is not a permission. Two operations arriving by the same method mean
 * different things to the business — submitting hands work to TWIZA, editing
 * does not — and an audit row saying `outcome=refused reason=insufficient_role`
 * is only readable if the action beside it is `submit_revision` rather than
 * `post`.
 *
 * WHY THIS IS NOT A REDESIGN
 *
 * `mayRead()`, `mayWrite()` and `mayList()` keep their exact SSP-1 semantics
 * and their exact answers; SSP-2's surface is unaffected. `mayPerform()` is an
 * additional question, and it is strictly narrower than `mayWrite()` — it can
 * only refuse where `mayWrite()` already permitted (ADR-214).
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Solidarity\Domain\Access;

final class CooperativeAction
{
    /** Look at a row that already exists. */
    public const VIEW = 'view';

    /** Bring a new row into existence. */
    public const CREATE = 'create';

    /** Change a row that is still the cooperative's to change. */
    public const EDIT = 'edit';

    /** Hand it to TWIZA. The moment the cooperative stops owning the decision. */
    public const SUBMIT = 'submit';

    /** Take it back before TWIZA has decided. Terminal for that attempt. */
    public const WITHDRAW = 'withdraw';

    /** @return string[] */
    public static function all(): array
    {
        return [self::VIEW, self::CREATE, self::EDIT, self::SUBMIT, self::WITHDRAW];
    }

    public static function isValid(?string $value): bool
    {
        return $value !== null && in_array($value, self::all(), true);
    }

    /**
     * The actions that change something.
     *
     * Used to assert that every one of them is audited, and that none of them
     * is ever reachable on a resource outside `writableResources()`.
     *
     * @return string[]
     */
    public static function mutating(): array
    {
        return [self::CREATE, self::EDIT, self::SUBMIT, self::WITHDRAW];
    }

    public static function isMutating(?string $value): bool
    {
        return self::isValid($value) && in_array($value, self::mutating(), true);
    }

    /**
     * The actions each role may perform, per resource.
     *
     * Absent means refused. A resource with no entry grants nothing to
     * anybody, so adding a resource type does not accidentally grant it —
     * which is the failure mode a default-allow matrix has.
     *
     * @return array<string, array<string, string[]>> resource → role → actions
     */
    public static function matrix(): array
    {
        return [
            OwnedResource::OFFER_REVISION => [
                /* D2 — an operator prepares the proposal and stops there.
                   Submitting commits the cooperative to a position in front
                   of TWIZA, and that is the owner's to take. */
                CooperativeRole::OPERATOR => [self::VIEW, self::CREATE, self::EDIT],

                /* D3 — the owner does everything the operator does, and the
                   two acts that speak for the cooperative. */
                CooperativeRole::OWNER => [
                    self::VIEW, self::CREATE, self::EDIT, self::SUBMIT, self::WITHDRAW,
                ],
            ],

            /* SSP-5. The same split, for the same reason: describing a
               product is preparation, and asking TWIZA to carry it speaks
               for the cooperative. `writableResources()` has listed this
               resource since SSP-1; this is the phase that activates it. */
            /* P17-D7.1 proposed owner-only; P17-D8.3 settled it (owner
               decision K), and BOTH roles may declare.

               ┌──────────────────────────────────────────────────────────┐
               │  THIS IS NOT THE SAME SHAPE AS THE OTHER RESOURCES, AND  │
               │  THAT IS THE POINT.                                      │
               │                                                          │
               │  Elsewhere the operator prepares and the owner commits,  │
               │  because SUBMIT speaks to TWIZA on the cooperative's     │
               │  behalf — a revision or a proposal is a negotiating      │
               │  position. Loading a van is not. It is the daily         │
               │  logistics work the operator role exists to do, and      │
               │  requiring an owner to sign for it would mean the person │
               │  holding the boxes cannot say they sent them.            │
               └──────────────────────────────────────────────────────────┘

               The governance did not move — it moved DIMENSION. Dispatch
               remains two-dimensional: the role permits the action, and
               TWIZA's per-cooperative `ts_stock_shipment:create` capability
               decides whether this cooperative may do it at all. That
               capability is off by default and stays the administrative
               switch. An operator whose cooperative has not been enabled
               is refused exactly as before.

               Note what did NOT widen: EDIT, SUBMIT and WITHDRAW remain
               absent for both roles, and no other resource changed. */
            OwnedResource::STOCK_SHIPMENT => [
                CooperativeRole::OPERATOR => [self::VIEW, self::CREATE],
                CooperativeRole::OWNER => [self::VIEW, self::CREATE],
            ],

            OwnedResource::PRODUCT_PROPOSAL => [
                CooperativeRole::OPERATOR => [self::VIEW, self::CREATE, self::EDIT],
                CooperativeRole::OWNER => [
                    self::VIEW, self::CREATE, self::EDIT, self::SUBMIT, self::WITHDRAW,
                ],
            ],

            /* SSP-2B — the vendor's own record.
               ┌──────────────────────────────────────────────────────────┐
               │  NO SPLIT HERE, AND THAT IS DELIBERATE.                   │
               └──────────────────────────────────────────────────────────┘

               Elsewhere the operator prepares and the owner commits, because
               submitting speaks to TWIZA on the cooperative's behalf. A
               telephone number does not speak to anybody: correcting it is
               housekeeping, and requiring the owner for it would mean a
               cooperative whose owner is away cannot fix a wrong number.

               The fields that DO carry weight — the legal name, the ICE, the
               region a future allocator will trust — are not made editable by
               this grant at all. They are proposed and reviewed
               (`ProfileFieldPolicy`, ADR-232), so `edit` here can only ever
               reach the harmless half.

               There is no CREATE: a cooperative is created by TWIZA, and no
               role has ever been able to make one. And no SUBMIT or WITHDRAW,
               because a profile is not a proposal — the review workflow lives
               on the change request, not on the record. */
            OwnedResource::COOPERATIVE => [
                CooperativeRole::OPERATOR => [self::VIEW, self::EDIT],
                CooperativeRole::OWNER => [self::VIEW, self::EDIT],
            ],

            /* ADR-300 — NO SPLIT, like the dispatch. Telling TWIZA the shelf is
               empty or the wool did not arrive is the daily work of whoever
               holds the shelf or the loom; requiring the owner for it would
               mean the person who saw the problem cannot say so. CREATE opens
               a conversation or adds a message to one. There is no EDIT and
               no WITHDRAW: a message said stays said. */
            OwnedResource::PARTNER_THREAD => [
                CooperativeRole::OPERATOR => [self::VIEW, self::CREATE],
                CooperativeRole::OWNER => [self::VIEW, self::CREATE],
            ],

            /* ADR-305 — NO SPLIT. Whoever met the producer sends the file;
               WITHDRAW takes back a file TWIZA has not opened yet. No EDIT:
               a corrected file is a new file, so what TWIZA read is what
               stays on record. */
            OwnedResource::PARTNER_REFERRAL => [
                CooperativeRole::OPERATOR => [self::VIEW, self::CREATE, self::WITHDRAW],
                CooperativeRole::OWNER => [self::VIEW, self::CREATE, self::WITHDRAW],
            ],

            /* ADR-306 — NO SPLIT, like the dispatch: whoever runs the workshop
               knows whether the wool is there. A later answer replaces an
               earlier one until TWIZA applies it, so there is no EDIT. */
            OwnedResource::SUPPLY_RESPONSE => [
                CooperativeRole::OPERATOR => [self::VIEW, self::CREATE],
                CooperativeRole::OWNER => [self::VIEW, self::CREATE],
            ],

            /* ADR-307 — NO SPLIT: whoever holds the shelf counts it and sees
               what is missing. No EDIT: a recount is a new count. */
            OwnedResource::POINT_REPORT => [
                CooperativeRole::OPERATOR => [self::VIEW, self::CREATE],
                CooperativeRole::OWNER => [self::VIEW, self::CREATE],
            ],

            /* ADR-309 — OWNER-ONLY to declare, like the bank details: « this is
               who makes it, here is my right to sell it » speaks for the
               business. A member reads it. */
            OwnedResource::OFFER_MAKER => [
                CooperativeRole::OPERATOR => [self::VIEW],
                CooperativeRole::OWNER => [self::VIEW, self::CREATE],
            ],

            /* ADR-310 — OWNER-ONLY to answer, like proposing terms: a price to
               TWIZA commits the business. WITHDRAW while the call is open. */
            OwnedResource::SUPPLY_CALL_ANSWER => [
                CooperativeRole::OPERATOR => [self::VIEW],
                CooperativeRole::OWNER => [self::VIEW, self::CREATE, self::WITHDRAW],
            ],

            /* ADR-312 — OWNER-ONLY, READ AND WRITE: an advance is money, and a
               member does not read the statements either (ADR-302). */
            OwnedResource::ADVANCE_REQUEST => [
                CooperativeRole::OWNER => [self::VIEW, self::CREATE, self::WITHDRAW],
            ],

            /* ADR-314 — OWNER-ONLY to declare, like the bank details: « this is
               our workshop » and « we accept no less than » speak for the
               business. A member reads both — the offer prices are already
               shown to members. */
            OwnedResource::PARTNER_WORKSHOP => [
                CooperativeRole::OPERATOR => [self::VIEW],
                CooperativeRole::OWNER => [self::VIEW, self::CREATE, self::WITHDRAW],
            ],
            OwnedResource::OFFER_FLOOR => [
                CooperativeRole::OPERATOR => [self::VIEW],
                CooperativeRole::OWNER => [self::VIEW, self::CREATE, self::WITHDRAW],
            ],

            /* ADR-315 — OWNER-ONLY, READ AND WRITE: what the link brought is
               money, like the statements. No WITHDRAW: TWIZA disables a link. */
            OwnedResource::SELLER_LINK => [
                CooperativeRole::OWNER => [self::VIEW, self::CREATE],
            ],

            /* ADR-318 — OWNER-ONLY to declare, like a workshop: « this is what
               we make » speaks for the business. A member reads it. */
            OwnedResource::PARTNER_SPECIALITY => [
                CooperativeRole::OPERATOR => [self::VIEW],
                CooperativeRole::OWNER => [self::VIEW, self::CREATE, self::WITHDRAW],
            ],
        ];
    }

    /**
     * The one question this class exists to answer.
     *
     * Fails closed on an unknown role, an unknown resource, an unknown action
     * and a resource nobody has been granted anything on.
     */
    public static function permits(string $role, string $resourceType, string $action): bool
    {
        if (!CooperativeRole::isValid($role) || !self::isValid($action)) {
            return false;
        }

        if (!OwnedResource::isKnown($resourceType)) {
            return false;
        }

        $matrix = self::matrix();

        if (!isset($matrix[$resourceType][$role])) {
            return false;
        }

        return in_array($action, $matrix[$resourceType][$role], true);
    }

    /**
     * Every resource this matrix speaks about.
     *
     * A test holds it against `CooperativeAccessPolicy::writableResources()`,
     * so an action can never be granted on something SSP may not write.
     *
     * @return string[]
     */
    public static function governedResources(): array
    {
        return array_keys(self::matrix());
    }

    /** @return array<string, string> */
    public static function labels(): array
    {
        return [
            self::VIEW => 'View',
            self::CREATE => 'Create',
            self::EDIT => 'Edit',
            self::SUBMIT => 'Submit for review',
            self::WITHDRAW => 'Withdraw',
        ];
    }
}
