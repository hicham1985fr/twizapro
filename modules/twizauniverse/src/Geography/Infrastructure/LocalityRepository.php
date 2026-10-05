<?php
/**
 * TWIZA Universe — the localities: douars, villages, ksour, quarters (ADR-331).
 *
 * A locality hangs from a city / commune, and through it from a province and
 * a region; it has a name per language and, optionally, coordinates for the
 * map. Nothing references a locality yet (the univers will, step 2), so a
 * locality can be deleted; once a univers stands on it, it will only be
 * switched off.
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Universe\Geography\Infrastructure;

use Db;

if (!defined('_PS_VERSION_')) {
    exit;
}

final class LocalityRepository
{
    public const TABLE = 'ts_geo_locality';
    public const TABLE_LANG = 'ts_geo_locality_lang';

    /** @var Db */
    private $db;

    public function __construct(?Db $db = null)
    {
        $this->db = $db ?: Db::getInstance();
    }

    /**
     * Localities, within a province or a city when one is given, with the
     * names of their city and province.
     *
     * @return array<int, array<string, mixed>>
     */
    public function listLocalities(int $idLang, int $idProvince = 0, int $idCity = 0, int $limit = 200): array
    {
        $where = ['1'];

        if ($idCity > 0) {
            $where[] = 'l.`id_ts_geo_city` = ' . $idCity;
        } elseif ($idProvince > 0) {
            $where[] = 'c.`id_ts_geo_province` = ' . $idProvince;
        }

        $rows = $this->db->executeS(
            'SELECT l.*, ll.`name`, cl.`name` AS `city_name`, pl.`name` AS `province_name`
               FROM `' . _DB_PREFIX_ . self::TABLE . '` l
               LEFT JOIN `' . _DB_PREFIX_ . self::TABLE_LANG . '` ll
                    ON ll.`id_ts_geo_locality` = l.`id_ts_geo_locality` AND ll.`id_lang` = ' . (int) $idLang . '
               JOIN `' . _DB_PREFIX_ . 'ts_geo_city` c ON c.`id_ts_geo_city` = l.`id_ts_geo_city`
               LEFT JOIN `' . _DB_PREFIX_ . 'ts_geo_city_lang` cl
                    ON cl.`id_ts_geo_city` = c.`id_ts_geo_city` AND cl.`id_lang` = ' . (int) $idLang . '
               LEFT JOIN `' . _DB_PREFIX_ . 'ts_geo_province_lang` pl
                    ON pl.`id_ts_geo_province` = c.`id_ts_geo_province` AND pl.`id_lang` = ' . (int) $idLang . '
              WHERE ' . implode(' AND ', $where) . '
              ORDER BY pl.`name`, cl.`name`, l.`position`, ll.`name`
              LIMIT ' . max(1, $limit));

        return is_array($rows) ? $rows : [];
    }

    public function countLocalities(): int
    {
        return (int) $this->db->getValue('SELECT COUNT(*) FROM `' . _DB_PREFIX_ . self::TABLE . '`');
    }

    /** @return array<string, mixed>|null */
    public function getLocality(int $id): ?array
    {
        $row = $this->db->getRow('SELECT * FROM `' . _DB_PREFIX_ . self::TABLE . '` WHERE `id_ts_geo_locality` = ' . (int) $id);

        return is_array($row) ? $row : null;
    }

    /** @return array<int, string> id_lang => name */
    public function getLocalityNames(int $id): array
    {
        $out = [];

        foreach ((array) $this->db->executeS('SELECT `id_lang`, `name` FROM `' . _DB_PREFIX_ . self::TABLE_LANG . '`
             WHERE `id_ts_geo_locality` = ' . (int) $id) as $row) {
            $out[(int) $row['id_lang']] = (string) $row['name'];
        }

        return $out;
    }

    /** The cities of a province, for the locality form. @return array<int, array{id: int, name: string}> */
    public function citiesOfProvince(int $idProvince, int $idLang): array
    {
        if ($idProvince < 1) {
            return [];
        }

        $rows = $this->db->executeS(
            'SELECT c.`id_ts_geo_city` AS `id`, cl.`name`
               FROM `' . _DB_PREFIX_ . 'ts_geo_city` c
               JOIN `' . _DB_PREFIX_ . 'ts_geo_city_lang` cl
                    ON cl.`id_ts_geo_city` = c.`id_ts_geo_city` AND cl.`id_lang` = ' . (int) $idLang . '
              WHERE c.`id_ts_geo_province` = ' . (int) $idProvince . ' AND c.`active` = 1
              ORDER BY cl.`name`');

        return is_array($rows) ? $rows : [];
    }

    public function cityExists(int $idCity): bool
    {
        return (int) $this->db->getValue('SELECT COUNT(*) FROM `' . _DB_PREFIX_ . 'ts_geo_city`
             WHERE `id_ts_geo_city` = ' . (int) $idCity) > 0;
    }

    /**
     * Insert or update a locality and its names; the names posted only, so a
     * hidden language keeps its own (FormLanguages).
     *
     * @param array<int, string> $names id_lang => name
     *
     * @return int the id, or 0 on failure
     */
    public function saveLocality(int $id, int $idCity, string $kind, bool $active, int $position,
        array $names, ?string $latitude, ?string $longitude): int
    {
        $now = date('Y-m-d H:i:s');
        $data = [
            'id_ts_geo_city' => $idCity,
            'kind' => pSQL($kind),
            'latitude' => $latitude === null || $latitude === '' ? null : (float) $latitude,
            'longitude' => $longitude === null || $longitude === '' ? null : (float) $longitude,
            'active' => $active ? 1 : 0,
            'position' => max(0, $position),
            'updated_at' => $now,
        ];

        if ($id > 0) {
            if (!$this->db->update(self::TABLE, $data, '`id_ts_geo_locality` = ' . $id, 0, true)) {
                return 0;
            }
        } else {
            $data['created_at'] = $now;

            if (!$this->db->insert(self::TABLE, $data, true)) {
                return 0;
            }

            $id = (int) $this->db->Insert_ID();
        }

        foreach ($names as $idLang => $name) {
            $this->db->execute('REPLACE INTO `' . _DB_PREFIX_ . self::TABLE_LANG . '` (`id_ts_geo_locality`, `id_lang`, `name`)
                 VALUES (' . $id . ', ' . (int) $idLang . ', \'' . pSQL(trim((string) $name)) . '\')');
        }

        return $id;
    }

    public function setActive(int $id, bool $active): bool
    {
        return $this->db->update(self::TABLE, ['active' => $active ? 1 : 0, 'updated_at' => date('Y-m-d H:i:s')],
            '`id_ts_geo_locality` = ' . (int) $id);
    }

    /** Nothing stands on a locality yet: it can be deleted, with its names. */
    public function deleteLocality(int $id): bool
    {
        if ($this->getLocality($id) === null) {
            return false;
        }

        return $this->db->delete(self::TABLE_LANG, '`id_ts_geo_locality` = ' . (int) $id)
            && $this->db->delete(self::TABLE, '`id_ts_geo_locality` = ' . (int) $id);
    }
}
