<?php
/**
 * TWIZA Solidarity — 1.52.0 → 1.53.0 (the agreement and the dues — ADR-302).
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  NO SCHEMA CHANGE. A GATE OPENED.                                      │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * SSP-7 had two conditions (SSP_BOUNDARIES §6): a correct tax configuration
 * (ADR-209 — cleared: every active product carries « MA Zero Rate » and the
 * tax warning is zero) and explicit governance authorising partners to see
 * their money — given by the owner on 2026-09-29 (« ابدأ بالوظيفتين 4 و5 »).
 * The `settlements` section, declared since SSP-2, becomes routable, and an
 * `agreement` section joins it. Both read what already exists.
 *
 * @license Proprietary
 */

declare(strict_types=1);

use Twiza\Solidarity\Infrastructure\PrestaShop\Logger;

if (!defined('_PS_VERSION_')) {
    exit;
}

/**
 * @param Module $module
 */
function upgrade_module_1_53_0($module): bool
{
    (new Logger())->info('twizasolidarity 1.53.0: partners see their agreement and, owners, their decided'
        . ' statements (ADR-302). Read-only; nothing pays, nothing is sent.');

    Configuration::updateValue('TS_MODULE_VERSION', '1.53.0');

    return true;
}
