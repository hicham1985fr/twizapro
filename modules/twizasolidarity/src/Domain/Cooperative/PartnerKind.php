<?php
/**
 * TWIZA Solidarity — what KIND of partner a directory record is.
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  196 PARTNER PAGES SAID « COOPÉRATIVE PARTENAIRE ». 76 OF THEM DO NOT  │
 * │  SAY SO ANYWHERE IN THEIR OWN REGISTERED NAME.                         │
 * │                                                                        │
 * │  The label was a literal in detail.tpl, printed on every page whatever │
 * │  the partner was: Soufiane Bronze, Dar Fonoun, YEMMA CRAFT, Tazrart    │
 * │  Tapis, KILIM MAROCAIN. On a marketplace whose whole claim is          │
 * │  authenticity, asserting a legal form nobody verified is the one       │
 * │  cheap lie the brand cannot afford — and TWIZA's own partner contract  │
 * │  already forbids it in the reseller clause: "ne pas attribuer au       │
 * │  Revendeur la qualité de producteur lorsqu'il ne l'est pas".           │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * UNSPECIFIED IS THE DEFAULT, AND IT IS NOT A DEFECT
 *
 * `hasDefault()` is deliberately absent from this class's vocabulary. Nobody
 * asked these 196 partners what they are, so the honest starting value is
 * "not stated" and the honest page label is the neutral one. A kind is a
 * declaration, and a declaration has to come from somebody.
 *
 * WHY ONLY FOUR SUPPLYING KINDS
 *
 * The business model recognises seven partner roles. Four of them — référenceur,
 * agrégateur, vendeur exposant, exploitant — are paid by COMMISSION, which
 * `docs/SSP_BOUNDARIES.md` §3 excludes from the financial model, and two of
 * those also face the buyer, which SSP-2 forbids. Adding vocabulary for a role
 * the module refuses to operate would be a value that can be stored and never
 * honoured. Only kinds that can legitimately hold an offer, a batch and a
 * settlement statement are listed here.
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Solidarity\Domain\Cooperative;

final class PartnerKind
{
    /** Nobody has said. The page stays neutral rather than guessing. */
    public const UNSPECIFIED = 'unspecified';

    /** Unité de production artisanale — a cooperative. The 119 that say so. */
    public const PRODUCTION_UNIT = 'production_unit';

    /** Artisan producteur — one person, producing personally. */
    public const ARTISAN = 'artisan';

    /** A registered association producing craft. One in the directory today. */
    public const ASSOCIATION = 'association';

    /**
     * Revendeur collecteur — owns the goods and sells them on.
     *
     * Its financial model is the same purchase the others use, so nothing in
     * settlement changes. What changes is the page: a reseller must never be
     * presented as the maker.
     */
    public const RESELLER = 'reseller';

    /** @return string[] */
    public static function all(): array
    {
        return [
            self::UNSPECIFIED,
            self::PRODUCTION_UNIT,
            self::ARTISAN,
            self::ASSOCIATION,
            self::RESELLER,
        ];
    }

    public static function isValid(?string $value): bool
    {
        return $value !== null && in_array($value, self::all(), true);
    }

    /**
     * The kinds that make something. A reseller does not, and that distinction
     * is the reason this class exists.
     *
     * @return string[]
     */
    public static function producing(): array
    {
        return [self::PRODUCTION_UNIT, self::ARTISAN, self::ASSOCIATION];
    }

    public static function makesWhatItSells(?string $value): bool
    {
        return $value !== null && in_array($value, self::producing(), true);
    }

    /**
     * The eyebrow printed above the partner's name on its public page.
     *
     * French, because the front templates are French-sourced and Arabic comes
     * from the legacy catalogue (`translations/ar.php`). UNSPECIFIED gets a
     * label that claims nothing.
     *
     * @return array<string, string>
     */
    public static function labels(): array
    {
        return [
            self::UNSPECIFIED => 'Partenaire TWIZA',
            self::PRODUCTION_UNIT => 'Coopérative partenaire',
            self::ARTISAN => 'Artisan partenaire',
            self::ASSOCIATION => 'Association partenaire',
            self::RESELLER => 'Partenaire distributeur',
        ];
    }

    public static function label(?string $value): string
    {
        $labels = self::labels();

        return $labels[(string) $value] ?? $labels[self::UNSPECIFIED];
    }

    /**
     * The kind a partner's OWN REGISTERED NAME declares, or null.
     *
     * ┌────────────────────────────────────────────────────────────────────┐
     * │  THIS IS NOT INFERENCE, AND THE DISTINCTION IS LOAD-BEARING.       │
     * │                                                                    │
     * │  `CooperativeMembershipService` states the module's rule: nothing   │
     * │  is derived from a name that resembles another. This method does    │
     * │  not resemble anything — it reads the legal form out of the legal   │
     * │  name. « Coopérative Al Qods » is that partner declaring what it is │
     * │  in the name it registered under. We are quoting them, not          │
     * │  guessing about them.                                              │
     * │                                                                    │
     * │  It is used ONCE, by the schema-33 migration, and never at runtime. │
     * │  A partner whose name declares nothing stays UNSPECIFIED until a    │
     * │  human says otherwise — which is 76 of the 196.                     │
     * └────────────────────────────────────────────────────────────────────┘
     */
    public static function declaredByLegalName(string $legalName): ?string
    {
        $name = mb_strtolower(trim($legalName));

        if ($name === '') {
            return null;
        }

        foreach (['coopérative', 'cooperative', 'coop', 'تعاوني'] as $needle) {
            if (mb_strpos($name, $needle) !== false) {
                return self::PRODUCTION_UNIT;
            }
        }

        foreach (['association', 'جمعية'] as $needle) {
            if (mb_strpos($name, $needle) !== false) {
                return self::ASSOCIATION;
            }
        }

        return null;
    }
}
