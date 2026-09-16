<?php
/**
 * TWIZA Solidarity — the counter terminal. A screen a cashier stands at.
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  NO ADMIN CHROME. `$this->display_header = false` AND NO FOOTER.       │
 * │                                                                        │
 * │  `AdminTsPos` is a back-office form and will stay one — it is where an │
 * │  administrator looks at a counter. THIS is the counter: full screen,   │
 * │  no menu, no breadcrumb, nothing a cashier can wander into.            │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * WHY IT IS STILL AN ADMIN CONTROLLER (POS_TERMINAL_STUDY §3)
 *
 * Because the cashier is an EMPLOYEE, and that is not a interface decision.
 * Every row this module writes about a sale names one: `recorded_by_employee`
 * on a till movement, both ends of a session, `authorized_by_employee` on a
 * discount, the fulfilment's actor, and the whole of `SalesPointAuthorization`
 * — which grants a PERSON a BUILDING. A separate « cashier » identity would
 * leave all of those naming nobody.
 *
 * So the terminal reuses PrestaShop's employee login and its permissions, and
 * renders without the chrome. `employee.default_tab` lands a cashier here at
 * login, so they arrive at their till and not at a dashboard.
 *
 * T1 AND T2 ONLY: THE SHELL AND THE GRID
 *
 * This renders a screen and sells nothing. The basket (T3), the tender pad
 * (T4) and the print port (T5) come next, and until they do the tiles are
 * deliberately inert — a button that looks like it sells and does not would
 * be worse than no button.
 *
 * @license Proprietary
 */

use Twiza\Solidarity\Application\Availability\AvailabilityService;
use Twiza\Solidarity\Application\Pos\CounterQuote;
use Twiza\Solidarity\Application\Till\TillSessionService;
use Twiza\Solidarity\Domain\Till\TillPolicy;
use Twiza\Solidarity\Infrastructure\Persistence\PosRepository;

if (!defined('_PS_VERSION_')) {
    exit;
}

class AdminTsTerminalController extends ModuleAdminController
{
    /** The photograph a tile shows. 250px was measured as visibly soft. */
    private const IMAGE_SIZE = 'medium_default';

    /** @var PosRepository|null */
    private $pos;

    /** @var AvailabilityService|null */
    private $availability;

    public function __construct()
    {
        $this->bootstrap = false;
        $this->display = 'view';

        /* A literal, before the parent — ADR-204, as every view controller
           in this module. */
        $this->table = 'configuration';
        $this->lang = false;

        parent::__construct();

        $this->pos = new PosRepository();
        $this->availability = new AvailabilityService();
        $this->meta_title = $this->module->t('Terminal');
    }

    /**
     * NOTHING OF THE BACK OFFICE IS DRAWN.
     *
     * `initContent()` rather than a template flag, because PrestaShop decides
     * the layout before `renderView()` is reached.
     */
    public function initContent()
    {
        $this->display_header = false;
        $this->display_header_javascript = false;
        $this->display_footer = false;
        $this->content = $this->renderTerminal();

        $this->context->smarty->assign(['content' => $this->content]);
    }

    public function initToolbar()
    {
        $this->toolbar_btn = [];
    }

    public function setMedia($isNewTheme = false)
    {
        parent::setMedia($isNewTheme);
        $this->addCSS($this->module->assetUri('views/css/terminal.css'));
    }

    /**
     * A terminal writes nothing yet.
     *
     * T1 and T2 are a screen. The first thing this will accept is a basket
     * line (T3), and it will accept it as a POST like every other write
     * surface in this module.
     */
    public function postProcess()
    {
        return parent::postProcess();
    }

    private function renderTerminal(): string
    {
        $idLang = (int) $this->context->language->id;
        $points = $this->pos->counterPoints($idLang);

        $selected = (int) Tools::getValue('point', 0);

        /* One counter is not a choice. A cashier who works at one showroom
           should never be asked which one. */
        if ($selected < 1 && count($points) === 1) {
            $selected = (int) $points[0]['id_ts_sales_point'];
        }

        $known = [];

        foreach ($points as $point) {
            $known[(int) $point['id_ts_sales_point']] = $point;
        }

        if ($selected > 0 && !isset($known[$selected])) {
            $selected = 0;
        }

        $search = trim((string) Tools::getValue('q', ''));
        $shelf = $selected > 0 ? $this->shelf($selected, $idLang, $search) : [];

        $this->context->smarty->assign([
            'ts_points' => $points,
            'ts_point' => $selected,
            'ts_point_name' => $selected > 0
                ? $this->pointName($known[$selected] ?? []) : '',
            'ts_shelf' => $shelf,
            'ts_search' => $search,
            'ts_currency' => $this->context->currency,
            'ts_employee' => trim((string) $this->context->employee->firstname
                . ' ' . (string) $this->context->employee->lastname),
            /* The drawer, so the header can say whether this sale will be
               counted — the same advisory truth `AdminTsPos` tells. */
            'ts_till' => $selected > 0
                ? (new TillSessionService())->report($selected) : ['open' => false],
            'ts_till_mandatory' => TillPolicy::sessionIsMandatory(),
            /* The controller's own token. `$smarty.get.token` is empty the
               first time this page is opened, and a GET form carrying an empty
               one logs the employee out — `AdminTsPos` found that the hard way. */
            'ts_token' => $this->token,
            'ts_form_action' => self::$currentIndex . '&token=' . $this->token,
            'ts_back' => $this->context->link->getAdminLink('AdminTsPos'),
        ]);

        return (string) $this->context->smarty->fetch(
            $this->module->getLocalPath() . 'views/templates/admin/terminal.tpl');
    }

    /** @param array<string, mixed> $point */
    private function pointName(array $point): string
    {
        foreach (['name', 'legal_name', 'code'] as $field) {
            if (trim((string) ($point[$field] ?? '')) !== '') {
                return (string) $point[$field];
            }
        }

        return '';
    }

    /**
     * What this counter can sell, priced, with a photograph.
     *
     * The availability service decides what may be sold; this adds names,
     * prices and images to its answer. Three batched reads for the whole
     * grid — labels, covers, prices — because a tile that cost two queries
     * would make a shelf of sixty cost a hundred and twenty.
     *
     * @return array<int, array<string, mixed>>
     */
    private function shelf(int $idSalesPoint, int $idLang, string $search): array
    {
        $totals = $this->availability->sellableTotals($idSalesPoint);
        $pairs = [];

        foreach ($totals as $row) {
            if ((int) $row['sellable'] < 1) {
                continue;
            }

            $pairs[] = [
                'id_product' => (int) $row['id_product'],
                'id_product_attribute' => (int) $row['id_product_attribute'],
                'quantity' => 1,
            ];
        }

        if ($pairs === []) {
            return [];
        }

        $labels = $this->pos->labels($pairs, $idLang);
        $covers = $this->pos->coverImagesFor(array_column($pairs, 'id_product'), $idLang);
        $quote = (new CounterQuote())->forLines($pairs, $idSalesPoint);

        $priced = [];

        foreach ($quote['lines'] as $index => $line) {
            $key = $line['id_product'] . ':' . $line['id_product_attribute'];
            $label = $labels[$key] ?? null;
            $cover = $covers[(int) $line['id_product']] ?? null;
            $total = $totals[$key] ?? ['sellable' => 0];

            $priced[] = [
                'id_product' => (int) $line['id_product'],
                'id_product_attribute' => (int) $line['id_product_attribute'],
                'name' => $label === null ? ('#' . $line['id_product']) : $label['name'],
                'combination' => $label === null ? '' : $label['combination'],
                'reference' => $label === null ? '' : $label['reference'],
                'sellable' => (int) $total['sellable'],
                'unit' => $line['unit'],
                /* A tile with no photograph is drawn as a tile with no
                   photograph, not skipped: an article a cashier cannot find
                   because nobody uploaded a picture is worse than a grey
                   square with its name on it. */
                'image' => $cover === null ? '' : $this->imageUrl($cover),
                'sellable_in_catalogue' => $label !== null && (int) $label['active'] === 1,
            ];
        }

        return $search === '' ? $priced : $this->filter($priced, $search);
    }

    /** @param array{id_image: int, rewrite: string} $cover */
    private function imageUrl(array $cover): string
    {
        try {
            return (string) $this->context->link->getImageLink(
                $cover['rewrite'], $cover['id_image'], self::IMAGE_SIZE);
        } catch (\Throwable $e) {
            return '';
        }
    }

    /**
     * The search runs over the shelf, never over the availability query.
     *
     * What may be sold must not depend on what somebody typed — the same rule
     * `AdminTsPos` obeys, for the same reason.
     *
     * @param array<int, array<string, mixed>> $shelf
     *
     * @return array<int, array<string, mixed>>
     */
    private function filter(array $shelf, string $search): array
    {
        $needle = $this->fold($search);

        return array_values(array_filter($shelf, function (array $line) use ($needle): bool {
            foreach (['name', 'reference', 'combination'] as $field) {
                if (mb_strpos($this->fold((string) $line[$field]), $needle) !== false) {
                    return true;
                }
            }

            return false;
        }));
    }

    /** Arabic and French both, folded so a search matches either. */
    private function fold(string $value): string
    {
        $value = mb_strtolower(trim($value));

        return (string) preg_replace('/[\x{064B}-\x{0652}\x{0640}]/u', '', $value);
    }
}
