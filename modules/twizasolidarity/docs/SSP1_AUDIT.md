# SSP-1 — The access audit trail

Module `twizasolidarity` 1.7.0 · schema 17 · 2026-08-08

---

## 1. Why a new table rather than reuse

SSP-0 asked the right question: reuse an existing generic audit mechanism if one
exists. **None does.**

Measured: the module owns **zero** tables whose name contains `audit`, `log` or
`event`. The existing attribution mechanism is 29 `*_by_employee` columns across
20 tables, plus an `actor_type` on three ledger tables — and those record *who
approved a business act*, not *who was allowed to look*.

Retrofitting cooperative identity into either would breach ADR-204: the ledger's
actor semantics must keep meaning exactly what EXEC-P15 … EXEC-P19 proved they
meant. So SSP gets its own trail, and the ledger keeps its own history.

**Two trails that never meet is the correct shape** when the two questions are
"who moved this stock" and "who was allowed to look".

`ActorType` is not widened. Not here, not in any SSP phase.

---

## 2. What is recorded

| Field | Why |
| --- | --- |
| `action` | from a closed vocabulary; an unknown value is stored as `unknown` rather than dropped |
| `id_customer`, `id_ts_cooperative`, `role` | who, acting for whom, as what |
| `id_employee` | set when an employee did it, `0` when a visitor triggered it — telling those apart is most of the value |
| `resource_type`, `resource_id` | what was aimed at |
| `outcome`, `reason` | granted or denied, and why |
| `policy_version` | so a rule change does not silently reinterpret old evidence |
| `occurred_at` | when |

**Not recorded:** name, email, phone, address, IP, request payload. PrestaShop
holds all of it and is where an erasure request is honoured (ADR-109). A second
copy would be a second place to forget. Topic 581 asserts the context's audit
form carries none of those keys; topic 587 asserts the service does not mention
`firstname`, `lastname`, `->email` or `REMOTE_ADDR`.

---

## 3. Refusals are recorded, not only grants

The question after an incident is never "did anything fail" but "what failed, for
whom, how often, and starting when". So:

- a refused **context** writes `context.denied` with its reason;
- a refused **row** writes `access.denied` with the resource and id;
- a successful context writes `context.resolved`.

Successful *reads* are not recorded. That would make the table a traffic log, and
the trail is about what was turned away.

**An anonymous visitor writes nothing.** Every page view by a logged-out person
would otherwise produce a row, and a table that grows with traffic rather than
with events is one nobody can read afterwards. "Nobody was logged in" is also
not a finding.

---

## 4. Append-only

`SspAuditRepository` has an `append()` and several readers. It has **no update
method and no operational delete**, and topic 587 asserts the file contains no
`->update(` and no `UPDATE` statement, and that the only delete-named method
carries `Fixture` in its name and refuses any prefix that is not `TEST-`.

`operation_key` is UNIQUE and derived from the event's own content, so a replayed
request records one event rather than two — the same idempotency shape
`StockPublicationService` uses.

Both tables are in `BUSINESS_TABLES`: a standard uninstall must never drop them.
An access-control record whose absence cannot be distinguished from an access
that never happened is not a record.

---

## 5. The write is best-effort, and that is deliberate

`recordResolution()` runs on every resolution, including refusals. If a full disk
or a locked table could make it throw, an audit problem would become an outage —
and the "safe" response to an unavailable audit (deny everything) would take the
shop down with it.

So the write is best-effort and its failure is logged, never propagated.

**The trade, stated plainly:** this trail is evidence for investigation, not a
control that gates access. The control is `CooperativeAccessPolicy`, which needs
no storage to say no.

---

## 6. It is not optional

The first version made the audit service an injected dependency defaulting to
`null`, with a branch that skipped the write when nothing was injected. Anybody
constructing the context service the ordinary way audited **nothing at all**.

Found by running the live verification with the ordinary constructor: *"refusals
were recorded as well as grants (0)"*.

It is now obtained through an accessor that always returns one, constructed
lazily so the dependency-free test suite still runs without a database. Topic 593
pins it, and the mutation that restores the null branch is caught.

---

## 7. Who reads it

The back office, on the **Cooperative accounts** tab. A cooperative does not read
its own audit trail — `ssp_audit_event` is classified `employee_only` in the
ownership matrix, and it carries a cooperative id for investigation, not for
scoping a subject's own view. A subject does not audit its own audit trail.
