<?php
/**
 * TWIZA Badges — creating and changing the badges themselves.
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  TWO EDITS ARE REFUSED HERE THAT LOOK LIKE ORDINARY EDITS.             │
 * │                                                                        │
 * │  1. TURNING A CLAIM INTO A DESCRIPTION, while things carry it.         │
 * │     Every assignment waiting for verification would publish at once,   │
 * │     unverified, from a dropdown — the exact outcome the attestation    │
 * │     path exists to prevent. The other direction is allowed: it only    │
 * │     ever hides things.                                                 │
 * │                                                                        │
 * │  2. NARROWING A SCOPE that assignments rely on. Taking the category    │
 * │     bit off a badge sitting on eleven categories leaves eleven rows    │
 * │     nothing admits: invisible, undeletable from any screen that        │
 * │     filters by scope, and still in the table.                          │
 * │                                                                        │
 * │  Both are refused with the count, so the employee knows what to undo.  │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * AND DELETION IS NOT THE WAY TO STOP A BADGE. `active = 0` hides it
 * everywhere at once and keeps the record of what was once said; deleting is
 * allowed only while nothing carries it, which is to say while it is still a
 * mistake rather than a history.
 *
 * NOTHING HERE SENDS ANYTHING. A badge is a word on a page.
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Badges\Application;

use Twiza\Badges\Domain\BadgeCode;
use Twiza\Badges\Domain\BadgeEntityType;
use Twiza\Badges\Domain\BadgeIcon;
use Twiza\Badges\Domain\BadgeScope;
use Twiza\Badges\Domain\BadgeSemantics;
use Twiza\Badges\Domain\BadgeTone;
use Twiza\Badges\Infrastructure\BadgeRepository;

final class BadgeCatalogueService
{
    /** The institution's short name on a medal: « ONSSA », not a sentence. */
    public const INSTITUTION_MAX = 24;

    /** @var BadgeRepository */
    private $repository;

    public function __construct(?BadgeRepository $repository = null)
    {
        $this->repository = $repository ?: new BadgeRepository();
    }

    /** @return array<int, array<string, mixed>> */
    public function catalogue(int $idLang): array
    {
        return $this->repository->catalogue($idLang);
    }

    /** @return array<string, mixed>|null */
    public function byId(int $id): ?array
    {
        return $this->repository->byId($id);
    }

    /** @return array<int, array<string, string>> */
    public function translationsFor(int $id): array
    {
        return $this->repository->translationsFor($id);
    }

    /**
     * Why this badge cannot be stored — or '' when it can.
     *
     * @param array<string, mixed> $input
     */
    public function refuse(array $input, int $existingId = 0): string
    {
        $code = BadgeCode::normalise((string) ($input['code'] ?? ''));
        $why = BadgeCode::refusalFor($code);

        if ($why !== '') {
            return $why;
        }

        $clash = $this->repository->byCode($code);

        if ($clash !== null && (int) $clash['id_ts_badge'] !== $existingId) {
            return 'Another badge already uses that code.';
        }

        $why = BadgeScope::refusalFor((int) ($input['entity_scope'] ?? 0));

        if ($why !== '') {
            return $why;
        }

        /* ADR-327 §4 — the gate compares the PRODUCT's badge with the
           PARTNER's: a badge only one of them can carry gates nothing. */
        if (!empty($input['gates_suppliers'])
            && !(BadgeScope::admits((int) ($input['entity_scope'] ?? 0), BadgeEntityType::PRODUCT)
                && BadgeScope::admits((int) ($input['entity_scope'] ?? 0), BadgeEntityType::COOPERATIVE))) {
            return 'A badge that limits who may supply must be one both a product and a partner can carry.';
        }

        /* ADR-327 §4 — a preference is a PARTNER's badge weighing in the
           allocator: a badge no partner can carry prefers nobody. */
        if (!empty($input['allocation_preference'])
            && !BadgeScope::admits((int) ($input['entity_scope'] ?? 0), BadgeEntityType::COOPERATIVE)) {
            return 'A badge that tips the allocation must be one a partner can carry.';
        }

        /* 2026-10-11 — a partner asks for a badge it would CARRY: one no
           partner can carry is one nobody can ask for. */
        if (!empty($input['requestable'])
            && !BadgeScope::admits((int) ($input['entity_scope'] ?? 0), BadgeEntityType::COOPERATIVE)) {
            return 'A badge a partner may ask for must be one a partner can carry.';
        }

        if ((int) ($input['preference_category'] ?? 0) > 0
            && !\Validate::isLoadedObject(new \Category((int) $input['preference_category']))) {
            return 'That category does not exist.';
        }

        if (!BadgeSemantics::isValid((string) ($input['semantics'] ?? ''))) {
            return 'A badge either describes something or claims something.';
        }

        /* 2026-10-12 — issued by an institution: a medal on the product's
           photo. An institution's word is never shown unverified, so only a
           claim may be one; it hangs on a product, so a product must be able
           to carry it; and the medal carries the institution's short name,
           so every language that names the badge names the institution. */
        if (!empty($input['institutional'])) {
            if ((string) ($input['semantics'] ?? '') !== BadgeSemantics::CLAIM) {
                return 'Only a claim can be issued by an institution: its word is never shown before TWIZA has verified it.';
            }

            if (!BadgeScope::admits((int) ($input['entity_scope'] ?? 0), BadgeEntityType::PRODUCT)) {
                return 'A badge issued by an institution hangs on a product\'s photo, so a product must be able to carry it.';
            }

            foreach ((array) ($input['translations'] ?? []) as $words) {
                if (trim((string) ($words['name'] ?? '')) !== '' && trim((string) ($words['institution'] ?? '')) === '') {
                    return 'Give the institution\'s short name in every language that names the badge.';
                }
            }
        }

        foreach ((array) ($input['translations'] ?? []) as $words) {
            if (mb_strlen(trim((string) ($words['institution'] ?? ''))) > self::INSTITUTION_MAX) {
                return 'An institution\'s short name is 24 characters at most.';
            }
        }

        if (!BadgeTone::isValid((string) ($input['display_tone'] ?? ''))) {
            return 'That tone is not one the theme knows how to draw.';
        }

        /* The icon is a KEY from a closed list, and the empty one is in it.
           Stored free text would either print as itself or have to be turned
           into markup, and turning a catalogue field into markup is how a
           catalogue becomes an injection point. */
        if (!BadgeIcon::isValid((string) ($input['display_icon'] ?? ''))) {
            return 'That icon is not one the theme knows how to draw.';
        }

        /* A badge with no name in any language is a pill with nothing in it.
           One language is enough to create it; the rest is translation work
           the admin screen shows as outstanding. */
        $named = false;

        foreach ((array) ($input['translations'] ?? []) as $values) {
            if (trim((string) ($values['name'] ?? '')) !== '') {
                $named = true;

                break;
            }
        }

        if (!$named) {
            return 'A badge needs a name in at least one language.';
        }

        return $existingId > 0 ? $this->refuseChange($existingId, $input) : '';
    }

    /**
     * The two changes that are safe on an empty badge and dangerous on a
     * used one.
     *
     * @param array<string, mixed> $input
     */
    private function refuseChange(int $id, array $input): string
    {
        $current = $this->repository->byId($id);

        if ($current === null) {
            return 'That badge no longer exists.';
        }

        $carried = $this->repository->countAssignments($id);

        if ($carried < 1) {
            return '';
        }

        $was = (string) $current['semantics'];
        $now = (string) ($input['semantics'] ?? '');

        if (BadgeSemantics::requiresAttestation($was)
            && !BadgeSemantics::requiresAttestation($now)) {
            return 'Things already carry this claim. Making it a description would publish'
                . ' every one of them without verification. Take them off first if that is'
                . ' really the intent.';
        }

        $scope = (int) ($input['entity_scope'] ?? 0);

        foreach ($this->repository->assignedEntityTypes($id) as $type) {
            if (!BadgeScope::admits($scope, $type)) {
                return 'This badge is already on something of a kind you are removing,'
                    . ' so it cannot stop applying to it.';
            }
        }

        return '';
    }

    /**
     * @param array<string, mixed> $input
     *
     * @return array{ok: bool, message: string, id?: int}
     */
    public function create(array $input, int $employee): array
    {
        $why = $this->refuse($input);

        if ($why !== '') {
            return ['ok' => false, 'message' => $why];
        }

        $id = $this->repository->create([
            'code' => BadgeCode::normalise((string) $input['code']),
            'entity_scope' => (int) $input['entity_scope'],
            'semantics' => (string) $input['semantics'],
            'display_tone' => (string) $input['display_tone'],
            'display_icon' => (string) ($input['display_icon'] ?? ''),
            'position' => (int) ($input['position'] ?? 0),
            'active' => array_key_exists('active', $input) ? !empty($input['active']) : true,
            'gates_suppliers' => !empty($input['gates_suppliers']),
            'allocation_preference' => !empty($input['allocation_preference']),
            'preference_category' => (int) ($input['preference_category'] ?? 0),
            /* 2026-10-11 — a partner may ask for it from its space. */
            'requestable' => !empty($input['requestable']),
            /* 2026-10-12 — a medal on the product's photo, once verified. */
            'institutional' => !empty($input['institutional']),
        ], $employee);

        if ($id < 1) {
            return ['ok' => false, 'message' => 'The badge could not be written.'];
        }

        /* Anything read before this write is now a lie. */
        BadgeDisplayService::forget();

        $this->repository->saveTranslations($id, (array) ($input['translations'] ?? []));

        return ['ok' => true, 'message' => 'Badge created.', 'id' => $id];
    }

    /**
     * @param array<string, mixed> $input
     *
     * @return array{ok: bool, message: string, id?: int}
     */
    public function update(int $id, array $input, int $employee): array
    {
        if ($id < 1 || $this->repository->byId($id) === null) {
            return ['ok' => false, 'message' => 'That badge no longer exists.'];
        }

        $why = $this->refuse($input, $id);

        if ($why !== '') {
            return ['ok' => false, 'message' => $why];
        }

        $this->repository->update($id, [
            'code' => BadgeCode::normalise((string) $input['code']),
            'entity_scope' => (int) $input['entity_scope'],
            'semantics' => (string) $input['semantics'],
            'display_tone' => (string) $input['display_tone'],
            'display_icon' => (string) ($input['display_icon'] ?? ''),
            'position' => (int) ($input['position'] ?? 0),
            'active' => !empty($input['active']),
            'gates_suppliers' => !empty($input['gates_suppliers']),
            'allocation_preference' => !empty($input['allocation_preference']),
            'preference_category' => (int) ($input['preference_category'] ?? 0),
            /* 2026-10-11 — a partner may ask for it from its space. */
            'requestable' => !empty($input['requestable']),
            /* 2026-10-12 — a medal on the product's photo, once verified. */
            'institutional' => !empty($input['institutional']),
        ], $employee);

        /* Anything read before this write is now a lie. */
        BadgeDisplayService::forget();

        $this->repository->saveTranslations($id, (array) ($input['translations'] ?? []));

        return ['ok' => true, 'message' => 'Badge saved.', 'id' => $id];
    }

    /** @return array{ok: bool, message: string} */
    public function setActive(int $id, bool $active, int $employee): array
    {
        if ($id < 1 || $this->repository->byId($id) === null) {
            return ['ok' => false, 'message' => 'That badge no longer exists.'];
        }

        /* Anything read before this write is now a lie. */
        BadgeDisplayService::forget();

        $this->repository->update($id, ['active' => $active], $employee);

        return [
            'ok' => true,
            'message' => $active ? 'Badge switched on.' : 'Badge switched off everywhere.',
        ];
    }

    /** @return array{ok: bool, message: string} */
    public function delete(int $id): array
    {
        if ($id < 1 || $this->repository->byId($id) === null) {
            return ['ok' => false, 'message' => 'That badge no longer exists.'];
        }

        $carried = $this->repository->countAssignments($id);

        if ($carried > 0) {
            return [
                'ok' => false,
                'message' => 'Something carries this badge. Switch it off to hide it;'
                    . ' deleting it would erase what was said.',
            ];
        }

        /* Anything read before this write is now a lie. */
        BadgeDisplayService::forget();

        if (!$this->repository->delete($id)) {
            return ['ok' => false, 'message' => 'The badge could not be removed.'];
        }

        return ['ok' => true, 'message' => 'Badge removed.'];
    }
}
