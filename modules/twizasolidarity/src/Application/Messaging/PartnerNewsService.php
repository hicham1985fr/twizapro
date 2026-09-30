<?php
/**
 * TWIZA Solidarity — « what is waiting for you » and « what is new », for
 * every partner role (ADR-300).
 *
 * THE AGENDA answers one question twice: what is waiting on YOU, and what is
 * waiting on TWIZA. Both halves come from states the module already records;
 * nothing here is a to-do list somebody has to maintain.
 *
 * THE NEWS is read from what happened — see PartnerNoticeRepository. A
 * partner sees the events of ITS role: a référenceur is not told about supply
 * requests it can never receive, and a producer is not told about referrals.
 *
 * « New » means after the moment this PERSON last opened the news. Two
 * members of one partner each have their own marker: one reading the news
 * does not make it old for the other.
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Solidarity\Application\Messaging;

use Twiza\Solidarity\Domain\Access\CooperativeAccessPolicy;
use Twiza\Solidarity\Domain\Access\CooperativeContext;
use Twiza\Solidarity\Domain\Cooperative\PartnerKind;
use Twiza\Solidarity\Domain\Messaging\ThreadKind;
use Twiza\Solidarity\Domain\Messaging\ThreadStatus;
use Twiza\Solidarity\Infrastructure\Persistence\PartnerNoticeRepository;
use Twiza\Solidarity\Infrastructure\Persistence\PartnerThreadRepository;

final class PartnerNewsService
{
    /** How far back the news reaches. Older is history, and history has its sections. */
    public const WINDOW_DAYS = 90;

    /** Per source, and in total. Enough to read; bounded to query. */
    public const PER_SOURCE = 15;
    public const MAX_ITEMS = 40;

    /* The kinds of news, each with the section that holds its detail. */
    public const REVISION_DECIDED = 'revision_decided';
    public const PROPOSAL_DECIDED = 'proposal_decided';
    public const SUPPLY_REQUESTED = 'supply_requested';
    public const DISPATCH_COUNTED = 'dispatch_counted';
    public const TWIZA_WROTE = 'twiza_wrote';
    public const REFERRAL_RECORDED = 'referral_recorded';
    public const REFERRAL_ACTIVATED = 'referral_activated';

    /** @var PartnerNoticeRepository */
    private $notices;

    /** @var PartnerThreadRepository */
    private $threads;

    /** @var string */
    private $now;

    public function __construct(
        ?PartnerNoticeRepository $notices = null,
        ?PartnerThreadRepository $threads = null,
        ?string $now = null
    ) {
        $this->notices = $notices ?: new PartnerNoticeRepository();
        $this->threads = $threads ?: new PartnerThreadRepository();
        $this->now = $now ?: date('Y-m-d H:i:s');
    }

    /**
     * The news of this partner's role, newest first, each item marked new or
     * not for THIS person.
     *
     * @return array{items: array<int, array<string, mixed>>, unseen: int, seen_until: string}
     */
    public function news(CooperativeContext $context, string $kind, int $idLang): array
    {
        $id = CooperativeAccessPolicy::scopeValue($context);

        if ($id < 1) {
            return ['items' => [], 'unseen' => 0, 'seen_until' => ''];
        }

        $since = date('Y-m-d H:i:s', strtotime($this->now) - self::WINDOW_DAYS * 86400);
        $n = self::PER_SOURCE;
        $items = [];

        foreach ($this->notices->twizaMessages($id, $since, $n) as $row) {
            $items[] = $this->item(self::TWIZA_WROTE, $row,
                $row['state'] === ThreadKind::REPORT ? 'reports' : 'messages', (int) $row['thread']);
        }

        if (PartnerKind::supplies($kind)) {
            foreach ($this->notices->revisionDecisions($id, $since, $n) as $row) {
                $items[] = $this->item(self::REVISION_DECIDED, $row, 'offers');
            }

            foreach ($this->notices->proposalDecisions($id, $since, $n) as $row) {
                $items[] = $this->item(self::PROPOSAL_DECIDED, $row, 'proposals');
            }

            foreach ($this->notices->supplyRequests($id, $idLang, $since, $n) as $row) {
                $items[] = $this->item(self::SUPPLY_REQUESTED, $row, 'orders');
            }

            foreach ($this->notices->dispatchesCounted($id, $since, $n) as $row) {
                $items[] = $this->item(self::DISPATCH_COUNTED, $row, 'dispatches');
            }
        }

        if ($kind === PartnerKind::REFERRER) {
            foreach ($this->notices->referralEvents($id, $idLang, $since, $n) as $row) {
                $items[] = $this->item($row['state'] === 'activated' ? self::REFERRAL_ACTIVATED : self::REFERRAL_RECORDED,
                    $row, 'referrals');
            }
        }

        usort($items, static function (array $a, array $b): int {
            return strcmp((string) $b['at'], (string) $a['at']);
        });

        $items = array_slice($items, 0, self::MAX_ITEMS);
        $seen = (string) ($this->notices->seenUntil($context->idCustomer(), $id) ?? '');
        $unseen = 0;

        foreach ($items as $i => $item) {
            $items[$i]['is_new'] = $seen === '' || strcmp((string) $item['at'], $seen) > 0;

            if ($items[$i]['is_new']) {
                ++$unseen;
            }
        }

        return ['items' => $items, 'unseen' => $unseen, 'seen_until' => $seen];
    }

    /** The person has read the news up to now. Forward only. */
    public function markSeen(CooperativeContext $context): bool
    {
        $id = CooperativeAccessPolicy::scopeValue($context);

        return $id > 0 && $this->notices->markSeen($context->idCustomer(), $id, $this->now);
    }

    /**
     * What waits on the partner, and what waits on TWIZA — counts, each with
     * the section that holds it. A line with nothing in it is not returned:
     * « 0 waiting » is noise on a page meant to say what to do next.
     *
     * @param int $openRequests open supply requests, already counted by the shell
     *
     * @return array{yours: array<int, array<string, mixed>>, twiza: array<int, array<string, mixed>>}
     */
    public function agenda(CooperativeContext $context, string $kind, int $openRequests): array
    {
        $id = CooperativeAccessPolicy::scopeValue($context);
        $yours = [];
        $twiza = [];

        if ($id < 1) {
            return ['yours' => [], 'twiza' => []];
        }

        $turns = $this->threads->turnsOf($id);

        $this->line($yours, 'messages_to_answer', $turns[ThreadKind::MESSAGE][ThreadStatus::AWAITING_PARTNER], 'messages');
        $this->line($yours, 'reports_to_answer', $turns[ThreadKind::REPORT][ThreadStatus::AWAITING_PARTNER], 'reports');
        $this->line($twiza, 'messages_waiting', $turns[ThreadKind::MESSAGE][ThreadStatus::AWAITING_TWIZA], 'messages');
        $this->line($twiza, 'reports_waiting', $turns[ThreadKind::REPORT][ThreadStatus::AWAITING_TWIZA], 'reports');

        if (PartnerKind::supplies($kind)) {
            $pending = $this->notices->pendingCounts($id);

            $this->line($yours, 'supply_requests_open', $openRequests, 'orders');
            $this->line($yours, 'revisions_draft', $pending['revisions_draft'], 'offers');
            $this->line($yours, 'proposals_yours', $pending['proposals_yours'], 'proposals');
            $this->line($twiza, 'revisions_waiting', $pending['revisions_waiting'], 'offers');
            $this->line($twiza, 'proposals_waiting', $pending['proposals_waiting'], 'proposals');
            $this->line($twiza, 'dispatches_waiting', $pending['dispatches_waiting'], 'dispatches');
        }

        return ['yours' => $yours, 'twiza' => $twiza];
    }

    /**
     * The words of an agenda line, as catalogue sources. The count is a
     * separate figure, never interpolated into the sentence — so Arabic and
     * French keep their own word order around it.
     *
     * @return array<string, string>
     */
    public static function agendaLabels(): array
    {
        return [
            'messages_to_answer' => 'Messages from TWIZA waiting for your reply',
            'reports_to_answer' => 'Reported problems where TWIZA asked you something',
            'supply_requests_open' => 'Open requests to supply',
            'revisions_draft' => 'Offer changes still in draft — not sent to TWIZA',
            'proposals_yours' => 'Product proposals to complete or send',
            'messages_waiting' => 'Your messages waiting for TWIZA',
            'reports_waiting' => 'Your reported problems waiting for TWIZA',
            'revisions_waiting' => 'Offer changes waiting for TWIZA\'s decision',
            'proposals_waiting' => 'Product proposals with TWIZA',
            'dispatches_waiting' => 'Dispatches not yet counted by TWIZA',
        ];
    }

    /**
     * The same lines when there is exactly ONE. A number in front of a plural
     * noun reads « 1 رسائل »: Arabic (and French) want the singular, and the
     * count is shown apart, after the words, so no language has to agree
     * a noun with it (2026-09-30).
     *
     * @return array<string, string>
     */
    public static function agendaSingularLabels(): array
    {
        return [
            'messages_to_answer' => 'A message from TWIZA waiting for your reply',
            'reports_to_answer' => 'A reported problem where TWIZA asked you something',
            'supply_requests_open' => 'An open request to supply',
            'revisions_draft' => 'An offer change still in draft — not sent to TWIZA',
            'proposals_yours' => 'A product proposal to complete or send',
            'messages_waiting' => 'Your message waiting for TWIZA',
            'reports_waiting' => 'Your reported problem waiting for TWIZA',
            'revisions_waiting' => 'An offer change waiting for TWIZA\'s decision',
            'proposals_waiting' => 'A product proposal with TWIZA',
            'dispatches_waiting' => 'A dispatch not yet counted by TWIZA',
        ];
    }

    /** @return array<string, string> */
    public static function newsLabels(): array
    {
        return [
            self::REVISION_DECIDED => 'TWIZA decided on a change to your offer',
            self::PROPOSAL_DECIDED => 'TWIZA answered a product you proposed',
            self::SUPPLY_REQUESTED => 'New request to supply',
            self::DISPATCH_COUNTED => 'TWIZA counted a dispatch you sent',
            self::TWIZA_WROTE => 'TWIZA wrote to you',
            self::REFERRAL_RECORDED => 'A partner you referred was registered',
            self::REFERRAL_ACTIVATED => 'A partner you referred became active',
        ];
    }

    /**
     * @param array<int, array<string, mixed>> $list
     */
    private function line(array &$list, string $key, int $count, string $section): void
    {
        if ($count > 0) {
            $list[] = ['key' => $key, 'count' => $count, 'section' => $section];
        }
    }

    /**
     * @param array<string, mixed> $row
     *
     * @return array<string, mixed>
     */
    private function item(string $type, array $row, string $section, int $thread = 0): array
    {
        return [
            'type' => $type,
            'ref' => (string) ($row['ref'] ?? ''),
            'state' => (string) ($row['state'] ?? ''),
            'quantity' => isset($row['quantity']) ? (int) $row['quantity'] : null,
            'at' => (string) $row['at'],
            'section' => $section,
            'thread' => $thread,
        ];
    }
}
