# P4 — Catalogue Data Quality

Module `twizasolidarity` 0.5.0 · schema 4 · 2026-07-31

Offers are the first TWIZA feature to depend on the PrestaShop catalogue, and
the catalogue has known problems. This document says what P4 does about them:
**it reports, and it repairs nothing.**

---

## 1. What P0 found

| Finding | Scale |
|---|---|
| Products on the demo tax group "US-DC Rate (6%)" | **65 of 69** |
| Products carrying a `reference` | **0** |
| Products carrying `ean13` or `upc` | **0** |
| Active products | 16 of 69 |
| Products with combinations | 2 (six combinations total) |

None of this is TWIZA's to fix. A tax group is a **business decision with
financial consequences** — a module that silently rewrites one silently changes
what customers are charged. See [ADR-050](DECISIONS.md).

---

## 2. What blocks, and what only warns

Only **structural** failures block activation. Editorial ones do not.

| Condition | On the offer form | Blocks `active = 1`? |
|---|---|---|
| product no longer exists | error | **yes** |
| combination no longer exists | error | **yes** |
| combination belongs to another product | error | **yes** |
| product disabled in the catalogue | warning | no |
| product has no `reference` | warning | no |
| combination has no `reference` | warning | no |
| product has no name in the default language | warning | no |
| product uses a flagged tax rules group | warning | no |

The first three make the offer meaningless — there is nothing to supply, or the
thing referenced belongs to something else. The rest make it *untidy*, which is
a real problem for a different person to solve.

An inactive product deliberately does **not** block: preparing an offer for a
product that is not yet published is ordinary, and forcing publication first
would push work in the wrong order.

---

## 3. Where the warnings appear

**On the offer form** — `ProductCatalogue::qualityWarnings()` returns the
warnings for the offer's product and combination, each flagged `blocking` or
not, and the template explains each in plain language.

**On the health page** — three read-only checks cover the whole set:
`offer_product_without_default_name`, `offer_product_without_reference`,
`offer_product_tax_quality_warning`. All three are **warnings**, never errors.

---

## 3.1 Every product is selectable

P4's offer form could reach only the first 50 of 69 products. P4.5 replaced
that selector with a bounded, paginated search that reaches every product by
id, name, reference, EAN or UPC. See
[P4_5_PRODUCT_SELECTOR.md](P4_5_PRODUCT_SELECTOR.md).

---

## 4. The catalogue is read-only to this module

`ProductCatalogue` is the module's only window onto `product`,
`product_attribute` and their language tables. It contains **no INSERT, UPDATE
or DELETE**, and a test asserts it — matching the SQL statement forms rather
than the bare words, because the class legitimately reports whether a result was
"truncated".

No P4 file writes to any catalogue table, and there is **no foreign key** from
an offer to one (ADR-041): TWIZA must never be able to block or cascade a
catalogue operation.

---

## 5. If a data-quality gate is ever wanted

Requiring, say, a `reference` before an offer may go live is a legitimate
business rule. It would be **an explicit rule, decided and written down**, added
to `activationBlockers()` — not a quiet repair, and not a warning that starts
blocking because someone changed a boolean.

---

## 6. Related

- [P4_COOPERATIVE_PRODUCT_OFFERS.md](P4_COOPERATIVE_PRODUCT_OFFERS.md)
- [ARCHITECTURE_BASELINE.md](ARCHITECTURE_BASELINE.md) — the P0 catalogue survey
- [DECISIONS.md](DECISIONS.md) — ADR-017, ADR-041, ADR-049, ADR-050
