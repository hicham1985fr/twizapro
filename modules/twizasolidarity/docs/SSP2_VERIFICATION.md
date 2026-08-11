# SSP-2 — Verification

Module `twizasolidarity` 1.8.0 · schema 18 · 2026-08-08

---

## 1. Static suite

**10 046 assertions · 0 failures** (9 813 before SSP-2, **+233**).
604 topics; SSP-2 added **11** (594–604).

| Topic | Guards |
| --- | --- |
| 594 | the cardinality rule is in the schema; the migration refuses rather than repairs; the domain still refuses ambiguity |
| 595 | `$auth = true`; no second authentication; no cooperative id from the request; every refusal has its own message |
| 596 | the read model takes a `CooperativeContext`, not an int; a refused context yields an empty view; SSP-2 offers exactly two capabilities |
| 597 | **every** reader takes the tenant first with no default, returns nothing for zero, and scopes its SQL — counted for equality |
| 598 | no form, no input, no button, no submit, no write, no writing service |
| 599 | no competitor field, no market-wide aggregate, no colleague identity; recorded status and live readiness kept apart |
| 600 | the account link returns `''` for anybody without a granted context |
| 601 | the front controller reaches only the scoped repository |
| 602 | no SSP file writes stock, the ledger or a publication |
| 603 | schema 18 additive; version moved with it; the guard checks its own presence |
| 604 | 50 strings, both locales, zero missing, zero empty; logical CSS properties only |

**Existing tests were not weakened.** SSP-2 legitimately adds the module's first
front controller, its first front template and its fourth hook — three things
several topics from P1 through P13 asserted the absence of, as a proxy for
"this phase added no front-office output". The proxies were replaced by
`front_office_surface_is_ssp2_only()` and `accepted_module_hooks()`, which keep
the guarantee and keep holding: a *second* front controller, an unexpected
template or a *fifth* hook still fails. The rest is the arithmetic every schema
bump moves.

---

## 2. Live tenant isolation — 34 checks, 34 passed, zero residue

**TEST fixtures, clearly labelled.** Two cooperatives with *different* prices
(77.50 / 88.50) and *different* stock (11 / 22 units), so "A sees A's numbers"
is a claim about data rather than about empty sets.

| Group | Result |
| --- | --- |
| **cardinality** | second cooperative for the same customer refused, naming the one they hold; **the database refused it too when the service was bypassed entirely**; a second person for the same cooperative allowed |
| view | A sees `TEST-SSP2-A`, price 77.50, 11 units, 2 people; B sees `TEST-SSP2-B`, 88.50, 22 units, 1 person |
| **leakage** | A's entire serialised view contains no trace of `88.5` or `TEST-SSP2-B`; B's contains no `77.5` or `TEST-SSP2-A`; no market-wide total exists |
| forged id | `id_ts_cooperative = B` in `$_GET`, `$_POST` **and** `$_REQUEST` — A still sees A, at A's price |
| refused contexts | cooperative 0 returns null/empty/zero; a revoked user gets an empty view with no identity and no stock |
| audit | 7 events recorded; none attributes B's customer to A's cooperative |
| business data | `stock_available` byte-identical, product 1253 still 66, no order appeared |

Every fixture removed in dependency order. **Residue: none.**

---

## 3. HTTP, paced at ≥1.5 s

| Request | Result |
| --- | --- |
| `/ar/module/twizasolidarity/cooperativespace` | **302** → `/ar/connexion?back=…` |
| `/fr/module/twizasolidarity/cooperativespace` | **302** → `/fr/connexion?back=…` |
| `index.php?fc=module&…&controller=cooperativespace` | **302** → same |
| following the redirect | **200**, PrestaShop's own login page |
| cooperative data in the response | **0 matches** |

Spacing respected throughout — the host's rate limiter manufactured false 500s
during ADMIN-BO-STABILITY-1 and would do so again.

---

## 4. Mutation evidence — 11 of 11 caught

| # | Mutation | Caught |
| --- | --- | --- |
| 1 | the offer query drops its tenant predicate | ✅ *(survived first)* |
| 2 | the stock summary drops its tenant predicate | ✅ *(survived first)* |
| 3 | a reader defaults its tenant to zero | ✅ |
| 4 | the front controller trusts a cooperative id from GET | ✅ |
| 5 | the front controller drops `$auth` | ✅ |
| 6 | the page grows a form | ✅ |
| 7 | the account link is shown to every customer | ✅ |
| 8 | the read model accepts a bare identifier | ✅ |
| 9 | the generated cardinality column is renamed away | ✅ *(survived first)* |
| 10 | the migration silently accepts conflicting memberships | ✅ *(survived first)* |
| 11 | readiness stops depending on the product being active | ✅ *(survived first)* |

**Five survived the first pass, and each exposed a real slack in a test:**

- topic 597 asserted `$scoped >= $selects - 1` — slack that let a tenant
  predicate be dropped **twice**. Now `assertSame($selects, $scoped)`, plus a
  per-method check so a failure names the reader.
- topic 594 looked for the column *name* anywhere in the section; renaming the
  declaration left the name behind in the index that referenced it. Now the
  **declaration** is matched.
- topic 594 checked the migration's conflict *query* existed; disabling the
  branch left the query in place. Now the **branch and its message** are
  matched.
- topic 599 checked `product_active` appeared; replacing the expression left the
  variable assigned above. Now the **expression** is matched.

Every one of these topics looked complete and was not. That is what mutation
testing is for.

---

## 5. Diagnostics

**613 checks · 3 problems** (610 before; **+3** SSP-2 checks).

The three are the same three known pilot warnings —
`offer_product_without_reference`, `offer_product_tax_quality_warning`,
`coexistence_oversell_risk_rows` — all `warning`, all pre-dating this phase.
**Zero new problems, zero errors.**

Added: `access_cardinality_guard_missing` (the generated column and its unique
index still exist — a restored dump can drop a generated column and leave the
rule intact in code while the guarantee is gone), `access_space_trusts_request_cooperative`,
`access_space_write_action_present`.

`front_office_beyond_contract_block` was widened from one allowed template to
three. It fired correctly on first run — the check was right and the list was
stale. A fourth template still fires it.

**A defect found by the diagnostic reporting itself.** The write-action check
scanned the template for `<form>` and found the sentence *"there is no
`<form>`"* in the template's own header. Smarty comments are now stripped
first. This is the **fifth** occurrence of that defect class in this module
(settlement, P14 refunds, P15 publication policy, P17's walker check).

---

## 6. Migration

Schema 17 → 18: one generated column, one unique index, one tab pass, one hook.
No table, no data migration, no business row.

Run **twice in a row** against the live database:

```
before : schema=17 ps_module=1.7.0 col=NO  idx=NO  rows=0 hooks=3
run 1  : true
after1 : schema=18 ps_module=1.8.0 col=yes idx=yes rows=0 hooks=4
run 2  : true
after2 : schema=18 ps_module=1.8.0 col=yes idx=yes rows=0 hooks=4
drift  : none
```

---

## 7. Back office

All **twelve** tabs constructed and rendered with an authenticated employee
context, paced at ≥1.5 s. Twelve OK, zero unresolved Smarty markers.
`AdminTsCooperativeUsers` renders its empty state plus the new lookup panel.

---

## 8. Fingerprints — before and after the phase

| | before | after |
| --- | --- | --- |
| `stock_available` | 77 rows / 19 581 units · `0eaff13afb0fa43db786ebfc5a7b76d6` | **identical** |
| product 1253 | 66 | 66 |
| ledger movements | 1 (+3 units) | 1 (+3 units) |
| cooperative 303 / sales point 272 / locations 896, 897 | unchanged | unchanged |
| offer 289 / batch 677 / publication 111 | approved / open / reverted | unchanged |
| orders · customers · employees · products | 596 · 1072 · 23 · 69 | unchanged |
| memberships · audit events | 0 · 0 | **0 · 0** |
| coexistence mode | `observe` | `observe` |
| hooks | 3 | **4** |
| `ts_*` tables | 58 | 58 |

**No real membership was created.** See §"What is still missing" in the phase
report.

---

# SSP-2 closure — authenticated live acceptance (2026-08-10)

## 9. Owner-performed authenticated browser acceptance

**The browser session was performed by the product owner, not by this harness.**
The automated checks in §3 above are anonymous HTTP only; no authenticated HTTP
request was ever issued by the tooling, and no customer session was forged.

Membership: **customer #140 ↔ cooperative #303, role `operator`**, granted by
employee #1 on the owner's explicit written authorisation.

Reported by the owner, French and Arabic:

| | FR | AR |
| --- | --- | --- |
| cooperative | Coopérative Pilote TWIZA · PILOT-001 · Casablanca-Settat | PILOT-001 |
| standing | approuvée / vérifiée · rôle opérateur | approved / verified / operator |
| counters | 1 offer · 1 ready today · 3 ledger units · 1 person | identical |
| offer | 60.00 MAD · 1 à 3 jours · approuvée · supply today **Oui** | identical |
| stock | 3 units · 1 batch · 1 location | identical |
| write controls | **none observed** | **none observed** |
| other tenants | **nothing observed** | **nothing observed** |
| RTL | — | structurally correct |

Every figure matches what the read model returns for cooperative 303 when
resolved from customer #140, computed independently here.

---

## 10. The defect live acceptance found, and only live acceptance could

**Symptom.** Anonymous → clean `302` to the login page. Signed in → PrestaShop's
404, in both languages, through the friendly URL *and* through
`index.php?fc=module`.

**Root cause, traced rather than guessed.** `FrontController::init()` ends with
`canonicalRedirection()`, which compares the requested URL against
`getPageLink($this->php_self)`:

```
getPageLink('cooperativespace')        → index.php?controller=cooperativespace
rows in ps_meta for "cooperativespace" → 0
```

A module controller is not an ordinary page, so that target does not exist. The
browser was redirected to it and got a 404.

**Why every automated check passed.** The `$auth` guard redirects an anonymous
visitor *earlier* in `init()`, so the canonical step is never reached. The
anonymous probe answered `302` and looked healthy. Only somebody signing in
could reach the fault — which is the entire argument for requiring live
acceptance before closing a phase.

**Correction.** `canonicalRedirection()` overridden to return. The precedent was
already in this installation: `cooperativemaker/controllers/front/detail.php`
does exactly this. Nothing is lost — canonicalisation collapses duplicate
product URLs for search engines, and this page has one URL, sits behind
authentication and must never be indexed.

**Scope, verified after the fact.** The commit adds 36 lines to the controller
(34 of them comment), 53 to the suite, and an 8-line directory guard. It removes
nothing: `$auth = true`, the context service, the no-argument `resolve()` and
the read model are all still present. It adds nothing: the controller, read
model and repository still contain no `Tools::getValue`, no superglobal, no
`postProcess()`, no write of any kind.

**Regression guard.** Topic 605, which also pins the rule for every future SSP
front controller: *set `php_self`, override `canonicalRedirection`*. Removing
the override fails the suite.

---

## 11. FR/AR product-name investigation

The FR page showed *"Bracelet Magnétique Artisanal en Cuivre Élégance &
Bien-être"*; the AR page showed *"Bracelet en cuivre artisanal"*. Traced
read-only, end to end.

```
offer #289 → id_product 1253, id_product_attribute 0
product 1253 → active=1, 1 product_shop row, 1 shop in the installation
ps_product_lang for 1253 — three rows, all shop 1:
   lang 1 (en, inactive) "Bracelet en cuivre artisanal"
   lang 2 (fr)           "Bracelet Magnétique Artisanal en Cuivre  Élégance & Bien-être"
   lang 3 (ar)           "Bracelet en cuivre artisanal"
repository returns, per language : exactly the row above — never NULL
read model exposes, per language : exactly the same string
cooperative in every case        : PILOT-001
```

| Question | Answer |
| --- | --- |
| **A.** Are FR and AR reading their own `product_lang`? | **Yes**, deliberately — the repository joins on `(id_product, id_lang)` |
| **B.** Are both strings stored translations of the same product? | **Yes** — both are rows of product 1253 |
| **C.** Is fallback occurring? | **No.** Both languages have their own row and neither is NULL |
| **D.** Wrong product / language / shop / stale offer? | **No.** One offer, one product, one shop, no combination |
| **E.** Is tenant isolation preserved? | **Yes** — PILOT-001 in every language |

**EXPECTED CATALOGUE LOCALISATION DIFFERENCE — NO SSP DEFECT.**

Recorded as an observation and deliberately not acted on: the Arabic
`product_lang` row for 1253 holds the short Latin-script name rather than an
Arabic translation. That is catalogue data quality, it predates SSP-2, and
SSP-2 is forbidden from touching product translations.

---

## 12. Layout

`views/css/ssp.css` contains **no** `position: sticky`, no `position: fixed`, no
`z-index` and no `top` offset. Its only positioning is one `position: absolute`
— the visually-hidden table header in the mobile card layout. The page renders
inside the theme's ordinary `page_content` block, in the same place as every
other content page.

The one `position: sticky` in the store belongs to the theme and is scoped to
`.twiza-territory .tp-figure`, a different page.

**NO VERIFIED SSP-2 LAYOUT DEFECT.** The heading's proximity to the header in
the screenshot is the theme's own behaviour or scroll position; nothing in
SSP-2 could produce it, and no CSS was changed.

---

## 13. Closure state

| | |
| --- | --- |
| suite | **10 050 / 0** · 605 topics |
| lint | **255 module PHP files · 0 errors** |
| diagnostics | **613 checks · 3 problems** — the same three known pilot warnings, no error |
| tenant isolation, re-run live | **34 / 34**, zero residue |
| refused contexts, re-checked | anonymous · no membership · revoked · ambiguous — all four yield an empty view |
| cardinality guard | `STORED GENERATED` column + unique index, both present |
| `stock_available` | 77 rows / 19 581 units · `0eaff13afb0fa43db786ebfc5a7b76d6` |
| product 1253 | **66** |
| ledger | 1 movement, +3 |
| publication 111 | `reverted` |
| reservations / fulfilments / settlements / returns | 0 / 0 / 0 / 0 |
| orders | 596 — none created by this verification |
| membership | 1 active, customer #140, **left in place** |
| SSP audit events | 11 |

**No cache was cleared during closure.** The one clear performed during
diagnosis — `Tools::clearAllCache()` plus `var/cache/prod/class_index.php` — is
recorded in §10 as a step that changed nothing and did not fix the fault.

**The closure verification wrote eleven audit rows and nothing else.** Ten are
`context.resolved`: some from the owner's page loads, some from the read-only
traces above, because SSP-1 records every context resolution by design. The
eleventh is the `membership.granted` event. No business row was created,
modified or deleted.

## What SSP-3A's mutations later found in these same topics (2026-08-11)

Topic 599 was restated once more. SSP-3A **deleted** the private expression it
pinned — the read model asks `OfferSupplyEligibility` now — so the topic was
pointing at code that no longer existed. It pins the replacement invariant
instead: `decide()` is used, and `$ready = $productActive` is gone.

And the same lesson arrived twice more, in topics written during SSP-3A itself.
607 asked whether the string `OfferSupplyEligibility` appeared anywhere in a
file; deleting the call and leaving the `use` statement passed, four separate
mutations over. 608 asked whether a `LEFT JOIN product` appeared anywhere in a
file; `AvailabilityRepository` has a second query that also joins the catalogue,
and it vouched for `supplyOffers()` after that join turned `INNER`.

A whole-file assertion about a method is not an assertion about that method.
Both now read a named method's body through a shared `php_method_body()` helper,
and topic 597 — which had its own 1600-character copy of the same idea — was
refactored onto it.
