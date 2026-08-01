# P4 — Cooperative Product Offers

Module `twizasolidarity` 0.5.0 · schema 4 · 2026-07-31

A **cooperative product offer** records that an approved cooperative can supply
a catalogue product — or one specific combination of it — on stated acquisition,
preparation and eligibility terms.

---

## 1. What an offer is, and is not

**It is** a supply arrangement between TWIZA and a cooperative, for one
catalogue product.

**It is not:**

| Not a… | Because |
|---|---|
| product | the catalogue is central; one product is one product, whoever supplies it (ADR-042) |
| stock | it holds no quantity at all — that is P5 |
| batch | a batch is physical goods with a frozen price; an offer is terms |
| complete financial contract | it records a price, not an agreement |
| customer-facing price | the acquisition price is internal and never shown |
| seller the customer picks | allocation is internal, and arrives in P5–P9 |

The entity is named `CooperativeProductOffer` deliberately. A name containing
"Product" invites a later phase to give it a price, then a stock level, then a
page (ADR-042).

---

## 2. Fields

| Column | Meaning |
|---|---|
| `code` | unique, human-readable |
| `id_ts_cooperative` | the supplying cooperative |
| `id_product` | the catalogue product — **no foreign key** (ADR-041). Chosen through a searchable selector that reaches every product ([P4_5_PRODUCT_SELECTOR.md](P4_5_PRODUCT_SELECTOR.md)) |
| `id_product_attribute` | the combination, or **0** for the whole product (ADR-043) |
| `purchase_price` | `DECIMAL(20,6)`, what TWIZA pays (ADR-051) |
| `currency_iso` | `MAD` in V1, stored explicitly |
| `minimum_quantity` / `maximum_quantity` | **order limits**, not stock |
| `preparation_days_min` / `preparation_days_max` | preparation window, **not a delivery promise** (ADR-048) |
| `production_capacity_quantity` / `_period` | **planning only**, never decremented (ADR-047) |
| `default_supply_mode` | the proposed arrangement; P5 freezes its own copy (ADR-045) |
| `status` | administrative lifecycle |
| `eligibility_status` | what the data permits |
| `active` | live or not |
| `notes_internal` | free text, including automatic deactivation reasons |

There is **no translation table**. The product's name comes from PrestaShop and
the cooperative's from the cooperative; an offer has no text of its own worth
translating.

---

## 3. Status and eligibility are two different things

`status` is **what a human decided**. `eligibility_status` is **what the data
permits**. They disagree usefully: an approved offer whose product was deleted
is `approved` *and* `ineligible`, and collapsing that into one field loses the
reason.

| `status` | | `eligibility_status` | |
|---|---|---|---|
| `draft` | being prepared | `unchecked` | never assessed |
| `pending_review` | submitted | `eligible` | assessed and usable |
| `approved` | accepted | `ineligible` | assessed, not usable |
| `suspended` | stopped pending a decision | `expired` | a time-bound condition lapsed |
| `archived` | withdrawn | `blocked` | administratively barred |

---

## 4. The activation invariant

`active = 1` requires **all** of:

- `status = approved`;
- `eligibility_status = eligible`;
- the cooperative exists, is **approved**, **verified** and **active**;
- the product exists in the catalogue;
- the combination, if any, belongs to that product;
- `purchase_price > 0`;
- quantity and preparation rules satisfied.

It is enforced in the validator, re-derived in the controller before a toggle,
and re-checked in `setActive()` **under a row lock** — because the cooperative
or the product may have changed since the offer was approved.

`OfferValidator::activationBlockers()` returns *every* reason, so the Back Office
can list what is standing in the way rather than the first thing it hit.

---

## 5. Archiving, never deleting

There is **no delete action** in the Back Office and none in the controller.
`changeStatus()` clears `active` in the same statement for any status that
cannot be active, so an archived offer can never remain live through a
half-applied update. `archived → draft` is reversible; `archived → approved` is
not.

`OfferRepository::deleteOffer()` exists **only** for the CLI fixture cleaner. It
re-checks usage inside the transaction under `SELECT … FOR UPDATE`.
**P5 registered `stock_batches` in `offerUsage()`**: an offer that produced
stock can no longer be removed, because the batch froze its economics from that
offer and deleting it would strand a batch whose provenance cannot be read.

---

## 6. Uniqueness

Two rules, both backed by a UNIQUE index **and** re-checked under a row lock in
`save()`:

- `code` is globally unique;
- `(id_ts_cooperative, id_product, id_product_attribute)` is unique.

The second is why a product-level offer stores `0` rather than `NULL`: MariaDB
treats NULLs as distinct inside a UNIQUE index, so NULL would permit unlimited
duplicates (ADR-043).

---

## 7. Cooperative eligibility, and what happens when it changes

Only an **approved, verified and active** cooperative may own an **active**
offer. A draft offer under a cooperative still being onboarded is fine — that is
how an offer is prepared in advance.

When a cooperative is suspended, archived or deactivated,
`CooperativeStateCascade` **deactivates its active offers in the same
transaction**. It deletes nothing, does not change the offers' `status`, stamps
the reason into `notes_internal`, and writes to the module log.

Restoring the cooperative does **not** reactivate the offers: "was active before
it was suspended" is not the same as "should be active now".

The alternative — blocking the cooperative change until offers were cleared by
hand — was rejected because an operator who discovers a problem must be able to
suspend a cooperative *immediately*, not after clearing forty offers.

---

## 8. Related

- [P4_PRICING.md](P4_PRICING.md)
- [P4_CAPACITY_AND_PREPARATION.md](P4_CAPACITY_AND_PREPARATION.md)
- [P4_MIGRATION.md](P4_MIGRATION.md)
- [P4_INTEGRITY_RULES.md](P4_INTEGRITY_RULES.md)
- [P4_CATALOGUE_DATA_QUALITY.md](P4_CATALOGUE_DATA_QUALITY.md)
- [DECISIONS.md](DECISIONS.md) — ADR-041 to ADR-051

---

## Offers and receiving (P6)

An offer is now what a **shipment item** names, and what a received batch
freezes its economics from. Two consequences:

- **A shipment item's offer must belong to the shipment's cooperative.** An
  offer from another one would freeze the wrong price, currency and supply mode
  onto goods this cooperative delivered. Refused by
  `ReceivingValidator::validateShipmentItem()` and audited by
  `receiving_item_offer_cooperative_mismatch`.

- **`offerUsage()` now counts shipment items.** An offer that has ever been
  expected on a shipment cannot be removed, for the same reason it cannot be
  removed once a batch froze its economics: the record would become unreadable.

Editing an offer after a receipt changes nothing about the batch. Verified live:
the offer was moved to `99.990000` / purchased and the batch stayed at
`7.500000` / consignment (ADR-054).
