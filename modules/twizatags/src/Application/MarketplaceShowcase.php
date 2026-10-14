<?php
/**
 * TWIZA Tags — the Marketplace page, opened as Etsy opens its home (ADR-329).
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  EVERY SECTION IS READ FROM THE CATALOGUE; NONE IS TYPED.              │
 * │                                                                        │
 * │   hero        the Marketplace category's own name, description and     │
 * │               photo (BO ▸ Catalogue ▸ Catégories), beside a card for   │
 * │               the featured collection;                                 │
 * │   interests   the four largest other collections, as big photos;       │
 * │   universes   the territorial univers;                                 │
 * │   featured    a collection opened: three of its Types as tiles, six    │
 * │               of its products;                                         │
 * │   bestsellers the most bought products of the shop.                    │
 * │                                                                        │
 * │  The FEATURED collection is the one in season (ADR-328 §5) when one    │
 * │  is, otherwise « Cadeaux & Coffrets » (found by its slug, never by     │
 * │  id), otherwise the largest. A collection's photo is the best-looking  │
 * │  cover among its twelve most bought (collections carry no image), and  │
 * │  a product is shown only when its original photo is not a postage     │
 * │  stamp — PrestaShop pads small originals into a sea of white.          │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * PRICES are never read here: product ids go to PrestaShop's own product
 * presenter, which formats them exactly as every product card does.
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Tags\Application;

use Twiza\Tags\Domain\FacetQuery;
use Twiza\Tags\Domain\SeasonWindow;
use Twiza\Tags\Infrastructure\CollectionTypesRepository;
use Twiza\Tags\Infrastructure\ShowcaseRepository;
use Twiza\Tags\Infrastructure\TagRepository;

if (!defined('_PS_VERSION_')) {
    exit;
}

final class MarketplaceShowcase
{
    /** The slug of the default featured collection (the CPS's « Cadeaux & Coffrets »). */
    public const FEATURED_SLUG = 'cadeaux-coffrets';

    public const INTERESTS = 4;
    public const TILES = 3;
    public const FEATURED_PRODUCTS = 6;
    public const BESTSELLERS = 10;

    /** @var ShowcaseRepository */
    private $showcase;

    /** @var TagRepository */
    private $tags;

    /** @var \Context */
    private $context;

    /** Products whose photo is already on the page: a photo is shown once. */
    private $used = [];

    public function __construct(?ShowcaseRepository $showcase = null, ?TagRepository $tags = null, ?\Context $context = null)
    {
        $this->showcase = $showcase ?: new ShowcaseRepository();
        $this->tags = $tags ?: new TagRepository();
        $this->context = $context ?: \Context::getContext();
    }

    /** @return array<string, mixed> empty when there is nothing to show */
    public function build(int $idLang): array
    {
        $collections = $this->showcase->branch(TagRepository::tagRoot(), $idLang);

        if ($collections === []) {
            return [];
        }

        $featured = $this->featured($collections);
        $others = array_values(array_filter($collections, static function (array $c) use ($featured): bool {
            return $c['id'] !== $featured['id'];
        }));

        return [
            'hero' => $this->hero($featured, $idLang),
            'interests' => array_map(function (array $c) use ($idLang): array {
                return $this->card($c, $idLang);
            }, array_slice($others, 0, self::INTERESTS)),
            'universes' => $this->universes($idLang),
            'featured' => $this->featuredBlock($featured, $idLang),
            'bestsellers' => $this->present($this->showcase->withGoodPhotos(
                $this->showcase->bestSellers(self::BESTSELLERS * 4), self::BESTSELLERS), $idLang),
            'all_url' => '#js-product-list-header',
        ];
    }

    /**
     * The territorial univers. Since ADR-331 they are twizauniverse's
     * entities, read through its directory when that module is on; before it,
     * the children of « Nos Univers ».
     *
     * @return array<int, array<string, mixed>>
     */
    private function universes(int $idLang): array
    {
        /* The univers entities only while their pages are published: unpublished
           (owner, 2026-10-12) they answer 404 to a visitor, so the cards are the
           « Nos univers » categories again — as twizasolidarity already does. */
        if (class_exists('\\Twiza\\Universe\\Universe\\Application\\UniverseDirectory')
            && \Twiza\Universe\Universe\Application\UniverseDirectory::available()
            && (!class_exists('\\Twiza\\Universe\\Universe\\Front\\PageVisibility')
                || \Twiza\Universe\Universe\Front\PageVisibility::isPublic())) {
            return array_map(static function (array $card): array {
                return $card + ['desc' => (string) ($card['tagline'] ?? '')];
            }, (new \Twiza\Universe\Universe\Application\UniverseDirectory())->cards($idLang));
        }

        /* The card's second line, as on twiza.ma: the univers' own description
           (BO ▸ Catalogue ▸ Catégories), as plain text; the template falls
           back to the count when it is empty (owner, 2026-10-14). */
        return array_map(function (array $c) use ($idLang): array {
            $category = new \Category($c['id'], $idLang);
            $desc = trim(preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags((string) $category->description), ENT_QUOTES, 'UTF-8')));

            return $this->card($c, $idLang) + ['desc' => $desc];
        }, $this->showcase->branch(TagRepository::universeRoot(), $idLang));
    }

    /**
     * In season first, then the CPS's « Cadeaux & Coffrets », then the largest.
     *
     * @param array<int, array<string, mixed>> $collections largest first
     *
     * @return array<string, mixed>
     */
    private function featured(array $collections): array
    {
        $byId = [];

        foreach ($collections as $c) {
            $byId[$c['id']] = $c;
        }

        foreach ((new SeasonService(null, $this->tags))->windows() as $idTag => $window) {
            if ($window['state'] === SeasonWindow::OPEN && isset($byId[$idTag])) {
                return $byId[$idTag];
            }
        }

        foreach ($collections as $c) {
            if ($c['link_rewrite'] === self::FEATURED_SLUG) {
                return $c;
            }
        }

        return $collections[0];
    }

    /** @return array<string, mixed> */
    private function hero(array $featured, int $idLang): array
    {
        $idRoot = (int) \Configuration::get('PS_HOME_CATEGORY');
        $root = new \Category($idRoot, $idLang);
        $text = trim(html_entity_decode(strip_tags((string) $root->description), ENT_QUOTES, 'UTF-8'));

        return [
            'title' => (string) $root->name,
            'text' => $text,
            'image' => is_file(_PS_CAT_IMG_DIR_ . $idRoot . '.jpg')
                ? $this->context->link->getMediaLink(_THEME_CAT_DIR_ . $idRoot . '.jpg') : '',
            'side' => $this->card($featured, $idLang),
        ];
    }

    /** @return array<string, mixed> */
    private function featuredBlock(array $featured, int $idLang): array
    {
        $types = new CollectionTypesRepository();
        $label = $types->typeLabel($idLang);
        $base = $this->context->link->getCategoryLink($featured['id'], $featured['link_rewrite'], $idLang);
        $tiles = [];

        foreach (array_slice($types->typesIn($featured['id'], $idLang), 0, self::TILES) as $type) {
            $tiles[] = [
                'name' => $type['name'],
                'count' => $type['products'],
                'image' => $type['id_image'] > 0
                    ? $this->context->link->getImageLink($type['link_rewrite'], (string) $type['id_image'], 'large_default') : '',
                'url' => $base . (strpos($base, '?') === false ? '?' : '&')
                    . 'q=' . urlencode(FacetQuery::serialize([$label => [$type['name']]])),
            ];
        }

        return [
            'name' => $featured['name'],
            'count' => $featured['products'],
            'url' => $base,
            'tiles' => $tiles,
            'products' => $this->present($this->showcase->withGoodPhotos(
                $this->showcase->bestSellers(self::FEATURED_PRODUCTS * 4, $featured['id']), self::FEATURED_PRODUCTS), $idLang),
        ];
    }

    /**
     * A collection or a univers as a card: its name, count, link and the
     * cover of its most bought product.
     *
     * @return array<string, mixed>
     */
    private function card(array $category, int $idLang): array
    {
        $image = '';
        /* Of its twelve most bought, the one whose photo will fill the tile. */
        $best = $this->showcase->bestPhoto($this->showcase->bestSellers(12, $category['id'], $this->used));

        if ($best > 0) {
            $this->used[] = $best;
        }

        $cover = $best < 1 ? null : $this->showcase->cover($best, $idLang);

        if ($cover !== null) {
            $image = $this->context->link->getImageLink($cover['link_rewrite'], (string) $cover['id_image'], 'large_default');
        }

        return [
            'name' => $category['name'],
            'count' => $category['products'],
            'url' => $this->context->link->getCategoryLink($category['id'], $category['link_rewrite'], $idLang),
            'image' => $image,
        ];
    }

    /**
     * Products as every card of the shop presents them — PrestaShop's own
     * presenter formats the price and the discount.
     *
     * @param int[] $ids
     *
     * @return array<int, array<string, mixed>>
     */
    private function present(array $ids, int $idLang): array
    {
        if ($ids === []) {
            return [];
        }

        $assembler = new \ProductAssembler($this->context);
        $factory = new \ProductPresenterFactory($this->context);
        $settings = $factory->getPresentationSettings();
        $presenter = $factory->getPresenter();
        $language = new \Language($idLang);
        $out = [];

        foreach ($ids as $id) {
            try {
                $p = $presenter->present($settings, $assembler->assembleProduct(['id_product' => $id]), $language);
            } catch (\Throwable $e) {
                continue;
            }

            $out[] = [
                'id_product' => (int) $id,
                'name' => (string) $p['name'],
                'url' => (string) $p['url'],
                'price' => (string) $p['price'],
                'regular_price' => (string) $p['regular_price'],
                'has_discount' => (bool) $p['has_discount'],
                // medium_default (452px): these cards are drawn 160–236px wide, so
                // the 800px file cost ~130 KB a card for pixels nobody sees
                // (Marketplace step 6, 2026-10-12: 2.4 MB of images on load).
                'image' => (string) ($p['cover']['bySize']['medium_default']['url'] ?? $p['cover']['bySize']['large_default']['url'] ?? $p['cover']['large']['url'] ?? ''),
            ];
        }

        return $out;
    }
}
