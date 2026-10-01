<?php
/**
 * TWIZA Solidarity — what a showroom partner reports about the point it runs
 * (ADR-307): a count of its shelves, and a request to restock them.
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  BOTH ARE DOCUMENTS. NEITHER TOUCHES STOCK.                            │
 * │                                                                        │
 * │  Profils Twiza.xlsx binds the vendeur exposant and the exploitant to  │
 * │  « actualiser les stocks · participer aux inventaires · réaliser les  │
 * │  inventaires » and TWIZA to « assurer le réassort ». But the ledger    │
 * │  is written by a named employee (ADR-204): so a count records what the │
 * │  partner found BESIDE what the system held at that moment, and an     │
 * │  employee reviews the difference; a restock request is taken into an  │
 * │  official replenishment request, or declined with a reason.           │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * Pure.
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Solidarity\Domain\SalesPoint;

final class PointReportRules
{
    public const COUNT_SUBMITTED = 'submitted';
    public const COUNT_REVIEWED = 'reviewed';

    public const RESTOCK_SUBMITTED = 'submitted';
    public const RESTOCK_TAKEN = 'taken';
    public const RESTOCK_DECLINED = 'declined';

    /* ADR-322 — a proposed week of opening hours. */
    public const HOURS_SUBMITTED = 'submitted';
    public const HOURS_APPLIED = 'applied';
    public const HOURS_DECLINED = 'declined';
    public const REFUSED_HOURS = 'hours';

    public const MAX_LINES = 100;
    public const MAX_QUANTITY = 10000;
    public const NOTE_MAX = 1000;
    public const REASON_MAX = 255;

    public const REFUSED_POINT = 'point_not_yours';
    public const REFUSED_EMPTY = 'nothing_counted';
    public const REFUSED_QUANTITY = 'quantity';
    public const REFUSED_NOTE = 'note';

    /**
     * Keep the lines that say something: a product and a whole quantity in
     * range. For a count 0 is a real answer (« the shelf is empty »); for a
     * restock it asks for nothing and is dropped.
     *
     * @param array<string, mixed> $raw product key « id:attribute » => quantity typed
     *
     * @return array{lines: array<int, array{id_product: int, id_product_attribute: int, quantity: int}>, errors: string[]}
     */
    public static function lines(array $raw, bool $zeroCounts): array
    {
        $lines = [];
        $errors = [];

        foreach ($raw as $key => $value) {
            $value = trim((string) $value);

            if ($value === '') {
                continue;
            }

            if (!preg_match('/^(\d+):(\d+)$/', (string) $key, $m) || !preg_match('/^\d+$/', $value)
                || (int) $value > self::MAX_QUANTITY) {
                $errors[self::REFUSED_QUANTITY] = self::REFUSED_QUANTITY;
                continue;
            }

            if ((int) $value === 0 && !$zeroCounts) {
                continue;
            }

            $lines[] = ['id_product' => (int) $m[1], 'id_product_attribute' => (int) $m[2], 'quantity' => (int) $value];
        }

        if ($lines === [] && $errors === []) {
            $errors[self::REFUSED_EMPTY] = self::REFUSED_EMPTY;
        }

        if (count($lines) > self::MAX_LINES) {
            $errors[self::REFUSED_QUANTITY] = self::REFUSED_QUANTITY;
        }

        return ['lines' => $lines, 'errors' => array_values($errors)];
    }

    /** @return array<string, string> */
    public static function refusalLabels(): array
    {
        return [
            self::REFUSED_HOURS => 'Give every day either both times (opening before closing) or « closed ».',
            self::REFUSED_POINT => 'That sales point is not one you run.',
            self::REFUSED_EMPTY => 'Enter at least one quantity.',
            self::REFUSED_QUANTITY => 'Quantities are whole numbers from 0 to 10000.',
            self::REFUSED_NOTE => 'The note is too long (1000 characters at most).',
        ];
    }

    /** @return array<string, string> */
    /**
     * ADR-322 — the posted week, as OpeningHours expects it: all seven days,
     * each closed or with both times. « ts_hours[1][opens] » …
     *
     * @param array<int|string, mixed> $raw
     *
     * @return array<int, array{weekday: int, opens_at: ?string, closes_at: ?string, is_closed: bool}>
     */
    public static function week(array $raw): array
    {
        $week = [];

        foreach (\Twiza\Solidarity\Domain\SalesPoint\OpeningHours::weekdays() as $day) {
            $row = is_array($raw[$day] ?? null) ? $raw[$day] : [];
            $closed = !empty($row['closed']);
            $week[] = [
                'weekday' => (int) $day,
                'opens_at' => $closed ? null : (trim((string) ($row['opens'] ?? '')) === '' ? null : trim((string) $row['opens'])),
                'closes_at' => $closed ? null : (trim((string) ($row['closes'] ?? '')) === '' ? null : trim((string) $row['closes'])),
                'is_closed' => $closed,
            ];
        }

        return $week;
    }

    /** @return array<string, string> */
    public static function hoursLabels(): array
    {
        return [
            self::HOURS_SUBMITTED => 'Sent to TWIZA',
            self::HOURS_APPLIED => 'Applied by TWIZA',
            self::HOURS_DECLINED => 'Not applied',
        ];
    }

    /** @return array<string, string> */
    public static function restockLabels(): array
    {
        return [
            self::RESTOCK_SUBMITTED => 'Sent to TWIZA',
            self::RESTOCK_TAKEN => 'Taken into a replenishment by TWIZA',
            self::RESTOCK_DECLINED => 'Declined by TWIZA',
        ];
    }

    /** @return array<string, string> */
    public static function countLabels(): array
    {
        return [
            self::COUNT_SUBMITTED => 'Sent to TWIZA',
            self::COUNT_REVIEWED => 'Checked by TWIZA',
        ];
    }
}
