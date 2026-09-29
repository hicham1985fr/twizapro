<?php
/**
 * TWIZA Solidarity — documents TWIZA publishes, and the only way a partner
 * gets one (ADR-301).
 *
 * TWIZA SIDE: an employee publishes a file for everyone, one role, or one
 * partner; it is checked (extension AND the type the file really is, size),
 * stored under a random name in a directory the web server refuses, and
 * fingerprinted. Withdrawn, never deleted.
 *
 * PARTNER SIDE: a list of what this person may read, and a download that asks
 * the same question again — the document row, the partner from the resolved
 * context, the role, whether the person is an owner. A partner's own contract
 * is its owners' to read (OwnedResource::COOPERATIVE_DOCUMENT, SSP-1). Every
 * download is recorded.
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Solidarity\Application\PartnerSpace;

use Twiza\Solidarity\Application\Access\SspAuditService;
use Twiza\Solidarity\Domain\Access\CooperativeAccessPolicy;
use Twiza\Solidarity\Domain\Access\CooperativeContext;
use Twiza\Solidarity\Domain\Access\OwnedResource;
use Twiza\Solidarity\Domain\Access\SspAuditAction;
use Twiza\Solidarity\Domain\Cooperative\PartnerKind;
use Twiza\Solidarity\Domain\Messaging\MessageRules;
use Twiza\Solidarity\Domain\PartnerSpace\PartnerDocumentRules;
use Twiza\Solidarity\Infrastructure\Persistence\PartnerDocumentRepository;
use Twiza\Solidarity\Infrastructure\Persistence\PartnerRoleRepository;

final class PartnerDocumentService
{
    public const REFUSED_NOT_FOUND = 'not_found';
    public const REFUSED_STORE = 'store_failed';

    /** @var PartnerDocumentRepository */
    private $documents;

    /** @var PartnerRoleRepository */
    private $roles;

    /** @var SspAuditService */
    private $audit;

    public function __construct(
        ?PartnerDocumentRepository $documents = null,
        ?PartnerRoleRepository $roles = null,
        ?SspAuditService $audit = null
    ) {
        $this->documents = $documents ?: new PartnerDocumentRepository();
        $this->roles = $roles ?: new PartnerRoleRepository();
        $this->audit = $audit ?: new SspAuditService();
    }

    /* ═══════════════════════ TWIZA's side ═══════════════════════ */

    /**
     * @param array<string, mixed> $meta title, description, category, audience, audience_kind, id_ts_cooperative
     *
     * @return array{ok: bool, reason: string, id: int}
     */
    public function publish(int $idEmployee, array $meta, string $uploadedPath, string $originalName): array
    {
        $title = MessageRules::clean((string) ($meta['title'] ?? ''), true);
        $length = mb_strlen($title);

        if ($idEmployee < 1 || $length < 3 || $length > 160) {
            return ['ok' => false, 'reason' => PartnerDocumentRules::REFUSED_TITLE, 'id' => 0];
        }

        $audience = (string) ($meta['audience'] ?? '');
        $kind = (string) ($meta['audience_kind'] ?? '');
        $idPartner = (int) ($meta['id_ts_cooperative'] ?? 0);

        if (!in_array($audience, PartnerDocumentRules::audiences(), true)
            || ($audience === PartnerDocumentRules::AUDIENCE_KIND && !PartnerKind::isValid($kind))
            || ($audience === PartnerDocumentRules::AUDIENCE_PARTNER && $this->roles->kindOf($idPartner) === '')) {
            return ['ok' => false, 'reason' => PartnerDocumentRules::REFUSED_AUDIENCE, 'id' => 0];
        }

        if (!is_file($uploadedPath)) {
            return ['ok' => false, 'reason' => PartnerDocumentRules::REFUSED_TYPE, 'id' => 0];
        }

        $mime = (string) (new \finfo(FILEINFO_MIME_TYPE))->file($uploadedPath);
        $bytes = (int) filesize($uploadedPath);
        $refused = PartnerDocumentRules::refuseFile($originalName, $mime, $bytes);

        if ($refused !== '') {
            return ['ok' => false, 'reason' => $refused, 'id' => 0];
        }

        $category = (string) ($meta['category'] ?? 'other');
        $category = in_array($category, PartnerDocumentRules::categories(), true) ? $category : 'other';
        $extension = strtolower((string) pathinfo($originalName, PATHINFO_EXTENSION));
        $stored = bin2hex(random_bytes(20)) . '.' . $extension;
        $directory = PartnerDocumentRepository::storageDirectory();

        if ((!is_dir($directory) && !@mkdir($directory, 0750, true))
            || !@copy($uploadedPath, PartnerDocumentRepository::pathOf($stored))) {
            return ['ok' => false, 'reason' => self::REFUSED_STORE, 'id' => 0];
        }

        $id = $this->documents->create([
            'title' => $title,
            'description' => MessageRules::clean((string) ($meta['description'] ?? '')),
            'category' => $category,
            'audience' => $audience,
            'audience_kind' => $audience === PartnerDocumentRules::AUDIENCE_KIND ? $kind : '',
            'id_ts_cooperative' => $audience === PartnerDocumentRules::AUDIENCE_PARTNER ? $idPartner : 0,
            'stored_name' => $stored,
            'original_name' => basename($originalName),
            'mime_type' => $mime,
            'size_bytes' => $bytes,
            'content_sha256' => hash_file('sha256', PartnerDocumentRepository::pathOf($stored)),
            'published_by_employee' => $idEmployee,
        ]);

        if ($id < 1) {
            @unlink(PartnerDocumentRepository::pathOf($stored));

            return ['ok' => false, 'reason' => self::REFUSED_STORE, 'id' => 0];
        }

        $this->audit->recordEmployeeAct(SspAuditAction::DOCUMENT_PUBLISHED,
            $audience === PartnerDocumentRules::AUDIENCE_PARTNER ? $idPartner : 0,
            OwnedResource::COOPERATIVE_DOCUMENT, $id, $idEmployee, $audience);

        return ['ok' => true, 'reason' => '', 'id' => $id];
    }

    /** Withdrawn (or back again); the file and the row stay. */
    public function setActive(int $idEmployee, int $id, bool $active): bool
    {
        $document = $this->documents->find($id);

        if ($idEmployee < 1 || $document === null || !$this->documents->setActive($id, $active)) {
            return false;
        }

        if (!$active) {
            $this->audit->recordEmployeeAct(SspAuditAction::DOCUMENT_WITHDRAWN,
                (int) ($document['id_ts_cooperative'] ?? 0), OwnedResource::COOPERATIVE_DOCUMENT, $id, $idEmployee);
        }

        return true;
    }

    /* ═══════════════════════ The partner's side ═══════════════════════ */

    /** @return array<int, array<string, mixed>> what THIS person may read */
    public function forPartner(CooperativeContext $context): array
    {
        $id = CooperativeAccessPolicy::scopeValue($context);

        if ($id < 1) {
            return [];
        }

        $kind = $this->roles->kindOf($id);
        $out = [];

        foreach ($this->documents->candidatesFor($id, $kind) as $document) {
            if (PartnerDocumentRules::mayRead($document, $id, $kind, $context->isOwner())) {
                $out[] = [
                    'id' => (int) $document['id_ts_partner_document'],
                    'code' => (string) $document['code'],
                    'title' => (string) $document['title'],
                    'description' => (string) ($document['description'] ?? ''),
                    'category' => (string) $document['category'],
                    'is_yours' => $document['audience'] === PartnerDocumentRules::AUDIENCE_PARTNER,
                    'original_name' => (string) $document['original_name'],
                    'size_kb' => (int) ceil((int) $document['size_bytes'] / 1024),
                    'published_at' => (string) $document['created_at'],
                ];
            }
        }

        return $out;
    }

    /**
     * The file this person may read, or nothing — and a document of another
     * partner reads exactly like one that does not exist.
     *
     * @return array{ok: bool, path: string, name: string, mime: string}
     */
    public function download(CooperativeContext $context, int $idDocument): array
    {
        $none = ['ok' => false, 'path' => '', 'name' => '', 'mime' => ''];
        $id = CooperativeAccessPolicy::scopeValue($context);
        $document = $id > 0 ? $this->documents->find($idDocument) : null;

        if ($document === null
            || !PartnerDocumentRules::mayRead($document, $id, $this->roles->kindOf($id), $context->isOwner())) {
            $this->audit->recordPartnerAct(SspAuditAction::DOCUMENT_DOWNLOADED, $context,
                OwnedResource::COOPERATIVE_DOCUMENT, 0, 'denied', self::REFUSED_NOT_FOUND);

            return $none;
        }

        $path = PartnerDocumentRepository::pathOf((string) $document['stored_name']);

        if (!is_file($path)) {
            return $none;
        }

        $this->audit->recordPartnerAct(SspAuditAction::DOCUMENT_DOWNLOADED, $context,
            OwnedResource::COOPERATIVE_DOCUMENT, (int) $document['id_ts_partner_document']);

        return ['ok' => true, 'path' => $path, 'name' => (string) $document['original_name'],
            'mime' => (string) $document['mime_type']];
    }
}
