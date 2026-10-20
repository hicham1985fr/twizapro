<?php
/**
 * TWIZA Allocation — what a TWIZA factor and its values may be (ADR-344 step 3).
 *
 * A factor is what the system cannot know and TWIZA can: a priority, a
 * season's special support, « women's cooperative »… It is a NUMBER (with
 * optional bounds) or a YES/NO. Its code is how a policy names it
 * (`factor:<code>`) and never changes once created, so a published policy
 * can never come to mean another factor.
 *
 * Pure: it checks, it stores nothing.
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Allocation\Domain\Policy\Builder;

final class FactorRules
{
    public const TYPE_NUMBER = 'number';
    public const TYPE_BOOLEAN = 'boolean';

    /** @return string[] */
    public static function types(): array
    {
        return [self::TYPE_NUMBER, self::TYPE_BOOLEAN];
    }

    /** The code a policy names it by — the same rule CriterionCatalogue::isFactor() applies. */
    public static function codeIsValid(string $code): bool
    {
        return preg_match('/^[a-z][a-z0-9_]{1,62}$/', $code) === 1;
    }

    /**
     * Everything wrong with a factor's definition, as message keys. [] = valid.
     *
     * @return string[]
     */
    public static function errors(string $code, string $type, ?string $default, ?string $min, ?string $max, string $defaultName): array
    {
        $errors = [];

        if (!self::codeIsValid($code)) {
            $errors[] = 'code_invalid';
        }

        if (!in_array($type, self::types(), true)) {
            $errors[] = 'type_invalid';
        }

        if (trim($defaultName) === '') {
            $errors[] = 'name_required';
        }

        if ($type === self::TYPE_BOOLEAN) {
            if ($min !== null || $max !== null) {
                $errors[] = 'bounds_for_number_only';
            }
        } else {
            foreach (['min' => $min, 'max' => $max] as $k => $v) {
                if ($v !== null && !is_numeric($v)) {
                    $errors[] = $k . '_not_a_number';
                }
            }

            if (is_numeric($min) && is_numeric($max) && (float) $min > (float) $max) {
                $errors[] = 'min_above_max';
            }
        }

        if ($default !== null && self::valueError($type, $default, $min, $max) !== null) {
            $errors[] = 'default_' . self::valueError($type, $default, $min, $max);
        }

        return $errors;
    }

    /** Why a value is refused, or NULL when it is acceptable. */
    public static function valueError(string $type, string $value, ?string $min, ?string $max): ?string
    {
        if ($type === self::TYPE_BOOLEAN) {
            return in_array($value, ['0', '1'], true) ? null : 'not_yes_no';
        }

        if (!is_numeric($value) || !is_finite((float) $value)) {
            return 'not_a_number';
        }

        if (is_numeric($min) && (float) $value < (float) $min - 1e-9) {
            return 'below_min';
        }

        if (is_numeric($max) && (float) $value > (float) $max + 1e-9) {
            return 'above_max';
        }

        return null;
    }

    /** A form's text as a stored value: a trimmed number, '1'/'0', or NULL for « no value ». */
    public static function normalise(string $type, string $raw): ?string
    {
        $raw = trim(str_replace(',', '.', $raw));

        if ($raw === '') {
            return null;
        }

        if ($type === self::TYPE_BOOLEAN) {
            return in_array(strtolower($raw), ['1', 'yes', 'oui', 'on', 'true'], true) ? '1'
                : (in_array(strtolower($raw), ['0', 'no', 'non', 'off', 'false'], true) ? '0' : $raw);
        }

        return is_numeric($raw) ? rtrim(rtrim(sprintf('%.6F', (float) $raw), '0'), '.') : $raw;
    }
}
