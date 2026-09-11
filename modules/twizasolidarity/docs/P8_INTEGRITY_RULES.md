# P8 — Integrity rules

Module `twizasolidarity` 0.8.0 · schema 7 · 2026-08-01

---

Forty-five read-only checks, in `CartContextIntegrityRepository`. **Zero is the
healthy answer for every one**, and each names what it found.

`SELECT` and `file_get_contents()` only. Before schema 7 exists the whole set
returns empty rather than forty-five errors about missing tables.

## 1. Structure and lifecycle (1–15)

| # | Key | Fails when |
|---|---|---|
| 1 | `cart_context_without_plan` | a context has no item plan |
| 2 | `cart_context_with_duplicate_line` | a basket holds the same article twice — both lines would allocate the same units |
| 2b | `cart_context_over_basket_cap` | more lines than `CartPlanService::MAX_BASKET_LINES`, so something wrote plans directly (warning) |
| 3 | `cart_item_plan_without_context` | a plan's context is gone |
| 4 | `cart_context_duplicate_token_hash` | two contexts share a token hash |
| 5 | `cart_context_token_hash_malformed` | a hash is not 64 hex characters |
| 6 | `cart_context_expired_but_active` | past expiry and still live — housekeeping has not run |
| 7 | `cart_context_consumed_without_order_context` | spent, but no order claims it |
| 8 | `order_context_without_consumed_context` | bound, but the context still looks live |
| 9 | `cart_context_attached_to_many_orders` | the unique key was dropped |
| 10 | `order_attached_to_many_contexts` | likewise |
| 11 | `order_context_missing_order` | the order it names is gone |
| 12 | `order_context_missing_cart` | the cart it names is gone |
| 13 | `order_context_cart_differs_from_order` | the order came from another cart |
| 14 | `order_context_invalid_attachment_status` | an unknown status |
| 15 | `cart_context_submitted_never_attached` | submitted an hour ago and unresolved |

Checks 4, 9 and 10 exist even though unique keys should make them impossible —
so that a future migration dropping a key is noticed rather than discovered.

Checks 7 and 8 are the two halves of a torn attachment. The transaction should
prevent both, which is exactly why a non-zero count is a real finding.

## 2. Closed vocabularies (16–29)

| # | Key | Fails when |
|---|---|---|
| 16 | `cart_context_invalid_status` | outside `CartContextStatus` |
| 17 | `cart_context_invalid_sales_channel` | outside `SalesChannel::all()` |
| 18 | `cart_context_unsupported_sales_channel` | declared but not operational |
| 19 | `cart_context_invalid_fulfillment_mode` | outside `FulfillmentMode` |
| 20 | `cart_context_invalid_fulfillment_policy` | outside `FulfillmentPolicy` |
| 21 | `cart_context_unsupported_fulfillment_policy` | a policy nothing implements |
| 22 | `kiosk_context_without_device` | a kiosk sale nobody can trace to a machine |
| 23 | `cart_context_missing_policy_version` | a quote with no policy version |
| 24 | `cart_item_plan_marked_delivery_promise` | **a quote calling itself a promise** |
| 25 | `cart_item_plan_non_positive_quantity` | zero or negative |
| 26 | `cart_item_plan_payload_hash_malformed` | not 64 hex characters |
| 27 | `attachment_failure_invalid_code` | outside `AttachmentFailure` |
| 28 | `cart_item_plan_null_attribute_sentinel` | NULL where 0 is the sentinel |
| 29 | `cart_context_zero_date_sentinel` | `0000-00-00` instead of an instant |

Checks 18 and 21 are the interesting pair: a value can be perfectly valid and
still be something the code cannot honour. Storing one produces a context that
could never be consumed.

Check 24 matters most. A preparation range is not a delivery promise
(ADR-092b), and this is the check that keeps saying so.

## 3. Does the plan describe the order? (30–37)

| # | Key | Fails when |
|---|---|---|
| 30 | `order_context_product_mismatch` | attached order, different product |
| 31 | `order_context_combination_mismatch` | different combination |
| 32 | `order_context_quantity_mismatch` | different quantity |
| 33 | `order_context_line_count_mismatch` | more than one line |
| 34 | `cart_item_plan_payload_hash_mismatch` | **the stored plan was edited after quoting** |
| 35 | `order_context_snapshot_drift` | the copy drifted from the context |
| 36 | `token_replay_suspected` | one context, repeated reuse failures |
| 37 | `attachment_failures_recorded` | any non-benign failure |

Check 34 is the expensive one: it recomputes every stored payload hash from our
own rows, through the same builder that produced it. It is bounded to the most
recent 500 plans, and the bound is stated rather than hidden.

Check 37 deliberately **excludes** `token_missing`. Almost every order on this
shop is placed by someone who never saw a quote; counting those alongside real
refusals would bury every genuine signal under ordinary business.

## 4. Privacy and fixtures (38–40)

| # | Key | Fails when |
|---|---|---|
| 38 | `token_material_too_long_for_fingerprint` | more than 16 characters in the fingerprint column |
| 39 | `context_stores_personal_data` | a personal-data column exists, by name |
| 40 | `test_context_present` | a `TEST-` kiosk device remains |

## 5. The boundary (41–45)

Source scanning, not data checking, because the risk is not what the code does
today — it is the change six months from now that makes P8 quietly start moving
stock (ADR-102).

| # | Key | Fails when a P8 file… |
|---|---|---|
| 41 | `cart_context_writes_stock_available` | writes to `stock_available` |
| 42 | `cart_context_defines_reservation` | defines a Reservation or Allocation |
| 43 | `cart_context_touches_stock_ledger` | touches movements, batches or the ledger service |
| 44 | `cart_context_creates_sale_out` | mentions `sale_out` |
| 45 | `cart_context_front_office_output` | renders to the front office |

Scanned **by directory**, so a file added tomorrow is covered without anyone
registering it. Comments are stripped by tokeniser first, so a file that
*explains* why it does not write to `stock_available` is not reported for
writing to it.

---

## P8.5 — transport and submission checks (46–63)

Eighteen more, most of them pointed at one question: **is anything still using
the cookie?** A deprecated transport nobody counts is one nobody ever removes.

| # | Key | Fails when |
|---|---|---|
| 46 | `token_transport_legacy_cookie_used` | an order attached through the deprecated transport |
| 47 | `token_transport_invalid` | a transport outside the closed list |
| 48 | `token_transport_missing_evidence` | a binding with no transport recorded |
| 49 | `token_cookie_post_mismatch` | the POST and cookie disagreed (the POST won) |
| 50 | `contract_required_without_token` | a contract page submitted with no plan |
| 51 | `quickorder_extension_point_unavailable` | quickorder no longer dispatches the event |
| 52 | `quickorder_version_unexpected` | quickorder is not 1.4.2 |
| 53 | `contract_listener_unavailable` | the contract block is missing |
| 54 | `verification_run_left_open` | an interrupted harness run |
| 55 | `verification_orders_present` | `TS-VERIFY-%` orders exist in the shop |
| 56 | `contract_entry_point_enabled` | the entry point is switched on (informational) |
| 57 | `contract_required_without_entry_point` | enforcement on while nothing issues tokens |
| 58 | `token_plaintext_in_failure_log` | 64 hex characters in a failure detail |
| 59 | `harness_uses_generic_purge` | the harness reaches for a generic purge helper |
| 60 | `multiple_contexts_per_session_informational` | never — it exists to say multi-tab is normal |
| 61 | `order_context_transport_not_post` | a binding not made through the POST field |
| 62 | `prevalidation_hook_unavailable` | quickorder exposes no pre-validation hook |
| 63 | `front_office_beyond_contract_block` | a storefront template other than the contract block |

Check 55 asks the **data**, not the ledger, so a deleted ledger file cannot hide
leftover rows. Check 60 is deliberately always zero: several live contexts at
once is exactly what multi-tab looks like, and somebody reading a context list
needs to know that before they go looking for a bug.

Checks 46–49 are **warnings**, not errors. The cookie still working is the
intended state during the migration; what would be an error is it working
*unnoticed*.

Total across the module: **287** read-only checks.
