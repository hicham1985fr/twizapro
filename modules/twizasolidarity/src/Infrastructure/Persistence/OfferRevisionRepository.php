<?php
/**
 * TWIZA Solidarity — reading and writing cooperative offer revisions.
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  EVERY METHOD TAKES THE COOPERATIVE FIRST, AND NONE OF THEM DEFAULTS   │
 * │  IT. The tenant cannot be forgotten, because there is no signature     │
 * │  that omits it (the SSP-2 rule, topic 597).                            │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * This repository writes exactly one table. It never touches
 * `ts_cooperative_product_offer`, and it never reaches `OfferRepository`,
 * whose `save()` writes the whole offer row including `status`,
 * `eligibility_status` and `active` (ADR-215).
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Solidarity\Infrastructure\Persistence;

use Twiza\Solidarity\Domain\Offer\OfferLeadTime;
use Twiza\Solidarity\Domain\Offer\OfferRevisionStatus;
use Twiza\Solidarity\Domain\Offer\OfferValidator;

class OfferRevisionRepository
{
    public const TABLE = 'ts_cooperative_product_offer_revision';

    /** MySQL's duplicate-key error. The pending-revision index raises it. */
    public const ERROR_DUPLICATE = 1062;

    /** @var \Db */
    private $db;

    public function __construct(?\Db $db = null)
    {
        $this->db = $db ?: \Db::getInstance();
    }

    private function t(string $table): string
    {
        return _DB_PREFIX_ . $table;
    }

    /* ═══════════════════════════ Reads ═══════════════════════════ */

    /**
     * One revision, scoped to its cooperative.
     *
     * The id may come from a request; the cooperative may not. A row owned by
     * somebody else is not "forbidden" here, it is simply not found — the
     * caller can then refuse without confirming that another tenant's row
     * exists.
     *
     * @return array<string, mixed>|null
     */
    public function find(int $idCooperative, int $idRevision): ?array
    {
        if ($idCooperative <= 0 || $idRevision <= 0) {
            return null;
        }

        $rows = $this->db->executeS(
            'SELECT * FROM `' . $this->t(self::TABLE) . '`
             WHERE `id_ts_offer_revision` = ' . (int) $idRevision . '
               AND `id_ts_cooperative` = ' . (int) $idCooperative
        );

        return is_array($rows) && $rows !== [] ? $rows[0] : null;
    }

    /**
     * The one revision still occupying an offer's pending slot, if any.
     *
     * @return array<string, mixed>|null
     */
    public function pendingForOffer(int $idCooperative, int $idOffer): ?array
    {
        if ($idCooperative <= 0 || $idOffer <= 0) {
            return null;
        }

        $rows = $this->db->executeS(
            'SELECT * FROM `' . $this->t(self::TABLE) . '`
             WHERE `id_ts_cooperative_product_offer` = ' . (int) $idOffer . '
               AND `id_ts_cooperative` = ' . (int) $idCooperative . '
               AND `revision_status` IN (' . $this->quotedNonTerminal() . ')
             ORDER BY `id_ts_offer_revision` DESC'
        );

        return is_array($rows) && $rows !== [] ? $rows[0] : null;
    }

    /**
     * Every revision of one offer, newest first — the cooperative's history.
     *
     * @return array<int, array<string, mixed>>
     */
    public function historyForOffer(int $idCooperative, int $idOffer, int $limit = 20): array
    {
        if ($idCooperative <= 0 || $idOffer <= 0) {
            return [];
        }

        $rows = $this->db->executeS(
            'SELECT * FROM `' . $this->t(self::TABLE) . '`
             WHERE `id_ts_cooperative_product_offer` = ' . (int) $idOffer . '
               AND `id_ts_cooperative` = ' . (int) $idCooperative . '
             ORDER BY `id_ts_offer_revision` DESC
             LIMIT ' . max(1, min(100, $limit))
        );

        return is_array($rows) ? $rows : [];
    }

    /**
     * Every revision of a cooperative, for its space.
     *
     * @return array<int, array<string, mixed>>
     */
    public function listForCooperative(int $idCooperative, int $limit = 50): array
    {
        if ($idCooperative <= 0) {
            return [];
        }

        $rows = $this->db->executeS(
            'SELECT * FROM `' . $this->t(self::TABLE) . '`
             WHERE `id_ts_cooperative` = ' . (int) $idCooperative . '
             ORDER BY `id_ts_offer_revision` DESC
             LIMIT ' . max(1, min(200, $limit))
        );

        return is_array($rows) ? $rows : [];
    }

    /**
     * The base offer, scoped to the tenant, with only what a revision needs.
     *
     * Deliberately here rather than through `OfferRepository`: that class is
     * the employee-facing one, and a customer-facing path must not acquire a
     * reference to it (ADR-215).
     *
     * @return array<string, mixed>|null
     */
    public function findBaseOffer(int $idCooperative, int $idOffer): ?array
    {
        if ($idCooperative <= 0 || $idOffer <= 0) {
            return null;
        }

        $rows = $this->db->executeS(
            'SELECT `id_ts_cooperative_product_offer`, `code`, `id_ts_cooperative`,
                    `id_product`, `id_product_attribute`,
                    `purchase_price`, `currency_iso`,
                    `minimum_quantity`, `maximum_quantity`,
                    `preparation_days_min`, `preparation_days_max`,
                    `production_capacity_quantity`, `production_capacity_period`,
                    `default_supply_mode`, `fulfilment_execution_mode`,
                    `status`, `eligibility_status`, `active`,
                    `created_at`, `updated_at`
             FROM `' . $this->t(OfferRepository::TABLE) . '`
             WHERE `id_ts_cooperative_product_offer` = ' . (int) $idOffer . '
               AND `id_ts_cooperative` = ' . (int) $idCooperative
        );

        return is_array($rows) && $rows !== [] ? $rows[0] : null;
    }

    /** @return array<int, array<string, mixed>> */
    public function offersOfCooperative(int $idCooperative): array
    {
        if ($idCooperative <= 0) {
            return [];
        }

        $rows = $this->db->executeS(
            'SELECT `id_ts_cooperative_product_offer`, `code`, `status`, `active`
             FROM `' . $this->t(OfferRepository::TABLE) . '`
             WHERE `id_ts_cooperative` = ' . (int) $idCooperative . '
             ORDER BY `code` ASC'
        );

        return is_array($rows) ? $rows : [];
    }

    /* ═══════════════════════════ Writes ═══════════════════════════ */

    /**
     * Create a draft revision.
     *
     * Returns the new id, 0 on failure, or -1 when the offer already has a
     * pending revision — the database's answer, not a check made before it.
     * The service turns -1 into a sentence; a check-then-insert would let two
     * simultaneous requests both pass the check.
     *
     * @param array<string, mixed> $terms the eight revisable fields, validated
     */
    public function createDraft(
        int $idCooperative,
        int $idOffer,
        array $terms,
        string $baseFingerprint,
        int $idCustomer
    ): int {
        if ($idCooperative <= 0 || $idOffer <= 0 || $idCustomer <= 0 || strlen($baseFingerprint) !== 64) {
            return 0;
        }

        $now = date('Y-m-d H:i:s');
        $row = $this->termColumns($terms);

        $row['code'] = pSQL($this->nextCode());
        $row['id_ts_cooperative_product_offer'] = (int) $idOffer;
        $row['id_ts_cooperative'] = (int) $idCooperative;
        $row['revision_status'] = OfferRevisionStatus::DRAFT;
        $row['base_fingerprint'] = pSQL($baseFingerprint);
        $row['created_by_customer'] = (int) $idCustomer;
        $row['created_at'] = $now;
        $row['updated_at'] = $now;

        try {
            /* $null_values = true: without it PrestaShop writes '' for a PHP
               null, an INT column reads that back as 0, and an absent maximum
               quantity would become "maximum below minimum". The same defect
               SSP-1 hit on `revoked_at` (ADR-098 lineage). */
            $ok = $this->db->insert(self::TABLE, $row, true);
        } catch (\Throwable $e) {
            return $this->isDuplicate($e->getMessage()) ? -1 : 0;
        }

        if ($ok === false) {
            return $this->isDuplicate((string) $this->db->getMsgError()) ? -1 : 0;
        }

        return (int) $this->db->Insert_ID();
    }

    /**
     * Rewrite a draft's terms.
     *
     * The status is re-checked in the WHERE clause, so a revision submitted
     * between the read and the write is not edited. It is the smallest form of
     * the same idea the offer writer expresses with `FOR UPDATE`.
     *
     * @param array<string, mixed> $terms
     */
    public function updateDraft(int $idCooperative, int $idRevision, array $terms): bool
    {
        if ($idCooperative <= 0 || $idRevision <= 0) {
            return false;
        }

        $row = $this->termColumns($terms);
        $row['updated_at'] = date('Y-m-d H:i:s');

        return (bool) $this->db->update(
            self::TABLE,
            $row,
            '`id_ts_offer_revision` = ' . (int) $idRevision
                . ' AND `id_ts_cooperative` = ' . (int) $idCooperative
                . ' AND `revision_status` = \'' . pSQL(OfferRevisionStatus::DRAFT) . '\'',
            0,
            true
        );
    }

    /**
     * Move a revision between states, refusing anything the machine forbids.
     *
     * The expected CURRENT status is part of the WHERE clause, which makes the
     * transition atomic: two withdrawals of the same revision cannot both
     * succeed, and the loser is told so rather than silently duplicating an
     * audit event.
     *
     * @param array<string, mixed> $extra columns to set alongside the status
     */
    public function transition(
        int $idCooperative,
        int $idRevision,
        string $from,
        string $to,
        array $extra = []
    ): bool {
        if ($idCooperative <= 0 || $idRevision <= 0) {
            return false;
        }

        if (!OfferRevisionStatus::canTransition($from, $to)) {
            return false;
        }

        $row = ['revision_status' => pSQL($to), 'updated_at' => date('Y-m-d H:i:s')];

        foreach ($extra as $column => $value) {
            /* A closed list. This method must never become a way to write an
               arbitrary column of a revision. */
            if (!in_array($column, ['submitted_by_customer', 'submitted_at', 'withdrawn_at'], true)) {
                continue;
            }

            $row[$column] = $value === null ? null : pSQL((string) $value);
        }

        return (bool) $this->db->update(
            self::TABLE,
            $row,
            '`id_ts_offer_revision` = ' . (int) $idRevision
                . ' AND `id_ts_cooperative` = ' . (int) $idCooperative
                . ' AND `revision_status` = \'' . pSQL($from) . '\'',
            0,
            true
        );
    }

    /* ═══════════════════════════ Fixtures ═══════════════════════════ */

    /**
     * Remove a TEST revision. Verification harnesses only.
     *
     * Named so it can never be mistaken for an operator-facing delete: there
     * is none, because a revision is evidence of what a cooperative asked for.
     */
    public function deleteFixture(int $idRevision, string $codePrefix): bool
    {
        if ($idRevision <= 0 || $codePrefix === '') {
            return false;
        }

        /* `Db::delete()`, not a hand-written statement: topic 9 forbids a raw
           destructive statement anywhere outside `SchemaInstaller`, and it is
           right to — a fixture cleaner is exactly the kind of code that grows
           a WHERE clause somebody later widens. */
        return (bool) $this->db->delete(
            self::TABLE,
            '`id_ts_offer_revision` = ' . (int) $idRevision
                . ' AND `code` LIKE \'' . pSQL($codePrefix) . '%\''
        );
    }

    /** @return array<int, array<string, mixed>> */
    public function listFixtures(string $codePrefix): array
    {
        if ($codePrefix === '') {
            return [];
        }

        $rows = $this->db->executeS(
            'SELECT * FROM `' . $this->t(self::TABLE) . '`
             WHERE `code` LIKE \'' . pSQL($codePrefix) . '%\'
             ORDER BY `id_ts_offer_revision` ASC'
        );

        return is_array($rows) ? $rows : [];
    }

    /* ═══════════════════════════ Internals ═══════════════════════════ */

    /**
     * The eight term columns, and only those.
     *
     * This is where mass assignment dies. A caller may hand over a whole
     * `$_POST`; nothing outside this list reaches SQL, so `status`,
     * `active`, `eligibility_status`, `id_product` and `id_ts_cooperative`
     * cannot be written by a form however they are spelled.
     *
     * @param array<string, mixed> $terms
     *
     * @return array<string, mixed>
     */
    private function termColumns(array $terms): array
    {
        return [
            'purchase_price' => OfferValidator::formatPrice($terms['purchase_price'] ?? 0),
            'minimum_quantity' => max(1, (int) ($terms['minimum_quantity'] ?? 1)),
            'maximum_quantity' => self::nullableInt($terms['maximum_quantity'] ?? null),
            'preparation_days_min' => OfferLeadTime::toStorage($terms['preparation_days_min'] ?? null),
            'preparation_days_max' => OfferLeadTime::toStorage($terms['preparation_days_max'] ?? null),
            'production_capacity_quantity' => self::nullableInt($terms['production_capacity_quantity'] ?? null),
            'production_capacity_period' => self::nullableString($terms['production_capacity_period'] ?? null),
            'default_supply_mode' => pSQL((string) ($terms['default_supply_mode'] ?? '')),

            /* NULL survives as NULL. An undeclared execution mode must not
               become the empty string, or a revision would propose a value
               outside the vocabulary and the validator would refuse a form
               the seller filled in correctly. */
            'fulfilment_execution_mode' => self::nullableString($terms['fulfilment_execution_mode'] ?? null),
        ];
    }

    /**
     * NULL survives; zero survives; and they never become each other.
     *
     * @param mixed $value
     */
    private static function nullableInt($value): ?int
    {
        return ($value === null || $value === '') ? null : (int) $value;
    }

    /** @param mixed $value */
    private static function nullableString($value): ?string
    {
        return ($value === null || $value === '') ? null : pSQL((string) $value);
    }

    private function quotedNonTerminal(): string
    {
        return implode(',', array_map(static function (string $status): string {
            return '\'' . pSQL($status) . '\'';
        }, OfferRevisionStatus::nonTerminal()));
    }

    private function isDuplicate(string $message): bool
    {
        return strpos($message, (string) self::ERROR_DUPLICATE) !== false
            || stripos($message, 'duplicate entry') !== false;
    }

    /**
     * A readable, unique code.
     *
     * The same shape the rest of the module uses: a prefix, the date and a
     * short random tail, so an operator reading a log can tell what a code
     * refers to without a lookup.
     */
    private function nextCode(): string
    {
        do {
            $code = 'REV-' . date('Ymd') . '-' . strtoupper(substr(md5(uniqid('', true)), 0, 6));
            $taken = $this->db->executeS(
                'SELECT `id_ts_offer_revision` FROM `' . $this->t(self::TABLE) . '`
                 WHERE `code` = \'' . pSQL($code) . '\''
            );
        } while (is_array($taken) && $taken !== []);

        return $code;
    }
}
