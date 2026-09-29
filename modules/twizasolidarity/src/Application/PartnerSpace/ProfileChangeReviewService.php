<?php
/**
 * TWIZA Solidarity — an employee answers a partner's proposed profile change
 * (ADR-301).
 *
 * SSP-2B built the request (ADR-232) and nothing answered it: a partner could
 * propose a corrected ICE and wait forever. Approving writes the value — and
 * only into a REVIEWED field, whatever the request row says; rejecting keeps
 * the verified value and records why. Both are audited on the partner, so the
 * partner's own activity log shows the answer.
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Solidarity\Application\PartnerSpace;

use Twiza\Solidarity\Application\Access\SspAuditService;
use Twiza\Solidarity\Domain\Access\OwnedResource;
use Twiza\Solidarity\Domain\Access\SspAuditAction;
use Twiza\Solidarity\Infrastructure\Persistence\VendorProfileRepository;

final class ProfileChangeReviewService
{
    /** @var VendorProfileRepository */
    private $profiles;

    /** @var SspAuditService */
    private $audit;

    public function __construct(?VendorProfileRepository $profiles = null, ?SspAuditService $audit = null)
    {
        $this->profiles = $profiles ?: new VendorProfileRepository();
        $this->audit = $audit ?: new SspAuditService();
    }

    public function approve(int $idEmployee, int $idChange): bool
    {
        $change = $this->profiles->findChange($idChange);

        if ($idEmployee < 1 || $change === null || !$this->profiles->approveChange($idChange, $idEmployee)) {
            return false;
        }

        $this->audit->recordEmployeeAct(SspAuditAction::PROFILE_CHANGE_APPROVED, (int) $change['id_ts_cooperative'],
            OwnedResource::COOPERATIVE, $idChange, $idEmployee, (string) $change['field']);

        return true;
    }

    public function reject(int $idEmployee, int $idChange, string $reason): bool
    {
        $change = $this->profiles->findChange($idChange);
        $reason = trim($reason);

        /* A refusal the partner cannot read is a support ticket: a reason is required. */
        if ($idEmployee < 1 || $change === null || mb_strlen($reason) < 3
            || !$this->profiles->rejectChange($idChange, $idEmployee, $reason)) {
            return false;
        }

        $this->audit->recordEmployeeAct(SspAuditAction::PROFILE_CHANGE_REJECTED, (int) $change['id_ts_cooperative'],
            OwnedResource::COOPERATIVE, $idChange, $idEmployee, (string) $change['field']);

        return true;
    }
}
