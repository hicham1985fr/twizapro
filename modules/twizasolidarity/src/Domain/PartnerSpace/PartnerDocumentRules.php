<?php
/**
 * TWIZA Solidarity — what a partner document may be, and who may read it
 * (ADR-301).
 *
 * AUDIENCE
 *   all       every partner — the charter, the general procedures
 *   kind      one role — the référenceur's criteria, the exploitant's standards
 *   partner   ONE partner — its signed contract. Owner-only, as
 *             OwnedResource::COOPERATIVE_DOCUMENT has said since SSP-1.
 *
 * FILES are the kinds a partner can open on a phone, no executable, no HTML:
 * a file the browser would render is a file that could run in TWIZA's origin.
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Solidarity\Domain\PartnerSpace;

final class PartnerDocumentRules
{
    public const AUDIENCE_ALL = 'all';
    public const AUDIENCE_KIND = 'kind';
    public const AUDIENCE_PARTNER = 'partner';

    public const MAX_BYTES = 10485760;

    /** Extension → the MIME type finfo must also report. */
    public const TYPES = [
        'pdf' => ['application/pdf'],
        'jpg' => ['image/jpeg'],
        'jpeg' => ['image/jpeg'],
        'png' => ['image/png'],
        'docx' => ['application/vnd.openxmlformats-officedocument.wordprocessingml.document', 'application/zip'],
        'xlsx' => ['application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', 'application/zip'],
    ];

    public const REFUSED_TYPE = 'file_type';
    public const REFUSED_SIZE = 'file_size';
    public const REFUSED_TITLE = 'title_length';
    public const REFUSED_AUDIENCE = 'audience';

    /** @return string[] */
    public static function audiences(): array
    {
        return [self::AUDIENCE_ALL, self::AUDIENCE_KIND, self::AUDIENCE_PARTNER];
    }

    /** @return string[] */
    public static function categories(): array
    {
        return array_keys(self::categoryLabels());
    }

    /** @return array<string, string> */
    public static function categoryLabels(): array
    {
        return [
            'charter' => 'Charter and commitments',
            'contract' => 'Contract',
            'criteria' => 'Criteria',
            'procedure' => 'Procedure',
            'training' => 'Training',
            'other' => 'Other document',
        ];
    }

    /** '' when the file may be published, otherwise why not. */
    public static function refuseFile(string $originalName, string $detectedMime, int $bytes): string
    {
        $extension = strtolower((string) pathinfo($originalName, PATHINFO_EXTENSION));

        if (!isset(self::TYPES[$extension]) || !in_array($detectedMime, self::TYPES[$extension], true)) {
            return self::REFUSED_TYPE;
        }

        return $bytes < 1 || $bytes > self::MAX_BYTES ? self::REFUSED_SIZE : '';
    }

    /**
     * May a member of this partner, of this role, in this membership role,
     * read this document? The document row decides; nothing from a request.
     *
     * @param array<string, mixed> $document
     */
    public static function mayRead(array $document, int $idPartner, string $partnerKind, bool $isOwner): bool
    {
        if ((int) ($document['active'] ?? 0) !== 1) {
            return false;
        }

        switch ((string) $document['audience']) {
            case self::AUDIENCE_ALL:
                return true;
            case self::AUDIENCE_KIND:
                return (string) $document['audience_kind'] === $partnerKind;
            case self::AUDIENCE_PARTNER:
                return (int) $document['id_ts_cooperative'] === $idPartner && $isOwner;
            default:
                return false;
        }
    }
}
