# P12 — Settlement policy

`SETTLEMENT_POLICY_V1`. One currency: **MAD**. One scale: **6**.

## What creates an obligation

A cooperative is owed money because **goods left**. The only evidence that
goods left is a `sale_out` movement in the append-only stock ledger.

Not an order. Not an order status. Not an invoice. Not a shipment record.
Every one of those is a statement of intent that can be reversed without
anything leaving a shelf: an order can be cancelled, a status clicked back, an
invoice voided. A `sale_out` is a ledger row saying the balance went down, and
exactly one thing writes it — fulfillment consumption (ADR-141, ADR-155).

## Which supply modes settle on sale

| Mode | Settles on sale | Reason recorded |
|---|---|---|
| `consignment` | yes | `consignment_sold` |
| `made_to_order` | yes | `made_to_order_sold` |
| `purchased` | **no** | `prepaid_or_external_settlement_required` |

Purchased stock was already paid for when it was received. Settling it again on
sale would pay twice. It is not that purchased stock owes nothing — it is that
what it owes was settled by a process V1 does not model, and saying so by name
is more useful than excluding it silently (ADR-158).

## Every reason `classify()` can return

| Reason | Meaning |
|---|---|
| `consignment_sold` | eligible |
| `made_to_order_sold` | eligible |
| `prepaid_or_external_settlement_required` | purchased; needs a policy V1 lacks |
| `not_a_sale_movement` | receipt, adjustment, transfer, write-off, opening balance |
| `movement_sign_invalid` | a `sale_out` with a positive delta — a sign error, not a sale |
| `supply_mode_unknown` | the batch snapshot holds a mode this version does not know |
| `currency_not_supported` | anything that is not MAD |

Each is distinct on purpose. "Excluded" tells an operator nothing; "the batch
says purchased" tells them where to look.

## The window

`period_start <= occurred_at < period_end` — half-open. A sale at midnight
belongs to exactly one period and never to both.

`occurred_at`, not `created_at`. When goods left is a fact about the world;
when the row was written is a fact about the software. A movement backdated by
an operator belongs to the period it happened in.

## Quantity

`quantityOf()` returns the absolute value of `quantity_delta`. A sale of 3 is
`-3` in the ledger and `3` on the settlement line: the ledger records a
direction, the statement records an amount owed.

A `sale_out` with a **positive** delta is refused as `movement_sign_invalid`
rather than settled as if the sign had been a typo.

See [P12_SETTLEMENT_PERIODS.md](P12_SETTLEMENT_PERIODS.md),
[P12_SETTLEMENT_LINES.md](P12_SETTLEMENT_LINES.md),
[P12_FINANCIAL_ARITHMETIC.md](P12_FINANCIAL_ARITHMETIC.md).
