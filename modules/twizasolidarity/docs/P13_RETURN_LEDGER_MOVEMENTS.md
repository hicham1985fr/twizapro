# P13 — Return ledger movements

Three types, promoted in P13 from reserved names shipped in P5:

| Type | Sign | Where the units land |
|---|---|---|
| `customer_return_in` | **+1** | the accepted location |
| `return_quarantine_in` | **+1** | a quarantine location |
| `return_damaged_in` | **+1** | a damaged location |

**All positive.** A return puts units INTO the ledger; it never takes the
original sale back out (ADR-172). A return with a negative delta would be a
second sale wearing a return's name, and the posting path refuses it.

Three types rather than one because **where the units land is a different fact
from the fact that they came back**, and one type would lose it. A balance
query can then answer "how much came back sellable" without joining anything.

## References

| Column | Value |
|---|---|
| `reference_type` | `customer_return` |
| `reference_id` | the customer return |
| `reference_line_id` | the **returned line**, which names the allocation |

`reference_line_id` is the thread back to the sale. Without it a return
movement cannot be traced to the units it answers, so the posting path requires
both references and refuses either being absent.

## Idempotency

```
ts_retmv_<return>_<return line>_<disposition>
```

Derived from the return, the line and the disposition — never the clock. A
replayed commit finds its own earlier movements through
`uq_ts_movement_idempotency` rather than posting a second set, and a changed
payload is an `IDEMPOTENCY_CONFLICT` rather than an overwrite.

## The generic path refuses them

`StockLedgerService::post()` refuses all three outright, the same way it
refuses an opening, a receipt and a sale (ADR-131). Posted there, a return
would create stock with no authorization behind it, no inspection deciding
where the units may go, and no link to the allocation they left on — which is
exactly how returned goods end up back on a shelf without anybody having looked
at them.

`postReturnWithinTransaction()` opens **no transaction and takes no lock**.
MySQL has no nested transactions, and a return commits every disposition
atomically or none of them; the caller owns both.

## Rejected units

Produce **no batch and no movement**. Nothing was accepted, so nothing enters
the ledger. The commit loop covers accepted, quarantined and damaged — and the
absence of `rejected` from that loop is the guarantee.

## The original sale is never touched

No UPDATE, no DELETE, no `reverses_movement_id` pointing at it, in any file on
the reverse path. A diagnostic — `sale_out_reversed_or_deleted` — watches for a
sale with a non-negative delta or a reversal pointer.
