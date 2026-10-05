<?php
/**
 * TWIZA Universe — the map of Morocco, as the shop may print it
 * (ADR-331 §7, step 5). Pure: PHP's DOM only.
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  THE OWNER SUPPLIES THE DRAWING; THE SHOP PRINTS IT INLINE.            │
 * │                                                                        │
 * │  An SVG is a document that can carry scripts, event handlers, links   │
 * │  and outside references. What is uploaded is rebuilt from a short     │
 * │  allowlist — shapes, groups, titles, and their geometry and paint —   │
 * │  and nothing else survives: no script, no style, no on*, no href, no  │
 * │  foreignObject, no image, no entity.                                  │
 * │                                                                        │
 * │  A REGION IS FOUND BY ITS CODE, the ISO 3166-2 code the geography     │
 * │  already holds (MA-01 … MA-12): an element whose id, data-region or   │
 * │  data-code reads « MA-01 », « MA01 », « ma-1 »… is that region. What  │
 * │  the file lacks is reported; a map with none of the twelve is refused.│
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Universe\Universe\Domain;

if (!defined('_PS_VERSION_')) {
    exit;
}

final class RegionMapSvg
{
    public const MAX_BYTES = 2097152;

    public const ELEMENTS = ['svg', 'g', 'path', 'polygon', 'polyline', 'rect', 'circle', 'ellipse', 'line', 'title', 'desc'];

    public const ATTRIBUTES = ['id', 'class', 'd', 'points', 'x', 'y', 'width', 'height', 'cx', 'cy', 'r', 'rx', 'ry',
        'x1', 'y1', 'x2', 'y2', 'transform', 'viewbox', 'fill', 'stroke', 'stroke-width', 'stroke-linejoin', 'stroke-linecap',
        'fill-rule', 'clip-rule', 'opacity', 'fill-opacity', 'stroke-opacity', 'data-region', 'data-code', 'data-name',
        'preserveaspectratio', 'version'];

    /** The twelve codes, in order. @return string[] */
    public static function codes(): array
    {
        return array_map(static function (int $n): string {
            return sprintf('MA-%02d', $n);
        }, range(1, 12));
    }

    /**
     * The regions' names as maps spell them in addresses (the kit the owner
     * supplied on 2026-10-05 identifies each region so: « fes-meknes »), and
     * as this shop does (« l-oriental »).
     */
    public const SLUGS = ['tanger-tetouan-al-hoceima' => 1, 'oriental' => 2, 'l-oriental' => 2, 'fes-meknes' => 3,
        'rabat-sale-kenitra' => 4, 'beni-mellal-khenifra' => 5, 'casablanca-settat' => 6, 'marrakech-safi' => 7,
        'draa-tafilalet' => 8, 'souss-massa' => 9, 'guelmim-oued-noun' => 10, 'laayoune-sakia-el-hamra' => 11,
        'dakhla-oued-ed-dahab' => 12];

    /** « MA01 », « ma-1 », « MA-01 », « fes-meknes » → « MA-01 »…; anything else → ''. */
    public static function code(string $raw): string
    {
        $raw = trim($raw);

        if (preg_match('/^MA[-_ ]?0?([1-9]|1[0-2])$/i', $raw, $m) === 1) {
            return sprintf('MA-%02d', (int) $m[1]);
        }

        $slug = strtolower($raw);

        return isset(self::SLUGS[$slug]) ? sprintf('MA-%02d', self::SLUGS[$slug]) : '';
    }

    /**
     * @return array{ok: bool, svg: string, found: string[], missing: string[], error: string}
     *               error is an English message id for the screen
     */
    public static function clean(string $raw): array
    {
        $fail = static function (string $error): array {
            return ['ok' => false, 'svg' => '', 'found' => [], 'missing' => self::codes(), 'error' => $error];
        };

        /* PHP 8 throws on an empty document rather than returning false. */
        if (trim($raw) === '') {
            return $fail('The map must be an SVG drawing.');
        }

        if (strlen($raw) > self::MAX_BYTES) {
            return $fail('The map is larger than 2 MB.');
        }

        /* No DTD, no entity: refused before parsing, so nothing is ever expanded. */
        if (stripos($raw, '<!DOCTYPE') !== false || stripos($raw, '<!ENTITY') !== false) {
            $raw = (string) preg_replace('/<!DOCTYPE[^>\[]*(\[[^\]]*\])?\s*>/is', '', $raw);

            if (stripos($raw, '<!ENTITY') !== false) {
                return $fail('The map must be an SVG drawing.');
            }
        }

        $source = new \DOMDocument();
        $previous = libxml_use_internal_errors(true);
        $loaded = $source->loadXML($raw, LIBXML_NONET | LIBXML_NOBLANKS);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        if (!$loaded || $source->documentElement === null || strtolower($source->documentElement->localName) !== 'svg') {
            return $fail('The map must be an SVG drawing.');
        }

        $out = new \DOMDocument('1.0', 'UTF-8');
        $found = [];
        $root = self::copy($source->documentElement, $out, $found);

        if ($root === null) {
            return $fail('The map must be an SVG drawing.');
        }

        if (!$root->hasAttribute('viewBox')) {
            $w = (float) $root->getAttribute('width');
            $h = (float) $root->getAttribute('height');

            if ($w <= 0 || $h <= 0) {
                return $fail('The map needs a viewBox (or a width and a height).');
            }

            $root->setAttribute('viewBox', '0 0 ' . $w . ' ' . $h);
        }

        /* The page sizes it: the drawing keeps its proportions, never its pixels. */
        $root->removeAttribute('width');
        $root->removeAttribute('height');
        $root->setAttribute('xmlns', 'http://www.w3.org/2000/svg');
        $out->appendChild($root);

        $found = array_values(array_unique($found));
        sort($found);

        if ($found === []) {
            return $fail('No region was found: each region must carry its code (MA-01 to MA-12) as its id.');
        }

        return ['ok' => true, 'svg' => (string) $out->saveXML($root), 'found' => $found,
            'missing' => array_values(array_diff(self::codes(), $found)), 'error' => ''];
    }

    /**
     * A copy of an allowed element with its allowed attributes and allowed
     * children; null for anything else (it is dropped with its content).
     *
     * @param string[] $found
     */
    private static function copy(\DOMElement $node, \DOMDocument $out, array &$found, string &$inherited = ''): ?\DOMElement
    {
        $name = strtolower($node->localName);

        if (!in_array($name, self::ELEMENTS, true)) {
            return null;
        }

        $el = $out->createElement($name === 'viewbox' ? 'viewBox' : $name);

        foreach ($node->attributes as $attribute) {
            $attr = strtolower($attribute->localName);
            $value = trim((string) $attribute->value);

            if (!in_array($attr, self::ATTRIBUTES, true) || $attribute->namespaceURI !== null && $attribute->prefix !== '') {
                continue;
            }

            /* Paint and geometry only: nothing that can point outside or run. */
            if (preg_match('/url\s*\(|javascript:|expression\s*\(|[<>]/i', $value) === 1) {
                continue;
            }

            $el->setAttribute($attr === 'viewbox' ? 'viewBox' : ($attr === 'preserveaspectratio' ? 'preserveAspectRatio' : $attr), $value);
        }

        foreach (['data-region', 'data-code', 'id'] as $key) {
            $code = $el->hasAttribute($key) ? self::code($el->getAttribute($key)) : '';

            if ($code !== '') {
                $el->setAttribute('data-region', $code);
                $found[] = $code;
                $inherited = '';
                break;
            }
        }

        /* A region named by the link that wrapped it: its first shape takes the name. */
        if ($inherited !== '' && !$el->hasAttribute('data-region') && in_array($name, ['g', 'path', 'polygon', 'polyline', 'rect', 'circle', 'ellipse'], true)) {
            $el->setAttribute('data-region', $inherited);
            $found[] = $inherited;
            $inherited = '';
        }

        self::copyChildren($node, $el, $out, $found, $name);

        return $el;
    }

    /**
     * Children of an allowed element. A link (`<a>`) is unwrapped — ready-made
     * maps often wrap each region in one; its shapes are kept, the link is
     * not (the page draws its own).
     *
     * @param string[] $found
     */
    private static function copyChildren(\DOMElement $node, \DOMElement $el, \DOMDocument $out, array &$found, string $name): void
    {
        $inherited = '';

        if ($name === 'a') {
            foreach (['data-region', 'data-code', 'id'] as $key) {
                $inherited = self::code((string) $node->getAttribute($key));

                if ($inherited !== '') {
                    break;
                }
            }
        }

        foreach ($node->childNodes as $child) {
            if ($child instanceof \DOMElement && strtolower($child->localName) === 'a') {
                self::copyChildren($child, $el, $out, $found, 'a');
            } elseif ($child instanceof \DOMElement && $name === 'a' && in_array(strtolower($child->localName), ['title', 'desc'], true)) {
                /* The link's own title goes with the link: the page writes its own. */
                continue;
            } elseif ($child instanceof \DOMElement) {
                $copy = self::copy($child, $out, $found, $inherited);

                if ($copy !== null) {
                    $el->appendChild($copy);
                }
            } elseif ($child instanceof \DOMText && in_array($name, ['title', 'desc'], true)) {
                $el->appendChild($out->createTextNode($child->textContent));
            }
        }
    }
}
