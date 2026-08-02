# P19.5 — Managed pilot runbook

**No pilot data was created by this phase.** This is the procedure, not its
execution.

Every step is performed by an **authorized TWIZA employee** in the Back Office
at `/adminstationa`. There is no cooperative login and none is required
(ADR-202).

## Permissions — the same for every step

All eleven module tabs are children of the parent tab `AdminTwizaSolidarity`.
Each carries **independent PrestaShop employee permissions** (view / add / edit
/ delete) granted per profile in *Advanced Parameters → Team → Permissions*.

A pilot operator needs **view + add + edit** on: `AdminTsCooperatives`,
`AdminTsSalesPoints`, `AdminTsCooperativeOffers`, `AdminTsStockLedger`,
`AdminTwizaSolidarity`.

`delete` is **not** required and should not be granted — the module archives
rather than deletes (ADR-027).

---

## 1. Create a Cooperative

| | |
| --- | --- |
| **Tab** | TWIZA Solidarity → Cooperatives |
| **Action** | `submitTsCooperative` |
| **Prerequisites** | geography seeded (12 Moroccan regions, present since P2) |
| **Result** | one `ts_cooperative` row + one `ts_cooperative_lang` row per language |
| **Verify** | `SELECT code, legal_name, status, verification_status, active FROM qb0j_ts_cooperative` |
| **Rollback** | `submitTsCooperativeToggle` to deactivate; `submitTsCooperativeArchive` to archive |
| **Must not** | delete the row directly in SQL — archived, never hard-deleted (ADR-027) |

Required: `code`, `legal_name`, region. `code` is the stable business key.

## 2. Approve and verify it

| | |
| --- | --- |
| **Tab** | Cooperatives |
| **Action** | `submitTsCooperative` with `status` and `verification_status` |
| **Prerequisites** | step 1; the transition must be legal per `CooperativeStatus::canTransition()` |
| **Result** | same row, `status = approved`, `verification_status = verified` |
| **Verify** | diagnostics show no `cooperative_*` finding |
| **Rollback** | transition back if the state machine allows; otherwise archive |
| **Must not** | let the cooperative set these itself — it has no account, and ADR-202 forbids self-verification |

An offer is only eligible when the cooperative is approved and verified.

## 3. Create a Sales Point

| | |
| --- | --- |
| **Tab** | TWIZA Solidarity → Sales points |
| **Action** | `submitTsSalesPoint` |
| **Prerequisites** | region |
| **Result** | one `ts_sales_point` row + `_lang` rows |
| **Verify** | `SELECT code, point_type, status, active, can_store_stock, can_sell_in_store FROM qb0j_ts_sales_point` |
| **Rollback** | `submitTsSalesPointToggle` / `submitTsSalesPointStatus` / `submitTsSalesPointArchive` |
| **Must not** | leave `can_store_stock = 0` — a batch cannot be opened at it, and EXEC-P15 proved stock there counts as **not sellable** (ADR-189) |

Set `status = active`, `active = 1`, `can_store_stock = 1`.

## 4. Create its storage Locations

| | |
| --- | --- |
| **Tab** | Sales points → the point's detail |
| **Action** | `submitTsLocation` |
| **Prerequisites** | step 3 |
| **Result** | one `ts_storage_location` row + `_lang` rows |
| **Verify** | `SELECT code, location_type, active FROM qb0j_ts_storage_location` |
| **Rollback** | `submitTsLocationToggle`; `submitTsLocationDelete` only while unused |
| **Must not** | post an opening balance to a non-sellable location and expect it to publish — location type decides sellability |

At least one location of a **sellable** type is required for the pilot.

## 5. Select an existing PrestaShop Product

| | |
| --- | --- |
| **Tab** | Catalog → Products (**core**, not TWIZA) |
| **Action** | choose an existing product; note its `id_product` |
| **Prerequisites** | none |
| **Result** | **no TWIZA record** |
| **Verify** | `SELECT id_product, reference, active FROM qb0j_product WHERE id_product = ?` |
| **Rollback** | n/a — nothing changed |
| **Must not** | **create or modify a product, its price or its tax rule.** Forbidden by this phase and by the standing constraints |

Prefer a product that is active and **not** on the wrong tax group (see blockers).

## 6. Create a Cooperative Offer

| | |
| --- | --- |
| **Tab** | TWIZA Solidarity → Cooperative offers |
| **Action** | `submitTsOffer` |
| **Prerequisites** | approved+verified cooperative (1–2), existing `id_product` (5) |
| **Result** | one `ts_cooperative_product_offer` row; a price change also writes `ts_offer_price_history` |
| **Verify** | `SELECT code, status, eligibility_status, default_supply_mode, purchase_price FROM qb0j_ts_cooperative_product_offer` |
| **Rollback** | `submitTsOfferToggle`, `submitTsOfferStatus` |
| **Must not** | omit the supply mode — there is **no default**, deliberately (ADR-029), because a default that is only usually right produces settlements computed from a guess |

Set `status = approved` and `eligibility_status = eligible`.

## 7. Create a Stock Batch

| | |
| --- | --- |
| **Tab** | TWIZA Solidarity → Stock ledger |
| **Action** | `submitTsBatch` |
| **Prerequisites** | offer (6) |
| **Result** | one `ts_stock_batch`, `status = draft`, with cost and supply mode **frozen as snapshots** (ADR-020) |
| **Verify** | `SELECT code, status, purchase_price_snapshot, expiry_date FROM qb0j_ts_stock_batch` |
| **Rollback** | `submitTsBatchStatus` while still draft |
| **Must not** | expect a later offer price change to alter this batch — the snapshot is the point |

## 8. Post an opening balance

| | |
| --- | --- |
| **Tab** | Stock ledger |
| **Action** | `submitTsOpening` |
| **Prerequisites** | batch (7), sellable location (4) |
| **Result** | `ts_stock_movement` rows — **append-only**; batch becomes `open` |
| **Verify** | `SELECT SUM(quantity_delta) FROM qb0j_ts_stock_movement WHERE id_ts_stock_batch = ?` |
| **Rollback** | **never delete a movement.** Use `submitTsCorrection` or `submitTsAdjustment`, which post a compensating movement |
| **Must not** | edit or delete a movement row in SQL — the ledger is append-only by design |

**Keep the pilot quantity small.** Everything downstream is proportional to it.

## 9. Preview canonical Availability

| | |
| --- | --- |
| **Tab** | Stock ledger (availability view) |
| **Action** | read-only |
| **Prerequisites** | step 8 |
| **Result** | none — computed |
| **Verify** | physical / sellable / excluded must agree with the batch, and sellable must be **0** if the sales point is inactive, suspended, or cannot store stock (ADR-189) |
| **Rollback** | n/a |
| **Must not** | treat physical as sellable — that distinction is what P6/P7/EXEC-P13 exist for |

## 10. Measure coexistence

| | |
| --- | --- |
| **Tab** | TWIZA Solidarity (health) → Stock coexistence |
| **Action** | `submitTsMeasureParity` |
| **Prerequisites** | step 8 |
| **Result** | `ts_stock_parity_snapshot` rows. **Nothing is synchronised** |
| **Verify** | the pilot product should now be `divergent`; every other product stays `not_tracked_by_twiza` (ADR-187) |
| **Rollback** | none needed — a measurement writes only its own record and is evidence |
| **Must not** | read a measurement as a shop-by-shop figure — refused on multi-shop anyway (ADR-200) |

## 11. Create an Advisory publication plan

| | |
| --- | --- |
| **Tab** | TWIZA Solidarity → Publish the sellable figure |
| **Action** | set mode to `advisory` (`submitTsCoexistenceMode`), then `submitTsPlanPublication` |
| **Prerequisites** | exactly **one shop** (ADR-200); no other open plan |
| **Result** | one `ts_stock_publication` (`draft`) + one `ts_stock_publication_line` **per catalogue row**, each with a reason |
| **Verify** | the pilot line reads `decision = apply`, `reason = corrects_divergence`; all others `not_tracked_by_twiza` |
| **Rollback** | `submitTsCancelPublication` — nothing was written |
| **Must not** | leave the mode on `advisory` after the pilot. Return it to `observe` |

## 12. Review and approve it

| | |
| --- | --- |
| **Action** | `submitTsApprovePublication` |
| **Result** | `status = approved`, `approved_by_employee` recorded |
| **Verify** | `stock_available` md5 **unchanged** — approving writes no quantity |
| **Rollback** | `submitTsCancelPublication` |
| **Must not** | approve without reading the lines. This is the act ADR-192 exists for |

## 13. Apply it

| | |
| --- | --- |
| **Action** | `submitTsApplyPublication`, typing **`APPLY`** in the confirmation box |
| **Result** | `stock_available` changed **through PrestaShop's own API** (ADR-191); lines marked applied; status `applied` |
| **Verify** | the shop quantity equals TWIZA's sellable figure; counts add up to what was planned |
| **Rollback** | `submitTsRevertPublication` (step 15) |
| **Must not** | apply twice — refused by status; and never write `stock_available` by SQL |

**This is the only step in the pilot that a customer can see.**

## 14. Verify it

| | |
| --- | --- |
| **Action** | `submitTsVerifyPublication` |
| **Result** | a fresh parity run recorded as `parity_run_after` |
| **Verify** | the pilot row's divergence is now **0**, measured by EXEC-P14 code that knows nothing about publications |
| **Rollback** | n/a — read-only measurement |
| **Must not** | accept the publication's own counts as proof. That is what this independent measurement is for |

## 15. Revert it safely

| | |
| --- | --- |
| **Action** | `submitTsRevertPublication` |
| **Result** | each applied line restored to `previous_quantity`; status `reverted` |
| **Verify** | `stock_available` md5 **identical to before step 13** |
| **Rollback** | n/a — this is the rollback |
| **Must not** | expect a row somebody else changed since to be restored — it is refused and recorded (ADR-193) |

Then set the mode back to `observe`.

## 16. Archive or clean the pilot if abandoned

**Order matters — dependencies first.**

| Object | Correct action |
| --- | --- |
| Publication | leave it. It is evidence a quantity changed and by whom; there is no operator delete, deliberately |
| Parity snapshots | leave them. Evidence of what both systems said |
| Stock movements | **never delete.** Post a compensating movement (`submitTsCorrection`) to bring the balance to zero |
| Batch | `submitTsBatchStatus` → closed |
| Offer | `submitTsOfferToggle` → inactive |
| Location | `submitTsLocationToggle` → inactive |
| Sales point | `submitTsSalesPointArchive` |
| Cooperative | `submitTsCooperativeArchive` |
| PrestaShop product | **untouched** — it was never TWIZA's |

**Must not:** run `DELETE` against any `ts_*` table. An uninstall retains
business data by design (ADR-021), and the fixture-only helpers
(`deleteRunForFixture`, `deleteForFixture`) are named for what they are.

---

## Prerequisites summary

```
geography (seeded) → cooperative → [approved + verified]
                                        ↓
region → sales point [active, can_store_stock] → storage location [sellable type]
                                        ↓
existing PrestaShop product ─── + cooperative ──→ offer [approved + eligible]
                                        ↓
                                     batch → opening balance → ledger
                                        ↓
                            availability → parity measurement
                                        ↓
              advisory → plan → approve → apply → verify → revert → observe
```

## Operations that must not be attempted anywhere in the pilot

- creating or modifying a product, price or tax rule;
- writing `stock_available` by SQL, or through anything but the approved
  publication;
- deleting a stock movement, a publication, or a parity snapshot;
- enabling `TS_CONTRACT_REQUIRED` or the contract entry point — checkout is out
  of pilot scope;
- setting an authoritative coexistence mode — refused (ADR-201);
- running the pilot on a multi-shop installation — refused (ADR-200);
- granting a cooperative any account — none exists (ADR-202).
