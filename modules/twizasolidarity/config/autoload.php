<?php
/**
 * TWIZA Solidarity — PSR-4 autoloading bootstrap.
 *
 * Loaded once from twizasolidarity.php. Two strategies, in order:
 *
 *   1. If `composer install` has been run inside the module, use its autoloader.
 *   2. Otherwise register a minimal PSR-4 loader for `Twiza\Solidarity\` -> src/.
 *
 * The module has no third-party dependencies, so strategy 2 is the normal path
 * and no vendor/ directory needs to be shipped or built.
 *
 * @license Proprietary
 */

if (!defined('_PS_VERSION_')) {
    exit;
}

if (defined('TWIZA_SOLIDARITY_AUTOLOAD_REGISTERED')) {
    return;
}
define('TWIZA_SOLIDARITY_AUTOLOAD_REGISTERED', true);

$twizaSolidarityDir = dirname(__DIR__);

/* 1. Composer autoloader, if the module was installed with dependencies. */
if (is_file($twizaSolidarityDir . '/vendor/autoload.php')) {
    require_once $twizaSolidarityDir . '/vendor/autoload.php';

    return;
}

/* 2. Minimal PSR-4 loader. */
spl_autoload_register(static function ($class) use ($twizaSolidarityDir) {
    $prefix = 'Twiza\\Solidarity\\';
    $length = strlen($prefix);

    if (strncmp($prefix, $class, $length) !== 0) {
        return;
    }

    $relative = substr($class, $length);

    /* Reject anything that could escape src/ — defence in depth. */
    if (strpos($relative, '.') !== false) {
        return;
    }

    $file = $twizaSolidarityDir . '/src/' . str_replace('\\', '/', $relative) . '.php';

    if (is_file($file)) {
        require_once $file;
    }
});
