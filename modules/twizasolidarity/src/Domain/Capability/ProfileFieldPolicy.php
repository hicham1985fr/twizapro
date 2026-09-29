<?php
/**
 * TWIZA Solidarity — which parts of its own record a vendor may change.
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  THREE CLASSES, AND THE MIDDLE ONE IS THE POINT.                       │
 * │                                                                        │
 * │  SELF_SERVICE — factual, correctable, no governance meaning.           │
 * │  REVIEWED     — the verified business identity, and the geography a    │
 * │                 future allocator will trust. Proposed, never applied.  │
 * │  GOVERNANCE   — TWIZA's alone. Not proposable, not editable.           │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * WHY GEOGRAPHY IS REVIEWED RATHER THAN SELF-SERVICE
 *
 * A phone number is a fact the cooperative knows best and nobody can profit
 * from mis-stating. A REGION is different: the architecture review established
 * that locality will weigh in solidarity allocation, so a self-served region
 * is a lever on future opportunity. It is proposed and approved (ADR-232).
 *
 * The address lines and postcode stay self-service — they are how a courier
 * finds the door, and they drive no allocation.
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Solidarity\Domain\Capability;

final class ProfileFieldPolicy
{
    public const SELF_SERVICE = 'self_service';
    public const REVIEWED = 'reviewed';
    public const GOVERNANCE = 'governance';
    public const DERIVED = 'derived';

    /**
     * Applied immediately by the cooperative.
     *
     * A CLOSED LIST. The writer names these columns and no others, so a
     * request carrying `status` reaches nothing (ADR-215's lesson, applied to
     * a new surface).
     *
     * @return string[]
     */
    public static function selfServiceFields(): array
    {
        return ['phone', 'email', 'website', 'address_line1', 'address_line2', 'postal_code'];
    }

    /** Translatable, per language, and equally self-service. @return string[] */
    public static function selfServiceLangFields(): array
    {
        return ['display_name', 'short_description'];
    }

    /**
     * Proposed by the cooperative, applied only by an employee.
     *
     * @return string[]
     */
    public static function reviewedFields(): array
    {
        return ['legal_name', 'ice', 'registration_number', 'tax_identifier',
            'id_ts_geo_region', 'id_ts_geo_province', 'id_ts_geo_city',
            /* ADR-301 — where TWIZA pays the partner. Reviewed, never
               self-service: a changed account number is exactly what an
               employee must check against the bank document first. */
            'bank_holder', 'bank_name', 'bank_rib'];
    }

    /**
     * TWIZA's alone. Never editable, never proposable, and a request naming
     * one of these is a refusal rather than a silent drop.
     *
     * @return string[]
     */
    public static function governanceFields(): array
    {
        return ['id_ts_cooperative', 'code', 'status', 'verification_status', 'active',
            'external_source', 'external_id', 'display_name_fallback',
            /* No resolver exists and none is fabricated here (ADR-225's
               sibling): coordinates stay TWIZA's until something can fill
               them honestly. */
            'latitude', 'longitude',
            /* A declaration the declarer could write itself would be a
               self-certification, and the whole value of these two columns is
               that they back a sentence the SHOP prints. Listed explicitly
               rather than left to the fail-closed default, so that removing
               them from governance has to be a deliberate edit (ADR-291). */
            'actual_producer_name', 'actual_producer_partner_id'];
    }

    /** @return string[] */
    public static function derivedFields(): array
    {
        return ['created_at', 'updated_at'];
    }

    public static function classOf(string $field): string
    {
        if (in_array($field, self::selfServiceFields(), true)
            || in_array($field, self::selfServiceLangFields(), true)) {
            return self::SELF_SERVICE;
        }

        if (in_array($field, self::reviewedFields(), true)) {
            return self::REVIEWED;
        }

        if (in_array($field, self::derivedFields(), true)) {
            return self::DERIVED;
        }

        /* FAILS CLOSED. An unknown column is governance, so a column added
           tomorrow is not editable by accident today. */
        return self::GOVERNANCE;
    }

    public static function isSelfService(string $field): bool
    {
        return self::classOf($field) === self::SELF_SERVICE;
    }

    public static function isReviewed(string $field): bool
    {
        return self::classOf($field) === self::REVIEWED;
    }

    /**
     * Keep only what the cooperative may apply directly.
     *
     * @param array<string, mixed> $input
     *
     * @return array<string, mixed>
     */
    public static function filterSelfService(array $input): array
    {
        $out = [];

        foreach (self::selfServiceFields() as $field) {
            if (array_key_exists($field, $input)) {
                $out[$field] = $input[$field];
            }
        }

        return $out;
    }

    /**
     * Keep only what the cooperative may PROPOSE.
     *
     * @param array<string, mixed> $input
     *
     * @return array<string, mixed>
     */
    public static function filterReviewed(array $input): array
    {
        $out = [];

        foreach (self::reviewedFields() as $field) {
            if (array_key_exists($field, $input)) {
                $out[$field] = $input[$field];
            }
        }

        return $out;
    }

    /** @return array<string, string> field → class, for the Back Office and the docs */
    public static function describe(): array
    {
        $out = [];

        foreach (array_merge(self::selfServiceFields(), self::selfServiceLangFields(),
            self::reviewedFields(), self::governanceFields(), self::derivedFields()) as $f) {
            $out[$f] = self::classOf($f);
        }

        return $out;
    }
}
