# P13 — Customer returns

**Arriving is not the same as becoming stock.** Receiving records that units
came back; stock appears only at the commit, and only for dispositions an
inspection has approved (ADR-175).

## Against which allocation

A return line names the **fulfillment allocation** the units originally left
on, not just the fulfillment item. An item may have left on three batches, and
"three units came back" does not say which batch they were unless the
allocation is named. That allocation is the thread from returned stock back to
the sale that released it — and back to the price it was settled at.

`uq_ts_customer_return_item_scope` on (return, allocation) stops one return
holding two lines for the same allocation, which would be committed twice.

## Lifecycle

```
expected ──▶ received ──▶ inspection ──▶ ready_to_commit ──▶ committed
                  │            │                │
                  ├──▶ rejected│                └──▶ failed ──▶ ready_to_commit
                  └──▶ cancelled
```

A failed commit may be retried: the inspection still stands.

## The disposition invariant

```
accepted + quarantined + damaged + rejected = returned
```

Not "should roughly equal". Every unit that came back has to be somewhere, and
a line where they do not add up means somebody is holding units the system does
not know about. Checked at inspection, again at commit under the lock, and
again by a diagnostic.

Every disposition starts at **zero**. A pending inspection row is created per
line, so "not inspected yet" is something an operator can see rather than an
absence.

## Quantity bounds

| Bound | Refusal |
|---|---|
| more than authorized | `exceeds_authorized` |
| more than the allocation released | `exceeds_allocation` |
| an allocation from a different line | `allocation_wrong_item` |
| the authorization no longer receiving | `authorization_closed` |

The cumulative check runs at receipt **and again at commit**, under the lock,
because another return may have been committed in between.
