<?php
/**
 * TWIZA Solidarity — reading real events and recording what they owe.
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  A PASS, NOT A HOOK. RUN IT TWICE AND NOTHING CHANGES.                 │
 * │                                                                        │
 * │  Every entitlement is keyed `trigger:agreement:source` and that key    │
 * │  is UNIQUE, so the pass can be run by a button, by cron, or by an      │
 * │  employee who is not sure it ran — the second run writes nothing.      │
 * │                                                                        │
 * │  THREE EVENTS, ALL ALREADY RECORDED BY THIS MODULE:                    │
 * │    partner activated   → the référenceur's fixed bonus, once           │
 * │    goods accepted      → the agrégateur's % of the purchase value of   │
 * │                          ACCEPTED quantity (never received, never       │
 * │                          quarantined — design §7.2)                     │
 * │    counter sale        → the exposant's / exploitant's % of money a     │
 * │                          till actually took; a till refund reverses it  │
 * │                          (owner decision 3: counter sales only)         │
 * │    order via a link    → the revendeur's % of the products of an online │
 * │                          order its link brought, once DELIVERED; a      │
 * │                          cancellation or refund after that reverses it │
 * │                          (ADR-315)                                      │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * « ACTIVATED » (owner decision 2): approved · verified · active, and at least
 * one approved, active offer. `activated_at` is written the first time and
 * never again, so a partner suspended and brought back is not a second bonus.
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Solidarity\Application\Commission;

use Db;
use Twiza\Solidarity\Domain\Commission\AccrualEvent;
use Twiza\Solidarity\Domain\Commission\CommissionPolicy;
use Twiza\Solidarity\Domain\Commission\CommissionRule;
use Twiza\Solidarity\Domain\Commission\CommissionScope;
use Twiza\Solidarity\Domain\Settlement\SettlementPolicy;
use Twiza\Solidarity\Infrastructure\Persistence\CommissionAccrualRepository;
use Twiza\Solidarity\Infrastructure\Persistence\CommissionAgreementRepository;

if (!defined('_PS_VERSION_')) {
    exit;
}

final class CommissionAccrualPass
{
    /** @var Db */
    private $db;

    /** @var CommissionAgreementRepository */
    private $agreements;

    /** @var CommissionAccrualRepository */
    private $accruals;

    /** @var bool */
    private $write = true;

    /** @var array<string, int> */
    private $report = [];

    public function __construct(?Db $db = null, ?CommissionAgreementRepository $agreements = null,
        ?CommissionAccrualRepository $accruals = null)
    {
        $this->db = $db ?: Db::getInstance();
        $this->agreements = $agreements ?: new CommissionAgreementRepository($this->db);
        $this->accruals = $accruals ?: new CommissionAccrualRepository($this->db);
    }

    /**
     * @return array<string, int> what was found and written, by event
     */
    public function run(bool $write = true): array
    {
        $this->write = $write;
        $this->report = ['activations_recorded' => 0, 'partner_activated' => 0, 'receipt_accepted' => 0,
            'sale_collected' => 0, 'sale_refunded' => 0, 'already_recorded' => 0, 'outside_agreement' => 0,
            'zero_basis' => 0, 'attributed_delivered' => 0, 'attributed_reversed' => 0];

        $this->recordActivations();
        $this->referralBonuses();
        $this->acceptedReceipts();
        $this->counterSales();
        $this->attributedSales();

        return $this->report;
    }

    /** activated_at, written once for every partner that meets decision 2. */
    private function recordActivations(): void
    {
        $p = _DB_PREFIX_;
        $ids = array_map('intval', array_column((array) $this->db->executeS(
            "SELECT c.id_ts_cooperative FROM `{$p}ts_cooperative` c
              WHERE c.activated_at IS NULL AND c.active = 1 AND c.status = 'approved'
                AND c.verification_status = 'verified'
                AND EXISTS (SELECT 1 FROM `{$p}ts_cooperative_product_offer` o
                             WHERE o.id_ts_cooperative = c.id_ts_cooperative AND o.status = 'approved' AND o.active = 1)"),
            'id_ts_cooperative'));

        foreach ($ids as $id) {
            if ($this->write) {
                $this->db->update('ts_cooperative', ['activated_at' => date('Y-m-d H:i:s')],
                    'id_ts_cooperative = ' . $id . ' AND activated_at IS NULL');
            }

            ++$this->report['activations_recorded'];
        }
    }

    private function referralBonuses(): void
    {
        $p = _DB_PREFIX_;
        $agreements = $this->agreements->signedOrEndedFor(CommissionRule::FIXED_ONCE);

        if ($agreements === []) {
            return;
        }

        $referred = (array) $this->db->executeS(
            "SELECT id_ts_cooperative, referred_by_partner_id, COALESCE(activated_at, NOW()) AS activated_at, activated_at IS NULL AS pending
               FROM `{$p}ts_cooperative` WHERE referred_by_partner_id IS NOT NULL");

        foreach ($referred as $partner) {
            /* Not activated (yet): no bonus. In a dry run the activations
               above were counted, not written, so they are not paid here
               either — the report says how many are waiting. */
            if ((int) $partner['pending'] === 1) {
                continue;
            }

            foreach ($agreements as $agreement) {
                if ((int) $agreement['id_ts_cooperative'] !== (int) $partner['referred_by_partner_id']
                    || !$this->covers($agreement, (string) $partner['activated_at'])) {
                    continue;
                }

                $fixed = SettlementPolicy::normalise((string) $agreement['fixed_amount']);
                $this->append($agreement, AccrualEvent::PARTNER_ACTIVATED, (int) $partner['id_ts_cooperative'], [
                    'id_ts_cooperative_activated' => (int) $partner['id_ts_cooperative'],
                    'basis_amount' => $fixed,
                    'fixed_amount_snapshot' => $fixed,
                    'amount' => $fixed,
                    'occurred_at' => (string) $partner['activated_at'],
                ]);
            }
        }
    }

    private function acceptedReceipts(): void
    {
        $p = _DB_PREFIX_;
        $agreements = $this->agreements->signedOrEndedFor(CommissionRule::PCT_OF_PURCHASE_RECEIVED);

        if ($agreements === []) {
            return;
        }

        $lines = (array) $this->db->executeS(
            "SELECT rl.id_ts_receiving_line, rl.accepted_quantity, s.id_ts_cooperative,
                    o.purchase_price, rs.completed_at
               FROM `{$p}ts_receiving_line` rl
               JOIN `{$p}ts_receiving_session` rs ON rs.id_ts_receiving_session = rl.id_ts_receiving_session
               JOIN `{$p}ts_stock_shipment_item` si ON si.id_ts_stock_shipment_item = rl.id_ts_stock_shipment_item
               JOIN `{$p}ts_stock_shipment` s ON s.id_ts_stock_shipment = si.id_ts_stock_shipment
               JOIN `{$p}ts_cooperative_product_offer` o ON o.id_ts_cooperative_product_offer = si.id_ts_cooperative_product_offer
              WHERE rs.completed_at IS NOT NULL AND rl.accepted_quantity > 0");

        foreach ($lines as $line) {
            foreach ($agreements as $agreement) {
                if ((int) $agreement['id_ts_cooperative'] !== (int) $line['id_ts_cooperative']
                    || !$this->covers($agreement, (string) $line['completed_at'])) {
                    continue;
                }

                $unit = SettlementPolicy::normalise((string) $line['purchase_price']);
                $basis = CommissionPolicy::basis((int) $line['accepted_quantity'], $unit);
                $rate = SettlementPolicy::normalise((string) $agreement['rate_percent']);
                $this->append($agreement, AccrualEvent::RECEIPT_ACCEPTED, (int) $line['id_ts_receiving_line'], [
                    'id_ts_receiving_line' => (int) $line['id_ts_receiving_line'],
                    'basis_quantity' => (int) $line['accepted_quantity'],
                    'basis_unit_amount' => $unit,
                    'basis_amount' => $basis,
                    'rate_percent_snapshot' => $rate,
                    'amount' => CommissionPolicy::percentage($basis, $rate),
                    'occurred_at' => (string) $line['completed_at'],
                ]);
            }
        }
    }

    private function counterSales(): void
    {
        $p = _DB_PREFIX_;
        $agreements = $this->agreements->signedOrEndedFor(CommissionRule::PCT_OF_NET_SALES_COLLECTED);

        if ($agreements === []) {
            return;
        }

        $movements = (array) $this->db->executeS(
            "SELECT m.id_ts_till_movement, m.movement_type, m.amount, m.id_order, m.occurred_at,
                    t.id_ts_sales_point, COALESCE(oc.sales_channel, '" . CommissionScope::COLLECTED_CHANNEL . "') AS channel
               FROM `{$p}ts_till_movement` m
               JOIN `{$p}ts_till_session` t ON t.id_ts_till_session = m.id_ts_till_session
               LEFT JOIN `{$p}ts_order_context` oc ON oc.id_order = m.id_order
              WHERE m.movement_type IN ('sale', 'refund')
              ORDER BY m.occurred_at ASC, m.id_ts_till_movement ASC");

        foreach ($movements as $movement) {
            foreach ($agreements as $agreement) {
                if ((int) $agreement['scope_id_ts_sales_point'] !== (int) $movement['id_ts_sales_point']
                    || ((string) $agreement['scope_type'] === CommissionScope::SALES_POINT_CHANNEL
                        && (string) $agreement['scope_sales_channel'] !== (string) $movement['channel'])
                    || !$this->covers($agreement, (string) $movement['occurred_at'])) {
                    continue;
                }

                $amount = SettlementPolicy::normalise((string) $movement['amount']);
                $rate = SettlementPolicy::normalise((string) $agreement['rate_percent']);

                if ($movement['movement_type'] === 'sale') {
                    $this->append($agreement, AccrualEvent::SALE_COLLECTED, (int) $movement['id_ts_till_movement'], [
                        'id_ts_till_movement' => (int) $movement['id_ts_till_movement'],
                        'id_order' => $movement['id_order'] === null ? null : (int) $movement['id_order'],
                        'basis_amount' => $amount,
                        'rate_percent_snapshot' => $rate,
                        'amount' => CommissionPolicy::percentage($amount, $rate),
                        'sales_channel_snapshot' => (string) $movement['channel'],
                        'occurred_at' => (string) $movement['occurred_at'],
                    ]);

                    continue;
                }

                /* A refund reverses the commission on the sale it refunds —
                   partially, and never beyond what was earned (design §6.2). */
                $earned = $movement['id_order'] === null ? null
                    : $this->accruals->earnedFor((int) $agreement['id_ts_commission_agreement'], 'id_order', (int) $movement['id_order']);

                if ($earned === null) {
                    continue;
                }

                $reverse = CommissionPolicy::reversal(CommissionPolicy::percentage(ltrim($amount, '-'), $rate),
                    (string) $earned['amount'], $this->accruals->reversedAgainst((int) $earned['id_ts_commission_accrual']));

                if (CommissionPolicy::isZero($reverse)) {
                    continue;
                }

                $this->append($agreement, AccrualEvent::SALE_REFUNDED, (int) $movement['id_ts_till_movement'], [
                    'accrual_type' => AccrualEvent::TYPE_REVERSAL,
                    'reverses_accrual_id' => (int) $earned['id_ts_commission_accrual'],
                    'id_ts_till_movement' => (int) $movement['id_ts_till_movement'],
                    'id_order' => (int) $movement['id_order'],
                    'basis_amount' => ltrim($amount, '-'),
                    'rate_percent_snapshot' => $rate,
                    'amount' => CommissionPolicy::negate($reverse),
                    'sales_channel_snapshot' => (string) $movement['channel'],
                    'occurred_at' => (string) $movement['occurred_at'],
                ]);
            }
        }
    }

    /**
     * ADR-315 — an online order a revendeur's link brought. Earned on the
     * FIRST entry into « delivered » (cash on delivery: the money exists);
     * reversed in full on the first cancellation or refund after it. The
     * basis is the order's products after discounts, shipping excluded.
     */
    private function attributedSales(): void
    {
        $agreements = $this->agreements->signedOrEndedFor(CommissionRule::PCT_OF_ATTRIBUTED_SALES);

        if ($agreements === []) {
            return;
        }

        /* ADR-316 — the states an employee chose; the shop's standard ones
           when nothing was chosen. */
        $R = \Twiza\Solidarity\Domain\SellerLink\SellerLinkRules::class;
        $delivered = $R::stateIds((string) \Configuration::get($R::CONFIG_DELIVERED)) ?: [(int) \Configuration::get('PS_OS_DELIVERED')];
        $undone = $R::stateIds((string) \Configuration::get($R::CONFIG_UNDONE))
            ?: [(int) \Configuration::get('PS_OS_CANCELED'), (int) \Configuration::get('PS_OS_REFUND')];
        $rows = (new \Twiza\Solidarity\Infrastructure\Persistence\SellerLinkRepository($this->db))->forAccrual($delivered, $undone);

        foreach ($rows as $row) {
            if ($row['delivered_at'] === null) {
                continue;
            }

            foreach ($agreements as $agreement) {
                if ((int) $agreement['id_ts_cooperative'] !== (int) $row['id_ts_cooperative']
                    || !$this->covers($agreement, (string) $row['delivered_at'])) {
                    continue;
                }

                $basis = SettlementPolicy::normalise((string) $row['basis']);
                $rate = SettlementPolicy::normalise((string) $agreement['rate_percent']);

                $this->append($agreement, AccrualEvent::ATTRIBUTED_DELIVERED, (int) $row['id_order'], [
                    'id_order' => (int) $row['id_order'],
                    'basis_amount' => $basis,
                    'rate_percent_snapshot' => $rate,
                    'amount' => CommissionPolicy::percentage($basis, $rate),
                    'occurred_at' => (string) $row['delivered_at'],
                ]);

                if ($row['undone_at'] === null) {
                    continue;
                }

                $earned = $this->accruals->earnedFor((int) $agreement['id_ts_commission_agreement'], 'id_order', (int) $row['id_order']);

                if ($earned === null) {
                    continue;
                }

                $reverse = CommissionPolicy::reversal((string) $earned['amount'], (string) $earned['amount'],
                    $this->accruals->reversedAgainst((int) $earned['id_ts_commission_accrual']));

                if (CommissionPolicy::isZero($reverse)) {
                    continue;
                }

                $this->append($agreement, AccrualEvent::ATTRIBUTED_REVERSED, (int) $row['id_order'], [
                    'accrual_type' => AccrualEvent::TYPE_REVERSAL,
                    'reverses_accrual_id' => (int) $earned['id_ts_commission_accrual'],
                    'id_order' => (int) $row['id_order'],
                    'basis_amount' => $basis,
                    'rate_percent_snapshot' => $rate,
                    'amount' => CommissionPolicy::negate($reverse),
                    'occurred_at' => (string) $row['undone_at'],
                ]);
            }
        }
    }

    /** Does an agreement cover a moment? [valid_from, valid_to]. */
    private function covers(array $agreement, string $at): bool
    {
        $moment = strtotime($at);

        return $moment !== false && $moment >= strtotime((string) $agreement['valid_from'])
            && ($agreement['valid_to'] === null || $moment <= strtotime((string) $agreement['valid_to']));
    }

    /** @param array<string, mixed> $fields */
    private function append(array $agreement, string $trigger, int $idSource, array $fields): void
    {
        $key = AccrualEvent::operationKey($trigger, (int) $agreement['id_ts_commission_agreement'], $idSource);

        if ($this->accruals->exists($key)) {
            ++$this->report['already_recorded'];

            return;
        }

        if (($fields['accrual_type'] ?? AccrualEvent::TYPE_EARNED) === AccrualEvent::TYPE_EARNED
            && CommissionPolicy::isZero((string) $fields['basis_amount'])) {
            /* Decision 9: a zero purchase price is recorded, and reported — a
               zero that looks like a calculation, and says so. */
            ++$this->report['zero_basis'];
        }

        ++$this->report[$trigger];

        if (!$this->write) {
            return;
        }

        $this->accruals->append($fields + [
            'id_ts_commission_agreement' => (int) $agreement['id_ts_commission_agreement'],
            'id_ts_cooperative_snapshot' => (int) $agreement['id_ts_cooperative'],
            'accrual_type' => AccrualEvent::TYPE_EARNED,
            'trigger_event' => $trigger,
            'currency_iso' => (string) $agreement['currency_iso'],
            'terms_fingerprint_snapshot' => (string) $agreement['terms_fingerprint'],
            'policy_version' => CommissionPolicy::VERSION,
            'operation_key' => $key,
        ]);
    }
}
