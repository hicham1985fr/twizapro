<?php
/**
 * TWIZA Solidarity — idempotency for ledger writes.
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  A RETRIED REQUEST MUST NOT MOVE STOCK TWICE.                           │
 * │                                                                         │
 * │  The store's own order path has no idempotency guard (risk R2 from P0):  │
 * │  a double-submitted form creates two orders today. Once stock hangs off  │
 * │  that path, a double submit would consume stock twice. The ledger        │
 * │  therefore refuses to record the same operation more than once, and it   │
 * │  refuses at the DATABASE, not in PHP: `idempotency_key` is UNIQUE, so    │
 * │  two concurrent inserts cannot both win (ADR-057).                       │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * A key must be **stable** — the same logical operation must produce the same
 * key on every retry — which is why a timestamp alone is forbidden: it changes
 * on the retry and defeats the whole mechanism.
 *
 * The `payload_fingerprint` sits beside it. Same key + same payload is a
 * genuine retry and returns the existing movement. Same key + DIFFERENT
 * payload is a programming error or an attack, and is refused loudly.
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Solidarity\Domain\Stock;

final class IdempotencyKey
{
    public const MAX_LENGTH = 128;
    public const MIN_LENGTH = 8;

    /** Printable, unambiguous, safe to put in a URL or a log line. */
    public const PATTERN = '/^[A-Za-z0-9][A-Za-z0-9._:-]{7,127}$/';

    /**
     * The correlation key of a transfer correction starts with this.
     *
     * Both the service that writes corrections and the SQL that audits them
     * read it from here, so they cannot drift apart (ADR-065).
     */
    public const TRANSFER_CORRECTION_PREFIX = 'transfer-correction:';

    /**
     * The stable identity of the correction of one transfer.
     *
     * Derived from the ORIGINAL correlation key, never from the clock and
     * never from which side the operator happened to click.
     */
    public static function transferCorrection(string $originalCorrelation): string
    {
        return self::TRANSFER_CORRECTION_PREFIX . trim($originalCorrelation);
    }

    public static function isValid(?string $key): bool
    {
        if ($key === null) {
            return false;
        }

        $key = trim($key);

        return $key !== '' && preg_match(self::PATTERN, $key) === 1;
    }

    /**
     * Derive a per-side key from an operation key.
     *
     * A transfer is one operation that writes two movements, so each side
     * needs its own unique key — but both must be reproducible from the same
     * operation key, or a retry would generate new ones and duplicate.
     */
    public static function derive(string $operationKey, string $side): string
    {
        $derived = trim($operationKey) . ':' . $side;

        if (strlen($derived) <= self::MAX_LENGTH) {
            return $derived;
        }

        /* Too long to keep readable — hash it, but keep a readable prefix so a
           human reading the ledger can still tell what it belongs to. */
        return substr(trim($operationKey), 0, 80) . ':' . substr(hash('sha256', $derived), 0, 32);
    }

    /**
     * A fingerprint of everything that makes this movement what it is.
     *
     * Deliberately EXCLUDES the timestamp and the actor: retrying the same
     * operation a minute later, or from a different session, is still the same
     * operation. Including them would make every retry look like a conflict.
     *
     * @param array<string, mixed> $payload
     */
    public static function fingerprint(array $payload): string
    {
        $material = [
            'batch' => (int) ($payload['id_ts_stock_batch'] ?? 0),
            'location' => (int) ($payload['id_ts_storage_location'] ?? 0),
            'type' => (string) ($payload['movement_type'] ?? ''),
            'delta' => (int) ($payload['quantity_delta'] ?? 0),
            'reverses' => (int) ($payload['reverses_movement_id'] ?? 0),
            'reference_type' => (string) ($payload['reference_type'] ?? ''),
            'reference_id' => (int) ($payload['reference_id'] ?? 0),
            'reference_line_id' => (int) ($payload['reference_line_id'] ?? 0),
        ];

        return hash('sha256', json_encode($material, JSON_UNESCAPED_UNICODE));
    }
}
