# P9 — The quick-order reservation lifecycle

Module `twizasolidarity` 0.9.0 · `quickorder` 1.4.2 **unchanged** · 2026-08-01

---

## 1. The flow

```
  POST quickorder
    │
    ├─ actionQuickOrderBeforeValidateOrder   ← P8.5 hook, no quickorder change
    │     ├─ contract not required?  → return, reserve nothing (legacy path)
    │     ├─ validate context and plan
    │     └─ RESERVE                          ← stock is held here
    │           └─ refused?  → veto, and NO order is ever created
    │
    ├─ validateOrder()                        ← PrestaShop creates the order
    │
    └─ actionValidateOrder
          ├─ attach OrderContext
          ├─ attached?  → CONFIRM the reservation
          └─ not attached? → RELEASE it now, with a typed reason
```

P9 adds **no hook**. The two extension points accepted in P8.5 are all it needs,
and `quickorder` is not modified.

## 2. Why the reservation goes before the order

Reservation and `validateOrder()` cannot be assumed to share one safe
transaction. One of them has to go first, and the one that can safely be
**undone** goes first (ADR-121).

It is also the only moment a refusal is still cheap. After `validateOrder()`
the order exists, has been counted and may already have sent a notification — a
customer whose stock has gone must find out *here*, not from a support ticket
next week.

## 3. Confirmation follows attachment

Only after `OrderContext` exists, and only when attachment succeeded.
Confirming against an order context that does not exist would leave a confirmed
claim pointing at nothing.

Replay is idempotent. A **different** order context is refused as
`order_context_conflict` — one reservation, one order, or the same stock is
promised twice.

## 4. Failure releases immediately

If the order was created but TWIZA could not attach it, the reservation is
released at once with `order_creation_failed`. The order itself is untouched:
nothing in this path may endanger an order that already exists (ADR-106).

## 5. Legacy traffic reserves nothing

Without `ts_contract_required` the hook returns immediately. Almost all of this
shop's traffic is legacy, and it behaves exactly as it did in P8.5 — no
reservation, no veto, no change.

## 6. What the customer sees

> *That is no longer available in the quantity requested. Please reload the
> page.*

No internal reason. Whether the stock was reserved by somebody else or a batch
was blocked is our business; telling them which would also tell an attacker
what the stock position is.

## 7. Verified end to end

Legacy unaffected · a contract submission reserves 6 of 10 before any order
exists · the order attaches and confirms **while still holding** · replay is
idempotent · a different order context is refused · releasing a confirmed
reservation is blocked · a known failure releases at once and free returns to 4
· a submission for 9 when 4 are free is refused **before** the order, leaving no
reservation behind.

Zero movements throughout. Orders returned to 596; `stock_available` unchanged.

## 8. What is still not solved

Two **deliberate** submissions with two valid plans are two legitimate orders,
and always were. P9 does not redesign quickorder's order idempotency (ADR-111).

## P10 — the hook now plans

```
quote → reserve (pre-validation hook)
      → order created
      → attach + confirm (actionValidateOrder)
      → PLAN                              ← P10, no movement
      … later, by a person …
      → preparing → ready                 ← still no movement
      → handover / pickup / dispatch      ← the sale
```

Planning happens in the same hook, after the confirmation, and posts nothing.
Stock leaves when a person confirms it physically left — and a hook is not a
person (ADR-131).

quickorder itself is unchanged at 1.4.2.
