<?php
/**
 * TWIZA Templates — a template's base text and the product's own words,
 * made into the product's HTML.
 *
 * Both are PLAIN TEXT typed in a textarea: every character is escaped, an
 * empty line starts a paragraph, a single line break stays a line break.
 * The template's text comes first, the product's own after it. Nothing
 * typed can become markup — the product page prints descriptions as HTML.
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Templates\Domain;

if (!defined('_PS_VERSION_')) {
    exit;
}

final class ProductText
{
    /** NULL when there is nothing to write, so the product's field stays as it is. */
    public static function html(?string $base, ?string $own): ?string
    {
        $blocks = [];

        foreach ([$base, $own] as $text) {
            if ($text === null || trim($text) === '') {
                continue;
            }

            foreach (preg_split('~\n\s*\n~u', trim(str_replace("\r\n", "\n", $text))) as $para) {
                $para = trim($para);

                if ($para !== '') {
                    $blocks[] = '<p>' . nl2br(htmlspecialchars($para, ENT_QUOTES | ENT_HTML5, 'UTF-8'), false) . '</p>';
                }
            }
        }

        return $blocks === [] ? null : implode("\n", $blocks);
    }
}
