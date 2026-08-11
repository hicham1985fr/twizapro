<?php
/**
 * TWIZA Solidarity — read-only integrity checks for cooperative product offers.
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  SELECT ONLY. NOTHING HERE REPAIRS ANYTHING.                            │
 * │                                                                         │
 * │  No INSERT, UPDATE, DELETE, ALTER, DROP, TRUNCATE or REPLACE, and no    │
 * │  call to execute(). The page reports; a human decides.                  │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * These matter more here than anywhere else in the module, because an offer
 * points at two things this module does not own — a PrestaShop product and a
 * combination — with no foreign key to keep them honest (ADR-041). A product
 * deleted in the catalogue leaves an offer that is structurally broken, and
 * nothing in PrestaShop will ever tell us.
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Solidarity\Infrastructure\Persistence;

use Twiza\Solidarity\Domain\Cooperative\CooperativeStatus;
use Twiza\Solidarity\Domain\Cooperative\VerificationStatus;
use Twiza\Solidarity\Domain\Offer\CapacityPeriod;
use Twiza\Solidarity\Domain\Offer\OfferEligibility;
use Twiza\Solidarity\Domain\Offer\OfferStatus;
use Twiza\Solidarity\Domain\Offer\SupplyMode;
use Twiza\Solidarity\Infrastructure\Source\ModuleSourceIndex;

final class OfferIntegrityRepository
{
    public const SEVERITY_ERROR = 'error';
    public const SEVERITY_WARNING = 'warning';

    public const FIXTURE_PREFIX = 'TEST-';

    private const SAMPLE_LIMIT = 5;

    /** @var \Db */
    private $db;

    /**
     * The ONE class that walks the module tree (ADR-199).
     *
     * Injected rather than constructed inline so the shared, already-warm
     * index is reused: a diagnostic that opened its own reader would read the
     * same files a second time, which is the 876 ms P17 removed.
     *
     * @var ModuleSourceIndex
     */
    private $source;

    public function __construct(?\Db $db = null, ?ModuleSourceIndex $source = null)
    {
        $this->db = $db ?: \Db::getInstance(_PS_USE_SQL_SLAVE_);
        $this->source = $source ?: ModuleSourceIndex::shared();
    }

    /**
     * Every P4 check.
     *
     * Returns an empty set when the offers table is absent, so the health page
     * still renders on an installation that has not been upgraded to schema 4.
     *
     * @return array<int, array{key:string, severity:string, count:int, sample:string, target:string}>
     */
    public function runAll(): array
    {
        if (!$this->tableExists(OfferRepository::TABLE)) {
            return [];
        }

        return [
            $this->offerWithoutCooperative(),
            $this->offerWithMissingProduct(),
            $this->offerWithInvalidCombination(),
            $this->combinationBelongsToAnotherProduct(),
            $this->duplicateTriple(),
            $this->activeUnderInactiveCooperative(),
            $this->activeUnderUnapprovedCooperative(),
            $this->activeUnderUnverifiedCooperative(),
            $this->activeWithInvalidPrice(),
            $this->activeWithInvalidQuantities(),
            $this->invalidPreparationRange(),
            $this->madeToOrderWithoutDelay(),
            $this->invalidSupplyMode(),
            $this->archivedStillActive(),
            $this->activeNotApproved(),
            $this->activeNotEligible(),
            $this->missingInitialPriceHistory(),
            $this->priceHistoryOutOfSync(),
            $this->testFixtureOffers(),
            $this->orphanPriceHistory(),
            $this->cooperativeUsageGuardMissingOffers(),
            $this->productWithoutDefaultName(),
            $this->productWithoutReference(),
            $this->productWithTaxQualityWarning(),
            /* P4.5 — administration and persistence conformance. */
            $this->productSelectorUnavailable(),
            $this->migrationErrorCollectorUnavailable(),
            $this->intendedNullPersistedAsZero(),
            /* SSP-3A — one canonical eligibility rule. */
            $this->approvedOfferOnInactiveProduct(),
            $this->eligibilityRuleDuplicatedOutsidePolicy(),
        ];
    }

    /* ═══════════════════ P4.5 conformance ═══════════════════ */

    /**
     * The offer form cannot select a product without these.
     *
     * A missing search method would leave the form silently unable to reach
     * most of the catalogue — the exact failure P4.5 was opened to close, and
     * one that produces no error, just an empty list.
     */
    private function productSelectorUnavailable(): array
    {
        $missing = [];

        foreach (['searchProducts', 'describeProduct', 'combinationsForSelector', 'combinationCount'] as $method) {
            if (!method_exists(\Twiza\Solidarity\Infrastructure\Catalogue\ProductCatalogue::class, $method)) {
                $missing[] = $method . '()';
            }
        }

        /* The controller is read from disk, not via method_exists(): PrestaShop
           only autoloads an admin controller when it dispatches to one, so
           asking the class would report every action missing on every other
           page — a false alarm on the health page itself. */
        $controller = _PS_MODULE_DIR_ . 'twizasolidarity/controllers/admin/AdminTsCooperativeOffersController.php';
        $source = is_readable($controller) ? (string) file_get_contents($controller) : '';

        if ($source === '') {
            $missing[] = 'AdminTsCooperativeOffersController.php';
        } else {
            foreach (['ajaxProcessTsSearchProducts', 'ajaxProcessTsProductCombinations', 'ajaxProcessTsDescribeProduct'] as $action) {
                if (strpos($source, 'function ' . $action) === false) {
                    $missing[] = $action . '()';
                }
            }
        }

        return $this->staticResult(
            'offer_product_selector_unavailable',
            self::SEVERITY_ERROR,
            count($missing),
            implode(', ', $missing)
        );
    }

    /**
     * Migrations must be able to report a failure without fatalling.
     *
     * `ModuleCore::$_errors` is protected, so an upgrade script writing to it
     * directly dies on its own failure path. This checks the public collector
     * is still there.
     */
    private function migrationErrorCollectorUnavailable(): array
    {
        $available = method_exists('TwizaSolidarity', 'addUpgradeError');

        return $this->staticResult(
            'offer_migration_error_collector_missing',
            self::SEVERITY_ERROR,
            $available ? 0 : 1,
            $available ? '' : 'TwizaSolidarity::addUpgradeError() is missing'
        );
    }

    /**
     * An intended NULL that reached the database as a misleading zero.
     *
     * PrestaShop writes `''` for a PHP null unless `$null_values = true`, and
     * `''` becomes `0` in an INT, `0.000000` in a DECIMAL and `00:00:00` in a
     * TIME. Each of those reads as a real value rather than an absent one:
     * a closed day would appear to open at midnight, and an offer with no
     * maximum would appear to have a maximum of zero.
     *
     * Product-attribute `0` is deliberately NOT checked — it is an intentional
     * sentinel meaning "the whole product" (ADR-043).
     */
    private function intendedNullPersistedAsZero(): array
    {
        $found = [];

        /* An order limit of zero is never meaningful: the minimum is at least
           1, so a maximum of 0 can only be a lost NULL. */
        $zeroMax = (int) $this->db->getValue(
            'SELECT COUNT(*) FROM `' . $this->offers() . '` WHERE `maximum_quantity` = 0'
        );
        if ($zeroMax > 0) {
            $found[] = 'maximum_quantity=0 x' . $zeroMax;
        }

        $zeroCapacity = (int) $this->db->getValue(
            'SELECT COUNT(*) FROM `' . $this->offers() . '` WHERE `production_capacity_quantity` = 0'
        );
        if ($zeroCapacity > 0) {
            $found[] = 'production_capacity_quantity=0 x' . $zeroCapacity;
        }

        /* A closed day that carries 00:00:00 rather than NULL. */
        if ($this->tableExists('ts_sales_point_hours')) {
            $zeroHours = (int) $this->db->getValue(
                'SELECT COUNT(*) FROM `' . _DB_PREFIX_ . 'ts_sales_point_hours`
                 WHERE `is_closed` = 1 AND (`opens_at` IS NOT NULL OR `closes_at` IS NOT NULL)'
            );
            if ($zeroHours > 0) {
                $found[] = 'closed days carrying times x' . $zeroHours;
            }
        }

        return $this->staticResult(
            'offer_intended_null_stored_as_zero',
            self::SEVERITY_ERROR,
            count($found),
            implode(', ', $found)
        );
    }

    private function tableExists(string $table): bool
    {
        return (bool) $this->db->executeS(
            'SHOW TABLES LIKE \'' . pSQL(_DB_PREFIX_ . $table) . '\''
        );
    }

    /**
     * @return array{key:string, severity:string, count:int, sample:string, target:string}
     */
    private function result(string $key, string $severity, string $countSql, string $sampleSql): array
    {
        $count = (int) $this->db->getValue($countSql);
        $sample = '';

        if ($count > 0) {
            $rows = $this->db->executeS($sampleSql . ' LIMIT ' . self::SAMPLE_LIMIT);

            if (is_array($rows) && $rows !== []) {
                $sample = implode(', ', array_map(
                    static function (array $row) {
                        return (string) reset($row);
                    },
                    $rows
                ));
            }
        }

        return [
            'key' => $key,
            'severity' => $severity,
            'count' => $count,
            'sample' => $sample,
            'target' => 'AdminTsCooperativeOffers',
        ];
    }

    /** A result computed without SQL. */
    private function staticResult(string $key, string $severity, int $count, string $sample): array
    {
        return [
            'key' => $key,
            'severity' => $severity,
            'count' => $count,
            'sample' => $sample,
            'target' => 'AdminTsCooperativeOffers',
        ];
    }

    private function offers(): string
    {
        return _DB_PREFIX_ . OfferRepository::TABLE;
    }

    /* ═══════════════════ Structural references ═══════════════════ */

    private function offerWithoutCooperative(): array
    {
        $from = 'FROM `' . $this->offers() . '` o
                 LEFT JOIN `' . _DB_PREFIX_ . 'ts_cooperative` c
                     ON c.`id_ts_cooperative` = o.`id_ts_cooperative`
                 WHERE c.`id_ts_cooperative` IS NULL';

        return $this->result(
            'offer_without_cooperative',
            self::SEVERITY_ERROR,
            'SELECT COUNT(*) ' . $from,
            'SELECT o.`code` ' . $from
        );
    }

    private function offerWithMissingProduct(): array
    {
        $from = 'FROM `' . $this->offers() . '` o
                 LEFT JOIN `' . _DB_PREFIX_ . 'product` p ON p.`id_product` = o.`id_product`
                 WHERE p.`id_product` IS NULL';

        return $this->result(
            'offer_missing_product',
            self::SEVERITY_ERROR,
            'SELECT COUNT(*) ' . $from,
            'SELECT o.`code` ' . $from
        );
    }

    private function offerWithInvalidCombination(): array
    {
        $from = 'FROM `' . $this->offers() . '` o
                 LEFT JOIN `' . _DB_PREFIX_ . 'product_attribute` pa
                     ON pa.`id_product_attribute` = o.`id_product_attribute`
                 WHERE o.`id_product_attribute` > 0 AND pa.`id_product_attribute` IS NULL';

        return $this->result(
            'offer_invalid_combination',
            self::SEVERITY_ERROR,
            'SELECT COUNT(*) ' . $from,
            'SELECT o.`code` ' . $from
        );
    }

    private function combinationBelongsToAnotherProduct(): array
    {
        $from = 'FROM `' . $this->offers() . '` o
                 INNER JOIN `' . _DB_PREFIX_ . 'product_attribute` pa
                     ON pa.`id_product_attribute` = o.`id_product_attribute`
                 WHERE o.`id_product_attribute` > 0 AND pa.`id_product` <> o.`id_product`';

        return $this->result(
            'offer_combination_foreign_product',
            self::SEVERITY_ERROR,
            'SELECT COUNT(*) ' . $from,
            'SELECT o.`code` ' . $from
        );
    }

    /**
     * A duplicate triple should be impossible — the UNIQUE index forbids it.
     *
     * Checked anyway: the index is the guarantee, and this is how we learn if
     * it was ever dropped by hand.
     */
    private function duplicateTriple(): array
    {
        $inner = 'SELECT `id_ts_cooperative`, `id_product`, `id_product_attribute`, COUNT(*) AS `n`
                  FROM `' . $this->offers() . '`
                  GROUP BY `id_ts_cooperative`, `id_product`, `id_product_attribute`
                  HAVING `n` > 1';

        return $this->result(
            'offer_duplicate_triple',
            self::SEVERITY_ERROR,
            'SELECT COUNT(*) FROM (' . $inner . ') d',
            'SELECT CONCAT(d.`id_ts_cooperative`, \'/\', d.`id_product`, \'/\', d.`id_product_attribute`)
             FROM (' . $inner . ') d'
        );
    }

    /* ═══════════════════ Cooperative eligibility ═══════════════════ */

    private function activeUnderInactiveCooperative(): array
    {
        return $this->activeCooperativeCheck(
            'offer_active_cooperative_inactive',
            'c.`active` <> 1'
        );
    }

    private function activeUnderUnapprovedCooperative(): array
    {
        return $this->activeCooperativeCheck(
            'offer_active_cooperative_unapproved',
            'c.`status` <> \'' . pSQL(CooperativeStatus::APPROVED) . '\''
        );
    }

    private function activeUnderUnverifiedCooperative(): array
    {
        return $this->activeCooperativeCheck(
            'offer_active_cooperative_unverified',
            'c.`verification_status` <> \'' . pSQL(VerificationStatus::VERIFIED) . '\''
        );
    }

    private function activeCooperativeCheck(string $key, string $condition): array
    {
        $from = 'FROM `' . $this->offers() . '` o
                 INNER JOIN `' . _DB_PREFIX_ . 'ts_cooperative` c
                     ON c.`id_ts_cooperative` = o.`id_ts_cooperative`
                 WHERE o.`active` = 1 AND ' . $condition;

        return $this->result(
            $key,
            self::SEVERITY_ERROR,
            'SELECT COUNT(*) ' . $from,
            'SELECT o.`code` ' . $from
        );
    }

    /* ═══════════════════ Offer data ═══════════════════ */

    private function activeWithInvalidPrice(): array
    {
        $from = 'FROM `' . $this->offers() . '` o
                 WHERE o.`active` = 1 AND (o.`purchase_price` <= 0 OR o.`currency_iso` <> \'MAD\')';

        return $this->result(
            'offer_active_invalid_price',
            self::SEVERITY_ERROR,
            'SELECT COUNT(*) ' . $from,
            'SELECT o.`code` ' . $from
        );
    }

    private function activeWithInvalidQuantities(): array
    {
        $from = 'FROM `' . $this->offers() . '` o
                 WHERE o.`active` = 1
                   AND (o.`minimum_quantity` < 1
                        OR (o.`maximum_quantity` IS NOT NULL AND o.`maximum_quantity` < o.`minimum_quantity`))';

        return $this->result(
            'offer_active_invalid_quantities',
            self::SEVERITY_ERROR,
            'SELECT COUNT(*) ' . $from,
            'SELECT o.`code` ' . $from
        );
    }

    private function invalidPreparationRange(): array
    {
        $from = 'FROM `' . $this->offers() . '` o
                 WHERE o.`preparation_days_max` < o.`preparation_days_min`';

        return $this->result(
            'offer_invalid_preparation_range',
            self::SEVERITY_ERROR,
            'SELECT COUNT(*) ' . $from,
            'SELECT o.`code` ' . $from
        );
    }

    private function madeToOrderWithoutDelay(): array
    {
        $from = 'FROM `' . $this->offers() . '` o
                 WHERE o.`default_supply_mode` = \'' . pSQL(SupplyMode::MADE_TO_ORDER) . '\'
                   AND o.`preparation_days_max` < 1';

        return $this->result(
            'offer_made_to_order_without_delay',
            self::SEVERITY_ERROR,
            'SELECT COUNT(*) ' . $from,
            'SELECT o.`code` ' . $from
        );
    }

    private function invalidSupplyMode(): array
    {
        $modes = array_map(
            static function (string $mode) {
                return '\'' . pSQL($mode) . '\'';
            },
            SupplyMode::all()
        );

        $periods = array_map(
            static function (string $period) {
                return '\'' . pSQL($period) . '\'';
            },
            CapacityPeriod::all()
        );

        $from = 'FROM `' . $this->offers() . '` o
                 WHERE o.`default_supply_mode` NOT IN (' . implode(',', $modes) . ')
                    OR (o.`production_capacity_period` IS NOT NULL
                        AND o.`production_capacity_period` NOT IN (' . implode(',', $periods) . '))';

        return $this->result(
            'offer_invalid_vocabulary',
            self::SEVERITY_ERROR,
            'SELECT COUNT(*) ' . $from,
            'SELECT o.`code` ' . $from
        );
    }

    /* ═══════════════════ Status invariants ═══════════════════ */

    private function archivedStillActive(): array
    {
        $from = 'FROM `' . $this->offers() . '` o
                 WHERE o.`status` = \'' . pSQL(OfferStatus::ARCHIVED) . '\' AND o.`active` = 1';

        return $this->result(
            'offer_archived_still_active',
            self::SEVERITY_ERROR,
            'SELECT COUNT(*) ' . $from,
            'SELECT o.`code` ' . $from
        );
    }

    private function activeNotApproved(): array
    {
        $from = 'FROM `' . $this->offers() . '` o
                 WHERE o.`active` = 1 AND o.`status` <> \'' . pSQL(OfferStatus::APPROVED) . '\'';

        return $this->result(
            'offer_active_not_approved',
            self::SEVERITY_ERROR,
            'SELECT COUNT(*) ' . $from,
            'SELECT o.`code` ' . $from
        );
    }

    private function activeNotEligible(): array
    {
        $from = 'FROM `' . $this->offers() . '` o
                 WHERE o.`active` = 1 AND o.`eligibility_status` <> \'' . pSQL(OfferEligibility::ELIGIBLE) . '\'';

        return $this->result(
            'offer_active_not_eligible',
            self::SEVERITY_ERROR,
            'SELECT COUNT(*) ' . $from,
            'SELECT o.`code` ' . $from
        );
    }

    /* ═══════════════════ Price history ═══════════════════ */

    private function history(): string
    {
        return _DB_PREFIX_ . OfferRepository::TABLE_PRICE_HISTORY;
    }

    /** Every offer must have an opening price row. */
    private function missingInitialPriceHistory(): array
    {
        if (!$this->tableExists(OfferRepository::TABLE_PRICE_HISTORY)) {
            return $this->staticResult('offer_missing_initial_price_history', self::SEVERITY_ERROR, 0, '');
        }

        $from = 'FROM `' . $this->offers() . '` o
                 LEFT JOIN `' . $this->history() . '` h
                     ON h.`id_ts_cooperative_product_offer` = o.`id_ts_cooperative_product_offer`
                 WHERE h.`id_ts_offer_price_history` IS NULL';

        return $this->result(
            'offer_missing_initial_price_history',
            self::SEVERITY_ERROR,
            'SELECT COUNT(DISTINCT o.`id_ts_cooperative_product_offer`) ' . $from,
            'SELECT DISTINCT o.`code` ' . $from
        );
    }

    /**
     * The newest journal entry must agree with the offer's current price.
     *
     * If it does not, either a price was changed without journalling it, or a
     * journal row was tampered with. Both are worth knowing about.
     */
    private function priceHistoryOutOfSync(): array
    {
        if (!$this->tableExists(OfferRepository::TABLE_PRICE_HISTORY)) {
            return $this->staticResult('offer_price_history_out_of_sync', self::SEVERITY_ERROR, 0, '');
        }

        $latest = 'SELECT h1.`id_ts_cooperative_product_offer`, h1.`new_price`
                   FROM `' . $this->history() . '` h1
                   INNER JOIN (
                       SELECT `id_ts_cooperative_product_offer`, MAX(`id_ts_offer_price_history`) AS `top`
                       FROM `' . $this->history() . '`
                       GROUP BY `id_ts_cooperative_product_offer`
                   ) t ON t.`top` = h1.`id_ts_offer_price_history`';

        $from = 'FROM `' . $this->offers() . '` o
                 INNER JOIN (' . $latest . ') l
                     ON l.`id_ts_cooperative_product_offer` = o.`id_ts_cooperative_product_offer`
                 WHERE l.`new_price` <> o.`purchase_price`';

        return $this->result(
            'offer_price_history_out_of_sync',
            self::SEVERITY_ERROR,
            'SELECT COUNT(*) ' . $from,
            'SELECT o.`code` ' . $from
        );
    }

    private function orphanPriceHistory(): array
    {
        if (!$this->tableExists(OfferRepository::TABLE_PRICE_HISTORY)) {
            return $this->staticResult('offer_orphan_price_history', self::SEVERITY_ERROR, 0, '');
        }

        $from = 'FROM `' . $this->history() . '` h
                 LEFT JOIN `' . $this->offers() . '` o
                     ON o.`id_ts_cooperative_product_offer` = h.`id_ts_cooperative_product_offer`
                 WHERE o.`id_ts_cooperative_product_offer` IS NULL';

        return $this->result(
            'offer_orphan_price_history',
            self::SEVERITY_ERROR,
            'SELECT COUNT(*) ' . $from,
            'SELECT h.`id_ts_offer_price_history` ' . $from
        );
    }

    /* ═══════════════════ Housekeeping ═══════════════════ */

    private function testFixtureOffers(): array
    {
        $from = 'FROM `' . $this->offers() . '` o
                 WHERE o.`code` LIKE \'' . pSQL(self::FIXTURE_PREFIX) . '%\'';

        return $this->result(
            'offer_test_fixture_records',
            self::SEVERITY_WARNING,
            'SELECT COUNT(*) ' . $from,
            'SELECT o.`code` ' . $from
        );
    }

    /**
     * The cooperative usage guard must know about offers.
     *
     * This checks the *guard itself*, not the data: if the registration entry
     * were ever removed, the fixture cleaner would happily delete a cooperative
     * that still supplies things. The check is here because a broken guard is
     * silent by nature — nothing fails until something is destroyed.
     */
    private function cooperativeUsageGuardMissingOffers(): array
    {
        $cleaner = new \Twiza\Solidarity\Infrastructure\Maintenance\FixtureCleaner($this->db);
        $usage = $cleaner->cooperativeUsage(0);

        $registered = array_key_exists('offers', $usage);

        return $this->staticResult(
            'offer_usage_guard_not_registered',
            self::SEVERITY_ERROR,
            $registered ? 0 : 1,
            $registered ? '' : 'cooperativeUsage() does not count offers'
        );
    }

    /* ═══════════════════ Catalogue data quality ═══════════════════ */

    /**
     * These three describe the CATALOGUE, not the offer, and P4 repairs none of
     * them (ADR-050). They are warnings so an operator can see what they are
     * building on; none of them blocks anything.
     */
    private function productWithoutDefaultName(): array
    {
        $idLang = (int) \Configuration::get('PS_LANG_DEFAULT');

        $from = 'FROM `' . $this->offers() . '` o
                 INNER JOIN `' . _DB_PREFIX_ . 'product` p ON p.`id_product` = o.`id_product`
                 LEFT JOIN `' . _DB_PREFIX_ . 'product_lang` pl
                     ON pl.`id_product` = o.`id_product` AND pl.`id_lang` = ' . $idLang . '
                 WHERE pl.`id_product` IS NULL OR TRIM(COALESCE(pl.`name`, \'\')) = \'\'';

        return $this->result(
            'offer_product_without_default_name',
            self::SEVERITY_WARNING,
            'SELECT COUNT(*) ' . $from,
            'SELECT o.`code` ' . $from
        );
    }

    private function productWithoutReference(): array
    {
        $from = 'FROM `' . $this->offers() . '` o
                 INNER JOIN `' . _DB_PREFIX_ . 'product` p ON p.`id_product` = o.`id_product`
                 WHERE TRIM(COALESCE(p.`reference`, \'\')) = \'\'';

        return $this->result(
            'offer_product_without_reference',
            self::SEVERITY_WARNING,
            'SELECT COUNT(*) ' . $from,
            'SELECT o.`code` ' . $from
        );
    }

    private function productWithTaxQualityWarning(): array
    {
        $from = 'FROM `' . $this->offers() . '` o
                 INNER JOIN `' . _DB_PREFIX_ . 'product` p ON p.`id_product` = o.`id_product`
                 INNER JOIN `' . _DB_PREFIX_ . 'tax_rules_group` trg
                     ON trg.`id_tax_rules_group` = p.`id_tax_rules_group`
                 WHERE trg.`name` LIKE \'US-%\' OR trg.`name` LIKE \'%United States%\'';

        return $this->result(
            'offer_product_tax_quality_warning',
            self::SEVERITY_WARNING,
            'SELECT COUNT(*) ' . $from,
            'SELECT o.`code` ' . $from
        );
    }

    /* ═══════════════════ SSP-3A — canonical eligibility ═══════════════════ */

    /**
     * An approved, eligible, active offer whose catalogue product is inactive.
     *
     * NOT an error. Since SSP-3A this is handled correctly everywhere: the
     * offer keeps its approval, its stock stays in the ledger, and every
     * consumer refuses it as `product_inactive` (ADR-208).
     *
     * It is reported because it is a situation an operator should know about.
     * A cooperative is sitting on approved terms it cannot currently supply,
     * and somebody decided that when they switched the product off. Sometimes
     * that is deliberate and temporary; sometimes the product was switched off
     * and forgotten.
     */
    private function approvedOfferOnInactiveProduct(): array
    {
        $from = 'FROM `' . _DB_PREFIX_ . 'ts_cooperative_product_offer` o
                 INNER JOIN `' . _DB_PREFIX_ . 'product` p ON p.`id_product` = o.`id_product`
                 WHERE o.`active` = 1 AND o.`status` = "approved"
                   AND o.`eligibility_status` = "eligible" AND p.`active` = 0';

        return $this->result(
            'offer_approved_product_inactive',
            self::SEVERITY_WARNING,
            'SELECT COUNT(*) ' . $from,
            'SELECT o.`code` ' . $from
        );
    }

    /**
     * A second implementation of the supply-eligibility rule.
     *
     * The defect SSP-3A existed to remove: five readers, each with its own copy
     * of the conditions, three of which never checked the catalogue. The rule
     * is `OfferSupplyEligibility` now, and this looks for anybody rebuilding it
     * in SQL.
     *
     * The signature of a duplicate is a file that tests BOTH an offer's
     * eligibility state AND a cooperative's verification in the same place —
     * that combination is the rule, and nothing else has a reason to write it.
     *
     * Comments are stripped first. A scanner that reads its own prose reports
     * itself, and this module has paid for that five times (ADR-165).
     */
    private function eligibilityRuleDuplicatedOutsidePolicy(): array
    {
        $offenders = [];

        /* The rule itself, and this file — which must name the columns in order
           to look for them. */
        $exempt = ['OfferSupplyEligibility.php', 'OfferIntegrityRepository.php'];

        /* Through ModuleSourceIndex, never a directory walk of its own. P17
           established that exactly one class walks this tree: a fifteenth
           diagnostic that starts walking puts the 876 ms back, and topic 561
           is what notices (ADR-199). The first draft of this check walked the
           tree itself and topic 561 caught it. */
        foreach ($this->source->paths(['src/Application', 'src/Infrastructure', 'src/Domain']) as $path) {
            $name = basename($path);

            if (in_array($name, $exempt, true)) {
                continue;
            }

            /* Comments stripped. A scanner that reads its own prose reports
               itself, and this module has paid for that five times (ADR-165). */
            $code = $this->source->withoutComments($path);

            $offerRule = preg_match('/eligibility_status`?\s*=\s*[\'"]?eligible/i', $code) === 1;
            $cooperativeRule = preg_match('/verification_status`?\s*=\s*[\'"]?verified/i', $code) === 1;

            if ($offerRule && $cooperativeRule) {
                $offenders[] = $name;
            }
        }

        sort($offenders);

        return [
            'key' => 'offer_eligibility_rule_duplicated',
            'severity' => self::SEVERITY_ERROR,
            'count' => count($offenders),
            'sample' => implode(', ', $offenders),
            'target' => 'AdminTsCooperativeOffers',
        ];
    }
}
