<?php
/**
 * TWIZA Universe — exclusions, and the ledger of the rule's runs
 * (ADR-331 step 3).
 *
 * A run is written in ONE transaction: its rows in ts_universe_product and
 * its ledger together, or neither. Undoing a run puts back exactly what it
 * changed, and only where nothing has changed since — a row a person has
 * touched after the run is left to them and reported.
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Universe\Universe\Infrastructure;

use Db;
use Twiza\Universe\Universe\Domain\MembershipPlan;

if (!defined('_PS_VERSION_')) {
    exit;
}

final class MembershipRepository
{
    /** @var Db */
    private $db;

    public function __construct(?Db $db = null)
    {
        $this->db = $db ?: Db::getInstance();
    }

    private function t(string $table): string
    {
        return '`' . _DB_PREFIX_ . $table . '`';
    }

    /** @return array<int, string> id_product => source */
    public function current(int $idUniverse): array
    {
        $out = [];

        foreach ((array) $this->db->executeS('SELECT `id_product`, `source` FROM ' . $this->t('ts_universe_product')
            . ' WHERE `id_ts_universe` = ' . $idUniverse) as $r) {
            $out[(int) $r['id_product']] = (string) $r['source'];
        }

        return $out;
    }

    /** @return int[] */
    public function excludedIds(int $idUniverse): array
    {
        return array_map('intval', array_column((array) $this->db->executeS('SELECT `id_product` FROM '
            . $this->t('ts_universe_exclusion') . ' WHERE `id_ts_universe` = ' . $idUniverse), 'id_product'));
    }

    /** @return array<int, array<string, mixed>> with the product's name */
    public function exclusions(int $idUniverse, int $idLang): array
    {
        $rows = $this->db->executeS('SELECT e.*, pl.`name`, p.`reference`
               FROM ' . $this->t('ts_universe_exclusion') . ' e
               LEFT JOIN ' . $this->t('product') . ' p ON p.`id_product` = e.`id_product`
               LEFT JOIN ' . $this->t('product_lang') . ' pl ON pl.`id_product` = e.`id_product` AND pl.`id_lang` = ' . $idLang . '
                    AND pl.`id_shop` = ' . (int) \Context::getContext()->shop->id . '
              WHERE e.`id_ts_universe` = ' . $idUniverse . ' ORDER BY e.`created_at` DESC');

        return is_array($rows) ? $rows : [];
    }

    /** Exclude a product: it leaves the univers if the rule had put it there, and the rule never adds it again. */
    public function exclude(int $idUniverse, int $idProduct, string $reason, int $employee): bool
    {
        $ok = $this->db->execute('REPLACE INTO ' . $this->t('ts_universe_exclusion')
            . ' (`id_ts_universe`, `id_product`, `reason`, `created_by_employee`, `created_at`) VALUES ('
            . $idUniverse . ', ' . $idProduct . ', \'' . pSQL(mb_substr($reason, 0, 255)) . '\', ' . $employee . ', \'' . date('Y-m-d H:i:s') . '\')');

        return $ok && $this->db->delete('ts_universe_product', '`id_ts_universe` = ' . $idUniverse
            . ' AND `id_product` = ' . $idProduct . ' AND `source` = \'' . MembershipPlan::RULE . '\'');
    }

    public function lift(int $idUniverse, int $idProduct): bool
    {
        return $this->db->delete('ts_universe_exclusion', '`id_ts_universe` = ' . $idUniverse . ' AND `id_product` = ' . $idProduct);
    }

    public function isExcluded(int $idUniverse, int $idProduct): bool
    {
        return (int) $this->db->getValue('SELECT COUNT(*) FROM ' . $this->t('ts_universe_exclusion')
            . ' WHERE `id_ts_universe` = ' . $idUniverse . ' AND `id_product` = ' . $idProduct) > 0;
    }

    /**
     * Write the plans of one run, and its ledger, together. Nothing is
     * written when every plan is empty.
     *
     * @param array<int, MembershipPlan> $plans id_ts_universe => plan
     *
     * @return int the run's id; 0 when there was nothing to write
     */
    public function apply(array $plans, string $trigger, int $employee): int
    {
        $added = 0;
        $removed = 0;

        foreach ($plans as $plan) {
            $added += count($plan->add);
            $removed += count($plan->remove);
        }

        if ($added + $removed === 0) {
            return 0;
        }

        $now = date('Y-m-d H:i:s');
        $this->db->execute('START TRANSACTION');

        try {
            if (!$this->db->insert('ts_universe_run', ['trigger' => pSQL(substr($trigger, 0, 16)), 'id_employee' => $employee,
                'added' => $added, 'removed' => $removed, 'created_at' => $now])) {
                throw new \RuntimeException('the run could not be recorded');
            }

            $idRun = (int) $this->db->Insert_ID();

            foreach ($plans as $idUniverse => $plan) {
                foreach ($plan->add as $idProduct) {
                    $this->must($this->db->insert('ts_universe_product', ['id_ts_universe' => (int) $idUniverse, 'id_product' => $idProduct,
                        'source' => MembershipPlan::RULE, 'created_by_employee' => 0, 'created_at' => $now]));
                    $this->change($idRun, (int) $idUniverse, $idProduct, 'add');
                }

                foreach ($plan->remove as $idProduct) {
                    $this->must($this->db->delete('ts_universe_product', '`id_ts_universe` = ' . (int) $idUniverse
                        . ' AND `id_product` = ' . $idProduct . ' AND `source` = \'' . MembershipPlan::RULE . '\''));
                    $this->change($idRun, (int) $idUniverse, $idProduct, 'remove');
                }
            }

            $this->db->execute('COMMIT');

            return $idRun;
        } catch (\Throwable $e) {
            $this->db->execute('ROLLBACK');

            throw $e;
        }
    }

    private function change(int $idRun, int $idUniverse, int $idProduct, string $action): void
    {
        $this->must($this->db->insert('ts_universe_run_change', ['id_ts_universe_run' => $idRun,
            'id_ts_universe' => $idUniverse, 'id_product' => $idProduct, 'action' => $action]));
    }

    private function must(bool $ok): void
    {
        if (!$ok) {
            throw new \RuntimeException('a membership row could not be written: ' . $this->db->getMsgError());
        }
    }

    /** @return array<int, array<string, mixed>> newest first */
    public function runs(int $limit = 10): array
    {
        $rows = $this->db->executeS('SELECT * FROM ' . $this->t('ts_universe_run')
            . ' ORDER BY `id_ts_universe_run` DESC LIMIT ' . (int) $limit);

        return is_array($rows) ? $rows : [];
    }

    /** The newest run not yet undone — the only one that may be. */
    public function lastOpenRun(): int
    {
        return (int) $this->db->getValue('SELECT `id_ts_universe_run` FROM ' . $this->t('ts_universe_run')
            . ' WHERE `rolled_back_at` IS NULL ORDER BY `id_ts_universe_run` DESC');
    }

    /**
     * Undo a run: what it added (and is still a « rule » row) is taken out;
     * what it removed (and is not back in) is put back as « rule ». Only the
     * newest run not yet undone.
     *
     * @return array{ok: bool, undone: int, skipped: int}
     */
    public function rollback(int $idRun, int $employee): array
    {
        if ($idRun < 1 || $idRun !== $this->lastOpenRun()) {
            return ['ok' => false, 'undone' => 0, 'skipped' => 0];
        }

        $changes = (array) $this->db->executeS('SELECT * FROM ' . $this->t('ts_universe_run_change')
            . ' WHERE `id_ts_universe_run` = ' . $idRun);
        $undone = 0;
        $skipped = 0;
        $now = date('Y-m-d H:i:s');

        $this->db->execute('START TRANSACTION');

        try {
            foreach ($changes as $c) {
                $idUniverse = (int) $c['id_ts_universe'];
                $idProduct = (int) $c['id_product'];
                $source = (string) $this->db->getValue('SELECT `source` FROM ' . $this->t('ts_universe_product')
                    . ' WHERE `id_ts_universe` = ' . $idUniverse . ' AND `id_product` = ' . $idProduct);
                $exists = (int) $this->db->getValue('SELECT COUNT(*) FROM ' . $this->t('ts_universe')
                    . ' WHERE `id_ts_universe` = ' . $idUniverse) > 0;

                /* A univers deleted since the run gets nothing back: its rows would be orphans. */
                if (!$exists) {
                    ++$skipped;
                } elseif ($c['action'] === 'add' && $source === MembershipPlan::RULE) {
                    $this->must($this->db->delete('ts_universe_product', '`id_ts_universe` = ' . $idUniverse
                        . ' AND `id_product` = ' . $idProduct . ' AND `source` = \'' . MembershipPlan::RULE . '\''));
                    ++$undone;
                } elseif ($c['action'] === 'remove' && $source === '') {
                    $this->must($this->db->insert('ts_universe_product', ['id_ts_universe' => $idUniverse, 'id_product' => $idProduct,
                        'source' => MembershipPlan::RULE, 'created_by_employee' => 0, 'created_at' => $now]));
                    ++$undone;
                } else {
                    ++$skipped;
                }
            }

            $this->must($this->db->update('ts_universe_run', ['rolled_back_at' => $now, 'rolled_back_by_employee' => $employee],
                '`id_ts_universe_run` = ' . $idRun));
            $this->db->execute('COMMIT');
        } catch (\Throwable $e) {
            $this->db->execute('ROLLBACK');

            throw $e;
        }

        return ['ok' => true, 'undone' => $undone, 'skipped' => $skipped];
    }
}
