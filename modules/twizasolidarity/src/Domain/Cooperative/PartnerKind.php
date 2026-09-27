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
 * WHY ONLY FIVE SUPPLYING KINDS
 *
 * The business model recognises seven partner roles. Four of them — référenceur,
 * agrégateur, vendeur exposant, exploitant — are paid by COMMISSION, which
 * `docs/SSP_BOUNDARIES.md` §3 excludes from the financial model, and two of
 * those also face the buyer, which SSP-2 forbids. Adding vocabulary for a role
 * the module refuses to operate would be a value that can be stored and never
 * honoured. Only kinds that can legitimately hold an offer, a batch and a
 * settlement statement are listed here.
 *
 * ONE OF THE FOUR WAS ADMITTED, AND THE RULE ABOVE IS WHY THE OTHER THREE WERE NOT
 *
 * The owner deferred the commission model on 2026-09-27 (« ليس الآن »), so §3
 * stands and nothing here is paid a commission. `aggregator` was still added,
 * because the paragraph above states a test and it passes: an aggregator holds
 * an offer, ships a batch and is settled on `purchase_price` like any supplier.
 * Its commission is deferred; its SUPPLYING is not, and a middleman supplying
 * today under a label that calls it the maker is the defect wave A existed to
 * remove.
 *
 * `referrer`, `exhibitor` and `operator` fail that same test, each for a reason
 * of its own and none of them merely financial:
 *
 *   · a `referrer` holds no offer and has no public page — introducing partners
 *     is its whole function, and a fixed bonus is its whole remuneration, so
 *     the value would have no reader anywhere in the module;
 *   · an `exhibitor` and an `operator` are attached to a SALES POINT rather than
 *     to an offer, and `ts_sales_point` has no operator column yet.
 *
 * So they wait for the phase that gives them something to do, and the argument
 * for their absence is the same one that kept all four out until today.
 * See `docs/PARTNER_PROFILES_DESIGN.md` §5.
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

    /**
     * Agrégateur de production — supplies in the name of producers it does not
     * own, and does not make anything itself.
     *
     * ┌────────────────────────────────────────────────────────────────────┐
     * │  IT ANSWERS FALSE TO `makesWhatItSells()`, AND THAT IS THE POINT.   │
     * │                                                                    │
     * │  An aggregator is a middleman with a network. TWIZA's own partner   │
     * │  text binds it to « confirmer l'identité du producteur retenu » and │
     * │  to « ne pas… substituer un producteur sans validation » — two       │
     * │  clauses that only mean something if the producer is NAMED. So it    │
     * │  carries the same disclosure duty as a reseller, and for the same    │
     * │  reason: the page must not call a middleman the maker.              │
     * └────────────────────────────────────────────────────────────────────┘
     */
    public const AGGREGATOR = 'aggregator';

    /**
     * Référenceur — finds real producers and brings their file to TWIZA.
     *
     * Supplies nothing, holds no offer, has no public page: its work is
     * recorded on the partners it referred (`referred_by_partner_id`), and
     * its space shows those. Paid by a one-off bonus in Profils Twiza.xlsx —
     * which is the commission model the owner deferred (2026-09-27), so none
     * of that exists here.
     */
    public const REFERRER = 'referrer';

    /**
     * Vendeur exposant — shows and sells TWIZA's goods in its own place.
     *
     * Supplies nothing TO TWIZA. Its place is a sales point whose
     * `operator_partner_id` names it; its space shows that point.
     */
    public const EXHIBITOR = 'exhibitor';

    /**
     * Exploitant partenaire TWIZA — runs a TWIZA Corner, Store or Experience.
     *
     * Same shape as the exhibitor: a sales point names it as its operator.
     * The difference is the contract (brand, procedures, commission), and the
     * contract is not software today.
     */
    public const OPERATOR = 'operator';

    /** @return string[] */
    public static function all(): array
    {
        return [
            self::UNSPECIFIED,
            self::PRODUCTION_UNIT,
            self::ARTISAN,
            self::ASSOCIATION,
            self::RESELLER,
            self::AGGREGATOR,
            self::REFERRER,
            self::EXHIBITOR,
            self::OPERATOR,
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
     * The kinds that DECLARE they do not make what they supply.
     *
     * ┌────────────────────────────────────────────────────────────────────┐
     * │  THIS IS NOT « NOT producing() », AND THE DIFFERENCE IS 297 OFFERS. │
     * │                                                                    │
     * │  `UNSPECIFIED` also makes nothing as far as this table knows — but  │
     * │  it makes nothing because NOBODY HAS SAID, and 74 partners holding  │
     * │  297 offers sit on it (measured 2026-09-27). Demanding a producer's │
     * │  name from them would answer an unknown with an accusation.        │
     * │                                                                    │
     * │  A reseller and an aggregator are different: each is a POSITIVE     │
     * │  declaration that somebody else made the goods, and that            │
     * │  declaration is what creates the duty to say who.                   │
     * │                                                                    │
     * │  So `all()` is `producing()` + `intermediary()` + UNSPECIFIED, and  │
     * │  a test asserts exactly that — a kind added next year lands in      │
     * │  neither list and the test fails, which is the point.               │
     * └────────────────────────────────────────────────────────────────────┘
     *
     * @return string[]
     */
    public static function intermediary(): array
    {
        return [self::RESELLER, self::AGGREGATOR];
    }

    public static function suppliesWhatOthersMake(?string $value): bool
    {
        return $value !== null && in_array($value, self::intermediary(), true);
    }

    /**
     * The kinds that supply NOTHING to TWIZA — the three roles of Profils
     * Twiza.xlsx that are not suppliers at all.
     *
     * `all()` is now `producing()` + `intermediary()` + `nonSupplying()` +
     * UNSPECIFIED, and a test asserts exactly that partition: a kind added
     * later that nobody placed in one of these lists fails it.
     *
     * @return string[]
     */
    public static function nonSupplying(): array
    {
        return [self::REFERRER, self::EXHIBITOR, self::OPERATOR];
    }

    /**
     * May this partner hold an approved offer? Everyone but the three who
     * supply nothing. UNSPECIFIED may: an unknown is not a declaration.
     */
    public static function supplies(?string $value): bool
    {
        return !in_array((string) $value, self::nonSupplying(), true);
    }

    /**
     * Does this partner get a page in the public directory? Only a supplier:
     * a page for somebody who supplies nothing is what printed « Coopérative
     * partenaire » on 196 partners before wave A (design §5, decision 8).
     */
    public static function hasPublicPage(?string $value): bool
    {
        return self::supplies($value);
    }

    /** Is this partner's work a PLACE — a sales point that names it? */
    public static function runsAPlace(?string $value): bool
    {
        return in_array((string) $value, [self::EXHIBITOR, self::OPERATOR], true);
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
            /* The role names of Profils Twiza.xlsx, the owner's reference
               (2026-09-27): TWIZA works with PARTNERS in seven roles, and a
               production unit is called one even when its legal form is a
               cooperative. */
            self::PRODUCTION_UNIT => 'Unité de production artisanale',
            self::ARTISAN => 'Artisan producteur',
            self::ASSOCIATION => 'Association partenaire',
            self::RESELLER => 'Revendeur collecteur',
            self::AGGREGATOR => 'Agrégateur de production',
            self::REFERRER => 'Référenceur',
            self::EXHIBITOR => 'Vendeur exposant',
            self::OPERATOR => 'Exploitant partenaire TWIZA',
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
