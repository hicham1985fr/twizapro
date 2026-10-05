<?php
/**
 * TWIZA Universe — a region's or a city's page: the place, its address, and
 * everything the one template draws (ADR-331 §6, step 4).
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  WRITTEN by an editor (PlacePageRepository): the line, the story, the │
 * │  photo, the « crafts and know-how » cards, the search-engine words.  │
 * │  COMPUTED here, never stored: the counts, the univers of the place,   │
 * │  its cities (a region) or its neighbours (a city), the parent region, │
 * │  the bordering regions, and — through the listing — its products.    │
 * │                                                                        │
 * │  The univers of a REGION are those whose scope lies inside it; of a   │
 * │  CITY, those whose scope holds it or lies inside it. « Maroc » holds  │
 * │  everything and is never listed. Empty univers are not shown.         │
 * │                                                                        │
 * │  No partner is ever named: they are counted.                          │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Universe\Universe\Application;

use Context;
use Db;
use Twiza\Universe\Geography\Domain\RegionAdjacency;
use Twiza\Universe\Universe\Domain\PlacePageRules;
use Twiza\Universe\Universe\Domain\Scope;
use Twiza\Universe\Universe\Infrastructure\HeroImageStore;
use Twiza\Universe\Universe\Infrastructure\LineageRepository;
use Twiza\Universe\Universe\Infrastructure\PlacePageRepository;
use Twiza\Universe\Universe\Infrastructure\PlaceProductsQuery;
use Twiza\Universe\Universe\Infrastructure\UniverseRepository;

if (!defined('_PS_VERSION_')) {
    exit;
}

final class PlacePages
{
    /** How many cities a region's page lists, and how many neighbours a city's. */
    public const REGION_CITIES = 12;
    public const CITY_NEIGHBOURS = 8;

    /** @var PlacePageRepository */
    private $pages;

    /** @var PlaceProductsQuery */
    private $products;

    /** @var Context */
    private $context;

    public function __construct(?PlacePageRepository $pages = null, ?PlaceProductsQuery $products = null)
    {
        $this->pages = $pages ?: new PlacePageRepository();
        $this->products = $products ?: new PlaceProductsQuery();
        $this->context = Context::getContext();
    }

    /**
     * The place itself, from the geography: its name (the default language's
     * when this one has none), and where it lies.
     *
     * @return array{level: string, id: int, name: string, slug: string, id_region: int, region_code: string, region: string, province: string}|null
     */
    public function place(string $level, int $id, int $idLang): ?array
    {
        $db = Db::getInstance();
        $P = _DB_PREFIX_;

        if ($level === PlacePageRules::REGION) {
            $row = $db->getRow('SELECT r.`id_ts_geo_region`, r.`code` FROM `' . $P . 'ts_geo_region` r WHERE r.`active` = 1 AND r.`id_ts_geo_region` = ' . $id);

            if (!is_array($row)) {
                return null;
            }

            $name = $this->name('region', $id, $idLang);

            return ['level' => $level, 'id' => $id, 'name' => $name, 'slug' => $this->slug('region', $id),
                'id_region' => $id, 'region_code' => (string) $row['code'], 'region' => $name, 'province' => ''];
        }

        if ($level === PlacePageRules::CITY) {
            $row = $db->getRow('SELECT c.`id_ts_geo_region`, c.`id_ts_geo_province`, r.`code` FROM `' . $P . 'ts_geo_city` c
                  JOIN `' . $P . 'ts_geo_region` r ON r.`id_ts_geo_region` = c.`id_ts_geo_region`
                 WHERE c.`active` = 1 AND c.`id_ts_geo_city` = ' . $id);

            if (!is_array($row)) {
                return null;
            }

            return ['level' => $level, 'id' => $id, 'name' => $this->name('city', $id, $idLang), 'slug' => $this->slug('city', $id),
                'id_region' => (int) $row['id_ts_geo_region'], 'region_code' => (string) $row['code'],
                'region' => $this->name('region', (int) $row['id_ts_geo_region'], $idLang),
                'province' => (int) $row['id_ts_geo_province'] > 0 ? $this->name('province', (int) $row['id_ts_geo_province'], $idLang) : ''];
        }

        return null;
    }

    /** Does this place have a page? */
    public function exists(array $place): bool
    {
        $page = $this->pages->find($place['level'], $place['id'], (int) \Configuration::get('PS_LANG_DEFAULT'));

        return PlacePageRules::exists($place['level'], $place['region_code'],
            $place['level'] === PlacePageRules::CITY ? $this->products->count('city', $place['id']) : 1,
            $page === null ? null : (int) $page['active'] === 1);
    }

    public function link(string $level, int $id, int $idLang): string
    {
        return $this->context->link->getModuleLink('twizauniverse', $level === PlacePageRules::REGION ? 'region' : 'city',
            ['id_place' => $id, 'rewrite' => $this->slug($level, $id)], null, $idLang);
    }

    /**
     * Everything the template draws. Empty parts come back empty, and the
     * template does not draw them.
     *
     * @return array<string, mixed>
     */
    public function view(array $place, int $idLang): array
    {
        $level = $place['level'];
        $id = (int) $place['id'];
        $page = $this->pages->find($level, $id, $idLang);
        $published = $page !== null && (int) $page['active'] === 1;
        $count = $this->products->count($level, $id);
        $universes = $this->universes($level, $id, $idLang);
        $story = $published ? trim((string) $page['story']) : '';
        $tagline = $published ? trim((string) $page['tagline']) : '';
        $cards = [];

        if ($published) {
            foreach ($this->pages->cards((int) $page['id_ts_place_page'], $idLang, true) as $c) {
                if (trim((string) $c['title']) === '' && trim((string) $c['text']) === '') {
                    continue;
                }

                $cards[] = ['title' => (string) $c['title'], 'text' => (string) $c['text'],
                    'image' => HeroImageStore::path((string) $c['image']) !== '' ? $this->context->link->getMediaLink(HeroImageStore::uri((string) $c['image'])) : ''];
            }
        }

        $hero = $published && HeroImageStore::path((string) $page['hero_image']) !== ''
            ? $this->context->link->getMediaLink(HeroImageStore::uri((string) $page['hero_image'])) : '';

        $cities = [];
        $source = $level === PlacePageRules::REGION
            ? $this->products->citiesWithProducts('region', $id, self::REGION_CITIES)
            : $this->neighbourCities($id);

        foreach ($source as $idCity => $n) {
            if ($idCity === $id) {
                continue;
            }

            $cities[] = ['name' => $this->name('city', $idCity, $idLang), 'count' => $n, 'url' => $this->link('city', $idCity, $idLang)];
        }

        $regions = [];

        if ($level === PlacePageRules::REGION) {
            foreach (RegionAdjacency::borders()[$id] ?? [] as $idRegion) {
                $regions[] = ['name' => $this->name('region', $idRegion, $idLang), 'url' => $this->link('region', $idRegion, $idLang)];
            }
        }

        return [
            'level' => $level,
            'name' => $place['name'],
            'where' => $level === PlacePageRules::CITY ? implode(', ', array_filter([$place['province'], $place['region']])) : '',
            'tagline' => $tagline,
            'image' => $hero,
            'count' => $count,
            'partners' => $this->products->partners($level, $id),
            'universes' => $universes,
            'story' => $story,
            'cards' => $cards,
            'cities' => $cities,
            'regions' => $regions,
            'parent' => $level === PlacePageRules::CITY && $place['region_code'] !== PlacePageRules::UNPLACED_REGION
                ? ['name' => $place['region'], 'url' => $this->link('region', (int) $place['id_region'], $idLang)] : null,
            'meta_title' => $published ? trim((string) $page['meta_title']) : '',
            'meta_description' => $published ? trim((string) $page['meta_description']) : '',
            'indexable' => PlacePageRules::indexable($count, $story !== '' || $cards !== []),
        ];
    }

    /** @return array<int, array<string, mixed>> univers cards */
    private function universes(string $level, int $id, int $idLang): array
    {
        $lineage = new LineageRepository();
        $repo = new UniverseRepository();
        $here = $lineage->of($level, $id);
        $key = Scope::key($level, $id);
        $out = [];

        foreach ((new UniverseDirectory($repo))->cards($idLang) as $card) {
            $lineages = [];

            foreach ($repo->places((int) $card['id']) as $p) {
                $lineages[Scope::key($p['level'], (int) $p['id_place'])] = $lineage->of($p['level'], (int) $p['id_place']);
            }

            $inside = Scope::inside([$key], $lineages);
            $holds = $level === PlacePageRules::CITY && Scope::holds(array_keys($lineages), $here);

            if ($inside || $holds) {
                $out[] = $card;
            }
        }

        return $out;
    }

    /** @return array<int, int> the other cities of the same province that hold products */
    private function neighbourCities(int $idCity): array
    {
        $province = (int) Db::getInstance()->getValue('SELECT `id_ts_geo_province` FROM `' . _DB_PREFIX_ . 'ts_geo_city` WHERE `id_ts_geo_city` = ' . $idCity);

        return $province > 0 ? $this->products->citiesWithProducts('province', $province, self::CITY_NEIGHBOURS + 1) : [];
    }

    /** A place's name in a language, or the default language's. */
    public function name(string $level, int $id, int $idLang): string
    {
        $db = Db::getInstance();
        $table = _DB_PREFIX_ . 'ts_geo_' . $level . '_lang';
        $name = (string) $db->getValue('SELECT `name` FROM `' . $table . '` WHERE `id_ts_geo_' . $level . '` = ' . $id . ' AND `id_lang` = ' . $idLang);

        if ($name === '') {
            $name = (string) $db->getValue('SELECT `name` FROM `' . $table . '` WHERE `id_ts_geo_' . $level . '` = ' . $id
                . ' AND `id_lang` = ' . (int) \Configuration::get('PS_LANG_DEFAULT'));
        }

        return $name;
    }

    /** The name in the address: the default language's, without accents. */
    public function slug(string $level, int $id): string
    {
        $slug = (string) \Tools::str2url(\Tools::replaceAccentedChars($this->name($level, $id, (int) \Configuration::get('PS_LANG_DEFAULT'))));
        $slug = (string) preg_replace('/[^a-z0-9-]+/', '', strtolower($slug));

        return $slug !== '' ? $slug : $level;
    }
}
