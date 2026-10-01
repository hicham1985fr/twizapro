<?php
/**
 * TWIZA Solidarity — TWIZA puts a product out to producers, compares their
 * answers and accepts some of them (ADR-310).
 *
 * Accepting seeds a DRAFT offer for that producer with the terms it answered;
 * the offer then takes the usual approval path (eligibility, the producer
 * rule, the tax warning). A producer that already has an offer for the
 * product is refused: its terms change through a revision, not a second
 * offer. Nothing is sent — the producer finds the call and the decision in
 * its space.
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Solidarity\Application\SupplyCall;

use Twiza\Solidarity\Application\Access\SspAuditService;
use Twiza\Solidarity\Domain\Access\OwnedResource;
use Twiza\Solidarity\Domain\Access\SspAuditAction;
use Twiza\Solidarity\Domain\Cooperative\PartnerKind;
use Twiza\Solidarity\Domain\Messaging\MessageRules;
use Twiza\Solidarity\Domain\SupplyCall\SupplyCallRules;
use Twiza\Solidarity\Infrastructure\Persistence\PartnerRoleRepository;
use Twiza\Solidarity\Infrastructure\Persistence\ProductProposalRepository;
use Twiza\Solidarity\Infrastructure\Persistence\SupplyCallRepository;

if (!defined('_PS_VERSION_')) {
    exit;
}

final class SupplyCallService
{
    /** @var SupplyCallRepository */
    private $calls;

    /** @var SspAuditService */
    private $audit;

    public function __construct(?SupplyCallRepository $calls = null, ?SspAuditService $audit = null)
    {
        $this->calls = $calls ?: new SupplyCallRepository();
        $this->audit = $audit ?: new SspAuditService();
    }

    /**
     * @param array<int, string> $recipients id_ts_cooperative => reason
     *
     * @return array{ok: bool, message: string, id: int}
     */
    public function open(int $idEmployee, int $idProduct, string $title, string $brief, ?int $quantity, string $closesOn, array $recipients): array
    {
        $title = MessageRules::clean($title, true);
        $brief = MessageRules::clean($brief);
        $date = \DateTimeImmutable::createFromFormat('!Y-m-d', $closesOn);

        if ($idEmployee < 1 || $idProduct < 1 || !\Validate::isLoadedObject(new \Product($idProduct))) {
            return ['ok' => false, 'message' => 'Choose a catalogue product (its id).', 'id' => 0];
        }

        if (mb_strlen($title) < 3 || mb_strlen($title) > SupplyCallRules::TITLE_MAX) {
            return ['ok' => false, 'message' => 'Give the call a title of 3 to 160 characters.', 'id' => 0];
        }

        if ($date === false || $date->format('Y-m-d') !== $closesOn || $closesOn < date('Y-m-d')) {
            return ['ok' => false, 'message' => 'Give a closing date from today on.', 'id' => 0];
        }

        if ($quantity !== null && ($quantity < 1 || $quantity > SupplyCallRules::MAX_QUANTITY)) {
            return ['ok' => false, 'message' => 'The quantity wanted is a whole number, or empty.', 'id' => 0];
        }

        $roles = new PartnerRoleRepository();
        $clean = [];

        foreach ($recipients as $idPartner => $reason) {
            if (PartnerKind::supplies($roles->kindOf((int) $idPartner))
                && in_array($reason, [SupplyCallRules::BY_SPECIALISATION, SupplyCallRules::BY_OFFERS, SupplyCallRules::BY_INVITATION], true)) {
                $clean[(int) $idPartner] = $reason;
            }
        }

        if ($clean === []) {
            return ['ok' => false, 'message' => 'Choose at least one producer to ask.', 'id' => 0];
        }

        $id = $this->calls->open(['id_product' => $idProduct, 'title' => $title, 'brief' => $brief,
            'quantity_wanted' => $quantity, 'closes_on' => $closesOn], $clean, $idEmployee);

        if ($id < 1) {
            return ['ok' => false, 'message' => 'The call could not be written.', 'id' => 0];
        }

        $this->audit->recordEmployeeAct(SspAuditAction::SUPPLY_CALL_OPENED, 0, OwnedResource::SUPPLY_CALL_ANSWER, $id,
            $idEmployee, count($clean) . ' asked');

        return ['ok' => true, 'message' => 'The product is put out: each producer asked finds it in its space.', 'id' => $id];
    }

    /** @return array{ok: bool, message: string} */
    public function close(int $idEmployee, int $idCall, bool $cancel = false): array
    {
        if ($idEmployee < 1 || !$this->calls->close($idCall, $cancel ? SupplyCallRules::CANCELLED : SupplyCallRules::CLOSED, $idEmployee)) {
            return ['ok' => false, 'message' => 'This call is not open.'];
        }

        $this->audit->recordEmployeeAct(SspAuditAction::SUPPLY_CALL_CLOSED, 0, OwnedResource::SUPPLY_CALL_ANSWER, $idCall,
            $idEmployee, $cancel ? 'cancelled' : 'closed');

        return ['ok' => true, 'message' => $cancel ? 'The call is cancelled.' : 'The call is closed to new answers.'];
    }

    /** @return array{ok: bool, message: string, id_offer: int} */
    public function accept(int $idEmployee, int $idAnswer): array
    {
        $answer = $this->calls->findAnswer($idAnswer);
        $call = $answer === null ? null : $this->calls->findCall((int) $answer['id_ts_supply_call']);

        if ($idEmployee < 1 || $answer === null || $call === null) {
            return ['ok' => false, 'message' => 'That answer does not exist.', 'id_offer' => 0];
        }

        if ((string) $answer['status'] !== SupplyCallRules::ANSWER_SUBMITTED) {
            return ['ok' => false, 'message' => 'This answer has already been decided.', 'id_offer' => 0];
        }

        /* A CANCELLED call sources nothing: TWIZA decided not to. A closed one
           still decides its answers (found in review, 2026-10-01). */
        if ((string) $call['status'] === SupplyCallRules::CANCELLED) {
            return ['ok' => false, 'message' => 'This call was cancelled: none of its answers can be accepted.', 'id_offer' => 0];
        }

        $existing = (new ProductProposalRepository())->existingOfferFor((int) $answer['id_ts_cooperative'], (int) $call['id_product']);

        if ($existing !== null) {
            return ['ok' => false, 'message' => sprintf('This producer already has an offer for this product (%s): change its terms by a revision instead.',
                (string) $existing['code']), 'id_offer' => 0];
        }

        $idOffer = $this->calls->accept($answer, $call, $idEmployee);

        if ($idOffer < 1) {
            return ['ok' => false, 'message' => 'The offer could not be created. Nothing was changed.', 'id_offer' => 0];
        }

        $this->audit->recordEmployeeAct(SspAuditAction::SUPPLY_CALL_ANSWER_ACCEPTED, (int) $answer['id_ts_cooperative'],
            OwnedResource::SUPPLY_CALL_ANSWER, $idAnswer, $idEmployee, 'offer ' . $idOffer);

        return ['ok' => true, 'message' => 'Accepted: a draft offer was created with these terms. Approve it in the offers screen.', 'id_offer' => $idOffer];
    }

    /** @return array{ok: bool, message: string} */
    public function decline(int $idEmployee, int $idAnswer, string $reason): array
    {
        $answer = $this->calls->findAnswer($idAnswer);
        $reason = MessageRules::clean($reason, true);

        if ($idEmployee < 1 || $answer === null) {
            return ['ok' => false, 'message' => 'That answer does not exist.'];
        }

        if (mb_strlen($reason) < 3 || mb_strlen($reason) > 255) {
            return ['ok' => false, 'message' => 'Give the producer a reason (3 to 255 characters): it reads it in its space.'];
        }

        if (!$this->calls->decline($idAnswer, $idEmployee, $reason)) {
            return ['ok' => false, 'message' => 'This answer has already been decided.'];
        }

        $this->audit->recordEmployeeAct(SspAuditAction::SUPPLY_CALL_ANSWER_DECLINED, (int) $answer['id_ts_cooperative'],
            OwnedResource::SUPPLY_CALL_ANSWER, $idAnswer, $idEmployee, 'declined');

        return ['ok' => true, 'message' => 'Not retained: the producer reads your reason in its space.'];
    }
}
