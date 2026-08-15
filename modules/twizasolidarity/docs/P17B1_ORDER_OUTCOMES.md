# P17-B.1 — Order outcome mapping and attribution foundation

**What this phase built:** raw outcome facts, explicit attribution, and a
governed mapping between them.

**What it deliberately did not build:** a seller score, a penalty, a ranking, or
any allocation policy. P17-D does not begin here.

---

## 1. The store, measured before anything was written

The mapping is derived from production, not from memory.

| | |
|---|---|
| Orders | **602** |
| Order history events | **2549** |
| Order states defined | **31** |
| Order states actually used | **23** |
| Entry point | **state 13 "0-Nouvelle commande"** — all 602 orders, without exception |
| `current_state` vs last history event | **602 agree, 0 disagree** |
| Events per order | min 1 · median 3 · max 12 |
| Orders revisiting a state | **16** |
| Payment | **599 Quick Order (COD) + 3 cash on delivery** |
| Orders holding money | **248** |
| Credit slips · returns · tracking numbers | **0 · 0 · 0** |

The workflow is a Moroccan cash-on-delivery call centre, and its state names
carry a stage prefix: `0-` intake, `1 ` telephone confirmation, `2 `
preparation and collection, `3 ` delivery.

### The flags are decorative, and that had to be discovered

State **2 "1 Confirmée"** carries `paid = 1`. This shop is 99.5%
cash-on-delivery and only 248 of 602 orders hold any money, so a telephone
confirmation demonstrably collects nothing. State **30 "Payée"** carries
`paid = 0` while being named "paid", and is used for 58 orders while 248 hold
money.

A mapping that trusted the PrestaShop flags would therefore call a confirmation
a payment. **The flags are rejected as evidence.** Only two things were
admitted: the state's name, and its observed position in the real transition
graph. Where name and flag disagree, the entry is `review_required`.

---

## 2. The three axes

An order status says **what happened**. It never says **who caused it**. They
are recorded separately so that an outcome can exist before, or without ever,
being attributed.

- **`OutcomeFact`** — 13 values. `ORDER_PLACED`, `CUSTOMER_CONTACT_ATTEMPTED`,
  `CUSTOMER_CONFIRMED`, `PREPARATION_STARTED`, `GOODS_COLLECTED`, `DISPATCHED`,
  `DELIVERED`, `PAYMENT_COLLECTED`, `ORDER_CLOSED`, `CANCELLED`, `RETURNED`,
  `REFUNDED`, `NOT_OBSERVABLE`.

- **`AttributionParty`** — `CUSTOMER`, `SELLER`, `PLATFORM`, `CARRIER`,
  `NOT_APPLICABLE`, `UNDETERMINED`. The last two are both silences and mean
  different things: *nothing to attribute* versus *cannot tell*.

- **`OutcomeProvenance`** — `ORDER_STATE_MAPPING` (inferred),
  `TWIZA_OPERATIONAL_RECORD` (observed), `MANUAL_DECISION`, `IMPORTED`.

`DELIVERED` is **not terminal**. 60 of this store's 145 delivery events are
followed by payment collection and closure; treating delivery as an ending
would discard the entire cash-on-delivery tail.

---

## 3. The governed mapping

`OrderStateOutcomeMap`, version **`p17b1-outcome-map-1.0.0`**, covers all 31
states by id — never by name, because states 25, 26 and 27 share an identical
name and 29 duplicates 31's.

| Confidence | States | Meaning |
|---|---|---|
| **SAFE** | **17** | name, flags and observed position agree |
| **REVIEW_REQUIRED** | **8** | certainly an outcome; the party is not stated |
| **UNKNOWN** | **6** | deleted or never-used duplicates |

### Read through the mapping, all 602 orders

| Outcome | Events |
|---|---|
| order_placed | 602 |
| preparation_started | 448 |
| customer_contact_attempted | 304 |
| customer_confirmed | 256 |
| cancelled | 243 |
| goods_collected | 225 |
| dispatched | 209 |
| delivered | 145 |
| order_closed | 59 |
| payment_collected | 58 |

`returned`, `refunded` and `not_observable` were never produced — the six
UNKNOWN states are all unused, so nothing real falls through.

### The number that matters

| | |
|---|---|
| Events reading SAFE | **2296 (90.1%)** |
| Events reading REVIEW_REQUIRED | **253 (9.9%)** |
| **Orders fully settled** | **354 (58.8%)** |
| **Orders touching an unsettled state** | **248 (41.2%)** |

Event-level confidence looks comfortable. Order-level confidence does not.
**41.2% of this store hangs on eight decisions nobody has taken**, and that is
the figure this phase exists to surface rather than average away.

---

## 4. Attribution, and why no seller can carry one

Exactly two tables in the schema can connect an order to a seller:

- **`ts_order_fulfillment`** → `id_ts_sales_point`. A sales point is **not** a
  seller: `ts_sales_point` has no owner column at all, and the only one in
  production is a platform warehouse (`PILOT-SP-001`).
- **`ts_settlement_line`** → `id_ts_cooperative_snapshot`. The only column in
  the schema that could name a seller for an order — and **the table it points
  at does not exist in this database.** The reference is dangling.

Both tables hold **0 rows**. Across 602 orders there are **zero** order→seller
links of any kind.

`AttributionPolicy::mayAttributeToSeller()` therefore requires three conditions,
checked separately and none implied by another:

1. a seller is identified;
2. that seller was genuinely involved;
3. the outcome is at or after **collection** — nothing before it is in a
   seller's hands.

The mapping additionally **never proposes `seller` at any confidence**, so a
status alone cannot reach the guard at all. `SellerInvolvementRepository`
returns the **basis** of its answer, never a bare `false`, distinguishing
*no record*, *fulfilment without seller identity* and *seller identity
unresolvable*.

---

## 5. The log

`ts_order_outcome`, schema **25**, module **1.15.0**. Created **empty**;
nothing is backfilled.

**Append-only.** The repository has no update and no delete — not by convention,
but by the absence of any method that emits either statement — and a source
diagnostic enforces this across the module. A correction is an append that
contradicts; both readings survive.

**Idempotency** is a fingerprint over every meaning-bearing field, enforced by a
unique index rather than an application check two observers could both pass.
Two fields earn their place explicitly:

- the **history event**, because 16 orders visit the same state twice and
  keying on (order, state) would swallow the second visit;
- the **mapping version**, because when the owner settles the ambiguous states
  each affected order must yield a *new* fingerprint, appending the new reading
  beside the old one instead of erasing it.

Verified live on order **#443** (12 events, revisiting states 3 and 18): 12 rows
written, then re-observed three times for **0 written / 12 skipped** each time.
`orders`, `order_history` and `order_state` were **byte-identical** before and
after, and the fixture rows were removed.

---

## 6. Why the migration backfills nothing

Sweeping 602 orders through the mapping would stamp
`p17b1-outcome-map-1.0.0` onto all of them — including the 248 that hang on
decisions not yet taken. The version that gets stamped is the version later
analysis trusts. Observation is a decision with a date; a migration is not the
place to take it.

---

## 7. Diagnostics

**13 new checks**, 684 total, **0 errors**, 3 pre-existing warnings.

Four are worth naming:

- `outcome_seller_without_involvement` asks the §14 guarantee of the **data**
  rather than of the code. Three layers enforce it; a check that restated the
  code would pass in exactly the case where all three had been weakened.
- `outcome_log_is_mutated` is a **source** check, because append-only is a
  property of a method list and dies the day somebody adds a helpful
  `markSuperseded()`. Needles are assembled from parts and the file exempts
  itself by name (ADR-165). It reads 295 files and finds the log's table name
  in exactly 2 — the repository and itself.
- `outcome_ungoverned_state` catches a state created after the map was written.
- `outcome_state_name_drift` compares against the **French** catalogue
  explicitly; this store's default language is Arabic, and comparing French
  entries to Arabic names would report all 31 states as drifted every time.

---

## 8. The mutation harness, rebuilt first

GEO-DATA-1C left two mutations applied in production code because the restore
reported success without verifying. Before any new code was written, the harness
was rebuilt and **tested against its own failure modes** — 9 cases, all passing:

| | |
|---|---|
| H1 | an **untracked** target is refused — `git diff --quiet` is *silent* for untracked files, so the old harness passed both the pre-check and the post-restore check while `git checkout` failed |
| H2 | an already-dirty target is refused |
| H3 | a missing anchor is refused |
| H4 | a **no-op replacement** is refused — it would report SURVIVED for nothing and read as a coverage gap that does not exist |
| H5 | a multi-site mutation is refused when one site was expected (the GEO-DATA-1C two-call-site trap) |
| H6 | **SIGTERM mid-test still restores** — the old harness died before its restore |
| H7 | a real mutation reports CAUGHT and leaves the tree clean |
| H8 | a **parse error is not dressed up as CAUGHT** — a mutation caught by PHP is a coverage gap wearing a badge |
| H9 | the target is byte-identical after all eight cases |

Restore is from **HEAD** (not the index), verified by **sha256** against the
pre-mutation bytes and by the module tree matching its baseline. Any mismatch
is a loud non-zero failure.

---

## 9. Mutation results

**17 mutations. 15 caught on the first pass. Both survivors were real defects.**

- **#11** — `MappingConfidence::isSettled()` flipped to `!== UNKNOWN`, letting
  `review_required` pass as usable. It survived because the method had **no
  caller and no test**. It was **removed** rather than given a test:
  `mayNameAParty()` already states that identity where it is load-bearing, and a
  second uncalled copy of a rule is how the two drift apart.
- **#15** — the separator removed from the fingerprint, so adjacent fields run
  together. It survived because the collision assertion **never tested a
  collision**: the pair was (order 12, event 3) against (order 1, event 223),
  which differ either way. The pair that actually collides is (12, 3) against
  (1, 23) — both render `order123` without a separator.

After the fixes: **16 of 16 applicable mutations caught**, #11's target no
longer existing.

---

## 10. Tests

**20 new tests, 502 assertions. 14291 total, 0 failing.**

Each of the three seller conditions is removed in turn and required to fail
**on its own** — a guarantee whose conditions are redundant survives a single
mutation. The naming rule is verified in **both** layers that enforce it.

Four existing assertions pinned a superseded invariant and were **restated, not
weakened**: the tab count moved 12 → 13. Test 530 keeps its original claim —
P15 still adds no tab; the thirteenth belongs to P17-B.1.

**One assertion was not restated.** The rule that a controller holds no SQL
caught the new controller querying `order_state_lang` directly. The test was
right and the **controller was fixed**: the names now come from the repository.

---

## 11. What did not change

`orders` `71cb03556e05` · `order_history` `5f9f0da1ee47` · `order_state`
`2df7bd95ebf0` · `address` `7685ef08ae0b` — all **identical** before and after.

Geography untouched (12 regions · 79 provinces · 1803 cities). Stock untouched.
Allocation observation still `observe`, 0 opportunities, 0 candidates. No order
created, no order rewritten, no reservation, fulfilment, settlement, return or
shipment. `_PS_MODE_DEV_` **false** throughout. Zero test residue.

---

## 12. What the owner must decide

Eight states, covering **248 orders (41.2%)**, name an outcome and no party.
Until they are settled every outcome derived from them is stored as
`undetermined` — never guessed, and never counted against a seller.

| State | Name | Orders | The question |
|---|---|---|---|
| **17** | 1 Annulée - Raison Valable | **98** | "Valid reason" for whom? The largest terminal bucket in the store. |
| **22** | 3 Annulée – Raison valable | 44 | The same words, at the delivery stage. |
| **16** | 1 Annulée – Doublon | 28 | Did the customer submit twice, or did an operator capture twice? |
| **23** | 3 Annulée – Raison non valable | 12 | Judged invalid by whom, against whom? |
| **8** | 1 Annulé - Numéro non valide | 11 | Did the customer give a wrong number, or did an operator mistype it? |
| **30** | Payée | 58 | Named "paid", flagged `paid=0`, used for 58 orders while 248 hold money. |
| **6** | Annulé | 2 | PrestaShop's generic cancellation; carries no reason at all. |
| **7** | Remboursé | 0 | Never used; no credit slip corroborates the name. |

Settling them produces a new mapping version, and every affected order gains a
second reading **beside** its first.
