<?php
/**
 * TWIZA Solidarity — what was agreed, frozen, and hashed.
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  THE SERVER RECONSTRUCTS THIS. THE CLIENT IS NEVER BELIEVED.            │
 * │                                                                         │
 * │  A hash arriving from a browser proves nothing — anyone can compute a   │
 * │  hash of anything. At attachment time the server rebuilds the payload   │
 * │  from its OWN stored rows and hashes that; the stored hash must match.  │
 * │  What the client supplies is only the token that says WHICH plan to     │
 * │  rebuild (ADR-103).                                                     │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * The serialisation is deliberately boring, because every interesting choice
 * is a way for the same plan to hash differently on two machines:
 *
 *   · fixed key ORDER, not `ksort` on a locale-aware collation;
 *   · every value rendered as a STRING by explicit cast, never by PHP's
 *     type juggling — `1` and `"1"` and `true` must not be three payloads;
 *   · NO FLOATS anywhere. `0.1 + 0.2` is not `0.3`, and a price that
 *     round-trips differently on two builds is a hash that fails for no
 *     reason a human could ever debug;
 *   · timestamps normalised to `Y-m-d H:i:s`, never a locale format and
 *     never a Unix integer whose sign depends on the platform;
 *   · a unit separator that cannot occur in any field.
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Solidarity\Domain\Cart;

final class PlanPayload
{
    /**
     * The hash algorithm, named once.
     *
     * SHA-256 for a 64-character hex digest that fits a fixed CHAR column and
     * has no length ambiguity.
     */
    public const ALGORITHM = 'sha256';

    /** Bumped if the field list or ordering ever changes. Part of the payload. */
    public const PLAN_VERSION = 'TS_PLAN_V1';

    /**
     * ASCII Unit Separator. Not printable, not typeable, not in any product
     * reference — so no field value can forge a separator and shift the
     * meaning of the fields after it.
     */
    private const SEPARATOR = "\x1F";

    /**
     * The canonical field order.
     *
     * This list IS the contract. Adding a field changes every hash, which is
     * why `PLAN_VERSION` sits inside the payload: an old token stops
     * verifying loudly rather than verifying against new rules.
     *
     * @return string[]
     */
    public static function fields(): array
    {
        return [
            'plan_version',
            'context_reference',
            'id_product',
            'id_product_attribute',
            'requested_quantity',
            'sales_channel',
            'origin_sales_point_id',
            'pickup_sales_point_id',
            'kiosk_device_id',
            'fulfillment_mode',
            'fulfillment_policy',
            'origin_region_id',
            'availability_policy_version',
            'availability_calculated_at',
            'quoted_status',
            'quoted_physical_quantity',
            'quoted_sellable_candidate',
            'quoted_future_supply_type',
            'quoted_preparation_days_min',
            'quoted_preparation_days_max',
            'quoted_is_delivery_promise',
            'expires_at',
        ];
    }

    /**
     * Render one plan as its canonical string.
     *
     * @param array<string, mixed> $plan
     */
    public static function canonicalise(array $plan): string
    {
        $parts = [];

        foreach (self::fields() as $field) {
            $parts[] = $field . '=' . self::render($plan[$field] ?? null);
        }

        return implode(self::SEPARATOR, $parts);
    }

    /**
     * The hash of one plan.
     *
     * @param array<string, mixed> $plan
     */
    public static function hash(array $plan): string
    {
        return hash(self::ALGORITHM, self::canonicalise($plan));
    }

    /**
     * Does this plan still hash to what was recorded?
     *
     * Timing-safe, because the comparison is between a stored secret-adjacent
     * value and one derived from input. It costs nothing to be careful here
     * and the alternative is a subtle side channel nobody would ever notice.
     *
     * @param array<string, mixed> $plan
     */
    public static function matches(array $plan, ?string $expectedHash): bool
    {
        if (!is_string($expectedHash) || !self::isWellFormedHash($expectedHash)) {
            return false;
        }

        return hash_equals($expectedHash, self::hash($plan));
    }

    public static function isWellFormedHash(?string $hash): bool
    {
        return is_string($hash) && preg_match('/^[a-f0-9]{64}$/', $hash) === 1;
    }

    /**
     * One value, rendered so that it cannot be rendered two ways.
     *
     * NULL and the empty string are deliberately DIFFERENT: "no pickup point"
     * and "a pickup point whose code is blank" are different plans, and a
     * serialisation that conflated them would let one verify as the other.
     */
    private static function render($value): string
    {
        if ($value === null) {
            return '~null~';
        }

        if (is_bool($value)) {
            /* Never `1`/`0`, or a boolean false and an integer zero would
               produce the same payload. */
            return $value ? '~true~' : '~false~';
        }

        if (is_int($value)) {
            return (string) $value;
        }

        if (is_float($value)) {
            /* A float in a hashed payload is a defect, not a value to be
               formatted around. Whoever put it here needs to know. */
            throw new \InvalidArgumentException(
                'PlanPayload refuses floats: a value that does not round-trip identically cannot be hashed.'
            );
        }

        if (is_array($value) || is_object($value)) {
            throw new \InvalidArgumentException(
                'PlanPayload takes scalars only; a nested structure has no canonical order.'
            );
        }

        return (string) $value;
    }

    /**
     * A timestamp, normalised.
     *
     * Always `Y-m-d H:i:s`, in whatever zone the caller was already working
     * in — the point is a stable RENDERING, not a conversion, and converting
     * here would silently move the instant the availability service chose.
     */
    public static function normaliseTimestamp(?string $value): ?string
    {
        if ($value === null || trim($value) === '') {
            return null;
        }

        $value = trim($value);

        if (strpos($value, '0000-00-00') === 0) {
            return null;
        }

        $timestamp = strtotime($value);

        return $timestamp === false ? null : date('Y-m-d H:i:s', $timestamp);
    }
}
