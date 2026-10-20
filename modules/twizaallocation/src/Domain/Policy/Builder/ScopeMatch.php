<?php
/**
 * TWIZA Allocation — does a policy's scope cover a demand? (ADR-344 step 5)
 *
 * A scope row says where a policy applies: every order, one category or one
 * product, optionally within a period. This answers the question for one
 * demand, from its product, the product's categories and the moment the
 * demand was seen. It is pure: the caller reads the categories.
 *
 * The replay (step 5) uses it to try a policy on the demands it would have
 * received; the gate (step 6) will use the same answer to pick the policy
 * that applies, so the two can never disagree about what a scope means.
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Allocation\Domain\Policy\Builder;

final class ScopeMatch
{
    public const ALL = 'all';
    public const CATEGORY = 'category';
    public const PRODUCT = 'product';

    /**
     * @param array<string, mixed> $scope       a ts_allocation_policy_scope row
     * @param int[]                $categoryIds the product's categories
     * @param string               $when        'Y-m-d H:i:s'
     */
    public static function covers(array $scope, int $idProduct, array $categoryIds, string $when): bool
    {
        if ((int) ($scope['active'] ?? 1) !== 1) {
            return false;
        }

        $from = (string) ($scope['date_from'] ?? '');
        $to = (string) ($scope['date_to'] ?? '');

        /* The period is closed at both ends, compared as text: both sides
           are 'Y-m-d H:i:s', which sorts as it reads. */
        if (($from !== '' && $when < $from) || ($to !== '' && $when > $to)) {
            return false;
        }

        $target = (int) ($scope['id_target'] ?? 0);

        switch ((string) ($scope['scope_type'] ?? '')) {
            case self::ALL:
                return true;
            case self::CATEGORY:
                return $target > 0 && in_array($target, array_map('intval', $categoryIds), true);
            case self::PRODUCT:
                return $target > 0 && $target === $idProduct;
            default:
                return false;
        }
    }

    /** @param array<int, array<string, mixed>> $scopes */
    public static function coversAny(array $scopes, int $idProduct, array $categoryIds, string $when): bool
    {
        foreach ($scopes as $scope) {
            if (self::covers($scope, $idProduct, $categoryIds, $when)) {
                return true;
            }
        }

        return false;
    }
}
