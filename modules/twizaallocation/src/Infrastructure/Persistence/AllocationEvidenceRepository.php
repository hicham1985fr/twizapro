<?php
/**
 * TWIZA Solidarity — the allocator answers the partner core (ADR-343).
 *
 * What the seller facts and the diagnostics page used to read straight from
 * the observation tables, read here by the module that owns them. The
 * integrity checks moved unchanged — key, severity, query, sample, target —
 * from OfferIntegrityRepository and GeographyIntegrityRepository.
 *
 * Returned from `actionTwizaAllocationEvidence`.
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Allocation\Infrastructure\Persistence;

use Twiza\Allocation\Application\Allocation\Inputs;
use Twiza\Allocation\Domain\Allocation\Port\AllocationInputs;
use Twiza\Solidarity\Extension\AllocationEvidence;

final class AllocationEvidenceRepository implements AllocationEvidence
{
    private const SEVERITY_ERROR = 'error';
    private const SEVERITY_WARNING = 'warning';
    private const SAMPLE_LIMIT = 5;

    /** Where each group's findings send the reader — as before the move. */
    private const TARGET_OFFERS = 'AdminTsCooperativeOffers';
    private const TARGET_GEOGRAPHY = 'AdminTwizaGeography';

    /** @var \Db */
    private $db;

    /** @var AllocationInputs|null|false false = not asked yet */
    private $inputs = false;

    public function __construct(?\Db $db = null, ?AllocationInputs $inputs = null)
    {
        $this->db = $db ?: \Db::getInstance();

        if ($inputs !== null) {
            $this->inputs = $inputs;
        }
    }

    public function candidacies(array $cooperativeIds): array
    {
        $ids = $this->idList($cooperativeIds);

        if ($ids === '' || !$this->tableExists('ts_allocation_candidate')
            || !$this->tableExists('ts_allocation_opportunity')) {
            return [];
        }

        $out = [];

        foreach ((array) $this->db->executeS(
            'SELECT c.`id_ts_cooperative`, c.`is_eligible`, op.`id_order_detail`
               FROM `' . _DB_PREFIX_ . 'ts_allocation_candidate` c
               JOIN `' . _DB_PREFIX_ . 'ts_allocation_opportunity` op
                 ON op.`id_ts_allocation_opportunity` = c.`id_ts_allocation_opportunity`
              WHERE c.`id_ts_cooperative` IN (' . $ids . ')') as $row) {
            $out[] = [
                'id_ts_cooperative' => (int) $row['id_ts_cooperative'],
                'is_eligible' => (int) $row['is_eligible'],
                'id_order_detail' => (int) $row['id_order_detail'],
            ];
        }

        return $out;
    }

    public function observedRegions(array $cooperativeIds): array
    {
        $ids = $this->idList($cooperativeIds);

        if ($ids === '' || !$this->tableExists('ts_allocation_candidate')) {
            return [];
        }

        $out = [];

        foreach ((array) $this->db->executeS(
            'SELECT c.`id_ts_cooperative`, op.`id_order_detail`,
                    op.`customer_region_resolved`, c.`snapshot_seller_region`
               FROM `' . _DB_PREFIX_ . 'ts_allocation_opportunity` op
               JOIN `' . _DB_PREFIX_ . 'ts_allocation_candidate` c
                 ON c.`id_ts_allocation_opportunity` = op.`id_ts_allocation_opportunity`
              WHERE c.`id_ts_cooperative` IN (' . $ids . ')') as $row) {
            $out[] = [
                'id_ts_cooperative' => (int) $row['id_ts_cooperative'],
                'id_order_detail' => (int) $row['id_order_detail'],
                'customer_region_resolved' => $row['customer_region_resolved'] === null
                    ? null : (int) $row['customer_region_resolved'],
                'snapshot_seller_region' => $row['snapshot_seller_region'] === null
                    ? null : (int) $row['snapshot_seller_region'],
            ];
        }

        return $out;
    }

    public function candidateCount(): int
    {
        return $this->tableExists('ts_allocation_candidate')
            ? (int) $this->db->getValue('SELECT COUNT(*) FROM `' . _DB_PREFIX_ . 'ts_allocation_candidate`')
            : 0;
    }

    public function integrity(string $group): array
    {
        switch ($group) {
            case 'observation':
                return [
                    $this->opportunityCandidateContradictsEligibility(),
                    $this->opportunityWithoutSourceIdentity(),
                    $this->opportunityWrittenWhileObservationOff(),
                    $this->opportunityCandidateOrphan(),
                    $this->shadowWithoutPolicyVersion(),
                ];
            case 'locality':
                return [$this->localityWithoutProvenance()];
            case 'policy':
                return (new AllocationPolicyIntegrityRepository())->runAll();
            case 'simulation':
                return (new SimulationPolicyIntegrityRepository())->runAll();
            case 'shadow':
                return (new ShadowIntegrityRepository())->runAll();
        }

        return [];
    }

    /* ═══════════════ P17-B — moved from OfferIntegrityRepository ═══════════════ */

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
     *
     * Which partners exist is the partner core's to say (ADR-343). When it
     * does not answer, a candidate is judged on its opportunity alone: a
     * partner nobody could confirm is not reported missing.
     */
    private function opportunityCandidateOrphan(): array
    {
        if (!$this->tableExists('ts_allocation_candidate')) {
            return $this->staticResult('opportunity_candidate_orphan',
                self::SEVERITY_WARNING, 0, '');
        }

        $rows = (array) $this->db->executeS(
            'SELECT c.`id_ts_allocation_candidate`, c.`id_ts_cooperative`,
                    o.`id_ts_allocation_opportunity` AS `opportunity_found`
               FROM `' . _DB_PREFIX_ . 'ts_allocation_candidate` c
               LEFT JOIN `' . _DB_PREFIX_ . 'ts_allocation_opportunity` o
                   ON o.`id_ts_allocation_opportunity` = c.`id_ts_allocation_opportunity`
              ORDER BY c.`id_ts_allocation_candidate` ASC');

        $inputs = $this->inputs();
        $existing = $inputs === null ? null
            : $inputs->existingCooperativeIds(array_column($rows, 'id_ts_cooperative'));
        $existing = $existing === null ? null : array_flip($existing);

        $orphans = [];

        foreach ($rows as $row) {
            if ($row['opportunity_found'] === null
                || ($existing !== null && !isset($existing[(int) $row['id_ts_cooperative']]))) {
                $orphans[] = (string) $row['id_ts_allocation_candidate'];
            }
        }

        return $this->staticResult('opportunity_candidate_orphan', self::SEVERITY_WARNING,
            count($orphans), implode(', ', array_slice($orphans, 0, self::SAMPLE_LIMIT)));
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

    /* ═════════════ P17-B.2 — moved from GeographyIntegrityRepository ═════════════ */

    /**
     * An observation carrying a region with no record of where it came from.
     *
     * §15 exists because a bare `id_region` cannot be argued with six months
     * later. A row with a resolved region and a NULL source is exactly that,
     * and it means somebody wrote the id without going through the resolver.
     */
    private function localityWithoutProvenance(): array
    {
        if (!$this->tableExists(AllocationOpportunityRepository::TABLE)) {
            return [
                'key' => 'geo_locality_without_provenance',
                'severity' => self::SEVERITY_ERROR,
                'count' => 0,
                'sample' => '',
                'target' => self::TARGET_GEOGRAPHY,
            ];
        }

        $rows = (array) $this->db->executeS(
            'SELECT `id_ts_allocation_opportunity` AS `code`
               FROM `' . _DB_PREFIX_ . AllocationOpportunityRepository::TABLE . '`
              WHERE `customer_region_resolved` IS NOT NULL
                AND (`locality_source` IS NULL OR `locality_reason` IS NULL)');

        $sample = [];

        foreach (array_slice($rows, 0, self::SAMPLE_LIMIT) as $row) {
            $sample[] = (string) ($row['code'] ?? '');
        }

        return [
            'key' => 'geo_locality_without_provenance',
            'severity' => self::SEVERITY_ERROR,
            'count' => count($rows),
            'sample' => implode(', ', $sample),
            'target' => self::TARGET_GEOGRAPHY,
        ];
    }

    /* ═══════════════════════════════ helpers ═══════════════════════════════ */

    private function inputs(): ?AllocationInputs
    {
        if ($this->inputs === false) {
            $this->inputs = Inputs::provider();
        }

        return $this->inputs;
    }

    /** @param int[] $ids */
    private function idList(array $ids): string
    {
        $clean = array_values(array_unique(array_filter(array_map('intval', $ids),
            static function (int $id): bool {
                return $id > 0;
            })));

        return implode(',', $clean);
    }

    private function tableExists(string $table): bool
    {
        try {
            return (bool) $this->db->executeS('SHOW TABLES LIKE \'' . pSQL(_DB_PREFIX_ . $table) . '\'');
        } catch (\Throwable $e) {
            return false;
        }
    }

    /** @return array{key:string, severity:string, count:int, sample:string, target:string} */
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

        return $this->staticResult($key, $severity, $count, $sample);
    }

    private function staticResult(string $key, string $severity, int $count, string $sample): array
    {
        return [
            'key' => $key,
            'severity' => $severity,
            'count' => $count,
            'sample' => $sample,
            'target' => self::TARGET_OFFERS,
        ];
    }
}
