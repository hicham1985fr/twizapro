<?php
/**
 * TWIZA Solidarity — installation orchestration.
 *
 * All lifecycle logic lives here rather than in twizasolidarity.php, which stays
 * a thin PrestaShop entry point.
 *
 * Guarantees:
 *   - every step is idempotent; a repeated install duplicates nothing;
 *   - a failed install undoes ONLY what that attempt created (InstallJournal);
 *   - structures retained from an earlier install are detected and adopted;
 *   - unknown structures are never touched; there is no wildcard deletion;
 *   - no SQL error is silently ignored; every failure produces a module error.
 *
 * @license Proprietary
 */

namespace Twiza\Solidarity\Infrastructure\Installation;

use Twiza\Solidarity\Infrastructure\Persistence\SchemaVersionRepository;
use Twiza\Universe\Geography\Infrastructure\RegionSeeder;
use Twiza\Solidarity\Infrastructure\PrestaShop\Logger;

if (!defined('_PS_VERSION_')) {
    exit;
}

class Installer
{
    /** @var \Module */
    private $module;

    /** @var SchemaInstaller */
    private $schema;

    /** @var TabInstaller */
    private $tabs;

    /** @var ConfigurationInstaller */
    private $configuration;

    /** @var SchemaVersionRepository */
    private $versions;

    /** @var Logger */
    private $logger;

    /** @var string[] */
    private $errors = [];

    /** @var InstallJournal|null last attempt's journal, for reporting */
    private $lastJournal;

    public function __construct(
        \Module $module,
        ?SchemaInstaller $schema = null,
        ?TabInstaller $tabs = null,
        ?ConfigurationInstaller $configuration = null,
        ?SchemaVersionRepository $versions = null,
        ?Logger $logger = null
    ) {
        $this->module = $module;
        $this->schema = $schema ?: new SchemaInstaller(dirname(__DIR__, 3) . '/sql');
        $this->tabs = $tabs ?: new TabInstaller($module->name);
        $this->configuration = $configuration ?: new ConfigurationInstaller();
        $this->versions = $versions ?: new SchemaVersionRepository();
        $this->logger = $logger ?: new Logger();
    }

    /** @return string[] */
    public function getErrors(): array
    {
        return $this->errors;
    }

    public function getLastJournal(): ?InstallJournal
    {
        return $this->lastJournal;
    }

    /* ═════════════════════════════ Install ═════════════════════════════ */

    /**
     * Run the full installation.
     *
     * @param string $moduleVersion e.g. '0.2.0'
     * @param string $schemaVersion e.g. '1'
     */
    public function install(string $moduleVersion, string $schemaVersion): bool
    {
        $this->errors = [];
        $journal = new InstallJournal();
        $this->lastJournal = $journal;

        $retainedBefore = $this->schema->retainedTables();

        if ($retainedBefore !== []) {
            $journal->note(sprintf(
                'Retained schema detected before install: %s',
                implode(', ', $retainedBefore)
            ));
            $this->logger->info('Retained schema detected', ['tables' => implode(',', $retainedBefore)]);
        }

        $steps = [
            'schema' => function () use ($journal) {
                return $this->schema->install($journal);
            },
            'configuration' => function () use ($journal, $moduleVersion, $schemaVersion) {
                return $this->configuration->install($journal, $moduleVersion, $schemaVersion);
            },
            'tab' => function () use ($journal) {
                return $this->tabs->install($journal);
            },
            'hooks' => function () use ($journal) {
                /* P8 registered `actionValidateOrder` in its migration only,
                   so a FRESH install got no hooks at all — an upgraded shop
                   and a newly installed one behaved differently, which is the
                   kind of divergence nobody notices until a new environment
                   quietly fails to attach anything.
                
                   Both hooks are core PrestaShop ones. Neither changes how
                   orders are created; one asks to be told when one is, and
                   the other renders a block that is OFF by default. */
                $wanted = ['actionValidateOrder', 'displayProductAdditionalInfo',
                    'actionQuickOrderBeforeValidateOrder',
                    /* SSP-2. A display hook on the customer account page. It
                       renders a link for a customer who holds an active
                       cooperative membership and an empty string for everybody
                       else — which is the whole of its behaviour. */
                    'displayCustomerAccount',
                    /* P17-B. The shop tells us what became of a demand it
                       already recorded. It fills an outcome timestamp on an
                       observation and returns; it changes no order, and with
                       observation OFF — the installed default — it does not
                       even do that (ADR-228).

                       Listed here as well as in upgrade-1.12.0 so a fresh
                       install and an upgraded one end with the same hook set,
                       which is the parity P5.75 exists to protect. */
                    'actionOrderStatusPostUpdate',

                    /* P17-B.1RU. The operator capture panel on the order
                       page. A PrestaShop-provided module hook, so the panel
                       reaches the real operator surface without modifying
                       PrestaShop core or the third-party workflow module —
                       which is what made the surface shippable at all. */
                    'displayAdminOrderMainBottom',

                    /* The public artisan directory, moved here when
                       cooperativemaker was retired. `displayHeader` carries the
                       directory's own stylesheet, `displayCooperativesHome`
                       draws the homepage block, and the two present-product
                       hooks name the cooperative that publishes a product
                       wherever it is shown.

                       All four are presentation. They name a supplier; they
                       never choose one. Choosing is the allocator's job, it
                       sits behind its own switch, and it happens nowhere near
                       a template. */
                    'displayHeader',
                    'displayCooperativesHome',
                    'actionPresentProduct',
                    'actionPresentProductListing',

                    /* ADR-327. Badges are twizabadges' now, and it asks who
                       owns a partner: this module answers with
                       PartnerBadgeProvider. (BADGE-1's listing priming left
                       with the badges.) */
                    'actionTwizaBadgesProviders',

                    /* 1.75.0. twizauniverse asks who owns the partners:
                       this module answers with PartnerUniverseProvider; and
                       twizacontent asks for the public figures. */
                    'actionTwizaUniversePartners',
                    'actionTwizaPublicFigures',

                    /* 1.77.0 (ADR-343). The fair allocator asks this module
                       for partners, offers, stock and assignments; this module
                       asks the allocator for its observation log. */
                    'actionTwizaAllocationInputs',
                    'actionTwizaAllocationEvidence'];

                /* ADR-328. A product's save no longer reconciles main tags
                   here: inheritance is retired, and the shelves that follow a
                   saved product are twizatags'. */
                $registered = [];

                foreach ($wanted as $hook) {
                    if ($this->module->isRegisteredInHook($hook)) {
                        $journal->recordAdopted(InstallJournal::KIND_HOOK, $hook);
                        continue;
                    }

                    if (!$this->module->registerHook($hook)) {
                        $this->errors[] = sprintf('Hook "%s" could not be registered.', $hook);

                        return false;
                    }

                    $journal->recordCreated(InstallJournal::KIND_HOOK, $hook);
                    $registered[] = $hook;
                }

                $journal->note(sprintf('hooks registered: %s', $registered === [] ? 'none new' : implode(', ', $registered)));

                return true;
            },
            'reference_data' => function () use ($journal) {
                /* Seeds only the 12 Moroccan regions, and only those missing.
                   Never overwrites a name an administrator has corrected. */
                $seeder = new RegionSeeder();
                $result = $seeder->seed();

                if ($seeder->getErrors() !== []) {
                    foreach ($seeder->getErrors() as $error) {
                        $this->errors[] = $error;
                    }

                    return false;
                }

                $journal->note(sprintf(
                    'regions seeded: %d created, %d already present',
                    $result['created'],
                    $result['skipped']
                ));

                return true;
            },
            'schema_version_record' => function () use ($schemaVersion, $moduleVersion, $retainedBefore) {
                $note = $retainedBefore === [] ? 'initial install' : 'reinstall onto retained schema';

                if (!$this->versions->record($schemaVersion, $moduleVersion, $note)) {
                    $this->errors[] = 'Schema version could not be recorded in the registry.';

                    return false;
                }

                return true;
            },
        ];

        foreach ($steps as $name => $step) {
            try {
                $ok = (bool) $step();
            } catch (\Throwable $e) {
                $this->errors[] = sprintf('Install step "%s" threw: %s', $name, $e->getMessage());
                $ok = false;
            }

            if (!$ok) {
                $this->collectStepErrors();
                $journal->note(sprintf('FAILED at step "%s"', $name));
                $this->logger->error('Installation failed', ['step' => $name]);
                $this->rollbackFailedInstall($journal);

                return false;
            }

            $journal->note(sprintf('step "%s" ok', $name));
        }

        $this->logger->info('Installation completed', [
            'module_version' => $moduleVersion,
            'schema_version' => $schemaVersion,
        ]);

        return true;
    }

    /**
     * Undo ONLY what the given attempt created, most recent step first.
     * Anything the journal marked as adopted is left strictly alone.
     */
    public function rollbackFailedInstall(InstallJournal $journal): void
    {
        foreach ($journal->undoable() as $entry) {
            try {
                switch ($entry['kind']) {
                    case InstallJournal::KIND_TAB:
                        $this->tabs->remove();
                        $journal->note('rolled back tab ' . $entry['identifier']);
                        break;

                    case InstallJournal::KIND_CONFIGURATION:
                        $this->configuration->removeKey($entry['identifier']);
                        $journal->note('rolled back configuration ' . $entry['identifier']);
                        break;

                    case InstallJournal::KIND_TABLE:
                        $this->schema->dropCreatedTable($entry['identifier']);
                        $journal->note('rolled back table ' . $entry['identifier']);
                        break;

                    case InstallJournal::KIND_HOOK:
                        if (method_exists($this->module, 'unregisterHook')) {
                            $this->module->unregisterHook($entry['identifier']);
                        }
                        $journal->note('rolled back hook ' . $entry['identifier']);
                        break;

                    default:
                        $journal->note('unknown journal kind, skipped: ' . $entry['kind']);
                }
            } catch (\Throwable $e) {
                $this->errors[] = sprintf(
                    'Rollback of %s "%s" failed: %s',
                    $entry['kind'],
                    $entry['identifier'],
                    $e->getMessage()
                );
            }
        }

        $this->logger->warning('Failed install rolled back', [
            'undone' => count($journal->undoable()),
        ]);
    }

    /* ════════════════════════════ Uninstall ════════════════════════════ */

    /**
     * Standard uninstall — ADR-021 level 2.
     *
     * Removes technical registrations only. Never drops a table. Never removes
     * a configuration key outside the declared inventory.
     */
    public function uninstallStandard(): bool
    {
        $this->errors = [];
        $ok = true;

        if (!$this->tabs->remove()) {
            $this->errors = array_merge($this->errors, $this->tabs->getErrors());
            $ok = false;
        }

        foreach (ConfigurationInstaller::keysRemovedOnUninstall() as $key) {
            if (!$this->configuration->removeKey($key)) {
                $this->errors = array_merge($this->errors, $this->configuration->getErrors());
                $ok = false;
            }
        }

        $this->logger->info('Standard uninstall completed', [
            'retained_tables' => implode(',', $this->schema->retainedTables()),
            'retained_config' => implode(',', ConfigurationInstaller::keysRetainedOnUninstall()),
            'success' => $ok,
        ]);

        return $ok;
    }

    /* ═══════════════════════════ Inspection ═══════════════════════════ */

    /**
     * Retained-schema report, used by install and by the health page.
     *
     * @return array{tables:string[], registry_exists:bool, current_version:?string, history_rows:int}
     */
    public function inspectRetainedSchema(): array
    {
        return [
            'tables' => $this->schema->retainedTables(),
            'registry_exists' => $this->versions->tableExists(),
            'current_version' => $this->versions->currentVersion(),
            'history_rows' => $this->versions->rowCount(),
        ];
    }

    public function getSchemaInstaller(): SchemaInstaller
    {
        return $this->schema;
    }

    public function getTabInstaller(): TabInstaller
    {
        return $this->tabs;
    }

    public function getConfigurationInstaller(): ConfigurationInstaller
    {
        return $this->configuration;
    }

    public function getSchemaVersionRepository(): SchemaVersionRepository
    {
        return $this->versions;
    }

    /** Merge errors raised by the individual step services. */
    private function collectStepErrors(): void
    {
        $this->errors = array_merge(
            $this->errors,
            $this->schema->getErrors(),
            $this->tabs->getErrors(),
            $this->configuration->getErrors()
        );
    }
}
