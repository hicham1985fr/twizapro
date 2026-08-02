# P11 — Conversion to shipments

## 1. It creates a shipment. It does not create stock.

A shipment in `expected` is a row that says goods are promised. No batch, no
movement, no `stock_available`, no availability change.

Goods become stock at exactly one place, unchanged since P6: a **committed
receiving session** posting `receipt_in` (ADR-149, ADR-150).

The result says so:

```php
'stock_changed' => false, 'movement_created' => false, 'batch_created' => false,
```

## 2. One shipment per cooperative

Lines are grouped by cooperative, `ksort`ed so two runs produce the same
shipments in the same order. Each shipment goes to the request's sales point
and is typed `cooperative_delivery`.

Shipment lines copy the offer and the **approved** quantity. Supplier lot
reference, production date and expiry stay **NULL** — they are facts about
goods that exist, and these goods do not exist yet.

## 3. Atomic

One transaction for the whole conversion. A request whose lines come from two
cooperatives becomes two shipments, or none.

Half a conversion would leave one cooperative expecting an order and the other
not, under a request claiming to be converted.

## 4. Idempotent at the database level

`ts_replenishment_shipment_link` carries a UNIQUE index on the request line.
The service also refuses a line that is already linked. Both, deliberately:
the service check gives a clear message, the index makes it impossible.

| Situation | Result |
|---|---|
| Replay | `already_converted`, the same shipments |
| A line already linked | `already_linked`, nothing created |
| Not approved | `not_convertible` |

## 5. A draft cannot be converted

Converting one would send an order nobody agreed to.

## 6. What conversion also does

Marks each line `converted`, and resolves the need that started it. The
resolution names the shipment, so *"what happened to that need"* has an answer.

## Conversion, receiving, settlement

A converted request becomes an expected shipment; a received shipment becomes a
batch with a price snapshot; a sold batch becomes a settlement line at that
snapshot.

The price is fixed at **receiving**, not at conversion and not at settlement.
A request approved at one price and received at another settles at what was
received, because the batch is what records what was actually agreed for those
units (ADR-156).

## A customer return is not a supplier return (P13)

P13 handles goods coming back FROM a customer. Sending goods back TO a
cooperative is a different workflow with a different counterparty, and
`supplier_return_out` remains a reserved movement type that the ledger refuses.

A returned unit re-enters stock on a new batch carrying the original
cooperative snapshot, so it is still that cooperative's stock — but nothing in
P13 asks them to take it back or recovers money from them.
