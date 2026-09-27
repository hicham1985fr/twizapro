<?php
/**
 * TWIZA Solidarity — commission agreements.
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  THE FINANCIAL COLUMNS ARE WRITTEN ONLY WHILE `draft`.                 │
 * │                                                                        │
 * │  updateDraft() refuses any other status in its WHERE clause, so a      │
 * │  signed agreement's rule, rate, amount, scope and start cannot move    │
 * │  through this class. After signature only the lifecycle columns do:    │
 * │  status, valid_to, superseded_by_id, end_reason, active_scope_key.     │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Solidarity\Infrastructure\Persistence;

use Db;
use Twiza\Solidarity\Domain\Commission\AgreementStatus;

if (!defined('_PS_VERSION_')) {
    exit;
}

final class CommissionAgreementRepository
{
    public const TABLE = 'ts_commission_agreement';

    /** The only columns a draft may change — named one by one. */
    private const FINANCIAL = ['partner_role', 'rule', 'rate_percent', 'fixed_amount', 'currency_iso',
        'scope_type', 'scope_id_ts_sales_point', 'scope_sales_channel', 'valid_from', 'notes_internal'];

    /** @var Db */
    private $db;

    public function __construct(?Db $db = null)
    {
        $this->db = $db ?: Db::getInstance();
    }

    /** @return array<string, mixed>|null */
    public function find(int $id): ?array
    {
        $row = $this->db->getRow('SELECT * FROM `' . _DB_PREFIX_ . self::TABLE . '` WHERE `id_ts_commission_agreement` = ' . (int) $id);

        return is_array($row) && $row !== [] ? $row : null;
    }

    /** @return array<int, array<string, mixed>> */
    public function all(int $idLang, int $idPartner = 0): array
    {
        $rows = $this->db->executeS(
            'SELECT a.*, COALESCE(NULLIF(TRIM(cl.`display_name`), \'\'), c.`legal_name`) AS `partner_name`,
                    c.`partner_kind`,
                    COALESCE(NULLIF(TRIM(spl.`name`), \'\'), sp.`code`) AS `point_name`,
                    (SELECT COUNT(*) FROM `' . _DB_PREFIX_ . CommissionAccrualRepository::TABLE . '` x
                      WHERE x.`id_ts_commission_agreement` = a.`id_ts_commission_agreement`) AS `accruals`,
                    (SELECT COALESCE(SUM(x.`amount`), 0) FROM `' . _DB_PREFIX_ . CommissionAccrualRepository::TABLE . '` x
                      WHERE x.`id_ts_commission_agreement` = a.`id_ts_commission_agreement`) AS `accrued`
               FROM `' . _DB_PREFIX_ . self::TABLE . '` a
               JOIN `' . _DB_PREFIX_ . 'ts_cooperative` c ON c.`id_ts_cooperative` = a.`id_ts_cooperative`
               LEFT JOIN `' . _DB_PREFIX_ . 'ts_cooperative_lang` cl
                      ON cl.`id_ts_cooperative` = c.`id_ts_cooperative` AND cl.`id_lang` = ' . (int) $idLang . '
               LEFT JOIN `' . _DB_PREFIX_ . 'ts_sales_point` sp ON sp.`id_ts_sales_point` = a.`scope_id_ts_sales_point`
               LEFT JOIN `' . _DB_PREFIX_ . 'ts_sales_point_lang` spl
                      ON spl.`id_ts_sales_point` = sp.`id_ts_sales_point` AND spl.`id_lang` = ' . (int) $idLang
            . ($idPartner > 0 ? ' WHERE a.`id_ts_cooperative` = ' . (int) $idPartner : '') . '
              ORDER BY a.`id_ts_commission_agreement` DESC');

        return is_array($rows) ? $rows : [];
    }

    /**
     * The signed agreements under one rule, valid at some moment of their
     * life — the accrual pass decides per event whether the event falls
     * inside [valid_from, valid_to].
     *
     * @return array<int, array<string, mixed>>
     */
    public function signedOrEndedFor(string $rule): array
    {
        $rows = $this->db->executeS(
            'SELECT * FROM `' . _DB_PREFIX_ . self::TABLE . '`
              WHERE `rule` = \'' . pSQL($rule) . '\'
                AND `agreement_status` IN (\'' . AgreementStatus::SIGNED . '\', \'' . AgreementStatus::SUPERSEDED . '\', \'' . AgreementStatus::TERMINATED . '\')
                AND `terms_fingerprint` IS NOT NULL
              ORDER BY `valid_from` ASC');

        return is_array($rows) ? $rows : [];
    }

    /** @param array<string, mixed> $row */
    public function createDraft(array $row, int $employee): int
    {
        $now = date('Y-m-d H:i:s');
        $values = ['code' => pSQL($this->nextCode()), 'id_ts_cooperative' => (int) $row['id_ts_cooperative'],
            'agreement_status' => AgreementStatus::DRAFT, 'policy_version' => pSQL((string) $row['policy_version']),
            'created_by_employee' => (int) $employee, 'created_at' => $now, 'updated_at' => $now];

        foreach (self::FINANCIAL as $column) {
            $values[$column] = $this->value($column, $row[$column] ?? null);
        }

        return $this->db->insert(self::TABLE, $values, true) ? (int) $this->db->Insert_ID() : 0;
    }

    /** @param array<string, mixed> $row */
    public function updateDraft(int $id, array $row): bool
    {
        $values = ['updated_at' => date('Y-m-d H:i:s')];

        foreach (self::FINANCIAL as $column) {
            if (array_key_exists($column, $row)) {
                $values[$column] = $this->value($column, $row[$column]);
            }
        }

        $this->db->update(self::TABLE, $values,
            '`id_ts_commission_agreement` = ' . (int) $id . ' AND `agreement_status` = \'' . AgreementStatus::DRAFT . '\'', 1, true);

        /* TRUE only when a draft actually changed: a signed agreement matches
           nothing here, and saying « saved » about it would be a lie. */
        return (int) $this->db->Affected_Rows() === 1;
    }

    /**
     * draft → signed, with the fingerprint and the uniqueness key. The key is
     * UNIQUE in the table: a second signed agreement for the same partner,
     * rule and scope fails HERE, whatever raced it.
     */
    public function sign(int $id, string $termsFingerprint, string $activeKey, int $employee): bool
    {
        try {
            $this->db->update(self::TABLE, [
                'agreement_status' => AgreementStatus::SIGNED,
                'terms_fingerprint' => pSQL($termsFingerprint),
                'active_scope_key' => pSQL($activeKey),
                'signed_by_employee' => (int) $employee,
                'signed_at' => date('Y-m-d H:i:s'),
                'updated_at' => date('Y-m-d H:i:s'),
            ], '`id_ts_commission_agreement` = ' . (int) $id . ' AND `agreement_status` = \'' . AgreementStatus::DRAFT . '\'');
        } catch (\Throwable $e) {
            return false;
        }

        return (int) $this->db->Affected_Rows() === 1;
    }

    /** signed → terminated or superseded: the end is dated, the key is freed. */
    public function end(int $id, string $status, string $validTo, string $reason, int $supersededBy = 0): bool
    {
        $this->db->update(self::TABLE, [
            'agreement_status' => pSQL($status),
            'valid_to' => pSQL($validTo),
            'end_reason' => pSQL(mb_substr($reason, 0, 255)),
            'active_scope_key' => null,
            'superseded_by_id' => $supersededBy > 0 ? $supersededBy : null,
            'updated_at' => date('Y-m-d H:i:s'),
        ], '`id_ts_commission_agreement` = ' . (int) $id . ' AND `agreement_status` = \'' . AgreementStatus::SIGNED . '\'', 1, true);

        return (int) $this->db->Affected_Rows() === 1;
    }

    /** A draft never signed generated nothing, and may go. Only a draft. */
    public function discardDraft(int $id): bool
    {
        return (bool) $this->db->delete(self::TABLE,
            '`id_ts_commission_agreement` = ' . (int) $id . ' AND `agreement_status` = \'' . AgreementStatus::DRAFT . '\'', 1);
    }

    private function nextCode(): string
    {
        return 'CA-' . date('Ymd') . '-' . strtoupper(substr(bin2hex(random_bytes(4)), 0, 6));
    }

    /** @param mixed $value */
    private function value(string $column, $value)
    {
        if ($column === 'scope_id_ts_sales_point') {
            return (int) $value > 0 ? (int) $value : null;
        }

        if (in_array($column, ['rate_percent', 'fixed_amount', 'scope_sales_channel', 'notes_internal'], true)
            && ($value === null || trim((string) $value) === '')) {
            return null;
        }

        return pSQL((string) $value);
    }
}
