# P17-D7.1 — Cooperative dispatch portal activation

**Status:** complete · **Schema:** 31 (unchanged) · **Module:** 1.21.0 (unchanged)
**No persistent schema, configuration or migration change**

---

## 1. Three repairs came before the feature

P17-D7 left the dispatch service unreachable. Routing to it exposed three
defects, none cosmetic.

### 1.1 `OwnedResource::STOCK_SHIPMENT` was declared and never registered

P17-D7 added the constant but not the matrix entry, so `isKnown()` returned
false and every capability derived from it failed closed. Safe — and silently
unusable.

### 1.2 The capability did not exist

The brief's entry baseline assumed it did. It did not. Added as:

| Capability | Default | Why |
|---|---|---|
| `ts_stock_shipment:view` | **on** | Seeing your own dispatches is ordinary self-service |
| `ts_stock_shipment:create` | **off** | Declaring one is a new operational obligation on both sides, and P17-D7 recorded that whether a cooperative may dispatch at all is an owner decision |

Delegable, so TWIZA turns it on per cooperative through the existing override
mechanism — reversibly, without a release.

Role matrix: **operator sees, owner declares.** Elsewhere in that matrix the
operator prepares and the owner commits, because committing speaks to TWIZA on
the cooperative's behalf. Telling TWIZA that goods have left the building is
exactly that kind of statement, and TWIZA will plan a reception around it.

### 1.3 Every SSP write form was posting an empty CSRF token

`$ts_token` and `$ts_action_url` were referenced by the revision and proposal
forms and **never assigned anywhere in the front controller**. So every submit
posted an empty token, `isTokenValid()` refused it, and `postProcess()` answered
*"This form has expired"* to every write.

The cooperative self-service write surface has been inert since it shipped.
**Zero revisions and zero proposals exist**, which is what that looks like from
the database. Nothing noticed, because a refused form looks exactly like a form
nobody used.

Found only because the dispatch form could not have worked either.

## 2. What was added

| | |
|---|---|
| Route | none new — the existing `cooperativespace` front controller, same token check, same context resolution |
| Action | `dispatch_create`, routed beside `proposal_*` on the existing `ts_revision_action` switch |
| List | `ts_view.dispatches` — reference, destination, declared date, state |
| Form | product (own offers only), TWIZA destination, quantity, hidden idempotency key |
| Read model | a `dispatches` section, null-safe like the revision and proposal sections |

## 3. Where each decision is enforced

**The capability is checked in the SERVICE**, not the controller, so a future
API, CLI or hook reaching the same write path cannot skip it. It is asked
*before the offer is even looked up*, so an unauthorised caller learns nothing
about the catalogue.

**The template hides the button without the capability as a courtesy.**
`declare()` re-asks on every submit — a hidden button is not a permission.

**Tenant scoping is in SQL**, via the repository filter, for both the dispatch
list and the form's offer list. Nothing global is fetched and narrowed in PHP,
so a `LIMIT` can never expose another tenant's page.

**Destinations reuse the sales-point capability filter** (`can_receive_stock`)
rather than a second query that could drift from what `declare()` validates.

**The idempotency key is minted once when the page renders** and carried in the
form. Generated at submit time it would be new on every retry, and a double
click would become two dispatches.

## 4. Refusals do not enumerate

`REFUSED_NOT_OWN_OFFER`, `REFUSED_OFFER_UNUSABLE` and `REFUSED_NO_TENANT` all
collapse to one message: *"That product cannot be dispatched from your
account."* Distinct messages would let a cooperative probe offer ids until one
answered differently.

The cases answered specifically — missing capability, bad quantity, unusable
destination — are all about the caller's own situation and reveal nothing about
anybody else.

## 5. Dispatch is not receipt, in the interface

The panel shows what the cooperative **declared**. It never adds those units to
the stock figure above it, never calls them available, and says so in words:

> *A declared dispatch is what you told TWIZA you sent. It becomes stock only
> once TWIZA has received and counted it.*

Success wording is *"Your dispatch has been declared. TWIZA will confirm what it
receives."* — never "received" or "available".

## 6. Verification

| | |
|---|---|
| Unit suite | **16 991 assertions, 0 failures** (+76) |
| Live verification | **25 assertions**, real service, real database, zero residue |
| Diagnostics | **4 new**; whole suite **785 checks, 0 errors** |
| Mutations | **11 run, 9 caught, 2 reported** |
| Fingerprints | shipments/items back to 0; audit +8, retained |
| Performance | list 0.432 ms, offers 0.319 ms, destinations 0.340 ms, `mayDeclare` 0.001 ms, whole portal view 1.445 ms |

### 6.1 The mutation that wrote to production

Running M1 (remove the capability check) against the **live** verifier made
`declare()` succeed, and it created a real shipment. A mutation harness restores
**files, not data**.

The row was removable — nothing in the append-only ledger referenced it,
verified before deleting — and was removed scoped to its own code. The verifier
now detects and removes such a leak itself and fails loudly when it happens, so
the same mutation can be re-run safely. It was, and it is caught.

This is the second time a live probe wrote something a rollback did not undo.
The generalisable rule: **a service that manages its own transaction cannot be
isolated by wrapping it, and a mutation suite that can write must clean up
inside itself.**

### 6.2 The two mutations reported rather than killed

- **M9b** — removing `if ($action !== 'dispatch_create') return;`. **Equivalent
  mutation:** there is exactly one `dispatch_*` action, so no input
  distinguishes the two versions. The guard is defence-in-depth for a second
  action that does not exist yet.
- **P17-D7's M12** remains an unreachable-by-data survivor for the same reason
  as before (zero receiving lines).

## 7. Smoke status

**Authenticated cooperative smoke: DEFERRED.** No session was forged. The route
was verified live to exist and to require authentication — it returns HTTP 200
and redirects to login. The owner checklist is in §8.

**TWIZA receiving smoke: DEFERRED**, per §34. A successful receipt writes an
append-only `RECEIPT_IN`; the structural consumability of a cooperative-created
shipment is proven instead — it is an ordinary `ts_stock_shipment` row in
`EXPECTED`, which `ShipmentStatus::acceptsReceiving()` already admits, with a
`ts_stock_shipment_item` the receiving session reads unchanged.

## 8. Owner checklist for the authenticated smoke test

URL: `https://twiza.pro/module/twizasolidarity/cooperativespace`
(signed in as a cooperative **owner** whose cooperative has been granted
`ts_stock_shipment:create`)

1. The page renders and shows **"Vos expéditions vers TWIZA"**.
2. The product list shows only your own products.
3. The destination list shows only TWIZA points that can receive stock.
4. There is **no cooperative selector** anywhere on the form.
5. A quantity field is present and refuses 0.
6. Submitting a valid dispatch succeeds and names the reference.
7. The dispatch appears in your own list.
8. Refreshing the page does **not** create a second one.
9. The state reads *expected* — not received, not available.
10. TWIZA physical stock does not increase.
11. No other cooperative's data is visible.
12. No customer name, phone, address or order appears.
13. Both FR and AR render correctly (AR right-to-left).

Without the capability granted, the form is hidden and a direct POST is refused
with *"Your cooperative is not enabled to declare dispatches."*

## 9. Residue

Shipments and items are back to **0**. Batches and movements are untouched at
the pilot **1:1**.

**Eight audit rows are retained** — seven from service probes and one from the
mutation leak. `ts_ssp_audit_event` is append-only; a trail that can be edited to
hide a probe can be edited to hide anything.

## 10. Owner decisions still open

Unchanged from P17-D7 §11 (A–J), plus one this phase surfaced:

**K.** Should an **operator** be able to declare a dispatch, or only an owner?
Implemented owner-only, conservatively; a one-line matrix change reverses it.

## 11. Related

- [P17D7_COOPERATIVE_DISPATCH.md](P17D7_COOPERATIVE_DISPATCH.md)
- [P17D6_SALES_POINT_AUTHORIZATION.md](P17D6_SALES_POINT_AUTHORIZATION.md)
- [SSP1_IDENTITY.md](SSP1_IDENTITY.md) · [SSP2_PRIVACY.md](SSP2_PRIVACY.md)
