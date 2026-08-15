<?php
/**
 * TWIZA Solidarity — a reason does not name a party. This is where that holds.
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  FALSE ATTRIBUTION IS MORE DANGEROUS THAN MISSING ATTRIBUTION.         │
 * │                                                                        │
 * │  A seller who loses allocation priority because an operator picked a   │
 * │  vague cancellation reason has been penalised by a dropdown. A seller  │
 * │  whose record says UNDETERMINED has merely not been measured yet, and  │
 * │  that is recoverable. So every ambiguity resolves to UNDETERMINED.     │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * WHAT THIS CLASS REFUSES TO DO
 *
 * It never maps a reason to a party on its own. `delivery_failed` does not
 * convict the carrier: this store holds 0 tracking numbers, so nothing
 * distinguishes a carrier that failed from an address that was wrong from a
 * customer who was out. `customer_refused` does not convict the customer by
 * the reason alone either — it becomes attributable only when the evidence
 * says the customer themselves said so.
 *
 * NO REASON IN THIS TAXONOMY CAN EVER YIELD `SELLER`. Not one. This store has
 * no traversable path from an order to a cooperative, so a seller cannot be
 * identified at the moment of cancellation, and `AttributionPolicy` would
 * refuse the attribution even if something here proposed it.
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Solidarity\Domain\Reason;

use Twiza\Solidarity\Domain\Outcome\AttributionEvidence;
use Twiza\Solidarity\Domain\Outcome\AttributionParty;

final class ReasonPartyPolicy
{
    public const VERSION = 'p17b1r-reason-party-1.0.0';

    /**
     * The ONLY combinations that may support a named party.
     *
     * Read as: "reason X, learned in way Y, may support party Z". Everything
     * absent from this table yields UNDETERMINED — the table is a whitelist,
     * not a set of hints, so a new reason code added later names nobody until
     * somebody governs it deliberately.
     *
     * @var array<string,array<string,string>>
     */
    private const SUPPORTED = [
        /* The store's own event log shows the contact attempts, so this is a
           workflow fact rather than a recollection. An operator merely SAYING
           the customer was unreachable is not in this table. */
        CancellationReason::CUSTOMER_UNREACHABLE => [
            ReasonEvidenceKind::WORKFLOW_FACT => AttributionParty::CUSTOMER,
        ],

        /* Only the customer's own statement supports it. An operator's
           impression that the customer "did not really want it" does not. */
        CancellationReason::CUSTOMER_REFUSED => [
            ReasonEvidenceKind::CUSTOMER_STATEMENT => AttributionParty::CUSTOMER,
        ],

        /* A duplicate is void: nobody is answerable, and the system can
           demonstrate it. This is the one entry that resolves to NONE rather
           than to a party — matching state 16's activated mapping, which the
           owner approved in P17-B.1A on exactly this reasoning. */
        CancellationReason::DUPLICATE_ORDER => [
            ReasonEvidenceKind::SYSTEM_FACT => AttributionParty::NOT_APPLICABLE,
        ],

        /* DELIVERY_FAILED and INVALID_CONTACT appear nowhere.
           A failed delivery could be the carrier, the address or the customer,
           and this store cannot tell them apart. An unusable telephone number
           could have been mistyped by the operator who is now recording it.
           Both stay UNDETERMINED until evidence exists that separates them.
           OTHER appears nowhere by construction: a free-text note is not
           structured evidence and must never decide a party. */
    ];

    /**
     * The party this reason and evidence may support — or UNDETERMINED.
     *
     * Returns a PROPOSAL. `AttributionPolicy::settle()` still has the final
     * word, and remains the only thing that may grant SELLER.
     */
    public static function proposedParty(?string $reason, ?string $evidenceKind): string
    {
        if (!CancellationReason::isValid($reason)
            || !ReasonEvidenceKind::isValid($evidenceKind)) {
            return AttributionParty::UNDETERMINED;
        }

        return self::SUPPORTED[$reason][$evidenceKind] ?? AttributionParty::UNDETERMINED;
    }

    /**
     * The evidence level this combination earns.
     *
     * A combination the table does not support earns INSUFFICIENT no matter
     * how strong the evidence kind is on its own — being certain that an
     * operator observed something is not being certain what it means.
     */
    public static function evidenceLevel(?string $reason, ?string $evidenceKind): string
    {
        if (self::proposedParty($reason, $evidenceKind) === AttributionParty::UNDETERMINED) {
            return AttributionEvidence::INSUFFICIENT;
        }

        $party = self::proposedParty($reason, $evidenceKind);
        $ceiling = ReasonEvidenceKind::strengthCeiling($evidenceKind);

        /* Asserting that NOBODY is answerable needs less than naming somebody,
           so a supported NONE sits at MEDIUM even on a system fact — matching
           state 16's MEDIUM in the activated outcome map. */
        if ($party === AttributionParty::NOT_APPLICABLE) {
            return AttributionEvidence::MEDIUM;
        }

        return $ceiling;
    }

    /**
     * Can this reason ever, under any evidence, support a named party?
     *
     * Used by diagnostics and by the read side to explain to an operator why a
     * decision they recorded still shows no responsible party.
     */
    public static function canEverNameAParty(?string $reason): bool
    {
        if (!CancellationReason::isValid($reason)) {
            return false;
        }

        foreach (self::SUPPORTED[$reason] ?? [] as $party) {
            if (AttributionParty::namesAParty($party)) {
                return true;
            }
        }

        return false;
    }

    /** No reason in this taxonomy may ever propose a seller. Asserted, not hoped. */
    public static function neverProposesSeller(): bool
    {
        foreach (self::SUPPORTED as $byKind) {
            foreach ($byKind as $party) {
                if ($party === AttributionParty::SELLER) {
                    return false;
                }
            }
        }

        return true;
    }
}
