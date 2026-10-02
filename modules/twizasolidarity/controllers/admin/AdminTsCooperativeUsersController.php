<?php
/**
 * TWIZA Solidarity — the only place a cooperative membership is created.
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  AN EMPLOYEE SCREEN. NOTHING A COOPERATIVE CAN REACH.                   │
 * │                                                                         │
 * │  SSP-1 ships no cooperative-facing page at all. This tab exists so      │
 * │  that when one arrives there is already a governed way to say who may   │
 * │  open it — and, more importantly, a governed way to take that away.     │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * WHAT THIS CONTROLLER DELIBERATELY DOES NOT DO
 *
 * It does not search customers by email, suggest matches, or offer to link a
 * cooperative to "the customer that looks right". Mapping is explicit: an
 * employee types a customer id, and the service refuses if it does not exist.
 * Every convenience here would be a heuristic, and a heuristic that grants
 * access to the wrong person is indistinguishable from a breach.
 *
 * `$this->table` IS A LITERAL, AND ASSIGNED BEFORE THE PARENT
 *
 * `AdminControllerCore::__construct()` derives `$this->identifier` from it, so
 * the assignment must happen first — and before the parent runs, the module
 * autoloader is not registered, so naming a module class on that line throws
 * `ClassNotFoundError` and turns the tab into a hard 500 (ADR-204). The value
 * is `configuration` because this screen renders a view rather than a core
 * list, exactly as `AdminTsCooperatives` does.
 *
 * @license Proprietary
 */

use Twiza\Solidarity\Application\Access\CooperativeInvitationService;
use Twiza\Solidarity\Application\Access\CooperativeMembershipService;
use Twiza\Solidarity\Domain\Access\CooperativeRole;
use Twiza\Solidarity\Infrastructure\Persistence\CooperativeRepository;
use Twiza\Solidarity\Infrastructure\Persistence\CooperativeUserRepository;
use Twiza\Solidarity\Infrastructure\Persistence\SspAuditRepository;

if (!defined('_PS_VERSION_')) {
    exit;
}

class AdminTsCooperativeUsersController extends ModuleAdminController
{
    /** @var CooperativeUserRepository|null */
    private $users;

    /** @var CooperativeRepository|null */
    private $cooperatives;

    /** @var SspAuditRepository|null */
    private $audit;

    public function __construct()
    {
        $this->bootstrap = true;
        $this->display = 'view';

        /* See the header. A literal, before the parent, deliberately. */
        $this->table = 'configuration';
        $this->lang = false;

        parent::__construct();

        $this->users = new CooperativeUserRepository();
        $this->cooperatives = new CooperativeRepository();
        $this->audit = new SspAuditRepository();
        $this->meta_title = $this->module->t('Cooperative accounts');
    }

    /** How many memberships one page of the list holds. */
    private const PAGE_SIZE = 50;

    public function initPageHeaderToolbar()
    {
        /* `display = 'view'` titles the page after the ACTION it performs —
           the heading read "Afficher". The screen names itself. */
        $this->page_header_toolbar_title = $this->module->t('Cooperative accounts');

        $this->page_header_toolbar_btn = [];
        parent::initPageHeaderToolbar();
    }

    public function initToolbar()
    {
        $this->toolbar_btn = [];
    }

    /* ═══════════════════════════ Actions ═══════════════════════════ */

    public function setMedia($isNewTheme = false)
    {
        parent::setMedia($isNewTheme);

        /* This screen's template carries the module's ts-* classes and never
           loaded the stylesheet that defines them, so its badges rendered as
           plain grey text with nothing to separate one state from another. */
        $this->addCSS($this->module->assetUri('views/css/admin.css'));
    }

    public function postProcess()
    {
        $isWrite = Tools::isSubmit('submitTsMembershipGrant')
            || Tools::isSubmit('submitTsMembershipRevoke')
            || Tools::isSubmit('submitTsMembershipRole')
            || Tools::isSubmit('submitTsMembershipInvite');

        if ($isWrite) {
            if (!$this->viewAccess() || !$this->access('edit')) {
                $this->errors[] = $this->module->t('You do not have permission to edit this.');

                return parent::postProcess();
            }

            if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
                $this->errors[] = $this->module->t('This action requires a POST request.');

                return parent::postProcess();
            }

            /* The signed-in employee, from the admin context. Never from the
               form — a request-supplied employee id would make the one
               attribution this whole table depends on forgeable. */
            if ($this->employeeId() < 1) {
                $this->errors[] = $this->module->t('No signed-in employee. Sign in again.');

                return parent::postProcess();
            }
        }

        if (Tools::isSubmit('submitTsMembershipGrant')) {
            $this->processTsMembershipGrant();
        } elseif (Tools::isSubmit('submitTsMembershipRevoke')) {
            $this->processTsMembershipRevoke();
        } elseif (Tools::isSubmit('submitTsMembershipRole')) {
            $this->processTsMembershipRole();
        } elseif (Tools::isSubmit('submitTsMembershipInvite')) {
            $this->processTsMembershipInvite();
        }

        return parent::postProcess();
    }

    /**
     * Send one cooperative its first sign-in.
     *
     * The employee id comes from the admin context, never the form — same
     * reason as every other write on this screen. The address does come from
     * the form, because nothing in the module knows it: all 196 cooperative
     * records carry an empty `email` column.
     */
    private function processTsMembershipInvite(): void
    {
        $service = new CooperativeInvitationService();

        $result = $service->invite(
            (int) Tools::getValue('invite_id_ts_cooperative'),
            (string) Tools::getValue('invite_email', ''),
            (string) Tools::getValue('invite_firstname', ''),
            (string) Tools::getValue('invite_lastname', ''),
            $this->employeeId()
        );

        if (!$result['ok']) {
            $this->errors[] = $this->module->t($result['message']);

            return;
        }

        $this->confirmations[] = $this->module->t('Invitation sent. The cooperative chooses its own password from the link.');
    }

    private function processTsMembershipGrant(): void
    {
        $service = new CooperativeMembershipService();

        $result = $service->grant(
            (int) Tools::getValue('id_customer'),
            (int) Tools::getValue('id_ts_cooperative'),
            (string) Tools::getValue('role', CooperativeRole::default()),
            $this->employeeId(),
            (string) Tools::getValue('note', '')
        );

        if (!$result['ok']) {
            $this->errors[] = $this->module->t((string) $result['error']);

            return;
        }

        $this->confirmations[] = $this->module->t('Access granted.');
    }

    private function processTsMembershipRevoke(): void
    {
        $service = new CooperativeMembershipService();

        $result = $service->revoke(
            (int) Tools::getValue('id_customer'),
            (int) Tools::getValue('id_ts_cooperative'),
            $this->employeeId(),
            (string) Tools::getValue('revoke_reason', '')
        );

        if (!$result['ok']) {
            $this->errors[] = $this->module->t((string) $result['error']);

            return;
        }

        $this->confirmations[] = $this->module->t('Access revoked.');
    }

    private function processTsMembershipRole(): void
    {
        $service = new CooperativeMembershipService();

        $result = $service->changeRole(
            (int) Tools::getValue('id_customer'),
            (int) Tools::getValue('id_ts_cooperative'),
            (string) Tools::getValue('role', ''),
            $this->employeeId()
        );

        if (!$result['ok']) {
            $this->errors[] = $this->module->t((string) $result['error']);

            return;
        }

        $this->confirmations[] = $this->module->t('Role changed.');
    }

    /**
     * The screen's URL with the membership filters kept, ready for a page.
     *
     * @param array<string, mixed> $filters
     */
    private function memberPageUrl(array $filters): string
    {
        $url = self::$currentIndex . '&token=' . $this->token;

        foreach ($filters as $key => $value) {
            if ($value === '' || $value === null || $value === false || $value === 0) {
                continue;
            }

            $url .= '&filter_' . $key . '=' . urlencode((string) $value);
        }

        return $url;
    }

    /* ═══════════════════════════ View ═══════════════════════════ */

    public function renderView()
    {
        /* One hundred and ninety-six memberships arrived in one table, under
           a hidden cap of two hundred that would have truncated silently on
           the day a two-hundred-and-first was granted. */
        $filters = [
            'cooperative' => trim((string) Tools::getValue('filter_cooperative')),
            'id_customer' => (int) Tools::getValue('filter_customer'),
            'state' => (string) Tools::getValue('filter_state'),
        ];

        $total = $this->users->countForAdministration($filters);
        $pageCount = max(1, (int) ceil($total / self::PAGE_SIZE));
        $page = min($pageCount, max(1, (int) Tools::getValue('member_page', 1)));

        $memberships = $this->users->listForAdministration(
            $filters,
            self::PAGE_SIZE,
            ($page - 1) * self::PAGE_SIZE
        );
        $roleLabels = CooperativeRole::labels();

        $rows = [];

        foreach ($memberships as $row) {
            $rows[] = [
                'id' => (int) $row['id_ts_cooperative_user'],
                'id_customer' => (int) $row['id_customer'],
                'id_cooperative' => (int) $row['id_ts_cooperative'],
                'cooperative_code' => (string) ($row['cooperative_code'] ?? ''),
                'cooperative_name' => (string) ($row['cooperative_name'] ?? ''),
                'role' => (string) $row['role'],
                'role_label' => $this->module->t($roleLabels[(string) $row['role']] ?? 'Unknown'),
                'active' => (int) $row['active'] === 1 && $row['revoked_at'] === null,
                'granted_at' => (string) $row['granted_at'],
                'granted_by' => (int) $row['granted_by_employee'],
                /* An employee number is not an answer to "who did this?". */
                'granted_by_name' => trim(((string) ($row['employee_firstname'] ?? ''))
                    . ' ' . ((string) ($row['employee_lastname'] ?? ''))),
                /* The address IS the account this screen exists to hand over. */
                'customer_email' => (string) ($row['customer_email'] ?? ''),
                'customer_name' => trim(((string) ($row['customer_firstname'] ?? ''))
                    . ' ' . ((string) ($row['customer_lastname'] ?? ''))),
                'customer_active' => (int) ($row['customer_active'] ?? 0) === 1,
                'revoked_at' => (string) ($row['revoked_at'] ?? ''),
                'revoke_reason' => (string) ($row['revoke_reason'] ?? ''),
                /* Reachable is not the same question as resolves. A membership
                   can resolve perfectly and still point at an address nothing
                   can deliver to — which is what 194 of the 196 rows on this
                   screen did while the header called them accounts. */
                'reachable' => (int) ($row['customer_active'] ?? 0) === 1
                    && !CooperativeUserRepository::isUnroutable((string) ($row['customer_email'] ?? '')),
                /* Why this membership would not resolve today, if it would not.
                   The support question is always "they say they cannot get in",
                   and the answer is nearly always one of these three. */
                'resolves' => (int) $row['active'] === 1
                    && $row['revoked_at'] === null
                    && (int) ($row['cooperative_active'] ?? 0) === 1
                    && (string) ($row['cooperative_status'] ?? '') === 'approved'
                    && (string) ($row['cooperative_verification'] ?? '') === 'verified',
            ];
        }

        $this->context->smarty->assign([
            /* THE CONTROLLER'S OWN TOKEN, never `$smarty.get.token`.
               A GET form must carry it as a field, and the request's echo
               of it is EMPTY whenever the page was not reached with one in
               the URL — which posts an empty token and drops the employee
               on the invalid-token page. */
            'ts_token' => $this->token,
            'ts_memberships' => $rows,
            'ts_member_total' => $total,
            'ts_member_shown' => count($rows),
            'ts_member_page' => $page,
            'ts_member_pages' => $pageCount,
            'ts_member_page_size' => self::PAGE_SIZE,
            'ts_member_filters' => $filters,
            'ts_member_page_url' => $this->memberPageUrl($filters),
            'ts_cooperatives' => $this->cooperatives->search(
                (int) Configuration::get('PS_LANG_DEFAULT'), ['status' => 'approved']),
            'ts_roles' => array_map(function (string $label): string {
                return $this->module->t($label);
            }, $roleLabels),
            'ts_default_role' => CooperativeRole::default(),
            'ts_audit_events' => $this->audit->listForAdministration(25),
            'ts_audit_total' => $this->audit->count(),
            'ts_audit_denied' => $this->audit->countDenied(),
            'ts_active_count' => $this->users->countActive(),
            'ts_total_count' => $this->users->countAll(),
            /* The number the header used to imply and never showed. */
            'ts_reachable_count' => $this->users->countReachable(),
            'ts_lookup' => $this->lookup(),
            'ts_can_edit' => (bool) $this->access('edit'),
            'ts_form_action' => self::$currentIndex . '&token=' . $this->token,
        ]);

        return $this->context->smarty->fetch(
            _PS_MODULE_DIR_ . 'twizasolidarity/views/templates/admin/cooperativeusers.tpl');
    }

    /**
     * Show an employee who they are about to give access to, before they do.
     *
     * A membership is created from a customer id typed into a box, and a typo
     * in that box gives a stranger the run of a cooperative's commercial terms.
     * So the id can be looked up first: this returns the identity behind it and
     * whatever membership it already has.
     *
     * Read-only. It runs on a GET, writes nothing, and is deliberately NOT a
     * search by name or email — searching invites picking the plausible match,
     * and the mapping must stay explicit (ADR-210, SSP-2 §18).
     *
     * @return array<string, mixed>|null
     */
    private function lookup(): ?array
    {
        $id = (int) Tools::getValue('ts_lookup_customer', 0);

        if ($id < 1) {
            return null;
        }

        $customer = new Customer($id);

        if (!Validate::isLoadedObject($customer) || (int) $customer->deleted === 1) {
            return ['id' => $id, 'found' => false];
        }

        $existing = $this->users->activeMembershipOf($id);

        return [
            'id' => $id,
            'found' => true,
            /* Name and email, because an employee about to grant access needs
               to recognise the person. No password field is read, and the
               object's own hash is never assigned to the template. */
            'name' => trim($customer->firstname . ' ' . $customer->lastname),
            'email' => $customer->email,
            'active' => (bool) $customer->active,
            'has_active_membership' => $existing !== null,
            'membership_cooperative' => $existing === null
                ? '' : (string) ($existing['cooperative_code'] ?? '') . ' — ' . (string) ($existing['cooperative_name'] ?? ''),
            'membership_role' => $existing === null ? '' : (string) $existing['role'],
        ];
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
}
