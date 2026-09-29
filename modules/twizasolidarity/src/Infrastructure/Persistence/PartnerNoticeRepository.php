<?php
/**
 * TWIZA Solidarity — the news a partner is owed, read from what happened
 * (ADR-300).
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  NO NOTIFICATION IS WRITTEN ANYWHERE.                                  │
 * │                                                                        │
 * │  A decision on a proposal already has a `decided_at`; a request to     │
 * │  supply already has a `created_at`; a reply already is a row. Reading  │
 * │  them is the news. Writing a second « notification » row beside each   │
 * │  would mean every service that decides something must also remember   │
 * │  to announce it — and the one that forgets makes the feed lie by       │
 * │  omission. This class adds nothing to any of those services.           │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * Every query carries the partner in its WHERE clause, from the resolved
 * context. Each source is capped, so a busy partner costs a bounded read.
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Solidarity\Infrastructure\Persistence;

use Db;

if (!defined('_PS_VERSION_')) {
    exit;
}

final class PartnerNoticeRepository
{
    public const SEEN = 'ts_partner_notice_seen';

    /** @var Db */
    private $db;

    public function __construct(?Db $db = null)
    {
        $this->db = $db ?: Db::getInstance();
    }

    /** TWIZA's decisions on the partner's proposed changes to its offers. */
    public function revisionDecisions(int $idPartner, string $since, int $limit): array
    {
        return $this->rows(
            'SELECT `code` AS `ref`, `revision_status` AS `state`, `decided_at` AS `at`
               FROM `' . _DB_PREFIX_ . 'ts_cooperative_product_offer_revision`
              WHERE `id_ts_cooperative` = ' . (int) $idPartner . '
                AND `decided_at` IS NOT NULL AND `decided_at` >= \'' . pSQL($since) . '\'
              ORDER BY `decided_at` DESC LIMIT ' . (int) $limit);
    }

    /** TWIZA's answers on the products the partner proposed. */
    public function proposalDecisions(int $idPartner, string $since, int $limit): array
    {
        return $this->rows(
            'SELECT `proposed_name` AS `ref`, `status` AS `state`,
                    COALESCE(`materialized_at`, `reviewed_at`) AS `at`
               FROM `' . _DB_PREFIX_ . 'ts_product_proposal`
              WHERE `id_ts_cooperative` = ' . (int) $idPartner . '
                AND COALESCE(`materialized_at`, `reviewed_at`) >= \'' . pSQL($since) . '\'
              ORDER BY `at` DESC LIMIT ' . (int) $limit);
    }

    /**
     * New requests to supply. The product is named; the buyer never is —
     * the same columns the orders section already reads (SSP2_PRIVACY §2).
     */
    public function supplyRequests(int $idPartner, int $idLang, string $since, int $limit): array
    {
        return $this->rows(
            'SELECT COALESCE(pl.`name`, \'\') AS `ref`, a.`assigned_quantity` AS `quantity`,
                    a.`created_at` AS `at`
               FROM `' . _DB_PREFIX_ . 'ts_order_line_assignment` a
               LEFT JOIN `' . _DB_PREFIX_ . 'product_lang` pl
                      ON pl.`id_product` = a.`id_product` AND pl.`id_lang` = ' . (int) $idLang . '
                     AND pl.`id_shop` = ' . (int) \Context::getContext()->shop->id . '
              WHERE a.`id_ts_cooperative` = ' . (int) $idPartner . '
                AND a.`id_supersedes` IS NULL
                AND a.`created_at` >= \'' . pSQL($since) . '\'
              ORDER BY a.`created_at` DESC LIMIT ' . (int) $limit);
    }

    /** Dispatches TWIZA has counted, in full or in part. */
    public function dispatchesCounted(int $idPartner, string $since, int $limit): array
    {
        return $this->rows(
            'SELECT `code` AS `ref`, `status` AS `state`, COALESCE(`arrived_at`, `updated_at`) AS `at`
               FROM `' . _DB_PREFIX_ . 'ts_stock_shipment`
              WHERE `id_ts_cooperative` = ' . (int) $idPartner . '
                AND `status` IN (\'completed\', \'partially_received\')
                AND COALESCE(`arrived_at`, `updated_at`) >= \'' . pSQL($since) . '\'
              ORDER BY `at` DESC LIMIT ' . (int) $limit);
    }

    /** What TWIZA wrote, in any conversation of this partner. */
    public function twizaMessages(int $idPartner, string $since, int $limit): array
    {
        return $this->rows(
            'SELECT t.`subject` AS `ref`, t.`thread_kind` AS `state`, t.`id_ts_partner_thread` AS `thread`,
                    m.`created_at` AS `at`
               FROM `' . _DB_PREFIX_ . PartnerThreadRepository::MESSAGES . '` m
               JOIN `' . _DB_PREFIX_ . PartnerThreadRepository::THREADS . '` t
                 ON t.`id_ts_partner_thread` = m.`id_ts_partner_thread`
              WHERE t.`id_ts_cooperative` = ' . (int) $idPartner . '
                AND m.`author_side` = \'twiza\'
                AND m.`created_at` >= \'' . pSQL($since) . '\'
              ORDER BY m.`created_at` DESC LIMIT ' . (int) $limit);
    }

    /**
     * For a référenceur: the partners it brought, when TWIZA registered each
     * and when each became active. Names only — the referrals section shows
     * the same.
     */
    public function referralEvents(int $idPartner, int $idLang, string $since, int $limit): array
    {
        $name = 'COALESCE(NULLIF(TRIM(cl.`display_name`), \'\'), c.`legal_name`)';
        $from = ' FROM `' . _DB_PREFIX_ . 'ts_cooperative` c
               LEFT JOIN `' . _DB_PREFIX_ . 'ts_cooperative_lang` cl
                      ON cl.`id_ts_cooperative` = c.`id_ts_cooperative` AND cl.`id_lang` = ' . (int) $idLang . '
              WHERE c.`referred_by_partner_id` = ' . (int) $idPartner;

        return $this->rows(
            '(SELECT ' . $name . ' AS `ref`, \'recorded\' AS `state`, c.`referred_at` AS `at`' . $from . '
                AND c.`referred_at` >= \'' . pSQL($since) . '\')
             UNION ALL
             (SELECT ' . $name . ' AS `ref`, \'activated\' AS `state`, c.`activated_at` AS `at`' . $from . '
                AND c.`activated_at` >= \'' . pSQL($since) . '\')
             ORDER BY `at` DESC LIMIT ' . (int) $limit);
    }

    /**
     * Whose turn it is on everything a supplier has in flight — one row, one
     * query, the partner in every sub-select.
     *
     * @return array<string, int>
     */
    public function pendingCounts(int $idPartner): array
    {
        $p = _DB_PREFIX_;
        $id = (int) $idPartner;
        $row = $this->db->getRow(
            'SELECT
               (SELECT COUNT(*) FROM `' . $p . 'ts_cooperative_product_offer_revision`
                 WHERE `id_ts_cooperative` = ' . $id . ' AND `revision_status` = \'draft\') AS `revisions_draft`,
               (SELECT COUNT(*) FROM `' . $p . 'ts_cooperative_product_offer_revision`
                 WHERE `id_ts_cooperative` = ' . $id . ' AND `revision_status` = \'submitted\') AS `revisions_waiting`,
               (SELECT COUNT(*) FROM `' . $p . 'ts_product_proposal`
                 WHERE `id_ts_cooperative` = ' . $id . ' AND `status` IN (\'draft\', \'changes_requested\')) AS `proposals_yours`,
               (SELECT COUNT(*) FROM `' . $p . 'ts_product_proposal`
                 WHERE `id_ts_cooperative` = ' . $id . ' AND `status` IN (\'submitted\', \'under_review\', \'approved\')) AS `proposals_waiting`,
               (SELECT COUNT(*) FROM `' . $p . 'ts_stock_shipment`
                 WHERE `id_ts_cooperative` = ' . $id . '
                   AND `status` IN (\'expected\', \'in_transit\', \'arrived\', \'receiving\')) AS `dispatches_waiting`');

        $out = [];

        foreach (['revisions_draft', 'revisions_waiting', 'proposals_yours', 'proposals_waiting', 'dispatches_waiting'] as $key) {
            $out[$key] = (int) ($row[$key] ?? 0);
        }

        return $out;
    }

    /* ═══════════════════════ Until when it was read ═══════════════════════ */

    public function seenUntil(int $idCustomer, int $idPartner): ?string
    {
        $value = $this->db->getValue(
            'SELECT `seen_until` FROM `' . _DB_PREFIX_ . self::SEEN . '`
              WHERE `id_customer` = ' . (int) $idCustomer . ' AND `id_ts_cooperative` = ' . (int) $idPartner);

        return $value ? (string) $value : null;
    }

    /** Only ever forward: a stale page posting late cannot un-read the news. */
    public function markSeen(int $idCustomer, int $idPartner, string $until): bool
    {
        if ($idCustomer < 1 || $idPartner < 1) {
            return false;
        }

        return (bool) $this->db->execute(
            'INSERT INTO `' . _DB_PREFIX_ . self::SEEN . '` (`id_customer`, `id_ts_cooperative`, `seen_until`)
             VALUES (' . (int) $idCustomer . ', ' . (int) $idPartner . ', \'' . pSQL($until) . '\')
             ON DUPLICATE KEY UPDATE `seen_until` = GREATEST(`seen_until`, VALUES(`seen_until`))');
    }

    /** @return array<int, array<string, mixed>> */
    private function rows(string $sql): array
    {
        $rows = $this->db->executeS($sql);

        return is_array($rows) ? $rows : [];
    }
}
