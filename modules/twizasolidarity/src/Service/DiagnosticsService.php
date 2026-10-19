<?php
/**
 * TWIZA Solidarity — non-destructive diagnostics.
 *
 * Read-only, always. This service:
 *   - never writes to the database,
 *   - never modifies another module,
 *   - never exposes credentials or filesystem secrets,
 *   - never claims to have fixed anything.
 *
 * It reports facts and warnings. Acting on them is a human decision.
 *
 * @license Proprietary
 */

namespace Twiza\Solidarity\Service;

use Twiza\Solidarity\Infrastructure\Installation\ConfigurationInstaller;
use Twiza\Solidarity\Infrastructure\Installation\Installer;
use Twiza\Universe\Geography\Infrastructure\RegionSeeder;
use Twiza\Solidarity\Infrastructure\Installation\TabInstaller;
use Twiza\Solidarity\Infrastructure\Installation\UninstallPolicy;
use Twiza\Solidarity\Application\SalesPoint\DefaultFulfilmentService;
use Twiza\Solidarity\Infrastructure\Persistence\AvailabilityIntegrityRepository;
use Twiza\Solidarity\Infrastructure\Persistence\AvailabilityParityRepository;
use Twiza\Solidarity\Infrastructure\Persistence\CartContextIntegrityRepository;
use Twiza\Solidarity\Infrastructure\Persistence\FulfillmentIntegrityRepository;
use Twiza\Solidarity\Infrastructure\Persistence\GeographyIntegrityRepository;
use Twiza\Solidarity\Infrastructure\Persistence\ReplenishmentIntegrityRepository;
use Twiza\Solidarity\Infrastructure\Persistence\ReservationIntegrityRepository;
use Twiza\Solidarity\Infrastructure\Persistence\ParityIntegrityRepository;
use Twiza\Solidarity\Infrastructure\Persistence\ReversalIntegrityRepository;
use Twiza\Solidarity\Infrastructure\Persistence\SettlementIntegrityRepository;
use Twiza\Solidarity\Infrastructure\Persistence\IntegrityRepository;
use Twiza\Solidarity\Infrastructure\Persistence\AccessIntegrityRepository;
use Twiza\Solidarity\Infrastructure\Persistence\OfferIntegrityRepository;
use Twiza\Solidarity\Infrastructure\Persistence\AssignmentIntegrityRepository;
use Twiza\Solidarity\Infrastructure\Persistence\DecisionIntegrityRepository;
use Twiza\Solidarity\Infrastructure\Persistence\FactIntegrityRepository;
use Twiza\Solidarity\Infrastructure\Persistence\FulfilmentAttributionIntegrityRepository;
use Twiza\Solidarity\Infrastructure\Persistence\InventoryGovernanceIntegrityRepository;
use Twiza\Solidarity\Infrastructure\Persistence\SalesPointAccessIntegrityRepository;
use Twiza\Solidarity\Infrastructure\Persistence\FulfilmentModeIntegrityRepository;
use Twiza\Solidarity\Infrastructure\Persistence\DispatchIntegrityRepository;
use Twiza\Solidarity\Infrastructure\Persistence\PortalDispatchIntegrityRepository;
use Twiza\Solidarity\Infrastructure\Persistence\InventoryVisibilityIntegrityRepository;
use Twiza\Solidarity\Infrastructure\Persistence\OutcomeIntegrityRepository;
use Twiza\Solidarity\Infrastructure\Persistence\ReceivingIntegrityRepository;
use Twiza\Solidarity\Infrastructure\Persistence\SalesPointIntegrityRepository;
use Twiza\Solidarity\Infrastructure\Persistence\StockIntegrityRepository;
use Twiza\Solidarity\Infrastructure\Persistence\VersionIntegrityRepository;

if (!defined('_PS_VERSION_')) {
    exit;
}

class DiagnosticsService
{
    public const STATUS_OK = 'ok';
    public const STATUS_INFO = 'info';
    public const STATUS_WARNING = 'warning';
    public const STATUS_ERROR = 'error';

    /** @var \Module */
    private $module;

    /** @var Installer */
    private $installer;

    /** @var callable translation callback: fn(string $id): string */
    private $translator;

    public function __construct(\Module $module, Installer $installer, ?callable $translator = null)
    {
        $this->module = $module;
        $this->installer = $installer;
        $this->translator = $translator ?: static function ($id) {
            return $id;
        };
    }

    private function t(string $id): string
    {
        return (string) call_user_func($this->translator, $id);
    }

    /**
     * Environment facts. Nothing here may reveal a credential.
     *
     * @return array<int, array{label:string, value:string, status:string}>
     */
    public function environment(): array
    {
        $rows = [];

        $rows[] = $this->row($this->t('Module version'), (string) $this->module->version, self::STATUS_INFO);
        $rows[] = $this->row(
            $this->t('Schema version'),
            (string) ($this->installer->getSchemaVersionRepository()->currentVersion() ?? $this->t('not installed')),
            self::STATUS_INFO
        );
        $rows[] = $this->row($this->t('PrestaShop version'), _PS_VERSION_, self::STATUS_INFO);
        $rows[] = $this->row($this->t('PHP version'), PHP_VERSION, self::STATUS_INFO);
        $rows[] = $this->row($this->t('Database server'), $this->databaseVersion(), self::STATUS_INFO);

        return $rows;
    }

    /**
     * Installation state of this module.
     *
     * @return array<int, array{label:string, value:string, status:string}>
     */
    public function installationState(): array
    {
        $rows = [];
        $retained = $this->installer->inspectRetainedSchema();

        $installed = (bool) \Module::isInstalled($this->module->name);
        $enabled = (bool) \Module::isEnabled($this->module->name);

        $rows[] = $this->row(
            $this->t('Module installed'),
            $installed ? $this->t('Yes') : $this->t('No'),
            $installed ? self::STATUS_OK : self::STATUS_WARNING
        );
        $rows[] = $this->row(
            $this->t('Module enabled'),
            $enabled ? $this->t('Yes') : $this->t('No'),
            $enabled ? self::STATUS_OK : self::STATUS_WARNING
        );
        $rows[] = $this->row(
            $this->t('Schema registry table'),
            $retained['registry_exists'] ? $this->t('Present') : $this->t('Absent'),
            $retained['registry_exists'] ? self::STATUS_OK : self::STATUS_WARNING
        );
        $rows[] = $this->row(
            $this->t('Schema history entries'),
            (string) $retained['history_rows'],
            self::STATUS_INFO
        );
        $rows[] = $this->row(
            $this->t('Retained tables'),
            $retained['tables'] === []
                ? $this->t('None')
                : sprintf($this->t('%d tables'), count($retained['tables'])),
            self::STATUS_INFO,
            $retained['tables']
        );

        $tabCounts = $this->installer->getTabInstaller()->countAllTabRows();
        $duplicated = array_filter(
            $tabCounts,
            static function ($count) {
                return (int) $count > 1;
            }
        );
        $missing = array_filter(
            $tabCounts,
            static function ($count) {
                return (int) $count < 1;
            }
        );
        $tabSummary = [];
        foreach ($tabCounts as $class => $count) {
            $tabSummary[] = $class . ':' . (int) $count;
        }
        /* Healthy is one row per tab, and saying so is the whole message. The
           per-tab counts stay available underneath, for the case where it is
           not healthy and the question becomes "which one?". */
        $tabsHealthy = $duplicated === [] && $missing === [];
        $rows[] = $this->row(
            $this->t('Back Office tab rows'),
            $tabsHealthy
                ? sprintf($this->t('%d tabs, one row each'), count($tabCounts))
                : sprintf(
                    $this->t('%d duplicated, %d missing'),
                    count($duplicated),
                    count($missing)
                ),
            $tabsHealthy ? self::STATUS_OK : self::STATUS_ERROR,
            $tabSummary
        );

        /* Reference data — the 12 Moroccan regions. */
        $regionCount = $this->countRows('ts_geo_region');
        $rows[] = $this->row(
            $this->t('Seeded regions'),
            $regionCount . ' / ' . RegionSeeder::expectedCount(),
            $regionCount === RegionSeeder::expectedCount() ? self::STATUS_OK : self::STATUS_WARNING
        );

        $rows[] = $this->row(
            $this->t('Provinces / prefectures'),
            (string) $this->countRows('ts_geo_province'),
            self::STATUS_INFO
        );
        $rows[] = $this->row(
            $this->t('Cities'),
            (string) $this->countRows('ts_geo_city'),
            self::STATUS_INFO
        );
        $rows[] = $this->row(
            $this->t('Cooperatives'),
            (string) $this->countRows('ts_cooperative'),
            self::STATUS_INFO
        );
        $rows[] = $this->row(
            $this->t('Sales points'),
            (string) $this->countRows('ts_sales_point'),
            self::STATUS_INFO
        );
        $rows[] = $this->row(
            $this->t('Storage locations'),
            (string) $this->countRows('ts_storage_location'),
            self::STATUS_INFO
        );

        $rows[] = $this->row(
            $this->t('Autoloading'),
            $this->autoloadWorks() ? $this->t('PSR-4 resolved') : $this->t('Failed'),
            $this->autoloadWorks() ? self::STATUS_OK : self::STATUS_ERROR
        );

        $rows[] = $this->row(
            $this->t('Registered hooks'),
            (string) count($this->registeredHooks()),
            self::STATUS_INFO
        );

        $rows[] = $this->row(
            $this->t('Destructive purge'),
            UninstallPolicy::PURGE_IMPLEMENTED ? $this->t('Available') : $this->t('Not implemented'),
            UninstallPolicy::PURGE_IMPLEMENTED ? self::STATUS_WARNING : self::STATUS_OK
        );

        return $rows;
    }

    /**
     * Configuration inventory — keys and whether they are present.
     * Values are shown only for non-sensitive technical keys; by policy no key
     * in this module ever holds a secret, and this method asserts that.
     *
     * @return array<int, array{key:string, present:string, value:string, owner:string, uninstall:string}>
     */
    public function configurationInventory(): array
    {
        $rows = [];

        foreach (ConfigurationInstaller::inventory() as $key => $meta) {
            $raw = \Configuration::get($key);
            $present = ($raw !== false && $raw !== null && $raw !== '');

            $rows[] = [
                'key' => $key,
                'present' => $present ? $this->t('Yes') : $this->t('No'),
                /* Defence in depth: even though no key holds a secret, a key that
                   ever declared one would be redacted rather than printed. */
                'value' => $meta['holds_secret'] ? '[redacted]' : ($present ? (string) $raw : '—'),
                'owner' => $meta['owner'],
                'uninstall' => $meta['uninstall'],
            ];
        }

        return $rows;
    }

    /**
     * Environment conditions worth knowing about. Warnings only — this service
     * never changes anything to make a warning go away.
     *
     * @return array<int, array{label:string, value:string, status:string}>
     */
    public function environmentChecks(): array
    {
        $rows = [];

        /* quickorder — TWIZA's future integration partner. */
        $qoInstalled = (bool) \Module::isInstalled('quickorder');
        $qoEnabled = $qoInstalled && \Module::isEnabled('quickorder');
        $rows[] = $this->row(
            $this->t('Quick Order module'),
            $qoInstalled
                ? ($qoEnabled ? $this->t('Installed and enabled') : $this->t('Installed but disabled'))
                : $this->t('Not installed'),
            $qoEnabled ? self::STATUS_OK : self::STATUS_WARNING
        );

        /* Advanced Stock Management must stay off (ADR-018). */
        $asm = (bool) \Configuration::get('PS_ADVANCED_STOCK_MANAGEMENT');
        $rows[] = $this->row(
            $this->t('Advanced Stock Management'),
            $asm ? $this->t('Enabled') : $this->t('Disabled'),
            $asm ? self::STATUS_ERROR : self::STATUS_OK
        );

        /* Multistore must stay off (ADR-002). */
        $multistore = method_exists('\Shop', 'isFeatureActive') ? (bool) \Shop::isFeatureActive() : false;
        $rows[] = $this->row(
            $this->t('Multistore'),
            $multistore ? $this->t('Enabled') : $this->t('Disabled'),
            $multistore ? self::STATUS_WARNING : self::STATUS_OK
        );

        /* Development mode. */
        $devMode = defined('_PS_MODE_DEV_') && _PS_MODE_DEV_;
        $rows[] = $this->row(
            $this->t('Development mode'),
            $devMode ? $this->t('Enabled') : $this->t('Disabled'),
            $devMode ? self::STATUS_WARNING : self::STATUS_INFO
        );

        /* ┌────────────────────────────────────────────────────────────────┐
           │  CAN AN INVITATION ACTUALLY LEAVE THE BUILDING?                │
           │                                                                │
           │  `CooperativeInvitationService` is complete — service, back    │
           │  office screen, templates in all three languages — and 194 of  │
           │  the 196 cooperatives still cannot sign in. Whether the mail   │
           │  ARRIVES was never something anybody could see, and the way    │
           │  you find out otherwise is by sending 194 of them.             │
           │                                                                │
           │  Measured on this shop when this check was written:            │
           │    PS_MAIL_METHOD .... 1 (PHP mail(), from THIS server)        │
           │    PS_SHOP_EMAIL ..... contact@twiza.ma                        │
           │    twiza.ma SPF ...... include:_spf.mail.hostinger.com ~all    │
           │                                                                │
           │  The address is authenticated for Hostinger's mail servers.    │
           │  PHP `mail()` sends from the web server instead, which that    │
           │  SPF does not list, so every invitation fails authentication.  │
           │                                                                │
           │  THIS CHECK FIRST SAID THEY WOULD NOT ARRIVE. THEY DO.         │
           │                                                                │
           │  One was sent to the owner's own address on 2026-09-12 and     │
           │  was received. The prediction was wrong because it read the    │
           │  SPF record and stopped at « fails »: the qualifier is `~all`, │
           │  a SOFT fail, which asks the receiver to accept and mark       │
           │  rather than refuse — and DMARC is `p=none`, which asks it to  │
           │  do nothing at all about the failure.                          │
           │                                                                │
           │  So the mail is unauthenticated and delivered, today, by       │
           │  receivers choosing to be lenient. That is not a foundation    │
           │  for 194 messages: reputation degrades with volume, filters    │
           │  tighten, and the day that DMARC moves to `p=quarantine` the   │
           │  invitations stop without anything here changing.              │
           │                                                                │
           │  A WARNING, therefore, and not an error. The difference        │
           │  between « this is broken » and « this is holding on somebody  │
           │  else's goodwill » is the difference between a check that is   │
           │  believed and one that is dismissed.                           │
           └────────────────────────────────────────────────────────────────┘

           Reported, never repaired: the fix is a shop setting and a DNS
           record, and neither is this module's to change. */
        $method = (int) \Configuration::get('PS_MAIL_METHOD');
        $sender = (string) \Configuration::get('PS_SHOP_EMAIL');
        $senderDomain = strpos($sender, '@') === false
            ? '' : strtolower(substr($sender, strpos($sender, '@') + 1));

        $methodLabel = [
            1 => $this->t('PHP mail() — sent by this web server'),
            2 => $this->t('SMTP'),
            3 => $this->t('Never sent'),
        ];

        $rows[] = $this->row(
            $this->t('Invitation delivery'),
            $methodLabel[$method] ?? $this->t('Unknown'),
            $method === 2 ? self::STATUS_OK : ($method === 3 ? self::STATUS_ERROR : self::STATUS_WARNING)
        );

        /* The sender's own domain, and whether it authorises this machine.
           A DNS lookup on an admin page is not free, so it is asked once and
           only when a domain exists to ask about. */
        if ($senderDomain !== '') {
            $spf = '';

            foreach ((array) @dns_get_record($senderDomain, DNS_TXT) as $record) {
                $txt = (string) ($record['txt'] ?? '');

                if (stripos($txt, 'v=spf1') === 0) {
                    $spf = $txt;
                    break;
                }
            }

            $rows[] = $this->row(
                sprintf($this->t('Sender domain (%s)'), $senderDomain),
                $spf === '' ? $this->t('No SPF record') : $spf,
                $spf === '' ? self::STATUS_WARNING : self::STATUS_INFO
            );

            /* The pairing that actually decides it. An SPF that names a mail
               provider, plus PHP mail() sending from here, is an unsigned
               message claiming an authenticated address. */
            if ($spf !== '' && $method === 1) {
                /* `-all` asks a receiver to REFUSE an unauthorised sender;
                   `~all` asks it to accept and mark. Reading the qualifier is
                   the difference between a message that bounces and one that
                   arrives on sufferance — and this check reported the first
                   while the second was happening. */
                $hard = strpos($spf, '-all') !== false;

                $rows[] = $this->row(
                    $this->t('Invitations are not authenticated'),
                    $hard
                        ? $this->t('The sender domain refuses unauthorised senders (-all) and PHP mail() sends from this server. Invitations will be rejected. Use SMTP.')
                        : $this->t('The sender domain authorises a mail provider, and PHP mail() sends from this server instead. They arrive today because the policy is permissive (~all), not because they are trusted. Use SMTP before inviting in volume.'),
                    $hard ? self::STATUS_ERROR : self::STATUS_WARNING
                );
            }
        }

        /* Writable paths this module needs. */
        foreach ($this->requiredWritablePaths() as $label => $path) {
            $writable = is_dir($path) && is_writable($path);
            $rows[] = $this->row(
                sprintf($this->t('Writable: %s'), $label),
                $writable ? $this->t('Yes') : $this->t('No'),
                $writable ? self::STATUS_OK : self::STATUS_WARNING
            );
        }

        return $rows;
    }

    /**
     * Known risks carried over from the P0/P0.5 audit. Informational; this
     * module neither created them nor fixes them.
     *
     * @return array<int, array{label:string, value:string, status:string}>
     */
    public function knownRisks(): array
    {
        $rows = [];

        $rows[] = $this->row(
            $this->t('Automated test environment'),
            $this->t('None — verification is manual'),
            self::STATUS_WARNING
        );

        $rows[] = $this->row(
            $this->t('Quick Order integration contract'),
            $this->t('Not established — planned for P8'),
            self::STATUS_WARNING
        );

        $overridePath = _PS_ROOT_DIR_ . '/override/classes/PaymentModule.php';
        $rows[] = $this->row(
            $this->t('Orphan marketplace override'),
            is_file($overridePath) ? $this->t('Present (ets_marketplace)') : $this->t('Absent'),
            is_file($overridePath) ? self::STATUS_WARNING : self::STATUS_OK
        );

        $destructive = [];
        foreach (['deleteorders', 'purgeorders'] as $name) {
            if (\Module::isInstalled($name) && \Module::isEnabled($name)) {
                $destructive[] = $name;
            }
        }
        $rows[] = $this->row(
            $this->t('Destructive order modules enabled'),
            $destructive === [] ? $this->t('None') : implode(', ', $destructive),
            $destructive === [] ? self::STATUS_OK : self::STATUS_WARNING
        );

        $rows[] = $this->row(
            $this->t('Catalogue tax and reference quality'),
            $this->t('Business gate — blocks settlements (P12), not infrastructure'),
            self::STATUS_WARNING
        );

        return $rows;
    }

    /**
     * Data-integrity checks (P2.11).
     *
     * STRICTLY READ-ONLY. Nothing here repairs anything, and no auto-fix action
     * is offered anywhere in the UI. Each row carries a count, a severity, a
     * human description and the admin screen where it can be corrected by hand.
     *
     * @return array<int, array{key:string, label:string, count:int, severity:string, sample:string, target:string}>
     */
    /** @return array<int, array<string, mixed>> one group of the allocator's checks, or none when it did not answer */
    private function allocatorChecks(string $group): array
    {
        $evidence = \Twiza\Solidarity\Extension\Evidence::provider();

        return $evidence === null ? [] : $evidence->integrity($group);
    }

    public function integrityChecks(): array
    {
        $repository = new IntegrityRepository();
        $defaultLangId = (int) \Configuration::get('PS_LANG_DEFAULT');

        $labels = [
            'cooperative_missing_default_translation' => 'Cooperatives without a name in the store default language',
            'cooperative_missing_region' => 'Cooperatives linked to a region that no longer exists',
            'province_missing_region' => 'Provinces linked to a region that no longer exists',
            /* ── P17-B.2 — the geography resolver's reference ── */
            'geo_city_without_province' => 'Active cities with no province between them and their region',
            'geo_alias_target_missing' => 'Aliases pointing at a canonical entry that no longer exists',
            'geo_alias_not_normalised' => 'Aliases whose stored key the normaliser would not produce',
            'geo_reference_guard_missing' => 'A uniqueness guard on the geography reference is missing',
            'geo_postcode_chain_invalid' => 'Postcode mappings whose province or city sits in another region',
            'geo_postcode_ambiguous_names_city' => 'Ambiguous postcode mappings that name a city anyway',
            'geo_postcode_placeholder_mapped' => 'A mapping exists for a postcode written by software, not customers',
            'geo_duplicate_canonical_code' => 'Duplicate province or city codes',
            'geo_locality_without_provenance' => 'Observations carrying a region with no record of how it was resolved',
            'geo_resolver_writes_address' => 'The geography layer contains a write to the customer address table',
            'geo_observer_requires_locality' => 'The observer treats an unresolved locality as a reason to stop',

            /* P17-B.1 — the order outcome log. */
            'outcome_seller_without_involvement' => 'Outcomes attributed to a seller that was never involved',
            'outcome_party_on_unsettled_entry' => 'Outcomes naming a party on a mapping entry the owner has not settled',
            'outcome_identified_seller_not_involved' => 'Outcomes carrying a seller id without recorded involvement',
            'outcome_invalid_vocabulary' => 'Outcome rows using a word outside the taxonomy',
            'outcome_scope_contradicts_detail' => 'Outcome rows claiming two granularities at once',
            'outcome_orphan_order' => 'Outcome rows for orders that no longer exist',
            'outcome_orphan_history_event' => 'Outcome rows citing a deleted order history event',
            'outcome_missing_uniqueness_index' => 'The outcome log has lost the index that makes it idempotent',
            'outcome_duplicate_fingerprint' => 'The same outcome observation recorded more than once',
            'outcome_stale_map_version' => 'Outcomes recorded under a superseded mapping version',
            'outcome_ungoverned_state' => 'Order states the outcome mapping does not cover',
            'outcome_state_name_drift' => 'Order states renamed since the outcome mapping was written',
            'outcome_log_is_mutated' => 'Module code that updates or deletes the append-only outcome log',

            /* P17-B.1A — guards on the activated mapping. */
            'outcome_named_party_without_evidence' => 'Mapping entries naming a party without evidence about that party',
            'outcome_duplicate_state_not_void' => 'The duplicate-order state no longer says that nobody is answerable',
            'outcome_unresolved_state_promoted' => 'A state the owner left unresolved has been marked settled',
            'outcome_unresolved_state_claims_payment' => 'The unresolved state now claims payment, delivery or closure',
            'outcome_map_version_not_persisted' => 'Outcomes recorded without a recognisable mapping version',
            'outcome_mapping_logic_duplicated' => 'Order-state meaning decided somewhere other than the governed map',
            'outcome_reachable_from_seller_scoring' => 'Outcome facts reachable from seller scoring or ranking code',
            /* P17-D0 — order-line seller assignment. */
            'assignment_automatic_selection_reachable' => 'Code that would choose a seller automatically',
            'assignment_written_by_observer_or_simulation' => 'Observation or simulation code that can create assignments',
            'assignment_seller_identity_rewritten' => 'Code that rewrites or deletes recorded seller identity',
            'assignment_historical_backfill' => 'A migration or script assigning historical orders',
            'assignment_involvement_treated_as_responsibility' => 'Code deriving seller responsibility from mere involvement',
            'assignment_duplicate_active' => 'Order lines holding more than one active assignment',
            'assignment_offer_wrong_cooperative' => 'Assignments citing an offer owned by another cooperative',
            'assignment_product_mismatch' => 'Assignments whose product differs from the order line',
            'assignment_quantity_exceeds_line' => 'Order lines assigned beyond the quantity ordered',
            'assignment_quantity_invalid' => 'Assignments carrying no quantity',
            'assignment_orphan_order_line' => 'Assignments for order lines that no longer exist',
            'assignment_orphan_cooperative' => 'Assignments naming a cooperative that no longer exists',
            'assignment_orphan_offer' => 'Assignments citing an offer that no longer exists',
            'assignment_missing_provenance' => 'Assignments recorded without policy version or employee',
            'assignment_batch_cooperative_mismatch' => 'Assigned cooperative differs from the one whose stock was consumed',

            /* P17-D3 — fulfilment attribution. */
            'attribution_reads_mutable_offer' => 'Historical fulfilment attribution read from the offer as it is today',
            'attribution_mismatch_auto_repaired' => 'Code that corrects an assignment to agree with a fulfilment',
            'attribution_scoring_concept_present' => 'A score, rank or penalty concept inside the attribution layer',
            'attribution_layer_writes_evidence' => 'The attribution read model can write the evidence it reports',
            'attribution_executor_without_evidence' => 'An executing cooperative named where nothing can evidence one',
            'attribution_recorder_treated_as_executor' => 'The employee who recorded a completion treated as the party that performed it',
            'attribution_allocation_without_cooperative' => 'A stock consumption that resolves to no cooperative',
            'attribution_quantity_exceeds_fulfilled' => 'Attributed quantities exceeding the quantity actually fulfilled',
            'attribution_fulfilled_item_without_evidence' => 'A fulfilled line whose executing cooperative cannot be evidenced',

            /* P17-D5.0 — module lifecycle coherence. */
            'module_shop_enablement_mismatch' => 'The module is active but not enabled for any shop, so its hooks never run',

            /* P17-D8 — inventory visibility. */
            'inventory_tenant_predicate_missing' => 'An inventory query no longer scopes to one cooperative or one sales point',
            'inventory_transit_counted_as_physical' => 'Units declared as sent are counted as stock nobody has counted',
            'inventory_balance_clamped' => 'A negative stock balance is hidden behind a zero',
            'inventory_view_selects_supplier' => 'An inventory view chooses a supplier or creates replenishment demand',
            'inventory_second_balance_stored' => 'A stored stock balance exists beside the ledger it should be derived from',
            'inventory_negative_balance' => 'A batch has left a location more times than it entered it',

            /* P17-D7.1 — the cooperative-facing dispatch surface. */
            'portal_form_without_token' => 'A write form on the cooperative page posts no CSRF token',
            'allocation_policy_invariant_violated' => 'An allocation policy V1 invariant no longer holds',
            'allocation_feature_dangling_source' => 'A registered allocation feature names a fact or source that does not exist',
            'allocation_hard_feature_rests_on_measurement' => 'An eligibility constraint rests on measured behaviour instead of structure',
            'allocation_hard_feature_could_abstain' => 'An eligibility decision could be made by an unknown value',
            'allocation_refused_feature_consumed' => 'Module code reads an allocation feature that has no evidence path',
            'allocation_weights_introduced' => 'Allocation weights appeared before the owner decision that sets them',
            'allocation_policy_became_operational' => 'Allocation policy V1 reports itself operational',
            'sim_policy_reachable_from_request' => 'A request-path controller references the offline allocation policy',
            'sim_policy_writes_to_database' => 'The offline allocation policy can write to the database',
            'sim_policy_touches_stock_or_assignment' => 'The offline policy references stock, reservations or assignments',
            'sim_policy_reads_refused_feature' => 'The offline policy reads a feature that has no evidence path',
            'sim_policy_coerces_missing_to_zero' => 'A deciding class turns a missing measurement into a number',
            'sim_tiebreak_uses_clock_or_random' => 'The tie-break consults the clock or a random source',
            'sim_tiebreak_is_positional' => 'The tie-break returns whichever candidate came first',
            'sim_policy_version_missing' => 'The policy version is absent or does not change with its parameters',
            'sim_duplicate_offers_not_collapsed' => 'A cooperative\'s offers are not collapsed to one fairness identity',
            'sim_check_omitted_from_runall' => 'A simulation-policy check is defined but never run',
            'shadow_read_as_authority' => 'A production path reads a shadow result as authority',
            'shadow_writes_assignment' => 'The shadow layer can write an order-line assignment',
            'shadow_row_without_policy_identity' => 'A shadow result cannot be traced to an approved policy',
            'shadow_idempotency_key_missing' => 'Shadow results are not protected against duplicate replay',
            'cli_calls_missing_repository_method' => 'A CLI command calls a repository method that does not exist',
            'shadow_operational_mode_reachable' => 'An operational allocation mode has become reachable',
            'seller_locality_below_region' => 'A cooperative can only be compared at region level',
            'seller_locality_hierarchy_gap' => 'A cooperative declares a city or province without the level above it',
            'portal_trusts_posted_tenant' => 'The cooperative page takes a cooperative or actor identity from the request',
            'portal_controller_decides' => 'Business logic or SQL has moved into the cooperative-facing controller',
            'portal_dispatch_exposes_customer' => 'Customer data appears on a dispatch screen that has no customer',

            /* P17-D7 — cooperative dispatch and TWIZA reception. */
            'dispatch_commit_unauthorized' => 'Committing a receipt into stock no longer authorizes the employee for that sales point',
            'dispatch_trusts_request' => 'The dispatch path takes a cooperative identity from the request',
            'dispatch_creates_stock' => 'Declaring a dispatch creates stock for goods nobody has counted',
            'dispatch_changes_commercial_facts' => 'Moving goods now changes supply terms, sales channel or fulfilment mode',
            'dispatch_tenant_mismatch' => 'A dispatch whose line belongs to a different cooperative than its sender',
            'dispatch_received_beyond_dispatched' => 'More units accepted against a line than were ever dispatched',

            /* P17-D6.1 — the declared fulfilment execution mode. */
            'mode_inferred_from_stock' => 'The fulfilment execution mode deduced from stock or from supply terms',
            'mode_merged_with_another_concept' => 'The execution mode collapsed into supply mode, sales channel or delivery method',
            'mode_snapshot_read_from_offer' => 'An assignment reading the current offer mode instead of its own snapshot',
            'mode_vocabulary_widened' => 'An execution mode value or default that nobody governs',
            'mode_offer_value_invalid' => 'An offer declaring an execution mode outside the governed vocabulary',
            'mode_snapshot_value_invalid' => 'An assignment snapshot holding an execution mode that is not governed',
            'mode_snapshot_missing' => 'An assignment against a declared offer that recorded no execution mode',

            /* P17-D6 — sales-point authorization. */
            'access_receiving_trusts_request' => 'The receiving path judges a sales point the request chose rather than the one on the shipment',
            'access_authorization_bypassed' => 'Reception no longer checks that the employee may operate the destination',
            'access_sales_point_bypass_added' => 'A way past sales-point authorization has been introduced',
            'access_grant_employee_missing' => 'A live sales-point authorization naming an employee who no longer exists',
            'access_grant_point_missing' => 'A live sales-point authorization for a sales point that no longer exists',
            'access_grant_without_grantor' => 'A sales-point authorization that names nobody as having granted it',
            'access_live_grant_revoked' => 'A sales-point authorization that is both live and revoked',
            'access_sellable_point_without_operator' => 'A counter that may sell, with nobody authorized to stand at it',
            'till_closed_without_count' => 'A till closed without anybody writing down what was in it',
            'till_difference_without_reason' => 'A till that did not balance, closed with no reason given',
            'till_difference_does_not_follow' => 'A till whose difference does not follow from its own two figures',
            'till_open_carrying_closure' => 'A till that is open and carries the marks of having been closed',
            'till_movement_on_closed_session' => 'Money recorded against a till somebody had already counted',
            'till_movement_without_session' => 'A till movement naming a session that does not exist',
            'till_movement_unknown_type' => 'A till movement whose type the domain does not know',
            'till_negative_amount' => 'A negative till amount — the sign belongs to the type, never the figure',
            'till_open_too_long' => 'A till left open for more than a day',
            'till_change_does_not_follow' => 'A handover whose change does not follow from its tender and its price',
            'till_tender_without_movement' => 'A payment part naming a movement that does not exist',
            'till_tenders_do_not_match_movement' => 'A payment whose parts do not add up to what it says was handed over',
            'till_cash_does_not_follow' => 'A movement whose cash does not follow from its cash tender and its change',
            'till_tender_unknown_method' => 'A payment part paid a way this module does not know, or of nothing',
            'till_card_overpaid' => 'More put on a card than the sale came to — a card gives no change',
            'till_counter_sale_uncounted' => 'A counter sale that no till counted',

            /* POS-CASH-2 — what the counter screen promised to collect. */
            'pos_counter_order_beyond_goods' => 'A counter order charging more than the goods the screen showed',
            'pos_counter_order_lines_do_not_sum' => 'A counter order whose lines do not add up to its own goods total',
            'pos_counter_discount_unauthorized' => 'A counter sale charged less with nobody having authorized it',
            'pos_counter_discount_does_not_match' => 'A discount whose recorded amount differs from what the order took off',

            /* P17-D5 — inventory provenance, location, channel and mode. */
            'inventory_mode_inferred_from_stock' => 'The fulfilment mode deduced from whether stock happens to be present',
            'inventory_location_treated_as_provenance' => 'Where goods are stored treated as an answer to whose goods they are',
            'inventory_allocation_problems_merged' => 'Restocking a sales point merged with choosing who serves a customer',
            'inventory_second_quantity_system' => 'A stored quantity outside the ledger that can drift from the real one',
            'inventory_batch_carries_location' => 'A stock batch carrying a location, so it can only ever be in one place',
            'inventory_provenance_lost' => 'A stock batch that no longer names the cooperative that supplied it',

            /* P17-D2.1 — lead-time absence is representable. */
            'offer_half_declared_preparation' => 'An offer declaring one end of its preparation delay but not the other',
            'offer_preparation_not_nullable' => 'The preparation delay columns can no longer represent an undeclared value',

            /* P17-D2 — assignment-time snapshot evidence. */
            'assignment_snapshot_rewritten' => 'Code that rewrites what an assignment was made under',
            'assignment_snapshot_from_request' => 'Assignment-time terms taken from the request instead of the offer',
            'assignment_snapshot_reads_current_offer' => 'Historical terms read from the offer as it is today',
            'assignment_capacity_recomputed' => 'Capacity decided outside the canonical eligibility rule',
            'assignment_snapshot_missing_after_activation' => 'Assignments recorded since activation without lead-time evidence',
            'assignment_snapshot_lead_time_incoherent' => 'A recorded lead-time range whose maximum is below its minimum',

            /* P17-D1 — seller performance facts. */
            'fact_catalogue_incomplete' => 'A seller fact declared without its full governance descriptor',
            'fact_scoring_concept_present' => 'A score, rank or weight concept inside the seller fact layer',
            'fact_layer_reachable_from_allocation' => 'Seller facts reachable from code that selects a seller',
            'fact_unknown_coerced_to_zero' => 'An unmeasured seller fact reported as zero',
            'fact_negative_seller_without_evidence' => 'A negative seller fact without evidence naming the seller',
            'fact_involvement_treated_as_responsibility' => 'Seller blame derived from mere involvement in an order',
            'fact_historical_ttc_from_current_price' => 'Historical order value recomputed from today\'s product price',
            'fact_layer_writes_evidence' => 'The measurement layer can write the evidence it measures',
            'fact_snapshot_catalogue_version_missing' => 'A stored fact snapshot without its catalogue version',
            'fact_impossible_denominator' => 'A seller fact counted out of a smaller total than itself',
            'fact_assignment_reference_broken' => 'Assignments the fact layer would count but cannot resolve',
            'fact_assignment_seller_mismatch' => 'Facts attributed to a cooperative that does not own the offer',

            /* P17-B.1R — structured cancellation decisions. */
            'decision_reason_proposes_seller' => 'The reason policy now proposes a seller',
            'decision_reason_implies_party' => 'Code that turns a cancellation reason into a responsible party',
            'decision_actor_from_request' => 'Actor identity read from the request instead of the session',
            'decision_reachable_from_seller_scoring' => 'Cancellation reasons reachable from seller scoring or ranking',
            'decision_historical_backfill' => 'A migration or script classifying historical cancellations',
            'decision_reason_not_governed' => 'Decisions using a reason code outside the taxonomy',
            'decision_taxonomy_version_missing' => 'Decisions recorded without a taxonomy or policy version',
            'decision_note_missing' => 'Decisions whose reason requires a note but carry none',
            'decision_party_policy_would_not_support' => 'Decisions naming a party the governed policy would not produce',
            'decision_party_without_evidence' => 'Decisions naming a party without evidence that licenses it',
            'decision_event_mismatch' => 'Decisions attached to the wrong order-history event',
            'decision_duplicate_fingerprint' => 'The same cancellation decision recorded more than once',
            'decision_actor_not_identified' => 'Employee decisions recorded without an identified employee',
            'decision_other_overused' => 'The generic reason is being used often enough to suggest the taxonomy is wrong',
            'decision_events_awaiting_reason' => 'Cancellations with no recorded reason',

            'order_state_semantic_translation_conflict' => 'Order states whose translations do not mean the same thing',
            'city_province_region_mismatch' => 'Cities whose province belongs to a different region',
            'cooperative_province_region_mismatch' => 'Cooperatives whose province belongs to a different region',
            'cooperative_city_region_mismatch' => 'Cooperatives whose city belongs to a different region',
            'active_cooperative_inactive_geography' => 'Active cooperatives sitting on disabled geography',
            'external_link_duplicate' => 'Duplicate external links',
            'external_link_broken' => 'Broken links to cooperativemaker records',
            'external_source_unknown' => 'Unknown external sources',
            'region_code_duplicate' => 'Duplicate region codes',
            'cooperative_code_duplicate' => 'Duplicate cooperative codes',
            /* ── added in P2.5 ── */
            'test_fixture_records' => 'Test fixture records still present (code starts with TEST-)',
            'region_unused_non_seeded' => 'Non-seeded regions that nothing references',
            'disabled_geography_active_cooperative' => 'Disabled geography still used by an active cooperative',
            'archived_cooperative_still_active' => 'Archived cooperatives that are still active',
            'external_id_without_source' => 'External ids recorded without an external source',
            'orphan_translation_rows' => 'Translation rows whose parent record is missing',
            /* ── added in P3 ── */
            'sales_point_missing_default_translation' => 'Sales points without a name in the store default language',
            'sales_point_missing_region' => 'Sales points linked to a region that no longer exists',
            'sales_point_missing_province' => 'Sales points linked to a province that no longer exists',
            'sales_point_missing_city' => 'Sales points linked to a city that no longer exists',
            'sales_point_geography_mismatch' => 'Sales points whose province or city belongs elsewhere',
            'sales_point_active_without_active_status' => 'Sales points marked active whose status is not "active"',
            'sales_point_archived_still_active' => 'Archived sales points that are still active',
            'sales_point_fulfil_without_storage' => 'Sales points that fulfil orders but cannot store stock',
            'sales_point_receive_without_storage' => 'Sales points that receive stock but cannot store it',
            'sales_point_storage_without_location' => 'Storage-capable sales points with no storage location',
            'storage_location_duplicate_code' => 'Duplicate storage location codes within a sales point',
            'storage_location_missing_point' => 'Storage locations whose sales point is missing',
            'storage_location_active_under_archived_point' => 'Active storage locations under an archived sales point',
            'sales_point_invalid_hours' => 'Invalid opening-hours rows',
            'default_fulfilment_missing' => 'Default fulfilment configuration points at a missing sales point',
            'default_fulfilment_inactive' => 'Default fulfilment point is not active',
            'default_fulfilment_cannot_fulfil' => 'Default fulfilment point cannot fulfil orders',
            'sales_point_test_fixture_records' => 'Sales point or storage location test fixtures still present',
            'sales_point_orphan_translations' => 'Sales point or storage location translations whose parent is missing',
            /* Schema conformance (P3.5). Each operational concern has exactly
               one authoritative representation; these four look for a second,
               contradicting one. See ADR-040. */
            'schema_obsolete_default_column' => 'An obsolete default-fulfilment column exists on the sales point table',
            'schema_obsolete_sellable_column' => 'An obsolete sellability column exists on the storage location table',
            'schema_hours_table_missing' => 'The relational opening-hours table is missing',
            'schema_hours_json_column' => 'A serialised opening-hours column exists',
            /* P4 — cooperative product offers. */
            'offer_without_cooperative' => 'Offers whose cooperative no longer exists',
            'offer_missing_product' => 'Offers whose product no longer exists in the catalogue',
            'offer_invalid_combination' => 'Offers pointing at a combination that no longer exists',
            'offer_combination_foreign_product' => 'Offers whose combination belongs to a different product',
            'offer_duplicate_triple' => 'Duplicate cooperative / product / combination offers',
            'offer_active_cooperative_inactive' => 'Active offers under an inactive cooperative',
            'offer_active_cooperative_unapproved' => 'Active offers under a cooperative that is not approved',
            'offer_active_cooperative_unverified' => 'Active offers under a cooperative that is not verified',
            'offer_active_invalid_price' => 'Active offers with an invalid purchase price or currency',
            'offer_active_invalid_quantities' => 'Active offers with invalid minimum or maximum quantities',
            'offer_invalid_preparation_range' => 'Offers whose maximum preparation delay is shorter than the minimum',
            'offer_made_to_order_without_delay' => 'Made-to-order offers with no preparation delay',
            'offer_invalid_vocabulary' => 'Offers with an unknown supply mode or capacity period',
            'offer_archived_still_active' => 'Archived offers that are still active',
            'offer_active_not_approved' => 'Active offers that are not approved',
            'offer_active_not_eligible' => 'Active offers that are not marked eligible',
            'offer_missing_initial_price_history' => 'Offers with no opening price-history row',
            'offer_price_history_out_of_sync' => 'Offers whose latest price-history entry differs from the current price',
            /* SSP-3A — one canonical supply-eligibility rule (ADR-208). */
            'offer_approved_product_inactive' => 'Approved offers whose catalogue product is currently inactive — kept, but not supplying',
            'offer_eligibility_rule_duplicated' => 'A second implementation of the supply-eligibility rule outside the canonical policy',
            /* SSP-3B — cooperative offer revisions. */
            'revision_cardinality_guard_missing' => 'The database is not enforcing one pending revision per offer',
            'revision_two_pending_for_offer' => 'Offers carrying more than one pending revision',
            'revision_without_offer' => 'Revisions whose base offer no longer exists',
            'revision_cooperative_mismatch' => 'Revisions whose cooperative differs from their offer\'s',
            'revision_fingerprint_incomplete' => 'Revisions with a missing or malformed base fingerprint',
            'revision_base_moved' => 'Pending revisions whose offer terms have changed since they were drafted',
            'revision_customer_path_reaches_offer_writer' => 'A customer-facing path can reach the broad offer writer',
            'revision_read_by_supply_consumer' => 'A supply-eligibility consumer reads the revision table',
            'revision_write_surface_trusts_request_tenant' => 'The write surface takes a cooperative identifier from the request',
            'revision_action_matrix_widened' => 'A role has been granted a revision action beyond the accepted matrix',
            'revision_decided_without_employee' => 'Revisions carrying a decision with no employee behind it',
            'revision_test_fixture_records' => 'Revision test fixtures still present',
            'offer_test_fixture_records' => 'Offer test fixtures still present',
            'offer_orphan_price_history' => 'Price-history rows whose offer is missing',
            'offer_usage_guard_not_registered' => 'The cooperative usage guard does not count offers',
            'offer_product_without_default_name' => 'Offers whose product has no name in the default language',
            'offer_product_without_reference' => 'Offers whose product has no reference',
            'offer_product_tax_quality_warning' => 'Offers whose product uses a flagged tax rules group',
            /* P17-C — the simulation laboratory must stay out of the shop. */
            'simulation_reachable_from_production' => 'Production code referencing the P17-C allocation simulation',
            /* P17-B — the observer must stay an observer. */
            'observation_behaves_like_allocation' => 'Allocation observation code that names a chosen seller',
            /* SSP-2B — the vendor foundation. */
            'capability_override_unknown' => 'Capability overrides naming a capability the marketplace never declared',
            'capability_override_not_delegable' => 'Capability overrides granting an authority TWIZA never delegates',
            'capability_override_without_employee' => 'Capability overrides with no employee behind them',
            'specialisation_orphan' => 'Craft specialisations pointing at a missing category or cooperative',
            'specialisation_used_as_eligibility' => 'A supply path reading craft specialisation as eligibility',
            'capability_administration_reachable_from_front' => 'Capability administration reachable from the front office',
            'profile_change_decided_without_employee' => 'Profile change requests decided with no employee behind them',
            'opportunity_candidate_contradicts_eligibility' => 'Candidates whose eligibility flag and reason disagree',
            'opportunity_without_source_identity' => 'Opportunities that cannot be traced back to an order line',
            'opportunity_written_while_observation_off' => 'Opportunities recorded while observation was not in observe mode',
            'opportunity_candidate_orphan' => 'Candidates pointing at a missing cooperative or opportunity',
            'shadow_without_policy_version' => 'Shadow recommendations carrying no policy version',
            /* P4.5 — administration and persistence conformance. */
            'offer_product_selector_unavailable' => 'The product selector service is unavailable',
            'offer_migration_error_collector_missing' => 'The migration error collector is unavailable',
            'offer_intended_null_stored_as_zero' => 'Optional values stored as a misleading zero instead of NULL',
            /* P5 — stock batches and the ledger. */
            'stock_batch_without_offer' => 'Stock batches whose offer no longer exists',
            'stock_batch_cooperative_mismatch' => 'Stock batches whose cooperative snapshot no longer resolves',
            'stock_batch_product_missing' => 'Stock batches whose product no longer exists',
            'stock_batch_attribute_invalid' => 'Stock batches with an invalid combination snapshot',
            'stock_batch_invalid_economics' => 'Stock batches with an invalid price or currency snapshot',
            'stock_batch_invalid_vocabulary' => 'Stock batches with an unknown supply mode or status',
            'stock_batch_invalid_dates' => 'Stock batches whose expiry date precedes production',
            'stock_batch_expired_with_balance' => 'Expired stock batches that still hold stock',
            'stock_batch_archived_with_balance' => 'Archived stock batches with a non-zero balance',
            'stock_batch_duplicate_code' => 'Duplicate stock batch codes',
            'stock_batch_duplicate_supplier_lot' => 'Duplicate supplier lot references within one offer',
            'stock_batch_test_fixture' => 'Stock batch test fixtures still present',
            'stock_movement_without_batch' => 'Ledger movements whose batch is missing',
            'stock_movement_without_location' => 'Ledger movements whose storage location is missing',
            'stock_movement_zero_delta' => 'Ledger movements that change nothing',
            'stock_movement_sign_mismatch' => 'Ledger movements whose sign contradicts their type',
            'stock_movement_duplicate_idempotency' => 'Duplicate idempotency keys in the ledger',
            'stock_transfer_incomplete_pair' => 'Transfers missing one of their two sides',
            'stock_transfer_too_many_sides' => 'Transfer correlations with more than two sides',
            'stock_transfer_pair_not_balanced' => 'Transfer pairs that do not sum to zero',
            'stock_transfer_pair_cross_batch' => 'Transfer pairs spread across two batches',
            'stock_transfer_same_location' => 'Transfers whose source and destination are the same',
            'stock_transfer_side_corrected_alone' => 'One side of a transfer reversed on its own',
            'stock_transfer_partial_reversal' => 'Transfers where only one side carries a reversal',
            'stock_transfer_corrected_twice' => 'Transfers corrected more than once',
            'stock_correction_pair_incomplete' => 'Transfer corrections with only one side written',
            'stock_correction_pair_not_balanced' => 'Transfer correction pairs that do not sum to zero',
            'stock_batch_multiple_openings' => 'Stock batches with more than one opening balance',
            'stock_batch_open_without_opening' => 'Stock batches in use without an opening balance',
            'stock_batch_draft_with_balance' => 'Draft stock batches that already hold stock',
            'stock_opening_on_ineligible_batch' => 'Opening balances declared on a blocked, closed or archived batch',
            'stock_opening_missing_reason' => 'Opening balances with no reason',
            'stock_opening_employee_without_actor' => 'Employee opening balances that name no employee',
            'stock_opening_reference_actor_mismatch' => 'Opening balances whose reference and actor disagree',
            'stock_opening_conflicting_payload' => 'Stock batches with conflicting opening balances',
            'stock_movement_reversed_twice' => 'Ledger movements reversed more than once',
            'stock_reversal_sign_invalid' => 'Corrections that do not exactly reverse their original',
            'stock_movement_missing_reason' => 'Manual adjustments or corrections with no reason',
            'stock_movement_invalid_actor' => 'Ledger movements with an invalid actor',
            'stock_movement_invalid_reference' => 'Ledger movements with an unknown reference type',
            'stock_movement_predates_batch' => 'Ledger movements created before their batch',
            'stock_movement_inactive_location' => 'Ledger movements in an inactive storage location',
            'stock_movement_non_storage_point' => 'Ledger movements in a sales point that cannot store stock',
            'stock_opening_invalid_location_type' => 'Opening balances in an invalid location type',
            'stock_movement_into_closed_batch' => 'Ledger movements posted to a closed or archived batch',
            'stock_intended_null_as_zero' => 'Ledger references stored as a misleading zero instead of NULL',
            'stock_movement_test_fixture' => 'Ledger test fixtures still present',
            'stock_negative_balance_by_location' => 'Negative stock balance in a storage location',
            'stock_negative_balance_by_batch' => 'Negative stock balance on a batch',
            'stock_usage_guard_not_registered' => 'A usage guard has stopped counting stock dependencies',
            'stock_append_only_surface_violated' => 'The ledger repository exposes a mutation method',
            'stock_available_written_by_twiza' => 'A file other than the writer touches PrestaShop stock_available',
            'availability_sellable_location_blocked_batch' => 'Sellable locations holding stock from a blocked batch',
            'availability_sellable_location_expired_batch' => 'Sellable locations holding expired stock',
            'availability_sellable_location_archived_batch' => 'Sellable locations holding stock from a closed or archived batch',
            'availability_balance_in_inactive_location' => 'Stock sitting in an inactive storage location',
            'availability_balance_under_inactive_point' => 'Stock sitting under an inactive sales point',
            'availability_balance_without_storage_capability' => 'Stock at a sales point that cannot store stock',
            'availability_product_snapshot_missing' => 'Stock whose product no longer exists in the catalogue',
            'availability_combination_snapshot_invalid' => 'Stock whose combination no longer resolves',
            'availability_negative_derived_balance' => 'Negative derived balance at a batch and location',
            'availability_quarantine_batch_in_sellable_location' => 'A quarantined batch sitting in a sellable location',
            'availability_open_batch_in_quarantine_location' => 'An open batch sitting in a quarantine location',
            'availability_general_location_excluded_quantity' => 'Stock in general storage, excluded by availability policy V1',
            'availability_display_location_excluded_quantity' => 'Stock on display, excluded by availability policy V1',
            'availability_offer_invalid_preparation_range' => 'Offers whose preparation range cannot be quoted',
            'availability_made_to_order_zero_preparation' => 'Made-to-order offers claiming no preparation time',
            'availability_active_offer_ineligible_cooperative' => 'Active offers under an ineligible cooperative',
            'availability_negative_amount' => 'Availability answers containing a negative amount',
            'availability_breakdown_not_reconciled' => 'Availability breakdowns that do not reconcile to the physical total',
            'availability_sellable_exceeds_physical' => 'Availability answers where sellable exceeds physical',
            'availability_unknown_exclusion_reason' => 'Availability answers citing an unknown exclusion reason',
            'availability_policy_version_missing' => 'Availability answers with no policy version',
            'availability_query_budget_exceeded' => 'Availability answers exceeding the query budget',
            'availability_writes_stock_available' => 'An availability file writes to stock_available',
            'availability_registers_hook' => 'An availability file registers a hook',
            'availability_front_office_output' => 'An availability file produces front-office output',
            'availability_reservation_entity' => 'An availability file defines a reservation or allocation entity',
            'availability_test_fixture' => 'Availability test fixtures still present',
            'availability_service_unavailable' => 'The availability service could not answer',
            /* P8 — cart and order contexts. */
            'cart_context_without_plan' => 'Cart contexts with no item plan',
            'cart_context_with_duplicate_line' => 'Baskets holding the same article twice',
            'cart_context_over_basket_cap' => 'Baskets with more lines than a basket may hold',
            'cart_item_plan_without_context' => 'Item plans whose context is missing',
            'cart_context_duplicate_token_hash' => 'Cart contexts sharing a token hash',
            'cart_context_token_hash_malformed' => 'Cart contexts with a malformed token hash',
            'cart_context_expired_but_active' => 'Cart contexts past their expiry but still active',
            'cart_context_consumed_without_order_context' => 'Consumed contexts with no order attached',
            'order_context_without_consumed_context' => 'Attached orders whose context was never consumed',
            'cart_context_attached_to_many_orders' => 'Cart contexts attached to more than one order',
            'order_attached_to_many_contexts' => 'Orders attached to more than one context',
            'order_context_missing_order' => 'Order contexts referencing a missing order',
            'order_context_missing_cart' => 'Order contexts referencing a missing cart',
            'order_context_cart_differs_from_order' => 'Order contexts whose cart differs from the order cart',
            'order_context_invalid_attachment_status' => 'Order contexts with an unknown attachment status',
            'cart_context_submitted_never_attached' => 'Contexts submitted long ago and never attached',
            'cart_context_invalid_status' => 'Cart contexts with an unknown status',
            'cart_context_invalid_sales_channel' => 'Cart contexts with an unknown sales channel',
            'cart_context_unsupported_sales_channel' => 'Cart contexts on a channel that is not operational',
            'cart_context_invalid_fulfillment_mode' => 'Cart contexts with an unknown fulfilment mode',
            'cart_context_invalid_fulfillment_policy' => 'Cart contexts with an unknown fulfilment policy',
            'cart_context_unsupported_fulfillment_policy' => 'Cart contexts on a fulfilment policy that is not implemented',
            'kiosk_context_without_device' => 'Kiosk contexts that name no device',
            'kiosk_context_device_not_registered' => 'Kiosk contexts naming a machine nobody registered',
            'kiosk_context_device_at_other_point' => 'Kiosk contexts served by a machine in another showroom',
            'kiosk_device_active_without_status' => 'Kiosk machines marked active without the active status',
            'kiosk_device_without_sales_point' => 'Kiosk machines standing in no sales point',
            'kiosk_device_invalid_status' => 'Kiosk machines with a status outside the vocabulary',
            'cart_context_missing_policy_version' => 'Cart contexts with no availability policy version',
            'cart_item_plan_marked_delivery_promise' => 'Quotes marked as a delivery promise',
            'cart_item_plan_non_positive_quantity' => 'Item plans with a non-positive quantity',
            'cart_item_plan_payload_hash_malformed' => 'Item plans with a malformed payload hash',
            'attachment_failure_invalid_code' => 'Attachment failures with an unknown code',
            'cart_item_plan_null_attribute_sentinel' => 'Item plans with a NULL combination instead of the zero sentinel',
            'cart_context_zero_date_sentinel' => 'Cart contexts storing a zero-date sentinel',
            'order_context_product_mismatch' => 'Attached orders whose product differs from the plan',
            'order_context_combination_mismatch' => 'Attached orders whose combination differs from the plan',
            'order_context_quantity_mismatch' => 'Attached orders whose quantity differs from the plan',
            'order_context_line_count_mismatch' => 'Attached orders whose line count differs from the plan',
            'order_context_plan_not_in_order' => 'Planned articles that never reached the order',
            'cart_item_plan_payload_hash_mismatch' => 'Item plans whose payload no longer matches its hash',
            'order_context_snapshot_drift' => 'Order contexts whose snapshot drifted from the context',
            'token_replay_suspected' => 'Contexts whose token was presented repeatedly',
            'attachment_failures_recorded' => 'Attachment failures recorded',
            'token_material_too_long_for_fingerprint' => 'Token material longer than a fingerprint should be',
            'context_stores_personal_data' => 'Context tables carrying a personal-data column',
            'test_context_present' => 'TEST cart contexts still present',
            'cart_context_writes_stock_available' => 'A cart-context file writes to stock_available',
            'cart_context_defines_reservation' => 'A cart-context file defines a reservation or allocation',
            'cart_context_touches_stock_ledger' => 'A cart-context file touches the stock ledger',
            'cart_context_creates_sale_out' => 'A cart-context file creates a sale_out',
            'cart_context_front_office_output' => 'A cart-context file produces front-office output',
            /* P8.5 — submission binding and transport evidence. */
            'token_transport_legacy_cookie_used' => 'Orders attached through the deprecated cookie transport',
            'token_transport_invalid' => 'Order contexts with an unknown token transport',
            'token_transport_missing_evidence' => 'Order contexts with no token transport recorded',
            'token_cookie_post_mismatch' => 'Submissions where the POST and cookie tokens disagreed',
            'contract_required_without_token' => 'Contract-required submissions that carried no token',
            'quickorder_extension_point_unavailable' => 'Quick Order does not expose its submission extension point',
            'quickorder_version_unexpected' => 'Quick Order is not the version this contract was agreed against',
            'contract_listener_unavailable' => 'The TWIZA contract block is missing',
            'verification_run_left_open' => 'Verification runs left open by an interrupted harness',
            'verification_orders_present' => 'Verification orders still present in the shop',
            'contract_entry_point_enabled' => 'The contract entry point is switched on',
            'contract_required_without_entry_point' => 'A plan is required while no page issues one',
            'token_plaintext_in_failure_log' => 'Token-shaped material found in the failure log',
            'harness_uses_generic_purge' => 'The verification harness reaches for a generic purge',
            'multiple_contexts_per_session_informational' => 'Several live contexts at once (normal multi-tab behaviour)',
            'order_context_transport_not_post' => 'Order contexts not bound through the POST transport',
            'prevalidation_hook_unavailable' => 'Quick Order exposes no pre-validation hook',
            'front_office_beyond_contract_block' => 'Front-office output beyond the contract block',
            /* BADGE-1 — what a badge points at, and whether it still exists. */
            'badge_assignment_orphan_product' => 'Badges assigned to a product that is no longer in the catalogue',
            'badge_assignment_orphan_cooperative' => 'Badges assigned to a cooperative that no longer exists',
            'badge_assignment_orphan_category' => 'Badges assigned to a category that no longer exists',
            'badge_assignment_unknown_entity_type' => 'Badge assignments naming a kind of thing this module does not define',
            'badge_assignment_outside_scope' => 'Badges sitting on a kind of thing their own scope excludes',
            'badge_active_without_any_name' => 'Active badges nobody has named in any language',
            'badge_translation_orphan' => 'Badge names whose badge is missing',
            'badge_attestation_orphan' => 'Verifications whose assignment is gone',
            'badge_attestation_on_description' => 'Verifications recorded against a descriptive badge',
            'badge_live_attestation_duplicated' => 'More than one live verification on one assignment',
            /* ADR-327 §2. */
            'badge_attestation_ending' => 'Certificates ending within 30 days, or already ended — renew them on the badges screen',
            'badge_orphan_check_missing' => 'A kind of thing badges can sit on with no orphan check watching it',
            /* 2026-10-12 — badges issued by an institution, medals on the product's photo. */
            'badge_institutional_not_claim' => 'Badges marked as issued by an institution that are not claims',
            'badge_institutional_without_institution' => 'Institutional badges with no institution name in a language that names them',
            /* P9 — reservations and batch allocation. */
            /* P12 — money owed because goods left. */
            'settlement_period_invalid_dates' => 'Settlement periods whose start is not before their end',
            'settlement_period_overlap' => 'Overlapping settlement periods that would settle the same movements twice',
            'settlement_period_invalid_status' => 'Settlement periods with an undeclared status',
            'settlement_period_without_employee' => 'Settlement periods with no opening employee',
            'settlement_period_stale_policy' => 'Settlement periods written by an older policy version',
            'settlement_cancelled_period_with_statements' => 'Cancelled periods that still hold statements',
            'settlement_statement_without_period' => 'Statements whose period is missing',
            'settlement_statement_without_cooperative_snapshot' => 'Statements naming no cooperative',
            'settlement_statement_duplicate_scope' => 'More than one statement for the same cooperative, period and currency',
            'settlement_statement_without_lines' => 'Statements with no lines',
            'settlement_statement_invalid_status' => 'Statements with an undeclared status',
            'settlement_statement_currency_not_mad' => 'Statements in a currency this version does not settle',
            'settlement_approved_without_employee' => 'Approved statements with no approving employee',
            'settlement_approved_without_timestamp' => 'Approved statements with no approval time',
            'settlement_approved_without_hash' => 'Approved statements with no frozen fingerprint',
            'settlement_unapproved_with_hash' => 'Unapproved statements carrying a fingerprint',
            'settlement_statement_stale_policy' => 'Statements calculated by an older policy version',
            'settlement_archived_cooperative_unpaid' => 'Unpaid statements owed to an archived or missing cooperative',
            'settlement_line_without_statement' => 'Settlement lines whose statement is missing',
            'settlement_line_without_movement' => 'Settlement lines whose stock movement is missing',
            'settlement_line_movement_not_sale' => 'Settlement lines priced against something that was not a sale',
            'settlement_line_movement_wrong_sign' => 'Settlement lines against a movement that added stock',
            'settlement_movement_settled_twice' => 'Stock movements settled more than once',
            'settlement_line_quantity_mismatch' => 'Settlement lines whose quantity differs from the movement',
            'settlement_line_batch_mismatch' => 'Settlement lines naming a different batch than the movement',
            'settlement_line_price_not_batch_snapshot' => 'Settlement lines priced from something other than the batch snapshot',
            'settlement_line_cooperative_mismatch' => 'Settlement lines naming a different cooperative than the batch',
            'settlement_line_currency_not_mad' => 'Settlement lines in a currency this version does not settle',
            'settlement_line_quantity_not_positive' => 'Settlement lines with a non-positive quantity',
            'settlement_line_supply_mode_ineligible' => 'Settlement lines for a supply mode that does not settle on sale',
            'settlement_line_amount_mismatch' => 'Settlement lines whose amount is not quantity times unit price',
            'settlement_gross_mismatch' => 'Statements whose gross differs from the sum of their lines',
            'settlement_adjustment_total_mismatch' => 'Statements whose adjustment total differs from their adjustments',
            'settlement_net_mismatch' => 'Statements whose net is not gross plus adjustments',
            'settlement_eligible_quantity_mismatch' => 'Statements whose quantity differs from the sum of their lines',
            'settlement_line_count_mismatch' => 'Statements whose line count is wrong',
            'settlement_adjustment_invalid_type' => 'Adjustments with an undeclared type',
            'settlement_adjustment_not_positive' => 'Adjustments with a non-positive amount',
            'settlement_adjustment_without_reason' => 'Adjustments with no reason or no employee',
            'settlement_adjustment_after_approval' => 'Adjustments recorded after the statement was approved',
            'settlement_payment_without_statement' => 'Recorded payments whose statement is missing',
            'settlement_payment_invalid_amount' => 'Recorded payments with a non-positive amount or no employee',
            'settlement_payment_currency_not_mad' => 'Recorded payments in a currency this version does not settle',
            'settlement_payment_exceeds_net' => 'Statements with more recorded than is owed',
            'settlement_paid_with_balance_outstanding' => 'Statements marked paid with a balance still outstanding',
            'settlement_unpaid_with_full_payments' => 'Statements marked unpaid with payments recorded against them',
            /* P14 — stock coexistence. */
            'coexistence_module_writes_stock_available' => 'TWIZA code writing to PrestaShop stock_available',
            'coexistence_module_calls_stockavailable_api' => 'TWIZA code outside the writer calling the StockAvailable API',
            'coexistence_unattended_mode_implemented' => 'A mode that writes stock without a person deciding has been implemented',
            'coexistence_multi_shop_unsupported' => 'This installation has more than one shop, which TWIZA cannot publish to',
            'coexistence_products_span_shops' => 'Products whose stock rows span more than one shop',
            'coexistence_mode_unknown' => 'The stored coexistence mode is not a declared one',
            'coexistence_mode_not_implemented' => 'The stored coexistence mode is declared but not built',
            'coexistence_write_would_be_permitted' => 'A stock_available write is permitted in a mode that was never granted one',
            'publication_table_missing' => 'A publication table is missing',
            'publication_unique_key_missing' => 'A publication unique key is missing',
            'publication_stuck_applying' => 'A publication was claimed and never finished',
            'publication_applied_without_date' => 'A line is marked applied with no date',
            'publication_reverted_without_quantity' => 'A line is marked restored with no restored quantity',
            'publication_never_verified' => 'A publication wrote quantities and was never measured afterwards',
            'publication_recovery_never_finished' => 'A recovery attempt started and never finished',
            'publication_recovery_counts_disagree' => 'A recovery attempt\'s counts do not add up to what was pending',
            'publication_recovery_orphaned' => 'A recovery attempt names a publication that does not exist',
            'publication_recovery_attempt_duplicated' => 'One publication has two recovery attempts with the same number',
            'parity_snapshot_table_missing' => 'The parity snapshot table is missing',
            'parity_snapshot_unique_key_missing' => 'The parity snapshot unique key is missing',
            'parity_snapshot_invalid_classification' => 'A parity snapshot with an undeclared classification',
            'parity_snapshot_invalid_risk' => 'A parity snapshot with an undeclared risk',
            'parity_snapshot_without_employee' => 'A parity measurement with no employee behind it',
            'parity_snapshot_without_policy_version' => 'A parity snapshot with no policy version',
            'parity_snapshot_magnitude_mismatch' => 'A divergence whose magnitude is not the difference',
            'parity_snapshot_magnitude_on_agreed_row' => 'A magnitude recorded on a row that agrees',
            'parity_snapshot_untracked_marked_divergent' => 'An untracked product counted as a divergence',
            'parity_snapshot_duplicate_row_in_run' => 'The same product measured twice in one run',
            'parity_snapshot_negative_shop_quantity' => 'PrestaShop publishing a negative quantity',
            /* SSP-1 — cooperative identity and tenant authorization. */
            'access_customer_missing' => 'Cooperative memberships whose PrestaShop customer is gone',
            'access_membership_not_reachable' => 'Memberships nobody can sign in to — a placeholder address or a switched-off customer',
            'access_cooperative_missing' => 'Cooperative memberships whose cooperative no longer exists',
            'access_invalid_role' => 'Cooperative memberships carrying a role this version does not know',
            'access_customer_multiple_active_memberships' => 'Customers holding more than one active cooperative membership',
            'access_active_membership_ineligible_cooperative' => 'Active memberships to a cooperative that is not approved, verified and active',
            'access_revocation_state_inconsistent' => 'Memberships whose active flag and revocation date disagree',
            'access_grant_without_employee' => 'Cooperative memberships with no employee behind the grant',
            'access_audit_unknown_action' => 'SSP audit events carrying an action this version does not know',
            /* SSP-2 — the cooperative-facing surface. */
            'access_cardinality_guard_missing' => 'The database guard that allows one active cooperative membership per customer is missing',
            'access_space_trusts_request_cooperative' => 'SSP code reading a cooperative identifier from the request',
            'access_space_write_action_present' => 'A write control on the read-only cooperative area',
            'coexistence_oversell_risk_rows' => 'Rows where the shop publishes more than TWIZA can supply',
            'coexistence_undersell_risk_rows' => 'Rows where TWIZA holds sellable stock the shop is not offering',
            'coexistence_ledger_negative_rows' => 'Rows where the TWIZA ledger nets below zero',
            'coexistence_never_measured' => 'Stock coexistence has never been measured',
            'settlement_created_stock' => 'Settlement code creating stock, a movement or a product change',
            'settlement_bank_execution_or_credentials' => 'Settlement code executing a bank operation or storing credentials',
            'settlement_float_arithmetic' => 'Settlement code using float arithmetic on money',
            'settlement_customer_pii' => 'Settlement code storing customer personal data',
            /* P11.5 — a promise is aged by when goods were due. */
            'inbound_age_uses_updated_at' => 'Inbound age calculated from updated_at instead of an operational date',
            'inbound_age_duplicated_calculation' => 'A second staleness calculation outside the canonical policy',
            'inbound_age_sql_date_arithmetic' => 'Inbound age computed in SQL instead of the policy',
            'inbound_age_policy_impure' => 'The inbound age policy reading a database or a clock',
            'inbound_age_policy_unavailable' => 'The canonical inbound age policy could not be loaded',
            'inbound_age_policy_not_applied' => 'Outstanding inbound not classified by the age policy',
            'inbound_missing_operational_dates' => 'Expected shipments with no expected, shipped or arrival date',
            'inbound_arrived_without_arrival_date' => 'Arrived shipments with no arrival date recorded',
            'inbound_zero_date_sentinel' => 'Shipments carrying a zero-date sentinel',
            'inbound_expected_before_created' => 'Shipments expected before they were created',
            'inbound_arrived_before_shipped' => 'Shipments arrived before they were shipped',
            'inbound_closure_exceeds_expected' => 'Remainder closures larger than the shipment ever expected',
            'inbound_stale_and_expected_together' => 'Unresolved needs holding both stale and expected inbound',
            'inbound_negative_remaining' => 'Shipment lines received beyond their expected quantity',
            'acknowledgement_without_employee' => 'Operator-recorded acknowledgements with no employee',
            'inbound_policy_version_missing' => 'Needs stored without a policy version',
            'p11_5_stock_mutation' => 'Inbound age code creating stock or a movement',
            'p11_5_stock_available_write' => 'Inbound age code writing to stock_available',
            'p11_5_product_modification' => 'Inbound age code modifying products',
            'inbound_test_fixture_present' => 'TEST shipment fixtures still present',
            /* P11 — thresholds, arithmetic, and a request that is not stock. */
            'replenishment_policy_without_product' => 'Replenishment policies whose product is missing',
            'replenishment_policy_invalid_combination' => 'Replenishment policies naming a combination that does not exist',
            'replenishment_policy_without_sales_point' => 'Replenishment policies whose sales point is missing',
            'replenishment_policy_duplicate_active' => 'More than one active policy for the same product and sales point',
            'replenishment_policy_target_not_above_reorder' => 'Policies whose target is not above the reorder point',
            'replenishment_policy_invalid_order_bounds' => 'Policies with an invalid minimum or maximum order quantity',
            'replenishment_policy_invalid_status' => 'Policies with an undeclared status',
            'replenishment_policy_stale_version' => 'Policies written by an older policy version',
            'replenishment_need_without_policy' => 'Needs whose policy is missing',
            'replenishment_need_arithmetic_mismatch' => 'Needs whose stored arithmetic does not add up',
            'replenishment_need_negative_suggestion' => 'Needs suggesting a negative quantity',
            'replenishment_need_stale_policy_version' => 'Needs calculated by an older policy version',
            'replenishment_stale_inbound_counted' => 'Needs counting stale expected inbound as real supply',
            'replenishment_closed_remainder_mismatch' => 'Closures claiming more than the shipment ever expected',
            'replenishment_closure_without_shipment_item' => 'Remainder closures whose shipment line is missing',
            'replenishment_need_unresolved_after_conversion' => 'Needs still unresolved after their request became a shipment',
            'replenishment_need_resolution_incomplete' => 'Needs marked resolved without saying how',
            'replenishment_request_without_sales_point' => 'Requests whose sales point is missing',
            'replenishment_request_without_items' => 'Requests with no lines',
            'replenishment_item_without_request' => 'Request lines whose request is missing',
            'replenishment_item_invalid_requested_quantity' => 'Request lines with a non-positive requested quantity',
            'replenishment_item_invalid_approved_quantity' => 'Request lines with a non-positive approved quantity',
            'replenishment_approved_item_without_offer' => 'Approved request lines with no offer, and therefore no cooperative',
            'replenishment_request_invalid_status' => 'Requests with an undeclared status',
            'replenishment_request_invalid_source' => 'Requests with an undeclared source',
            'replenishment_reserved_source_written' => 'Requests written with a source this phase never uses',
            'replenishment_approved_without_employee' => 'Approved requests with no approving employee',
            'replenishment_approved_without_timestamp' => 'Approved requests with no approval time',
            'replenishment_cancelled_without_reason' => 'Cancelled requests with no reason or no employee',
            'replenishment_request_without_requester' => 'Requests with no requesting employee',
            'replenishment_item_offer_missing' => 'Request lines whose offer no longer exists',
            'replenishment_item_offer_product_mismatch' => 'Request lines whose offer is for a different product',
            'replenishment_item_offer_combination_mismatch' => 'Request lines whose offer is for a different combination',
            'replenishment_item_offer_not_eligible' => 'Live request lines whose offer is no longer eligible',
            'replenishment_item_cooperative_not_eligible' => 'Live request lines whose cooperative is no longer eligible',
            'replenishment_quoted_price_invalid' => 'Request lines with a negative quoted price',
            'replenishment_quoted_currency_not_mad' => 'Request lines quoted in a currency other than MAD',
            'replenishment_quoted_supply_mode_invalid' => 'Request lines with an undeclared supply mode',
            'replenishment_quoted_preparation_invalid' => 'Request lines whose preparation range is inverted',
            'replenishment_converted_without_shipment' => 'Requests marked converted with no shipment behind them',
            'replenishment_duplicate_conversion' => 'Request lines converted into more than one shipment line',
            'replenishment_link_without_request_item' => 'Shipment links whose request line is missing',
            'replenishment_link_without_shipment_item' => 'Shipment links whose shipment line is missing',
            'replenishment_shipment_quantity_mismatch' => 'Shipments expecting a different quantity than was approved',
            'replenishment_shipment_destination_mismatch' => 'Shipments sent to a different point than the request',
            'replenishment_shipment_cooperative_mismatch' => 'Shipments raised against a different cooperative than the offer',
            'p11_created_stock' => 'Replenishment code creating stock, a movement or a receipt',
            'p11_product_modification' => 'Replenishment code modifying products',
            'p11_unapproved_hook' => 'Replenishment code registering or handling a hook',
            'p11_settlement_entity' => 'Replenishment code defining a settlement or payment entity',
            /* P10 — fulfillment and the sale that proves stock left. */
            'fulfillment_without_order' => 'Fulfillments whose order is missing',
            'fulfillment_without_order_context' => 'Fulfillments whose order context is missing',
            'fulfillment_without_reservation' => 'Fulfillments whose reservation is missing',
            'fulfillment_reservation_not_confirmed' => 'Fulfillments planned against an unconfirmed reservation',
            'duplicate_fulfillment_per_context' => 'Order contexts with more than one fulfillment',
            'fulfillment_payload_hash_mismatch' => 'Fulfillments whose payload no longer matches the order context',
            'fulfillment_without_item' => 'Fulfillments with no item',
            'fulfillment_item_without_fulfillment' => 'Fulfillment items whose fulfillment is missing',
            'fulfillment_item_without_order_detail' => 'Fulfillment items whose order line is missing',
            'fulfillment_item_without_reservation_item' => 'Fulfillment items whose reservation item is missing',
            'fulfillment_allocation_without_item' => 'Fulfillment allocations with no item',
            'fulfillment_allocation_without_source' => 'Fulfillment allocations whose reservation allocation is missing',
            'fulfillment_invalid_type' => 'Fulfillments with an undeclared type',
            'fulfillment_invalid_status' => 'Fulfillments with an undeclared status',
            'fulfillment_invalid_delivery_mode' => 'Fulfillments with an undeclared delivery mode',
            'fulfillment_mode_type_mismatch' => 'Fulfillments whose type contradicts their delivery mode',
            'fulfillment_context_mode_mismatch' => 'Fulfillments whose delivery mode differs from the order context',
            'fulfillment_item_invalid_status' => 'Fulfillment items with an undeclared status',
            'fulfillment_partial_status_written' => 'Fulfillments written as partially completed, which P10 never does',
            'fulfillment_item_partial_status_written' => 'Fulfillment items written as partially consumed, which P10 never does',
            'fulfillment_invalid_failure_code' => 'Fulfillments with an undeclared failure code',
            'fulfillment_allocation_invalid_reason' => 'Fulfillment allocations with no allocation reason',
            'fulfillment_item_product_mismatch' => 'Fulfillment items whose product differs from the order line',
            'fulfillment_item_combination_mismatch' => 'Fulfillment items whose combination differs from the order line',
            'fulfillment_item_requested_mismatch' => 'Fulfillment items whose requested quantity differs from the order line',
            'fulfillment_item_planned_below_requested' => 'Fulfillment items planned below the requested quantity',
            'fulfillment_item_planned_mismatch_reservation' => 'Fulfillment items planning more than the reservation held',
            'fulfillment_allocation_sum_mismatch' => 'Fulfillment items whose allocations do not sum to the planned quantity',
            'fulfillment_allocation_quantity_invalid' => 'Fulfillment allocations with a non-positive quantity',
            'fulfillment_snapshot_diverged' => 'Fulfillment allocations that no longer match the reservation they were copied from',
            'fulfillment_consumed_above_planned' => 'Fulfillment items that consumed more than they planned',
            'fulfillment_completed_with_partial_quantity' => 'Fulfillments completed without consuming everything planned',
            'completed_fulfillment_without_movement' => 'Fulfillments completed with no sale movement behind them',
            'sale_movement_without_fulfillment' => 'Sale movements that belong to no fulfillment',
            'sale_movement_wrong_sign' => 'Sale movements that add stock instead of removing it',
            'sale_movement_without_allocation_line' => 'Sale movements whose allocation line is missing',
            'duplicate_sale_for_allocation' => 'Allocations that left the ledger more than once',
            'sale_movement_quantity_mismatch' => 'Sale movements whose quantity differs from the allocation',
            'sale_movement_batch_location_mismatch' => 'Sale movements taken from a batch or location nobody planned',
            'sale_movement_invalid_reason' => 'Sale movements with no recognised handover, pickup or dispatch reason',
            'sale_movement_invalid_actor' => 'Sale movements not recorded by an employee',
            'reservation_consumed_too_early' => 'Reservations marked consumed before their movements exist',
            'reservation_confirmed_despite_consumption' => 'Reservations still holding stock that has already left',
            'consumed_reservation_still_allocating' => 'Consumed reservations with no fulfillment behind them',
            'confirmed_reservation_without_fulfillment' => 'Confirmed reservations that were never planned',
            'failed_fulfillment_with_movements' => 'Failed fulfillments that nonetheless have sale movements',
            'p10_stock_available_write' => 'P10 code writing to stock_available',
            'p10_product_modification' => 'P10 code modifying products',
            'p10_unapproved_hook' => 'P10 code registering or handling a hook',
            'p10_out_of_scope_entity' => 'P10 code defining a replenishment or settlement entity',
            'reservation_without_cart_context' => 'Reservations whose cart context is missing',
            'reservation_without_item' => 'Reservations with no item line',
            'reservation_with_duplicate_item' => 'Reservations holding the same article twice',
            'reservation_item_without_reservation' => 'Item lines whose reservation is missing',
            'allocation_without_item' => 'Allocations with no item line',
            'allocation_without_batch' => 'Allocations pointing at a missing batch',
            'allocation_without_location' => 'Allocations pointing at a missing location',
            'reservation_item_product_mismatch' => 'Reservation lines whose product differs from the plan',
            'reservation_item_combination_mismatch' => 'Reservation lines whose combination differs from the plan',
            'reservation_item_quantity_mismatch' => 'Reservation lines whose quantity differs from the plan',
            'reservation_item_quantities_do_not_add_up' => 'Reservation lines where reserved plus unreserved is not requested',
            'allocation_sum_differs_from_reserved' => 'Allocations that do not add up to the reserved quantity',
            'allocation_non_positive_quantity' => 'Allocations of zero or fewer units',
            'reservation_duplicate_idempotency_key' => 'Reservations sharing an idempotency key',
            'duplicate_holding_reservation_per_context' => 'Cart contexts holding more than one reservation',
            'orphan_allocation' => 'Allocations whose reservation is gone',
            'batch_location_over_reserved' => 'Batches reserved beyond their ledger balance',
            'stale_quote_difference' => 'Ordered contexts with no reservation recorded',
            'active_reservation_past_expiry' => 'Active reservations already past their expiry',
            'terminal_reservation_still_counted' => 'Released or expired reservations still counted as holding',
            'confirmed_reservation_without_order_context' => 'Confirmed reservations with no order context',
            'reservation_order_context_missing' => 'Reservations pointing at a missing order context',
            'holding_reservation_under_consumed_context' => 'Live reservations under an already-consumed context',
            'order_context_without_confirmed_reservation' => 'Orders with no confirmed reservation',
            'active_reservation_older_than_threshold' => 'Active reservations older than the threshold',
            'confirmed_reservation_released' => 'Confirmed reservations that were released',
            'invalid_release_reason' => 'Reservations released for an unknown reason',
            'released_on_known_order_failure' => 'Reservations released after a known order failure',
            'reservation_invalid_status' => 'Reservations with an unknown status',
            'reservation_consumed_without_fulfillment' => 'Reservations marked consumed with no completed fulfilment',
            'reservation_invalid_actor' => 'Reservations created by an unknown actor type',
            'reservation_missing_policy_version' => 'Reservations with a wrong or missing policy version',
            'allocation_duplicate_rank' => 'Allocations sharing a rank within one reservation',
            'allocation_invalid_reason' => 'Allocations with an unknown allocation reason',
            'reservation_item_invalid_result' => 'Reservation lines with an unknown result',
            'allocation_batch_ineligible' => 'Live allocations against a batch that is no longer eligible',
            'allocation_location_inactive' => 'Live allocations in a location that is no longer sellable',
            'allocation_sales_point_inactive' => 'Live allocations at a sales point that is no longer active',
            'allocation_outside_requested_sales_point' => 'Allocations outside the sales point the customer asked for',
            'test_reservation_present' => 'TEST reservations still present',
            'reservation_stores_personal_data' => 'Reservation tables carrying a personal-data column',
            'reservation_plaintext_token' => 'Token-shaped material in a reservation row',
            'reservation_creates_stock_movement' => 'A reservation file writes a stock movement',
            'reservation_creates_sale_out' => 'A reservation file creates a sale_out',
            'reservation_writes_stock_available' => 'A reservation file writes to stock_available',
            'reservation_registers_hook' => 'A reservation file registers a hook',
            'reservation_front_office_output' => 'A reservation file produces front-office output',
            'reservation_defines_fulfilment_entity' => 'A reservation file defines a fulfilment or shipment entity',
            'quickorder_baseline_changed' => 'Quick Order is not the accepted baseline version',
            'reservation_service_unavailable' => 'The reservation service could not be loaded',
            /* P7A.5 — one policy, still one policy. */
            'parity_eligibility_decided_outside_policy' => 'Availability eligibility decided outside the policy',
            'parity_sellability_computed_in_sql' => 'Sellability computed in SQL instead of the policy',
            'parity_sql_reads_its_own_clock' => 'Availability SQL reading the database server clock',
            'parity_policy_queries_database' => 'The availability policy queries the database',
            'parity_policy_reads_clock_itself' => 'The availability policy reads the clock itself',
            'parity_factual_row_missing_columns' => 'Factual rows missing columns the policy requires',
            'parity_bucket_not_declared' => 'Classification buckets that are not declared',
            'parity_location_type_without_bucket' => 'Location types that map to no bucket',
            'parity_policy_version_declared_twice' => 'The policy version is declared in more than one place',
            'parity_physical_total_differs' => 'Detailed and summary physical totals disagree',
            'parity_sellable_total_differs' => 'Detailed and summary sellable totals disagree',
            'parity_excluded_total_differs' => 'Detailed and summary excluded totals disagree',
            'parity_exclusion_reason_differs' => 'Detailed and summary exclusion reasons disagree',
            'parity_sales_point_total_differs' => 'Sales-point totals disagree with the summary',
            'parity_buckets_do_not_partition_physical' => 'Buckets do not add up to the physical total',
            'parity_fallback_marked_guaranteed' => 'A product-level fallback offer marked as guaranteed',
            'parity_probe_unavailable' => 'The availability parity probe could not run',
            'receiving_shipment_without_cooperative' => 'Shipments without a cooperative',
            'receiving_shipment_without_point' => 'Shipments without a destination sales point',
            'receiving_item_without_offer' => 'Shipment items whose offer is missing',
            'receiving_item_offer_cooperative_mismatch' => 'Shipment items whose offer belongs to another cooperative',
            'receiving_item_non_positive_quantity' => 'Shipment items with a non-positive expected quantity',
            'receiving_shipment_completed_with_outstanding' => 'Shipments marked completed with quantity still outstanding',
            'receiving_shipment_partial_without_remainder' => 'Shipments marked partially received with nothing remaining',
            'receiving_shipment_status_without_session' => 'Shipments with more than one active receiving session',
            'receiving_shipment_test_fixture' => 'Shipment, session or line test fixtures still present',
            'receiving_multiple_active_sessions' => 'Shipments with more than one active receiving session',
            'receiving_session_destination_mismatch' => 'Receiving sessions sent to a different sales point than their shipment',
            'receiving_committed_without_inspection' => 'Committed sessions with a line that has no completed inspection',
            'receiving_committed_without_movements' => 'Committed sessions that posted no receipt movement',
            'receiving_session_test_fixture' => 'Shipment, session or line test fixtures still present',
            'receiving_line_without_item' => 'Receiving lines whose shipment item is missing',
            'receiving_line_negative_quantity' => 'Receiving lines whose dispositions do not add up to the received quantity',
            'receiving_line_disposition_mismatch' => 'Receiving lines whose dispositions do not add up to the received quantity',
            'receiving_line_shortage_excess_wrong' => 'Receiving lines with an incorrectly derived shortage or excess',
            'receiving_accepted_without_location' => 'Accepted quantities with no accepted storage location',
            'receiving_quarantined_without_location' => 'Quarantined quantities with no quarantine location',
            'receiving_accepted_location_wrong_type' => 'Accepted quantities sent to a location of the wrong type',
            'receiving_quarantine_location_wrong_type' => 'Quarantined quantities sent to a location that is not quarantine',
            'receiving_location_point_mismatch' => 'Receiving lines using a location of another sales point',
            'receiving_cumulative_exceeds_expected' => 'Shipment items received beyond what was expected without a reason',
            'receiving_line_test_fixture' => 'Shipment, session or line test fixtures still present',
            'receiving_intended_null_as_zero' => 'Receiving records storing a misleading zero or date sentinel instead of NULL',
            'receiving_inspection_decision_mismatch' => 'Inspection decisions that contradict the recorded quantities',
            'receiving_inspection_without_employee' => 'Completed inspections that name no employee',
            'receiving_critical_finding_fully_accepted' => 'Critical findings recorded alongside full acceptance',
            'receiving_expired_accepted' => 'Expired goods accepted into stock',
            'receiving_finding_invalid_vocabulary' => 'Findings whose inspection is missing',
            'receiving_inspection_invalid_vocabulary' => 'Inspections whose receiving line is missing',
            'receiving_duplicate_receipt_key' => 'Duplicate receipt batches for one line and disposition',
            'receiving_receipt_wrong_sign' => 'Receipt movements with a non-positive quantity',
            'receiving_receipt_without_reference' => 'Receipt movements without a receiving reference',
            'receiving_receipt_location_mismatch' => 'Receipt movements whose location contradicts their receiving line',
            'receiving_receipt_batch_missing' => 'Receipt movements whose batch is missing',
            'receiving_receipt_batch_snapshot_mismatch' => 'Receipt batches whose snapshots contradict their offer at receipt time',
            'receiving_dispositions_share_batch' => 'Accepted and quarantined quantities merged into one batch',
            'receiving_rejected_created_stock' => 'Rejected quantities that produced a batch or a movement',
            'receiving_duplicate_batch_for_disposition' => 'Duplicate receipt batches for one line and disposition',
            'receiving_opening_with_receiving_reference' => 'Opening balances carrying a receiving reference',
            'receiving_committed_line_altered' => 'Committed sessions with a line that has no completed inspection',
            'receiving_orphan_finding' => 'Findings whose inspection is missing',
            'receiving_orphan_inspection' => 'Inspections whose receiving line is missing',
            'receiving_orphan_line' => 'Receiving lines whose session is missing',
            'receiving_orphan_session' => 'Receiving sessions whose shipment is missing',
            'receiving_orphan_shipment_item' => 'Shipment items whose shipment is missing',
            'receiving_usage_guard_not_registered' => 'A receiving usage guard has stopped counting its dependencies',
            'module_row_missing' => 'The module is reported installed but has no module row',
            'module_row_version_invalid' => 'The module row holds an invalid version string',
            'module_version_row_mismatch' => 'The declared module version differs from the installed module row',
            'module_version_config_mismatch' => 'The declared module version differs from TS_MODULE_VERSION',
            'schema_version_config_mismatch' => 'TS_SCHEMA_VERSION differs from the schema registry',
            'schema_history_ahead_of_code' => 'The schema history records a module version newer than the code',
            'module_version_stale_schema_current' => 'The module row is behind the code while the schema is already current',
            'upgrade_file_missing' => 'An upgrade file is missing for an expected transition',
            'upgrade_file_above_declared' => 'An upgrade file exists above the declared module version',
            'module_source_walked_outside_index' => 'A file other than ModuleSourceIndex walks the module source tree',
            'module_source_read_more_than_once' => 'A module source file was opened more than once in one run',
            'schema_history_duplicate_version' => 'A schema version is recorded more than once',

            /* ── SSP-4 — offer revisions ──
               Eighty-six checks below ran with no entry in this map, so the
               page printed their key: a reader saw "revision_offer_missing"
               where a sentence belongs. */
            'revision_offer_missing' => 'Revisions whose offer has been deleted',
            'revision_base_fingerprint_incomplete' => 'Revisions whose base fingerprint cannot be compared',
            'revision_write_path_reaches_offer_writer' => 'A revision write path that reaches the broad offer writer',
            'revision_test_fixtures' => 'Revision fixtures left behind by a verification harness',
            'revision_approved_not_promoted' => 'Approved revisions whose terms never reached the offer',
            'revision_decision_without_employee' => 'Revision decisions with no employee or no moment attached',
            'revision_open_but_decided' => 'Revisions still open for review that already carry a decision',
            'revision_price_change_unjournalled' => 'Approved price changes with no journal row behind them',
            'revision_price_provenance_mismatch' => 'Price rows whose provenance points at another offer\'s revision',
            'revision_promotion_skips_fingerprint' => 'Approval promotes the terms without first comparing the fingerprint',
            'revision_promotion_writes_forbidden_column' => 'Promotion writes a column outside the eight it may touch',
            'revision_review_action_unguarded' => 'A review action reachable without its permission check',
            'revision_customer_path_reaches_promotion' => 'A customer-facing path can reach revision promotion',

            /* ── SSP-5 — product proposals ── */
            'proposal_materialized_without_result' => 'Materialised proposals with no product or no seeded offer',
            'proposal_product_missing' => 'Proposals pointing at a catalogue product that no longer exists',
            'proposal_offer_cooperative_mismatch' => 'Proposals whose resulting offer belongs to another cooperative',
            'proposal_decision_without_employee' => 'Proposal decisions with no employee behind them',
            'proposal_linked_before_materialisation' => 'Proposals carrying a catalogue product before materialisation',
            'proposal_seeded_offer_not_draft' => 'Seeded offers that arrived approved, skipping their own review',
            'proposal_module_writes_catalogue' => 'Proposal code writing to the PrestaShop catalogue',
            'proposal_surface_trusts_request_tenant' => 'The proposal surface takes a cooperative identifier from the request',
            'proposal_submitted_incomplete' => 'Submitted proposals TWIZA cannot actually decide on',
            'proposal_test_fixtures' => 'Proposal fixtures left behind by a verification run',

            /* ── P18 — reversals, returns and credits ── */
            'reversal_schema_tables_missing' => 'A reversal table is missing',
            'reversal_schema_unique_keys_missing' => 'A reversal unique key is missing',
            'reversal_money_column_not_decimal' => 'A reversal money column is not stored as a decimal',
            'cancellation_case_invalid_type' => 'Cancellation cases with an undeclared type',
            'cancellation_case_invalid_status' => 'Cancellation cases with an undeclared status',
            'cancellation_case_approved_without_employee' => 'Approved cancellation cases with no approving employee',
            'cancellation_case_approved_without_hash' => 'Approved cancellation cases with no frozen fingerprint',
            'cancellation_case_unapproved_with_hash' => 'Unapproved cancellation cases carrying a fingerprint',
            'cancellation_case_without_order' => 'Cancellation cases whose order is missing',
            'cancellation_case_duplicate_active_scope' => 'More than one active cancellation case over the same scope',
            'cancellation_case_orphan_context' => 'Cancellation cases whose order context is missing',
            'cancellation_case_orphan_fulfillment' => 'Cancellation cases whose fulfillment is missing',
            'cancellation_case_orphan_reservation' => 'Cancellation cases whose reservation is missing',
            'return_authorization_invalid_status' => 'Return authorisations with an undeclared status',
            'return_authorization_without_case' => 'Return authorisations whose cancellation case is missing',
            'return_authorization_on_unapproved_case' => 'Return authorisations issued on an unapproved case',
            'return_authorization_without_fulfillment_item' => 'Return authorisations whose fulfillment item is missing',
            'return_authorization_quantity_not_positive' => 'Return authorisations with a non-positive quantity',
            'return_authorization_exceeds_consumed' => 'Return authorisations for more than was ever delivered',
            'return_authorization_type_expects_no_return' => 'Return authorisations for a reversal type that expects no goods back',
            'customer_return_invalid_status' => 'Customer returns with an undeclared status',
            'customer_return_without_authorization' => 'Customer returns whose authorisation is missing',
            'customer_return_without_sales_point' => 'Customer returns naming no sales point',
            'customer_return_committed_without_movements' => 'Committed customer returns with no stock movement behind them',
            'customer_return_received_without_employee' => 'Customer returns received with no employee recorded',
            'return_item_without_return' => 'Return items whose return is missing',
            'return_item_without_allocation' => 'Return items whose fulfillment allocation is missing',
            'return_item_quantity_not_positive' => 'Return items with a non-positive quantity',
            'return_item_dispositions_do_not_balance' => 'Returned units that are not all accounted for by a disposition',
            'return_item_exceeds_consumed' => 'Return items for more than was ever delivered',
            'return_item_accepted_without_location' => 'Accepted return items with no location to put them in',
            'return_item_quarantine_location_wrong_type' => 'Quarantined return items sent to a location that is not quarantine',
            'return_item_damaged_location_wrong_type' => 'Damaged return items sent to a location that is not for damage',
            'return_item_sellable_without_inspection' => 'Return items made sellable again with no completed inspection',
            'return_item_sellable_with_critical_finding' => 'Return items made sellable again despite a critical finding',
            'return_inspection_invalid_status' => 'Return inspections with an undeclared status',
            'return_inspection_invalid_decision' => 'Return inspections with an undeclared decision',
            'return_inspection_completed_without_employee' => 'Completed return inspections with no employee behind them',
            'return_inspection_without_item' => 'Return inspections whose return item is missing',
            'return_finding_invalid_code' => 'Inspection findings with a code outside the taxonomy',
            'return_movement_not_positive' => 'Return movements that do not add stock back',
            'return_movement_without_return_item' => 'Return movements whose return item is missing',
            'return_movement_wrong_reference_type' => 'Return movements not referenced as a customer return',
            'return_movement_duplicated_for_disposition' => 'Duplicate return movements for one item and disposition',
            'sale_out_reversed_or_deleted' => 'A sale movement that was reversed or deleted instead of offset',
            'settlement_reversal_invalid_type' => 'Settlement reversals with an undeclared type',
            'settlement_reversal_invalid_status' => 'Settlement reversals with an undeclared status',
            'settlement_reversal_without_line' => 'Settlement reversals whose original settlement line is missing',
            'settlement_reversal_arithmetic_mismatch' => 'Settlement reversals whose amount is not quantity times unit price',
            'settlement_reversal_price_not_original_line' => 'Settlement reversals priced at anything but the original line',
            'settlement_reversal_exceeds_line' => 'Settlement reversals for more than the line ever settled',
            'settlement_reversal_duplicate_for_movement' => 'More than one settlement reversal against the same return movement',
            'settlement_reversal_without_physical_event' => 'Settlement reversals of a type that requires goods back, with none',
            'settlement_reversal_approved_without_employee' => 'Approved settlement reversals with no approving employee',
            'settlement_reversal_settles_on_own_statement' => 'A credit settled on the very statement it reverses',
            'reversal_modifies_original_event' => 'Reversal code that edits or deletes the event it reverses',
            'reversal_automatic_refund_path' => 'A path that would refund without a person deciding',
            'reversal_float_arithmetic' => 'Reversal code using float arithmetic on money',
            'reversal_customer_pii' => 'Reversal code storing customer personal data',
            'reversal_order_status_trigger' => 'A reversal triggered by an order status rather than by a decision',

            /* ── P17-B.1 — cancellation decision capture ── */
            'decision_capture_not_activated' => 'Cancellations can still be recorded outside the decision service',
            'decision_capture_bypasses_service' => 'A seller selector inside the cancellation capture path',
            'decision_capture_offers_seller' => 'The capture screen offers the responsible party as a choice',
        ];

        $out = [];

        $checks = $repository->runAll($defaultLangId, RegionSeeder::protectedCodes());

        /* P3 checks. They return an empty set on an installation that has not
           reached schema 3, so the page keeps working during an upgrade. */
        $salesPointChecks = new SalesPointIntegrityRepository();
        $defaults = new DefaultFulfilmentService();
        $checks = array_merge(
            $checks,
            $salesPointChecks->runAll($defaultLangId, $defaults->currentId())
        );

        /* P4 checks. Same contract: an empty set before schema 4 exists, so
           the page keeps working mid-upgrade. */
        $offerChecks = new OfferIntegrityRepository();
        $checks = array_merge($checks, $offerChecks->runAll());

        /* P5 checks. Same contract: an empty set before schema 5 exists. */
        $stockChecks = new StockIntegrityRepository();
        $checks = array_merge($checks, $stockChecks->runAll());

        /* P6 checks. Same contract: an empty set before schema 6 exists. */
        $receivingChecks = new ReceivingIntegrityRepository();
        $checks = array_merge($checks, $receivingChecks->runAll());

        /* P7A checks. Availability is a read model, so these check both the
           data it reads and the boundary it must not cross. */
        $availabilityChecks = new AvailabilityIntegrityRepository();
        $checks = array_merge($checks, $availabilityChecks->runAll());

        /* P7A.5 checks. These do not ask whether the answer is right — they
           ask whether there is still only ONE answer. Half read the source,
           because the risk is the future edit rather than today's code. */
        $parityChecks = new AvailabilityParityRepository();
        $checks = array_merge($checks, $parityChecks->runAll());

        /* P8 checks. Structure, closed vocabularies, plan-versus-order
           matching, privacy, and a source scan for the boundary this
           phase must not cross (ADR-102). Empty before schema 7. */
        $contextChecks = new CartContextIntegrityRepository();
        $checks = array_merge($checks, $contextChecks->runAll());

        /* P9 checks. Structure, the arithmetic that stops two customers
           being sold the same jar, lifecycle, and a source scan for the
           movement a reservation must never grow (ADR-118). */
        $reservationChecks = new ReservationIntegrityRepository();
        $checks = array_merge($checks, $reservationChecks->runAll());

        /* P10 checks. Structure, vocabulary, quantities, the movements that
           prove stock left, and the two directions of the reservation/ledger
           disagreement that would double-subtract. Empty before schema 10. */
        $fulfillmentChecks = new FulfillmentIntegrityRepository();
        $checks = array_merge($checks, $fulfillmentChecks->runAll());

        /* P11 checks. Policies, the arithmetic of a need, requests, the
           terms frozen at approval, and the links a conversion leaves behind.
           Empty before schema 11. */
        $replenishmentChecks = new ReplenishmentIntegrityRepository();
        $checks = array_merge($checks, $replenishmentChecks->runAll());

        /* P12 checks. Periods, statements, lines, the arithmetic that must add
           up exactly, payments, and four source scans on the boundaries money
           must never cross. Empty before schema 12. */
        $settlementChecks = new SettlementIntegrityRepository();
        $checks = array_merge($checks, $settlementChecks->runAll());

        /* P13 checks. Cancellation cases, authorizations, returns, the
           disposition invariant, inspections, the three return movement types,
           financial reversals, and five source scans on the boundaries the
           reverse path must never cross. Empty before schema 13. */
        $reversalChecks = new ReversalIntegrityRepository();
        $checks = array_merge($checks, $reversalChecks->runAll());

        /* P14 checks. The coexistence mode, the parity snapshots, what the
           last measurement found, and two source scans on the one boundary
           TWIZA has never crossed: writing PrestaShop's stock figure. Empty
           before schema 14. */
        $parityChecks = new ParityIntegrityRepository();
        $checks = array_merge($checks, $parityChecks->runAll());

        /* P5.75 checks. These watch the module's own version state — the one
           thing no other check was looking at, which is how the module row sat
           at 0.4.0 for two phases without anyone noticing (ADR-070). */
        /* SSP-1 checks. The access model holds no business data of its own, so
           these are about coherence: a membership pointing at nothing, a role
           nobody knows, and above all a customer with two active memberships —
           who currently gets no context at all, because the resolver refuses
           ambiguity rather than guessing (ADR-210). */
        $accessChecks = new AccessIntegrityRepository();
        $checks = array_merge($checks, $accessChecks->runAll());

        /* P17-B.2 checks. The reference is empty on this installation, so all
           of these read zero — and that is the point: the two that matter
           (`geo_postcode_placeholder_mapped`, `geo_resolver_writes_address`)
           guard failures that only become possible once somebody imports a
           dataset or edits the resolver. Empty before schema 24. */
        $geographyChecks = new GeographyIntegrityRepository();
        $checks = array_merge($checks, $geographyChecks->runAll());

        /* P17-B.1 checks. The log is empty on this installation, so most read
           zero — but `outcome_ungoverned_state`, `outcome_state_name_drift`
           and `outcome_log_is_mutated` are answered from the live order-state
           catalogue and the module source, and are meaningful with no
           outcome rows at all. Absent before schema 25. */
        $outcomeChecks = new OutcomeIntegrityRepository();
        $checks = array_merge($checks, $outcomeChecks->runAll());

        /* P17-B.1R checks. Five are structural and answer with zero rows —
           they guard the reason/party firewall, actor identity and the ban on
           historical classification. The rest read the decision log. */
        $decisionChecks = new DecisionIntegrityRepository();
        $checks = array_merge($checks, $decisionChecks->runAll());

        /* P17-D0 checks. Five are structural and answer with zero rows —
           they guard the allocation firewall, the ban on rewriting seller
           identity, and the P17-B.1 rule that involvement is not
           responsibility. The rest read the assignment table. */
        $assignmentChecks = new AssignmentIntegrityRepository();
        $checks = array_merge($checks, $assignmentChecks->runAll());

        /* P17-D1 checks. Nine are structural and answer with zero rows — the
           fact layer measures a population that does not exist yet, so the
           failures it must not have are failures of MEANING: a score
           appearing, an unknown becoming a zero, blame derived from
           involvement, or an allocator learning to read any of it. */
        $factChecks = new FactIntegrityRepository();
        $checks = array_merge($checks, $factChecks->runAll());

        /* P17-D3 checks. Four are source scans and answer with zero
           fulfilments, which is this installation's state: the evidence this
           phase reads is already immutable, so the failures that matter are a
           mutable offer creeping into a historical answer, a disagreement
           being repaired away, or judgement vocabulary arriving in a layer
           that exists only to measure. */
        $attributionChecks = new FulfilmentAttributionIntegrityRepository();
        $checks = array_merge($checks, $attributionChecks->runAll());

        /* P17-D5 checks. The phase added no storage, so what these guard is a
           set of distinctions: that goods stored at TWIZA are not TWIZA's,
           that the batch never learns where it is, that no second quantity
           appears beside the ledger's, and that a full or empty shelf is never
           allowed to decide who fulfils. */
        $inventoryChecks = new InventoryGovernanceIntegrityRepository();
        $checks = array_merge($checks, $inventoryChecks->runAll());

        /* P17-D6 checks. An empty authorization table is the correct state
           of a workflow nobody has started, so none of these warn about
           emptiness. What they watch is a permission quietly becoming
           something else — a grant pointing at somebody who left, an
           operation path that stopped asking, or the request being trusted
           to name the building it wants to be judged against. */
        $accessChecks = new SalesPointAccessIntegrityRepository();
        $checks = array_merge($checks, $accessChecks->runAll());

        /* POS-CASH-1. Every other money surface in this module has integrity
           checks; a till without them is a till whose numbers nobody will
           trust the first time they disagree. */
        $tillChecks = new \Twiza\Solidarity\Infrastructure\Persistence\TillIntegrityRepository();
        $checks = array_merge($checks, $tillChecks->runAll());

        /* POS-CASH-2. The screen now shows an amount and asks a cashier
           to collect it. These two read only what the ORDER recorded —
           re-pricing history would report every price change as a
           defect — and they catch the case the screen cannot see:
           something entering the total that was never on it. */
        $quoteChecks = new \Twiza\Solidarity\Infrastructure\Persistence\PosQuoteIntegrityRepository();
        $checks = array_merge($checks, $quoteChecks->runAll());

        /* BADGE-1. An assignment is a link table with no foreign key — on
           purpose: a module that can block a catalogue deletion is a module
           somebody uninstalls. These checks are what make that looseness
           accountable. An orphan is a WARNING because it is litter rather
           than damage; the four that mean a service was bypassed are
           errors. */
        if (\Twiza\Solidarity\Infrastructure\Badges\BadgesModule::available()) {
            /* ADR-327 — the checks moved with the badges; still run here. */
            $badgeChecks = new \Twiza\Badges\Infrastructure\BadgeIntegrityRepository();
            $checks = array_merge($checks, $badgeChecks->runAll());
        }

        /* P17-D6.1 checks. An UNDECLARED mode is not a fault — every offer
           here is undeclared, deliberately — so none of these warn about
           absence. They watch for the mode being deduced from inventory or
           supply terms, collapsed into one of the three other "modes", or
           read from the current offer where an assignment should be reading
           its own frozen snapshot. */
        $modeChecks = new FulfilmentModeIntegrityRepository();
        $checks = array_merge($checks, $modeChecks->runAll());

        /* P17-D7 checks. Zero shipments is the correct state of a workflow
           nobody has used, so none of these warns about emptiness. The one
           that matters is dispatch_commit_unauthorized: P17-D6 gated the
           door where a COUNT begins and left unlocked the door where the
           count becomes STOCK, for a whole phase, and nothing noticed. */
        $dispatchChecks = new DispatchIntegrityRepository();
        $checks = array_merge($checks, $dispatchChecks->runAll());

        /* P17-D7.1 checks. P17-D7 guards the domain; these four guard what
           became possible only when the service acquired a surface a
           customer's browser can reach. portal_form_without_token is the
           one that matters: every SSP write form was posting an empty CSRF
           token and had been inert since it shipped, and nothing noticed
           because a refused form looks exactly like a form nobody used. */
        $portalChecks = new PortalDispatchIntegrityRepository();
        $checks = array_merge($checks, $portalChecks->runAll());

        /* P17-D8 checks. These guard the READING of a ledger other phases
           write. The failure that matters is not bad data — the ledger is
           append-only and already guarded — but a view that quietly answers
           a different question than the one on screen. Adding declared
           units to counted ones is one line, makes every number larger, and
           would sell goods nobody has opened a box to confirm. */
        $inventoryViewChecks = new InventoryVisibilityIntegrityRepository();
        $checks = array_merge($checks, $inventoryViewChecks->runAll());

        /* P17-E0 checks. These guard a VOCABULARY rather than data: the
           registry of features a future allocation policy may read, and
           the invariants that keep it from becoming an allocator. The
           failure they prevent is a ranker written against a fact that
           has no evidence path — it runs, it never errors, and it treats
           every cooperative as equally unreliable while appearing to
           measure reliability. */
        /* ADR-343 — the allocator's own checks, asked through Evidence. */
        $checks = array_merge($checks, $this->allocatorChecks('policy'));

        /* P17-E1 checks. P17-E0 guards the VOCABULARY; these guard the
           offline policy built from it. A simulator becomes an allocator one
           innocent commit at a time — a controller that wants the winner
           "just to log it", an insert that keeps a record, a hash replaced
           by the cooperative id because it reads better in a test. None of
           those looks like switching on automatic allocation. */
        /* ADR-343 — the allocator's own checks, asked through Evidence. */
        $checks = array_merge($checks, $this->allocatorChecks('simulation'));

        /* P17-E3 checks. Shadow is evidence, never authority: these prove no
           production path reads a shadow row to choose a seller, the shadow
           layer cannot write an assignment, every row carries the policy it
           came from, and idempotency is the schema's rather than a hope. */
        /* ADR-343 — the allocator's own checks, asked through Evidence. */
        $checks = array_merge($checks, $this->allocatorChecks('shadow'));

        $versionChecks = new VersionIntegrityRepository();
        $checks = array_merge($checks, $versionChecks->runAll(
            \TwizaSolidarity::MODULE_VERSION,
            \TwizaSolidarity::SCHEMA_VERSION,
            _PS_MODULE_DIR_ . 'twizasolidarity/upgrade'
        ));

        foreach ($checks as $check) {
            $out[] = [
                'key' => $check['key'],
                'label' => $this->t($labels[$check['key']] ?? $check['key']),
                'count' => (int) $check['count'],
                'severity' => (int) $check['count'] === 0
                    ? self::STATUS_OK
                    : ($check['severity'] === IntegrityRepository::SEVERITY_ERROR ? self::STATUS_ERROR : self::STATUS_WARNING),
                'sample' => (string) $check['sample'],
                'target' => (string) $check['target'],
            ];
        }

        return $out;
    }

    /** Total number of integrity problems found. */
    public function integrityProblemCount(array $checks): int
    {
        $total = 0;

        foreach ($checks as $check) {
            $total += (int) $check['count'];
        }

        return $total;
    }

    /**
     * Row count for a module-owned table, 0 when the table is absent.
     */
    private function countRows(string $tableWithoutPrefix): int
    {
        try {
            $full = _DB_PREFIX_ . $tableWithoutPrefix;

            if (!\Db::getInstance()->executeS('SHOW TABLES LIKE \'' . pSQL($full) . '\'')) {
                return 0;
            }

            return (int) \Db::getInstance()->getValue('SELECT COUNT(*) FROM `' . $full . '`');
        } catch (\Throwable $e) {
            return 0;
        }
    }

    /**
     * Hooks this module has registered. P2 still expects zero.
     *
     * @return string[]
     */
    public function registeredHooks(): array
    {
        $idModule = (int) \Module::getModuleIdByName($this->module->name);

        if ($idModule <= 0) {
            return [];
        }

        $rows = \Db::getInstance()->executeS(
            'SELECT h.`name` FROM `' . _DB_PREFIX_ . 'hook_module` hm'
            . ' INNER JOIN `' . _DB_PREFIX_ . 'hook` h ON h.`id_hook` = hm.`id_hook`'
            . ' WHERE hm.`id_module` = ' . $idModule
            . ' ORDER BY h.`name` ASC'
        );

        if (!is_array($rows)) {
            return [];
        }

        return array_map(static function (array $row) {
            return (string) $row['name'];
        }, $rows);
    }

    /**
     * Does PSR-4 autoloading actually resolve a module class?
     */
    public function autoloadWorks(): bool
    {
        return class_exists(Installer::class)
            && class_exists(ConfigurationInstaller::class)
            && class_exists(UninstallPolicy::class);
    }

    /** @return array<string, string> label => absolute path */
    public function requiredWritablePaths(): array
    {
        return [
            'var/logs' => _PS_ROOT_DIR_ . '/var/logs',
            'var/cache' => _PS_ROOT_DIR_ . '/var/cache',
        ];
    }

    /**
     * Database server version, without host, user or credentials.
     */
    private function databaseVersion(): string
    {
        try {
            $version = \Db::getInstance()->getValue('SELECT VERSION()');

            if ($version === false || $version === null || $version === '') {
                return $this->t('Unavailable');
            }

            /* Keep only the version token — never echo a full server banner that
               might carry a hostname. */
            $parts = preg_split('/[\s]+/', (string) $version);

            return is_array($parts) && isset($parts[0]) ? (string) $parts[0] : $this->t('Unavailable');
        } catch (\Throwable $e) {
            return $this->t('Unavailable');
        }
    }

    /**
     * @return array{label:string, value:string, status:string}
     */
    /**
     * One line of a health panel.
     *
     * `$details` carries a list that answers "which ones?" — the table names
     * behind a count, the tab rows behind an OK. It is deliberately separate
     * from `$value`: a value that is itself a seventy-four-item list is not a
     * value, and the page rendered one as a single 1 675-character badge.
     *
     * @param string[] $details
     */
    private function row(string $label, string $value, string $status, array $details = []): array
    {
        return ['label' => $label, 'value' => $value, 'status' => $status, 'details' => $details];
    }
}
