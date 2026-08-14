# SSP-0 — Authorization and tenancy

Module `twizasolidarity` 1.6.0 · schema 16 · 2026-08-08

Nothing here is implemented. This document fixes the rules SSP-1 must satisfy
before any cooperative-facing page exists.

---

## 1. The fact this whole document exists to change

**There is no row-level tenant scoping in this module today.** The SSP-0 audit
measured it: zero queries restrict a result set by a cooperative derived from a
session. The one place a cooperative filter exists —
`AvailabilityQuery::idCooperative()` — is an **optional report filter chosen by
an employee**, not a security boundary.

That is correct for a system whose only user is a trusted employee. It becomes
the single most dangerous property in the codebase the moment a second kind of
user exists.

**This is why identity and authorization ship together (SSP-1) and cannot be
split.** A release that adds cooperative identity without scoping would expose
every cooperative's commercial terms to every other cooperative, and would do so
silently.

---

## 2. The one rule

> A controller never receives a cooperative identifier from the request.
> It derives it from the session, and the service enforces it.

Consequences, stated so they can be tested:

1. **No `Tools::getValue('id_ts_cooperative')`** anywhere in a cooperative-facing
   path. Not as a default, not as a fallback, not "for the admin view".
2. **Ownership is checked in the service or repository**, never in the
   controller alone and never in a template.
3. **Authorization never depends on the controller's name.** A route is not a
   permission.
4. A resource that does not belong to the session's cooperative returns
   **404, not 403** — a 403 confirms the resource exists.

This eliminates IDOR by construction rather than by vigilance. There is no
identifier to tamper with.

---

## 3. Authorization matrix

`—` no access · `own` restricted to the session's cooperative · `all` unrestricted

| Resource | anonymous | cooperative user | TWIZA employee | system |
| --- | --- | --- | --- | --- |
| Cooperative profile | — | view `own` · edit `own` (allow-listed fields) · **never** approve or set `verification_status` | all | — |
| TWIZA catalogue product | view (shop) | **view only** | all | — |
| Product proposal | — | create · edit `own` while `draft` · submit `own` · view `own` · withdraw `own` · **never** approve | view / approve / reject / request changes / materialize, all | — |
| Cooperative product offer | — | create `own` · edit `own` while `draft` · submit `own` · view `own` · **never** approve · **never** see another's | all | — |
| Stock batch | — | **view `own`** | all | — |
| Stock movement | — | **view `own`** | create · view all | create |
| Reservation / allocation | — | **view `own`** | all | create · release |
| Fulfilment | — | view `own`; operational actions deferred to SSP-6 | all | transition |
| Settlement | — | view `own`, and only once `approved`; **no acceptance, no dispute in V1** | review · approve · pay, all | calculate |
| Return | — | view `own` | all | — |
| **`stock_available` / publication** | — | **— never, in any state** | plan · approve · apply · revert | — |

Every `view own` above is gated additionally by D8 / ADR-209 where it would
reveal money.

---

## 4. What SSP-1 must establish

Before any portal page is exposed:

- `Customer` ↔ cooperative relation, with a role and an active/revoked state.
- Cooperative identity **derived from the session**, never accepted from input.
- `CooperativeAccessPolicy` — a pure domain policy, testable without a database.
- **Mandatory ownership filtering at the service/repository boundary.**
- Immutable audit events: append-only, no `UPDATE`, no `DELETE`.
- Security tests that **prove** cooperative A can neither read nor mutate
  cooperative B — not that it is unlikely to.

## 5. What SSP-1 must not contain

Portal pages · product-proposal UI · offer-submission UI · order visibility ·
settlement visibility · any stock write · any publication access.

---

## 6. Threats this design answers, and how

| Threat | Answer |
| --- | --- |
| IDOR on offer or proposal | identifier never accepted from the request (§2) |
| Broken access control | check in the service, not the controller (§2.2, §2.3) |
| Self-approval | every `→ approved` transition requires an `id_employee` |
| Setting one's own `verification_status` | not in any allow-list |
| Mass assignment | DTO with an explicit allow-list; `Tools::getValue()` confined to one assembler |
| Status injection in a POST | state is never read from input; one transition service consults the transition table |
| Race on a concurrent transition | `SELECT … FOR UPDATE` via `executeS()` — **never `getRow()`/`getValue()`** (ADR-118) |
| Malicious upload | real MIME check · allow-list · SVG refused · random filename · **stored outside the web root** |
| Document leak by URL guessing | no direct link; delivered by a controller that checks ownership |
| Stored XSS in proposal prose | sanitise on input, escape on output |
| CSRF | token on every POST, PRG after |
| Commercial espionage | another cooperative's offer is never read, so it can never be rendered |
| Buyer personal-data leak | the cooperative read model does not select customer fields at all (ADR-109, ADR-206) |
| Reaching the ledger or publication | no write path exists from the self-service context (ADR-204) |

## The third axis — role × resource × ACTION (SSP-3B, 2026-08-12)

SSP-1 answered *role × resource*, and that was enough while the surface was a
window. It cannot express "an operator may edit a draft but may not submit it",
because reaching a resource is not doing a particular thing to it — the gap the
SSP-3B governance review named as its largest structural finding, and the exact
distinction the product owner's D2 and D3 require.

`CooperativeAction` adds a closed vocabulary — view, create, edit, submit,
withdraw — and `CooperativeAccessPolicy::mayPerform()` asks the third question.

**It can only refuse further, never grant more.** It runs the whole of the
existing gate first, so no path exists where an action permits something
`mayWrite()` would have refused; a test asserts the implication. `mayRead()`,
`mayWrite()` and `mayList()` keep their exact SSP-1 answers and SSP-2's surface
is untouched (ADR-214).

**Absent means refused.** A resource with no entry in the matrix grants nothing
to anybody, so adding a resource type never accidentally grants an action on it.
Unknown role, unknown resource and unknown action all deny.

**Tenant before role, always.** A mutating action on a row the cooperative does
not own is refused as `foreign_tenant` before the role is consulted, and the
service reports a foreign row as *not found* rather than *not permitted* — a
refusal must never confirm that somebody else's row exists.

**No controller conditionals.** D3 forbade them by name and a test asserts the
controller compares no role and hard-codes no `'owner'`.

See [SSP3B_REVISIONS.md](SSP3B_REVISIONS.md) §4 and ADR-214.

---

## The marketplace layer (SSP-2B, 2026-08-14)

SSP-1 answered *role × resource*. SSP-3B added the *action* dimension. SSP-2B
adds the one question neither could ask: **may this COOPERATIVE do it at all** —
which is a marketplace question, not a role question.

```
MARKETPLACE DEFAULT      MarketplaceCapability::defaults()   code, versioned
        ↓
PER-COOPERATIVE OVERRIDE ts_cooperative_capability           SPARSE: deviations only
        ↓
NON-DELEGABLE GUARD      nonDelegable()                      an ENABLE cannot beat it
        ↓
ACCESS POLICY            mayPerform()                        membership · governance
                                                             status · role · action
                                                             · row ownership
        ↓
GRANT or REFUSE
```

**It is a conjunction, never a substitute.** The capability layer runs *before*
`CooperativeAccessPolicy` and cannot skip it. A granted capability therefore
never buys an operator an owner-only act and never crosses a tenant boundary —
proved by mutation, not asserted.

**A capability is `(resource, action)`** — the key the matrix already uses
(ADR-229). **Defaults live in code and the table holds only deviations**, so an
empty table means everybody is on marketplace terms (ADR-230). **Default is the
absence of a row**, and a reset is a `DELETE` of that one pair.

**Fails closed on:** an unknown capability · an unknown resource or action · an
inactive membership · a foreign row · a stored ENABLE on something
non-delegable · an unclassified profile field.

**Non-delegable, permanently** (ADR-231): `capability:manage`,
`cooperative:verify`, `cooperative:suspend`,
`catalogue_product:manage_price`, `catalogue_product:manage_tax`,
`cooperative_product_offer:review`, `product_proposal:review`.

TWIZA may extend a vendor's permissions. It may not extend them into its own
authority, and the code cannot express the attempt: the administration service
requires an employee, no front controller may reference it, and the Back Office
offers one capability per submission with no bulk grant.
