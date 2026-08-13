# SSP-2 — The authenticated cooperative area

Module `twizasolidarity` 1.8.0 · schema 18 · 2026-08-08

The module's **first front-office surface**. A window: it renders, and there is
no way to write through it.

---

## 1. The chain, end to end

```
PrestaShop customer session          ($auth = true — PrestaShop's own login)
        ↓
CooperativeContextService::resolve() (no arguments — nothing to forge)
        ↓
MembershipResolution::decide()       (pure; seven outcomes)
        ↓
CooperativeAccessPolicy              (five questions, in order)
        ↓
CooperativeSpaceReadModel::build(CooperativeContext …)
        ↓
CooperativeSpaceRepository           (every method takes the tenant first)
        ↓
cooperativespace.tpl                 (renders what it is given, decides nothing)
```

Each arrow narrows. None of them accepts an identifier from the request.

---

## 2. Route and authentication

| | |
| --- | --- |
| Controller | `TwizasolidarityCooperativespaceModuleFrontController` |
| Friendly URL | `/{lang}/module/twizasolidarity/cooperativespace` |
| Fallback | `index.php?fc=module&module=twizasolidarity&controller=cooperativespace` |
| Guard | `public $auth = true` — PrestaShop redirects an anonymous visitor to its own login with a back URL |

**No new authentication of any kind.** No SSP password, no SSP token, no SSP
cookie, no second session, no `Employee` account, no Multistore tenancy. A
cooperative user signs in exactly as any other customer does; the membership
decides what they then see.

Verified over HTTP: anonymous → `302 → /{lang}/connexion?back=…` in both
French and Arabic, and through the non-friendly URL too. The final page is
PrestaShop's login, `200`, containing **zero** cooperative data.

**No routing hook was added.** `getModuleLink()` produces the URL, so there is
no `moduleRoutes` handler to review.

---

## 3. The one hook SSP-2 adds

`displayCustomerAccount`. It resolves a context and, if the context is refused,
**returns an empty string**. An ordinary buyer sees no link, no disabled link,
and no hint that a cooperative area exists.

It reads no request value, writes nothing, and catches every throwable — a fault
in a cooperative feature must never take down an ordinary customer's account
page.

Being a cooperative user does not change what being a customer means. The
account page keeps every block it had.

---

## 4. Why a separate read repository

`OfferRepository::search()` and `AvailabilityRepository::allTrackedBalances()`
are correct for the back office, where seeing everything is the point. Calling
one from a cooperative-facing controller and filtering afterwards would put the
tenant boundary **in the caller** — the one place SSP-1 decided it must never
live.

So the SSP surface gets `CooperativeSpaceRepository`, in which:

- every method takes `int $idCooperative` **first**, with **no default**;
- every method returns nothing when it is zero — `profile()` null, the rest
  empty or zero;
- every SELECT carries the tenant in its WHERE clause (topic 597 counts them
  and requires **equality**, not "most");
- there is no `listForAdministration()`, no `countAll()`, no `search()`.

The class is `final`, so it cannot be subclassed into an unscoped variant.

---

## 5. What the page shows

Identity and standing · the viewer's role · four counters · their own offers
with their own prices · their own ledger balance · a plain list of what is not
available yet.

`SSP2_PRIVACY.md` classifies every field. Nothing about another cooperative
appears, and no market-wide aggregate exists to infer one from.

**Unavailable features are sentences, not disabled buttons.** A greyed-out
control is a promise; a sentence is a fact. The phase that ships the capability
replaces the sentence with the control.

---

## 6. Read-only, and provably so

- the template contains no `<form>`, no `<input>`, no `<button>`, no `submit`;
- the controller defines no `postProcess()` and issues no `INSERT`, `UPDATE` or
  `DELETE`;
- it names no writing service — not `StockLedgerService`, not
  `ReservationService`, not `StockPublicationService`, not
  `StockAvailableWriter`, not even `CooperativeMembershipService`;
- `CooperativeAccessPolicy::mayWrite()` refuses an **owner**, on its **own**
  rows, every ledger, catalogue and publication resource.

Two diagnostics watch it at runtime: `access_space_write_action_present` and
`access_space_trusts_request_cooperative`.

The only database writes SSP-2 can cause are the two SSP-1 already governed: an
employee managing a membership, and an audit event.

---

## 7. Front-end

One stylesheet, `views/css/ssp.css`, registered by the controller. Logical
properties throughout — `margin-inline`, `padding-inline`, `text-align: start`
— so Arabic mirrors without a second file. Topic 604 asserts no physical
`left`/`right` appears, because the theme learned the hard way that a physical
property is a bug you only see in one language.

The table scrolls inside its own `overflow-x: auto` box and becomes cards under
768 px; the page body never scrolls horizontally.

No Back Office CSS, no portal shell. SSP-3 and SSP-5 add sections **inside**
`.ts-space`, not around it.

---

## 8. Roles in SSP-2

`owner` and `operator` have **identical** permissions here, because SSP-2
exposes no mutation for a role to differ about. The distinction exists for the
resources SSP-0 reserved to the owner — legal documents and settlement
statements — and neither is shown yet.

No write privilege was invented to make the difference visible.

---

## 9. Boundaries this phase did not cross

`quickorder` untouched · `TS_CONTRACT_ENTRY_POINT` still absent · no
reservation, fulfilment, settlement or return created · `ActorType` unchanged ·
no Multistore · `authoritative_twiza` still refused · no catalogue write · no
`stock_available` write · Pilot 1 untouched.

## The read model's private eligibility rule is gone (SSP-3A, 2026-08-11)

SSP-2 answered "can this offer actually supply anything right now" itself,
inside `CooperativeSpaceReadModel`, because the domain did not answer it at all.
That private expression was **correct** — it was the only one of the five
consumers that checked `product.active` — and it was still a liability, because
a cooperative and the availability engine were free to disagree with no
mechanism keeping them in step.

The read model now **asks** `OfferSupplyEligibility` rather than deciding. What
a cooperative sees is what availability and replenishment see, by construction.
`CooperativeSpaceRepository::offers()` supplies the eight required facts.

Nothing about the surface changed: the offer is still **shown**, still marked
approved, and now carries `supply_ready = false` with `product_withdrawn = true`
rather than a bare boolean. Visibility is not eligibility — a cooperative whose
offer silently disappeared would file a support ticket. See
[SSP3A_ELIGIBILITY.md](SSP3A_ELIGIBILITY.md) and ADR-212.

## The window gained one door (SSP-3B, 2026-08-12)

SSP-2's surface is unchanged in everything it reads. What it gained is a POST
handler accepting one action name and eight commercial terms, and a form partial
included by the page.

Two things about that are worth stating where SSP-2's architecture is described,
because both are the phase's answers to questions SSP-2 left open:

**The read model asks the policy which controls to render.** SSP-2 established
that a capability the actor does not have is stated as a sentence rather than
shown as a disabled button. SSP-3B keeps that and goes further: a control is
rendered only where the command behind it would succeed, because the read model
calls `mayPerform()` per action per row rather than deciding for itself. An
operator does not see a submit button that would refuse them.

**Proposed and operational are never mixed.** The table row is what is in force;
the block underneath it is what has been asked for, labelled in every sentence.
A cooperative that misreads which price applies has been misinformed by the
template, and that is the reason the two are separate blocks rather than one
form pre-filled with current values.

The controller still issues no SQL of its own, still mentions no business
writer, and still takes no tenant from the request. Topic 598 asserts all three,
restated for a surface that now writes (ADR-215).
