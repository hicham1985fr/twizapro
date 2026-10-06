<?php
/**
 * TWIZA Keywords — the inheritance engine (CPS §7, R4, R8, R10, T08).
 *
 * It replaces twizasolidarity's bin/taxonomy/inherit.php, which was run by
 * hand and read its vocabulary from a PHP file. Same rules, same result on the
 * same sources (checked against it on the live catalogue), and three things it
 * could not do:
 *   · the sources are edited on a screen, not in a file;
 *   · each word knows where it comes from (explain());
 *   · it runs by itself when a product is saved or a source changes — once
 *     the owner switches it on (TS_KEYWORDS_AUTO, off when installed).
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  plan() READS. apply() WRITES, and only what plan() returned.          │
 * │  A plan is NULL when a provided source could not be asked: a silence   │
 * │  is never read as « this product is in no univers ».                   │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Keywords\Application;

use Configuration;
use Twiza\Keywords\Domain\EffectiveKeywords;
use Twiza\Keywords\Domain\KeywordDiff;
use Twiza\Keywords\Domain\SourceType;
use Twiza\Keywords\Extension\KeywordSources;
use Twiza\Keywords\Infrastructure\DecisionRepository;
use Twiza\Keywords\Infrastructure\ProductSourceQuery;
use Twiza\Keywords\Infrastructure\SourceRepository;
use Twiza\Keywords\Infrastructure\TagStore;

if (!defined('_PS_VERSION_')) {
    exit;
}

final class KeywordEngine
{
    /** '1' = the engine writes by itself; off when installed, until the owner switches it on. */
    public const CFG_AUTO = 'TS_KEYWORDS_AUTO';

    /** subtree (CPS R4) or direct (inherit.php's reading). */
    public const CFG_CATEGORY_SCOPE = 'TS_KEYWORDS_CATEGORY_SCOPE';

    /** When the background pass last ran. */
    public const CFG_CHECKED = 'TS_KEYWORDS_CHECKED';

    /** The background pass: at most this often, at most this many products. */
    public const CHECK_EVERY = 300;
    public const BATCH = 60;

    /** @var SourceRepository */
    private $sources;
    /** @var DecisionRepository */
    private $decisions;
    /** @var ProductSourceQuery */
    private $products;
    /** @var TagStore */
    private $tags;

    public function __construct(?SourceRepository $sources = null, ?DecisionRepository $decisions = null,
                                ?ProductSourceQuery $products = null, ?TagStore $tags = null)
    {
        $this->sources = $sources ?: new SourceRepository();
        $this->decisions = $decisions ?: new DecisionRepository();
        $this->products = $products ?: new ProductSourceQuery();
        $this->tags = $tags ?: new TagStore();
    }

    public static function isAutomatic(): bool
    {
        return (string) Configuration::get(self::CFG_AUTO) === '1';
    }

    public static function setAutomatic(bool $on): void
    {
        Configuration::updateValue(self::CFG_AUTO, $on ? '1' : '0');
    }

    public static function categoryScope(): string
    {
        return (string) Configuration::get(self::CFG_CATEGORY_SCOPE) === SourceType::SCOPE_DIRECT
            ? SourceType::SCOPE_DIRECT : SourceType::SCOPE_SUBTREE;
    }

    /**
     * What each product SHOULD carry, with the sources of every word — or NULL.
     *
     * @param int[]|null $only
     *
     * @return array<int, array<string, array{word: string, langs: int[], sources: string[]}>>|null
     */
    public function expected(?array $only = null, ?string $scope = null): ?array
    {
        if (!KeywordSources::complete()) {
            return null;
        }

        $words = $this->sources->liveWords();
        $ids = [];

        foreach (array_keys($words) as $key) {
            [$type, $id] = SourceType::split($key);
            $ids[$type][] = $id;
        }

        $membership = $this->products->forProducts($ids, $this->sources->terms(), $scope ?? self::categoryScope(), $only);

        if ($membership === null) {
            return null;
        }

        return EffectiveKeywords::compute($membership, $words, $this->decisions->inheritDecisions(),
            $this->decisions->exclusions(), TagStore::languages());
    }

    /**
     * The diff between what products should carry and what they do — or NULL.
     *
     * @param int[]|null $only
     */
    public function plan(?array $only = null, ?string $scope = null): ?KeywordDiff
    {
        $expected = $this->expected($only, $scope);

        if ($expected === null) {
            return null;
        }

        return KeywordDiff::between($expected, $this->tags->current($only), $this->managed());
    }

    /**
     * Write a plan, at most $batch products (0 = all), and reindex what it
     * touched. @return array{products: int, added: int, removed: int, failures: string[], orphans: int}
     */
    public function apply(KeywordDiff $diff, int $batch = 0): array
    {
        $ids = $diff->products();

        if ($batch > 0) {
            $ids = array_slice($ids, 0, $batch);
            $diff = $diff->only($ids);
        }

        $failures = [];
        $written = [];
        $added = 0;
        $removed = 0;

        foreach ($diff->add as $idProduct => $byLang) {
            foreach ($byLang as $idLang => $words) {
                try {
                    $this->tags->add((int) $idProduct, (int) $idLang, $words);
                    $added += count($words);

                    foreach ($words as $word) {
                        $written[] = \Twiza\Keywords\Domain\KeywordPolicy::normalise($word);
                    }
                } catch (\Throwable $e) {
                    $failures[] = $idProduct . '/' . $idLang . ': ' . $e->getMessage();
                }
            }
        }

        /* The registry grows by what was WRITTEN — before the removals, so a
           pass that dies half way still knows which words are its own. */
        $this->sources->register($written);

        foreach ($diff->remove as $idProduct => $words) {
            foreach ($words as $tags) {
                foreach ($tags as $idTag) {
                    $this->tags->unlink((int) $idProduct, (int) $idTag);
                    ++$removed;
                }
            }
        }

        foreach ($ids as $idProduct) {
            $this->tags->reindex((int) $idProduct);
        }

        /* Orphans only on a full pass: a batch would delete a tag the next
           batch was about to reuse. */
        $orphans = $batch === 0 ? $this->tags->deleteOrphans() : 0;

        return ['products' => count($ids), 'added' => $added, 'removed' => $removed, 'failures' => $failures, 'orphans' => $orphans];
    }

    /**
     * Managed = what a source hands down now, and what the engine ever wrote.
     * A word somebody typed is in neither, so it is never taken out.
     *
     * @return array<string, bool>
     */
    private function managed(): array
    {
        $managed = $this->sources->managed();

        foreach ($this->sources->liveWords() as $list) {
            foreach ($list as $w) {
                $managed[$w['key']] = true;
            }
        }

        return $managed;
    }

    /** One product, now — a product page was saved. @return bool whether anything changed */
    public function applyProduct(int $idProduct): bool
    {
        $diff = $this->plan([$idProduct]);

        if ($diff === null || $diff->isEmpty()) {
            return false;
        }

        $this->apply($diff, 0);

        return true;
    }

    /** The background pass, in the back office only, when switched on. @return int products written */
    public function runIfDue(int $now): int
    {
        if (!self::isAutomatic() || $now - (int) Configuration::get(self::CFG_CHECKED) < self::CHECK_EVERY) {
            return 0;
        }

        /* Marked before running: two requests in the same second do not both run. */
        Configuration::updateValue(self::CFG_CHECKED, (string) $now);

        $diff = $this->plan();

        if ($diff === null || $diff->isEmpty()) {
            return 0;
        }

        return $this->apply($diff, self::BATCH)['products'];
    }

    /**
     * One product, explained: every word it should carry and where it comes
     * from, and the words it carries that no source hands down (typed by a
     * person, or waiting to be taken out). NULL when it cannot be known.
     *
     * @return array{expected: array<string, array{word: string, langs: int[], sources: string[], carried: bool}>, other: array<string, array{word: string, managed: bool}>}|null
     */
    public function explain(int $idProduct): ?array
    {
        $expected = $this->expected([$idProduct]);

        if ($expected === null) {
            return null;
        }

        $mine = $expected[$idProduct] ?? [];
        $current = $this->tags->current([$idProduct])[$idProduct] ?? [];
        $managed = $this->managed();
        $out = ['expected' => [], 'other' => []];

        foreach ($mine as $key => $entry) {
            $entry['carried'] = array_diff($entry['langs'], array_keys($current[$key] ?? [])) === [];
            $out['expected'][$key] = $entry;
        }

        foreach ($current as $key => $langs) {
            if (!isset($mine[$key])) {
                $out['other'][$key] = ['word' => (string) $key, 'managed' => isset($managed[$key])];
            }
        }

        ksort($out['expected']);
        ksort($out['other']);

        return $out;
    }
}
