<?php
/**
 * TWIZA Solidarity — the rules of receiving, in one place and with no database.
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  THE CORE INVARIANT:                                                    │
 * │                                                                         │
 * │      accepted + quarantined + rejected = received                       │
 * │                                                                         │
 * │  and shortage/excess are DERIVED, never submitted:                      │
 * │                                                                         │
 * │      shortage = max(expected - received, 0)                             │
 * │      excess   = max(received - expected, 0)                             │
 * │                                                                         │
 * │  A submitted shortage is an opinion. A derived one is arithmetic.       │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * Every method here is static and takes plain arrays: the service, the
 * controller, the tests and the diagnostics all reach the same verdict from
 * the same code, and none of them needs a connection to do it.
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Solidarity\Domain\Receiving;

use Twiza\Solidarity\Domain\SalesPoint\LocationType;

final class ReceivingValidator
{
    public const CODE_MIN = 3;
    public const CODE_MAX = 64;
    public const CODE_PATTERN = '/^[A-Z0-9][A-Z0-9._\/-]{2,63}$/';

    /** A quantity nobody types by accident, and no lorry delivers. */
    public const MAX_QUANTITY = 1000000;

    /** Received more than expected without saying why. */
    public const EXCESS_REASON_MIN = 5;

    /* ═══════════════════════════ Shipment ═══════════════════════════ */

    /**
     * @param array<string, mixed> $data
     * @param array<string, mixed> $context
     *
     * @return string[]
     */
    public static function validateShipment(array $data, array $context): array
    {
        $errors = [];

        $code = strtoupper(trim((string) ($data['code'] ?? '')));

        if (!self::isValidCode($code)) {
            $errors[] = 'A shipment code must be 3 to 64 characters, using letters, digits, dot, dash, slash or underscore.';
        }

        $takenBy = (int) ($context['code_taken_by'] ?? 0);
        if ($takenBy > 0 && $takenBy !== (int) ($context['id'] ?? 0)) {
            $errors[] = 'This shipment code is already used.';
        }

        if (!ShipmentType::isValid((string) ($data['shipment_type'] ?? ''))) {
            $errors[] = ShipmentType::isReserved((string) ($data['shipment_type'] ?? ''))
                ? 'This shipment type is reserved for a later phase and cannot be used yet.'
                : 'The shipment type is not one this version supports.';
        }

        if (!ShipmentStatus::isValid((string) ($data['status'] ?? ''))) {
            $errors[] = 'The shipment status is not recognised.';
        }

        if ((int) ($data['id_ts_cooperative'] ?? 0) <= 0) {
            $errors[] = 'A shipment must name the cooperative it comes from.';
        } elseif (empty($context['cooperative_exists'])) {
            $errors[] = 'The selected cooperative does not exist.';
        }

        if ((int) ($data['id_ts_sales_point'] ?? 0) <= 0) {
            $errors[] = 'A shipment must name the sales point it is going to.';
        } elseif (empty($context['point_exists'])) {
            $errors[] = 'The selected sales point does not exist.';
        } elseif (empty($context['point_can_store'])) {
            $errors[] = 'The destination sales point cannot store stock.';
        } elseif (!empty($context['point_archived'])) {
            $errors[] = 'The destination sales point is archived.';
        }

        foreach (['expected_at', 'shipped_at', 'arrived_at'] as $field) {
            $value = $data[$field] ?? null;

            if ($value !== null && trim((string) $value) !== '' && !self::isValidDate((string) $value)) {
                $errors[] = sprintf('The date "%s" is not a valid date.', $field);
            }
        }

        return $errors;
    }

    /* ═══════════════════════════ Shipment item ═══════════════════════════ */

    /**
     * @param array<string, mixed> $data
     * @param array<string, mixed> $context
     *
     * @return string[]
     */
    public static function validateShipmentItem(array $data, array $context): array
    {
        $errors = [];

        $expected = (int) ($data['expected_quantity'] ?? 0);

        if ($expected <= 0) {
            $errors[] = 'An expected quantity must be greater than zero.';
        } elseif ($expected > self::MAX_QUANTITY) {
            $errors[] = 'That expected quantity is implausibly large.';
        }

        if ((int) ($data['id_ts_cooperative_product_offer'] ?? 0) <= 0) {
            $errors[] = 'A shipment item must name an offer.';
        } elseif (empty($context['offer_exists'])) {
            $errors[] = 'The selected offer does not exist.';
        } elseif ((int) ($context['offer_cooperative_id'] ?? 0) !== (int) ($context['shipment_cooperative_id'] ?? -1)) {
            /* The offer decides the price the batch will freeze. An offer from
               another cooperative would freeze the wrong economics onto goods
               this one delivered. */
            $errors[] = 'That offer belongs to a different cooperative than this shipment.';
        }

        if (empty($context['shipment_accepts_item_editing'])) {
            $errors[] = 'This shipment can no longer have its items changed.';
        }

        foreach (['production_date', 'expiry_date'] as $field) {
            $value = $data[$field] ?? null;

            if ($value !== null && trim((string) $value) !== '' && !self::isValidDate((string) $value)) {
                $errors[] = sprintf('The date "%s" is not a valid date.', $field);
            }
        }

        $production = self::dateOrNull($data['production_date'] ?? null);
        $expiry = self::dateOrNull($data['expiry_date'] ?? null);

        if ($production !== null && $expiry !== null && $expiry < $production) {
            $errors[] = 'An expiry date cannot precede the production date.';
        }

        return $errors;
    }

    /* ═══════════════════════════ Receiving line ═══════════════════════════ */

    /**
     * The quantity equations, derived and checked.
     *
     * @param array<string, mixed> $line
     *
     * @return array{received:int, accepted:int, quarantined:int, rejected:int,
     *               shortage:int, excess:int, expected:int}
     */
    public static function deriveQuantities(array $line, int $expected): array
    {
        $received = max(0, (int) ($line['received_quantity'] ?? 0));
        $accepted = max(0, (int) ($line['accepted_quantity'] ?? 0));
        $quarantined = max(0, (int) ($line['quarantined_quantity'] ?? 0));
        $rejected = max(0, (int) ($line['rejected_quantity'] ?? 0));

        return [
            'expected' => max(0, $expected),
            'received' => $received,
            'accepted' => $accepted,
            'quarantined' => $quarantined,
            'rejected' => $rejected,
            /* Derived. Whatever the caller submitted is discarded. */
            'shortage' => max($expected - $received, 0),
            'excess' => max($received - $expected, 0),
        ];
    }

    /**
     * @param array<string, mixed> $line
     * @param array<string, mixed> $context
     *
     * @return string[]
     */
    public static function validateLine(array $line, array $context): array
    {
        $errors = [];
        $q = self::deriveQuantities($line, (int) ($context['expected_quantity'] ?? 0));

        foreach (['received_quantity', 'accepted_quantity', 'quarantined_quantity', 'rejected_quantity'] as $field) {
            if ((int) ($line[$field] ?? 0) < 0) {
                $errors[] = 'A receiving quantity cannot be negative.';
                break;
            }
        }

        if ($q['received'] > self::MAX_QUANTITY) {
            $errors[] = 'That received quantity is implausibly large.';
        }

        if ($q['accepted'] + $q['quarantined'] + $q['rejected'] !== $q['received']) {
            $errors[] = sprintf(
                'The dispositions must add up to the received quantity: %d + %d + %d is not %d.',
                $q['accepted'],
                $q['quarantined'],
                $q['rejected'],
                $q['received']
            );
        }

        /* Receiving more than expected is allowed, and must be explained. */
        if ($q['excess'] > 0 && mb_strlen(trim((string) ($line['notes_internal'] ?? ''))) < self::EXCESS_REASON_MIN) {
            $errors[] = 'More was received than expected. Record why in the line note.';
        }

        if ($q['accepted'] > 0) {
            $errors = array_merge($errors, self::validateAcceptedLocation($context));
        }

        if ($q['quarantined'] > 0) {
            $errors = array_merge($errors, self::validateQuarantineLocation($context));
        }

        /* Rejected goods need no location, and must not be given one. */
        if ($q['rejected'] > 0 && $q['accepted'] === 0 && $q['quarantined'] === 0
            && ((int) ($line['id_ts_storage_location_accepted'] ?? 0) > 0
                || (int) ($line['id_ts_storage_location_quarantine'] ?? 0) > 0)) {
            $errors[] = 'A wholly rejected line takes no storage location: rejected goods never enter the ledger.';
        }

        if (!empty($line['expiry_date_snapshot']) && !self::isValidDate((string) $line['expiry_date_snapshot'])) {
            $errors[] = 'The expiry date recorded at receiving is not a valid date.';
        }

        /* Expired goods may be quarantined or refused, never shelved. */
        if ($q['accepted'] > 0 && !empty($context['expiry_is_past'])) {
            $errors[] = 'Expired goods cannot be accepted into a sellable or general location. Quarantine or reject them.';
        }

        return $errors;
    }

    /**
     * @param array<string, mixed> $context
     *
     * @return string[]
     */
    public static function validateAcceptedLocation(array $context): array
    {
        $errors = [];

        if ((int) ($context['accepted_location_id'] ?? 0) <= 0) {
            return ['An accepted quantity must name the storage location it goes to.'];
        }

        if (empty($context['accepted_location_exists'])) {
            return ['The accepted storage location does not exist.'];
        }

        if (empty($context['accepted_location_active'])) {
            $errors[] = 'The accepted storage location is not active.';
        }

        if ((int) ($context['accepted_location_point_id'] ?? 0) !== (int) ($context['shipment_point_id'] ?? -1)) {
            $errors[] = 'The accepted storage location belongs to a different sales point than this shipment.';
        }

        if (empty($context['accepted_location_point_can_store'])) {
            $errors[] = 'The accepted storage location belongs to a sales point that cannot store stock.';
        }

        if (!in_array((string) ($context['accepted_location_type'] ?? ''), self::acceptedLocationTypes(), true)) {
            $errors[] = 'Accepted goods go to a sellable or general location.';
        }

        return $errors;
    }

    /**
     * @param array<string, mixed> $context
     *
     * @return string[]
     */
    public static function validateQuarantineLocation(array $context): array
    {
        $errors = [];

        if ((int) ($context['quarantine_location_id'] ?? 0) <= 0) {
            return ['A quarantined quantity must name the quarantine location it goes to.'];
        }

        if (empty($context['quarantine_location_exists'])) {
            return ['The quarantine location does not exist.'];
        }

        if (empty($context['quarantine_location_active'])) {
            $errors[] = 'The quarantine location is not active.';
        }

        if ((int) ($context['quarantine_location_point_id'] ?? 0) !== (int) ($context['shipment_point_id'] ?? -1)) {
            $errors[] = 'The quarantine location belongs to a different sales point than this shipment.';
        }

        if ((string) ($context['quarantine_location_type'] ?? '') !== LocationType::QUARANTINE) {
            $errors[] = 'Quarantined goods go to a location of type quarantine.';
        }

        return $errors;
    }

    /**
     * Location types accepted goods may enter.
     *
     * `display` is deliberately absent: a display shelf is a shop window, not
     * a receiving destination, and P6 takes the recommended strict position
     * (ADR-079).
     *
     * @return string[]
     */
    public static function acceptedLocationTypes(): array
    {
        return [LocationType::SELLABLE, LocationType::GENERAL];
    }

    /* ═══════════════════════════ Inspection ═══════════════════════════ */

    /**
     * @param array<string, mixed> $inspection
     * @param array<int, array<string, mixed>> $findings
     * @param array<string, mixed> $quantities as returned by deriveQuantities()
     *
     * @return string[]
     */
    public static function validateInspection(array $inspection, array $findings, array $quantities): array
    {
        $errors = [];

        $status = (string) ($inspection['status'] ?? '');
        $decision = (string) ($inspection['overall_decision'] ?? '');

        if (!InspectionStatus::isValid($status)) {
            $errors[] = 'The inspection status is not recognised.';
        }

        if (!InspectionDecision::isValid($decision)) {
            $errors[] = 'The inspection decision is not recognised.';
        }

        if (InspectionStatus::isComplete($status) && (int) ($inspection['inspected_by_employee'] ?? 0) <= 0) {
            $errors[] = 'A completed inspection must name the employee who carried it out.';
        }

        if (InspectionStatus::isComplete($status)
            && !InspectionDecision::matchesQuantities(
                $decision,
                (int) $quantities['received'],
                (int) $quantities['accepted'],
                (int) $quantities['quarantined'],
                (int) $quantities['rejected']
            )) {
            $errors[] = sprintf(
                'The decision "%s" does not describe the recorded quantities (received %d: %d accepted, %d quarantined, %d rejected).',
                $decision,
                (int) $quantities['received'],
                (int) $quantities['accepted'],
                (int) $quantities['quarantined'],
                (int) $quantities['rejected']
            );
        }

        foreach ($findings as $finding) {
            $errors = array_merge($errors, self::validateFinding($finding, $quantities));
        }

        /* A critical finding and full acceptance cannot both be true. */
        if (self::hasCriticalFinding($findings)
            && (int) $quantities['received'] > 0
            && (int) $quantities['accepted'] === (int) $quantities['received']) {
            $errors[] = 'A critical finding cannot be recorded alongside full acceptance. Quarantine or reject the affected quantity.';
        }

        return $errors;
    }

    /**
     * @param array<string, mixed> $finding
     * @param array<string, mixed> $quantities
     *
     * @return string[]
     */
    public static function validateFinding(array $finding, array $quantities): array
    {
        $errors = [];
        $code = (string) ($finding['finding_code'] ?? '');

        if (!FindingCode::isValid($code)) {
            $errors[] = 'That finding code is not one of the recognised codes.';
        }

        if (!FindingSeverity::isValid((string) ($finding['severity'] ?? ''))) {
            $errors[] = 'That finding severity is not recognised.';
        }

        if (FindingCode::requiresDescription($code)
            && trim((string) ($finding['description'] ?? '')) === '') {
            $errors[] = 'A finding recorded as "other" must describe what was found.';
        }

        $affected = $finding['quantity_affected'] ?? null;

        if ($affected !== null && trim((string) $affected) !== '') {
            $affected = (int) $affected;

            if ($affected <= 0) {
                $errors[] = 'A finding quantity must be greater than zero, or left empty.';
            } elseif ($affected > (int) $quantities['received']) {
                $errors[] = 'A finding cannot affect more units than were received.';
            }
        }

        return $errors;
    }

    /** @param array<int, array<string, mixed>> $findings */
    public static function hasCriticalFinding(array $findings): bool
    {
        foreach ($findings as $finding) {
            if (FindingSeverity::isCritical((string) ($finding['severity'] ?? ''))) {
                return true;
            }
        }

        return false;
    }

    /* ═══════════════════════════ Helpers ═══════════════════════════ */

    public static function isValidCode(?string $code): bool
    {
        if ($code === null) {
            return false;
        }

        $code = strtoupper(trim($code));

        return $code !== '' && preg_match(self::CODE_PATTERN, $code) === 1;
    }

    public static function isValidDate(?string $value): bool
    {
        if ($value === null || trim($value) === '') {
            return false;
        }

        $date = \DateTime::createFromFormat('Y-m-d', substr(trim($value), 0, 10));

        return $date !== false && $date->format('Y-m-d') === substr(trim($value), 0, 10);
    }

    /** A date, or null — never the '0000-00-00' sentinel (P4.5 audit). */
    public static function dateOrNull($value): ?string
    {
        if ($value === null) {
            return null;
        }

        $value = trim((string) $value);

        if ($value === '' || strpos($value, '0000-00-00') === 0) {
            return null;
        }

        return self::isValidDate($value) ? substr($value, 0, 10) : null;
    }

    public static function isPast(?string $date, ?string $today = null): bool
    {
        $date = self::dateOrNull($date);

        if ($date === null) {
            return false;
        }

        return $date < ($today ?? date('Y-m-d'));
    }

    /**
     * Fields no submitted payload may carry.
     *
     * Shortage and excess are derived; a caller that sends them is either
     * confused or trying to make the arithmetic say something it does not.
     *
     * @param array<string, mixed> $data
     *
     * @return string[]
     */
    public static function detectForbiddenFields(array $data): array
    {
        $forbidden = [
            'shortage_quantity', 'excess_quantity',
            'id_ts_stock_batch', 'quantity_delta', 'movement_type',
            'committed_at', 'committed_by_employee',
        ];

        return array_values(array_intersect(array_keys($data), $forbidden));
    }
}
