<?php
/**
 * TWIZA Solidarity — a partner's short description, as its public page may print it.
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  THE PUBLIC PAGE PRINTS IT AS HTML, SO IT IS CLEANED ON SAVE.          │
 * │                                                                        │
 * │  detail.tpl prints `{$cooperative.description nofilter}` — the text a  │
 * │  partner types in « Your profile ». Saved with HTML allowed, a partner │
 * │  account could put a script on its own public page (found 2026-10-11, │
 * │  none stored). Now: a short list of tags with NO attribute but a       │
 * │  link's address (http(s), mailto, a path on this site); scripts,       │
 * │  styles, frames, event handlers and Word's spans do not survive. Plain │
 * │  text with blank lines becomes paragraphs.                             │
 * │                                                                        │
 * │  And the form shows it back as that plain text (editable()), not as    │
 * │  `<p style="text-align:right;">…` — 17 of the 18 stored descriptions   │
 * │  with HTML were paragraphs and Word's spans only.                      │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * The same rule as twizauniverse's StoryHtml, kept here because a module
 * does not reach into another one's domain (module boundaries, 2026-10-06).
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Solidarity\Domain\PartnerSpace;

if (!defined('_PS_VERSION_')) {
    exit;
}

final class PartnerProse
{
    /** Kept, without their attributes (the link keeps its address). */
    public const TAGS = ['p', 'br', 'strong', 'b', 'em', 'i', 'ul', 'ol', 'li', 'h3', 'a', 'blockquote'];

    /** Dropped WITH their content. Every other tag is unwrapped: its text stays. */
    private const DROP = ['script', 'style', 'iframe', 'object', 'embed', 'template', 'noscript', 'head', 'title', 'meta', 'link', 'svg', 'math', 'form'];

    public static function clean(string $html): string
    {
        $html = trim(str_replace("\r\n", "\n", $html));

        if ($html === '') {
            return '';
        }

        /* Plain text: its blank lines are its paragraphs. */
        if (preg_match('~<[a-z!/]~i', $html) !== 1) {
            $paragraphs = preg_split('/\n\s*\n/', $html) ?: [];

            return implode("\n", array_map(static function (string $p): string {
                return '<p>' . nl2br(htmlspecialchars(trim($p), ENT_QUOTES, 'UTF-8'), false) . '</p>';
            }, array_filter($paragraphs, static function (string $p): bool {
                return trim($p) !== '';
            })));
        }

        $dom = new \DOMDocument('1.0', 'UTF-8');
        $previous = libxml_use_internal_errors(true);
        $dom->loadHTML('<?xml encoding="UTF-8"><div id="ts-prose-root">' . $html . '</div>', LIBXML_NONET);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        $root = $dom->getElementById('ts-prose-root');

        if ($root === null) {
            return '';
        }

        self::walk($root);

        $out = '';

        foreach (iterator_to_array($root->childNodes) as $child) {
            $out .= $dom->saveHTML($child);
        }

        return trim($out);
    }

    private static function walk(\DOMNode $node): void
    {
        foreach (iterator_to_array($node->childNodes) as $child) {
            if ($child instanceof \DOMComment || $child instanceof \DOMProcessingInstruction) {
                $node->removeChild($child);
                continue;
            }

            if (!$child instanceof \DOMElement) {
                continue;
            }

            $tag = strtolower($child->tagName);

            if (in_array($tag, self::DROP, true)) {
                $node->removeChild($child);
                continue;
            }

            self::walk($child);

            if (!in_array($tag, self::TAGS, true)) {
                while ($child->firstChild !== null) {
                    $node->insertBefore($child->firstChild, $child);
                }

                $node->removeChild($child);
                continue;
            }

            $href = $tag === 'a' ? trim($child->getAttribute('href')) : '';

            foreach (iterator_to_array($child->attributes) as $attribute) {
                $child->removeAttribute($attribute->nodeName);
            }

            if ($tag === 'a') {
                if (self::isSafeHref($href)) {
                    $child->setAttribute('href', $href);

                    if (preg_match('~^https?://~i', $href) === 1) {
                        $child->setAttribute('rel', 'noopener');
                    }
                } else {
                    while ($child->firstChild !== null) {
                        $node->insertBefore($child->firstChild, $child);
                    }

                    $node->removeChild($child);
                }
            }
        }
    }

    /**
     * The story as the form shows it back (2026-10-10, « تحسن احترافي »): the
     * help under the box says « paragraphs separated by a blank line », and the
     * box showed `<p>…</p>`. A story made only of paragraphs (and line breaks)
     * comes back as that plain text — clean() turns it into the same
     * paragraphs on saving. Anything richer (bold, a link, a list) stays HTML,
     * so nothing is lost; so does a text whose own words hold a « < ».
     */
    public static function editable(string $html): string
    {
        /* Cleaned first: a stored `<p style=…>` or a Word span reads as the
           paragraph it is. */
        $html = self::clean($html);

        if ($html === '' || preg_match('~<(?!/?p>|br\s*/?>)~i', $html) === 1
            || preg_match('~^(?:\s*<p>(?:(?!</?p>).)*</p>)+\s*$~is', $html) !== 1) {
            return $html;
        }

        preg_match_all('~<p>(.*?)</p>~is', $html, $m);
        $paragraphs = [];

        foreach ($m[1] as $p) {
            $text = trim(html_entity_decode(preg_replace('~\s*<br\s*/?>\s*~i', "\n", $p), ENT_QUOTES | ENT_HTML5, 'UTF-8'));

            if (strpos($text, '<') !== false) {
                return $html;
            }

            if ($text !== '') {
                $paragraphs[] = $text;
            }
        }

        return implode("\n\n", $paragraphs);
    }

    public static function isSafeHref(string $href): bool
    {
        return preg_match('~^(https?://[^\s<>"]+|mailto:[^\s<>"]+|/(?!/)[^\s<>"]*)$~i', $href) === 1;
    }
}
