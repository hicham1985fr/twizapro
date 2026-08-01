<?php
/**
 * TWIZA Solidarity — where a replenishment request is in its conversation.
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  NOTHING REACHES `approved` WITHOUT AN EMPLOYEE.                        │
 * │                                                                         │
 * │  There is no transition from a calculated need to an approved request.  │
 * │  A policy can suggest; only a person can commit TWIZA to asking a       │
 * │  cooperative to make something (ADR-144).                               │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * `sent_to_cooperative`, `partially_acknowledged` and `acknowledged` describe
 * the OTHER side of the conversation. P11 records them when an operator says
 * so; it sends nothing and receives nothing. There is no integration behind
 * them, and pretending otherwise would show a status nobody set.
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Solidarity\Domain\Replenishment;

final class RequestStatus
{
    public const DRAFT = 'draft';
    public const PENDING_APPROVAL = 'pending_approval';
    public const APPROVED = 'approved';
    public const SENT_TO_COOPERATIVE = 'sent_to_cooperative';
    public const PARTIALLY_ACKNOWLEDGED = 'partially_acknowledged';
    public const ACKNOWLEDGED = 'acknowledged';
    public const CONVERTED_TO_SHIPMENT = 'converted_to_shipment';
    public const CANCELLED = 'cancelled';
    public const ARCHIVED = 'archived';

    /** @return string[] */
    public static function all(): array
    {
        return [
            self::DRAFT, self::PENDING_APPROVAL, self::APPROVED,
            self::SENT_TO_COOPERATIVE, self::PARTIALLY_ACKNOWLEDGED, self::ACKNOWLEDGED,
            self::CONVERTED_TO_SHIPMENT, self::CANCELLED, self::ARCHIVED,
        ];
    }

    public static function isValid(?string $value): bool
    {
        return $value !== null && in_array($value, self::all(), true);
    }

    /**
     * Allowed transitions. Terminal states carry EMPTY lists rather than being
     * omitted, so the end being the end is written down rather than implied.
     *
     * @return array<string, string[]>
     */
    public static function transitions(): array
    {
        return [
            self::DRAFT => [self::PENDING_APPROVAL, self::APPROVED, self::CANCELLED],
            self::PENDING_APPROVAL => [self::APPROVED, self::DRAFT, self::CANCELLED],
            self::APPROVED => [self::SENT_TO_COOPERATIVE, self::CONVERTED_TO_SHIPMENT, self::CANCELLED],
            self::SENT_TO_COOPERATIVE => [
                self::PARTIALLY_ACKNOWLEDGED, self::ACKNOWLEDGED,
                self::CONVERTED_TO_SHIPMENT, self::CANCELLED,
            ],
            self::PARTIALLY_ACKNOWLEDGED => [self::ACKNOWLEDGED, self::CONVERTED_TO_SHIPMENT, self::CANCELLED],
            self::ACKNOWLEDGED => [self::CONVERTED_TO_SHIPMENT, self::CANCELLED],
            /* Converted is not the end of the world, only of this table: the
               shipment now owns what happens next, and P6 owns the shipment. */
            self::CONVERTED_TO_SHIPMENT => [self::ARCHIVED],
            self::CANCELLED => [self::ARCHIVED],
            self::ARCHIVED => [],
        ];
    }

    public static function canTransition(?string $from, ?string $to): bool
    {
        if (!self::isValid($from) || !self::isValid($to)) {
            return false;
        }

        return in_array($to, self::transitions()[$from] ?? [], true);
    }

    public static function isTerminal(?string $value): bool
    {
        return self::isValid($value) && (self::transitions()[$value] ?? []) === [];
    }

    /** Has an employee already committed to this request? */
    public static function isApproved(?string $value): bool
    {
        return in_array($value, [
            self::APPROVED, self::SENT_TO_COOPERATIVE, self::PARTIALLY_ACKNOWLEDGED,
            self::ACKNOWLEDGED, self::CONVERTED_TO_SHIPMENT,
        ], true);
    }

    /**
     * May the lines still be edited?
     *
     * Only before approval. After it, the quantities and the commercial terms
     * are what a person committed to, and a screen that could still change
     * them would let the record drift from the decision (ADR-147).
     */
    public static function isEditable(?string $value): bool
    {
        return $value === self::DRAFT || $value === self::PENDING_APPROVAL;
    }

    /** May this request be turned into shipments? */
    public static function acceptsConversion(?string $value): bool
    {
        return in_array($value, [
            self::APPROVED, self::SENT_TO_COOPERATIVE,
            self::PARTIALLY_ACKNOWLEDGED, self::ACKNOWLEDGED,
        ], true);
    }

    /** @return array<string, string> */
    public static function labels(): array
    {
        return [
            self::DRAFT => 'Draft',
            self::PENDING_APPROVAL => 'Pending approval',
            self::APPROVED => 'Approved',
            self::SENT_TO_COOPERATIVE => 'Sent to the cooperative',
            self::PARTIALLY_ACKNOWLEDGED => 'Partially acknowledged',
            self::ACKNOWLEDGED => 'Acknowledged',
            self::CONVERTED_TO_SHIPMENT => 'Converted to a shipment',
            self::CANCELLED => 'Cancelled',
            self::ARCHIVED => 'Archived',
        ];
    }
}
