<?php
/**
 * TWIZA Solidarity — reference data seeder.
 *
 * Seeds ONLY Morocco's 12 regions (ADR-028). Provinces, prefectures and cities
 * are entered from the back office: there is no reviewed reference file for them
 * in this project, and hand-typing ~75 provinces and hundreds of cities into a
 * migration would embed unverified data that is then hard to correct.
 *
 * The codes below are the official ISO 3166-2:MA region codes. They are stable
 * identifiers that never depend on a database id, so a region can be re-seeded,
 * renamed or reordered without breaking anything that references it.
 *
 * Idempotent: a region whose code already exists is left completely alone —
 * names an administrator has corrected are never overwritten by a later run.
 *
 * @license Proprietary
 */

namespace Twiza\Solidarity\Infrastructure\Installation;

use Twiza\Solidarity\Infrastructure\Persistence\GeographyRepository;

if (!defined('_PS_VERSION_')) {
    exit;
}

class RegionSeeder
{
    /**
     * Morocco's 12 regions (2015 territorial reform).
     *
     * @return array<int, array{code:string, position:int, fr:string, ar:string, en:string}>
     */
    public static function regions(): array
    {
        return [
            ['code' => 'MA-01', 'position' => 1, 'fr' => 'Tanger-Tétouan-Al Hoceïma', 'ar' => 'طنجة تطوان الحسيمة', 'en' => 'Tanger-Tetouan-Al Hoceima'],
            ['code' => 'MA-02', 'position' => 2, 'fr' => 'L\'Oriental', 'ar' => 'الشرق', 'en' => 'Oriental'],
            ['code' => 'MA-03', 'position' => 3, 'fr' => 'Fès-Meknès', 'ar' => 'فاس مكناس', 'en' => 'Fes-Meknes'],
            ['code' => 'MA-04', 'position' => 4, 'fr' => 'Rabat-Salé-Kénitra', 'ar' => 'الرباط سلا القنيطرة', 'en' => 'Rabat-Sale-Kenitra'],
            ['code' => 'MA-05', 'position' => 5, 'fr' => 'Béni Mellal-Khénifra', 'ar' => 'بني ملال خنيفرة', 'en' => 'Beni Mellal-Khenifra'],
            ['code' => 'MA-06', 'position' => 6, 'fr' => 'Casablanca-Settat', 'ar' => 'الدار البيضاء سطات', 'en' => 'Casablanca-Settat'],
            ['code' => 'MA-07', 'position' => 7, 'fr' => 'Marrakech-Safi', 'ar' => 'مراكش آسفي', 'en' => 'Marrakech-Safi'],
            ['code' => 'MA-08', 'position' => 8, 'fr' => 'Drâa-Tafilalet', 'ar' => 'درعة تافيلالت', 'en' => 'Draa-Tafilalet'],
            ['code' => 'MA-09', 'position' => 9, 'fr' => 'Souss-Massa', 'ar' => 'سوس ماسة', 'en' => 'Souss-Massa'],
            ['code' => 'MA-10', 'position' => 10, 'fr' => 'Guelmim-Oued Noun', 'ar' => 'كلميم واد نون', 'en' => 'Guelmim-Oued Noun'],
            ['code' => 'MA-11', 'position' => 11, 'fr' => 'Laâyoune-Sakia El Hamra', 'ar' => 'العيون الساقية الحمراء', 'en' => 'Laayoune-Sakia El Hamra'],
            ['code' => 'MA-12', 'position' => 12, 'fr' => 'Dakhla-Oued Ed-Dahab', 'ar' => 'الداخلة وادي الذهب', 'en' => 'Dakhla-Oued Ed-Dahab'],
        ];
    }

    public static function expectedCount(): int
    {
        return count(self::regions());
    }

    /**
     * Codes of the seeded reference regions.
     *
     * These are **protected from deletion** (ADR-030). They are the official
     * reference set, every cooperative depends on their stability, and an
     * operator has no legitimate reason to remove one from a back-office screen.
     * A region that is genuinely wrong is corrected by editing its name, not by
     * deleting the row other records point at.
     *
     * @return string[]
     */
    public static function protectedCodes(): array
    {
        return array_map(
            static function (array $region) {
                return $region['code'];
            },
            self::regions()
        );
    }

    public static function isProtectedCode(?string $code): bool
    {
        return $code !== null && in_array($code, self::protectedCodes(), true);
    }

    /** @var GeographyRepository */
    private $repository;

    /** @var string[] */
    private $errors = [];

    public function __construct(?GeographyRepository $repository = null)
    {
        $this->repository = $repository ?: new GeographyRepository();
    }

    /** @return string[] */
    public function getErrors(): array
    {
        return $this->errors;
    }

    /**
     * Seed any missing region.
     *
     * @return array{created:int, skipped:int} how many were created versus already present
     */
    public function seed(): array
    {
        $created = 0;
        $skipped = 0;

        $languages = $this->languageMap();

        foreach (self::regions() as $region) {
            if ($this->repository->regionIdByCode($region['code']) > 0) {
                ++$skipped;
                continue;
            }

            $names = [];
            foreach ($languages as $idLang => $iso) {
                $names[$idLang] = $region[$iso] ?? $region['en'];
            }

            $id = $this->repository->saveRegion(0, $region['code'], true, $region['position'], $names);

            if ($id <= 0) {
                $this->errors[] = sprintf('Region "%s" could not be seeded.', $region['code']);
                continue;
            }

            ++$created;
        }

        return ['created' => $created, 'skipped' => $skipped];
    }

    /**
     * Installed languages mapped to the iso key used in the seed table.
     * Any language we have no translation for falls back to English.
     *
     * @return array<int, string> id_lang => iso key
     */
    private function languageMap(): array
    {
        $map = [];

        foreach (\Language::getLanguages(false) as $language) {
            $iso = strtolower((string) $language['iso_code']);
            $map[(int) $language['id_lang']] = in_array($iso, ['fr', 'ar', 'en'], true) ? $iso : 'en';
        }

        if ($map === []) {
            $map[(int) \Configuration::get('PS_LANG_DEFAULT')] = 'en';
        }

        return $map;
    }
}
