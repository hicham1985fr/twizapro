# P5 — The Stock Ledger

Module `twizasolidarity` 0.6.0 · schema 5 · 2026-08-01

---

## 1. The constitutional rule

> **There is no "set the stock quantity" operation. Every change in stock is a
> new, immutable StockMovement.**

The quantity of anything is the **sum of the movements that apply to it**,
computed on demand:

| Question | Query |
|---|---|
| How much of this batch exists? | `SUM(quantity_delta) GROUP BY batch` |
| How much is in this location? | `SUM(quantity_delta) GROUP BY batch, location` |
| How much has this offer supplied? | `SUM(quantity_delta)` joined through the batch |

**No mutable quantity or balance column exists anywhere** — not on the batch,
not on the movement, and not in a projection table. See
[ADR-053](DECISIONS.md).

---

## 2. What is forbidden

- updating the quantity of an existing movement;
- deleting a business movement;
- storing a `current_quantity` on a batch;
- adjusting a balance directly;
- fixing a mistake by erasing the original.

A mistake is corrected by a **compensating movement** that references the
original and reverses it ([P5_TRANSFERS_AND_CORRECTIONS.md](P5_TRANSFERS_AND_CORRECTIONS.md)).

---

## 3. Append-only, enforced

| Layer | How |
|---|---|
| Repository | no `updateMovement()`, no `deleteMovement()`; a test asserts the absence |
| SQL | exactly **one** `DELETE` against the movement table, inside `deleteBatchCascadeForFixture()` |
| Back Office | no edit and no delete control; the page says so |
| Uninstall | both tables are business data and are **retained** |
| Fixture cleanup | CLI only, `TEST-` marker, batch archived first, movements removed with their batch |
| Diagnostics | a check reports if a mutation method ever appears on the repository |

---

## 4. Balances are queries, not columns

`StockLedgerService` exposes `balanceOfBatch()`, `balanceOfBatchLocation()` and
`balanceOfOffer()`. `StockRepository::balancesByLocation()` returns the
per-location breakdown, and the batch list computes its balance as a subquery.

**A projection table is deliberately absent.** One would be legitimate at scale
— but it must be derived, fully rebuildable, and never the source of truth. With
zero rows today it would be machinery guarding a problem that does not exist,
and one more thing that can silently disagree.

---

## 5. Reading the ledger

The Back Office movement view shows, per movement: id, type, signed quantity,
location, **running balance**, correlation key, reference, the movement it
reverses, actor, reason, when it occurred and when it was recorded.

The running balance is computed while reading, in occurrence order. It is not
stored.

---

## 6. The limitation, stated plainly

This is **application-level** immutability. The module's database user holds
`UPDATE` and `DELETE` on its own tables, so direct SQL can still alter a row and
**no application guarantee can prevent that** ([ADR-063](DECISIONS.md)).

What exists instead is detection — negative balances, unbalanced transfer pairs,
double reversals, sign/type mismatches, duplicate idempotency keys, and
movements created before their batch. See
[P5_INTEGRITY_RULES.md](P5_INTEGRITY_RULES.md).

---

## 6b. Two operations are not plain movements (P5.5)

`post()` writes one movement and knows nothing about operations that span
several. Two things are therefore **not** reachable through it:

- **`opening_in`** — refused outright. An opening is a lifecycle operation with
  a one-per-batch rule the generic path cannot see. Use
  `openBatchWithOpeningBalance()`.
- **correcting a transfer side** — `correct()` refuses a transfer side with
  `transfer_pair_required`. A transfer is one operation of two movements, and
  half of it is not a state the ledger should be able to reach. Use
  `correctTransfer()`.

Everything else — manual adjustments, and corrections of anything that is not a
transfer side — still goes through `post()` and `correct()` unchanged.

See [P5_5_OPENING_BALANCE.md](P5_5_OPENING_BALANCE.md) and
[P5_5_TRANSFER_CORRECTION.md](P5_5_TRANSFER_CORRECTION.md).

## 6c. Receipts (P6)

A third operation is now not reachable through `post()`. It refuses
`receipt_in` for the same reason it refuses `opening_in`: a receipt is the tail
of an operation — inspection, dispositions, locations, several movements at once
— that the generic path knows nothing about (ADR-078).

Receipts are posted by `ReceivingCommitService` through
`StockLedgerService::postReceiptWithinTransaction()`, which is unusual enough to
state plainly: it opens **no transaction**, takes **no lock**, and never rolls
back. MySQL has no nested transactions, so a `START TRANSACTION` inside the
commit's own would silently commit it. The caller owns the transaction and the
locks; this only validates and writes.

Everything else is unchanged. A receipt is an ordinary ledger movement once
written: positive, immutable, correlated with its siblings, and counted by
`SUM(quantity_delta)` like every other.

## 6d. The ledger as a read model (P7A)

P7A adds the module's first **read model**: availability is computed from
`SUM(quantity_delta)` on every call, with no table, no projection and no cache
behind it (ADR-086).

That is the same refusal the ledger has made since P5. A stored "sellable"
column would be a mutable balance wearing a different name, and it would drift
from the ledger the first time a batch was blocked without the projection being
told.

The read is grouped: one query returns every batch/location balance for a whole
question, with the location, sales point, batch and cooperative context joined
in. A query per batch would be the classic N+1, and a measured budget check
enforces it rather than a comment claiming it (ADR-095).

Nothing in P7A writes to the ledger. It only ever asks.

## 7. Related

- [P5_STOCK_BATCHES.md](P5_STOCK_BATCHES.md)
- [P5_MOVEMENT_TYPES.md](P5_MOVEMENT_TYPES.md)
- [P5_LOCKING_AND_CONCURRENCY.md](P5_LOCKING_AND_CONCURRENCY.md)
- [P5_IDEMPOTENCY.md](P5_IDEMPOTENCY.md)
- [P5_STOCKAVAILABLE_BOUNDARY.md](P5_STOCKAVAILABLE_BOUNDARY.md)

## P10 — the ledger falls for the first time

Until P10 the ledger only ever grew: openings, receipts, adjustments,
transfers. `sale_out` is the first outbound movement with a customer behind it.

It is posted **only** by `FulfillmentConsumptionService`, through
`postSaleWithinTransaction()`, which opens no transaction and takes no lock —
the caller owns both, exactly as the receiving commit does for `receipt_in`.

`StockLedgerService::post()` refuses `sale_out` outright, joining `opening_in`
and `receipt_in` in the family of movements that are the tail of an operation
the generic path knows nothing about (ADR-131).

The balance is still, and only, `SUM(quantity_delta)`.

## The ledger is what money is owed for (P12)

A cooperative is owed money because goods LEFT, and the only evidence that
goods left is a `sale_out` movement in this ledger (ADR-155).

Eligibility is decided by **`occurred_at`**, not `created_at`. When goods left
is a fact about the world; when the row was written is a fact about the
software, and a movement backdated by an operator belongs to the period it
happened in.

Settlement **reads** the ledger and never writes to it. The controlled
verification asserts the movement count is identical before and after a full
calculation, approval and payment cycle, and every calculation result carries
`ledger_changed => false`.

`movementUsage()` reports when a movement is behind a settlement line, so it
cannot be removed out from under one.

## Returns enter the ledger, and take nothing out (P13)

Three movement types were promoted from reserved names in P13:
`customer_return_in`, `return_quarantine_in`, `return_damaged_in`. All
**positive**. A return adds units; it never subtracts the original sale
(ADR-172).

Three rather than one because where the units land is a different fact from the
fact that they came back.

`reference_type` is `customer_return`, `reference_id` is the return, and
`reference_line_id` is the returned LINE — which names the allocation the units
left on. That is the thread back to the sale, and the posting path refuses a
movement missing either reference.

All three are refused by the generic `post()` path, like an opening, a receipt
and a sale. They are posted only by `CustomerReturnCommitService`, through
`postReturnWithinTransaction`, which opens no transaction of its own.

## The ledger against PrestaShop's figure (P14)

P14 compares them and changes neither. TWIZA's sellable figure is the ledger
balance restricted to units a customer could actually be sold: a sellable and
active location, an `open` batch, and no expiry passed.

That is the distinction ADR-097 said had to exist before any comparison was
meaningful. It does now, which is why P14 could be written at all — and it is
still not a licence to write `stock_available` (ADR-186).
