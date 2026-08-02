# P13 — Integrity rules

Sixty read-only checks in `ReversalIntegrityRepository`. Diagnostics go
**507 → 567**, and report **0 problems** on a clean store.

They never write: no `->execute(`, no `->insert(`, no `->update(`, no
`->delete(`, no transaction — only `executeS()` and `getValue()`. Before schema
13 the whole set returns empty rather than reporting sixty clean checks that
never ran.

## What they cover

**Structure** — all seven tables; the three unique keys; both money columns
`DECIMAL(20,6)`.

**Cancellation cases** — valid type and status; an approved case has an
employee and a hash; an unapproved one has no hash; no duplicate live scope; no
orphaned context, fulfillment or reservation.

**Authorizations** — valid status; a case behind it; that case approved; a
fulfillment line behind it; a positive quantity; the cumulative quantity within
what was consumed; the case type expects goods back.

**Returns** — valid status; an authorization; a sales point; a committed return
with dispositions has movements; a received return has an employee.

**Return items** — a return and an allocation behind them; a positive quantity;
**the disposition invariant**; the cumulative quantity within what the
allocation released; accepted units have a location; quarantine and damaged
locations are the right type; sellable units were inspected; sellable units
carry no critical finding.

**Inspections** — valid status and decision; a completed one has an employee;
an item behind it; valid finding codes.

**Ledger** — return movements are positive; each names a returned line; each
carries the `customer_return` reference type; no disposition posted twice; and
**`sale_out_reversed_or_deleted`** — a sale with a non-negative delta or a
`reverses_movement_id`.

**Financial** — valid type and status; a line behind it; quantity × price
equals the amount; the price IS the original line's; the cumulative quantity
within the line; one credit per return movement; a credit that needs a return
movement has one; an approved credit has an employee; no credit settled on the
statement it reverses.

## The five source scans

The ones that matter most, because the defect they look for is a **line of
code**. All five strip comments through `token_get_all` first.

| Check | Looks for |
|---|---|
| `reversal_modifies_original_event` | UPDATE/DELETE against `ts_stock_movement`, `ts_settlement_line`, `ts_settlement_statement`; any write to `stock_available`; `UPDATE product SET` |
| `reversal_automatic_refund_path` | a `->refund*(` call, a `new *Gateway(`, a `$refund`-shaped variable, a network call, a credential array key |
| `reversal_float_arithmetic` | `(float)`, `floatval(`, `round($…amount/price/total)` |
| `reversal_customer_pii` | customer name, email, phone fields |
| `reversal_order_status_trigger` | `OrderState`, `getCurrentState(`, `id_order_state` |

### The refund scan was rewritten before it was worth having

Its first version matched any occurrence of the word "refund" and fired on
`ReversalPolicy::describe()`, whose text says TWIZA executes none. A scan that
flags the sentence denying the thing is a scan nobody will keep, so it now
looks for code that refunds rather than for the word.
