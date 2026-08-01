# P5 — The `stock_available` Boundary

Module `twizasolidarity` 0.6.0 · schema 5 · 2026-08-01

---

## 1. The rule

**P5 writes nothing to PrestaShop's `stock_available` table.**

No write, no `StockAvailable::update()`, no hook, no cron, no front-office
output. See [ADR-061](DECISIONS.md).

---

## 2. Why the order matters

The TWIZA ledger records **physical quantity**: what exists, where.

What may be **sold** is a different number. It excludes:

- goods in quarantine awaiting inspection;
- damaged goods;
- returns not yet assessed;
- anything in a location that is not sellable;
- anything a later commercial rule holds back.

Deciding that needs **quality acceptance (P6)** and a **sellability decision
(P7)**. Mirroring physical quantity into `stock_available` today would publish
quarantined stock as buyable — and the failure would be invisible until a
customer bought something that should never have been sold.

So the ledger is proven first, then receiving and quality, then sellability, and
only then synchronisation.

---

## 3. How it is enforced

| Layer | Enforcement |
|---|---|
| Tests | every module file is scanned for a write to `stock_available` or a `StockAvailable::` call |
| Tests | and for `registerHook()` or a `hook*` handler — still **zero hooks** |
| Diagnostics | `stock_available_written_by_twiza` reads the shipped source and reports one if it ever appears |
| Verification | an MD5 fingerprint over `stock_available` before and after the whole P5 run |

Verified live: the fingerprint was **identical**, and `stock_available` still
reads 77 rows / 19,581 units.

---

## 4. What P7 will have to decide

Synchronisation is not a copy. It is a translation, and it needs answers to:

- which location types contribute to sellable quantity;
- what happens to reserved-but-not-shipped stock;
- whether a blocked batch is subtracted immediately;
- how a correction propagates;
- what happens when the two disagree, and which wins.

None of those has an obvious default, which is exactly why P5 does not guess.

---

## 5. Related

- [P5_STOCK_LEDGER.md](P5_STOCK_LEDGER.md)
- [ARCHITECTURE_BASELINE.md](ARCHITECTURE_BASELINE.md) — native inventory state
- [DECISIONS.md](DECISIONS.md) — ADR-005, ADR-018, ADR-061

---

## The boundary after P6

Unchanged, and now under more pressure — which is the point of writing it down
again.

P6 creates real physical stock from real deliveries. It would be tempting to
push an accepted quantity into `stock_available` so the shop reflects it. P6
does **not**, and no P6 file names `stock_available` or `StockAvailable` at all;
a test asserts this across eleven of them.

Why not, still:

- **quarantined stock is real and must not be sellable.** A synchronisation that
  did not understand dispositions would publish it;
- **what may be sold** needs a sellability decision — which sales points, which
  locations, what is reserved — and none of that exists yet;
- `stock_available` is PrestaShop's table, and writing to it from here would
  make TWIZA a second author of a number the store already owns.

P7 is where that question is answered, as a **derived** synchronisation from
the ledger — a projection with an explicit direction of flow, not a second
source of truth.

Verified after P6: `stock_available` 77 rows / 19 581 units, md5
`628dec40e47a9d0e4229cf3fa32ee90c` — identical before and after the whole
controlled verification, including two committed receipts.

---

## The boundary after P7A

P7A is where the temptation peaks: the module can now answer "how many of these
can we sell" precisely, with reasons. It still writes nothing.

The three reasons, in order of importance (ADR-097):

1. **Quarantined stock is real and must not be sellable.** A synchronisation
   that did not understand dispositions would publish it — the exact failure
   P6's quarantine disposition exists to prevent.
2. **Nothing is reserved.** Two customers could each truthfully be told there
   are seven. `stock_available` is read as a promise; availability without
   reservation is not one.
3. **It is PrestaShop's table.** Writing to it from here makes TWIZA a second
   author of a number the store already owns, and they would disagree the first
   time either changed alone.

Synchronisation waits for reservation and allocation to exist and make it
meaningful. Until then the boundary is held by four independent guards: the
result payload (`usable_by_checkout: false`), the Back Office label, a test
that scans every P7A file, and four runtime diagnostics.

Full detail in [P7A_STOCKAVAILABLE_BOUNDARY.md](P7A_STOCKAVAILABLE_BOUNDARY.md).

---

## Still true after P8

P8 introduced the cart context, the plan token and order attachment — and none
of it writes to `stock_available`.

An order arriving through the quick-order form now gets a TWIZA context recorded
against it. That is **bookkeeping**: it says which quote the order came from. It
moves no stock, decrements nothing, and synchronises nothing.

PrestaShop continues to be the only author of `stock_available`, exactly as
ADR-097 decided. Five P8 diagnostics (41–45) and the test suite scan the cart
namespace for any write path, any reservation or allocation entity, any use of
the stock ledger, and any `sale_out`.

The store's fingerprint was identical before and after the full P8 verification:
77 rows, 19 581 units, md5 `628dec40e47a9d0e4229cf3fa32ee90c`.

---

## Still true after P9

P9 introduced reservations and batch allocation, and none of it writes to
`stock_available`.

ADR-097 deferred synchronisation *until reservation existed*. Reservation now
exists, and the answer is still no — for a different reason. `stock_available`
is read as what a shop **has**; a reservation changes what the **next customer**
may take. Publishing `free_to_reserve` there would make the storefront figure
fall when somebody starts a checkout and rise again when their reservation
expires (ADR-126).

What would make it right is stock actually leaving the ledger: a `sale_out`
movement, which is P10.

Fingerprint identical before and after the full P9 verification: 77 rows,
19 581 units, md5 `628dec40e47a9d0e4229cf3fa32ee90c`.

See [P9_STOCKAVAILABLE_BOUNDARY.md](P9_STOCKAVAILABLE_BOUNDARY.md).
