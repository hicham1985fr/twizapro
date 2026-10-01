<?php
/**
 * TWIZA Solidarity — an intermediary declares who makes an offer's product,
 * with the proof of where it comes from; an employee records it (ADR-309).
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  ONLY A REVENDEUR OR AN AGRÉGATEUR, ONLY ITS OWN OFFER, ONLY AN OWNER. │
 * │  THE PROOF IS STORED WHERE THE WEB SERVER CANNOT SERVE IT.             │
 * │                                                                        │
 * │  The file is checked by extension AND by what it really is (finfo),    │
 * │  10 MB at most, PDF / JPG / PNG — a scan or a photo of a paper. It is  │
 * │  copied under a random name beside the partner documents (var/, 403)   │
 * │  and read back only by an employee through the Back Office.            │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Solidarity\Application\Offer;

use Twiza\Solidarity\Application\Access\SspAuditService;
use Twiza\Solidarity\Application\Capability\CapabilityResolver;
use Twiza\Solidarity\Domain\Access\CooperativeAccessPolicy;
use Twiza\Solidarity\Domain\Access\CooperativeAction;
use Twiza\Solidarity\Domain\Access\CooperativeContext;
use Twiza\Solidarity\Domain\Access\OwnedResource;
use Twiza\Solidarity\Domain\Access\SspAuditAction;
use Twiza\Solidarity\Domain\Cooperative\PartnerKind;
use Twiza\Solidarity\Domain\Messaging\MessageRules;
use Twiza\Solidarity\Domain\Offer\MakerDeclaration;
use Twiza\Solidarity\Domain\PartnerSpace\PartnerDocumentRules;
use Twiza\Solidarity\Infrastructure\Persistence\OfferMakerRepository;
use Twiza\Solidarity\Infrastructure\Persistence\PartnerDocumentRepository;
use Twiza\Solidarity\Infrastructure\Persistence\PartnerRoleRepository;

if (!defined('_PS_VERSION_')) {
    exit;
}

final class OfferMakerService
{
    public const OK = 'ok';
    public const ALREADY_SENT = 'already_sent';
    public const REFUSED_NOT_PERMITTED = 'not_permitted';
    public const REFUSED_INVALID = 'invalid';
    public const REFUSED_KEY = 'bad_key';
    public const REFUSED_WRITE = 'write_failed';

    /** @var OfferMakerRepository */
    private $makers;

    /** @var PartnerRoleRepository */
    private $roles;

    /** @var CapabilityResolver */
    private $capabilities;

    /** @var SspAuditService */
    private $audit;

    public function __construct(
        ?OfferMakerRepository $makers = null,
        ?PartnerRoleRepository $roles = null,
        ?CapabilityResolver $capabilities = null,
        ?SspAuditService $audit = null
    ) {
        $this->makers = $makers ?: new OfferMakerRepository();
        $this->roles = $roles ?: new PartnerRoleRepository();
        $this->capabilities = $capabilities ?: new CapabilityResolver();
        $this->audit = $audit ?: new SspAuditService();
    }

    /**
     * @param array<string, string> $fields id_offer, maker_name, maker_locality, production_type, note
     *
     * @return array{status: string, id: int, errors: string[]}
     */
    public function declare(CooperativeContext $context, array $fields, string $proofPath, string $proofName, string $clientKey): array
    {
        if (!$this->allowed($context, CooperativeAction::CREATE)) {
            return $this->refuse($context, self::REFUSED_NOT_PERMITTED);
        }

        if (!MessageRules::isClientKey($clientKey)) {
            return $this->refuse($context, self::REFUSED_KEY);
        }

        if ($this->makers->clientKeyUsed($clientKey)) {
            return ['status' => self::ALREADY_SENT, 'id' => 0, 'errors' => []];
        }

        $idOffer = (int) ($fields['id_offer'] ?? 0);
        $name = MessageRules::clean((string) ($fields['maker_name'] ?? ''), true);

        /* ADR-321 — an agrégateur names a producer of ITS NETWORK, verified by
           TWIZA (ADR-308): « référencer individuellement chaque producteur ».
           The name is the producer's own; no invoice is needed for it. */
        $isAggregator = $this->roles->kindOf($context->idCooperative()) === PartnerKind::AGGREGATOR;
        $idMaker = 0;

        if ($isAggregator) {
            $idMaker = (int) ($fields['maker_partner'] ?? 0);
            $network = new \Twiza\Solidarity\Infrastructure\Persistence\PartnerNetworkRepository();

            if ($idMaker < 1 || !$network->isLinked($context->idCooperative(), $idMaker)) {
                return $this->refuse($context, self::REFUSED_INVALID, [MakerDeclaration::REFUSED_NETWORK]);
            }

            $name = (string) \Db::getInstance()->getValue('SELECT COALESCE(NULLIF(TRIM(`display_name_fallback`), \'\'), `legal_name`)
                 FROM `' . _DB_PREFIX_ . 'ts_cooperative` WHERE `id_ts_cooperative` = ' . $idMaker);
        }
        $locality = MessageRules::clean((string) ($fields['maker_locality'] ?? ''), true);
        $type = (string) ($fields['production_type'] ?? '');
        $note = MessageRules::clean((string) ($fields['note'] ?? ''));

        $errors = MakerDeclaration::refuse($name, $locality, $type, $note);

        if ($idOffer < 1 || !$this->makers->ownsOffer($context->idCooperative(), $idOffer)) {
            array_unshift($errors, MakerDeclaration::REFUSED_OFFER);
        }

        $extension = strtolower((string) pathinfo($proofName, PATHINFO_EXTENSION));
        $mime = is_file($proofPath) ? (string) (new \finfo(FILEINFO_MIME_TYPE))->file($proofPath) : '';
        $bytes = is_file($proofPath) ? (int) filesize($proofPath) : 0;

        $hasProof = $proofPath !== '' && is_file($proofPath);

        /* The proof is required of a revendeur; optional for a network producer. */
        if (($hasProof || !$isAggregator) && (!in_array($extension, MakerDeclaration::PROOF_TYPES, true)
            || PartnerDocumentRules::refuseFile($proofName, $mime, $bytes) !== '')) {
            $errors[] = MakerDeclaration::REFUSED_PROOF;
        }

        if ($errors !== []) {
            return $this->refuse($context, self::REFUSED_INVALID, $errors);
        }

        $stored = '';

        if ($hasProof) {
            $stored = 'prov-' . bin2hex(random_bytes(20)) . '.' . $extension;
            $directory = PartnerDocumentRepository::storageDirectory();

            if ((!is_dir($directory) && !@mkdir($directory, 0750, true))
                || !@copy($proofPath, PartnerDocumentRepository::pathOf($stored))) {
                return $this->refuse($context, self::REFUSED_WRITE);
            }
        }

        $id = $this->makers->create([
            'id_ts_cooperative' => $context->idCooperative(), 'id_offer' => $idOffer,
            'maker_name' => $name, 'maker_locality' => $locality, 'production_type' => $type, 'note' => $note, 'maker_partner_id' => $idMaker,
            'proof_stored_name' => $stored, 'proof_original_name' => $stored === '' ? '' : basename($proofName), 'proof_mime_type' => $stored === '' ? '' : $mime,
            'proof_size_bytes' => $stored === '' ? 0 : $bytes, 'proof_sha256' => $stored === '' ? '' : (string) hash_file('sha256', PartnerDocumentRepository::pathOf($stored)),
            'customer' => $context->idCustomer(), 'client_key' => $clientKey,
        ]);

        if ($id < 1) {
            if ($stored !== '') {
                @unlink(PartnerDocumentRepository::pathOf($stored));
            }

            return $this->refuse($context, self::REFUSED_WRITE);
        }

        $this->audit->recordPartnerAct(SspAuditAction::MAKER_DECLARED, $context, OwnedResource::OFFER_MAKER, $id);

        return ['status' => self::OK, 'id' => $id, 'errors' => []];
    }

    /** @return array<int, array<string, mixed>> */
    public function offersOf(CooperativeContext $context, int $idLang): array
    {
        return $this->allowed($context, CooperativeAction::VIEW)
            ? $this->makers->offersOf($context->idCooperative(), $idLang) : [];
    }

    public function mayDeclare(CooperativeContext $context): bool
    {
        return $this->allowed($context, CooperativeAction::CREATE);
    }

    private function allowed(CooperativeContext $context, string $action): bool
    {
        if (!$context->isGranted()) {
            return false;
        }

        $idPartner = CooperativeAccessPolicy::scopeValue($context);

        if (!PartnerKind::suppliesWhatOthersMake($this->roles->kindOf($idPartner))) {
            return false;
        }

        return !empty($this->capabilities->may($context, OwnedResource::OFFER_MAKER, $action, $idPartner)['allowed']);
    }

    /**
     * @param string[] $errors
     *
     * @return array{status: string, id: int, errors: string[]}
     */
    private function refuse(CooperativeContext $context, string $status, array $errors = []): array
    {
        $this->audit->recordPartnerAct(SspAuditAction::MAKER_REFUSED, $context, OwnedResource::OFFER_MAKER, 0, 'denied', $status);

        return ['status' => $status, 'id' => 0, 'errors' => array_values(array_unique($errors))];
    }
}
