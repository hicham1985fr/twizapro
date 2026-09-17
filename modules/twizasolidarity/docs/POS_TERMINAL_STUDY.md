# A real POS terminal — what it takes, measured

**Asked for, 2026-09-16:** a point of sale as it looks in a large shop — a
touchscreen showing the products this showroom holds, with a basket pinned to
one side and product images on the other, a thermal printer, a cash drawer,
and a way to reach the region's and the country's products too.

---

## 0. What exists today, said plainly

**A back-office form, not a terminal.** `AdminTsPos` is 508 lines of Smarty
with **zero JavaScript**: every act — adding a line, ringing a sale, opening a
drawer — is a full page reload inside PrestaShop's admin chrome. A real till
rings twenty items in forty seconds. This cannot.

That is not a criticism of what was built. It was the right shape for
establishing the DOMAIN, and the domain is now complete. What is missing is a
surface.

---

## 1. What this reuses, which is almost everything

| Piece | Where | State |
|---|---|---|
| The shelf, by availability policy | `AvailabilityService::sellableTotals()` | works |
| Prices, from PrestaShop | `CounterQuote` | works |
| The seven-step sale | `PosSaleService` | works |
| Till session, Z report | `TillSessionService` | works |
| Cash / card / mixed tenders | `TillPolicy`, `ts_till_tender` | works |
| Discount by authorization | `CounterDiscountService` | works |
| The receipt | `CounterReceipt` + print CSS | works |
| Counter returns into P13 | `CounterReturnService` | works |
| **A touch grid with images** | `kiosk.tpl` + `kiosk.css` | **works** |
| The region's catalogue | `PosRepository::regionCatalogue()` | works |
| Pickup fulfilment, full lifecycle | `FulfillmentType::STORE_PICKUP` | exists, unused |

**Measured 2026-09-16:** 910 of 910 active products carry an image, and
PrestaShop generates 250 / 452 / 800 px. The kiosk's grid already renders
cards down to 160 px. The visual half of this is not a new build — it is a
second consumer of one that works.

---

## 2. The three decisions taken

**D-T1 · Hardware: build the interface first.** Browser printing onto the
80 mm receipt for now, behind an isolated print port that a local agent can
be plugged into later. The cash drawer does not open by itself until then —
it opens with the key, and the screen must not pretend otherwise.

**D-T2 · Region and country: show AND sell, collected later.** A counter
cannot hand over what is not on its shelf, so selling a regional article is a
different act: an order with `STORE_PICKUP`, prepared and held until the
customer comes back. The lifecycle for that already exists and has never been
used.

**D-T3 · A standalone full-screen page.** The cashier logs in and sees the
terminal, never the back office.

---

## 3. The one thing D-T3 must not break

**The cashier is an EMPLOYEE, and that is not a UI decision.**

Every row this module writes about a sale names one: `recorded_by_employee`
on a till movement, `opened_by_employee` and `closed_by_employee` on a
session, `authorized_by_employee` on a discount, `created_by_actor_id` on a
fulfilment, and the whole of `SalesPointAuthorization`, which grants a person
a building. A separate « cashier » identity would leave every one of those
naming nobody, and the Z report, the authorization model and the audit trail
would all stop meaning anything.

So: **PrestaShop's employee login, and a page that renders without the admin
chrome.** `AdminController::$display_header = false` already exists and is
already used by PrestaShop itself. `employee.default_tab` lands a cashier on
the terminal at login, so they arrive at the till and not at a dashboard.

What that buys: no second authentication system, no second permission model,
no second identity to reconcile — and a cashier who never sees a menu.

What it costs: the cashier holds an employee account. A profile that can open
the terminal can open whatever else its profile grants, so the profile has to
be built for a cashier and nothing else.

---

## 4. What is genuinely new

1. **The terminal shell** — full screen, no chrome, touch targets, RTL.
2. **A product grid with images** — the kiosk's, re-skinned for a cashier
   rather than a shopper: bigger tiles, price and stock on the card, no
   marketing copy.
3. **A basket pane** that stays put while the grid scrolls, with quantity
   controls a finger can hit.
4. **A tender pad** — the cash/card/mixed screen as a keypad, not three text
   inputs.
5. **A script FILE, and a terminal that does not reload.** ~~JavaScript for
   the first time in this module~~ — **corrected 2026-09-17, and the error
   is left visible because it was written into a commit message too.**
   Measured: 228 lines of inline `<script>` already ship, in `offers.tpl`
   (173), `contract.tpl` (39) and `salespoints.tpl` (16), and
   `AdminTsCooperativeOffers` already answers three `ajaxProcess*` calls.
   What is actually new is narrower and still true: the first standalone
   `.js` file, and the first screen whose state changes without a page
   load. A terminal that reloads between two articles is not a terminal.
6. **An isolated print port** — one function the browser calls today and a
   local agent answers tomorrow, so D-T1 is reversible without a rewrite.
7. **The regional / national grid**, and the pickup order behind it (D-T2).

---

## 5. What I will not pretend

**A browser cannot open a cash drawer.** Not over USB, not over serial. The
drawer opens from the printer's kick-out port, and reaching that port needs
software running on the counter's own machine. Until D-T1's agent exists, the
terminal must say the drawer is opened by hand rather than imply it will pop.

**A browser cannot print silently** either. Until the agent exists, every
receipt costs the cashier one print dialog. That is the honest cost of
starting without hardware, and it is the right trade — the interface is worth
more than the last two seconds of the interaction.

**And the tax is still 0%.** The receipt states the rate that applied, so
nothing here is blocked by it — but a terminal in a real shop makes the
question louder, not quieter.

---

## 6. The phases

| # | Phase | Depends on |
|---|---|---|
| T1 | The shell: full-screen bare render, login landing, RTL layout | — |
| T2 | The product grid with images, from this showroom's shelf | T1 |
| T3 | The basket pane, with touch quantity controls | T2 |
| T4 | The tender pad, and completing a sale without a reload | T3 | ✔ |
| T5 | The isolated print port, and the receipt through it | T4 |
| T6 | The regional and national grids, browse-only | T2 |
| T7 | Pickup orders from T6 (D-T2), through `STORE_PICKUP` | T6, T4 |
| T8 | The local agent: ESC/POS printing and the drawer kick (D-T1) | T5 |

T1–T5 make a terminal that sells what is on its own shelf, which is the whole
of what a showroom does most of the time. T6–T7 add the sentence « we do not
have it here, but you can have it ». T8 is hardware and can be bought and
built whenever.

---

## 7. What I would do first, and why

**T1 and T2 together.** A shell with nothing in it proves nothing, and a grid
with no shell has nowhere to live. Together they answer the only question
that matters before the rest is worth building: *does a cashier looking at
this screen see their shop?*

Everything after that is mechanism, and the mechanism already exists.
