<?php
/**
 * TWIZA Badges — 1.0.0 → 1.1.0 (ADR-327 §2: every claim expires, and the end
 * is seen coming).
 *
 * NO SCHEMA CHANGE: `expires_at` and `evidence_reference` were already on the
 * attestation. What changed is code — a claim now needs both, a certificate
 * can be renewed, and the screen, the partner space and the diagnostics show
 * what ends within thirty days. Nothing to migrate.
 *
 * @license Proprietary
 */

if (!defined('_PS_VERSION_')) {
    exit;
}

/**
 * @param Module $module
 */
function upgrade_module_1_1_0($module): bool
{
    return true;
}
