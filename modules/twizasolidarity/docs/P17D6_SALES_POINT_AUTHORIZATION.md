# P17-D6 — Sales-point authorization

**Status:** partial (authorization complete; dispatch/reception workflow deferred)
**Contract:** `p17d6-sales-point-authorization-1.0.0` · **Schema:** 30 · **Module:** 1.20.0

---

## 1. What could not be represented before

> "Employee #4 may operate sales point #272."

Every `id_ts_sales_point` column in the schema sits on an operational
**document** — shipment, receiving session, fulfilment, replenishment, return,
storage location — and never on a permission. `ReceivingSessionService::start()`
therefore asked exactly one question about the actor: `$employeeId > 0`.

Cooperative tenancy has been first-class since SSP-1. Sales-point tenancy did
not exist at all.

## 2. The cardinality (owner decision D-A)

```
many employees  → one sales point      a shift has more than one person
one employee    → many sales points    a supervisor covers two towns
```

So `ts_sales_point_user` deliberately does **not** copy `ts_cooperative_user`'s
one-live-row-per-actor key. It copies the shape that keeps history:

```sql
`active_pair_key` VARCHAR(48) GENERATED ALWAYS AS
    (IF(`active` = 1 AND `revoked_at` IS NULL,
        CONCAT(`id_employee`, ':', `id_ts_sales_point`), NULL)) STORED,
UNIQUE KEY `uq_ts_sales_point_user_active` (`active_pair_key`)
```

A second **live** grant for a pair is refused by the engine; any number of
revoked ones coexist beside it. That is what makes grant → revoke → re-grant
auditable instead of an `UPDATE` that erases the last revocation. Verified live
on MariaDB 11.8: the duplicate insert raises 1062, and `grant()` translates that
into `0` rather than letting index names leak to callers.

## 3. Administrative supremacy (§7) — option B, deliberately

**A SuperAdmin still needs an explicit grant.**

They may grant themselves any point in one click, so "unrestricted by
definition" buys convenience and costs the only thing the table produces: a
named party on every operational act. An unrestricted-by-role reception would
record an employee who was never authorised for that building, and the audit
trail could not tell an administrator covering a shift from one acting by
accident.

Supremacy is preserved where it belongs — over the **grant**, not over the
operation. Administering authorizations requires an administrative profile or
capability, never a sales-point authorization, so an operator cannot widen their
own reach.

## 4. The request may name a point; it may never supply the authority

`SalesPointAccessService::authorize()` takes the employee id **from the
authenticated context** and answers from the database alone. It never reads
`Tools::getValue`, `$_POST` or `$_GET` — asserted by test and by diagnostic.

In the receiving path the point judged is read from the **shipment**, under its
lock:

```php
$destination = (int) $shipment['id_ts_sales_point'];
$verdict = $this->access->authorize($employeeId, $destination,
    SalesPointAuthorization::OPERATION_RECEIVE_START);
```

A caller cannot nominate the building it would like to be measured against,
because the only building that matters is the one the goods are addressed to.

A refusal returns its own status, `UNAUTHORIZED` — not `INVALID`. "You may not
receive here" and "this shipment cannot be received" are different sentences to
somebody standing in a warehouse holding a box.

## 5. Two defects the verification caught, not the design

1. **The decision memo was per-instance.** A revoke cleared only the cache of
   the repository that performed it, while another instance held elsewhere in
   the same request went on answering "authorized" from a memo taken before
   access was withdrawn. That fails **open** — the one direction an
   authorization cache must never fail. Now `static`, so a revocation
   invalidates request-wide.
2. **`isLive()` accepted an empty `revoked_at` as "never revoked."** A
   malformed row granted access. Only a real `NULL` counts now: the cost of
   refusing an ambiguous row is a support call; the cost of accepting one is a
   stranger in a warehouse.

Also caught: `Db::insert()`'s `$null_values` flag means *"write an empty value
as NULL"*, not *"allow NULLs"* — the opposite of the comment in the first draft.
The revocation columns are now omitted so the DDL's defaults apply.

## 6. No authorization is backfilled

23 employees, one sales point, and nothing in the database records who has ever
worked there. Granting all 23 would invent 23 administrative acts whose
`granted_by_employee` would each be a lie; granting none is the truth about what
is known.

**Consequence, stated plainly:** until an administrator grants the first
authorization, nobody may open a receiving session. With zero receiving sessions
and zero inbound shipments, that stops nothing that was happening.

## 7. What already existed — and was therefore not rebuilt

The discovery found the dispatch and reception domain far richer than expected:

| | |
|---|---|
| `ts_stock_shipment` | sender cooperative NOT NULL, destination sales point NOT NULL, `shipment_type`, `expected_at`, `shipped_at`, `arrived_at`, `status`, nullable `created_by_employee` |
| `ts_stock_shipment_item` | offer, `expected_quantity`, lot reference, production/expiry dates |
| `ShipmentStatus` | DRAFT → EXPECTED → IN_TRANSIT → ARRIVED → RECEIVING → PARTIALLY_RECEIVED / COMPLETED, plus CANCELLED / ARCHIVED, with a transition table |
| `ts_receiving_session` | shipment, sales point, `started_by_employee`, `completed_by_employee`, **UNIQUE `idempotency_key`** |
| `ts_receiving_line` | received / accepted / quarantined / rejected / **shortage** / **excess** quantities, accepted and quarantine locations, lot snapshots, `decision_status` |

So §14's critical invariant (**DISPATCHED ≠ RECEIVED**) already holds; §20's
short-receipt semantics and §21's MATCH/SHORT/OVER facts are already modelled;
§25's location binding already has its columns. **No second shipment or
receiving domain was created.**

`created_by_employee` being nullable means a cooperative-initiated dispatch is
already representable without a schema change.

## 8. What is NOT done — and why

| Section | Deferred | Reason |
|---|---|---|
| §11–§15 | Cooperative-initiated dispatch | Needs a cooperative capability, a portal surface and tenant tests — a phase's worth of work on top of the authorization it depends on |
| §26–§27 | Cooperative and sales-point inventory read models | Depend on the dispatch flow existing |
| §28–§29 | Online sellable derivation, channel handling | Unchanged; no manual online-stock store was introduced (D-H honoured by inaction) |
| §30 | Fulfilment-mode declaration | **Architecturally ambiguous** — see below |
| §32 | Shortage fact | Derivable from existing balances; not implemented to avoid a fact nobody reads |
| §35–§37 | BO and portal surfaces | Nothing to administer until grants exist; the API is ready for them |

**§30 — the fulfilment-mode home is genuinely ambiguous.** The offer, the offer
*revision*, the product proposal and the assignment snapshot are all plausible
homes, and the choice determines whether an offer edit can rewrite a historical
assignment's mode. §30 explicitly permits stopping this sub-slice; it is stopped,
and it did not block the authorization work.

**§31 — P17-D4 executor semantics are unchanged.** No cooperative executor
appeared because dispatch authorization exists. `FulfilmentExecution` is
untouched; the platform remains the only evidenced executor.

## 9. Firewalls, proven at close

- `ObservationMode::operationalModes()` = `[]` — no mode chooses a seller.
- Observation `observe`, shadow `0`, unchanged.
- No `chooseSeller`, `selectSeller`, `autoAssign`, `chooseSupplier`,
  `selectSupplier`, `autoReplenish` — asserted across all three new files.
- No score, rank, reliability or penalty vocabulary.
- **§55 financial:** D-I untouched. No POS payout, settlement, tax or commission
  rule. Provenance survives reception unchanged, so a future financial phase has
  what it needs; nothing was built for it.

## 10. Related

- [P17D5_INVENTORY_GOVERNANCE.md](P17D5_INVENTORY_GOVERNANCE.md) — the phase that reported this gap
- [P17D50_MODULE_SHOP_ENABLEMENT.md](P17D50_MODULE_SHOP_ENABLEMENT.md)
- [SSP1_IDENTITY.md](SSP1_IDENTITY.md) — the cooperative membership this deliberately does not copy
- [P6_RECEIVING_SESSIONS.md](P6_RECEIVING_SESSIONS.md) · [P3_SALES_POINTS.md](P3_SALES_POINTS.md)
