<?php
/**
 * TWIZA Solidarity — read-only integrity checks for receiving.
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  SELECT ONLY. NOTHING HERE REPAIRS ANYTHING.                            │
 * │                                                                         │
 * │  A committed receipt is history. If one of these fires, a human reads   │
 * │  it and posts a compensating ledger movement — nothing here rewrites    │
 * │  what was counted or inspected (ADR-084).                               │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * The checks fall into five groups: the shape of the shipment, the shape of
 * the session, the arithmetic of the lines, the agreement between an
 * inspection and its quantities, and the correspondence between what a
 * committed session decided and what the ledger actually holds.
 *
 * That last group is the important one: it is the only thing that can catch a
 * commit which half-happened, or data changed underneath the application.
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Solidarity\Infrastructure\Persistence;

use Twiza\Solidarity\Domain\Receiving\DispositionType;
use Twiza\Solidarity\Domain\Receiving\FindingCode;
use Twiza\Solidarity\Domain\Receiving\FindingSeverity;
use Twiza\Solidarity\Domain\Receiving\InspectionDecision;
use Twiza\Solidarity\Domain\Receiving\InspectionStatus;
use Twiza\Solidarity\Domain\Receiving\ReceiptIdentity;
use Twiza\Solidarity\Domain\Receiving\ReceivingValidator;
use Twiza\Solidarity\Domain\Receiving\SessionStatus;
use Twiza\Solidarity\Domain\Receiving\ShipmentStatus;
use Twiza\Solidarity\Domain\SalesPoint\LocationType;
use Twiza\Solidarity\Domain\Stock\MovementType;
use Twiza\Solidarity\Domain\Stock\ReferenceType;

final class ReceivingIntegrityRepository
{
    public const SEVERITY_ERROR = 'error';
    public const SEVERITY_WARNING = 'warning';

    public const FIXTURE_PREFIX = 'TEST-';

    private const SAMPLE_LIMIT = 5;

    /** @var \Db */
    private $db;

    public function __construct(?\Db $db = null)
    {
        $this->db = $db ?: \Db::getInstance(_PS_USE_SQL_SLAVE_);
    }

    /**
     * Returns an empty set before schema 6 exists, so the health page keeps
     * rendering on an installation that has not been upgraded.
     *
     * @return array<int, array{key:string, severity:string, count:int, sample:string, target:string}>
     */
    public function runAll(): array
    {
        if (!$this->tableExists(ShipmentRepository::TABLE_SHIPMENT)) {
            return [];
        }

        return array_merge(
            $this->shipmentChecks(),
            $this->sessionChecks(),
            $this->lineChecks(),
            $this->inspectionChecks(),
            $this->ledgerChecks(),
            $this->orphanChecks(),
            $this->guardChecks()
        );
    }

    /* ═══════════════════════════ Shipment ═══════════════════════════ */

    /** @return array<int, array<string, mixed>> */
    private function shipmentChecks(): array
    {
        $s = $this->t(ShipmentRepository::TABLE_SHIPMENT);
        $i = $this->t(ShipmentRepository::TABLE_ITEM);
        $o = _DB_PREFIX_ . 'ts_cooperative_product_offer';

        return [
            /* 1 */ $this->result('receiving_shipment_without_cooperative', self::SEVERITY_ERROR,
                'FROM `' . $s . '` sh LEFT JOIN `' . _DB_PREFIX_ . 'ts_cooperative` c
                     ON c.`id_ts_cooperative` = sh.`id_ts_cooperative`
                 WHERE c.`id_ts_cooperative` IS NULL', 'sh.`code`'),

            /* 2 */ $this->result('receiving_shipment_without_point', self::SEVERITY_ERROR,
                'FROM `' . $s . '` sh LEFT JOIN `' . _DB_PREFIX_ . 'ts_sales_point` p
                     ON p.`id_ts_sales_point` = sh.`id_ts_sales_point`
                 WHERE p.`id_ts_sales_point` IS NULL', 'sh.`code`'),

            /* 3 */ $this->result('receiving_item_without_offer', self::SEVERITY_ERROR,
                'FROM `' . $i . '` it LEFT JOIN `' . $o . '` o
                     ON o.`id_ts_cooperative_product_offer` = it.`id_ts_cooperative_product_offer`
                 WHERE o.`id_ts_cooperative_product_offer` IS NULL', 'it.`id_ts_stock_shipment_item`'),

            /* 4 — the offer decides the economics the batch freezes, so it must
                   belong to the cooperative that sent the goods. */
            $this->result('receiving_item_offer_cooperative_mismatch', self::SEVERITY_ERROR,
                'FROM `' . $i . '` it
                 INNER JOIN `' . $s . '` sh ON sh.`id_ts_stock_shipment` = it.`id_ts_stock_shipment`
                 INNER JOIN `' . $o . '` o ON o.`id_ts_cooperative_product_offer` = it.`id_ts_cooperative_product_offer`
                 WHERE o.`id_ts_cooperative` <> sh.`id_ts_cooperative`', 'it.`id_ts_stock_shipment_item`'),

            /* 5 */ $this->result('receiving_item_non_positive_quantity', self::SEVERITY_ERROR,
                'FROM `' . $i . '` it WHERE it.`expected_quantity` <= 0', 'it.`id_ts_stock_shipment_item`'),

            /* 34 — completed while something is still outstanding. */
            $this->result('receiving_shipment_completed_with_outstanding', self::SEVERITY_ERROR,
                'FROM `' . $s . '` sh
                 WHERE sh.`status` = \'' . pSQL(ShipmentStatus::COMPLETED) . '\'
                   AND ' . $this->outstandingExpression() . ' > 0', 'sh.`code`'),

            /* 35 — partially received with nothing left to receive. */
            $this->result('receiving_shipment_partial_without_remainder', self::SEVERITY_ERROR,
                'FROM `' . $s . '` sh
                 WHERE sh.`status` = \'' . pSQL(ShipmentStatus::PARTIALLY_RECEIVED) . '\'
                   AND ' . $this->outstandingExpression() . ' <= 0', 'sh.`code`'),

            /* 6 — receiving status with no active session behind it. */
            $this->result('receiving_shipment_status_without_session', self::SEVERITY_ERROR,
                'FROM `' . $s . '` sh
                 WHERE sh.`status` = \'' . pSQL(ShipmentStatus::RECEIVING) . '\'
                   AND NOT EXISTS (SELECT 1 FROM `' . $this->t(ReceivingRepository::TABLE_SESSION) . '` rs
                                   WHERE rs.`id_ts_stock_shipment` = sh.`id_ts_stock_shipment`
                                     AND rs.`status` IN (' . $this->quoteList(ReceivingRepository::activeStatuses()) . '))',
                'sh.`code`'),

            /* 37 */ $this->result('receiving_shipment_test_fixture', self::SEVERITY_WARNING,
                'FROM `' . $s . '` sh WHERE sh.`code` LIKE \'' . pSQL(self::FIXTURE_PREFIX) . '%\'', 'sh.`code`'),
        ];
    }

    /* ═══════════════════════════ Session ═══════════════════════════ */

    /** @return array<int, array<string, mixed>> */
    private function sessionChecks(): array
    {
        $rs = $this->t(ReceivingRepository::TABLE_SESSION);
        $s = $this->t(ShipmentRepository::TABLE_SHIPMENT);
        $rl = $this->t(ReceivingRepository::TABLE_LINE);
        $insp = $this->t(ReceivingRepository::TABLE_INSPECTION);

        return [
            /* 7 — two people counting the same lorry at once. */
            $this->result('receiving_multiple_active_sessions', self::SEVERITY_ERROR,
                'FROM (SELECT `id_ts_stock_shipment` AS `code` FROM `' . $rs . '`
                       WHERE `status` IN (' . $this->quoteList(ReceivingRepository::activeStatuses()) . ')
                       GROUP BY `id_ts_stock_shipment` HAVING COUNT(*) > 1) d', 'd.`code`'),

            /* 8 */ $this->result('receiving_session_destination_mismatch', self::SEVERITY_ERROR,
                'FROM `' . $rs . '` rs
                 INNER JOIN `' . $s . '` sh ON sh.`id_ts_stock_shipment` = rs.`id_ts_stock_shipment`
                 WHERE rs.`id_ts_sales_point` <> sh.`id_ts_sales_point`', 'rs.`code`'),

            /* 9 — the rule the whole phase turns on. */
            $this->result('receiving_committed_without_inspection', self::SEVERITY_ERROR,
                'FROM `' . $rs . '` rs
                 INNER JOIN `' . $rl . '` rl ON rl.`id_ts_receiving_session` = rs.`id_ts_receiving_session`
                 LEFT JOIN `' . $insp . '` ins ON ins.`id_ts_receiving_line` = rl.`id_ts_receiving_line`
                 WHERE rs.`status` = \'' . pSQL(SessionStatus::COMMITTED) . '\'
                   AND rl.`received_quantity` > 0
                   AND (ins.`id_ts_quality_inspection` IS NULL
                        OR ins.`status` <> \'' . pSQL(InspectionStatus::COMPLETED) . '\')', 'rs.`code`'),

            /* 23 — committed but the ledger never heard about it. */
            $this->result('receiving_committed_without_movements', self::SEVERITY_ERROR,
                'FROM `' . $rs . '` rs
                 WHERE rs.`status` = \'' . pSQL(SessionStatus::COMMITTED) . '\'
                   AND EXISTS (SELECT 1 FROM `' . $rl . '` rl2
                               WHERE rl2.`id_ts_receiving_session` = rs.`id_ts_receiving_session`
                                 AND (rl2.`accepted_quantity` > 0 OR rl2.`quarantined_quantity` > 0))
                   AND NOT EXISTS (SELECT 1 FROM `' . $this->movements() . '` mv
                                   WHERE mv.`movement_type` = \'' . pSQL(MovementType::RECEIPT_IN) . '\'
                                     AND mv.`reference_id` = rs.`id_ts_receiving_session`)', 'rs.`code`'),

            /* 37 */ $this->result('receiving_session_test_fixture', self::SEVERITY_WARNING,
                'FROM `' . $rs . '` rs
                 INNER JOIN `' . $s . '` sh ON sh.`id_ts_stock_shipment` = rs.`id_ts_stock_shipment`
                 WHERE sh.`code` LIKE \'' . pSQL(self::FIXTURE_PREFIX) . '%\'', 'rs.`code`'),
        ];
    }

    /* ═══════════════════════════ Lines ═══════════════════════════ */

    /** @return array<int, array<string, mixed>> */
    private function lineChecks(): array
    {
        $rl = $this->t(ReceivingRepository::TABLE_LINE);
        $i = $this->t(ShipmentRepository::TABLE_ITEM);
        $s = $this->t(ShipmentRepository::TABLE_SHIPMENT);
        $loc = _DB_PREFIX_ . 'ts_storage_location';

        $accepted = $this->quoteList(ReceivingValidator::acceptedLocationTypes());

        return [
            /* 10 */ $this->result('receiving_line_without_item', self::SEVERITY_ERROR,
                'FROM `' . $rl . '` rl LEFT JOIN `' . $i . '` it
                     ON it.`id_ts_stock_shipment_item` = rl.`id_ts_stock_shipment_item`
                 WHERE it.`id_ts_stock_shipment_item` IS NULL', 'rl.`id_ts_receiving_line`'),

            /* 11 — the columns are UNSIGNED, so this can only fire if the
                    schema was altered underneath us. Checked anyway: that is
                    how we would learn. */
            $this->result('receiving_line_negative_quantity', self::SEVERITY_ERROR,
                'FROM `' . $rl . '` rl
                 WHERE rl.`received_quantity` < 0 OR rl.`accepted_quantity` < 0
                    OR rl.`quarantined_quantity` < 0 OR rl.`rejected_quantity` < 0',
                'rl.`id_ts_receiving_line`'),

            /* 12 — the core invariant. */
            $this->result('receiving_line_disposition_mismatch', self::SEVERITY_ERROR,
                'FROM `' . $rl . '` rl
                 WHERE rl.`accepted_quantity` + rl.`quarantined_quantity` + rl.`rejected_quantity`
                       <> rl.`received_quantity`', 'rl.`id_ts_receiving_line`'),

            /* 13 — shortage and excess are derived; a stored value that does
                    not match the arithmetic was not derived. */
            $this->result('receiving_line_shortage_excess_wrong', self::SEVERITY_ERROR,
                'FROM `' . $rl . '` rl
                 INNER JOIN `' . $i . '` it ON it.`id_ts_stock_shipment_item` = rl.`id_ts_stock_shipment_item`
                 WHERE rl.`shortage_quantity` <> GREATEST(CAST(it.`expected_quantity` AS SIGNED)
                                                          - CAST(rl.`received_quantity` AS SIGNED), 0)
                    OR rl.`excess_quantity` <> GREATEST(CAST(rl.`received_quantity` AS SIGNED)
                                                        - CAST(it.`expected_quantity` AS SIGNED), 0)',
                'rl.`id_ts_receiving_line`'),

            /* 14 */ $this->result('receiving_accepted_without_location', self::SEVERITY_ERROR,
                'FROM `' . $rl . '` rl
                 WHERE rl.`accepted_quantity` > 0
                   AND (rl.`id_ts_storage_location_accepted` IS NULL
                        OR rl.`id_ts_storage_location_accepted` = 0)', 'rl.`id_ts_receiving_line`'),

            /* 15 */ $this->result('receiving_quarantined_without_location', self::SEVERITY_ERROR,
                'FROM `' . $rl . '` rl
                 WHERE rl.`quarantined_quantity` > 0
                   AND (rl.`id_ts_storage_location_quarantine` IS NULL
                        OR rl.`id_ts_storage_location_quarantine` = 0)', 'rl.`id_ts_receiving_line`'),

            /* 16 */ $this->result('receiving_accepted_location_wrong_type', self::SEVERITY_ERROR,
                'FROM `' . $rl . '` rl
                 INNER JOIN `' . $loc . '` sl ON sl.`id_ts_storage_location` = rl.`id_ts_storage_location_accepted`
                 WHERE rl.`accepted_quantity` > 0
                   AND sl.`location_type` NOT IN (' . $accepted . ')', 'rl.`id_ts_receiving_line`'),

            /* 17 */ $this->result('receiving_quarantine_location_wrong_type', self::SEVERITY_ERROR,
                'FROM `' . $rl . '` rl
                 INNER JOIN `' . $loc . '` sl ON sl.`id_ts_storage_location` = rl.`id_ts_storage_location_quarantine`
                 WHERE rl.`quarantined_quantity` > 0
                   AND sl.`location_type` <> \'' . pSQL(LocationType::QUARANTINE) . '\'',
                'rl.`id_ts_receiving_line`'),

            /* 18 — goods put away at a different sales point than they arrived. */
            $this->result('receiving_location_point_mismatch', self::SEVERITY_ERROR,
                'FROM `' . $rl . '` rl
                 INNER JOIN `' . $i . '` it ON it.`id_ts_stock_shipment_item` = rl.`id_ts_stock_shipment_item`
                 INNER JOIN `' . $s . '` sh ON sh.`id_ts_stock_shipment` = it.`id_ts_stock_shipment`
                 LEFT JOIN `' . $loc . '` la ON la.`id_ts_storage_location` = rl.`id_ts_storage_location_accepted`
                 LEFT JOIN `' . $loc . '` lq ON lq.`id_ts_storage_location` = rl.`id_ts_storage_location_quarantine`
                 WHERE (la.`id_ts_storage_location` IS NOT NULL AND la.`id_ts_sales_point` <> sh.`id_ts_sales_point`)
                    OR (lq.`id_ts_storage_location` IS NOT NULL AND lq.`id_ts_sales_point` <> sh.`id_ts_sales_point`)',
                'rl.`id_ts_receiving_line`'),

            /* 33 — received more than expected, cumulatively, with no reason. */
            $this->result('receiving_cumulative_exceeds_expected', self::SEVERITY_WARNING,
                'FROM `' . $i . '` it
                 WHERE (SELECT COALESCE(SUM(rl.`received_quantity`), 0)
                        FROM `' . $rl . '` rl
                        INNER JOIN `' . $this->t(ReceivingRepository::TABLE_SESSION) . '` rs
                            ON rs.`id_ts_receiving_session` = rl.`id_ts_receiving_session`
                        WHERE rl.`id_ts_stock_shipment_item` = it.`id_ts_stock_shipment_item`
                          AND rs.`status` = \'' . pSQL(SessionStatus::COMMITTED) . '\') > it.`expected_quantity`
                   AND NOT EXISTS (SELECT 1 FROM `' . $rl . '` rl2
                                   WHERE rl2.`id_ts_stock_shipment_item` = it.`id_ts_stock_shipment_item`
                                     AND TRIM(COALESCE(rl2.`notes_internal`, \'\')) <> \'\')',
                'it.`id_ts_stock_shipment_item`'),

            /* 37 */ $this->result('receiving_line_test_fixture', self::SEVERITY_WARNING,
                'FROM `' . $rl . '` rl
                 INNER JOIN `' . $i . '` it ON it.`id_ts_stock_shipment_item` = rl.`id_ts_stock_shipment_item`
                 INNER JOIN `' . $s . '` sh ON sh.`id_ts_stock_shipment` = it.`id_ts_stock_shipment`
                 WHERE sh.`code` LIKE \'' . pSQL(self::FIXTURE_PREFIX) . '%\'', 'rl.`id_ts_receiving_line`'),

            /* 48 — a NULL that became a zero or a sentinel date. */
            $this->result('receiving_intended_null_as_zero', self::SEVERITY_ERROR,
                'FROM `' . $rl . '` rl
                 WHERE rl.`id_ts_storage_location_accepted` = 0
                    OR rl.`id_ts_storage_location_quarantine` = 0
                    OR rl.`production_date_snapshot` = \'0000-00-00\'
                    OR rl.`expiry_date_snapshot` = \'0000-00-00\'', 'rl.`id_ts_receiving_line`'),
        ];
    }

    /* ═══════════════════════════ Inspection ═══════════════════════════ */

    /** @return array<int, array<string, mixed>> */
    private function inspectionChecks(): array
    {
        $insp = $this->t(ReceivingRepository::TABLE_INSPECTION);
        $find = $this->t(ReceivingRepository::TABLE_FINDING);
        $rl = $this->t(ReceivingRepository::TABLE_LINE);
        $i = $this->t(ShipmentRepository::TABLE_ITEM);

        /* The decision/quantity agreement, expressed as SQL from the same
           four rules the domain enforces, so the two cannot drift apart. */
        $disagreement = '('
            . '(ins.`overall_decision` = \'' . pSQL(InspectionDecision::ACCEPT) . '\''
            . ' AND rl.`accepted_quantity` <> rl.`received_quantity`)'
            . ' OR (ins.`overall_decision` = \'' . pSQL(InspectionDecision::QUARANTINE) . '\''
            . ' AND rl.`quarantined_quantity` <> rl.`received_quantity`)'
            . ' OR (ins.`overall_decision` = \'' . pSQL(InspectionDecision::REJECT) . '\''
            . ' AND rl.`rejected_quantity` <> rl.`received_quantity`)'
            . ' OR (ins.`overall_decision` = \'' . pSQL(InspectionDecision::PARTIAL_ACCEPT) . '\''
            . ' AND rl.`accepted_quantity` = rl.`received_quantity`)'
            . ')';

        return [
            /* 19 */ $this->result('receiving_inspection_decision_mismatch', self::SEVERITY_ERROR,
                'FROM `' . $insp . '` ins
                 INNER JOIN `' . $rl . '` rl ON rl.`id_ts_receiving_line` = ins.`id_ts_receiving_line`
                 WHERE ins.`status` = \'' . pSQL(InspectionStatus::COMPLETED) . '\'
                   AND rl.`received_quantity` > 0
                   AND ' . $disagreement, 'ins.`id_ts_quality_inspection`'),

            /* 20 */ $this->result('receiving_inspection_without_employee', self::SEVERITY_ERROR,
                'FROM `' . $insp . '` ins
                 WHERE ins.`status` = \'' . pSQL(InspectionStatus::COMPLETED) . '\'
                   AND (ins.`inspected_by_employee` IS NULL OR ins.`inspected_by_employee` = 0)',
                'ins.`id_ts_quality_inspection`'),

            /* 21 — a critical finding and full acceptance cannot both be true. */
            $this->result('receiving_critical_finding_fully_accepted', self::SEVERITY_ERROR,
                'FROM `' . $insp . '` ins
                 INNER JOIN `' . $rl . '` rl ON rl.`id_ts_receiving_line` = ins.`id_ts_receiving_line`
                 WHERE rl.`received_quantity` > 0
                   AND rl.`accepted_quantity` = rl.`received_quantity`
                   AND EXISTS (SELECT 1 FROM `' . $find . '` f
                               WHERE f.`id_ts_quality_inspection` = ins.`id_ts_quality_inspection`
                                 AND f.`severity` = \'' . pSQL(FindingSeverity::CRITICAL) . '\')',
                'ins.`id_ts_quality_inspection`'),

            /* 22 — expired goods on a shelf. */
            $this->result('receiving_expired_accepted', self::SEVERITY_ERROR,
                'FROM `' . $rl . '` rl
                 INNER JOIN `' . $i . '` it ON it.`id_ts_stock_shipment_item` = rl.`id_ts_stock_shipment_item`
                 WHERE rl.`accepted_quantity` > 0
                   AND COALESCE(rl.`expiry_date_snapshot`, it.`expiry_date`) IS NOT NULL
                   AND COALESCE(rl.`expiry_date_snapshot`, it.`expiry_date`) < rl.`created_at`',
                'rl.`id_ts_receiving_line`'),

            /* vocabulary — a code or severity outside the closed lists. */
            $this->result('receiving_finding_invalid_vocabulary', self::SEVERITY_ERROR,
                'FROM `' . $find . '` f
                 WHERE f.`finding_code` NOT IN (' . $this->quoteList(FindingCode::all()) . ')
                    OR f.`severity` NOT IN (' . $this->quoteList(FindingSeverity::all()) . ')',
                'f.`id_ts_quality_inspection_finding`'),

            $this->result('receiving_inspection_invalid_vocabulary', self::SEVERITY_ERROR,
                'FROM `' . $insp . '` ins
                 WHERE ins.`status` NOT IN (' . $this->quoteList(InspectionStatus::all()) . ')
                    OR (ins.`overall_decision` IS NOT NULL
                        AND ins.`overall_decision` NOT IN (' . $this->quoteList(InspectionDecision::all()) . '))',
                'ins.`id_ts_quality_inspection`'),
        ];
    }

    /* ═══════════════════════ Ledger correspondence ═══════════════════════ */

    /**
     * Does the ledger agree with what the committed sessions decided?
     *
     * @return array<int, array<string, mixed>>
     */
    private function ledgerChecks(): array
    {
        $m = $this->movements();
        $b = _DB_PREFIX_ . StockRepository::TABLE_BATCH;
        $rl = $this->t(ReceivingRepository::TABLE_LINE);
        $receipt = '\'' . pSQL(MovementType::RECEIPT_IN) . '\'';
        $receiving = '\'' . pSQL(ReferenceType::RECEIVING) . '\'';

        return [
            /* 24 — should be impossible: the index forbids it. Checked anyway,
                    because that is how we learn if the index was dropped. */
            $this->result('receiving_duplicate_receipt_key', self::SEVERITY_ERROR,
                'FROM (SELECT `idempotency_key` AS `code` FROM `' . $m . '`
                       WHERE `movement_type` = ' . $receipt . '
                       GROUP BY `idempotency_key` HAVING COUNT(*) > 1) d', 'd.`code`'),

            /* 25 */ $this->result('receiving_receipt_wrong_sign', self::SEVERITY_ERROR,
                'FROM `' . $m . '` mv
                 WHERE mv.`movement_type` = ' . $receipt . ' AND mv.`quantity_delta` <= 0',
                'mv.`id_ts_stock_movement`'),

            /* 26 + 40 */ $this->result('receiving_receipt_without_reference', self::SEVERITY_ERROR,
                'FROM `' . $m . '` mv
                 WHERE mv.`movement_type` = ' . $receipt . '
                   AND (mv.`reference_type` IS NULL OR mv.`reference_type` <> ' . $receiving . '
                        OR mv.`reference_id` IS NULL OR mv.`reference_id` = 0
                        OR mv.`reference_line_id` IS NULL OR mv.`reference_line_id` = 0)',
                'mv.`id_ts_stock_movement`'),

            /* 27 — the movement landed somewhere the line did not say. */
            $this->result('receiving_receipt_location_mismatch', self::SEVERITY_ERROR,
                'FROM `' . $m . '` mv
                 INNER JOIN `' . $rl . '` rl ON rl.`id_ts_receiving_line` = mv.`reference_line_id`
                 WHERE mv.`movement_type` = ' . $receipt . '
                   AND mv.`id_ts_storage_location` <> COALESCE(rl.`id_ts_storage_location_accepted`, 0)
                   AND mv.`id_ts_storage_location` <> COALESCE(rl.`id_ts_storage_location_quarantine`, 0)',
                'mv.`id_ts_stock_movement`'),

            /* 28 */ $this->result('receiving_receipt_batch_missing', self::SEVERITY_ERROR,
                'FROM `' . $m . '` mv LEFT JOIN `' . $b . '` bt
                     ON bt.`id_ts_stock_batch` = mv.`id_ts_stock_batch`
                 WHERE mv.`movement_type` = ' . $receipt . ' AND bt.`id_ts_stock_batch` IS NULL',
                'mv.`id_ts_stock_movement`'),

            /* 29 — the batch froze economics that are not the offer's. */
            $this->result('receiving_receipt_batch_snapshot_mismatch', self::SEVERITY_ERROR,
                'FROM `' . $m . '` mv
                 INNER JOIN `' . $b . '` bt ON bt.`id_ts_stock_batch` = mv.`id_ts_stock_batch`
                 INNER JOIN `' . $rl . '` rl ON rl.`id_ts_receiving_line` = mv.`reference_line_id`
                 INNER JOIN `' . $this->t(ShipmentRepository::TABLE_ITEM) . '` it
                     ON it.`id_ts_stock_shipment_item` = rl.`id_ts_stock_shipment_item`
                 WHERE mv.`movement_type` = ' . $receipt . '
                   AND bt.`id_ts_cooperative_product_offer` <> it.`id_ts_cooperative_product_offer`',
                'mv.`id_ts_stock_movement`'),

            /* 30 — accepted and quarantined sharing one batch. One may be sold
                    and the other may not, and a batch cannot be both. */
            $this->result('receiving_dispositions_share_batch', self::SEVERITY_ERROR,
                'FROM (SELECT mv.`id_ts_stock_batch` AS `code`
                       FROM `' . $m . '` mv
                       INNER JOIN `' . $rl . '` rl ON rl.`id_ts_receiving_line` = mv.`reference_line_id`
                       WHERE mv.`movement_type` = ' . $receipt . '
                       GROUP BY mv.`id_ts_stock_batch`
                       HAVING COUNT(DISTINCT mv.`id_ts_storage_location`) > 1) d', 'd.`code`'),

            /* 31 — a wholly rejected line that nevertheless created stock. */
            $this->result('receiving_rejected_created_stock', self::SEVERITY_ERROR,
                'FROM `' . $m . '` mv
                 INNER JOIN `' . $rl . '` rl ON rl.`id_ts_receiving_line` = mv.`reference_line_id`
                 WHERE mv.`movement_type` = ' . $receipt . '
                   AND rl.`accepted_quantity` = 0 AND rl.`quarantined_quantity` = 0',
                'mv.`id_ts_stock_movement`'),

            /* 32 — two batches for the same line and disposition. */
            $this->result('receiving_duplicate_batch_for_disposition', self::SEVERITY_ERROR,
                'FROM (SELECT CONCAT(mv.`reference_line_id`, \'/\', mv.`id_ts_storage_location`) AS `code`
                       FROM `' . $m . '` mv
                       WHERE mv.`movement_type` = ' . $receipt . '
                       GROUP BY mv.`reference_line_id`, mv.`id_ts_storage_location`
                       HAVING COUNT(DISTINCT mv.`id_ts_stock_batch`) > 1) d', 'd.`code`'),

            /* 39 — an opening pretending to be a receipt. */
            $this->result('receiving_opening_with_receiving_reference', self::SEVERITY_ERROR,
                'FROM `' . $m . '` mv
                 WHERE mv.`movement_type` = \'' . pSQL(MovementType::OPENING_IN) . '\'
                   AND mv.`reference_type` = ' . $receiving, 'mv.`id_ts_stock_movement`'),

            /* 36 — a committed line whose movement total no longer matches it. */
            $this->result('receiving_committed_line_altered', self::SEVERITY_ERROR,
                'FROM `' . $rl . '` rl
                 INNER JOIN `' . $this->t(ReceivingRepository::TABLE_SESSION) . '` rs
                     ON rs.`id_ts_receiving_session` = rl.`id_ts_receiving_session`
                 WHERE rs.`status` = \'' . pSQL(SessionStatus::COMMITTED) . '\'
                   AND (rl.`accepted_quantity` + rl.`quarantined_quantity`) <> (
                       SELECT COALESCE(SUM(mv.`quantity_delta`), 0) FROM `' . $m . '` mv
                       WHERE mv.`movement_type` = ' . $receipt . '
                         AND mv.`reference_line_id` = rl.`id_ts_receiving_line`)',
                'rl.`id_ts_receiving_line`'),
        ];
    }

    /* ═══════════════════════════ Orphans ═══════════════════════════ */

    /** @return array<int, array<string, mixed>> */
    private function orphanChecks(): array
    {
        return [
            /* 43 */ $this->result('receiving_orphan_finding', self::SEVERITY_ERROR,
                'FROM `' . $this->t(ReceivingRepository::TABLE_FINDING) . '` f
                 LEFT JOIN `' . $this->t(ReceivingRepository::TABLE_INSPECTION) . '` ins
                     ON ins.`id_ts_quality_inspection` = f.`id_ts_quality_inspection`
                 WHERE ins.`id_ts_quality_inspection` IS NULL', 'f.`id_ts_quality_inspection_finding`'),

            /* 44 */ $this->result('receiving_orphan_inspection', self::SEVERITY_ERROR,
                'FROM `' . $this->t(ReceivingRepository::TABLE_INSPECTION) . '` ins
                 LEFT JOIN `' . $this->t(ReceivingRepository::TABLE_LINE) . '` rl
                     ON rl.`id_ts_receiving_line` = ins.`id_ts_receiving_line`
                 WHERE rl.`id_ts_receiving_line` IS NULL', 'ins.`id_ts_quality_inspection`'),

            /* 45 */ $this->result('receiving_orphan_line', self::SEVERITY_ERROR,
                'FROM `' . $this->t(ReceivingRepository::TABLE_LINE) . '` rl
                 LEFT JOIN `' . $this->t(ReceivingRepository::TABLE_SESSION) . '` rs
                     ON rs.`id_ts_receiving_session` = rl.`id_ts_receiving_session`
                 WHERE rs.`id_ts_receiving_session` IS NULL', 'rl.`id_ts_receiving_line`'),

            /* 46 */ $this->result('receiving_orphan_session', self::SEVERITY_ERROR,
                'FROM `' . $this->t(ReceivingRepository::TABLE_SESSION) . '` rs
                 LEFT JOIN `' . $this->t(ShipmentRepository::TABLE_SHIPMENT) . '` sh
                     ON sh.`id_ts_stock_shipment` = rs.`id_ts_stock_shipment`
                 WHERE sh.`id_ts_stock_shipment` IS NULL', 'rs.`code`'),

            /* 47 */ $this->result('receiving_orphan_shipment_item', self::SEVERITY_ERROR,
                'FROM `' . $this->t(ShipmentRepository::TABLE_ITEM) . '` it
                 LEFT JOIN `' . $this->t(ShipmentRepository::TABLE_SHIPMENT) . '` sh
                     ON sh.`id_ts_stock_shipment` = it.`id_ts_stock_shipment`
                 WHERE sh.`id_ts_stock_shipment` IS NULL', 'it.`id_ts_stock_shipment_item`'),
        ];
    }

    /* ═══════════════════════════ Guards ═══════════════════════════ */

    /**
     * These check the GUARDS, not the data.
     *
     * A registration entry silently removed from a usage guard breaks nothing
     * until something is destroyed, so each is asserted directly (P5 pattern).
     *
     * @return array<int, array<string, mixed>>
     */
    private function guardChecks(): array
    {
        $missing = [];

        $cleaner = new \Twiza\Solidarity\Infrastructure\Maintenance\FixtureCleaner($this->db);
        if (!array_key_exists('shipments', $cleaner->cooperativeUsage(0))) {
            $missing[] = 'cooperativeUsage() does not count shipments';
        }

        $offers = new OfferRepository($this->db);
        if (!array_key_exists('shipment_items', $offers->offerUsage(0))) {
            $missing[] = 'offerUsage() does not count shipment items';
        }

        $points = new SalesPointRepository($this->db);
        $pointUsage = $points->salesPointUsage(0);

        if (!array_key_exists('shipments', $pointUsage) || !array_key_exists('receiving_sessions', $pointUsage)) {
            $missing[] = 'salesPointUsage() does not count shipments and receiving sessions';
        }

        $locationUsage = $points->locationUsage(0);

        if (!array_key_exists('receiving_accepted', $locationUsage)
            || !array_key_exists('receiving_quarantine', $locationUsage)) {
            $missing[] = 'locationUsage() does not count receiving-line locations';
        }

        return [
            /* 38 */ $this->staticResult(
                'receiving_usage_guard_not_registered',
                self::SEVERITY_ERROR,
                count($missing),
                implode('; ', $missing)
            ),
        ];
    }

    /* ═══════════════════════════ Internals ═══════════════════════════ */

    /**
     * Expected minus received-across-committed-sessions, for one shipment.
     *
     * Written once because three checks need exactly the same arithmetic, and
     * three copies of it would drift.
     */
    private function outstandingExpression(): string
    {
        $i = $this->t(ShipmentRepository::TABLE_ITEM);
        $rl = $this->t(ReceivingRepository::TABLE_LINE);
        $rs = $this->t(ReceivingRepository::TABLE_SESSION);

        return '(SELECT COALESCE(SUM(GREATEST(CAST(it2.`expected_quantity` AS SIGNED) - (
                    SELECT COALESCE(SUM(rl2.`received_quantity`), 0)
                    FROM `' . $rl . '` rl2
                    INNER JOIN `' . $rs . '` rs2 ON rs2.`id_ts_receiving_session` = rl2.`id_ts_receiving_session`
                    WHERE rl2.`id_ts_stock_shipment_item` = it2.`id_ts_stock_shipment_item`
                      AND rs2.`status` = \'' . pSQL(SessionStatus::COMMITTED) . '\'
                ), 0)), 0)
                FROM `' . $i . '` it2
                WHERE it2.`id_ts_stock_shipment` = sh.`id_ts_stock_shipment`)';
    }

    private function t(string $table): string
    {
        return _DB_PREFIX_ . $table;
    }

    private function movements(): string
    {
        return _DB_PREFIX_ . StockRepository::TABLE_MOVEMENT;
    }

    private function tableExists(string $table): bool
    {
        $rows = $this->db->executeS('SHOW TABLES LIKE \'' . pSQL($this->t($table)) . '\'');

        return is_array($rows) && $rows !== [];
    }

    /** @param string[] $values */
    private function quoteList(array $values): string
    {
        return implode(',', array_map(
            static function (string $value) {
                return '\'' . pSQL($value) . '\'';
            },
            $values
        ));
    }

    /**
     * @return array{key:string, severity:string, count:int, sample:string, target:string}
     */
    private function result(string $key, string $severity, string $from, string $sampleColumn = 'sh.`code`'): array
    {
        $count = (int) $this->db->getValue('SELECT COUNT(*) ' . $from);
        $sample = '';

        if ($count > 0) {
            $rows = $this->db->executeS('SELECT ' . $sampleColumn . ' ' . $from . ' LIMIT ' . self::SAMPLE_LIMIT);

            if (is_array($rows) && $rows !== []) {
                $sample = implode(', ', array_map(
                    static function (array $row) {
                        return (string) reset($row);
                    },
                    $rows
                ));
            }
        }

        return [
            'key' => $key,
            'severity' => $severity,
            'count' => $count,
            'sample' => $sample,
            'target' => 'AdminTsReceiving',
        ];
    }

    /** @return array{key:string, severity:string, count:int, sample:string, target:string} */
    private function staticResult(string $key, string $severity, int $count, string $sample): array
    {
        return [
            'key' => $key,
            'severity' => $severity,
            'count' => $count,
            'sample' => $sample,
            'target' => 'AdminTsReceiving',
        ];
    }
}
