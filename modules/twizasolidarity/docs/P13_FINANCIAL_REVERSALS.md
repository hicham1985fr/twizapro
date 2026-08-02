# P13 — Financial reversals

A credit is a **new obligation in the opposite direction**, not an edit of an
old one. The settlement line stays exactly as it was. The statement it sits on
stays exactly as it was — approved, paid, whatever it is (ADR-178).

## What a credit may follow

Exactly two things:

- a **committed customer return**, or
- an **approved cancellation** that never produced a `sale_out`.

Never a request. Never an authorization. Never a customer saying something.
Never an order status (ADR-176, ADR-183).

`customer_return_credit` and `delivery_failure_credit` are refused outright
without a committed return movement to point at.

## Types

| Type | Requires a return movement |
|---|---|
| `customer_return_credit` | **yes** |
| `delivery_failure_credit` | **yes** |
| `pre_consumption_cancellation` | no |
| `administrative_financial_correction` | no |

## The price

```
amount = quantity × the ORIGINAL LINE's unit_purchase_price
```

Not the offer price, not the batch as it stands today, not anything recomputed.
The price that was owed is the price that is credited; anything else credits a
cooperative a figure it was never charged (ADR-179).

`FinancialReversalService` joins neither `ts_cooperative_product_offer` nor
`ts_stock_batch`, and instantiates no `Product`. A diagnostic
(`settlement_reversal_price_not_original_line`) compares the stored price
against the line's.

## The quantity ceiling

```
reversible = line quantity − already credited     (never negative)
```

Rejected and cancelled credits do not hold units: the units they named are free
for a correct record to claim.

Prior credits are **locked** (`lockReversalsForLine`) before the sum is taken,
so a concurrent credit cannot slip past the ceiling.

## One credit per physical return

`uq_ts_settlement_reversal_movement` is UNIQUE on `id_ts_stock_movement_return`
alone. The same physical return cannot be paid for twice (ADR-180).

The service checks it too — and checks it **before** the quantity ceiling, so a
second attempt reports `movement_already_credited` rather than incidentally
bouncing off a limit and reporting the wrong reason.

## Purchased mode

Refused by name. That stock was settled outside TWIZA when it was received, and
this module does not invent a supplier recovery.

## Approval

`approve()` recomputes the amount and refuses if the stored figure no longer
equals quantity × the original price — a row that disagrees with its own
arithmetic means something wrote to it after it was created. Then it freezes a
payload hash.

## No refund

There is no gateway, no bank operation, no card, no credential. Every result
carries `refund_executed => false`, `money_moved => false` and
`bank_operation_executed => false` (ADR-182).
