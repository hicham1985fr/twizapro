# P9 — Integrity rules

Module `twizasolidarity` 0.9.0 · schema 9 · 2026-08-01

---

Fifty read-only checks in `ReservationIntegrityRepository`. **Zero is the
healthy answer for every one.** `SELECT` and `file_get_contents()` only; empty
before schema 9 exists.

## 1. Structure (16)

`reservation_without_cart_context` · `reservation_without_item` ·
`reservation_with_duplicate_item` · `reservation_item_without_reservation` ·
`allocation_without_item` · `allocation_without_batch` ·
`allocation_without_location` · `reservation_item_product_mismatch` ·
`reservation_item_combination_mismatch` · `reservation_item_quantity_mismatch` ·
`reservation_item_quantities_do_not_add_up` ·
`allocation_sum_differs_from_reserved` · `allocation_non_positive_quantity` ·
`reservation_duplicate_idempotency_key` ·
`duplicate_holding_reservation_per_context` · `orphan_allocation`

`reserved + unreserved = requested`, always, and the allocations must add to
what the line says it holds. Two contexts each holding a live reservation would
double-count stock.

## 2. The arithmetic (2)

| Key | Fails when |
|---|---|
| **`batch_location_over_reserved`** | live allocations exceed the ledger balance for a batch and location |
| `stale_quote_difference` | an ordered context has no reservation recorded |

**The first one is the phase.** If it fires, two customers have been promised
the same jar and everything else here is detail. It answers three of the
brief's checks at once — over-reserved, negative free-to-reserve, and two
reservations exceeding the balance are one condition seen three ways, and
reporting it once beats three checks that always fire together.

## 3. Lifecycle (10)

`active_reservation_past_expiry` · `terminal_reservation_still_counted` ·
`confirmed_reservation_without_order_context` ·
`reservation_order_context_missing` ·
`holding_reservation_under_consumed_context` ·
`order_context_without_confirmed_reservation` ·
`active_reservation_older_than_threshold` · `confirmed_reservation_released` ·
`invalid_release_reason` · `released_on_known_order_failure`

`active_reservation_past_expiry` is a **warning**: correctness never depended
on the expiry command, so this means the screens and the arithmetic disagree —
not that stock is wrongly held (ADR-123).

`terminal_reservation_still_counted` is an **error**: a released or expired
reservation still counted as holding would make the free-stock sum wrong.

## 4. Vocabulary and policy (14)

`reservation_invalid_status` · **`reservation_consumed_without_fulfillment`** ·
`reservation_invalid_actor` · `reservation_missing_policy_version` ·
`allocation_duplicate_rank` · `allocation_invalid_reason` ·
`reservation_item_invalid_result` · `allocation_batch_ineligible` ·
`allocation_location_inactive` · `allocation_sales_point_inactive` ·
`allocation_outside_requested_sales_point` · `test_reservation_present` ·
`reservation_stores_personal_data` · `reservation_plaintext_token`

`reservation_consumed_without_fulfillment` fails if a reservation is marked
`consumed` with no completed fulfilment behind it. It said « if anything ever
writes `consumed` » until P10 made consumption the ordinary end of a
reservation, at which point it reported every successful counter sale.
That word means stock has left the ledger (ADR-118).

The three eligibility checks are **warnings by design**. A batch blocked after
a reservation was confirmed is a real operational event, and P9 deliberately
does not reallocate — it must be visible rather than silently corrected
(ADR-125).

`reservation_stores_personal_data` checks by **column name**, because the
realistic failure is somebody adding a `phone` column in good faith.

## 5. The boundary (8)

Source scanning, because the risk is not today's code — it is the change that
makes a reservation quietly start moving stock.

| Key | Fails when a P9 file… |
|---|---|
| `reservation_creates_stock_movement` | writes a ledger movement |
| `reservation_creates_sale_out` | mentions `sale_out` |
| `reservation_writes_stock_available` | writes to `stock_available` |
| `reservation_registers_hook` | registers a hook of its own |
| `reservation_front_office_output` | renders to the storefront |
| `reservation_defines_fulfilment_entity` | declares P10's vocabulary |
| `quickorder_baseline_changed` | Quick Order is not 1.4.2 |
| `reservation_service_unavailable` | the service cannot be loaded |

The movement scan allows **reading** `ts_stock_movement` — computing a balance
requires it — and refuses **writing** one. Comments are stripped by tokeniser
first, so a file explaining why it writes no movement is not reported for
writing one.
