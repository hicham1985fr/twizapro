<?php
/**
 * TWIZA Templates — a template applied to many products: the run, and each
 * product's state before it (what an undo puts back). The module's own two
 * tables (step 4).
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Templates\Infrastructure;

if (!defined('_PS_VERSION_')) {
    exit;
}

final class RunRepository
{
    public const TABLE = 'ts_product_template_run';
    public const TABLE_ITEM = 'ts_product_template_run_item';

    /** @var \Db */
    private $db;

    public function __construct(?\Db $db = null)
    {
        $this->db = $db ?: \Db::getInstance();
    }

    /** @param int[] $productIds */
    public function create(int $idTemplate, string $kind, array $productIds, int $employee): int
    {
        $now = date('Y-m-d H:i:s');
        $ids = array_values(array_unique(array_filter(array_map('intval', $productIds), static function ($i) { return $i > 0; })));

        if (!$this->db->insert(self::TABLE, [
            'id_ts_product_template' => $idTemplate,
            'kind' => pSQL($kind),
            'status' => 'running',
            'total' => count($ids),
            'created_by_employee' => $employee,
            'created_at' => $now,
            'updated_at' => $now,
        ])) {
            return 0;
        }

        $id = (int) $this->db->Insert_ID();

        foreach (array_chunk($ids, 200) as $chunk) {
            $rows = [];

            foreach ($chunk as $idProduct) {
                $rows[] = ['id_ts_product_template_run' => $id, 'id_product' => $idProduct, 'state' => 'pending'];
            }

            $this->db->insert(self::TABLE_ITEM, $rows);
        }

        return $id;
    }

    /** @return array<string, mixed>|null */
    public function get(int $id): ?array
    {
        $row = $this->db->getRow('SELECT * FROM `' . _DB_PREFIX_ . self::TABLE . '` WHERE `id_ts_product_template_run` = ' . $id);

        if (!is_array($row) || $row === []) {
            return null;
        }

        $row['counts'] = [];

        foreach ((array) $this->db->executeS('SELECT `state`, COUNT(*) AS n FROM `' . _DB_PREFIX_ . self::TABLE_ITEM . '`
                WHERE `id_ts_product_template_run` = ' . $id . ' GROUP BY `state`') as $c) {
            $row['counts'][(string) $c['state']] = (int) $c['n'];
        }

        return $row;
    }

    /** @return array<int, array<string, mixed>> the latest runs, newest first */
    public function latest(int $limit = 10): array
    {
        return (array) $this->db->executeS('SELECT * FROM `' . _DB_PREFIX_ . self::TABLE . '`
            ORDER BY `id_ts_product_template_run` DESC LIMIT ' . max(1, $limit));
    }

    /** @return array<int, array<string, mixed>> */
    public function items(int $idRun, string $state, int $limit): array
    {
        return (array) $this->db->executeS('SELECT * FROM `' . _DB_PREFIX_ . self::TABLE_ITEM . '`
            WHERE `id_ts_product_template_run` = ' . $idRun . ' AND `state` = \'' . pSQL($state) . '\'
            ORDER BY `id_ts_product_template_run_item` ASC LIMIT ' . max(1, $limit));
    }

    /** @return array<int, array<string, mixed>> every item, for the account of a run */
    public function allItems(int $idRun): array
    {
        return (array) $this->db->executeS('SELECT `id_product`, `state`, `message` FROM `' . _DB_PREFIX_ . self::TABLE_ITEM . '`
            WHERE `id_ts_product_template_run` = ' . $idRun . ' ORDER BY `id_ts_product_template_run_item` ASC');
    }

    /** @param array<string, mixed> $fields */
    public function updateItem(int $idItem, array $fields): void
    {
        $data = [];

        foreach ($fields as $k => $v) {
            $data[$k] = $v === null ? null : pSQL((string) $v, true);
        }

        $this->db->update(self::TABLE_ITEM, $data, '`id_ts_product_template_run_item` = ' . $idItem, 0, true);
    }

    public function setStatus(int $idRun, string $status): void
    {
        $this->db->update(self::TABLE, ['status' => pSQL($status), 'updated_at' => date('Y-m-d H:i:s')],
            '`id_ts_product_template_run` = ' . $idRun);
    }
}
