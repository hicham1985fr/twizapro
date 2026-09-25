<?php
/**
 * TWIZA-DEMO-2026 · step 5 — the till, three counter sales, and a Z report.
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  THIS IS THE ONLY STEP THAT CREATES A PRESTASHOP ORDER, AND IT IS THE  │
 * │  ONLY ONE THAT NEEDED PERMISSION.                                      │
 * │                                                                        │
 * │  `PosSaleService::sell()` goes through `validateOrder()`, which fires  │
 * │  `actionValidateOrder`, which on this shop reaches a WhatsApp alarm    │
 * │  that IS configured — a live token, a real Moroccan number, and        │
 * │  `curl_exec()` after it. The seeder therefore engages                  │
 * │  `NotifierSilence` first and counts what the notifiers have written    │
 * │  before and after. A run that moves either number has broken the rule  │
 * │  whatever anyone believes.                                             │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * WHY THE TILL IS OPENED FIRST. `sell()` offers the money to the drawer
 * LAST and outside the handover (decision D-1), and a drawer that is not
 * open does not undo the sale — it means the day is short by that amount
 * with the report saying so (`till_counter_sale_uncounted`). That is legal
 * by decision D-2, and it is also not what a demo should show: three sales
 * counted against an open drawer, and a Z report with a real figure in it,
 * is the thing the till screen exists to draw.
 *
 * WHAT IS NOT IDEMPOTENT HERE, AND HOW IT IS HELD. `sell()` mints a new
 * order every call — as it should; two customers buying the same jar is two
 * sales. So this step counts the sales it has already made, by reading
 * `ts_pos_sale` rows against the demo's own batches, and stops when it has
 * enough. The database decides, never a flag.
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Solidarity\Demo\Step;

use Twiza\Solidarity\Application\Pos\PosSaleService;
use Twiza\Solidarity\Application\Till\TillSessionService;
use Twiza\Solidarity\Demo\DemoSeedGuard;
use Twiza\Solidarity\Demo\DemoStep;
use Twiza\Solidarity\Demo\NotifierSilence;

final class SalesStep implements DemoStep
{
    private const EMPLOYEE = 1;

    /** The Casablanca showroom — where the intact consignment landed. */
    private const SHOWROOM_CAS = 274;

    /** « Huile d'argan », the product both demo cooperatives offer. */
    private const PRODUCT = 1347;

    /** @var PosSaleService */
    private $sales;

    /** @var TillSessionService */
    private $till;

    public function __construct()
    {
        $this->sales = new PosSaleService();
        $this->till = new TillSessionService();
    }

    public function key(): string
    {
        return 'sales';
    }

    public function title(): string
    {
        return 'A till, three counter sales, and stock that leaves the ledger';
    }

    /**
     * Three sales, deliberately unequal.
     *
     * Two paid in cash, one mixed — the till report has nothing to say about
     * a day where every sale looks the same.
     *
     * @return array<int, array<string, mixed>>
     */
    public static function definitions(): array
    {
        return [
            ['quantity' => 2, 'tenders' => [['method' => 'cash', 'amount' => '60.00']],
             'label' => 'two jars, cash'],
            ['quantity' => 1, 'tenders' => [['method' => 'cash', 'amount' => '30.00']],
             'label' => 'one jar, cash'],
            ['quantity' => 3, 'tenders' => [['method' => 'cash', 'amount' => '50.00'],
                                            ['method' => 'card', 'amount' => '40.00']],
             'label' => 'three jars, cash and card'],
        ];
    }

    public function existing(): array
    {
        $sold = $this->demoSaleCount();
        $session = $this->openTillSession();

        return [
            'counter_sales' => $sold,
            'wanted' => count(self::definitions()),
            'till_session' => $session > 0 ? $session : '(none open)',
            'units_on_the_shelf' => $this->sellableUnits(),
        ];
    }

    public function plan(): array
    {
        $state = $this->existing();
        $plan = [];

        if ($this->openTillSession() < 1) {
            $plan[] = 'open a till session at the Casablanca showroom';
        }

        $done = (int) $state['counter_sales'];

        foreach (self::definitions() as $index => $definition) {
            if ($index < $done) {
                continue;
            }

            $plan[] = 'sell ' . $definition['label'];
        }

        return $plan;
    }

    public function apply(): array
    {
        $written = [];
        $refused = [];

        /* ── NOTHING LEAVES. ENGAGED BEFORE THE FIRST ORDER EXISTS ── */
        $silence = NotifierSilence::engage();
        $before = NotifierSilence::witness();
        $print = NotifierSilence::fingerprint();

        if ($silence['silenced'] === []) {
            return ['written' => [], 'refused' => [
                'no notifier could be silenced; refusing to place an order']];
        }

        $written[] = 'silenced for this process: ' . implode(', ', array_keys($silence['silenced']));

        if ($this->openTillSession() < 1) {
            $opened = $this->till->open(self::SHOWROOM_CAS, self::EMPLOYEE, '0.000000');

            if (empty($opened['ok'])) {
                return ['written' => $written, 'refused' => [
                    'the till would not open: ' . (string) ($opened['message'] ?? '')]];
            }

            $written[] = 'opened a till session at the Casablanca showroom';
        }

        $done = $this->demoSaleCount();

        foreach (self::definitions() as $index => $definition) {
            if ($index < $done) {
                continue;
            }

            $result = $this->sales->sell(self::SHOWROOM_CAS, self::PRODUCT, 0,
                (int) $definition['quantity'], self::EMPLOYEE, $definition['tenders']);

            if (empty($result['ok'])) {
                $refused[] = $definition['label'] . ' — refused at step "'
                    . (string) ($result['step'] ?? '?') . '": '
                    . (string) ($result['message'] ?? implode('; ', $this->sales->getErrors()));

                break;
            }

            /* The order id lives in the TRACE, not at the top level: `sell()`
               returns ok/step/message/trace, and the trace is where each of
               the seven steps left what it made. */
            $written[] = $definition['label'] . ' — order '
                . (int) ($result['trace']['order']['id_order'] ?? 0)
                . ', stock left the ledger';
        }

        /* ── AND THE PROOF, NOT THE PROMISE ── */
        $noise = NotifierSilence::noise($before, NotifierSilence::witness());

        if ($noise !== []) {
            $refused[] = 'A NOTIFIER FIRED — ' . implode(', ', $noise)
                . '. Stop and investigate before running this again.';
        } else {
            $written[] = 'notifiers wrote nothing: '
                . implode(', ', array_map(
                    static function ($t, $n) { return $t . '=' . $n; },
                    array_keys($before), $before));
        }

        if (NotifierSilence::fingerprint() !== $print) {
            $refused[] = 'the notifier modules were altered by this run, which they must not be';
        }

        return ['written' => $written, 'refused' => $refused];
    }

    /* ═════════════════════════════ internals ═════════════════════════════ */

    /** Counter sales already rung against a demo batch. */
    private function demoSaleCount(): int
    {
        return (int) \Db::getInstance()->getValue(
            'SELECT COUNT(DISTINCT m.`reference_id`)
               FROM `' . _DB_PREFIX_ . 'ts_stock_movement` m
               JOIN `' . _DB_PREFIX_ . 'ts_stock_batch` b
                 ON b.`id_ts_stock_batch` = m.`id_ts_stock_batch`
               JOIN `' . _DB_PREFIX_ . 'ts_cooperative` c
                 ON c.`id_ts_cooperative` = b.`id_ts_cooperative_snapshot`
              WHERE m.`movement_type` = \'sale_out\'
                AND c.`external_source` = \'' . pSQL(DemoSeedGuard::TOKEN) . '\'');
    }

    /** Units of the demo product still sellable at the showroom. */
    private function sellableUnits(): int
    {
        return (int) \Db::getInstance()->getValue(
            'SELECT COALESCE(SUM(m.`quantity_delta`), 0)
               FROM `' . _DB_PREFIX_ . 'ts_stock_movement` m
               JOIN `' . _DB_PREFIX_ . 'ts_stock_batch` b
                 ON b.`id_ts_stock_batch` = m.`id_ts_stock_batch`
               JOIN `' . _DB_PREFIX_ . 'ts_storage_location` l
                 ON l.`id_ts_storage_location` = m.`id_ts_storage_location`
               JOIN `' . _DB_PREFIX_ . 'ts_cooperative` c
                 ON c.`id_ts_cooperative` = b.`id_ts_cooperative_snapshot`
              WHERE c.`external_source` = \'' . pSQL(DemoSeedGuard::TOKEN) . '\'
                AND l.`id_ts_sales_point` = ' . self::SHOWROOM_CAS . '
                AND b.`status` = \'open\'');
    }

    private function openTillSession(): int
    {
        return (int) \Db::getInstance()->getValue(
            'SELECT `id_ts_till_session` FROM `' . _DB_PREFIX_ . 'ts_till_session`
              WHERE `id_ts_sales_point` = ' . self::SHOWROOM_CAS . '
                AND `session_status` = \'open\'');
    }
}
