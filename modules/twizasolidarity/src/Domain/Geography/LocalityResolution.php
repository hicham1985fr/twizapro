<?php
/**
 * TWIZA Solidarity — the resolver's answer, including the answer "I don't know".
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  IMMUTABLE. EVERY INSTANCE CARRIES A REASON, INCLUDING THE SUCCESSES.  │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * §15: a resolver must be able to answer "why did this address become Region
 * X?" — and the only way to guarantee that is to make it impossible to
 * construct an answer without one. Every named constructor here takes a
 * reason, and there is no setter, so a region can never arrive on a record
 * with its provenance stripped off on the way.
 *
 * WHAT IS DELIBERATELY ABSENT
 *
 * No score. No rank. No `preferredSeller`. No distance. A resolution says
 * where the customer is and how confidently; what anybody does with that is a
 * governance decision this phase does not make (§0, §37).
 *
 * `suggestion` is the one concession to operations: when a name looked close
 * to a canonical entry but was not it, the near-miss is carried so a human
 * curating the alias table can see it. It is a separate field from every
 * resolved id precisely so it cannot be mistaken for one (§13).
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Solidarity\Domain\Geography;

final class LocalityResolution
{
    /** @var bool */
    private $countrySupported;

    /** @var int|null */
    private $idCountry;

    /** @var int|null */
    private $idRegion;

    /** @var int|null */
    private $idProvince;

    /** @var int|null */
    private $idCity;

    /** @var string|null */
    private $postcode;

    /** @var string */
    private $confidence;

    /** @var string */
    private $source;

    /** @var string */
    private $reason;

    /** @var bool */
    private $ambiguous;

    /** @var string|null */
    private $suggestion;

    /** @var string */
    private $inputScript;

    /**
     * Private — every instance comes through a named constructor, so the
     * combination of "has a region" and "has no reason" cannot be expressed.
     */
    private function __construct(
        bool $countrySupported,
        ?int $idCountry,
        ?int $idRegion,
        ?int $idProvince,
        ?int $idCity,
        ?string $postcode,
        string $confidence,
        string $source,
        string $reason,
        bool $ambiguous,
        ?string $suggestion,
        string $inputScript
    ) {
        $this->countrySupported = $countrySupported;
        $this->idCountry = $idCountry;
        $this->idRegion = $idRegion;
        $this->idProvince = $idProvince;
        $this->idCity = $idCity;
        $this->postcode = $postcode;
        $this->confidence = $confidence;
        $this->source = $source;
        $this->reason = $reason;
        $this->ambiguous = $ambiguous;
        $this->suggestion = $suggestion;
        $this->inputScript = $inputScript;
    }

    /* ═══════════════════════ named constructors ═══════════════════════ */

    /**
     * A resolution that puts a region on the record.
     *
     * Guards its own invariant: a confidence class that does not resolve a
     * region, or a missing region id, degrades to `unresolved` rather than
     * producing a half-answer. A caller cannot construct a contradiction.
     */
    public static function resolved(
        int $idCountry,
        ?int $idRegion,
        ?int $idProvince,
        ?int $idCity,
        ?string $postcode,
        string $confidence,
        string $source,
        string $reason,
        string $inputScript = GeoNormaliser::SCRIPT_NONE
    ): self {
        if (!LocalityConfidence::resolvesRegion($confidence) || $idRegion === null || $idRegion <= 0) {
            return self::unresolved($idCountry, $postcode, 'resolution_incomplete', $inputScript);
        }

        return new self(true, $idCountry, $idRegion, $idProvince, $idCity, $postcode,
            $confidence, $source, $reason, false, null, $inputScript);
    }

    /**
     * Evidence existed and pointed more than one way.
     *
     * Carries NO region, not even when every candidate happens to sit in the
     * same one — a caller that wanted that answer should have asked the
     * postcode map, which records single-region ambiguity explicitly.
     */
    public static function ambiguous(
        int $idCountry,
        ?string $postcode,
        string $source,
        string $reason,
        ?string $suggestion = null,
        string $inputScript = GeoNormaliser::SCRIPT_NONE
    ): self {
        return new self(true, $idCountry, null, null, null, $postcode,
            LocalityConfidence::AMBIGUOUS, $source, $reason, true, $suggestion, $inputScript);
    }

    public static function unresolved(
        ?int $idCountry,
        ?string $postcode,
        string $reason,
        string $inputScript = GeoNormaliser::SCRIPT_NONE,
        ?string $suggestion = null
    ): self {
        return new self(true, $idCountry, null, null, null, $postcode,
            LocalityConfidence::UNRESOLVED, 'none', $reason, false, $suggestion, $inputScript);
    }

    /** §11 — a non-Moroccan address is answered, not forced. */
    public static function unsupportedCountry(?int $idCountry): self
    {
        return new self(false, $idCountry, null, null, null, null,
            LocalityConfidence::UNSUPPORTED_COUNTRY, 'none', 'country_not_supported',
            false, null, GeoNormaliser::SCRIPT_NONE);
    }

    /* ═══════════════════════════ accessors ═══════════════════════════ */

    public function countrySupported(): bool
    {
        return $this->countrySupported;
    }

    public function idCountry(): ?int
    {
        return $this->idCountry;
    }

    public function idRegion(): ?int
    {
        return $this->idRegion;
    }

    public function idProvince(): ?int
    {
        return $this->idProvince;
    }

    public function idCity(): ?int
    {
        return $this->idCity;
    }

    public function postcode(): ?string
    {
        return $this->postcode;
    }

    public function confidence(): string
    {
        return $this->confidence;
    }

    public function source(): string
    {
        return $this->source;
    }

    public function reason(): string
    {
        return $this->reason;
    }

    public function isAmbiguous(): bool
    {
        return $this->ambiguous;
    }

    /** A near-miss for a human curating aliases. NEVER a resolution (§13). */
    public function suggestion(): ?string
    {
        return $this->suggestion;
    }

    public function inputScript(): string
    {
        return $this->inputScript;
    }

    public function isResolved(): bool
    {
        return $this->idRegion !== null && $this->idRegion > 0;
    }

    /**
     * The observation record's view of this answer.
     *
     * Deliberately flat and deliberately complete: an opportunity row that
     * stored only `id_region` would be unreadable in six months, which is when
     * somebody will ask whether the locality data justifies a policy.
     *
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'country_supported' => $this->countrySupported ? 1 : 0,
            'id_country' => $this->idCountry,
            'id_region' => $this->idRegion,
            'id_province' => $this->idProvince,
            'id_city' => $this->idCity,
            'postcode' => $this->postcode,
            'confidence' => $this->confidence,
            'source' => $this->source,
            'reason' => $this->reason,
            'ambiguous' => $this->ambiguous ? 1 : 0,
            'suggestion' => $this->suggestion,
            'input_script' => $this->inputScript,
        ];
    }
}
