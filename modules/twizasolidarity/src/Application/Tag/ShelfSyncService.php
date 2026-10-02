<?php
/**
 * TWIZA Solidarity — keeps a family's shelves in step with its link and the
 * product's Type (ADR-326).
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  ONE PATH FOR EVERY CALLER.                                            │
 * │                                                                        │
 * │  TagInheritanceService::run() calls it after a run's family links are  │
 * │  reconciled — so a rule applied, a rule withdrawn, an exception and a  │
 * │  product's save all shelve and unshelve the same way — and             │
 * │  TagCatalogueService::tagProducts() calls it after the main-tags       │
 * │  screen removes a family by hand. It reads the sets, ShelfSync::plan() │
 * │  decides, and the links change through the Product API                 │
 * │  (addToCategories / deleteCategory), never by SQL.                     │
 * │                                                                        │
 * │  IT NEVER DROPS THE FACET CACHE ITSELF: its callers do, once per run,  │
 * │  counting the shelf links it changed.                                  │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * IT NEVER READS A PRICE: the Product it writes through is never loaded.
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Solidarity\Application\Tag;

use Twiza\Solidarity\Domain\Tag\ShelfMap;
use Twiza\Solidarity\Domain\Tag\ShelfSync;
use Twiza\Solidarity\Infrastructure\Persistence\ShelfRepository;
use Twiza\Solidarity\Infrastructure\Persistence\TagInheritanceRepository;
use Twiza\Solidarity\Infrastructure\Persistence\TagRepository;

if (!defined('_PS_VERSION_')) {
    exit;
}

final class ShelfSyncService
{
    /** @var ShelfRepository */
    private $shelves;

    /** @var TagInheritanceRepository */
    private $inheritance;

    /** @var TagRepository */
    private $tags;

    public function __construct(?ShelfRepository $shelves = null, ?TagInheritanceRepository $inheritance = null,
        ?TagRepository $tags = null)
    {
        $this->shelves = $shelves ?: new ShelfRepository();
        $this->inheritance = $inheritance ?: new TagInheritanceRepository();
        $this->tags = $tags ?: new TagRepository();
    }

    /**
     * Plan — and, with $apply, write — the shelves of every family that has
     * them, or of one.
     *
     * @param array<int, array{added?: int[], removed?: int[]}> $changes
     *        family => the products whose family link this run adds or takes
     *        away. On an applying run they are already written; on a dry run
     *        they are supposed.
     * @param int|null   $onlyFamily one family, or every one with shelves
     * @param int[]|null $productIds these products, or every one
     * @param bool       $activeOnly as the inheritance engine: an inactive
     *                   product is left as it is
     *
     * @return array{families: array<int, array<string, mixed>>,
     *               totals: array{shelve: int, unshelve: int, move: int, kept_default: int, orphans: int},
     *               written: int, failed: string[], refused: string[]}
     */
    public function sync(bool $apply, array $changes, ?int $onlyFamily = null, ?array $productIds = null,
        bool $activeOnly = true): array
    {
        $report = ['families' => [], 'totals' => ['shelve' => 0, 'unshelve' => 0, 'move' => 0, 'kept_default' => 0, 'orphans' => 0],
            'written' => 0, 'failed' => [], 'refused' => []];

        $conflicts = ShelfMap::conflicts();

        if ($conflicts !== []) {
            $report['refused'] = $conflicts;

            return $report;
        }

        if ($productIds !== null) {
            $productIds = array_values(array_unique(array_filter(array_map('intval', $productIds))));
        }

        foreach (ShelfMap::families() as $family) {
            if ($onlyFamily !== null && $onlyFamily !== $family) {
                continue;
            }

            if (!$this->tags->isTag($family)) {
                $report['refused'][] = sprintf('family %d is not a main tag: its shelves are left alone', $family);
                continue;
            }

            $map = ShelfMap::typesByShelf($family);
            $stray = array_diff(array_keys($map), $this->shelves->childrenOf($family));

            if ($stray !== []) {
                $report['refused'][] = sprintf('shelf %s is not a child of family %d: its shelves are left alone',
                    implode(', ', $stray), $family);
                continue;
            }

            $plan = $this->planFor($family, $map, $changes[$family] ?? [], $apply, $productIds, $activeOnly);

            if ($apply) {
                $written = $this->write($plan);
                $report['written'] += $written['written'];
                $report['failed'] = array_merge($report['failed'], $written['failed']);
            }

            foreach (ShelfSync::counts($plan) as $key => $n) {
                $report['totals'][$key] += $n;
            }

            $report['families'][$family] = $plan;
        }

        return $report;
    }

    /**
     * @param array<int, string[]>                   $map
     * @param array{added?: int[], removed?: int[]}  $change
     * @param int[]|null                             $productIds
     *
     * @return array<string, mixed>
     */
    private function planFor(int $family, array $map, array $change, bool $apply, ?array $productIds, bool $activeOnly): array
    {
        $added = array_map('intval', $change['added'] ?? []);
        $removed = array_map('intval', $change['removed'] ?? []);

        $members = array_map(static function () {
            return true;
        }, $this->shelves->links([$family], $productIds));
        $links = $this->shelves->links(array_keys($map), $productIds);

        $released = [];

        foreach ($removed as $p) {
            if ($productIds !== null && !in_array($p, $productIds, true)) {
                continue;
            }

            /* Written: what the database says. Supposed: what the run would do. */
            if ($apply && !empty($members[$p])) {
                continue;
            }

            unset($members[$p]);
            $released[$p] = true;
        }

        if (!$apply) {
            foreach ($added as $p) {
                if ($productIds === null || in_array($p, $productIds, true)) {
                    $members[$p] = true;
                }
            }
        }

        $ids = array_keys($members + $released + $links);
        $facts = $this->inheritance->productFacts($ids);

        $plan = ShelfSync::plan($map, [
            'members' => $members,
            'released' => $released,
            'types' => $this->shelves->types($ids),
            'links' => $links,
            'defaults' => $facts['defaults'],
            'active' => $activeOnly ? $facts['active'] : null,
            'scope' => $productIds,
        ]);

        $plan['family'] = $family;
        $plan['members'] = count($members);

        return $plan;
    }

    /**
     * Take back first, then put on: a move is never two shelves at once.
     *
     * @param array<string, mixed> $plan
     *
     * @return array{written: int, failed: string[]}
     */
    private function write(array $plan): array
    {
        $out = ['written' => 0, 'failed' => []];

        foreach ($plan['remove'] as $idProduct => $shelves) {
            foreach (array_keys($shelves) as $idShelf) {
                if ($this->handle((int) $idProduct)->deleteCategory((int) $idShelf)) {
                    ++$out['written'];
                } else {
                    $out['failed'][] = 'unshelve ' . $idProduct . ' from ' . $idShelf;
                }
            }
        }

        foreach ($plan['add'] as $idProduct => $idShelf) {
            if ($this->handle((int) $idProduct)->addToCategories([(int) $idShelf])) {
                ++$out['written'];
            } else {
                $out['failed'][] = 'shelve ' . $idProduct . ' on ' . $idShelf;
            }
        }

        return $out;
    }

    /** A Product that is never loaded: the two category methods need only its id. */
    private function handle(int $idProduct): \Product
    {
        $product = new \Product();
        $product->id = $idProduct;

        return $product;
    }
}
