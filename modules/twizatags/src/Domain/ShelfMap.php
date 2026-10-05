<?php
/**
 * TWIZA Tags — the shelves of each commercial family, and the Type that
 * ranges a product onto each one. THE ONLY COPY.
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  LA RÉPARTITION EST LUE, PAS INVENTÉE.                                  │
 * │                                                                        │
 * │  A shelf is a child of a family (a direct child of « Familles          │
 * │  commerciales »). A product goes on it because of the `Type` feature   │
 * │  (id 7) a person entered — never its name, never its photo. The values │
 * │  are written AS THEY ARE ENTERED, in French (id_lang 2), with no       │
 * │  normalisation: a value that changes in the database must stop being   │
 * │  recognised rather than be guessed at.                                 │
 * │                                                                        │
 * │  Three readers, one map: bin/catalog/split-family.php and              │
 * │  split-tapis-textile.php (which created the shelves and filled them),  │
 * │  and ShelfSync (which keeps them in step with tag inheritance,         │
 * │  ADR-326). A second copy anywhere is how the two would drift apart.    │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * WHY A CLASS AND NOT A TABLE. The map changes when the owner approves a new
 * shelf, and every such change is a decision with a reason (« Poudre » is not
 * a cream, a « Coffret » belongs to several shelves so to none). Here each
 * entry carries its reason in a comment and its history in git; the scripts
 * that create the categories must read it before the database has the
 * shelf; and the tests read it with no database at all. A table would need a
 * migration, a screen nobody asked for, and would hide the reasons.
 *
 * A SHELF IS NAMED BY ITS ID, AND BY ITS SLUG. The id (`id_category`) is what
 * the engine acts on; the slug is the `link_rewrite` the scripts create and
 * find it by, and the key of its icon in the theme's strip. Never the
 * translated name. An id of 0 is a shelf the scripts have not created yet:
 * the engine ignores it until the id is written here.
 *
 * DELIBERATELY ABSENT
 *   · « Coffret » (1845 in 214, 2046 in 215): a box holds oil, soap, cream —
 *     or honey, amlou, oil. It belongs to several shelves, so to none; it
 *     stays on its family and in « Cadeaux & Coffrets » (209).
 *
 * « Tapis en cuir » (1930) — the owner answered on 2026-10-05: « ضع Tapis en
 * cuir في رف الزرابي ». It ranges on the rug shelf of both families it is in.
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Tags\Domain;

if (!defined('_PS_VERSION_')) {
    exit;
}

final class ShelfMap
{
    /** The product feature that decides. */
    public const FEATURE_TYPE = 7;

    /** The language its values are read in, as entered. */
    public const TYPE_LANG = 2;

    /**
     * family => slug => shelf. `types` in the order they were approved;
     * `allow_empty` for a shelf created empty by the owner's decision.
     */
    private const FAMILIES = [
        /* « Tapis & Textile » — split-tapis-textile.php, 2026-10-02. */
        203 => [
            'tapis' => ['id' => 217, 'types' => ['Zerbia', 'Tapis', 'Hanbel', 'Boucherouite', 'Tapis en cuir'],
                'name' => ['fr' => 'Tapis', 'ar' => 'الزرابي', 'en' => 'Rugs']],
            'coussins' => ['id' => 218, 'types' => ['Coussin'],
                'name' => ['fr' => 'Coussins', 'ar' => 'الوسائد', 'en' => 'Cushions']],
            'plaids' => ['id' => 219, 'types' => ['Couverture'],
                'name' => ['fr' => 'Plaids & couvertures', 'ar' => 'الأغطية والأردية', 'en' => 'Throws & blankets']],
            'tapis-de-table' => ['id' => 220, 'types' => ['Nappe'],
                'name' => ['fr' => 'Tapis de table', 'ar' => 'مفارش الطاولة', 'en' => 'Table linen']],
            /* « Accessoires textiles » in the mockup: the five products are bolts
               of cloth, so the shelf is named after what it holds. */
            'tissus' => ['id' => 221, 'types' => ['Tissu'],
                'name' => ['fr' => 'Tissus', 'ar' => 'الأقمشة', 'en' => 'Fabrics']],
            /* Created EMPTY by the owner's decision (2026-10-02), after reading
               the objection that an empty shelf is worse than none. No Type
               ranges onto them: whatever sits there was put there by hand. */
            'poufs' => ['id' => 222, 'types' => [], 'allow_empty' => true,
                'name' => ['fr' => 'Poufs', 'ar' => 'المقاعد والبوف', 'en' => 'Poufs']],
            'tentures-murales' => ['id' => 223, 'types' => [], 'allow_empty' => true,
                'name' => ['fr' => 'Tentures murales', 'ar' => 'المعلّقات الجدارية', 'en' => 'Wall hangings']],
        ],
        /* « Mode & Accessoires » — split-family.php, 2026-10-02. */
        207 => [
            'djellabas-gandouras' => ['id' => 224, 'types' => ['Djellaba', 'Gandoura', 'Qamis'],
                'name' => ['fr' => 'Djellabas & Gandouras', 'ar' => 'الجلابيب والقنادر', 'en' => 'Djellabas & gandouras']],
            'caftans-takchitas' => ['id' => 225, 'types' => ['Caftan', 'Takchita'],
                'name' => ['fr' => 'Caftans & Takchitas', 'ar' => 'القفاطين والتكاشط', 'en' => 'Caftans & takchitas']],
            'robes-ensembles' => ['id' => 226, 'types' => ['Robe', 'Ensemble', 'Pyjama'],
                'name' => ['fr' => 'Robes & Ensembles', 'ar' => 'الفساتين والأطقم', 'en' => 'Dresses & sets']],
            'vestes-kimonos' => ['id' => 227, 'types' => ['Veste', 'Kimono', 'Hayk'],
                'name' => ['fr' => 'Vestes & Kimonos', 'ar' => 'السترات والكيمونو', 'en' => 'Jackets & kimonos']],
            'sacs-pochettes' => ['id' => 228, 'types' => ['Sac', 'Pochette'],
                'name' => ['fr' => 'Sacs & Pochettes', 'ar' => 'الحقائب والمحافظ', 'en' => 'Bags & clutches']],
            'bijoux' => ['id' => 229, 'types' => ['Collier', 'Bracelet', 'Bijou', 'Chaîne', 'Bague'],
                'name' => ['fr' => 'Bijoux', 'ar' => 'المجوهرات', 'en' => 'Jewellery']],
            'accessoires' => ['id' => 230, 'types' => ['Ceinture', 'Foulard', 'Babouche'],
                'name' => ['fr' => 'Accessoires', 'ar' => 'الإكسسوارات', 'en' => 'Accessories']],
        ],
        /* « Beauté & Soin » — split-family.php, 2026-10-02. « Coffret » absent. */
        214 => [
            'huiles' => ['id' => 231, 'types' => ['Huile'],
                'name' => ['fr' => 'Huiles', 'ar' => 'الزيوت', 'en' => 'Oils']],
            'eaux-florales' => ['id' => 232, 'types' => ['Eau florale'],
                'name' => ['fr' => 'Eaux florales', 'ar' => 'المياه الزهرية', 'en' => 'Floral waters']],
            'savons-gommages' => ['id' => 233, 'types' => ['Savon', 'Gommage'],
                'name' => ['fr' => 'Savons & Gommages', 'ar' => 'الصابون والمقشِّرات', 'en' => 'Soaps & scrubs']],
            'cremes-serums' => ['id' => 234, 'types' => ['Crème', 'Sérum', 'Masque', 'Baume', 'Gel'],
                'name' => ['fr' => 'Crèmes & Sérums', 'ar' => 'الكريمات والسيرومات', 'en' => 'Creams & serums']],
            'cheveux' => ['id' => 235, 'types' => ['Shampoing', 'Henné'],
                'name' => ['fr' => 'Cheveux', 'ar' => 'العناية بالشعر', 'en' => 'Hair']],
            'parfums' => ['id' => 236, 'types' => ['Parfum', 'Déodorant', 'Spray'],
                'name' => ['fr' => 'Parfums', 'ar' => 'العطور', 'en' => 'Fragrances']],
            /* Not in the approved list: rose, nila, sidr, ghassoul and akkar
               powders, a hair powder, two tooth powders — calling them creams
               would lie — with the family's one « Plantes séchées » (1293). */
            'poudres-plantes' => ['id' => 237, 'types' => ['Poudre', 'Plantes séchées'],
                'name' => ['fr' => 'Poudres & plantes', 'ar' => 'المساحيق والأعشاب', 'en' => 'Powders & herbs']],
            /* Owner, 2026-10-02: « وافق على القائمة مع رفّ Maquillage ». No product
               carries the Type yet: the seven blushes and tints come from the
               approved list (approved-no-type-2026-10-02.csv). */
            'maquillage' => ['id' => 245, 'types' => ['Maquillage'],
                'name' => ['fr' => 'Maquillage', 'ar' => 'المكياج', 'en' => 'Make-up']],
        ],
        /* « Produits du terroir » — split-family.php, 2026-10-02. « Coffret » absent. */
        215 => [
            'miel' => ['id' => 238, 'types' => ['Miel'],
                'name' => ['fr' => 'Miel', 'ar' => 'العسل', 'en' => 'Honey']],
            'couscous-cereales' => ['id' => 239, 'types' => ['Couscous', 'Céréales'],
                'name' => ['fr' => 'Couscous & Céréales', 'ar' => 'الكسكس والحبوب', 'en' => 'Couscous & grains']],
            'epices' => ['id' => 240, 'types' => ['Épices', 'Poudre'],
                'name' => ['fr' => 'Épices', 'ar' => 'التوابل', 'en' => 'Spices']],
            'thes-infusions' => ['id' => 241, 'types' => ['Thé', 'Plantes séchées'],
                'name' => ['fr' => 'Thés & Infusions', 'ar' => 'الشاي والمنقوعات', 'en' => 'Teas & infusions']],
            'pates-a-tartiner-confitures' => ['id' => 242, 'types' => ['Pâte à tartiner', 'Confiture'],
                'name' => ['fr' => 'Pâtes à tartiner & Confitures', 'ar' => 'المعاجين والمربّيات', 'en' => 'Spreads & jams']],
            'huiles-vinaigres' => ['id' => 243, 'types' => ['Huile', 'Vinaigre'],
                'name' => ['fr' => 'Huiles & Vinaigres', 'ar' => 'الزيوت والخل', 'en' => 'Oils & vinegars']],
            'dattes-cafe' => ['id' => 244, 'types' => ['Dattes', 'Café'],
                'name' => ['fr' => 'Dattes & Café', 'ar' => 'التمور والقهوة', 'en' => 'Dates & coffee']],
        ],
        /* « Maison & Décoration » — owner, 2026-10-05: « طبّق رفوف Maison & Décoration ».
           The 47 products without a Type were typed first (types-maison-deco.php).
           Rugs, cushions and throws are also on 203's shelves: the same Types,
           one more place — a family is where the client looks, not what it is.
           Absent, as everywhere: « Coffret » (1258, 1913, 1914). Not ranged, the
           owner's question still open: « Cadre photo numérique » (1999, no Type).
           « Tapis en cuir » (1930) is on « Tapis » since the owner's answer. */
        204 => [
            'tapis' => ['id' => 250, 'types' => ['Zerbia', 'Tapis', 'Hanbel', 'Boucherouite', 'Tapis en cuir'],
                'name' => ['fr' => 'Tapis', 'ar' => 'الزرابي', 'en' => 'Rugs']],
            'coussins' => ['id' => 251, 'types' => ['Coussin', 'Couverture'],
                'name' => ['fr' => 'Coussins & plaids', 'ar' => 'الوسائد والأغطية', 'en' => 'Cushions & throws']],
            'vannerie' => ['id' => 252, 'types' => ['Panier'],
                'name' => ['fr' => 'Vannerie', 'ar' => 'السلال والضفائر', 'en' => 'Basketry']],
            'table-cuisine' => ['id' => 253, 'types' => ['Plateau', 'Nappe', 'Théière', 'Mug', 'Gobelet', 'Gourde', 'Bol', 'Poterie', 'Tajine', 'Ustensile'],
                'name' => ['fr' => 'Table & cuisine', 'ar' => 'المائدة والمطبخ', 'en' => 'Table & kitchen']],
            'tableaux' => ['id' => 254, 'types' => ['Tableau'],
                'name' => ['fr' => 'Tableaux & déco murale', 'ar' => 'اللوحات وزينة الجدران', 'en' => 'Paintings & wall decor']],
            'bougies-lumiere' => ['id' => 255, 'types' => ['Bougie', 'Lampe'],
                'name' => ['fr' => 'Bougies & lumière', 'ar' => 'الشموع والإنارة', 'en' => 'Candles & light']],
            'objets-rangement' => ['id' => 256, 'types' => ['Sculpture', 'Boîte', 'Porte-menu'],
                'name' => ['fr' => 'Objets & rangement', 'ar' => 'التحف وعلب الترتيب', 'en' => 'Objects & storage']],
            'mobilier-amenagement' => ['id' => 257, 'types' => ['Salon', 'Fauteuil', 'Salle à manger', 'Pouf', 'Table', 'Banc', 'Revêtement'],
                'name' => ['fr' => 'Mobilier & aménagement', 'ar' => 'الأثاث والتهيئة', 'en' => 'Furniture & fittings']],
        ],
    ];

    /** @return int[] the families that have shelves */
    public static function families(): array
    {
        return array_keys(self::FAMILIES);
    }

    public static function hasShelves(int $idFamily): bool
    {
        return isset(self::FAMILIES[$idFamily]);
    }

    /**
     * One family's shelves, as the scripts declare them.
     *
     * @return array<string, array{id: int, types: string[], name: array<string, string>, allow_empty?: bool}>
     */
    public static function shelves(int $idFamily): array
    {
        return self::FAMILIES[$idFamily] ?? [];
    }

    /**
     * shelf id => the Types that range onto it — what the engine reads. A
     * shelf not created yet (id 0) is left out.
     *
     * @return array<int, string[]>
     */
    public static function typesByShelf(int $idFamily): array
    {
        $out = [];

        foreach (self::shelves($idFamily) as $shelf) {
            if ((int) $shelf['id'] > 0) {
                $out[(int) $shelf['id']] = $shelf['types'];
            }
        }

        return $out;
    }

    /** The shelf a Type ranges onto within a family, or 0. */
    public static function shelfFor(int $idFamily, string $type): int
    {
        if ($type === '') {
            return 0;
        }

        foreach (self::shelves($idFamily) as $shelf) {
            if (in_array($type, $shelf['types'], true)) {
                return (int) $shelf['id'];
            }
        }

        return 0;
    }

    /** The family a shelf belongs to, or 0. */
    public static function familyOf(int $idShelf): int
    {
        foreach (self::FAMILIES as $idFamily => $shelves) {
            foreach ($shelves as $shelf) {
                if ($idShelf > 0 && (int) $shelf['id'] === $idShelf) {
                    return (int) $idFamily;
                }
            }
        }

        return 0;
    }

    /**
     * What makes the map unusable: a Type ranging onto two shelves of one
     * family (the order of an array would decide), a shelf id used twice, a
     * slug used twice in a family. Empty when it is sound.
     *
     * @return string[]
     */
    public static function conflicts(): array
    {
        $out = [];
        $ids = [];

        foreach (self::FAMILIES as $idFamily => $shelves) {
            $seen = [];

            foreach ($shelves as $slug => $shelf) {
                $id = (int) $shelf['id'];

                if ($id > 0 && isset($ids[$id])) {
                    $out[] = sprintf('shelf %d is declared twice (%s and %d/%s)', $id, $ids[$id], $idFamily, $slug);
                }

                $ids[$id] = $idFamily . '/' . $slug;

                foreach ($shelf['types'] as $type) {
                    if (isset($seen[$type])) {
                        $out[] = sprintf('Type « %s » ranges onto %s and %s in family %d', $type, $seen[$type], $slug, $idFamily);
                    }

                    $seen[$type] = $slug;
                }
            }
        }

        return $out;
    }
}
