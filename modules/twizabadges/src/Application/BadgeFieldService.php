<?php
/**
 * TWIZA Badges — the boxes the administration defines for a badge's request form.
 *
 * « كل شارة لها خانات يجب ملؤها تختلف الخانات من شارة إلى أخرى » (owner,
 * 2026-10-11). Each box has a kind (BadgeFieldType), a question in each
 * language, an optional help line, whether it is required, and — for a list —
 * its options, one per line, in the same order in every language.
 *
 * A box partners have already answered is switched off rather than deleted,
 * and its kind cannot change: the answers stay readable with their question.
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Badges\Application;

use Twiza\Badges\Domain\BadgeFieldType;
use Twiza\Badges\Infrastructure\BadgeRepository;
use Twiza\Badges\Infrastructure\BadgeRequestRepository;

if (!defined('_PS_VERSION_')) {
    exit;
}

final class BadgeFieldService
{
    /** @var BadgeRequestRepository */
    private $requests;

    /** @var BadgeRepository */
    private $badges;

    public function __construct(?BadgeRequestRepository $requests = null, ?BadgeRepository $badges = null)
    {
        $this->requests = $requests ?? new BadgeRequestRepository();
        $this->badges = $badges ?? new BadgeRepository();
    }

    /**
     * Why this box cannot be saved, or ''.
     *
     * @param array<string, mixed>              $input        field_type, required, position
     * @param array<int, array<string, string>> $translations id_lang => label, help, choices
     */
    public function refuse(int $idField, int $idBadge, array $input, array $translations): string
    {
        if ($this->badges->byId($idBadge) === null) {
            return 'That badge no longer exists.';
        }

        $type = (string) ($input['field_type'] ?? '');

        if (!BadgeFieldType::isValid($type)) {
            return 'Choose what kind of box this is.';
        }

        if ($idField > 0) {
            $field = $this->requests->field($idField);

            if ($field === null || (int) $field['id_ts_badge'] !== $idBadge) {
                return 'That box no longer exists.';
            }

            if ((string) $field['field_type'] !== $type && $this->requests->fieldHasAnswers($idField)) {
                return 'Partners have already answered this box, so its kind cannot change. Add a new box instead.';
            }
        }

        $named = false;
        $counts = [];

        foreach ($translations as $words) {
            if (trim((string) ($words['label'] ?? '')) !== '') {
                $named = true;
            }

            $options = BadgeFieldType::choicesOf((string) ($words['choices'] ?? ''));

            if ($options !== []) {
                $counts[] = count($options);
            }
        }

        if (!$named) {
            return 'A box needs its question in at least one language.';
        }

        if ($type === BadgeFieldType::CHOICE) {
            if ($counts === [] || min($counts) < 2) {
                return 'A list needs at least two options, one per line.';
            }

            /* A partner's answer is the option's NUMBER: the lists must line up. */
            if (count(array_unique($counts)) > 1) {
                return 'Give the list the same number of options in every language, in the same order.';
            }
        }

        return '';
    }

    /**
     * @param array<string, mixed>              $input
     * @param array<int, array<string, string>> $translations
     *
     * @return array{ok: bool, message: string, id?: int}
     */
    public function save(int $idField, int $idBadge, array $input, array $translations): array
    {
        $why = $this->refuse($idField, $idBadge, $input, $translations);

        if ($why !== '') {
            return ['ok' => false, 'message' => $why];
        }

        if ((string) $input['field_type'] !== BadgeFieldType::CHOICE) {
            foreach ($translations as $idLang => $words) {
                $translations[$idLang]['choices'] = '';
            }
        }

        $id = $this->requests->saveField($idField, $idBadge, $input, $translations);

        return $id > 0
            ? ['ok' => true, 'id' => $id, 'message' => 'Box saved.']
            : ['ok' => false, 'message' => 'The box could not be written.'];
    }

    /** @return array{ok: bool, message: string} */
    public function remove(int $idField): array
    {
        if ($this->requests->field($idField) === null) {
            return ['ok' => false, 'message' => 'That box no longer exists.'];
        }

        if ($this->requests->fieldHasAnswers($idField)) {
            return $this->requests->deactivateField($idField)
                ? ['ok' => true, 'message' => 'Partners had answered this box: it is removed from the form and their answers are kept.']
                : ['ok' => false, 'message' => 'The box could not be removed.'];
        }

        return $this->requests->deleteField($idField)
            ? ['ok' => true, 'message' => 'Box removed.']
            : ['ok' => false, 'message' => 'The box could not be removed.'];
    }

    /**
     * A badge's boxes for the admin form: each with its words in every language.
     *
     * @return array<int, array<string, mixed>>
     */
    public function boxesOf(int $idBadge, int $idLang): array
    {
        $boxes = $this->requests->fieldsOf([$idBadge], $idLang)[$idBadge] ?? [];

        foreach ($boxes as &$box) {
            $box['translations'] = $this->requests->fieldTranslations((int) $box['id_ts_badge_field']);
        }
        unset($box);

        return $boxes;
    }
}
