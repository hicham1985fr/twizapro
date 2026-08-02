# P14 — Divergence classification

A raw delta is not a finding. "TWIZA says 4, the shop says 9" is only alarming
if TWIZA is supposed to know about that product at all — and for most of this
catalogue it is not, because TWIZA holds no batch for it.

A report that treated every untracked product as a discrepancy would be five
hundred lines of noise with the one real gap lost in it (ADR-187).

## The eight classifications

| Classification | Divergence | Risk |
|---|---|---|
| `not_tracked_by_twiza` | no | none |
| `agreed` | no | none |
| `managed_by_advanced_stock_management` | no | none |
| `twiza_has_more_sellable` | **yes** | undersell |
| `prestashop_publishes_more` | **yes** | **oversell** |
| `twiza_empty_while_shop_sells` | **yes** | **oversell** |
| `twiza_has_stock_shop_shows_none` | **yes** | undersell |
| `twiza_ledger_negative` | **yes** | ledger_defect |

Five of the eight count as a divergence. The other three are the normal state
of affairs.

## The two risks

**`oversell`** — the shop promises more than TWIZA can hand over. Somebody buys
something that is not there. This is the one that reaches a customer.

**`undersell`** — TWIZA holds sellable units the shop is not offering. Nobody
is harmed, but a cooperative's goods are sitting unseen.

They are named rather than signed. A report mixing "−3" meaning oversell with
"−3" meaning a negative ledger would be read wrongly on the day it mattered, so
the magnitude is always a non-negative size and the direction is carried by the
classification.

## Advanced Stock Management wins over everything

A `stock_available` row with `depends_on_stock = 1` is driven by PrestaShop's
own multi-warehouse module. Reporting a difference against it would be
reporting on a third system, so it is classified `managed_by_advanced_stock_management`
before anything else is considered — ahead of being untracked, ahead of a
difference, and ahead of a negative ledger.

On this shop all 77 rows have `depends_on_stock = 0`, so the branch is exercised
by tests rather than by live data.

## What "sellable" means here

TWIZA's sellable figure is the ledger balance restricted to units that a
customer could actually be sold:

- in a location whose type is sellable, and which is active;
- on a batch whose status is `open` — a blocked batch holds quarantined or
  damaged goods (P6, P13);
- on a batch that has not expired.

That is the distinction ADR-097 said had to exist before any comparison was
meaningful. It does now, which is why P14 could be written at all.
