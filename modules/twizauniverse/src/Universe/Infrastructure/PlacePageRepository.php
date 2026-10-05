<?php
/**
 * TWIZA Universe — what an editor wrote for a region's or a city's page:
 * its line, story, search-engine words, photo, and its « crafts and
 * know-how » cards (ADR-331 step 4).
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Universe\Universe\Infrastructure;

use Db;

if (!defined('_PS_VERSION_')) {
    exit;
}

final class PlacePageRepository
{
    /** @var Db */
    private $db;

    public function __construct(?Db $db = null)
    {
        $this->db = $db ?: Db::getInstance();
    }

    private function t(string $table): string
    {
        return '`' . _DB_PREFIX_ . $table . '`';
    }

    /** @return array<string, mixed>|null the page with its fields in a language */
    public function find(string $level, int $idPlace, int $idLang): ?array
    {
        $row = $this->db->getRow('SELECT pp.*, ppl.`tagline`, ppl.`story`, ppl.`meta_title`, ppl.`meta_description`
              FROM ' . $this->t('ts_place_page') . ' pp
              LEFT JOIN ' . $this->t('ts_place_page_lang') . ' ppl ON ppl.`id_ts_place_page` = pp.`id_ts_place_page` AND ppl.`id_lang` = ' . $idLang . '
             WHERE pp.`level` = \'' . pSQL($level) . '\' AND pp.`id_place` = ' . $idPlace);

        return is_array($row) ? $row : null;
    }

    /** @return array<string, mixed>|null */
    public function get(int $id): ?array
    {
        $row = $this->db->getRow('SELECT * FROM ' . $this->t('ts_place_page') . ' WHERE `id_ts_place_page` = ' . $id);

        return is_array($row) ? $row : null;
    }

    /** @return array<int, array<string, string>> id_lang => fields */
    public function translations(int $id): array
    {
        $out = [];

        foreach ((array) $this->db->executeS('SELECT * FROM ' . $this->t('ts_place_page_lang') . ' WHERE `id_ts_place_page` = ' . $id) as $r) {
            $out[(int) $r['id_lang']] = $r;
        }

        return $out;
    }

    /** @return array<int, array<string, mixed>> every page an editor made */
    public function all(): array
    {
        $rows = $this->db->executeS('SELECT pp.*, (SELECT COUNT(*) FROM ' . $this->t('ts_place_card') . ' c
                    WHERE c.`id_ts_place_page` = pp.`id_ts_place_page`) AS cards
              FROM ' . $this->t('ts_place_page') . ' pp ORDER BY pp.`level` DESC, pp.`id_place`');

        return is_array($rows) ? $rows : [];
    }

    /**
     * @param array<int, array<string, string>> $langs id_lang => tagline, story, meta_title, meta_description (only these languages are written)
     */
    public function save(int $id, string $level, int $idPlace, bool $active, string $hero, array $langs, int $employee): int
    {
        $now = date('Y-m-d H:i:s');
        $row = ['active' => $active ? 1 : 0, 'hero_image' => $hero !== '' ? pSQL($hero) : null, 'updated_at' => $now];

        if ($id > 0) {
            if (!$this->db->update('ts_place_page', $row, '`id_ts_place_page` = ' . $id, 0, true)) {
                return 0;
            }
        } else {
            $row += ['level' => pSQL($level), 'id_place' => $idPlace, 'created_by_employee' => $employee, 'created_at' => $now];

            if (!$this->db->insert('ts_place_page', $row, true)) {
                return 0;
            }

            $id = (int) $this->db->Insert_ID();
        }

        foreach ($langs as $idLang => $f) {
            $this->db->execute('REPLACE INTO ' . $this->t('ts_place_page_lang')
                . ' (`id_ts_place_page`, `id_lang`, `tagline`, `story`, `meta_title`, `meta_description`) VALUES ('
                . $id . ', ' . (int) $idLang . ', \'' . pSQL((string) ($f['tagline'] ?? '')) . '\', \''
                . pSQL((string) ($f['story'] ?? ''), true) . '\', \'' . pSQL((string) ($f['meta_title'] ?? '')) . '\', \''
                . pSQL((string) ($f['meta_description'] ?? '')) . '\')');
        }

        return $id;
    }

    /** Delete a page and its cards. @return string[] the image files it held */
    public function delete(int $id): array
    {
        $files = array_filter(array_merge(
            [(string) $this->db->getValue('SELECT `hero_image` FROM ' . $this->t('ts_place_page') . ' WHERE `id_ts_place_page` = ' . $id)],
            array_column((array) $this->db->executeS('SELECT `image` FROM ' . $this->t('ts_place_card') . ' WHERE `id_ts_place_page` = ' . $id), 'image')
        ));

        foreach (array_column((array) $this->db->executeS('SELECT `id_ts_place_card` FROM ' . $this->t('ts_place_card')
            . ' WHERE `id_ts_place_page` = ' . $id), 'id_ts_place_card') as $card) {
            $this->db->delete('ts_place_card_lang', '`id_ts_place_card` = ' . (int) $card);
        }

        $this->db->delete('ts_place_card', '`id_ts_place_page` = ' . $id);
        $this->db->delete('ts_place_page_lang', '`id_ts_place_page` = ' . $id);
        $this->db->delete('ts_place_page', '`id_ts_place_page` = ' . $id);

        return array_values($files);
    }

    /* ── cards ── */

    /** @return array<int, array<string, mixed>> in order, with their words in a language */
    public function cards(int $idPage, int $idLang, bool $activeOnly): array
    {
        $rows = $this->db->executeS('SELECT c.*, cl.`title`, cl.`text`
              FROM ' . $this->t('ts_place_card') . ' c
              LEFT JOIN ' . $this->t('ts_place_card_lang') . ' cl ON cl.`id_ts_place_card` = c.`id_ts_place_card` AND cl.`id_lang` = ' . $idLang . '
             WHERE c.`id_ts_place_page` = ' . $idPage . ($activeOnly ? ' AND c.`active` = 1' : '') . '
             ORDER BY c.`position`, c.`id_ts_place_card`');

        return is_array($rows) ? $rows : [];
    }

    /** @return array<string, mixed>|null */
    public function card(int $id): ?array
    {
        $row = $this->db->getRow('SELECT * FROM ' . $this->t('ts_place_card') . ' WHERE `id_ts_place_card` = ' . $id);

        return is_array($row) ? $row : null;
    }

    /** @return array<int, array<string, string>> id_lang => title, text */
    public function cardTranslations(int $id): array
    {
        $out = [];

        foreach ((array) $this->db->executeS('SELECT * FROM ' . $this->t('ts_place_card_lang') . ' WHERE `id_ts_place_card` = ' . $id) as $r) {
            $out[(int) $r['id_lang']] = $r;
        }

        return $out;
    }

    /** @param array<int, array<string, string>> $langs id_lang => title, text */
    public function saveCard(int $id, int $idPage, int $position, bool $active, string $image, array $langs): int
    {
        $row = ['position' => max(0, $position), 'active' => $active ? 1 : 0, 'image' => $image !== '' ? pSQL($image) : null];

        if ($id > 0) {
            if (!$this->db->update('ts_place_card', $row, '`id_ts_place_card` = ' . $id, 0, true)) {
                return 0;
            }
        } else {
            if (!$this->db->insert('ts_place_card', $row + ['id_ts_place_page' => $idPage], true)) {
                return 0;
            }

            $id = (int) $this->db->Insert_ID();
        }

        foreach ($langs as $idLang => $f) {
            $this->db->execute('REPLACE INTO ' . $this->t('ts_place_card_lang') . ' (`id_ts_place_card`, `id_lang`, `title`, `text`) VALUES ('
                . $id . ', ' . (int) $idLang . ', \'' . pSQL((string) ($f['title'] ?? '')) . '\', \'' . pSQL((string) ($f['text'] ?? ''), true) . '\')');
        }

        return $id;
    }

    public function deleteCard(int $id): string
    {
        $image = (string) $this->db->getValue('SELECT `image` FROM ' . $this->t('ts_place_card') . ' WHERE `id_ts_place_card` = ' . $id);
        $this->db->delete('ts_place_card_lang', '`id_ts_place_card` = ' . $id);
        $this->db->delete('ts_place_card', '`id_ts_place_card` = ' . $id);

        return $image;
    }

    public function nextCardPosition(int $idPage): int
    {
        return (int) $this->db->getValue('SELECT COALESCE(MAX(`position`), 0) + 1 FROM ' . $this->t('ts_place_card')
            . ' WHERE `id_ts_place_page` = ' . $idPage);
    }
}
