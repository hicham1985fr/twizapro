<?php
/**
 * TWIZA Universe — every univers, by region: /univers (ADR-331 step 2).
 *
 * Until the map of Morocco arrives (step 5), the twelve regions in order,
 * each with the univers drawn in it; a univers spread over several regions
 * stands under « Across Morocco ». « Maroc » leads to the Marketplace.
 *
 * @license Proprietary
 */

use Twiza\Universe\Geography\Infrastructure\GeographyRepository;
use Twiza\Universe\Universe\Application\PlacePages;
use Twiza\Universe\Universe\Application\RegionMap;
use Twiza\Universe\Universe\Infrastructure\PlaceProductsQuery;
use Twiza\Universe\Universe\Application\UniverseDirectory;
use Twiza\Universe\Universe\Domain\PlacePageRules;
use Twiza\Universe\Universe\Infrastructure\UniverseRepository;

if (!defined('_PS_VERSION_')) {
    exit;
}

class TwizauniverseUniversesModuleFrontController extends ModuleFrontController
{
    /** @var TwizaUniverse */
    public $module;

    /** The map's small tooltip — progressive: without it, each region still has its title and its link. */
    public function setMedia()
    {
        parent::setMedia();

        if ((new RegionMap())->exists()) {
            $this->registerJavascript('tw-region-map', 'modules/twizauniverse/views/js/region-map.js', ['position' => 'bottom', 'priority' => 200]);
        }
    }

    public function initContent()
    {
        parent::initContent();

        $idLang = (int) $this->context->language->id;
        $repository = new UniverseRepository();
        $directory = new UniverseDirectory($repository);
        $groups = [];
        $places = new PlacePages();
        $regions = [];

        foreach ((new GeographyRepository())->listRegions($idLang) as $region) {
            if ((int) $region['active'] === 1 && (string) $region['code'] !== PlacePageRules::UNPLACED_REGION) {
                $url = $places->link(PlacePageRules::REGION, (int) $region['id_ts_geo_region'], $idLang);
                $groups[(int) $region['id_ts_geo_region']] = ['name' => (string) $region['name'], 'url' => $url, 'universes' => []];
                $regions[] = ['id' => (int) $region['id_ts_geo_region'], 'code' => (string) $region['code'], 'name' => (string) $region['name'], 'url' => $url];
            }
        }

        $groups[0] = ['name' => $this->module->tShop('Across Morocco'), 'url' => '', 'universes' => []];

        foreach ($directory->cards($idLang) as $card) {
            $groups[isset($groups[$card['id_region']]) ? $card['id_region'] : 0]['universes'][] = $card;
        }

        /* ADR-331 step 5 — the map, when the owner has uploaded one; and the
           same counts on the list of regions, which stays under it. */
        $map = new RegionMap();
        $products = new PlaceProductsQuery();
        $byCode = [];

        foreach ($regions as $i => $r) {
            $id = (int) $r['id'];
            $regions[$i]['links'] = isset($groups[$id]) ? array_map(static function (array $c): array {
                return ['name' => (string) $c['name'], 'url' => (string) $c['url']];
            }, $groups[$id]['universes']) : [];
            $regions[$i]['universes'] = count($regions[$i]['links']);
            $regions[$i]['products'] = $products->count(PlacePageRules::REGION, $id);
            $byCode[$r['code']] = $regions[$i];
        }

        $mapSvg = $map->exists() ? $map->render($byCode, [
            'universes' => $this->module->tShop('Univers: %count%'),
            'products' => $this->module->tShop('%count% creation(s)'),
            'none' => $this->module->tShop('No univers yet'),
        ]) : '';

        $root = $repository->rootId();
        $rootRow = $root > 0 ? $repository->get($root, $idLang) : null;

        $this->context->smarty->assign([
            'ts_universe_groups' => array_values(array_filter($groups, static function (array $g): bool {
                return $g['universes'] !== [];
            })),
            'ts_regions' => $regions,
            'ts_map' => $mapSvg,
            'ts_map_credit' => RegionMap::credit(),
            'ts_universe_root' => $rootRow === null ? null : [
                'name' => (string) $rootRow['name'],
                'url' => $directory->link($root, (string) $rootRow['link_rewrite'], true, $idLang),
            ],
        ]);

        $this->setTemplate('module:twizauniverse/views/templates/front/universes.tpl');
    }

    public function getBreadcrumbLinks()
    {
        $breadcrumb = parent::getBreadcrumbLinks();
        $breadcrumb['links'][] = ['title' => $this->module->tShop('Univers'),
            'url' => (new UniverseDirectory())->indexLink((int) $this->context->language->id)];

        return $breadcrumb;
    }

    public function getTemplateVarPage()
    {
        $page = parent::getTemplateVarPage();
        $page['meta']['title'] = $this->module->tShop('Our univers');
        $page['body_classes']['tw-universes-page'] = true;

        return $page;
    }
}
