<?php
/**
 * TWIZA Solidarity — a supplier's answer to a supply request (ADR-306).
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  THE ANSWER IS A DOCUMENT. THE ASSIGNMENT IS STILL TWIZA'S TO CHANGE.  │
 * │                                                                        │
 * │  Profils Twiza.xlsx: « accepter ou refuser rapidement les commandes ».│
 * │  SSP-6 keeps a partner's hands off the order chain until the order    │
 * │  contract is proven, so the partner does not write `accepted` or      │
 * │  `declined` on the assignment: it records what it answers, and an     │
 * │  employee applies it (owner decision, 2026-09-30). The states         │
 * │  AssignmentStatus declared and never produced are produced now — by   │
 * │  an employee, reading this.                                           │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * Three answers: I will supply it; I will, but by another date; I cannot,
 * and why. A later answer replaces an earlier one until TWIZA applies it.
 *
 * Pure.
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Solidarity\Domain\Assignment;

final class SupplyResponse
{
    public const ACCEPT = 'accept';
    public const ACCEPT_LATER = 'accept_later';
    public const DECLINE = 'decline';

    public const REASON_NO_STOCK = 'no_stock';
    public const REASON_NO_CAPACITY = 'no_capacity';
    public const REASON_MATERIAL = 'material_missing';
    public const REASON_TERMS = 'terms_not_workable';
    public const REASON_OTHER = 'other';

    public const NOTE_MAX = 1000;
    /** How far ahead a promised date may be. Past it, the answer is « no ». */
    public const LATEST_DAYS = 180;

    public const REFUSED_RESPONSE = 'response_unknown';
    public const REFUSED_DATE = 'ready_by';
    public const REFUSED_REASON = 'decline_reason';
    public const REFUSED_NOTE = 'note';

    /** What TWIZA did with the answer. */
    public const APPLIED_ACCEPTED = 'accepted';
    public const APPLIED_DECLINED = 'declined';

    /** @return string[] */
    public static function responses(): array
    {
        return [self::ACCEPT, self::ACCEPT_LATER, self::DECLINE];
    }

    /** @return string[] */
    public static function reasons(): array
    {
        return [self::REASON_NO_STOCK, self::REASON_NO_CAPACITY, self::REASON_MATERIAL, self::REASON_TERMS, self::REASON_OTHER];
    }

    /**
     * Why this answer cannot be recorded, or [] when it can.
     *
     * @param string $today Y-m-d, passed in so the rule stays pure
     *
     * @return string[]
     */
    public static function refuse(string $response, string $readyBy, string $reason, string $note, string $today): array
    {
        $out = [];

        if (!in_array($response, self::responses(), true)) {
            return [self::REFUSED_RESPONSE];
        }

        if ($response === self::ACCEPT_LATER) {
            $date = \DateTimeImmutable::createFromFormat('!Y-m-d', $readyBy);
            $from = \DateTimeImmutable::createFromFormat('!Y-m-d', $today);

            if ($date === false || $from === false || $date->format('Y-m-d') !== $readyBy
                || $date <= $from || $date > $from->modify('+' . self::LATEST_DAYS . ' days')) {
                $out[] = self::REFUSED_DATE;
            }
        }

        if ($response === self::DECLINE && !in_array($reason, self::reasons(), true)) {
            $out[] = self::REFUSED_REASON;
        }

        $length = mb_strlen(trim($note));

        if ($length > self::NOTE_MAX || ($response === self::DECLINE && $reason === self::REASON_OTHER && $length < 3)) {
            $out[] = self::REFUSED_NOTE;
        }

        return $out;
    }

    /** @return array<string, string> */
    public static function responseLabels(): array
    {
        return [
            self::ACCEPT => 'I will supply it',
            self::ACCEPT_LATER => 'I will supply it, by another date',
            self::DECLINE => 'I cannot supply it',
        ];
    }

    /** @return array<string, string> */
    public static function reasonLabels(): array
    {
        return [
            self::REASON_NO_STOCK => 'Out of stock',
            self::REASON_NO_CAPACITY => 'No production capacity for it now',
            self::REASON_MATERIAL => 'Raw material missing',
            self::REASON_TERMS => 'The agreed price or delay no longer works',
            self::REASON_OTHER => 'Another reason',
        ];
    }

    /** @return array<string, string> */
    public static function refusalLabels(): array
    {
        return [
            self::REFUSED_RESPONSE => 'Choose your answer.',
            self::REFUSED_DATE => 'Give the date you can supply it by: after today, and within six months.',
            self::REFUSED_REASON => 'Say why you cannot supply it.',
            self::REFUSED_NOTE => 'Explain the reason in a few words (1000 characters at most).',
        ];
    }
}
