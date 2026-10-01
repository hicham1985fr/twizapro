<?php
/**
 * TWIZA Solidarity — a showroom partner counts its shelves and asks for
 * restock (ADR-307).
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  ONLY THE POINT IT RUNS, ONLY THE PRODUCTS KNOWN THERE, NO STOCK WRITE.│
 * │                                                                        │
 * │  The point must name this partner as its operator; each product must  │
 * │  be one the ledger holds there or one sold there lately (the list the │
 * │  form shows). A count freezes what the ledger held at that instant    │
 * │  beside what was counted; nothing is adjusted. A restock request is   │
 * │  words and quantities for an employee.                                │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Solidarity\Application\SalesPoint;

use Twiza\Solidarity\Application\Access\SspAuditService;
use Twiza\Solidarity\Application\Availability\AvailabilityService;
use Twiza\Solidarity\Application\Capability\CapabilityResolver;
use Twiza\Solidarity\Domain\Access\CooperativeAccessPolicy;
use Twiza\Solidarity\Domain\Access\CooperativeAction;
use Twiza\Solidarity\Domain\Access\CooperativeContext;
use Twiza\Solidarity\Domain\Access\OwnedResource;
use Twiza\Solidarity\Domain\Access\SspAuditAction;
use Twiza\Solidarity\Domain\Cooperative\PartnerKind;
use Twiza\Solidarity\Domain\Messaging\MessageRules;
use Twiza\Solidarity\Domain\SalesPoint\PointReportRules;
use Twiza\Solidarity\Infrastructure\Persistence\PartnerRoleRepository;
use Twiza\Solidarity\Infrastructure\Persistence\PointReportRepository;
use Twiza\Solidarity\Infrastructure\Persistence\PointSalesRepository;

if (!defined('_PS_VERSION_')) {
    exit;
}

final class PointReportService
{
    public const OK = 'ok';
    public const ALREADY_SENT = 'already_sent';
    public const REFUSED_NOT_PERMITTED = 'not_permitted';
    public const REFUSED_INVALID = 'invalid';
    public const REFUSED_KEY = 'bad_key';
    public const REFUSED_WRITE = 'write_failed';
    public const REFUSED_WAITING = 'already_waiting';

    /** @var PointReportRepository */
    private $reports;

    /** @var PartnerRoleRepository */
    private $roles;

    /** @var CapabilityResolver */
    private $capabilities;

    /** @var SspAuditService */
    private $audit;

    public function __construct(
        ?PointReportRepository $reports = null,
        ?PartnerRoleRepository $roles = null,
        ?CapabilityResolver $capabilities = null,
        ?SspAuditService $audit = null
    ) {
        $this->reports = $reports ?: new PointReportRepository();
        $this->roles = $roles ?: new PartnerRoleRepository();
        $this->capabilities = $capabilities ?: new CapabilityResolver();
        $this->audit = $audit ?: new SspAuditService();
    }

    /**
     * @param array<string, mixed> $quantities « id:attribute » => counted
     *
     * @return array{status: string, id: int, errors: string[]}
     */
    public function recordCount(CooperativeContext $context, int $idPoint, array $quantities, string $note, string $clientKey): array
    {
        return $this->write($context, $idPoint, $quantities, $note, $clientKey, true);
    }

    /**
     * @param array<string, mixed> $quantities « id:attribute » => wanted
     *
     * @return array{status: string, id: int, errors: string[]}
     */
    public function requestRestock(CooperativeContext $context, int $idPoint, array $quantities, string $note, string $clientKey): array
    {
        return $this->write($context, $idPoint, $quantities, $note, $clientKey, false);
    }

    public function mayReport(CooperativeContext $context): bool
    {
        return $this->allowed($context, CooperativeAction::CREATE);
    }

    /** @return array{counts: array<int, array<string, mixed>>, restocks: array<int, array<string, mixed>>} */
    public function own(CooperativeContext $context, int $idLang): array
    {
        if (!$this->allowed($context, CooperativeAction::VIEW)) {
            return ['counts' => [], 'restocks' => []];
        }

        $strip = static function (array $row): array {
            unset($row['reviewed_by_employee'], $row['decided_by_employee'], $row['client_key']);

            return $row;
        };

        return [
            'counts' => array_map($strip, $this->reports->countsOf($context->idCooperative(), $idLang)),
            'restocks' => array_map($strip, $this->reports->restocksOf($context->idCooperative(), $idLang)),
        ];
    }

    /**
     * @param array<string, mixed> $quantities
     *
     * @return array{status: string, id: int, errors: string[]}
     */
    /**
     * ADR-322 — the partner that runs a point proposes its weekly hours.
     * TWIZA applies them; nothing is written to the point here.
     *
     * @param array<int|string, mixed> $raw « weekday » => opens, closes, closed
     *
     * @return array{status: string, id: int, errors: string[]}
     */
    public function requestHours(CooperativeContext $context, int $idPoint, array $raw, string $note, string $clientKey): array
    {
        if (!$this->allowed($context, CooperativeAction::CREATE)) {
            return $this->refuse($context, self::REFUSED_NOT_PERMITTED);
        }

        if (!MessageRules::isClientKey($clientKey)) {
            return $this->refuse($context, self::REFUSED_KEY);
        }

        if ($this->reports->hoursKeyUsed($clientKey)) {
            return ['status' => self::ALREADY_SENT, 'id' => 0, 'errors' => []];
        }

        $runs = array_map('intval', array_column($this->roles->pointsRunBy($context->idCooperative(), 1), 'id'));

        if (!in_array($idPoint, $runs, true)) {
            return $this->refuse($context, self::REFUSED_INVALID, [PointReportRules::REFUSED_POINT]);
        }

        $week = PointReportRules::week($raw);
        $note = MessageRules::clean($note);
        $errors = \Twiza\Solidarity\Domain\SalesPoint\OpeningHours::validateWeek($week) === [] ? [] : [PointReportRules::REFUSED_HOURS];

        if (mb_strlen($note) > PointReportRules::NOTE_MAX) {
            $errors[] = PointReportRules::REFUSED_NOTE;
        }

        if ($errors !== []) {
            return $this->refuse($context, self::REFUSED_INVALID, $errors);
        }

        $id = $this->reports->createHours($context->idCooperative(), $idPoint, $week, $note, $context->idCustomer(), $clientKey);

        if ($id === -1) {
            return $this->refuse($context, self::REFUSED_WAITING);
        }

        if ($id < 1) {
            return $this->refuse($context, self::REFUSED_WRITE);
        }

        $this->audit->recordPartnerAct(SspAuditAction::POINT_HOURS_REQUESTED, $context, OwnedResource::POINT_REPORT, $id);

        return ['status' => self::OK, 'id' => $id, 'errors' => []];
    }

    private function write(CooperativeContext $context, int $idPoint, array $quantities, string $note, string $clientKey, bool $isCount): array
    {
        if (!$this->allowed($context, CooperativeAction::CREATE)) {
            return $this->refuse($context, self::REFUSED_NOT_PERMITTED);
        }

        if (!MessageRules::isClientKey($clientKey)) {
            return $this->refuse($context, self::REFUSED_KEY);
        }

        if ($this->reports->clientKeyUsed($clientKey)) {
            return ['status' => self::ALREADY_SENT, 'id' => 0, 'errors' => []];
        }

        $runs = array_map('intval', array_column($this->roles->pointsRunBy($context->idCooperative(), 1), 'id'));

        if (!in_array($idPoint, $runs, true)) {
            return $this->refuse($context, self::REFUSED_INVALID, [PointReportRules::REFUSED_POINT]);
        }

        $note = MessageRules::clean($note);
        $parsed = PointReportRules::lines($quantities, $isCount);
        $errors = $parsed['errors'];

        if (mb_strlen($note) > PointReportRules::NOTE_MAX) {
            $errors[] = PointReportRules::REFUSED_NOTE;
        }

        /* Only the products the form offered: what the ledger holds at the
           point, or what was sold there lately. */
        $balances = (new AvailabilityService())->sellableTotals($idPoint);
        $known = array_column((new PointSalesRepository())->productsAt($idPoint, 1, $balances), 'physical', 'key');

        foreach ($parsed['lines'] as $line) {
            if (!array_key_exists($line['id_product'] . ':' . $line['id_product_attribute'], $known)) {
                $errors[] = PointReportRules::REFUSED_QUANTITY;
                break;
            }
        }

        if ($errors !== []) {
            return $this->refuse($context, self::REFUSED_INVALID, array_values(array_unique($errors)));
        }

        $head = ['id_ts_cooperative' => $context->idCooperative(), 'id_ts_sales_point' => $idPoint,
            'note' => $note, 'customer' => $context->idCustomer(), 'client_key' => $clientKey];

        if ($isCount) {
            $lines = array_map(static function (array $l) use ($balances): array {
                return $l + ['system' => (int) ($balances[$l['id_product'] . ':' . $l['id_product_attribute']]['physical'] ?? 0)];
            }, $parsed['lines']);
            $id = $this->reports->createCount($head, $lines);
        } else {
            $id = $this->reports->createRestock($head, $parsed['lines']);
        }

        if ($id < 1) {
            return $this->refuse($context, self::REFUSED_WRITE);
        }

        $this->audit->recordPartnerAct($isCount ? SspAuditAction::POINT_COUNT_RECORDED : SspAuditAction::POINT_RESTOCK_REQUESTED,
            $context, OwnedResource::POINT_REPORT, $id);

        return ['status' => self::OK, 'id' => $id, 'errors' => []];
    }

    private function allowed(CooperativeContext $context, string $action): bool
    {
        if (!$context->isGranted()) {
            return false;
        }

        $idPartner = CooperativeAccessPolicy::scopeValue($context);

        if (!PartnerKind::runsAPlace($this->roles->kindOf($idPartner))) {
            return false;
        }

        return !empty($this->capabilities->may($context, OwnedResource::POINT_REPORT, $action, $idPartner)['allowed']);
    }

    /**
     * @param string[] $errors
     *
     * @return array{status: string, id: int, errors: string[]}
     */
    private function refuse(CooperativeContext $context, string $status, array $errors = []): array
    {
        $this->audit->recordPartnerAct(SspAuditAction::POINT_REPORT_REFUSED, $context,
            OwnedResource::POINT_REPORT, 0, 'denied', $status);

        return ['status' => $status, 'id' => 0, 'errors' => $errors];
    }
}
