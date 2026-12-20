# GCC-20 — the candidate list of level-2 and level-3 actions, for the owner to tick

**Written 2026-12-20, and it opens nothing.** On 2026-12-19 the owner approved decision 46 of the closure report
(«ابدأ بالخمسة», recorded in [`DECISIONS.md`](DECISIONS.md): **the APPROACH** to GCC-20's write levels 2 and 3 — an
authorised class of actions is to be named one by one rather than the door opened wholesale. **He named no class**, so
nothing is authorised by that approval and **this document names no class either**: a session inventing one would be
weakening a security gate without authorisation. What follows is the enumeration his approval asks for, so the naming
can be a tick rather than an essay.

Read [`GCC-20-SUPER-ADMIN-MOBILE.md`](GCC-20-SUPER-ADMIN-MOBILE.md) first: it defines the three levels. Level 1 is
monitor-only and is what ships. Level 2 is daily operations. Level 3 is critical actions, and GCC-20 itself says of
them: *"Do not turn these on in the discovery task."*

## 1. What the Super Admin API serves TODAY, measured

Read from `routes/rest_api/platform_admin.php` on 2026-12-20: **24 routes**, and **every route that touches the
business is a GET**.

| what it is | routes | level |
|---|---|---|
| **Reads of the business** | `markets`, `overview`, `alerts`, `audit-logs`, `health`, `orders`, `returns`, `products`, `inventory`, `sellers`, `logistics`, `configuration`, `reports`, `me` | **1** |
| **A read that leaves the platform** | `GET exports/orders`, alone in being behind `platform_admin_step_up` as well as its capability | 1, with a second factor |
| **Writes that exist** | `POST auth/login`, `POST auth/mfa`, `POST auth/step-up`, `POST auth/logout`; `DELETE sessions`, `DELETE sessions/{id}`; `POST devices`, `DELETE devices/{id}` | **none of the three** — these are the session and the push device of the operator themselves, not an act on the platform |

So **there is no level-2 or level-3 action to switch on.** Every candidate below is a thing that would have to be
BUILT, which is why the tick is cheap to give and the work is not.

The fifteen capability keys a grant may carry (`App\Models\PlatformAdminGrant::CAPABILITIES`) are
`overview, markets, alerts, audit, sessions, health, reports, export, orders, returns, products, inventory, sellers,
logistics, configuration`. **Every one of them is a READ today.** A write action needs a key of its own — reusing a
read key would give the write to every grant that already holds the read, retroactively, which is the exact trap the
`CAPABILITIES` docblock was written to describe.

## 2. Candidate LEVEL 2 actions — daily operations

Drawn from GCC-20's own sentence: *review/assign support issues, request stock review, manage selected local
operational settings, approve authorized seller staff tasks as policy allows.*

| # | the action, in one line | the backend it would reuse | what it changes | the safety it needs | tick |
|---|---|---|---|---|---|
| L2-1 | **Assign a support issue to a named employee** within one market | the admin chat/support inbox (`people` permission) | one row's assignee; nothing a customer sees | capability key of its own, scoped to the market, audit line | ☐ |
| L2-2 | **Ask a seller for a stock review** of a named product (a request, not a write of stock) | the restock-request path that the website and the panels already use | opens a request row; the seller still decides | capability key, market scope, rate limit, audit line | ☐ |
| L2-3 | **Acknowledge an alert** so it stops being raised to every operator | `alerts` (read today) | one row's acknowledged-by and -at | capability key SEPARATE from `alerts`, audit line | ☐ |
| L2-4 | **Add a note to a market's own operational log**, readable by the next operator | the audit logger | appends a line nothing acts on | capability key, market scope | ☐ |
| L2-5 | **Change a market's non-financial operational setting** — the delivery window, the support telephone, the order-note template | `configuration` (read today), `BusinessSetting` per market | what an operator and a customer see in that market | capability key, market scope, a list of which settings are in scope and which are NOT, audit line with from and to | ☐ |
| L2-6 | **Approve a seller-staff task** a policy already permits | `EnsureSellerPermission`, the seller-staff grants | one grant row | capability key, market scope, audit line, and a written policy saying which tasks | ☐ |

**L2-5 is the one to read twice.** "Selected local operational settings" is the clause that can quietly become
anything, because `BusinessSetting` is where the platform keeps settings that are *not* operational as well. A tick on
L2-5 should name the settings, or it is a tick on the table.

## 3. Candidate LEVEL 3 actions — critical

GCC-20's own list, each measured against what exists.

| # | the action | the backend it would reuse | what it changes | the safety it needs | tick |
|---|---|---|---|---|---|
| L3-1 | **Switch a storefront to Active / Browse only / Paused** from the phone | the lifecycle already built and audited for the panel (`/admin/storefronts`, the four steps behind `storefront_lifecycle`, `AdminStorefrontLifecycleScreenTest`) | **whether a market can sell** | capability key, step-up, dual approval, state precondition, the readiness preflight, audit with from/to/reason/by | ☐ |
| L3-2 | **Alter a payment account, a credential or a settlement destination** | the payment-account and gateway-credential screens | **where money arrives** | step-up, dual approval, credentials never readable back, audit; a strong case for NEVER on a phone | ☐ |
| L3-3 | **Publish a legal policy** for a market | the legal-text screens already built and audited | what a customer is shown as binding | step-up, a qualified reviewer's sign-off recorded, audit with from/to | ☐ |
| L3-4 | **Release held stock** | the stock and reservation paths | what can be sold | capability key, market scope, step-up, audit | ☐ |
| L3-5 | **Change an employee's permissions** | the role form and `admin_country_scopes` | who can do everything above | step-up, dual approval, never self-granting, audit | ☐ |
| L3-6 | **Approve or refund an amount above a threshold** | the refund approval and wallet writers | **money out** | step-up, dual approval, a written threshold per market and currency, audit | ☐ |
| L3-7 | **Enable or disable an integration** | `ChannelAccountService`, whose `sales_channel.writes_allowed` / `writes_forbidden` audit actions already exist | whether orders and stock flow to a marketplace | step-up, audit | ☐ |

## 4. What a tick means, and what it does not

- A tick **names the class**; it does not build it. Each row is a slice of work with its own tests and its own gate.
- A tick does **not** authorise the action in production. Every row ships behind a switch that is off, as everything in
  this programme does, and turning a switch on in a market is a separate act.
- **No row may reuse a read capability key.** The `CAPABILITIES` list is explicit that adding to it hands the new key to
  every grant that names none, retroactively; a write key must therefore be added as not-given-by-default.
- **L3-2 and L3-5 are the two a reader should consider refusing outright on a phone.** One decides where money arrives;
  the other decides who may do the rest. Neither needs to be on a phone for the platform to run, and both are
  reversible only by someone who still has access.
- Until a row is ticked, the API stays as section 1 measures it: reads, plus the operator's own session and device.
