<?php
/**
 * TWIZA Solidarity — persistence for cooperative product offers.
 *
 * All offer SQL lives here. The Back Office controller contains none.
 *
 * Two things this repository does NOT do, and must never start doing:
 *
 *   - write to any PrestaShop core table. Offers reference `product` and
 *     `product_attribute` by id, with no foreign key and no write (ADR-041);
 *   - store a quantity. P4 has no stock. `minimum_quantity` and
 *     `maximum_quantity` are order limits, and production capacity is a
 *     planning note (ADR-047).
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Solidarity\Infrastructure\Persistence;

use Twiza\Solidarity\Domain\Offer\OfferLeadTime;
use Twiza\Solidarity\Domain\Geography\DeletionOutcome;
use Twiza\Solidarity\Domain\Offer\OfferEligibility;
use Twiza\Solidarity\Domain\Offer\OfferStatus;
use Twiza\Solidarity\Domain\Offer\OfferSupplyEligibility;
use Twiza\Solidarity\Domain\Offer\ProducerPriceFloor;
use Twiza\Solidarity\Domain\Offer\OfferValidator;

final class OfferRepository
{
    public const TABLE = 'ts_cooperative_product_offer';
    public const TABLE_PRICE_HISTORY = 'ts_offer_price_history';

    /**
     * The actor recorded when no Back Office employee made the change.
     *
     * `changed_by_employee = 0` means "not a logged-in employee" — a CLI run,
     * a migration, or an automated process. It is a documented sentinel, not a
     * missing value: employee ids start at 1, so 0 can never collide with a
     * real one, and a reader of the journal can tell a human change from a
     * system one without guessing.
     */
    public const ACTOR_SYSTEM = 0;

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
     * The WHERE clauses one filter set produces.
     *
     * Extracted so that counting the matches and reading a page of them ask
     * the same question. A count built from a second, hand-kept copy of these
     * conditions is a pager that lies on the day the two drift apart.
     *
     * @param array<string, mixed> $filters
     *
     * @return string[]
     */
    private function whereClauses(array $filters): array
    {
        $where = ['1'];

        if (!empty($filters['search'])) {
            $term = pSQL((string) $filters['search']);
            $where[] = '(o.`code` LIKE \'%' . $term . '%\''
                . ' OR c.`legal_name` LIKE \'%' . $term . '%\''
                . ' OR pl.`name` LIKE \'%' . $term . '%\')';
        }

        if (!empty($filters['cooperative'])) {
            $where[] = 'o.`id_ts_cooperative` = ' . (int) $filters['cooperative'];
        }

        if (!empty($filters['product'])) {
            $where[] = 'o.`id_product` = ' . (int) $filters['product'];
        }

        if (!empty($filters['supply_mode'])) {
            $where[] = 'o.`default_supply_mode` = \'' . pSQL((string) $filters['supply_mode']) . '\'';
        }

        if (!empty($filters['status'])) {
            $where[] = 'o.`status` = \'' . pSQL((string) $filters['status']) . '\'';
        }

        if (!empty($filters['eligibility'])) {
            $where[] = 'o.`eligibility_status` = \'' . pSQL((string) $filters['eligibility']) . '\'';
        }

        /* ┌──────────────────────────────────────────────────────────────┐
           │  ABSENT IS NOT "INACTIVE".                                    │
           │                                                              │
           │  Tools::getValue() answers FALSE for a parameter that was    │
           │  never sent, and false passes a `!== ''` test. So the first  │
           │  load of the screen — no query string at all — was read as   │
           │  "active = 0" and the list quietly showed inactive rows      │
           │  only. On the offers screen that hid every active offer for  │
           │  as long as the screen has existed: 906 of 909 were listed   │
           │  and the count looked complete.                              │
           └──────────────────────────────────────────────────────────────┘ */
        if (isset($filters['active']) && $filters['active'] !== '' && $filters['active'] !== null
            && $filters['active'] !== false
        ) {
            $where[] = 'o.`active` = ' . ((int) $filters['active'] === 1 ? 1 : 0);
        }

        /* A product that no longer exists in the catalogue. */
        if (!empty($filters['missing_product'])) {
            $where[] = 'p.`id_product` IS NULL';
        }

        /* A combination that is gone, or belongs to another product. */
        if (!empty($filters['invalid_combination'])) {
            $where[] = '(o.`id_product_attribute` > 0 AND (pa.`id_product_attribute` IS NULL'
                . ' OR pa.`id_product` <> o.`id_product`))';
        }

        return $where;
    }

    /**
     * How many offers match, without reading them.
     *
     * The screen listed all nine hundred and six of them in one table because
     * nothing here could answer "how many?" cheaply. It can now, so the list
     * can be a page and still say what it is a page of.
     *
     * @param array<string, mixed> $filters
     */
    public function countMatching(int $idLang, array $filters = []): int
    {
        $where = $this->whereClauses($filters);

        /* The joins are the search's, because the filters reach through them:
           a term matches a product name, a flag matches a missing product. */
        return (int) $this->db->getValue(
            'SELECT COUNT(*)
             FROM `' . $this->t(self::TABLE) . '` o
             LEFT JOIN `' . $this->t('ts_cooperative') . '` c
                 ON c.`id_ts_cooperative` = o.`id_ts_cooperative`
             LEFT JOIN `' . _DB_PREFIX_ . 'product` p ON p.`id_product` = o.`id_product`
             LEFT JOIN `' . _DB_PREFIX_ . 'product_lang` pl
                 ON pl.`id_product` = o.`id_product` AND pl.`id_lang` = ' . (int) $idLang . '
             LEFT JOIN `' . _DB_PREFIX_ . 'product_attribute` pa
                 ON pa.`id_product_attribute` = o.`id_product_attribute`
             WHERE ' . implode(' AND ', $where)
        );
    }

    /**
     * @param array<string, mixed> $filters
     *
     * @return array<int, array<string, mixed>>
     */
    public function search(int $idLang, array $filters = [], int $limit = 0, int $offset = 0): array
    {
        $where = $this->whereClauses($filters);

        /* The SELECT below also aliases the factual row shape
           `OfferSupplyEligibility` requires, under exactly its names.
           `product_found` and `product_active` were already there for display;
           the rest are added so the policy that governs availability and
           replenishment can be applied here too.

           The comment lives HERE and not inside the string: a PHP comment
           written between quotes is shipped to MySQL on every call. It parses,
           which is exactly why nobody notices. */
        $rows = $this->db->executeS(
            'SELECT o.*, c.`legal_name` AS `cooperative_name`, c.`status` AS `cooperative_status`,
                    c.`verification_status` AS `cooperative_verification`, c.`active` AS `cooperative_active`,
                    pl.`name` AS `product_name`, p.`id_product` AS `product_found`,
                    p.`active` AS `product_active`, p.`reference` AS `product_reference`,
                    pa.`id_product` AS `combination_owner`, pa.`reference` AS `combination_reference`,
                    o.`active` AS `offer_active`,
                    o.`status` AS `offer_status`,
                    o.`eligibility_status` AS `offer_eligibility_status`,
                    c.`verification_status` AS `cooperative_verification_status`
             FROM `' . $this->t(self::TABLE) . '` o
             LEFT JOIN `' . $this->t('ts_cooperative') . '` c
                 ON c.`id_ts_cooperative` = o.`id_ts_cooperative`
             LEFT JOIN `' . _DB_PREFIX_ . 'product` p ON p.`id_product` = o.`id_product`
             LEFT JOIN `' . _DB_PREFIX_ . 'product_lang` pl
                 ON pl.`id_product` = o.`id_product` AND pl.`id_lang` = ' . (int) $idLang . '
             LEFT JOIN `' . _DB_PREFIX_ . 'product_attribute` pa
                 ON pa.`id_product_attribute` = o.`id_product_attribute`
             WHERE ' . implode(' AND ', $where) . '
             ORDER BY o.`updated_at` DESC, o.`id_ts_cooperative_product_offer` DESC'
            . ($limit > 0 ? ' LIMIT ' . (int) $limit . ' OFFSET ' . max(0, (int) $offset) : '')
        );

        /* ADMINISTRATIVE VISIBILITY IS NOT OPERATIONAL ELIGIBILITY.

           Nothing is filtered out here, and nothing should be: an employee
           reviewing offers needs to SEE the one whose product was withdrawn —
           hiding it is how a problem becomes invisible at the exact moment
           somebody could fix it.

           What is added is the truth about it. Each row carries the canonical
           decision and, when it is negative, the named reason. The screen can
           then say "approved, but not currently supplying, because TWIZA
           withdrew the product" instead of a bare "eligible" that is no longer
           true (ADR-208). */
        $out = [];

        foreach ((array) $rows as $row) {
            $decision = OfferSupplyEligibility::decide($row);
            $row['supply_eligible'] = $decision['eligible'];
            $row['supply_blocked_reason'] = $decision['reason'];
            $out[] = $row;
        }

        return $out;
    }

    /** @return array<string, mixed>|null */
    public function find(int $id): ?array
    {
        if ($id <= 0) {
            return null;
        }

        $rows = $this->db->executeS(
            'SELECT * FROM `' . $this->t(self::TABLE) . '`
             WHERE `id_ts_cooperative_product_offer` = ' . (int) $id
        );

        return is_array($rows) && $rows !== [] ? $rows[0] : null;
    }

    public function idByCode(string $code): int
    {
        $code = trim($code);

        if ($code === '') {
            return 0;
        }

        return (int) $this->db->getValue(
            'SELECT `id_ts_cooperative_product_offer` FROM `' . $this->t(self::TABLE) . '`
             WHERE `code` = \'' . pSQL($code) . '\''
        );
    }

    /**
     * The offer already held by this (cooperative, product, combination), or 0.
     *
     * The combination is compared as an integer, with 0 meaning "product-level
     * offer" — never NULL, so this lookup and the UNIQUE index agree (ADR-043).
     */
    public function idByTriple(int $idCooperative, int $idProduct, int $idProductAttribute): int
    {
        if ($idCooperative <= 0 || $idProduct <= 0) {
            return 0;
        }

        return (int) $this->db->getValue(
            'SELECT `id_ts_cooperative_product_offer` FROM `' . $this->t(self::TABLE) . '`
             WHERE `id_ts_cooperative` = ' . (int) $idCooperative . '
               AND `id_product` = ' . (int) $idProduct . '
               AND `id_product_attribute` = ' . max(0, $idProductAttribute)
        );
    }

    public function count(): int
    {
        return (int) $this->db->getValue('SELECT COUNT(*) FROM `' . $this->t(self::TABLE) . '`');
    }

    /**
     * Offers belonging to one cooperative.
     *
     * @return array<int, array<string, mixed>>
     */
    public function byCooperative(int $idCooperative): array
    {
        if ($idCooperative <= 0) {
            return [];
        }

        $rows = $this->db->executeS(
            'SELECT * FROM `' . $this->t(self::TABLE) . '`
             WHERE `id_ts_cooperative` = ' . (int) $idCooperative . '
             ORDER BY `code` ASC'
        );

        return is_array($rows) ? $rows : [];
    }

    /* ═══════════════════════════ Writes ═══════════════════════════ */

    /**
     * Create or update an offer, and journal any price change, in ONE
     * transaction.
     *
     * The uniqueness of (cooperative, product, combination) is re-checked
     * *inside* the transaction under `SELECT … FOR UPDATE`, so two concurrent
     * requests cannot both pass a check made before either wrote.
     *
     * @param array<string, mixed> $data
     *
     * @return int the offer id, or 0 on failure
     */
    public function save(int $id, array $data, int $employeeId = 0, ?string $priceReason = null): int
    {
        $now = date('Y-m-d H:i:s');
        $idCooperative = (int) ($data['id_ts_cooperative'] ?? 0);
        $idProduct = (int) ($data['id_product'] ?? 0);
        $idAttribute = max(0, (int) ($data['id_product_attribute'] ?? OfferValidator::NO_COMBINATION));
        $newPrice = OfferValidator::formatPrice($data['purchase_price'] ?? 0);

        $this->db->execute('START TRANSACTION');

        try {
            $oldPrice = null;

            if ($id > 0) {
                /* executeS(): getValue()/getRow() append LIMIT 1, which is a
                   syntax error after FOR UPDATE. */
                $locked = $this->db->executeS(
                    'SELECT `purchase_price` FROM `' . $this->t(self::TABLE) . '`
                     WHERE `id_ts_cooperative_product_offer` = ' . (int) $id . ' FOR UPDATE'
                );

                if (!is_array($locked) || $locked === []) {
                    $this->db->execute('ROLLBACK');

                    return 0;
                }

                $oldPrice = OfferValidator::formatPrice($locked[0]['purchase_price']);
            }

            /* Re-check the triple under the lock. */
            $clash = $this->db->executeS(
                'SELECT `id_ts_cooperative_product_offer` FROM `' . $this->t(self::TABLE) . '`
                 WHERE `id_ts_cooperative` = ' . $idCooperative . '
                   AND `id_product` = ' . $idProduct . '
                   AND `id_product_attribute` = ' . $idAttribute . ' FOR UPDATE'
            );

            if (is_array($clash) && $clash !== []) {
                $clashId = (int) $clash[0]['id_ts_cooperative_product_offer'];

                if ($clashId !== $id) {
                    $this->db->execute('ROLLBACK');

                    return 0;
                }
            }

            $row = [
                'code' => pSQL((string) $data['code']),
                'id_ts_cooperative' => $idCooperative,
                'id_product' => $idProduct,
                'id_product_attribute' => $idAttribute,
                'purchase_price' => $newPrice,
                /* NULL, not 0: nobody having stated a floor and a floor of zero
                   are different facts, and 875 offers are unpriced. */
                'minimum_accepted_price' => ProducerPriceFloor::isStated($data['minimum_accepted_price'] ?? null)
                    ? ProducerPriceFloor::normalise($data['minimum_accepted_price'])
                    : null,
                'currency_iso' => pSQL(strtoupper((string) ($data['currency_iso'] ?? OfferValidator::CURRENCY))),
                'minimum_quantity' => max(1, (int) ($data['minimum_quantity'] ?? 1)),
                'maximum_quantity' => ($data['maximum_quantity'] === null || $data['maximum_quantity'] === '')
                    ? null : (int) $data['maximum_quantity'],
                'preparation_days_min' => OfferLeadTime::toStorage($data['preparation_days_min'] ?? null),
                'preparation_days_max' => OfferLeadTime::toStorage($data['preparation_days_max'] ?? null),
                'production_capacity_quantity' => ($data['production_capacity_quantity'] === null || $data['production_capacity_quantity'] === '')
                    ? null : (int) $data['production_capacity_quantity'],
                'production_capacity_period' => ($data['production_capacity_period'] === null || $data['production_capacity_period'] === '')
                    ? null : pSQL((string) $data['production_capacity_period']),
                'default_supply_mode' => pSQL((string) $data['default_supply_mode']),
                'status' => pSQL((string) $data['status']),
                'eligibility_status' => pSQL((string) $data['eligibility_status']),
                'active' => !empty($data['active']) ? 1 : 0,
                'notes_internal' => ($data['notes_internal'] === null || $data['notes_internal'] === '')
                    ? null : pSQL((string) $data['notes_internal'], true),
                'updated_at' => $now,
            ];

            /* P17-D6.1 — ABSENT AND CLEARED ARE DIFFERENT INSTRUCTIONS.
               Every other field above is written unconditionally, because
               every caller supplies it. This one is newer than the admin
               forms, so a form that has never heard of it would otherwise
               blank a declared mode on every unrelated save. Present means
               write it (NULL clears deliberately); absent means leave the
               column alone (ADR-264). */
            if (array_key_exists('fulfilment_execution_mode', $data)) {
                $mode = $data['fulfilment_execution_mode'];
                $row['fulfilment_execution_mode'] = ($mode === null || $mode === '')
                    ? null : pSQL((string) $mode);
            }

            if ($id > 0) {
                /* $null_values = true: PrestaShop otherwise writes an empty string for a
                       PHP null, which a DECIMAL or INT column silently coerces to 0.
                       An absent maximum quantity would become 0 and read as
                       "maximum below minimum". */
                $ok = $this->db->update(
                    self::TABLE,
                    $row,
                    '`id_ts_cooperative_product_offer` = ' . (int) $id,
                    0,
                    true
                );
            } else {
                $row['created_at'] = $now;
                $ok = $this->db->insert(self::TABLE, $row, true);
                $id = (int) $this->db->Insert_ID();
            }

            if ($ok === false || $id <= 0) {
                $this->db->execute('ROLLBACK');

                return 0;
            }

            /* Append to the price journal when, and only when, the price moved.
               The first row of an offer's history always carries old_price
               NULL, which is how "this is the opening price" is expressed. */
            if ($oldPrice === null || $oldPrice !== $newPrice) {
                /* $null_values = true so the opening row really stores NULL in
                   old_price. Without it PrestaShop writes '' and the DECIMAL
                   column reads back 0.000000, which would claim the first price
                   was a change from zero. */
                $historyOk = $this->db->insert(self::TABLE_PRICE_HISTORY, [
                    'id_ts_cooperative_product_offer' => (int) $id,
                    'old_price' => $oldPrice,
                    'new_price' => $newPrice,
                    'currency_iso' => pSQL(strtoupper((string) ($data['currency_iso'] ?? OfferValidator::CURRENCY))),
                    'changed_by_employee' => max(0, $employeeId),
                    'reason' => ($priceReason === null || trim($priceReason) === '')
                        ? null : pSQL(trim($priceReason)),
                    'changed_at' => $now,
                ], true);

                if ($historyOk === false) {
                    $this->db->execute('ROLLBACK');

                    return 0;
                }
            }

            $this->db->execute('COMMIT');

            return (int) $id;
        } catch (\Throwable $e) {
            $this->db->execute('ROLLBACK');

            return 0;
        }
    }

    /**
     * Move an offer to a new status.
     *
     * Archiving always forces `active = 0` in the same statement, so an
     * archived offer can never remain live through a half-applied update.
     */
    public function changeStatus(int $id, string $status): bool
    {
        if ($id <= 0 || !OfferStatus::isValid($status)) {
            return false;
        }

        $row = [
            'status' => pSQL($status),
            'updated_at' => date('Y-m-d H:i:s'),
        ];

        if (!OfferStatus::canBeActive($status)) {
            $row['active'] = 0;
        }

        return (bool) $this->db->update(
            self::TABLE,
            $row,
            '`id_ts_cooperative_product_offer` = ' . (int) $id
        );
    }

    /** Archive — the removal operation for an offer. Always deactivates. */
    public function archive(int $id): bool
    {
        return $this->changeStatus($id, OfferStatus::ARCHIVED);
    }

    public function setEligibility(int $id, string $eligibility): bool
    {
        if ($id <= 0 || !OfferEligibility::isValid($eligibility)) {
            return false;
        }

        $row = [
            'eligibility_status' => pSQL($eligibility),
            'updated_at' => date('Y-m-d H:i:s'),
        ];

        if (!OfferEligibility::permitsActivation($eligibility)) {
            $row['active'] = 0;
        }

        return (bool) $this->db->update(
            self::TABLE,
            $row,
            '`id_ts_cooperative_product_offer` = ' . (int) $id
        );
    }

    /**
     * Activate or deactivate, under a row lock.
     *
     * Activation is refused unless the row itself still says approved and
     * eligible — the caller's checks were made before the lock, and this is
     * the one that counts.
     */
    public function setActive(int $id, bool $active): bool
    {
        if ($id <= 0) {
            return false;
        }

        $this->db->execute('START TRANSACTION');

        try {
            $locked = $this->db->executeS(
                'SELECT `status`, `eligibility_status` FROM `' . $this->t(self::TABLE) . '`
                 WHERE `id_ts_cooperative_product_offer` = ' . (int) $id . ' FOR UPDATE'
            );

            if (!is_array($locked) || $locked === []) {
                $this->db->execute('ROLLBACK');

                return false;
            }

            if ($active) {
                $status = (string) $locked[0]['status'];
                $eligibility = (string) $locked[0]['eligibility_status'];

                if (!OfferStatus::canBeActive($status) || !OfferEligibility::permitsActivation($eligibility)) {
                    $this->db->execute('ROLLBACK');

                    return false;
                }
            }

            $ok = $this->db->update(
                self::TABLE,
                ['active' => $active ? 1 : 0, 'updated_at' => date('Y-m-d H:i:s')],
                '`id_ts_cooperative_product_offer` = ' . (int) $id
            );

            if ($ok === false) {
                $this->db->execute('ROLLBACK');

                return false;
            }

            $this->db->execute('COMMIT');

            return true;
        } catch (\Throwable $e) {
            $this->db->execute('ROLLBACK');

            return false;
        }
    }

    /* ═══════════════════════ Price history ═══════════════════════ */

    /**
     * The price journal for one offer, newest first.
     *
     * READ ONLY. There is no update or delete against this table anywhere in
     * the module (ADR-046).
     *
     * @return array<int, array<string, mixed>>
     */
    public function priceHistory(int $idOffer): array
    {
        if ($idOffer <= 0) {
            return [];
        }

        $rows = $this->db->executeS(
            'SELECT * FROM `' . $this->t(self::TABLE_PRICE_HISTORY) . '`
             WHERE `id_ts_cooperative_product_offer` = ' . (int) $idOffer . '
             ORDER BY `changed_at` DESC, `id_ts_offer_price_history` DESC'
        );

        return is_array($rows) ? $rows : [];
    }

    public function priceHistoryCount(int $idOffer): int
    {
        if ($idOffer <= 0) {
            return 0;
        }

        return (int) $this->db->getValue(
            'SELECT COUNT(*) FROM `' . $this->t(self::TABLE_PRICE_HISTORY) . '`
             WHERE `id_ts_cooperative_product_offer` = ' . (int) $idOffer
        );
    }

    /* ═══════════════════════ Usage guards ═══════════════════════ */

    /**
     * What still references this offer.
     *
     * The single registration point for P5 and beyond: stock batches, order
     * lines and settlement lines add their counts HERE rather than inventing a
     * second guard elsewhere. Empty in P4 — nothing references an offer yet.
     *
     * @return array<string, int>
     */
    public function offerUsage(int $id): array
    {
        $usage = [];

        $references = [
            /* P5 — an offer that produced stock cannot be removed. The batch
               froze its economics from this offer, so deleting it would strand
               a batch whose provenance can no longer be read. */
            'stock_batches' => ['ts_stock_batch', 'id_ts_cooperative_product_offer'],
            /* P6 — the offer is what a shipment item promises and what the
               batch froze its economics from. Both must keep it. */
            'shipment_items' => ['ts_stock_shipment_item', 'id_ts_cooperative_product_offer'],
            /* P11 — a replenishment line names this offer as the source it
               was ordered from, and its frozen price came from here. Deleting
               the offer would leave an approved request unable to say what it
               agreed to (ADR-147). Historical lines count: a cancelled request
               is still a record of what was asked for. */
            'replenishment_request_items' => ['ts_replenishment_request_item', 'id_ts_cooperative_product_offer'],
            // 'settlements'   => ['ts_settlement_item','id_ts_cooperative_product_offer'],
        ];

        foreach ($references as $label => [$table, $column]) {
            $full = $this->t($table);

            if (!$this->db->executeS('SHOW TABLES LIKE \'' . pSQL($full) . '\'')) {
                continue;
            }

            $usage[$label] = (int) $this->db->getValue(
                'SELECT COUNT(*) FROM `' . $full . '` WHERE `' . bqSQL($column) . '` = ' . (int) $id
            );
        }

        return $usage;
    }

    /**
     * Delete an offer and its price history.
     *
     * NOT reachable from the Back Office: ordinary removal is archiving
     * (ADR-036). This exists solely for the CLI fixture cleaner, which refuses
     * any code without the `TEST-` marker, and it re-checks usage inside the
     * transaction under a row lock.
     */
    public function deleteOffer(int $id): DeletionOutcome
    {
        if ($id <= 0) {
            return DeletionOutcome::notFound();
        }

        $this->db->execute('START TRANSACTION');

        try {
            $locked = $this->db->executeS(
                'SELECT `id_ts_cooperative_product_offer` FROM `' . $this->t(self::TABLE) . '`
                 WHERE `id_ts_cooperative_product_offer` = ' . (int) $id . ' FOR UPDATE'
            );

            if (!is_array($locked) || $locked === []) {
                $this->db->execute('ROLLBACK');

                return DeletionOutcome::notFound();
            }

            $usage = $this->offerUsage($id);

            foreach ($usage as $count) {
                if ((int) $count > 0) {
                    $this->db->execute('ROLLBACK');

                    return DeletionOutcome::blocked($usage);
                }
            }

            /* History goes with its offer: a price journal whose offer is gone
               is an orphan, and diagnostics would report it forever. */
            $historyOk = $this->db->delete(
                self::TABLE_PRICE_HISTORY,
                '`id_ts_cooperative_product_offer` = ' . (int) $id
            );
            $offerOk = $this->db->delete(
                self::TABLE,
                '`id_ts_cooperative_product_offer` = ' . (int) $id
            );

            if ($historyOk === false || $offerOk === false) {
                $this->db->execute('ROLLBACK');

                return DeletionOutcome::failed('The delete statement failed.');
            }

            $this->db->execute('COMMIT');

            return DeletionOutcome::deleted();
        } catch (\Throwable $e) {
            $this->db->execute('ROLLBACK');

            return DeletionOutcome::failed($e->getMessage());
        }
    }
}
