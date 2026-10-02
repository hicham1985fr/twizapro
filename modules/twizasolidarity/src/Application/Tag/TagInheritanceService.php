<?php
/**
 * TWIZA Solidarity — runs tag inheritance: reads, asks the engine, writes.
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  EVERY RUN IS A DIFF, AND A DRY RUN IS THE SAME DIFF UNWRITTEN.        │
 * │                                                                        │
 * │  For each tag in play it reads five sets — the products its rules'     │
 * │  rayons hold, the live exceptions, the ledger, the links, the default  │
 * │  categories — and TagInheritance::plan() says what to add, adopt and   │
 * │  take back. Writing changes the links through PrestaShop's Product     │
 * │  API (addToCategories / deleteCategory), never by SQL, and the ledger  │
 * │  after each link that was really written. Running it twice writes      │
 * │  nothing the second time.                                              │
 * │                                                                        │
 * │  A run is scoped to one tag, to a list of products, or to everything.  │
 * │  A product's save runs it for that one product.                        │
 * │                                                                        │
 * │  THEN THE SHELVES (ADR-326). Once the family links are reconciled,     │
 * │  ShelfSyncService takes a product off the shelves of a family it just  │
 * │  lost, and puts it on the shelf its Type maps to in every family it is │
 * │  in — the same step for a rule, an exception, a save and the CLI.      │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * IT NEVER READS A PRICE. The link is written on a Product handle that is
 * never loaded: addToCategories() and deleteCategory() need only its id.
 *
 * NOTHING HERE SENDS ANYTHING.
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Solidarity\Application\Tag;

use Twiza\Solidarity\Domain\Tag\ShelfMap;
use Twiza\Solidarity\Domain\Tag\TagInheritance;
use Twiza\Solidarity\Infrastructure\Persistence\TagInheritanceRepository;
use Twiza\Solidarity\Infrastructure\Persistence\TagRepository;
use Twiza\Solidarity\Infrastructure\PrestaShop\FacetCache;
use Twiza\Solidarity\Infrastructure\PrestaShop\Logger;

if (!defined('_PS_VERSION_')) {
    exit;
}

final class TagInheritanceService
{
    /**
     * True while a run writes. A link written here fires nothing that saves
     * a product today, but a module that hooks one tomorrow would bring the
     * save hook back into a run already under way.
     *
     * @var bool
     */
    private static $running = false;

    /** @var TagInheritanceRepository */
    private $repository;

    /** @var TagRepository */
    private $tags;

    /** @var TagCatalogueService */
    private $catalogue;

    /** @var ShelfSyncService */
    private $shelves;

    public function __construct(?TagInheritanceRepository $repository = null, ?TagRepository $tags = null,
        ?ShelfSyncService $shelves = null)
    {
        $this->repository = $repository ?: new TagInheritanceRepository();
        $this->tags = $tags ?: new TagRepository();
        $this->shelves = $shelves ?: new ShelfSyncService(null, $this->repository, $this->tags);
        $this->catalogue = new TagCatalogueService($this->tags, $this->shelves);
    }

    public static function isRunning(): bool
    {
        return self::$running;
    }

    /**
     * Plan — and, with $apply, write — inheritance.
     *
     * @param int|null           $onlyTag    one tag, or every tag in play
     * @param int[]|null         $productIds these products, or every one
     * @param array<int, int[]>  $suppose    tag => sources taken as if they
     *                                       were rules — for a dry run only,
     *                                       never written anywhere
     *
     * @return array{applied: bool, refused: string, tags: array<int, array<string, mixed>>,
     *               totals: array<string, int>, failed: string[], shelves: array<string, mixed>}
     */
    public function run(bool $apply, ?int $onlyTag = null, ?array $productIds = null, array $suppose = []): array
    {
        $report = ['applied' => false, 'refused' => '', 'tags' => [],
            'totals' => ['add' => 0, 'adopt' => 0, 'remove' => 0, 'kept_default' => 0, 'ledger_drop' => 0],
            'failed' => [], 'shelves' => self::NO_SHELVES];

        if ($apply && $suppose !== []) {
            $report['refused'] = 'A supposed rule is never applied: record it first.';

            return $report;
        }

        if ($apply && self::$running) {
            $report['refused'] = 'A run is already under way.';

            return $report;
        }

        if ($productIds !== null) {
            $productIds = array_values(array_unique(array_filter(array_map('intval', $productIds))));
        }

        $sources = $this->repository->activeSources();

        foreach ($suppose as $idTag => $list) {
            $sources[(int) $idTag] = array_values(array_unique(array_merge($sources[(int) $idTag] ?? [],
                array_map('intval', (array) $list))));
        }

        $inPlay = $onlyTag !== null
            ? [$onlyTag]
            : array_values(array_unique(array_merge($this->repository->tagsInPlay($productIds), array_map('intval', array_keys($suppose)))));

        if ($apply) {
            self::$running = true;
        }

        try {
            foreach ($inPlay as $idTag) {
                /* Only a real tag: a rule naming a category that has since
                   left the tag branch is never acted on. */
                if (!$this->tags->isTag((int) $idTag)) {
                    continue;
                }

                $plan = $this->planFor((int) $idTag, $sources[(int) $idTag] ?? [], $productIds);

                if ($apply) {
                    $report['failed'] = array_merge($report['failed'], $this->write((int) $idTag, $plan));
                }

                foreach (TagInheritance::counts($plan) + ['ledger_drop' => count($plan['ledger_drop'])] as $key => $n) {
                    $report['totals'][$key] += $n;
                }

                $report['tags'][(int) $idTag] = $plan;
            }

            $report['shelves'] = $this->shelve($apply, $report['tags'], $onlyTag, $productIds);
            $report['failed'] = array_merge($report['failed'], $report['shelves']['failed']);
        } finally {
            if ($apply) {
                self::$running = false;
            }
        }

        $report['applied'] = $apply;

        /* Adopting writes only the ledger; adding or removing a family or a
           shelf link changes what a category holds, which the filter counts
           read. */
        if ($apply && ($report['totals']['add'] + $report['totals']['remove'] + $report['shelves']['written']) > 0) {
            FacetCache::invalidate();
        }

        $s = $report['shelves']['totals'];

        if ($apply && ($report['totals']['add'] + $report['totals']['remove'] + $report['totals']['adopt']
            + $report['shelves']['written']) > 0) {
            (new Logger())->info(sprintf('tag inheritance: %d link(s) added, %d adopted, %d removed; shelves: %d placed, %d taken off, %d moved%s.',
                $report['totals']['add'], $report['totals']['adopt'], $report['totals']['remove'],
                $s['shelve'], $s['unshelve'], $s['move'],
                $productIds !== null ? ' on product(s) ' . implode(', ', array_slice($productIds, 0, 20)) : ''));
        }

        return $report;
    }

    /** What a product's save calls. Never throws past the caller's guard. */
    public function reconcileProduct(int $idProduct): array
    {
        if ($idProduct < 1 || self::$running) {
            return ['applied' => false, 'refused' => '', 'tags' => [], 'totals' => [], 'failed' => [], 'shelves' => self::NO_SHELVES];
        }

        return $this->run(true, null, [$idProduct]);
    }

    /* ══════════════════════════ rules ══════════════════════════ */

    /** @return array{ok: bool, message: string, params?: array<string, mixed>} */
    public function addRule(int $idTag, int $idSource, int $employee, int $idLang): array
    {
        if (!$this->tags->isTag($idTag)) {
            return ['ok' => false, 'message' => 'That is not a tag.'];
        }

        $tree = $this->repository->tree($idLang);
        $home = (int) \Configuration::get('PS_HOME_CATEGORY');
        $why = TagInheritance::refuseSource(
            $idTag,
            $idSource,
            !isset($tree[$idSource]) || $tree[$idSource]['depth'] < 1 || $idSource === $home,
            TagInheritanceRepository::within($tree, $idSource, TagRepository::tagRoot()),
            TagInheritanceRepository::within($tree, $idSource, TagRepository::universeRoot())
        );

        if ($why !== '') {
            return ['ok' => false, 'message' => $why];
        }

        $outcome = $this->repository->addRule($idTag, $idSource, $employee);

        if ($outcome === 'already') {
            return ['ok' => false, 'message' => 'This category already feeds this tag.'];
        }

        if ($outcome === 'failed') {
            return ['ok' => false, 'message' => 'The rule could not be saved.'];
        }

        $run = $this->run(true, $idTag);

        return ['ok' => true,
            'message' => 'The tag now inherits from this category: %add% product(s) added, %adopt% already carrying it, %remove% removed.',
            'params' => $this->params($run), 'shelves' => $this->shelfTotals($run['shelves'])];
    }

    /** @return array{ok: bool, message: string, params?: array<string, mixed>} */
    public function withdrawRule(int $idRule, int $employee): array
    {
        $rule = $this->repository->rule($idRule);

        if ($rule === null || (int) $rule['active'] !== 1) {
            return ['ok' => false, 'message' => 'That rule is not in force.'];
        }

        if (!$this->repository->withdrawRule($idRule, $employee)) {
            return ['ok' => false, 'message' => 'The rule could not be saved.'];
        }

        $run = $this->run(true, (int) $rule['id_category_tag']);

        return ['ok' => true,
            'message' => 'The tag no longer inherits from this category: %remove% product(s) lost it.',
            'params' => $this->params($run), 'shelves' => $this->shelfTotals($run['shelves'])];
    }

    /* ══════════════════════════ exceptions ══════════════════════════ */

    /**
     * « Add the tag to the selected products »: each gets an `include`
     * exception — it carries the tag whatever its rayon.
     *
     * @param int[] $productIds
     *
     * @return array{ok: bool, message: string, params?: array<string, mixed>}
     */
    public function includeProducts(int $idTag, array $productIds, string $note, int $employee): array
    {
        if (!$this->tags->isTag($idTag)) {
            return ['ok' => false, 'message' => 'That is not a tag.'];
        }

        $why = TagInheritance::refuseOverride(TagInheritance::INCLUDE, $note);

        if ($why !== '') {
            return ['ok' => false, 'message' => $why];
        }

        $ids = $this->ids($productIds);
        $recorded = 0;

        foreach ($ids as $idProduct) {
            $live = $this->repository->liveOverride($idProduct, $idTag);

            if ($live !== null && $live['mode'] === TagInheritance::INCLUDE) {
                continue;
            }

            if ($live !== null) {
                $this->repository->withdrawOverride((int) $live['id_ts_tag_product_override'], $employee);
            }

            $recorded += $this->repository->addOverride($idProduct, $idTag, TagInheritance::INCLUDE, $note, $employee) ? 1 : 0;
        }

        $run = $this->run(true, $idTag, $ids);

        return ['ok' => true,
            'message' => '%count% product(s) now carry the tag by hand; %add% link(s) written.',
            'params' => ['%count%' => $recorded] + $this->params($run), 'shelves' => $this->shelfTotals($run['shelves'])];
    }

    /**
     * « Remove the tag from the selected products ». A product a rule
     * covers would get the tag straight back, so it gets an `exclude`
     * exception — which needs a reason. Any other loses the link, as it
     * always did, and a hand-made `include` on it is withdrawn.
     *
     * @param int[] $productIds
     *
     * @return array{ok: bool, message: string, params?: array<string, mixed>}
     */
    public function removeProducts(int $idTag, array $productIds, string $reason, int $employee): array
    {
        if (!$this->tags->isTag($idTag)) {
            return ['ok' => false, 'message' => 'That is not a tag.'];
        }

        if (mb_strlen(trim($reason)) > TagInheritance::REASON_MAX) {
            return ['ok' => false, 'message' => TagInheritance::REFUSED_REASON_LONG];
        }

        $ids = $this->ids($productIds);
        $state = $this->repository->stateOf($idTag, $ids);
        $excluded = 0;
        $needReason = 0;
        $direct = [];

        foreach ($ids as $idProduct) {
            $live = $this->repository->liveOverride($idProduct, $idTag);

            if (($state[$idProduct]['covered_by'] ?? 0) > 0) {
                if ($live !== null && $live['mode'] === TagInheritance::EXCLUDE) {
                    continue;
                }

                if (trim($reason) === '') {
                    ++$needReason;

                    continue;
                }

                if ($live !== null) {
                    $this->repository->withdrawOverride((int) $live['id_ts_tag_product_override'], $employee);
                }

                $excluded += $this->repository->addOverride($idProduct, $idTag, TagInheritance::EXCLUDE, $reason, $employee) ? 1 : 0;

                continue;
            }

            if ($live !== null && $live['mode'] === TagInheritance::INCLUDE) {
                $this->repository->withdrawOverride((int) $live['id_ts_tag_product_override'], $employee);
            }

            $direct[] = $idProduct;
        }

        $byHand = $direct === [] ? ['changed' => 0, 'shelves' => self::NO_SHELVES]
            : $this->catalogue->tagProducts($idTag, $direct, false);
        $removed = (int) $byHand['changed'];
        $run = $this->run(true, $idTag, $ids);
        $shelves = $this->shelfTotals($byHand['shelves'] ?? self::NO_SHELVES, $run['shelves']);

        $params = ['%excluded%' => $excluded, '%removed%' => $removed + (int) $run['totals']['remove'], '%refused%' => $needReason];

        if ($needReason > 0) {
            return ['ok' => false,
                'message' => '%refused% product(s) inherit this tag from their category: write a reason to exclude them. %excluded% excluded, %removed% removed.',
                'params' => $params, 'shelves' => $shelves];
        }

        return ['ok' => true, 'message' => '%excluded% product(s) excluded from the tag, %removed% link(s) removed.', 'params' => $params,
            'shelves' => $shelves];
    }

    /** @return array{ok: bool, message: string} */
    public function withdrawOverride(int $idOverride, int $employee): array
    {
        $row = $this->repository->override($idOverride);

        if ($row === null || (int) $row['active'] !== 1) {
            return ['ok' => false, 'message' => 'That exception is not in force.'];
        }

        if (!$this->repository->withdrawOverride($idOverride, $employee)) {
            return ['ok' => false, 'message' => 'The exception could not be saved.'];
        }

        $run = $this->run(true, (int) $row['id_category_tag'], [(int) $row['id_product']]);

        return ['ok' => true, 'message' => $row['mode'] === TagInheritance::EXCLUDE
            ? 'Exception withdrawn: the product follows its category again.'
            : 'Exception withdrawn. The product keeps the tag as an ordinary link until somebody removes it.',
            'shelves' => $this->shelfTotals($run['shelves'])];
    }

    /* ══════════════════════════ helpers ══════════════════════════ */

    /** A run that touched no shelf. */
    public const NO_SHELVES = ['families' => [],
        'totals' => ['shelve' => 0, 'unshelve' => 0, 'move' => 0, 'kept_default' => 0, 'orphans' => 0],
        'written' => 0, 'failed' => [], 'refused' => []];

    /**
     * The shelves, after the family links: the products each family plan
     * adds and takes away — written already, or supposed on a dry run.
     *
     * A shelf error is reported, never thrown: the family links are written
     * by now, and a product's save goes through whatever its shelves do.
     *
     * @param array<int, array<string, mixed>> $plans tag => its plan
     * @param int[]|null                       $productIds
     *
     * @return array<string, mixed>
     */
    private function shelve(bool $apply, array $plans, ?int $onlyTag, ?array $productIds): array
    {
        if ($onlyTag !== null && !ShelfMap::hasShelves($onlyTag)) {
            return self::NO_SHELVES;
        }

        $changes = [];

        foreach ($plans as $idTag => $plan) {
            if (ShelfMap::hasShelves((int) $idTag)) {
                $changes[(int) $idTag] = [
                    'added' => array_map('intval', array_keys($plan['add'] ?? [])),
                    'removed' => array_map('intval', array_keys($plan['remove'] ?? [])),
                ];
            }
        }

        try {
            return $this->shelves->sync($apply, $changes, $onlyTag, $productIds);
        } catch (\Throwable $e) {
            return ['failed' => ['shelves: ' . $e->getMessage()]] + self::NO_SHELVES;
        }
    }

    /**
     * @param int[]      $sources
     * @param int[]|null $productIds
     *
     * @return array<string, mixed>
     */
    private function planFor(int $idTag, array $sources, ?array $productIds): array
    {
        $covered = $this->repository->coveredBy($sources, $productIds);
        $overrides = $this->repository->overrides($idTag, $productIds);
        $ledger = $this->repository->ledger($idTag, $productIds);
        $ids = array_keys($covered + $overrides + $ledger);
        $facts = $this->repository->productFacts($ids);

        $plan = TagInheritance::plan($idTag, [
            'covered' => $covered,
            'overrides' => $overrides,
            'ledger' => $ledger,
            'carried' => $this->repository->carried($idTag, $ids),
            'defaults' => $facts['defaults'],
            'active' => $facts['active'],
            'scope' => $productIds,
        ]);

        $plan['sources'] = $sources;
        $plan['covered'] = count($covered);

        return $plan;
    }

    /**
     * Write one tag's plan. The ledger follows a link only once the link is
     * really written, so a failure leaves the next run to try again.
     *
     * @param array<string, mixed> $plan
     *
     * @return string[] what failed
     */
    private function write(int $idTag, array $plan): array
    {
        $failed = [];

        foreach ($plan['remove'] as $idProduct => $why) {
            if (!$this->handle((int) $idProduct)->deleteCategory($idTag)) {
                $failed[] = 'remove ' . $idProduct . ' from ' . $idTag;
            }
        }

        foreach ($plan['ledger_drop'] as $idProduct => $why) {
            $this->repository->release((int) $idProduct, $idTag, (string) $why);
        }

        foreach ($plan['add'] as $idProduct => $why) {
            if (!$this->handle((int) $idProduct)->addToCategories([$idTag])) {
                $failed[] = 'add ' . $idProduct . ' to ' . $idTag;
                unset($plan['ledger_add'][$idProduct]);
            }
        }

        foreach ($plan['ledger_add'] as $idProduct => $row) {
            if (!$this->repository->hold((int) $idProduct, $idTag, (int) $row['source'], (string) $row['origin'])) {
                $failed[] = 'hold ' . $idProduct . ' on ' . $idTag;
            }
        }

        return $failed;
    }

    /**
     * A Product that is never loaded: the two category methods read nothing
     * but its id, and loading it would read its price for nothing.
     */
    private function handle(int $idProduct): \Product
    {
        $product = new \Product();
        $product->id = $idProduct;

        return $product;
    }

    /**
     * @param int[] $productIds
     *
     * @return int[]
     */
    private function ids(array $productIds): array
    {
        return array_values(array_unique(array_filter(array_map('intval', $productIds))));
    }

    /**
     * Shelve, unshelve and move, summed over one or more shelf steps — what
     * the screen reports under the tag's own sentence.
     *
     * @param array<string, mixed> ...$steps
     *
     * @return array{shelve: int, unshelve: int, move: int}
     */
    private function shelfTotals(array ...$steps): array
    {
        $out = ['shelve' => 0, 'unshelve' => 0, 'move' => 0];

        foreach ($steps as $step) {
            foreach ($out as $key => $n) {
                $out[$key] = $n + (int) ($step['totals'][$key] ?? 0);
            }
        }

        return $out;
    }

    /** @return array<string, int> */
    private function params(array $run): array
    {
        return [
            '%add%' => (int) ($run['totals']['add'] ?? 0),
            '%adopt%' => (int) ($run['totals']['adopt'] ?? 0),
            '%remove%' => (int) ($run['totals']['remove'] ?? 0),
        ];
    }
}
