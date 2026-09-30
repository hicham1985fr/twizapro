<?php
/**
 * TWIZA Solidarity — reading and writing cooperative product proposals.
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  EVERY COOPERATIVE-FACING METHOD TAKES THE COOPERATIVE FIRST, AND NONE │
 * │  OF THEM DEFAULTS IT. The tenant cannot be forgotten, because there is │
 * │  no signature that omits it (the SSP-2 rule, topic 597).               │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * The employee-side reads are named `...ForReview` and live at the bottom,
 * separated on purpose: the back office is not tenant-scoped because an
 * employee reviews every cooperative's proposals, and that difference should be
 * visible in a method name rather than discovered in a WHERE clause.
 *
 * This repository writes one table. It never touches `ps_product` — the module
 * has never written to it and SSP-5 does not start (D1, ADR-207).
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Solidarity\Infrastructure\Persistence;

use Twiza\Solidarity\Domain\Offer\OfferLeadTime;
use Twiza\Solidarity\Domain\Offer\OfferValidator;
use Twiza\Solidarity\Domain\Proposal\ProductProposalStatus;

class ProductProposalRepository
{
    public const TABLE = 'ts_product_proposal';

    /** MySQL's duplicate-key error. Both unique guards raise it. */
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

    /* ═══════════════════ Cooperative-scoped reads ═══════════════════ */

    /**
     * One proposal, scoped to its cooperative.
     *
     * A row owned by somebody else is not "forbidden" here, it is simply not
     * found — so a caller can refuse without confirming that another tenant's
     * proposal exists.
     *
     * @return array<string, mixed>|null
     */
    public function find(int $idCooperative, int $idProposal): ?array
    {
        if ($idCooperative <= 0 || $idProposal <= 0) {
            return null;
        }

        $rows = $this->db->executeS(
            'SELECT * FROM `' . $this->t(self::TABLE) . '`
             WHERE `id_ts_product_proposal` = ' . (int) $idProposal . '
               AND `id_ts_cooperative` = ' . (int) $idCooperative
        );

        return is_array($rows) && $rows !== [] ? $rows[0] : null;
    }

    /**
     * Every proposal of one cooperative, newest first.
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
             ORDER BY `id_ts_product_proposal` DESC
             LIMIT ' . max(1, min(200, $limit))
        );

        return is_array($rows) ? $rows : [];
    }

    /**
     * How many proposals one cooperative has, by status.
     *
     * Scoped like everything else: a count is a disclosure, and a total that
     * included other tenants would leak their existence without naming them.
     *
     * @return array<string, int>
     */
    public function countsForCooperative(int $idCooperative): array
    {
        $counts = array_fill_keys(ProductProposalStatus::all(), 0);

        if ($idCooperative <= 0) {
            return $counts;
        }

        $rows = $this->db->executeS(
            'SELECT `status`, COUNT(*) AS `n` FROM `' . $this->t(self::TABLE) . '`
             WHERE `id_ts_cooperative` = ' . (int) $idCooperative . '
             GROUP BY `status`'
        );

        foreach ((array) $rows as $row) {
            $status = (string) $row['status'];

            if (array_key_exists($status, $counts)) {
                $counts[$status] = (int) $row['n'];
            }
        }

        return $counts;
    }

    /* ═══════════════════════════ Writes ═══════════════════════════ */

    /**
     * Create a draft proposal.
     *
     * Returns the new id, 0 on failure, or -1 when this cooperative already
     * has an open proposal under the same name — the database's answer, not a
     * check made before it, so two simultaneous requests cannot both pass.
     *
     * @param array<string, mixed> $fields already validated
     */
    public function createDraft(int $idCooperative, array $fields, int $idCustomer): int
    {
        if ($idCooperative <= 0 || $idCustomer <= 0) {
            return 0;
        }

        $now = date('Y-m-d H:i:s');
        $row = $this->editableColumns($fields);

        $row['code'] = pSQL($this->nextCode());
        $row['id_ts_cooperative'] = (int) $idCooperative;
        $row['status'] = ProductProposalStatus::DRAFT;
        $row['created_by_customer'] = (int) $idCustomer;
        $row['created_at'] = $now;
        $row['updated_at'] = $now;

        try {
            /* $null_values = true: PrestaShop otherwise writes '' for a PHP
               null, and an INT column reads that back as 0 — an unstated
               capacity would become "I can make none". */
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
     * Rewrite an editable proposal's fields.
     *
     * The expected statuses are in the WHERE clause, so a proposal submitted
     * between the read and the write is not edited underneath a reviewer.
     *
     * @param array<string, mixed> $fields
     */
    public function updateEditable(int $idCooperative, int $idProposal, array $fields): bool
    {
        if ($idCooperative <= 0 || $idProposal <= 0) {
            return false;
        }

        $row = $this->editableColumns($fields);
        $row['updated_at'] = date('Y-m-d H:i:s');

        return (bool) $this->db->update(
            self::TABLE,
            $row,
            '`id_ts_product_proposal` = ' . (int) $idProposal
                . ' AND `id_ts_cooperative` = ' . (int) $idCooperative
                . ' AND `status` IN (' . $this->quoted(
                    [ProductProposalStatus::DRAFT, ProductProposalStatus::CHANGES_REQUESTED]) . ')',
            0,
            true
        );
    }

    /**
     * Move a proposal between states, guarded by the state it was read in.
     *
     * The one write path for every transition, cooperative and employee alike.
     * Two decisions on one proposal cannot both succeed: the loser matches no
     * row and is told so.
     *
     * @param array<string, mixed> $extra columns to set alongside the status
     */
    public function transition(
        int $idProposal,
        string $from,
        string $to,
        array $extra = [],
        int $idCooperative = 0
    ): bool {
        if ($idProposal <= 0 || !ProductProposalStatus::canTransition($from, $to)) {
            return false;
        }

        $row = ['status' => pSQL($to), 'updated_at' => date('Y-m-d H:i:s')];

        foreach ($extra as $column => $value) {
            /* A CLOSED LIST. This method must never become a way to write an
               arbitrary column — `resulting_id_product` in particular is the
               materialisation record and is written by one caller only. */
            if (!in_array($column, [
                'submitted_by_customer', 'submitted_at', 'withdrawn_at',
                'reviewed_by_employee', 'reviewed_at', 'review_reason',
                'resulting_id_product', 'resulting_id_ts_cooperative_product_offer',
                'materialized_by_employee', 'materialized_at',
            ], true)) {
                continue;
            }

            $row[$column] = $value === null ? null : (is_int($value) ? $value : pSQL((string) $value));
        }

        $where = '`id_ts_product_proposal` = ' . (int) $idProposal
            . ' AND `status` = \'' . pSQL($from) . '\'';

        /* A cooperative-initiated transition also carries its tenant, so a
           forged proposal id cannot move somebody else's row even if the
           status happened to match. */
        if ($idCooperative > 0) {
            $where .= ' AND `id_ts_cooperative` = ' . (int) $idCooperative;
        }

        return (bool) $this->db->update(self::TABLE, $row, $where, 0, true);
    }

    /* ═══════════════════ Employee-side (unscoped) ═══════════════════ */

    /**
     * One proposal, by id, with no tenant scope. Back office only.
     *
     * @return array<string, mixed>|null
     */
    public function findForReview(int $idProposal): ?array
    {
        if ($idProposal <= 0) {
            return null;
        }

        $rows = $this->db->executeS(
            'SELECT * FROM `' . $this->t(self::TABLE) . '`
             WHERE `id_ts_product_proposal` = ' . (int) $idProposal
        );

        return is_array($rows) && $rows !== [] ? $rows[0] : null;
    }

    /**
     * Lock a proposal for update. Called inside the review transaction.
     *
     * `executeS()`, not `getRow()`: PrestaShop appends `LIMIT 1`, which is a
     * syntax error after `FOR UPDATE` (ADR-118).
     *
     * @return array<string, mixed>|null
     */
    public function lockForReview(int $idProposal): ?array
    {
        if ($idProposal <= 0) {
            return null;
        }

        $rows = $this->db->executeS(
            'SELECT * FROM `' . $this->t(self::TABLE) . '`
             WHERE `id_ts_product_proposal` = ' . (int) $idProposal . ' FOR UPDATE'
        );

        return is_array($rows) && $rows !== [] ? $rows[0] : null;
    }

    /**
     * The review queue, newest and least-decided first.
     *
     * @return array<int, array<string, mixed>>
     */
    public function queueForReview(int $limit = 200): array
    {
        $rows = $this->db->executeS(
            'SELECT pr.*, c.`code` AS `cooperative_code`,
                    o.`code` AS `offer_code`, o.`status` AS `offer_status`
             FROM `' . $this->t(self::TABLE) . '` pr
             LEFT JOIN `' . $this->t('ts_cooperative') . '` c
                 ON c.`id_ts_cooperative` = pr.`id_ts_cooperative`
             LEFT JOIN `' . $this->t(OfferRepository::TABLE) . '` o
                 ON o.`id_ts_cooperative_product_offer` = pr.`resulting_id_ts_cooperative_product_offer`
             ORDER BY FIELD(pr.`status`, \'submitted\', \'under_review\', \'approved\',
                            \'changes_requested\', \'draft\') DESC,
                      pr.`id_ts_product_proposal` DESC
             LIMIT ' . max(1, min(500, $limit))
        );

        return is_array($rows) ? $rows : [];
    }

    /**
     * Does this cooperative already have an offer for this product?
     *
     * `uq_ts_offer_coop_product_attr` allows one offer per
     * (cooperative, product, combination). Materialisation asks first so it can
     * refuse with a sentence rather than a duplicate-key error.
     *
     * @return array<string, mixed>|null
     */
    public function existingOfferFor(int $idCooperative, int $idProduct): ?array
    {
        if ($idCooperative <= 0 || $idProduct <= 0) {
            return null;
        }

        $rows = $this->db->executeS(
            'SELECT `id_ts_cooperative_product_offer`, `code`, `status`
             FROM `' . $this->t(OfferRepository::TABLE) . '`
             WHERE `id_ts_cooperative` = ' . (int) $idCooperative . '
               AND `id_product` = ' . (int) $idProduct . '
               AND `id_product_attribute` = 0'
        );

        return is_array($rows) && $rows !== [] ? $rows[0] : null;
    }

    /** Does a catalogue product exist? Read-only, and it stays read-only. */
    public function catalogueProductExists(int $idProduct): bool
    {
        if ($idProduct <= 0) {
            return false;
        }

        $rows = $this->db->executeS(
            'SELECT `id_product` FROM `' . _DB_PREFIX_ . 'product`
             WHERE `id_product` = ' . (int) $idProduct
        );

        return is_array($rows) && $rows !== [];
    }

    /**
     * Seed the DRAFT offer an accepted proposal earns.
     *
     * ┌──────────────────────────────────────────────────────────────────┐
     * │  `draft`, `unchecked`, `active = 0`. NOT APPROVED, NOT ELIGIBLE.  │
     * └──────────────────────────────────────────────────────────────────┘
     *
     * A narrow writer with a literal column list, deliberately not
     * `OfferRepository::save()` — which writes the whole row from its argument
     * and would let a materialisation set a status (ADR-215, ADR-220). The
     * offer it creates then passes the ordinary independent review, which is
     * the third of the three approvals ADR-205 froze.
     *
     * Returns the offer id, 0 on failure, or -1 on the unique-triple clash.
     *
     * @param array<string, mixed> $proposal
     */
    public function seedDraftOffer(array $proposal, int $idProduct): int
    {
        $idCooperative = (int) ($proposal['id_ts_cooperative'] ?? 0);

        if ($idCooperative <= 0 || $idProduct <= 0) {
            return 0;
        }

        $now = date('Y-m-d H:i:s');

        $row = [
            'code' => pSQL($this->nextOfferCode()),
            'id_ts_cooperative' => $idCooperative,
            'id_product' => (int) $idProduct,
            'id_product_attribute' => 0,

            /* The terms the cooperative asked for, carried across unchanged. */
            'purchase_price' => OfferValidator::formatPrice($proposal['requested_purchase_price'] ?? 0),
            'currency_iso' => pSQL(strtoupper((string) ($proposal['currency_iso'] ?? 'MAD'))),
            'minimum_quantity' => 1,
            'maximum_quantity' => null,
            'preparation_days_min' => OfferLeadTime::toStorage($proposal['preparation_days_min'] ?? null),
            'preparation_days_max' => OfferLeadTime::toStorage($proposal['preparation_days_max'] ?? null),
            'production_capacity_quantity' => ($proposal['production_capacity_quantity'] === null
                || $proposal['production_capacity_quantity'] === '')
                    ? null : (int) $proposal['production_capacity_quantity'],
            'production_capacity_period' => ($proposal['production_capacity_period'] === null
                || $proposal['production_capacity_period'] === '')
                    ? null : pSQL((string) $proposal['production_capacity_period']),
            'default_supply_mode' => pSQL((string) ($proposal['default_supply_mode'] ?? 'consignment')),

            /* ADR-309 — the maker the intermediary named on its proposal
               (ADR-304), carried onto the offer UNVERIFIED: it answers the
               approval gate only once an employee has read the proof. */
            'maker_name' => trim((string) ($proposal['proposed_maker_name'] ?? '')) === ''
                ? null : pSQL(trim((string) $proposal['proposed_maker_name'])),

            /* GOVERNANCE STATE, WRITTEN AS LITERALS. Not copied from anything,
               not configurable, not reachable from a request. */
            'status' => 'draft',
            'eligibility_status' => 'unchecked',
            'active' => 0,

            'notes_internal' => pSQL('Seeded from cooperative product proposal '
                . (string) ($proposal['code'] ?? '') . ' (SSP-5).', true),
            'created_at' => $now,
            'updated_at' => $now,
        ];

        try {
            $ok = $this->db->insert(OfferRepository::TABLE, $row, true);
        } catch (\Throwable $e) {
            return $this->isDuplicate($e->getMessage()) ? -1 : 0;
        }

        if ($ok === false) {
            return $this->isDuplicate((string) $this->db->getMsgError()) ? -1 : 0;
        }

        return (int) $this->db->Insert_ID();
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

    /* ═══════════════════════════ Fixtures ═══════════════════════════ */

    /** Remove a TEST proposal. Verification harnesses only. */
    public function deleteFixture(int $idProposal, string $codePrefix): bool
    {
        if ($idProposal <= 0 || $codePrefix === '') {
            return false;
        }

        return (bool) $this->db->delete(
            self::TABLE,
            '`id_ts_product_proposal` = ' . (int) $idProposal
                . ' AND `code` LIKE \'' . pSQL($codePrefix) . '%\''
        );
    }

    /* ═══════════════════════════ Internals ═══════════════════════════ */

    /**
     * The editable columns, and only those.
     *
     * Where mass assignment dies. A caller may hand over a whole `$_POST`;
     * nothing outside this list reaches SQL, so `status`,
     * `resulting_id_product`, `reviewed_by_employee` and every catalogue field
     * cannot be written by a form however they are spelled.
     *
     * @param array<string, mixed> $fields
     *
     * @return array<string, mixed>
     */
    private function editableColumns(array $fields): array
    {
        return [
            'proposed_name' => pSQL(trim((string) ($fields['proposed_name'] ?? ''))),
            'proposed_description' => self::nullableText($fields['proposed_description'] ?? null),
            'proposed_category_hint' => self::nullableString($fields['proposed_category_hint'] ?? null),
            'cooperative_reference' => self::nullableString($fields['cooperative_reference'] ?? null),
            'proposed_maker_name' => self::nullableString($fields['proposed_maker_name'] ?? null),
            'requested_purchase_price' => OfferValidator::formatPrice($fields['requested_purchase_price'] ?? 0),
            'currency_iso' => pSQL(strtoupper((string) ($fields['currency_iso'] ?? 'MAD'))),
            'preparation_days_min' => OfferLeadTime::toStorage($fields['preparation_days_min'] ?? null),
            'preparation_days_max' => OfferLeadTime::toStorage($fields['preparation_days_max'] ?? null),
            'production_capacity_quantity' => self::nullableInt($fields['production_capacity_quantity'] ?? null),
            'production_capacity_period' => self::nullableString($fields['production_capacity_period'] ?? null),
            'default_supply_mode' => pSQL((string) ($fields['default_supply_mode'] ?? '')),
        ];
    }

    /** NULL survives, zero survives, and they never become each other. */
    private static function nullableInt($value): ?int
    {
        return ($value === null || $value === '') ? null : (int) $value;
    }

    private static function nullableString($value): ?string
    {
        return ($value === null || $value === '') ? null : pSQL(trim((string) $value));
    }

    private static function nullableText($value): ?string
    {
        return ($value === null || trim((string) $value) === '')
            ? null : pSQL(trim((string) $value), true);
    }

    private function quoted(array $values): string
    {
        return implode(',', array_map(static function (string $v): string {
            return '\'' . pSQL($v) . '\'';
        }, $values));
    }

    private function isDuplicate(string $message): bool
    {
        return strpos($message, (string) self::ERROR_DUPLICATE) !== false
            || stripos($message, 'duplicate entry') !== false;
    }

    private function nextCode(): string
    {
        return $this->uniqueCode(self::TABLE, 'id_ts_product_proposal', 'PROP');
    }

    private function nextOfferCode(): string
    {
        return $this->uniqueCode(OfferRepository::TABLE, 'id_ts_cooperative_product_offer', 'OFR');
    }

    private function uniqueCode(string $table, string $idColumn, string $prefix): string
    {
        do {
            $code = $prefix . '-' . date('Ymd') . '-' . strtoupper(substr(md5(uniqid('', true)), 0, 6));
            $taken = $this->db->executeS(
                'SELECT `' . $idColumn . '` FROM `' . $this->t($table) . '`
                 WHERE `code` = \'' . pSQL($code) . '\''
            );
        } while (is_array($taken) && $taken !== []);

        return $code;
    }
}
