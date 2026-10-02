<?php
/**
 * TWIZA Solidarity — Back Office: stock batches and the ledger.
 *
 * No SQL here. Every query goes through StockRepository or StockLedgerService.
 *
 * There is no edit and no delete for a movement, and there never will be: the
 * ledger is append-only (ADR-053). A mistake is corrected by posting a
 * compensating movement.
 *
 * @license Proprietary
 */

declare(strict_types=1);

use Twiza\Solidarity\Domain\Settlement\SettlementPolicy;
use Twiza\Solidarity\Application\Availability\AvailabilityService;
use Twiza\Solidarity\Application\Stock\StockLedgerService;
use Twiza\Solidarity\Domain\Cart\AttachmentFailure;
use Twiza\Solidarity\Domain\Cart\AttachmentStatus;
use Twiza\Solidarity\Domain\Cart\CartContextStatus;
use Twiza\Solidarity\Domain\Cart\PlanToken;
use Twiza\Solidarity\Domain\Cart\SalesChannel;
use Twiza\Solidarity\Domain\Availability\Clock;
use Twiza\Solidarity\Domain\Reservation\ReleaseReason;
use Twiza\Solidarity\Domain\Reservation\ReservationStatus;
use Twiza\Solidarity\Domain\Reservation\ReservationTtlPolicy;
use Twiza\Solidarity\Infrastructure\Persistence\CartContextRepository;
use Twiza\Solidarity\Infrastructure\Persistence\ReservationRepository;
use Twiza\Solidarity\Infrastructure\Persistence\OrderContextRepository;
use Twiza\Solidarity\Domain\Availability\AvailabilityPolicy;
use Twiza\Solidarity\Domain\Availability\AvailabilityQuery;
use Twiza\Solidarity\Domain\Availability\AvailabilityReason;
use Twiza\Solidarity\Domain\Offer\SupplyMode;
use Twiza\Solidarity\Domain\Stock\ActorType;
use Twiza\Solidarity\Domain\Stock\BatchStatus;
use Twiza\Solidarity\Domain\Stock\MovementType;
use Twiza\Solidarity\Domain\Stock\ReferenceType;
use Twiza\Solidarity\Domain\Stock\StockValidator;
use Twiza\Solidarity\Infrastructure\Persistence\OfferRepository;
use Twiza\Solidarity\Infrastructure\Persistence\SalesPointRepository;
use Twiza\Solidarity\Infrastructure\Persistence\StockRepository;

if (!defined('_PS_VERSION_')) {
    exit;
}

class AdminTsStockLedgerController extends ModuleAdminController
{
    /** @var StockRepository */
    private $repository;

    /** @var StockLedgerService */
    private $ledger;

    /** @var OfferRepository */
    private $offers;

    /** @var SalesPointRepository */
    private $points;

    /** @var AvailabilityService read-only; it writes nothing, anywhere */
    private $availability;

    /** @var ReservationRepository */
    private $reservations;

    /** @var CartContextRepository */
    private $contexts;

    /** @var OrderContextRepository */
    private $orderContexts;

    public function __construct()
    {
        $this->bootstrap = true;
        $this->display = 'view';
        $this->lang = false;

        parent::__construct();

        $this->repository = new StockRepository();
        $this->ledger = new StockLedgerService();
        $this->offers = new OfferRepository();
        $this->points = new SalesPointRepository();
        $this->availability = new AvailabilityService();
        $this->contexts = new CartContextRepository();
        $this->orderContexts = new OrderContextRepository();
        $this->reservations = new ReservationRepository();
    }

    public function initPageHeaderToolbar()
    {
        $this->page_header_toolbar_btn = [];

        /* `display = 'view'` titles the page after the ACTION it performs —
           the heading read "Afficher". The screen names itself. */
        $this->page_header_toolbar_title = $this->module->t('Stock ledger');

        parent::initPageHeaderToolbar();
    }

    public function initContent()
    {
        $this->show_toolbar = true;
        $this->content = $this->renderPage();
        $this->context->smarty->assign('content', $this->content);

        parent::initContent();
    }

    public function postProcess()
    {
        $writeActions = [
            'submitTsBatch', 'submitTsBatchStatus', 'submitTsOpening',
            'submitTsAdjustment', 'submitTsTransfer', 'submitTsCorrection',
            'submitTsTransferCorrection',
        ];

        $isWrite = false;
        foreach ($writeActions as $action) {
            if (Tools::isSubmit($action)) {
                $isWrite = true;
                break;
            }
        }

        if ($isWrite) {
            /* Every ledger write needs an authenticated employee with edit
               permission, a POST, and a valid admin token — the last is
               enforced by AdminController before this method runs. Hiding the
               button is not a control. */
            if (!$this->viewAccess() || !$this->access('edit')) {
                $this->errors[] = $this->module->t('You do not have permission to edit this.');

                return parent::postProcess();
            }

            if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
                $this->errors[] = $this->module->t('This action requires a POST request.');

                return parent::postProcess();
            }
        }

        if (Tools::isSubmit('submitTsBatch')) {
            $this->processCreateBatch();
        } elseif (Tools::isSubmit('submitTsBatchStatus')) {
            $this->processBatchStatus();
        } elseif (Tools::isSubmit('submitTsOpening')) {
            $this->processOpening();
        } elseif (Tools::isSubmit('submitTsAdjustment')) {
            $this->processAdjustment();
        } elseif (Tools::isSubmit('submitTsTransfer')) {
            $this->processTransfer();
        } elseif (Tools::isSubmit('submitTsCorrection')) {
            $this->processCorrection();
        } elseif (Tools::isSubmit('submitTsTransferCorrection')) {
            $this->processTransferCorrection();
        }

        return parent::postProcess();
    }

    /* ═══════════════════════════ Actions ═══════════════════════════ */

    private function processCreateBatch(): void
    {
        $idOffer = (int) Tools::getValue('id_ts_cooperative_product_offer');
        $offer = $this->offers->find($idOffer);

        if ($offer === null) {
            $this->errors[] = $this->module->t('The selected offer does not exist.');

            return;
        }

        /* The snapshot is taken HERE, from the offer as it is right now, and
           frozen. Nothing re-reads the offer for this batch afterwards. */
        $data = [
            'code' => strtoupper(trim((string) Tools::getValue('code'))),
            'id_ts_cooperative_product_offer' => $idOffer,
            'id_ts_cooperative_snapshot' => (int) $offer['id_ts_cooperative'],
            'id_product_snapshot' => (int) $offer['id_product'],
            'id_product_attribute_snapshot' => (int) $offer['id_product_attribute'],
            'purchase_price_snapshot' => $offer['purchase_price'],
            'currency_iso_snapshot' => $offer['currency_iso'],
            'supply_mode_snapshot' => $offer['default_supply_mode'],
            'supplier_lot_reference' => Tools::getValue('supplier_lot_reference'),
            'production_date' => Tools::getValue('production_date'),
            'expiry_date' => Tools::getValue('expiry_date'),
            'status' => BatchStatus::DRAFT,
            'notes_internal' => Tools::getValue('notes_internal'),
        ];

        $forbidden = StockValidator::detectForbiddenFields($data);
        if ($forbidden !== []) {
            $this->errors[] = $this->module->t('Unsupported fields were submitted and rejected.')
                . ' (' . implode(', ', $forbidden) . ')';

            return;
        }

        $errors = StockValidator::validateBatch($data, $this->batchContext(0, $data, $offer));

        if ($errors !== []) {
            foreach ($errors as $error) {
                $this->errors[] = $this->module->t($error);
            }

            return;
        }

        $id = $this->repository->createBatch($data, (int) ($this->context->employee->id ?? 0));

        if ($id <= 0) {
            $this->errors[] = $this->module->t('The batch could not be created.');

            return;
        }

        $this->confirmations[] = $this->module->t('Batch created as a draft. It holds no stock until an opening movement is posted.');
    }

    private function processBatchStatus(): void
    {
        $id = (int) Tools::getValue('id_ts_stock_batch');
        $status = (string) Tools::getValue('new_status');
        $batch = $this->repository->findBatch($id);

        if ($batch === null) {
            $this->errors[] = $this->module->t('This batch does not exist.');

            return;
        }

        if (!BatchStatus::canTransition((string) $batch['status'], $status)) {
            $this->errors[] = $this->module->t('This status change is not permitted from the current status.');

            return;
        }

        /* A draft becomes open by declaring its opening balance, not by a
           status change. Otherwise the batch would be open with an empty
           ledger, which is the one state the opening lifecycle exists to
           prevent (ADR-066). */
        if ($status === BatchStatus::OPEN
            && (string) $batch['status'] === BatchStatus::DRAFT
            && $this->repository->openingCount($id) === 0) {
            $this->errors[] = $this->module->t('A draft batch is opened by declaring its opening balance, not by changing its status.');

            return;
        }

        /* Archiving a batch that still holds stock would hide a real quantity
           from every report that filters on status. */
        if ($status === BatchStatus::ARCHIVED && $this->ledger->balanceOfBatch($id) !== 0) {
            $this->errors[] = $this->module->t('A batch that still holds stock cannot be archived. Move or correct the remaining quantity first.');

            return;
        }

        if (!$this->repository->changeBatchStatus($id, $status, (string) Tools::getValue('block_reason'))) {
            $this->errors[] = $this->module->t('The batch status could not be updated.');

            return;
        }

        $this->confirmations[] = $this->module->t('Batch status updated.');
    }

    /**
     * The one administrative opening a batch may ever have.
     *
     * The form asks for an explicit acknowledgement because this operation
     * asserts that goods exist which no receipt accounts for. It is not
     * receiving, and the Back Office never offers to add a second one
     * (ADR-066, ADR-067).
     */
    private function processOpening(): void
    {
        if (!Tools::getValue('opening_confirm')) {
            $this->errors[] = $this->module->t('Confirm that this opening balance is an administrative declaration, not a receipt of goods.');

            return;
        }

        $result = $this->ledger->openBatchWithOpeningBalance(
            (int) Tools::getValue('id_ts_stock_batch'),
            (int) Tools::getValue('id_ts_storage_location'),
            (int) Tools::getValue('quantity'),
            $this->operationKey('open'),
            ActorType::EMPLOYEE,
            (int) ($this->context->employee->id ?? 0),
            (string) Tools::getValue('reason_note'),
            ReferenceType::OPENING
        );

        $this->reportLedgerResult($result, $this->module->t('Opening balance posted.'));
    }

    private function processAdjustment(): void
    {
        $quantity = abs((int) Tools::getValue('quantity'));
        $direction = (string) Tools::getValue('direction');

        $type = $direction === 'out'
            ? MovementType::MANUAL_ADJUSTMENT_OUT
            : MovementType::MANUAL_ADJUSTMENT_IN;

        $result = $this->ledger->post([
            'id_ts_stock_batch' => (int) Tools::getValue('id_ts_stock_batch'),
            'id_ts_storage_location' => (int) Tools::getValue('id_ts_storage_location'),
            'movement_type' => $type,
            'quantity_delta' => $direction === 'out' ? -$quantity : $quantity,
            'idempotency_key' => $this->operationKey('adj'),
            'reference_type' => 'manual',
            'reason_note' => (string) Tools::getValue('reason_note'),
            'actor_type' => ActorType::EMPLOYEE,
            'actor_id' => (int) ($this->context->employee->id ?? 0),
        ]);

        $this->reportLedgerResult($result, $this->module->t('Adjustment posted.'));
    }

    private function processTransfer(): void
    {
        $result = $this->ledger->transfer(
            (int) Tools::getValue('id_ts_stock_batch'),
            (int) Tools::getValue('id_from_location'),
            (int) Tools::getValue('id_to_location'),
            abs((int) Tools::getValue('quantity')),
            $this->operationKey('trf'),
            ActorType::EMPLOYEE,
            (int) ($this->context->employee->id ?? 0),
            (string) Tools::getValue('reason_note')
        );

        $this->reportLedgerResult($result, $this->module->t('Transfer posted as two balanced movements.'));
    }

    private function processCorrection(): void
    {
        $result = $this->ledger->correct(
            (int) Tools::getValue('id_ts_stock_movement'),
            $this->operationKey('cor'),
            ActorType::EMPLOYEE,
            (int) ($this->context->employee->id ?? 0),
            (string) Tools::getValue('reason_note')
        );

        $this->reportLedgerResult(
            $result,
            $this->module->t('Correction posted. The original movement is unchanged.')
        );
    }

    /**
     * Correct a transfer — both sides, one operation.
     *
     * The form submits either movement id; the service resolves the pair and
     * derives its own identity, so clicking from the outbound row and clicking
     * from the inbound row are the same request (ADR-065).
     */
    private function processTransferCorrection(): void
    {
        if (!Tools::getValue('correction_confirm')) {
            $this->errors[] = $this->module->t('Confirm that both sides of this transfer are to be reversed.');

            return;
        }

        $result = $this->ledger->correctTransfer(
            (int) Tools::getValue('id_ts_stock_movement'),
            ActorType::EMPLOYEE,
            (int) ($this->context->employee->id ?? 0),
            (string) Tools::getValue('reason_note')
        );

        $this->reportLedgerResult(
            $result,
            $this->module->t('Transfer corrected. Both sides were reversed and the original movements are unchanged.')
        );
    }

    /**
     * A stable key for one submitted operation.
     *
     * Derived from what the form actually asks for, so a double-submitted form
     * produces the SAME key and the second attempt is recognised as a retry
     * rather than posting a second movement (ADR-057). A timestamp here would
     * defeat the whole mechanism.
     */
    private function operationKey(string $prefix): string
    {
        $material = [
            $prefix,
            (int) Tools::getValue('id_ts_stock_batch'),
            (int) Tools::getValue('id_ts_stock_movement'),
            (int) Tools::getValue('id_ts_storage_location'),
            (int) Tools::getValue('id_from_location'),
            (int) Tools::getValue('id_to_location'),
            (int) Tools::getValue('quantity'),
            (string) Tools::getValue('direction'),
            (string) Tools::getValue('reason_note'),
            (string) Tools::getValue('form_nonce'),
        ];

        return strtoupper($prefix) . '-' . substr(hash('sha256', implode('|', $material)), 0, 40);
    }

    /**
     * @param array{status: string, id: int, errors: string[]} $result
     */
    private function reportLedgerResult(array $result, string $success): void
    {
        switch ($result['status']) {
            case StockLedgerService::OK:
                $this->confirmations[] = $success;

                return;

            case StockLedgerService::ALREADY_APPLIED:
                $this->confirmations[] = $this->module->t('This operation was already recorded. Nothing was posted twice.');

                return;

            case StockLedgerService::IDEMPOTENCY_CONFLICT:
                $this->errors[] = $this->module->t('This operation key has already been used for a different movement.');

                return;

            case StockLedgerService::OPENING_CONFLICT:
                $this->errors[] = $this->module->t('This batch already has an opening balance. Post an adjustment instead of a second opening.');

                return;

            case StockLedgerService::TRANSFER_PAIR_REQUIRED:
                $this->errors[] = $this->module->t('This movement is one side of a transfer. Use "Correct transfer" so that both sides are reversed together.');

                return;

            case StockLedgerService::MALFORMED_TRANSFER:
                $this->errors[] = $this->module->t('This transfer is not recorded as a sound pair and cannot be corrected automatically. Investigate it manually.');

                foreach ($result['errors'] as $error) {
                    $this->errors[] = $this->module->t($error);
                }

                return;

            default:
                foreach ($result['errors'] as $error) {
                    $this->errors[] = $this->module->t($error);
                }

                if ($result['errors'] === []) {
                    $this->errors[] = $this->module->t('The movement could not be posted.');
                }
        }
    }

    /* ═══════════════════════════ Context ═══════════════════════════ */

    /**
     * @param array<string, mixed> $data
     * @param array<string, mixed> $offer
     *
     * @return array<string, mixed>
     */
    private function batchContext(int $id, array $data, array $offer): array
    {
        $catalogue = new \Twiza\Solidarity\Infrastructure\Catalogue\ProductCatalogue();
        $attribute = (int) $data['id_product_attribute_snapshot'];

        return [
            'id' => $id,
            'code_taken_by' => $this->repository->batchIdByCode((string) $data['code']),
            'offer_exists' => true,
            'offer_cooperative_id' => (int) $offer['id_ts_cooperative'],
            'offer_product_id' => (int) $offer['id_product'],
            'offer_attribute_id' => (int) $offer['id_product_attribute'],
            'offer_price' => $offer['purchase_price'],
            'offer_supply_mode' => $offer['default_supply_mode'],
            'product_exists' => $catalogue->productExists((int) $offer['id_product']),
            'combination_product_id' => $catalogue->combinationProductId($attribute),
        ];
    }

    /* ═══════════════════════════ Rendering ═══════════════════════════ */

    private function renderPage(): string
    {
        $idLang = (int) $this->context->language->id;

        $filters = [
            'search' => trim((string) Tools::getValue('ts_search')),
            'cooperative' => (int) Tools::getValue('ts_cooperative'),
            'offer' => (int) Tools::getValue('ts_offer'),
            'product' => (int) Tools::getValue('ts_product'),
            'supply_mode' => (string) Tools::getValue('ts_supply_mode'),
            'status' => (string) Tools::getValue('ts_status'),
            'expired' => (int) Tools::getValue('ts_expired'),
            'has_balance' => (int) Tools::getValue('ts_has_balance'),
            'zero_balance' => (int) Tools::getValue('ts_zero_balance'),
        ];

        $batches = $this->repository->searchBatches($idLang, $filters);

        /* ── SIX DECIMALS ARE HOW IT IS STORED, NOT HOW IT IS READ ──
           This screen printed `60.000000 MAD` 930 times. Storage stays at
           six places and nothing here changes that: `forDisplay()` rounds
           half-up in bcmath AT THE EDGE ONLY, which is the same treatment
           settlements and credit notes already give every amount they
           show. No float touches the number on the way. */
        foreach ($batches as &$batch) {
            $batch['purchase_price_display'] = SettlementPolicy::forDisplay(
                (string) ($batch['purchase_price_snapshot'] ?? '0'));
        }
        unset($batch);

        $view = null;
        $movements = [];
        $balances = [];
        $locations = [];

        $viewId = (int) Tools::getValue('view');

        if ($viewId > 0) {
            $view = $this->repository->findBatch($viewId);

            if ($view !== null) {
                $movements = $this->decorateMovements($this->repository->movementsOfBatch($viewId));
                $balances = $this->repository->balancesByLocation($viewId);
                $locations = $this->storageLocations($idLang);
            }
        }

        $this->context->smarty->assign([
            /* THE CONTROLLER'S OWN TOKEN, never `$smarty.get.token`.
               A GET form must carry it as a field, and the request's echo
               of it is EMPTY whenever the page was not reached with one in
               the URL — which posts an empty token and drops the employee
               on the invalid-token page. */
            'ts_token' => $this->token,
            'ts_batches' => $batches,
            'ts_count' => count($batches),
            'ts_offers' => $this->pricedOffers($idLang),
            'ts_statuses' => $this->options(BatchStatus::labels()),
            'ts_supply_modes' => $this->options(SupplyMode::labels()),
            'ts_movement_types' => $this->options(MovementType::labels()),
            /* ── THE SAME WORDS, KEYED BY WHAT A ROW CARRIES ──
               `translated()` already existed here and was feeding exactly
               ONE cell: the reservation status. Every other column printed
               the stored token — `open`, `consignment`, `pos_counter`,
               `quoted` — under a filter that had just offered the Arabic
               word for it. 127 cells on this screen alone.

               Same source as the pickers above, so a row and the filter
               that found it can never say different things. */
            'ts_batch_status_labels' => $this->translated(BatchStatus::labels()),
            'ts_supply_mode_labels' => $this->translated(SupplyMode::labels()),
            'ts_movement_type_labels' => $this->translated(MovementType::labels()),
            'ts_channel_labels' => $this->translated(SalesChannel::labels()),
            'ts_context_status_labels' => $this->translated(CartContextStatus::labels()),
            'ts_attachment_labels' => $this->translated(AttachmentStatus::labels()),
            'ts_filters' => $filters,
            'ts_view' => $view,
            'ts_movements' => $movements,
            'ts_balances' => $balances,
            'ts_locations' => $locations,
            'ts_points' => $this->points->search($idLang, []),
            'ts_view_balance' => $view === null ? 0 : $this->ledger->balanceOfBatch($viewId),
            /* A batch has at most one opening. Once it exists the Back Office
               offers no way to add another (ADR-066). */
            'ts_has_opening' => $view !== null && $this->repository->openingCount($viewId) > 0,
            'ts_form_nonce' => substr(hash('sha256', (string) $viewId . (string) ($this->context->employee->id ?? 0)), 0, 16),
            /* P7A — a read-only preview. No repair button, no sync button,
               and nothing here is used by checkout (ADR-094). */
            'ts_availability' => $this->availabilityPreview(),
            'ts_availability_policy' => AvailabilityPolicy::VERSION,
            'ts_availability_policy_notes' => array_map([$this->module, 't'], AvailabilityPolicy::describe()),
            'ts_availability_reasons' => $this->translated(AvailabilityReason::labels()),
            /* P8 — cart and order contexts. Read-only, like everything else
               on this screen: no attach button, no repair button, and no
               token plaintext anywhere in the payload (ADR-109). */
            'ts_contexts' => $this->contextPanel(),
            'ts_context_statuses' => $this->options(CartContextStatus::labels()),
            'ts_context_channels' => $this->options(SalesChannel::labels()),
            'ts_context_failures' => $this->translated(AttachmentFailure::labels()),
            'ts_context_filters' => [
                'status' => Tools::getValue('ts_ctx_status', ''),
                'sales_channel' => Tools::getValue('ts_ctx_channel', ''),
                'expired' => (int) Tools::getValue('ts_ctx_expired', 0),
                'consumed' => (int) Tools::getValue('ts_ctx_consumed', 0),
                'unattached' => (int) Tools::getValue('ts_ctx_unattached', 0),
            ],
            /* P9 — reservations and allocations. Read-only: no attach, no
               batch change, no quantity edit, no release button (ADR-125). */
            'ts_reservations' => $this->reservationPanel(),
            'ts_reservation_statuses' => $this->translated(ReservationStatus::labels()),
            'ts_release_reasons' => $this->translated(ReleaseReason::labels()),
            'ts_link' => self::$currentIndex . '&token=' . $this->token,
        ]);

        return $this->context->smarty->fetch(
            _PS_MODULE_DIR_ . 'twizasolidarity/views/templates/admin/stockledger.tpl'
        );
    }

    /**
     * Tell each row what it is, so the template offers the right operation.
     *
     * A transfer side gets its counterpart's location and the shared
     * correlation key, because the confirmation must say what will happen on
     * BOTH sides before the operator agrees to it (ADR-064).
     *
     * @param array<int, array<string, mixed>> $movements
     *
     * @return array<int, array<string, mixed>>
     */
    private function decorateMovements(array $movements): array
    {
        $reversed = [];

        foreach ($movements as $movement) {
            if (!empty($movement['reverses_movement_id'])) {
                $reversed[(int) $movement['reverses_movement_id']] = true;
            }
        }

        foreach ($movements as $index => $movement) {
            $isTransferSide = MovementType::isTransferSide((string) $movement['movement_type'])
                && empty($movement['reverses_movement_id']);

            $counterpart = null;

            if ($isTransferSide) {
                foreach ($movements as $other) {
                    if ((int) $other['id_ts_stock_movement'] === (int) $movement['id_ts_stock_movement']
                        || empty($other['correlation_key'])
                        || (string) $other['correlation_key'] !== (string) $movement['correlation_key']
                        || !empty($other['reverses_movement_id'])) {
                        continue;
                    }

                    $counterpart = $other;
                    break;
                }
            }

            $movements[$index]['is_transfer_side'] = $isTransferSide;
            $movements[$index]['already_corrected'] = isset($reversed[(int) $movement['id_ts_stock_movement']]);
            $movements[$index]['pair_other_location'] = $counterpart === null
                ? 0
                : (int) $counterpart['id_ts_storage_location'];
            $movements[$index]['pair_quantity'] = abs((int) $movement['quantity_delta']);
            $movements[$index]['pair_source'] = $isTransferSide
                ? (int) ((string) $movement['movement_type'] === MovementType::INTERNAL_TRANSFER_OUT
                    ? $movement['id_ts_storage_location']
                    : ($counterpart === null ? 0 : $counterpart['id_ts_storage_location']))
                : 0;
            $movements[$index]['pair_destination'] = $isTransferSide
                ? (int) ((string) $movement['movement_type'] === MovementType::INTERNAL_TRANSFER_IN
                    ? $movement['id_ts_storage_location']
                    : ($counterpart === null ? 0 : $counterpart['id_ts_storage_location']))
                : 0;
        }

        return $movements;
    }


    /**
     * Answer an availability question typed into the preview form.
     *
     * Read-only in the strongest sense available here: the service it calls
     * writes nothing, and this method only reads request values and renders
     * what came back. Returns null when nothing was asked.
     *
     * @return array<string, mixed>|null
     */
    private function availabilityPreview(): ?array
    {
        $idProduct = (int) Tools::getValue('ts_av_product');

        if ($idProduct <= 0) {
            return null;
        }

        $query = new AvailabilityQuery(
            $idProduct,
            (int) Tools::getValue('ts_av_combination'),
            (int) Tools::getValue('ts_av_point'),
            (int) Tools::getValue('ts_av_cooperative'),
            0,
            0,
            (int) Tools::getValue('ts_av_quantity')
        );

        $result = $this->availability->answer($query);

        return [
            'result' => $result->toArray(),
            /* Offered separately so a single-point question is not silently
               widened: the answer above stays restricted to what was asked,
               and this is a distinct summary (P7A.8). */
            'other_points' => $this->availability->salesPointSummary($idProduct),
        ];
    }
    /**
     * Reservations and their allocations, for the read-only panel.
     *
     * `is_past_due` is computed against the SAME instant the rest of the
     * screen uses, so a row cannot say `active` in one column and "past due"
     * in another for want of a second clock reading (ADR-100, ADR-123).
     *
     * @return array<string, mixed>
     */
    private function reservationPanel(): array
    {
        $now = (new Clock())->now();
        $rows = [];

        foreach ($this->reservations->search(['now' => $now], 50) as $row) {
            $id = (int) $row['id_ts_stock_reservation'];

            $rows[] = [
                'code' => (string) $row['code'],
                'id_ts_cart_context' => (int) $row['id_ts_cart_context'],
                'id_cart' => (int) ($row['id_cart'] ?? 0),
                'id_order' => (int) ($row['id_order'] ?? 0),
                'id_product' => (int) ($row['id_product'] ?? 0),
                'id_product_attribute' => (int) ($row['id_product_attribute'] ?? 0),
                'requested_quantity' => (int) ($row['requested_quantity'] ?? 0),
                'reserved_quantity' => (int) ($row['reserved_quantity'] ?? 0),
                'unreserved_quantity' => (int) ($row['unreserved_quantity'] ?? 0),
                'reservation_status' => (string) $row['reservation_status'],
                'expires_at' => (string) $row['expires_at'],
                'sales_channel' => (string) $row['sales_channel'],
                'release_reason' => (string) ($row['release_reason'] ?? ''),
                'allocation_policy_version' => (string) $row['allocation_policy_version'],
                /* A row can be `active` and lapsed. The screen says so rather
                   than quietly reporting a claim that holds nothing. */
                'is_past_due' => ReservationTtlPolicy::hasExpired((string) $row['expires_at'], $now),
                'allocations' => $this->reservations->allocationsFor($id),
            ];
        }

        return ['rows' => $rows, 'total' => $this->reservations->countAll()];
    }

    /**
     * Cart and order contexts, for the read-only panel.
     *
     * Everything a person needs to understand one row and NOTHING that could
     * be replayed: the token appears only as a twelve-character fingerprint
     * derived from its hash, which is enough to match a row against a log
     * line by eye and far too little to reverse (ADR-109).
     *
     * @return array<string, mixed>
     */
    private function contextPanel(): array
    {
        $filters = [
            'status' => (string) Tools::getValue('ts_ctx_status', ''),
            'sales_channel' => (string) Tools::getValue('ts_ctx_channel', ''),
            'expired' => (int) Tools::getValue('ts_ctx_expired', 0),
            'consumed' => (int) Tools::getValue('ts_ctx_consumed', 0),
            'unattached' => (int) Tools::getValue('ts_ctx_unattached', 0),
            'now' => date('Y-m-d H:i:s'),
        ];

        $rows = [];

        foreach ($this->contexts->search($filters, 50) as $row) {
            $rows[] = [
                'id_ts_cart_context' => (int) $row['id_ts_cart_context'],
                'token_fingerprint' => PlanToken::fingerprint((string) $row['context_token_hash']),
                'id_product' => (int) ($row['id_product'] ?? 0),
                'id_product_attribute' => (int) ($row['id_product_attribute'] ?? 0),
                'requested_quantity' => (int) ($row['requested_quantity'] ?? 0),
                'quoted_status' => (string) ($row['quoted_status'] ?? ''),
                'quoted_sellable_candidate' => (int) ($row['quoted_sellable_candidate'] ?? 0),
                'sales_channel' => (string) $row['sales_channel'],
                'fulfillment_mode' => (string) $row['fulfillment_mode'],
                'fulfillment_policy' => (string) $row['fulfillment_policy'],
                'id_cart' => (int) ($row['id_cart'] ?? 0),
                'id_order' => (int) ($row['id_order'] ?? 0),
                'context_status' => (string) $row['context_status'],
                'expires_at' => (string) $row['expires_at'],
                'consumed_at' => (string) ($row['consumed_at'] ?? ''),
                'attachment_status' => (string) ($row['attachment_status'] ?? ''),
            ];
        }

        return [
            'rows' => $rows,
            'total' => $this->contexts->countAll(),
            'attached' => $this->orderContexts->countAll(),
            'failures' => $this->orderContexts->failures([], 25),
            'failure_counts' => $this->orderContexts->failureCounts(),
        ];
    }

    /**
     * Storage locations that can legally receive stock.
     *
     * @return array<int, array<string, mixed>>
     */
    private function storageLocations(int $idLang): array
    {
        $out = [];

        foreach ($this->points->search($idLang, []) as $point) {
            if ((int) $point['can_store_stock'] !== 1) {
                continue;
            }

            foreach ($this->points->locations((int) $point['id_ts_sales_point'], $idLang) as $location) {
                $out[] = [
                    'id_ts_storage_location' => (int) $location['id_ts_storage_location'],
                    'label' => $point['code'] . ' / ' . $location['code'] . ' (' . $location['location_type'] . ')',
                    'active' => (int) $location['active'],
                ];
            }
        }

        return $out;
    }

    /**
     * @param array<string, string> $labels
     *
     * @return array<int, array{value: string, label: string}>
     */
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
        $this->addCSS($this->module->assetUri('views/css/admin.css'));
    }

    /**
     * Put a map of domain labels through the translator, keys untouched.
     *
     * The keys are stored values and must never be translated; only what an
     * operator reads changes language.
     *
     * @param array<string, string> $labels
     *
     * @return array<string, string>
     */
    private function translated(array $labels): array
    {
        $out = [];

        foreach ($labels as $code => $label) {
            $out[$code] = $this->module->t($label);
        }

        return $out;
    }
    /**
     * The offers a batch may be opened against, priced for reading.
     *
     * @return array<int, array<string, mixed>>
     */
    private function pricedOffers(int $idLang): array
    {
        $offers = $this->offers->search($idLang, []);

        foreach ($offers as &$offer) {
            $offer['purchase_price_display'] = SettlementPolicy::forDisplay(
                (string) ($offer['purchase_price'] ?? '0'));
        }
        unset($offer);

        return $offers;
    }

}
