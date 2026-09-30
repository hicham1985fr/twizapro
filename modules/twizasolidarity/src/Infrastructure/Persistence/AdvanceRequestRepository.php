<?php
/**
 * TWIZA Solidarity — advances asked by producers (ADR-312).
 *
 * A partner's reads carry it in the WHERE clause, so another partner's
 * request is « not found ». Every status change is guarded by the status it
 * was read in, so two decisions on one request cannot both succeed. What is
 * still to deduct is a SUM over requests in status `paid` — never a column.
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Solidarity\Infrastructure\Persistence;

use Db;
use Twiza\Solidarity\Domain\Advance\AdvanceRules;
use Twiza\Solidarity\Domain\Assignment\AssignmentStatus;
use Twiza\Solidarity\Domain\Settlement\StatementStatus;
use Twiza\Solidarity\Domain\SupplyCall\SupplyCallRules;

if (!defined('_PS_VERSION_')) {
    exit;
}

final class AdvanceRequestRepository
{
    public const TABLE = 'ts_advance_request';

    /** create() answers these instead of an id */
    public const LIVE_ALREADY = -1;
    public const CLIENT_KEY_USED = -2;

    /** @var Db */
    private $db;

    public function __construct(?Db $db = null)
    {
        $this->db = $db ?: Db::getInstance();
    }

    /**
     * What TWIZA asked this partner for, that an advance may be taken
     * against: its ACCEPTED answers to products put out, and its supply
     * requests still assigned or accepted. A basis with a live request is
     * left out. Keyed "type:id".
     *
     * @return array<string, array{type: string, id: int, label: string, code: string, quantity: int, value: string|null}>
     */
    public function basesFor(int $idPartner, int $idLang): array
    {
        $out = [];
        $shop = (int) \Context::getContext()->shop->id;

        foreach ($this->rows('SELECT a.`id_ts_supply_call_answer` AS `id`, c.`code`,
                    COALESCE(pl.`name`, CONCAT(\'#\', c.`id_product`)) AS `product`,
                    a.`quantity_offered` AS `quantity`, a.`purchase_price` * a.`quantity_offered` AS `value`
               FROM `' . _DB_PREFIX_ . 'ts_supply_call_answer` a
               JOIN `' . _DB_PREFIX_ . 'ts_supply_call` c ON c.`id_ts_supply_call` = a.`id_ts_supply_call`
               LEFT JOIN `' . _DB_PREFIX_ . 'product_lang` pl ON pl.`id_product` = c.`id_product`
                     AND pl.`id_lang` = ' . (int) $idLang . ' AND pl.`id_shop` = ' . $shop . '
              WHERE a.`id_ts_cooperative` = ' . (int) $idPartner . '
                AND a.`status` = \'' . SupplyCallRules::ANSWER_ACCEPTED . '\'
                AND NOT EXISTS (SELECT 1 FROM `' . _DB_PREFIX_ . self::TABLE . '` r
                                 WHERE r.`live_key` = CONCAT(\'' . AdvanceRules::BASIS_CALL_ANSWER . ':\', a.`id_ts_supply_call_answer`))
              ORDER BY a.`decided_at` DESC') as $row) {
            $out[AdvanceRules::BASIS_CALL_ANSWER . ':' . (int) $row['id']] = [
                'type' => AdvanceRules::BASIS_CALL_ANSWER, 'id' => (int) $row['id'], 'code' => (string) $row['code'],
                'label' => (string) $row['product'], 'quantity' => (int) $row['quantity'],
                'value' => $row['value'] === null ? null : (string) $row['value'],
            ];
        }

        foreach ($this->rows('SELECT s.`id_ts_order_line_assignment` AS `id`, s.`id_order`,
                    COALESCE(pl.`name`, CONCAT(\'#\', s.`id_product`)) AS `product`,
                    s.`assigned_quantity` AS `quantity`, s.`purchase_price_snapshot` * s.`assigned_quantity` AS `value`
               FROM `' . _DB_PREFIX_ . 'ts_order_line_assignment` s
               LEFT JOIN `' . _DB_PREFIX_ . 'product_lang` pl ON pl.`id_product` = s.`id_product`
                     AND pl.`id_lang` = ' . (int) $idLang . ' AND pl.`id_shop` = ' . $shop . '
              WHERE s.`id_ts_cooperative` = ' . (int) $idPartner . '
                AND s.`assignment_status` IN (\'' . AssignmentStatus::ASSIGNED . '\', \'' . AssignmentStatus::ACCEPTED . '\')
                AND NOT EXISTS (SELECT 1 FROM `' . _DB_PREFIX_ . self::TABLE . '` r
                                 WHERE r.`live_key` = CONCAT(\'' . AdvanceRules::BASIS_ASSIGNMENT . ':\', s.`id_ts_order_line_assignment`))
              ORDER BY s.`created_at` DESC') as $row) {
            $out[AdvanceRules::BASIS_ASSIGNMENT . ':' . (int) $row['id']] = [
                'type' => AdvanceRules::BASIS_ASSIGNMENT, 'id' => (int) $row['id'], 'code' => 'ASG-' . (int) $row['id'],
                'label' => (string) $row['product'], 'quantity' => (int) $row['quantity'],
                'value' => $row['value'] === null ? null : (string) $row['value'],
            ];
        }

        return $out;
    }

    /**
     * @param array<string, mixed> $row validated: id_ts_cooperative, basis_type, basis_id, basis_value, purpose, amount, note, customer, client_key
     *
     * @return int the new id, LIVE_ALREADY, CLIENT_KEY_USED, or 0
     */
    public function create(array $row): int
    {
        $now = date('Y-m-d H:i:s');

        try {
            $ok = $this->db->insert(self::TABLE, [
                'code' => pSQL($this->nextCode()),
                'id_ts_cooperative' => (int) $row['id_ts_cooperative'],
                'status' => AdvanceRules::SUBMITTED,
                'basis_type' => pSQL((string) $row['basis_type']),
                'basis_id' => (int) $row['basis_id'],
                'basis_value' => $row['basis_value'] === null ? null : pSQL((string) $row['basis_value']),
                'purpose' => pSQL((string) $row['purpose']),
                'amount_requested' => pSQL((string) $row['amount']),
                'note' => (string) $row['note'] === '' ? null : pSQL((string) $row['note']),
                'requested_by_customer' => (int) $row['customer'],
                'requested_at' => $now,
                'client_key' => pSQL((string) $row['client_key']),
                'updated_at' => $now,
            ], true);
        } catch (\Throwable $e) {
            return $this->duplicateAnswer($e->getMessage());
        }

        if ($ok === false) {
            return $this->duplicateAnswer((string) $this->db->getMsgError());
        }

        return (int) $this->db->Insert_ID();
    }

    public function clientKeyUsed(string $key): bool
    {
        return (int) $this->db->getValue('SELECT COUNT(*) FROM `' . _DB_PREFIX_ . self::TABLE . '`
             WHERE `client_key` = \'' . pSQL($key) . '\'') > 0;
    }

    /** @return array<int, array<string, mixed>> one partner's requests, newest first */
    public function listFor(int $idPartner, int $idLang, int $limit = 50): array
    {
        return $this->rows($this->select($idLang) . ' WHERE r.`id_ts_cooperative` = ' . (int) $idPartner . '
             ORDER BY r.`requested_at` DESC, r.`id_ts_advance_request` DESC LIMIT ' . max(1, min(200, $limit)));
    }

    /** The advances paid and not yet deducted, summed — read, never stored. */
    public function toDeduct(int $idPartner): string
    {
        return (string) ($this->db->getValue('SELECT COALESCE(SUM(`amount_approved`), 0) FROM `' . _DB_PREFIX_ . self::TABLE . '`
             WHERE `id_ts_cooperative` = ' . (int) $idPartner . ' AND `status` = \'' . AdvanceRules::PAID . '\'') ?: '0');
    }

    /** @return array<int, array<string, mixed>> the employee's queue: waiting first, then the latest */
    public function queue(int $idLang, int $limit = 200): array
    {
        return $this->rows($this->select($idLang) . '
             ORDER BY r.`status` IN (\'' . implode('\', \'', AdvanceRules::live()) . '\') DESC,
                      FIELD(r.`status`, \'' . AdvanceRules::SUBMITTED . '\', \'' . AdvanceRules::APPROVED . '\', \'' . AdvanceRules::PAID . '\'),
                      r.`requested_at` ASC
             LIMIT ' . max(1, min(500, $limit)));
    }

    public function openCount(): int
    {
        return (int) $this->db->getValue('SELECT COUNT(*) FROM `' . _DB_PREFIX_ . self::TABLE . '`
             WHERE `status` IN (\'' . implode('\', \'', AdvanceRules::live()) . '\')');
    }

    /** @return array<string, mixed>|null */
    public function find(int $id): ?array
    {
        $row = $this->db->getRow('SELECT * FROM `' . _DB_PREFIX_ . self::TABLE . '` WHERE `id_ts_advance_request` = ' . (int) $id);

        return is_array($row) && $row !== [] ? $row : null;
    }

    /**
     * Move a request, guarded by the status it was read in (and, for the
     * partner's own withdrawal, by its owner).
     *
     * @param array<string, mixed> $extra
     */
    public function transition(int $id, string $from, string $to, array $extra = [], int $idPartner = 0): bool
    {
        $set = ['status' => pSQL($to), 'updated_at' => date('Y-m-d H:i:s')];

        foreach ($extra as $column => $value) {
            $set[$column] = $value === null ? null : (is_int($value) ? $value : pSQL((string) $value));
        }

        $this->db->update(self::TABLE, $set,
            '`id_ts_advance_request` = ' . (int) $id . ' AND `status` = \'' . pSQL($from) . '\''
            . ($idPartner > 0 ? ' AND `id_ts_cooperative` = ' . (int) $idPartner : ''), 1, true);

        return $this->db->Affected_Rows() === 1;
    }

    /**
     * The partner's statements an advance may still be deducted on: not yet
     * approved, in dirhams.
     *
     * @return array<int, array<string, mixed>>
     */
    public function openStatementsOf(int $idPartner): array
    {
        return $this->rows('SELECT `id_ts_settlement_statement` AS `id`, `code`, `statement_status`, `net_amount`
               FROM `' . _DB_PREFIX_ . 'ts_settlement_statement`
              WHERE `id_ts_cooperative_snapshot` = ' . (int) $idPartner . '
                AND `currency_iso` = \'MAD\'
                AND `statement_status` IN (\'' . StatementStatus::DRAFT . '\', \'' . StatementStatus::CALCULATED . '\', \''
                    . StatementStatus::UNDER_REVIEW . '\', \'' . StatementStatus::DISPUTED . '\')
              ORDER BY `id_ts_settlement_statement` DESC');
    }

    /** Tie the adjustment back to the request it came from. */
    public function referenceAdjustment(int $idAdjustment, int $idRequest): bool
    {
        return $this->db->update('ts_settlement_adjustment', [
            'reference_type' => 'advance_request',
            'reference_id' => (int) $idRequest,
        ], '`id_ts_settlement_adjustment` = ' . (int) $idAdjustment, 1, true);
    }

    private function select(int $idLang): string
    {
        $shop = (int) \Context::getContext()->shop->id;

        return 'SELECT r.*, c.`code` AS `partner_code`,
                       COALESCE(NULLIF(TRIM(c.`display_name_fallback`), \'\'), c.`legal_name`) AS `partner_name`,
                       COALESCE(pc.`name`, pa.`name`) AS `product_name`,
                       sc.`code` AS `call_code`, st.`code` AS `statement_code`
                  FROM `' . _DB_PREFIX_ . self::TABLE . '` r
                  JOIN `' . _DB_PREFIX_ . 'ts_cooperative` c ON c.`id_ts_cooperative` = r.`id_ts_cooperative`
             LEFT JOIN `' . _DB_PREFIX_ . 'ts_supply_call_answer` an
                    ON r.`basis_type` = \'' . AdvanceRules::BASIS_CALL_ANSWER . '\' AND an.`id_ts_supply_call_answer` = r.`basis_id`
             LEFT JOIN `' . _DB_PREFIX_ . 'ts_supply_call` sc ON sc.`id_ts_supply_call` = an.`id_ts_supply_call`
             LEFT JOIN `' . _DB_PREFIX_ . 'product_lang` pc ON pc.`id_product` = sc.`id_product`
                   AND pc.`id_lang` = ' . (int) $idLang . ' AND pc.`id_shop` = ' . $shop . '
             LEFT JOIN `' . _DB_PREFIX_ . 'ts_order_line_assignment` s
                    ON r.`basis_type` = \'' . AdvanceRules::BASIS_ASSIGNMENT . '\' AND s.`id_ts_order_line_assignment` = r.`basis_id`
             LEFT JOIN `' . _DB_PREFIX_ . 'product_lang` pa ON pa.`id_product` = s.`id_product`
                   AND pa.`id_lang` = ' . (int) $idLang . ' AND pa.`id_shop` = ' . $shop . '
             LEFT JOIN `' . _DB_PREFIX_ . 'ts_settlement_adjustment` ad
                    ON ad.`id_ts_settlement_adjustment` = r.`id_ts_settlement_adjustment`
             LEFT JOIN `' . _DB_PREFIX_ . 'ts_settlement_statement` st
                    ON st.`id_ts_settlement_statement` = ad.`id_ts_settlement_statement`';
    }

    private function duplicateAnswer(string $message): int
    {
        if (stripos($message, 'uq_ts_advance_request_live') !== false) {
            return self::LIVE_ALREADY;
        }

        if (stripos($message, 'uq_ts_advance_request_client') !== false) {
            return self::CLIENT_KEY_USED;
        }

        return 0;
    }

    private function nextCode(): string
    {
        do {
            $code = 'ADV-' . date('Ymd') . '-' . strtoupper(bin2hex(random_bytes(3)));
        } while ((int) $this->db->getValue('SELECT COUNT(*) FROM `' . _DB_PREFIX_ . self::TABLE . '`
             WHERE `code` = \'' . pSQL($code) . '\'') > 0);

        return $code;
    }

    /** @return array<int, array<string, mixed>> */
    private function rows(string $sql): array
    {
        $rows = $this->db->executeS($sql);

        return is_array($rows) ? $rows : [];
    }
}
