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

/* ADR-327 — badges are twizabadges'. This module reads them (the partner
   space, the demo seeder, the diagnostics), so its classes are reachable
   here whenever that module is on disk; every reader still checks that the
   module is enabled before using them. */
$twizaBadgesAutoload = dirname($twizaSolidarityDir) . '/twizabadges/config/autoload.php';

if (is_file($twizaBadgesAutoload)) {
    require_once $twizaBadgesAutoload;
}

/* ADR-331 — the geography is twizauniverse's. Partners, sales points, the
   kiosk and the allocator's proximity read it; its classes are reachable here
   whenever that module is on disk. */
$twizaUniverseAutoload = dirname($twizaSolidarityDir) . '/twizauniverse/config/autoload.php';

if (is_file($twizaUniverseAutoload)) {
    require_once $twizaUniverseAutoload;
}

/* ADR-328 — main tags are twizatags'. Old upgrades and the catalogue
   scripts still name its classes, so they are reachable here whenever that
   module is on disk. */
$twizaTagsAutoload = dirname($twizaSolidarityDir) . '/twizatags/config/autoload.php';

if (is_file($twizaTagsAutoload)) {
    require_once $twizaTagsAutoload;
}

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
