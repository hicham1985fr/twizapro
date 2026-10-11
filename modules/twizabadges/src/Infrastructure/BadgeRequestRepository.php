<?php
/**
 * TWIZA Badges — the request forms the administration defines, and the
 * requests partners send through them (owner, 2026-10-11).
 *
 * Reads and writes, and nothing decided here: what a request must hold is
 * BadgeRequestForm's, what approving it does is BadgeRequestService's.
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Badges\Infrastructure;

use Twiza\Badges\Domain\BadgeFieldType;
use Twiza\Badges\Domain\BadgeRequestStatus;

if (!defined('_PS_VERSION_')) {
    exit;
}

final class BadgeRequestRepository
{
    public const TABLE_FIELD = 'ts_badge_field';
    public const TABLE_FIELD_LANG = 'ts_badge_field_lang';
    public const TABLE_REQUEST = 'ts_badge_request';
    public const TABLE_VALUE = 'ts_badge_request_value';

    /** @var \Db */
    private $db;

    public function __construct(?\Db $db = null)
    {
        $this->db = $db ?? \Db::getInstance();
    }

    /* ── the forms ────────────────────────────────────────────────────── */

    /**
     * The fields of these badges, in their order, in one language: what a
     * form draws and what a request is checked against. The options of a
     * list arrive as an array.
     *
     * @param int[] $badgeIds
     *
     * @return array<int, array<int, array<string, mixed>>> badge => fields
     */
    public function fieldsOf(array $badgeIds, int $idLang, bool $activeOnly = true): array
    {
        $ids = array_values(array_filter(array_map('intval', $badgeIds), static function (int $id): bool {
            return $id > 0;
        }));

        if ($ids === []) {
            return [];
        }

        $rows = $this->db->executeS(
            'SELECT f.*, IFNULL(fl.`label`, \'\') AS `label`, IFNULL(fl.`help`, \'\') AS `help`, fl.`choices` AS `choices_text`
               FROM `' . _DB_PREFIX_ . self::TABLE_FIELD . '` f
               LEFT JOIN `' . _DB_PREFIX_ . self::TABLE_FIELD_LANG . '` fl
                      ON fl.`id_ts_badge_field` = f.`id_ts_badge_field` AND fl.`id_lang` = ' . (int) $idLang . '
              WHERE f.`id_ts_badge` IN (' . implode(',', $ids) . ')'
                . ($activeOnly ? ' AND f.`active` = 1' : '') . '
              ORDER BY f.`id_ts_badge`, f.`position`, f.`id_ts_badge_field`'
        );

        $out = [];

        foreach (is_array($rows) ? $rows : [] as $row) {
            $row['choices'] = BadgeFieldType::choicesOf((string) ($row['choices_text'] ?? ''));
            $out[(int) $row['id_ts_badge']][] = $row;
        }

        return $out;
    }

    /** @return array<string, mixed>|null */
    public function field(int $idField): ?array
    {
        if ($idField < 1) {
            return null;
        }

        $row = $this->db->getRow(
            'SELECT * FROM `' . _DB_PREFIX_ . self::TABLE_FIELD . '` WHERE `id_ts_badge_field` = ' . $idField
        );

        return is_array($row) && $row !== [] ? $row : null;
    }

    /** @return array<int, array{label: string, help: string, choices: string}> id_lang => words */
    public function fieldTranslations(int $idField): array
    {
        $rows = $this->db->executeS(
            'SELECT * FROM `' . _DB_PREFIX_ . self::TABLE_FIELD_LANG . '` WHERE `id_ts_badge_field` = ' . (int) $idField
        );
        $out = [];

        foreach (is_array($rows) ? $rows : [] as $row) {
            $out[(int) $row['id_lang']] = [
                'label' => (string) $row['label'],
                'help' => (string) $row['help'],
                'choices' => (string) ($row['choices'] ?? ''),
            ];
        }

        return $out;
    }

    /**
     * Create (id 0) or save one field and its words.
     *
     * @param array<string, mixed>                         $data         field_type, required, position
     * @param array<int, array<string, string>>            $translations id_lang => label, help, choices
     */
    public function saveField(int $idField, int $idBadge, array $data, array $translations): int
    {
        $now = date('Y-m-d H:i:s');
        $values = [
            'field_type' => pSQL((string) $data['field_type']),
            'required' => !empty($data['required']) ? 1 : 0,
            'position' => max(0, (int) ($data['position'] ?? 0)),
            'updated_at' => $now,
        ];

        if ($idField > 0) {
            if (!$this->db->update(self::TABLE_FIELD, $values, '`id_ts_badge_field` = ' . $idField)) {
                return 0;
            }
        } else {
            $values += ['id_ts_badge' => $idBadge, 'active' => 1, 'created_at' => $now];

            if (!$this->db->insert(self::TABLE_FIELD, $values)) {
                return 0;
            }

            $idField = (int) $this->db->Insert_ID();
        }

        foreach ($translations as $idLang => $words) {
            $this->db->execute(
                'INSERT INTO `' . _DB_PREFIX_ . self::TABLE_FIELD_LANG . '` (`id_ts_badge_field`, `id_lang`, `label`, `help`, `choices`)
                 VALUES (' . $idField . ', ' . (int) $idLang . ', \'' . pSQL(mb_substr((string) ($words['label'] ?? ''), 0, 128)) . '\', \''
                    . pSQL(mb_substr((string) ($words['help'] ?? ''), 0, 255)) . '\', \'' . pSQL((string) ($words['choices'] ?? '')) . '\')
                 ON DUPLICATE KEY UPDATE `label` = VALUES(`label`), `help` = VALUES(`help`), `choices` = VALUES(`choices`)'
            );
        }

        return $idField;
    }

    public function fieldHasAnswers(int $idField): bool
    {
        return (int) $this->db->getValue(
            'SELECT COUNT(*) FROM `' . _DB_PREFIX_ . self::TABLE_VALUE . '` WHERE `id_ts_badge_field` = ' . (int) $idField
        ) > 0;
    }

    public function deactivateField(int $idField): bool
    {
        return (bool) $this->db->update(self::TABLE_FIELD,
            ['active' => 0, 'updated_at' => date('Y-m-d H:i:s')], '`id_ts_badge_field` = ' . (int) $idField);
    }

    public function deleteField(int $idField): bool
    {
        return $this->db->delete(self::TABLE_FIELD_LANG, '`id_ts_badge_field` = ' . (int) $idField)
            && $this->db->delete(self::TABLE_FIELD, '`id_ts_badge_field` = ' . (int) $idField);
    }

    /**
     * The badges a partner may ask for: active, marked requestable, with
     * their name in this language. Whether a holder of THIS type may carry
     * each is the caller's to check against the scope.
     *
     * @return array<int, array<string, mixed>>
     */
    public function requestableBadges(int $idLang): array
    {
        $rows = $this->db->executeS(
            'SELECT b.`id_ts_badge`, b.`code`, b.`entity_scope`, b.`semantics`, b.`display_tone`, b.`position`,
                    IFNULL(bl.`name`, b.`code`) AS `name`, IFNULL(bl.`short_description`, \'\') AS `short_description`
               FROM `' . _DB_PREFIX_ . BadgeRepository::TABLE . '` b
               LEFT JOIN `' . _DB_PREFIX_ . BadgeRepository::TABLE_LANG . '` bl
                      ON bl.`id_ts_badge` = b.`id_ts_badge` AND bl.`id_lang` = ' . (int) $idLang . '
              WHERE b.`active` = 1 AND b.`requestable` = 1
              ORDER BY b.`position`, b.`id_ts_badge`'
        );

        return is_array($rows) ? $rows : [];
    }

    /* ── the requests ─────────────────────────────────────────────────── */

    /** @param array<string, mixed> $row */
    public function createRequest(array $row): int
    {
        $now = date('Y-m-d H:i:s');
        $values = [
            'id_ts_badge' => (int) $row['id_ts_badge'],
            'entity_type' => pSQL((string) $row['entity_type']),
            'entity_id' => (int) $row['entity_id'],
            'status' => BadgeRequestStatus::PENDING,
            'evidence_reference' => pSQL((string) $row['evidence_reference']),
            'issuer' => pSQL((string) $row['issuer']),
            'holder_note' => pSQL((string) $row['holder_note']),
            'submitted_by_customer' => (int) $row['submitted_by_customer'],
            'created_at' => $now,
            'updated_at' => $now,
        ];

        /* Omitted, not null: the column's own default is NULL (see
           BadgeRepository::approve for the zero-date trap). */
        if ((string) ($row['expires_on'] ?? '') !== '') {
            $values['expires_on'] = pSQL((string) $row['expires_on']);
        }

        /* A second waiting request for the same badge and holder breaks the
           unique key and is refused here, whatever the caller checked. */
        try {
            $ok = $this->db->insert(self::TABLE_REQUEST, $values);
        } catch (\Throwable $e) {
            return 0;
        }

        return $ok ? (int) $this->db->Insert_ID() : 0;
    }

    /** @param array<string, mixed> $row */
    public function addValue(int $idRequest, int $idField, array $row): bool
    {
        return (bool) $this->db->insert(self::TABLE_VALUE, [
            'id_ts_badge_request' => $idRequest,
            'id_ts_badge_field' => $idField,
            'value' => pSQL((string) ($row['value'] ?? '')),
            'file_stored_name' => pSQL((string) ($row['file_stored_name'] ?? '')),
            'file_original_name' => pSQL(mb_substr((string) ($row['file_original_name'] ?? ''), 0, 160)),
            'file_mime_type' => pSQL((string) ($row['file_mime_type'] ?? '')),
            'file_size_bytes' => (int) ($row['file_size_bytes'] ?? 0),
            'file_sha256' => pSQL((string) ($row['file_sha256'] ?? '')),
        ]);
    }

    /** @return array<string, mixed>|null */
    public function request(int $idRequest): ?array
    {
        if ($idRequest < 1) {
            return null;
        }

        $row = $this->db->getRow(
            'SELECT * FROM `' . _DB_PREFIX_ . self::TABLE_REQUEST . '` WHERE `id_ts_badge_request` = ' . $idRequest
        );

        return is_array($row) && $row !== [] ? $row : null;
    }

    public function hasPending(int $idBadge, string $entityType, int $entityId): bool
    {
        return (int) $this->db->getValue(
            'SELECT COUNT(*) FROM `' . _DB_PREFIX_ . self::TABLE_REQUEST . '`
              WHERE `id_ts_badge` = ' . (int) $idBadge . ' AND `entity_type` = \'' . pSQL($entityType) . '\'
                AND `entity_id` = ' . (int) $entityId . ' AND `status` = \'' . BadgeRequestStatus::PENDING . '\''
        ) > 0;
    }

    /**
     * Requests with the badge's name. Narrowed by holder, or by status, or both.
     *
     * @param string[] $statuses
     *
     * @return array<int, array<string, mixed>>
     */
    public function requests(int $idLang, string $entityType = '', int $entityId = 0, array $statuses = [], int $limit = 100): array
    {
        $where = ['1'];

        if ($entityType !== '') {
            $where[] = 'r.`entity_type` = \'' . pSQL($entityType) . '\'';
        }

        if ($entityId > 0) {
            $where[] = 'r.`entity_id` = ' . $entityId;
        }

        if ($statuses !== []) {
            $where[] = 'r.`status` IN (' . implode(',', array_map(static function (string $s): string {
                return '\'' . pSQL($s) . '\'';
            }, $statuses)) . ')';
        }

        $rows = $this->db->executeS(
            'SELECT r.*, b.`semantics`, b.`code`, IFNULL(bl.`name`, b.`code`) AS `badge_name`
               FROM `' . _DB_PREFIX_ . self::TABLE_REQUEST . '` r
               JOIN `' . _DB_PREFIX_ . BadgeRepository::TABLE . '` b ON b.`id_ts_badge` = r.`id_ts_badge`
               LEFT JOIN `' . _DB_PREFIX_ . BadgeRepository::TABLE_LANG . '` bl
                      ON bl.`id_ts_badge` = b.`id_ts_badge` AND bl.`id_lang` = ' . (int) $idLang . '
              WHERE ' . implode(' AND ', $where) . '
              ORDER BY r.`status` = \'' . BadgeRequestStatus::PENDING . '\' DESC, r.`created_at` DESC, r.`id_ts_badge_request` DESC
              LIMIT ' . max(1, $limit)
        );

        return is_array($rows) ? $rows : [];
    }

    /**
     * What each request answered, with each field's question in this language.
     *
     * @param int[] $requestIds
     *
     * @return array<int, array<int, array<string, mixed>>> request => answers, in the form's order
     */
    public function valuesOf(array $requestIds, int $idLang): array
    {
        $ids = array_values(array_filter(array_map('intval', $requestIds)));

        if ($ids === []) {
            return [];
        }

        $rows = $this->db->executeS(
            'SELECT v.*, f.`field_type`, f.`position`, IFNULL(fl.`label`, \'\') AS `label`, fl.`choices` AS `choices_text`
               FROM `' . _DB_PREFIX_ . self::TABLE_VALUE . '` v
               JOIN `' . _DB_PREFIX_ . self::TABLE_FIELD . '` f ON f.`id_ts_badge_field` = v.`id_ts_badge_field`
               LEFT JOIN `' . _DB_PREFIX_ . self::TABLE_FIELD_LANG . '` fl
                      ON fl.`id_ts_badge_field` = f.`id_ts_badge_field` AND fl.`id_lang` = ' . (int) $idLang . '
              WHERE v.`id_ts_badge_request` IN (' . implode(',', $ids) . ')
              ORDER BY v.`id_ts_badge_request`, f.`position`, f.`id_ts_badge_field`'
        );

        $out = [];

        foreach (is_array($rows) ? $rows : [] as $row) {
            $out[(int) $row['id_ts_badge_request']][] = $row;
        }

        return $out;
    }

    /** @return array<string, mixed>|null */
    public function value(int $idRequest, int $idField): ?array
    {
        $row = $this->db->getRow(
            'SELECT * FROM `' . _DB_PREFIX_ . self::TABLE_VALUE . '`
              WHERE `id_ts_badge_request` = ' . (int) $idRequest . ' AND `id_ts_badge_field` = ' . (int) $idField
        );

        return is_array($row) && $row !== [] ? $row : null;
    }

    /**
     * Close a WAITING request. The status guard is in the WHERE: two
     * employees deciding at once, or a partner withdrawing while one
     * decides, leaves exactly one of them true.
     */
    public function close(int $idRequest, string $status, int $employee, string $note, ?int $idAssignment = null, ?int $idAttestation = null): bool
    {
        $now = date('Y-m-d H:i:s');
        $values = [
            'status' => pSQL($status),
            'decision_note' => pSQL(mb_substr($note, 0, 255)),
            'updated_at' => $now,
        ];

        if ($employee > 0) {
            $values['decided_by_employee'] = $employee;
            $values['decided_at'] = $now;
        }

        if ($idAssignment !== null && $idAssignment > 0) {
            $values['id_ts_badge_assignment'] = $idAssignment;
        }

        if ($idAttestation !== null && $idAttestation > 0) {
            $values['id_ts_badge_attestation'] = $idAttestation;
        }

        $this->db->update(self::TABLE_REQUEST, $values,
            '`id_ts_badge_request` = ' . (int) $idRequest . ' AND `status` = \'' . BadgeRequestStatus::PENDING . '\'');

        return (int) $this->db->Affected_Rows() === 1;
    }

    /* ── where the files are kept ─────────────────────────────────────── */

    /** Under var/, which the web server refuses (var/.htaccess: Require all denied). */
    public static function storageDirectory(): string
    {
        return rtrim(_PS_ROOT_DIR_, '/') . '/var/twiza-badge-files';
    }

    /** The stored name is random and carries only the extension. */
    public static function pathOf(string $storedName): string
    {
        return self::storageDirectory() . '/' . basename($storedName);
    }
}
