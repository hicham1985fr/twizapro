# P7A — The `stock_available` Boundary

Module `twizasolidarity` 0.7.1 · schema 6 · 2026-08-01

---

## 1. The line

P7A computes what may be sold. It writes **nothing** to PrestaShop, and
PrestaShop consults **nothing** of it (ADR-094, ADR-097).

Forbidden in this phase, and each one tested:

```
writing stock_available          StockAvailable::setQuantity
changing a product quantity      changing a combination quantity
registering a stock hook         a synchronisation cron
a reservation                    an allocation
a sale_out movement              intercepting the cart or the order
modifying quickorder             front-office output
```

## 2. Why not, when the numbers are finally right

This is the phase where the temptation is greatest — P7A can finally answer
"how many can we sell". Publishing that to `stock_available` would still be
wrong:

- **quarantined stock is real and must not be sellable.** A synchronisation
  that did not understand dispositions would publish it, which is the exact
  failure P6's quarantine disposition exists to prevent;
- **nothing is reserved.** Two customers could each be told there are seven,
  because seven is what there are — availability without reservation is not a
  promise, and `stock_available` is read as one;
- **`stock_available` is PrestaShop's table.** Writing to it from here makes
  TWIZA a second author of a number the store already owns, and the two would
  disagree the first time either changed alone.

Synchronisation is deferred until reservation and allocation exist to make it
meaningful (ADR-097).

## 3. How the line is held

**In the payload.** Every result carries `is_reservation: false`,
`is_synchronised_with_prestashop: false` and `usable_by_checkout: false`, so
nothing downstream can claim it did not know.

**In the interface.** The Back Office preview is labelled *Preview only — not
synchronized with PrestaShop stock and not used by checkout*, and offers no
repair or sync control.

**In the tests.** Test 217 scans every file the phase owns — by directory, so a
file added tomorrow is covered — and fails on an SQL write against
`stock_available`, a `StockAvailable` mutator, a hook, a front controller, a
front template, a reservation, a `sale_out`, a cart or order interception, or a
cron.

**In the diagnostics.** Four boundary checks do the same scan at runtime:
`availability_writes_stock_available`, `availability_registers_hook`,
`availability_front_office_output`, `availability_reservation_entity`.

Belt and braces on purpose: the most dangerous change to this phase is the one
that looks helpful.

## 4. Verified

Across the whole controlled verification — seventeen units placed, five
location types, batches blocked and expired, two clocks, sixty checks —
`stock_available` stayed at 77 rows / 19 581 units,
md5 `628dec40e47a9d0e4229cf3fa32ee90c`, and products at
`8dfea8635c1303fd6d99f9551df88399`.

## 5. Related

- [P5_STOCKAVAILABLE_BOUNDARY.md](P5_STOCKAVAILABLE_BOUNDARY.md) — the same line, drawn in P5
- [P7A_AVAILABILITY_POLICY.md](P7A_AVAILABILITY_POLICY.md) — what is computed instead
- ADR-094, ADR-097 in [DECISIONS.md](DECISIONS.md)

## The boundary in P14

P14 is the phase ADR-097 said would come: *"closing it is a phase of its own
with its own contract"*. It wrote the contract. **It did not close the
boundary.**

Two of ADR-097's three deferral reasons have been answered by later phases —
quarantined stock can be told from sellable (P6, P7, P13), and units can be
reserved (P9). The third has not: `stock_available` is PrestaShop's table, and
writing to it from here makes TWIZA a second author of a number the store
already owns. That is a governance decision about ownership, and P14 left it to
governance (ADR-186).

What P14 added is the measurement. `StockParityService` reads both figures,
classifies the difference and records it. The read of `stock_available` is a
single SELECT in `StockParityRepository`, and it is the only one in the module.

Two source scans now check every PHP file in the module for a write to that
table or a call to the `StockAvailable` API, and `permitWrite()` returns false
in every mode — including the one that is implemented.

See [P14_STOCK_COEXISTENCE.md](P14_STOCK_COEXISTENCE.md).
