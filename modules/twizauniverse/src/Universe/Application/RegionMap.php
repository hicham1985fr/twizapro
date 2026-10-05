<?php
/**
 * TWIZA Universe — browsing the regions on a map of Morocco (ADR-331 §7,
 * step 5).
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  THE DRAWING IS THE OWNER'S; THE MEANING IS THE SHOP'S.                │
 * │                                                                        │
 * │  The SVG is uploaded in « Pages des lieux », cleaned (RegionMapSvg)   │
 * │  and kept in img/twizauniverse/ — never in the module, which is code.  │
 * │  On the univers page each region of it becomes a link to its page,    │
 * │  titled with its name and counts; a region holding univers is         │
 * │  COLOURED, one without is GREY (§7). The drawing is cleaned again     │
 * │  every time it is read: what reaches a visitor has always just been   │
 * │  through the allowlist.                                               │
 * │                                                                        │
 * │  No map uploaded, no map drawn: the list of regions stays.            │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Universe\Universe\Application;

use Twiza\Universe\Universe\Domain\RegionMapSvg;
use Twiza\Universe\Universe\Infrastructure\HeroImageStore;

if (!defined('_PS_VERSION_')) {
    exit;
}

final class RegionMap
{
    public const FILE = 'map-morocco.svg';

    /**
     * Who drew the map, and under what licence: a drawing from Wikimedia
     * Commons is usually CC BY-SA, which requires the author and the licence
     * beside it. Plain text, and the address it links to.
     */
    public const CFG_CREDIT = 'TS_UNIVERSE_MAP_CREDIT';
    public const CFG_CREDIT_URL = 'TS_UNIVERSE_MAP_CREDIT_URL';

    /** @return array{text: string, url: string} */
    public static function credit(): array
    {
        $url = trim((string) \Configuration::get(self::CFG_CREDIT_URL));

        return ['text' => trim((string) \Configuration::get(self::CFG_CREDIT)),
            'url' => preg_match('~^https://[^\s<>"]+$~i', $url) === 1 ? $url : ''];
    }

    public static function setCredit(string $text, string $url): void
    {
        \Configuration::updateValue(self::CFG_CREDIT, mb_substr(strip_tags(trim($text)), 0, 255));
        \Configuration::updateValue(self::CFG_CREDIT_URL, preg_match('~^https://[^\s<>"]+$~i', trim($url)) === 1 ? trim($url) : '');
    }

    /** @var string */
    private $dir;

    public function __construct(?string $dir = null)
    {
        $this->dir = $dir ?? HeroImageStore::dir();
    }

    public function path(): string
    {
        return rtrim($this->dir, '/') . '/' . self::FILE;
    }

    public function exists(): bool
    {
        return is_file($this->path());
    }

    /** What the stored map holds. @return array{ok: bool, svg: string, found: string[], missing: string[], error: string} */
    public function status(): array
    {
        return $this->exists() ? RegionMapSvg::clean((string) file_get_contents($this->path())) : RegionMapSvg::clean('');
    }

    /**
     * Clean an uploaded drawing and keep it; nothing is kept when it is
     * refused.
     *
     * @return array{ok: bool, svg: string, found: string[], missing: string[], error: string}
     */
    public function store(string $raw): array
    {
        $clean = RegionMapSvg::clean($raw);

        if (!$clean['ok']) {
            return $clean;
        }

        if (!is_dir($this->dir) && !@mkdir($this->dir, 0755, true)) {
            $clean['ok'] = false;
            $clean['error'] = 'The map could not be stored.';

            return $clean;
        }

        if (@file_put_contents($this->path(), $clean['svg'], LOCK_EX) === false) {
            $clean['ok'] = false;
            $clean['error'] = 'The map could not be stored.';

            return $clean;
        }

        @chmod($this->path(), 0644);

        return $clean;
    }

    public function delete(): void
    {
        if ($this->exists()) {
            @unlink($this->path());
        }
    }

    /**
     * The map for the page: every known region a link, coloured or grey.
     *
     * @param array<string, array{name: string, url: string, universes: int, products: int}> $regions by code (MA-01 …)
     * @param array{universes: string, products: string, none: string} $words the title's words, already translated, with %count%
     */
    public function render(array $regions, array $words): string
    {
        $status = $this->status();

        if (!$status['ok']) {
            return '';
        }

        $doc = new \DOMDocument('1.0', 'UTF-8');
        $previous = libxml_use_internal_errors(true);
        $doc->loadXML($status['svg'], LIBXML_NONET);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);
        $svg = $doc->documentElement;

        if ($svg === null) {
            return '';
        }

        $svg->setAttribute('class', 'tw-map__svg');
        $svg->setAttribute('role', 'group');
        $ns = 'http://www.w3.org/2000/svg';
        $xpath = new \DOMXPath($doc);
        $xpath->registerNamespace('s', $ns);

        foreach (iterator_to_array($xpath->query('//*[@data-region]')) as $shape) {
            $code = (string) $shape->getAttribute('data-region');

            if (!isset($regions[$code])) {
                $shape->setAttribute('class', trim($shape->getAttribute('class') . ' tw-map__region is-unknown'));
                continue;
            }

            $r = $regions[$code];
            $on = $r['universes'] > 0;
            $label = $r['name'] . ' — ' . ($on ? str_replace('%count%', (string) $r['universes'], $words['universes']) : $words['none'])
                . ' · ' . str_replace('%count%', (string) $r['products'], $words['products']);

            $shape->setAttribute('class', trim($shape->getAttribute('class') . ' tw-map__region ' . ($on ? 'is-on' : 'is-off')));

            $title = $doc->createElementNS($ns, 'title');
            $title->appendChild($doc->createTextNode($label));
            $shape->insertBefore($title, $shape->firstChild);

            $link = $doc->createElementNS($ns, 'a');
            $link->setAttribute('href', $r['url']);
            $link->setAttribute('aria-label', $label);
            $link->setAttribute('class', 'tw-map__link');
            $link->setAttribute('data-region', $code);
            $link->setAttribute('data-tw-name', $r['name']);
            $link->setAttribute('data-tw-info', substr($label, strlen($r['name']) + strlen(' — ')));
            $shape->parentNode->replaceChild($link, $shape);
            $link->appendChild($shape);
        }

        return (string) $doc->saveXML($svg);
    }
}
