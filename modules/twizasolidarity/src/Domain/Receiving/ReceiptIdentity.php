<?php
/**
 * TWIZA Solidarity — the identity of everything a receipt commit creates.
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  DERIVED, NEVER GENERATED.                                              │
 * │                                                                         │
 * │  A batch code and a movement key are computed from the session, the      │
 * │  line and the disposition — three things that do not change. So a        │
 * │  replayed commit computes the SAME strings, finds the work already       │
 * │  done, and returns it instead of doing it twice (ADR-082).               │
 * │                                                                         │
 * │  Nothing here reads the clock or a random source. A timestamp would      │
 * │  change on the retry and defeat the entire mechanism — the same trap     │
 * │  the ledger's idempotency keys avoid (ADR-057).                          │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Solidarity\Domain\Receiving;

use Twiza\Solidarity\Domain\Stock\IdempotencyKey;

final class ReceiptIdentity
{
    /** Every receipt operation key starts here, so the ledger is greppable. */
    public const OPERATION_PREFIX = 'receipt:';

    /** Batch codes carry this, so a received batch is recognisable at a glance. */
    public const BATCH_PREFIX = 'RCV';

    /** `ts_stock_batch`.`code` is bounded; keep well inside it. */
    public const BATCH_CODE_MAX = 64;

    /**
     * The operation identity of one committed session.
     *
     * Built from the session's own idempotency key, which the operator (or the
     * form) supplies once when the session is started and which never changes
     * afterwards.
     */
    public static function operationKey(string $sessionKey): string
    {
        return self::OPERATION_PREFIX . trim($sessionKey);
    }

    /**
     * The idempotency key of the `receipt_in` movement for one disposition.
     *
     * Session + line + disposition. Two dispositions on the same line are two
     * different movements and must not collide; the same disposition replayed
     * is the same movement and must.
     */
    public static function movementKey(string $sessionKey, int $idLine, string $disposition): string
    {
        return IdempotencyKey::derive(
            self::operationKey($sessionKey),
            'l' . $idLine . '.' . $disposition
        );
    }

    /**
     * The correlation key tying every movement of one commit together.
     *
     * A commit posts several movements — one per stocked disposition — and
     * they belong together the way the two sides of a transfer do.
     */
    public static function correlationKey(string $sessionKey): string
    {
        return self::operationKey($sessionKey);
    }

    /**
     * The code of the batch created for one disposition.
     *
     * Readable at the front — a human reading `ts_stock_batch` should be able
     * to tell where the goods came from — and made unique at the back by a
     * hash of the full material, so two sessions cannot collide even if their
     * codes are similar after truncation.
     *
     * @param string $shipmentCode the shipment's own code
     * @param string $sessionCode  the receiving session's code
     */
    public static function batchCode(
        string $shipmentCode,
        string $sessionCode,
        int $idShipmentItem,
        string $disposition
    ): string {
        $material = implode('|', [
            trim($shipmentCode),
            trim($sessionCode),
            (string) $idShipmentItem,
            $disposition,
        ]);

        $suffix = strtoupper(substr(hash('sha256', $material), 0, 10));
        $marker = strtoupper(substr($disposition, 0, 1));

        $readable = self::sanitise($shipmentCode);
        $prefix = self::BATCH_PREFIX . '-' . $readable . '-' . $marker . '-';

        /* Trim the readable part, never the hash: the hash is what makes the
           code unique, and a truncated hash is a collision waiting to happen. */
        $budget = self::BATCH_CODE_MAX - strlen(self::BATCH_PREFIX . '--' . $marker . '-' . $suffix) - 1;

        if ($budget < 1) {
            return self::BATCH_PREFIX . '-' . $marker . '-' . $suffix;
        }

        if (strlen($readable) > $budget) {
            $readable = substr($readable, 0, $budget);
            $prefix = self::BATCH_PREFIX . '-' . $readable . '-' . $marker . '-';
        }

        return $prefix . $suffix;
    }

    /**
     * Does this batch code belong to a receipt?
     *
     * Used by the diagnostics, which must be able to tell a received batch
     * from an administratively opened one without joining four tables.
     */
    public static function isReceiptBatchCode(?string $code): bool
    {
        return $code !== null && strpos($code, self::BATCH_PREFIX . '-') === 0;
    }

    /** Uppercase, and only characters a batch code is allowed to contain. */
    private static function sanitise(string $value): string
    {
        $value = strtoupper(trim($value));
        $value = preg_replace('/[^A-Z0-9]+/', '', $value);

        return (string) $value;
    }
}
