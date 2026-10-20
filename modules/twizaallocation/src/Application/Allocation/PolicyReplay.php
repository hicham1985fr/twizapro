<?php
/**
 * TWIZA Allocation — try a policy on the demands TWIZA actually observed (ADR-344 step 5).
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  READ ONLY. IT DECIDES NOTHING AND WRITES NOTHING.                     │
 * │                                                                        │
 * │  For each observed demand it builds today's candidates (the            │
 * │  materialiser, read only), asks two policies whom they would choose,   │
 * │  and counts where they differ. Nothing is stored, nobody is told, no   │
 * │  order changes hands. It answers « what would this policy have done », │
 * │  so TWIZA can see a policy before the owner activates it (step 6).     │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * WHY NOT THE SIMULATOR
 *
 * `Simulation\` is the laboratory: SimulationGuard refuses to run it outside
 * the command line, and production code may not name it (ADR-278). This
 * class is on the production side of that wall. It uses exactly what the
 * operational allocator uses — CandidateMaterialiser, then
 * ProductionSnapshotAdapter, then the policy's choose() — so what it shows is
 * what the allocator would do, not what a model of it would do. The
 * synthetic scenarios stay in the laboratory, from the command line.
 *
 * WHAT « TODAY » MEANS
 *
 * The candidates are built from the catalogue, stock and history as they are
 * NOW, not as they were when each demand arrived: the same demands, arriving
 * today. The screen says so.
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Allocation\Application\Allocation;

use Twiza\Allocation\Domain\Allocation\OpportunityInput;
use Twiza\Allocation\Domain\Policy\Builder\DefinedPolicy;
use Twiza\Allocation\Domain\Policy\Builder\PolicyDefinition;
use Twiza\Allocation\Domain\Policy\Builder\ScopeMatch;
use Twiza\Allocation\Domain\Policy\V1\ProductionSnapshotAdapter;
use Twiza\Allocation\Infrastructure\Persistence\FactorRepository;

final class PolicyReplay
{
    /** The most recent demands tried, so a long history cannot make the screen slow. */
    public const LIMIT = 500;

    /** Differing demands listed one by one; the rest are only counted. */
    public const LISTED = 50;

    /** @var \Db */
    private $db;

    /** @var CandidateMaterialiser|object anything with forOpportunity(int, int): ?OpportunityInput */
    private $materialiser;

    /** @var FactorRepository */
    private $factors;

    /** @var callable(int): int[] a product's categories */
    private $categoriesOf;

    /** @param mixed $materialiser */
    public function __construct($materialiser = null, ?\Db $db = null,
        ?FactorRepository $factors = null, ?callable $categoriesOf = null)
    {
        $this->db = $db ?: \Db::getInstance();
        $this->materialiser = $materialiser ?: new CandidateMaterialiser();
        $this->factors = $factors ?: new FactorRepository($this->db);
        $this->categoriesOf = $categoriesOf ?: static function (int $idProduct): array {
            return array_map('intval', (array) \Product::getProductCategories($idProduct));
        };
    }

    /**
     * @param array<int, array<string, mixed>>|null $scopes where the tried policy applies; null = every demand
     *
     * @return array<string, mixed>
     */
    public function compare(PolicyDefinition $base, PolicyDefinition $trial, ?array $scopes, int $idLang): array
    {
        $total = (int) $this->db->getValue('SELECT COUNT(*) FROM `' . _DB_PREFIX_ . 'ts_allocation_opportunity`');
        $rows = (array) $this->db->executeS('SELECT `id_ts_allocation_opportunity` AS id, `id_product`,
                COALESCE(`demand_seen_at`, `created_at`) AS seen
            FROM `' . _DB_PREFIX_ . 'ts_allocation_opportunity`
            ORDER BY `id_ts_allocation_opportunity` DESC LIMIT ' . self::LIMIT);

        $out = [
            'total' => $total,
            'tried' => 0,
            'out_of_scope' => 0,
            'no_eligible' => 0,
            'single' => 0,
            'competitive' => 0,
            'same' => 0,
            'different' => 0,
            'errors' => 0,
            'truncated' => $total > self::LIMIT,
            'partners' => [],
            'differences' => [],
            'base_identity' => $base->identity(),
            'trial_identity' => $trial->identity(),
        ];
        $categories = [];

        foreach ($rows as $row) {
            $idProduct = (int) $row['id_product'];

            if ($scopes !== null) {
                $categories[$idProduct] = $categories[$idProduct] ?? ($this->categoriesOf)($idProduct);

                if (!ScopeMatch::coversAny($scopes, $idProduct, $categories[$idProduct], (string) $row['seen'])) {
                    ++$out['out_of_scope'];
                    continue;
                }
            }

            $input = $this->materialiser->forOpportunity((int) $row['id'], $idLang);

            if (!$input instanceof OpportunityInput) {
                continue;
            }

            ++$out['tried'];
            $eligible = $input->eligible();

            if ($eligible === []) {
                ++$out['no_eligible'];
                continue;
            }

            ++$out[count($eligible) >= 2 ? 'competitive' : 'single'];
            $ids = [];

            foreach ($eligible as $c) {
                $id = (int) $c->cooperativeId();
                $ids[] = $id;
                $out['partners'][$id] = $out['partners'][$id] ?? ['eligible' => 0, 'base' => 0, 'trial' => 0];
                ++$out['partners'][$id]['eligible'];
            }

            $context = $this->factors->context($ids);
            $a = $this->choose($base, $context, $input);
            $b = $this->choose($trial, $context, $input);

            if ($a === null || $b === null) {
                ++$out['errors'];
                continue;
            }

            foreach (['base' => $a, 'trial' => $b] as $side => $choice) {
                if ($choice['winner'] !== null) {
                    ++$out['partners'][$choice['winner']][$side];
                }
            }

            if ($a['winner'] === $b['winner']) {
                ++$out['same'];
                continue;
            }

            ++$out['different'];

            if (count($out['differences']) < self::LISTED) {
                $out['differences'][] = ['opportunity' => (int) $row['id'], 'product' => $idProduct, 'seen' => (string) $row['seen'],
                    'eligible' => count($eligible), 'base' => $a['winner'], 'trial' => $b['winner'],
                    'base_reasons' => $a['reasons'], 'trial_reasons' => $b['reasons']];
            }
        }

        ksort($out['partners']);

        return $out;
    }

    /** @return array{winner: ?int, reasons: string[]}|null null when the policy threw */
    private function choose(PolicyDefinition $definition, $context, OpportunityInput $input): ?array
    {
        try {
            $choice = (new DefinedPolicy($definition, $context))->choose(
                ProductionSnapshotAdapter::candidates($input), ProductionSnapshotAdapter::opportunity($input));
        } catch (\Throwable $e) {
            return null;
        }

        return ['winner' => $choice['winner'] === null ? null : (int) $choice['winner']->cooperativeId,
            'reasons' => array_values((array) $choice['reasons'])];
    }
}
