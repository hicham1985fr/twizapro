# P8 — Privacy

Module `twizasolidarity` 0.8.0 · schema 7 · 2026-08-01

---

## 1. The rule

TWIZA's context tables store **no customer personal data**.

Not a name, phone, email, postal address or IP. Not the request payload. Not
payment details.

## 2. Why, and not merely "because the brief says so"

PrestaShop already holds all of it, and PrestaShop is where a deletion request
gets honoured. A second copy in TWIZA would be a second place to forget — and
the one that gets forgotten is always the one nobody remembers exists.

Contexts reference `id_cart` and `id_order`. That is enough to find the customer
when someone with the right to look needs to, and it means a GDPR erasure
performed in PrestaShop is complete without anybody having to know about us
(ADR-109).

## 3. How it is enforced

**By column name, not by content.** Diagnostic 39 walks the columns of all four
context tables looking for `phone`, `email`, `firstname`, `lastname`, `address`,
`postcode`, `ip_address`, `customer_name` and `payment`.

That is deliberate. The realistic failure is somebody adding a `phone` column in
good faith six months from now — not somebody smuggling a phone number into a
free-text field. A content scan would miss the first and produce false positives
on the second.

A test makes the same assertion against `install.sql`, and a second test scans
every P8 source file for `->email`, `->phone`, `->firstname`, `->lastname` and
`REMOTE_ADDR`.

## 4. Tokens

| Rule | How |
|---|---|
| Never stored in plaintext | Only `sha256(token)` is written (ADR-104) |
| Never logged | No log call anywhere takes the token |
| Never in a URL | The transport is a cookie, or a POST field — never a query string |
| Fingerprints only, where a human must see one | Twelve hex characters **of the hash** |

The Back Office panel was verified mechanically: the rendered page contains **no
64-character hex string at all**, which is the reliable way of proving that
neither a token nor a whole hash reaches the screen.

Diagnostic 38 fails if anything longer than sixteen characters ever lands in the
fingerprint column.

## 5. The cookie

It carries the plaintext token and the sales channel. Nothing else — no product,
no quantity, no price, no personal data.

PrestaShop's cookie is encrypted and integrity-checked, so this is no more
exposed than the hidden form field the brief originally proposed. Unlike a
hidden field, it never appears in the DOM.

It is cleared as soon as an attachment is decided, either way.

## 6. Kiosk

- **Short expiry** — 10 minutes, against 30 for the web. A kiosk stands in a
  public place and its quotes must not outlive the customer's visit.
- **No personal data**, exactly as above. `kiosk_device_id` identifies a
  *machine*, not a person.
- Session cleanup on the device itself belongs to the kiosk phase, not here.

## 7. What is retained

Contexts and their plans persist after consumption. They are the record of what
a customer was quoted, which is what a dispute needs.

They contain no personal data, so retention raises no erasure obligation of its
own — but if a context ever needed removing alongside a customer, `id_cart` and
`id_order` are the keys that find it.

---

## Amended by P8.5 — the token now travels in a request body

§5 described the cookie as the transport. The POST field is now authoritative,
and the privacy position is if anything stronger:

- the token is in the request body, not in a persistent client-side store;
- each tab's copy lives in that tab's hidden input and closure, and the DOM copy
  is **blanked as soon as it is read**;
- never `localStorage`, never `sessionStorage`, never a URL, never a log.

The cookie remains as a deprecated fallback, encrypted as before, cleared after
a successful attachment and after a detected mismatch.

`token_transport` records `post` or `legacy_cookie` — a category, not a
credential. Diagnostic 58 fails if anything token-shaped (64 hex characters)
ever appears in a failure detail.

The contract block itself publishes **no availability figure** — not a number,
not a badge — and a test scans it for the words it promises not to emit.
