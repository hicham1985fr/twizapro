<?php
/**
 * TWIZA Solidarity — what a partner is owed and on what terms, as the
 * partner may read it (ADR-302).
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  READ-ONLY, AND SCOPED BY THE PARTNER IN EVERY QUERY.                  │
 * │                                                                        │
 * │  No method writes. Every statement read carries the partner in its    │
 * │  WHERE clause (`id_ts_cooperative_snapshot`, the statement's own      │
 * │  owner), so another partner's statement is not found — the same answer │
 * │  as one that does not exist.                                           │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * WHAT A PARTNER DOES NOT SEE: a statement still being prepared (draft,
 * calculated, under review) or cancelled; an agreement still being drafted;
 * an order number or anything about a buyer (SSP2_PRIVACY §2); a payment's
 * internal notes; which employee did what.
 *
 * SUMS ARE THE DATABASE'S. « Paid so far » and « still to pay » are computed
 * in SQL on DECIMAL columns — no float, and no money arithmetic outside the
 * named policies.
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Solidarity\Infrastructure\Persistence;

use Db;
use Twiza\Solidarity\Domain\PartnerSpace\RemunerationModel;

if (!defined('_PS_VERSION_')) {
    exit;
}

final class PartnerMoneyRepository
{
    /** @var Db */
    private $db;

    public function __construct(?Db $db = null)
    {
        $this->db = $db ?: Db::getInstance();
    }

    /** @return array<int, array<string, mixed>> the partner's decided statements, newest period first */
    public function statementsOf(int $idPartner): array
    {
        if ($idPartner < 1) {
            return [];
        }

        return $this->rows(
            'SELECT s.`id_ts_settlement_statement` AS `id`, s.`code`, s.`statement_status`, s.`payment_status`,
                    s.`currency_iso`, s.`gross_amount`, s.`commission_amount`, s.`adjustment_amount`, s.`net_amount`,
                    s.`line_count`, s.`approved_at`, s.`paid_at`,
                    p.`period_start`, p.`period_end`,
                    COALESCE(pay.`paid`, 0) AS `paid_amount`,
                    s.`net_amount` - COALESCE(pay.`paid`, 0) AS `remaining_amount`
               FROM `' . _DB_PREFIX_ . 'ts_settlement_statement` s
               JOIN `' . _DB_PREFIX_ . 'ts_settlement_period` p ON p.`id_ts_settlement_period` = s.`id_ts_settlement_period`
               LEFT JOIN (SELECT `id_ts_settlement_statement`, SUM(`amount`) AS `paid`
                            FROM `' . _DB_PREFIX_ . 'ts_settlement_payment` GROUP BY `id_ts_settlement_statement`) pay
                      ON pay.`id_ts_settlement_statement` = s.`id_ts_settlement_statement`
              WHERE s.`id_ts_cooperative_snapshot` = ' . (int) $idPartner . '
                AND s.`statement_status` IN (' . $this->quoted(RemunerationModel::visibleStatementStates()) . ')
              ORDER BY p.`period_end` DESC, s.`id_ts_settlement_statement` DESC');
    }

    /** @return array<string, mixed>|null one of the partner's own decided statements */
    public function statementOf(int $idPartner, int $idStatement): ?array
    {
        foreach ($this->statementsOf($idPartner) as $row) {
            if ((int) $row['id'] === $idStatement) {
                return $row;
            }
        }

        return null;
    }

    /**
     * The goods a statement pays for: product, quantity, the purchase price
     * frozen on the batch, the amount. No order number, no buyer.
     *
     * @return array<int, array<string, mixed>>
     */
    public function linesOf(int $idStatement, int $idLang): array
    {
        return $this->rows(
            'SELECT l.`quantity`, l.`unit_purchase_price`, l.`line_amount`, l.`currency_iso`, l.`occurred_at`,
                    COALESCE(pl.`name`, \'\') AS `product_name`
               FROM `' . _DB_PREFIX_ . 'ts_settlement_line` l
               LEFT JOIN `' . _DB_PREFIX_ . 'product_lang` pl
                      ON pl.`id_product` = l.`id_product_snapshot` AND pl.`id_lang` = ' . (int) $idLang . '
                     AND pl.`id_shop` = ' . (int) \Context::getContext()->shop->id . '
              WHERE l.`id_ts_settlement_statement` = ' . (int) $idStatement . '
              ORDER BY l.`occurred_at` ASC, l.`id_ts_settlement_line` ASC');
    }

    /** @return array<int, array<string, mixed>> */
    public function adjustmentsOf(int $idStatement): array
    {
        return $this->rows(
            'SELECT `adjustment_type`, `amount`, `currency_iso`, `reason_note`, `created_at`
               FROM `' . _DB_PREFIX_ . 'ts_settlement_adjustment`
              WHERE `id_ts_settlement_statement` = ' . (int) $idStatement . '
              ORDER BY `created_at` ASC');
    }

    /** @return array<int, array<string, mixed>> the commission lines a statement carries */
    public function accrualsOf(int $idStatement): array
    {
        return $this->rows(
            'SELECT `trigger_event`, `basis_amount`, `rate_percent_snapshot`, `fixed_amount_snapshot`,
                    `amount`, `currency_iso`, `occurred_at`
               FROM `' . _DB_PREFIX_ . 'ts_commission_accrual`
              WHERE `id_ts_settlement_statement` = ' . (int) $idStatement . '
              ORDER BY `occurred_at` ASC');
    }

    /** @return array<int, array<string, mixed>> what was recorded as paid — never the internal notes */
    public function paymentsOf(int $idStatement): array
    {
        return $this->rows(
            'SELECT `amount`, `currency_iso`, `payment_method`, `payment_reference`, `paid_at`
               FROM `' . _DB_PREFIX_ . 'ts_settlement_payment`
              WHERE `id_ts_settlement_statement` = ' . (int) $idStatement . '
              ORDER BY `paid_at` ASC');
    }

    /**
     * Commission recorded for this partner and not yet on a statement: what
     * its next statement will carry.
     *
     * @return array<int, array<string, mixed>>
     */
    public function pendingAccrualsOf(int $idPartner): array
    {
        if ($idPartner < 1) {
            return [];
        }

        return $this->rows(
            'SELECT `trigger_event`, `basis_amount`, `rate_percent_snapshot`, `fixed_amount_snapshot`,
                    `amount`, `currency_iso`, `occurred_at`
               FROM `' . _DB_PREFIX_ . 'ts_commission_accrual`
              WHERE `id_ts_cooperative_snapshot` = ' . (int) $idPartner . '
                AND `id_ts_settlement_statement` IS NULL
              ORDER BY `occurred_at` DESC');
    }

    /** The same, summed by the database. */
    public function pendingAccrualTotal(int $idPartner): string
    {
        return (string) ($this->db->getValue(
            'SELECT COALESCE(SUM(`amount`), 0) FROM `' . _DB_PREFIX_ . 'ts_commission_accrual`
              WHERE `id_ts_cooperative_snapshot` = ' . (int) $idPartner . '
                AND `id_ts_settlement_statement` IS NULL') ?: '0');
    }

    /**
     * The partner's signed commission terms — current and past. A draft is
     * TWIZA's working copy and is not shown.
     *
     * @return array<int, array<string, mixed>>
     */
    public function agreementsOf(int $idPartner, int $idLang): array
    {
        if ($idPartner < 1) {
            return [];
        }

        return $this->rows(
            'SELECT a.`code`, a.`rule`, a.`rate_percent`, a.`fixed_amount`, a.`currency_iso`, a.`scope_type`,
                    a.`scope_sales_channel`, a.`agreement_status`, a.`valid_from`, a.`valid_to`, a.`signed_at`,
                    COALESCE(NULLIF(TRIM(spl.`name`), \'\'), sp.`code`) AS `point_name`
               FROM `' . _DB_PREFIX_ . 'ts_commission_agreement` a
               LEFT JOIN `' . _DB_PREFIX_ . 'ts_sales_point` sp ON sp.`id_ts_sales_point` = a.`scope_id_ts_sales_point`
               LEFT JOIN `' . _DB_PREFIX_ . 'ts_sales_point_lang` spl
                      ON spl.`id_ts_sales_point` = sp.`id_ts_sales_point` AND spl.`id_lang` = ' . (int) $idLang . '
              WHERE a.`id_ts_cooperative` = ' . (int) $idPartner . '
                AND a.`agreement_status` IN (' . $this->quoted(RemunerationModel::visibleAgreementStates()) . ')
              ORDER BY a.`agreement_status` = \'signed\' DESC, a.`valid_from` DESC');
    }

    /** How many offers of this partner are approved: its purchase-price terms. */
    public function approvedOfferCount(int $idPartner): int
    {
        return (int) $this->db->getValue(
            'SELECT COUNT(*) FROM `' . _DB_PREFIX_ . 'ts_cooperative_product_offer`
              WHERE `id_ts_cooperative` = ' . (int) $idPartner . ' AND `status` = \'approved\'');
    }

    /** @param string[] $values */
    private function quoted(array $values): string
    {
        return implode(', ', array_map(static function (string $v): string {
            return '\'' . pSQL($v) . '\'';
        }, $values));
    }

    /** @return array<int, array<string, mixed>> */
    private function rows(string $sql): array
    {
        $rows = $this->db->executeS($sql);

        return is_array($rows) ? $rows : [];
    }
}
