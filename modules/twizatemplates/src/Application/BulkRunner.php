<?php
/**
 * TWIZA Templates — a template applied to many products, and taken back
 * (step 4, owner 2026-10-12: « مع معاينة وإمكانية التراجع »).
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  BATCHES. The host stops a long request without a word, so a run is a  │
 * │  queue: each request takes the next BATCH products, and the screen     │
 * │  asks again until none is left. A run interrupted halfway resumes     │
 * │  where it stopped — every product's state is on its own row.          │
 * │                                                                        │
 * │  BEFORE, THEN AFTER. Each product's snapshot is written BEFORE the     │
 * │  template touches it, so an undo always has what to put back, and an  │
 * │  undo only takes back the collections and badges this run added.      │
 * │                                                                        │
 * │  A product with nothing to change is marked « skipped » and left       │
 * │  alone — it is not even re-saved.                                     │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Templates\Application;

use Twiza\Templates\Infrastructure\RunRepository;
use Twiza\Templates\Infrastructure\TemplateRepository;

if (!defined('_PS_VERSION_')) {
    exit;
}

final class BulkRunner
{
    public const BATCH = 12;

    /** @var TemplateApplier */
    private $applier;

    /** @var RunRepository */
    private $runs;

    /** @var TemplateRepository */
    private $templates;

    public function __construct(TemplateApplier $applier, ?RunRepository $runs = null, ?TemplateRepository $templates = null)
    {
        $this->applier = $applier;
        $this->runs = $runs ?: new RunRepository();
        $this->templates = $templates ?: new TemplateRepository();
    }

    /**
     * The next batch of a run. @return int how many products are left
     */
    public function step(int $idRun, int $employee, int $idShop): int
    {
        $run = $this->runs->get($idRun);

        if ($run === null || (string) $run['status'] !== 'running') {
            return 0;
        }

        $spec = $this->templates->get((int) $run['id_ts_product_template']);

        /* A product left « applying » by an interrupted request comes first: its
           state BEFORE is already on its row and is kept; applying again only
           does what is still missing (plan() reads the product as it is now). */
        $queue = array_merge($this->runs->items($idRun, 'applying', self::BATCH), $this->runs->items($idRun, 'pending', self::BATCH));

        foreach (array_slice($queue, 0, self::BATCH) as $item) {
            $idItem = (int) $item['id_ts_product_template_run_item'];
            $idProduct = (int) $item['id_product'];
            $resumed = (string) $item['state'] === 'applying';

            if ($spec === null) {
                $this->runs->updateItem($idItem, ['state' => 'failed', 'message' => 'template deleted']);
                continue;
            }

            $before = $this->applier->snapshot($idProduct, $idShop);

            if ($before === null) {
                $this->runs->updateItem($idItem, ['state' => 'failed', 'message' => 'no such product']);
                continue;
            }

            if (!$resumed && TemplateApplier::isEmpty(TemplateApplier::plan($spec, $before))) {
                $this->runs->updateItem($idItem, ['state' => 'skipped']);
                continue;
            }

            /* the state BEFORE is on the row before anything is written */
            if (!$resumed) {
                $this->runs->updateItem($idItem, ['state' => 'applying', 'before_json' => json_encode($before)]);
            }
            $r = $this->applier->apply($spec, $idProduct, $employee, $idShop);

            if ($r['ok']) {
                $this->followSave($idProduct);
            }

            $this->runs->updateItem($idItem, [
                'state' => $r['ok'] ? 'applied' : 'failed',
                'added_json' => json_encode($r['added']),
                'message' => mb_substr(implode(' ', array_merge($r['errors'], $r['warnings'])), 0, 250),
            ]);
        }

        $left = count($this->runs->items($idRun, 'pending', 1)) + count($this->runs->items($idRun, 'applying', 1));

        if ($left === 0) {
            $this->runs->setStatus($idRun, 'done');
        }

        return $left > 0 ? (int) ($this->runs->get($idRun)['counts']['pending'] ?? 0) : 0;
    }

    /** Start taking a finished run back. */
    public function startUndo(int $idRun): bool
    {
        $run = $this->runs->get($idRun);

        if ($run === null || !in_array((string) $run['status'], ['done', 'running'], true)) {
            return false;
        }

        $this->runs->setStatus($idRun, 'undoing');

        return true;
    }

    /** The next batch of an undo. @return int how many products are left */
    public function undoStep(int $idRun, int $employee, int $idShop): int
    {
        $run = $this->runs->get($idRun);

        if ($run === null || (string) $run['status'] !== 'undoing') {
            return 0;
        }

        /* a product interrupted mid-application is taken back too */
        foreach (['applying', 'applied'] as $state) {
            foreach ($this->runs->items($idRun, $state, self::BATCH) as $item) {
                $before = json_decode((string) $item['before_json'], true);
                $added = json_decode((string) $item['added_json'], true);

                if (!is_array($before)) {
                    $this->runs->updateItem((int) $item['id_ts_product_template_run_item'], ['state' => 'failed', 'message' => 'nothing to put back']);
                    continue;
                }

                $r = $this->applier->restore((int) $item['id_product'], $before, is_array($added) ? $added : [], $employee, $idShop);

                if ($r['ok']) {
                    $this->followSave((int) $item['id_product']);
                }

                $this->runs->updateItem((int) $item['id_ts_product_template_run_item'], [
                    'state' => $r['ok'] ? 'undone' : 'failed',
                    'message' => mb_substr(implode(' ', array_merge($r['errors'], $r['warnings'])), 0, 250),
                ]);
            }
        }

        $left = count($this->runs->items($idRun, 'applied', 1)) + count($this->runs->items($idRun, 'applying', 1));

        if ($left === 0) {
            $this->runs->setStatus($idRun, 'undone');
        }

        $run = $this->runs->get($idRun);

        return (int) ($run['counts']['applied'] ?? 0) + (int) ($run['counts']['applying'] ?? 0);
    }

    /** What a save from the product page sets off — search words, shelves. */
    private function followSave(int $idProduct): void
    {
        try {
            \Hook::exec('actionAfterUpdateProductFormHandler', ['id' => $idProduct, 'form_data' => []]);
        } catch (\Throwable $e) {
            /* the product is written; its words follow at the next pass */
        }
    }
}
