<?php
/**
 * TWIZA Keywords — the words a product SHOULD carry, and where each comes from
 * (CPS §7 « effective_search_tags = union de tous les niveaux − doublons »).
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  THE ORDER IS THE RULE (kept from bin/taxonomy/inherit.php):            │
 * │   1. every source the product belongs to hands down its words — the    │
 * │      union, one entry per normalised word, every source recorded;      │
 * │   2. a word somebody declared NOT inheritable leaves every product;    │
 * │   3. R8 — a word this product refuses leaves this product.             │
 * │  2 and 3 come last so no source can override a person's decision.      │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * LANGUAGES: a source word written for every language (id_lang 0) is carried
 * in all of them, one written for a language only in that one. The union of
 * two sources is the union of their languages.
 *
 * PURE. No database, no clock.
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Keywords\Domain;

if (!defined('_PS_VERSION_')) {
    exit;
}

final class EffectiveKeywords
{
    /**
     * @param array<int, string[]>                                         $productSources id_product => [source key « type:id »]
     * @param array<string, array<int, array{word: string, key: string, lang: int}>> $sourceWords    source key => its live words
     * @param array<string, bool>                                          $decisions      word key => inheritable
     * @param array<int, array<string, bool>>                              $exclusions     id_product => [word key => true]
     * @param int[]                                                        $languages      every language id
     *
     * @return array<int, array<string, array{word: string, langs: int[], sources: string[]}>>
     */
    public static function compute(array $productSources, array $sourceWords, array $decisions,
                                   array $exclusions, array $languages): array
    {
        $out = [];

        foreach ($productSources as $idProduct => $sources) {
            foreach ($sources as $source) {
                foreach ($sourceWords[$source] ?? [] as $w) {
                    $key = $w['key'];

                    if ($key === '' || !($decisions[$key] ?? true) || isset($exclusions[$idProduct][$key])) {
                        continue;
                    }

                    if (!isset($out[$idProduct][$key])) {
                        $out[$idProduct][$key] = ['word' => $w['word'], 'langs' => [], 'sources' => []];
                    }

                    $entry = &$out[$idProduct][$key];
                    $langs = (int) $w['lang'] === 0 ? $languages : [(int) $w['lang']];
                    $entry['langs'] = array_values(array_unique(array_merge($entry['langs'], array_intersect($langs, $languages))));
                    sort($entry['langs']);

                    if (!in_array($source, $entry['sources'], true)) {
                        $entry['sources'][] = $source;
                    }

                    unset($entry);
                }
            }
        }

        return $out;
    }
}
