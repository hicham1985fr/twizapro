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
                $regions[] = ['name' => (string) $region['name'], 'url' => $url];
            }
        }

        $groups[0] = ['name' => $this->module->tShop('Across Morocco'), 'url' => '', 'universes' => []];

        foreach ($directory->cards($idLang) as $card) {
            $groups[isset($groups[$card['id_region']]) ? $card['id_region'] : 0]['universes'][] = $card;
        }

        $root = $repository->rootId();
        $rootRow = $root > 0 ? $repository->get($root, $idLang) : null;

        $this->context->smarty->assign([
            'ts_universe_groups' => array_values(array_filter($groups, static function (array $g): bool {
                return $g['universes'] !== [];
            })),
            'ts_regions' => $regions,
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
