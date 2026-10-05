<?php
/**
 * TWIZA Universe — the univers as the storefront shows them (ADR-331 step 2).
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  ONE PLACE TELLS EVERY PAGE WHAT A UNIVERS LOOKS LIKE.                │
 * │                                                                        │
 * │  A card: name, tagline, how many active products, its link, its       │
 * │  region, and a photo — its own hero, or else the cover of one of its   │
 * │  products. The Marketplace showcase (twizatags), the entry blocks and  │
 * │  the public figures (twizasolidarity) and this module's own pages all │
 * │  read it, so a univers looks the same wherever it appears.            │
 * │                                                                        │
 * │  « Maroc » is the root: its link is the Marketplace (ADR-331 §8), and  │
 * │  it is never listed as one univers among others.                      │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Universe\Universe\Application;

use Twiza\Universe\Universe\Domain\Scope;
use Twiza\Universe\Universe\Infrastructure\HeroImageStore;
use Twiza\Universe\Universe\Infrastructure\LineageRepository;
use Twiza\Universe\Universe\Infrastructure\UniverseRepository;

if (!defined('_PS_VERSION_')) {
    exit;
}

final class UniverseDirectory
{
    /** @var UniverseRepository */
    private $repository;

    /** @var LineageRepository */
    private $lineage;

    /** @var \Context */
    private $context;

    public function __construct(?UniverseRepository $repository = null, ?LineageRepository $lineage = null, ?\Context $context = null)
    {
        $this->repository = $repository ?: new UniverseRepository();
        $this->lineage = $lineage ?: new LineageRepository();
        $this->context = $context ?: \Context::getContext();
    }

    /** True when the module is there to be read. */
    public static function available(): bool
    {
        return \Module::isEnabled('twizauniverse');
    }

    /**
     * The active territorial univers (not the root), as cards; those holding
     * no product are left out unless asked for.
     *
     * @return array<int, array<string, mixed>>
     */
    public function cards(int $idLang, bool $withEmpty = false): array
    {
        $out = [];

        foreach ($this->repository->all($idLang, true) as $row) {
            if ((int) $row['is_root'] === 1 || (!$withEmpty && (int) $row['products'] < 1)) {
                continue;
            }

            $out[] = $this->card($row, $idLang);
        }

        return $out;
    }

    /**
     * How many territorial univers a visitor can open — the public figure.
     * The same ones the index and the showcase draw: open, not the root,
     * holding at least one product. An empty univers is not counted.
     */
    public function count(): int
    {
        $n = 0;

        foreach ($this->repository->all((int) $this->context->language->id, true) as $row) {
            $n += (int) $row['is_root'] === 1 || (int) $row['products'] < 1 ? 0 : 1;
        }

        return $n;
    }

    /** @return array<string, mixed> */
    public function card(array $row, int $idLang): array
    {
        $id = (int) $row['id_ts_universe'];
        $places = $this->repository->places($id);

        return [
            'id' => $id,
            'name' => (string) $row['name'],
            'tagline' => (string) ($row['tagline'] ?? ''),
            'count' => (int) $row['products'],
            'url' => $this->link($id, (string) $row['link_rewrite'], (int) $row['is_root'] === 1, $idLang),
            'image' => $this->image($id, (string) ($row['hero_image'] ?? ''), $idLang),
            'id_region' => $this->lineage->regionOf($places),
        ];
    }

    /** The univers whose scope lies inside this one's. @return array<int, array<string, mixed>> */
    public function inside(int $idUniverse, int $idLang): array
    {
        $outer = LineageRepository::keys($this->repository->places($idUniverse));
        $out = [];

        foreach ($this->repository->all($idLang, true) as $row) {
            $id = (int) $row['id_ts_universe'];

            if ($id === $idUniverse || (int) $row['is_root'] === 1 || (int) $row['products'] < 1) {
                continue;
            }

            $lineages = [];

            foreach ($this->repository->places($id) as $p) {
                $lineages[Scope::key($p['level'], $p['id_place'])] = $this->lineage->of($p['level'], $p['id_place']);
            }

            if (Scope::inside($outer, $lineages)) {
                $out[] = $this->card($row, $idLang);
            }
        }

        return $out;
    }

    public function link(int $id, string $rewrite, bool $isRoot, int $idLang): string
    {
        if ($isRoot) {
            return $this->context->link->getCategoryLink((int) \Configuration::get('PS_HOME_CATEGORY'), null, $idLang);
        }

        return $this->context->link->getModuleLink('twizauniverse', 'universe', ['rewrite' => $rewrite], null, $idLang);
    }

    public function indexLink(int $idLang): string
    {
        return $this->context->link->getModuleLink('twizauniverse', 'universes', [], null, $idLang);
    }

    /** Its own hero, or the cover of its most recently added product. */
    private function image(int $id, string $hero, int $idLang): string
    {
        /* Uploaded through the screen (img/twizauniverse/), or shipped with the module. */
        if ($hero !== '' && HeroImageStore::path($hero) !== '') {
            return $this->context->link->getMediaLink(HeroImageStore::uri($hero));
        }

        if ($hero !== '' && is_file(_PS_MODULE_DIR_ . 'twizauniverse/views/img/universe/' . basename($hero))) {
            return $this->context->link->getMediaLink(_MODULE_DIR_ . 'twizauniverse/views/img/universe/' . rawurlencode(basename($hero)));
        }

        $row = \Db::getInstance()->getRow(
            'SELECT i.`id_image`, pl.`link_rewrite`
               FROM `' . _DB_PREFIX_ . 'ts_universe_product` up
               JOIN `' . _DB_PREFIX_ . 'product` p ON p.`id_product` = up.`id_product` AND p.`active` = 1
               JOIN `' . _DB_PREFIX_ . 'image_shop` i ON i.`id_product` = p.`id_product` AND i.`cover` = 1
                    AND i.`id_shop` = ' . (int) $this->context->shop->id . '
               JOIN `' . _DB_PREFIX_ . 'product_lang` pl ON pl.`id_product` = p.`id_product`
                    AND pl.`id_lang` = ' . (int) $idLang . ' AND pl.`id_shop` = ' . (int) $this->context->shop->id . '
              WHERE up.`id_ts_universe` = ' . (int) $id . '
              ORDER BY up.`created_at` DESC');

        return is_array($row)
            ? $this->context->link->getImageLink((string) $row['link_rewrite'], (string) $row['id_image'], 'large_default') : '';
    }
}
