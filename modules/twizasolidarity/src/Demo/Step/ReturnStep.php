<?php
/**
 * TWIZA-DEMO-2026 · step 7 — a customer brings one back.
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  A REVERSAL NEVER ERASES THE EVENT IT REVERSES.                       │
 * │                                                                        │
 * │  The sale, the settlement line and the approved statement all stay     │
 * │  exactly as they are. What follows explains what happened AFTER them.  │
 * │  The screen says so in its own words, and the ledger is append-only,   │
 * │  so this step could not erase anything even if it wanted to.           │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * THE INTERESTING CASE IS THAT THE STATEMENT IS ALREADY APPROVED. Order
 * 5821's two jars are priced on settlement line 198, inside a statement that
 * was approved and part-paid in the previous step. A credit raised now
 * cannot be quietly folded into it — an approved figure is an agreement, and
 * P13's boundary is the whole reason `directToStatement()` exists as a
 * separate, deliberate act rather than something `create()` does on its own.
 *
 * FIVE STAGES, FIVE DIFFERENT PEOPLE'S JOBS
 *
 *   open a case        somebody records that a customer asked
 *   authorize          TWIZA agrees to take a named quantity back
 *   receive            the goods are physically here
 *   inspect            somebody looks at them and decides
 *   commit             and ONLY then does the ledger move
 *   credit             what the cooperative is no longer owed for
 *
 * The first four move no money and no stock; the fifth moves stock; the
 * sixth moves neither, because a credit note is a record of what is owed,
 * not a payment. Nothing here refunds a customer: TWIZA performs no refund
 * and the returns screen says that in as many words.
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Solidarity\Demo\Step;

use Twiza\Solidarity\Application\Reversal\CancellationCaseService;
use Twiza\Solidarity\Application\Reversal\CustomerReturnCommitService;
use Twiza\Solidarity\Application\Reversal\CustomerReturnService;
use Twiza\Solidarity\Application\Reversal\FinancialReversalService;
use Twiza\Solidarity\Application\Reversal\ReturnAuthorizationService;
use Twiza\Solidarity\Demo\DemoSeedGuard;
use Twiza\Solidarity\Demo\DemoStep;
/* THE REVERSAL'S OWN DECISIONS, NOT RECEIVING'S. A returning jar is not
   « accepted »; it is RESTOCKED SELLABLE, or quarantined, or damaged, or
   refused. The two enums look alike and mean different things — receiving
   asks « is this sound », a return asks « where does it go now » — and
   the service said so: « that inspection decision is not declared ». */
use Twiza\Solidarity\Domain\Reversal\InspectionDecision;
use Twiza\Solidarity\Domain\Reversal\CancellationType;
use Twiza\Solidarity\Domain\Reversal\ReversalType;

final class ReturnStep implements DemoStep
{
    private const EMPLOYEE = 1;

    /** The Casablanca showroom, where the jars were handed over. */
    private const SHOWROOM_CAS = 274;

    /** One jar of the two sold on order 5821 comes back. */
    private const QUANTITY = 1;

    /** Stable markers, so every stage can find what it already made. */
    private const MARKER = 'TWIZA-DEMO-2026.return.1';

    /** @var CancellationCaseService */
    private $cases;

    /** @var ReturnAuthorizationService */
    private $authorizations;

    /** @var CustomerReturnService */
    private $returns;

    /** @var CustomerReturnCommitService */
    private $commits;

    /** @var FinancialReversalService */
    private $reversals;

    public function __construct()
    {
        $this->cases = new CancellationCaseService();
        $this->authorizations = new ReturnAuthorizationService();
        $this->returns = new CustomerReturnService();
        $this->commits = new CustomerReturnCommitService();
        $this->reversals = new FinancialReversalService();
    }

    public function key(): string
    {
        return 'returns';
    }

    public function title(): string
    {
        return 'One jar back: a case, an authorization, an inspection and a credit';
    }

    public function existing(): array
    {
        $sale = $this->demoSale();

        if ($sale === null) {
            return ['sale' => '(no demo sale to return against)', 'case' => 0,
                    'authorization' => 0, 'return' => 0, 'credit' => 0];
        }

        $idCase = $this->caseFor((int) $sale['id_order']);

        return [
            'sale' => 'order ' . $sale['id_order'] . ', line ' . $sale['id_ts_settlement_line'],
            'case' => $idCase,
            'authorization' => $idCase > 0 ? $this->authorizationFor($idCase) : 0,
            'return' => $this->returnId(),
            'return_status' => $this->returnStatus(),
            'credit' => $idCase > 0 ? $this->creditFor($idCase) : 0,
        ];
    }

    public function plan(): array
    {
        $sale = $this->demoSale();

        if ($sale === null) {
            return [];
        }

        $state = $this->existing();
        $plan = [];

        if ((int) $state['case'] === 0) {
            $plan[] = 'open a customer-return case against order ' . $sale['id_order'];
        }

        if ((int) $state['authorization'] === 0) {
            $plan[] = 'authorize ' . self::QUANTITY . ' unit back';
        }

        if ((int) $state['return'] === 0) {
            $plan[] = 'take the goods in at the Casablanca showroom';
        }

        if ((string) $state['return_status'] !== 'committed') {
            $plan[] = 'inspect them and commit the movement to the ledger';
        }

        if ((int) $state['credit'] === 0) {
            $plan[] = 'credit the cooperative for what it is no longer owed';
        }

        return $plan;
    }

    public function apply(): array
    {
        $written = [];
        $refused = [];

        $sale = $this->demoSale();

        if ($sale === null) {
            return ['written' => [], 'refused' => ['no settled demo sale to return against']];
        }

        $idOrder = (int) $sale['id_order'];

        /* ── 1 · somebody records that a customer asked ── */
        $idCase = $this->caseFor($idOrder);

        if ($idCase < 1) {
            $opened = $this->cases->open($idOrder, CancellationType::CUSTOMER_RETURN,
                'customer_changed_mind', self::EMPLOYEE, [],
                DemoSeedGuard::TOKEN . ' — one jar brought back unopened');

            if (empty($opened['ok'])) {
                return ['written' => [], 'refused' => ['the case would not open: '
                    . (string) ($opened['reason'] ?? $opened['message'] ?? '')]];
            }

            $idCase = (int) ($opened['id'] ?? $this->caseFor($idOrder));
            $written[] = 'opened a customer-return case on order ' . $idOrder;
        }

        /* A case has to be agreed before it can authorise anything. */
        $this->cases->submitForReview($idCase, self::EMPLOYEE);
        $this->cases->approve($idCase, self::EMPLOYEE);

        /* ── 2 · TWIZA agrees to take a named quantity back ── */
        $idAuthorization = $this->authorizationFor($idCase);

        if ($idAuthorization < 1) {
            $authorized = $this->authorizations->authorize($idCase,
                (int) $sale['id_ts_fulfillment_item'], self::QUANTITY, self::EMPLOYEE);

            if (empty($authorized['ok'])) {
                return ['written' => $written, 'refused' => ['the authorization was refused: '
                    . (string) ($authorized['reason'] ?? $authorized['message'] ?? '')]];
            }

            $idAuthorization = (int) ($authorized['id'] ?? $this->authorizationFor($idCase));
            $written[] = 'authorized ' . self::QUANTITY . ' unit to come back';
        }

        /* ── 3 · the goods are physically here ── */
        $idReturn = $this->returnId();

        if ($idReturn < 1) {
            /* `returned_quantity`, not `quantity`. The service sums that
               key across the lines and refused with « a return must record
               a positive quantity » — the correct answer to a payload
               whose numbers it could not see. */
            /* THE ALLOCATION, NOT THE AUTHORIZATION. A return line names the
               `ts_fulfillment_allocation` the unit LEFT on, because that is
               what knows which batch it came from — and a jar has to go back
               to its own batch or the cooperative's stock is wrong by one in
               two places at once. The service refused twice before this was
               right: once for a quantity it could not see (`quantity`, not
               `returned_quantity`) and once for a line with no allocation. */
            $received = $this->returns->receive($idAuthorization, self::SHOWROOM_CAS, [[
                'id_ts_fulfillment_allocation' => (int) $sale['id_ts_fulfillment_allocation'],
                'returned_quantity' => self::QUANTITY,
            ]], self::EMPLOYEE, self::MARKER, DemoSeedGuard::TOKEN);

            if (empty($received['ok'])) {
                return ['written' => $written, 'refused' => ['the goods were not taken in: '
                    . (string) ($received['reason'] ?? $received['message'] ?? '')
                    . ' ' . implode('; ', (array) ($received['errors'] ?? []))]];
            }

            $idReturn = (int) ($received['id'] ?? $this->returnId());
            $written[] = 'took the goods in at the Casablanca showroom';
        }

        /* ── 4 · somebody looks at them ── */
        if ($this->returnStatus() !== 'committed') {
            foreach ($this->returnItems($idReturn) as $item) {
                $this->returns->inspect(
                    (int) $item['id_ts_customer_return_item'],
                    InspectionDecision::RESTOCK_SELLABLE,
                    ['accepted' => self::QUANTITY],
                    ['accepted' => $this->sellableLocation()],
                    [],
                    self::EMPLOYEE,
                    DemoSeedGuard::TOKEN . ' — unopened, back on the shelf');
            }

            $this->returns->markReadyIfComplete($idReturn);

            /* ── 5 · and ONLY then does the ledger move ── */
            $committed = $this->commits->commit($idReturn, self::EMPLOYEE);

            if (empty($committed['ok'])
                && (string) ($committed['status'] ?? '') !== 'already_committed'
            ) {
                $refused[] = 'the return would not commit: '
                    . (string) ($committed['reason'] ?? $committed['message'] ?? '')
                    . ' ' . implode('; ', (array) ($committed['errors'] ?? []));
            } else {
                $written[] = 'inspected and committed — the unit is back in the ledger';
            }
        }

        /* ── 6 · what the cooperative is no longer owed ── */
        if ($this->creditFor($idCase) < 1) {
            $credited = $this->reversals->create(
                (int) $sale['id_ts_settlement_line'],
                ReversalType::CUSTOMER_RETURN_CREDIT,
                self::QUANTITY,
                $idCase,
                self::EMPLOYEE,
                'customer_changed_mind',
                /* THE MOVEMENT, WHICH IS THE PROOF. A credit is permitted by
                   a PHYSICAL event — `permitFinancialReversal()` asks for a
                   committed return or an approved cancellation and nothing
                   else. Passing 0 here left `$hasCommittedReturn` false and
                   the service answered `no_committed_return_or_approved_
                   cancellation`, which is the correct reply to « credit this
                   because I say so ». The movement is also what makes ONE
                   credit per return enforceable, in the service and again
                   in a unique key. */
                $this->returnMovementId(),
                $this->returnId(),
                DemoSeedGuard::TOKEN . ' — credit note, not a payment');

            if (empty($credited['ok'])) {
                $refused[] = 'the credit was refused: '
                    . (string) ($credited['reason'] ?? $credited['message'] ?? '');
            } else {
                $written[] = 'raised a credit note against settlement line '
                    . $sale['id_ts_settlement_line']
                    . ' — the approved statement is untouched, which is the point';
            }
        }

        return ['written' => $written, 'refused' => $refused];
    }

    /* ═════════════════════════════ internals ═════════════════════════════ */

    /**
     * A settled demo sale to return against.
     *
     * The FIRST one, deterministically, so a second run returns the same jar
     * rather than a different one.
     *
     * @return array<string, mixed>|null
     */
    private function demoSale(): ?array
    {
        $row = \Db::getInstance()->getRow(
            'SELECT f.`id_order`, fi.`id_ts_fulfillment_item`,
                    fa.`id_ts_fulfillment_allocation`, sl.`id_ts_settlement_line`
               FROM `' . _DB_PREFIX_ . 'ts_order_fulfillment` f
               JOIN `' . _DB_PREFIX_ . 'ts_fulfillment_item` fi
                 ON fi.`id_ts_order_fulfillment` = f.`id_ts_order_fulfillment`
               JOIN `' . _DB_PREFIX_ . 'ts_fulfillment_allocation` fa
                 ON fa.`id_ts_fulfillment_item` = fi.`id_ts_fulfillment_item`
               JOIN `' . _DB_PREFIX_ . 'ts_stock_movement` m
                 ON m.`reference_line_id` = fa.`id_ts_fulfillment_allocation`
                AND m.`reference_type` = \'fulfillment\'
               JOIN `' . _DB_PREFIX_ . 'ts_settlement_line` sl
                 ON sl.`id_ts_stock_movement` = m.`id_ts_stock_movement`
               JOIN `' . _DB_PREFIX_ . 'ts_stock_batch` b
                 ON b.`id_ts_stock_batch` = m.`id_ts_stock_batch`
               JOIN `' . _DB_PREFIX_ . 'ts_cooperative` c
                 ON c.`id_ts_cooperative` = b.`id_ts_cooperative_snapshot`
              WHERE c.`external_source` = \'' . pSQL(DemoSeedGuard::TOKEN) . '\'
                AND m.`quantity_delta` <= -' . self::QUANTITY . '
              ORDER BY f.`id_order` ASC');

        return is_array($row) && $row !== [] ? $row : null;
    }

    private function caseFor(int $idOrder): int
    {
        return (int) \Db::getInstance()->getValue(
            'SELECT `id_ts_cancellation_case` FROM `' . _DB_PREFIX_ . 'ts_cancellation_case`
              WHERE `id_order` = ' . (int) $idOrder . '
              ORDER BY `id_ts_cancellation_case` ASC');
    }

    private function authorizationFor(int $idCase): int
    {
        return (int) \Db::getInstance()->getValue(
            'SELECT `id_ts_return_authorization` FROM `' . _DB_PREFIX_ . 'ts_return_authorization`
              WHERE `id_ts_cancellation_case` = ' . (int) $idCase . '
              ORDER BY `id_ts_return_authorization` ASC');
    }

    private function returnId(): int
    {
        return (int) \Db::getInstance()->getValue(
            'SELECT `id_ts_customer_return` FROM `' . _DB_PREFIX_ . 'ts_customer_return`
              ORDER BY `id_ts_customer_return` ASC');
    }

    private function returnStatus(): string
    {
        return (string) \Db::getInstance()->getValue(
            'SELECT `return_status` FROM `' . _DB_PREFIX_ . 'ts_customer_return`
              ORDER BY `id_ts_customer_return` ASC');
    }

    /** @return array<int, array<string, mixed>> */
    private function returnItems(int $idReturn): array
    {
        $rows = \Db::getInstance()->executeS(
            'SELECT * FROM `' . _DB_PREFIX_ . 'ts_customer_return_item`
              WHERE `id_ts_customer_return` = ' . (int) $idReturn);

        return is_array($rows) ? $rows : [];
    }

    /**
     * The ledger movement the committed return wrote.
     *
     * Read from the ledger rather than remembered from the commit's
     * return value: on a second run the commit is a replay and hands back
     * nothing new, while the movement is still exactly where it was.
     */
    private function returnMovementId(): int
    {
        return (int) \Db::getInstance()->getValue(
            'SELECT `id_ts_stock_movement` FROM `' . _DB_PREFIX_ . 'ts_stock_movement`
              WHERE `reference_type` = \'customer_return\'
                AND `reference_id` = ' . $this->returnId() . '
              ORDER BY `id_ts_stock_movement` ASC');
    }

    private function creditFor(int $idCase): int
    {
        return (int) \Db::getInstance()->getValue(
            'SELECT `id_ts_settlement_reversal` FROM `' . _DB_PREFIX_ . 'ts_settlement_reversal`
              WHERE `id_ts_cancellation_case` = ' . (int) $idCase);
    }

    /** The showroom's sellable bin — a returned, unopened jar goes back on it. */
    private function sellableLocation(): int
    {
        return (int) \Db::getInstance()->getValue(
            'SELECT `id_ts_storage_location` FROM `' . _DB_PREFIX_ . 'ts_storage_location`
              WHERE `id_ts_sales_point` = ' . self::SHOWROOM_CAS . '
                AND `location_type` = \'sellable\' AND `active` = 1
              ORDER BY `id_ts_storage_location` ASC');
    }
}
