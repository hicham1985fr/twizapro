<?php
/**
 * TWIZA Tags — the windows of seasonal collections (`ts_tag_season`).
 *
 * One row per collection that has, or once had, a window. A window is cleared
 * by emptying its two days, never by deleting the row: who set it, and when,
 * stays. `hidden_by_season` says THIS module switched the collection off for
 * its season — the only case in which it may switch it back on.
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Tags\Infrastructure;

use Db;

if (!defined('_PS_VERSION_')) {
    exit;
}

final class SeasonRepository
{
    public const TABLE = 'ts_tag_season';

    /** @var Db */
    private $db;

    public function __construct(?Db $db = null)
    {
        $this->db = $db ?: Db::getInstance();
    }

    /**
     * Every window, with the collection's `active` beside it.
     *
     * @return array<int, array{starts_on: ?string, ends_on: ?string, hidden_by_season: bool, active: bool}>
     */
    public function all(): array
    {
        try {
            $rows = $this->db->executeS(
                'SELECT s.`id_category_tag`, s.`starts_on`, s.`ends_on`, s.`hidden_by_season`, c.`active`
                   FROM `' . _DB_PREFIX_ . self::TABLE . '` s
                   JOIN `' . _DB_PREFIX_ . 'category` c ON c.`id_category` = s.`id_category_tag`', true, false);
        } catch (\Throwable $e) {
            /* Before the upgrade has made the table: no collection is seasonal. */
            return [];
        }

        $out = [];

        foreach (is_array($rows) ? $rows : [] as $row) {
            $out[(int) $row['id_category_tag']] = [
                'starts_on' => $row['starts_on'] !== null ? substr((string) $row['starts_on'], 0, 10) : null,
                'ends_on' => $row['ends_on'] !== null ? substr((string) $row['ends_on'], 0, 10) : null,
                'hidden_by_season' => (int) $row['hidden_by_season'] === 1,
                'active' => (int) $row['active'] === 1,
            ];
        }

        return $out;
    }

    /** Set (or clear, with two nulls) a collection's window. */
    public function save(int $idTag, ?string $startsOn, ?string $endsOn, int $employee): bool
    {
        return $this->db->execute(
            'INSERT INTO `' . _DB_PREFIX_ . self::TABLE . '`
                    (`id_category_tag`, `starts_on`, `ends_on`, `hidden_by_season`, `updated_by_employee`, `updated_at`)
             VALUES (' . (int) $idTag . ', ' . $this->day($startsOn) . ', ' . $this->day($endsOn) . ', 0, '
                . (int) $employee . ', \'' . pSQL(date('Y-m-d H:i:s')) . '\')
             ON DUPLICATE KEY UPDATE `starts_on` = VALUES(`starts_on`), `ends_on` = VALUES(`ends_on`),
                    `updated_by_employee` = VALUES(`updated_by_employee`), `updated_at` = VALUES(`updated_at`)');
    }

    /** Record whether the season switched the collection off. */
    public function setHidden(int $idTag, bool $hidden): bool
    {
        return $this->db->update(self::TABLE, ['hidden_by_season' => $hidden ? 1 : 0],
            '`id_category_tag` = ' . (int) $idTag);
    }

    private function day(?string $value): string
    {
        return $value === null ? 'NULL' : '\'' . pSQL($value) . '\'';
    }
}
