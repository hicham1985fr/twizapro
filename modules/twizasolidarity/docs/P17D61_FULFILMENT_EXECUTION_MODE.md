# P17-D6.1 — Fulfilment execution mode: placement and historical semantics

**Status:** complete · **Contract:** `p17d61-fulfilment-execution-mode-1.0.0`
**Schema:** 31 · **Module:** 1.21.0

---

## 1. The naming problem came first

Tracing found **three "modes" already in the codebase**, none of them this one:

| Existing concept | Values | Question it answers |
|---|---|---|
| `SupplyMode` | consignment / purchased / made_to_order | on what **terms** does TWIZA hold the goods |
| `FulfillmentMode` | store_pickup / home_delivery / immediate_in_store | **how** does the customer receive them |
| `SalesChannel` | online_web / kiosk / assisted_kiosk / pos_counter / phone_order | **where** did the sale originate |
| **`FulfilmentExecutionMode`** *(new)* | twiza_stock / direct_cooperative | **who** is expected to carry it out |

The name "fulfilment mode" was **already taken** by the delivery method. A second
class under that name would have made every screen and every conversation
ambiguous. `FulfilmentExecutionMode` sits beside `FulfilmentExecution` (P17-D4,
the *evidence* layer) so expectation and proof are neighbours rather than the
same field.

## 2. The inference that had to be refused explicitly

`made_to_order → direct_cooperative` is the plausible mistake: both sentences
have a cooperative doing something after an order exists. They are still
different questions — **a cooperative can make goods to order and ship them to a
TWIZA warehouse for TWIZA to hand over.**

Supply terms say who owns the goods while they wait. This says who stands at the
counter. `mayInferFromSupplyMode()` returns false for every supply mode, and
every combination of the two is asserted coherent.

## 3. Storage decision — options compared

| | Option | Verdict |
|---|---|---|
| A | mode only on offer | rejected — an offer edit would restate what past assignments meant |
| B | mode on revision, materialised on approval | necessary but insufficient alone — no historical record |
| C | offer + immutable assignment snapshot | necessary but insufficient alone — ungoverned edits |
| D | assignment only | rejected — no current commercial truth to display or review |
| **B+C** | **revision → offer → assignment snapshot** | **chosen** |

The decision was **not** taken from the hypothesis in the brief. It was taken
from a precedent already in the schema: `default_supply_mode` lives in exactly
those three places, travels the revision workflow, is validated, promoted
atomically and snapshotted onto the assignment. The execution mode is the same
kind of fact — a reviewed commercial term that must not change what a past
assignment meant — so it follows the same path rather than a new one.

```
ts_cooperative_product_offer.fulfilment_execution_mode           current truth
ts_cooperative_product_offer_revision.fulfilment_execution_mode  proposed, reviewed
ts_order_line_assignment.fulfilment_execution_mode_snapshot      frozen at acceptance
```

## 4. Atomicity — inherited, not rebuilt

`OrderLineAssignmentService` reads the offer **once**, the policy judges that
array, and the same array is handed to `write()`. There is no second offer query
between the decision and the record, so the snapshot cannot drift from the terms
the assignment was actually made under. The new field travels in that array.

Promotion happens inside the **one** field array of the existing approval update,
so an approval can never land half-applied — the offer cannot end up carrying
yesterday's execution mode with today's price.

## 5. The fingerprint — the part that was nearly missed

The field is in `OfferTermsFingerprint::fields()`, and `VERSION` moved to
**V2**.

Outside the fingerprint, two concurrent revisions could each change the mode
while the stale-base conflict guard reported agreement. It is also in
`nullableFields()`, so *undeclared* canonicalises to the null marker rather than
to an empty string — "never declared" and "declared as nothing" must not hash
alike.

The existing suite caught this: adding the field to `termColumns()` without
adding it to the fingerprint broke an assertion that derives the expected term
list from the fingerprint itself.

## 6. Legacy and default policy

**NULL means UNDECLARED, and there is no SQL DEFAULT.**

A `DEFAULT 'twiza_stock'` would let the schema enrol every future offer in an
operational model nobody chose. The current workflow happening to use TWIZA
stock is an observation about today, not a decision about any particular offer.

**Nothing was backfilled.** One offer, zero revisions, zero assignments. Writing
`twiza_stock` into that offer would be a guess indistinguishable from a
declaration the cooperative had agreed to. Verified live: 0 offers and 0
assignments carry a mode.

The production offer *could* be classified with reasonable evidence — its stock
sits in a TWIZA warehouse under a consignment supply mode — but that is one
measured case, and §26 forbids turning it into a global default. **Reported here
for the owner to decide, not applied.**

## 7. What the mode is not

- **Not inventory** (§16). A `direct_cooperative` offer may hold TWIZA stock for
  another purpose; a `twiza_stock` offer may be temporarily empty. Neither
  changes the declaration.
- **Not evidence** (§17). `provesExecution()` is false. P17-D4 still answers that
  no cooperative has ever executed anything, and no cooperative executor appeared
  because `DIRECT_COOPERATIVE` became sayable.
- **Not a channel** (§18). An online sale can be executed either way.
- **Not provenance** (§19). `twiza_stock` does not mean TWIZA owns the goods —
  P17-D5's *supply provenance* is untouched.
- **Not an eligibility rule** (§15). `affectsEligibility()` is false. Declared,
  governed, snapshotted, and consumed by no decision. Inventing an eligibility
  condition to make the field feel useful is how a governed fact becomes an
  accidental allocator.

## 8. Change semantics

An offer may change its mode freely; existing assignments keep their snapshots;
future assignments take the new value. **No restriction on active assignments was
invented** (§21) — the minimum invariant is that history keeps its own record,
and the snapshot is that enforcement.

A snapshot differing from the current offer is therefore **not a fault**, and
`snapshotDivergenceIsFault()` returns false so a diagnostic cannot be written
that reports every legitimate commercial change as an error.

## 9. Verification

| | |
|---|---|
| Unit suite | **16 820 assertions, 0 failures** (+141) |
| Live verification | **44 assertions**, production offer read and rolled back, **zero residue** |
| Diagnostics | **7 new**, all zero; whole suite **775 checks, 0 errors** |
| Mutations | **10 run, 10 caught** |
| Fingerprints | one new schema version; no order, stock or offer row changed |

## 10. Repaired in passing

`OfferRepository::save()` had ended up with **two competing definitions of the
same array key**, and neither did what its comment claimed. PHP silently kept the
last. Now there is one conditional write: **absent and cleared are different
instructions**, so an admin form that has never heard of the field no longer
blanks a declared mode on every unrelated save.

## 11. Limitations

1. **No assignment snapshot has been observed in production** — zero assignments
   exist. The capture path is proven by source and by unit test, not in motion.
2. **No BO field** was added: with every offer undeclared and no cooperative
   portal change in scope, there is nothing to edit yet. The pipeline accepts the
   field from the moment a form sends it.
3. **The production offer's classification is unresolved** (§6 above) — reported,
   not decided.
4. **Direct cooperative fulfilment remains unexecutable.** The mode is now
   declarable; P17-D4 proved nothing can satisfy it.

## 12. Related

- [P17D6_SALES_POINT_AUTHORIZATION.md](P17D6_SALES_POINT_AUTHORIZATION.md)
- [P17D5_INVENTORY_GOVERNANCE.md](P17D5_INVENTORY_GOVERNANCE.md) — ADR-260, the inference ban
- [P17D4_FULFILMENT_EXECUTION.md](P17D4_FULFILMENT_EXECUTION.md) — the evidence layer
