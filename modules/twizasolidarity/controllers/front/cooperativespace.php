<?php
/**
 * TWIZA Solidarity — the cooperative's own window, and one narrow door.
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  THE FIRST FRONT CONTROLLER THIS MODULE HAS EVER HAD, AND SINCE SSP-3B │
 * │  THE FIRST ONE A CUSTOMER MAY POST TO.                                  │
 * │                                                                         │
 * │  What it accepts is one action name and eight named commercial terms.  │
 * │  It writes NO business row itself: every POST is handed to              │
 * │  `CooperativeOfferRevisionService`, which decides, refuses and audits.  │
 * │  It still takes no TENANT from the request — an identifier may name a   │
 * │  row, never a cooperative (ADR-215).                                    │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * WHAT THE DOOR DOES NOT OPEN ONTO
 *
 * A proposal. Not the offer. Nothing posted here changes an operational term,
 * an eligibility, a price in force, a quantity, a catalogue product or a sale
 * price — a revision waits for TWIZA, and TWIZA's side of it is SSP-4.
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
use Twiza\Solidarity\Application\Offer\CooperativeOfferRevisionService;
use Twiza\Solidarity\Application\Proposal\CooperativeProductProposalService;
use Twiza\Solidarity\Application\Shipment\CooperativeDispatchService;
use Twiza\Solidarity\Domain\Access\CooperativeContext;
use Twiza\Solidarity\Domain\Receiving\CooperativeDispatchPolicy;
use Twiza\Solidarity\Domain\Space\SpaceSection;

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

    /** The conversation just opened by this request, shown straight away. */
    private $openedThread = 0;

    /** ADR-305 — what a référenceur typed, handed back when its file is refused. */
    private $referralDraft = [];

    /** 2026-10-11 — a refused badge request: what was typed, and what each box needs. */
    private $badgePosted = [];

    /** @var array<string, string> 'box:reference' | 'field:12' => sentence */
    private $badgeErrors = [];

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

    /**
     * The write surface (SSP-3B).
     *
     * ┌──────────────────────────────────────────────────────────────────┐
     * │  THE CONTROLLER PARSES. THE SERVICE DECIDES.                     │
     * └──────────────────────────────────────────────────────────────────┘
     *
     * Nothing here checks a role, an ownership or a state. It resolves the
     * context from the SESSION, reads named scalars out of the POST, and hands
     * both to `CooperativeOfferRevisionService`, which refuses and audits. A
     * guard in a controller is a guard one new entry point can walk around.
     *
     * `postProcess()` rather than `initContent()`: PrestaShop runs it before
     * the page renders, so a successful write is reflected in the view the
     * customer receives rather than one request later.
     */
    public function postProcess()
    {
        parent::postProcess();

        if (!Tools::isSubmit('ts_revision_action')) {
            return;
        }

        /* CSRF. PrestaShop's own front token, bound to this controller and
           this customer's session — not a second authentication system, and
           never a tenant identifier. A missing or wrong token is a refused
           request, not a silently ignored one. */
        if (!$this->isTokenValid()) {
            $this->errors[] = $this->trans(
                'This form has expired. Please open the page again and retry.',
                [], 'Modules.Twizasolidarity.Shop');

            return;
        }

        $audit = new SspAuditService();
        $context = (new CooperativeContextService(null, $audit))->resolve();
        $service = new CooperativeOfferRevisionService(null, $audit);

        /* Identifiers may come from the request. The cooperative may not — it
           is `$context`'s, resolved from the authenticated customer, and the
           service re-scopes every lookup by it. */
        $action = (string) Tools::getValue('ts_revision_action');

        /* ADR-300 — a conversation with TWIZA is EVERY role's, so it is routed
           before the supplier-only refusal below. Same token, same rule: the
           controller parses, the service decides. */
        if ($action === 'thread_open' || $action === 'thread_reply') {
            $this->handleThreadAction($action, $context, $audit);

            return;
        }

        /* ADR-301 — a partner's own profile and declarations are every role's
           too, and routed before the same refusal. */
        if ($action === 'profile_contact' || $action === 'profile_reviewed' || $action === 'declaration_create') {
            $this->handleProfileAction($action, $context, $audit);

            return;
        }

        /* 2026-10-11 — a partner asks TWIZA for a badge from its list, or
           withdraws a request still waiting. Every role's: routed before the
           supplier-only refusal. */
        if ($action === 'badge_request' || $action === 'badge_request_withdraw') {
            $this->handleBadgeRequest($action, $context, $audit);

            return;
        }

        /* ADR-307 — a showroom partner's shelf count or restock request. Not a
           supplier's act; the service refuses every kind but those that run a place. */
        if ($action === 'point_count' || $action === 'point_restock' || $action === 'point_hours') {
            $this->handlePointReport($action, $context, $audit);

            return;
        }

        /* ADR-305 — a référenceur's producer file. Not a supplier's act, so
           routed before the refusal below; the service refuses every kind
           but the référenceur. */
        if ($action === 'referral_submit' || $action === 'referral_withdraw') {
            $this->handleReferralAction($action, $context, $audit);

            return;
        }

        /* Every OTHER action on this surface is a SUPPLIER's: revise an offer,
           propose a product, declare a dispatch. A référenceur, a vendeur
           exposant or an exploitant supplies nothing (Profils Twiza.xlsx), and
           the sections that carry these forms are not shown to them — but a
           hidden form is not a refused request, so it is refused here too. */
        if ($context->isGranted() && !\Twiza\Solidarity\Domain\Cooperative\PartnerKind::supplies(
                (new \Twiza\Solidarity\Infrastructure\Persistence\PartnerRoleRepository())
                    ->kindOf($context->idCooperative()))) {
            $this->errors[] = $this->trans(
                'Your partner role does not supply products to TWIZA, so this action is not available.',
                [], 'Modules.Twizasolidarity.Shop');

            return;
        }

        /* ADR-306 — a supplier answers a supply request. A supplier's act, so
           after the refusal above; the service decides the rest. */
        if ($action === 'supply_respond') {
            $this->handleSupplyResponse($context, $audit);

            return;
        }

        /* ADR-318 — a supplier declares a speciality, or withdraws one waiting. */
        if ($action === 'speciality_declare' || $action === 'speciality_withdraw') {
            $sp = new \Twiza\Solidarity\Application\Speciality\SpecialityService(null, null, null, $audit);
            $S = \Twiza\Solidarity\Application\Speciality\SpecialityService::class;
            $result = $action === 'speciality_withdraw'
                ? $sp->withdraw($context, (int) Tools::getValue('ts_declaration'))
                : $sp->declare($context, (int) $this->context->language->id, (string) Tools::getValue('ts_spec_action'),
                    (int) Tools::getValue('ts_spec_category'), (string) Tools::getValue('ts_spec_note'), (string) Tools::getValue('ts_thread_key'));

            if ($result['status'] === $S::OK || $result['status'] === $S::ALREADY_SENT) {
                $this->success[] = $action === 'speciality_withdraw'
                    ? $this->trans('Your declaration is withdrawn.', [], 'Modules.Twizasolidarity.Shop')
                    : $this->trans('Your declaration has been sent to TWIZA. Its decision appears here.', [], 'Modules.Twizasolidarity.Shop');
            } elseif ($result['errors'] !== []) {
                foreach ($result['errors'] as $code) {
                    $this->errors[] = $this->module->tShop(\Twiza\Solidarity\Domain\Speciality\SpecialityRules::refusalLabels()[$code] ?? 'Choose one of the categories listed.');
                }
            } else {
                $this->errors[] = $result['status'] === $S::REFUSED_LIVE
                    ? $this->trans('A declaration is already waiting for TWIZA. Wait for its decision, or withdraw it.', [], 'Modules.Twizasolidarity.Shop')
                    : $this->trans('This could not be sent from your account.', [], 'Modules.Twizasolidarity.Shop');
            }

            return;
        }

        /* ADR-315 — a revendeur asks for its selling link. */
        if ($action === 'seller_link_create') {
            $made = (new \Twiza\Solidarity\Application\SellerLink\SellerLinkService(null, null, null, $audit))->create($context);
            $made['ok']
                ? $this->success[] = $this->trans('Your selling link is ready. Share it: the orders it brings appear here.', [], 'Modules.Twizasolidarity.Shop')
                : $this->errors[] = $this->trans('This could not be sent from your account.', [], 'Modules.Twizasolidarity.Shop');

            return;
        }

        /* ADR-314 — a production unit declares its workshop or a floor price. */
        if ($action === 'workshop_declare' || $action === 'workshop_withdraw' || $action === 'floor_propose' || $action === 'floor_withdraw') {
            $this->handleProductionUnit($action, $context, $audit);

            return;
        }

        /* ADR-312 — an artisan or a production unit asks for an advance. */
        if ($action === 'advance_request' || $action === 'advance_withdraw') {
            $this->handleAdvance($action, $context, $audit);

            return;
        }

        /* ADR-310 — a producer answers a product TWIZA put out to it. */
        if ($action === 'call_answer' || $action === 'call_withdraw') {
            $this->handleCallAnswer($action, $context, $audit);

            return;
        }

        /* ADR-309 — an intermediary declares who makes an offer's product. */
        if ($action === 'maker_declare') {
            $this->handleMakerDeclaration($context, $audit);

            return;
        }

        /* SSP-5 — product proposals share this surface, this token check and
           this rule: the controller parses, the service decides. */
        if (strpos($action, 'proposal_') === 0) {
            $this->handleProposalAction($action, new SspAuditService());

            return;
        }

        /* P17-D7.1 — dispatch shares this surface, this token check and
           this rule: the controller parses, the service decides. */
        if (strpos($action, 'dispatch_') === 0) {
            $this->handleDispatchAction($action, new SspAuditService());

            return;
        }

        $idOffer = (int) Tools::getValue('ts_offer_id');
        $idRevision = (int) Tools::getValue('ts_revision_id');

        switch ($action) {
            case 'create':
                $result = $service->createDraft($context, $idOffer, $this->postedTerms());
                $success = $this->trans('Your proposal has been saved as a draft.',
                    [], 'Modules.Twizasolidarity.Shop');
                break;

            case 'update':
                $result = $service->updateDraft($context, $idRevision, $this->postedTerms());
                $success = $this->trans('Your draft has been updated.',
                    [], 'Modules.Twizasolidarity.Shop');
                break;

            case 'submit':
                $result = $service->submit($context, $idRevision);
                $success = $this->trans('Your proposal has been sent to TWIZA for review.',
                    [], 'Modules.Twizasolidarity.Shop');
                break;

            case 'withdraw':
                $result = $service->withdraw($context, $idRevision);
                $success = $this->trans('Your proposal has been withdrawn.',
                    [], 'Modules.Twizasolidarity.Shop');
                break;

            default:
                /* An unknown action is refused rather than ignored. Falling
                   through silently would make a typo indistinguishable from a
                   probe. */
                $this->errors[] = $this->trans('That action is not available here.',
                    [], 'Modules.Twizasolidarity.Shop');

                return;
        }

        if ($result['ok']) {
            $this->success[] = $success;

            return;
        }

        foreach ($result['errors'] as $error) {
            /* As on the proposal path: the validator speaks the catalogue
               SOURCE, the partner reads it in its own language. */
            $this->errors[] = $this->module->tShop((string) $error);
        }

        if ($result['errors'] === []) {
            $this->errors[] = $this->refusalMessage($result['reason']);
        }
    }

    /**
     * The product-proposal half of the write surface (SSP-5).
     *
     * Same shape as the revision half: the controller parses, the service
     * decides. It reads an action, an id and the named descriptive/term fields
     * — and no cooperative, ever. `id_product`, a selling price and a tax group
     * are not in the read list and there is no branch that adds them, because
     * none of them is the cooperative's to state (D4, ADR-207).
     */
    private function handleProposalAction(string $action, SspAuditService $audit): void
    {
        $context = (new CooperativeContextService(null, $audit))->resolve();
        $service = new CooperativeProductProposalService(null, $audit);
        $idProposal = (int) Tools::getValue('ts_proposal_id');

        switch ($action) {
            case 'proposal_create':
                $result = $service->createDraft($context, $this->postedProposal());
                $success = $this->trans('Your product proposal has been saved as a draft.',
                    [], 'Modules.Twizasolidarity.Shop');
                break;

            case 'proposal_update':
                $result = $service->update($context, $idProposal, $this->postedProposal());
                $success = $this->trans('Your product proposal has been updated.',
                    [], 'Modules.Twizasolidarity.Shop');
                break;

            case 'proposal_submit':
                $result = $service->submit($context, $idProposal);
                $success = $this->trans('Your product proposal has been sent to TWIZA.',
                    [], 'Modules.Twizasolidarity.Shop');
                break;

            case 'proposal_withdraw':
                $result = $service->withdraw($context, $idProposal);
                $success = $this->trans('Your product proposal has been withdrawn.',
                    [], 'Modules.Twizasolidarity.Shop');
                break;

            default:
                $this->errors[] = $this->trans('That action is not available here.',
                    [], 'Modules.Twizasolidarity.Shop');

                return;
        }

        if ($result['ok']) {
            $this->success[] = $success;

            return;
        }

        foreach ($result['errors'] as $error) {
            /* The validator speaks the catalogue SOURCE; the partner reads it
               in its own language. */
            $this->errors[] = $this->module->tShop((string) $error);
        }

        if ($result['errors'] === []) {
            $this->errors[] = $this->proposalRefusalMessage($result['reason']);
        }
    }

    /**
     * The fields a cooperative may describe, read by name.
     *
     * Nothing else is read, so nothing else can be posted — the first of the
     * three narrowings SSP-3B established (ADR-215).
     *
     * @return array<string, mixed>
     */
    /**
     * Declare a dispatch toward TWIZA (P17-D7.1).
     *
     * ┌────────────────────────────────────────────────────────────────────┐
     * │  THE CONTROLLER PARSES. THE SERVICE DECIDES.                       │
     * │                                                                    │
     * │  Nothing here checks a capability, compares a cooperative or        │
     * │  touches SQL. It reads three scalars off the request and hands the  │
     * │  RESOLVED context to the service, which re-asks every question —    │
     * │  so a future surface reaching the same service cannot skip one.     │
     * └────────────────────────────────────────────────────────────────────┘
     */
    /**
     * The profile (ADR-301): the contact form applies, the legal-and-bank
     * form PROPOSES, the declaration is recorded. The service decides.
     */
    private function handleProfileAction(string $action, CooperativeContext $context, SspAuditService $audit): void
    {
        if ($action === 'declaration_create') {
            $result = (new \Twiza\Solidarity\Application\PartnerSpace\PartnerDeclarationService(null, null, $audit))
                ->declare($context, Tools::getValue('ts_has_conflict') === '1', (string) Tools::getValue('ts_statement'));

            if ($result['ok']) {
                $this->success[] = $this->trans('Your declaration has been recorded.', [], 'Modules.Twizasolidarity.Shop');
            } elseif ($result['reason'] === \Twiza\Solidarity\Application\PartnerSpace\PartnerDeclarationService::REFUSED_STATEMENT) {
                $this->errors[] = $this->trans('Describe the conflict of interest in at least 10 characters.', [], 'Modules.Twizasolidarity.Shop');
            } else {
                $this->errors[] = $this->trans('Your account cannot do this here.', [], 'Modules.Twizasolidarity.Shop');
            }

            return;
        }

        $fields = $action === 'profile_contact'
            ? array_merge(\Twiza\Solidarity\Domain\Capability\ProfileFieldPolicy::selfServiceFields(),
                \Twiza\Solidarity\Domain\Capability\ProfileFieldPolicy::selfServiceLangFields())
            : ['legal_name', 'ice', 'registration_number', 'tax_identifier', 'bank_holder', 'bank_name', 'bank_rib'];
        $input = [];

        foreach ($fields as $field) {
            $raw = Tools::getValue('ts_' . $field, null);

            if ($raw === null || $raw === false) {
                continue;
            }

            /* The RIB is never pre-filled (it is shown masked), so an empty
               box means « unchanged », not « remove my account ». */
            if ($field === 'bank_rib' && trim((string) $raw) === '') {
                continue;
            }

            $input[$field] = (string) $raw;
        }

        $result = (new \Twiza\Solidarity\Application\Profile\VendorProfileService(null, null, $audit))
            ->update($context, (int) $this->context->language->id, $input);

        if (!$result['ok']) {
            $this->errors[] = $this->trans('Your account cannot do this here.', [], 'Modules.Twizasolidarity.Shop');

            return;
        }

        if ($result['applied'] !== []) {
            $this->success[] = $this->trans('Your contact details have been saved.', [], 'Modules.Twizasolidarity.Shop');
        }

        if ($result['proposed'] !== []) {
            $this->success[] = $this->trans('Your changes have been sent to TWIZA. They apply once TWIZA has checked them.', [], 'Modules.Twizasolidarity.Shop');
        }

        foreach ($result['refused'] as $refused) {
            if (strpos($refused, ':owner_only') !== false) {
                $this->errors[] = $this->trans('Only an owner can change the bank details.', [], 'Modules.Twizasolidarity.Shop');
            } elseif (strpos($refused, 'rib_not_24_digits') !== false) {
                $this->errors[] = $this->trans('A RIB has 24 digits. Check the number and try again.', [], 'Modules.Twizasolidarity.Shop');
            } elseif (strpos($refused, 'pending_change_exists') !== false) {
                $this->errors[] = $this->trans('A change to one of these details is already waiting for TWIZA.', [], 'Modules.Twizasolidarity.Shop');
            }
        }

        if ($result['applied'] === [] && $result['proposed'] === [] && $result['refused'] === []) {
            $this->success[] = $this->trans('Nothing has changed.', [], 'Modules.Twizasolidarity.Shop');
        }
    }

    private function handleThreadAction(string $action, CooperativeContext $context, SspAuditService $audit): void
    {
        $service = new \Twiza\Solidarity\Application\Messaging\PartnerMessagingService(null, $audit);
        $S = \Twiza\Solidarity\Application\Messaging\PartnerMessagingService::class;

        if ($action === 'thread_open') {
            $result = $service->open(
                $context,
                (string) Tools::getValue('ts_thread_kind'),
                (string) Tools::getValue('ts_report_type'),
                (string) Tools::getValue('ts_subject'),
                (string) Tools::getValue('ts_body'),
                (int) Tools::getValue('ts_related'),
                (string) Tools::getValue('ts_thread_key')
            );
        } else {
            $result = $service->reply(
                $context,
                (int) Tools::getValue('ts_thread_id'),
                (string) Tools::getValue('ts_body'),
                (string) Tools::getValue('ts_thread_key')
            );
        }

        if ($result['status'] === $S::OK || $result['status'] === $S::ALREADY_SENT) {
            $this->openedThread = (int) $result['id'];
            $this->success[] = $result['status'] === $S::ALREADY_SENT
                ? $this->trans('This message was already sent.', [], 'Modules.Twizasolidarity.Shop')
                : $this->trans('Your message has been sent to TWIZA. Its answer will appear here.', [], 'Modules.Twizasolidarity.Shop');

            return;
        }

        $this->errors[] = $this->threadRefusalMessage((string) $result['reason']);
    }

    private function handleCallAnswer(string $action, CooperativeContext $context, SspAuditService $audit): void
    {
        $service = new \Twiza\Solidarity\Application\SupplyCall\SupplyCallAnswerService(null, null, null, $audit);
        $S = \Twiza\Solidarity\Application\SupplyCall\SupplyCallAnswerService::class;

        if ($action === 'call_withdraw') {
            $result = $service->withdraw($context, (int) Tools::getValue('ts_answer'));
            $result['status'] === $S::OK
                ? $this->success[] = $this->trans('Your answer is withdrawn. You may answer again while the call is open.', [], 'Modules.Twizasolidarity.Shop')
                : $this->errors[] = $this->trans('This answer can no longer be withdrawn.', [], 'Modules.Twizasolidarity.Shop');

            return;
        }

        $points = array_map('intval', array_column((new \Twiza\Solidarity\Application\Shipment\CooperativeDispatchService())->eligibleDestinations(), 'id_ts_sales_point'));
        $result = $service->answer($context, (int) Tools::getValue('ts_call'), [
            'price' => (string) Tools::getValue('ts_call_price'), 'lead_min' => (string) Tools::getValue('ts_call_lead_min'),
            'lead_max' => (string) Tools::getValue('ts_call_lead_max'), 'capacity_quantity' => (string) Tools::getValue('ts_call_capacity'),
            'capacity_period' => (string) Tools::getValue('ts_call_period'), 'quantity' => (string) Tools::getValue('ts_call_quantity'),
            'id_point' => (string) Tools::getValue('ts_call_point'), 'note' => (string) Tools::getValue('ts_call_note'),
        ], $points, (string) Tools::getValue('ts_thread_key'));

        if ($result['status'] === $S::OK || $result['status'] === $S::ALREADY_SENT) {
            $this->success[] = $this->trans('Your answer has been sent to TWIZA. Only TWIZA reads it.', [], 'Modules.Twizasolidarity.Shop');

            return;
        }

        if ($result['errors'] !== []) {
            $labels = \Twiza\Solidarity\Domain\SupplyCall\SupplyCallRules::refusalLabels();

            foreach ($result['errors'] as $code) {
                $this->errors[] = $this->module->tShop($labels[$code] ?? 'Give your price to TWIZA, above zero (for example 120 or 120.50).');
            }

            return;
        }

        $this->errors[] = $result['status'] === $S::REFUSED_LIVE
            ? $this->trans('You have already answered this call. Withdraw your answer first to send another.', [], 'Modules.Twizasolidarity.Shop')
            : ($result['status'] === $S::REFUSED_NOT_OPEN
                ? $this->trans('This call is closed to answers.', [], 'Modules.Twizasolidarity.Shop')
                : $this->trans('This could not be sent from your account.', [], 'Modules.Twizasolidarity.Shop'));
    }

    private function handleProductionUnit(string $action, CooperativeContext $context, SspAuditService $audit): void
    {
        $service = new \Twiza\Solidarity\Application\ProductionUnit\ProductionUnitService(null, null, null, $audit);
        $S = \Twiza\Solidarity\Application\ProductionUnit\ProductionUnitService::class;

        if ($action === 'workshop_withdraw' || $action === 'floor_withdraw') {
            $result = $service->withdraw($context, $action === 'workshop_withdraw' ? 'workshop' : 'floor', (int) Tools::getValue('ts_declaration'));
            $result['status'] === $S::OK
                ? $this->success[] = $this->trans('Your declaration is withdrawn.', [], 'Modules.Twizasolidarity.Shop')
                : $this->errors[] = $this->trans('TWIZA has already decided this declaration; it can no longer be withdrawn.', [], 'Modules.Twizasolidarity.Shop');

            return;
        }

        $key = (string) Tools::getValue('ts_thread_key');
        $result = $action === 'workshop_declare'
            ? $service->declareWorkshop($context, [
                'locality' => (string) Tools::getValue('ts_ws_locality'), 'premises' => (string) Tools::getValue('ts_ws_premises'),
                'surface' => (string) Tools::getValue('ts_ws_surface'), 'equipment' => (string) Tools::getValue('ts_ws_equipment'),
                'people' => (string) Tools::getValue('ts_ws_people'), 'women' => (string) Tools::getValue('ts_ws_women'),
                'processes' => (string) Tools::getValue('ts_ws_processes'),
            ], $key)
            : $service->proposeFloor($context, (int) $this->context->language->id, [
                'id_offer' => (string) Tools::getValue('ts_floor_offer'), 'floor' => (string) Tools::getValue('ts_floor_price'),
                'note' => (string) Tools::getValue('ts_floor_note'),
            ], $key);

        if ($result['status'] === $S::OK || $result['status'] === $S::ALREADY_SENT) {
            $this->success[] = $this->trans('Your declaration has been sent to TWIZA. Its decision appears here.', [], 'Modules.Twizasolidarity.Shop');

            return;
        }

        if ($result['errors'] !== []) {
            $labels = \Twiza\Solidarity\Domain\ProductionUnit\ProductionUnitRules::refusalLabels();

            foreach ($result['errors'] as $code) {
                $this->errors[] = $this->module->tShop($labels[$code] ?? 'Choose one of your approved offers.');
            }

            return;
        }

        $this->errors[] = $result['status'] === $S::REFUSED_LIVE
            ? $this->trans('A declaration is already waiting for TWIZA. Wait for its decision, or withdraw it.', [], 'Modules.Twizasolidarity.Shop')
            : $this->trans('This could not be sent from your account.', [], 'Modules.Twizasolidarity.Shop');
    }

    private function handleAdvance(string $action, CooperativeContext $context, SspAuditService $audit): void
    {
        $service = new \Twiza\Solidarity\Application\Advance\AdvanceRequestService(null, null, null, $audit);
        $S = \Twiza\Solidarity\Application\Advance\AdvanceRequestService::class;

        if ($action === 'advance_withdraw') {
            $result = $service->withdraw($context, (int) Tools::getValue('ts_advance'));
            $result['status'] === $S::OK
                ? $this->success[] = $this->trans('Your request is withdrawn.', [], 'Modules.Twizasolidarity.Shop')
                : $this->errors[] = $this->trans('TWIZA has already decided this request; it can no longer be withdrawn.', [], 'Modules.Twizasolidarity.Shop');

            return;
        }

        $result = $service->request($context, (int) $this->context->language->id, [
            'basis' => (string) Tools::getValue('ts_advance_basis'), 'purpose' => (string) Tools::getValue('ts_advance_purpose'),
            'amount' => (string) Tools::getValue('ts_advance_amount'), 'note' => (string) Tools::getValue('ts_advance_note'),
        ], (string) Tools::getValue('ts_thread_key'));

        if ($result['status'] === $S::OK || $result['status'] === $S::ALREADY_SENT) {
            $this->success[] = $this->trans('Your request has been sent to TWIZA. Its decision appears here.', [], 'Modules.Twizasolidarity.Shop');

            return;
        }

        if ($result['errors'] !== []) {
            $labels = \Twiza\Solidarity\Domain\Advance\AdvanceRules::refusalLabels();

            foreach ($result['errors'] as $code) {
                $this->errors[] = $this->module->tShop($labels[$code] ?? 'Say what the advance is for.');
            }

            return;
        }

        $this->errors[] = $result['status'] === $S::REFUSED_LIVE
            ? $this->trans('An advance is already asked against this. Wait for TWIZA\'s decision, or withdraw it.', [], 'Modules.Twizasolidarity.Shop')
            : $this->trans('This could not be sent from your account.', [], 'Modules.Twizasolidarity.Shop');
    }

    private function handleMakerDeclaration(CooperativeContext $context, SspAuditService $audit): void
    {
        $S = \Twiza\Solidarity\Application\Offer\OfferMakerService::class;
        $file = $_FILES['ts_maker_proof'] ?? null;
        /* Only a file PHP itself received for this request is read. */
        $ok = is_array($file) && (int) ($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_OK
            && is_uploaded_file((string) $file['tmp_name']);

        $result = (new \Twiza\Solidarity\Application\Offer\OfferMakerService(null, null, null, $audit))->declare($context, [
            'id_offer' => (string) Tools::getValue('ts_maker_offer'),
            'maker_name' => (string) Tools::getValue('ts_maker_name'),
            'maker_partner' => (string) Tools::getValue('ts_maker_partner'),
            'maker_locality' => (string) Tools::getValue('ts_maker_locality'),
            'production_type' => (string) Tools::getValue('ts_maker_type'),
            'note' => (string) Tools::getValue('ts_maker_note'),
        ], $ok ? (string) $file['tmp_name'] : '', $ok ? (string) $file['name'] : '', (string) Tools::getValue('ts_thread_key'));

        if ($result['status'] === $S::OK || $result['status'] === $S::ALREADY_SENT) {
            $this->success[] = $this->trans('Your declaration has been sent. TWIZA checks the proof and records the maker on the offer.', [], 'Modules.Twizasolidarity.Shop');

            return;
        }

        if ($result['errors'] !== []) {
            $labels = \Twiza\Solidarity\Domain\Offer\MakerDeclaration::refusalLabels();

            foreach ($result['errors'] as $code) {
                $this->errors[] = $this->module->tShop($labels[$code] ?? 'Choose one of your offers.');
            }

            return;
        }

        $this->errors[] = $this->trans('This could not be sent from your account.', [], 'Modules.Twizasolidarity.Shop');
    }

    /**
     * 2026-10-11 — a badge request: the four common boxes, the badge's own
     * answers (`ts_badge_value[field]`) and files (`ts_badge_file[field]`).
     * Only a file PHP itself received for this request is read. A refused
     * request keeps what was typed, and each box says what it needs.
     */
    private function handleBadgeRequest(string $action, CooperativeContext $context, SspAuditService $audit): void
    {
        $service = new \Twiza\Solidarity\Application\PartnerSpace\PartnerBadgeRequestService(null, $audit);

        if ($action === 'badge_request_withdraw') {
            $service->withdraw($context, (int) Tools::getValue('ts_badge_request'))
                ? $this->success[] = $this->trans('Your request is withdrawn.', [], 'Modules.Twizasolidarity.Shop')
                : $this->errors[] = $this->trans('TWIZA has already decided this request; it can no longer be withdrawn.', [], 'Modules.Twizasolidarity.Shop');

            return;
        }

        $values = Tools::getValue('ts_badge_value');
        $values = is_array($values) ? array_map('strval', $values) : [];
        $uploads = [];
        $tooBig = [];
        $files = $_FILES['ts_badge_file'] ?? null;

        if (is_array($files) && is_array($files['tmp_name'] ?? null)) {
            foreach ($files['tmp_name'] as $idField => $tmp) {
                $error = (int) ($files['error'][$idField] ?? UPLOAD_ERR_NO_FILE);

                if ($error === UPLOAD_ERR_OK && is_uploaded_file((string) $tmp)) {
                    $uploads[(int) $idField] = ['tmp' => (string) $tmp, 'name' => (string) ($files['name'][$idField] ?? '')];
                } elseif ($error === UPLOAD_ERR_INI_SIZE || $error === UPLOAD_ERR_FORM_SIZE) {
                    $tooBig[] = (int) $idField;
                }
            }
        }

        $common = [
            'reference' => (string) Tools::getValue('ts_badge_reference'),
            'issuer' => (string) Tools::getValue('ts_badge_issuer'),
            'expires_on' => (string) Tools::getValue('ts_badge_expires_on'),
            'note' => (string) Tools::getValue('ts_badge_note'),
        ];
        $this->badgePosted = ['common' => $common, 'values' => $values];

        $result = $service->submit($context, (int) $this->context->language->id, (int) Tools::getValue('badge'), $common, $values, $uploads);
        $S = \Twiza\Solidarity\Application\PartnerSpace\PartnerBadgeRequestService::class;

        if ($result['status'] === $S::OK) {
            $this->badgePosted = [];
            $this->success[] = $this->trans('Your request has been sent to TWIZA. Its decision appears here.', [], 'Modules.Twizasolidarity.Shop');

            return;
        }

        /* A file the server refused before PHP saw it is a file too large. */
        foreach ($tooBig as $idField) {
            $result['errors'][] = ['code' => 'file_size', 'field' => $idField, 'box' => ''];
        }

        if ($result['errors'] !== []) {
            $labels = class_exists('\\Twiza\\Badges\\Application\\BadgeRequestService') ? \Twiza\Badges\Application\BadgeRequestService::formRefusalLabels() : [];

            foreach ($result['errors'] as $error) {
                $key = $error['field'] > 0 ? 'field:' . $error['field'] : 'box:' . $error['box'];
                $this->badgeErrors[$key] = $this->module->tShop($labels[$error['code']] ?? 'This box is required.');
            }

            $this->errors[] = $this->trans('Some boxes need your attention. Your answers are kept below.', [], 'Modules.Twizasolidarity.Shop');

            return;
        }

        $reasons = class_exists('\\Twiza\\Badges\\Application\\BadgeRequestService') ? \Twiza\Badges\Application\BadgeRequestService::refusalLabels() : [];
        $this->errors[] = isset($reasons[$result['status']])
            ? $this->module->tShop($reasons[$result['status']])
            : $this->trans('This could not be sent from your account.', [], 'Modules.Twizasolidarity.Shop');
    }

    /**
     * The badges section, put into words: request states, the chosen badge's
     * form (`?badge=`), each badge's « ask » link, and a refused request's
     * answers and messages handed back.
     *
     * @param array<string, mixed> $loaded what the read model built (no badge chosen)
     *
     * @return array<string, mixed>
     */
    private function badgeRequestView(CooperativeContext $context, array $loaded): array
    {
        $chosen = (int) Tools::getValue('badge');
        $view = $chosen > 0 && !empty($loaded['available'])
            ? (new \Twiza\Solidarity\Application\PartnerSpace\PartnerBadgeRequestService())->view($context, (int) $this->context->language->id, $chosen)
            : $loaded;
        $states = class_exists('\\Twiza\\Badges\\Domain\\BadgeRequestStatus') ? \Twiza\Badges\Domain\BadgeRequestStatus::labels() : [];

        foreach ($view['requests'] as $i => $r) {
            $view['requests'][$i]['status_label'] = $this->module->tShop($states[(string) $r['status']] ?? 'Waiting for TWIZA');
            $view['requests'][$i]['sent_on'] = substr((string) $r['created_at'], 0, 10);
            $view['requests'][$i]['decided_on'] = substr((string) ($r['decided_at'] ?? ''), 0, 10);
        }

        foreach ($view['requestable'] as $i => $b) {
            $view['requestable'][$i]['ask_url'] = $this->context->link->getModuleLink('twizasolidarity', 'cooperativespace',
                ['section' => SpaceSection::BADGES, 'badge' => (int) $b['id_ts_badge']], true) . '#ts-badge-form';
        }

        $view['posted'] = $this->badgePosted + ['common' => [], 'values' => []];
        $view['errors'] = $this->badgeErrors;
        $view['list_url'] = $this->sectionUrl(SpaceSection::BADGES);
        $view['today'] = date('Y-m-d');

        return $view;
    }

    private function handlePointReport(string $action, CooperativeContext $context, SspAuditService $audit): void
    {
        $service = new \Twiza\Solidarity\Application\SalesPoint\PointReportService(null, null, null, $audit);
        $S = \Twiza\Solidarity\Application\SalesPoint\PointReportService::class;
        $quantities = Tools::getValue('ts_qty');
        $quantities = is_array($quantities) ? $quantities : [];
        $args = [$context, (int) Tools::getValue('ts_point'), $quantities, (string) Tools::getValue('ts_point_note'), (string) Tools::getValue('ts_thread_key')];
        /* ADR-322 — the week of opening hours, posted as « ts_hours[weekday][opens|closes|closed] ». */
        $hours = Tools::getValue('ts_hours');
        $result = $action === 'point_hours'
            ? $service->requestHours($context, (int) Tools::getValue('ts_point'), is_array($hours) ? $hours : [], (string) Tools::getValue('ts_point_note'), (string) Tools::getValue('ts_thread_key'))
            : ($action === 'point_count' ? $service->recordCount(...$args) : $service->requestRestock(...$args));

        if ($result['status'] === $S::OK || $result['status'] === $S::ALREADY_SENT) {
            $this->success[] = $action === 'point_count'
                ? $this->trans('Your count has been sent to TWIZA. The difference with the ledger appears below.', [], 'Modules.Twizasolidarity.Shop')
                : ($action === 'point_hours'
                    ? $this->trans('Your opening hours have been sent to TWIZA. They apply once TWIZA agrees.', [], 'Modules.Twizasolidarity.Shop')
                    : $this->trans('Your restock request has been sent to TWIZA. Its answer will appear here.', [], 'Modules.Twizasolidarity.Shop'));

            return;
        }

        if ($result['errors'] !== []) {
            $labels = \Twiza\Solidarity\Domain\SalesPoint\PointReportRules::refusalLabels();

            foreach ($result['errors'] as $code) {
                $this->errors[] = $this->module->tShop($labels[$code] ?? 'Enter at least one quantity.');
            }

            return;
        }

        $this->errors[] = $result['status'] === $S::REFUSED_WAITING
            ? $this->trans('A proposal is already waiting for TWIZA for this point.', [], 'Modules.Twizasolidarity.Shop')
            : $this->trans('This could not be sent from your account.', [], 'Modules.Twizasolidarity.Shop');
    }

    private function handleSupplyResponse(CooperativeContext $context, SspAuditService $audit): void
    {
        $S = \Twiza\Solidarity\Application\Assignment\SupplyResponseService::class;
        $result = (new \Twiza\Solidarity\Application\Assignment\SupplyResponseService(null, null, null, null, $audit))->respond(
            $context,
            (string) Tools::getValue('ts_supply_ref'),
            (string) Tools::getValue('ts_supply_response'),
            (string) Tools::getValue('ts_supply_ready_by'),
            (string) Tools::getValue('ts_supply_reason'),
            (string) Tools::getValue('ts_supply_note'),
            (string) Tools::getValue('ts_thread_key')
        );

        if ($result['status'] === $S::OK || $result['status'] === $S::ALREADY_SENT) {
            $this->success[] = $this->trans('Your answer has been recorded. TWIZA applies it to the request.', [], 'Modules.Twizasolidarity.Shop');

            return;
        }

        if ($result['errors'] !== []) {
            $labels = \Twiza\Solidarity\Domain\Assignment\SupplyResponse::refusalLabels();

            foreach ($result['errors'] as $code) {
                $this->errors[] = $this->module->tShop($labels[$code] ?? 'Choose your answer.');
            }

            return;
        }

        $this->errors[] = $result['status'] === $S::REFUSED_NOT_OPEN
            ? $this->trans('TWIZA has already recorded an answer on this request. Write to TWIZA if something has changed.', [], 'Modules.Twizasolidarity.Shop')
            : $this->trans('This answer could not be recorded from your account.', [], 'Modules.Twizasolidarity.Shop');
    }

    private function handleReferralAction(string $action, CooperativeContext $context, SspAuditService $audit): void
    {
        $service = new \Twiza\Solidarity\Application\Referral\PartnerReferralService(null, null, null, $audit);
        $S = \Twiza\Solidarity\Application\Referral\PartnerReferralService::class;

        if ($action === 'referral_withdraw') {
            $result = $service->withdraw($context, (int) Tools::getValue('ts_referral_id'));

            $result['status'] === $S::OK
                ? $this->success[] = $this->trans('The file has been withdrawn.', [], 'Modules.Twizasolidarity.Shop')
                : $this->errors[] = $this->trans('This file can no longer be withdrawn: TWIZA has already opened it.', [], 'Modules.Twizasolidarity.Shop');

            return;
        }

        $result = $service->submit($context, [
            'producer_name' => (string) Tools::getValue('ts_ref_name'),
            'producer_kind' => (string) Tools::getValue('ts_ref_kind'),
            'craft' => (string) Tools::getValue('ts_ref_craft'),
            'locality' => (string) Tools::getValue('ts_ref_locality'),
            'phone' => (string) Tools::getValue('ts_ref_phone'),
            'contact_name' => (string) Tools::getValue('ts_ref_contact'),
            'note' => (string) Tools::getValue('ts_ref_note'),
            'consent' => Tools::getValue('ts_ref_consent') === '1',
            'no_promise' => Tools::getValue('ts_ref_no_promise') === '1',
        ], (string) Tools::getValue('ts_thread_key'));

        if ($result['status'] === $S::OK || $result['status'] === $S::ALREADY_SENT) {
            $this->success[] = $this->trans('The file has been sent to TWIZA. Its answer will appear here.', [], 'Modules.Twizasolidarity.Shop');

            return;
        }

        if ($result['errors'] !== []) {
            $labels = \Twiza\Solidarity\Domain\Referral\ReferralRules::refusalLabels();

            foreach ($result['errors'] as $code) {
                $this->errors[] = $this->module->tShop($labels[$code] ?? 'This file is incomplete.');
            }

            /* What was typed comes back: a refused file is not a lost file. */
            $this->referralDraft = [
                'name' => (string) Tools::getValue('ts_ref_name'), 'kind' => (string) Tools::getValue('ts_ref_kind'),
                'craft' => (string) Tools::getValue('ts_ref_craft'), 'locality' => (string) Tools::getValue('ts_ref_locality'),
                'phone' => (string) Tools::getValue('ts_ref_phone'), 'contact' => (string) Tools::getValue('ts_ref_contact'),
                'note' => (string) Tools::getValue('ts_ref_note'),
            ];

            return;
        }

        $this->errors[] = $result['status'] === $S::REFUSED_OPEN_ALREADY
            ? $this->trans('You have already sent a file with this phone number, and TWIZA has not answered it yet.', [], 'Modules.Twizasolidarity.Shop')
            : $this->trans('This file could not be sent from your account.', [], 'Modules.Twizasolidarity.Shop');
    }

    /** A refusal in a sentence the partner can act on — and nothing about anybody else. */
    private function threadRefusalMessage(string $reason): string
    {
        $S = \Twiza\Solidarity\Application\Messaging\PartnerMessagingService::class;
        $M = \Twiza\Solidarity\Domain\Messaging\MessageRules::class;

        switch ($reason) {
            case $M::REFUSED_SUBJECT:
                return $this->trans('Write a subject of 3 to 160 characters.', [], 'Modules.Twizasolidarity.Shop');
            case $M::REFUSED_BODY:
                return $this->trans('Write a message of 2 to 4000 characters.', [], 'Modules.Twizasolidarity.Shop');
            case $S::REFUSED_REPORT_TYPE:
                return $this->trans('Choose what kind of problem this is.', [], 'Modules.Twizasolidarity.Shop');
            case $S::REFUSED_CLOSED:
                return $this->trans('This conversation is closed. Start a new one if you need to.', [], 'Modules.Twizasolidarity.Shop');
            case $S::REFUSED_KEY:
                return $this->trans('This form has expired. Please open the page again and retry.', [], 'Modules.Twizasolidarity.Shop');
            default:
                /* not found, not yours, not permitted, a related item that is
                   not yours: one sentence, so the form cannot be used to probe. */
                return $this->trans('That message could not be sent from your account.', [], 'Modules.Twizasolidarity.Shop');
        }
    }

    /** Streams a document this person may read, or answers 404 — alike for « not yours » and « none ». */
    private function sendDocument(CooperativeContext $context, int $idDocument, SspAuditService $audit): void
    {
        $file = (new \Twiza\Solidarity\Application\PartnerSpace\PartnerDocumentService(null, null, $audit))
            ->download($context, $idDocument);

        if (!$file['ok']) {
            header('HTTP/1.1 404 Not Found');
            exit;
        }

        while (ob_get_level() > 0) {
            ob_end_clean();
        }

        $name = str_replace(['"', "\r", "\n"], '', $file['name']);
        header('Content-Type: ' . $file['mime']);
        header('Content-Length: ' . (string) filesize($file['path']));
        /* Always an attachment: a browser must never render a partner file
           in TWIZA's origin. */
        header('Content-Disposition: attachment; filename="' . $name . '"; filename*=UTF-8\'\'' . rawurlencode($name));
        header('X-Content-Type-Options: nosniff');
        header('Cache-Control: private, no-store');
        readfile($file['path']);
        exit;
    }

    private function handleDispatchAction(string $action, SspAuditService $audit): void
    {
        if ($action !== 'dispatch_create') {
            return;
        }

        $context = (new CooperativeContextService(null, $audit))->resolve();

        /* The idempotency key comes from the FORM, minted once when the page
           rendered. A key generated here would be new on every retry, which
           is exactly how a double submit becomes two dispatches (§13). */
        $result = (new CooperativeDispatchService(null, null, null, null, $audit))->declare(
            $context,
            (int) Tools::getValue('ts_dispatch_offer_id'),
            (int) Tools::getValue('ts_dispatch_point_id'),
            (int) Tools::getValue('ts_dispatch_quantity'),
            (string) Tools::getValue('ts_dispatch_key')
        );

        if ($result['status'] === CooperativeDispatchService::OK) {
            $this->success[] = $this->trans(
                'Your dispatch has been declared. TWIZA will confirm what it receives.',
                [], 'Modules.Twizasolidarity.Shop');

            return;
        }

        if ($result['status'] === CooperativeDispatchService::ALREADY_DECLARED) {
            /* A refresh or a double click. Say so plainly rather than
               pretending a second dispatch was created. */
            $this->success[] = $this->trans(
                'This dispatch was already declared.',
                [], 'Modules.Twizasolidarity.Shop');

            return;
        }

        $this->errors[] = $this->dispatchRefusalMessage((string) $result['reason']);
    }

    /**
     * A refusal the cooperative can act on, without confirming anything about
     * anybody else.
     *
     * Every tenant failure collapses to one message. "That offer is not
     * yours" and "no such offer" must read alike, or the form becomes a way
     * to enumerate other cooperatives' offers (§15).
     */
    private function dispatchRefusalMessage(string $reason): string
    {
        switch ($reason) {
            case CooperativeDispatchPolicy::REFUSED_NO_CAPABILITY:
                return $this->trans(
                    'Your cooperative is not enabled to declare dispatches. Contact TWIZA.',
                    [], 'Modules.Twizasolidarity.Shop');
            case CooperativeDispatchPolicy::REFUSED_QUANTITY:
                return $this->trans('Enter a quantity of at least one unit.',
                    [], 'Modules.Twizasolidarity.Shop');
            case CooperativeDispatchPolicy::REFUSED_NO_DESTINATION:
            case CooperativeDispatchPolicy::REFUSED_DESTINATION_UNUSABLE:
                return $this->trans('Choose a TWIZA destination that can receive stock.',
                    [], 'Modules.Twizasolidarity.Shop');
            default:
                /* NOT_OWN_OFFER, OFFER_UNUSABLE and NO_TENANT all land here. */
                return $this->trans('That product cannot be dispatched from your account.',
                    [], 'Modules.Twizasolidarity.Shop');
        }
    }
    private function postedProposal(): array
    {
        $fields = [];

        foreach (\Twiza\Solidarity\Domain\Proposal\ProductProposalValidator::editableFields() as $field) {
            /* Absent and empty stay distinct all the way down: an unstated
               capacity is not a capacity of zero. */
            $raw = Tools::getValue('ts_' . $field, null);
            $fields[$field] = ($raw === null || $raw === false || $raw === '') ? null : $raw;
        }

        /* The currency is not a cooperative choice. It is stated here so the
           validator sees a complete payload and so the form never carries it. */
        $fields['currency_iso'] = \Twiza\Solidarity\Domain\Offer\OfferValidator::CURRENCY;

        return $fields;
    }

    private function proposalRefusalMessage(string $reason): string
    {
        $service = CooperativeProductProposalService::class;
        $policy = \Twiza\Solidarity\Domain\Access\CooperativeAccessPolicy::class;

        $messages = [
            $policy::REFUSED_ACTION_NOT_PERMITTED => $this->trans(
                'Your role cannot do this. Only the cooperative\'s owner may send a proposal to TWIZA or withdraw it.',
                [], 'Modules.Twizasolidarity.Shop'),
            $service::REFUSED_NOT_FOUND => $this->trans(
                'That proposal was not found.', [], 'Modules.Twizasolidarity.Shop'),
            $service::REFUSED_NOT_EDITABLE => $this->trans(
                'This proposal can no longer be edited.', [], 'Modules.Twizasolidarity.Shop'),
            $service::REFUSED_OPEN_EXISTS => $this->trans(
                'You already have an open proposal with this name. Edit or withdraw it before starting another.',
                [], 'Modules.Twizasolidarity.Shop'),
            $service::REFUSED_RACE_LOST => $this->trans(
                'This proposal changed while you were working on it. Please open the page again.',
                [], 'Modules.Twizasolidarity.Shop'),
            $service::REFUSED_TRANSITION => $this->trans(
                'That is not something this proposal can do right now.',
                [], 'Modules.Twizasolidarity.Shop'),
        ];

        return $messages[$reason] ?? $this->trans(
            'That request was refused.', [], 'Modules.Twizasolidarity.Shop');
    }

    /**
     * The eight proposable terms, read by name.
     *
     * Nothing else is read, so nothing else can be posted. `status`,
     * `active`, `eligibility_status`, the product, the cooperative, the
     * currency and the sale price are not in this list and there is no branch
     * that adds them — the first of three narrowings, before the validator's
     * and the repository's (ADR-215).
     *
     * @return array<string, mixed>
     */
    private function postedTerms(): array
    {
        $terms = [];

        foreach (\Twiza\Solidarity\Domain\Offer\OfferRevisionValidator::revisableFields() as $field) {
            /* Absent and empty are kept distinct all the way down: an empty
               maximum quantity means "no ceiling", not zero (D12). */
            $raw = Tools::getValue('ts_' . $field, null);
            $terms[$field] = ($raw === null || $raw === false || $raw === '') ? null : $raw;
        }

        return $terms;
    }

    /** A refusal reason, in a sentence the cooperative can act on. */
    private function refusalMessage(string $reason): string
    {
        $service = CooperativeOfferRevisionService::class;
        $policy = \Twiza\Solidarity\Domain\Access\CooperativeAccessPolicy::class;

        $messages = [
            $policy::REFUSED_ACTION_NOT_PERMITTED => $this->trans(
                'Your role cannot do this. Only the cooperative\'s owner may submit or withdraw a proposal.',
                [], 'Modules.Twizasolidarity.Shop'),
            $policy::REFUSED_NO_CONTEXT => $this->trans(
                'This account cannot open the cooperative area.', [], 'Modules.Twizasolidarity.Shop'),
            $service::REFUSED_OFFER_NOT_FOUND => $this->trans(
                'That offer was not found.', [], 'Modules.Twizasolidarity.Shop'),
            $service::REFUSED_REVISION_NOT_FOUND => $this->trans(
                'That proposal was not found.', [], 'Modules.Twizasolidarity.Shop'),
            $service::REFUSED_OFFER_NOT_APPROVED => $this->trans(
                'Only an approved offer has terms to propose changes to.',
                [], 'Modules.Twizasolidarity.Shop'),
            $service::REFUSED_PENDING_EXISTS => $this->trans(
                'This offer already has a proposal waiting. Edit or withdraw it before starting another.',
                [], 'Modules.Twizasolidarity.Shop'),
            $service::REFUSED_NOT_EDITABLE => $this->trans(
                'This proposal can no longer be edited.', [], 'Modules.Twizasolidarity.Shop'),
            $service::REFUSED_RACE_LOST => $this->trans(
                'This proposal changed while you were working on it. Please open the page again.',
                [], 'Modules.Twizasolidarity.Shop'),
            $service::REFUSED_TRANSITION => $this->trans(
                'That is not something this proposal can do right now.',
                [], 'Modules.Twizasolidarity.Shop'),
        ];

        return $messages[$reason] ?? $this->trans(
            'That request was refused.', [], 'Modules.Twizasolidarity.Shop');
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

        /* ADR-301 — a document is a response, not a page. The service asks
           who is asking before a byte leaves; nothing here trusts the id. */
        if (Tools::getValue('section') === SpaceSection::DOCUMENTS && (int) Tools::getValue('download') > 0) {
            $this->sendDocument($context, (int) Tools::getValue('download'), $audit);
        }

        $dispatches = new CooperativeDispatchService(null, null, null, null, $audit);

        /* ── WHERE THE VISITOR IS ─────────────────────────────────────────
           Both come out of the query string, and neither is trusted for one
           step. `normalise()` sends anything unroutable — unknown, misspelt,
           or declared-but-closed — to the overview rather than to an error,
           because a mistyped URL is not an incident and an error page that
           says « no such section » confirms which sections exist.

           The page number is clamped against the real total inside the read
           model, which is the only place that knows it. */
        $section = SpaceSection::normalise((string) Tools::getValue('section'));
        $page = max(1, (int) Tools::getValue('page'));

        /* A candidate thread id; the service re-scopes it by the partner. A
           conversation just opened by this request is shown straight away. */
        $thread = $this->openedThread > 0 ? $this->openedThread : max(0, (int) Tools::getValue('thread'));
        $news = new \Twiza\Solidarity\Application\Messaging\PartnerNewsService();

        $view = (new CooperativeSpaceReadModel(
            null,
            new CooperativeOfferRevisionService(null, $audit),
            new CooperativeProductProposalService(null, $audit),
            $dispatches,
            new \Twiza\Solidarity\Application\Inventory\CooperativeInventoryView(),
            new \Twiza\Solidarity\Application\Messaging\PartnerMessagingService(null, $audit),
            $news,
            [
                'profile' => new \Twiza\Solidarity\Application\Profile\VendorProfileService(null, null, $audit),
                'declarations' => new \Twiza\Solidarity\Application\PartnerSpace\PartnerDeclarationService(null, null, $audit),
                'documents' => new \Twiza\Solidarity\Application\PartnerSpace\PartnerDocumentService(null, null, $audit),
                'activity' => new \Twiza\Solidarity\Application\PartnerSpace\PartnerActivityService(),
                'money' => new \Twiza\Solidarity\Application\PartnerSpace\PartnerMoneyService(),
            ]
        ))->build($context, (int) $this->context->language->id, $section, $page, $thread,
            max(0, (int) Tools::getValue('statement')));

        /* The read model has the last word on WHERE the visitor is: it knows
           the partner's role, and a section that role does not see became the
           overview there (SpaceSection::normaliseFor). */
        if (!empty($view['section']['key'])) {
            $section = (string) $view['section']['key'];
        }

        /* The role names of the partners a référenceur brought, in the
           visitor's language — the same legacy catalogue the directory's
           eyebrow reads them from (translations/ar.php). */
        foreach ($view['referrals']['rows'] ?? [] as $i => $ref) {
            $view['referrals']['rows'][$i]['kind_label'] =
                $this->module->l((string) $ref['kind_label'], 'cooperativedirectoryservice');
        }

        /* 2026-10-11 — the badges section: the chosen badge's form, words for
           every state and kind of box, and where each badge's form lives. */
        if ($section === SpaceSection::BADGES) {
            $view['badge_requests'] = $this->badgeRequestView($context, $view['badge_requests']);
        }

        /* 2026-10-11 — the description as the text a partner types, not as
           the HTML the public page prints (PartnerProse). */
        if (!empty($view['profile']['data']) && isset($view['profile']['data']['short_description'])) {
            $view['profile']['data']['short_description'] = \Twiza\Solidarity\Domain\PartnerSpace\PartnerProse::editable(
                (string) $view['profile']['data']['short_description']);
        }

        /* ADR-318 — specialities by name, and declarations in words. */
        if (!empty($view['profile']['specialities']['may_view'])) {
            $names = [];

            foreach ($view['profile']['specialities']['selectable'] as $c) {
                /* a trade with no sub-category is its own speciality: its name once */
                $names[(int) $c['id']] = ($c['parent'] !== '' && $c['parent'] !== $c['name'] ? $c['parent'] . ' › ' : '') . $c['name'];
            }

            $view['profile']['specialities']['held_names'] = array_map(static function (int $id) use ($names): string {
                return $names[$id] ?? ('#' . $id);
            }, $view['profile']['specialities']['held']);
            $spStatus = \Twiza\Solidarity\Domain\Speciality\SpecialityRules::statusLabels();
            $spAction = \Twiza\Solidarity\Domain\Speciality\SpecialityRules::actionLabels();

            foreach ($view['profile']['specialities']['declarations'] as $i => $d) {
                $view['profile']['specialities']['declarations'][$i]['status_label'] = $this->module->tShop($spStatus[(string) $d['status']] ?? 'Withdrawn');
                $view['profile']['specialities']['declarations'][$i]['action_label'] = $this->module->tShop($spAction[(string) $d['action']] ?? 'Add');
                $view['profile']['specialities']['declarations'][$i]['category_label'] = $names[(int) $d['id_category']] ?? (string) $d['category_name'];
            }

            $groups = [];

            foreach ($view['profile']['specialities']['selectable'] as $c) {
                $groups[$c['parent']][] = $c;
            }

            $view['profile']['specialities']['groups'] = $groups;

            foreach ($view['profile']['specialities']['suggested'] as $i => $g) {
                $view['profile']['specialities']['suggested'][$i]['label'] = $names[(int) $g['id']] ?? ('#' . (int) $g['id']);
            }
        }

        /* ADR-322 — weekday names, and the latest hours proposal in words. */
        $view['place']['weekdays'] = [];

        foreach (\Twiza\Solidarity\Domain\SalesPoint\OpeningHours::labels() as $day => $label) {
            $view['place']['weekdays'][(int) $day] = $this->module->tShop($label);
        }

        foreach ($view['place']['points'] ?? [] as $i => $pt) {
            if (!empty($pt['hours_request'])) {
                $view['place']['points'][$i]['hours_request']['status_label'] = $this->module->tShop(
                    \Twiza\Solidarity\Domain\SalesPoint\PointReportRules::hoursLabels()[(string) $pt['hours_request']['status']] ?? 'Sent to TWIZA');
            }
        }

        /* ADR-315 — the link, the catalogue to share with it, and the orders as numbers.
           A search is the controller's to read: the read model reads no request. */
        $sellSearch = trim((string) Tools::getValue('q', ''));

        if ($section === SpaceSection::SELLING && $sellSearch !== '' && !empty($view['selling']['loaded'])) {
            $view['selling'] = (new \Twiza\Solidarity\Application\SellerLink\SellerLinkService())
                ->view($context, (int) $this->context->language->id, $sellSearch) + ['loaded' => true];
        }

        if (!empty($view['selling']['link'])) {
            $code = (string) $view['selling']['link']['code'];
            $view['selling']['home_url'] = \Twiza\Solidarity\Domain\SellerLink\SellerLinkRules::link($this->context->link->getPageLink('index', true), $code);

            foreach ($view['selling']['kit'] ?? [] as $i => $p) {
                $view['selling']['kit'][$i]['share_url'] = \Twiza\Solidarity\Domain\SellerLink\SellerLinkRules::link((string) $p['url'], $code);
            }
        }

        foreach ($view['selling']['orders'] ?? [] as $i => $o) {
            $view['selling']['orders'][$i]['value_text'] = $this->money((float) $o['value']);
            $view['selling']['orders'][$i]['commission_text'] = (float) $o['commission'] == 0.0 ? '' : $this->money((float) $o['commission']);
        }

        if (!empty($view['selling']['totals'])) {
            $view['selling']['totals']['value_text'] = $this->money((float) $view['selling']['totals']['value']);
            $view['selling']['totals']['commission_text'] = $this->money((float) $view['selling']['totals']['commission']);
        }

        /* ADR-314 — the workshop and the floors, in words and in dirhams. */
        $wsWords = \Twiza\Solidarity\Domain\ProductionUnit\ProductionUnitRules::workshopStatusLabels();
        $flWords = \Twiza\Solidarity\Domain\ProductionUnit\ProductionUnitRules::floorStatusLabels();
        $prWords = \Twiza\Solidarity\Domain\ProductionUnit\ProductionUnitRules::premisesLabels();
        $view['workshop']['premises'] = [];

        foreach ($prWords as $value => $label) {
            $view['workshop']['premises'][$value] = $this->module->tShop($label);
        }

        foreach ($view['workshop']['workshops'] ?? [] as $i => $w) {
            $view['workshop']['workshops'][$i]['status_label'] = $this->module->tShop($wsWords[(string) $w['status']] ?? 'Withdrawn');
            $view['workshop']['workshops'][$i]['premises_label'] = $view['workshop']['premises'][(string) $w['premises']] ?? '';
        }

        if (!empty($view['workshop']['verified'])) {
            $view['workshop']['verified']['premises_label'] = $view['workshop']['premises'][(string) $view['workshop']['verified']['premises']] ?? '';
        }

        $view['workshop']['waiting'] = false;

        foreach ($view['workshop']['workshops'] ?? [] as $w) {
            $view['workshop']['waiting'] = $view['workshop']['waiting'] || (string) $w['status'] === 'submitted';
        }

        foreach ($view['workshop']['floors'] ?? [] as $i => $f) {
            $view['workshop']['floors'][$i]['price_text'] = $this->money((float) $f['purchase_price']);
            $view['workshop']['floors'][$i]['floor_text'] = $f['minimum_accepted_price'] === null ? '' : $this->money((float) $f['minimum_accepted_price']);
            $view['workshop']['floors'][$i]['declared_text'] = $f['declared_floor'] === null ? '' : $this->money((float) $f['declared_floor']);
            $view['workshop']['floors'][$i]['status_label'] = (string) $f['declaration_status'] === '' ? '' : $this->module->tShop($flWords[(string) $f['declaration_status']] ?? 'Sent to TWIZA');
        }

        /* ADR-312 — advances in words and in dirhams; what may be asked against. */
        $advanceWords = \Twiza\Solidarity\Domain\Advance\AdvanceRules::statusLabels();
        $purposeWords = \Twiza\Solidarity\Domain\Advance\AdvanceRules::purposeLabels();

        foreach ($view['advances']['rows'] ?? [] as $i => $a) {
            $view['advances']['rows'][$i]['status_label'] = $this->module->tShop($advanceWords[(string) $a['status']] ?? 'Sent to TWIZA');
            $view['advances']['rows'][$i]['purpose_label'] = $this->module->tShop($purposeWords[(string) $a['purpose']] ?? 'A custom order');
            $view['advances']['rows'][$i]['asked_text'] = $this->money((float) $a['amount_requested']);
            $view['advances']['rows'][$i]['granted_text'] = $a['amount_approved'] === null ? '' : $this->money((float) $a['amount_approved']);
            /* Code and product apart: the template isolates the code, or an Arabic line prints it backwards. */
            $view['advances']['rows'][$i]['against_code'] = (string) $a['basis_type'] === 'call_answer' ? (string) $a['call_code'] : 'ASG-' . (int) $a['basis_id'];
        }

        foreach ($view['advances']['bases'] ?? [] as $key => $b) {
            $view['advances']['bases'][$key]['text'] = $b['code'] . ' · ' . $b['label'] . ' · ' . (int) $b['quantity']
                . ($b['value'] === null ? '' : ' · ' . $this->money((float) $b['value']));
        }

        $view['advances']['to_deduct_text'] = (float) ($view['advances']['to_deduct'] ?? 0) > 0 ? $this->money((float) $view['advances']['to_deduct']) : '';
        $view['advances']['purposes'] = [];

        foreach ($purposeWords as $value => $label) {
            $view['advances']['purposes'][$value] = $this->module->tShop($label);
        }

        /* ADR-310 — calls and answers in words, and the facilities to send to. */
        $callWords = \Twiza\Solidarity\Domain\SupplyCall\SupplyCallRules::callLabels();
        $answerWords = \Twiza\Solidarity\Domain\SupplyCall\SupplyCallRules::answerLabels();

        foreach ($view['calls']['rows'] ?? [] as $i => $c) {
            $view['calls']['rows'][$i]['status_label'] = $this->module->tShop($callWords[(string) $c['status']] ?? 'Closed');
            $view['calls']['rows'][$i]['answer_label'] = (string) $c['answer_status'] === '' ? '' : $this->module->tShop($answerWords[(string) $c['answer_status']] ?? 'Sent to TWIZA');
            $view['calls']['rows'][$i]['price_text'] = $c['purchase_price'] === null ? '' : $this->money((float) $c['purchase_price']);
            $view['calls']['rows'][$i]['may_answer'] = $view['calls']['may_answer'] && (string) $c['status'] === 'open'
                && (string) $c['closes_on'] >= date('Y-m-d') && !in_array((string) $c['answer_status'], ['submitted', 'accepted', 'declined'], true);
            $view['calls']['rows'][$i]['may_withdraw'] = $view['calls']['may_answer'] && (string) $c['answer_status'] === 'submitted' && (string) $c['status'] === 'open';
        }

        $view['calls']['points'] = $section === SpaceSection::CALLS
            ? (new \Twiza\Solidarity\Application\Shipment\CooperativeDispatchService())->eligibleDestinations() : [];

        /* ADR-309 — makers: how it is made, and the declaration, in words. */
        $typeWords = \Twiza\Solidarity\Domain\Offer\MakerDeclaration::typeLabels();
        $makerStatus = \Twiza\Solidarity\Domain\Offer\MakerDeclaration::statusLabels();

        foreach ($view['offers']['makers'] ?? [] as $i => $m) {
            $view['offers']['makers'][$i]['type_label'] = (string) $m['production_type'] === '' ? '' : $this->module->tShop($typeWords[(string) $m['production_type']] ?? '');
            $view['offers']['makers'][$i]['declaration_label'] = (string) $m['declaration_status'] === '' ? '' : $this->module->tShop($makerStatus[(string) $m['declaration_status']] ?? '');
        }

        $view['offers']['type_options'] = array_map([$this->module, 'tShop'], $typeWords);

        /* ADR-307 — counts and restock requests: status in words. */
        $countWords = \Twiza\Solidarity\Domain\SalesPoint\PointReportRules::countLabels();
        $restockWords = \Twiza\Solidarity\Domain\SalesPoint\PointReportRules::restockLabels();

        foreach ($view['place']['counts'] ?? [] as $i => $c) {
            $view['place']['counts'][$i]['status_label'] = $this->module->tShop($countWords[(string) $c['status']] ?? 'Sent to TWIZA');
        }

        foreach ($view['place']['restocks'] ?? [] as $i => $c) {
            $view['place']['restocks'][$i]['status_label'] = $this->module->tShop($restockWords[(string) $c['status']] ?? 'Sent to TWIZA');
        }

        foreach ($view['place']['points'] ?? [] as $i => $pt) {
            foreach ($pt['statement']['movements'] ?? [] as $j => $m) {
                $view['place']['points'][$i]['statement']['movements'][$j]['amount_text'] = $this->money((float) $m['amount']);
                $view['place']['points'][$i]['statement']['movements'][$j]['commission_text'] = $this->money((float) $m['commission']);
            }

            if (($pt['statement']['total'] ?? null) !== null) {
                $view['place']['points'][$i]['statement']['total_text'] = $this->money((float) $pt['statement']['total']);
                $view['place']['points'][$i]['statement']['commission_text'] = $this->money((float) $pt['statement']['commission']);
            }
        }

        /* ADR-306 — a supply answer in words, never codes. */
        $answerWords = \Twiza\Solidarity\Domain\Assignment\SupplyResponse::responseLabels();
        $reasonWords = \Twiza\Solidarity\Domain\Assignment\SupplyResponse::reasonLabels();

        foreach ($view['orders']['lines'] ?? [] as $i => $line) {
            if (empty($line['answer'])) {
                continue;
            }

            $a = $line['answer'];
            $view['orders']['lines'][$i]['answer']['response_label'] = $this->module->tShop($answerWords[$a['response']] ?? 'Choose your answer.');
            $view['orders']['lines'][$i]['answer']['reason_label'] = $a['reason'] === '' ? '' : $this->module->tShop($reasonWords[$a['reason']] ?? 'Another reason');
            $view['orders']['lines'][$i]['answer']['applied_label'] = $a['applied'] === ''
                ? $this->module->tShop('Waiting for TWIZA to record it')
                : $this->module->tShop($a['applied'] === 'declined' ? 'Recorded by TWIZA: you do not supply it' : 'Recorded by TWIZA: you supply it');
        }

        $view['orders']['answer_options'] = array_map([$this->module, 'tShop'], $answerWords);
        $view['orders']['reason_options'] = array_map([$this->module, 'tShop'], $reasonWords);

        /* What TWIZA found on receipt: decision, finding and severity in words. */
        $decisions = \Twiza\Solidarity\Domain\PartnerSpace\QualityFeedback::decisionLabels();
        $findingWords = \Twiza\Solidarity\Domain\Receiving\FindingCode::labels();
        $severityWords = \Twiza\Solidarity\Domain\Receiving\FindingSeverity::labels();

        foreach ($view['dispatches']['quality'] ?? [] as $d => $dispatch) {
            foreach ($dispatch['lines'] as $l => $line) {
                $decision = (string) ($line['overall_decision'] ?? '');
                $view['dispatches']['quality'][$d]['lines'][$l]['decision_label'] = $decision === '' ? '' : $this->module->tShop($decisions[$decision] ?? 'Checked');

                foreach ($line['findings'] as $f => $finding) {
                    $view['dispatches']['quality'][$d]['lines'][$l]['findings'][$f]['code_label'] = $this->module->tShop($findingWords[(string) $finding['finding_code']] ?? 'Other');
                    $view['dispatches']['quality'][$d]['lines'][$l]['findings'][$f]['severity_label'] = $this->module->tShop($severityWords[(string) $finding['severity']] ?? '');
                }
            }
        }

        /* ADR-305 / ADR-308 — the files sent, for a référenceur's referrals and an
           agrégateur's network alike: status and kind in words, never codes. */
        foreach (['referrals', 'network'] as $refSection) {
            $refStatus = \Twiza\Solidarity\Domain\Referral\ReferralStatus::labels();

            foreach ($view[$refSection]['files'] ?? [] as $i => $file) {
                $view[$refSection]['files'][$i]['status_label'] = $this->module->tShop($refStatus[(string) $file['status']] ?? 'Sent to TWIZA');
                $view[$refSection]['files'][$i]['kind_label'] = $this->module->l(\Twiza\Solidarity\Domain\Cooperative\PartnerKind::label((string) $file['producer_kind']), 'cooperativedirectoryservice');
                $view[$refSection]['files'][$i]['may_withdraw'] = \Twiza\Solidarity\Domain\Referral\ReferralStatus::mayWithdraw((string) $file['status']);
                $view[$refSection]['files'][$i]['is_open'] = \Twiza\Solidarity\Domain\Referral\ReferralStatus::isOpen((string) $file['status']);
            }

            $kindOptions = [];

            foreach ($view[$refSection]['kinds'] ?? [] as $k) {
                $kindOptions[$k] = $this->module->l(\Twiza\Solidarity\Domain\Cooperative\PartnerKind::label($k), 'cooperativedirectoryservice');
            }

            $view[$refSection]['kind_options'] = $kindOptions;
            $view[$refSection]['draft'] = $this->referralDraft;
        }

        foreach ($view['network']['rows'] ?? [] as $i => $row) {
            $view['network']['rows'][$i]['kind_label'] = $this->module->l((string) $row['kind_label'], 'cooperativedirectoryservice');
            $view['network']['rows'][$i]['verification_label'] = $this->module->tShop(
                ['verified' => 'verified', 'pending' => 'pending', 'rejected' => 'rejected', 'expired' => 'expired'][(string) $row['verification_status']] ?? 'not verified');
        }

        /* The news has been READ once it has been shown: the marker moves
           after the view is built, so the items still say « new » on the
           page that shows them, and not on the next. */
        if ($view['granted'] && $section === SpaceSection::NOTICES) {
            $news->markSeen($context);
        }

        $view = $this->withLinks($view);

        if (!$view['granted']) {
            /* The context resolved and the read model still refused — the
               cooperative record is gone or the policy said no. Treat it as a
               refusal rather than rendering an empty shell. */
            $this->renderDenied(CooperativeContext::denied(
                CooperativeContext::DENIED_COOPERATIVE_NOT_ELIGIBLE, $context->idCustomer()));

            return;
        }

        /* Minted ONCE per rendered page and carried in the form. A key
           generated at submit time would be new on every retry, and a
           double click would become two dispatches (§13). */
        $dispatchKey = 'coop-' . $context->idCooperative() . '-' . bin2hex(random_bytes(12));

        $navLinks = $this->navLinks($view['nav']);

        $this->context->smarty->assign([
            'ts_granted' => true,

            /* BADGE-1. The five states a badge can be in, translated once
               here rather than branched on in a template. The KEY is stored
               data and is never translated; only what a person reads is. */
            'ts_badge_states' => $this->translatedStates(),


            /* ── THE CSRF TOKEN AND THE FORM TARGET ──────────────────────

               Both were referenced by the SSP revision and proposal forms
               and never assigned, so every write form on this page has been
               posting an EMPTY token — which `isTokenValid()` refuses,
               which is why postProcess() has been answering "This form has
               expired" to every submit. Zero revisions and zero proposals
               exist, which is what that looks like from the database.

               Found while adding the dispatch form, which could not have
               worked either. `Tools::getToken(false)` is the same value
               `isTokenValid()` compares against — not a second
               authentication, and never a tenant identifier. */
            'ts_token' => Tools::getToken(false),
            'ts_action_url' => $this->context->link->getModuleLink(
                'twizasolidarity', 'cooperativespace', [], true),

            'ts_dispatch_key' => $dispatchKey,

            /* ADR-300. Minted once per rendered page, like the dispatch key:
               a double click posts the same key and becomes one message. */
            'ts_thread_key' => sha1(random_bytes(20)),
            /* 2026-10-11 — where a partner asks for a badge. */
            'ts_badges_url' => $this->sectionUrl(SpaceSection::BADGES),
            'ts_messaging' => $this->messagingLabels(),

            /* Two lists that only the dispatch form uses. Built on every load
               before the space had sections, including for a visitor reading
               their offers. */
            'ts_dispatch_offers' => $section === SpaceSection::DISPATCHES
                ? $dispatches->dispatchableOffers($context, (int) $this->context->language->id)
                : [],
            'ts_dispatch_points' => $section === SpaceSection::DISPATCHES
                ? $dispatches->eligibleDestinations()
                : [],
            'ts_view' => $view,
            'ts_section' => $view['section'] + [
                'label' => $this->module->tShop(SpaceSection::labelFor($section)),
                'description' => $this->module->tShop(SpaceSection::descriptionFor($section)),
                'previous_url' => $view['section']['page'] > 1
                    ? $this->sectionUrl($section, $view['section']['page'] - 1) : '',
                'next_url' => $view['section']['page'] < $view['section']['last_page']
                    ? $this->sectionUrl($section, $view['section']['page'] + 1) : '',
            ],
            'ts_nav' => $navLinks,
            'ts_nav_groups' => $this->navGroups($navLinks),
            /* 2026-10-11 — where each section this partner sees lives, for the
               overview's links (a section its role lacks has no key here). */
            'ts_section_urls' => array_column($navLinks, 'url', 'key'),
            'ts_account_url' => $this->context->link->getPageLink('my-account', true),
            'ts_is_rtl' => (bool) $this->context->language->is_rtl,
            /* ADR-301 — where a member changes their own password: PrestaShop's
               page, not a second password system. */
            'ts_identity_url' => $this->context->link->getPageLink('identity', true),
            'ts_agreement_links' => [
                'offers' => $this->sectionUrl(SpaceSection::OFFERS),
                'documents' => $this->sectionUrl(SpaceSection::DOCUMENTS),
            ],
        ]);

        $this->setTemplate('module:twizasolidarity/views/templates/front/cooperativespace.tpl');
    }

    /**
     * ADR-302 — amounts in the visitor's locale, codes in words, and a link to
     * each statement. Formatting only: every figure was computed by the
     * database; nothing here adds or subtracts.
     *
     * @param array<string, mixed> $view
     *
     * @return array<string, mixed>
     */
    /** One amount in the visitor's locale (ADR-307), the same rule as withMoney(). */
    private function money(float $amount, string $currency = 'MAD'): string
    {
        $locale = $this->context->getCurrentLocale();

        return $locale !== null ? $locale->formatPrice($amount, $currency)
            : number_format($amount, 2, '.', ' ') . ' ' . $currency;
    }

    private function withMoney(array $view): array
    {
        $locale = $this->context->getCurrentLocale();
        $format = static function ($amount, string $currency) use ($locale): string {
            $currency = $currency !== '' ? $currency : 'MAD';

            /* No locale (a render outside a web request): the figure plainly,
               rather than a page that dies on a formatter. */
            return $locale !== null ? $locale->formatPrice((float) $amount, $currency)
                : number_format((float) $amount, 2, '.', ' ') . ' ' . $currency;
        };
        $words = function (array $labels): array {
            foreach ($labels as $key => $label) {
                $labels[$key] = $this->module->tShop($label);
            }

            return $labels;
        };
        $statementStates = $words(\Twiza\Solidarity\Domain\Settlement\StatementStatus::labels());
        $paymentStates = $words(\Twiza\Solidarity\Domain\Settlement\PaymentStatus::labels());
        $adjustments = $words(\Twiza\Solidarity\Domain\Settlement\AdjustmentType::labels());
        $events = $words(\Twiza\Solidarity\Domain\Commission\AccrualEvent::labels());
        $rules = $words(\Twiza\Solidarity\Domain\Commission\CommissionRule::labels());
        $methods = $words(\Twiza\Solidarity\Application\Settlement\SettlementPaymentRecordingService::labels());

        if (!empty($view['agreement']['allowed'])) {
            $view['agreement']['model'] = $this->module->tShop((string) $view['agreement']['model']);

            foreach ($view['agreement']['agreements'] as $i => $a) {
                $view['agreement']['agreements'][$i]['rule_label'] = $rules[$a['rule']] ?? '';
                $view['agreement']['agreements'][$i]['terms'] = $a['rate_percent'] !== null
                    ? rtrim(rtrim((string) $a['rate_percent'], '0'), '.') . ' %'
                    : $format($a['fixed_amount'], (string) $a['currency_iso']);
                $view['agreement']['agreements'][$i]['is_current'] = $a['agreement_status'] === 'signed';
            }
        }

        $row = function (array $s) use ($format, $statementStates, $paymentStates): array {
            foreach (['gross_amount', 'commission_amount', 'adjustment_amount', 'net_amount', 'paid_amount', 'remaining_amount'] as $k) {
                $s[$k . '_text'] = $format($s[$k], (string) $s['currency_iso']);
            }

            $s['status_label'] = $statementStates[$s['statement_status']] ?? '';
            $s['payment_label'] = $paymentStates[$s['payment_status']] ?? '';
            $s['url'] = $this->context->link->getModuleLink('twizasolidarity', 'cooperativespace',
                ['section' => SpaceSection::SETTLEMENTS, 'statement' => (int) $s['id']], true);

            return $s;
        };

        foreach ($view['money']['statements'] ?? [] as $i => $s) {
            $view['money']['statements'][$i] = $row($s);
        }

        $view['money']['pending_total_text'] = $format($view['money']['pending_total'] ?? '0', 'MAD');
        $view['money']['list_url'] = $this->sectionUrl(SpaceSection::SETTLEMENTS);

        $accrual = function (array $a) use ($format, $events): array {
            $a['event_label'] = $events[$a['trigger_event']] ?? '';
            $a['amount_text'] = $format($a['amount'], (string) $a['currency_iso']);
            $a['basis_text'] = $format($a['basis_amount'], (string) $a['currency_iso']);
            $a['rate_text'] = $a['rate_percent_snapshot'] !== null
                ? rtrim(rtrim((string) $a['rate_percent_snapshot'], '0'), '.') . ' %' : '';

            return $a;
        };

        foreach ($view['money']['pending'] ?? [] as $i => $a) {
            $view['money']['pending'][$i] = $accrual($a);
        }

        if (is_array($view['money']['current'] ?? null)) {
            $cur = $row($view['money']['current']);

            foreach ($cur['lines'] as $i => $l) {
                $cur['lines'][$i]['unit_text'] = $format($l['unit_purchase_price'], (string) $l['currency_iso']);
                $cur['lines'][$i]['amount_text'] = $format($l['line_amount'], (string) $l['currency_iso']);
            }

            foreach ($cur['adjustments'] as $i => $a) {
                $cur['adjustments'][$i]['type_label'] = $adjustments[$a['adjustment_type']] ?? '';
                $cur['adjustments'][$i]['amount_text'] = $format($a['amount'], (string) $a['currency_iso']);
            }

            foreach ($cur['accruals'] as $i => $a) {
                $cur['accruals'][$i] = $accrual($a);
            }

            foreach ($cur['payments'] as $i => $p) {
                $cur['payments'][$i]['method_label'] = $methods[$p['payment_method']] ?? '';
                $cur['payments'][$i]['amount_text'] = $format($p['amount'], (string) $p['currency_iso']);
            }

            $view['money']['current'] = $cur;
        }

        return $view;
    }

    /**
     * Links for everything the shared sections point at (ADR-300): a thread,
     * a line of the agenda, an item of news. Built here, through the one
     * link builder, so nothing a visitor typed is carried into a link.
     *
     * @param array<string, mixed> $view
     *
     * @return array<string, mixed>
     */
    private function withLinks(array $view): array
    {
        $section = ($view['threads']['kind'] ?? '') === 'report' ? SpaceSection::REPORTS : SpaceSection::MESSAGES;

        /* A status is a code; a partner reads the sentence for it (the
           front templates never print a raw status). */
        $states = \Twiza\Solidarity\Domain\Messaging\ThreadStatus::partnerLabels();

        foreach ($view['threads']['list'] ?? [] as $i => $row) {
            $view['threads']['list'][$i]['url'] = $this->sectionUrl($section, 1, (int) $row['id_ts_partner_thread']);
            $view['threads']['list'][$i]['status_label'] = $this->module->tShop($states[$row['status']] ?? '');
        }

        if (is_array($view['threads']['current'] ?? null)) {
            $view['threads']['current']['status_label'] = $this->module->tShop(
                $states[$view['threads']['current']['status']] ?? '');
        }

        $view['threads']['list_url'] = $this->sectionUrl($section);

        foreach (['yours', 'twiza'] as $side) {
            foreach ($view['agenda'][$side] ?? [] as $i => $line) {
                $view['agenda'][$side][$i]['url'] = $this->sectionUrl((string) $line['section']);
            }
        }

        foreach ($view['news']['items'] ?? [] as $i => $item) {
            $view['news']['items'][$i]['url'] = $this->sectionUrl((string) $item['section'], 1, (int) $item['thread']);
        }

        /* The overview shows the five newest; the news section, all. */
        $view['news']['latest'] = array_slice($view['news']['items'] ?? [], 0, 5);
        foreach ($view['activity']['rows'] ?? [] as $i => $row) {
            $view['activity']['rows'][$i]['label'] = $this->module->tShop((string) $row['label']);
        }

        foreach ($view['documents']['rows'] ?? [] as $i => $row) {
            $view['documents']['rows'][$i]['url'] = $this->context->link->getModuleLink('twizasolidarity', 'cooperativespace',
                ['section' => SpaceSection::DOCUMENTS, 'download' => (int) $row['id']], true);
        }

        $view = $this->withMoney($view);

        $view['news']['url'] = $this->sectionUrl(SpaceSection::NOTICES);
        $view['news']['messages_url'] = $this->sectionUrl(SpaceSection::MESSAGES);
        $view['news']['reports_url'] = $this->sectionUrl(SpaceSection::REPORTS);

        return $view;
    }

    /** @return array<string, string> the profile fields, as a partner reads them */
    private static function fieldLabels(): array
    {
        return [
            'display_name' => 'Name shown on TWIZA',
            'short_description' => 'Short description',
            'phone' => 'Phone',
            'email' => 'Email',
            'website' => 'Website',
            'address_line1' => 'Address',
            'address_line2' => 'Address (continued)',
            'postal_code' => 'Postal code',
            'legal_name' => 'Legal name',
            'ice' => 'ICE',
            'registration_number' => 'Trade register number',
            'tax_identifier' => 'Tax identifier',
            'id_ts_geo_region' => 'Region',
            'id_ts_geo_province' => 'Province',
            'id_ts_geo_city' => 'City',
            'bank_holder' => 'Account holder',
            'bank_name' => 'Bank',
            'bank_rib' => 'RIB',
        ];
    }

    /**
     * Every word the shared sections print from a code, in the visitor's
     * language — the Shop catalogue, since a partner reads them.
     *
     * @return array<string, array<string, string>>
     */
    private function messagingLabels(): array
    {
        $out = [];
        $sets = [
            'report_types' => \Twiza\Solidarity\Domain\Messaging\ReportType::labels(),
            'agenda' => \Twiza\Solidarity\Application\Messaging\PartnerNewsService::agendaLabels(),
            'agenda_one' => \Twiza\Solidarity\Application\Messaging\PartnerNewsService::agendaSingularLabels(),
            'news' => \Twiza\Solidarity\Application\Messaging\PartnerNewsService::newsLabels(),
            'doc_categories' => \Twiza\Solidarity\Domain\PartnerSpace\PartnerDocumentRules::categoryLabels(),
            'fields' => self::fieldLabels(),
            /* A code is never printed: « purchased » reached a partner's
               page as the word itself (2026-09-30). */
            'supply_modes' => \Twiza\Solidarity\Domain\Offer\SupplyMode::labels(),
            'periods' => ['day' => 'day', 'week' => 'week', 'month' => 'month'],
        ];

        foreach ($sets as $set => $labels) {
            foreach ($labels as $key => $label) {
                $out[$set][$key] = $this->module->tShop($label);
            }
        }

        /* The state words the news repeats, from the catalogues their own
           sections already use. */
        foreach (\Twiza\Solidarity\Domain\Offer\OfferRevisionStatus::labels() as $key => $label) {
            $out['revision_states'][$key] = $this->module->tShop($label);
        }

        foreach (\Twiza\Solidarity\Domain\Proposal\ProductProposalStatus::labels() as $key => $label) {
            $out['proposal_states'][$key] = $this->module->tShop($label);
        }

        return $out;
    }

    /**
     * The badge states an operator reads, put through the SHOP translator.
     *
     * `tShop()` and not `t()`: these are read by a cooperative, and a
     * visitor-facing string resolved against the admin catalogue falls back
     * to English on an Arabic page.
     *
     * @return array<string, string>
     */
    private function translatedStates(): array
    {
        $out = [];

        if (!\Twiza\Solidarity\Infrastructure\Badges\BadgesModule::available()) {
            return $out;
        }

        foreach (\Twiza\Badges\Domain\BadgePublication::labels() as $key => $label) {
            $out[$key] = $this->module->tShop($label);
        }

        return $out;
    }

    /**
     * One section's URL, with its page when it has one.
     *
     * Built through `getModuleLink()` rather than by pasting onto the current
     * URL, so nothing a visitor typed is carried into the link they are
     * offered next — the same reason `init()` builds `authRedirection` that
     * way rather than from the request.
     */
    private function sectionUrl(string $section, int $page = 1, int $thread = 0): string
    {
        $parameters = ['section' => $section];

        if ($page > 1) {
            $parameters['page'] = $page;
        }

        if ($thread > 0) {
            $parameters['thread'] = $thread;
        }

        return $this->context->link->getModuleLink(
            'twizasolidarity', 'cooperativespace', $parameters, true);
    }

    /**
     * The navigation, with its words in the visitor's language.
     *
     * `SpaceSection` holds catalogue SOURCES and no translator: a domain
     * vocabulary that knew how to speak French would be a domain vocabulary
     * with a dependency on the shop. So the translation happens here, at the
     * controller seam, which is where topic 916 established it belongs — the
     * back office learnt the same lesson the hard way, printing English enum
     * labels on an Arabic page for want of one `t()` call.
     *
     * `tShop()`, not `t()`: this is a page a VENDOR reads, so the Shop
     * catalogue is the right one. Resolving it against the Admin catalogue
     * would fall back to English silently.
     *
     * @param array<int, array<string, mixed>> $nav
     *
     * @return array<int, array<string, mixed>>
     */
    private function navLinks(array $nav): array
    {
        $links = [];

        foreach ($nav as $entry) {
            $links[] = [
                'key' => $entry['key'],
                'label' => $this->module->tShop((string) $entry['label']),
                'description' => $this->module->tShop((string) $entry['description']),
                'active' => (bool) $entry['active'],
                'count' => $entry['count'],
                'group' => (string) ($entry['group'] ?? 'account'),
                'url' => $this->sectionUrl((string) $entry['key']),
            ];
        }

        return $links;
    }

    /**
     * 2026-10-11 — the same links in their groups (SpaceSection::GROUPS), in
     * the groups' order, each group named in the visitor's language. A group
     * this partner has no section in is not drawn.
     *
     * @param array<int, array<string, mixed>> $links what navLinks() made
     *
     * @return array<int, array{key: string, label: string, active: bool, links: array<int, array<string, mixed>>}>
     */
    private function navGroups(array $links): array
    {
        $groups = [];

        foreach (SpaceSection::GROUPS as $key => $label) {
            $groups[$key] = ['key' => $key, 'label' => $this->module->tShop($label), 'active' => false, 'links' => []];
        }

        foreach ($links as $link) {
            $key = isset($groups[$link['group']]) ? $link['group'] : 'account';
            $groups[$key]['links'][] = $link;
            $groups[$key]['active'] = $groups[$key]['active'] || $link['active'];
        }

        return array_values(array_filter($groups, static function (array $g): bool {
            return $g['links'] !== [];
        }));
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

        /* Stamped with the file's mtime: the host answers module CSS with a
           week of max-age, so an unstamped URL would keep serving the old
           stylesheet to every partner for seven days after a change. */
        $stamp = @filemtime(_PS_MODULE_DIR_ . 'twizasolidarity/views/css/ssp.css');

        $this->registerStylesheet(
            'twizasolidarity-ssp',
            'modules/twizasolidarity/views/css/ssp.css',
            ['media' => 'all', 'priority' => 200, 'version' => $stamp === false ? null : (string) $stamp]
        );
    }

    /**
     * The breadcrumb, so the page sits inside the customer's account rather
     * than floating on its own.
     *
     * @return array<string, mixed>
     */
    /**
     * The page's own name in the browser tab.
     *
     * It read "Twiza", the shop name, because a module front controller has no
     * row in the `meta` table for PrestaShop to read — the same gap the public
     * directory pages had.
     *
     * The cooperative's own name is deliberately NOT in the title. Getting it
     * would mean resolving the access context a second time, and that
     * resolution writes an audit event: the trail would gain a duplicate entry
     * for every page view, which is a worse fault than a generic tab.
     */
    public function getTemplateVarPage()
    {
        $page = parent::getTemplateVarPage();

        $page['meta']['title'] = $this->trans(
            'Cooperative area', [], 'Modules.Twizasolidarity.Shop');

        return $page;
    }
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
