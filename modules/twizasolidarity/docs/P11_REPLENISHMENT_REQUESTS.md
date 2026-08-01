# P11 — Replenishment requests

## 1. What a request is not

- **Not stock.** Nothing on it is on a shelf.
- **Not a purchase order or a financial commitment.**
- **Not the cooperative's agreement.** It is TWIZA's side of a conversation.
- **Not a shipment that left.**

It becomes stock only after a P6 receipt commit, and never before (ADR-150).

## 2. Statuses

```
draft → pending_approval → approved → sent_to_cooperative
      → partially_acknowledged → acknowledged → converted_to_shipment → archived
                                                cancelled → archived
```

`sent_to_cooperative`, `partially_acknowledged` and `acknowledged` describe the
**other** side of the conversation. P11 records them when an operator says so;
it sends nothing and receives nothing. There is no integration behind them, and
pretending otherwise would show a status nobody set.

A request is **editable only before approval**. After it, the quantities and
terms are what a person committed to, and a screen that could still change them
would let the record drift from the decision.

## 3. Sources

| Source | P11 |
|---|---|
| `manual` | written |
| `policy_suggestion` | written |
| `availability_alert` | **declared, never written** |

A source is an explanation of how a draft appeared, never a permission to skip
a person. A diagnostic fires if the reserved one ever appears in a row.

## 4. Idempotency

```
operation_key = ts_repl_<point>_<employee>_<payload hash>
payload_hash  = sha256(point + lines sorted by product and combination)
```

**Never a timestamp alone.** A key that was only a timestamp would make a
double-clicked button two requests, which is the exact thing a key exists to
prevent.

The payload is sorted, so an operator who re-types a list in a different
sequence has not made a different request.

| Situation | Result |
|---|---|
| Same key, same payload | `already_requested` — the same request |
| Same key, different payload | `request_conflict` |
| Different lines | a genuinely new draft |

## 5. Lines

One line per product and combination per request, enforced by a unique index —
two lines for the same jar would be ordered twice.

An offer is **optional in draft** and **required before approval**: an approved
line with no offer names no cooperative, and nobody can convert it.

A request may hold several lines even though quickorder is single-line.
Replenishment is an internal operation and has no reason to inherit that limit.

## 6. Cancellation

Keeps history; deletes nothing. A converted request cannot be cancelled here —
it has shipments behind it, and P6 owns a shipment once it exists.

## P11.5 — acknowledgement is operator-recorded, and says so

`sent_to_cooperative`, `partially_acknowledged` and `acknowledged` are
**entered by a person**. TWIZA sends nothing to cooperatives and receives
nothing back.

The Back Office states it. A diagnostic requires an employee behind any of
them. And an acknowledgement **cannot refresh an expected-inbound age** — the
age policy reads shipment dates only and knows nothing about request status
(ADR-154).

A promised date moves through `expected_at`, an explicit operator-maintained
field, and through nothing else.
