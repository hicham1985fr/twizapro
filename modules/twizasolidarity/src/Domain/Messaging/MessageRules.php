<?php
/**
 * TWIZA Solidarity — what a subject and a message may be (ADR-300).
 *
 * Plain text, and only plain text. The body is stored as typed and escaped
 * where it is printed; nothing here renders HTML, so there is nothing to
 * sanitise into safety — only control characters to remove and lengths to
 * hold.
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Solidarity\Domain\Messaging;

final class MessageRules
{
    public const SUBJECT_MIN = 3;
    public const SUBJECT_MAX = 160;
    public const BODY_MIN = 2;
    public const BODY_MAX = 4000;

    public const REFUSED_SUBJECT = 'subject_length';
    public const REFUSED_BODY = 'body_length';

    /**
     * Trimmed, line endings unified, control characters other than a line
     * break or a tab removed. A subject is one line.
     */
    public static function clean(string $text, bool $oneLine = false): string
    {
        $text = str_replace(["\r\n", "\r"], "\n", $text);
        $text = (string) preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', $text);

        if ($oneLine) {
            $text = (string) preg_replace('/\s+/u', ' ', $text);
        }

        return trim($text);
    }

    /** '' when acceptable, otherwise the reason. Lengths are in characters. */
    public static function refuseSubject(string $subject): string
    {
        $length = mb_strlen($subject);

        return $length < self::SUBJECT_MIN || $length > self::SUBJECT_MAX ? self::REFUSED_SUBJECT : '';
    }

    public static function refuseBody(string $body): string
    {
        $length = mb_strlen($body);

        return $length < self::BODY_MIN || $length > self::BODY_MAX ? self::REFUSED_BODY : '';
    }

    /**
     * A form key is minted by the page and posted back: forty hex characters.
     * Anything else is not a key this module made.
     */
    public static function isClientKey(string $key): bool
    {
        return preg_match('/^[a-f0-9]{40}$/', $key) === 1;
    }
}
