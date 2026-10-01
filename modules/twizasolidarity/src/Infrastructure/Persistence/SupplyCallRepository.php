<?php
/**
 * TWIZA Solidarity — products put out to producers, and their answers
 * (ADR-310).
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  A PRODUCER READS ITS OWN ANSWER — NEVER ANOTHER'S.                    │
 * │                                                                        │
 * │  Every partner read carries it in the WHERE clause twice: as a        │
 * │  recipient of the call, and as the author of the answer. Only the     │
 * │  employee's reads join answers across partners.                       │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Solidarity\Infrastructure\Persistence;

use Db;
use Twiza\Solidarity\Domain\Cooperative\PartnerKind;
use Twiza\Solidarity\Domain\SupplyCall\SupplyCallRules;

if (!defined('_PS_VERSION_')) {
    exit;
}

final class SupplyCallRepository
{
    public const CALLS = 'ts_supply_call';
    public const RECIPIENTS = 'ts_supply_call_recipient';
    public const ANSWERS = 'ts_supply_call_answer';

    /** @var Db */
    private $db;

    public function __construct(?Db $db = null)
    {
        $this->db = $db ?: Db::getInstance();
    }

    /* ═══════════════════════════ TWIZA's side ═══════════════════════════ */

    /**
     * Who could be asked about this product: suppliers that declared a
     * speciality in one of its categories, or already supply a product of one
     * of them. A SUGGESTION — the employee chooses; the reason is kept.
     *
     * @return array<int, array{id: int, name: string, code: string, kind: string, reason: string}>
     */
    public function candidates(int $idProduct, int $idLang): array
    {
        $categories = array_map('intval', array_column($this->rows('SELECT `id_category` FROM `' . _DB_PREFIX_ . 'category_product`
             WHERE `id_product` = ' . (int) $idProduct . ' AND `id_category` > 2'), 'id_category'));

        if ($categories === []) {
            return [];
        }

        $in = implode(',', $categories);
        $kinds = implode('\', \'', array_map('pSQL', array_values(array_filter(PartnerKind::all(), [PartnerKind::class, 'supplies']))));

        return $this->rows('SELECT c.`id_ts_cooperative` AS `id`, c.`code`, c.`partner_kind` AS `kind`,
                    COALESCE(NULLIF(TRIM(cl.`display_name`), \'\'), c.`legal_name`) AS `name`,
                    IF(EXISTS(SELECT 1 FROM `' . _DB_PREFIX_ . 'ts_cooperative_category` s
                               WHERE s.`id_ts_cooperative` = c.`id_ts_cooperative` AND s.`id_category` IN (' . $in . ')),
                       \'' . SupplyCallRules::BY_SPECIALISATION . '\', \'' . SupplyCallRules::BY_OFFERS . '\') AS `reason`
               FROM `' . _DB_PREFIX_ . 'ts_cooperative` c
               LEFT JOIN `' . _DB_PREFIX_ . 'ts_cooperative_lang` cl
                      ON cl.`id_ts_cooperative` = c.`id_ts_cooperative` AND cl.`id_lang` = ' . (int) $idLang . '
              WHERE c.`active` = 1 AND c.`status` = \'approved\'
                AND c.`partner_kind` IN (\'' . $kinds . '\')
                AND (EXISTS(SELECT 1 FROM `' . _DB_PREFIX_ . 'ts_cooperative_category` s
                             WHERE s.`id_ts_cooperative` = c.`id_ts_cooperative` AND s.`id_category` IN (' . $in . '))
                  OR EXISTS(SELECT 1 FROM `' . _DB_PREFIX_ . 'ts_cooperative_product_offer` o
                              JOIN `' . _DB_PREFIX_ . 'category_product` cp ON cp.`id_product` = o.`id_product`
                             WHERE o.`id_ts_cooperative` = c.`id_ts_cooperative` AND o.`status` = \'approved\'
                               AND cp.`id_category` IN (' . $in . ')))
              ORDER BY `name` ASC');
    }

    /**
     * @param array<string, mixed> $call id_product, title, brief, quantity_wanted, closes_on
     * @param array<int, string>   $recipients id_ts_cooperative => reason
     */
    public function open(array $call, array $recipients, int $idEmployee): int
    {
        $this->db->execute('START TRANSACTION');

        try {
            $ok = $this->db->insert(self::CALLS, [
                'code' => pSQL('CALL-' . date('Ymd') . '-' . strtoupper(bin2hex(random_bytes(3)))),
                'id_product' => (int) $call['id_product'],
                'title' => pSQL((string) $call['title']),
                'brief' => $call['brief'] === '' ? null : pSQL((string) $call['brief'], true),
                'quantity_wanted' => $call['quantity_wanted'] === null ? null : (int) $call['quantity_wanted'],
                'closes_on' => pSQL((string) $call['closes_on']),
                'status' => SupplyCallRules::OPEN,
                'opened_by_employee' => (int) $idEmployee,
                'opened_at' => date('Y-m-d H:i:s'),
            ], true);

            $id = $ok ? (int) $this->db->Insert_ID() : 0;

            foreach ($recipients as $idPartner => $reason) {
                if ($id < 1 || !$this->db->insert(self::RECIPIENTS, ['id_ts_supply_call' => $id,
                        'id_ts_cooperative' => (int) $idPartner, 'reason' => pSQL($reason)])) {
                    $this->db->execute('ROLLBACK');

                    return 0;
                }
            }

            $this->db->execute('COMMIT');

            return $id;
        } catch (\Throwable $e) {
            $this->db->execute('ROLLBACK');

            return 0;
        }
    }

    public function close(int $idCall, string $status, int $idEmployee): bool
    {
        $this->db->update(self::CALLS, ['status' => pSQL($status), 'closed_by_employee' => (int) $idEmployee,
            'closed_at' => date('Y-m-d H:i:s')], '`id_ts_supply_call` = ' . (int) $idCall . ' AND `status` = \'' . SupplyCallRules::OPEN . '\'', 1);

        return $this->db->Affected_Rows() === 1;
    }

    /** @return array<int, array<string, mixed>> every call, open first, with its counts */
    public function all(int $idLang, int $limit = 100): array
    {
        return $this->rows('SELECT k.*, COALESCE(pl.`name`, CONCAT(\'#\', k.`id_product`)) AS `product_name`,
                    (SELECT COUNT(*) FROM `' . _DB_PREFIX_ . self::RECIPIENTS . '` r WHERE r.`id_ts_supply_call` = k.`id_ts_supply_call`) AS `asked`,
                    (SELECT COUNT(*) FROM `' . _DB_PREFIX_ . self::ANSWERS . '` a WHERE a.`id_ts_supply_call` = k.`id_ts_supply_call`
                      AND a.`status` IN (\'' . SupplyCallRules::ANSWER_SUBMITTED . '\', \'' . SupplyCallRules::ANSWER_ACCEPTED . '\', \'' . SupplyCallRules::ANSWER_DECLINED . '\')) AS `answered`
               FROM `' . _DB_PREFIX_ . self::CALLS . '` k
               LEFT JOIN `' . _DB_PREFIX_ . 'product_lang` pl
                      ON pl.`id_product` = k.`id_product` AND pl.`id_lang` = ' . (int) $idLang . '
                     AND pl.`id_shop` = ' . (int) \Context::getContext()->shop->id . '
              ORDER BY k.`status` = \'' . SupplyCallRules::OPEN . '\' DESC, k.`opened_at` DESC
              LIMIT ' . max(1, min(500, $limit)));
    }

    /** @return array<int, array<string, mixed>> every answer to a call, for the employee comparing them */
    public function answersTo(int $idCall, int $idLang): array
    {
        return $this->rows('SELECT a.*, c.`code` AS `partner_code`, c.`partner_kind`,
                    COALESCE(NULLIF(TRIM(cl.`display_name`), \'\'), c.`legal_name`) AS `partner_name`, sp.`code` AS `point_code`
               FROM `' . _DB_PREFIX_ . self::ANSWERS . '` a
               JOIN `' . _DB_PREFIX_ . 'ts_cooperative` c ON c.`id_ts_cooperative` = a.`id_ts_cooperative`
               LEFT JOIN `' . _DB_PREFIX_ . 'ts_cooperative_lang` cl
                      ON cl.`id_ts_cooperative` = c.`id_ts_cooperative` AND cl.`id_lang` = ' . (int) $idLang . '
               LEFT JOIN `' . _DB_PREFIX_ . 'ts_sales_point` sp ON sp.`id_ts_sales_point` = a.`id_ts_sales_point`
              WHERE a.`id_ts_supply_call` = ' . (int) $idCall . '
              ORDER BY a.`status` = \'' . SupplyCallRules::ANSWER_SUBMITTED . '\' DESC, a.`purchase_price` ASC, a.`answered_at` ASC');
    }

    /** @return array<int, array<string, mixed>> */
    public function recipientsOf(int $idCall, int $idLang): array
    {
        return $this->rows('SELECT r.`id_ts_cooperative`, r.`reason`, c.`code`,
                    COALESCE(NULLIF(TRIM(cl.`display_name`), \'\'), c.`legal_name`) AS `name`
               FROM `' . _DB_PREFIX_ . self::RECIPIENTS . '` r
               JOIN `' . _DB_PREFIX_ . 'ts_cooperative` c ON c.`id_ts_cooperative` = r.`id_ts_cooperative`
               LEFT JOIN `' . _DB_PREFIX_ . 'ts_cooperative_lang` cl
                      ON cl.`id_ts_cooperative` = c.`id_ts_cooperative` AND cl.`id_lang` = ' . (int) $idLang . '
              WHERE r.`id_ts_supply_call` = ' . (int) $idCall . ' ORDER BY `name` ASC');
    }

    /** @return array<string, mixed>|null */
    public function findCall(int $idCall): ?array
    {
        $row = $this->db->getRow('SELECT * FROM `' . _DB_PREFIX_ . self::CALLS . '` WHERE `id_ts_supply_call` = ' . (int) $idCall);

        return is_array($row) && $row !== [] ? $row : null;
    }

    /** @return array<string, mixed>|null */
    public function findAnswer(int $idAnswer): ?array
    {
        $row = $this->db->getRow('SELECT * FROM `' . _DB_PREFIX_ . self::ANSWERS . '` WHERE `id_ts_supply_call_answer` = ' . (int) $idAnswer);

        return is_array($row) && $row !== [] ? $row : null;
    }

    /**
     * Accept: seed a DRAFT offer with the answer's terms, then close the
     * answer on it — both, or neither. The offer is inactive and unchecked:
     * it takes the usual approval path.
     */
    public function accept(array $answer, array $call, int $idEmployee): int
    {
        $now = date('Y-m-d H:i:s');
        $this->db->execute('START TRANSACTION');

        try {
            $ok = $this->db->insert(OfferRepository::TABLE, [
                'code' => pSQL('OFR-' . date('Ymd') . '-' . strtoupper(bin2hex(random_bytes(3)))),
                'id_ts_cooperative' => (int) $answer['id_ts_cooperative'],
                'id_product' => (int) $call['id_product'],
                'id_product_attribute' => 0,
                'purchase_price' => pSQL((string) $answer['purchase_price']),
                'currency_iso' => pSQL((string) $answer['currency_iso']),
                'minimum_quantity' => 1,
                'maximum_quantity' => null,
                'preparation_days_min' => (int) $answer['preparation_days_min'],
                'preparation_days_max' => (int) $answer['preparation_days_max'],
                'production_capacity_quantity' => $answer['capacity_quantity'] === null ? null : (int) $answer['capacity_quantity'],
                'production_capacity_period' => $answer['capacity_period'] === null ? null : pSQL((string) $answer['capacity_period']),
                'default_supply_mode' => 'consignment',
                'status' => 'draft',
                'eligibility_status' => 'unchecked',
                'active' => 0,
                'notes_internal' => pSQL('Seeded from the answer to product call ' . (string) $call['code'] . ' (ADR-310): '
                    . (int) $answer['quantity_offered'] . ' units offered, to be sent to sales point #' . (int) $answer['id_ts_sales_point'] . '.'),
                'created_at' => $now,
                'updated_at' => $now,
            ], true);

            $idOffer = $ok ? (int) $this->db->Insert_ID() : 0;

            if ($idOffer > 0) {
                $this->db->update(self::ANSWERS, ['status' => SupplyCallRules::ANSWER_ACCEPTED, 'decided_by_employee' => (int) $idEmployee,
                    'decided_at' => $now, 'resulting_id_offer' => $idOffer],
                    '`id_ts_supply_call_answer` = ' . (int) $answer['id_ts_supply_call_answer'] . ' AND `status` = \'' . SupplyCallRules::ANSWER_SUBMITTED . '\'', 1);
            }

            if ($idOffer < 1 || $this->db->Affected_Rows() !== 1) {
                $this->db->execute('ROLLBACK');

                return 0;
            }

            $this->db->execute('COMMIT');

            return $idOffer;
        } catch (\Throwable $e) {
            $this->db->execute('ROLLBACK');

            return 0;
        }
    }

    public function decline(int $idAnswer, int $idEmployee, string $reason): bool
    {
        $this->db->update(self::ANSWERS, ['status' => SupplyCallRules::ANSWER_DECLINED, 'decided_by_employee' => (int) $idEmployee,
            'decided_at' => date('Y-m-d H:i:s'), 'decision_reason' => pSQL($reason)],
            '`id_ts_supply_call_answer` = ' . (int) $idAnswer . ' AND `status` = \'' . SupplyCallRules::ANSWER_SUBMITTED . '\'', 1);

        return $this->db->Affected_Rows() === 1;
    }

    public function openCount(): int
    {
        return (int) $this->db->getValue('SELECT COUNT(*) FROM `' . _DB_PREFIX_ . self::ANSWERS . '`
             WHERE `status` = \'' . SupplyCallRules::ANSWER_SUBMITTED . '\'');
    }

    /* ═══════════════════════════ the producer's side ═══════════════════════════ */

    /**
     * The calls this partner was asked, newest first, each with ITS latest
     * answer — never another partner's.
     *
     * @return array<int, array<string, mixed>>
     */
    public function callsFor(int $idPartner, int $idLang): array
    {
        return $this->rows('SELECT k.`id_ts_supply_call`, k.`code`, k.`title`, k.`brief`, k.`quantity_wanted`, k.`closes_on`, k.`status`,
                    COALESCE(pl.`name`, CONCAT(\'#\', k.`id_product`)) AS `product_name`,
                    a.`id_ts_supply_call_answer` AS `answer_id`, a.`status` AS `answer_status`, a.`purchase_price`, a.`currency_iso`,
                    a.`preparation_days_min`, a.`preparation_days_max`, a.`capacity_quantity`, a.`capacity_period`,
                    a.`quantity_offered`, a.`note` AS `answer_note`, a.`answered_at`, a.`decision_reason`,
                    a.`received_via`, a.`received_on`,
                    sp.`code` AS `point_code`
               FROM `' . _DB_PREFIX_ . self::RECIPIENTS . '` r
               JOIN `' . _DB_PREFIX_ . self::CALLS . '` k ON k.`id_ts_supply_call` = r.`id_ts_supply_call`
               LEFT JOIN `' . _DB_PREFIX_ . 'product_lang` pl
                      ON pl.`id_product` = k.`id_product` AND pl.`id_lang` = ' . (int) $idLang . '
                     AND pl.`id_shop` = ' . (int) \Context::getContext()->shop->id . '
               LEFT JOIN `' . _DB_PREFIX_ . self::ANSWERS . '` a
                      ON a.`id_ts_supply_call_answer` = (SELECT MAX(x.`id_ts_supply_call_answer`) FROM `' . _DB_PREFIX_ . self::ANSWERS . '` x
                           WHERE x.`id_ts_supply_call` = k.`id_ts_supply_call` AND x.`id_ts_cooperative` = ' . (int) $idPartner . ')
               LEFT JOIN `' . _DB_PREFIX_ . 'ts_sales_point` sp ON sp.`id_ts_sales_point` = a.`id_ts_sales_point`
              WHERE r.`id_ts_cooperative` = ' . (int) $idPartner . ' AND k.`status` <> \'' . SupplyCallRules::CANCELLED . '\'
              ORDER BY k.`status` = \'' . SupplyCallRules::OPEN . '\' DESC, k.`closes_on` ASC');
    }

    /** Was this partner asked, and is the call still open to answers today? */
    public function mayAnswer(int $idPartner, int $idCall): bool
    {
        return (int) $this->db->getValue('SELECT COUNT(*) FROM `' . _DB_PREFIX_ . self::RECIPIENTS . '` r
             JOIN `' . _DB_PREFIX_ . self::CALLS . '` k ON k.`id_ts_supply_call` = r.`id_ts_supply_call`
             WHERE r.`id_ts_supply_call` = ' . (int) $idCall . ' AND r.`id_ts_cooperative` = ' . (int) $idPartner . '
               AND k.`status` = \'' . SupplyCallRules::OPEN . '\' AND k.`closes_on` >= CURDATE()
               /* A producer TWIZA did not retain does not answer the same call again:
                  a second, lower price would make the call an auction (owner, 2026-09-30). */
               AND NOT EXISTS (SELECT 1 FROM `' . _DB_PREFIX_ . self::ANSWERS . '` a
                                WHERE a.`id_ts_supply_call` = k.`id_ts_supply_call` AND a.`id_ts_cooperative` = r.`id_ts_cooperative`
                                  AND a.`status` = \'' . SupplyCallRules::ANSWER_DECLINED . '\')') > 0;
    }

    public function clientKeyUsed(string $key): bool
    {
        return (int) $this->db->getValue('SELECT COUNT(*) FROM `' . _DB_PREFIX_ . self::ANSWERS . '`
             WHERE `client_key` = \'' . pSQL($key) . '\'') > 0;
    }

    /** @return int the id, 0 on failure, -1 when this partner already has a live answer to this call */
    public function answer(array $row): int
    {
        try {
            $ok = $this->db->insert(self::ANSWERS, [
                'id_ts_supply_call' => (int) $row['id_call'],
                'id_ts_cooperative' => (int) $row['id_ts_cooperative'],
                'status' => SupplyCallRules::ANSWER_SUBMITTED,
                'purchase_price' => pSQL((string) $row['price']),
                'currency_iso' => 'MAD',
                'preparation_days_min' => (int) $row['lead_min'],
                'preparation_days_max' => (int) $row['lead_max'],
                'capacity_quantity' => $row['capacity_quantity'] === '' ? null : (int) $row['capacity_quantity'],
                'capacity_period' => $row['capacity_quantity'] === '' ? null : pSQL((string) $row['capacity_period']),
                'quantity_offered' => (int) $row['quantity'],
                'id_ts_sales_point' => (int) $row['id_point'],
                'note' => $row['note'] === '' ? null : pSQL((string) $row['note']),
                'answered_by_customer' => (int) $row['customer'],
                /* ADR-320 — set only when an employee recorded it for the producer. */
                'recorded_by_employee' => empty($row['recorded_by_employee']) ? null : (int) $row['recorded_by_employee'],
                'received_via' => empty($row['received_via']) ? null : pSQL((string) $row['received_via']),
                'received_on' => empty($row['received_on']) ? null : pSQL((string) $row['received_on']),
                'answered_at' => date('Y-m-d H:i:s'),
                'client_key' => pSQL((string) $row['client_key']),
            ], true);
        } catch (\Throwable $e) {
            return stripos($e->getMessage(), 'uq_ts_supply_call_answer_live') !== false ? -1 : 0;
        }

        if (!$ok) {
            /* Db::insert() may answer false without throwing: the duplicate is
               then only in the message (found in review, 2026-10-01). */
            return stripos((string) $this->db->getMsgError(), 'uq_ts_supply_call_answer_live') !== false ? -1 : 0;
        }

        return (int) $this->db->Insert_ID();
    }

    public function withdraw(int $idAnswer, int $idPartner): bool
    {
        $this->db->update(self::ANSWERS, ['status' => SupplyCallRules::ANSWER_WITHDRAWN],
            '`id_ts_supply_call_answer` = ' . (int) $idAnswer . ' AND `id_ts_cooperative` = ' . (int) $idPartner
            . ' AND `status` = \'' . SupplyCallRules::ANSWER_SUBMITTED . '\'', 1);

        return $this->db->Affected_Rows() === 1;
    }

    /** @return array<int, array<string, mixed>> */
    private function rows(string $sql): array
    {
        $rows = $this->db->executeS($sql);

        return is_array($rows) ? $rows : [];
    }
}
