<?php
/**
 * TWIZA Solidarity — the counter. One line, one customer, one handover.
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  A SCREEN FOR SOMEBODY STANDING UP, WITH A CUSTOMER WAITING.           │
 * │                                                                        │
 * │  Every other tab in this module is for an employee sitting down with   │
 * │  time to read. This one is not: the shelf is a table grouped by        │
 * │  category, the quantity defaults to one, and the confirmation is one   │
 * │  line that ends with the change to give back.                          │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * WHAT THE SHELF SHOWS, AND WHY IT IS NOT THE CATALOGUE
 *
 * A counter can only sell what is physically at that counter. So the list is
 * the sales point's own sellable stock — `AvailabilityService::sellableTotals()`
 * for that point — and not a product search. Product 1242 has 19 units in the
 * shop and 15 of them sellable; the four in quarantine do not appear, because
 * a cashier offered 19 would sell the fourth of them and find out afterwards.
 *
 * WHAT THIS SCREEN SAYS ABOUT MONEY, AND WHEN
 *
 * This header read « NO PAYMENT, STATED ON THE SCREEN » until POS-CASH-2, and
 * that was true for as long as the module recorded none. It records a tender
 * against an open drawer now, and shows what to collect — from PrestaShop's
 * own pricing, through `CounterQuote`, which this controller asks and never
 * second-guesses.
 *
 * The rule the old sentence was protecting is unchanged and still binding: a
 * « paid » button would be the most misleading thing on this page, because a
 * tender is not a settlement. So every figure about money is drawn in the
 * case where it is true — the amount to collect beside the tender box only
 * while a drawer is open — and the copy names BOTH cases rather than the
 * comfortable one.
 *
 * `$this->table` IS A LITERAL, AND ASSIGNED BEFORE THE PARENT — same reason as
 * every other view controller in this module (ADR-204).
 *
 * @license Proprietary
 */

use Twiza\Solidarity\Infrastructure\PrestaShop\EmployeeLanguage;
use Twiza\Solidarity\Application\Till\TillSentence;
use Twiza\Solidarity\Domain\Till\PostedTender;
use Twiza\Solidarity\Domain\Pos\CounterScreen;
use Twiza\Solidarity\Application\Pos\CounterNavigation;
use Twiza\Solidarity\Application\Availability\AvailabilityService;
use Twiza\Solidarity\Application\Pos\CounterDiscountService;
use Twiza\Solidarity\Application\Pos\CounterQuote;
use Twiza\Solidarity\Application\Pos\CounterReceipt;
use Twiza\Solidarity\Application\Pos\CounterReturnService;
use Twiza\Solidarity\Domain\Pos\CounterDiscountPolicy;
use Twiza\Solidarity\Application\Pos\PosSaleService;
use Twiza\Solidarity\Application\Till\TillSessionService;
use Twiza\Solidarity\Domain\Till\PaymentMethod;
use Twiza\Solidarity\Domain\Till\TillPolicy;
use Twiza\Solidarity\Domain\Fulfillment\FulfillmentStatus;
use Twiza\Solidarity\Domain\SalesPoint\PointType;
use Twiza\Solidarity\Infrastructure\Persistence\PosRepository;

if (!defined('_PS_VERSION_')) {
    exit;
}

class AdminTsPosController extends ModuleAdminController
{
    /** @var PosRepository|null */
    private $pos;

    /** @var AvailabilityService|null */
    private $availability;

    /** How many completed sales the screen looks back over. */
    private const HISTORY_SIZE = 20;

    public function __construct()
    {
        $this->bootstrap = true;
        $this->display = 'view';

        /* See the header. A literal, before the parent, deliberately. */
        $this->table = 'configuration';
        $this->lang = false;

        parent::__construct();

        $this->pos = new PosRepository();
        $this->availability = new AvailabilityService();
        $this->meta_title = $this->module->t('Counter');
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

    public function initPageHeaderToolbar()
    {
        /* `display = 'view'` would otherwise title the page « Afficher ». */
        $this->page_header_toolbar_title = $this->module->t('Counter');
        $this->page_header_toolbar_btn = [];
        parent::initPageHeaderToolbar();
    }

    public function initToolbar()
    {
        $this->toolbar_btn = [];
    }

    public function setMedia($isNewTheme = false)
    {
        parent::setMedia($isNewTheme);
        $this->addCSS($this->module->assetUri('views/css/admin.css'));
    }

    /* ═══════════════════════════ Actions ═══════════════════════════ */

    public function postProcess()
    {
        $actions = ['submitTsPosSale', 'submitTsPosList', 'submitTsPosAdd',
            'submitTsPosBasket', 'submitTsPosBasketCancel',
            'submitTsTillOpen', 'submitTsTillClose', 'submitTsPosReturn'];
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

        /* The cashier, from the admin context. Never from the form: this is
           the person the ledger will name as having handed the goods over, and
           a request-supplied employee id would make that attribution
           forgeable. */
        if ($this->employeeId() < 1) {
            $this->errors[] = $this->module->t('No signed-in employee. Sign in again.');

            return parent::postProcess();
        }

        if (Tools::isSubmit('submitTsPosList')) {
            $this->processTsPosList();
        } elseif (Tools::isSubmit('submitTsPosAdd')) {
            $this->processTsPosAdd();
        } elseif (Tools::isSubmit('submitTsPosBasket')) {
            $this->processTsPosBasket();
        } elseif (Tools::isSubmit('submitTsPosReturn')) {
            $this->processTsPosReturn();
        } elseif (Tools::isSubmit('submitTsTillOpen')) {
            $this->processTsTillOpen();
        } elseif (Tools::isSubmit('submitTsTillClose')) {
            $this->processTsTillClose();
        } elseif (Tools::isSubmit('submitTsPosBasketCancel')) {
            $this->processTsPosBasketCancel();
        } else {
            $this->processTsPosSale();
        }

        return parent::postProcess();
    }

    /**
     * Open the drawer at this counter.
     *
     * ┌──────────────────────────────────────────────────────────────────┐
     * │  THE CONTROLLER PARSES. THE SERVICE DECIDES.                     │
     * │                                                                  │
     * │  Nothing here checks an authorization, a float or whether a till │
     * │  is already open. `TillSessionService` does all three and names  │
     * │  its refusal; a guard written here as well would be a second     │
     * │  copy of a rule, and the two would drift.                        │
     * └──────────────────────────────────────────────────────────────────┘
     */
    /**
     * The parts the customer paid with — cash, card, or both.
     *
     * ┌──────────────────────────────────────────────────────────────────┐
     * │  AN EMPTY BOX IS NOT A TENDER OF ZERO.                           │
     * │                                                                  │
     * │  A cashier who types nothing has not said the customer gave      │
     * │  nothing; they have said nothing. So an empty field produces NO  │
     * │  part, and a sale with no parts at all records no tender rather  │
     * │  than a tender of 0.000000 — which is what every sale rung       │
     * │  before D-4 did, and those rows stay legal.                      │
     * └──────────────────────────────────────────────────────────────────┘
     *
     * THE CONTROLLER PARSES. `TillPolicy::refuseTenders()` DECIDES. Nothing
     * here checks that the parts cover the price, that a card was not
     * overpaid, or that a method is real — a second copy of those rules
     * would drift from the first.
     *
     * @return array<int, array{method: string, amount: string, reference?: string}>
     */
    private function postedTenders(): array
    {
        /* The rule lives in `PostedTender`; these three names belong to
           this screen's own form. An empty box is not a tender of zero,
           and that sentence is now written once. */
        return PostedTender::fromBoxes(
            (string) Tools::getValue('pos_tender_cash', ''),
            (string) Tools::getValue('pos_tender_card', ''),
            (string) Tools::getValue('pos_tender_reference', '')
        );
    }

    /**
     * The discount asked for, or nothing.
     *
     * Three fields that travel together: an amount, a reason and the
     * person who authorized it. An amount with no reason and no name is
     * not a discount this counter gives (owner decision D-5), and the
     * policy refuses it — here, before anything moves.
     *
     * @return array{amount: string, reason: string, authorizer: int}|null
     */
    private function postedDiscount(): ?array
    {
        $amount = trim((string) Tools::getValue('pos_discount', ''));

        /* An empty box is not a discount of zero, the same rule the
           tender boxes obey. */
        if ($amount === '') {
            return null;
        }

        return [
            'amount' => $amount,
            'reason' => trim((string) Tools::getValue('pos_discount_reason', '')),
            'authorizer' => (int) Tools::getValue('pos_discount_authorizer', 0),
        ];
    }

    /**
     * Take goods back over the counter they went out over.
     *
     * ┌──────────────────────────────────────────────────────────────┐
     * │  NOTHING LEAVES THE DRAWER HERE, BY OWNER DECISION.          │
     * │                                                              │
     * │  A `customer_return` is post-consumption, so P13 requires an │
     * │  approval and an INSPECTION before anything moves. Paying at │
     * │  the counter would be paying for goods nobody has looked at. │
     * │                                                              │
     * │  So the cashier's two acts are: take the bag, open the case. │
     * │  The confirmation says so in as many words, because a screen │
     * │  that took goods and said nothing would leave a customer     │
     * │  waiting for a refund that was never going to arrive there.  │
     * └──────────────────────────────────────────────────────────────┘
     */
    private function processTsPosReturn(): void
    {
        $result = (new CounterReturnService())->takeBack(
            (string) Tools::getValue('pos_return_sale', ''),
            (int) Tools::getValue('pos_id_sales_point'),
            $this->employeeId(),
            (string) Tools::getValue('pos_return_note', '')
        );

        if (empty($result['ok'])) {
            $this->errors[] = $this->module->t((string) $result['message']);

            return;
        }

        $this->confirmations[] = sprintf(
            $this->module->t('The goods are taken back and case %1$d is open. No money changes hands at the counter — it is settled once somebody has inspected what came back.'),
            (int) $result['id']
        );

        /* A case that would not move out of draft is reported, not
           hidden: the goods are behind the counter either way, and
           somebody has to know nobody was asked to look. */
        if (empty($result['pending_review'])) {
            $this->errors[] = $this->module->t('The case is open but could not be sent for review. Tell the back office.');
        }
    }

    private function processTsTillOpen(): void
    {
        $result = (new TillSessionService())->open(
            (int) Tools::getValue('pos_id_sales_point'),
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
     * session's own movements at the moment of closing — a screen that sent
     * back the figure it displayed would be reconciling against itself.
     */
    private function processTsTillClose(): void
    {
        $result = (new TillSessionService())->close(
            (int) Tools::getValue('pos_id_sales_point'),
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
     * What goes back across the counter, said out loud.
     *
     * ┌────────────────────────────────────────────────────────────────────┐
     * │  THE MODULE COMPUTED THIS AND THEN KEPT IT TO ITSELF.              │
     * │                                                                    │
     * │  `TillPolicy::changeDue()` worked it out and `recordMovement()`    │
     * │  wrote it into the row, and the cashier — standing in front of the │
     * │  customer with a note in their hand — was told « sold » and        │
     * │  nothing else. The one number they need in the next two seconds    │
     * │  was in the database and not on the screen.                        │
     * └────────────────────────────────────────────────────────────────────┘
     *
     * SILENT IN THREE CASES, AND EACH FOR ITS OWN REASON
     *
     *   · No drawer was open — there is no movement, and the tender box was
     *     not drawn in the first place.
     *   · The cashier recorded no tender — absent is not zero, so this must
     *     not announce change of nothing.
     *   · The till refused the movement — the sale still stands (the goods
     *     are across the counter), and a change figure from a handover that
     *     was not recorded would be a number nobody could reconcile.
     *
     * EXACT MONEY IS SAID, NOT PASSED OVER. « 0.00 » as a change line is
     * noise, but silence would read the same as the three cases above.
     *
     * @param array<string, mixed> $result
     */
    /**
     * A link to the receipt for what was just sold.
     *
     * On the confirmation, because that is the two seconds in which the
     * customer is still standing there. A receipt they have to be found
     * again for afterwards is a receipt most customers will not get.
     */
    private function receiptLink(int $idOrder, int $idSalesPoint): string
    {
        if ($idOrder < 1) {
            return '';
        }

        return ' <a href="' . htmlspecialchars(self::$currentIndex . '&token=' . $this->token
            . '&pos_receipt=' . $idOrder . '&pos_point=' . $idSalesPoint, ENT_QUOTES, 'UTF-8')
            . '">' . htmlspecialchars($this->module->t('Print the receipt'), ENT_QUOTES, 'UTF-8')
            . '</a>';
    }

    private function changeSentence(array $result): string
    {
        $till = $result['trace']['till'] ?? null;

        if (!is_array($till) || empty($till['ok'])) {
            return '';
        }

        $change = $till['change'] ?? null;

        if ($change === null) {
            return '';
        }

        /* String identity, which `normalise()` guarantees: one spelling per
           amount, so « 0 », « 0.0 » and « 0.000000 » are one comparison. */
        if (TillPolicy::normalise((string) $change) === TillPolicy::normalise('0')) {
            return ' ' . $this->module->t('Exact money — no change.');
        }

        /* ── FORMATTED BY THE LOCALE, NOT BY `Tools::displayPrice()` ──
           That helper has been deprecated since PrestaShop 1.7.6 and says
           so at runtime; it was the first thing written here and the
           first thing the real controller complained about. `formatPrice`
           is the current path and it is the one the Arabic page needs —
           the currency symbol's side of the number is the locale's
           decision, not this controller's.

           The float appears at the DISPLAY boundary and nowhere earlier:
           the figure reached here as a scale-6 string and was written to
           the row as one. */
        return ' ' . sprintf(
            $this->module->t('Give back: %1$s'),
            $this->formatMoney($change)
        );
    }

    /** One amount, in the reader's own locale. */
    private function formatMoney(string $amount): string
    {
        $locale = $this->context->currentLocale ?? null;
        $iso = (string) ($this->context->currency->iso_code ?? '');

        if ($locale === null || $iso === '') {
            /* A figure with no symbol beats no figure at all: the cashier
               is holding the customer's note and the number is the part
               they act on. */
            return $amount;
        }

        return $locale->formatPrice((float) $amount, $iso);
    }

    /**
     * Is this what the customer handed over a possible payment for this sale?
     *
     * ┌──────────────────────────────────────────────────────────────────┐
     * │  ASKED BEFORE THE GOODS MOVE, AND ASKED AGAIN AFTERWARDS.        │
     * │                                                                  │
     * │  `TillSessionService::recordSale()` validates the tenders too,   │
     * │  and it is the authority — but it runs AFTER the handover, by    │
     * │  design: a drawer must never undo a sale whose goods are already │
     * │  across the counter (D-2).                                       │
     * │                                                                  │
     * │  Which meant a cashier who typed 600 on a card for a 500 sale    │
     * │  got a completed sale, no warning, and an order that shows up on │
     * │  the Z report as counted by no drawer. That is honest and it is  │
     * │  useless: nothing had moved yet when they made the mistake.      │
     * │                                                                  │
     * │  So the question is asked HERE first, against the quote, while   │
     * │  refusing still costs nothing. The rule is not copied — both     │
     * │  calls go to `TillPolicy::refuseTenders()`.                      │
     * └──────────────────────────────────────────────────────────────────┘
     *
     * Silent when no drawer is open: there is no tender box on the screen in
     * that case, so there is nothing to have got wrong.
     *
     * @param array<int, array<string, mixed>> $lines
     * @param array<int, array{method: string, amount: string}> $tenders
     *
     * @return string '' when it is sound, otherwise why not
     */
    private function refuseTenders(array $lines, int $idSalesPoint, array $tenders): string
    {
        if ($tenders === []) {
            return '';
        }

        $quote = $this->quote($lines, $idSalesPoint);

        /* A QUOTE THAT COULD NOT PRICE EVERY LINE MAY NOT REFUSE ANYTHING.
           Its total is short by whatever it could not price, so it would
           reject tenders that in fact cover the sale. The authority after the
           handover still has the real total. */
        if (empty($quote['priced'])) {
            return '';
        }

        return TillPolicy::refuseTenders($tenders, (string) $quote['total']);
    }

    private function processTsPosSale(): void
    {
        $tenders = $this->postedTenders();

        $why = $this->refuseTenders([[
            'id_product' => (int) Tools::getValue('pos_id_product'),
            'id_product_attribute' => (int) Tools::getValue('pos_id_product_attribute'),
            'quantity' => max(1, (int) Tools::getValue('pos_quantity', 1)),
        ]], (int) Tools::getValue('pos_id_sales_point'), $tenders);

        if ($why !== '') {
            $this->errors[] = $this->module->t($why);

            return;
        }

        $service = new PosSaleService();
        $idSalesPoint = (int) Tools::getValue('pos_id_sales_point');

        $result = $service->sell(
            $idSalesPoint,
            (int) Tools::getValue('pos_id_product'),
            (int) Tools::getValue('pos_id_product_attribute'),
            (int) Tools::getValue('pos_quantity', 1),
            $this->employeeId(),
            $tenders
        );

        if (empty($result['ok'])) {
            /* The step is named, because « the sale failed » sends a cashier
               to a manager and « the stock could not be reserved » sends them
               to the shelf. */
            $message = $this->module->t((string) $result['message']);

            /* The untranslated half, kept whole and kept last. It is a
               PrestaShop exception text, and paraphrasing it would lose the
               only sentence that says what actually went wrong. */
            $detail = (string) ($result['trace']['order']['detail'] ?? '');

            $this->errors[] = sprintf(
                $this->module->t('The sale was not completed at step "%1$s": %2$s'),
                $this->module->t(\Twiza\Solidarity\Application\Pos\PosSaleService::stepLabels()[(string) $result['step']] ?? (string) $result['step']),
                $detail === '' ? $message : $message . ' (' . $detail . ')'
            );

            return;
        }

        $idOrder = (int) ($result['trace']['order']['id_order'] ?? 0);

        $this->confirmations[] = ($idOrder > 0
            ? sprintf($this->module->t('Sold and handed over. Order %1$d.'), $idOrder)
            : $this->module->t('Sold and handed over.'))
            . $this->changeSentence($result)
            . $this->receiptLink($idOrder, $idSalesPoint);
    }

    /**
     * Serve a list a visitor built on a kiosk.
     *
     * The lines are re-quoted against today's shelf — the kiosk reserved
     * nothing and said so — so this can refuse where the kiosk accepted. When
     * it does, it names the article rather than the step, because the cashier
     * has a person in front of them who needs to hear which one.
     */
    private function processTsPosList(): void
    {
        $service = new PosSaleService();
        $idSalesPoint = (int) Tools::getValue('pos_id_sales_point');
        $code = (string) Tools::getValue('pos_code', '');
        $tenders = $this->postedTenders();

        /* Priced from the SAME read the preview used — `findList()` is what
           the sale itself calls — so the figure the cashier was shown and the
           figure their tender is judged against cannot be two things. */
        $list = $service->findList($code, $idSalesPoint);
        $why = $this->refuseTenders(
            empty($list['ok']) ? [] : (array) $list['lines'], $idSalesPoint, $tenders);

        if ($why !== '') {
            $this->errors[] = $this->module->t($why);

            return;
        }

        $result = $service->sellList(
            $idSalesPoint,
            $code,
            $this->employeeId(),
            $tenders
        );

        if (empty($result['ok'])) {
            $this->errors[] = sprintf(
                $this->module->t('That kiosk list was not served: %1$s'),
                $this->module->t((string) $result['message'])
            );

            return;
        }

        $idOrder = (int) ($result['trace']['order']['id_order'] ?? 0);

        $this->confirmations[] = ($idOrder > 0
            ? sprintf($this->module->t('Kiosk list served. Order %1$d.'), $idOrder)
            : $this->module->t('Kiosk list served.'))
            . $this->changeSentence($result)
            . $this->receiptLink($idOrder, $idSalesPoint);
    }

    /**
     * The employee's own basket token.
     *
     * In the admin cookie, which is already this employee's private session.
     * Two cashiers at two terminals therefore hold two baskets, which is what
     * two cashiers are — and neither can see the other's.
     */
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

    /** Put one shelf line into the sale being built. */
    private function processTsPosAdd(): void
    {
        $result = (new PosSaleService())->addToBasket(
            (int) Tools::getValue('pos_id_sales_point'),
            $this->basketToken(),
            (int) Tools::getValue('pos_id_product'),
            (int) Tools::getValue('pos_id_product_attribute'),
            (int) Tools::getValue('pos_quantity', 1)
        );

        if (empty($result['ok'])) {
            $this->errors[] = $this->module->t((string) $result['message']);

            return;
        }

        $this->rememberBasket((string) $result['token']);
        $this->confirmations[] = $this->module->t('Added to the sale.');
    }

    /** Ring up everything in it. */
    private function processTsPosBasket(): void
    {
        $service = new PosSaleService();
        $idSalesPoint = (int) Tools::getValue('pos_id_sales_point');
        $tenders = $this->postedTenders();
        $lines = $service->basketLines($this->basketToken());

        /* ── THE DISCOUNT IS SETTLED BEFORE THE TENDER IS JUDGED ──
           The order matters: what the customer owes is the sale MINUS the
           discount, and judging a tender against the undiscounted figure
           would refuse a payment that in fact covers it. */
        $discount = $this->postedDiscount();
        $quote = $this->quote($lines, $idSalesPoint);
        $due = (string) $quote['total'];

        if ($discount !== null) {
            $why = (new CounterDiscountService())->refuse(
                $idSalesPoint, $discount['amount'], $due,
                $discount['reason'], $discount['authorizer']);

            if ($why !== '') {
                $this->errors[] = $this->module->t($why);

                return;
            }

            $due = CounterDiscountPolicy::after($due, $discount['amount']);
        }

        if ($tenders !== [] && !empty($quote['priced'])) {
            $why = TillPolicy::refuseTenders($tenders, $due);

            if ($why !== '') {
                $this->errors[] = $this->module->t($why);

                return;
            }
        }

        $result = $service->sellBasket(
            $idSalesPoint,
            $this->basketToken(),
            $this->employeeId(),
            $tenders,
            $discount === null ? null : $discount['amount']
        );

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

        /* ── THE DECISION, WRITTEN DOWN AFTER THE ORDER EXISTS ──
           Last, and outside the sale, for the same reason the till movement
           is: the goods are across the counter and the order already charges
           the reduced amount. A failure here loses the REASON and the NAME,
           which is a finding the integrity checks will report — not something
           to undo a completed sale over. */
        if ($discount !== null && $idOrder > 0) {
            $recorded = (new CounterDiscountService())->record(
                $idSalesPoint,
                $idOrder,
                (int) ($result['trace']['order']['id_cart_rule'] ?? 0),
                $discount['amount'],
                (string) $quote['total'],
                $discount['reason'],
                $discount['authorizer'],
                $this->employeeId()
            );

            if (empty($recorded['ok'])) {
                $this->errors[] = $this->module->t((string) $recorded['message']);
            }
        }

        $this->confirmations[] = ($idOrder > 0
            ? sprintf($this->module->t('Sold and handed over. Order %1$d.'), $idOrder)
            : $this->module->t('Sold and handed over.'))
            . $this->changeSentence($result)
            . $this->receiptLink($idOrder, $idSalesPoint);
    }

    private function processTsPosBasketCancel(): void
    {
        (new PosSaleService())->cancelBasket($this->basketToken());
        $this->forgetBasket();
        $this->confirmations[] = $this->module->t('The sale was cleared.');
    }

    /* ═══════════════════════════ View ═══════════════════════════ */

    public function renderView()
    {
        /* ── THE RECEIPT TAKES THE WHOLE PAGE ──
           Not a panel on the counter: a receipt is printed, and a print
           stylesheet that had to hide a shelf, a drawer and three sale
           forms would put one of them on a customer's paper the first
           time a selector changed.

           No new tab and no new permission: whoever may sell at this
           counter may reprint what they sold. */
        $receipt = (int) Tools::getValue('pos_receipt', 0);

        if ($receipt > 0) {
            return $this->renderReceipt($receipt);
        }

        $idLang = EmployeeLanguage::id($this->context);
        $points = $this->pos->counterPoints($idLang);

        /* Pre-selected when there is exactly one, because asking a cashier to
           choose between one option is a question with no information in it. */
        $selected = (int) Tools::getValue('pos_point', 0);

        if ($selected < 1 && count($points) === 1) {
            $selected = (int) $points[0]['id_ts_sales_point'];
        }

        $known = [];

        foreach ($points as $point) {
            $known[(int) $point['id_ts_sales_point']] = true;
        }

        if ($selected > 0 && !isset($known[$selected])) {
            $selected = 0;
        }

        /* ── THE SHELF IS READ ONCE ──
           The search is applied to what came back, never to the availability
           query: what is sellable must not depend on what somebody typed.

           And `shelf()` is called ONCE. The first version called it a second
           time to count what the filter had hidden — a second full
           availability pass per page load, against a second instant, so the
           « 3 of 15 » could contradict the table under it. Both numbers now
           come from one read. */
        $search = trim((string) Tools::getValue('pos_q', ''));

        /* Looked up on a GET, which writes nothing: the preview is a reading,
           and the sale is a separate POST the cashier has to press. */
        $code = trim((string) Tools::getValue('pos_code', ''));
        $list = ($code !== '' && $selected > 0)
            ? $this->describeList($code, $selected)
            : null;
        $whole = $selected > 0 ? $this->shelf($selected, $idLang) : [];
        $shelf = $this->filter($whole, $search);

        /* ── WHAT EACH ARTICLE COSTS, FROM PRESTASHOP ──
           Priced AFTER the filter, so the work is bounded by what the
           cashier is looking at rather than by what the building holds:
           measured at roughly a millisecond a line, which is nothing on
           a shelf of fifteen and would be worth paginating on one of
           five hundred.

           The quote is a READING. `CounterQuote` uses the read-only pair
           on `CounterCustomer`, so drawing this page creates no customer
           record and no address. */
        $shelf = $selected > 0 ? $this->quote($shelf, $selected)['lines'] : $shelf;

        /* ── WHAT THE REGION MAKES, ON THE COUNTER TOO ──
           The kiosk tells a visitor « ask at the counter ». Until now the
           counter had nothing to look at, so that sentence sent people to a
           cashier who could only shrug. */
        $region = $selected > 0 ? $this->regionCatalogue($selected, $idLang, $whole, $search) : [];

        $basket = $this->basket($selected);
        $returnSale = $selected > 0 ? trim((string) Tools::getValue('pos_return_sale', '')) : '';

        $this->context->smarty->assign([
            'ts_pos_points' => $points,
            'ts_pos_blocked_points' => $points === [] ? $this->pos->nonCounterPoints($idLang) : [],
            /* The vocabulary's own labels, translated. The raw column
               printed `warehouse` — which is not even one of the four
               values `PointType` declares, so the fallback is the stored
               string rather than a blank cell that would hide it. */
            'ts_pos_point_types' => array_map(function (string $label): string {
                return $this->module->t($label);
            }, PointType::labels()),
            'ts_pos_point' => $selected,
            'ts_screens' => $this->counterScreens($selected),
            'ts_counter_nav' => $this->module->getLocalPath()
                . 'views/templates/admin/counter-nav.tpl',

            /* ── THE DRAWER AT THIS COUNTER (POS-CASH-1) ──
               Only when a counter is chosen: a till belongs to a building,
               and there is nothing to open before somebody says which one.

               `report()` returns `open => false` when none is open, which is
               a LEGAL state — the session is advisory (owner decision D-2), so
               the panel says the sale will not be counted rather than
               refusing to draw. */
            'ts_till' => $selected > 0
                ? (new TillSessionService())->report($selected)
                : ['open' => false],
            'ts_till_mandatory' => TillPolicy::sessionIsMandatory(),

            'ts_pos_shelf' => $shelf,
            /* Grouped for a person scanning, flat for everything that counts.
               Both, because a heading is a reading aid and a total is a fact. */
            'ts_pos_groups' => $this->group($shelf),
            'ts_pos_search' => $search,
            'ts_pos_shelf_total' => count($whole),
            'ts_pos_today' => $selected > 0 ? $this->pos->todayAt($selected) : ['count' => 0, 'total' => 0.0],
            'ts_pos_recent' => $selected > 0 ? $this->sales($selected) : [],
            'ts_pos_statuses' => array_map(function (string $label): string {
                return $this->module->t($label);
            }, FulfillmentStatus::labels()),
            /* A cashier types a code and sees WHAT IS IN IT before selling it.
               Pressing a button whose effect you cannot see is how the wrong
               list gets served to the right person. */
            'ts_pos_region' => $region,
            /* The sale being built, priced, and what it comes to. A
               cashier asked for « what the customer handed over » while
               being shown no amount to collect was being asked to
               reconcile against a number they could not see. */
            /* Built from the LIVE GRANTS. A list assembled any other way
               would offer names the service is going to refuse — and the
               cashier would learn that only after the customer had
               agreed to a price. */
            'ts_pos_authorizers' => $selected > 0
                ? (new CounterDiscountService())->authorizersFor($selected) : [],
            /* ── WHAT A CUSTOMER IS HOLDING A RECEIPT FOR ──
               A GET, which writes nothing: looking up a sale is a
               reading, and taking the goods back is a separate POST the
               cashier has to press. */
            'ts_pos_return' => $returnSale,
            'ts_pos_return_found' => $returnSale === ''
                ? null : (new CounterReturnService())->findSale($returnSale, $selected),
            'ts_pos_basket' => $basket['lines'],
            'ts_pos_basket_total' => $basket['total'],
            'ts_pos_basket_priced' => $basket['priced'],
            'ts_pos_code' => $code,
            'ts_pos_list' => $list,
            'ts_pos_can_edit' => (bool) $this->access('edit'),
            /* The token comes from the controller, not `$smarty.get`:
               a GET form's action query string is discarded by the
               browser, so the token has to travel as a field — and the
               request's own token is empty on the first render. */
            'ts_pos_token' => $this->token,
            'ts_pos_currency' => $this->context->currency,
            'ts_form_action' => self::$currentIndex . '&token=' . $this->token,
        ]);

        return $this->context->smarty->fetch(
            _PS_MODULE_DIR_ . 'twizasolidarity/views/templates/admin/pos.tpl');
    }

    /**
     * The shelf, cut down to what the cashier typed.
     *
     * ┌────────────────────────────────────────────────────────────────────┐
     * │  FILTERING IS NOT AVAILABILITY.                                    │
     * │                                                                    │
     * │  This runs over the shelf the availability service already         │
     * │  produced. Pushing the term into the availability query would make │
     * │  « what may be sold » depend on what somebody typed, and the two   │
     * │  questions must never become one.                                  │
     * └────────────────────────────────────────────────────────────────────┘
     *
     * Matches the name, the reference, the combination, the supplying
     * cooperative and the bare id — a counter is a place where somebody says
     * « the blue one », reads a barcode, or asks for « the Soufiane bracelet »,
     * and all three are the same search.
     *
     * @param array<int, array<string, mixed>> $shelf
     *
     * @return array<int, array<string, mixed>>
     */
    private function filter(array $shelf, string $search): array
    {
        if ($search === '') {
            return $shelf;
        }

        $needle = $this->fold($search);

        return array_values(array_filter($shelf, function (array $line) use ($needle): bool {
            $haystack = $this->fold(implode(' ', [
                (string) $line['name'],
                (string) $line['reference'],
                (string) $line['combination'],
                (string) $line['group_name'],
                implode(' ', (array) $line['suppliers']),
                '#' . $line['id_product'],
            ]));

            return strpos($haystack, $needle) !== false;
        }));
    }

    /**
     * Lower-cased and stripped of the accents a cashier will not type.
     *
     * « Élégance » typed as « elegance » must match, and on an Arabic keyboard
     * the same is true of the diacritics nobody types either. `iconv` is asked
     * first and its failure is not an error: a string it cannot transliterate
     * is simply compared as it stands.
     */
    private function fold(string $value): string
    {
        $folded = @iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $value);

        if (is_string($folded) && $folded !== '') {
            $value = $folded;
        }

        return function_exists('mb_strtolower') ? mb_strtolower($value, 'UTF-8') : strtolower($value);
    }

    /**
     * The shelf, arranged under the headings the catalogue itself gives.
     *
     * Grouping is a reading aid and nothing else: every line keeps its own
     * numbers, and a line that belongs to no category is not hidden — it gets
     * a heading that says so. A cashier who cannot find an article because the
     * catalogue forgot to file it would be worse served than one who sees it
     * sitting under « Uncategorised ».
     *
     * @param array<int, array<string, mixed>> $shelf
     *
     * @return array<int, array{name:string, id:int, lines:array<int, array<string, mixed>>, units:int}>
     */
    private function group(array $shelf): array
    {
        $groups = [];

        foreach ($shelf as $line) {
            $key = (int) $line['group_id'];

            if (!isset($groups[$key])) {
                $groups[$key] = [
                    'id' => $key,
                    'name' => (string) $line['group_name'],
                    'lines' => [],
                    'units' => 0,
                ];
            }

            $groups[$key]['lines'][] = $line;
            $groups[$key]['units'] += (int) $line['sellable'];
        }

        /* Largest group first: a counter screen is scanned from the top, and
           the heading somebody will need most often should be there. The
           unfiled line stays last whatever its size — it is a defect to fix,
           not a department. */
        uasort($groups, static function (array $a, array $b): int {
            if (($a['id'] === 0) !== ($b['id'] === 0)) {
                return $a['id'] === 0 ? 1 : -1;
            }

            return count($b['lines']) <=> count($a['lines']);
        });

        return array_values($groups);
    }
    /**
     * What the region makes that this shelf does not hold, grouped by maker.
     *
     * ┌────────────────────────────────────────────────────────────────────┐
     * │  IT STAYS UP DURING A SEARCH. THE KIOSK'S DOES NOT.                │
     * │                                                                    │
     * │  A visitor searching the kiosk wants the shelf, and burying the    │
     * │  answer under a wall of things they cannot take home would be the  │
     * │  opposite of helping.                                              │
     * │                                                                    │
     * │  A CASHIER is answering « do you have X? », and both halves are    │
     * │  answers: on the shelf, sell it; made in the region, say who makes │
     * │  it. Standing the second half down during a search would hide the  │
     * │  half the question was actually about.                             │
     * └────────────────────────────────────────────────────────────────────┘
     *
     * @param array<int, array<string, mixed>> $shelf the WHOLE shelf, unfiltered
     *
     * @return array<int, array<string, mixed>>
     */
    private function regionCatalogue(int $idSalesPoint, int $idLang, array $shelf, string $search): array
    {
        $onShelf = array_map(static function (array $line): int {
            return (int) $line['id_product'];
        }, $shelf);

        $rows = $this->pos->regionCatalogue($idSalesPoint, $idLang, $onShelf);
        $needle = $search === '' ? '' : $this->fold($search);
        $byMaker = [];

        foreach ($rows as $row) {
            if ($needle !== ''
                && strpos($this->fold((string) $row['product_name'] . ' ' . $row['legal_name']), $needle) === false
            ) {
                continue;
            }

            $id = (int) $row['id_ts_cooperative'];

            if (!isset($byMaker[$id])) {
                $byMaker[$id] = ['id' => $id, 'name' => (string) $row['legal_name'], 'products' => []];
            }

            $byMaker[$id]['products'][] = [
                'id_product' => (int) $row['id_product'],
                'name' => (string) ($row['product_name'] ?? ('#' . (int) $row['id_product'])),
            ];
        }

        uasort($byMaker, static function (array $a, array $b): int {
            return count($b['products']) <=> count($a['products']);
        });

        return array_values($byMaker);
    }

    /**
     * The sale being built, named so a cashier can check it before ringing it.
     *
     * @return array<int, array<string, mixed>>
     */
    private function basket(int $idSalesPoint): array
    {
        $lines = (new PosSaleService())->basketLines($this->basketToken());

        if ($lines === []) {
            return ['lines' => [], 'total' => '0.000000', 'priced' => true];
        }

        $labels = $this->pos->labels($lines, EmployeeLanguage::id($this->context));
        $out = [];

        foreach ($lines as $line) {
            $key = $line['id_product'] . ':' . $line['id_product_attribute'];
            $out[] = [
                'id_product' => (int) $line['id_product'],
                'id_product_attribute' => (int) $line['id_product_attribute'],
                'name' => $labels[$key]['name'] ?? ('#' . $line['id_product']),
                'combination' => $labels[$key]['combination'] ?? '',
                'quantity' => $line['quantity'],
            ];
        }

        return $this->quote($out, $idSalesPoint);
    }

    /**
     * What a set of lines comes to, priced by PrestaShop.
     *
     * One place, so the basket, the kiosk list and the shelf cannot
     * disagree about what an article costs — and so that the sentence
     * « this module computes no price » stays literally true: every
     * figure below came out of `Product::getPriceStatic()`.
     *
     * @param array<int, array<string, mixed>> $lines
     *
     * @return array{priced: bool, total: string, lines: array<int, array<string, mixed>>}
     */
    private function quote(array $lines, int $idSalesPoint): array
    {
        return (new CounterQuote())->forLines($lines, $idSalesPoint);
    }

    /**
     * What a kiosk code contains, in words a cashier can read out.
     *
     * Read-only and side-effect free. `PosSaleService::findList()` is the same
     * function the sale itself calls, so the preview cannot show one thing and
     * the sale serve another.
     *
     * @return array<string, mixed>
     */
    private function describeList(string $code, int $idSalesPoint): array
    {
        $list = (new PosSaleService())->findList($code, $idSalesPoint);

        if (empty($list['ok'])) {
            $list['message'] = $this->module->t((string) $list['message']);

            return $list;
        }

        $labels = $this->pos->labels($list['lines'], EmployeeLanguage::id($this->context));
        $described = [];

        foreach ($list['lines'] as $line) {
            $key = $line['id_product'] . ':' . $line['id_product_attribute'];
            $described[] = [
                'id_product' => (int) $line['id_product'],
                'id_product_attribute' => (int) $line['id_product_attribute'],
                'name' => $labels[$key]['name'] ?? ('#' . $line['id_product']),
                'combination' => $labels[$key]['combination'] ?? '',
                'quantity' => $line['quantity'],
            ];
        }

        $quote = $this->quote($described, $idSalesPoint);
        $list['described'] = $quote['lines'];
        $list['total'] = $quote['total'];
        $list['priced'] = $quote['priced'];

        return $list;
    }

    /**
     * The sales already made here, each with a link to its order.
     *
     * The link is built HERE and not in the template. `{$link}` is not assigned
     * in this controller's Smarty context — a template that calls
     * `$link->getAdminLink()` throws « Call to a member function on null », and
     * it throws at render time, which is to say on the screen, not in any
     * static check. Found by rendering the page rather than reading it.
     *
     * A missing link is not worth an error page either: `orderUrl()` returns an
     * empty string rather than letting the router's absence take the whole
     * screen down, and the template prints the reference unlinked.
     *
     * @return array<int, array<string, mixed>>
     */
    private function sales(int $idSalesPoint): array
    {
        $rows = $this->pos->recentSales($idSalesPoint, self::HISTORY_SIZE);
        $out = [];

        foreach ($rows as $row) {
            $idOrder = (int) $row['id_order'];
            $row['order_url'] = $idOrder > 0 ? $this->orderUrl($idOrder) : '';
            $out[] = $row;
        }

        return $out;
    }
    /**
     * A link to one order in the back office, or nothing.
     *
     * `getAdminLink()` reaches the Symfony router, which is not available in
     * every context this controller can be rendered from — a probe that boots
     * the kernel outside a request gets « Kernel Container is not available ».
     * A convenience link is not worth an exception on a screen whose job is to
     * keep serving a customer, so a failure here costs the hyperlink and
     * nothing else.
     */
    private function orderUrl(int $idOrder): string
    {
        try {
            return (string) $this->context->link->getAdminLink(
                'AdminOrders', true, [], ['id_order' => $idOrder, 'vieworder' => 1]);
        } catch (\Throwable $e) {
            return '';
        }
    }
    /**
     * What this counter can sell right now.
     *
     * The sellable figure is the availability service's, unchanged. This adds
     * names and prices to it and drops the lines with nothing left — a row
     * reading « 0 available » is not an offer, it is noise on a screen whose
     * whole job is to be scanned in two seconds.
     *
     * The EXCLUDED count is kept and shown, because a cashier who can see the
     * item on the shelf and reads « 15 » needs the screen to account for the
     * other four rather than appear wrong.
     *
     * @return array<int, array<string, mixed>>
     */
    private function shelf(int $idSalesPoint, int $idLang): array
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
            ];
        }

        $labels = $this->pos->labels($pairs, $idLang);
        $groups = $this->pos->groupsFor(array_column($pairs, 'id_product'), $idLang);
        $suppliers = $this->pos->suppliersFor($idSalesPoint);
        $unfiled = $this->module->t('Uncategorised');
        $shelf = [];

        foreach ($pairs as $pair) {
            $key = $pair['id_product'] . ':' . $pair['id_product_attribute'];
            $label = $labels[$key] ?? null;
            $total = $totals[$key];
            /* A product the catalogue never filed gets a heading that SAYS so
               rather than none at all. An article a cashier cannot find is
               worse served by being invisible than by sitting under a name
               that admits the gap. */
            $group = $groups[$pair['id_product']] ?? ['id' => 0, 'name' => $unfiled];

            $shelf[] = [
                'id_product' => $pair['id_product'],
                'id_product_attribute' => $pair['id_product_attribute'],
                'name' => $label === null ? ('#' . $pair['id_product']) : $label['name'],
                'reference' => $label === null ? '' : $label['reference'],
                'combination' => $label === null ? '' : $label['combination'],
                'group_id' => (int) $group['id'],
                'group_name' => trim((string) $group['name']) === '' ? $unfiled : (string) $group['name'],
                /* « Who made this? » is the question a showroom visitor asks
                   first, and the ledger has always known: every batch carries
                   the cooperative it came from. Two can supply one article. */
                'suppliers' => $suppliers[$key] ?? [],
                /* A product switched off in the catalogue still has stock on a
                   shelf. The cart refuses it, so say so here rather than let a
                   cashier press a button that cannot work. */
                'sellable_in_catalogue' => $label !== null && (int) $label['active'] === 1,
                'sellable' => (int) $total['sellable'],
                'physical' => (int) $total['physical'],
                'excluded' => (int) $total['excluded'],
            ];
        }

        usort($shelf, static function (array $a, array $b): int {
            return strcasecmp((string) $a['name'], (string) $b['name']);
        });

        return $shelf;
    }

    /**
     * One counter sale, on paper.
     *
     * `CounterReceipt` refuses an order that is not a counter sale, so
     * putting an online order's id in the address bar prints nothing
     * rather than printing somebody else's purchase on this shop's
     * counter stationery under a sales point it was never sold at.
     */
    private function renderReceipt(int $idOrder): string
    {
        $receipt = (new CounterReceipt())->forOrder($idOrder,
            EmployeeLanguage::id($this->context));

        $this->context->smarty->assign([
            'ts_receipt' => $receipt,
            'ts_receipt_currency' => $this->context->currency,
            'ts_receipt_point' => (int) ($receipt['order']['origin_sales_point_id'] ?? 0),
            'ts_receipt_methods' => array_map(function (string $label): string {
                return $this->module->t($label);
            }, PaymentMethod::labels()),
            'ts_form_action' => self::$currentIndex . '&token=' . $this->token,
            /* ── ASKED TO PRINT, NOT DECIDED TO ──
               The print port opens this page with `pos_print=1`. Nothing
               else sets it, so a cashier reading a receipt on screen —
               reprinting yesterday's sale, checking a number — never has a
               dialog thrown at them. The flag is a REQUEST from the port,
               and the page obeys it rather than guessing. */
            'ts_receipt_autoprint' => (int) Tools::getValue('pos_print', 0) === 1,
        ]);

        return (string) $this->context->smarty->fetch(
            $this->module->getLocalPath() . 'views/templates/admin/receipt.tpl');
    }

    /**
     * The signed-in employee.
     *
     * From the admin context and nowhere else.
     */
    private function employeeId(): int
    {
        if (!isset($this->context->employee) || !is_object($this->context->employee)) {
            return 0;
        }

        return (int) ($this->context->employee->id ?? 0);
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
        }))->screens(CounterScreen::COUNTER, $idSalesPoint);
    }

}
