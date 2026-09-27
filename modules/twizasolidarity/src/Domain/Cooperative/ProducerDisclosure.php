<?php
/**
 * TWIZA Solidarity — who made this, and what the shop may say when nobody knows.
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  TWO SENTENCES FROM TWIZA'S OWN PARTNER TEXT, AND THIS CLASS IS BOTH.  │
 * │                                                                        │
 * │  The reseller's obligations: « identifier le véritable producteur » and │
 * │  « ne pas présenter comme artisanale une production qui ne l'est pas ». │
 * │  TWIZA's own, on the same row: « ne pas attribuer au Revendeur la       │
 * │  qualité de producteur lorsqu'il ne l'est pas ».                        │
 * │                                                                        │
 * │  `PartnerKind` answered the third one in wave A — a reseller's page no  │
 * │  longer says « Coopérative partenaire ». It did not answer the first    │
 * │  two, and a neutral label is not a producer's name.                     │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * PURE. No database, no clock, no mutation, and it never publishes anything —
 * it answers WHY something may not be approved, and returns '' when it may.
 * That shape is `BadgeAttestationService::refuseApproval()`'s, deliberately:
 * one screen prints the reason it got, rather than a boolean it has to
 * translate back into a sentence.
 *
 * AND IT IS A DISCLOSURE RULE, NOT A DETECTION RULE
 *
 * Nothing here inspects a product, a photo or a price to guess whether a thing
 * was really made by hand. It cannot, and code that pretended to would be a
 * worse lie than the one it replaced. What it checks is whether SOMEBODY HAS
 * SAID who made it. An undeclared maker is not proof of fraud; it is a page
 * TWIZA is not entitled to put a maker's word on.
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Solidarity\Domain\Cooperative;

if (!defined('_PS_VERSION_')) {
    exit;
}

final class ProducerDisclosure
{
    public const VERSION = 'f1-producer-disclosure-1.0.0';

    /* ── the two rules, by the code stored in `ts_partner_kind_rule` ── */

    /** An offer from a kind that does not make things needs a named maker. */
    public const RULE_REQUIRES_ACTUAL_PRODUCER = 'requires_actual_producer';

    /** A badge that asserts WHO MADE a thing needs one too, before it is shown. */
    public const RULE_FORBIDS_UNBACKED_MAKER_CLAIM = 'forbids_unbacked_maker_claim';

    /* ── how hard a rule bites ──
       A rule arrives as `warn` where existing data would fail it, and becomes
       `block` once the data is clean. Storing the dial is what makes that a
       decision somebody takes rather than a release somebody ships. */

    /** Refuse the action. */
    public const ENFORCEMENT_BLOCK = 'block';

    /** Allow it, and say so on the screen. */
    public const ENFORCEMENT_WARN = 'warn';

    /** Allow it silently; the diagnostic still counts it. */
    public const ENFORCEMENT_RECORD = 'record';

    /** @return string[] */
    public static function rules(): array
    {
        return [self::RULE_REQUIRES_ACTUAL_PRODUCER, self::RULE_FORBIDS_UNBACKED_MAKER_CLAIM];
    }

    public static function isValidRule(?string $value): bool
    {
        return $value !== null && in_array($value, self::rules(), true);
    }

    /** @return string[] */
    public static function enforcements(): array
    {
        return [self::ENFORCEMENT_BLOCK, self::ENFORCEMENT_WARN, self::ENFORCEMENT_RECORD];
    }

    public static function isValidEnforcement(?string $value): bool
    {
        return $value !== null && in_array($value, self::enforcements(), true);
    }

    /**
     * The kinds that must name a maker, because each declares it is not one.
     *
     * ┌────────────────────────────────────────────────────────────────────┐
     * │  `PartnerKind::intermediary()`, NOT `!makesWhatItSells()`.           │
     * │                                                                    │
     * │  The negation reads better and is wrong by 297 offers: it would     │
     * │  sweep in `UNSPECIFIED`, where 74 partners sit because nobody has   │
     * │  said what they are (measured 2026-09-27). An unknown is not a      │
     * │  declaration, and this rule is only triggered by a declaration.     │
     * │  `PartnerKind` owns that classification; this class asks it.         │
     * └────────────────────────────────────────────────────────────────────┘
     *
     * @return string[]
     */
    public static function kindsRequiringDeclaration(): array
    {
        return PartnerKind::intermediary();
    }

    public static function requiresDeclaration(?string $partnerKind): bool
    {
        return PartnerKind::suppliesWhatOthersMake($partnerKind);
    }

    /**
     * Has somebody said who makes this partner's goods?
     *
     * Either form counts: a registered partner id, or a name in words. A small
     * workshop that is not in the directory is still an answer, and demanding a
     * row would push an employee into inventing one.
     *
     * @param array<string, mixed> $cooperative
     */
    public static function hasDeclaration(array $cooperative): bool
    {
        if ((int) ($cooperative['actual_producer_partner_id'] ?? 0) > 0) {
            return true;
        }

        return trim((string) ($cooperative['actual_producer_name'] ?? '')) !== '';
    }

    /**
     * The maker's name to print, or '' when there is none to print.
     *
     * The id wins over the name when both are set — a directory row can be
     * corrected, a copied string cannot — and resolving it is the caller's job,
     * because this class reads no table.
     *
     * @param array<string, mixed> $cooperative
     */
    public static function declaredProducerName(array $cooperative): string
    {
        return trim((string) ($cooperative['actual_producer_name'] ?? ''));
    }

    /**
     * Why this offer may not be approved — or '' when it may.
     *
     * A partner that makes what it sells IS the answer to « who made this », so
     * it declares nothing and this returns '' immediately.
     *
     * @param array<string, mixed> $cooperative the offer's partner row
     */
    public static function refuseOfferApproval(array $cooperative, string $enforcement): string
    {
        if ($enforcement !== self::ENFORCEMENT_BLOCK) {
            return '';
        }

        return self::offerConcern($cooperative);
    }

    /**
     * The same question without the dial: what is wrong here, if anything.
     *
     * Kept separate so a `warn` screen and a diagnostic can state the concern
     * while only `block` refuses. One sentence, two readers.
     *
     * @param array<string, mixed> $cooperative
     */
    public static function offerConcern(array $cooperative): string
    {
        $kind = (string) ($cooperative['partner_kind'] ?? '');

        if (!self::requiresDeclaration($kind)) {
            return '';
        }

        if (self::hasDeclaration($cooperative)) {
            return '';
        }

        return sprintf(
            'This partner is recorded as « %s », which does not make what it supplies.'
            . ' Name the actual producer before approving the offer, so the shop never'
            . ' presents a middleman as the maker.',
            PartnerKind::label($kind)
        );
    }

    /**
     * May a badge that states WHO MADE the object be DRAWN on this product?
     *
     * ┌────────────────────────────────────────────────────────────────────┐
     * │  NARROWER THAN THE ATTESTATION RULE, AND DELIBERATELY SO.           │
     * │                                                                    │
     * │  `refuseMakerClaim()` refuses a claim with NO supplier at all,      │
     * │  because a verification needs somebody to verify. Display does not  │
     * │  refuse that case: a data gap is the attestation rule's business,   │
     * │  and blanking a card because a product's paperwork is thin would    │
     * │  hide descriptions that contradict nothing.                        │
     * │                                                                    │
     * │  What display stops is a CONTRADICTION: a partner that has declared │
     * │  it does not make the goods, with nobody named in its place, under  │
     * │  a badge saying the goods come from a maker. Measured 2026-09-27,    │
     * │  that is exactly 5 of the 38 « من تعاونية شريكة » assignments —      │
     * │  Changuiti Market's, « Eau de Parfum Sauvage » among them.          │
     * └────────────────────────────────────────────────────────────────────┘
     *
     * @param array<string, mixed>|null $cooperative the product's supplier, or
     *                                               null when there is none
     */
    public static function mayDrawMakerBadge(?array $cooperative): bool
    {
        if ($cooperative === null || $cooperative === []) {
            return true;
        }

        if (!self::requiresDeclaration((string) ($cooperative['partner_kind'] ?? ''))) {
            return true;
        }

        return self::hasDeclaration($cooperative);
    }

    /**
     * Why a maker-asserting claim may not be attested — or '' when it may.
     *
     * ┌────────────────────────────────────────────────────────────────────┐
     * │  NULL IS THE COMMON CASE, AND IT IS A REFUSAL.                      │
     * │                                                                    │
     * │  32 of the 40 « Fait main » assignments measured on 2026-09-27 sit  │
     * │  on products with NO active offer at all — safran, dattes, cumin,   │
     * │  henné, couscous. There is no partner to ask, so there is nobody    │
     * │  whose word the badge would be quoting. A claim about how an object │
     * │  was made, with no maker anywhere in the record, is exactly the     │
     * │  sentence a customer would hold TWIZA to.                          │
     * └────────────────────────────────────────────────────────────────────┘
     *
     * @param array<string, mixed>|null $cooperative the partner behind the
     *                                               product's active offer, or
     *                                               null when there is none
     */
    public static function refuseMakerClaim(?array $cooperative, string $enforcement): string
    {
        if ($enforcement !== self::ENFORCEMENT_BLOCK) {
            return '';
        }

        return self::makerClaimConcern($cooperative);
    }

    /**
     * @param array<string, mixed>|null $cooperative
     */
    public static function makerClaimConcern(?array $cooperative): string
    {
        if ($cooperative === null || $cooperative === []) {
            return 'This badge says who made the object, and no supplier is recorded for'
                . ' this product — so there is no maker to stand behind it. Attach an'
                . ' approved offer first, or verify a badge that claims something else.';
        }

        $kind = (string) ($cooperative['partner_kind'] ?? '');

        if (!self::requiresDeclaration($kind)) {
            return '';
        }

        if (self::hasDeclaration($cooperative)) {
            return '';
        }

        return sprintf(
            'This badge says who made the object, and its supplier is recorded as'
            . ' « %s », which does not make what it supplies. Name the actual producer'
            . ' first: TWIZA\'s own partner terms forbid presenting as handmade a'
            . ' production that is not.',
            PartnerKind::label($kind)
        );
    }
}
