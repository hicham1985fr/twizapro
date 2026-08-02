# P13 — Return authorization

An authorization is **permission, and nothing else**. It creates no stock and
no financial credit, and when it expires it takes the permission away while
touching the ledger not at all — because nothing had entered the ledger to take
away (ADR-174).

Every result carries `stock_created => 0` and `ledger_changed => false`.

## The quantity ceiling

```
authorizable = consumed − already authorized     (never negative)
```

Three sold and three authorized means a fourth is refused — by arithmetic,
not by somebody noticing. Cancelled authorizations are excluded from the sum;
an expired one still counted while it was live, and re-authorizing on top of it
is exactly the double-return this prevents.

## What is refused

| Refusal | Why |
|---|---|
| `case_not_approved` | goods would be accepted back on nobody's authority |
| `type_expects_no_return` | that case does not expect goods back at all |
| `nothing_consumed` | nothing left on that line, so nothing can come back |
| `exceeds_consumed` | more than physically left |
| `employee_required` | an authorization must name who gave it |

## Status is derived

| Condition | Status |
|---|---|
| nothing received | `authorized` |
| some received, less than authorized | `partially_received` |
| received ≥ authorized | `received` |

Derived, never typed. A settable status would let an authorization read
"received" with nothing received against it.

## Expiry

`expire()` moves the status and **touches no stock**. It is refused before the
expiry date, and refused entirely on an authorization with no expiry set.
