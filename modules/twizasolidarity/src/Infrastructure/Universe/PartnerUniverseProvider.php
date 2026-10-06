<?php
/**
 * TWIZA Solidarity — what twizauniverse needs to know about partners.
 *
 * twizauniverse owns the univers and the geography. A partner, its offers and
 * its sales points are this module's, so this module answers for them — and
 * applies its own rules before it does:
 *
 *   · A PARTNER COUNTS WHEN IT IS approved and active, and NOT a
 *     demonstration partner — a univers page is public, and a demo partner
 *     never is (ADR-303);
 *   · AN OFFER COUNTS WHEN IT IS approved or draft (§4). Archived,
 *     suspended and under-review offers do not;
 *   · WHERE A PARTNER STANDS: its city, and the province and region that
 *     CITY belongs to — the partner's own province/region columns only when
 *     it has no city.
 *
 * Returned from `hookActionTwizaUniversePartners`, the same way
 * PartnerBadgeProvider answers twizabadges.
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Solidarity\Infrastructure\Universe;

use Twiza\Solidarity\Domain\Cooperative\PublicVisibility;
use Twiza\Universe\Extension\PartnerProvider;

if (!defined('_PS_VERSION_')) {
    exit;
}

final class PartnerUniverseProvider implements PartnerProvider
{
    /** The offer states that count. */
    public const OFFER_STATES = ['approved', 'draft'];

    /** The geography columns a partner and a sales point carry, by level. */
    private const COLUMNS = ['region' => 'id_ts_geo_region', 'province' => 'id_ts_geo_province', 'city' => 'id_ts_geo_city'];

    /** A public partner, and where it stands (aliases co, gc). */
    private static function publicPartners(): string
    {
        $P = _DB_PREFIX_;

        return ' FROM `' . $P . 'ts_cooperative` co
              LEFT JOIN `' . $P . 'ts_geo_city` gc ON gc.`id_ts_geo_city` = co.`id_ts_geo_city`
             WHERE co.`active` = 1 AND co.`status` = \'approved\'' . PublicVisibility::notDemoSql('co');
    }

    private const PLACE = 'COALESCE(gc.`id_ts_geo_region`, co.`id_ts_geo_region`, 0) AS id_region,
                    COALESCE(gc.`id_ts_geo_province`, co.`id_ts_geo_province`, 0) AS id_province,
                    IFNULL(co.`id_ts_geo_city`, 0) AS id_city';

    public function supply(): array
    {
        $P = _DB_PREFIX_;
        $states = implode(', ', array_map(static function (string $s): string {
            return '\'' . pSQL($s) . '\'';
        }, self::OFFER_STATES));

        $rows = \Db::getInstance()->executeS(
            'SELECT DISTINCT o.`id_product`, co.`id_ts_cooperative` AS id_partner,
                    COALESCE(NULLIF(co.`display_name_fallback`, \'\'), co.`legal_name`, co.`code`) AS partner,
                    ' . self::PLACE . '
               FROM `' . $P . 'ts_cooperative_product_offer` o
               JOIN `' . $P . 'product` p ON p.`id_product` = o.`id_product`
               JOIN `' . $P . 'ts_cooperative` co ON co.`id_ts_cooperative` = o.`id_ts_cooperative`
               LEFT JOIN `' . $P . 'ts_geo_city` gc ON gc.`id_ts_geo_city` = co.`id_ts_geo_city`
              WHERE o.`status` IN (' . $states . ')
                AND co.`active` = 1 AND co.`status` = \'approved\'' . PublicVisibility::notDemoSql('co') . '
              ORDER BY o.`id_product`, co.`id_ts_cooperative`');

        return is_array($rows) ? $rows : [];
    }

    public function partners(): array
    {
        $rows = \Db::getInstance()->executeS('SELECT co.`id_ts_cooperative` AS id_partner, ' . self::PLACE
            . self::publicPartners() . ' ORDER BY co.`id_ts_cooperative`');

        return is_array($rows) ? $rows : [];
    }

    /** Every partner and every sales point standing on the place, public or not: a row points at it. */
    public function usage(string $level, int $idPlace): array
    {
        $column = self::COLUMNS[$level] ?? null;

        if ($column === null || $idPlace <= 0) {
            return [];
        }

        $db = \Db::getInstance();
        $out = [];

        foreach (['cooperatives' => 'ts_cooperative', 'sales_points' => 'ts_sales_point'] as $label => $table) {
            $out[$label] = (int) $db->getValue('SELECT COUNT(*) FROM `' . _DB_PREFIX_ . $table
                . '` WHERE `' . $column . '` = ' . $idPlace);
        }

        return $out;
    }
}
