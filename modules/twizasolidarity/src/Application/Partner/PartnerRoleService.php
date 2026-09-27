<?php
/**
 * TWIZA Solidarity — recording who referred a partner, and who runs a point.
 *
 * The refusals are the whole point of this class. A « referred by » that
 * names a partner who is not a référenceur, or a point handed to a producer,
 * would make a space show somebody work that is not theirs.
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Solidarity\Application\Partner;

use Twiza\Solidarity\Domain\Cooperative\PartnerKind;
use Twiza\Solidarity\Infrastructure\Persistence\PartnerRoleRepository;

if (!defined('_PS_VERSION_')) {
    exit;
}

final class PartnerRoleService
{
    /** @var PartnerRoleRepository */
    private $repository;

    public function __construct(?PartnerRoleRepository $repository = null)
    {
        $this->repository = $repository ?: new PartnerRoleRepository();
    }

    /** Why this referral cannot be recorded — or '' when it can. */
    public function refuseReferrer(int $idPartner, int $idReferrer): string
    {
        if ($idPartner < 1 || $this->repository->kindOf($idPartner) === '') {
            return 'That partner does not exist.';
        }

        if ($idReferrer === 0) {
            return '';
        }

        if ($idReferrer === $idPartner) {
            return 'A partner cannot have referred itself.';
        }

        if ($this->repository->kindOf($idReferrer) !== PartnerKind::REFERRER) {
            return 'Only a partner recorded as « Référenceur » can have referred another.';
        }

        return '';
    }

    /** @return array{ok: bool, message: string} */
    public function setReferrer(int $idPartner, int $idReferrer): array
    {
        $why = $this->refuseReferrer($idPartner, $idReferrer);

        if ($why !== '') {
            return ['ok' => false, 'message' => $why];
        }

        return $this->repository->setReferrer($idPartner, $idReferrer)
            ? ['ok' => true, 'message' => 'Referral recorded.']
            : ['ok' => false, 'message' => 'The referral could not be recorded.'];
    }

    /** Why this partner cannot run this point — or '' when it can. */
    public function refusePointOperator(int $idSalesPoint, int $idPartner): string
    {
        if ($idSalesPoint < 1) {
            return 'Choose a sales point.';
        }

        if ($idPartner === 0) {
            return '';
        }

        if (!PartnerKind::runsAPlace($this->repository->kindOf($idPartner))) {
            return 'Only a « Vendeur exposant » or an « Exploitant partenaire TWIZA » runs a sales point.';
        }

        return '';
    }

    /** @return array{ok: bool, message: string} */
    public function setPointOperator(int $idSalesPoint, int $idPartner): array
    {
        $why = $this->refusePointOperator($idSalesPoint, $idPartner);

        if ($why !== '') {
            return ['ok' => false, 'message' => $why];
        }

        return $this->repository->setPointOperator($idSalesPoint, $idPartner)
            ? ['ok' => true, 'message' => 'Sales point updated.']
            : ['ok' => false, 'message' => 'The sales point could not be updated.'];
    }
}
