# P4.5 — Price-History Immutability

Module `twizasolidarity` 0.5.0 · schema 4 · verified 2026-07-31

`ts_offer_price_history` records what TWIZA agreed to pay a cooperative, and
when. It is the evidence a disputed settlement is reconstructed from, so it is
**append-only through every application path**.

---

## 1. The guarantees, and where each is enforced

| Guarantee | Enforcement | Test |
|---|---|---|
| No repository update | there is no `update(self::TABLE_PRICE_HISTORY …)` anywhere | 135 |
| No ordinary repository delete | exactly **one** delete exists, inside `deleteOffer()` | 135 |
| No Back Office edit or delete | the controller never names the table and never calls `deleteOffer()`; the template offers no such control | 135 |
| Creation writes an opening row | `save()` inserts with `old_price = NULL` when there was no previous price | 136 |
| A real price change appends exactly one row | the insert is guarded by `if ($oldPrice === null \|\| $oldPrice !== $newPrice)` | 136 |
| An unchanged price appends nothing | same guard; both sides normalised through `formatPrice()` first, so `12.5` and `12.500000` are not mistaken for a change | 136 |
| Latest row equals the current offer price | written in one transaction; `offer_price_history_out_of_sync` reports any drift | 136 |
| Uninstall retains history | `ts_offer_price_history` is in `SchemaInstaller::BUSINESS_TABLES` | 135 |
| Fixture cleanup may remove it, as a dependency only | `deleteOffer()` removes history **with** its offer, guarded by the `TEST-` marker, archived + inactive, CLI only | 116, 135 |

---

## 2. Atomicity

The offer write and its journal entry happen in **one transaction**. If the
history insert fails, the offer write rolls back with it — so there is no state
in which a price exists without the row that records how it got there.

---

## 3. The actor

`changed_by_employee` records who made the change.

`0` means **no logged-in employee**: a CLI run, a migration, or an automated
process. It is a documented sentinel exposed as `OfferRepository::ACTOR_SYSTEM`,
not a missing value — PrestaShop employee ids start at 1, so `0` can never
collide with a real one, and a reader of the journal can tell a human change
from a system one without guessing.

Verified live: a fixture offer created through the CLI harness recorded actor
`0`; a subsequent price change passed employee `4` and recorded `4`.

---

## 4. Verified live

```
opening old_price IS NULL   : YES
changed_by_employee         : 0   (system actor)
no-change save   => rows=1        (unchanged)
price change     => rows=2
latest=11.000000 current=11.000000 match=YES employee=4
```

---

## 5. The limitation, stated plainly

**This is application-level immutability, not database-level immutability.**

The module's database user holds `UPDATE` and `DELETE` on its own tables —
PrestaShop requires broad privileges, and `deleteOffer()` needs `DELETE` to
remove a fixture's history alongside its offer. Anyone with direct SQL access
can therefore alter or remove a history row, and **no application guarantee can
prevent that**.

What the module does instead is make it **detectable**:

- `offer_price_history_out_of_sync` compares the newest journal entry against
  the offer's current price. A price changed by direct SQL without a matching
  journal row shows up here;
- `offer_missing_initial_price_history` reports an offer with no opening row;
- `offer_orphan_price_history` reports rows whose offer is gone.

Genuine tamper-evidence would need either a database-level restriction (a
separate user, or a trigger refusing `UPDATE`/`DELETE`) or a chained hash per
row. Both are outside P4.5 and neither is implemented. The honest statement is
that the journal is **append-only by construction of the application, and
tamper-evident by diagnostics — not tamper-proof.**

---

## 6. Related

- [P4_PRICING.md](P4_PRICING.md)
- [P4_5_NULL_PERSISTENCE_AUDIT.md](P4_5_NULL_PERSISTENCE_AUDIT.md)
- [DECISIONS.md](DECISIONS.md) — ADR-046, ADR-052
