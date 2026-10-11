<?php
/**
 * TWIZA Badges — a partner asks for a badge; an employee decides (owner, 2026-10-11).
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  A REQUEST ASKS. IT NEVER PUBLISHES.                                   │
 * │                                                                        │
 * │  « يختار الشريك الشارة … من لائحة شارات محددة يتم تغذيتها من طرف       │
 * │  الإدارة ». The partner picks a badge the administration marked         │
 * │  requestable and fills its form. Nothing it sends reaches a customer:  │
 * │  approving is an EMPLOYEE's act, and it goes through the doors that    │
 * │  already exist — BadgeAssignmentService to put the badge on the        │
 * │  partner, BadgeAttestationService to verify a claim, with every check  │
 * │  they make (a reference, an end date in the future, the maker rule).   │
 * │  The space still has no route to a verification of its own.            │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * The holder is whatever a provider owns (a partner: `cooperative`). This
 * class never knows what a partner is; twizasolidarity resolves which partner
 * is asking from the session and passes its id.
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Badges\Application;

use Twiza\Badges\Domain\BadgeExpiry;
use Twiza\Badges\Domain\BadgeFieldType;
use Twiza\Badges\Domain\BadgeRequestForm;
use Twiza\Badges\Domain\BadgeRequestStatus;
use Twiza\Badges\Domain\BadgeScope;
use Twiza\Badges\Domain\BadgeSemantics;
use Twiza\Badges\Extension\Providers;
use Twiza\Badges\Infrastructure\BadgeRepository;
use Twiza\Badges\Infrastructure\BadgeRequestRepository;

if (!defined('_PS_VERSION_')) {
    exit;
}

final class BadgeRequestService
{
    public const OK = 'ok';
    public const REFUSED_INVALID = 'invalid';
    public const REFUSED_NOT_REQUESTABLE = 'not_requestable';
    public const REFUSED_PENDING = 'pending';
    public const REFUSED_HELD = 'held';
    public const REFUSED_WRITE = 'write';

    /** @var BadgeRequestRepository */
    private $requests;

    /** @var BadgeRepository */
    private $badges;

    /** @var BadgeAssignmentService */
    private $assignments;

    /** @var BadgeAttestationService */
    private $attestations;

    public function __construct(
        ?BadgeRequestRepository $requests = null,
        ?BadgeRepository $badges = null,
        ?BadgeAssignmentService $assignments = null,
        ?BadgeAttestationService $attestations = null
    ) {
        $this->requests = $requests ?? new BadgeRequestRepository();
        $this->badges = $badges ?? new BadgeRepository();
        $this->assignments = $assignments ?? new BadgeAssignmentService($this->badges);
        $this->attestations = $attestations ?? new BadgeAttestationService($this->badges);
    }

    /** @return array<string, string> English sentences a partner reads; the catalogues translate. */
    public static function refusalLabels(): array
    {
        return [
            self::REFUSED_NOT_REQUESTABLE => 'This badge cannot be asked for.',
            self::REFUSED_PENDING => 'A request for this badge is already waiting for TWIZA.',
            self::REFUSED_HELD => 'You already hold this badge.',
            self::REFUSED_WRITE => 'Your request could not be saved. Please try again.',
        ];
    }

    /**
     * What a partner reads for each reason BadgeRequestForm refuses a box.
     * Kept here, out of the domain: the domain decides by codes, never by
     * words (test 961 reads it for « certif »).
     *
     * @return array<string, string> English sentences; the catalogues translate.
     */
    public static function formRefusalLabels(): array
    {
        return [
            BadgeRequestForm::REFUSED_REFERENCE => 'Give the certificate number or reference.',
            BadgeRequestForm::REFUSED_EXPIRY => 'Give the date the certificate ends.',
            BadgeRequestForm::REFUSED_EXPIRY_DATE => 'The end date is not a date.',
            BadgeRequestForm::REFUSED_EXPIRY_PAST => 'The end date has already passed.',
            BadgeRequestForm::REFUSED_TOO_LONG => 'This is too long.',
            BadgeRequestForm::REFUSED_MISSING => 'This box is required.',
            BadgeRequestForm::REFUSED_NUMBER => 'Write a number.',
            BadgeRequestForm::REFUSED_DATE => 'Write a date.',
            BadgeRequestForm::REFUSED_CHOICE => 'Choose one of the options.',
            BadgeRequestForm::REFUSED_FILE_TYPE => 'Send a PDF, JPG or PNG file.',
            BadgeRequestForm::REFUSED_FILE_SIZE => 'The file is larger than 10 MB.',
        ];
    }

    /* ── what a holder may ask for ────────────────────────────────────── */

    /**
     * The badges this kind of holder may ask for, each with its form.
     *
     * @return array<int, array<string, mixed>> id_ts_badge => badge + fields + needs_certificate
     */
    public function requestableFor(string $entityType, int $idLang): array
    {
        if (Providers::holder($entityType) === null) {
            return [];
        }

        $out = [];

        foreach ($this->requests->requestableBadges($idLang) as $badge) {
            if (BadgeScope::admits((int) $badge['entity_scope'], $entityType)) {
                $badge['needs_certificate'] = BadgeRequestForm::needsEvidence((string) $badge['semantics']);
                $badge['fields'] = [];
                $out[(int) $badge['id_ts_badge']] = $badge;
            }
        }

        foreach ($this->requests->fieldsOf(array_keys($out), $idLang) as $idBadge => $fields) {
            $out[$idBadge]['fields'] = $fields;
        }

        return $out;
    }

    /**
     * Does this holder already hold this badge, so that asking again would
     * mean nothing? A claim whose certificate ends within the warning window,
     * or has ended, may be asked for again: that request is its renewal.
     */
    public function holds(int $idBadge, string $entityType, int $entityId): bool
    {
        $badge = $this->badges->byId($idBadge);
        $assignment = $this->badges->assignmentOf($idBadge, $entityType, $entityId);

        if ($badge === null || $assignment === null) {
            return false;
        }

        if (!BadgeSemantics::requiresAttestation((string) $badge['semantics'])) {
            return true;
        }

        $live = $this->badges->liveAttestationFor((int) $assignment['id_ts_badge_assignment']);

        return $live !== null
            && !BadgeExpiry::needsRenewal(BadgeExpiry::state($live['expires_at'] ?? null, date('Y-m-d H:i:s')));
    }

    /**
     * Send a request.
     *
     * @param array<string, string>                              $common  reference, issuer, expires_on, note
     * @param array<int, string>                                 $values  field id => answer
     * @param array<int, array{tmp: string, name: string}>       $uploads field id => a file PHP received for this request
     *
     * @return array{status: string, id: int, errors: array<int, array{code: string, field: int, box: string}>}
     */
    public function submit(string $entityType, int $entityId, int $idBadge, array $common, array $values, array $uploads, int $customer, int $idLang): array
    {
        $refused = static function (string $status, array $errors = []): array {
            return ['status' => $status, 'id' => 0, 'errors' => $errors];
        };

        $requestable = $entityId > 0 ? $this->requestableFor($entityType, $idLang) : [];

        if (!isset($requestable[$idBadge])) {
            return $refused(self::REFUSED_NOT_REQUESTABLE);
        }

        if ($this->requests->hasPending($idBadge, $entityType, $entityId)) {
            return $refused(self::REFUSED_PENDING);
        }

        if ($this->holds($idBadge, $entityType, $entityId)) {
            return $refused(self::REFUSED_HELD);
        }

        $badge = $requestable[$idBadge];
        $files = [];

        foreach ($badge['fields'] as $field) {
            $id = (int) $field['id_ts_badge_field'];
            $tmp = (string) ($uploads[$id]['tmp'] ?? '');

            if ($field['field_type'] === BadgeFieldType::FILE && $tmp !== '' && is_file($tmp)) {
                $files[$id] = [
                    'name' => (string) $uploads[$id]['name'],
                    'mime' => (string) (new \finfo(FILEINFO_MIME_TYPE))->file($tmp),
                    'bytes' => (int) filesize($tmp),
                    'tmp' => $tmp,
                ];
            }
        }

        $errors = BadgeRequestForm::refuse((string) $badge['semantics'], $common, $badge['fields'], $values, $files, date('Y-m-d'));

        if ($errors !== []) {
            return $refused(self::REFUSED_INVALID, $errors);
        }

        /* The files first: a request whose proof could not be kept is not sent. */
        $stored = [];

        foreach ($files as $id => $file) {
            $name = 'brq-' . bin2hex(random_bytes(20)) . '.' . strtolower((string) pathinfo($file['name'], PATHINFO_EXTENSION));
            $directory = BadgeRequestRepository::storageDirectory();

            if ((!is_dir($directory) && !@mkdir($directory, 0750, true))
                || !@copy($file['tmp'], BadgeRequestRepository::pathOf($name))) {
                $this->forget($stored);

                return $refused(self::REFUSED_WRITE);
            }

            $stored[$id] = $name;
        }

        $idRequest = $this->requests->createRequest([
            'id_ts_badge' => $idBadge,
            'entity_type' => $entityType,
            'entity_id' => $entityId,
            'evidence_reference' => mb_substr(trim((string) ($common['reference'] ?? '')), 0, BadgeRequestForm::REFERENCE_MAX),
            'issuer' => mb_substr(trim((string) ($common['issuer'] ?? '')), 0, BadgeRequestForm::ISSUER_MAX),
            'expires_on' => trim((string) ($common['expires_on'] ?? '')),
            'holder_note' => mb_substr(trim((string) ($common['note'] ?? '')), 0, BadgeRequestForm::NOTE_MAX),
            'submitted_by_customer' => $customer,
        ]);

        if ($idRequest < 1) {
            $this->forget($stored);

            /* Most likely the unique key: another request arrived first. */
            return $refused($this->requests->hasPending($idBadge, $entityType, $entityId) ? self::REFUSED_PENDING : self::REFUSED_WRITE);
        }

        foreach ($badge['fields'] as $field) {
            $id = (int) $field['id_ts_badge_field'];

            if (isset($stored[$id])) {
                $this->requests->addValue($idRequest, $id, [
                    'file_stored_name' => $stored[$id],
                    'file_original_name' => basename($files[$id]['name']),
                    'file_mime_type' => $files[$id]['mime'],
                    'file_size_bytes' => $files[$id]['bytes'],
                    'file_sha256' => (string) hash_file('sha256', BadgeRequestRepository::pathOf($stored[$id])),
                ]);
                continue;
            }

            $answer = BadgeRequestForm::clean((string) $field['field_type'], (string) ($values[$id] ?? ''));

            if ($field['field_type'] !== BadgeFieldType::FILE && $answer !== '') {
                $this->requests->addValue($idRequest, $id, ['value' => $answer]);
            }
        }

        return ['status' => self::OK, 'id' => $idRequest, 'errors' => []];
    }

    /** The holder takes back a request still waiting. Another holder's is « not found ». */
    public function withdraw(string $entityType, int $entityId, int $idRequest): bool
    {
        $request = $this->requests->request($idRequest);

        if ($request === null || (string) $request['entity_type'] !== $entityType || (int) $request['entity_id'] !== $entityId) {
            return false;
        }

        return $this->requests->close($idRequest, BadgeRequestStatus::WITHDRAWN, 0, '');
    }

    /* ── what an employee does with it ────────────────────────────────── */

    /**
     * Grant it: the badge goes on the holder, and a claim is verified (or its
     * verification renewed) with the reference and end date — the request's,
     * or the ones the employee corrected after reading the certificate.
     *
     * @return array{ok: bool, message: string}
     */
    public function approve(int $idRequest, int $employee, string $reference, string $expiresOn, string $note): array
    {
        $request = $this->requests->request($idRequest);

        if ($request === null || (string) $request['status'] !== BadgeRequestStatus::PENDING) {
            return ['ok' => false, 'message' => 'This request has already been decided.'];
        }

        $badge = $this->badges->byId((int) $request['id_ts_badge']);

        if ($badge === null) {
            return ['ok' => false, 'message' => 'That badge no longer exists.'];
        }

        $type = (string) $request['entity_type'];
        $holder = (int) $request['entity_id'];
        $assignment = $this->badges->assignmentOf((int) $badge['id_ts_badge'], $type, $holder);
        $created = false;

        if ($assignment === null) {
            $made = $this->assignments->assign((int) $badge['id_ts_badge'], $type, $holder,
                'BRQ-' . $idRequest, $employee);

            if (empty($made['ok'])) {
                return ['ok' => false, 'message' => (string) $made['message']];
            }

            $idAssignment = (int) $made['id'];
            $created = true;
        } else {
            $idAssignment = (int) $assignment['id_ts_badge_assignment'];
        }

        $idAttestation = null;

        if (BadgeSemantics::requiresAttestation((string) $badge['semantics'])) {
            $reference = trim($reference) !== '' ? trim($reference) : (string) $request['evidence_reference'];
            $expiresOn = trim($expiresOn) !== '' ? trim($expiresOn) : (string) ($request['expires_on'] ?? '');
            $basis = 'BRQ-' . $idRequest
                . ((string) $request['issuer'] !== '' ? ' · ' . (string) $request['issuer'] : '');
            $until = $expiresOn === '' ? null : $expiresOn . ' 23:59:59';

            $verified = $this->attestations->live($idAssignment) !== null
                ? $this->attestations->renew($idAssignment, $basis, $reference, $until, $employee)
                : $this->attestations->approve($idAssignment, $basis, $reference, $until, $employee);

            if (empty($verified['ok'])) {
                /* Nothing half-done: an assignment made for this request
                   and never verified is taken off again. */
                if ($created) {
                    $this->assignments->remove($idAssignment);
                }

                return ['ok' => false, 'message' => (string) $verified['message']];
            }

            $idAttestation = (int) $verified['id'];
        }

        if (!$this->requests->close($idRequest, BadgeRequestStatus::APPROVED, $employee, trim($note), $idAssignment, $idAttestation)) {
            return ['ok' => false, 'message' => 'This request has already been decided.'];
        }

        return ['ok' => true, 'message' => 'Granted. The badge is on the partner now.'];
    }

    /** @return array{ok: bool, message: string} */
    public function refuse(int $idRequest, int $employee, string $reason): array
    {
        if (trim($reason) === '') {
            return ['ok' => false, 'message' => 'Say why the request is refused: the partner reads it.'];
        }

        if (!$this->requests->close($idRequest, BadgeRequestStatus::REFUSED, $employee, trim($reason))) {
            return ['ok' => false, 'message' => 'This request has already been decided.'];
        }

        return ['ok' => true, 'message' => 'Refused. The partner sees the reason in its space.'];
    }

    /* ── reading ──────────────────────────────────────────────────────── */

    /**
     * Requests with their answers, readable: a list's answer as its option,
     * a file as its name.
     *
     * @param string[] $statuses
     *
     * @return array<int, array<string, mixed>>
     */
    public function list(int $idLang, string $entityType = '', int $entityId = 0, array $statuses = [], int $limit = 100): array
    {
        $rows = $this->requests->requests($idLang, $entityType, $entityId, $statuses, $limit);
        $answers = $this->requests->valuesOf(array_column($rows, 'id_ts_badge_request'), $idLang);

        foreach ($rows as &$row) {
            $row['answers'] = [];

            foreach ($answers[(int) $row['id_ts_badge_request']] ?? [] as $answer) {
                $text = (string) $answer['value'];

                if ($answer['field_type'] === BadgeFieldType::CHOICE) {
                    $options = BadgeFieldType::choicesOf((string) ($answer['choices_text'] ?? ''));
                    $text = $options[(int) $text - 1] ?? '#' . $text;
                }

                $row['answers'][] = [
                    'id_field' => (int) $answer['id_ts_badge_field'],
                    'label' => (string) $answer['label'],
                    'type' => (string) $answer['field_type'],
                    'text' => $answer['field_type'] === BadgeFieldType::FILE ? (string) $answer['file_original_name'] : $text,
                    'is_file' => (string) $answer['file_stored_name'] !== '',
                ];
            }

            $row['needs_certificate'] = BadgeRequestForm::needsEvidence((string) $row['semantics']);
        }
        unset($row);

        return $rows;
    }

    /**
     * A file a request carries, for an employee to open.
     *
     * @return array{ok: bool, path: string, name: string, mime: string}
     */
    public function file(int $idRequest, int $idField): array
    {
        $value = $this->requests->value($idRequest, $idField);
        $path = $value === null || (string) $value['file_stored_name'] === ''
            ? '' : BadgeRequestRepository::pathOf((string) $value['file_stored_name']);

        if ($path === '' || !is_file($path)) {
            return ['ok' => false, 'path' => '', 'name' => '', 'mime' => ''];
        }

        return ['ok' => true, 'path' => $path, 'name' => (string) $value['file_original_name'], 'mime' => (string) $value['file_mime_type']];
    }

    /** @param array<int, string> $stored */
    private function forget(array $stored): void
    {
        foreach ($stored as $name) {
            @unlink(BadgeRequestRepository::pathOf($name));
        }
    }
}
