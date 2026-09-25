<?php
/**
 * TWIZA-DEMO-2026 · step 9 — the two things a cooperative can ASK for.
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  BOTH OF THESE ARE PROPOSALS, AND NEITHER CHANGES ANYTHING.           │
 * │                                                                        │
 * │  A product proposal does not create a catalogue product; a revision    │
 * │  does not change a term in force. Both wait for TWIZA, and TWIZA's     │
 * │  side of them is a different phase. The demo leaves both PENDING on    │
 * │  purpose: « submitted and waiting » is the state the portal exists to  │
 * │  show, and a screen where everything has already been decided shows    │
 * │  nothing about waiting.                                                │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * WHO ASKS FOR WHAT, AND WHY IT IS NOT THE SAME COOPERATIVE
 *
 *   C03 proposes a PRODUCT, because it is the new one and has nothing in
 *       the catalogue yet — which is exactly when a cooperative proposes.
 *   C01 proposes a REVISION of its own terms, because you can only revise
 *       an offer you already have, and C03 has none.
 *
 * Measuring the capabilities first changed this step's design: all three
 * cooperatives already hold the revision capability by DEFAULT, so nothing
 * had to be granted for it — while NONE holds the proposal capability, and
 * the capability name is `product_proposal:*`, not the `ts_`-prefixed one
 * the other resources use.
 *
 * EVERY WRITE IS THE COOPERATIVE'S OWN, through the portal services, with a
 * context resolved from its customer account. A demo that wrote a proposal
 * row as an employee would be demonstrating a door that does not exist.
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Solidarity\Demo\Step;

use Twiza\Solidarity\Application\Access\CooperativeContextService;
use Twiza\Solidarity\Application\Offer\CooperativeOfferRevisionService;
use Twiza\Solidarity\Application\Proposal\CooperativeProductProposalService;
use Twiza\Solidarity\Demo\DemoSeedGuard;
use Twiza\Solidarity\Demo\DemoStep;
use Twiza\Solidarity\Domain\Access\CooperativeContext;
use Twiza\Solidarity\Domain\Offer\SupplyMode;
use Twiza\Solidarity\Infrastructure\Persistence\OfferRepository;

final class PortalStep implements DemoStep
{
    /** The offer C01 asks to revise. */
    private const OFFER_CODE = 'DEMO-O-01';

    /** @var CooperativeProductProposalService */
    private $proposals;

    /** @var CooperativeOfferRevisionService */
    private $revisions;

    /** @var CooperativeContextService */
    private $contexts;

    /** @var OfferRepository */
    private $offers;

    public function __construct()
    {
        $this->proposals = new CooperativeProductProposalService();
        $this->revisions = new CooperativeOfferRevisionService();
        $this->contexts = new CooperativeContextService();
        $this->offers = new OfferRepository();
    }

    public function key(): string
    {
        return 'portal';
    }

    public function title(): string
    {
        return 'A product proposed and terms questioned — both still waiting';
    }

    /**
     * What C03 wants to put in the catalogue.
     *
     * Prices are decimal strings for the same reason they are everywhere
     * else: a literal would be a float the moment PHP read the file.
     *
     * @return array<string, mixed>
     */
    public static function proposal(): array
    {
        return [
            'proposed_name' => 'Couverture en laine de Chefchaouen (démo)',
            'proposed_description' => 'Tissée à la main sur métier traditionnel, laine locale non teinte. '
                . 'Proposition de démonstration : TWIZA n’a rien décidé.',
            'proposed_category_hint' => 'Textile / couvertures',
            'cooperative_reference' => 'DEMO-C03-COUV-01',
            'requested_purchase_price' => '420.000000',
            'currency_iso' => 'MAD',
            'preparation_days_min' => 14,
            'preparation_days_max' => 30,
            'production_capacity_quantity' => 4,
            'production_capacity_period' => 'month',
            'default_supply_mode' => SupplyMode::MADE_TO_ORDER,
        ];
    }

    /**
     * What C01 asks to change about DEMO-O-01.
     *
     * A price rise and a longer lead time — the shape of a real request,
     * and the shape TWIZA has a reason to think about rather than rubber
     * stamp.
     *
     * @return array<string, mixed>
     */
    public static function revision(): array
    {
        return [
            'purchase_price' => '19.500000',
            'minimum_quantity' => 1,
            'maximum_quantity' => 60,
            'preparation_days_min' => 3,
            'preparation_days_max' => 6,
            'production_capacity_quantity' => 100,
            'production_capacity_period' => 'month',
            'default_supply_mode' => SupplyMode::CONSIGNMENT,
            'fulfilment_execution_mode' => 'twiza_stock',
        ];
    }

    public function existing(): array
    {
        return [
            'proposals' => $this->countProposals(),
            'submitted_proposals' => $this->countProposals('submitted'),
            'revisions' => $this->countRevisions(),
            'submitted_revisions' => $this->countRevisions('submitted'),
        ];
    }

    public function plan(): array
    {
        $state = $this->existing();
        $plan = [];

        if ((int) $state['submitted_proposals'] === 0) {
            $plan[] = 'DEMO-C03 — propose a product, and send it for review';
        }

        if ((int) $state['submitted_revisions'] === 0) {
            $plan[] = 'DEMO-C01 — ask to change the terms of ' . self::OFFER_CODE;
        }

        return $plan;
    }

    public function apply(): array
    {
        $written = [];
        $refused = [];

        /* ── 1 · the new cooperative proposes a product ── */
        if ($this->countProposals('submitted') === 0) {
            $context = $this->contextFor('DEMO-C03');

            if ($context === null) {
                $refused[] = 'DEMO-C03 — no context; run the accounts step first';
            } else {
                $idProposal = $this->openProposal($context);

                if ($idProposal < 1) {
                    $draft = $this->proposals->createDraft($context, self::proposal());
                    $idProposal = (int) ($draft['id'] ?? $draft['id_ts_product_proposal'] ?? 0);

                    if ($idProposal < 1) {
                        $refused[] = 'DEMO-C03 — the proposal was refused: '
                            . (string) ($draft['reason'] ?? '')
                            . ' ' . implode('; ', (array) ($draft['errors'] ?? []));
                    } else {
                        $written[] = 'DEMO-C03 — drafted a product proposal';
                    }
                }

                if ($idProposal > 0) {
                    $submitted = $this->proposals->submit($context, $idProposal);

                    if (empty($submitted['ok'])) {
                        $refused[] = 'DEMO-C03 — the proposal would not submit: '
                            . (string) ($submitted['reason'] ?? '');
                    } else {
                        $written[] = 'DEMO-C03 — sent it to TWIZA; it waits there';
                    }
                }
            }
        }

        /* ── 2 · an established one questions its own terms ── */
        if ($this->countRevisions('submitted') === 0) {
            $context = $this->contextFor('DEMO-C01');
            $idOffer = $this->offers->idByCode(self::OFFER_CODE);

            if ($context === null) {
                $refused[] = 'DEMO-C01 — no context; run the accounts step first';
            } elseif ($idOffer < 1) {
                $refused[] = self::OFFER_CODE . ' does not exist; run the offers step first';
            } else {
                $idRevision = $this->openRevision($context, $idOffer);

                if ($idRevision < 1) {
                    $draft = $this->revisions->createDraft($context, $idOffer, self::revision());
                    $idRevision = (int) ($draft['id'] ?? $draft['id_ts_offer_revision'] ?? 0);

                    if ($idRevision < 1) {
                        $refused[] = 'DEMO-C01 — the revision was refused: '
                            . (string) ($draft['reason'] ?? '')
                            . ' ' . implode('; ', (array) ($draft['errors'] ?? []));
                    } else {
                        $written[] = 'DEMO-C01 — drafted a revision of ' . self::OFFER_CODE;
                    }
                }

                if ($idRevision > 0) {
                    $submitted = $this->revisions->submit($context, $idRevision);

                    if (empty($submitted['ok'])) {
                        $refused[] = 'DEMO-C01 — the revision would not submit: '
                            . (string) ($submitted['reason'] ?? '');
                    } else {
                        $written[] = 'DEMO-C01 — asked TWIZA for 19.500000 and 3–6 days;'
                            . ' the terms in force are unchanged';
                    }
                }
            }
        }

        return ['written' => $written, 'refused' => $refused];
    }

    /* ═════════════════════════════ internals ═════════════════════════════ */

    private function contextFor(string $cooperativeCode): ?CooperativeContext
    {
        foreach (AccountsStep::definitions() as $account) {
            if ($account['cooperative'] !== $cooperativeCode) {
                continue;
            }

            $idCustomer = (int) \Db::getInstance()->getValue(
                'SELECT `id_customer` FROM `' . _DB_PREFIX_ . 'customer`
                  WHERE `email` = \'' . pSQL((string) $account['email']) . '\' AND `deleted` = 0');

            if ($idCustomer < 1) {
                return null;
            }

            $context = $this->contexts->resolveForCustomer($idCustomer);

            return $context->isGranted() ? $context : null;
        }

        return null;
    }

    /** A proposal of this cooperative's that is still a draft. */
    private function openProposal(CooperativeContext $context): int
    {
        return (int) \Db::getInstance()->getValue(
            'SELECT `id_ts_product_proposal` FROM `' . _DB_PREFIX_ . 'ts_product_proposal`
              WHERE `id_ts_cooperative` = ' . $context->idCooperative() . '
                AND `status` = \'draft\'
              ORDER BY `id_ts_product_proposal` ASC');
    }

    private function openRevision(CooperativeContext $context, int $idOffer): int
    {
        return (int) \Db::getInstance()->getValue(
            /* `id_ts_offer_revision` and `revision_status` — neither is what
               the table's own name suggests, and guessing them threw an
               « unknown column » from inside a step that had already
               reported progress. */
            'SELECT `id_ts_offer_revision`
               FROM `' . _DB_PREFIX_ . 'ts_cooperative_product_offer_revision`
              WHERE `id_ts_cooperative` = ' . $context->idCooperative() . '
                AND `id_ts_cooperative_product_offer` = ' . (int) $idOffer . '
                AND `revision_status` = \'draft\'
              ORDER BY `id_ts_offer_revision` ASC');
    }

    private function countProposals(?string $status = null): int
    {
        return (int) \Db::getInstance()->getValue(
            'SELECT COUNT(*) FROM `' . _DB_PREFIX_ . 'ts_product_proposal`'
            . ($status === null ? '' : ' WHERE `status` = \'' . pSQL($status) . '\''));
    }

    private function countRevisions(?string $status = null): int
    {
        return (int) \Db::getInstance()->getValue(
            'SELECT COUNT(*) FROM `' . _DB_PREFIX_ . 'ts_cooperative_product_offer_revision`'
            . ($status === null ? '' : ' WHERE `revision_status` = \'' . pSQL($status) . '\''));
    }
}
