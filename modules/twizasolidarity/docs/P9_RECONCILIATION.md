# P9 — Reconciliation

Module `twizasolidarity` 0.9.0 · 2026-08-01

---

## 1. What P9 ships

The **detection** half, in full: fifty read-only diagnostics covering every
inconsistency the brief lists, from a reservation with no context to a batch
reserved beyond its ledger balance.

Safe automated repair is **not** shipped, and the reasoning is the same one
ADR-110 set out for order-context reconciliation: a repair that guesses is
worse than a report that does not.

## 2. The three repairs the brief permits, assessed

| Repair | Status |
|---|---|
| Expire past-due active reservations | **shipped** — `cli/reservations-expire.php`, idempotent, no movement |
| Release a known failed pre-order reservation | **shipped in the live path** — the attachment failure releases it immediately with a typed reason (ADR-121) |
| Confirm an exact unambiguous OrderContext match | **not shipped** |

The third is the one worth explaining. Confirming a reservation binds stock to
an order; doing it automatically on a *match* means deciding that a reservation
and an order belong together on the strength of them looking alike. Where the
live path can confirm, it already does — under lock, in the same request, with
the token in hand. Anything left over is exactly the ambiguous case, and that
is the case automation must not touch.

## 3. What the diagnostics detect

All twelve conditions the brief lists have a check:

1. active with expired time → `active_reservation_past_expiry`
2. active under a failed/consumed context → `holding_reservation_under_consumed_context`
3. order exists, not confirmed → `order_context_without_confirmed_reservation`
4. confirmed without order context → `confirmed_reservation_without_order_context`
5. order context without reservation → `stale_quote_difference`
6. allocations do not sum → `allocation_sum_differs_from_reserved`
7. allocation to a missing batch/location → `allocation_without_batch`, `allocation_without_location`
8. allocation to an ineligible batch → `allocation_batch_ineligible`
9. duplicate active per context → `duplicate_holding_reservation_per_context`
10. over-booked batch → **`batch_location_over_reserved`**
11. terminal still counted → `terminal_reservation_still_counted`
12. failure without release → `released_on_known_order_failure` (the healthy signal)

## 4. What no repair may ever do

Allocate stock · create a `sale_out` · change a product quantity · delete an
order · merge duplicates · guess which order a reservation belongs to.

## 5. Where to look

Back Office → Stock ledger → diagnostics, and
`cli/reservations-expire.php --dry-run` for the expiry picture without writing.

## P10 — a second reconciliation service

`FulfillmentReconciliationService` covers the fulfillment layer with sixteen
detections and two safe repairs. It follows the same discipline as this one:
`detect()` is SELECT only, and `repair()` never guesses.

The two services overlap deliberately at one point:
`confirmed_reservation_without_fulfillment` is reported by both, from the two
sides. A reservation with no plan is a P9 dangling claim and a P10 missing
plan, and an operator should find it whichever screen they opened.

See `P10_RECONCILIATION.md`.
