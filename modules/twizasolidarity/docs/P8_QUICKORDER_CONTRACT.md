# P8 — The quick-order integration contract

Module `twizasolidarity` 0.8.0 · `quickorder` 1.4.1 · 2026-08-01

---

## 1. quickorder was not modified

Not a line. Not a hook added, not a template touched, not a class renamed.

`quickorder` does not know TWIZA exists, and a test asserts it: no occurrence of
`twizasolidarity`, `ts_plan_token` or `Twiza\Solidarity` in `quickorder.php`,
`controllers/front/submit.php` or the form template.

Under P8.9 a minimal patch is authorised **only** when no existing hook safely
exposes the required point. One does. So none was made.

## 2. Why the hidden field does not work

The brief's default design was for TWIZA to inject
`<input type="hidden" name="ts_plan_token">` into the quick-order form through
the product-page display hook.

**That cannot work against quickorder 1.4.1, and it fails silently — which is
worse than failing loudly.**

The form has no `<form>` element at all. Its submit button's handler builds a
`FormData` field by field:

```js
var fd = new FormData();
fd.append('id_product',           document.getElementById('qo_hid_product').value);
fd.append('id_product_attribute', String(ipa));
fd.append('token',                document.getElementById('qo_hid_token').value);
fd.append('ajax',                 '1');
fd.append('submitQuickOrder',     '1');
/* … full_name, phone, address, city, quantity, then the group[] values … */
fetch(url, { method: 'POST', body: fd, credentials: 'same-origin', … })
```

It **never serialises the surrounding DOM**. A hidden input we injected would
render perfectly, sit in the page looking correct, and never be transmitted.
Every order would arrive with no token while the page looked right — and the
only symptom would be a diagnostic count nobody was watching yet.

## 3. What is used instead

The PrestaShop cookie.

```
   ┌──────────────── request 1: the product page ────────────────┐
   │  TWIZA quotes → issues a token → writes it to the cookie     │
   └──────────────────────────────────────────────────────────────┘
                              │  (browser keeps the cookie)
   ┌──────────────── request 2: the quick-order POST ─────────────┐
   │  submit.php  →  parent::init() loads the cookie              │
   │              →  builds customer, address, cart               │
   │              →  validateOrder()                              │
   │                    └─ hook actionValidateOrder  ◄── TWIZA    │
   │                         reads the token, attaches the order  │
   └──────────────────────────────────────────────────────────────┘
```

Two facts make this sound, and both were verified in the source rather than
assumed:

- `submit.php` **never touches the cookie** — no read, no write, no clear;
- `parent::init()` loads it before anything else runs, so it is intact by the
  time `validateOrder()` fires.

`actionValidateOrder` is a **core PrestaShop hook**, fired from inside
`PaymentModule::validateOrder()`. Registering it changes nothing about how
orders are created; it only asks to be told when one is (ADR-107).

## 4. The POST field is still read first

`PlanTokenChannel::read()` consults `Tools::getValue('ts_plan_token')` before
the cookie, and the posted value wins.

Nothing posts it today. But a kiosk client, a future quickorder, or any other
caller can — and when one does, it binds the token to **that exact submission**
rather than to the browser session, which is strictly better. The code is ready
for the day that happens and costs nothing until then.

## 5. What the cookie does and does not carry

Only the plaintext token and the channel it was quoted for. No product, no
quantity, no price, no personal data.

PrestaShop's cookie is encrypted and integrity-checked, so this is no more
exposed than a hidden field would have been — and unlike a hidden field it never
appears in the DOM, and it is never in a URL (ADR-109).

`PlanTokenChannel::remember()` refuses to store anything that is not a
well-formed token, so a bug elsewhere cannot put arbitrary content into a
customer's cookie.

The token is **forgotten as soon as an attachment is decided**, successfully or
not. A token left behind would be presented again by the customer's next order
and refused as `token_already_consumed`, filling the failure log with noise that
describes our own housekeeping rather than a real problem.

## 6. The known weakness of this transport

The cookie binds the token to the **browser session**, not to the submission.

Two tabs, two quotes: the second overwrites the first. If the customer then
completes the *first* tab, the token presented describes the *second* product —
and attachment refuses it as `product_mismatch`.

That is the correct outcome, and it fails safe: the order still exists, it is
simply unattached and diagnosed. But it is a real limitation, and the fix is the
POST field, which needs a quickorder change that P8 was not authorised to make.

## 7. What this does NOT solve

Stated plainly, because the brief asks it to be:

- **It is not pre-order reservation.** Nothing is held between quote and order.
  Availability can change entirely in between, and the quote does not stop it.
- **It is not rollback.** If attachment fails, the order stands. TWIZA records
  that it could not attach; it does not and must not undo a customer's order.
- **It does not fix quickorder's double-submission gap.** See
  [P8_FAILURE_MATRIX.md](P8_FAILURE_MATRIX.md) §5.

## 8. quickorder still works with TWIZA absent

It registers its own hooks, calls the core `validateOrder()` API, and reads none
of our fields. Disable `twizasolidarity` and every quick order behaves exactly
as it did before this phase — because nothing in its path was changed.

A request that carries no token behaves identically too: the hook returns
immediately.

---

## Superseded by P8.5 — the cookie was not good enough

Everything above about *why the hidden field cannot work* remains true and is
the reason this design existed. What changed is the conclusion.

**The cookie holds one token per browser**, and P8.5 reproduced what that costs:
tab A quotes 2, tab B quotes 5, the cookie keeps only B, and tab A's honest
submission is refused as `quantity_mismatch`. §6 above called that "a real
limitation"; it is now fixed rather than documented.

`quickorder` 1.4.2 dispatches a generic `quickorder:beforeSubmit` event, so the
token travels in the POST body of the exact request that creates the order. The
POST is authoritative; the cookie survives only as a counted, deprecated
fallback (ADR-112, ADR-113).

quickorder gained a second generic extension too — `actionQuickOrderBeforeValidateOrder` —
which lets TWIZA refuse a spent or expired token **before** an order exists.
That closes §7's third bullet: the double-submission gap is no longer merely
documented.

Full detail: [P8_5_SUBMISSION_BINDING.md](P8_5_SUBMISSION_BINDING.md) and
[P8_5_QUICKORDER_EXTENSION.md](P8_5_QUICKORDER_EXTENSION.md).
