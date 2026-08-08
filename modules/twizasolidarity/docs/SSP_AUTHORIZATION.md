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
