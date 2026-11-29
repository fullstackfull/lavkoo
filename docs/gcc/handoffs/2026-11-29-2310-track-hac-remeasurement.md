# Track H/A/C — round 5, the RE-MEASUREMENT pass

**Worktree** `/home/user/wt/hac`, branch `wt/hac`, base `5c2881a7`, final `e3aa1dab`.
**Database** `pharmacy_testing_hac`. **Migrations added: none** — this track wrote no runtime code.
**Axes read:** A, B, C, D, E, F, G, I — 66 `[MISSING]` criteria. M, K, L and J untouched.

## The count, first

- **4 criteria moved**: 3 to MET, 1 to CODED.
- **16 stale texts corrected with no state change** — 8 criterion gap texts (A2-15.1, B-09.3, D1-15.1,
  E-02.1, G-12.1, G-12.2, G-16.4, G-16.5) and 8 card fields (A1-09 (5), A1-10 (5), A1-13 (5) and (8),
  A2-06 (5), A2-15 (5), B-09 (5), E-02 (5)). Each denied something the tree already holds, and five of
  them contradicted a MET criterion of their own card.
- **51 of the 66 confirmed genuinely blocked**, on an owner decision, an app repository, an outside
  party or another axis. 4 + 11 of the 66 carried a correction (the other 5 corrections are card
  fields, which are not criteria and are not counted in the 66).

My axes went from 66 missing to 62. `count.php` total: 154 → 149 (one of those five is axis H's, from
`b9eceb84`, which landed on this branch while I was working and is not mine).

## Moved

### A1-13.6 → MET — "Callback storefront binding and settlement-state isolation hold together in one tree"

The record said *no CI tree has both*, citing a scratch merge in PR 53's body. **Both halves have been in
one file since the round-2 merges**, resolved exactly as the card's own item (10) proposed: `app/Utils/module-helper.php`
line 35 is `PaymentStorefront::within()` (PR 53) wrapping the body that lines 50 and 163 guard with
`PaymentSettlementScope` (PR 56).

And it was already **tested as a combination**, by a test written in an earlier round whose docblock says
so in as many words ("the case neither set could test alone"):
`StorefrontPaymentCallbackTest::test_two_payments_of_two_markets_settled_one_after_the_other_each_build_their_own`
and `::test_a_second_report_of_one_payment_builds_no_second_order_even_with_a_cart_to_build_from`.
**No code and no new test was needed.** The `SettlementInStorefrontTest` item (10) asked for would have
been a second copy of a test that exists.

Runs: `StorefrontPaymentCallbackTest` **16 / 32** on MariaDB 10.11.14 and the same on SQLite 8.3; with
`PaymentStorefrontTest` and `tests/Feature/Payments/SettlementsInOneProcessTest`, **51 / 108** on MariaDB.
Teeth, each mutation's landing confirmed by `git diff` and each restored: `within()` made to call the
callback without binding → **11 of 16 red**, the two-market case among them; `hasOrderFor()` made to
answer false → **2 red**, one in each file.

### B-09.2 → MET — "A seller can choose the market of a new product from the markets allowed for that seller"

The record said *No seller path reads or writes storefront_country (grep of the seller controllers)*.
`GET api/v3/seller/seller-center/markets` exists for precisely this criterion — `SellerMarketListing`'s
docblock cites B-09 — and answers the grant's markets with currency, active flag, default, the working
market to pre-select and `may_create` with the refusal's key and its words. The write side honours it:
`SellerMarketScope::newProductAttributes()` on the v3 add, `ProductController::marketGuard()` refusing an
unresolved market, `seller_market` refusing one outside the grant, and the vendor web panel landing in the
market the shop was granted.

Runs: `TheSellerAppIsToldWhichMarketsItMaySellInTest` (11), `SellerAppProductMarketTest` (6),
`VendorPanelProductMarketTest` (4), `SellerAppMarketChoiceTest` (8) — **29 / 80** on MariaDB 10.11.14 and
the same on SQLite 8.3. Teeth: the listing made to ignore the grant → **5 of 11 red**; the product insert
made to take the table default → **2 red**.

### I2-15.1 → MET — "A stopped storefront in mode Redirect answers a web GET with a redirect"

The record's reason was *the website resolves no storefront from a request yet*. A1-05 changed that, and
`StorefrontStopRedirectTest` already proves the mode, including the four proofs the owner's 2026-11-26
acceptance was conditional on. **26 / 98** on MariaDB 10.11.14 and the same on SQLite 8.3 (23 methods,
expanded to 26 cases by data providers — the count in a name is checked by nothing). Teeth of my own,
beside the file's four: `marketBeingLeft()` made to answer null → **13 of 26 red**.
The card's open 301-vs-302 question is answered as configuration with 302 as the default, so it blocks nothing.

### I2-V1.2 → CODED — "It is where the people who need it can find it"

The record measured **0 audit files on origin/main**. There are **66**:
`git ls-tree -r --name-only origin/main docs/gcc/audits | wc -l` at `ce536e2a`. The three files this
requirement's own criteria cite are among them by exact path (`E06-communications-compliance-activation.md`,
`05-gap-risk-register.md`, `04-owner-questions-q01-q50.md`). CODED and not MET for the same reason as the
two criteria beside it: documents, no test — and no test living in a repository can assert which branch
its files are on.

## Gap texts corrected, state unchanged (11)

Each of these denied something the tree holds. None of them changes a state; all of them would have cost
the next reader a measurement.

| Card | What the record said | What is true |
|---|---|---|
| A1-09 (5) | No legal entity record; no market link on the three account kinds | `legal_entities` (`2026_11_27_100000`); `ProviderStorefrontCountry`, `ChannelAccountCountry`, `WarehouseMarkets` — its own criteria 3 and 5 |
| A1-10 (5) | Orders carry no storefront/entity/currency; no owner scope on the ledgers, coupons, methods, themes; no register, no CI check | all of it built — its own criteria 4, 5 and 6, plus `table-ownership.json` and `TableOwnershipTest` |
| A1-13 (5), (8) | PR 53 and PR 56 conflict; the combination checked only by a scratch merge | resolved, both on one tree, proved together |
| A2-06 (5) | item (3), mobile format checks for AE/KW/QA/BH/OM, outstanding | `gcc.storefronts.phone` holds all six rules and `CustomerPhone` reads them through `MarketPhone` at four call sites |
| A2-15 (5) and its deletion criterion | `account_delete` is a hard delete | `CustomerAccountDeletionService` anonymises and keeps both ledgers; `CustomerAccountDeletionGuardService` is the refusal. `AccountDeletionKeepsLedgerTest` **34 / 336** on MariaDB |
| B-09 (5) and criterion 3 | the market middleware is not applied to api/v3 | `seller_market` is on the v3 group; `X-Storefront` is honoured, with every refusal paired to its unrestricted twin |
| D1-15 | guest ids are sequential | true only of the switch-off default; `GuestIdentifier` mints an unguessable id on both creation paths (A2-07 is MET on it) |
| E-02.1 | single `users.loyalty_point`; no market key | `customer_market_loyalty_accounts` exists and `MarketShadowWrite` already mirrors every loyalty movement into the market the row names |
| E-02 (5) | the points account, the per-market settings and the sharing hook all outstanding | all three exist; two of them are MET criteria of the same card |
| G-12.1 | `admin_country_scopes` has only `admin_id`, `country`, timestamps | `granted_by` and `expires_at` too (`2026_12_29_100100`). What it lacks is a ROLE column, which is the owner's reading of plan line 374 |
| G-12.2 | no entity table | `legal_entities` exists, and the card's own field (5) already said so |
| G-16.4 | both screens print a stored credential into a text input | `MaskedCredentials` + `CredentialsAreMaskedInTheAdminFormTest` (13) cover exactly those two screens and both save paths |
| G-16.5 | module `3rd_party_setup` is global; no scope on credentials | `StaffIntegrationRoutes` scopes the channel and provider screens, `StaffGatewayRoutes` the gateway ones |

## What each remaining criterion of my axes needs

**Owner decision (31).** A1-09.4 (is a storefront its own entity or the ISO code) · A1-10.5 and B-16.1
(GCC-17: who owns a promotion's market, and how a fixed amount is expressed per currency — there is no
minor-unit field anywhere) · A1-13.5 (is a POS or marketplace sale a storefront sale) · A2-06.1 (a canonical
phone column, a migration over live data that needs the live duplicates counted first) · A2-13.1 (opt-in or
opt-out per country and channel) · A2-15.1 (retention vs anonymisation — see the defect note below) ·
A2-15.2 (PR 52: the seller customer listing) · B-12.1, B-12.2 (where local attributes live; whether a value
dictionary is wanted) · B-18.1 (Saudi root or `/sa`) · C-04.1 (do in-house lines get an explicit row) ·
C-15.1, C-15.2 (which currency a provider is paid in for a non-Saudi order) · D1-03.5 (the invoice series
format) · D1-06.2, D1-06.3 (stored unit of amounts; the rounding rule) · D1-15.1 (PERM-05, and both apps
released) · D1-16.1 · D2-10.4 · E-13.5 (E04-F10) · E-14.1 (LF-1), E-14.2, E-14.3 (LO-08), E-14.4 (LF-6) ·
E-15.1, E-15.2 · E-16.1, E-16.2, E-16.3 · F-02.2, F-03.3 (is a separate web and app publish required) ·
G-07.5 (the capability's name) · G-14.3 (which actions may not proceed without their line), G-14.1 (what
counts as a large refund, and the approval policy) · G-16.4 (encrypting `live_values` rewrites production
secrets) · I1-15.1 (GCC-17) · I2-01.1.

**Another repository (9).** A1-V1.1, A2-10.1, A2-13.1 (app half), B-03.1, B-09.3, D1-14.1, I1-05.1,
I1-16.1, I2-15.2 — all in `fullstackfull/lavkooapp` or `fullstackfull/lavkooappseller`, and D1-14/B-09
are the same shape: the server half is built and waiting.

**An outside party (1).** I1-17.2 — a native Arabic reader for 43 keys.

**Another axis (3).** G-14.2's coupon half (unit I1's coupon query scope) · G-12.2 and G-16.5's "or entity"
(`legal_entities.country` is UNIQUE, so an entity scope selects exactly the rows a country scope already
selects; the restatement is the owner's to accept) · B-01.5 (`Modules/Auction` is absent from every ref).

**A device (1).** F-06.6 — two themes on a real handset.

**Still codeable and not taken (2).** A1-13.5's webhook half (the fulfilment and Delivery Syria webhooks
resolve no storefront) is buildable, but the criterion is a conjunction whose POS and marketplace clauses
are the owner's, so building it moves nothing. G-11.4 (a staff job context carrying the actor and re-reading
the scope at run time, `RunSellerBulkJob` being the seller-side pattern) is a real, sizeable piece of work
and was left alone per round 4's triage.

## Defects found and NOT repaired

1. **A closed account can orphan an order.** `CustomerAccountDeletionService::holdsMoneyOrHistory()` weighs
   the two ledgers and nothing else; `orders.customer_id` carries no foreign key and nothing re-parents an
   order. So a customer with a **delivered** order and no wallet or loyalty movement is still deleted
   outright and that order is left naming a row that is gone. The ongoing-order check does not catch it —
   it refuses only while an order is on its way. Weighing orders there would make a live store begin keeping
   rows it has never kept, which is the retention decision A2-15 already lists as the owner's and legal's,
   so it is recorded on the card and not guessed at. This is why A2-15.1 stays MISSING after two of its
   three clauses were found built.
2. Re-confirmed, both the owner's and both already on record: the coupon budget `float` comparison, and
   `Admin\Order\OrderController`'s edit-return amount (reads `admin_id` 1, writes a row keyed by `seller_id`).
3. `payment_requests.payment_amount` is `DECIMAL(40,20)`. Confirmed, nothing to correct.

## Notes for the coordinator

- **This branch moved under me mid-session.** I started at `0ca478d5` and found HEAD at `5c2881a7` four
  commits later (`4c99411b`, `cd882b1a`, `b9eceb84`, `5c2881a7` — round 4's H/A/C work on axis H plus its
  handoff). My uncommitted tracker edits survived it, but only by luck; the lesson already in
  `EXECUTION_STATE.md` about a branch move discarding commits applies to edits on disk as well. I committed
  each batch as soon as it was complete after that.
- **Axis H is not mine and I did not touch it.** Its missing count fell by one on this branch from
  `b9eceb84`, not from anything here.
- Guards run on my six commits: `scripts/ci/leak-guard.php --base=5c2881a7` — nothing secret-shaped;
  `scripts/ci/language-files-unchanged.php` — `resources/lang` exactly as it was. `git status` clean.
- **No wider run is needed.** Every file I ran is a file an existing criterion already cited; I changed no
  source. The only source files I touched were five temporary teeth-check mutations, each confirmed landed
  by diff and each restored from a copy, with `git status` verified clean after every one.
- Six commits, `c95a1b26` through `e3aa1dab`, all docs-only.
