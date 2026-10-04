<?php
/**
 * TWIZA Badges — who may supply a product that carries a gating badge (ADR-327 §4).
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  TWO PRODUCTS, TWO COMPETITIONS.                                        │
 * │                                                                         │
 * │  « Huile d'argan — certifiée ONSSA » and « Huile d'argan » are two      │
 * │  products. The first carries CERT-ONSSA, a badge marked `gates_         │
 * │  suppliers`: only a partner that holds CERT-ONSSA, VALID TODAY, may      │
 * │  supply it. That is what makes the badge on the product true for every  │
 * │  order, whoever makes it.                                               │
 * │                                                                         │
 * │  This class ANSWERS; it refuses nothing itself. The module that owns    │
 * │  each decision — a supply call, an offer's approval, a receipt, the     │
 * │  allocator — asks it and acts (§3: the badge proves, the owner of a     │
 * │  decision decides). A product that carries no gating badge admits      │
 * │  everyone, exactly as before.                                           │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * A partner's badge counts when it is PUBLISHED by the one rule that says so,
 * BadgePublication: a description once assigned, a claim while its
 * verification is live and not past its end date. So a certificate that
 * expires suspends its holder here by itself, and a renewal restores it.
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

final class SupplierGate
{
    public const REFUSAL = 'This product may only be supplied by a partner holding its certificate, valid today.';

    /** @var \Db */
    private $db;

    /** @var array<int, array<int, string>> product => [id_ts_badge => code] */
    private $requirements = [];

    public function __construct(?\Db $db = null)
    {
        $this->db = $db ?: \Db::getInstance();
    }

    /**
     * The gating badges this product carries.
     *
     * @return array<int, string> id_ts_badge => code
     */
    public function requirementsOf(int $idProduct): array
    {
        if ($idProduct < 1) {
            return [];
        }

        if (!isset($this->requirements[$idProduct])) {
            $rows = $this->db->executeS('SELECT b.`id_ts_badge`, b.`code`
                   FROM `' . _DB_PREFIX_ . 'ts_badge_assignment` a
                   JOIN `' . _DB_PREFIX_ . 'ts_badge` b ON b.`id_ts_badge` = a.`id_ts_badge`
                  WHERE a.`entity_type` = \'' . pSQL(BadgeEntityType::PRODUCT) . '\'
                    AND a.`entity_id` = ' . (int) $idProduct . '
                    AND b.`active` = 1 AND b.`gates_suppliers` = 1
                  ORDER BY b.`id_ts_badge`');
            $this->requirements[$idProduct] = [];

            foreach (is_array($rows) ? $rows : [] as $row) {
                $this->requirements[$idProduct][(int) $row['id_ts_badge']] = (string) $row['code'];
            }
        }

        return $this->requirements[$idProduct];
    }

    /**
     * For each partner: may it supply this product? True for every partner
     * when the product carries no gating badge.
     *
     * @param int[] $partnerIds
     *
     * @return array<int, bool>
     */
    public function admitted(int $idProduct, array $partnerIds): array
    {
        $out = [];

        foreach ($this->missing($idProduct, $partnerIds) as $idPartner => $codes) {
            $out[$idPartner] = $codes === [];
        }

        return $out;
    }

    /** Why this partner may not supply this product, or ''. */
    public function refusal(int $idProduct, int $idPartner): string
    {
        $missing = $this->missing($idProduct, [$idPartner]);

        return ($missing[$idPartner] ?? []) === [] ? '' : self::REFUSAL;
    }

    /**
     * The gating badges each partner lacks — or no longer holds validly.
     *
     * @param int[] $partnerIds
     *
     * @return array<int, string[]> partner => codes it lacks
     */
    public function missing(int $idProduct, array $partnerIds): array
    {
        $partners = [];

        foreach ($partnerIds as $id) {
            if ((int) $id > 0) {
                $partners[(int) $id] = (int) $id;
            }
        }

        $required = $this->requirementsOf($idProduct);
        $out = [];

        foreach ($partners as $id) {
            $out[$id] = [];
        }

        if ($required === [] || $partners === []) {
            return $out;
        }

        /* Each partner's assignment of each required badge, with its LIVE
           verification if it has one (`live_assignment_key` is set exactly
           while it is not withdrawn). */
        $rows = $this->db->executeS('SELECT a.`entity_id`, b.`id_ts_badge`, b.`active`, b.`semantics`,
                    t.`id_ts_badge_attestation`, t.`withdrawn_at`, t.`expires_at`
               FROM `' . _DB_PREFIX_ . 'ts_badge_assignment` a
               JOIN `' . _DB_PREFIX_ . 'ts_badge` b ON b.`id_ts_badge` = a.`id_ts_badge`
               LEFT JOIN `' . _DB_PREFIX_ . 'ts_badge_attestation` t
                      ON t.`live_assignment_key` = a.`id_ts_badge_assignment`
              WHERE a.`entity_type` = \'' . pSQL(BadgeEntityType::COOPERATIVE) . '\'
                AND a.`entity_id` IN (' . implode(',', $partners) . ')
                AND a.`id_ts_badge` IN (' . implode(',', array_keys($required)) . ')');
        $now = date('Y-m-d H:i:s');
        $held = [];

        foreach (is_array($rows) ? $rows : [] as $row) {
            $attestation = $row['id_ts_badge_attestation'] === null ? null
                : ['withdrawn_at' => $row['withdrawn_at'], 'expires_at' => $row['expires_at']];

            if (BadgePublication::isPublished((int) $row['active'] === 1, (string) $row['semantics'], $attestation, $now)) {
                $held[(int) $row['entity_id']][(int) $row['id_ts_badge']] = true;
            }
        }

        foreach ($partners as $id) {
            foreach ($required as $idBadge => $code) {
                if (empty($held[$id][$idBadge])) {
                    $out[$id][] = $code;
                }
            }
        }

        return $out;
    }
}
