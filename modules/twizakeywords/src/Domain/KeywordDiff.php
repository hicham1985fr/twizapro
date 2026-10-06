<?php
/**
 * TWIZA Keywords — what to write and what to take out, from what a product
 * SHOULD carry and what it DOES.
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  THE RULE THAT PROTECTS PEOPLE'S WORK (kept from inherit.php):          │
 * │  a tag is taken out only when its word is MANAGED — the engine wrote   │
 * │  it once, or a source hands it down. A word somebody typed by hand is  │
 * │  in no list, so it is never touched. Without this rule an inheritance  │
 * │  engine is a machine for erasing other people's work.                  │
 * │                                                                        │
 * │  And T08: a synonym taken out of a source leaves the products — which  │
 * │  is why the registry of words the engine wrote exists at all.          │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * PURE.
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Keywords\Domain;

if (!defined('_PS_VERSION_')) {
    exit;
}

final class KeywordDiff
{
    /** @var array<int, array<int, string[]>> id_product => id_lang => [words] */
    public $add = [];

    /** @var array<int, array<string, int[]>> id_product => word key => [id_tag] */
    public $remove = [];

    /** @var int (product, word) pairs already carried in every language they should be */
    public $kept = 0;

    /** @var int (product, word) pairs a person typed, left alone */
    public $human = 0;

    /**
     * @param array<int, array<string, array{word: string, langs: int[], sources: string[]}>> $expected
     * @param array<int, array<string, array<int, int>>> $current  id_product => word key => id_lang => id_tag
     * @param array<string, bool>                        $managed  word key => true
     */
    public static function between(array $expected, array $current, array $managed): self
    {
        $d = new self();

        foreach ($expected as $idProduct => $words) {
            foreach ($words as $key => $entry) {
                $has = $current[$idProduct][$key] ?? [];
                $missing = array_values(array_diff($entry['langs'], array_keys($has)));

                if ($missing === []) {
                    ++$d->kept;

                    continue;
                }

                foreach ($missing as $idLang) {
                    $d->add[$idProduct][$idLang][] = $entry['word'];
                }
            }
        }

        foreach ($current as $idProduct => $words) {
            foreach ($words as $key => $tags) {
                $want = $expected[$idProduct][$key]['langs'] ?? [];

                foreach ($tags as $idLang => $idTag) {
                    if (in_array((int) $idLang, $want, true)) {
                        continue;
                    }

                    if (!isset($managed[$key])) {
                        ++$d->human;

                        continue;
                    }

                    $d->remove[$idProduct][$key][] = (int) $idTag;
                }
            }
        }

        return $d;
    }

    public function isEmpty(): bool
    {
        return $this->add === [] && $this->remove === [];
    }

    public function wordsToAdd(): int
    {
        $n = 0;

        foreach ($this->add as $langs) {
            foreach ($langs as $words) {
                $n += count($words);
            }
        }

        return $n;
    }

    public function linksToRemove(): int
    {
        $n = 0;

        foreach ($this->remove as $words) {
            foreach ($words as $tags) {
                $n += count($tags);
            }
        }

        return $n;
    }

    /** @return int[] every product the diff touches */
    public function products(): array
    {
        $ids = array_unique(array_merge(array_keys($this->add), array_keys($this->remove)));
        sort($ids);

        return $ids;
    }

    /** The same diff, kept to these products. */
    public function only(array $productIds): self
    {
        $keep = array_flip(array_map('intval', $productIds));
        $d = clone $this;
        $d->add = array_intersect_key($this->add, $keep);
        $d->remove = array_intersect_key($this->remove, $keep);

        return $d;
    }
}
