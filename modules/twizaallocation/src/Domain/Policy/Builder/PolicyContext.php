<?php
/**
 * TWIZA Allocation — what a policy may know beyond the candidates (ADR-344).
 *
 * TWIZA's own factors (step 3 fills them from ts_allocation_factor_value)
 * and, when measured, the performance facts. Keyed by criterion, then by
 * partner. A partner absent from a map has NO value — the step's rule for
 * unknown values decides, never a silent zero.
 *
 * The engine copies what it read into the decision's trace, so a value
 * changed later restates nothing about a decision already made.
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Allocation\Domain\Policy\Builder;

final class PolicyContext
{
    /** @var array<string, array<string, float>> criterion => partner id => value */
    private $values;

    /** @param array<string, array<string, float|int|bool>> $values */
    public function __construct(array $values = [])
    {
        $clean = [];

        foreach ($values as $criterion => $byPartner) {
            foreach ((array) $byPartner as $partner => $v) {
                if (is_bool($v)) {
                    $v = $v ? 1.0 : 0.0;
                }

                if (is_numeric($v) && is_finite((float) $v)) {
                    $clean[(string) $criterion][(string) $partner] = (float) $v;
                }
            }
        }

        $this->values = $clean;
    }

    public static function none(): self
    {
        return new self();
    }

    public function value(string $criterion, string $partnerId): ?float
    {
        return $this->values[$criterion][$partnerId] ?? null;
    }
}
