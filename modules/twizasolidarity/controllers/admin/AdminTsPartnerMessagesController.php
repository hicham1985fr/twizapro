<?php
/**
 * TWIZA Solidarity — Back Office: what partners wrote, and TWIZA's answers
 * (ADR-300).
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  ONE QUEUE FOR MESSAGES AND REPORTED PROBLEMS.                         │
 * │                                                                        │
 * │  What waits on TWIZA comes first. An employee answers, closes, or     │
 * │  reopens; the partner reads the answer in its space. A reported       │
 * │  stockout or loss is acted on through the screens that own offers     │
 * │  and stock — this screen changes neither.                             │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * NOTHING HERE SENDS ANYTHING. No mail, no SMS, no WhatsApp.
 *
 * @license Proprietary
 */

declare(strict_types=1);

use Twiza\Solidarity\Application\Messaging\PartnerMessagingService;
use Twiza\Solidarity\Domain\Messaging\ReportType;
use Twiza\Solidarity\Domain\Messaging\ThreadKind;
use Twiza\Solidarity\Domain\Messaging\ThreadStatus;
use Twiza\Solidarity\Infrastructure\Persistence\PartnerThreadRepository;

if (!defined('_PS_VERSION_')) {
    exit;
}

class AdminTsPartnerMessagesController extends ModuleAdminController
{
    /** @var int the thread an action just touched, shown afterwards */
    private $touched = 0;

    public function __construct()
    {
        $this->bootstrap = true;
        /* The LITERAL: the module autoloader is not registered until the
           parent has run (ADR-204). */
        $this->table = 'ts_partner_thread';
        $this->lang = false;
        parent::__construct();
    }

    public function initContent()
    {
        $this->handleActions();

        $idLang = (int) $this->context->language->id;
        $threads = new PartnerThreadRepository();

        $status = (string) Tools::getValue('ts_status', ThreadStatus::AWAITING_TWIZA);
        $status = $status === 'all' || ThreadStatus::isValid($status) ? $status : ThreadStatus::AWAITING_TWIZA;
        $kind = (string) Tools::getValue('ts_kind', '');
        $kind = ThreadKind::isValid($kind) ? $kind : '';
        $idThread = $this->touched ?: (int) Tools::getValue('ts_thread');

        $current = null;

        if ($idThread > 0) {
            $current = $threads->find($idThread, $idLang);

            if ($current !== null) {
                $current['messages'] = $threads->messagesOf($idThread);
                $current['kind_label'] = $this->module->l(
                    \Twiza\Solidarity\Domain\Cooperative\PartnerKind::label((string) $current['partner_kind']),
                    'cooperativedirectoryservice');
            }
        }

        $queue = $threads->queue($idLang, $status === 'all' ? '' : $status, $kind);

        foreach ($queue as $i => $row) {
            $queue[$i]['url'] = $this->link(['ts_thread' => (int) $row['id_ts_partner_thread'],
                'ts_status' => $status, 'ts_kind' => $kind]);
        }

        $filters = [];

        foreach (array_merge([ThreadStatus::AWAITING_TWIZA, ThreadStatus::AWAITING_PARTNER, ThreadStatus::CLOSED], ['all']) as $s) {
            $filters[$s] = $this->link(['ts_status' => $s, 'ts_kind' => $kind]);
        }

        $this->context->smarty->assign([
            'ts_queue' => $queue,
            'ts_counts' => $threads->queueCounts(),
            'ts_current' => $current,
            'ts_status' => $status,
            'ts_kind' => $kind,
            'ts_filters' => $filters,
            'ts_kind_links' => [
                '' => $this->link(['ts_status' => $status]),
                ThreadKind::MESSAGE => $this->link(['ts_status' => $status, 'ts_kind' => ThreadKind::MESSAGE]),
                ThreadKind::REPORT => $this->link(['ts_status' => $status, 'ts_kind' => ThreadKind::REPORT]),
            ],
            'ts_partners' => $threads->reachablePartners($idLang),
            'ts_statuses' => $this->translated(ThreadStatus::adminLabels()),
            'ts_kinds' => $this->translated(ThreadKind::labels()),
            'ts_report_types' => $this->translated(ReportType::labels()),
            'ts_can_edit' => $this->access('edit'),
            'ts_form_action' => $this->link(['ts_status' => $status, 'ts_kind' => $kind]),
            'ts_back_url' => $this->link(['ts_status' => $status, 'ts_kind' => $kind]),
        ]);

        $this->content .= $this->context->smarty->fetch(
            _PS_MODULE_DIR_ . 'twizasolidarity/views/templates/admin/partner_messages.tpl');

        parent::initContent();
    }

    private function handleActions(): void
    {
        if (!Tools::isSubmit('submitTsMessage') || $_SERVER['REQUEST_METHOD'] !== 'POST') {
            return;
        }

        if (!$this->access('edit')) {
            $this->errors[] = $this->module->t('You do not have permission to do that here.');

            return;
        }

        $employee = (int) $this->context->employee->id;
        $service = new PartnerMessagingService();
        $id = (int) Tools::getValue('ts_thread');

        switch ((string) Tools::getValue('ts_action')) {
            case 'reply':
                $result = $service->replyAsTwiza($employee, $id, (string) Tools::getValue('ts_body'));
                $done = 'Your answer is in the partner\'s space.';
                break;

            case 'reply_close':
                $result = $service->replyAsTwiza($employee, $id, (string) Tools::getValue('ts_body'));

                if ($result['status'] === PartnerMessagingService::OK) {
                    $result = $service->close($employee, $id);
                }

                $done = 'Answered and closed.';
                break;

            case 'close':
                $result = $service->close($employee, $id);
                $done = 'Conversation closed.';
                break;

            case 'reopen':
                $result = $service->reopen($employee, $id);
                $done = 'Conversation reopened.';
                break;

            case 'open':
                $result = $service->openToPartner($employee, (int) Tools::getValue('ts_partner'),
                    (string) Tools::getValue('ts_subject'), (string) Tools::getValue('ts_body'));
                $done = 'Your message is in the partner\'s space.';
                break;

            default:
                $this->errors[] = $this->module->t('That action is not available.');

                return;
        }

        if ($result['status'] === PartnerMessagingService::OK) {
            $this->touched = (int) $result['id'];
            $this->confirmations[] = $this->module->t($done);

            return;
        }

        $this->errors[] = $this->module->t($this->refusal((string) $result['status']));
    }

    private function refusal(string $status): string
    {
        switch ($status) {
            case \Twiza\Solidarity\Domain\Messaging\MessageRules::REFUSED_SUBJECT:
                return 'Write a subject of 3 to 160 characters.';
            case \Twiza\Solidarity\Domain\Messaging\MessageRules::REFUSED_BODY:
                return 'Write a message of 2 to 4000 characters.';
            case PartnerMessagingService::REFUSED_CLOSED:
                return 'This conversation is closed. Reopen it to answer.';
            default:
                return 'That conversation or partner was not found.';
        }
    }

    /** @param array<string, mixed> $parameters */
    private function link(array $parameters): string
    {
        return self::$currentIndex . '&token=' . $this->token . '&' . http_build_query(array_filter(
            $parameters, static function ($value) { return $value !== '' && $value !== 0; }));
    }

    /**
     * @param array<string, string> $labels
     *
     * @return array<string, string>
     */
    private function translated(array $labels): array
    {
        foreach ($labels as $key => $label) {
            $labels[$key] = $this->module->t($label);
        }

        return $labels;
    }
}
