<?php
/**
 * TWIZA Solidarity — a producer asks for an advance (ADR-312).
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  A REQUEST, A DECISION, A PAYMENT BY HAND, A DEDUCTION. NO BALANCE.    │
 * │                                                                        │
 * │  « Acompte possible pour une commande personnalisée ou nécessitant    │
 * │  l'achat de matières premières » (Profils Twiza.xlsx, the artisan's   │
 * │  pay). The owner (2026-09-30): an artisan or a production unit may    │
 * │  ask; no ceiling is programmed — the employee decides the amount.     │
 * │                                                                        │
 * │  The request names what TWIZA asked for: an ACCEPTED answer to a      │
 * │  product put out, or a supply request. TWIZA pays by hand, records    │
 * │  that it did, and deducts the advance on a statement as an            │
 * │  `advance_paid` adjustment (owner decision 4 of ADR-292). What is     │
 * │  still to deduct is READ from the requests; it is never a column —    │
 * │  a stored balance is what SSP_BOUNDARIES §3 forbids.                   │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * Pure.
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Solidarity\Domain\Advance;

use Twiza\Solidarity\Domain\Cooperative\PartnerKind;

final class AdvanceRules
{
    public const SUBMITTED = 'submitted';
    public const WITHDRAWN = 'withdrawn';
    public const APPROVED = 'approved';
    public const DECLINED = 'declined';
    public const PAID = 'paid';
    public const DEDUCTED = 'deducted';

    /** What the advance is for — the two cases the sheet names. */
    public const FOR_MATERIALS = 'raw_materials';
    public const FOR_CUSTOM_ORDER = 'custom_order';

    /** What TWIZA asked for, that the advance is taken against. */
    public const BASIS_CALL_ANSWER = 'call_answer';
    public const BASIS_ASSIGNMENT = 'assignment';

    public const NOTE_MAX = 1000;
    public const REASON_MAX = 255;
    public const REFERENCE_MAX = 64;

    public const REFUSED_BASIS = 'basis';
    public const REFUSED_PURPOSE = 'purpose';
    public const REFUSED_AMOUNT = 'amount';
    public const REFUSED_NOTE = 'note';

    /** @return string[] the partner kinds that may ask (owner, 2026-09-30) */
    public static function kinds(): array
    {
        return [PartnerKind::ARTISAN, PartnerKind::PRODUCTION_UNIT];
    }

    public static function mayAsk(?string $kind): bool
    {
        return in_array($kind, self::kinds(), true);
    }

    /** @return string[] a request still waiting on TWIZA — one per basis at a time */
    public static function live(): array
    {
        return [self::SUBMITTED, self::APPROVED, self::PAID];
    }

    /**
     * Who may move a request where. The partner withdraws; an employee
     * decides, records the payment, then the deduction.
     *
     * @return string[]
     */
    public static function nextFrom(string $status): array
    {
        switch ($status) {
            case self::SUBMITTED:
                return [self::WITHDRAWN, self::APPROVED, self::DECLINED];
            case self::APPROVED:
                return [self::PAID, self::DECLINED];
            case self::PAID:
                return [self::DEDUCTED];
            default:
                return [];
        }
    }

    /**
     * A positive amount in dirhams with at most two decimals, or ''.
     * No ceiling: the owner chose to leave the amount to the employee.
     */
    public static function amount(string $raw): string
    {
        $raw = str_replace([',', ' '], ['.', ''], trim($raw));

        return preg_match('/^\d{1,9}(\.\d{1,2})?$/', $raw) === 1 && (float) $raw > 0 ? $raw : '';
    }

    /**
     * Why this request cannot be recorded, [] when it can.
     *
     * @param array<string, mixed> $r basis (string "type:id"), purpose, amount, note
     * @param string[] $bases the "type:id" the partner may ask against
     *
     * @return string[]
     */
    public static function refuseRequest(array $r, array $bases): array
    {
        $out = [];

        if (!in_array((string) ($r['basis'] ?? ''), $bases, true)) {
            $out[] = self::REFUSED_BASIS;
        }

        if (!in_array((string) ($r['purpose'] ?? ''), [self::FOR_MATERIALS, self::FOR_CUSTOM_ORDER], true)) {
            $out[] = self::REFUSED_PURPOSE;
        }

        if (self::amount((string) ($r['amount'] ?? '')) === '') {
            $out[] = self::REFUSED_AMOUNT;
        }

        if (mb_strlen(trim((string) ($r['note'] ?? ''))) > self::NOTE_MAX) {
            $out[] = self::REFUSED_NOTE;
        }

        return $out;
    }

    /** @return array<string, string> */
    public static function statusLabels(): array
    {
        return [
            self::SUBMITTED => 'Sent to TWIZA',
            self::WITHDRAWN => 'Withdrawn',
            self::APPROVED => 'Approved — TWIZA will pay it',
            self::DECLINED => 'Declined',
            self::PAID => 'Paid — to be deducted from a statement',
            self::DEDUCTED => 'Deducted from a statement',
        ];
    }

    /** @return array<string, string> */
    public static function purposeLabels(): array
    {
        return [
            self::FOR_MATERIALS => 'Buying raw materials',
            self::FOR_CUSTOM_ORDER => 'A custom order',
        ];
    }

    /** @return array<string, string> */
    public static function refusalLabels(): array
    {
        return [
            self::REFUSED_BASIS => 'Choose what TWIZA asked you for, that the advance is for.',
            self::REFUSED_PURPOSE => 'Say what the advance is for.',
            self::REFUSED_AMOUNT => 'Give the amount in dirhams, above zero (for example 1500 or 1500.50).',
            self::REFUSED_NOTE => 'The note is too long (1000 characters at most).',
        ];
    }
}
