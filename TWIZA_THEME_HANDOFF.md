# TWIZA Clair — PrestaShop Theme · Continuation Handoff

> Paste this into a new session to continue exactly where we left off.
> It is self-contained: environment, what's built, gotchas, how to test, and what's next.

---

## 0. TL;DR
We're building **`themes/twiza`**, a **child theme of `classic`** for a live-ish **dev** PrestaShop **8.2.0** site (twiza.pro), reproducing a hi-fi design ("TWIZA Clair" — Moroccan artisan/coop marketplace, cream/orange/green, Playfair Display + Inter). Homepage, header/footer, real products, menu, inner-page brand skin, self-hosted fonts, and two module-compat fixes are **done**. **RTL/Arabic** is the main remaining milestone. The live active theme is twiza (we activated it during testing — site is a dev server).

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

## ▶ Univers breadcrumb hide + NEW "Artisans" page scaffold (added 2026-07-13) — DONE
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
**Current milestone = F (RTL/Arabic) — but DEFERRED/BLOCKED:** the user will provide a **JSON file of all page strings to translate** (via github/repo). **Do NOT start the F translation conversion until that file arrives.** Everything before F is done: C-visual ✅, Milestone E (full module re-hook audit) ✅, real catalog loaded ✅ (see `§9`), Rounds 3–5 polish ✅ (hero slider, header/hero hover fixes, homepage copy/photos, JS cache fix — see memory `twiza-theme-build.md`). Steps:
1. Read `§2 GOTCHAS` and `§3 file map` first, then smoke-test (`§10`) so you know the live state.
2. **If the user's translation JSON has arrived → start Milestone F** (`§8 F`): convert `index.tpl` + header/footer FR literals to `{l s='...' d='Shop.Theme.Twiza'}`, provide AR translations, add `dir="rtl"` for RTL langs, add RTL CSS, self-host an Arabic webfont. Nothing F-related started yet: `index.tpl` has 0 `{l s=}`, no `dir="rtl"`, no `head.tpl` override, 0 RTL CSS, no Arabic webfont, no `translations/` dir.
3. **If F is still blocked / user has new feedback → do that instead.** Any new CSS goes in **`themes/twiza/assets/css/twiza.3.css`**; any new JS in **`themes/twiza/assets/js/custom.3.js`** (NOT `custom.js` — must stay absent, see `§2.1`). Reference design in `/tmp/twiza-theme-src/.../design/` (re-clone if missing — `§1`).
4. Then **Milestone G — production prep** (last).
5. **You CAN see pages now** via Playwright (installed). Capture readable tiles and Read them:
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
- **Source design (reference, NOT shipped):** cloned at `/tmp/twiza-theme-src` (repo `github.com/Abouhtak/Prestashop-Twiza-Theme`, folder `design_handoff_prestashop_theme/`). Has README + `design/styles-bright.css` + `interactions-bright.js` + `Twiza Homepage Clair.html` + `images/` + `twiza-logo.webp`. If gone, re-clone.

---

## 2. CRITICAL GOTCHAS (read before editing)
1. **The active CSS file on disk is `themes/twiza/assets/css/twiza.3.css`** (NOT `twiza.css`). `config/theme.yml` declares the path as `assets/css/twiza.css?v=3` — but PrestaShop serves the file matching the path; the real edited file is **`twiza.3.css`**. Always edit `twiza.3.css`. (The `?v=3` was a cache-buster; the file is literally named with `.3.` from earlier mv/cp steps.) Confirm with `grep` before editing.
2. **Caching:** the host has a proxy + 7-day static cache. We fixed it with **`themes/twiza/assets/.htaccess`** (sets `Cache-Control: no-cache` for css/js). Changes now load on a **plain reload** — no rename needed. For production we should switch to proper cache headers + versioned filenames (pending).
3. **Child-theme asset URLs:** because `use_parent_assets: true`, `{$urls.theme_assets}` points to the **PARENT** (classic). Use **`{$urls.child_theme_assets}`** for twiza's own files (images live in `assets/img/twiza/`). `index.tpl` already does this with a fallback.
4. **Theme activation UNHOOKS third-party modules** not listed in `theme.yml`'s `modules_to_hook`. Two were already re-registered (see §5). If a module "doesn't work," check `hook_module` vs the module's `install()` `registerHook(...)` and re-insert the missing row.
5. **Homepage component CSS is scoped under `.twiza-home`**; inner-page skin is global. Header/footer use `.tw-*` classes.
6. **Full-bleed sections** use `margin-left/right: calc(50% - 50vw)` (scrollbar-safe). The gap under the fixed header was classic `#wrapper{padding-top}` — killed via `body#index #wrapper{padding-top:0}` + `#wrapper{background:#fff}`.
7. **Verify everything over HTTP** (the assistant can't see screenshots reliably). Pattern:
   ```bash
   curl -sL -o /tmp/p.html -w "%{http_code}" "https://twiza.pro/fr/..."   # 200?
   grep -ciE 'Fatal error|Uncaught|syntax error' /tmp/p.html               # 0?
   # cache-bust a fetch with ?cb=$(date +%s)
   ```
8. **Clear cache after template/DB changes:** `rm -rf var/cache/prod` (safe; rebuilds).

---

## 3. Theme file map (`themes/twiza/`)
```
config/theme.yml          parent: classic; use_parent_assets; loads twiza.css?v=3 + custom.js?v=3;
                          required image_types + full classic modules_to_hook; layouts.
preview.png               (copied from classic — replace with a real screenshot before packaging)
assets/
  .htaccess               no-cache for css/js (dev cache-buster)
  css/twiza.3.css         <-- THE stylesheet (fonts @font-face + homepage + header/footer + inner skin + UI fixes)
  js/custom.3.js          <-- THE script (count-up, sticky header, mobile menu, hero slider). NOT custom.js —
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
| G | Production prep: real cache headers + versioned assets, replace `preview.png` with real screenshot, remove dev `.htaccess` no-cache | ⏳ last |

---

## 8. NEXT MILESTONES (do strictly in this order)

### (current) C-visual — screenshot-driven inner-page polish
Driven by user screenshots. Backlog + URLs in `▶ START HERE`. Fix in `twiza.3.css`. Sign off each page with the user before moving on.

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
5. Arabic webfont (Inter/Playfair are latin-only; Arabic falls back to system) — consider self-hosting an Arabic font (e.g., Cairo/Tajawal) for `.lang-rtl`.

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
curl -s "https://twiza.pro/themes/twiza/assets/css/twiza.3.css?cb=$(date +%s)" | grep -c "SOME_MARKER"
```
Rollback theme to commercial: BO → Design → Theme & Logo → use **PRS01001** (the previous active theme) → clear cache.

---

## 11. First things to do in the new session
1. Read `▶ START HERE`, `§2 GOTCHAS`, `§3 file map`.
2. `grep -n "UI CORRECTIONS\|GLOBAL TWIZA BRAND SKIN\|@font-face" themes/twiza/assets/css/twiza.3.css` to orient; smoke-test (`§10`).
3. **Take the user's screenshots and do C-visual** (category, multi-page pagination, landing product, standard product, cart) — fix in `twiza.3.css`, verify over HTTP, sign off each.
4. Then **Milestone E — Module re-hook audit** (`§8 E`).
5. Then **Milestone F — RTL/Arabic** (`§8 F`) — begin with translatable-string conversion of `index.tpl`.
6. Then **Milestone G — production prep**.
_Keep `MEMORY.md` / `twiza-theme-build.md` and this file updated as milestones complete._
