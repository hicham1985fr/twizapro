# P13 — Cancellation cases

A case is a **decision record, not an action**. Opening one moves no stock and
no money. Approving one moves no stock and no money either — it records that
somebody agreed the reversal should happen, and unlocks an execution that is a
separate, deliberate step (ADR-172).

## The eight categories

They are not eight names for one thing. Each names a different point in the
order's life, and the point decides what is allowed.

| Type | Goods left? | Approval | Goods come back? | May move stock |
|---|---|---|---|---|
| `pre_order_cancellation` | no | no | no | no |
| `pre_fulfillment_cancellation` | no | no | no | no |
| `pre_consumption_cancellation` | no | **yes** | no | no |
| `post_consumption_cancellation` | **yes** | yes | **no** | no |
| `delivery_failure` | yes | yes | yes | yes |
| `customer_refusal` | yes | yes | yes | yes |
| `customer_return` | yes | yes | yes | yes |
| `administrative_correction` | — | yes | no | no |

The line that matters is `sale_out`. Before it nothing physical has happened
and nothing is owed; after it goods are with a customer and a cooperative is
owed for them. Undoing something on the wrong side of that line is how stock
appears from nowhere (ADR-173).

**`pre_consumption_cancellation` needs approval even though nothing left**,
because it releases a CONFIRMED reservation — stock somebody is counting on.

**`post_consumption_cancellation` expects nothing back.** The goods may be
lost. Authorizing a return for it would promise stock that is never coming, so
authorization is refused with `type_expects_no_return` (ADR-177).

## Lifecycle

```
draft ──▶ pending_review ──▶ approved ──▶ executing ──▶ resolved ──▶ archived
   │            │                │            │
   │            ├──▶ rejected ───┴────────────┴──▶ archived
   └──▶ cancelled ──▶ archived                 └──▶ failed ──▶ executing
```

`failed` is reachable from `approved` as well as from `executing`: an execution
can be refused before it starts writing. A failed execution may be retried —
the case was still approved.

## Idempotency

The operation key is derived from the **order, the type and the scope**
(fulfillment and reservation), never from the clock. A double-clicked button
opens one case, and `uq_ts_cancellation_case_operation` enforces it in the
database.

One **live** case per order and type. A resolved, rejected or cancelled one
does not block a second — an order can be returned twice.

## Approval

`approve()` freezes a SHA-256 payload hash over the code, order, context,
reservation, fulfillment, type and reason. It is NULL before approval, because
an unapproved case has no agreed shape.

## No customer PII

`id_order` is an id and nothing else. No name, no email, no phone, no address.
The customer's details live in PrestaShop and are not copied here (ADR-181).
