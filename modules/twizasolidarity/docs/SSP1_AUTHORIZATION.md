# SSP-1 — Tenant authorization and the ownership matrix

Module `twizasolidarity` 1.7.0 · schema 17 · 2026-08-08

---

## 1. The one rule

> A controller never receives a cooperative identifier from the request.
> It derives it from the session, and the **service** enforces it.

A client-supplied identifier may *name* a row. It can never *establish* the
context that judges it.

This eliminates IDOR by construction rather than by vigilance: there is no
identifier to tamper with. `CooperativeContextService::resolve()` has **zero
parameters**, and topic 585 asserts the file contains no `Tools::getValue`, no
`$_GET`, no `$_POST`, no `$_REQUEST` and no `$_COOKIE`.

---

## 2. The ownership matrix is a closed list

`OwnedResource::matrix()` classifies every resource the SSP surface could ever
name. Five classes:

| Class | Meaning |
| --- | --- |
| `cooperative_owned` | private to one cooperative — scoped, always |
| `twiza_global` | TWIZA's; visible wherever the shop already shows it |
| `shared_reference` | read-only vocabulary (geography) |
| `employee_only` | back office only, in every role, permanently |
| `not_yet_exposed` | **the default for anything unclassified** |

**Why a closed list and not a convention.** The tempting rule is "if the table
has an `id_ts_cooperative` column, scope by it". That is right today and becomes
wrong the first time such a column appears on a table that is not
cooperative-private — and it fails by *granting*, which is the wrong direction.
A closed list fails the other way: an unclassified resource is unreachable until
somebody classifies it, and the person adding it is best placed to say what it
is. Topic 580 asserts an invented resource type resolves to `not_yet_exposed`
and is not cooperative-owned.

**Permanently employee-only:** publication, parity snapshots, receiving,
replenishment. **Permanently TWIZA-global:** the catalogue product, the sales
point, the storage location.

---

## 3. Five questions, in order, and nothing short-circuits to a grant

```
1. Is there a context at all?        no ⇒ refuse
2. Is the resource type classified?  no ⇒ refuse
3. Is it cooperative-owned?          no ⇒ refuse (employee-only / global / unexposed)
4. Does the ROW's owner match?       no ⇒ refuse
5. Does the role reach it?           no ⇒ refuse
```

Every path returning `true` has passed all five. `$rowOwnerId` is the cooperative
found **on the row**; there is no overload that omits it, so "forgot to check
ownership" is not a call that can be written.

`CooperativeAccessPolicy` is **pure** — no database, no session, no superglobal,
no PrestaShop class — so every branch is reachable from a test without a store.

---

## 4. Writing

`mayWrite()` consults a **two-entry allow list**: `cooperative_product_offer`
and `product_proposal`. Both are SSP's own and neither exists yet — the offer
draft arrives in SSP-3, the proposal in SSP-5.

Everything else is refused **as read-only, before the role is even consulted**,
so the refusal names the real objection. Telling somebody their role is
insufficient to write a stock movement would imply a bigger role would do.

`neverWritableResources()` states the same thing positively: batches, movements,
reservations, fulfilments, settlements, returns, publications, parity snapshots,
catalogue products, receiving sessions, replenishment requests, price history,
memberships and audit events. Topic 584 proves an **owner**, on its **own**
cooperative's rows, is refused every one of them.

---

## 5. Scoping at the repository

`CooperativeAccessPolicy::scopeValue()` returns `0` for a refused context, and
`0` is not a cooperative id — so a repository that uses it carelessly produces
an empty result set rather than an unscoped one.

Two readers are deliberately unscoped and named for the surface they serve:
`CooperativeUserRepository::listForAdministration()` and
`SspAuditRepository::listForAdministration()`. Topic 586 asserts nothing under
`src/Application/Access` or `src/Domain/Access` calls either, names any ledger
table, or contains raw `INSERT`/`UPDATE`/`DELETE`.

There is deliberately **no** `find(int $id)` on the membership repository: a
method that reaches a row without naming its tenant will eventually be called
without one.

---

## 6. Proven, not asserted

Live, against the real database, with two cooperatives and two customers, every
crossing checked in **both** directions:

- A reads its own offer / cooperative / proposal — allowed
- **A → B refused, B → A refused**, for every owned type, with reason `foreign_tenant`
- A cannot write B's offer; B cannot write A's
- a forged `id_ts_cooperative` in `$_GET`, `$_POST` and `$_REQUEST` does not move A's context
- forged owner ids of `B`, `0`, `-1` and `999999999` are all refused
- `membersOfCooperative(0)` returns nothing, not everything
- an operator cannot read its own cooperative's legal documents (`insufficient_role`)

**50 checks, 50 passed, zero residue.** See `SSP1_VERIFICATION.md`.

---

## 7. Mutation evidence

Eleven defects reintroduced one at a time; the suite must fail each time. All
eleven were caught — including one that survived the first attempt and required
a new test case:

> Removing the `active` guard from resolution survived, because every revoked
> fixture happened to set **both** `active = 0` and `revoked_at`. A row carrying
> only one of the two was never tested. Topic 582 now checks the two halves
> separately.
