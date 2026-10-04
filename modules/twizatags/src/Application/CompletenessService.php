<?php
/**
 * TWIZA Tags — the products in no collection, and the collections a product
 * is probably missing (ADR-328 §3).
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  IT WRITES NOTHING.                                                    │
 * │                                                                        │
 * │  It lists; an employee decides. Accepting a suggestion goes through    │
 * │  TagCatalogueService::tagProducts(), the same door as the bulk tool,  │
 * │  so the shelves follow and the facet cache is dropped once.           │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Tags\Application;

use Twiza\Tags\Domain\CollectionSuggestion;
use Twiza\Tags\Infrastructure\CompletenessRepository;
use Twiza\Tags\Infrastructure\TagRepository;

if (!defined('_PS_VERSION_')) {
    exit;
}

final class CompletenessService
{
    /** @var CompletenessRepository */
    private $repository;

    /** @var TagRepository */
    private $tags;

    public function __construct(?CompletenessRepository $repository = null, ?TagRepository $tags = null)
    {
        $this->repository = $repository ?: new CompletenessRepository();
        $this->tags = $tags ?: new TagRepository();
    }

    /**
     * @return array{active: int, orphans: array<int, array<string, mixed>>, orphans_total: int,
     *               missing: array<int, array<string, mixed>>, missing_total: int, collections: array<int, string>}
     */
    public function review(int $idLang, int $limit = 200): array
    {
        $collections = [];

        foreach ($this->tags->tags($idLang) as $tag) {
            $collections[(int) $tag['id_category']] = (string) $tag['name'];
        }

        $facts = $this->repository->facts(array_keys($collections));
        $offers = self::offers($facts);

        $orphans = [];
        $missing = [];

        foreach ($facts as $idProduct => $fact) {
            $offered = $offers[$idProduct] ?? [];

            if ($fact['in'] === []) {
                $orphans[$idProduct] = $offered;
            } elseif ($offered !== []) {
                $missing[$idProduct] = $offered;
            }
        }

        $names = $this->repository->names(array_keys($orphans + $missing),
            array_column($facts, 'type'), array_column($facts, 'default'), $idLang);

        return [
            'active' => count($facts),
            'orphans' => $this->rows($orphans, $facts, $names, $collections, $limit),
            'orphans_total' => count($orphans),
            'missing' => $this->rows($missing, $facts, $names, $collections, $limit),
            'missing_total' => count($missing),
            'collections' => $collections,
        ];
    }

    /**
     * What each product is offered, from the products like it.
     *
     * @param array<int, array{default: int, type: int, in: array<int, true>}> $facts
     *
     * @return array<int, array<int, float>> product => collection => share
     */
    public static function offers(array $facts): array
    {
        /* basis:key => [members, collection => count] */
        $groups = [];

        foreach ($facts as $idProduct => $fact) {
            $key = implode(':', CollectionSuggestion::basisOf($fact['type'], $fact['default']));
            $groups[$key]['members'][] = $idProduct;

            foreach (array_keys($fact['in']) as $idCollection) {
                $groups[$key]['counts'][$idCollection] = ($groups[$key]['counts'][$idCollection] ?? 0) + 1;
            }
        }

        $out = [];

        foreach ($facts as $idProduct => $fact) {
            $group = $groups[implode(':', CollectionSuggestion::basisOf($fact['type'], $fact['default']))];

            /* The product is not its own peer. */
            $counts = $group['counts'] ?? [];

            foreach (array_keys($fact['in']) as $idCollection) {
                --$counts[$idCollection];
            }

            $offered = CollectionSuggestion::offer($fact['in'], $counts, count($group['members']) - 1);

            if ($offered !== []) {
                $out[$idProduct] = $offered;
            }
        }

        return $out;
    }

    /**
     * @param array<int, array<int, float>> $products
     *
     * @return array<int, array<string, mixed>>
     */
    private function rows(array $products, array $facts, array $names, array $collections, int $limit): array
    {
        $rows = [];

        foreach ($products as $idProduct => $offered) {
            $fact = $facts[$idProduct];
            [$basis] = CollectionSuggestion::basisOf($fact['type'], $fact['default']);
            $suggestions = [];

            foreach ($offered as $idCollection => $share) {
                $suggestions[] = ['id' => $idCollection, 'name' => $collections[$idCollection] ?? ('#' . $idCollection),
                    'percent' => (int) round($share * 100)];
            }

            $rows[] = [
                'id_product' => $idProduct,
                'name' => $names['products'][$idProduct] ?? ('#' . $idProduct),
                'basis' => $basis,
                'basis_name' => $basis === CollectionSuggestion::BASIS_TYPE
                    ? ($names['types'][$fact['type']] ?? '') : ($names['categories'][$fact['default']] ?? ''),
                'in' => array_values(array_map(static function ($id) use ($collections) {
                    return $collections[$id] ?? ('#' . $id);
                }, array_keys($fact['in']))),
                'suggestions' => $suggestions,
            ];

            if (count($rows) >= $limit) {
                break;
            }
        }

        return $rows;
    }
}
