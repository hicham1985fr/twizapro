<?php
/**
 * 1.4.0 — portability Phase 3 reaches shops that installed an earlier version.
 *
 * install() creates the six brand pages, but it only ever runs once. A shop
 * that installed 1.3.x already has this module and would never see the
 * installer — which is the common case, and the case that matters: the theme
 * renders those pages, so a shop missing them has six routes that 404.
 *
 * Idempotent, like everything else in this path: a key whose mapped id loads
 * a real CMS record is left alone, so on twiza.pro this changes nothing.
 * Returning true regardless is deliberate — a failed page creation must not
 * strand the module half-upgraded, and every call site in the theme falls
 * back to its shipped id anyway.
 */
if (!defined('_PS_VERSION_')) {
    exit;
}

function upgrade_module_1_4_0($module)
{
    $module->ensureBrandPages();
    $module->ensureMenuLinks();

    return true;
}
