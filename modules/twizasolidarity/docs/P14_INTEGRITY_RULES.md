# P14 — Integrity rules

Twenty read-only checks in `ParityIntegrityRepository`. Diagnostics go
**567 → 587**, and report **0 problems** on a clean store.

They never write: no `->execute(`, no `->insert(`, no `->update(`, no
`->delete(`, no transaction. Before schema 14 the whole set returns empty
rather than reporting twenty clean checks that never ran.

## The two that matter most

| Check | Looks for |
|---|---|
| `coexistence_module_writes_stock_available` | any INSERT / UPDATE / DELETE / REPLACE against `stock_available`, anywhere in the module |
| `coexistence_module_calls_stockavailable_api` | `StockAvailable::setQuantity`, `updateQuantity`, `synchronize`, `removeProductFromStockAvailable`, or `new StockAvailable(` |

They scan **the whole module**, not just P14's files: the guarantee is that
nothing in TWIZA writes that table, and a scan of only the new code would miss
the file that broke it.

Both strip comments through `token_get_all` first, and the SQL scan is
word-anchored — `updated_at` contains the word UPDATE, which is how a guard of
exactly this shape passed vacuously from P5 to P11.

`ParityIntegrityRepository.php` exempts **itself**, because it holds the search
terms. That is the same trap the settlement and reversal scans hit and the same
fix.

## Mode

`coexistence_mode_unknown` — a stored mode that is not declared.
`coexistence_mode_not_implemented` — one that is declared but not built.
`coexistence_write_would_be_permitted` — the check that would fire the day
somebody made writing possible. It calls `permitWrite()` and expects false.

## Structure and snapshots

The table and its unique key; valid classification and risk; an employee behind
every measurement; a policy version; the magnitude equal to the difference it
claims; **no magnitude on a row that agrees**; **no untracked row counted as a
divergence**; no duplicate row inside a run; and a warning for PrestaShop
publishing a negative quantity.

## What the measurement found, as diagnostics

`coexistence_oversell_risk_rows` and `coexistence_undersell_risk_rows` are
**warnings**, not errors. A divergence is a fact about two systems, not a
defect in this module; reporting it as an error would put the health screen
permanently red for the condition P14 exists to observe rather than to fix.

`coexistence_ledger_negative_rows` **is** an error — a ledger that nets below
zero is a defect in TWIZA, and P5 has always said so.

`coexistence_never_measured` is deliberately count 0. Never having measured is
not a problem on a shop that has just migrated; it becomes one only when
somebody decides it does, which is a policy call and not this file's to make.
