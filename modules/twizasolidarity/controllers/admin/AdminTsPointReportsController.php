<?php
/**
 * TWIZA Solidarity — Back Office: what the showroom partners counted and
 * asked for (ADR-307).
 *
 * A count shows, per product, what the partner found beside what the ledger
 * held at that moment. Checking it writes no stock: a real difference is
 * corrected by the employee's own adjustment, where it is reasoned. A restock
 * request is taken by naming the replenishment request it became, or declined
 * with a reason the partner reads. Nothing is sent.
 *
 * @license Proprietary
 */

declare(strict_types=1);

use Twiza\Solidarity\Application\SalesPoint\PointReportReviewService;
use Twiza\Solidarity\Domain\SalesPoint\PointReportRules;
use Twiza\Solidarity\Infrastructure\Persistence\PointReportRepository;

if (!defined('_PS_VERSION_')) {
    exit;
}

class AdminTsPointReportsController extends ModuleAdminController
{
    public function __construct()
    {
        $this->bootstrap = true;
        /* The LITERAL: the module autoloader is not registered until the
           parent has run (ADR-204). */
        $this->table = 'ts_point_count';
        $this->lang = false;
        parent::__construct();
    }

    public function initContent()
    {
        $this->handleActions();

        $idLang = (int) $this->context->language->id;
        $repo = new PointReportRepository();
        $counts = $repo->queue(PointReportRepository::COUNTS, $idLang);
        $restocks = $repo->queue(PointReportRepository::RESTOCKS, $idLang);
        $countWords = PointReportRules::countLabels();
        $restockWords = PointReportRules::restockLabels();

        foreach ($counts as $i => $c) {
            $counts[$i]['status_label'] = $this->module->t($countWords[(string) $c['status']] ?? (string) $c['status']);
            $counts[$i]['differs'] = 0;

            foreach ($c['lines'] as $l) {
                if ((int) $l['counted_quantity'] !== (int) $l['system_quantity']) {
                    ++$counts[$i]['differs'];
                }
            }
        }

        foreach ($restocks as $i => $r) {
            $restocks[$i]['status_label'] = $this->module->t($restockWords[(string) $r['status']] ?? (string) $r['status']);
        }

        /* ADR-322 — proposed weeks of opening hours, with the week in force. */
        $hours = $repo->hoursQueue();
        $points = new \Twiza\Solidarity\Infrastructure\Persistence\SalesPointRepository();
        $days = [];

        foreach (\Twiza\Solidarity\Domain\SalesPoint\OpeningHours::labels() as $day => $label) {
            $days[(int) $day] = $this->module->t($label);
        }

        foreach ($hours as $i => $h) {
            $hours[$i]['status_label'] = $this->module->t(PointReportRules::hoursLabels()[(string) $h['status']] ?? (string) $h['status']);
            $hours[$i]['week'] = [];

            foreach ((array) json_decode((string) $h['hours_json'], true) as $row) {
                $hours[$i]['week'][(int) $row['weekday']] = $row;
            }

            $hours[$i]['now'] = $points->hours((int) $h['id_ts_sales_point']);
        }

        $this->context->smarty->assign([
            'ts_hours' => $hours,
            'ts_days' => $days,
            'ts_counts' => $counts,
            'ts_restocks' => $restocks,
            'ts_open_counts' => $repo->openCount(PointReportRepository::COUNTS),
            'ts_open_restocks' => $repo->openCount(PointReportRepository::RESTOCKS),
            'ts_can_edit' => $this->access('edit'),
            'ts_form_action' => self::$currentIndex . '&token=' . $this->token,
        ]);

        $this->content .= $this->context->smarty->fetch(
            _PS_MODULE_DIR_ . 'twizasolidarity/views/templates/admin/point_reports.tpl');

        parent::initContent();
    }

    private function handleActions(): void
    {
        if (!Tools::isSubmit('submitTsPointReport') || $_SERVER['REQUEST_METHOD'] !== 'POST') {
            return;
        }

        if (!$this->access('edit')) {
            $this->errors[] = $this->module->t('You do not have permission to do that here.');

            return;
        }

        $service = new PointReportReviewService();
        $employee = (int) $this->context->employee->id;
        $id = (int) Tools::getValue('ts_report');

        switch ((string) Tools::getValue('ts_action')) {
            case 'review':
                $result = $service->reviewCount($employee, $id, (string) Tools::getValue('ts_note'));
                break;
            case 'take':
                $result = $service->takeRestock($employee, $id, (string) Tools::getValue('ts_replenishment'));
                break;
            case 'apply_hours':
                $result = $service->applyHours($employee, $id);
                break;
            case 'decline_hours':
                $result = $service->declineHours($employee, $id, (string) Tools::getValue('ts_note'));
                break;
            case 'decline':
                $result = $service->declineRestock($employee, $id, (string) Tools::getValue('ts_note'));
                break;
            default:
                $this->errors[] = $this->module->t('That action is not available.');

                return;
        }

        $result['ok']
            ? $this->confirmations[] = $this->module->t($result['message'])
            : $this->errors[] = $this->module->t($result['message']);
    }
}
