<?php
/**
 * TWIZA Badges — reading and writing badges, what carries them, and the
 * attestation a claim needs.
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  THE QUERIES NARROW. THEY NEVER DECIDE.                                │
 * │                                                                        │
 * │  Not one statement in this file names `descriptive` or `claim`, and a  │
 * │  test reads the file to check it. A WHERE clause that knew the         │
 * │  publishing rule would be a fifth copy of it — one per surface — and   │
 * │  the copies would drift on the first change. So a read returns the     │
 * │  badge, its words and its newest attestation, and                      │
 * │  `BadgePublication::status()` says what happens to it.                 │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * ONE QUERY FOR A LIST OF THINGS, NOT ONE PER THING. A category page renders
 * a dozen products; `forEntities()` fetches all their badges in a single
 * statement, because the shape that is easy to write here is the shape that
 * puts twelve queries in a loop.
 *
 * AN UNTRANSLATED BADGE HAS NO ROW, NOT AN EMPTY STRING — so a display read
 * joins its words INNER and simply does not return a badge nobody has named
 * in the language being read. The admin list joins LEFT, because the employee
 * who has to fix that is the one person who must be able to see it.
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Badges\Infrastructure;

use Twiza\Badges\Domain\BadgeEntityType;
use Twiza\Badges\Extension\Providers;

final class BadgeRepository
{
    public const TABLE = 'ts_badge';
    public const TABLE_LANG = 'ts_badge_lang';
    public const TABLE_ASSIGNMENT = 'ts_badge_assignment';
    public const TABLE_ATTESTATION = 'ts_badge_attestation';

    /** @var \Db */
    private $db;

    public function __construct(?\Db $db = null)
    {
        $this->db = $db ?? \Db::getInstance();
    }

    /* ── the catalogue ────────────────────────────────────────────────── */

    /** @return array<string, mixed>|null */
    public function byId(int $id): ?array
    {
        if ($id < 1) {
            return null;
        }

        $row = $this->db->getRow(
            'SELECT * FROM `' . _DB_PREFIX_ . self::TABLE . '`
              WHERE `id_ts_badge` = ' . $id
        );

        return is_array($row) && $row !== [] ? $row : null;
    }

    /** @return array<string, mixed>|null */
    public function byCode(string $code): ?array
    {
        if ($code === '') {
            return null;
        }

        $row = $this->db->getRow(
            'SELECT * FROM `' . _DB_PREFIX_ . self::TABLE . '`
              WHERE `code` = \'' . pSQL($code) . '\''
        );

        return is_array($row) && $row !== [] ? $row : null;
    }

    /**
     * The whole catalogue for an employee, named in one language, with how
     * many things carry each badge.
     *
     * LEFT JOIN on the words: a badge nobody has translated yet is exactly
     * the row this screen exists to surface.
     *
     * @return array<int, array<string, mixed>>
     */
    public function catalogue(int $idLang): array
    {
        $rows = $this->db->executeS(
            'SELECT b.*, l.`name`, l.`short_description`, l.`institution`,
                    (SELECT COUNT(*) FROM `' . _DB_PREFIX_ . self::TABLE_ASSIGNMENT . '` a
                      WHERE a.`id_ts_badge` = b.`id_ts_badge`) AS `assignment_count`
               FROM `' . _DB_PREFIX_ . self::TABLE . '` b
               LEFT JOIN `' . _DB_PREFIX_ . self::TABLE_LANG . '` l
                      ON l.`id_ts_badge` = b.`id_ts_badge` AND l.`id_lang` = ' . (int) $idLang . '
              ORDER BY b.`position` ASC, b.`code` ASC'
        );

        return is_array($rows) ? $rows : [];
    }

    /** @return array<int, array<string, string>> keyed by id_lang */
    public function translationsFor(int $id): array
    {
        if ($id < 1) {
            return [];
        }

        $rows = $this->db->executeS(
            'SELECT `id_lang`, `name`, `short_description`, `institution`
               FROM `' . _DB_PREFIX_ . self::TABLE_LANG . '`
              WHERE `id_ts_badge` = ' . $id
        );

        $out = [];

        foreach (is_array($rows) ? $rows : [] as $row) {
            $out[(int) $row['id_lang']] = [
                'name' => (string) $row['name'],
                'short_description' => (string) $row['short_description'],
                'institution' => (string) ($row['institution'] ?? ''),
            ];
        }

        return $out;
    }

    /** @param array<string, mixed> $fields */
    public function create(array $fields, int $employee): int
    {
        $now = date('Y-m-d H:i:s');

        $ok = $this->db->insert(self::TABLE, [
            'code' => pSQL((string) $fields['code']),
            'entity_scope' => (int) $fields['entity_scope'],
            'semantics' => pSQL((string) $fields['semantics']),
            'display_tone' => pSQL((string) $fields['display_tone']),
            'display_icon' => pSQL((string) ($fields['display_icon'] ?? '')),
            'position' => (int) ($fields['position'] ?? 0),
            'active' => !empty($fields['active']) ? 1 : 0,
            'gates_suppliers' => !empty($fields['gates_suppliers']) ? 1 : 0,
            'allocation_preference' => !empty($fields['allocation_preference']) ? 1 : 0,
            'preference_category' => max(0, (int) ($fields['preference_category'] ?? 0)),
            'requestable' => !empty($fields['requestable']) ? 1 : 0,
            'institutional' => !empty($fields['institutional']) ? 1 : 0,
            'created_by_employee' => $employee > 0 ? $employee : null,
            'updated_by_employee' => $employee > 0 ? $employee : null,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        return $ok ? (int) $this->db->Insert_ID() : 0;
    }

    /** @param array<string, mixed> $fields */
    public function update(int $id, array $fields, int $employee): bool
    {
        if ($id < 1) {
            return false;
        }

        $values = ['updated_at' => date('Y-m-d H:i:s')];

        if ($employee > 0) {
            $values['updated_by_employee'] = $employee;
        }

        foreach (['entity_scope', 'position'] as $key) {
            if (array_key_exists($key, $fields)) {
                $values[$key] = (int) $fields[$key];
            }
        }

        foreach (['code', 'semantics', 'display_tone', 'display_icon'] as $key) {
            if (array_key_exists($key, $fields)) {
                $values[$key] = pSQL((string) $fields[$key]);
            }
        }

        if (array_key_exists('active', $fields)) {
            $values['active'] = !empty($fields['active']) ? 1 : 0;
        }

        if (array_key_exists('gates_suppliers', $fields)) {
            $values['gates_suppliers'] = !empty($fields['gates_suppliers']) ? 1 : 0;
        }

        if (array_key_exists('allocation_preference', $fields)) {
            $values['allocation_preference'] = !empty($fields['allocation_preference']) ? 1 : 0;
        }

        if (array_key_exists('preference_category', $fields)) {
            $values['preference_category'] = max(0, (int) $fields['preference_category']);
        }

        if (array_key_exists('requestable', $fields)) {
            $values['requestable'] = !empty($fields['requestable']) ? 1 : 0;
        }

        if (array_key_exists('institutional', $fields)) {
            $values['institutional'] = !empty($fields['institutional']) ? 1 : 0;
        }

        return (bool) $this->db->update(self::TABLE, $values, '`id_ts_badge` = ' . $id);
    }

    /**
     * @param array<int, array<string, string>> $translations keyed by id_lang
     */
    public function saveTranslations(int $id, array $translations): void
    {
        /* Only the languages given are rewritten: a hidden language the form
           never drew keeps its row (FormLanguages). */
        $scope = \Twiza\Badges\Infrastructure\FormLanguages::scopeCondition($translations);

        if ($id < 1 || $scope === '') {
            return;
        }

        $this->db->delete(self::TABLE_LANG, '`id_ts_badge` = ' . $id . ' AND ' . $scope);

        foreach ($translations as $idLang => $values) {
            $name = trim((string) ($values['name'] ?? ''));

            /* No name, no row. A blank `name` would render as an empty pill
               a customer cannot read and a screen reader announces as
               nothing at all. */
            if ($name === '') {
                continue;
            }

            $this->db->insert(self::TABLE_LANG, [
                'id_ts_badge' => (int) $id,
                'id_lang' => (int) $idLang,
                'name' => pSQL($name),
                'short_description' => pSQL(trim((string) ($values['short_description'] ?? ''))),
                'institution' => pSQL(trim((string) ($values['institution'] ?? ''))),
            ]);
            /* NO THIRD ARGUMENT. `Db::insert()`'s third parameter is
               $null_values, not $use_cache — passing true turns every empty
               string into NULL, and `short_description` is NOT NULL. It was
               copied here from `CooperativeRepository`, whose column IS
               nullable and which converts to null on purpose. The result was
               a fatal on any badge somebody named without describing, which
               is most of them, and no probe that supplied a description
               could ever have met it. */
        }
    }

    public function delete(int $id): bool
    {
        if ($id < 1) {
            return false;
        }

        $this->db->delete(self::TABLE_LANG, '`id_ts_badge` = ' . $id);

        return (bool) $this->db->delete(self::TABLE, '`id_ts_badge` = ' . $id);
    }

    /* ── assignments ──────────────────────────────────────────────────── */

    /** @return array<string, mixed>|null */
    public function assignmentById(int $id): ?array
    {
        if ($id < 1) {
            return null;
        }

        $row = $this->db->getRow(
            'SELECT * FROM `' . _DB_PREFIX_ . self::TABLE_ASSIGNMENT . '`
              WHERE `id_ts_badge_assignment` = ' . $id
        );

        return is_array($row) && $row !== [] ? $row : null;
    }

    /** @return array<string, mixed>|null */
    public function assignmentOf(int $idBadge, string $entityType, int $entityId): ?array
    {
        if ($idBadge < 1 || $entityId < 1 || !BadgeEntityType::isValid($entityType)) {
            return null;
        }

        $row = $this->db->getRow(
            'SELECT * FROM `' . _DB_PREFIX_ . self::TABLE_ASSIGNMENT . '`
              WHERE `id_ts_badge` = ' . $idBadge . '
                AND `entity_type` = \'' . pSQL($entityType) . '\'
                AND `entity_id` = ' . $entityId
        );

        return is_array($row) && $row !== [] ? $row : null;
    }

    public function countAssignments(int $idBadge): int
    {
        if ($idBadge < 1) {
            return 0;
        }

        return (int) $this->db->getValue(
            'SELECT COUNT(*) FROM `' . _DB_PREFIX_ . self::TABLE_ASSIGNMENT . '`
              WHERE `id_ts_badge` = ' . $idBadge
        );
    }

    /**
     * The entity types this badge is currently assigned to.
     *
     * Asked before a scope is narrowed: taking the category bit off a badge
     * that sits on eleven categories would leave eleven rows nothing admits.
     *
     * @return array<int, string>
     */
    public function assignedEntityTypes(int $idBadge): array
    {
        if ($idBadge < 1) {
            return [];
        }

        $rows = $this->db->executeS(
            'SELECT DISTINCT `entity_type`
               FROM `' . _DB_PREFIX_ . self::TABLE_ASSIGNMENT . '`
              WHERE `id_ts_badge` = ' . $idBadge
        );

        $out = [];

        foreach (is_array($rows) ? $rows : [] as $row) {
            $out[] = (string) $row['entity_type'];
        }

        return $out;
    }

    public function assign(
        int $idBadge,
        string $entityType,
        int $entityId,
        string $note,
        int $employee
    ): int {
        $now = date('Y-m-d H:i:s');

        $ok = $this->db->insert(self::TABLE_ASSIGNMENT, [
            'id_ts_badge' => $idBadge,
            'entity_type' => pSQL($entityType),
            'entity_id' => $entityId,
            'note_internal' => pSQL($note),
            'assigned_by_employee' => $employee,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        return $ok ? (int) $this->db->Insert_ID() : 0;
    }

    /**
     * Every assignment on one thing, whatever its badge's state — unlike
     * `forEntity()`, which reads for display.
     *
     * @return int[]
     */
    public function assignmentIdsFor(string $entityType, int $entityId): array
    {
        $rows = $this->db->executeS('SELECT `id_ts_badge_assignment` FROM `' . _DB_PREFIX_ . self::TABLE_ASSIGNMENT . '`
            WHERE `entity_type` = \'' . pSQL($entityType) . '\' AND `entity_id` = ' . (int) $entityId);

        return array_map('intval', array_column(is_array($rows) ? $rows : [], 'id_ts_badge_assignment'));
    }

    public function removeAssignment(int $id): bool
    {
        if ($id < 1) {
            return false;
        }

        return (bool) $this->db->delete(
            self::TABLE_ASSIGNMENT, '`id_ts_badge_assignment` = ' . $id);
    }

    /** Does the thing an assignment points at still exist? */
    public function entityExists(string $entityType, int $entityId): bool
    {
        $table = HolderTables::tableFor($entityType);
        $key = HolderTables::keyFor($entityType);

        if ($table === '' || $key === '' || $entityId < 1) {
            return false;
        }

        return (int) $this->db->getValue(
            'SELECT COUNT(*) FROM `' . _DB_PREFIX_ . bqSQL($table) . '`
              WHERE `' . bqSQL($key) . '` = ' . $entityId
        ) > 0;
    }

    /* ── reading what is on a thing ───────────────────────────────────── */

    /**
     * Everything assigned to one thing, with its words and its newest
     * attestation — decided by `BadgePublication`, never here.
     *
     * @return array<int, array<string, mixed>>
     */
    public function forEntity(string $entityType, int $entityId, int $idLang, bool $requireName = true): array
    {
        return $this->forEntities($entityType, [$entityId], $idLang, $requireName)[$entityId] ?? [];
    }

    /**
     * The same, for many things at once and in one statement.
     *
     * @param array<int, int> $entityIds
     *
     * @return array<int, array<int, array<string, mixed>>> keyed by entity id
     */
    public function forEntities(
        string $entityType,
        array $entityIds,
        int $idLang,
        bool $requireName = true
    ): array {
        $ids = [];

        foreach ($entityIds as $entityId) {
            $entityId = (int) $entityId;

            if ($entityId > 0) {
                $ids[$entityId] = $entityId;
            }
        }

        if ($ids === [] || !BadgeEntityType::isValid($entityType)) {
            return [];
        }

        $join = $requireName ? 'INNER JOIN' : 'LEFT JOIN';

        $rows = $this->db->executeS(
            'SELECT a.`id_ts_badge_assignment`, a.`entity_id`, a.`note_internal`,
                    b.`id_ts_badge`, b.`code`, b.`active`, b.`semantics`,
                    b.`asserts_maker`, b.`institutional`,
                    b.`display_tone`, b.`display_icon`, b.`position`,
                    l.`name`, l.`short_description`, l.`institution`,
                    t.`id_ts_badge_attestation`, t.`basis`, t.`approved_at`,
                    t.`expires_at`, t.`withdrawn_at`
               FROM `' . _DB_PREFIX_ . self::TABLE_ASSIGNMENT . '` a
               INNER JOIN `' . _DB_PREFIX_ . self::TABLE . '` b
                       ON b.`id_ts_badge` = a.`id_ts_badge`
               ' . $join . ' `' . _DB_PREFIX_ . self::TABLE_LANG . '` l
                       ON l.`id_ts_badge` = b.`id_ts_badge` AND l.`id_lang` = ' . (int) $idLang . '
               LEFT JOIN `' . _DB_PREFIX_ . self::TABLE_ATTESTATION . '` t
                       ON t.`id_ts_badge_attestation` = (
                            SELECT MAX(x.`id_ts_badge_attestation`)
                              FROM `' . _DB_PREFIX_ . self::TABLE_ATTESTATION . '` x
                             WHERE x.`id_ts_badge_assignment` = a.`id_ts_badge_assignment`)
              WHERE a.`entity_type` = \'' . pSQL($entityType) . '\'
                AND a.`entity_id` IN (' . implode(',', $ids) . ')
              ORDER BY b.`position` ASC, b.`id_ts_badge` ASC'
        );

        $out = [];

        foreach (is_array($rows) ? $rows : [] as $row) {
            $out[(int) $row['entity_id']][] = $row;
        }

        return $out;
    }

    /**
     * The newest assignments, with everything a screen needs to judge them.
     *
     * @return array<int, array<string, mixed>>
     */
    public function recentAssignments(string $entityType, int $idLang, int $limit = 100): array
    {
        $where = BadgeEntityType::isValid($entityType)
            ? " WHERE a.`entity_type` = '" . pSQL($entityType) . "'"
            : '';

        $rows = $this->db->executeS(
            'SELECT a.`id_ts_badge_assignment`, a.`entity_type`, a.`entity_id`,
                    a.`note_internal`, a.`assigned_by_employee`, a.`created_at`,
                    b.`id_ts_badge`, b.`code`, b.`active`, b.`semantics`,
                    b.`asserts_maker`,
                    b.`display_tone`, b.`display_icon`,
                    l.`name`,
                    t.`id_ts_badge_attestation`, t.`basis`, t.`evidence_reference`,
                    t.`approved_at`, t.`approved_by_employee`, t.`expires_at`,
                    t.`withdrawn_at`, t.`withdrawn_reason`
               FROM `' . _DB_PREFIX_ . self::TABLE_ASSIGNMENT . '` a
               INNER JOIN `' . _DB_PREFIX_ . self::TABLE . '` b
                       ON b.`id_ts_badge` = a.`id_ts_badge`
               LEFT JOIN `' . _DB_PREFIX_ . self::TABLE_LANG . '` l
                      ON l.`id_ts_badge` = b.`id_ts_badge` AND l.`id_lang` = ' . (int) $idLang . '
               LEFT JOIN `' . _DB_PREFIX_ . self::TABLE_ATTESTATION . '` t
                      ON t.`id_ts_badge_attestation` = (
                           SELECT MAX(x.`id_ts_badge_attestation`)
                             FROM `' . _DB_PREFIX_ . self::TABLE_ATTESTATION . '` x
                            WHERE x.`id_ts_badge_assignment` = a.`id_ts_badge_assignment`)'
            . $where
            . ' ORDER BY a.`id_ts_badge_assignment` DESC'
            . ' LIMIT ' . max(1, min(500, $limit))
        );

        return is_array($rows) ? $rows : [];
    }

    /**
     * What these things are CALLED, so a screen never shows « product 1137 ».
     *
     * An id is what the table stores and the worst thing a person can be
     * asked to recognise. Three tables, three name columns, one method — and
     * a missing row simply has no entry, so the caller falls back visibly
     * rather than printing an empty cell.
     *
     * @param array<int, int> $entityIds
     *
     * @return array<int, string> keyed by entity id
     */
    public function labelsFor(string $entityType, array $entityIds, int $idLang): array
    {
        $ids = [];

        foreach ($entityIds as $entityId) {
            $entityId = (int) $entityId;

            if ($entityId > 0) {
                $ids[$entityId] = $entityId;
            }
        }

        if ($ids === [] || !BadgeEntityType::isValid($entityType)) {
            return [];
        }

        $key = HolderTables::keyFor($entityType);
        $list = implode(',', $ids);

        /* A holder this module does not own (a partner) is named by the
           module that owns it (ADR-327). */
        if (BadgeEntityType::tableFor($entityType) === '') {
            return Providers::labels($entityType, array_values($ids), $idLang);
        }

        $table = HolderTables::tableFor($entityType);
        $sql = 'SELECT e.`' . bqSQL($key) . '` AS `id`, l.`name` AS `label`
                  FROM `' . _DB_PREFIX_ . bqSQL($table) . '` e
                  LEFT JOIN `' . _DB_PREFIX_ . bqSQL($table) . '_lang` l
                         ON l.`' . bqSQL($key) . '` = e.`' . bqSQL($key) . '`
                        AND l.`id_lang` = ' . (int) $idLang . '
                 WHERE e.`' . bqSQL($key) . '` IN (' . $list . ')';

        $rows = $this->db->executeS($sql);
        $out = [];

        foreach (is_array($rows) ? $rows : [] as $row) {
            $label = trim((string) $row['label']);

            if ($label !== '') {
                $out[(int) $row['id']] = $label;
            }
        }

        return $out;
    }

    /* ── attestations ─────────────────────────────────────────────────── */

    /**
     * The live one, if there is one.
     *
     * « Live » is the generated column's own definition — not withdrawn —
     * so this asks the index the same question the index enforces.
     *
     * @return array<string, mixed>|null
     */
    public function liveAttestationFor(int $idAssignment): ?array
    {
        if ($idAssignment < 1) {
            return null;
        }

        $row = $this->db->getRow(
            'SELECT * FROM `' . _DB_PREFIX_ . self::TABLE_ATTESTATION . '`
              WHERE `live_assignment_key` = ' . $idAssignment
        );

        return is_array($row) && $row !== [] ? $row : null;
    }

    /**
     * Everything ever attested on this assignment, newest first, withdrawals
     * included — which is the whole point of keeping them.
     *
     * @return array<int, array<string, mixed>>
     */
    public function attestationHistoryFor(int $idAssignment): array
    {
        if ($idAssignment < 1) {
            return [];
        }

        $rows = $this->db->executeS(
            'SELECT * FROM `' . _DB_PREFIX_ . self::TABLE_ATTESTATION . '`
              WHERE `id_ts_badge_assignment` = ' . $idAssignment . '
              ORDER BY `id_ts_badge_attestation` DESC'
        );

        return is_array($rows) ? $rows : [];
    }

    public function countAttestations(int $idAssignment): int
    {
        if ($idAssignment < 1) {
            return 0;
        }

        return (int) $this->db->getValue(
            'SELECT COUNT(*) FROM `' . _DB_PREFIX_ . self::TABLE_ATTESTATION . '`
              WHERE `id_ts_badge_assignment` = ' . $idAssignment
        );
    }

    public function approve(
        int $idAssignment,
        string $basis,
        string $evidenceReference,
        ?string $expiresAt,
        int $employee
    ): int {
        $now = date('Y-m-d H:i:s');

        $values = [
            'id_ts_badge_assignment' => $idAssignment,
            'basis' => pSQL($basis),
            'evidence_reference' => pSQL($evidenceReference),
            'approved_by_employee' => $employee,
            'approved_at' => $now,
            'created_at' => $now,
            'updated_at' => $now,
        ];

        /* OMITTED, NOT NULL. Passing null here writes `0000-00-00 00:00:00`
           into a nullable DATETIME, and a zero date is not « no expiry » —
           it is an expiry in the year zero. `BadgePublication` happens to
           refuse zero dates, which is why nothing broke when this was first
           written that way; relying on that would have made the guard the
           only thing between a verification and expiring on the day it was
           granted. The column's own default is NULL. */
        if ($expiresAt !== null && $expiresAt !== '') {
            $values['expires_at'] = pSQL($expiresAt);
        }

        $ok = $this->db->insert(self::TABLE_ATTESTATION, $values);

        return $ok ? (int) $this->db->Insert_ID() : 0;
    }

    /**
     * Take the approval back.
     *
     * An UPDATE, never a DELETE: « this was verified and then it was not »
     * is the fact somebody will one day need, and deleting the row answers
     * that question with silence.
     */
    public function withdraw(int $idAttestation, string $reason, int $employee): bool
    {
        if ($idAttestation < 1) {
            return false;
        }

        $now = date('Y-m-d H:i:s');

        return (bool) $this->db->update(self::TABLE_ATTESTATION, [
            'withdrawn_at' => $now,
            'withdrawn_by_employee' => $employee,
            'withdrawn_reason' => pSQL($reason),
            'updated_at' => $now,
        ], '`id_ts_badge_attestation` = ' . $idAttestation);
    }
    /**
     * ADR-327 §2 — a certificate renewed: the old verification is withdrawn
     * and the new one written, together or not at all. Two writes, because
     * « verified until March, then renewed until next March » is two facts,
     * and the unique live key allows one live verification at a time.
     *
     * @return int the new attestation's id, 0 when nothing was written
     */
    public function renew(
        int $idOldAttestation,
        string $withdrawReason,
        int $idAssignment,
        string $basis,
        string $evidenceReference,
        string $expiresAt,
        int $employee
    ): int {
        if (!$this->db->execute('START TRANSACTION')) {
            return 0;
        }

        try {
            if (!$this->withdraw($idOldAttestation, $withdrawReason, $employee)) {
                $this->db->execute('ROLLBACK');

                return 0;
            }

            $id = $this->approve($idAssignment, $basis, $evidenceReference, $expiresAt, $employee);

            if ($id < 1) {
                $this->db->execute('ROLLBACK');

                return 0;
            }

            $this->db->execute('COMMIT');

            return $id;
        } catch (\Throwable $e) {
            $this->db->execute('ROLLBACK');

            return 0;
        }
    }

    /**
     * Live verifications whose end date falls before $until — the ones
     * ending soon and the ones already ended — soonest first, with the badge
     * and what carries it.
     *
     * @return array<int, array<string, mixed>>
     */
    public function attestationsEndingBefore(string $until, int $idLang, int $limit = 200): array
    {
        $rows = $this->db->executeS(
            'SELECT t.`id_ts_badge_attestation`, t.`id_ts_badge_assignment`, t.`basis`,
                    t.`evidence_reference`, t.`approved_at`, t.`expires_at`,
                    a.`entity_type`, a.`entity_id`, b.`id_ts_badge`, b.`code`,
                    COALESCE(l.`name`, b.`code`) AS `name`
               FROM `' . _DB_PREFIX_ . self::TABLE_ATTESTATION . '` t
               JOIN `' . _DB_PREFIX_ . self::TABLE_ASSIGNMENT . '` a
                    ON a.`id_ts_badge_assignment` = t.`id_ts_badge_assignment`
               JOIN `' . _DB_PREFIX_ . self::TABLE . '` b ON b.`id_ts_badge` = a.`id_ts_badge`
               LEFT JOIN `' . _DB_PREFIX_ . self::TABLE_LANG . '` l
                    ON l.`id_ts_badge` = b.`id_ts_badge` AND l.`id_lang` = ' . (int) $idLang . '
              WHERE t.`live_assignment_key` IS NOT NULL
                AND t.`expires_at` IS NOT NULL
                AND t.`expires_at` <= \'' . pSQL($until) . '\'
              ORDER BY t.`expires_at` ASC, t.`id_ts_badge_attestation` ASC
              LIMIT ' . max(1, min(500, $limit))
        );

        return is_array($rows) ? $rows : [];
    }
}
