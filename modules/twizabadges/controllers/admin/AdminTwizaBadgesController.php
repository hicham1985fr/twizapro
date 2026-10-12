<?php
/**
 * TWIZA Badges — Back Office: badges, what carries them, and who verified.
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  THE FOUR PRESTASHOP PERMISSIONS ARE USED TO SPLIT ONE JOB IN TWO.     │
 * │                                                                        │
 * │    add    — write the catalogue, and PUT a badge on something          │
 * │    edit   — VERIFY a claim, and withdraw that verification             │
 * │    delete — take a badge off something, or out of the catalogue        │
 * │                                                                        │
 * │  So an employee can be allowed to assign « تعاونية موثَّقة » without    │
 * │  being allowed to make it appear. Assigned, it is invisible; it is     │
 * │  the `edit` grant that publishes it. That is a two-person rule built   │
 * │  out of permission rows the shop already has, rather than a new table  │
 * │  of roles nobody would maintain.                                       │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * THIS SCREEN SHOWS NAMES, NOT IDS. « product 1137 » is a row a person cannot
 * recognise and cannot check — the same defect the destination column carried
 * on two other screens this month. Every assignment is resolved to what the
 * thing is actually called, in the employee's own language.
 *
 * No SQL here, no publication rule here. Every read goes through
 * `BadgeRepository`, every write through one of the three services, and
 * whether a customer sees something is `BadgePublication`'s answer alone.
 *
 * AND NOTHING ON THIS SCREEN SENDS ANYTHING. No cooperative is told that a
 * badge was assigned, verified or withdrawn; there is no notification path
 * in this module and none is added here.
 *
 * @license Proprietary
 */

declare(strict_types=1);

use Twiza\Badges\Application\BadgeAssignmentService;
use Twiza\Badges\Application\BadgeAttestationService;
use Twiza\Badges\Application\BadgeCatalogueService;
use Twiza\Badges\Application\BadgeDisplayService;
use Twiza\Badges\Application\BadgeFieldService;
use Twiza\Badges\Application\BadgeRequestService;
use Twiza\Badges\Domain\BadgeEntityType;
use Twiza\Badges\Domain\BadgeExpiry;
use Twiza\Badges\Domain\BadgeFieldType;
use Twiza\Badges\Domain\BadgeRequestStatus;
use Twiza\Badges\Extension\Providers;
use Twiza\Badges\Domain\BadgeIcon;
use Twiza\Badges\Domain\BadgePublication;
use Twiza\Badges\Domain\BadgeScope;
use Twiza\Badges\Domain\BadgeSemantics;
use Twiza\Badges\Domain\BadgeTone;
use Twiza\Badges\Infrastructure\BadgeRepository;
use Twiza\Badges\Infrastructure\FormLanguages;

if (!defined('_PS_VERSION_')) {
    exit;
}

class AdminTwizaBadgesController extends ModuleAdminController
{
    /** @var BadgeRepository */
    private $repository;

    /** @var BadgeCatalogueService */
    private $catalogue;

    /** @var BadgeAssignmentService */
    private $assignments;

    /** @var BadgeAttestationService */
    private $attestations;

    /** @var BadgeDisplayService */
    private $displayService;

    /** @var BadgeRequestService */
    private $requestService;

    /** @var BadgeFieldService */
    private $fieldService;

    public function __construct()
    {
        $this->bootstrap = true;
        /* The literal, not BadgeRepository::TABLE, and for the reason ADR-204
           records: `parent::__construct()` derives `$this->identifier` from
           this value, and the module autoloader is not registered until the
           parent has run — so naming a module class here is a hard 500. */
        $this->table = 'ts_badge';
        $this->lang = false;
        parent::__construct();

        $this->repository = new BadgeRepository();
        $this->catalogue = new BadgeCatalogueService();
        $this->assignments = new BadgeAssignmentService();
        $this->attestations = new BadgeAttestationService();
        $this->displayService = new BadgeDisplayService();
        $this->requestService = new BadgeRequestService();
        $this->fieldService = new BadgeFieldService();
    }

    public function initContent()
    {
        /* A file a partner sent with its request: a GET, because it reads
           and changes nothing; the screen's own permission to look. */
        if ((int) Tools::getValue('ts_request_file') > 0) {
            $this->sendRequestFile((int) Tools::getValue('ts_request_file'), (int) Tools::getValue('ts_field'));
        }

        $this->handleActions();

        $idLang = (int) $this->context->language->id;

        /* Les langues ACTIVES pour le FORMULAIRE aussi, désormais. On y
           offrait toutes les langues installées, pour préparer le nom d'une
           langue pas encore ouverte ; le propriétaire a demandé le 2026-10-02
           qu'aucune case anglaise ne reste (« قم بحذف خانات الإنجليزية من كل
           واجهات الموديل »). Un nom anglais déjà enregistré n'est pas effacé :
           l'enregistrement ne réécrit que les langues postées. */
        $languages = FormLanguages::active();

        /* Les langues ACTIVES seulement pour l'AVERTISSEMENT. L'anglais est
           installé et éteint sur cette boutique, et « Aucun nom en : en »
           s'affichait sur les dix vignettes — un manque que personne ne peut
           voir, répété dix fois, qui apprend à ignorer l'encadré jaune où
           tiendra un jour un manque réel. */
        $publicLanguages = Language::getLanguages(true);

        $catalogue = $this->catalogue->catalogue($idLang);

        foreach ($catalogue as &$badge) {
            $badge['scope_types'] = BadgeScope::typesOf((int) $badge['entity_scope']);
            /* The class the stylesheet defines, never the stored value: an
               unknown tone falls back rather than emitting itself into
               markup as a class nothing draws. */
            $badge['tone_class'] = BadgeTone::cssModifier((string) $badge['display_tone']);
            $badge['icon_class'] = BadgeIcon::cssModifier((string) $badge['display_icon']);
            $badge['translations'] = $this->repository->translationsFor((int) $badge['id_ts_badge']);
            /* The screen must show which languages are still missing: a badge
               with no Arabic name simply does not render on the Arabic site,
               and an absence is not something anybody notices by itself. */
            $badge['missing_languages'] = [];

            foreach ($publicLanguages as $language) {
                if (!isset($badge['translations'][(int) $language['id_lang']])) {
                    $badge['missing_languages'][] = (string) $language['iso_code'];
                }
            }
        }
        unset($badge);

        $this->context->smarty->assign([
            'ts_badges' => $catalogue,
            'ts_assignments' => $this->assignmentRows($idLang),
            /* ADR-327 §2 — what ends soon, or has ended, wherever it sits. */
            'ts_ending' => $this->endingRows($idLang),
            'ts_warning_days' => BadgeExpiry::WARNING_DAYS,
            'ts_categories' => Category::getSimpleCategories($idLang),
            'ts_today' => date('Y-m-d'),
            'ts_languages' => $languages,
            'ts_entity_types' => BadgeEntityType::all(),
            'ts_entity_type_labels' => $this->entityTypeLabels(),
            'ts_scope_bits' => BadgeScope::bits(),
            'ts_semantics' => $this->translated(BadgeSemantics::labels()),
            'ts_tones' => $this->translated(BadgeTone::labels()),
            'ts_icons' => $this->translated(BadgeIcon::labels()),
            'ts_statuses' => $this->translated(BadgePublication::labels()),
            'ts_edit' => $this->editedBadge(),
            /* 2026-10-11 — what partners asked for, and each badge's request form. */
            'ts_requests' => $this->requestRows($idLang, [BadgeRequestStatus::PENDING], 100),
            'ts_requests_decided' => $this->requestRows($idLang, [BadgeRequestStatus::APPROVED, BadgeRequestStatus::REFUSED, BadgeRequestStatus::WITHDRAWN], 30),
            'ts_request_states' => $this->translated(BadgeRequestStatus::labels()),
            'ts_field_types' => $this->translated(BadgeFieldType::labels()),
            'ts_boxes' => (int) Tools::getValue('ts_edit_badge') > 0 ? $this->fieldService->boxesOf((int) Tools::getValue('ts_edit_badge'), $idLang) : [],
            /* Three separate answers, because they authorise three different
               acts and the template must not collapse them into one. */
            'ts_can_assign' => $this->access('add'),
            'ts_can_verify' => $this->access('edit'),
            'ts_can_remove' => $this->access('delete'),
            'ts_form_action' => self::$currentIndex . '&token=' . $this->token,
            'ts_token' => $this->token,
        ]);

        $this->content .= $this->context->smarty->fetch(
            _PS_MODULE_DIR_ . 'twizabadges/views/templates/admin/badges.tpl'
        );

        parent::initContent();
    }

    /**
     * Every assignment, with what it sits on CALLED BY ITS NAME and what a
     * customer currently makes of it.
     *
     * The names are fetched one query per entity type rather than one per
     * row: three statements for a hundred assignments.
     *
     * @return array<int, array<string, mixed>>
     */
    private function assignmentRows(int $idLang): array
    {
        $rows = $this->repository->recentAssignments('', $idLang, 200);
        $byType = [];

        foreach ($rows as $row) {
            $byType[(string) $row['entity_type']][] = (int) $row['entity_id'];
        }

        $labels = [];

        foreach ($byType as $type => $ids) {
            $labels[$type] = $this->repository->labelsFor((string) $type, $ids, $idLang);
        }

        $statuses = BadgePublication::labels();

        /* The status is STAMPED by the display service, not worked out here.
           Reading the attestation columns into the shape 
           expects is three lines, and three lines copied into a controller is
           how a second interpretation of the same rule is born. */
        $rows = $this->displayService->stamp($rows);

        foreach ($rows as &$row) {
            $type = (string) $row['entity_type'];
            $id = (int) $row['entity_id'];

            /* A missing label means the thing itself is gone — which is a
               state worth SEEING rather than a blank cell, so it says so. */
            $row['entity_label'] = $labels[$type][$id]
                ?? $this->module->t('This no longer exists');
            $row['entity_exists'] = isset($labels[$type][$id]);

            $row['status_label'] = $this->module->t($statuses[$row['status']] ?? $row['status']);
            $row['is_claim'] = BadgeSemantics::requiresAttestation((string) $row['semantics']);
            $row['has_live_attestation'] = $row['id_ts_badge_attestation'] !== null
                && ($row['withdrawn_at'] === null || $row['withdrawn_at'] === '');
            /* Offered only when it is actually possible: an assignment that
               has ever been attested is kept, and withdrawal is the way. */
            $row['can_unassign'] = $this->repository
                ->countAttestations((int) $row['id_ts_badge_assignment']) === 0;
        }
        unset($row);

        return $rows;
    }

    /**
     * ADR-327 §2 — every live verification ending within WARNING_DAYS, or
     * already ended, soonest first, with what carries it called by its name.
     * Not limited to the latest assignments: a partner's certificate may be
     * a year old and still the one about to lapse.
     *
     * @return array<int, array<string, mixed>>
     */
    private function endingRows(int $idLang): array
    {
        $now = date('Y-m-d H:i:s');
        $rows = $this->repository->attestationsEndingBefore(BadgeExpiry::warnFrom($now), $idLang);
        $byType = [];

        foreach ($rows as $row) {
            $byType[(string) $row['entity_type']][] = (int) $row['entity_id'];
        }

        $labels = [];

        foreach ($byType as $type => $ids) {
            $labels[$type] = $this->repository->labelsFor((string) $type, $ids, $idLang);
        }

        $types = $this->entityTypeLabels();

        foreach ($rows as &$row) {
            $type = (string) $row['entity_type'];
            $row['entity_label'] = $labels[$type][(int) $row['entity_id']] ?? $this->module->t('This no longer exists');
            $row['entity_type_label'] = $types[$type] ?? $type;
            $row['expiry_state'] = BadgeExpiry::state((string) $row['expires_at'], $now);
            $row['days_left'] = BadgeExpiry::daysLeft((string) $row['expires_at'], $now);
            $row['expires_on'] = substr((string) $row['expires_at'], 0, 10);
        }
        unset($row);

        return $rows;
    }

    /**
     * The badge being edited, if the URL names one.
     *
     * @return array<string, mixed>|null
     */
    private function editedBadge(): ?array
    {
        $id = (int) Tools::getValue('ts_edit_badge');

        if ($id < 1) {
            return null;
        }

        $badge = $this->catalogue->byId($id);

        if ($badge === null) {
            return null;
        }

        $badge['translations'] = $this->catalogue->translationsFor($id);
        $badge['scope_types'] = BadgeScope::typesOf((int) $badge['entity_scope']);

        return $badge;
    }

    /**
     * The actions, and nothing else. POST only.
     *
     * A GET that verified a claim would be triggered by a browser prefetching
     * a link, and a certification would publish itself because somebody
     * hovered over a button.
     */
    private function handleActions(): void
    {
        if (!Tools::isSubmit('submitTsBadgeAction') || $_SERVER['REQUEST_METHOD'] !== 'POST') {
            return;
        }

        /* From the session, never the form. A posted employee id would let one
           person sign a verification in another's name, and the attestation is
           the one row on this screen whose whole value is whose name is on it. */
        $employee = (int) $this->context->employee->id;
        $action = (string) Tools::getValue('ts_action');
        $id = (int) Tools::getValue('ts_id');

        $needs = [
            'save_badge' => 'add',
            'toggle_badge' => 'add',
            'assign' => 'add',
            'attest' => 'edit',
            /* ADR-327 §2 — renewing a certificate is verifying it again. */
            'renew' => 'edit',
            'withdraw' => 'edit',
            'delete_badge' => 'delete',
            'unassign' => 'delete',
            /* 2026-10-11 — the request form is part of the catalogue; granting
               a request is verifying it. */
            'save_field' => 'add',
            'remove_field' => 'delete',
            'approve_request' => 'edit',
            'refuse_request' => 'edit',
        ];

        if (!isset($needs[$action])) {
            $this->errors[] = $this->module->t('That action is not available.');

            return;
        }

        if (!$this->access($needs[$action])) {
            $this->errors[] = $needs[$action] === 'edit'
                ? $this->module->t('You may assign badges, but not verify what they claim.')
                : $this->module->t('You do not have permission to do that here.');

            return;
        }

        switch ($action) {
            case 'save_badge':
                $result = $this->saveBadge($id, $employee);
                break;

            case 'toggle_badge':
                $badge = $this->catalogue->byId($id);
                $result = $badge === null
                    ? ['ok' => false, 'message' => $this->module->t('That badge no longer exists.')]
                    : $this->catalogue->setActive($id, (int) $badge['active'] !== 1, $employee);
                break;

            case 'delete_badge':
                $result = $this->catalogue->delete($id);
                break;

            case 'assign':
                $result = $this->assignments->assign(
                    (int) Tools::getValue('ts_id_badge'),
                    (string) Tools::getValue('ts_entity_type'),
                    (int) Tools::getValue('ts_entity_id'),
                    (string) Tools::getValue('ts_note'),
                    $employee
                );
                break;

            case 'unassign':
                $result = $this->assignments->remove($id);
                break;

            case 'save_field':
                $result = $this->saveField($id);
                break;

            case 'remove_field':
                $result = $this->fieldService->remove($id);
                break;

            case 'approve_request':
                $result = $this->requestService->approve($id, $employee,
                    (string) Tools::getValue('ts_evidence'), (string) Tools::getValue('ts_expires_on'), (string) Tools::getValue('ts_note'));
                break;

            case 'refuse_request':
                $result = $this->requestService->refuse($id, $employee, (string) Tools::getValue('ts_reason'));
                break;

            case 'renew':
                $expires = trim((string) Tools::getValue('ts_expires_at'));
                $result = $this->attestations->renew(
                    $id,
                    (string) Tools::getValue('ts_basis'),
                    (string) Tools::getValue('ts_evidence'),
                    $expires === '' ? null : $expires . ' 23:59:59',
                    $employee
                );
                break;

            case 'attest':
                $expires = trim((string) Tools::getValue('ts_expires_at'));
                $result = $this->attestations->approve(
                    $id,
                    (string) Tools::getValue('ts_basis'),
                    (string) Tools::getValue('ts_evidence'),
                    /* A date input gives a day; the rule compares datetimes,
                       so the certificate is good to the END of the day it
                       names rather than expiring at breakfast. */
                    $expires === '' ? null : $expires . ' 23:59:59',
                    $employee
                );
                break;

            default:
                $result = $this->attestations->withdraw(
                    $id, (string) Tools::getValue('ts_reason'), $employee);
                break;
        }

        /* THROUGH THE TRANSLATOR, like the counter does. A service message is
           the only sentence on this screen written outside a template, and
           leaving it raw is how an Arabic screen answers in English. Every
           one of them is a WHOLE sentence with nothing spliced into it, so
           the catalogue can key on it — the code, the kind and the count that
           used to sit inside these sentences are all already on the screen. */
        if (!empty($result['ok'])) {
            $this->confirmations[] = isset($result['message'])
                ? $this->module->t((string) $result['message'])
                : $this->module->t('Done.');

            return;
        }

        $this->errors[] = isset($result['message'])
            ? $this->module->t((string) $result['message'])
            : $this->module->t('That action could not be completed.');
    }

    /**
     * Create or save one badge from the form.
     *
     * @return array<string, mixed>
     */
    private function saveBadge(int $id, int $employee): array
    {
        $types = (array) Tools::getValue('ts_scope', []);
        $translations = [];

        /* The languages the form drew — the ACTIVE ones. Saving a badge
           rewrites only those; a new badge also gets the hidden ones,
           carrying the default language's name (FormLanguages). */
        foreach (FormLanguages::activeIds() as $idLang) {
            $translations[$idLang] = [
                'name' => (string) Tools::getValue('ts_name_' . $idLang, ''),
                'short_description' => (string) Tools::getValue('ts_description_' . $idLang, ''),
                /* 2026-10-12 — the institution's short name on the medal. */
                'institution' => (string) Tools::getValue('ts_institution_' . $idLang, ''),
            ];
        }

        if ($id <= 0) {
            $translations = FormLanguages::completeNewRecord(
                $translations, (int) Configuration::get('PS_LANG_DEFAULT'));
        }

        $input = [
            'code' => (string) Tools::getValue('ts_code'),
            'entity_scope' => BadgeScope::of(array_map('strval', $types)),
            'semantics' => (string) Tools::getValue('ts_semantics'),
            'display_tone' => (string) Tools::getValue('ts_tone'),
            'display_icon' => (string) Tools::getValue('ts_icon'),
            'position' => (int) Tools::getValue('ts_position'),
            'active' => (bool) Tools::getValue('ts_active'),
            /* ADR-327 §4 — only a holder may supply a product carrying it. */
            'gates_suppliers' => (bool) Tools::getValue('ts_gates_suppliers'),
            /* ADR-327 §4 — tips the allocation, within a near-tie band. */
            'allocation_preference' => (bool) Tools::getValue('ts_allocation_preference'),
            'preference_category' => (int) Tools::getValue('ts_preference_category'),
            /* 2026-10-11 — a partner may ask for it from its space. */
            'requestable' => (bool) Tools::getValue('ts_requestable'),
            /* 2026-10-12 — issued by an institution: a medal on the product's photo. */
            'institutional' => (bool) Tools::getValue('ts_institutional'),
            'translations' => $translations,
        ];

        return $id > 0
            ? $this->catalogue->update($id, $input, $employee)
            : $this->catalogue->create($input, $employee);
    }

    /**
     * One box of a badge's request form, from its form.
     *
     * @return array<string, mixed>
     */
    private function saveField(int $idField): array
    {
        $translations = [];

        foreach (FormLanguages::activeIds() as $idLang) {
            $translations[$idLang] = [
                'label' => (string) Tools::getValue('ts_field_label_' . $idLang, ''),
                'help' => (string) Tools::getValue('ts_field_help_' . $idLang, ''),
                'choices' => (string) Tools::getValue('ts_field_choices_' . $idLang, ''),
            ];
        }

        return $this->fieldService->save($idField, (int) Tools::getValue('ts_edit_badge'), [
            'field_type' => (string) Tools::getValue('ts_field_type'),
            'required' => (bool) Tools::getValue('ts_field_required'),
            'position' => (int) Tools::getValue('ts_field_position'),
        ], $translations);
    }

    /**
     * Partners' requests, each with who asked CALLED BY ITS NAME.
     *
     * @param string[] $statuses
     *
     * @return array<int, array<string, mixed>>
     */
    private function requestRows(int $idLang, array $statuses, int $limit): array
    {
        $rows = $this->requestService->list($idLang, '', 0, $statuses, $limit);
        $byType = [];

        foreach ($rows as $row) {
            $byType[(string) $row['entity_type']][] = (int) $row['entity_id'];
        }

        $labels = [];

        foreach ($byType as $type => $ids) {
            $labels[$type] = Providers::labels((string) $type, $ids, $idLang);
        }

        foreach ($rows as &$row) {
            $row['holder_label'] = $labels[(string) $row['entity_type']][(int) $row['entity_id']]
                ?? $this->module->t('This no longer exists');
        }
        unset($row);

        return $rows;
    }

    /** Streams a file a partner sent, as an attachment, or answers 404. */
    private function sendRequestFile(int $idRequest, int $idField): void
    {
        $file = $this->requestService->file($idRequest, $idField);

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
        /* Always an attachment: a file a partner sent must never render in
           the back office's origin. */
        header('Content-Disposition: attachment; filename="' . $name . '"; filename*=UTF-8\'\'' . rawurlencode($name));
        header('X-Content-Type-Options: nosniff');
        header('Cache-Control: private, no-store');
        readfile($file['path']);
        exit;
    }

    /** @return array<string, string> */
    private function entityTypeLabels(): array
    {
        return [
            BadgeEntityType::PRODUCT => $this->module->t('Product'),
            BadgeEntityType::COOPERATIVE => $this->module->t('Cooperative'),
            BadgeEntityType::CATEGORY => $this->module->t('Category'),
        ];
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

    public function setMedia($isNewTheme = false)
    {
        parent::setMedia($isNewTheme);
        $this->addCSS($this->module->assetUri('views/css/admin.css'));
    }
}
