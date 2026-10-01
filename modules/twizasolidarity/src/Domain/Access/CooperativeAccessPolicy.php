<?php
/**
 * TWIZA Solidarity — the one place that answers "may this actor touch this row".
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  PURE. NO DATABASE, NO SESSION, NO SUPERGLOBAL, NO PRESTASHOP CLASS.   │
 * │  EVERY DECISION IS A FUNCTION OF ITS ARGUMENTS, SO EVERY DECISION CAN  │
 * │  BE TESTED WITHOUT A STORE.                                            │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * THE ORDER OF THE QUESTIONS IS THE DESIGN
 *
 *   1. Is there a context at all?          — no  ⇒ refuse, and stop
 *   2. Is the resource type classified?    — no  ⇒ refuse, and stop
 *   3. Is it cooperative-owned?            — no  ⇒ refuse or defer, per class
 *   4. Does the row's owner match?         — no  ⇒ refuse
 *   5. Does the role reach it?             — no  ⇒ refuse
 *
 * Nothing short-circuits to a grant. Every path that returns `true` has passed
 * all five, and the only argument that can make step 4 pass is the owner id
 * *read from the row*, never one supplied by a caller.
 *
 * WHY THE ROW'S OWNER IS AN ARGUMENT
 *
 * Because the alternative is worse. If this class fetched the row itself it
 * would need a database, and a policy with a database is a policy nobody tests
 * exhaustively. Passing the owner in makes the repository responsible for
 * reading it and this class responsible for judging it — and makes the wrong
 * call impossible to write by accident, because there is no overload that omits
 * the owner.
 *
 * WHAT THIS CLASS DELIBERATELY CANNOT DO
 *
 * It cannot grant a write to a ledger, receiving, reservation, fulfilment,
 * settlement, return or publication row, because `mayWrite()` consults
 * `writableResources()` — a list of two entries, both of them SSP's own — and
 * refuses everything else regardless of role (ADR-204).
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Solidarity\Domain\Access;

final class CooperativeAccessPolicy
{
    public const VERSION = 'SSP_ACCESS_POLICY_V1';

    /* ── Refusal codes, returned so a caller can branch and an auditor read ── */

    public const REFUSED_NO_CONTEXT = 'no_context';
    public const REFUSED_UNKNOWN_RESOURCE = 'unknown_resource_type';
    public const REFUSED_NOT_COOPERATIVE_SCOPED = 'not_cooperative_scoped';
    public const REFUSED_EMPLOYEE_ONLY = 'employee_only';
    public const REFUSED_NOT_YET_EXPOSED = 'not_yet_exposed';
    public const REFUSED_FOREIGN_TENANT = 'foreign_tenant';
    public const REFUSED_ROLE = 'insufficient_role';
    public const REFUSED_READ_ONLY = 'read_only_from_ssp';
    public const REFUSED_UNOWNED_ROW = 'row_has_no_owner';

    /** The action is not a word this policy knows (SSP-3B). */
    public const REFUSED_UNKNOWN_ACTION = 'unknown_action';

    /** The role may reach the resource, but not do THIS to it (SSP-3B, D2/D3). */
    public const REFUSED_ACTION_NOT_PERMITTED = 'action_not_permitted_for_role';

    /**
     * The only resources a cooperative may ever write from the SSP surface.
     *
     * Two entries. Both are SSP's own, neither is in the ledger, and neither
     * exists yet — the offer draft arrives in SSP-3 and the proposal in SSP-5.
     * The list is here now so that "what may SSP write" has one answer from the
     * first line of the first phase (ADR-204).
     *
     * @return string[]
     */
    public static function writableResources(): array
    {
        return [
            OwnedResource::OFFER,

            /* SSP-3B. The offer itself still has no cooperative-facing writer:
               a cooperative writes a REVISION, and TWIZA promotes it (ADR-213). */
            OwnedResource::OFFER_REVISION,

            OwnedResource::PRODUCT_PROPOSAL,

            /* P17-D7.1 — a dispatch declaration. Writable because the
               cooperative is the party asserting it sent goods; the write
               creates a DOCUMENT and never a stock row, which is the whole
               reason it can be exposed to a tenant at all (ADR-265). */
            OwnedResource::STOCK_SHIPMENT,

            /* SSP-2B. The vendor's OWN record — and only the harmless half of
               it. `ProfileFieldPolicy` is the second narrowing: `status`,
               `verification_status`, `active`, `code` and the geography a
               future allocator will trust are not reachable by any writer a
               cooperative can call, so listing the resource here grants a
               telephone number and a description, not a governance state
               (ADR-232).

               This is the fourth entry, and the first added since SSP-3B. It
               is a deliberate widening of the write surface and is recorded
               as one. */
            OwnedResource::COOPERATIVE,

            /* ADR-300. A conversation with TWIZA. The SIXTH entry, and like
               the dispatch it creates a DOCUMENT — words addressed to TWIZA —
               never a stock, offer or settlement row. A reported stockout
               withdraws nothing: TWIZA reads it and decides. */
            OwnedResource::PARTNER_THREAD,

            /* ADR-305. A producer's file from a référenceur. The SEVENTH
               entry: words and a phone number addressed to TWIZA. It creates
               no partner and records no referral — an employee does both,
               after reading it. */
            OwnedResource::PARTNER_REFERRAL,

            /* ADR-306. A supplier's answer to a supply request. The EIGHTH
               entry, and still a document: the assignment row is written by
               an employee applying it, never by the partner (SSP-6 stays
               closed on the order chain). */
            OwnedResource::SUPPLY_RESPONSE,

            /* ADR-307. What a showroom partner counted on its shelves, and
               what it asks to have restocked. The NINTH entry: documents an
               employee reviews or takes into a replenishment; the ledger
               stays an employee's to write (ADR-204). */
            OwnedResource::POINT_REPORT,

            /* ADR-309. An intermediary names the maker of an offer's product and
               shows the proof of its provenance. The TENTH entry: a document an
               employee checks before writing the maker onto the offer. */
            OwnedResource::OFFER_MAKER,

            /* ADR-310. A producer's price, lead time, capacity and quantity for a
               product TWIZA put out to it. The ELEVENTH entry: an answer an
               employee accepts into a DRAFT offer, which then takes the usual
               approval path. */
            OwnedResource::SUPPLY_CALL_ANSWER,

            /* ADR-312. An artisan's or a production unit's request for an
               advance against what TWIZA asked it for. The TWELFTH entry: a
               request an employee decides, pays by hand and deducts on a
               statement. */
            OwnedResource::ADVANCE_REQUEST,

            /* ADR-314. A production unit's workshop — the place, equipment and
               people — which an employee checks. The THIRTEENTH entry. */
            OwnedResource::PARTNER_WORKSHOP,

            /* ADR-314. The lowest price a production unit accepts on one of its
               offers, which an employee applies to the offer. The FOURTEENTH. */
            OwnedResource::OFFER_FLOOR,

            /* ADR-315. A revendeur's selling link: asking for its code. The
               FIFTEENTH entry, and the only one no employee applies — a code
               commits nothing; the commission needs a signed agreement. */
            OwnedResource::SELLER_LINK,

            /* ADR-318. A producer's speciality — a catalogue category it adds
               or removes. The SIXTEENTH entry: a declaration an employee
               approves before it counts. */
            OwnedResource::PARTNER_SPECIALITY,
        ];
    }

    /**
     * Resources SSP may never write, whatever a future phase decides.
     *
     * Stated positively as well as by omission, because "not in the allow list"
     * and "explicitly forbidden" read the same in code and very differently in
     * a review.
     *
     * @return string[]
     */
    public static function neverWritableResources(): array
    {
        return [
            OwnedResource::STOCK_BATCH,
            OwnedResource::STOCK_MOVEMENT,
            OwnedResource::RESERVATION,
            OwnedResource::FULFILLMENT,
            OwnedResource::SETTLEMENT,
            OwnedResource::RETURN_CASE,
            OwnedResource::PUBLICATION,
            OwnedResource::PARITY_SNAPSHOT,
            OwnedResource::CATALOGUE_PRODUCT,
            OwnedResource::RECEIVING_SESSION,
            OwnedResource::REPLENISHMENT,
            OwnedResource::OFFER_PRICE_HISTORY,
            OwnedResource::COOPERATIVE_USER,
            OwnedResource::SSP_AUDIT_EVENT,
        ];
    }

    /**
     * May this context READ this row?
     *
     * `$rowOwnerId` is the cooperative found ON THE ROW. Pass 0 when the row
     * genuinely has no owner; do not pass the context's own id to "make it
     * work", which is the one mistake this signature exists to make visible.
     *
     * @return array{allowed: bool, reason: string}
     */
    public static function mayRead(CooperativeContext $context, string $resourceType, int $rowOwnerId): array
    {
        $gate = self::gate($context, $resourceType);

        if ($gate !== null) {
            return $gate;
        }

        if ($rowOwnerId < 1) {
            return self::no(self::REFUSED_UNOWNED_ROW);
        }

        if ($rowOwnerId !== $context->idCooperative()) {
            return self::no(self::REFUSED_FOREIGN_TENANT);
        }

        if (!CooperativeRole::mayReach($context->role(), $resourceType)) {
            return self::no(self::REFUSED_ROLE);
        }

        return ['allowed' => true, 'reason' => ''];
    }

    /**
     * May this context WRITE this row?
     *
     * Everything `mayRead()` requires, plus membership of the two-entry
     * writable list. A role never widens this: an owner is refused a ledger
     * write for exactly the same reason an operator is.
     *
     * @return array{allowed: bool, reason: string}
     */
    public static function mayWrite(CooperativeContext $context, string $resourceType, int $rowOwnerId): array
    {
        if (in_array($resourceType, self::neverWritableResources(), true)
            || !in_array($resourceType, self::writableResources(), true)) {
            /* Checked BEFORE the read gate, so the refusal reason names the
               real objection. Telling somebody their role is insufficient to
               write a stock movement would imply a bigger role would do. */
            return self::no(self::REFUSED_READ_ONLY);
        }

        return self::mayRead($context, $resourceType, $rowOwnerId);
    }

    /**
     * May this actor perform THIS action on this row? (SSP-3B)
     *
     * ┌──────────────────────────────────────────────────────────────────┐
     * │  STRICTLY NARROWER THAN mayWrite(). IT CAN ONLY REFUSE FURTHER.  │
     * └──────────────────────────────────────────────────────────────────┘
     *
     * `mayWrite()` answers "may SSP write this kind of thing, and does this
     * actor own this row". It cannot answer "may an operator submit", because
     * reaching a resource is not doing a particular thing to it — the gap the
     * SSP-3B governance review found and D3 forbade papering over with
     * controller conditionals.
     *
     * This runs the whole of `mayWrite()` first and then asks one more
     * question, so no path exists where an action grants something the
     * resource gate would have refused. SSP-1 and SSP-2 call the older
     * methods and their answers are unchanged (ADR-214).
     *
     * A mutating action on a row the cooperative does not own is refused as
     * `foreign_tenant` by the inherited check, before the role is even
     * consulted — a caller must never learn from a refusal reason that
     * somebody else's row exists.
     *
     * @return array{allowed: bool, reason: string}
     */
    public static function mayPerform(
        CooperativeContext $context,
        string $resourceType,
        string $action,
        int $rowOwnerId
    ): array {
        if (!CooperativeAction::isValid($action)) {
            return self::no(self::REFUSED_UNKNOWN_ACTION);
        }

        /* A non-mutating look is a read; a mutating one must clear the write
           gate as well. Routing VIEW through mayWrite() would refuse a
           perfectly ordinary read of a resource SSP may not write. */
        $inherited = CooperativeAction::isMutating($action)
            ? self::mayWrite($context, $resourceType, $rowOwnerId)
            : self::mayRead($context, $resourceType, $rowOwnerId);

        if (!$inherited['allowed']) {
            return $inherited;
        }

        if (!CooperativeAction::permits($context->role(), $resourceType, $action)) {
            return self::no(self::REFUSED_ACTION_NOT_PERMITTED);
        }

        return ['allowed' => true, 'reason' => ''];
    }

    /**
     * The same question for an action that has no row yet.
     *
     * `create` cannot name an owner, so it is scoped to the context's own
     * cooperative by construction rather than by checking one. The caller
     * still has to prove the PARENT it is creating under belongs to the
     * tenant, and `mayPerform()` on the parent is how it does that.
     *
     * @return array{allowed: bool, reason: string}
     */
    public static function mayCreate(CooperativeContext $context, string $resourceType): array
    {
        return self::mayPerform(
            $context, $resourceType, CooperativeAction::CREATE, self::scopeValue($context));
    }

    /**
     * May this context list rows of this type at all?
     *
     * Answered before any query is built, so a refused listing never becomes a
     * SELECT that somebody later forgets to scope.
     *
     * @return array{allowed: bool, reason: string}
     */
    public static function mayList(CooperativeContext $context, string $resourceType): array
    {
        $gate = self::gate($context, $resourceType);

        if ($gate !== null) {
            return $gate;
        }

        if (!CooperativeRole::mayReach($context->role(), $resourceType)) {
            return self::no(self::REFUSED_ROLE);
        }

        return ['allowed' => true, 'reason' => ''];
    }

    /**
     * The scoping value a repository must put in its WHERE clause.
     *
     * Returns 0 for a refused context, and 0 is not a cooperative id — so a
     * repository that uses this without checking produces an empty result set
     * rather than an unscoped one. Failing closed is the default even when the
     * caller is careless.
     */
    public static function scopeValue(CooperativeContext $context): int
    {
        return $context->isGranted() ? $context->idCooperative() : 0;
    }

    /**
     * Steps 1 to 3, shared by read, write and list.
     *
     * Returns null when the gate is passed, which is the one case where the
     * caller continues. Returning a refusal or null rather than a bool keeps
     * the reason attached to the decision that produced it.
     *
     * @return array{allowed: bool, reason: string}|null
     */
    private static function gate(CooperativeContext $context, string $resourceType): ?array
    {
        if (!$context->isGranted()) {
            return self::no(self::REFUSED_NO_CONTEXT);
        }

        if (!OwnedResource::isKnown($resourceType)) {
            return self::no(self::REFUSED_UNKNOWN_RESOURCE);
        }

        $class = OwnedResource::classOf($resourceType);

        if ($class === OwnedResource::CLASS_EMPLOYEE) {
            return self::no(self::REFUSED_EMPLOYEE_ONLY);
        }

        if ($class === OwnedResource::CLASS_UNEXPOSED) {
            return self::no(self::REFUSED_NOT_YET_EXPOSED);
        }

        if ($class !== OwnedResource::CLASS_OWNED) {
            /* Global and reference data are not refused because they are
               secret — they are refused *by this policy*, which only answers
               tenant questions. Whatever shows a catalogue product to the
               public shows it here too, through its own rules. */
            return self::no(self::REFUSED_NOT_COOPERATIVE_SCOPED);
        }

        return null;
    }

    /** @return array{allowed: bool, reason: string} */
    private static function no(string $reason): array
    {
        return ['allowed' => false, 'reason' => $reason];
    }

    /** @return array<string, string> */
    public static function describe(): array
    {
        return [
            'version' => self::VERSION,
            'grants' => 'Reading a cooperative-owned row whose owner equals the resolved context, when the role reaches it.',
            'writes' => 'Only ' . implode(', ', self::writableResources())
                . ' — and of those only the revision has a cooperative-facing writer today.',
            'actions' => 'mayPerform() adds role × resource × action on top of mayWrite(). '
                . 'It can only refuse further, never grant more (ADR-214).',
            'never' => 'Ledger, receiving, reservation, fulfilment, settlement, return, publication, parity, catalogue product.',
            'fails_closed' => 'An unknown resource type, an unknown action, an unowned row and a refused context all deny.',
            'not_authorization' => 'A client-supplied identifier may name a row. It can never establish the context that judges it.',
        ];
    }
}
