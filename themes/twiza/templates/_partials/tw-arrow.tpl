{**
 * TWIZA Clair — the inline arrow that trails a link or button label.
 *
 * Drawn, not typed. `&rarr;` (U+2192) is outside the unicode-range of the
 * self-hosted Inter subset — which carries ↑ (U+2191) and ↓ (U+2193) but
 * neither → nor ← — and the woff2 does not contain the glyph either, so the
 * character fell through to whatever fallback face the device happened to
 * have: a different typeface than the label it trails, and an empty box
 * wherever no system font covered it. The homepage already draws its arrows
 * (index.tpl `.arr`); this is the same path, for the inline `.ar` spans.
 *
 * The wrapper keeps the `.ar` class: that is what the hover-nudge and the RTL
 * mirror rules in twiza.4.css already target (§ Univers, § Territoires,
 * § usel). Sizing lives beside them, under `.twiza-home .ar`.
 *}
<span class="ar" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M5 12h14M13 6l6 6-6 6"></path></svg></span>
