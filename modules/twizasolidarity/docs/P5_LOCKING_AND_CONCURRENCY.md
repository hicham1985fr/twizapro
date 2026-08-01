# P5 — Locking and Concurrency

Module `twizasolidarity` 0.6.0 · schema 5 · 2026-08-01

---

## 1. Why a SUM alone is not enough

The obvious negative-stock check is:

```
SELECT SUM(quantity_delta) …   →  compare  →  INSERT
```

Under concurrency it is wrong. Two requests can both read a sufficient balance
before either writes, and both then write. The stock goes negative and **nothing
errors** — the check passed twice, honestly, on stale data.

---

## 2. The sequence

Every outflow follows this, without exception:

1. **`START TRANSACTION`**
2. **Lock the batch row** — `SELECT … FROM ts_stock_batch WHERE id = ? FOR UPDATE`
3. **Lock the storage locations**, in ascending id order
4. **Recompute the balance inside the transaction**
5. **Check** `balance + delta >= 0`
6. **Insert** the movement
7. **`COMMIT`**

Step 4 comes *after* step 2. A balance read before the lock is worthless.

Verified live: with 7 in stock, an attempt to take 8 was refused and the balance
stayed 7.

---

## 3. Lock ordering is mandatory

Batches ascending by `id_ts_stock_batch`; locations ascending by
`id_ts_storage_location`.

The **order** is the point. Two transfers between the same pair of locations in
opposite directions, each locking its own source first, deadlock. Sorting the
ids before locking gives every operation the same sequence, so one waits instead
of both dying.

The sort is applied in code — `sort($ids, SORT_NUMERIC)` — not left to whatever
order the caller happened to pass. See [ADR-059](DECISIONS.md).

---

## 4. A PrestaShop trap

The locking read uses **`executeS()`**, never `getRow()` or `getValue()`.

PrestaShop appends `LIMIT 1` to both, and `LIMIT 1` after `FOR UPDATE` is a
**syntax error**. The defect was found in P2.5, where the guarded deletes were
silently failing with MariaDB 1064; every locking read in the module has used
`executeS()` since, and a test pins it for the ledger.

---

## 5. What serialises on what

An outflow serialises on **its batch row**. That is the correct granularity:
stock contention is per batch, and two operations on different batches never
block each other.

A transfer additionally holds both location rows for the duration of the
transaction, which is what makes the pair atomic.

---

## 5b. The two P5.5 operations (P5.5)

**Correcting a transfer** takes the same locks a transfer does, and in the same
order: batch `FOR UPDATE`, then **both** locations ascending by id. It must,
because it writes to both of them. The destination's balance is then recomputed
inside the transaction — the goods may have moved on since the transfer, in
which case reversing it is refused with `insufficient_stock` rather than allowed
to go negative.

The existence check for an earlier correction runs **twice**: once before any
lock, to avoid pointless work, and once under the lock, because another request
may have corrected the same transfer in between. Only the second one is a
guarantee.

**Opening a batch** locks the batch and counts existing openings *inside* the
transaction. Two operators clicking at once therefore cannot both pass the
one-opening rule: the second waits on the lock and then sees the first's
movement.

Neither operation takes a lock the transfer path does not already take, so no
new lock-ordering pair was introduced and the ADR-059 order still holds
globally.

## 6. Related

- [P5_STOCK_LEDGER.md](P5_STOCK_LEDGER.md)
- [P5_IDEMPOTENCY.md](P5_IDEMPOTENCY.md)
- [DECISIONS.md](DECISIONS.md) — ADR-058, ADR-059
