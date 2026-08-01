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

use Twiza\Solidarity\Application\Stock\StockLedgerService;
use Twiza\Solidarity\Domain\Offer\SupplyMode;
use Twiza\Solidarity\Domain\Stock\ActorType;
use Twiza\Solidarity\Domain\Stock\BatchStatus;
use Twiza\Solidarity\Domain\Stock\MovementType;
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
            if (!$this->viewAccess() || !$this->tabAccess['edit']) {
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

    private function processOpening(): void
    {
        $result = $this->ledger->openBatchWithOpeningBalance(
            (int) Tools::getValue('id_ts_stock_batch'),
            (int) Tools::getValue('id_ts_storage_location'),
            (int) Tools::getValue('quantity'),
            $this->operationKey('open'),
            ActorType::EMPLOYEE,
            (int) ($this->context->employee->id ?? 0),
            (string) Tools::getValue('reason_note')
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

        $view = null;
        $movements = [];
        $balances = [];
        $locations = [];

        $viewId = (int) Tools::getValue('view');

        if ($viewId > 0) {
            $view = $this->repository->findBatch($viewId);

            if ($view !== null) {
                $movements = $this->repository->movementsOfBatch($viewId);
                $balances = $this->repository->balancesByLocation($viewId);
                $locations = $this->storageLocations($idLang);
            }
        }

        $this->context->smarty->assign([
            'ts_batches' => $batches,
            'ts_count' => count($batches),
            'ts_offers' => $this->offers->search($idLang, []),
            'ts_statuses' => $this->options(BatchStatus::labels()),
            'ts_supply_modes' => $this->options(SupplyMode::labels()),
            'ts_movement_types' => $this->options(MovementType::labels()),
            'ts_filters' => $filters,
            'ts_view' => $view,
            'ts_movements' => $movements,
            'ts_balances' => $balances,
            'ts_locations' => $locations,
            'ts_view_balance' => $view === null ? 0 : $this->ledger->balanceOfBatch($viewId),
            'ts_form_nonce' => substr(hash('sha256', (string) $viewId . (string) ($this->context->employee->id ?? 0)), 0, 16),
            'ts_link' => self::$currentIndex . '&token=' . $this->token,
        ]);

        return $this->context->smarty->fetch(
            _PS_MODULE_DIR_ . 'twizasolidarity/views/templates/admin/stockledger.tpl'
        );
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
        $this->addCSS($this->module->getPathUri() . 'views/css/admin.css');
    }
}
