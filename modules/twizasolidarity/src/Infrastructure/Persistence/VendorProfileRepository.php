<?php
/**
 * TWIZA Solidarity — the vendor's own record, written through a closed list.
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  THIS CLASS CANNOT WRITE `status`, `verification_status`, `active`,    │
 * │  `code` OR ANY GEOGRAPHY COLUMN. Not "does not" — CANNOT: every writer │
 * │  builds its column list from `ProfileFieldPolicy`, and a key outside   │
 * │  that list is never copied into the row (ADR-232).                     │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Solidarity\Infrastructure\Persistence;

use Twiza\Solidarity\Domain\Capability\ProfileFieldPolicy;

final class VendorProfileRepository
{
    public const TABLE = 'ts_cooperative';
    public const TABLE_LANG = 'ts_cooperative_lang';
    public const TABLE_CATEGORY = 'ts_cooperative_category';
    public const TABLE_CHANGE = 'ts_cooperative_profile_change';

    /** @var \Db */
    private $db;

    public function __construct(?\Db $db = null)
    {
        $this->db = $db ?: \Db::getInstance();
    }

    /** @return array<string, mixed>|null */
    public function find(int $idCooperative): ?array
    {
        if ($idCooperative <= 0) {
            return null;
        }

        $rows = $this->db->executeS(
            'SELECT * FROM `' . _DB_PREFIX_ . self::TABLE . '`
             WHERE `id_ts_cooperative` = ' . (int) $idCooperative
        );

        return (is_array($rows) && $rows !== []) ? $rows[0] : null;
    }

    /** @return array<string, mixed>|null */
    public function findLang(int $idCooperative, int $idLang): ?array
    {
        $rows = $this->db->executeS(
            'SELECT * FROM `' . _DB_PREFIX_ . self::TABLE_LANG . '`
             WHERE `id_ts_cooperative` = ' . (int) $idCooperative . '
               AND `id_lang` = ' . (int) $idLang
        );

        return (is_array($rows) && $rows !== []) ? $rows[0] : null;
    }

    /**
     * Apply self-service fields. NOTHING ELSE REACHES THE ROW.
     *
     * The tenant id is a parameter, never a value read out of `$input` —
     * SSP-1's invariant, on a new write surface: a client-supplied identifier
     * may name a row, it can never establish the context that judges it.
     *
     * @param array<string, mixed> $input
     *
     * @return array{ok: bool, changed: string[], reason: string}
     */
    public function updateSelfService(int $idCooperative, array $input): array
    {
        if ($idCooperative <= 0) {
            return ['ok' => false, 'changed' => [], 'reason' => 'no_cooperative'];
        }

        $current = $this->find($idCooperative);

        if ($current === null) {
            return ['ok' => false, 'changed' => [], 'reason' => 'not_found'];
        }

        $allowed = ProfileFieldPolicy::filterSelfService($input);

        if ($allowed === []) {
            return ['ok' => true, 'changed' => [], 'reason' => 'nothing_to_change'];
        }

        $data = [];
        $changed = [];

        foreach ($allowed as $field => $value) {
            $value = $value === null ? null : trim((string) $value);

            if ((string) ($current[$field] ?? '') === (string) $value) {
                continue;
            }

            $data[$field] = $value === null || $value === '' ? null : pSQL($value);
            $changed[] = $field;
        }

        if ($data === []) {
            return ['ok' => true, 'changed' => [], 'reason' => 'nothing_to_change'];
        }

        $data['updated_at'] = date('Y-m-d H:i:s');

        $ok = $this->db->update(self::TABLE, $data,
            '`id_ts_cooperative` = ' . (int) $idCooperative, 0, true);

        return ['ok' => (bool) $ok, 'changed' => $changed, 'reason' => $ok ? '' : 'write_failed'];
    }

    /**
     * The translatable half. Same closed list, per language.
     *
     * @param array<string, mixed> $input
     *
     * @return array{ok: bool, changed: string[], reason: string}
     */
    public function updateSelfServiceLang(int $idCooperative, int $idLang, array $input): array
    {
        if ($idCooperative <= 0 || $idLang <= 0) {
            return ['ok' => false, 'changed' => [], 'reason' => 'no_cooperative'];
        }

        $data = [];
        $changed = [];
        $current = $this->findLang($idCooperative, $idLang) ?? [];

        foreach (ProfileFieldPolicy::selfServiceLangFields() as $field) {
            if (!array_key_exists($field, $input)) {
                continue;
            }

            $value = trim((string) $input[$field]);

            if ((string) ($current[$field] ?? '') === $value) {
                continue;
            }

            $data[$field] = pSQL($value, true);
            $changed[] = $field;
        }

        if ($data === []) {
            return ['ok' => true, 'changed' => [], 'reason' => 'nothing_to_change'];
        }

        if ($current === []) {
            $data['id_ts_cooperative'] = (int) $idCooperative;
            $data['id_lang'] = (int) $idLang;
            $ok = $this->db->insert(self::TABLE_LANG, $data, true);
        } else {
            $ok = $this->db->update(self::TABLE_LANG, $data,
                '`id_ts_cooperative` = ' . (int) $idCooperative . ' AND `id_lang` = ' . (int) $idLang, 0, true);
        }

        return ['ok' => (bool) $ok, 'changed' => $changed, 'reason' => $ok ? '' : 'write_failed'];
    }

    /* ── Category specialisation ─────────────────────────────────────────── */

    /** @return array<int, int> native PrestaShop category ids */
    public function categoriesFor(int $idCooperative): array
    {
        $rows = $this->db->executeS(
            'SELECT `id_category` FROM `' . _DB_PREFIX_ . self::TABLE_CATEGORY . '`
             WHERE `id_ts_cooperative` = ' . (int) $idCooperative . '
             ORDER BY `id_category` ASC'
        );

        return array_map('intval', array_column(is_array($rows) ? $rows : [], 'id_category'));
    }

    /** Does this native category actually exist? A vendor cannot invent one. */
    public function categoryExists(int $idCategory): bool
    {
        if ($idCategory <= 0) {
            return false;
        }

        return (bool) $this->db->getValue(
            'SELECT COUNT(*) FROM `' . _DB_PREFIX_ . 'category`
             WHERE `id_category` = ' . (int) $idCategory
        );
    }

    /** @return array{ok: bool, reason: string} */
    public function addCategory(int $idCooperative, int $idCategory, ?int $idCustomer, ?int $idEmployee): array
    {
        if ($idCooperative <= 0) {
            return ['ok' => false, 'reason' => 'no_cooperative'];
        }

        if (!$this->categoryExists($idCategory)) {
            return ['ok' => false, 'reason' => 'category_unknown'];
        }

        try {
            $ok = $this->db->insert(self::TABLE_CATEGORY, [
                'id_ts_cooperative' => (int) $idCooperative,
                'id_category' => (int) $idCategory,
                'declared_by_customer' => $idCustomer !== null && $idCustomer > 0 ? (int) $idCustomer : null,
                'declared_by_employee' => $idEmployee !== null && $idEmployee > 0 ? (int) $idEmployee : null,
                'created_at' => date('Y-m-d H:i:s'),
            ], true);

            return ['ok' => (bool) $ok, 'reason' => $ok ? '' : 'write_failed'];
        } catch (\Throwable $e) {
            /* The UNIQUE index refused a duplicate. Declaring the same
               specialisation twice is not an error worth surfacing. */
            return ['ok' => true, 'reason' => 'already_declared'];
        }
    }

    /** @return array{ok: bool, reason: string} */
    public function removeCategory(int $idCooperative, int $idCategory): array
    {
        if ($idCooperative <= 0 || $idCategory <= 0) {
            return ['ok' => false, 'reason' => 'no_cooperative'];
        }

        $ok = $this->db->execute(
            'DELETE FROM `' . _DB_PREFIX_ . self::TABLE_CATEGORY . '`
             WHERE `id_ts_cooperative` = ' . (int) $idCooperative . '
               AND `id_category` = ' . (int) $idCategory
        );

        return ['ok' => (bool) $ok, 'reason' => ''];
    }

    /* ── Reviewed profile changes ────────────────────────────────────────── */

    /** @return array<int, array<string, mixed>> */
    public function pendingChanges(int $idCooperative): array
    {
        $rows = $this->db->executeS(
            'SELECT * FROM `' . _DB_PREFIX_ . self::TABLE_CHANGE . '`
             WHERE `id_ts_cooperative` = ' . (int) $idCooperative . '
               AND `status` = \'pending\'
             ORDER BY `field` ASC'
        );

        return is_array($rows) ? $rows : [];
    }

    /**
     * Record a proposed change to a verified field. NOTHING IS APPLIED.
     *
     * @return array{ok: bool, reason: string}
     */
    public function proposeChange(
        int $idCooperative,
        string $field,
        ?string $currentValue,
        ?string $proposedValue,
        int $idCustomer
    ): array {
        if ($idCooperative <= 0 || $idCustomer <= 0) {
            return ['ok' => false, 'reason' => 'no_context'];
        }

        if (!ProfileFieldPolicy::isReviewed($field)) {
            return ['ok' => false, 'reason' => 'field_not_reviewable'];
        }

        $now = date('Y-m-d H:i:s');

        try {
            $ok = $this->db->insert(self::TABLE_CHANGE, [
                'id_ts_cooperative' => (int) $idCooperative,
                'field' => pSQL($field),
                'current_value' => $currentValue === null ? null : pSQL(substr($currentValue, 0, 255)),
                'proposed_value' => $proposedValue === null ? null : pSQL(substr($proposedValue, 0, 255)),
                'status' => 'pending',
                'requested_by_customer' => (int) $idCustomer,
                'requested_at' => $now,
                'created_at' => $now,
            ], true);

            return ['ok' => (bool) $ok, 'reason' => $ok ? '' : 'write_failed'];
        } catch (\Throwable $e) {
            /* The generated column refused a second pending change for the
               same field. One question at a time, per field. */
            return ['ok' => false, 'reason' => 'pending_change_exists'];
        }
    }

    /* ═══════════════ TWIZA's side of a reviewed change (ADR-301) ═══════════════ */

    /**
     * Every change waiting for an employee, oldest first — the order they
     * were asked in.
     *
     * @return array<int, array<string, mixed>>
     */
    public function pendingQueue(int $idLang, int $limit = 200): array
    {
        $rows = $this->db->executeS(
            'SELECT ch.*, c.`code` AS `partner_code`, c.`partner_kind`,
                    COALESCE(NULLIF(TRIM(cl.`display_name`), \'\'), c.`legal_name`) AS `partner_name`,
                    TRIM(CONCAT(COALESCE(cu.`firstname`, \'\'), \' \', COALESCE(cu.`lastname`, \'\'))) AS `requested_by_name`
               FROM `' . _DB_PREFIX_ . self::TABLE_CHANGE . '` ch
               JOIN `' . _DB_PREFIX_ . 'ts_cooperative` c ON c.`id_ts_cooperative` = ch.`id_ts_cooperative`
               LEFT JOIN `' . _DB_PREFIX_ . 'ts_cooperative_lang` cl
                      ON cl.`id_ts_cooperative` = c.`id_ts_cooperative` AND cl.`id_lang` = ' . (int) $idLang . '
               LEFT JOIN `' . _DB_PREFIX_ . 'customer` cu ON cu.`id_customer` = ch.`requested_by_customer`
              WHERE ch.`status` = \'pending\'
              ORDER BY ch.`requested_at` ASC
              LIMIT ' . max(1, (int) $limit));

        return is_array($rows) ? $rows : [];
    }

    /** @return array<string, mixed>|null */
    public function findChange(int $idChange): ?array
    {
        $row = $this->db->getRow('SELECT * FROM `' . _DB_PREFIX_ . self::TABLE_CHANGE . '`
            WHERE `id_ts_cooperative_profile_change` = ' . (int) $idChange);

        return is_array($row) && $row !== [] ? $row : null;
    }

    /**
     * The value becomes the partner's, and the request is closed — together.
     * Only a REVIEWED field can be written this way, whatever the row says:
     * a governance field smuggled into the change table stays unwritable.
     */
    public function approveChange(int $idChange, int $idEmployee): bool
    {
        $change = $this->findChange($idChange);

        if ($change === null || $change['status'] !== 'pending'
            || !ProfileFieldPolicy::isReviewed((string) $change['field'])) {
            return false;
        }

        $field = (string) $change['field'];
        $value = $change['proposed_value'];
        $value = strpos($field, 'id_ts_geo_') === 0 ? (int) $value : ($value === null || $value === '' ? null : pSQL((string) $value));
        $now = date('Y-m-d H:i:s');

        $this->db->execute('START TRANSACTION');

        try {
            $this->db->update(self::TABLE_CHANGE, [
                'status' => 'approved',
                'reviewed_by_employee' => (int) $idEmployee,
                'reviewed_at' => $now,
            ], '`id_ts_cooperative_profile_change` = ' . (int) $idChange . ' AND `status` = \'pending\'', 1);

            if ((int) $this->db->Affected_Rows() !== 1) {
                $this->db->execute('ROLLBACK');

                return false;
            }

            $this->db->update(self::TABLE, [$field => $value, 'updated_at' => $now],
                '`id_ts_cooperative` = ' . (int) $change['id_ts_cooperative'], 1, true);

            $this->db->execute('COMMIT');

            return true;
        } catch (\Throwable $e) {
            $this->db->execute('ROLLBACK');

            return false;
        }
    }

    /** The request is closed with its reason; the verified value is untouched. */
    public function rejectChange(int $idChange, int $idEmployee, string $reason): bool
    {
        $this->db->update(self::TABLE_CHANGE, [
            'status' => 'rejected',
            'reviewed_by_employee' => (int) $idEmployee,
            'reviewed_at' => date('Y-m-d H:i:s'),
            'review_reason' => pSQL(mb_substr($reason, 0, 255)),
        ], '`id_ts_cooperative_profile_change` = ' . (int) $idChange . ' AND `status` = \'pending\'', 1);

        return (int) $this->db->Affected_Rows() === 1;
    }

    /**
     * The partner's recent answered requests — so it learns what TWIZA
     * decided, not only what is still waiting.
     *
     * @return array<int, array<string, mixed>>
     */
    public function recentDecisions(int $idCooperative, int $limit = 10): array
    {
        $rows = $this->db->executeS(
            'SELECT `field`, `proposed_value`, `status`, `reviewed_at`, `review_reason`
               FROM `' . _DB_PREFIX_ . self::TABLE_CHANGE . '`
              WHERE `id_ts_cooperative` = ' . (int) $idCooperative . '
                AND `status` IN (\'approved\', \'rejected\')
              ORDER BY `reviewed_at` DESC LIMIT ' . max(1, (int) $limit));

        return is_array($rows) ? $rows : [];
    }
}
