# P6 — Integrity Rules

Module `twizasolidarity` 0.7.0 · schema 6 · 2026-08-01

---

## 1. Forty-nine read-only checks

SELECT only. Nothing here repairs anything: a committed receipt is history, and
a mistake in it is corrected by a compensating ledger movement, not by
rewriting what was counted (ADR-084).

They fall into five groups. The last one matters most — it is the only thing
that can catch a commit which half-happened, or data changed underneath the
application.

## 2. Shipment shape

| Key | Detects |
| --- | --- |
| `receiving_shipment_without_cooperative` | a shipment whose cooperative is gone |
| `receiving_shipment_without_point` | a shipment whose destination is gone |
| `receiving_item_without_offer` | an item whose offer is gone |
| `receiving_item_offer_cooperative_mismatch` | an offer belonging to another cooperative |
| `receiving_item_non_positive_quantity` | an expected quantity of zero or less |
| `receiving_shipment_status_without_session` | `receiving` status with no active session |
| `receiving_shipment_completed_with_outstanding` | completed while quantity remains |
| `receiving_shipment_partial_without_remainder` | partially received with nothing left |
| `receiving_orphan_shipment_item` | an item whose shipment is gone |

## 3. Session shape

| Key | Detects |
| --- | --- |
| `receiving_multiple_active_sessions` | two people counting the same lorry |
| `receiving_session_destination_mismatch` | a session at a different point than its shipment |
| `receiving_committed_without_inspection` | **the rule the phase turns on** |
| `receiving_committed_without_movements` | committed, but the ledger never heard |
| `receiving_orphan_session` | a session whose shipment is gone |

## 4. Line arithmetic

| Key | Detects |
| --- | --- |
| `receiving_line_disposition_mismatch` | accepted + quarantined + rejected ≠ received |
| `receiving_line_shortage_excess_wrong` | a stored shortage or excess that was not derived |
| `receiving_line_negative_quantity` | a negative quantity — only possible if the schema was altered |
| `receiving_accepted_without_location` | accepted goods with nowhere to go |
| `receiving_quarantined_without_location` | held goods with nowhere to go |
| `receiving_accepted_location_wrong_type` | accepted into quarantine, display, damaged … |
| `receiving_quarantine_location_wrong_type` | held in a sellable location |
| `receiving_location_point_mismatch` | goods put away at a different sales point |
| `receiving_cumulative_exceeds_expected` | more received across sessions than expected, with no reason |
| `receiving_line_without_item` / `receiving_orphan_line` | a line whose item or session is gone |
| `receiving_intended_null_as_zero` | a NULL that became `0` or `0000-00-00` |

## 5. Inspection agreement

| Key | Detects |
| --- | --- |
| `receiving_inspection_decision_mismatch` | a decision that contradicts the quantities |
| `receiving_inspection_without_employee` | a completed inspection naming nobody |
| `receiving_critical_finding_fully_accepted` | a critical finding with everything accepted |
| `receiving_expired_accepted` | expired goods shelved |
| `receiving_finding_invalid_vocabulary` | a code or severity outside the closed lists |
| `receiving_inspection_invalid_vocabulary` | an unknown status or decision |
| `receiving_orphan_finding` / `receiving_orphan_inspection` | a finding or inspection whose parent is gone |

## 6. Ledger correspondence

| Key | Detects |
| --- | --- |
| `receiving_duplicate_receipt_key` | a duplicate idempotency key — the index should forbid it |
| `receiving_receipt_wrong_sign` | a receipt that is not positive |
| `receiving_receipt_without_reference` | a receipt not referenced as receiving, or naming no line |
| `receiving_receipt_location_mismatch` | a movement that landed where the line did not say |
| `receiving_receipt_batch_missing` | a receipt whose batch is gone |
| `receiving_receipt_batch_snapshot_mismatch` | a batch that froze another offer's economics |
| `receiving_dispositions_share_batch` | accepted and quarantined in one batch |
| `receiving_rejected_created_stock` | a wholly rejected line that nevertheless created stock |
| `receiving_duplicate_batch_for_disposition` | two batches for one line and disposition |
| `receiving_opening_with_receiving_reference` | an opening pretending to be a receipt |
| `receiving_committed_line_altered` | a committed line whose movements no longer match it |

## 7. Guards and fixtures

`receiving_usage_guard_not_registered` asserts the guards themselves, not the
data: a registration silently removed from `cooperativeUsage()`,
`offerUsage()`, `salesPointUsage()` or `locationUsage()` breaks nothing until
something is destroyed.

`receiving_shipment_test_fixture`, `receiving_session_test_fixture` and
`receiving_line_test_fixture` report leftover `TEST-` records as warnings.

## 8. Proven to fire

Sixteen were driven against injected defects on live fixtures — quiet, firing,
quiet again once the injection was undone. A check that never matches anything
passes silently forever, which is worth less than no check at all.

The health page now runs **179** checks in total.

## 9. Related

- [DIAGNOSTICS.md](DIAGNOSTICS.md) — the whole health page
- [P5_INTEGRITY_RULES.md](P5_INTEGRITY_RULES.md) — the ledger's own checks

---

## 10. What P7A adds alongside these

P7A does not change any check here. It adds twenty-eight of its own, and three
of them read the same data from the other direction:

- `availability_quarantine_batch_in_sellable_location` — a batch P6 blocked,
  now sitting somewhere it could be sold from;
- `availability_open_batch_in_quarantine_location` — the mirror image;
- `availability_sellable_location_expired_batch` — stock P6 accepted that has
  since passed its expiry, still on a sellable shelf.

None of them repairs anything, and none of them changes what P6 recorded. A
committed receipt stays exactly as it was; what changes is only whether the
resulting stock counts as sellable today.

See [P7A_AVAILABILITY_POLICY.md](P7A_AVAILABILITY_POLICY.md).
