# P6 — Quality Inspection

Module `twizasolidarity` 0.7.0 · schema 6 · 2026-08-01

---

## 1. One inspection per line

Quality is decided per product per arrival, so an inspection belongs to a
**receiving line**, not to a shipment: one line failing must not condemn the
rest of the load. The index on `id_ts_receiving_line` is UNIQUE — a line with
two inspections has two verdicts, and the commit would have to guess which one
counts.

```
pending → in_progress → completed
       ↘ cancelled
```

`completed` leads nowhere: a completed inspection does not reopen.

## 2. The decision must describe the quantities

This is the rule the phase turns on (ADR-080). An inspector who writes
"accept" while the line quarantines half the load has described two different
arrivals, and one of them is wrong.

| Decision | Holds when |
| --- | --- |
| `accept` | accepted = received |
| `quarantine` | quarantined = received |
| `reject` | rejected = received |
| `partial_accept` | more than one disposition, or accepted < received |

Enforced in one place — `InspectionDecision::matchesQuantities()` — so the
service, the validator and the diagnostics all reach the same verdict from the
same code.

The Back Office **suggests** the decision the recorded quantities imply
(`impliedBy()`), and the service still refuses one that contradicts them.
Suggesting is not deciding.

A completed inspection must name the employee who carried it out.

## 3. Findings

A closed list of ten codes. Free text lives in the description, but the code is
fixed, because a finding that cannot be counted cannot be acted on: "how often
does this cooperative send damaged packaging" is a question a free-text column
can never answer.

```
packaging_damaged   quantity_mismatch   wrong_product     wrong_combination
visible_damage      missing_label       expired           near_expiry
document_missing    other
```

`other` exists so nothing has to be forced into the wrong code — and it
**requires a description**, so it cannot become the default.

`quantity_affected` is NULL for findings that describe the consignment rather
than a quantity of goods: a missing document affects no units. When present it
may not exceed what was received.

Severity: `info`, `minor`, `major`, `critical`.

## 4. The critical rule

**A critical finding cannot sit alongside full acceptance.** P6 takes the
recommended position and refuses the combination outright rather than
implementing an override policy nobody has agreed yet (ADR-081).

The same finding is perfectly sound when the affected quantity was quarantined
or refused — which is the point: the finding is not the problem, accepting
everything despite it is.

## 5. What P6 deliberately does not do

- **No certification or badge verification.** A cooperative's paperwork is not
  checked here, automatically or otherwise.
- **No document OCR**, and no image recognition.
- **No file uploads or photos.** Evidence lives in `notes_internal` for now;
  attachments need a safe upload subsystem, and reusing an insecure upload path
  from an unrelated module would be worse than having none (P6.19).
- **No base64 images in the database.**

## 6. Verified live

```
findings   packaging_damaged / major / 2 units
           missing_label / minor / 1 unit
decision   partial_accept                    accepted
           accept, against 7/2/1             refused —
             "The decision "accept" does not describe the recorded quantities
              (received 10: 7 accepted, 2 quarantined, 1 rejected)."
```

## 6b. Quarantine and availability (P7A)

The quarantine decision is now enforced where it matters. A quarantined
quantity is excluded from `sellable_candidate` twice over — by its location
type and by its batch status — and is reported under
`quarantined_on_hand` so the goods remain visible rather than vanishing.

That is the payoff for splitting the batch at commit (ADR-075). Had accepted
and quarantined shared one batch, no availability policy could have separated
them afterwards: one batch cannot be both `open` and `blocked`, and the
inspector's decision would have become unenforceable at exactly the moment it
mattered.

`availability_open_batch_in_quarantine_location` and
`availability_quarantine_batch_in_sellable_location` watch for the two ways
that separation could be undone by hand.

## 7. Related

- [P6_RECEIVING_SESSIONS.md](P6_RECEIVING_SESSIONS.md) — the line being inspected
- [P6_RECEIPT_COMMIT.md](P6_RECEIPT_COMMIT.md) — which refuses to commit without a completed inspection
- ADR-080, ADR-081 in [DECISIONS.md](DECISIONS.md)
