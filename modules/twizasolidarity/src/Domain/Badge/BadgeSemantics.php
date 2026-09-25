<?php
/**
 * TWIZA Solidarity — is this badge a description, or a claim?
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  THE NAME OF A BADGE NEVER DECIDES THIS, AND THAT IS THE WHOLE RULE.  │
 * │                                                                        │
 * │  « عضوي », « معتمد », « تجارة عادلة » are assertions somebody can be   │
 * │  asked to prove. If the decision were made by reading the name, then   │
 * │  renaming a descriptive badge to « Certifié bio » would publish a      │
 * │  certification nobody ever checked — and a claim written in a language │
 * │  the matcher does not read would publish itself.                       │
 * │                                                                        │
 * │  So it is a COLUMN, chosen deliberately when the badge is created, and │
 * │  the publishing rule reads the column.                                 │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * TWO VALUES, AND NOT THREE. « Descriptive but important » was considered
 * and refused: it would be a third publishing rule for a difference nobody
 * can define, and every badge that wanted attention would become one.
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Solidarity\Domain\Badge;

if (!defined('_PS_VERSION_')) {
    exit;
}

final class BadgeSemantics
{
    /**
     * A statement of fact about the thing itself.
     *
     * « صناعة يدوية », « حسب الطلب », « منتجات موسمية ». Published as soon as
     * somebody assigns it, because assigning it IS the decision.
     */
    public const DESCRIPTIVE = 'descriptive';

    /**
     * An assertion somebody can be asked to stand behind.
     *
     * Not published by being assigned. It waits for an attestation: an
     * employee recording what they saw, and approving it. Withdrawing that
     * approval stops the publication and keeps the record.
     */
    public const CLAIM = 'claim';

    /** @return string[] */
    public static function all(): array
    {
        return [self::DESCRIPTIVE, self::CLAIM];
    }

    public static function isValid(?string $value): bool
    {
        return $value !== null && in_array($value, self::all(), true);
    }

    /**
     * Does assigning this badge publish it?
     *
     * The single question the whole read path asks. Written as one method so
     * there is one place to look and one place a mistake could live.
     */
    public static function publishesOnAssignment(string $semantics): bool
    {
        return $semantics === self::DESCRIPTIVE;
    }

    /** Does this badge need an approved, un-withdrawn attestation to show? */
    public static function requiresAttestation(string $semantics): bool
    {
        return $semantics === self::CLAIM;
    }

    /** @return array<string, string> English labels; the catalogues translate. */
    public static function labels(): array
    {
        return [
            self::DESCRIPTIVE => 'Descriptive — published as soon as it is assigned',
            self::CLAIM => 'Claim — published only once TWIZA has verified it',
        ];
    }
}
