<?php
/**
 * TWIZA Solidarity — permission for a specific quantity to come back.
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  AN AUTHORIZATION IS PERMISSION, AND NOTHING ELSE.                      │
 * │                                                                         │
 * │  It creates no stock. It creates no financial credit. When it expires   │
 * │  it takes the permission away and touches the ledger not at all —       │
 * │  because nothing had entered the ledger to take away (ADR-174).         │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * The quantity ceiling is what stops the reverse path inventing goods: you
 * cannot authorize more units than physically left, minus whatever is already
 * authorized. Three sold and three authorized means a fourth is refused, and
 * refused by arithmetic rather than by somebody noticing.
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Solidarity\Application\Reversal;

use Twiza\Solidarity\Domain\Availability\Clock;
use Twiza\Solidarity\Domain\Reversal\AuthorizationStatus;
use Twiza\Solidarity\Domain\Reversal\CancellationType;
use Twiza\Solidarity\Domain\Reversal\CaseStatus;
use Twiza\Solidarity\Domain\Reversal\ReversalPolicy;
use Twiza\Solidarity\Infrastructure\Persistence\FulfillmentRepository;
use Twiza\Solidarity\Infrastructure\Persistence\ReversalRepository;

final class ReturnAuthorizationService
{
    /** @var ReversalRepository */
    private $repository;

    /** @var FulfillmentRepository */
    private $fulfillments;

    /** @var Clock */
    private $clock;

    /** @var \Db */
    private $db;

    public function __construct(
        ?ReversalRepository $repository = null,
        ?FulfillmentRepository $fulfillments = null,
        ?Clock $clock = null,
        ?\Db $db = null
    ) {
        $this->repository = $repository ?: new ReversalRepository();
        $this->fulfillments = $fulfillments ?: new FulfillmentRepository();
        $this->clock = $clock ?: new Clock();
        $this->db = $db ?: \Db::getInstance();
    }

    /**
     * The identity of one authorization.
     *
     * Derived from the case, the item and the quantity — never the clock.
     */
    public static function derivedKey(int $idCase, int $idFulfillmentItem, int $quantity): string
    {
        return 'ts_rma_' . $idCase . '_' . substr(
            hash('sha256', $idFulfillmentItem . '|' . $quantity), 0, 32);
    }

    /**
     * @param array<string, mixed> $authorization
     */
    public static function payloadHash(array $authorization): string
    {
        return hash('sha256', (string) json_encode([
            'code' => (string) $authorization['code'],
            'case' => (int) $authorization['id_ts_cancellation_case'],
            'order' => (int) $authorization['id_order'],
            'fulfillment' => (int) $authorization['id_ts_order_fulfillment'],
            'item' => (int) $authorization['id_ts_fulfillment_item'],
            'quantity' => (int) $authorization['authorized_quantity'],
        ]));
    }

    /**
     * Authorize a quantity to come back.
     *
     * @return array<string, mixed>
     */
    public function authorize(
        int $idCase,
        int $idFulfillmentItem,
        int $quantity,
        int $idEmployee,
        ?string $expiresAt = null
    ): array {
        if ($idEmployee <= 0) {
            return self::refuse('employee_required', 'An authorization must name the employee who gave it.');
        }

        if ($quantity <= 0) {
            return self::refuse('invalid_quantity', 'An authorized quantity must be positive.');
        }

        $now = $this->clock->now();
        $key = self::derivedKey($idCase, $idFulfillmentItem, $quantity);

        $this->db->execute('START TRANSACTION');

        try {
            /* Replay: the same case, item and quantity is one authorization. */
            $existing = $this->repository->findAuthorizationByOperationKey($key);

            if ($existing !== null) {
                $this->db->execute('ROLLBACK');

                return array_merge(
                    self::accept('already_authorized', 'That authorization already exists.',
                        (int) $existing['id_ts_return_authorization']),
                    ['authorized_quantity' => (int) $existing['authorized_quantity']]
                );
            }

            $case = $this->repository->findCaseForUpdate($idCase);

            if ($case === null) {
                $this->db->execute('ROLLBACK');

                return self::refuse('case_missing', 'No such cancellation case.');
            }

            /* An authorization is a consequence of an approved decision. One
               issued against an unapproved case would let goods be accepted
               back on nobody's authority (ADR-173). */
            if (!CaseStatus::isApproved((string) $case['case_status'])) {
                $this->db->execute('ROLLBACK');

                return self::refuse('case_not_approved',
                    'A ' . (string) $case['case_status'] . ' case cannot authorize a return.');
            }

            $type = (string) $case['cancellation_type'];

            if (!CancellationType::requiresPhysicalReturn($type)) {
                $this->db->execute('ROLLBACK');

                /* A plain post-consumption cancellation may end with the goods
                   lost. Authorizing a return for it would promise stock that
                   is never coming (ADR-177). */
                return self::refuse('type_expects_no_return',
                    'A ' . $type . ' case does not expect goods to come back.');
            }

            $item = $this->findItem($idFulfillmentItem);

            if ($item === null) {
                $this->db->execute('ROLLBACK');

                return self::refuse('item_missing', 'No such fulfillment item.');
            }

            $consumed = (int) $item['consumed_quantity'];

            if ($consumed <= 0) {
                $this->db->execute('ROLLBACK');

                return self::refuse('nothing_consumed',
                    'Nothing left on that line, so nothing can come back.');
            }

            $alreadyAuthorized = $this->repository->authorizedQuantityForItem($idFulfillmentItem);
            $available = ReversalPolicy::authorizableQuantity($consumed, $alreadyAuthorized);

            if ($quantity > $available) {
                $this->db->execute('ROLLBACK');

                return array_merge(
                    self::refuse('exceeds_consumed', sprintf(
                        '%d unit(s) left on that line and %d are already authorized; %d may still be authorized.',
                        $consumed, $alreadyAuthorized, $available
                    )),
                    ['consumed_quantity' => $consumed,
                     'already_authorized' => $alreadyAuthorized,
                     'authorizable' => $available,
                     'reason' => ReversalPolicy::REASON_EXCEEDS_CONSUMED]
                );
            }

            $id = $this->repository->createAuthorization([
                'code' => $this->repository->nextAuthorizationCode($now),
                'id_ts_cancellation_case' => $idCase,
                'id_order' => (int) $item['id_order'],
                'id_ts_order_fulfillment' => (int) $item['id_ts_order_fulfillment'],
                'id_ts_fulfillment_item' => $idFulfillmentItem,
                'authorization_status' => AuthorizationStatus::AUTHORIZED,
                'authorized_quantity' => $quantity,
                'expires_at' => $expiresAt,
                'authorized_by_employee' => $idEmployee,
                'authorized_at' => $now,
                'operation_key' => $key,
                'payload_hash' => null,
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            if ($id <= 0) {
                $this->db->execute('ROLLBACK');

                return self::refuse('authorization_not_written', 'The authorization could not be written.');
            }

            /* The fingerprint is written after the row exists, so it covers
               the code the database generated. */
            $fresh = $this->repository->findAuthorization($id);
            $this->db->execute(
                'UPDATE `' . _DB_PREFIX_ . ReversalRepository::TABLE_AUTHORIZATION . '`
                 SET `payload_hash` = "' . pSQL(self::payloadHash((array) $fresh)) . '"
                 WHERE `id_ts_return_authorization` = ' . (int) $id
            );

            $this->db->execute('COMMIT');

            return array_merge(
                self::accept('authorized', 'Return authorized.', $id),
                [
                    'authorized_quantity' => $quantity,
                    'consumed_quantity' => $consumed,
                    'remaining_authorizable' => $available - $quantity,
                ]
            );
        } catch (\Throwable $e) {
            $this->db->execute('ROLLBACK');

            return self::refuse('authorization_failed',
                get_class($e) . ': ' . substr($e->getMessage(), 0, 160));
        }
    }

    /**
     * Expire an authorization whose window has passed.
     *
     * TOUCHES NO STOCK. Expiry withdraws permission; permission was never
     * stock in the first place (ADR-174).
     *
     * @return array<string, mixed>
     */
    public function expire(int $idAuthorization): array
    {
        $authorization = $this->repository->findAuthorization($idAuthorization);

        if ($authorization === null) {
            return self::refuse('authorization_missing', 'No such authorization.');
        }

        $expiresAt = (string) $authorization['expires_at'];

        if ($expiresAt === '') {
            return self::refuse('no_expiry', 'That authorization has no expiry date.', $idAuthorization);
        }

        if (strtotime($expiresAt) > strtotime($this->clock->now())) {
            return self::refuse('not_yet_expired',
                'That authorization is valid until ' . $expiresAt . '.', $idAuthorization);
        }

        $now = $this->clock->now();

        return $this->repository->transitionAuthorization($idAuthorization,
            (string) $authorization['authorization_status'], AuthorizationStatus::EXPIRED,
            ['updated_at' => $now])
            ? self::accept('expired', 'Authorization expired. No stock was affected.', $idAuthorization)
            : self::refuse('not_expirable',
                'A ' . (string) $authorization['authorization_status'] . ' authorization cannot expire.',
                $idAuthorization);
    }

    /**
     * Recompute an authorization's status from what has actually come back.
     *
     * @return array<string, mixed>
     */
    public function refreshStatus(int $idAuthorization): array
    {
        $authorization = $this->repository->findAuthorization($idAuthorization);

        if ($authorization === null) {
            return self::refuse('authorization_missing', 'No such authorization.');
        }

        $status = (string) $authorization['authorization_status'];

        if (!AuthorizationStatus::acceptsReceipt($status)) {
            return self::accept('status_final', 'That authorization is no longer receiving.', $idAuthorization);
        }

        $received = $this->repository->receivedQuantityForAuthorization($idAuthorization);
        $derived = AuthorizationStatus::derive((int) $authorization['authorized_quantity'], $received);

        if ($derived !== $status) {
            $this->repository->transitionAuthorization($idAuthorization, $status, $derived,
                ['updated_at' => $this->clock->now()]);
        }

        return array_merge(
            self::accept('status_refreshed', 'Authorization status recomputed.', $idAuthorization),
            ['authorization_status' => $derived, 'received_quantity' => $received,
             'authorized_quantity' => (int) $authorization['authorized_quantity']]
        );
    }

    /**
     * A fulfillment item with the order behind it.
     *
     * @return array<string, mixed>|null
     */
    private function findItem(int $idFulfillmentItem): ?array
    {
        $rows = $this->db->executeS(
            'SELECT fi.*, f.`id_order`, f.`id_ts_sales_point`
             FROM `' . _DB_PREFIX_ . 'ts_fulfillment_item` fi
             JOIN `' . _DB_PREFIX_ . 'ts_order_fulfillment` f
                 ON f.`id_ts_order_fulfillment` = fi.`id_ts_order_fulfillment`
             WHERE fi.`id_ts_fulfillment_item` = ' . (int) $idFulfillmentItem . '
             FOR UPDATE'
        );

        return is_array($rows) && $rows !== [] ? $rows[0] : null;
    }

    /** @return array<string, mixed> */
    private static function accept(string $code, string $message, int $id): array
    {
        return [
            'ok' => true, 'code' => $code, 'message' => $message,
            'id_ts_return_authorization' => $id,
            'policy_version' => ReversalPolicy::VERSION,
            /* The whole point of the file, said on every result. */
            'ledger_changed' => false, 'stock_created' => 0,
            'money_moved' => false, 'refund_executed' => false,
        ];
    }

    /** @return array<string, mixed> */
    private static function refuse(string $code, string $message, int $id = 0): array
    {
        return [
            'ok' => false, 'code' => $code, 'message' => $message,
            'id_ts_return_authorization' => $id,
            'policy_version' => ReversalPolicy::VERSION,
            'ledger_changed' => false, 'stock_created' => 0,
            'money_moved' => false, 'refund_executed' => false,
        ];
    }
}
