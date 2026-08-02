# P16 — Recovering a publication that stopped

P15 built the governed write and said, in its own risk section:

> **A publication left `applying` needs a person.** No automatic resume;
> diagnostics flag it and it is revertible.

That was true, and only half true. P16 asked what actually happens, found that
the second half was wrong in the worst case, and fixed it.

---

## What was found before anything was written

### An ordinary crash strands nothing

`apply()` runs in ONE transaction. A timeout, a fatal error or a dropped
connection means MySQL rolls back the claim, the line updates and the quantity
writes together. The publication is `approved` again and `stock_available` never
moved.

Reproduced live: the writer published a line in-transaction, the connection
dropped, and the publication came back `approved` with the shop untouched.

**This is why P16 is small.** Most of what "crash recovery" usually means was
already handled by a design decision P15 made for a different reason.

### The ADR-194 crash does strand one

A third-party listener on `actionUpdateQuantity` opens its own transaction,
which implicitly commits ours — MySQL has no nested transactions. If the process
then dies, the claim and part of the work are committed and the lock is gone.

Two shapes, both reproduced on a real product:

| | line written | line marked | `apply()` | `revert()` | result |
| --- | --- | --- | --- | --- | --- |
| **B** | yes | yes | refuses | works | the publication can only be abandoned, never finished |
| **C** | yes | **no** | refuses | **restores nothing** | **the quantity is stranded** |

Case C is the severe one. `revert()` only restores lines marked applied, so a
line the crashed run wrote but never recorded is invisible to it. On the
fixture the shop was left at **10 instead of 199**, and the module had no way to
correct it — the verification script had to force the quantity back itself.

---

## What recovery does

`recover($code, $employee)` — one more act on the same publication, by a named
employee, with a typed `RECOVER` confirmation.

```
lock the publication FOR UPDATE
  status recoverable?          applying, or partially_applied
  claim old enough?            applying waits out the grace period
  attempt already recorded?    the key is derived from the attempt number
  record the attempt
  re-claim (status, claimed_at, claim_token, recovery_count)
  writeLines(outstanding, recovering: true)      <- the loop apply() uses
  judge the whole publication, not just this attempt
  record the outcome
commit
```

### The rule that makes case C recoverable

`StockPublicationPolicy::stillApplicable()` is right for an apply and wrong for
a recovery. It asks *"has the shop moved since the plan?"* — and in case C it
has, **because this publication moved it**. Answering "somebody else changed
this, leave it alone" is exactly what stranded the write.

So recovery classifies an outstanding line its own way:

| observed | action | why |
| --- | --- | --- |
| `= target` | **adopt** | the interrupted run already wrote it. Mark it applied, do **not** write it again. |
| `= previous` | **write** | untouched since the plan; the crashed run never reached it. |
| anything else | **skip** | genuinely moved by somebody else. |

**Adopting is the fix.** Marking the line applied is what lets `revert()` reach
it — a stranded line could not be finished *or* undone; an adopted one can be
both.

### The honest limit of adopting

If a third party happened to set exactly the quantity this publication intended,
recovery adopts their value, and a later revert would move it to
`previous_quantity` — undoing a change that was not ours, which is what ADR-193
exists to prevent.

That is accepted knowingly. The alternative is leaving a committed,
customer-facing quantity that the module can neither finish nor undo, which is
strictly worse and was the reproduced defect. Adopted lines carry their own
reason (`already_written_by_interrupted_run`) so an operator can see exactly
which rows were adopted rather than written.

---

## Why a claim now has a time on it

Until P16 the claim said only THAT a run had started. Recovery takes a claim
over, and taking one over from a run that is merely slow puts two processes on
the same rows — the very thing the claim exists to prevent.

- `applying` must have been claimed at least `TS_PUBLICATION_CLAIM_GRACE_SECONDS`
  ago (default **300**). The refusal says how many seconds remain.
- `partially_applied` waits for nothing: its apply already returned.
- A claim with **no** time — a publication written before P16 — is treated as old
  enough. Refusing those forever would be the wrong answer to a migration.
- A claim from the **future** is refused. Clock skew between two front-ends is
  real, and "not yet" is the safe reading of a negative age.

---

## The six properties the brief required

| Property | How |
| --- | --- |
| **Deterministic** | `classifyLine()` is a pure function of three integers — no clock, no configuration, no database. |
| **Idempotent** | One attempt key per (publication, attempt number), `UNIQUE` in the schema. A finished publication is not recoverable, so a repeat is refused by status. Adopted rows are never written twice. |
| **Recoverable** | Both stranded shapes, plus retry of a publication that finished with lines outstanding. |
| **Explainable** | Every attempt records status before and after, claim age, what was pending, and what became of each line. Every adopted line says it was adopted. |
| **Measurable** | `lines_pending`, `lines_written`, `lines_already_done`, `lines_skipped`, `lines_failed`, `units_delta` — and written + adopted + skipped + failed must equal pending, which a diagnostic checks. |
| **Independently verifiable** | The parity measurement, which knows nothing about publications or recovery. |

**And the absolute one: recovery never creates a duplicate publication.** It
never calls `nextCode()`, never inserts a publication or a line, and works only
under the code it was handed. Asserted structurally by topic 554 and
demonstrated live: three plans produced three publications across three
recoveries.

---

## What P16 did NOT build

- **Automatic recovery.** No cron, no scheduled task, no hook — least of all one
  on `actionUpdateQuantity`, the hook whose listeners cause the interruption.
  A recovery writes customer-facing quantities, and P15's whole principle is
  that a person decides.
- **A way to recover an `approved` plan.** That should be applied, not
  recovered; recovering it would skip the act that authorises the write.
- **Any change to what a publication publishes.** Recovery finishes the plan
  that exists. It never re-plans, never re-reads the ledger, and never changes a
  target quantity.
- **`authoritative_twiza` / `authoritative_prestashop`.** Still declared, still
  refused, still unbuilt.
