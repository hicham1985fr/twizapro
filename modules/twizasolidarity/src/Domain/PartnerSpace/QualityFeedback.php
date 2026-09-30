<?php
/**
 * TWIZA Solidarity — what a supplier is told about the goods TWIZA received
 * from it (Profils Twiza.xlsx: « fournir les retours utiles pour améliorer les
 * produits », « fournir les retours qualité »).
 *
 * The inspection decision is recorded in an employee's words (« Accept »,
 * « Reject »), which read as orders. The partner reads what HAPPENED to its
 * goods instead. The findings keep their own vocabulary (FindingCode,
 * FindingSeverity); nothing here is decided, only said.
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Solidarity\Domain\PartnerSpace;

use Twiza\Solidarity\Domain\Receiving\InspectionDecision;

final class QualityFeedback
{
    /** @return array<string, string> catalogue sources, keyed by InspectionDecision */
    public static function decisionLabels(): array
    {
        return [
            InspectionDecision::ACCEPT => 'Accepted in full',
            InspectionDecision::PARTIAL_ACCEPT => 'Accepted in part',
            InspectionDecision::QUARANTINE => 'Set aside to be checked',
            InspectionDecision::REJECT => 'Refused',
        ];
    }
}
