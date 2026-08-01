# P6 — Receipt Commit

Module `twizasolidarity` 0.7.0 · schema 6 · 2026-08-01

---

## 1. The only place receiving creates stock

Everything before the commit is a statement about the world. This is where the
ledger is told, and it is told everything at once or nothing at all (ADR-077).

```
 1. START TRANSACTION            one transaction for the whole commit
 2. lock the session             two operators cannot commit it twice
 3. lock the shipment            its status is about to change
 4. lock the shipment items ▲    ascending id (ADR-059)
 5. lock the receiving lines ▲   ascending id
 6. revalidate every quantity    under the locks, not before them
 7. revalidate every location    the world may have moved since counting
 8. per stocked disposition:     resolve or create the batch, freeze the
                                 snapshots, post ONE receipt_in
 9. mark the session committed
10. derive and write the shipment status
11. COMMIT
```

## 2. The plan is built before anything is written

`buildPlan()` resolves and validates **every** disposition of **every** line —
inspection complete, decision consistent with quantities, locations eligible,
cumulative totals within policy — and only then does the commit write.

That is what makes the atomicity honest: a quantity error on the last line
stops the first line being *written*, not merely undone.

## 3. Posting inside someone else's transaction

MySQL has no nested transactions: a `START TRANSACTION` inside an open one
implicitly **commits** it. A receipt commit posts several movements and must be
atomic across all of them, so it owns the transaction and the locks, and the
ledger writes within them through
`StockLedgerService::postReceiptWithinTransaction()`.

That method opens no transaction, takes no lock, and never rolls back — rolling
back from inside would undo work that is not its to undo. It is why `post()`
refuses `receipt_in` outright: calling the generic path would post a receipt
without any of those guarantees.

## 4. Batches

For each stocked disposition, a **distinct** batch. Accepted and quarantined
quantities never share one: one may be sold and the other may not, and a single
batch cannot be both `open` and `blocked` (ADR-075).

| Disposition | Batch status | Location |
| --- | --- | --- |
| accepted | `open` | sellable or general |
| quarantined | `blocked` | quarantine |
| rejected | **none** | none |

Both freeze the same commercial snapshots — cooperative, product, combination,
purchase price, currency, supply mode — read from the offer at receipt time and
never re-read (ADR-054).

**No automatic merge into an existing batch.** P6 gives every receipt its own
batch so a recall can name exactly what arrived on which day (ADR-085). The
brief's list of things that must force a new batch — offer, supply mode, price,
lot, production date, expiry, disposition — is satisfied trivially by never
merging at all.

## 5. Identity, and why a replay is safe

Everything the commit creates is derived from the session's own idempotency
key, which is fixed when the session is started:

```
operation key    receipt:<session-key>
movement key     receipt:<session-key>:l<line-id>.<disposition>
correlation key  receipt:<session-key>
batch code       RCV-<shipment>-<A|Q>-<sha256 of shipment|session|item|disposition>
```

Nothing reads the clock or a random source. A replayed commit therefore
computes the same strings, finds its own earlier work, and returns it (ADR-082).

`describeCommitted()` reports what was written and touches nothing: not the
actor, not the timestamps, not the inspection.

## 6. Outcomes

| Status | Meaning |
| --- | --- |
| `ok` | the receipt was posted |
| `already_committed` | a replay; the same batches and movements are returned |
| `inspection_required` | a counted line has no completed inspection |
| `session_refused` | the session or the shipment is not in a state to be committed |
| `idempotency_conflict` | a different receipt is recorded under these keys |
| `invalid` / `failed` | the plan did not validate / the write did not complete |

## 7. Verified live

```
commit          2 batches, 2 receipt_in movements
  accepted      RCV-TESTSHIPP6-A-…  open      balance 7 at MAIN
  quarantined   RCV-TESTSHIPP6-Q-…  blocked   balance 2 at quarantine
  rejected      no batch, no movement
  ledger total  +9, not +10
  shipment      completed          session    committed

replay          already_committed, same two movements, no new batch
offer edited to 99.990000 / purchased  → batch still 7.500000 / consignment

second insert forced to fail:
  status failed · 0 movements · 0 batches · session still ready_to_commit
  retry afterwards → ok, 2 movements
```

## 7b. What a receipt means to availability (P7A)

A committed receipt is what makes stock *appear* to availability — and the two
batches it creates behave very differently there:

| From the receipt | Batch status | Location type | Availability V1 |
| --- | --- | --- | --- |
| accepted quantity | `open` | sellable or general | sellable **only if** the location is `sellable` |
| quarantined quantity | `blocked` | quarantine | excluded, twice over |
| rejected quantity | — | — | never existed |

The quarantined batch is excluded on two independent grounds: its location type
and its `blocked` status. That redundancy is deliberate — unblocking a batch by
mistake still leaves it in a quarantine location, and moving it by mistake still
leaves it blocked.

An accepted quantity received into a **general** location is real, sound stock
that policy V1 does not publish (ADR-088). `availability_general_location_excluded_quantity`
reports it as a warning, so the gap between physical and sellable is never a
surprise.

## 8. Related

- [P6_IDEMPOTENCY.md](P6_IDEMPOTENCY.md) — every key, and what a replay does
- [P6_PARTIAL_RECEIPTS.md](P6_PARTIAL_RECEIPTS.md) — several commits, one shipment
- [P5_STOCK_LEDGER.md](P5_STOCK_LEDGER.md) — the ledger being written to
- ADR-075, ADR-076, ADR-077, ADR-078, ADR-085 in [DECISIONS.md](DECISIONS.md)
