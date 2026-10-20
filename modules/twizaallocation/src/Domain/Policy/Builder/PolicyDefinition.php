<?php
/**
 * TWIZA Allocation — one policy, as TWIZA wrote it (ADR-344).
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  A DEFINITION IS DATA, AND ITS IDENTITY IS ITS CONTENT.                │
 * │                                                                        │
 * │  A policy is an ordered list of steps. The definition is stored as     │
 * │  JSON; its identity is the sha256 of its CANONICAL form, so the same   │
 * │  policy written twice has one identity, and a single changed weight,   │
 * │  threshold or quota has another. A decision carries that identity:     │
 * │  « why was this partner chosen? » can be answered a year later.        │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * This class validates and canonicalises. It decides nothing: the engine
 * that runs a definition is step 2.
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Allocation\Domain\Policy\Builder;

final class PolicyDefinition
{
    /** The shape of a definition. A new shape is a new number, never an edit. */
    public const SCHEMA = 1;

    /** What a step does with a partner whose value is unknown. */
    public const MISSING_NEUTRAL = 'neutral';
    public const MISSING_EXCLUDE = 'exclude';
    public const MISSING_LAST = 'last';

    /** @var array<string, mixed> */
    private $data;

    /** @param array<string, mixed> $data */
    private function __construct(array $data)
    {
        $this->data = $data;
    }

    /**
     * @param array<string, mixed> $data
     *
     * @throws \InvalidArgumentException naming the first thing wrong
     */
    public static function fromArray(array $data): self
    {
        $errors = self::errors($data);

        if ($errors !== []) {
            throw new \InvalidArgumentException($errors[0]);
        }

        return new self(self::canonical($data));
    }

    /** @throws \InvalidArgumentException */
    public static function fromJson(string $json): self
    {
        $data = json_decode($json, true);

        if (!is_array($data)) {
            throw new \InvalidArgumentException('definition_not_json');
        }

        return self::fromArray($data);
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return $this->data;
    }

    /** The canonical JSON: keys sorted at every level, no whitespace. */
    public function toJson(): string
    {
        return (string) json_encode($this->data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION);
    }

    /** sha256 of the canonical JSON — what a published version and every decision under it carry. */
    public function identity(): string
    {
        return hash('sha256', $this->toJson());
    }

    /** @return array<int, array<string, mixed>> */
    public function steps(): array
    {
        return $this->data['steps'];
    }

    /** @return string[] the performance criteria this definition rests on — each one warned about */
    public function performanceCriteria(): array
    {
        $out = [];

        foreach ($this->criteria() as $criterion) {
            if (CriterionCatalogue::isPerformance($criterion)) {
                $out[$criterion] = $criterion;
            }
        }

        return array_values($out);
    }

    /** @return string[] every criterion named, in any step or score term */
    public function criteria(): array
    {
        $out = [];

        foreach ($this->steps() as $step) {
            if (isset($step['criterion'])) {
                $out[] = (string) $step['criterion'];
            }

            foreach ((array) ($step['terms'] ?? []) as $term) {
                $out[] = (string) $term['criterion'];
            }

            if (isset($step['formula'])) {
                foreach (Formula::parse((string) $step['formula'])->criteria() as $c) {
                    $out[] = $c;
                }
            }
        }

        return array_values(array_unique($out));
    }

    /**
     * Everything wrong with a definition, in plain codes. [] means valid.
     *
     * @param array<string, mixed> $data
     *
     * @return string[]
     */
    public static function errors(array $data): array
    {
        $errors = [];

        if (($data['schema'] ?? null) !== self::SCHEMA) {
            $errors[] = 'schema_unknown';
        }

        $missing = $data['missing_value'] ?? self::MISSING_NEUTRAL;

        if (!in_array($missing, [self::MISSING_NEUTRAL, self::MISSING_EXCLUDE, self::MISSING_LAST], true)) {
            $errors[] = 'missing_value_unknown';
        }

        $steps = $data['steps'] ?? null;

        if (!is_array($steps) || $steps === [] || array_values($steps) !== $steps) {
            return array_merge($errors, ['steps_missing']);
        }

        foreach ($steps as $i => $step) {
            $at = 'step_' . ($i + 1) . ':';

            if (!is_array($step)) {
                $errors[] = $at . 'not_a_step';
                continue;
            }

            $kind = (string) ($step['kind'] ?? '');

            if (!in_array($kind, CriterionCatalogue::kinds(), true)) {
                $errors[] = $at . 'kind_unknown';
                continue;
            }

            if ($kind === CriterionCatalogue::KIND_SCORE) {
                $terms = $step['terms'] ?? null;
                $formula = $step['formula'] ?? null;

                if (($terms === null) === ($formula === null)) {
                    $errors[] = $at . 'score_needs_terms_or_formula';
                    continue;
                }

                if ($formula !== null && (!is_string($formula) || trim($formula) === '')) {
                    $errors[] = $at . 'formula_empty';
                } elseif ($formula !== null) {
                    /* Parsed now, so a broken formula is refused when it is
                       written — never when an order arrives. */
                    try {
                        Formula::parse($formula);
                    } catch (\InvalidArgumentException $e) {
                        $errors[] = $at . $e->getMessage();
                    }
                }

                foreach ((array) $terms as $j => $term) {
                    $c = (string) ($term['criterion'] ?? '');

                    if (!CriterionCatalogue::isKnown($c) || !CriterionCatalogue::allows($c, $kind)) {
                        $errors[] = $at . 'term_' . ($j + 1) . ':criterion_not_allowed';
                    }

                    if (!isset($term['weight']) || !is_numeric($term['weight'])) {
                        $errors[] = $at . 'term_' . ($j + 1) . ':weight_not_a_number';
                    }
                }

                continue;
            }

            $criterion = (string) ($step['criterion'] ?? '');

            if (!CriterionCatalogue::isKnown($criterion)) {
                $errors[] = $at . 'criterion_unknown';
            } elseif (!CriterionCatalogue::allows($criterion, $kind)) {
                $errors[] = $at . 'criterion_not_allowed_in_kind';
            }

            if ($criterion === 'quota') {
                foreach (self::quotaErrors($step['params']['targets'] ?? null) as $e) {
                    $errors[] = $at . $e;
                }
            }
        }

        $first = $steps[0]['kind'] ?? null;

        if ($first !== CriterionCatalogue::KIND_FILTER || ($steps[0]['criterion'] ?? null) !== 'eligibility') {
            /* Whatever TWIZA composes, an ineligible partner — an inactive
               offer, an unverified partner, a missing required badge — is
               never chosen. Flexibility is in who is preferred, not in
               whether the rules of supply hold. */
            $errors[] = 'eligibility_must_come_first';
        }

        return $errors;
    }

    /**
     * A quota names target shares: partner id (a number in the shop, a letter
     * in a simulated scenario) => a share between 0 and 1,
     * adding up to no more than 1 (ADR-344 step 3). Kept in the definition,
     * so a changed quota is a new version.
     *
     * @param mixed $targets
     *
     * @return string[]
     */
    public static function quotaErrors($targets): array
    {
        if (!is_array($targets) || $targets === []) {
            return ['quota_targets_missing'];
        }

        $errors = [];
        $sum = 0.0;

        foreach ($targets as $partner => $share) {
            if (!preg_match('/^[A-Za-z0-9][A-Za-z0-9_-]{0,31}$/', (string) $partner)) {
                $errors[] = 'quota_partner_invalid';
            }

            if (!is_numeric($share) || (float) $share < 0 || (float) $share > 1) {
                $errors[] = 'quota_share_not_between_0_and_1';
                continue;
            }

            $sum += (float) $share;
        }

        if ($sum > 1 + 1e-9) {
            $errors[] = 'quota_shares_above_100_percent';
        }

        return array_values(array_unique($errors));
    }

    /**
     * Keys sorted recursively; lists keep their order (the order of steps IS
     * the policy).
     *
     * @param mixed $value
     *
     * @return mixed
     */
    private static function canonical($value)
    {
        if (!is_array($value)) {
            return $value;
        }

        if (array_values($value) === $value) {
            return array_map([self::class, 'canonical'], $value);
        }

        ksort($value, SORT_STRING);

        return array_map([self::class, 'canonical'], $value);
    }
}
