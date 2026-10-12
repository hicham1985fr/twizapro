<?php
/**
 * TWIZA Badges — what a badge points at, and whether it still exists.
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  AN ASSIGNMENT IS A LINK TABLE WITH NO FOREIGN KEY, AND THAT IS ON     │
 * │  PURPOSE.                                                             │
 * │                                                                       │
 * │  It points at `product` and `category`, which are PrestaShop's, and   │
 * │  at `ts_cooperative`, which is ours. A real foreign key onto           │
 * │  PrestaShop's tables would make deleting a product depend on a module │
 * │  — and a module that can block a catalogue deletion is a module       │
 * │  somebody uninstalls. So the link is loose, and these checks are what │
 * │  make it accountable.                                                 │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * WHY AN ORPHAN IS A WARNING AND NOT AN ERROR
 *
 * Deleting a product is a normal thing to do, and the row it leaves behind
 * harms nobody today: every read starts from a thing that exists, so an
 * assignment pointing at a gap renders nowhere. It is a WARNING because it is
 * litter, not damage.
 *
 * It is not zero, either. PrestaShop does not reuse an id in normal
 * operation — but a restore from a dump, or an import that sets ids, can put
 * a DIFFERENT product at 1253. TWIZA would then be saying « صناعة يدوية »
 * about something nobody looked at, and saying it in its own name. A list of
 * orphans is how that is found before it happens rather than after.
 *
 * WHAT IS AN ERROR
 *
 * Four things that the services make impossible, so their presence means a
 * service was bypassed — by a migration, by an import, or by hand:
 *
 *   · an attestation whose assignment is gone — `remove()` refuses exactly
 *     this, so the record of who verified what has lost its subject;
 *   · an attestation on a DESCRIPTIVE badge — nobody verifies a description,
 *     and a verification record for one cannot be told apart later from a
 *     real one;
 *   · an assignment on a kind of thing the badge's own scope excludes;
 *   · two live attestations on one assignment, which a generated column and
 *     a unique index make impossible — so counting it is how this module
 *     finds out that the index is gone.
 *
 * NOTHING HERE WRITES. It counts and it names.
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Badges\Infrastructure;

use Twiza\Badges\Domain\BadgeEntityType;
use Twiza\Badges\Domain\BadgeExpiry;
use Twiza\Badges\Domain\BadgeScope;
use Twiza\Badges\Domain\BadgeSemantics;

final class BadgeIntegrityRepository
{
    private const SEVERITY_ERROR = 'error';
    private const SEVERITY_WARNING = 'warning';

    /** Where somebody goes to fix any of this. */
    private const TARGET = 'AdminTwizaBadges';

    /**
     * One orphan check per kind of thing, named in full.
     *
     * Assembled from a prefix at first — `'badge_assignment_orphan_' . $type`
     * — which reads fine and is ungreppable: the key that appears on the
     * diagnostics screen then exists in no file, and topic 896 caught it by
     * finding a « key » that was really half of one.
     *
     * The list is still driven by `BadgeEntityType`, and a kind with no key
     * here produces a check saying so rather than silently going unwatched.
     */
    private const ORPHAN_KEYS = [
        BadgeEntityType::PRODUCT => 'badge_assignment_orphan_product',
        BadgeEntityType::COOPERATIVE => 'badge_assignment_orphan_cooperative',
        BadgeEntityType::CATEGORY => 'badge_assignment_orphan_category',
    ];

    /** @var \Db */
    private $db;

    public function __construct(?\Db $db = null)
    {
        $this->db = $db ?? \Db::getInstance();
    }

    /** @return array<int, array<string, mixed>> */
    public function runAll(): array
    {
        /* Before schema 39 there is nothing to check, and a check that
           errored on a missing table would fire on every shop that has not
           upgraded yet. */
        if (!$this->tableExists(BadgeRepository::TABLE)
            || !$this->tableExists(BadgeRepository::TABLE_ASSIGNMENT)) {
            return [];
        }

        $checks = [];

        foreach (BadgeEntityType::all() as $type) {
            $checks[] = $this->orphanFor($type);
        }

        $checks[] = $this->unknownEntityType();
        $checks[] = $this->assignmentOutsideScope();
        $checks[] = $this->badgeWithNoNameAtAll();
        $checks[] = $this->orphanTranslations();
        $checks[] = $this->orphanAttestations();
        $checks[] = $this->attestationOnDescriptiveBadge();
        $checks[] = $this->twoLiveAttestations();
        $checks[] = $this->attestationsEnding();
        $checks[] = $this->institutionalNotClaim();
        $checks[] = $this->institutionalWithoutInstitution();

        return $checks;
    }

    /**
     * A badge on something that is no longer in the catalogue.
     *
     * One check per kind rather than one for all three, because the answer
     * « 4 orphans » sends somebody looking in three tables, and « 4 orphan
     * PRODUCT assignments » sends them to one.
     *
     * @return array<string, mixed>
     */
    private function orphanFor(string $entityType): array
    {
        $checkKey = self::ORPHAN_KEYS[$entityType] ?? '';

        if ($checkKey === '') {
            /* A kind of thing this module can badge and nobody wrote a check
               for. Louder than an orphan, because it means orphans of that
               kind are not being counted at all. */
            return $this->result('badge_orphan_check_missing', self::SEVERITY_ERROR,
                1, $entityType);
        }

        $table = HolderTables::tableFor($entityType);
        $key = HolderTables::keyFor($entityType);

        if ($table === '' || $key === '' || !$this->tableExists($table)) {
            return $this->result($checkKey, self::SEVERITY_WARNING, 0, '');
        }

        return $this->count($checkKey, self::SEVERITY_WARNING,
            'FROM `' . _DB_PREFIX_ . BadgeRepository::TABLE_ASSIGNMENT . '` a
             LEFT JOIN `' . _DB_PREFIX_ . bqSQL($table) . '` e
                    ON e.`' . bqSQL($key) . '` = a.`entity_id`
              WHERE a.`entity_type` = \'' . pSQL($entityType) . '\'
                AND e.`' . bqSQL($key) . '` IS NULL',
            'a.`id_ts_badge_assignment`');
    }

    /**
     * An assignment naming a kind of thing this module does not define.
     *
     * The list is closed in `BadgeEntityType` and the service refuses
     * anything else, so a row here came from somewhere that is not the
     * service — and it would be invisible on every screen, because every
     * screen iterates the closed list.
     *
     * @return array<string, mixed>
     */
    private function unknownEntityType(): array
    {
        $known = [];

        foreach (BadgeEntityType::all() as $type) {
            $known[] = '\'' . pSQL($type) . '\'';
        }

        return $this->count('badge_assignment_unknown_entity_type', self::SEVERITY_ERROR,
            'FROM `' . _DB_PREFIX_ . BadgeRepository::TABLE_ASSIGNMENT . '` a
              WHERE a.`entity_type` NOT IN (' . implode(',', $known) . ')',
            'a.`id_ts_badge_assignment`');
    }

    /**
     * A badge sitting on a kind of thing its own scope excludes.
     *
     * `BadgeAssignmentService` refuses it at the door and
     * `BadgeCatalogueService` refuses narrowing a scope that assignments
     * rely on — so this counts the case where one of those two was gone
     * round. The scope is a bit set, and the bit is asked for in SQL the
     * same way `BadgeScope::admits()` asks for it in PHP.
     *
     * @return array<string, mixed>
     */
    private function assignmentOutsideScope(): array
    {
        $cases = [];

        foreach (BadgeScope::bits() as $type => $bit) {
            $cases[] = 'WHEN a.`entity_type` = \'' . pSQL((string) $type) . '\' THEN ' . (int) $bit;
        }

        return $this->count('badge_assignment_outside_scope', self::SEVERITY_ERROR,
            'FROM `' . _DB_PREFIX_ . BadgeRepository::TABLE_ASSIGNMENT . '` a
             JOIN `' . _DB_PREFIX_ . BadgeRepository::TABLE . '` b
                  ON b.`id_ts_badge` = a.`id_ts_badge`
              WHERE (b.`entity_scope` & (CASE ' . implode(' ', $cases) . ' ELSE 0 END)) = 0',
            'a.`id_ts_badge_assignment`');
    }

    /**
     * An active badge nobody has named in any language.
     *
     * It renders on no page in any language, and it is not obvious from any
     * one page WHY — each one simply has nothing to show. A badge with a
     * name missing in one language is the admin screen's business; a badge
     * with no name at all is this check's.
     *
     * @return array<string, mixed>
     */
    private function badgeWithNoNameAtAll(): array
    {
        if (!$this->tableExists(BadgeRepository::TABLE_LANG)) {
            return $this->result('badge_active_without_any_name', self::SEVERITY_WARNING, 0, '');
        }

        return $this->count('badge_active_without_any_name', self::SEVERITY_WARNING,
            'FROM `' . _DB_PREFIX_ . BadgeRepository::TABLE . '` b
              WHERE b.`active` = 1
                AND NOT EXISTS (
                    SELECT 1 FROM `' . _DB_PREFIX_ . BadgeRepository::TABLE_LANG . '` l
                     WHERE l.`id_ts_badge` = b.`id_ts_badge`)',
            'b.`code`');
    }

    /**
     * Words belonging to a badge that is gone.
     *
     * `delete()` removes them together. A raw DELETE on the catalogue does
     * not, and the rows then sit invisible forever.
     *
     * @return array<string, mixed>
     */
    private function orphanTranslations(): array
    {
        if (!$this->tableExists(BadgeRepository::TABLE_LANG)) {
            return $this->result('badge_translation_orphan', self::SEVERITY_WARNING, 0, '');
        }

        return $this->count('badge_translation_orphan', self::SEVERITY_WARNING,
            'FROM `' . _DB_PREFIX_ . BadgeRepository::TABLE_LANG . '` l
             LEFT JOIN `' . _DB_PREFIX_ . BadgeRepository::TABLE . '` b
                    ON b.`id_ts_badge` = l.`id_ts_badge`
              WHERE b.`id_ts_badge` IS NULL',
            'l.`id_ts_badge`');
    }

    /**
     * A verification whose subject is gone.
     *
     * `BadgeAssignmentService::remove()` refuses to delete an assignment
     * that has ever been attested, precisely so that « who verified this,
     * and who withdrew it » survives. A row here means that refusal was
     * bypassed and an audit trail is now pointing at nothing.
     *
     * @return array<string, mixed>
     */
    private function orphanAttestations(): array
    {
        if (!$this->tableExists(BadgeRepository::TABLE_ATTESTATION)) {
            return $this->result('badge_attestation_orphan', self::SEVERITY_ERROR, 0, '');
        }

        return $this->count('badge_attestation_orphan', self::SEVERITY_ERROR,
            'FROM `' . _DB_PREFIX_ . BadgeRepository::TABLE_ATTESTATION . '` t
             LEFT JOIN `' . _DB_PREFIX_ . BadgeRepository::TABLE_ASSIGNMENT . '` a
                    ON a.`id_ts_badge_assignment` = t.`id_ts_badge_assignment`
              WHERE a.`id_ts_badge_assignment` IS NULL',
            't.`id_ts_badge_attestation`');
    }

    /**
     * Somebody verified a description.
     *
     * The service refuses it — there is nothing to verify about « صناعة
     * يدوية » — and the catalogue refuses turning a carried CLAIM into a
     * description for the same reason. A row here means one of those two
     * was bypassed, and the table now holds a verification record that
     * nobody can tell apart from a real one.
     *
     * @return array<string, mixed>
     */
    private function attestationOnDescriptiveBadge(): array
    {
        if (!$this->tableExists(BadgeRepository::TABLE_ATTESTATION)) {
            return $this->result('badge_attestation_on_description', self::SEVERITY_ERROR, 0, '');
        }

        return $this->count('badge_attestation_on_description', self::SEVERITY_ERROR,
            'FROM `' . _DB_PREFIX_ . BadgeRepository::TABLE_ATTESTATION . '` t
             JOIN `' . _DB_PREFIX_ . BadgeRepository::TABLE_ASSIGNMENT . '` a
                  ON a.`id_ts_badge_assignment` = t.`id_ts_badge_assignment`
             JOIN `' . _DB_PREFIX_ . BadgeRepository::TABLE . '` b
                  ON b.`id_ts_badge` = a.`id_ts_badge`
              WHERE b.`semantics` = \'' . pSQL(BadgeSemantics::DESCRIPTIVE) . '\'',
            't.`id_ts_badge_attestation`');
    }

    /**
     * Two live verifications on one assignment.
     *
     * A generated column and a unique index make this impossible, which is
     * exactly why it is counted: a check that can only fire when an index
     * has been dropped is how this module would find out that it was.
     *
     * @return array<string, mixed>
     */
    /**
     * ADR-327 §2 — live verifications whose certificate ends within
     * BadgeExpiry::WARNING_DAYS, or has ended. A WARNING: nothing is broken,
     * but a badge — and every effect it carries — is about to lapse, or has.
     *
     * @return array<string, mixed>
     */
    private function attestationsEnding(): array
    {
        if (!$this->tableExists(BadgeRepository::TABLE_ATTESTATION)) {
            return $this->result('badge_attestation_ending', self::SEVERITY_WARNING, 0, '');
        }

        return $this->count('badge_attestation_ending', self::SEVERITY_WARNING,
            'FROM `' . _DB_PREFIX_ . BadgeRepository::TABLE_ATTESTATION . '` t
              WHERE t.`live_assignment_key` IS NOT NULL
                AND t.`expires_at` IS NOT NULL
                AND t.`expires_at` <= \'' . pSQL(BadgeExpiry::warnFrom(date('Y-m-d H:i:s'))) . '\'',
            't.`id_ts_badge_assignment`');
    }

    private function twoLiveAttestations(): array
    {
        if (!$this->tableExists(BadgeRepository::TABLE_ATTESTATION)) {
            return $this->result('badge_live_attestation_duplicated', self::SEVERITY_ERROR, 0, '');
        }

        return $this->count('badge_live_attestation_duplicated', self::SEVERITY_ERROR,
            'FROM (SELECT `id_ts_badge_assignment`
                     FROM `' . _DB_PREFIX_ . BadgeRepository::TABLE_ATTESTATION . '`
                    WHERE `withdrawn_at` IS NULL
                    GROUP BY `id_ts_badge_assignment`
                   HAVING COUNT(*) > 1) d',
            'd.`id_ts_badge_assignment`');
    }

    /* ── plumbing ─────────────────────────────────────────────────────── */

    /** @return array<string, mixed> */
    private function count(string $key, string $severity, string $from, string $idExpression): array
    {
        $rows = (array) $this->db->executeS(
            'SELECT ' . $idExpression . ' AS `id` ' . $from . ' LIMIT 25');

        return $this->result($key, $severity, count($rows),
            implode(', ', array_map('strval', array_column($rows, 'id'))));
    }

    /** @return array<string, mixed> */
    private function result(string $key, string $severity, int $count, string $sample): array
    {
        /* The severity passes through unchanged. `DiagnosticsService`
           already turns a count of zero into « ok » for every check in the
           module; deciding it here too would be a second rule that could
           disagree with the first. */
        return [
            'key' => $key,
            'severity' => $severity,
            'count' => $count,
            'sample' => $sample,
            'target' => self::TARGET,
        ];
    }

    /**
     * 2026-10-12 — a badge issued by an institution hangs as a medal on the
     * product's photo, and only once TWIZA has verified it. A DESCRIPTIVE
     * one marked institutional would publish an institution's word nobody
     * checked: `refuse()` makes that impossible, so finding one means the
     * catalogue was written around the service. An ERROR.
     *
     * @return array<string, mixed>
     */
    private function institutionalNotClaim(): array
    {
        if (!$this->columnExists(BadgeRepository::TABLE, 'institutional')) {
            return $this->result('badge_institutional_not_claim', self::SEVERITY_ERROR, 0, '');
        }

        return $this->count('badge_institutional_not_claim', self::SEVERITY_ERROR,
            'FROM `' . _DB_PREFIX_ . BadgeRepository::TABLE . '` b
              WHERE b.`institutional` = 1
                AND b.`semantics` <> \'' . pSQL(BadgeSemantics::CLAIM) . '\'',
            'b.`code`');
    }

    /**
     * An institutional badge named in a language but with no institution in
     * it: its medal would show a symbol and no name on that page. A WARNING —
     * the badge still reads by its own name beside the photo.
     *
     * @return array<string, mixed>
     */
    private function institutionalWithoutInstitution(): array
    {
        if (!$this->columnExists(BadgeRepository::TABLE, 'institutional')
            || !$this->columnExists(BadgeRepository::TABLE_LANG, 'institution')) {
            return $this->result('badge_institutional_without_institution', self::SEVERITY_WARNING, 0, '');
        }

        return $this->count('badge_institutional_without_institution', self::SEVERITY_WARNING,
            'FROM `' . _DB_PREFIX_ . BadgeRepository::TABLE . '` b
             JOIN `' . _DB_PREFIX_ . BadgeRepository::TABLE_LANG . '` l
                  ON l.`id_ts_badge` = b.`id_ts_badge`
              WHERE b.`institutional` = 1 AND l.`institution` = \'\'',
            'CONCAT(b.`code`, \':\', l.`id_lang`)');
    }

    private function columnExists(string $table, string $column): bool
    {
        if (!$this->tableExists($table)) {
            return false;
        }

        $found = $this->db->executeS('SHOW COLUMNS FROM `' . bqSQL(_DB_PREFIX_ . $table) . '` LIKE \'' . pSQL($column) . '\'');

        return is_array($found) && $found !== [];
    }

    private function tableExists(string $table): bool
    {
        $found = $this->db->executeS(
            'SHOW TABLES LIKE \'' . pSQL(_DB_PREFIX_ . $table) . '\'');

        return is_array($found) && $found !== [];
    }
}
