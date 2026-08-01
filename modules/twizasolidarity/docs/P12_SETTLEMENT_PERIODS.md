# P12 — Settlement periods

A period is a window of time and a status. It claims every eligible `sale_out`
whose `occurred_at` falls inside it.

## Lifecycle

```
draft ──▶ open ──▶ calculating ──▶ ready_for_review ──▶ approved ──▶ locked ──▶ archived
  │         │           │                 │
  └─────────┴───────────┴─────────────────┴──▶ cancelled ──▶ archived
```

`calculating` may return to `open`; `ready_for_review` may return to
`calculating`. Approval is one-way.

| Status | Accepts calculation | Cancellable | Final |
|---|---|---|---|
| `draft` | no | yes | no |
| `open` | yes | yes | no |
| `calculating` | yes | no | no |
| `ready_for_review` | no | yes | no |
| `approved` | no | no | **yes** |
| `locked` | no | no | **yes** |
| `cancelled` | no | no | no |
| `archived` | no | no | **yes** |

## Draft, and why it exists

`draftPeriod()` creates a period that refuses to calculate. An operator can
propose next month's boundaries, have somebody look at them, and only then let
the window start collecting money (ADR-169).

`opened_at` is `NOT NULL` in the schema, so a draft records when its window was
*proposed*, and `openDraft()` overwrites it with when it was actually opened.
The screen shows nothing in that column while the period is a draft.

## Overlap

Two live periods may not claim the same movements. Whichever calculated second
would find them already settled, so one cooperative would be paid and the other
period would look empty.

The check runs **twice**: when the window is drafted, and again when it is
opened. A period drafted last week may overlap one opened since, and the window
only starts claiming movements at opening.

**Gaps are allowed**, and are what makes the late-movement rule workable
(ADR-166): a sale that arrives after its period closed waits for the next open
window covering it, and if none exists somebody opens one.

## Cancellation

Only while the period holds no statements. A period with statements behind it
is a financial record, and cancelling it would orphan them. A reason and an
employee are both required.

## Approval

`approvePeriod()` is refused while any statement in the period is unapproved,
and it names them. Approving the period says "these are the figures for this
month"; if one cooperative's statement is still under review, that sentence is
not yet true (ADR-170).

It approves no statement itself. Each is approved individually, by the employee
who checked it.

Locking adds nothing to the arithmetic — the statements were already immutable
at approval. It records that the month is done being looked at, and it is the
state a late movement reports against.
