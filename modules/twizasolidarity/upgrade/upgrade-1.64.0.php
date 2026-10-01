<?php
/**
 * TWIZA Solidarity — 1.63.0 → 1.64.0 (which order states earn and undo a
 * revendeur's commission — ADR-316).
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  NO SCHEMA. Two configuration lists, filled once by NAME, never by a   │
 * │  number written here: the shop's own states are the shop's.            │
 * │                                                                        │
 * │  delivered = PS_OS_DELIVERED + the state named « Términée »            │
 * │  undone    = PS_OS_CANCELED + PS_OS_REFUND + every « Annulée … »       │
 * │                                                                        │
 * │  A list an employee already set is left as it is.                      │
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
function upgrade_module_1_64_0($module): bool
{
    $db = Db::getInstance();
    $p = _DB_PREFIX_;
    $byName = static function (string $where) use ($db, $p): array {
        return array_map('intval', array_column((array) $db->executeS(
            "SELECT DISTINCT s.id_order_state FROM `{$p}order_state` s
               JOIN `{$p}order_state_lang` l ON l.id_order_state = s.id_order_state
              WHERE s.deleted = 0 AND ($where)"), 'id_order_state'));
    };

    if (trim((string) Configuration::get(SellerLinkRules::CONFIG_DELIVERED)) === '') {
        $delivered = array_unique(array_merge([(int) Configuration::get('PS_OS_DELIVERED')],
            $byName("TRIM(l.name) = 'Términée'")));
        Configuration::updateValue(SellerLinkRules::CONFIG_DELIVERED, implode(',', array_filter($delivered)));
    }

    if (trim((string) Configuration::get(SellerLinkRules::CONFIG_UNDONE)) === '') {
        $undone = array_unique(array_merge([(int) Configuration::get('PS_OS_CANCELED'), (int) Configuration::get('PS_OS_REFUND')],
            $byName("l.name LIKE '%Annulée%'")));
        sort($undone);
        Configuration::updateValue(SellerLinkRules::CONFIG_UNDONE, implode(',', array_filter($undone)));
    }

    (new Logger())->info('twizasolidarity 1.64.0: a revendeur\'s commission is earned at « Delivered » or « Términée »'
        . ' and undone at any cancellation or refund state (ADR-316): '
        . Configuration::get(SellerLinkRules::CONFIG_DELIVERED) . ' / ' . Configuration::get(SellerLinkRules::CONFIG_UNDONE));

    Configuration::updateValue('TS_MODULE_VERSION', '1.64.0');

    return true;
}
