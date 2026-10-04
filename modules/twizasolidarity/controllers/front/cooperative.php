<?php
if (!defined('_PS_VERSION_')) {
    exit;
}

class TwizasolidarityCooperativeModuleFrontController extends ModuleFrontController
{
    /** Google truncates a description near this length; cutting here is kinder than being cut. */
    private const META_DESCRIPTION_MAX = 155;

    /**
     * The cooperative this page is about, kept so the meta can name it.
     *
     * @var array<string, mixed>|null
     */
    private $cooperative;

    public $php_self = 'cooperativemaker-detail';

    /** How many other cooperatives the page suggests at its foot. */
    const RELATED_LIMIT = 4;

    /**
     * The detail page is driven by the ?id_cooperative= query parameter.
     * PrestaShop's default canonical redirect rebuilds a "clean" URL without
     * that parameter and 302-redirects to it, which loses id_cooperative and
     * makes the controller 404. Disable canonicalisation for this controller.
     */
    public function canonicalRedirection($canonicalURL = '')
    {
        return;
    }

    /**
     * The cooperative this page is about, read once.
     *
     * `getTemplateVarPage()` is called from inside `parent::initContent()`,
     * so anything the body of initContent() sets afterwards does not exist
     * yet when the page meta is built. Both callers come through here.
     *
     * Read from twizasolidarity. The ObjectModel is bound to the retired
     * `cooperative` table, and loading a twizasolidarity id through it would
     * silently find nothing and 404 every page.
     *
     * @return array<string, mixed>|null
     */
    private function cooperative(): ?array
    {
        if ($this->cooperative !== null) {
            return $this->cooperative;
        }

        $directory = new \Twiza\Solidarity\Application\Directory\CooperativeDirectoryService();
        $row = $directory->one(
            (int) Tools::getValue('id_cooperative'),
            (int) $this->context->language->id,
            $this->isPreview()
        );

        if ($row === null) {
            return null;
        }

        $prepared = $directory->prepareCooperatives([$row]);
        $this->cooperative = $prepared[0];

        return $this->cooperative;
    }

    /** An employee's preview of a page a visitor may not see (PartnerPreview). */
    private function isPreview(): bool
    {
        return \Twiza\Solidarity\Infrastructure\PrestaShop\PartnerPreview::isValid(
            (int) Tools::getValue('id_cooperative'),
            (int) Tools::getValue(\Twiza\Solidarity\Infrastructure\PrestaShop\PartnerPreview::PARAM_EMPLOYEE),
            (string) Tools::getValue(\Twiza\Solidarity\Infrastructure\PrestaShop\PartnerPreview::PARAM_TOKEN)
        );
    }

    public function initContent()
    {
        /* Asked before the parent runs: a page that has no cooperative must
           not render a shell first and 404 afterwards. */
        if ($this->cooperative() === null) {
            Tools::redirect('index.php?controller=404');
        }

        parent::initContent();

        $idCooperative = (int) Tools::getValue('id_cooperative');
        $directory = new \Twiza\Solidarity\Application\Directory\CooperativeDirectoryService();
        $prepared = [$this->cooperative()];

        $products = $this->getPresentedProducts(
            $directory->productIds($idCooperative));

        $this->context->smarty->assign([
            'cooperative' => $prepared[0],
            'products' => $products,
            'products_count' => count($products),
            /* $cooperative never existed in this scope. PHP 8 warns and hands
               back null, so the exclusion was `!= 0` and the page could list
               itself among its own related cooperatives. It has not, only
               because Soufiane Bronze is not in the top four by offer count. */
            'related_coops' => $this->getRelatedCooperatives($idCooperative),
            'list_url' => $directory->getListUrl(),
            /* BADGE-1. What TWIZA says about THIS COOPERATIVE, on the
               cooperative's own page — the one surface where a cooperative
               badge describes its own subject. Nothing here reaches the
               products above it. */
            'ts_cooperative_badges' => $this->cooperativeBadges($idCooperative),
            /* A preview says so, and is not indexed. */
            'ts_partner_preview' => $this->isPreview(),
        ]);

        $this->setTemplate('module:twizasolidarity/views/templates/front/detail.tpl');
    }

    /**
     * The badges this cooperative carries, and only the published ones.
     *
     * A cooperative can SEE its own waiting claims in its own space; a
     * visitor sees what TWIZA has verified, or nothing. The difference is
     * `BadgePublication`'s and is made in one place.
     *
     * @return array<int, array<string, mixed>>
     */
    protected function cooperativeBadges(int $idCooperative)
    {
        /* ADR-327 — badges are twizabadges'. */
        if (!\Twiza\Solidarity\Infrastructure\Badges\BadgesModule::available()) {
            return [];
        }

        try {
            return (new \Twiza\Badges\Application\BadgeDisplayService())->forEntity(
                \Twiza\Badges\Domain\BadgeEntityType::COOPERATIVE,
                $idCooperative,
                (int) $this->context->language->id
            );
        } catch (\Throwable $e) {
            /* The page is about the cooperative, not about its badges. */
            return [];
        }
    }

    /**
     * Product ids → products presented the way a listing presents them, so the
     * theme's own card partial renders them: price, promo flag, the Favoris
     * heart and the add-to-cart form. The page used to hand-roll a name+photo
     * tile, which was the one card on the site that carried no price.
     *
     * Same construction — and the same per-row guard — as twizacontent's
     * presentProductIds(): one unpresentable row must not take the page down.
     */
    protected function getPresentedProducts(array $productIds)
    {
        if (!$productIds) {
            return [];
        }

        $assembler = new ProductAssembler($this->context);
        $factory = new ProductPresenterFactory($this->context);
        $settings = $factory->getPresentationSettings();
        $presenter = new PrestaShop\PrestaShop\Adapter\Presenter\Product\ProductListingPresenter(
            new PrestaShop\PrestaShop\Adapter\Image\ImageRetriever($this->context->link),
            $this->context->link,
            new PrestaShop\PrestaShop\Adapter\Product\PriceFormatter(),
            new PrestaShop\PrestaShop\Adapter\Product\ProductColorsRetriever(),
            $this->context->getTranslator()
        );

        $out = [];
        foreach (array_map('intval', $productIds) as $idProduct) {
            try {
                $presented = $presenter->present(
                    $settings,
                    $assembler->assembleProduct(['id_product' => $idProduct]),
                    $this->context->language
                );
            } catch (Throwable $e) {
                continue;
            }
            // assembleProduct() happily returns a product that is inactive or
            // not in this shop; the old hand-rolled SQL filtered both out, so
            // keep doing it rather than draw a card that 404s when clicked.
            if (empty($presented['name']) || empty($presented['active'])) {
                continue;
            }
            $out[] = $presented;
        }

        return $out;
    }

    /**
     * Four other cooperatives for the foot of the page, the ones holding the
     * most products first — a cooperative with an empty shelf is a dead end to
     * send a reader to. Deliberately NOT Cooperative::getCooperatives(): that
     * loads all ~195 records and prepareCooperatives() then runs two queries on
     * each one, to draw four cards.
     */
    protected function getRelatedCooperatives($idCooperative)
    {
        $idLang = (int) $this->context->language->id;
        $directory = new \Twiza\Solidarity\Application\Directory\CooperativeDirectoryService();

        /* Ordered by how much each one actually offers, so "related" means a
           cooperative with something to show rather than the next id along. */
        $rows = Db::getInstance()->executeS(
            'SELECT c.`id_ts_cooperative` AS id_cooperative, 0 AS id_territoire,
                    c.`partner_kind`,
                    COALESCE(NULLIF(TRIM(cl.`display_name`), \'\'), c.`legal_name`) AS name,
                    cl.`short_description` AS description,
                    COUNT(o.`id_ts_cooperative_product_offer`) AS n
               FROM `' . _DB_PREFIX_ . 'ts_cooperative` c
               LEFT JOIN `' . _DB_PREFIX_ . 'ts_cooperative_lang` cl
                      ON cl.`id_ts_cooperative` = c.`id_ts_cooperative`
                     AND cl.`id_lang` = ' . $idLang . '
               INNER JOIN `' . _DB_PREFIX_ . 'ts_cooperative_product_offer` o
                       ON o.`id_ts_cooperative` = c.`id_ts_cooperative`
              WHERE c.`active` = 1' . \Twiza\Solidarity\Domain\Cooperative\PublicVisibility::notDemoSql('c') . '
                AND c.`partner_kind` NOT IN (\'' . implode('\', \'', \Twiza\Solidarity\Domain\Cooperative\PartnerKind::nonSupplying()) . '\')
                AND c.`id_ts_cooperative` != ' . (int) $idCooperative . '
              GROUP BY c.`id_ts_cooperative`
              ORDER BY n DESC, c.`legal_name` ASC
              LIMIT ' . (int) self::RELATED_LIMIT);

        if (!$rows) {
            return [];
        }

        foreach ($rows as &$row) {
            $row['link_rewrite'] = Tools::link_rewrite((string) $row['name']);
        }

        return $directory->prepareCooperatives($rows);
    }

    /**
     * This cooperative's own name, description and canonical URL.
     *
     * All 196 of these pages were titled "Twiza" — the shop name — because a
     * module front controller has no row in the `meta` table for PrestaShop to
     * read. Every browser tab, every link shared on WhatsApp and every search
     * result was therefore indistinguishable from every other.
     *
     * The description is the cooperative's own text, stripped and cut on a
     * word boundary; when it has none, a sentence built from what is known.
     * Nothing is invented about a cooperative that did not write it.
     */
    public function getTemplateVarPage()
    {
        $page = parent::getTemplateVarPage();

        $coop = $this->cooperative();

        if ($coop === null) {
            return $page;
        }

        $name = trim((string) ($coop['name'] ?? ''));

        if ($name === '') {
            return $page;
        }

        $page['meta']['title'] = $name;

        $text = trim(preg_replace('/\s+/u', ' ',
            (string) strip_tags((string) ($coop['description'] ?? ''))));

        if ($text === '') {
            $count = (int) ($coop['products_count'] ?? 0);
            $text = $count > 0
                ? sprintf($this->module->l('%1$s : %2$d créations en vente sur TWIZA.'), $name, $count)
                : sprintf($this->module->l('%s, partenaire de TWIZA.'), $name);
        } elseif (mb_strlen($text) > self::META_DESCRIPTION_MAX) {
            /* Cut on a space so the sentence does not end mid-word. */
            $cut = mb_substr($text, 0, self::META_DESCRIPTION_MAX);
            $space = mb_strrpos($cut, ' ');
            $text = ($space === false ? $cut : mb_substr($cut, 0, $space)) . '…';
        }

        $page['meta']['description'] = $text;

        /* A preview is an employee's, never an index entry. */
        if ($this->isPreview()) {
            $page['meta']['robots'] = 'noindex,nofollow';
        }

        if (!empty($coop['url'])) {
            $page['canonical'] = (string) $coop['url'];
        }

        return $page;
    }
    public function getBreadcrumbLinks()
    {
        $breadcrumb = parent::getBreadcrumbLinks();
        $breadcrumb['links'][] = [
            'title' => $this->module->l('Tous les partenaires'),
            'url' => (new \Twiza\Solidarity\Application\Directory\CooperativeDirectoryService())->getListUrl(),
        ];

        return $breadcrumb;
    }
}
