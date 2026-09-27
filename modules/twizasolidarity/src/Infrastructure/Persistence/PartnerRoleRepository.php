<?php
/**
 * TWIZA Solidarity — what makes the three roles that supply nothing readable.
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  TWO FACTS, BOTH ASKED FOR BY Profils Twiza.xlsx ITSELF.               │
 * │                                                                        │
 * │  « enregistrer l'origine du référencement »                            │
 * │      ts_cooperative.referred_by_partner_id / referred_at               │
 * │  the partner who runs a point when TWIZA does not                      │
 * │      ts_sales_point.operator_partner_id                                │
 * │                                                                        │
 * │  Nothing here counts money. A référenceur sees the partners it         │
 * │  brought and where each one stands; a vendeur exposant or an           │
 * │  exploitant sees its point and what is on its shelves. Their pay is    │
 * │  the commission the owner deferred, and no column here anticipates it. │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Solidarity\Infrastructure\Persistence;

use Db;
use Twiza\Solidarity\Domain\Cooperative\PartnerKind;

if (!defined('_PS_VERSION_')) {
    exit;
}

final class PartnerRoleRepository
{
    /** @var Db */
    private $db;

    public function __construct(?Db $db = null)
    {
        $this->db = $db ?: Db::getInstance();
    }

    public function kindOf(int $idPartner): string
    {
        return $idPartner < 1 ? '' : (string) $this->db->getValue(
            'SELECT `partner_kind` FROM `' . _DB_PREFIX_ . 'ts_cooperative`
              WHERE `id_ts_cooperative` = ' . (int) $idPartner);
    }

    /**
     * Partners of some kinds, for a dropdown.
     *
     * @param string[] $kinds
     *
     * @return array<int, array{id: int, name: string}>
     */
    public function partnersOfKinds(array $kinds, int $idLang): array
    {
        $kinds = array_values(array_filter($kinds, [PartnerKind::class, 'isValid']));

        if ($kinds === []) {
            return [];
        }

        $rows = $this->db->executeS(
            'SELECT c.`id_ts_cooperative` AS `id`,
                    COALESCE(NULLIF(TRIM(cl.`display_name`), \'\'), c.`legal_name`) AS `name`
               FROM `' . _DB_PREFIX_ . 'ts_cooperative` c
               LEFT JOIN `' . _DB_PREFIX_ . 'ts_cooperative_lang` cl
                      ON cl.`id_ts_cooperative` = c.`id_ts_cooperative` AND cl.`id_lang` = ' . (int) $idLang . '
              WHERE c.`partner_kind` IN (\'' . implode('\', \'', array_map('pSQL', $kinds)) . '\')
              ORDER BY `name` ASC');

        return is_array($rows) ? $rows : [];
    }

    /** @return array{id: int, at: ?string} who referred this partner, and when */
    public function referrerOf(int $idPartner): array
    {
        $row = $this->db->getRow(
            'SELECT `referred_by_partner_id`, `referred_at` FROM `' . _DB_PREFIX_ . 'ts_cooperative`
              WHERE `id_ts_cooperative` = ' . (int) $idPartner);

        return ['id' => (int) ($row['referred_by_partner_id'] ?? 0), 'at' => $row['referred_at'] ?? null];
    }

    /**
     * Record who referred a partner. `referred_at` moves only when the
     * référenceur CHANGES: saving the same answer twice must not rewrite when
     * the referral happened.
     */
    public function setReferrer(int $idPartner, int $idReferrer): bool
    {
        $current = $this->referrerOf($idPartner);

        if ($current['id'] === $idReferrer) {
            return true;
        }

        return (bool) $this->db->update('ts_cooperative', [
            'referred_by_partner_id' => $idReferrer > 0 ? $idReferrer : null,
            'referred_at' => $idReferrer > 0 ? date('Y-m-d H:i:s') : null,
            'updated_at' => date('Y-m-d H:i:s'),
        ], '`id_ts_cooperative` = ' . (int) $idPartner, 1, true);
    }

    /**
     * The partners a référenceur brought, and where each one stands — the
     * whole content of its space.
     *
     * @return array<int, array<string, mixed>>
     */
    public function referralsOf(int $idReferrer, int $idLang): array
    {
        $rows = $this->db->executeS(
            'SELECT c.`id_ts_cooperative` AS `id`,
                    COALESCE(NULLIF(TRIM(cl.`display_name`), \'\'), c.`legal_name`) AS `name`,
                    c.`partner_kind`, c.`status`, c.`verification_status`, c.`active`, c.`referred_at`,
                    (SELECT COUNT(*) FROM `' . _DB_PREFIX_ . 'ts_cooperative_product_offer` o
                      WHERE o.`id_ts_cooperative` = c.`id_ts_cooperative`
                        AND o.`status` = \'approved\') AS `approved_offers`
               FROM `' . _DB_PREFIX_ . 'ts_cooperative` c
               LEFT JOIN `' . _DB_PREFIX_ . 'ts_cooperative_lang` cl
                      ON cl.`id_ts_cooperative` = c.`id_ts_cooperative` AND cl.`id_lang` = ' . (int) $idLang . '
              WHERE c.`referred_by_partner_id` = ' . (int) $idReferrer . '
              ORDER BY c.`referred_at` DESC, c.`id_ts_cooperative` DESC');

        return is_array($rows) ? $rows : [];
    }

    public function countReferrals(int $idReferrer): int
    {
        return (int) $this->db->getValue(
            'SELECT COUNT(*) FROM `' . _DB_PREFIX_ . 'ts_cooperative`
              WHERE `referred_by_partner_id` = ' . (int) $idReferrer);
    }

    /**
     * Every sales point with the partner that runs it, if any — for the
     * employee choosing a point for a vendeur exposant or an exploitant.
     *
     * @return array<int, array<string, mixed>>
     */
    public function salesPoints(int $idLang): array
    {
        $rows = $this->db->executeS(
            'SELECT sp.`id_ts_sales_point` AS `id`, sp.`code`, sp.`point_type`, sp.`operator_partner_id`,
                    COALESCE(NULLIF(TRIM(spl.`name`), \'\'), sp.`legal_name`, sp.`code`) AS `name`
               FROM `' . _DB_PREFIX_ . 'ts_sales_point` sp
               LEFT JOIN `' . _DB_PREFIX_ . 'ts_sales_point_lang` spl
                      ON spl.`id_ts_sales_point` = sp.`id_ts_sales_point` AND spl.`id_lang` = ' . (int) $idLang . '
              ORDER BY `name` ASC');

        return is_array($rows) ? $rows : [];
    }

    /**
     * Name the partner that runs a point, or give it back to TWIZA (0).
     *
     * One operator per point; a partner may run several points.
     */
    public function setPointOperator(int $idSalesPoint, int $idPartner): bool
    {
        return (bool) $this->db->update('ts_sales_point', [
            'operator_partner_id' => $idPartner > 0 ? $idPartner : null,
            'updated_at' => date('Y-m-d H:i:s'),
        ], '`id_ts_sales_point` = ' . (int) $idSalesPoint, 1, true);
    }

    /**
     * The points a partner runs.
     *
     * @return array<int, array<string, mixed>>
     */
    public function pointsRunBy(int $idPartner, int $idLang): array
    {
        if ($idPartner < 1) {
            return [];
        }

        $rows = $this->db->executeS(
            'SELECT sp.`id_ts_sales_point` AS `id`, sp.`code`, sp.`point_type`, sp.`status`, sp.`active`,
                    sp.`address_line1`,
                    COALESCE(NULLIF(TRIM(spl.`name`), \'\'), sp.`legal_name`, sp.`code`) AS `name`,
                    ctl.`name` AS `city_name`
               FROM `' . _DB_PREFIX_ . 'ts_sales_point` sp
               LEFT JOIN `' . _DB_PREFIX_ . 'ts_sales_point_lang` spl
                      ON spl.`id_ts_sales_point` = sp.`id_ts_sales_point` AND spl.`id_lang` = ' . (int) $idLang . '
               LEFT JOIN `' . _DB_PREFIX_ . 'ts_geo_city_lang` ctl
                      ON ctl.`id_ts_geo_city` = sp.`id_ts_geo_city` AND ctl.`id_lang` = ' . (int) $idLang . '
              WHERE sp.`operator_partner_id` = ' . (int) $idPartner . '
              ORDER BY `name` ASC');

        return is_array($rows) ? $rows : [];
    }

    /**
     * Counter sales completed at a point over the last N days — a COUNT, and
     * the date of the last one. No amount: what those sales were worth is the
     * commission conversation the owner deferred.
     *
     * @return array{count: int, last: ?string}
     */
    public function counterSalesAt(int $idSalesPoint, int $days = 30): array
    {
        $row = $this->db->getRow(
            'SELECT COUNT(*) AS `n`, MAX(f.`completed_at`) AS `last`
               FROM `' . _DB_PREFIX_ . 'ts_order_fulfillment` f
               INNER JOIN `' . _DB_PREFIX_ . 'ts_order_context` oc
                       ON oc.`id_ts_order_context` = f.`id_ts_order_context`
              WHERE f.`id_ts_sales_point` = ' . (int) $idSalesPoint . '
                AND oc.`sales_channel` = \'pos_counter\'
                AND f.`completed_at` IS NOT NULL
                AND f.`completed_at` >= DATE_SUB(NOW(), INTERVAL ' . max(1, (int) $days) . ' DAY)');

        return ['count' => (int) ($row['n'] ?? 0), 'last' => $row['last'] ?? null];
    }
}
