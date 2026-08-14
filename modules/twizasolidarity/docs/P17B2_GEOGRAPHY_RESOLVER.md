# P17-B.2 — Morocco geography reference and the customer address → region resolver

**Status:** delivered as architecture; **stopped short of national reference data**
by §33 of the brief. See *Reference dataset* below.

**Schema 24 · module 1.14.0 · 2026-08-14**

---

## 1. What this phase does and does not do

It answers **"what geographic facts can TWIZA reliably derive from this
address?"** — and nothing else. It ranks no seller, favours no locality,
calculates no priority, assigns no order and creates no fairness weight
(ADR-240). P17-D may later use the facts; this phase makes them measurable.

## 2. The existing geography model was adequate

Audited before anything was built. Since schema 2 the module has had:

| Table | Shape |
|---|---|
| `ts_geo_region` (+`_lang`) | PK, `code` UNIQUE, `active`, `position`; names per language |
| `ts_geo_province` (+`_lang`) | PK, FK `id_ts_geo_region` NOT NULL, `code` UNIQUE, `area_type` (`province`/`prefecture`), `active`, `position` |
| `ts_geo_city` (+`_lang`) | PK, FK region NOT NULL, FK province NULL, `code` UNIQUE, `postal_code`, `latitude`/`longitude` NULL, `active`, `position` |

`ts_cooperative` and `ts_sales_point` both carry region/province/city plus
coordinates. Province and prefecture are already one level with a type
discriminator, which is what §4 asks for.

**Nothing was replaced.** What was missing was not the model but the bridge
from what a customer *typed* into it. Two tables were added for that bridge and
no more:

- `ts_geo_alias` — `(scope, alias_normalised)` UNIQUE. One alias, one target.
- `ts_geo_postcode` — `postcode` UNIQUE, denormalised region/province/city
  chain, `is_ambiguous`.

Seven nullable columns were added to `ts_allocation_opportunity` for
provenance. No column was added to `ts_cooperative`; SSP-2B already governs
seller geography as a reviewed field and this phase created no second system
(§17, §24).

## 3. Reference dataset — the stop condition

§5 forbids inventing province and city lists from memory. The repository was
searched first:

| Candidate | Verdict |
|---|---|
| `RegionSeeder.php` | The **12 regions**, accepted at P2, with FR/AR/EN names and ISO-style codes. Authoritative. Untouched. |
| `modules/landingpagecod/.../PromptBuilder.php` | A sentence naming 20 cities inside a language-model prompt. No codes, no parents, no postcodes. Not a dataset. |
| `modules/twizacontent/twizacontent.php` | Editorial copy mentioning one province. |
| `module_expemplaire/ets_marketplace/sample-import-file.csv` | Third-party module, out of bounds, and a product sample. |
| PrestaShop `state` table | **0 rows** for Morocco. `contains_states` off; **0** addresses carry a state. |

No authoritative province / city / postcode dataset exists locally, so §33
applies: the schema and the resolver were built, the exact import templates were
generated, and **national data population did not happen** (ADR-238).

`sql/geography/README.md` holds the full specification. Templates are written
by the parser itself:

```bash
php modules/twizasolidarity/cli/geography-import.php --templates=/some/dir
```

## 4. Normalisation

`GeoNormaliser` folds only what makes one word comparable to itself: case,
padding, repeated whitespace, punctuation (to a separator, not to nothing),
curly apostrophes, Arabic-Indic digits, zero-width marks, tatweel, and Latin
diacritics. `normalise()` is **idempotent**, asserted over every sample.

It **transliterates nowhere** (ADR-235). `script()` reports `latin` / `arabic` /
`mixed` / `none`, and mixed-script input is refused from canonical matching so
it must pass through an alias a person accepted.

`isPlaceholder()` recognises the absence of an answer: `-`, `--`, `.`, empty,
`City`, `à définir`, and anything under three characters. Every literal is
traceable to a line of code, not to a suspicion — `-` and `City` are written by
`quickorder/controllers/front/submit.php` at lines 276/449 and 501.

## 5. Postcode

`PostcodeFormat` keeps two questions apart:

- **well-formed** — exactly five digits;
- **informative** — well-formed *and* not a software placeholder.

`00000` is well-formed and never acted on (ADR-237). `classify()` returns
`ok` / `absent` / `malformed` / `software_placeholder`, which is what lets the
coverage report count each cause separately.

## 6. Resolution order

Derived from measured data quality, not accepted from the brief unchanged:

1. **Country gate.** Not Morocco → `unsupported_country`, no Moroccan region,
   before any lookup. Morocco is resolved by ISO code, never a hard-coded id.
2. **Informative postcode**, unambiguously mapped → `exact_postcode` with the
   whole chain.
3. **Canonical city name** → `exact_city`. Several matches: if a postcode has
   already fixed a region and exactly one candidate sits in it, that is evidence
   and resolves; otherwise `ambiguous`, carrying **no region**.
4. **Accepted alias** (city scope) → `exact_alias`.
5. **Province** name or alias → `province_only`. **Region** → `region_only`.
6. Whatever an ambiguous postcode established alone → `region_only`.
7. Otherwise `unresolved`, with the reason naming the missing part.

`id_state` is **not consulted**: it is zero on every address on this shop and
PrestaShop has no Moroccan states, so a branch reading it could never be
covered by real data. The street address is never parsed (§10).

Precedence is a comparison — `LocalityConfidence::strongerThan()` — rather than
an ordering of `if`s, so a reordered branch cannot silently let weak evidence
override strong (§12).

## 7. The answer

`LocalityResolution` is immutable with a private constructor. Every named
constructor takes a reason, and `resolved()` **drops** a region offered with a
non-resolving confidence rather than storing a half-answer (ADR-239).

| Class | Meaning |
|---|---|
| `exact_postcode` | Postcode mapped to exactly one place |
| `exact_city` | City name matched a canonical city |
| `exact_alias` | City name matched an accepted alias |
| `province_only` | Province identified, city unknown |
| `region_only` | Region identified, nothing narrower |
| `ambiguous` | Evidence pointed at more than one place — **resolves nothing** |
| `unresolved` | Nothing usable in the address |
| `unsupported_country` | Outside Morocco |

`suggestion()` is a near-miss for a human curating aliases, produced only by
`suggest()` — a method the resolution path never calls (§13).

## 8. P17-B integration

`AllocationOpportunityObserver` resolves **once per opportunity** and passes the
answer to every candidate. The header now carries the resolved region, province,
city, country-supported flag, confidence class, source, reason, ambiguity flag
and resolver version.

`locality_resolution` changed meaning — it used to hold a `LocalityFact` and
wrote `same_region` whenever a region resolved, claiming a comparison no seller
had taken part in. It now holds the confidence class. Zero rows existed, and
nothing was migrated (ADR-241).

The customer/seller comparison stays on the **candidate**, in `locality_fact`,
where `LocalityFact::compare()` already lived (§18). No second same-region
helper was written.

**Fail-safe (§21).** A resolver failure yields `locality_unknown`, never an
observer failure. Proved behaviourally: with the reference query throwing, the
order is still observed, the opportunity is still written, and the reason reads
`resolver_exception`. `geo_observer_requires_locality` is an **ERROR** diagnostic
watching for a guard clause that would skip unresolved orders — which would
silently drop 99% of them and bias the record invisibly.

## 9. Coverage — measured, not targeted

Read-only over this shop's real addresses on 2026-08-14:

| | all addresses | delivery addresses on orders |
|---|---|---|
| total | 858 | 602 |
| Moroccan | 853 | 602 |
| informative postcode | 37 (4.3%) | 3 (0.5%) |
| usable city name | 95 (11.1%) | 2 (0.3%) |
| **either — the ceiling on any resolver** | **99 (11.6%)** | **4 (0.7%)** |
| postcode = `00000` | 706 (82.8%) | 599 (99.5%) |
| postcode absent | 110 (12.9%) | 0 |
| resolved to a region | 0 | 0 |

Two separate facts, deliberately reported separately:

- **What the address carries** is a fact about the checkout that collected it.
  No amount of reference data changes it.
- **What the resolver resolved** is a fact about the reference data, which is
  currently empty below region level.

**Verdict: INSUFFICIENT FOR ALLOCATION POLICY.** Even a complete, perfect
national dataset would resolve at most **0.7%** of order addresses, because
`quickorder` collects no postcode and defaults the city to `-`. The dataset is
necessary and not sufficient; the address form is the larger problem, and it
lives in a module this phase may not modify.

Re-measure:

```bash
php modules/twizasolidarity/cli/geography-coverage.php --orders
```

## 10. Governance of the reference

§23: minimal mutation surface. National geography is **not** casually editable.
The only write path is a CLI importer that is **dry-run by default**, validates
the file **in full** before writing anything, and refuses a file with any error
— a half-imported province list is worse than none. No BO CRUD was added for
aliases or postcode mappings; the existing read/write geography screen is
unchanged.

Import order: `provinces → cities → postcodes → aliases`.

## 11. Diagnostics

Eleven added, all zero on this installation (671 checks total). The ones that
matter are guards against failures only now possible:

- `geo_postcode_placeholder_mapped` (**ERROR**) — a mapping for `00000`.
- `geo_resolver_writes_address` (**ERROR**) — a write to `address` anywhere in
  the geography layer.
- `geo_observer_requires_locality` (**ERROR**) — an unresolved locality treated
  as a reason to stop observing.
- `geo_locality_without_provenance` (**ERROR**) — a stored region with no record
  of how it was derived.

Checks that already existed — `province_missing_region`,
`city_province_region_mismatch` — were **not duplicated**.

## 12. Two accepted invariants restated

Neither was weakened; both were pointed at what they always meant.

**Topics 281 and 339** read `substr($sql, $start)` — from their table to the
**end of `install.sql`**. They passed for eighteen schema versions because no
later table declared a forbidden word, and `ts_geo_postcode` was simply the
first to declare `postcode`. Bounded to the statement they name via
`ts_create_table_block()`, they are strictly stronger. Bounding also revealed
that **`ts_cart_context` has no `id_order` column** — the assertion "and so is
the order" had been passing on a match three thousand lines away. It now asserts
the truth: a cart context predates its order, and the link lives on
`ts_order_context`.

**Topics 35 and 122** forbid any function named `*import*`. The invariant is
"nothing imports or links **legacy records automatically**" (ADR-016).
`GeographyImporter` is exempted **by name**, never by loosening the pattern, and
the exemption is paid for with three new assertions: no install, upgrade, hook or
controller path names it; it names no business table; and its only entry point
refuses anything that is not the command line.

## 13. What this phase did not do

- No allocation engine, ranking, weight, quota or distance penalty (§37).
- No coordinates, no geocoding, no external HTTP at runtime (§5, §19).
- No fuzzy authoritative match (§13, ADR-236).
- No customer-address write, ever (§16, ADR-234).
- No historical backfill (§20, ADR-241).
- No change to `quickorder`, the theme, or PrestaShop core.
- No seed of national reference data (§33, ADR-238).
