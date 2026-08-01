# P11 — Reconciliation

`ReplenishmentReconciliationService`

## 1. It never decides

It will **not** approve, pick a cooperative, change a quantity, create stock,
receive a shipment, or pay anybody. Every one of those is a judgement somebody
has to make and sign their name to (ADR-144, ADR-145).

`repair()` returns four zero fields so a caller can assert it rather than trust
it:

```php
'approvals_made' => 0, 'cooperatives_selected' => 0,
'quantities_changed' => 0, 'shipments_created' => 0,
```

## 2. Twenty-two detections

Policies with an invalid product, combination or point · duplicate active
policy · target not above reorder · need arithmetic mismatch · need unresolved
after conversion · line without request · approved line without offer · invalid
approved quantity · offer no longer eligible · cooperative no longer eligible ·
quote differing from the current offer · request converted twice · line linked
twice · shipment quantity differing from approved · converted without shipment ·
replenishment shipment without a link · stale inbound counted · closed
remainder overstated · approved request whose need is now zero · cancelled
request with an active shipment · partial conversion not recorded.

`detect()` is **SELECT only** and always safe to run. It is called by a screen
somebody opened because they were already worried.

## 3. Two repairs, both bookkeeping

**Resolve a need whose line is already linked.** The link proves it; recording
that is not a decision.

**Advance a request whose every line is linked.** The shape a crash between
`COMMIT` and the next statement would leave.

Neither writes a movement, and neither runs when the evidence is incomplete.
