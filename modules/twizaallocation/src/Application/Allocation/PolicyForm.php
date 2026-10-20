<?php
/**
 * TWIZA Allocation — the policy editor's form, to and from a definition (ADR-344 step 4).
 *
 * The editor shows a definition as a list of step rows a person can read and
 * change; this class turns those rows back into a definition, and a
 * definition into rows. It is pure: no request, no database. What it
 * produces is validated by PolicyDefinition, never trusted.
 *
 * Every row has a kind and a criterion, and only the fields its criterion
 * uses: a threshold, a fairness formula and badge band, bounds for a
 * condition, quota targets, score terms or a formula.
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Allocation\Application\Allocation;

use Twiza\Allocation\Domain\Policy\Builder\CriterionCatalogue as Cat;
use Twiza\Allocation\Domain\Policy\Builder\PolicyDefinition;

final class PolicyForm
{
    /** Blank rows offered under a quota or a score, so more can be added without a script. */
    public const BLANK_ROWS = 2;

    /**
     * @param array<string, mixed> $definition
     *
     * @return array{missing_value: string, steps: array<int, array<string, mixed>>}
     */
    public static function fromDefinition(array $definition): array
    {
        $rows = [];

        foreach ((array) ($definition['steps'] ?? []) as $step) {
            $p = (array) ($step['params'] ?? []);
            $row = [
                'kind' => (string) ($step['kind'] ?? ''),
                'criterion' => (string) ($step['criterion'] ?? ''),
                'threshold' => isset($p['threshold']) ? (string) $p['threshold'] : '',
                'formula' => (string) ($p['formula'] ?? ''),
                'badge_band' => isset($p['badge_band']) ? self::num($p['badge_band']) : '',
                'min' => isset($p['min']) ? self::num($p['min']) : '',
                'max' => isset($p['max']) ? self::num($p['max']) : '',
                'equals' => isset($p['equals']) ? self::num($p['equals']) : '',
                'salt' => (string) ($p['salt'] ?? ''),
                'targets' => [],
                'score_mode' => isset($step['formula']) ? 'formula' : 'terms',
                'terms' => [],
                'expr' => (string) ($step['formula'] ?? ''),
                'normalise' => !empty($p['normalise']),
            ];

            foreach ((array) ($p['targets'] ?? []) as $partner => $share) {
                $row['targets'][] = ['partner' => (string) $partner, 'share' => self::num($share)];
            }

            foreach ((array) ($step['terms'] ?? []) as $term) {
                $row['terms'][] = ['criterion' => (string) $term['criterion'], 'weight' => self::num($term['weight'])];
            }

            $rows[] = self::withBlanks($row);
        }

        return [
            'missing_value' => (string) ($definition['missing_value'] ?? PolicyDefinition::MISSING_NEUTRAL),
            'steps' => $rows,
        ];
    }

    /**
     * @param array<string, mixed> $form as posted: missing_value, steps[i][…]
     *
     * @return array<string, mixed> a definition — possibly invalid; PolicyDefinition::errors() says why
     */
    public static function toDefinition(array $form): array
    {
        $steps = [];

        foreach (array_values((array) ($form['steps'] ?? [])) as $row) {
            $row = (array) $row;
            $kind = trim((string) ($row['kind'] ?? ''));
            $criterion = trim((string) ($row['criterion'] ?? ''));

            if ($kind === Cat::KIND_COLLAPSE) {
                $steps[] = ['kind' => $kind, 'criterion' => 'one_per_partner'];
                continue;
            }

            if ($kind === Cat::KIND_SCORE) {
                $step = ['kind' => $kind];

                if ((string) ($row['score_mode'] ?? 'terms') === 'formula') {
                    $step['formula'] = trim((string) ($row['expr'] ?? ''));
                } else {
                    $terms = [];

                    foreach ((array) ($row['terms'] ?? []) as $t) {
                        $c = trim((string) ($t['criterion'] ?? ''));
                        $w = self::parse((string) ($t['weight'] ?? ''));

                        if ($c !== '' && $w !== null) {
                            $terms[] = ['criterion' => $c, 'weight' => $w];
                        }
                    }

                    $step['terms'] = $terms;
                }

                if (!empty($row['normalise'])) {
                    $step['params'] = ['normalise' => true];
                }

                $steps[] = $step;
                continue;
            }

            $step = ['kind' => $kind, 'criterion' => $criterion];
            $params = [];

            if ($criterion === 'cold_start' && ($t = self::parse((string) ($row['threshold'] ?? ''))) !== null) {
                $params['threshold'] = (int) $t;
            }

            if ($criterion === 'fairness') {
                $params['formula'] = (string) ($row['formula'] ?? '') !== '' ? (string) $row['formula'] : 'expected_shortfall';
                $params['badge_band'] = (float) (self::parse((string) ($row['badge_band'] ?? '')) ?? 0.0);
            }

            if ($criterion === 'quota') {
                $targets = [];

                foreach ((array) ($row['targets'] ?? []) as $t) {
                    $partner = trim((string) ($t['partner'] ?? ''));
                    $share = self::parse((string) ($t['share'] ?? ''));

                    if ($partner !== '' && $share !== null) {
                        /* A share is written as a percentage or a fraction:
                           « 40 » and « 0.4 » mean the same. */
                        $targets[$partner] = $share > 1 ? $share / 100 : $share;
                    }
                }

                $params['targets'] = $targets;
            }

            if ($kind === Cat::KIND_FILTER && $criterion !== 'eligibility') {
                foreach (['min', 'max', 'equals'] as $k) {
                    if (($v = self::parse((string) ($row[$k] ?? ''))) !== null) {
                        $params[$k] = $v;
                    }
                }
            }

            if ($criterion === 'stable_hash' && trim((string) ($row['salt'] ?? '')) !== '') {
                $params['salt'] = trim((string) $row['salt']);
            }

            if ($params !== []) {
                $step['params'] = $params;
            }

            $steps[] = $step;
        }

        $missing = (string) ($form['missing_value'] ?? PolicyDefinition::MISSING_NEUTRAL);

        return ['schema' => PolicyDefinition::SCHEMA, 'missing_value' => $missing, 'steps' => $steps];
    }

    /**
     * The editor's buttons: add a step, remove one, move one up or down.
     *
     * @param array<string, mixed> $definition
     *
     * @return array<string, mixed>
     */
    public static function apply(array $definition, string $op): array
    {
        $steps = array_values((array) ($definition['steps'] ?? []));

        if ($op === 'add') {
            $steps[] = ['kind' => Cat::KIND_RANK, 'criterion' => 'fairness',
                'params' => ['formula' => 'expected_shortfall', 'badge_band' => 0.0]];
        } elseif (preg_match('/^(remove|up|down):(\d+)$/', $op, $m)) {
            $i = (int) $m[2];

            if (isset($steps[$i])) {
                if ($m[1] === 'remove') {
                    array_splice($steps, $i, 1);
                } elseif ($m[1] === 'up' && $i > 0) {
                    [$steps[$i - 1], $steps[$i]] = [$steps[$i], $steps[$i - 1]];
                } elseif ($m[1] === 'down' && $i < count($steps) - 1) {
                    [$steps[$i + 1], $steps[$i]] = [$steps[$i], $steps[$i + 1]];
                }
            }
        }

        $definition['steps'] = $steps;

        return $definition;
    }

    /** What a policy starts from: eligibility, one partner counts once, fairness, the tie breaks. */
    public static function starter(): array
    {
        return [
            'schema' => PolicyDefinition::SCHEMA,
            'missing_value' => PolicyDefinition::MISSING_NEUTRAL,
            'steps' => [
                ['kind' => Cat::KIND_FILTER, 'criterion' => 'eligibility'],
                ['kind' => Cat::KIND_COLLAPSE, 'criterion' => 'one_per_partner'],
                ['kind' => Cat::KIND_RANK, 'criterion' => 'fairness', 'params' => ['formula' => 'expected_shortfall', 'badge_band' => 0.0]],
                ['kind' => Cat::KIND_TIE_BREAK, 'criterion' => 'least_recently_allocated'],
                ['kind' => Cat::KIND_TIE_BREAK, 'criterion' => 'stable_hash'],
            ],
        ];
    }

    /** @param array<string, mixed> $row @return array<string, mixed> */
    private static function withBlanks(array $row): array
    {
        for ($i = 0; $i < self::BLANK_ROWS; ++$i) {
            $row['targets'][] = ['partner' => '', 'share' => ''];
            $row['terms'][] = ['criterion' => '', 'weight' => ''];
        }

        return $row;
    }

    /** « 3,5 » and « 3.5 » are one number; anything else is no number. */
    private static function parse(string $raw): ?float
    {
        $raw = trim(str_replace(',', '.', $raw));

        return $raw !== '' && is_numeric($raw) ? (float) $raw : null;
    }

    /** @param mixed $v */
    private static function num($v): string
    {
        return rtrim(rtrim(sprintf('%.6F', (float) $v), '0'), '.');
    }
}
