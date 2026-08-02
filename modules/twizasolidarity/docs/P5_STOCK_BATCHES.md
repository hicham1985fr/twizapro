# P5 — Stock Batches

Module `twizasolidarity` 0.6.0 · schema 5 · 2026-08-01

A **batch** is a quantity of goods received under one cooperative offer, with
its economics frozen at creation.

---

## 1. Snapshots: the point of the entity

At creation a batch **copies and freezes** six values from the offer:

| Snapshot | Why it is frozen |
|---|---|
| `id_ts_cooperative_snapshot` | who supplied *these* goods |
| `id_product_snapshot` | what they are |
| `id_product_attribute_snapshot` | which combination — `0` = whole product |
| `purchase_price_snapshot` | **what will be settled** |
| `currency_iso_snapshot` | MAD, stored explicitly |
| `supply_mode_snapshot` | how these goods are owned |

**Nothing re-reads the offer for an existing batch.** `updateBatch()` cannot
write a snapshot column — the method does not include them.

Verified live: editing the fixture offer from `8.400000` consignment to
`99.990000` purchased left the batch reading `8.400000` consignment.

See [ADR-054](DECISIONS.md).

---

## 2. There is no quantity column

A batch stores **no quantity at all**. Its stock is the sum of its movements.
The absence is asserted by a test over the schema.

---

## 3. Status

| Status | Accepts |
|---|---|
| `draft` | **only** the opening movement |
| `open` | everything |
| `blocked` | inflow and corrections; **no ordinary outflow** |
| `closed` | nothing |
| `archived` | nothing |

`blocked` stops goods leaving; it does not stop a mistake being fixed.

**`depleted` is not a status** — it is derived from the balance, and storing it
would create a second truth. **`available` is not a status either**: commercial
availability needs quality acceptance (P6) and a sellability decision (P7).

Archiving never deletes a batch or its movements, and a batch that still holds
stock cannot be archived.

---

## 4. Dates

`production_date` and `expiry_date` are optional and stored as **real SQL
NULL** when absent — never `0000-00-00`, which reads as a date rather than an
absence.

When both are present, `expiry_date >= production_date`.

**P5 acts on neither.** There is no FEFO, no automatic unavailability, no
allocation. Diagnostics report an expired batch that still holds stock, and P6
and P7 will use the data.

---

## 5. Identity

`code` is the identity and is **UNIQUE**.

`supplier_lot_reference` is **information, not identity** — two cooperatives may
legitimately use the same lot number. It is indexed, never unique, and a
diagnostic reports a duplicate **within one offer** as a warning.

---

## 6. Creation rules

A batch can only be created when the offer exists, the snapshots match it, the
product exists, the combination (if any) belongs to that product, the price is
greater than zero, the currency is MAD, the supply mode is known, the dates are
consistent, and the code is unique.

**After creation** those facts may change in the outside world — a product may
be deleted, the offer archived — and the batch is unaffected. Diagnostics report
the broken reference; nothing rewrites the snapshot.

---

## 6b. Opening (P5.5)

A batch is created as a **draft** holding nothing, and becomes **open** by
declaring its opening balance — never by a status change. `draft → open` is a
legal transition, but the Back Office refuses it on a batch with no opening,
because it would produce an open batch with an empty ledger.

A batch has **at most one** opening operation, enforced under the batch lock
inside the transaction. A different second opening is refused with
`opening_conflict`; a later increase is a `manual_adjustment_in`. Only `draft`
and `open` may receive an opening: `blocked`, `closed` and `archived` are
refused, `blocked` explicitly rather than through `BatchStatus::accepts()`.

Full rules: [P5_5_OPENING_BALANCE.md](P5_5_OPENING_BALANCE.md), ADR-066,
ADR-067.

## 6c. Batches created by receiving (P6)

P6 adds a second way a batch comes into existence, alongside the administrative
opening: a committed receiving session.

| | Opening (P5.5) | Receipt (P6) |
| --- | --- | --- |
| Created by | an employee declaring existing stock | a committed receiving session |
| Movement | `opening_in` | `receipt_in` |
| Batch status | `open` | `open` (accepted) or `blocked` (quarantined) |
| Code | chosen by the operator | derived: `RCV-<shipment>-<A\|Q>-<hash>` |
| How many per batch | exactly one opening | one receipt per line and disposition |

A receipt batch is never merged into an existing one (ADR-085), and accepted
and quarantined quantities never share a batch (ADR-075) — one may be sold and
the other may not, and a batch cannot be both `open` and `blocked`.

Both freeze the same commercial snapshots from the offer, and neither re-reads
it afterwards.

## 7. Related

- [P5_STOCK_LEDGER.md](P5_STOCK_LEDGER.md)
- [P4_COOPERATIVE_PRODUCT_OFFERS.md](P4_COOPERATIVE_PRODUCT_OFFERS.md)
- [DECISIONS.md](DECISIONS.md) — ADR-054

## The batch is the financial truth (P12)

`purchase_price_snapshot`, `currency_iso_snapshot`, `supply_mode_snapshot` and
`id_ts_cooperative_snapshot` are what a settlement line is built from. The
batch is not just where the units came from — it is the record of what was
agreed for them.

A batch is therefore undeletable once a settlement line references it:
`SettlementRepository::batchUsage()` reports the dependency so nothing upstream
can remove the evidence behind a figure.

Settlement writes **no** batch and **no** movement. A source scan in the
production diagnostics enforces it.

## Return batches (P13)

A returned disposition creates a NEW batch, never merging into the one the
goods left on. Accepted and quarantined units must not share a batch: they are
physically in different places and one may never be sold (ADR-177).

Everything financial is copied from the original — cooperative, product,
purchase price, currency, supply mode — because the returned units are the same
units bought at that price. The new code carries the original batch's code
inside it, so the origin is readable rather than inferred.

Accepted units open their batch; quarantined and damaged units block it. A
blocked batch takes goods IN and lets nothing out, which is exactly what
"physically here, commercially not available" means — the same mapping
receiving uses.

The original batch is never modified by a return.
