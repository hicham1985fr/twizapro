<?php
/**
 * TWIZA Solidarity — an employee reads an intermediary's proof and records
 * the maker on the offer, or declines the declaration (ADR-309).
 *
 * Opening a proof is audited: it is a partner's commercial paper. Approving
 * writes `maker_name`, `production_type` and `maker_verified_at` on the offer
 * — what the approval gate then accepts as « the producer is named ».
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Solidarity\Application\Offer;

use Twiza\Solidarity\Application\Access\SspAuditService;
use Twiza\Solidarity\Domain\Access\OwnedResource;
use Twiza\Solidarity\Domain\Access\SspAuditAction;
use Twiza\Solidarity\Domain\Messaging\MessageRules;
use Twiza\Solidarity\Infrastructure\Persistence\OfferMakerRepository;
use Twiza\Solidarity\Infrastructure\Persistence\PartnerDocumentRepository;

if (!defined('_PS_VERSION_')) {
    exit;
}

final class OfferMakerReviewService
{
    /** @var OfferMakerRepository */
    private $makers;

    /** @var SspAuditService */
    private $audit;

    public function __construct(?OfferMakerRepository $makers = null, ?SspAuditService $audit = null)
    {
        $this->makers = $makers ?: new OfferMakerRepository();
        $this->audit = $audit ?: new SspAuditService();
    }

    /** @return array{ok: bool, message: string} */
    public function approve(int $idEmployee, int $id): array
    {
        $row = $this->makers->find($id);

        if ($idEmployee < 1 || $row === null) {
            return ['ok' => false, 'message' => 'That declaration does not exist.'];
        }

        /* ADR-321 — a network producer must still be in the network when TWIZA records it. */
        if (!empty($row['maker_partner_id']) && !(new \Twiza\Solidarity\Infrastructure\Persistence\PartnerNetworkRepository())
                ->isLinked((int) $row['id_ts_cooperative'], (int) $row['maker_partner_id'])) {
            return ['ok' => false, 'message' => 'This producer is no longer in the agrégateur\'s network. Decline the declaration with that reason.'];
        }

        if (!$this->makers->approve($id, $idEmployee)) {
            return ['ok' => false, 'message' => 'This declaration has already been decided.'];
        }

        $this->audit->recordEmployeeAct(SspAuditAction::MAKER_APPROVED, (int) $row['id_ts_cooperative'],
            OwnedResource::OFFER_MAKER, $id, $idEmployee, 'approved');

        return ['ok' => true, 'message' => 'Recorded: the offer now names its maker.'];
    }

    /** @return array{ok: bool, message: string} */
    public function reject(int $idEmployee, int $id, string $reason): array
    {
        $row = $this->makers->find($id);
        $reason = MessageRules::clean($reason, true);

        if ($idEmployee < 1 || $row === null) {
            return ['ok' => false, 'message' => 'That declaration does not exist.'];
        }

        if (mb_strlen($reason) < 3 || mb_strlen($reason) > 255) {
            return ['ok' => false, 'message' => 'Give the partner a reason (3 to 255 characters): it reads it in its space.'];
        }

        if (!$this->makers->reject($id, $idEmployee, $reason)) {
            return ['ok' => false, 'message' => 'This declaration has already been decided.'];
        }

        $this->audit->recordEmployeeAct(SspAuditAction::MAKER_REJECTED, (int) $row['id_ts_cooperative'],
            OwnedResource::OFFER_MAKER, $id, $idEmployee, 'rejected');

        return ['ok' => true, 'message' => 'Declined: the partner reads your reason in its space.'];
    }

    /** @return array{ok: bool, path: string, name: string, mime: string} the proof, for an employee */
    public function proof(int $idEmployee, int $id): array
    {
        $row = $this->makers->find($id);
        $path = $row === null || (string) $row['proof_stored_name'] === '' ? '' : PartnerDocumentRepository::pathOf((string) $row['proof_stored_name']);

        if ($idEmployee < 1 || $row === null || !is_file($path)) {
            return ['ok' => false, 'path' => '', 'name' => '', 'mime' => ''];
        }

        $this->audit->recordEmployeeAct(SspAuditAction::MAKER_PROOF_READ, (int) $row['id_ts_cooperative'],
            OwnedResource::OFFER_MAKER, $id, $idEmployee, 'proof');

        return ['ok' => true, 'path' => $path, 'name' => (string) $row['proof_original_name'], 'mime' => (string) $row['proof_mime_type']];
    }
}
