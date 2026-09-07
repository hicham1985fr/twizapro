# SSP-2 — What a cooperative may see, field by field

Module `twizasolidarity` 1.8.0 · schema 18 · 2026-08-08

Every field the cooperative area renders is listed here as
**SAFE_FOR_COOPERATIVE** or **INTERNAL_TWIZA_ONLY**. The list is the decision;
`CooperativeSpaceReadModel` is the enforcement, and it publishes a fixed shape
so the template can only render what this document allows.

---

## 1. SAFE_FOR_COOPERATIVE — shown

| Field | Why it is safe |
| --- | --- |
| cooperative code, display name, legal name | Their own identity |
| region, province, city | Their own address, resolved for display |
| participation status, verification status | Their own standing — and the answer to "why can I not do X" |
| member since | Their own record |
| the viewer's role (`owner` / `operator`) | Their own permission |
| count of people with access, split by role | Answers "am I the only one" without naming a colleague |
| their own offers: product name, **their** purchase price, currency, lead time, capacity, supply mode, recorded status, eligibility, active flag | All of it is theirs, and they agreed the price |
| **supply-ready** per offer | Whether that offer could serve a customer today — see §4 |
| their own ledger balance: units, batches, storage-location count | What TWIZA is holding for them |
| what TWIZA has asked them to supply: product name, offer code, quantity, the price and delay agreed **at the time**, the request's state and date | It is a request made **to them**, and they agreed those terms — see §7 |

---

## 2. INTERNAL_TWIZA_ONLY — never sent to the browser

| Field | Why not |
| --- | --- |
| **another cooperative's** purchase price, capacity, offer status or stock | The single most damaging leak this module could produce |
| how many cooperatives exist; how many offers exist in total; any market-wide aggregate | A competitor count is competitive intelligence. No query in `CooperativeSpaceRepository` counts across tenants |
| `notes_internal` on the cooperative or the offer | Employee working notes |
| `external_source`, `external_id` | Migration bookkeeping |
| a colleague's customer id, name or email | Their identity is theirs. The team is a number and two role counts |
| **buyer** name, email, phone, address, order or cart | ADR-109. SSP-2 selects no customer field at all |
| settlement statements, lines, adjustments, payments | SSP-7, and gated on the tax configuration (ADR-209) |
| publication plans, lines, recoveries; parity snapshots | Employee-only, permanently (ADR-190) |
| reservations, fulfilments, returns | SSP-6 at the earliest |
| audit events | `ssp_audit_event` is classified `employee_only`. A subject does not audit its own audit trail |
| diagnostic output, schema versions, table names, internal error text | Operational detail with no cooperative use |
| PrestaShop retail price, margin, tax rules group | TWIZA's commercial position (ADR-207) |

---

## 3. Identifiers

The page shows the cooperative **code** (`TEST-SSP2-A`, `PILOT-001`) because an
operator and a cooperative use it to talk to each other. It shows no numeric
`id_ts_cooperative`, no `id_customer`, no offer id and no batch id — those are
operationally useless to a cooperative and are exactly the values somebody would
try incrementing.

The offer's own `code` is shown for the same reason the cooperative's is: it is
what appears on a delivery note.

---

## 4. Two claims that must not be merged

**Recorded status** — what TWIZA has agreed: `OfferStatus` plus
`eligibility_status`.

**Can supply today** — whether that offer could actually serve a customer now.
It additionally requires the catalogue product to be **active**.

The domain still ignores `product.active` in its eligibility read; ADR-208
defers that fix to SSP-3. Until then, showing the recorded value alone would
tell a cooperative it can supply a product TWIZA has withdrawn — a false
statement made today, to the person it misleads.

So the read model computes both and the page shows both, with the withdrawn
case named explicitly: *"No — TWIZA has withdrawn this product."* This is a
**read-side correction of a false claim**, not the domain fix, and it is
permitted by SSP-2 §24 for exactly that reason.

---

## 5. What the refusal pages say

A refused visitor is told about **their own** situation and nothing else: not
linked / access withdrawn / participation on hold / linked to more than one
cooperative / role not recognised. None of these reveals whether a given
cooperative exists, how many there are, or anything about another one.

The page is not a 404. The *existence* of a cooperative area is not secret —
only its contents are, and those are never assembled without a granted context.

---

## 6. Audit

`SspAuditService` records customer id, cooperative id, role, employee id where
there is one, action, resource, outcome, reason, policy version and time.

It records **no** name, email, phone, address, IP, session identifier, cookie or
request body. Topic 587 asserts the absence; ADR-109 is why.

An anonymous visitor writes no event at all — otherwise the table would grow
with traffic instead of with events.

---

## 7. Supply requests — added 2026-09-07, on the owner's instruction

The owner asked that a cooperative be able to see the orders assigned to it,
**without customer data**. §2 already classed the buyer's *order* as
INTERNAL_TWIZA_ONLY, so this section records what changed and what did not.

### What the cooperative now sees

One row per order line assigned to it, carrying only:

* the **product name** and the **offer code** — both already SAFE_FOR_COOPERATIVE;
* the **quantity** asked of them;
* the **price and delay agreed when the line was assigned** — the snapshot, not
  today's offer. Showing the live offer would quietly restate what was agreed
  (P17-D2);
* the **state** of the request: to supply, completed, or closed;
* the **date** it was asked.

### What it still does not see

No buyer name, e-mail, phone or address. **No order id and no order
reference.** No cart, no carrier, no delivery address, no amount the customer
paid. `CooperativeSpaceRepository::assignedOrderLines()` selects from
`ts_order_line_assignment`, which carries no buyer column at all, and joins only
`ts_cooperative_product_offer` and `product_lang`. It never touches `orders`,
`order_detail`, `customer` or `address`.

### The reference, and why it is not a number

§3 refuses numeric identifiers because they are "exactly the values somebody
would try incrementing" — and an order id would additionally leak how many
orders the shop takes, which §2 forbids as a market-wide aggregate.

The reference shown is the first eight characters of the assignment's stored
`fingerprint`: a sha1 of the line, cooperative, offer, quantity and the
assignment it supersedes. It is stable, it is already recorded beside the
decision, and it walks no sequence.

### Why this is a request and not an order

Under `twiza_stock` the cooperative never ships to a buyer. Goods go to a TWIZA
sales point; TWIZA fulfils from there. So the honest name for the row is what
was asked of them, and the page says so under the table: *you send the goods to
TWIZA, not to the customer.*

### Still not available

Accepting or declining a request from this page. `AssignmentStatus::ACCEPTED`
and `DECLINED` exist in the vocabulary and no surface produces them; the page
says as much rather than implying the row is actionable.
