<?php
/**
 * TWIZA Solidarity — which kinds of thing one badge may be put on.
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  A BIT SET, AND NOT A ROW PER TYPE.                                    │
 * │                                                                        │
 * │  « Handmade » is one badge that is valid for a product and for a       │
 * │  category. Modelled as two rows it becomes two badges that drift: two  │
 * │  Arabic names, two tones, and a day when one is deactivated and the    │
 * │  other is not. One row with a scope cannot drift from itself.          │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * The bits are stable numbers and are never renumbered: a stored scope is
 * data, and renumbering would silently re-scope every badge in the table.
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Solidarity\Domain\Badge;

if (!defined('_PS_VERSION_')) {
    exit;
}

final class BadgeScope
{
    public const PRODUCT = 1;
    public const COOPERATIVE = 2;
    public const CATEGORY = 4;

    /** Nothing at all — a badge that may be put on nothing, which is refused. */
    public const NONE = 0;

    /** @return array<string, int> */
    public static function bits(): array
    {
        return [
            BadgeEntityType::PRODUCT => self::PRODUCT,
            BadgeEntityType::COOPERATIVE => self::COOPERATIVE,
            BadgeEntityType::CATEGORY => self::CATEGORY,
        ];
    }

    public static function bitFor(string $entityType): int
    {
        return self::bits()[$entityType] ?? self::NONE;
    }

    /** Every bit that means anything, for validating a submitted scope. */
    public static function known(): int
    {
        $all = self::NONE;

        foreach (self::bits() as $bit) {
            $all |= $bit;
        }

        return $all;
    }

    public static function admits(int $scope, string $entityType): bool
    {
        $bit = self::bitFor($entityType);

        return $bit !== self::NONE && ($scope & $bit) === $bit;
    }

    /**
     * Build a scope from the types somebody ticked.
     *
     * @param array<int, string> $entityTypes
     */
    public static function of(array $entityTypes): int
    {
        $scope = self::NONE;

        foreach ($entityTypes as $type) {
            $scope |= self::bitFor((string) $type);
        }

        return $scope;
    }

    /**
     * The types a scope admits, in the declared order.
     *
     * @return array<int, string>
     */
    public static function typesOf(int $scope): array
    {
        $types = [];

        foreach (self::bits() as $type => $bit) {
            if (($scope & $bit) === $bit) {
                $types[] = $type;
            }
        }

        return $types;
    }

    /**
     * Why this scope cannot be stored — or '' when it can.
     *
     * A scope of 0 is refused rather than stored: a badge nobody can assign
     * is a row that looks like a feature and is a dead end. A scope with an
     * UNKNOWN bit is refused too, because it would silently admit whatever
     * that bit comes to mean later.
     */
    public static function refusalFor(int $scope): string
    {
        if ($scope === self::NONE) {
            return 'A badge must be usable on at least one kind of thing.';
        }

        if (($scope & ~self::known()) !== 0) {
            return 'That scope carries a bit this module does not define.';
        }

        return '';
    }
}
