<?php
/**
 * TWIZA Super Tags — what a tag's page and the bar under the header show.
 *
 * A tag answers only when it is active and its type is active. Its address
 * is /tag/{id}-{name}, the id first because two languages give two names.
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\SuperTags\Application;

use Twiza\SuperTags\Infrastructure\SuperTagRepository;
use Twiza\SuperTags\Infrastructure\TagProductsQuery;

if (!defined('_PS_VERSION_')) {
    exit;
}

final class TagPages
{
    /** @var SuperTagRepository */
    private $repository;

    /** @var TagProductsQuery */
    private $products;

    /** @var array<int, array<string, mixed>>|null */
    private $tags = null;

    /** @var array<int, array<string, mixed>>|null */
    private $types = null;

    public function __construct(?SuperTagRepository $repository = null, ?TagProductsQuery $products = null)
    {
        $this->repository = $repository ?: new SuperTagRepository();
        $this->products = $products ?: new TagProductsQuery();
    }

    /** @return array{id: int, name: string, rewrite: string, description: string, meta_title: string, meta_description: string, type: string}|null */
    public function tag(int $idTag, int $idLang): ?array
    {
        $this->load();
        $t = $this->tags[$idTag] ?? null;

        if ($t === null || (int) $t['active'] !== 1) {
            return null;
        }

        $type = $this->types[(int) $t['id_ts_stag_type']] ?? null;

        if ($type === null || (int) $type['active'] !== 1) {
            return null;
        }

        $lang = (array) \Db::getInstance()->getRow('SELECT * FROM `' . _DB_PREFIX_ . 'ts_stag_lang`
             WHERE `id_ts_stag` = ' . $idTag . ' AND `id_lang` = ' . $idLang);

        return [
            'id' => $idTag,
            'name' => (string) ($lang['name'] ?? ($t['names'][$idLang] ?? '')),
            'rewrite' => (string) ($lang['link_rewrite'] ?? ''),
            'description' => (string) ($lang['description'] ?? ''),
            'meta_title' => (string) ($lang['meta_title'] ?? ''),
            'meta_description' => (string) ($lang['meta_description'] ?? ''),
            'type' => (string) ($type['names'][$idLang] ?? ''),
        ];
    }

    public function link(int $idTag, int $idLang, int $idChip = 0): string
    {
        $this->load();
        $rewrite = (string) ($this->tags[$idTag]['rewrites'][$idLang] ?? '');
        $params = ['id_stag' => $idTag, 'rewrite' => $rewrite];

        $url = \Context::getContext()->link->getModuleLink('twizasupertags', 'tag', $params, null, $idLang);

        return $idChip > 0 ? $url . (strpos($url, '?') === false ? '?' : '&') . 'chip=' . $idChip : $url;
    }

    /**
     * The chips of a tag's page, the current one marked.
     *
     * @return array<int, array{id: int, name: string, count: int, url: string, current: bool}>
     */
    public function chips(int $idTag, int $idChip, int $idLang): array
    {
        $this->load();
        $out = [];

        foreach ($this->products->chips($idTag) as $id => $n) {
            $out[] = [
                'id' => $id,
                'name' => (string) ($this->tags[$id]['names'][$idLang] ?? ''),
                'count' => $n,
                'url' => $this->link($idTag, $idLang, $id === $idChip ? 0 : $id),
                'current' => $id === $idChip,
            ];
        }

        return $out;
    }

    /**
     * The bar under the header: the tags of a type shown there, that hold a
     * product, the current one marked.
     *
     * @return array<int, array{name: string, url: string, current: bool}>
     */
    public function headerBar(int $idLang, int $currentTag): array
    {
        $this->load();
        $out = [];

        foreach (array_keys($this->products->placed('place_header')) as $id) {
            $out[] = [
                'name' => (string) ($this->tags[$id]['names'][$idLang] ?? ''),
                'url' => $this->link($id, $idLang),
                'current' => $id === $currentTag,
            ];
        }

        return $out;
    }

    /**
     * The Marketplace's doors (phase 5): the tags of a type shown there, that
     * hold a product, in the type's then the tag's order — each opening its
     * page, with how many creations it holds.
     *
     * @return array<int, array{name: string, url: string, count: int}>
     */
    public function marketplace(int $idLang): array
    {
        $this->load();
        $out = [];

        foreach ($this->products->placed('place_marketplace') as $id => $count) {
            $out[] = [
                'name' => (string) ($this->tags[$id]['names'][$idLang] ?? ''),
                'url' => $this->link($id, $idLang),
                'count' => (int) $count,
            ];
        }

        return $out;
    }

    public function count(int $idTag, int $idChip = 0): int
    {
        return $this->products->count($idTag, $idChip);
    }

    private function load(): void
    {
        if ($this->tags === null) {
            $this->tags = $this->repository->tags();
            $this->types = $this->repository->types();
        }
    }
}
