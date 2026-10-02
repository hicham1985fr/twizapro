<?php
/**
 * TWIZA Solidarity — recognise a sentence by the format it was built from.
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  A SERVICE SPEAKS ENGLISH, AND IT FILLS ITS SENTENCES IN BEFORE THE     │
 * │  TRANSLATOR SEES THEM.                                                  │
 * │                                                                         │
 * │  `sprintf('Asked for %d; %d free.', 3, 1)` reaches the controller as    │
 * │  « Asked for 3; 1 free. », and no catalogue unit is ever keyed on that. │
 * │  Measured on 2026-10-02: 287 of the messages that reach a back-office   │
 * │  screen are built that way, in forty services, and every one of them   │
 * │  printed English in Arabic AND in French.                               │
 * │                                                                         │
 * │  Rewriting forty services to hand back (format, parameters) pairs would │
 * │  change every return shape the suite pins. This reads the other way:   │
 * │  given the finished sentence, find the catalogue FORMAT that produces   │
 * │  it, and hand back the format and the values that filled it. The       │
 * │  caller translates the format and puts the values back.                 │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * Only formats that exist as catalogue units are tried, so a unit is what
 * turns a sentence on — the same rule as for a literal. A format with too
 * little fixed text (« %s: %s ») is never used: it would claim every sentence
 * with a colon in it.
 *
 * Pure: no PrestaShop, no database. Topic 1021.
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Solidarity\Infrastructure\PrestaShop;

final class FormattedMessage
{
    /** Fewer fixed letters than this and a format matches too much. */
    public const MIN_FIXED_LETTERS = 4;

    /** `%s`, `%d`, `%1$s`, `%2$d` — the sprintf forms the services use. */
    private const PLACEHOLDER = '~%(?:(\d+)\$)?([sd])~';

    /**
     * Is this catalogue source a sprintf format this class can read back?
     *
     * Named parameters (`%count%`) belong to Symfony's own substitution and
     * are never mixed in: a source holding one is not a sprintf format.
     */
    public static function isFormat(string $source): bool
    {
        if (preg_match('~%[a-z_]+%~i', $source)) {
            return false;
        }

        if (!preg_match(self::PLACEHOLDER, $source)) {
            return false;
        }

        $fixed = preg_replace(self::PLACEHOLDER, '', str_replace('%%', '', $source));

        return preg_match_all('~\p{L}~u', (string) $fixed) >= self::MIN_FIXED_LETTERS;
    }

    /**
     * The anchored pattern that recognises sentences built from $format, and
     * for each capture group, the 0-based argument position it fills.
     *
     * @return array{0: string, 1: int[]}|null
     */
    public static function pattern(string $format): ?array
    {
        if (!self::isFormat($format)) {
            return null;
        }

        $parts = preg_split(self::PLACEHOLDER, $format, -1, PREG_SPLIT_DELIM_CAPTURE);
        $regex = '';
        $positions = [];
        $next = 0;

        /* preg_split with two capture groups yields: text, position, type, text, … */
        for ($i = 0, $n = count($parts); $i < $n; $i += 3) {
            $regex .= preg_quote(str_replace('%%', '%', $parts[$i]), '~');

            if (!isset($parts[$i + 2])) {
                break;
            }

            $explicit = $parts[$i + 1];
            $positions[] = $explicit !== '' ? (int) $explicit - 1 : $next++;
            $regex .= $parts[$i + 2] === 'd' ? '(-?\d+)' : '(.+?)';
        }

        return ['~^' . $regex . '$~su', $positions];
    }

    /**
     * Find the format $message was built from.
     *
     * When several formats match, the one with the most fixed text wins —
     * « Line #%d has no completed quality inspection. » before « Line #%d: %s ».
     *
     * @param string[] $formats catalogue sources; non-formats are ignored
     *
     * @return array{0: string, 1: string[]}|null [format, arguments in position order]
     */
    public static function match(string $message, array $formats): ?array
    {
        $best = null;
        $bestFixed = -1;

        foreach ($formats as $format) {
            $compiled = self::pattern((string) $format);

            if ($compiled === null || !preg_match($compiled[0], $message, $m)) {
                continue;
            }

            $fixed = strlen((string) preg_replace(self::PLACEHOLDER, '', $format));

            if ($fixed <= $bestFixed) {
                continue;
            }

            $args = [];

            foreach ($compiled[1] as $group => $position) {
                $args[$position] = $m[$group + 1];
            }

            ksort($args);
            $best = [(string) $format, array_values($args)];
            $bestFixed = $fixed;
        }

        return $best;
    }
}
