<?php
/**
 * TWIZA Solidarity — the verdict of a quality inspection.
 *
 * The decision is not free text and not advisory: it must AGREE with the
 * quantities recorded on the line. An inspector who writes "accept" while the
 * line quarantines half the load has described two different arrivals, and one
 * of them is wrong (ADR-080).
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Solidarity\Domain\Receiving;

final class InspectionDecision
{
    /** Everything received is accepted. */
    public const ACCEPT = 'accept';

    /** The load is split across more than one disposition. */
    public const PARTIAL_ACCEPT = 'partial_accept';

    /** Everything received is held. */
    public const QUARANTINE = 'quarantine';

    /** Everything received is refused. */
    public const REJECT = 'reject';

    /** @return string[] */
    public static function all(): array
    {
        return [self::ACCEPT, self::PARTIAL_ACCEPT, self::QUARANTINE, self::REJECT];
    }

    public static function isValid(?string $value): bool
    {
        return $value !== null && in_array($value, self::all(), true);
    }

    /**
     * Does the decision describe the quantities actually recorded?
     *
     * Deliberately expressed as one function rather than scattered `if`s, so
     * the service, the validator and the diagnostics all answer the question
     * the same way.
     */
    public static function matchesQuantities(
        ?string $decision,
        int $received,
        int $accepted,
        int $quarantined,
        int $rejected
    ): bool {
        if (!self::isValid($decision) || $received <= 0) {
            return false;
        }

        $dispositions = 0;
        foreach ([$accepted, $quarantined, $rejected] as $quantity) {
            if ($quantity > 0) {
                ++$dispositions;
            }
        }

        switch ($decision) {
            case self::ACCEPT:
                return $accepted === $received;

            case self::QUARANTINE:
                return $quarantined === $received;

            case self::REJECT:
                return $rejected === $received;

            case self::PARTIAL_ACCEPT:
                /* Either the load is split, or less than all of it was
                   accepted. One disposition covering everything is one of the
                   three decisions above, not a partial acceptance. */
                return $dispositions > 1 || ($accepted > 0 && $accepted < $received);

            default:
                return false;
        }
    }

    /**
     * The decision the recorded quantities imply.
     *
     * Offered to the Back Office so the operator is shown what they have
     * actually described. It never overrides what the inspector chose — the
     * validator refuses a disagreement rather than silently correcting it.
     */
    public static function impliedBy(int $received, int $accepted, int $quarantined, int $rejected): ?string
    {
        if ($received <= 0) {
            return null;
        }

        if ($accepted === $received) {
            return self::ACCEPT;
        }

        if ($quarantined === $received) {
            return self::QUARANTINE;
        }

        if ($rejected === $received) {
            return self::REJECT;
        }

        return self::PARTIAL_ACCEPT;
    }

    /** @return array<string, string> */
    public static function labels(): array
    {
        return [
            self::ACCEPT => 'Accept',
            self::PARTIAL_ACCEPT => 'Partial acceptance',
            self::QUARANTINE => 'Quarantine',
            self::REJECT => 'Reject',
        ];
    }
}
