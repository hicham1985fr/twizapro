<?php
/**
 * TWIZA Templates — the module's own tables, and nothing else.
 *
 * A template is one row, one row per language (its name and the two base
 * texts), and one row per thing it sets: a category, a feature value, or an
 * element a provider module answers for (`x:badges`, `x:collections`).
 * Which product was made from which template is the fourth table, written
 * from step 2 on.
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Templates\Infrastructure;

if (!defined('_PS_VERSION_')) {
    exit;
}

final class TemplateRepository
{
    public const TABLE = 'ts_product_template';
    public const TABLE_LANG = 'ts_product_template_lang';
    public const TABLE_ITEM = 'ts_product_template_item';
    public const TABLE_PRODUCT = 'ts_product_template_product';

    public const KIND_CATEGORY = 'category';
    public const KIND_FEATURE = 'feature_value';
    public const KIND_ELEMENT_PREFIX = 'x:';

    /** @var \Db */
    private $db;

    public function __construct(?\Db $db = null)
    {
        $this->db = $db ?: \Db::getInstance();
    }

    /**
     * Every template, named in $idLang, with how much it sets and how many
     * products were made from it.
     *
     * @return array<int, array<string, mixed>>
     */
    public function all(int $idLang): array
    {
        $rows = $this->db->executeS(
            'SELECT t.*, l.`name`,
                    (SELECT COUNT(*) FROM `' . _DB_PREFIX_ . self::TABLE_ITEM . '` i
                      WHERE i.`id_ts_product_template` = t.`id_ts_product_template`) AS `items`,
                    (SELECT COUNT(*) FROM `' . _DB_PREFIX_ . self::TABLE_PRODUCT . '` p
                      WHERE p.`id_ts_product_template` = t.`id_ts_product_template`) AS `products`
               FROM `' . _DB_PREFIX_ . self::TABLE . '` t
               LEFT JOIN `' . _DB_PREFIX_ . self::TABLE_LANG . '` l
                      ON l.`id_ts_product_template` = t.`id_ts_product_template` AND l.`id_lang` = ' . $idLang . '
              ORDER BY t.`position` ASC, l.`name` ASC, t.`id_ts_product_template` ASC'
        );

        return is_array($rows) ? $rows : [];
    }

    /**
     * One template as TemplateSpec shapes it — or null.
     *
     * @return array<string, mixed>|null
     */
    public function get(int $id): ?array
    {
        $row = $this->db->getRow('SELECT * FROM `' . _DB_PREFIX_ . self::TABLE . '` WHERE `id_ts_product_template` = ' . $id);

        if (!is_array($row) || $row === []) {
            return null;
        }

        $spec = [
            'id' => $id,
            'active' => (int) $row['active'] === 1,
            'names' => [],
            'categories' => [],
            'default_category' => (int) $row['id_category_default'],
            'features' => [],
            'elements' => [],
            'description_short' => [],
            'description' => [],
            'tax' => $row['id_tax_rules_group'] === null ? null : (int) $row['id_tax_rules_group'],
            'visibility' => $row['visibility'] === null ? null : (string) $row['visibility'],
            'condition' => $row['product_condition'] === null ? null : (string) $row['product_condition'],
            'weight' => $row['weight'] === null ? null : (float) $row['weight'],
            'updated_at' => (string) $row['updated_at'],
        ];

        foreach ((array) $this->db->executeS('SELECT * FROM `' . _DB_PREFIX_ . self::TABLE_LANG . '` WHERE `id_ts_product_template` = ' . $id) as $l) {
            $idLang = (int) $l['id_lang'];
            $spec['names'][$idLang] = (string) $l['name'];
            $spec['description_short'][$idLang] = $l['description_short'] === null ? null : (string) $l['description_short'];
            $spec['description'][$idLang] = $l['description'] === null ? null : (string) $l['description'];
        }

        foreach ((array) $this->db->executeS('SELECT * FROM `' . _DB_PREFIX_ . self::TABLE_ITEM . '`
                WHERE `id_ts_product_template` = ' . $id . ' ORDER BY `id_ts_product_template_item` ASC') as $i) {
            $kind = (string) $i['kind'];

            if ($kind === self::KIND_CATEGORY) {
                $spec['categories'][] = (int) $i['ref_id'];
            } elseif ($kind === self::KIND_FEATURE) {
                $spec['features'][(int) $i['ref_parent']] = (int) $i['ref_id'];
            } elseif (strpos($kind, self::KIND_ELEMENT_PREFIX) === 0) {
                $spec['elements'][substr($kind, strlen(self::KIND_ELEMENT_PREFIX))][] = (int) $i['ref_id'];
            }
        }

        ksort($spec['features']);

        return $spec;
    }

    /**
     * Write a template (new when $id is 0) — every part replaced, in one
     * transaction, so a template is never half saved.
     *
     * @param array<string, mixed> $spec as TemplateSpec::fromPost() returns it
     */
    public function save(int $id, array $spec, int $employee): int
    {
        $now = date('Y-m-d H:i:s');
        $fields = [
            'active' => !empty($spec['active']) ? 1 : 0,
            'id_category_default' => (int) $spec['default_category'] > 0 ? (int) $spec['default_category'] : null,
            'id_tax_rules_group' => $spec['tax'] === null ? null : (int) $spec['tax'],
            'visibility' => $spec['visibility'] === null ? null : pSQL((string) $spec['visibility']),
            'product_condition' => $spec['condition'] === null ? null : pSQL((string) $spec['condition']),
            'weight' => $spec['weight'] === null ? null : (float) $spec['weight'],
            'updated_by_employee' => $employee,
            'updated_at' => $now,
        ];

        $this->db->execute('START TRANSACTION');

        try {
            if ($id > 0) {
                $this->db->update(self::TABLE, $fields, '`id_ts_product_template` = ' . $id, 0, true);
            } else {
                $fields['created_by_employee'] = $employee;
                $fields['created_at'] = $now;
                $fields['position'] = (int) $this->db->getValue('SELECT COALESCE(MAX(`position`), 0) + 1 FROM `' . _DB_PREFIX_ . self::TABLE . '`');

                if (!$this->db->insert(self::TABLE, $fields, true)) {
                    throw new \RuntimeException('insert');
                }

                $id = (int) $this->db->Insert_ID();
            }

            $this->db->delete(self::TABLE_LANG, '`id_ts_product_template` = ' . $id);

            foreach ((array) $spec['names'] as $idLang => $name) {
                $short = $spec['description_short'][$idLang] ?? null;
                $long = $spec['description'][$idLang] ?? null;
                $this->db->insert(self::TABLE_LANG, [
                    'id_ts_product_template' => $id,
                    'id_lang' => (int) $idLang,
                    'name' => pSQL((string) $name),
                    'description_short' => $short === null ? null : pSQL((string) $short, true),
                    'description' => $long === null ? null : pSQL((string) $long, true),
                ], true);
            }

            $this->db->delete(self::TABLE_ITEM, '`id_ts_product_template` = ' . $id);
            $items = [];

            foreach ((array) $spec['categories'] as $c) {
                $items[] = [self::KIND_CATEGORY, (int) $c, 0];
            }

            foreach ((array) $spec['features'] as $f => $v) {
                $items[] = [self::KIND_FEATURE, (int) $v, (int) $f];
            }

            foreach ((array) $spec['elements'] as $key => $ids) {
                foreach ((array) $ids as $ref) {
                    $items[] = [self::KIND_ELEMENT_PREFIX . $key, (int) $ref, 0];
                }
            }

            foreach ($items as [$kind, $ref, $parent]) {
                $this->db->insert(self::TABLE_ITEM, [
                    'id_ts_product_template' => $id,
                    'kind' => pSQL($kind),
                    'ref_id' => $ref,
                    'ref_parent' => $parent,
                ]);
            }

            $this->db->execute('COMMIT');
        } catch (\Throwable $e) {
            $this->db->execute('ROLLBACK');

            return 0;
        }

        return $id;
    }

    /**
     * A template goes; the products made from it keep everything it gave
     * them (it was copied once), and only lose the record of where it came
     * from.
     */
    public function delete(int $id): bool
    {
        $ok = $this->db->delete(self::TABLE, '`id_ts_product_template` = ' . $id);
        $this->db->delete(self::TABLE_LANG, '`id_ts_product_template` = ' . $id);
        $this->db->delete(self::TABLE_ITEM, '`id_ts_product_template` = ' . $id);
        $this->db->delete(self::TABLE_PRODUCT, '`id_ts_product_template` = ' . $id);

        return (bool) $ok;
    }

    /** Which template a product was made from — one row per product, the latest wins. */
    public function link(int $idProduct, int $idTemplate, int $employee): bool
    {
        return (bool) $this->db->execute('REPLACE INTO `' . _DB_PREFIX_ . self::TABLE_PRODUCT . '`
            (`id_product`, `id_ts_product_template`, `applied_at`, `applied_by_employee`)
            VALUES (' . $idProduct . ', ' . $idTemplate . ', \'' . date('Y-m-d H:i:s') . '\', ' . $employee . ')');
    }

    /** The product no longer records a template (an undo of its first one). */
    public function unlink(int $idProduct): bool
    {
        return (bool) $this->db->delete(self::TABLE_PRODUCT, '`id_product` = ' . $idProduct);
    }

    /** @return array<string, mixed>|null */
    public function templateOf(int $idProduct): ?array
    {
        $row = $this->db->getRow('SELECT * FROM `' . _DB_PREFIX_ . self::TABLE_PRODUCT . '` WHERE `id_product` = ' . $idProduct);

        return is_array($row) && $row !== [] ? $row : null;
    }

    public function setActive(int $id, bool $active, int $employee): bool
    {
        return (bool) $this->db->update(self::TABLE, [
            'active' => $active ? 1 : 0,
            'updated_by_employee' => $employee,
            'updated_at' => date('Y-m-d H:i:s'),
        ], '`id_ts_product_template` = ' . $id);
    }
}
