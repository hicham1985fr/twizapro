<?php
/**
 * TWIZA Solidarity — an employee checks a production unit's workshop and
 * applies, or declines, its floor price (ADR-314).
 *
 * « Checked » means TWIZA saw the workshop — a visit, photographs, a call —
 * and the note says how. Applying a floor writes `minimum_accepted_price` on
 * the offer, which every later price save is then refused below
 * (OfferValidator, OfferRevisionValidator). A floor above the price in force
 * is refused here: that is a price revision, which has its own path.
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Solidarity\Application\ProductionUnit;

use Twiza\Solidarity\Application\Access\SspAuditService;
use Twiza\Solidarity\Domain\Access\OwnedResource;
use Twiza\Solidarity\Domain\Access\SspAuditAction;
use Twiza\Solidarity\Domain\Messaging\MessageRules;
use Twiza\Solidarity\Domain\ProductionUnit\ProductionUnitRules as R;
use Twiza\Solidarity\Infrastructure\Persistence\ProductionUnitRepository;

if (!defined('_PS_VERSION_')) {
    exit;
}

final class ProductionUnitReviewService
{
    /** @var ProductionUnitRepository */
    private $units;

    /** @var SspAuditService */
    private $audit;

    public function __construct(?ProductionUnitRepository $units = null, ?SspAuditService $audit = null)
    {
        $this->units = $units ?: new ProductionUnitRepository();
        $this->audit = $audit ?: new SspAuditService();
    }

    /** @return array{ok: bool, message: string} */
    public function verifyWorkshop(int $idEmployee, int $id, string $how): array
    {
        $how = MessageRules::clean($how, true);

        if (mb_strlen($how) < 3 || mb_strlen($how) > 255) {
            return ['ok' => false, 'message' => 'Say how TWIZA checked the workshop — a visit, photographs, a call (3 to 255 characters).'];
        }

        return $this->decide($idEmployee, ProductionUnitRepository::WORKSHOPS, $id, R::VERIFIED, $how,
            SspAuditAction::WORKSHOP_VERIFIED, OwnedResource::PARTNER_WORKSHOP, 'Checked: this is now the workshop TWIZA relies on.');
    }

    /** @return array{ok: bool, message: string} */
    public function rejectWorkshop(int $idEmployee, int $id, string $reason): array
    {
        $reason = MessageRules::clean($reason, true);

        if (mb_strlen($reason) < 3 || mb_strlen($reason) > 255) {
            return ['ok' => false, 'message' => 'Give the partner a reason (3 to 255 characters): it reads it in its space.'];
        }

        return $this->decide($idEmployee, ProductionUnitRepository::WORKSHOPS, $id, R::REJECTED, $reason,
            SspAuditAction::WORKSHOP_REJECTED, OwnedResource::PARTNER_WORKSHOP, 'Not accepted: the partner reads your reason in its space.');
    }

    /** @return array{ok: bool, message: string} */
    public function applyFloor(int $idEmployee, int $id, string $note): array
    {
        $row = $this->units->find(ProductionUnitRepository::FLOORS, $id);
        $note = MessageRules::clean($note, true);

        if ($idEmployee < 1 || $row === null) {
            return ['ok' => false, 'message' => 'That declaration does not exist.'];
        }

        if (mb_strlen($note) > 255) {
            return ['ok' => false, 'message' => 'The note is too long (255 characters at most).'];
        }

        $why = $this->units->applyFloor($id, $idEmployee, $note);

        if ($why === 'below') {
            return ['ok' => false, 'message' => 'The price in force is below this floor, so the offer would stand below it. The partner proposes a price revision first.'];
        }

        if ($why === 'offer') {
            return ['ok' => false, 'message' => 'This offer is no longer approved, or could not be written. Nothing was changed.'];
        }

        if ($why !== '') {
            return ['ok' => false, 'message' => 'This declaration has already been decided.'];
        }

        $this->audit->recordEmployeeAct(SspAuditAction::FLOOR_APPLIED, (int) $row['id_ts_cooperative'],
            OwnedResource::OFFER_FLOOR, $id, $idEmployee, R::APPLIED);

        return ['ok' => true, 'message' => 'Applied: no price below this floor can now be saved on the offer.'];
    }

    /** @return array{ok: bool, message: string} */
    public function rejectFloor(int $idEmployee, int $id, string $reason): array
    {
        $reason = MessageRules::clean($reason, true);

        if (mb_strlen($reason) < 3 || mb_strlen($reason) > 255) {
            return ['ok' => false, 'message' => 'Give the partner a reason (3 to 255 characters): it reads it in its space.'];
        }

        return $this->decide($idEmployee, ProductionUnitRepository::FLOORS, $id, R::REJECTED, $reason,
            SspAuditAction::FLOOR_REJECTED, OwnedResource::OFFER_FLOOR, 'Not applied: the partner reads your reason in its space.');
    }

    /** @return array{ok: bool, message: string} */
    private function decide(int $idEmployee, string $table, int $id, string $to, string $note, string $action, string $resource, string $done): array
    {
        $row = $this->units->find($table, $id);

        if ($idEmployee < 1 || $row === null) {
            return ['ok' => false, 'message' => 'That declaration does not exist.'];
        }

        if (!$this->units->close($table, $id, $to, $idEmployee, $note)) {
            return ['ok' => false, 'message' => 'This declaration has already been decided.'];
        }

        $this->audit->recordEmployeeAct($action, (int) $row['id_ts_cooperative'], $resource, $id, $idEmployee, $to);

        return ['ok' => true, 'message' => $done];
    }
}
