# P8.5 — The Quick Order extension points

`quickorder` 1.4.1 → 1.4.2 · two additions, both generic · 2026-08-01

---

## 1. Why quickorder had to change at all

P8.9 authorises a patch only when **no existing hook safely exposes the
required point**. For *attachment* one does — `actionValidateOrder` — which is
why P8 changed nothing.

For **per-submission binding** none does. The token has to be in the request
body, and quickorder builds that body itself, field by field:

```js
var fd = new FormData();
fd.append('id_product', …);
fd.append('quantity', …);
/* … eight more, all named explicitly … */
```

There is no `new FormData(form)` and no DOM sweep. Without an extension point
there is no way for any module to add a field — which is a limitation for
everyone, not only for TWIZA.

## 2. The field extension

```js
var qoContract = { fields: {} };
document.dispatchEvent(new CustomEvent('quickorder:beforeSubmit', {
    detail: qoContract
}));
/* every scalar in qoContract.fields is appended, subject to the rules below */
```

**Generic by construction.** Quick Order names no listener, references no other
module, and gains no dependency. A test asserts that neither `quickorder.php`
nor the template nor the submit controller contains the string `twiza` or
`ts_plan_token`.

### The four rules, and why each exists

| Rule | Why |
|---|---|
| Reserved names are refused — `id_product`, `quantity`, `token`, `controller`, `submitQuickOrder`, `group_*`, … | Otherwise any installed module could change the product, the quantity or the CSRF token of an order it does not own. |
| Scalars only | An object serialises as `[object Object]` and means nothing to the server. |
| First writer wins | Two listeners cannot silently fight over one name; the second is refused and says so. |
| A throwing listener is caught | A third-party bug must not cost the shop a sale. Its fields are absent; the order proceeds. |

Verified by **executing the shipped block** in Node against a `FormData`
stand-in — not by reading it. With no listener the field list is byte-identical
to what it always was.

## 3. The pre-validation hook

```php
$veto = Hook::exec('actionQuickOrderBeforeValidateOrder', [
    'cart' => $cart, 'customer' => $customer, 'product' => (int) $cart->id,
]);

if (is_string($veto) && trim($veto) !== '') {
    throw new Exception(trim(strip_tags($veto)));
}
```

Fires immediately before `validateOrder()`. **This is the only point at which a
refusal is cheap.** Afterwards the order exists, has been counted, and may
already have triggered a notification — so a module that finds a problem then
can only record it (ADR-106).

Same properties: generic, empty when nothing listens, and a throwing listener is
caught, logged and treated as *no veto* — permissive, because the failure mode
of a strict version is blocking real sales over somebody else's bug.

The existing order-creation logic was not moved or rewritten. The block sits
above it and either returns or throws the same controlled `Exception` that
`postProcess()` already turns into a JSON error.

## 4. What did NOT change

Customer creation, address logic, carrier calculation, payment, the
`validateOrder()` parameters, notification behaviour, the database schema, and
the module's dependencies. quickorder remains installable and fully functional
with TWIZA absent, and a request without the fields behaves exactly as before.

## 5. If quickorder is upgraded

Diagnostics 51 and 52 watch for it: one fails if the extension point disappears,
the other warns if the version is no longer the one this contract was agreed
against. Neither is automatically an error — but both are automatically worth
knowing.

---

## Still sufficient in P9

P9 adds **no** quickorder change and no new hook. The pre-validation hook
carries the reservation, and `actionValidateOrder` carries the confirmation —
both accepted in P8.5.

`quickorder` remains 1.4.2 and still contains no reference to TWIZA. A
diagnostic (`quickorder_baseline_changed`) warns if the version ever moves.
