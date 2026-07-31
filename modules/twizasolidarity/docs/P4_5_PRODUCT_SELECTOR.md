# P4.5 — Product and Combination Selector

Module `twizasolidarity` 0.5.0 · schema 4 · 2026-07-31

---

## 1. What was wrong

P4 shipped the offer form with a plain `<select>` populated by
`listProducts()`, which returns at most **50** rows. The store has **69**
products, so **19 were unselectable** — not hidden behind a filter, simply
absent. The form showed a truncation notice, which explained the symptom
without fixing it.

Reproduced before changing anything:

```
listProducts(): returned=50 total=69 truncated=true
UNREACHABLE from the form: 19 products
ids: 1139, 1168, 1170, 1172, 1174, 1176, 1185, 1188, 1194, 1195,
     1202, 1209, 1217, 1218, 1220, 1224, 1226, 1232, 1234
```

`searchProducts()` already existed and **nothing called it**. The capability
was written and never wired — the same class of gap as
`PointType::suggestedCapabilities()` in P3.5.

---

## 2. The endpoints

Three actions on `AdminTsCooperativeOffers`. **None is an API.**

| Action | Answers |
|---|---|
| `ajaxProcessTsSearchProducts` | "which products match this term?" |
| `ajaxProcessTsProductCombinations` | "what combinations does product N have?" |
| `ajaxProcessTsDescribeProduct` | "what is product N?" — for the edit form |

### Why these are secure

They are `ajaxProcess*` methods on a `ModuleAdminController`. PrestaShop's
Back Office dispatcher has already required an **authenticated employee** and a
**valid admin token** before any of them is reached — an anonymous or
token-less request never arrives. Each additionally re-checks `viewAccess()`
and answers `403 {"error":"forbidden"}` rather than returning data.

There is **no front controller** in this module, and a test asserts no class
extends `ModuleFrontController`. Adding one would put the catalogue on the
public internet.

`GET` is correct: these are read-only lookups that write nothing.

### What they return

```
id_product, name, reference, has_reference, active,
combination_count, display_label
```

Deliberately absent: **price, wholesale price, cost, margin, stock quantity,
supplier.** A search endpoint should return what is needed to choose a product
and stop there. A test asserts each forbidden field is absent from the shaping
method.

---

## 3. Search rules

| Rule | Implementation |
|---|---|
| Minimum length | 2 characters — below that a search is a table scan, and it is refused with `rejected: too_short` |
| **Exception: exact id** | a numeric term is a *lookup*, not a scan, so `7` is accepted. **This is what makes every product reachable**, whatever its name |
| Fields searched | id, translated name, `reference`, `ean13`, `upc` |
| Page size | 20 by default, hard-capped at 50 whatever the caller asks |
| Wildcards | `%`, `_` and `!` inside a term are escaped, with `ESCAPE '!'` declared — otherwise `%` would match the whole catalogue |
| Ordering | `active DESC, name ASC, id_product ASC` |

The trailing `id_product ASC` is not decoration. Without a unique tiebreaker,
two products sharing a name can swap places between queries, and the same row
is then returned on two pages — or skipped on both.

Verified: paginating a term matching 18 products in pages of 5 collected 18
rows, 18 unique, **0 duplicates**, and the same page twice was byte-identical.

---

## 4. The form

The `<select>` is gone. In its place:

- a **hidden `id_product` field** — this is what the form submits;
- a search box with live results, showing each product's reference (or a clear
  *No reference* placeholder) and a `disabled` badge where the product is
  inactive;
- a chosen-product panel with a **Change** button;
- a combination `<select>` reloaded when the product changes.

**Keyboard**: `ArrowUp` / `ArrowDown` move through results, `Enter` selects,
`Escape` closes. The list is a `role="listbox"` with `aria-selected` and
`aria-activedescendant`, and the result count is announced through an
`aria-live` region.

**Product status is information, not a blocker.** An inactive product is
flagged and remains selectable — preparing an offer for a product not yet
published is ordinary, and forcing publication first would push work in the
wrong order (ADR-050).

**Changing the product clears the combination.** Keeping it would submit a
combination of a different product, which the server rejects anyway — better
to make that impossible than to explain it afterwards.

**The sentinel is preserved.** The combination selector's first option is
`Whole product`, value `0`, never NULL ([ADR-043](DECISIONS.md)).

---

## 5. The client never decides

The JavaScript fills a hidden field. That is all it does.

On save, `buildContext()` re-reads the catalogue and rebuilds every fact the
validator needs — does the product exist, does the combination belong to it,
is the cooperative eligible — and `OfferValidator::validate()` decides.
A tampered request that submits combination 94 (product #1186) against product
#1235 is refused with *"The selected combination belongs to a different
product."*

Deleting the entire `<script>` block would make the form harder to use and
would not weaken a single rule. Without JavaScript the hidden id field is still
a submitted value, so the form degrades to "type the product id" rather than
becoming unusable.

---

## 6. Verified live

| Case | Result |
|---|---|
| Search by exact id | 69/69 products found |
| The 19 previously unreachable products | **19/19 now reachable** |
| `describeProduct()` for every product | 69/69 resolve |
| Search by translated name | matches |
| Product with no reference | `has_reference=false`, renders a placeholder |
| Empty / 1-char / `%` / `_` terms | rejected `too_short`, no rows |
| `%%`, `%a`, `__`, `a%` | 0 rows — wildcards cannot widen a search |
| Pagination | 18 collected, 18 unique, 0 duplicates |
| Product with no combinations | empty collection |
| Product with combinations | 3, all belonging to that product |
| Invalid product / combination id | empty, no error |
| Foreign combination submitted | refused server-side |
| Edit form on product #1139 | reloads and displays correctly |

**No product was modified**: an MD5 fingerprint over every product's
`date_upd`, `active` and `price` was identical before and after.

---

## 7. Known limitation

`listProducts()` is retained for the P4 truncation notice path but is no longer
how the form selects a product. It remains bounded, and nothing reads it to
build the selector.

---

## 8. Related

- [P4_COOPERATIVE_PRODUCT_OFFERS.md](P4_COOPERATIVE_PRODUCT_OFFERS.md)
- [P4_CATALOGUE_DATA_QUALITY.md](P4_CATALOGUE_DATA_QUALITY.md)
- [DECISIONS.md](DECISIONS.md) — ADR-043, ADR-049, ADR-052
