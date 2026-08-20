<?php
/**
 * TWIZA Solidarity — integrity of cooperative dispatch and TWIZA reception.
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  STRICTLY READ-ONLY. NOTHING HERE DISPATCHES OR RECEIVES ANYTHING.     │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * Zero shipments is the correct state of a workflow nobody has used yet, so
 * none of these warns about emptiness (§19).
 *
 * `dispatch_commit_unauthorized` is the one worth reading twice. P17-D6 gated
 * the door where a COUNT begins and left unlocked the door where the count
 * becomes STOCK — for a whole phase, and nothing noticed. This is what notices
 * if the gate is ever removed again.
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Solidarity\Infrastructure\Persistence;

use Twiza\Solidarity\Domain\Receiving\CooperativeDispatchPolicy;
use Twiza\Solidarity\Infrastructure\Source\ModuleSourceIndex;

final class DispatchIntegrityRepository
{
    private const SEVERITY_ERROR = 'error';
    private const SAMPLE_LIMIT = 5;
    private const TARGET = 'AdminTsReceiving';

    /** ADR-165: a scanner that names its own needles reports itself. */
    private const SELF = 'DispatchIntegrityRepository.php';

    /** @var \Db */
    private $db;

    /** @var ModuleSourceIndex */
    private $source;

    public function __construct(?\Db $db = null, ?ModuleSourceIndex $source = null)
    {
        $this->db = $db ?? \Db::getInstance();
        $this->source = $source ?? new ModuleSourceIndex();
    }

    /** @return array<int,array{key:string,severity:string,count:int,sample:string,target:string}> */
    public function runAll(): array
    {
        $checks = [
            $this->commitUnauthorized(),
            $this->dispatchTrustsRequest(),
            $this->dispatchTouchesStock(),
            $this->dispatchChangesCommercialFacts(),
        ];

        if (!$this->tableExists('ts_stock_shipment')) {
            return $checks;
        }

        return array_merge($checks, [
            $this->shipmentTenantMismatch(),
            $this->receivedBeyondDispatched(),
        ]);
    }

    /* ═══════════ structural: meaningful with zero shipments ═══════════ */

    /**
     * Has the gate on the door where stock is created been removed again?
     *
     * Committing creates a batch and writes RECEIPT_IN into the append-only
     * ledger. It must require an employee, and that employee must be
     * authorized for the point the SESSION names.
     */
    private function commitUnauthorized(): array
    {
        $offenders = [];
        $code = $this->sourceOf('ReceivingCommitService.php');

        if ($code === null) {
            return $this->result('dispatch_commit_unauthorized', self::SEVERITY_ERROR,
                1, 'ReceivingCommitService.php could not be read');
        }

        if (strpos($code, 'OPERATION_RECEIVE_COMPLETE') === false) {
            $offenders[] = 'commit() no longer authorizes the employee for the destination';
        }

        /* The point must come from the session row, not from a caller. */
        if (preg_match('/authorize\(\(int\) \$actorId,\s*\(int\) \$session\[/', $code) !== 1) {
            $offenders[] = 'the committed point no longer comes from the session row';
        }

        /* A non-employee actor must be refused outright. The original defect
           was `actorType === EMPLOYEE && actorId <= 0`, which let a system,
           migration or fixture actor through with no id at all. */
        if (preg_match('/if \(\$actorType !== ActorType::EMPLOYEE\)/', $code) !== 1) {
            $offenders[] = 'a non-employee actor is no longer refused outright';
        }

        /* And the gate must precede the transaction. */
        $gate = strpos($code, 'OPERATION_RECEIVE_COMPLETE');
        $txn = strpos($code, 'START TRANSACTION');

        if ($gate !== false && $txn !== false && $gate > $txn) {
            $offenders[] = 'the authorization runs after the transaction opens';
        }

        return $this->result('dispatch_commit_unauthorized', self::SEVERITY_ERROR,
            count($offenders), implode('; ', array_slice($offenders, 0, self::SAMPLE_LIMIT)));
    }

    /**
     * Does the dispatch path take a cooperative identity from the request?
     *
     * The tenant comes from `CooperativeContext`. A posted id must never reach
     * either side of the ownership comparison.
     */
    private function dispatchTrustsRequest(): array
    {
        $offenders = [];
        $code = $this->sourceOf('CooperativeDispatchService.php');

        if ($code === null) {
            return $this->result('dispatch_trusts_request', self::SEVERITY_ERROR, 0, '');
        }

        foreach (['Tools::' . 'getValue', '$_POS' . 'T', '$_GE' . 'T', '$_REQUES' . 'T'] as $shape) {
            if (strpos($code, $shape) !== false) {
                $offenders[] = 'the dispatch service reads ' . $shape;
            }
        }

        if (strpos($code, '$context->idCooperative()') === false) {
            $offenders[] = 'the tenant no longer comes from the resolved context';
        }

        return $this->result('dispatch_trusts_request', self::SEVERITY_ERROR,
            count($offenders), implode('; ', array_slice($offenders, 0, self::SAMPLE_LIMIT)));
    }

    /**
     * Does declaring a dispatch put goods on a shelf they have not reached?
     *
     * In-transit goods are not TWIZA's stock. The shipment document is the
     * evidence of that state; a batch or movement written here would create a
     * balance for goods nobody has counted.
     */
    private function dispatchTouchesStock(): array
    {
        $offenders = [];
        $code = $this->sourceOf('CooperativeDispatchService.php');

        if ($code === null) {
            return $this->result('dispatch_creates_stock', self::SEVERITY_ERROR, 0, '');
        }

        foreach (['create' . 'Batch', 'RECEIPT' . '_IN', 'Stock' . 'LedgerService',
            'ts_stock' . '_movement'] as $shape) {
            if (strpos($code, $shape) !== false) {
                $offenders[] = 'the dispatch service touches ' . $shape;
            }
        }

        return $this->result('dispatch_creates_stock', self::SEVERITY_ERROR,
            count($offenders), implode('; ', array_slice($offenders, 0, self::SAMPLE_LIMIT)));
    }

    /**
     * Has moving goods started changing commercial facts?
     *
     * The invariant the owner restated for this phase: stock arriving at TWIZA
     * declares no fulfilment execution mode, and a dispatch capability declares
     * none either (ADR-264).
     */
    private function dispatchChangesCommercialFacts(): array
    {
        $offenders = [];

        if (CooperativeDispatchPolicy::affectsFulfilmentExecutionMode()) {
            $offenders[] = 'dispatching now declares a fulfilment execution mode';
        }

        if (CooperativeDispatchPolicy::affectsSupplyMode()) {
            $offenders[] = 'dispatching now changes the supply terms';
        }

        if (CooperativeDispatchPolicy::affectsSalesChannel()) {
            $offenders[] = 'dispatching now changes the sales channel';
        }

        if (CooperativeDispatchPolicy::affectsEligibility()) {
            $offenders[] = 'dispatching now affects eligibility';
        }

        if (CooperativeDispatchPolicy::mayDeclareReception()) {
            $offenders[] = 'a cooperative may now record its own reception';
        }

        if (CooperativeDispatchPolicy::recorderIsSupplyOwner()) {
            $offenders[] = 'the declaring member is treated as the supply owner';
        }

        return $this->result('dispatch_changes_commercial_facts', self::SEVERITY_ERROR,
            count($offenders), implode('; ', array_slice($offenders, 0, self::SAMPLE_LIMIT)));
    }

    /* ═════════════════════ data: read the documents ════════════════════ */

    /**
     * A shipment whose line belongs to a different cooperative than its sender.
     *
     * The service compares them before writing, so this is zero unless
     * something wrote a shipment by another route — which is exactly the case
     * worth catching, because the row would look ordinary.
     */
    private function shipmentTenantMismatch(): array
    {
        if (!$this->tableExists('ts_stock_shipment_item')) {
            return $this->result('dispatch_tenant_mismatch', self::SEVERITY_ERROR, 0, '');
        }

        $rows = (array) $this->db->executeS(
            'SELECT s.`code` AS id
               FROM `' . _DB_PREFIX_ . 'ts_stock_shipment` s
               INNER JOIN `' . _DB_PREFIX_ . 'ts_stock_shipment_item` i
                       ON i.`id_ts_stock_shipment` = s.`id_ts_stock_shipment`
               INNER JOIN `' . _DB_PREFIX_ . 'ts_cooperative_product_offer` o
                       ON o.`id_ts_cooperative_product_offer` = i.`id_ts_cooperative_product_offer`
              WHERE o.`id_ts_cooperative` <> s.`id_ts_cooperative`');

        return $this->result('dispatch_tenant_mismatch', self::SEVERITY_ERROR,
            count($rows), $this->sampleValues($rows));
    }

    /**
     * More received against a line than was ever dispatched.
     *
     * Quantity conservation, read from the two tables that hold both halves.
     * Excess is a legitimate RECORDED fact on a receiving line; a received
     * total exceeding the declaration without one is a counting error nobody
     * resolved.
     */
    private function receivedBeyondDispatched(): array
    {
        if (!$this->tableExists('ts_receiving_line')) {
            return $this->result('dispatch_received_beyond_dispatched', self::SEVERITY_ERROR, 0, '');
        }

        $rows = (array) $this->db->executeS(
            'SELECT i.`id_ts_stock_shipment_item` AS id
               FROM `' . _DB_PREFIX_ . 'ts_stock_shipment_item` i
               INNER JOIN `' . _DB_PREFIX_ . 'ts_receiving_line` l
                       ON l.`id_ts_stock_shipment_item` = i.`id_ts_stock_shipment_item`
              GROUP BY i.`id_ts_stock_shipment_item`, i.`expected_quantity`
             HAVING SUM(l.`accepted_quantity`) > i.`expected_quantity`
                AND SUM(l.`excess_quantity`) = 0');

        return $this->result('dispatch_received_beyond_dispatched', self::SEVERITY_ERROR,
            count($rows), $this->sampleValues($rows));
    }

    /* ═══════════════════════════ plumbing ══════════════════════════════ */

    private function sourceOf(string $basename): ?string
    {
        foreach ($this->source->paths(['src']) as $path) {
            if (basename($path) === $basename) {
                return $this->source->withoutComments($path);
            }
        }

        return null;
    }

    /** @param array<int,array<string,mixed>> $rows */
    private function sampleValues(array $rows): string
    {
        $out = [];

        foreach (array_slice($rows, 0, self::SAMPLE_LIMIT) as $row) {
            $out[] = (string) $row['id'];
        }

        return implode(', ', $out);
    }

    /** @return array{key:string,severity:string,count:int,sample:string,target:string} */
    private function result(string $key, string $severity, int $count, string $sample): array
    {
        return ['key' => $key, 'severity' => $severity, 'count' => $count,
            'sample' => $sample, 'target' => self::TARGET];
    }

    private function tableExists(string $table): bool
    {
        return (bool) $this->db->getValue(
            'SELECT COUNT(*) FROM information_schema.`TABLES`
              WHERE `TABLE_SCHEMA` = DATABASE()
                AND `TABLE_NAME` = \'' . pSQL(_DB_PREFIX_ . $table) . '\'');
    }
}
