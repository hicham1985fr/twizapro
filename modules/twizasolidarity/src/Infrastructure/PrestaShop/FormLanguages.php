<?php
/**
 * TWIZA Solidarity — the languages a FORM offers, and what a save does about
 * the ones it does not.
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  THE OWNER, 2026-10-02: « قم بحذف خانات الإنجليزية من كل واجهات       │
 * │  الموديل ». English is installed and switched off on this shop, and    │
 * │  every screen that looped over `Language::getLanguages(false)` drew an  │
 * │  « EN » box nobody fills and no visitor can read.                      │
 * │                                                                        │
 * │  A FORM OFFERS THE ACTIVE LANGUAGES. Nothing else here draws a field.   │
 * │                                                                        │
 * │  AND A HIDDEN LANGUAGE IS NEVER WRITTEN BY OMISSION:                    │
 * │   - an UPDATE touches only the languages that were posted — the         │
 * │     repositories delete and rewrite those rows and leave the others;    │
 * │   - a NEW record still gets a row for every installed language, the     │
 * │     hidden ones carrying the default language's value, because          │
 * │     PrestaShop's objects and the seeded tables expect one per language. │
 * │                                                                        │
 * │  Installers, seeders and TabInstaller are not forms: they keep writing  │
 * │  every installed language from their own dictionaries.                  │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Solidarity\Infrastructure\PrestaShop;

final class FormLanguages
{
    /**
     * The languages a form draws an input for: the ACTIVE ones, in
     * PrestaShop's own order and shape (`id_lang`, `iso_code`, `name`, …).
     *
     * @return array<int, array<string, mixed>>
     */
    public static function active(): array
    {
        return \Language::getLanguages(true);
    }

    /** @return int[] */
    public static function activeIds(): array
    {
        return array_map(static function (array $language): int {
            return (int) $language['id_lang'];
        }, self::active());
    }

    /**
     * The active languages shaped for the module's templates, with the
     * default one flagged (its name is the required one).
     *
     * @return array<int, array{id_lang: int, iso_code: string, name: string, is_default: bool}>
     */
    public static function forTemplate(int $defaultLangId): array
    {
        $out = [];

        foreach (self::active() as $language) {
            $out[] = [
                'id_lang' => (int) $language['id_lang'],
                'iso_code' => (string) $language['iso_code'],
                'name' => (string) $language['name'],
                'is_default' => (int) $language['id_lang'] === $defaultLangId,
            ];
        }

        return $out;
    }

    /**
     * For a NEW record only: every installed language the form did not post
     * receives the default language's value.
     *
     * Never call it on an update — there, an un-posted language must keep
     * what it already holds, which is the repository's job.
     *
     * @param array<int, mixed> $valuesByLang id_lang => value (string or row)
     *
     * @return array<int, mixed>
     */
    public static function completeNewRecord(array $valuesByLang, int $defaultLangId): array
    {
        $installed = array_map(static function (array $language): int {
            return (int) $language['id_lang'];
        }, \Language::getLanguages(false));

        return self::fillMissing($valuesByLang, $defaultLangId, $installed);
    }

    /**
     * The rule itself, free of PrestaShop so it can be tested: a language
     * absent from the posted values takes the default language's value. A
     * language that WAS posted, even blank, is left exactly as posted.
     *
     * @param array<int, mixed> $valuesByLang
     * @param int[]             $installedIds
     *
     * @return array<int, mixed>
     */
    public static function fillMissing(array $valuesByLang, int $defaultLangId, array $installedIds): array
    {
        if (!array_key_exists($defaultLangId, $valuesByLang)) {
            return $valuesByLang;
        }

        foreach ($installedIds as $idLang) {
            $idLang = (int) $idLang;

            if ($idLang > 0 && !array_key_exists($idLang, $valuesByLang)) {
                $valuesByLang[$idLang] = $valuesByLang[$defaultLangId];
            }
        }

        return $valuesByLang;
    }

    /**
     * The SQL condition that scopes a translation rewrite to the languages
     * given: `id_lang IN (2,3)`. Empty when none were given — the caller
     * then deletes nothing.
     *
     * @param array<int, mixed> $valuesByLang
     */
    public static function scopeCondition(array $valuesByLang): string
    {
        $ids = [];

        foreach (array_keys($valuesByLang) as $idLang) {
            if ((int) $idLang > 0) {
                $ids[] = (int) $idLang;
            }
        }

        return $ids === [] ? '' : '`id_lang` IN (' . implode(',', array_unique($ids)) . ')';
    }
}
