# P17-E2 — Candidate materialisation & production fact loading

**Status: COMPLETE.** Read-only. No production row changed, no schema, no
version bump, no mode change.

The bridge from real marketplace data to the governed Solidarity V1 input.
It materialises the candidate universe and loads the facts. **It decides
nothing** — selection is P17-E3's.

---

## 1. What was reused rather than built

The phase found more existing architecture than expected, and two existing
guards rejected the first draft.

| Need | Existing authority | Verdict |
|---|---|---|
| Offer-grain candidate discovery | `AllocationOpportunityObserver::discoverCandidates()` | **reused** — only the READ half |
| Hard eligibility rule | `OfferSupplyEligibility::decide()` | **reused** — one definition in the module |
| Seller facts | `SellerFactService::factsForCooperatives()` | **reused** — returns `MeasuredValue` already |
| Sellable quantity | `CooperativeInventoryRepository::sellableByPoint()` | **reused** (P17-D8.1) |
| Opportunity identity | `ts_allocation_opportunity` | **reused** — no competing identity minted |

**Only the READ half of the observer is called.** `record()` is never reached,
and that matters more than it sounds: exposure is derived by counting
`ts_allocation_candidate` rows, so a materialiser that wrote rows would inflate
the very denominator it is about to read. Observing must not change what is
observed.

---

## 2. Candidate definition

> A cooperative that may be considered for one specific observed opportunity,
> supported by a real eligible offer and governed production facts.

**The fairness identity is the cooperative** — never the offer, batch, sales
point, shipment or employee. One opportunity yields zero, one or many
candidate cooperatives; one cooperative yields exactly one candidate however
many eligible offers it holds.

Offers are collapsed **before any comparison**. The offer list is kept as
evidence — "which offer made this cooperative eligible" is a question an audit
will ask — and its **count is never a comparison input**. A test asserts no
policy stage reads `supportingOfferCount()`.

---

## 3. Hard eligibility, and its reason codes

| Rule | Reason code | Semantics |
|---|---|---|
| canonical offer/cooperative/product rule | `ELIGIBILITY.OFFER_RULE` | verdict carried through verbatim |
| sellable covers demand | `ELIGIBILITY.INSUFFICIENT_SELLABLE` | measured shortfall |
| sellable establishable | `ELIGIBILITY.SELLABLE_UNKNOWN` | **fails CLOSED** |
| a matching offer exists | `ELIGIBILITY.NO_MATCHING_OFFER` | set-level |
| passed | `ELIGIBILITY.PASSED` | |

**Unknown stock fails closed.** Everywhere else in this module an unknown
abstains harmlessly. Here it cannot: the customer is the one who would discover
that nobody had the goods.

**An excluded candidate is still *considered*** and its facts are still loaded,
so an exclusion stays explainable instead of becoming an absence.

No soft feature was promoted to hard eligibility. Locality, lead time, capacity
margin, rating, performance, settled turnover and tax configuration are all
absent from eligibility — the first two by owner decision (E4, E5), the rest
because P17-E0 refused them or ADR-275 placed them outside scope.

---

## 4. One deliberate divergence

The observer's own `sellableStockFor()` sums stock movements on open batches
and floors at zero. It **predates P17-D8.1 and does not subtract held
reservations**.

E2 uses `sellableByPoint()` instead. Using the older figure would let a
cooperative pass an eligibility test on units already promised to another
customer. The observer's historical records are left exactly as written.

It takes the **best single offer, never the sum across sales points.** Summing
would silently answer owner decision **D-D** (may one cooperative's stock be
split across several sales points?), which is open and not this phase's to
decide. With one sales point the two are identical.

---

## 5. Exposure denominator (load-bearing)

`expected_shortfall` divides by exposure, so the denominator is stated
explicitly:

> **`eligible_opportunities`** — from `SellerFactService`, counting
> `ts_allocation_candidate` rows where `is_eligible = 1`.

It counts occasions the platform **materialised this cooperative as an eligible
candidate** — not orders in the shop. A cooperative must not carry a deficit
for opportunities it was never eligible for, which is the survivorship bias the
brief warns about.

Owner decision **E7** is honoured: lifetime cumulative, `FactWindow::LIFETIME`.
No rolling window exists.

---

## 6. Missing-data semantics

Facts are `MeasuredValue`, and `no_observations` is **carried through
unchanged, never flattened to a measured zero**. Whether an absence means zero
or unknown is P17-E0's catalogue decision, applied by the policy.

**The snapshot is stricter than `MeasuredValue`.** `MeasuredValue::value()`
returns the raw value — `null` when unobserved — which is correct where it is
used for display and dangerous here, because `null` in PHP arithmetic is zero.
`CandidateSnapshot::factValue()` **throws** for an unmeasured fact. A caller
wanting a default must ask `isMeasured()` and decide deliberately.

---

## 7. Architecture: why the snapshot is namespace-neutral

The policy consumes `Simulation\V1` types. **Production code may not name that
namespace** — the P17-C firewall forbids it, because `SimulationGuard` refuses
to run outside the CLI and a request-path class importing it would throw.

So E2 produces a governed, namespace-neutral snapshot in `Domain\Allocation`,
and **P17-E3 adapts it**. That respects the firewall and keeps E2 and E3
distinct (ADR-278).

```
ts_allocation_opportunity
        ↓  CandidateMaterialiser (read-only)
   offer rows → collapse to cooperative → hard eligibility → facts
        ↓
   OpportunityInput { CandidateSnapshot[] }   ← immutable, no DB inside
        ↓  [P17-E3]
   SolidarityAllocationPolicyV1 (pure)
```

---

## 8. Measurements

**Natural production — all 7 opportunities materialise; all yield ZERO
candidates**, because the ordered products (1242, 1255, 1258, 1267, 2137, 2201,
1240) are not the offered product (1253). Opportunity 8 additionally carries
`ABSTAIN.CUSTOMER_LOCALITY_UNKNOWN`.

The **1-candidate** case is exercised against real production facts via product
1253: qty 1 and 3 → eligible; qty 4 → excluded `INSUFFICIENT_SELLABLE` against
the governed sellable figure of 3.

**Performance** (batched after an N+1 was measured and fixed):

| candidates | synthetic |
|---|---|
| 0 | 0.007 ms |
| 1 | 4.5 ms |
| 10 | 27 ms |
| 100 | 227 ms |
| 1000 | 2 386 ms |

Natural: 0.94 ms (0 candidates) · 6.8 ms (1 candidate). Linear at ~2.4 ms per
candidate. Adequate for an offline shadow pass; **not characterised for a
request path**, which E2 output is not for.

---

## 9. Known limitations

1. **N candidates is proven synthetically only.** One cooperative exists; the
   N case cannot be reached through production data until ONBOARD-1 (ADR-277).
   Every synthetic result is labelled `SOURCE.SYNTHETIC_TEST`.
2. **Consistency is bounded sequential reads, not a transaction.** Offers,
   stock and facts are read in sequence. No lock is taken and none is
   appropriate for a read-only pass. A concurrent offer change could produce a
   snapshot mixing two moments; the mitigation is that E2 output is advisory
   and E3 re-materialises before acting.
3. **Linear cost per candidate**, above.
4. **Locality facts are loaded, not compared.** Region, province and city are
   carried; the ladder comparison is the policy's.
