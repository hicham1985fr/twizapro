<?php
/**
 * TWIZA Keywords — PrestaShop's own tags: what a product carries, and the one
 * place this module writes them.
 *
 * Words reach the search through `ps_tag` / `ps_product_tag` and PrestaShop's
 * indexer (PS_SEARCH_WEIGHT_TAG). No template on this shop renders a tag, so a
 * word here changes what can be FOUND and nothing about what is shown.
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Keywords\Infrastructure;

use Db;
use Twiza\Keywords\Domain\KeywordPolicy;

if (!defined('_PS_VERSION_')) {
    exit;
}

final class TagStore
{
    /** @var Db */
    private $db;

    public function __construct(?Db $db = null)
    {
        $this->db = $db ?: Db::getInstance();
    }

    /** @return int[] every language a tag is written in — the switched-off ones too, as before */
    public static function languages(): array
    {
        return array_map('intval', array_column(\Language::getLanguages(false), 'id_lang'));
    }

    /**
     * What ACTIVE products carry: id_product => word key => id_lang => id_tag.
     *
     * @param int[]|null $only
     *
     * @return array<int, array<string, array<int, int>>>
     */
    public function current(?array $only = null): array
    {
        $in = $only === null ? '' : ' AND p.`id_product` IN (' . (implode(', ', array_map('intval', $only)) ?: '0') . ')';
        $out = [];

        foreach ((array) $this->db->executeS('SELECT pt.`id_product`, pt.`id_tag`, t.`name`, t.`id_lang`
              FROM `' . _DB_PREFIX_ . 'product_tag` pt
              JOIN `' . _DB_PREFIX_ . 'tag` t ON t.`id_tag` = pt.`id_tag`
              JOIN `' . _DB_PREFIX_ . 'product` p ON p.`id_product` = pt.`id_product` AND p.`active` = 1
             WHERE 1' . $in) as $r) {
            $out[(int) $r['id_product']][KeywordPolicy::normalise((string) $r['name'])][(int) $r['id_lang']] = (int) $r['id_tag'];
        }

        return $out;
    }

    /** @param string[] $words */
    public function add(int $idProduct, int $idLang, array $words): void
    {
        \Tag::addTags($idLang, $idProduct, $words, ',');
    }

    public function unlink(int $idProduct, int $idTag): void
    {
        $this->db->delete('product_tag', '`id_product` = ' . $idProduct . ' AND `id_tag` = ' . $idTag);
    }

    /** Tags no product carries any more. @return int how many were deleted */
    public function deleteOrphans(): int
    {
        $n = (int) $this->db->getValue('SELECT COUNT(*) FROM `' . _DB_PREFIX_ . 'tag` t
              WHERE NOT EXISTS (SELECT 1 FROM `' . _DB_PREFIX_ . 'product_tag` pt WHERE pt.`id_tag` = t.`id_tag`)');

        if ($n > 0) {
            $this->db->execute('DELETE t FROM `' . _DB_PREFIX_ . 'tag` t
                  WHERE NOT EXISTS (SELECT 1 FROM `' . _DB_PREFIX_ . 'product_tag` pt WHERE pt.`id_tag` = t.`id_tag`)');
        }

        return $n;
    }

    /** R10 — the product the engine touched, it alone. */
    public function reindex(int $idProduct): void
    {
        \Search::indexation(false, $idProduct);
    }
}
