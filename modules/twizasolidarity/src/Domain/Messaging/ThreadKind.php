<?php
/**
 * TWIZA Solidarity — what a conversation with TWIZA is (ADR-300).
 *
 * Two kinds, one table. A REPORT is a conversation that begins with a
 * category — « stockout », « loss or damage » — so TWIZA can sort its queue
 * and a partner can find what it reported. Past the first message they are
 * answered the same way.
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Solidarity\Domain\Messaging;

final class ThreadKind
{
    public const MESSAGE = 'message';
    public const REPORT = 'report';

    /** @return string[] */
    public static function all(): array
    {
        return [self::MESSAGE, self::REPORT];
    }

    public static function isValid(?string $value): bool
    {
        return $value !== null && in_array($value, self::all(), true);
    }

    /** @return array<string, string> */
    public static function labels(): array
    {
        return [
            self::MESSAGE => 'Message',
            self::REPORT => 'Reported problem',
        ];
    }
}
