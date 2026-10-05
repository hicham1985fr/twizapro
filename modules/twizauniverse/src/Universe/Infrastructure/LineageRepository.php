<?php
/**
 * TWIZA Universe — a place's lineage: itself and every place above it, as
 * Scope keys (« city:2153 », « province:131 », « region:5 », « country:0 »).
 * What Scope::holds() and Scope::inside() compare. Read only.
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

final class LineageRepository
{
    /** @var Db */
    private $db;

    public function __construct(?Db $db = null)
    {
        $this->db = $db ?: Db::getInstance();
    }

    /** @return string[] the lineage of one place, finest first; empty for an unknown place */
    public function of(string $level, int $id): array
    {
        $country = Scope::key(Scope::COUNTRY, 0);

        switch ($level) {
            case Scope::COUNTRY:
                return [$country];

            case Scope::REGION:
                return [Scope::key(Scope::REGION, $id), $country];

            case Scope::PROVINCE:
                $region = (int) $this->db->getValue('SELECT `id_ts_geo_region` FROM `' . _DB_PREFIX_ . 'ts_geo_province`
                     WHERE `id_ts_geo_province` = ' . $id);

                return [Scope::key(Scope::PROVINCE, $id), Scope::key(Scope::REGION, $region), $country];

            case Scope::CITY:
                $row = $this->db->getRow('SELECT `id_ts_geo_province`, `id_ts_geo_region` FROM `' . _DB_PREFIX_ . 'ts_geo_city`
                     WHERE `id_ts_geo_city` = ' . $id);

                if (!is_array($row)) {
                    return [];
                }

                return array_values(array_filter([Scope::key(Scope::CITY, $id),
                    (int) $row['id_ts_geo_province'] > 0 ? Scope::key(Scope::PROVINCE, (int) $row['id_ts_geo_province']) : '',
                    Scope::key(Scope::REGION, (int) $row['id_ts_geo_region']), $country]));

            case Scope::LOCALITY:
                $idCity = (int) $this->db->getValue('SELECT `id_ts_geo_city` FROM `' . _DB_PREFIX_ . 'ts_geo_locality`
                     WHERE `id_ts_geo_locality` = ' . $id);

                return $idCity > 0 ? array_merge([Scope::key(Scope::LOCALITY, $id)], $this->of(Scope::CITY, $idCity)) : [];
        }

        return [];
    }

    /**
     * The scope keys of a univers' places.
     *
     * @param array<int, array{level: string, id_place: int}> $places
     *
     * @return string[]
     */
    public static function keys(array $places): array
    {
        return array_map(static function (array $p): string {
            return Scope::key($p['level'], (int) $p['id_place']);
        }, $places);
    }

    /** The region a univers sits in, when all its places share one; 0 otherwise. */
    public function regionOf(array $places): int
    {
        $regions = [];

        foreach ($places as $p) {
            foreach ($this->of($p['level'], (int) $p['id_place']) as $key) {
                if (strpos($key, Scope::REGION . ':') === 0) {
                    $regions[(int) substr($key, strlen(Scope::REGION) + 1)] = true;
                }
            }
        }

        return count($regions) === 1 ? (int) array_key_first($regions) : 0;
    }
}
