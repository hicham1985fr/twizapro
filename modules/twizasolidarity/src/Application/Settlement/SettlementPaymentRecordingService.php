<?php
/**
 * TWIZA Solidarity — writing down that somebody paid.
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  THIS DOES NOT PAY ANYBODY.                                             │
 * │                                                                         │
 * │  There is no bank API here, no payment gateway, no account number, no   │
 * │  IBAN, no credential. An employee observed a transfer happening         │
 * │  somewhere else and wrote down its reference. Calling this "recording"  │
 * │  rather than "paying" is the whole point (ADR-161).                     │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * The payment STATUS is derived from the sum of these rows against the net
 * amount, never set directly. A settable status would let a statement be
 * marked paid with nothing recorded against it, and the cooperative would have
 * no way to show otherwise.
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Solidarity\Application\Settlement;

use Twiza\Solidarity\Domain\Availability\Clock;
use Twiza\Solidarity\Domain\Settlement\PaymentStatus;
use Twiza\Solidarity\Domain\Settlement\SettlementPolicy;
use Twiza\Solidarity\Domain\Settlement\StatementStatus;
use Twiza\Solidarity\Infrastructure\Persistence\SettlementRepository;

final class SettlementPaymentRecordingService
{
    /** Every method P12 recognises. None of them executes anything. */
    public const METHOD_BANK_TRANSFER = 'bank_transfer_external';
    public const METHOD_CASH = 'cash';
    public const METHOD_CHEQUE = 'cheque';
    public const METHOD_OFFSET = 'offset_against_balance';

    /** @var SettlementRepository */
    private $repository;

    /** @var Clock */
    private $clock;

    /** @var \Db */
    private $db;

    public function __construct(
        ?SettlementRepository $repository = null,
        ?Clock $clock = null,
        ?\Db $db = null
    ) {
        $this->repository = $repository ?: new SettlementRepository();
        $this->clock = $clock ?: new Clock();
        $this->db = $db ?: \Db::getInstance();
    }

    /** @return string[] */
    public static function methods(): array
    {
        return [
            self::METHOD_BANK_TRANSFER, self::METHOD_CASH,
            self::METHOD_CHEQUE, self::METHOD_OFFSET,
        ];
    }

    /**
     * How each method reads on screen.
     *
     * Every label says where the money actually moved, because "bank transfer"
     * on its own is exactly the phrase that would let somebody believe TWIZA
     * had made one.
     *
     * @return array<string, string>
     */
    public static function labels(): array
    {
        return [
            self::METHOD_BANK_TRANSFER => 'Bank transfer made outside TWIZA',
            self::METHOD_CASH => 'Cash handed over',
            self::METHOD_CHEQUE => 'Cheque given',
            self::METHOD_OFFSET => 'Offset against an existing balance',
        ];
    }

    public static function isValidMethod(?string $value): bool
    {
        return $value !== null && in_array($value, self::methods(), true);
    }

    /**
     * The identity of one recorded payment.
     *
     * Derived from the statement, the amount and the reference — NOT from the
     * clock. A double-clicked button records one payment, and a genuinely
     * second payment of the same amount needs a different reference, which is
     * how a bank statement distinguishes them too.
     */
    public static function derivedKey(int $idStatement, string $amount, ?string $reference): string
    {
        return 'ts_pay_' . $idStatement . '_'
            . substr(hash('sha256', SettlementPolicy::normalise($amount) . '|' . (string) $reference), 0, 32);
    }

    /**
     * Record a payment against a statement.
     *
     * @return array<string, mixed>
     */
    public function record(
        int $idStatement,
        string $amount,
        string $method,
        int $idEmployee,
        ?string $reference = null,
        ?string $paidAt = null,
        ?string $note = null
    ): array {
        if ($idEmployee <= 0) {
            return self::refuse('employee_required', 'A payment record must name the employee who made it.');
        }

        if (!self::isValidMethod($method)) {
            return self::refuse('invalid_method', 'That payment method is not declared.');
        }

        $normalised = SettlementPolicy::normalise($amount);

        if (SettlementPolicy::compare($normalised, '0') <= 0) {
            return self::refuse('invalid_amount', 'A payment amount must be positive.');
        }

        $now = $this->clock->now();
        $when = $paidAt ?? $now;
        $key = self::derivedKey($idStatement, $normalised, $reference);

        $this->db->execute('START TRANSACTION');

        try {
            $statement = $this->repository->findStatementForUpdate($idStatement);

            if ($statement === null) {
                $this->db->execute('ROLLBACK');

                return self::refuse('statement_missing', 'No such statement.');
            }

            $status = (string) $statement['statement_status'];

            if (!StatementStatus::acceptsPayment($status)) {
                $this->db->execute('ROLLBACK');

                /* Paying against a statement nobody approved would pay a
                   figure nobody agreed. */
                return self::refuse('statement_not_approved',
                    'A ' . $status . ' statement cannot be paid; it must be approved first.', $idStatement);
            }

            if ((string) $statement['currency_iso'] !== SettlementPolicy::CURRENCY) {
                $this->db->execute('ROLLBACK');

                return self::refuse('currency_unsupported', 'Only MAD is settled in this version.', $idStatement);
            }

            /* Replay: the same statement, amount and reference is one payment. */
            $existing = $this->repository->findPaymentByOperationKey($key);

            if ($existing !== null) {
                $this->db->execute('ROLLBACK');

                return array_merge(
                    self::accept('already_recorded', 'That payment was already recorded.', $idStatement),
                    ['id_ts_settlement_payment' => (int) $existing['id_ts_settlement_payment']]
                );
            }

            /* Locked so the total cannot change between reading and deciding. */
            $this->repository->paymentsFor($idStatement, true);
            $paid = $this->repository->paidTotal($idStatement);
            $net = SettlementPolicy::normalise($statement['net_amount']);
            $after = SettlementPolicy::add($paid, $normalised);

            if (SettlementPolicy::compare($after, $net) > 0) {
                $this->db->execute('ROLLBACK');

                /* REFUSED, not warned. An overpayment recorded here would make
                   a cooperative appear to owe TWIZA money, and no workflow in
                   this module can resolve that. */
                return array_merge(
                    self::refuse('overpayment_refused', sprintf(
                        'That would record %s against a net of %s; %s is still payable.',
                        $after, $net, SettlementPolicy::remaining($net, $paid)
                    ), $idStatement),
                    ['net_amount' => $net, 'paid_total' => $paid,
                     'remaining' => SettlementPolicy::remaining($net, $paid)]
                );
            }

            $id = $this->repository->createPayment([
                'id_ts_settlement_statement' => $idStatement,
                'amount' => $normalised,
                'currency_iso' => SettlementPolicy::CURRENCY,
                'payment_method' => $method,
                'payment_reference' => $reference === null ? null : substr(trim($reference), 0, 120),
                'paid_at' => $when,
                'recorded_by_employee' => $idEmployee,
                'notes_internal' => $note,
                'operation_key' => $key,
                'created_at' => $now,
            ]);

            if ($id <= 0) {
                $this->db->execute('ROLLBACK');

                return self::refuse('payment_not_written', 'The payment could not be recorded.', $idStatement);
            }

            /* The status is DERIVED, from what is now actually recorded. */
            $paidNow = $this->repository->paidTotal($idStatement);
            $derived = PaymentStatus::derive($net, $paidNow);
            $this->repository->recomputePaymentStatus($idStatement, $derived,
                $derived === PaymentStatus::PAID ? $when : null);

            $this->db->execute('COMMIT');

            return array_merge(
                self::accept('recorded', 'Payment recorded.', $idStatement),
                [
                    'id_ts_settlement_payment' => $id,
                    'net_amount' => $net,
                    'paid_total' => $paidNow,
                    'remaining' => SettlementPolicy::remaining($net, $paidNow),
                    'payment_status' => $derived,
                ]
            );
        } catch (\Throwable $e) {
            $this->db->execute('ROLLBACK');

            return self::refuse('payment_failed',
                get_class($e) . ': ' . substr($e->getMessage(), 0, 160), $idStatement);
        }
    }

    /**
     * Recompute a statement's payment status from what is recorded.
     *
     * Read-only about money: it changes a derived label, never an amount.
     *
     * @return array<string, mixed>
     */
    public function refreshStatus(int $idStatement): array
    {
        $statement = $this->repository->findStatement($idStatement);

        if ($statement === null) {
            return self::refuse('statement_missing', 'No such statement.');
        }

        $net = SettlementPolicy::normalise($statement['net_amount']);
        $paid = $this->repository->paidTotal($idStatement);
        $derived = PaymentStatus::derive($net, $paid);

        $this->repository->recomputePaymentStatus($idStatement, $derived,
            $derived === PaymentStatus::PAID ? (string) $statement['paid_at'] ?: $this->clock->now() : null);

        return array_merge(
            self::accept('status_refreshed', 'Payment status recomputed.', $idStatement),
            ['payment_status' => $derived, 'paid_total' => $paid,
             'remaining' => SettlementPolicy::remaining($net, $paid)]
        );
    }

    /** @return array<string, mixed> */
    private static function accept(string $code, string $message, int $id): array
    {
        return [
            'ok' => true, 'code' => $code, 'message' => $message,
            'id_ts_settlement_statement' => $id,
            /* The most important field in this file. */
            'money_moved' => false,
            'bank_operation_executed' => false,
            'ledger_changed' => false,
        ];
    }

    /** @return array<string, mixed> */
    private static function refuse(string $code, string $message, int $id = 0): array
    {
        return [
            'ok' => false, 'code' => $code, 'message' => $message,
            'id_ts_settlement_statement' => $id,
            'money_moved' => false,
            'bank_operation_executed' => false,
            'ledger_changed' => false,
        ];
    }
}
