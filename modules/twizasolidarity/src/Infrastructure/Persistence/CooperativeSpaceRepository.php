<?php
/**
 * TWIZA Solidarity — the only reads the cooperative space is allowed to make.
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  EVERY METHOD TAKES `int $idCooperative` AS ITS FIRST ARGUMENT, AND     │
 * │  EVERY METHOD RETURNS NOTHING WHEN IT IS ZERO.                          │
 * │                                                                         │
 * │  There is no unscoped reader here and no argument that can be omitted.  │
 * │  A caller cannot forget the tenant, because there is no call shape      │
 * │  without it.                                                            │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * WHY A SEPARATE REPOSITORY RATHER THAN REUSING THE BACK-OFFICE ONES
 *
 * `OfferRepository::search()`, `AvailabilityRepository::allTrackedBalances()`
 * and the rest are correct for the back office, where seeing everything is the
 * point. Calling one of them from a cooperative-facing controller and filtering
 * afterwards would put the tenant boundary in the caller — which is exactly
 * where SSP-1 decided it must never live.
 *
 * So the SSP surface gets its own reads, and they are the only ones it may
 * call. Topic 601 asserts the front controller reaches no other repository.
 *
 * WHAT IS DELIBERATELY NOT HERE
 *
 * No method returns a competitor's price, capacity, stock or offer status. No
 * method returns a count of cooperatives, offers or products beyond the
 * caller's own — a cooperative cannot learn how many others exist from
 * anything in this file (SSP2_PRIVACY.md).
 *
 * No method writes. There is no INSERT, UPDATE or DELETE in this class, and
 * topic 602 asserts it.
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Solidarity\Infrastructure\Persistence;

use Twiza\Solidarity\Domain\Offer\OfferSupplyEligibility;

final class CooperativeSpaceRepository
{
    /** @var \Db */
    private $db;

    public function __construct(?\Db $db = null)
    {
        $this->db = $db ?: \Db::getInstance();
    }

    /**
     * The cooperative's own record, with its geography resolved for display.
     *
     * Only the fields SSP2_PRIVACY.md marks SAFE_FOR_COOPERATIVE. Notably
     * absent: `notes_internal`, `external_source`, `external_id` — internal
     * bookkeeping the cooperative has no use for and TWIZA has no reason to
     * publish.
     *
     * @return array<string, mixed>|null
     */
    public function profile(int $idCooperative, int $idLang): ?array
    {
        if ($idCooperative < 1) {
            return null;
        }

        $rows = $this->db->executeS(
            'SELECT c.`id_ts_cooperative`, c.`code`, c.`legal_name`, c.`display_name_fallback`,
                    c.`status`, c.`verification_status`, c.`active`, c.`created_at`,
                    c.`partner_kind`,
                    cl.`display_name`,
                    rl.`name` AS `region_name`,
                    pl.`name` AS `province_name`,
                    ctl.`name` AS `city_name`
             FROM `' . _DB_PREFIX_ . CooperativeRepository::TABLE . '` c
             LEFT JOIN `' . _DB_PREFIX_ . CooperativeRepository::TABLE_LANG . '` cl
                 ON cl.`id_ts_cooperative` = c.`id_ts_cooperative` AND cl.`id_lang` = ' . (int) $idLang . '
             LEFT JOIN `' . _DB_PREFIX_ . 'ts_geo_region_lang` rl
                 ON rl.`id_ts_geo_region` = c.`id_ts_geo_region` AND rl.`id_lang` = ' . (int) $idLang . '
             LEFT JOIN `' . _DB_PREFIX_ . 'ts_geo_province_lang` pl
                 ON pl.`id_ts_geo_province` = c.`id_ts_geo_province` AND pl.`id_lang` = ' . (int) $idLang . '
             LEFT JOIN `' . _DB_PREFIX_ . 'ts_geo_city_lang` ctl
                 ON ctl.`id_ts_geo_city` = c.`id_ts_geo_city` AND ctl.`id_lang` = ' . (int) $idLang . '
             WHERE c.`id_ts_cooperative` = ' . (int) $idCooperative
        );

        return is_array($rows) && $rows !== [] ? $rows[0] : null;
    }

    /**
     * The cooperative's own offers.
     *
     * `product_active` comes back alongside `eligibility_status` because they
     * are different claims and SSP-2 must not merge them. A recorded
     * `eligible` on a product TWIZA has deactivated is a stale record, not a
     * live capability — the domain fix is ADR-208 and belongs to SSP-3, but
     * telling the cooperative it can currently supply something it cannot
     * would be a false statement made today (§24).
     *
     * @return array<int, array<string, mixed>>
     */
    public function offers(int $idCooperative, int $idLang, int $limit = 200, int $offset = 0): array
    {
        if ($idCooperative < 1) {
            return [];
        }

        /* The SELECT below aliases the factual row shape
           `OfferSupplyEligibility` requires, under exactly its names.
           Duplicating the offer columns under a second alias is deliberate:
           the display code reads `status`, the policy reads `offer_status`,
           and a query that renamed one for the other would break the other
           silently. */
        $rows = $this->db->executeS(
            'SELECT o.`id_ts_cooperative_product_offer`, o.`code`, o.`id_product`,
                    o.`id_product_attribute`, o.`purchase_price`, o.`currency_iso`,
                    o.`minimum_quantity`, o.`maximum_quantity`,
                    o.`preparation_days_min`, o.`preparation_days_max`,
                    o.`production_capacity_quantity`, o.`production_capacity_period`,
                    o.`default_supply_mode`, o.`status`, o.`eligibility_status`,
                    o.`active`, o.`updated_at`,
                    pl.`name` AS `product_name`,
                    o.`active` AS `offer_active`,
                    o.`status` AS `offer_status`,
                    o.`eligibility_status` AS `offer_eligibility_status`,
                    c.`active` AS `cooperative_active`,
                    c.`status` AS `cooperative_status`,
                    c.`verification_status` AS `cooperative_verification_status`,
                    p.`id_product` AS `product_found`,
                    p.`active` AS `product_active`
             FROM `' . _DB_PREFIX_ . 'ts_cooperative_product_offer` o
             LEFT JOIN `' . _DB_PREFIX_ . CooperativeRepository::TABLE . '` c
                 ON c.`id_ts_cooperative` = o.`id_ts_cooperative`
             LEFT JOIN `' . _DB_PREFIX_ . 'product` p ON p.`id_product` = o.`id_product`
             LEFT JOIN `' . _DB_PREFIX_ . 'product_lang` pl
                 ON pl.`id_product` = o.`id_product` AND pl.`id_lang` = ' . (int) $idLang . '
             WHERE o.`id_ts_cooperative` = ' . (int) $idCooperative . '
             GROUP BY o.`id_ts_cooperative_product_offer`
             ORDER BY o.`updated_at` DESC, o.`id_ts_cooperative_product_offer` DESC
             LIMIT ' . max(1, min(500, $limit)) . ' OFFSET ' . max(0, $offset)
        );

        return is_array($rows) ? $rows : [];
    }

    /**
     * How many units of the cooperative's own stock the ledger currently holds,
     * and how many places hold them.
     *
     * Reached the only way it can be reached: movement → batch → offer →
     * cooperative. The cooperative appears in the WHERE clause, so a row
     * belonging to anybody else cannot enter the sum.
     *
     * This is a BALANCE, not an availability figure. It says what the ledger
     * records, not what a customer could buy — those are different questions and
     * P7A keeps them apart (ADR-091).
     *
     * @return array{units: int, batches: int, locations: int}
     */
    public function stockSummary(int $idCooperative): array
    {
        $empty = ['units' => 0, 'batches' => 0, 'locations' => 0];

        if ($idCooperative < 1) {
            return $empty;
        }

        $rows = $this->db->executeS(
            'SELECT COALESCE(SUM(m.`quantity_delta`), 0) AS `units`,
                    COUNT(DISTINCT b.`id_ts_stock_batch`) AS `batches`,
                    COUNT(DISTINCT m.`id_ts_storage_location`) AS `locations`
             FROM `' . _DB_PREFIX_ . 'ts_stock_movement` m
             INNER JOIN `' . _DB_PREFIX_ . 'ts_stock_batch` b
                 ON b.`id_ts_stock_batch` = m.`id_ts_stock_batch`
             INNER JOIN `' . _DB_PREFIX_ . 'ts_cooperative_product_offer` o
                 ON o.`id_ts_cooperative_product_offer` = b.`id_ts_cooperative_product_offer`
             WHERE o.`id_ts_cooperative` = ' . (int) $idCooperative
        );

        if (!is_array($rows) || $rows === []) {
            return $empty;
        }

        return [
            'units' => (int) $rows[0]['units'],
            'batches' => (int) $rows[0]['batches'],
            'locations' => (int) $rows[0]['locations'],
        ];
    }

    /**
     * The other people who may act for this cooperative.
     *
     * A count and their roles, no more. Deliberately no customer ids, names or
     * email addresses: a colleague's identity is that colleague's, and the
     * operational question — "am I the only one with access" — is answered by
     * a number.
     *
     * @return array{total: int, owners: int, operators: int}
     */
    public function teamSummary(int $idCooperative): array
    {
        $empty = ['total' => 0, 'owners' => 0, 'operators' => 0];

        if ($idCooperative < 1) {
            return $empty;
        }

        $rows = $this->db->executeS(
            'SELECT COUNT(*) AS `total`,
                    SUM(CASE WHEN `role` = "owner" THEN 1 ELSE 0 END) AS `owners`,
                    SUM(CASE WHEN `role` = "operator" THEN 1 ELSE 0 END) AS `operators`
             FROM `' . _DB_PREFIX_ . CooperativeUserRepository::TABLE . '`
             WHERE `id_ts_cooperative` = ' . (int) $idCooperative . '
               AND `active` = 1 AND `revoked_at` IS NULL'
        );

        if (!is_array($rows) || $rows === []) {
            return $empty;
        }

        return [
            'total' => (int) $rows[0]['total'],
            'owners' => (int) $rows[0]['owners'],
            'operators' => (int) $rows[0]['operators'],
        ];
    }
    /**
     * What TWIZA has asked this cooperative to supply.
     *
     * ┌────────────────────────────────────────────────────────────────────┐
     * │  NO CUSTOMER FIELD, AND NO ORDER IDENTIFIER.                       │
     * │                                                                    │
     * │  SSP2_PRIVACY.md §2 classes the buyer's name, address, phone and   │
     * │  their ORDER as INTERNAL_TWIZA_ONLY, and §3 shows no numeric id at │
     * │  all — "exactly the values somebody would try incrementing".       │
     * │                                                                    │
     * │  So this query never touches `orders`, `customer` or `address`.    │
     * │  It reads the assignment row, which carries no buyer column, and   │
     * │  joins only the catalogue for the product's name. The reference    │
     * │  the cooperative quotes is the first eight characters of the       │
     * │  assignment fingerprint: stable, already stored, and not a         │
     * │  sequence anyone can walk.                                         │
     * └────────────────────────────────────────────────────────────────────┘
     *
     * The terms returned are the SNAPSHOT taken when the line was assigned —
     * what was agreed then, not what the offer says today (P17-D2).
     *
     * @return array<int, array<string, mixed>>
     */
    public function assignedOrderLines(int $idCooperative, int $idLang, int $limit = 50, int $offset = 0): array
    {
        if ($idCooperative < 1) {
            return [];
        }

        $rows = $this->db->executeS(
            'SELECT a.`assignment_status`, a.`assigned_quantity`,
                    a.`purchase_price_snapshot`, a.`currency_iso_snapshot`,
                    a.`preparation_days_min_snapshot`, a.`preparation_days_max_snapshot`,
                    a.`fulfilment_execution_mode_snapshot`,
                    a.`created_at`, a.`superseded_at`,
                    SUBSTRING(a.`fingerprint`, 1, 8) AS `reference`,
                    /* ADR-306 — the whole fingerprint names the line in the answer
                       form (unguessable); the id serves only to read the answers
                       and never reaches the page. */
                    a.`fingerprint` AS `answer_key`, a.`id_ts_order_line_assignment` AS `assignment_id`,
                    o.`code` AS `offer_code`,
                    pl.`name` AS `product_name`
             FROM `' . _DB_PREFIX_ . 'ts_order_line_assignment` a
             LEFT JOIN `' . _DB_PREFIX_ . 'ts_cooperative_product_offer` o
                 ON o.`id_ts_cooperative_product_offer` = a.`id_ts_cooperative_product_offer`
             LEFT JOIN `' . _DB_PREFIX_ . 'product_lang` pl
                 ON pl.`id_product` = a.`id_product` AND pl.`id_lang` = ' . (int) $idLang . '
             WHERE a.`id_ts_cooperative` = ' . (int) $idCooperative . '
             ORDER BY a.`created_at` DESC, a.`id_ts_order_line_assignment` DESC
             LIMIT ' . max(1, min(200, $limit)) . ' OFFSET ' . max(0, $offset)
        );

        return is_array($rows) ? $rows : [];
    }

    /** How many supply requests this cooperative currently holds. */
    public function assignedOrderLineCount(int $idCooperative, bool $activeOnly = true): int
    {
        if ($idCooperative < 1) {
            return 0;
        }

        $active = $activeOnly
            ? ' AND `assignment_status` IN ("assigned", "accepted")'
            : '';

        return (int) $this->db->getValue(
            'SELECT COUNT(*)
             FROM `' . _DB_PREFIX_ . 'ts_order_line_assignment`
             WHERE `id_ts_cooperative` = ' . (int) $idCooperative . $active
        );
    }

    /**
     * How many offers this cooperative has, without reading one of them.
     *
     * A page that shows 25 of 240 has to be able to say "of 240", and the only
     * honest way to know is to ask. The old page had no count at all: it read
     * up to 200 rows, rendered them, and a cooperative with more was shown a
     * silently shortened list.
     */
    public function offerCount(int $idCooperative): int
    {
        if ($idCooperative < 1) {
            return 0;
        }

        return (int) $this->db->getValue(
            'SELECT COUNT(*)
             FROM `' . _DB_PREFIX_ . 'ts_cooperative_product_offer`
             WHERE `id_ts_cooperative` = ' . (int) $idCooperative
        );
    }

    /**
     * Where each field `OfferSupplyEligibility` asks for actually lives.
     *
     * One line per field it declares. Adding a field to the policy without
     * adding it here makes `offerFacts()` throw, which is the point: the
     * alternative is a count that is quietly wrong.
     *
     * @var array<string, string>
     */
    private const ELIGIBILITY_COLUMNS = [
        'offer_active' => 'o.`active`',
        'offer_status' => 'o.`status`',
        'offer_eligibility_status' => 'o.`eligibility_status`',
        'cooperative_active' => 'c.`active`',
        'cooperative_status' => 'c.`status`',
        'cooperative_verification_status' => 'c.`verification_status`',
        'product_found' => 'p.`id_product`',
        'product_active' => 'p.`active`',
    ];
    /**
     * Every offer, reduced to the columns that decide whether it could supply.
     *
     * ┌────────────────────────────────────────────────────────────────────┐
     * │  WHY A SECOND, LEANER QUERY RATHER THAN REUSING `offers()`.        │
     * │                                                                    │
     * │  The overview says "N of your offers are ready to supply today",   │
     * │  and N is a fact about ALL of them — it cannot be computed from    │
     * │  the 25 on the current page. Reading all of them through           │
     * │  `offers()` to count would defeat the pagination it sits beside.   │
     * │                                                                    │
     * │  So this selects exactly what `OfferSupplyEligibility` declares it │
     * │  needs and nothing else: no product name, no revision, no join to  │
     * │  anything a display would want. One query, then a pure function    │
     * │  over the rows in PHP.                                             │
     * └────────────────────────────────────────────────────────────────────┘
     *
     * The column list is NOT retyped here. It comes from
     * `OfferSupplyEligibility::requiredFields()`, so a policy that starts
     * reading a new field cannot leave this query one column behind — which
     * would show up as a wrong count, not as an error.
     *
     * @return array<int, array<string, mixed>>
     */
    public function offerFacts(int $idCooperative): array
    {
        if ($idCooperative < 1) {
            return [];
        }

        $columns = ['o.`status`'];

        foreach (OfferSupplyEligibility::requiredFields() as $field) {
            if (!isset(self::ELIGIBILITY_COLUMNS[$field])) {
                /* Loudly, at the seam. A policy that grew a field this query
                   cannot supply would otherwise produce a plausible WRONG
                   count, and a wrong number is worse than no page. */
                throw new \RuntimeException(
                    'OfferSupplyEligibility requires a field with no column mapping here: ' . $field);
            }

            $columns[] = self::ELIGIBILITY_COLUMNS[$field] . ' AS `' . $field . '`';
        }

        $rows = $this->db->executeS(
            'SELECT ' . implode(",\n                    ", $columns) . '
             FROM `' . _DB_PREFIX_ . 'ts_cooperative_product_offer` o
             LEFT JOIN `' . _DB_PREFIX_ . CooperativeRepository::TABLE . '` c
                 ON c.`id_ts_cooperative` = o.`id_ts_cooperative`
             LEFT JOIN `' . _DB_PREFIX_ . 'product` p ON p.`id_product` = o.`id_product`
             WHERE o.`id_ts_cooperative` = ' . (int) $idCooperative
        );

        return is_array($rows) ? $rows : [];
    }
}