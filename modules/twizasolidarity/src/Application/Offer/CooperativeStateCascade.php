<?php
/**
 * TWIZA Solidarity — keeping offers honest when a cooperative changes state.
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  THE RULE: an active offer may never belong to a cooperative that is    │
 * │  not approved, verified and active.                                     │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * P4.5 allowed two ways to hold that line:
 *
 *   (a) cascade — when a cooperative is suspended, archived or deactivated,
 *       deactivate its active offers in the same transaction;
 *   (b) block — refuse the cooperative state change until an operator has
 *       deactivated the offers by hand.
 *
 * This implements **(a)**, transactionally, because (b) puts the system in a
 * state where the correct administrative action is impossible: an operator who
 * discovers a cooperative is fraudulent must be able to suspend it *now*, not
 * after clearing forty offers one at a time. Blocking would also leave the
 * dangerous state — a live offer under a suspended cooperative — in place for
 * exactly as long as the clean-up takes.
 *
 * What the cascade deliberately does NOT do:
 *
 *   - it does not delete anything. Offers are deactivated, never removed;
 *   - it does not change `status`. An approved offer stays approved, so
 *     reinstating the cooperative is one deliberate reactivation per offer
 *     rather than a guess about what was live before;
 *   - it does not reactivate on the way back. Restoring a cooperative does not
 *     restore its offers, because "was active before it was suspended" is not
 *     the same as "should be active now".
 *
 * Every affected offer is stamped with the reason in `notes_internal` and
 * written to the module log, so the deactivation is never silent.
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Solidarity\Application\Offer;

use Twiza\Solidarity\Domain\Cooperative\CooperativeStatus;
use Twiza\Solidarity\Domain\Cooperative\VerificationStatus;
use Twiza\Solidarity\Infrastructure\Persistence\OfferRepository;
use Twiza\Solidarity\Infrastructure\PrestaShop\Logger;

final class CooperativeStateCascade
{
    /** @var \Db */
    private $db;

    /** @var Logger */
    private $logger;

    public function __construct(?\Db $db = null, ?Logger $logger = null)
    {
        $this->db = $db ?: \Db::getInstance();
        $this->logger = $logger ?: new Logger();
    }

    /**
     * Is this cooperative fit to own an ACTIVE offer?
     *
     * All three conditions, not any of them: approved says a human accepted
     * the relationship, verified says the paperwork was checked, active says
     * it is trading today.
     *
     * @param array<string, mixed>|null $cooperative
     */
    public static function permitsActiveOffers(?array $cooperative): bool
    {
        if ($cooperative === null) {
            return false;
        }

        return (string) ($cooperative['status'] ?? '') === CooperativeStatus::APPROVED
            && (string) ($cooperative['verification_status'] ?? '') === VerificationStatus::VERIFIED
            && (int) ($cooperative['active'] ?? 0) === 1;
    }

    /**
     * Deactivate every active offer of a cooperative, in one transaction.
     *
     * Call this INSIDE the same transaction as the cooperative change where
     * possible; when called standalone it opens its own.
     *
     * @return int the number of offers deactivated, or -1 on failure
     */
    public function deactivateOffersOf(int $idCooperative, string $reason, bool $ownTransaction = true): int
    {
        if ($idCooperative <= 0) {
            return 0;
        }

        $table = _DB_PREFIX_ . OfferRepository::TABLE;

        if (!$this->db->executeS('SHOW TABLES LIKE \'' . pSQL($table) . '\'')) {
            /* The offers table does not exist yet — nothing to cascade to. */
            return 0;
        }

        if ($ownTransaction) {
            $this->db->execute('START TRANSACTION');
        }

        try {
            /* Lock the offers before reading them, so a concurrent activation
               cannot slip in between the read and the write. executeS() rather
               than getValue(): PrestaShop appends LIMIT 1, which is a syntax
               error after FOR UPDATE. */
            $locked = $this->db->executeS(
                'SELECT `id_ts_cooperative_product_offer` FROM `' . $table . '`
                 WHERE `id_ts_cooperative` = ' . (int) $idCooperative . '
                   AND `active` = 1 FOR UPDATE'
            );

            if (!is_array($locked) || $locked === []) {
                if ($ownTransaction) {
                    $this->db->execute('COMMIT');
                }

                return 0;
            }

            $ids = array_map(
                static function (array $row) {
                    return (int) $row['id_ts_cooperative_product_offer'];
                },
                $locked
            );

            $stamp = date('Y-m-d H:i:s');
            $note = sprintf('[%s] Deactivated automatically: %s', $stamp, $reason);

            $ok = $this->db->execute(
                'UPDATE `' . $table . '`
                 SET `active` = 0,
                     `updated_at` = \'' . pSQL($stamp) . '\',
                     `notes_internal` = CONCAT(COALESCE(`notes_internal`, \'\'), \'' . pSQL("\n" . $note) . '\')
                 WHERE `id_ts_cooperative_product_offer` IN (' . implode(',', $ids) . ')'
            );

            if ($ok === false) {
                if ($ownTransaction) {
                    $this->db->execute('ROLLBACK');
                }

                return -1;
            }

            if ($ownTransaction) {
                $this->db->execute('COMMIT');
            }

            $this->logger->info('Cooperative state cascade deactivated offers', [
                'id_ts_cooperative' => $idCooperative,
                'offers' => implode(',', $ids),
                'reason' => $reason,
            ]);

            return count($ids);
        } catch (\Throwable $e) {
            if ($ownTransaction) {
                $this->db->execute('ROLLBACK');
            }

            $this->logger->error('Cooperative state cascade failed', [
                'id_ts_cooperative' => $idCooperative,
                'message' => $e->getMessage(),
            ]);

            return -1;
        }
    }

    /**
     * How many active offers a cooperative currently has.
     *
     * Used by the Back Office to warn before a state change, so the operator
     * knows what the cascade is about to do rather than discovering it after.
     */
    public function activeOfferCount(int $idCooperative): int
    {
        if ($idCooperative <= 0) {
            return 0;
        }

        $table = _DB_PREFIX_ . OfferRepository::TABLE;

        if (!$this->db->executeS('SHOW TABLES LIKE \'' . pSQL($table) . '\'')) {
            return 0;
        }

        return (int) $this->db->getValue(
            'SELECT COUNT(*) FROM `' . $table . '`
             WHERE `id_ts_cooperative` = ' . (int) $idCooperative . ' AND `active` = 1'
        );
    }
}
