# SSP-1 — Cooperative identity

Module `twizasolidarity` 1.7.0 · schema 17 · 2026-08-08

---

## 1. What a cooperative user is

```
Customer  ──  ts_cooperative_user  ──  ts_cooperative
(PrestaShop)      (role, active)         (the business entity)
```

An existing PrestaShop customer, related to one cooperative, with a role. That
is the whole model.

**It stores no credential.** No password, no hash, no salt, no token, no
recovery question. PrestaShop remains the authentication authority, and this
table answers only what PrestaShop cannot: *which cooperative may this person
act for*. Topic 589 asserts the schema contains none of those words.

**No `Employee` account is created for a cooperative, ever.** The back office
stays TWIZA's administrative surface (ADR-203).

**No `id_shop`.** The ledger has no shop dimension (ADR-200) and a membership
that had one would be the first place a second shop could arrive by accident.

---

## 2. Cardinality — decided as far as evidence allows, and no further

| Question | Answer |
| --- | --- |
| May one cooperative have several users? | **Yes.** Nothing prevents it and nothing about it is ambiguous — the resolver keys on the customer, so *n* customers resolving to one cooperative is unremarkable. |
| May one customer act for several cooperatives? | **Open.** The storage permits the rows; the resolver **refuses** to resolve such a customer (ADR-210). |

The refusal is not a workaround. It is the same answer `ShopScopePolicy` gives a
multi-shop installation: a value the model cannot address unambiguously is a
value it must not guess at.

`access_customer_multiple_active_memberships` reports the affected customers as
an **error**, because they are locked out, not merely inconsistent.

**This remains a product-owner decision.** See §"What would resolve it" in
ADR-210.

---

## 3. Roles

Two: `owner` and `operator`. The default is **`operator`**, the narrower of the
two, because a default that grants too much is found by an auditor and a default
that grants too little is found by the user in about ten seconds.

The distinction is not invented here. `SSP_AUTHORIZATION.md`, accepted in SSP-0,
already reserved **legal documents** and **settlement statements** for the
owner, and `CooperativeRole::ownerOnlyResources()` is those two entries.

**No role in SSP-1 grants a ledger or publication write** — there is no such
capability to grant. Topic 579 asserts that no accounting, warehouse, kiosk,
settlement-approval, catalogue-administration or publication role exists.

---

## 4. Resolution, and the six ways it fails

`CooperativeContextService::resolve()` **takes no arguments**. That is the
security design in one signature: there is nothing to pass, therefore nothing to
forge. The customer comes from `Context::getContext()->customer` and only after
`isLogged()` agrees — "has an id" is not "is logged in".

`MembershipResolution::decide()` is then a pure function of the rows.

| Outcome | When |
| --- | --- |
| **granted** | exactly one active membership, cooperative approved + verified + active, role known |
| `anonymous` | nobody is logged in |
| `no_membership` | logged in, never mapped |
| `membership_revoked` | mapped, then cut off |
| `cooperative_not_eligible` | the cooperative is suspended, archived, unverified or inactive |
| `invalid_role` | the stored role is not one this version knows |
| `ambiguous_membership` | more than one active membership (ADR-210) |

Every failure returns a **refused context**, never null and never an exception.
A refused context scopes to cooperative `0`, which matches no row — so a caller
that forgets to check gets an empty result set rather than an unscoped one.

The three cooperative conditions are the same three
`AvailabilityRepository::supplyOffers()` has always applied before letting a
cooperative supply anything. Checking them at resolution means every future
screen inherits the rule without having to remember it.

---

## 5. Revocation

Two fields, not one, and they answer different questions: `active` is *may this
resolve today*, `revoked_at` is *when did it stop, and did it ever*.

**A revocation is never a delete.** The row is the evidence that access existed
between two dates; deleting it would leave the audit trail pointing at a
membership nobody can look up, and "there is no record" would become
indistinguishable from "it never happened".

Re-granting a revoked membership **restores that row** rather than inserting a
second one — the unique pair index would refuse the insert, and the history of
one relationship belongs in one row.

---

## 6. Granting is explicit, and only an employee can do it

`CooperativeMembershipService::grant()` requires an `int $idEmployee` with **no
default**, and `granted_by_employee` is `NOT NULL`. There is no code path that
creates a membership from a customer session, and the 1.7.0 migration creates
none either — both tables arrive empty and stay that way.

**Nothing is inferred.** Not from a matching email address, not from a matching
name, not from a phone number, not from an order that once touched that
cooperative's stock. Every one of those is a plausible heuristic and every one is
a way for the wrong person to end up inside a cooperative's commercial terms.
Topic 588 asserts the service contains none of those words and exposes no
`infer*`, `guess*`, `linkBy*`, `import*` or `sync*` entry point.

---

## 7. What SSP-1 deliberately does not contain

No portal page. No cooperative login screen. No product, offer, order,
settlement or stock UI. No front controller of any kind — topic 590 asserts
`controllers/front/` holds nothing but its guard file, and that the module
registers the same three hooks it had before.

The purpose of this phase is to make those screens safe to build. Building one
now would be an entry point with no reviewed screen behind it.
