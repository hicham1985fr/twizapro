<?php
/**
 * TWIZA Solidarity — configuration key installation.
 *
 * P1 installs exactly three technical keys. No business settings: allocation
 * weights, stock policy, kiosk timeouts, commissions, geography, fulfilment and
 * settlement options are all deliberately absent (they belong to P4+).
 *
 * No key holds a secret. If one ever must, it does not belong in Configuration.
 *
 * @license Proprietary
 */

namespace Twiza\Solidarity\Infrastructure\Installation;

use Twiza\Solidarity\Application\SalesPoint\DefaultFulfilmentService;
use Twiza\Solidarity\Infrastructure\PrestaShop\Logger;
use Twiza\Solidarity\Infrastructure\Persistence\SchemaVersionRepository;

if (!defined('_PS_VERSION_')) {
    exit;
}

class ConfigurationInstaller
{
    public const CFG_MODULE_VERSION = 'TS_MODULE_VERSION';
    public const CFG_SCHEMA_VERSION = SchemaVersionRepository::CFG_SCHEMA_VERSION;
    public const CFG_LOG_LEVEL = Logger::CFG_LEVEL;
    public const CFG_DEFAULT_SALES_POINT = DefaultFulfilmentService::CFG_KEY;

    /** Does TWIZA render its contract block on product pages at all? */
    public const CFG_CONTRACT_ENTRY_POINT = 'TS_CONTRACT_ENTRY_POINT';

    /** Once rendering, does a submission from that page REQUIRE a plan? */
    public const CFG_CONTRACT_REQUIRED = 'TS_CONTRACT_REQUIRED';

    /**
     * The complete, explicit key inventory.
     *
     * owner         — who is responsible for the value
     * default       — value written on install when the key is absent
     * uninstall     — 'remove' or 'retain' under the standard uninstall policy
     * holds_secret  — must always be false
     *
     * @return array<string, array{owner:string, default:string, uninstall:string, holds_secret:bool, purpose:string}>
     */
    public static function inventory(): array
    {
        return [
            self::CFG_MODULE_VERSION => [
                'owner' => 'Installer',
                'default' => '',
                'uninstall' => 'remove',
                'holds_secret' => false,
                'purpose' => 'Module version recorded at the last successful install or upgrade.',
            ],
            self::CFG_SCHEMA_VERSION => [
                'owner' => 'SchemaVersionRepository',
                'default' => '',
                'uninstall' => 'retain',
                'holds_secret' => false,
                'purpose' => 'Fallback mirror of the applied schema version, used when the registry table is absent. Retained on uninstall so a reinstall still recognises retained schema.',
            ],
            self::CFG_LOG_LEVEL => [
                'owner' => 'Logger',
                'default' => (string) Logger::SEVERITY_WARNING,
                'uninstall' => 'remove',
                'holds_secret' => false,
                'purpose' => 'Minimum severity persisted to the PrestaShop log (1=info, 2=warning, 3=error, 4=critical). Defaults to warning when missing.',
            ],
            self::CFG_DEFAULT_SALES_POINT => [
                'owner' => 'DefaultFulfilmentService',
                'default' => '',
                'uninstall' => 'remove',
                'holds_secret' => false,
                'purpose' => 'Id of the sales point used as the default fulfilment origin. Empty means unset, which is legal — no default is required until order fulfilment exists (P10). Removed on uninstall because it points at a row id that may not survive.',
            ],
            /* OFF by default, and deliberately two switches rather than one.

               The first decides whether TWIZA renders anything at all on a
               product page — so this live shop is untouched until somebody
               turns it on. The second decides whether a submission from such
               a page is REQUIRED to carry a plan.

               Separating them means the contract can be rolled out and
               observed before it is enforced, which is the only safe order
               on a shop that is taking real orders (ADR-114). */
            self::CFG_CONTRACT_ENTRY_POINT => [
                'owner' => 'TwizaSolidarity::hookDisplayProductAdditionalInfo',
                'default' => '0',
                'uninstall' => 'remove',
                'holds_secret' => false,
                'purpose' => 'Whether product pages render the quick-order contract block. Off by default so existing storefront behaviour is unchanged.',
            ],
            self::CFG_CONTRACT_REQUIRED => [
                'owner' => 'TwizaSolidarity::hookDisplayProductAdditionalInfo',
                'default' => '0',
                'uninstall' => 'remove',
                'holds_secret' => false,
                'purpose' => 'Whether a submission from a contract page must carry a plan token. Off by default: observe before enforcing.',
            ],        ];
    }

    /** @return string[] */
    public static function keys(): array
    {
        return array_keys(self::inventory());
    }

    /** Keys removed by a standard uninstall. @return string[] */
    public static function keysRemovedOnUninstall(): array
    {
        $keys = [];

        foreach (self::inventory() as $key => $meta) {
            if ($meta['uninstall'] === 'remove') {
                $keys[] = $key;
            }
        }

        return $keys;
    }

    /** Keys deliberately kept after a standard uninstall. @return string[] */
    public static function keysRetainedOnUninstall(): array
    {
        $keys = [];

        foreach (self::inventory() as $key => $meta) {
            if ($meta['uninstall'] === 'retain') {
                $keys[] = $key;
            }
        }

        return $keys;
    }

    /** @var string[] */
    private $errors = [];

    /** @return string[] */
    public function getErrors(): array
    {
        return $this->errors;
    }

    /**
     * Write defaults for any key that is absent. An existing value is never
     * overwritten — that is what makes a reinstall non-destructive to settings.
     */
    public function install(InstallJournal $journal, string $moduleVersion, string $schemaVersion): bool
    {
        $values = [
            self::CFG_MODULE_VERSION => $moduleVersion,
            self::CFG_SCHEMA_VERSION => $schemaVersion,
        ];

        foreach (self::inventory() as $key => $meta) {
            $desired = $values[$key] ?? $meta['default'];
            $existing = \Configuration::get($key);
            $isAbsent = ($existing === false || $existing === null || $existing === '');

            if (!$isAbsent) {
                $journal->recordAdopted(InstallJournal::KIND_CONFIGURATION, $key);

                /* Version mirrors are refreshed; behavioural settings are not. */
                if ($key === self::CFG_MODULE_VERSION || $key === self::CFG_SCHEMA_VERSION) {
                    \Configuration::updateValue($key, $desired);
                }

                continue;
            }

            if (!\Configuration::updateValue($key, $desired)) {
                $this->errors[] = sprintf('Configuration key "%s" could not be written.', $key);

                return false;
            }

            $journal->recordCreated(InstallJournal::KIND_CONFIGURATION, $key);
        }

        return true;
    }

    /**
     * Remove a single key. Used by the failed-install rollback (only for keys
     * this attempt created) and by the standard uninstall (only for keys the
     * policy marks 'remove').
     *
     * Guarded against removing anything outside the declared inventory — no
     * wildcard deletion, ever.
     */
    public function removeKey(string $key): bool
    {
        if (!array_key_exists($key, self::inventory())) {
            $this->errors[] = sprintf('Refused to delete unmanaged configuration key "%s".', $key);

            return false;
        }

        return (bool) \Configuration::deleteByName($key);
    }

    /**
     * Keys currently present in the database, from our inventory only.
     *
     * @return string[]
     */
    public function presentKeys(): array
    {
        $present = [];

        foreach (self::keys() as $key) {
            $value = \Configuration::get($key);

            if ($value !== false && $value !== null) {
                $present[] = $key;
            }
        }

        return $present;
    }
}
