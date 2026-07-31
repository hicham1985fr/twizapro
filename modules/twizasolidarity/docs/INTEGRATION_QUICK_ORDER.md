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
