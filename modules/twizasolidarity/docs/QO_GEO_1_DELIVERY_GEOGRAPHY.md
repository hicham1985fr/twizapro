# QO-GEO-1 — Reliable delivery geography at checkout

**quickorder 1.4.2 → 1.5.0 · twizasolidarity unchanged in schema and version · 2026-08-14**

---

## 1. The defect

Three lines produced every piece of fake geography on this shop.

| Where | What it did |
|---|---|
| `views/templates/hook/quickorder_form.tpl` | `fd.append('city', '')` — the form had **no city field**, and the script posted an empty one |
| `controllers/front/submit.php` (validation) | `if (empty($city)) { $city = '-'; }` |
| `controllers/front/submit.php` (address) | `$addr->postcode = '00000';` — **no postcode field existed at all** |

Measured before the fix, over this shop's real data:

| | all addresses | delivery addresses on orders |
|---|---|---|
| Moroccan | 853 | 602 |
| city `-` | 643 | — |
| postcode `00000` | 706 (82.8%) | **599 (99.5%)** |
| informative postcode | 37 (4.3%) | **3 (0.5%)** |
| usable city | 95 (11.1%) | **2 (0.3%)** |

P17-B.2 built a correct address→region resolver and measured a **0.7% ceiling**
on what it could ever resolve. The ceiling was not the resolver's fault and not
the missing national dataset's fault. It was these three lines.

**Why the fabricated values were worse than missing ones.** A missing value
announces itself. `00000` is five digits and satisfies every structural test a
postcode can be given, so any downstream mapping would have resolved four
fifths of the shop to a single region and reported it as excellent coverage.
`-` behaves the same way for city matching.

## 2. A second defect, found while tracing the flow

`createAddress()` reused the customer's existing `Quick Order` address and
called `$existingAddr->update()` unconditionally.

`AddressCore::update()` mutates the row in place — it does **not** version — and
a PrestaShop order references its delivery address by id. So a returning
customer typing a new address silently rewrote the recorded delivery address of
**every order they had ever placed**.

Measured: **57 Quick Order addresses back more than one order, covering 156 of
this shop's 602 orders. One backs 35.**

Collecting better data would have made this worse: more real values overwriting
more history. It had to be fixed in the same phase.

## 3. The address flow, as it now runs

```
form (city + postcode fields)
   ↓ FormData: city and postcode sent verbatim
QuickOrderSubmitModuleFrontController::validateInput()
   ↓ QuickOrderAddressInput::validate($city, $postcode, $country->zip_code_format)
   ↓ refusal throws BEFORE any customer, address, cart or order exists
createAddress()
   ↓ existing address unused  → updated in place
   ↓ existing address IN USE  → retired (deleted = 1), new row created
   ↓ none                     → new row created
PrestaShop Address  (id_country from configuration, city + postcode as typed)
   ↓
[ later, separately ]  TWIZA GeographyResolver interprets it
```

## 4. The city contract

**Required.** Refused: empty, `-`, `--`, `.`, `/`, `City`, `ville`, `مدينة`,
`à définir`, `N/A`, `unknown`, `Maroc`, `Morocco`, `المغرب`, anything under two
letters, and characters `Validate::isCityName()` itself forbids.

**Preserved, never rewritten.** Only whitespace is touched — outer padding,
repeated spaces, zero-width and direction marks. Case, accents, script and
spelling are stored exactly as typed:

- `Casablanca` → `Casablanca`
- `casablanca` → `casablanca` (**not** canonicalised)
- `CASA` → `CASA` (**not** expanded)
- `Rbat` → `Rbat` (**not** corrected)
- `الدار البيضاء` → `الدار البيضاء`
- `M'Diq` → `M'Diq`

Canonical resolution belongs to P17-B.2. Quick Order captures; something else
interprets, later, with a reason attached.

The redundant `pSQL()` was removed **from the city only**. `ObjectModel::
formatValue()` escapes again, so `M'Diq` was being stored as `M\'Diq` — a
literal backslash in a real Moroccan town name. The same redundancy remains on
`firstname`, `lastname`, `address1` and `phone`; it is a real defect, it is not
geography, and it is left for a separate task.

## 5. The postcode contract

**Optional, and never invented.**

- Empty is a valid answer, stored as the empty string. `Address` does not mark
  `postcode` required and `Validate::isPostCode()` opens with
  `empty($postcode) ||` — so the empty string is what PrestaShop itself means
  by "no postcode".
- Non-empty must match the **country's own** `zip_code_format`, read from the
  installed country row (Morocco declares `NNNNN`), never a constant.
- `00000` is refused with its own message, separate from "malformed", so a
  customer who typed it is told what to do.
- `20 000` and `٢٠٠٠٠` normalise to `20000` — notation, not interpretation.

Answers to §5's four questions: **(A)** yes, Quick Order can ask for it, but not
require it; **(B)** no, Moroccan customers do not consistently know theirs;
**(C)** PrestaShop's own validation supports both a real value and an empty one;
**(D)** they leave it blank and the order proceeds.

## 6. History

An address **no order has used** is corrected in place — there is nothing to
protect and a row per edit would litter the account.

An address **an order already uses** is retired: `deleted = 1`, which is exactly
what `Address::delete()` does for a used address, and a new row is created for
the new details. Past orders keep pointing at the row they were placed against,
and it never changes again.

**No backfill.** Not one historical address, order or observation was rewritten.
The 599 orders carrying `00000` still carry it, truthfully recording what was
captured at the time. Any cleanup is a separate governed task.

## 7. Country

Native throughout. `id_country` comes from `PS_COUNTRY_DEFAULT` and **never**
from the request; `id_state` is only ever read from installed country data.
Morocco declares `contains_states = 0` and PrestaShop holds **zero** Moroccan
states, so no `id_state` is fabricated — which is also why no province field was
added (§8): there is no non-duplicative native place to put one. Province and
prefecture remain P17-B.2's job, derived from city and postcode.

Quick Order supports Morocco only today, and this phase did not widen that.

## 8. The boundary

```
QuickOrder  = CAPTURE
PrestaShop  = STORE
TWIZA       = INTERPRET
```

Held strictly. No Quick Order file names `twizasolidarity`, `Twiza\Solidarity`,
`CustomerLocalityResolver`, `ts_geo_`, `AllocationOpportunity` or
`TS_ALLOCATION`; no dependency is declared; nothing is gated on another module
being installed. A mutation inserting a resolver call is caught, and so is one
declaring the dependency.

The contract test asserts the **address**, not the resolver: a country id, a
city a resolver could look up, and a postcode of the shape the country declares.
It then feeds that address to the real resolver when twizasolidarity is present,
and skips cleanly when it is not.

## 9. What did not change

Order totals, TTC pricing, tax, COD semantics, stock, carrier selection,
customer association, reservations, the TWIZA contract, and the P8.5 extension
points. The geography path names no pricing, tax, stock or carrier API — a
scoped source guard asserts it, and a mutation inserting `Tax::getProductTaxRate`
is caught. `StockAvailable` is still only read, by the product check that still
runs before any address exists.

`TS_ALLOCATION_OBSERVATION_MODE` remains `observe`. No schema changed in either
module.

## 10. The TWIZA baseline moved, deliberately

Two twizasolidarity diagnostics fired the moment quickorder's version changed —
`quickorder_version_unexpected` and `quickorder_baseline_changed` — which is
what they exist for. The accepted baseline moved **1.4.2 → 1.5.0** in
`CartContextIntegrityRepository::EXPECTED_QUICKORDER_VERSION`, and the second
guard now resolves that constant instead of repeating the literal, so the two
cannot drift apart.

Three test assertions pinned `1.4.2`. A bare version literal detects that
something changed and says nothing about what, so alongside the new pin the
suite now asserts the properties the contract actually depends on:
`quickorder:beforeSubmit` is still dispatched, `actionQuickOrderBeforeValidateOrder`
is still fired, the submit controller still names no TWIZA, and the fabricated
geography has not come back.

## 11. Expected quality of new addresses

Historical coverage is **unchanged and is not claimed to improve** — 0.7%
ceiling, 599 orders still on `00000`. What changes is what a submission can now
produce:

| Submission | Result |
|---|---|
| `Casablanca` / `20000` | accepted — city and postcode both real |
| `الدار البيضاء` / `20250` | accepted — Arabic preserved |
| `Fès` / *(blank)* | accepted — postcode truthfully absent |
| `M'Diq` / `93100` | accepted — apostrophe intact |
| `-` / `20000` | **refused** — placeholder city |
| *(blank)* / `20000` | **refused** — empty city |
| `Casablanca` / `00000` | **refused** — fabricated postcode |
| `Casablanca` / `123` | **refused** — malformed postcode |

**100% of accepted submissions carry a usable city. 0% carry a fabricated
value.**

That is **INPUT QUALITY READY**. It is not **GEOGRAPHIC RESOLUTION READY** —
that still waits on the national province/city/postcode dataset P17-B.2 stopped
short of inventing.

## 12. Limitations

- Historical data is unchanged, and 99.5% of existing order addresses remain
  unresolvable. Only new checkouts benefit.
- No province or prefecture is captured; there is no native place for one.
- The kiosk display still special-cases `-` and `00000` when formatting an
  address. Correct for historical rows and harmless for new ones; left alone.
- The redundant `pSQL()` on name, street and phone fields remains.
- Client-side validation is deliberately looser than the server's: the browser
  cannot know the country's postcode format.
