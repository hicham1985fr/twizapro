<?php
/**
 * twizatags 1.6.0 (2026-10-14, ADR-341) — the row of collections under the
 * header, chosen in the back office. Its one setting, TS_TOP_ROW, is written
 * the first time the row is saved; until then the row is empty. Nothing in
 * the database here.
 *
 * @license Proprietary
 */
if (!defined('_PS_VERSION_')) {
    exit;
}

function upgrade_module_1_6_0($module): bool
{
    return true;
}
