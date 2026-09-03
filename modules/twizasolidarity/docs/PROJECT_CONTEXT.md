# TWIZA Solidarity — Project Context

> Status: **P0 baseline**, written 2026-07-31. No code implemented, no store data touched.

---

## 1. Business vision

TWIZA becomes a **single solidarity marketplace** for Moroccan cooperatives that operates across
three channels at once — online store, regional sales points, and in-store kiosk screens — while
remaining, from the customer's point of view, **one shop with one catalogue and one price**.

The commercial promise is not "a marketplace of sellers". It is:

> *One trusted brand (TWIZA) sells authentic cooperative products; the cooperatives behind each
> product are visible and fairly paid, but they are never a checkout counter the customer has to
> deal with.*

The technical consequence of that promise drives every decision below: the **selling entity is
TWIZA**, the cooperative is a **supply and attribution entity**, not a vendor storefront.

## 2. Parties

| Party | Role | Sees what |
| --- | --- | --- |
| **Customer** | Buys from TWIZA, online or physically at a sales point | Unified catalogue, one price, one order |
| **Cooperative** | Produces goods; supplies them on consignment, by purchase, or made-to-order | Its own batches, its sales, its settlement statements |
| **Sales point** | Regional physical location holding stock and serving walk-in customers | Local stock, local orders, pickup/handover queue |
| **Kiosk** | A screen inside a sales point used by the customer or the clerk to build an order | Catalogue with local availability, order creation |
| **TWIZA back office** | Central operations: receiving, quality, allocation, replenishment, settlements | Everything |

## 3. Customer experience

**Online.** Unchanged from today: product page → quick-order form (name, phone, address,
quantity) → a real PrestaShop order. What changes is *behind* the confirmation: TWIZA decides
which sales point and which cooperative batch will fulfil the line, and communicates a delivery
promise (immediate / deferred).

**In a sales point.** The customer browses physically or on the kiosk. Products present in that
sales point's stock are handed over immediately. Products not present locally are ordered with a
deferred delivery promise. Both cases produce **one real PrestaShop order** through the same
quick-order path — never an ad-hoc receipt.

**Mixed cart.** A single order may contain immediate lines and deferred lines. The order is not
split; only the internal fulfilment records are.

## 4. Role of the sales point

A sales point is:

- a **geographic entity** (city / province / region) — unlike a product, which is not geographic;
- a **stock holder** — it holds batches belonging to cooperatives (consignment) or to TWIZA (purchased);
- a **fulfilment node** — the place where a line is picked, handed over, or from which it is shipped;
- optionally, a **collection point** for orders fulfilled from elsewhere.

A sales point is *not* a separate shop with its own prices, its own catalogue or its own customer
base. Price is national.

## 5. Role of the kiosk

The kiosk is a **thin client of the existing order path**. It:

- is bound to exactly one sales point (the device declares its identity, the server decides its scope);
- shows the national catalogue annotated with *local* availability;
- lets a customer or a clerk assemble an order and hand off to the quick-order flow;
- never becomes an offline point-of-sale with its own database in V1.

Note: `quickorder` already ships a kiosk **display screen** (`modules/quickorder/kiosk/`) — a
read-only "new orders" wall for the confirmation team, authenticated by a static token. That is a
*different* device role from the customer-facing ordering kiosk described here. The naming
collision must be resolved explicitly (see `DECISIONS.md`, ADR-013).

## 6. Role of the quick-order module

`quickorder` v1.4.1 is and remains the **only** writer of PrestaShop orders in this architecture.
It owns:

- customer identity resolution (phone → customer),
- address creation/update,
- carrier selection,
- payment designation (COD),
- `validateOrder()` — the actual PrestaShop `Order` creation.

`twizasolidarity` must **not** duplicate any of that. It provides decisions *before* the order and
records consequences *after* it.

## 7. Invariant principles

1. The customer buys from TWIZA, never from a per-seller storefront.
2. A product has **one national selling price**.
3. **Acquisition cost varies** by cooperative and by supply batch.
4. A product is **not** geographically bound.
5. A cooperative **is** bound to a city / province / region.
6. A sales point is bound to a precise location.
7. Stock is tracked by (sales point × cooperative × product+combination × batch × ownership × acquisition price).
8. Ownership models: `consignment`, `purchased`, `made_to_order`.
9. Every order — web, kiosk, in-store — is a **real PrestaShop order**.
10. `quickorder` owns order creation; `twizasolidarity` owns supply, stock and settlement.
11. No PrestaShop core modification. No overrides. Hooks, services, controllers and own tables only.
12. Install and uninstall are safe; business data is never destroyed except through an explicit
    administrative action.
13. **Every user-facing string ships translated in French and Arabic, in the same phase that
    introduces it.** A phase is not done while a screen it added still speaks English.

## 7.1 Translation is part of the work, not a follow-up

**The rule.** A new `{l s='…' d='Modules.Twizasolidarity.X'}` or `->trans(…)` is not finished
until the matching `<trans-unit>` exists in **both** catalogues:

```
translations/fr-FR/ModulesTwizasolidarity{Admin,Shop}.fr-FR.xlf
translations/ar-SA/ModulesTwizasolidarity{Admin,Shop}.ar-SA.xlf
```

**Why this is a principle and not a preference.** The shop's default language is **Arabic**, and
its operators read Arabic and French — not English. A screen that renders English is not
"untranslated", it is **unusable by the people it was built for**. The 2026-08-14 audit found
**121 Back Office strings** that had shipped across several accepted phases and were displaying in
English in both languages: the whole *Cooperative accounts* screen, both proposal panels on the
offers screen, and the availability preview. Every one of those phases had passed its own tests.

**What is required, per string**

| | |
| --- | --- |
| `id` | exactly `sha1(source)` — the loader matches on it, and a hand-written id silently never resolves |
| Domain | `…Admin` for Back Office, `…Shop` for the front office. `controllers/front/` uses **Shop** |
| Both files | fr-FR **and** ar-SA. A unit in one and not the other is a defect the parity check catches |
| Placeholders | `%code%`, `%n%`, `%customer%` … reproduced **exactly** in both targets |
| Arabic | actually in Arabic script. English left in a `<target>` is worse than a missing unit, because it looks translated |

**What does not need translating.** A French target identical to its English source is often
correct — *Note*, *Province*, *Latitude*, *Migration*, *Inspection*, *Publication*. `ICE` stays
`ICE` in Arabic: it is what a Moroccan reads on a company record.

**Verify before closing a phase.** Extract every `{l …}` and `->trans(…)` from `.tpl` and `.php`,
resolve each to `sha1(source)`, and assert it exists in both catalogues. Do not trust a regex that
stops at the first quote — `{l s='…' sprintf=[…] d='…'}` and `{l s='…' js=1 d='…'}` are real, and a
naive pattern reports false gaps and hides true ones.

**PrestaShop caches compiled catalogues** in `var/cache/prod/translations/` and, in production
mode, **does not re-check freshness**. After editing a `.xlf`, remove `catalogue.*.php` and
`catalogue.*.php.meta` from that directory — and nothing else in `var/cache`.

**A translator resolves only the CONTEXT language.** Asking `trans(..., 'fr-FR')` while the context
language is Arabic returns the English source and looks exactly like a broken catalogue. Set
`Context::getContext()->language` before verifying.

## 8. V1 boundaries (in scope)

- Cooperative management + geography (city / province / region).
- Sales points and storage locations.
- Cooperative product offers with per-cooperative acquisition price.
- Batch stock per cooperative and per sales point; consignment and purchased ownership.
- Receiving with a basic quality inspection.
- Stock movement ledger (append-only).
- Immediate vs deferred availability.
- Stock reservation.
- Quick-order integration through a documented contract.
- One PrestaShop order, multiple internal fulfilments.
- Basic replenishment requests.
- Basic cooperative settlements.
- Kiosk bound to a sales point; mixed immediate/deferred cart.
- Payment at the counter or via the existing COD path.
- French and Arabic (the two active languages; English exists but is inactive).

## 9. Out of scope for V1

Standalone mobile app · demand-forecasting AI · complex transport routing · multi-stage payment ·
deposits/arrhes · classic multi-vendor marketplace · live chat with cooperatives · advanced
multi-currency · PrestaShop 9 · fully offline kiosk · automatic inter-point transfers · GPS
tracking · full general accounting · advanced product customisation · a final fairness algorithm
before real data exists.

---

## The product model (P19.5, ADR-202)

**TWIZA V1 is a centrally managed marketplace.** Cooperatives are business
entities operated by authorized TWIZA employees. They have no self-service
account and no Back Office access.

This is what the system already implemented — `ActorType` admits no
cooperative, 24 of 56 owned tables attribute every act to a PrestaShop
employee, and the settlement statement has no cooperative acceptance column.
P19.5 named it rather than changed it.

A cooperative portal is **deferred, not refused**. It would require its own
governance phase: ADR-190, ADR-192, ADR-193, ADR-201 and ADR-155 superseded,
`ActorType` widened across 24 tables, and settlement moved from unilateral
approval to bilateral agreement.

**Phase numbering:** use `PRODUCT-Px` and `EXEC-Px` — see
`P19_5_ROADMAP_NAMESPACE.md`.

---

## The product model, extended (SSP-0, ADR-203)

ADR-202 stands. TWIZA remains the marketplace authority — it owns the canonical
catalogue, the retail price, the tax configuration and the publication path, and
every approval remains an employee decision.

What SSP-0 adds is a **bounded** self-service surface for approved
cooperatives: proposing candidate products, and managing their own supply
offers. Nothing else. No Back Office access, no `Employee` accounts, no stock
writes, no publication, no settlement participation.

**A correction to the cost recorded above.** The note that reversing the V1
limit would require "`ActorType` widened across 24 tables" was measured in
SSP-0 and is higher than the evidence supports: `ActorType` appears in **three**
tables — `ts_stock_movement`, `ts_stock_reservation`, `ts_order_fulfillment` —
all of them ledger tables whose actor semantics must stay as they are. The
remaining 29 human-identity columns across 20 tables record who *approved*,
which is still an employee. Under ADR-204 the self-service context writes none
of them, so **`ActorType` is not widened at all**. The sentence above is left
as written because history is not rewritten; this paragraph is the correction.

**Phase numbering:** `PRODUCT-Px`, `EXEC-Px` and now `SSP-x`. See
`P19_5_ROADMAP_NAMESPACE.md` and `SSP_BOUNDARIES.md`.

---

## Where the module actually stands — measured 2026-08-23

**Nineteen phases, 202 documents, 277 ADRs, module 1.21.0 / schema 31.** The
architecture is close to complete: stock, reservations, receiving, dispatch,
settlements, returns, geography, the cooperative portal, eligibility,
allocation — all built and tested.

**The operational measurement says something else:**

| | |
|---|---|
| cooperatives | **1** |
| offers | **1** |
| order-line assignments | **0** |
| allocation opportunities / candidates | 7 / **0** |
| dispatches · receptions · fulfilments | 0 · 0 · 0 |
| settlements · outcomes · shadow runs | 0 · 0 · 0 |
| mode | `observe` — everything watches, nothing decides |

**The module is built and has not started.** What remains is far less
engineering than 202 documents suggest.

### The constraint above every phase

All seven observed opportunities carry **zero candidates**, and not because of a
defect: the ordered products were 1242, 1255, 1258, 1267 and 2137 while the only
offer covers 1253. **With one cooperative there is no allocation problem** — any
policy, however carefully reasoned, selects the only candidate.

P17-E1 measured the consequence directly: on a uniform world the V1 policy is
metric-for-metric identical to round robin. Its machinery earns its place only
once cooperatives differ in exposure or history.

**Onboarding a second cooperative with an offer on a product people actually
order would produce more evidence than six more engineering phases.**

### What is blocked on a decision rather than on code

- **P17-E1 / E1–E8** — V1 policy parameters, each returned with a quantified
  recommendation. Two need a real decision rather than assent: the bootstrap
  behaviour of the deficit formula, and whether V1's complexity is warranted at
  today's scale.
- **The twelve-region adjacency** (GEO-2A) is unsourced by design and inert
  until verified.
- **`PILOT-001` now carries a DECLARED pilot location** (Casablanca, province
  106, city 2299) so the locality ladder can be exercised end to end. It is a
  fixture — no ICE, no registration number, no address — and the declaration
  is recorded as pilot data in ROADMAP.md, not as a discovered fact. **No
  real cooperative has any geography below region.**
- **Tax** — **not a blocker, and outside this module's scope** (ADR-275).
  Product taxation is governed entirely by native PrestaShop; the module
  consumes the financial values PrestaShop stores and never recomputes them.
  The catalogue state — measured 2026-08-27 as **887 of 910 active products
  with no tax rule group and 23 on `US-DC Rate (6%)`** — is merchant
  configuration, not a twizasolidarity engineering item, and blocks none of
  P17-E2, P17-E3, ENV-1, P17-E4, P17-E5, M2, M3 or M4.

### Two operational facts that are not in this repository

The production database was wiped on 2026-08-22 and restored under a **new
name** — `u811419378_solida`, not `u811419378_shoppro`. Recovery depended on a
dump taken 46 minutes earlier by coincidence, not by a backup schedule.

**There is still no isolated test environment.** Every phase in this document
was verified against the live shop. That is the most serious operational item
on the list, and it should precede any widening of autonomous work.
