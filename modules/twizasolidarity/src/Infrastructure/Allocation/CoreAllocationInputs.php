<?php
/**
 * TWIZA Solidarity — the partner core answers the allocator (ADR-343).
 *
 * Each method is the query the allocator used to run on the core's tables,
 * moved here unchanged: the same columns, the same filters, the same order.
 * The comments that explained them came along.
 *
 * Returned from `actionTwizaAllocationInputs`.
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Solidarity\Infrastructure\Allocation;

use Twiza\Solidarity\Application\Assignment\OrderLineAssignmentService;
use Twiza\Solidarity\Application\Facts\SellerFactService;
use Twiza\Allocation\Domain\Allocation\Port\AllocationInputs;
use Twiza\Solidarity\Domain\Assignment\AssignmentStatus;
use Twiza\Solidarity\Domain\Cooperative\PublicVisibility;
use Twiza\Solidarity\Infrastructure\Badges\BadgesModule;
use Twiza\Solidarity\Infrastructure\Persistence\CooperativeInventoryRepository;
use Twiza\Solidarity\Infrastructure\Persistence\OrderLineAssignmentRepository;

final class CoreAllocationInputs implements AllocationInputs
{
    /** @var \Db */
    private $db;

    /** @var CooperativeInventoryRepository|null built on first use */
    private $inventory;

    /** @var SellerFactService|null built on first use */
    private $facts;

    /** @var OrderLineAssignmentRepository|null built on first use */
    private $assignments;

    /** @var OrderLineAssignmentService|null built on first use */
    private $assignmentService;

    public function __construct(?\Db $db = null)
    {
        $this->db = $db ?: \Db::getInstance();
    }

    public function offerRows(int $idProduct, int $idAttribute): array
    {
        return (array) $this->db->executeS(
            'SELECT o.`id_ts_cooperative_product_offer`, o.`id_ts_cooperative`, o.`active` AS `offer_active`,
                    o.`status` AS `offer_status`, o.`eligibility_status` AS `offer_eligibility_status`,
                    o.`purchase_price`, o.`default_supply_mode`, o.`minimum_quantity`, o.`maximum_quantity`,
                    o.`preparation_days_min`, o.`preparation_days_max`,
                    o.`production_capacity_quantity`, o.`production_capacity_period`,
                    c.`active` AS `cooperative_active`, c.`status` AS `cooperative_status`,
                    c.`verification_status` AS `cooperative_verification_status`,
                    c.`id_ts_geo_region` AS `seller_region`,
                    p.`id_product` AS `product_found`, p.`active` AS `product_active`
               FROM `' . _DB_PREFIX_ . 'ts_cooperative_product_offer` o
               INNER JOIN `' . _DB_PREFIX_ . 'ts_cooperative` c
                   ON c.`id_ts_cooperative` = o.`id_ts_cooperative`
               LEFT JOIN `' . _DB_PREFIX_ . 'product` p ON p.`id_product` = o.`id_product`
              WHERE o.`id_product` = ' . (int) $idProduct . '
                AND o.`id_product_attribute` = ' . (int) $idAttribute
                /* ADR-311 — a DEMONSTRATION partner is never a candidate for an
                   automatic allocation. ADR-303 made the demo partners active so
                   their spaces open, which also made their approved offers pass
                   the eligibility rule: switched on, the allocator could have given
                   a real customer's order to a demo partner. Found in the shadow
                   run of 2026-09-30, while the allocator was off. The observer and
                   the operational materialiser both read candidates here, so one
                   clause covers both; a MANUAL assignment stays an employee's. */
                . PublicVisibility::notDemoSql('c') . '
              ORDER BY o.`id_ts_cooperative_product_offer` ASC');
    }

    /**
     * Units the ledger holds for this offer's open batches.
     *
     * A batch carries no quantity column — the ledger does, and that is the
     * point of ADR-005: stock is the sum of movements, never a stored number
     * somebody could edit. NULL means the fact could not be read, which the
     * candidate row records as `fact_unavailable` rather than as zero.
     *
     * This is a COARSE snapshot, not `AvailabilityService`'s ten-quantity
     * answer (P7A). Running the full policy per candidate inside checkout
     * would be the N+1 §18 warns about, and the observer needs an order of
     * magnitude, not a sellable-stock ruling it has no authority to make.
     */
    public function movementStock(int $idOffer): ?int
    {
        try {
            $value = $this->db->getValue(
                'SELECT COALESCE(SUM(m.`quantity_delta`), 0)
                   FROM `' . _DB_PREFIX_ . 'ts_stock_movement` m
                   INNER JOIN `' . _DB_PREFIX_ . 'ts_stock_batch` b
                       ON b.`id_ts_stock_batch` = m.`id_ts_stock_batch`
                  WHERE b.`id_ts_cooperative_product_offer` = ' . (int) $idOffer . '
                    AND b.`status` = \'open\'');

            return $value === false || $value === null ? null : max(0, (int) $value);
        } catch (\Throwable $e) {
            return null;
        }
    }

    public function supplierRefusal(int $idProduct, int $idCooperative): string
    {
        return BadgesModule::supplierRefusal($idProduct, $idCooperative);
    }

    public function badgePreferred(int $idProduct, array $cooperativeIds): array
    {
        return BadgesModule::preferred($idProduct, $cooperativeIds);
    }

    public function cooperativeGeography(int $idCooperative): array
    {
        $row = $this->db->getRow(
            'SELECT `id_ts_geo_region`, `id_ts_geo_province`, `id_ts_geo_city`
               FROM `' . _DB_PREFIX_ . 'ts_cooperative`
              WHERE `id_ts_cooperative` = ' . (int) $idCooperative);

        if (!is_array($row) || $row === []) {
            return ['region' => null, 'province' => null, 'city' => null];
        }

        return [
            'region' => self::intOrNull($row['id_ts_geo_region']),
            'province' => self::intOrNull($row['id_ts_geo_province']),
            'city' => self::intOrNull($row['id_ts_geo_city']),
        ];
    }

    public function governedSellable(int $idCooperative, int $idLang): array
    {
        if ($this->inventory === null) {
            $this->inventory = new CooperativeInventoryRepository();
        }

        return $this->inventory->sellableByPoint($idCooperative, $idLang);
    }

    public function sellerFacts(array $cooperativeIds, string $window): array
    {
        if ($this->facts === null) {
            $this->facts = new SellerFactService();
        }

        return $this->facts->factsForCooperatives($cooperativeIds, $window);
    }

    public function activeAssignmentForLine(int $idOrderDetail): ?array
    {
        if ($this->assignments === null) {
            $this->assignments = new OrderLineAssignmentRepository();
        }

        return $this->assignments->activeForLine($idOrderDetail);
    }

    public function assignAsSystem(int $idOrderDetail, int $idCooperative, int $idOffer, int $quantity): array
    {
        if ($this->assignmentService === null) {
            $this->assignmentService = new OrderLineAssignmentService();
        }

        return $this->assignmentService->assignAsSystem($idOrderDetail, $idCooperative, $idOffer, $quantity);
    }

    public function offerTerms(int $idOffer): ?array
    {
        $offer = $this->db->getRow('SELECT `id_product`, `id_product_attribute`,
                `fulfilment_execution_mode`
            FROM `' . _DB_PREFIX_ . 'ts_cooperative_product_offer`
            WHERE `id_ts_cooperative_product_offer` = ' . (int) $idOffer);

        return is_array($offer) && $offer !== [] ? $offer : null;
    }

    /**
     * The batch rows are locked FOR UPDATE. Without that, two transactions
     * both read "one free" before either has committed, and the subtraction
     * changes nothing. The lock is row-level and confined to one
     * cooperative's batches — the smallest thing that makes the read honest
     * (§14 of P17-E4).
     */
    public function lockCooperativeStock(int $idCooperative): void
    {
        $this->db->executeS('SELECT `id_ts_stock_batch`
            FROM `' . _DB_PREFIX_ . 'ts_stock_batch`
            WHERE `id_ts_cooperative_snapshot` = ' . (int) $idCooperative . ' FOR UPDATE');
    }

    public function owedQuantity(int $idCooperative, int $idProduct, int $idAttribute): int
    {
        $statuses = [];

        foreach (AssignmentStatus::all() as $status) {
            if (AssignmentStatus::isActive($status)) {
                $statuses[] = '"' . pSQL($status) . '"';
            }
        }

        return (int) $this->db->getValue(
            'SELECT COALESCE(SUM(a.`assigned_quantity`), 0)
               FROM `' . _DB_PREFIX_ . 'ts_order_line_assignment` a
              INNER JOIN `' . _DB_PREFIX_ . 'ts_cooperative_product_offer` o
                 ON o.`id_ts_cooperative_product_offer` = a.`id_ts_cooperative_product_offer`
              WHERE a.`id_ts_cooperative` = ' . (int) $idCooperative . '
                AND a.`assignment_status` IN (' . implode(',', $statuses) . ')
                AND o.`id_product` = ' . (int) $idProduct . '
                AND o.`id_product_attribute` = ' . (int) $idAttribute);
    }

    /** Automatic versus manual, which must stay distinguishable (§34 of E4). */
    public function assignmentCounts(): array
    {
        if (!$this->exists('ts_order_line_assignment')) {
            return [];
        }

        $t = _DB_PREFIX_ . 'ts_order_line_assignment';

        return [
            'total' => (int) $this->db->getValue('SELECT COUNT(*) FROM `' . $t . '`'),
            'active' => (int) $this->db->getValue(
                'SELECT COUNT(*) FROM `' . $t . '` WHERE `active_line_key` IS NOT NULL'),
            'automatic' => (int) $this->db->getValue(
                'SELECT COUNT(*) FROM `' . $t . '` WHERE `created_by_actor_type` = "system"'),
            'manual' => (int) $this->db->getValue(
                'SELECT COUNT(*) FROM `' . $t . '` WHERE `created_by_actor_type` = "employee"'),
        ];
    }

    public function testCooperativeIds(): ?array
    {
        if (!$this->exists('ts_cooperative')) {
            return null;
        }

        return array_map('intval', array_column((array) $this->db->executeS(
            'SELECT `id_ts_cooperative` FROM `' . _DB_PREFIX_ . 'ts_cooperative`
              WHERE `code` LIKE "TEST-%"'), 'id_ts_cooperative'));
    }

    public function existingCooperativeIds(array $cooperativeIds): ?array
    {
        if (!$this->exists('ts_cooperative')) {
            return null;
        }

        $ids = array_values(array_unique(array_filter(array_map('intval', $cooperativeIds))));

        if ($ids === []) {
            return [];
        }

        return array_map('intval', array_column((array) $this->db->executeS(
            'SELECT `id_ts_cooperative` FROM `' . _DB_PREFIX_ . 'ts_cooperative`
              WHERE `id_ts_cooperative` IN (' . implode(',', $ids) . ')'), 'id_ts_cooperative'));
    }

    public function partners(int $idLang): array
    {
        $out = [];

        foreach ((array) $this->db->executeS(
            'SELECT c.`id_ts_cooperative`, c.`code`, c.`partner_kind`, c.`active`,
                    COALESCE(NULLIF(l.`display_name`, \'\'), NULLIF(c.`display_name_fallback`, \'\'), c.`legal_name`) AS `name`
               FROM `' . _DB_PREFIX_ . 'ts_cooperative` c
               LEFT JOIN `' . _DB_PREFIX_ . 'ts_cooperative_lang` l
                   ON l.`id_ts_cooperative` = c.`id_ts_cooperative` AND l.`id_lang` = ' . (int) $idLang . '
              WHERE 1' . PublicVisibility::notDemoSql('c') . '
              ORDER BY `name` ASC, c.`id_ts_cooperative` ASC') as $row) {
            $out[] = [
                'id' => (int) $row['id_ts_cooperative'],
                'code' => (string) $row['code'],
                'name' => (string) $row['name'],
                'kind' => (string) $row['partner_kind'],
                'active' => (int) $row['active'] === 1,
            ];
        }

        return $out;
    }

    private function exists(string $name): bool
    {
        return (bool) $this->db->executeS('SHOW TABLES LIKE "' . pSQL(_DB_PREFIX_ . $name) . '"');
    }

    /** An unset geography column is NULL or 0; both mean "not known". */
    private static function intOrNull($value): ?int
    {
        return ($value === null || $value === '' || (int) $value === 0) ? null : (int) $value;
    }
}
