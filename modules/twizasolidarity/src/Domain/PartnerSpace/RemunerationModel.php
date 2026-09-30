<?php
/**
 * TWIZA Solidarity — how each role is paid, in the words of Profils
 * Twiza.xlsx (« Structure de rémunération »), for the partner's own
 * « Your agreement » section (ADR-302).
 *
 * The sentence says the MODEL; the numbers are elsewhere and are the
 * partner's own: an approved offer's purchase price, a signed commission
 * agreement's rate. Nothing here is a figure, so nothing here can disagree
 * with a figure.
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Solidarity\Domain\PartnerSpace;

use Twiza\Solidarity\Domain\Cooperative\PartnerKind;

final class RemunerationModel
{
    /** @return array<string, string> kind → the model, as a catalogue source */
    public static function labels(): array
    {
        return [
            PartnerKind::ARTISAN => 'TWIZA buys your products at the purchase price agreed product by product — the price on each of your approved offers. An advance is possible for a custom order or one that needs raw materials.',
            PartnerKind::PRODUCTION_UNIT => 'TWIZA pays the production price agreed per product, batch or order — the price on each of your approved offers. A volume price may be agreed, never below the minimum price you accepted.',
            PartnerKind::ASSOCIATION => 'TWIZA buys your products at the purchase price agreed product by product — the price on each of your approved offers.',
            PartnerKind::RESELLER => 'TWIZA buys at the wholesale price agreed on each of your approved offers; your margin is between what you paid and that price. As a seller, a commission on the online orders that come through your link, once delivered, when your agreement provides it. No aggregation commission unless you also act as an aggregator.',
            PartnerKind::AGGREGATOR => 'A commission on the purchase value of the goods TWIZA accepts at reception, set when your agreement is signed; transport, taxes, returns, cancellations and non-conforming goods excluded.',
            PartnerKind::REFERRER => 'A fixed bonus, paid once, for each partner you referred that TWIZA validates and activates.',
            PartnerKind::EXHIBITOR => 'When the stock is TWIZA\'s: a commission on the net sales collected at your point. When you buy the stock: your resale margin, without commission.',
            PartnerKind::OPERATOR => 'A commission on the net sales collected at the point you run; a bonus may be agreed on objectives, service quality and reliable inventories.',
            PartnerKind::UNSPECIFIED => 'Your role at TWIZA has not been recorded yet, so neither has how you are paid. Ask your TWIZA contact.',
        ];
    }

    public static function for(string $kind): string
    {
        $labels = self::labels();

        return $labels[$kind] ?? $labels[PartnerKind::UNSPECIFIED];
    }

    /** Statement states a partner may see: decided ones, never a draft. */
    public static function visibleStatementStates(): array
    {
        return ['approved', 'disputed', 'locked', 'archived'];
    }

    /** Agreement states a partner may see: signed ones, never a draft. */
    public static function visibleAgreementStates(): array
    {
        return ['signed', 'superseded', 'terminated'];
    }
}
