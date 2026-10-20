<?php
/**
 * TWIZA Allocation — the formula language a score step may be written in (ADR-344).
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  ARITHMETIC, AND NOTHING ELSE.                                         │
 * │                                                                        │
 * │  A formula is parsed by this class into a tree and evaluated by it.    │
 * │  Nothing is ever passed to eval(), include or a callable: the grammar │
 * │  knows numbers, criterion names, + − × ÷ ^, brackets, and six         │
 * │  functions. Anything else is a parse error naming where it stopped.   │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 *   expr   := term   (('+' | '-') term)*
 *   term   := unary  (('*' | '/') unary)*
 *   unary  := '-' unary | power
 *   power  := atom   ('^' unary)?
 *   atom   := number | name | name '(' expr (',' expr)* ')' | '(' expr ')'
 *
 * Names are criteria, written with `_` for `:` — `factor_priority` reads the
 * TWIZA factor `factor:priority`. Functions: min, max, abs, sqrt, log,
 * if(condition, then, else) where a condition is true when above zero.
 *
 * A result that is not a finite number (a division by zero, the log of a
 * negative) is NULL: the candidate's value is unknown, and the step's rule
 * for unknown values applies — never a silent zero.
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Allocation\Domain\Policy\Builder;

final class Formula
{
    public const MAX_LENGTH = 500;

    public const MAX_DEPTH = 32;

    /** name => [minimum arguments, maximum arguments] */
    private const FUNCTIONS = ['min' => [1, 16], 'max' => [1, 16], 'abs' => [1, 1], 'sqrt' => [1, 1],
        'log' => [1, 1], 'if' => [3, 3]];

    /** @var array<int, array{0: string, 1: string}> */
    private $tokens = [];

    /** @var int */
    private $at = 0;

    /** @var int */
    private $depth = 0;

    /** @var array<int|string, mixed> the parsed tree */
    private $tree;

    /** @var string */
    private $source;

    private function __construct(string $source)
    {
        $this->source = $source;
    }

    /** @throws \InvalidArgumentException naming the first fault */
    public static function parse(string $source): self
    {
        if (trim($source) === '') {
            throw new \InvalidArgumentException('formula_empty');
        }

        if (strlen($source) > self::MAX_LENGTH) {
            throw new \InvalidArgumentException('formula_too_long');
        }

        $f = new self($source);
        $f->tokens = self::tokenize($source);
        $f->tree = $f->expr();

        if ($f->peek()[0] !== 'end') {
            throw new \InvalidArgumentException('formula_unexpected:' . $f->peek()[1]);
        }

        return $f;
    }

    public function source(): string
    {
        return $this->source;
    }

    /** @return string[] the criterion names it reads, in their `factor:` form */
    public function criteria(): array
    {
        $out = [];
        $walk = static function ($node) use (&$walk, &$out): void {
            if ($node[0] === 'var') {
                $out[$node[1]] = $node[1];
            }

            foreach (array_slice($node, 1) as $child) {
                if (is_array($child)) {
                    if (isset($child[0]) && is_string($child[0])) {
                        $walk($child);
                    } else {
                        foreach ($child as $c) {
                            $walk($c);
                        }
                    }
                }
            }
        };
        $walk($this->tree);

        return array_values($out);
    }

    /**
     * @param array<string, float|null> $values by criterion name (`factor:x` form)
     *
     * @return float|null NULL when a value it needs is unknown, or the result is not finite
     */
    public function evaluate(array $values): ?float
    {
        $v = $this->node($this->tree, $values);

        return $v === null || !is_finite($v) ? null : $v;
    }

    /* ═══════════════════════════ evaluation ═══════════════════════════ */

    /**
     * @param array<int|string, mixed>  $n
     * @param array<string, float|null> $values
     */
    private function node(array $n, array $values): ?float
    {
        switch ($n[0]) {
            case 'num':
                return (float) $n[1];
            case 'var':
                return array_key_exists($n[1], $values) && $values[$n[1]] !== null ? (float) $values[$n[1]] : null;
            case 'neg':
                $a = $this->node($n[1], $values);

                return $a === null ? null : -$a;
            case 'bin':
                $a = $this->node($n[2], $values);
                $b = $this->node($n[3], $values);

                if ($a === null || $b === null) {
                    return null;
                }

                switch ($n[1]) {
                    case '+': return $a + $b;
                    case '-': return $a - $b;
                    case '*': return $a * $b;
                    case '/': return abs($b) < 1e-12 ? null : $a / $b;
                    case '^':
                        $r = $a ** $b;

                        return is_float($r) && is_nan($r) ? null : (float) $r;
                }

                return null;
            case 'call':
                $args = [];

                foreach ($n[2] as $arg) {
                    $args[] = $this->node($arg, $values);
                }

                if ($n[1] === 'if') {
                    /* Only the chosen branch needs to be known. */
                    if ($args[0] === null) {
                        return null;
                    }

                    return $args[0] > 0 ? $args[1] : $args[2];
                }

                if (in_array(null, $args, true)) {
                    return null;
                }

                switch ($n[1]) {
                    case 'min': return (float) min($args);
                    case 'max': return (float) max($args);
                    case 'abs': return abs($args[0]);
                    case 'sqrt': return $args[0] < 0 ? null : sqrt($args[0]);
                    case 'log': return $args[0] <= 0 ? null : log($args[0]);
                }
        }

        return null;
    }

    /* ═════════════════════════════ parsing ════════════════════════════ */

    /** @return array<int, array{0: string, 1: string}> */
    private static function tokenize(string $s): array
    {
        $out = [];
        $i = 0;
        $n = strlen($s);

        while ($i < $n) {
            $ch = $s[$i];

            if (ctype_space($ch)) {
                ++$i;
                continue;
            }

            if (preg_match('/\G(?:\d+(?:\.\d+)?|\.\d+)/', $s, $m, 0, $i)) {
                $out[] = ['num', $m[0]];
                $i += strlen($m[0]);
                continue;
            }

            if (preg_match('/\G[a-z][a-z0-9_]*/', $s, $m, 0, $i)) {
                $out[] = ['name', $m[0]];
                $i += strlen($m[0]);
                continue;
            }

            if (strpos('+-*/^(),', $ch) !== false) {
                $out[] = ['op', $ch];
                ++$i;
                continue;
            }

            throw new \InvalidArgumentException('formula_character:' . $ch);
        }

        $out[] = ['end', ''];

        return $out;
    }

    /** @return array{0: string, 1: string} */
    private function peek(): array
    {
        return $this->tokens[$this->at];
    }

    /** @return array{0: string, 1: string} */
    private function next(): array
    {
        return $this->tokens[$this->at++];
    }

    private function isOp(string $op): bool
    {
        return $this->peek()[0] === 'op' && $this->peek()[1] === $op;
    }

    private function expect(string $op): void
    {
        if (!$this->isOp($op)) {
            throw new \InvalidArgumentException('formula_expected:' . $op);
        }

        $this->next();
    }

    /** @return array<int|string, mixed> */
    private function expr(): array
    {
        if (++$this->depth > self::MAX_DEPTH) {
            throw new \InvalidArgumentException('formula_too_deep');
        }

        $left = $this->term();

        while ($this->isOp('+') || $this->isOp('-')) {
            $op = $this->next()[1];
            $left = ['bin', $op, $left, $this->term()];
        }

        --$this->depth;

        return $left;
    }

    /** @return array<int|string, mixed> */
    private function term(): array
    {
        $left = $this->unary();

        while ($this->isOp('*') || $this->isOp('/')) {
            $op = $this->next()[1];
            $left = ['bin', $op, $left, $this->unary()];
        }

        return $left;
    }

    /** @return array<int|string, mixed> */
    private function unary(): array
    {
        if ($this->isOp('-')) {
            $this->next();

            if (++$this->depth > self::MAX_DEPTH) {
                throw new \InvalidArgumentException('formula_too_deep');
            }

            $node = ['neg', $this->unary()];
            --$this->depth;

            return $node;
        }

        return $this->power();
    }

    /** @return array<int|string, mixed> */
    private function power(): array
    {
        $base = $this->atom();

        if ($this->isOp('^')) {
            $this->next();

            return ['bin', '^', $base, $this->unary()];
        }

        return $base;
    }

    /** @return array<int|string, mixed> */
    private function atom(): array
    {
        [$type, $text] = $this->next();

        if ($type === 'num') {
            return ['num', $text];
        }

        if ($type === 'name') {
            if ($this->isOp('(')) {
                if (!isset(self::FUNCTIONS[$text])) {
                    throw new \InvalidArgumentException('formula_function_unknown:' . $text);
                }

                $this->next();
                $args = [$this->expr()];

                while ($this->isOp(',')) {
                    $this->next();
                    $args[] = $this->expr();
                }

                $this->expect(')');
                [$min, $max] = self::FUNCTIONS[$text];

                if (count($args) < $min || count($args) > $max) {
                    throw new \InvalidArgumentException('formula_arguments:' . $text);
                }

                return ['call', $text, $args];
            }

            if (isset(self::FUNCTIONS[$text])) {
                throw new \InvalidArgumentException('formula_function_without_brackets:' . $text);
            }

            $criterion = strpos($text, 'factor_') === 0
                ? CriterionCatalogue::FACTOR_PREFIX . substr($text, strlen('factor_')) : $text;

            if (!CriterionCatalogue::isKnown($criterion)
                || !CriterionCatalogue::allows($criterion, CriterionCatalogue::KIND_SCORE)) {
                throw new \InvalidArgumentException('formula_criterion_unknown:' . $text);
            }

            return ['var', $criterion];
        }

        if ($type === 'op' && $text === '(') {
            $inner = $this->expr();
            $this->expect(')');

            return $inner;
        }

        throw new \InvalidArgumentException('formula_unexpected:' . ($text === '' ? 'end' : $text));
    }
}
