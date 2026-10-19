<?php
/**
 * TWIZA Solidarity — is shadow still shadow?
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  INSPECTS. NEVER EXECUTES.                                             │
 * │                                                                        │
 * │  ADR-274: diagnostics run in the BACK OFFICE and `SimulationGuard`     │
 * │  refuses any non-CLI context, so a check that ran the shadow runner    │
 * │  would throw on the screen meant to reassure. Everything here is       │
 * │  source or row inspection.                                             │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * ADR-165 throughout: this file names the tokens it hunts for, so it exempts
 * itself and reads sources with comments stripped.
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Allocation\Infrastructure\Persistence;

use Twiza\Solidarity\Infrastructure\Source\ModuleSourceIndex;

final class ShadowIntegrityRepository
{
    private const SEVERITY_ERROR = 'error';
    private const SEVERITY_WARNING = 'warning';
    private const SAMPLE_LIMIT = 5;
    private const TARGET = 'AdminTsAllocation';
    private const SELF = 'ShadowIntegrityRepository.php';

    /** @var \Db */
    private $db;

    /** @var ModuleSourceIndex */
    private $source;

    public function __construct(?\Db $db = null, ?ModuleSourceIndex $source = null)
    {
        $this->db = $db ?? \Db::getInstance();
        $this->source = $source ?? new ModuleSourceIndex();
    }

    /** @return array<int,array<string,mixed>> */
    public function runAll(): array
    {
        return [
            $this->shadowReadAsAuthority(),
            $this->shadowWritesAssignment(),
            $this->shadowRowWithoutPolicyIdentity(),
            $this->shadowIdempotencyKeyMissing(),
            $this->cliCallsMissingRepositoryMethod(),
            $this->operationalModeReachable(),
        ];
    }

    /**
     * Does anything treat a shadow row as authority?
     *
     * The whole point of shadow is that no production behaviour depends on
     * it. A checkout, fulfilment or assignment path reading the table would
     * make evidence into authority silently.
     */
    private function shadowReadAsAuthority(): array
    {
        $hits = [];
        $allowed = ['AllocationOpportunityRepository.php', 'OfferIntegrityRepository.php',
            'SchemaInstaller.php', self::SELF];

        foreach ($this->source->paths(['src/Application', 'src/Domain', 'controllers']) as $path) {
            if (in_array(basename($path), $allowed, true)) {
                continue;
            }

            if (strpos($this->source->withoutComments($path), 'ts_allocation' . '_shadow') !== false) {
                $hits[] = basename($path);
            }
        }

        return $this->result('shadow_read_as_authority', self::SEVERITY_ERROR, count($hits),
            implode(', ', array_slice($hits, 0, self::SAMPLE_LIMIT)));
    }

    /** Can the shadow layer write an assignment? */
    private function shadowWritesAssignment(): array
    {
        $hits = [];

        foreach ($this->source->paths(['src/Simulation']) as $path) {
            $code = $this->source->withoutComments($path);

            foreach (['ts_order_line' . '_assignment', 'OrderLineAssignment' . 'Repository'] as $n) {
                if (strpos($code, $n) !== false) {
                    $hits[] = basename($path) . ':' . $n;
                }
            }
        }

        return $this->result('shadow_writes_assignment', self::SEVERITY_ERROR, count($hits),
            implode(', ', array_slice($hits, 0, self::SAMPLE_LIMIT)));
    }

    /**
     * A shadow row that cannot be traced to an approved policy.
     *
     * A result without its policy identity cannot later be proved to have come
     * from the parameter set the owner approved, which is the entire evidential
     * value of the row.
     */
    private function shadowRowWithoutPolicyIdentity(): array
    {
        if (!$this->tableExists('ts_allocation_shadow')) {
            return $this->result('shadow_row_without_policy_identity', self::SEVERITY_ERROR, 0, '');
        }

        $rows = (array) $this->db->executeS(
            'SELECT `id_ts_allocation_shadow` AS i FROM `' . _DB_PREFIX_ . 'ts_allocation_shadow`
              WHERE `policy_id` = \'\' OR `policy_id` IS NULL
                 OR `policy_version` = \'\' OR `policy_version` IS NULL');

        return $this->result('shadow_row_without_policy_identity', self::SEVERITY_ERROR,
            count($rows), implode(', ', array_column(array_slice($rows, 0, self::SAMPLE_LIMIT), 'i')));
    }

    /**
     * Is idempotency still enforced by the schema rather than by hope?
     *
     * A repeated replay must not be able to distort the record, and a UNIQUE
     * key does that without a read-then-write race.
     */
    private function shadowIdempotencyKeyMissing(): array
    {
        /* No table, nothing to say. Whether the table SHOULD exist is the
           schema checks' question, and answering it here would report an
           idempotency failure every time this runs without a database —
           which is exactly how the unit suite runs. Consistent with
           shadowRowWithoutPolicyIdentity() above. */
        if (!$this->tableExists('ts_allocation_shadow')) {
            return $this->result('shadow_idempotency_key_missing', self::SEVERITY_ERROR, 0, '');
        }

        $n = (int) $this->db->getValue(
            'SELECT COUNT(*) FROM information_schema.`STATISTICS`
              WHERE `TABLE_SCHEMA` = DATABASE()
                AND `TABLE_NAME` = \'' . _DB_PREFIX_ . 'ts_allocation_shadow\'
                AND `NON_UNIQUE` = 0 AND `INDEX_NAME` <> \'PRIMARY\'');

        return $this->result('shadow_idempotency_key_missing', self::SEVERITY_ERROR,
            $n > 0 ? 0 : 1, $n > 0 ? '' : 'no unique key on (opportunity, policy)');
    }

    /**
     * A CLI calling a repository method that does not exist.
     *
     * Found during P17-E3: `cli/allocation-shadow.php` calls `recordShadow()`,
     * which was never defined — only `addShadow()` exists. It has never
     * surfaced because the write path had never been exercised, which is also
     * why the table held zero rows. A latent fatal in an operator command is
     * worth a warning even when nothing runs it.
     */
    private function cliCallsMissingRepositoryMethod(): array
    {
        $hits = [];
        $known = get_class_methods(AllocationOpportunityRepository::class);

        foreach ($this->source->paths(['cli']) as $path) {
            $code = $this->source->withoutComments($path);

            if (preg_match_all('/\$repo->([a-zA-Z_][a-zA-Z0-9_]*)\(/', $code, $m)) {
                foreach (array_unique($m[1]) as $method) {
                    if (!in_array($method, $known, true)) {
                        $hits[] = basename($path) . '::' . $method . '()';
                    }
                }
            }
        }

        return $this->result('cli_calls_missing_repository_method', self::SEVERITY_WARNING,
            count($hits), implode(', ', array_slice($hits, 0, self::SAMPLE_LIMIT)));
    }

    /** Has an operational allocation mode appeared? */
    private function operationalModeReachable(): array
    {
        $modes = \Twiza\Allocation\Domain\Allocation\ObservationMode::operationalModes();

        return $this->result('shadow_operational_mode_reachable', self::SEVERITY_ERROR,
            count($modes), implode(', ', $modes));
    }

    private function tableExists(string $table): bool
    {
        try {
            $rows = $this->db->executeS('SHOW TABLES LIKE \'' . pSQL(_DB_PREFIX_ . $table) . '\'');

            return is_array($rows) && $rows !== [];
        } catch (\Throwable $e) {
            return false;
        }
    }

    /** @return array<string,mixed> */
    private function result(string $key, string $severity, int $count, string $sample): array
    {
        return ['key' => $key, 'severity' => $severity, 'count' => $count,
            'sample' => $sample, 'target' => self::TARGET];
    }
}
