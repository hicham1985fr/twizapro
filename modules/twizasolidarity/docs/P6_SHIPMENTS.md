# P6 — Shipments

Module `twizasolidarity` 0.7.0 · schema 6 · 2026-08-01

---

## 1. A shipment is not stock

```
ts_stock_shipment        what a cooperative is sending, and where
ts_stock_shipment_item   what it says is in the load
```

Neither table holds a quantity any report should sum as stock. A shipment
records an **expectation** and an arrival at the door; stock exists only once a
receiving session is committed and `receipt_in` movements reach the ledger
(ADR-073).

No total is stored anywhere:

- **expected** = `SUM(ts_stock_shipment_item.expected_quantity)`;
- **received** = the sum of the receiving lines of **committed** sessions only;
- **remaining** = expected − received, never below zero.

A stored total would be a second source of truth, and the two would drift the
first time a session failed halfway.

## 2. Type

| Type | Meaning |
| --- | --- |
| `cooperative_delivery` | goods sent by a cooperative against its offers |
| `manual_expected_delivery` | an arrival recorded by hand, with no upstream document |

Three more are **named and refused**: `sales_point_transfer` (needs
goods-in-transit, ADR-060), `customer_return` and `supplier_return` (need a
returns workflow). Naming them settles the vocabulary once; refusing them stops
anything quietly using a workflow that does not exist.

## 3. Status

```
draft → expected → in_transit → arrived → receiving → partially_received
                                                    → completed
     ↘ cancelled ↘ archived
```

| Rule | Where |
| --- | --- |
| cancelled and archived can never be received | `ShipmentStatus::acceptsReceiving()` |
| completed accepts no further session | same |
| a draft cannot be received — its items may still change | same |
| items are editable only in `draft` and `expected` | `acceptsItemEditing()` |
| there is no hard delete | `ShipmentRepository` has no `delete()` |

`partially_received` and `completed` are **derived** after a commit from what
remains outstanding — `ShipmentStatus::afterCommit()` — never chosen by an
operator. `receiving` leads nowhere in the transition map: only a commit or a
cancellation moves it on.

## 4. Items

An item names an **offer**, not a product. The offer is what fixes the
economics the batch will later freeze — price, currency, supply mode — so a
line without one could not produce a batch (ADR-054). Product and combination
are read from the offer and never stored again.

Rules, all in `ReceivingValidator::validateShipmentItem()`:

- expected quantity strictly positive, and not implausibly large;
- the offer must belong to the **shipment's** cooperative — an offer from
  another one would freeze the wrong economics onto these goods;
- dates are real dates or SQL `NULL`, never `0000-00-00`;
- no edit once receiving has begun.

An item that has ever been received cannot be removed: the receiving line names
it, and the line is permanent.

## 5. The lot on the item is a claim, not a fact

`supplier_lot_reference`, `production_date` and `expiry_date` on the item are
what the cooperative **said** it was sending. What actually arrived is
snapshotted again on the receiving line, because the two are regularly
different and the batch must carry the second.

## 6. Related

- [P6_RECEIVING_SESSIONS.md](P6_RECEIVING_SESSIONS.md) — counting what arrived
- [P6_RECEIPT_COMMIT.md](P6_RECEIPT_COMMIT.md) — where stock is created
- [P6_PARTIAL_RECEIPTS.md](P6_PARTIAL_RECEIPTS.md) — several deliveries, one shipment
- ADR-073 in [DECISIONS.md](DECISIONS.md)

## P11 — shipments created by replenishment

An approved replenishment request converts into one shipment per cooperative,
in status `expected`, typed `cooperative_delivery`, destined for the request's
sales point. Its `external_reference` carries the request code.

Lot reference, production date and expiry stay **NULL**: they are facts about
goods that exist, and these do not yet (ADR-149).

From that point P6 owns it entirely. P11 never changes a shipment status, never
opens a receiving session, and never posts a movement.

`shipmentUsage()` is new in P11 and counts items, receiving sessions,
replenishment links and remainder closures.

Statuses P11 counts as expected supply: `expected`, `in_transit`, `arrived`,
`receiving`, `partially_received`. A `draft` is somebody still typing.

## P11.5 — which shipment date means what

| Status | Age measured from |
|---|---|
| `expected`, `in_transit` | `expected_at` → `shipped_at` → `created_at` |
| `arrived`, `receiving`, `partially_received` | `arrived_at` → `expected_at` → `shipped_at` → `created_at` |

`updated_at` is **never** an age reference. It records that a row changed, not
that a promise changed (ADR-151).

P11.5 adds five read-only checks on shipment date quality: missing operational
dates, arrived without an arrival date, zero-date sentinels, expected before
created, and arrived before shipped. None of them changes a shipment.
