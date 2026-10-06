<?php
/**
 * TWIZA Keywords — what a module answers for a kind of source it owns.
 *
 * The CPS hands words down from a univers (« Tissage Zemmour – Khémisset →
 * Zemmour ; Khémisset … »). A univers is twizauniverse's, and this module does
 * not read another module's tables: the owner says which univers exist and
 * which products are in each, and this module keeps the words.
 *
 * Returned from the hook `actionTwizaKeywordSources` (KeywordSources::HOOK).
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Keywords\Extension;

if (!defined('_PS_VERSION_')) {
    exit;
}

interface KeywordSourceProvider
{
    /**
     * The kinds of source this module owns: type => its name, in the
     * employee's language (« Univers »).
     *
     * @return array<string, string>
     */
    public function types(int $idLang): array;

    /**
     * Every source of that kind an employee may give words to: id => name.
     *
     * @return array<int, string>
     */
    public function sources(string $type, int $idLang): array;

    /**
     * Which products each source holds, ACTIVE products only.
     *
     * @param int[]      $sourceIds
     * @param int[]|null $productIds only these products, or all
     *
     * @return array<int, int[]> id_product => [source id]
     */
    public function members(string $type, array $sourceIds, ?array $productIds): array;
}
