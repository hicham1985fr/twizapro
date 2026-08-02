# P9 — The `stock_available` boundary

> **⚠️ SUPERSEDED IN PART — read `P15_STOCKAVAILABLE_BOUNDARY.md` first.**
>
> This document is kept as written, because it records what was true when it
> was written and the reasoning still holds. But its central claim — that
> TWIZA writes **nothing** to `stock_available` — was superseded by the
> governance decision ADR-190 (P15): the write is permitted under `advisory`,
> through a publication a named employee approved, via PrestaShop own API.
>
> Still true, and enforced: no SQL write anywhere; exactly one file calls the
> API (ADR-191); nothing writes unattended (ADR-201); more than one shop is
> refused (ADR-200).

Module `twizasolidarity` 0.9.0 · 2026-08-01

---

## 1. Still not synchronised

P9 holds stock back from other customers. It still writes **nothing** to
PrestaShop's `stock_available` (ADR-126).

ADR-097 deferred synchronisation until reservation existed, on the grounds that
availability without reservation is not a promise. Reservation now exists — and
synchronisation is still wrong, for a different reason.

## 2. Why reservation does not unlock it

`stock_available` is read as **what a shop has**. A reservation is not a change
in what the shop has; it is a change in what the *next customer* may take. The
two numbers answer different questions:

| Question | Answer |
|---|---|
| How much is there? | `physical_on_hand` — unchanged by any reservation |
| How much may be sold? | `sellable_candidate` — policy V1, unchanged by P9 |
| How much is spoken for? | `actively_reserved` |
| How much can the next customer have? | `free_to_reserve` |

Publishing `free_to_reserve` into `stock_available` would make the storefront
figure fall when somebody *starts* a checkout and rise again ten minutes later
when their reservation expires — a number that moves for reasons no customer or
shopkeeper can see.

## 3. What would make it right

Stock actually leaving the ledger: a `sale_out` movement, posted when the goods
are handed over or shipped. That is P10, and at that point `stock_available`
would be reporting a real decrease rather than a temporary claim.

## 4. Enforcement

Fingerprinted before and after every P9 verification:
77 rows, 19 581 units, md5 `628dec40e47a9d0e4229cf3fa32ee90c` — unchanged.

Six source-scanning diagnostics cover the reservation namespace:

| Check | Fails when a P9 file… |
|---|---|
| `reservation_writes_stock_available` | writes to `stock_available` |
| `reservation_creates_stock_movement` | writes a ledger movement |
| `reservation_creates_sale_out` | mentions `sale_out` |
| `reservation_registers_hook` | registers a hook of its own |
| `reservation_front_office_output` | renders to the storefront |
| `reservation_defines_fulfilment_entity` | declares P10's vocabulary |

The movement scan deliberately allows **reading** `ts_stock_movement` —
computing a balance requires it — and refuses **writing** one.

## P10 — deferred again

P9 said the condition ADR-097 named was met and the answer was still no.
P10 makes the ledger fall for real, which is the strongest argument yet both
for synchronising and against it.

The answer is still no (ADR-140). See `P10_STOCKAVAILABLE_BOUNDARY.md`.

Fingerprint unchanged across every P10 run:
`77 rows · 19 581 units · 628dec40e47a9d0e4229cf3fa32ee90c`.
