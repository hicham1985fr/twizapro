# P17-D4 — Fulfilment completion & acting-party evidence

**Status:** accepted · **Contract:** `p17d4-fulfilment-execution-1.0.0`
**Schema:** 29 (unchanged) · **Module:** 1.19.0 (unchanged)

---

## 1. The question, and the answer the workflow gave

> Which cooperative actually performed the operational fulfilment?

**None does.** That is the phase's finding, and it is a fact about the
workflow rather than a gap in the records:

- a batch is received into a **TWIZA storage location**, which belongs to a
  **TWIZA sales point** — `ts_sales_point` has **no cooperative column
  anywhere**, and a storage location belongs to a sales point, not to a
  cooperative;
- `FulfillmentConsumptionService::consume()` **refuses a `system` actor** and
  requires an **employee** — "a person asserting that goods left the building"
  (ADR-131);
- the `SALE_OUT` it posts carries that employee immutably, referenced to the
  exact allocation, in the **append-only** ledger.

So the cooperative's role ends at **supply**. The party that executes is the
**platform**.

## 2. Therefore: no executing-cooperative column (ADR-257)

Adding one would have manufactured a fact the workflow cannot produce. Instead
the phase names the parties precisely and declares
`EXECUTOR_COOPERATIVE` as an executor kind **with no producer**, so a later
fact needing it is refused by construction.

## 3. The completion event

`consume()` is load-bearing and already governed: transactional, employee-only,
idempotent on replay (a `COMPLETED` fulfilment is reported as success and does
not post again), and it sets `completed_at` on both the item and the fulfilment.

**No second lifecycle was created**, and no write boundary was added.

## 4. What is evidenced at completion

| Fact | Where | Immutable |
|---|---|---|
| Supply owner (whose goods) | `ts_stock_batch.id_ts_cooperative_snapshot` | yes (P17-D3) |
| **Recorder** (who pressed complete) | `ts_stock_movement.actor_type` / `actor_id` | yes — append-only |
| Where it happened | `ts_order_fulfillment.id_ts_sales_point` | a TWIZA facility |
| When | `occurred_at`, `completed_at` | yes |
| Quantity | `ts_fulfillment_allocation.consumed_quantity` | yes |
| **Executing cooperative** | **nowhere — none exists** | n/a |

## 5. Recorder ≠ executor

Modelled apart even though a TWIZA employee is currently both.
`recorderProvesExecutor()` returns **false** for every input. Collapsing them
would mean that the day a cooperative gains a fulfilment action, the evidence
would silently keep naming the platform.

## 6. Comparisons (§8, §9)

`compareSupplyToExecutor()` and `compareAssignmentToExecutor()` return
MATCH / MISMATCH / EXECUTOR_UNKNOWN / SUPPLY_OWNER_UNKNOWN / NO_ASSIGNMENT.

On this installation both answer **EXECUTOR_UNKNOWN** for every real row — and
that is deliberate. Reporting **MISMATCH** would accuse a cooperative of not
doing something nobody asked it to do.

## 7. P17-D1 fact unlocks — NONE

`fulfilled_assignments`, `fulfilled_quantity`, `fulfilled_gmv_ttc` and any
measured duration **stay refused**. §19 requires cooperative identity + event +
quantity + timestamps + grain + historical stability; the **cooperative
identity of the executor does not exist**, and there are zero fulfilments to
measure regardless.

Declared lead time and measured duration remain separate (§20): no measured
duration was defined, because the governed START and END of a cooperative's
performance interval do not exist while the cooperative does not perform.

## 8. Responsibility boundary

Execution activity is not responsibility. `provesResponsibility()` returns
false, and P17-B.1R governed evidence is still required before any
seller-attributable failure. No reliability score exists.

## 9. Limitations

1. **No cooperative-executed fulfilment exists**, so the acting party is always
   the platform. This is the phase's central finding, not a defect.
2. **No BO surface was built** — §24 says build one only if human confirmation
   is required; the recorder is already captured automatically.
3. **No seller portal action** — §13 forbids smuggling one in.
4. **Live execution-path verification remains DEFERRED**, unchanged from
   P17-D3: creating a fulfilment emits `SALE_OUT` into the append-only ledger,
   which must not be deleted for a test.
5. **Zero fulfilments exist**, so every read model returns empty and the
   quantity-bearing paths are unexercised against real data.

## 10. Related

- [P17D3_FULFILMENT_ATTRIBUTION.md](P17D3_FULFILMENT_ATTRIBUTION.md)
- [P10_FULFILLMENT_MODEL.md](P10_FULFILLMENT_MODEL.md)
- [P3_SALES_POINTS.md](P3_SALES_POINTS.md)
