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

| # | Phase | Depends on | State |
|---|---|---|---|
| T1 | The shell: full-screen bare render, login landing, RTL layout | — | built |
| T2 | The product grid with images, from this showroom's shelf | T1 | built |
| T3 | The basket pane, with touch quantity controls | T2 | built |
| T4 | The tender pad, and completing a sale without a reload | T3 | built |
| T5 | The isolated print port, and the receipt through it | T4 | **built** |
| T6 | The regional and national grids, browse-only | T2 | **built** |
| T7 | Pickup orders from T6 (D-T2), through `STORE_PICKUP` | T6, T4 | **built** |
| T8 | The local agent: ESC/POS printing and the drawer kick (D-T1) | T5 | **module half built; hardware untested** |

T1–T5 make a terminal that sells what is on its own shelf, which is the whole
of what a showroom does most of the time. T6–T7 add the sentence « we do not
have it here, but you can have it ». T8 is hardware and can be bought and
built whenever.

---

## 6b. T5 as built, 2026-09-18

`views/js/print-port.js` — 86 lines, and the whole of D-T1's reversibility.

```
window.tsPrintPort.name            a short word naming the carrier
window.tsPrintPort.send(receipt)   Promise<boolean>
receipt = { url, id_order }
```

**`send()` resolves FALSE rather than throwing when it cannot take the
job.** A caller that has to catch an exception to learn it must fall back
will one day forget to, and then the cashier gets no paper and no message.
It never resolves true for a job it did not take, either: the screen says
« sent » on true, and a cashier told that, holding nothing, will not press
the button again.

**The port stands down for an agent that got there first.** T8's script
claims `window.tsPrintPort` before this file runs, and this file returns
without touching it — otherwise load order alone would replace a real
printer with a dialog, silently.

**The chain is port → link.** The sold card's « Print the receipt » was
already a plain `<a href>` and stays one. The script intercepts it; with
the script blocked, the port missing, or a popup blocker in the way, the
browser follows the href and the cashier prints the page. What the
intercept buys is only that the terminal does not go anywhere.

**The receipt prints itself behind a flag.** The port opens it with
`pos_print=1`; nothing else sets that, so a cashier reading a receipt on
screen never has a dialog thrown at them. Checked as `=== 1`, and
`pos_print=2` is ignored.

**Still true, and still said out loud:** a browser cannot print silently,
so every receipt costs one dialog until T8 exists. And a browser cannot
open a cash drawer — though since 2026-09-18 the terminal can at least
OPEN AND CLOSE a till session, which is the accounting half. The kick-out
port is still hardware.

Test 939 holds the seam: the terminal calls no `window.print()` of its
own, and the port reaches no network. Verified by breaking each.

---

## 6c. T6 as built, 2026-09-18

Three scopes as three ADDRESSES — `scope=shelf|region|country` — so a machine
at the counter can be left sitting on any of them, and an unknown scope falls
back to the shelf rather than to a message: a mistyped URL must land a cashier
on the thing they can sell.

**Measured before building, and it shaped the result:** every approved offer on
this shop comes from region 7. Marrakech therefore shows 36 in both its region
and the country, and **Casablanca's region shows nothing at all while the
country shows 36**. That is not a broken screen; it is the case the national
scope exists for, and it has its own sentence.

**The browse tile is an `<article>`, not a `<form>`.** No add button, no button
of any kind, and no price. A tile that looks tappable and refuses is worse than
no tile, because the cashier taps it with a customer watching; and a price
invites them to quote it, which is a promise the counter cannot keep until T7
exists. What they can say is who makes it.

**What the room already holds is excluded** from both grids — a tile a cashier
can tap beats a tile telling them to come back tomorrow for the same jar.

Both catalogues are ONE query with one WHERE clause between them, because two
copies of an approval filter is two chances to show an offer a cooperative
never had approved.

The first draft put the region read in the CONTROLLER, and a standing guard
refused it: this module's controllers hold no SQL. The read moved to
`PosRepository::regionOf()`, which the regional catalogue was already doing
inline anyway.

Test 940 reads the tile itself and fails if it grows a form, a button or a
price. Verified by giving it one.

---

## 6d. T7 as built, 2026-09-18

Two owner decisions were taken first, because the measurement forced them:

**D-T4 · only what exists.** Of the 35 articles a Casablanca cashier can point
at, **15 exist somewhere and 20 exist nowhere at all** — an approved offer
means a cooperative CAN supply, not that a unit is on any shelf. Only the 15
may be ordered. The other 20 say « nobody has one yet ».

**D-T5 · the customer pays on collection.** Nothing enters the drawer when the
order is placed.

### The seven-step sale, stopped after five

`orderForPickup()` is `complete()` without its last two steps: order, reserve,
attach, bind, plan — and then nothing. No handover, because the goods are in
another town; no till, because of D-T5. `collectPickup()` is the two missing
steps, and it is the first thing in this module's life to use
`ConsumptionTransition::PICKUP`, which had been declared and mapped since P10.

**The whole lifecycle already existed and had never been created by anything.**
`FulfillmentType::forDeliveryMode()` maps `store_pickup` → `STORE_PICKUP`, the
planner reads the context's mode, `FulfillmentStatus::PLANNED` was waiting.
T7 is orchestration, not machinery.

### ADR-093's day arrived

`PosSaleService::sell()` says of the counter sale: « at a counter they
coincide; naming only one would still work today and break the day a second
point exists ». Here they part:

    pickup_sales_point_id  = 273   the shelf the units are TAKEN FROM
    origin_sales_point_id  = 274   the counter where the customer asked

Backwards, and the reservation holds stock on a shelf that never had any while
the shelf that does keeps offering it.

Driven end to end: order 5813 placed at Casablanca for goods in Marrakech —
fulfilment `store_pickup`/`planned`, **Marrakech still holding 25 of 25, zero
till movements, zero stock movements, one unit reserved**. Then collected:
Marrakech 24, one movement, status `completed`.

### The collection screen, added the same day

A fourth scope, `waiting`, listing what is held for this counter with a
tender box and one button.

**It is read at the counter that TOOK the order, not the shelf that holds
it.** A pickup fulfilment's own `id_ts_sales_point` is Marrakech; the customer
comes back to Casablanca, which is `origin_sales_point_id` on the cart
context. Ask the wrong side and every showroom lists orders for a town its
customers are not in, while the town they are in shows an empty queue — and
nothing fails, because both queries return rows.

**The waiting count is drawn on every tab**, unlike the browse counts which
are drawn only for the grid being looked at. A customer standing there whose
order came in is the one number a cashier must see without clicking.

**The card says which showroom is holding the goods.** Until somebody moves
them the cashier has nothing to hand over, and must not discover that with a
customer in front of them.

The money is read by `postedTenders()` — the same three boxes, the same
`PostedTender`, as the tender pad. A second reading of what a customer handed
over is a second way of being wrong.

Driven through the real screen: the queue showed one order with its lines and
its holding showroom, the count appeared on the shelf tab too, handing it over
said « سُلّمت. ولم يحتسبها أيّ درج » because no drawer was open, the queue
went to zero, and Marrakech went from 24 to 22.

### What T7 still does NOT include

1. **Nothing moves the goods, and that is now a decision rather than a gap.**
   Measured 2026-09-20 before building anything:

   - `StockLedgerService::transfer()` refuses a cross-point move, and
     **ADR-060 already rejected the shortcut**: « between Casablanca and
     Agadir it is a lie: the goods are on a lorry, belonging to neither »,
     and lifting it would have availability selling goods in another town.
   - `ShipmentType::SALES_POINT_TRANSFER` exists but sits in `reserved()`,
     not `all()`. `isValid()` refuses it. A named future, not a half-built
     path.
   - The receiving path cannot stand in for it: a shipment carries
     `id_ts_cooperative` NOT NULL and only the DESTINATION point, its items
     are keyed by cooperative OFFER rather than batch, and
     `ReceivingCommitService` **creates a new batch from the offer** — so
     moving already-received units would mint a second batch for them and
     re-snapshot a price that was frozen, which is what settlements pay from.
   - There is no transit location: `LocationType` has seven values and none
     of them is one, and `ts_storage_location.id_ts_sales_point` is NOT NULL.

   So a real inter-showroom transfer is a schema and model change, on the
   same shelf as D-3. **What was built instead is a sentence a manager can
   see**: the fulfilment list shows `SHOWROOM-MRK-01 → SHOWROOM-CAS-01` with
   « waiting to be carried; press ready once it has arrived — nothing here
   moves it ». It writes no movement, changes no status, and retires itself
   when the manager marks the order ready, which is a transition the model
   already defined and the screen already offered.

   Driven: the row appeared, the ledger stayed at Marrakech 22 / Casablanca 0,
   `markReady()` answered `ledger_changed: false`, and zero movements were
   written. Test 943 forbids the screen from reaching the ledger at all, and
   fails if `SALES_POINT_TRANSFER` is ever made valid without the rest.
2. **No record of interest** for the 20 that exist nowhere. The screen says so
   honestly and remembers nothing, which is half of D-T4.

### Guards

Test 941 reads `orderForPickup()`'s own body and fails if it grows a
`consume()` or a `recordSale()` — both are one line away for anybody copying
`complete()`, and money in a till for goods nobody has moved is exactly what
D-T5 exists to prevent.

Two standing guards caught this work and both were right to. Test 919 asserted
« exactly 3 counter entry points ask for authorization » and broke on two new
doors that DO ask — a guard failing on correct code teaches whoever meets it to
edit the number, so it now derives the doors from the class instead, and covers
five where it covered three. Test 940 forbade every button on a browse tile,
which was right while ordering did not exist; the ban is now on the BASKET,
which is where D-T2 always drew the line.

---

## 6e. T8 as far as it can go without hardware, 2026-09-20

**The finding that shaped it.** ESC/POS text mode cannot print Arabic: it
writes left to right from a codepage, shapes no letters into their joining
forms, and reorders no bidirectional line. CP1256 or CP864 produce isolated
letters in the wrong order. Every receipt here carries Arabic — the
showroom's own name is «معرض تويزا — الدار البيضاء» — beside French product
names and Latin figures.

So the agent is handed the receipt's **URL**, renders it as a browser would,
and sends a **raster** (`GS v 0`). The shaping is then the renderer's
problem, and the renderer already solved it. The cost is a bigger agent; the
alternative is a receipt no customer can read.

**The contract grew one method.** `kick()`, and the browser port answers it
`false` — always, immediately, without throwing. A browser cannot open a cash
drawer, and answering true would leave somebody waiting for one that was
never going to move.

**`print-agent.js` claims the port before `print-port.js` runs**, and the
fallback stands down by the check it has carried since T5. That check was
written for this file and this is the file arriving. Not one line of the
terminal changes, and deleting the agent puts the print dialog back.

**It is not loaded by default.** `TS_POS_PRINT_AGENT` is off, and off here.
This is the only file in the module that makes a browser request; shipping an
unverified one to every counter with no agent to answer it would ask every
shop to pay for hardware none of them has.

**The loopback is pinned and tested.** `127.0.0.1:9109` is the only host the
file names, and test 944 fails if a second one appears: a print port that
could be pointed at a host on the internet is a receipt leaving the shop.

### Verified here, with no printer

Both files driven in one fake browser, in the order the page loads them: the
agent claims the port, the fallback stands down, `send()` answers false in
1 ms when nothing is listening, an agent answering 200 is believed, an agent
answering anything else is NOT, and the browser port's `kick()` is false.

### Not verified, and it cannot be

No ESC/POS byte has reached a printer. The raster width, the cut and the
drawer pin are unverified. **Test the Arabic shaping on a real receipt before
committing to a printer model** — it is the one thing that could make a
bought printer useless.

### The part of T8 that is NOT solved

The receipt sits behind an admin login, so an agent fetching it needs either
a copy of the session cookie or a credential of its own — **and that is a
credential sitting on a counter machine**. `docs/POS_PRINT_AGENT.md` names it
as the real work left. The rest is mechanical.

---

## 7. What I would do first, and why

**T1 and T2 together.** A shell with nothing in it proves nothing, and a grid
with no shell has nowhere to live. Together they answer the only question
that matters before the rest is worth building: *does a cashier looking at
this screen see their shop?*

Everything after that is mechanism, and the mechanism already exists.
