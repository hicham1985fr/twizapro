<?php
/**
 * TWIZA Solidarity — a product put out to producers, and their answers
 * (ADR-310).
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  ONE PRODUCT, MANY MAKERS — ASKED OPENLY, ANSWERED PRIVATELY.          │
 * │                                                                        │
 * │  The owner's model (2026-09-30): TWIZA puts a product to the producers │
 * │  of its speciality; each answers with its price to TWIZA, lead time,   │
 * │  capacity and the quantity it can send to a TWIZA facility; the        │
 * │  accepted answers become offers, and from the first order the fair     │
 * │  allocator shares the orders among them. A producer sees ITS answer    │
 * │  only — never another's price (owner, same day): a call is not an     │
 * │  auction.                                                              │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * Pure.
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Solidarity\Domain\SupplyCall;

final class SupplyCallRules
{
    public const OPEN = 'open';
    public const CLOSED = 'closed';
    public const CANCELLED = 'cancelled';

    public const ANSWER_SUBMITTED = 'submitted';
    public const ANSWER_WITHDRAWN = 'withdrawn';
    public const ANSWER_ACCEPTED = 'accepted';
    public const ANSWER_DECLINED = 'declined';

    /** Why a partner was asked — recorded at the moment it was. */
    public const BY_SPECIALISATION = 'specialisation';
    public const BY_OFFERS = 'offers_in_category';
    public const BY_INVITATION = 'invited';

    /**
     * ADR-320 — how a producer gave TWIZA its answer when an employee
     * records it: the producer could not, or did not, write it itself.
     */
    public const VIA_PHONE = 'phone';
    public const VIA_WHATSAPP = 'whatsapp';
    public const VIA_EMAIL = 'email';
    public const VIA_VISIT = 'visit';
    public const VIA_OTHER = 'other';

    public const REFUSED_VIA = 'via';
    public const REFUSED_RECEIVED = 'received_on';

    public const MAX_QUANTITY = 100000;    public const NOTE_MAX = 1000;
    public const TITLE_MAX = 160;

    public const REFUSED_PRICE = 'price';
    public const REFUSED_LEAD = 'lead_time';
    public const REFUSED_CAPACITY = 'capacity';
    public const REFUSED_QUANTITY = 'quantity';
    public const REFUSED_POINT = 'point';
    public const REFUSED_NOTE = 'note';

    /**
     * Why this answer cannot be recorded, [] when it can. Prices are the
     * offer's own rule (OfferValidator); the rest is whole numbers in range.
     *
     * @param array<string, mixed> $a price, lead_min, lead_max, capacity_quantity, capacity_period, quantity, id_point, note
     * @param int[] $points the TWIZA facilities it may send to
     *
     * @return string[]
     */
    public static function refuseAnswer(array $a, array $points): array
    {
        $out = [];
        $price = str_replace(',', '.', trim((string) ($a['price'] ?? '')));

        if (!preg_match('/^\d{1,9}(\.\d{1,2})?$/', $price) || (float) $price <= 0) {
            $out[] = self::REFUSED_PRICE;
        }

        $min = (string) ($a['lead_min'] ?? '');
        $max = (string) ($a['lead_max'] ?? '');

        if (!ctype_digit($min) || !ctype_digit($max) || (int) $min > (int) $max || (int) $max > 365) {
            $out[] = self::REFUSED_LEAD;
        }

        $capacity = (string) ($a['capacity_quantity'] ?? '');

        if ($capacity !== '' && (!ctype_digit($capacity) || (int) $capacity < 1 || (int) $capacity > self::MAX_QUANTITY
                || !in_array((string) ($a['capacity_period'] ?? ''), ['day', 'week', 'month'], true))) {
            $out[] = self::REFUSED_CAPACITY;
        }

        $quantity = (string) ($a['quantity'] ?? '');

        if (!ctype_digit($quantity) || (int) $quantity < 1 || (int) $quantity > self::MAX_QUANTITY) {
            $out[] = self::REFUSED_QUANTITY;
        }

        if (!in_array((int) ($a['id_point'] ?? 0), $points, true)) {
            $out[] = self::REFUSED_POINT;
        }

        if (mb_strlen(trim((string) ($a['note'] ?? ''))) > self::NOTE_MAX) {
            $out[] = self::REFUSED_NOTE;
        }

        return $out;
    }

    /** @return string[] */
    public static function channels(): array
    {
        return [self::VIA_PHONE, self::VIA_WHATSAPP, self::VIA_EMAIL, self::VIA_VISIT, self::VIA_OTHER];
    }

    /**
     * Why an answer recorded for a producer cannot be, [] when it can: a
     * known channel, and a real date between the call's opening and today.
     *
     * @return string[]
     */
    public static function refuseReceived(string $via, string $receivedOn, string $openedOn, string $today): array
    {
        $out = [];

        if (!in_array($via, self::channels(), true)) {
            $out[] = self::REFUSED_VIA;
        }

        $date = \DateTimeImmutable::createFromFormat('!Y-m-d', $receivedOn);

        if ($date === false || $date->format('Y-m-d') !== $receivedOn || $receivedOn > $today || $receivedOn < $openedOn) {
            $out[] = self::REFUSED_RECEIVED;
        }

        return $out;
    }

    /** @return array<string, string> */
    public static function channelLabels(): array
    {
        return [
            self::VIA_PHONE => 'By telephone',
            self::VIA_WHATSAPP => 'By WhatsApp',
            self::VIA_EMAIL => 'By email',
            self::VIA_VISIT => 'During a visit',
            self::VIA_OTHER => 'Another way',
        ];
    }

    /** @return array<string, string> */
    public static function answerLabels(): array
    {
        return [
            self::ANSWER_SUBMITTED => 'Sent to TWIZA',
            self::ANSWER_WITHDRAWN => 'Withdrawn',
            self::ANSWER_ACCEPTED => 'Accepted — an offer was created for you',
            self::ANSWER_DECLINED => 'Not retained',
        ];
    }

    /** @return array<string, string> */
    public static function callLabels(): array
    {
        return [
            self::OPEN => 'Open for answers',
            self::CLOSED => 'Closed',
            self::CANCELLED => 'Cancelled',
        ];
    }

    /** @return array<string, string> */
    public static function reasonLabels(): array
    {
        return [
            self::BY_SPECIALISATION => 'Its declared speciality',
            self::BY_OFFERS => 'It already supplies this category',
            self::BY_INVITATION => 'Invited by TWIZA',
        ];
    }

    /** @return array<string, string> */
    public static function refusalLabels(): array
    {
        return [
            self::REFUSED_PRICE => 'Give your price to TWIZA, above zero (for example 120 or 120.50).',
            self::REFUSED_LEAD => 'Give the production time in days, from … to … (365 days at most).',
            self::REFUSED_CAPACITY => 'Give your capacity as a whole number per day, week or month, or leave it empty.',
            self::REFUSED_QUANTITY => 'Give the quantity you can produce and send (a whole number).',
            self::REFUSED_POINT => 'Choose the TWIZA facility you would send to.',
            self::REFUSED_NOTE => 'The note is too long (1000 characters at most).',
            self::REFUSED_VIA => 'Say how the producer gave its answer.',
            self::REFUSED_RECEIVED => 'Give the date the answer was received, between the call\'s opening and today.',
        ];
    }
}
