<?php
/**
 * TWIZA Keywords — which sources each ACTIVE product belongs to. Read-only.
 *
 *   · category       — the product is linked to the category or, in subtree
 *                      scope, to any category under it (R4: a parent's words
 *                      reach every level below it);
 *   · feature_value  — the product carries the value;
 *   · name_term      — the term is in the product's name, in ANY language, at
 *                      word boundaries: « Huile d'Argan » in French, « أركان »
 *                      typed by an Arabic visitor — two strings, one product;
 *   · anything else  — asked of the module that owns it (KeywordSources).
 *
 * Only sources that hand down a word are looked at: a category with no word
 * costs nothing.
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Keywords\Infrastructure;

use Db;
use Twiza\Keywords\Domain\SourceType;
use Twiza\Keywords\Extension\KeywordSources;

if (!defined('_PS_VERSION_')) {
    exit;
}

final class ProductSourceQuery
{
    /** @var Db */
    private $db;

    public function __construct(?Db $db = null)
    {
        $this->db = $db ?: Db::getInstance();
    }

    /**
     * id_product => [source key], or NULL when a provided kind could not be
     * answered (never read as « no member »).
     *
     * @param array<string, int[]> $sourceIds type => ids that hand down a word
     * @param array<int, string>   $terms     id => term
     * @param int[]|null           $only      these products, or every active one
     *
     * @return array<int, string[]>|null
     */
    public function forProducts(array $sourceIds, array $terms, string $categoryScope, ?array $only = null): ?array
    {
        $P = _DB_PREFIX_;
        $in = $only === null ? '' : ' AND p.`id_product` IN (' . (implode(', ', array_map('intval', $only)) ?: '0') . ')';
        $out = [];
        $add = static function (int $idProduct, string $key) use (&$out): void {
            $out[$idProduct][$key] = true;
        };

        /* ── feature values ── */
        if (!empty($sourceIds[SourceType::FEATURE_VALUE])) {
            foreach ((array) $this->db->executeS('SELECT DISTINCT fp.`id_product`, fp.`id_feature_value`
                  FROM `' . $P . 'feature_product` fp
                  JOIN `' . $P . 'product` p ON p.`id_product` = fp.`id_product` AND p.`active` = 1
                 WHERE fp.`id_feature_value` IN (' . implode(', ', array_map('intval', $sourceIds[SourceType::FEATURE_VALUE])) . ')' . $in) as $r) {
                $add((int) $r['id_product'], SourceType::key(SourceType::FEATURE_VALUE, (int) $r['id_feature_value']));
            }
        }

        /* ── categories: the link itself, or anywhere in the subtree ── */
        if (!empty($sourceIds[SourceType::CATEGORY])) {
            $ids = implode(', ', array_map('intval', $sourceIds[SourceType::CATEGORY]));
            $sql = $categoryScope === SourceType::SCOPE_DIRECT
                ? 'SELECT DISTINCT cp.`id_product`, cp.`id_category` AS source
                     FROM `' . $P . 'category_product` cp
                     JOIN `' . $P . 'product` p ON p.`id_product` = cp.`id_product` AND p.`active` = 1
                    WHERE cp.`id_category` IN (' . $ids . ')' . $in
                : 'SELECT DISTINCT cp.`id_product`, src.`id_category` AS source
                     FROM `' . $P . 'category` src
                     JOIN `' . $P . 'category` c ON c.`nleft` >= src.`nleft` AND c.`nright` <= src.`nright`
                     JOIN `' . $P . 'category_product` cp ON cp.`id_category` = c.`id_category`
                     JOIN `' . $P . 'product` p ON p.`id_product` = cp.`id_product` AND p.`active` = 1
                    WHERE src.`id_category` IN (' . $ids . ')' . $in;

            foreach ((array) $this->db->executeS($sql) as $r) {
                $add((int) $r['id_product'], SourceType::key(SourceType::CATEGORY, (int) $r['source']));
            }
        }

        /* ── terms in the name, every language ── */
        $wanted = array_intersect_key($terms, array_flip($sourceIds[SourceType::NAME_TERM] ?? []));

        if ($wanted !== []) {
            $patterns = [];

            foreach ($wanted as $id => $term) {
                $patterns[$id] = '~(?<![\p{L}\p{N}])' . preg_quote(mb_strtolower($term), '~') . '(?![\p{L}\p{N}])~u';
            }

            foreach ((array) $this->db->executeS('SELECT pl.`id_product`, pl.`name`
                  FROM `' . $P . 'product_lang` pl
                  JOIN `' . $P . 'product` p ON p.`id_product` = pl.`id_product` AND p.`active` = 1
                 WHERE 1' . $in) as $r) {
                $name = mb_strtolower((string) $r['name']);

                foreach ($patterns as $id => $re) {
                    if (preg_match($re, $name) === 1) {
                        $add((int) $r['id_product'], SourceType::key(SourceType::NAME_TERM, (int) $id));
                    }
                }
            }
        }

        /* ── what other modules answer for ── */
        foreach ($sourceIds as $type => $ids) {
            if (SourceType::isBuiltIn((string) $type) || $ids === []) {
                continue;
            }

            $members = KeywordSources::members((string) $type, $ids, $only);

            if ($members === null) {
                return null;
            }

            foreach ($members as $idProduct => $keys) {
                foreach ($keys as $key) {
                    $add((int) $idProduct, $key);
                }
            }
        }

        return array_map('array_keys', $out);
    }
}
