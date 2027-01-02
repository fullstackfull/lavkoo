# Lavkoo GCC — Approved Architecture & Decision Register

**Canonical project:** Lavkoo GCC (earlier name: PharmacyKSA GCC)  
**Date:** 2026-11-12  
**Phase:** Approved functional planning; code architecture and migration remain **proposed until audit**.

## Core foundation (decided in previous planning discussions)

- One Laravel website/backend/admin, one Flutter **customer** app, and one Flutter **seller** app; support six GCC markets from the first architectural stage: Saudi Arabia (SA/SAR), UAE (AE/AED), Kuwait (KW/KWD), Qatar (QA/QAR), Bahrain (BH/BHD), Oman (OM/OMR). Countries are activated independently.
- One web domain with intended paths `/sa`, `/ae`, `/kw`, `/qa`, `/bh`, `/om`; visitors may explicitly switch stores. Manual choice takes precedence over IP inference.
- Distinguish **Country**, **Storefront**, **Legal Entity**, **Seller/Vendor/Shop**, **Warehouse/Inventory Location**, **Fulfillment Account**, **Sales Channel Account**, **Customer**. Do **not** repurpose legacy `shop_id` or `seller_id` for a country storefront without reviewing semantics.
- Separate legal selling company per country: invoicing, taxes, bank accounts, gateway accounts, settlements and accounting. Preserve historical order/legal snapshots.
- Independent products/catalogs, prices, SKUs, availability and inventories by country; deliberate admin-only cross-country product copying may exist, without shared stock or automatic price sync.
- One **fulfillment provider/source per product per country storefront**; no automatic fallback to another provider. Retain existing Torod, M5AZN, pools, reservations, synchronization, safety buffers, outbox and fulfillment adapters; support future country-specific providers. Order lines keep the chosen historical execution source.
- Payment integrations: preserve existing Paymob and MyFatoorah and examine work on Tabby/Tamara. Configure accounts by legal entity/store, market capability and merchant eligibility; never assume a provider supports every country/method.
- Keep marketplace/channel integrations and Odoo; review old and new branches before modifying.

## Approved numbered decisions

| ID | Decision | Meaning |
|---|---|---|
| GCC-07 | Independent theme per country; shared component library | Independent drafts/publishing and optional theme-copy; no cross-country accidental publication. |
| GCC-08 | One central category tree | Country-specific product catalog; category visibility may differ without cloning the hierarchy. |
| GCC-09 | Shared identity/components with web/app customization | Web and customer app can customize sections/layout separately. Audit seller-app theme/API impact too. |
| GCC-10 | Shared brand identity with country overrides | Global name/logo by default; override storefront display name and branding; legal entity identity stays separate. |
| GCC-11 | Legal policies approved per country | Copying a template creates a draft; each storefront needs approved country-specific published documents before selling. |
| GCC-12 | Per-store configurable pause | Browse-only, maintenance page, or redirect to default; preserve prior orders, payments, refund, support, and webhook processing. |
| GCC-13 | One customer identity across countries | One login; separate carts, orders, wallets and financial flows by storefront/legal entity. |
| GCC-14 | One staff login with multi-country/entity scopes | Keep existing role/module authorization while adding data/action scopes; enforce in backend and APIs. |
| GCC-15 | Country-local loyalty now | Independent points; future interoperability possible but **off** until specifically approved. |
| GCC-16 | Local and cross-border shipping by eligibility | Source storefront inventory and seller remain fixed; verify shipping provider, product restrictions, import/export, tax and destination. |
| GCC-17 | Central campaigns, local coupon rules | Central campaign may select markets; each store has its own amounts, currency, limits, eligible items and redemption. |
| GCC-18 | Central brands, shared base attributes with local extensions | Catalog products stay independent; category hierarchy central under GCC-08. |
| GCC-19 | Saudi Arabia initial default storefront | Admin can change default later, but selected default must be valid and operational. Since 2026-12-24 it is the first default and not a compulsory main market: the panel moves it to any country that is ready to sell, and no record changes owner with it. |

## Additional provisionally accepted operational constraints

- **Single-store / single-selling-entity checkout**: no cart containing stores of different countries/legal sellers in a single checkout. Audit legacy multi-vendor checkout/order split compatibility before final schema design.
- **Local pricing, not auto-FX**: each storefront has independent catalog prices in its market currency; no automatic conversion from Saudi prices to set another market's catalog.
- One customer can view own orders across countries where allowed, but local admins must not access unrelated-country customer transactions. Marketing/legal consents have correct scopes.
- Wallet balances and transaction ledgers are separate by store/legal entity/currency, with careful reconciliation of historical Saudi balances. No automatic transfers between legal companies.
- Legal, payment, taxes, shipping rules and sensitive accounts are NOT automatically inherited across companies. Safe branding/templates may inherit configurable global defaults.
- Checkout validates product eligibility independently of courier coverage, particularly regulated pharmacy/health goods; no automatic bypass on cross-border delivery.
- A store may be configured while inactive. Launch requires readiness and deliberate approval. Store suspension must not break previously created obligations.
- Shared caching, queue workers, routes, app-local caches, notifications, inventory and SEO must all be market-scoped; verify rather than assume this is implemented.

## Non-negotiable migration / compatibility guardrails

1. **No rewrite of working inventory/fulfillment, theme editor, Flutter dynamic theme, wallet/loyalty, payments or sales channels.** Expand and protect them.
2. Never change production or merge outstanding PRs without explicit approval. Preserve existing Saudi customers, order IDs, inventory histories, balances, payments, invoices and seller data.
3. Identify legacy `shop_id`, `seller_id`, `wallet_balance`, `loyalty_point`, active theme assumptions, SAR assumptions, global settings and cache keys.
4. Preserve vendor/seller business behavior, including the seller Flutter app; audit API v3/seller and seller app version gate.
5. Do not confuse old-repository PRs with PRs in new repos. Validate commits, branch ancestry, changesets and production deployment independently.
6. Audit first, document findings with file/path/SHA evidence, propose steps/tests/rollback, stop for owner approval.

## Legacy references for investigation (not current write targets)

- Older Laravel repository: https://github.com/fullstackfull/pharmacyksa98
- Older Flutter customer repository: https://github.com/fullstackfull/ksaapp98
- Legacy backend PRs #9 (channels), #10 (MyFatoorah), #11 (stock) reported merged there; #12 (Amazon), #13 (Trendyol), #14 (Noon), #15 (Odoo), #16 (guards) reported open there at last check. **Verify live status, and whether any commits exist in current `lavkoo`.**
- Legacy Flutter customer PR #1 (MyFatoorah) reported merged there. Verify transfer to `lavkooapp`.

Do not invent numbered GCC-01–06 labels from memory: their agreed *principles* are captured in the foundation section above.

## GCC-20 — Platform Super Admin in Flutter Seller App (approved business intent)

The existing seller app `fullstackfull/lavkooappseller` must also provide a **platform-owner Super Admin mode** with central oversight of all six country storefronts, drill-down per country/legal entity, KPIs/alerts, and access to expressly authorized administrative tasks. **This is a separate platform-admin principal**, not a seller or seller-staff token with expanded access. Preserve ordinary seller workflows and seller/staff data isolation. Authenticate via the backend's admin identity and appropriately secured admin mobile endpoints, with proper authorization and auditable sensitive actions. Begin with read-only monitoring; operational and critical actions require separate implementation and production approvals. Full scope and audit requirements: [GCC-20-SUPER-ADMIN-MOBILE.md](./GCC-20-SUPER-ADMIN-MOBILE.md).

## Owner decisions, 2026-11-22 — grading rule, webhook isolation, money defects, completion target

Recorded verbatim in substance from the owner's instruction of 2026-11-22. These are **approvals and definitions**, not merge or release authority: "لا Merge إلى main ولا Deploy ولا ترحيلات إنتاج أو تدوير مفاتيح دون موافقتي" stands unchanged.

### 1. The MET definition is settled (grading rule, applies to the whole tracker)

A criterion implemented in a **draft** pull request **may be recorded MET** when a **named test that covers its behaviour passed on a named commit** — **even if the feature ships disabled by default**. Dormancy is no longer a reason to hold a criterion at CODED.

This settles the question this project had left open and had been asked three times: D1-04 index 2 and D1-05 index 4 had been ruled MET on that footing while D2-07…D2-10 were held at CODED for it, and the register now agrees with itself.

**What it does NOT do, stated by the owner in the same breath:** it is not approval to merge or to deploy, and **"ولا ترفع أي معيار دون دليل فعلي"** — no criterion is raised without actual evidence. Three things therefore still hold a criterion at CODED, and each is a *different* reason from dormancy:

- **No test covers the criterion's wording** — the ordinary case, and the reason for the overwhelming majority of CODED criteria.
- **A criterion's own wording is only partly covered** — e.g. a criterion naming three verbs where one verb reads the wrong row.
- **The test manufactures the state it is meant to observe.** A test that creates the column with `Schema::table()` inside itself, on a schema the repository ships no migration for, proves the code and not the platform. This is the owner's earlier standing rule — *"لا تعتمد على اختبارات تصنع الحالة التي يفترض أن تكتشفها"* — and the MET definition does not override it.

### 2. GCC-21 — Payment confirmation isolated per company and gateway account (approved, staged)

Approved business intent: **a payment's expected confirmation address is bound to the payment when the payment is created**, and confirmations are isolated per selling company and per gateway account.

- The **public platform webhook address must stop confirming payments of companies that began under an independent company address**.
- Payments that **began under the platform address keep being confirmed there** — no historical payment is stranded.
- Delivery is **staged, with focused tests at each step**, and **the new refusal is not switched on until the initiation-side binding is complete**. Switching the refusal on first would strand live payments; this ordering is part of the approval, not an implementation detail.

### 3. Money defects to close before new axes

The refused order must take nothing, and no incorrect stock or return may be created: complete the PR 144 fix, and close the C-11 till and restock defects.

### 4. Completion target

After those defects close, continue every requirement of the six-country plan. The figure of record at the time of the decision was **532 MISSING**, to be reduced continuously until every programmatically implementable requirement is done.

### 5. Testing posture during development

Focused tests during development; the heavy comprehensive verification campaigns belong to the final phase. **A security or financial defect is never deferred for that reason.**

## 2026-11-23 — Owner decision: per-country wallets (GCC-15), and what it blocks

Recorded from the owner's instruction of this date. It settles a question two merged lanes had
answered differently, so read it before touching the wallet, the ledgers or storefront money.

1. **Each country has its own wallet in its own currency.** Paying across countries' currencies is
   forbidden, and so is converting a balance from one to another automatically. There is no single
   balance that spends everywhere.
2. **Wallet checkout stays closed in every country whose independent wallet is not implemented
   yet**, and the refusal is to be tested as the behaviour it is. This is already how main behaves:
   `EnsureWalletIsOpenInStorefront` answers 403 while a storefront trades in its own currency —
   because the balance is one number in the platform's money — and
   `tests/Feature/Storefront/StorefrontWalletClosedTest` pins it with nine tests, including that no
   order is saved and not a coin is taken. Nothing was rebuilt for this decision; it was already
   true and is now the written rule.
3. **E-05 ledger attribution is NOT to be merged until it agrees with the above.** It does not
   today: `WalletCheckoutLedgerTest` drives a wallet checkout in AE, KW, QA, BH and OM and expects
   200, which is the path item 2 forbids, so seven of its cases fail against main on both engines.
   Its migration also joins the list in `CustomerTablesAreNotRewrittenTest` of migrations that
   change a customer table the guard cannot name by reading the source — a deliberate gate, not a
   defect. Whoever resumes it should expect to replace those seven cases with the refusal, and to
   let the migration name its tables, rather than to weaken either guard.
4. Independent fixes merge once their required tests pass; **no production deployment.**

The seller app's version gate is a separate matter and is not a reason to lower a security
minimum: the shipped version is raised to meet the backend's published minimum, never the minimum
lowered to clear the lock.

## 2026-11-24 — Owner decision: the master storefront switch is not a kill switch (A1-02)

Asked which promise wins when `GCC_STOREFRONTS_ENABLED` is off — dormancy (the platform of today, nothing
narrowed anywhere) or a kill switch (the default market only) — the owner decided:

1. **The master switch off means legacy / dormancy**, to keep the Saudi behaviour compatible. The catalogue
   is not narrowed in that state, which is what every Saudi-compatibility test asserts today.
2. **A single market is closed through its own country settings and its storefront lifecycle**, never by
   turning the master switch off.
3. **Once more than one market is live, the master switch is not to be used as a kill switch.** That
   constraint is to be documented, and a check is to refuse operating actions that could expose another
   market's data.
4. **Orders, payments and refunds that already exist are still completed** even when a market stops taking
   new orders.
5. **No Saudi-compatibility test is to be changed to hide a conflict.**

What this settles, and what it costs: the state the switch creates once a second market holds rows — every
market's rows read as the default market's — is accepted as a state the platform must not be **operated**
in, rather than one the code silently corrects. So the remedy is procedural and guarded, not a change of
what the switch does: turn the switch back on, then close the country itself (`active` false in
`config/gcc.php`, or `php artisan gcc:storefront:state <CC> pause`). An attempt to make the switch narrow
the catalogue was written and backed out before this decision (handoff `2026-11-24-1900`); it is not to be
revived.

One finding from that attempt stands whatever the decision, and is recorded so nobody repeats it: the
narrowing must never be extended to `StorefrontCatalog::offers`, the cart's own gate. It compares a column
on a row the caller already holds in memory, so a row loaded without that column would be refused — which
would stop a Saudi installation selling its own products.

## 2026-12-19 — Owner decision: the five of the closure report, approved as recommended («ابدأ بالخمسة»)

Put to the owner as the five highest-impact items of [`OWNER_DECISIONS_AR.md`](OWNER_DECISIONS_AR.md) §8, each with its options
and a recommendation; he answered **«ابدأ بالخمسة»** — start with the five — which approves the recommendation in each, and
nothing wider. Every row below states what that approval covers and, where it is less than the whole decision, what it does not.

| # | What was approved | What it does NOT authorise |
|---|---|---|
| **40** | **Branch protection on `main` in all three repositories**, exactly as [`BRANCH_PROTECTION.md`](BRANCH_PROTECTION.md) sets it out: a pull request with one approving review and code-owner review, no deletion, no force push, and the THREE required checks named there — never the two deployment-overlay jobs, which are red on every pull request by design | **It cannot be applied from a session.** The ruleset endpoint answers `Write access to this GitHub API path is not permitted through this proxy` (403), and `branches/main/protection` needs repository admin. It was an administrator's act, approved and waiting. **Taken back by the owner on 2026-12-24, decision 11: no branch protection for now.** |
| **37** | **Restate the eleven criteria** whose behaviour was chosen deliberately and whose wording was never updated, each to the wording its own row recommends | A restated criterion is **not** thereby MET. The ruling settles the WORDING; a mark moves only where the evidence already covers the new words |
| **56** | **Withdraw the nine criteria whose subject no longer exists** — the conflicts, stacked bases, merge order and read CI state of a set of open pull requests — with the reason recorded on each. The denominator becomes **1,766** | Not a raise to MET. They are withdrawn as unmeetable, which is why the denominator moves rather than the numerator |
| **46** | **The APPROACH to GCC-20's write levels 2 and 3**: an authorised class of actions is to be named one by one rather than the door opened wholesale | **No class is named yet, so nothing opens.** «ابدأ بالخمسة» approves the method and not a list, and a session may not invent one: that would weaken a security gate without authorisation. What follows is the enumerated candidate list for the owner to tick |
| **1** | **E-01 option 2 — the per-market account becomes the authority MARKET BY MARKET**, reversibly, with the customer column kept as the SUM throughout. This agrees with the per-country wallet decision of 2026-11-23 | **The backfill on real data is a separate authorisation and was not given.** `writes_for` ships EMPTY, so no balance moves until a market is listed, and listing one is still the owner's act |

**The column stays the sum for as long as any market is listed.** That is in the design and is not an optimisation to drop later:
it is the whole reason option 2 is reversible, and dropping it turns option 2 into option 3, which is not what was approved.

---

## 2026-12-20 — Decision 37 carried out: the eleven criteria are restated, and all eleven then went to MET

Decision 37 of the closure report, approved above, ruled that the eleven criteria whose behaviour was chosen deliberately and whose
wording was never updated be **restated, each to the wording its own row of [`OWNER_DECISION_REGISTER.md`](OWNER_DECISION_REGISTER.md)
recommended**. That is now done, in the tracker, with **the wording each replaced quoted verbatim on its own row** and the ruling named
on it by date — so a reader can see exactly what changed, and undo it, rather than find a criterion that has quietly become true.

**All eleven then moved to MET, which is the part to check hardest.** The ruling settles the WORDING and proves nothing; a mark was
allowed to move only where the evidence **already** covered the new words, and each row names the test that covers them and what the
restatement does *not* buy. Nine were CODED and two — `f:47` and `m:1412` — were MISSING.

| | before | now |
|---|---:|---:|
| criteria (the denominator) | 1,766 | **1,766** (unchanged — nothing left or joined the count) |
| MET | 1,593 | **1,604** |
| CODED | 96 | **87** |
| MISSING | 77 | **75** |
| proven by a passing test | 90.2% | **90.8%** |
| open questions / criteria they unblock | 55 / 108 | **54 / 97** |

**The proven share rose because eleven criteria were re-worded on the owner's ruling, not because anything was built.** That sentence is
in [`STATUS.md`](STATUS.md) and in the register's answered section as well, because a figure that moved for a bookkeeping reason has to
say so wherever it is quoted.

**What makes the move checkable rather than merely asserted.** `tests/Unit/Ci/TheElevenRestatedCriteriaCarryTheWordingTheOwnerRuledTest.php`
holds each of the eleven to the exact wording ruled **together with its MET mark** — either can be moved without the other, and this one
ruling moved both — to the old wording still being quoted on the row, and to the row still naming the ruling that moved it. It also
holds the register's section to its ANSWERED form, so the question cannot read as open while the marks read as moved. It caught two real
gaps on its first run: `m:541` and `i:660` had quoted only the clause that changed rather than the whole wording they replaced, and both
were corrected rather than the guard relaxed. **Editing a criterion's text until it becomes true is the one move that would make the
completion percentage meaningless**, so what the guard buys is that these eleven cannot be re-worded a second time without another
ruling, and that a session which touches one of them must touch the guard too and say why.

**What this decision does NOT do.** It closes no gap in the platform: every behaviour described by the eleven is exactly what it was
before the ruling. `d:424`'s failure hook is still off the unauthenticated path; `i:683`'s console command still takes the four steps
and still files `system` as the actor, with its `--as` switch OFF; `m:963`'s deletions and dependency-manifest changes are still
refusals the overlay will not carry; `m:541` still has no column keyed by legal entity, and the day a country may hold two companies
that row goes back to MISSING by its own test's assertion; and `m:946`'s 231 open coverage gaps are untouched.

---

## 2026-12-20 — Decision 1 carried out: E-01 option 2 is the design, and it moved no mark

Decision 1, approved above, chose **option 2** of [`OPEN-E01-WHICH-BALANCE-IS-THE-AUTHORITY.md`](OPEN-E01-WHICH-BALANCE-IS-THE-AUTHORITY.md):
the per-market account becomes the authority for a WRITE, market by market, reversibly, with the `users` column kept as the SUM throughout.
Carried out means recorded, measured and corrected — not built, because **it was already built**.

**The step a session could take was step 4 of the brief's plan, and it was taken before the decision arrived.**
`app/Services/Wallet/MarketBalanceAuthority.php` is the write authority and enforces all three rules of `config/gcc.php`'s `writes_for` in
code rather than trusting the configuration: a market reads its own account before it writes to it, the account must already be open or the
movement is REFUSED and logged as the configuration error it is, and the mirror stands down for a listed market. It is driven by
`MarketWritesToItsOwnAccountTest`, `EveryWalletWriterWritesToTheMarketsAccountTest` and `MarketPointsStayInTheirMarketTest`, and it ships
OFF — `writes_for` is empty, so every movement still goes to the one column exactly as it does today.

**Two documents said that slice did not exist, and both are corrected.** The brief and the question paper each stated that the plan "names
no slice in which a market's account becomes the authority for a WRITE" and that the six criteria below were MISSING for that reason. Both
sentences were false when the decision was taken; five of the six read CODED. The question paper now carries the row-by-row table and the
brief now carries the plan measured step by step against today.

**THE APPROVAL MOVED NO MARK, AND THAT IS THE MEASUREMENT, NOT A HEDGE.** Each of the five CODED rows says in its own words that it is
CODED for two reasons: `writes_for` ships empty, and listing a market needs the backfill rehearsed on a disposable copy of the real
database with `wallet:reconcile` reporting zero unexplained. **That rehearsal is exactly the authorisation the approval withheld** — "the
backfill on real data is a separate authorisation and was not given". So choosing option 2 settled the design and unblocked nothing.

| the brief's id | the criterion | mark | moved? |
|---|---|---|---|
| E-26 | `e:28` a gateway top-up of legal entity X credits only entity X's wallet | CODED | no |
| E-46 | `e:48` points earned on a KW order leave the SA points balance unchanged | CODED | no |
| E-47 | `e:49` converting KW points credits only the KW wallet at the KW exchange rate | CODED | no |
| E-352 | `e:377` the reward is credited to the wallet of the market where the order was placed | CODED | no |
| E-413 | `e:438` the credit goes to the wallet of the market where it was made | CODED | no |
| E-350 | `e:375` one reward is one amount on a multi-currency store | MISSING | no — but **its stated blocker is answered**, and the row now says so and names what replaced it |

**What one further word would do.** Authorising the structure-and-data copy and the rehearsal on it — steps 1 to 3 of the brief's plan,
which touch no live system — is what turns these six from "waiting on the owner" into work. Steps 5 to 7 then follow on the copy, and the
first real market is a separate decision again, with Saudi Arabia switched over last or never. Nothing in this entry asks for that word; it
records what it would unlock.

---

## 2026-12-20 — Decision 46 carried out: the candidate list exists, and nothing is open

Decision 46 approved **the approach** to GCC-20's write levels 2 and 3 — name an authorised class of actions one by one
rather than open the door wholesale — and **named no class**. The deliverable that approval asks for is now written:
[`GCC-20-WRITE-LEVELS-CANDIDATE-LIST.md`](GCC-20-WRITE-LEVELS-CANDIDATE-LIST.md), thirteen candidate actions with a tick
box each (six at level 2, seven at level 3), every one carrying the backend it would reuse, what it changes, and the
safety it needs. **It names no class and opens nothing**, because inventing one would weaken a security gate without
authorisation.

**What the enumeration found, and it was not what the question assumed.** Read from `routes/rest_api/platform_admin.php`
on 2026-12-20: the Super Admin API serves **24 routes and every route that touches the business is a GET**. The only
writes are the operator's own session (`login`, `mfa`, `step-up`, `logout`, session revocation) and their own push device
(`POST devices`, `DELETE devices/{id}`). So **there was never a level-2 or level-3 action switched off waiting to be
switched on** — each candidate is work that would have to be built. The tick is cheap; the work is not.

**And all fifteen capability keys are reads.** `App\Models\PlatformAdminGrant::CAPABILITIES` holds
`overview, markets, alerts, audit, sessions, health, reports, export, orders, returns, products, inventory, sellers,
logistics, configuration`, and the list's own docblock says why a write must never reuse one: a grant that names no
capability holds every one of them, so adding a key hands it to every such grant retroactively. Each ticked row therefore
needs a key of its own, added as not-given-by-default.

**Two rows the list says to consider refusing outright on a phone**, and this entry repeats it rather than leaving it in a
table: altering a payment account, credential or settlement destination (**where money arrives**), and changing an
employee's permissions (**who may do everything else**). Neither needs to be on a phone for the platform to run, and both
are reversible only by somebody who still has access.

Until a row is ticked the API stays as measured: reads, plus the operator's own session and device.

---

## 2026-12-20 — Owner decision: the structure-and-data copy is authorised («أصرّح بنسخة البيانات»)

Put to the owner as the one word that would turn E-01's six criteria from *waiting on him* into work; he answered
**«أصرّح بنسخة البيانات»**. This is **step 1** of the transition plan in
[`OPEN-E01-DECISION-BRIEF.md`](OPEN-E01-DECISION-BRIEF.md), and it was the step every one of the six was stopped at.

| | |
|---|---|
| **Authorised** | A structure-and-data copy of the real database onto a disposable host, and, **on that copy only**, the reconciliation (step 2), the backfill rehearsal dry-then-write (step 3), the read switch for one market (step 5) and the write switch for the same market (step 6) |
| **NOT authorised, and unchanged** | **Step 7** — listing a real market in `writes_for` so real balances move. It is a separate decision, it comes after the rehearsal reports, and **Saudi Arabia is switched over last, or never** |
| **Also unchanged** | No deployment, no migration on production, no real payment, and the column stays maintained as the SUM of the accounts for as long as any market is listed |

**This session cannot take the copy, and the runbook says so first rather than last.** Three reasons, each sufficient:
the session's network reaches no production database host, and widening its allowlist for a rehearsal is not a thing to
do; a production credential handed to a session exists in one more place than it did; and real customer financial
records must not land in an ephemeral container, which would be an export of production data in all but name and needs
its own approval separately from this one. So the act is an operator's.

**What was written instead:** [`E01-REHEARSAL-RUNBOOK.md`](E01-REHEARSAL-RUNBOOK.md) — the runbook for a person with a
shell, with the exact commands, the figure each step must report before the next starts, the way back per step, and the
two guards that make a mistake hard: every command takes **`--expect-database=`**, which refuses to run unless the
connected database has exactly the name given, and **`wallet:backfill-market-accounts` refuses to write unless the
balances reconcile with nothing unexplained**, running that proof itself rather than trusting a flag.

**The runbook names the one way the rehearsal can lie**: `--explained=<file>` takes user ids whose difference an
operator has investigated, and an id put in that file without evidence turns the gate into a formality. It is written
there in those words.

**No mark moves on this decision either.** `e:28`, `e:48`, `e:49`, `e:377` and `e:438` stay CODED and `e:375` stays
MISSING. What they waited on was *permission for the rehearsal*; now they wait on *the rehearsal's report*, which is a
different sentence and not a smaller one. The rows are updated to say exactly that.

**Corrected on 2026-12-22, on the owner's instruction of that day that MET keeps its definition of 2026-11-22 and no other.** The
rehearsal's report is a condition for LISTING A REAL MARKET, which is step 7, and never for a mark: by that definition a behaviour that
ships switched off is proved by a named test on a named commit. So the paragraph above gives the wrong reason for all six. `e:375` waits on
nobody: its rule is decided and its test passes (financial decision 11, below). `e:28`, `e:48`, `e:49`, `e:377` and `e:438` stay CODED because
CODE is missing, and it was measured: a listed market's wallet does not open, a market that is not listed still reads the whole column, and
no writer opens an account for a customer's first credit. Their rows name it. Nothing else moves: `writes_for` ships empty, and step 7 is
still a decision of its own.

**And the runbook itself could not be followed as printed**, which was found the same day by walking it: the command that fills the accounts
checked the database it was given and wrote through the application's own connection. Both are corrected, with the date, in the runbook.

---

## 2026-12-20 — GCC-20's write levels: the groundwork is done and NO CLASS WAS NAMED

The owner answered **«أحدد فئة GCC-20»** — *I specify the GCC-20 class*. **No class is in that message**, so none is
authorised and none was invented here. Decision 46's own record says why that matters: «ابدأ بالخمسة» approved the
METHOD and not a list, and a session inventing one would weaken a security gate without authorisation. What was done
instead is the groundwork any ticked row needs, measured rather than assumed.

**The list's worst fault was found and fixed: it never named the door.**
[`GCC-20-WRITE-LEVELS-CANDIDATE-LIST.md`](GCC-20-WRITE-LEVELS-CANDIDATE-LIST.md) handed over thirteen rows to tick
without saying that levels 2 and 3 are held shut by a NAMED TEST, so a reader could have thought a tick was a decision
rather than a deliberate change to a guard. `tests/Feature/PlatformAdmin/LevelsTwoAndThreeAreNotBuiltTest` (9 tests,
149 assertions) holds it three ways — only level 1 can be granted; a grant row carrying a higher level buys nothing
because no route reads the level as a permission; and a write route added later must carry the step-up. The list now
carries that table and says, per way, what a ticked row has to change in it.

**One figure was wrong on that door, and it is corrected.** Its docblock said *"Nine routes change anything today"*.
Counted from the route file on 2026-12-20: **eight** — four under `auth/`, two session revocations, two device rows —
and the test's own `SESSION_AND_DEVICE_WRITES` names those eight and no ninth. The docblock now reads eight and says how
it was counted. A reader counting the bolts on this door is entitled to the right number. The test stays green (8 / 131).

**The five safeties every row names, measured: four exist, one does not.** The capability key
(`NOT_GIVEN_BY_DEFAULT`, already holding ten of fifteen keys, so only `overview, markets, alerts, audit, sessions` come
by default), the market scope (`countryList()`, where a damaged value grants NO market), the fresh second factor
(`platform_admin_step_up`, in use today on `GET exports/orders` alone) and the audit line (`AuditLogger`) all exist and
would be reused. **Dual approval exists nowhere** (as measured then; since 2026-12-22 it exists in the panel, `g:297` and `l:333`, and still not in this API) — searched across `app/`, `database/` and `tests/`, the only hits
being the sales-channel returns policy, a different thing. **Five of the seven level-3 rows name it as a safety they
need, so those five carry a second piece of work that is not written in their row: building it.** It was not built
speculatively here, because a mechanism with no caller is dead code and this programme does not ship that.

**Nothing was opened.** The API still serves what it served: reads, plus the operator's own session and push device.
The tick is still the owner's, and it is now a tick with the real cost of each row visible beside it.

---

## 2026-12-20 — Owner decision: GCC-20 **level 2 only** («المستوى 2 فقط»), and the first slice of it

Put to the owner as the one decision left of the five; he answered **«المستوى 2 فقط»**, then **«اكمل حتى تنهي لا تسالني»** — carry
on to the end and do not ask. So the engineering calls below were taken under the standing delegation and are recorded rather than
put back to him.

| | |
|---|---|
| **Authorised** | **GCC-20 level 2, daily operations** — the class as a whole. The six candidate rows L2-1 to L2-6 of [`GCC-20-WRITE-LEVELS-CANDIDATE-LIST.md`](GCC-20-WRITE-LEVELS-CANDIDATE-LIST.md), subject to the narrowing of L2-5 below |
| **NOT authorised** | **Level 3, critical actions — every one of its seven rows.** Switching a storefront, altering a payment account or settlement destination, publishing a legal policy, releasing stock, changing permissions, approving or refunding above a threshold, enabling an integration. GCC-20 says of them: *"Do not turn these on in the discovery task"*, and the owner authorised level 2 **alone** |
| **Unchanged** | No merge to `main`, no deployment, no production data, no country activation. Every row still ships behind a switch that is off, and turning one on in a market is a separate act |

**L2-5 is narrowed, and this is the engineering call the list itself demanded.** The row read *"change a market's non-financial
operational setting"*, and the list warned in its own words that this *"is the clause that can quietly become anything, because
`BusinessSetting` is where the platform keeps settings that are not operational as well. A tick on L2-5 should name the settings, or
it is a tick on the table."* Rather than invent a list of keys that would drift, **L2-5 is bounded by a three-part rule, and a setting
is in its scope only if all three hold**:

1. it is **per-market** — changing it changes one market and no other;
2. changing it moves **no money**, grants **no permission**, publishes **no legal text** and does not alter whether a market may
   **sell**; and
3. it is **already writable from the admin panel** by an employee holding the same market scope — so the phone grants no power that
   the panel does not already grant to the same person.

A setting failing any one of the three is a level-3 question or a new decision, not an L2-5 setting. The rule is closed and
checkable, which a list of keys is not, and the test that ships with L2-5 will assert it per setting.

### The first slice, done today: level 2 can be granted, and it buys nothing

By the door's first rule, **nothing else in level 2 can be reached until a level-2 grant can exist**: the console and the service
both refused every level but 1. So the slice is the grant path and only that:

- `PlatformAdminGrant::LEVEL_DAILY_OPERATIONS = 2` and `LEVELS_THAT_MAY_BE_GRANTED = [1, 2]`, so widening the API later is a change
  in **one list** and nowhere else.
- `PlatformAdminGrantService::requireKnownLevel()` refuses anything outside that list, **whoever calls it** — so **level 3 is refused
  by the service and not merely by a console somebody could bypass**.
- The console's two messages now tell the truth about what level 2 buys.

**It buys nothing, and that is the property that was kept rather than weakened.** No route and no answer of this API reads the level
as a permission, so a level-2 grant is answered byte for byte as a level-1 grant is — which
`LevelsTwoAndThreeAreNotBuiltTest`'s second rule asserts, with level 2 still in its data set. **The grant path was opened ahead of
the first action on purpose: two changes, two reviews, rather than a new power and a new door in one breath.**

The door's first rule was retargeted deliberately, not relaxed: it was *"only level 1 can be granted"* and is now
`test_level_three_cannot_be_granted_whoever_asks_and_the_two_that_can_are_written` — the five refusals (0, 3, 4, 99, −1) with the
message asserted, both grantable levels actually granted and counted, and a reflection check that the class carries exactly two level
constants plus the list, **so nobody reads it and believes level 3 is implemented**. 8 tests, 134 assertions, green.

---

## 2026-12-20 — GCC-20 level 2, slice L2-1: a support issue is assigned, and the class is a second question

The owner wrote **«اعتمد التنفيذ الحالي كأساس للمستوى الثاني. استمر الآن دون الرجوع إليّ لتنفيذ جميع الوظائف الست المعتمدة L2-1 إلى L2-6»**, with eight
requirements: the backend APIs; **a capability of its own per action, never given to the old capabilities**; isolation by country, company and the
EMPLOYEE's scope; step-up, audit and the security controls; **the six wired to the Super Admin screens of `lavkooappseller`, not the backend alone**; no
level-2 function granting a permission or reaching level 3; tests from the interface through the API to the database, the security refusals and an
attempt on another country included; and level 1 and the ordinary seller functions untouched.

**L2-1 is built, end to end.** `GET platform-admin/v1/support-issues?market=` and `POST platform-admin/v1/support-issues/{id}/assignee`, the
`support_assignment` capability, the Super Admin tab and screen, and 17 cases driving the act through the API to the row.

### The four engineering calls this slice settled, and why each is where it is

**1. The CLASS is asked for by a middleware of its own, and a level nobody implemented is REFUSED rather than read as a higher one.**
`platform_admin_level:2` asks two things: that the grant's level is one that MAY be granted
(`PlatformAdminGrant::LEVELS_THAT_MAY_BE_GRANTED`), and only then that it is at least the level the route names. Without the first half a row at
level 3 — which the console and the service both refuse to make, so one exists only where somebody wrote it straight into the table — would have bought
every act of level 2 by arithmetic. The day level 3 is authorised it goes in that list and the middleware needs no change at all.

**2. The order is the capability, then the class, then the second factor.** An operator who does not hold the key is told which key they lack, which is
the answer they can act on, and every walk of this API's capabilities keeps meaning what it meant. The class then refuses the operator who DOES hold
the key and is not of the class — which is exactly the owner's second requirement: **a daily-operations key added to a monitoring grant does not make a
monitor an operator**, and `LevelsTwoAndThreeAreNotBuiltTest` now proves it with a grant holding EVERY capability at level 1 reaching not one act. The
factor is asked for last, so nobody proves one for an act they may not make at any freshness.

**3. A capability key is added in the change that GATES a route with it, and in no other.** Six keys were written and five were taken out again before
this was committed: a capability that gates no route is a grant nobody can use for anything, which reads as a power that exists. So
`CAPABILITIES_OF_DAILY_OPERATIONS` holds one entry today and grows one act at a time, and `CapabilitiesTest` fails on any key that gates nothing.

**4. A support issue had no market, and the market had to become a recorded fact before an act could be isolated by it.** `support_tickets` carried no
country and no assignee; four nullable columns were added, with no backfill, and a row that records no market is the DEFAULT market's — the rule every
market-bearing table of this platform follows, because every issue raised before the column existed was raised in the only storefront there was. The
narrowing only narrows: no other market reads an unmarked row, even for an operator who may see every market.

### What the slice refuses, measured

| | |
|---|---|
| An issue of a market the operator may not see | `403 market_not_allowed`, and nothing is written |
| A monitoring grant holding every capability | `403 level_not_allowed`, naming the level required and the level held |
| A grant at level 3, 4 or 99 | the same refusal, because a level this build does not implement opens nothing at all |
| No `support_assignment` in the grant | `403 capability_not_allowed`, before the class is even asked |
| No second factor proved minutes ago | `403 step_up_required` on the ACT; the read of the same part asks for none |
| **An employee whose own country scope does not include the issue's market** | `422 assignee_not_in_market` — so one market's work cannot be put on another market's employee by an operator who may see both |
| An employee who does not exist, or whose account is off | one `422 assignee_not_available` for both, so a list of ids cannot be sorted into "exists" and "does not" from a phone |
| Before the migration has run | `503 support_issues_not_migrated`, as the API's own gate answers before its tables exist |

**It grants nobody anything.** The act writes three columns of one row — who, when, by whom — and the test holds the admins, the country scopes and the
platform grants byte for byte across it. What the customer wrote never leaves the platform: the server's own rendered fixture is the proof, because the
issue it renders was raised with a customer and a message and neither member is in the body at all.

### What is NOT done

L2-3 to L2-6 are not built. Their capability keys are deliberately absent. The seller-facing half of L2-2 (a seller seeing the stock review asked of
them) is a separate piece and is not in the owner's instruction, which asks for the Super Admin screens.

## 2026-12-20 — GCC-20 level 2, slice L2-2: a seller is ASKED to review the stock of one product

`GET platform-admin/v1/stock-reviews?market=` and `POST platform-admin/v1/stock-reviews`, gated `platform_admin_can:stock_reviews` → `platform_admin_level:2`
→ `platform_admin_step_up` on the write, with the screen `platform_admin_stock_reviews_screen.dart` behind the same capability and the same level class.

**IT WRITES NO STOCK.** The act inserts one row of `platform_stock_reviews` — the product, the seller it is asked of, the market, the company, who asked,
when, and an optional note — and `DailyOperationsStockReviewsTest::test_asking_writes_no_stock_and_touches_no_product_row_at_all` holds the catalogue and
the sellers byte for byte across it. The seller still decides: nothing in the platform's hands changes a figure the seller owns.

### The engineering calls this slice settled

1. **The rate limit is the open request itself, not a clock.** A second ask for a product whose last ask is still open is refused `409`. A per-minute
   limiter would let a market be asked the same question twenty times in twenty minutes; one open question per product is the limit the row can
   enforce by itself, with no state outside the table, and it is the limit a seller experiences.
2. **One answer for every product that has no seller to ask.** In-house, pending, deleted and absent all answer `422 product_has_no_seller`. A platform
   operator asking after a product they may see learns that it cannot be asked, and learns nothing about a shop's standing from the shape of the refusal.
3. **The company is read where the installation records one, and recorded as absent where it does not.** `products.legal_entity_id` arrives in a migration
   of its own, so `PlatformStockReviews` asks `Schema::hasColumn` once and writes `null` where the column is not there. A row that cannot name a company
   says so rather than guessing one from the market.
4. **Nothing closes an ask, and that is said rather than hidden.** `closed_at` and `closed_by` are written by no route in this slice, so in practice the
   open-request limit is permanent until either the seller's own surface or an operator's close action exists. Both are outside this instruction.

### The guard that had to be told the truth, not relaxed

`ReverseIsolationTest::test_the_platform_code_never_reaches_for_a_seller_credential_or_the_session_guards` forbade the spellings `Seller` and `seller_`
in every file of the area, and the ask names the seller it is for. The spellings were never the property the test is named for: the area has read a
seller's own data without either of them since long before any write level — `PlatformMarketFigures::sellersOfMarket()` joins `sellers` and takes
`sellers.status` and `sellers.stock_limit`, `VendorController` answers a market's shops from it, `PlatformMarketOperations` answers a market's shop
principals — and the test was green over all of it, because `leftJoin('sellers', ...)` carries no capital S and no underscore. What the two spellings
DID hide is that `password` was never on the list, so a file of the area could have read it straight off the sellers table and nothing would have said
so. So the spellings are replaced by the thing itself: the session guards stay named, the seller's own classes and guard are named, and a second walk,
`test_a_platform_file_that_reads_the_sellers_table_names_no_credential_of_one`, asserts both that no reader of that table names a credential column of
one and that the readers are exactly the two files that say what they read it for. The guard bites strictly more after the change than before.

## 2026-12-20 — GCC-20 level 2, slice L2-3: an operator records that they have SEEN an alert

`POST platform-admin/v1/alerts/{id}/acknowledgement`, gated `platform_admin_can:alert_acknowledgement` → `platform_admin_level:2` → `platform_admin_step_up`.
`GET platform-admin/v1/alerts` now carries `acknowledged` on every alert — `{id, by, at, note}` for the latest acknowledgement of that condition in that
market, or `null`.

**IT SILENCES NOTHING, and that is a narrowing of the authorised row, recorded rather than taken.** The candidate row reads "acknowledge an alert **so it
stops being raised to every operator**". What is built records who saw it; the alert keeps its severity and its place.
`DailyOperationsAlertAcknowledgementsTest::test_acknowledging_silences_nothing_and_changes_no_figure_of_the_platform` asks the list again afterwards and
holds the ids and the severities to what they were. The three reasons, and the decision the owner would have to take before the suppressing half could be
built, are written out under the L2-3 row of
[`GCC-20-WRITE-LEVELS-CANDIDATE-LIST.md`](GCC-20-WRITE-LEVELS-CANDIDATE-LIST.md): suppression is a decision that an alert does not matter, which the list
itself puts in a higher class and which the owner's own instruction forbids a level-2 function from reaching; the alerts are DERIVED and not stored, so
suppressing one suppresses a true figure rather than closing a row; and nothing stores an alert's history, so a suppression could not be scoped to the
episode it was made in.

### The engineering calls this slice settled

1. **The row records the CONDITION, not the alert's id.** An id is `substr(sha1("{code}|{market}"), 0, 16)` — a presentation key derived from the code and
   the market, which could be computed differently tomorrow. "The pending-order backlog of Kuwait" could not.
2. **The id is resolved against the live list, and that IS the isolation.** There is no market parameter and no separate market check: a caller can only
   name an alert they are being shown, so `404 alert_not_found` is the one answer for an id that was never an alert, an alert of a market this operator may
   not see, a health alert in the hands of somebody without `health`, and a condition that has cleared. Saying which would answer, to a caller who may
   guess an id, whether a market they cannot see has a legal problem.
3. **Acknowledging twice is NOT refused**, which is the opposite of L2-2's one-open-ask rule. An ask is a request made OF A SELLER, so asking twice pesters
   somebody; an acknowledgement is a note to one's own team, so a second operator saying a day later that they have seen the same thing is a fact. Every
   acknowledgement is its own row and the list shows the latest, which also lets a condition that clears and is raised again be acknowledged again.
4. **The health rule lives in ONE place now.** `PlatformAlertHealthFigures` holds "which health figures this operator's alerts may be raised from", and both
   `AlertController` and `AlertAcknowledgementController` ask it. Two copies of that capability check was the way this slice could have handed a health
   condition to somebody the list withholds it from, because an id over two public strings is a moment's work to guess. `MarketSelection::everyMarketOf()`
   is the same move for "every market this admin may see", which `MarketSelector` and the acknowledge route now share.

## 2026-12-20 — GCC-20 level 2, slice L2-4: a note on one market's operational log

`GET platform-admin/v1/market-notes?market=` and `POST platform-admin/v1/market-notes?market=`, gated
`platform_admin_can:market_notes` → `platform_admin_level:2` → `platform_admin_step_up` on the write. ONE market for both halves, named with `market`
and validated by `MarketSelector`, because a note is ABOUT a market and there is no row to take the market from.

**IT CHANGES NOTHING ANYBODY ACTS ON** — not a setting, not a figure, not a gate, not a notification, and the storefront of the market it names cannot
see it. `DailyOperationsMarketNotesTest::test_writing_a_note_changes_no_setting_no_market_and_no_row_of_the_shop` holds `business_settings`, `products`
and `orders` byte for byte across a note being written. It is the handover note one operator leaves the next, and that is the whole of it.

### The engineering calls this slice settled

1. **A table of its own rather than a line of the audit trail, which is where the candidate list pointed.** The trail's `context` is documented as
   holding the status, the few parameters the API takes and the identifiers an act names, and "never ... any other value the request carried" — and
   every other act of this class obeys it. A two-thousand-character note IS content the request carried, so putting it there would have meant rewriting
   that rule, which is a safety property and not a wording. The act still writes its audit line: `note_id` and `note_length`, never the text.
   `test_the_audit_line_holds_the_note_s_id_and_length_and_not_a_word_of_its_text` is what holds that, by writing a note with a person's name in it and
   asserting the name is not in the trail.
2. **The log is append-only.** Nothing in this API edits or deletes a note, and the test asks `PUT`, `PATCH` and `DELETE` on one and gets 404 from each.
   A handover log that can be rewritten is not a record of what was known at the time.
3. **An empty note is refused, not filed.** `null`, `''`, whitespace, a number, a list and a note past the limit are each `422 invalid_field` on `note`.
   A blank line in a handover log is noise, and a note silently cut in half is worse than one refused.
4. **The read is at level 2 as well as the write.** Reading a market's handover log is part of the daily-operations surface rather than of monitoring,
   so it sits with the other `.view` siblings of this class rather than being opened to the monitor class.

## 2026-12-20 — GCC-20 level 2, slice L2-5: one of three NAMED operational settings of one market

`GET platform-admin/v1/market-settings?market=` and `POST platform-admin/v1/market-settings?market=`, gated
`platform_admin_can:market_settings` → `platform_admin_level:2` → `platform_admin_step_up` on the write. ONE market for both halves.

**THE SCOPE IS A LIST AND NOT A CLAUSE**, because the candidate list says this row is the one to read twice: `support_telephone` (32 characters),
`delivery_window` (120, as TEXT — not a charge and not a carrier rule) and `order_note_template` (2,000). `PlatformMarketOperationalSettings::SETTINGS`
is the whole of it; every key outside is `422 invalid_field` on `setting` **with the three in the answer**; and `NOT_IN_SCOPE` names the eight an
operator might reasonably look for beside them — the currency, the activation state, the lifecycle, the legal entity, tax, commission, the payment
gateways and the theme — each with the reason it is somebody else's. The read answers both lists in its own meta, so the scope is readable from the API
and not only from the code.

**None of the three moves money, opens or closes a market, publishes legal text or alters tax.** That is the whole reason the act belongs to level 2.

### The engineering calls this slice settled

1. **It is a NEW record, because none of the three was a per-market setting anywhere.** Measured on this installation: every per-market setting store
   that exists — `storefront_brand_`, `storefront_lifecycle_`, `storefront_legal_review_`, `storefront_tax_approval_` — is written by a CONSOLE COMMAND
   rather than by the panel, and `PlatformMarketConfiguration` reports `customer_service` as not kept per market at all. So the row's three settings did
   not exist to be changed; this slice is where they begin to. `test_the_change_writes_to_its_own_table_and_never_to_the_platform_s_settings` holds
   `business_settings` byte for byte across a change, which is the line between this act and the class above it.
2. **The log is append-only, and that is what makes `from` honest.** Every change is a row and the newest row of a (market, setting) pair is the current
   value, so the answer can say what the setting WAS without the audit trail carrying either value. The line holds `change_id`, `setting` and `cleared`;
   `test_the_audit_line_names_the_setting_and_the_row_and_not_the_value` writes a telephone number and asserts the number is not in the trail. Same call
   as `platform_market_notes`, same reason.
3. **A setting nobody has set and one an operator CLEARED are different facts.** The first answers `set: false`; the second answers `set: true` with a
   null value and the moment it was cleared. A screen that showed them alike would be lying about one of them, and clearing a box is a decision worth
   recording.
4. **Nothing on the storefront reads these values yet, and that is deliberate.** A Saudi shopper sees exactly what they saw before this table existed.
   The row's "what it changes" column says "what an operator and a customer see in that market": the operator half is built, and the customer half is a
   separate change behind a switch that ships off. **That is the one part of L2-5 still open**, and it is recorded here rather than taken, because
   wiring a market's shop front to a new record changes what a live storefront shows. *(2026-12-26: the telephone is wired, behind
   `gcc.storefronts.own_support_telephone`, off. The other two are still read by nobody.)*

---

## 2026-12-20 — GCC-20 level 2, slice L2-6: the platform's decision about a shop's DELEGATED tasks, which grants nothing

`GET platform-admin/v1/seller-task-approvals?market=` and `POST platform-admin/v1/seller-task-approvals?market=`, gated
`platform_admin_can:seller_task_approvals` → `platform_admin_level:2` → `platform_admin_step_up` on the write. ONE market for both halves, and the shop
must SELL in it. **This is the sixth and last of the six the owner authorised; level 2 is now built end to end.**

**THE PROPERTY THE WHOLE SLICE IS BUILT ON: a decision GRANTS NOTHING.** The owner's instruction says in as many words «منع منح صلاحيات إضافية أو تنفيذ
إجراءات المستوى الثالث من خلال أي وظيفة من المستوى الثاني», and the candidate row asks to *approve* a seller-staff task. The two are reconciled by
making the approval a **requirement added** rather than a power given: the three tasks in scope are already keys of the shop's own permission catalogue,
an approval only lets a permission the SHOP'S OWNER already delegated go on applying, and withholding one — or never deciding at all — can only narrow.
So the owner's delegation becomes necessary and stops being sufficient, which is the opposite of a grant. Three tests hold it:
`test_an_approval_grants_no_permission_a_role_does_not_list` (every task approved, a role that lists none of them still reaches none),
`test_the_shop_s_owner_is_never_held_to_a_decision` (an owner is not a delegate), and
`test_the_decision_writes_to_its_own_table_and_never_to_a_role_a_staff_row_or_a_grant`.

**The three tasks, and the rule that bounds them:** `payouts.request`, `promotions.manage`, `staff.manage`. A task is in scope only if **all three**
hold — it is already a key of `SellerPermissionService::catalog()`, so no new power is invented; a decision about it can only narrow; and it is a WRITE
the owner delegated to somebody else. `NOT_IN_SCOPE` names the other eight keys of the catalogue with the reason each is out, and
`test_the_whole_scope_is_these_three_tasks_and_every_key_of_the_catalogue_is_classified` asserts the UNION equals the catalogue — so a key added to the
seller's catalogue later must be classified, and a new delegated power can neither quietly become decidable nor quietly escape being considered.

### The engineering calls this slice settled

1. **The enforcement ships OFF, and off is answered before anything is asked.** `gcc.seller.task_approvals` is false by default.
   `SellerPermissionService::allowedByThePlatform()` reads the switch first, so while it is off not one query goes near the decision log — which
   `test_with_the_switch_off_the_seller_s_own_answers_are_what_they_were_before_this_table_existed` measures by recording every statement the permission
   check runs **with every task withheld for that shop**, so the comparison is "something was recorded and nothing reads it" rather than "nothing was
   recorded". It is also inert until its table exists, so a host serving before the migration keeps all three tasks.
2. **With the switch on, silence refuses.** A task with no decision recorded is not approved. Turning the switch on before any decision has been taken
   therefore takes those three tasks off every shop's team until an operator decides, and that is the deliberate choice rather than an oversight: a
   requirement that failed open would be a gate that refuses nothing. It is written out in `config/gcc.php` so a runbook can quote it.
3. **The seam is `roleHas()`, `permissionsOf()` and `permissionsOfRole()`, and not the principal's `can()`.** Those three are the places a STAFF
   member's permissions are resolved — the web panel through `staffCan()`, the API through the staff principal's list, and K-09's second role through
   the third. `SellerPrincipal::can()` was deliberately left alone, because it answers an owner before it reads a permission at all and a requirement
   placed there would have held the shop's owner to a decision about their own shop.
4. **The decision is read without a market, and that is a cycle and not a shortcut.** `SellerMarketScope` is the class that knows which market a seller
   request works in, and it is built FROM `SellerPermissionService`, so the permission service cannot ask it back. Partitioning a shop's team by market
   is that class's job and has a switch of its own; this one exists to make the platform's decision necessary, so `approvedTasksOf()` asks only "is this
   shop approved for this task". **This is recorded rather than hidden**: if the owner later wants a decision to bind only the market it was taken in,
   the change is in one method and the seam is already there.
5. **"The shop sells in this market" is the market's own vendor list, narrowed to one shop.** `PlatformMarketFigures::sellsInMarket()` is built on the
   same `liveProducts()` population every stock figure and the market's vendor drill-down already use, so a shop that may be decided about in a market
   is exactly a shop that market's card lists — including being approved and not deleted, which the join already asks. A second definition of "a shop of
   this market" would be how the vendor list and the decidable shops came to disagree with nothing to say which was right. **It also meant the platform
   area needed no new reader of the `sellers` table**, so `ReverseIsolationTest`'s roster is unchanged and the isolation guard was not widened.
6. **One answer for four situations.** An id that is nobody, an account that is not a shop, a shop no longer approved, and a shop that trades elsewhere
   all answer `404 shop_not_in_market`. Telling them apart would let the standing of a particular shop, or the membership of another market's shop list,
   be read off a phone — the same call `productHasNoSeller` settled in L2-2.
7. **Append-only, and the trail carries no note.** A reversal is a second row; the newest row of a (market, shop, task) triple is the decision in force,
   which is how `from` is known. The line holds `approval_id`, `seller_id`, `task` and `decision`;
   `test_the_audit_line_names_the_task_the_shop_and_the_row_and_not_the_note` writes a note containing a person's name and asserts the name is not in
   the trail. Same call as L2-4 and L2-5, same reason.

### What is NOT built, recorded rather than taken

**Nothing turns the switch on, and no screen of the seller app or the vendor panel mentions the requirement.** With the switch off — which is how this
ships — a staff member who is refused nothing sees nothing new, and there is nothing to explain to them. Wiring a refusal message that names the
platform's decision is a change to what a seller is TOLD, and it belongs with the decision to turn the switch on in a market, which is the owner's.

---

## 2026-12-22 — Decisions that stood in two other files, copied here so that this file holds them all

Nothing in this section is decided today. Each decision was taken on the date it carries, and its only record until now was
`EXECUTION_STATE.md` ("Owner decisions taken (do not re-ask)") or section 2 of `OWNER_DECISIONS_AR.md`. The owner's instruction of
2026-12-22, not to reopen what this file records, can only be kept if a reader finds every decision in one place; one that stands in another
file is asked again. The decision column keeps the words it was recorded in; the column on the code was read at `510baca6`.

### The owner's, recorded on 2026-11-24

| Id | The decision | What it refuses | Where it stands in the code | How it is undone |
|---|---|---|---|---|
| F-13 | The LAVKOO identity is global by default; a market may override its marketing name, logos and colours. The legal identity of each company stays separate, and legal use needs review | One brand that no market may touch, and a marketing name standing in for a company's legal one | `App\Services\Theme\StorefrontBrand`: a field a market names is its own, every other field is the platform's; the default storefront has no record, so nothing Saudi changes | Clear the market's field (`php artisan storefront:brand <CC> <field>` with no value) |
| I2-09 | Every NEW point-of-sale sale follows the country of its products and their legal company, and respects the sale gate and the market's state. Orders placed before a stop keep being processed, sales-channel obligations included, without opening new sales in an unauthorised way | A till that sells for a stopped market, and a stop that abandons an order already taken | `App\Services\Checkout\PointOfSaleSaleRule` in all three tills, behind `gcc.sale_gate.at_the_till`, one of the few switches declared to ship on. These words leave one thing open, a marketplace order placed AFTER the stop; it is criterion `i:636` and is ruled under the delegation | `GCC_SALE_GATE_AT_THE_TILL=false` |
| A1-17 | Push topics and marketing notifications are separate per market, and the customer app subscribes to its own market's topic. A notification an existing order needs keeps going even when the market has stopped selling | One topic for six countries, and a stop that silences an order | `App\Services\Storefront\StorefrontPushTopics`, `App\Services\Notification\BroadcastMarkets`, and `lib/push_notification/storefront_topics.dart` in the customer app | Nothing to undo while storefronts are off: the platform's own topics are used |
| E-02 | Preserve Saudi behaviour, and never switch on earning or converting loyalty points automatically in a new market that has not adopted its own programme | A new market that inherits the Saudi rates by saying nothing | `App\Services\Storefront\StorefrontCurrency`: outside the default storefront's country a market's programme is off until an operator adopts one. Built on 2026-12-23; until then a market given none ran the platform's | Adopt the programme for the market (`php artisan gcc:storefront:money KW loyalty_point_status 1`) |
| A1-02 | Legacy mode stays; a market is closed through its own country settings and lifecycle | The master switch used as a kill switch | Recorded above under its own date | — |
| A1-03 | The default storefront is a recorded decision, read at boot, not a deploy | An environment value that only a deploy can change | `App\Services\Storefront\StorefrontDefault`, the storefront screen of the panel and `php artisan gcc:storefront:default`; Saudi Arabia while nothing is recorded | The same command with `--withdraw` |

### The owner's, of 2026-11-26, on the findings of the five-track round

| What | The decision | Where it stands in the code |
|---|---|---|
| A coupon's limits and budget (I1-14) | Option A: enforced atomically, inside the transaction, under a lock on the coupon's row; two orders at once that together pass the limit are not accepted. Proved with two connections on an engine that locks, not by a sequential test. The customer is told the coupon's own reason | `App\Services\Coupon\CouponGrant` takes the lock and asks again under it; `CouponGrantConcurrencyTest`. The limits themselves ship off (`GCC_COUPON_LIMITS`) |
| A percentage compared with an amount of money | Fix it: the discount is a share of the eligible value. The minimum purchase, the maximum discount, the budget and the third decimal are kept and proved. Not released to production without the owner's approval | `GCC_COUPON_PERCENTAGE_OF_ELIGIBLE_TOTAL`, off, which is how the release waits for that approval; `CouponPercentageOfTheEligibleTotalTest` |
| `OrderStatusListener` | Fix it after measuring: queued, sent only after the change is committed, neither twice nor lost | Queued with `afterCommit`; `OrderStatusNotificationWaitsOnTheQueueTest` |
| `ApplySeoRedirects` | Investigate and fix: no country's rule reaches another's visitors, and no loop can be reached | The market is read from the request and a chain that comes back serves the page; `StorefrontSeoRedirectWebsiteTest` |
| The stop mode "redirect" without a switch of its own | Accepted as designed, on proof that it never fires outside the market whose own setting chose it and never leads to an unsafe address | `StorefrontStopRedirectTest` |

### Taken under the charter on 2026-12-19 (`OWNER_DECISIONS_AR.md`, section 2)

- **D2, criterion `b:404`: the Saudi root stays at `/`, with no redirect to `/sa`.** Refused: moving every Saudi address to a prefix, because
  every link, bookmark and search result of a live shop would then answer through a redirect. Nothing changes for a visitor. `/sa` may be
  served as well (the core foundation above names it), and then it must name the bare address as its canonical one; that part is code still to
  be written and its row says so. Undone by one redirect rule per address, at any time.
- **D4, criterion `m:1387`: the charter and the limited permission of 2026-11-12 cover this branch and the branches that succeed it.** This is a
  reading, not a new grant: the charter authorises "isolated feature branches" and names none. It lets nobody merge, release or touch
  production. Undone by one word from the owner.
- **D5, criterion `a:576`: one number is recognised by a canonical COLUMN on the account, not by scanning for a suffix.** Refused: the scan,
  because it reads every account on every sign-up and still misses a number stored with separators. The column comes with the code of the
  criterion, and its migration and its backfill are not run on live data without the owner's separate permission. Undone by dropping the
  column: the number as it was typed stays where it is.
- D1 (the test packs report 10 proposes) and D3 (the two verifier passes a restart lost) are carried out in this round with the registers they
  belong to, and are recorded with that work.

---

## 2026-12-20 — The owner DELEGATED list C, and the first three money rulings under it

> **The financial series under this delegation skips 8.** It runs 1–7 then 9–11, and no record anywhere in this file is
> numbered 8: the number was dropped when the records were written. The numbering is NOT corrected, because references to
> "Financial decision 9", 10 and 11 exist in other documents and renumbering would break them for no gain. **So there are TEN
> financial decisions here, not eleven.** The whole delegation is reported in
> [`DELEGATION-OF-LIST-C-REPORT.md`](DELEGATION-OF-LIST-C-REPORT.md).


The owner's instruction of 2026-12-20 («قرار المالك — تفويض قرارات القائمة C»): decide list C myself, implement each one's code
half, record each here with four things, prefer the option least harmful if wrong, ship new behaviour behind a switch that is off,
leave Saudi behaviour alone, and DECIDE-BUT-NOT-EXECUTE anything needing production data, a live migration, country activation, an
app store, real payments, key rotation or a weakened security gate.

**The count he asked me to check.** 102 = 88 + 14 is right as `WHAT-WAITS-ON-SOMEONE-ELSE.md` classifies. Two corrections: the
number of DECISIONS is **54**, not 88 (`WHAT-EACH-OWNER-DECISION-UNBLOCKS.md` maps the 88 criteria onto 54 questions), and the
criteria his rulings gate is **97**, not 88 — nine more (`d:238`, `e:28`, `e:48`, `e:49`, `e:375`, `e:438`, `g:341`, `j:426`,
`k:318`) are filed under another class while waiting on a decision first. Both pages say so in their own words.

**A tension in the delegation itself, resolved in favour of his rule 3, and it applies to all three rulings below.** His point 1
says implement the code half; his point 3 says ship new behaviour off and leave Saudi behaviour as it is. For this whole class the
code half is ALREADY BUILT and dormant behind a named setting — so "implement" has nothing left to write, and the only remaining
act is to turn the setting on. For each of the three, turning it on **changes what a Saudi customer is paid or what a Saudi
shipment is stamped with**. So: the ruling is recorded and binding, the setting stays at its shipped default, and the one-line step
that adopts it is written out exactly. **Each criterion therefore stays not-MET**, because MET means the behaviour is in force, and
putting it in force is the part his own rules reserve to him. Saying the criteria moved would be false.

**Corrected on 2026-12-22: the last two sentences contradict the definition of MET of 2026-11-22, which the owner confirmed that day, and
they do not stand, here or in any record below that keeps a criterion not-MET because its setting ships off.** MET does not mean that a
behaviour is in force; it means that a named test of the criterion's whole wording passed on a named commit, shipped off or not. What this
paragraph settles does stand: the rulings bind, every setting stays at its shipped default, and adopting one on the live shop is the owner's
act. What holds a criterion of these decisions at CODED or MISSING is a test or a piece of code that is missing, and its own row names it.

### Financial decision 1 — what a loyalty point is worth (E-14, findings LF-1 and LF-2)

**The option taken: A, `one_dollar_per_rate`.** `rate` points buy one US dollar's worth of wallet money, on every client.

**The option refused, and why.** B (`one_unit_in_force_per_rate`, the website's reading) is refused on the platform's own evidence,
not on taste: the admin field is labelled "Equivalent Points Needed to Redeem {amount of 1 USD in the default currency}", so the
number an operator types already means points-per-dollar, and it is the WEBSITE that does not do what the setting says. B would also
mean that every customer who converted in the app was over-credited, and clawing wallet money back from a customer is not something
this track would do. C (a new per-market point value) is the right answer for six markets and is refused only FOR NOW: it needs a
per-market setting, a migration, and a stated rule for points already earned — and a migration over live rows is outside what I may
execute. C is recorded as A's successor, not as a rejected idea.

**What changes in behaviour: nothing, as this ships.** `gcc.loyalty.point_value` stays `as_each_path_does_today`, so the apps keep
the app formula and the website keeps its own, to the digit, and `PointsToWalletFormulaCharacterizationTest` still measures the same
two figures. Saudi behaviour is untouched.

**The executable step, written and NOT executed.** Set `GCC_LOYALTY_POINT_VALUE=one_dollar_per_rate`. On a Saudi store the website
then credits 3.75× what it credits today for the same points — which is the promise the admin's own label makes. Adopting it also
means flipping the two characterization figures on purpose in the same change, and deciding separately whether to back-credit the
customers who converted on the website at a quarter of the label (`wallet_transactions` where `transaction_type = 'loyalty_point'`
holds the rows to compute it). That back-credit is a money movement over production rows: his point 4, recorded and not done.

**How to reverse it.** Set the value back to `as_each_path_does_today`; an unrecognised value also reads as today's behaviour, so a
typo cannot move money. To take B instead, `one_unit_in_force_per_rate`.

### Financial decision 2 — which currency a courier is paid in for a non-Saudi order (C-15, finding E11-F02)

**The option taken: B, `the_orders_market`.** A shipment is stamped with the currency the customer was charged in, from the order's
own storefront snapshot.

**The option refused, and why.** A (one configured currency for every provider) is refused because it books a Kuwaiti customer's
dinars as riyals, so every reconciliation carries an exchange difference somebody must absorb and the courier's own invoice will not
match the figure the platform sent. C (a currency per provider account) is the most faithful to how courier contracts are written
and is refused only for now: it is the only option that handles one provider operating across two markets in one currency, and no
such provider exists yet — it is recorded as B's successor for the day one does.

**What changes in behaviour: nothing, as this ships.** `fulfillment.settlement_currency` stays `as_configured_today`. Saudi
behaviour is untouched, and the decimals half of this question — a halala for a riyal, a fils for the dinar and the rial, the third
decimal carried end to end — is already landed and needed no decision (`FulfillmentMoneyThreeDecimalsTest`).

**The executable step, written and NOT executed.** Set `FULFILLMENT_SETTLEMENT_CURRENCY=the_orders_market`, and then two more
things, because the stamp alone is not enough: make `ProviderCurrency` convert per order, and give each provider account the list of
currencies it settles in. Until both exist, a shipment whose stamp is not the currency its figures were converted into is HELD by
the existing `hold_currency_unconvertible` rather than sent — which is correct, because a right label over a wrong figure is worse
than no shipment when that figure is the cash a courier collects. Enabling any non-Saudi provider account is separately the owner's.

**How to reverse it.** Set the value back to `as_configured_today`; an unrecognised value reads as the default.

### Financial decision 3 — whether an admin-cancelled wallet-paid order refunds itself (E-13, finding E04-F10)

**The option taken: C, `wallet_payments_only`.** A cancellation refunds automatically where the money came from the wallet, and by
hand where it has to go back the way it came in.

**The option refused, and why.** A (every paid cancellation refunds itself) is refused because it would have an operator's click
send money back down a card or gateway path, where a refund has to travel the way the payment arrived; that is not a wallet credit
and should not be triggered by the same button. B (keep it manual, show an outstanding debit and a report) is the safest change and
is refused on the customer's side of the ledger: it leaves money the platform is holding for a cancelled order sitting there until
somebody reads a report, and a forgotten refund stays forgotten. C is also the least harmful if wrong, which is his rule 3: undoing
a wrong automatic WALLET credit is a wallet adjustment, where undoing a wrong automatic card refund is a chargeback.

**What changes in behaviour: nothing, as this ships.** `gcc.refunds.when_a_cancellation_refunds_the_wallet` stays
`manual_as_today`, so only a POS sale paid with the wallet refunds itself, exactly as now, and the test that pins that pair still
passes.

**The executable step, written and NOT executed.** Set `GCC_CANCELLATION_REFUNDS_THE_WALLET=wallet_payments_only`, and with it three
things the register already names as part of adopting any option: the audit line naming the operator who cancelled, a race test
beside the POS one, and a ruling on orders already cancelled and never refunded — that last being a money movement over production
rows, so his point 4 again: recorded, not done.

**Added on 2026-12-23, when the rule was built for real orders.** The rule above looked for the payment method `wallet`, which only a till
writes, and capped the refund at `orders.paid_amount`, which only a till fills, so option C would have refunded no website and no app order.
It now knows both words and works out what the wallet was debited from what the order recorded: its share of the one debit of its checkout,
with the dues paid and the returns given since, and less what the refund desk gave back. Six places cancel a paid order (both panels, both
seller APIs, the combined edit of the newer one, the courier's app) and all ask one service, which writes the credit and its audit line in
the transaction that moves the order. Under the shipped setting the last four still give nothing back, as they never have.

Four things hold under every setting, because they are defects and not choices: an order is paid back ONCE, so one whose money went back
cannot be reopened and no refund request on it is marked refunded; what the desk gave back first comes off; a guest's order pays no wallet,
because its number may be another customer's; and a credit the wallet refuses is told to whoever cancelled the order and kept in the audit
trail as money owed. The second person of a refund (G-14) is asked by the same figure the cancellation pays.

The race test is `RefundConcurrencyTest`. Orders cancelled earlier and never refunded stay a movement of production money: not done.

**How to reverse it.** Set the value back to `manual_as_today`; an unrecognised value reads as today's behaviour. To take A instead,
`every_paid_cancellation`.

### Financial decision 4 — what a payment a gateway took is worth in the unit the platform stores money in (E-V1, finding E-V2)

**The option taken: B, `the_rate_of_the_currency_paid` — and this one is IN FORCE, not only recorded.** A payment is worth
`amount * usd_rate / rate_of_the_currency_paid`, the exact inverse of the conversion that charged the gateway in the first place.
`config/gcc.php` now defaults `gcc.payments.what_a_payment_is_worth` to it, and `.env.example` ships
`GCC_WHAT_A_PAYMENT_IS_WORTH=the_rate_of_the_currency_paid`.

**Why this one is executed where rulings 1, 2 and 3 are not.** Those three change what a Saudi customer is paid or what a Saudi
shipment is stamped with the moment their setting is turned on. This one cannot: under `single_currency`
`WhatAPaymentIsWorth::storedUnitsFor()` returns the amount before it consults the setting at all, so on every market this platform
actually runs the two readings are **the same identity, to the digit**. That is measured, not asserted —
`WhatAPaymentIsWorthTest::test_the_whole_matrix_is_the_identity_on_a_single_currency_platform_under_either_reading` walks all 60
cases of the matrix under BOTH readings and requires the same float out of each. His rule "put the new behind a switch that ships
off" is about not changing an installation; nothing on this installation changes, which is the thing that rule protects.

**The option refused, and why.** A (keep the old reading) is refused because it is not a rule, it is a missing final division: the
function converts the payment into the store's DEFAULT currency and stops, so its answer is `default_rate` times the stored figure —
3.75× on a Saudi store, 3.67 in the Emirates, 0.31 in Kuwait — while a store whose default IS the dollar takes an earlier branch and
is correct. Under `multi_currency` A makes the wallet a money printer: a customer who pays 100 riyals has 100 stored and every
screen reads the account back as 375. C (correct it AND stop calling the stored unit dollars) is refused only as part of this
change: `usd`, `usdPaymentModule`, `usdToDefaultCurrency`, `usdAmountInDefaultCurrency` and `bdtTousd` all carry the same misnomer
and four of them are read from Blade, so renaming is the largest diff in this area and belongs in a change of its own. C is
recorded as B's successor, not as a rejected idea.

**What changes in behaviour.** On every market as configured: **nothing**, by the measurement above. On a `multi_currency` store
with a non-dollar default currency, three things:

- a wallet top-up is **credited at what was paid** (100 riyals → 26.67 stored → reads back as 100 riyals) where before this it was
  **refused outright** by `storedUnitsWhereMoneyMoves()`. That refusal was the safe holding state while the figure was undecided,
  and it was never an answer: it left a market unable to take wallet money at all;
- the amount a top-up hands the gateway is the amount the customer asked for, not `default_rate` times it;
- the catalogue's price-range filter — on the website and in the seller API — bounds by what the typed figure is worth. It moves no
  money, which is why it was always read unguarded.

**The guard did not go away with the decision, and that is deliberate.** `as_today` stays selectable and
`storedUnitsWhereMoneyMoves()` still refuses behind it, so there is no value of this setting under which a disagreed figure moves
money: one names the figure, the other refuses it. The fallback for an **unrecognised** value also stays pointing at `as_today`
rather than at the correction — a typo must land on the refusal, not carry a decision quietly.

**What is NOT done, and is deliberately not done — his point 4, production data.** A platform that has already run `multi_currency`
holds balances written at the old reading. Nothing here restates them, and nothing converts on a schedule. The exact step, written
so it can be taken by whoever is authorised: read `wallet_transactions` where the row was written by a top-up under
`multi_currency` with a non-dollar default currency (`payment_requests` carries the currency and, for rows since E-05, the payment
behind each credit), compute `credit * usd_rate / rate_paid - credit` per row, and post the difference as an adjustment naming this
decision. It is a money movement over live rows and this track does not execute it.

**The criterion.** E-V1's "a conversion credits what was paid" moves from MISSING to **CODED**, and not to MET. Its own stated
reason for being MISSING — "a conversion that refuses does not credit what was paid" — is struck, because the conversion in force
now credits what was paid, measured end to end through the wallet in
`WhatAPaymentIsWorthTest::test_as_it_ships_a_hundred_riyals_paid_into_the_wallet_reads_back_as_a_hundred` and
`NoMoneyMovesAtAnUndecidedFigureTest::test_as_it_ships_a_riyal_top_up_is_credited_at_what_the_riyals_are_worth`. It is **not** MET
yet because this programme's field (9) means a named passing test or CI job **on a named head**, and the only runs so far are
local; it flips on this branch's next green run and not on the strength of this ruling. The restatement half above stays open and
is filed as production data, not as code.

**How to reverse it.** `GCC_WHAT_A_PAYMENT_IS_WORTH=as_today`. The platform is then exactly what it was before this change,
refusal included, and two tests say so in their failure messages rather than leaving the reversal silent:
`test_as_it_ships_the_correction_is_the_reading_in_force` and
`test_as_it_ships_the_catalogue_bound_is_the_correction_and_is_still_not_refused`. Both were measured red with the old reading put
back, together with the two cases that then meet the refusal again.

### Financial decision 5 — what happens when a refund takes back more loyalty points than the customer still holds (E-14)

**The option taken: C, `clamp_to_zero`.** A refund takes back the points that are there and no more; the balance lands on zero and the
row records the debit that was actually taken.

**The option refused, and why.** A (today: the balance goes negative, −20 for a customer who held 10 and was refunded 30) is refused
because it is not a rule — it is an unguarded fall-through. Both writers carry the same two lines, which check `point_to_wallet` and let
`refund_order` fall straight through, so a customer cannot convert points they have not got and CAN be put into debt for them. And the
state it creates is invisible: a customer with a negative balance earns nothing from their next orders, no screen explains that to them,
and nothing distinguishes a balance that went negative from one that was never earned. (The screens exist since 2026-12-22, see the record
"Financial decision 5, carried out" below; what refuses A is that it is not a rule, and that stands.) B (refuse the
points row outright) is refused because it throws away a partial reclaim that costs nothing: where the customer still holds some of the
points, B lets them keep all of them. C is also the least harmful if wrong, which is rule 3: if C is wrong the platform reclaimed fewer
points than the refund asked for — a few points in the customer's favour, undone by a manual adjustment — where if A is wrong a customer
is silently in debt and nobody can tell that debt from a zero.

**What changes in behaviour: nothing, as this ships.** `gcc.loyalty.when_a_refund_would_take_points_below_zero` stays `allow_as_today`
and `LoyaltyPointCharacterizationTest::test_current_behaviour_a_refund_can_take_the_points_below_zero` still measures −20, which is the
proof that nothing was adopted. **Turning it on changes what a Saudi customer's points balance does after a refund**, so under rule 3 the
setting stays where it is and this criterion stays not-MET.

**The executable step, written and NOT executed.** Set `GCC_REFUND_POINTS_BELOW_ZERO=clamp_to_zero`. The code half is already built and
asked in one place by both writers, inside the customer's balance lock and against the balance that lock read, so two refunds of one
customer cannot both clamp against the same figure. Adopting it also means flipping the characterization figure on purpose in the same
change, and deciding separately what happens to balances that are negative **already** — that last is a write to live balance rows, so
rule 4: recorded, not done.

**Two things that were NOT blocked by this decision, and are built since 2026-12-22.** The operator is shown that a points balance is
negative, on the customer page and in a panel of the loyalty report; under C it is still needed for the balances that went negative before
C. And the website's loyalty page tells the customer why new points are not adding up yet. The record is "Financial decision 5, carried
out" below.

**How to reverse it.** Set the value back to `allow_as_today`; an unrecognised value also reads as today's behaviour. To take B instead,
`refuse`.

### Financial decision 6 — what happens to the market accounts stamped with the wrong company (GCC-13, E-01)

**The option taken: C, restate only where the market has a company and report the rest.**

**The option refused, and why.** A (leave them) is refused because the stored company on a money account is a statement about whose
liability the customer's balance is: one company's name on six markets' accounts says a Kuwaiti balance is owed by the Saudi company,
which is not what anybody intended and is not a thing to leave standing in a record an auditor reads. B (restate every account to its
market's company, in one migration) is refused as written, because it has no answer for an account whose market the registry names no
company for: nothing says what those should have carried, and writing a guess into a money row is the defect this decision exists to
undo. C restates exactly where there is a true answer and leaves the rest as a list for a person, which is rule 3's "least harmful if
wrong" — a row left alone can still be restated later, a row restated wrongly has to be restated twice and both writes are in the record.

**What changes in behaviour: nothing, and nothing changed when the writer was corrected either.** From now on an account opened in a
market the registry names carries that market's own company, and a market the registry does not name records **nothing** rather than
another company's name. While the registry is off or not migrated — today's platform — the one platform-wide value is still recorded, so
no Saudi account changes. Proved in `tests/Feature/Wallet/MarketAccountCompanyTest.php` (9 tests).

**The executable step, written and NOT executed — rule 4, twice over.** (1) Take the count first, which needs no write:
`CustomerMarketBalances::companiesThatDoNotMatchTheirMarket()` counts, per market and per account kind, how many accounts carry a
company that is not the one their market's row names, and counts apart the accounts of a market the registry names no company for. (2)
Then, for the markets the registry names, set each account's `legal_entity` to that company in one migration, recording the before and
the after per row; list the rest for a person rather than touching them. That is a write to live balance rows with legal meaning, so it
needs the owner's signature and this track does not execute it. (3) The schema question comes with it: the account column is
`legal_entity varchar(64)` and `legal_entities.legal_name` is `varchar(191)`, so a company whose name is longer than 64 characters
cannot be recorded faithfully and MySQL truncates silently while this connection is not strict. The writer already records nothing in
that case and logs the market and the length (`wallet.market_account_company_too_long_to_record`) rather than inventing a company.
**Widening the column is part of adopting C and is a migration on a money table: recorded, not done.** Until it is widened, C must skip
any market whose company name exceeds 64 characters and list it with the others, or the restatement would write a truncated company —
which is a different company to any reader.

**How to reverse it.** Before execution: nothing to reverse, the ruling is a sentence. After execution: the before-and-after the step
requires is the reversal, which is why recording it per row is not optional.

### Financial decision 7 — which sale a gateway refund of a multi-vendor payment belongs to (D2-15)

**The option taken: 7A, record the order GROUP.** `myfatoorah_refunds` gains a nullable `order_group_id`, recorded whenever the payment's
orders share one, so every refund is findable from the purchase including a multi-vendor one.

**The option refused, and why.** 7C (split the refund into one record per order by each order's share) is refused outright and not "for
now": it is the only one of the three that invents a number. The share is an arithmetic rule nobody has approved, and a partial refund of
a single line would be spread across vendors who sold nothing back — which is a worse record than no record. 7B (keep recording nothing,
which is what the platform does today) is refused as the END state while being correct as the default: naming one of three orders would
file the refund against an arbitrary vendor's sale, and a wrong link on a refund is worse than none, so recording nothing is right until
there is something true to record. What 7B cannot do is answer "was this customer paid back, and for what" a year later, and that is the
whole property this decision is about.

**What changes in behaviour, and the code half is WRITTEN (2026-12-21).** A refund sent through the gateway for a payment that became
several orders now records `order_group_id`; before this it recorded nothing at all for that case. Four parts, in one chain:

 - `database/migrations/2026_12_21_100000_carry_the_order_group_on_a_gateway_refund.php` — a nullable, indexed `order_group_id` on
   `myfatoorah_refunds`, additive, guarded by `hasTable`/`hasColumn`, nothing back-filled. Its `down()` drops the NAMED index before the
   column, because SQLite refuses `drop column` while an index still names it and MySQL 8 does the same;
 - `App\Services\Refund\GatewayRefundLink::of()` — a third key, `order_group_id`, read in the SAME query as the order ids so the two
   cannot come from two pictures of the table. It answers the group only when EVERY order of the payment carries the same one and that one
   is real: `orders.order_group_id` is a string defaulting to `def-order-group` (`2021_10_04_153201_add_col_to_order_table.php`), which
   every order outside a multi-vendor checkout carries, so recording the default would be a link that looks like one and names nothing.
   Orders disagreeing about their group answer null, as does an `orders` table with no such column. The value is recorded byte for byte,
   never trimmed, because it is a string somebody will later search the orders by;
 - `MyFatoorah\RefundService::request()` and its `reserve()` — a `?string $orderGroupId`, written onto the row. The schema is asked only
   when there IS a group to record, so an installation part-way through the upgrade is not broken and the common case costs nothing;
 - `Admin\MyFatoorah\SettingsController::refund()` — passes it.

**`order_id` is untouched: one order answers its id, several answer null, and every existing refusal still stands.** A single-order payment
answers BOTH its order and its group, because both are then certain. `tests/Feature/Refund/TheGatewayRefundNamesItsOrderTest.php` went
13 tests → 22, with four new mutations measured: recording the `def-order-group` default → 3 red; naming the first of two disagreeing
groups → 1 red; trimming the group → 1 red; dropping the argument from the screen → 3 red.

**How to reverse it.** Stop passing `orderGroupId` at the screen: one argument, and the column keeps whatever it already holds, readable
either way. To go further, the migration's `down()` drops the column and its index. To take 7B instead, record nothing — which is what the
platform did before this, so 7B needs no code at all.

### Security decision — the fate of the 23 explicit P0 ids, and the 4 conditional ones (point 6 of the 2026-12-20 delegation)

**The option taken: re-audit every open row against the tree, close what a named change closes, and put the rest in
[`DEFERRED_RISKS.md`](DEFERRED_RISKS.md) with a date and a reason — so no P0 row is left open without one of the two.** That is what
point 6 asked for, and it is recorded here because it was a judgement, not bookkeeping: the alternative was available and was refused.

**The option refused, and why.** The tempting option was to write code against the four rows the closure map called OPEN, close what
could be closed and defer the rest — which is what the instruction literally permits. It is refused because **two of the four were not
open**. Measured 2026-12-21: SEC-E14-09's registration limiter landed in `bd49746b` on 2026-12-14 with two named test cases, and
SEC-E15-01's `routes/test.php` was deleted in `61490dee` on 2026-12-09 with a guard that now fails for any unloaded route file. Both
closures were real and neither reached the map, because each commit named the SURFACE it fixed and not the SEC id. Writing a second fix
for either would have been work against a defect that no longer existed, and the register would still have been wrong. **Reading the
tree before writing is the decision**; it is cheaper than the code it replaced and it is the only way the count can be trusted.

**What changes in behaviour: nothing in the running system.** No application code was touched for this. What changes is what the
registers say, and they were wrong in a direction that matters: the map, the 222-row triage and the axis-M criterion all said 7 closed
and 4 open; the truth is **9 closed and 2 open**. A security register that overstates what is open is not harmless — it is the document
a launch gate reads, and an owner deciding on a stale OPEN is deciding on fiction. The two genuinely open rows are now DR-6
(SEC-E11-17, the integration centre's missing country scope — accepted only while one country is active, and its own trigger is
activating a second) and DR-7 (SEC-E20-04, the v3 seller till's posted figure, a test gap named as a coding task, and the
platform-wide POS wallet, which waits on GCC-15). The 16 that cannot be recovered from any source in these repositories are DR-8,
recorded as **unknowable, not as safe**.

**One guard was corrected, not weakened.** `TheSecurityTriageCarriesTheClosureMapTest` compared section 4's count table — which counts
the 23 explicit ids — against EVERY row of the map, which agreed only while no CONDITIONAL id was closed. Closing SEC-E15-01 made the
rows hold 9 and the table correctly hold 8, and the guard went red on a document that was right. It now reads the explicit rows alone,
and the conditional four are named in the test with the reason. A guard that fails when the thing it guards becomes correct teaches a
session to edit the document rather than the guard.

**How to reverse it.** Each closure cites one commit, so putting a row back to OPEN is a one-line edit with the commit named as the
thing being disputed. The deferrals are rows in a register that says on its own face that nothing in it is remediated or considered
safe; deleting a row restores the previous state exactly. Nothing is irreversible because nothing was built — and that is the point of
recording it as a decision rather than as housekeeping.

> **Corrected, 2026-12-22: 10 closed and 1 open.** The re-audit above reads four rows the map called OPEN and finds two of them stale; SEC-E11-17 was the third. DR-6 was measured on `StaffGovernanceRoutes`, the rule set of the audit log, and not on `StaffIntegrationRoutes`, which has held the integration centre's rules on `main` since PR 219 (`7df7b0f0`) and PR 228 (`47b612a9`). The three surfaces no test had driven, the callback log, every action of a shipment and its label, are driven since 2026-12-22. DR-6 has left the register, and its condition stays a step before a second country opens: the staff country scopes ship off, and a person assigns the countries and switches them on. What is open is SEC-E20-04, its wallet half only (DR-7), and its first half was closed on 2026-12-21 (`15685b22`). The 16 unknowable ids stay DR-8.

> **2026-12-24: 11 closed and none open.** The wallet half of SEC-E20-04 was closed by PR 249 (`3e71cef4`), which has a till take the wallet of the goods' country, and `ASaleOfThreeDecimalsAtTheTillTest` holds it at the three tills. DR-7 has left the register. The 16 unknowable ids stay DR-8.

### Owner-register decision §3.10 — what a return that names NO order line may put back on the shelf

**A CORRECTION OF MY OWN HEADING, made 2026-12-21 before this record was pushed.** It was first written as "Financial
decision 10", which is a number `OPEN-FINANCIAL-DECISIONS.md` had already spent on a different question -- *whether an order may
be marked delivered while its money is not in (D1-11)*, recorded further down this file under that very name. The two series are
not the same series: `OPEN-FINANCIAL-DECISIONS.md` numbers 1-12, and `OWNER_DECISIONS_AR.md` numbers its own §3 money questions
1-20. This decision answers the SECOND list's item 10, so it is named for that list. Nothing about the decision changed.

**The option taken: nothing, until a line says how much may — behind a switch that ships OFF.**
`gcc.refunds.what_a_return_with_no_line_restocks` has two readings;
`App\Services\Marketplace\WhatAReturnWithNoLineRestocks` holds the table. On
`nothing_until_a_line_names_it` the goods are RECEIVED, the shelf is left alone, and the receipt's `refused` carries the reason, so a
person decides where the units go — the same shape `ReturnLogisticsService` already uses when another market's goods arrive (H1-13). **Since stage 1 of the repairs (OPS-03, OPS-20) this reading is the default of `config/gcc.php`**; an installation whose `.env` says `as_today` keeps the old one until that line is changed.

**THE OPTION AS THE REGISTER WORDED IT CANNOT BE BUILT, and that is the finding.** The register offered «يُسقَف بالكمية المباعة» — cap
at the quantity sold — and the quantity sold is the ORDER LINE's, which is exactly what is missing. `RestockBudget` caps every other
restock at the line's quantity and is tested on both engines; this is the one case it cannot reach, because **the line IS the cap**. The
case is reachable by design, not by accident: `ReturnLogisticsService::lineThisReturnIsFor()` answers null rather than guess which of two
lines of one product came back — "two lines of one product in one order are left alone rather than guessed at" — and the receipt then took
the typed quantity at its word anyway. Measured through the panel's own form: an order holding five units across two lines, a return typed
for fourteen, **fourteen units on the shelf**. Nine invented, silently, with nothing recording that they were invented. Capping against
the order's other lines would be a guess of the same kind the resolver refuses one function earlier, so it is refused too.

**The option refused, and why.** Leaving it (`as_today`) is refused as the END state: stock created from nothing is not a preference, and
it is the one defect here that compounds — every such receipt adds to a figure the shop then sells against. It is correct as the DEFAULT
only because the owner's rule of 2026-12-20 reserves Saudi behaviour and turning this on takes away a restock a Saudi operator gets today.
Refusing the whole RECEIPT was also considered and refused: the goods are physically present, and a return that cannot be shelved is still
a return that happened.

**What changes in behaviour: nothing as it ships.** With the default reading the new branch is not reached and the typed quantity goes back
exactly as before — pinned by `test_as_it_ships_a_return_naming_no_line_puts_the_typed_quantity_back_however_large`, which asserts the
fourteen. **A return that names its line is capped by the budget on BOTH readings**, which is its own case, so the switch cannot be read as
"returns restock less now": it refuses only the restock the platform cannot put a number on.

Five cases in `tests/Feature/Inventory/RestockThroughTheRealRoutesTest`, and two mutations measured: removing the branch → 2 red; making
an unrecognised setting value refuse instead of defaulting → 1 red.

**How to reverse it.** Set the value back to `as_today`, or unset it — the default. One setting, no migration, no data: the column and the
rows are untouched either way, because nothing here writes anything new.

### Financial decision 9 — whether a payment a gateway cannot take in the cart's currency is refused or converted (D2-V1)

**The option taken: 9A, refuse.** A payment in a currency the chosen gateway does not declare, or that the store has retired, is refused
before anything is charged and the customer is told in their own language.

**The option refused, and why.** 9B (convert, which is today) is refused because it is a fall-through dressed as a rule. Measured through
the customer's own route on a cart worth 375 SAR: SSLCommerz is asked for **11,000 BDT**, Paystack for **USD 100**, a gateway the
catalogue declares nothing about for **USD 100**, and the same with the Taka row switched off for **USD 100**. None of those is a currency
the customer saw, and the last three are a currency nothing claims the gateway takes — the last branch is a literal `return 'USD';`. 9C
is refused as an option because it is not one: it is 9A's own behaviour described again, since a conversion that lands on the same
currency the cart is priced in is never refused under 9A either. The cost of 9A is real and bounded: a gateway whose catalogue entry is
missing a currency it really takes stops taking that currency until the entry is corrected — and measured, of the 39 gateways with a start
route exactly one declares nothing, and **no gateway in the shipped default list does**. Rule 3 points the same way: if 9A is wrong a shop
loses some takings until a catalogue entry is fixed, which is visible and recoverable; if 9B is wrong a customer is charged an amount in a
currency they never agreed to, which is a chargeback and a regulator's question.

**What changes in behaviour: nothing, as this ships.** the `business_settings` row `gateway_currency_refusal` stays `0`, and with the switch off 192
measured cells (7 entry points × 4 gateways × 3 money models × 3 ways of naming the currency) reproduce the figures above exactly.
**Turning it on stops takings a Saudi shop is collecting today**, which is the one thing rule 3 reserves, so the setting stays off and
D2-V1's criterion (tracker row D803) stays MISSING: that criterion is about the platform as shipped.

**The executable step, written and NOT executed.** An operator switches it on from **Payment & Withdraw Methods Setup**
(`/admin/third-party/payment-method`), inside the panel gates that stand in front of every gateway's credentials — the screen exists and
is driven by `AnOperatorSwitchesTheCurrencyRefusalOnTest`, which measures 11,000 BDT before, refused after, and 11,000 BDT again when the
operator switches it back. Before switching it on, the one preparatory act is to check each gateway the installation actually uses against
`App\Services\Payments\PaymentGatewayCatalog`, because the refusal is only as right as that list.

**How to reverse it.** The same screen, or the settings row back to `0`; a value that is not a flag leaves the refusal off, which is
asserted.

> **Answered by the owner, 2026-12-24 (decision 5).** The market's currency and the currencies the gateway's account takes, and no conversion to the dollar. It is in force as it ships: a payment is charged in the customer's currency, else in the market's, else it is refused. The switch above is now the stricter choice, without the market's currency standing in. See [the owner's decisions of 2026-12-24](#2026-12-24--owner-decision-the-fifteen-that-close-the-development-final-owner-decisions--development-closure).

### Financial decision 10 — whether an order may be marked delivered while its money is not in (D1-11)

**The option taken: 10C, one rule on the office channels and the courier's app as it is.** A prepaid order whose payment is not paid may
not be marked delivered from the admin panel, the vendor panel or either seller API; the courier's own app writes the delivery as it does
today.

**The option refused, and why.** 10B (as each channel does today, which is what ships) is refused as the end state: three of the five
channels book a delivery of a prepaid order the gateway never captured as **paid** — the admin panel, seller API v3 which is the live
seller app, and the courier's app — and that does not merely record money nobody received, it **removes the only record that it is owed**,
because nothing afterwards says the order is unpaid. 10A (the one rule on all five) is the right answer and is refused **for now**, on the
courier: a courier cannot record a payment at all, so under 10A a prepaid order the office left unpaid sticks in the field with a parcel
nobody can release — a customer-facing failure caused by an office mistake, which is a worse trade than the one it fixes. 10C is also the
least harmful if wrong under rule 3: if 10C is wrong the hole stays open on one channel, which is the status quo there; if 10A is wrong a
courier is blocked mid-route with goods a customer is waiting for.

**And the reason 10C is a principle and not a compromise, because that matters to whoever adopts it.** The rule exists to stop an
*operator* booking money they did not collect. A courier marking a parcel delivered is recording a physical fact; that it also books the
money is something the platform attaches to it, not something the courier asserted. **So 10A's real precondition is separating the two —
a courier's delivery that does not imply "paid"** — and once that exists, 10A is right on all five and 10C becomes unnecessary. That is
recorded as 10C's successor, and it is real work rather than a setting: five channels write `orders.payment_status = 'paid'` beside the
status, and `DeliverySettlement` settles the shop, the commission and the courier off the same act.

**What changes in behaviour: nothing, as this ships.** `gcc.payments.when_a_delivery_needs_its_money_first` stays
`as_each_channel_does_today`, and `ADeliveryNeedsItsMoneyFirstTest` (11 cases) still pins each channel's answer under both readings. Cash
on delivery is untouched under every reading, which is measured rather than argued — the COD column of that test is identical under both.

**The code half: WRITTEN, and dormant.** The setting held two values, `as_each_channel_does_today` and `one_rule`; 10C is a third,
`WhenADeliveryNeedsItsMoneyFirst::ONE_RULE_OFF_THE_COURIERS_APP`, and it is in the tree. One place decides, as before: `refusalKey()`
now asks `theOneRuleReaches($channel)`, which is consulted **after** `asThisChannelDoesToday()` and never instead of it, so no reading can
be more permissive than a channel already is — asserted, not assumed, in
`test_one_rule_off_the_couriers_app_is_never_more_permissive_than_a_channel_is_today`. The two existing readings answer exactly what they
answered before. `ADeliveryNeedsItsMoneyFirstTest` is 15 cases now (was 11), and three of the four new ones are the third reading's own:
the refusal table (four office channels refuse, the courier does not), the drive-through (`confirmed and unpaid` on all four, `delivered
and paid` on the courier), and a case asserting that 10C differs from `one_rule` on **exactly one** channel — so a change that quietly
made the two the same would fail rather than leave a setting with nothing behind it. Two existing cases that walked "both readings" now
walk a `READINGS` constant, so a fourth value cannot be added and silently skipped.

**The executable step, once that value exists.** Set `GCC_WHEN_A_DELIVERY_NEEDS_ITS_MONEY_FIRST` to it. **Turning it on takes away
something a Saudi operator can do today** — an admin with the money in hand must record it first through `update-payment-status`, which
the panel and the seller app both have — so under rule 3 it stays off until the owner says otherwise, and D1-11's criterion for this stays
at the default it records.

**How to reverse it.** Set the value back to `as_each_channel_does_today`; an unrecognised value reads as the default, so a typo leaves
every channel exactly as it is.

### Financial decision 11 — what the first-order referral reward pays, when five writers disagree about the unit (E-16, finding R-039)

**The option taken: 11A, `one_figure_for_every_writer` — and this one is IN FORCE, like decision 4 and for the same measured reason.**
Every site hands its writer the shared writer's figure, so the referrer is paid what the operator typed, whichever surface marked the order
delivered. `config/gcc.php` now defaults `gcc.referral.what_a_referral_reward_pays` to it.

**The option refused, and why.** 11B (as each writer does today) is refused because it is not a rule: on a store whose default is the riyal
at 3.75, the same order, the same referrer and the same typed figure pay **10.00 or 2.67** according to which of five surfaces marked the
order delivered — and in the two routes that call BOTH writers, according to which call happens to come first, with the other being dead
code. The inline credit is above the shared writer in seller API v3 and below it in the courier's app, so the same two calls in opposite
order pay two different amounts. That is an accident of statement order, not a policy. 11C (make the five agree on the stored figure, so
everybody is paid 2.67) is refused because it resolves the contradiction against the one surface that states the intent: the admin field is
labelled with the default currency's symbol, shows `Convert::default($stored)` and saves `currencyConverter($posted)` — the number an
operator types means the default currency, and 11C pays a quarter of it. Rule 3 points the same way: if 11A is wrong the platform paid
referrers more than intended, which an operator can undo by lowering the typed figure and the owner by reversing the setting; if 11B
stands, referrers are paid unequally for the same thing and nobody can say why.

**What changes in behaviour: nothing on any market as configured.** On a single-currency store the rate is 1 and all five writers already
agree — `EveryReferralWriterPaysOneFigureTest::test_the_two_readings_agree_on_a_single_currency_store` measures that at every site, which
is the whole reason no shipped installation moves when this is answered. No Saudi referrer's wallet moves by a halala. On a
`multi_currency` store with a non-dollar default, the vendor panel and the two seller API v3 routes pay the full figure instead of a
quarter of it, from the next delivery onwards and retroactively for nobody.

**Why this one is executed where 1, 2, 3, 5, 9 and 10 are not** — the same test as decision 4: those change what a Saudi customer is paid or
told the moment their setting is turned on; this cannot, because the readings are arithmetically identical wherever the rate is 1.

**The fallback did not move with the default, deliberately.** An unrecognised value still reads as `as_each_writer_does_today`: a typo must
not carry a decision. Here that costs consistency rather than money — the fallback pays LESS, never more.

**What is NOT done, and is named rather than left to be rediscovered.** The two routes that call both writers still call both; 11A makes
the amount the same either way, so the double call no longer changes what a referrer is paid, but one of the two calls is still dead code
and collapsing it is a separate change. And nothing restates a referral already credited at a quarter of the figure — that is a money
movement over production rows, so rule 4: recorded, not done.

**The criterion.** This is the referral instance of E-16 ("one currency unit and rounding for wallet debits and credits"), not a separate
question, and it does not close E-16 on its own: the axis's other instances are still open and an answer here is an answer about the unit a
wallet credit is stored in.

**How to reverse it.** `GCC_WHAT_A_REFERRAL_REWARD_PAYS=as_each_writer_does_today`. The platform is then the five-way split again, to the
halala, and `test_as_it_ships_one_figure_for_every_writer_is_the_reading_in_force` says so in its failure message rather than letting the
reversal pass silently. The four cases that are records of the split now select it in their first line, so each says which reading it is
about.

### Owner-register decision §3.7 — how a labelled total over six currencies is printed

**The option taken: a BLOCK PER CURRENCY, in the two transaction-report summary documents, shipped off** (and since, under the same switch, the expense documents, the earning cards and the cards and payment panels of nine report screens: the report screens record below, 2026-12-22)**.** The register's own
recommendation (`OWNER_DECISIONS_AR.md` §3 item 7, column توصيتي) was "سلسلة لكل عملة وكتلة لكل عملة", and this is the block half of it
for the surface the register itself calls small, well understood and prepared: `TransectionReportPdfService` accumulated sixteen totals
in one loop, so grouping that loop by the order's currency reuses all thirteen of its calculators untouched.

**The option refused, and why it is refusable on arithmetic rather than on taste: ONE NUMBER, CONVERTED.** There is no rate that makes
it true. An order's `currency_rate` is 1 by construction -- `StorefrontCurrency::currencyRecordedOn()` honours a recorded currency only
at that rate, because what any other rate means for a stored amount is itself an open decision and an order is not re-scaled by a guess
-- so the platform holds no rate between two markets' money to convert WITH. A single converted figure would have to invent one. The
register says it in one line and it is the whole of the reasoning: **a mixed total is not a smaller truth, it is a different and false
one.**

**What changes in behaviour.** On the decision, each of the two documents prints its labelled totals once per currency the period's
orders were sold in -- 14 rows on the admin's, 13 on the vendor's -- each block captioned with its currency code and each figure printed
through `orderMoney()`, the same helper every money cell of the SCREEN those documents summarise already uses. A block's caption and its
figures are read through one call path (`withinOrderCurrency`), so they cannot name different money: a block whose recorded pair the
platform will not honour is captioned in the panel's currency AND printed in it. Blocks are ordered for a reader -- recorded currencies
first in code order, the orders recording none last -- and not by the database. One currency is one block whatever case or padding the
row recorded, because the renderer upper-cases and trims; but one currency recorded at TWO rates is two blocks, because those two states
print in two different currencies and merging them would recreate the defect under a per-currency heading.

**What this closes, measured.** The page was internally contradictory and had been since D1-06 landed: `admin-views.transaction.order-list`
prints every row with `orderMoney(order: $transaction, ...)`, and the two documents summarising it added riyals to dinars and multiplied
the sum by one more rate. The register names five surfaces for this question; **this record closes the fourth, which is 27 of its 32
cells.** The expense summary document (5 cells), the vendor earning page's chart, and the two scalars above it are the same decision and
are NOT yet built -- they are named here so the remainder is not mistaken for finished. *Since built, the chart excepted: the report screens record below, 2026-12-22.*

**THE EXPENSE DOCUMENT IS NOW BUILT TOO, 2026-12-22, and this paragraph is corrected rather than left reading as it did.** Both halves of
it: the operator's 5 cells and the vendor's 4, through `ExpenseReportService::expenseBorneByInBlocks()`, which groups the orders by the
same block key this record's order half uses and then calls the EXISTING `expenseBorneBy()` once per group -- so the grouped answer and
the ungrouped one accumulate by the same four questions and cannot drift. Proven by
`tests/Feature/Reports/TheExpenseDocumentTotalsEachCurrencyOnItsOwnTest`, 8 cases and no database, including that all five figures are
grouped and that the four parts of each block sum to that block's own total. **The EARNING CARD is now built too, 2026-12-22**, by
`WhatTheStoreEarnedInBlocks`, the third service in this family and deliberately the same shape as the other two: it groups by the same
block key and totals each block with the same four sums, and the controller hands it three builders carrying the date and seller filters
and no select of their own, so the sums live in one place. Proven by `tests/Feature/Reports/WhatTheShopEarnedIsTotalledOneCurrencyAtATimeTest`,
7 cases on `blocksFromRows()`, the grouping and arithmetic with no database in them. **MEASURED while building it: this report, `seller-product-sale`,
holds ONE earning card** -- `total_store_earning` is the whole of it. *Corrected 2026-12-22:* the sentence that stood here said that the
earlier note naming two cards was therefore wrong. It was not: the vendor EARNING page is another screen, and it does print a
`total_earning` card, added across currencies (`seller-earning.blade.php:101`). That card prints a block per currency since the same day (the report screens record below, 2026-12-22). `RefundTransaction` carries `currency_code` and `currency_rate`, so all
three aggregates group consistently.

**THE CHART IS DECIDED AND DELIBERATELY NOT BUILT, 2026-12-22, and here is the whole of why.**

*Measured first.* `_apexcharts.blade.php` hands the figures over as ONE attribute, `data-statistics-value`, and
`public/assets/back-end/js/apexcharts-data-show.js:26` plots them as `series: [ { data: Object.values(statisticsValue) } ]` --
**exactly one series, hard-coded**. That file is shared: `public/assets/back-end/js/admin/dashboard.js` and
`public/assets/back-end/js/vendor/dashboard.js` both drive charts through the same partial and the same reader.

*The option taken:* **leave the chart plotting one series, and say in this record that its line is a sum across currencies.** The
figures BESIDE it -- the earning card and both summary documents -- are per-currency and correct; the chart's line is not, and
a reader of this record now knows it.

*The alternative rejected, and why:* giving the chart one line per currency means changing `apexcharts-data-show.js`, which
every chart in both panels reads, so a defect in it reaches the admin dashboard and the vendor dashboard, neither of which this
decision is about. It also means a legend and N lines where there was one -- a change to what the screen LOOKS like, not to a
figure's truth. The repository's own standing rules reserve that: the frontend is "intentionally legacy, be conservative", and
UI work is to "inject logic/conditional rendering only, never alter layout, structure, or design". Under the owner's rule of
2026-12-20, where two options are close the less harmful if wrong is taken, and a wrong answer here is wrong on four screens.

*What changes in behaviour:* nothing. The chart renders exactly as it did.

*How it is reversed:* the executable step, for whoever takes it, is three parts in this order -- (1) `seller_report_chart_filter`
returns a series per block key instead of one map, (2) `_apexcharts.blade.php` carries a list of series rather than one
attribute, and (3) `apexcharts-data-show.js` maps that list into `series`, keeping the single-series shape when it is handed
one, so the admin and vendor dashboards are untouched. It belongs behind the same `aBlockPerCurrency()` reading as the rest of
this decision, shipped off.

So §3.7 is **closed on its figures (since the report screens record below) and open on one chart's appearance**, which is a design decision, not a technical one.

**It ships OFF**, under the owner's rule of 2026-12-20 that new behaviour goes behind a switch shipped off and that Saudi behaviour stays
as it is. On a Saudi-only platform there is one currency and therefore one block, so no figure moves -- but the symbol beside it would,
wherever the panel's default currency is not the one its orders were sold in, and a change to a Saudi document is what that rule reserves.
The default reading returns exactly ONE block whose currency is null, and a null currency makes `withinOrderCurrency()` run its callback
untouched, which is byte for byte the `setCurrencySymbol(amount: usdToDefaultCurrency(...), currencyCode: getCurrencyCode())` both blades
held before. That is measured by
`ASummaryDocumentTotalsEachCurrencyOnItsOwnTest::test_a_block_with_no_currency_puts_nothing_in_force`, not asserted in prose.

**How to reverse it.** `GCC_HOW_A_TOTAL_OVER_MANY_CURRENCIES_IS_PRINTED=as_today`, or no such variable at all, which is what ships.
Nothing is written, no column is added and no stored figure is touched, so the reversal costs one setting and takes effect on the next
document rendered and the next report page opened. Both the absent value and an unrecognised one are measured as the default, so a typo never reshapes a money document.

**The proof.** `App\Services\Admin\Reports\HowATotalOverManyCurrenciesIsPrinted`, `TransectionReportPdfService::totalsInBlocks()`, the new
`orderCurrencyCode()` beside `orderCurrencySymbol()`, and both summary blades.
`Tests\Feature\Reports\ASummaryDocumentTotalsEachCurrencyOnItsOwnTest` (13 cases), plus the extended figure guard in
`ASummaryOfTheTransactionReportTotalsItsOwnColumnsTest::test_both_documents_are_handed_every_figure_their_view_reads`, which had to learn
to read `$block['totals'][...]` or all 27 money cells would have been guarded by nothing. Teeth, each applied and restored: dropping the
code normalisation → 1 red; dropping the rate from the group key → 1 red; putting the no-currency group first → 1 red; defaulting the
decision ON → 2 red; captioning a block from the panel instead of the block → 1 red.

### Owner-register decision §3.7, sixth surface — the four cards above the admin earning table

**The option taken: A BLOCK PER CURRENCY, shipped off, for the four money cards of the admin earning report.** This is the surface
`axis-d:145` names as what keeps it open -- *"the platform `total_earning` card above its table"* and its three companions -- and the
decision is §3.7's, already recorded above and not reopened. What is added here is the code half for this surface and the measurement
that found it was a SIXTH surface, not one of the five the register listed.

**What was measured first, at `067d255b`, before anything was written.** `ReportController::inhouseEarningPerCurrency()` already ran
the earning filter ONCE PER CURRENCY and the table beneath the cards already carried `currency_code` and `currency_rate` on every
row. What was still joined was the ADDITION: `addEarningStatistics()` added every pass's statistics into one set, and four cards of
`admin-views/report/admin-earning.blade.php` printed that sum through
`setCurrencySymbol(amount: usdToDefaultCurrency(amount: ...), currencyCode: getCurrencyCode())` -- line 57 the period total
(`array_sum(total_earning_statistics)`), line 63 the commission, line 67 the in-house earning, line 71 the shipping earning. So the
page contradicted itself exactly as the transaction report did before §3.7: its table said each sale's own money line by line, and the
four figures above it added riyals to dinars under one symbol.

**The option refused, and why.** The same one §3.7 refuses: ONE NUMBER, CONVERTED. There is no rate to convert with -- an order's
`currency_rate` is 1 by construction, so the platform holds no rate between two markets' money -- and a single figure would have to
invent one. Refusing it costs nothing here, because the pass-per-currency reads already exist; only the addition had to stop.

**What changes in behaviour.** On the decision, the card block repeats once per currency the window's orders were sold in, each
figure printed through `orderMoney(order: $block, ...)` -- the helper every money cell of the table below already uses -- and each
block captioned with `orderCurrencyCode(order: $block)` when, and only when, there is more than one. The counts beside them
(`total_in_house_products`, `total_stores`) do NOT repeat and are NOT added: they count products and shops, every pass returns the
same ones, and adding them would multiply them by the number of currencies. **The chart below the cards does not move**: it still
plots one series, which was decided and deliberately not built on 2026-12-22 for the reason recorded above, and it reads the SUM,
which this change keeps and proves equal under either reading.

**How to reverse it.** `GCC_HOW_A_TOTAL_OVER_MANY_CURRENCIES_IS_PRINTED=as_today`, or no such variable at all, which is what ships --
the same one setting as the rest of §3.7. On the default reading the service returns exactly ONE block whose currency is null, holding
the sum the cards have always shown, and a null currency makes `orderMoney()` run
`setCurrencySymbol(amount: usdToDefaultCurrency(...), currencyCode: getCurrencyCode())` untouched, which is byte for byte the
expression those four cards held before. Nothing is written, no column is added and no stored figure is touched. **A Saudi install
sees what it saw under EITHER reading**, because one currency is one pass, so the sum and the single block are the same figures --
measured, not asserted in prose.

**The proof.** `App\Services\Admin\Reports\WhatThePlatformEarnedInBlocks`, the fourth service of this family and deliberately the same
shape as `WhatTheStoreEarnedInBlocks`: it owns both the addition and the choice of reading, so the controller keeps only the passes.
`ReportController::addEarningStatistics()` and its `EARNING_COUNTS_NOT_MONEY` constant moved into it and are gone from the controller,
which is why the addition can now be proved with no database at all.
`Tests\Feature\Reports\TheEarningCardsTotalOneCurrencyAtATimeTest`, 12 cases. Teeth, each applied and restored: defaulting the decision
ON -> 1 red; making the two counts money -> 1 red; dropping the empty-window block -> 1 red; taking `return_amount` out of the money keys,
so the panel's total stops being the four groups less the return -> 2 red; dropping `inEarningCurrency()` from ONE of the payment
method's five reads -> 1 red. That last tooth is why the test reads the method's source as well as its figures: the service is handed
passes already separated, so a read that forgot to narrow would leave every figure assertion green while each pass totalled the whole
window.

**THE SEVENTH SURFACE IS BUILT TOO, in the same change: the PAYMENT STATISTICS panel beside these cards.**
`getAdminEarningPaymentFormattedData()` summed `init_order_amount` over four payment groups and the order-edit history's
`order_due_amount` over four more, with no currency in any of them, and the view printed six of those figures. It now takes an
`?array $earningCurrency` and narrows all five of its reads through the same `inEarningCurrency()` the earning filter uses, so every one
of its nine accumulations stays exactly where it was; narrowing the ORDERS narrows their edit history with them, because an edit row's
money is the money of the order it edits. `paymentPerCurrency()` then hands the passes to the SAME service the cards use, so the panel
and the cards cannot disagree about what a block is, and every one of its six keys is money, so every one is added. `total_payment` is
the four groups less the amount returned, and the test asserts that identity survives the addition.

**WHAT ON THIS SCREEN IS DELIBERATELY NOT PER-CURRENCY:** the two CHARTS. The earning chart plots one series and the payment pie draws
one set of slices, both for the reason recorded above -- `apexcharts-data-show.js` is shared by the admin and vendor dashboards, and a
legend with N series is a change to what four screens LOOK like, not to a figure's truth. Both read the SUM, which both services keep,
and the five `data-text` spans at the foot of `admin-earning.blade.php` that feed the pie still read `$payment_data`. A reader of this
record now knows those two lines are sums across currencies while every figure printed as text beside them is not.

**CORRECTED 2026-12-22: as it was first pushed (`23b230fe`), this panel did NOT look the same with the setting off.** The total inside the
ring had always been abbreviated from a thousand, with two decimals and the symbol on the left; the change printed it in full, with the store's
own decimals and its symbol position, so that a long total ran over the ring on a narrow screen. It also read the panel once per currency and
added the passes, and that sum is not always the figure of one read: an order recorded under an oddly spelled currency code, and one inside a
custom window longer than the 1,096 days the list of currencies is looked up over, were in none of the passes. With the setting off the panel
is again the single read and the text it has always been. `ThePaymentPanelReadsOnceAndAbbreviatesItsTotalTest` (39 cases, SQLite and MariaDB 10.11 strict) holds the
panel to the markup `067d255b` printed, byte for byte. An independent review of the repair then found three more faults of the reading with one
block per currency, each corrected with a case that fails without it: the ring cut a dinar total to two decimals beside a legend with three; a
currency code with an unusual spelling could be in no block or in two, because PHP named the blocks and the database's collation filled them (the
recorded spellings are compared as bytes now); and a currency that is in the period only through a tax or a refund row was printed as riyals.
That last one was older, and the in-house table and its export are corrected with the setting off as well.

**THE FAMILY IS NOT CLOSED, and the first count of it here was wrong.** It said that `$payment_data` has six producers, that all six build the
same six keys and that two of them come from a service. Read again: `Admin/ReportController:1176`, the vendor earning page, builds FOUR OTHER
keys from `seller_wallets`, a table that carries no currency at all (E-01), so a block per currency cannot be made from it; only
`Vendor/OrderReportController:53` comes from a service; and the four panels that do share these six keys are `Admin/OrderReportController:103`,
`Admin/TransactionReportController:108`, `Vendor/OrderReportController:53` and `Vendor/TransactionReportController:98`. Beside the panels stand
more cards that add currencies than this record named. They are the remaining work of `axis-d:145`.

### axis-d:146's last clause — how many decimals a figure converted into the default currency keeps

**The option taken: THE DEFAULT CURRENCY'S OWN DECIMALS, never fewer than two, behind a setting that ships at the two of today.**
`Convert::default()` ends in a rounding to two decimals in both currency models. `gcc.storefronts.currency.how_many_decimals_a_conversion_keeps`
now says how many: `two_as_today`, which is what ships, or `the_currencys_own`, read from `gcc.storefronts.currency.decimals` by the same
`StorefrontCurrency::decimalsOf()` the commission figure asks, so one table answers for the whole platform.

**The options refused, and why.** LEAVING IT AT TWO FOR EVER: the owner's own principle is that each currency's minor unit and decimals are
respected, and ISO 4217 gives the Kuwaiti dinar, the Bahraini dinar and the Omani rial three. CHANGING IT WITHOUT A SETTING: this is what the
first version of this record did, and it was wrong; the correction below says how.

**What changes in behaviour: nothing, as this ships.** With the setting on, a store whose default currency has three decimals keeps the third:
at 0.307 a dollar's worth of points credits 0.307 dinars instead of 0.31. Where the default currency has two decimals, as the riyal has, nothing
moves under either reading. A currency the configuration names no decimals for keeps the two this has always kept.

**It moves money, so it is part of the question financial decision 1 answers.** That decision is RECORDED above (option A,
`one_dollar_per_rate`, shipped off), and its arithmetic runs through this function: `WhatAPointIsWorth` multiplies by `Convert::default(1)`. The
two settings are therefore turned on together, after a finance reading, in a market whose currency has three decimals.

**CORRECTED 2026-12-22, the day it was written.** The change was first pushed without a setting, in `e1059a24`, on the reasoning that on
riyals it is the same expression. Three things in that reasoning were false, and they are kept here because a reader should know how they were
found:

1. *"It is not financial decision 1, which stays the owner's."* Decision 1 had already been taken, and it says that what a point credits does
   not move until its setting is turned on. The unswitched change moved it in every three-decimal multi-currency store. It moved four more kinds
   of figure beside it: the money a delivery's points are counted from, the check of a refund request against the customer's points, two
   thresholds the seller app is told, and what the admin's customer-settings form shows.
2. *"In the single-currency model it costs one primary-key read."* It cost more than that: a store that has no `currencies` table at all, which
   that branch had never needed, answered with an error. CI run 51016242698 on MariaDB 11.4.2 found it, and `510baca6` took the read out.
3. *"There is no setting to turn, because there is nothing to turn off on today's platform."* The rule of 2026-12-20 is that new behaviour ships
   behind a switch that ships off, and it does not ask whether anybody would notice.

**How to reverse it.** `GCC_HOW_MANY_DECIMALS_A_CONVERSION_KEEPS=two_as_today`, or no such variable at all, which is what ships. Nothing is
written, no column is added, and an unrecognised value is read as today's two.

**The proof.** `App\Services\Money\HowManyDecimalsAConversionKeeps`, `App\Utils\Convert::default()`, whose body is again the one it had before
`e1059a24`. `AConvertedFigureKeepsItsCurrencysDecimalsTest` (27 cases: both currency models, both readings, a store with
no `currencies` table) and `WalletCurrencyConsistencyTest` (62) on SQLite and on MariaDB 10.11 in strict mode. An independent reviewer compared
every answer of `Convert::default()` with `067d255b`'s, and found no difference with the setting as it ships.

### Owner-register decision §3.19 — whose coupon a `first_order` coupon is, when one write path left the column unanswered

**The option taken: (أ), THE WRITE PATHS ANSWER THE COLUMN WITH 0** — the register's own recommendation
(`OWNER_DECISIONS_AR.md` §3 item 19, column توصيتي). `coupons.customer_id` is nullable and its own migration,
`2022_12_17_035723_few_field_add_to_coupons_table.php:20`, carries the comment `0 = all customer`. So 0 is not a convention chosen here:
it is the platform's own answer for "anyone", written into the schema before this programme existed, and NULL is a third state the two
readers of the column disagree about.

**The register's row 19 was STALE when the delegation arrived, and the correction is part of the decision.** It says "both seller write
paths" write NULL. Measured against the tree: **four of the five write paths already wrote 0**, and one of them says in its own docblock
that it "used to" write NULL and was fixed. What was left was the seller API's own `update()`, which assigned `customer_id` inside its
`discount_on_purchase` and `free_delivery` branches ONLY — so an edit that CHANGED a coupon's type to `first_order` left the previous
type's customer id on the row, producing a coupon that claims to be everybody's first-order coupon and is in fact scoped to one person.
That is a narrower and a different defect from the one the register describes, and it is the one this record closes.

**The option refused, and why: (ب), WIDEN THE THREE CUSTOMER LISTS TO READ NULL AS EVERYBODY.** It reaches the same visible outcome with
no write change, which is its whole appeal, and it is refused for two reasons that are measurable rather than aesthetic. First, it writes
the looser reading into three further places and **keeps two meanings for one column** — the thing that made this a defect at all.
Second, under delegation point 3 it is the MORE harmful of the two if it is wrong: (أ) changes what a coupon written from now on holds,
and nothing else; (ب) changes what every coupon already written is offered as, in three lists, at once, with no switch. The test that
would have had to move under (ب) is
`Tests\Feature\Storefront\StorefrontCouponCustomerViewTest::test_no_list_offers_a_coupon_whose_customer_is_unset`, and it stands
untouched, so the refusal is recorded in the suite and not only here.

**What changes in behaviour.** One route, `PUT /api/v3/seller/coupon/update/{id}`, now writes `customer_id` for every coupon type instead
of for two of them. For the two types whose form names a customer the written value is the posted one, exactly as before — pinned by a
data-provider case over both, because answering the column unconditionally would be a worse defect than the one it fixes if it answered
with 0 for every type. For any other type, `first_order` included, the column is answered 0. Nothing else moves: the four add paths
already did this, the two panels' edits already did this, no list query changes, no stored row is rewritten, and **Saudi behaviour is
unchanged** — the vendor panel's form offers only the two types that name a customer, so on that surface this type needs a POST made by
hand.

**Not behind a switch, and the reason is the rule's own exception.** Delegation point 3 asks for new behaviour behind a switch shipped
off "where possible". A switch here would mean shipping, as the default, a route that writes a coupon one of the two readers calls
nobody's and the other calls everybody's — i.e. keeping the defect reachable on purpose. The repair restores the platform's existing
answer at the one site that had drifted from it rather than introducing a behaviour of its own, so there is nothing for a switch to
protect.

**How it is reversed if the owner disagrees.** Put the two assignments back inside the two type branches of
`RestAPI/v3/seller/CouponController::update()` and delete the `CouponService::customerOfACouponOfType()` call above them; the reader stays
where it is for the four add paths. Three cases of
`Tests\Feature\Coupon\AFirstOrderCouponIsEveryonesOnEverySurfaceTest` go red and name the behaviour that was wanted back, which is the
point of writing them. No data is migrated by the change and none is migrated by the reversal.

**THE BACK-FILL OF THE EXISTING NULL ROWS IS WRITTEN OUT AND NOT RUN**, under delegation point 4: it is a write to production data.
The executive step, precisely, for whoever is authorised to take it (**rewritten on 2026-12-23: it used to hand over an SQL statement, and no
document of this programme does that any more, m:430; the decision itself is unchanged**):

```bash
# Read the list first. It writes nothing. If it is empty there is nothing to do and nothing to authorise.
php artisan coupons:open-to-everybody
# The write, bounded to the types whose form asks for no customer. Each coupon leaves a line on the audit trail.
php artisan coupons:open-to-everybody --write --reason="who asked for it and why"
# The way back. A coupon somebody edited in between stays as they left it.
php artisan coupons:open-to-everybody --put-back --reason="why it is taken back"
```

Its effect, stated so that it is authorised knowingly and not as a tidy-up: **every affected coupon becomes spendable by, and visible to,
every customer of its market.** Today those rows are offered by no list and already deduct at checkout for anyone who types the code
(`OrderManager::getTotalCouponAmount()` asks `$coupon['customer_id'] != 0 && ... != $user['id']`, and in PHP `null != 0` is false), so the
back-fill does not create the spending — it makes it discoverable, which for a live coupon is a change in how much of it is spent. A row
the command only counts, and never changes, is a coupon whose own form asked for a customer and got none, which is a different question and is
not answered by this decision. **Without the back-fill nothing is wrong and nothing is lost:** the rows stay as they are, and the only
thing that changes one is its own seller editing it, which is
`AFirstOrderCouponIsEveryonesOnEverySurfaceTest::test_an_existing_unset_customer_is_answered_the_next_time_its_seller_edits_the_coupon`.

**The proof.** `CouponService::customerOfACouponOfType()` is now the one reader — made public, with the decision in its docblock — and
both seller API halves ask it instead of carrying the rule inline, which is how they came to disagree. **`CouponService::getUpdateData()`
is deliberately untouched**: it builds its array with `+=`, which does not overwrite a key already set, and then ends with a direct
`customer_id = 0` for `first_order`, so its apparent triple assignment of that column is correct and must not be tidied; the admin edit is
driven through its own route here so that a later tidying shows up in the suite. `Tests\Feature\Coupon\AFirstOrderCouponIsEveryonesOnEverySurfaceTest`,
11 cases / 20 assertions / 0 failures, driving all six write paths. Teeth, each applied and restored: putting the `update()` hole back → 3
red; answering the column with 0 for every type → 2 red.

### Owner-register decision §3.18 — a coupon typed with three decimals loses the third, wherever the platform shows two

*(Superseded on 2026-12-26 by the owner's decision 1 (F-045), written at the end of this file: every surface writes a currency by its definition.)* **The option taken: (ب), REFUSE THE CONFLICT — a market whose currency uses more decimals than the platform SHOWS is not ready to sell**,
and the readiness report names the number to raise. That is the register's own recommendation (`OWNER_DECISIONS_AR.md` §3 item 18,
column توصيتي) and its own reason: **«بوابة إعداد أوضح من حساب»** — a settings gate is clearer than arithmetic.

**The loss, measured rather than described.** `coupons.min_purchase` is `decimal(40,20)`, so a seller's 50.505 dinars is STORED whole —
`SellerCouponIsStoredAtFaceValueTest` has proved that since round 17. What is lost is the ROUND TRIP, and at a platform setting of 2 one
coupon has three amounts:

| | figure | why |
|---|---|---|
| the column | **50.505** | what the seller typed and what is charged |
| the edit field | **50.50** | `usdToDefaultCurrencyForEditing()` FLOORS at the decimals in force |
| the list beside it | **50.51** | `number_format()` ROUNDS at the same setting |

A form posts back the figure it shows, so the next save writes **50.5** over the 50.505. The seller is shown an amount they never typed,
in two different wrong versions, and loses the third decimal by pressing a button that says Update. The two helpers' arithmetic was run
rather than read: 10.555 → 10.55 and 10.56; 0.125 → 0.12 and 0.13.

**Why the operator's surfaces are where it bites, and a market's own pages are not.** `decimal_point_settings` is one of the three
settings a market overrides (`StorefrontCurrency::CURRENCY_SETTINGS`), so a page served AS Kuwait already shows three decimals. Both
panels and the seller API see every country, so they read the PLATFORM's value — which is why the gate had to be given
`platformDecimals()`, a reader that deliberately looks past the override. A gate built on `decimalsInForce()` would be handed the market's
own 3 and would find itself satisfied by the very market it exists to refuse; that is pinned from inside the market by
`AMarketIsNotOpenedWhileThePlatformHidesItsThirdDecimalTest::test_from_inside_the_market_the_override_answers_three_and_the_gate_still_refuses`,
and it is the single mistake that would have made this decision a decoration.

**The options refused.** **(أ) show and store by the CURRENCY's decimals** — refused because it makes the currencies table the master of
money in place of the platform setting, and the table has no decimals column to be master with (`defaultCurrencyDecimalPoints()` says so
in its own docblock: the platform has ONE notion of an exponent, this setting). Its real cost is breadth: thirty-one view files carry a
hard two-decimal `step`, and each would have to learn the currency. **(ج) leave it and record that a three-decimal market runs at a
setting of 3** — refused because that is a trap for the operator rather than an answer: nothing enforces it, so the market opens and the
loss is silent, which is the state this record found.

**What changes in behaviour.** One prerequisite, in the place the preflight already asks the currency question — not a tenth one.
`StorefrontCurrency::isReady()` now answers false for a market that trades in its own currency whose code needs more decimals than the
platform shows, and `StorefrontPreflight::unmet()` reports it under `currency`. The readiness report's status gains a fourth refusal
beside its three, naming the figure: *"decimals: raise decimal_point_settings to 3 (the platform shows 2, and KWD needs 3)"*. More
decimals than the currency needs is not the conflict — the gate asks for enough, not for exactly as many.

**SAUDI ARABIA IS UNAFFECTED, whatever the switch holds**, as the register says of all three options. SAR uses two decimals, the platform
default is two, and the default market is answered ready before its currency is looked at. Asserted at five settings (0, 1, 2, 3, 4), not
asserted about.

**IT SHIPS OFF, and I am recording that I wrote it ON first and the measurement withdrew it**, because the reasoning was plausible and
wrong and the next reader deserves the correction rather than the conclusion. The argument for ON was that nothing could reach the gate:
`isReady()` answers true for the default market and while `gcc.storefronts.currency.enabled` is off, that switch ships off, SA is the only
market shipped active, and SAR uses two decimals against a platform default of two. **Every clause of that is true of PRODUCTION and none
of it is true of the test suite, which is where everything in this programme is proven.** Dozens of worlds switch storefront currency on
for KW, BH or OM and leave the platform at two decimals, because until now nothing asked. Measured over `tests/Feature/Currency` and
`tests/Feature/Storefront`, as two runs of the same 6,216 tests: **GREEN with the gate off; 591 failures and 12 errors with it on.**

So the owner's rule of 2026-12-20 — new behaviour behind a switch that ships off, where possible — was right, and the departure from it
was not. It ships off like the four prerequisites beside it (`needs_a_payment_account`, `needs_a_catalogue`, `needs_a_theme`,
`needs_shipping`), though for a different reason: theirs is D1-16's open question, mine is that turning it on is a deliberate act with a
known cost. **What that cost is, exactly:** the worlds above have to raise their own decimals first — which is precisely what the gate asks
of an operator, so the suite's own figure is the migration estimate for the decision. The least-harmful reading of delegation point 3 also
comes out this way once the figure is known: a change that reds 591 tests on the day it ships is not the less harmful error.

**How it is reversed.** `GCC_SALE_GATE_NEEDS_THE_DECIMALS_ITS_CURRENCY_USES=false`. Nothing is stored, no column is added, no market's
record changes, so the reversal costs one setting and takes effect on the next request. One case asserts exactly that.

**THE HALF THIS DOES NOT CLOSE, named so the remainder is not mistaken for finished.** A gate that says "raise the setting" is a lie if
raising it changes nothing on the form. The vendor panel's coupon edit carried `step=".01"` on all three money fields — a hard
two-decimal floor in the BROWSER, which would have rejected the third decimal the field was filled with. Those three now read
`smallestUnitOfTheDefaultCurrency()`, the same setting the value is filled from, so the step and the value cannot disagree. That is the
one form the register names. **Thirty other view files carry the same hard step and are NOT closed** — they are the same family and a
later round's work, and the admin coupon form needs none of it because it already carries `step="any"`.

**The proof.** `StorefrontCurrency::platformDecimals()`, `showsEnoughDecimalsFor()`, the clause in `isReady()`, the fourth status in
`statusOf()`, the new `smallestUnitOfTheDefaultCurrency()` beside `defaultCurrencyDecimalPoints()`, and the vendor coupon edit form.
`Tests\Feature\Currency\AMarketIsNotOpenedWhileThePlatformHidesItsThirdDecimalTest`, 21 cases. Teeth, each applied and restored: reading
`decimalsInForce()` in place of `platformDecimals()` → 1 red, and only from inside the market, which is why that case exists; putting one
hard `step=".01"` back on the form → 1 red. **`StorefrontCouponFormMoneyTest::test_a_three_decimal_coupon_loses_its_third_decimal_when_the_platform_shows_two`
asked, in its own docblock, to be told which repair was chosen if it ever changed; it now says (ب), and its measurement of the loss is
deliberately unchanged, because (ب) stops such a market being OPENED and does not teach the field a third decimal.**

### Owner-register decision K-06/K-12 — how long an unsent offline sale may sit, and who may remove a failed one

> **Since 2026-12-23** the manager half described below as not built is built, and the app reads the roles of its shop. See "An overdue till sale is shown and is written off
> through the server", at the end of this file.

**The two options taken, which are the register's own recommendation (`OWNER_DECISIONS_AR.md` §2, `k:467` `k:468`, توصيتي
«يومان + مدير المتجر»): a queued POS sale becomes OVERDUE after two days — not deleted, not dropped, not stopped — and an overdue sale
is no longer the seller's to take off the device.**

**WHAT THE TREE HELD, MEASURED BEFORE ANYTHING WAS WRITTEN.** The register says of this row *"Until answered there is no behaviour for a
test to assert"*, and that was exactly right.

 - **`k:467`: there was NO rule in time at all.** `OutboxPolicy.maxAttempts = 10` bounds how many times a sale is REPLAYED and says
   nothing about how long it may wait. `PendingPosOrder.createdAt` was recorded, written to the disk, printed in the failed-sales sheet
   — and read by nothing for a limit. Grepped across the outbox files for a duration, an expiry or an age check: none.
 - **`k:468`: the signed-in seller removed their own.** `OfflineSalesController.remove()` and `clear()` filter by `_isOwnSale`, so a
   seller reaches their own sales and no other seller's. Nothing consulted a role, a permission or the platform.

**THE OPTIONS REFUSED, for `k:467`.** **(أ) delete a sale older than two days** — refused, and it is the one option that must never be
taken: `OutboxPolicy`'s own docblock records that an earlier version deleted a sale after its tenth failure *"without a word, and the
seller never learned that a sale had not been recorded"*. A queued sale is the only record of money taken at the counter. An age rule
that deletes is the same fault with a clock on it. **(ج) no rule at all, which is today** — refused because a sale that represents money
can then sit unsent for a month with nothing escalating, and the only signal is a count the seller has to go and read.

**THE OPTIONS REFUSED, for `k:468`.** **(أ) the seller may remove any failed sale of their own, which is today** — refused as the whole
answer, because once a sale is overdue it is precisely the one the shop has not accounted for, and letting the person who rang it up
discard it unobserved is the gap the criterion names. **(ج) nobody may remove one; it leaves only when the server records it** — refused
because a sale the server will never accept (a product deleted, a customer gone) would sit for ever with no way out, and a banner that
can never be cleared is a banner the seller learns to ignore, which is the same harm as deleting.

**WHAT CHANGES IN BEHAVIOUR.** `OutboxPolicy` gains `overdueAfter = Duration(days: 2)` and three readers: `isOverdue`, `overdueAmong`
and `mayBeRemovedBySeller`. The controller gains a clock it can be given (`now`), `overdueSales` and `mayRemove`; `remove()` refuses an
overdue sale **and now answers whether it removed one**, because a dialog that says yes and then does nothing is the silence this outbox
exists to end; `clear()` keeps an overdue sale, since a rule that a sale cannot be discarded one at a time but can be discarded in a
batch is not a rule. The failed-sales sheet shows no delete button on an overdue sale and says why instead, in both languages
(`sale_overdue`, `sale_overdue_explained`).

**Nothing is deleted, nothing stops being sent, and no request changes.** An overdue sale is still queued, still listed, still retried by
the seller and still SENT the moment the server will take it — pinned by its own case. The two limits are deliberately read from
different things, and a case says so: a minute of bad signal can use all ten attempts on a sale that is perfectly fresh, and a server
unreachable for a week leaves a sale with one attempt that is the one the shop needs to see.

**THE MANAGER HALF IS NOT BUILT, AND THIS REFUSAL IS NOT IT.** The owner's answer is «مدير المتجر», and **this app has no manager, staff
member or role of any kind**: grepped over `lib/` for role, permission and staff, and the only hits are the `permission_handler` package
and the platform-admin shell, which is a different principal entirely. The authority has to come from the SERVER. What is buildable here
is the refusal, and the refusal is all that was built. **The executive step, written out and deliberately not run:** the seller API would
have to answer, on a route a till can reach, whether the signed-in principal may write off an unsent sale — a permission beside the
delegable ones `SellerStaffAccessMiddleware` already reads — the app would have to carry it in the session and ask it in
`mayBeRemovedBySeller`, and the sheet would have to offer the button again when it is held. That is a backend change, a contract change
and an app release, so it is three approvals away and none of them is this round's.

**SAUDI ARABIA IS UNAFFECTED, and so is every market**: this is a rule about a queue on one device, with no market dimension, no setting
and no server call. It is the same in every storefront and with storefronts off.

**IT SHIPS IN NO RELEASE, which is this decision's "off".** Delegation point 3 asks for new behaviour behind a switch that ships off
where possible. Here the lever is ONE constant and the long value is the off position: `isOverdue` is a single comparison against
`overdueAfter`, so raising it to a duration nothing reaches leaves the outbox exactly as every build before this one — asserted as
arithmetic in its own case, not described. A second boolean beside it would be two levers for one rule. And the release itself is the
owner's: **no seller-app version change and no app-store release without his approval**, so this code reaches no real till until he says
so. What I am NOT claiming, because I made exactly that mistake with §3.18 four hours ago: I have not measured this against a real till,
only against the suite. What the suite says is in the proof below.

**How it is reversed.** Raise `OutboxPolicy.overdueAfter`. Nothing is stored, no column is added, no sale's record changes and no server
is told, so the reversal is one constant and one build. If the owner's figure is not two days, that same constant is where it changes.

**The proof.** `lib/features/pos/domain/models/outbox_policy.dart`, `offline_sales_controller.dart`, `failed_sales_sheet.dart`, and two
words in `assets/language/{en,ar}.json`. `test/offline_outbox_overdue_test.dart`, 10 cases. Teeth, each applied and restored: reading the
attempts in place of the clock → 6 red; `remove()` stopping asking → 1 red; `clear()` sweeping the overdue away with the rest → 1 red;
`overdueAfter` raised to a week → 5 red. The two existing outbox files were given a clock pinned to their own sale's moment, with the
reason written in each: every sale in them is dated 18 November 2026, so against the real clock all of them are overdue and those files
would have been measuring THIS rule by accident instead of the behaviour they were written for. CI's own POS step plus the new file:
**132 tests, 0 failures.**

### Owner-register decision h:105 — which postal-code pattern each market enforces, and in which markets it is enforced at all

**The option taken: the PATTERNS stand exactly as they are, and enforcement becomes PER MARKET, shipping off in every one of them.**
Nothing about which markets to turn on is decided here, and the reason is point 4 of the delegation: it cannot be decided without
reading production data.

**WHAT WAS ALREADY BUILT, measured before anything was written.** This criterion names four checks, and all four exist on `main`:
the phone format (`MarketPhone`, round 10), regions and cities for the other five markets (`ShippingAddressService::placeOfAnotherMarket()`,
round 10, dormant), and the postal code (`MarketPostalCode` + `assertPostalCode()`, round 15, dormant). The register's own note,
*«No market has a postal-code rule at all, Saudi included»*, was the state at Discovery and has been out of date since round 15.
**So there was no missing check to write, and I wrote none.** *(Corrected on 2026-12-22: the checks were written and three of them were not reached by a real save. See "An address in one of the five other markets is judged where it is saved".)*

**THE PATTERNS ARE NOT MINE TO CHANGE, and (ج) "narrow them to allocated ranges" is refused.** Five digits in Saudi Arabia and
Kuwait, three in Oman, three or four in Bahrain, and **no postal code at all in the Emirates and Qatar** are the Universal Postal
Union's published addressing formats, which is why the last two are `null` rather than a pattern nobody could satisfy. Which
*ranges* inside a length are allocated is not a fact that holds still — a new district gets a code — so compiling one in would make
the platform refuse a real address the week after a release. An operator with a licensed gazetteer narrows a pattern in
configuration, which is where it already lives.

**THE GAP THAT WAS REAL, and it is the code half of this decision.** The class's own docblock and the configuration beside it both
promised that the rule *"is adopted market by market after the stored codes have been read"* — **and `enforced` is ONE boolean over
all six markets.** The only two settings were *judge nothing anywhere* and *judge everything everywhere*. The owner's question is
literally WHICH MARKETS, and the code could not express the answer. `gcc.storefronts.postal_code.enforced_in` is now that answer's
shape: a list of ISO codes, each enforcing the rule in that market alone, read by `MarketPostalCode::enforcedIn()`, which
`answersItsMarket()` asks in place of the old global.

**It is the narrower lever, not a second one.** `enforced` still enforces all six, so nothing that reads the old switch changes
meaning, and a case asserts exactly that. An unnamed country is read as the default storefront here too, by the same reader
`patternOf()` uses, so the two cannot disagree about which market an unnamed address is in.

**The option refused for the switch: a per-market PATTERN override instead of a per-market SWITCH.** Refused because it answers the
wrong question — the patterns are published facts and are already overridable in configuration; what was impossible was turning the
rule on in one market and not another, which is the thing the owner was asked about.

**IT SHIPS OFF IN EVERY MARKET**, which is today's behaviour everywhere. `enforced` is false and `enforced_in` is empty, so not one
code is judged in any market, and with the unified address off the check is unreachable as well. Saudi Arabia is unaffected in
particular, and that is the whole value of the narrower lever: it is the market whose stored codes hold free text, so it is the one
that must be left alone while another is adopted.

**WHICH MARKETS TO NAME IS NOT DECIDED, AND THIS IS A POINT-4 ITEM.** A market with stored addresses cannot be judged until its
stored codes have been read, because turning the rule on refuses an address a customer can save today. **The executive step, written
out precisely and deliberately NOT run:** on the production database, `SELECT country, COUNT(*) AS addresses, SUM(CASE WHEN zip IS
NULL OR TRIM(zip) = '' THEN 1 ELSE 0 END) AS without_a_code, SUM(CASE WHEN zip REGEXP '^[0-9]{5}$' THEN 1 ELSE 0 END) AS five_digits
FROM shipping_addresses GROUP BY country` — one row per market, the pattern in the third column replaced by that market's own from
`gcc.storefronts.postal_code.markets`, and the answer read against the market's own length. A market whose `without_a_code` plus
`matches_its_pattern` equals its `addresses` can be named in `enforced_in` and nothing a customer has saved is refused; any other
market needs the mismatching codes looked at first. **That is a read of production data, so it is recorded and not run.** The same
query against a market with no stored addresses answers zero of everything, which is why a NEW market is the safe first name on
that list.

**How it is reversed.** Empty `GCC_POSTAL_CODE_ENFORCED_IN`. Nothing is stored, no column is added, no address is changed, so the
reversal is one setting and takes effect on the next request.

**The proof.** `MarketPostalCode::enforcedMarkets()` and `enforcedIn()`, `answersItsMarket()` asking the second instead of the
global, the configuration entry and its `.env.example` line.
`Tests\Feature\Address\AMarketJudgesItsPostalCodeByItsOwnRuleTest` grew from 33 cases to **41 / 101 assertions**: the ships-off
state by name as well as globally, one market named and the other five untouched, the case and spacing an operator types, the old
switch still meaning all six, an unnamed country read as the default market, a list that is not a list, and a named market that
operates no postal code judging nothing all the same. Teeth, each applied and restored: `answersItsMarket()` back on the global
switch → 1 red; `enforcedIn()` no longer reading the default market → 1 red; a typed code not normalised → 2 red.

### Owner-register decision d:146 (the rate clause) — what a delivery credits in points when the store holds no factor to convert at

**The option taken: the points question is SET ASIDE AND RECORDED, and the order's own business goes ahead.** A parcel that has arrived
is recorded as delivered, the shop is settled and the courier is paid, and the one thing that could not be worked out — how much money
the points are counted from — is written to the log naming the order, so it can be credited by hand or by a later pass. Nothing is
refused and nothing is guessed.

**WHY THIS WAS OPEN, in the code's own words.** `Convert::default()`'s docblock has carried the question since the typed-money writers
were settled: *"The three loyalty credits do NOT yet ask, and that is written down rather than quietly patched, because where their
refusal belongs — refusing an order-status change for want of a rate, or crediting nothing and recording it — is a decision to make and
state, not to guess."* `App\Services\Money\TheStoresExchangeRate` is the one reader of whether the two rows of `currencies` yield an
honest factor, and eight writers of a seller's typed money ask it. The loyalty credit asked nothing.

**WHAT IT DID INSTEAD, MEASURED BY DRIVING IT, not assumed.** `Convert::default(100)` in the four stores that reader calls unusable, on
2026-12-21:

| the store | `Convert::default(100)` answered |
|---|---|
| no `system_default_currency` setting at all | **ErrorException**, "Trying to access array offset on null" |
| the setting names a currency row that is not there | **ErrorException**, the same |
| no `USD` row | **375.0** — the default rate applied as though a dollar stood at one riyal, silently |
| the `USD` row holds a rate of 0 | **DivisionByZeroError**, "Division by zero" |

So three of the four were a 500 and the fourth was a figure 3.75 times the one meant. **And the 500 arrives LATE.** At all three
delivery sites the order's status, its stock movement, `payment_status = 'paid'`, the shop's settlement and the courier's credit are
written BEFORE the conversion is reached, so the throw left a delivered and settled order whose status history was never written and
whose referral bonus never ran — and whose retry the delivery claim then refuses as already delivered.

**FIVE channels credit points, and they convert through TWO different helpers.** Found while this was being settled and not known
before: the three seller-API sites convert with `Convert::default()` (rounds to two decimals) and the admin and vendor panels convert
with `usdToDefaultCurrency()` (multiplies by `defaultCurrencyRate()` and FLOORS at the default currency's own decimals). *(How many decimals
`Convert::default()` keeps is since 2026-12-22 a setting of its own, shipped at two: "axis-d:146's last clause" above.)* The panels
never threw — `defaultCurrencyRate()` falls back to `1.0` where the USD rate is zero and to `?? 1` where the default row is absent — so
a panel credited at a factor the store does not hold in all four stores, quietly, measured at **37 points for a 100-riyal order where
10 were meant**. Worse, `defaultCurrencyRate()` reads the USD row through `exchangeRate(USD)` with the LOWERCASE `const USD = 'usd'`
while every other read uses `'USD'`, so on a case-sensitive collation the panels find no USD row where MySQL finds one: the same store
credits a different number of points on the two engines.

**THE OPTION REFUSED: refusing the status change for want of a rate.** It is what the eight typed-money writers do, and here it is the
wrong shape twice over. It cannot be done where the conversion is, because the books have already moved by then, so it would have to be
a gate above the save — which means a delivery that physically happened cannot be recorded because a row of `currencies` is missing.
Stock, settlement, the courier's charge and the buyer's parcel would all wait on a loyalty rate. Crediting nothing costs a customer
points that a log line names; refusing costs the platform its fulfilment record, and nothing names that.

**ALSO REFUSED: crediting at a rate of 1**, the shape `Convert::usd()`'s `?? 1` has and the shape the third store above already falls
into. It writes a wrong figure into a balance in silence, which is the one outcome no log can repair: nothing downstream can tell a
credit of 375 from a credit of 375.

**ALSO REFUSED: collapsing the two conversions into one.** The seller API rounds and the panels floor, and which is right is the
two-decimal clause of `d:146` and financial decision 1 — not this decision. Collapsing them would change what a panel credits in every
store that converts perfectly well. So each channel keeps its own arithmetic, through its own method, and what all five now share is
the QUESTION.

**WHAT CHANGES IN BEHAVIOUR.** A new `App\Services\Loyalty\WhatPointsAreCountedFrom` asks `TheStoresExchangeRate::isUsable()` once,
records the refusal once (`Log::warning('loyalty.the_store_holds_no_rate_to_count_points_from', ['order' => …, 'surface' => …])`) and
answers either the converted figure or nothing. Six call sites ask it:

 - `RestAPI/v2/seller/OrderController::order_detail_status` and `RestAPI/v3/seller/OrderController::order_detail_status` and
   `::updateOrderDetails` — the three delivery credits, through `theOrdersMoney()`;
 - `Admin/Order/OrderController` and `Vendor/Order/OrderController` — the two panel credits, through
   `theOrdersMoneyAsAPanelConvertsIt()`, which keeps `usdToDefaultCurrency()`;
 - `CustomerManager::countLoyaltyPointForAmount()` — **the fourth site, and the only one that is a GATE rather than a credit.** Both
   refund-request paths (`RestAPI/v1/OrderController` and `Web/UserProfileController`) compare its answer against the customer's
   balance and refuse the request when it is the larger, so in the store with no `USD` row a customer holding points enough for the
   real figure was told they had not got enough, and in the other three it was a 500 on the refund-request page. It answers **zero**
   there, which is what it already answers when the loyalty programme is off: a gate with nothing to say lets the request through, and
   the points half of the refund is judged downstream by `WhenARefundWouldTakePointsBelowZero`, which allows the debit in full today
   whatever the balance.

**NOTHING CHANGES FOR A STORE THAT CAN CONVERT**, which is every store that can convert at all: `isUsable()` answers true for the whole
single-currency model without reading a row, and true for a multi-currency store whose two rows are there. The Saudi platform is
untouched, and four cases say so with the figure. **No switch**, and point 3's "behind a switch that ships off" is met another way: the
new branch is reachable only in the four broken stores, where today's answer is a crash or a wrong figure, so it ships dormant by
construction. That is the same shape, for the same reason, as the eight writers of
`Tests\Feature\Money\TheConvertUsdWritersAskWhetherTheStoreHoldsARateTest`, which were given a refusal and not a setting.

**HOW IT IS REVERSED.** Delete `WhatPointsAreCountedFrom` and put `Convert::default($order->order_amount - $order->shipping_cost)` back
at the three seller-API sites, `usdToDefaultCurrency(amount: …)` back at the two panels and `Convert::default($subtotal)` back in
`countLoyaltyPointForAmount()`. That restores the four answers in the table above exactly, crash for crash. Nothing else reads it, no
stored figure differs in a store that can convert, and there is no data to migrate either way.

**WHAT THIS DOES NOT SETTLE, and is not to be read as settled.** (a) The two-decimal clause of `d:146` itself — `Convert::default()`
still rounds to two decimals, which on a three-decimal default currency loses a tenth of a fils per unit; that is financial decision 1
and the owner's own priority 2, and it changes what a customer earns. (b) The two conversions disagreeing. (c)
`RestAPI/v3/seller/SellerController::getSellerInfo()`, which converts the shop's two thresholds with `Convert::default()` for DISPLAY
and asks nothing, so a shop-info read is still a 500 in three of the four stores; what a seller's app should SHOW when the rate cannot
be worked out is a product question and not this one, and it is named here rather than answered. (d) The lowercase `exchangeRate(USD)`
read inside `defaultCurrencyRate()`.

**HOW IT WAS PROVED.** `Tests\Feature\Loyalty\WhatPointsAreCountedFromTest`, **16 cases**, driving the real channels through the world
the referral characterization uses — the only fixture in this repository that reaches all five. Four unusable stores against the
reader; a converting store and the single-currency model answering the figure they always have; the log line asserted by its message,
its order and its surface; all three seller-API sites and both panels delivering the order and crediting nothing; all five crediting
their usual figure where the store converts; the refund gate at zero and at 75. Teeth, each applied and restored: the question made to
answer yes always → **6 errors and 4 failures**; the v2 site's null check dropped → 2 red; the admin panel's dropped → 1 red; the refund
gate ignoring the answer → 1 red; the log line removed → 1 red.

### Financial decision 5, carried out — the two screens it named (E-14)

**This carries out what financial decision 5 already recorded and decides nothing new.** That record named two screens that wait on no
ruling: one that shows an operator that a points balance is negative, and one that tells a customer why. Both are built. The rule is
untouched: `clamp_to_zero` is still the option taken, and `gcc.loyalty.when_a_refund_would_take_points_below_zero` still ships as
`allow_as_today`.

**The option taken.** Three places, all silent unless a balance is below zero:

- The admin customer page says under the points figure that a refund took back more points than the customer still had, and that new points
  pay it off first.
- The admin loyalty report has a panel with the number of customers below zero, the points that is in all, and at most ten of them by name,
  the furthest below first, each with a link to their page, and a line for how many more there are
  (`App\Services\Loyalty\CustomersWhosePointsAreBelowZero`).
- The website's loyalty page tells the customer why the balance is below zero and that points from the next orders bring it back to zero
  first.

An employee restricted to some countries sees neither operator text and nothing is read for them, because the balance is one figure for
every market. That includes a finance reader who holds the every-country transactions permission.

**The options refused, and why.** A screen of its own: the report already is the place for points, and a panel that is absent when there is
nobody costs an ordinary shop nothing. An index on `users.loyalty_point`: it would take the panel's statement from 1.0 to 1.5 seconds to
about 8 ms on 1,000,000 customers, but it alters the largest table, and the page's own customer picker already costs as much. Following the
report's date and type filters: a balance is how things stand now. A new API field: both API answers already carry the negative number.

**What changes in behaviour.** At zero or above nothing: the three pages are byte for byte what they were. Below zero the three texts
appear. There is no setting, no migration and no write. It restates no balance that is already below zero, and the customer app says
nothing yet: it holds the figure already and needs a release.

**A correction this work found.** Decision 5 and OPEN-FINANCIAL-DECISIONS.md call below zero a state the ordinary path reaches: earn points,
use them, be refunded. All four refund doors (admin panel, vendor panel, seller API v2 and v3) compare the points first and refuse the
WHOLE refund, money included, when the customer holds fewer than it would take back. That check runs before the balance lock, so below zero
is reached when points are used between the check and the write, or it is a balance older than the check. Measured through the admin route:
5 points held and 20 wanted back is refused; 50 points that fall to 5 during the request end at -15.

**One thing to look at before a market is given its own points account.** The backfill of market accounts carries positive balances only, so
a customer below zero would start that market at 0 while the panel still shows the old figure. No market is listed today.

**How to reverse it.** Remove the include line from `admin-views/customer/loyalty/report.blade.php`, the conditional block from
`customer-view.blade.php` and the storefront's `user-loyalty.blade.php`, and the service with its repository method and its controller
argument. No data and no setting is involved.

### Owner-register decision PERM-05 (`d:360`) — a guest of the customer app is asked for a secret of its own

Taken on 2026-12-22 under the owner's delegation of 2026-12-20. It is decision 9 of `docs/address/README.md` and A2-07.

**The option taken.** A guest of the mobile API can hold a SECRET beside its id. The app says it can keep one when it asks for an id
(`GET /api/v1/get-guest-id?keeps_a_secret=1`), is told 32 random bytes once, in an answer marked `no-store`, and sends them back in the header
`X-Guest-Secret`. The server keeps their SHA-256 in `guest_users.secret_hash` (nullable, additive) and compares in constant time.
`gcc.identity.guest_id.proof` (`GCC_GUEST_ID_PROOF`) says whom the shop asks: `not_asked`, **the shipped default**;
`asked_of_guests_who_hold_one`; `asked_of_every_guest`. A value nobody wrote here reads as `not_asked`, and so does every value until the
migration has run. One method asks, `GuestIdentifier::belongsToTheCaller()`, of every id a caller names. The website's visitor is proven by its
session and is never asked; while the setting is on, a guest minted into a session holds a secret nobody is told, so its id opens nothing over
the API.

**The options refused, and why.** Asking everybody at once: the guests of today's builds would lose their carts. A signed id in place of the
number: it is a bigint in every `customer_id` column and an integer in every app build. Telling builds apart by version number: a version is no
promise to keep a secret. Giving a secret later to an id already issued: whoever names the id could then claim it, so a guest who should hold
one is a new guest.

**What changes in behaviour.** As shipped, nothing for a caller but three answers that were wrong: the lines of a guest's order are answered (a
server error before), a push token for a guest who does not exist is a 404 (a server error before), and the parcels of an order answer a
signed-in customer for orders of their own account only. With the second value, a guest who holds a secret is reached only with it, and a guest
without one is served as today. With the third, an id without its secret is nobody. A signed-in customer who names a guest they cannot prove is
served as though they had named nobody. The customer app keeps the secret with the id, sends it from the one place that builds headers, and is
given a new guest once when the shop turns the old one away; that guest's cart is not carried over.

**Since 30 December 2026 it ships on.** Without a word from anybody the reading is `a_number_alone_opens_little`: new guests get an unguessable id, a
guest with a secret is reached only with it, and one without still buys but reads back only the addresses and orders the same phone wrote in the last six
hours (`App\Services\Identity\WhatAGuestReadsBack`). The rule "Guests on an old release of the app may still buy" on the page of operating rules
closes the shop to them once the old releases are out of use. `not_asked` in the environment is no longer read, because the example file carried it.

**How to reverse it.** `GCC_GUEST_ID_PROOF=asked_of_guests_who_hold_one` answers old guests as before, and the secrets already given stay good. The app needs no
change either way. The migration's rollback refuses while a guest holds a secret, because dropping the column would leave that guest to whoever
knows its id.

**The order an operator turns it on in**, one step at a time, each undone by setting its value back:

1. Deploy the server and run the migration. Nothing changes for anybody.
2. Release the build of the customer app that keeps a secret. Only the customer app has guests, so the seller app needs no release for this.
3. `GCC_UNGUESSABLE_GUEST_ID=true`, once nobody relies on a guest id being small: it protects the guests of every build.
4. See that guest number 1 exists: `guest_users` has a row whose `id` is 1. Older builds name that number where they mean nobody in particular,
   with their calls for the catalogue among others. A shop that counted its guests from the start has the row; one that gave out random ids from
   its first day has none and creates it, holding no secret and nothing of a customer. Until the row is there, step 5 changes nothing.
5. `GCC_GUEST_ID_MUST_BE_ISSUED=true`, once no older build still holds an id from a database that was restored.
6. `GCC_GUEST_ID_PROOF=asked_of_guests_who_hold_one`, possible while older builds are in use, because they never hold a secret.
7. `GCC_GUEST_ID_PROOF=asked_of_every_guest`, when the older builds are retired: the guests they still hold lose their cart and addresses.

After step 6 the rule holds for every guest the new build and the website made from then on; after step 7 it holds for all. Row number 1 is kept
from then on: without it the setting of step 5 has no effect again, whatever its value says.

### Owner-register decision d:383, the marketplace half — what becomes of a marketplace order whose buyer ordered after our market had stopped

Taken on 2026-12-22 under the owner's delegation of 2026-12-20. It settles the open remainder of I2-09 and H2-12.

**THE OPTION TAKEN: such an order is HELD FOR A PERSON.** A marketplace goes on selling what it last knew of us, so a stopped market goes on receiving orders. One placed BEFORE the stop is an obligation and is dispatched as it is today: that is I2-09, the owner's own ruling, and it stands as he wrote it. One placed AFTER the stop is imported and its units are reserved like any other, and no shipment is made of it by itself. It stands in the list of what needs a person (`/admin/sales-channels/attention`) with its market, the time of the stop and the time the buyer ordered, until somebody who may dispatch lets it through, saying why, or cancels it at the marketplace. When the market sells again, the orders still held go on by themselves. `App\Services\SalesChannels\Dispatch\OrderPlacedAfterTheStop` is the rule and `DispatchGate` asks it, under the blocker `placed_after_the_market_stopped`.

What is not known HOLDS the order, because letting one through is one action and a parcel does not come back. (1) A stop whose beginning nobody recorded holds every order that has no shipment yet: a market that was never opened, one that stopped because something it needs to sell lapsed, and a pause recorded before the record kept its stops. (2) An order whose channel gave no time is judged by when we first imported it. (3) A channel's clock is believed to within five minutes; Trendyol's to three hours more, because the shift its documents describe has not been confirmed on a real order; noon's to the platform's own offset from UTC more, because its text names no time zone; and an equal instant is after. (4) An order placed during an earlier stop is still held when its market was resumed and stopped again before it went. What settles it the other way is our own clock: an order of which any package had been imported before the stop began was placed before it. One limit is known: a lapse that began and ended without anybody pausing leaves no record, so an order placed inside it is judged as placed while the market sold.

**THE OPTIONS REFUSED.** Dispatching it as if nothing had happened, because the market was stopped, perhaps for the very reason that its company may not sell, and the shipment would complete the sale the stop was there to prevent. Refusing it for good, because the buyer has paid and the marketplace counts the refusal against the shop. And, inside the option taken, judging an order by the `changed_at` of the lifecycle record alone: that moment moves when a pause is put into another mode, and the memory of one stop would let go an order placed during the one before it. So the record remembers its stops (the last twenty; beyond that the two oldest are joined, which holds more and never less).

**WHAT CHANGES IN BEHAVIOUR.** As it ships, nothing. The setting `gcc.sales_channels.dispatch.an_order_placed_after_the_stop` (`GCC_CHANNEL_ORDER_PLACED_AFTER_THE_STOP`) stands on `dispatched_as_today`, every value but `held_for_a_person` is read as that, and the gate then asks the database nothing more about an order. While storefronts are off no market can stop, so a Saudi shop is what it is today in both readings, and so is an account that names no market. On `held_for_a_person`: the order's page, the scheduled run and a person's own dispatch give the same answer, and the gate is asked again inside the transaction that makes the order; an order held at that second question spends none of its automatic attempts, because a hold is a decision about the order and no failure of it, so the scheduled run still carries it afterwards; the scheduled run leaves held orders out of its selection, so that they take nobody's place; and the list of what needs a person has a twelfth source with one action, a release of one order. A release asks for the module permission a dispatch asks for, needs a signed-in person and a reason, writes a row of `channel_attention_reviews` and an audit line filed under the market, and sends nothing by itself. It is of the ORDER, so the other packages of it go with it, and it outlives a later stop. An employee of some markets is shown, and may release, the orders of those markets and of no other.

**HOW IT IS REVERSED.** Name `dispatched_as_today`, or remove the line. Every order still held goes on at the next run of `channels:dispatch`, and what people let through stays recorded. No migration and no column came with it; the lifecycle record keeps its list of stops, which nothing else reads.

**The proof.** `OrderPlacedAfterTheStop` (the rule), `DispatchGate::evaluate()` (the one place that asks it), `ChannelOrderDispatcher` (a hold spends no attempt), `StorefrontLifecycle::stopsOf()` (since when a market is stopped), `OrdersHeldAfterAStop` and `AttentionActions::release()` (the list, the decision and its record). `AnOrderPlacedAfterTheStopWaitsForAPersonTest` drives the real import, the webhook's endpoint, the gate, the dispatcher, the materializer, the scheduled run and the release for Amazon, Trendyol and noon with their clients faked; `AnOrderHeldAfterAStopOnTheScreensTest` the list and the order's page over HTTP; `AHeldMarketplaceOrderWaitsForAnEmployeeOfItsMarketTest` the employee of some markets; `StorefrontLifecycleTest` the record of the stops; `AttentionConcurrencyTest`, on MariaDB, four people releasing one order at once. `ChannelOrderSaleGateTest` and `ChannelDispatchTest` go on holding the shipped reading with their assertions unchanged. Each clause of the rule was broken on purpose and turned a test red.

**Part one carries out what was already decided and is no new decision.** I2-09 says that orders placed before a stop keep being processed, sales-channel obligations included; GCC-12 that a pause preserves prior orders, payments, refunds, support and webhook processing; A1-02 that orders, payments and refunds that already exist are completed even when a market takes no new orders. `ChannelHttp` therefore asks whether the market of an account sells only of a write that changes what is offered for sale. Which of the two a write is, its own entry in `ChannelOperations` says (`ChannelWriteSide`), and there is no default: 19 finish an order that was placed (the shipment confirmation, picking, tracking, an invoice link, a line that cannot be supplied, the four ways to split a package, a shipment made or cancelled, airway bills, the two answers to a return, how orders are announced to us, and the cost booked in Odoo) and 20 change what is offered (prices, quantities, listings, their content, groups and codes). It has no setting, because no market can stop while storefronts are off. Every other gate is asked as before, and what a stop had held back goes with the next run of its own pipeline.

### Owner-register decision §3.7, the report screens: every total above a table, and the payment panel

Taken on 2026-12-22 under the owner's delegation of 2026-12-20.

**Decided already and not reopened.** A labelled total over several currencies is one block per currency and never one converted number, because an order's `currency_rate` is 1 by construction and the platform holds no rate between two markets' money. One switch carries it, shipped off. Its charts stay one series that reads the sum.

**Built now.** The summary documents, the vendor-sale page's earning card and the admin earning page followed the decision. Nine report screens did not, and added riyals to dinars above tables whose rows say their own money: the order report of both panels (three cards and six panel figures each), the order transactions of both panels (six panel figures each), the expense list (four cards in the admin panel, three in the vendor's), the discount card of both product reports, and `total_earning` on the admin's page of what the vendors earned. Two classes carry it. `App\Services\Reports\TotalsInCurrencyBlocks` owns the key and the order of a block, for the screens and for the two document services that each had a copy. `App\Services\Reports\HowTheOrdersWerePaid` works the payment panel out once from the query it is handed, where three controllers each had a copy.

**Refused, and why.** One read per currency: the currencies would need a read of their own, an order it missed would fall outside every block, SQLite and MySQL disagree on whether 'kwd' is 'KWD', and the reads would grow with the currencies. `SellerReportService::orderMoneyByCurrency()` for the seller's screen: it is the seller app's shape, grouped by code alone, with an order that records none read as the platform's own currency. Printing the ring's big figure in full: it keeps its abbreviation (1.5K+), in the money of its block. Joining `SellerReportService::paymentBreakdown()`: a seller API figure could move in its last digit.

**What changes in behaviour.** With the setting off, these totals print what they printed, byte for byte, with the same number of reads. With it on, each figure is printed once per recorded code and rate, at that currency's own decimals, captioned only when there is more than one block, with the orders that record none last; an empty period is one block of zeros. The ring, its labels and the charts keep the sum. The vendor order report takes its card and panel reads a second time. Vendor wallet balances have no currency column and stay as they are.

**How to reverse it.** Set `GCC_HOW_A_TOTAL_OVER_MANY_CURRENCIES_IS_PRINTED=as_today`, or remove the variable. Nothing is written and no column is added, so the next page opened is as before.

**The rows need no decision.** A row or page of one sale, or of one product, prints the money its record names (D1-06, GCC-05). That is a correction and has no switch: the seller's copies of the transaction and expense tables, the refund screens of both panels, a customer's and a vendor's orders, couriers' charges, and the product screens, with the product search a clearance sale is filled from in both panels. That search keeps the shop's rounding and does not cut, so a Saudi product reads the figure it read. A row that records no currency prints exactly what it printed. To reverse this part, revert the change.

**What it costs.** Printing an amount in a market's money puts that market in force and takes it out again. The `currencies` rows this needs are read once for a request by `App\Services\Storefront\CurrenciesReadForAMarket`, so a longer list does not read them more often. A saved currency drops them, each queue job starts without them, and nothing is kept outside a market. Refused: a singleton, which would let a queue worker print at a rate hours old. To reverse it, let the four helpers in `app/Utils/currency.php` read the table directly again; no printed figure depends on it.

**Proof.** `EveryReportScreenTotalsOneCurrencyAtATimeTest`, `EveryOrderOfAPeriodFallsInOneBlockOfItsTotalsTest`, `ARowOfOneSalePrintsTheMoneyItWasSoldInTest`, `AProductIsPricedInItsOwnMoneyOnEveryScreenTest`, three counting tests in `OrderCurrencyOnEverySurfaceTest`, three tests in `StorefrontCurrencyTest`, and the staff case in `StaffReportScreensTest`.

### Owner-register decision §3.7, the tax reports of Modules/TaxModule: each order in its own money, each total once per currency

Taken on 2026-12-22 under the owner's delegation of 2026-12-20.

**The option taken.** A cell of ONE order prints the money that order was sold in, with no setting. A figure over MANY orders follows the setting of §3.7, `gcc.reports.how_a_total_over_many_currencies_is_printed`, which ships on `as_today`; on `a_block_per_currency` it is one figure per currency, and a tax rate multiplies each currency's own taxable base. No new setting, no migration, no new word. The rule is held in one class, `Modules\TaxModule\app\Services\TaxReportMoney`, for four controllers, five screens, four sheets (xlsx and csv) and `GET /api/v3/seller/get-vat-tax-report-list`.

**What was measured first, at `510baca6`.** A Kuwaiti order of 12.619 dinars with 1.646 of tax printed 47.32SR and 6.17SR. The platform's own report added 7.111 dinars to the riyals as if they were one money and printed 164.21SR of income; `AdminTaxReportController::getReportList()` then multiplied that mixed sum by each rate and printed 32.84SR of tax. In the seller app `total_vat_amount` beside an order was not that order's tax.

**What was a defect, corrected with no setting.** (1) Every cell of one order, and every line of its tax, was in the panel's currency and cut to two decimals. (2) The lines of one order's tax could come to less than the tax above them; for an order that names its currency they add up now. (3) The app's `total_vat_amount`: every row is answered its own order's tax, as text, whatever the setting says, with `currency_code` beside it only when the platform honours the recorded currency. (4) SECURITY: the words of a search stand in brackets of their own, so the shop, the status, the order type and the period of a report hold for each of them, on the vendor's screen, the admin's three lists and the exports that share those queries; the sheet of one vendor looks for what the screen it is taken from looks for; and an account that has no shop is shown no sale, on its panel, its sheet and its app. (5) The admin's one-vendor screen printed a tax of zero for an order that filed no tax rows; it prints the order's own tax, as its sheet and the vendor's panel do.

**What was a choice, and stays behind the setting.** The totals. On `as_today` they are the sums of before, and the rate still multiplies the mixed sum. On `a_block_per_currency` nothing in these reports adds two currencies, and no currency is printed that nothing was sold in.

**The options refused, and why.** ONE NUMBER, CONVERTED: §3.7 refuses it, since no rate exists between two markets' money. A CURRENCY COLUMN ON `order_taxes`: the transaction and the order already say it. NULL FOR THE APP'S OLD KEYS where currencies differ: the released app formats `total_amount` with `price!` and would crash, so the old keys carry the platform's own money alone and the other currencies stand in new keys. CONVERTING AN ORDER WITHOUT A RECORD on a platform that converts: no recorded rate says how, so with the setting on it is a figure of its own; on a platform of one currency it and a recorded order of that currency are one figure. KEEPING `total_vat_amount` AS IT WAS FOR ORDERS WITHOUT A RECORD: it was not the tax of the order it stood beside.

**What changes in behaviour.** With the setting off, a report about orders that record no currency is the same page from the same queries (19 of 20 captured answers in each of three worlds). The exceptions are the app's `total_vat_amount`, from one query fewer per row; what a search lists; and the tax of an order without tax rows on the one-vendor screen (0.00SR became 37.49SR in the measured case). An order that records a currency prints in it; a Saudi order that records SAR can move by one halala in a tax line so that the lines add up. With the setting on, a second currency is one more line in the place the one figure had.

**How to reverse it.** The totals: `GCC_HOW_A_TOTAL_OVER_MANY_CURRENCIES_IS_PRINTED=as_today`, or no such variable, which is what ships. The cells of one order, the app's row tax, the search and the one-vendor tax have no switch and are reversed only by reverting the change, and the search must not be. Nothing is written and no stored figure is touched, so a revert needs no repair of data.

**The proof.** `ATaxReportPrintsEachOrderInItsOwnMoneyTest` (11 cases), `ATaxReportTotalsEachCurrencyOnItsOwnTest` (18), `TheSearchOfATaxReportStaysInsideItTest` (6) and `TheVatReportKeepsEachCurrencyApartTest` (15), over the real routes, sheets read back from the files, green on SQLite and on MariaDB 10.11 strict.

**What stays open beside it.** The seller app reads none of the new keys yet. Counter sales are counted in one list and not behind it, card and wallet counter sales and marketplace orders are in no tax report, and refunds are never subtracted.

### Invoice numbers on every copy, one series per company, and the last papers that added currencies (`d:77`, D1-03, D1-06, §3.7)

Taken on 2026-12-22 under the owner's delegation of 2026-12-20. It decides nothing about the FORMAT of an invoice number, about switching a series on, or about the moment a number is given: those are the owner's (`OWNER_DECISION_REGISTER.md`, `d:77`). Today the first rendering of an invoice gives the number, whatever the state of the order.

> **2026-12-24:** the owner chose a series of its own for each company (decision 1), and the moment is the sale, no longer the first rendering. See [the owner's decisions of 2026-12-24](#2026-12-24--owner-decision-the-fifteen-that-close-the-development-final-owner-decisions--development-closure).

**The options taken.** (1) Every copy of an order's invoice prints the selling company's number: the customer's own copy on the website, in the app and in the order e-mail, both panels' invoices, both panels' till receipts, and the answer the seller app prints its receipt from (`invoice_number` and `invoice_issuer`, there only when the order has them). (2) One series belongs to one company: the registering command refuses a series another company holds or has sold under, compared without case or spaces, two commands name the ones already shared, and a migration adds a unique key where the rows allow it. (3) The copy for the order e-mail is made right after the checkout commits. (4) A movement of a wallet is printed in the currency of its row only where the row's figure is known to be in it: a sale, a due payment, a refund, a return, a top-up. The platform's own figures (referral reward, bonus, hand-made credit, points) and the running balance print as before until the market keeps its own balances. (5) The totals of the wallet export and of the refund summary paper follow the setting of §3.7.

**The options refused, and why.** Making the copy for the e-mail inside the checkout's transaction, as before: with numbering on, simultaneous checkouts wait for one another's series and some are refused. Reading `currency_code` of a wallet row as the unit of every figure on it: the row says which market moved, and a figure the platform worked out in its own money would be relabelled and not converted. Renumbering or repairing a series two companies share: a number already on a tax document is not a program's to change.

**What changes in behaviour.** As shipped, nothing about numbers: numbering ships off and Saudi order numbers stay as they are. A till receipt names the selling company when the order records one. A wallet line made in dinars reads in dinars on the customers' export, the operator's wallet screen and the top-up e-mail, where it read in riyals; a row that names no currency prints what it printed. If making the e-mail's copy fails, only the attachment is lost.

**How to reverse it.** Numbers: `gcc.invoice.series.enabled`. The company's lines: the legal-entity switch. The totals: `GCC_HOW_A_TOTAL_OVER_MANY_CURRENCIES_IS_PRINTED=as_today`, or no such variable. The unique key: roll back `2027_03_01_100000`, which loses no row. The money of a wallet line, the moment the e-mail's copy is made, the refusal of a shared series and the pause between two attempts at a number have no switch and are reversed by reverting the change.

**What stays open beside it.** The seller app did not read the two new keys, so its receipt printed the order id; it reads and prints both since 2026-12-24. The rule of (4) for a platform that converts currencies honours only the checkout's own debit, and must be widened when wallet writes stop being converted (`e:396`). A row written before its market kept its own balances carries the old mixed balance and cannot say so, which matters before a market is listed in `writes_for`.

**Proof.** `InvoiceSeriesNumberOnTheScreenTest`, `TheTillsReceiptNamesTheCompanyAndItsNumberTest`, `OneInvoiceSeriesPerCompanyTest`, `InvoiceNumberConcurrencyTest`, `ACustomersSheetPrintsEachMovementInItsOwnMoneyTest`, `AWalletMailIsWrittenInTheMoneyOfItsMovementTest`, `TheRefundPaperTotalsEachCurrencyOnItsOwnTest`.

### A MyFatoorah payment is started, confirmed and refunded through the merchant account of its own company (`d:553`, `m:930`, GCC-21)

Taken on 2026-12-22 under the owner's delegation of 2026-12-20. It carries out what was approved on 2026-11-22 (one gateway account per company, never inherited by another); no account is opened, no host is guessed, and nothing is switched on.

**The options taken.** (1) Every call about a payment is made as the account the payment is stamped with: its key, its market's currency, and the one host `config/myfatoorah.php` lists for that country and environment. An account edited, renamed or disabled later does not move a payment. (2) A notification is believed only about a payment its own signer took. (3) An account that cannot be used refuses: nothing is sent, no other account is asked, and the reason stays on the attempt and in the log. (4) A method that would be refused is not offered. (5) A payment number and an invoice number are one merchant account's own numbering, so the unique key on the number becomes number, account and environment. An order's transaction reference stays unique over the whole platform. (6) What is learned of an account (its methods, its test, whether its invoices can be looked up) is kept with that account. (7) MyFatoorah joins the shipped list of gateways a company may hold an account for.

**The options refused, and why.** The platform's account as a fallback: it is another company's account. A host typed on the panel: the list of hosts is a security gate and stays in the configuration file. A copy of the key on the payment: a secret would live in a second place. One numbering for the whole platform: two merchants may each hold a payment of one number, and the second would never be confirmed. Leaving MyFatoorah off the list once its calls follow the stamp: the list exists to say which gateways do.

**What changes in behaviour.** As shipped, `GCC_PAYMENT_ACCOUNTS` is off, no payment carries a stamp, and every such payment sends byte for byte what it sent (recorded from the base commit and compared), with one correction: a customer whose number is of the Emirates, Kuwait, Qatar, Bahrain or Oman is told to the provider under that country's dialling code and not under 966. A three-decimal payment or refund of a company's account stays refused until the owner's verified list and the two settings for exact amounts are on. Saudi Arabia is the only market with a production host.

**How to reverse it.** `GCC_PAYMENT_ACCOUNTS`, or taking `fatoorah` off `gcc.storefronts.payment_accounts.gateways`; a payment already stamped keeps its account either way. A host is one line of `config/myfatoorah.php`. The dialling code and the rule about signers have no switch and are reversed by reverting the change. The two migrations roll back only while no attempt belongs to a company, no number is held twice, and no account holds a learned fact.

**What stays open beside it.** The production hosts, accounts and keys of the five other companies (Q-33): each host has to be read in the company's own agreement or portal. An account whose key is replaced by the key of ANOTHER merchant while its payments are unsettled has its own rule since 2026-12-23, for this gateway and for Paymob: the record "A company that changes its merchant at a gateway keeps the old account for the payments it took". Nothing was sent to the provider, its sandbox included.

**Proof.** `EveryCallOfAPaymentIsMadeAsTheAccountItIsStampedWithTest`, `TwoMerchantsMayNumberTwoPaymentsAlikeTest`, `ACompanysKeyGoesOnlyToTheHostListedForItsCountryTest`, `ACompanysMoneyIsCountedToItsSmallestCoinTest`, `AStorefrontIsJudgedByTheAccountItsPaymentsGoThroughTest`, `WhatIsLearnedOfOneAccountSaysNothingOfAnotherTest`, `WhatAnInvoiceSaysIsOfTheMarketThatSoldTest`.

### PayTabs, PayPal, Paystack and Flutterwave settle a payment only on their own answer about that payment (`d:614`, D2-11)

Taken on 2026-12-22 under the owner's delegation of 2026-12-20. The rule is the one recorded for Paymob (R-071, D2-11) and is applied as written; no setting is added.

**The option taken.** The server asks the provider over its own connection, or checks the provider's signature and then asks. `ConcludesAGatewayReturn` is the one place that decides: the answer is about this payment, at its amount and in its currency, and one transaction settles one payment. The provider's own refusal fails the payment. Any other outcome settles nothing, fails nothing, runs no hook, and leaves one line in the log that names the payment. An amount is asked for in the payment's own currency or the payment is not started: no currency is put in the place of a missing one, and Flutterwave is not asked for a currency outside its list.

**The option refused, and why.** Asking for the same figure in another currency, as Flutterwave's start did: 49.95 riyals are not 49.95 naira, and what is paid in one currency cannot settle a payment in another. Reading an unknown outcome as a refusal: the customer would pay twice.

**What changes in behaviour.** Amounts of up to two decimals are asked for as before. At PayTabs a customer who closes the page is still settled, by its notification. At PayPal the order is read before its money is taken, and a refusal lets the customer pay again. A payment left open at PayPal, Paystack or Flutterwave is settled when the customer opens the return page again; otherwise a person compares it with the provider's dashboard. Failed attempts are counted only on the provider's refusal, so that figure in the analytics goes down.

**How to reverse it.** Revert the change; there is no migration and no switch.

**Before a shop relies on one of the four.** One payment in the provider's test mode: paid, declined, left open. PayTabs' server must reach the shop over HTTPS. A shop that prices in one currency Flutterwave does not list should switch Flutterwave off, and any unsettled payment already sent there in another currency needs a person. The log lines that need a person are `gateway.confirmation_names_another_payment`, `gateway.confirmation_for_another_amount`, `gateway.confirmation_presented_again`, `gateway.payment_taken_by_a_second_transaction`, and `gateway.outcome_not_known` when it is critical. The list of gateways verified for three decimals stays empty.

**Proof.** `PaytabsSettlesItsOwnPaymentTest`, `PaypalSettlesItsOwnPaymentTest`, `PaystackSettlesItsOwnPaymentTest`, `FlutterwaveSettlesItsOwnPaymentTest`, `AGatewaysAnswerConcludesOnlyItsOwnPaymentTest`, `AGatewayIsNeverToldACurrencyThePaymentDoesNotNameTest`. No provider was called.

### What counts as Paymob's confirmation of a return, and what the customer is told meanwhile (`d:637`, D2-11)

Taken on 2026-12-22 under the owner's delegation of 2026-12-20. It completes R-071 (a return is accepted only after Paymob confirms it), which ships off behind `GCC_PAYMENT_CONFIRM_RETURNS`.

**The options taken.** (1) An answer that carries no reference of ours is not a match. Paymob is asked once more by our own reference, and the payment is concluded only when the same transaction comes back with the same outcome, at the amount and currency of that second answer. (2) A successful transaction whose money went back (refunded, voided, or itself a refund or a void) settles nothing, and neither does one that is authorised and not captured. (3) While the money may have been taken, or may yet be, the customer sees the existing page that says the payment is being checked and is not to be paid again. (4) A payment that is settled is reported as paid, also on the return of an earlier declined attempt, at every gateway `ConcludesAGatewayReturn` serves. (5) The checking page names its own payment, so another payment started in the same browser is not confused with it.

**The options refused, and why.** Reading a missing reference as a match: an equal amount and currency do not say whose payment it is. Reading it as another payment's: that would refuse every payment where the provider leaves the field out. Trusting `success` alone: the shop would write a paid order for money it does not hold. Showing the failed page for an open transaction: the customer would pay twice.

**What changes in behaviour.** With the switch as shipped, only this: a return in a browser whose session holds no payment goes to the payment-failed page, where it ended in an error page. The rest acts once the switch, or `GCC_PAYMENT_RECOVERY_SWEEP`, is on.

**How to reverse it.** `GCC_PAYMENT_CONFIRM_RETURNS=false`. Point (4) and the error page have no switch and are reversed by reverting the change.

**For whoever turns the switch on.** Turn on `GCC_PAYMENT_RECOVERY_SWEEP` with it: without the sweep, a payment left to be checked is finished only if the customer opens the page again. An account that authorises first and captures later must be checked against the real provider before the switch is turned on. No call to a real Paymob was made.

**Proof.** `APaymobReturnSettlesOnlyWhatPaymobConfirmsTest`; beside it `APaymobPaymentKeepsItsAccountTest` (`d:553`, Paymob's half) and `TwoCompaniesAreNeverOneCheckoutTest` (`d:55`), which prove rules already recorded.

### Financial decision 12 — how a figure the platform stores reaches a customer's wallet (`e:396`, `e:397`; E-16, findings RF-08 and RF-10)

Taken on 2026-12-22 under the owner's delegation of 2026-12-20.

**The option taken: `order_edits_as_stored` — and this one is IN FORCE, like decisions 4 and 11 and for the same measured reason.** The wallet is kept in the platform's own money, and so is every figure the platform stores: an order's amount, what an order edit owes or gives back, a refund request, the referral reward, and points while a rate of them buys a dollar. The one wallet writer divides what it is handed by the default currency's rate. Under this reading the two movements of an order edit -- the amount given back, from either panel, and the due a customer pays from the wallet -- go in as they are stored, undivided. `config/gcc.php` defaults `gcc.wallet.how_a_stored_figure_reaches_the_wallet` to it and `.env.example` ships `GCC_HOW_A_STORED_FIGURE_REACHES_THE_WALLET=order_edits_as_stored`. One class answers for every path, `App\Services\Customer\HowAStoredFigureReachesTheWallet`; no call site asks which reading is in force, and a census fails if one starts to.

**Why it is in force where rulings 1, 2, 3, 5, 9 and 10 are not** — the same test as decisions 4 and 11: under `single_currency` the rate is 1, so the figure as stored and the figure divided are the same double. That is measured, not asserted. `HowAStoredFigureReachesTheWalletTest::test_in_a_store_of_one_currency_what_ships_moves_exactly_what_was_moved_before_it` compares the two readings over 200 amounts, five paths and six settings of the displayed decimals, 6,000 pairs, and requires the same posting out of each. No Saudi wallet moves.

**The options refused, and why.** `as_each_path_does_today` is refused because it is not a rule: the two order-edit movements were divided by the rate and never multiplied by it. With the riyal at 3.75, an edit that gave back 40 credited the customer 10.67 while the seller's earning (on the admin's screen, the platform's pending amount) fell by 40, and a due of 60 took 16 out of the wallet while the platform booked 60. With the dinar at 0.307 the same division makes the figure larger: a return of 40 credited 130.29, and a due of 60 that a wallet of 100 holds was refused. `every_path_as_stored` is built and tested and is refused only as the DEFAULT, because it moves a Saudi figure. The refund desk and the referral reward multiply by the rate through `usdToDefaultCurrency()`, which floors at the decimals the shop SHOWS, before the writer divides; a store of one currency takes that floor too. So there a refund of 33.3355 credits 33.33 today and would credit 33.3355, and a shop that shows no decimals credits 100 for a refund of 100.50 and would credit 100.50. The books are lowered by the whole amount either way, so the difference is the customer's; it is always in their favour and always less than one unit of the last decimal shown. On a store of several currencies that pair has a second fault, which is no rounding and which this option would end as well: only the division reads a rate the operator has moved since the administrator's session first read it, so once 3.75 has become 4.00 a refund of 40 made from such a session credits 37.50 (`TheRefundDeskCreditsTheStoredAmountTest::test_a_rate_moved_since_the_session_read_it_reaches_one_half_of_the_pair`).

**What changes in behaviour.** On every market as configured: nothing, by the measurement above. On a `multi_currency` store whose default currency is not the dollar, an order edit's return credits what the books give up (40, not 10.67), its due debits what they take (60, not 16), and a due the wallet holds is paid in a dinar store that refused it. What a customer sees is a wallet that moves by the amount the order says.

Four things changed under EVERY reading, with no setting, because none of them is a choice:
- a wallet top-up hands the writer what the payment is worth in the stored unit, where it multiplied by the rate for the writer to divide it again. The credit and the bonus band are the ones the pair gave, over 403 amounts in riyals and in one currency (`ATopUpCreditsWhatWasPaidTest::test_the_credit_and_the_bonus_are_the_ones_the_pair_of_conversions_gave`), except in the one case where the pair came apart: the operator moves the rate while the customer is paying. 100 riyals paid across a move from 3.75 to 4.00 are credited 25.00, where the session's old rate made them 23.44;
- the website's loyalty quote under either NAMED rule of `gcc.loyalty.point_value` is what the conversion then pays. On a `multi_currency` store it was multiplied by the rate once too often: 333 points at a hundred were quoted at 46.83 riyals and paid 12.49. Neither named rule ships, and the default rule's quote has not moved;
- the line the loyalty page prints beside the conversion box, `{rate} point = {money}`, is that same figure under either named rule. Under `one_unit_in_force_per_rate` it said 100 points were 3.75 riyals where 1.00 was paid, and on a store of one currency 1.00 where 0.27 was paid. Under the default rule it prints what it has always printed, so no figure a customer reads today moves (`TheLoyaltyQuoteComesFromOnePlaceTest::test_the_legend_the_page_prints_is_what_the_conversion_pays_under_a_named_rule`, over the real page);
- the admin's order-return screen closes its transaction when it answers that the wallet is switched off (RF-08).

**What this setting does not override.** `gcc.referral.what_a_referral_reward_pays=as_each_writer_does_today` still pays what decision 11 says it pays, site by site. A refund that gives back the original payment (`RefundPayout`, both of its switches on) is money really paid and is divided once, as before. `gcc.wallet.credits_in_the_markets_minor_unit` rounds every credit under every reading. And `gcc.loyalty.point_value` decides whether points name a stored figure at all: only `one_dollar_per_rate`, the option decision 1 took and did not execute, does.

**The fallback did not move with the default, deliberately.** An unrecognised value reads as `as_each_path_does_today`: a typo must not carry a decision.

**What is NOT done, and is named rather than left to be rediscovered.** Nothing restates a row already written. A platform that has run `multi_currency` holds `return_order_amount_by_admin` credits and `due_payment_for_order` debits at the stored amount divided by the rate of that day; `order_edit_histories.order_return_amount` and `order_due_amount` hold what each should have been, so the difference can be computed per row. That is a money movement over production rows: recorded, not done. The two refunds of a cancelled order are decision 3's and still multiply and divide. The tills are D18's. And while no point rule is named, the loyalty page's line and quote still promise more than the website's conversion pays: that is decision 1's question, unchanged.

**The criteria.** `e:396`, "The four wallet writers apply one conversion, with no double conversion": as it ships, the order edits and the top-up convert nothing and the refund desk and the referral reward still multiply and divide, so the whole sentence is true, and tested, only under `every_path_as_stored`, and only once the two cancellation refunds follow. `e:397`, "Points-to-wallet, refund and referral credits are computed with the same helper": true, and tested through the three real doors, under `every_path_as_stored` with `one_dollar_per_rate` (`PointsARefundAndAReferralAreOneFigureTest`), and not true as it ships.

**The executable step, written and NOT executed.** `GCC_HOW_A_STORED_FIGURE_REACHES_THE_WALLET=every_path_as_stored`. On a Saudi store every refund, and every referral reward, finer than the decimals shown is then credited whole. For the points to come through the same helper, `GCC_LOYALTY_POINT_VALUE=one_dollar_per_rate` as well, which is decision 1's own step and changes what the website pays for a point.

**How to reverse it.** `GCC_HOW_A_STORED_FIGURE_REACHES_THE_WALLET=as_each_path_does_today`. The order edits then move what they moved before, to the digit, and `HowAStoredFigureReachesTheWalletTest::test_as_it_ships_the_two_movements_of_an_order_edit_are_what_goes_in_as_stored` says so in its failure message rather than letting the reversal pass silently.

### What says that a change needs a review, the order in which main is protected, and the hotfix tip's whole suite (`m:287`, `m:310`, `m:313`, `m:376`)

Taken on 2026-12-22 by the sessions, under the owner's delegation of 2026-12-20. Nothing here changes what the shop does. No reviewer was named, no outcome was written, no repository setting was changed, and no merge or deploy was made.

1. **The hotfix release ends at `fafa1a2e`.** Refused: the line that goes on to `0d3ab24d`; its nine commits are in no stage, package or rehearsal, and two of them are owner questions. Reverse: add a stage 6 and change the tip in the plan and in the workflow, in one commit.

2. **The tip's whole suite runs on MySQL 8.0 and MariaDB 11.4.2 when a person asks for it** (job `hotfix-tip-whole-suite`, input `run_hotfix_suite`). An extension empties the throwaway database before each test and ends the run unless the driver, the database name and the server version are the declared ones. Refused: a run on every pull request, because the input is a frozen commit. The criterion stays CODED until both engines are green. Reverse: remove the job, its input, its line in `every-gate-passed` and its line in DocumentationOnlyChangeTest.

3. **A change that needs a review says so.** `scripts/ci/review-gates-touched.php` names the reviews by path. It reports until the "Named reviewer" column names a person, and refuses from then on until that person has approved that head. The paths are held against the code of the pull requests each pack is about (`tests/Fixtures/files-of-the-review-packs.json`): a file of a pack is read by its review or has a written reason. Refused: refusing from today, when nobody is named; and reading the shared lists every change adds a line to, which would name every review on every change. Reverse: remove the job and its line in `every-gate-passed`.

4. **Every step of `main` has a row, and so has every pull request that went in inside one.** Both tables are generated. The reviews of a step are those of the paths `main` changed, of everything the head had changed since it left `main`'s own line, and of the packs that name the head. A head stacked on another is therefore counted with the work it stood on. Refused: counting only what was new to `main`, which shows work as read by nobody's review when an integration branch carried it in first. A squashed pull request is shown with the head GitHub recorded at the merge, or as "not known here"; refused: the commit on `main`, which no reviewer could have read. A branch is red for a step it holds without a row. On `main` itself the steps nobody could have written yet are named and not refused, and a wrong row is refused there too. "Merged with the gate open" is not turned into an approval by the owner's leave to merge. Reverse: remove the tool, its CI step and the text between the two marks.

5. **Decision 40 is applied in three steps, and applying it stays the owner's act**: pull request 233 is merged; then pull request, no force push, no deletion, up to date, and the checks; then an approving code-owner review once a second person has write access and is named. Step 2 ends direct pushes onto `main`. After each merge an open branch takes `main` in and writes the new row before its check is green. Refused: the whole body in one go, a bypass, naming a second person. Reverse: step 2's body with step 3's three values taken out, or switch the ruleset off in Settings.

6. **What is in force is read by `docs/gcc/tools/compare_branch_protection.php`**, by a person. Refused: a CI job. Reverse: remove the tool.

Plain defects corrected with it: BRANCH_PROTECTION.md said that its three names come from main's workflow and that the customer app has no workflow; the release plan said that the hotfix line was never to be merged and counted four paths as the suite; the register still called its pull requests drafts and said it named every merge.

### What the records may say about merges, approvals, P0 ids and deferred risks (`m:450`, `m:452`, `m:1172`, `m:1387`, `m:1389`, `m:780`)

Taken on 2026-12-22 by the sessions, under the owner's delegation. Nothing in this section is an approval by the owner, and nothing in it changes the shop: documents, two tools, tests and one more step in one CI job.

**1. Which risks are closed, and who decided the rest (`m:450`, `m:452`).** *Taken:* SEC-E11-17 is recorded CLOSED-WITH-TEST in the P0 closure map, naming PR 219 and PR 228 and the tests that hold it, and DR-6 leaves `DEFERRED_RISKS.md`; its number is not used again. Its condition stays written, in the register and in `GO_NO_GO_TODAY.md`: the staff country scopes ship off (`GCC_STAFF_COUNTRY_SCOPES`), and before a second country opens a person assigns each employee's countries and switches the scopes on. The register stands in three tables, by who decided: the owner himself (DR-1 and DR-2 deferred, DR-4 approved and waiting for an administrator), his delegation (DR-7), nobody (DR-3, DR-5, DR-8). *Refused:* keeping DR-6 deferred, because it was measured on the rule set of the audit log and not on the one of the integration centre, whose rules had been on `main` since those two pull requests; letting it leave without its condition; a status word "closed" inside a register of open risks; and calling the delegated deferral the owner's own acceptance, because he accepted none. *What changes:* over the 27 P0 ids the tally is 10 closed with a test, 1 open (SEC-E20-04, its wallet half only) and 16 not recoverable, and the register, the executive assessment and the go/no-go answer, which quote it, are held to the map by a test. *To reverse:* put the two rows and the entry of the test's list back as they were at `f92229ef`.

**2. Which merge order is the tested one (`m:1172`).** *Taken:* the table "Merges in order" of `audits/2026-11-18-all-in-one-integration/README.md`, tested by run 293 on `8598331b`. `MERGE_ORDER.md` section 3 stays as it was written and is marked a plan no run tested, superseded. *Refused:* rewriting the plan into the order that was tested, which would make the record say something nobody did at the time; and "that branch was never merged" without more, because on 2026-11-23 `a2a5293f` joined it to `main`, when `main` already held its work, without changing a file. *What changes:* a test in the CI job that has the whole history compares the tested tree with the table, merge by merge. *To reverse:* remove the test and its step in `ci.yml` (with the five minutes the ceiling of that job was raised by), and the notes.

**3. What counts as an approval written before a merge (`m:1387`).** *Taken:* the order is measured between the commit that first wrote the words and the merge. An approval in a document counts when its commit is older; words that stand only in a commit message are "words only"; a later confirmation is recorded and proves no order; a merge with nothing written before it is a COUNTER-EXAMPLE and is called one, this programme's own rounds included. An approval that names one branch allows no merge of another branch, neither as an approval nor as words: the standing instruction of 2026-11-24 is for `gcc/development` alone, so rounds 15 to 20 and seven later merges of the two apps, which came from branches of their own, are counter-examples beside round 23. A listed text that approves nothing, a report or an open question, carries no merge and covers no sentence about an answer of the owner. The charter and the D-01B authorization are placed by what their own text names, a kind of work and an output directory. *Refused:* reading the date a line carries as proof; softening those rounds to "words only" because an instruction for another branch existed, because overstating an approval is the more harmful mistake; and naming a branch for the charter now, because evidence made after the fact to fit is none. D4 of 2026-12-19, that the charter covers this branch and the ones that succeed it, says how far the charter reaches; it is no evidence of an order, and the tool does not use it as one. *What changes:* a new dated heading in `DECISIONS.md`, `OWNER_DECISION_REGISTER.md` or `STATUS.md` needs an entry in `docs/gcc/tools/data/approvals-and-merges.json`: the commits it allowed, the reason they cannot be placed, or that it approves nothing. CI is red without one. *To reverse:* restore the tool and its test from `f92229ef`, and remove the data file, the page and the paragraph "ORDER" of `COLLABORATION.md`.

**4. The discovery-only paragraph of the three CLAUDE.md files (`m:1389`).** *Taken:* the marking as history is written and tested as one proposal patch per repository and is not applied. *Refused:* putting it into the change itself, because those files instruct the sessions, and a session does not edit its own instructions on another session's word. *What changes:* nothing until a person applies the patches; then the line itself says it is history and what still needs the owner's approval. *To reverse:* do not apply them.

**5. The mark of `m:780`.** *Taken:* it stays CODED. Its hold on the messaging log is over (`e64ca68d`, in `main` since `7df7b0f0`). Two of its words were covered by no test: one queued e-mail, the one of a wallet top-up a gateway confirms, did not use its storefront's sender, language and currency, and no test asked with storefronts on which topic a browser joins. The work on marketing consent corrects both and brings their tests. *Refused:* flipping it on run 50953227333, whose jobs are green, because no test of that run drives either of them. *What changes:* the words of the row. *To reverse:* nothing to undo.

**Plain defects, corrected without a decision:** seven documents that still gave the deferred risks as the first five, the review pack R4 among them; two that called the superseded waves the merge order; the line of the account handoff that called two documentation branches never merged, when both had reached `main` the same evening; `build_branch_merge_order.php`, which had no `--check` and wrote its page again when it was asked for one; a docblock that said an ordinary CI checkout holds the whole history; and, found by the review of this change, an approvals tool that counted a quoted message as an approval written before, took a day with only an open question for a day with an approval, and filed two merges as a tested stage without saying that no CI run shows it.

### One account per number, and which customers a shop may be shown (`a:576`, `a:780`; D5, A2-06, A2-10)

Taken on 2026-12-22 under the owner's delegation of 2026-12-20. It carries out D5 above and the seller half of A2-10. Both ship off, nothing was run on live data, and no account is merged by anything here.

**The options taken.** (1) `users.canonical_phone`, additive and indexed, holds each customer's number in one spelling. The model writes it on every save, and `gcc:identity:backfill-canonical-phone` fills it for older rows (it only reports unless `--write` is given, and names groups that share a number by id alone). With `GCC_CANONICAL_PHONE` on, every write that gives a customer a number first asks who holds it, and a second account is refused. The refusal says only that the number is registered; platform staff are shown the account inside the countries they hold. A one-time code proves a number, so it opens the holder's account. An order that is already paid is filed with the holder, signs nobody in and changes nothing about the holder. (2) With `GCC_SELLER_CUSTOMERS_SERVED_ONLY` on, a shop is shown a customer who has an order of their own there or whose account it opened (`users.added_by_seller_id`), on every vendor and seller surface. A till finds one person more, by the whole of their number and under a masked name until the first sale. A chat goes on with whoever wrote to the shop. A guest's order names no registered customer to a shop. (3) An account opened by staff or by a shop starts with a random password nobody knows, and a read-only command counts the accounts that open with one given password.

**The options refused, and why.** Finding a number by its last digits: two people can share them. A unique key now: the duplicates that exist have to be merged by a person first. Leaving every shop to read every customer, or letting it search by a part of a number: either gives one shop the customers of the shops beside it. Serving without adding: a shop would lose the customer it had just opened an account for. Changing whose order a guest's order is for the whole platform: the platform's own screens would change with it.

**What changes in behaviour.** With both switches off, nothing but the two columns being kept. The rest are plain defects, corrected without a setting: a guest's order carries no registered customer's name on the document of one order's transaction, on two Seller Center pages and in the vendor's order page; an empty e-mail no longer stands for a customer who has none; a guest's id is not looked up among customers when a paid order is filed; the coupon picker's search narrows and does not widen; the review search answers the shop's own reviews; and a number sent with an unknown token is refused rather than failing.

**How to reverse it.** Turn either switch off. The columns stay: the rollback of each migration refuses while a row holds a value. The starting password is not meant to be reversed.

**What an operator does, in this order.** Run migrations `2027_02_21_113700` and `2027_02_21_113800`; run the backfill dry, then with `--write`; merge the groups it reports; turn on the number switch; then the seller's. Accounts opened at a till before this keep the password they were opened with until somebody resets it.

**What stays open beside it.** The unique key. The starting password of an account opened by a provider's sign-in. The seller app has no screen for finding a person by the whole number.

**Proof.** `ASecondAccountForOneNumberIsRefusedOnEveryPathTest`, the census in `CanonicalCustomerPhoneTest`, `AGuestsOrderNamesNoRegisteredCustomerToASellerTest`, and the migrations on MariaDB.

### Owner-register decision m:427 — which list is the feature list, when every feature has to carry a reuse class

**The option taken: the feature list is the reuse matrix of Discovery-01 report 04 with the 407 annex rows it condenses.** It is the list decision 37 accepted for the sister criterion `m:946`, so the two criteria are read against one list.

**The options refused.** (1) Taking the 286 coverage gaps of the Discovery-02 follow-up into the list. A gap is a question the discovery could not answer and not a feature; a class for it would say that somebody had designed something. The gaps stay open questions with an owner, and none of them was given a class to make a number come out. (2) Giving every row a class whatever the evidence. 382 of the 407 annex rows carry one of the six in their own mark, one names a dependency in another form and 24 carried none. Each of those 25 was read, and a class is written only where a line a reader can open bears it out. (3) The reading that all fourteen leak mechanisms are one class: each took the class of the line that classes it, and one of them is undecided.

**What changes in behaviour.** Nothing in the platform. `docs/gcc/REUSE_CLASSIFICATION_REGISTER.md` is generated by `docs/gcc/tools/build_reuse_classification.php` and prints every annex row and every row of the matrix with its class and where the class was recorded: 407 annex rows are 179 Reuse As-Is, 100 Extend Existing, 80 Refactor Carefully, 46 New Capability Required and 2 Unknown / Requires Verification. A row with no class is named and turns the tool red; an entry whose cited line does not say its class is refused. Three rows are printed as undecided with who settles them: `E02:388`, and `E11:398` with its matrix row `04:156` (the owner, Q-24 and D-19).

**What stays with a person.** Whether a class is the right one, and whether it truly came before the design, is a reviewer's question, as row `m:949` says. The order itself is on record: report 04 was committed on 2026-11-12 (`fb61484e`) and the first feature commit on 2026-11-13 (`adf923ce`), and every pull request now declares its class.

**A plain defect, corrected.** The key said "316 table rows over seventeen subsystem tables". The matrix has 252 components; the whole report has 296 table rows.

**How it is reversed.** Delete the register, its tool, `docs/gcc/tools/data/reuse-classes-of-the-annex-rows.json` and `EveryRowOfTheFeatureListCarriesOneReuseClassTest`, and restore the last section of `REUSE_CLASSIFICATION.md`.

**The proof.** `EveryRowOfTheFeatureListCarriesOneReuseClassTest` reads report 04's matrix and the annexes with a reader of its own and compares them with the register, row by row. A row missing from the register, a class that is not one of the six, a class other than the row's own mark, a tool that lets a row with no class through, a count one too high and a key that stops naming `m:946` as read against the same list each turned it red.

### Owner-register decision m:1193 — which test axes the nine classes of the threat model name (item D1)

**The option taken: report 09 keeps its thirteen axes, and the one axis that was missing is defined in the living document.** `docs/gcc/THREAT_MODEL.md` now holds `A15. Leaked integration keys` with the parts its siblings have in report 09 (gap today, goal, scenarios, data needed, kind of test, acceptance criterion) and says, scenario by scenario, which test asks it today. Mixed webhooks are asked under A11 with A2, which report 09 does define.

**The options refused.** (1) Adding the axis to report 09: it is a dated report, report 10 says in words that 09 is not edited to add to it, and the sister row `m:1236` is MET on exactly thirteen. (2) Counting a test package as an axis: B14 to B17 and A14 are packages of tests, so the threat model says by file which of them exist and none of them stands for an axis. (3) Leaving a class without an axis as long as the document says so, which the guard allowed.

**What changes in behaviour.** Nothing in the platform. `ThreatModelTest` requires each of the nine classes to name an axis that is defined under a heading, in report 09 or in the threat model, and requires an axis defined there to have its siblings' parts. B14 had no test and is written: `SaudiCatalogueGoldenAnswersTest` holds the answers of the Saudi store's categories, category pages, filter, newest list, product page, search and suggestions, over the real routes, to files in `tests/Fixtures/SaudiGolden`.

**What stays open, in the document's own words.** One scenario of A15 is asked by nobody yet (the rotation of a key), which waits on DR-1. No key has been rotated and none was read.

**A plain defect, corrected.** The threat model said that neither app scans for secrets. Both apps' `main` branches have run the scan since 2026-12-18 at the latest. `GO_NO_GO_TODAY.md`, `G0_AND_STAGING_READINESS_PACK.md` and `SECRET-SCAN-ACTION-ON-DETECTION.md` repeated that closed gap, and `ARCHITECTURE_AS_BUILT.md` repeated another one (the shared cache store, which a test now exercises); the verdict C2 stays PARTLY MET, for what is really left: the backend's history has not been swept, the histories of the two apps were scanned once on 2026-11-25 with nine findings still standing, and no key has been rotated. `ActionOnSecretDetectionIsWrittenDownTest` holds the verdict documents to that sentence.

**How it is reversed.** Remove the section "The axes this document defines" and restore the axis lines of classes 4 and 9 and the two methods of `ThreatModelTest`. The golden answers stand on their own.

**The proof.** `ThreatModelTest` turned red for a class that says it has no axis, a class that names an axis nobody defined, the heading of A15 taken out, A15 without its acceptance criterion or its gap, a scenario nobody answers for, a scenario that cites a test not in the tree, and a package that names a file not in the tree. `SaudiCatalogueGoldenAnswersTest` runs on SQLite and on MariaDB, and nine changes to what the catalogue answers each turned it red.

### Owner-register decision m:1259 — what one register of open questions has to show

**The option taken: the register reads the records that answer a question, and says of each question what is answered, by which line, and what is left.** The criterion asks for one register that shows today's open questions with status and answer, and which entries the drafts close. That is a property of the register, so nobody owes an answer for the criterion itself.

**The options refused.** (1) Calling a question answered because a record names its id: a match only demands an entry in the map, and a person judges the words. (2) A typed verdict for each P0 entry: it goes stale when a criterion moves, so each entry names the criteria, commits and pull requests that close it and the state is worked out from the marks the tracker carries today. (3) Calling a part-answer whole: a part says what it leaves open, and a whole one leaves nothing.

**What changes in behaviour.** Nothing in the platform. Of the 60 questions 20 are open, 36 are answered in part, 3 are answered (Q-04, D-01, D-06) and one is deferred by the owner (D-05); before, 57 of 60 read OPEN. Of the 29 P0 entries 1 is closed (R-026), 25 are closed in part and 3 are open (R-001, R-002, R-022); before, all 29 printed "P0" as their text and "none names it". Every approved decision of `DECISIONS.md`, the first as much as the latest, is either mapped to a question or declared to answer none, with a reason. An entry does not read closed while its own row names a security id the public triage still carries as open, which is why R-009 is in part (SEC-E04-10, and `e:396`). An answer carries the limit its record sets on itself: a rule that ships switched off is said to be, with turning it on left open (Q-05, Q-08, Q-38, D-10), and a permission to read an isolated copy that somebody already prepared is not printed as one to take it (D-07).

**A plain defect, corrected.** Q-05 was recorded as answered by nothing while three lines of `DECISIONS.md` take it.

**How it is reversed.** Restore the tool and the map from the commit before this one and delete `docs/gcc/tools/data/what-closed-each-p0-entry.json`.

**The proof.** `OpenQuestionsRegisterIsCurrentTest` reads the source lists and the tracker a second time, on its own, and `EveryRecordedDecisionIsMappedToTheQuestionsItAnswersTest` reads `DECISIONS.md` from its first line. Changes to the register, the tool, the two data files and the decisions each turned one of them red: among them a P0 row that prints its grade as its text, one that names neither a closer nor what is open, a question its source calls settled printed open, an approved decision outside the delegation that the map leaves out, a P0 entry closed over a security id that is open, and an answer that does not say its rule is switched off.

### Owner-register decision m:1303 — the two verifier passes a container restart lost (item D3, its first half changed)

**The option taken: nothing is struck off, and both passes are run to the end.** Item D3 of `OWNER_DECISIONS_AR.md` said that both would be struck off and one new pass made over today's heads. The second half stands. The first is changed, because its reason was not so: GitHub still answers for every head of the batch of 17 November, the ones that have moved included.

- **The CI re-read is finished.** `docs/gcc/CI_OF_THE_BATCH_OF_2026-11-17.md` reads the 26 heads the handoff names (22 of the backend, four of the apps) as they were named. GitHub says today what the handoff said on all 26. On 20 only the deployment jobs are red, two are green, two were not green for another job and two never ran; the last four are followed to where their commits went, and all four are in `main`.
- **The completeness pass is one bounded pass**: every row that was not MET at one named commit, read by people who did not write it, one verdict and one outcome per row, with what was not read said in words. Its answers arrive as `docs/gcc/tools/data/completeness-pass.json`. `TheTwoLostVerifierPassesAreFinishedTest` takes the rows from the tracker at that commit and never from a typed list. The file is in the tree since 2026-12-22, with one answer for each of the 160 rows that were not MET at `e24afea4`; the readers were automated, two for each row, and no person has read their answers yet. Without the file, the test asks that the register say the pass is awaited and that the criterion be not MET.

**The options refused.** (1) Striking the passes off. (2) Reading only today's heads and calling it the lost pass. (3) Counting a job that fails by design with the others: the two deployment jobs are told apart, with what each reports, and they are the two the merge gate leaves out. (4) A typed outcome for each red head: a head is followed by questions GitHub answers, a written fate is used only where it answers none, and a head nobody has followed turns the tool red by name.

**What changes in behaviour.** Nothing in the platform. The tables of the two apps print their own pull-request titles, and each table says what became of every head whose job failed, was cancelled, never finished or never ran. The map of tests to CI jobs credits a class only with a job that ran all of it: a command a job writes over several lines is read whole, a job whose command names no path that can be read credits nothing and is named, and a job split in several passes today only when every part of it does.

**Plain defects, corrected.** Both app tables printed the backend's titles. The map credited a class with jobs that had skipped cases of it: 195 of 5,794 credits, over 74 classes, on the run it was made from.

**How it is reversed.** Restore the two tools, the three tables and `tests-to-ci-jobs.json` from the commit before this one; delete the record of the batch, its two data files and the three guards; put the question back in `OWNER_DECISION_REGISTER.md` and in `build_owner_decision_coverage.php`.

**The proof.** `TheCiOfEachHeadIsReadFromItsOwnRepositoryTest` runs the tool against answers the test wrote and then holds the four committed tables to the same rules; `ATestIsNotCreditedWithAJobThatSkippedItTest` does the same for the map; `TheTwoLostVerifierPassesAreFinishedTest` holds the record of the batch to the heads the handoff itself names and says what a finished completeness pass is, proved on passes that are not finished. The last one runs in the CI job that has the whole history.

### A marketing message speaks for one shop: whose consent it needs, how it is stopped, the newsletter and the push topics (`a:734`, `i:113`, `i:181`, `i:184`, `m:780`)

Taken on 2026-12-22 under the owner's delegation of 2026-12-20. What concerns consent is read only while `GCC_MARKETING_CONSENT` is on, and what concerns several shops only while `GCC_STOREFRONTS_ENABLED` is on. Both ship off. Nobody qualified has reviewed this as compliance with any law, and it claims none.

**The options taken.** (1) The market of a marketing message is the market of the SHOP that speaks: whose products are in the cart, through which the person registered, or whose page they are on. Subject, name, money, shop link and unsubscribe link name that one shop. (2) A consent recorded before this keeps its meaning and no row is rewritten: one that names no shop speaks for the home shop and for the market it was filed under. An older unsubscribe link cannot say which shop wrote, so it stops the channel at every shop. (3) One box answers for every marketing message of its channel; a box shown and left empty is written down as a no, and a box not shown writes nothing. A yes in an account whose address is verified takes back the no that address gave as a guest. (4) No channel without a way out: a WhatsApp template with no place for the link is refused, and a referral push goes out only while the account page shows the box that stops it. (5) `newsletter:send` ships off, works for one shop, counts first, sends only with `--send`, and writes to one person once per issue. (6) A cart with products of two shops is one message about the first shop the person agreed to hear from. (7) A Saudi broadcast may also go to the old topic, for the time of a transition, behind `GCC_NOTIFICATION_DEFAULT_MARKET_ALSO_ON_THE_PLATFORM_TOPIC`, which ships off; a phone on two topics is rung once; a browser is on its own market's topic alone.

**The options refused, and why.** The market of the customer's newest address: a person with addresses in two countries was judged by the wrong shop. Reading an old consent by its market column alone: it would lose the answer of a customer whose address was abroad. One message per shop for a cart of two: the record that keeps anybody from being written to twice holds one row per cart. Writing to an address a visitor typed and nobody confirmed, in a market that asks first: that needs a confirmation e-mail, which is a product decision of its own. Leaving old builds of the app without their own shop's broadcasts from the day storefronts are switched on.

**What changes in behaviour.** With both switches off, every message and topic is what it was. Plain defects, corrected without a setting: what a confirmed payment writes and sends happens in the storefront the payment was started in; a broadcast that names no market also reaches the own topic of every market that may sell; a broadcast marked for Saudi Arabia reaches Saudi phones when it is sent again after storefronts were switched off.

**How to reverse it.** Turn the switches off; `GCC_MARKETING_CONSENT_FORM_CHANNELS=email` brings back one box. The rows written stay, because the record is append-only, and the newsletter's table refuses to be dropped while it holds rows.

**What an operator does.** Run migration `2027_02_21_164500`. Turn the transition setting on together with storefronts, and off again when the oldest supported build of the customer app holds its market's topic. Before consent is turned on, the WhatsApp template at the provider needs a variable for the link, and the words need a lawyer and a native Arabic reader.

**What stays open.** The customer app does not send the answers of its own boxes yet. No screen leads to the WhatsApp templates today. The seller half of an admin broadcast goes to every approved seller.

**Proof.** `AMarketingMessageNeedsTheConsentOfItsOwnShopTest`, `WithdrawingConsentStopsTheNextSendTest`, `TheNewsletterSenderTest`, `AWhatsAppMarketingMessageCarriesAWayOutTest`, `TheTopicsInstalledAppsHoldKeepReceivingMessagesTest`, `ABrowserIsOnTheTopicOfItsOwnMarketAloneTest`, `AConfirmedPaymentIsFinishedInItsOwnStorefrontTest`, on SQLite and MariaDB. No push left the machine they ran on.

### Paying later: the platform's half is complete and ships closed (`d:466`, `d:467`, `d:468`)

Taken on 2026-12-22 under the owner's delegation of 2026-12-20. Everything on our side of `App\Services\Payments\Bnpl\BnplProvider` is built. It ships switched off (`GCC_BNPL_MODE=off`), and then nothing of it can be reached, is written, is scheduled or is shown. **No adapter for any real provider exists.**

**The options taken.** (1) A method is offered only when six questions are all answered yes: the mode, the market's confirmed cell in the capability register, the recorded amount range in the order's currency, the storefront's own active payment account, a bound adapter and, for a currency of three decimals, the verified gateway list. They are asked again when the payment starts. (2) The payment starts from the stored row. The basket, the person and the address are shown to the provider and are never stored or logged. (3) The return page, the notification and a sweep every ten minutes all ask the provider, and none of them believes what it was handed. The amount and the currency must be the stored payment's. (4) A capture, a cancel and a refund are one row each per attempt and key. The row records what the provider moved and not what was asked; an unanswered one goes on holding its amount. (5) Nothing is captured by itself: a person captures from the order's page. (6) A promise is given up when every order it pays for is cancelled, also the rest after a partial capture. (7) A refund goes back through the provider and never into the wallet. (8) An order whose promise is over, and whose captured money does not cover it, does not go out.

**The options refused, and why.** Building an adapter from a provider's public pages: the provider, the markets and the merchant account are the owner's to name (Q-09, Q-33), and an adapter nobody can try is a guess about money. Capturing on shipment by itself: a delivery status is written in many places, and money would follow a click made for another reason. Crediting the wallet on a refund: the customer would be paid in the shop's money while still owing the provider.

**What changes in behaviour.** As shipped, nothing.

**How to reverse it.** `GCC_BNPL_MODE=off`, once the sweep reports nothing in flight. The rows stay. There is no migration in this change.

**What an operator supplies, per market and provider.** The company's merchant account, activated; the provider's written confirmation in the capability register; its published limits in `gcc.payments.bnpl.amount_ranges`; the verified three-decimal list for KWD, BHD and OMR; and last `GCC_BNPL_MODE=prepared`. `payment:check` names the first one that is missing.

**What stays open.** The provider, the markets and the merchant account (Q-09, Q-33), and with them one adapter. Whether money is captured on shipment or by hand, and whether a seller may decide a refund that leaves the platform's account. The refund desk and the cancellations did not call the provider when this was written. Since 2026-12-23 they do, by the record of that date (`d:467`, `d:468`) at the end of this file.

> **2026-12-24:** the owner chose every country and every company by itself (decisions 2 to 4). The adapters of Tabby and Tamara exist, and the amounts a provider publishes stand on the company's account; `gcc.payments.bnpl.amount_ranges` answers only where nothing is on record there. See [the owner's decisions of 2026-12-24](#2026-12-24--owner-decision-the-fifteen-that-close-the-development-final-owner-decisions--development-closure).

**Proof.** The classes of `tests/Feature/Payments/Bnpl`, on SQLite and MariaDB, against a double of a provider and never a real one; the races on MariaDB with two processes.

### Whose a promotion is, and who may change it (`a:234`)

Taken on 2026-12-22 under the owner's delegation of 2026-12-20. It is applied only while storefronts and the country scopes of employees are on. Both ship off.

**The options taken.** (1) A banner, a flash deal, a featured deal, a campaign and a shop's clearance sale belong to a SET of markets, kept in the one mapping table `storefront_entity_visibility`. One that names none runs in every market. (2) An employee with a country scope is listed what runs in a market of theirs, and changes only what runs in no market but theirs. One shown everywhere needs an employee of every market. (3) A promotion going live stands down only the live ones it shares a market with, and is refused before anything is written when one of those also runs where the employee does not work. (4) What every promotion shares, such as the order of the deals' products, needs an employee of every market. (5) A stored broadcast, and a banner edited from the theme editor, ask the same question.

**The options refused, and why.** A market column on each table: it holds one market, while a central campaign may select several (GCC-17), and it would be a second owner of one fact. Narrowing a platform-wide broadcast to the editor's markets: an edit would silently change who it is for.

**What changes in behaviour.** Nothing while storefronts are off. With them on, the forms offer the markets, the lists name them, and the scopes are applied. Plain defects, corrected without a setting: publishing a popup changes popups only; the update of a deal writes the deal its address names; an unknown promotion or broadcast is not found, where it was a server error; choosing no market when a campaign is edited means every market.

**How to reverse it.** Turn storefronts or the country scopes off. The mapping rows stay and mean nothing until then.

**What stays open.** The clearance sale has no screen to choose its markets, only the command `storefront:visibility`. A new broadcast also notifies the approved sellers, whatever markets it names.

**Proof.** `EveryPromotionLedgerAndThemeIsReadInItsOwnMarketTest`, `APromotionIsChangedOnlyByStaffOfItsMarketsTest`, `AClearanceSaleIsChangedOnlyByStaffOfItsMarketsTest`, `AStoredBroadcastIsChangedOnlyByStaffOfItsMarketsTest`, `ThemeBannerWritesStayInsideTheMarketTest`.

### Whose a marketplace order is, and whose work a webhook does (`a:302`, `m:618`)

Taken on 2026-12-22 under the owner's delegation of 2026-12-20.

**The options taken.** (1) Behind `gcc.sales_channels.dispatch.stamp_market`, which ships off, an order takes its market, its selling company and its money from the channel ACCOUNT it was sold through. It waits with a reason when it cannot carry all three truthfully: the account names no market, the parcel leaves the market and no route is open, the currency is not that market's or not in force, or companies are registered and none sells there. (2) Behind `gcc.storefronts.queues.market_from_record`, which ships off, a report of a courier or of a fulfilment provider is written in the market the ORDER records. (3) The sale rule is one of each. The tills ask it (I2-09). A marketplace order is declared outside it, because the marketplace has already sold it; one placed after its market stopped has the setting of `d:383`. Stopping a market withdraws nothing from a marketplace.

**The options refused, and why.** Guessing the default market, converting the amount, or changing its label: each puts a sale into the wrong company's books. Taking the market from the request of a webhook: a request is not evidence of whose order it is. Calling every marketplace order an obligation: one bought after the stop is not.

**What changes in behaviour.** Nothing while the two settings are off. A plain defect, corrected without a setting: a buyer's number is taken out of an error text behind the dialling codes of all six countries.

**How to reverse it.** Turn the settings off. Orders keep what they carry.

**What stays open.** A parcel outside Saudi Arabia needs a provider that declares the route.

**Proof.** `TheFourSurfacesOutsideAStorefrontFindTheirOwnMarketTest`, `ChannelOrderLandsInItsMarketTest`, `ACourierReportIsWrittenInTheMarketOfItsOrderTest`, `AProviderReportIsAppliedInTheMarketOfItsOrderTest`, `OrderCreatorsAreAccountedForTest`, over faked HTTP.

### A shipment travels, is paid and is settled under one account of its carrier (`c:350`, `c:353`, the carriers' half of `m:930`, the provider clause of `g:342`)

Taken on 2026-12-22 under the owner's delegation of 2026-12-20. It completes both steps that financial decision 2 left open.

**The options taken.** (1) A carrier's account is chosen once, when the order is placed: the account of the shop that sold it. It is written on the order's lines and on the shipment, and every later call uses it. An account that is gone holds the shipment, and no other account is used in its place. (2) A webhook is accepted when one account's secret signs it, and it can change only a shipment that account sent. (3) Items, matchings, city lists and stock are kept per account. (4) With `FULFILLMENT_SETTLEMENT_CURRENCY=the_orders_market`, a shipment's stamp, figures and cash are in the order's own currency. It leaves only on an account that lists that currency, and is held otherwise. The setting still ships as `as_configured_today`. (5) The Saudi account states SA and SAR for itself, and no other account inherits them. (6) A country's account is opened by the first save of its form: switched off, in dry run, with none of another account's keys. An employee restricted to countries reaches the accounts of those countries and never the platform-wide one.

**The options refused, and why.** The delivery country's account: it would move Saudi parcels that cross a border onto another contract. The platform-wide account in place of one that is gone or off: one company's parcel would travel on another company's contract. One webhook address per account: every carrier's portal would have to be changed.

**What changes in behaviour.** With one account, nothing on the wire changes. An employee restricted to the default market no longer works on the shared matching lists, because those hold the products and the cities of every country that has no account of its own. Where `FULFILLMENT_CURRENCY` is not SAR, the Saudi account's shipments are held. Once a country has its own account, its new orders wait until that account is switched on.

**How to reverse it.** The setting back to `as_configured_today`; `ShipmentAccounts::placedUnder()` for the choice of account; the rule words in `StaffIntegrationRoutes` for who may open what. The two migrations roll back while no row names a country's account, and refuse otherwise.

**What an operator does.** Run migrations `2027_02_22_100000` and `2027_02_22_100100`. Until then everything travels on the platform-wide account, as today.

**What stays open.** Which carriers serve the five other countries, and under which company (Q-33). An account can be switched off and not removed. Since 2026-12-24 a marketplace order is under the same rule: its lines are placed under the account of the market that sells the goods, and it waits until that account's own list knows the product.

**Proof.** `EachCountrysParcelsTravelOnItsOwnAccountTest`, `ASaudiShipmentTravelsAsItDidTest`, `AWebhookSpeaksForOneAccountTest`, `EachAccountKeepsItsOwnListsTest`, `ACountrysAccountOnThePanelTest`, `AShipmentIsStampedWithItsOrdersCurrencyTest`, `TheAccountMigrationsForgetNoAccountTest`, `WhatACourierIsPaidInTest`, `ChannelOrderLandsInItsMarketTest`, on SQLite and MariaDB, over faked HTTP.

### A critical action of the panel asks again and, by the shop's policy, a second person approves it (`g:297`)

Taken on 2026-12-22 under the owner's delegation of 2026-12-20. It is the second half of question 43: which actions need a second approver, who may be one, and what a large refund is.

**The option taken.** A setting for each of five actions, all OFF as shipped: role changes, staff countries, credentials, store switches, and for refunds an amount from which a second person approves, one for each currency, where empty or 0 is off. They stand on the page of the platform's policies. The approver is another administrator who holds the module and the country of the action; the person who asked never is. All five ask for step-up or a typed reason whatever the policy says. This is the panel only: the Super Admin's level 3 stays closed.

**The options refused, and why.** An amount written into the code: what is large is a finance choice and one number cannot serve six currencies. A second approver on everything: a shop with one administrator could change nothing. The master role as the only approver: a shop with one master account would have no second person.

**With a policy on.** The first attempt changes nothing and opens a request that says in words what would change, who asked and why. After another administrator approves it in the inbox, the person who asked makes the SAME change again and it goes through once; another value, file or person is another change. No secret is stored. A request lapses after `GCC_ADMIN_SECOND_APPROVER_HOURS` (24). Asked, approved, refused and used are lines of the audit trail. A refund counts together with what already went back for the same order or the same payment, in the currency of the order.

**The smaller decisions.** A setting that is on guards itself, in either direction. It is not switched on while nobody else could approve switching it off, and `gcc:second-approver:switch-off` is the recorded way out for a shop left with one administrator. Where the approval tables are missing, the action is refused while its policy is on. Closing an employee's account and taking single countries back never wait, because they only take access away. A person's own password asks for the current password and for nobody else. Both staff-country commands need a name and a reason from now on, with no setting: a grant without an author is a gap in the record.

**What changes in behaviour.** With `GCC_ADMIN_STEP_UP` off and every policy off, the panel does what it did, apart from the two commands. With step-up on, the critical writes of the panel ask for the password. **A stored `payout_dual_control_amount` applies from the moment the two migrations run**, because the setting had no tables to work with until now: a shop with one administrator looks at it before it migrates.

**How to reverse it.** Each setting off, or the command above. The two migrations roll back while no request is kept, and refuse otherwise.

**What stays open.** Which of the five to switch on and the six amounts are the owner's; four more came on 2026-12-23 (`l:333`). A refund of a pay-later payment asks a second person by the same amounts now.

**Proof.** `ARoleOrModuleChangeWaitsForASecondPersonTest`, `AStaffCountryGrantWaitsForASecondPersonTest`, `ACredentialChangeWaitsForASecondPersonTest`, `EveryCredentialWriteOfThePanelAsksAgainTest`, `AStoreSwitchWaitsForASecondPersonTest`, `AStorefrontStepWaitsForASecondPersonTest`, `ARefundOfTheDeskWaitsForASecondPersonTest`, `AGatewayRefundWaitsForASecondPersonTest`, `ACancellationThatRefundsWaitsForASecondPersonTest`, `TheMoneyOfAnEditedOrderWaitsForASecondPersonTest`, `ASettingThatAsksForASecondPersonGuardsItselfTest`, `AnApprovalIsAnsweredByItsOwnModuleAndCountryTest`, and on MariaDB `AnApprovalCountsOnceConcurrencyTest`.

### A storefront is a shop and the country is where it stands (`a:211`)

Taken on 2026-12-22 under the owner's delegation of 2026-12-20. The approved design says that Country, Storefront and Legal Entity are three things; until now a storefront had no key of its own.

**The option taken.** The identity is additive. The key of an entry in `gcc.storefronts.countries` is the storefront, and the entry may name the `country` it stands in. The six keys are the codes of their countries, so nothing stored moves. A second shop in a country takes a code ISO 3166 leaves to its users (XA to XZ). An entry is believed only when the country it names has a shop of its own that trades in the same currency; otherwise it is read as absent and `gcc:storefront:state` says so.

**What belongs to which.** Once for a COUNTRY: the address lists, the border, the company, the tax setup, the gateway and carrier accounts, phone and postal rules, the wallet and the points, and what an employee may reach. For each SHOP: catalogue, price, stock, theme, cart, orders, delivery methods, legal pages, coupons, promotions, marketplace accounts, notification texts and the consent to be written to. A country's settlement names its company and no shop, so it is reported once, with the country's own shop.

**The options refused, and why.** A new key across the schema and the `X-Storefront` header: every row and both apps would move for a shop nobody has opened. A `storefronts` table: it would hold what the configuration already says. Waiting until a seventh shop is wanted: the two meanings would then have to be told apart under pressure.

**What changes in behaviour.** Nothing until an entry names a country, and none does.

**How to reverse it.** Pause the second shop with `gcc:storefront:state` and set `active` to false on its entry. Its rows keep their key.

**What stays open.** Whether to open a second shop anywhere is the owner's. The seller app has a fixed list of the six markets and no words for a country with two shops.

**Proof.** `AStorefrontIsNotItsCountryTest`, and `EveryReaderOfTheStorefrontKeySaysWhichOfTheTwoItMeansTest`, which lists every reader of the key with the one it means and counts every reading of the stored key, so a new reader that has not decided fails.

### The bare Saudi address stays, and every page under a market path names its own (`b:404`)

Built on 2026-12-22. It is the code half of D2 in the delegated decisions above, which kept the Saudi root at `/`.

**What was built.** No old address is redirected. `/sa` answers and names the bare address as its canonical one. Every page under a market path has exactly one canonical, its own, and one typed by an employee is kept. A redirect rule belongs to its market.

**The options refused, and why.** A prefix for every Saudi address: every link and search result of a live shop would answer through a redirect. A canonical written on the bare pages: they are what they were, and nothing asked for a change to them.

**What changes in behaviour.** Only while `GCC_STOREFRONT_PATHS` is on, and it ships switched off. Addresses that were built on the installation's own root instead of the request's (list pages, the market chooser, the sitemap, e-mails, the return of a wallet payment) are corrected without a setting.

**How to reverse it.** Turn the paths off. Storefronts and paths are switched on together.

**Proof.** `AnOldSaudiAddressStaysAndAMarketsPageNamesItsOwnTest`, `StorefrontPathRoutingTest`.

### A company's gateway accounts, channels and books are reached by the employees of its country (`g:342`)

Taken on 2026-12-22 under the owner's delegation of 2026-12-20. "Separate legal selling company per country" already gives each company its own gateway accounts; what was missing is who may open them, and how an account is filed.

**The options taken.** (1) A gateway account belongs to the company registered for its country, and one writer serves the panel's page and `gcc:payment-account:upsert`. (2) A new account is born switched off, and is switched on only when it holds every credential a payment is started and proved with, for MyFatoorah the secret of its notifications too while they have to be signed; the refusal names what is missing. A gateway nobody listed needs them all. (3) Every change asks for the password again and, by the shop's policy, for a second person of the account's country. (4) A screen that holds one set of credentials for the whole installation is refused to an employee restricted to countries, behind `gcc.staff.gateway_settings.scoped`. (5) Odoo is judged by the company a request or a row names. A company posts through its own mappings and is reconciled over its own accounts, in one money.

**The options refused, and why.** A free choice of company: it would let one company's money arrive at another's account. Falling back to the platform's row when an account is incomplete, for the same reason. Moving accounts that were stored under another country's company: nobody here can say whose credentials they are, so such an account can only be switched off until its own company is named. Filing old reconciliation reports under a company: each adds up everybody's costs, so it stays at no company, where only an unrestricted employee reads it.

**What changes in behaviour.** Nothing on the pages while `GCC_PAYMENT_ACCOUNTS` and the staff scopes are off, as shipped. Corrected without a setting: a typed password is no longer kept in the session after a refused form; a reconciliation reads the ledger and Odoo in the currency it is labelled with; an Odoo connection whose company is refused leaves nothing behind.

**How to reverse it.** Switch the account off. `down()` of `2027_02_21_151900` restores the two Odoo keys.

**What stays open.** In which currency a company keeps its Odoo books when it is not the platform's (H2-11).

**Proof.** `TheGatewayAccountsOfTheCompaniesTest`, `AGatewayAccountBelongsToTheCompanyOfItsCountryTest`, `ARestrictedEmployeeReachesOnlyTheirCountrysIntegrationSettingsTest`, `EveryIntegrationSettingsRouteSaysWhoseItIsTest`, `AnOdooRowBelongsToTheCompanyOfItsBooksTest`.

### A stored gateway or SMS credential is encrypted value by value, behind a switch (`g:341`)

Taken on 2026-12-22 under the owner's delegation of 2026-12-20. DR-1 stands: no key is rotated here.

**The option taken.** One rule says what a credential is, for the mask, the encryption and the audit trail. Each is encrypted on its own, together with the name of its field, and every reader takes a plain and an encrypted value. A save encrypts while `GCC_ADMIN_CREDENTIALS_ENCRYPTED` is on. `gcc:gateway-credentials:convert encrypt` or `decrypt` only reports until `--apply`.

**The options refused, and why.** A cast over the whole column: the monitoring pages, the paid add-on and older code read the row's other values. A migration that converts live rows: that is an operator's act, after a backup. Refusing a save that cannot be encrypted safely: a shop would be unable to change a key, so it is stored plain and logged.

**What changes in behaviour.** Nothing while the switch is off, and it ships switched off: what is stored is byte for byte what it was.

**How to reverse it.** Switch it off, then `gcc:gateway-credentials:convert decrypt --apply`.

**What stays open.** Only the operator's step: a backup of the settings table, a check of the application key (DR-2), the report, then `--apply`. Decrypt before publishing the paid Gateways add-on and before replacing the key without keeping the previous one.

**Proof.** `TheStoredGatewayCredentialsAreEncryptedAndMaskedTest`, `CredentialsAreMaskedInTheAdminFormTest`.

### An alert opens what it is about, an operator's phone hears of it once, and a grant above monitoring names the owner's approval (`l:231`, `l:252`, `l:329`, `l:330`)

Taken on 2026-12-22 under the owner's delegation of 2026-12-20, inside "GCC-20 level 2 only". Level 3 is not authorised and stays closed. Everything here is behind `GCC_PLATFORM_ADMIN_ENABLED`, which ships off.

**The options taken.** (1) An alert carries how many it counted and which list it leads to. The rows themselves are asked for at `GET alerts/{id}`, and the lists take the alert's own `condition`; a health alert's rows ask for the `health` capability as the alert does. Failed webhook events are an eighth health signal, with counts of 5 and 20. (2) `gcc:platform-admin:alerts:push` tells each alert once while it stands, and `platform_alert_pushes` remembers what was told. Health alerts have a topic of their own. A phone counts as moved to its topics only when the push service has taken it, and while a phone may still be on a topic its grant does not allow, that topic is silent. (3) A grant above level 1 is made at the console alone and names where the owner's approval is written; level 3 is refused with or without one. (4) Each of the six acts is one transaction with its audit line, which says what was before and after.

**The options refused, and why.** An id or a name in the push: it is read on a locked phone. Stopping at the market, which leaves the operator to search. Telling the phones that may hear while another may not: a push to a topic cannot leave one phone out. Asking for the approval in the command only: another caller of the service would not be asked. Writing the audit line after the act: an act could then stand without one. Five codes keep the market's link, because what they count has no list here.

**What changes in behaviour.** Nothing while the area is off. Corrected without a setting: stuck payments were joined to orders by a time and so counted none; money received by method is the `order_amount` of paid orders, before refunds, per currency; a paid order of a wallet, a till or a marketplace is no longer listed as paid without a gateway record.

**How to reverse it.** Leave the switches off, or revert the code. Both migrations (`2027_02_21_172600`, `2027_02_21_172700`) refuse to roll back while a row still says something: an alert told, or a phone still to be moved.

**What stays open.** The push ships switched off by `GCC_PLATFORM_ADMIN_ALERT_PUSH`, and the owner still names its severities and its project. No transport that sends is built, and the app neither asks the phone's permission nor registers a token. A phone hears only while its session is open.

**Proof.** `AnAlertLeadsToWhatItCountedTest`, `AWebhookThatCameToNothingIsCountedInItsMarketTest`, `AnAlertIsToldToThePhonesOnceTest`, `AGrantAboveMonitoringNamesTheOwnersApprovalTest`, `OnlyTheConsoleMakesAPlatformAdminGrantTest`, `EveryActIsScopedAndAuditedWithBeforeAndAfterTest`.

### A seller's money keeps the decimals of the currency it is in, and no statement adds two currencies (`d:146`)

Taken on 2026-12-22 under the owner's delegation of 2026-12-20. The principle is the owner's: each currency keeps its own decimals and minor unit, and different currencies are never summed in one number.

**The option taken.** Every figure of a seller's money goes through `SellerMoney`, which asks `StorefrontCurrency::decimalsKeptIn()` for the currency of the ROW, never of the page or the store. In KWD, BHD and OMR the books hold whole coins; in two-decimal currencies they keep the four decimals they had and show two. In whole-coin currencies the lines of one order are settled together (`LinesOfOneOrder`): each line is given what it moves the settled total by, so ledger, breakdown and statement say what the order, the payment and the wallet say. A statement gives one total only where the whole account is in one currency. A ledger label is believed only where the seller has a commission in that currency; where a seller sells in exactly one other currency and nothing but payout bookkeeping stands under the store's own money, those payouts are read in the currency the seller sells in.

**The option refused, and why.** Rounding only where a figure is shown: the books would then add up to another number than the order. Changing what an order is charged so that its lines add up: the customer would pay for it. Rewriting old rows: history stays as it is and is read by a rule.

**What changes in behaviour.** In every country, five defects are corrected without a setting: a whole-line discount or tax was multiplied by the quantity in the breakdown, the referral share of a refund and the customs value; an edited line was saved with a tax of 0; reconciliation took a returned commission off the recorded net; a return listed the sale's commission in place of the refund's two entries; and a ledger entry, a commission record and a payout did not ask which currency the order or the account was in. No other Saudi figure moves.

**How to reverse it.** Revert the code; nothing was migrated or rewritten. `SellerMoney::isKeptInWholeCoins()` answering false brings back parts of a fils, and `StorefrontCurrency::decimalsKeptIn()` answering 2 brings back two decimals.

**What stays open.** A payout from an account of two currencies (E-17.2), whether the ledger follows an edited order, and whether a refund gives the seller the commission back. In riyals an order and its books can still differ by a cent, as before.

**Proof.** `TheLinesOfAnOrderAddUpToTheOrderTest`, `EveryMoneyHelperSaysOneFigureOfAnOrderTest`, `ALineOfSeveralUnitsIsBrokenDownOnceTest`, `AnEditedOrderIsChargedInItsOwnMoneyTest`, `ASellersStatementAddsUpToTheLastFilsTest`, `AnAccountIsPaidOutInTheMoneyItIsInTest`, `ASaleGivenBackInPartsIsGivenBackWholeTest`, `ASellersReconciliationComparesMoneyWithItselfTest`, `ThePlatformsBooksAreCheckedInTheirOwnMoneyTest`, `TheAccountPagesPrintEachCurrencyTest`.

### The unit of a stored amount is its own order's currency, and every row that holds one says so (d:144)

Taken on 2026-12-22 under the owner's delegation of 2026-12-20.

**The option taken: each row that holds an order's money carries the order's own currency and rate, copied from the order's record.** The settlement's expense rows (`transactions`), the tax rows (`order_taxes`), each line's share of a coupon (`order_details_rewards`) and the edit history (`order_edit_histories`) get the two nullable columns that the lines, the payment transactions and the two refund tables already had, and an index on the order's number where none served, because each order's rows are searched for inside the transaction that places it. The same writer fills them, and `orders:backfill-currency` completes the rows of orders that already carry a record. Loyalty points name no currency. The stored unit is the store's own and is no longer called the dollar: `Convert::toStoredUnits()` is the name, `usd()` and `usdPaymentModule()` stay as aliases, and a guard refuses a new caller of them.

**The option refused, and why.** Rewriting stored amounts: nothing is converted here, a price is already in its market's currency (foundation decision), and history must stay as it is. Reading the currency from today's settings: they change, and a queue worker has no request to read them from.

**What changes in behaviour.** An order of a storefront that trades in its own currency leaves rows that all name it. A Saudi order under the shipped settings records no currency, so its new columns stay empty and every other value is what it was (measured: 1,718 values, no difference).

**How to reverse it.** Revert the code. The migration rolls back only while no row names a currency, because that cannot be worked out again from the amount; it takes back its own indexes and no other.

**Proof.** `EveryRowOfAnOrdersMoneyNamesTheCurrencyItWasSoldInTest`, `ExistingOrdersAreGivenTheirCurrencyTest`.

### A running balance names a currency only while every sale behind it was made in that one, and a withdrawal is paid in the currency it was asked in (d:144)

Taken on 2026-12-22 under the owner's delegation of 2026-12-20.

**The option taken: the currency of a balance is read from the settled sales behind it.** One currency among them is the balance's own, printed with its sign and decimals. Two make a number that is in none, printed without a sign and followed by "several currencies added together". A shop's withdrawal request records its currency when it is filed or rewritten, and an amount typed on the seller panel is taken in the currency shown beside the box. A request that recorded none is read from what its shop had sold in by the day it was asked for, and no decision on it changes that. When the platform approves a request, the ledger's payout entry is in the request's currency; only a request that can name none is booked as before, in the one currency of the seller's ledger or else in the store's own. What a shop holds in each currency is the ledger's to say (E-01).

**The option refused, and why.** A currency column on `seller_wallets`: one row per shop adds every market, so the column would claim something untrue after the second sale abroad. Hiding a mixed balance: the shop still needs the figure. Printing the ledger's balances instead: E-01 moves that authority market by market, and Q-12 is still open. Asking the ledger for the currency of a payout first: after a sale in a second country it has no one answer, although the request does.

**What changes in behaviour.** The seller's dashboard and withdrawal pages, the admin's vendor page, withdrawal list, request page, dashboard, vendor-earning page and both exports label a balance this way. Dinars asked for before a first sale in Riyadh are taken off the dinars the shop is owed. A request rewritten from the seller app while its wallet adds two currencies takes the date of the rewriting, as one rewritten in the panel always did. A shop that sold only in the store's own currency reads exactly what it read before.

**How to reverse it.** Revert the code; the column on `withdraw_requests` may stay, empty or not. Its migration refuses to roll back while a request names a currency.

**Proof.** `ABalanceNamesACurrencyOnlyWhileItIsCountedInOneTest`.

### An amount is stored and compared in its own currency's minor unit (d:614)

Taken on 2026-12-22 under the owner's delegation of 2026-12-20.

**The option taken: one table, `gcc.storefronts.currency.decimals`, says how many decimals an amount has, and every comparison is made at those decimals and only between amounts of one currency.** The limits of a payment routing rule keep three places, record the currency they are typed in, refuse a decimal that currency does not have, and are compared with an order of the same currency on the payment page and at the payment start alike. The smallest top-up is the smallest coin of the currency it is typed in. The same rule covers three gateway settings, and all three keep shipping OFF until their gateway has been confirmed with a real three-decimal payment: `gcc.payments.amount_in_the_currencys_minor_unit`, `gcc.payments.myfatoorah_amounts_in_the_currencys_minor_unit` and `gcc.refunds.gateway_refunds_in_the_currencys_minor_unit`. The "option A" of 2026-11-26 that `config/gcc.php` cited was a recommendation in the register and not a decision; this record replaces that citation.

**The option refused, and why.** Two decimals everywhere: it loses up to five fils of an amount and turns a limit of 10.005 into 10.01. Converting a limit into the basket's currency: no rate is approved for it, and nothing is converted between markets. Letting a limit act on an order of another currency: it would take a way of paying away on a figure nobody compared.

**What changes in behaviour.** A limit of 10.005 dinars covers a basket of 10.005 and not one of 10.004. A limit of 10.005 riyals is refused with a sentence. A rule with a limit no longer touches orders of another currency; a rule with none acts as before. No stored limit changes value.

**How to reverse it.** Each gateway setting is reversed by its own switch. For the limits, revert the code; the migration rolls back only while no rule holds a third decimal or names a currency.

**Plain defects corrected with these three records, without a setting.**

- The payment start compared a limit with the order's total in the stored unit, and the payment page did the same in a store that converts by rates. Both now compare in the currency the limit was typed in.
- The rule list printed limits as whole numbers.
- The smallest top-up was 0.01 in every currency.
- One line of the admin earning report, printed as a document, showed a dinar line as the store's own money.
- A vendor's "mark as paid" row stored an empty string in a money column, which a strict database refuses. It now stores 0, which is what a non-strict server stored already.
- A two-currency wallet total was printed with a riyal sign.
- An approved withdrawal was booked in the store's own currency once the seller's ledger held two, whatever the request was in.

**Proof.** `ALimitOnAPaymentIsKeptAndJudgedInItsCurrencysSmallestCoinTest`, `ATopUpAmountIsANumberNotAWordTest`.

### Seven more gateways settle a payment only on their provider's own confirmation of it (D2-11)

Taken on 2026-12-22 under the owner's delegation of 2026-12-20. The rule is the one recorded for Paymob (R-071, D2-11), applied as written to SSLCommerz, Paytm, LiqPay, senangPay, MercadoPago, RazorPay and bKash. No setting is added and MyFatoorah and Paymob are not touched.

**The option taken.** A payment is settled by the provider's own word that it took the money, read from an answer the provider signed or from its answer to the server's own question. That word must be about this payment, at its amount and in its currency, and one transaction settles one payment: `ConcludesAGatewayReturn` compares and settles for all seven, so no controller writes `is_paid`. The provider's own refusal runs the failure hook. A timeout, an error page, and a payment that is pending, held or under review run nothing, leave the payment waiting, and are written to the log by `GatewayReturnLog`. Amounts are asked for and compared through `CurrencyMinorUnit`, whose switch still ships off.

**The option refused, and why.** Reading an unknown outcome as a failure: the customer would pay twice. Starting a payment in a currency the provider does not take: it could be paid for and then never settled.

**What changes in behaviour.** Paytm takes rupees, senangPay ringgit and bKash taka, and MercadoPago the currency of the country saved with its keys; a payment in another currency is not started with them. A page opened twice gives one settlement and says twice that the payment succeeded. `payment/liqpay/pay`, the address the shop always sent a LiqPay customer to, is registered.

**How to reverse it.** Revert the change; there is no migration, no setting and no stored figure.

**Before a shop relies on one of the seven.** One payment in the provider's test mode. senangPay's dashboard must send `status_id`, `order_id`, `transaction_id`, `msg` and `hash` to the return address, with SHA256 as the hash type. Paytm must be reachable from the server, because it is asked after every return. LiqPay must be switched to live before selling. A MercadoPago payment under review is settled by a person. The log lines that need a person are `gateway.outcome_is_not_known`, `gateway.confirmation_names_another_payment`, `gateway.confirmation_for_another_amount`, `gateway.confirmation_presented_again`, `gateway.payment_taken_by_a_second_transaction`, and any `return_does_not_hold`, which with real payments means that the saved key is the wrong one. RazorPay stays out of the verified three-decimal list: it asks for a last digit of zero there.

**Proof.** One class for each gateway under `tests/Feature/Payments`, and `AnOutcomeThatIsNotKnownIsWrittenDownTest`. No provider was called.

### An employee's role may differ by country and only ever takes away, and the country is the company (`g:254`, `g:255`)

Decided under the delegation on 2026-12-22, and not by the owner. GCC-14 asks for one staff login with scopes of country and company, and for the existing role check to stay.

**The option taken, for the role.** A row of `admin_country_scopes` may name a role. Empty is the employee's own role, as today. Where a row names one, the employee may do in that country what their own role AND that role both allow, so no row can hand out a permission.

- A screen over several countries opens when one country's role holds the module, and shows the countries whose role does. A record is judged by the role of its country and answers 404 like one that does not exist.
- A screen of no country, and a record whose country cannot be told, need the role of every country in force. A screen nobody has described counts as one of these.
- The role of a country covers every shop of that country. The approvals inbox asks it too. Deals and banners follow their own markets once they have some.
- A role that is switched off or gone allows nothing in the countries that name it. The master admin is not restricted, and the Super Admin app does not ask these roles.
- Giving, exchanging or emptying a role needs a name and a reason and is written in the audit trail. Exchanging or emptying one also waits for the second approver where that is switched on. A role wider than the employee's own is refused.

**The option taken, for the company.** One company stands in one country (`legal_entities.country` is unique), so the country scope is the company scope, in the reading decision 37 took for m:541. The row returns to MISSING the day a country may hold two companies.

**The options refused, and why.** A country's role that replaces the employee's own, as it does for a seller's staff (K-09): there the shop owner writes the row, here a console command would be giving out permissions. One role for all countries: it cannot give role A in Kuwait and role B in Saudi Arabia. A company column on the scope row: it could only repeat the country or contradict it.

**What changes in behaviour.** Nothing while `gcc.staff.country_roles` (`GCC_STAFF_COUNTRY_ROLES`) is off, and it ships switched off, or while no row names a role. It needs `gcc.staff.country_scopes`. Two defects are corrected without a setting: a role that is switched off no longer keeps its finer permissions (analytics, monitoring, developer portal, themes), and an operator who may reach no market reads no newsletter subscriber.

**How to reverse it.** Set `GCC_STAFF_COUNTRY_ROLES=false`: the rows keep their roles and are not asked. The migration refuses to roll back while a row names a role; `gcc:staff-country:role {admin} {countries} --none` empties them.

**What stays open.** The panel has no screen that gives an employee countries or roles; the console does.

**Proof.** `AnEmployeeWorksWithTheRoleOfEachCountryTest`, `ARoleOfACountryNeverWidensWhatAnEmployeeMayDoTest`, `ACountryOfAnEmployeeNamesItsRoleTest`, `AFilterNamesTheCustomersOfTheRolesThatOpenItTest`, `AStaffCountryGrantWaitsForASecondPersonTest`, `AnApprovalIsAnsweredByItsOwnModuleAndCountryTest`, `AnEmployeeIsScopedByTheCompanyOfTheirCountryTest`, `ACompanyIsWrittenFromItsCountryTest`.

### An address in one of the five other markets is judged where it is saved, and may be made to name its place (`h:105`)

Decided under the delegation on 2026-12-22, and not by the owner. The country formats are the ones already recorded and none of them changes here.

**What was wrong.** The four checks of `h:105` were written and tested by calling them. Three did not reach a real save: a new address outside Saudi Arabia was never asked for its country's mobile number, the account page and a staff edit of an order dropped the postal code before the check, and every form hid the region and city from any country but Saudi Arabia, so none was named and nothing was judged.

**The option taken.** Every address that is saved is judged by the rule of its own country, on the website, in the app and in both panels. The forms show the region and city of the address's country from that country's own list. A second setting, `address.other_markets_places_required_on`, names the channels (`web`, `panel`, `api`) on which an address must pick a place.

- A storefront lists the places of its own country only, so an address abroad typed there stays free text and is not refused.
- A saved address is judged when it is saved or edited. Choosing an old one at checkout does not judge it again.
- The Emirates and Qatar have no postal code, so none is judged there.

**The options refused, and why.** Requiring a place as soon as the lists are on: every installed app sends free text, and its customers could not save an address. Keeping the free-text city beside the list: two answers to one question, and the courier is matched on the wrong one.

**What changes in behaviour.** Nothing while the unified address is off. With it on, a phone that is not a mobile number of the address's country is refused in the five markets, as it is in Saudi Arabia, and the refusal names the country and no longer Saudi Arabia. The lists ship switched off (`ADDRESS_OTHER_MARKETS_PLACES`) and so does the requirement (`ADDRESS_OTHER_MARKETS_PLACES_REQUIRED_ON`). A Saudi address is judged and shown as before.

**How to reverse it.** Empty the second setting, then set the first to false. Nothing is stored and there is no migration.

**What stays open.** An operator imports each country's lists (`address:import`) before switching them on, and names `api` only when the oldest supported app sends a place.

**Proof.** `AnAddressOfEachMarketIsJudgedOnTheWebsiteTest`, `AnAddressOfEachMarketIsJudgedInTheAppTest`, `AnAddressOfEachMarketIsJudgedInThePanelsTest`: the real routes, the shipped lists, each of the five countries.

### A design prepared for the website or for the apps reaches that surface alone (`f:71`)

Decided under the delegation on 2026-12-23, and not by the owner. It settles whether a separate web and app publish is needed, which finding F-03 had left open: it is offered, and it ships switched off.

**What was wrong.** With `gcc.theme.publish_per_channel` on, a publish now could already name its surface. Three other ways reached both surfaces: a publish set for a later hour, an edit of a banner in a draft (it changed the live banner at once, with no publish), and the older address of the apps, `theme/sections`, which was answered with the website's design.

**The option taken.** A publish names the website, the apps or both, now or at a later hour, and both is what it means when nothing is named. An edit of a banner in a draft gives the draft a banner of its own, so it is seen when that draft is published and only on the surface it is published for. Each reader of the live design names the surface it reads.

**The options refused, and why.** Two themes for each market, one for each surface: a second copy of every page to keep in step. Publishing apart always: an operator who publishes today reaches both, and would stop reaching the apps without being told.

**What changes in behaviour.** Nothing while the setting is off: a schedule is for both surfaces and a banner edited in a draft changes the banner at once, as today. With it on, Banner Setup lists one more banner for each published banner that a draft edits. One defect is corrected without a setting: while the builder's form stayed open, every save of a tile whose picture was uploaded there unlinked its banner and registered another one.

**How to reverse it.** Set `GCC_THEME_PUBLISH_PER_CHANNEL` to false. The two columns are nullable and are ignored then. The next publish is for both surfaces.

**What stays open.** Publishing apart is switched off until an operator turns it on, after its two migrations have run.

**Proof.** `WhatIsPreparedForOneSurfaceReachesThatSurfaceAloneTest`: the panel's routes, the scheduled command and the addresses of the apps, in both directions, with the setting off, and for a second market.

### A payment names its currency, or it is not asked for and not settled (`d:811`)

Taken on 2026-12-23 under the owner's delegation of 2026-12-20. These were plain defects and were corrected without a setting. Financial decision 9 is not reopened.

**1. A payment is not started without a currency.** Taken: the currency is trimmed, written in capitals and checked once in `App\Traits\Payment::generate_link()`, before a row is written, and `EnsureGatewayTakesThisPayment` refuses an unpaid payment without one at the addresses that start a payment. Refused: a check in every gateway, which the next gateway would forget; and refusing returns, which may be about money already taken. Changes: a shop whose currency row is gone or has no code is told so in words and nothing is written. To reverse: remove the check in `generate_link()` and the call of `refusalOfAStartWithoutACurrency()`.

**2. Paymera takes only the currency of its terminal.** Paymera is told a figure and no currency. Taken: a currency the platform does not offer Paymera for is refused before Paymera is asked. The operator may record the terminal's currency; not recorded means both SYP and USD. The recorded one narrows the list of Paymera's currencies where that list is read (`TerminalCurrency`, `PaymentGatewayTrait::getPaymentGatewaySupportedCurrencies()`), so the checkout's choice, the refusal before a payment, the readiness of a storefront and Paymera's own start and return give one answer. A payment Paymera accepted in another currency stays open with a critical line. One reference of Paymera's settles one payment. Refused: a compulsory field, which would stop a shop that works today; a second check beside the checkout's choice; comparing fields of Paymera's answer that nobody has documented. Changes: where the terminal is recorded, a shop with several currencies stores the payment in that currency; saving the settings is judged by the currency being saved. To reverse: clear the field, which restores the choice between both.

**3. Stripe's return is judged where every asked gateway's is.** Taken: amount, currency and payment must agree, and a currency missing on either side agrees with nothing. Coins are counted by `CurrencyMinorUnit` when asking and when comparing. A disagreement leaves the payment open and fails nothing. Refused: a comparison of Stripe's own beside the shared one. To reverse: restore the previous `StripePaymentController`.

**4. A wallet top-up is credited at a known rate, or not yet.** In a shop with several currencies the credit reads two rates, the paid currency's and the dollar's. Taken: while either is missing or not above zero, nothing is credited, the payment stays paid, is marked as held, and `payments.taken_and_not_credited` names the currency without a rate. `payments:credit-held-top-ups` credits each held payment once when the rate is back; `--dry-run` lists them. A payment in dollars reads no rate. If the shop has meanwhile moved to one currency, a held payment is credited only when it was paid in that currency; any other stays held and the command answers a failure. Refused: reading a missing rate as 1 or as the default currency's; showing the customer a failed page for money that was taken; a check in the wallet hook itself for a shop of one currency, because a storefront with its own currency is credited there at the figure paid. A shop of one currency is never asked for a rate. To reverse: remove the call of `assertTheCurrencyPaidHasARate()` from the wallet hook, after the held payments are credited.

**5. A guard for the next gateway.** No gateway's code may put a currency where a payment's own is missing: not written out, not from a constant, the configuration, the session or a table, and not as the default of a call that reads a field. The one recorded exception is the checkout's resolver in `PaymentGatewayTrait`, which financial decision 9 governs through the `business_settings` row `gateway_currency_refusal`, shipped `0`.

**What stays open.** With the `business_settings` row `gateway_currency_refusal` at `0`, as it ships, a payment of a shop with several currencies is still converted into a currency the gateway declares. The criterion describes the platform as shipped, so it is not met until that default changes. Paymera's own description of its answer was not found, so its amount and currency are not compared.

> **2026-12-24:** the first two sentences are answered by the owner's decision 5, and the criterion describes what ships since then. Paymera's amount is compared where its answer states one. See [the owner's decisions of 2026-12-24](#2026-12-24--owner-decision-the-fifteen-that-close-the-development-final-owner-decisions--development-closure).

**Proof.** `AGatewayIsNeverToldACurrencyThePaymentDoesNotNameTest`, `APaymentIsStoredInTheCurrencyItWasJudgedInTest`, `PaymeraTakesOnlyTheCurrencyOfItsTerminalTest`, `TheCheckoutChoosesTheCurrencyThePaymeraTerminalTakesTest`, `StripeSettlesItsOwnPaymentTest`, `ATopUpInACurrencyWithNoRateIsCreditedOnceTheRateIsBackTest`, `NoGatewayGuessesACurrencyTest`.

### A price, and every fixed amount taken off it, is in the money of the product's own market (`b:52`, `b:363`)

Taken on 2026-12-23 under the owner's delegation of 2026-12-20. The principle is the owner's: prices are kept for each store, and each currency keeps its own decimals.

**The option taken.** A seller's form, the seller app, an import sheet and a clearance sale store what was typed for a product of a market with its own currency, at that currency's decimals. The seller app says which money it sends in a `currency` field, and an amount of such a product is stored only when its own currency is named. A clearance discount is converted and judged for each product on the amount the row would hold: above the price, the cheapest size or the cheapest file it is refused. A screen prints each product's own unit, and a column head names a unit only when all its rows share it.

**The options refused, and why.** Converting an amount that names no currency: the round trip loses the third decimal, and the server cannot tell which money the figure is in. Trusting a country a seller posts: the server stamps a seller's rows. Rewriting old clearance rows: what each figure was meant to be cannot be known.

**What changes in behaviour.** For a product of the default storefront, no stored figure changes. With a storefront's own currency switched on, a build of the seller app that does not name a currency is asked to update when it saves a product priced in one, and still edits every other product. In every market a clearance discount larger than the price is refused, and so are a size or a file with no price in the apps, as both panels already do.

**Defects corrected without a setting.** A return used the order line it was given even when that line held another product; now the line must hold the returned product in that order, when the return is recorded and again when it is received. A restock that is refused is said to the operator. The operator's bulk price job, the pricing floor and the automatic discount kept two decimals of a dinar and now keep three.

**The upgrade script's marker is no price writer.** `b:52` had waited on whether the script's bulk write of the stock of digital products counts. It moves no price and is not in the criterion's list, so it does not.

**How to reverse it.** Take the middleware `money.market:seller-product` off the three route files, remove the calls of `ProductMoneyUnit::refusalOfAmountsSentIn()`, and restore the former conversion in `StockClearanceProductService::discountAsStored()`. Nothing was migrated.

**What stays open.** Turning a storefront's currency on for sellers waits for a released build of the seller app that names the currency. Lowering a file's price does not yet end a clearance discount that is now larger than it.

**Proof.** `EveryPriceWriterChangesOnlyTheRowItNamesTest`, `ASellersPriceIsInItsProductsOwnMoneyTest`, `AFixedDealOrClearanceDiscountStatesItsUnitPerCountryTest`, `OnePriceWriteTouchesOneRowTest`, `RestockThroughTheRealRoutesTest`.

### Rows written before the storefronts name their market, and the money of orders is reconciled (`m:881`, `m:882`, `m:883`)

Taken on 2026-12-23 under the owner's delegation of 2026-12-20. Nothing was run on real data: the run on the authorised copy stays an operator's.

**1. A payment names its market in a column.** `payment_requests.storefront_country`, nullable and indexed, is written when the payment is made. Refused: reading it out of the text field `additional_data`, which no report can group by. Nothing is refused because the column is empty.

**2. The backfill fills orders, payments, the wallet ledger and the points ledger.** A payment takes the market it recorded, or its order's; a marketplace order takes its account's; every other row takes the default. Refused: giving the default to a marketplace order whose account names no market. It is left alone and counted for a person. A row that already names a market is never written.

**3. A run is checked and taken back row by row.** Each batch and its journal line are one transaction, and the line holds the ids it wrote. `--undo` empties only the rows that still hold what the run gave them. Refused: judging a batch by its range, which cannot tell two runs in one range apart.

**4. The command works on the database that was named.** Every mode refuses a database other than the one in `--expect-database`, and in production a write needs `--allow-production` as well.

**5. `orders:reconcile` is the proof for orders, payments, settlements and refunds.** It writes nothing, judges by market and by currency, and exits 1 while a difference is unexplained. A difference is one smallest unit of the order's own currency (`App\Services\Storefront\SmallestUnit`), and so it is on the order integrity panel and the payments panel. What the platform's own rounding leaves is counted by itself and called neither a failure nor explained.

**6. A customer of several markets is compared in each, and their one balance is still checked.** The rows of every shop in a country belong to that country's account. No amount is printed over two currencies. Refused: leaving those customers out with only a note.

**What changes in behaviour.** New payments carry their market. The two panels list differences of a few fils that a fixed 0.01 used to pass. No amount is moved by any of the three commands.

**How to reverse it.** `--undo` the runs, then roll the two migrations back; the rollback refuses while a payment names a market. The reports are reversed by not running them.

**What stays open.** The run on the authorised copy, and its result. `wallet:backfill-market-accounts` has no way back of its own yet.

**Proof.** `SaudiBackfillTest`, `TheMarketBackfillOverEveryLedgerTest`, `OrdersReconcileCommandTest`, `ARealSaleReconcilesTest`, `ACustomerOfTwoMarketsIsComparedInEachTest`, `MarketAccountReconcilerTest`.

### Auctions are offered in the markets the operator names, and the commission of an auction is taken once (`b:29`, `e:305`)

Taken on 2026-12-23 under the owner's delegation of 2026-12-20. The Auction add-on is in no commit of this repository, and its products name no country.

**1. Auctions are offered by market, not by product.** `gcc.storefronts.auctions.countries` (`GCC_AUCTION_COUNTRIES`) names the countries. Empty, as it ships, it means the default storefront's country alone. Elsewhere the header, the home page, the profile and the app's configuration are what they are without the add-on, and an auction address answers 404. It is asked only while storefronts are on, so nothing changes for Saudi Arabia. Refused: giving each auction product a country. That column belongs to the add-on, whose code is not here, and an auction's commission is counted in one currency.

**2. A payment that was started is finished.** The two pages a payer comes back to, and the hooks behind them, are never narrowed. The two panels are not narrowed either: they serve no storefront.

**3. The commission of an auction product is credited by one payment.** The hook holds the product's row, and the claim is the first write of its transaction, under a unique key on the product (`auction_commission_receipts`). The same payment reported again moves nothing. Refused: a claim on the add-on's own mark `admin_commission_given`, which cannot tell a repeated report from a second payment.

**4. A second payment is kept to be paid back.** It settles nothing and changes neither record. It is stored with its amount, currency, gateway and reference, and the payments panel lists it for an administrator. Refused: paying it back automatically, which would move real money by a rule nobody has tried on a real gateway; and a line in the log, which is no record of somebody's money.

**5. A try that failed no longer calls a paid commission denied.** The two share one row of the add-on's, and the later word won.

**How to reverse it.** Name all six countries in the setting for the first two. For the commission, roll the migration back; it refuses while it holds a payment, and without the table the add-on's mark alone keeps a repeat out.

**What stays open.** With the add-on installed, an operator opens an auction in each market once and pays one commission in a sandbox: the tests stand in for the add-on's classes and pages. `auction_claim_payment_record` drops a second payment for a won auction without a word, and is not changed here.

**Proof.** `AuctionsAreOfferedOnlyInTheirMarketsTest`, `TheCommissionOfAnAuctionIsTakenOnceTest`, `AuctionCommissionConcurrencyTest`.

### A till counts what a sale costs as the checkout does, behind a setting (`e:257`, `e:395`, the counter half of D18)

Taken on 2026-12-23 under the owner's delegation of 2026-12-20. One cart that comes to 272.849 was charged 272.84 at the two panel tills, 272.849 at the seller app's and 272.85 by the checkout's wallet debit.

**1. The tills follow the checkout.** Under `gcc.pos.how_a_till_counts_a_sale` at `as_the_checkout_does`, a sale is worked out once, in the stored unit, and rounded half up at the places the checkout's wallet debit keeps. That one figure is the order's amount, what a sale not paid in cash records as paid, what the balance is measured against and what the wallet is debited. The taxes are whole minor units that add up to the order's own.

**2. Refused.** The checkout following the tills: the panels round down, which loses up to a cent of every sale and turns 10.01 into 10.008. Each till keeping a way of its own: one cart costs three figures, by counter. And changing it without a setting: it moves what a Saudi till charges by up to a halala.

**3. What changes when it is turned on.** With no rate, a panel charges the same or up to a cent more, and the app up to half a cent either way. A tax the operator switched off is no longer charged by the panels, as the checkout never charged it. The receipt, the invoice and the order page of a counter sale print the order's own amount, for earlier counter sales too. The checkout, the printed decimals and every recorded figure stay.

**4. How to reverse it.** `GCC_HOW_A_TILL_COUNTS_A_SALE=as_each_till_does_today`, which is how it ships, or no line at all. No migration, and nothing recorded is rewritten.

**Corrected without a setting, because the figures were wrong.** The seller app's till believed the coupon, its amount and its bearer from the request, counted the tax of a line once more for each unit, stored the order's tax as it was posted, wrote no tax row, converted a sale twice at a rate, refused cash equal to the figure it had shown, and sold a digital product with no variation named at its base price. It works all of these out itself now. Sales already recorded are not corrected.

**What stays open.** Turning the setting on is an operator's, in the shop that wants it. The panels' own tills sold an unknown digital variation at the base price until 2026-12-24; they now refuse it as the app's till does (`TheTwoTillsAddALineAlikeTest`). Whose tax a counter sale is charged when the goods stand in another market is not answered here.

**Proof.** `OneCartCostsOneFigureAtEveryTillTest`, `TheSellerAppsSaleIsConvertedOnceTest`, `TheSellerAppsTillTakesTheShopsOwnCouponTest`, `TheSellerAppsTillRefusesWhatItCannotSellTest`, `TheSellerAppsQuoteIsWhatItsSaleChargesTest`, `WalletDebitBoundaryCharacterizationTest`.

### One amount of money stays itself from the price of a product to the refund (`d:812`, `d:146`)

Taken on 2026-12-23 under the owner's delegation of 2026-12-20. Three places still changed an amount on its way. Each is a defect and ships without a setting: an order that states a figure the cashier did not read is not a choice.

**1. A sale at a panel till is counted in the money of its goods.** Three units at 10.234 dinars were ordered at 30.701866667, and the 30.702 handed over in cash was recorded as 8.1872. The total, the amount paid, the measure of the balance, the wallet's debit and an amount the cashier takes off are now counted and converted in the money of the one market the goods belong to. Refused: running the whole sale in that market. The market in force also decides the tax, so the order would state a tax its screen, its lines and its tax rows do not have.

**2. The till's screen cuts a figure where the sale cuts it.** The tax, the product discount and the list of held carts were rounded to two decimals and then printed at three: 3.837 dinars were shown as 3.840. A market that sells in its own money keeps its decimals there. The platform's own money is rounded as it always was, because rounding it otherwise could move a Saudi figure.

**3. MyFatoorah's refund screen takes the decimals of the payment's currency**, from the rule the refund itself uses. As it ships every currency still has two places there.

**What changes.** Sales of goods priced in a dinar or an Omani rial, once a market sells in its own currency, which ships off. A Saudi sale has the figures it always had. Sales already recorded are not corrected.

**How to reverse it.** Revert the change. No data was migrated and there is no setting.

**What stays open.** Whose tax a counter sale is charged when its goods stand in another market: all three tills still tax by the platform's own setup, and the three have to move together. Turning a market's own currency on is an operator's act, and a gateway has to be tried in each three-decimal currency before it.

**Proof.** `OneAmountFollowsItsCurrencyThroughTheWholePaymentTest` follows one amount in each of the six markets, with the gateways' answers faked. `ThreeDecimalsThroughOrderCommissionAndWalletTest` and `ASaleOfThreeDecimalsAtTheTillTest` hold the third decimal through order, commission, wallet and all three tills, and `TheTillsReceiptAndHeldCartsPrintTheirOwnMoneyTest` on the held carts.

### A feature's class comes before its code, and git says so (`m:949`)

Taken on 2026-12-23 under the owner's delegation of 2026-12-20, an engineering rule about pull requests.

**What is decided.** A feature has a row, with its class, in `docs/gcc/FEATURE_CLASSES.md`. A pull request that builds it names the row, and a CI step reads the git history: the row stands on the base branch, or in a commit of the branch that every commit touching code descends from. The sixth class, Unknown / Requires Verification, is not a class to build on. "No feature in this change" is an answer, and it is refused where the change creates a table.

**Refused, and why.** A typed date, or a reviewer's word that the class came first: neither can be checked, and "Decided here" passed for it. Judging the work already done: its classes were not written before its code row by row, and writing them now would invent an order.

**What changes.** A pull request whose base branch already carries the page fails when its feature was classified with its code or after it. Nothing a customer or a seller sees changes.

**How to reverse it.** Remove the step from the job `reuse-class-declared`. The page is a list and nothing else reads it.

**What stays open.** Whether a class is the right one is a reviewer's reading, and is not what the criterion asks. The step first judges a pull request opened after this one is merged into its base.

**Proof.** `AFeatureIsClassifiedBeforeItsCodeTest` drives the step on real histories: a class first, a class in the same commit as the code, a class after it, code of a side branch that never saw it, a typed date, silence, and a shallow clone, which never passes.

### A backup is put back to the state it was taken in, and every migration has a tested way back (`m:883`, `m:1014`)

Taken on 2026-12-23 under the owner's delegation of 2026-12-20, an engineering decision about deployment and tests.

**What is decided.** `scripts/deploy/restore-backup.sh` puts a database back. It names every table, view and routine created since the backup, with the rows of each table, and stops with nothing changed. With `--drop-created-since` it drops exactly that list, loads the dump and compares the result with what the backup wrote down. The database it replaces is typed on the command line and has to be the one of `.env`. A migration of the programme is taken back in a test with rows in its tables, or stands in a short list with its reason.

**Refused, and why.** Restoring into a new empty database and swapping the two: it needs rights and twice the disk, which many hosting plans do not give. Working out the names from the text of the dump: that depends on the client's version. Taking the database's name silently from `.env`: the act destroys data. A list of migrations kept by hand: a forgotten line would read as a pass.

**What changes.** The `RESTORE.txt` of a backup names this command, where a plain import left the tables of the release standing beside the old data. A backup during which a table or a migration came or went is refused. A backup made by the older script is refused by the new command, with the steps to do it by hand. Nothing in the shop changes.

**How to reverse it.** Revert the scripts. Every backup still holds an ordinary `db.sql.gz` that any client imports.

**What stays open.** A backup does not say which database it was taken from. The character set a database gives its new tables is not compared.

**Proof.** `ABackupPutsTheDatabaseBackTest`, `BackupScriptsTest`, `EveryColumnAddedToTheInstallationsTablesRollsBackTest` and `AMarketGoesBackToTheOneBalanceTest`.

### A company that changes its merchant at a gateway keeps the old account for the payments it took (`d:553`)

Taken on 2026-12-23 under the owner's delegation of 2026-12-20. It closes what the record of 2026-12-22 on MyFatoorah left open: keys of another merchant typed over an account whose payments are not finished. It holds for MyFatoorah and for Paymob. No account is opened and nothing is switched on.

**The options taken.** (1) Whoever replaces stored credentials says whose the new ones are, on the panel's page or with `--merchant` at the command; both go through the one writer. New keys of the same merchant replace the old ones in place. (2) Another merchant is given an account of its own, with all of its own credentials and its own notification address. Nothing of the old account passes to it, its name included. The account it replaces is off for new payments, keeps its credentials and address, and goes on confirming, settling and refunding what it took. It is not switched on again, and it takes any credential, a first value included, only when that is said to be its own merchant's. (3) When nobody says whose the keys are, or before the migration has run and they are another merchant's, the change is refused while a payment of the account is not settled or can still be refunded. Every MyFatoorah invoice of a payment is asked about: one that was given up here can still be paid there, and one whose money did not match has no refund recorded. Only an attempt for which no invoice was issued does not count. The refusal says why, and the command says it before a secret is typed. (4) `in_use` joins the unique key of `payment_gateway_accounts`: one account in use for each market, gateway and environment, and any number of replaced ones. (5) An account is switched on, by anyone and at a change of merchant too, only when it holds what the checkout asks of it. For MyFatoorah that is the API key and, while `MYFATOORAH_WEBHOOK_REQUIRE_SIGNATURE` is on, the webhook secret. (6) The second approver of a change of credentials reads the answer.

**The options refused, and why.** Guessing whose the keys are: nothing in a key says it, and a wrong guess leaves a payment that nobody can confirm or give back. Asking the gateway: a call to an outside service only to save a form, and Paymob has no such answer here. A copy of the key on each payment: a secret would live in a second place. Refusing every change of merchant until the last payment is finished: a company could not change its merchant for as long as anything can be refunded. Counting a paid Paymob payment as finished: its refunds are made in Paymob's dashboard and leave no record here. Forgetting a given-up MyFatoorah invoice after some time: nothing stored here proves it was not paid. Carrying a credential over to the new account: it is another merchant's.

**What changes in behaviour.** Only where a company has a gateway account; as shipped `GCC_PAYMENT_ACCOUNTS` is off and the table is empty, and Saudi Arabia has no row. An operator who replaces keys of an account with unfinished payments has to answer one question. A MyFatoorah account without its webhook secret is not switched on while signed notifications are required; one that is already on is left as it is. The page and `gcc:payment-account:list` show a replaced account as one that only finishes its payments, and `--account` reaches it by its number.

**How to reverse it.** `down()` of `2027_03_12_100000` puts the old key back, and refuses while an account of a replaced merchant is kept, because two accounts of one market cannot stand under it. Without the column the code writes in place, and refuses another merchant while payments need the old one. The question itself has no switch and is reversed by reverting the change. The webhook secret is no longer asked for when `MYFATOORAH_WEBHOOK_REQUIRE_SIGNATURE` is off.

**What was a plain defect.** A MyFatoorah account could be switched on without the webhook secret, and the checkout then did not offer MyFatoorah in that country. What an account needs to be on is now what the checkout asks of it.

**What stays open beside it.** A refund of a Paymob payment is made by a person in Paymob's dashboard; the refund record names the account to make it from.

**Proof.** `AnotherMerchantTakesOnlyTheNewPaymentsTest`, `AnotherPaymobMerchantTakesOnlyTheNewPaymentsTest`, `ARefundNamesTheMerchantThatWasReplacedTest`, `WhoseTheNewCredentialsAreIsSaidTest`, `OneGatewayAccountIsInUsePerMarketTest`, `OneGatewayAccountIsInUseConcurrencyTest`, `TheGatewayAccountsOfTheCompaniesTest`.

### A counter sale is settled at what was paid for it, and whoever sold at the till bears what was taken off there (`e:257`)

Taken on 2026-12-23 under the owner's delegation of 2026-12-20. Both corrections are of wrong arithmetic and have no setting.

**What is decided.** A counter sale that is delivered later is worth what was paid for it, less the tax and the delivery in it, so goods, commission, tax and delivery add up to the money there is to share out. A cashier's discount is borne by whoever sold at the till: the shop at its own two tills, the platform at the admin's. A coupon of a shop's counter sale is the shop's, because a shop's till finds no other kind, and the platform pays nothing for it. A total the lines of the sale cannot have come to is settled at no more than the lines, their tax and the delivery, and never below nothing; the log keeps both figures for a person. The tax is the order's own where it is the same money as its lines' tax, and the lines' where it is not.

**Refused, and why.** Taking the discount off a second time in the settlement: the column holds money at one sale and a percentage at the next, and a second reckoning can differ from the till's. Converting the order's tax by a rate: the rate of the delivery is not the rate of the sale. Refusing the delivery of a sale whose total cannot be right: the parcel has been handed over. Correcting the coupon's expense and leaving the bearer on the order: about twenty readers ask the order.

**What changes.** Goods of 100 sold for 80 and collected by the platform let the shop withdraw 100, and now 80. The transaction report, its spreadsheet, its summary and the paper of one order take the cashier's discount off the goods and name it under whoever sold. An order that is not a counter sale is settled as before: 10,368 website orders were settled by the old code and by the new, and no column of the seven tables compared differs.

**How to reverse it.** Revert the change. No column was added, and rows already written stay as written.

**What stays open.** Sales settled before this are not repaired; taking money back from a shop is the owner's word, and the read-only queries that find them are given privately. A sale paid from a customer's wallet at a shop's till pays the shop nothing today, which has its own record and a setting that ships off. A refund of a discounted counter sale gives back the price before the discount.

**Proof.** `TheSettlementOfADeliveryTest`, `AShopWithdrawsWhatItsCounterSaleWasPaidTest`, `ASummaryOfTheTransactionReportTotalsItsOwnColumnsTest` and `V3PosPaidAmountGuardTest`, on SQLite and on MariaDB 10.11.

### A rider's money is kept in each currency of the orders it came from, and an employee reaches it by that currency (`i:140`, `g:298`, `d:145`)

Taken on 2026-12-23 under the owner's delegation of 2026-12-20.

**What is decided.** What a rider earned, the cash they hold, what they asked for and what they were paid are kept per currency, under GCC-15 of the numbered table (balances and ledgers separate by store, company and currency) and section 3.7. The wallet row stays the platform's own money; `deliveryman_balances` holds every other currency, one row for a rider and a currency. `delivery_man_transactions` gains a nullable `currency_code`; a row that names none is the platform's own money. A hand-over and a withdrawal name one currency and move that one only. A rider belongs to no market, so an employee restricted to some markets is judged by the currency a request names: they need every market that sells in it, and a request that names none is refused.

**Refused, and why.** One figure in the operator's money, which adds dinars to riyals. Converting a dinar into a riyal to keep one wallet: the rider carries dinars. Guessing the market of a rider from an address or a last order: one rider serves several markets. Rewriting the balances of before: their split was never recorded.

**What changes.** No balance moves as it ships: `gcc.couriers.cash_is_kept_per_currency` and `gcc.staff.money_actions.scoped` are both off, and a test compares a rider's whole day (rows, answers, screens, files, pushes and statements) with a record made on the commit before. With the first on, screens, exports and answers show a line for each currency held; answers keep every field they had, which is the platform's own money, and gain `balances_by_currency`. With the second on, the rider and shop withdrawal lists, their exports, the views, the decisions and the hand-over follow the employee's markets, and the wallet's bonus rules are written only by an employee who is not restricted. An amount of ONE order on a rider's screen or file is always in that order's currency, whatever the settings.

**How to reverse it.** Settle first and switch after: collect the cash and decide the withdrawals of every balance in another currency, then set `GCC_COURIERS_CASH_IS_KEPT_PER_CURRENCY=false`. A balance left behind stays on its row and is shown nowhere until the setting is on again. The table and the column stay; the migration refuses to be rolled back while either names a currency.

**What stays open.** Both settings are switched off. The rider's own app is not in the three repositories: until it names a currency, a request it sends means the platform's own money. Changing the platform's default currency later changes which currency the old wallet row is read as, and no tool converts it.

**Proof.** `ARidersMoneyIsKeptInEachCurrencyTest`, `ARidersOneWalletIsWhatItWasTest`, `ARidersDinarsConcurrencyTest`, `ARidersMoneyInEachCurrencyMigrationTest`, `StaffMoneyActionsTest` and, in the seller app, `a_riders_money_in_each_currency_test.dart`.

### A refund gives back what each payment took, an edit's return included, and only once (`d:241`, `d:238`)

Taken on 2026-12-23 under the owner's delegation of 2026-12-20, from the owner's rule that a refund follows the original payment with no loss and no
duplication. It answers how `d:238` and `d:241` are to be met: an order edit's return IS a refund.

**What is decided.** With `gcc.storefronts.refunds.from_original_payment` and `gcc.storefronts.payment_accounts.enabled` both on, the refund desk, the
return of an order edit on both panels and a cancellation give back the share of the money that was TAKEN, in its own currency and decimals, whatever
the rate or the settings are today: 40 of 100 paid as 375.00 riyals give 150.00 back. What a payment covered is written when it is taken, whatever the
settings (`order_payment_shares`), and what each return took out of it beside it (`order_payment_returns`), so an edited order and an order paid twice
are answered as well. The oldest payment gives back first. A payment in the currency of a market that keeps its own account is credited there exactly;
where the wallet cannot hold the currency it keeps the figure it had, and what is owed is recorded in the currency it was paid in. A credit the wallet
refuses takes the whole decision back.

Money that a gateway sends and money that a person records are one give-back, counted once, whichever comes first and in parts too. A refund recorded
as digitally paid comes out of gateway payments only, and one for more than they hold is refused with the amount they can send. Money the gateway sent
that names no refund is first recorded for what it was, and money that names a request waits for that request.

**Refused, and why.** Converting the stored amount at the rate of the day: the customer receives more or less than was paid. Working out later what a
payment covered: an edit has changed the order since. Filling the record in for old orders: the rate of that day cannot be proved. Newest payment
first, or a part of each: nothing is gained and a wallet debit cannot be sent by a gateway. Any conversion of one currency into another, and any sum of
two. Crediting the rest of a digital refund to the wallet unasked: it may be a bank transfer already made.

**What changes.** Two tables, and one row for each payment of an order. No figure changes while the settings are off, which a test holds against the
figures of before. With them on, two refusals can be read on the refund desk and on both order pages.

**How to reverse it.** `GCC_REFUND_FROM_ORIGINAL_PAYMENT=false`. The rows stay; the migrations refuse to be rolled back while there are any.

**What stays open.** Both settings are switched off. An order paid before the record existed is answered from the one payment it names, and the return
of an edit of one keeps the figure of the day. A return really given in cash beside a smaller gateway refund of the same order that names nothing
cannot be told apart from one give-back. The gateway's own screen counts two decimals until `gcc.refunds.gateway_refunds_in_the_currencys_minor_unit` is on. Payments in
Bahraini dinars and Omani rials, and the answers of real gateways, are not exercised.

**Proof.** `ARefundReturnsExactlyTheAmountPaidTest`, `WhatAPaymentCoveredIsRecordedOnceTest`, `RefundGivesBackTheOriginalPaymentTest` and
`RefundConcurrencyTest`, on SQLite and on MariaDB 10.11.

### A shop's books follow an edited order, a refund gives the commission back, and a till sale paid from a wallet is owed to its shop (`e:257`, `e:395`)

Taken on 2026-12-23 under the owner's delegation of 2026-12-20. Three rules, each behind a setting of its own.

**What is decided.**

1. `gcc.ledgers.follows_an_edit`: an edit that is saved writes the difference between what a line is worth now and what is recorded of it, as an earning
   entry and a commission entry of its own, in the currency and company of the sale, inside the edit's transaction and once per edit. The recorded
   commission moves with it, and `order_item_commission_edits` keeps the figure before and after. The entries mature with their sale.
2. `gcc.refunds.the_shop_gets_the_commission_back`: a refund paid at the admin desk gives the shop's wallet back its own line's part of the commission
   the order was charged, and takes the same off the platform's. The refund that returns the last of the money gives back all that is left, so a sale
   refunded whole leaves the wallet where it was. The refund of a line sold with a coupon the shop bears takes the whole line off the ledger; a discount
   the platform bears was paid to the shop and stays with it.
3. `gcc.pos.a_wallet_sale_is_owed_to_the_shop`: the till writes what a website order paid in advance writes, a transaction on hold and the same amount in
   the platform's pending money. It is settled at delivery, or at once for an instant sale in the seller app. A cancellation closes the row and takes
   back from the shop what it was paid. The shop is credited no more than left the customer's wallet.

**Refused, and why.** Rewriting entries already written, because the ledger only grows. A second commission record for a line, because every reader
expects one. Restating past orders the day a setting is turned on. Making up for refunds paid while the second setting was off: their part stays with the
platform. Paying commission on cash the shop collected itself: it is only counted back. Paying past till sales automatically:
`php artisan pos:wallet-sales-owed` lists them and writes nothing. A commission on a till sale: no till charges one.

**What changes.** With all three off, no row of a sale, a refund or a wallet sale at a till differs from the rows of before, which fixtures recorded before
the change hold. Corrected without a setting, because they are arithmetic: the refund of a till sale that never paid its shop is
the platform's to bear and is recorded so; a line of a counter sale with a cashier's discount gives back its share of
what was paid; the refund paper adds all its refunds and not its first page; points are compared with points; a courier's pay is its own figure over long
periods; the vendor's refund page takes the line's share of the referral discount.

**How to reverse it.** `GCC_LEDGER_FOLLOWS_AN_EDIT`, `GCC_REFUND_GIVES_THE_COMMISSION_BACK` and `GCC_POS_WALLET_SALE_IS_OWED_TO_THE_SHOP`, each `false`.
What was written stays and is settled. The two migrations refuse to be rolled back while they hold anything.

**What stays open.** All three are switched off. What becomes of the till sales already made and never paid to their shops is the owner's to say, and so is
whether such a sale should carry a commission. Between a sale and its last refund, the wallet and the ledger of a sale with a coupon still differ by the
coupon's effect on the lines still sold; they meet when it is refunded whole.

**Proof.** `TheLedgerFollowsAnEditTest`, `TheShopGetsTheCommissionOfARefundBackTest`, `AWalletSaleAtAShopsTillIsOwedToTheShopTest`,
`ACounterSaleGivesBackWhatItsCashierChargedTest`, `TheRefundDeskReadsItsOwnLineTest` and `TheBooksOfAnEditedSaleRaceTest`, on SQLite and on MariaDB 10.11.

### Each person of a shop is alerted on a device of their own, and only of what they may read (`k:391`)

Taken on 2026-12-23 under the owner's delegation of 2026-12-20. The criterion offers two ways: staff devices with push tokens of their own, or the
owner's acceptance that only the account holder's device is registered. Nobody has recorded that acceptance, so the first way is built.

**What is decided.** With `gcc.seller.staff_phones` on, one row of `seller_devices` is one phone or browser, found by the hash of its push token under a
unique key, with the token encrypted. A phone that signs in as somebody else moves to that person. Every sender to a shop asks one reader
(`App\Services\Notification\SellerPhones`), which asks each person's role and markets as the push is written, so a role that was narrowed, a market
that was taken away and a member who was switched off each silence a phone at once. Signing out, a new password and the closing of the shop drop the
devices they concern. The shop's own column goes on being written and is never emptied.

**Refused, and why.** Registering the owner alone for good: the person who prepares the order stays unalerted, and accepting that is the owner's to do. A
token column on `seller_staff`: one person may hold two devices, and a phone that changes hands would ring twice.

**What changes.** Off, no push and no query differs from before, which a recording of 14 pushes and 174 queries holds. On, staff devices ring for what
their role and markets allow; order, chat, product and payout alerts also reach the owner's browser; a request to restock is told to the shop for the
first time; a shop that is not approved, and a market its grant does not hold, ring nobody, the owner included.

**How to reverse it.** `GCC_SELLER_STAFF_PHONES=false`: the shop's row still names the owner's phone and rings as before. Empty `seller_devices` before
turning it on again and before rolling the migration back, because whoever signs out while it is off is not noticed.

**What stays open.** It is switched off and needs its migration first. No push was sent to the real push service and no real phone was tried.

**Proof.** `EachPersonOfAShopHasTheirOwnPhoneTest`, `TheShopHasOnePhoneUntilTheSettingIsOnTest`, `EachPersonsBrowserIsTheirOwnTest` and
`OnlyOneReaderAnswersTheShopsPhonesTest`, on SQLite and on MariaDB 10.11.

### An order paid later is refunded and cancelled through its provider, by the platform's refund desk, and never into a wallet (`d:467`, `d:468`)

Taken on 2026-12-23 under the owner's delegation of 2026-12-20. It finishes what the record of 2026-12-22 on paying later left open. The customer owes the
provider and not the shop, so money put in their wallet is money they still owe.

**What is decided.** (1) The platform's refund desk asks the provider before it writes anything. Done, it records the refund as paid digitally. Refused or
unanswered, it shows the provider's words and records nothing, and the next press finds the same question instead of asking a second one. (2) No other way
of paying is taken for such an order at that desk, and the return of an edited order is not put in the wallet: the difference goes back with the refund form
of the order's page. (3) A shop decides on the return and does not call its money sent, from the panel or from either seller API. (4) Whoever cancels the
order, its promise is given up as soon as the cancellation is stored, and no wallet is credited. A provider that cannot be reached holds up nobody's
cancellation: the sweep asks again. (5) A refund on the order's page and on the page of waiting promises asks for the password again and, above the shop's
amount, for a second person, counted together with what the refund desk gave back.

**Refused, and why.** Letting the shop send the money back: it leaves the platform's account at the provider, and the shop's share is settled between the two
afterwards. Recording first and asking the provider later: a refusal would leave a refund written down that nobody received. Undoing a cancellation the
provider did not confirm: the parcel is not sent either way.

**What changes.** With paying later switched off, as it ships, nothing: no promise is read and every door does what it did.

**How to reverse it.** `GCC_BNPL_MODE=off`, once the sweep reports nothing in flight. There is no migration.

**What stays open.** Paying later is switched off, and no provider was asked: the provider, the markets and the merchant account are the owner's to name
(Q-09, Q-33). Whether a seller may ever decide such a refund is built as no, and is the owner's to change.

> **2026-12-24:** both providers have their adapter, and a refund and a cancellation reach each in its own words. Neither was asked for real.

**Proof.** `ARefundOfAnOrderPaidLaterGoesThroughItsProviderTest` and `ARefundOfAPromiseWaitsForASecondPersonTest`, over the real routes, on SQLite and on
MariaDB 10.11, against a double of a provider.

### A payout is drawn from one company's balance, and a settlement takes off what a payout already took (`e:415`)

Taken on 2026-12-23 under the owner's delegation of 2026-12-20. That a seller's money is kept by seller, legal entity and currency was decided on
2026-11-12 (this file, decision 6). What a payout draws on when there are two balances was recorded nowhere, and the switch could not be turned on without it.

**What is decided.** (1) With `gcc.ledgers.keyed_by_entity_and_currency` on, a payout is drawn from ONE balance. A seller of one is asked nothing. A
seller of more names it, takes no more than it holds, and is told each of them when they name none. The reservation, its release, a failed transfer and a
re-issue stay in that balance, and nothing is converted between two. (2) An entry in the platform's own currency that names no company is read with the
default store's company; in any other currency it stays a balance of its own until a person has looked at it. (3) A payout belongs to the country of the
company that pays it, for the audit line and for an employee restricted to a country. (4) The withdrawal of the old wallet is closed to a seller of more
than one balance: it can be denied and not approved. (5) The amount above which a second person approves a payout, and the smallest payout, are figures of
the platform's own currency. A payout in another currency is always put before the second person where such an amount is set.

**Refused, and why.** Drawing on the total, which adds two currencies into one number. Refusing every payout of a seller of two markets, which holds back
their own money. Reading every entry without a company as the default store's: dinars would be booked to the Saudi company. Converting the limit at a rate
of the day: whether a second person is asked would change with the rate.

**What changes.** With the switch off, as it ships, which money a payout draws on is what it was. Three faults are corrected without a setting, because the
same money could leave twice: a settlement takes off what a payout has taken or holds, and what an old withdrawal paid; money that came back from a
failed transfer is not settled as a new sale; and the payouts and settlements of one seller wait for each other. A settlement that has nothing left to
pay after that is not drawn. The figure of what is waiting to be settled, on the page and in the dry run, is what the run would draw.

**How to reverse it.** `GCC_LEDGER_KEYED_BY_ENTITY_AND_CURRENCY=false`; no figure is rewritten. The migration that names the company on settlements and payout
requests refuses to be rolled back while a row names one.

**What stays open.** The switch is switched off. Before it is turned on, an operator runs the migrations and `php artisan gcc:ledger:chains`, which writes
nothing, and settles what it lists. The first settlement after this change takes off the payouts made before it, so whoever approves it reads it first;
what was already paid twice on the live platform, if anything was, is the owner's to look for and to recover. A payout once labelled in riyals over an
account of dinars alone is listed by the command and is not taken off a settlement drawn in one currency.

**Proof.** `APayoutIsDrawnFromOneBalanceTest`, `APayoutIsAskedForByNameTest`, `ASettlementTakesOffWhatAPayoutTookTest`,
`AnAccountIsPaidOutInTheMoneyItIsInTest`, `StaffMoneyActionsTest` and, with several processes on MariaDB 10.11, `TwoPayoutsOfOneShopAtOnceTest`.

### A shop is paid into the account of the market it earned in, and whoever holds that market looks after it (`k:451`)

Taken on 2026-12-23 under the owner's delegation of 2026-12-20. It is the payout half of G1-13; the gateway half is a record of its own, taken under the same delegation (`g:342`).

**What is decided.** With `gcc.seller.accounts_per_market` on, an account to be paid into, and a paper a shop proves itself with, MAY name one country. A
payout is sent to the account in use of the country whose company pays it, else to the general account, else to the bank details on the shop's own
record. It keeps that account as it stood when it was asked for, and the screen it is paid from shows it. A change of one country's account holds up that
country's payouts alone; a change of the general one holds up them all. The papers of a country, with those that name none, decide its payouts. The gate
over the whole shop stays as it is; beside it, whoever holds a country may look after a row that names it, and a row of a country they do not hold is not
there for them.

**Refused, and why.** One account for all six countries for good: each country's company pays from its own bank. A country on every row: it would rewrite
live rows and make a shop of one country choose. Opening the general account to somebody who holds one country: it is every country's. A country on the
old withdrawal's own table: that withdrawal knows one wallet and is closed to a shop of two balances (`e:415`).

**What changes.** With the setting off, as it ships, or before its migration has run, no query, answer or row differs. On, the browser panel refuses what the
seller app already refused: the team, the shop's own bank details and the general account, to somebody who holds some of the markets. A payout and a
change of account wait for each other, and the payout asks again after its wait. A country's money that leaves the general account for one of its own
waits as after any other change. One fault is corrected without a setting: naming another shop's account as the default in the browser left the shop
with no default at all.

**How to reverse it.** `GCC_SELLER_ACCOUNTS_PER_MARKET=false`: rows that name a country are read as every market's again, so look first at which account each
shop has in use, because it may have one per country. The migration refuses to be rolled back while a row names one.

**What stays open.** It is switched off and needs its migration first. For a shop of two markets it tells payouts apart only with
`gcc.ledgers.keyed_by_entity_and_currency` on. The seller app offers the choice in its next build.

**Proof.** `AShopIsPaidIntoTheAccountOfTheMarketItEarnedInTest`, on SQLite and on MariaDB 10.11, through the real routes of the app and of the browser.

### An order earns the points its lines record, the same number whichever channel delivers it (`e:352`, `e:353`)

Taken on 2026-12-23 under the owner's delegation of 2026-12-20. Two of the reserved money rules of D18: who earns, and how many.

**What is decided.** (1) Under `gcc.loyalty.when_a_delivery_earns_points=one_rule` the admin panel, the vendor panel, the seller APIs and the courier's app
ask the same conditions, the admin panel's, and credit the same number, counted once from the order's exact money. (2) Under
`gcc.loyalty.points_are_recorded_on_the_lines` an order's points are counted when it is placed and again after an edit, and shared over its lines in whole
points by the size of their goods, so that the lines add up to the order. The delivery credits what the lines record, once; a refund takes back what
its line recorded. (3) What a customer was given is read from the points ledger and not from the mark on a line, because three channels never set that mark.

**Refused, and why.** Keeping the two roundings: an order of 99.996 at 10% would go on earning 9 points at a panel and 10 through the seller app. Asking for
the wallet to be on: points are not wallet money. Asking the refund to count the points again: a rate changed since the sale would take back what was
never given. Rewriting the lines of old orders: that is a write to live rows, and an old order is read correctly without it.

**What changes.** As both settings ship, nothing: each channel keeps its own answer to the digit, and the courier's app credits nobody. That is a fault with
a price: an order of 300 and 100 at 10% gives 40 points, and refunding all of it takes back 25. With the second setting on it gives 40 and takes back 40.

**How to reverse it.** `GCC_WHEN_A_DELIVERY_EARNS_POINTS=as_each_channel_does_today` and `GCC_LOYALTY_POINTS_ON_THE_LINES=false`. No balance is
rewritten either way, and an order credited under one setting is not credited again under the other.

**What stays open.** Both are switched off. Points kept by customers who were refunded before the setting are not taken back by it.

**Proof.** `ADeliveryEarnsUnderOneRuleTest`, `TheLinesRecordWhatAnOrderEarnsTest`, `AnOrdersPointsFromItsCheckoutToItsRefundTest` and, with several
processes on MariaDB 10.11, `LoyaltyConcurrencyTest`.

### A refund goes ahead when the customer has already used the points (`e:351`)

Taken on 2026-12-23 under the owner's delegation of 2026-12-20. It completes financial decision 5 and does not reopen it: the option stays `clamp_to_zero`.

**What is decided.** While `clamp_to_zero` is in force, no door refuses a refund because the customer holds fewer points than the line took: neither where the customer
asks for it (website and app) nor where the staff settle it (admin panel, vendor panel, seller APIs v2 and v3). The refund takes the points that are
there and pays the money.

**Refused, and why.** Leaving the refusals in front of the rule: the clamp could never act, and a customer owed money was held to points they had used.
Lifting the staff's alone: only a customer can ask for a refund, so the one who had used the points would still have got none.

**What changes.** As the setting ships (`allow_as_today`), nothing.

**How to reverse it.** `GCC_REFUND_POINTS_BELOW_ZERO=allow_as_today`.

**What stays open.** It is switched off.

**Proof.** `ARefundTakesWhatPointsThereAreTest`, through the real routes of all six.

### A market earns and converts points once it has adopted a programme (E-02, carried out)

This carries out E-02 of 2026-11-24, which stands in the table above, and decides nothing new.

**What is decided.** Outside the default storefront's country, the status of the loyalty programme is what an operator set for that market, and `0` until they
do. `php artisan gcc:storefront:money KW loyalty_point_status 1` adopts it for Kuwait. A rate or a minimum the market does not name is the platform's.

**Refused, and why.** A switch that ships off: these are the owner's words, and a switch would leave the shipped code doing what they refuse. Asking after the
market's currency: a market whose currency switch is off has not adopted a programme either.

**What changes.** Nothing for Saudi Arabia, nor while storefronts are off. A new market that says nothing no longer earns or converts points at the Saudi rates.

**How to reverse it.** Adopt the programme for the market, with the command above.

**What stays open.** Which markets run a programme, and at what figures, is the owner's.

**Proof.** `MarketLoyaltyProgrammeTest`, `LoyaltyRateOnTheConfigAnswerTest`, `AnOrdersPointsFromItsCheckoutToItsRefundTest`.

### Each store counts its own coupon uses and its own first order (Q-04, `i:332`)

Taken on 2026-12-23 under the owner's delegation of 2026-12-20. It carries out GCC-17, whose words are "each store has its own amounts, currency, limits, eligible
items and redemption", and decides how the count is taken.

**What is decided.** Where the coupon limits are on (`gcc.coupons.limits.enabled`), a customer's uses of a coupon and their first order are counted in the store
they buy in. The setting that chose between that and a count over every store is gone. A sale at a till is a use too, in the store of its goods. Uses from
before the switch are read from the orders themselves.

**Refused, and why.** Keeping a second setting for the count: GCC-17 has answered the question, and a setting would leave the refused answer one line away.
Counting one customer over the six stores: a coupon of one store would then be spent by a purchase in another, in another currency.

**What changes.** As the limits ship, off, nothing. On, a customer may use a welcome coupon once in each country, which is the price of a rule of each store's own.

**How to reverse it.** `GCC_COUPON_LIMITS=false`: no cap, no budget and no count per store is read.

**What stays open.** It is switched off. A total cap or a budget counts the uses of before only after an operator runs
`php artisan coupons:record-past-uses --write`. An order that recorded no country is read as the default store's, which is right only while that store is Saudi
Arabia's: run `gcc:storefront:backfill-saudi` before ever changing it.

**Proof.** `CouponCapAndBudgetTest`, `CouponGrantIsAtomicTest`, `TheTwoTillsTakeACouponAlikeTest`, `TheSellerAppsTillTakesTheShopsOwnCouponTest` and, with several
processes, `CouponGrantConcurrencyTest`.

### A campaign names the coupons of its markets and owns no money (`i:357`)

Taken on 2026-12-23 under the owner's delegation of 2026-12-20. It answers what a campaign's budget caps and who may raise it.

**What is decided.** A campaign has no budget and no figure of its own. For each market it runs in it names coupons that exist, and the amounts, the currency, the
limits, the items and the budget are the coupon's, paid by whoever that coupon says pays. Whoever may edit the coupon may raise its budget. A coupon a campaign
names redeems only while such a campaign is live in that coupon's market: on the website, in the app and at the three tills. Naming one needs the permission of
the campaigns and that of the coupons, in that market. A campaign that is deleted leaves its coupons closed until another campaign names them.

**Refused, and why.** A budget of the whole campaign: it would add six currencies into one number, which the owner forbids. A second set of amounts on the
campaign: one coupon would then have two figures. Opening the coupons of a deleted campaign: a discount meant for a week would outlive it, unseen.

**What changes.** As the setting ships, nothing: no campaign has a coupon and no coupon asks for a campaign.

**How to reverse it.** `GCC_CAMPAIGN_COUPONS=false`. Each linked coupon is then an ordinary coupon again and redeems by its own dates, so pause first those
that should not.

**What stays open.** It is switched off, and needs its migration. The one active flash deal for the platform is not touched.

**Proof.** `CampaignCouponPerMarketTest`, through the real screen, apply route and checkout of two markets, and the tests of the three tills.

### A shop's coupon screens hold the coupons it made and pays for (`i:261`)

Taken on 2026-12-23 under the owner's delegation of 2026-12-20. It answers whether the platform's coupon for every shop is a shop's "own".

**What is decided.** No. A coupon is a shop's own when the shop made it, it still names the shop, and the shop pays for it. Under
`gcc.seller.sees_only_its_own_coupons` the panel and the seller app list, search, export, open, edit, switch and delete those and no other. The platform's coupons
that apply to the shop stand apart, to be read, each with who pays for its discount.

**Refused, and why.** Hiding the platform's coupons: the shop pays for some of them and has to be able to see it. Leaving a shop able to delete one an
administrator sent to every shop: one shop would end it for all.

**What changes.** As the setting ships, nothing.

**How to reverse it.** `GCC_SELLER_OWN_COUPONS_ONLY=false`.

**What stays open.** It is switched off, and stays so until the seller app that knows the second list is released: an older build shows its shop no platform coupon.

**Proof.** `AShopsCouponScreensHoldItsOwnCouponsTest`, for the owner of a shop and for a member of its staff; in the seller app `platform_coupons_test.dart`.

### A shop makes no first-order coupon (`i:282`)

Taken on 2026-12-23 under the owner's delegation of 2026-12-20.

**What is decided.** The vendor panel and the seller API accept from a shop the two types their forms offer, a discount on a purchase and free delivery, and
refuse any other.

**Refused, and why.** Teaching the two surfaces to store a first-order coupon: a first order is one in the whole store, so a shop would be paying for a customer
who is new to the platform and not to it. Leaving it as it was: a request made by hand stored one with no discount, or with the figure of the type before it.

**What changes.** Nothing on any screen. It is a correction of what a hand-made request stored, so it has no setting.

**How to reverse it.** Add the type to `CouponService::TYPES_A_SHOP_MAY_MAKE`, and store its discount on both surfaces.

**What stays open.** First-order coupons that shops already hold are read, redeemed, switched and deleted as before.

**Proof.** `EveryCouponWriterJudgesItsFiguresTest`, `AFirstOrderCouponIsEveryonesOnEverySurfaceTest`.

### A seller's markets hold at every door: the old API, keys, rules, endpoints and acts on the whole shop (`k:206`, `k:207`)

Taken on 2026-12-23 under the owner's delegation of 2026-12-20. It carries out GCC-14 for sellers and answers item 4 of the register's open list for the old API.

**What is decided.** Where sellers' markets are read (`gcc.seller.market_scopes`):

- `api/v2/seller` is closed to a shop that is limited to some markets. Its handlers know no market. Signing in and registering stay open.
- One thing for the whole shop, such as its name, a holiday, the price floor, an endpoint or a withdrawal from the one wallet, is for whoever holds every
  market the shop does. The owner of a shop with one market holds them all.
- A key works in the markets of whoever issued it, as they stand on the day it is used. A rule works in those of its author, whoever's clock runs it.
- A shop's endpoint is told nothing of a market the shop is not granted.
- A request that names two markets, one in its header and one in its field, is asked about both.

**Refused, and why.** Narrowing each of the 58 old routes: no app we ship calls them, and each is a second place to forget. Deleting them: whether something still
calls them is a question for a server's log. Putting whole-shop acts behind the gate for every market of the PLATFORM: the owner of a shop in one country could
not close for a holiday. A key with markets of its own: two answers to one question.

**What changes.** As the setting ships, nothing. On, only a shop or a person who has been given some markets and not all of them is refused anything.

**How to reverse it.** `GCC_SELLER_MARKET_SCOPES=false`. While `gcc.seller.off_is_one_market` is on, a stored grant still limits the old API: turning a switch
off opens no market.

**What stays open.** It is switched off. The profiles of couriers, their contacts, the chat and brand claims name no market and stay the shop's.

**Proof.** `EveryRouteOfTheSellerApiAsksWhoseMarketTest`, `WritesFoundByTheShopAloneTest`, `TheLegacySellerApiIsOutsideTheMarketGateTest`.

### The markets of a seller are given and taken back by two commands on the server (`k:206`, `k:208`)

Taken on 2026-12-23 under the owner's delegation of 2026-12-20. Until now a grant was a row typed into the database.

**What is decided.** `gcc:seller-market:assign` and `gcc:seller-market:revoke` write the markets of a shop, or of one of its staff with the role they hold in each.
Both only report until `--write`, ask for an administrator and a reason, and leave one line in the audit trail in the same transaction. A person is given only
markets the shop has. Taking back the last market would leave the shop unlimited, so only `--all` does it, and the line says that it widens.

**Refused, and why.** A screen in the panel: it would be a way to widen a seller's reach from a stolen session, and the platform's own staff are given their
countries by command for the same reason. A screen for the shop's owner: what a shop may sell in is not the shop's to decide.

**What changes.** Nothing until somebody runs one.

**How to reverse it.** Run the other command. The trail keeps both lines.

**What stays open.** Give the shops their markets before the setting is switched on: a shop with none is unlimited.

**Proof.** `TheMarketsOfASellerAreGivenOnTheServerTest`, from the command to what the seller API then answers, one person with a role in each of two markets
included.

### A figure over a shop is, for somebody who holds some of its markets, the figure of those markets (`k:206`)

Taken on 2026-12-23 under the owner's delegation of 2026-12-20. It ends the question `k:206` was left with: what a number about "the shop" means to a person who may
see one of its markets.

**What is decided.** Where sellers' markets are read, every count, sum, list and report of the seller API is of the markets the caller holds.

- A line of the shop's account that comes from an order is of that order's market. Any other line is of the country of the company it names, else of the currency it
  names. A line that names neither is the default store's, and is read by whoever holds that country.
- A figure that cannot be split, such as the one wallet of the shop or of a rider, is withheld (null), not guessed, from whoever does not hold every market of the shop.
- Figures of two currencies are never added. Where one total is asked for, the answer is empty and says why.
- Taking cash from a rider and paying one move the rider's one wallet, so they need every market of the shop, in the browser too. With riders' cash kept per
  currency, they need a market of that currency.

**Refused, and why.** Leaving the figures whole: a Saudi clerk would read the Emirati turnover one screen away from the orders they are refused. Splitting the one
wallet by estimate: nothing records what part of it each market earned. Letting an owner who was given one market of two read every line because "the shop is
theirs": the grant is about the shop, and the lines of the market it lost are what it stopped seeing.

**What changes.** As the setting ships, nothing. On, somebody given some markets sees smaller figures than the owner of all of them, and an empty wallet.

**How to reverse it.** `GCC_SELLER_MARKET_SCOPES=false`, or give the person every market of the shop.

**What stays open.** It is switched off. The seller app shows a withheld wallet as zero until a build says that it is withheld. Chats, emergency contacts, the
shop's notifications, its warehouses, its papers' status and a rider's profile name no market and stay the shop's.

**Proof.** `TheFiguresOfAShopAreReadByMarketTest` checks each figure for a member of the staff of each market and for the owner, against amounts worked out by hand.
`TheSellerApiNarrowsEveryProductReadToTheGrantedMarketsTest` fails on a new read that asks nobody.

### An independent legal review names the texts it read, and a version none names is not published (`i:590`)

Taken on 2026-12-23 under the owner's delegation of 2026-12-20.

**What is decided.** With `gcc.storefronts.legal.review_names_the_texts` on, the record of a review lists the exact versions the reviewer read, and a later version is
published only when a review names it. A text already in force stays in force.

**Refused, and why.** Letting a new version withdraw the review of the country: a corrected comma would close a market until a lawyer answered. Leaving the review as a
word about the country as a whole: nobody could say which text the lawyer had read.

**What changes.** As it ships, nothing. On, publishing a version no review names is refused and says so.

**How to reverse it.** `GCC_STOREFRONT_LEGAL_REVIEW_NAMES_THE_TEXTS=false`.

**What stays open.** It is switched off, and no review is recorded for any country. Only a lawyer of that country can give one.

**Proof.** `StorefrontLegalReviewNamesTheTextsTest`, `StorefrontLegalReviewTest`, `StorefrontLegalPackCommandTest`.

### An address is looked up on the platform's own server, in both apps (R-106)

Taken on 2026-12-23 under the owner's delegation of 2026-12-20.

**What is decided.** Neither app hands an address to a map service itself. Both ask the platform's two address routes, and the platform decides which service answers.

**Refused, and why.** Keeping the seller app's direct search until the server has a map key: the address is a customer's, and it left without the platform knowing.

**What changes.** While the server has no map key, the pin of the seller app's address screen no longer moves by itself. The address is saved as before.

**How to reverse it.** Revert the change of `edit_address_screen.dart` in lavkooappseller.

**What stays open.** The map key of the server is the operator's. The tiles of the map are still drawn from a public map, which is told a place on the map and no address.

**Proof.** `an_address_is_looked_up_on_the_platforms_own_server_test.dart` in lavkooappseller and `no_screen_opens_the_health_records_test.dart` in lavkooapp.

### The help sentences that promised tax compliance are reworded, and none is tolerated by name (`i:588`)

Taken on 2026-12-23 under the owner's delegation of 2026-12-20. It carries out the owner's principle that no text claims a legal compliance no qualified reviewer gave.

**What is decided.** The four help sentences on the tax screens say what the field is for. The list of tolerated texts is gone.

**Refused, and why.** Keeping them because they speak of the shop and not of a country: a seller who follows them may believe the platform has checked.

**What changes.** Four sentences on the panels, for every country.

**How to reverse it.** Restore the four sentences and their entries in the scan. The scan then names them again.

**What stays open.** A text an operator typed into the database is not scanned.

**Proof.** `ComplianceClaimScanTest`, `ComplianceClaimPayloadsTest`.

### A refund on an invoiced order gets a credit note of the company that sold it, and it ships off (`i:859`)

Taken on 2026-12-23 under the owner's delegation of 2026-12-20.

**What is decided.** One note for each time money of an invoiced order is given back: a refund a desk marks paid, a cancellation that pays the wallet, a refund an
operator sends through the gateway alone. The notes are counted in a sequence of their own under the key of the company that sold the order. A note is issued once the
refund has committed and is printed on a page behind the invoice, on every copy of it. It states the amount in the money of the invoice.

**Refused, and why.** Drawing the notes from the sequence of the invoices: the owner has not chosen the form of either number, and two kinds of paper in one sequence
cannot be told apart later. Issuing the note inside the refund's own transaction: a lock on a company's series would then hold up its refunds, and a note that failed
would refuse a customer their money. Noting the return of an edit: the invoice of an edited order is printed again with the lower amounts, so the money would come off twice.

**What changes.** As it ships, nothing. With the switch on and a format given, an order whose invoice carries a number of its company has its notes behind it.

**How to reverse it.** `GCC_CREDIT_NOTES_ENABLED=false`. Notes already issued stay in their table and are not printed.

**What stays open.** It is switched off and has no format: the form of the number is the owner's. What tax a note must state, and whether the return of an edit needs one,
is a tax adviser's to say for each country (Q-11). A gateway refund of a payment for several orders names no single order and gets no note. Electronic invoicing is not
built for any country, because no adviser has recorded a rule for one.

> **2026-12-24:** a note reads `{series}-CN-{number:6}` unless `GCC_CREDIT_NOTES_FORMAT` says otherwise, by the owner's decision 1 on the invoices. It is still switched off, and the tax questions are still an adviser's.

**Proof.** `ARefundOfAnInvoicedOrderIsGivenACreditNoteTest`, `InvoiceSeriesNumberOnTheScreenTest`, `InvoiceNumberConcurrencyTest`, `ElectronicInvoicingWaitsForARecordedRuleTest`.

### The seven acts the plan names each have a second person in the panel, switched off (`l:333`)

Taken on 2026-12-23 under the owner's delegation of 2026-12-20.

**What is decided.** Four policies join the ones of `g:297`, each off as shipped: the accounts customers transfer money to, the pages of terms and policies every store
shares, a held order or shipment an operator sends on by hand, and the switches of the integrations (a payment method, the WhatsApp gateway, where files are kept, and
a sales channel with its permissions, its writes and its rehearsal). With a policy on, the first attempt changes nothing and the change waits for another administrator
of the same module and country. This is the web panel. Level 3 of the Super Admin application stays shut and none of this opens it.

**Refused, and why.** Building the seven acts in the Super Admin application: the owner authorised level 2 only. One policy for all seven: a shop that wants two people for
its bank accounts would then need two for every parcel. Letting a long page of terms through with its end cut off: the second person would approve words they were not
shown, so a text over 60,000 bytes is refused while the policy is on. Asking a second person for an act that only holds goods back: a hold is the safe side.

**What changes.** With every policy off, the forms of these acts ask for the password again where `GCC_ADMIN_STEP_UP` is on, and nothing else is different. The switch of an
offline payment method now stores the position that was sent and no longer turns over whatever is stored: the same form sent twice leaves it where the person put it.

**How to reverse it.** Each policy off. Nothing here needs a migration.

**What stays open.** They are switched off, and which of them to switch on is the owner's. The legal text of one country's store has no policy to switch, because it always
needed somebody who did not write it. The links to analytics and to social chat are not among the integrations that wait.

**Proof.** `TheSevenActsThatNeedTwoPeopleTest`, `ATransferAccountChangeWaitsForASecondPersonTest`, `APageOfPoliciesWaitsForASecondPersonTest`,
`AnOrderLetThroughWaitsForASecondPersonTest`, `AShipmentSentByHandWaitsForASecondPersonTest`, `AnIntegrationSwitchWaitsForASecondPersonTest`,
`EveryFormOfAGuardedAddressCarriesItsFieldsTest`.

### The app writes the riyal with two decimals, while a switch of the server is on (`b:75`, `j:109`)

*(The switch ships ON since 2026-12-26, by the owner's decision 1 (F-045), written at the end of this file.)* Taken on 2026-12-23 under the owner's delegation of 2026-12-20.

**What is decided.** The customer app writes a price with the decimals of the currency it prints. Five markets already name theirs. The default storefront shows the
platform's money, so its answer lists the decimals of every active currency by code while `GCC_STOREFRONT_APP_WRITES_DECIMALS` is on.

**Refused, and why.** Whole numbers for good: a price of 12.50 is read as 13 and paid as 12.50. Changing what every Saudi customer reads today with a release of the app:
the operator could not take it back.

**What changes.** As it ships, nothing. With the switch on, the app writes 12.50 where it wrote 13. No stored or charged amount moves.

**How to reverse it.** The switch off; no release of the app is needed.

**What stays open.** It is switched off. When to turn it on is the owner's, and it needs a build of the app that reads the field; an older build ignores it.

**Proof.** `EveryMarketsMoneyAnswerIsTheContractTheAppReadsTest`, and `every_market_writes_prices_with_its_own_decimals_test.dart` in the app.

### A legal receipt names the text the customer was shown, not the one in force when the order is made (`j:329`)

Taken on 2026-12-23 under the owner's delegation of 2026-12-20.

**What is decided.** A page that stands for a legal document names its type, version, storefront and language; an order sends them back; the server checks the version and
records it as what it is: in force, replaced, revoked or unknown. A page of the platform has no number, so its version is the hash of its words.

**Refused, and why.** Recording the version in force at the moment of the order: a customer who read version 2 would be on record for version 3. Refusing the order when the
version is old: that is a legal choice nobody has made. Taking a list another storefront's page named: it is dropped and written to the log.

**What changes.** As it ships, no receipt is written, because no document type asks for acceptance. The page of a storefront's own text names its version now. Four columns
join the receipts, and the document, its version and its hash may be empty, for a page of the platform has none.

**How to reverse it.** Leave `gcc.storefronts.legal.explicit_acceptance` empty. The migration rolls back only while no receipt names what was shown.

**What stays open.** It is switched off. Which documents need acceptance, and whether an order without it is refused, are the owner's and a lawyer's. No compliance is claimed.

**Proof.** `AnOrderOfTheAppNamesTheLegalTextsItsCustomerWasShownTest`, `TheWebsitesCheckoutSendsTheLegalTextsItShowsTest`, `ALegalReceiptCanNameTheTextThatWasShownTest`,
and `an_order_sends_back_the_legal_texts_it_showed_test.dart` in the app.

### A product goes to a channel with the type, category and brand of that channel's own list (`h:751`, `h:752`, `h:753`)

Taken on 2026-12-23 under the owner's delegation of 2026-12-20.

**What is decided.** A person has a channel's list of product types read for one account; it is kept until the next reading, with its age. Both screens choose from it, and
a type that is not on it is refused. The deepest of a product's categories that has an answer gives the type. A recorded brand is an id at Trendyol and a name at noon and
Amazon.

**Refused, and why.** Asking the channel each time a page opens: a page would wait for a marketplace, and spend the account's rate. Refusing every type until a list is
read: a channel that is down would stop the work. Guessing the nearest name: a product would be listed as something else.

**What changes.** As it ships, the lists and the mappings are not read. Four defects are corrected without a setting: a product created at Trendyol carries its category, and
a field of that name no longer replaces it; a second check asks for the same things as the first; and a mapping of an id that names no category or brand of ours is refused.

**How to reverse it.** `GCC_CHANNEL_TAXONOMY_MAPPING` off. The corrections are reversed by reverting them.

**What stays open.** It is switched off. The address of Trendyol's category tree and the search of Amazon's product types are not yet confirmed against their documentation;
an answer of another shape is reported as a list that could not be read. No list of a channel's markets is claimed to be verified (`h:483`).

**Proof.** `AProductLeavesWithTheChannelsOwnCategoryAndBrandTest`, `AdminChannelTaxonomyScreenTest`, `AdminSalesChannelsAccountsTest`.

### noon's items are found by the codes somebody names (`h:365`)

Taken on 2026-12-23 under the owner's delegation of 2026-12-20.

**What is decided.** noon lists no items and answers only about codes it is given. "noon listings are read" therefore means the listings of the codes somebody names: a file
from noon's seller portal, or our own products of the account's country. A code noon holds a price or a stock figure for becomes a row that waits for a person to link it.

**Refused, and why.** Handing our codes to the contract that lists a channel's items: after such a run every row noon did not name would be marked as gone. Calling a code
noon holds no price and no stock for "not listed": noon does not say that. Waiting for an operation noon does not document.

**What changes.** Nothing until a person runs `channels:find-listings` with `--ask`. It links nothing and sends no price and no stock.

**How to reverse it.** Stop running it, and ignore the rows.

**What stays open.** Only the seller's own file can name every item: our codes find only what we also sell. A live run needs a noon account's key. The
command is on no schedule.

**Proof.** `NoonListingsAreFoundByTheirCodesTest`.

### An Amazon seller has one account here for each country (`h:484`)

Taken on 2026-12-23 under the owner's delegation of 2026-12-20.

**What is decided.** One Amazon seller id that sells in two countries is two accounts here. Each holds one country's marketplaces, one currency and one company. In the
criterion, "account" is the seller's account at Amazon.

**Refused, and why.** A listing row for each marketplace inside one account: two currencies and two companies would share one set of books. Writing to the first
marketplace, as it ships: a Saudi price can go into the Emirati catalogue.

**What changes.** With the setting on, the creation form makes one account for each country it names, all of them or none, and no other way makes an account of two. An order
of a marketplace the account does not hold is refused, where it was confirmed in the one it did. An older account of two countries stays editable, and writes no price and no
stock until it is left with one. `channels:amazon-countries` does that for one account at a time. It refuses until every other country has an account of its own that is
proven and approved for as much, and while an order bought there is unfinished.

**How to reverse it.** `GCC_AMAZON_MARKETPLACE_OF_THE_WRITE` off. Accounts already made stay one for each country.

**What stays open.** It is switched off. Leaving an account with one country withdraws its connection result, its approvals and its permission to write, so nothing is
published from it until a person gives them again. Whether any live account holds two countries is not known here.

**Proof.** `AnAmazonSellerHasAnAccountInEachCountryTest`, `AmazonMarketplaceOfTheWriteTest`.

### The accounts of a country are switched over once they are proven (`e:28`, `e:48`, `e:377`, `e:438`, `j:426`)

Taken on 2026-12-23 under the owner's delegation of 2026-12-20. It completes option 2 of E-01.

**What is decided.** A country writes to its own accounts when three things hold: it is listed to read them, it is listed to write them, and
`wallet:prove-market-accounts` has found that they hold what its ledgers moved. A credit opens the account of a customer who has none there; a debit never does. The one
column goes on recording everything, and every country that is not listed reads it less what the listed ones hold. A credit made by hand names the country of its wallet. A
till and a payment that is due use the wallet of the country of the goods, and refuse the wallet where that country has none.

**Refused, and why.** Trusting the list alone: a country listed before its accounts are filled shows its customers nothing. Refusing the first credit of a new customer: a
paid top-up or a referral reward would be lost. Letting the unlisted countries read the whole column: a dinar would be spent as a riyal. Guessing Saudi Arabia for a row
nothing names: a guess in a money row is never corrected.

**What changes.** Nothing while no country is listed: the same figures and the same queries.

**How to reverse it.** Take the country out of both lists. The column kept the total, so nobody loses anything.

**What stays open.** Both lists ship empty, so all of it is switched off. Which country goes first is the owner's, after the rehearsal. Saudi Arabia goes last or never. A new
country is proven before its first sale.

**Proof.** `TheWalletOfOneCountryIsNoOthersTest`, `ProvingTheAccountsOfACountryTest`, `ReferralRewardMarketTest`, `AHandMadeCreditNamesTheCountryOfItsWalletTest`,
`MarketAccountConcurrencyTest`, `ABalanceIsReadThroughItsReaderTest`.

### Points are worth what the country's own rate says, in its own money (`e:49`, `e:119`, `j:427`)

Taken on 2026-12-23 under the owner's delegation of 2026-12-20.

**What is decided.** Where a country sells in money of its own, its rate counts points for one unit of that money. The website, the app and the wallet give one figure. A
points row names the money its points were counted against.

**Refused, and why.** Passing through the dollar, as financial decision 1 has it for the platform's money: a wallet kept in dinars has no dollar in it, and the website paid 6.51
dinars for points worth 2.

**What changes.** Nothing in Saudi Arabia: financial decision 1 stands there and is not executed. The answer of `/api/v1/config` gains one key, the exact rate, beside the
rounded one that older apps read.

**How to reverse it.** Close the country's programme (`gcc:storefront:money <CC> loyalty_point_status 0`). The column of the points rows stays.

**What stays open.** Each country's figures are the owner's. The platform's rate beside a country's own money is switched off with the storefront currency.

**Proof.** `TheLoyaltyDecisionReachesTheRealEndpointsTest`, `TheWalletOfOneCountryIsNoOthersTest`, `LoyaltyLedgerAttributionTest`.

### A country with money of its own gives no top-up bonus of the platform's

Taken on 2026-12-23 under the owner's delegation of 2026-12-20.

**What is decided.** The bonus rules of the panel are written in the platform's money. A top-up in a country that sells in money of its own gets none of them.

**Refused, and why.** Applying them as they stand: a bonus of ten riyals would be ten dinars. Converting them: a rounded promise nobody made.

**What changes.** Nothing where the platform's money is used.

**How to reverse it.** Give the rules a country and a currency, which is code to write.

**What stays open.** Whether such a country has a bonus of its own is the owner's. It is switched off with the storefront currency.

**Proof.** `MarketWritesToItsOwnAccountTest`.

### One market is opened and stopped from the panel, and a stopped one says so on the website (`a:62`, `a:430`)

Taken on 2026-12-23 under the owner's delegation of 2026-12-20.

**What is decided.** With the switch on, the lifecycle an operator writes in the panel decides whether a market can be reached. Every report and every queue worker follows it. A
market in maintenance answers its shop pages on the website with the maintenance page, as it already answered the apps, and that page offers the stores that are open.

**Refused, and why.** Closing the whole website of the market: a customer still needs their order, refund, payment and invoice, and a way to write to the shop. Sending the
visitor to another store without asking, which is what the redirect mode is for.

**What changes.** The maintenance page takes effect without a setting, because the panel already said that the market was closed. The default storefront cannot be put in
maintenance this way, so nothing changes in Saudi Arabia.

**How to reverse it.** Resume the market, or pause it in browse only, which shows it and sells nothing.

**What stays open.** Opening a market from the panel ships switched off (`GCC_LIFECYCLE_OPENS_A_MARKET`). Which market opens, and when, is the owner's.

**Proof.** `EveryMarketIsOpenedAndStoppedFromThePanelTest`, `StorefrontSalesRoutesTest`, `StorefrontStopContinuityTest`.

### One account owns each e-mail address and each phone number, by a unique key beside the accounts (`a:466`)

Taken on 2026-12-23 under the owner's delegation of 2026-12-20.

**What is decided.** The register of identities the platform has already, `customer_registration_claims`, holds one row for the address and one for the number of every account,
written in the transaction that writes the account. Its unique key refuses the second. The row moves when a customer changes either, and is given back when the account is closed
or deleted. Where two accounts share one already, the oldest owns it; the others keep working and are listed by id.

**Refused, and why.** A unique key on `users`: a live table that holds one duplicate cannot take it. Merging accounts by machine: it would join two people's money. Asking in each
path, as the forms do: two requests at one moment both read that nobody holds it, and four accounts were stored for one address in the test.

**What changes.** Nothing while the two switches are off. With one on, whoever is second is told that the identity is registered, and never whose it is. An order that is already
paid is filed under the account that is there. Changing an address asks the same question as opening an account.

**How to reverse it.** Turn the switches off. The rows stay and are not read; a row left behind by an account that has changed is taken over when they are on again.

**What stays open.** Both switches ship switched off (`GCC_CANONICAL_PHONE`, `GCC_CANONICAL_EMAIL`). Before either is turned on, somebody with the live database runs
`gcc:identity:duplicate-report`, `gcc:identity:backfill-canonical-phone --write` and `gcc:identity:claim-identities --write`, and settles the accounts they list.

**Proof.** `OneIdentityIsHeldByOneAccountTest`, `ASecondAccountForOneNumberIsRefusedOnEveryPathTest`, `TwoAccountsForOneIdentityAtOnceTest`, `AccountDeletionKeepsLedgerTest`.

### A staging shop is built from a checkout by one command, holds invented data only, and is thrown away (`m:332`, `m:334`, `m:335`)

Taken on 2026-12-23 under the owner's delegation of 2026-12-20.

**What is decided.** There is a staging shop, and it is code: `scripts/staging` builds it on any machine with Docker. A password stands in front of every address. Only the door has
a route out. Each start makes a key and passwords of its own. The door opens and the queue worker starts only when the outbound audit answers 0. The runbook of the release and its
rollback are walked by a tool that writes the log.

**Refused, and why.** A staging made by hand on a server: nobody could say later what it was. A copy of the real database on it: that copy has a machine of its own and is deleted
after use. A published image: it would hold the platform's bought code. Leaving the shop a way out and trusting its settings: one credential typed into the panel would then act.

**What changes.** Nothing in the shop and nothing on any server: the files are not in a release package. CI starts the door on every change of the code. The sentence of November that no
staging server will be built spoke of the pilot and now says so.

**How to reverse it.** `scripts/staging/stop.sh` deletes a staging with its data and its secrets. Deleting the directory and its CI job takes the rest away.

**What stays open.** The server, its name and who may reach it are the owner's, and somebody has to bring the platform's installation database and its Gateways add-on, which this
repository does not hold. Until then no whole staging shop has run.

**Proof.** The CI job `staging-door` (`scripts/staging/check-the-door.sh`), `AStagingShopIsClosedByConstructionTest`, `ReleaseRunbookRehearsalFollowsThePlanTest`,
`EveryPersonalColumnOfACopyIsAnsweredForTest`.

### A migration is rehearsed on a copy by a command that compares first, and can be made to wait for that (`m:860`, `m:997`, `m:998`)

Taken on 2026-12-23 under the owner's delegation of 2026-12-20.

**What is decided.** Each migration of this programme names the tables and columns it relies on, in a list that is made from the migrations. `gcc:migrations:rehearse` compares a copy with
that list and stops when something is missing; then it applies each one, takes it back and applies it again. A rehearsal that passed is one line in a file of the repository. Every
migration that runs through the application leaves an audit line.

**Refused, and why.** Migrating the whole copy with one `migrate`: it says that everything ran, and not which one cannot go back. A rehearsal that production could start: a rehearsal is
what comes before production. Writing the shop's figures into the record: the repository is public.

**What changes.** Two commands are new. A release is applied only with a reading of the server taken in the last day, because the server's engine and mode were asked for in
a document and never by the tool.

**How to reverse it.** Leave the setting off, and the panel and the package ask nothing about a rehearsal. The commands change nothing unless `--write` is given.

**What stays open.** That a migration has to be rehearsed before the panel or the package runs it ships switched off (`GCC_MIGRATIONS_ONLY_REHEARSED`), because no rehearsal has been
reported yet. Taking a structure-only file from the live server is the owner's to approve.

**Proof.** `TheMigrationsAreRehearsedOnACopyTest`, `AMigrationLeavesALineAndCanWaitForItsRehearsalTest`, `TheMigrationsFitThePilotServersShapeTest`, `OverlayDeploymentTest`.

### A warehouse of the platform belongs to one market, and a courier's city list can come from a file (`m:757`, `m:686`)

Taken on 2026-12-23 under the owner's delegation of 2026-12-20.

**What is decided.** The own warehouse of a market holds the products of that market and no other: it lists them, answers for them and is where their cost is kept. Each market's
warehouse is switched to the store's own stock by itself. A courier's list of cities for one country may be loaded from a file it gave, and every match that the list proposes waits for a
named person.

**Refused, and why.** Falling back to the default storefront's warehouse for a market that has none: Kuwaiti goods would be counted and costed in Saudi Arabia. Loading the good lines of a file
and skipping the wrong ones: half a list is a list nobody checked. Approving a match because the file has one city of that name: the one automatic approval stays with a list that was read
from the courier's own service.

**What changes.** With one storefront, nothing. With storefronts on, goods bought or sold for a market without a warehouse of its own have no place to be costed at until
`channels:inventory:ensure-market-locations` has made one; the purchase run names such a line `no_location`.

**How to reverse it.** Leave `SALES_CHANNELS_OWN_WAREHOUSE_PER_MARKET` off and storefronts off. A loaded list is stored under its country and is read by that country only; a match is rejected or
retired like any other.

**What stays open.** Units of the store's own stock are offered to no channel, because how they leave the store's stock is the owner's to say. The couriers of the five other countries are not
signed, so no real list exists. A courier without a screen of its own has its matches decided from the console. The market's own warehouse ships switched off.

**Proof.** `OwnWarehousePerMarketTest`, `SaleDocumentReaderLocationTest`, `PurchaseOrderLayersTest`, `ACouriersCityListIsLoadedForOneCountryTest`.

### An order that crosses a border names the tax it is really charged, and needs a carrier (`h:189`, `m:688`)

Taken on 2026-12-23 under the owner's delegation of 2026-12-20.

**What is decided.** Before payment, an order that crosses a border names the tax that is in its total: the name, the rate, the country and the company that charge it, and whether the prices
already hold it. The order keeps those words. A route may carry the reading of a named reviewer with its date; the reading confirms the rate that is charged or it counts as none. Three
modes, as for the duty: `off`; `declare`, which says when nobody has confirmed the tax; `strict`, which refuses such an order before payment. Goods that no carrier is named for do not leave
their country.

**Refused, and why.** Choosing the tax of the destination, or no tax on an export: that is a reading of the law (Q-11) and engineering has none to give. Showing what an entry says while the
total holds something else: a customer would be told a tax that nobody charged. An amount that names no country: that is what the page said until now.

**What changes.** Nothing while the switches are off. With cross-border selling on, goods without a carrier are refused at the checkout; and the notice of the duty is no longer drawn on a
basket that stays at home, which is a defect corrected without a switch.

**How to reverse it.** `GCC_CROSS_BORDER_TAX_MODE=off`. Orders that kept a name go on printing it. Naming a carrier on the product is what lets goods leave.

**What stays open.** The tax each route ought to carry, and the calculation that would charge another one, wait for a tax adviser. The naming ships switched off, with no route confirmed. When an
order is edited its tax is counted again under today's setup and the name it kept is not. The duty is one rate for a route: `products.hs_code` and `products.origin_country` are read by
nothing.

**Proof.** `AnOrderAcrossABorderNamesItsTaxTest`, `TheTaxOfACrossBorderOrderIsOnItsDocumentsTest`, `ShippingEligibilityTest`, `CheckoutCustomsQuoteTest`.

### An overdue till sale is shown and is written off through the server (`k:467`, `k:468`)

Taken on 2026-12-23 under the owner's delegation of 2026-12-20. It completes "Owner-register decision K-06/K-12", whose answer was two days, and then the store manager.

**What is decided.** The person who took a sale may take it off the device until it is overdue. An overdue sale, and one that another person took, leaves the device only through the
server: the owner writes it off, or somebody whose role holds `unsent_sales.write_off` in the market of the sale. A reason is asked for, and the audit line is written in the same
transaction or nothing is. An overdue sale is shown by the till before it has failed.

**Refused, and why.** Giving it to everybody who holds `orders.manage`: that is the cashier, the person the criterion is about. Letting the app decide by itself, or without a
connection: the shop would lose the only trace of money taken. Letting an integration key do it: a key is nobody, and whoever lets a sale go answers for it by name. Reading the key of
the sale without claiming it: the sale could be recorded the moment after it was written off.

**What changes.** While the setting is off, the server answers as it did and the app keeps its earlier rule. With it on, the role form offers one more permission, which no existing role
holds, and a cashier no longer removes the fresh sale of a colleague. Without a setting: the till counts the overdue sales and lists them.

**How to reverse it.** `GCC_SELLER_UNSENT_SALES_CAN_BE_WRITTEN_OFF=false`. A key that was claimed stays claimed: a sale that was written off is not recorded afterwards.

**What stays open.** It ships switched off, and it needs a build of the seller app that is not released. What the server records of the sale, its amount included, is what the phone says;
nothing can check a sale that never arrived. An app older than that build goes on removing fresh sales by itself.

**Proof.** `AnUnsentSaleIsWrittenOffByWhoTheShopLetsTest`, `ASaleTheShopWroteOffIsNeverRecordedTest`, `PosSaleIdempotencyConcurrencyTest` on MariaDB, and
`test/offline_sale_write_off_test.dart` in the seller app.

### The images a shop is asked for follow no theme (`k:413`, risk R-117)

Taken on 2026-12-23 under the owner's delegation of 2026-12-20.

**What is decided.** Which images the seller app asks a shop for, in what ratio and up to what size, stands in one table of the app and depends on no theme.

**Refused, and why.** Following the theme of the market: a shop sells in several markets and has one set of images. Keeping the one global theme as the judge: since each market has a
theme of its own, that value describes none of them. Deleting the two banners that are no longer asked for: a shop may have stored one, and the owner forbids removing earlier work.

**What changes.** Nothing that a seller sees. The server names no theme but `default`, and the table holds the answers that theme gave.

**How to reverse it.** `isAsked` is one word per image in `lib/utill/shop_image_rules.dart`, and a build.

**What stays open.** Registration and the shop form still ask for a different ratio of the same banner, 3:1 and 4:1. That was recorded earlier and is not touched here.

**Proof.** `test/shop_images` in the seller app.

### Every table has a written owner, and six settings tables name their market (`a:230`, A1-10)

Taken on 2026-12-23 under the owner's delegation of 2026-12-20. It settles the choice A1-10 left between two designs.

**What is decided.** The design the code already uses. A row that belongs to a market names it in a nullable `storefront_country`, and an empty one is the default storefront's; a ledger
row names the selling company; every other row reads its owner through its parent. Six settings tables of the first shop join them: offline payment methods, withdrawal methods, top-up
bonuses, delivery countries, delivery post codes and measuring scripts. `docs/gcc/table-ownership.json` holds an answer for every table the application touches, with its reason.

**Refused, and why.** A `storefront_id` on seven anchor tables, as Discovery 03 proposed: it rewrites live keys and would be a second owner beside the one the product row carries. A
column on `business_pages`: each market's legal text is owned by `storefront_legal_documents` already. Calling the blog `global`: there is something a market could want of its own, so the
register has a word, `shared`, for one row set kept for all by choice. Copying the Saudi rows to the other markets: a customer would send money to another company's bank.

**What changes.** With storefronts off, nothing. With them on, a market shows only its own bank account, bonus, delivery list and scripts, and none until an operator enters them. A bonus
is typed and given in the money of its market. A withdrawal is filed only against a method of the country whose company pays the shop. An employee kept to some markets sees and writes
those only.

**How to reverse it.** `GCC_STOREFRONTS_ENABLED=false` makes every row everybody's again. The migration rolls back once no row names a market, and refuses before that.

**What stays open.** It ships switched off, together with the storefronts. Each market's own methods, bonuses, delivery lists and scripts have to be entered before it opens. The panel's
till offers the delivery countries and post codes of every market its cashier may see, not only of the market being sold in. A finance reviewer has yet to read the owners written for
orders and ledgers.

**Proof.** `TableOwnershipTest`, `ASettingsRowOfAShopStaysInItsMarketTest`, `AWithdrawalNamesAMethodVendorsAreOfferedTest`.

### The six companies keep one folder and one backup until a lawyer answers (`m:1015`, M2-V5)

Taken on 2026-12-23 under the owner's delegation of 2026-12-20.

**What is decided.** The four capabilities are examined for each of the six markets now, and what is shared is written down as shared. Where the data of a company may stand is asked of a
lawyer of its country, as questions 14 to 16 of the review pack. Nothing here answers it.

**Refused, and why.** A folder for each company, offered by a setting that ships off: the database and the backup would still be one, so it separates the least of the three and would look
like an answer. The seller app also uploads a file before the product, and so the market, exists. Waiting for six opinions before examining anything: the doors of the files can be proved
without them.

**What changes.** Nothing that anybody sees. Three tests walk every market, and the lawyer's pack has three more questions and a page of what is kept where.

**How to reverse it.** Build the folder when an answer asks for one: a file is stored under a name in the database, so old files stay readable where they are.

**What stays open.** The answers of the lawyers. Putting back the books of one company alone: no script does it, and it needs that company's accountant.

**Proof.** `TheFilesOfEveryMarketTest`, `ThePanelStreamsAPaidFileOnlyToStaffOfItsMarketTest`, `EveryColumnAddedToTheInstallationsTablesRollsBackTest`,
`TheSixMarketsAuditNamesEveryMarketTest`.

### The places report 04 leaves out are supplied beside it (`m:1090`, M3-03)

Taken on 2026-12-23 under the owner's delegation of 2026-12-20.

**What is decided.** A finding of report 04 that names no file, no line or no tag gets them in the reuse register, keyed to its row. The report is not touched. VERIFIED means that the
line was opened at the commit the report names and shows what the finding says; where the finding rests on more than that, it is INFERRED and the register says on what.

**Refused, and why.** Writing into the report: it is another session's, and such a report is never overwritten. Waiting for its author's agreement: nobody can say when that session comes
back, and the code it read is in the history for anybody to open. Leaving the restricted annexes' row (`m:453`) out of the count, which the reviewers' register used to offer: the row stays,
and a sheet is ready for the person who will read them.

**What changes.** Documents only. The citation checker now also follows a path that begins with a dot.

**How to reverse it.** Remove the data file of the places and its section of the register.

**What stays open.** Whether each class is the right one is a reviewer's (`m:949`). The restricted annexes wait for a security reviewer the owner names.

**Proof.** `AuditCitationsResolveTest`, `EveryRowOfTheFeatureListCarriesOneReuseClassTest`, `TheReadingSheetOfTheRestrictedAnnexesNamesEveryIdTest`.

### The two apps are proved against a served world of the tests (`b:214`, `f:144`, `j:393`)

Taken on 2026-12-24 under the owner's delegation of 2026-12-20.

**What is decided.** A server that the apps can ask is made from what this repository has: the world a test builds in memory is copied into a file and served on 127.0.0.1, with a payment
provider of the tests beside it. Each app signs in, chooses a market, sells or buys there through its own client and its own classes, and the answers are the server's. CI runs both on every
change that is more than documentation, against the tip of the apps' work branch and against their `main` when that branch is gone; the commit it read is printed.

**Refused, and why.** Waiting for the installation's database file: it is in no ref, and the rows ask whether the two halves agree, not what the live shop holds. Answers written by hand in
the apps' tests: they agree with whoever wrote them. A staging host: nobody has one, and a test must not need one. A third party's action to install Flutter: the archive comes from its
publisher and is checked against a sum in the workflow.

**What changes.** Tests, two scripts and one CI job here. In the seller app, four product calls follow the address their client was given, which in a released build is the same address.

**How to reverse it.** Remove the job and the two scripts; nothing the platform serves depends on them.

**What stays open.** This is a computer and not a phone: the chooser's sheet, right-to-left, the browser inside the app and a restart are for a device run (`f:144`, `j:393`, `m:712`). A
change of an app can turn this repository's job red; that is what it is for.

**Proof.** `TheSellerAppsWorldIsServedTest`, `TheCustomerAppsWorldIsServedTest` and `test/served_world` of both apps.

### An emulated phone counts as the device of three proofs (`f:144`, `j:393`, `m:712`)

Taken on 2026-12-24 under the owner's delegation of 2026-12-20.

**What is decided.** Each app is walked through whole, from its own start, as a person walks through it. The customer moves from Saudi Arabia to the Emirates, signs in, buys on delivery and
by card and opens the app again. The seller signs in, puts a product on the till, moves to the Emirates, finds another till and other lists and opens the app again. One walk is written for each
app and run in two places: on a computer, with every change, and on an emulated Android phone, when a dispatch of CI asks for it. The run on the emulated phone is the "device" of these three rows.

**Refused, and why.** Waiting for a person with a phone: it needs a staging server that does not exist, proves one build once, and `j:393` itself says "a device or emulator". The emulated phone
on every change: building an app takes longer than all that it proves, and the computer's walk already runs there.

**What changes.** Both apps take the shop's address from the build, `SHOP_ADDRESS`, and a build that names none is the live shop's as before. The walks found faults that are corrected with them.
On the server: the storefront list names a language by the code the apps know it by; an address that binds no storefront, such as `/api/v1/config`, is answered for the storefront the
request names; a seller of two markets who chose one is shown that one on the low-stock, best-selling, restock and clearance lists too. In the apps: the first product of a session can be put on
the till, and the message that a product was added no longer stops a page.

**How to reverse it.** Remove the job `the-apps-on-a-phone`. The corrections stand by themselves.

**What stays open.** A phone in a person's hand is still wanted for the camera, for push messages and for an iPhone; none of the three rows names them. The switch of the storefronts in a
released app stays off until the owner opens a market, whatever this run answers.

**Proof.** `TheCustomerAppsWorldIsServedTest`, `TheSellerAppsWorldIsServedTest`, `StorefrontListApiTest`, `SellerMarketRowBoundTest`, and in the apps `test/served_world` and `integration_test`.

---

## 2026-12-24 — Owner decision: the fifteen that close the development («FINAL OWNER DECISIONS & DEVELOPMENT CLOSURE»)

The owner answered every question that still waited for him, in one message, and closed the stage of development with it. His words rule. Where a decision asked for code, its record follows
below with what was refused and how to undo it. Nothing here opens a country, touches the live server or its data, rotates a key, releases an app or opens level 3, and the owner says so himself
in the message's sixth part.

| # | What the owner decided | What it did |
|---|---|---|
| 1 | Invoices are numbered in a series of its own for each legal company, apart from the number of the order; the invoices of the past are kept, and the tax requirements of each country are heeded | Built, ships off: "Each company numbers its own invoices", below |
| 2 | Providers of deferred payment are supported for each country and each company by itself, and are switched on from the panel as the contract allows | Built, ships off: "A customer pays later", below |
| 3 | The amount, the currency and the confirmation of a deferred payment are checked before the order is accepted | The same record |
| 4 | A deferred payment is cancelled and refunded, in part and in whole, and no operation is carried out twice | The same record |
| 5 | The currency of the market and the currencies the gateway's account takes, with no automatic conversion to the dollar | Built and IN FORCE: "A payment is charged in the customer's currency", below. It answers financial decision 9 |
| 6 | The legal pages of today are kept as version 1, and each country has versions of its own, without claiming a legal approval that was not given | The code was there: "The legal pages of today are version 1", below |
| 7 | A period of retention for each country and each kind of record, and no historical data removed by itself for now | Built: "Each country keeps each kind of record", below |
| 8 | Super Admin has levels 1 and 2 only, and level 3 stays shut | Nothing to build. Level 2 is built, and no action, route or grant of level 3 exists |
| 9 | The results of the merges and the approvals are recorded | "What was merged on 2026-12-24", below, and [`REVIEW_GATES.md`](REVIEW_GATES.md) |
| 10 | The required reviews are carried out inside the present way of working | The same record. It names no reviewer, and it makes no session a lawyer, a tax adviser or a native reader |
| 11 | No branch protection, and no change of the privacy or the settings of the repositories for now. **It replaces every earlier approval of branch protection** | Decision 40 of 2026-12-19 is withdrawn by it. DR-3 and DR-4 are deferred by the owner and stay open; [`BRANCH_PROTECTION.md`](BRANCH_PROTECTION.md) is kept for the day he asks for it |
| 12 | Every flaw of the program that can be repaired is repaired; no key and no credential is rotated, revoked or replaced for now | "A gateway's word is compared with the payment", below. DR-1 and DR-2 stay open |
| 13 | The risks the owner defers are recorded as OPEN risks, not as treated and not as proven safe | [`DEFERRED_RISKS.md`](DEFERRED_RISKS.md) |
| 14 | The earlier engineering delegation goes on, decided questions are not put again, and the approvals that were really given are recorded | [`WHAT-EACH-MERGE-RESTS-ON.md`](WHAT-EACH-MERGE-RESTS-ON.md) |
| 15 | The old audit branch is brought up to `main`, with its history and its evidence kept | Done on the same day, below |

**The market served first (part three of the message).** The six countries are equal in the architecture. Saudi Arabia is the first default market and not a compulsory main one; an administrator makes
any country that is ready to sell the default from the panel, with no code and no release, and no order, balance, invoice, customer, stock or past record changes owner with it. Its record is below.

**The security decisions (part two).** Each stands in the code as follows. A switch that ships off is named, because switching it on is a step of the launch.

| What the owner decided | Where it stands |
|---|---|
| The least privilege; permissions of each employee by country, company and job; refusal where a permission is missing | A route of the panel asks the permission of its menu (`AdminRouteGatesTest`). An employee's countries, and with each country its company, and the role held in each can only take away from that (`GCC_STAFF_COUNTRY_SCOPES`, off; `ARoleOfACountryNeverWidensWhatAnEmployeeMayDoTest`) |
| The data of the countries, the companies, the sellers and the customers stand apart | A country's rows are asked for by its key on every surface (`TheGatesAndTheCountryScopeHoldTogetherTest`, `EveryRouteOfTheSellerApiAsksWhoseMarketTest`, `ApiCustomerOrderOwnershipTest`) |
| A second factor for the top management | The platform app always asked it; the panel can now (`GCC_ADMIN_SECOND_FACTOR`, off). Record below |
| Proving who one is again before a sensitive act | `GCC_ADMIN_STEP_UP`, off (`AdminStepUpTest`, `EveryCredentialWriteOfThePanelAsksAgainTest`) |
| A second, independent person for the critical financial and security acts, and nobody approves their own | The operating rules of the panel, `second_approver`: seven kinds of act, and a payout or a refund above an amount, off until the shop chooses them (`ACredentialChangeWaitsForASecondPersonTest`, `ARefundOfAPromiseWaitsForASecondPersonTest`) |
| The audit trails are not changed or deleted without authority | Both trails take new lines only. Record below, under retention |
| The server checks payments, amounts and currencies, and the webhooks of the gateways | A payment is settled only on its provider's own confirmation, at its own figure and currency (`ConcludesAGatewayReturn`). Record below |
| No charge, refund or credit happens twice | Each is written under a lock and answers a second asking with the first, several processes at once included (`PaidCallbackConcurrencyTest`, `RefundConcurrencyTest`, `WalletTopUpConcurrencyTest`, `SellerWithdrawConcurrencyTest`, `BnplOperationsRaceTest`, on MySQL 8 and MariaDB) |
| Sensitive data are encrypted on the way and at rest | On the way: every call out of the platform checks the certificate of whoever answers (`NoCallOutSwitchesTheCertificateCheckOffTest`). Two SMS providers of the list, Paradox and Akandit, are still addressed without encryption, because no encrypted address of theirs is known here; both ship off. At rest: the credentials of a company's own account are always encrypted, and the platform's own rows are once `GCC_ADMIN_CREDENTIALS_ENCRYPTED` is on (off). HTTPS of the shop itself is the server's |
| No credential or sensitive value in a log or a notification | `NoLogCallCarriesASecretTest` reads every log call |
| Safe storage of credentials is made ready without changing the keys of today | `GCC_ADMIN_CREDENTIALS_ENCRYPTED` and `GCC_ADMIN_CREDENTIALS_MASKED`, both off: switching them on changes no key |
| No test is switched off and no protection weakened to get past a failure | The rule of every change since; the gates of CI are unchanged |
| Super Admin does not grow past the two levels | Decision 8 |

**Found while closing this, and corrected without a switch because it is a plain defect: the money held for an order that was edited.** The platform holds what an order paid in advance is worth from its
checkout to its delivery, and the delivery pays the shop for the goods that are left. An edit changes that worth in between, and the held money did not follow it. A return given on a shop's order stayed
held for ever, and where the shop's panel gave it the shop was charged as well: 20 for goods of 60. A due paid through a gateway put the whole order in again. And a refund, a return and a withdrawal
asked for in the seller app of before read a balance and wrote it back, so what another session added in between was lost. In the live shop the shop's button for a return to the wallet moves no money at
all, the customer's included; it is this development that made it pay, so its books had to be right before it goes out.

- *Chosen:* while an order's money is held, a due that is paid is added to it and a return that is given is taken out of it, whichever panel or door it comes from, and the shop's earnings are left alone
  (`MoneyHeldUntilDelivery`). What a cancellation pays back by itself leaves it too, and what it leaves to a person stays held until that person gives it back. A balance is added to or lowered in the database
  itself, or its row is held until it is written.
- *Refused, and why:* charging the shop now and paying it more at the delivery, because that is two movements for one and an order that is never delivered leaves the shop charged. Moving the money by itself
  when a shop says it handed the return over in person, because only the shop says so: that amount stays held where an administrator sees it. A switch, because it would keep a wrong figure for whoever leaves it off.
- *What changes:* the books of an edited order end at nothing held, the shop is paid for what it sold, and the customer has the difference. No stored figure is restated: what earlier edits left held stays until somebody settles it.
- *How to reverse it:* revert the change. It has no migration and no setting.
- *Proof:* `AnEditsReturnIsTakenFromTheMoneyHeldTest`, `WhenACancellationRefundsTheWalletTest`, `EveryWalletTotalWrittenInPhpIsListedTest`, and `SellerWithdrawConcurrencyTest` with several processes at once on MariaDB and MySQL 8.

**Corrected the same way: every door asks how the goods are sent.** The website's doors, and the gateways' for the app, refuse goods that travel until a way of sending them is chosen. The app's own three doors
(cash on delivery, a bank transfer, the wallet) left the question to the app's cart, and ask it with the others now. *Refused, and why:* choosing the first way for the customer, because they would be charged for
what they did not choose. *What changes:* nothing for a basket that comes through the app, whose cart asks the same, and nothing in a shop that never
said who ships, because it charges what each product says. *How to reverse it:* revert the change. *Proof:* `AnAppOrderSaysHowItsGoodsAreSentTest`.

### The market served first is chosen in the panel, and nothing changes owner with it (part three, A1-03, GCC-19)

Taken on 2026-12-24 under the owner's decision of that day.

**What is decided.** Two things that were one value are two. The market SERVED FIRST is what a visitor who names no country is shown, has the bare addresses and the platform's sitemap, and is what an
administrator moves from the panel to any country that is ready to sell. The market the platform STARTED IN owns every row that names no market, which is the whole Saudi past, and nothing an
administrator does moves it. With nobody having moved anything both are Saudi Arabia.

**Refused, and why.** Moving the one value, as the panel did: it handed every unmarked order, balance, invoice, customer and setting to the new country. Marking every old row first: that is a change
of live data, and a row somebody missed would still move. A deploy or an environment value to move it: the owner asked for neither.

**What changes.** For the shop of today, nothing. A move is asked for the password again, can be made to wait for a second person, leaves a line in the trail, and the panel says what it moves and
what it does not. A country that may not sell cannot be served first, and the way back asks the same. The market served first can be paused only so that people may still browse it.

**How to reverse it.** Make the former market the first one again from the same screen, or `php artisan gcc:storefront:default --withdraw`.

**What stays open.** The switch of the storefronts ships off, and no second country is open.

**Proof.** `MovingTheFirstMarketMovesVisitorsAndNothingTheyOwnTest` moves it to each of the other five countries and asks, before and after, whose the records are that name no market: an order, a coupon, a product, a warehouse, a setting and ten more;
`StorefrontDefaultChoiceTest`, `AdminStorefrontLifecycleScreenTest`.

### Each company numbers its own invoices, beside the order's number, from the day it names (`d:77`, decision 1)

Taken on 2026-12-24 under the owner's decision 1. The moment and the shape, which he left to the delegation, are decided here.

**What is decided.** Each legal company has one sequence of its own. An order takes the next number when it is SOLD, which is when it is paid or delivered, whichever comes first, and the paper says the
day the number was given. Only orders placed since the day the company names take one. The number stands beside the number of the order and never in its place. Its shape is `{series}-{number:6}`, or
the company's own where its country asks for another. A number that was given stays, whatever changes after it, and a table that holds numbers cannot be rolled back. Every copy of the paper prints it,
the receipt of the seller app among them.

**Refused, and why.** Giving the number to whoever opens an invoice first, as it was: an order that was never sold took a number, and so did a customer's old invoice. Numbering at the placing of an order:
most cancelled orders would leave a hole. Numbering the past: customers and tax files hold those papers. One sequence for the platform: the companies are separate sellers.

**What changes.** As it ships, nothing: every invoice reads as it did, byte for byte. With the switch on and a day named, the paper of a sale carries the company's number and "Issued on", and
`gcc:invoice-numbers:issue` numbers every five minutes the sales whose paper nobody opens.

**How to reverse it.** `GCC_INVOICE_SERIES_ENABLED=false`: the papers read as before, and the numbers stay in their table. Before switching it on again, name a later day for each company.

**What stays open.** Nobody here claims that a paper meets a country's tax law. What the law of each country asks of a number, of the day of issue and of a credit note is for a tax adviser to confirm
before the switch is turned on, and electronic invoicing is built for no country.

**Proof.** `InvoiceSeriesNumberTest`, `InvoiceSeriesNumberOnTheScreenTest`, `TheInvoicesNobodyOpensAreNumberedTest`, `TheTillsReceiptNamesTheCompanyAndItsNumberTest`, and
`InvoiceNumberConcurrencyTest` with two processes on MySQL 8 and MariaDB; in the seller app, `test/the_till_receipt_names_the_company_that_sold_test.dart`.

### A customer pays later through Tabby or Tamara, on the account of the company that sells (`d:466`, `d:467`, `d:468`, decisions 2 to 4)

Taken on 2026-12-24 under the owner's decisions 2, 3 and 4. It replaces what the records of 2026-12-22 and 2026-12-23 on paying later left to him: the providers are both, and the countries and the
companies are those that have a contract.

**What is decided.** Two adapters stand under the platform's half, one for each provider, each speaking through the credentials of the account of the company that sells. An operator opens an account for
a country in the panel, records on it what the provider agreed to (the currency, the smallest and the largest order, who confirmed it, when and under which reference), and switches that account on.
Until all of it is there the method is offered to nobody, and the page names the first thing that is missing. The customer app is told the methods of its storefront in a list of their own, each with the
orders it is for, and draws them on the checkout of an order alone: a wallet is never topped up on credit. An order is placed only once the provider itself has said that the amount and the currency of
that very payment are authorised. A capture, a cancellation and a refund, in part or in whole, are each asked once: an answer that never came is looked up and not asked again.

**Refused, and why.** The master mode and the choice between test and live as switches of the panel: turning the mode off closes the address the provider reports to while promises are in flight, and test or
live is a property of the server; both stay in the server's settings, and the account of each country is the panel's. A table of its own for the terms: they belong to the account. Reading a broken
connection or a conflict as a refusal: money that moved would be asked for again. A provider's own capture forgotten: what can be given back is what was really taken.

**What changes.** As it ships, nothing: `GCC_BNPL_MODE=off`, no account, no term on record.

**How to reverse it.** Switch the account off in the panel, or `GCC_BNPL_MODE=off` once the sweep reports nothing in flight.

**What stays open, and is outside the repositories.** The contracts, the merchant accounts, and one trial through each provider's test account: the adapters are written from the providers' published
descriptions and proved against those answers imitated, and no payment has been made through either.

**Proof.** `AnOrderIsPaidLaterThroughEitherProviderTest`, `TabbyIsAskedInItsOwnWordsTest`, `TamaraIsAskedInItsOwnWordsTest`, `WhatAProviderConfirmedDecidesWhatItsAccountTakesTest`,
`WhatAProviderTookByItselfIsOnRecordTest`, `TheAppIsToldTheWaysToPayLaterTest`, and the other classes of `tests/Feature/Payments/Bnpl`; in the customer app,
`test/an_order_is_paid_later_from_the_app_test.dart`.

### A payment is charged in the customer's currency or in the market's, and in no third (`d:811`, D2-V1, decision 5)

Taken on 2026-12-24 under the owner's decision 5. It answers financial decision 9, and it is in force as it ships.

**What is decided.** A payment is charged in the currency the customer shops in, where the gateway's account takes it. Where it does not, it is charged in the market's own currency, which is the one the
shop prices in. Where the account takes neither, the payment is refused before anything is written, and the customer is told why. The checkout, the top-up of a wallet and the amount due on an edited
order read one answer.

**Refused, and why.** The gateway's only currency, the first active one and the dollar, which is what the platform fell back to: the customer agreed to none of them. Refusing every payment the
customer's own currency does not fit: a shop that shows a second currency and collects in its own would stop collecting, and the owner names the market's currency.

**What changes.** A payment that would have been charged in a third currency is charged in the market's, or refused. A shop that keeps one currency is charged in that one, as before. The panel's switch
`gateway_currency_refusal` stays, off as it ships, and is now the stricter choice: with it on the market's currency does not stand in either.

**How to reverse it.** Revert the change; there is no setting that brings the dollar back, on purpose.

**What stays open.** Which currencies a gateway takes is only as right as its account's record or, where that is empty, the platform's list.

**Proof.** `GatewayRefusesACurrencyItCannotTakeTest`, `AnOperatorSwitchesTheCurrencyRefusalOnTest`, `TheOrderCurrencyIsNeverUsdByAccidentTest`, `NoGatewayGuessesACurrencyTest`.

### The legal pages of today are version 1, and nobody is said to have approved them (`i:455`, decision 6)

Taken on 2026-12-24 under the owner's decision 6.

**What is decided.** The pages the Saudi shop serves are recorded as version 1 of Saudi Arabia by `gcc:storefront:saudi-legal-baseline`, as they stand and with the day an operator names for each. Every
country has versions of its own beside them, a version that is published is never rewritten, and a copied text is a draft. The record of a version says who approved it, and says nothing where nobody did.

**Refused, and why.** Dating a page by the day it was last edited: that would claim it was in force from a day nobody named. Writing an approver the command was not given, or calling a text "legally
approved" because it is published: the owner forbids both in this decision.

**What changes.** Nothing by itself: the command writes nothing unless it is told to, and refuses the live server unless that is said too.

**How to reverse it.** The pages are read and never written, so nothing has to be undone in the shop; a version that was recorded is archived by the next.

**What stays open.** Running it on the live shop, with the days and the author only the owner has. It is a step of the launch, and `i:455` waits for it.

**Proof.** `SaudiLegalBaselineCommandTest`, `StorefrontLegalReadinessTest`.

### Each country keeps each kind of record for its own number of days, and nothing is removed by itself (`i:861`, R-105, decision 7)

Taken on 2026-12-24 under the owner's decision 7.

**What is decided.** The operating rules of the panel ask every country for a number of days for each of four kinds of record: the audit trail, the ledgers with the numbers of the invoices, the
movements of stock, and the orders with their returns. It ships empty, which means WITHOUT END. A number that is saved is recorded on the trail and removes nothing. The one command that can cut the
oldest lines of the platform's trail is run by a person, never by itself, refuses while a country keeps the trail without end, and refuses fewer days than the longest period on record. A line of
either trail cannot be changed or deleted through the application, and the screen that empties tables offers no table that holds history.

**Refused, and why.** One period for all countries: the laws differ. Removing by age once a period is saved: the owner wants no automatic removal now, and what is removed too early cannot be brought
back. A setting of the server: the period is a decision an administrator records and the trail must show.

**What changes.** The screen that empties tables lists fewer tables. The command that cuts the trail refuses until every country has a number.

**How to reverse it.** Empty the field: the record is kept without end again.

**What stays open.** The numbers, which need somebody to read the law of each country. Somebody with write access to the database itself can still change a line of the panel's trail; the platform's own
trail shows such a change by its chain of hashes.

**Proof.** `EachCountryKeepsItsRecordsForItsOwnPeriodTest`, `AuditPruneCommandTest`, `ALineOfThePanelsAuditTrailIsNeverChangedTest`, and `NoJobRemovesAHistoricalRecordByItsAgeTest`, which reads every
place in the code that removes a row of such a table.

### The panel's highest role signs in with a second factor (part two of the owner's decisions of 2026-12-24)

Taken on 2026-12-24 under the owner's security decisions.

**What is decided.** With `GCC_ADMIN_SECOND_FACTOR` on, the first administrator and every account with the master role sign in with a code beside the password. The factor is the one the platform app asks
of the same person: it is made on the server, has the same recovery codes and the same lock after wrong guesses, and a code used in one place is used up in the other. Without a working factor such an
account does not sign in. Its sessions end when its factor does, and "remember me" does nothing for it.

**Refused, and why.** A second factor of the panel's own, with its own table and screens: one person would hold two, and the weaker would be the way in. A page for the code after the password: somebody
would stand half inside between the two. A way back from the panel or by e-mail: whoever stole the mailbox would use it.

**What changes.** As it ships, nothing: the code is asked for once the switch is on. Every other employee signs in as before, always.

**How to reverse it.** `GCC_ADMIN_SECOND_FACTOR=false`.

**What stays open.** Switching it on is a step of the launch, and the enrolment comes first: `gcc:platform-admin:mfa:status` names every account that would be shut out.

**Proof.** `ThePanelAsksItsHighestRoleForASecondFactorTest`, `MfaCommandsTest`, `MfaAttemptTest`.

### A gateway's word is compared with the payment, and no private key is served to a visitor (decision 12)

Taken on 2026-12-24 under the owner's decision 12. Plain defects, corrected without a setting. No key was rotated, revoked or replaced.

**What is decided.** An invoice of MTN Cash settles the payment it was made for and no other, at the figure it was made for, through the place every gateway settles in; an address that read the shop's own
terminal for whoever asked is gone. An answer of Paymera that states another figure settles nothing. In both, the payment stays open and whoever watches the platform is told. Two copies of a private key
file leave the folder a web server hands out, and the web server's rules refuse a key file of any name. Six old calls to a gateway, to an SMS provider and to a file's address no longer switch the check
of the certificate off.

**Refused, and why.** Marking such a payment as failed: the customer may have paid. Taking the key files out of the history, or treating the key as safe now that it is not served: the history of a public
repository keeps it, and it stays an open risk (DR-1).

**What changes.** Nothing for a payment whose figures agree.

**How to reverse it.** Revert the changes. No setting switches the check of a certificate off, on purpose.

**What stays open.** Neither provider publishes what its answer holds, so one trial with each is a step of the launch. The two key files stay on a server that already has them until a person removes them:
a release never deletes a file, and the readiness check of the server names them.

**Proof.** `AnMtnCashInvoiceSettlesThePaymentItWasMadeForTest`, `PaymeraCallbackTest`, `NoPrivateKeyIsServedToAVisitorTest`, `NoCallOutSwitchesTheCertificateCheckOffTest`.

### What was merged on 2026-12-24, on whose word, and where the old audit branch stands (`m:310`, `m:1387`, `m:1389`, decisions 9, 10, 14 and 15)

Taken on 2026-12-24 under the owner's decisions 9, 10, 14 and 15.

**What is decided.** The thirty pull requests 233 to 262 of the server were merged into `main` on the owner's own words of that day, «ادمج انت واعمل فحص واحد اخير» and «الدمج بلمين ما بينشر بس ادمج انت مثل ما
حكيتلك», and the last two of the apps on «ادمج التطبيقين». `main` was tested once after them: the runs are green in all three repositories. The old audit branch `claude/exciting-shannon-4mh2ok` held no
commit that `main` has not got; it was moved forward to the tip of `main` without force, so its history and its reports are where they were and what it says now is what `main` says.

**The three that close the development.** The owner was asked once whether the closing pull requests go into `main` when their last run ends with no failed test: 263 of the server, 37 of the customer app and 31
of the seller app. He answered on 2026-12-24 «ادمج الثلاثة عند الأخضر». This is written down, and pushed, before any of the three is merged. The two jobs of 263 that stay red speak of a deployment and test
nothing, and he was told of both with the question. His words name these three and allow no later one.

**Refused, and why.** Recording a review that nobody made: the thirty merges touch gates whose reviewers nobody has named, and the table of `REVIEW_GATES.md` says so in the row of each. Reading these words as
an approval of a later pull request: they name these merges.

**What changes.** Documents only. A merge into `main` deploys nothing.

**How to reverse it.** The merges stand. A row of a record is corrected by a later line and not by rewriting it.

**What stays open.** The reviews of a person of the trade (law, tax, a native reader), which decision 10 does not turn into an engineer's work.

**Proof.** The runs 51609508166 (server), 51609769133 (customer app) and 51609802087 (seller app), each on the `main` of that day; `EachApprovalPrecedesTheWorkItEnablesTest`.

## 2026-12-25 — GCC-20 level 2: daily management of the platform, and the drafts of its themes, from the phone

Taken on 2026-12-25 under the owner's directive of that day («Mobile Admin Functions», «Mobile Theme Management», «Super Admin Security Boundaries»), which names the functions he wants in the administration
inside the seller app, keeps level 3 shut, asks for a capability for every new operation and gives none of them to an account that exists.

**What is decided.** Level 2 has a second part beside the six acts of 2026-12-20: the platform's own products (words, pictures, shown or hidden, and a new one as a hidden product), the steps of an order as far
as "out for delivery", opening and closing a support issue, banners, coupons and campaigns as drafts, and the draft of a market's theme (its words, pictures and links, the order of its sections, which of them
show, its colours and a few settings of the glass and the motion, undo and redo). The readiness of a market can be read. Eighteen new acts and fourteen new reads, behind nineteen new capabilities.

| | Where it stands |
|---|---|
| A capability for each operation, given to nobody by itself | All nineteen are in `PlatformAdminGrant::NOT_GIVEN_BY_DEFAULT`; a grant that names none has what it had |
| The class, a fresh second factor, the market, the line of the trail | The middleware and `PlatformAdminActs` of the first six, unchanged. The guard tests read the new routes from a declared list and hold each to the same rule |
| A limit | 240 acts in an hour for one admin (`GCC_PLATFORM_ADMIN_ACTS_PER_HOUR`) |
| The panel's own rules | Each act is done by the service of the panel, and only if the employee's role holds that part of the panel in that market |
| The switch | Everything is behind `GCC_PLATFORM_ADMIN_ENABLED`, which is off. There is no migration |

**Refused, and why.** Publishing a theme or bringing a version back: GCC-20 does not authorise it, and the directive says to stop at drafts and ask. A price or a stock count: money, and what is sold against. The end of
an order (delivered, cancelled, returned, failed): each settles money, points or stock. Switching a coupon or a campaign on: it gives money away. Answering a customer, or showing what they wrote: personal data. A
theme editor of its own for the phone: the fields, their limits and their words come from the registry of the web editor, and the check that nobody else changed the draft is the web editor's.

**One thing the web editor does was held back here.** Saving a card of a draft keeps its picture as a banner of the shop, and rewrites the banner a card shares. Those rows are live. A request of the phone may change a
draft alone (`ThemeBannerLink::DRAFT_ONLY`), so it makes no banner, and a card that shares one is given a row of its own. The web editor is as it was.

**What changes.** Nothing while the switch is off, and nothing for a grant that names none of the new capabilities.

**How to reverse it.** Take the capabilities off the grants, or revert the change. What was done with them stays what it is: a hidden product, a coupon that is off, a draft.

**What stays open.** Six questions for the owner, in [GCC-20-DAILY-MANAGEMENT-AUDIT.md](GCC-20-DAILY-MANAGEMENT-AUDIT.md). The security review of GCC-20 covers these routes too.

**Proof.** `DailyManagementIsScopedAndAuditedTest` (every act: allowed, without its capability, another market, level 1, a second factor proved too long ago, a seller's token, the switch off, the line of the trail, the
limit), `OwnProductsFromThePhoneTest`, `OrdersAndIssuesFromThePhoneTest`, `PromotionsFromThePhoneTest`, `ThemesFromThePhoneTest`, `DailyManagementContractFixturesTest`.

## 2026-12-26 — Owner decisions: the six questions of the final report, and the full validation of the platform

Taken on 2026-12-26 by the owner, in writing, as the answer to the six questions put to them at the end of the design work. The same message asks for a full validation of the platform in an isolated
environment and for an independent review board. Their words on the six are kept here whole, because what they allow and what they keep shut is in the wording.

> LAVKOO — OWNER DECISIONS
> أعتمد القرارات الست التالية:
> 1. عرض الأسعار والمنازل العشرية
> نعم، وحّد عرض الأسعار في الموقع وتطبيق العميل وتطبيق البائع ولوحات الإدارة والفواتير والتقارير.
> اعتمد الدقة النقدية لكل عملة:
>
> * SAR: منزلتان.
> * AED: منزلتان.
> * KWD: ثلاث منازل.
> * QAR: منزلتان.
> * BHD: ثلاث منازل.
> * OMR: ثلاث منازل.
> * EGP: منزلتان.
> * SYP والعملات المستقبلية: حسب تعريف العملة المعتمد.
>
> لا تستخدم عددًا ثابتًا من المنازل العشرية لجميع الدول.
> حافظ على الدقة المالية أثناء الحساب والتخزين، ولا تجعل تقريب العرض يؤثر على المبلغ الفعلي.
> 2. خصومات مجموعات المنتجات والعروض
> اعتمد نظامًا مرنًا يدعم:
>
> * Platform-funded discount.
> * Vendor-funded discount.
> * Shared discount.
>
> القاعدة الافتراضية:
>
> * إذا أنشأت المنصة العرض، تتحمل المنصة الخصم.
> * إذا أنشأ البائع العرض، يتحمل البائع الخصم.
> * إذا كان العرض مشتركًا، تحدد مساهمة كل طرف مسبقًا.
>
> أريد التحكم بالجهة التي تتحمل الخصم من لوحة الإدارة عند إنشاء العرض أو المجموعة.
> لا تخصم من مستحقات البائع دون موافقته أو اتفاق معتمد.
> إذا كانت المجموعة تحتوي على منتجات من عدة بائعين، وزّع الخصومات وفق قواعد مالية واضحة، وسجل حصة كل طرف عند إنشاء الطلب، وحافظ عليها عند الاسترداد الجزئي أو الكامل.
> اختبر أثر الخصومات على العمولات والأرباح والتسويات والتقارير.
> 3. حماية سعر الشراء والتكلفة
> أوافق على إخفاء سعر الشراء وتكلفة المنتج تمامًا عن العملاء والواجهات العامة.
> لا يكفي إخفاؤه بصريًا، وإنما يجب منعه من الوصول إلى:
>
> * Public APIs.
> * Website payloads.
> * Customer app payloads.
> * Public product data.
> * Search results.
> * Public exports.
> * Client-side cache.
>
> يبقى متاحًا فقط للمستخدمين الإداريين المصرح لهم، وللبائع فيما يتعلق بمنتجاته التي يحق له الاطلاع على تكلفتها.
> حافظ على استخدام التكلفة في حساب الأرباح والتقارير المالية المصرح بها.
> راجع جميع البيانات الحساسة الأخرى للتأكد من عدم وجود تسريبات مماثلة.
> 4. الإدارة الكاملة من الجوال
> أوافق على توسعة Platform Admin داخل Seller Center لدعم:
> إدارة الثيم
>
> * إنشاء المسودات.
> * تعديل الصور والبانرات.
> * تعديل النصوص والمحتوى.
> * ترتيب الأقسام.
> * إضافة المكونات المدعومة.
> * تغيير إعدادات التصميم.
> * المعاينة.
> * حفظ الإصدارات.
> * نشر الثيم.
> * استعادة الإصدارات السابقة.
>
> إدارة المنتجات
>
> * إضافة المنتجات.
> * تعديل المنتجات.
> * تعديل الصور والمحتوى.
> * تعديل الأسعار.
> * تعديل المخزون المتاح ضمن القواعد المعتمدة.
> * إدارة حالة عرض المنتج.
> * إدارة العروض والمجموعات والكوبونات.
>
> اعتمد صلاحيات مستقلة لكل إجراء، مع عزل الدول والشركات والبائعين.
> تتطلب عمليات نشر الثيم وتعديل الأسعار والمخزون تأكيدًا صريحًا وسجل تدقيق بالقيم السابقة والجديدة، وإعادة التحقق من الهوية حسب حساسية الإجراء.
> لا تمنح الصلاحيات الجديدة تلقائيًا للحسابات القديمة.
> لا تسمح بتجاوز حجوزات المخزون أو تعديل الطلبات التاريخية أو تغيير أسعار الطلبات المكتملة.
> هذه موافقة محددة على الوظائف المذكورة، وليست موافقة عامة على فتح Super Admin Level 3.
> يبقى المستوى الثالث مغلقًا فيما يتعلق ببقية الإجراءات المالية والأمنية والقانونية الحرجة.
> نفذ الوظائف باستخدام خدمات النظام الحالية، ولا تنشئ نظام إدارة موازٍ.
> 5. المراجعات العربية والمالية والقانونية
> استمر الآن باستخدام المراجعين والوكلاء المتخصصين المتاحين في بيئة التطوير.
> نفذ:
>
> * مراجعة عربية شاملة.
> * مراجعة المصطلحات التجارية.
> * مراجعة RTL.
> * مراجعة مالية ومحاسبية برمجية.
> * مراجعة حسابات الخصومات والعمولات والأرصدة.
> * مراجعة تطبيق القواعد الضريبية والفواتير برمجيًا.
> * مراجعة النصوص القانونية واتساقها.
>
> أصلح جميع الأخطاء البرمجية واللغوية التي يمكن إثباتها.
> أما الاعتماد البشري القانوني والمحاسبي النهائي، فيتم قبل الإطلاق التجاري بواسطة مختصين مناسبين لكل دولة.
> لا تدّع حصول اعتماد بشري أو قانوني لم يحدث، ولا توقف بقية التطوير بانتظاره.
> 6. توسعة الأسواق
> أوافق على استكمال Dynamic Market Management الآن.
> لا أريد أن تكون LAVKOO محصورة بالدول الخليجية الست.
> يجب أن أستطيع إضافة دولة جديدة من لوحة الإدارة وإعداد:
>
> * الدولة والمتجر.
> * الشركة القانونية.
> * العملة.
> * اللغة.
> * التوقيت.
> * الضرائب.
> * الفواتير.
> * المنتجات.
> * المخزون.
> * المحافظ.
> * الولاء.
> * الدفع.
> * الشحن.
> * التسويق.
> * التحليلات.
> * الثيم.
> * التطبيقات.
> * الصلاحيات.
>
> استخدم الدول الثماني في الاختبار النهائي:
> SA, AE, KW, QA, BH, OM, EG, SY.
> أنشئ مصر وسوريا من خلال آلية إضافة الأسواق الجديدة في لوحة الإدارة.
> فعّل الأسواق الثمانية داخل بيئة الاختبار المعزولة، وجهز بياناتها ومتاجرها وثيماتها وحملاتها التسويقية وإعداداتها التجريبية.
> اختبر جميع وظائفها وفق سكربت Full Scale System Validation المعتمد.
> لا تجعل غياب عقود الدفع والشحن الفعلية سببًا لتأجيل بناء النظام واختباره باستخدام Sandbox أو Mock معتمد.
> لكن لا تسمح بالتفعيل التجاري لأي دولة على الإنتاج قبل استيفاء متطلباتها القانونية والتجارية والمالية والتشغيلية.
> التوجيه النهائي
> سجل هذه القرارات في سجل القرارات الرسمي، ونفذ جميع الأعمال البرمجية الناتجة عنها.
> استمر في التطوير والاختبار والإصلاح والمراجعات النقدية وفق الماستر بلان الموسعة.
> لا تعِد طرح هذه الأسئلة.
> لا تحذف أي وظيفة موجودة.
> لا تضعف الحماية أو الاختبارات.
> لا تدوّر المفاتيح أو تغير إعدادات المستودعات.
> لا تنشر أو تعدل بيانات الإنتاج دون موافقتي.
> أكمل العمل حتى تسليم منصة متكاملة ومختبرة وجاهزة لمراجعة المالك.

**What is decided, in one table.**

| | Decision | What stays as it was |
|---|---|---|
| 1 | Every surface writes an amount with the decimals of its own currency: SAR, AED, QAR and EGP two, KWD, BHD and OMR three, any other by its definition in the register | What is stored and computed keeps its precision; writing an amount never changes it |
| 2 | An offer or a set says who pays for its discount: the platform, the shop, or both by a share fixed beforehand. Whoever creates it pays unless it says otherwise. Each party's share is kept on the order and followed by a refund | Nothing is taken from a shop without its own consent on record |
| 3 | The purchase price reaches staff who may see it and the shop whose product it is, and nobody else, on any road | Profit and the financial reports still read it |
| 4 | From the phone: a theme is drafted, published and brought back; products, prices, stock, offers, sets and coupons are managed. A capability for each act, a confirmation, a fresh proof of identity by how much the act weighs, the old and the new value in the trail | Level 3 stays shut for every other act. No grant that exists gains one. No reservation is passed over, no placed order is touched |
| 5 | The reviews of language, law and money that a program or an agent can make are made now | The approval of a person of the trade stands open and is claimed by nobody |
| 6 | Dynamic market management is completed, and tried with SA, AE, KW, QA, BH, OM, EG and SY, the last two added from the panel | No country is opened in production |

**Refused, and why.** Reading decision 4 as an opening of level 3: it says itself that it is not. Marking an order delivered or cancelled, answering a customer, and sending notifications from the phone: they are not among the
functions named, so they stay on the web *(2026-12-31: a later decision of the owner opened four acts, each with a permission of its own that is off until it is given; it stands under its own heading in this file)*. Taking a share of a discount from a shop on the platform's word alone: the decision asks for the shop's consent.

**What changes.** Code on branches only, under F-045 to F-049. Every new permission is off until somebody gives it.

**How to reverse it.** Each of the five is a change of its own and can be reverted alone; the columns it adds stay and are read by nothing.

**What stays open.** The legal and accounting approval of each country by a person of the trade, before that country sells.

**Proof.** The rows F-045 to F-049 name the tests as their code lands, and `docs/final-validation/` holds what was run.

### Decision 1 as it was carried out: one rule for how an amount is written (F-045)

**The rule.** An amount is written with the decimals of ITS currency, asked of `StorefrontCurrency::decimalsWrittenIn()`: the configuration and the register of markets first, ISO 4217 for every other
currency, and the number typed under "digit after decimal point" for a currency none of them names. Every writer reads it: `setCurrencySymbol()`, `webCurrencyConverter()`, `orderMoney()` and the rest of
`app/Utils/currency.php`, with `amountWithoutCode()` and `amountForAFile()` for a table, a file and a log.

**Reversed.** The refusal of option (أ) in §3.18: the number of the operator is no longer the master of how a dinar is written. The gate of §3.18 stays, off as it was, and can only refuse a currency nothing
defines. The wait of `b:75` and `j:109`: `GCC_STOREFRONT_APP_WRITES_DECIMALS` ships on, and the default market tells the app the decimals of each currency.

**What does not change.** What is stored, what is computed and the smallest coin an amount is counted in (`decimalsOf()`, `CurrencyMinorUnit`). No column was touched: after the migrations of 2026-12 every column of
money holds three decimals or more. The answer of the settings to an older app keeps every field it had.

**What a reader will see change.** A store whose operator had typed 0, 1 or 3 shows riyals with two decimals. The home and the orders of the seller center wrote whole riyals and write halalas. The box of an amount takes
the smallest coin of the money it is typed in, and where a page has not yet been told its market, the smallest coin of any money the platform sells in.

**How to reverse it.** The app: the switch. The rest: revert the commits of F-045; nothing stored depends on them.

**Proof.** `EveryAmountIsWrittenWithTheDecimalsOfItsCurrencyTest` and, against a new place that writes an amount itself, `EveryAmountIsWrittenByTheSharedMoneyWriterTest`, whose list names what was read and why it is
not money; in the apps `every_amount_is_written_by_the_price_converter_test.dart`. Three cases that pinned the old rule now hold the new one under a new name:
`test_a_three_decimal_coupon_keeps_its_third_decimal_whatever_the_operator_typed`, `test_a_single_currency_shop_prints_its_own_order_with_the_decimals_of_its_currency` and
`test_an_order_in_a_currency_the_configuration_does_not_list_is_printed_with_the_decimals_of_that_currency`.

## 2026-12-26 — How decision 2 is carried out: who pays for a discount

**What is decided.** The rules are in [`WHO-PAYS-FOR-A-DISCOUNT.md`](WHO-PAYS-FOR-A-DISCOUNT.md). The five that were not in the owner's words, and were taken to carry them out:

- An agreement is to exact terms. A change of any of them is a new offer, asked again, and the platform pays until it is answered.
- A shop may agree beforehand to percentage offers within bounds it sets itself, for a year at the most, and only the holder of the account may.
- The commission is charged on what the customer paid for the goods, whoever bears the discount.
- The discount of a set is divided line by line, each between the platform and the shop that sold it.
- On a refund the platform's part goes back to the platform.

**What it replaces.** The decision of 2026-12-23 that a discount borne by the platform stays with the shop on a refund, for orders that keep the record. Orders without it are settled as before.

**Refused, and why.** An answer given by the platform's staff for a shop, and one given by an API key: neither is the shop's consent. Taking a coupon that already names the shop as its bearer for an agreement: nobody at
the shop ever gave one.

**What changes.** From the migration on, the platform pays for such a coupon until the shop agrees.

**How to reverse it.** `GCC_DISCOUNT_SHARES=false` stops recording new orders. Orders that have the record keep to it, and the migration refuses to be rolled back over them.

**What stays open.** The accountant's approval of the entries, with the rest of decision 5.

**Proof.** `tests/Unit/DiscountShares`, `tests/Feature/DiscountShares`.

## 2026-12-26 — The owner's three answers on the "invite a friend" discount

**What was asked, and answered.**

1. The "invite a friend" discount is paid by the platform; when the customer returns the whole order it stays with the shop today (goods 100, 10 off, the shop is left 10 richer); should it go back to the platform like
   the coupons, for new orders only? It was asked in Arabic, with a recommendation to say yes. The owner: «نعم».
2. A shop that ships itself and collects the cash receives 90 of goods of 100 with an invitation discount of 10, and the platform does not make up the 10 today, while it does for a platform-paid coupon. «هل تدفع المنصة
   خصم «دعوة صديق» للبائع الذي يوصل بنفسه ويستلم النقد، للطلبات الجديدة فقط؟» The owner: «نعم للطلبات الجديدة».
3. A shop or the staff edit an order with an invitation discount: the discount disappears today and the customer pays the full price, and the shop that takes the cash itself could be paid the discount too. «هل يبقى خصم
   «دعوة صديق» للزبون بعد تعديل طلبه؟», for new orders only, with a recommendation to say yes. The owner: «نعم يبقى الخصم».

**What is decided.** For orders placed from now on, the referral discount is treated as a coupon the platform pays: every shop is paid it, whoever took the money, and a refund takes it back, whole or in part. The figures
are in [`WHO-PAYS-FOR-A-DISCOUNT.md`](WHO-PAYS-FOR-A-DISCOUNT.md#the-referral-discount). So an edit of a new order keeps the discount off what the customer pays, up to what is left to pay for the goods.

**What it replaces.** For those orders, rule 2 of the refund decision of 2026-12-23, by which a discount the platform bears stays with the shop. An order without the discount on record keeps that rule.

**What does not change.** Who pays a coupon or a set, the size of the discount at the sale, the commission, and every order placed before.

**How to reverse it.** `GCC_DISCOUNT_SHARES=false` stops recording new orders. Orders that have the record keep to it.

**Proof.** `AReferralDiscountGoesBackWithTheGoodsTest`, `ManyRandomOrdersAreAccountedForTest`, `TheShopGetsTheCommissionOfARefundBackTest`.

## 2026-12-26 — The owner's answer on the customer's delivery code

**What was asked, and answered.** The option "order verification" gives the customer a code to tell the rider at the door. Should a rider be refused to finish an order as delivered until that code was entered? It was asked in
Arabic, with a recommendation to say yes, and with the note that a rider whose app is old and does not ask for the code has to update it. The owner: «نعم اشترط الرمز».

**What is decided.** While the option is on, the riders' API neither moves an order to delivered nor marks it paid before the customer's code was entered. Nothing of the order, its money, its stock, its points or its messages
changes, and the rider reads that the customer's code comes first. The move itself asks for the proof, in the statement that makes it, so a code replaced a moment before stops it.

**The edges, taken to carry it out.**

- A code is compared exactly. After five wrong ones the order waits fifteen minutes, whoever tries and whether or not the code was replaced.
- An order without a code, sold by the till or placed before codes were given, is proven by nothing. The rider asks for a code from the app, the order is given one, and the customer is sent it.
- A customer whose telephone cannot be written to finds the code on the page of the order, in the app and on the website; the shop and the staff read it in their panels. The code they have is then kept, not replaced.
- A new code has to be entered anew. No other change of the order takes the proof away.
- The photographs of a delivery are kept as before and are not the proof.

**What does not change.** With the option off, nothing. The staff and the shops mark an order delivered in their panels and in the seller app as before: the question was about riders.

**What stays open.** The riders' API still names the code among the fields of an order. The riders' app is not in these repositories. Before the field is taken out, that app has to be read for two things: whether it compares the
code itself or sends it to be compared, and whether it needs the field to open an order at all.

**How to reverse it.** Turn the option "order verification" off in the settings of orders.

**Proof.** `ARiderFinishesAnOrderWithTheCustomersCodeTest`; that a rider reaches no order but their own, `ARiderReachesOnlyTheOrdersAssignedToThemTest`.

## 2026-12-26 — "Fix all of them": what the owner's answer changes

**What was asked, and answered.** Twelve faults of the validation were still open, some of them about money or about who sees it. The owner: «اصلح الكل».

**What is decided.**

- The bank account, the wallet and the VAT of a shop are shown to its owner and to the members the owner gave the permission "finance". Nobody was given it automatically.
- A discount in percent and a tax are rounded to the smallest coin of the money charged, once, where they are worked out. An order says one total everywhere.
- The totals of a report are kept apart by currency. Currencies are never added together.
- An order paid at a provider keeps the price the customer was shown when the payment began. The difference is still reported.
- A way of sending that a shop writes in its panel belongs to a market the shop works in. A shop of several markets is asked which one, as it is for a coupon.
- An account stops answering sign-ins after thirty tries in ten minutes, whichever addresses they come from.

**What does not change.** Orders placed before keep their figures. A shop with an owner alone sees what it saw.

**What was left as it is, on purpose.** `session.same_site` stays unset: browsers already treat it as "lax", and writing "lax" down would lose the customer's session when a card provider sends them back with a form. The books of the home market keep a mirror that is
switched off (`GCC_MARKET_WALLETS_SHADOW`), so the test world shows four lines of difference after purchases in Saudi Arabia (DEF-M-10); the ledger itself is right. Bengali, Spanish and Hindi words of the staff screens are still missing (DEF-CRAWL-31).

**Proof.** The rows of these defects in `docs/final-validation/defects.jsonl`.

## 2027-01-02 — The owner agrees to the lines of the lists, the new checks and the merge

**What was asked, and answered.** The question named three things: to write the lines of `GUARD-LINES-ALL.md` into the lists, to add the tests of the new work to the checks of GitHub, and to merge the 21 pull requests of `claude/all-together` into `main` of the websites and the apps after the checks, without deploying and without switching anything on. The owner: «موافق على الكل».

**What is decided.**

- The lists hold the lines of parts A and B of [`GUARD-LINES-ALL.md`](GUARD-LINES-ALL.md), and the two apps the lines of their own lists.
- `tests/Feature/{DirectSupply,Geography,Odoo,PaymentEngine,Wholesale}` and `tests/Unit/Odoo` run on both real engines and in the strict run.
- The websites are merged first, and then the apps.

**What does not change.** No gateway, carrier, market, price or connection with Odoo is switched on. Nothing is deployed, and no migration is run on a server: the owner does both, shop by shop, after a backup.

**What was not asked.** Whether FastPay and First Iraqi Bank stand in the list of ways to pay that is shown to a shop (part C, 2).

## 2027-01-02 — The owner agrees to the lines of four more lists

**What was asked, and answered.** The new work was missing from four lists that stand in tests and were not in `GUARD-LINES-ALL.md`: who adds a product, who changes a price or a quantity, who changes the price of a digital file, and the addresses of payment. The owner was asked whether its lines may be written there: «موافق اكتب الأسطر».

**What is decided.**

- `BringsInProducts` is named as the one that brings in a product of Odoo. The product arrives switched off, and only where the owner chose that products come from Odoo.
- Two writes of `TakesPrices` and one of `HearsVariants` are counted among the writes of prices and stock, 35 in all, and `TakesPrices` among the writers of a digital file's price. Each changes the one product that was locked by its number.
- The page of Ziina and the three of the code of MTN Cash are named as pages of a payment the engine opened. For any other payment they do not exist.

**What does not change.** No rule of these lists is looser, and nothing is switched on.
