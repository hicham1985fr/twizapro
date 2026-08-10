<?php
/**
 * TWIZA Solidarity — the cooperative's own window, and nothing but a window.
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  THE FIRST FRONT CONTROLLER THIS MODULE HAS EVER HAD.                   │
 * │                                                                         │
 * │  It renders. It does not accept a POST, it defines no form, it writes   │
 * │  no business row, and it takes no identifier from the request. Topics   │
 * │  598 and 602 assert each of those against this file.                    │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * AUTHENTICATION IS PRESTASHOP'S, ENTIRELY
 *
 * `$this->auth = true` hands an anonymous visitor to the store's own login
 * page with a back URL. There is no SSP password, no SSP token, no SSP cookie
 * and no second session. A cooperative user is a customer who signs in the way
 * every other customer signs in; the membership decides what they then see.
 *
 * THE CONTEXT IS DERIVED, NEVER RECEIVED
 *
 * `CooperativeContextService::resolve()` takes no arguments. A cooperative id
 * in the query string, the body, a hidden field or a cookie is not read here —
 * not to validate it, not to prefer it, not at all. Whatever a visitor sends,
 * the answer comes from their session.
 *
 * FAILURE IS A PAGE, NOT A CRASH
 *
 * A customer with no membership, a revoked one, or one whose cooperative has
 * been suspended gets a plain explanation and a link back to their account.
 * A 404 would be safer against enumeration if the resource were secret, but the
 * existence of a cooperative space is not secret — only its contents are, and
 * those are never assembled without a granted context.
 *
 * @license Proprietary
 */

use Twiza\Solidarity\Application\Access\CooperativeContextService;
use Twiza\Solidarity\Application\Access\CooperativeSpaceReadModel;
use Twiza\Solidarity\Application\Access\SspAuditService;
use Twiza\Solidarity\Domain\Access\CooperativeContext;

if (!defined('_PS_VERSION_')) {
    exit;
}

class TwizasolidarityCooperativespaceModuleFrontController extends ModuleFrontController
{
    /** PrestaShop's own guard: an anonymous visitor never reaches initContent(). */
    public $auth = true;

    /** @var bool */
    public $ssl = true;

    /** @var string */
    public $php_self = 'cooperativespace';

    /**
     * PrestaShop's canonical redirect must not run here.
     *
     * ┌────────────────────────────────────────────────────────────────────┐
     * │  THIS IS WHY THE PAGE 404'd FOR A LOGGED-IN CUSTOMER AND REDIRECTED │
     * │  CLEANLY FOR AN ANONYMOUS ONE.                                      │
     * └────────────────────────────────────────────────────────────────────┘
     *
     * `FrontController::init()` ends with `canonicalRedirection()`, which
     * compares the requested URL against `getPageLink($this->php_self)`. For a
     * module controller that resolves to
     * `index.php?controller=cooperativespace` — a page with **zero rows in
     * `ps_meta`**, because it is not a PrestaShop page at all. The browser was
     * being sent there, and there is nothing there.
     *
     * An anonymous visitor never saw it: the `$auth` check redirects to the
     * login page earlier in `init()`, so the canonical step is never reached.
     * Sign in, and it is. That asymmetry is what made the fault look like a
     * routing problem when routing was fine — the anonymous request answered
     * 302 and looked healthy.
     *
     * Overriding it to do nothing is the established treatment, and this
     * installation already carries the precedent:
     * `cooperativemaker/controllers/front/detail.php` does exactly this.
     *
     * Nothing is lost by it. Canonicalisation exists to collapse duplicate
     * product and category URLs for search engines; this page has one URL, is
     * behind authentication, and must never be indexed.
     *
     * @param string $canonicalURL
     */
    public function canonicalRedirection($canonicalURL = '')
    {
        return;
    }

    public function init()
    {
        /* Where PrestaShop sends them back to after they sign in. Built from
           the module link rather than from the current URL, so a crafted
           `back` parameter cannot ride along. */
        $this->authRedirection = $this->context->link->getModuleLink(
            'twizasolidarity', 'cooperativespace', [], true);

        parent::init();
    }

    public function initContent()
    {
        parent::initContent();

        $audit = new SspAuditService();
        $context = (new CooperativeContextService(null, $audit))->resolve();

        /* One event per page load, not per asset. The resolution itself is
           recorded by the context service; nothing further is written for a
           page that simply rendered. */

        if (!$context->isGranted()) {
            $this->renderDenied($context);

            return;
        }

        $view = (new CooperativeSpaceReadModel())->build(
            $context, (int) $this->context->language->id);

        if (!$view['granted']) {
            /* The context resolved and the read model still refused — the
               cooperative record is gone or the policy said no. Treat it as a
               refusal rather than rendering an empty shell. */
            $this->renderDenied(CooperativeContext::denied(
                CooperativeContext::DENIED_COOPERATIVE_NOT_ELIGIBLE, $context->idCustomer()));

            return;
        }

        $this->context->smarty->assign([
            'ts_granted' => true,
            'ts_view' => $view,
            'ts_account_url' => $this->context->link->getPageLink('my-account', true),
            'ts_is_rtl' => (bool) $this->context->language->is_rtl,
        ]);

        $this->setTemplate('module:twizasolidarity/views/templates/front/cooperativespace.tpl');
    }

    /**
     * Say why, without saying anything about anybody else.
     *
     * The reason codes map to messages that describe the VISITOR's own
     * situation. None of them reveals whether a cooperative exists, how many
     * there are, or anything about another one.
     */
    private function renderDenied(CooperativeContext $context): void
    {
        $messages = [
            CooperativeContext::DENIED_NO_MEMBERSHIP => $this->trans(
                'This account is not linked to a cooperative. If you represent one, ask your TWIZA contact to set it up.',
                [], 'Modules.Twizasolidarity.Shop'),
            CooperativeContext::DENIED_REVOKED => $this->trans(
                'Access for this account has been withdrawn. Please contact TWIZA if you think this is a mistake.',
                [], 'Modules.Twizasolidarity.Shop'),
            CooperativeContext::DENIED_COOPERATIVE_NOT_ELIGIBLE => $this->trans(
                'Your cooperative\'s participation is currently on hold. Please contact TWIZA.',
                [], 'Modules.Twizasolidarity.Shop'),
            CooperativeContext::DENIED_AMBIGUOUS => $this->trans(
                'This account is linked to more than one cooperative, which is not supported. Please contact TWIZA.',
                [], 'Modules.Twizasolidarity.Shop'),
            CooperativeContext::DENIED_INVALID_ROLE => $this->trans(
                'This account\'s cooperative role is not recognised. Please contact TWIZA.',
                [], 'Modules.Twizasolidarity.Shop'),
        ];

        $this->context->smarty->assign([
            'ts_granted' => false,
            'ts_denied_message' => $messages[$context->reason()] ?? $this->trans(
                'This account cannot open the cooperative area.', [], 'Modules.Twizasolidarity.Shop'),
            'ts_account_url' => $this->context->link->getPageLink('my-account', true),
            'ts_is_rtl' => (bool) $this->context->language->is_rtl,
        ]);

        $this->setTemplate('module:twizasolidarity/views/templates/front/cooperativespace.tpl');
    }

    public function setMedia()
    {
        parent::setMedia();

        $this->registerStylesheet(
            'twizasolidarity-ssp',
            'modules/twizasolidarity/views/css/ssp.css',
            ['media' => 'all', 'priority' => 200]
        );
    }

    /**
     * The breadcrumb, so the page sits inside the customer's account rather
     * than floating on its own.
     *
     * @return array<string, mixed>
     */
    public function getBreadcrumbLinks()
    {
        $breadcrumb = parent::getBreadcrumbLinks();

        $breadcrumb['links'][] = [
            'title' => $this->trans('Your account', [], 'Shop.Theme.Customeraccount'),
            'url' => $this->context->link->getPageLink('my-account', true),
        ];

        $breadcrumb['links'][] = [
            'title' => $this->trans('Cooperative area', [], 'Modules.Twizasolidarity.Shop'),
            'url' => $this->context->link->getModuleLink('twizasolidarity', 'cooperativespace', [], true),
        ];

        return $breadcrumb;
    }
}
