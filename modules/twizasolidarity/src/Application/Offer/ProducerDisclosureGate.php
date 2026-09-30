<?php
/**
 * TWIZA Solidarity — the one place that asks « who made this » before an offer
 * is approved, and before a maker-asserting badge is shown.
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  TWO CALLERS, ONE ANSWER — AND THAT IS THE WHOLE REASON IT EXISTS.     │
 * │                                                                        │
 * │  An offer reaches `approved` down two paths in the offers screen: the  │
 * │  form save, which writes `status` among sixteen other fields, and the  │
 * │  status action, which transitions it alone. Putting the rule in the    │
 * │  controller twice would make the second copy the one somebody forgets. │
 * │  `BadgePublication` learned this the same way: the queries narrow and  │
 * │  one class decides.                                                    │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * IT READS. `ProducerDisclosure` is pure and knows the rule; this knows where
 * the partner row and the enforcement dial live. Nothing here writes, and the
 * answer is a sentence an employee can act on rather than a boolean a screen
 * has to invent wording for.
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Solidarity\Application\Offer;

use Db;
use Twiza\Solidarity\Domain\Cooperative\PartnerKind;
use Twiza\Solidarity\Domain\Cooperative\ProducerDisclosure;
use Twiza\Solidarity\Domain\Offer\OfferStatus;
use Twiza\Solidarity\Infrastructure\Persistence\PartnerKindRuleRepository;

if (!defined('_PS_VERSION_')) {
    exit;
}

final class ProducerDisclosureGate
{
    /** @var Db */
    private $db;

    /** @var PartnerKindRuleRepository */
    private $rules;

    public function __construct(?Db $db = null, ?PartnerKindRuleRepository $rules = null)
    {
        $this->db = $db ?: Db::getInstance();
        $this->rules = $rules ?: new PartnerKindRuleRepository($this->db);
    }

    /**
     * Why this offer may not take this status — or '' when it may.
     *
     * ONLY `approved` IS GATED. A draft, a pending review, a suspension and an
     * archive all say « this is not on sale », and refusing to archive an
     * offer because its producer is unnamed would trap the exact rows an
     * employee is trying to take down.
     */
    public function refuseOfferStatus(int $idCooperative, string $targetStatus, int $idOffer = 0): string
    {
        if ($targetStatus !== OfferStatus::APPROVED) {
            return '';
        }

        $cooperative = $this->cooperative($idCooperative);

        if ($cooperative === null) {
            /* No partner row means the offer names a partner that is gone. A
               different defect, and not this rule's to report. */
            return '';
        }

        /* A référenceur, a vendeur exposant or an exploitant supplies nothing
           to TWIZA (Profils Twiza.xlsx). An approved offer in their name would
           put a product on sale from somebody who never sells TWIZA anything —
           so it is refused outright, not merely warned about. */
        $kind = (string) ($cooperative['partner_kind'] ?? '');

        if (!PartnerKind::supplies($kind)) {
            return sprintf(
                'This partner is recorded as « %s », which supplies nothing to TWIZA.'
                . ' An offer can only be approved for a supplier.',
                PartnerKind::label($kind)
            );
        }

        /* ADR-309 — the maker named on THIS offer, verified by an employee
           from the intermediary's proof, answers « who made it » for this
           product. The partner-level name (F1) still answers for the others. */
        if ($idOffer > 0 && (new \Twiza\Solidarity\Infrastructure\Persistence\OfferMakerRepository($this->db))->verifiedMakerOf($idOffer) !== '') {
            return '';
        }

        $enforcement = $this->rules->enforcementFor(
            ProducerDisclosure::RULE_REQUIRES_ACTUAL_PRODUCER,
            $kind
        );

        return ProducerDisclosure::refuseOfferApproval($cooperative, $enforcement);
    }

    /**
     * The same question when the rule is not set to `block`: the concern in
     * words, for a screen that wants to warn without refusing.
     */
    public function offerConcern(int $idCooperative): string
    {
        $cooperative = $this->cooperative($idCooperative);

        return $cooperative === null ? '' : ProducerDisclosure::offerConcern($cooperative);
    }

    /**
     * Why this badge assignment may not be attested — or '' when it may.
     *
     * A badge that does not assert authorship is none of this class's
     * business, and neither is an assignment on a cooperative or a category:
     * « who made this » is a question about an OBJECT.
     *
     * @param array<string, mixed> $badge      the catalogue row
     * @param string               $entityType the assignment's entity type
     */
    public function refuseMakerClaim(array $badge, string $entityType, int $entityId): string
    {
        if ((int) ($badge['asserts_maker'] ?? 0) !== 1) {
            return '';
        }

        if ($entityType !== 'product' || $entityId < 1) {
            return '';
        }

        $cooperative = $this->supplierOfProduct($entityId);

        $enforcement = $this->rules->enforcementFor(
            ProducerDisclosure::RULE_FORBIDS_UNBACKED_MAKER_CLAIM,
            $cooperative === null ? '' : (string) ($cooperative['partner_kind'] ?? '')
        );

        return ProducerDisclosure::refuseMakerClaim($cooperative, $enforcement);
    }

    /**
     * Which of these products may carry a badge that states who made them.
     *
     * ONE QUERY FOR THE WHOLE BATCH. `BadgeDisplayService::forEntities()`
     * exists to stop an N+1 on a listing page; answering this per card would
     * rebuild the very thing it prevents, by the back door — the same mistake
     * its own comment records about the listing hook.
     *
     * @param array<int, int> $productIds
     *
     * @return array<int, bool> product id => may draw
     */
    public function mayDrawMakerBadge(array $productIds): array
    {
        $ids = [];

        foreach ($productIds as $id) {
            $id = (int) $id;

            if ($id > 0) {
                $ids[$id] = $id;
            }
        }

        if ($ids === []) {
            return [];
        }

        /* Absent from the result means no supplier, which `mayDrawMakerBadge()`
           answers true for — a data gap is the attestation rule's business. */
        $out = array_fill_keys(array_keys($ids), true);

        $intermediaries = array_map(
            static function (string $kind): string {
                return '\'' . pSQL($kind) . '\'';
            },
            PartnerKind::intermediary()
        );

        /* Only the offending shape is selected: a declared intermediary with
           nothing named in its place. Everything else keeps its badge, so the
           query answers the question instead of listing the catalogue. */
        $rows = $this->db->executeS(
            'SELECT DISTINCT o.`id_product`
               FROM `' . _DB_PREFIX_ . 'ts_cooperative_product_offer` o
               JOIN `' . _DB_PREFIX_ . 'ts_cooperative` c
                 ON c.`id_ts_cooperative` = o.`id_ts_cooperative`
              WHERE o.`id_product` IN (' . implode(', ', array_map('intval', $ids)) . ')
                AND o.`active` = 1
                AND o.`status` = \'' . pSQL(OfferStatus::APPROVED) . '\'
                AND c.`partner_kind` IN (' . implode(', ', $intermediaries) . ')
                AND c.`actual_producer_name` = \'\'
                AND (c.`actual_producer_partner_id` IS NULL
                     OR c.`actual_producer_partner_id` = 0)');

        if (is_array($rows)) {
            foreach ($rows as $row) {
                $out[(int) $row['id_product']] = false;
            }
        }

        return $out;
    }

    /** @return array<string, mixed>|null */
    private function cooperative(int $id): ?array
    {
        if ($id < 1) {
            return null;
        }

        $row = $this->db->getRow(
            'SELECT `id_ts_cooperative`, `legal_name`, `partner_kind`,
                    `actual_producer_name`, `actual_producer_partner_id`
               FROM `' . _DB_PREFIX_ . 'ts_cooperative`
              WHERE `id_ts_cooperative` = ' . $id);

        return is_array($row) && $row !== [] ? $row : null;
    }

    /**
     * The partner behind this product's live offer, or null.
     *
     * ┌────────────────────────────────────────────────────────────────────┐
     * │  A PARTNER THAT OWES A DECLARATION AND HAS NOT MADE ONE COMES FIRST.│
     * │                                                                    │
     * │  A product can carry offers from several partners — the settlement  │
     * │  model has supported that since P12. If one of them is a reseller   │
     * │  with no producer named, « made by hand » is unbacked for the units │
     * │  that came from THAT partner, whatever the others declared.         │
     * │                                                                    │
     * │  The obvious ordering — « undeclared first » — gets this backwards. │
     * │  A `production_unit` has an empty `actual_producer_name` too, and    │
     * │  owes nothing, so it would sort to the top and answer ''. The       │
     * │  ordering therefore asks the rule's real question: is this partner  │
     * │  an intermediary AND silent. Only that pair jumps the queue.        │
     * └────────────────────────────────────────────────────────────────────┘
     *
     * @return array<string, mixed>|null
     */
    private function supplierOfProduct(int $idProduct): ?array
    {
        $intermediaries = array_map(
            static function (string $kind): string {
                return '\'' . pSQL($kind) . '\'';
            },
            PartnerKind::intermediary()
        );

        $owesAndIsSilent =
            '(c.`partner_kind` IN (' . implode(', ', $intermediaries) . ')
              AND c.`actual_producer_name` = \'\'
              AND (c.`actual_producer_partner_id` IS NULL
                   OR c.`actual_producer_partner_id` = 0))';

        $row = $this->db->getRow(
            'SELECT c.`id_ts_cooperative`, c.`legal_name`, c.`partner_kind`,
                    c.`actual_producer_name`, c.`actual_producer_partner_id`
               FROM `' . _DB_PREFIX_ . 'ts_cooperative_product_offer` o
               JOIN `' . _DB_PREFIX_ . 'ts_cooperative` c
                 ON c.`id_ts_cooperative` = o.`id_ts_cooperative`
              WHERE o.`id_product` = ' . $idProduct . '
                AND o.`active` = 1
                AND o.`status` = \'' . pSQL(OfferStatus::APPROVED) . '\'
              ORDER BY ' . $owesAndIsSilent . ' DESC,
                       c.`id_ts_cooperative` ASC');

        return is_array($row) && $row !== [] ? $row : null;
    }
}
