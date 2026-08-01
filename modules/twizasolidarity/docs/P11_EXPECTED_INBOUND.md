# P11 — Expected inbound and stale supply

## 1. Which shipments count

`expected` · `in_transit` · `arrived` · `receiving` · `partially_received`

`draft` is absent because nobody has committed to it — it is somebody still
typing. `completed`, `cancelled` and `archived` are absent because they are
over.

## 2. Remaining per line

```
remaining = expected_quantity − committed received − explicitly closed remainder
```

**`received_quantity`, exactly as P6's own `outstandingQuantity()` computes
it.** Not accepted + quarantined: goods that arrived and were rejected *did*
arrive, and whether the cooperative re-sends them is a new conversation. A
different measure here would make P6 and P11 report different outstanding
figures for one shipment — two opinions about the same fact.

Never negative. Over-receiving is a receiving problem with its own diagnostic;
it must not read here as negative supply and quietly inflate a need.

## 3. Stale

```
EXPECTED_INBOUND_STALE_DAYS_V1 = 30
```

A shipment whose row has not been touched for longer than the threshold stops
counting as supply. It is reported **separately**, never dropped.

A shipment promised two months ago that never arrived is not supply. Counting
it forever is how a shop convinces itself goods are coming that nobody is
sending — so it does not order, and then it has nothing, and the cooperative
that could have supplied it was never asked (ADR-143).

It is a **named policy constant**, not a number buried in a query, so changing
it is a decision somebody makes rather than an edit somebody makes.

## 4. What it is not

An expected shipment is **not stock**. It does not raise availability, it does
not appear in the ledger, and it cannot be sold. It is a row that says goods
are promised (ADR-149).

---

## P11.5 — corrected: age comes from operational dates

The staleness rule above stands. **How age is measured has changed.**

P11 measured it by `updated_at`, so editing a note refreshed a stale promise.
Reproduced live, fixed, and closed — see `P11_5_EXPECTED_INBOUND_AGE.md`
(ADR-151).

Age now comes from `expected_at`, `shipped_at` or `arrived_at`, by a precedence
that depends on the shipment's status. `updated_at` is displayed for audit and
used for nothing.

The threshold is unchanged at 30 days and is **inclusive**. A future date is
`future` rather than stale, and reports `days_until_expected`.
