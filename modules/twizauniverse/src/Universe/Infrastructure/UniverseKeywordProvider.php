<?php
/**
 * TWIZA Universe — what twizakeywords needs to know about the univers.
 *
 * The CPS hands search words down from a univers (« Tissage Zemmour –
 * Khémisset → Zemmour ; Khémisset … »). twizakeywords keeps the words; the
 * univers and who belongs to each are this module's, so this module answers:
 * which univers exist (« Maroc », the root, holds everything and hands down
 * nothing) and which ACTIVE products each holds.
 *
 * Returned from `hookActionTwizaKeywordSources`, loaded only when
 * twizakeywords asks.
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Universe\Universe\Infrastructure;

use Twiza\Keywords\Extension\KeywordSourceProvider;

if (!defined('_PS_VERSION_')) {
    exit;
}

final class UniverseKeywordProvider implements KeywordSourceProvider
{
    public const TYPE = 'universe';

    public function types(int $idLang): array
    {
        $module = \Module::getInstanceByName('twizauniverse');

        return [self::TYPE => $module ? $module->t('Univers') : 'Univers'];
    }

    public function sources(string $type, int $idLang): array
    {
        if ($type !== self::TYPE) {
            return [];
        }

        $out = [];

        foreach ((new UniverseRepository())->all($idLang) as $row) {
            if ((int) $row['is_root'] !== 1) {
                $out[(int) $row['id_ts_universe']] = (string) $row['name'] . ((int) $row['active'] === 1 ? '' : ' (—)');
            }
        }

        return $out;
    }

    public function members(string $type, array $sourceIds, ?array $productIds): array
    {
        $ids = array_filter(array_map('intval', $sourceIds));

        if ($type !== self::TYPE || $ids === []) {
            return [];
        }

        $P = _DB_PREFIX_;
        $rows = \Db::getInstance()->executeS('SELECT up.`id_product`, up.`id_ts_universe`
              FROM `' . $P . 'ts_universe_product` up
              JOIN `' . $P . 'ts_universe` u ON u.`id_ts_universe` = up.`id_ts_universe` AND u.`is_root` = 0
              JOIN `' . $P . 'product` p ON p.`id_product` = up.`id_product` AND p.`active` = 1
             WHERE up.`id_ts_universe` IN (' . implode(', ', $ids) . ')'
            . ($productIds === null ? '' : ' AND up.`id_product` IN (' . (implode(', ', array_map('intval', $productIds)) ?: '0') . ')'));
        $out = [];

        foreach (is_array($rows) ? $rows : [] as $r) {
            $out[(int) $r['id_product']][] = (int) $r['id_ts_universe'];
        }

        return $out;
    }
}
