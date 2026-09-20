# The local print agent (T8)

**Status.** The module's half is built. **Nothing here has been tested against
a printer or a cash drawer**, because this installation has neither. What is
verified is the contract and the degradation; the bytes on the wire are not.

---

## 1. Why an agent exists at all

Two things a browser cannot do, stated in the terminal study before any of
this was built and still true:

**It cannot open a cash drawer.** Not over USB, not over serial. The drawer
opens from the printer's kick-out port, and reaching that port needs software
running on the counter's own machine.

**It cannot print silently.** Every receipt costs the cashier one print
dialog until something else does the printing.

The agent is that something else. It runs on the counter machine, listens on
the loopback, and answers two requests.

---

## 2. Why the agent is handed a URL and not text

This is the finding that shaped the protocol, and it is worth stating plainly
because the obvious design is wrong.

**ESC/POS text mode cannot print Arabic.** It writes left to right, one byte
at a time, from a codepage. It does not shape Arabic letters into their
initial, medial and final forms, and it does not reorder a bidirectional
line. Sending CP1256 or CP864 produces isolated letters in the wrong order:
technically Arabic bytes, and unreadable to a customer.

Every receipt this shop prints carries Arabic — the showroom's own name is
«معرض تويزا — الدار البيضاء» — mixed with French product names and Latin
figures. That is a bidirectional line with shaping on one side of it.

So the agent is given the receipt's URL, renders it the way a browser would,
and sends the result as a **raster** (`GS v 0`). The shaping and the bidi are
then the renderer's problem, and the renderer already solved them.

The cost is honest: the agent needs a renderer, which makes it a bigger
program than an ESC/POS text formatter would have been. The alternative is a
receipt no customer can read.

---

## 3. The protocol

Two endpoints, both `POST`, both on `http://127.0.0.1:9109`.

### `POST /print`

```json
{ "url": "https://twiza.pro/adminstationa/index.php?controller=AdminTsPos&pos_receipt=5806&...",
  "id_order": 5806 }
```

The URL is the receipt page the counter already renders. It carries its own
admin token; the agent must send it as given and must not construct one.

**Answer `200` only when the job was TAKEN.** Anything else — no paper, no
printer, busy — must be a non-2xx. The browser reads a non-200 as false and
falls back to a print dialog, which is slower and still puts paper in the
customer's hand. A `200` for work not done leaves a cashier holding nothing
and told it was sent.

### `POST /kick`

```json
{}
```

Opens the drawer. `200` when the kick was sent, anything else otherwise.

The usual ESC/POS command is `ESC p m t1 t2` — `1B 70 00 19 FA` for pin 2,
which is what most drawers are wired to. Some are on pin 5: `1B 70 01 19 FA`.

---

## 4. What the browser does with the answers

`views/js/print-agent.js` claims `window.tsPrintPort` before
`views/js/print-port.js` runs, and the browser fallback stands down of its own
accord — that check has been in the fallback since T5, and this is the file it
was waiting for.

**Two seconds of patience**, then false. A counter serves customers, and an
agent that has not answered in two seconds is one the cashier should stop
waiting for.

**False anywhere falls back to the plain link.** The receipt's «print» control
has been an ordinary `<a href>` since T4, and every layer above it is an
intercept. With no agent, a blocked script, or a refused job, the browser
follows the link and the cashier prints the page.

**`kick()` on the browser port is always false**, because a browser cannot
open a drawer and must not imply that it will. The cashier turns the key.

---

## 5. Installing one

The agent is a program the shop runs on the counter machine. It is not shipped
by this module and is not discovered over the network: the address is pinned
to `127.0.0.1`, because a print port that could be pointed at a host on the
internet is a receipt leaving the shop.

A minimal agent needs to:

1. listen on `127.0.0.1:9109`;
2. answer CORS preflight for the admin's origin, or the browser will not call
   it at all;
3. fetch the URL it is given, **with the browser's session** — the receipt is
   behind an admin login, so the agent needs either a copy of the cookie or a
   token of its own. **This is the part to design before buying hardware**:
   an agent that can read any admin page is a credential on a counter
   machine;
4. rasterise the result to the printer's dot width — 576 for 80 mm, 384 for
   58 mm — and send `GS v 0`;
5. send `ESC p` for `/kick`.

**Point 3 is not solved here and is the real work left in T8.** The rest is
mechanical.

---

## 6. What was verified, and what was not

**Verified** on this installation:

- the agent client claims the port, and the browser fallback stands down;
- `send()` resolves false when nothing is listening, within the patience;
- the terminal then follows its plain link, exactly as with no script at all;
- `kick()` on the browser port answers false rather than throwing.

**Not verified**, and cannot be until hardware exists:

- any ESC/POS byte reaching any printer;
- the raster width, the cut, the drawer pin;
- whether the chosen printer's renderer handles the Arabic shaping (this is
  the one to test first, with a real receipt, before committing to a model).
