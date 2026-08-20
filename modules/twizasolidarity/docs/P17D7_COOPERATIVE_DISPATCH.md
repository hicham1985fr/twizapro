# P17-D7 — Cooperative dispatch, TWIZA reception & stock transfer governance

**Status:** partial · **Contract:** `p17d7-cooperative-dispatch-1.0.0`
**Schema:** 31 (unchanged) · **Module:** 1.21.0 (unchanged) · **No persistent schema change**

---

## 1. The finding that came before the feature

P17-D6 put sales-point authorization on `ReceivingSessionService::start()` —
the door where a **count** begins. `ReceivingCommitService::commit()` — the
method that creates the batch and writes `RECEIPT_IN` into the append-only
ledger — asked only:

```php
if ($actorType === ActorType::EMPLOYEE && (int) $actorId <= 0) { … }
```

Two things went through that guard:

1. **Any authenticated employee could commit any session at any sales point.**
   The BO tab's ACL was the only thing in the way, and that is a page
   permission, not a per-building one — precisely what P17-D6 existed to
   replace.
2. **A `system`, `migration` or `fixture` actor skipped the id check
   entirely**, because the `&&` short-circuits when the actor is not an
   employee.

Turning a count into stock is the *last* place that should be less guarded than
opening the count was (ADR-131: a person asserts that goods entered the
building). Fixed: `commit()` now requires an employee outright, then authorizes
that employee for `OPERATION_RECEIVE_COMPLETE` at the point read from the
**session row**, before `START TRANSACTION`.

## 2. Discovered architecture — what already existed

| | |
|---|---|
| `ts_stock_shipment` | sender cooperative NOT NULL, destination sales point NOT NULL, `shipment_type`, `expected_at`/`shipped_at`/`arrived_at`, `status`, **nullable** `created_by_employee` |
| `ts_stock_shipment_item` | offer, `expected_quantity`, lot ref, production/expiry dates — **multi-line capable** |
| `ShipmentStatus` | DRAFT → EXPECTED → IN_TRANSIT → ARRIVED → RECEIVING → PARTIALLY_RECEIVED / COMPLETED, + CANCELLED / ARCHIVED, with a transition table |
| `ts_receiving_session` | shipment, point, start/complete employee, **UNIQUE `idempotency_key`** |
| `ts_receiving_line` | received / accepted / quarantined / rejected / **shortage** / **excess**, accepted + quarantine locations, lot snapshots, `decision_status` |
| `ReceivingCommitService` | one transaction, `RECEIPT_IN` keyed off the session key, `createBatch` carrying `id_ts_cooperative_snapshot` from the **offer** |
| `ts_ssp_audit_event` | customer, cooperative, role, resource, outcome, operation key |

**Nothing was rebuilt.** The state machine already answered §5's A–F separately:
declared (`expected_quantity`), arrived (`received_quantity`), accepted
(`accepted_quantity`), refused (`rejected` / `shortage` / `excess`), where
(`id_ts_storage_location_accepted`), whose (`id_ts_cooperative_snapshot`).

**The gap was the cooperative side.** Shipments were created only by
`AdminTsReceivingController` (an employee) and `ReplenishmentConversionService`
(internal). No cooperative-facing path existed.

## 3. No schema change was required

`created_by_employee` is nullable, so a cooperative-initiated dispatch is
already representable — a NULL employee now means *the cooperative declared it*.

**Who declared it lives in the SSP audit trail, not a new column.** The document
names the **cooperative** because that is the supply provenance; the trail names
the **person** because that is the recorder. Keeping them in two places is what
stops a shared account from becoming the supply owner (§15).

Two constants were added to the existing vocabularies —
`SspAuditAction::DISPATCH_DECLARED` / `DISPATCH_REFUSED` and
`OwnedResource::STOCK_SHIPMENT` — plus `SspAuditService::recordDispatch()`.
No table, no column, **no migration, and therefore no new backup** (§26).

## 4. The tenant boundary

```php
$tenant = $context->idCooperative();          // from the session's membership
$offerCooperative = (int) $offer['id_ts_cooperative'];   // from the offer ROW
```

A posted `id_ts_cooperative` is not merely rejected — **neither side of the
comparison ever consults the request.** The tenant check runs before anything is
revealed about the goods, so a stranger learns only "not your offer", never
whether the id exists.

`own()` filters in SQL (`s.id_ts_cooperative = …`), not by discarding rows in
PHP: a read model that fetches everything and filters afterwards is one `LIMIT`
away from leaking.

## 5. What a dispatch writes — and what it must not

**One shipment, one item, nothing else.** No batch, no movement, no ledger
service. Goods that have left a cooperative and not yet been counted at TWIZA
are *not TWIZA's stock*, and the shipment document is the evidence of that
in-transit state (P17-D5 §17). Only `ReceivingCommitService` turns a count into
stock.

It enters **EXPECTED** — not IN_TRANSIT, not ARRIVED. The cooperative announces
an intention TWIZA can plan around. Claiming transit would assert a carrier
event nobody witnessed; claiming arrival would let the sender decide that TWIZA
has received something.

`mayDeclareReception()` returns **false**, permanently.

## 6. Idempotency and concurrency

The operation key derives a durable `code`, and `ts_stock_shipment.code` is
**UNIQUE**. The lookup is the fast path; the index is the guarantee. A replay
returns `ALREADY_DECLARED` with the same id — verified live.

Reception's idempotency was already load-bearing and untouched: the session's
`idempotency_key` is UNIQUE and `commit()` returns `ALREADY_COMMITTED` on
replay.

## 7. Firewalls held

`affectsFulfilmentExecutionMode()`, `affectsSupplyMode()`,
`affectsSalesChannel()`, `affectsEligibility()` — all **false**, all
mutation-tested. Verified live at close: **0 offers carry a fulfilment execution
mode**, exactly as the owner required. Observation `observe`, shadow `0`,
`operationalModes()` empty. No chooser, ranker or score anywhere in the new
files.

## 8. Verification

| | |
|---|---|
| Unit suite | **16 915 assertions, 0 failures** (+95) |
| Diagnostics | **6 new**, all zero; suite **781 checks, 0 errors** |
| Mutations | **12 run, 11 caught, 1 genuine survivor** (§9) |
| Live | every refusal path + the happy path, against production |
| Fingerprints | **nothing changed** in any tracked table |
| Performance | cooperative list 0.335 ms, `own()` 0.242 ms, 6 diagnostics 0.7 ms |

### The rollback that did not roll back

The live happy-path probe was wrapped in an outer transaction intended to
discard it. It did not: `declare()` issues its own `START TRANSACTION`, and
**MySQL does not nest** — the inner statement implicitly committed the outer
one. One shipment and one item survived.

They were removable (no ledger evidence attached — verified: zero movements
reference a shipment) and were deleted by code, scoped to the probe's unique
`code`. **The three audit rows were retained**: an append-only trail that can be
edited to hide a probe is one that can be edited to hide anything.

Recorded here because the lesson generalises — *a service that manages its own
transaction cannot be isolated by wrapping it in another one.*

## 9. The surviving mutation, honestly

**M12** removed `AND SUM(l.excess_quantity) = 0` from
`dispatch_received_beyond_dispatched` and **survived**.

Category: **unreachable by data**, not untested intent. The query joins
`ts_receiving_line`, which holds **zero rows**; mutated and unmutated SQL both
return the empty set. Killing it needs a receiving-line population, which needs
a real reception, which writes append-only ledger evidence — deferred under §22.

A source assertion grepping for the SQL fragment would have turned it red
without proving anything, which §21 explicitly warns against.

## 10. Deferred, and why

- **Cooperative portal UI (§7)** — the service and its tenant-scoped read model
  exist and are proven; no template or front-controller route was added.
- **Live reception execution path (§22)** — completing a reception creates a
  batch and an append-only `RECEIPT_IN` movement. Cleanup would require deleting
  ledger history, which is forbidden. **LIVE EXECUTION-PATH VERIFICATION
  DEFERRED.**
- **Authenticated browser smoke test** — no cooperative customer session exists
  to test with, and forging one is forbidden.

## 11. Owner decisions still required (§30)

| | Question |
|---|---|
| **A** | May the cooperative choose the destination sales point, or does TWIZA? *(Implemented as cooperative-chooses, validated against `can_receive_stock` — reversible.)* |
| **B** | May a cooperative cancel a dispatch after declaring it sent? |
| **C** | Are partial receptions operationally allowed? *(The model supports them.)* |
| **D** | What are the governed rejection reasons? |
| **E** | Who resolves quantity disputes? |
| **F** | May rejected stock stay at TWIZA pending resolution? *(A quarantine location exists.)* |
| **G** | Does the cooperative need explicit acknowledgement of acceptance? |
| **H** | Does reception trigger any financial consequence? |
| **I** | May one dispatch be split across several destinations? |
| **J** | Is a carrier/handover identity required later? |

## 12. Related

- [P17D6_SALES_POINT_AUTHORIZATION.md](P17D6_SALES_POINT_AUTHORIZATION.md) — the authorization this reuses, and the door it missed
- [P17D61_FULFILMENT_EXECUTION_MODE.md](P17D61_FULFILMENT_EXECUTION_MODE.md) — the mode this must not touch
- [P17D5_INVENTORY_GOVERNANCE.md](P17D5_INVENTORY_GOVERNANCE.md) — provenance, location, in-transit
