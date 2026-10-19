<?php
/**
 * TWIZA Allocation — PSR-4 autoloading for `Twiza\Allocation\` -> src/.
 *
 * The allocator stands on twizasolidarity (ADR-343): it uses that module's
 * pure rules and value types — the eligibility rule, the status lists, the
 * fact catalogue, the logger — so that module's autoloader is loaded too.
 * Nothing that touches a partner table is reached that way: that is asked
 * through actionTwizaAllocationInputs.
 *
 * The module has no third-party dependencies, so no vendor/ tree is built.
 *
 * @license Proprietary
 */

if (!defined('_PS_VERSION_')) {
    exit;
}

if (defined('TWIZA_ALLOCATION_AUTOLOAD_REGISTERED')) {
    return;
}
define('TWIZA_ALLOCATION_AUTOLOAD_REGISTERED', true);

if (is_file(dirname(__DIR__, 2) . '/twizasolidarity/config/autoload.php')) {
    require_once dirname(__DIR__, 2) . '/twizasolidarity/config/autoload.php';
}

spl_autoload_register(static function ($class) {
    $prefix = 'Twiza\\Allocation\\';
    $length = strlen($prefix);

    if (strncmp($prefix, $class, $length) !== 0) {
        return;
    }

    $file = dirname(__DIR__) . '/src/' . str_replace('\\', '/', substr($class, $length)) . '.php';

    if (is_file($file)) {
        require_once $file;
    }
});
