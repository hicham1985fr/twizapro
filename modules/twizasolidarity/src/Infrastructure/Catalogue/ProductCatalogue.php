<?php
/**
 * TWIZA Solidarity — read-only access to the PrestaShop catalogue.
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  STRICTLY READ-ONLY. SELECT ONLY.                                       │
 * │                                                                         │
 * │  This class is the module's ONLY window onto `product`,                 │
 * │  `product_attribute` and their language tables. It contains no INSERT,  │
 * │  UPDATE or DELETE, and it must never gain one: TWIZA does not own the   │
 * │  catalogue, and an offer referencing a product changes nothing about    │
 * │  that product's price, stock, tax, reference or visibility.             │
 * │                                                                         │
 * │  There is also no database foreign key from an offer to a core table    │
 * │  (ADR-041). A product deleted in PrestaShop leaves an offer that        │
 * │  diagnostics report and that can never be active. It is not             │
 * │  cascade-deleted, and it is not silently repaired.                      │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * The selector is deliberately a bounded search rather than a full dropdown.
 * The store has 69 products today; a `SELECT *` that is fine at 69 is a
 * catastrophe at 20,000, and the boundary is invisible until it is crossed.
 * See ADR-049.
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Solidarity\Infrastructure\Catalogue;

final class ProductCatalogue
{
    /** Never return more than this from a search, whatever was asked. */
    public const SEARCH_LIMIT = 50;

    /** Below this, a search is a browse — refuse it rather than scan the table. */
    public const MIN_SEARCH_LENGTH = 2;

    /**
     * Tax rule groups flagged as a data-quality risk in P0.
     *
     * 65 of 69 products sit on "US-DC Rate (6%)", a demo leftover, while the
     * Moroccan groups exist and are unused. This is a *business* decision to
     * make, not something a module quietly rewrites, so it is surfaced as a
     * warning and never blocks anything (ADR-050).
     */
    public const RISKY_TAX_GROUP_PATTERN = '/^US-|United States|US-DC/i';

    /** @var \Db */
    private $db;

    public function __construct(?\Db $db = null)
    {
        $this->db = $db ?: \Db::getInstance(_PS_USE_SQL_SLAVE_);
    }

    /** Does this product row exist right now? */
    public function productExists(int $idProduct): bool
    {
        if ($idProduct <= 0) {
            return false;
        }

        return (int) $this->db->getValue(
            'SELECT COUNT(*) FROM `' . _DB_PREFIX_ . 'product` WHERE `id_product` = ' . (int) $idProduct
        ) > 0;
    }

    /**
     * The product row plus its translated name, or null.
     *
     * @return array<string, mixed>|null
     */
    public function findProduct(int $idProduct, int $idLang): ?array
    {
        if ($idProduct <= 0) {
            return null;
        }

        $rows = $this->db->executeS(
            'SELECT p.`id_product`, p.`reference`, p.`ean13`, p.`upc`, p.`active`,
                    p.`id_tax_rules_group`, pl.`name`
             FROM `' . _DB_PREFIX_ . 'product` p
             LEFT JOIN `' . _DB_PREFIX_ . 'product_lang` pl
                 ON pl.`id_product` = p.`id_product` AND pl.`id_lang` = ' . (int) $idLang . '
             WHERE p.`id_product` = ' . (int) $idProduct
        );

        if (!is_array($rows) || $rows === []) {
            return null;
        }

        return $rows[0];
    }

    /**
     * Search products by name, reference or id.
     *
     * @return array<int, array<string, mixed>>
     */
    public function searchProducts(string $term, int $idLang, int $limit = self::SEARCH_LIMIT): array
    {
        $term = trim($term);
        $limit = max(1, min($limit, self::SEARCH_LIMIT));

        /* An id is an exact lookup, so it escapes the minimum-length rule. */
        if (ctype_digit($term) && (int) $term > 0) {
            $product = $this->findProduct((int) $term, $idLang);

            return $product === null ? [] : [$product];
        }

        if (mb_strlen($term) < self::MIN_SEARCH_LENGTH) {
            return [];
        }

        $like = '%' . pSQL($term) . '%';

        $rows = $this->db->executeS(
            'SELECT p.`id_product`, p.`reference`, p.`active`, p.`id_tax_rules_group`, pl.`name`
             FROM `' . _DB_PREFIX_ . 'product` p
             LEFT JOIN `' . _DB_PREFIX_ . 'product_lang` pl
                 ON pl.`id_product` = p.`id_product` AND pl.`id_lang` = ' . (int) $idLang . '
             WHERE pl.`name` LIKE \'' . $like . '\' OR p.`reference` LIKE \'' . $like . '\'
             ORDER BY p.`active` DESC, pl.`name` ASC
             LIMIT ' . (int) $limit
        );

        return is_array($rows) ? $rows : [];
    }

    /**
     * A bounded list for the P4 form.
     *
     * Bounded on purpose: it returns at most SEARCH_LIMIT rows and reports
     * whether more exist, so the template can say so rather than silently
     * showing a truncated catalogue.
     *
     * @return array{products: array<int, array<string, mixed>>, total: int, truncated: bool}
     */
    public function listProducts(int $idLang, int $limit = self::SEARCH_LIMIT): array
    {
        $limit = max(1, min($limit, self::SEARCH_LIMIT));

        $total = (int) $this->db->getValue('SELECT COUNT(*) FROM `' . _DB_PREFIX_ . 'product`');

        $rows = $this->db->executeS(
            'SELECT p.`id_product`, p.`reference`, p.`active`, p.`id_tax_rules_group`, pl.`name`
             FROM `' . _DB_PREFIX_ . 'product` p
             LEFT JOIN `' . _DB_PREFIX_ . 'product_lang` pl
                 ON pl.`id_product` = p.`id_product` AND pl.`id_lang` = ' . (int) $idLang . '
             ORDER BY p.`active` DESC, pl.`name` ASC
             LIMIT ' . (int) $limit
        );

        $products = is_array($rows) ? $rows : [];

        return [
            'products' => $products,
            'total' => $total,
            'truncated' => $total > count($products),
        ];
    }

    /** Does this product have any combination at all? */
    public function productHasCombinations(int $idProduct): bool
    {
        if ($idProduct <= 0) {
            return false;
        }

        return (int) $this->db->getValue(
            'SELECT COUNT(*) FROM `' . _DB_PREFIX_ . 'product_attribute`
             WHERE `id_product` = ' . (int) $idProduct
        ) > 0;
    }

    /**
     * Which product does this combination belong to? 0 when it does not exist.
     *
     * This is the check that stops an offer pointing at another product's
     * combination — the failure that would otherwise be invisible until P5
     * tried to receive stock against it.
     */
    public function combinationProductId(int $idProductAttribute): int
    {
        if ($idProductAttribute <= 0) {
            return 0;
        }

        return (int) $this->db->getValue(
            'SELECT `id_product` FROM `' . _DB_PREFIX_ . 'product_attribute`
             WHERE `id_product_attribute` = ' . (int) $idProductAttribute
        );
    }

    /**
     * Combinations of one product, with a readable label.
     *
     * @return array<int, array<string, mixed>>
     */
    public function combinations(int $idProduct, int $idLang): array
    {
        if ($idProduct <= 0) {
            return [];
        }

        $rows = $this->db->executeS(
            'SELECT pa.`id_product_attribute`, pa.`reference`, pa.`ean13`,
                    GROUP_CONCAT(DISTINCT CONCAT(agl.`name`, \': \', al.`name`) ORDER BY agl.`name` SEPARATOR \', \') AS `label`
             FROM `' . _DB_PREFIX_ . 'product_attribute` pa
             LEFT JOIN `' . _DB_PREFIX_ . 'product_attribute_combination` pac
                 ON pac.`id_product_attribute` = pa.`id_product_attribute`
             LEFT JOIN `' . _DB_PREFIX_ . 'attribute_lang` al
                 ON al.`id_attribute` = pac.`id_attribute` AND al.`id_lang` = ' . (int) $idLang . '
             LEFT JOIN `' . _DB_PREFIX_ . 'attribute` a
                 ON a.`id_attribute` = pac.`id_attribute`
             LEFT JOIN `' . _DB_PREFIX_ . 'attribute_group_lang` agl
                 ON agl.`id_attribute_group` = a.`id_attribute_group` AND agl.`id_lang` = ' . (int) $idLang . '
             WHERE pa.`id_product` = ' . (int) $idProduct . '
             GROUP BY pa.`id_product_attribute`
             ORDER BY pa.`id_product_attribute` ASC'
        );

        return is_array($rows) ? $rows : [];
    }

    /**
     * Data-quality warnings for an offer form.
     *
     * These describe the catalogue, and P4 fixes none of them. Tax groups,
     * missing references and absent barcodes are business decisions
     * (ADR-050). Only the two structural failures — the product is gone, or
     * the combination does not belong to it — block activation, and they do so
     * through the validator, not here.
     *
     * @return array<int, array{key: string, blocking: bool}>
     */
    public function qualityWarnings(int $idProduct, int $idProductAttribute, int $idLang): array
    {
        $warnings = [];

        $product = $this->findProduct($idProduct, $idLang);

        if ($product === null) {
            return [['key' => 'product_missing', 'blocking' => true]];
        }

        if ((int) $product['active'] !== 1) {
            $warnings[] = ['key' => 'product_inactive', 'blocking' => false];
        }

        if (trim((string) $product['reference']) === '') {
            $warnings[] = ['key' => 'product_without_reference', 'blocking' => false];
        }

        if (trim((string) ($product['name'] ?? '')) === '') {
            $warnings[] = ['key' => 'product_without_default_name', 'blocking' => false];
        }

        if ($this->isRiskyTaxGroup((int) $product['id_tax_rules_group'])) {
            $warnings[] = ['key' => 'product_tax_group_warning', 'blocking' => false];
        }

        if ($idProductAttribute > 0) {
            $owner = $this->combinationProductId($idProductAttribute);

            if ($owner === 0) {
                $warnings[] = ['key' => 'combination_missing', 'blocking' => true];
            } elseif ($owner !== $idProduct) {
                $warnings[] = ['key' => 'combination_foreign', 'blocking' => true];
            } else {
                $reference = (string) $this->db->getValue(
                    'SELECT `reference` FROM `' . _DB_PREFIX_ . 'product_attribute`
                     WHERE `id_product_attribute` = ' . (int) $idProductAttribute
                );
                if (trim($reference) === '') {
                    $warnings[] = ['key' => 'combination_without_reference', 'blocking' => false];
                }
            }
        }

        return $warnings;
    }

    /** Is this tax rules group one of the demo leftovers flagged in P0? */
    public function isRiskyTaxGroup(int $idTaxRulesGroup): bool
    {
        if ($idTaxRulesGroup <= 0) {
            return false;
        }

        $name = (string) $this->db->getValue(
            'SELECT `name` FROM `' . _DB_PREFIX_ . 'tax_rules_group`
             WHERE `id_tax_rules_group` = ' . (int) $idTaxRulesGroup
        );

        return $name !== '' && preg_match(self::RISKY_TAX_GROUP_PATTERN, $name) === 1;
    }
}
