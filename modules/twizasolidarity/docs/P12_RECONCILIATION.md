# P12 — Reconciliation

`SettlementReconciliationService` answers one question: *what exactly is wrong
with this, what did I expect, what did I find, and can it be fixed safely?*

It is deliberately separate from the diagnostics, which answer a different
question — *is anything wrong across the whole shop* — and from the
calculation, which does not look backwards at all.

## The result shape

Every finding carries:

```
issue_code            a stable identifier
severity              error | warning
entity_type           stock_movement | settlement_line | settlement_statement | settlement_period
entity_id             the row
expected              what should have been there
actual                what is there
safe_action_available boolean
safe_action           the action, or "none"
explanation           why it matters, in a sentence somebody can act on
```

`expected` and `actual` side by side is the point. A finding that only names a
code makes an operator work out the arithmetic themselves, which is how a real
problem gets dismissed as noise.

## The twenty-two findings

| # | `issue_code` | Severity | Repairable |
|---|---|---|---|
| 1 | `eligible_sale_out_not_settled` | warning | wait for next period |
| 2 | `movement_settled_more_than_once` | error | no |
| 3 | `line_without_movement` | error | no |
| 4 | `line_movement_is_not_a_sale` | error | no |
| 5 | `line_quantity_mismatch` | error | no |
| 6 | `line_batch_mismatch` | error | no |
| 7 | `line_cooperative_snapshot_mismatch` | error | no |
| 8 | `line_price_not_batch_snapshot` | error | no |
| 9 | `line_currency_mismatch` | error | no |
| 10 | `line_arithmetic_mismatch` | error | no |
| 11 | `statement_gross_mismatch` | error | if not approved |
| 12 | `statement_adjustment_total_mismatch` | error | if not approved |
| 13 | `statement_net_mismatch` | error | if not approved |
| 14 | `statement_payment_total_mismatch` | error | recompute status |
| 15 | `statement_payment_status_mismatch` | warning | recompute status |
| 16 | `approved_statement_payload_mismatch` | error | **no** |
| 17 | `late_movement_in_approved_period` | warning | wait for next period |
| 18 | `purchased_mode_wrongly_settled` | error | no |
| 19 | `eligible_supply_mode_omitted` | warning | wait for next period |
| 20 | `payment_exceeds_payable` | error | no |
| 21 | `duplicate_statement_scope` | error | no |
| 22 | `overlapping_period_eligibility` | error | no |

## What may be repaired

Three actions, and every one recomputes a **derived** value from rows that
already exist:

| Action | What it does |
|---|---|
| `recalculate_totals` | recomputes gross, adjustments and net from the lines and adjustments — **refused on an approved statement** |
| `refresh_payment_status` | recomputes `payment_status` and `paid_total` from the payment rows |
| `mark_pending_for_next_calculation` | writes **nothing**; reports that a movement with no line is already eligible |

That last one is a deliberate no-op. There is nothing to write: a movement with
no settlement line is already eligible by virtue of having no line, and
inventing a "pending" flag would be a second source of truth about something
the absence of a row already says.

## What is never done

- create a payment;
- approve a statement;
- change a line price or a quantity;
- delete a line;
- modify a `sale_out`, an Order or a Product;
- decide which cooperative an orphaned movement belongs to;
- append a late line to an approved statement;
- rewrite a payload hash that no longer matches.

Every one of these is a financial judgement somebody has to put their name to
(ADR-165). Anything not on the allowed list is refused as `action_not_safe`.

Each result carries four zero counters — `payments_created`,
`statements_approved`, `prices_changed`, `lines_deleted` — so a caller can
assert the absence rather than trust it.

## Late versus unsettled

An eligible sale with no line inside an **approved** period is
`late_movement_in_approved_period`. One outside any approved period is
`eligible_sale_out_not_settled`. A cruder check would merge them, and the
merged finding would be dismissed as normal backlog on a shop that always has
some (ADR-166).

## `analyse()` is read-only

In every branch, on every path. It is called by an operator who has already
noticed something is off, and it must not change what they are looking at.

## Two reconciliation services, two questions (P13)

`SettlementReconciliationService` (P12.5) answers what is wrong with the
settlement of a sale. `CancellationReturnReconciliationService` (P13) answers
what is wrong on the reverse path.

They overlap in exactly one place and disagree with each other nowhere: a
returned consignment unit with no credit is a P13 finding
(`returned_consignment_without_financial_reversal`), because the evidence for it
is a return movement, which P12.5 knows nothing about.

Both report and neither guesses. P13's two safe actions recompute a derived
status; creating a credit, posting a movement and reducing a paid statement are
all refused (ADR-184).
