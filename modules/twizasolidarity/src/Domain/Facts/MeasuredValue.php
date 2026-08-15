<?php
/**
 * TWIZA Solidarity — one fact, and whether it was measured at all.
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  THERE IS NO WAY TO GET A NUMBER OUT OF AN UNMEASURED FACT.            │
 * │                                                                        │
 * │  `value()` returns null when nothing was measured. It does not return  │
 * │  0, and there is deliberately no `valueOrZero()`, no default argument  │
 * │  and no numeric cast anywhere in this class.                           │
 * │                                                                        │
 * │  Anything that wants a number has to ask `isMeasured()` first, and a   │
 * │  caller that forgets gets null — which fails loudly in arithmetic      │
 * │  rather than quietly reading as a flattering zero.                     │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * WHY THE DENOMINATOR TRAVELS WITH THE VALUE
 *
 * "2 customer-attributable failures" means nothing on its own. Out of 4
 * measured outcomes it is a different fact from 2 out of 400, and a reader
 * handed only the numerator will supply their own denominator — usually the
 * flattering one. So the context is part of the fact, not a separate lookup
 * somebody may forget to perform.
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Solidarity\Domain\Facts;

final class MeasuredValue
{
    /** @var string one of MeasurementState */
    private $state;

    /** @var int|float|string|null null whenever $state is not MEASURED */
    private $value;

    /**
     * How many subjects the value was counted OUT OF, where that is a
     * meaningful question. Null means "this fact has no denominator", which
     * is different from a denominator of zero.
     *
     * @var int|null
     */
    private $denominator;

    /** @var string the evidence source code this was read from */
    private $evidence;

    /** @var string the time window it was measured over */
    private $window;

    private function __construct(
        string $state,
        $value,
        ?int $denominator,
        string $evidence,
        string $window
    ) {
        $this->state = $state;
        $this->value = $value;
        $this->denominator = $denominator;
        $this->evidence = $evidence;
        $this->window = $window;
    }

    /**
     * A real observation.
     *
     * @param int|float|string $value
     */
    public static function measured(
        $value,
        ?int $denominator,
        string $evidence,
        string $window = FactWindow::LIFETIME
    ): self {
        /* A measured fact with no value is a contradiction, and so is a
           negative count or a negative denominator. Rather than store an
           impossible number and rely on a diagnostic to notice it later, the
           value object refuses to hold one: the fact degrades to unmeasured
           and says why. */
        if ($value === null
            || (is_numeric($value) && (float) $value < 0)
            || ($denominator !== null && $denominator < 0)) {
            return self::unmeasured(MeasurementState::NOT_APPLICABLE, $evidence, $window);
        }

        return new self(MeasurementState::MEASURED, $value, $denominator, $evidence, $window);
    }

    /**
     * A count of a SUBSET of something.
     *
     * Refuses a numerator larger than its denominator, because that is not a
     * count of anything — it is a broken query, and the number it produces
     * would be believed.
     */
    public static function subset(
        int $value,
        int $denominator,
        string $evidence,
        string $window = FactWindow::LIFETIME
    ): self {
        if ($value < 0 || $denominator < 0 || $value > $denominator) {
            return self::unmeasured(MeasurementState::NOT_APPLICABLE, $evidence, $window);
        }

        return new self(MeasurementState::MEASURED, $value, $denominator, $evidence, $window);
    }

    /**
     * No number, and the reason why.
     *
     * $why must be a MeasurementState other than MEASURED. An invalid reason
     * becomes NOT_APPLICABLE rather than silently becoming "measured".
     */
    public static function unmeasured(
        string $why,
        string $evidence,
        string $window = FactWindow::LIFETIME
    ): self {
        if (!MeasurementState::isValid($why) || $why === MeasurementState::MEASURED) {
            $why = MeasurementState::NOT_APPLICABLE;
        }

        return new self($why, null, null, $evidence, $window);
    }

    public function isMeasured(): bool
    {
        return $this->state === MeasurementState::MEASURED;
    }

    public function state(): string
    {
        return $this->state;
    }

    /** @return int|float|string|null NULL whenever nothing was measured. */
    public function value()
    {
        return $this->value;
    }

    public function denominator(): ?int
    {
        return $this->denominator;
    }

    public function evidence(): string
    {
        return $this->evidence;
    }

    public function window(): string
    {
        return $this->window;
    }

    /**
     * Will this become a number if the store is simply used?
     *
     * The one question that separates "we cannot know" from "we do not know
     * yet", which is the difference an operator needs and a future policy
     * must not confuse.
     */
    public function mayResolveWithUse(): bool
    {
        return MeasurementState::mayResolveWithUse($this->state);
    }

    /**
     * The whole fact, for a screen or an API response.
     *
     * `value` is null and `measured` is false together — a consumer cannot
     * read one without the other being right there.
     *
     * @return array{measured:bool,state:string,value:int|float|string|null,denominator:int|null,window:string,evidence:string}
     */
    public function toArray(): array
    {
        return [
            'measured' => $this->isMeasured(),
            'state' => $this->state,
            'value' => $this->value,
            'denominator' => $this->denominator,
            'window' => $this->window,
            'evidence' => $this->evidence,
        ];
    }
}
