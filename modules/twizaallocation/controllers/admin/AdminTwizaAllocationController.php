<?php
/**
 * TWIZA Allocation — « Répartiteur équitable »: the criteria, then the observed opportunities.
 *
 * The panel moved here from the TWIZA diagnostics screen with the allocator
 * (ADR-343), unchanged: the most recent real opportunities, which partners
 * could have served each one, and why each other could not.
 *
 * @license Proprietary
 */

declare(strict_types=1);

use Twiza\Allocation\Application\Allocation\AllocationOpportunityObserver;
use Twiza\Allocation\Application\Allocation\PolicyDescription;
use Twiza\Allocation\Domain\Allocation\ObservationMode;
use Twiza\Allocation\Infrastructure\Persistence\AllocationOpportunityRepository;

if (!defined('_PS_VERSION_')) {
    exit;
}

class AdminTwizaAllocationController extends ModuleAdminController
{
    public function __construct()
    {
        $this->bootstrap = true;
        /* The LITERAL: parent::__construct() runs before the module autoloader. */
        $this->table = 'ts_allocation_opportunity';
        $this->lang = false;
        parent::__construct();
    }

    public function setMedia($isNewTheme = false)
    {
        parent::setMedia($isNewTheme);
        /* The contrast fixes for this screen only (.ts-alloc). */
        $this->addCSS(_MODULE_DIR_ . 'twizaallocation/views/css/admin.css');
    }

    public function initContent()
    {
        /* The criteria and their state — read from the policy that decides
           (PolicyDescription), never written in the template. */
        $criteria = (new PolicyDescription())->describe();
        $criteria['pilot_text'] = implode(', ', array_map('intval', $criteria['settings']['pilot_ids']));

        $this->context->smarty->assign([
            'ts_criteria' => $criteria,
            'ts_opportunities' => $this->opportunityPanel(),
        ] + $this->policiesInForce());

        $this->content .= $this->context->smarty->fetch(_PS_MODULE_DIR_ . 'twizaallocation/views/templates/admin/allocation.tpl');

        parent::initContent();
    }

    /**
     * ADR-344 step 6 — the criteria above are SOLIDARITY_V1's. Say so when
     * other policies are in force for part of the orders, or when the
     * default policy no longer runs V1, and point to where they are.
     *
     * @return array<string, mixed>
     */
    private function policiesInForce(): array
    {
        $read = new \Twiza\Allocation\Infrastructure\Persistence\PolicyRepository();
        $edit = new \Twiza\Allocation\Infrastructure\Persistence\PolicyEditRepository();
        $idLang = (int) $this->context->language->id;
        $default = (int) Configuration::get('PS_LANG_DEFAULT');
        $others = [];
        $defaultIsV1 = true;

        foreach ($read->tablesExist() ? $read->activeVersions() : [] as $row) {
            if ((int) $row['is_default'] === 1) {
                $defaultIsV1 = trim((string) ($row['legacy_identity'] ?? '')) !== '';
                continue;
            }

            $policy = (array) $edit->policy((int) $row['id_ts_allocation_policy']);
            $names = (array) ($policy['names'] ?? []);
            $others[] = (string) (($names[$idLang] ?? '') !== '' ? $names[$idLang] : ($names[$default] ?? $row['code']));
        }

        return ['ts_other_policies' => $others, 'ts_other_policies_text' => implode(', ', $others), 'ts_default_is_v1' => $defaultIsV1,
            'ts_policies_url' => $this->context->link->getAdminLink('AdminTwizaAllocationPolicies')];
    }

    /**
     * P17-B — the most recent real allocation opportunities.
     *
     * ┌──────────────────────────────────────────────────────────────┐
     * │  READ-ONLY, AND DELIBERATELY WITHOUT A SINGLE ACTION.        │
     * │                                                              │
     * │  There is no button to assign the recommended seller, because │
     * │  nothing here recommends one operationally. An operator can   │
     * │  see what was observed; they cannot act on it (ADR-226).      │
     * └──────────────────────────────────────────────────────────────┘
     *
     * @return array<string, mixed>
     */
    private function opportunityPanel(): array
    {
        $repository = new AllocationOpportunityRepository();

        if (!$repository->tableExists()) {
            return ['available' => false, 'mode' => ObservationMode::OFF, 'rows' => []];
        }

        $rows = [];

        foreach ($repository->recent(20) as $opportunity) {
            $id = (int) $opportunity['id_ts_allocation_opportunity'];
            $candidates = $repository->candidatesFor($id);
            $excluded = [];

            foreach ($candidates as $candidate) {
                if ((int) $candidate['is_eligible'] === 1) {
                    continue;
                }

                /* The reason, verbatim from SSP-3A. An operator asking
                   "why not that cooperative" gets the rule's own word. */
                $excluded[] = (int) $candidate['id_ts_cooperative']
                    . ': ' . (string) $candidate['eligibility_reason'];
            }

            $rows[] = [
                'id' => $id,
                'source' => (string) $opportunity['source_type'],
                'id_order' => (int) $opportunity['id_order'],
                'id_order_detail' => (int) $opportunity['id_order_detail'],
                'id_product' => (int) $opportunity['id_product'],
                'quantity' => (int) $opportunity['requested_quantity'],
                'candidates' => (int) $opportunity['candidate_count'],
                'eligible' => (int) $opportunity['eligible_count'],
                'serveable' => (int) $opportunity['serveable_count'],
                'excluded' => implode(', ', $excluded),
                'locality' => (string) $opportunity['locality_resolution'],
                'stage' => (string) $opportunity['stage'],
                'seen_at' => (string) $opportunity['demand_seen_at'],
                'confirmed_at' => (string) $opportunity['confirmed_at'],
                'shadow' => count($repository->shadowsFor($id)),
            ];
        }

        return [
            'available' => true,
            'mode' => ObservationMode::normalise((string) \Configuration::get(
                AllocationOpportunityObserver::CFG_MODE)),
            'rows' => $rows,
        ];
    }
}
