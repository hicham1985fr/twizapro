<?php
/**
 * TWIZA Keywords — the words each source hands down, the name terms, and the
 * registry of words the engine wrote.
 *
 * A word taken out of a source is STAMPED removed, never deleted: « why did
 * Hanbal stop finding these rugs in March » keeps an answer.
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Keywords\Infrastructure;

use Db;
use Twiza\Keywords\Domain\KeywordPolicy;
use Twiza\Keywords\Domain\SourceType;

if (!defined('_PS_VERSION_')) {
    exit;
}

final class SourceRepository
{
    public const TABLE = 'ts_keyword_source';
    public const TABLE_TERM = 'ts_keyword_term';
    public const TABLE_MANAGED = 'ts_keyword_managed';

    /** @var Db */
    private $db;

    public function __construct(?Db $db = null)
    {
        $this->db = $db ?: Db::getInstance();
    }

    /**
     * Every live word, by source: « type:id » => [{word, key, lang, id}].
     *
     * @return array<string, array<int, array{word: string, key: string, lang: int, id: int}>>
     */
    public function liveWords(?string $type = null): array
    {
        $rows = $this->db->executeS('SELECT `id_ts_keyword_source` AS id, `source_type`, `source_id`, `id_lang`, `word`, `word_key`
              FROM `' . _DB_PREFIX_ . self::TABLE . '`
             WHERE `removed_at` IS NULL' . ($type !== null ? ' AND `source_type` = \'' . pSQL($type) . '\'' : '') . '
             ORDER BY `source_type`, `source_id`, `id_ts_keyword_source`');
        $out = [];

        foreach (is_array($rows) ? $rows : [] as $r) {
            $out[SourceType::key((string) $r['source_type'], (int) $r['source_id'])][] = [
                'word' => (string) $r['word'], 'key' => (string) $r['word_key'], 'lang' => (int) $r['id_lang'], 'id' => (int) $r['id'],
            ];
        }

        return $out;
    }

    /** @return int[] the ids of the sources of a kind that hand down at least one word */
    public function sourceIds(string $type): array
    {
        return array_map('intval', array_column((array) $this->db->executeS('SELECT DISTINCT `source_id`
              FROM `' . _DB_PREFIX_ . self::TABLE . '`
             WHERE `removed_at` IS NULL AND `source_type` = \'' . pSQL($type) . '\''), 'source_id'));
    }

    /** @return string[] every kind of source that holds a live word */
    public function types(): array
    {
        return array_column((array) $this->db->executeS('SELECT DISTINCT `source_type` FROM `' . _DB_PREFIX_ . self::TABLE . '`
             WHERE `removed_at` IS NULL ORDER BY `source_type`'), 'source_type');
    }

    /**
     * Give a source a word. '' when written, otherwise why not.
     */
    public function add(string $type, int $sourceId, int $idLang, string $word, int $idEmployee): string
    {
        $why = KeywordPolicy::refuseWord($word);

        if ($why !== '') {
            return $why;
        }

        if ($sourceId < 1 || !(SourceType::isBuiltIn($type) || SourceType::isValidProvided($type))) {
            return 'Choose where the word comes from.';
        }

        $key = KeywordPolicy::normalise($word);
        $live = (int) $this->db->getValue('SELECT COUNT(*) FROM `' . _DB_PREFIX_ . self::TABLE . '`
             WHERE `removed_at` IS NULL AND `source_type` = \'' . pSQL($type) . '\' AND `source_id` = ' . $sourceId . '
               AND `id_lang` = ' . $idLang . ' AND `word_key` = \'' . pSQL($key) . '\'');

        if ($live > 0) {
            return 'This source already hands down that word.';
        }

        return $this->db->insert(self::TABLE, [
            'source_type' => pSQL($type),
            'source_id' => $sourceId,
            'id_lang' => max(0, $idLang),
            'word' => pSQL(trim($word)),
            'word_key' => pSQL($key),
            'added_by_employee' => $idEmployee,
            'added_at' => pSQL(date('Y-m-d H:i:s')),
        ], false) ? '' : 'The word could not be recorded.';
    }

    /** Take a word out of its source — stamped, never deleted. */
    public function remove(int $idRow, int $idEmployee): bool
    {
        return $idRow > 0 && (bool) $this->db->update(self::TABLE, [
            'removed_at' => pSQL(date('Y-m-d H:i:s')),
            'removed_by_employee' => $idEmployee,
        ], '`id_ts_keyword_source` = ' . $idRow . ' AND `removed_at` IS NULL');
    }

    /** @return array{type: string, id: int}|null the source a live row belongs to */
    public function sourceOf(int $idRow): ?array
    {
        $r = $this->db->getRow('SELECT `source_type`, `source_id` FROM `' . _DB_PREFIX_ . self::TABLE . '`
             WHERE `id_ts_keyword_source` = ' . $idRow);

        return $r ? ['type' => (string) $r['source_type'], 'id' => (int) $r['source_id']] : null;
    }

    /* ═══════════════════════════ name terms ═══════════════════════════ */

    /** @return array<int, string> id => term */
    public function terms(): array
    {
        $out = [];

        foreach ((array) $this->db->executeS('SELECT `id_ts_keyword_term`, `term` FROM `' . _DB_PREFIX_ . self::TABLE_TERM . '`
              ORDER BY `term`') as $r) {
            $out[(int) $r['id_ts_keyword_term']] = (string) $r['term'];
        }

        return $out;
    }

    /** The term's id, created when new. 0 when it is not a term. */
    public function termId(string $term): int
    {
        $term = mb_strtolower(trim($term));

        if ($term === '' || mb_strlen($term) > 64 || KeywordPolicy::refuseWord($term) !== '') {
            return 0;
        }

        $id = (int) $this->db->getValue('SELECT `id_ts_keyword_term` FROM `' . _DB_PREFIX_ . self::TABLE_TERM . '`
             WHERE `term` = \'' . pSQL($term) . '\'');

        if ($id > 0) {
            return $id;
        }

        return $this->db->insert(self::TABLE_TERM, ['term' => pSQL($term), 'created_at' => pSQL(date('Y-m-d H:i:s'))], false)
            ? (int) $this->db->Insert_ID() : 0;
    }

    /* ═══════════════════════════ the registry ═══════════════════════════ */

    /** @return array<string, bool> every word key the engine ever wrote */
    public function managed(): array
    {
        $out = [];

        foreach ((array) $this->db->executeS('SELECT `word_key` FROM `' . _DB_PREFIX_ . self::TABLE_MANAGED . '`') as $r) {
            $out[(string) $r['word_key']] = true;
        }

        return $out;
    }

    /** The registry grows by what was WRITTEN, never by what was read. @param string[] $keys */
    public function register(array $keys, string $origin = 'engine'): void
    {
        $now = pSQL(date('Y-m-d H:i:s'));

        foreach (array_chunk(array_values(array_unique(array_filter($keys, 'strlen'))), 200) as $chunk) {
            $values = array_map(static function (string $k) use ($origin, $now): string {
                return '(\'' . pSQL($k) . '\', \'' . pSQL($origin) . '\', \'' . $now . '\')';
            }, $chunk);
            $this->db->execute('INSERT IGNORE INTO `' . _DB_PREFIX_ . self::TABLE_MANAGED . '` (`word_key`, `origin`, `first_written_at`)
                 VALUES ' . implode(', ', $values));
        }
    }

    public function isEmpty(): bool
    {
        return (int) $this->db->getValue('SELECT COUNT(*) FROM `' . _DB_PREFIX_ . self::TABLE . '`') === 0;
    }
}
