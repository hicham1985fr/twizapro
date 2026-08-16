# P17-D5 — Inventory ownership, location, channel & fulfilment-mode governance

**Status:** governance accepted · **Contract:** `p17d5-inventory-facts-1.0.0`
**Schema:** 29 (unchanged) · **Module:** 1.19.0 (unchanged)

---

## 1. The headline: the architecture already says it

> Goods physically stored at a TWIZA sales point may still belong to the
> cooperative.

Tracing the model to find what would be needed to say that truthfully found
that it is **already said**, in five separate places:

| Fact | Source | Mutability |
|---|---|---|
| **Supply provenance** | `ts_stock_batch.id_ts_cooperative_snapshot` | **insert-only** |
| **Physical location** | `ts_stock_movement.id_ts_storage_location` → `ts_storage_location.id_ts_sales_point` | append-only ledger |
| **Sales channel** | `ts_stock_reservation.sales_channel`, cart/order context | property of the *sale* |
| **Fulfilment executor** | the platform (P17-D4) | — |
| **Operational actor** | `ts_stock_movement.actor_type` / `actor_id` | append-only |

**No table and no column was added.** What was missing was a *name* for the
distinction and somewhere to pin the conservation rules.

## 2. Why one batch can be in two places (§9, §10)

**The batch carries no location.** Location lives on the movement, so:

- one batch can stand in several storage locations at once;
- location history is reconstructable from the ledger;
- per-location balances are **derived** — `StockRepository::batchLocationBalance()`
  and `balancesByLocation()` already exist;
- provenance is carried **once**, on the batch, independent of where goods sit.

Verified live: the pilot batch's per-location balances sum exactly to its total.
**One quantity model — not three that can drift.**

The §10 invariant (A owns 20; 10 at X, 5 at Y, 5 not yet received) is therefore
representable today, without duplication.

## 3. Provenance ≠ ownership (owner decision **D1**)

The schema evidences **who supplied the goods**, captured at reception from the
governed offer (`ReceivingCommitService` → `createBatch`). It does **not**
evidence legal title, which no table has ever been asked about.

The contract therefore says `SUPPLY_PROVENANCE`, not "owner". Calling it
ownership would claim something the model cannot prove.

## 4. Transfer and reception already exist (§14, §15)

`ts_stock_shipment` carries `id_ts_cooperative` (**the sender**, NOT NULL) and
`id_ts_sales_point` (**the destination**, NOT NULL) with `expected_at` and
`status`. `ts_receiving_session` links shipment → sales point →
`started_by_employee` / `completed_by_employee`.

So *which cooperative sent it, what, where to, who received it, when, and the
resulting batch* are all already provable. **0 rows** — the workflow exists and
has never been used.

## 5. Sales channel already exists (§11, §12)

`SalesChannel`: `online_web`, `kiosk`, `assisted_kiosk`, `pos_counter`,
`phone_order` — on the **reservation and the order context**, never on the
batch. Stock is channel-agnostic and the channel belongs to the sale, which is
the correct placement. **No `online_stock` integer was invented**; reserved and
available quantities already exist in the reservation model.

## 6. The genuine gap: sales-point authorization (§16, §17)

**Cooperative tenancy exists** — `ts_cooperative_user` maps customer →
cooperative with role, revocation and an `active_customer_key` enforcing one
active membership (SSP-1/SSP-2).

**Sales-point tenancy does not exist.** Every `id_ts_sales_point` column in the
database sits on an *operational document* (fulfilment, shipment, receiving,
replenishment, return, storage location) — **never on an authorization**.

There is no "this actor may operate sales point X", so §17's tenant isolation
cannot be built without first deciding *what kind of actor a sales-point
operator is*. That is owner decision **D-A** below.

## 7. Fulfilment mode is declared, never inferred (§20, §21)

Nothing in the model declares TWIZA-stock vs direct-cooperative fulfilment, and
`modeIsDeclarable()` returns **false** rather than guessing.

Both inferences are explicitly forbidden and mutation-tested:

- "a batch exists → TWIZA fulfils"
- "no batch → the cooperative fulfils"

An empty shelf is an operational accident, not a commercial arrangement.

## 8. The two decision problems stay apart (§2, §24)

`PROBLEM_CUSTOMER_ORDER_ALLOCATION` and `PROBLEM_REPLENISHMENT_SUPPLY` are named
separately. Restocking a shelf and choosing who serves a customer have different
subjects, inputs and outcomes. Neither is implemented, and merging them into one
"give the order to a seller" function is refused by construction.

## 9. Owner decisions required

| | Decision | Why it blocks implementation |
|---|---|---|
| **D-A** | Is a sales-point operator a PrestaShop **employee** or a **customer account** (like cooperative users)? | Determines the entire authorization model; nothing can be built until the actor class is chosen. |
| **D-B** | May a cooperative fulfil a customer order **directly**? | P17-D4 proved no cooperative executes today. Direct mode is a business decision, not an engineering one. |
| **D-C** | If yes, **which** offers/products may use direct fulfilment, and **where** is the mode declared (offer? assignment? cooperative capability?) | Mode must live on a governed entity, chosen deliberately. |
| **D-D** | May one cooperative's stock be split across **several** TWIZA sales points? | The model supports it; whether the business wants it is a policy. |
| **D-E** | Should a sales-point shortage create a **replenishment demand**, a **direct-order fallback**, or both? | §24 keeps both possible; only the owner can choose. |
| **D-F** | May a cooperative **initiate** a dispatch, or only TWIZA? | `ts_stock_shipment` supports either; the actor rule is undecided. |
| **D-G** | Must a sales point explicitly **accept/reject** a reception? | Receiving sessions exist; the acceptance gate is a policy. |
| **D-H** | Is online sellable quantity **derived** or **manually allocated**? | Derivation is possible today; manual allocation would need new storage and a reason. |
| **D-I** | How are **local (POS) sales** attributed and settled to the cooperative? | Channel and provenance both exist; the settlement rule does not. |

**D1 (terminology)** is answered in this phase: **supply provenance**, not
ownership — unless the owner states that legal title transfers, in which case the
name and the model must change together.

## 10. What was NOT built, deliberately

- No new table or column (§42: no historical question needed one).
- No inventory dashboard (§34 — separate phase, after the domain is stable).
- No replenishment demand entity (§25 — speculative until D-E is answered).
- No sales-channel abstraction beyond what exists (§12).
- No allocator, supplier chooser, score or ranking (§26, §27).

## 11. Limitations

1. **Sales-point authorization is absent** — the phase's central gap (D-A).
2. **Fulfilment mode has no home** (D-B/D-C).
3. **Zero fulfilments, shipments, receiving sessions and assignments exist**, so
   every workflow above is verified structurally rather than in motion.
4. **Live transfer/reception verification is DEFERRED**: exercising them emits
   append-only ledger movements that must not be deleted for a test.
5. **Local-sale settlement attribution is unproven** (D-I) — provenance and
   channel exist, but no rule connects them to a payout.

## 11a. Operational finding — the module is not enabled for the shop

Discovered while taking this phase's fingerprints, and **not changed**:

```
qb0j_module.active           = 1
qb0j_module_shop rows        = 0     ← every other module has one
Module::isEnabled(...)       = NO
BO tabs active               = 13    (which is why the admin screens work)
registered hooks             = 6     (which therefore never fire)
```

So `actionValidateOrder`, `actionOrderStatusPostUpdate`,
`actionQuickOrderBeforeValidateOrder`, `displayCustomerAccount`,
`displayProductAdditionalInfo` and `displayAdminOrderMainBottom` are registered
but inert. The most likely cause is the P17-D2.1 incident, where PrestaShop
disabled the module after a failed upgrade check: `module.active` was restored,
the `module_shop` row was not.

**Deliberately left as found.** Adding the row would activate six hooks — two of
them on the live order path — on a production storefront with real customers and
live WhatsApp notifiers. Whether the module should be live at all while P17 is
in progress is the owner's call, not a repair to be slipped into a governance
phase.

Every verification in this phase reads the database and the domain directly, so
none of it depended on the hooks; the BO diagnostics screen is reachable because
tabs are independent of `module_shop`.

## 12. Related

- [P17D4_FULFILMENT_EXECUTION.md](P17D4_FULFILMENT_EXECUTION.md)
- [P17D3_FULFILMENT_ATTRIBUTION.md](P17D3_FULFILMENT_ATTRIBUTION.md)
- [P5_STOCK_BATCHES.md](P5_STOCK_BATCHES.md) · [P5_STOCK_LEDGER.md](P5_STOCK_LEDGER.md)
- [P6_RECEIVING_SESSIONS.md](P6_RECEIVING_SESSIONS.md) · [P3_SALES_POINTS.md](P3_SALES_POINTS.md)
- [SSP1_IDENTITY.md](SSP1_IDENTITY.md)
