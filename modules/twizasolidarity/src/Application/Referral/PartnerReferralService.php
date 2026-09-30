<?php
/**
 * TWIZA Solidarity — the référenceur sends a producer's file (ADR-305).
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  A FILE IS WORDS ADDRESSED TO TWIZA. IT CREATES NOTHING ELSE.          │
 * │                                                                        │
 * │  No partner, no referral link, no bonus: an employee reads the file,  │
 * │  creates or finds the partner, and only then records the referral     │
 * │  (ReferralReviewService). A référenceur can therefore not make itself │
 * │  owed anything by typing.                                             │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * Only a référenceur may send one: the section is shown to no other kind,
 * and this refuses the POST too, because a hidden form is not a rule.
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Solidarity\Application\Referral;

use Twiza\Solidarity\Application\Access\SspAuditService;
use Twiza\Solidarity\Application\Capability\CapabilityResolver;
use Twiza\Solidarity\Domain\Access\CooperativeAccessPolicy;
use Twiza\Solidarity\Domain\Access\CooperativeAction;
use Twiza\Solidarity\Domain\Access\CooperativeContext;
use Twiza\Solidarity\Domain\Access\OwnedResource;
use Twiza\Solidarity\Domain\Access\SspAuditAction;
use Twiza\Solidarity\Domain\Cooperative\PartnerKind;
use Twiza\Solidarity\Domain\Messaging\MessageRules;
use Twiza\Solidarity\Domain\Referral\ReferralRules;
use Twiza\Solidarity\Domain\Referral\ReferralStatus;
use Twiza\Solidarity\Infrastructure\Persistence\PartnerRoleRepository;
use Twiza\Solidarity\Infrastructure\Persistence\ReferralSubmissionRepository;

if (!defined('_PS_VERSION_')) {
    exit;
}

final class PartnerReferralService
{
    public const OK = 'ok';
    public const ALREADY_SENT = 'already_sent';
    public const REFUSED_NOT_PERMITTED = 'not_permitted';
    public const REFUSED_INVALID = 'invalid';
    public const REFUSED_KEY = 'bad_key';
    public const REFUSED_OPEN_ALREADY = 'open_already';
    public const REFUSED_NOT_FOUND = 'not_found';
    public const REFUSED_NOT_WITHDRAWABLE = 'not_withdrawable';
    public const REFUSED_WRITE = 'write_failed';

    /** @var ReferralSubmissionRepository */
    private $files;

    /** @var PartnerRoleRepository */
    private $roles;

    /** @var CapabilityResolver */
    private $capabilities;

    /** @var SspAuditService */
    private $audit;

    public function __construct(
        ?ReferralSubmissionRepository $files = null,
        ?PartnerRoleRepository $roles = null,
        ?CapabilityResolver $capabilities = null,
        ?SspAuditService $audit = null
    ) {
        $this->files = $files ?: new ReferralSubmissionRepository();
        $this->roles = $roles ?: new PartnerRoleRepository();
        $this->capabilities = $capabilities ?: new CapabilityResolver();
        $this->audit = $audit ?: new SspAuditService();
    }

    /**
     * @param array<string, mixed> $fields producer_name, producer_kind, craft, locality, phone, contact_name, note, consent, no_promise
     *
     * @return array{status: string, id: int, errors: string[]}
     */
    public function submit(CooperativeContext $context, array $fields, string $clientKey): array
    {
        if (!$this->allowed($context, CooperativeAction::CREATE)) {
            return $this->refuse($context, 0, self::REFUSED_NOT_PERMITTED);
        }

        if (!MessageRules::isClientKey($clientKey)) {
            return $this->refuse($context, 0, self::REFUSED_KEY);
        }

        if ($this->files->clientKeyUsed($clientKey)) {
            /* A refresh or a double click: sent once, answered as sent. */
            return ['status' => self::ALREADY_SENT, 'id' => 0, 'errors' => []];
        }

        $clean = [];

        foreach (['producer_name', 'craft', 'locality', 'phone', 'contact_name'] as $field) {
            $clean[$field] = MessageRules::clean((string) ($fields[$field] ?? ''), true);
        }

        $clean['note'] = MessageRules::clean((string) ($fields['note'] ?? ''));
        $clean['producer_kind'] = (string) ($fields['producer_kind'] ?? '');
        $clean['consent'] = !empty($fields['consent']);
        $clean['no_promise'] = !empty($fields['no_promise']);

        $errors = ReferralRules::refuse($clean);

        if ($errors !== []) {
            return $this->refuse($context, 0, self::REFUSED_INVALID, $errors);
        }

        $phone = ReferralRules::normalisePhone($clean['phone']);
        $place = ReferralRules::placeKey($clean['producer_name'], $clean['locality']);

        $id = $this->files->create($clean + [
            'id_ts_cooperative' => $context->idCooperative(),
            /* ADR-308 — a référenceur refers; an agrégateur adds to its network. */
            'purpose' => ReferralRules::purposeFor($this->roles->kindOf($context->idCooperative())),
            'phone_normalised' => $phone,
            'place_key' => $place,
            'duplicate_hint' => $this->files->duplicateHint($phone, $clean['producer_name'], $place),
            'submitted_by_customer' => $context->idCustomer(),
            'client_key' => $clientKey,
        ]);

        if ($id === ReferralSubmissionRepository::CLIENT_KEY_USED) {
            return ['status' => self::ALREADY_SENT, 'id' => 0, 'errors' => []];
        }

        if ($id === ReferralSubmissionRepository::OPEN_ALREADY) {
            return $this->refuse($context, 0, self::REFUSED_OPEN_ALREADY);
        }

        if ($id < 1) {
            return $this->refuse($context, 0, self::REFUSED_WRITE);
        }

        $this->audit->recordPartnerAct(SspAuditAction::REFERRAL_SUBMITTED, $context,
            OwnedResource::PARTNER_REFERRAL, $id);

        return ['status' => self::OK, 'id' => $id, 'errors' => []];
    }

    /** @return array{status: string, id: int, errors: string[]} */
    public function withdraw(CooperativeContext $context, int $id): array
    {
        if (!$this->allowed($context, CooperativeAction::WITHDRAW)) {
            return $this->refuse($context, $id, self::REFUSED_NOT_PERMITTED);
        }

        $file = $this->files->findForReferrer($context->idCooperative(), $id);

        if ($file === null) {
            return $this->refuse($context, $id, self::REFUSED_NOT_FOUND);
        }

        if (!ReferralStatus::mayWithdraw((string) $file['status'])
            || !$this->files->transition($id, ReferralStatus::SUBMITTED, ReferralStatus::WITHDRAWN,
                ['withdrawn_at' => date('Y-m-d H:i:s')], $context->idCooperative())) {
            return $this->refuse($context, $id, self::REFUSED_NOT_WITHDRAWABLE);
        }

        $this->audit->recordPartnerAct(SspAuditAction::REFERRAL_WITHDRAWN, $context,
            OwnedResource::PARTNER_REFERRAL, $id);

        return ['status' => self::OK, 'id' => $id, 'errors' => []];
    }

    /**
     * The référenceur's own files. What TWIZA found a file to duplicate is
     * NOT returned: the other partner's name is not the référenceur's to read.
     *
     * @return array<int, array<string, mixed>>
     */
    public function listOwn(CooperativeContext $context): array
    {
        if (!$this->allowed($context, CooperativeAction::VIEW)) {
            return [];
        }

        return array_map(static function (array $row): array {
            unset($row['duplicate_hint'], $row['reviewed_by_employee'], $row['client_key'],
                $row['phone_normalised'], $row['place_key'], $row['open_phone_key']);

            return $row;
        }, $this->files->listForReferrer($context->idCooperative()));
    }

    public function mayCreate(CooperativeContext $context): bool
    {
        return $this->allowed($context, CooperativeAction::CREATE);
    }

    private function allowed(CooperativeContext $context, string $action): bool
    {
        if (!$context->isGranted()) {
            return false;
        }

        $idPartner = CooperativeAccessPolicy::scopeValue($context);

        /* A référenceur (its referrals) or an agrégateur (its network, ADR-308). */
        if (ReferralRules::purposeFor($this->roles->kindOf($idPartner)) === '') {
            return false;
        }

        $gate = $this->capabilities->may($context, OwnedResource::PARTNER_REFERRAL, $action, $idPartner);

        return !empty($gate['allowed']);
    }

    /**
     * @param string[] $errors
     *
     * @return array{status: string, id: int, errors: string[]}
     */
    private function refuse(CooperativeContext $context, int $id, string $status, array $errors = []): array
    {
        $this->audit->recordPartnerAct(SspAuditAction::REFERRAL_REFUSED, $context,
            OwnedResource::PARTNER_REFERRAL, $id, 'denied', $status);

        return ['status' => $status, 'id' => $id, 'errors' => $errors];
    }
}
