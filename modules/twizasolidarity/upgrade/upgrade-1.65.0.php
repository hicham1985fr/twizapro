<?php
/**
 * TWIZA Solidarity — 1.64.0 → 1.65.0 (the shop cookie lives as long as a
 * revendeur's link counts — ADR-317).
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  NO SCHEMA. A revendeur is promised 30 days (SellerLinkRules); the     │
 * │  code lives in the shop's front-office cookie, which PrestaShop let    │
 * │  live PS_COOKIE_LIFETIME_FO = 480 hours — 20 days. The owner           │
 * │  (2026-10-01) chose to lengthen it to 30 days rather than shorten the  │
 * │  promise. RAISED only, never lowered: a longer value someone set       │
 * │  stays. The back-office cookie is not touched.                         │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * @license Proprietary
 */

declare(strict_types=1);

use Twiza\Solidarity\Domain\SellerLink\SellerLinkRules;
use Twiza\Solidarity\Infrastructure\PrestaShop\Logger;

if (!defined('_PS_VERSION_')) {
    exit;
}

/**
 * @param Module $module
 */
function upgrade_module_1_65_0($module): bool
{
    $wanted = SellerLinkRules::WINDOW_DAYS * 24;
    $before = (int) Configuration::get('PS_COOKIE_LIFETIME_FO');

    if ($before < $wanted) {
        Configuration::updateValue('PS_COOKIE_LIFETIME_FO', $wanted);
    }

    (new Logger())->info('twizasolidarity 1.65.0: the front-office cookie lives ' . max($before, $wanted)
        . ' hours (was ' . $before . '), as long as a revendeur\'s link counts (ADR-317).');

    Configuration::updateValue('TS_MODULE_VERSION', '1.65.0');

    return true;
}
