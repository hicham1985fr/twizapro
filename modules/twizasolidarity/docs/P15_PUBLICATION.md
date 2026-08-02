# P15 — Publication: closing the gap P14 could only measure

P14 built a contract and a measurement. It could tell an operator that TWIZA
held ten sellable units of a product the shop was offering none of, and it could
record that finding so the gap could be tracked over time. It could not close it.

P15 closes it, under conditions.

---

## What changed, in one paragraph

`stock_available` is PrestaShop's table. P5 promised TWIZA would never write it
(ADR-061), P7A restated that (ADR-097) and P14 kept it (ADR-186) — each of them
saying the same thing: the write is a governance decision, deferred until
governance takes it. P15 is governance taking it (ADR-190). TWIZA may now write
the figure, in `advisory` mode, through a publication that a named employee
planned, read and approved, using PrestaShop's own API, with every line
restorable.

In `observe` — still the default, still what every existing shop is on — nothing
has changed. Not one row.

---

## The four acts

| Act | Writes to TWIZA tables | Writes to `stock_available` | Who |
| --- | --- | --- | --- |
| `plan()` | yes — the plan and its lines | **no** | a named employee |
| `approve()` | yes — the status and the approver | **no** | a named employee |
| `apply()` | yes — the outcome per line | **yes**, via PrestaShop | a named employee |
| `revert()` | yes — the restoration per line | **yes**, via PrestaShop | a named employee |

### plan()

Reads the comparison — which now has exactly one sellability decision behind it
(ADR-189) — and writes down what it *would* do, line by line, with a reason on
every line including the ones it would skip. A plan is safe to make and safe to
throw away, which is what makes it worth reading.

It refuses when:

- the shop is not in `advisory` mode. Planning in a mode that could never apply
  the plan produces a document whose only possible use is to mislead;
- a plan is already open. Two would each hold a `previous_quantity` read at a
  different moment (ADR-192).

It also takes a parity measurement first, recorded as `parity_run_before`, using
P14's code — which knows nothing about publications and therefore cannot flatter
one.

### approve()

A person reads the plan and authorises it. Separate from planning on purpose:
the act being authorised changes what customers are offered. The approver is
recorded in its own column, separate from the planner.

### apply()

One transaction. Locks the publication row `FOR UPDATE`, checks the status is
`approved`, persists the `applying` claim **before the first quantity moves**
(ADR-194), locks the lines, then writes them one at a time — re-reading the shop
before each and skipping any row that has moved since the plan.

### revert()

Restores `previous_quantity` for every line that still holds exactly what the
publication put there, newest first. A row somebody else has changed since is
refused and says so (ADR-193).

---

## Which rows are never published

Decided by `StockPublicationPolicy::decide()`, a pure function of one measured
row — no clock, no configuration, no database. Same shop state, same plan, line
for line.

| Refusal | Why |
| --- | --- |
| `not_tracked_by_twiza` | TWIZA holds no batch for it. An empty ledger is not the claim "there are none". |
| `advanced_stock_management` | The row belongs to a third system. `setQuantity()` ignores writes to it, so publishing would report a success that never happened. |
| `ledger_defect` | The ledger has gone negative. That is a defect to investigate, and publishing it moves the defect to the shop front. |
| `negative_sellable` | A negative sellable figure is never published. |
| `already_in_parity` | The row already agrees. Writing it would record a change of zero. |
| `exceeds_max_line_delta` | Larger than one line may correct. A tripwire, not a safety property — see below. |
| `shop_quantity_moved_since_plan` | Decided at apply time, not plan time. The shop moved behind the plan's back. |
| `already_at_target_quantity` | Decided at apply time. This is what the second run of an idempotent operation looks like. |

The order of the checks is the order of their seriousness: a row that is both
untracked and ASM-driven is reported as untracked, because that is the fact an
operator would act on first.

**The published figure is the SELLABLE quantity, never the physical one.**
Quarantined, expired and damaged stock is physically present and must not be
offered — the distinction P6, P7 and P13 exist to make.

### The ceiling

`TS_PUBLICATION_MAX_LINE_DELTA`, default 500 units. Not a safety property — a
tripwire. A plan that wants to move six hundred units of one product is more
likely a defect in the ledger than a genuine six hundred, and it should be looked
at before it reaches a customer-facing figure. A ceiling of `0` disables it.

---

## The eight guarantees, and where each one lives

The phase brief required all eight of any write to `stock_available`.

| Guarantee | Where it lives |
| --- | --- |
| **Deterministic** | The plan is a pure function of one comparison, and the comparison has one sellability decision (ADR-189). Proven by planning twice and diffing line for line. |
| **Idempotent** | `UNIQUE` operation key per line, an `applied` flag checked under a lock, a status that will not accept a second apply, and a writer that short-circuits a row already at the target. |
| **Fully explainable** | Every line stores classification, risk, decision, reason, previous, observed, new and delta. No line is ever unexplained. |
| **Reversible** | `previous_quantity` on every line, restored by `revert()`, refused for rows somebody else has touched (ADR-193). |
| **Measurable** | Counts on the publication: planned, applied, skipped, failed, reverted; and units before, after and delta. The counts add up to what was planned. |
| **Independently verifiable** | `parity_run_before` and `parity_run_after`, both taken by P14's measurement, which contains no reference to publications. |
| **Duplicate-safe** | Row lock, plus the `applying` claim persisted before the first write, plus the unique key, plus the writer's no-op (ADR-194). |
| **Demonstrated** | `P15_VERIFICATION.md` — against this installation, on a real product, with the quantity put back. |

---

## What P15 did NOT build

- **`authoritative_twiza`** — TWIZA's ledger becoming the shop's figure with
  nobody deciding. Declared, refused, unbuilt. It differs from `advisory` in
  exactly one respect, and that respect is the whole of the governance P15 was
  given.
- **`authoritative_prestashop`** — reconciling TWIZA to the shop. Declared,
  refused, unbuilt.
- **Any hook on `actionUpdateQuantity`.** Listening to PrestaShop's own stock
  changes and answering them with TWIZA's would make the two systems chase each
  other, and P15 writes only what a person approved — which a hook is not.
- **Any automatic or scheduled publication.** Every act is a POST from a
  logged-in employee.
- **Any front-office surface.** Still none.
