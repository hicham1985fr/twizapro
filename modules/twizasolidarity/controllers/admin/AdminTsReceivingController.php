<?php
/**
 * TWIZA Solidarity — Back Office: shipments, receiving and quality inspection.
 *
 * No SQL here. Every read goes through a repository and every write through
 * `ReceivingSessionService` or `ReceivingCommitService`, which own the rules.
 *
 * There is no edit and no delete for anything a committed session recorded, and
 * there never will be: a committed receipt is history, and a mistake in it is
 * corrected by a compensating ledger movement, not by rewriting what was
 * counted (ADR-084).
 *
 * @license Proprietary
 */

declare(strict_types=1);

use Twiza\Solidarity\Application\Receiving\ReceivingCommitService;
use Twiza\Solidarity\Application\Receiving\ReceivingSessionService;
use Twiza\Solidarity\Domain\Receiving\DispositionType;
use Twiza\Solidarity\Domain\Receiving\FindingCode;
use Twiza\Solidarity\Domain\Receiving\FindingSeverity;
use Twiza\Solidarity\Domain\Receiving\InspectionDecision;
use Twiza\Solidarity\Domain\Receiving\InspectionStatus;
use Twiza\Solidarity\Domain\Receiving\ReceivingValidator;
use Twiza\Solidarity\Domain\Receiving\SessionStatus;
use Twiza\Solidarity\Domain\Receiving\ShipmentStatus;
use Twiza\Solidarity\Domain\Receiving\ShipmentType;
use Twiza\Solidarity\Domain\SalesPoint\LocationType;
use Twiza\Solidarity\Domain\Stock\ActorType;
use Twiza\Solidarity\Infrastructure\Persistence\OfferRepository;
use Twiza\Solidarity\Infrastructure\Persistence\ReceivingRepository;
use Twiza\Solidarity\Infrastructure\Persistence\SalesPointRepository;
use Twiza\Solidarity\Infrastructure\Persistence\ShipmentRepository;

if (!defined('_PS_VERSION_')) {
    exit;
}

class AdminTsReceivingController extends ModuleAdminController
{
    /** @var ShipmentRepository */
    private $shipments;

    /** @var ReceivingRepository */
    private $receiving;

    /** @var ReceivingSessionService */
    private $sessions;

    /** @var ReceivingCommitService */
    private $commits;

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

        $this->shipments = new ShipmentRepository();
        $this->receiving = new ReceivingRepository();
        $this->sessions = new ReceivingSessionService();
        $this->commits = new ReceivingCommitService();
        $this->offers = new OfferRepository();
        $this->points = new SalesPointRepository();
    }

    public function initPageHeaderToolbar()
    {
        $this->page_header_toolbar_btn = [];

        /* `display = 'view'` titles the page after the ACTION it performs —
           the heading read "Afficher". The screen names itself. */
        /* Named by the menu entry it sits under, not by a second string:
           `t('Receiving')` renders "Réception" while the tab reads
           "Réceptions", and a heading that disagrees with the menu item
           above it is a small lie about where the reader is. */
        $this->page_header_toolbar_title = $this->tabName($this->module->t('Receiving'));

        parent::initPageHeaderToolbar();
    }

    public function setMedia($isNewTheme = false)
    {
        parent::setMedia($isNewTheme);

        /* This screen carries the module's ts-* classes and never loaded the
           stylesheet that defines them. */
        $this->addCSS($this->module->assetUri('views/css/admin.css'));
    }

    /**
     * The name this screen carries in the Back Office menu.
     *
     * One source of truth for both, so renaming the tab renames the page.
     * Falls back to the given string when the tab is missing — during an
     * install, or on a shop where it was deleted by hand.
     */
    private function tabName(string $fallback): string
    {
        $idTab = (int) Tab::getIdFromClassName('AdminTsReceiving');

        if ($idTab <= 0) {
            return $fallback;
        }

        $tab = new Tab($idTab);
        $idLang = (int) $this->context->language->id;
        $name = is_array($tab->name) ? (string) ($tab->name[$idLang] ?? '') : (string) $tab->name;

        return $name !== '' ? $name : $fallback;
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
            'submitTsShipment', 'submitTsShipmentStatus', 'submitTsShipmentItem',
            'submitTsDeleteItem', 'submitTsStartReceiving', 'submitTsCount',
            'submitTsFinding', 'submitTsInspection', 'submitTsSessionStatus',
            'submitTsCommit',
        ];

        $isWrite = false;
        foreach ($writeActions as $action) {
            if (Tools::isSubmit($action)) {
                $isWrite = true;
                break;
            }
        }

        if ($isWrite) {
            /* Every write needs an authenticated employee with edit
               permission, a POST, and a valid admin token — the last is
               enforced by AdminController before this method runs. Hiding a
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

        if (Tools::isSubmit('submitTsShipment')) {
            $this->processShipment();
        } elseif (Tools::isSubmit('submitTsShipmentStatus')) {
            $this->processShipmentStatus();
        } elseif (Tools::isSubmit('submitTsShipmentItem')) {
            $this->processShipmentItem();
        } elseif (Tools::isSubmit('submitTsDeleteItem')) {
            $this->processDeleteItem();
        } elseif (Tools::isSubmit('submitTsStartReceiving')) {
            $this->processStartReceiving();
        } elseif (Tools::isSubmit('submitTsCount')) {
            $this->processCount();
        } elseif (Tools::isSubmit('submitTsFinding')) {
            $this->processFinding();
        } elseif (Tools::isSubmit('submitTsInspection')) {
            $this->processInspection();
        } elseif (Tools::isSubmit('submitTsSessionStatus')) {
            $this->processSessionStatus();
        } elseif (Tools::isSubmit('submitTsCommit')) {
            $this->processCommit();
        }

        return parent::postProcess();
    }

    /* ═══════════════════════════ Shipments ═══════════════════════════ */

    private function processShipment(): void
    {
        $id = (int) Tools::getValue('id_ts_stock_shipment');

        $data = [
            'code' => strtoupper(trim((string) Tools::getValue('code'))),
            'id_ts_cooperative' => (int) Tools::getValue('id_ts_cooperative'),
            'id_ts_sales_point' => (int) Tools::getValue('id_ts_sales_point'),
            'shipment_type' => (string) Tools::getValue('shipment_type'),
            'external_reference' => Tools::getValue('external_reference'),
            'expected_at' => Tools::getValue('expected_at'),
            'shipped_at' => Tools::getValue('shipped_at'),
            'arrived_at' => null,
            'status' => ShipmentStatus::DRAFT,
            'notes_internal' => Tools::getValue('notes_internal'),
        ];

        $errors = ReceivingValidator::validateShipment($data, $this->shipmentContext($id, $data));

        if ($errors !== []) {
            foreach ($errors as $error) {
                $this->errors[] = $this->module->t($error);
            }

            return;
        }

        if ($id > 0) {
            $shipment = $this->shipments->find($id);

            if ($shipment === null) {
                $this->errors[] = $this->module->t('This shipment does not exist.');

                return;
            }

            if (!ShipmentStatus::acceptsItemEditing((string) $shipment['status'])) {
                $this->errors[] = $this->module->t('This shipment can no longer be edited.');

                return;
            }

            if (!$this->shipments->update($id, $data)) {
                $this->errors[] = $this->module->t('The shipment could not be saved.');

                return;
            }

            $this->confirmations[] = $this->module->t('Shipment updated.');

            return;
        }

        $created = $this->shipments->create($data, (int) ($this->context->employee->id ?? 0));

        if ($created <= 0) {
            $this->errors[] = $this->module->t('The shipment could not be created.');

            return;
        }

        $this->confirmations[] = $this->module->t('Shipment created as a draft. It holds no stock: only a committed receipt does.');
    }

    private function processShipmentStatus(): void
    {
        $id = (int) Tools::getValue('id_ts_stock_shipment');
        $status = (string) Tools::getValue('new_status');
        $shipment = $this->shipments->find($id);

        if ($shipment === null) {
            $this->errors[] = $this->module->t('This shipment does not exist.');

            return;
        }

        if (!ShipmentStatus::canTransition((string) $shipment['status'], $status)) {
            $this->errors[] = $this->module->t('This status change is not permitted from the current status.');

            return;
        }

        if ($status === ShipmentStatus::EXPECTED && $this->shipments->items($id, $this->langId()) === []) {
            $this->errors[] = $this->module->t('A shipment cannot be announced before it lists what is coming.');

            return;
        }

        if (!$this->shipments->changeStatus($id, $status)) {
            $this->errors[] = $this->module->t('The shipment status could not be updated.');

            return;
        }

        $this->confirmations[] = $this->module->t('Shipment status updated.');
    }

    private function processShipmentItem(): void
    {
        $idShipment = (int) Tools::getValue('id_ts_stock_shipment');
        $idItem = (int) Tools::getValue('id_ts_stock_shipment_item');
        $shipment = $this->shipments->find($idShipment);

        if ($shipment === null) {
            $this->errors[] = $this->module->t('This shipment does not exist.');

            return;
        }

        $data = [
            'id_ts_stock_shipment' => $idShipment,
            'id_ts_cooperative_product_offer' => (int) Tools::getValue('id_ts_cooperative_product_offer'),
            'expected_quantity' => (int) Tools::getValue('expected_quantity'),
            'supplier_lot_reference' => Tools::getValue('supplier_lot_reference'),
            'production_date' => Tools::getValue('production_date'),
            'expiry_date' => Tools::getValue('expiry_date'),
            'notes_internal' => Tools::getValue('item_notes'),
        ];

        $offer = $this->offers->find((int) $data['id_ts_cooperative_product_offer']);

        $errors = ReceivingValidator::validateShipmentItem($data, [
            'offer_exists' => $offer !== null,
            'offer_cooperative_id' => $offer === null ? 0 : (int) $offer['id_ts_cooperative'],
            'shipment_cooperative_id' => (int) $shipment['id_ts_cooperative'],
            'shipment_accepts_item_editing' => ShipmentStatus::acceptsItemEditing((string) $shipment['status']),
        ]);

        if ($errors !== []) {
            foreach ($errors as $error) {
                $this->errors[] = $this->module->t($error);
            }

            return;
        }

        $saved = $idItem > 0
            ? $this->shipments->updateItem($idItem, $data)
            : $this->shipments->createItem($data) > 0;

        if (!$saved) {
            $this->errors[] = $this->module->t('The shipment item could not be saved.');

            return;
        }

        $this->confirmations[] = $this->module->t('Shipment item saved. Nothing is stock until a receipt is committed.');
    }

    private function processDeleteItem(): void
    {
        $idItem = (int) Tools::getValue('id_ts_stock_shipment_item');
        $item = $this->shipments->findItem($idItem);

        if ($item === null) {
            $this->errors[] = $this->module->t('This shipment item does not exist.');

            return;
        }

        $shipment = $this->shipments->find((int) $item['id_ts_stock_shipment']);

        if ($shipment === null || !ShipmentStatus::acceptsItemEditing((string) $shipment['status'])) {
            $this->errors[] = $this->module->t('This shipment can no longer have its items changed.');

            return;
        }

        /* An item that has ever been counted stays: the receiving line names
           it, and the line is permanent. */
        if ($this->shipments->receivedForItem($idItem) > 0) {
            $this->errors[] = $this->module->t('This item has already been received and cannot be removed.');

            return;
        }

        if (!$this->shipments->deleteItem($idItem)) {
            $this->errors[] = $this->module->t('The shipment item could not be removed.');

            return;
        }

        $this->confirmations[] = $this->module->t('Shipment item removed.');
    }

    /* ═══════════════════════════ Receiving ═══════════════════════════ */

    private function processStartReceiving(): void
    {
        $result = $this->sessions->start(
            (int) Tools::getValue('id_ts_stock_shipment'),
            $this->operationKey('rcv'),
            (int) ($this->context->employee->id ?? 0),
            (string) Tools::getValue('notes_internal')
        );

        $this->report($result['status'], $result['errors'], $this->module->t('Receiving session started.'));
    }

    private function processCount(): void
    {
        $idSession = (int) Tools::getValue('id_ts_receiving_session');
        $idItem = (int) Tools::getValue('id_ts_stock_shipment_item');

        $result = $this->sessions->saveLine($idSession, $idItem, [
            'received_quantity' => (int) Tools::getValue('received_quantity'),
            'accepted_quantity' => (int) Tools::getValue('accepted_quantity'),
            'quarantined_quantity' => (int) Tools::getValue('quarantined_quantity'),
            'rejected_quantity' => (int) Tools::getValue('rejected_quantity'),
            'id_ts_storage_location_accepted' => (int) Tools::getValue('id_ts_storage_location_accepted'),
            'id_ts_storage_location_quarantine' => (int) Tools::getValue('id_ts_storage_location_quarantine'),
            'supplier_lot_reference_snapshot' => Tools::getValue('supplier_lot_reference_snapshot'),
            'production_date_snapshot' => Tools::getValue('production_date_snapshot'),
            'expiry_date_snapshot' => Tools::getValue('expiry_date_snapshot'),
            'notes_internal' => Tools::getValue('line_notes'),
        ]);

        $this->report($result['status'], $result['errors'], $this->module->t('Count saved. It is not stock until the receipt is committed.'));
    }

    private function processFinding(): void
    {
        $result = $this->sessions->addFinding((int) Tools::getValue('id_ts_receiving_line'), [
            'finding_code' => (string) Tools::getValue('finding_code'),
            'severity' => (string) Tools::getValue('severity'),
            'quantity_affected' => Tools::getValue('quantity_affected'),
            'description' => Tools::getValue('description'),
            'inspected_by_employee' => (int) ($this->context->employee->id ?? 0),
        ]);

        $this->report($result['status'], $result['errors'], $this->module->t('Finding recorded.'));
    }

    private function processInspection(): void
    {
        $result = $this->sessions->saveInspection(
            (int) Tools::getValue('id_ts_receiving_line'),
            [
                'status' => (string) Tools::getValue('inspection_status'),
                'overall_decision' => (string) Tools::getValue('overall_decision'),
                'notes_internal' => Tools::getValue('inspection_notes'),
            ],
            (int) ($this->context->employee->id ?? 0)
        );

        $this->report($result['status'], $result['errors'], $this->module->t('Inspection saved.'));
    }

    private function processSessionStatus(): void
    {
        $result = $this->sessions->changeStatus(
            (int) Tools::getValue('id_ts_receiving_session'),
            (string) Tools::getValue('new_status'),
            (int) ($this->context->employee->id ?? 0)
        );

        $this->report($result['status'], $result['errors'], $this->module->t('Receiving session updated.'));
    }

    /**
     * Commit the receipt.
     *
     * The only action on this page that writes to the ledger, and it says so:
     * the confirmation the operator sees before submitting states that stock
     * will be created and cannot be edited afterwards.
     */
    private function processCommit(): void
    {
        if (!Tools::getValue('commit_confirm')) {
            $this->errors[] = $this->module->t('Confirm that this receipt creates stock and cannot be edited afterwards.');

            return;
        }

        $result = $this->commits->commit(
            (int) Tools::getValue('id_ts_receiving_session'),
            ActorType::EMPLOYEE,
            (int) ($this->context->employee->id ?? 0)
        );

        switch ($result['status']) {
            case ReceivingCommitService::OK:
                $this->confirmations[] = sprintf(
                    $this->module->t('Receipt committed: %1$d batch(es) and %2$d receipt movement(s) created.'),
                    count($result['batches']),
                    count($result['movements'])
                );

                return;

            case ReceivingCommitService::ALREADY_COMMITTED:
                $this->confirmations[] = $this->module->t('This receipt was already committed. Nothing was posted twice.');

                return;

            case ReceivingCommitService::INSPECTION_REQUIRED:
                $this->errors[] = $this->module->t('Every counted line needs a completed quality inspection before the receipt can be committed.');
                break;

            case ReceivingCommitService::IDEMPOTENCY_CONFLICT:
                $this->errors[] = $this->module->t('A different receipt is already recorded under this session key.');
                break;
        }

        foreach ($result['errors'] as $error) {
            $this->errors[] = $this->module->t($error);
        }

        if ($result['errors'] === [] && $this->errors === []) {
            $this->errors[] = $this->module->t('The receipt could not be committed.');
        }
    }

    /* ═══════════════════════════ Reporting ═══════════════════════════ */

    /** @param string[] $errors */
    private function report(string $status, array $errors, string $success): void
    {
        if (in_array($status, [
            ReceivingSessionService::OK,
            ReceivingSessionService::ALREADY_STARTED,
        ], true)) {
            $this->confirmations[] = $status === ReceivingSessionService::ALREADY_STARTED
                ? $this->module->t('This operation was already recorded. Nothing was started twice.')
                : $success;

            return;
        }

        if ($status === ReceivingSessionService::IMMUTABLE) {
            $this->errors[] = $this->module->t('A committed receiving session is permanent and cannot be changed.');
        }

        foreach ($errors as $error) {
            $this->errors[] = $this->module->t($error);
        }

        if ($errors === []) {
            $this->errors[] = $this->module->t('The operation could not be completed.');
        }
    }

    /**
     * A stable key for one submitted operation.
     *
     * Derived from what the form asks for, so a double-submitted form produces
     * the SAME key and the second attempt is recognised as a retry rather than
     * starting a second session (ADR-082). A timestamp here would defeat the
     * whole mechanism.
     */
    private function operationKey(string $prefix): string
    {
        $material = [
            $prefix,
            (int) Tools::getValue('id_ts_stock_shipment'),
            (int) Tools::getValue('id_ts_receiving_session'),
            (string) Tools::getValue('form_nonce'),
        ];

        return strtoupper($prefix) . '-' . substr(hash('sha256', implode('|', $material)), 0, 40);
    }

    /* ═══════════════════════════ Context ═══════════════════════════ */

    /**
     * @param array<string, mixed> $data
     *
     * @return array<string, mixed>
     */
    private function shipmentContext(int $id, array $data): array
    {
        $point = (int) $data['id_ts_sales_point'] > 0
            ? $this->points->find((int) $data['id_ts_sales_point'])
            : null;

        $cooperativeExists = (int) $data['id_ts_cooperative'] > 0
            && $this->cooperativeExists((int) $data['id_ts_cooperative']);

        return [
            'id' => $id,
            'code_taken_by' => $this->shipments->idByCode((string) $data['code']),
            'cooperative_exists' => $cooperativeExists,
            'point_exists' => $point !== null,
            'point_can_store' => $point !== null && (int) $point['can_store_stock'] === 1,
            'point_archived' => $point !== null && (string) $point['status'] === 'archived',
        ];
    }

    private function cooperativeExists(int $id): bool
    {
        return (new \Twiza\Solidarity\Infrastructure\Persistence\CooperativeRepository())->find($id) !== null;
    }

    private function langId(): int
    {
        return (int) $this->context->language->id;
    }

    /* ═══════════════════════════ Rendering ═══════════════════════════ */

    private function renderPage(): string
    {
        $idLang = $this->langId();

        $filters = [
            'search' => trim((string) Tools::getValue('ts_search')),
            'cooperative' => (int) Tools::getValue('ts_cooperative'),
            'point' => (int) Tools::getValue('ts_point'),
            'status' => (string) Tools::getValue('ts_status'),
            'shipment_type' => (string) Tools::getValue('ts_type'),
        ];

        $shipments = $this->shipments->search($idLang, $filters);

        $view = null;
        $items = [];
        $sessions = [];
        $session = null;
        $lines = [];
        $readiness = [];

        $viewId = (int) Tools::getValue('view');
        $sessionId = (int) Tools::getValue('session');

        if ($viewId > 0) {
            $view = $this->shipments->find($viewId);

            if ($view !== null) {
                $items = $this->shipments->items($viewId, $idLang);
                $sessions = $this->receiving->searchSessions(['shipment' => $viewId]);
            }
        }

        if ($sessionId > 0) {
            $session = $this->receiving->findSession($sessionId);

            if ($session !== null) {
                $lines = $this->decorateLines($this->receiving->linesOfSession($sessionId, $idLang));
                $readiness = array_map([$this->module, 't'], $this->sessions->readinessProblems($sessionId));

                if ($view === null) {
                    $view = $this->shipments->find((int) $session['id_ts_stock_shipment']);
                    $items = $view === null ? [] : $this->shipments->items((int) $view['id_ts_stock_shipment'], $idLang);
                }
            }
        }

        $this->context->smarty->assign([
            /* THE CONTROLLER'S OWN TOKEN, never `$smarty.get.token`.
               A GET form must carry it as a field, and the request's echo
               of it is EMPTY whenever the page was not reached with one in
               the URL — which posts an empty token and drops the employee
               on the invalid-token page. */
            'ts_token' => $this->token,
            'ts_shipments' => $shipments,
            'ts_count' => count($shipments),
            'ts_filters' => $filters,
            'ts_statuses' => $this->options(ShipmentStatus::labels()),
            /* The rows were printing what the column stores — `expected`,
               `completed` — beside a picker already offering the Arabic
               word. Same source, so the two cannot drift. */
            'ts_shipment_status_labels' => $this->translated(ShipmentStatus::labels()),
            'ts_session_status_labels' => $this->translated(SessionStatus::labels()),
            'ts_types' => $this->options(ShipmentType::labels()),
            'ts_session_statuses' => $this->options(SessionStatus::labels()),
            'ts_decisions' => $this->options(InspectionDecision::labels()),
            'ts_finding_codes' => $this->options(FindingCode::labels()),
            'ts_severities' => $this->options(FindingSeverity::labels()),
            'ts_dispositions' => $this->options(DispositionType::labels()),
            'ts_cooperatives' => (new \Twiza\Solidarity\Infrastructure\Persistence\CooperativeRepository())
                ->search($idLang, []),
            'ts_points' => $this->points->search($idLang, []),
            'ts_offers' => $this->offers->search($idLang, []),
            'ts_view' => $view,
            'ts_items' => $items,
            'ts_sessions' => $sessions,
            'ts_session' => $session,
            'ts_lines' => $lines,
            'ts_readiness' => $readiness,
            'ts_can_commit' => $session !== null
                && (string) $session['status'] === SessionStatus::READY_TO_COMMIT,
            'ts_session_editable' => $session !== null
                && SessionStatus::isEditable((string) $session['status']),
            'ts_accepted_locations' => $view === null
                ? []
                : $this->locationsFor((int) $view['id_ts_sales_point'], ReceivingValidator::acceptedLocationTypes()),
            'ts_quarantine_locations' => $view === null
                ? []
                : $this->locationsFor((int) $view['id_ts_sales_point'], [LocationType::QUARANTINE]),
            'ts_form_nonce' => substr(hash('sha256', (string) $viewId . '|' . (string) $sessionId
                . '|' . (string) ($this->context->employee->id ?? 0)), 0, 16),
            'ts_link' => self::$currentIndex . '&token=' . $this->token,
        ]);

        return $this->context->smarty->fetch(
            _PS_MODULE_DIR_ . 'twizasolidarity/views/templates/admin/receiving.tpl'
        );
    }

    /**
     * Tell each line what the interface needs to show about it.
     *
     * @param array<int, array<string, mixed>> $lines
     *
     * @return array<int, array<string, mixed>>
     */
    private function decorateLines(array $lines): array
    {
        foreach ($lines as $index => $line) {
            $quantities = ReceivingValidator::deriveQuantities($line, (int) $line['expected_quantity']);

            $lines[$index]['derived'] = $quantities;
            $lines[$index]['balances'] = $quantities['accepted'] + $quantities['quarantined']
                + $quantities['rejected'] === $quantities['received'];
            $lines[$index]['suggested_decision'] = InspectionDecision::impliedBy(
                $quantities['received'],
                $quantities['accepted'],
                $quantities['quarantined'],
                $quantities['rejected']
            );
            $lines[$index]['inspection_complete'] = InspectionStatus::isComplete(
                (string) ($line['inspection_status'] ?? '')
            );

            $findings = [];

            if ((int) ($line['id_ts_quality_inspection'] ?? 0) > 0) {
                $findings = $this->receiving->findingsOf((int) $line['id_ts_quality_inspection']);
            }

            $lines[$index]['findings'] = $findings;
            $lines[$index]['has_critical'] = ReceivingValidator::hasCriticalFinding($findings);
        }

        return $lines;
    }

    /**
     * Storage locations of one sales point, restricted to the given types.
     *
     * @param string[] $types
     *
     * @return array<int, array<string, mixed>>
     */
    private function locationsFor(int $idPoint, array $types): array
    {
        $out = [];

        foreach ($this->points->locations($idPoint, $this->langId()) as $location) {
            if ((int) $location['active'] !== 1
                || !in_array((string) $location['location_type'], $types, true)) {
                continue;
            }

            $out[] = [
                'id_ts_storage_location' => (int) $location['id_ts_storage_location'],
                'label' => $location['code'] . ' (' . $location['location_type'] . ')',
            ];
        }

        return $out;
    }

    /**
     * @param array<string, string> $labels
     *
     * @return array<int, array{value:string, label:string}>
     */
    /**
     * The same labels, keyed by the value a row carries.
     *
     * `options()` builds the pairs a picker iterates; a row is drawing
     * ONE value and cannot iterate to find it. Same `labels()` source.
     *
     * @param array<string, string> $labels
     *
     * @return array<string, string>
     */
    private function translated(array $labels): array
    {
        $out = [];

        foreach ($labels as $value => $label) {
            $out[(string) $value] = $this->module->t($label);
        }

        return $out;
    }

    private function options(array $labels): array
    {
        $out = [];

        foreach ($labels as $value => $label) {
            $out[] = ['value' => $value, 'label' => $this->module->t($label)];
        }

        return $out;
    }
}
