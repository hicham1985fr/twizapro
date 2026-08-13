# SSP-5 — Cooperative product proposals and catalogue materialisation

**Phase.** SSP-5. **Date.** 2026-08-13. **Status.** done.
**Schema.** 20 → **21**. **Module version.** 1.10.0 → **1.11.0**. **Migration:** `upgrade-1.11.0.php`.

> The cooperative describes. TWIZA decides. **An employee creates the product.**

---

## 1. The four things that are not the same thing

```
proposal approved   ≠   catalogue product created
                    ≠   proposal materialised
                    ≠   offer approved
                    ≠   cooperative eligible to supply
```

SSP-0 drew that line and SSP-5 implements it without collapsing a single step.

## 2. The state machine, exactly as SSP-0 accepted it

```
draft ──→ submitted ──→ under_review ──┬──→ approved ──→ materialized
  ↑                          │         │
  │                          ├──→ changes_requested ──┐
  │                          │                        │
  │                          └──→ rejected            │
  └──────────────────────────────────────────────────┘
                    withdrawn  ←── draft | submitted
```

| Transition | Actor |
|---|---|
| `draft → submitted` · `draft/submitted → withdrawn` · `changes_requested → submitted` | **cooperative** |
| `submitted → under_review` · `under_review → {changes_requested, approved, rejected}` · `approved → materialized` | **employee** |

The two actor sets partition the machine exactly — a test asserts every legal
transition belongs to one and only one of them.

**`changes_requested` exists here and not on the revision machine** because a
proposal carries prose: asking for a correction is the ordinary case, and
folding it into `draft` would lose the fact that TWIZA had already looked.

## 3. The catalogue boundary — the whole point of the phase

**No branch of this module inserts into `ps_product`.** Approving a proposal
creates nothing. An employee creates or chooses the canonical product in
PrestaShop's own screens — where the tax field is visible — and enters its id.

Every active product sits on a **US-DC 6% tax rules group**. A code-created
product inherits whatever default is in place and settles wrongly the first time
it sells (D1, ADR-207, ADR-221).

Enforced, not promised: a source diagnostic and a test each walk the whole
module for a catalogue write, exempting only the two repositories that must
*name* those statements in order to look for them.

## 4. What a proposal carries

**Descriptive:** name, description, suggested category, the cooperative's own
reference. **Terms:** requested purchase price, currency, lead time, production
capacity and period, supply mode.

**Never:** `id_product`, selling price, tax group, `active`, category id, shop,
EAN, quantity, status, or any decision field. Detected and dropped by the
validator, then narrowed again by the repository's literal column list.

**Text only. No media** — the module has no upload mechanism and SSP-5 does not
improvise one (ADR-223).

## 5. One open proposal per cooperative per name

Enforced by MariaDB, the ADR-211 pattern:

```sql
open_proposal_key CHAR(64) GENERATED ALWAYS AS (
    IF(status IN ('draft','submitted','under_review','changes_requested','approved'),
       SHA2(CONCAT(id_ts_cooperative,'|',LOWER(TRIM(proposed_name))), 256), NULL)) STORED
UNIQUE KEY uq_ts_proposal_open (open_proposal_key)
```

The product does not exist yet — that is why the table exists — so the nearest
honest key is the cooperative plus the normalised name. A second UNIQUE index on
`resulting_id_product` keeps one catalogue product from having two origins.

## 6. Materialisation, in one transaction

`BEGIN` → lock the proposal `FOR UPDATE` → re-read → require `approved` →
verify the product exists → **refuse if this cooperative already supplies it** →
seed the draft offer → close the proposal guarded by the state it was locked in
→ `COMMIT`, else `ROLLBACK`.

The conflict is **refused with a named reason**, not merged and not overwritten.
Whether linking to an existing offer should be permitted is returned to the
owner (ADR-222).

## 7. The seeded offer is a draft

`status = draft`, `eligibility_status = unchecked`, `active = 0` — written as
literals by a narrow writer, never copied and never reachable from a request. It
carries the cooperative's requested terms and **no catalogue field at all**. It
then passes the ordinary offer review, which is the third of the three
independent approvals ADR-205 froze.

## 8. SSP-3A is untouched

`OfferSupplyEligibility` is unchanged and knows nothing about proposals.
Verified live: the seeded offer is **not** supply-eligible, and an inactive
product would keep it that way whatever the proposal's history.

## 9. Evidence

**Suite** — 11 858 assertions / 0. **Lint** — 273 files clean.
**Diagnostics** — 646 checks / 3 known warnings, the same three as at preflight.

**Migration** — run three times, **zero drift** after the first; no proposal
created, no catalogue row read or written.

**Mutations — 20 injected, 20 caught**, 294 files byte-identical afterwards.
**Four survived the first pass** — dropping the tenant predicate from the SQL,
editing a submitted proposal, ignoring the existing-offer conflict, and
accepting a blank rejection reason. Every one left the source looking right, and
topic 636 was written in response: it drives both services against an in-memory
double and measures the statements issued and the rows that would reach MySQL.

**Live** — 50 checks, 0 failures, **residue: none**. Four TEST cooperatives
across six scenarios: approve→link→materialise, reject, withdraw with the
operator/owner split, the offer conflict, replay, and tenant isolation in both
directions. **The catalogue never grew** — 69 products before and after — and
product #1253's price and tax group are unchanged. Pilot 1 and `stock_available`
byte-identical.

## 10. Returned to the owner

1. **May an approved proposal be linked to an offer that already exists** for
   that cooperative and product, instead of being refused? (ADR-222)
2. **Does proposal review need media?** If so it is its own small phase with its
   own governance. (ADR-223)

Neither blocks the workflow, and neither was decided here.

---

See also: [DECISIONS.md](DECISIONS.md) ADR-221 … ADR-223 · ADR-205 · ADR-207 ·
[SSP_STATE_MACHINES.md](SSP_STATE_MACHINES.md) §3 ·
[SSP_PRODUCT_DECISIONS.md](SSP_PRODUCT_DECISIONS.md) D1 ·
[SSP4_REVIEW.md](SSP4_REVIEW.md) · [SSP3A_ELIGIBILITY.md](SSP3A_ELIGIBILITY.md)
