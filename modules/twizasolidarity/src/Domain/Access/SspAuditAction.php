<?php
/**
 * TWIZA Solidarity — the vocabulary of the SSP audit trail.
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  A CLOSED VOCABULARY. AN UNKNOWN ACTION IS STORED AS `unknown` RATHER  │
 * │  THAN REJECTED, BECAUSE AN AUDIT THAT REFUSES TO RECORD SOMETHING IS   │
 * │  WORSE THAN ONE THAT RECORDS IT IMPRECISELY.                           │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * SSP-1 records exactly two families: what happened to a membership, and what
 * happened when somebody tried to resolve a context. Nothing else exists to
 * record yet, and inventing action names for screens that do not exist would
 * produce a vocabulary nobody could validate.
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Solidarity\Domain\Access;

final class SspAuditAction
{
    /* ── Membership administration. Employee acts, in the back office. ── */

    public const MEMBERSHIP_GRANTED = 'membership.granted';
    public const MEMBERSHIP_ROLE_CHANGED = 'membership.role_changed';
    public const MEMBERSHIP_REVOKED = 'membership.revoked';
    public const MEMBERSHIP_RESTORED = 'membership.restored';

    /**
     * An employee invited a cooperative to sign in for the first time.
     *
     * Distinct from MEMBERSHIP_GRANTED, which says the tenant link exists.
     * A link is not an account: 194 of the 196 memberships pointed at a
     * customer whose address ended in `.invalid` and whose `active` flag was
     * 0, so nobody could sign in and nobody could be written to. This action
     * is the moment that stopped being true for one cooperative.
     *
     * Like every event in this table it carries NO email (SSP-2 §6) — the
     * customer id is the identity, and the address lives on the customer.
     */
    public const MEMBERSHIP_INVITED = 'membership.invited';

    /* ── Context resolution. The security-relevant half. ──────────────── */

    /** A context was resolved successfully. */
    public const CONTEXT_RESOLVED = 'context.resolved';

    /**
     * A context was refused.
     *
     * Recorded with the refusal reason, because the interesting question after
     * an incident is never "did anything fail" but "what failed, for whom, how
     * often, and starting when".
     */
    public const CONTEXT_DENIED = 'context.denied';

    /** An authorization decision refused access to a specific row. */
    public const ACCESS_DENIED = 'access.denied';

    /* ── SSP-3B — the first cooperative-facing writes ─────────────────── */

    public const REVISION_CREATED = 'offer_revision.created';
    public const REVISION_UPDATED = 'offer_revision.updated';
    public const REVISION_SUBMITTED = 'offer_revision.submitted';
    public const REVISION_WITHDRAWN = 'offer_revision.withdrawn';

    /**
     * A write a cooperative user asked for and did not get.
     *
     * One action for every refusal, with the reason carrying which — an
     * operator trying to submit, a stale revision, a foreign tenant. Refusals
     * are the rows an incident is actually read through, which is why SSP-1
     * gave this table an `outcome` column at all.
     */
    public const REVISION_REFUSED = 'offer_revision.refused';

    /* P17-D7 — a cooperative declaring that it has sent goods to TWIZA.
       DECLARED, not "shipped" and not "delivered": the trail records what
       the tenant asserted, and arrival is a later fact with a different
       witness. */
    public const DISPATCH_DECLARED = 'stock_shipment.declared';
    public const DISPATCH_REFUSED = 'stock_shipment.refused';

    /* ── SSP-5 — cooperative product proposals ───────────────────────── */

    public const PROPOSAL_CREATED = 'product_proposal.created';
    public const PROPOSAL_UPDATED = 'product_proposal.updated';
    public const PROPOSAL_SUBMITTED = 'product_proposal.submitted';
    public const PROPOSAL_WITHDRAWN = 'product_proposal.withdrawn';

    /**
     * A decision or a materialisation, by an employee.
     *
     * The SSP trail records the cooperative's actions and the refusals; an
     * employee decision is recorded HERE as well as on the proposal row
     * because it is the one event a cooperative can be told about and cannot
     * see the back office for.
     */
    public const PROPOSAL_REVIEWED = 'product_proposal.reviewed';
    public const PROPOSAL_MATERIALIZED = 'product_proposal.materialized';

    /** A proposal write a cooperative asked for and did not get. */
    public const PROPOSAL_REFUSED = 'product_proposal.refused';

    /* SSP-2B — the vendor foundation. Capability changes are TWIZA acts and
       carry an employee; profile acts are the cooperative's and carry a
       customer. The trail SSP-1 built distinguishes them already. */
    public const CAPABILITY_GRANTED = 'capability.granted';
    public const CAPABILITY_REVOKED = 'capability.revoked';
    public const CAPABILITY_RESET = 'capability.reset';
    public const CAPABILITY_REFUSED = 'capability.refused';
    public const PROFILE_UPDATED = 'profile.updated';
    public const PROFILE_CHANGE_REQUESTED = 'profile.change_requested';
    public const PROFILE_REFUSED = 'profile.refused';
    public const SPECIALISATION_ADDED = 'specialisation.added';
    public const SPECIALISATION_REMOVED = 'specialisation.removed';

    /* ADR-300 — a conversation with TWIZA. The partner OPENS and REPLIES;
       TWIZA replies, CLOSES and REOPENS. Only the fact is recorded — the
       words are in the thread, not in the trail. */
    public const THREAD_OPENED = 'partner_thread.opened';
    public const THREAD_REPLIED = 'partner_thread.replied';
    public const THREAD_REFUSED = 'partner_thread.refused';
    public const THREAD_CLOSED = 'partner_thread.closed';
    public const THREAD_REOPENED = 'partner_thread.reopened';

    /* ADR-301 — the profile, reviewed; a declaration; a document given and
       read. An employee approves, rejects and publishes; a member declares
       and downloads. */
    public const PROFILE_CHANGE_APPROVED = 'profile.change_approved';
    public const PROFILE_CHANGE_REJECTED = 'profile.change_rejected';
    public const DECLARATION_RECORDED = 'profile.declaration_recorded';
    public const DOCUMENT_PUBLISHED = 'document.published';
    public const DOCUMENT_WITHDRAWN = 'document.withdrawn';
    public const DOCUMENT_DOWNLOADED = 'document.downloaded';

    /* ADR-305 — a producer's file: sent, withdrawn or refused by the
       référenceur's side; opened and decided by an employee. */
    public const REFERRAL_SUBMITTED = 'referral.submitted';
    public const REFERRAL_WITHDRAWN = 'referral.withdrawn';
    public const REFERRAL_REFUSED = 'referral.refused';
    public const REFERRAL_REVIEW_STARTED = 'referral.review_started';
    public const REFERRAL_ACCEPTED = 'referral.accepted';
    public const REFERRAL_REJECTED = 'referral.rejected';
    public const REFERRAL_DUPLICATE = 'referral.duplicate';

    /* ADR-306 — a supplier answers a supply request; an employee applies it. */
    public const SUPPLY_RESPONDED = 'supply.responded';
    public const SUPPLY_RESPONSE_REFUSED = 'supply.response_refused';
    public const SUPPLY_RESPONSE_APPLIED = 'supply.response_applied';

    /* ADR-307 — a showroom partner's count and restock request, and TWIZA's handling. */
    public const POINT_COUNT_RECORDED = 'point.count_recorded';
    public const POINT_RESTOCK_REQUESTED = 'point.restock_requested';
    public const POINT_REPORT_REFUSED = 'point.report_refused';
    public const POINT_COUNT_REVIEWED = 'point.count_reviewed';
    public const POINT_RESTOCK_DECIDED = 'point.restock_decided';

    /* ADR-308 — an employee ends a producer's membership of a network. */
    public const NETWORK_LINK_ENDED = 'network.link_ended';

    /* ADR-309 — an intermediary declares an offer's maker; an employee decides. */
    public const MAKER_DECLARED = 'offer_maker.declared';
    public const MAKER_REFUSED = 'offer_maker.refused';
    public const MAKER_APPROVED = 'offer_maker.approved';
    public const MAKER_REJECTED = 'offer_maker.rejected';
    public const MAKER_PROOF_READ = 'offer_maker.proof_read';

    /* ADR-310 — a product put out: TWIZA opens and closes it, a producer answers. */
    public const SUPPLY_CALL_OPENED = 'supply_call.opened';
    public const SUPPLY_CALL_CLOSED = 'supply_call.closed';
    public const SUPPLY_CALL_ANSWERED = 'supply_call.answered';
    public const SUPPLY_CALL_ANSWER_WITHDRAWN = 'supply_call.answer_withdrawn';
    public const SUPPLY_CALL_ANSWER_REFUSED = 'supply_call.answer_refused';
    public const SUPPLY_CALL_ANSWER_ACCEPTED = 'supply_call.answer_accepted';
    public const SUPPLY_CALL_ANSWER_DECLINED = 'supply_call.answer_declined';

    /* ADR-312 — an advance: the producer asks, TWIZA decides, pays, deducts. */
    public const ADVANCE_REQUESTED = 'advance.requested';
    public const ADVANCE_WITHDRAWN = 'advance.withdrawn';
    public const ADVANCE_REFUSED = 'advance.refused';
    public const ADVANCE_APPROVED = 'advance.approved';
    public const ADVANCE_DECLINED = 'advance.declined';
    public const ADVANCE_PAID = 'advance.paid';
    public const ADVANCE_DEDUCTED = 'advance.deducted';

    /* ADR-314 — a production unit declares its workshop and its floor prices. */
    public const WORKSHOP_DECLARED = 'workshop.declared';
    public const WORKSHOP_WITHDRAWN = 'workshop.withdrawn';
    public const WORKSHOP_REFUSED = 'workshop.refused';
    public const WORKSHOP_VERIFIED = 'workshop.verified';
    public const WORKSHOP_REJECTED = 'workshop.rejected';
    public const FLOOR_DECLARED = 'offer_floor.declared';
    public const FLOOR_WITHDRAWN = 'offer_floor.withdrawn';
    public const FLOOR_REFUSED = 'offer_floor.refused';
    public const FLOOR_APPLIED = 'offer_floor.applied';
    public const FLOOR_REJECTED = 'offer_floor.rejected';

    /* ADR-315 — a revendeur's selling link. */
    public const SELLER_LINK_CREATED = 'seller_link.created';
    public const SELLER_LINK_REFUSED = 'seller_link.refused';
    public const SELLER_LINK_DISABLED = 'seller_link.disabled';

    /* ADR-318 — a producer's speciality. */
    public const SPECIALITY_DECLARED = 'speciality.declared';
    public const SPECIALITY_WITHDRAWN = 'speciality.withdrawn';
    public const SPECIALITY_REFUSED = 'speciality.refused';
    public const SPECIALITY_APPROVED = 'speciality.approved';
    public const SPECIALITY_REJECTED = 'speciality.rejected';

    /* ADR-322 — a point's weekly hours. */
    public const POINT_HOURS_REQUESTED = 'point.hours_requested';
    public const POINT_HOURS_DECIDED = 'point.hours_decided';

    /* 2026-10-11 — a partner asks for a badge from its space (twizabadges decides). */
    public const BADGE_REQUESTED = 'badge.requested';
    public const BADGE_REQUEST_WITHDRAWN = 'badge.request_withdrawn';
    public const BADGE_REQUEST_REFUSED = 'badge.request_refused';

    public const UNKNOWN = 'unknown';

    /** @return string[] */
    public static function all(): array
    {
        return [
            self::MEMBERSHIP_GRANTED,
            self::MEMBERSHIP_ROLE_CHANGED,
            self::MEMBERSHIP_REVOKED,
            self::MEMBERSHIP_RESTORED,
            self::MEMBERSHIP_INVITED,
            self::CONTEXT_RESOLVED,
            self::CONTEXT_DENIED,
            self::ACCESS_DENIED,
            self::REVISION_CREATED,
            self::REVISION_UPDATED,
            self::REVISION_SUBMITTED,
            self::REVISION_WITHDRAWN,
            self::REVISION_REFUSED,
            self::DISPATCH_DECLARED,
            self::DISPATCH_REFUSED,
            self::PROPOSAL_CREATED,
            self::PROPOSAL_UPDATED,
            self::PROPOSAL_SUBMITTED,
            self::PROPOSAL_WITHDRAWN,
            self::PROPOSAL_REVIEWED,
            self::PROPOSAL_MATERIALIZED,
            self::PROPOSAL_REFUSED,
            self::CAPABILITY_GRANTED,
            self::CAPABILITY_REVOKED,
            self::CAPABILITY_RESET,
            self::CAPABILITY_REFUSED,
            self::PROFILE_UPDATED,
            self::PROFILE_CHANGE_REQUESTED,
            self::PROFILE_REFUSED,
            self::SPECIALISATION_ADDED,
            self::SPECIALISATION_REMOVED,
            self::THREAD_OPENED,
            self::THREAD_REPLIED,
            self::THREAD_REFUSED,
            self::THREAD_CLOSED,
            self::THREAD_REOPENED,
            self::PROFILE_CHANGE_APPROVED,
            self::PROFILE_CHANGE_REJECTED,
            self::DECLARATION_RECORDED,
            self::DOCUMENT_PUBLISHED,
            self::DOCUMENT_WITHDRAWN,
            self::DOCUMENT_DOWNLOADED,
            self::REFERRAL_SUBMITTED,
            self::REFERRAL_WITHDRAWN,
            self::REFERRAL_REFUSED,
            self::REFERRAL_REVIEW_STARTED,
            self::REFERRAL_ACCEPTED,
            self::REFERRAL_REJECTED,
            self::REFERRAL_DUPLICATE,
            self::SUPPLY_RESPONDED,
            self::SUPPLY_RESPONSE_REFUSED,
            self::SUPPLY_RESPONSE_APPLIED,
            self::POINT_COUNT_RECORDED,
            self::POINT_RESTOCK_REQUESTED,
            self::POINT_REPORT_REFUSED,
            self::POINT_COUNT_REVIEWED,
            self::POINT_RESTOCK_DECIDED,
            self::NETWORK_LINK_ENDED,
            self::MAKER_DECLARED,
            self::MAKER_REFUSED,
            self::MAKER_APPROVED,
            self::MAKER_REJECTED,
            self::MAKER_PROOF_READ,
            self::SUPPLY_CALL_OPENED,
            self::SUPPLY_CALL_CLOSED,
            self::SUPPLY_CALL_ANSWERED,
            self::SUPPLY_CALL_ANSWER_WITHDRAWN,
            self::SUPPLY_CALL_ANSWER_REFUSED,
            self::SUPPLY_CALL_ANSWER_ACCEPTED,
            self::SUPPLY_CALL_ANSWER_DECLINED,
            self::ADVANCE_REQUESTED,
            self::ADVANCE_WITHDRAWN,
            self::ADVANCE_REFUSED,
            self::ADVANCE_APPROVED,
            self::ADVANCE_DECLINED,
            self::ADVANCE_PAID,
            self::ADVANCE_DEDUCTED,
            self::WORKSHOP_DECLARED,
            self::WORKSHOP_WITHDRAWN,
            self::WORKSHOP_REFUSED,
            self::WORKSHOP_VERIFIED,
            self::WORKSHOP_REJECTED,
            self::FLOOR_DECLARED,
            self::FLOOR_WITHDRAWN,
            self::FLOOR_REFUSED,
            self::FLOOR_APPLIED,
            self::FLOOR_REJECTED,
            self::SELLER_LINK_CREATED,
            self::SELLER_LINK_REFUSED,
            self::SELLER_LINK_DISABLED,
            self::SPECIALITY_DECLARED,
            self::SPECIALITY_WITHDRAWN,
            self::SPECIALITY_REFUSED,
            self::SPECIALITY_APPROVED,
            self::SPECIALITY_REJECTED,
            self::POINT_HOURS_REQUESTED,
            self::POINT_HOURS_DECIDED,
            self::BADGE_REQUESTED,
            self::BADGE_REQUEST_WITHDRAWN,
            self::BADGE_REQUEST_REFUSED,
            self::UNKNOWN,
        ];
    }

    public static function isValid(?string $value): bool
    {
        return $value !== null && in_array($value, self::all(), true);
    }

    /** Unknown input becomes `unknown`; the event is never lost. */
    public static function normalise(?string $value): string
    {
        return self::isValid($value) ? (string) $value : self::UNKNOWN;
    }

    /**
     * Actions an employee performs, as opposed to ones a visitor triggers.
     *
     * Used by the diagnostics to assert that a membership was never granted by
     * anything other than an employee.
     *
     * @return string[]
     */
    public static function employeeActions(): array
    {
        return [
            self::MEMBERSHIP_GRANTED,
            self::MEMBERSHIP_ROLE_CHANGED,
            self::MEMBERSHIP_REVOKED,
            self::MEMBERSHIP_RESTORED,
            self::MEMBERSHIP_INVITED,
        ];
    }

    /** @return array<string, string> */
    public static function labels(): array
    {
        return [
            self::MEMBERSHIP_GRANTED => 'Membership granted',
            self::MEMBERSHIP_ROLE_CHANGED => 'Role changed',
            self::MEMBERSHIP_REVOKED => 'Membership revoked',
            self::MEMBERSHIP_RESTORED => 'Membership restored',
            self::MEMBERSHIP_INVITED => 'Sign-in invitation sent',
            self::CONTEXT_RESOLVED => 'Context resolved',
            self::CONTEXT_DENIED => 'Context denied',
            self::ACCESS_DENIED => 'Access denied',
            self::REVISION_CREATED => 'Revision drafted',
            self::REVISION_UPDATED => 'Revision edited',
            self::REVISION_SUBMITTED => 'Revision submitted for review',
            self::REVISION_WITHDRAWN => 'Revision withdrawn',
            self::REVISION_REFUSED => 'Revision write refused',
            self::PROPOSAL_CREATED => 'Product proposal drafted',
            self::PROPOSAL_UPDATED => 'Product proposal edited',
            self::PROPOSAL_SUBMITTED => 'Product proposal submitted',
            self::PROPOSAL_WITHDRAWN => 'Product proposal withdrawn',
            self::PROPOSAL_REVIEWED => 'Product proposal reviewed',
            self::PROPOSAL_MATERIALIZED => 'Product proposal materialised',
            self::PROPOSAL_REFUSED => 'Product proposal write refused',
            self::THREAD_OPENED => 'Conversation opened',
            self::THREAD_REPLIED => 'Message added',
            self::THREAD_REFUSED => 'Message refused',
            self::THREAD_CLOSED => 'Conversation closed',
            self::THREAD_REOPENED => 'Conversation reopened',
            self::DISPATCH_DECLARED => 'Dispatch declared',
            self::DISPATCH_REFUSED => 'Dispatch refused',
            self::CAPABILITY_GRANTED => 'Permission granted by TWIZA',
            self::CAPABILITY_REVOKED => 'Permission withdrawn by TWIZA',
            self::CAPABILITY_RESET => 'Permission reset to the default',
            self::CAPABILITY_REFUSED => 'Action refused by a permission',
            self::PROFILE_UPDATED => 'Profile updated',
            self::PROFILE_CHANGE_REQUESTED => 'Profile change sent for review',
            self::PROFILE_REFUSED => 'Profile change refused',
            self::SPECIALISATION_ADDED => 'Specialisation added',
            self::SPECIALISATION_REMOVED => 'Specialisation removed',
            self::PROFILE_CHANGE_APPROVED => 'Profile change approved by TWIZA',
            self::PROFILE_CHANGE_REJECTED => 'Profile change rejected by TWIZA',
            self::DECLARATION_RECORDED => 'Declaration recorded',
            self::DOCUMENT_PUBLISHED => 'Document published by TWIZA',
            self::DOCUMENT_WITHDRAWN => 'Document withdrawn by TWIZA',
            self::DOCUMENT_DOWNLOADED => 'Document downloaded',
            self::REFERRAL_SUBMITTED => 'Producer file sent',
            self::REFERRAL_WITHDRAWN => 'Producer file withdrawn',
            self::REFERRAL_REFUSED => 'Producer file refused',
            self::REFERRAL_REVIEW_STARTED => 'Producer file opened by TWIZA',
            self::REFERRAL_ACCEPTED => 'Producer file accepted by TWIZA',
            self::REFERRAL_REJECTED => 'Producer file not accepted by TWIZA',
            self::REFERRAL_DUPLICATE => 'Producer file found already known',
            self::SUPPLY_RESPONDED => 'Supply request answered',
            self::SUPPLY_RESPONSE_REFUSED => 'Answer to a supply request refused',
            self::SUPPLY_RESPONSE_APPLIED => 'Answer recorded by TWIZA',
            self::POINT_COUNT_RECORDED => 'Shelf count sent',
            self::POINT_RESTOCK_REQUESTED => 'Restock requested',
            self::POINT_REPORT_REFUSED => 'Count or restock request refused',
            self::POINT_COUNT_REVIEWED => 'Shelf count checked by TWIZA',
            self::POINT_RESTOCK_DECIDED => 'Restock request answered by TWIZA',
            self::NETWORK_LINK_ENDED => 'Producer removed from the network by TWIZA',
            self::MAKER_DECLARED => 'Maker of a product declared',
            self::MAKER_REFUSED => 'Maker declaration refused',
            self::MAKER_APPROVED => 'Maker of a product recorded by TWIZA',
            self::MAKER_REJECTED => 'Maker declaration declined by TWIZA',
            self::MAKER_PROOF_READ => 'Proof of provenance opened by TWIZA',
            self::SUPPLY_CALL_OPENED => 'Product put out to producers by TWIZA',
            self::SUPPLY_CALL_CLOSED => 'Product call closed by TWIZA',
            self::SUPPLY_CALL_ANSWERED => 'Answer sent to a product call',
            self::SUPPLY_CALL_ANSWER_WITHDRAWN => 'Answer to a product call withdrawn',
            self::SUPPLY_CALL_ANSWER_REFUSED => 'Answer to a product call refused',
            self::SUPPLY_CALL_ANSWER_ACCEPTED => 'Answer accepted by TWIZA — offer created',
            self::SUPPLY_CALL_ANSWER_DECLINED => 'Answer not retained by TWIZA',
            self::ADVANCE_REQUESTED => 'Advance requested',
            self::ADVANCE_WITHDRAWN => 'Advance request withdrawn',
            self::ADVANCE_REFUSED => 'Advance request refused',
            self::ADVANCE_APPROVED => 'Advance approved by TWIZA',
            self::ADVANCE_DECLINED => 'Advance declined by TWIZA',
            self::ADVANCE_PAID => 'Advance payment recorded by TWIZA',
            self::ADVANCE_DEDUCTED => 'Advance deducted on a statement',
            self::WORKSHOP_DECLARED => 'Workshop declared',
            self::WORKSHOP_WITHDRAWN => 'Workshop declaration withdrawn',
            self::WORKSHOP_REFUSED => 'Workshop declaration refused',
            self::WORKSHOP_VERIFIED => 'Workshop checked by TWIZA',
            self::WORKSHOP_REJECTED => 'Workshop declaration not accepted by TWIZA',
            self::FLOOR_DECLARED => 'Lowest accepted price declared',
            self::FLOOR_WITHDRAWN => 'Lowest accepted price withdrawn',
            self::FLOOR_REFUSED => 'Lowest accepted price refused',
            self::FLOOR_APPLIED => 'Lowest accepted price applied by TWIZA',
            self::FLOOR_REJECTED => 'Lowest accepted price not applied by TWIZA',
            self::SELLER_LINK_CREATED => 'Selling link created',
            self::SELLER_LINK_REFUSED => 'Selling link refused',
            self::SELLER_LINK_DISABLED => 'Selling link disabled by TWIZA',
            self::SPECIALITY_DECLARED => 'Speciality declared',
            self::SPECIALITY_WITHDRAWN => 'Speciality declaration withdrawn',
            self::SPECIALITY_REFUSED => 'Speciality declaration refused',
            self::SPECIALITY_APPROVED => 'Speciality approved by TWIZA',
            self::SPECIALITY_REJECTED => 'Speciality not accepted by TWIZA',
            self::POINT_HOURS_REQUESTED => 'Opening hours proposed',
            self::POINT_HOURS_DECIDED => 'Opening hours decided by TWIZA',
            self::BADGE_REQUESTED => 'Badge requested',
            self::BADGE_REQUEST_WITHDRAWN => 'Badge request withdrawn',
            self::BADGE_REQUEST_REFUSED => 'Badge request refused',
            self::UNKNOWN => 'Unknown',
        ];
    }
}
