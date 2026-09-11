<?php
/**
 * TWIZA Solidarity — which machines exist, and which of them may sell.
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  THE COLUMN CAME FIFTEEN PHASES BEFORE THE REGISTRY.                   │
 * │                                                                        │
 * │  `ts_cart_context.kiosk_device_id` has existed since P8, and a         │
 * │  diagnostic has called a kiosk context without one an ERROR for just   │
 * │  as long. But nothing said which devices EXIST, so the column held     │
 * │  whatever string the caller typed and « which machine sold that? »     │
 * │  had no answer better than that string.                                │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Solidarity\Infrastructure\Persistence;

use Twiza\Solidarity\Domain\Kiosk\KioskDeviceStatus;

if (!defined('_PS_VERSION_')) {
    exit;
}

final class KioskDeviceRepository
{
    public const TABLE = 'ts_kiosk_device';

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

    /**
     * May a quote be taken on this machine, at this point, right now?
     *
     * ┌────────────────────────────────────────────────────────────────────┐
     * │  THE ONE QUESTION THE REST OF THE MODULE ASKS.                     │
     * │                                                                    │
     * │  Three conditions, and the third is the one a registry exists for: │
     * │  the device must belong to the sales point the basket is being     │
     * │  served from. A machine in one showroom quoting against another's  │
     * │  shelf is how stock gets promised in a town the customer is not    │
     * │  standing in — and before this table, nothing could tell.          │
     * └────────────────────────────────────────────────────────────────────┘
     *
     * A point of 0 means the caller named no sales point. That is refused
     * rather than treated as « any point »: an unplaced kiosk is exactly the
     * case this method exists to catch.
     */
    public function maySell(string $deviceKey, int $idSalesPoint): bool
    {
        return $this->refusalFor($deviceKey, $idSalesPoint) === '';
    }

    /* ── The four ways a kiosk can be unable to sell ──
       Named separately because they are four different jobs for whoever is
       standing in front of the dark screen: register the machine, commission
       it, move it back to its own showroom, or stop using a retired one. The
       first version of this gate returned one code for all four, and the
       probe that found that out was reading its own output. */

    /** No row answers to that key. */
    public const REFUSAL_UNKNOWN = 'kiosk_device_unknown';

    /** Registered, but draft, suspended or retired. */
    public const REFUSAL_NOT_IN_SERVICE = 'kiosk_device_not_in_service';

    /** In service — in a different showroom from the one being served. */
    public const REFUSAL_OTHER_POINT = 'kiosk_device_other_sales_point';

    /** The caller named no showroom at all. */
    public const REFUSAL_NO_POINT = 'kiosk_device_without_sales_point';

    /**
     * Why this machine may not quote here — or '' when it may.
     *
     * A sales point of 0 is refused rather than read as « any point »: an
     * unplaced kiosk is exactly the case this registry exists to catch.
     */
    public function refusalFor(string $deviceKey, int $idSalesPoint): string
    {
        if ($deviceKey === '') {
            return self::REFUSAL_UNKNOWN;
        }

        if ($idSalesPoint < 1) {
            return self::REFUSAL_NO_POINT;
        }

        $row = $this->find($deviceKey);

        if ($row === null) {
            return self::REFUSAL_UNKNOWN;
        }

        /* The showroom is checked BEFORE the status, because « this machine
           belongs somewhere else » is true whatever its status, and telling
           somebody to commission a machine that is in another town would send
           them to fix the wrong thing. */
        if ((int) $row['id_ts_sales_point'] !== $idSalesPoint) {
            return self::REFUSAL_OTHER_POINT;
        }

        if (!KioskDeviceStatus::maySell((string) $row['device_status'], (int) $row['active'] === 1)) {
            return self::REFUSAL_NOT_IN_SERVICE;
        }

        return '';
    }

    /** @return array<string, mixed>|null */
    public function find(string $deviceKey): ?array
    {
        if ($deviceKey === '') {
            return null;
        }

        $row = $this->db->getRow(
            'SELECT * FROM `' . $this->t(self::TABLE) . '`
              WHERE `device_key` = \'' . pSQL($deviceKey) . '\''
        );

        return is_array($row) && $row !== [] ? $row : null;
    }

    /** @return array<string, mixed>|null */
    public function findById(int $id): ?array
    {
        $row = $this->db->getRow(
            'SELECT * FROM `' . $this->t(self::TABLE) . '`
              WHERE `id_ts_kiosk_device` = ' . (int) $id
        );

        return is_array($row) && $row !== [] ? $row : null;
    }

    /**
     * Every device, newest first, optionally at one point.
     *
     * @return array<int, array<string, mixed>>
     */
    public function search(int $idSalesPoint = 0): array
    {
        $rows = $this->db->executeS(
            'SELECT d.*, sp.`code` AS `point_code`, sp.`legal_name` AS `point_name`
               FROM `' . $this->t(self::TABLE) . '` d
               LEFT JOIN `' . $this->t('ts_sales_point') . '` sp
                 ON sp.`id_ts_sales_point` = d.`id_ts_sales_point`'
            . ($idSalesPoint > 0 ? ' WHERE d.`id_ts_sales_point` = ' . (int) $idSalesPoint : '')
            . ' ORDER BY d.`id_ts_sales_point`, d.`device_key`'
        );

        return is_array($rows) ? $rows : [];
    }

    public function countAll(): int
    {
        return (int) $this->db->getValue('SELECT COUNT(*) FROM `' . $this->t(self::TABLE) . '`');
    }

    public function countSellable(): int
    {
        return (int) $this->db->getValue(
            'SELECT COUNT(*) FROM `' . $this->t(self::TABLE) . '`
              WHERE `device_status` = \'' . pSQL(KioskDeviceStatus::ACTIVE) . '\' AND `active` = 1'
        );
    }

    /**
     * Register a machine, or change one already registered.
     *
     * The KEY is written once and never rewritten. A context stores the key,
     * so changing it would silently detach every context that machine ever
     * served from the row that explains it — the rename would look like a
     * tidy-up and behave like a deletion.
     *
     * @param array<string, mixed> $data
     *
     * @return int the device id, or 0
     */
    public function save(int $id, array $data): int
    {
        $now = date('Y-m-d H:i:s');
        $status = (string) ($data['device_status'] ?? KioskDeviceStatus::default());

        if (!KioskDeviceStatus::isValid($status)) {
            return 0;
        }

        /* The invariant, enforced on the way in rather than trusted: only an
           `active` status may carry `active = 1`. A row that is suspended and
           active at once is two answers to one question. */
        $active = !empty($data['active']) && KioskDeviceStatus::canBeActive($status) ? 1 : 0;

        $fields = [
            'id_ts_sales_point' => (int) ($data['id_ts_sales_point'] ?? 0),
            'label' => pSQL((string) ($data['label'] ?? '')),
            'device_status' => pSQL($status),
            'active' => $active,
            'updated_at' => pSQL($now),
        ];

        if ($id > 0) {
            return $this->db->update(self::TABLE, $fields, '`id_ts_kiosk_device` = ' . (int) $id)
                ? $id : 0;
        }

        $fields['device_key'] = pSQL((string) ($data['device_key'] ?? ''));
        $fields['created_at'] = pSQL($now);

        if ($fields['device_key'] === '' || $fields['id_ts_sales_point'] < 1) {
            return 0;
        }

        return $this->db->insert(self::TABLE, $fields) ? (int) $this->db->Insert_ID() : 0;
    }

    /**
     * The machine says it is alive.
     *
     * Called when a kiosk quotes. A showroom manager's first question about a
     * dark screen is « when did it last do anything? », and the honest answer
     * is the last time it actually did — not the last time somebody opened
     * its settings page.
     */
    public function touch(string $deviceKey): bool
    {
        if ($deviceKey === '') {
            return false;
        }

        return (bool) $this->db->execute(
            'UPDATE `' . $this->t(self::TABLE) . '`
                SET `last_seen_at` = \'' . pSQL(date('Y-m-d H:i:s')) . '\'
              WHERE `device_key` = \'' . pSQL($deviceKey) . '\''
        );
    }

    /**
     * Device keys that appear on a cart context but answer to no row.
     *
     * The cost of referring by key rather than by id, stated and measured
     * rather than hidden: a context can name a machine nobody registered.
     * That is a reportable fact, not a broken join.
     *
     * @return array<int, string>
     */
    public function unregisteredKeysOnContexts(int $limit = 20): array
    {
        $rows = $this->db->executeS(
            'SELECT DISTINCT c.`kiosk_device_id`
               FROM `' . $this->t('ts_cart_context') . '` c
               LEFT JOIN `' . $this->t(self::TABLE) . '` d ON d.`device_key` = c.`kiosk_device_id`
              WHERE c.`kiosk_device_id` IS NOT NULL AND c.`kiosk_device_id` <> \'\'
                AND d.`id_ts_kiosk_device` IS NULL
              LIMIT ' . max(1, min(200, $limit))
        );

        $keys = [];

        foreach ((array) $rows as $row) {
            $keys[] = (string) $row['kiosk_device_id'];
        }

        return $keys;
    }
}
