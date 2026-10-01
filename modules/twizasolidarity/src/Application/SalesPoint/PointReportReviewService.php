<?php
/**
 * TWIZA Solidarity — an employee checks a shelf count and answers a restock
 * request (ADR-307).
 *
 * Checking a count writes no stock: if the shelf and the ledger disagree,
 * the ledger is corrected by the employee's own adjustment, where it is
 * reasoned and audited. A restock request is TAKEN by naming the official
 * replenishment request it became (which must exist), or DECLINED with a
 * reason the partner reads.
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Solidarity\Application\SalesPoint;

use Twiza\Solidarity\Application\Access\SspAuditService;
use Twiza\Solidarity\Domain\Access\OwnedResource;
use Twiza\Solidarity\Domain\Access\SspAuditAction;
use Twiza\Solidarity\Domain\Messaging\MessageRules;
use Twiza\Solidarity\Domain\SalesPoint\PointReportRules;
use Twiza\Solidarity\Infrastructure\Persistence\PointReportRepository;

if (!defined('_PS_VERSION_')) {
    exit;
}

final class PointReportReviewService
{
    /** @var PointReportRepository */
    private $reports;

    /** @var SspAuditService */
    private $audit;

    public function __construct(?PointReportRepository $reports = null, ?SspAuditService $audit = null)
    {
        $this->reports = $reports ?: new PointReportRepository();
        $this->audit = $audit ?: new SspAuditService();
    }

    /** @return array{ok: bool, message: string} */
    public function reviewCount(int $idEmployee, int $id, string $note): array
    {
        $row = $this->reports->find(PointReportRepository::COUNTS, $id);
        $note = MessageRules::clean($note, true);

        if ($idEmployee < 1 || $row === null) {
            return ['ok' => false, 'message' => 'That count does not exist.'];
        }

        if (mb_strlen($note) > PointReportRules::REASON_MAX) {
            return ['ok' => false, 'message' => 'The note is too long (255 characters at most).'];
        }

        if (!$this->reports->markCountReviewed($id, $idEmployee, $note)) {
            return ['ok' => false, 'message' => 'This count has already been checked.'];
        }

        $this->audit->recordEmployeeAct(SspAuditAction::POINT_COUNT_REVIEWED, (int) $row['id_ts_cooperative'],
            OwnedResource::POINT_REPORT, $id, $idEmployee, 'count');

        return ['ok' => true, 'message' => 'Checked. Correct the ledger with an adjustment if the shelf and the ledger disagree.'];
    }

    /** @return array{ok: bool, message: string} */
    public function takeRestock(int $idEmployee, int $id, string $replenishmentCode): array
    {
        $replenishmentCode = strtoupper(trim($replenishmentCode));
        $restock = $this->reports->find(PointReportRepository::RESTOCKS, $id);

        if (!$this->reports->replenishmentExists($replenishmentCode, (int) ($restock['id_ts_sales_point'] ?? 0))) {
            return ['ok' => false, 'message' => 'Name the replenishment request of THIS point that this became (its code, REQ-…).'];
        }

        return $this->decide($idEmployee, $id, PointReportRules::RESTOCK_TAKEN, '', $replenishmentCode);
    }

    /**
     * ADR-322 — apply a proposed week to the point: the proposal is closed
     * first (two employees cannot both apply it), then the week written; if
     * the write fails, the proposal waits again.
     *
     * @return array{ok: bool, message: string}
     */
    public function applyHours(int $idEmployee, int $id): array
    {
        $row = $this->reports->find(PointReportRepository::HOURS, $id);

        if ($idEmployee < 1 || $row === null) {
            return ['ok' => false, 'message' => 'That proposal does not exist.'];
        }

        if (!$this->reports->decideHours($id, PointReportRules::HOURS_SUBMITTED, PointReportRules::HOURS_APPLIED, $idEmployee, '')) {
            return ['ok' => false, 'message' => 'This request has already been answered.'];
        }

        $week = json_decode((string) $row['hours_json'], true);

        if (!is_array($week) || !(new \Twiza\Solidarity\Infrastructure\Persistence\SalesPointRepository())->saveHours((int) $row['id_ts_sales_point'], $week)) {
            $this->reports->decideHours($id, PointReportRules::HOURS_APPLIED, PointReportRules::HOURS_SUBMITTED, 0, '');

            return ['ok' => false, 'message' => 'The opening hours could not be saved.'];
        }

        $this->audit->recordEmployeeAct(SspAuditAction::POINT_HOURS_DECIDED, (int) $row['id_ts_cooperative'],
            OwnedResource::POINT_REPORT, $id, $idEmployee, PointReportRules::HOURS_APPLIED);

        return ['ok' => true, 'message' => 'Applied: the point\'s opening hours are now these.'];
    }

    /** @return array{ok: bool, message: string} */
    public function declineHours(int $idEmployee, int $id, string $reason): array
    {
        $row = $this->reports->find(PointReportRepository::HOURS, $id);
        $reason = MessageRules::clean($reason, true);

        if ($idEmployee < 1 || $row === null) {
            return ['ok' => false, 'message' => 'That proposal does not exist.'];
        }

        if (mb_strlen($reason) < 3 || mb_strlen($reason) > PointReportRules::REASON_MAX) {
            return ['ok' => false, 'message' => 'Give the partner a reason (3 to 255 characters): it reads it in its space.'];
        }

        if (!$this->reports->decideHours($id, PointReportRules::HOURS_SUBMITTED, PointReportRules::HOURS_DECLINED, $idEmployee, $reason)) {
            return ['ok' => false, 'message' => 'This request has already been answered.'];
        }

        $this->audit->recordEmployeeAct(SspAuditAction::POINT_HOURS_DECIDED, (int) $row['id_ts_cooperative'],
            OwnedResource::POINT_REPORT, $id, $idEmployee, PointReportRules::HOURS_DECLINED);

        return ['ok' => true, 'message' => 'Saved. The partner sees your answer in its space.'];
    }

    /** @return array{ok: bool, message: string} */
    public function declineRestock(int $idEmployee, int $id, string $reason): array
    {
        $reason = MessageRules::clean($reason, true);

        if (mb_strlen($reason) < 3 || mb_strlen($reason) > PointReportRules::REASON_MAX) {
            return ['ok' => false, 'message' => 'Give the partner a reason (3 to 255 characters): it reads it in its space.'];
        }

        return $this->decide($idEmployee, $id, PointReportRules::RESTOCK_DECLINED, $reason, '');
    }

    /** @return array{ok: bool, message: string} */
    private function decide(int $idEmployee, int $id, string $status, string $reason, string $code): array
    {
        $row = $this->reports->find(PointReportRepository::RESTOCKS, $id);

        if ($idEmployee < 1 || $row === null) {
            return ['ok' => false, 'message' => 'That request does not exist.'];
        }

        if (!$this->reports->decideRestock($id, $status, $idEmployee, $reason, $code)) {
            return ['ok' => false, 'message' => 'This request has already been answered.'];
        }

        $this->audit->recordEmployeeAct(SspAuditAction::POINT_RESTOCK_DECIDED, (int) $row['id_ts_cooperative'],
            OwnedResource::POINT_REPORT, $id, $idEmployee, $status);

        return ['ok' => true, 'message' => 'Saved. The partner sees your answer in its space.'];
    }
}
