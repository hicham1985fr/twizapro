<?php
if (!defined('_PS_VERSION_')) {
    exit;
}

class TwizasolidarityCooperativesModuleFrontController extends ModuleFrontController
{
    /** Cards per page in the « Nos créateurs » grid (4 columns × 3 rows). */
    const PER_PAGE = 12;

    public function initContent()
    {
        parent::initContent();

        // Paginate on the raw rows, before prepareCooperatives(): that helper
        // instantiates a Cooperative and counts its products for every row, so
        // preparing all ~190 of them to show twelve cost ~380 queries a hit.
        $directory = new \Twiza\Solidarity\Application\Directory\CooperativeDirectoryService();
        $rows = $directory->all((int) $this->context->language->id);
        $total = count($rows);
        $pages = max(1, (int) ceil($total / self::PER_PAGE));
        $page = (int) Tools::getValue('p', 1);
        $page = max(1, min($pages, $page));
        $from = ($page - 1) * self::PER_PAGE;

        $cooperatives = $directory->prepareCooperatives(
            array_slice($rows, $from, self::PER_PAGE)
        );

        $this->context->smarty->assign([
            'cooperatives' => $cooperatives,
            'pager' => $this->buildPager($page, $pages, $total, count($cooperatives), $from),
            'landing' => $directory->getLandingContent((int) $this->context->language->id),
        ]);

        $this->setTemplate('module:twizasolidarity/views/templates/front/list.tpl');
    }

    /**
     * Page links for the grid, with the current page ±1 plus the two ends and
     * an ellipsis for whatever is skipped — 16 pages of numbers would otherwise
     * be a wider block than the section it paginates.
     */
    protected function buildPager($page, $pages, $total, $shown, $from)
    {
        $links = [];
        if ($pages > 1) {
            $window = [1, $pages, $page - 1, $page, $page + 1];
            $window = array_values(array_unique(array_filter($window, function ($n) use ($pages) {
                return $n >= 1 && $n <= $pages;
            })));
            sort($window);

            $previous = 0;
            foreach ($window as $n) {
                if ($previous && $n > $previous + 1) {
                    $links[] = ['gap' => true];
                }
                $links[] = [
                    'gap' => false,
                    'page' => $n,
                    'url' => $this->getPageUrl($n),
                    'current' => $n === $page,
                ];
                $previous = $n;
            }
        }

        return [
            'page' => $page,
            'pages' => $pages,
            'total' => $total,
            'from' => $shown ? $from + 1 : 0,
            'to' => $from + $shown,
            'links' => $links,
            'prev' => $page > 1 ? $this->getPageUrl($page - 1) : '',
            'next' => $page < $pages ? $this->getPageUrl($page + 1) : '',
        ];
    }

    /**
     * The grid sits at the foot of a long landing page, so every page link
     * carries the section anchor — without it each click lands back on the hero.
     */
    protected function getPageUrl($page)
    {
        $params = $page > 1 ? ['p' => (int) $page] : [];

        return $this->context->link->getModuleLink($this->module->name, 'cooperatives', $params) . '#coop-createurs';
    }

    /**
     * The page's own name, description and canonical URL.
     *
     * ┌────────────────────────────────────────────────────────────────────┐
     * │  EVERY PAGE THIS MODULE SERVES WAS TITLED "Twiza".                 │
     * │                                                                    │
     * │  PrestaShop fills `page.meta` from the `meta` table, keyed by       │
     * │  controller; a module front controller has no row there, so the     │
     * │  shop name was all that reached the browser tab, the share card     │
     * │  and the search result — on this page and on all 196 cooperative    │
     * │  pages alike.                                                       │
     * │                                                                    │
     * │  The title comes from the landing content, which is editable per    │
     * │  language in the Back Office, so it stays in the owner's hands      │
     * │  rather than being frozen in code.                                 │
     * └────────────────────────────────────────────────────────────────────┘
     */
    public function getTemplateVarPage()
    {
        $page = parent::getTemplateVarPage();

        $directory = new \Twiza\Solidarity\Application\Directory\CooperativeDirectoryService();
        $idLang = (int) $this->context->language->id;
        $landing = $directory->getLandingContent($idLang);

        $title = trim(strip_tags((string) ($landing['h_eyebrow'] ?? '')));

        if ($title === '') {
            $title = $this->module->l('Artisans & coopératives');
        }

        $page['meta']['title'] = $title;

        $count = count($directory->all($idLang));
        $page['meta']['description'] = sprintf(
            $this->module->l('Les %d coopératives et artisans partenaires de TWIZA, leur savoir-faire et leurs créations.'),
            $count
        );

        $page['canonical'] = $directory->getListUrl();

        return $page;
    }
    public function getBreadcrumbLinks()
    {
        // Standalone "Artisans & Coopératives" landing — no breadcrumb (visible
        // nav is suppressed in the template; empty the links so the JSON-LD
        // breadcrumb schema drops the crumb too).
        return ['count' => 0, 'links' => []];
    }
}
