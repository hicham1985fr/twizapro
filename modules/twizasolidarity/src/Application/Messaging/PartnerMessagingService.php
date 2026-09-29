<?php
/**
 * TWIZA Solidarity — a partner talks to TWIZA, and TWIZA answers (ADR-300).
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  THE CONTROLLER PARSES. THIS DECIDES — BOTH SIDES OF THE TABLE.        │
 * │                                                                        │
 * │  Partner side: a RESOLVED context, the access policy asked before any  │
 * │  row is touched, the thread re-scoped by the context's partner, the    │
 * │  category checked against the partner's role, the thing it names      │
 * │  checked against what the partner owns. Every refusal is audited.      │
 * │  TWIZA side: an employee id, and the same rules for the words.         │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * NOTHING IS SENT. There is no mail, no SMS and no WhatsApp in this class or
 * behind it: a partner reads TWIZA's answer in its space, TWIZA reads the
 * partner's on its screen. twiza.pro sends nothing outward.
 *
 * NOTHING OPERATIONAL CHANGES. A reported stockout does not touch the offer,
 * a reported loss does not touch a stock row. TWIZA acts on those through the
 * screens that own them.
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Solidarity\Application\Messaging;

use Twiza\Solidarity\Application\Access\SspAuditService;
use Twiza\Solidarity\Application\Capability\CapabilityResolver;
use Twiza\Solidarity\Domain\Access\CooperativeAccessPolicy;
use Twiza\Solidarity\Domain\Access\CooperativeAction;
use Twiza\Solidarity\Domain\Access\CooperativeContext;
use Twiza\Solidarity\Domain\Access\OwnedResource;
use Twiza\Solidarity\Domain\Access\SspAuditAction;
use Twiza\Solidarity\Domain\Cooperative\PartnerKind;
use Twiza\Solidarity\Domain\Messaging\MessageRules;
use Twiza\Solidarity\Domain\Messaging\ReportType;
use Twiza\Solidarity\Domain\Messaging\ThreadKind;
use Twiza\Solidarity\Domain\Messaging\ThreadStatus;
use Twiza\Solidarity\Infrastructure\Persistence\PartnerRoleRepository;
use Twiza\Solidarity\Infrastructure\Persistence\PartnerThreadRepository;

final class PartnerMessagingService
{
    public const OK = 'ok';
    public const ALREADY_SENT = 'already_sent';

    public const REFUSED_NO_CONTEXT = 'no_context';
    public const REFUSED_NOT_PERMITTED = 'not_permitted';
    public const REFUSED_KIND = 'unknown_kind';
    public const REFUSED_REPORT_TYPE = 'report_type_not_for_role';
    public const REFUSED_RELATED = 'related_not_owned';
    public const REFUSED_NOT_FOUND = 'thread_not_found';
    public const REFUSED_CLOSED = 'thread_closed';
    public const REFUSED_KEY = 'bad_form_key';
    public const REFUSED_WRITE = 'write_failed';

    /** @var PartnerThreadRepository */
    private $threads;

    /** @var SspAuditService */
    private $audit;

    /** @var PartnerRoleRepository */
    private $roles;

    /** @var CapabilityResolver */
    private $capabilities;

    public function __construct(
        ?PartnerThreadRepository $threads = null,
        ?SspAuditService $audit = null,
        ?PartnerRoleRepository $roles = null,
        ?CapabilityResolver $capabilities = null
    ) {
        $this->threads = $threads ?: new PartnerThreadRepository();
        $this->audit = $audit ?: new SspAuditService();
        $this->roles = $roles ?: new PartnerRoleRepository();

        /* The marketplace capability AND the access policy — a conjunction,
           exactly as for a dispatch: granting one skips none of the other. */
        $this->capabilities = $capabilities ?: new CapabilityResolver();
    }

    /* ═══════════════════════ The partner's side ═══════════════════════ */

    /**
     * Open a conversation: a message, or a problem reported with its category.
     *
     * @return array{status: string, id: int, reason: string}
     */
    public function open(
        CooperativeContext $context,
        string $kind,
        string $reportType,
        string $subject,
        string $body,
        int $relatedId,
        string $clientKey
    ): array {
        $gate = $context->isGranted()
            ? $this->capabilities->may($context, OwnedResource::PARTNER_THREAD, CooperativeAction::CREATE,
                CooperativeAccessPolicy::scopeValue($context))
            : ['allowed' => false];

        if (!$context->isGranted() || !$gate['allowed']) {
            return $this->refuse($context, 0, self::REFUSED_NOT_PERMITTED);
        }

        if (!MessageRules::isClientKey($clientKey)) {
            return $this->refuse($context, 0, self::REFUSED_KEY);
        }

        if ($this->threads->clientKeyUsed($clientKey)) {
            /* A refresh or a double click: said once, answered as said. */
            return ['status' => self::ALREADY_SENT, 'id' => 0, 'reason' => ''];
        }

        if (!ThreadKind::isValid($kind)) {
            return $this->refuse($context, 0, self::REFUSED_KIND);
        }

        $idPartner = CooperativeAccessPolicy::scopeValue($context);
        $partnerKind = $this->roles->kindOf($idPartner);
        $subject = MessageRules::clean($subject, true);
        $body = MessageRules::clean($body);

        $wordsRefused = MessageRules::refuseSubject($subject) ?: MessageRules::refuseBody($body);

        if ($wordsRefused !== '') {
            return $this->refuse($context, 0, $wordsRefused);
        }

        $thread = [
            'id_ts_cooperative' => $idPartner,
            'thread_kind' => $kind,
            'subject' => $subject,
        ];

        if ($kind === ThreadKind::REPORT) {
            if (!ReportType::isAllowedFor($reportType, $partnerKind)) {
                return $this->refuse($context, 0, self::REFUSED_REPORT_TYPE);
            }

            $thread['report_type'] = $reportType;
        }

        /* What it names must be the partner's own. An id from the form names
           a candidate; ownership is proved here, against the context. */
        if ($relatedId > 0) {
            $relatedType = ReportType::relatedTypeFor($partnerKind);

            if ($relatedType === null || !$this->owns($idPartner, $relatedType, $relatedId)) {
                return $this->refuse($context, 0, self::REFUSED_RELATED);
            }

            $thread['related_type'] = $relatedType;
            $thread['related_id'] = $relatedId;
        }

        $id = $this->threads->create($thread, ThreadStatus::SIDE_PARTNER,
            $context->idCustomer(), 0, $body, $clientKey);

        if ($id < 1) {
            return $this->refuse($context, 0, self::REFUSED_WRITE);
        }

        $this->audit->recordThread(SspAuditAction::THREAD_OPENED, $idPartner, $id,
            $context->idCustomer(), $context->role());

        return ['status' => self::OK, 'id' => $id, 'reason' => ''];
    }

    /**
     * Answer in one of the partner's own conversations.
     *
     * @return array{status: string, id: int, reason: string}
     */
    public function reply(CooperativeContext $context, int $idThread, string $body, string $clientKey): array
    {
        $idPartner = CooperativeAccessPolicy::scopeValue($context);
        $thread = $this->threads->ownThread($idPartner, $idThread);

        if ($thread === null) {
            /* Somebody else's thread and no thread read alike. */
            return $this->refuse($context, 0, self::REFUSED_NOT_FOUND);
        }

        $gate = $this->capabilities->may($context, OwnedResource::PARTNER_THREAD,
            CooperativeAction::CREATE, (int) $thread['id_ts_cooperative']);

        if (!$gate['allowed']) {
            return $this->refuse($context, $idThread, self::REFUSED_NOT_PERMITTED);
        }

        if (!MessageRules::isClientKey($clientKey)) {
            return $this->refuse($context, $idThread, self::REFUSED_KEY);
        }

        if ($this->threads->clientKeyUsed($clientKey)) {
            return ['status' => self::ALREADY_SENT, 'id' => $idThread, 'reason' => ''];
        }

        if (!ThreadStatus::acceptsReply((string) $thread['status'])) {
            return $this->refuse($context, $idThread, self::REFUSED_CLOSED);
        }

        $body = MessageRules::clean($body);

        if (MessageRules::refuseBody($body) !== '') {
            return $this->refuse($context, $idThread, MessageRules::REFUSED_BODY);
        }

        if (!$this->threads->append($idThread, ThreadStatus::SIDE_PARTNER, $context->idCustomer(), 0, $body, $clientKey)) {
            return $this->refuse($context, $idThread, self::REFUSED_CLOSED);
        }

        $this->audit->recordThread(SspAuditAction::THREAD_REPLIED, $idPartner, $idThread,
            $context->idCustomer(), $context->role());

        return ['status' => self::OK, 'id' => $idThread, 'reason' => ''];
    }

    /**
     * The partner's conversations of one kind.
     *
     * @return array<int, array<string, mixed>>
     */
    public function listOwn(CooperativeContext $context, string $kind): array
    {
        if (!CooperativeAccessPolicy::mayList($context, OwnedResource::PARTNER_THREAD)['allowed']) {
            return [];
        }

        return $this->threads->ownThreads(CooperativeAccessPolicy::scopeValue($context), $kind);
    }

    /**
     * One of the partner's conversations and its words, or null.
     *
     * TWIZA's messages carry « TWIZA », not the employee's name: which person
     * answered is TWIZA's internal record, as for every decision in this space.
     *
     * @return array<string, mixed>|null
     */
    public function ownThread(CooperativeContext $context, int $idThread): ?array
    {
        $idPartner = CooperativeAccessPolicy::scopeValue($context);
        $thread = $this->threads->ownThread($idPartner, $idThread);

        if ($thread === null
            || !CooperativeAccessPolicy::mayRead($context, OwnedResource::PARTNER_THREAD, (int) $thread['id_ts_cooperative'])['allowed']) {
            return null;
        }

        $messages = [];

        foreach ($this->threads->messagesOf($idThread) as $message) {
            $fromTwiza = $message['author_side'] === ThreadStatus::SIDE_TWIZA;
            $messages[] = [
                'from_twiza' => $fromTwiza,
                'author' => $fromTwiza ? '' : (string) $message['customer_name'],
                'body' => (string) $message['body'],
                'at' => (string) $message['created_at'],
            ];
        }

        return $thread + ['messages' => $messages];
    }

    /* ═══════════════════════ TWIZA's side ═══════════════════════ */

    /**
     * TWIZA writes first — a question, a notice — to one partner.
     *
     * @return array{status: string, id: int, reason: string}
     */
    public function openToPartner(int $idEmployee, int $idPartner, string $subject, string $body): array
    {
        $subject = MessageRules::clean($subject, true);
        $body = MessageRules::clean($body);
        $refused = MessageRules::refuseSubject($subject) ?: MessageRules::refuseBody($body);

        if ($idEmployee < 1 || $idPartner < 1 || $this->roles->kindOf($idPartner) === '' || $refused !== '') {
            return ['status' => $refused ?: self::REFUSED_NOT_FOUND, 'id' => 0, 'reason' => $refused];
        }

        $id = $this->threads->create([
            'id_ts_cooperative' => $idPartner,
            'thread_kind' => ThreadKind::MESSAGE,
            'subject' => $subject,
        ], ThreadStatus::SIDE_TWIZA, 0, $idEmployee, $body, null);

        if ($id < 1) {
            return ['status' => self::REFUSED_WRITE, 'id' => 0, 'reason' => self::REFUSED_WRITE];
        }

        $this->audit->recordThread(SspAuditAction::THREAD_OPENED, $idPartner, $id, 0, '', $idEmployee);

        return ['status' => self::OK, 'id' => $id, 'reason' => ''];
    }

    /** @return array{status: string, id: int, reason: string} */
    public function replyAsTwiza(int $idEmployee, int $idThread, string $body): array
    {
        $thread = $this->threads->find($idThread, 1);
        $body = MessageRules::clean($body);

        if ($idEmployee < 1 || $thread === null) {
            return ['status' => self::REFUSED_NOT_FOUND, 'id' => 0, 'reason' => self::REFUSED_NOT_FOUND];
        }

        if (MessageRules::refuseBody($body) !== '') {
            return ['status' => MessageRules::REFUSED_BODY, 'id' => $idThread, 'reason' => MessageRules::REFUSED_BODY];
        }

        if (!ThreadStatus::acceptsReply((string) $thread['status'])
            || !$this->threads->append($idThread, ThreadStatus::SIDE_TWIZA, 0, $idEmployee, $body, null)) {
            return ['status' => self::REFUSED_CLOSED, 'id' => $idThread, 'reason' => self::REFUSED_CLOSED];
        }

        $this->audit->recordThread(SspAuditAction::THREAD_REPLIED, (int) $thread['id_ts_cooperative'],
            $idThread, 0, '', $idEmployee);

        return ['status' => self::OK, 'id' => $idThread, 'reason' => ''];
    }

    /** @return array{status: string, id: int, reason: string} */
    public function close(int $idEmployee, int $idThread): array
    {
        $thread = $this->threads->find($idThread, 1);

        if ($idEmployee < 1 || $thread === null || !$this->threads->close($idThread, $idEmployee)) {
            return ['status' => self::REFUSED_NOT_FOUND, 'id' => $idThread, 'reason' => self::REFUSED_NOT_FOUND];
        }

        $this->audit->recordThread(SspAuditAction::THREAD_CLOSED, (int) $thread['id_ts_cooperative'],
            $idThread, 0, '', $idEmployee);

        return ['status' => self::OK, 'id' => $idThread, 'reason' => ''];
    }

    /** @return array{status: string, id: int, reason: string} */
    public function reopen(int $idEmployee, int $idThread): array
    {
        $thread = $this->threads->find($idThread, 1);

        if ($idEmployee < 1 || $thread === null || !$this->threads->reopen($idThread)) {
            return ['status' => self::REFUSED_NOT_FOUND, 'id' => $idThread, 'reason' => self::REFUSED_NOT_FOUND];
        }

        $this->audit->recordThread(SspAuditAction::THREAD_REOPENED, (int) $thread['id_ts_cooperative'],
            $idThread, 0, '', $idEmployee);

        return ['status' => self::OK, 'id' => $idThread, 'reason' => ''];
    }

    /* ═══════════════════════ Internals ═══════════════════════ */

    private function owns(int $idPartner, string $relatedType, int $relatedId): bool
    {
        if ($relatedType === ReportType::RELATED_SALES_POINT) {
            foreach ($this->roles->pointsRunBy($idPartner, 1) as $point) {
                if ((int) $point['id'] === $relatedId) {
                    return true;
                }
            }

            return false;
        }

        return $this->threads->ownsOffer($idPartner, $relatedId);
    }

    /** Every partner-side refusal is written to the trail, then returned. */
    private function refuse(CooperativeContext $context, int $idThread, string $reason): array
    {
        $this->audit->recordThread(SspAuditAction::THREAD_REFUSED,
            $context->isGranted() ? $context->idCooperative() : 0, $idThread,
            $context->idCustomer(), $context->isGranted() ? $context->role() : '', 0, 'denied', $reason);

        return ['status' => $reason, 'id' => $idThread, 'reason' => $reason];
    }
}
