<?php
/**
 * TWIZA-DEMO-2026 · step 8 — a shelf that notices it is running out.
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  A REPLENISHMENT REQUEST IS NOT STOCK, NOT A PURCHASE ORDER AND NOT A  │
 * │  PAYMENT. It is a request that a cooperative supply something later,   │
 * │  and goods become stock only when a receiving session is committed.    │
 * │  The screen says exactly that, and this step does not pretend          │
 * │  otherwise: the request it raises stays a request.                     │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * THE NEED IS CALCULATED, NEVER TYPED. `calculateAndRecord()` reads what the
 * showroom actually holds, subtracts what is already inbound, and compares
 * against the policy's reorder point. The demo sold six of the twenty-four
 * jars it received and one came back, so the figure the screen shows is the
 * consequence of the earlier steps rather than a number chosen to look
 * plausible.
 *
 * TWO REQUESTS, AND ONE OF THEM IS CANCELLED. A replenishment screen where
 * every request is alive cannot show what a withdrawn one looks like, and
 * « cancelled » is a state somebody will meet on their first day.
 *
 * WHY THE POLICY IS WRITTEN THROUGH THE REPOSITORY. There is no policy
 * SERVICE — `ReplenishmentRepository::createPolicy()` is the module's own
 * write path and the admin screen uses nothing else. The rules that matter
 * live downstream, in `ReplenishmentNeedService` and
 * `ReplenishmentRequestService`, and this step reaches both of those the
 * way a person would.
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Solidarity\Demo\Step;

use Twiza\Solidarity\Application\Replenishment\ReplenishmentNeedService;
use Twiza\Solidarity\Application\Replenishment\ReplenishmentRequestService;
use Twiza\Solidarity\Demo\DemoSeedGuard;
use Twiza\Solidarity\Demo\DemoStep;
use Twiza\Solidarity\Domain\Replenishment\ReplenishmentPolicy;
use Twiza\Solidarity\Domain\Replenishment\RequestSource;
use Twiza\Solidarity\Domain\Replenishment\RequestStatus;
use Twiza\Solidarity\Infrastructure\Persistence\ReplenishmentRepository;

final class ReplenishmentStep implements DemoStep
{
    private const EMPLOYEE = 1;

    /** The Casablanca showroom — the one that has been selling. */
    private const SHOWROOM_CAS = 274;

    /** « Huile d'argan », the product the demo has been moving. */
    private const PRODUCT = 1347;

    private const POLICY_CODE = 'DEMO-RP-001';

    /** @var ReplenishmentRepository */
    private $repository;

    /** @var ReplenishmentNeedService */
    private $needs;

    /** @var ReplenishmentRequestService */
    private $requests;

    public function __construct()
    {
        $this->repository = new ReplenishmentRepository();
        $this->needs = new ReplenishmentNeedService();
        $this->requests = new ReplenishmentRequestService();
    }

    public function key(): string
    {
        return 'replenishment';
    }

    public function title(): string
    {
        return 'A policy, a calculated need, and two requests — one of them withdrawn';
    }

    /**
     * The two requests, deliberately different.
     *
     * @return array<int, array<string, mixed>>
     */
    public static function definitions(): array
    {
        return [
            /* THIRTY, NOT TWENTY-FOUR, AND THE REASON IS A REAL RULE.
               `payloadHash()` covers the sales point, the product and the
               QUANTITY — deliberately not the offer, because « who
               supplies this » is a later decision and re-typing the same
               list is not a new request. So a quantity already raised at
               this point can never be raised again, in any status. Draft
               18 was raised at 24 before this step knew to name a
               supplier, and withdrawing it did not free the number: the
               module kept answering « that request already exists ».
               A person here would raise a different quantity, so the demo
               does too. */
            ['quantity' => 30, 'outcome' => 'approved',
             'label' => 'thirty jars, approved'],
            ['quantity' => 6, 'outcome' => 'cancelled',
             'label' => 'six more, raised and then withdrawn'],
        ];
    }

    public function existing(): array
    {
        $idPolicy = $this->policyId();

        return [
            'policy' => $idPolicy > 0 ? self::POLICY_CODE . ' (id ' . $idPolicy . ')' : '(none)',
            'needs' => $idPolicy > 0 ? $this->countNeeds($idPolicy) : 0,
            'requests' => $this->countRequests(),
            'approved' => $this->countRequests(RequestStatus::APPROVED),
            'cancelled' => $this->countRequests(RequestStatus::CANCELLED),
        ];
    }

    public function plan(): array
    {
        $state = $this->existing();
        $plan = [];

        if ($this->policyId() < 1) {
            $plan[] = 'write a replenishment policy for the Casablanca showroom';
        }

        if ((int) $state['needs'] === 0) {
            $plan[] = 'calculate what the shelf is short of, from the ledger';
        }

        foreach (self::definitions() as $definition) {
            $status = $definition['outcome'] === 'approved'
                ? RequestStatus::APPROVED : RequestStatus::CANCELLED;

            if ($this->countRequests($status) === 0) {
                $plan[] = 'raise ' . $definition['label'];
            }
        }

        return $plan;
    }

    public function apply(): array
    {
        $written = [];
        $refused = [];

        /* ── 1 · the policy ── */
        $idPolicy = $this->policyId();

        if ($idPolicy < 1) {
            $now = date('Y-m-d H:i:s');

            $idPolicy = $this->repository->createPolicy([
                'code' => self::POLICY_CODE,
                'id_product' => self::PRODUCT,
                'id_product_attribute' => 0,
                'id_ts_sales_point' => self::SHOWROOM_CAS,
                /* Chosen so the demo's own sales actually trip it: the
                   showroom received 24, sold 6 and took 1 back. */
                'reorder_point' => 24,
                'target_stock_level' => 48,
                'minimum_order_quantity' => 6,
                'maximum_order_quantity' => 120,
                'review_period_days' => 14,
                'policy_status' => ReplenishmentPolicy::STATUS_ACTIVE,
                'policy_version' => ReplenishmentPolicy::VERSION,
                'active' => 1,
                'created_by_employee' => self::EMPLOYEE,
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            if ($idPolicy < 1) {
                return ['written' => [], 'refused' => ['the policy could not be written']];
            }

            $written[] = 'wrote policy ' . self::POLICY_CODE
                . ' — reorder at 24, target 48';
        }

        /* ── 2 · the need, CALCULATED ── */
        if ($this->countNeeds($idPolicy) === 0) {
            $calculated = $this->needs->calculateAndRecord($idPolicy, true);

            if (empty($calculated['ok'])) {
                $refused[] = 'the need could not be calculated: '
                    . (string) ($calculated['reason'] ?? $calculated['message'] ?? '');
            } else {
                $written[] = 'calculated the need from the ledger: '
                    . (string) ($calculated['suggested_quantity'] ?? '0')
                    . ' unit(s) short, from ' . (string) ($calculated['free_to_reserve'] ?? '?')
                    . ' free to reserve';
            }
        }

        /* ── 3 · two requests, and only one survives ── */
        foreach (self::definitions() as $definition) {
            $wanted = $definition['outcome'] === 'approved'
                ? RequestStatus::APPROVED : RequestStatus::CANCELLED;

            if ($this->countRequests($wanted) > 0) {
                continue;
            }

            /* ── A DRAFT THAT CANNOT BE APPROVED IS NOT PROGRESS ──
               `createDraft()` is idempotent on its payload, so a draft
               raised before this step knew to name an offer comes back
               unchanged for ever — and `approve()` refuses it for ever,
               for the right reason. Converging means withdrawing it, which
               is a real operation a person can also perform, and letting
               the corrected payload make a new one. */
            foreach ($this->unapprovableDrafts() as $idStuck) {
                $this->requests->cancel($idStuck, self::EMPLOYEE,
                    DemoSeedGuard::TOKEN . ' — raised before a supplier was named');
                $written[] = 'withdrew draft ' . $idStuck . ', which named no supplier';
            }

            /* ── WHO SUPPLIES THIS? THE MODULE ASKS, AND IS RIGHT TO ──
               `approve()` refused with « line has no offer; approval needs
               one on every line ». Choosing a supplier for a replenishment
               demand is decision R4 and is explicitly OPEN — the module
               will not make it, so the demo must, and it does so with the
               module's own ranking rather than a hard-coded id.

               `recommend()` says in its own return value that it
               `is_decision => false`. Taking its first candidate is
               therefore the DEMO's decision, recorded as such in the note. */
            $idOffer = $this->recommendedOffer((int) $definition['quantity']);

            $draft = $this->requests->createDraft(self::SHOWROOM_CAS, [[
                'id_product' => self::PRODUCT,
                'id_product_attribute' => 0,
                'requested_quantity' => (int) $definition['quantity'],
                'id_ts_cooperative_product_offer' => $idOffer,
            ]], self::EMPLOYEE, RequestSource::MANUAL,
                DemoSeedGuard::TOKEN . ' — ' . $definition['label']);

            /* `id_ts_replenishment_request`, which is what `accept()` puts
               there. Reading `id` gave 0, and the step then reported a
               refusal whose message was « Draft created. » — a success
               sentence printed under a cross. Every service in this module
               names its id after the thing it made; the habit of calling it
               `id` is mine, not theirs. */
            $idRequest = (int) ($draft['id_ts_replenishment_request'] ?? 0);

            if ($idRequest < 1) {
                $refused[] = $definition['label'] . ' — the draft was refused: '
                    . (string) ($draft['reason'] ?? $draft['message'] ?? '');

                continue;
            }

            if ($definition['outcome'] === 'approved') {
                /* `overrideZeroNeed` stays FALSE. If the shelf is not short,
                   the module should refuse and the demo should show that
                   refusal rather than talk its way past it. */
                $approved = $this->requests->approve($idRequest, self::EMPLOYEE);

                if (empty($approved['ok'])) {
                    $refused[] = $definition['label'] . ' — approval refused: '
                        . (string) ($approved['reason'] ?? $approved['message'] ?? '');

                    continue;
                }

                $written[] = $definition['label'] . ' — request ' . $idRequest . ' approved';

                continue;
            }

            $cancelled = $this->requests->cancel($idRequest, self::EMPLOYEE,
                'the showroom found a case in the back');

            if (empty($cancelled['ok'])) {
                $refused[] = $definition['label'] . ' — cancellation refused: '
                    . (string) ($cancelled['reason'] ?? $cancelled['message'] ?? '');

                continue;
            }

            $written[] = $definition['label'] . ' — request ' . $idRequest . ' withdrawn';
        }

        return ['written' => $written, 'refused' => $refused];
    }

    /* ═════════════════════════════ internals ═════════════════════════════ */

    /**
     * The offer the module's own ranking puts first.
     *
     * A hard-coded offer id would make this step a demonstration of the
     * demo's opinion. `OfferSelectionPolicy::rank()` is the module's, and
     * it is the thing worth showing — two demo cooperatives offer this
     * product on different terms, and something has to choose.
     */
    private function recommendedOffer(int $quantity): int
    {
        $selection = new \Twiza\Solidarity\Application\Replenishment\ReplenishmentOfferSelectionService();
        $recommendation = $selection->recommend(self::PRODUCT, 0, $quantity);

        if (empty($recommendation['ok'])) {
            return 0;
        }

        return (int) ($recommendation['selected']['id_ts_cooperative_product_offer'] ?? 0);
    }

    /**
     * Drafts of ours whose lines name no offer.
     *
     * @return array<int, int>
     */
    private function unapprovableDrafts(): array
    {
        $rows = \Db::getInstance()->executeS(
            'SELECT DISTINCT r.`id_ts_replenishment_request` AS `id`
               FROM `' . _DB_PREFIX_ . 'ts_replenishment_request` r
               JOIN `' . _DB_PREFIX_ . 'ts_replenishment_request_item` i
                 ON i.`id_ts_replenishment_request` = r.`id_ts_replenishment_request`
              WHERE r.`id_ts_sales_point` = ' . self::SHOWROOM_CAS . '
                AND r.`request_status` = \'' . pSQL(RequestStatus::DRAFT) . '\'
                AND (i.`id_ts_cooperative_product_offer` IS NULL
                     OR i.`id_ts_cooperative_product_offer` = 0)');

        $ids = [];

        foreach (is_array($rows) ? $rows : [] as $row) {
            $ids[] = (int) $row['id'];
        }

        return $ids;
    }

    private function policyId(): int
    {
        return (int) \Db::getInstance()->getValue(
            'SELECT `id_ts_replenishment_policy` FROM `' . _DB_PREFIX_ . 'ts_replenishment_policy`
              WHERE `code` = \'' . pSQL(self::POLICY_CODE) . '\'');
    }

    private function countNeeds(int $idPolicy): int
    {
        return (int) \Db::getInstance()->getValue(
            'SELECT COUNT(*) FROM `' . _DB_PREFIX_ . 'ts_replenishment_need`
              WHERE `id_ts_replenishment_policy` = ' . (int) $idPolicy);
    }

    private function countRequests(?string $status = null): int
    {
        return (int) \Db::getInstance()->getValue(
            'SELECT COUNT(*) FROM `' . _DB_PREFIX_ . 'ts_replenishment_request`
              WHERE `id_ts_sales_point` = ' . self::SHOWROOM_CAS
            . ($status === null ? '' : ' AND `request_status` = \'' . pSQL($status) . '\''));
    }
}
