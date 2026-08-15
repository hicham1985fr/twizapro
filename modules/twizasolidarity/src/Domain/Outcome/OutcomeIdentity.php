<?php
/**
 * TWIZA Solidarity — what makes two outcome observations the same observation.
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  THE OUTCOME LOG IS APPEND-ONLY, SO IDEMPOTENCY CANNOT BE ACHIEVED BY  │
 * │  OVERWRITING. IT HAS TO BE ACHIEVED BY IDENTITY.                       │
 * │                                                                        │
 * │  Re-observing the same order must add nothing. Observing a genuinely   │
 * │  new fact about it must add a row. The whole difference lives in this  │
 * │  one function, so it is pure, and a test can reach it.                 │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * WHY THE HISTORY EVENT IS PART OF THE IDENTITY
 *
 * 16 of this store's orders pass through the same order state more than once
 * — an order called, cancelled, reinstated and called again. Those are
 * different facts about different moments. Keyed on (order, state) alone the
 * second would be swallowed as a duplicate of the first, and the order's real
 * history would quietly lose an event.
 *
 * WHY THE MAP VERSION IS PART OF THE IDENTITY
 *
 * When the owner settles what "Annulée - Raison Valable" means, the mapping
 * version changes and every affected order yields a NEW fingerprint. The old
 * reading stays in the log, the new one is appended beside it, and the moment
 * the interpretation changed is legible afterwards. Excluding the version
 * would make the correction invisible.
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Solidarity\Domain\Outcome;

final class OutcomeIdentity
{
    /** Order-level: the whole order, one fact. */
    public const SCOPE_ORDER = 'order';

    /**
     * Line-level. Declared, never yet produced.
     *
     * §13 asks at what granularity outcomes are recorded. The honest answer
     * for this store is the ORDER, because nothing finer exists: production
     * holds 602 orders and zero fulfilment or settlement lines, which are the
     * only two places where an order line could acquire a seller. Naming the
     * scope now — rather than assuming order-level forever — means line
     * granularity later is a new value in this list and a new row in the log,
     * not a migration of everything already recorded.
     */
    public const SCOPE_LINE = 'line';

    /** Fulfilment-level. Declared, never yet produced. Same reasoning. */
    public const SCOPE_FULFILMENT = 'fulfilment';

    /** @return string[] */
    public static function scopes(): array
    {
        return [self::SCOPE_ORDER, self::SCOPE_LINE, self::SCOPE_FULFILMENT];
    }

    public static function isValidScope(?string $scope): bool
    {
        return $scope !== null && in_array($scope, self::scopes(), true);
    }

    /**
     * The idempotency key for one observation.
     *
     * Every field that can change the MEANING of the row is included; nothing
     * else is. In particular the recording timestamp and the recording
     * employee are excluded, because re-running an observation an hour later
     * under a different operator is the same fact, not a new one.
     */
    public static function fingerprint(
        string $scope,
        int $idOrder,
        ?int $idOrderDetail,
        ?int $idOrderHistory,
        string $outcome,
        string $attribution,
        string $confidence,
        string $provenance,
        string $mapVersion
    ): string {
        /* \x1f is a unit separator: it cannot occur in any of these values,
           so "12|3" and "1|23" can never collide. */
        return sha1(implode("\x1f", [
            $scope,
            (string) $idOrder,
            $idOrderDetail === null ? '' : (string) $idOrderDetail,
            $idOrderHistory === null ? '' : (string) $idOrderHistory,
            $outcome,
            $attribution,
            $confidence,
            $provenance,
            $mapVersion,
        ]));
    }

    /**
     * Is this a coherent thing to record at all?
     *
     * Checked before writing rather than trusted from the caller, because the
     * log is append-only: an incoherent row cannot afterwards be repaired,
     * only contradicted.
     */
    public static function isRecordable(
        string $scope,
        int $idOrder,
        ?int $idOrderDetail,
        string $outcome,
        string $attribution,
        string $confidence,
        string $provenance,
        string $attributionEvidence = AttributionEvidence::INSUFFICIENT
    ): bool {
        if (!self::isValidScope($scope) || $idOrder <= 0) {
            return false;
        }

        if (!OutcomeFact::isValid($outcome)
            || !AttributionParty::isValid($attribution)
            || !MappingConfidence::isValid($confidence)
            || !OutcomeProvenance::isValid($provenance)
            || !AttributionEvidence::isValid($attributionEvidence)) {
            return false;
        }

        /* An order-scoped fact that names a line is claiming two granularities
           at once, and nothing downstream could tell which one it meant. */
        if ($scope === self::SCOPE_ORDER && $idOrderDetail !== null) {
            return false;
        }

        if ($scope === self::SCOPE_LINE && ($idOrderDetail === null || $idOrderDetail <= 0)) {
            return false;
        }

        /* A named party may only ride on evidence about the party — the same
           rule `AttributionPolicy` enforces, restated at the storage boundary
           so that a caller bypassing the policy still cannot write a guess.
           The repository does not take this value on trust: for mapping-derived
           facts it reads it back out of the governed map itself. */
        return !AttributionParty::namesAParty($attribution)
            || AttributionEvidence::mayNameAParty($attributionEvidence);
    }
}
