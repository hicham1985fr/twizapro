# P8.5 — The multi-tab contract

Module `twizasolidarity` 0.8.1 · 2026-08-01

---

## 1. The guarantee

Every tab holds its own plan, and submits its own plan. Nothing is shared, so
nothing can be overwritten.

## 2. Where each token lives

| Place | Used? | Why |
|---|---|---|
| A hidden input in that tab's own block | **yes**, read once at load | Per-page by construction |
| A JavaScript closure | **yes**, after the DOM copy is blanked | Nothing else can reach it |
| The PrestaShop cookie | fallback only | One slot per browser — the defect itself |
| `localStorage` | **never** | Shared across tabs, and persists after the visit |
| `sessionStorage` | **never** | Shared across the tab's whole session, not scoped to a quote |
| A URL | **never** | Ends up in history, logs and referrers (ADR-109) |
| A log line | **never** | A token in a log is replayable by whoever reads it |

The DOM copy is cleared as soon as it is read. It has served its purpose by
then, and a token sitting in the page is one more place for a browser
extension, a screenshot or a support session to find it.

## 3. What was proven

Against the live database, with an isolated order harness:

| Case | Result |
|---|---|
| Tab A quotes 2, tab B quotes 5; cookie holds only B | as expected — the defect is real |
| Tab A submits with its own token | attaches to **A's** context; the stale cookie is flagged, not obeyed |
| Tab B submits with its own token | attaches to **B's** context |
| Tab B submits *before* tab A | both still attach correctly — order is irrelevant |
| A cookie overwrite between quote and submit | the POST wins; `cookie_post_mismatch` recorded |
| Nothing posted at all | the cookie still attaches, recorded as `legacy_cookie` |
| Tab A's token replayed on a third order | refused as `duplicate_order_unattached` |

## 4. Closing a tab

Nothing to clear. Each tab's token lives in that tab's page and closure; when
the tab goes, so does its copy, and no other tab is affected.

The cookie is the one shared thing left, and it is only ever a fallback. It is
cleared after a successful attachment and after a detected mismatch.

## 5. Expiry is per plan

Each quote carries its own `expires_at` — 30 minutes on the web, 10 at a kiosk.
Two tabs opened an hour apart expire an hour apart. Nothing about the transport
changed that.

## 6. Several live contexts is normal

Diagnostic 60 exists to say so. A customer with three product pages open has
three live contexts, and that is exactly what multi-tab looks like — not a
leak, not a duplicate, and not something to "fix". Somebody reading a context
list needs to know that before they go looking for a bug.

What *would* be wrong is two contexts bound to one order, or one context bound
to two — and both are impossible, enforced by unique keys (ADR-105).
