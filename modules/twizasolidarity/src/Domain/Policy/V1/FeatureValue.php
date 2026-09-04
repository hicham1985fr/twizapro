<?php
/**
 * TWIZA Solidarity — one feature's answer for one candidate, including "I don't know".
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  ABSTENTION IS A VALUE, NOT A MISSING VALUE.                           │
 * │                                                                        │
 * │  The defect this type exists to make impossible is one line long:      │
 * │                                                                        │
 * │      $score = $features['same_region'] ?? 0;                           │
 * │                                                                        │
 * │  That `?? 0` silently converts "we never learned this cooperative's    │
 * │  region" into "this cooperative is not local", and nothing downstream  │
 * │  can tell the two apart ever again.                                    │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * The four states mirror P17-E0's admissibility verdicts exactly, because they
 * are the same distinction seen one candidate at a time:
 *
 *   MEASURED                 a real observation
 *   GOVERNED_ZERO            absence that the fact catalogue governs AS zero —
 *                            a cooperative with no allocations has zero, and
 *                            the number is small rather than missing
 *   ABSTAIN_UNKNOWN          absence that means UNKNOWN. Comparable to nothing.
 *   REFUSED_NO_EVIDENCE_PATH the fact cannot be produced on this installation
 *
 * `value()` THROWS for the last two. That is deliberate and is the whole
 * protection: a caller who forgets to ask `isComparable()` gets a loud failure
 * in the test suite instead of a plausible number in a fairness decision.
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Solidarity\Domain\Policy\V1;

final class FeatureValue
{
    public const MEASURED = 'MEASURED';
    public const GOVERNED_ZERO = 'GOVERNED_ZERO';
    public const ABSTAIN_UNKNOWN = 'ABSTAIN_UNKNOWN';
    public const REFUSED_NO_EVIDENCE_PATH = 'REFUSED_NO_EVIDENCE_PATH';

    /** @var string */
    private $state;

    /** @var int|float|string|null */
    private $value;

    /**
     * @param int|float|string|null $value
     */
    private function __construct(string $state, $value)
    {
        $this->state = $state;
        $this->value = $value;
    }

    /** @param int|float|string $value */
    public static function measured($value): self
    {
        return new self(self::MEASURED, $value);
    }

    /**
     * Absence the catalogue governs as zero.
     *
     * Carries an explicit 0 rather than null so that arithmetic on it is
     * ordinary arithmetic — the point of a governed zero is that it IS a
     * number, and pretending otherwise would push every caller back into
     * null-handling and straight back to `?? 0`.
     */
    public static function governedZero(): self
    {
        return new self(self::GOVERNED_ZERO, 0);
    }

    public static function abstain(): self
    {
        return new self(self::ABSTAIN_UNKNOWN, null);
    }

    public static function refused(): self
    {
        return new self(self::REFUSED_NO_EVIDENCE_PATH, null);
    }

    public function state(): string
    {
        return $this->state;
    }

    /** May this value take part in a comparison at all? */
    public function isComparable(): bool
    {
        return $this->state === self::MEASURED || $this->state === self::GOVERNED_ZERO;
    }

    public function isAbstaining(): bool
    {
        return $this->state === self::ABSTAIN_UNKNOWN;
    }

    public function isRefused(): bool
    {
        return $this->state === self::REFUSED_NO_EVIDENCE_PATH;
    }

    /**
     * The value, or an exception.
     *
     * @return int|float|string
     *
     * @throws \LogicException when the feature abstained or is refused
     */
    public function value()
    {
        if (!$this->isComparable()) {
            throw new \LogicException(
                'A ' . $this->state . ' feature has no value. Ask isComparable() first — '
                . 'substituting a default here is the defect this type exists to prevent.'
            );
        }

        return $this->value;
    }

    /**
     * The value if comparable, otherwise the caller's explicit fallback.
     *
     * Provided ONLY for reporting — a metrics table has to print something.
     * It is never used inside a policy stage, and a diagnostic proves that,
     * because a fallback inside a comparison is exactly `?? 0` wearing a hat.
     */
    public function forDisplay(string $whenAbsent = '—'): string
    {
        return $this->isComparable() ? (string) $this->value : $whenAbsent;
    }
}
