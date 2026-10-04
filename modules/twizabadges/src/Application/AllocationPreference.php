<?php
/**
 * TWIZA Badges — which partners a badge prefers for a product (ADR-327 §4).
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  A PREFERENCE TIPS; IT NEVER DECIDES (owner, 2026-10-04).               │
 * │                                                                         │
 * │  A badge marked `allocation_preference` (« coopérative féminine »)     │
 * │  says its holder should be preferred when the allocator finds it        │
 * │  NEARLY as owed as the most owed partner. Fairness stays first: the     │
 * │  allocator keeps the partners within a narrow band of the best deficit  │
 * │  and prefers holders among them (a threshold, never a coefficient —     │
 * │  owner decision E-B). This class only says who holds such a badge,      │
 * │  valid, for this product; the allocator decides.                       │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * A badge may be limited to a catalogue category (`preference_category`, its
 * whole subtree): « produits du terroir » for a cooperative that grows what
 * it sells, for instance. 0 means every product.
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Badges\Application;

use Twiza\Badges\Domain\BadgeEntityType;
use Twiza\Badges\Domain\BadgePublication;

if (!defined('_PS_VERSION_')) {
    exit;
}

final class AllocationPreference
{
    /** @var \Db */
    private $db;

    public function __construct(?\Db $db = null)
    {
        $this->db = $db ?: \Db::getInstance();
    }

    /**
     * For each partner: does it hold, valid today, a preferring badge that
     * concerns this product?
     *
     * @param int[] $partnerIds
     *
     * @return array<int, bool>
     */
    public function preferred(int $idProduct, array $partnerIds): array
    {
        $partners = [];

        foreach ($partnerIds as $id) {
            if ((int) $id > 0) {
                $partners[(int) $id] = (int) $id;
            }
        }

        $out = array_fill_keys(array_keys($partners), false);

        if ($idProduct < 1 || $partners === []) {
            return $out;
        }

        $badges = $this->badgesConcerning($idProduct);

        if ($badges === []) {
            return $out;
        }

        $rows = $this->db->executeS('SELECT a.`entity_id`, b.`active`, b.`semantics`,
                    t.`id_ts_badge_attestation`, t.`withdrawn_at`, t.`expires_at`
               FROM `' . _DB_PREFIX_ . 'ts_badge_assignment` a
               JOIN `' . _DB_PREFIX_ . 'ts_badge` b ON b.`id_ts_badge` = a.`id_ts_badge`
               LEFT JOIN `' . _DB_PREFIX_ . 'ts_badge_attestation` t
                      ON t.`live_assignment_key` = a.`id_ts_badge_assignment`
              WHERE a.`entity_type` = \'' . pSQL(BadgeEntityType::COOPERATIVE) . '\'
                AND a.`entity_id` IN (' . implode(',', $partners) . ')
                AND a.`id_ts_badge` IN (' . implode(',', $badges) . ')');
        $now = date('Y-m-d H:i:s');

        foreach (is_array($rows) ? $rows : [] as $row) {
            $attestation = $row['id_ts_badge_attestation'] === null ? null
                : ['withdrawn_at' => $row['withdrawn_at'], 'expires_at' => $row['expires_at']];

            if (BadgePublication::isPublished((int) $row['active'] === 1, (string) $row['semantics'], $attestation, $now)) {
                $out[(int) $row['entity_id']] = true;
            }
        }

        return $out;
    }

    /**
     * The active preferring badges whose category (and its subtree) holds
     * this product, or that concern every product.
     *
     * @return int[]
     */
    private function badgesConcerning(int $idProduct): array
    {
        $rows = $this->db->executeS('SELECT DISTINCT b.`id_ts_badge`
               FROM `' . _DB_PREFIX_ . 'ts_badge` b
               LEFT JOIN `' . _DB_PREFIX_ . 'category` scope ON scope.`id_category` = b.`preference_category`
              WHERE b.`active` = 1 AND b.`allocation_preference` = 1
                AND (b.`preference_category` = 0 OR EXISTS (
                     SELECT 1 FROM `' . _DB_PREFIX_ . 'category_product` cp
                       JOIN `' . _DB_PREFIX_ . 'category` c ON c.`id_category` = cp.`id_category`
                      WHERE cp.`id_product` = ' . (int) $idProduct . '
                        AND c.`nleft` >= scope.`nleft` AND c.`nright` <= scope.`nright`))');

        return array_map('intval', array_column(is_array($rows) ? $rows : [], 'id_ts_badge'));
    }
}
