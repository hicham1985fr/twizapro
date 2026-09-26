<?php
/**
 * TWIZA Solidarity — 1.37.0 → 1.38.0 (the storefront stops sorting by a stock
 * figure it was never given).
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  NO SCHEMA CHANGE. SCHEMA STAYS AT 39.                                 │
 * │                                                                        │
 * │  What changes is DATA in a PrestaShop table this module already writes: │
 * │  `layered_category`, where `bin/taxonomy/facets-all.php` attaches the   │
 * │  feature filters. Here it REMOVES every row of type `availability`.     │
 * │                                                                        │
 * │  WHY. ADR-126: this module never synchronises `stock_available`, and    │
 * │  says why — a storefront number that falls when somebody starts a       │
 * │  checkout and rises when their reservation expires moves for reasons    │
 * │  nobody can see. A filter built on that column therefore sorts the      │
 * │  catalogue by a figure the shop has deliberately chosen not to          │
 * │  maintain: « En stock » and « Non disponible » are offered to the       │
 * │  customer as facts, and neither is one. See ADR-289.                    │
 * │                                                                        │
 * │  This is the CPS's T09 — « a stock=0 product must not answer the        │
 * │  Disponible immédiatement filter ». It is refused rather than           │
 * │  implemented, and ADR-289 records the refusal so the next reader does   │
 * │  not re-open it as an oversight.                                        │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * IDEMPOTENT. A second run deletes nothing and says so.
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
function upgrade_module_1_38_0($module): bool
{
    $moduleVersion = '1.38.0';
    $logger = new Logger();
    $db = Db::getInstance();
    $prefix = _DB_PREFIX_;

    /* ── 1 · measured before, so the log says what was actually here ── */
    $before = (int) $db->getValue(
        "SELECT COUNT(*) FROM `{$prefix}layered_category` WHERE `type` = 'availability'");

    $onActive = (int) $db->getValue(
        "SELECT COUNT(*) FROM `{$prefix}layered_category` lc
           JOIN `{$prefix}category` c ON c.id_category = lc.id_category AND c.active = 1
          WHERE lc.`type` = 'availability'");

    if ($before > 0) {
        /* A filter row is configuration, not a ledger movement: there is no
           append-only rule to respect here, and no reversal to record. The
           rollback is one INSERT per category, written in the QA report. */
        $db->execute("DELETE FROM `{$prefix}layered_category` WHERE `type` = 'availability'");
    }

    $after = (int) $db->getValue(
        "SELECT COUNT(*) FROM `{$prefix}layered_category` WHERE `type` = 'availability'");

    /* ── 2 · the filter blocks are cached; ask their owner to drop them ──
       Not a TRUNCATE from here: the table belongs to ps_facetedsearch, which
       exposes its own invalidation. Guard 9 exists to keep it that way. */
    $faceted = Module::getInstanceByName('ps_facetedsearch');

    if ($faceted !== false && method_exists($faceted, 'invalidateLayeredFilterBlockCache')) {
        $faceted->invalidateLayeredFilterBlockCache();
    }

    /* ── 3 · reported either way, and verified by re-reading ── */
    $logger->info(sprintf(
        'twizasolidarity %s: availability filter rows removed from layered_category —'
        . ' %d found (%d on active categories), %d remaining. T09 is refused, not'
        . ' unimplemented: ADR-126 keeps the PrestaShop stock column unpublished, so a'
        . ' filter over it offers the customer a fact the shop does not maintain. ADR-289.',
        $moduleVersion, $before, $onActive, $after));

    Configuration::updateValue('TS_MODULE_VERSION', $moduleVersion);

    /* The upgrade succeeds only if the rows are actually gone. */
    return $after === 0;
}
