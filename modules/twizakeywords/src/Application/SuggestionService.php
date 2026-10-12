<?php
/**
 * TWIZA Keywords — what the search box suggests while a shopper types, as
 * Etsy does (owner, 2026-10-12, Marketplace step 4).
 *
 * Three groups, each short, each in the page's language:
 *
 *   words       the shop's own search words — the tags this module writes
 *               (CPS §7) — that fit what was typed, in the script it was
 *               typed in, the ones carried by most products first. Each
 *               opens the search for that word.
 *   categories  the shop's active categories whose name fits, with how many
 *               active products they hold; an empty one is never offered.
 *   products    the first matches of PrestaShop's own search (the same
 *               search the results page runs, fuzzy matching included), with
 *               their photo and price.
 *
 * Plus `total`: how many products the full search would show, for « Voir les
 * N résultats ».
 *
 * It only reads. Core tables only (tag, category, product); no other
 * module's table, so it answers the same with or without the rest of TWIZA.
 * On any failure a group is simply empty: a suggestion is never worth an
 * error under the search box.
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Keywords\Application;

use Twiza\Keywords\Domain\SuggestMatch;

if (!defined('_PS_VERSION_')) {
    exit;
}

final class SuggestionService
{
    public const MIN_LENGTH = 2;
    public const MAX_WORDS = 5;
    public const MAX_CATEGORIES = 4;
    public const MAX_PRODUCTS = 4;

    /** @var \Context */
    private $context;

    public function __construct(\Context $context)
    {
        $this->context = $context;
    }

    /** @return array<string, mixed> */
    public function suggest(string $query): array
    {
        $query = trim(mb_substr($query, 0, 64, 'UTF-8'));
        $out = ['q' => $query, 'words' => [], 'categories' => [], 'products' => [], 'total' => 0];

        if (mb_strlen($query, 'UTF-8') < self::MIN_LENGTH) {
            return $out;
        }

        $folded = SuggestMatch::fold($query);
        $idLang = (int) $this->context->language->id;

        foreach (['categories' => 'categories', 'words' => 'words', 'products' => 'products'] as $key => $method) {
            try {
                $out[$key] = $this->{$method}($query, $folded, $idLang, $out);
            } catch (\Throwable $e) {
                $out[$key] = [];
            }
        }

        try {
            $out['total'] = $this->total($query, $idLang);
        } catch (\Throwable $e) {
            $out['total'] = 0;
        }

        return $out;
    }

    /** @return array<int, array<string, string>> */
    private function words(string $query, string $folded, int $idLang, array $so_far = []): array
    {
        $arabic = SuggestMatch::isArabic($query);
        // a word that only repeats a category offered just above is not offered
        $taken = [];
        foreach ($so_far['categories'] ?? [] as $c) {
            $taken[SuggestMatch::fold((string) $c['name'])] = true;
        }
        $rows = \Db::getInstance()->executeS(
            'SELECT t.`name`, COUNT(DISTINCT pt.`id_product`) AS n
             FROM `' . _DB_PREFIX_ . 'tag` t
             INNER JOIN `' . _DB_PREFIX_ . 'product_tag` pt ON pt.`id_tag` = t.`id_tag`
             INNER JOIN `' . _DB_PREFIX_ . 'product_shop` ps ON ps.`id_product` = pt.`id_product`
                 AND ps.`id_shop` = ' . (int) $this->context->shop->id . ' AND ps.`active` = 1
             WHERE t.`id_lang` = ' . $idLang . '
             GROUP BY t.`id_tag`'
        ) ?: [];

        $found = [];
        foreach ($rows as $row) {
            $name = (string) $row['name'];
            if (SuggestMatch::isArabic($name) !== $arabic) {
                continue;
            }
            $score = SuggestMatch::score($folded, $name);
            $key = SuggestMatch::fold($name);
            if ($score === 0 || $key === $folded || isset($found[$key]) || isset($taken[$key])) {
                continue;
            }
            $found[$key] = ['label' => $name, 'score' => $score, 'n' => (int) $row['n']];
        }

        uasort($found, static function ($a, $b) {
            return [$b['score'], $b['n']] <=> [$a['score'], $a['n']];
        });

        $link = $this->context->link;
        $out = [];
        foreach (array_slice(array_values($found), 0, self::MAX_WORDS) as $w) {
            $out[] = ['label' => $w['label'], 'url' => $link->getPageLink('search', null, $idLang, ['s' => $w['label']])];
        }

        return $out;
    }

    /** @return array<int, array<string, mixed>> */
    private function categories(string $query, string $folded, int $idLang, array $so_far = []): array
    {
        $home = new \Category((int) \Configuration::get('PS_HOME_CATEGORY'));
        $idShop = (int) $this->context->shop->id;
        $rows = \Db::getInstance()->executeS(
            'SELECT c.`id_category`, cl.`name`, cl.`link_rewrite`,
                    (SELECT COUNT(DISTINCT cp.`id_product`)
                       FROM `' . _DB_PREFIX_ . 'category_product` cp
                       INNER JOIN `' . _DB_PREFIX_ . 'category` cc ON cc.`id_category` = cp.`id_category`
                       INNER JOIN `' . _DB_PREFIX_ . 'product_shop` ps ON ps.`id_product` = cp.`id_product`
                           AND ps.`id_shop` = ' . $idShop . ' AND ps.`active` = 1
                           AND ps.`visibility` IN ("both", "catalog")
                      WHERE cc.`nleft` >= c.`nleft` AND cc.`nright` <= c.`nright` AND cc.`active` = 1) AS n
             FROM `' . _DB_PREFIX_ . 'category` c
             INNER JOIN `' . _DB_PREFIX_ . 'category_lang` cl ON cl.`id_category` = c.`id_category`
                 AND cl.`id_lang` = ' . $idLang . ' AND cl.`id_shop` = ' . $idShop . '
             INNER JOIN `' . _DB_PREFIX_ . 'category_shop` cs ON cs.`id_category` = c.`id_category` AND cs.`id_shop` = ' . $idShop . '
             WHERE c.`active` = 1
               AND c.`nleft` > ' . (int) $home->nleft . ' AND c.`nright` < ' . (int) $home->nright
        ) ?: [];

        $found = [];
        foreach ($rows as $row) {
            $score = SuggestMatch::score($folded, (string) $row['name']);
            if ($score === 0 || (int) $row['n'] < 1) {
                continue;
            }
            $found[] = $row + ['score' => $score];
        }

        usort($found, static function ($a, $b) {
            return [$b['score'], (int) $b['n']] <=> [$a['score'], (int) $a['n']];
        });

        // One per name: « Tapis » is a shelf under several families, and three
        // identical lines would read as a bug. The fullest one stands for them.
        $byName = [];
        foreach ($found as $c) {
            $k = SuggestMatch::fold((string) $c['name']);
            if (!isset($byName[$k])) {
                $byName[$k] = $c;
            }
        }

        $link = $this->context->link;
        $out = [];
        foreach (array_slice(array_values($byName), 0, self::MAX_CATEGORIES) as $c) {
            $out[] = [
                'name' => (string) $c['name'],
                'count' => (int) $c['n'],
                'url' => $link->getCategoryLink((int) $c['id_category'], (string) $c['link_rewrite'], $idLang),
            ];
        }

        return $out;
    }

    /** @return array<int, array<string, string>> */
    private function products(string $query, string $folded, int $idLang, array $so_far = []): array
    {
        $rows = \Search::find($idLang, $query, 1, 10, 'position', 'desc', true, false, $this->context);
        if (!is_array($rows)) {
            return [];
        }

        $link = $this->context->link;
        $locale = $this->context->getCurrentLocale();
        $iso = $this->context->currency->iso_code;
        $out = [];

        foreach (array_slice($rows, 0, self::MAX_PRODUCTS) as $row) {
            $id = (int) $row['id_product'];
            $cover = \Product::getCover($id);
            $image = '';
            if (!empty($cover['id_image'])) {
                $image = $link->getImageLink((string) $row['prewrite'], $id . '-' . (int) $cover['id_image'], 'small_default');
            }
            $price = \Product::getPriceStatic($id, true, null, 2);
            $out[] = [
                'name' => (string) $row['pname'],
                'url' => $link->getProductLink($id, (string) $row['prewrite'], null, null, $idLang),
                'image' => $image,
                'price' => $locale ? $locale->formatPrice((float) $price, $iso) : (string) $price,
            ];
        }

        return $out;
    }

    private function total(string $query, int $idLang): int
    {
        $r = \Search::find($idLang, $query, 1, 1, 'position', 'desc', false, false, $this->context);

        return is_array($r) ? (int) ($r['total'] ?? 0) : 0;
    }
}
