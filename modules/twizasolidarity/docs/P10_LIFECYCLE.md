# P10 — Lifecycle

## 1. Ready is not consumed

A prepared order is still TWIZA's stock. It is on a shelf, it can be counted,
and if the customer never comes it is still there.

Posting `sale_out` when an order is marked ready would mean the ledger says a
jar left the building while the jar is visibly in the back room (ADR-131).

`FulfillmentLifecycleService` never names `sale_out`, never references
`SaleOutPolicy`, and never reaches for `StockLedgerService`. Tests assert all
three.

## 2. The three paths

| Type | Path |
|---|---|
| `immediate_store` | `planned → completed` (handover) |
| `store_pickup` | `planned → preparing → ready → completed` (pickup) |
| `home_delivery_preparation` | `planned → preparing → ready → completed` (dispatch) |

Only the counter sale may complete directly — it has nothing to assemble. A
pickup that skipped `preparing` and `ready` would mean stock left the shelf
without anybody having put the order together.

## 3. `completed` for home delivery means DISPATCHED

Not delivered. P10 has no delivery confirmation, and pretending otherwise
would put a claim in the ledger that nobody in TWIZA is in a position to make
(ADR-135).

## 4. Marking ready is idempotent

Marking a ready order ready again reports `already_ready` and succeeds. A
retrying operator should not see red for repeating themselves.

## 5. Cancellation — a documented limitation

Cancelling a fulfillment **does not release the reservation.**

Releasing a confirmed reservation takes back stock the customer has been told
is theirs, and that decision belongs to an order-cancellation workflow P10
does not have (ADR-138).

So the service returns:

```php
'reservation_still_confirmed' => true,
'reservation_note' => 'The confirmed reservation still holds the stock. …'
```

and the Back Office prints that as a warning. An operator who cancels a
fulfillment reasonably assumes the stock came back. **It did not**, and the
screen says so rather than leaving them to find out.

Cancellation is refused outright if any movement exists — whatever the status
column says. The ledger is the authority.

## 6. Cancellation after `sale_out`

Refused. That is a return or a compensation, and neither exists in P10.
Posting the reverse here would put stock back on a shelf that nobody has
physically put anything back on.
