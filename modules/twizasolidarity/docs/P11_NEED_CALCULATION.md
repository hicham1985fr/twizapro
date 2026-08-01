# P11 — Need calculation

## 1. It asks the phases that own the numbers

| Figure | Owner |
|---|---|
| sellable candidate | P7A |
| actively reserved | P9 |
| free to reserve | P9 |
| outstanding expected inbound | P6 |

`ReplenishmentNeedService` adds **no opinion of its own** about stock. It takes
three answers and does arithmetic on them. It references neither
`AvailabilityPolicy` nor `AllocationPolicy`, and never sums `quantity_delta`.

Re-implementing any of them would create a second opinion about what is on the
shelf, and the two would disagree on the day it mattered (ADR-142).

## 2. One clock instant

Read once, passed down. A calculation that read the clock three times could
snapshot free stock at one moment and inbound at another, and the stored
arithmetic would not add up when somebody checked it.

## 3. Projected supply

```
projected_supply = free_to_reserve + expected_inbound
```

`free_to_reserve`, not sellable: stock somebody has already claimed will not
fill this shelf.

**Stale inbound is not added.** It is recorded beside the answer so a reader
can see the shop was waiting on something that never came (ADR-143).

## 4. The snapshot is immutable, and stores every input

A stored suggestion with no stored inputs is a number nobody can argue with,
which is worse than no number at all. Every input sits beside the answer, so a
suggestion of eleven can be re-derived six weeks later without re-running
anything.

`snapshotIsCoherent()` re-checks the arithmetic; a diagnostic and the
reconciliation both use it.

## 5. Idempotency buckets by day

`payload_hash = sha256(policy + version + DAY + snapshot)`

A screen refreshed at 09:00 and 09:05 is **one** calculation. A different day
is a different one. Hashing the full timestamp would make every refresh a new
row; hashing the policy alone would never let the figures change.

## 6. A zero need is not stored

A table filling with rows saying "nothing needed" is a table nobody reads, and
the one row that matters gets lost in it. The calculation is still returned so
a screen can show the figures; only the row is skipped.

## 7. It creates nothing

No request, no shipment, no batch, no movement. A need is a sentence about the
world, and turning it into an order is a person's job (ADR-144).

## P11.5 — the service aggregates; it does not classify

`outstandingInbound()` now returns lines already classified by
`ExpectedInboundAgePolicy`. The need service sums what the policy called
supply and never decides freshness itself (ADR-153).

The result gained three fields: `future_inbound`, `fallback_dated_inbound` and
`inbound_policy_version` — so a reader can see *why* the figures are what they
are, and which policy produced them.

Editing a shipment's notes or external reference now provably changes no need.
A live verification asserts the whole snapshot is byte-identical across such an
edit.
