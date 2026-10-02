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

use Twiza\Solidarity\Infrastructure\PrestaShop\EmployeeLanguage;
use Twiza\Solidarity\Application\Till\TillSentence;
use Twiza\Solidarity\Domain\Till\PostedTender;
use Twiza\Solidarity\Domain\Pos\CounterScreen;
use Twiza\Solidarity\Application\Pos\CounterNavigation;
use Twiza\Solidarity\Application\Availability\AvailabilityService;
use Twiza\Solidarity\Application\Cart\CartPlanService;
use Twiza\Solidarity\Application\Pos\PosSaleService;
use Twiza\Solidarity\Application\Pos\CounterQuote;
use Twiza\Solidarity\Domain\Till\PaymentMethod;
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

    /** @var int|null the showroom's region, read once */
    private $region;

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
     * ONE LANGUAGE PER SCREEN, decided once, at the door.
     *
     * A point-of-sale screen has TWO language channels and they were answering
     * separately: the DATA (product names, shelf labels, till figures) which
     * this module reads with an explicit id, and the INTERFACE STRINGS, which
     * PrestaShop's translator takes from the ambient context language. Render
     * the screen for an employee whose own language is switched off and the
     * result was « dir=rtl » around English words.
     *
     * Aligning the ambient language here — at the outermost layer of the
     * request, before anything renders — makes the two agree. It is the same
     * value `EmployeeLanguage::id()` hands the queries, so the screen cannot
     * end up half in one language.
     *
     * NOT the same mistake `CounterCustomer` made: that one borrowed the shop
     * language in the MIDDLE of a request and never gave it back. This is the
     * controller setting the language of its own request, which is exactly
     * what PrestaShop does for every other admin screen.
     */
    public function init()
    {
        parent::init();

        $idLang = EmployeeLanguage::id($this->context);

        if ((int) $this->context->language->id !== $idLang) {
            $this->context->language = new \Language($idLang);
        }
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

        /* ── AND THE STYLESHEET HAS TO BE ASSIGNED HERE ──
           `css_files` and `js_files` reach Smarty in ONE place:
           `AdminController::initFooter()`. `ControllerCore::run()` calls
           that only when `display_footer` is true OR the controller has a
           `className` — and this one has neither: the line above turns the
           footer off, and `className` is null because the screen declares
           a `table` and no model class.

           So turning the footer off silently turned the assets off with
           it, and the page shipped with no stylesheet and no script at
           all — an unstyled column of markup. Nothing in the core says
           so; the rendered HTML did.

           Assigning here is still the last word: `setMedia()` ran before
           `initHeader()`, and nothing after this point adds an asset. */
        $this->context->smarty->assign('css_files', $this->css_files);
        $this->context->smarty->assign('js_files', array_unique($this->js_files));

        $this->context->smarty->assign(['content' => $this->content]);
    }

    public function initToolbar()
    {
        $this->toolbar_btn = [];
    }

    public function setMedia($isNewTheme = false)
    {
        parent::setMedia($isNewTheme);

        /* ── THE ADMIN BUNDLE DOES NOT COME TO THE COUNTER ──
           `parent::setMedia()` piles on the whole back office: bootstrap,
           jQuery and its UI, moment, d3, the theme bundle, and whatever
           every other module hooks onto `actionAdminControllerSetMedia`.
           This screen uses NONE of it — no jQuery (`terminal.js` is plain
           DOM and `fetch`) and not one bootstrap class — and the admin
           theme's own reset would fight a stylesheet that owns the
           viewport. The parent still runs, because core code downstream
           assumes it did; what it collected is then dropped. */
        $this->css_files = [];
        $this->js_files = [];

        $this->addCSS($this->module->assetUri('views/css/terminal.css'));
        /* The module's first standalone script. It is an ENHANCEMENT: every
           field it touches is a plain input in a form that POSTs, and the
           sale completes with this file absent or blocked. */
        /* ── THE PORT LOADS FIRST ──
           `terminal.js` asks `window.tsPrintPort` and falls back to a plain
           link when it is not there, so the order is not a correctness
           requirement — but a port that arrives after the first click is a
           receipt printed the slow way for no reason.

           T8 replaces THIS LINE, and nothing else: its agent script claims
           the port before this file runs, and this file stands down. */
        /* ── THE AGENT, ONLY WHERE ONE IS INSTALLED (T8) ──
           `TS_POS_PRINT_AGENT` is off by default and is off on this
           installation, which has no printer and no drawer. A shop that
           has both turns it on, and `print-agent.js` claims the port
           before the browser fallback runs — the whole of D-T1 being
           reversible, and not one line of the terminal changes.

           NOT LOADED UNCONDITIONALLY, deliberately: this file makes the
           only browser request in the module, and shipping an unverified
           one to every counter that has no agent to answer it would be
           asking every shop to pay for hardware none of them has yet.

           See docs/POS_PRINT_AGENT.md for the protocol, and for the one
           part of T8 that is NOT solved: how an agent reads a receipt
           that sits behind an admin login. */
        if ((bool) Configuration::get('TS_POS_PRINT_AGENT')) {
            $this->addJS($this->module->assetUri('views/js/print-agent.js'));
        }

        $this->addJS($this->module->assetUri('views/js/print-port.js'));
        $this->addJS($this->module->assetUri('views/js/terminal.js'));
    }

    /**
     * The basket (T3). Every change is a POST, as every write surface here.
     *
     * ┌──────────────────────────────────────────────────────────────────┐
     * │  ONE BASKET, TWO SCREENS.                                        │
     * │                                                                  │
     * │  The token lives in the SAME cookie key `AdminTsPos` uses, so a  │
     * │  cashier who starts a sale on the terminal can finish it on the  │
     * │  back-office counter and back again. Two keys would be two       │
     * │  baskets a cashier could not see at once, and the one they were  │
     * │  not looking at would quietly hold stock nobody sold.            │
     * └──────────────────────────────────────────────────────────────────┘
     */
    public function postProcess()
    {
        $actions = ['submitTsTermAdd', 'submitTsTermQuantity',
            'submitTsTermRemove', 'submitTsTermClear', 'submitTsTermSell',
            'submitTsTermTillOpen', 'submitTsTermTillClose',
            'submitTsTermPickup', 'submitTsTermCollect'];
        $acting = false;

        foreach ($actions as $action) {
            if (Tools::isSubmit($action)) { $acting = true; break; }
        }

        if (!$acting) {
            return parent::postProcess();
        }

        if (!$this->viewAccess() || !$this->access('edit')) {
            $this->errors[] = $this->module->t('You do not have permission to edit this.');

            return parent::postProcess();
        }

        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            $this->errors[] = $this->module->t('This action requires a POST request.');

            return parent::postProcess();
        }

        if (Tools::isSubmit('submitTsTermAdd')) {
            $this->addLine();
        } elseif (Tools::isSubmit('submitTsTermQuantity')) {
            $this->changeQuantity();
        } elseif (Tools::isSubmit('submitTsTermRemove')) {
            $this->removeLine();
        } elseif (Tools::isSubmit('submitTsTermSell')) {
            $this->sell();
        } elseif (Tools::isSubmit('submitTsTermTillOpen')) {
            $this->openTill();
        } elseif (Tools::isSubmit('submitTsTermTillClose')) {
            $this->closeTill();
        } elseif (Tools::isSubmit('submitTsTermPickup')) {
            $this->orderForPickup();
        } elseif (Tools::isSubmit('submitTsTermCollect')) {
            $this->collectPickup();
        } else {
            $this->clearBasket();
        }

        return parent::postProcess();
    }

    /** The employee's own basket, in the admin cookie `AdminTsPos` uses. */
    private function basketToken(): string
    {
        return (string) $this->context->cookie->__get('ts_pos_basket');
    }

    private function rememberBasket(string $token): void
    {
        $this->context->cookie->__set('ts_pos_basket', $token);
        $this->context->cookie->write();
    }

    private function forgetBasket(): void
    {
        $this->context->cookie->__unset('ts_pos_basket');
        $this->context->cookie->write();
    }

    /** A tap on a tile. */
    private function addLine(): void
    {
        $result = (new PosSaleService())->addToBasket(
            (int) Tools::getValue('point'),
            $this->basketToken(),
            (int) Tools::getValue('id_product'),
            (int) Tools::getValue('id_product_attribute'),
            1
        );

        if (empty($result['ok'])) {
            $this->errors[] = $this->module->t((string) $result['message']);

            return;
        }

        $this->rememberBasket((string) $result['token']);
    }

    /**
     * − and + on a line.
     *
     * The service RE-QUOTES rather than editing a number: availability was
     * answered for the old quantity, and a row whose quote and quantity
     * disagree is a row nothing downstream can trust.
     */
    private function changeQuantity(): void
    {
        $result = (new CartPlanService())->setLineQuantity($this->basketToken(), [
            'id_product' => (int) Tools::getValue('id_product'),
            'id_product_attribute' => (int) Tools::getValue('id_product_attribute'),
            'quantity' => (int) Tools::getValue('quantity'),
        ]);

        if (empty($result['accepted'])) {
            $this->errors[] = $this->module->t((string) ($result['message'] ?? 'That line could not be changed.'));
        }
    }

    private function removeLine(): void
    {
        $result = (new CartPlanService())->removeLine($this->basketToken(), [
            'id_product' => (int) Tools::getValue('id_product'),
            'id_product_attribute' => (int) Tools::getValue('id_product_attribute'),
        ]);

        if (empty($result['accepted'])) {
            $this->errors[] = $this->module->t((string) ($result['message'] ?? 'That line could not be removed.'));
        }
    }

    /**
     * What the customer paid with — cash, card, or both.
     *
     * AN EMPTY BOX IS NOT A TENDER OF ZERO, the same rule `AdminTsPos`
     * obeys: a cashier who types nothing has not said the customer gave
     * nothing, and a sale with no parts records no tender rather than one
     * of 0.000000.
     *
     * @return array<int, array{method: string, amount: string, reference?: string}>
     */
    private function postedTenders(): array
    {
        /* The rule lives in `PostedTender`; these three names belong to
           this screen's own form. An empty box is not a tender of zero,
           and that sentence is now written once. */
        return PostedTender::fromBoxes(
            (string) Tools::getValue('tender_cash', ''),
            (string) Tools::getValue('tender_card', ''),
            (string) Tools::getValue('tender_reference', '')
        );
    }

    /**
     * Ring the basket.
     *
     * ┌──────────────────────────────────────────────────────────────────┐
     * │  THE TENDER IS JUDGED BEFORE THE GOODS MOVE.                     │
     * │                                                                  │
     * │  `TillSessionService::recordSale()` checks it too and is the     │
     * │  authority — but it runs AFTER the handover by design, so its    │
     * │  refusal arrives once the goods are across the counter. The      │
     * │  counter learned that the hard way (POS-CASH-5): a cashier who   │
     * │  typed 600 on a card for a 500 sale got a completed sale and no  │
     * │  warning. Asked here first, refusing costs nothing.              │
     * │                                                                  │
     * │  The rule is not copied: both calls ask `TillPolicy`.            │
     * └──────────────────────────────────────────────────────────────────┘
     */
    private function sell(): void
    {
        $point = (int) Tools::getValue('point');
        $token = $this->basketToken();
        $tenders = $this->postedTenders();
        $service = new PosSaleService();
        $lines = $service->basketLines($token);

        if ($lines === []) {
            $this->errors[] = $this->module->t('There is nothing in this sale.');

            return;
        }

        $quote = (new CounterQuote())->forLines($lines, $point);

        /* A quote that could not price every line may refuse nothing: its
           total is short by whatever it could not price, so it would reject
           a tender that in fact covers the sale. */
        if ($tenders !== [] && !empty($quote['priced'])) {
            $why = TillPolicy::refuseTenders($tenders, (string) $quote['total']);

            if ($why !== '') {
                $this->errors[] = $this->module->t($why);

                return;
            }
        }

        $result = $service->sellBasket($point, $token, $this->employeeId(), $tenders);

        if (empty($result['ok'])) {
            $this->errors[] = sprintf(
                $this->module->t('The sale was not completed at step "%1$s": %2$s'),
                $this->module->t(\Twiza\Solidarity\Application\Pos\PosSaleService::stepLabels()[(string) $result['step']] ?? (string) $result['step']),
                $this->module->t((string) $result['message'])
            );

            return;
        }

        /* The token is dropped whatever happened next: the context behind it
           is consumed, and a cashier holding a spent token would be shown an
           empty basket they cannot clear. */
        $this->forgetBasket();

        $idOrder = (int) ($result['trace']['order']['id_order'] ?? 0);
        $till = $result['trace']['till'] ?? null;
        $change = is_array($till) && !empty($till['ok']) ? ($till['change'] ?? null) : null;

        $this->context->smarty->assign([
            'ts_sold' => [
                'id_order' => $idOrder,
                'total' => (string) ($result['trace']['order']['total'] ?? '0'),
                'change' => $change,
                'counted' => is_array($till) && !empty($till['ok']),
                'receipt' => $idOrder < 1 ? '' : $this->receiptUrl($idOrder, $point),
            ],
        ]);
    }

    /**
     * One tap, answered without a page load.
     *
     * ┌──────────────────────────────────────────────────────────────────┐
     * │  THE SAME FOUR ACTIONS THE FORMS POST, AND THE SAME METHODS.     │
     * │                                                                  │
     * │  This is a TRANSPORT, not a second way to change a basket. It    │
     * │  calls `addLine()`, `changeQuantity()`, `removeLine()` and        │
     * │  `clearBasket()` — the very methods `postProcess()` calls — and   │
     * │  then renders the same partial the page renders. A browser with  │
     * │  no script posts the forms instead and reaches the same code.    │
     * │                                                                  │
     * │  THE SALE IS NOT HERE. Completing one navigates: a cashier wants │
     * │  a clean screen and a change figure, not a pane that quietly     │
     * │  emptied itself.                                                 │
     * └──────────────────────────────────────────────────────────────────┘
     */
    public function ajaxProcessTsTermBasket(): void
    {
        if (!$this->viewAccess() || !$this->access('edit')) {
            $this->respondJson(['ok' => false,
                'error' => $this->module->t('You do not have permission to edit this.')], 403);

            return;
        }

        /* A write is a POST here too. An endpoint that changed a basket on a
           GET would be one a link could trigger. */
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            $this->respondJson(['ok' => false,
                'error' => $this->module->t('This action requires a POST request.')], 405);

            return;
        }

        $actions = [
            'add' => 'addLine',
            'quantity' => 'changeQuantity',
            'remove' => 'removeLine',
            'clear' => 'clearBasket',
        ];

        $what = (string) Tools::getValue('do', '');

        if (!isset($actions[$what])) {
            $this->respondJson(['ok' => false,
                'error' => $this->module->t('That is not something this basket does.')], 400);

            return;
        }

        $method = $actions[$what];
        $this->{$method}();

        /* The refusals the methods collect are the SAME sentences the page
           would have shown. They are handed back rather than swallowed: a
           tap that does nothing and says nothing is how a cashier learns to
           distrust the screen. */
        $this->respondJson([
            'ok' => $this->errors === [],
            'error' => $this->errors === [] ? '' : (string) reset($this->errors),
            'basket' => $this->renderBasket((int) Tools::getValue('point')),
        ]);
    }

    /** The basket pane alone, from the partial the page uses. */
    private function renderBasket(int $point): string
    {
        $idLang = EmployeeLanguage::id($this->context);
        $basket = $this->basket($point, $idLang);

        $this->context->smarty->assign([
            'ts_point' => $point,
            'ts_basket' => $basket['lines'],
            'ts_basket_total' => $basket['total'],
            'ts_basket_priced' => $basket['priced'],
            'ts_currency' => $this->context->currency,
            'ts_till' => $point > 0
                ? (new TillSessionService())->report($point) : ['open' => false],
            'ts_form_action' => self::$currentIndex . '&token=' . $this->token,
            'ts_back' => $this->context->link->getAdminLink('AdminTsPos'),
        ]);

        return (string) $this->context->smarty->fetch(
            $this->module->getLocalPath() . 'views/templates/admin/terminal-basket.tpl');
    }

    /** @param array<string, mixed> $payload */
    private function respondJson(array $payload, int $status = 200): void
    {
        header('Content-Type: application/json; charset=utf-8');
        header('X-Content-Type-Options: nosniff');
        http_response_code($status);

        echo json_encode($payload, JSON_UNESCAPED_UNICODE);
        exit;
    }

    /** The signed-in employee, from the admin context and nowhere else. */
    private function employeeId(): int
    {
        if (!isset($this->context->employee) || !is_object($this->context->employee)) {
            return 0;
        }

        return (int) $this->context->employee->id;
    }

    /** The receipt lives on `AdminTsPos`; the terminal links to it. */
    private function receiptUrl(int $idOrder, int $point): string
    {
        try {
            return (string) $this->context->link->getAdminLink('AdminTsPos', true, [],
                ['pos_receipt' => $idOrder, 'pos_point' => $point]);
        } catch (\Throwable $e) {
            return '';
        }
    }

    private function clearBasket(): void
    {
        (new PosSaleService())->cancelBasket($this->basketToken());
        $this->forgetBasket();
    }

    private function renderTerminal(): string
    {
        $idLang = EmployeeLanguage::id($this->context);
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

        /* ── WHICH GRID ──
           An unknown scope is the shelf, not an error: a mistyped URL on a
           counter machine must land a cashier on the thing they can sell,
           never on a message. */
        $scope = (string) Tools::getValue('scope', self::SCOPE_SHELF);

        if (!in_array($scope, self::scopes(), true)) {
            $scope = self::SCOPE_SHELF;
        }

        $browsing = $scope === self::SCOPE_REGION || $scope === self::SCOPE_COUNTRY;

        $browse = ($selected > 0 && $browsing)
            ? $this->browse($scope, $selected, $idLang, $search)
            : [];

        /* ── COUNTED ON EVERY TAB, UNLIKE THE OTHER TWO ──
           The browse counts are drawn only for the grid being looked at,
           because a tab label is not worth a catalogue read per tap. This
           one is different: a customer standing there whose order came in
           is the thing a cashier most needs to know WITHOUT clicking, and
           it is one indexed read. */
        $waiting = $selected > 0 ? $this->pos->pickupsWaitingAt($selected) : [];

        foreach ($waiting as $index => $order) {
            $waiting[$index]['lines'] = $this->pos->pickupLines(
                (int) $order['id_ts_order_fulfillment'], $idLang);
        }

        $basket = $this->basket($selected, $idLang);

        $this->context->smarty->assign([
            'ts_points' => $points,
            'ts_point' => $selected,
            'ts_screens' => $this->counterScreens($selected),
            'ts_point_name' => $selected > 0
                ? $this->pointName($known[$selected] ?? []) : '',
            'ts_shelf' => $shelf,
            'ts_scope' => $scope,
            'ts_browse' => $browse,
            /* The tabs carry counts, and the counts are honest even when two
               of them are the same number: at Marrakech every approved offer
               in the country is also in the region, and a cashier reading
               « 36 · 36 » learns something true about where things are made.
               Counted only when the cashier is looking at that grid — a tab
               label is not worth two catalogue reads on every tap. */
            'ts_browse_count' => count($browse),
            'ts_waiting' => $waiting,
            'ts_basket' => $basket['lines'],
            'ts_basket_total' => $basket['total'],
            'ts_basket_priced' => $basket['priced'],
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
            /* LA DIRECTION EST DÉRIVÉE, PAS ÉCRITE. Le gabarit portait
               `dir="rtl"` en dur : sur une session française la ponctuation
               partait à l'envers — « Compte juste » devenait « Compte juste. »
               avec le point à gauche — et personne ne l'avait signalé parce
               qu'un écran de caisse se lit vite. */
            'ts_dir' => EmployeeLanguage::direction($idLang),
            'ts_rtl' => EmployeeLanguage::isRtl($idLang),
            'ts_token' => $this->token,
            'ts_form_action' => self::$currentIndex . '&token=' . $this->token,
            'ts_back' => $this->context->link->getAdminLink('AdminTsPos'),
            'ts_basket_partial' => $this->module->getLocalPath()
                . 'views/templates/admin/terminal-basket.tpl',
        ]);

        return (string) $this->context->smarty->fetch(
            $this->module->getLocalPath() . 'views/templates/admin/terminal.tpl');
    }

    /**
     * The sale being built, priced, with what it comes to.
     *
     * @return array{lines: array<int, array<string, mixed>>, total: string, priced: bool}
     */
    private function basket(int $idSalesPoint, int $idLang): array
    {
        $lines = (new PosSaleService())->basketLines($this->basketToken());

        if ($lines === [] || $idSalesPoint < 1) {
            return ['lines' => [], 'total' => '0.000000', 'priced' => true];
        }

        $labels = $this->pos->labels($lines, $idLang);
        $covers = $this->pos->coverImagesFor(array_column($lines, 'id_product'), $idLang);
        $quote = (new CounterQuote())->forLines($lines, $idSalesPoint);
        $out = [];

        foreach ($quote['lines'] as $line) {
            $key = $line['id_product'] . ':' . $line['id_product_attribute'];
            $cover = $covers[(int) $line['id_product']] ?? null;

            $out[] = [
                'id_product' => (int) $line['id_product'],
                'id_product_attribute' => (int) $line['id_product_attribute'],
                'name' => $labels[$key]['name'] ?? ('#' . $line['id_product']),
                'combination' => $labels[$key]['combination'] ?? '',
                'quantity' => (int) $line['quantity'],
                'unit' => $line['unit'],
                'line' => $line['line'],
                'image' => $cover === null ? '' : $this->imageUrl($cover),
            ];
        }

        return ['lines' => $out, 'total' => (string) $quote['total'],
            'priced' => (bool) $quote['priced']];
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
    /**
     * The other two counter screens, on the same showroom.
     *
     * Built from `CounterScreen`, which is the ONE place that knows
     * what each screen calls the chosen showroom. Before this, none of
     * the three linked to any other and each read a different
     * parameter name, so choosing a معرض on one screen meant choosing
     * it again on the next.
     *
     * @return array<int, array<string, mixed>>
     */
    private function counterScreens(int $idSalesPoint): array
    {
        $module = $this->module;

        return (new CounterNavigation(static function ($id) use ($module) {
            return $module->t((string) $id);
        }))->screens(CounterScreen::TERMINAL, $idSalesPoint);
    }

    /**
     * Open the drawer, from the screen the cashier is standing at.
     *
     * ┌──────────────────────────────────────────────────────────────────┐
     * │  THE HEADER HAS SAID « NO DRAWER » SINCE T1 AND COULD DO         │
     * │  NOTHING ABOUT IT.                                               │
     * │                                                                  │
     * │  A cashier arriving in the morning had to leave the terminal for │
     * │  the back-office counter, open a till there, and come back — to  │
     * │  act on a warning this screen was already showing them.          │
     * └──────────────────────────────────────────────────────────────────┘
     *
     * NOTHING IS DECIDED HERE. `TillSessionService::open()` checks the
     * authorization, refuses a float that is not a countable number, and
     * refuses a second till at a point that already has one. This routes.
     */
    private function openTill(): void
    {
        $result = (new TillSessionService())->open(
            (int) Tools::getValue('point'),
            $this->employeeId(),
            trim((string) Tools::getValue('till_opening_float'))
        );

        if (empty($result['ok'])) {
            $this->errors[] = $this->module->t((string) $result['message']);

            return;
        }

        $this->confirmations[] = $this->module->t((string) $result['message']);
    }

    /**
     * Count it and hand it back.
     *
     * The expectation is NOT posted. The service recomputes it from the
     * session's own movements at the moment of closing — a screen that
     * sent back the figure it displayed would be reconciling against
     * itself.
     *
     * The sentence comes from `TillSentence`, which the counter uses too:
     * two screens describing the same missing dirham differently is worse
     * than either of them describing it badly.
     */
    private function closeTill(): void
    {
        $result = (new TillSessionService())->close(
            (int) Tools::getValue('point'),
            $this->employeeId(),
            trim((string) Tools::getValue('till_counted')),
            trim((string) Tools::getValue('till_reason'))
        );

        $module = $this->module;
        $sentence = TillSentence::forClosing($result, static function ($id) use ($module) {
            return $module->t((string) $id);
        });

        if (empty($result['ok'])) {
            $this->errors[] = $sentence;

            return;
        }

        $this->confirmations[] = $sentence;
    }

    /**
     * The three things a cashier can be looking at.
     *
     * `shelf` is what the room holds and can be sold this second. The other
     * two are BROWSE ONLY: a counter hands over what is in the room, so an
     * article from another showroom is a different act — an order collected
     * later (D-T2), which is T7. Until then the screen says so rather than
     * showing a button that would lie.
     */
    private const SCOPE_SHELF = 'shelf';
    private const SCOPE_REGION = 'region';
    private const SCOPE_COUNTRY = 'country';
    private const SCOPE_WAITING = 'waiting';

    /** @return array<int, string> */
    private static function scopes(): array
    {
        return [self::SCOPE_SHELF, self::SCOPE_REGION,
            self::SCOPE_COUNTRY, self::SCOPE_WAITING];
    }

    /**
     * What the region or the country makes, that this shelf does not hold.
     *
     * ┌──────────────────────────────────────────────────────────────────┐
     * │  NO PRICE ON THESE TILES, DELIBERATELY.                          │
     * │                                                                  │
     * │  The counter's own regional panel has shown none since POS-CASH,  │
     * │  and the reason holds harder on a touch screen: a price invites   │
     * │  the cashier to quote it, and quoting a price for something they │
     * │  cannot hand over is a promise the counter cannot keep. What      │
     * │  they CAN say is who makes it, which is the whole of what is     │
     * │  true today.                                                      │
     * └──────────────────────────────────────────────────────────────────┘
     *
     * @return array<int, array<string, mixed>>
     */
    private function browse(string $scope, int $idSalesPoint, int $idLang, string $search): array
    {
        /* Everything already on this shelf is excluded, because a tile a
           cashier can tap is a better answer than a tile that tells them to
           come back tomorrow for the same jar. */
        $onShelf = array_map(static function (array $line): int {
            return (int) $line['id_product'];
        }, $this->shelf($idSalesPoint, $idLang, ''));

        $rows = $scope === self::SCOPE_COUNTRY
            ? $this->pos->nationalCatalogue($idLang, $onShelf, 200)
            : $this->pos->regionCatalogue($idSalesPoint, $idLang, $onShelf, 200);

        if ($rows === []) {
            return [];
        }

        $covers = $this->pos->coverImagesFor(array_column($rows, 'id_product'), $idLang);

        /* ── WHO ACTUALLY HAS ONE (D-T4) ──
           An approved offer means a cooperative CAN supply, not that a
           unit exists: of the 35 articles a Casablanca cashier can point
           at, 20 exist nowhere at all. ONE read for the whole grid —
           `summariseProducts` with no point means every point — because
           asking per tile would be sixty reads before the first one
           appeared, which is the lesson `coverImagesFor` already
           carries. */
        $held = $this->availability->summariseProducts(
            array_column($rows, 'id_product'), 0);

        $out = [];

        foreach ($rows as $row) {
            $id = (int) $row['id_product'];
            $cover = $covers[$id] ?? null;

            $out[] = [
                'id_product' => $id,
                'name' => (string) ($row['product_name'] ?? ('#' . $id)),
                'maker' => (string) ($row['legal_name'] ?? ''),
                'image' => $cover === null ? '' : $this->imageUrl($cover),
                /* Only meaningful on the national grid: it is the sentence
                   « this comes from somewhere else », and on the regional
                   grid every row would carry the same one. */
                'elsewhere' => $scope === self::SCOPE_COUNTRY
                    && (int) $row['id_ts_geo_region'] !== $this->regionOf($idSalesPoint),
                /* Orderable means SOMEBODY HAS ONE, not that this counter
                   does. The one that does is chosen by the service, which
                   is where that rule belongs — a screen picking a shelf
                   would be a second rule able to disagree with it. */
                'orderable' => (int) ($held[$id]['sellable'] ?? 0) > 0,
            ];
        }

        return $search === '' ? $out : $this->filterBrowse($out, $search);
    }

    /**
     * The region this showroom stands in, read once per request.
     *
     * The READ is the repository's — a controller in this module holds no
     * SQL, and the first draft of this method did. The memo is the
     * controller's own, because a national grid asks per tile.
     */
    private function regionOf(int $idSalesPoint): int
    {
        if ($this->region === null) {
            $this->region = $this->pos->regionOf($idSalesPoint);
        }

        return (int) $this->region;
    }

    /**
     * The same search the shelf obeys, over the fields a browse tile has.
     *
     * Separate from `filter()` because a browse row has no reference and no
     * combination and DOES have a maker — a cashier looking for « Kounouz »
     * is looking for the cooperative, and on this grid that is the field
     * that will find it.
     *
     * @param array<int, array<string, mixed>> $rows
     *
     * @return array<int, array<string, mixed>>
     */
    private function filterBrowse(array $rows, string $search): array
    {
        $needle = mb_strtolower(trim($search));

        if ($needle === '') {
            return $rows;
        }

        $found = [];

        foreach ($rows as $row) {
            $hay = mb_strtolower((string) $row['name'] . ' ' . (string) $row['maker']);

            if (mb_strpos($hay, $needle) !== false) {
                $found[] = $row;
            }
        }

        return $found;
    }
    /**
     * Order an article this room does not hold (T7, D-T2).
     *
     * NOTHING IS DECIDED HERE. `PosSaleService::orderForPickup()` finds
     * the shelf that holds it, refuses when none does, reserves, orders
     * and plans — and stops before the handover and the drawer, because
     * the customer pays on collection (D-T5).
     *
     * The refusal that matters is `nowhere`: it is the one this screen
     * has an answer for, and it says it in the cashier's own words
     * instead of the service's.
     */
    private function orderForPickup(): void
    {
        $result = (new PosSaleService())->orderForPickup(
            (int) Tools::getValue('point'),
            $this->employeeId(),
            [
                'id_product' => (int) Tools::getValue('id_product'),
                'id_product_attribute' => (int) Tools::getValue('id_product_attribute'),
                'quantity' => 1,
            ]
        );

        if (empty($result['ok'])) {
            $this->errors[] = (string) $result['step'] === PosSaleService::STEP_NOWHERE
                ? $this->module->t('No showroom has one to send. Ask the cooperative instead.')
                : $this->module->t((string) ($result['message'] ?? 'That order could not be placed.'));

            return;
        }

        $this->confirmations[] = sprintf(
            $this->module->t('Order %1$s placed. The goods are held and will be collected here — nothing is paid until then.'),
            (string) $result['id_order']
        );
    }

    /**
     * Hand a held order over, and take the money now (D-T5).
     *
     * The tenders are read with `postedTenders()`, the SAME three boxes
     * the tender pad uses — one reading of what a customer handed over,
     * through `PostedTender`, for every way of paying at this counter.
     *
     * A till that refuses does not un-hand the goods. `collectPickup()`
     * returns `counted`, and the screen says which of the two happened
     * rather than letting a cashier discover it on the Z report.
     */
    private function collectPickup(): void
    {
        $result = (new PosSaleService())->collectPickup(
            (int) Tools::getValue('id_ts_order_fulfillment'),
            (int) Tools::getValue('point'),
            $this->employeeId(),
            $this->postedTenders()
        );

        if (empty($result['ok'])) {
            $this->errors[] = $this->module->t(
                (string) ($result['message'] ?? 'That order could not be handed over.'));

            return;
        }

        $this->confirmations[] = empty($result['counted'])
            ? $this->module->t('Handed over. No drawer counted it.')
            : $this->module->t('Handed over, and counted on this drawer.');
    }

}
