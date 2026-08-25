# TWIZA Clair — PrestaShop Theme · Continuation Handoff

> Paste this into a new session to continue exactly where we left off.
> It is self-contained: environment, what's built, gotchas, how to test, and what's next.

---

## 0. TL;DR
We're building **`themes/twiza`**, a **child theme of `classic`** for a live-ish **dev** PrestaShop **8.2.0** site (twiza.pro), reproducing a hi-fi design ("TWIZA Clair" — Moroccan artisan/coop marketplace, cream/orange/green, Playfair Display + Inter). Homepage, header/footer, real products, menu, inner-page brand skin, self-hosted fonts, and two module-compat fixes are **done**. **RTL/Arabic** is done at the layout level too (2026-08-06 — see the RTL entry below; what remains there is translation of BO content, not layout). The live active theme is twiza (we activated it during testing — site is a dev server).

---
## ▶ THE SEVEN DOCUMENTS — remaining-work ledger (re-verified 2026-08-19)

Seven `.docx` in `shots/`: **four briefs dated 13 August 2026** and **three policy documents
dated 18 August**. Read them with `unzip -p shots/<f>.docx word/document.xml` — there is **no
python3, pandoc or libreoffice on this host**. Each brief carries a reference mockup under
`word/media/`, worth extracting before starting the section it illustrates.

**All seven are closed.** What remains is under « Order of work » below: one back-office
value, one operations decision, and three things nobody has asked for.

**How this ledger was verified (2026-08-16):** every item below was checked against the
source `.docx` *and* against the tree or the live HTML — `curl` on `/fr/2-accueil` and on a
product page, `find` over `themes/twiza/templates`, and greps of `twiza.4.css`. It is not a
transcription of an earlier status list; three items that older ledgers called "not started"
turned out to be shipped or half-shipped. **Anything below marked "not re-verified" is the
brief's own finding**, kept because the account area is login-gated and this pass would not
create an account or place an order on a live shop to see it.

### 1. `TWIZA_Remarques_Politiques_Checkout_v4` — ✅ CLOSED (5/5)
The COD quick-order 500, « Continuer mes achats » → Marketplace, the three policy rows
clickable across their whole surface with hover (plus the new CMS 15 « Politique de
sécurité »), the header heart opening the favourites drawer, and the card hearts actually
saving. Nothing owed.

**Verified live 2026-08-16:** the product page renders all three reassurance rows as real
`<a class="br-row br-row--link">` to **three distinct** CMS pages — `15-politique-de-securite`,
`1-Livraison`, `9-politique-retour-remboursement` (no generic destination, which the brief
names explicitly) — from the override at
`themes/twiza/modules/blockreassurance/views/templates/hook/displayBlockProduct.tpl`. The
drawer ships on the listing (`#tw-fav` panel + backdrop + `#tw-fav-open` opener, bound in
`custom.4.js`) and every card carries a `button.wish[data-wish]`. « Continuer mes achats »
resolves through `getCategoryLink(Configuration::get('PS_HOME_CATEGORY'))` in
`quickorder/controllers/front/success.php` — the Marketplace, read from config, not
hardcoded as 2. The 500 itself is **not re-testable here**: placing an order on twiza.pro
fires real WhatsApp notifiers, so it stays verified by its fix commits only.

### 2. `TWIZA_Ameliorations_Design_Marketplace` — ✅ CLOSED (12/12, 2026-08-19)
On `/fr/2-accueil` and `/ar/2-accueil`. The five items this ledger carried as open or
part-done were finished on 2026-08-19 and verified in the rendered HTML of **both**
languages; the seven already shipped were re-checked at the same time and still hold
(12 cards, 12 hearts, 3-up grid, struck old prices, promo badges, hover, art direction).

**1. Bannière** — height cut from `clamp(230px,24vw,320px)` to `clamp(168px,17vw,232px)`
(mobile `clamp(200px,44vw,280px)` → `clamp(148px,30vw,200px)`), so the band reads wide and
short as the mockup does. The accroche was never a template gap: `category-header.tpl`
always had the slot and **the category description was empty in BO**. It now holds
« Découvrez des créations authentiques faites main par nos artisans et coopératives
partenaires. » in FR and its AR counterpart — edit at BO ▸ Catalogue ▸ Catégories ▸
Marketplace, not in the theme.

**2. Filtres** — `themes/twiza/modules/ps_facetedsearch/views/templates/front/catalog/facets.tpl`.
⚠ The override that matters is the **module's** template, not classic's
`catalog/_partials/facets.tpl`: ps_facetedsearch renders its own file and iterates
`$displayedFacets` (classic's iterates `$facets`), so a theme `_partials/facets.tpl` is
never reached on this shop — the first attempt at this item was written there and rendered
nothing. One panel head (« Filtres » / « عوامل التصفية ») carries « Réinitialiser » at the
far end; it is a real clear-all button when a filter is active and an inert muted span when
none is, so the control never shifts position. Facet titles print once instead of twice
(classic printed a `hidden-sm-down` copy plus a mobile copy — that is what made the panel
tall). The four facets are untouched (Catégories, Disponibilité, Sélections, Prix), and the
module's own hooks are preserved verbatim: `#search_filters`, `data-type` / `data-name`,
`facet_{id}`, `js-search-link`, and the whole `faceted-slider` block with its
`data-slider-*` attributes. Verified: filtering still narrows the listing (934 → 911
créations on « Catégories · Art du Maroc ») and the active-filter chips still render.

**3. Doublon de navigation** — removed via an **empty** `ps_categorytree` hook template at
`themes/twiza/modules/ps_categorytree/views/templates/hook/ps_categorytree.tpl`, not by
unhooking the module. The removal therefore travels with the theme and is one file deletion
away from being undone; BO ▸ Design ▸ Positions still lists the module on `displayLeftColumn`.

**4. Sous-catégories** — now horizontal rows: square thumbnail, then name + short
description, arrow pinned at the end; two per row on desktop, one below 560px. The
description is the native category description, `strip_tags`-ed and truncated to 95 chars,
so a category without one simply renders without it and the row keeps its shape.
**Art du Maroc (186) had no description in either language** and got one. A pre-existing
typo surfaced when the descriptions became visible: Art du Métal's Arabic text began
« كتشفوا » (missing alif) — fixed in the DB.

**5. Barre de contrôle** — `themes/twiza/templates/catalog/_partials/products-top.tpl`.
The count reads « N créations » / « N إبداعاً », the unit the brief and the mockup both use,
not classic's « Il y a N produits. ». « Afficher les filtres » renders at **every**
breakpoint, and **the boundary between the two mechanisms is 768px, not 992** — corrected
2026-08-19 after a probe found the button dead between 768 and 991. Classic binds the same
button to its own drawer, but it does so by toggling `hidden-sm-down`, which stops biting at
768px; guarding `filterToggle()` at 992 left a band where our handler declined and classic's
class toggle did nothing. Below 768px classic's drawer owns the button and the theme stays
out of the way; from 768px up `filterToggle()` in `custom.4.js` toggles `body.tw-filters-off`,
which hides `#left-column` and lets `#content-wrapper` run full width. The label follows the
state **and the viewport** (« Afficher » ⇄ « Masquer »), so it never offers to hide something
already hidden, and a resize back below the breakpoint clears the class so the two mechanisms
cannot strand each other.

**Measured at five widths** (`probe-filters.mjs`, untracked at root), reading
`#search_filters_wrapper` — not `#left-column`, which is `col-xs-12` and stays full-width even
when its inner wrapper is hidden, so measuring it reports a visible sidebar that is not there:

| width | at rest | after the click |
|---|---|---|
| 1440 / 900 / 800 | filters shown, « Masquer les filtres » | filters hidden, content full width, « Afficher les filtres » |
| 600 / 390 | filters hidden, « Afficher les filtres » | classic's drawer: filters shown, `#content-wrapper` hidden |

**Deliberately not built:** the mockup's orange « Voir les résultats » button at the foot of
the filter panel. Filters apply on click, so the button would be a no-op; item 2's text asks
only for compactness, legibility, « Réinitialiser » and the four facets. Say the word if it
is wanted as a mobile-only "apply and close".
### 3. `TWIZA_Modifications_UX_Compte_Client_13_Aout_2026` — ✅ 8 of 8 sections closed (2026-08-19), one BO value owed

Worked through on 2026-08-19. Everything below was verified against the live shop as a
throwaway probe customer (`php probe-fav-setup.php up` … `down`, no order ever placed),
and the probe scripts are `probe-reorder.php`, `probe-orderdetail.php`,
`probe-rgpdpdf.php`, `shot-acct.mjs`, `shot-avoirs.mjs` (untracked, root).

| § | Item | State |
|---|---|---|
| 3 · 4 · 8 | « Commander à nouveau » → panier (❌ Prioritaire) | ✅ `override/controllers/front/OrderController.php` |
| 1 | Dashboard: six cards, FR/AR labels, CTA Marketplace, RGPD séparé | ✅ `themes/twiza/templates/customer/my-account.tpl` |
| 5 | « Mes avoirs »: état vide + CTA | ✅ `customer/order-slip.tpl` + `_partials/tw-empty.tpl` |
| 4 | Double affichage du suivi | ✅ `customer/order-detail.tpl` |
| 2 | Texte CGV anglais / newsletter précochée | ✅ traduit · ⚠ pré-cochage non reproduit |
| 6 | Export CSV à tester | ✅ testé, il fonctionne |
| 7 | Export PDF — six points | ✅ 5 sur 6 · ⏳ 7d bloqué sur un numéro |

**§3/§4/§8 — the reorder.** PrestaShop duplicates the order's cart and redirects to
`controller=order`, which on this shop is the address step. The override intercepts
`submitReorder`, keeps core's duplication verbatim (ownership check included) and redirects
to the cart. It also **consumes the parameter**, or `OrderControllerCore::postProcess()`
would duplicate the cart a second time and stack the same error twice. `thecheckout` carries
its own reorder handler and is **inactive** (`ps_module.active = 0`); switching it on needs
the same change. Overrides required `var/cache/prod/class_index.php` to be deleted once.
*Verified:* 30 assertions — the class index points at the override, the destination URL is a
live cart page in FR and AR, a real order's cart duplicates with identical lines and is
rolled back leaving the shop with exactly as many carts as before, and a refused reorder
records one error, not two. **Not verified by clicking:** the success path end to end, which
would need an order owned by a throwaway customer — this shop does not get test orders.

**§1 — the dashboard.** Classic's seven bare links (two still English, « My wishlists »
leading to blockwishlist's Vue page that this theme never boots) are replaced by the
mockup's six cards. « Mes favoris » is a **button** that opens the favourites drawer, so
`favorites()` in `custom.4.js` now binds openers by delegation (`#tw-fav-open,
[data-fav-open]`). `displayCustomerAccount` is still called: the two anchors we render
ourselves are stripped out of its output and anything else a module adds still prints below
the grid — `twizasolidarity` also sits on that hook and printed nothing for this customer.
The RGPD row's href is pulled out of the hook's own output, so an uninstalled psgdpr takes
the row with it. The mockup's still-life is not in the repo; the hero halo carries the
khatem instead, and the greeting's 👋 is drawn because an emoji is a font the shop does not
ship. Shots: `shots/acct-{fr,ar}-{1440,390}.png`.

**§2 — identity.** The English « I agree to the terms and conditions and the privacy
policy » was **not a template string**: psgdpr stores the consent text per language in
`PSGDPR_CREATION_FORM` / `PSGDPR_CUSTOMER_FORM`, and all six values held the English preset.
FR and AR now hold « J'accepte les conditions générales et la politique de confidentialité »
and « أوافق على الشروط العامة وسياسة الخصوصية » — **a configuration change, not code**; edit
at BO ▸ RGPD ▸ Consentement. The **newsletter pre-check did not reproduce**: the registration
form renders `<input name="newsletter" type="checkbox" value="1">` with no `checked`, and the
identity page shows the customer's own stored value, which is what it should do. If the
owner saw it ticked, it was a customer who had subscribed — say so and it will be re-opened.

**§6 — the CSV. ✅ CLOSED 2026-08-19.** It downloaded as `personalData-YYYY-MM-DD.csv` and
was **UTF-16LE with a hand-written BOM, tab-separated**, sent under two contradictory
`Content-Type` headers of which only the second (`application/x-msexcel`) survived. Excel
opened it; a text editor, a script, Google Sheets or anything else trusting the `.csv`
extension got mojibake or a single column. It is now **UTF-8 with a BOM, semicolon-separated,
`text/csv`** — semicolon and not comma because Excel under an fr/ar locale splits on «;».

Two language defects went with it. The Arabic catalogue added the day before covered the
account page and the PDF and **named the CSV's own labels as not yet covered**: all 48 are
in `ar.php` now, reusing the PDF's wording so the two exports of the same data do not name it
differently. And the module's **own `fr.php` carried only 46 of the 48** — « Phone(s) » and
« Product(s) still in cart » had no key at all, so a French file printed two English column
heads. Both catalogues are at 48/48.

`exportDataToCsv()` now only sends; `buildCsv()` returns the string, which is what made the
export assertable at all. **`probe-rgpdcsv.php`** (untracked, root) builds it for a customer
who already exists and asserts 13 things — no NUL bytes, valid UTF-8, «;» present and tabs
gone, every line parses as CSV, no cell of the Arabic file is an untranslated English label,
both catalogues complete. `php probe-rgpdcsv.php write` also drops
`shots/rgpd-export-{fr,ar}.csv` to look at.

⚠ **Two traps if you run it again.** `Db::getValue()` appends its own `LIMIT 1`, so a query
that already carries one dies with a syntax error — and because `buildCsv()` writes through
`ob_start()`, the fatal is swallowed with the buffer and the script just exits 255 in
silence; the probe registers a shutdown handler for exactly that. And the export asks every
module for its share through `actionExportGDPRData`, where `productcomments` resolves a
Symfony service: `Module::get()` returns `false` with no container booted and the hook fatals
on a bool. The probe boots `AppKernel` first. A web request always has a container, so this
is a CLI artefact, not a defect in the export.

**§7 — the PDF.** (a) the status prefix was already fixed at the source and the PDF reads the
state name from the DB. (b) « Quick Order (COD) » and « Paiement comptant à la livraison
(Cash on delivery) » both print « Paiement à la livraison »; the order rows are historical
record and are untouched. (c) « Non renseignée » / « Non renseigné ». (e) the document takes
the shop's palette, its own header and footer — the invoice and the delivery slip keep
theirs — and the Arabic header no longer draws the logo half off the page. (f) `white-space:
nowrap` was set on **every** cell, so long messages and referrer URLs were cut at the page
edge; that is gone, and the connections table writes « — » where it knows nothing.
**Also fixed in passing:** « 1 / 2 » printed as two empty boxes at the foot of *every* PDF
this shop produces — `pdf/pagination.tpl` writes TCPDF's page-group aliases, which a unicode
font needs wrapped in a second pair of braces. The invoice and delivery slip share that
footer and **could not be re-rendered from the CLI** (they need the Symfony container):
eyeball one from the back office. Shots: `shots/rgpd-pdf-{fr,ar}*.png` (Ghostscript is on
this host; `pdftoppm` is not, and headless Chromium renders PDFs blank).

**Arabic, while in there:** psgdpr shipped no `ar.php` at all, so on a shop whose default
language is Arabic the RGPD page and the export spoke English. 70 strings added — the
account page and every label the PDF prints. **Still English in Arabic:** the CSV export's
own labels and the back-office tabs.

#### Open on this brief

1. **§7d — the support number.** The PDF footer prints `PS_SHOP_PHONE`, still the mobile
   `+212 666-706674`. The brief asks for **STATION A's official landline**, which nobody has
   given us. One BO value (Paramètres de la boutique ▸ Coordonnées) changes it for the PDF,
   the invoice and the delivery slip at once.
2. **Order-state prefixes.** State 13 is clean, but customers still read « 1 Confirmée »,
   « 2 En cours de préparation », « 3 En cours de livraison » (states 2, 3, 4, 8, 9, 11, 12)
   — the back office's sorting prefixes, on the customer's own order. Renaming them is an
   operations decision (the prefixes are how the BO list sorts) and would need re-baselining
   in `twizasolidarity`'s `OrderStateOutcomeMap`, so it is **not done**. States 14–23, 30 and
   31 also have no Arabic name at all — they show French to Arabic customers.
3. ~~**« Mes bons de réduction »** still answers an empty account with classic's grey alert.~~
   ✅ **CLOSED 2026-08-24** — `themes/twiza/templates/customer/discount.tpl`, the §5 partial
   as-is with its `voucher` glyph. The brief only asked for avoirs; this was its twin.
### 4. `TWIZA_Formulaire_Devenir_Partenaire_Redirection` — ✅ CLOSED (2026-08-16)
Superseded ledgers still call this one "not started" — it is not. `/devenir-partenaire` is a
real page (`modules/twizacontent/controllers/front/partner.php` + the `moduleRoutes` entry),
and **`footer.tpl:86` now resolves through `getModuleLink('twizacontent','partner')`**, not
the contact form. « Notre modèle » §9's path card was rewired the same round, FR + AR.

**Left open on purpose, outside this brief:** there is no back-office screen listing the
submitted requests (they arrive by mail), and « Voir notre impact en détail » on « Notre
modèle » still points at the contact form. Its neighbour no longer does — re-checked
2026-08-19, that CTA now reads « Devenir partenaire » and resolves to
`/fr/devenir-partenaire`.

### 5–7. The three policy `.docx` (18 August 2026) — ✅ CLOSED
`Politique_de_livraison_TWIZA`, `Politique_retour_echange_remboursement_TWIZA` and
`Politique_de_securite_twiza_ma` in `shots/`, live on **CMS 1 / 9 / 15** in FR and AR.

**They go in verbatim.** The first pass "adapted" them to today's `ps_configuration` — cut
international delivery and international returns, rewrote the shipping-fee section as
« livraison offerte », replaced online payments with cash-on-delivery — and was corrected:
*« I want the same content on the docx to be implemented. »* « Adapter au contenu des pages
existantes » meant fit the text onto the CMS pages that already exist, not rewrite the
substance. A policy page may describe a capability not switched on yet; which parts are
premature is the owner's call. Fill only the obvious blanks (`[Numéro de contact]`, dead
`support@` addresses) with real values, and report config mismatches as notes.

**Re-verified 2026-08-19** by diffing each document's text against the rendered page:
« 11. Livraison internationale », « 14. Commandes internationales », « 7 jours calendaires »,
« 2 à 10 jours ouvrables » and the whole online-payment section are all present, so the
verbatim correction did ship. One residue was found and fixed the same day — the security
page's heading 2 read « Des paiements sécurisés » where the document says « Des paiements
**en ligne** sécurisés »; its body was already verbatim. AR followed: « أداءات مؤمَّنة » →
« أداءات إلكترونية مؤمَّنة », matching the « الأداءات الإلكترونية » the body already used.
**That text lives in the DB, not in the theme** — there is no commit for it.

### Order of work
**All seven documents are worked through (2026-08-19).** The three policy `.docx` of 18
August are live verbatim on CMS 1 / 9 / 15 in FR and AR; brief 3 §6 was closed the same day.
What is left is not a document, it is a short list of decisions and one number:

1. **STATION A's landline** (brief 3 §7d) — one BO value, and the PDF, the invoice and the
   delivery slip all pick it up. The only item of any brief still owed a fix.
2. **The order-state names customers read**, which are worse than the earlier ledger said.
   Brief 3 §3 asked only that « 0-Nouvelle commande » lose its prefix, and it did — but of
   the **15 states that orders on this shop actually carry, 12 still show a back-office
   sorting label**: « 1 Appel 1 NA » (71 orders), « 1 Annulée - Raison Valable » (97),
   « 2 Ramassé » (40), « 3 Annulée – Pas de réponse » (43), « Términée » (59, misspelt).
   **13 states have no Arabic name at all** — the AR column simply repeats the French, which
   is why an Arabic order reads « بإنتظار المصادقة على الدفع عند الإستلام » where the French
   one reads « Nouvelle commande ». Renaming changes how the back office sorts, so it is an
   operations decision, not a build. Query it with `qb0j_order_state_lang` joined to
   `qb0j_orders.current_state`.
3. ~~**« Mes bons de réduction »** can take the §5 empty state as it stands.~~ ✅ **CLOSED
   2026-08-24** (`4a58f12f`). `customer/discount.tpl` is now the theme's, built as the sibling
   of `order-slip.tpl`; `tw-empty.tpl` already shipped the `voucher` glyph for it. Verified
   signed in as a throwaway probe customer, FR+AR, no order placed.
4. ~~**« Voir notre impact en détail »** on Notre modèle resolves to `/nous-contacter`.~~
   ✅ **CLOSED 2026-08-24** (`a4cc1385`). Both §7 and §8 are off the contact form:
   « Découvrir nos partenaires » scrolls to `#partenaires`, the named cards already on
   that section, and « Voir notre impact en détail » opens the **Territoires hub (CMS 14)**
   — user's call, taken because **there is no impact page on this shop** (CMS runs 1–16)
   and the hub plus the two territory pages are the closest thing to the subtitle's
   « nos résultats, nos histoires ». `$uImpact` in `notre-modele.tpl` is the one line to
   repoint if a real impact page is ever built. `$uContact` stays assigned but unrendered.
5. Brief 2's deliberate non-goal, if it is ever wanted: the mockup's orange « Voir les
   résultats » button as a mobile-only "apply and close".

Everything front-office is FR **and** AR — translate in the same phase as the string, never
after.

---

## ▶ FULL AUDIT — FR/AR × desktop/mobile (2026-08-08)
**Coverage:** 8 pages (home · category · product · notre-modèle · khémisset · bejaâd · nos-univers · panier) × FR/AR × 1440/390 = **32 page loads**, plus an interaction pass over hovers and every overlay, plus 22 screenshots in `shots/audit/`. Harnesses: `audit-pages.mjs`, `audit-interact.mjs`, `audit-interact2.mjs`, `audit-verify.mjs`, `audit-shots.mjs` (untracked, root).

**Clean — measured, not eyeballed**
- **0** console errors, **0** JS page errors, **0** failed requests across all 32 loads. All HTTP 200.
- **0** broken images anywhere (35 on home, 26 product, 23 khémisset, 22 univers, 21 modèle, 14 bejaâd, 13 category, 2 panier).
- **No horizontal scroll on any page** (`window.scrollTo(400,0)` leaves `scrollX` at 0 everywhere). The 8px `body.scrollWidth − body.clientWidth` on home + the 4 CMS pages is the **intended full-bleed breakout**, not drift.
- RTL: `direction:rtl` + `.lang-rtl` on every AR page, Cairo loads for AR / Inter for FR, header and footer both fully mirrored (logo right, nav RTL, actions left, search icon flipped, newsletter button at the RTL-correct end).
- Logo present and loading on every page (85×36 in `.tw-brand`).
- Language switcher FR/AR in both viewports with correct hrefs. EN is `active=0` in the DB, so its absence is correct.
- Mobile drawer opens (375×525, 96% of viewport, 8 links) and closes on the second tap, both languages.
- Quickview modal styled, on-screen and direction-correct at **both** 1440 and 390 — the `1d381fa8` stylesheet fix holds on mobile too.
- Add-to-cart dialog: opens, totals right, badge increments, and the stack is correct — header `z:1000`, backdrop `z:10040`, backdrop covers the header.
- Card hover scales the image 1.056 **inside** the card; the root box does not move, so no layout shift.

**Findings — 3, all minor · ALL THREE FIXED 2026-08-08**
1. ~~**Cart preview clips off the left edge at narrow widths, FR only.**~~ The panel is a fixed 320px; at a 390px viewport it landed at `left:-11`. AR escaped it because its button sits at the other end (`left:66 → right:386`) — which is why the RTL pass never caught it. **Fixed in `ccc19005`:** below 480px the panel anchors to the viewport (`position:fixed; inset-inline:12px`) instead of the button. `fixed` rather than making `.tw-cart` static, because `.tw-cart-badge` is positioned against `.tw-cart` and needs its containing block; the `::after` hover bridge follows the panel. Verified at 320/360/390/414/479/480/560 in both languages: every width fits, no horizontal scroll, ≥480px untouched, hover survives the icon→panel travel.
2. ~~**The mobile drawer does not lock body scroll.**~~ **Fixed in `61b36bc5`:** `mobileMenu()` mirrors the open state onto `<html>` as `tw-menu-lock` and the CSS sets `overflow:hidden` on **html AND body** — html alone leaves body scrollable in this layout. All three paths that change `menu-open` route through one `sync()`, including a new resize guard that releases the lock past 1080px, where the burger disappears and a stale lock would freeze a desktop page.
3. ~~**Two drawer links under 32px tall.**~~ They were the language buttons, 35×26 and 37×26, beneath nav links of 375×53. **Fixed in `31f0c5e5`:** now 56×44, scoped to `.tw-nav__lang` so the desktop pill in `.tw-actions` keeps its 42×29 mouse target.

**Regression pass after the three fixes:** `audit-pages.mjs` re-run and diffed field-by-field against the pre-fix baseline — **0 changed fields** across all 32 rows, still 0 console errors and 0 broken images. Screenshots recaptured.

**Cosmetic:** the empty-cart preview renders a « Livraison » label with no value beside it (`shots/audit/cartpreview-fr-desktop.png`).

**Investigated and CLEARED — do not re-file these**
- `.uprod` cards reported ~600px of overflow on `nos-univers`: they sit inside `.usel__track`, an `overflow-x:auto` rail (`scrollW 1712 / clientW 998`). Working as designed.
- Product pages have **no `<header>` element at all**: `landingpagecod` (active) hides site chrome on `php_self === 'product'` and injects its own `#lp-mini-header`. Deliberate, not a missing logo.
- Tofu boxes in product copy in the screenshots: **the headless browser has no emoji font**. The user's own screenshots render the same glyphs correctly. Never file this from a probe shot.
- The header looking undimmed behind the add-to-cart modal: that bright strip is the modal's own panel, measured, not an undimmed header.

**⚠ NOT verifiable headless:** the `--sbw` first-paint path from `5cd8de31` cannot be exercised here — headless Chromium uses overlay scrollbars, so `window.innerWidth − clientWidth` is **always 0** and `--sbw` stays `0px`; `--disable-features=OverlayScrollbars` does not change it. The arithmetic was verified by **injecting** values instead: at `--sbw:15px` the hero becomes exactly 1425px wide at `left:0`, at `17px` it becomes 1423px. Correct. Confirmation under a real desktop scrollbar is still owed.

---

## ▶ BO COVERAGE, MEASURED — and the footer becomes editable (2026-08-08)
Commits `79dcd13c` (the module) · `0c868713` (the theme override). **The field counts below were measured by reflection against the live install, not read off an older note** — an earlier audit was interrupted before it was written up and the numbers that survived it had the labels shifted by one row (a territoire's 44/5 was sitting on the Notre-modèle line). Treat any count in this document that is not in this table as unverified.

| Tab (`BO ▸ Apparence ▸ Twiza — Contenu`) | scalars | repeatables | image slots | stored FR / AR |
|---|---|---|---|---|
| Accueil | 124 | 5 | 16 | 8.8 kB / 10.0 kB |
| Notre modèle (CMS 10) | 57 | 10 | 15 | 5.6 kB / 6.2 kB — **ignored, see below** |
| Nos univers (CMS 13) | 37 | 4 | 6 | 5.0 kB / 5.7 kB |
| Territoire · Khémisset (CMS 11) | 44 | 5 | 21 | 5.5 kB / 6.3 kB |
| Territoire · Bejaâd (CMS 12) | 44 | 5 | 18 | 7.8 kB / 9.1 kB |
| **Pied de page** (new) | 18 | 0 | 0 | none yet |
| **Pages & catégories** (new, 2026-08-25) | — | — | — | 14 id fields, not copy, plus the « Créer les pages manquantes » installer — see `▶ PORTABILITY` |

**⚠ « NOTRE MODÈLE » IS WIRED BUT DISCONNECTED.** `modelStored()` returns `null` for FR *and* AR and `modelImgMap()` returns `[]` — neither stored record carries a `_v`, so the stamp reads them as generation 1 against `MODEL_SCHEMA_V = 2` and ignores them. That is the guard working: it is what stops the old seven-section copy landing on the nine-section page. But the consequence is that the most heavily wired page on the site serves **pure template defaults**, and all 15 uploaded images — including the six mismatched partner logos — are suppressed. **It stays that way until someone opens the tab and saves once per language.** Nothing is lost; the old record still sits in `configuration_lang`.

**The footer is now the sixth surface.** Eighteen strings per language, five groups, no images and no repeatables. Three things worth copying to the next one:
- **`footerDefaults()` is GENERATED from the template's `$F` dicts, never retyped**, and the generator asserted both languages equal key-for-key and value-for-value before shipping. The two drifting apart is what broke the model editor the first time.
- **`FOOTER_SCHEMA_V` ships in v1** rather than being bolted on after a painful re-cut, and `getFooterContent()` drops unknown keys so a hand-edited record cannot reach the template.
- **⚠ `hookActionFrontControllerSetMedia` NO LONGER RETURNS after assigning a page.** It used to `return` in each branch, which made anything global unreachable — the footer renders on *every* controller. It now builds `['footer' => …]` first and adds the page keys to it. **Anything site-wide added later goes in that base array, not in a branch.**
- **LABELS ONLY.** Every footer destination stays in the template (`getCMSLink(2)`, the cooperativemaker link, the `#anchors`) — a CMS id typed into a text field is a 404 nobody notices.

**Two traps that cost time here, both about verifying rather than writing:**
- **`Configuration::get()` does not see its own write in the same process.** The round-trip check reported the save had failed and the stamp was missing; both were stale cache reads. A second process showed `_v=1` and the marker live. **Verify a config write from a fresh process or you will "fix" a bug that is not there.**
- **`getUniversContent()` throws `ContainerNotFoundException` under PHP CLI** (it needs the kernel), and an uncaught throw dies *silently* inside PrestaShop's output buffer. Two diagnostic scripts printed nothing at all before this was spotted. Wrap CLI probes in try/catch and `ob_end_clean()` first.

**Still not editable, by decision:** the nine legal CMS pages (already editable in PrestaShop's own CMS editor — a second editor would just go stale) · catalog / product / cart / checkout / search copy (PrestaShop *translations*, not content) · the header, which needs nothing: its only strings are four `{l s=}` calls and the nav comes from `{widget name='ps_mainmenu'}`, already BO-editable. **The dynamic builder is installed with zero pages** — unused.

---

## ▶ NOS UNIVERS — the « sélection » rails lost their scrollbar (2026-08-08)
Commits `941a2d69` (the flow steps) · `56b78a3e` (the rail buttons). Files: `templates/cms/_pages/notre-univers.tpl`, `.twiza-univers .usel__*` / `.uflow__step` in `twiza.4.css`, `selRails()` in `custom.4.js`.

The two product rails on CMS 13 were **the only horizontal scrollbars left on the site** — `probe-scrollers.mjs` sweeps twelve pages at two widths and found nothing else. A bar under a row of cards reads as a rendering fault rather than an invitation, so the track hides it (`scrollbar-width:none` + the `::-webkit-scrollbar` twin) and two round chevron buttons hanging off the rail edges take its place. Points worth keeping:

- **The step is measured, not a constant.** Each click advances by *whole cards* — `floor(clientWidth / (cardWidth + gap))`, at least one — so it always lands on a card edge and agrees with the rail's own `scroll-snap-type:x mandatory`. A fixed pixel step fights the snap and the rail visibly jerks back.
- **⚠ `scrollLeft` COUNTS DOWN INTO NEGATIVE NUMBERS UNDER `direction:rtl`.** Chrome, Firefox and Safari all agree on this now, but it means `pos <= 1` never fires on the Arabic page if you read the raw value. The end-detection reads `Math.abs(scrollLeft)` and the step is signed by the computed direction. The chevrons flip with `scaleX(-1)` under `body.lang-rtl` so they point along the reading order, which puts « suivant » at the LEFT edge in Arabic — that is correct, not a mirror bug.
- **The buttons are painted only once the script has wired them** (`.usel__rail.is-ready`), and `sync()` removes the class again if the rail turns out not to overflow. Nothing dead is ever on screen. They are `<button>`s, so `#main a:hover` cannot reach them — no `#main` rule needed for once.
- **The rail keeps its own `tabindex="0"` + `role="group"`**, so hiding the bar costs no keyboard access.
- **⚠ Re-sync on image load.** The cards carry lazy `<img>`s, so `scrollWidth` grows *after* first paint; without the per-image `load` listener the next button starts out disabled on a rail that is in fact scrollable.
- Below 1080 the buttons move **inside** the rail (`inset-inline-start:6px`) — hanging off the edge, they would clip on a 390 viewport.
- Same round: `.uflow__step` became a four-row grid so the four « un territoire → un univers » photographs start on the same line whatever the length of the copy above them.

**Probes added** (project root, untracked): `probe-usel.mjs <fr|ar> [width]` clicks each rail end to end and back and asserts the disabled states, the absent bar and the document width; `probe-scrollers.mjs <lang> [w1,w2]` lists every element on the site rendering its own horizontal scrollbar. **Verified FR+AR × 1440/390:** both rails travel and return, buttons disable correctly, `scrollbar=0px`, no page scrolls sideways, 0 console errors.

---

## ▶ HOVER + MOBILE PASS (2026-08-07)
Commits `91497996` (the CTA) · `4a549b0d` (the restacked rules) · `e2425e76` (the banner titles).

**⚠ `#main a:hover{color:var(--accent-deep)}` HAS NOW BITTEN FIVE TIMES.** Classic sets it at specificity (1,1,1); every `.tw-*`/`.twiza-*` colour is two classes and loses. **Any element that is itself an `<a>` and paints its own background or holds white type needs an `#main`-prefixed hover rule**, or the label turns deep-orange — which, on a band whose hover background IS deep-orange, means the text vanishes into the fill. Casualties so far: the hero button, the promo pill, the cart promo, §3's « Faire de mon prochain achat une opportunité », and the homepage banner titles. Write the rule when you write the component; do not wait to notice it.

**⚠ A DIVIDER DRAWN WITH `li + li` FOLLOWS THE GRID WHEN IT RESTACKS.** The `.mchange__grid`/`.mcols`/`.mfigures`/`.mpaths` column hairlines fell to the start of a row on two columns, and on one column indented every item but the first. The reset in the ≤1080 block had been there all along and had never worked: it named `li` where the rule is drawn on `li + li`, one component short, so it lost silently — present, served, matching, doing nothing. **Reset a divider in the same selector shape that drew it.** `:first-child` outranks a bare `li` reset too, so lists that zero their first inset must be named again.

**⚠ A BARE TYPE SELECTOR OUTRANKS A SIBLING'S CLASS RULE.** (Commit `e79c50ff`, §4's stat panel.) `.twiza-model .mpanel__row span{display:block}` was written for the caption under each number, but it matched the icon `<span class="mpanel__ic">` too — and at (0,2,1) it beat `.twiza-model .mpanel__ic` at (0,2,0), so `display:block` overrode the icon's `display:flex` and every glyph fell to the top-left of its ring instead of centring in it. **A descendant rule ending in a bare element name is a wildcard over that container; name the branch you mean** (`> div span`) whenever a sibling in the same box carries its own class rule. Third specificity trap on this page after `#main a:hover` and the `li + li` resets — when a rule "isn't applying", diff the two weights before touching the value.

**Probes added** (project root, untracked): `probe-modelhover.mjs <lang> <width> [path] [scope]` hovers every link/button and compares label against fill — **it reads background *colour* only, so anything over a photograph reads white-on-white and flags falsely; confirm those with a screenshot.** `probe-li.mjs <width> [lang]` reports each row's inset and divider and flags one that has fallen to a row start. `probe-ph.mjs <lang>` checks every image actually loaded.

**⚠ TWO SCREENSHOT ARTEFACTS THAT LOOK LIKE BUGS AND ARE NOT.** A lazy `<img>` that has not loaded paints its `alt`, and on this server the fallback generic sans-serif is a Type 1 face headless Chromium cannot rasterise — so a section shot fired too early shows **tofu boxes inside the placeholder cards**. Nothing is wrong; the real browser paints the art. And a scroll loop bounded by `document.body.scrollHeight` stops short of the document's own, so the **last sections' images never load and report broken** — bound it with `documentElement.scrollHeight`.

**Verified:** FR+AR × 390/768/1440 — 0 flagged hovers, 0 overflow, 0 console errors, every image loading, `rtl-audit.mjs` clean on all 17 pages and `probe-bands.mjs` green on the homepage.

---

## ▶ NOTRE MODÈLE — rebuilt as nine sections (2026-08-07) · ⚠ WAITING ON THE USER
CMS id 10. The seven-section page written before the design existed is gone, replaced by the nine mockups in `shots/notre-modele-section-{hero,2..9}.PNG`. Commits `29b6b0c9` (placeholder art) · `7f635e4b` (the page) · `e7bb6d79` (the BO warning). Files: `templates/cms/_pages/notre-modele.tpl` (rewritten), `.twiza-model` in `twiza.4.css` (replaced wholesale), `assets/img/twiza/ph/*.svg` (new).

**Sections:** hero · l'esprit de Twiza · la vente solidaire · pourquoi Twiza · le modèle intégré · nos univers · nos partenaires · notre impact · ensemble. Bands alternate cream/white. **« équipe » and « responsables » were dropped by decision** — the mockups carry neither. The four `resp-*.jpg` portraits and their copy are still in the repo and in git history if they need a home later.

**⚠ THE PAGE IS NOT FINISHED — three things are placeholders and the user owes us all three.**
- **Photographs** (borrowed from the existing library so the layout holds; swap the `*_img` values):
  `soul_img` loom-zarbia · `terr_img` souk-ceramics · `part_img` market-man · `imp_img` woman-street · `tog_img` teaset-sun · the four hero medallions hero-souk / market-woman / zarbia-hall / ceramic.
- **Figures.** Every number is the mockups' own, **and the mockups contradict each other** — the hero says *30+ territoires · 5 000+ artisans*, §4 says *12+ régions · 10 000+ artisans et coopératives*, §8 says *12+ provinces*. Nothing here is a published figure. They live in `stats`, `terr_stats`, `imp_stats`.
- **The four flat slots** in `ph/`: `ecosystem` (hero) · `share-engine` (§3) · `wheel` (§5) · `collage` (§6). Kept as flat art by decision. Each is a cream card at the mockup's aspect ratio so replacing it moves nothing around it. (`logos.svg` was the fifth and is **deleted** — §7 carries named cards again, see below.)

**⚠ A LABEL BAKED INTO ARTWORK IS INVISIBLE TO ARABIC, TO SCREEN READERS AND TO CRAWLERS.** The wheel's six steps, the share engine's flow and the collage's caption exist only as pixels. That is why every placeholder `<img>` carries a long descriptive `alt` in both languages — **it is the only text those slots will ever contribute. Keep the alts accurate when the real art lands.**

**✅ THE TWIZACONTENT EDITOR IS RE-WIRED (2026-08-07).** Commits `85bd3ef8` (the module) · `97467e7f` (the override) · `eab0a188` (the BO notes). The tab drives the page again: 57 text fields, 10 repeatable groups, 15 image slots over the nine sections, FR+AR. Points that will matter next time:
- **`modelDefaults()` is GENERATED from this template's `$T`, not retyped**, and was verified equal key-by-key. The template keeps its own copy so the page survives the module being off. **If you add a key here, add it there** — the two drifting apart is what broke this the first time.
- **The override is a MERGE now** (`{$T|array_merge:$twiza_content.model}`), not the wholesale assign that blanked the page. A template-only key now survives stored BO content.
- **Saved records carry a schema stamp (`_v`, `MODEL_SCHEMA_V`).** A record from an older generation is **not read** — the two schemas share key *names* with different meanings, so the old `hero_h1` would have put the previous page's headline on the rebuilt one. Unknown keys are dropped as well. Nothing is deleted; the old record sits in `configuration_lang` and the tab explains itself until the first save. **Bump `MODEL_SCHEMA_V` whenever you re-cut the schema.**
- **`ic` and `dest` are in the defaults but never in the form.** `ic` indexes the template's `$IC` map (free text → empty `<svg>`); `dest` is resolved to a URL in `getModelContent()` because only `Link` can build one. They survive a save because `array_replace_recursive` merges rows by index and the form's row count is fixed by the defaults.
- **⚠ THE SIX PARTNER LOGOS ON FILE DO NOT MATCH THE SIX NAMES.** `uploads/model/partner0-5` were uploaded in July against the *previous* partner list; slots bind to rows by position, so read as-is they show REES under « Station A » and giz under « ANAPEC », each with the wrong name in its `alt`. The schema stamp suppresses them, so §7 renders the named cards the user approved. **The user must re-upload them per card** (or confirm which six partners are real — the uploads are REES, Ministère du Tourisme et de l'Artisanat, CFYE, giz, Ministère de l'Industrie et du Commerce, Station A, which is closer to the mockup's strip than to the six names).

**The partner list is RESOLVED (user's call): keep the previous six.** §7 renders named cards again — Station A · ONSSA · Maroc PME · ANAPEC · Enabel · USAID — in the `partners` repeatable (FR+AR), styled by `.partners`/`.plogo` restored to `twiza.4.css`. The mockup's logo strip (INDH, ANAPEC, giz, CFYE, OCP, UM6P, CRI, OFPPT, SMIT, AFD, Fondation Ezdihar) is **not** what we ship: those logos do not exist in the repo and the names were never confirmed. The markup still honours a per-row `img` key, so dropping real logo files in later needs no template change.

**Open, needs the user:** two CTAs have no real destination and currently point at `contact`: « Découvrir nos partenaires » (§7) and « Voir notre impact en détail » (§8). And §3 describes the vente-solidaire algorithm in the present tense, while `twizasolidarity` is at P3 and explicitly does not implement allocation yet.

**Two deliberate departures from the mockups:** the script face on §3 has no house equivalent, so that line takes Playfair italic; and `--khatem` is a hairline that turns to mush below ~20px, so the small marks (§9 stalk, univers card, bridge bar) use the two-tone diamond instead.

**Verified:** FR+AR × 390/1440, 0 horizontal overflow, 0 console errors, `rtl-audit.mjs` clean on all 17 pages, and the full smoke-test green. RTL needed almost nothing — the grids follow `direction` and every rule between cells is an inline-start border, so the RTL block only covers arrows, the §9 scrim and the §8 blob mask.
**Probe:** `node shot-modele.mjs <fr|ar> <width> [n]` shoots each section separately and reports overflow + console errors. It sends `Cache-Control: no-cache` — **assets are served `max-age=604800`, so without that a re-shoot keeps painting the previous image** (this cost a while: edited SVGs looked unchanged).

---

## ▶ CONFIRMATION — the page after payment (2026-08-06)
The last screen of the buy path. CSS marker **`CONFIRMATION — the page after payment`** in `twiza.4.css`, plus two template overrides. Commits `cc8bb530` (the 500) · `d5d8ad41` (recap) · `f8b6abdb` (suggestions).

- **⚠⚠ THE BIG ONE — the Arabic page was returning a BLANK HTTP 500**, no output, nothing in `var/logs`, while French was fine. Reading `add_to_cart_url` on a listing product runs core's `ProductListingLazyArray::shouldEnableAddToCartButton()`, which does `isset($product['attributes']) && count($product['attributes'])` **assuming `attributes` is always an array**. On this page it is not: `OrderLazyArray` copies the value straight off the cart row, and the cart carries it as the *string* attribute summary — an **empty string** when the product has no combination. `count('')` is an uncaught TypeError. It fires for any product that is BOTH in the order AND in the featured block below it, which is most orders. **Arabic only**, because the cart row carries the key at all only there; in FR it is absent and core's own `else` assigns `[]`.
  - Fixed in **`_partials/tw-product-card.tpl`** with a guard (`{if isset($product.attributes) && !is_array($product.attributes)}` → don't read `add_to_cart_url`); such a product falls back to the « Choisir » link, which is what an un-addable product renders anyway. `src/Adapter` is **outside PrestaShop's override system**, so core could not be patched cleanly. **Do not remove the guard** — the comment above it explains the whole chain.
  - Reproduce with `probe-cofocus`-style harness or just `curl -o /dev/null -w "%{http_code}"` the AR URL. To see the real trace, include `index.php` from PHP CLI with `$_SERVER`/`$_GET` faked and `error_log` pointed at a file — the web request logs nothing.
- **Reaching the page is READ-ONLY — never place a test order.** The shop has ~600 real orders and `whatsappnotifier` + `whatsappalarm` are active, so a test order fires real notifications. The controller authenticates on the order's **secure key alone** (it never compares `id_customer`), so any existing order renders from its URL with no session: `/<lang>/confirmation-commande?id_cart=…&id_module=…&id_order=…&key=<secure_key>` (keys are in `ps_orders`). **⚠ The canonical redirect strips the query string off `index.php?controller=order-confirmation`** — request the friendly URL directly or you land on `connexion?back=history` and think the key is wrong.
- **The recap** was stock classic: float grid, a bare `<table>`, an `<hr>`, an unstyled `<ul>`. Now one grid per line, repeating classic's own `col-md-6` + 3×`col-md-2` split (50% / 3×16.666%) so values stay under their headings; classic's nested `.row` inside `.qty` is dissolved with **`display:contents`** so those cells join the line grid. Grids mirror in Arabic for free.
  - ⚠ Two traps: §1275 already boxed `.order-confirmation-table`, drawing a border *inside* the card; and `#order-details` unfloated while `#order-items` stayed floated put its **box** at the top of the row (only its text was pushed down by the float), so its `border-top` drew as a stray hairline under the card's top edge — the outer row is a flex column now.
- **The featured block** (`ps_featuredproducts` on `displayOrderConfirmation2`) rendered **eight unstyled cards stacked full-width, ~3800px**. The theme's widget override outputs a bare grid *by design* — on the homepage `tw-rail.tpl` supplies the heading AND the **`.twiza-home` scope every `.product*` rule is written against**. The new **`checkout/order-confirmation.tpl`** override supplies both (and auto-hides when the hook is empty, like the rail). Page went **4646px → 2248px**. `.twiza-home` there is a styling scope only, and is inert: its JS either targets absent elements or no-ops.
- **Probes:** `shot-confirm.mjs <lang> <width> [selector]` (renders an existing order read-only, shoots page + a chosen element), `probe-confirm.mjs` (page outline), `probe-ocline.mjs` (hunts stray horizontal borders — what found the hairline above). Verified FR+AR × 390/1440: 0 overflow, 0 console errors, `rtl-audit.mjs` clean on 17 pages, and both homepages still render their 11 add-to-cart buttons (the guard does not reach them).
- **Open, BO not theme:** whether 8 suggestions belong on a thank-you page at all is a merchandising call — unhook `ps_featuredproducts` from `displayOrderConfirmation2` to drop the block. The underlying core bug still exists for any other theme.

---

## ▶ PANIER — the add-to-cart dialog + the cart page + the order page (2026-08-06)
The three screens between « ajouter au panier » and payment were still pure classic underneath the brand skin. All are fixed in `twiza.4.css` (marker **`PANIER — the « ajouté au panier » dialog and the cart page`**, sub-sections 1–7) plus three lines in `rtl.css`. Commits `dc952a6d` (dialog) · `a45e8233` (cart page) · `cd150d51` (cart summary) · `ddfa4355` (réassurance) · `587a0847` + `d232e839` (order page).

- **The dialog opened UNDER the landing chrome.** A Bootstrap dialog tops out at `z-index:1050`; `landingpagecod` pins its mini header at 9999 and its floating order button at 9998, so on a landing product the confirmation was sliced in half. Now `.modal-backdrop:10040` / `.modal:10050`, and `body.modal-open #lp-sticky-cta{display:none}` — a dialog owns the screen while it is up.
- **It also fell past the fold on a phone**: the dialog is now a flex column that caps at the viewport and scrolls its own body, the photo is capped at 150px, and the two buttons stack with « commander » on top (`column-reverse`).
- **⚠ THE GOTCHA OF THIS ROUND — classic's dialog rules are written `#blockcart-modal .cart-content …`, and the buttons and the tick go down to the element** (`… .cart-content-btn button`, `.modal-title i.material-icons`). A selector one class short of that **silently loses the property**: the button row stayed `inline-flex; justify-content:space-between` and the totals band kept classic's grey, even though the theme rule was in the file, served, and matching. Every rule in the block now repeats classic's own shape and wins on source order. Diagnostic that cracked it: **`probe-cascade.mjs <lang> <width> "<selector>"`** (project root) — it walks every loaded stylesheet and prints each rule that matches the live element, so the winner is visible instead of guessed. **Reuse it whenever a theme rule "should" apply and doesn't.**
- **`.rtl-no-flip` defeats logical properties.** The tick before the dialog title carries that class, which pins the glyph to `direction:ltr` — so `margin-inline-end` on it resolves to `margin-right` *even on an Arabic page*. Its gap is therefore physical in `twiza.4.css` and flipped in `rtl.css`. Worth remembering: **a logical property on an element with its own `direction` does not follow the page.**
- **Cart page:** the product line is classic's float grid sized for a desktop — on a phone the price landed in a 30px column and the spinner's arrows dropped under their field; `199,00 Dh` + the `-40,00 Dh` badge overlapped whenever they wrapped (always in Arabic, where the badge is wider). Each is a flex row now, so it wraps without overlapping and mirrors on its own. classic **zeroes every `.card-block` padding below 768px** — the cart card has its own and survived, the summary did not, which is what made the column look broken.
- **Order page (`/commande`), 2026-08-06.** It reuses the *same parts* as the cart summary under a different wrapper — `section#js-checkout-summary.card.js-cart` instead of `.card.cart-summary` — so §4's rules name both. Two things were still checkout-only:
  - **The card was not a card.** `body#checkout .cart-grid-right .card{ border:0; box-shadow:none }` is **(1,2,1)** and outranks *both* `.cart-grid-right .card` and `#checkout .card`. Same silent-loss trap as the dialog, one level up. The theme rule now repeats classic's shape; that specificity also carries it past the blanket `@media (max-width:767px){ .card{ border:0 } }`, so **no mobile media query is needed** for it.
  - **The header strip** came from the theme's `cart-detailed-totals.tpl`, which checkout does not include — hence the new **`themes/twiza/templates/checkout/_partials/cart-summary.tpl`** override (classic's file + the strip, bilingual inline like the rest).
- **⚠ SECOND GOTCHA — `.media-body{ width:10000px }`.** classic's media object is **Bootstrap 4 *alpha*'s**, which fakes a table cell with a 10000px width. That width **survives a switch to `display:grid`**: the body claimed a 10000px track and `.media`'s own `overflow:hidden` swallowed the price completely, so the line looked merely cramped while the price sat off past the card edge. `width:auto` is the load-bearing fix; `min-width:0` on the grid items is the companion (a track's default `auto` minimum is its content's width, so a long product name widens the line instead of wrapping). **Suspect this on any classic `.media` you convert.**
- **Grid mirrors for free.** The checkout product line is a grid, and grid tracks follow `direction` — Arabic got the mirrored layout with **nothing added to `rtl.css`**. The `.float-xs-right` on the price is dropped at (1,2,0) `!important`, which beats `rtl.css`'s own `.float-xs-right{ float:left !important }` on specificity despite that file loading last.
- **Probes (project root, run from there):** `probe-cartmodal.mjs` (dialog vs the fixed chrome, writes a shot), `probe-cartmodal2.mjs` (computed styles of the parts classic contests), `probe-cartbtn.mjs` (the button row), `probe-cartbits.mjs` (cart-page geometry), `shot-cart.mjs` (adds one product to a throwaway guest cart and shoots the page + reports overflow/JS errors). **Checkout:** `shot-checkout.mjs <lang> <width> [open]` (guest cart → `/commande`, shoots the whole page *and* the summary column, dumps geometry; `open` expands the product list), `probe-cocascade.mjs <lang> <width> "<sel>" [prop]` (**`probe-cascade.mjs` for the checkout page** — use this, the original never leaves the product page), `probe-coline.mjs` (product-line DOM + geometry), `probe-checkoutsum.mjs` (column outline). Verified FR+AR × 390/1440: 0 overflow, 0 console errors, and `rtl-audit.mjs` still clean on all 17 pages.
- **Not a bug:** the focus ring around « afficher les détails » in headless screenshots. `:focus-visible` is `false` after a mouse click, so real users never see it — headless Chromium just paints the UA `:focus` outline anyway. Confirmed with `probe-cofocus.mjs`.

---

## ▶ RTL / ARABIC — the grid now mirrors (2026-08-06)
The Arabic site had been styled component by component (`body.lang-rtl` flips in `twiza.4.css`) on top of a page skeleton that never mirrored at all. **Root cause: classic's grid is the FLOAT-based Bootstrap 4 alpha grid — every `.col-*` is `float:left`, and `direction:rtl` does not mirror a float.** So Arabic kept the French column order everywhere it mattered: the contact sidebar stayed left, the cart summary stayed right, the category facets stayed left, and every form label sat to the LEFT of its field. Diagnosed by probing `.row` on the AR contact page and finding `display:block` + `float:left`, not flex.

**The fix lives in a NEW file: `themes/twiza/assets/css/rtl.css`.** PrestaShop already registers `/assets/css/rtl.css` itself, **only when the language is RTL** (`FrontController::setMedia`, priority 900) — the theme simply never had the file. It therefore loads last and can never reach the French pages, so nothing in it needs a `body.lang-rtl` prefix and nothing in it can regress FR. Verified: present in the AR `<head>`, absent in FR.

- **What it flips:** the grid floats per breakpoint (mirroring how classic declares them — a blanket `float:right` would float columns at widths where classic leaves them block), the `.offset-*` margins, the `.float-*`/`.text-*` utilities, label alignment, checkbox/radio markers (`position:absolute; left:0` + the label padding that reserves their width), input groups and the quantity spinner, the `<select>` chevron background, pagination/breadcrumb/tabs, product thumbnails, `#subcategories`, the contact-block icon, cart summary values, blockreassurance, productcomments and landingpagecod's sticky button.
- **Two deliberate non-mirrors.** (1) The faceted **price slider stays LTR** — jQuery UI writes a physical `left:%` on its handles from JS, which no stylesheet can mirror, and a numeric range reads low→high left→right in Arabic too. (2) `tel:`/`mailto:` links and mixed-language field hints get **bidi isolation** instead: `+212 666-706674` is three weak/neutral runs with no strong character, so the paragraph direction was reordering it into `666-706674 212+`.
- **The theme's own CSS was converted to logical properties instead** (`inset-inline-start/end`, `margin-inline-end`, `padding-inline-start`) — one declaration that is correct in both directions, rather than a rule plus a `body.lang-rtl` twin. That retired the `[dir=rtl] #product .product-flags` override.
- **The two bugs the user reported** were both this class of thing: the promo pill was printed *under* the wishlist heart (flags logical + heart physical → same corner), and the cart dropdown was anchored `right:0` on a button that sits at the LEFT edge of the Arabic header, so the 320px panel fell off screen.
- **Arabic header strings**: `Rechercher…` and the English aria-labels are gone — inline FR/AR dict, same pattern as the footer. `dir="auto"` on card titles stops the truncation « … » jumping to the front of a Latin product name.

**Audit harness (project root, untracked, run from the root so playwright resolves):**
- `rtl-audit.mjs` — the main one. Keys every absolutely-positioned element by DOM path and compares its distance from the **inline-start** edge of its offset parent in FR vs AR; flags only when NEITHER edge held (Arabic changes box widths, so a one-edge delta is a re-flow, not a bug). Also reports off-canvas boxes and overlapping positioned pairs. **17 pages, currently all clean.**
- `rtl-hover.mjs` — hover panels, the mobile drawer, 390/768/1440. `rtl-strings.mjs` — Latin text left in the AR chrome. `rtl-rules.mjs` — reads every loaded stylesheet, keeps rules with a physical property, and reports only those whose selector MATCHES the live AR DOM (this is what produced the work list). `rtl-checkout.mjs` — adds one product to a throwaway guest cart so checkout can be reviewed at all; it never submits an order.
- ⚠ `rtl-audit.mjs` deliberately excludes `.ui-slider` descendants — see the LTR exception above; without that it reports two permanent false positives on every category page.

**Known, NOT theme bugs** (BO data or third-party modules): category names and product names are untranslated in AR; `landingpagecod`'s own aria-labels (`Menu`, `Previous`, `Next`) and contactform's `your@email.com` placeholder are English; the checkout footer prints the shop name as « Station A ».

---

## ▶ HOMEPAGE — « Notre modèle » is now ONE section (2026-08-05)
`#modele` used to be three bands, and « Explorer par territoire » was a separate `<section>` five sections lower. They are now a single section of four bands, in this order:

| Band | Content | Label element |
|---|---|---|
| 1 | « Vente solidaire » — texte + schéma (`.wrap.tm-vs`) | `.eyebrow` **« Notre modèle »** + `.tm-pill` « Vente solidaire » |
| 2 | « Pour les territoires » — texte + schéma écosystème (`.wrap.tm-terr`) | `.tm-pill.tm-pill--lead` |
| 3 | 6 étapes de la chaîne de valeur (`.tm-steps`) | — |
| 4 | « Explorer par territoire » — cartes régions (`.wrap.tm-explore#territoires`) | `.tm-pill.tm-pill--lead` |

**The rule that makes it read as one section:** `#modele` carries **exactly one `.eyebrow`** (Band 1). `.eyebrow` is the theme's *section-opening* marker — it draws the accent dash — so any band that needs a label uses `.tm-pill` instead. Three eyebrows in a row was the whole reason the bands looked like separate sections. Keep it at one if you add a band.

- **`id="territoires"` moved** from the deleted `<section>` onto the Band 4 wrapper, so `footer.tpl:69` and any bookmark still resolve. **Don't drop it.**
- **Section banding was re-flipped below the gap:** pourquoi `white→cream`, impact `cream→white`, CTA final `white→cream`. The page alternates cream/white cleanly hero→footer again. The final section now meets the cream footer — separated by `.tw-footer`'s own `border-top`, which is enough, but worth knowing.
- ~~**Pre-existing, untouched:** Band 4's CTA « Explorer tous les territoires » is `href="#territoires"` — it links to the band it sits in, so it does nothing.~~ **Fixed** in `9e5b54b`: it goes to `$T.marketplace_url`.
- Commits: `4b2f2fc` reorder · `e9fe569` territoires move · `42a24f3` re-band · `2405269` one-section styling.
- **2026-08-06 — the whole section moved to the TOP of the page**, straight after the hero + réassurance strip and before « Acheter par univers ». All four bands travelled together and nothing inside changed, so `#modele` and `#territoires` still resolve (`footer.tpl:69` depends on the latter). It is `bg-cream` now, not `bg-white`. Commits: `0a10190d` move · `ba1be926` re-band · `4067e7ba` ghost-card fill.

---

## ▶ HOMEPAGE — « pourquoi » + « impact » merged, banding closed out (2026-08-05)
Last band-level edit of the commercialisation sprint. « Pourquoi TWIZA » (four promises) and « Notre impact » (four counters) were two full brand sections back to back — the exact run of storytelling the sprint set out to break. They are now **one section**: `<section class="section bg-white impact">` holding the promises head, `.why` cards, then the counters as `.impact__card.tw-impact-inline` introduced by `impact_p` in place of its own eyebrow + `<h2>`. Same one-eyebrow-per-section rule as `#modele` above.

- **Banding is now verified, not eyeballed.** `probe-bands.mjs` (project root) walks `.twiza-home > section.section` and prints each band's computed `background-color` + heading, plus the final CTA href, overflow at 360/768/1440 and console errors, for FR and AR. Current state: **9 bands, perfect cream/white alternation, both languages, 0 overflow, 0 errors.** Re-run it after any band add/remove.
- **⚠ The alternation is fragile by construction:** the `meilleures ventes` and `nouveautés` rails render *nothing* today (no sale rows for the live catalogue; newest products fall outside the 20-day window). When either starts rendering it **inserts a band and flips every `bg-*` below it**, including the other rails' `rail_bg`. There is a comment saying so above §5 in `index.tpl`. Run the probe when stock or orders change.
- **Closing CTA** was `href="{$urls.pages.prices_drop}"` — the promotions page, empty whenever nothing is discounted. Now `$T.marketplace_url` (cat 2) like every other shop CTA.
- **`impact_eyebrow` / `impact_h2` deleted everywhere** — template dicts, `homeScalarKeys`, `homeDefaults` FR+AR, and the BO form. They were still editable in the back office after the merge, so staff could have written copy that never renders. BO group **« 10 · Impact » is gone**; its remaining fields moved into **« 9 · Pourquoi TWIZA & chiffres »**, and CTA final renumbered 11 → 10. *(Stored blobs from before still contain the two dead keys — harmless, nothing reads them.)*
- Commits: `01985f7` merge · `7dd8fcd` re-band · `fbd6c35` CTA · `f8d55e6` dead keys. ~~`twizacontent.php` edits are **uncommitted by policy** (shop-specific).~~ *(Corrected 2026-08-08: not true, and not true then either — `twizacontent.php` has been tracked since the `820ba63e` baseline and committed repeatedly since, e.g. `85bd3ef8`, `e7bb6d79`, `79dcd13c`. Commit module edits with the theme change they serve.)*

---
## ▶ WEB ROOT — the dev harness was publicly EXECUTABLE (closed 2026-08-25)

**Where the tools went.** Every `probe-*` / `shot-*` / `rtl-*` / `audit-*` script,
all eleven loose `.php` harnesses and `node_modules` now live in
**`/home/u811419378/domains/twiza.pro/twiza-tools/`** (0700, outside any served
directory), with their own `README.md`. Run `.mjs` from there — `node_modules`
moved with them. The `.php` were re-anchored on
`dirname(__DIR__) . '/public_html'`; **do not restore `$root = __DIR__`**.
Verified after the move: `node probe-hoverflow.mjs fr 1440` → 13 pages, 0
overflows, exit 0, no leaked renderer; `php probe-orderdetail.php` → 21 passed.

**What was actually wrong.** Not "downloadable source", which is how this file and
memory both described it for weeks. A plain `GET https://twiza.pro/probe-fav-setup.php`
**executed** the script: it created customer id=4523 and printed its login and
password in the response body (found by fetching it, torn down within the minute —
`REMOVED 1 · residue customers=0 · CLEAN`). `tools-webp-generate.php` started a
1412-product image sweep the same way, repeatable, against a ~50-process cap.
`probe-rgpdcsv.php`, `probe-rgpdpdf.php`, `probe-orderdetail.php` and
`probe-reorder.php` bootstrap PrestaShop and read a real customer's personal-data
export or a real order — those four were read on disk and never fetched, because
fetching is what would print the PII into a public response.

Also being served, all now closed: **`passwords.txt`** (792 bytes, `text/plain`,
HTTP 200, dated 24 March — moved unread), 18 MB of `node_modules`, the Hostinger
default page kept twice, and **`TWIZA_THEME_HANDOFF.md` whole** — this file, which
names `adminstationa`, the DB prefix and every gotcha of four months.

**Second line of defence** — a deny block appended to `public_html/.htaccess`,
**outside** PrestaShop's `~~start~~/~~end~~` markers, which is the documented
contract for surviving a regenerated `.htaccess`. Written twice, once under
`mod_authz_core` and once without, so it cannot 500 an Apache 2.2 host. It refuses
`.mjs .patch .md .log .pl .sh .sql .bak .orig .save .swp .dist`, the bare names
`error_log passwords.txt INSTALL.txt Makefile LICENSES`, and
`^(probe|shot|shotseg|audit|rtl|tools)[-.]…\.php`. Checked against every file under
`modules/`, `themes/` and `js/`: **no false positives**; theme CSS and JS still 200;
FR, AR, Notre modèle and the Marketplace listing all 200 after.

**The lesson, because it cost nothing to learn and could have cost a lot:** *a
script in the web root and a URL that runs it are the same sentence.* The memory
note calling this harmless was written by reading the files, not by asking the
server for one.

Commits `0cc6b697` (the move) and `db368e94` (the deny block) — local only.

---


## ▶ PORTABILITY — Phases 1, 2 & 3 DONE (2026-08-25) · a clone is faithful, not merely unbroken
`themes/twiza` was coupled to **this shop's database**: cloning it onto a stock PrestaShop 8.2 gave a *working theme* (homepage, header/footer, brand skin, fonts all render) but **not a faithful site**, because thirty-odd links and the whole CMS router named this shop's primary keys. **That is now closed.** Phase 1 (2026-08-24) took the ids out of the CSS; Phase 2 (2026-08-25) took them out of the templates and the module. What remains for a *faithful* clone is Phase 3 — an installer that creates the pages — and it is a different kind of work: the theme no longer breaks, it only arrives unconfigured.

**Works standalone ✅**
- `parent: classic` + `use_parent_assets: true` — classic ships with PS8, resolves anywhere.
- Assets fully self-contained: **35 images / 18 fonts / 10 templates = 73 files**, and disk count == git count (nothing missing from the repo).
- **`twizacontent` is OPTIONAL, not a hard dependency.** Every template guards it — `{if isset($twiza_content.home) && $twiza_content.home}` — and falls back to its inline FR/AR copy. Without the module the pages still render; you lose only BO editing.
- The product card degrades the same way: the coopérative badge sits behind `{if !empty($product.cooperatives)}` (`tw-product-card.tpl:68`), and `{hook h='displayCooperativesHome'}` on a shop without `cooperativemaker` finds no registered module, returns null and renders nothing — no fatal.

**✅ The override styles are now uniform** (fixed 2026-08-25, `48fb3ca4`). All seven surfaces that take content from `twizacontent` merge it over their own dictionary. `index.tpl` and `cms/_pages/territoire.tpl` used to `{assign var=T value=$twiza_content.home}` wholesale, discarding the template's copy, so a key added to the template before the module knew it rendered **blank** — the failure that took out « Notre modèle » once, and the reason `footer.tpl` had a comment warning about it. Both now `array_merge`, like the other five. Merging costs nothing: `getHomeContent()` / `getTerritoireContent()` return every key they know, cleared fields included as `''`, so an emptied field still renders empty. Verified byte-identical HTML on the homepage, Khémisset and Bejaâd in FR + AR.

**✅ The id surface is CLOSED — 0 hardcoded ids in the theme** · *2026-08-25*
The theme asks a **map** for every id it used to name. `twizacontent` assigns `$twiza_map` on `hookActionFrontControllerSetMedia`, beside `$twiza_content`, on every front controller. Each call site keeps its old id as a Smarty `|default:`, so **a shop running the theme without the module behaves exactly as it did before the map existed** — that is the floor, and it was measured, not assumed (an unassigned `$twiza_map` yields the literal and raises no PHP notice).

```
templates/cms/page.tpl        6 routing branches  {$twiza_map.modele|default:10} …
templates/index.tpl           8 call sites        modele ×3, khemisset, bejaad, territoires, marketplace ×2
templates/_partials/footer.tpl 7 call sites       marketplace, creations, modele, legal1-4
templates/_partials/breadcrumb.tpl  1             marketplace
templates/cms/_pages/notre-modele.tpl  3          marketplace, univers, territoires
templates/cms/_pages/territoire.tpl    2          collection ×2
templates/customer/my-account.tpl      1          marketplace
templates/customer/_partials/tw-empty.tpl 1       marketplace
assets/css/*.css              — none. Phase 1 removed all 15.
```
**23 call sites + 6 routing branches, all named. `grep -rn "getCMSLink([0-9]\|getCategoryLink([0-9]" themes/twiza/templates` returns nothing.**

**The map** — `twizacontent.php`, `mapDefaults()` / `twizaMap()` / `mapId()` / `terrCms()`, stored as JSON in `Configuration` key `TWIZA_MAP`, edited at **BO ▸ Apparence ▸ Twiza — Contenu ▸ « Pages & catégories »** (14 dropdowns of this shop's real pages and categories):

| key | this shop | what it is |
|---|---|---|
| `modele` `khemisset` `bejaad` `univers` `territoires` `creations` | 10 11 12 13 14 16 | the six CMS pages the theme draws itself |
| `legal1` `legal2` `legal3` `legal4` | 2 6 7 9 | the footer's bottom bar |
| `privacy` | 6 | quoted by the « Devenir partenaire » form |
| `marketplace` | 2 | **defaults to `PS_HOME_CATEGORY`** — needs no configuring on any shop |
| `collection` | 134 | the territoire pages' shop CTA (Art du Tapis) |
| `creations_cat` | 186 | « Les créations TWIZA » (Univers du Maroc); its children are the craft families |

Two rules make it safe to leave alone: `twizaMap()` **always returns every key**, so a stored `0` or junk keeps the shipped id and staff cannot produce a half-map (measured: `marketplace=0` and `bejaad='nonsense'` both fell back); and the module's own copy of the id table is gone — `TERR_CMS`, `UNIVERS_CMS`, `TERRITOIRES_CMS`, `CREATIONS_CMS`, `CREATIONS_CAT`, `UNIVERS_ROOT_CAT` and a bare `10` all now read `mapId()`. Two copies of one id map is the arrangement that drifts, and it drifts silently: the module would serve one page's content into the template the theme picked for another.

**⚠ Still worth a look after a clone: the four legal links.** `2, 6, 7, 9` are low enough to exist on almost any PrestaShop. A clone does not show four dead links — it shows four live links to *somebody else's documents*. That is the failure nobody notices, and it is why they have their own rows in the tab. `footer.tpl` carries the same warning at the call site.

**How Phase 2 was verified** (2026-08-25) — a pure refactor by measurement:
- Every `href` on **15 pages × FR/AR** (homepage, the six brand pages, partner form, account, vouchers, a category, a plain CMS control) dumped before and after: **561 lines, identical**.
- The `|default:` contract rendered through PrestaShop's own Smarty with `twiza_map` **never assigned** → yields the literal, **zero PHP notices**; with the map set to 99 → 99 wins.
- A Configuration round-trip proved the read path end to end: `modele→4` reached `/fr/content/4-a-propos`, `legal1→15` reached the security policy, `collection→133` reached Art du Métal — then reverted, `TWIZA_MAP` back to unset.
- The BO tab rendered: 14 selects, 212 options, every key present, the shipped id preselected. `saveMap()` whitelists keys (a posted `not_a_key` was dropped) and drops a `0`.
- Account and vouchers checked **signed in** as the throwaway probe customer — no order placed, no mail sent, teardown clean.

**Lesson (unchanged, and it is why the map exists):** the id surface grew **19 → 24 in sixteen days** on files nobody was editing for portability reasons. A snapshot inventory rots. Re-run it before trusting this section:
```bash
grep -rn "getCMSLink([0-9]\|getCategoryLink([0-9]" themes/twiza/templates  # must stay EMPTY
grep -n  "cms.id == [0-9]" themes/twiza/templates/cms/page.tpl             # must stay EMPTY
grep -n  "cms-id-[0-9]" themes/twiza/assets/css/*.css                      # must stay EMPTY — Phase 1
grep -rn "twiza_map" themes/twiza/templates                                # the live inventory
```
Adding a link that names an id? Add the key to `mapDefaults()`, a row to `mapFields()`, then use it at the call site.

**Not in the theme at all — lives in the DB** (see `§5`, `§6`, `§9`): the CMS pages themselves, menu rows `LNK6`–`LNK11`, the `landingpagecod` + `quickorder` re-hooks, catalog and logo. **None of it travels with a clone** — that is exactly what Phase 3 is for. Today a clone installs, routes nothing (because the pages do not exist), and is one BO tab away from routing correctly once someone creates them.

---

## ▶ EXPERIENCE PAGES (new-pages integration) — ALL DONE (2026-06-11)
Three Twiza-branded brand pages from `github.com/Abouhtak/Twiza-new-pages` are live, each a self-contained bilingual (FR/AR + RTL) theme template routed by CMS id via `templates/cms/page.tpl`:
- **Notre modèle** — CMS id 10, `cms/_pages/notre-modele.tpl`, CSS `.twiza-model`. `/fr/content/10-notre-modele`
- **Khémisset** — CMS id 11 + **Bejaâd** — CMS id 12, BOTH from the ONE parametric template `cms/_pages/territoire.tpl` (`terr='khemisset'|'bejaad'`), CSS `.twiza-territory` (two palettes via `.terr--bejaad`). `/fr/content/11-khemisset`, `/12-bejaad`.
Details + gotchas (Smarty no-ternary-in-assign, page-header hide, palette modifiers) in memory `twiza-theme-build.md`. Homepage §7 #territoires cards already link to 11/12. Menu "Régions" (LNK10) still points to `#territoires` anchor — repoint on request.

## ▶ TERRITOIRE "Étapes de création + boutique" band (added 2026-07-13) — DONE
Added a new BO-editable band to the **Khémisset** territoire page, right AFTER §4 "Filière accompagnée" (`tp-feature`) and BEFORE §5 Impact. **KHÉMISSET ONLY** — `territoire.tpl` is a shared parametric template, so the section is gated `{if $terr == 'khemisset'}` and its BO form group is hidden on the Bejaâd tab (`terrFormGroups($terr)` drops the "4b " group unless `$terr==='khemisset'`). Bejaâd defaults still exist in the copy dicts (harmless, unused). Modelled on the user's `shots/Filière accompagnée.jpeg`. Three parts, all editable from **BO ▸ Apparence ▸ Twiza — Contenu ▸ Territoire · <name>**, new form group **"4b · Étapes de création & boutique"**:
1. **Sub-title** (`s3b_h2`, e.g. "Les étapes de création d'un tapis Zemmour") — centered with decorative side rules.
2. **5 numbered step photos** — repeatable text group `st` (title `t` + description `d`) paired by index with 5 fixed image slots `step0..step4`. A step renders only if its title is non-empty (fill 3 → show 3). Markup `.tp-craft` / `.tp-steps` / `.tp-step`.
3. **Shop CTA banner** (`.tp-shopcta`) — image slot `s3c` + heading `s3c_h2` + text `s3c_p` + button label `s3c_btn` + **editable button URL `s3c_url`** (empty → falls back to `$link->getCategoryLink(134)` = Art du Textile).

**Files touched:** `themes/twiza/templates/cms/_pages/territoire.tpl` (CFG `steps`/`banner` arrays, `$STEPSFR`/`$STEPSAR` offline dicts, `$ALL` new keys ×4 langs, `stepImg`/`bannerImg` vars + BO swap, the new `<section class="section tp-craft">`); `themes/twiza/assets/css/twiza.3.css` (`.tp-craft`/`.tp-steps`/`.tp-shopcta` block + own `@media` + RTL, inserted before territoire "RESPONSIVE"); `modules/twizacontent/twizacontent.php` (`TERR_IMG_SLOTS` +6 slots/terr, `terrScalarKeys` +5, `terrRepeatables` +`st`, `terrImageMeta` +6, `terrFormGroups` +group, `terrCopy` new keys ×4 + `$stepsFr`/`$stepsAr`, `getTerritoireContent` passes `st` through + `step_img[]`/`banner_img`). Verified: FR+AR HTTP 200/0 errors, 5 steps + banner render, RTL mirrors, shop link → /fr/134-art-textile, 0 overflow @360/768/1440 both langs.
**REUSABLE PATTERN for other pages** (user said this repeats elsewhere): a "titled steps grid + shop CTA" block = (a) template partial using `st` repeatable + N `stepN` image slots + `s3c*` banner fields, (b) module: add slots to `*_IMG_SLOTS`, keys to `*ScalarKeys`, `st` to `*Repeatables`, labels to `*ImageMeta`, a form group, defaults to the copy dict, and pass-through in `get*Content`. The `.tp-craft`/`.tp-shopcta` CSS is territory-scoped — generalise/rename if porting to the model or home pages.

## ▶ BEJAÂD "Histoire de l'artisanat" + "Filières artisanales" redesign (added 2026-07-13) — DONE
Two **Bejaâd-only** additions to `territoire.tpl` (CMS id 12), both BO-editable via twizacontent, modelled on `shots/histoire-artisanat-bejaad-section.jpeg` + `shots/Filière-artisanal-bejaad-section.jpeg`. Khémisset (id 11) is UNCHANGED (still the icon-grid filières, 5 sections).
1. **New §2b "Histoire de l'artisanat"** — inserted right after §Histoire du territoire. Text (3 paras) left + framed photo right. Markup `.tp-arthist` / `.tp-arthist__grid` / `.tp-arthist__prose` / `.tp-arthist__media`. Keys `sa_kicker/sa_h2/sa_p1..p3`, image slot `arth`. Renders only when `$T.sa_h2` non-empty.
2. **§Filières redesigned for Bejaâd** — centred head + 4 photo-cards (photo + overlapping icon + title + diamond rule + description + "Découvrir cette filière →" link) + engagement banner (khatem-deco strip + heart-hands icon + 2 text lines + orange "Découvrir toutes les filières" pill). Markup `.tp-filieres--cards` / `.tp-fil2head` / `.tp-fil2grid` / `.tp-fil2c` / `.tp-fil2banner`. Reuses `s2_kicker/s2_h2/s2_lead`; new keys `fc_link`, banner `fb_p1/fb_p2/fb_btn/fb_url`, repeatable `fc` (cols t/d/**u**=per-card link URL, empty→collLink), image slots `fc0..fc3`. Card icons are template-defined (`$FIC2` — tapis/poterie/métal/matières); heart-hands icon `$HANDSIC`. Section is gated `{if $terr == 'bejaad'}…{else}…{/if}` (khemisset keeps the old `.tp-filieres` icon grid).
- **Section numbering** is now a **running counter** `$snum` (each numbered head does `{assign var=snum value=$snum+1}` then `{if $snum<10}0{/if}{$snum}`) — inserting a section auto-renumbers. Bejaâd = 01–06, Khémisset = 01–05.
- **Files:** `themes/twiza/templates/cms/_pages/territoire.tpl` (CFG `arth`/`fc` defaults, `$FIC2`+`$HANDSIC`, `$ALL` fr/ar bejaad new keys + updated s2_h2/s2_lead, `arthImg`/`fcImg` vars + BO swap, counter, new §2b + split §3); `themes/twiza/assets/css/twiza.3.css` (`.tp-arthist` + `.tp-head--center`/`.tp-h2--center`/`.tp-lead--center` + `.tp-filieres--cards`/`.tp-fil2*` block + own `@media` + RTL, inserted before territoire "RESPONSIVE"); `modules/twizacontent/twizacontent.php` (`TERR_IMG_SLOTS['bejaad']` +5, `terrScalarKeys` +sa_*/fc_link/fb_*, `terrRepeatables` +`fc`, `terrImageMeta` +5, `terrFormGroups` rewritten → bejaad-only "2b" group + bejaad "3 Filières artisanales" variant, `terrCopy` fr/ar bejaad new keys, `getTerritoireContent` +`fc` passthrough +`arth_img`/`fc_img` guarded by `isset($slots[...])`). Verified: FR+AR HTTP 200/0 err, arthist+4 cards+banner render, RTL mirrors, mobile stacks. **GOTCHA hit & fixed:** a ternary inside `{assign value=(cond ? a : b)}` fatals in this Smarty — use `{if}{assign}{else}{assign}{/if}`.
- **⚠ OPEN ITEM:** the Bejaâd filières title/lead show the user's **previously BO-saved** `s2_h2`="Les filières du territoire" / `s2_lead`="Sept savoir-faire…" (stored content overrides the new template defaults "Les filières artisanales de Bejaâd" / new lead). Reference wants the new title. Either the user edits **BO ▸ Apparence ▸ Twiza — Contenu ▸ Territoire · Bejaâd ▸ 3 · Filières artisanales**, or authorize a targeted DB patch of just `s2_h2`+`s2_lead` in `qb0j_configuration_lang` for `TWIZA_TERR_BEJAAD` (langs 2+3) — the direct DB write was blocked this session (modifies pre-existing content).

## ▶ Khémisset filière-card photos + Univers BO editor (added 2026-07-13) — DONE
**1. Khémisset "Les filières du territoire" icon cards → now have editable photos.** The 8 icon cards (Tissage de laine, Tapis Zemmour, Travail du bois…) render a photo on top with the icon as an overlapping badge (like the Bejaâd fc cards). Each photo is BO-uploadable via **Twiza — Contenu ▸ Territoire · Khémisset ▸ 3 · Filières**. Pattern = fixed image slots paired by index with the `f` repeatable (same as `st`+`step0..4`):
  - `twizacontent.php`: `TERR_IMG_SLOTS['khemisset']` +`fil0..fil7`; `terrImageMeta` +`fil0..fil7` labels; Khémisset filières form group `'images'=>['fil0'..'fil7']`; `getTerritoireContent` +`fil_img` array (guarded `isset($slots['fil0'])`, khemisset only — Bejaâd uses the photo-card grid, unaffected).
  - `territoire.tpl`: `CFG['khemisset']` +`'fil'=>[8 defaults]`; `filImg` var built from `$C.fil` + BO swap `$T.fil_img`; the Khémisset `.tp-fcard` markup wrapped into `.tp-fcard--photo` (photo `.tp-fcard__photo` + `.tp-fcard__body`).
  - `twiza.3.css`: `.tp-fcard--photo` block (photo aspect 16/10, icon overlaps at `top:-26px`, accent gradient moved to `.tp-fcard__body`) after `.tp-fcard__tag::before`.
  - Verified FR+AR 200/0 err, 8 photos render, Bejaâd/Notre-modèle unaffected.
**2. Univers (CMS 13) is now fully BO-editable** (mirrors the Notre modèle editor; the dynamic category/best-seller grid stays automatic). New BO tab **Twiza — Contenu ▸ Nos univers** (5 groups: Héro+chiffres, Vision+étapes, Explorer, Sélection, Rejoignez-nous). ~37 scalar keys (FR/AR) + repeatables `stats`(3)/`vsteps`(4)/`pillars`(5)/`trust`(3) + 6 image slots (`hero`,`rej`,`vstep0..3`). Icons/photos in vsteps stay fixed-by-position (template `$VIC/$PIC/$TIC`), so keep those repeatable counts.
  - `twizacontent.php`: `UNIVERS_IMG_SLOTS` const; `getContent` handles `submitTwizaUnivers`+`univers` page; `renderPageNav` +Nos univers tab; **`getUniversContent` rewritten** → now returns editable copy (defaults ⊕ stored via new `getUniversStored`) + resolved images + the existing live data (explorer_cats/selection/urls); `trust` unwrapped `{v}`→string, stats/vsteps/pillars kept object-shape; new `universDefaults`(FR/AR)/`universScalarKeys`/`universRepeatables`/`universImageMeta`/`universFormGroups`/`renderUniversForm`/`saveUnivers`. Config keys `TWIZA_UNIVERS` + `TWIZA_UNIVERS_IMG`, uploads sub `uploads/univers/`.
  - `configure.tpl`: added optional group `note` rendering (used for the "cards/products are automatic" hints).
  - notre-univers.tpl unchanged — it already merges `$twiza_content.univers` over its `$T` (shallow array_merge), so the module now overrides ALL those keys; template statics remain as fallback if the module is disabled.
  - Verified: FR+AR front 200/0 err (full editable path exercised live), `universDefaults` = 41 keys / correct repeatable counts / `trust` wrapped, no visual regression.
  - **⏳ Remaining non-editable page:** Nos artisans (CMS 14) — still the scaffold; build its editor after the design shots land (same porting recipe).

## ▶ Univers breadcrumb hide + NEW "Artisans" page scaffold (added 2026-07-13) — ⚠ THE ARTISANS HALF WAS RETIRED
> **Correction, 2026-08-08 — everything below about « Nos artisans » describes a page that no longer exists.** Verified against the live DB and the working tree: **there is no CMS 14** (the `cms` table stops at 13), `artisans.tpl` is not on disk and has **no git history at all** — it was never committed — and `cms/page.tpl` no longer routes id 14. It was superseded by the **cooperativemaker landing**, and menu link `linksmenutop` id 9 « Artisans » now points at `/{iso}/module/cooperativemaker/list` in all three languages, so **nothing 404s**. The only residue is three dead `cms-id-14` rules in `twiza.4.css` (harmless; the `.twiza-artisans` block is already gone). The univers-breadcrumb half of this entry is still accurate. If a real Artisans page is ever wanted, it starts from scratch, not from this entry.

- **Univers (CMS id 13) breadcrumb hide:** the "Accueil / Nos univers" breadcrumb + default `.page-header` above the own hero are now hidden via CSS (same pattern as id-10). Added `body.cms-id-13 .breadcrumb, body.cms-id-13 .page-header{display:none!important}` (and id-14 preemptively) to the existing "suppress default breadcrumb" rule in `twiza.3.css` (~line 1306). **Do NOT** override the `breadcrumb` block in `cms/page.tpl` — infinite-recursion fatal (see the id-10 gotcha above).
  - **⚠ GAP FIX (follow-up):** hiding the breadcrumb alone left a ~25px gap above the hero because classic `#wrapper{padding-top:1.563rem}` remains on CMS pages (homepage kills it via `body#index #wrapper{padding-top:0}`; territoire pages use a `-gutter` negative margin instead). Fixed for these pages with `body.cms-id-13 #wrapper, body.cms-id-14 #wrapper{ padding-top:0; }` right after the breadcrumb-hide rule — hero now butts under the fixed header (its white→cream gradient flows from the header; the remaining space is the hero's own `padding-block` top, intentional). **NOTE:** id-10 (Notre modèle) was NOT given this fix — untouched; apply the same rule if it shows the same gap.
- **NEW page "Nos artisans" (CMS id 14)** — the old menu link labelled "Artisans" (linksmenutop **id 9**) still pointed at the dead `/fr/#cooperatives` anchor (renamed label, un-renamed link → redirect failed). Fixed end-to-end:
  - **DB:** created CMS **id 14** (`cms`/`cms_lang`×3 langs/`cms_shop`, cloned from id 13 then blanked `content`). link_rewrite=`artisans` all langs. Titles: FR "Nos artisans — Les mains derrière chaque création", AR "حرفيونا", EN "Our artisans". ⚠ `cms_lang` in this DB has extra cols `id_shop` + `head_seo_title` — an `INSERT … SELECT` must list columns explicitly or it fails.
  - **Menu:** repointed linksmenutop id 9 link → `/{iso}/content/14-artisans` (per-lang iso prefix) and renamed the AR label from التعاونيات (cooperatives) → **الحرفيون** (artisans). FR/EN label already "Artisans".
  - **Router:** `cms/page.tpl` → `{elseif $cms.id == 14}{include file='cms/_pages/artisans.tpl'}`.
  - **Template `cms/_pages/artisans.tpl`** (SCAFFOLD): self-contained bilingual (FR/AR/EN + RTL), same conventions as notre-univers (asset base, `$isRTL`, `$T` dict, future `$twiza_content.artisans` merge hook). Renders hero (`.ahero`, circle portrait `resp-oumaima-yahyai.jpg`) + intro + 4-card portrait grid (`.apeople`, uses existing `resp-*.jpg` artisan photos). Section wrapper `page-cms-14 twiza-home twiza-artisans`.
  - **CSS:** new `.twiza-artisans` block in `twiza.3.css` (after the univers RTL block, ~line 2021) — hero grid + `.ahero__circle` + `.apeople` portrait cards + responsive (@980/@560) + RTL.
  - **Verified:** FR+AR `/content/14-artisans` HTTP 200/0 err, Univers 200/0 err (breadcrumb gone visually), menu "Artisans" → 14-artisans, scaffold renders hero+grid on-brand.
  - **⏳ NEXT:** user will upload `shots/` reference images for the real Artisans design → flesh out `artisans.tpl` + `.twiza-artisans` CSS (and add a `twizacontent` "artisans" content group if BO-editing is wanted, mirroring `getUniversContent`).

## ▶ Notre modèle breadcrumb hide + Territoire Impact removal (added 2026-07-13) — DONE
- **Notre modèle (CMS id 10):** removed the "Accueil / Notre modèle" breadcrumb + the `<h1>Notre modèle</h1>` page-header that stacked above the own hero. Done via **CSS** in `twiza.3.css` (`body.cms-id-10 .breadcrumb, body.cms-id-10 .page-header{display:none!important}`), inserted at the top of the "NOTRE MODÈLE (CMS id 10)" section.
- **⚠ GOTCHA (cost time):** the obvious template fix — overriding `{block name='breadcrumb'}` in `cms/page.tpl` to conditionally include `_partials/breadcrumb.tpl` — causes **infinite recursion → 6GB memory-exhaust fatal (blank 500, no log)**, because the child `_partials/breadcrumb.tpl` itself contains a `{block name='breadcrumb'}`; including a partial with a same-named block *inside an override of that block* loops forever. Only the id-10 branch escaped (its override rendered empty). **Never override a block whose name collides with a block inside the partial it includes.** CSS `display:none` scoped to the `cms-id-10` body class is the safe route (body classes: `page-cms cms-id-10`). The 500 surfaced only after `_PS_MODE_DEV_=true` + cache clear showed the compiled-page.tpl fatal.
- **Territoire (Khémisset id 11 + Bejaâd id 12):** removed the "§ Impact" section (`.tp-impact`, `$T.imp`/`$IIC`) entirely from the shared `territoire.tpl` (was between §Filière/§4b and §Galerie). The running `$snum` counter auto-renumbers the following sections down by one. Copy-dict keys `s4_kicker`/`s4_h2`/`imp` remain (harmless, unused); `.tp-impact` CSS left in place (unused). Verified FR+AR 200 / 0 errors both territoires + notre-modèle.

## ▶ HOMEPAGE §2 « Notre modèle » full redesign (added 2026-07-13) — DONE
Rebuilt the homepage `#modele` section (`index.tpl` §2) to match the user's `shots/notre-modèle-section-new1.jpeg` + `notre-modèle-section-new2.jpeg`. The old `.model__grid` + CSS-built `.tw-hub` (nodes/logo-center/benefits) are **removed**. New structure = 3 bands, all BO-editable via twizacontent:
1. **Band A — « Pour les territoires »** (`.tm-terr`): eyebrow `hub_eyebrow` + big title `hub_h2` + 3 paragraphs (`hub_p1`,`hub_p2`, strong `hub_p3`) + orange CTA `hub_cta` (→ `getCMSLink(10)`) + italic note `hub_note`, LEFT; the **baked ecosystem image** RIGHT (`hubImg`, slot `hub`, default now `notre-modele-ecosystem.jpg` = copied from `shots/notre-modele-section-image.jpeg`, 1600×900 — nodes + benefits bar are IN the image, no more CSS hub).
2. **Band B — 6 step cards** (`.tm-steps`/`.tm-step`): `steps` repeatable, now 3 cols `t`/**`s` (new subtitle)**/`d`. Icon (`$STEPIC`, refreshed: mountains/people/vase/tag/storefront/heart-hands) + big faded number + Playfair title + orange/green subtitle + description + colored bottom rule; alternating orange/green accents.
3. **Band C — « Vente solidaire »** (`.tm-vs`): eyebrow `model_eyebrow` + pill `vs_pill` + title `vs_h2` + `vs_p1`/`vs_p2` + orange CTA `vs_cta` (URL `vs_url`, empty→`getCategoryLink(134)`) + green note `vs_note`, LEFT; **HTML/CSS infographic** RIGHT (`.tm-vs__info`) = title `vs_info_h` + 4-step flow (`vsflow` repeatable, fixed icons `$VSFLOWIC` bag/bar/rotate/person + numbered badges + arrow separators) + 3 artisan demo cards (`vsart` repeatable cols `n`/`c`/`s` + image slots `vsart0/1/2`, middle card `.is-top` crowned/highlighted, count chip `c` + `vs_sales_lbl`) + green impact bar (`vs_imp_h`/`vs_imp_p`, hand-heart icon).
- **Files:** `themes/twiza/templates/index.tpl` (§2 markup rebuilt; inline FR+AR `$T` fallbacks + `$STEPIC`/new `$VSFLOWIC`/`$CROWNIC`/`$HANDHEARTIC`/`$ARROWIC` vars + `hubImg` default + `vsartImg` var & BO swap); `themes/twiza/assets/css/twiza.3.css` (replaced old `.model__*`/`.flow`/`.fstep` block AND deleted the `.tw-hub` block → new `.tm-*` block + responsive + RTL arrow-flip); `modules/twizacontent/twizacontent.php` (`HOME_IMG_SLOTS` hub default + `vsart0/1/2`; `homeScalarKeys` +hub_p*/hub_cta/hub_note/vs_* ; `homeRepeatables` steps `+s`, `+vsflow`,`+vsart`; `homeImageMeta` +3; `homeFormGroups` group 3 rewritten « Pour les territoires » + new group 3b « Vente solidaire »; `homeDefaults` fr+ar all new keys/subtitles/vsflow/vsart). Verified: FR+AR HTTP 200/0 err; all 3 bands + 6 steps + 4 flow + 3 artists + impact render; CTAs → CMS10 / 134-art-textile; mobile stacks (steps 1-col, artists 1-col, info above text); `php -l` clean.
- **⚠ NOTE (same pattern as Bejaâd open item):** the user has **saved BO home content** in `configuration_lang` (`TWIZA_HOME`, FR 8KB / AR 9KB). `getHomeContent` = `homeDefaults` ⊕ stored (`array_replace_recursive`), so NEW keys always appear from defaults, but PRE-EXISTING keys show the stored values. Effect: the **6 step descriptions show the user's older, longer copy** (mockup uses shorter). Not a bug. To match the mockup exactly the user edits **BO ▸ Apparence ▸ Twiza — Contenu ▸ Accueil ▸ 3 · Modèle — Pour les territoires ▸ Étapes**, or authorize a targeted `configuration_lang` patch of `steps[*].d`.
- **REUSABLE:** any new homepage field MUST be added to `homeDefaults` (fr+ar) because when BO content exists the template does `{assign var=T value=$twiza_content.home}` (full replace) — a template-only key would render blank live. Repeatable subtitles survive over old stored rows because `array_replace_recursive` merges by index and keeps default-only sub-keys.

## ▶ START HERE (what to do the moment this session opens)
**Most recent work (2026-08-06) = the cart round, now complete END TO END** — the « ajouté au panier » dialog, the cart page, the order page's summary column, and the confirmation page after payment. See `▶ CONFIRMATION` and `▶ PANIER` at the top. **The whole buy path is skinned.** The confirmation round also fixed a **blank HTTP 500 on the Arabic confirmation page** (core `count()` on a string — see that entry; the guard in `tw-product-card.tpl` must not be removed). Before that, « Notre modèle » moved to the top of the homepage:

**« Notre modèle » moved to the top of the homepage (2026-08-06).** The order is now: hero shop CTA + reassurance strip → **« Notre modèle » (one section, four bands)** → univers → sélection → commercial banners → promos / meilleures ventes / nouveautés rails → savoir-faire → coopératives & artisans → pourquoi + chiffres → CTA final. The visitor is told what TWIZA is before being shown anything to buy. Moving one band up shifted every band below it, so four sections swapped colour (modèle white→cream, univers cream→white, sélection white→cream, bannières cream→white); everything from the promos rail down was already on the right foot. All nine bands alternate cream/white, FR and AR, verified by `node probe-bands.mjs`. One knock-on: `.tcard--soon` (the « bientôt d'autres territoires » ghost card) had a hardcoded cream fill chosen when `#modele` was white, so it now fills white inside a `.bg-cream` section. See the two `▶ HOMEPAGE` entries above. **Ask the user what's next before starting anything below** — the milestone list is older than this sprint.

**Standing milestone = F (RTL/Arabic) — DEFERRED/BLOCKED:** the user will provide a **JSON file of all page strings to translate** (via github/repo). **Do NOT start the F translation conversion until that file arrives.** Everything before F is done: C-visual ✅, Milestone E (full module re-hook audit) ✅, real catalog loaded ✅ (see `§9`), Rounds 3–5 polish ✅ (hero slider, header/hero hover fixes, homepage copy/photos, JS cache fix — see memory `twiza-theme-build.md`). Steps:
1. Read `§2 GOTCHAS` and `§3 file map` first, then smoke-test (`§10`) so you know the live state.
2. **If the user's translation JSON has arrived → start Milestone F** (`§8 F`): convert `index.tpl` + header/footer FR literals to `{l s='...' d='Shop.Theme.Twiza'}`, provide AR translations, add `dir="rtl"` for RTL langs, add RTL CSS, self-host an Arabic webfont. Nothing F-related started yet: `index.tpl` has 0 `{l s=}`, no `dir="rtl"`, no `head.tpl` override, 0 RTL CSS, no Arabic webfont, no `translations/` dir.
3. **If F is still blocked / user has new feedback → do that instead.** Any new CSS goes in **`themes/twiza/assets/css/twiza.4.css`**; any new JS in **`themes/twiza/assets/js/custom.4.js`** (NOT `custom.js` — must stay absent, see `§2.1`). Reference design in `/tmp/twiza-theme-src/.../design/` (**gone as of 2026-08-05 — see `§1` for how to recover it**).
4. Then **Milestone G — production prep** (last).
5. **You CAN see pages now** via Playwright (installed). Capture readable tiles and Read them:
   **Run every probe from `../twiza-tools/` now — they left the web root on 2026-08-25, see `▶ WEB ROOT`.**
   `node shotseg.mjs "https://twiza.pro/fr/<page>" shots/x 1700 1440` → reads `shots/x-00.png`, `x-01.png`… Also verify over HTTP (`§10`). (Headless Chromium lacks an Arabic font → Arabic text shows as □□□ tofu in shots only — cosmetic, fixed by the Arabic webfont in Milestone F.)

---

## 1. Environment
- **Working dir:** `/home/u811419378/domains/twiza.pro/public_html`
- **PrestaShop:** 8.2.0 · **DB prefix:** `qb0j_` · single shop (id_shop=1)
- **Languages:** id 1=en (inactive-ish), **2=fr**, **3=ar (DEFAULT, is_rtl=1)**. `/` → 301 `/ar/`.
- **DB creds:** in `app/config/parameters.php` (`database_*`). Connect pattern used throughout:
  ```php
  php -r '$p=(include "app/config/parameters.php")["parameters"];
  $m=new mysqli($p["database_host"],$p["database_user"],$p["database_password"],$p["database_name"]);
  $pre=$p["database_prefix"]; /* ... */'
  ```
- **Parent theme:** `themes/classic` (read its templates/CSS to find classes to override).
- **Source design (reference, NOT shipped):** was cloned at `/tmp/twiza-theme-src` (repo `github.com/Abouhtak/Prestashop-Twiza-Theme`, folder `design_handoff_prestashop_theme/`). Has README + `design/styles-bright.css` + `interactions-bright.js` + `Twiza Homepage Clair.html` + `images/` + `twiza-logo.webp`.
  - **⚠ 2026-08-05 — the clone is gone AND a plain re-clone no longer contains it.** When the theme was published to that repo, commit 1 (`chore: remove design-handoff mockup`) **deleted** `design_handoff_prestashop_theme/` from `main`. To recover the reference design, check out the **root commit** (the original handoff commit, `69c096e`, dated 2026-06-08 — the only commit that still carries the folder):
    ```bash
    git clone https://github.com/Abouhtak/Prestashop-Twiza-Theme.git /tmp/twiza-theme-src
    git -C /tmp/twiza-theme-src checkout 69c096e -- design_handoff_prestashop_theme/
    ```
    The repo is private, so this needs a GitHub token. Every `/tmp/twiza-theme-src/...` path quoted elsewhere in this file (e.g. `§4`) depends on doing this first.

---

## 2. CRITICAL GOTCHAS (read before editing)
1. **The active CSS file on disk is `themes/twiza/assets/css/twiza.4.css`** (NOT `twiza.css`, and no longer `twiza.3.css`). `config/theme.yml` declares `path: assets/css/twiza.4.css` and `path: assets/js/custom.4.js`, and **those are the only files present** — the `.3.` generation was renamed away. The numeric suffix is a cache-buster carried in the filename itself, so it increments on each cache-busting rename. **Always `ls assets/css/ assets/js/` and read `config/theme.yml` before editing** — never trust a version number quoted in this document, including this line. Editing a `.3.` file writes to a file PrestaShop never serves. *(Corrected 2026-08-05: this section said `.3.` long after the rename.)* The dated **"Files touched"** entries in the `▶` history blocks above still say `twiza.3.css` — that was the filename **at the time of those changes**; it is the same file, since renamed. They are left as written so the record stays honest.
2. **Caching:** the host has a proxy + CDN (`x-hcdn-*`, Hostinger). **`themes/twiza/assets/.htaccess`** now sends `public, max-age=60, must-revalidate` for css/js and `max-age=31536000, immutable` for fonts. **An edit is live within a minute on a plain reload** — no rename needed, same as before; only the first minute after an edit can serve the old file, and a hard reload skips even that. *(Rewritten 2026-08-25: this line said `Cache-Control: no-cache`, which is what it used to send along with `no-store`, `max-age=0`, `Pragma` and `Expires: 0` — i.e. "never keep a copy". Every page view re-transferred 82 KB of gzipped CSS.)* **⚠ The non-obvious part, measured: this CDN only performs conditional handling for objects it considers cacheable.** Under `no-cache`, and equally under `public, max-age=0, must-revalidate`, a request carrying a **matching ETag** still returned **200 with the full body**; with a positive max-age the same request returned **304 with 0 bytes**. A positive max-age is not an optimisation here, it is what turns revalidation on. **Do not "fix" a caching problem on this host by setting `no-cache` or `max-age=0` — that is the setting that disables 304s.** Not `immutable` for css/js, because the cache-buster is the hand-bumped digit in `twiza.4.css` and the file has been edited in place many times under the same name; enforce the rename and the block can become immutable.
3. **Child-theme asset URLs:** because `use_parent_assets: true`, `{$urls.theme_assets}` points to the **PARENT** (classic). Use **`{$urls.child_theme_assets}`** for twiza's own files (images live in `assets/img/twiza/`). `index.tpl` already does this with a fallback.
4. **Theme activation UNHOOKS third-party modules** not listed in `theme.yml`'s `modules_to_hook`. Two were already re-registered (see §5). If a module "doesn't work," check `hook_module` vs the module's `install()` `registerHook(...)` and re-insert the missing row.
5. **Homepage component CSS is scoped under `.twiza-home`**; inner-page skin is global. Header/footer use `.tw-*` classes.
6. **Full-bleed sections** use `margin-left/right: calc(50% - 50vw + var(--sbw)/2)`. *(Corrected 2026-08-08: this line read `calc(50% - 50vw)` and called it "scrollbar-safe" — that is exactly the belief that made every twiza page scroll sideways by half a scrollbar for two years.* `50%` *is half the ~1110px `.container` and EXCLUDES the scrollbar;* `50vw` *is half the viewport and INCLUDES it, so each section came out one whole scrollbar too wide. Avoiding `width:100vw` is NOT sufficient.)* `--sbw` holds the scrollbar's width — `0px` by default, which is correct for overlay scrollbars; `html{scrollbar-gutter:stable}` keeps the gutter reserved so it is a constant; `sbw()` in `custom.4.js` measures it from `innerWidth - documentElement.clientWidth`, and **`_partials/head.tpl` runs the identical snippet inline** so the value is right at first paint (from the body-bottom script alone the page paints half a scrollbar wide and visibly snaps). Measure with `node probe-hoverflow.mjs <langs> <widths>` — it drops Playwright's `--hide-scrollbars`, without which the bug is invisible (as it is on macOS, for the same overlay-scrollbar reason). **Verified 2026-08-08 over the whole grid: FR+AR × 1440/1920/1024/390 = 96 page-checks, 0 overflows, 0 errors.** The fix was first reported clean on `fr@1440` alone and the thread called closed there; six of the eight combinations had never been read. One combination is not the sweep. A healthy run reports `viewport 375` at a 390 window — 390 minus a real 15px bar; **if it reports `viewport 390`, the page had not grown a scrollbar yet and you are measuring a half-built page, not a layout bug** (that misreading produced a phantom 205px overflow on the homepage, which was an uninitialised slider track). `html{overflow-x:clip}` was tried live and did not even remove the overflow — do not retry it. The gap under the fixed header was classic `#wrapper{padding-top}` — killed via `body#index #wrapper{padding-top:0}` + `#wrapper{background:#fff}`.
7. **Verify everything over HTTP** (the assistant can't see screenshots reliably). Pattern:
   ```bash
   curl -sL -o /tmp/p.html -w "%{http_code}" "https://twiza.pro/fr/..."   # 200?
   grep -ciE 'Fatal error|Uncaught|syntax error' /tmp/p.html               # 0?
   # cache-bust a fetch with ?cb=$(date +%s)
   ```
8. **Clear cache after template/DB changes:** `rm -rf var/cache/prod` (safe; rebuilds).
9. **The probe harness can be the broken thing.** *(2026-08-08.)* `probe-hoverflow.mjs` closed its browser context only on the **failure** path — the clean-page branch `continue`d straight past the `ctx.close()` that sat after the `try/catch` — so a **passing** sweep leaked one context, and one renderer process, for every page it cleared. Twelve pages × three widths carried the account to ~593 threads against an LVE cap near 600, at which point Chrome could not spawn another renderer. **`browser.newContext()` and `newPage()` take NO timeout**, so the run did not fail a page and continue: it hung, silently, for 29 minutes, and the log went on looking like progress. Both fixed — `ctx.close()` in a `finally`, plus a 120s per-page deadline racing the whole unit including `newContext()`. The same combination went from wedged-after-29-minutes to 12/12 in ~90 seconds: the 80s/page it used to take was **entirely** the leak competing with itself. Three rules out of it: **a stalled log is not a slow log** — `stat` the file against the clock before believing a run is alive; **`pkill -9 -f headless_shell` matches the shell that runs it**, so write `'[h]eadless_shell'` or the wrapper kills itself before its last line; and **a probe fix can survive in the working tree only**. Every probe here was untracked by convention, so fixes lived nowhere but on disk, described by commits that did not contain them — a fresh clone kept the claims and lost the tooling. `probe-hoverflow.mjs` and `probe-scrollers.mjs` are tracked as of `131ed7a9` because they are the evidence for committed fixes; **every other `probe-*` / `shot-*` / `rtl-*` script is still untracked**, so the rule stands for all of them.

---

## 3. Theme file map (`themes/twiza/`)
```
config/theme.yml          parent: classic; use_parent_assets; loads twiza.4.css + custom.4.js (verify — see §2.1);
                          required image_types + full classic modules_to_hook; layouts.
preview.png               (copied from classic — replace with a real screenshot before packaging)
assets/
  .htaccess               no-cache for css/js (dev cache-buster)
  css/twiza.4.css         <-- THE stylesheet (fonts @font-face + homepage + header/footer + inner skin + UI fixes)
  js/custom.4.js          <-- THE script (count-up, sticky header, mobile menu, hero slider). NOT custom.js —
                          that file MUST stay absent or PS core re-adds a stale duplicate tag (see memory §Round 5).
  img/twiza/*.jpg|webp    18 design photos + twiza-logo.webp
  fonts/twiza/*.woff2     self-hosted Inter (300-700) + Playfair (400/500/600/700 + italics), latin subset
templates/
  index.tpl               homepage: 10 sections in .twiza-home; Section 4 = {widget name='ps_featuredproducts'}
  _partials/header.tpl    sticky single-tier; {widget} for ps_mainmenu/ps_searchbar/ps_shoppingcart; account+wishlist icons; mobile burger
  _partials/footer.tpl    brand+social(widget) / Découvrir / Coopératives / newsletter(widget) / legal CMS links
modules/                  theme template overrides:
  ps_shoppingcart/ps_shoppingcart.tpl                cart icon + count badge + dropdown
  ps_searchbar/ps_searchbar.tpl                      clean pill + inline SVG magnifier (no material-icons/clear)
  ps_emailsubscription/views/templates/hook/ps_emailsubscription.tpl   clean vertical newsletter form
  ps_featuredproducts/views/templates/hook/ps_featuredproducts.tpl     Twiza .product cards w/ real data
```

---

## 4. Design tokens (must match)
Colors: `--orange #F0901C`, `--orange-deep #D9790F`, `--orange-soft #FDEFD8`, `--orange-tint #FFF8EE`, `--green #4C8A56`, `--green-deep #3C7146`, `--green-soft #E8F1E8`, `--cream #FBF7F0`, `--white #FFF`, `--ink #2B251E`, `--muted #7C7167`, `--line #ECE2D2`.
Type: headings `'Playfair Display'` (accented words italic, color `--accent-deep`), body `'Inter'`. Radii 12/18/26px, buttons pill 100px. Sections alternate white↔cream. Khatem 8-point-star SVG watermark (in `:root --khatem`). Full token spec in `/tmp/twiza-theme-src/.../README.md` §3.

---

## 5. Module-compatibility fixes already applied (DB)
Theme activation unhooked third-party modules. Re-registered via `INSERT INTO qb0j_hook_module`:
- **landingpagecod** (id 217) → `displayFooterProduct` (id_hook 35), pos 2. Renders the COD **landing wrapper** (features/reviews/related, chrome-hiding, sticky "Acheter maintenant"). 36 products have landing enabled (`qb0j_product_landing.enable_landing=1`; many `hide_chrome=1`). Product 1168 is NOT landing-enabled; 1172 IS.
- **quickorder** (id 206) → `displayProductAdditionalInfo` (id_hook 63), pos 3. Renders the actual **`#qo-box` COD order form** (`quickorder/views/templates/hook/quickorder_form.tpl`). Appears on ALL product pages. landingpagecod's JS just *looks for* `.quickorder-form`.
- **PENDING audit:** other modules may have *partial* unhooks (a "zero-hooks" scan only catches fully-unhooked ones — those were just admin utils). TODO: for each active module, compare `install()` `registerHook([...])` vs rows in `hook_module`, re-add missing front-display hooks.

---

## 6. Menu (ps_mainmenu) — already configured (DB)
`MOD_BLOCKTOPMENU_ITEMS = LNK6,LNK7,LNK8,LNK9,LNK10,LNK11`. Custom links `qb0j_linksmenutop` ids 6–11 (langs 1/2/3), labels Accueil / Notre modèle / Univers / Coopératives / Régions / Marketplace → homepage anchors (`/fr/`, `/fr/#modele`, `#univers`, `#cooperatives`, `#territoires`, `#selection`). User can repoint to real categories/CMS in BO once catalog is built.

---

## 7. Milestone status
| # | Milestone | Status |
|---|---|---|
| A | Homepage (10 sections, design system) | ✅ done |
| B-1 | Twiza header + footer (real modules) | ✅ done |
| B-2 | Real featured products in Section 4 + menu relabel | ✅ done |
| C | Inner-page global brand skin (buttons/forms/listing/product/cart/checkout/account) | ✅ deployed |
| — | Module compat: landingpagecod + quickorder re-hooked | ✅ done |
| D-fonts | Self-hosted fonts (no Google) | ✅ done |
| UI fixes | pagination rebuilt, category themed, product polish, cart tweaks, search pill, newsletter, header gap | ✅ deployed |
| C-visual | Screenshot-driven polish: category, multi-page pagination, landing product, standard product, cart | ✅ **done** (Rounds 1–5 through 2026-06-10; hero slider, header/hero hover fixes, homepage copy/photos, JS cache fix) |
| — | Real catalog loaded by user (replaces AR test data); real logo uploaded | ✅ done (see `§9`) |
| **E** | **Module re-hook audit** — full audit of every active module's `install()` registerHook vs DB `hook_module` | ✅ **done** (hooks restored; theme.yml made self-healing — see memory `twiza-theme-build.md`) |
| **F** | **RTL / Arabic** (translatable text + AR + dir=rtl + RTL CSS + Arabic webfont) | 🔄 **CURRENT — DEFERRED: waiting on user's JSON of page strings. Don't start conversion until it arrives.** |
| G | Production prep: real cache headers + versioned assets, replace `preview.png` with real screenshot, remove dev `.htaccess` no-cache | ✅ **done 2026-08-25**, except one deliberate carve-out. The web root stopped serving the dev harness (`▶ WEB ROOT` — that was not tidiness, it was a publicly executable `probe-fav-setup.php`). Assets now send `max-age=60, must-revalidate` (css/js) and `immutable` (fonts), measured — see gotcha 2, and read it before touching cache headers on this host. `preview.png` is the homepage the theme actually renders. **Carved out: `immutable` for css/js**, which needs the filename bump to stop being manual. |
| H | **Portability** — de-hardcode shop ids (CMS 10–16, cats 134/2) + installer for CMS pages & menu | ✅ **Phases 1–3 done 2026-08-24/25.** 0 hardcoded ids left in the theme; templates and the module read `$twiza_map` from the « Pages & catégories » BO tab; `twizacontent` 1.4.0 creates the six brand pages and their menu entries on a shop that lacks them. **Only Phase 4 (copy → i18n) remains, and it is `(F)`.** Audit in `▶ PORTABILITY` |

---

## 8. NEXT MILESTONES (do strictly in this order)

### (current) C-visual — screenshot-driven inner-page polish
Driven by user screenshots. Backlog + URLs in `▶ START HERE`. Fix in `twiza.4.css`. Sign off each page with the user before moving on.

### (E) Module re-hook audit — **NEXT milestone after C-visual**
**Why:** activating the twiza theme silently dropped some third-party modules' hook registrations (confirmed: `landingpagecod`→displayFooterProduct, `quickorder`→displayProductAdditionalInfo — both already re-added). A plain "modules with zero hooks" scan only caught fully-unhooked ones (those were just admin utils). We need to catch **partial** unhooks.
**How:**
1. For every **active** module, read its `install()` (and any `registerHook(...)` calls) in `modules/<name>/<name>.php` to get the list of hooks it *intends* to register.
2. Compare against rows in `qb0j_hook_module` for that module.
3. For each missing **front display** hook (`display*`) that the active theme actually renders, re-register via `INSERT INTO qb0j_hook_module (id_module,id_shop,id_hook,position) VALUES (...)` at `MAX(position)+1` (pattern in `§5`). Skip admin-only/action hooks unless clearly needed.
4. Clear cache, smoke-test (`§10`), and spot-check affected pages.
5. Report the list of modules fixed. (Consider whether any should instead be added to `theme.yml` `modules_to_hook` so a future re-activation doesn't drop them again.)
**Output:** a table of `module → missing hook → re-registered? (y/n + why)`.

### (F) RTL / Arabic plan (agreed)
Default lang is **Arabic (RTL)**; `<body>` gets `.lang-rtl` BUT `<html>` currently has **no `dir="rtl"`**. Homepage/header/footer text is **hardcoded French**. Agreed approach: **make text translatable + user provides/reviews Arabic.**
Steps:
1. Convert hardcoded FR in `index.tpl` (+ header/footer literals) to `{l s='...' d='Shop.Theme.Twiza'}` (mind apostrophes — prefer `{l s="L'artisanat..."}` double-quotes). Watch for Smarty errors; test each chunk over HTTP.
2. Provide Arabic translations (theme `.xlf` in `themes/twiza/translations/ar-SA/` OR via BO Translations). Draft AR, user reviews.
3. Add `dir="rtl"` for RTL langs (override `_partials/head.tpl` or layout) so text/flex flow RTL.
4. Add RTL CSS overrides for `.tw-*` / `.twiza-home` components under `.lang-rtl` / `[dir=rtl]` (flip margins, text-align, the hero gradient, badges, nav underline, full-bleed unaffected). **Needs visual iteration with the user.**
5. Arabic webfont (Inter/Playfair are latin-only; Arabic falls back to system) — consider self-hosting an Arabic font (e.g., Cairo/Tajawal) for `.lang-rtl`. ✅ **DONE** — Cairo is self-hosted in 4 weights (`assets/fonts/twiza/cairo-400|500|600|700-normal.woff2`). Steps 1–4 remain open.

### (H) Portability — Phases 1, 2 & 3 DONE (2026-08-24 / 2026-08-25); only Phase 4 remains, and it is (F)
The full inventory and the verification record are in `▶ PORTABILITY` near the top of this file.

**⛔ The obvious approach does not work, and this is why the map is a map.** Routing on `link_rewrite` instead of raw ids looks like the clean fix. It is not: the slugs are **not language-stable**. From the DB, 2026-08-08:
```
10 fr notre-modele    11 fr khemisset    1 fr Livraison
10 ar notre-modele    11 ar khemisset    1 en delivery
10 en our-model       11 en khemisset    1 ar politique-de-livraison
```
Route on the slug and the brand pages silently stop routing on `/en/`. The anchor must be language-independent — which an id is, and which is why the ids stayed ids and moved into `Configuration` instead of becoming slugs.

**✅ The id map no longer exists in two places.** It used to: `twizacontent.php` carried a bare literal `10` plus `TERR_CMS`, `UNIVERS_CMS`, `TERRITOIRES_CMS`, `CREATIONS_CMS`, `CREATIONS_CAT` and `UNIVERS_ROOT_CAT`, while the theme carried its own copy in 23 call sites and 6 routing branches. Both now read `mapDefaults()` through `mapId()`. Two copies drift, and they drift silently: the module would serve one page's content into the template the theme picked for another.

| Phase | What | Effort |
|---|---|---|
| **1** | ✅ **DONE 2026-08-24** (`0bc92131`). All **15** `body.cms-id-*` selectors removed — the estimate of 12 was written before CMS 16 existed. Each of the five brand templates already emits its own marker on `<section id="content">` (`.twiza-model` · `.twiza-univers` · `.twiza-territory` · `.twiza-territoires` · `.twiza-creations`), and each marker appears on exactly one page root in the whole theme, so `body:has(.twiza-model) .breadcrumb` selects precisely what the id did. The territoire pair collapsed to one `.twiza-territory` rule, so a **new territory page now needs no CSS at all**. Verified by A/B — the pre-edit stylesheet served into the live pages via Playwright route interception, computed breadcrumb/page-header/`#wrapper` padding/territory margin/overflow compared over 14 loads: identical on every one. | small |
| **2** | ✅ **DONE 2026-08-25** — `76a016b9` map + BO tab · `b1c03280` module reads it · `b970a604` router · `4ac6ef2c` footer · `bc74db82` homepage · `9227a426` brand pages · `c06e7d0b` account/breadcrumb · `cd0e1a5a` docs · `48fb3ca4` the merge-not-replace fix. 14 keys in `Configuration:TWIZA_MAP`, edited at BO ▸ Twiza — Contenu ▸ « Pages & catégories ». Every call site keeps its old id as `\|default:`, so the module-absent floor is today's behaviour — measured, not assumed. `marketplace` defaults to `PS_HOME_CATEGORY`, so that key needs no configuring anywhere. 561 hrefs across 15 pages × FR/AR identical before and after. | medium — done |
| **3** | ✅ **DONE 2026-08-25** — `68567928` the installer · `f35a827c` the BO half · the 1.4.0 upgrade script. `ensureBrandPages()` creates the six missing pages in every installed language and writes their ids into `TWIZA_MAP`; `ensureMenuLinks()` fills the main menu **only on a shop whose menu is empty**. Called from `install()` (outside its return-value chain), from `upgrade-1.4.0.php` for shops already running the module, and from a button on the « Pages & catégories » tab that names what is missing before you press it. **No categories are created** — an invented category would be empty, and `marketplace` already defaults to `PS_HOME_CATEGORY`. Measured: one key pointed at id 999999 created exactly one page (#17, three languages, active, right category, `cms_shop` row present, per-language URLs resolving), the other five reported present, a second run reported the new one present, and the whole thing was rolled back to `TWIZA_MAP = false`. | medium — done |
| **4** | The ~2,300 lines of hardcoded FR/AR copy → translations or BO fields. See `(F)` above, which is the same work from the i18n side. | large |

**Where this leaves a clone.** Install the theme and this module on a stock PS 8.2 and the six brand pages are **created**, active, in every installed language, with their ids written into `TWIZA_MAP` — and if the shop's main menu is still empty, the five menu entries too. Nothing is left to do by hand except the three category keys, which are a human decision by design: `marketplace` already defaults to `PS_HOME_CATEGORY`, and the other two only matter once the shop has a catalogue worth pointing at. A clone is now faithful, not merely unbroken. *(Superseded the paragraph that stood here, which said the pages had to be created by hand — that was true until 2026-08-25.)*

**What Phase 3 does NOT do, on purpose.** It creates no categories and it will not touch a menu that already has entries. Both refusals are the same judgement: an installer that invents catalogue structure, or that appends to a menu somebody curated, produces damage that surfaces a week later through a customer rather than immediately through whoever installed it.

**Phase 4 is the one to push back on** — the copy is not incidental coupling, it is the brand, and lifting it out only pays off if someone other than TWIZA runs the theme.

---

## 9. Known content caveats (user's catalog, not theme bugs)
- **UPDATE (2026-06-10): real catalog now loaded.** The Arabic test data is gone. 5 active products with real FR names (*Bracelet en Cuivre*, *Tapis Berbère de Boujaad*, *Tapis Khemisset*, *Mricha en cuivre*, copper bottle). Real categories: `132` Cuisine (**0 products**), `133` Art du Métal (3), `134` Art du Textile (2). 37 products landing-enabled. Real logo uploaded (`logo-*.jpg`). **The old handoff URLs (1168/1172, cat 123) now 404** — current product URL format is `/fr/product/{slug}-{id}.html`. Catalog still small / partly seeded; some categories empty.
- `ps_featuredproducts` shows **8**; design wants **6** → BO → Modules → Featured products → Configure.
- **Social icons empty** by user choice (ps_socialfollow has no URLs; set in BO to show them).
- Wishlist heart on cards is **cosmetic**; listing "Voir" links to product page (real AJAX add-to-cart = later).
- Product tag uses `manufacturer_name` if set, else hidden.

---

## 10. How to verify a change (copy-paste)
```bash
cd /home/u811419378/domains/twiza.pro/public_html
rm -rf var/cache/prod 2>/dev/null
# pages to smoke-test
for u in "fr/" "fr/133-art-du-métal" "fr/product/bracelet-en-cuivre-1242.html" \
         "fr/product/tapis-berbère-de-boujaad-1244.html" "fr/panier?action=show" "fr/connexion" "ar/"; do
  code=$(curl -sL -o /tmp/x.html -w "%{http_code}" "https://twiza.pro/$u")
  echo "$code errs=$(grep -ciE 'Fatal error|Uncaught|syntax error' /tmp/x.html)  /$u"
done
# CSS deployed fresh?
curl -s "https://twiza.pro/themes/twiza/assets/css/twiza.4.css?cb=$(date +%s)" | grep -c "SOME_MARKER"
```
Rollback theme to commercial: BO → Design → Theme & Logo → use **PRS01001** (the previous active theme) → clear cache.

---

## 11. First things to do in the new session
1. Read `▶ START HERE`, `§2 GOTCHAS`, `§3 file map`.
2. `grep -n "UI CORRECTIONS\|GLOBAL TWIZA BRAND SKIN\|@font-face" themes/twiza/assets/css/twiza.4.css` to orient; smoke-test (`§10`).
3. **Take the user's screenshots and do C-visual** (category, multi-page pagination, landing product, standard product, cart) — fix in `twiza.4.css`, verify over HTTP, sign off each.
4. Then **Milestone E — Module re-hook audit** (`§8 E`).
5. Then **Milestone F — RTL/Arabic** (`§8 F`) — begin with translatable-string conversion of `index.tpl`.
6. Then **Milestone G — production prep**.
_Keep `MEMORY.md` / `twiza-theme-build.md` and this file updated as milestones complete._
