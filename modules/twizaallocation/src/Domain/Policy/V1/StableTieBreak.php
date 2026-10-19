<?php
/**
 * TWIZA Solidarity — the last word, and it must be the same word every time.
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  ON THIS MARKETPLACE THE TIE-BREAK IS THE ALLOCATION.                  │
 * │                                                                        │
 * │  Every cooperative has an identical empty record, so ties are the      │
 * │  normal state rather than an edge case. Whatever decides them is the   │
 * │  policy, whether or not anybody calls it one.                          │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * FORBIDDEN, AND WHY EACH IS FORBIDDEN
 *
 *   random()          two runs of the same committed input would disagree,
 *                     so no decision could ever be reproduced or audited
 *   wall-clock time   the same thing, more slowly
 *   lowest id         the oldest cooperative wins every tie forever, which is
 *                     a seniority policy nobody approved (owner decision E-E)
 *   SQL row order     invisible, unstable, and changes when an unrelated
 *                     index is added
 *
 * THE ALGORITHM
 *
 *   digest = sha256( POLICY_VERSION || 0x1F || opportunity.key || 0x1F || cooperativeId )
 *   ticket = first 16 hex characters of digest, compared as a STRING
 *   winner = lowest ticket
 *
 * A string comparison, not `hexdec()`, because 16 hex digits is 64 bits and
 * exceeds PHP's float precision — converting would collapse distinct tickets
 * into equal ones on exactly the inputs nobody would think to test.
 *
 * The separator is a byte that cannot occur in an id, so that
 * ("AB", "C") and ("A", "BC") cannot hash alike.
 *
 * The policy version is INSIDE the digest on purpose: a new version is
 * entitled to break ties differently, and mixing the two eras under one
 * identity would make an old decision unreproducible (§21).
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Allocation\Domain\Policy\V1;

final class StableTieBreak
{
    /** A byte no identifier may contain. */
    private const SEP = "\x1F";

    private const TICKET_LENGTH = 16;

    public static function ticket(
        string $policyVersion,
        AllocationOpportunity $o,
        AllocationCandidate $c
    ): string {
        return substr(
            hash('sha256', $policyVersion . self::SEP . $o->key . self::SEP . $c->fairnessIdentity()),
            0,
            self::TICKET_LENGTH
        );
    }

    /**
     * Pick one. Deterministic, and independent of the order they arrived in.
     *
     * @param AllocationCandidate[] $candidates
     */
    public static function pick(
        string $policyVersion,
        AllocationOpportunity $o,
        array $candidates
    ): AllocationCandidate {
        if ($candidates === []) {
            throw new \InvalidArgumentException('Nothing to break a tie between.');
        }

        $best = null;
        $bestTicket = null;

        foreach ($candidates as $c) {
            $ticket = self::ticket($policyVersion, $o, $c);

            /* Strictly less-than, so the FIRST holder of the lowest ticket
               wins and input order cannot change the outcome even in the
               impossible case of two identical tickets. */
            if ($bestTicket === null || strcmp($ticket, $bestTicket) < 0) {
                $bestTicket = $ticket;
                $best = $c;
            }
        }

        return $best;
    }

    /**
     * Does this tie-break depend on anything it must not?
     *
     * Answered by construction rather than by inspection: the same inputs are
     * hashed twice with the candidate list reversed, and the two must agree.
     *
     * @param AllocationCandidate[] $candidates
     */
    public static function isOrderIndependent(
        string $policyVersion,
        AllocationOpportunity $o,
        array $candidates
    ): bool {
        if (count($candidates) < 2) {
            return true;
        }

        return self::pick($policyVersion, $o, $candidates)->cooperativeId
            === self::pick($policyVersion, $o, array_reverse($candidates))->cooperativeId;
    }
}
