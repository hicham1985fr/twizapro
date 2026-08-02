# P13 — Reconciliation

`CancellationReturnReconciliationService` answers: *what exactly is wrong on the
reverse path, what did I expect, what did I find, and can it be fixed safely?*

`analyse()` is read-only in every branch.

## Result shape

```
issue_code / severity / entity_type / entity_id
expected / actual / safe_action_available / safe_action / explanation
```

## The twenty findings

| # | `issue_code` | Repairable |
|---|---|---|
| 1 | `cancelled_order_with_active_reservation` | no |
| 2 | `cancelled_fulfillment_with_confirmed_reservation` | no |
| 3 | `completed_fulfillment_cancelled_without_return` | no |
| 4 | `return_quantity_exceeds_consumed` | no |
| 5 | `return_committed_without_movements` | see below |
| 6 | `return_movement_without_return` | no |
| 7 | `return_movement_wrong_batch_or_location` | no |
| 8 | `disposition_sum_mismatch` | no |
| 9 | `sellable_return_without_inspection` | no |
| 10 | `damaged_return_in_sellable_location` | no |
| 11 | `duplicate_return_movement` | no |
| 12 | `settlement_reversal_without_original_line` | no |
| 13 | `reversal_quantity_exceeds_line` | no |
| 14 | `duplicate_credit_for_movement` | no |
| 15 | `returned_consignment_without_financial_reversal` | **no** |
| 16 | `financial_reversal_without_physical_event` | no |
| 17 | `paid_statement_reversed_without_downstream_treatment` | **no** |
| 18 | `cancellation_status_detected_without_case` | **no** |
| 19 | `legacy_order_in_twiza_return_workflow` | no |
| 20 | `product_or_combination_mismatch` | no |

## The two safe actions

Both recompute a **derived status** from rows that already exist:

| Action | What it does |
|---|---|
| `refresh_authorization_status` | recomputes an authorization's status against what actually came back |
| `refresh_return_readiness` | moves a return to ready-to-commit when every line is inspected |

Neither creates a movement, a credit, a batch or a payment. Every result
carries `movements_created`, `credits_approved`, `refunds_executed` and
`orders_altered` as zero, so a caller can assert it.

## What is never done

- post a stock movement;
- approve a credit;
- execute a refund;
- alter an order;
- guess how many units came back;
- create a cancellation case from an order status.

Every one is a claim about the physical world that only a person can make
(ADR-184). Anything unlisted is refused as `action_not_safe`.

## Three findings deliberately offer no repair

Because the obvious repair would be the wrong thing:

**`returned_consignment_without_financial_reversal`** — creating the credit is
a financial decision with an amount attached.

**`return_committed_without_movements`** — posting the missing movements is
creating stock, and stock is created by an operator committing a return.

**`paid_statement_reversed_without_downstream_treatment`** — the obvious
automatic answer is to reduce the paid statement, which is exactly what
[P13_APPROVED_STATEMENT_BOUNDARY.md](P13_APPROVED_STATEMENT_BOUNDARY.md)
forbids.

## Order statuses are detected, never acted on

`cancellation_status_detected_without_case` reports an order PrestaShop calls
cancelled with no TWIZA case behind it. A case is **suggested**; none is opened.
A status can be clicked back and stock cannot (ADR-183).
