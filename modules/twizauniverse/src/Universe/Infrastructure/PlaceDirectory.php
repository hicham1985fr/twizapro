<?php
/**
 * TWIZA Universe — the places a scope is made of, as an employee reads and
 * finds them (ADR-331 step 2c).
 *
 * A place is [level, id]. Here it gets a name a person recognises — with the
 * province and region it lies in, since Morocco has more than one « Aït
 * Ouahi » — and the screen can search the 1 800 cities and the localities by
 * name, in any language. Read-only.
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Universe\Universe\Infrastructure;

use Db;
use Twiza\Universe\Universe\Domain\Scope;

if (!defined('_PS_VERSION_')) {
    exit;
}

final class PlaceDirectory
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

    /** @return array<int, array{id: int, name: string}> */
    public function regions(int $idLang): array
    {
        return $this->rows('SELECT r.`id_ts_geo_region` AS id, rl.`name`
              FROM ' . $this->t('ts_geo_region') . ' r
              JOIN ' . $this->t('ts_geo_region_lang') . ' rl ON rl.`id_ts_geo_region` = r.`id_ts_geo_region` AND rl.`id_lang` = ' . $idLang . '
             WHERE r.`active` = 1 ORDER BY r.`position`, rl.`name`');
    }

    /** @return array<int, array{id: int, name: string, region: string}> */
    public function provinces(int $idLang): array
    {
        return $this->rows('SELECT p.`id_ts_geo_province` AS id, pl.`name`, rl.`name` AS region
              FROM ' . $this->t('ts_geo_province') . ' p
              JOIN ' . $this->t('ts_geo_province_lang') . ' pl ON pl.`id_ts_geo_province` = p.`id_ts_geo_province` AND pl.`id_lang` = ' . $idLang . '
              LEFT JOIN ' . $this->t('ts_geo_region_lang') . ' rl ON rl.`id_ts_geo_region` = p.`id_ts_geo_region` AND rl.`id_lang` = ' . $idLang . '
             WHERE p.`active` = 1 ORDER BY rl.`name`, pl.`name`');
    }

    /**
     * Cities and localities whose name, in any language, contains the words
     * typed. Twenty at most: the list is for picking, not for browsing.
     *
     * @return array<int, array{level: string, id: int, label: string}>
     */
    public function search(string $query, int $idLang, int $limit = 20): array
    {
        $query = trim($query);

        if (mb_strlen($query) < 2) {
            return [];
        }

        $like = '\'%' . pSQL(addcslashes($query, '%_\\')) . '%\'';
        $out = [];

        foreach ($this->rows('SELECT DISTINCT c.`id_ts_geo_city` AS id
              FROM ' . $this->t('ts_geo_city') . ' c
              JOIN ' . $this->t('ts_geo_city_lang') . ' cl ON cl.`id_ts_geo_city` = c.`id_ts_geo_city`
             WHERE c.`active` = 1 AND cl.`name` LIKE ' . $like . '
             ORDER BY c.`id_ts_geo_city` LIMIT ' . (int) $limit) as $r) {
            $out[] = ['level' => Scope::CITY, 'id' => (int) $r['id'], 'label' => $this->label(Scope::CITY, (int) $r['id'], $idLang)];
        }

        foreach ($this->rows('SELECT DISTINCT l.`id_ts_geo_locality` AS id
              FROM ' . $this->t('ts_geo_locality') . ' l
              JOIN ' . $this->t('ts_geo_locality_lang') . ' ll ON ll.`id_ts_geo_locality` = l.`id_ts_geo_locality`
             WHERE l.`active` = 1 AND ll.`name` LIKE ' . $like . '
             ORDER BY l.`id_ts_geo_locality` LIMIT ' . (int) $limit) as $r) {
            $out[] = ['level' => Scope::LOCALITY, 'id' => (int) $r['id'], 'label' => $this->label(Scope::LOCALITY, (int) $r['id'], $idLang)];
        }

        usort($out, static function (array $a, array $b): int {
            return strcmp($a['label'], $b['label']);
        });

        return array_slice($out, 0, $limit);
    }

    public function exists(string $level, int $id): bool
    {
        switch ($level) {
            case Scope::COUNTRY:
                return true;
            case Scope::REGION:
            case Scope::PROVINCE:
            case Scope::CITY:
            case Scope::LOCALITY:
                return (int) $this->db->getValue('SELECT COUNT(*) FROM ' . $this->t('ts_geo_' . $level)
                    . ' WHERE `id_ts_geo_' . $level . '` = ' . $id) > 0;
        }

        return false;
    }

    /** « Khémisset — Khémisset, Rabat-Salé-Kénitra »: the place, then where it lies. */
    public function label(string $level, int $id, int $idLang): string
    {
        switch ($level) {
            case Scope::COUNTRY:
                return '';
            case Scope::REGION:
                return $this->name('region', $id, $idLang);
            case Scope::PROVINCE:
                $region = (int) $this->db->getValue('SELECT `id_ts_geo_region` FROM ' . $this->t('ts_geo_province')
                    . ' WHERE `id_ts_geo_province` = ' . $id);

                return $this->name('province', $id, $idLang) . ' — ' . $this->name('region', $region, $idLang);
            case Scope::CITY:
                $row = $this->db->getRow('SELECT `id_ts_geo_province`, `id_ts_geo_region` FROM ' . $this->t('ts_geo_city')
                    . ' WHERE `id_ts_geo_city` = ' . $id);

                if (!is_array($row)) {
                    return '#' . $id;
                }

                return $this->name('city', $id, $idLang) . ' — ' . implode(', ', array_filter([
                    (int) $row['id_ts_geo_province'] > 0 ? $this->name('province', (int) $row['id_ts_geo_province'], $idLang) : '',
                    $this->name('region', (int) $row['id_ts_geo_region'], $idLang),
                ]));
            case Scope::LOCALITY:
                $idCity = (int) $this->db->getValue('SELECT `id_ts_geo_city` FROM ' . $this->t('ts_geo_locality')
                    . ' WHERE `id_ts_geo_locality` = ' . $id);

                return $this->name('locality', $id, $idLang) . ' — ' . $this->label(Scope::CITY, $idCity, $idLang);
        }

        return '';
    }

    private function name(string $level, int $id, int $idLang): string
    {
        $name = (string) $this->db->getValue('SELECT `name` FROM ' . $this->t('ts_geo_' . $level . '_lang')
            . ' WHERE `id_ts_geo_' . $level . '` = ' . $id . ' AND `id_lang` = ' . $idLang);

        if ($name === '') {
            $name = (string) $this->db->getValue('SELECT `name` FROM ' . $this->t('ts_geo_' . $level . '_lang')
                . ' WHERE `id_ts_geo_' . $level . '` = ' . $id . ' AND `name` <> \'\' ORDER BY `id_lang`');
        }

        return $name !== '' ? $name : '#' . $id;
    }

    private function rows(string $sql): array
    {
        $rows = $this->db->executeS($sql);

        return is_array($rows) ? $rows : [];
    }
}
