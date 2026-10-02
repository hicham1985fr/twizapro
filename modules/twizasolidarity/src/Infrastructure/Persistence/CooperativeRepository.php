<?php
/**
 * TWIZA Solidarity — cooperative persistence.
 *
 * ALL cooperative SQL lives here. Controllers never write SQL (P2.7).
 *
 * There is no hard delete. `archive()` is the removal operation (ADR-027):
 * a cooperative is a counterparty in a supply relationship, and once P5 attaches
 * stock batches and P12 attaches settlements, deleting one would silently orphan
 * financial history. Fixing that rule now, before there is data to lose, is
 * cheaper than fixing it later.
 *
 * @license Proprietary
 */

namespace Twiza\Solidarity\Infrastructure\Persistence;

use Twiza\Solidarity\Domain\Cooperative\PartnerKind;

use Twiza\Solidarity\Domain\Cooperative\CooperativeStatus;
use Twiza\Solidarity\Domain\Cooperative\ExternalLink;

if (!defined('_PS_VERSION_')) {
    exit;
}

class CooperativeRepository
{
    public const TABLE = 'ts_cooperative';
    public const TABLE_LANG = 'ts_cooperative_lang';

    /** @var \Db */
    private $db;

    public function __construct(?\Db $db = null)
    {
        $this->db = $db ?: \Db::getInstance();
    }

    private function t(string $table): string
    {
        return _DB_PREFIX_ . $table;
    }

    private function now(): string
    {
        return date('Y-m-d H:i:s');
    }

    /**
     * SQL that is true of a pointer into a source that should still hold the
     * row it names, and does not.
     *
     * While cooperativemaker exists, that is a per-row question: the table is
     * present, so a missing row means somebody deleted it.
     *
     * Once the module has been REMOVED the question changes. Every one of
     * these pointers becomes unresolvable at the same instant, and not because
     * anything went wrong — the source was retired deliberately after its 195
     * cooperatives were migrated here. Reporting 195 broken links for a
     * completed migration would bury the one row that might genuinely need
     * attention, so an absent table means nothing is broken: `external_source`
     * and `external_id` stay as the historical record of where each
     * cooperative came from.
     */
    private function brokenLinkExpression(): string
    {
        $legacy = _DB_PREFIX_ . 'cooperative';
        $legacyExists = (bool) $this->db->executeS('SHOW TABLES LIKE \'' . pSQL($legacy) . '\'');

        return $legacyExists
            ? '(c.`external_source` = \'' . pSQL(ExternalLink::SOURCE_COOPERATIVEMAKER) . '\''
                . ' AND c.`external_id` IS NOT NULL'
                . ' AND NOT EXISTS (SELECT 1 FROM `' . $legacy . '` lc WHERE lc.`id_cooperative` = c.`external_id`))'
            : '0';
    }

    /**
     * The WHERE clauses one filter set produces.
     *
     * Shared by the listing and by the count beneath its pager: a count built
     * from a second, hand-kept copy of these conditions is a pager that lies
     * on the day the two drift apart.
     *
     * @param array<string, mixed> $filters
     *
     * @return string[]
     */
    private function searchWhere(array $filters): array
    {
        $where = [];

        if (!empty($filters['search'])) {
            $needle = pSQL((string) $filters['search']);
            $where[] = '(c.`code` LIKE \'%' . $needle . '%\''
                . ' OR c.`legal_name` LIKE \'%' . $needle . '%\''
                . ' OR cl.`display_name` LIKE \'%' . $needle . '%\')';
        }

        if (!empty($filters['region'])) {
            $where[] = 'c.`id_ts_geo_region` = ' . (int) $filters['region'];
        }

        if (!empty($filters['status'])) {
            $where[] = 'c.`status` = \'' . pSQL((string) $filters['status']) . '\'';
        }

        if (!empty($filters['verification'])) {
            $where[] = 'c.`verification_status` = \'' . pSQL((string) $filters['verification']) . '\'';
        }

        /* ABSENT IS NOT "INACTIVE". Tools::getValue() answers FALSE for a
           parameter that was never sent, and false passes a `!== ''` test, so
           the first load of the screen was read as "active = 0". */
        if (isset($filters['active']) && $filters['active'] !== '' && $filters['active'] !== null
            && $filters['active'] !== false
        ) {
            $where[] = 'c.`active` = ' . ((int) $filters['active'] ? 1 : 0);
        }

        if (!empty($filters['broken_link'])) {
            $where[] = $this->brokenLinkExpression();
        }

        return $where;
    }

    /**
     * How many cooperatives match, without reading them.
     *
     * @param array<string, mixed> $filters
     */
    public function countMatching(int $idLang, array $filters = []): int
    {
        $where = $this->searchWhere($filters);

        return (int) $this->db->getValue(
            'SELECT COUNT(*)
             FROM `' . $this->t(self::TABLE) . '` c
             LEFT JOIN `' . $this->t(self::TABLE_LANG) . '` cl
                 ON cl.`id_ts_cooperative` = c.`id_ts_cooperative` AND cl.`id_lang` = ' . (int) $idLang
            . ($where ? ' WHERE ' . implode(' AND ', $where) : '')
        );
    }

    /**
     * Listing with geography names resolved and the external-link state derived.
     *
     * @param array<string, mixed> $filters search, region, status, verification, active, broken_link
     *
     * @return array<int, array<string, mixed>>
     */
    public function search(int $idLang, array $filters = [], int $limit = 0, int $offset = 0): array
    {
        $where = $this->searchWhere($filters);
        $brokenExpr = $this->brokenLinkExpression();

        $sql = 'SELECT c.*, cl.`display_name`,
                       rl.`name` AS region_name, pl.`name` AS province_name, ctl.`name` AS city_name,
                       ' . $brokenExpr . ' AS external_broken
                FROM `' . $this->t(self::TABLE) . '` c
                LEFT JOIN `' . $this->t(self::TABLE_LANG) . '` cl
                    ON cl.`id_ts_cooperative` = c.`id_ts_cooperative` AND cl.`id_lang` = ' . (int) $idLang . '
                LEFT JOIN `' . _DB_PREFIX_ . 'ts_geo_region_lang` rl
                    ON rl.`id_ts_geo_region` = c.`id_ts_geo_region` AND rl.`id_lang` = ' . (int) $idLang . '
                LEFT JOIN `' . _DB_PREFIX_ . 'ts_geo_province_lang` pl
                    ON pl.`id_ts_geo_province` = c.`id_ts_geo_province` AND pl.`id_lang` = ' . (int) $idLang . '
                LEFT JOIN `' . _DB_PREFIX_ . 'ts_geo_city_lang` ctl
                    ON ctl.`id_ts_geo_city` = c.`id_ts_geo_city` AND ctl.`id_lang` = ' . (int) $idLang
            . ($where ? ' WHERE ' . implode(' AND ', $where) : '')
            . ' ORDER BY c.`updated_at` DESC, c.`id_ts_cooperative` DESC'
            . ($limit > 0 ? ' LIMIT ' . (int) $limit . ' OFFSET ' . max(0, (int) $offset) : '');

        $rows = $this->db->executeS($sql);

        return is_array($rows) ? $rows : [];
    }

    /** @return array<string, mixed>|null */
    public function find(int $id): ?array
    {
        $row = $this->db->getRow(
            'SELECT * FROM `' . $this->t(self::TABLE) . '` WHERE `id_ts_cooperative` = ' . (int) $id
        );

        return $row ? $row : null;
    }

    /** @return array<int, array{display_name:string, short_description:string}> */
    public function translations(int $id): array
    {
        $rows = $this->db->executeS(
            'SELECT `id_lang`, `display_name`, `short_description`
             FROM `' . $this->t(self::TABLE_LANG) . '`
             WHERE `id_ts_cooperative` = ' . (int) $id
        );

        $out = [];
        foreach (is_array($rows) ? $rows : [] as $row) {
            $out[(int) $row['id_lang']] = [
                'display_name' => (string) $row['display_name'],
                'short_description' => (string) $row['short_description'],
            ];
        }

        return $out;
    }

    /**
     * Which cooperative already claims this external link? 0 when free.
     *
     * The database enforces uniqueness on (external_source, external_id); this
     * lets the form report the clash before the insert fails, and name the
     * offending record.
     */
    public function idByExternalLink(?string $source, $externalId): int
    {
        $normalised = ExternalLink::normalise($source, $externalId);

        if ($normalised['source'] === null || $normalised['id'] === null) {
            return 0;
        }

        return (int) $this->db->getValue(
            'SELECT `id_ts_cooperative` FROM `' . $this->t(self::TABLE) . '`'
            . ' WHERE `external_source` = \'' . pSQL($normalised['source']) . '\''
            . ' AND `external_id` = ' . (int) $normalised['id']
        );
    }

    /**
     * Resolve the live state of an external link, for display on the form.
     *
     * Returns one of:
     *   not_linked      — no source recorded
     *   linked          — points at a legacy record that exists
     *   broken          — points at a legacy record that is gone
     *   unresolvable    — a source we cannot check (e.g. 'manual')
     *   source_only     — a source with no id yet
     *
     * @return array{state:string, legacy_name:string}
     */
    public function resolveExternalLink(?string $source, $externalId): array
    {
        $normalised = ExternalLink::normalise($source, $externalId);

        if ($normalised['source'] === null) {
            return ['state' => 'not_linked', 'legacy_name' => ''];
        }

        if ($normalised['id'] === null) {
            return ['state' => 'source_only', 'legacy_name' => ''];
        }

        if (!ExternalLink::isResolvable($normalised['source'], $normalised['id'])) {
            return ['state' => 'unresolvable', 'legacy_name' => ''];
        }

        $legacy = _DB_PREFIX_ . 'cooperative';

        if (!$this->db->executeS('SHOW TABLES LIKE \'' . pSQL($legacy) . '\'')) {
            /* The source module was removed after its cooperatives were
               migrated. The pointer is history, not a fault. */
            return ['state' => 'retired', 'legacy_name' => ''];
        }

        $idLang = (int) \Configuration::get('PS_LANG_DEFAULT');

        $name = $this->db->getValue(
            'SELECT l.`name` FROM `' . $legacy . '` c'
            . ' LEFT JOIN `' . _DB_PREFIX_ . 'cooperative_lang` l'
            . '   ON l.`id_cooperative` = c.`id_cooperative` AND l.`id_lang` = ' . $idLang
            . ' WHERE c.`id_cooperative` = ' . (int) $normalised['id']
        );

        if ($name === false || $name === null) {
            /* The row may exist without a translation in this language. */
            $exists = (int) $this->db->getValue(
                'SELECT COUNT(*) FROM `' . $legacy . '` WHERE `id_cooperative` = ' . (int) $normalised['id']
            );

            return $exists > 0
                ? ['state' => 'linked', 'legacy_name' => '']
                : ['state' => 'broken', 'legacy_name' => ''];
        }

        return ['state' => 'linked', 'legacy_name' => trim((string) $name)];
    }

    /** Which cooperative owns this code? 0 when free. */
    public function idByCode(string $code): int
    {
        return (int) $this->db->getValue(
            'SELECT `id_ts_cooperative` FROM `' . $this->t(self::TABLE) . '`
             WHERE `code` = \'' . pSQL($code) . '\''
        );
    }

    public function count(): int
    {
        return (int) $this->db->getValue('SELECT COUNT(*) FROM `' . $this->t(self::TABLE) . '`');
    }

    /**
     * Insert or update. Translations are rewritten for the given languages.
     *
     * @param array<string, mixed>                                        $data
     * @param array<int, array{display_name:string, short_description:string}> $translations
     *
     * @return int the id, or 0 on failure
     */
    public function save(int $id, array $data, array $translations): int
    {
        $external = ExternalLink::normalise(
            $data['external_source'] ?? null,
            $data['external_id'] ?? null
        );

        $row = [
            'code' => pSQL((string) $data['code']),
            'legal_name' => pSQL((string) $data['legal_name']),
            'display_name_fallback' => pSQL((string) ($data['display_name_fallback'] ?? '')),
            'id_ts_geo_region' => (int) $data['id_ts_geo_region'],
            'status' => pSQL((string) $data['status']),
            'verification_status' => pSQL((string) $data['verification_status']),
            'partner_kind' => pSQL((string) ($data['partner_kind'] ?? PartnerKind::UNSPECIFIED)),
            'active' => !empty($data['active']) ? 1 : 0,
            'external_source' => $external['source'] === null ? null : pSQL($external['source']),
            'external_id' => $external['id'],
            'updated_at' => $this->now(),
        ];

        /* Nullable integers */
        foreach (['id_ts_geo_province', 'id_ts_geo_city'] as $field) {
            $value = isset($data[$field]) ? (int) $data[$field] : 0;
            $row[$field] = $value > 0 ? $value : null;
        }

        /* Nullable strings */
        foreach ([
            'registration_number', 'tax_identifier', 'ice', 'phone', 'email',
            'website', 'address_line1', 'address_line2', 'postal_code',
        ] as $field) {
            $value = isset($data[$field]) ? trim((string) $data[$field]) : '';
            $row[$field] = $value === '' ? null : pSQL($value);
        }

        /* Nullable decimals */
        foreach (['latitude', 'longitude'] as $field) {
            $value = $data[$field] ?? null;
            $row[$field] = ($value === null || $value === '') ? null : (float) $value;
        }

        if ($id > 0) {
            if (!$this->db->update(self::TABLE, $row, '`id_ts_cooperative` = ' . (int) $id, 0, true)) {
                return 0;
            }
        } else {
            $row['created_at'] = $this->now();
            if (!$this->db->insert(self::TABLE, $row, true)) {
                return 0;
            }
            $id = (int) $this->db->Insert_ID();
        }

        $this->saveTranslations($id, $translations);

        return $id;
    }

    /**
     * Archive — the replacement for deletion (ADR-027).
     *
     * Archiving always deactivates: an archived cooperative must never remain
     * active, because "active" is what later phases will read to decide whether
     * it may supply stock.
     */
    /**
     * What still points at this cooperative.
     *
     * A cooperative that has ever supplied, been offered, or been asked for
     * something cannot be hard-deleted — every one of those rows names it, and
     * a dangling cooperative id answers no future question.
     *
     * Historical counts. A cancelled request is still the record of what was
     * asked for, and an archived offer is still what a batch froze its
     * economics from.
     *
     * @return array<string, int>
     */
    public function cooperativeUsage(int $id): array
    {
        $usage = [];

        if ($id <= 0) {
            return $usage;
        }

        $direct = [
            'offers' => ['ts_cooperative_product_offer', 'id_ts_cooperative'],
            'shipments' => ['ts_stock_shipment', 'id_ts_cooperative'],
        ];

        foreach ($direct as $label => [$table, $column]) {
            $full = _DB_PREFIX_ . $table;

            /* Asked, not assumed: an install can sit at an earlier schema. */
            if (!$this->db->executeS('SHOW TABLES LIKE \'' . pSQL($full) . '\'')) {
                continue;
            }

            $usage[$label] = (int) $this->db->getValue(
                'SELECT COUNT(*) FROM `' . $full . '` WHERE `' . bqSQL($column) . '` = ' . (int) $id
            );
        }

        /* P11 — reached through the offer, because a request line names an
           offer rather than a cooperative directly. */
        $items = _DB_PREFIX_ . 'ts_replenishment_request_item';

        if ($this->db->executeS('SHOW TABLES LIKE \'' . pSQL($items) . '\'')) {
            $usage['replenishment_request_items'] = (int) $this->db->getValue(
                'SELECT COUNT(*) FROM `' . $items . '` i
                 JOIN `' . _DB_PREFIX_ . 'ts_cooperative_product_offer` o
                     ON o.`id_ts_cooperative_product_offer` = i.`id_ts_cooperative_product_offer`
                 WHERE o.`id_ts_cooperative` = ' . (int) $id
            );
        }

        /* P12: a statement is what TWIZA owes, and a line is why. Neither may
           be orphaned by removing the cooperative they name — a debt does not
           stop existing because a record was tidied away (ADR-163). */
        $statements = _DB_PREFIX_ . 'ts_settlement_statement';

        if ($this->db->executeS('SHOW TABLES LIKE \'' . pSQL($statements) . '\'')) {
            $usage['settlement_statements'] = (int) $this->db->getValue(
                'SELECT COUNT(*) FROM `' . $statements . '`
                 WHERE `id_ts_cooperative_snapshot` = ' . (int) $id
            );
            $usage['settlement_lines'] = (int) $this->db->getValue(
                'SELECT COUNT(*) FROM `' . _DB_PREFIX_ . 'ts_settlement_line`
                 WHERE `id_ts_cooperative_snapshot` = ' . (int) $id
            );
        }

        return $usage;
    }

    public function archive(int $id): bool
    {
        if ($id <= 0) {
            return false;
        }

        return (bool) $this->db->update(
            self::TABLE,
            [
                'status' => pSQL(CooperativeStatus::ARCHIVED),
                'active' => 0,
                'updated_at' => $this->now(),
            ],
            '`id_ts_cooperative` = ' . (int) $id
        );
    }

    /**
     * Toggle activation.
     *
     * Refuses to activate a cooperative whose status does not allow it, rather
     * than silently producing an active draft.
     */
    public function setActive(int $id, bool $active): bool
    {
        $current = $this->find($id);

        if ($current === null) {
            return false;
        }

        if ($active && !CooperativeStatus::canBeActive((string) $current['status'])) {
            return false;
        }

        return (bool) $this->db->update(
            self::TABLE,
            ['active' => $active ? 1 : 0, 'updated_at' => $this->now()],
            '`id_ts_cooperative` = ' . (int) $id
        );
    }

    /**
     * @param array<int, array{display_name:string, short_description:string}> $translations
     */
    private function saveTranslations(int $id, array $translations): void
    {
        /* Only the languages given are rewritten: a hidden language the form
           never drew keeps its row (FormLanguages). */
        $scope = \Twiza\Solidarity\Infrastructure\PrestaShop\FormLanguages::scopeCondition($translations);

        if ($id <= 0 || $scope === '') {
            return;
        }

        $this->db->delete(self::TABLE_LANG, '`id_ts_cooperative` = ' . (int) $id . ' AND ' . $scope);

        foreach ($translations as $idLang => $values) {
            $name = trim((string) ($values['display_name'] ?? ''));

            if ($name === '') {
                continue;
            }

            $description = trim((string) ($values['short_description'] ?? ''));

            $this->db->insert(self::TABLE_LANG, [
                'id_ts_cooperative' => (int) $id,
                'id_lang' => (int) $idLang,
                'display_name' => pSQL($name),
                'short_description' => $description === '' ? null : pSQL($description, true),
            ], true);
        }
    }
}
