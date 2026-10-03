<?php
/**
 * TWIZA Badges — PSR-4 autoloading for `Twiza\Badges\` -> src/.
 *
 * The module has no third-party dependencies, so no vendor/ tree is built.
 *
 * @license Proprietary
 */

if (!defined('_PS_VERSION_')) {
    exit;
}

if (defined('TWIZA_BADGES_AUTOLOAD_REGISTERED')) {
    return;
}
define('TWIZA_BADGES_AUTOLOAD_REGISTERED', true);

spl_autoload_register(static function ($class) {
    $prefix = 'Twiza\\Badges\\';
    $length = strlen($prefix);

    if (strncmp($prefix, $class, $length) !== 0) {
        return;
    }

    $file = dirname(__DIR__) . '/src/' . str_replace('\\', '/', substr($class, $length)) . '.php';

    if (is_file($file)) {
        require_once $file;
    }
});
