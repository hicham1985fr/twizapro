<?php
/**
 * TWIZA Solidarity — a deterministic hash of an offer's revisable terms.
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  ONE IMPLEMENTATION. THE REVISION STORES IT; SSP-4 RECOMPUTES IT.     │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * WHAT IT IS FOR
 *
 * A revision carries a full proposed term set, not a list of changed fields.
 * That makes approval simple and makes staleness dangerous:
 *
 *     T0  approved: price 60, capacity 100
 *     T1  cooperative proposes 80, capacity unchanged at 100
 *     T2  TWIZA lowers capacity to 50 on the offer
 *     T3  someone approves the revision
 *
 * At T3 a naive promotion restores capacity 100 — a value nobody currently
 * intends. The fingerprint taken at T1 no longer matches the offer at T3, so
 * SSP-4 refuses instead of merging. Refusing is the same reasoning ADR-210
 * used when it declined to pick a cooperative for an ambiguous customer:
 * guessing on somebody's behalf is worse than stopping (ADR-216).
 *
 * WHY NOT `updated_at`
 *
 * Because it moves for reasons that are not term changes.
 * `CooperativeStateCascade` writes `updated_at` when it clears `active` after
 * a cooperative is suspended — a governance act that changes none of the terms
 * under review. Keying staleness on it would refuse revisions for the wrong
 * reason and teach reviewers to ignore the refusal.
 *
 * WHY A HASH RATHER THAN A STORED COPY OF THE OLD TERMS
 *
 * A stored copy invites a merge screen, and D9 forbids auto-merge. A hash can
 * only answer the question that matters: is this still the offer the
 * cooperative was looking at?
 *
 * CANONICALISATION IS THE WHOLE OF THE CORRECTNESS
 *
 * `60`, `60.0`, `'60.000000'` and `60.0000001` must agree or disagree
 * deliberately, not by accident of how PHP or MySQL handed the value over. And
 * NULL must never collapse into 0 — Pilot 1 already paid for that class of
 * defect once, in `production_capacity_quantity` (ADR-098 lineage). A missing
 * capacity and a capacity of zero are different claims about the world.
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Solidarity\Domain\Offer;

final class OfferTermsFingerprint
{
    public const VERSION = 'OFFER_TERMS_FINGERPRINT_V2';

    /** The marker for "this field has no value", which is not the value 0. */
    private const NULL_MARKER = '~null~';

    /**
     * The revisable commercial terms, and nothing else (D6).
     *
     * Identity is absent on purpose: a cooperative may not revise its own id,
     * the product, the combination or the offer code, so those cannot go
     * stale in a way a revision could restore. Governance state is absent for
     * the same reason — `status`, `eligibility_status` and `active` are not
     * terms, and including them would make a suspension look like a term
     * change and refuse every pending revision of a suspended offer.
     *
     * @return string[]
     */
    public static function fields(): array
    {
        return [
            'purchase_price',
            'minimum_quantity',
            'maximum_quantity',
            'preparation_days_min',
            'preparation_days_max',
            'production_capacity_quantity',
            'production_capacity_period',
            'default_supply_mode',

            /* P17-D6.1 — a revisable term, so it belongs HERE and not only
               in the diff. The fingerprint is what detects a stale base:
               leaving the mode out would let two concurrent revisions each
               change it while the conflict guard reported agreement. */
            'fulfilment_execution_mode',
        ];
    }

    /**
     * Fields whose absence is meaningful and must survive canonicalisation.
     *
     * @return string[]
     */
    public static function nullableFields(): array
    {
        return [
            'maximum_quantity',
            'production_capacity_quantity',
            'production_capacity_period',

            /* Undeclared is a real state, and it must canonicalise to the
               null marker rather than to an empty string — otherwise "never
               declared" and "declared as nothing" would hash alike. */
            'fulfilment_execution_mode',
        ];
    }

    /**
     * The canonical string, exposed so a failing test can show the difference
     * rather than two hashes that merely differ.
     *
     * @param array<string, mixed> $terms
     */
    public static function canonical(array $terms): string
    {
        $parts = [self::VERSION];

        foreach (self::fields() as $field) {
            $parts[] = $field . '=' . self::canonicalValue($field, $terms[$field] ?? null);
        }

        return implode("\n", $parts);
    }

    /**
     * @param array<string, mixed> $terms
     *
     * @return string 64 hex characters, matching the CHAR(64) column
     */
    public static function of(array $terms): string
    {
        return hash('sha256', self::canonical($terms));
    }

    /** Constant-time comparison — this decides whether a change is applied. */
    public static function matches(string $stored, string $recomputed): bool
    {
        if ($stored === '' || strlen($stored) !== 64) {
            return false;
        }

        return hash_equals($stored, $recomputed);
    }

    /**
     * The terms of a row, extracted with nothing else attached.
     *
     * Callers hand over whole database rows carrying joins, display columns
     * and timestamps; the fingerprint must depend on none of that.
     *
     * @param array<string, mixed> $row
     *
     * @return array<string, mixed>
     */
    public static function extract(array $row): array
    {
        $terms = [];

        foreach (self::fields() as $field) {
            $terms[$field] = array_key_exists($field, $row) ? $row[$field] : null;
        }

        return $terms;
    }

    /**
     * Whether a row could be fingerprinted honestly.
     *
     * A row missing a non-nullable term would hash as though the value were
     * absent, and two different offers would then share a fingerprint. Fail
     * closed and name the field instead.
     *
     * @param array<string, mixed> $row
     *
     * @return string[] the missing field names
     */
    public static function describeMissing(array $row): array
    {
        $missing = [];
        $nullable = self::nullableFields();

        foreach (self::fields() as $field) {
            if (!array_key_exists($field, $row)) {
                $missing[] = $field;

                continue;
            }

            if ($row[$field] === null && !in_array($field, $nullable, true)) {
                $missing[] = $field;
            }
        }

        return $missing;
    }

    /**
     * One value, rendered so that equal terms always produce equal text.
     *
     * @param mixed $value
     */
    private static function canonicalValue(string $field, $value): string
    {
        if ($value === null || $value === '') {
            /* Only the three nullable terms may legitimately be absent. For
               the rest this is a defect, and a marker that cannot collide
               with a real value makes it visible rather than silent. */
            return self::NULL_MARKER;
        }

        if ($field === 'purchase_price') {
            /* DECIMAL(20,6). MySQL returns '60.000000', a form returns '60',
               and both mean the same price. */
            return OfferValidator::formatPrice($value);
        }

        if (in_array($field, [
            'minimum_quantity',
            'maximum_quantity',
            'preparation_days_min',
            'preparation_days_max',
            'production_capacity_quantity',
        ], true)) {
            return (string) (int) $value;
        }

        return trim((string) $value);
    }

    /** @return array<string, string> */
    public static function describe(): array
    {
        return [
            'version' => self::VERSION,
            'answers' => 'Is this still the offer whose terms the cooperative was looking at?',
            'covers' => implode(', ', self::fields()),
            'excludes' => 'Identity, governance state, notes and every timestamp.',
            'null_is_not_zero' => 'An absent maximum or capacity hashes to a marker, never to 0.',
            'used_by' => 'Stored at revision creation; recomputed under lock by SSP-4 before promotion.',
            'on_mismatch' => 'Refuse as a conflict. Never merge (ADR-216).',
        ];
    }
}
