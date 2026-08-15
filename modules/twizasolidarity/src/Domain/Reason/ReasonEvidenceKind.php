<?php
/**
 * TWIZA Solidarity — HOW a reason came to be known.
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  THE POINT OF THIS CLASS IS TO KEEP "AN OPERATOR SAID SO" AND "THE     │
 * │  SYSTEM PROVED IT" APART FOR EVER.                                     │
 * │                                                                        │
 * │  Both are legitimate evidence. They are not the same evidence, and a   │
 * │  future reliability metric that could not tell them apart would weigh  │
 * │  a tired call-centre click exactly as heavily as a recorded fact.      │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * Only kinds that genuinely exist in this installation are declared. There is
 * no `carrier_status` because this store carries 0 tracking numbers, and no
 * `seller_statement` because no order can reach a cooperative.
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Solidarity\Domain\Reason;

use Twiza\Solidarity\Domain\Outcome\AttributionEvidence;

final class ReasonEvidenceKind
{
    /**
     * An identified employee recorded what they observed or were told.
     *
     * The commonest kind, and the weakest. It is a person's account, taken in
     * good faith, with nothing behind it but their memory of the call.
     */
    public const OPERATOR_OBSERVATION = 'operator_observation';

    /**
     * The customer said it, and the operator is relaying it.
     *
     * Stronger than a bare observation about the customer — it is at least
     * first-hand about their intent — and still a report, not a record.
     */
    public const CUSTOMER_STATEMENT = 'customer_statement';

    /**
     * The system itself establishes the fact, without anyone asserting it.
     *
     * Example: two orders with identical contents and customer, which the
     * database can demonstrate. The only kind this store can currently produce
     * without a human in the loop.
     */
    public const SYSTEM_FACT = 'system_fact';

    /**
     * The workflow's own recorded history establishes it.
     *
     * Example: the order passed through both "Appel 1 NA" and "Appel 2 NA"
     * before ending — the store's own event log shows the contact attempts,
     * so "unreachable" is not merely somebody's recollection.
     */
    public const WORKFLOW_FACT = 'workflow_fact';

    /** @return string[] */
    public static function all(): array
    {
        return [self::OPERATOR_OBSERVATION, self::CUSTOMER_STATEMENT,
            self::SYSTEM_FACT, self::WORKFLOW_FACT];
    }

    public static function isValid(?string $kind): bool
    {
        return $kind !== null && in_array($kind, self::all(), true);
    }

    /** True when the fact stands on a record rather than on somebody's word. */
    public static function isRecorded(?string $kind): bool
    {
        return in_array($kind, [self::SYSTEM_FACT, self::WORKFLOW_FACT], true);
    }

    /**
     * The strength this kind of evidence can support, at most.
     *
     * A ceiling, never a grant: the policy still has to decide whether a party
     * may be named at all. Recorded facts may reach HIGH; a person's account
     * reaches MEDIUM, which is enough to say nobody is answerable and never
     * enough to name somebody.
     *
     * That asymmetry is deliberate. P17-B.1A's rule — insufficient evidence
     * means UNDETERMINED, never SELLER — only holds if a single operator click
     * cannot manufacture the level that names a party.
     */
    public static function strengthCeiling(?string $kind): string
    {
        switch ($kind) {
            case self::SYSTEM_FACT:
            case self::WORKFLOW_FACT:
                return AttributionEvidence::HIGH;

            case self::CUSTOMER_STATEMENT:
            case self::OPERATOR_OBSERVATION:
                return AttributionEvidence::MEDIUM;

            default:
                return AttributionEvidence::INSUFFICIENT;
        }
    }
}
