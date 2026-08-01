# Integration contract — `quickorder` ↔ `twizasolidarity`

> Audited from source on 2026-07-31. **`quickorder` was not modified.**

---

## 1. The module as it exists today

| Item | Value |
| --- | --- |
| Name / path | `quickorder` — `modules/quickorder/` |
| Version | **1.4.1** (`quickorder.php:30`); DB says 1.4.1, active |
| Entry class | `QuickOrder extends PaymentModule` (`quickorder.php:19`) |
| Registered hooks | `displayProductAdditionalInfo`, `paymentOptions`, `displayHeader`, `actionOrderGridDefinitionModifier`, `actionOrderGridQueryBuilderModifier` |
| Front controllers | `controllers/front/submit.php` (`$ajax = true`), `controllers/front/success.php` |
| Admin controllers | **None.** Configuration through `getContent()` + `HelperForm` |
| AJAX endpoint | `index.php?fc=module&module=quickorder&controller=submit` (built explicitly to bypass friendly-URL/domain mismatches — `quickorder.php:196-197`) |
| Templates | `views/templates/hook/quickorder_form.tpl`, `views/templates/front/success.tpl` |
| JavaScript | `views/js/quickorder-catalog.js` (replaces catalog cart buttons); the form JS is inline in the TPL |
| CSS | `quickorder-form.css`, `quickorder-hide-cart.css` |
| Extra surface | `kiosk/index.php` + `kiosk/poll.php` — a **display wall** for the confirmation team, token-authenticated, own `qb0j_qo_notifications` table (540 rows) |
| Config keys | `QUICKORDER_DEFAULT_OS` (= 13), `QUICKORDER_REPLACE_CART` (= **1**), `QUICKORDER_CUSTOMER_GROUP`, `QUICKORDER_KIOSK_TOKEN` |

Because `QUICKORDER_REPLACE_CART = 1`, the native Add-to-Cart is hidden site-wide and quick order
is **the** buying path. This is the flow TWIZA must integrate with.

### How each concern is handled

| Concern | Implementation | Notes |
| --- | --- | --- |
| **Cart** | `new Cart()` + `$cart->updateQty()` — `submit.php:558-619` | Core API. Currency guarded; carrier picked from `PS_CARRIER_DEFAULT` then overwritten by `simulateCarriersOutput()[0]` |
| **Customer** | `getOrCreateCustomer()` — `submit.php:327` | **Regular customer, not guest.** Identity = phone digits → synthetic email `qo<digits>@<shop-domain>`. Existing customers are updated and force-joined to the `ClientQO` group |
| **Address** | `createAddress()` — `submit.php:435` | One reusable address per customer with alias containing `Quick Order`; updated in place on each order. `postcode = '00000'`, country = `PS_COUNTRY_DEFAULT`. Falls back to a sanitised address if `add()` fails |
| **Carrier** | `PS_CARRIER_DEFAULT`, then first result of `simulateCarriersOutput()` | Exceptions swallowed — keeps default |
| **Payment** | `paymentOptions` returns `[]`; payment name is the literal string `'Quick Order (COD)'` passed to `validateOrder()` | No payment module selection UI |
| **Order** | `$this->module->validateOrder(...)` — `submit.php:765` | **Core API**, correct. Status from `QUICKORDER_DEFAULT_OS` |
| **Discounts** | `applyPackDiscount()` reads `landingpagecod` pack config server-side and creates a 15-minute single-use `CartRule` | Client values explicitly ignored — good |
| **Order metadata** | `attachOrderNote()` writes free text into `orders.note` via a direct `Db::update()` | The **only** metadata channel today, and it is unstructured |
| **Kiosk notify** | `INSERT IGNORE` into `qo_notifications` after the order | Non-fatal on failure |

### Validation, security, error handling

- **Validation** (`validateInput()`, `validateProduct()`): full name / phone / address / qty required;
  qty 1–99; phone ≥ 8 digits; address ≥ 5 chars; product active; combination belongs to the
  product; stock checked via `StockAvailable::getQuantityAvailableByProduct()`.
- **CSRF**: `Tools::getToken(false)` compared in `postProcess()` (`submit.php:55-58`). This is the
  non-session-bound token (`false` = not per-customer), so it is a weak guard — but it exists.
- **Errors**: everything wrapped in `try/catch(\Throwable|Exception)`; logged with
  `PrestaShopLogger`; response is always HTTP 200 JSON via `ajaxResponse()` + `die()`.
- **Core APIs vs direct SQL**: predominantly Core APIs (`Cart`, `Customer`, `Address`, `CartRule`,
  `validateOrder`). Direct SQL only for reads and for two writes: `orders.note` and
  `qo_notifications`. Acceptable.

### Behaviour on repeat / failure — the two gaps

**Duplicate submission.** There is **no idempotency key and no in-flight guard.** Two rapid POSTs
of the same form produce two customers-lookups → same customer → **two carts → two orders**. The
`UNIQUE KEY uq_order` on `qo_notifications` deduplicates only the kiosk notification, not the
order. Any stock reservation TWIZA adds must therefore be *idempotent by token*, not by cart.

**Failed order creation.** No transaction, no rollback. If `validateOrder()` throws, the customer,
the address, the cart, the cart rule and the `PS_MAIL_METHOD` restore all remain — the first four
are orphaned. Consequence for TWIZA: **a reservation must never be consumed except inside
`actionValidateOrder`, and must be independently expirable.**

**Global side effect.** `submit.php:761-778` sets `Configuration::updateValue('PS_MAIL_METHOD', 3)`
for the duration of `validateOrder()` and restores it in `finally`. This is a **global, not
request-scoped** setting: any concurrent request sending mail during that window silently loses it.
Not TWIZA's to fix in V1, but it must be recorded (risk R4).

### Capability answers

| Question | Answer |
| --- | --- |
| Supports pickup without an address? | **No.** Address is mandatory and hard-validated (≥5 chars) |
| Supports ordering from within a sales point? | **No.** No channel, no sales point, no device concept |
| Supports a cart with mixed delivery dates? | **No.** Strictly **one product line per order** (`id_product` + `quantity`) |
| Supports partial order / backorder? | **No.** Refuses when `StockAvailable < qty` unless the product allows OOS |
| Can metadata be attached to cart or order? | **Only** as free text in `orders.note`. No structured channel |
| Are there events/hooks TWIZA can use? | Yes — the **core** hooks fired by `PaymentModule::validateOrder()`: `actionValidateOrder`, `actionOrderStatusUpdate`, `actionOrderStatusPostUpdate`, `actionPaymentConfirmation`. Confirmed live: `whatsappalarm` already listens on `actionValidateOrder` |
| Does it need custom hooks? | **No custom hook is strictly required** if the plan-token approach is used. One small change is needed to *forward* the token (see §4) |
| Minimum data for an order | full name, phone (≥8 digits), address (≥5 chars), quantity ≥1, `id_product`, plus `id_product_attribute` when the product has combinations |

---

## 2. Current order-creation sequence (as-is)

```
Customer                Browser/TPL            submit.php                    PrestaShop core
   │                        │                       │                              │
   │─ fills form ──────────►│                       │                              │
   │                        │                       │                              │
   │                        │─ POST ajax=1 ────────►│                              │
   │                        │  submitQuickOrder     │                              │
   │                        │  full_name, phone,    │ init(): ob_start,            │
   │                        │  address, city, qty,  │  parent::init(), POST check  │
   │                        │  id_product, group[], │                              │
   │                        │  token                │ postProcess():               │
   │                        │                       │  token === Tools::getToken   │
   │                        │                       │                              │
   │                        │                       │ validateInput()              │
   │                        │                       │ resolveIPAFromGroups() ─SQL─►│
   │                        │                       │ validateProduct() ──────────►│ StockAvailable
   │                        │                       │                              │
   │                        │                       │ getOrCreateCustomer() ──────►│ Customer::add/update
   │                        │                       │ createAddress() ────────────►│ Address::add/update
   │                        │                       │ buildCart() ────────────────►│ Cart::add + updateQty
   │                        │                       │   simulateCarriersOutput()   │
   │                        │                       │   applyPackDiscount() ──────►│ CartRule::add
   │                        │                       │                              │
   │                        │                       │ placeOrder():                │
   │                        │                       │   PS_MAIL_METHOD := 3        │
   │                        │                       │   validateOrder() ──────────►│ Order::add
   │                        │                       │                              │  ├─ hook actionValidateOrder ◄── whatsappalarm
   │                        │                       │                              │  ├─ StockAvailable decrement
   │                        │                       │                              │  ├─ OrderHistory → status 13
   │                        │                       │                              │  └─ hook actionOrderStatusPostUpdate
   │                        │                       │   PS_MAIL_METHOD restored    │
   │                        │                       │                              │
   │                        │                       │ attachOrderNote() ──SQL────►│ orders.note
   │                        │                       │ INSERT qo_notifications      │
   │                        │◄─ JSON {success,──────│                              │
   │                        │   order_id, reference,│                              │
   │◄─ redirect success ────│   redirect_url}       │                              │
```

---

## 3. Integration points, classified

| # | Point | Mechanism | Class |
| --- | --- | --- | --- |
| 1 | Annotate product page with local availability | `displayProductAdditionalInfo` (already fired; multiple modules co-exist there) | **Existing hook** |
| 2 | Annotate catalogue listings | `actionPresentProductListing` / `actionPresentProduct` (already used by `cooperativemaker`) | **Existing hook** |
| 3 | Issue a plan token + reserve stock before submit | Own AJAX front controller in `twizasolidarity` | **Own controller — no coupling** |
| 4 | **Carry the token into the submit POST** | `quickorder` reads a fixed field whitelist; an unknown POST field is silently dropped | ⚠️ **Small change required in `quickorder`** |
| 5 | Commit: consume reservation, write fulfilment | `actionValidateOrder` (`$params`: `cart`, `order`, `customer`, `orderStatus`) | **Existing core hook** |
| 6 | Stock decrement | Core decrements `StockAvailable` inside `validateOrder()`; TWIZA writes its own ledger in the same hook | **Existing core hook** |
| 7 | Order status changes | `actionOrderStatusUpdate` (pre) / `actionOrderStatusPostUpdate` (post) | **Existing core hook** |
| 8 | Cancellation | `actionOrderStatusPostUpdate` → status `6` (ملغي) or the `Annulée` family (15,16,17,21,22,23) | **Existing core hook** |
| 9 | Returns | `actionOrderReturnStateUpdate` / BO order edit hooks | **Existing core hook** |
| 10 | Payment | COD only, name is a literal string. TWIZA does not participate in V1 | **N/A** |
| 11 | Shipping | Carrier is auto-picked; TWIZA's fulfilment mode is orthogonal | **Own entity** |
| 12 | Customer account | `displayCustomerAccount`, `displayOrderDetail` (already used by `orderworkflowphases`) | **Existing hook** |
| 13 | Order confirmation page | `quickorder`'s own `success.tpl` — **not** the core `order-confirmation` page | ⚠️ **Extension point inside `quickorder`** (needs a `displayQuickOrderSuccess`-style hook, or leave as-is in V1) |
| 14 | Order tracking page | `displayOrderDetail` | **Existing hook** |
| 15 | BO order page enrichment | `displayAdminOrderMain` / `displayAdminOrderSide` / `displayAdminOrderTabContent` | **Existing hook** |
| 16 | Veto an order **before** creation | No pre-`validateOrder` hook exists in `quickorder` | **Not possible without a change — but not needed** (see §4) |

**No integration point requires an override.** Point 16 — the one that would classically push
toward overriding `PaymentModule` — is eliminated by reserving stock *before* the POST rather than
vetoing *during* it. That is the whole reason for the `StockReservation` entity.

---

## 4. Minimum proposed change to `quickorder`

> ⚠️ **Corrected in P0.5 — read ADR-011 before acting on this section.**
> `quickorder` is **not modified at all during P1 – P7**. From **P8 only**, a minimal explicit
> change is permitted *if it proves necessary and is separately approved*. The proposal below
> remains the candidate, not a commitment. And `actionValidateOrder`, while sufficient to **bind**
> an order to a TWIZA context, is **not** by itself proof of a complete pre-order reservation
> contract — see *Reservation Boundary and Failure Matrix* at the end of this document.

**Exactly one change, ~5 lines, additive, backward-compatible.** Nothing is removed or reordered.

In `controllers/front/submit.php`, inside `processOrder()`, after `$idOrder` is obtained and before
the response is built:

```php
/* TWIZA Solidarity bridge — no-op when the module is absent */
Hook::exec('actionQuickOrderPlaced', [
    'id_order'    => (int) $idOrder,
    'cart'        => $cart,
    'customer'    => $customer,
    'plan_token'  => Tools::getValue('ts_plan_token'),
    'input'       => $input,
]);
```

Plus registering the `ts_plan_token` field so it survives to that point (it is read directly from
`Tools::getValue()`, so no whitelist edit is actually needed — the field simply has to be *present*
in the form, which `twizasolidarity` injects itself through `displayProductAdditionalInfo`).

**Why a dedicated hook instead of relying on `actionValidateOrder`?** `actionValidateOrder` fires
inside `validateOrder()` where `Tools::getValue('ts_plan_token')` is still reachable (same request),
so V1 can in fact use **`actionValidateOrder` alone and require zero change to `quickorder`**. The
dedicated hook is the *preferred* option because it is explicit and survives a future refactor of
`quickorder`. Recommendation: **start with `actionValidateOrder` (zero change), add the explicit
hook in P8 once the contract is proven.** See ADR-011.

---

## 5. Data TWIZA sends

Injected by `twizasolidarity` into the quick-order form (a single hidden input):

| Field | Type | Meaning |
| --- | --- | --- |
| `ts_plan_token` | opaque string (32 hex) | References a `CartContext` + its `CartItemPlan` rows + live reservations. **Carries no business data** — the server resolves everything from it |

Everything else (channel, sales point, batch allocation, delivery promise) is stored server-side
against the token. Nothing sensitive or forgeable travels through the browser.

## 6. Data `quickorder` returns

Unchanged from today — TWIZA reads it, does not alter it:

```json
{ "success": true, "message": "...", "order_id": 1234,
  "reference": "ABCDEFGHI", "redirect_url": "https://…/module/quickorder/success?…" }
```

Inside `actionValidateOrder`, TWIZA receives: `$params['cart']`, `$params['order']`,
`$params['customer']`, `$params['orderStatus']` — sufficient to bind the plan to the order.

## 7. Rollback behaviour on failure

`quickorder` has no rollback. TWIZA therefore compensates rather than participates:

| Failure point | TWIZA behaviour |
| --- | --- |
| Reservation created, customer abandons | Reservation expires after 15 min; GC releases it and writes a `release` movement |
| Reservation created, POST fails validation | Same — no order, reservation simply expires |
| `validateOrder()` throws **before** `actionValidateOrder` | No fulfilment written; reservation expires normally |
| `validateOrder()` succeeds, TWIZA's hook throws | ⚠️ **The order exists.** The hook must catch everything, log, and mark the `CartContext` `committed_unallocated`. A BO alert lists such orders for manual allocation. **An exception must never escape the hook** — that would abort the order the customer already paid for |
| Order later cancelled | `actionOrderStatusPostUpdate` → release/restore batch quantities via compensating `StockMovement` rows |

**Rule: TWIZA's commit hook is fail-safe, never fail-closed.** An order that exists in PrestaShop
but is unallocated in TWIZA is a recoverable back-office task; an order that fails to be created
because TWIZA threw is lost revenue and a broken customer experience.

## 8. Duplicate-prevention plan

Since `quickorder` cannot be made idempotent in V1 without modifying it, TWIZA defends its own
consistency at the reservation layer:

1. `plan_token` is **single-use**. Consumption is `UPDATE … SET status='consumed', id_order=?
   WHERE token=? AND status='held'`. The affected-row count decides: `1` → this is the real
   commit; `0` → already consumed, so **do nothing** and log a duplicate.
2. `CartContext` carries a `UNIQUE` index on `id_order`, so a second commit for the same order is
   rejected at the database level.
3. `FulfillmentItem` carries a `UNIQUE` index on (`id_order_detail`, `id_ts_stock_batch`,
   `id_ts_order_fulfillment`) to block double allocation.
4. A duplicate order that arrives **without** a live token (second submit, token already consumed)
   is recorded as `committed_unallocated` and surfaced in a BO "duplicate suspects" list —
   matching by (customer, product, total, timestamp within 120s). Operations decides; TWIZA does
   not auto-cancel PrestaShop orders.
5. **Recommended follow-up (not V1 scope):** propose a proper idempotency key to `quickorder` so
   the duplicate never reaches the order table at all. Logged as a separate concern, ADR-016.

---

# Reservation Boundary and Failure Matrix

> Added in **P0.5**. This section replaces the P0 claim that the commit step "cannot fail for stock
> reasons". It cannot fail *for stock reasons*; it can fail for every other reason, and this
> section enumerates them.
>
> **Nothing here is implemented.** This is the specification P8/P9 must satisfy and be tested
> against. See ADR-011 and ADR-012.

## The boundary, stated plainly

PrestaShop's `validateOrder()` runs its own database work and exposes no transaction a module can
join. `actionValidateOrder` fires *inside* that work but cannot abort it safely — throwing there
leaves a half-created order, which is strictly worse than the inconsistency it would be trying to
prevent.

> **Order creation (step 4) and TWIZA allocation (step 5) cannot share one transaction.
> The boundary between them is real and permanent in PrestaShop 8.**

Two consequences follow, and everything below derives from them:

1. **The PrestaShop order is authoritative for "a sale happened".** The TWIZA ledger is
   authoritative for "which batch served it". When they disagree, the order wins and TWIZA
   reconciles toward it.
2. **Every uncertain outcome must be detectable and idempotently recoverable.** A state that cannot
   be detected cannot be repaired, and a repair that cannot be re-run safely will not be run at all.

## Idempotency keys

| Key | Scope | Enforcement |
| --- | --- | --- |
| `plan_token` | One checkout attempt | `UNIQUE`; consumed by a conditional `UPDATE … WHERE status='held'`; affected-rows decides |
| `id_cart` | One cart | `UNIQUE` on `ts_cart_context.id_cart` |
| `id_order` | One order | `UNIQUE` on `ts_cart_context.id_order`; the recovery job's key |
| `(id_order_detail, id_ts_stock_batch, id_ts_order_fulfillment)` | One allocation line | `UNIQUE` on `ts_fulfillment_item` |
| `id_ts_reservation` | One hold | State machine: `held → consumed | released | expired`, one-way only |

## Audit evidence available in every case

`ts_stock_movement` (append-only, timestamped, with `id_order` / `id_order_detail` where known) ·
`ts_cart_context.status` + timestamps · `ts_stock_reservation.status` + `expires_at` ·
`PrestaShopLogger` entries under the `TwizaSolidarity` object type · PrestaShop's own
`qb0j_order_history`.

---

## The matrix

### 1. Reservation created, form never submitted

| | |
| --- | --- |
| **Detectable state** | `reservation.status = held` and `expires_at < NOW()`; `cart_context.status = open`; no `id_order` |
| **Authoritative record** | TWIZA reservation. No PrestaShop order exists |
| **Recovery action** | Expiry GC releases the hold, decrements `batch.qty_reserved`, writes a `release` movement, marks the context `abandoned`, re-syncs `StockAvailable` |
| **Manual intervention** | No |
| **Idempotency key** | `id_ts_reservation` — releasing an already-released hold is a no-op |
| **Audit evidence** | `release` movement + context transition to `abandoned` |

### 2. Reservation expires while the customer is still typing

| | |
| --- | --- |
| **Detectable state** | Submission arrives carrying a token whose reservation is `expired` |
| **Authoritative record** | TWIZA reservation |
| **Recovery action** | **Step 3 revalidation refuses before any order is created.** Attempt to re-reserve silently; if stock is still there the customer never notices. If not, return a clear message and a refreshed plan. **Never** create the order on an expired hold |
| **Manual intervention** | No |
| **Idempotency key** | `plan_token` |
| **Audit evidence** | Log entry `reservation_expired_at_submit`; new reservation if re-held |
| **Note** | ⚠️ TTL is a real UX trade-off. 15 min matches the window `quickorder` already uses for pack cart rules. Too short irritates slow typists; too long sterilises stock |

### 3. Double submission

| | |
| --- | --- |
| **Detectable state** | Two POSTs with the same `plan_token`. `quickorder` has **no** idempotency guard, so **two PrestaShop orders may be created** (risk R2) |
| **Authoritative record** | Both orders are real as far as PrestaShop is concerned |
| **Recovery action** | Token consumption is a conditional `UPDATE … WHERE status='held'`. Affected rows `1` → the real commit, allocate. Affected rows `0` → already consumed: **allocate nothing**, mark the second context `duplicate_suspect`, log it, surface it in the BO duplicate list. **TWIZA never auto-cancels a PrestaShop order** |
| **Manual intervention** | **Yes** — operations decides whether to cancel the duplicate order |
| **Idempotency key** | `plan_token`, backed by `UNIQUE(id_order)` on the context |
| **Audit evidence** | Two orders, one allocation, one `duplicate_suspect` row |
| **Note** | Stock is consumed **once**, which is the property that matters. The duplicate order is a business problem, not a ledger problem |

### 4. `quickorder` creates the customer but fails before the cart

| | |
| --- | --- |
| **Detectable state** | A `Customer` (and possibly an `Address`) exists; no cart, no order; reservation still `held` |
| **Authoritative record** | TWIZA reservation |
| **Recovery action** | None from TWIZA — no order was created. Reservation expires normally via case 1. The orphaned customer/address is `quickorder`'s pre-existing behaviour (risk R3) and is **not** TWIZA's to clean up |
| **Manual intervention** | No |
| **Idempotency key** | `id_ts_reservation` |
| **Audit evidence** | `release` movement on expiry |

### 5. Cart created but `validateOrder()` fails

| | |
| --- | --- |
| **Detectable state** | A `Cart` exists with `id_order = NULL`; reservation `held`; context `open` with `id_cart` set |
| **Authoritative record** | TWIZA reservation |
| **Recovery action** | Release the reservation as soon as the failure is observed in the same request; otherwise the GC handles it. Mark the context `failed` |
| **Manual intervention** | No |
| **Idempotency key** | `id_cart` |
| **Audit evidence** | `release` movement; context `failed`; `quickorder`'s own error log entry |

### 6. Order created but the `actionValidateOrder` listener fails

| | |
| --- | --- |
| **Detectable state** | ⚠️ **The critical case.** PrestaShop order exists; `cart_context.status = committed_unallocated`; reservation still `held`; **no** `OrderFulfillment` |
| **Authoritative record** | **The PrestaShop order.** The sale happened |
| **Recovery action** | The listener catches **everything** — an exception must never escape into `validateOrder()`. It marks the context `committed_unallocated` and logs. The **idempotent recovery job** then re-attempts allocation for every such order, keyed on `id_order`. If it still fails, the order lands in a BO queue for manual allocation |
| **Manual intervention** | Only if the recovery job fails repeatedly |
| **Idempotency key** | `id_order` — `UNIQUE(id_order)` on the context makes re-running the job safe |
| **Audit evidence** | Context status, logger entry with the exception, empty fulfilment set, recovery job attempt counter |
| **Note** | **Queue depth is a health metric.** A non-zero, growing `committed_unallocated` count is an incident, not background noise |

### 7. Order created twice (the duplicate reaches the order table)

| | |
| --- | --- |
| **Detectable state** | Two orders, same customer, same product, near-identical totals, within ~120 s |
| **Authoritative record** | Both orders; only one has an allocation |
| **Recovery action** | As case 3. Additionally, a BO "duplicate suspects" report matches on (customer, product, total, 120 s window) so duplicates without a shared token are still surfaced |
| **Manual intervention** | **Yes** |
| **Idempotency key** | `id_order` for allocation; the heuristic tuple for detection |
| **Audit evidence** | Duplicate report row; one allocation across the pair |

### 8. Plan token reused

| | |
| --- | --- |
| **Detectable state** | Token presented with `status ≠ held` |
| **Authoritative record** | `ts_stock_reservation.status` |
| **Recovery action** | Reject the reuse. If an order was nevertheless created (case 3), fall through to `duplicate_suspect`. Tokens are single-use, unguessable and short-lived — a reused token is either a double submit or an attack, and both are handled by refusing |
| **Manual intervention** | No |
| **Idempotency key** | `plan_token` |
| **Audit evidence** | Log entry `token_reuse_rejected` with the original consumption timestamp and `id_order` |

### 9. Stock changes between plan creation and order creation

| | |
| --- | --- |
| **Detectable state** | The reserved batch was written off, quarantined, expired or adjusted by an operator while the hold was live |
| **Authoritative record** | The TWIZA ledger |
| **Recovery action** | **Step 3 revalidation catches this before the order exists.** If the batch is no longer usable, attempt to re-allocate the same quantity to another eligible batch transparently; only if that fails, refuse and refresh the plan. A held reservation should also make operator-initiated write-off of that quantity **warn** rather than silently succeed |
| **Manual intervention** | No, unless no alternative batch exists |
| **Idempotency key** | `id_ts_reservation` |
| **Audit evidence** | Movement history on both batches; log entry `reallocated_before_commit` |
| **Note** | A reservation holds *quantity on a specific batch*. Allowing silent re-allocation across batches is what keeps this case invisible to the customer |

### 10. PHP request terminates unexpectedly (fatal, OOM, timeout)

| | |
| --- | --- |
| **Detectable state** | Depends where it died. Before step 4 → case 1/5. **Between steps 4 and 5 → case 6.** After step 5 → nothing lost, the ledger transaction committed |
| **Authoritative record** | Whatever committed. The ledger transaction is atomic on its own |
| **Recovery action** | The GC handles pre-order deaths; the recovery job handles post-order ones. This is precisely **why the recovery job is mandatory rather than a nicety** — it is the only mechanism that closes an unannounced death inside the boundary window |
| **Manual intervention** | No, if the recovery job runs |
| **Idempotency key** | `id_order` (post-order) / `id_ts_reservation` (pre-order) |
| **Audit evidence** | Absence of an expected fulfilment; PHP error log; context left in a non-terminal state |
| **Note** | ⚠️ Shared hosting makes request kills realistic, not theoretical. `quickorder` already works around SMTP timeouts for this reason |

### 11. Database deadlock

| | |
| --- | --- |
| **Detectable state** | MariaDB error 1213 during reservation or allocation |
| **Authoritative record** | The ledger — the deadlocked transaction rolled back **entirely**, so no partial write survives |
| **Recovery action** | Retry up to 3× with a short backoff. Batches are locked in deterministic `id_ts_stock_batch ASC` order (ADR-006) so deadlocks should be rare. If retries are exhausted **during allocation** (post-order), fall through to case 6 rather than throwing |
| **Manual intervention** | No |
| **Idempotency key** | `id_order` |
| **Audit evidence** | Retry counter in the log; no partial ledger rows, guaranteed by transaction rollback |

### 12. Payment / order status changes after creation

| | |
| --- | --- |
| **Detectable state** | `actionOrderStatusPostUpdate` fires; the order moves among the 31 configured states |
| **Authoritative record** | PrestaShop `order_history` |
| **Recovery action** | Map states to fulfilment transitions explicitly. Guard on the **fulfilment item's own state**, not on the status transition, so a repeated or replayed status change cannot restore stock twice |
| **Manual intervention** | No |
| **Idempotency key** | `id_ts_fulfillment_item` + target state |
| **Audit evidence** | Movements linked to `id_order`; fulfilment state history |
| **Note** | ⚠️ 31 order states with visible duplicates (three identical "Quick Order – Pending Confirmation", two "Términée") make this mapping error-prone. It must be explicit and reviewed, never inferred |

### 13. COD order later rejected or cancelled

| | |
| --- | --- |
| **Detectable state** | Order reaches `ملغي` (6) or one of the `Annulée` states (15, 16, 17, 21, 22, 23) |
| **Authoritative record** | PrestaShop order status |
| **Recovery action** | Compensating `return` movements restore `qty_on_hand`; fulfilment items → `cancelled`; `StockAvailable` re-synced. **If the item was already settled**, do not edit the settlement — emit a **negative `SettlementItem` in the next period** (ADR-015/ADR-021 immutability) |
| **Manual intervention** | No for stock; **yes** for a settled item, which needs finance awareness |
| **Idempotency key** | `id_ts_fulfillment_item` + `cancelled` — restoring twice is impossible by state guard |
| **Audit evidence** | Paired `sale` / `return` movements; negative settlement line where applicable |
| **Note** | COD makes this **common, not exceptional** — a large share of COD orders are refused at the door. This path will be exercised daily and deserves first-class tests |

---

## What must be proven in P8 before P9 attaches stock

1. The `plan_token` survives the full round trip on real traffic, in **record-only** mode.
2. An order placed **without** a token still succeeds unchanged (backward compatibility).
3. The listener never throws — verified by deliberate fault injection (case 6).
4. `UNIQUE(id_order)` genuinely blocks a second commit (case 3/7).
5. The recovery job is idempotent — running it twice over the same window changes nothing.
6. The observed rate of case 6 is measured, not assumed, before any stock effect depends on it.

**Until all six hold, ADR-012 stays `proposed` and P9 does not start.**

---

## P8 — the contract, as built (2026-08-01)

The audit above proposed `ts_plan_token` as a hidden field, and noted that
`actionValidateOrder` could read it with **zero change to quickorder**. Half of
that turned out to be right, and the half that was wrong is worth recording.

### The hidden field cannot work

quickorder 1.4.1's form has **no `<form>` element**. Its submit handler builds a
`FormData` field by field with explicit `append()` calls and posts that; it never
serialises the surrounding DOM.

A hidden input injected through `displayProductAdditionalInfo` would render
perfectly, sit in the page looking correct, and **never be transmitted**. Every
order would arrive with no token while the page looked right.

### What was built instead

The token travels in the **PrestaShop cookie**, written by TWIZA at quote time
and read back inside `actionValidateOrder` during the submission request.

Two facts make that sound, both verified in the source rather than assumed:
`submit.php` never touches the cookie, and `parent::init()` loads it before
`validateOrder()` runs.

**quickorder was not modified.** Not a line. Under P8.9 a minimal patch is
authorised only when no existing hook safely exposes the required point — and
one does.

The POST field is still read *first* and takes precedence, so a kiosk client or
a future quickorder can bind the token to an exact submission rather than to a
browser session. Nothing posts it today; the code is ready for when something
does.

### What is still true from the audit above

- **No idempotency.** Two rapid POSTs can still create two real orders. P8
  guarantees only that one of them gets the context; the second is recorded as
  `duplicate_order_unattached` (ADR-111).
- **One product line per order.** Enforced at attachment as a line-count check
  rather than assumed.
- **`actionValidateOrder` cannot veto.** By the time it fires the order exists,
  so the hook records and never throws (ADR-106).

Full detail: [P8_QUICKORDER_CONTRACT.md](P8_QUICKORDER_CONTRACT.md).

---

## P8.5 — the contract, per submission (2026-08-01)

The P8 section above records why a hidden field could not work. That was
correct, and the cookie it chose instead had its own defect: **one token per
browser**. Two tabs, and the second quote silently destroyed the first tab's
binding — reproduced, not theorised.

`quickorder` 1.4.1 → **1.4.2**, in two separately reviewable commits, both
generic:

| Extension | Kind | What it enables |
|---|---|---|
| `quickorder:beforeSubmit` | DOM CustomEvent | any module can add scalar POST fields |
| `actionQuickOrderBeforeValidateOrder` | PHP hook | any module can veto before the order exists |

Neither names TWIZA. Neither creates a table or a dependency. With nothing
listening, both are inert and the request body and flow are unchanged.

**The idempotency limitation recorded above is now partly closed.** A submission
carrying an already-consumed token is refused *before* `validateOrder()` — on a
contract-required entry point. Legacy pages are unchanged, and two deliberate
submissions with two valid plans are still two legitimate orders.

Full detail: [P8_5_QUICKORDER_EXTENSION.md](P8_5_QUICKORDER_EXTENSION.md).
