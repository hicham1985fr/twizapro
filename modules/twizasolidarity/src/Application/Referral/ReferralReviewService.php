<?php
/**
 * TWIZA Solidarity — an employee decides on a référenceur's file (ADR-305).
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  ACCEPTING RECORDS THE REFERRAL — AND NOTHING ELSE DOES.               │
 * │                                                                        │
 * │  The employee names the partner the file became (created in the       │
 * │  partner screen, or found there). `PartnerRoleService::setReferrer`   │
 * │  then writes `referred_by_partner_id` with its own refusals, and the  │
 * │  commission pass pays the fixed bonus when that partner is activated. │
 * │  A partner already referred by ANOTHER référenceur is refused: the    │
 * │  first to bring a producer keeps it, and a bonus is paid once.        │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * A refusal needs a reason — the référenceur reads it in its space. Nothing
 * is sent: « informer le Référenceur » is the status and the reason, shown
 * where it looks.
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Solidarity\Application\Referral;

use Twiza\Solidarity\Application\Access\SspAuditService;
use Twiza\Solidarity\Application\Partner\PartnerRoleService;
use Twiza\Solidarity\Domain\Access\OwnedResource;
use Twiza\Solidarity\Domain\Access\SspAuditAction;
use Twiza\Solidarity\Domain\Messaging\MessageRules;
use Twiza\Solidarity\Domain\Referral\ReferralRules;
use Twiza\Solidarity\Domain\Referral\ReferralStatus;
use Twiza\Solidarity\Infrastructure\Persistence\PartnerRoleRepository;
use Twiza\Solidarity\Infrastructure\Persistence\ReferralSubmissionRepository;

if (!defined('_PS_VERSION_')) {
    exit;
}

final class ReferralReviewService
{
    /** @var ReferralSubmissionRepository */
    private $files;

    /** @var PartnerRoleService */
    private $roles;

    /** @var PartnerRoleRepository */
    private $roleRows;

    /** @var SspAuditService */
    private $audit;

    public function __construct(
        ?ReferralSubmissionRepository $files = null,
        ?PartnerRoleService $roles = null,
        ?PartnerRoleRepository $roleRows = null,
        ?SspAuditService $audit = null
    ) {
        $this->files = $files ?: new ReferralSubmissionRepository();
        $this->roles = $roles ?: new PartnerRoleService();
        $this->roleRows = $roleRows ?: new PartnerRoleRepository();
        $this->audit = $audit ?: new SspAuditService();
    }

    /** @return array{ok: bool, message: string} */
    public function startReview(int $idEmployee, int $id): array
    {
        return $this->move($idEmployee, $id, ReferralStatus::UNDER_REVIEW, SspAuditAction::REFERRAL_REVIEW_STARTED, []);
    }

    /**
     * The file became partner `$idPartner`; record who brought it.
     *
     * @return array{ok: bool, message: string}
     */
    public function accept(int $idEmployee, int $id, int $idPartner): array
    {
        $file = $this->files->find($id);

        if ($file === null) {
            return ['ok' => false, 'message' => 'That file does not exist.'];
        }

        $referrer = (int) $file['id_ts_cooperative'];

        /* A file names someone who MAKES — the sheet's « artisans ou unités
           réels ». Linking it to a showroom partner or a revendeur would
           record a referral, and a bonus, for something the référenceur did
           not bring (found 2026-09-30, when the first test acceptance named
           an exposant and was let through). */
        if (!in_array($this->roleRows->kindOf($idPartner), ReferralRules::kinds(), true)) {
            return ['ok' => false, 'message' => 'A file becomes an artisan, a production unit or an association — choose the partner it became among those.'];
        }

        $current = $this->roleRows->referrerOf($idPartner);

        if ((string) ($file['purpose'] ?? '') !== ReferralRules::PURPOSE_NETWORK && $current['id'] > 0 && $current['id'] !== $referrer) {
            return ['ok' => false, 'message' => 'That partner is already recorded as referred by another référenceur. The first to bring a producer keeps it.'];
        }

        $why = (string) ($file['purpose'] ?? '') === ReferralRules::PURPOSE_NETWORK ? '' : $this->roles->refuseReferrer($idPartner, $referrer);

        if ($why !== '') {
            return ['ok' => false, 'message' => $why];
        }

        if (!in_array((string) $file['status'], ReferralStatus::open(), true)) {
            return ['ok' => false, 'message' => 'This file has already been decided.'];
        }

        /* ADR-308 — an agrégateur's file links the producer to its NETWORK;
           no referral, no bonus. */
        if ((string) ($file['purpose'] ?? '') === ReferralRules::PURPOSE_NETWORK) {
            return $this->acceptIntoNetwork($idEmployee, $id, $referrer, $idPartner);
        }

        $moved = $this->move($idEmployee, $id, ReferralStatus::ACCEPTED, SspAuditAction::REFERRAL_ACCEPTED,
            ['resulting_id_ts_cooperative' => $idPartner]);

        if (!$moved['ok']) {
            return $moved;
        }

        $linked = $this->roles->setReferrer($idPartner, $referrer);

        return $linked['ok']
            ? ['ok' => true, 'message' => 'Accepted: the partner is recorded as referred by this référenceur.']
            : ['ok' => false, 'message' => 'The file is accepted but the referral could not be recorded: ' . $linked['message']];
    }

    /**
     * The producer joins the agrégateur's network. Refused when it is the
     * agrégateur itself or already in its network.
     *
     * @return array{ok: bool, message: string}
     */
    private function acceptIntoNetwork(int $idEmployee, int $id, int $idAggregator, int $idProducer): array
    {
        if ($idProducer === $idAggregator) {
            return ['ok' => false, 'message' => 'An agrégateur is not a producer of its own network.'];
        }

        $network = new \Twiza\Solidarity\Infrastructure\Persistence\PartnerNetworkRepository();

        if ($network->isLinked($idAggregator, $idProducer)) {
            return ['ok' => false, 'message' => 'That producer is already in this agrégateur\'s network.'];
        }

        $moved = $this->move($idEmployee, $id, ReferralStatus::ACCEPTED, SspAuditAction::REFERRAL_ACCEPTED,
            ['resulting_id_ts_cooperative' => $idProducer]);

        if (!$moved['ok']) {
            return $moved;
        }

        return $network->link($idAggregator, $idProducer, $id, $idEmployee) > 0
            ? ['ok' => true, 'message' => 'Accepted: the producer is now in this agrégateur\'s network.']
            : ['ok' => false, 'message' => 'The file is accepted but the network link could not be written.'];
    }

    /**
     * End a producer's membership of a network — TWIZA's validation of a
     * substitution (« ne pas substituer un producteur sans validation »).
     *
     * @return array{ok: bool, message: string}
     */
    public function endNetworkLink(int $idEmployee, int $idLink, string $reason): array
    {
        $reason = MessageRules::clean($reason, true);
        $network = new \Twiza\Solidarity\Infrastructure\Persistence\PartnerNetworkRepository();
        $link = $network->find($idLink);

        if ($idEmployee < 1 || $link === null) {
            return ['ok' => false, 'message' => 'That link does not exist.'];
        }

        if (mb_strlen($reason) < 3 || mb_strlen($reason) > ReferralRules::REASON_MAX) {
            return ['ok' => false, 'message' => 'Give a reason (3 to 255 characters): the agrégateur reads it.'];
        }

        if (!$network->end($idLink, $idEmployee, $reason)) {
            return ['ok' => false, 'message' => 'This link has already been ended.'];
        }

        $this->audit->recordEmployeeAct(SspAuditAction::NETWORK_LINK_ENDED, (int) $link['id_aggregator'],
            OwnedResource::PARTNER_REFERRAL, $idLink, $idEmployee, 'ended');

        return ['ok' => true, 'message' => 'The producer has left this network.'];
    }

    /** @return array{ok: bool, message: string} */
    public function reject(int $idEmployee, int $id, string $reason): array
    {
        return $this->decideWithReason($idEmployee, $id, ReferralStatus::REJECTED, SspAuditAction::REFERRAL_REJECTED, $reason, true);
    }

    /** @return array{ok: bool, message: string} */
    public function markDuplicate(int $idEmployee, int $id, string $reason): array
    {
        return $this->decideWithReason($idEmployee, $id, ReferralStatus::DUPLICATE, SspAuditAction::REFERRAL_DUPLICATE, $reason, false);
    }

    /** @return array{ok: bool, message: string} */
    private function decideWithReason(int $idEmployee, int $id, string $to, string $action, string $reason, bool $required): array
    {
        $reason = MessageRules::clean($reason, true);

        if (($required && mb_strlen($reason) < 3) || mb_strlen($reason) > ReferralRules::REASON_MAX) {
            return ['ok' => false, 'message' => 'Give the référenceur a reason (3 to 255 characters): it reads it in its space.'];
        }

        return $this->move($idEmployee, $id, $to, $action, ['review_reason' => $reason === '' ? null : $reason]);
    }

    /**
     * @param array<string, mixed> $extra
     *
     * @return array{ok: bool, message: string}
     */
    private function move(int $idEmployee, int $id, string $to, string $action, array $extra): array
    {
        $file = $this->files->find($id);

        if ($idEmployee < 1 || $file === null) {
            return ['ok' => false, 'message' => 'That file does not exist.'];
        }

        $from = (string) $file['status'];

        if (!in_array($to, ReferralStatus::decisionsFrom($from), true)) {
            return ['ok' => false, 'message' => 'This file has already been decided.'];
        }

        if (!$this->files->transition($id, $from, $to, $extra + [
                'reviewed_by_employee' => $idEmployee,
                'reviewed_at' => date('Y-m-d H:i:s'),
            ])) {
            return ['ok' => false, 'message' => 'Somebody decided on this file at the same time. Reload it.'];
        }

        $this->audit->recordEmployeeAct($action, (int) $file['id_ts_cooperative'],
            OwnedResource::PARTNER_REFERRAL, $id, $idEmployee, $to);

        return ['ok' => true, 'message' => 'Saved.'];
    }
}
