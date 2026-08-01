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
