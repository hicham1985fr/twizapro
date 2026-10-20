<?php
/**
 * TWIZA Allocation — which version in force applies to a demand (ADR-344 step 6).
 *
 * The rule, in the screen's words: « where several active policies cover an
 * order, the highest priority applies; the default policy covers the rest ».
 *
 *   1. Among the active policies that are NOT the default, keep those with a
 *      scope that covers the demand (ScopeMatch — the same answer the replay
 *      gives). A non-default policy without a scope covers nothing: it has
 *      not said where it applies.
 *   2. The highest priority among their covering scopes wins; on equal
 *      priority, the most recent activation; then the lowest policy id, so
 *      the answer never depends on the order rows arrive in.
 *   3. If none covers it, the default policy's version in force.
 *   4. If there is no default in force, nothing: the allocator refuses.
 *
 * Pure: the caller reads the active versions, the scopes and the categories.
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Allocation\Domain\Policy\Builder;

final class PolicyResolver
{
    /**
     * @param array<int, array<string, mixed>>              $active    rows of PolicyRepository::activeVersions()
     * @param array<int, array<int, array<string, mixed>>> $scopes    by policy id
     * @param int[]                                          $categoryIds
     *
     * @return array<string, mixed>|null the version row that applies
     */
    public static function choose(array $active, array $scopes, int $idProduct, array $categoryIds, string $when): ?array
    {
        $best = null;
        $bestKey = null;
        $default = null;

        foreach ($active as $row) {
            $idPolicy = (int) $row['id_ts_allocation_policy'];

            if ((int) ($row['is_default'] ?? 0) === 1) {
                $default = $default ?? $row;
                continue;
            }

            $priority = null;

            foreach ((array) ($scopes[$idPolicy] ?? []) as $scope) {
                if (ScopeMatch::covers($scope, $idProduct, $categoryIds, $when)) {
                    $priority = max($priority ?? PHP_INT_MIN, (int) ($scope['priority'] ?? 0));
                }
            }

            if ($priority === null) {
                continue;
            }

            /* Higher priority, then later activation, then lower policy id. */
            $key = [$priority, (int) ($row['id_ts_allocation_policy_activation'] ?? 0), -$idPolicy];

            if ($bestKey === null || $key > $bestKey) {
                $best = $row;
                $bestKey = $key;
            }
        }

        return $best ?? $default;
    }
}
