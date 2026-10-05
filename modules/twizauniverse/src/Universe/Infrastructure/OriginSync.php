<?php
/**
 * TWIZA Universe — the « Origine » filter, kept equal to the univers
 * (ADR-331 step 3b).
 *
 * The feature is found by the configuration key TS_UNIVERSE_ORIGIN_FEATURE
 * (set by bin/origin-v1.php, never an id in code); each univers by its own
 * value (ts_universe.id_feature_value). A univers that has members and no
 * value yet gets one, named after it in every language. After a change the
 * faceted search's filter blocks are dropped — outside any transaction: its
 * TRUNCATE commits whatever is open (memory: twiza-truncate-breaks-rollback).
 *
 * Runs after every membership run, every change made in the univers screen,
 * and every hour (the automatic run), so an « Origine » set by hand on a
 * product page is put back to what the univers say.
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Universe\Universe\Infrastructure;

use Configuration;
use Db;
use Twiza\Universe\Universe\Domain\OriginPlan;

if (!defined('_PS_VERSION_')) {
    exit;
}

final class OriginSync
{
    public const CFG_FEATURE = 'TS_UNIVERSE_ORIGIN_FEATURE';

    /** @var Db */
    private $db;

    public function __construct(?Db $db = null)
    {
        $this->db = $db ?: Db::getInstance();
    }

    public static function feature(): int
    {
        return (int) Configuration::get(self::CFG_FEATURE);
    }

    /**
     * What a sync would do, per univers.
     *
     * @return array<int, array{value: int, plan: OriginPlan, needs_value: bool}>
     */
    public function plan(): array
    {
        $feature = self::feature();

        if ($feature < 1) {
            return [];
        }

        $out = [];

        foreach ((array) $this->db->executeS('SELECT `id_ts_universe`, `active`, `is_root`, `id_feature_value` FROM `'
            . _DB_PREFIX_ . 'ts_universe`') as $u) {
            if ((int) $u['is_root'] === 1) {
                continue;
            }

            $id = (int) $u['id_ts_universe'];
            $value = (int) $u['id_feature_value'];
            $members = array_map('intval', array_column((array) $this->db->executeS('SELECT `id_product` FROM `'
                . _DB_PREFIX_ . 'ts_universe_product` WHERE `id_ts_universe` = ' . $id), 'id_product'));
            $carrying = $value > 0 ? array_map('intval', array_column((array) $this->db->executeS('SELECT `id_product` FROM `'
                . _DB_PREFIX_ . 'feature_product` WHERE `id_feature` = ' . $feature . ' AND `id_feature_value` = ' . $value), 'id_product')) : [];
            $open = (int) $u['active'] === 1;

            $out[$id] = ['value' => $value, 'plan' => OriginPlan::of($members, $carrying, $open),
                'needs_value' => $value < 1 && $open && $members !== []];
        }

        return $out;
    }

    /**
     * Make the filter equal to the univers.
     *
     * @return array{added: int, removed: int, values_created: int, changes: array<int, array{value: int, add: int[], remove: int[]}>}
     */
    public function sync(): array
    {
        $feature = self::feature();
        $result = ['added' => 0, 'removed' => 0, 'values_created' => 0, 'changes' => []];

        if ($feature < 1) {
            return $result;
        }

        foreach ($this->plan() as $id => $p) {
            $value = $p['value'];

            if ($p['needs_value']) {
                $value = $this->createValue($id, $feature);
                $result['values_created'] += $value > 0 ? 1 : 0;
                $p = $this->plan()[$id];
            }

            if ($value < 1 || $p['plan']->isEmpty()) {
                continue;
            }

            foreach ($p['plan']->add as $idProduct) {
                $this->db->insert('feature_product', ['id_feature' => $feature, 'id_product' => $idProduct,
                    'id_feature_value' => $value], false, true, Db::INSERT_IGNORE);
            }

            if ($p['plan']->remove !== []) {
                $this->db->delete('feature_product', '`id_feature` = ' . $feature . ' AND `id_feature_value` = ' . $value
                    . ' AND `id_product` IN (' . implode(', ', $p['plan']->remove) . ')');
            }

            $result['added'] += count($p['plan']->add);
            $result['removed'] += count($p['plan']->remove);
            $result['changes'][$id] = ['value' => $value, 'add' => $p['plan']->add, 'remove' => $p['plan']->remove];
        }

        if ($result['added'] + $result['removed'] > 0) {
            self::invalidateFacets();
        }

        return $result;
    }

    /**
     * Before a univers is deleted: its value leaves every product. The value
     * itself is kept — products may have carried it before the univers did.
     */
    public function release(int $idUniverse): int
    {
        $feature = self::feature();
        $value = (int) $this->db->getValue('SELECT `id_feature_value` FROM `' . _DB_PREFIX_ . 'ts_universe` WHERE `id_ts_universe` = ' . $idUniverse);

        if ($feature < 1 || $value < 1) {
            return 0;
        }

        $this->db->delete('feature_product', '`id_feature` = ' . $feature . ' AND `id_feature_value` = ' . $value);
        $removed = (int) $this->db->Affected_Rows();

        if ($removed > 0) {
            self::invalidateFacets();
        }

        return $removed;
    }

    /** A new value of « Origine », named after the univers in every language, and mapped to it. */
    private function createValue(int $idUniverse, int $feature): int
    {
        $names = [];

        foreach ((array) $this->db->executeS('SELECT `id_lang`, `name` FROM `' . _DB_PREFIX_ . 'ts_universe_lang`
             WHERE `id_ts_universe` = ' . $idUniverse) as $r) {
            $names[(int) $r['id_lang']] = mb_substr((string) $r['name'], 0, 255);
        }

        if ($names === []) {
            return 0;
        }

        $value = new \FeatureValue();
        $value->id_feature = $feature;
        $value->custom = 0;
        $value->value = $names;

        if (!$value->add()) {
            return 0;
        }

        $this->db->update('ts_universe', ['id_feature_value' => (int) $value->id], '`id_ts_universe` = ' . $idUniverse);

        return (int) $value->id;
    }

    public static function invalidateFacets(): void
    {
        try {
            $faceted = \Module::getInstanceByName('ps_facetedsearch');

            if ($faceted !== false && method_exists($faceted, 'invalidateLayeredFilterBlockCache')) {
                $faceted->invalidateLayeredFilterBlockCache();
            }
        } catch (\Throwable $e) {
            \PrestaShopLogger::addLog('twizauniverse: the filter cache could not be dropped — ' . $e->getMessage(), 2);
        }
    }
}
