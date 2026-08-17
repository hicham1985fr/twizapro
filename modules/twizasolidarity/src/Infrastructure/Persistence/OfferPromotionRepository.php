<?php
/**
 * TWIZA Solidarity — the only writer that may promote proposed terms.
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  EMPLOYEE-SIDE ONLY, AND DELIBERATELY A SEPARATE CLASS.                │
 * │                                                                         │
 * │  `OfferRevisionRepository` is reachable from the cooperative's own      │
 * │  page. If promotion lived there, one mutation inside the write service  │
 * │  would put an offer-writing method one call away from a customer        │
 * │  request. It lives here instead, and a diagnostic asserts that no       │
 * │  customer-facing file names this class (ADR-215, ADR-218).              │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * WHY NOT `OfferRepository::save()`
 *
 * Because it writes the whole row from its argument — `status`,
 * `eligibility_status`, `active`, the product, the cooperative and the code
 * included. It is correct for the back-office form, where an employee is
 * editing all of those on purpose. A promotion is editing exactly eight
 * columns, and the difference between "eight columns" and "every column" is
 * the difference between a term change and an approval that silently
 * reactivates a suspended offer.
 *
 * THE COLUMN LIST BELOW IS THE GUARANTEE. It is written out, not derived from
 * the caller's array, so a payload can carry anything at all and still reach
 * nothing else.
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Solidarity\Infrastructure\Persistence;

use Twiza\Solidarity\Domain\Offer\OfferLeadTime;
use Twiza\Solidarity\Domain\Offer\OfferTermsFingerprint;
use Twiza\Solidarity\Domain\Offer\OfferValidator;

class OfferPromotionRepository
{
    /** @var \Db */
    private $db;

    public function __construct(?\Db $db = null)
    {
        $this->db = $db ?: \Db::getInstance();
    }

    /**
     * The eight columns a promotion may write, and no others.
     *
     * Identical to `OfferTermsFingerprint::fields()` on purpose: a column that
     * could be promoted but not fingerprinted could be overwritten by a stale
     * revision without the staleness ever being detected. A test holds the two
     * lists against each other.
     *
     * @return string[]
     */
    public static function promotableColumns(): array
    {
        return OfferTermsFingerprint::fields();
    }

    /**
     * Columns a promotion must never touch, named so a test can assert it.
     *
     * @return string[]
     */
    public static function protectedColumns(): array
    {
        return [
            'id_ts_cooperative_product_offer', 'code', 'id_ts_cooperative',
            'id_product', 'id_product_attribute', 'currency_iso',
            'status', 'eligibility_status', 'active', 'notes_internal', 'created_at',
        ];
    }

    /* ═══════════════════════════ Reads ═══════════════════════════ */

    /**
     * One revision, by id, with no tenant scope.
     *
     * The back office is not tenant-scoped: an employee reviews every
     * cooperative's proposals, which is the whole job. That is exactly why the
     * unscoped read lives HERE and not on `OfferRevisionRepository`, whose
     * every method takes a cooperative first precisely so a customer-facing
     * caller cannot forget one (ADR-215).
     *
     * @return array<string, mixed>|null
     */
    public function findRevision(int $idRevision): ?array
    {
        if ($idRevision <= 0) {
            return null;
        }

        $rows = $this->db->executeS(
            'SELECT * FROM `' . _DB_PREFIX_ . OfferRevisionRepository::TABLE . '`
             WHERE `id_ts_offer_revision` = ' . (int) $idRevision
        );

        return is_array($rows) && $rows !== [] ? $rows[0] : null;
    }

    /**
     * One offer, by id, with no tenant scope. Employee side only.
     *
     * @return array<string, mixed>|null
     */
    public function findOffer(int $idOffer): ?array
    {
        if ($idOffer <= 0) {
            return null;
        }

        $rows = $this->db->executeS(
            'SELECT * FROM `' . _DB_PREFIX_ . OfferRepository::TABLE . '`
             WHERE `id_ts_cooperative_product_offer` = ' . (int) $idOffer
        );

        return is_array($rows) && $rows !== [] ? $rows[0] : null;
    }

    /**
     * Revisions awaiting a decision, newest first — the reviewer's queue.
     *
     * @return array<int, array<string, mixed>>
     */
    public function submittedQueue(int $limit = 100): array
    {
        $rows = $this->db->executeS(
            'SELECT r.*, o.`code` AS `offer_code`, o.`id_product`, o.`status` AS `offer_status`,
                    o.`purchase_price` AS `offer_price`, o.`currency_iso`,
                    c.`code` AS `cooperative_code`
             FROM `' . _DB_PREFIX_ . OfferRevisionRepository::TABLE . '` r
             LEFT JOIN `' . _DB_PREFIX_ . OfferRepository::TABLE . '` o
                 ON o.`id_ts_cooperative_product_offer` = r.`id_ts_cooperative_product_offer`
             LEFT JOIN `' . _DB_PREFIX_ . 'ts_cooperative` c
                 ON c.`id_ts_cooperative` = r.`id_ts_cooperative`
             ORDER BY FIELD(r.`revision_status`, \'submitted\', \'draft\') DESC,
                      r.`id_ts_offer_revision` DESC
             LIMIT ' . max(1, min(500, $limit))
        );

        return is_array($rows) ? $rows : [];
    }

    /* ═══════════════════════════ Locks ═══════════════════════════ */

    /**
     * Lock the offer row for update and return it.
     *
     * `executeS()`, not `getRow()`: PrestaShop appends `LIMIT 1`, which is a
     * syntax error after `FOR UPDATE` (ADR-118). Called INSIDE the review
     * transaction — the fingerprint that decides whether a promotion may
     * happen is recomputed from this row and no other.
     *
     * @return array<string, mixed>|null
     */
    public function lockOffer(int $idOffer): ?array
    {
        if ($idOffer <= 0) {
            return null;
        }

        $rows = $this->db->executeS(
            'SELECT * FROM `' . _DB_PREFIX_ . OfferRepository::TABLE . '`
             WHERE `id_ts_cooperative_product_offer` = ' . (int) $idOffer . ' FOR UPDATE'
        );

        return is_array($rows) && $rows !== [] ? $rows[0] : null;
    }

    /**
     * Lock the revision row for update and return it.
     *
     * Locked BEFORE the offer, ascending by conceptual dependency: the
     * revision is what the reviewer named, the offer is what it points at.
     * Every writer in this module takes locks in one documented order so two
     * transactions cannot hold half of each other's rows (ADR-059).
     *
     * @return array<string, mixed>|null
     */
    public function lockRevision(int $idRevision): ?array
    {
        if ($idRevision <= 0) {
            return null;
        }

        $rows = $this->db->executeS(
            'SELECT * FROM `' . _DB_PREFIX_ . OfferRevisionRepository::TABLE . '`
             WHERE `id_ts_offer_revision` = ' . (int) $idRevision . ' FOR UPDATE'
        );

        return is_array($rows) && $rows !== [] ? $rows[0] : null;
    }

    /**
     * Write the eight terms onto the offer. Nothing else.
     *
     * Takes the REVISION ROW, not a caller-built array, so the values written
     * are the ones the cooperative submitted and TWIZA is looking at — not
     * something a form re-sent alongside the decision.
     *
     * @param array<string, mixed> $revision
     */
    public function promoteTerms(int $idOffer, array $revision): bool
    {
        if ($idOffer <= 0) {
            return false;
        }

        $row = [
            'purchase_price' => OfferValidator::formatPrice($revision['purchase_price'] ?? 0),
            'minimum_quantity' => max(1, (int) ($revision['minimum_quantity'] ?? 1)),
            'maximum_quantity' => self::nullableInt($revision['maximum_quantity'] ?? null),
            'preparation_days_min' => OfferLeadTime::toStorage($revision['preparation_days_min'] ?? null),
            'preparation_days_max' => OfferLeadTime::toStorage($revision['preparation_days_max'] ?? null),
            'production_capacity_quantity' => self::nullableInt($revision['production_capacity_quantity'] ?? null),
            'production_capacity_period' => self::nullableString($revision['production_capacity_period'] ?? null),
            'default_supply_mode' => pSQL((string) ($revision['default_supply_mode'] ?? '')),

            /* Promoted in the SAME update as everything else, so an
               approval never lands half-applied — the offer cannot end up
               carrying yesterday's execution mode with today's price. */
            'fulfilment_execution_mode' => self::nullableString($revision['fulfilment_execution_mode'] ?? null),
            'updated_at' => date('Y-m-d H:i:s'),
        ];

        /* $null_values = true: without it PrestaShop writes '' for a PHP null
           and an INT column reads that back as 0 — an absent maximum quantity
           would be promoted as "maximum below minimum". */
        return (bool) $this->db->update(
            OfferRepository::TABLE,
            $row,
            '`id_ts_cooperative_product_offer` = ' . (int) $idOffer,
            0,
            true
        );
    }

    /**
     * Journal an operational price transition.
     *
     * The actor is the EMPLOYEE who approved it, and that is truthful: the
     * cooperative proposed a number, and the price became operational because
     * a named employee said so. `ActorType` is not widened (ADR-204, ADR-217).
     *
     * `$idRevision` is provenance, not identity — it says which proposal this
     * transition came from. Rows written before SSP-4, and rows written by the
     * back-office form, leave it NULL and stay legible.
     */
    public function appendPriceHistory(
        int $idOffer,
        ?string $oldPrice,
        string $newPrice,
        string $currency,
        int $idEmployee,
        ?int $idRevision,
        string $reason
    ): bool {
        if ($idOffer <= 0 || $idEmployee <= 0) {
            return false;
        }

        return (bool) $this->db->insert(
            OfferRepository::TABLE_PRICE_HISTORY,
            [
                'id_ts_cooperative_product_offer' => (int) $idOffer,
                'old_price' => $oldPrice === null ? null : OfferValidator::formatPrice($oldPrice),
                'new_price' => OfferValidator::formatPrice($newPrice),
                'currency_iso' => pSQL(strtoupper($currency)),
                'changed_by_employee' => (int) $idEmployee,
                'id_ts_offer_revision' => $idRevision === null ? null : (int) $idRevision,
                'reason' => $reason === '' ? null : pSQL($reason),
                'changed_at' => date('Y-m-d H:i:s'),
            ],
            true
        );
    }

    /**
     * Close a revision with a decision.
     *
     * The expected current status is part of the WHERE clause, so a revision
     * that somebody else decided between the lock and this statement is not
     * overwritten — the loser writes nothing and is told the decision already
     * exists. `decided_by_employee` and `decided_at` are therefore written
     * exactly once, by whoever got there first (ADR-218).
     */
    public function recordDecision(
        int $idRevision,
        string $fromStatus,
        string $toStatus,
        int $idEmployee,
        string $reason
    ): bool {
        if ($idRevision <= 0 || $idEmployee <= 0) {
            return false;
        }

        return (bool) $this->db->update(
            OfferRevisionRepository::TABLE,
            [
                'revision_status' => pSQL($toStatus),
                'decided_by_employee' => (int) $idEmployee,
                'decided_at' => date('Y-m-d H:i:s'),
                'decision_reason' => pSQL($reason),
                'updated_at' => date('Y-m-d H:i:s'),
            ],
            '`id_ts_offer_revision` = ' . (int) $idRevision
                . ' AND `revision_status` = \'' . pSQL($fromStatus) . '\'',
            0,
            true
        );
    }

    /* ═══════════════════════ Transaction control ═══════════════════════ */

    public function begin(): void
    {
        $this->db->execute('START TRANSACTION');
    }

    public function commit(): void
    {
        $this->db->execute('COMMIT');
    }

    public function rollback(): void
    {
        $this->db->execute('ROLLBACK');
    }

    /* ═══════════════════════════ Internals ═══════════════════════════ */

    /** @param mixed $value */
    private static function nullableInt($value): ?int
    {
        return ($value === null || $value === '') ? null : (int) $value;
    }

    /** @param mixed $value */
    private static function nullableString($value): ?string
    {
        return ($value === null || $value === '') ? null : pSQL((string) $value);
    }
}
