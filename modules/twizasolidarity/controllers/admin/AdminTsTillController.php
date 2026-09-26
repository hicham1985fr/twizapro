<?php
/**
 * TWIZA Solidarity — the Z report. What a drawer held, and what it should have.
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  THIS SCREEN IS READ SITTING DOWN. THE COUNTER IS NOT.                 │
 * │                                                                        │
 * │  Opening and closing a drawer stays on `AdminTsPos`, where the cashier │
 * │  is standing with the money in front of them. Nothing here writes —    │
 * │  not one form, not one POST — because a reconciliation surface that    │
 * │  could also adjust the thing it reconciles is not a reconciliation     │
 * │  surface.                                                              │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * WHAT IT REFUSES TO FLATTER
 *
 * Three things on this page exist to stop it reading better than the truth:
 *
 *   · The expectation is RECOMPUTED from the session's rows and printed
 *     beside the one stored at closing. Equal on a healthy session; different
 *     means somebody went back in afterwards.
 *   · The counter sales that NO drawer counted are listed here, at the same
 *     counter, under the sessions that did. That number is the cost of an
 *     advisory session (owner decision D-2) and it is the one that decides
 *     whether the session should become mandatory.
 *   · An open drawer is shown, and labelled as not yet counted. A report that
 *     hid it would let a shop believe the day was closed when it was not.
 *
 * `$this->table` IS A LITERAL, AND ASSIGNED BEFORE THE PARENT — ADR-204, the
 * same reason as every other view controller in this module.
 *
 * @license Proprietary
 */

use Twiza\Solidarity\Infrastructure\PrestaShop\EmployeeLanguage;
use Twiza\Solidarity\Domain\Pos\CounterScreen;
use Twiza\Solidarity\Application\Pos\CounterNavigation;
use Twiza\Solidarity\Application\Till\TillSessionService;
use Twiza\Solidarity\Domain\Till\PaymentMethod;
use Twiza\Solidarity\Domain\Till\TillMovementType;
use Twiza\Solidarity\Domain\Till\TillPolicy;
use Twiza\Solidarity\Domain\Till\TillSessionStatus;
use Twiza\Solidarity\Infrastructure\Persistence\PosRepository;

if (!defined('_PS_VERSION_')) {
    exit;
}

class AdminTsTillController extends ModuleAdminController
{
    /** How many sessions the list looks back over. */
    private const HISTORY_SIZE = 30;

    /** And how many uncounted sales it will name before saying « and more ». */
    private const UNATTACHED_SIZE = 50;

    /** @var PosRepository|null */
    private $pos;

    /** @var TillSessionService|null */
    private $till;

    public function __construct()
    {
        $this->bootstrap = true;
        $this->display = 'view';

        /* See the header. A literal, before the parent, deliberately. */
        $this->table = 'configuration';
        $this->lang = false;

        parent::__construct();

        $this->pos = new PosRepository();
        $this->till = new TillSessionService();
        $this->meta_title = $this->module->t('Till report');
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
        $this->page_header_toolbar_title = $this->module->t('Till report');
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

    /**
     * NOTHING IS WRITTEN HERE.
     *
     * Not a guard against a form that exists — there is no form. It is the
     * statement that there will not be one: the day somebody adds a « correct
     * this figure » button to a Z report, the report stops being evidence.
     */
    public function postProcess()
    {
        return parent::postProcess();
    }

    public function renderView()
    {
        $idLang = EmployeeLanguage::id($this->context);
        $points = $this->pos->counterPoints($idLang);

        /* Pre-selected when there is exactly one, because asking somebody to
           choose between one option is a question with no information in it. */
        $selected = (int) Tools::getValue('till_point', 0);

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

        $sessions = $selected > 0 ? $this->till->sessionsAt($selected, self::HISTORY_SIZE) : [];

        /* ── WHICH SESSION IS OPEN ON THE PAGE ──
           The one asked for, if it belongs to this counter. Otherwise the
           newest, because a person opening a Z report almost always wants the
           last one — and « almost always » is worth one fewer click. */
        $asked = (int) Tools::getValue('till_session', 0);
        $belongs = false;

        foreach ($sessions as $session) {
            if ((int) $session['id_ts_till_session'] === $asked) {
                $belongs = true;
                break;
            }
        }

        if (!$belongs) {
            $asked = $sessions === [] ? 0 : (int) $sessions[0]['id_ts_till_session'];
        }

        $report = $asked > 0 ? $this->till->reportFor($asked) : ['found' => false];
        $unattached = $selected > 0 ? $this->till->unattachedAt($selected, self::UNATTACHED_SIZE) : [];

        /* ── THE LINKS ARE BUILT HERE, NOT IN THE TEMPLATE ──
           `{$link}` is not assigned in this controller's Smarty context,
           so a template calling `$link->getAdminLink()` throws « Call to a
           member function on null » at render time with every static check
           green. `AdminTsPos` learned that the hard way; this one inherits
           the lesson rather than the bug. */
        if (!empty($report['movements'])) {
            $report['movements'] = array_map(function (array $movement): array {
                $movement['order_url'] = $this->orderUrl((int) ($movement['id_order'] ?? 0));

                return $movement;
            }, $report['movements']);
        }

        $unattached = array_map(function (array $order): array {
            $order['order_url'] = $this->orderUrl((int) $order['id_order']);

            return $order;
        }, $unattached);

        $this->context->smarty->assign([
            'ts_till_points' => $points,
            'ts_till_point' => $selected,
            'ts_screens' => $this->counterScreens($selected),
            'ts_counter_nav' => $this->module->getLocalPath()
                . 'views/templates/admin/counter-nav.tpl',
            'ts_till_sessions' => $sessions,
            'ts_till_session_id' => $asked,
            'ts_till_report' => $report,
            'ts_till_unattached' => $unattached,
            'ts_till_unattached_capped' => count($unattached) >= self::UNATTACHED_SIZE,
            'ts_till_mandatory' => TillPolicy::sessionIsMandatory(),
            'ts_till_statuses' => array_map(function (string $label): string {
                return $this->module->t($label);
            }, TillSessionStatus::labels()),
            'ts_till_types' => array_map(function (string $label): string {
                return $this->module->t($label);
            }, TillMovementType::labels()),
            /* « Mixed » is not among these, deliberately: a sale paid two
               ways shows two rows, which is what it is. */
            'ts_till_methods' => array_map(function (string $label): string {
                return $this->module->t($label);
            }, PaymentMethod::labels()),
            'ts_till_currency' => $this->context->currency,
            /* The token comes from the controller, not `$smarty.get`: a GET
               form's action query string is discarded by the browser, so the
               token travels as a field — and the request's own is empty the
               first time the page is opened. */
            'ts_till_token' => $this->token,
            'ts_form_action' => self::$currentIndex . '&token=' . $this->token,
        ]);

        return $this->context->smarty->fetch(
            $this->module->getLocalPath() . 'views/templates/admin/till.tpl');
    }

    /** A link to an order, or nothing when the router cannot build one. */
    private function orderUrl(int $idOrder): string
    {
        if ($idOrder < 1) {
            return '';
        }

        try {
            return (string) $this->context->link->getAdminLink(
                'AdminOrders', true, [], ['id_order' => $idOrder, 'vieworder' => 1]);
        } catch (\Throwable $e) {
            return '';
        }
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
        }))->screens(CounterScreen::TILL, $idSalesPoint);
    }

}
