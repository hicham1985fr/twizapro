<?php
/**
 * TWIZA Solidarity — what TWIZA counted and found in a supplier's dispatches.
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  READ-ONLY, AND SCOPED BY THE SHIPMENT'S OWNER IN EVERY QUERY.         │
 * │                                                                        │
 * │  Only COMMITTED receiving sessions: a count still in progress is not a │
 * │  result. Never `notes_internal` (receiving line, session, inspection  │
 * │  or shipment item), never the employee who counted — the finding's   │
 * │  own description is what TWIZA writes for the supplier to read.       │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Solidarity\Infrastructure\Persistence;

use Db;

if (!defined('_PS_VERSION_')) {
    exit;
}

final class PartnerQualityRepository
{
    /** @var Db */
    private $db;

    public function __construct(?Db $db = null)
    {
        $this->db = $db ?: Db::getInstance();
    }

    /**
     * One entry per dispatch counted, newest first, each with its lines and
     * each line with its inspection and findings.
     *
     * @return array<int, array<string, mixed>>
     */
    public function resultsOf(int $idPartner, int $idLang, int $limit = 30): array
    {
        if ($idPartner < 1) {
            return [];
        }

        $lines = $this->rows(
            'SELECT sh.`code` AS `dispatch_code`, rs.`completed_at`, rl.`id_ts_receiving_line` AS `line`,
                    si.`expected_quantity`, rl.`received_quantity`, rl.`accepted_quantity`, rl.`quarantined_quantity`,
                    rl.`rejected_quantity`, rl.`shortage_quantity`, rl.`excess_quantity`,
                    rl.`supplier_lot_reference_snapshot` AS `lot`,
                    q.`id_ts_quality_inspection` AS `inspection`, q.`overall_decision`,
                    COALESCE(pl.`name`, \'\') AS `product_name`
               FROM `' . _DB_PREFIX_ . 'ts_stock_shipment` sh
               JOIN `' . _DB_PREFIX_ . 'ts_receiving_session` rs
                    ON rs.`id_ts_stock_shipment` = sh.`id_ts_stock_shipment` AND rs.`status` = \'' . \Twiza\Solidarity\Domain\Receiving\SessionStatus::COMMITTED . '\'
               JOIN `' . _DB_PREFIX_ . 'ts_receiving_line` rl ON rl.`id_ts_receiving_session` = rs.`id_ts_receiving_session`
               LEFT JOIN `' . _DB_PREFIX_ . 'ts_stock_shipment_item` si ON si.`id_ts_stock_shipment_item` = rl.`id_ts_stock_shipment_item`
               LEFT JOIN `' . _DB_PREFIX_ . 'ts_cooperative_product_offer` o ON o.`id_ts_cooperative_product_offer` = si.`id_ts_cooperative_product_offer`
               LEFT JOIN `' . _DB_PREFIX_ . 'product_lang` pl
                      ON pl.`id_product` = o.`id_product` AND pl.`id_lang` = ' . (int) $idLang . '
                     AND pl.`id_shop` = ' . (int) \Context::getContext()->shop->id . '
               LEFT JOIN `' . _DB_PREFIX_ . 'ts_quality_inspection` q
                      ON q.`id_ts_receiving_line` = rl.`id_ts_receiving_line` AND q.`status` = \'' . \Twiza\Solidarity\Domain\Receiving\InspectionStatus::COMPLETED . '\'
              WHERE sh.`id_ts_cooperative` = ' . (int) $idPartner . '
              ORDER BY rs.`completed_at` DESC, rl.`id_ts_receiving_line` ASC
              LIMIT ' . max(1, min(500, $limit * 10)));

        $inspections = array_values(array_filter(array_map('intval', array_column($lines, 'inspection'))));
        $findings = [];

        if ($inspections !== []) {
            foreach ($this->rows('SELECT `id_ts_quality_inspection`, `finding_code`, `severity`, `quantity_affected`, `description`
                 FROM `' . _DB_PREFIX_ . 'ts_quality_inspection_finding`
                 WHERE `id_ts_quality_inspection` IN (' . implode(',', $inspections) . ')
                 ORDER BY `id_ts_quality_inspection_finding` ASC') as $f) {
                $findings[(int) $f['id_ts_quality_inspection']][] = $f;
            }
        }

        $out = [];

        foreach ($lines as $line) {
            $code = (string) $line['dispatch_code'];

            if (!isset($out[$code])) {
                if (count($out) >= $limit) {
                    break;
                }

                $out[$code] = ['dispatch_code' => $code, 'completed_at' => (string) $line['completed_at'], 'lines' => []];
            }

            $line['findings'] = $findings[(int) $line['inspection']] ?? [];
            unset($line['inspection'], $line['line']);
            $out[$code]['lines'][] = $line;
        }

        return array_values($out);
    }

    /** @return array<int, array<string, mixed>> */
    private function rows(string $sql): array
    {
        $rows = $this->db->executeS($sql);

        return is_array($rows) ? $rows : [];
    }
}
