# P5 — Transfers and Corrections

Module `twizasolidarity` 0.6.0 · schema 5 · 2026-08-01

---

## 1. Internal transfer

Moves stock between two storage locations **of the same sales point**.

Writes **two movements in one transaction**:

```
internal_transfer_out   −n   at the source
internal_transfer_in    +n   at the destination
```

Both share a `correlation_key`; each has its own idempotency key **derived from
the operation key**, so a retry reproduces both and cannot half-apply.

Rules: source and destination differ; both exist, are active, and belong to a
storage-capable, non-archived sales point; the source holds enough; the pair
sums to **zero**; and either both sides are written or neither is.

### Why one sales point only

A transfer records an outflow and an inflow at the same instant. Between two
locations of one depot that is accurate. Between Casablanca and Agadir it is a
lie — the goods are on a lorry, belonging to neither, and P7's availability
would sell stock that has not arrived.

Moving goods between sales points needs a shipment workflow with goods-in-transit,
which is a later phase. See [ADR-060](DECISIONS.md).

---

## 2. Correction

A wrong movement is **never edited or deleted**. A correction posts a **new**
movement that:

- carries the **opposite sign** (`compensatingFor()` picks the type);
- has a delta that exactly negates the original;
- references it through `reverses_movement_id`;
- carries its own idempotency key, a **required reason**, and an actor.

### Once only

A movement may be reversed **once**. A second attempt returns
`already_reversed` — post a fresh adjustment instead, which leaves an honest
trail of two separate decisions rather than an ambiguous pile of reversals.

### Transfers are corrected as a pair

Correcting one side of a transfer corrects **both**, because half a transfer is
not a state the ledger should be able to reach.

### Corrections obey every other rule

Including negative-stock prevention: reversing an inflow whose goods have since
left is **refused**, not silently allowed to drive the balance negative.

---

## 3. Verified live

| Step | Result |
|---|---|
| Transfer 2 of 7 from MAIN to a second location | source 5, destination 2, batch total 7, **pair sum 0** |
| Transfer to a non-existent destination | refused; **movement count unchanged** — no partial write |
| Correct a −3 adjustment | balance returned to 10 |
| Correct the same movement again | `already_reversed`, balance unchanged |
| The original movement afterwards | **unchanged**: `manual_adjustment_out`, −3, same reason |

---

## 3b. Superseded by P5.5

Section 2 described correcting a transfer as a pair, but the P5 implementation
did not deliver it: `correct()` could reverse a single transfer side, and the
correction's identity came from the caller, so the two sides produced two
different operations.

P5.5 closed this. `correct()` now **refuses** a transfer side; a transfer is
corrected only through `correctTransfer()`, whose identity is derived from the
original correlation key and is therefore identical whichever side is used. The
authoritative description is
**[P5_5_TRANSFER_CORRECTION.md](P5_5_TRANSFER_CORRECTION.md)** (ADR-064,
ADR-065).

## 4. Related

- [P5_STOCK_LEDGER.md](P5_STOCK_LEDGER.md)
- [P5_LOCKING_AND_CONCURRENCY.md](P5_LOCKING_AND_CONCURRENCY.md)
- [DECISIONS.md](DECISIONS.md) — ADR-060, ADR-062
