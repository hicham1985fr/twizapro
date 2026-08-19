<?php
/**
 * TWIZA Bidi — make Latin numbers inside Arabic prose print the way they are written.
 *
 * WHY THIS EXISTS (the rule that bites, from UAX #9):
 * after an Arabic letter, rule W2 retypes European digits as ARABIC numbers (AN).
 * Rule W4 — the one that welds a separator between two digit groups into the number —
 * only ever fires for EUROPEAN numbers (EN). So:
 *
 *   « / » « , » « . » « : » are CS: they join AN as well  →  18/08/2026 is fine.
 *   « - » and « + » are ES: they join EN ONLY             →  the separator drops out,
 *                                                            resolves to RTL, and the
 *                                                            two groups SWAP.
 *   a plain space is WS: never joins anything             →  the groups swap too.
 *
 * Which is why « القانون رقم 31-08 » printed « 08-31 » — the wrong law — and the
 * support line « +212 666-706674 » printed « 666-706674 212+ ».
 *
 * The remedy is one <bdi> per broken token: an isolate with no strong character
 * resolves LTR, the separator is back between two ENs, and the group order holds.
 * Tokens that bidi already gets right are LEFT ALONE — no markup, no diff.
 *
 * Applied to CMS content through the chained `filterCmsContent` hook, for RTL
 * languages only, so nothing French can move. The stored content is never
 * rewritten: this is a render-time repair, and staff keep editing plain text.
 */
if (!defined('_PS_VERSION_')) {
    exit;
}

class TwizaBidi
{
    /**
     * A digit token that the bidi algorithm would take apart:
     *   - two or more digit groups welded by « - » or « – »        (31-08, 666-706674)
     *   - two or more digit groups separated by a single space     (5 000)
     *   - either of those, or a lone group, carrying a leading « + » (+212 …)
     * A single group with no sign — 2026, 48, 30 — is already correct and is skipped.
     */
    const TOKEN = '/(?<![\d&#\w])\+?\d+(?:[ \x{00A0}\-\x{2011}\x{2013}]\d+)*/u';

    /** Wrap the broken tokens of one HTML fragment, never touching tags or attributes. */
    public static function isolateNumbers($html)
    {
        if (!is_string($html) || $html === '' || !preg_match('/\d/', $html)) {
            return $html;
        }

        // Split on tags so only text nodes are rewritten — an href="tel:+212…" or a
        // src="…/img-2.webp" must come out byte-identical.
        $parts = preg_split('/(<[^>]*>)/', $html, -1, PREG_SPLIT_DELIM_CAPTURE);
        $skip = 0; // depth inside <script>/<style>, where "text" is code

        foreach ($parts as $i => $part) {
            if ($part === '' || $part[0] === '<') {
                if (preg_match('/^<\s*(script|style)\b/i', $part)) {
                    $skip++;
                } elseif (preg_match('/^<\s*\/\s*(script|style)\b/i', $part)) {
                    $skip = max(0, $skip - 1);
                }
                continue;
            }
            if ($skip > 0) {
                continue;
            }
            $parts[$i] = preg_replace_callback(self::TOKEN, function ($m) {
                return self::needsIsolate($m[0]) ? '<bdi>' . $m[0] . '</bdi>' : $m[0];
            }, $part);
        }

        return implode('', $parts);
    }

    /** True only when bidi would actually reorder this token. */
    private static function needsIsolate($token)
    {
        // A leading sign is an ES that will not bind to an Arabic number: « +212 » → « 212+ ».
        if ($token[0] === '+') {
            return true;
        }
        // Otherwise it only breaks when there is a separator to lose.
        return (bool) preg_match('/[ \x{00A0}\-\x{2011}\x{2013}]/u', $token);
    }
}
