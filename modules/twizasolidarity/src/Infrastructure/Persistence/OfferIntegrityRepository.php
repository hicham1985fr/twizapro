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

use Twiza\Solidarity\Domain\Access\CooperativeAction;
use Twiza\Solidarity\Domain\Access\CooperativeRole;
use Twiza\Solidarity\Domain\Access\OwnedResource;
use Twiza\Solidarity\Domain\Cooperative\CooperativeStatus;
use Twiza\Solidarity\Domain\Cooperative\VerificationStatus;
use Twiza\Solidarity\Domain\Offer\CapacityPeriod;
use Twiza\Solidarity\Domain\Offer\OfferEligibility;
use Twiza\Solidarity\Domain\Offer\OfferRevisionStatus;
use Twiza\Solidarity\Domain\Offer\OfferStatus;
use Twiza\Solidarity\Domain\Offer\OfferTermsFingerprint;
use Twiza\Solidarity\Domain\Offer\SupplyMode;
use Twiza\Solidarity\Domain\Capability\MarketplaceCapability;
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
            $this->halfDeclaredPreparation(),
            $this->preparationColumnNotNullable(),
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
            /* SSP-3B — cooperative offer revisions. */
            $this->revisionCardinalityGuardMissing(),
            $this->revisionTwoPendingForOffer(),
            $this->revisionWithoutOffer(),
            $this->revisionCooperativeMismatch(),
            $this->revisionFingerprintIncomplete(),
            $this->revisionBaseMoved(),
            $this->customerPathReachesOfferWriter(),
            $this->supplyConsumerReadsRevisions(),
            $this->writeSurfaceTrustsRequestTenant(),
            $this->revisionActionMatrixWidened(),
            $this->revisionDecidedWithoutEmployee(),
            $this->testFixtureRevisions(),
            /* SSP-4 — review, decision and promotion. */
            $this->approvedRevisionNotPromoted(),
            $this->decisionWithoutEmployee(),
            $this->openRevisionCarryingDecision(),
            $this->approvedPriceChangeWithoutHistory(),
            $this->priceProvenanceCrossesOffers(),
            $this->promotionSkipsFingerprint(),
            $this->promotionWritesForbiddenColumn(),
            $this->reviewActionUnguarded(),
            $this->customerPathReachesPromotion(),
            /* SSP-5 — cooperative product proposals. */
            $this->materializedWithoutResult(),
            $this->proposalProductMissing(),
            $this->proposalOfferCooperativeMismatch(),
            $this->proposalDecisionWithoutEmployee(),
            $this->proposalLinkedTooEarly(),
            $this->seededOfferNotDraft(),
            $this->moduleWritesCatalogue(),
            $this->simulationReachableFromProduction(),
            $this->observationBehavesLikeAllocation(),
            $this->capabilityOverrideUnknown(),
            $this->capabilityOverrideNotDelegable(),
            $this->capabilityOverrideWithoutEmployee(),
            $this->specialisationOrphan(),
            $this->specialisationUsedAsEligibility(),
            $this->capabilityAdministrationReachableFromFront(),
            $this->profileChangeDecidedWithoutEmployee(),
            $this->opportunityCandidateContradictsEligibility(),
            $this->opportunityWithoutSourceIdentity(),
            $this->opportunityWrittenWhileObservationOff(),
            $this->opportunityCandidateOrphan(),
            $this->shadowWithoutPolicyVersion(),
            $this->proposalSurfaceTrustsRequestTenant(),
            $this->submittedProposalIncomplete(),
            $this->testFixtureProposals(),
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

    /**
     * A pair with one side declared and the other not.
     *
     * Not storable through `OfferLeadTime`, which refuses it — so a row in
     * this state came from somewhere that bypassed the domain, and neither
     * half can be trusted. Reported, never repaired: turning NULL/5 into 0/5
     * would invent the same-day promise this phase exists to remove.
     */
    private function halfDeclaredPreparation(): array
    {
        $from = 'FROM `' . $this->offers() . '` o
                 WHERE (o.`preparation_days_min` IS NULL) <> (o.`preparation_days_max` IS NULL)';

        return $this->result(
            'offer_half_declared_preparation',
            self::SEVERITY_ERROR,
            'SELECT COUNT(*) ' . $from,
            'SELECT o.`code` ' . $from
        );
    }

    /**
     * The schema itself: absence must remain representable.
     *
     * If either column is put back to NOT NULL, or regains a DEFAULT of 0,
     * every future blank form field becomes a same-day promise again — and
     * nothing else in the system would look wrong.
     */
    private function preparationColumnNotNullable(): array
    {
        $offenders = 0;
        $sample = [];

        foreach (['preparation_days_min', 'preparation_days_max'] as $column) {
            $meta = (array) $this->db->executeS(
                'SELECT `IS_NULLABLE`, `COLUMN_DEFAULT` FROM information_schema.`COLUMNS`
                  WHERE `TABLE_SCHEMA` = DATABASE()
                    AND `TABLE_NAME` = \'' . pSQL($this->offers()) . '\'
                    AND `COLUMN_NAME` = \'' . pSQL($column) . '\'');

            if ($meta === []) {
                continue;
            }

            $default = $meta[0]['COLUMN_DEFAULT'];
            /* MariaDB reports "no default" as the literal string NULL. */
            $hasZeroDefault = $default !== null
                && strtoupper(trim((string) $default)) !== 'NULL'
                && trim((string) $default) !== '';

            if (strtoupper((string) $meta[0]['IS_NULLABLE']) !== 'YES') {
                ++$offenders;
                $sample[] = $column . ' is NOT NULL';
            } elseif ($hasZeroDefault) {
                ++$offenders;
                $sample[] = $column . ' defaults to ' . (string) $default;
            }
        }

        return [
            'key' => 'offer_preparation_not_nullable',
            'severity' => self::SEVERITY_ERROR,
            'count' => $offenders,
            'sample' => implode('; ', $sample),
            'target' => 'AdminTsCooperativeOffers',
        ];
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
        /* P17-D2.1 — NULL-SAFE. `max < 1` is NULL in SQL, not true, so once
           the column became nullable a made-to-order offer that declared
           NOTHING slipped past this check entirely — the exact offer the rule
           exists to catch. */
        $from = 'FROM `' . $this->offers() . '` o
                 WHERE o.`default_supply_mode` = \'' . pSQL(SupplyMode::MADE_TO_ORDER) . '\'
                   AND (o.`preparation_days_max` IS NULL OR o.`preparation_days_max` < 1)';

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
    /* ═══════════════ SSP-3B — cooperative offer revisions ═══════════════ */

    /**
     * The database is not enforcing "one pending revision per offer".
     *
     * D7 says that rule is the DATABASE'S, not PHP's, because two simultaneous
     * requests can both pass a check made before either wrote. If the generated
     * column or its unique index is missing — a hand-edited schema, a restore
     * from a dump taken mid-migration — the guarantee silently becomes a hope.
     *
     * ERROR, and it is the first thing to fix: every other revision check below
     * assumes this one passes.
     */
    private function revisionCardinalityGuardMissing(): array
    {
        if (!$this->tableExists(OfferRevisionRepository::TABLE)) {
            return $this->staticResult('revision_cardinality_guard_missing',
                self::SEVERITY_ERROR, 1, 'the revision table does not exist');
        }

        $table = _DB_PREFIX_ . OfferRevisionRepository::TABLE;
        $missing = [];

        $column = $this->db->executeS(
            'SHOW COLUMNS FROM `' . $table . '` LIKE \'pending_offer_key\'');

        if (!is_array($column) || $column === []) {
            $missing[] = 'pending_offer_key column';
        }

        $index = $this->db->executeS(
            'SHOW INDEX FROM `' . $table . '` WHERE `Key_name` = \'uq_ts_offer_revision_pending\'');

        if (!is_array($index) || $index === []) {
            $missing[] = 'uq_ts_offer_revision_pending index';
        } elseif ((int) $index[0]['Non_unique'] !== 0) {
            $missing[] = 'the pending index exists but is not unique';
        }

        return $this->staticResult('revision_cardinality_guard_missing',
            self::SEVERITY_ERROR, count($missing), implode(', ', $missing));
    }

    /**
     * Two revisions of one offer are both still open.
     *
     * The unique index makes this impossible, which is exactly why it is worth
     * asking: a count above zero means the guard above is gone, and two
     * reviewers are about to disagree about which proposal is the real one.
     */
    private function revisionTwoPendingForOffer(): array
    {
        if (!$this->tableExists(OfferRevisionRepository::TABLE)) {
            return $this->staticResult('revision_two_pending_for_offer', self::SEVERITY_ERROR, 0, '');
        }

        $from = 'FROM (SELECT `id_ts_cooperative_product_offer` AS o
                       FROM `' . _DB_PREFIX_ . OfferRevisionRepository::TABLE . '`
                       WHERE `revision_status` IN ("draft","submitted")
                       GROUP BY `id_ts_cooperative_product_offer`
                       HAVING COUNT(*) > 1) d';

        return $this->result('revision_two_pending_for_offer', self::SEVERITY_ERROR,
            'SELECT COUNT(*) ' . $from, 'SELECT d.o ' . $from);
    }

    /** A revision whose offer has been deleted. Evidence pointing at nothing. */
    private function revisionWithoutOffer(): array
    {
        if (!$this->tableExists(OfferRevisionRepository::TABLE)) {
            return $this->staticResult('revision_offer_missing', self::SEVERITY_ERROR, 0, '');
        }

        $from = 'FROM `' . _DB_PREFIX_ . OfferRevisionRepository::TABLE . '` r
                 LEFT JOIN `' . _DB_PREFIX_ . OfferRepository::TABLE . '` o
                     ON o.`id_ts_cooperative_product_offer` = r.`id_ts_cooperative_product_offer`
                 WHERE o.`id_ts_cooperative_product_offer` IS NULL';

        return $this->result('revision_offer_missing', self::SEVERITY_ERROR,
            'SELECT COUNT(*) ' . $from, 'SELECT r.`code` ' . $from);
    }

    /**
     * A revision whose cooperative is not its offer's cooperative.
     *
     * The revision carries the cooperative denormalised so the tenant
     * predicate never depends on a join. That is only safe while the two
     * agree, and this is the check that says so — a disagreement is a tenant
     * boundary that has already been crossed somewhere.
     */
    private function revisionCooperativeMismatch(): array
    {
        if (!$this->tableExists(OfferRevisionRepository::TABLE)) {
            return $this->staticResult('revision_cooperative_mismatch', self::SEVERITY_ERROR, 0, '');
        }

        $from = 'FROM `' . _DB_PREFIX_ . OfferRevisionRepository::TABLE . '` r
                 INNER JOIN `' . _DB_PREFIX_ . OfferRepository::TABLE . '` o
                     ON o.`id_ts_cooperative_product_offer` = r.`id_ts_cooperative_product_offer`
                 WHERE o.`id_ts_cooperative` <> r.`id_ts_cooperative`';

        return $this->result('revision_cooperative_mismatch', self::SEVERITY_ERROR,
            'SELECT COUNT(*) ' . $from, 'SELECT r.`code` ' . $from);
    }

    /**
     * A revision with no usable base fingerprint.
     *
     * SSP-4 refuses a stale revision by recomputing this and comparing. A row
     * whose fingerprint is empty or the wrong length cannot be compared at
     * all, so it would either be approved without the check or refused forever
     * — and neither is a decision anybody took.
     */
    private function revisionFingerprintIncomplete(): array
    {
        if (!$this->tableExists(OfferRevisionRepository::TABLE)) {
            return $this->staticResult('revision_base_fingerprint_incomplete', self::SEVERITY_ERROR, 0, '');
        }

        $from = 'FROM `' . _DB_PREFIX_ . OfferRevisionRepository::TABLE . '` r
                 WHERE CHAR_LENGTH(r.`base_fingerprint`) <> 64
                    OR r.`base_fingerprint` REGEXP \'[^0-9a-f]\'';

        return $this->result('revision_base_fingerprint_incomplete', self::SEVERITY_ERROR,
            'SELECT COUNT(*) ' . $from, 'SELECT r.`code` ' . $from);
    }

    /**
     * A pending revision whose offer has moved underneath it.
     *
     * WARNING, not an error. It is the ordinary consequence of TWIZA editing an
     * offer while a cooperative had a proposal open, and SSP-4 will refuse the
     * approval as a conflict when it happens. Reporting it lets an operator
     * tell the cooperative before the refusal, rather than after.
     *
     * Computed in PHP because the fingerprint's canonicalisation lives in the
     * domain, and a second implementation of it in SQL is the exact defect
     * ADR-212 spent a phase removing.
     */
    private function revisionBaseMoved(): array
    {
        /* ── EIGHT COLUMNS FOR A NINE-FIELD FINGERPRINT ──
           `fulfilment_execution_mode` was added to
           `OfferTermsFingerprint::fields()` by P17-D6.1 — its own comment
           says the fingerprint is what detects a stale base and that
           leaving the mode out would let two concurrent revisions each
           change it while the conflict guard reported agreement. The
           SELECT below was not updated, so `extract()` read NULL for it
           and EVERY open revision fingerprinted differently from its own
           base. The first revision this module ever received was
           therefore reported as « the base moved » while nothing had
           moved at all.

           A list of the fingerprint's fields, spelt in a query that does
           not own it. The same shape as the batch-opening origins, two
           files apart. */
        if (!$this->tableExists(OfferRevisionRepository::TABLE)) {
            return $this->staticResult('revision_base_moved', self::SEVERITY_WARNING, 0, '');
        }

        $rows = $this->db->executeS(
            'SELECT r.`code`, r.`base_fingerprint`,
                    o.`purchase_price`, o.`minimum_quantity`, o.`maximum_quantity`,
                    o.`preparation_days_min`, o.`preparation_days_max`,
                    o.`production_capacity_quantity`, o.`production_capacity_period`,
                    o.`default_supply_mode`, o.`fulfilment_execution_mode`
             FROM `' . _DB_PREFIX_ . OfferRevisionRepository::TABLE . '` r
             INNER JOIN `' . _DB_PREFIX_ . OfferRepository::TABLE . '` o
                 ON o.`id_ts_cooperative_product_offer` = r.`id_ts_cooperative_product_offer`
             WHERE r.`revision_status` IN ("draft","submitted")');

        $stale = [];

        foreach (is_array($rows) ? $rows : [] as $row) {
            if (!OfferTermsFingerprint::matches((string) $row['base_fingerprint'],
                OfferTermsFingerprint::of(OfferTermsFingerprint::extract($row)))) {
                $stale[] = (string) $row['code'];
            }
        }

        return $this->staticResult('revision_base_moved', self::SEVERITY_WARNING,
            count($stale), implode(', ', array_slice($stale, 0, self::SAMPLE_LIMIT)));
    }

    /**
     * A cooperative-facing path that can reach the broad offer writer.
     *
     * `OfferRepository::save()` writes the WHOLE offer row — `status`,
     * `eligibility_status` and `active` included. It is the employee's writer.
     * A customer-facing file that names it is one call away from letting a form
     * approve its own offer, and no amount of care in the calling code makes
     * that safe to leave lying around (ADR-215).
     *
     * ERROR. Source, through `ModuleSourceIndex` (ADR-199), comments stripped
     * (ADR-165) — this file discusses the class by name and would otherwise
     * report itself.
     */
    private function customerPathReachesOfferWriter(): array
    {
        $offenders = [];

        foreach ($this->customerFacingClosure() as $name => $code) {
            /* Naming `OfferRepository::TABLE` in a scoped SELECT is fine and is
               what the revision repository legitimately does. The danger is the
               WRITERS: `save()` writes the whole offer row including `status`,
               `eligibility_status` and `active`, and `changeStatus()` moves the
               offer's own machine. Neither belongs on a customer path. */
            if (strpos($code, 'OfferRepository') === false) {
                continue;
            }

            if (preg_match('/->\s*(save|changeStatus)\s*\(/', $code) === 1) {
                $offenders[] = $name;
            }
        }

        sort($offenders);
        $offenders = array_values(array_unique($offenders));

        return $this->staticResult('revision_write_path_reaches_offer_writer',
            self::SEVERITY_ERROR, count($offenders), implode(', ', $offenders));
    }

    /**
     * Every module class a front controller can actually reach.
     *
     * REACHABILITY, NOT A DIRECTORY, AND NOT AN EXEMPTION LIST.
     *
     * The first version of the check above scanned `src/Application/Offer`
     * wholesale and reported `CooperativeStateCascade` — an employee-triggered
     * class that names `OfferRepository::TABLE` and no customer can reach. The
     * honest fix was not to exempt it by name, which is how a scanner goes
     * blunt one file at a time; it was to ask the question the check is really
     * asking. A class is customer-facing when a front controller can get to it.
     *
     * Starts at `controllers/front`, follows this module's own `use`
     * statements, and stops when nothing new appears.
     *
     * @return array<string, string> basename → comment-stripped source
     */
    private function customerFacingClosure(): array
    {
        $base = dirname(__DIR__, 2);
        $seen = [];
        $queue = [];

        foreach ($this->source->paths(['controllers/front']) as $path) {
            if (substr($path, -4) === '.php' && basename($path) !== 'index.php') {
                $queue[] = $path;
            }
        }

        while ($queue !== []) {
            $path = array_shift($queue);
            $name = basename($path);

            if (isset($seen[$name]) || !is_file($path)) {
                continue;
            }

            $code = $this->source->withoutComments($path);
            $seen[$name] = $code;

            /* `use Twiza\Solidarity\Application\Offer\Something;` → the file it
               names. Anything outside this module's namespace is not ours to
               follow. */
            if (preg_match_all('/use\s+Twiza\\\\Solidarity\\\\([A-Za-z0-9_\\\\]+);/', $code, $m) === 0) {
                continue;
            }

            foreach ($m[1] as $class) {
                $queue[] = $base . '/src/' . str_replace('\\', '/', $class) . '.php';
            }
        }

        return $seen;
    }

    /**
     * A supply-eligibility consumer that reads the revision table.
     *
     * The whole of SSP-3B rests on one sentence: a pending revision is not an
     * offer. The moment availability, replenishment, the back office listing or
     * the cooperative read model joins this table to decide what can supply,
     * a proposal nobody approved is operational.
     *
     * ERROR, and source-level, because it is a mistake that would pass every
     * behavioural test on a shop with no pending revisions.
     */
    private function supplyConsumerReadsRevisions(): array
    {
        $consumers = [
            'src/Infrastructure/Persistence/AvailabilityRepository.php',
            'src/Application/Replenishment/ReplenishmentOfferSelectionService.php',
            'src/Infrastructure/Persistence/OfferRepository.php',
            'src/Infrastructure/Persistence/CooperativeSpaceRepository.php',
            'src/Domain/Offer/OfferSupplyEligibility.php',
        ];

        $offenders = [];

        foreach ($consumers as $relative) {
            $path = dirname(__DIR__, 3) . '/' . $relative;

            if (!is_file($path)) {
                continue;
            }

            $code = $this->source->withoutComments($path);

            if (strpos($code, OfferRevisionRepository::TABLE) !== false
                || strpos($code, 'OfferRevisionRepository') !== false
                || strpos($code, 'ts_offer_revision') !== false) {
                $offenders[] = basename($relative);
            }
        }

        sort($offenders);

        return $this->staticResult('revision_read_by_supply_consumer',
            self::SEVERITY_ERROR, count($offenders), implode(', ', $offenders));
    }

    /**
     * A write surface that takes the cooperative from the request.
     *
     * The SSP-1 invariant, asserted against the files that can now be posted
     * to: a client-supplied identifier may name a row, never a tenant. A
     * `getValue('id_ts_cooperative')` anywhere in a front controller or a
     * write service is that invariant already broken.
     */
    private function writeSurfaceTrustsRequestTenant(): array
    {
        $offenders = [];
        $paths = $this->source->paths(['controllers/front', 'src/Application/Offer']);

        foreach ($paths as $path) {
            if (substr($path, -4) !== '.php') {
                continue;
            }

            $code = $this->source->withoutComments($path);

            if (preg_match('/(getValue|_REQUEST|_POST|_GET)\s*[\(\[]\s*[\'"][^\'"]*(id_ts_cooperative|cooperative_id)/i', $code) === 1) {
                $offenders[] = basename($path);
            }
        }

        sort($offenders);

        return $this->staticResult('revision_write_surface_trusts_request_tenant',
            self::SEVERITY_ERROR, count($offenders), implode(', ', $offenders));
    }

    /**
     * An action a role should not have, granted by the matrix.
     *
     * D2 and D3 are a decision about who speaks for a cooperative, and they
     * live in one table (`CooperativeAction::matrix()`). This asserts the two
     * that matter at runtime rather than only in the test suite: an operator
     * cannot submit and cannot withdraw. A shop running a patched build with a
     * widened matrix reports it here.
     */
    private function revisionActionMatrixWidened(): array
    {
        $violations = [];

        foreach ([CooperativeAction::SUBMIT, CooperativeAction::WITHDRAW] as $privileged) {
            if (CooperativeAction::permits(CooperativeRole::OPERATOR,
                OwnedResource::OFFER_REVISION, $privileged)) {
                $violations[] = 'operator may ' . $privileged;
            }
        }

        /* And nothing at all on the offer itself: a cooperative proposes, it
           does not write the operational record (ADR-213). */
        foreach (CooperativeAction::all() as $action) {
            foreach (CooperativeRole::all() as $role) {
                if (CooperativeAction::permits($role, OwnedResource::OFFER, $action)) {
                    $violations[] = $role . ' may ' . $action . ' the offer itself';
                }
            }
        }

        return $this->staticResult('revision_action_matrix_widened',
            self::SEVERITY_ERROR, count($violations), implode(', ', $violations));
    }

    /**
     * A revision that reached a review outcome without an employee.
     *
     * SSP-3B writes no approval, rejection or conflict at all, so any row in
     * one of those states already came from somewhere this phase does not
     * have. When SSP-4 ships, the same check keeps meaning what it means:
     * a decision is an employee's act or it is not a decision.
     */
    private function revisionDecidedWithoutEmployee(): array
    {
        if (!$this->tableExists(OfferRevisionRepository::TABLE)) {
            return $this->staticResult('revision_decided_without_employee', self::SEVERITY_ERROR, 0, '');
        }

        $states = implode(',', array_map(static function (string $s): string {
            return '"' . pSQL($s) . '"';
        }, OfferRevisionStatus::reviewOutcomes()));

        $from = 'FROM `' . _DB_PREFIX_ . OfferRevisionRepository::TABLE . '` r
                 WHERE r.`revision_status` IN (' . $states . ')
                   AND (r.`decided_by_employee` IS NULL OR r.`decided_by_employee` = 0)';

        return $this->result('revision_decided_without_employee', self::SEVERITY_ERROR,
            'SELECT COUNT(*) ' . $from, 'SELECT r.`code` ' . $from);
    }

    /** TEST fixtures left behind by a verification harness. */
    private function testFixtureRevisions(): array
    {
        if (!$this->tableExists(OfferRevisionRepository::TABLE)) {
            return $this->staticResult('revision_test_fixtures', self::SEVERITY_WARNING, 0, '');
        }

        $from = 'FROM `' . _DB_PREFIX_ . OfferRevisionRepository::TABLE . '` r
                 WHERE r.`code` LIKE "TEST-%"';

        return $this->result('revision_test_fixtures', self::SEVERITY_WARNING,
            'SELECT COUNT(*) ' . $from, 'SELECT r.`code` ' . $from);
    }

    /* ═══════════════ SSP-4 — review, decision and promotion ═══════════════ */

    /**
     * An approved revision whose terms never reached the offer.
     *
     * ┌──────────────────────────────────────────────────────────────────┐
     * │  THE ONE THING THE PROMOTION TRANSACTION EXISTS TO PREVENT.      │
     * └──────────────────────────────────────────────────────────────────┘
     *
     * Approval promotes eight columns and closes the revision in one
     * transaction, so this can only be non-zero if the transaction was not one
     * — a rollback that half-committed, a hand-edited row, or a restore from a
     * dump taken mid-write. Compared column by column, with NULL treated as a
     * value rather than as "no opinion".
     */
    private function approvedRevisionNotPromoted(): array
    {
        if (!$this->tableExists(OfferRevisionRepository::TABLE)) {
            return $this->staticResult('revision_approved_not_promoted', self::SEVERITY_ERROR, 0, '');
        }

        $r = _DB_PREFIX_ . OfferRevisionRepository::TABLE;
        $o = $this->offers();

        $from = 'FROM `' . $r . '` r
                 INNER JOIN `' . $o . '` o
                     ON o.`id_ts_cooperative_product_offer` = r.`id_ts_cooperative_product_offer`
                 WHERE r.`revision_status` = "approved"
                   AND (o.`purchase_price` <> r.`purchase_price`
                        OR o.`minimum_quantity` <> r.`minimum_quantity`
                        OR NOT (o.`maximum_quantity` <=> r.`maximum_quantity`)
                        OR o.`preparation_days_min` <> r.`preparation_days_min`
                        OR o.`preparation_days_max` <> r.`preparation_days_max`
                        OR NOT (o.`production_capacity_quantity` <=> r.`production_capacity_quantity`)
                        OR NOT (o.`production_capacity_period` <=> r.`production_capacity_period`)
                        OR o.`default_supply_mode` <> r.`default_supply_mode`
                        OR NOT (o.`fulfilment_execution_mode` <=> r.`fulfilment_execution_mode`))';

        return $this->result('revision_approved_not_promoted', self::SEVERITY_ERROR,
            'SELECT COUNT(*) ' . $from, 'SELECT r.`code` ' . $from);
    }

    /**
     * A decision with nobody behind it, or no moment attached to it.
     *
     * Every terminal state except `withdrawn` is TWIZA's act, and a decision
     * that cannot name its employee is the record this table exists to make
     * impossible to lose. `withdrawn` is deliberately excluded: the
     * cooperative takes that one, and no employee is involved.
     */
    private function decisionWithoutEmployee(): array
    {
        if (!$this->tableExists(OfferRevisionRepository::TABLE)) {
            return $this->staticResult('revision_decision_without_employee', self::SEVERITY_ERROR, 0, '');
        }

        $from = 'FROM `' . _DB_PREFIX_ . OfferRevisionRepository::TABLE . '` r
                 WHERE r.`revision_status` IN ("approved", "rejected", "conflict")
                   AND (r.`decided_by_employee` IS NULL OR r.`decided_by_employee` = 0
                        OR r.`decided_at` IS NULL)';

        return $this->result('revision_decision_without_employee', self::SEVERITY_ERROR,
            'SELECT COUNT(*) ' . $from, 'SELECT r.`code` ' . $from);
    }

    /**
     * A revision still open for review that already carries a decision.
     *
     * The reverse of the check above, and it catches a different fault: a
     * decision that was written and then somehow not accompanied by the state
     * change, which would leave the revision reviewable a second time by
     * somebody who cannot see that it was already answered.
     */
    private function openRevisionCarryingDecision(): array
    {
        if (!$this->tableExists(OfferRevisionRepository::TABLE)) {
            return $this->staticResult('revision_open_but_decided', self::SEVERITY_ERROR, 0, '');
        }

        $from = 'FROM `' . _DB_PREFIX_ . OfferRevisionRepository::TABLE . '` r
                 WHERE r.`revision_status` IN ("draft", "submitted")
                   AND (r.`decided_by_employee` IS NOT NULL OR r.`decided_at` IS NOT NULL
                        OR r.`decision_reason` <> "")';

        return $this->result('revision_open_but_decided', self::SEVERITY_ERROR,
            'SELECT COUNT(*) ' . $from, 'SELECT r.`code` ' . $from);
    }

    /**
     * An approved price change with no journal row behind it.
     *
     * The price journal is the operational record of what an offer has cost
     * over time, and settlement reconciliation reads it. An approval that moved
     * the price without appending to it would leave a gap nothing else can
     * reconstruct.
     *
     * Only checked where the provenance column exists — before schema 20 the
     * link between a price row and the revision that caused it is not recorded,
     * and guessing at it would produce false findings.
     */
    private function approvedPriceChangeWithoutHistory(): array
    {
        if (!$this->tableExists(OfferRevisionRepository::TABLE)
            || !$this->columnExists(OfferRepository::TABLE_PRICE_HISTORY, 'id_ts_offer_revision')) {
            return $this->staticResult('revision_price_change_unjournalled', self::SEVERITY_ERROR, 0, '');
        }

        $r = _DB_PREFIX_ . OfferRevisionRepository::TABLE;
        $h = _DB_PREFIX_ . OfferRepository::TABLE_PRICE_HISTORY;

        /* An approved revision whose price differs from the row BEFORE it, and
           for which no history row names it. */
        $from = 'FROM `' . $r . '` r
                 WHERE r.`revision_status` = "approved"
                   AND NOT EXISTS (
                       SELECT 1 FROM `' . $h . '` h
                       WHERE h.`id_ts_offer_revision` = r.`id_ts_offer_revision`)
                   AND EXISTS (
                       SELECT 1 FROM `' . $h . '` h2
                       WHERE h2.`id_ts_cooperative_product_offer` = r.`id_ts_cooperative_product_offer`
                         AND h2.`new_price` <> r.`purchase_price`
                         AND h2.`changed_at` <= r.`decided_at`)';

        return $this->result('revision_price_change_unjournalled', self::SEVERITY_ERROR,
            'SELECT COUNT(*) ' . $from, 'SELECT r.`code` ' . $from);
    }

    /**
     * A price row whose provenance points at another offer's revision.
     *
     * The link is written by one statement inside the promotion transaction,
     * so it can only be wrong if something else wrote it. It would misattribute
     * one cooperative's price change to another's proposal, which is a
     * commercial claim about the wrong party.
     */
    private function priceProvenanceCrossesOffers(): array
    {
        if (!$this->tableExists(OfferRevisionRepository::TABLE)
            || !$this->columnExists(OfferRepository::TABLE_PRICE_HISTORY, 'id_ts_offer_revision')) {
            return $this->staticResult('revision_price_provenance_mismatch', self::SEVERITY_ERROR, 0, '');
        }

        $from = 'FROM `' . _DB_PREFIX_ . OfferRepository::TABLE_PRICE_HISTORY . '` h
                 INNER JOIN `' . _DB_PREFIX_ . OfferRevisionRepository::TABLE . '` r
                     ON r.`id_ts_offer_revision` = h.`id_ts_offer_revision`
                 WHERE h.`id_ts_offer_revision` IS NOT NULL
                   AND r.`id_ts_cooperative_product_offer` <> h.`id_ts_cooperative_product_offer`';

        return $this->result('revision_price_provenance_mismatch', self::SEVERITY_ERROR,
            'SELECT COUNT(*) ' . $from, 'SELECT h.`id_ts_offer_price_history` ' . $from);
    }

    /**
     * The promotion path stopped checking the fingerprint, or checks it early.
     *
     * Two different faults, one check. A promotion with no comparison at all
     * would overwrite newer terms with a stale proposal. A comparison made
     * BEFORE the lock proves only that the offer was unchanged at a moment
     * that has already passed (ADR-216, ADR-218).
     */
    private function promotionSkipsFingerprint(): array
    {
        $offenders = [];

        foreach ($this->source->paths(['src/Application/Offer']) as $path) {
            if (basename($path) !== 'OfferRevisionReviewService.php') {
                continue;
            }

            $code = $this->source->withoutComments($path);

            /* ORDERING IS ONLY MEANINGFUL WITHIN ONE METHOD.
             *
             * The first version of this check compared the file positions of
             * `lockOffer(` and `matches(` and reported the service as broken:
             * the lock lives in `loadUnderLock()`, which is declared at the
             * bottom of the class, while the comparison is in `approve()` near
             * the top. Text position is not execution order, and a check that
             * confuses them reports correct code. Each claim below is made
             * against the method that has to satisfy it. */
            $approve = self::methodBody($code, 'approve');
            $load = self::methodBody($code, 'loadUnderLock');
            $file = basename($path);

            if (strpos($approve, 'OfferTermsFingerprint::matches(') === false) {
                $offenders[] = $file . ': approve() makes no fingerprint comparison';
            }

            /* The row it compares must be the LOCKED one. `approve()` gets its
               offer from `loadUnderLock()` and from nowhere else. */
            if (strpos($load, 'lockOffer(') === false) {
                $offenders[] = $file . ': the offer is never locked';
            }

            if (strpos($approve, "\$loaded['offer']") === false
                && strpos($approve, '$offer = $loaded') === false) {
                $offenders[] = $file . ': approve() does not take its offer from the locked read';
            }

            /* Lock order, documented and enforced: revision, then offer. */
            $lockRevision = strpos($load, 'lockRevision(');
            $lockOffer = strpos($load, 'lockOffer(');

            if ($lockRevision === false || $lockOffer === false || $lockRevision > $lockOffer) {
                $offenders[] = $file . ': locks are not taken revision-then-offer';
            }

            /* And within approve(), comparing precedes promoting. */
            $compare = strpos($approve, 'OfferTermsFingerprint::matches(');
            $promote = strpos($approve, 'promoteTerms(');

            if ($compare !== false && $promote !== false && $compare > $promote) {
                $offenders[] = $file . ': terms are promoted before the fingerprint is compared';
            }
        }

        return $this->staticResult('revision_promotion_skips_fingerprint',
            self::SEVERITY_ERROR, count($offenders), implode('; ', $offenders));
    }

    /**
     * The promotion writes a column it may not write.
     *
     * `promoteTerms()` builds its row from a literal list. A column outside
     * `promotableColumns()` appearing in it would mean an approval could change
     * an offer's status, eligibility, activity or identity — which is exactly
     * the reason promotion does not go through `OfferRepository::save()`.
     */
    private function promotionWritesForbiddenColumn(): array
    {
        $offenders = [];

        foreach ($this->source->paths(['src/Infrastructure/Persistence']) as $path) {
            if (basename($path) !== 'OfferPromotionRepository.php') {
                continue;
            }

            $code = $this->source->withoutComments($path);
            $start = strpos($code, 'function promoteTerms(');

            if ($start === false) {
                $offenders[] = 'promoteTerms() is missing';

                continue;
            }

            $rest = substr($code, $start);
            $end = strpos($rest, "\n    public function ", 1);
            $body = $end === false ? $rest : substr($rest, 0, $end);

            foreach (OfferPromotionRepository::protectedColumns() as $forbidden) {
                if (strpos($body, "'" . $forbidden . "' =>") !== false) {
                    $offenders[] = 'promoteTerms() writes ' . $forbidden;
                }
            }
        }

        return $this->staticResult('revision_promotion_writes_forbidden_column',
            self::SEVERITY_ERROR, count($offenders), implode(', ', $offenders));
    }

    /**
     * A review decision reachable without a POST, a token or a permission.
     *
     * PrestaShop requires an authenticated employee and a valid admin token
     * before a `ModuleAdminController` action runs, and this module's offers
     * tab additionally requires `tabAccess['edit']` and a POST for every write.
     * A review action outside that guarded list would inherit none of it.
     */
    private function reviewActionUnguarded(): array
    {
        $offenders = [];

        foreach ($this->source->paths(['controllers/admin']) as $path) {
            if (basename($path) !== 'AdminTsCooperativeOffersController.php') {
                continue;
            }

            $code = $this->source->withoutComments($path);

            foreach (['submitTsRevisionApprove', 'submitTsRevisionReject'] as $action) {
                if (strpos($code, $action) === false) {
                    $offenders[] = $action . ' is missing';

                    continue;
                }

                /* It must appear in the write-actions list, which is what
                   applies the permission and POST checks. */
                $guard = strpos($code, '$writeActions = [');
                $listEnd = $guard === false ? false : strpos($code, '];', $guard);

                if ($guard === false || $listEnd === false
                    || strpos(substr($code, $guard, $listEnd - $guard), $action) === false) {
                    $offenders[] = $action . ' is not in the guarded write list';
                }
            }

            if (strpos($code, "REQUEST_METHOD'] !== 'POST'") === false) {
                $offenders[] = 'the tab no longer requires POST for writes';
            }
        }

        return $this->staticResult('revision_review_action_unguarded',
            self::SEVERITY_ERROR, count($offenders), implode('; ', $offenders));
    }

    /**
     * A customer-facing file can reach the promotion writer.
     *
     * `OfferPromotionRepository` is the only class that may write an offer's
     * terms, and it is employee-side. It lives in its own file precisely so
     * that a customer path holding a reference to it is a visible fact rather
     * than a possibility (ADR-215, ADR-218).
     */
    private function customerPathReachesPromotion(): array
    {
        $offenders = [];
        $customerFacing = [
            'CooperativeOfferRevisionService.php',
            'CooperativeSpaceReadModel.php',
            'CooperativeSpaceRepository.php',
            'OfferRevisionRepository.php',
            'cooperativespace.php',
        ];

        foreach ($this->source->paths(['src', 'controllers/front']) as $path) {
            if (!in_array(basename($path), $customerFacing, true)) {
                continue;
            }

            $code = $this->source->withoutComments($path);

            foreach (['OfferPromotionRepository', 'OfferRevisionReviewService'] as $employeeOnly) {
                if (strpos($code, $employeeOnly) !== false) {
                    $offenders[] = basename($path) . ' names ' . $employeeOnly;
                }
            }
        }

        return $this->staticResult('revision_customer_path_reaches_promotion',
            self::SEVERITY_ERROR, count($offenders), implode(', ', $offenders));
    }

    /**
     * One method's body, so an ordering claim is made about the method that
     * has to satisfy it rather than about where a file happens to declare it.
     *
     * Slices to the next declaration of any visibility, with no upper bound —
     * a fixed window is a guess about how long a method is allowed to be.
     */
    private static function methodBody(string $code, string $method): string
    {
        $start = strpos($code, 'function ' . $method . '(');

        if ($start === false) {
            return '';
        }

        $rest = substr($code, $start);

        if (preg_match('/\n    (?:(?:final|abstract|public|private|protected|static)\s+)+function /',
            $rest, $m, PREG_OFFSET_CAPTURE, 1) === 1) {
            return substr($rest, 0, $m[0][1]);
        }

        return $rest;
    }

    /** Does a column exist? Used to keep pre-schema-20 shops quiet. */
    private function columnExists(string $table, string $column): bool
    {
        $rows = $this->db->executeS(
            'SHOW COLUMNS FROM `' . _DB_PREFIX_ . pSQL($table) . '` LIKE \'' . pSQL($column) . '\'');

        return is_array($rows) && $rows !== [];
    }

    /* ═══════════════ SSP-5 — cooperative product proposals ═══════════════ */

    /**
     * A materialised proposal with nothing to show for it.
     *
     * `materialized` means an employee linked a canonical product and a draft
     * offer was seeded, in one transaction. A row in that state missing either
     * is a transaction that was not one.
     */
    private function materializedWithoutResult(): array
    {
        if (!$this->tableExists(ProductProposalRepository::TABLE)) {
            return $this->staticResult('proposal_materialized_without_result', self::SEVERITY_ERROR, 0, '');
        }

        $from = 'FROM `' . _DB_PREFIX_ . ProductProposalRepository::TABLE . '` p
                 WHERE p.`status` = "materialized"
                   AND (p.`resulting_id_product` IS NULL
                        OR p.`resulting_id_ts_cooperative_product_offer` IS NULL
                        OR p.`materialized_by_employee` IS NULL
                        OR p.`materialized_at` IS NULL)';

        return $this->result('proposal_materialized_without_result', self::SEVERITY_ERROR,
            'SELECT COUNT(*) ' . $from, 'SELECT p.`code` ' . $from);
    }

    /**
     * A proposal pointing at a catalogue product that no longer exists.
     *
     * The module holds `id_product` across a boundary it does not own and
     * without a foreign key, so a deletion in PrestaShop reports here rather
     * than cascading (the same reasoning as `offer_product_missing`).
     */
    private function proposalProductMissing(): array
    {
        if (!$this->tableExists(ProductProposalRepository::TABLE)) {
            return $this->staticResult('proposal_product_missing', self::SEVERITY_ERROR, 0, '');
        }

        $from = 'FROM `' . _DB_PREFIX_ . ProductProposalRepository::TABLE . '` p
                 LEFT JOIN `' . _DB_PREFIX_ . 'product` pr ON pr.`id_product` = p.`resulting_id_product`
                 WHERE p.`resulting_id_product` IS NOT NULL AND pr.`id_product` IS NULL';

        return $this->result('proposal_product_missing', self::SEVERITY_ERROR,
            'SELECT COUNT(*) ' . $from, 'SELECT p.`code` ' . $from);
    }

    /**
     * A proposal whose resulting offer belongs to somebody else.
     *
     * The seeded offer takes its cooperative from the proposal, in one
     * statement. These disagreeing would mean one cooperative's proposal
     * produced another's supply arrangement — a commercial claim about the
     * wrong party.
     */
    private function proposalOfferCooperativeMismatch(): array
    {
        if (!$this->tableExists(ProductProposalRepository::TABLE)) {
            return $this->staticResult('proposal_offer_cooperative_mismatch', self::SEVERITY_ERROR, 0, '');
        }

        $from = 'FROM `' . _DB_PREFIX_ . ProductProposalRepository::TABLE . '` p
                 INNER JOIN `' . $this->offers() . '` o
                     ON o.`id_ts_cooperative_product_offer` = p.`resulting_id_ts_cooperative_product_offer`
                 WHERE p.`resulting_id_ts_cooperative_product_offer` IS NOT NULL
                   AND (o.`id_ts_cooperative` <> p.`id_ts_cooperative`
                        OR o.`id_product` <> p.`resulting_id_product`)';

        return $this->result('proposal_offer_cooperative_mismatch', self::SEVERITY_ERROR,
            'SELECT COUNT(*) ' . $from, 'SELECT p.`code` ' . $from);
    }

    /**
     * A decision with nobody behind it.
     *
     * Every state past `submitted` except `withdrawn` is TWIZA's act.
     * `withdrawn` is excluded because the cooperative takes it.
     */
    private function proposalDecisionWithoutEmployee(): array
    {
        if (!$this->tableExists(ProductProposalRepository::TABLE)) {
            return $this->staticResult('proposal_decision_without_employee', self::SEVERITY_ERROR, 0, '');
        }

        $from = 'FROM `' . _DB_PREFIX_ . ProductProposalRepository::TABLE . '` p
                 WHERE p.`status` IN ("under_review", "changes_requested", "approved",
                                      "rejected", "materialized")
                   AND (p.`reviewed_by_employee` IS NULL OR p.`reviewed_by_employee` = 0
                        OR p.`reviewed_at` IS NULL)';

        return $this->result('proposal_decision_without_employee', self::SEVERITY_ERROR,
            'SELECT COUNT(*) ' . $from, 'SELECT p.`code` ' . $from);
    }

    /**
     * A proposal that carries a catalogue product it has no right to.
     *
     * Only a materialised proposal links a product. Anything earlier holding
     * one means a link was written outside the transaction that is supposed to
     * be the only way to write it.
     */
    private function proposalLinkedTooEarly(): array
    {
        if (!$this->tableExists(ProductProposalRepository::TABLE)) {
            return $this->staticResult('proposal_linked_before_materialisation', self::SEVERITY_ERROR, 0, '');
        }

        $from = 'FROM `' . _DB_PREFIX_ . ProductProposalRepository::TABLE . '` p
                 WHERE p.`status` <> "materialized"
                   AND (p.`resulting_id_product` IS NOT NULL
                        OR p.`resulting_id_ts_cooperative_product_offer` IS NOT NULL)';

        return $this->result('proposal_linked_before_materialisation', self::SEVERITY_ERROR,
            'SELECT COUNT(*) ' . $from, 'SELECT p.`code` ' . $from);
    }

    /**
     * A seeded offer that arrived approved, eligible or active.
     *
     * ┌──────────────────────────────────────────────────────────────────┐
     * │  THE THREE APPROVALS ARE INDEPENDENT (ADR-205).                  │
     * └──────────────────────────────────────────────────────────────────┘
     *
     * A proposal being approved says TWIZA wants the product. It never says
     * this cooperative may supply it on these terms — that is the offer's own
     * review. An offer that arrived approved would have skipped it.
     *
     * Only offers still carrying the seeding note are examined: once an
     * employee has approved one through the ordinary review it is expected to
     * be approved, and this check must not then report it forever.
     */
    private function seededOfferNotDraft(): array
    {
        if (!$this->tableExists(ProductProposalRepository::TABLE)) {
            return $this->staticResult('proposal_seeded_offer_not_draft', self::SEVERITY_ERROR, 0, '');
        }

        $from = 'FROM `' . _DB_PREFIX_ . ProductProposalRepository::TABLE . '` p
                 INNER JOIN `' . $this->offers() . '` o
                     ON o.`id_ts_cooperative_product_offer` = p.`resulting_id_ts_cooperative_product_offer`
                 WHERE p.`resulting_id_ts_cooperative_product_offer` IS NOT NULL
                   AND o.`notes_internal` LIKE "%Seeded from cooperative product proposal%"
                   AND (o.`active` = 1 OR o.`eligibility_status` = "eligible")';

        return $this->result('proposal_seeded_offer_not_draft', self::SEVERITY_ERROR,
            'SELECT COUNT(*) ' . $from, 'SELECT o.`code` ' . $from);
    }

    /**
     * Anything in this module writing to the PrestaShop catalogue.
     *
     * The module has never written to `ps_product` — zero INSERT, UPDATE or
     * DELETE in its whole source — and D1/ADR-207 made that a decision rather
     * than a habit. This watches the sentence, because the phase that would
     * break it is the one that finds manual materialisation tedious.
     */
    private function moduleWritesCatalogue(): array
    {
        $offenders = [];

        /* This file must NAME the constructs in order to look for them, and a
           scanner that reads its own needles reports itself. The module has
           paid for that six times already — ADR-165 — and this check did it
           again on its very first run, reporting two offenders that were its
           own search terms. */
        foreach ($this->source->paths(['src', 'controllers']) as $path) {
            if (basename($path) === 'OfferIntegrityRepository.php') {
                continue;
            }

            $code = $this->source->withoutComments($path);

            foreach (['INSERT INTO `\' . _DB_PREFIX_ . \'product',
                      'UPDATE `\' . _DB_PREFIX_ . \'product',
                      'DELETE FROM `\' . _DB_PREFIX_ . \'product',
                      'insert(\'product\'', 'update(\'product\'', 'delete(\'product\'',
                      'new \Product(', 'new Product('] as $write) {
                if (strpos($code, $write) !== false) {
                    $offenders[] = basename($path) . ': ' . trim($write);
                }
            }
        }

        return $this->staticResult('proposal_module_writes_catalogue',
            self::SEVERITY_ERROR, count($offenders), implode('; ', $offenders));
    }

    /**
     * The P17-C laboratory reaching into the shop.
     *
     * ┌──────────────────────────────────────────────────────────────────┐
     * │  THE SIMULATION IS AN EXPERIMENT. Nothing that can run inside a  │
     * │  customer request may name it.                                   │
     * └──────────────────────────────────────────────────────────────────┘
     *
     * `src/Simulation` is autoloaded like everything else, so "unreachable"
     * is a statement about who references it, not about where it lives. The
     * class guards itself to the CLI as well; this check exists because a
     * guard that is only enforced at call time tells nobody until it fires.
     *
     * ERROR rather than WARNING: an experimental policy choosing a real
     * cooperative for a real customer is the failure this whole phase was
     * shaped to prevent.
     */
    /**
     * P17-B — the observer behaving like an allocator.
     *
     * ┌──────────────────────────────────────────────────────────────────┐
     * │  OBSERVATION IS NOT ASSIGNMENT (ADR-226), AND THE CHEAPEST WAY   │
     * │  FOR THAT TO STOP BEING TRUE IS FOR SOMEBODY TO ADD ONE COLUMN.  │
     * └──────────────────────────────────────────────────────────────────┘
     *
     * ERROR, because an observational record that starts naming a chosen
     * seller is an allocator nobody governed.
     */
    /**
     * SSP-2B — an override naming a capability the marketplace never declared.
     *
     * The resolver fails closed on one, so it grants nothing; but a row that
     * cannot be resolved is a permission somebody believes they granted, and
     * that belief is the thing worth reporting.
     */
    private function capabilityOverrideUnknown(): array
    {
        if (!$this->tableExists('ts_cooperative_capability')) {
            return $this->staticResult('capability_override_unknown', self::SEVERITY_WARNING, 0, '');
        }

        $known = MarketplaceCapability::all();
        $quoted = [];

        foreach ($known as $capability) {
            $quoted[] = '\'' . pSQL($capability) . '\'';
        }

        $from = 'FROM `' . _DB_PREFIX_ . 'ts_cooperative_capability`
                 WHERE `capability` NOT IN (' . implode(',', $quoted) . ')';

        return $this->result('capability_override_unknown', self::SEVERITY_WARNING,
            'SELECT COUNT(*) ' . $from, 'SELECT `capability` ' . $from);
    }

    /**
     * SSP-2B — a stored ENABLE on a capability TWIZA never delegates.
     *
     * ERROR. The writer refuses to create one and the resolver refuses to
     * honour one, so a row here means something wrote past both — which is
     * the single failure this layer exists to prevent (ADR-231).
     */
    private function capabilityOverrideNotDelegable(): array
    {
        if (!$this->tableExists('ts_cooperative_capability')) {
            return $this->staticResult('capability_override_not_delegable', self::SEVERITY_ERROR, 0, '');
        }

        $quoted = [];

        foreach (MarketplaceCapability::nonDelegable() as $capability) {
            $quoted[] = '\'' . pSQL($capability) . '\'';
        }

        $from = 'FROM `' . _DB_PREFIX_ . 'ts_cooperative_capability`
                 WHERE `override_state` = \'enable\'
                   AND `capability` IN (' . implode(',', $quoted) . ')';

        return $this->result('capability_override_not_delegable', self::SEVERITY_ERROR,
            'SELECT COUNT(*) ' . $from,
            'SELECT CONCAT(`id_ts_cooperative`, \':\', `capability`) ' . $from);
    }

    /**
     * SSP-2B — an override nobody is accountable for.
     *
     * The column is NOT NULL, so a zero means a writer bypassed the service
     * that requires an employee.
     */
    private function capabilityOverrideWithoutEmployee(): array
    {
        if (!$this->tableExists('ts_cooperative_capability')) {
            return $this->staticResult('capability_override_without_employee', self::SEVERITY_ERROR, 0, '');
        }

        $from = 'FROM `' . _DB_PREFIX_ . 'ts_cooperative_capability`
                 WHERE COALESCE(`granted_by_employee`, 0) <= 0
                    OR `override_state` NOT IN (\'enable\', \'disable\')';

        return $this->result('capability_override_without_employee', self::SEVERITY_ERROR,
            'SELECT COUNT(*) ' . $from,
            'SELECT CONCAT(`id_ts_cooperative`, \':\', `capability`) ' . $from);
    }

    /**
     * SSP-2B — a specialisation pointing at a category that no longer exists,
     * or at a cooperative that does not.
     */
    private function specialisationOrphan(): array
    {
        if (!$this->tableExists('ts_cooperative_category')) {
            return $this->staticResult('specialisation_orphan', self::SEVERITY_WARNING, 0, '');
        }

        $from = 'FROM `' . _DB_PREFIX_ . 'ts_cooperative_category` sc
                 LEFT JOIN `' . _DB_PREFIX_ . 'category` c ON c.`id_category` = sc.`id_category`
                 LEFT JOIN `' . _DB_PREFIX_ . 'ts_cooperative` co
                     ON co.`id_ts_cooperative` = sc.`id_ts_cooperative`
                 WHERE c.`id_category` IS NULL OR co.`id_ts_cooperative` IS NULL';

        return $this->result('specialisation_orphan', self::SEVERITY_WARNING,
            'SELECT COUNT(*) ' . $from,
            'SELECT sc.`id_ts_cooperative_category` ' . $from);
    }

    /**
     * SSP-2B — a specialisation being read as supply eligibility.
     *
     * ┌──────────────────────────────────────────────────────────────────┐
     * │  ERROR. A CATEGORY IS DESCRIPTIVE (ADR-233). The day a supply    │
     * │  path joins the specialisation table, an approved offer has      │
     * │  stopped being the authority on what a vendor may supply.        │
     * └──────────────────────────────────────────────────────────────────┘
     */
    private function specialisationUsedAsEligibility(): array
    {
        $offenders = [];

        /* This file names the needle in order to hunt it — ADR-165, and by
           now the module knows the shape of that mistake. */
        foreach ($this->source->paths(['src/Domain/Offer', 'src/Domain/Availability',
            'src/Application/Availability', 'src/Application/Reservation']) as $path) {
            if (basename($path) === 'OfferIntegrityRepository.php') {
                continue;
            }

            $code = $this->source->withoutComments($path);

            foreach (['ts_cooperative_category', 'specialisation', 'VendorProfileRepository'] as $needle) {
                if (strpos($code, $needle) !== false) {
                    $offenders[] = basename($path) . ': ' . $needle;
                }
            }
        }

        return $this->staticResult('specialisation_used_as_eligibility',
            self::SEVERITY_ERROR, count($offenders), implode('; ', $offenders));
    }

    /**
     * SSP-2B — capability administration reachable from the front office.
     *
     * ERROR. A cooperative must never manage its own capabilities, and the
     * cheapest way for that to stop being true is a front controller that
     * imports the administration service (ADR-231).
     */
    private function capabilityAdministrationReachableFromFront(): array
    {
        $offenders = [];

        foreach ($this->source->paths(['controllers/front']) as $path) {
            $code = $this->source->withoutComments($path);

            foreach (['CapabilityAdministrationService', 'CapabilityRepository',
                      'setOverride', 'CapabilityOverride'] as $needle) {
                if (strpos($code, $needle) !== false) {
                    $offenders[] = basename($path) . ': ' . $needle;
                }
            }
        }

        return $this->staticResult('capability_administration_reachable_from_front',
            self::SEVERITY_ERROR, count($offenders), implode('; ', $offenders));
    }

    /**
     * SSP-2B — a profile change request that decided itself.
     *
     * A reviewed field is applied by an EMPLOYEE. A row that left `pending`
     * with no employee behind it is a verified identity nobody approved.
     */
    private function profileChangeDecidedWithoutEmployee(): array
    {
        if (!$this->tableExists('ts_cooperative_profile_change')) {
            return $this->staticResult('profile_change_decided_without_employee',
                self::SEVERITY_ERROR, 0, '');
        }

        $from = 'FROM `' . _DB_PREFIX_ . 'ts_cooperative_profile_change`
                 WHERE `status` <> \'pending\'
                   AND COALESCE(`reviewed_by_employee`, 0) <= 0';

        return $this->result('profile_change_decided_without_employee', self::SEVERITY_ERROR,
            'SELECT COUNT(*) ' . $from,
            'SELECT `id_ts_cooperative_profile_change` ' . $from);
    }

    private function observationBehavesLikeAllocation(): array
    {
        $offenders = [];

        /* This file names the needles in order to search for them — ADR-165,
           and the module knows the shape of that mistake by now. */
        foreach ($this->source->paths(['src/Application/Allocation',
            'src/Infrastructure/Persistence', 'src/Domain/Allocation']) as $path) {
            if (basename($path) === 'OfferIntegrityRepository.php') {
                continue;
            }

            $code = $this->source->withoutComments($path);

            /* A column or property that claims somebody was chosen. */
            foreach (['assigned_seller', 'assigned_id_ts_cooperative', 'selected_seller',
                      'allocated_to', 'winner_id_ts_cooperative'] as $claim) {
                if (strpos($code, $claim) !== false) {
                    $offenders[] = basename($path) . ': ' . $claim;
                }
            }

            /* An observer reaching an operational writer. */
            if (strpos($path, '/Application/Allocation/') !== false) {
                foreach (['ReservationService', 'FulfillmentPlanningService',
                          'StockRepository', 'sale_out'] as $operational) {
                    if (strpos($code, $operational) !== false) {
                        $offenders[] = basename($path) . ' reaches ' . $operational;
                    }
                }
            }
        }

        return $this->staticResult('observation_behaves_like_allocation',
            self::SEVERITY_ERROR, count($offenders), implode('; ', $offenders));
    }

    /**
     * P17-B — an opportunity whose candidate says one thing and whose
     * eligibility flag says another.
     *
     * The candidate table stores BOTH the canonical verdict and its reason.
     * If `is_eligible = 1` while a reason is present, or `0` with none, then
     * whatever wrote the row was not reading SSP-3A's answer — and every
     * fairness figure computed from it afterwards would be wrong.
     */
    private function opportunityCandidateContradictsEligibility(): array
    {
        $table = _DB_PREFIX_ . 'ts_allocation_candidate';

        if (!$this->tableExists('ts_allocation_candidate')) {
            return $this->staticResult('opportunity_candidate_contradicts_eligibility',
                self::SEVERITY_ERROR, 0, '');
        }

        $from = 'FROM `' . $table . '`
                 WHERE (`is_eligible` = 1 AND COALESCE(`eligibility_reason`, \'\') <> \'\')
                    OR (`is_eligible` = 0 AND COALESCE(`eligibility_reason`, \'\') = \'\')';

        return $this->result('opportunity_candidate_contradicts_eligibility',
            self::SEVERITY_ERROR,
            'SELECT COUNT(*) ' . $from,
            'SELECT CONCAT(`id_ts_allocation_opportunity`, \':\', `id_ts_cooperative`) ' . $from);
    }

    /**
     * P17-B — an opportunity that names no source.
     *
     * A record that cannot be traced back to the order line it came from is
     * not evidence; it is a number. WARNING rather than ERROR because a
     * future source type may legitimately carry no order.
     */
    private function opportunityWithoutSourceIdentity(): array
    {
        if (!$this->tableExists('ts_allocation_opportunity')) {
            return $this->staticResult('opportunity_without_source_identity',
                self::SEVERITY_WARNING, 0, '');
        }

        $from = 'FROM `' . _DB_PREFIX_ . 'ts_allocation_opportunity`
                 WHERE `id_product` <= 0
                    OR TRIM(COALESCE(`operation_key`, \'\')) = \'\'
                    OR (`source_type` = \'order_line\'
                        AND (COALESCE(`id_order`, 0) <= 0 OR COALESCE(`id_order_detail`, 0) <= 0))';

        return $this->result('opportunity_without_source_identity',
            self::SEVERITY_WARNING,
            'SELECT COUNT(*) ' . $from,
            'SELECT `operation_key` ' . $from);
    }

    /**
     * P17-B — observation writing while it is switched OFF.
     *
     * The mode is the gate. A row created while the gate is shut means
     * something wrote past it, and the default is OFF precisely so that an
     * unattended installation records nothing.
     */
    private function opportunityWrittenWhileObservationOff(): array
    {
        if (!$this->tableExists('ts_allocation_opportunity')) {
            return $this->staticResult('opportunity_written_while_observation_off',
                self::SEVERITY_ERROR, 0, '');
        }

        $from = 'FROM `' . _DB_PREFIX_ . 'ts_allocation_opportunity`
                 WHERE `observation_mode` <> \'observe\'';

        return $this->result('opportunity_written_while_observation_off',
            self::SEVERITY_ERROR,
            'SELECT COUNT(*) ' . $from,
            'SELECT `operation_key` ' . $from);
    }

    /**
     * P17-B — a candidate pointing at a cooperative or offer that never existed.
     */
    private function opportunityCandidateOrphan(): array
    {
        if (!$this->tableExists('ts_allocation_candidate')) {
            return $this->staticResult('opportunity_candidate_orphan',
                self::SEVERITY_WARNING, 0, '');
        }

        $from = 'FROM `' . _DB_PREFIX_ . 'ts_allocation_candidate` c
                 LEFT JOIN `' . _DB_PREFIX_ . 'ts_cooperative` co
                     ON co.`id_ts_cooperative` = c.`id_ts_cooperative`
                 LEFT JOIN `' . _DB_PREFIX_ . 'ts_allocation_opportunity` o
                     ON o.`id_ts_allocation_opportunity` = c.`id_ts_allocation_opportunity`
                 WHERE co.`id_ts_cooperative` IS NULL OR o.`id_ts_allocation_opportunity` IS NULL';

        return $this->result('opportunity_candidate_orphan',
            self::SEVERITY_WARNING,
            'SELECT COUNT(*) ' . $from,
            'SELECT c.`id_ts_allocation_candidate` ' . $from);
    }

    /**
     * P17-B — a shadow recommendation missing the policy version that produced it.
     *
     * A recommendation nobody can attribute to a policy version is not
     * comparable to any other, which is the only thing it was written for.
     */
    private function shadowWithoutPolicyVersion(): array
    {
        if (!$this->tableExists('ts_allocation_shadow')) {
            return $this->staticResult('shadow_without_policy_version',
                self::SEVERITY_WARNING, 0, '');
        }

        $from = 'FROM `' . _DB_PREFIX_ . 'ts_allocation_shadow`
                 WHERE TRIM(COALESCE(`policy_version`, \'\')) = \'\'
                    OR TRIM(COALESCE(`policy_id`, \'\')) = \'\'';

        return $this->result('shadow_without_policy_version',
            self::SEVERITY_WARNING,
            'SELECT COUNT(*) ' . $from,
            'SELECT `id_ts_allocation_shadow` ' . $from);
    }

    private function simulationReachableFromProduction(): array
    {
        $offenders = [];

        /* This file names the needles in order to search for them, and the
           `cli/` runner is the one place allowed to drive the simulation —
           ADR-165, and by now the module knows the shape of that mistake. */
        foreach ($this->source->paths(['src', 'controllers']) as $path) {
            if (basename($path) === 'OfferIntegrityRepository.php'
                || strpos($path, '/src/Simulation/') !== false) {
                continue;
            }

            $code = $this->source->withoutComments($path);

            foreach (['Simulation\\', 'SimulationEngine', 'PolicyComparison',
                      'ScenarioCatalogue', 'AllocationPolicyInterface'] as $needle) {
                if (strpos($code, $needle) !== false) {
                    $offenders[] = basename($path) . ': ' . trim($needle);
                }
            }
        }

        return $this->staticResult('simulation_reachable_from_production',
            self::SEVERITY_ERROR, count($offenders), implode('; ', $offenders));
    }

    /**
     * The proposal write surface trusting a request-supplied cooperative.
     *
     * The SSP-1 invariant, held against the newest surface: an identifier may
     * name a row; it can never establish the context that judges it.
     */
    private function proposalSurfaceTrustsRequestTenant(): array
    {
        $offenders = [];

        /* Same distinction as the SSP tenant check: the public directory reads
           an id to choose WHICH artisan page to render, not to decide who the
           caller is. It writes nothing and grants nothing. Named, so a third
           front controller reading a tenant id still fires this. */
        $public = ['cooperatives.php', 'cooperative.php'];

        foreach ($this->source->paths(['src/Application/Proposal', 'controllers/front']) as $path) {
            $code = $this->source->withoutComments($path);

            if (in_array(basename($path), $public, true)) {
                /* And it stays read-only: a public page that writes is not a
                   public page. */
                /* Assembled from parts: this repository is itself asserted to
                   contain no such statement, and a scanner that spells its own
                   needle reports itself (ADR-165). */
                foreach (['INS' . 'ERT', 'UPD' . 'ATE ', 'DEL' . 'ETE'] as $write) {
                    if (stripos($code, $write) !== false) {
                        $offenders[] = basename($path) . ' writes ' . trim($write);
                    }
                }

                continue;
            }

            foreach (['id_ts_cooperative', 'id_cooperative', 'cooperative_id'] as $tenant) {
                if (preg_match('/(getValue|_GET|_POST|_REQUEST)\s*[\(\[]\s*[\'"][^\'"]*'
                    . preg_quote($tenant, '/') . '/i', $code)) {
                    $offenders[] = basename($path) . ' reads ' . $tenant . ' from the request';
                }
            }
        }

        return $this->staticResult('proposal_surface_trusts_request_tenant',
            self::SEVERITY_ERROR, count($offenders), implode('; ', $offenders));
    }

    /**
     * A submitted proposal TWIZA cannot actually decide on.
     *
     * Submission validates, but `changes_requested` lets the cooperative edit
     * and resubmit, and a shop restored from an older dump may hold rows that
     * predate the rule. A reviewer opening a proposal with no description has
     * a dead end, not a decision.
     */
    private function submittedProposalIncomplete(): array
    {
        if (!$this->tableExists(ProductProposalRepository::TABLE)) {
            return $this->staticResult('proposal_submitted_incomplete', self::SEVERITY_WARNING, 0, '');
        }

        $from = 'FROM `' . _DB_PREFIX_ . ProductProposalRepository::TABLE . '` p
                 WHERE p.`status` IN ("submitted", "under_review")
                   AND (TRIM(p.`proposed_name`) = ""
                        OR p.`proposed_description` IS NULL
                        OR TRIM(p.`proposed_description`) = ""
                        OR p.`requested_purchase_price` <= 0)';

        return $this->result('proposal_submitted_incomplete', self::SEVERITY_WARNING,
            'SELECT COUNT(*) ' . $from, 'SELECT p.`code` ' . $from);
    }

    /** TEST fixtures left behind by a verification run. */
    private function testFixtureProposals(): array
    {
        if (!$this->tableExists(ProductProposalRepository::TABLE)) {
            return $this->staticResult('proposal_test_fixtures', self::SEVERITY_WARNING, 0, '');
        }

        $from = 'FROM `' . _DB_PREFIX_ . ProductProposalRepository::TABLE . '` p
                 WHERE p.`proposed_name` LIKE "TEST-SSP5%"';

        return $this->result('proposal_test_fixtures', self::SEVERITY_WARNING,
            'SELECT COUNT(*) ' . $from, 'SELECT p.`code` ' . $from);
    }
}
