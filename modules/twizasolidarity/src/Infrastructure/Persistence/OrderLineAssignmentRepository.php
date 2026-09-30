<?php
/**
 * TWIZA Solidarity — which cooperative holds which order line.
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  `id_ts_cooperative` IS NEVER UPDATED. MOVING WORK FROM A TO B MARKS A │
 * │  SUPERSEDED AND INSERTS B POINTING BACK AT IT.                         │
 * │                                                                        │
 * │  A future reliability figure will be read from this table. If a seller │
 * │  id could be edited in place, "who held this line in May" would be     │
 * │  answerable only by whoever last pressed save.                         │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * HOW ONE-ACTIVE-PER-LINE IS ENFORCED
 *
 * `active_line_key` carries the order-line id while the assignment is active
 * and NULL once it is not. NULLs do not collide in a unique index, so the
 * database itself refuses a second live assignment — including when two
 * employees press Assign in the same second, which no amount of checking
 * beforehand can prevent.
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Solidarity\Infrastructure\Persistence;

use Twiza\Solidarity\Domain\Assignment\AssignmentPolicy;
use Twiza\Solidarity\Domain\Assignment\AssignmentStatus;
use Twiza\Solidarity\Domain\Assignment\AssignmentTermsSnapshot;

final class OrderLineAssignmentRepository
{
    /** @var \Db */
    private $db;

    public function __construct(?\Db $db = null)
    {
        $this->db = $db ?? \Db::getInstance();
    }

    public function tableName(): string
    {
        return _DB_PREFIX_ . 'ts_order_line_assignment';
    }

    public function tableExists(): bool
    {
        $found = $this->db->executeS('SHOW TABLES LIKE \'' . pSQL($this->tableName()) . '\'');

        return is_array($found) && $found !== [];
    }

    /**
     * The identity of one assignment decision.
     *
     * The superseded assignment is part of it, so re-assigning A → B → A is
     * three distinct decisions rather than a duplicate of the first.
     */
    public static function fingerprint(
        int $idOrderDetail,
        int $idCooperative,
        int $idOffer,
        int $quantity,
        ?int $supersedes
    ): string {
        return sha1(implode("\x1f", [
            (string) $idOrderDetail,
            (string) $idCooperative,
            (string) $idOffer,
            (string) $quantity,
            $supersedes === null ? '' : (string) $supersedes,
        ]));
    }

    /**
     * Create an assignment. Returns the new id, or 0 if it already existed.
     *
     * @param array{
     *   id_order:int, id_order_detail:int, id_product:int, id_product_attribute:int,
     *   id_ts_cooperative:int, id_ts_cooperative_product_offer:int,
     *   purchase_price:?string, currency_iso:?string, supply_mode:?string,
     *   fulfilment_execution_mode:?string,
     *   quantity:int, actor_id:int, supersedes?:?int
     * } $assignment
     *
     * @throws \InvalidArgumentException when the row would be incoherent
     * @throws \PrestaShopDatabaseException when another assignment won the race
     */
    public function create(array $assignment): int
    {
        $idOrderDetail = (int) $assignment['id_order_detail'];
        $idCooperative = (int) $assignment['id_ts_cooperative'];
        $idOffer = (int) $assignment['id_ts_cooperative_product_offer'];
        $quantity = (int) $assignment['quantity'];
        $supersedes = isset($assignment['supersedes']) && $assignment['supersedes'] !== null
            ? (int) $assignment['supersedes'] : null;

        if ($idOrderDetail <= 0 || $idCooperative <= 0 || $idOffer <= 0 || $quantity <= 0) {
            throw new \InvalidArgumentException(
                'Refusing an incoherent assignment: line, cooperative, offer and quantity '
                . 'must all be present and positive.');
        }

        $fingerprint = self::fingerprint($idOrderDetail, $idCooperative, $idOffer,
            $quantity, $supersedes);

        if ($this->hasFingerprint($fingerprint)) {
            return 0;
        }

        $now = date('Y-m-d H:i:s');

        /* Observed ONCE, here, from the offer row the decision was made under.
           A caller that supplies no row gets four nulls — "not observed" —
           and never four zeros. */
        $terms = AssignmentTermsSnapshot::observe(
            is_array($assignment['offer_row'] ?? null) ? $assignment['offer_row'] : []);

        $row = [
            'id_order' => (int) $assignment['id_order'],
            'id_order_detail' => $idOrderDetail,
            'id_product' => (int) $assignment['id_product'],
            'id_product_attribute' => (int) $assignment['id_product_attribute'],
            'id_ts_cooperative' => $idCooperative,
            'id_ts_cooperative_product_offer' => $idOffer,
            'purchase_price_snapshot' => $assignment['purchase_price'] === null
                ? null : pSQL((string) $assignment['purchase_price']),
            'currency_iso_snapshot' => $assignment['currency_iso'] === null
                ? null : pSQL((string) $assignment['currency_iso']),
            'supply_mode_snapshot' => $assignment['supply_mode'] === null
                ? null : pSQL((string) $assignment['supply_mode']),

            /* The declared expectation, frozen. An offer that changes its
               mode tomorrow does not change what this assignment meant. */
            'fulfilment_execution_mode_snapshot' => !isset($assignment['fulfilment_execution_mode'])
                || $assignment['fulfilment_execution_mode'] === null
                ? null : pSQL((string) $assignment['fulfilment_execution_mode']),

            /* P17-D2 — what the offer declared it could do, at this instant.
               ┌────────────────────────────────────────────────────────────┐
               │  NULL IS WRITTEN AS NULL. `Db::insert()` is called with    │
               │  $null_values = true below, which is the only reason a     │
               │  null survives instead of becoming ''. Without it an       │
               │  unobserved capacity would land as an empty string and     │
               │  read back as 0.                                           │
               └────────────────────────────────────────────────────────────┘
               These are NOT part of the fingerprint: two assignments of the
               same line to the same cooperative at the same quantity are the
               same decision whether or not the cooperative edited its
               declared capacity in between. Including them would let a
               catalogue edit manufacture a duplicate assignment. */
            'capacity_quantity_snapshot' => $terms['capacity_quantity'],
            'capacity_period_snapshot' => $terms['capacity_period'] === null
                ? null : pSQL((string) $terms['capacity_period']),
            'preparation_days_min_snapshot' => $terms['preparation_days_min'],
            'preparation_days_max_snapshot' => $terms['preparation_days_max'],

            'assigned_quantity' => $quantity,

            /* Only `assigned` may be created. A caller cannot post a status and
               manufacture a completed job. */
            'assignment_status' => pSQL(AssignmentStatus::ASSIGNED),

            'eligibility_policy_version' => pSQL(AssignmentPolicy::eligibilityVersion()),
            'assignment_policy_version' => pSQL(AssignmentPolicy::VERSION),
            'id_supersedes' => $supersedes,
            /* P17-E4: the automatic allocator is not an employee, and an
               assignment it made must never be mistakable for one somebody
               chose by hand. Defaults to `employee` so every existing
               caller — the whole P17-D0 back-office surface — is unchanged. */
            'created_by_actor_type' => pSQL((string) ($assignment['actor_type'] ?? 'employee')),
            'created_by_actor_id' => (int) $assignment['actor_id'],
            'created_at' => pSQL($now),

            /* Live, so the unique index now holds this line against everybody. */
            'active_line_key' => $idOrderDetail,
            'fingerprint' => pSQL($fingerprint),
        ];

        /* NOT insert-ignore: a duplicate-key here means another employee won
           the race for this line, and the caller must be told rather than
           silently handed a 0 it would read as "already recorded". */
        if (!$this->db->insert('ts_order_line_assignment', $row, true)) {
            throw new \PrestaShopDatabaseException(
                'The assignment could not be created; another assignment may hold this line.');
        }

        return (int) $this->db->Insert_ID();
    }

    /**
     * Mark an assignment superseded, releasing its hold on the line.
     *
     * The ONLY column touched besides the status is `active_line_key`, which
     * is set to NULL so the line becomes assignable again. The cooperative,
     * offer, quantity and provenance are left exactly as recorded.
     */
    public function markSuperseded(int $idAssignment, int $idEmployee): bool
    {
        return (bool) $this->db->execute(
            'UPDATE `' . $this->tableName() . '`
                SET `assignment_status` = \'' . pSQL(AssignmentStatus::SUPERSEDED) . '\',
                    `active_line_key` = NULL,
                    `superseded_at` = \'' . pSQL(date('Y-m-d H:i:s')) . '\',
                    `superseded_by_actor_id` = ' . (int) $idEmployee . ',
                    `updated_at` = \'' . pSQL(date('Y-m-d H:i:s')) . '\'
              WHERE `id_ts_order_line_assignment` = ' . (int) $idAssignment . '
                AND `assignment_status` IN (\'' . pSQL(AssignmentStatus::ASSIGNED) . '\','
                . '\'' . pSQL(AssignmentStatus::ACCEPTED) . '\')');
    }

    /**
     * Withdraw an assignment without replacing it.
     *
     * Same shape as supersession, different meaning: nobody takes the line on.
     */
    public function markCancelled(int $idAssignment, int $idEmployee): bool
    {
        return (bool) $this->db->execute(
            'UPDATE `' . $this->tableName() . '`
                SET `assignment_status` = \'' . pSQL(AssignmentStatus::CANCELLED) . '\',
                    `active_line_key` = NULL,
                    `superseded_by_actor_id` = ' . (int) $idEmployee . ',
                    `updated_at` = \'' . pSQL(date('Y-m-d H:i:s')) . '\'
              WHERE `id_ts_order_line_assignment` = ' . (int) $idAssignment . '
                AND `assignment_status` IN (\'' . pSQL(AssignmentStatus::ASSIGNED) . '\','
                . '\'' . pSQL(AssignmentStatus::ACCEPTED) . '\')');
    }

    /**
     * ADR-306 — an employee applies a supplier's answer. Only from `assigned`:
     * an assignment already accepted, moved or withdrawn is not re-decided
     * underneath whoever changed it. Declining RELEASES the line (the active
     * key goes), so it can be assigned again; accepting keeps it held.
     */
    public function markAnswered(int $idAssignment, string $status, int $idEmployee): bool
    {
        if (!in_array($status, [AssignmentStatus::ACCEPTED, AssignmentStatus::DECLINED], true)) {
            return false;
        }

        $this->db->execute(
            'UPDATE `' . $this->tableName() . '`
                SET `assignment_status` = \'' . pSQL($status) . '\','
                . ($status === AssignmentStatus::DECLINED ? ' `active_line_key` = NULL, `superseded_by_actor_id` = ' . (int) $idEmployee . ',' : '') . '
                    `updated_at` = \'' . pSQL(date('Y-m-d H:i:s')) . '\'
              WHERE `id_ts_order_line_assignment` = ' . (int) $idAssignment . '
                AND `assignment_status` = \'' . pSQL(AssignmentStatus::ASSIGNED) . '\'');

        return $this->db->Affected_Rows() === 1;
    }

    /** @return array<string,mixed>|null a partner's OWN assignment, named by its fingerprint */
    public function ownedByFingerprint(int $idCooperative, string $fingerprint): ?array
    {
        $row = $this->db->getRow('SELECT * FROM `' . $this->tableName() . '`
             WHERE `fingerprint` = \'' . pSQL($fingerprint) . '\'
               AND `id_ts_cooperative` = ' . (int) $idCooperative);

        return is_array($row) && $row !== [] ? $row : null;
    }

    /** @return array<string,mixed>|null */
    public function find(int $idAssignment): ?array
    {
        $row = $this->db->getRow('SELECT * FROM `' . $this->tableName() . '`
             WHERE `id_ts_order_line_assignment` = ' . (int) $idAssignment);

        return is_array($row) && $row !== [] ? $row : null;
    }

    public function hasFingerprint(string $fingerprint): bool
    {
        /* ADR-118: no explicit LIMIT — PrestaShop appends its own. */
        return (bool) $this->db->getValue(
            'SELECT `id_ts_order_line_assignment` FROM `' . $this->tableName() . '`
              WHERE `fingerprint` = \'' . pSQL($fingerprint) . '\'');
    }

    /** @return array<string,mixed>|null the assignment currently holding a line */
    public function activeForLine(int $idOrderDetail): ?array
    {
        $rows = (array) $this->db->executeS(
            'SELECT * FROM `' . $this->tableName() . '`
              WHERE `active_line_key` = ' . (int) $idOrderDetail);

        return $rows === [] ? null : $rows[0];
    }

    /**
     * Every assignment a line has ever had, oldest first.
     *
     * @return array<int,array<string,mixed>>
     */
    public function historyForLine(int $idOrderDetail): array
    {
        return (array) $this->db->executeS(
            'SELECT * FROM `' . $this->tableName() . '`
              WHERE `id_order_detail` = ' . (int) $idOrderDetail . '
              ORDER BY `id_ts_order_line_assignment` ASC');
    }

    /** @return array<int,array<string,mixed>> */
    public function forOrder(int $idOrder): array
    {
        return (array) $this->db->executeS(
            'SELECT * FROM `' . $this->tableName() . '`
              WHERE `id_order` = ' . (int) $idOrder . '
              ORDER BY `id_order_detail` ASC, `id_ts_order_line_assignment` ASC');
    }

    /** How much of a line is already held by a live assignment. */
    public function assignedQuantity(int $idOrderDetail): int
    {
        return (int) $this->db->getValue(
            'SELECT COALESCE(SUM(`assigned_quantity`), 0) FROM `' . $this->tableName() . '`
              WHERE `id_order_detail` = ' . (int) $idOrderDetail . '
                AND `active_line_key` IS NOT NULL');
    }

    public function count(): int
    {
        return (int) $this->db->getValue('SELECT COUNT(*) FROM `' . $this->tableName() . '`');
    }

    /**
     * Was this cooperative genuinely involved in this order?
     *
     * A FACT, and only a fact. It answers "did they hold work here", never
     * "are they answerable for what happened". `AttributionPolicy` still
     * decides responsibility, against evidence, exactly as before.
     *
     * @return array{involved:bool,id_seller:?int,basis:string}
     */
    public function involvementForOrder(int $idOrder): array
    {
        if (!$this->tableExists()) {
            return ['involved' => false, 'id_seller' => null, 'basis' => 'none'];
        }

        $proving = [];

        foreach (AssignmentStatus::all() as $status) {
            if (AssignmentStatus::provesInvolvement($status)) {
                $proving[] = '\'' . pSQL($status) . '\'';
            }
        }

        $rows = (array) $this->db->executeS(
            'SELECT DISTINCT `id_ts_cooperative` FROM `' . $this->tableName() . '`
              WHERE `id_order` = ' . (int) $idOrder . '
                AND `assignment_status` IN (' . implode(',', $proving) . ')');

        if ($rows === []) {
            return ['involved' => false, 'id_seller' => null, 'basis' => 'none'];
        }

        /* More than one cooperative across an order is legitimate — different
           lines — but then no SINGLE seller is "the" seller for the order, and
           saying otherwise would attribute an order-level outcome to whichever
           one happened to sort first. */
        if (count($rows) > 1) {
            return ['involved' => true, 'id_seller' => null,
                'basis' => 'multiple_cooperatives_assigned'];
        }

        return ['involved' => true, 'id_seller' => (int) $rows[0]['id_ts_cooperative'],
            'basis' => 'order_line_assignment'];
    }
}
