# GCC-20 — the candidate list of level-2 and level-3 actions, for the owner to tick

> ## ANSWERED 2026-12-20 — **level 2 is authorised, level 3 is not** («المستوى 2 فقط»)
>
> The owner authorised **the whole of level 2** (rows L2-1 to L2-6 of section 2, with L2-5 narrowed as recorded in
> [`DECISIONS.md`](DECISIONS.md)) and **none of level 3** (every row of section 3). The tick boxes below are kept as written so a
> reader can see what was put and what came back.
>
> **L2-5 is bounded by a rule, not a list**, because this document itself warned that "selected local operational settings" can
> quietly become anything. A setting is in L2-5's scope only if **all three** hold: it is per-market; changing it moves no money,
> grants no permission, publishes no legal text and does not alter whether a market may sell; and it is already writable from the
> admin panel by an employee with the same market scope. Any setting failing one of the three is a level-3 question or a new
> decision.
>
> **ALL SIX ARE BUILT, end to end, on 2026-12-20** — the backend, the Super Admin screens of `lavkooappseller`, and the refusals: another
> market's row, a monitoring grant holding every capability, a level this build does not implement, a missing capability, a stale second factor,
> and an employee whose own country scope does not include the row's market. What each changes and what each refuses is recorded in
> [`DECISIONS.md`](DECISIONS.md), with the engineering calls each settled. Six capability keys, each added in the change that gates a route with
> it, each withheld from a grant that names none: a key that gates no route would read as a power that exists.
>
> Before it, the grant path alone was opened: level 2 could be GRANTED and bought exactly what level 1 bought. Section 1a's door was retargeted at
> level 3 deliberately — `LevelsTwoAndThreeAreNotBuiltTest` proves level 3 is refused by the SERVICE, whoever calls it, and the two teeth that
> replaced level 2 in its data set are stronger: a level-1 grant holding every capability reaches no act of level 2, and a level nobody implemented
> opens nothing at all.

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

## 1a. The door that holds levels 2 and 3 shut, and what a tick has to change in it

**This section was missing when the list was first written on 2026-12-20, and its absence was the list's worst fault:**
it handed over thirteen rows to tick without saying that the door is held shut by a NAMED TEST, so a reader could have
thought a tick was a decision and not a change to a guard.

`tests/Feature/PlatformAdmin/LevelsTwoAndThreeAreNotBuiltTest` (9 tests, 149 assertions) holds it shut three ways, and
its own docblock says *"None of this decides anything the owner is owed: it holds the door shut and names who opens it."*

| | what it pins | what a ticked row must do to it |
|---|---|---|
| 1 | **Only level 1 can be granted** (until 2026-12-20; levels 1 and 2 can be granted now, level 2 with the place where the owner's approval is written, and level 3 cannot). The console refuses any other level, and so does the service it calls, whoever calls it | a level-2 or level-3 row needs the grant path to make a row the console today refuses — which is its own question: *who may hold level 2, and how is that row made* |
| 2 | **A grant row carrying a higher level opens nothing more.** A row written straight into the table — a restored dump, a SQL client — buys nothing, because no route and no answer reads the level as a permission. `GET /me` reports what the row says, which is the truth, and it buys nothing | the day a route reads `level >= 2`, this test fails. That failure is the point: it forces question 1 to be answered first |
| 3 | **A write route added later must carry the step-up.** **Eight** routes change anything today and every one changes a session, a sign-in or this phone — never business data. A ninth that changed business data with no fresh second factor is refused here rather than noticed in review | every row of sections 2 and 3 adds exactly such a route, so each must either carry `platform_admin_step_up` or be added to that test's own list **on purpose, with a reason** |

**So a tick is not only a decision: it is a change to this guard, made deliberately.** That is the property worth keeping.
(The figure in item 3 read "nine" until 2026-12-20, when it was counted from the route file rather than carried: there
are eight write verbs — four under `auth/`, two session revocations, two device rows — and the test's own constant names
those eight. Corrected in the docblock, with how it was counted.)

### What the safeties cost, measured — four of five exist, one does not

Every row below names the safety it needs. Four of those are mechanisms this platform already has, so a ticked row
reuses them rather than inventing them:

| safety | state |
|---|---|
| a capability key of its own | **exists.** `platform_admin_can:` plus `PlatformAdminGrant::NOT_GIVEN_BY_DEFAULT`, which already holds ten of the fifteen keys. A key added to that list is given to nobody retroactively — only `overview, markets, alerts, audit, sessions` come by default, and those are the original monitoring set |
| market scope | **exists.** `PlatformAdminGrant::countryList()`, where a damaged value grants NO market rather than all of them |
| a fresh second factor | **exists.** The `platform_admin_step_up` middleware, in use today on `GET exports/orders` alone |
| an audit line | **exists.** `AuditLogger`, with the chain and immutability tests beside it |
| **dual approval** | **DOES NOT EXIST ANYWHERE.** Searched 2026-12-20 across `app/`, `database/` and `tests/`: the only hits are the sales-channel returns policy, which is a different thing. Five of the seven level-3 rows below name dual approval as a safety they need, so **those five carry a second piece of work that is not in their row: building it.** It was not built speculatively, because a mechanism with no caller is dead code |

## 2. Candidate LEVEL 2 actions — daily operations

Drawn from GCC-20's own sentence: *review/assign support issues, request stock review, manage selected local
operational settings, approve authorized seller staff tasks as policy allows.*

| # | the action, in one line | the backend it would reuse | what it changes | the safety it needs | tick |
|---|---|---|---|---|---|
| L2-1 | **Assign a support issue to a named employee** within one market | the admin chat/support inbox (`people` permission) | one row's assignee; nothing a customer sees | capability key of its own, scoped to the market, audit line | ☐☑ **BUILT 2026-12-20** |
| L2-2 | **Ask a seller for a stock review** of a named product (a request, not a write of stock) | the restock-request path that the website and the panels already use | opens a request row; the seller still decides | capability key, market scope, rate limit, audit line | ☑ **BUILT 2026-12-20** |
| L2-3 | **Acknowledge an alert** — record that an operator has SEEN it. **Built WITHOUT the "so it stops being raised" half, deliberately: see the note below** | `alerts` (read today) | one row's acknowledged-by and -at | capability key SEPARATE from `alerts`, audit line | ☑ **BUILT 2026-12-20, narrowed** |
| L2-4 | **Add a note to a market's own operational log**, readable by the next operator | the audit logger | appends a line nothing acts on | capability key, market scope | ☑ **BUILT 2026-12-20** |
| L2-5 | **Change a market's non-financial operational setting** — the delivery window, the support telephone, the order-note template | `configuration` (read today), `BusinessSetting` per market | what an operator and a customer see in that market | capability key, market scope, a list of which settings are in scope and which are NOT, audit line with from and to | ☑ **BUILT 2026-12-20, scope named** |
| L2-6 | **Approve a seller-staff task** a policy already permits | `EnsureSellerPermission`, the seller-staff grants | one grant row | capability key, market scope, audit line, and a written policy saying which tasks | ☑ **BUILT 2026-12-20, as a REQUIREMENT and not a grant** |

> **L2-3 IS NARROWER THAN ITS ROW ASKED FOR, and this is the substantive decision the slice records rather than takes.** The row above was written as
> "acknowledge an alert **so it stops being raised to every operator**". What is built records that an operator has seen the alert and **silences
> nothing**: the alert keeps its severity and its place in `GET /alerts`, and gains the name of whoever acknowledged it.
>
> Three reasons, each of which would have to be answered before the suppressing half could be built:
>
> 1. **Suppression is a decision that an alert does not matter**, which the candidate list itself puts in a higher class. The owner's instruction for
>    level 2 says in as many words that no level-2 function may reach a level-3 action, and "this market's legal documents are not approved, so it
>    cannot take orders" is not a thing one operator should be able to take off six other operators' screens.
> 2. **The alerts of this platform are DERIVED, not stored.** There is no row to mark as handled: the list is computed afresh from the legal gate,
>    the stock of live products, the pending orders and the health signals every time it is asked. Suppressing one therefore means suppressing a
>    CONDITION — the alert would come back the moment it was recomputed unless something hid it, and what that something would hide is a true figure.
> 3. **Nothing stores an alert's history**, so a suppression could not be scoped to the episode it was made in. A condition that clears and is raised
>    again a month later would arrive already silenced, which is the failure mode that makes an operations screen worse than no screen.
>
> **The owner's decision, if the suppressing half is wanted:** for how long is an acknowledged alert hidden, from whom, and what un-hides it — and
> whether hiding it at all belongs to level 2 or to the class above. Until that is answered this remains as built. Recorded, not asked again.

> **L2-6 IS A REQUIREMENT ADDED AND NOT A GRANT, and that is the substantive call it settled.** The row says "approve a seller-staff task", and the
> owner's instruction for level 2 says in as many words that no level-2 function may grant a permission. The two are reconciled by what an approval
> DOES: the three tasks in scope -- `payouts.request`, `promotions.manage`, `staff.manage` -- are already keys of the shop's own permission catalogue,
> and an approved row only lets a permission the SHOP'S OWNER already delegated go on applying. Withholding one, or never deciding at all, can only
> narrow. So the platform's decision becomes necessary and the owner's delegation stops being sufficient, which is the opposite of granting. The row's
> "what it changes" column says "one grant row"; what is built writes **no grant row at all**, and the three tests named in
> [`DECISIONS.md`](DECISIONS.md) hold that an approval gives a role nothing it does not list and that the shop's owner is never held to a decision
> about their own shop.
>
> **The enforcement ships OFF** (`gcc.seller.task_approvals`), and off is answered before any query is run, so a seller's screens and tokens are byte
> for byte what they were before the table existed. **The owner's decision, if the requirement is to bite:** turning the switch on in a market, which
> takes those three tasks off every shop's team there until an operator decides each one, because with the switch on silence refuses. Recorded, not
> asked again.

**L2-5 is the one to read twice.** "Selected local operational settings" is the clause that can quietly become
anything, because `BusinessSetting` is where the platform keeps settings that are *not* operational as well. A tick on
L2-5 should name the settings, or it is a tick on the table.

> **THE SETTINGS ARE NAMED, and they are these three**: `support_telephone` (32 characters), `delivery_window` (120, as
> TEXT -- not a charge and not a carrier rule) and `order_note_template` (2000).
> `PlatformMarketOperationalSettings::SETTINGS` is the whole scope and every key outside it is refused with the list in
> the answer; `NOT_IN_SCOPE` names the eight an operator might reasonably look for beside them -- the currency, the
> activation state, the lifecycle, the legal entity, tax, commission, the payment gateways and the theme -- each with
> the reason it is somebody else's. The read answers both lists in its own meta, so the scope is readable from the API
> and not only from the code.
>
> **It is a NEW record, because none of the three was a per-market setting anywhere.** Measured on this installation:
> every per-market setting store that exists (`storefront_brand_`, `storefront_lifecycle_`, `storefront_legal_review_`,
> `storefront_tax_approval_`) is written by a CONSOLE COMMAND rather than by the panel, and `PlatformMarketConfiguration`
> reports `customer_service` as not kept per market at all. So the row's three settings did not exist to be changed;
> this slice is where they begin to.
>
> **Nothing on the storefront reads them yet**, so a Saudi shopper sees exactly what they saw before. The row's "what it
> changes" column says "what an operator and a customer see"; the operator half is built, and the customer half is a
> separate change behind a switch that ships off. That is deliberate and is the one part of this row still open.

## 3. Candidate LEVEL 3 actions — critical, and **NOT AUTHORISED** (the owner authorised level 2 alone, 2026-12-20)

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
