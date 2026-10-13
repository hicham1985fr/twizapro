<?php
/**
 * twizatags 1.5.0 (2026-10-13, ADR-340) — the search page's filters. The
 * collection search wraps ps_facetedsearch's provider when the search page
 * has a filter set, and keeps « Le plus pertinent » the shop's own ranking;
 * for that, this module's productSearchProvider answers first. Nothing in
 * the database but the hook's order.
 *
 * @license Proprietary
 */
if (!defined('_PS_VERSION_')) {
    exit;
}

function upgrade_module_1_5_0($module): bool
{
    return $module->searchProviderFirst();
}
