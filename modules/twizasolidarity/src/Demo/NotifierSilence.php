<?php
/**
 * TWIZA Solidarity — nothing leaves this environment while the demo runs.
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  THE OWNER AUTHORISED DISABLING THE NOTIFIERS. THIS DOES NOT DISABLE   │
 * │  THEM, BECAUSE MEASURING FOUND A BETTER INSTRUMENT.                    │
 * │                                                                        │
 * │  `Hook::disableHooksForModule()` is PrestaShop's own public API and it │
 * │  is PROCESS-LOCAL: it appends a module id to a static array that the   │
 * │  hook dispatcher excludes from its exec list, and cleans the cached    │
 * │  module-by-hook list. No row is written. No configuration is touched.  │
 * │  Nothing has to be restored afterwards, because nothing was moved —    │
 * │  the silence dies with the process rather than with somebody           │
 * │  remembering.                                                          │
 * │                                                                        │
 * │  `Module::disable()` was the obvious route and is the wrong one: it    │
 * │  DELETES the `module_shop` row and calls `uninstallOverrides()`. A     │
 * │  seeder that removes a module's overrides to place an order is not     │
 * │  borrowing a setting, it is editing the shop.                          │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * WHAT WAS MEASURED BEFORE TRUSTING ANY OF THIS
 *
 *   · `whatsappalarm` is on `actionValidateOrder`, enabled for new orders,
 *     with a REAL phone in `WAALARM_TEAM_PHONES` and a live
 *     `WASENDER_TOKEN`. `isConfigured()` returns true and `curl_exec()`
 *     follows. Placing an order WOULD have called out.
 *   · `whatsappnotifier` is on `actionOrderStatusPostUpdate` with
 *     `WHATSAPP_ENABLED = 1`.
 *   · The order-confirmation EMAIL is not a risk and is not silenced here:
 *     exactly one order state on this shop carries `send_email = 1` (state
 *     10, awaiting bank transfer) and the counter books against
 *     `PS_OS_DELIVERED`. Silencing something that does not fire would be a
 *     claim rather than a protection.
 *
 * THE POINT IS THE VERIFICATION, NOT THE SWITCH. `witness()` counts the rows
 * either notifier would write if it fired. The caller takes one before and
 * one after, and a demo run that changes either number has broken its own
 * rule — whatever this class believes it did.
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Solidarity\Demo;

final class NotifierSilence
{
    /**
     * The modules that reach outside this shop when an order is validated.
     *
     * Named, not detected. A list built by scanning for `curl_exec` would
     * grow a false sense of completeness the first time somebody used a
     * different HTTP client.
     */
    private const OUTWARD = ['whatsappnotifier', 'whatsappalarm'];

    /**
     * Tables either notifier writes to when it fires.
     *
     * A send that failed still leaves a row, which is exactly why these are
     * counted rather than the logs read: the row is written before the
     * request and survives the failure.
     */
    private const WITNESS = ['whatsapp_conversation', 'whatsapp_alarm_alert'];

    /**
     * Silence them for this process only.
     *
     * @return array{silenced: array<string, int>, absent: array<int, string>}
     */
    public static function engage(): array
    {
        $silenced = [];
        $absent = [];

        foreach (self::OUTWARD as $name) {
            $id = (int) \Db::getInstance()->getValue(
                'SELECT `id_module` FROM `' . _DB_PREFIX_ . 'module`
                  WHERE `name` = \'' . pSQL($name) . '\'');

            if ($id < 1) {
                /* Reported, not skipped. « It is not installed » and « I did
                   not look » must not read alike. */
                $absent[] = $name;

                continue;
            }

            \Hook::disableHooksForModule($id);
            $silenced[$name] = $id;
        }

        return ['silenced' => $silenced, 'absent' => $absent];
    }

    /**
     * What the notifiers have written so far.
     *
     * @return array<string, int>
     */
    public static function witness(): array
    {
        $counts = [];

        foreach (self::WITNESS as $table) {
            $full = _DB_PREFIX_ . $table;

            $exists = \Db::getInstance()->executeS(
                'SHOW TABLES LIKE \'' . pSQL($full) . '\'');

            $counts[$table] = (is_array($exists) && $exists !== [])
                ? (int) \Db::getInstance()->getValue('SELECT COUNT(*) FROM `' . $full . '`')
                : -1;
        }

        return $counts;
    }

    /**
     * Whether the notifiers stayed quiet between two witnesses.
     *
     * @param array<string, int> $before
     * @param array<string, int> $after
     *
     * @return array<int, string> the tables that moved, empty when none did
     */
    public static function noise(array $before, array $after): array
    {
        $moved = [];

        foreach ($after as $table => $count) {
            $was = $before[$table] ?? -1;

            if ($was !== $count) {
                $moved[] = $table . ': ' . $was . ' → ' . $count;
            }
        }

        return $moved;
    }

    /**
     * That nothing persistent was changed by engaging.
     *
     * Returned as a fingerprint the caller can compare across the run: if
     * this differs afterwards, something wrote where this class promised it
     * would not.
     *
     * @return array<string, string>
     */
    public static function fingerprint(): array
    {
        $print = [];

        foreach (self::OUTWARD as $name) {
            $row = \Db::getInstance()->getRow(
                'SELECT m.`id_module`, m.`active`,
                        (SELECT COUNT(*) FROM `' . _DB_PREFIX_ . 'module_shop` ms
                          WHERE ms.`id_module` = m.`id_module`) AS `shops`,
                        (SELECT COUNT(*) FROM `' . _DB_PREFIX_ . 'hook_module` hm
                          WHERE hm.`id_module` = m.`id_module`) AS `hooks`
                   FROM `' . _DB_PREFIX_ . 'module` m
                  WHERE m.`name` = \'' . pSQL($name) . '\'');

            $print[$name] = is_array($row) && $row !== []
                ? 'active=' . (int) $row['active']
                    . ' shops=' . (int) $row['shops']
                    . ' hooks=' . (int) $row['hooks']
                : 'absent';
        }

        return $print;
    }
}
