<?php
/**
 * TWIZA Solidarity — Back Office: cooperative product offers.
 *
 * No SQL lives here. Every query goes through OfferRepository,
 * CooperativeRepository or ProductCatalogue.
 *
 * There is no delete action for an offer. Removal is archiving (ADR-036).
 *
 * @license Proprietary
 */

declare(strict_types=1);

use Twiza\Solidarity\Application\Offer\CooperativeStateCascade;
use Twiza\Solidarity\Domain\Fulfillment\FulfilmentExecutionMode;
use Twiza\Solidarity\Domain\Offer\CapacityPeriod;
use Twiza\Solidarity\Domain\Offer\OfferEligibility;
use Twiza\Solidarity\Application\Offer\ProducerDisclosureGate;
use Twiza\Solidarity\Domain\Offer\OfferStatus;
use Twiza\Solidarity\Domain\Offer\OfferValidator;
use Twiza\Solidarity\Domain\Offer\SupplyMode;
use Twiza\Solidarity\Infrastructure\Catalogue\ProductCatalogue;
use Twiza\Solidarity\Infrastructure\Persistence\CooperativeRepository;
use Twiza\Solidarity\Application\Offer\OfferRevisionReviewService;
use Twiza\Solidarity\Application\Proposal\ProductProposalReviewService;
use Twiza\Solidarity\Domain\Offer\RevisionReviewOutcome;
use Twiza\Solidarity\Infrastructure\Persistence\OfferPromotionRepository;
use Twiza\Solidarity\Infrastructure\Persistence\OfferRepository;
use Twiza\Solidarity\Infrastructure\Badges\BadgesModule;

if (!defined('_PS_VERSION_')) {
    exit;
}

class AdminTsCooperativeOffersController extends ModuleAdminController
{
    /** @var OfferRepository */
    private $repository;

    /** @var CooperativeRepository */
    private $cooperatives;

    /** @var ProductCatalogue */
    private $catalogue;

    /** @var int */
    private $defaultLangId;

    public function __construct()
    {
        $this->bootstrap = true;
        $this->display = 'view';
        $this->lang = false;

        parent::__construct();

        $this->repository = new OfferRepository();
        $this->cooperatives = new CooperativeRepository();
        $this->catalogue = new ProductCatalogue();
        $this->defaultLangId = (int) Configuration::get('PS_LANG_DEFAULT');
    }

    /** How many offers one page of the list holds. */
    private const PAGE_SIZE = 50;

    public function initPageHeaderToolbar()
    {
        /* `display = 'view'` titles the page after the ACTION — the heading
           read "Afficher". The screen names itself instead. */
        $this->page_header_toolbar_title = $this->module->t('Cooperative offers');

        parent::initPageHeaderToolbar();
    }

    public function initContent()
    {
        $this->show_toolbar = true;
        $this->content = $this->renderPage();
        $this->context->smarty->assign('content', $this->content);

        parent::initContent();
    }

    /* ═══════════════════ Back Office search endpoints ═══════════════════ */

    /**
     * Product search for the offer form.
     *
     * ┌──────────────────────────────────────────────────────────────────┐
     * │  BACK OFFICE ONLY. THIS IS NOT AN API.                            │
     * │                                                                   │
     * │  It is an action on `ModuleAdminController`, so PrestaShop has    │
     * │  already required an authenticated employee and a valid admin     │
     * │  token before this method is reached — an anonymous request never │
     * │  arrives here. There is no front controller, and adding one would │
     * │  expose the catalogue to the public internet.                     │
     * │                                                                   │
     * │  It is read-only: GET is correct, and it writes nothing.          │
     * └──────────────────────────────────────────────────────────────────┘
     *
     * Returns no price, no cost, no stock quantity and no supplier — only
     * what is needed to choose a product.
     */
    public function ajaxProcessTsSearchProducts(): void
    {
        if (!$this->viewAccess()) {
            $this->respondJson(['error' => 'forbidden'], 403);

            return;
        }

        $term = (string) Tools::getValue('q', '');
        $page = (int) Tools::getValue('page', 1);
        $idLang = (int) $this->context->language->id;

        $result = $this->catalogue->searchProducts($term, $idLang, $page);

        $this->respondJson([
            'products' => $result['products'],
            'total' => $result['total'],
            'page' => $result['page'],
            'pages' => $result['pages'],
            'limit' => $result['limit'],
            'rejected' => $result['rejected'],
            'min_length' => ProductCatalogue::MIN_SEARCH_LENGTH,
        ]);
    }

    /**
     * Combinations of ONE product, for the offer form.
     *
     * The product id is revalidated here: the response can only ever contain
     * combinations of the product asked for, so a tampered request cannot
     * enumerate another product's combinations — and the offer validator
     * checks ownership again at save time regardless.
     */
    public function ajaxProcessTsProductCombinations(): void
    {
        if (!$this->viewAccess()) {
            $this->respondJson(['error' => 'forbidden'], 403);

            return;
        }

        $idProduct = (int) Tools::getValue('id_product', 0);
        $idLang = (int) $this->context->language->id;

        if ($idProduct <= 0 || !$this->catalogue->productExists($idProduct)) {
            $this->respondJson([
                'id_product' => $idProduct,
                'combinations' => [],
                'product_found' => false,
            ]);

            return;
        }

        $this->respondJson([
            'id_product' => $idProduct,
            'product_found' => true,
            'combinations' => $this->catalogue->combinationsForSelector($idProduct, $idLang),
        ]);
    }

    /**
     * Describe one already-selected product, so the edit form can show a
     * product no search term would surface.
     */
    public function ajaxProcessTsDescribeProduct(): void
    {
        if (!$this->viewAccess()) {
            $this->respondJson(['error' => 'forbidden'], 403);

            return;
        }

        $idProduct = (int) Tools::getValue('id_product', 0);
        $product = $this->catalogue->describeProduct($idProduct, (int) $this->context->language->id);

        $this->respondJson([
            'product_found' => $product !== null,
            'product' => $product,
        ]);
    }

    /**
     * @param array<string, mixed> $payload
     */
    private function respondJson(array $payload, int $status = 200): void
    {
        header('Content-Type: application/json; charset=utf-8');
        header('X-Content-Type-Options: nosniff');
        http_response_code($status);

        echo json_encode($payload, JSON_UNESCAPED_UNICODE);
        exit;
    }

    public function postProcess()
    {
        $writeActions = [
            'submitTsOffer',
            'submitTsOfferStatus',
            'submitTsOfferToggle',
            'submitTsOfferEligibility',

            /* SSP-4. Guarded by exactly the same three gates as every other
               write on this tab: edit permission, POST, and PrestaShop's own
               admin token, which ModuleAdminController has already checked
               before postProcess() is reached. */
            'submitTsRevisionApprove',
            'submitTsRevisionReject',

            /* SSP-5 — the same three gates: edit permission, POST, and the
               admin token ModuleAdminController has already checked. */
            'submitTsProposalBegin',
            'submitTsProposalChanges',
            'submitTsProposalApprove',
            'submitTsProposalReject',
            'submitTsProposalMaterialize',
        ];

        $isWrite = false;
        foreach ($writeActions as $action) {
            if (Tools::isSubmit($action)) {
                $isWrite = true;
                break;
            }
        }

        if ($isWrite) {
            if (!$this->viewAccess() || !$this->access('edit')) {
                $this->errors[] = $this->module->t('You do not have permission to edit this.');

                return parent::postProcess();
            }

            if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
                $this->errors[] = $this->module->t('This action requires a POST request.');

                return parent::postProcess();
            }
        }

        if (Tools::isSubmit('submitTsOffer')) {
            $this->processTsOfferSave();
        } elseif (Tools::isSubmit('submitTsOfferStatus')) {
            $this->processTsOfferStatus();
        } elseif (Tools::isSubmit('submitTsOfferToggle')) {
            $this->processToggle();
        } elseif (Tools::isSubmit('submitTsOfferEligibility')) {
            $this->processEligibility();
        } elseif (Tools::isSubmit('submitTsRevisionApprove')) {
            $this->processRevisionDecision(true);
        } elseif (Tools::isSubmit('submitTsRevisionReject')) {
            $this->processRevisionDecision(false);
        } elseif (Tools::isSubmit('submitTsProposalBegin')) {
            $this->processProposalDecision('begin');
        } elseif (Tools::isSubmit('submitTsProposalChanges')) {
            $this->processProposalDecision('changes');
        } elseif (Tools::isSubmit('submitTsProposalApprove')) {
            $this->processProposalDecision('approve');
        } elseif (Tools::isSubmit('submitTsProposalReject')) {
            $this->processProposalDecision('reject');
        } elseif (Tools::isSubmit('submitTsProposalMaterialize')) {
            $this->processProposalDecision('materialize');
        }

        return parent::postProcess();
    }

    /* ═══════════════════════════ Actions ═══════════════════════════ */

    private function processTsOfferSave(): void
    {
        $id = (int) Tools::getValue('id_ts_cooperative_product_offer');

        $data = [
            'code' => strtoupper(trim((string) Tools::getValue('code'))),
            'id_ts_cooperative' => (int) Tools::getValue('id_ts_cooperative'),
            'id_product' => (int) Tools::getValue('id_product'),
            'id_product_attribute' => (int) Tools::getValue('id_product_attribute'),
            'purchase_price' => Tools::getValue('purchase_price'),
            'minimum_accepted_price' => Tools::getValue('minimum_accepted_price'),
            'currency_iso' => OfferValidator::CURRENCY,
            'minimum_quantity' => (int) Tools::getValue('minimum_quantity'),
            'maximum_quantity' => Tools::getValue('maximum_quantity'),
            'preparation_days_min' => Tools::getValue('preparation_days_min'),
            'preparation_days_max' => Tools::getValue('preparation_days_max'),
            'production_capacity_quantity' => Tools::getValue('production_capacity_quantity'),
            'production_capacity_period' => Tools::getValue('production_capacity_period'),
            'default_supply_mode' => (string) Tools::getValue('default_supply_mode'),
            /* P17-D6.1 — who ships to the customer. A different question from
               the supply mode above, and the one the allocator refuses an
               offer for when it is undeclared. The repository has always
               known how to write it; nothing ever sent it. */
            'fulfilment_execution_mode' => Tools::getValue('fulfilment_execution_mode'),
            'status' => (string) Tools::getValue('status'),
            'eligibility_status' => (string) Tools::getValue('eligibility_status'),
            'active' => (bool) Tools::getValue('active'),
            'notes_internal' => Tools::getValue('notes_internal'),
        ];

        $forbidden = OfferValidator::detectForbiddenFields($data);
        if ($forbidden !== []) {
            $this->errors[] = $this->module->t('Unsupported fields were submitted and rejected.')
                . ' (' . implode(', ', $forbidden) . ')';

            return;
        }

        $errors = OfferValidator::validate($data, $this->buildContext($id, $data));

        if ($errors !== []) {
            foreach ($errors as $error) {
                $this->errors[] = $this->module->t($error);
            }

            return;
        }

        /* F1 — the same gate as the status action, because the form
           writes `status` among sixteen other fields and would otherwise
           be the way around it (ADR-291). */
        $why = (new ProducerDisclosureGate())->refuseOfferStatus(
            (int) $data['id_ts_cooperative'], (string) $data['status'], (int) $id);

        /* ADR-327 §4 — a product carrying a gating badge is approved only for
           a partner holding it, valid. */
        if ($why === '' && (string) $data['status'] === OfferStatus::APPROVED) {
            $why = BadgesModule::supplierRefusal((int) $data['id_product'], (int) $data['id_ts_cooperative']);
        }

        if ($why !== '') {
            $this->errors[] = $this->module->t($why);

            return;
        }

        $employeeId = (int) ($this->context->employee->id ?? 0);
        $reason = trim((string) Tools::getValue('price_change_reason'));

        $saved = $this->repository->save($id, $data, $employeeId, $reason === '' ? null : $reason);

        if ($saved <= 0) {
            $this->errors[] = $this->module->t('The offer could not be saved.');

            return;
        }

        $this->confirmations[] = $this->module->t('Offer saved.');
    }

    private function processTsOfferStatus(): void
    {
        $id = (int) Tools::getValue('id_ts_cooperative_product_offer');
        $status = (string) Tools::getValue('new_status');

        $offer = $this->repository->find($id);

        if ($offer === null) {
            $this->errors[] = $this->module->t('This offer does not exist.');

            return;
        }

        if (!OfferStatus::canTransition((string) $offer['status'], $status)) {
            $this->errors[] = $this->module->t('This status change is not permitted from the current status.');

            return;
        }

        /* F1 — a middleman is not a maker. Approving is the moment the
           shop starts saying things about these goods, so it is the moment
           somebody has to have said who made them (ADR-291). */
        $why = (new ProducerDisclosureGate())->refuseOfferStatus(
            (int) $offer['id_ts_cooperative'], $status, (int) $offer['id_ts_cooperative_product_offer']);

        /* ADR-327 §4 — the same gate on the status action. */
        if ($why === '' && $status === OfferStatus::APPROVED) {
            $why = BadgesModule::supplierRefusal((int) $offer['id_product'], (int) $offer['id_ts_cooperative']);
        }

        if ($why !== '') {
            $this->errors[] = $this->module->t($why);

            return;
        }

        if (!$this->repository->changeStatus($id, $status)) {
            $this->errors[] = $this->module->t('The offer status could not be updated.');

            return;
        }

        $this->confirmations[] = $status === OfferStatus::ARCHIVED
            ? $this->module->t('Offer archived. No data was deleted.')
            : $this->module->t('Offer status updated.');
    }

    private function processEligibility(): void
    {
        $id = (int) Tools::getValue('id_ts_cooperative_product_offer');
        $eligibility = (string) Tools::getValue('new_eligibility');

        if (!OfferEligibility::isValid($eligibility)) {
            $this->errors[] = $this->module->t('Unknown eligibility status.');

            return;
        }

        if (!$this->repository->setEligibility($id, $eligibility)) {
            $this->errors[] = $this->module->t('The eligibility could not be updated.');

            return;
        }

        $this->confirmations[] = $this->module->t('Eligibility updated.');
    }

    private function processToggle(): void
    {
        $id = (int) Tools::getValue('id_ts_cooperative_product_offer');
        $activate = (int) Tools::getValue('activate') === 1;

        $offer = $this->repository->find($id);

        if ($offer === null) {
            $this->errors[] = $this->module->t('This offer does not exist.');

            return;
        }

        if ($activate) {
            /* Re-derive the whole activation rule rather than trusting the two
               columns: the cooperative or the product may have changed since
               the offer was approved. */
            $blockers = OfferValidator::activationBlockers($offer, $this->buildContext($id, $offer));

            if ($blockers !== []) {
                foreach ($blockers as $blocker) {
                    $this->errors[] = $this->module->t($blocker);
                }

                return;
            }
        }

        if (!$this->repository->setActive($id, $activate)) {
            $this->errors[] = $this->module->t('The offer could not be updated.');

            return;
        }

        $this->confirmations[] = $activate
            ? $this->module->t('Offer activated.')
            : $this->module->t('Offer deactivated.');
    }

    /* ═══════════════════════════ Context ═══════════════════════════ */

    /**
     * Everything the validator needs about the world outside the payload.
     *
     * @param array<string, mixed> $data
     *
     * @return array<string, mixed>
     */
    private function buildContext(int $id, array $data): array
    {
        $idCooperative = (int) ($data['id_ts_cooperative'] ?? 0);
        $idProduct = (int) ($data['id_product'] ?? 0);
        $idAttribute = max(0, (int) ($data['id_product_attribute'] ?? 0));

        $cooperative = $idCooperative > 0 ? $this->cooperatives->find($idCooperative) : null;

        return [
            'id' => $id,
            'code_taken_by' => $this->repository->idByCode((string) ($data['code'] ?? '')),
            'pair_taken_by' => $this->repository->idByTriple($idCooperative, $idProduct, $idAttribute),
            'product_exists' => $this->catalogue->productExists($idProduct),
            'product_has_combinations' => $this->catalogue->productHasCombinations($idProduct),
            'combination_product_id' => $this->catalogue->combinationProductId($idAttribute),
            'cooperative_exists' => $cooperative !== null,
            'cooperative_status' => (string) ($cooperative['status'] ?? ''),
            'cooperative_verification' => (string) ($cooperative['verification_status'] ?? ''),
            'cooperative_active' => (int) ($cooperative['active'] ?? 0) === 1,
        ];
    }

    /* ═══════════════════════════ Rendering ═══════════════════════════ */

    /**
     * Approve or reject one submitted revision (SSP-4).
     *
     * ┌──────────────────────────────────────────────────────────────────┐
     * │  THE CONTROLLER READS AN ID AND A REASON. NOTHING ELSE.          │
     * └──────────────────────────────────────────────────────────────────┘
     *
     * The proposed values are NOT read from the request. They are already in
     * the revision row, and re-sending them alongside the decision would let a
     * crafted form approve numbers TWIZA never saw. The same goes for the
     * cooperative, the revision's state, the base fingerprint and the
     * reviewer: every one of them is read from the database or from the
     * authenticated employee context inside the transaction (ADR-218).
     *
     * PrestaShop has already required an authenticated employee and a valid
     * admin token before `postProcess()` runs, and `postProcess()` has already
     * required the edit right and a POST for this action.
     */
    private function processRevisionDecision(bool $approve): void
    {
        $idRevision = (int) Tools::getValue('id_ts_offer_revision');
        $employeeId = (int) ($this->context->employee->id ?? 0);

        if ($employeeId <= 0) {
            $this->errors[] = $this->module->t('A decision needs an identified employee.');

            return;
        }

        $service = new OfferRevisionReviewService();

        if ($approve) {
            $result = $service->approve($idRevision, $employeeId,
                trim((string) Tools::getValue('review_note')));
        } else {
            $result = $service->reject($idRevision, $employeeId,
                (string) Tools::getValue('review_reason'));
        }

        switch ($result['outcome']) {
            case RevisionReviewOutcome::APPROVED:
                $this->confirmations[] = $result['price_changed']
                    ? $this->module->t('Revision approved. The new terms are now in force and the price change is journalled.')
                    : $this->module->t('Revision approved. The new terms are now in force; the price did not change, so no price-history row was added.');
                break;

            case RevisionReviewOutcome::REJECTED:
                $this->confirmations[] = $this->module->t('Revision rejected. The offer is unchanged.');
                break;

            case RevisionReviewOutcome::CONFLICT:
                $this->warnings[] = $this->module->t('This offer changed after the cooperative prepared the proposal, so nothing was promoted. The revision is closed and the cooperative can send a new one.');
                break;

            case RevisionReviewOutcome::ALREADY_DECIDED:
                $this->warnings[] = $this->module->t('This revision was already decided. The first decision stands.');
                break;

            case RevisionReviewOutcome::INVALID_STATE:
                $this->errors[] = $this->module->t('This revision is not open for review.');
                break;

            default:
                $this->errors[] = $this->module->t('The decision was refused: %s',
                    [$this->refusalReason((string) $result['reason'])]);

                foreach ($result['errors'] as $error) {
                    $this->errors[] = $this->module->t((string) $error);
                }
        }
    }

    /**
     * The sentence an employee reads for a refusal code of the revision or
     * proposal review.
     *
     * Both services return a machine code (`rejection_reason_required`,
     * `catalogue_product_missing`…) so a caller can branch; it used to be
     * appended to « The decision was refused: » as it stood, in English and
     * in snake_case, in both languages. An unknown code still prints as
     * itself — a new one must be visible, not swallowed.
     */
    private function refusalReason(string $code): string
    {
        $sentences = [
            RevisionReviewOutcome::REASON_NOT_FOUND => 'That revision does not exist.',
            RevisionReviewOutcome::REASON_OFFER_MISSING => 'The offer this revision changes no longer exists.',
            RevisionReviewOutcome::REASON_OWNERSHIP => 'That revision belongs to another offer.',
            RevisionReviewOutcome::REASON_NOT_SUBMITTED => 'That revision has not been submitted for review.',
            RevisionReviewOutcome::REASON_STALE_BASE => 'The offer changed after the partner prepared this revision.',
            RevisionReviewOutcome::REASON_TERMS_INVALID => 'The proposed terms are not valid.',
            RevisionReviewOutcome::REASON_REASON_REQUIRED => 'A reason is required.',
            RevisionReviewOutcome::REASON_NO_EMPLOYEE => 'A decision needs an identified employee.',
            RevisionReviewOutcome::REASON_WRITE_FAILED => 'The decision could not be saved. Nothing was changed.',
            ProductProposalReviewService::REASON_NOT_FOUND => 'That proposal does not exist.',
            ProductProposalReviewService::REASON_REASON_REQUIRED => 'A reason is required.',
            ProductProposalReviewService::REASON_NOT_SUBMITTED => 'This proposal is not in a state where that is possible.',
            ProductProposalReviewService::REASON_NOT_APPROVED => 'Only an approved proposal can be linked to a catalogue product.',
            ProductProposalReviewService::REASON_PRODUCT_MISSING => 'There is no catalogue product with that ID.',
            ProductProposalReviewService::REASON_OFFER_EXISTS => 'This partner already has an offer for that product.',
            ProductProposalReviewService::REASON_PRODUCT_TAKEN => 'That product is already linked to another proposal.',
            ProductProposalReviewService::REASON_WRITE_FAILED => 'The decision could not be saved. Nothing was changed.',
        ];

        return isset($sentences[$code]) ? $this->module->t($sentences[$code]) : $code;
    }

    /**
     * Review a cooperative product proposal, or link the catalogue product
     * an employee has created for it (SSP-5).
     *
     * ┌──────────────────────────────────────────────────────────────────┐
     * │  NO BRANCH HERE INSERTS INTO `ps_product`. MATERIALISATION IS    │
     * │  LINKING AN ID AN EMPLOYEE TYPED OR CHOSE.                       │
     * └──────────────────────────────────────────────────────────────────┘
     *
     * The module has never written to the catalogue and SSP-5 is not where
     * that starts: every active product sits on a US-DC 6% tax group a
     * code-created product would silently inherit (D1, ADR-207). A person
     * creating a product sees the tax field; a script does not.
     *
     * The reviewer comes from the authenticated employee context. The proposal
     * id and the product id may come from the request — they name rows, and
     * the service verifies both before anything is written.
     */
    private function processProposalDecision(string $action): void
    {
        $idProposal = (int) Tools::getValue('id_ts_product_proposal');
        $employeeId = (int) ($this->context->employee->id ?? 0);

        if ($employeeId <= 0) {
            $this->errors[] = $this->module->t('A decision needs an identified employee.');

            return;
        }

        $service = new ProductProposalReviewService();

        switch ($action) {
            case 'begin':
                $result = $service->beginReview($idProposal, $employeeId);
                $success = $this->module->t('Proposal opened for review.');
                break;

            case 'changes':
                $result = $service->requestChanges($idProposal, $employeeId,
                    (string) Tools::getValue('proposal_reason'));
                $success = $this->module->t('Changes requested. The cooperative can edit and resubmit.');
                break;

            case 'approve':
                $result = $service->approve($idProposal, $employeeId,
                    trim((string) Tools::getValue('proposal_note')));
                $success = $this->module->t('Proposal approved. Create or choose the catalogue product, then link it below — nothing has been added to the catalogue.');
                break;

            case 'reject':
                $result = $service->reject($idProposal, $employeeId,
                    (string) Tools::getValue('proposal_reason'));
                $success = $this->module->t('Proposal rejected. The cooperative can read your reason.');
                break;

            case 'materialize':
                $result = $service->materialize($idProposal, $employeeId,
                    (int) Tools::getValue('resulting_id_product'));
                $success = $this->module->t('Linked. A DRAFT offer has been created from the accepted terms — it is not approved and not eligible until it passes the ordinary offer review.');
                break;

            default:
                $this->errors[] = $this->module->t('That action is not available here.');

                return;
        }

        switch ($result['outcome']) {
            case ProductProposalReviewService::OUTCOME_RECORDED:
                $this->confirmations[] = $success;
                break;

            case ProductProposalReviewService::OUTCOME_ALREADY_DECIDED:
                $this->warnings[] = $this->module->t('This proposal was already decided. The first decision stands.');
                break;

            case ProductProposalReviewService::OUTCOME_INVALID_STATE:
                $this->errors[] = $this->module->t('This proposal is not in a state where that is possible.');
                break;

            default:
                $this->errors[] = $this->module->t('The decision was refused: %s',
                    [$this->refusalReason((string) $result['reason'])]);

                foreach ($result['errors'] as $error) {
                    $this->errors[] = $this->module->t((string) $error);
                }
        }
    }

    private function renderPage(): string
    {
        $idLang = (int) $this->context->language->id;

        $filters = [
            'search' => trim((string) Tools::getValue('ts_search')),
            'cooperative' => (int) Tools::getValue('ts_cooperative'),
            'product' => (int) Tools::getValue('ts_product'),
            'supply_mode' => (string) Tools::getValue('ts_supply_mode'),
            'status' => (string) Tools::getValue('ts_status'),
            'eligibility' => (string) Tools::getValue('ts_eligibility'),
            'active' => Tools::getValue('ts_active'),
            'missing_product' => (int) Tools::getValue('ts_missing_product'),
            'invalid_combination' => (int) Tools::getValue('ts_invalid_combination'),
        ];

        /* ┌────────────────────────────────────────────────────────────────┐
           │  ONE PAGE, AND THE PAGE SAYS WHAT IT IS A PAGE OF.             │
           │                                                                │
           │  This screen rendered every matching offer in one table: nine  │
           │  hundred and six rows, 55 341 px, with the "new offer" form    │
           │  underneath all of them. The filters were already here; what   │
           │  was missing was a floor under the list.                       │
           └────────────────────────────────────────────────────────────────┘ */
        $total = $this->repository->countMatching($idLang, $filters);
        $pageCount = max(1, (int) ceil($total / self::PAGE_SIZE));

        /* A page number out of range is corrected, not refused: a filter that
           narrows the result while page 7 is in the URL must still show
           something rather than an empty table that looks like "no match". */
        $page = min($pageCount, max(1, (int) Tools::getValue('ts_page', 1)));

        $rows = $this->repository->search(
            $idLang,
            $filters,
            self::PAGE_SIZE,
            ($page - 1) * self::PAGE_SIZE
        );

        $edit = null;
        $editWarnings = [];
        $editHistory = [];
        $editCombinations = [];
        $editBlockers = [];

        $editId = (int) Tools::getValue('edit');

        if ($editId > 0) {
            $edit = $this->repository->find($editId);

            if ($edit !== null) {
                $editWarnings = $this->catalogue->qualityWarnings(
                    (int) $edit['id_product'],
                    (int) $edit['id_product_attribute'],
                    $idLang
                );
                $editHistory = $this->repository->priceHistory($editId);
                $editCombinations = $this->catalogue->combinations((int) $edit['id_product'], $idLang);
                $editBlockers = array_map([$this->module, 't'],
                    OfferValidator::activationBlockers($edit, $this->buildContext($editId, $edit)));
            }
        }

        /* The selected product is described directly rather than searched for:
           an offer may reference a product no search term would surface, and
           the edit form must still show it (P4.5.2). */
        $selectedProduct = null;
        if ($edit !== null) {
            $selectedProduct = $this->catalogue->describeProduct((int) $edit['id_product'], $idLang);
        }

        /* One revision opened for review, when the reviewer asked for it.
           `review` names a row; it establishes nothing — the service reads
           the authoritative values itself. */
        $review = null;
        $reviewId = (int) Tools::getValue('review');

        if ($reviewId > 0) {
            $review = (new OfferRevisionReviewService())->reviewView($reviewId);
        }

        $proposal = null;
        $proposalId = (int) Tools::getValue('proposal');

        if ($proposalId > 0) {
            $proposal = (new ProductProposalReviewService())->find($proposalId);
        }

        $cascade = new CooperativeStateCascade();

        $this->context->smarty->assign([
            /* THE CONTROLLER'S OWN TOKEN, never `$smarty.get.token`.
               A GET form must carry it as a field, and the request's echo
               of it is EMPTY whenever the page was not reached with one in
               the URL — which posts an empty token and drops the employee
               on the invalid-token page. */
            'ts_token' => $this->token,
            'ts_offers' => $rows,
            'ts_count' => $total,
            'ts_shown' => count($rows),
            'ts_page' => $page,
            'ts_page_count' => $pageCount,
            'ts_page_size' => self::PAGE_SIZE,
            'ts_page_url' => $this->pageUrl($filters),

            /* The table printed `draft`, `unchecked`, `consignment` — the
               words the database stores. The same catalogues that already
               fill the filter dropdowns can name them in the reader's
               language, keyed by code so a row can look one up. */
            'ts_status_labels' => $this->labelMap(OfferStatus::labels()),
            'ts_eligibility_labels' => $this->labelMap(OfferEligibility::labels()),
            'ts_supply_mode_labels' => $this->labelMap(SupplyMode::labels()),
            'ts_revision_status_labels' => $this->labelMap(\Twiza\Solidarity\Domain\Offer\OfferRevisionStatus::labels()),
            'ts_execution_mode_labels' => $this->labelMap(FulfilmentExecutionMode::labels()),
            'ts_capacity_period_labels' => $this->labelMap(CapacityPeriod::labels()),

            'ts_cooperatives' => $this->cooperatives->search($idLang, []),
            'ts_selected_product' => $selectedProduct,
            'ts_min_search_length' => ProductCatalogue::MIN_SEARCH_LENGTH,
            'ts_search_url' => $this->context->link->getAdminLink('AdminTsCooperativeOffers'),
            'ts_supply_modes' => $this->options(SupplyMode::labels()),
            'ts_execution_modes' => $this->options(FulfilmentExecutionMode::labels()),
            'ts_statuses' => $this->options(OfferStatus::labels()),
            'ts_eligibilities' => $this->options(OfferEligibility::labels()),
            'ts_capacity_periods' => $this->options(CapacityPeriod::labels()),
            'ts_currency' => OfferValidator::CURRENCY,
            'ts_no_combination' => OfferValidator::NO_COMBINATION,
            'ts_filters' => $filters,
            'ts_edit' => $edit,
            'ts_edit_warnings' => $editWarnings,
            'ts_edit_history' => $editHistory,
            'ts_edit_combinations' => $editCombinations,
            'ts_edit_blockers' => $editBlockers,
            'ts_active_offer_counts' => $this->activeOfferCounts($cascade, $rows),

            /* SSP-4 — the review queue, and one revision opened for decision.
               The diff is COMPUTED by the service from the offer and the
               revision; it is never stored, because a stored diff is a third
               copy of the truth that goes stale when either side moves. */
            'ts_revisions' => (new OfferPromotionRepository())->submittedQueue(),
            'ts_review' => $review,
            'ts_review_outcomes' => $this->labelMap(RevisionReviewOutcome::labels()),

            /* SSP-5 — the proposal queue and one opened for decision. */
            'ts_proposals' => (new ProductProposalReviewService())->queue(),
            'ts_proposal' => $proposal,
            'ts_proposal_labels' => $this->labelMap(\Twiza\Solidarity\Domain\Proposal\ProductProposalStatus::labels()),
            'ts_link' => self::$currentIndex . '&token=' . $this->token,
        ]);

        return $this->context->smarty->fetch(
            _PS_MODULE_DIR_ . 'twizasolidarity/views/templates/admin/offers.tpl'
        );
    }

    /**
     * @param array<int, array<string, mixed>> $rows
     *
     * @return array<int, int>
     */
    private function activeOfferCounts(CooperativeStateCascade $cascade, array $rows): array
    {
        $counts = [];

        foreach ($rows as $row) {
            $id = (int) $row['id_ts_cooperative'];

            if (!isset($counts[$id])) {
                $counts[$id] = $cascade->activeOfferCount($id);
            }
        }

        return $counts;
    }

    /**
     * @param array<string, string> $labels
     *
     * @return array<int, array{value: string, label: string}>
     */
    /**
     * The same catalogue as `options()`, keyed by code instead of listed.
     *
     * A dropdown iterates; a table cell looks one value up. Both read the
     * one catalogue, so a status cannot be named one thing in the filter and
     * another in the row beneath it.
     *
     * @param array<string, string> $labels
     *
     * @return array<string, string>
     */
    private function labelMap(array $labels): array
    {
        $out = [];

        foreach ($labels as $value => $label) {
            $out[$value] = $this->module->t($label);
        }

        return $out;
    }

    /**
     * The list URL with every active filter kept, ready for a page number.
     *
     * A pager that drops the filters sends the reader back to page 1 of
     * everything, which is the one place they had just left.
     *
     * @param array<string, mixed> $filters
     */
    private function pageUrl(array $filters): string
    {
        $query = self::$currentIndex . '&token=' . $this->token;

        foreach ($filters as $key => $value) {
            /* Only absence is dropped. "0" is not absence here: on the
               `active` filter it means "inactive offers only", and treating
               it as empty would silently widen the reader's search on the
               second page. */
            if ($value === '' || $value === null || $value === false) {
                continue;
            }

            $query .= '&ts_' . $key . '=' . urlencode((string) $value);
        }

        return $query;
    }

    private function options(array $labels): array
    {
        $out = [];

        foreach ($labels as $value => $label) {
            $out[] = ['value' => $value, 'label' => $this->module->t($label)];
        }

        return $out;
    }

    public function setMedia($isNewTheme = false)
    {
        parent::setMedia($isNewTheme);

        /* Stamped with the file's mtime — see TwizaSolidarity::assetUri(). */
        $this->addCSS($this->module->assetUri('views/css/admin.css'));
    }
}
