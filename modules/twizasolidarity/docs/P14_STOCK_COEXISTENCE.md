# P14 — Stock coexistence

Two systems count stock in this shop. Only one of them publishes it.

| Number | Owner |
|---|---|
| `stock_available.quantity` | **PrestaShop.** TWIZA reads it and never writes it. |
| `ts_stock_movement` | **TWIZA.** Append-only, and PrestaShop never sees it. |
| physical quantity | TWIZA — the ledger balance, including quarantined and damaged. |
| sellable quantity | TWIZA — physical minus everything a customer may not buy. |
| what a customer is offered | **PrestaShop**, from `stock_available`, today and in V1. |

## What P14 is, and what it is not

ADR-097 deferred synchronisation and said closing the gap would be *"a phase of
its own with its own contract"*. **This is that contract. It is not the
synchronisation.**

ADR-097 gave three reasons for deferring. Two have been answered by later
phases:

1. *"Quarantined stock is real and must not be sellable."* Answered — P6 gave
   dispositions, P7 gave sellability, P13 gave return quarantine. TWIZA can now
   tell sellable from merely present.
2. *"Nothing is reserved, so two customers could each be told there are
   seven."* Answered — P9 gave reservations and allocations.
3. *"`stock_available` is PrestaShop's table; writing to it from here makes
   TWIZA a second author of a number the store already owns."* **Not answered,
   and not answerable by writing more code.** It is a governance decision about
   ownership, and P14 leaves it to governance (ADR-186).

So TWIZA still writes nothing to `stock_available`. P14 measures the gap,
classifies it, records it, and shows it.

## The four modes

| Mode | Built | Would write `stock_available` |
|---|---|---|
| `observe` | **yes**, and the default | no |
| `advisory` | no | yes |
| `authoritative_twiza` | no | yes |
| `authoritative_prestashop` | no | no — it would reconcile TWIZA to the shop |

The three unbuilt modes are **declared** so the contract is written down and
reviewable, and **refused** at runtime with `mode_declared_but_not_built`.
Naming a mode is not the same as building it, and one that silently did half of
what its name promised would be worse than none.

`permitWrite()` returns false in **every** mode, including `observe` — which
refuses because writing is forbidden, not because it is unbuilt. There is no
branch anywhere that returns true, and a diagnostic asserts it stays that way.

## Configuration

`TS_STOCK_COEXISTENCE_MODE`, seeded at `observe` by the 1.4.0 migration, and
only when absent — a shop that has already chosen must not be overwritten by an
upgrade.

A missing or unreadable value falls back to `observe` rather than to nothing: a
shop whose configuration row is gone must behave as if it were observing, not
as if it were unconfigured and therefore free to do anything.

See [P14_PARITY_MEASUREMENT.md](P14_PARITY_MEASUREMENT.md),
[P14_DIVERGENCE_CLASSIFICATION.md](P14_DIVERGENCE_CLASSIFICATION.md),
[P14_MIGRATION.md](P14_MIGRATION.md),
[P14_INTEGRITY_RULES.md](P14_INTEGRITY_RULES.md).
