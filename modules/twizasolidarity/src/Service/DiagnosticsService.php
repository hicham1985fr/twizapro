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
use Twiza\Solidarity\Infrastructure\Installation\TabInstaller;
use Twiza\Solidarity\Infrastructure\Installation\UninstallPolicy;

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
            $retained['tables'] === [] ? $this->t('None') : implode(', ', $retained['tables']),
            self::STATUS_INFO
        );

        $tabCount = $this->installer->getTabInstaller()->countTabRows();
        $rows[] = $this->row(
            $this->t('Back Office tab rows'),
            (string) $tabCount . ' (' . TabInstaller::PARENT_TAB_CLASS . ')',
            $tabCount <= 1 ? self::STATUS_OK : self::STATUS_ERROR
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
     * Hooks this module has registered. P1 expects zero.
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
    private function row(string $label, string $value, string $status): array
    {
        return ['label' => $label, 'value' => $value, 'status' => $status];
    }
}
