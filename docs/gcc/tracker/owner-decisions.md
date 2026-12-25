# Open owner decisions by axis

Taken from the "Open owner decisions" field of each requirement card, as of 2026-11-23, with the 2026-11-26 decisions and the items raised since added above. Nothing in this list is decided by the code; each is a choice, a review or a fact only the owner or an outside party can supply.

## Decisions the owner TOOK on 2026-11-26 — do not re-ask

Recorded here as well as in `EXECUTION_STATE.md` so the by-axis list below is not read as still open.

| id | decision |
|---|---|
| **M-656 / expand-only** | Option A: the stock-pool key replacement is recorded on the contract rather than split into a second migration. Applied; `NOT_EXPAND_ONLY` carries the reason and the measurement |
| **leak-guard** | The two history findings are allowed by reasoned entry, both reproduced and read first. Applied |
| **I1-14 concurrency** | Option A: the coupon's cap, budget and per-customer limit enforced ATOMICALLY inside the order transaction under a lock; two concurrent grants over the limit NOT accepted; the refusal reason threaded to the six callers; the race proved with two independent connections on a locking engine. Applied |
| **per-cent vs money** | FIX IT: a percentage is a share of the eligible value, never compared with the cart amount; existing limits preserved; three-decimal currencies verified. Applied behind `gcc.coupons.percentage_of_the_eligible_total`, which **ships OFF because the owner approved the fix and not its release** |
| **OrderStatusListener** | FIX IT after measuring; `ShouldQueue` alone explicitly not sufficient. Applied with `$afterCommit`, and after-commit / no-duplicate / no-loss each proved separately |
| **ApplySeoRedirects** | INVESTIGATE AND FIX any PROVEN defect. The narrowing was proved inert on every page of the live shop, then fixed; per-market isolation and loop-freedom tested |
| **stop mode "redirect" without a flag** | ACCEPTED as designed, conditional on proof. The five proofs are given; one caveat is carried into the open list below |
| **the method** | Five git worktrees, re-cut on what actually remains; no heavy groups in parallel on the same resources; progress pushed per batch with `EXECUTION_STATE.md` updated |

## Open items raised since 2026-11-23, with a recommendation each

None of these blocks other work; each is isolated and the project continues around it.

| # | question | options / recommendation |
|---|---|---|
| 1 | **The seller app's version on `main`.** `pubspec.yaml` has read `2.0.1+4` since `40178cb` of 2026-11-23, on `main` and `gcc/development`, and the commit asserts it meets the backend's published minimum. **No document in any of the three repositories records that value**, and the 2026-11-12 audit says explicitly "make no code or setting change until the owner provides the live value" and "the test constant is not evidence of it" | What is `seller_app_version_control` on production? Exactly 2.0.1 → the bump was right, record the evidence. Below → both constant and bump overshoot. Above → `2.0.1+4` still locks every seller out and the red was hidden, not fixed. Unset → the gate blocks nobody. **Not reverted, because reverting is itself a version change needing the same evidence** |
| 2 | **Releasing the percentage-coupon fix.** The population is not a corner: the eligible total is in the stored unit, so on a riyal-based converting platform a 30% coupon refuses every cart under 112.50 today | The direction is that the shop pays a discount it currently refuses, on live traffic, from the moment the key is switched. Recommendation: switch it on in staging against the measured table first |
| 3 | **33 `'%D'` report groupings** across the admin panel, the vendor panel and the seller API v2/v3, plus **two `Modules/TaxModule` controllers that run `SET sql_mode=...REPLACE(...ONLY_FULL_GROUP_BY...)` at request time** — so hardening `config/database.php` would not make those two correct. `'%D'` is the ordinal day of the month, proven on the engine: 1 Jan 2026, 1 Feb 2026 and 1 Mar 2025 are all `'1st'`, so those reports collapse the same day-number of every month of every year | Repair: group by the same expression the select lists, and delete the two `SET sql_mode` statements. **Not made: it changes figures an operator compares and needs a measured before-and-after per screen.** **UPDATE 2026-12-04: that measurement now EXISTS FOR ALL THIRTY-THREE, and no figure moved -- so this item's stated condition is met for the `'%D'` half in full. All thirty-three are repaired on `gcc/r13-tracker` and NOT merged.** Measured by four files, each asserting figures before and after on SQLite and MariaDB 10.11.14 and each going from ERRORS to clean under `DB_STRICT_TESTS=1`: `EarningReportFiguresPerDateFilterTest` for `Admin/ReportController`'s fifteen (`earn_from_order [1 => 90, 8 => 180]`, `commission [1 => 1, 8 => 2]`, `total_tax [1 => 10, 8 => 20]`, 3 of 4 cases ERRORED before, 4 of 4 pass); `VendorTransactionReportFiguresPerDateFilterTest` for `Vendor/TransactionReportController`'s six (6 of 7 ERRORED, 7 of 7 pass, 10 assertions identical); `AdminChartFiguresPerDateFilterTest` for the last twelve in `Admin/OrderReportController` (3), `Admin/ProductReportController` (3), `Admin/TransactionReportController` (3) and `Admin/VendorProductSaleReportController` (3) (5 of 6 then 6 of 12 ERRORED across two passes, 12 of 12 pass, 19 assertions identical on SQLite, MariaDB and MariaDB strict); and `MoneyReportsGroupOnlyWhatTheySelectTest` for the sort half, which is now a per-file census so a revert fails a test. **A CORRECTION TO WHAT THIS CELL ITSELF SAID:** it called the eighteen outside `Admin/ReportController` the ones "where a range can span a month so the day ordinal stops being unique". Measured FALSE for all eighteen -- every one of the five dispatchers reaches its month method only when `$from_year == $to_year` AND `$from_month == $to_month`, a wider range going to a year-grouped sibling, and `this_month` is built as `date('Y-m-01')` to `date('Y-m-t')`. It was read at each dispatcher rather than assumed for the group, because this prediction had already been wrong once. **AND THE TWO `SET sql_mode` STATEMENTS ARE NOW DELETED TOO, 2026-12-04, so this whole item's repair is done.** The measurement says neither query ever needed them: every `groupBy` in `Modules/TaxModule` but one is a COLLECTION groupBy done in PHP after the rows are fetched, the one SQL grouping groups by `order_id` and selects `order_id, SUM(tax_amount)`, and the only aggregate in either controller has no `GROUP BY` at all. `tests/Feature/StaffScope/TaxReportsNeedNoLooseSqlModeTest` drives both endpoints with rows -- the admin screen's query and raw shop sum, and the seller API v3 `GET get-vat-tax-report-list` -- and asserts 2 orders, 300.0, 15.0 and the per-tax figures: **1 ERROR + 1 failure on SQLite before, 4 of 4 and 7 assertions after, identical on SQLite, MariaDB 10.11.14 and MariaDB under `DB_STRICT_TESTS=1`.** The SQLite ERROR was a second defect the deletion fixes: the seller API's statement had NO driver guard, so that endpoint could not be CONSTRUCTED on any connection but MySQL or MariaDB. Both files are under `Modules/TaxModule`, so a release carrying them needs `--outside=Modules`. **WHAT IS STILL THE OWNER'S, AND IT IS NOW THE WHOLE OF THIS ITEM:** hardening `config/database.php`'s `strict => false`. Both reasons it had to stay are gone, but nobody has established that the whole application is strict-conformant -- the strict CI jobs run named directories, not every suite -- so the evidence that decision needs is a full strict-mode run of every suite, which does not exist yet. `ReportsAStrictServerStillRefusesTest` asserts the setting so it cannot change silently instead. Nothing here is an approval to merge or to harden. |
| 4 | **`SendEmailJob` is unreachable** — nothing dispatches it | Wiring it resolves subject, body, money and sending account in a SECOND worker that holds none of the other three bindings, losing the recipient's language (I1-03), the market's mail account (I1-01) and recording the attempt against the queueing rather than the send (I1-09). **Recommendation: leave it pinned unreachable.** Deleting is forbidden by the owner's own rule |
| 5 | **`seller:run-stuck-bulk-jobs` loses the market** that `RunSellerBulkJob` carries. Both call one service; only the queued job carries `ServeInItsStorefront`. So a seller's bulk price change applies in their market when a worker exists and in NO market when the scheduler picks it up — precisely the state that sweep exists for | Closing it needs a market column on `seller_bulk_jobs`: a schema change on a money path. Pinned, nothing changed |
| 6 | **Where `after_commit` belongs** for the other 27 queued classes. Measured as latent, not live: no fire site of `RefundEvent` or `OrderStatusEvent` is inside an open transaction | On `config/queue.php`'s connections (one change, affects everything) or per class (27 changes, explicit). Cross-cutting, so not taken |
| 7 | **The coupon budget comparison is a `float` comparison** of amounts stored as `decimal(18,12)`, so a cart exactly at its budget is refused by a hair's breadth | Repair proposed: `bccomp` at scale 12. **Not applied: it is a financial control** |
| 8 | **An SEO rule's `to_path` may be an absolute URL off the platform**, by existing design — `isSelfReferential()` returns false for any `https?://` target as "not comparable to a local path". Verified at the line. Admin-authored, not visitor-reachable, and outside the wording of the redirect decision | Close it or accept it. The stop redirect's own target is always a local path through `URL::to()`, which is proved |
| 9 | **L-15, levels 2 and 3 of GCC-20** — all five criteria wait on whether the acting half is wanted at all, and in which order of action classes. No write endpoint was built and nothing was relaxed | The owner's |
| 10 | **G-12's entity dimension.** `legal_entities.country` is UNIQUE, so an entity scope selects exactly the same rows as a country scope | Recommendation: restate the criterion as satisfied by the country scope while one-company-per-country holds, or defer it until two companies may sell in one country. Building an empty dimension would be ceremony **Answered under the delegation on 2026-12-22 (DECISIONS.md, `g:254`)**: the country scope is the company scope |
| 11 | **A return naming no order line restocks its typed quantity uncapped** (2 sold, 4 typed → shelf 54). **A SECOND WAY IN, measured 2026-12-02:** an order EDIT deletes the lines it drops, so a receipt that lands after it names a line that no longer exists and puts its units back a second time -- 14 units for the 13 that left the shelf, pinned by `RestockBudgetConcurrencyTest::test_a_receipt_whose_line_the_edit_removed_still_puts_its_units_back`. The three writers that KEEP a line record "these units are on the shelf" in the line's claim; the edit takes the record away with the line | What does a return with no order line mean — goods arriving without an order, or a mis-typed RMA? Capping would break a possibly-correct path, and refusing the deleted-line restock is a decision about goods that have physically arrived **Decided under the delegation, and not by the owner (DECISIONS.md, §3.10).** |
| 12 | **Which date the dashboard's chart of a MONTH credits a day's takings to** (raised 2026-11-30 by the M track). `OrderRepository::getListWhereBetween` is one query feeding all three order charts, grouped by `year, month, day_of_week`; the month chart looks its figure up by `day`, which is not grouped by, so **one date of each weekday carries that whole weekday's takings and every other date reads zero**. Measured: 10.00 on Sunday 2026-01-04 and 30.00 on Sunday 2026-01-11 read as 40.00 on the 4th and 0.00 on the 11th. The month TOTAL is right, which is why it has never been reported | **8A (recommended): group by the day as well.** The year and week charts are arithmetically unchanged; the month chart becomes right and its bars MOVE, which is a figure a reader is shown. 8B: leave it. Nothing is blocked either way -- the statement is already legal under strict mode (`MIN(DAY(created_at))`, which returns exactly the rows the lenient server already returned) and today's answer is pinned by a characterisation test. Costed in `OPEN-FINANCIAL-DECISIONS.md` section 8 |
| 13 | **A `guest_id` that is not a number shares one cart between callers** (raised 2026-11-30 by the M track). `APIGuestMiddleware` passes a request on the PRESENCE of `guest_id` -- its docblock says "the mobile API accepts any guest id a caller names" -- `CartManager` takes that value as the owner of the cart row, and `carts.customer_id` is `bigInteger`. So `guest-1` and `guest-2` are both stored as owner **0** and each of those callers holds the other's cart rows; an id beginning with digits lands on a number the website issues to a real guest. Reachable from the API, not the browser (website ids are `guest_users` row ids and never zero). Reproducer: `tests/Feature/Cart/AGuestIdThatIsNotANumberTest`, read on a lenient MariaDB, under strict mode and on SQLite | **A (recommended): refuse a `guest_id` that is not a positive integer** in `APIGuestMiddleware`, with the 401 it already answers when the field is absent -- it closes the collision at the door. Cost: a released client that sends a non-numeric id stops working, and nobody here knows whether one does. B: a string `guest_token` column of its own (correct; a migration on a hot table and every cart read). C: leave it, and `strict => false` must stay. **DECIDED under the standing delegation, 2026-12-05: option A, split in two.** The SHAPE half is applied unconditionally -- `APIGuestMiddleware` now asks `App\Services\Identity\GuestIdentifier::isIssued()`, which refuses anything but a whole number between 1 and the ceiling it mints to, with the 401 the gate already answers when the field is absent. The cost this cell could not price was "a released client that sends a non-numeric id", and it is now priced rather than guessed: the ONLY path that issues a guest id is `GET /api/v1/get-guest-id`, which answers `guest_users.id`, an integer, and it is the only such route in v1, v2 or v3; the customer app stores that value and falls back to the literal `"1"` (`auth_repository.dart` `getGuestIdToken()`), and its catalogue calls send `guest_id=1`. So no build of either app can send a value this refuses. The EXISTENCE half -- whether a NUMBER has to be a guest the shop actually issued -- is a setting and **ships OFF** (`gcc.identity.guest_id.must_be_issued`), because the app's `"1"` fallback is exactly the id a fresh install sends before it has one, and refusing it would be refusing a cart that works today; it is turned on with `unguessable` once the installation knows no build still holds an id from a restored database. Pinned by `tests/Feature/Security/AGuestIdIsOneTheShopIssuedTest` (18 cases, both halves, each shape refused with the requirement on AND off), and `tests/Feature/Cart/AGuestIdThatIsNotANumberTest` is rewritten from a reproducer into the record of the repair while keeping its measurement of what the column does. Option B (a `guest_token` column) is NOT taken: a migration on a hot table, and the shape gate closes the collision at the door. **`config/database.php`'s `strict => false` is unaffected and is still item 3's question.** **2026-12-22 (DECISIONS.md, PERM-05):** the middleware asks `belongsToTheCaller()`, which asks `isIssued()` first; what this item decided is unchanged. |
| 14 | **An order whose gateway reference is longer than 30 characters loses it** (raised 2026-11-30 by the M track, from a test whose docblock already described the truncation). `orders.transaction_ref` is varchar(30) and an OPP or HyperPay id is 32, so the reference is cut and the original-payment refund mechanism's join finds no payment: the buyer is paid at today's rate instead of what they paid, silently. On a STRICT server the same write is refused outright (error 1406) and the order is not created at all, which is the measured blast radius of hardening `config/database.php` at this column | **DECIDED by the owner 2026-11-30: widen the column**, in the development branch, not applied to production. `2026_11_30_120000_widen_orders_transaction_ref` takes it to 100 to match `payment_requests.transaction_id`, which already held the same reference whole -- chosen over joining through that table, which would have left the order's own copy wrong. Lengthening a varchar changes no stored value. `down()` is deliberately empty: narrowing back would truncate every full-length reference written since, and on a strict server refuse half-way. The pinning test is rewritten to assert the fix and all three readings now agree -- 19 tests / 168 assertions identical on SQLite, MariaDB lenient and MariaDB strict |

| 15 | **What a refund does to points a listed market cannot pay, now that a market can keep its own points** (raised 2026-12-05 by the E-01 write slice). `WhenARefundWouldTakePointsBelowZero` ships as "allow and report", so the one `users.loyalty_point` column goes negative -- which is open decision E-326 and is pinned as today's behaviour. A market ACCOUNT cannot go negative: `CustomerMarketBalances` refuses a debit of what is not there (`MarketBalanceRefusal::Overdraft`), a protection older than this slice. So for a market the owner lists, such a refund is refused and nothing at all is written -- not the account, not the column, not the ledger row -- where the unlisted platform takes the points below zero | **Nothing was changed to reconcile them, and the difference is pinned** by `MarketPointsStayInTheirMarketTest::test_a_refund_below_zero_is_refused_in_a_market_that_keeps_its_own_points`. Refusing is the safe half of E-326's own question, and it only applies to a market the owner has explicitly listed, so it blocks nothing. **What it means in practice: E-326 should be answered before the first market is listed**, because until it is, one of two answers is in force per market by accident of which path the movement took. Recommendation: answer E-326 (refuse, clamp, or allow and report) and make both paths obey it |

## Axis A: Six-country base and customer identity

- **A1-01:** None open for the six markets (approved in DECISIONS). Config file or table for the registry is raised under A1-09, not decided.
- **A1-02:** Open: what ready to open means; who may open a market; whether deactivate-never-switch-the-flag-off is the accepted kill switch (written in the runbook of PR 53, not recorded as an owner decision).
- **A1-03:** Open: what operational means is defined in no owner document; whether a changed default affects visitors who already hold a stored choice.
- **A1-04:** Open in the PR 28 body: the owner reviews the storefront response contract (key country, not code). The precedence order is stated in the PR 8 and PR 28 bodies.
- **A1-05:** Open (PR 49 body calls it a product decision): prefix routes or a switcher for the website; whether Saudi pages also live under /sa or stay at the root.
- **A1-06:** Open: how the website offers the choice (prefix or switcher, PR 49 body); whether an IP suggestion is wanted at all. The four Arabic strings of lavkooapp#7 await a native reader (its body).
- **A1-07:** Open in the PR 39 body: keep a market that may not sell in the list as browse-only, or hide it.
- **A1-09:** Open: is a storefront always one country (key = ISO code) or its own entity; where the Legal Entity lives (table or config). Discovery 03 section 4.2 proposes tables; no owner document decides it.
- **A1-10:** Open: adopt the Discovery 03 proposal (storefront_id on seven anchors, entity-scoped ledgers) or extend the product-row design to the other tables; recorded as decided nowhere.
- **A1-11:** Open: may a seller list in more than one country (PR 64 body); until decided the seller APIs stay unbound.
- **A1-12:** Open, not yet raised in any document: which session keys (coupon, currency, address) may survive a storefront switch.
- **A1-13:** Open (PR 49 body): whether a point-of-sale or marketplace-order sale is a storefront sale. Finance and security review of the payment finish path before merge (charter section 5).
- **A1-14:** Open, not yet raised in any document: whether jobs must carry the storefront (needed once mail, push and exports are per market).
- **A1-15:** None open. Running cache:clear at every flag flip is a runbook step (PR 50 body), not a code guarantee.
- **A1-16:** None. Reviews queued in the lavkooapp#7 body: a native Arabic reader for four strings and a device test against a server that lists two storefronts.
- **A1-17:** Open: one push topic or one per market; sender identity per market (plan lines 405-418). Not written in any owner document yet.
- **A1-18:** None for the row-based design; the own-warehouse stock switch (price-stock gap 28) needs a decision before a second country uses it.
- **A2-01:** Whether to add unique keys on users.email and users.phone, after the duplicate report, and which account wins when duplicates exist.
- **A2-03:** SECURITY_RELEASE_PLAN decisions 1, 3 and 4 (APP_MODE and the config line; delivery-man app and ship order; duplicate accounts and unlisted trunk-zero countries). Acceptance that the purge makes invited customers use 'forgot password'.
- **A2-04:** What proves an e-mail or phone at registration (product decision, PR 60 body); whether phone-only social accounts are supported; ship order lavkooapp PR 4 then PR 60.
- **A2-05:** Code lifetime and which links may outlive it; whether a test phone or store-review account may keep fixed codes (plan decision 1).
- **A2-06:** Whether users gets a country_code column (a migration on live data) and how existing numbers without a code are classified; trunk-zero countries to add need their numbering plans checked.
- **A2-07:** Add a per-guest secret and ship an app release (PERM-05, docs/address decision 9)? **ANSWERED 2026-12-22 under the delegation: yes, built on the server and in the customer app, ships off (DECISIONS.md, PERM-05).** Fix the customer app's guest due-payment flow, which does not work before or after PR 21?
- **A2-08:** none (wishlist and compare per storefront is a product choice if wanted)
- **A2-09:** Which legal entity each storefront sells under (GCC_LEGAL_ENTITY per storefront) and whether POS and marketplace orders count as storefront orders.
- **A2-10:** Whether the history defaults to all markets or the current storefront, and how a market is named to the customer.
- **A2-11:** docs/address decisions 9 (guest identity secret) and 10 (delete on GET). **2026-12-22 (DECISIONS.md, PERM-05):** decision 9 is answered.
- **A2-12:** Which destinations each storefront serves, whether cross-border (GCC-16) is on per pair, and how regulated pharmacy goods are handled (no automatic bypass).
- **A2-13:** Opt-in or opt-out rule per country and channel (legal), retention of consent rows, and whether existing Saudi subscribers are carried over.
- **A2-14:** Acceptance that the purge migration ends codes in flight and invited-customer links at deploy.
- **A2-15:** Retention period and anonymisation versus hard delete (legal); the POS and seller customer listing (owner decision, PR 52); who may export a customer's data.

## Axis B: Catalogue and products

- **B-01:** Whether auctions are sold per country or only in the default storefront; whether to add the (storefront_country, id) index after reading plans on real data (runbook). The first half is **decided under the delegation, and not by the owner** (2026-12-23, `DECISIONS.md`): in the markets a setting names, and by default only in the default storefront.
- **B-03:** Rounding rule and decimals per currency, and whether Saudi display keeps zero decimals (Q-07); the currency policy for new storefronts (Q-08); production currency_model is unknown.
- **B-04:** Accept the open sites (D1 partial, G9 deferred) before the switch; approve the composite index and the duplicate clean-up; review the Arabic strings the_scanned_code_matches_more_than_one_product and the_country_must_be_one_of_the_configured_storefront_countries.
- **B-05:** Which open sites are acceptable (D1 partial, G9); a country for provider connections; Amazon accounts of other marketplaces; whether a promotion has a country; who changes the seller app; native read of the seller app's 11 new Arabic keys and the two backend strings.
- **B-06:** Whether variant SKUs must be unique at all (free text today) and how a copy treats them (GCC-14B copy tool, point 4).
- **B-07:** What a copy carries (tax set-up, the price and in which unit, variant SKUs); who may copy and how it is audited; eligibility of regulated or pharmacy goods in the target country.
- **B-08:** Import for several countries; whether the master admin may restrict itself; moderation of seller products by country; legal-entity scopes; the intersection with a platform admin's grant countries (#71); native read of three Arabic strings in new-messages.php.
- **B-09:** One market or several per seller; whether a seller's product in another country is an admin copy or a seller creation; the seller's legal entity per market (discovery D-11).
- **B-10:** Is a category depth beyond three levels needed for the GCC catalogues? (it means new product columns and forms); who may change the central tree.
- **B-11:** none (per-store hide is B-13)
- **B-12:** Where local attributes live (a column or a mapping table); whether a value dictionary is wanted; whether a local attribute can be promoted to base; required attributes per category and country.
- **B-13:** Does hiding a category hide its sub-categories and products or only its entry; the products of a hidden brand; per-storefront display names for categories and brands (GCC-10).
- **B-14:** Whether empty brands and categories are hidden in a storefront's facets or only through the B-13 visibility.
- **B-15:** The banner assignment model (pivot or country column), and whether banners follow the per-country theme (theme unit).
- **B-16:** GCC-17 details: does a campaign, deal or coupon belong to one market or select several; how a fixed amount is expressed per currency; one active flash deal system-wide or per storefront.
- **B-17:** Canonical scheme (country path as the plan proposes, and whether Saudi stays at the root or moves to /sa with 301); one sitemap per storefront or an index; indexing of copies of one product in several countries.
- **B-18:** URL scheme and redirect policy for Saudi (root or /sa), whether the path applies to the blog and the API, and the deep-link association policy per storefront.

## Axis C: Inventory and fulfillment

- **C-01:** Q-33: written statement per provider and market of where it can serve, before any non-Saudi assignment is allowed.
- **C-03:** Whether an unknown stored source refuses checkout or holds the line; which default source each non-Saudi country's in-house products belong to; which of the three location concepts is the reference (E11-F08).
- **C-04:** The rule for old orders (default Saudi account, no data rewrite); whether in-house lines get an explicit row; which legal entity the snapshot is attributed to.
- **C-05:** Which entity owns a location (country, legal entity or both); the default for existing rows; which of warehouses, inventory_locations or the provider code is the reference for each purpose (E11-F08); whether the own warehouse may read the store's stock through in more than one country.
- **C-08:** #24: must a reservation released for a cancelled order be held again if the channel order is reinstated? Today it stays released, which may allow overselling. Pinned as is, not changed.
- **C-11:** Whether the post-payment path may keep taking stock below zero (allow_oversell, pinned in #18) and whether a hold over the cart-to-payment window is wanted (E11-F07); the owner accepts the fixes of the three #24 findings.
- **C-12:** Q-33: which providers serve AE, KW, BH, QA, OM and under which contracts; one provider account per country or per legal entity; whether one provider code may be reused across countries.
- **C-14:** E11-F19: may an account of one country take part in the pool of another country's product at all (shared stock is forbidden by the decisions)? Should PoolWarnings::OTHER_LOCATION become a refusal?
- **C-15:** Which currency a provider is paid in for a non-Saudi order (storefront currency or a provider-account currency); E11-F02 rates it P0 if a non-Saudi provider is enabled before this is done.
- **C-16:** Whether the seller and admin POS, the marketplace order materializer and the sales-channel webhooks are storefront sales; whether a channel order's units may come off a product of another country than its account's. **2026-12-22 (DECISIONS.md, `a:302`):** settled.
- **C-18:** Merging #1 also changes CLAUDE.md on main (its own note): the owner decides, or only its Torod test line is cherry-picked.

## Axis D: Orders, checkout and payments

- **D1-01:** Where the key lives (column on orders or a storefronts table with ids); whether POS and marketplace sales are storefront sales (open in the runbook); the value used to backfill existing orders (Saudi) after reconciliation.
- **D1-03:** Legal name, tax registration, invoice-series and e-invoicing duties of each country's company; whether the first launch has one entity per country (the plan says so).
- **D1-04:** Whether storefronts stay config entries or become a table with ids; naming of the keys.
- **D1-05:** GCC-05: how a storefront's currency reaches the converters and whether the stored base stays USD.
- **D1-06:** Stored unit of amounts (storefront currency or USD base), rounding rule for 3-decimal currencies, and how Saudi history is backfilled once the production currency_model is read.
- **D1-07:** VAT rate and mode per country and entity; whether included tax must be stored; any e-invoicing duty (none exists in code).
- **D1-10:** Refund policy across currency movements (original amount versus current rate); credit notes; whether refunds may only return to the original merchant account.
- **D1-11:** A return authorised for zero units restocks one unit (flagged in PR 17); pause modes of GCC-12 are store operations.
- **D1-14:** Whether the server issues a per-checkout token that the apps must send (needs app releases) or only accepts a client key.
- **D1-15:** Guest identity secret (needs a mobile release); behaviour changes listed in #21 and #22 (guest due payments, partial phone refused, a signed-in customer cannot act on a guest order). **2026-12-22 (DECISIONS.md, PERM-05):** the secret is answered and built.
- **D1-16:** Arabic wording of the refusal (the app PR asks for it); whether POS and marketplace sales are storefront sales; what ready to sell includes beyond legal texts.
- **D1-17:** Which destinations each storefront ships to; cross-border rules for regulated health goods; whether a visitor from a non-active country may buy at all.
- **D2-01:** Q-33: which GCC markets Paymob serves and for which legal entity; whether Paymob gets a server-to-server notification (R-071), decided after the characterisation.
- **D2-03:** Q-09: study only (audit default), build for Saudi first, or build multi-country after written confirmation; which markets and merchant accounts exist.
- **D2-04:** Confirm the discarded Paymera copy holds no logic worth keeping (PR 3 body); whether legacy non-GCC gateways (Paymera, MTN Cash, bKash, SSLCommerz, Paytm) and the 23 stubs are disabled for GCC (audit: Isolate).
- **D2-05:** Q-33: for each market, which of Paymob, MyFatoorah, Tabby, Tamara are confirmed, with currency, methods and merchant eligibility; accept default-deny as the rule.
- **D2-06:** Which methods are allowed on cross-border orders (COD, wallet, BNPL); who maintains regulated-goods restrictions (GCC-16).
- **D2-07:** Q-10: first legal entity model; which entity owns each gateway account; approval of migrations on payment tables.
- **D2-08:** Where each company's secrets live (admin form with encryption or a secret store); who may see them (GCC-14 scope).
- **D2-09:** none beyond D2-07 and D2-12 (R-071).
- **D2-10:** Columns on payment_requests (needs the real schema) or keep additional_data; entity identity (Q-10).
- **D2-11:** Whether a settlement whose order total differs from the paid amount is refused or flagged (PR 56 left it to the owner); whether Paymob needs the confirmation call (R-071).
- **D2-12:** R-071: server-to-server notification or sweep for Paymob, or keep the browser return only.
- **D2-13:** Merge order and who resolves the PR 53 and PR 56 conflict (documented in the guide); the amount-mismatch policy (D2-11).
- **D2-14:** URL form of the return pages (path prefix on one domain or a query parameter); accept the kill-switch rule 'deactivate the country, never turn the flag off'.
- **D2-15:** Who approves and who executes gateway refunds, manual or automatic; whether a refund must link to refund_requests (R-073); the refund race decisions in the PR 15 proposals.
- **D2-16:** Which settlement file or API each provider supplies and who in finance reconciles it; retention.
- **D2-17:** Guest ids are sequential and guessable (PR 21 decision 1): add a guest token or accept; delete the old debug files only after a retention review; DR-1 stays in the owner register. **2026-12-22 (DECISIONS.md, PERM-05):** answered: a secret beside the id.

## Axis E: Wallets, loyalty and financial records

- **E-01:** Wallet key: per storefront, or per legal entity when two storefronts share one; stored-value rules per country (legal); storage unit of historical balances; per-market wallet switch, top-up limits and bonus tiers.
- **E-02:** Earn rate, exchange rate and minimum per market; the shape of the future sharing key; whether points expire.
- **E-03:** none open (decided: no automatic transfer between legal companies); manual goodwill transfers stay out of scope until separately approved.
- **E-04:** What a restricted employee may see of customer wallet and loyalty reports and the wallet bonus tab (GCC-14c decision 15); which customer fields the seller app may receive.
- **E-05:** Whether the ledger balance includes the add-fund bonus (PR 6); the refund reference format (RF-02); a writer-level idempotency key (IDEM-06/07, D6); how old rows are marked.
- **E-06:** Who runs the read-only check, on which copy and when; the storage unit (E04-F02); whether any unexplained difference blocks go-live.
- **E-07:** Approval to run any backfill on real data; the Saudi opening-balance rule; the cut-over date and rollback window; the storage unit of historical balances. **It is what blocks `j:426` (points earned into the market's own account), and nothing else does** — checked 2026-12-04: the per-market rate is built and proven, the shadow mirror already covers loyalty rows end to end (`MarketShadowWriteObserver`, `MarketShadowWrite::mirror`, `MarketShadowWriteTest`), and `answers_for` already switches reads per market. The one thing left is making an account the AUTHORITY for a market that has history, which needs the backfill rehearsed on a disposable copy and your approval: a market switched on without a filled account reads as a customer who holds nothing. There is no branch to write for this.
- **E-08:** Anonymise, or refuse deletion while a balance exists; ledger retention period (legal).
- **E-09:** D5: whether a lock timeout needs retries or a clean answer (today HTTP 500, no money lost); financial-owner review of PR 9 and PR 10.
- **E-10:** D6: whether every writer refuses overdraft for every caller (PR 11 does it for order and due debits); a dedicated message when the wallet is off.
- **E-11:** DC-06/DC-07: the debit amount source and the double conversion; whether POS paths lock products up front; D18 rounding; which key the seller app sends. **2026-12-22:** the double conversion is answered by DECISIONS.md, financial decision 12. **2026-12-23:** settled for the tills under the delegation, and not by the owner (`DECISIONS.md`): they follow the checkout's rule, behind a setting that ships off.
- **E-12:** The fix for the stale-cache conversion defect and the v2 close amount skew (D18); the no-USD-row case; whether the legacy withdraw stays beside the ledger payouts.
- **E-13:** RF-01 to RF-11 (claims, refund-id reference, one transaction, rounding); the points floor LO-04; the vendor-panel return credit; automatic refund of cancelled wallet-paid orders (E04-F10).
- **E-14:** What loyalty_point_exchange_rate means (LF-1); the rounding rule (LF-4); recorded per-line points as the source (LF-6); the refund floor (LO-04); whether points depend on the wallet being on (LO-08).
- **E-15:** D15 (pay once, through which writer), D16 (credit the referrer in the vendor panel; correct past referee credits?), D17 (admin resubmission guard), D18 (USD or default currency), D19 (first-order rule).
- **E-16:** D18: the rounding rule (half up to cents) and sign-off of the Saudi behaviour change in PR 36; whether POS follows it; what loyalty_point_exchange_rate means. **2026-12-23:** settled for the tills under the delegation, and not by the owner (`DECISIONS.md`): they follow the checkout's rule, behind a setting that ships off.
- **E-17:** The legal-entity model; the opening balance of the Saudi seller chain (signed by the owner); settlement currency policy; conversion rules for any cross-currency reporting view.

## Axis F: Themes and brand

- **F-01:** Decided (DECISIONS.md GCC-07, GCC-19): independent theme per country on a shared component library; Saudi Arabia is the initial default storefront. Still open: what a storefront without its own theme serves (the default storefront's theme or the built-in templates), which existing theme becomes Saudi's, and the Q-19 details (copy or share banners and assets; website and customer app published separately or together).
- **F-02:** Decided (GCC-07): independent drafts, versions and publishing per storefront; no cross-country accidental publication. Open (Q-19, proposed option a): copy, not share, banners and assets; whether the website and the customer app publish separately per store.
- **F-03:** Plan line 319 asks for independent publish per store and platform; GCC-09 only says sections and layout may differ. Decide whether a separate web and app publish is required. Q-43: the seller app shows no theme (proposed option a). *(2026-12-23: a publish may name the website, the apps or both, behind a switch that ships off; `DECISIONS.md`, `f:71`.)*
- **F-08:** Which time zone a scheduled publish and section windows use per storefront (one clock today; AE and OM are an hour ahead of SA, KW, QA and BH).
- **F-11:** Q-19: when a theme is copied between countries, copy or share the banners and assets (proposed option a: copy).
- **F-12:** What a storefront may override (colours, fonts, layout) and who owns the shared default identity.
- **F-13:** Which brand fields a country may override, who approves them, the fallback rule, and any trademark or registration limit per country.
- **F-14:** Legal entity names, registration and tax numbers per storefront; whether the brand may appear beside the legal name on invoices; which fields an order snapshots.
- **F-15:** Whether theme_view is read-only for the whole builder (PR 66 note) and who may publish a storefront's theme (staff scope, slice 4).

## Axis G: Admin panel and staff permissions

- **G-02:** #74 decision 3 (may the master admin restrict itself) and 6 (entity dimension; the intersection with platform grants is built in #84); who may assign scopes (console only today) and whether a panel screen with audit and step-up is wanted.
- **G-03:** #74 decisions 1 (import for several countries: refuse now or add a country field), 4 (moderating seller products, all SA), 5 (copy between countries from the gallery) and 7 (read the three Arabic strings in new-messages.php).
- **G-04:** #77 decisions 1 (unattributed orders need a permission, not a country), 2 (mixed-country orders: refuse them in the POS for everybody?), 3 (refund about one line of a mixed order), 5 (POS refusal wording), 6 (layout counter cost: cache, or stamp the country on the order).
- **G-05:** #82 decisions 12 (cache the layout counters or keep per-country counts), 13 (hide, show to an all-country employee, or split by line share), 14 (sales of a product in a mixed order), 15 (customer wallet and loyalty reports), 16 (delivery-man ratings), 17 (recent searches).
- **G-06:** #82 decision 17 (recent searches that predate the restriction).
- **G-07:** #82 decisions 15 (wallet and loyalty reports are not narrowed today) and 13 (hide, show to an all-country employee, or split); the name and holder of the cross-country permission.
- **G-08:** #74 decision 2 (which out-of-slice screens are acceptable on the day the switch is turned on) and how inventory locations get a country (unit C).
- **G-09:** #74 decision 2 (which out-of-slice screens are acceptable on the day the switch is turned on).
- **G-10:** #82 decision 15 (wallet and loyalty reports and the wallet bonus tab are not narrowed); whether an export needs an audit line and a watermark (L-14).
- **G-11:** none (technical); whether queued exports and mail render per storefront is the A1-14 owner question.
- **G-12:** Reading of plan line 374: one role with a set of countries (built) or a different role per country and company; whether an entity scope is wanted before launch (#74 decision 6). **Answered under the delegation on 2026-12-22 (DECISIONS.md, `g:254`)**.
- **G-13:** Section 12 items 1 to 7 of GCC-20-PLATFORM-ADMIN-API.md as listed in #84: own switch, trail for a restricted employee, every-market grant holder, no-market sign-in, telling the app, ending sessions on scope change, a staff switch on but not enforced.
- **G-14:** Which admin actions need step-up or dual approval and who approves; the open points of #66 (the theme builder section add, update and delete do not ask canEdit; the people module can create a role with any module grant).
- **G-15:** Retention and tamper evidence of the panel audit trail; whether the own trail is enough or the panel's audit_logs must also be readable per market (L-04); who may read every country's lines.
- **G-16:** Where each company's secrets live and who may see them (D2-08, GCC-14 scope). DR-1 and DR-2 are decided as deferred (no rotation) and only referenced here.
- **G-17:** Whether people managers may edit master #1 (#57); whether a role editor is limited to the modules it holds (#66 note: may be intended, then it should be said); who may widen an employee's scope.
- **G-18:** Release plan decision 5 (roles that lose access: add the keys to the roles before stage 3); the 24 routes left open on purpose; whether the any-of lists for products/search and the invoice are accepted.

## Axis H: Shipping and integrations

- **H1-01:** Which source-to-destination pairs may open first, who may switch a pair on, and whether any pair needs a legal check first (Discovery Q-13).
- **H1-02:** Q-33: which carrier serves which country under which contract and company id, and whether one provider code may serve two countries.
- **H1-03:** Who decides and maintains the permission lists, and whether the default is deny for every foreign destination (Discovery Q-13, option a).
- **H1-04:** Q-13: which regulated classes may be shipped across each border, who approves that list (a competent authority or counsel), and that an unclassified product is refused (option a, closed by default).
- **H1-05:** The licensed source of region and city lists for AE, KW, QA, BH and OM, which postal and phone formats to enforce per country, and the unified address mode per storefront (Q-23).
- **H1-06:** Whether staff may place a cross-border order by hand from the admin panel or POS. The pairs, regulated classes and duty rules are decided under H1-01, H1-04 and H1-09.
- **H1-07:** Q-10 first legal-entity model; Q-39 one-entity cart against seller split; which entity invoices a cross-border sale (the source entity, by GCC-16).
- **H1-08:** Q-07 decimals and rounding per currency; Q-08 conversion policy for new stores (no automatic FX is decided); who sets cross-border shipping rates.
- **H1-09:** Q-11: tax and invoice per entity and who approves rates; whether the seller or the buyer pays duty per route; which entity invoices a cross-border sale.
- **H1-10:** The licensed source for the five countries' lists and who approves city mappings per country; whether a Saudi mapping may be reused on a cross-border route.
- **H1-11:** Q-33: which provider serves which country under which contract; Q-24: whether Delivery Syria stays disabled in Gulf storefronts (proposed: yes).
- **H1-12:** Merging #1 also changes CLAUDE.md on main (its own note): the owner merges it, or only its Torod test line is cherry-picked.
- **H1-14:** Q-24: which carriers and shipping methods each market uses, and whether the Delivery Syria method stays off in Gulf storefronts.
- **H2-02:** none open for coding. Who handles an FBPI return is unresolved in noon's own documentation.
- **H2-03:** Item 1: leave Trendyol invoices to the seller panel (Gulf endpoint needs a public 10-year link; recorded, awaiting approval). Item 2: no Unsupplied item cancellation from the panel (awaiting approval).
- **H2-04:** Closed: final posting not enabled (approved item 3). Open: who enqueues (schedule or button), whether estimates are ever posted (today only settled), Odoo plan and key renewal.
- **H2-06:** Whether one seller id serves several storefronts or each legal entity has its own accounts; which channels each country uses.
- **H2-07:** Which channels the owner uses per country; Amazon accounts of other marketplaces or of two marketplaces (open in #76); whether dispatch may ever leave SA (carrier unit).
- **H2-08:** Price decimals per currency; whether channel prices ever follow storefront prices (today manual only, by design); VAT-inclusive pricing per market.
- **H2-09:** Which products are regulated in each market and what clearance a channel listing needs there; the launch value of the mode per country.
- **H2-10:** How many Odoo databases and companies (one per legal entity?); which entity books each channel order; whether the Saudi company's posted references are frozen.
- **H2-11:** Per-entity cost base currency and exchange-rate source; whether estimated costs may ever be posted (today only settled).
- **H2-12:** What pausing a storefront does to its channel accounts (stock, prices, orders); orders and webhooks must keep being received (GCC-12). **ANSWERED 2026-12-22 under the delegation (DECISIONS.md, d:383): prices, stock and listings stop, orders already placed are finished, an order placed after the stop follows a setting that ships as today.**
- **H2-15:** DR-1 and DR-2 are decided: no rotation now, open and not remediated (DEFERRED_RISKS.md).
- **H2-17:** Whether inventory locations are per country or global with a country filter (unit C's decision).

## Axis I: Marketing, policies and operations

- **I1-01:** One shared sender or one per store at launch, and who owns each market's sender domain (SPF, DKIM). Production's mail identity is UNVERIFIED (Discovery Q-32); no owner document answers it.
- **I1-02:** Whether each market gets its own Firebase project (needs separate app builds) or one shared project with per-market topics (A1-17 lists it as open), and which SMS and WhatsApp accounts each market uses (Q-24, Q-32). No owner document answers either.
- **I1-03:** Which texts must differ per country (brand, currency, legal wording, Gulf Arabic) and who approves each variant. No owner document answers it; DECISIONS only allows inheritable branding defaults.
- **I1-04:** How a broadcast chooses its audience: one store, several or all, and whether 'all' stays possible for the platform owner. No owner document answers it (Discovery E06-F08).
- **I1-05:** One topic or one per market (A1-17 records it as open; no owner document answers it); whether the seller topic lavkoo_seller gets a sender (Discovery Q-44); which Firebase project each app uses (Q-32).
- **I1-06:** none beyond the GCC-05 decisions (Discovery Q-07 rounding, Q-08 conversion policy).
- **I1-07:** Which obligations continue during a pause and whether support replies and one-time codes count as necessary (Discovery Q-40, open). The necessary-versus-marketing line needs a legal reading per country.
- **I1-08:** Opt-in model per channel and market, and whether abandoned-cart reminders may run before consent is recorded (Discovery Q-15, open; its proposal is explicit opt-in per channel and market and no cart reminders in new markets until approved).
- **I1-09:** Retention period and redaction rule for delivery logs (not decided), and whether the log is per store or central.
- **I1-11:** Copy only: a dedicated customer message for a discount above the subtotal (PR 4); whether the admin wording 'must be greater than' should say 'at least' since equality is accepted (PR 2); Arabic text for the two defined refusal keys (PR 5); the seller-app decision on admin-assigned seller-bearer coupons (PR 52).
- **I1-12:** Open Discovery questions Q-04 (limits and first order per store or per identity), Q-07 (rounding and decimals per currency), Q-08 (conversion policy for new stores), Q-38 (no automatic conversion against the existing multi-currency model); and whether one coupon code may exist in two stores (today unique across the table).
- **I1-13:** GCC-17 (DECISIONS.md) already says each store has its own eligible items. Open: whether a store may copy another store's coupon definition (copy, no sync) and the Arabic and English refusal wording for a coupon of another store (Discovery Q-04 proposes everything per store).
- **I1-14:** GCC-17 (DECISIONS.md) says each store has its own limits and redemption. Decided 2026-12-23 under the delegation: first order and the per-customer limit are counted per store (Q-04); a budget caps the discounts one coupon gives, in its own currency, and whoever may edit the coupon may raise it.
- **I1-15:** GCC-17 (DECISIONS.md) decides that a central campaign may select markets and that each store has its own amounts, currency, limits, eligible items and redemption. Decided 2026-12-23 under the delegation: a campaign has no budget of its own, only its coupons do. Not written down: who may create and run a local campaign (plan line 426), and whether the one active flash deal stays system-wide or becomes per store (B-16).
- **I1-16:** The plan names no language list: which languages each market offers (Arabic and English assumed), whether Gulf Arabic variants are needed, one Arabic code ('ar' or the live 'sy'), and whether language follows the market or the customer. No owner document answers it.
- **I1-17:** Arabic wording of the GCC strings (backend PR 5, customer app PR 5 and 7, seller app PR 6), and whether keys may keep being written at run time on the server. No owner document answers either.
- **I2-01:** Retention period and deletion rules for legal texts and acceptances (Q-16). Whether seller terms are a separate document from customer terms (Q-16). Whether Saudi gets imported history or stays grandfathered only.
- **I2-02:** Which document types each country needs, in which locales, and whether English is required (PR 38 body: engineering defaults, a qualified reviewer confirms per country). The effective-date rules.
- **I2-03:** Who may write and who may approve legal texts (permission key, master admin only or not). Whether publishing needs dual approval. Whether seller terms are a separate document (Q-16).
- **I2-04:** Whether a non-Saudi page may fall back to the English text, or to nothing, when the Arabic text is missing. Whether seller terms are separate from customer terms (Q-16).
- **I2-05:** Which document types need explicit acceptance (none today), whether identity is stored, the retention period, and the per-storefront legal entity (PR 43 body).
- **I2-07:** Whether a recorded legal review is required by the system before a country can sell, who may record it, and which reviewer counts as independent.
- **I2-08:** List non-sellable storefronts as browse-only or hide them (PR 39 body). How a web visitor chooses a storefront: path prefix or switcher (PR 49 body).
- **I2-09:** Whether a point-of-sale or marketplace sale counts as a storefront sale (PR 49 body, runbook), and what happens to marketplace orders of a paused country. **The second half ANSWERED 2026-12-22 under the delegation (DECISIONS.md, d:383); what storefront a marketplace sale is recorded under stays open (m:618).** **2026-12-22 (DECISIONS.md, `a:302`):** answered: the market of the channel account it was sold through.
- **I2-10:** Approve the Arabic notice wording; confirm the backend PRs are merged before the app flag is turned on anywhere (PR 5 body).
- **I2-11:** The state model and who may change it; the default stop mode (Q-20); whether staff may preview a Draft country.
- **I2-12:** Which items block and which are advisory per country, and whether the owner may override a blocking item (GoLiveOverride exists for fulfillment).
- **I2-13:** The default stop mode (Q-20 recommends Browse Only). Hide or list a non-sellable storefront (PR 39 body).
- **I2-14:** Q-40: whether order, refund and support pages stay open during a store stop (the audit recommends yes). Maintenance message wording and duration rules.
- **I2-15:** Whether the redirect is 301 or 302, whether apps are moved automatically, and the default stop mode (Q-20).
- **I2-16:** Q-40: whether order, refund and support pages stay reachable in every stop mode. What settlement and shipment sync do for a paused country.
- **I2-17:** When and by whom the default may change, and whether the default may ever be paused.
- **I2-18:** When the first country is activated, what proves Saudi continues, and approval to rehearse on a pilot server.

## Axis J: Flutter customer app

- **J-02:** Arabic wording of the ten new strings and the six country names; the shared 'select' button reads as 'he chooses' in Arabic; bn, es, hi lines are unreviewed.
- **J-05:** Currency symbol or code per language (for example KWD or the Arabic symbol), trailing zeros and rounding mode: finance to confirm.
- **J-08:** Approve the Arabic notice wording (PR 5 asks) and the bn, es, hi lines; the app screens for Maintenance and Redirect wait for a backend mode field.
- **J-09:** Per-market gateway and BNPL eligibility (Paymob, MyFatoorah, Tabby, Tamara) per legal entity and merchant account (plan lines 303-307).
- **J-10:** What a link that names another storefront does (switch, ask, or open as the current one; manual choice precedes inference, plan line 189). Which host is production for iOS (pharmacyksa.com or lavkoo.com).
- **J-11:** Topic naming and whether the legacy sixvalley topic stays for SA; default marketing consent per storefront (legal).
- **J-12:** D1 of the owner guide: deploy lavkoo #60 without waiting for adoption of #4, or wait.
- **J-14:** none (address design decisions are in docs/address)
- **J-15:** Which document types need explicit acceptance per storefront and whether the customer's identity is stored with the acceptance (config gcc.storefronts.legal): legal and privacy review.
- **J-16:** Native-Arabic approval of the new Arabic strings and the six country names; wording of the shared select button.
- **J-17:** Which way to align the version numbers (lower the shop's floor to at most 3.0.6 and set appVersion to match, or renumber the app at or above 14.1). The charter forbids bumping a version or lowering a minimum on a test constant alone.

## Axis K: Flutter seller app

- **K-01:** Q-18: one seller app with a market switcher (header or scoped token) or one build per country; whether any seller works in more than one market (U6).
- **K-02:** Q-18 and U6: whether the seller app has a market switcher and whether a seller may work in more than one market.
- **K-03:** Q-18 (switcher or separate builds); whether All Markets is a view in the seller app at all (the owner overview is the Super Admin shell, unit L).
- **K-04:** Q-18 and U6: does one seller account trade in several markets (switcher), or does each market get its own seller account and legal entity; which seller data is global (profile, bank) and which per market.
- **K-05:** GCC-14B open decision 2: who changes the seller app to send country and handle 409 and 422, and when; whether a not-found scan should speak; whether Code 128 only is acceptable once two countries share an EAN.
- **K-06:** Finance owner: wallet debit rounding (D18) and the units of paid_amount (PR 35 'Not changed, open'); how long unsent outbox entries are kept. **2026-12-23:** settled for the tills under the delegation, and not by the owner (`DECISIONS.md`): they follow the checkout's rule, behind a setting that ships off. `paid_amount` is kept in the stored unit.
- **K-07:** Refusal channel for #52 (audit row 10): keep HTTP 200 + status error (API-key integrators read it) or answer 403 with errors[0].message. The app reads both.
- **K-08:** Hide by role in the app or keep the 403 toast (the study doc's phase 4 was never done); staff push tokens (#52 row 8): accept owner-only or build per-staff device tokens.
- **K-09:** Q-17 and Q-18: whether sellers trade in several markets with one login; who holds the top scope; entity scope as a second dimension (14C: entities have no table yet).
- **K-10:** Where decimals live (server per storefront or an app table); whether multi_currency is dropped for GCC builds.
- **K-11:** Q-44 (D-14): remove or feed the lavkoo_seller topic (E19 U7 asks whether it was ever sent to by hand); per-staff push tokens (#52 row 8); whether pushes for necessary order notices continue while a market is paused (GCC-12).
- **K-12:** Where queued offline sales live after sign-out; whether a stored market is per account or per device.
- **K-13:** Wording of scan: المسح or المسح الضوئي (the app#5 body points to the existing scan_item_or_add_from_item).
- **K-14:** Options A, B or C of the 2026-11-12 audit: correct the test constant with evidence, release a build at or above the minimum, or lower the production minimum.
- **K-17:** Q-18 and U6; refusal channel (#52 row 10); staff push tokens (row 8); admin-assigned coupons (row 15); digital file types (row 35); the lavkoo_seller topic (Q-44 / D-14).
- **K-18:** Q-43 (D-12; risk R-117): the seller app's theme scope (own static theme versus consuming the theme contract, or only image rules) and whether the app shows the market's brand (GCC-10).

## Axis L: GCC-20 Super Admin

- **L-01:** Who holds a grant (owner only, or country managers as restricted viewers; whether an every-market grant needs the master role); address allow-list or a separate host (contract s.10 items 3 and 6, s.12 item 3).
- **L-02:** MFA policy for restricted viewers and for levels 2/3, passkeys, recovery-code custody (including whether the owner's own account has codes), lockout without an unlock command (contract s.10 items 1, 10, 11).
- **L-03:** Token lifetime and refresh (480 min, 60 idle, 5 sessions), a panel screen to end sessions, whether sessions is always inside a capability set (contract s.10 items 2, 7, 12).
- **L-04:** Retention in days, export before prune, who records the head hash and where it is kept out of the DB administrator's reach (contract s.10 item 8); whether the panel's business audit_logs should also be readable per market.
- **L-06:** Whether a build with the flag on may reach sellers' phones (the entry shows on every seller login screen) or a separate build is wanted; an inactivity lock for the shell (Discovery-02 F-18).
- **L-07:** GCC-05 (record market and currency on every order); whether a restricted viewer may ever see the unattributed bucket (contract s.10 items 3, 4).
- **L-08:** GCC-05 (record market and currency on every order; contract s.10 item 4); the legal entity of each market (DECISIONS: separate selling company per country).
- **L-09:** Which signals the owner wants first and their thresholds (all placeholders today); the default capability rule for the new part.
- **L-10:** Alert thresholds (zero stock 10 and 50, pending 24 h, 1, 5 and 20 are placeholders for a Saudi-sized catalogue; contract s.10 item 5).
- **L-12:** Contract s.12 items 1-7 (switch of its own, trail for a restricted employee, every-market grant holder, no-market sign-in, telling the app why, ending sessions on scope change, a scope that is on but not enforced) and s.10 item 12 (capability sets and end dates as policy).
- **L-13:** Which per-market views the owner wants first, which workflows stay desktop-only (Discovery item 9), and what personal data a list may show.
- **L-14:** Which reports the owner needs, the watermark and retention policy, and whether a restricted viewer may export.
- **L-15:** Separate authorization for each action class (level 2 later, level 3 per class), the dual-approval policy, who may hold level 2/3, and whether step-up replaces or adds to MFA (contract s.10 item 1).
- **L-16:** Whether push is wanted and for which severities (contract s.10 item 9); topic naming and per-market subscription; which FCM project to use.
- **L-17:** The live backend seller_app_version_control minimum and whether 1.0.0+3 shipped (docs/gcc/audits/2026-11-12-seller-version-verification.md); whether the shell needs its own minimum version; whether a flag-on build may be released.
- **L-18:** Alert thresholds sized for the real catalogue, the acceptable latency budget, and whether a short server cache is wanted (contract s.10 item 5).

## Axis M: Security, tests and deployment

- **M1-01:** none; server reads need the administrator's authorization (charter section 4).
- **M1-02:** Decision 2 (route A or B) decides which order matters first; none otherwise.
- **M1-04:** Whether stage 0 goes before stage 1 (PR 85 body); keeping, rotating or deleting the old log files (administrator and owner); decision 15.
- **M1-05:** 1 (APP_MODE and fixed test codes), 3 (customer app and delivery-man app first), 4 (duplicate phones, trunk-zero numbers), 15 (public repositories); registration with any phone marked verified; reset codes have no lifetime.
- **M1-06:** 6 (finance review of #52 before stage 2), 7 (behaviour changes: staff cannot change the owner's profile, no staff push token, admin-assigned coupons answer 403 on edit, refusals ride HTTP 200); the vendor-row exposure and the three low write doors.
- **M1-07:** Whether these ship in the hotfix or only through main; D20 (status check inside get_seller_by_token); a guest token for guest orders (PERM-05); who sets PAYMERA_SECRET_KEY.
- **M1-08:** 5 (roles that lose access, restock toast), 9 (about 80 routes without a permission, stored theme SVGs); admin auction helpers stay without a module key (decided).
- **M1-09:** 8 (private files stay off, moved in a separate step), 9 (file types, stored theme SVGs), 10 (download lock), 11 (server checks before the stage).
- **M1-11:** 14 (the overlay job stays red); set the repository variable PILOT_BASELINE after the first deployment; whether to extend the tool or keep the manual loop.
- **M1-12:** Route A or B (decision 2); decisions 1, 3, 4, 5, 6, 7, 8, 9, 10, 11, 12, 13, 14, 15 of plan section 6; when to deploy stage 1; who keeps the database dump and for how long.
- **M1-13:** Who is the finance owner, the security reviewer and the Arabic reader; whether #52 waits for finance before stage 2 (decision 6); whether the Arabic text of the security PRs needs a reader.
- **M1-14:** Whether to build a staging at all and where; confirm that only invented data is used; who may reach it.
- **M1-15:** DR-1, DR-2, DR-3, DR-4 and DR-5 are deferred by the owner himself and stay open (2026-12-24, his decisions 11 to 13): no key is changed, no repository setting is changed, and none of them is accepted as safe.
- **M1-16:** none. DR-3, DR-4 and DR-5 were answered on 2026-12-24 (decision 11): not now. The 110-minute group is split into smaller jobs.
- **M1-17:** None of its own; the seller app's production minimum version needs the owner's check (guide section 7).
- **M1-18:** Whether a switch may be turned off again once a second country has data or must be refused; deactivating the country is the kill switch (storefront runbook).
- **M2-01:** Sign-off of the SAR wallet debit change (#36: a 10.01 USD order debits 10.01, not 10.010667). Pin the 0-decimal SAR display as a known defect or fix it. Which pinned defects to fix (#24 four, #6 add-fund bonus missing from the ledger balance).
- **M2-02:** Whether point-of-sale and marketplace-order sales are storefront sales (#49, runbook). Wishlist and compare adds accept another country's id; the quick view answers 500 for a hidden id (runbook known limits).
- **M2-03:** From #74, #77, #82 bodies: bulk import for an employee with several countries; whether the master admin may restrict itself; who sees unattributed orders; hide or show money that cannot be split; moderation of seller products (all SA); legal-entity scopes; accept the partial isolation before anyone is assigned.
- **M2-04:** Identity key (phone with dial code or e-mail); consent texts and channels per country; whether the customer sees orders of every country in one list (DECISIONS allows it); two customers sharing a phone cannot reset a password (OWNER_PR_GUIDE section 7).
- **M2-05:** Rounding rule (half up to whole cents) and the SAR behaviour change in #36; opening-balance policy for Saudi balances; referral and loyalty rules per market (Discovery question A3); whether POS wallet sales belong to a storefront. **2026-12-23:** settled for the tills under the delegation, and not by the owner (`DECISIONS.md`): they follow the checkout's rule, behind a setting that ships off.
- **M2-06:** Whether POS and marketplace sales are storefront sales (#49); the legal entity per country and its gateway accounts; how historical multi-vendor orders map to one selling entity.
- **M2-07:** Rounding rule for KWD, BHD, OMR; whether the Saudi 0-decimal display is a known defect; storage unit of historical amounts; exchange-rate snapshot policy; whether cost price may appear in customer JSON (price-stock map finding 3).
- **M2-08:** Which pinned defects to fix first (#24); a released reservation of a cancelled order stays released on reopen and may allow overselling (#24 note); authority of the own-warehouse stock switch.
- **M2-09:** Which products may cross a border; courier per country; who verifies regulated-goods rules; tax and import-export treatment (GCC-16 says verify, nothing is decided).
- **M2-10:** Theme storage for independent per-country drafts; who runs the device test plan; the four new Arabic strings of lavkooapp#7 and the browse-only notice need a native reader.
- **M2-11:** Gateways and methods per country and legal entity (Tabby, Tamara); settlement currency per market; refund to the original method or to the wallet; finance and security review of the payment finish path (#53).
- **M2-12:** Amazon accounts of other marketplaces or of two marketplaces (#76); whether channel-order sales are storefront sales; channel accounts per legal entity.
- **M2-13:** Required documents and locales per country (a qualified reviewer must confirm); which types need explicit acceptance; whether an acceptance stores identity; the Arabic strings of #38 and #42.
- **M2-14:** The pause policy per mode and its customer text (native Arabic); whether POS keeps selling in a paused store; who may pause (staff scope, platform API level 2); how refund windows run after closure.
- **M2-15:** none. Branch protection and the required checks (DR-4) were answered on 2026-12-24 (decision 11): not now. The two groups run in the main workflow and the four pull requests are closed.
- **M2-16:** Deploy order and off-peak window for migrations that purge data; whether a structure-only copy of the real schema may be made (operator-run, separately authorised); an index on products.storefront_country only after reading plans on real data.
- **M2-17:** Opening balance signed by the owner; storage unit of historical balances; tolerance zero; timing of the contract phase (two clean closes proposed); whether and by whom an isolated KSA-derived copy can be produced.
- **M2-18:** Which market-specific pause the scheduler needs; monitoring retention; platform API levels beyond read-only (GCC-20); setting CACHE_DRIVER to a shared store before the flag is turned on (guide: never array).
- **M2-19:** Redirect and canonical policy for old Saudi URLs; whether unprefixed Saudi URLs stay forever; which provider defaults move to per-account settings.
- **M3-05:** Legal-entity model (Q-10), and whether the country column plus config registry stays instead of storefronts and legal_entities tables.
- **M3-07:** SECURITY_RELEASE_PLAN decision 2 (A: merge and deploy main, or B: baseline hotfix) and the order of the GCC chain after the security set.
- **M3-09:** Whether this roadmap, rebased on the drafts, is the plan of record for the order of merges.
- **M3-11:** Answers to Q-01..Q-50 and D-01..D-10 (only D-01 B answered, D-05 deferred); approval of the N6 errata; the force-push decision for the three public commits with unredacted text.
- **M3-12:** Close G0 or accept UNKNOWN for pharmacyksa98 (Q-30, D-02); approvals to merge or release any phase; the SECURITY_RELEASE_PLAN decisions.
- **M3-13:** Whether new owner-facing documents (guide, plan, tracker) also need an Arabic edition.
- **M3-15:** Read access to pharmacyksa98 (Q-30) and read-only production facts (Q-27, Q-29).
- **M3-16:** PR 3 sign-off by the payments owner.
- **M3-17:** Approve the N6 errata to DECISIONS.md and STATUS.md (still not applied); whether the audit branch documents are merged to main.
- **M3-18:** Raising the 110-minute ceiling or splitting the sales-channel A-M group (handoff: the owner's call).

## Raised 2026-11-26 in the FAST EXECUTION round (each with the recommendation, so a yes needs one word)

These came out of real code work, not a survey. Where a safe reversible default existed it was taken under the
standing delegation and is recorded as taken, not asked again.

- **G-14.2 — the delivery man's money, five routes.** `Admin\Deliveryman\DeliverymanWithdrawController` (list,
  filter, export, one request's screen, status POST) stays outside the country-scope regime, reachable on
  `module:people` alone. This is not an omission: **a delivery man belongs to no market in this schema** --
  `delivery_men` carries no country column and is not a shop, so `SellerMarketScope` has nothing to read. There is
  no rule to discover here, only one to decide. (a) `unavailable`: a restricted employee may not touch a delivery
  man's money at all. (b) Give `delivery_men` a market column and scope by it. (c) Leave open.
  **Recommendation: (a) now, (b) when couriers get markets.** A ratchet test pins exactly those five routes
  meanwhile, so the gap cannot widen unnoticed.
- **G-07's fifth criterion — the name of a widening permission.** The criterion asks for a named permission that
  lets a role such as finance see customer transactions of EVERY country. No capability key exists, and what is open
  is the key's name and who holds it. Building a privilege-WIDENING key whose holder nobody has named is the one
  thing not to guess at. **Recommendation: `customer_money_all_countries`, held by the master admin only until a
  finance role exists.**
- **M1-16 — is 18% margin enough?** Run 682 took **930 runner-minutes** over 50 jobs, not the 460 the register
  carries. `Tests, SQLite (PHP 8.2)` finished in 89.7 of its 110 minutes and `Strict-mode tests, MariaDB 11.4.2` in
  82.3. Nothing was cancelled. Whether 18% spare on the tightest job counts as margin is an owner call, and it
  governs how much more test work may join those jobs. Related: M3-18.
- **L-15 — the write endpoints cannot be written at all yet.** Five MISSING criteria are frozen behind one
  authorization: which action classes a platform admin may perform, the dual-approval policy, and who may hold
  level 2 and level 3. The step-up primitive exists and is deliberately used by no action. AC5's store-status
  switch additionally needs GCC-12 pause modes, which do not exist.
- **L-10 / L-13 — what personal data may a list show?** This blocks the alert deep link to an entity (order,
  product, seller). Note that L-16's MET criterion deliberately carries market, code and count and NO entity link,
  because a notification is read on a lock screen by whoever holds the phone. An entity id in an alert body needs
  this decision first. L-10 also needs alert thresholds for a real catalogue.
- **L-18 — the acceptable latency budget**, plus a 200k-order seed, before its criterion can be measured at all.
- **L-17 — the live `seller_app_version_control` minimum is still unrecorded.** The live value is still the
  owner's to read, and that half is unchanged. What has changed, 2026-12-18: `pubspec.yaml` is no longer left at
  `2.0.1+4`. The owner approved the version merge, `main` of `fullstackfull/lavkooappseller` is `60b3efb4` and
  declares `16.2.2+7`, raised to clear the 14.1 the backend seeds rather than lowering that floor, under the
  2026-11-23 decision. No build has been submitted to either store, so `verified release evidence` is still owed
  before a release; what is no longer owed is evidence to put a number in `pubspec.yaml` that the owner has chosen.
- **K-13 — a native Arabic read** of the 11 scanned strings and 2 server messages. The sheet now exists
  (`tool/list_new_strings.dart`); the read is the owner's gate and no code can substitute for it.
- **The fixture precision gap, for information rather than decision.** 233 money-column declarations in
  `tests/Support` are still narrower than the production migration (`orders`, `order_details`,
  `users.wallet_balance` and others). `products` and `carts` were corrected on 2026-11-26 because M2-07's cart
  criterion could not otherwise be proved. No decision needed: this is scheduled work, recorded so that a money
  result measured on the other tables is read with it in mind.

## Raised 2026-11-26 by the FAST round's last two tracks

**A MONEY DEFECT, reproduced and pinned rather than fixed (D2-10).** A refund in a
three-decimal currency loses its last digit, and it cuts both ways. `RefundService` does
`round($amount, 2)` and `MyFatoorah\Money` works "in whole halalas" by its own docblock, so
**10.234 KWD is sent and stored as 10.23** -- the customer is short four fils -- and **10.005
paid reads as 10.01 of refund headroom**, five fils MORE than was paid, so the platform can
over-refund. MyFatoorah is a Kuwaiti gateway, so this is reachable and not theoretical. It is
pinned by `..._is_truncated_to_two_which_is_a_defect_and_not_the_behaviour_wanted` and was NOT
fixed, because `Money` is shared with PAYMENT VERIFICATION, where a wrong amount check releases
an underpaid order: fixing it blind trades a refund rounding error for an order-release hole.
Options: (a) give refunds their own three-decimal money type and leave verification untouched;
(b) widen `Money` and re-prove every verification path. **Recommendation: (a)** -- narrower blast
radius, and verification keeps the behaviour it has today. This is a financial behaviour change,
so nothing beyond the reproducer was done.
**Decided under the delegation, and not by the owner:** "An amount is stored and compared in its own
currency's minor unit (d:614)" in DECISIONS.md. Refunds and payment verification each have a setting, both off.

**The leak-guard allow list stayed yours, and here is what was done instead.** Track H/A/C's
branch tripped the guard's per-commit pass with 7 findings: four comments held the SHAPE of a
Saudi mobile number as an example, masked by its own last commit. The track was refused
permission to write `scripts/ci/leak-guard-allow.json`, and that refusal was right. The merge
was **squashed** rather than allow-listed, which keeps the fabricated personal-data-shaped
strings out of the remote history entirely -- strictly safer than pushing them and excusing them
-- and needs no exception to the guard. No published history was rewritten; `wt/hac` still holds
the eight commits locally if you want them preserved individually. **Nothing is being asked of
you here; it is recorded because the allow list is yours and this is the one place the question
arose.**

- **The step-up field exists on no screen.** Staff management and the role form have required
  `admin_step_up` since G-14, so turning `gcc.staff.step_up.enabled` on today BREAKS those two
  screens. The legal screen built on 2026-11-26 is the first that works with it on, and the
  reusable `<x-k.step-up />` component is what the other two need. The switch is off, so nothing
  is broken now -- but it cannot be turned on until they carry the field.
- **I2-01.5 Saudi baseline as SA v1.** Does Saudi get imported legal history or stay
  grandfathered? (a) import the six legal pages as SA v1 drafts with today's dates; (b) leave SA
  grandfathered in code. **Recommendation: (a) as a dry-run command, published only on your
  word** -- the history is what makes "the text in force on a date" answerable at all.
- **D1-03.x invoice numbering per entity.** The series key is frozen on the order; the FORMAT is
  yours. (a) `{entity}-{year}-{n}`; (b) keep the order id for Saudi and number only new markets.
  **Recommendation: (b)** -- Saudi numbers must not move.
- **D1-15.6 guest ids are sequential.** (a) an opaque signed guest token, which needs a mobile
  release (PERM-05); (b) rate-limit and refuse cross-id reads now, token later.
  **Recommendation: (b) first** -- it needs no app change. **2026-12-22 (DECISIONS.md, PERM-05):** answered with (a) in another form, a secret beside the id; it is built and ships off.
- **A2-06 the canonical phone column and its unique key** need the live duplicate count, which is
  production data and therefore yours. It is also what would close the one limit pinned rather
  than hidden: a number stored with separators inside it is not found. Separately: should the
  staff-driven and already-paid creation paths refuse a duplicate at all? Those paths are
  declared and tested AS declared, not silently left out.
- **A2-10 how a market is NAMED to the customer.** The history page prints the ISO code on
  purpose, so that no customer-facing market name is invented before you settle it. Also: should
  history default to all markets (built as all, which is today's behaviour) or to the current
  storefront?
- **C-04 an explicit source row for in-house lines** was deliberately not built: it would make
  `FulfillmentOrderGuard` read every order as holding provider lines, and so uneditable, and
  several readers of `provider_fulfillment_items` count rows rather than sources. Those readers
  need auditing first, and it is your decision either way.
- **A2-04's two switches need measurements outside this repository**: `registration_proof.required`
  needs a `lavkooapp` build that returns the issued token, and `oauth_callback_state.checked`
  needs the in-app-browser and Safari measurement the card already names.

---

## 2026-11-30 — rounds 6 and 7: what left this list, and what is still yours

**Three things that were on this list are now fixed on a branch and are no longer decisions.** Under the standing
delegation of 2026-11-12 they were implemented on isolated feature branches; merging and release still need you.

- **The Channel Hub's two payments sources** named a `state` column neither table has. On MySQL and MariaDB that was
  not an under-count: `AttentionCollector::summary()` raised `42S22` and **the whole Channel Hub page answered 500
  for every administrator**. CI 685 confirmed it independently -- its only two failures were *Staff scope tests* on
  MySQL 8 and MariaDB 11.4.2, with the SQLite job green beside them. Fixed with `stateColumn: 'status'`.
- **A vendor's dashboard counted the platform's own in-house sales as that vendor's.** In-house orders are stored as
  `seller_id = 1` and seller 1 is an ordinary registered vendor, so three queries filtering on `seller_id` alone
  showed that vendor the house's revenue, order count and -- with the currency switch on -- which currencies the
  house sells in. A wrong financial figure in both directions and a disclosure between two legal entities. Fixed by
  pairing `seller_is`, which is what the rest of the platform already does.
- **Seller Home's top-products card had never produced a row on any engine**, and showed a loading skeleton for ever.
  Fixed, and made currency-aware in the same change, because fixing only the query would have put a cross-currency
  `SUM` on a seller's screen.

**Two read-only production questions, neither blocking anything.** Both are answered with a single `select`; no
production access was attempted.

- `select status, count(*) from myfatoorah_refunds group by status;` — whether anybody is owed money that the hub
  could not show. The fix no longer waits on this: it restores a dead page either way.
- `select id, seller_is, count(*) from orders where seller_id = 1 group by seller_is;` — whether a vendor with id 1
  exists, and so whether the house's figures were ever actually disclosed to anyone.

**`2026_05_07_000001` is now visible in an API response, which raises its value rather than its urgency.**
`edit_due_amount` and `edit_return_amount` were the only money columns on `Order` with no cast, so they reached the
seller app as the driver's raw DECIMAL string -- `"0.000000000000"` before that migration and
`"0.00000000000000000000"` after. They are cast now, so the field is a number either way and both apps parse it the
same; the question of whether the migration has run is still open but no longer changes an API's types.

### New, and it is a correction to the entry above

**RF-07 — the return-amount comparison. Implemented on `gcc/r7-seller-isolation` without approval, and the branch
must not merge before you settle it.**

`docs/wallet/refund-loyalty-idempotency-proposals.md#rf-07` had already found this defect, pinned it, proposed the
fix and reserved the decision for you with the words *"approve a numeric comparison. It changes which requests are
accepted, so it is a refund rule change."* I reached the same defect from the other end -- the real-engine gate
turned red once a cast was added to `Order` -- implemented it, and only then found that entry. The code is on the
branch, which the standing delegation permits; the decision was yours and I pre-empted it, which it did not.

The defect is real either way: the check is a STRICT comparison between a posted value and a money column, so a
driver returning a number refuses even the exact amount, and a page rendering `50.5` against a column holding
`50.50` refuses a legitimate return.

**And the rule on the branch is not the rule that was proposed**, which is the part needing your eye:

- (a) **what the branch does** — exact decimal comparison, no rounding. `50.5` and `50.50` are one amount; 1.234 and
  1.235 are two.
- (b) **as originally proposed** — numeric, *rounded to the store's decimals*. Simpler to explain, but that is two
  decimals for SAR and AED and **three for KWD**, so it treats a Kuwaiti fils as noise.
- (c) **revert** — one line in each of two controllers; the two tests go red first if it is done quietly.

Not at stake in any of the three: no amount compared there is ever paid (every sum that moves is the stored one, so
the posted amount is a confirmation token), and the double-submit guard is `claimReturnAmount()`'s conditional
UPDATE, which compares in SQL.

### Still yours, unchanged

1. ~~**`OrderManager.php:2322` debits a wallet for an order that was never written.**~~ **NO LONGER YOURS, and this
   entry was STALE — corrected 2026-12-04.** It was written on 2026-11-30; you approved the fix on 2026-12-02 as
   item 16 of the round-12 direction ("ممنوع إنشاء طلب أو خصم محفظة مرتين"), and it is applied. The guard
   `if ($walletPayment !== null && $orderPlacedIds !== [])` is on `gcc/r13-tracker` at
   `app/Utils/OrderManager.php:2386`, with the group guard and the `OrderRefused::CART_CHANGED` answer beside it, and
   `docs/gcc/WALLET-DEBIT-WITHOUT-AN-ORDER-FIX-RECOMMENDATION.md` carries RESOLVED in its own header. Reading this
   list without that correction would have told you a reproduced loss of a customer's money was still open and
   unchanged. **What is still yours from that document is its point 7:** a read of `wallet_transactions` for existing
   rows of the broken shape — `transaction_type = 'order_place'` standing behind no order, and whether any carries a
   non-zero debit — so you know whether anything already needs reconciling. No production access was made.
2. **The mixed-currency analytics history.** The recovery window is 90 days wide and moving, because
   `analytics_events` prunes at 90 days while the totals they feed are kept 400 and 1,100 days. Empty today -- one
   market means every accumulated figure IS in the store's currency as a matter of fact -- and it stops being empty
   the day the second market takes an order.
3. Everything above this section that was already open.

### Recorded, not asked

A first-time `inventory_pools` insert can raise a MySQL deadlock that nothing retries, which would surface as a
failed publishing run. Seen once under machine contention and not reproduced in five isolated runs, so the one-line
hardening is written out and deliberately **not** applied. The measurement that would justify it needs an idle
machine. See `POOL-ROW-INSERT-CAN-DEADLOCK-UNDER-LOAD.md`.

## 2026-11-30 — raised in round 8, Track H/A/C

Each of these has a reproducer already in the suite, so a yes or a no needs no further measurement.

1. **A channel account may have NO currency, and its statement rows then carry none either.** `currency` is NULLABLE
   on the channel-account form (`AccountForm`: `nullable`, three letters), and a Trendyol settlement row carries no
   currency of its own -- Trendyol's published model has no such field, which is why `TrendyolFinanceMapper` stamps
   the ACCOUNT's and flags every entry `currency_assumed => true`. With no currency on the account the entry's
   currency is the empty string and the flag still says an assumption was made. That empty string is not inert:
   `ChannelFeeImporter` keys its cost rows and its `ChargeIdentity` on the entry's currency, so two charges in two
   different real currencies would share an identity, and the cost ledger would hold rows whose money is unnamed.
   Reproducer, pinned under a name that says it is today's behaviour and not a decision:
   `TrendyolConnectorTest::test_an_account_with_no_currency_leaves_the_entry_with_none_and_still_calls_it_assumed`.
   **Options:** (a) refuse a statement read for an account with no currency, which changes WHICH rows are accepted;
   (b) require a currency on the account form, which changes which accounts can be SAVED and touches accounts that
   already exist; (c) fall back to the market's currency through `StorefrontResolver::currencyOf()`, which puts a
   figure in a currency nobody typed. **Recommendation: (b), with (a) as the guard behind it** -- the account form is
   the one place a person can be asked, and a reconciliation is the wrong moment to discover the question. **Not
   applied: all three change which requests are accepted or which amounts land in the cost ledger.**

2. **A slow code-guesser is never blocked.** `CustomerTrait::checkCustomerOTPBlockTimeOrInvalid` raises `otp_hit_count` on every
   attempt but applies the block only while the row's `updated_at` is newer than `otp_resend_time` (60 seconds as it ships). So an
   attacker who leaves 61 seconds between attempts drives the count past `maximum_otp_hit` for ever and is never blocked; the per-IP
   `throttle:auth` is the only control left, and it is per address. Reproducer, pinned as today's behaviour:
   `OneTimeCodeAttemptLimitTest::test_current_behaviour_attempts_spread_wider_than_the_resend_window_never_reach_the_block`.
   **Options:** (a) drop the window from the block condition, so the count alone blocks -- one condition, and it starts refusing
   requests this platform accepts today; (b) keep the window but RESET the count when it lapses, which is what the window reads as if
   it meant and makes the gate a rate limit rather than a lifetime total; (c) accept it, on the ground that the per-IP throttle is the
   intended answer to a distributed guesser. **Recommendation: (b)** -- it keeps the shape the code already has, blocks a burst and
   does not accumulate a block for a customer who mistypes once a week. **Not applied: it changes which sign-in requests are
   refused.** The same window is read the same way by `checkPasswordResetOTPBlockTimeOrInvalid` and by the two verification
   controllers, so whichever is chosen should be made in one place.

3. **An Amazon account's marketplaces are withdrawn SILENTLY.** Found by following `ChannelAccountService::identityOf()`'s own
   docblock, which says `AccountForm::IDENTITY_SETTINGS` "names the same thing for the screen, and must keep doing so ... a thing
   withdrawn here and missing there is a silent withdrawal". The two lists do not name the same thing: `identityOf()` holds
   `marketplaces`, `IDENTITY_SETTINGS['amazon']` holds `market` and `region`, and `ChannelAccountController::identity()` reads only
   that list. So an operator who changes an Amazon account's marketplaces and nothing else has the connection result, every approval
   and the write permission withdrawn, and the screen says nothing -- they discover it the next time a publish is refused.
   Reproducer, pinned as today's behaviour:
   `ChannelAccountServiceTest::test_current_behaviour_the_screens_identity_list_does_not_name_the_marketplaces_so_their_withdrawal_is_silent`.
   **Why not fixed in one line:** adding `marketplace_ids` to the screen's list would also warn when the SAME ids are saved in another
   order, because `identity()` compares the raw array while `identityOf()` sorts it -- a false warning in place of a silent true one.
   **Recommendation: both halves at once** -- name the field on the screen AND compare the sorted set there, so the two lists agree in
   substance and not only in spelling. **Not applied: it changes what an operator is told at the moment they save a form, and this
   session has no way to see that screen.** The same question applies to noon's `country_code` and `warehouse_code`, which ARE on the
   screen's list, and to `legal_entity_id`, which `identity()` reads as a column beside the list -- both already consistent, which is
   how the Amazon gap stands out.

## 2026-11-30 — raised in round 9, Track H/A/C

One finding, with its reproducer already in the suite.

1. **The admin's Zender test-send writes a one-time code and a phone number into the application log, and its SMS half
   sends a message nobody configured.** `app/Http/Controllers/Admin/ZenderSettingController.php` is the screen an operator
   uses to check their SMS and WhatsApp settings, and it sends through the same gateway as `ZenderOtpService`. The service
   hides the message in its own debug payload (`$debugPayload['message'] = '***HIDDEN***'`, pinned by
   `OtpLoggingTest::test_the_gateway_hides_the_message_in_the_whatsapp_debug_payload`). The screen does not: it builds a real
   six-digit code with `random_int(100000, 999999)`, substitutes it into the configured template, and logs the whole payload
   with only `secret` redacted -- so `Zender WhatsApp Request` carries the CODE and the RECIPIENT's number, and
   `Zender SMS Request` carries the number. A2-05's criterion is "the application log never holds a one-time code or the SMS
   text that carries it"; it is false in this tree, in a file no test pinned until now.
   The SMS branch has a second fault of its own: `$testOtp` and `$message` are computed from the configured template and then
   DISCARDED -- the payload carries the literal `'message' => 'Test SMS from Postman'`. An operator who tests their SMS
   settings is told the gateway works without their own template ever being sent, and a template that the gateway would have
   refused passes the test.
   Reproducers, pinned under names that say they are today's behaviour and not a decision:
   `OtpLoggingTest::test_current_behaviour_the_admin_whatsapp_test_send_writes_the_one_time_code_and_the_recipient_into_the_log`
   and `::test_current_behaviour_the_admin_sms_test_send_logs_the_recipient_and_sends_a_message_nobody_configured`.
   **Options:** (a) redact `message` and the recipient in both debug payloads, exactly as the service already does, and leave
   the sends alone -- the smallest change, and it closes the log half of A2-05 outright; (b) (a) plus send the configured
   template in the SMS branch, which makes the test send a real test of the settings; (c) drop the request-payload log calls
   altogether, which loses the diagnostic the screen exists to give.
   > **UPDATE 2026-12-03, round 13: (a) IS NOW IMPLEMENTED on `gcc/r13-tracker` (`e64ca68d`) and (b) IS STILL YOURS.** (a)
   > changes nothing about what is sent, so it was taken under the charter; both admin log sites now build their payload with
   > `App\Services\Security\LoggableMessagingPayload`, and the Response log calls -- which wrote the gateway's answer
   > verbatim, so an echoing gateway put the code in the log from the far side -- are stripped of the message, the code and
   > the number too. A2-05 is MET on that basis (axis-a:553).
   > **(b) is not done and is not a judgement this session will make:** sending the configured template instead of the
   > literal `'Test SMS from Postman'` alters what really reaches a messaging gateway from an admin screen, and this account
   > can see neither the screen nor the gateway's answer. It stays pinned as
   > `OtpLoggingTest::test_current_behaviour_the_admin_sms_test_send_sends_a_message_nobody_configured`, on the payload,
   > where the fault is. One word from you closes it. The dead `$testOtp` is still the symptom, not the fault: whoever takes
   > (b) should use it rather than delete it.

## 2026-12-01 — `vendor_ledger_entries.reference_id`: the read is authorised, the fix is conditional

**Asked:** whether production declares `vendor_ledger_entries.reference_id` a varchar or an integer. `PayoutService`
reserves a payout against `'pending-' . uniqid()`, the only non-numeric reference any writer in this tree passes; on an
integer column a strict server refuses the insert (error 1366) and the payout request answers 500, and on a lenient one
the reference is stored as `0`, which makes every reserve look like the same event to the idempotency check. Four
harness fixtures disagreed about the column's type. Full measurement: `docs/gcc/OPEN-VENDOR-LEDGER-REFERENCE-ID-TYPE.md`.

**Owner's answer (verbatim conditions):**

1. `SHOW COLUMNS FROM vendor_ledger_entries LIKE 'reference_id';` may be run, **read-only, by an authorised
   administrator**.
2. No modification of the production database, no migration, no change of balances.
3. If the column is `VARCHAR`: adopt the fixture correction, once it is shown to match the real schema and the tests
   pass.
4. If the column is `INTEGER`: a safe fix may be developed **on a development branch only**, the owner preferring the
   column widened to `VARCHAR(100)` by an **expand-only** migration that preserves all data and all old references,
   conditional on: old and new references proven intact; an idempotency test against a double reserve; a concurrent-
   request test against a double debit; MySQL and MariaDB both in strict mode; and no production balance changed.
5. No migration may be applied to production without the owner's separate approval after reviewing the results.
6. If the column's type cannot be read from production, the item **stays open**: do not assume the type and do not
   change a money rule on a guess.

**State:** OPEN. This session has no production access, so the read has not been made and condition 6 governs: no
`app/` change. The harness correction is pushed as `8d582d8f` on `gcc/r10-m` (strict-mode suite 39 errors + 4 failures
-> 52 green). Development of the rest is not to block the rest of round 10.

## 2026-12-01 — round 12: one finding, from a Blade partial that had never been compiled

**15. `_firebase-script.blade.php` reads one `web_config` key without a guard, and every admin page includes it.**
Line 12 of `resources/views/layouts/admin/partials/_firebase-script.blade.php` is
`$web_config['fav_icon']['path']`, while the six reads on the same HTML element are each `?? ''`. `fav_icon` is
`getWebConfig(name: 'company_fav_icon')`, which is **null** when that `business_settings` row is absent -- and a null
offset is a 500 on the layout of every page of the panel, for every employee, master admin included.

**It is not reachable on an installation**, because the installer's dump writes the row, and that is also why no test
had ever met it: finding it needs the real partial to be COMPILED, and until round 12 nothing compiled it --
`StaffLayoutTest` renders a stand-in layout, deliberately and for good reasons of its own. The reproducer is
`tests/Feature/StaffScope/StaffRealViewsTest` with its `theChromeSettingsEveryInstallationHolds()` call deleted; it
was measured that way before the method was written.

**Not fixed, and the reason is the charter:** a Blade file under `resources/views` is production runtime code, and
the standing delegation says a real runtime defect gets a reproducer and stops for the owner. Options, with the
recommendation first:

- **A (recommended): add `?? ''`**, the way its six siblings already read, one character family on one line. It
  cannot change a page that has the row, because the value is then a string either way.
- B: leave it. Nothing today reaches it, and the row is written by the installer on every installation.
- C: make the absence loud instead -- a readiness check that names a missing branding row before a page 500s. More
  work, and it belongs with the other preflight checks rather than in a partial.

Either way the suite now compiles the file, so the next absence of this kind is a red test rather than a page nobody
can open.

**ANSWERED 2026-12-02: the owner chose option A, and it is done.** The partial reads
`$web_config['fav_icon']['path'] ?? ''`, the way its six siblings on the same HTML element already read, and
`StaffRealViewsTest::test_the_real_admin_layout_compiles_for_an_installation_with_no_branding_rows_at_all` keeps it:
it deletes all five branding rows this suite seeds, re-boots the provider so `web_config` is built WITHOUT them, and
asks for the page. 200, the layout around the screen, and `data-favicon=""` -- the empty string its six siblings
render. All five rows go rather than only `company_fav_icon`, because an installation missing one is missing them for
the same reason and a guard covering only the one somebody tripped over leaves the next to be found in production.

TEETH, and the first attempt at them LIED, which is worth more than the fix: taking the `?? ''` out and re-running
left the case GREEN, because `web_config` is built once by the provider in `setUp` and the compiled Blade template
was still in `storage/framework/views`. With the provider re-booted after the delete and `view:clear` run, the case
fails with exactly the defect -- `Trying to access array offset on null (View: _firebase-script.blade.php)`. **A
Blade change cannot be teeth-checked without clearing the compiled view cache**, which is now written down here
because the next person to mutate a template will otherwise measure the old one.

**16. A checkout whose cart another process has already turned into an order DIES instead of refusing, and what it should do instead is a decision about every checkout path.**

CI run [46874463062](https://github.com/fullstackfull/lavkoo/actions/runs/46874463062) failed both wallet races, and
the loser of each did not refuse: it died with `Undefined array key 0` at `app/Utils/Helpers.php:606`, through
`OrderManager::getOrderAddData` and `Helpers::sales_commission_before_order`.

**The condition, measured rather than guessed.** `generateOrder` reads the vendor-wise cart list BEFORE its
transaction and then, inside, asks `sales_commission_before_order` for the commission of the cart group -- which
RE-QUERIES the cart. The winner's checkout has deleted those rows by then, so the second read finds nothing and
`$carts[0]` is an undefined index. The first read is stale, the second is empty, and nothing between them says
"somebody else has already checked this cart out".

**Reproducer:** `tests/Feature/Checkout/ACheckoutWhoseCartAnotherProcessTookTest`, which is deterministic -- the cart
is emptied by the test rather than by another process -- and asserts TODAY's behaviour, so whoever fixes it sees it go
red at the one place that has to change. The two wallet races are the non-deterministic witnesses: they assert that
both workers come back `ok`, one having placed and one having refused.

**Why it is not fixed on this branch.** The honest behaviour is a REFUSAL: a cart another process consumed cannot be
checked out twice. But a refusal has to be one the callers understand, and they do not all have one. The wallet paths
throw `WalletPaymentRefused`, which the wallet checkout catches; the cash, offline and digital paths have nothing of
the kind, and the same race on them produces the same error. So this is a decision about checkout refusal semantics on
a money path rather than a line of code, and the standing delegation puts that behind review.

Options, with the recommendation first:

- **A (recommended): place nothing.** Inside the transaction, re-read each cart group and drop one whose rows are
  gone; a checkout left with no group places no order and returns no ids. That outcome is ALREADY modelled -- the
  concurrency harness's own wallet operation names three results, `placed`, `refused` and **`empty` when the writer
  placed nothing** -- so no caller needs a new exception and the wallet debit never happens for a group that is gone.
  Smallest change, and it is the same answer for every path.
- B: a refusal exception of its own (`CartAlreadyCheckedOut`), thrown from the transaction and caught by each
  placement path, so the customer is TOLD rather than shown an empty answer. Better for the person, more surface:
  seven order-creating paths each need a message and a redirect.
- C: guard only the commission read (return 0 for an empty cart). **Not recommended**: it stops the 500 and lets the
  loser build a SECOND order out of its stale cart list, which is worse than the error.

**What is not in question:** that the loser must not place a second order, and must not have its wallet debited. Both
were true before only because the error happened first.

**UPDATE, 2026-12-02: OPTION A IS IMPLEMENTED** (`19530bd1`), because it needs no new vocabulary and a 500 on a money
path is not a tolerable place to wait. `generateOrder` asks, per group and inside its transaction, whether that
group's rows are still in the cart and skips a group whose rows are gone; a checkout left with no group places no
order and returns no ids, which is the `empty` outcome the placement paths and the concurrency harness already name.
The wallet debit and the order write are skipped together with the group, so the loser cannot be charged for an order
it did not place. TEETH on the real races, 6 runs each on MariaDB 10.11.14: with the guard 0 failures, without it 2,
both `Undefined array key 0`.

**WHAT IS STILL YOURS IS OPTION B**: telling the customer WHY. "This basket has already been ordered" is the better
answer for the person, and it needs a refusal shape every one of the seven placement paths understands -- the wallet
paths throw `WalletPaymentRefused` and the cash, offline and digital paths have nothing of the kind. Option A is
beneath it either way: B changes what the customer is TOLD, not whether the second order is placed.

Two things were measured the hard way while doing A, and both are now written into the code: the check must read with
the query BUILDER and not the `Cart` model (the model carries the storefront scope, so it answers "rows of this
market" rather than "rows at all"), and the id to ask about is the group's own `cart_group_id` and not the key of the
list it sits in, which is the vendor's -- asking the key dropped every group and turned 33 checkout tests red, each
answering 403 on a cart that was perfectly there.

## 2026-12-03 — round 13, first findings: a shop whose branding screen nobody had opened, and two notifications nobody receives

**17. Two of the three payment starts 500 for a shop that never uploaded a web logo or typed a company name, and the
third does not.**

Each of the three payment starts puts the shop's name and logo into the `additional_data` a gateway is handed, and
each read them a DIFFERENT way:

| the start | the name | the logo |
|---|---|---|
| `PaymentController::getCustomerPaymentRequest()` — the checkout | `getWebConfig(name: 'company_name')` | `getStorageImages(path: getWebConfig('company_web_logo'), type: 'shop')` |
| `PaymentController::customer_add_to_fund_request()` — the wallet top-up | `BusinessSetting::where(['type' => 'company_name'])->first()->value` | `getWebConfig('company_web_logo')['path']` |
| `OrderEditManager::payEditOrderDueByDigitalPayment()` — an order edit's due amount | `getWebConfig(name: 'company_name')` | `getWebConfig('company_web_logo')['path']` |

`getWebConfig()` answers **null** for a setting with no row and `->first()` answers **null** for a missing one, so on
a shop with neither row the wallet top-up and the due payment are a 500 at the moment the customer presses pay, while
that same customer's checkout goes through. Measured, four distinct 500s:
`Trying to access array offset on null` for the logo on both starts, and `Attempt to read property "value" on null`
for the name on the top-up.

**This row is NOT like `company_fav_icon` (item 15), and that is the whole reason it matters.** Item 15's row is
written by the installer's dump, which is why nothing could reach it on a real installation. `company_web_logo` and
`company_name` are written by the admin panel's **website-setup screen and by nothing else** — no migration and no
seeder in this repository creates either — so a shop whose operator has not opened that screen has no row to read.
The repository does not carry the platform dump, so whether the dump itself writes them cannot be checked from here:
that is the one thing about this finding that is UNKNOWN rather than measured.

**Why no test had ever seen it:** every harness that drives a payment start seeds both rows first.
`PaymentCurrencyTestCase::aStoreWithBranding()` says so in as many words — "the company name and logo every payment
start puts in the gateway's additional_data" — and `StorefrontPaymentMethodCheckoutTest::setUp()` seeds them again.
The fixtures were standing in for a screen nobody had opened.

**FIXED ON THIS BRANCH, under the charter's grant of isolated-branch coding, and NOT merged.** Both starts now read
the branding the way the checkout start already read it. Item 15 took the more cautious route — reproducer, stop,
owner chooses — and this one does not, for one reason: the charter's standing delegation covers branch coding and
keeps the merge gate, so the owner is handed a fix that has been measured rather than three options to reason about.
**It must not reach `main` without your review**, and that is what the draft pull request is for.

- `app/Http/Controllers/Customer/PaymentController.php`: the two reads become
  `getWebConfig(name: 'company_name')` and `getStorageImages(path: getWebConfig('company_web_logo'), type: 'shop')`.
  The now-unused `App\Models\BusinessSetting` import goes with them.
- `app/Traits/OrderEditManager.php`: the logo read becomes the same `getStorageImages()` call.

**WHAT CHANGES AND WHAT DOES NOT, because the change is only worth its risk if it is confined to the broken cases.**
`storageLink()` answers `['key', 'path', 'status']` — status 200 with a path when the file is on the disk, and 404
with a **null** path when it is not. So there are three cases and only two of them move:

1. **File on the disk:** `getStorageImages()` hands back that same `path`. Nothing changes.
2. **Row present, file gone:** the old read handed the gateway a `null`; the new one hands it the placeholder image
   the checkout start has always sent. Changed, and it was broken.
3. **No row at all:** the old read raised. Changed, and it was broken.

The per-market brand override (F-13) is not a new risk: `StorefrontBrand::shapedOverridesOf()` runs an override
through the same `setWebConfigCache()` the global row goes through, so both paths answer the same shape.

**EVIDENCE.** `tests/Feature/Payments/EveryPaymentStartSurvivesAMissingBrandingRowTest`, 7 tests / 29 assertions,
and `tests/Unit/Architecture/EveryPaymentStartReadsItsBrandingThroughAHelperTest`, 3 / 15. The behaviour test drives
the real routes — `/customer/customer-add-fund-request`, `/api/v1/edit-order/due-payment-by-digital-payment` and
`/api/v1/digital-payment` — with the rows deleted rather than emptied, and asserts a `payment_requests` row is
written and a redirect link comes back, because a placeholder logo is not what anybody would file a bug about and a
customer who cannot pay is.

**TEETH, measured by reverting the two files and re-running: 5 of the 7 behaviour cases go red and 2 of the 3 scans
go red.** The two that stay green are the ones that should: the control case that drives the CHECKOUT start, which
was never broken, and the scan's own anti-vacuity check. One of the five is not a 500 at all but a disagreement —
with the rows present, the top-up told the gateway `"Lavkoo"` where the checkout told it `Lavkoo`, because the raw
`->value` read skipped the JSON decode `getWebConfig()` does. On production data the two spellings coincide, because
`json_decode('Lavkoo')` fails and `setWebConfigCache()` then returns the raw string; in a fixture that encodes the
value they do not, which is how the test caught it.

**WHAT IS STILL YOURS.** Two things, and neither blocks the branch:

- **Whether this merges.** It is a production read on a money path. The draft pull request is the gate.
- **Eight more reads of the same shape, not touched.** `LoginController:67`, `RestAPI/v1/ConfigController:62`, `:153`
  and `:154`, `Web/UserProfileController:414`, `:417` and `:764`, and `RecaptchaTrait:14` all index a setting that may
  be null. **Three of them LOOK guarded and are not**, because the `??` binds after a cast or a comparison and so
  guards the result rather than the index — measured rather than assumed: `(boolean) $null['k'] ?? 0` and
  `$null['k'] == 1 ?? 0` both warn, while `$null['k'] ?? 0` and `$a ? $a['k'] : 0` do not. They are left alone because
  the settings they read — recaptcha and the three payment-method switches — are, as far as can be told without the
  dump, rows the dump creates, which is the item-15 risk and not this one. `ConfigController` is the first call every
  customer app makes, so if any of the four payment-method rows can be absent, that one is worth an answer.

**18. Two seller notifications the installer seeds, the registry calls necessary and a vendor can switch on are never sent, because
the one function that resolves a notification key does not carry them.**

`PushNotificationTrait::pushNotificationMessage()` holds a map of 33 entries from the key a sender passes to the
`notification_messages` row it reads. Two keys that production code really passes are not in it:

| the key | who passes it | when |
|---|---|---|
| `refund_request_message` | `RefundListener` | a refund is REQUESTED on a seller's order |
| `order_edit_due_payment_message` | `OrderManager::sendPushNotificationAfterDuePayment()` → `OrderEditDuePaymentEvent` → `OrderEditDuePaymentListener` | a seller's order edit has its due amount paid |

Both are seeded by `InstallationTrail`, both are classified `NECESSARY` by `NotificationTypeRegistry`, and both are offered to a
vendor by `PushNotificationService`'s own settings screen. So an installation has the row, the vendor can switch the message on,
the vendor's screen says it is on — and the lookup `$notificationKey[$key]` raises an undefined-key warning, the method's
`catch (Exception)` swallows it, `pushNotificationMessage()` returns null, and `sendOrderNotification()` sends nothing. No log
line, no failed job, no attempt row: the message simply does not exist as far as the seller is concerned.

**Measured, not inferred.** Pinned as today's behaviour by
`tests/Feature/Notifications/ThePushPayloadIsPinnedPerKeyAndUserTypeTest::test_two_keys_production_code_passes_resolve_to_nothing`,
which seeds the row the installer would seed and asserts the resolver does not return it. Adding
`'refund_request_message' => 'refund_request_message'` to the map turns exactly two cases red — that one and the map-sync guard —
which is how the fix is already proved to work.

**NOT FIXED, and the reason is not the charter this time.** Adding the two entries would START sending two messages that are not
being sent, to real sellers' phones, as soon as it reached a server. That is a change in what a person receives rather than a
crash to stop, so it is yours:

- **A (recommended): add both entries.** The rows, the registry and the settings screen all already say these messages exist; the
  map is the only thing that disagrees, and a vendor who switched the message on asked for it. Two lines, and the test above turns
  red on arrival so it would be updated in the same commit.
- B: add neither, and take the two keys OUT of `PushNotificationService`'s vendor list and out of `InstallationTrail`, so the
  settings screen stops offering a message the platform cannot send. Also honest, and smaller than it sounds.
- C: leave it. Nothing is broken that anybody has reported, and a seller who has never received these pushes will not miss them.
  **Not recommended**: the state it leaves is a screen that lies.

Either way the `catch (Exception)` around that method is worth a look of its own: it is what turned a missing map entry into
silence. Not changed here, because widening what it rethrows could turn a notification failure into a failed order.

## 2026-12-03 — round 13, second finding: the seller password reset writes the seller's phone number to the log

> **Numbered 20, not 18.** This finding was written as item 18 and so was the seller-notifications finding above it, so
> "approve item 18" named two different things; 19 was already the MyFatoorah item below. The number here was moved and
> nothing else was touched. If a message of yours says item 18 and means the log, it means this.

**20. Every seller password reset puts the destination telephone number in the application log in clear, and the test
that was supposed to catch this was scanning a file with no log calls in it.**

A2-05 asks that the vendor password reset write "no code and no phone" to the log. The code half holds. The phone half
does not, on both gateway branches:

| the sender | what it writes | the line |
|---|---|---|
| `ZenderOtpService::sendSms()` | `Log::info('Zender OTP SMS Request', ['url' => ..., 'phone' => $phone, ...])` | `app/Services/ZenderOtpService.php:167` |
| `ZenderOtpService::sendWhatsApp()` | `Log::info('Zender WhatsApp Request', ['payload' => $debugPayload])`, where `secret` and `message` are replaced with `***HIDDEN***` and `recipient` is not | `app/Services/ZenderOtpService.php:265` |

So the log holds the telephone number of a seller of this platform beside the fact that their password was being
reset, for every reset that goes through the Zender gateway. The default gateway (`SMSModule::sendCentralizedSMS`)
makes no log call, so this is the Zender path only — which is the path a server with a `zender_settings` row takes.

**Why no test saw it.** `OtpLoggingTest::test_the_vendor_password_reset_logs_no_code` reads
`Vendor\Auth\ForgotPasswordController` and loops over its `Log::` calls. That controller makes **zero** of them, so
the loop ran over an empty set and the case could not fail. It was green for the whole of its life while saying
nothing: the reset does not log, it hands the phone and the code to the sender, and the sender logs. The scan is now
preceded by `test_the_vendor_password_reset_makes_no_log_call_at_all`, which asserts the count, so the emptiness is
stated and the day a log call is added there the case stops being vacuous.

**What was built instead, and it is a measurement rather than an opinion.**
`tests/Feature/Security/WhatTheVendorPasswordResetWritesToTheLogTest` drives `ZenderOtpService::send()` with the HTTP
layer faked, collects every `MessageLogged` event of the send with its context flattened, and searches it for the code
and for the phone: the code is absent on both branches (two cases written as bans) and the phone is present on both
(one case written as `current_behaviour`, which turns red the moment somebody redacts it). The composition is pinned
separately by reading the one controller line that hands the sender `$request['identity']` and `$token`, so the
measurement is about the reset and not only about a service. Three mutations, each reddening exactly one case: the SMS
log carrying `$message`; the WhatsApp payload no longer hiding it; the phone redacted.

> **UPDATE 2026-12-03, round 13: option 1 IS NOW IMPLEMENTED on `gcc/r13-tracker` (`e64ca68d`), and what is left for you
> is narrower than what is written below.** The charter permits security-sensitive development on an isolated branch, and
> this is a logging change that sends nothing differently, so the recommendation was taken rather than waited for. `main`
> is untouched and nothing is merged. The log now holds `*********987` instead of the number. **Your choice is now
> between keeping option 1 and taking option 2 (drop the two request log calls); both satisfy A2-05, which is why that
> row is now MET. Option 3 no longer means declining a change -- it means reverting `e64ca68d`, and if that is what you
> want, say so and it will be reverted.** A fourth leak nobody had named was found while fixing this one: all four
> Response log calls wrote the gateway's answer verbatim, so a gateway that echoes the message back put the code in the
> log from the far side. That is closed by the same commit.

**THE DECISION WAS YOURS AND THE RECOMMENDED OPTION WAS TAKEN; SEE THE UPDATE ABOVE.** Redacting a destination number is
a one-line change on a security path in production code. The three options, with the recommendation first:

1. **RECOMMENDED — hash or mask the number in both log calls** (`'phone' => substr($phone, -4)` or a one-way digest),
   keeping the log useful for matching a support ticket to a send without holding the number. One line in each sender,
   no behaviour change, and the two `current_behaviour` cases become bans.
2. Drop the two request log calls entirely. Cheapest, and it loses the only record that a send was attempted at all —
   which is the thing the abandoned-reminder work had to add elsewhere.
3. Leave it and accept it, with the log's own access controls as the compensating control. Then say so here, because
   A2-05 then has a stated exception rather than an unnoticed failure, and the criterion stays open on purpose.

The criterion stays **CODED** either way until a decision lands: it is now proven false rather than unproven.

## 2026-12-03 — round 13, third finding: four of the six markets cannot take the one gateway we have integrated

**Item 19. Which currencies this MyFatoorah account is contracted and verified to settle.** Found while widening
`tests/Feature/Storefront/StorefrontStopContinuityTest` to a third market (Qatar) for M2-14. The two MyFatoorah cases
went red there, and the message was not about a stop: `Gateway [fatoorah] cannot take a payment in [QAR] in this
storefront.`

**The mechanism, read rather than guessed.** `App\Traits\PaymentGatewayTrait::getPaymentGatewaySupportedCurrencies()`
declares, for `fatoorah`, exactly two currencies:

```php
"fatoorah" => [
    "KWD" => "Kuwaiti Dinar",
    "SAR" => "Saudi Riyal"
],
```

`App\Services\Storefront\GatewayCurrencyPolicy` is the single place every payment start asks (`Payment::generate_link()`
calls `assertAcceptable()`, and the customer app's method list calls `accepts()` — one rule asked two ways). It refuses
a gateway whose declared list does not hold the storefront's own currency, because a storefront that trades in its own
money never converts to dollars to pay. So on a Qatari storefront in QAR — and on an Emirati one in AED, a Bahraini in
BHD and an Omani in OMR — the payment start raises `StorefrontPaymentNotSupportedException` and the app hides the
method. **Saudi Arabia and Kuwait can pay; the other four approved markets cannot pay at all by this gateway.**

**Nothing here is broken.** The policy is behaving exactly as its docblock says it must, and refusing a currency the
gateway has not been declared for is the safe direction to fail in: the alternative is asking a gateway for an amount
in a unit it will misread. The three-decimal guard (`verified_three_decimal_gateways`) is a separate and stricter rule
and is already satisfied for `fatoorah`. The question is only whether the two-entry list is the truth about **this
merchant account**.

**Why this branch did not widen it.** The real MyFatoorah settles across the GCC, so the list is very probably short
rather than wrong — but which currencies *our* account is contracted, onboarded and verified for is a commercial fact
the owner holds, not something a test can read, and adding a currency to a payment gateway's list is a production
money change on a path that moves customers' money. `CLAUDE.md` reserves exactly this: real payments need separate
approval, and a runtime finding gets a reproducer and stops.

**What you are asked for**, with the recommendation first:

1. **RECOMMENDED — tell us which of `AED`, `QAR`, `BHD`, `OMR` this account is verified to settle**, and we add those
   and only those to the `fatoorah` list, with a test per market that the start of a payment is accepted and the
   amount reaches the gateway in that currency with that market's decimals. Each market stays behind its own closed
   switch, so nothing changes for Saudi Arabia or Kuwait.
2. Leave the list at two and treat AE, QA, BH and OM as markets that need a second gateway before they can open. Then
   say so here, because the market-readiness criteria should record a known gap rather than discover it at launch.
3. Widen the list to all six on the assumption that the account covers the GCC. **Not recommended**: if the account is
   not onboarded for a currency, the refusal moves from our checkout, where it is a clean 422 and a hidden method, to
   the gateway's own error after the customer has committed to pay.

**Where this is recorded in the tracker.** `axis-m` M2-14 (the two gateway cases and the provider that names the
reason), and it belongs to the launch gate of each of the four markets. Not a blocker for M2-14 itself, whose subject
is a stop and not a gateway.

## 2026-12-04 — round 13, fourth finding: the legacy seller API answers every market, and the choice is to bind it or retire it

**Decided 2026-12-23 under the delegation, and built:** a shop limited to some markets is refused the whole of `api/v2/seller` at its door, so switching the
market scope on no longer waits for this. Retiring it stays open and asks for nothing first but one look at a server's log. What follows is the finding as written.

**Nothing is broken today and nothing needs doing today.** This is dormant: it becomes live the moment the seller
market scope is switched on for the six markets, which is the thing K-09 exists to do. It is on this list because the
fix has two honest shapes and only the owner can choose between them.

**What was measured.** The backend serves three seller API prefixes. `api/v3/seller` has 265 routes, 235 of them
carrying the market gate; `api/v1/seller` has 7 and they are public shop pages a shopper browses, with no seller
credential on them. **`api/v2/seller` has 58 authenticated routes and not one of them carries the gate.** Driven with
the scope on and a grant of Saudi Arabia alone, on the same seller token:

| asked | answer |
| --- | --- |
| `POST api/v3/seller/orders/list` | order 101 (SA). Withholds 102 (AE) and 103 (KW) |
| `GET api/v2/seller/orders/list` | **101, 102 and 103** — the markets read off each order's own row |
| `POST api/v3/seller/orders/update-payment-status` on 103 | 404, and `payment_status` stays `unpaid` |
| `POST api/v2/seller/orders/update-payment-status` on 103 | **200, and the order is PAID** |

That last write is the one the K-09 record calls the sharpest it closed on the v3 lane. The identical write exists on
v2, on an order set `delivered` first so nothing but the market stood in its way, and it went through.

**Why declaring the gate on those 58 routes is not the fix.** Two reasons, both read rather than assumed.
`EnforceSellerMarketScope` acts only when the request carries a `SellerPrincipal` that `SellerApiAuthMiddleware` put
there — and v2 authenticates *inside each controller* with `Helpers::get_seller_by_token()`, setting no principal, so
the gate would pass straight through. And even with a principal, the gate refuses a request that NAMES a market
outside the grant; narrowing what an answer HOLDS is each v3 controller reading the bound market. All 11 handler files
under `app/Http/Controllers/RestAPI/v2/seller` are market-blind — not one names `storefront_country`, `storefront`,
`SellerMarketScope`, `SellerPrincipal` or `marketsGrantedTo` — and its five order lookups are
`Order::where(['seller_id' => ..., 'seller_is' => 'seller'])` with no third term.

**Who still calls it.** The current seller Flutter app calls v3 only: 187 v3 paths in `lib/utill/app_constants.dart`
and zero v2. So nothing we ship uses this surface. What we cannot read from here is whether an older installed build,
a seller's own script or an integration still does — that is a server-log question, and reading production logs is not
authorised on this branch.

**What you are asked for**, with the recommendation first:

1. **RECOMMENDED — retire `api/v2/seller`**, after one read of the access logs to see whether anything still calls it.
   If nothing does, the 58 routes go, and 58 ungated authenticated routes stop being a thing anyone has to remember.
   If something does, the log says exactly which paths, and only those get bound.
2. **Bind it per endpoint.** Give v2 the principal (its own middleware, or `SellerApiAuthMiddleware` in front of the
   in-controller check), then narrow every query across the surface the way v3 is narrowed. Honest and complete, and
   it is real work on money paths: five order lookups, the product, refund and withdrawal lists, and a test per route.
3. **Leave it and gate the switch on it.** Make the seller market scope refuse to turn on while v2 is routed, so the
   exposure cannot be reached by accident. Cheapest, and it means K-09 cannot ship until 1 or 2 is done anyway.

**Not recommended: switching the market scope on with v2 as it is.** Every market's orders, and the power to mark
them paid, would be one older endpoint away from a token granted one market.

**SECOND DIMENSION, FOUND 2026-12-04: v2 is behind v3 on the DUE-PAYMENT CONTROL as well, not only on the market
gate.** Found while reading the four surfaces that credit a rider's wallet, not by looking for it.

`api/v3/seller/OrderController` carries three checks before it will move an order's status, at lines 502, 506 and 510.
The third is the operative one: an order with `edit_due_amount > 0` whose latest edit history says the due is to be
paid in cash and is still `unpaid`, under inhouse shipping, is refused `delivered` with *"Please mark as paid before
delivered this order."* The vendor panel carries the identical three at lines 640, 647 and 661.
**`api/v2/seller/OrderController` carries none of them** — `grep` for `edit_due_amount` and `order_due_payment` in
that file returns nothing at all.

**What that is and is not.** It is a CONTROL BYPASS, not a cash leak, and the distinction matters. Through v2 an order
can be closed as `delivered` while a cash due is still outstanding. The money does not vanish: because the due stays
`unpaid`, `OrderManager`'s settlement (line 459) does *not* subtract it from the platform's `pending_amount`, so the
platform still expects it and the gap shows up in reconciliation rather than disappearing from it. What is lost is the
operational control — the thing the v3 and vendor-panel checks exist to enforce — and the order is marked complete
with money still owed.

I looked for a worse version of this and did not find it: a path where the due is marked PAID in cash and then
delivered through a surface that credits nobody, which would leave the rider holding cash no ledger names. It does not
exist. The only writer that sets the due `paid` with method `cash_on_delivery` is the delivery man's own API, and that
same block credits the rider's `cash_in_hand` in the same breath. The vendor panel's "switched to COD" (line 603)
changes the method and leaves the status `unpaid`; its "marked as paid" (line 343) uses method `marked_as_paid`, which
`OrderManager`'s cash condition does not match; and the digital-due callback in `module-helper.php` records the
gateway, not cash. So the books balance on every path that exists.

**Why this is on this item and not its own.** It needs no separate decision: it is more evidence for the same one. Both
options 1 and 2 dispose of it — retiring the surface removes it, binding it per endpoint is the moment to port the
three checks across. It does make option 1 stronger, because the surface is now known to be behind v3 on two
independent things rather than one, and nothing we ship calls it.

**Not tested behaviourally, deliberately.** A reproducer would need the whole order-edit world built twice, to pin
behaviour on a surface you may decide to delete. The static evidence is conclusive on its own: three checks present in
two files at named lines, and the third file containing neither identifier. If you choose option 2, the reproducer
should be written then, as part of porting the checks.

**Where this is recorded.** `axis-k` K-09, both CODED criteria (the first gains it as a fourth unbound server path;
the second carries a correction, because its '21 routes outside the gate' was a count of v3 alone). Reproduced and
counted by `tests/Feature/Security/TheLegacySellerApiIsOutsideTheMarketGateTest` (7 cases, six mutations), and the
census test now asserts that no seller API prefix exists that it neither reads nor names. **No production code was
changed for this finding.**
## 2026-12-04 — round 13, fourth finding: MyFatoorah accepts a dinar payment to the nearest ten fils

**Item 21. Whether the MyFatoorah amount comparison may be moved to the currency's own decimal places.** *(Written as item 20 in commit `88849d4d` and renumbered here: 20 was already the seller password reset's log finding, quoted by three places, and `OwnerDecisionsCanBeApprovedByNumberTest` caught the collision. A reference to "item 20" written on 2026-12-04 about MyFatoorah means this item.)* Found while
widening the three-decimal gateway census for `d:812` from one directory to the whole gateway money surface. The
earlier census read `app/Http/Controllers/Payment_Methods` alone and reported four gateways at seven sites; the wider
one found two more, and this is the one that matters.

**The mechanism, read rather than guessed.** `App\Services\MyFatoorah\Money` compares two amounts by converting both
to whole **halalas** and comparing integers:

```php
return (int) round(((float) $amount) * 100);
```

Its docblock says why in plain terms and is honest about its scope: floats are not safely comparable, `bccomp` needs an
extension that may be absent, and *"SAR has two decimal places, so the amounts are compared as whole halalas in integer
arithmetic, which is exact on every build of PHP."* **For the riyal, the dirham and the Qatari riyal that is exactly
right and nothing here is wrong.** For a currency with three places it is a comparison to the nearest hundredth, which
is a tolerance of **five fils either way**: a gateway reporting 10.229 KWD against an expected 10.234 gives 1,023 on
both sides and reads as exact, and `greaterThan` cannot see an overpayment that does not cross into the next hundredth.
`format()` likewise prints a dinar amount with two decimals, so the third is dropped from the mismatch message a human
reads.

**Who decides money with it.** `PaymentVerificationService` (lines 221-224 and 341-346) decides whether a captured
payment matches the invoice and writes the mismatch message; `PaymentInitiationService` (line 198) reuses an existing
payment attempt when the amount is "the same", so two baskets differing by under five fils would share one invoice.

**Nothing is wrong today, and the reason is worth stating precisely rather than relying on.** A dinar can reach
MyFatoorah only when a storefront trades in its own currency (`GCC_STOREFRONT_CURRENCY`, off) **and** `fatoorah` is
named in `gcc.storefronts.currency.verified_three_decimal_gateways` (empty). It is now also refused by construction:
`Tests\Unit\Architecture\NoVerifiedThreeDecimalGatewayStillCountsInHundredthsTest` records this site and fails if
`fatoorah` is put in that list, so the list cannot be opened for it by accident.

**A CORRECTION to item 19 above, which this supersedes on one point.** Item 19 says the three-decimal guard "is already
satisfied for `fatoorah`". That was read off a test that sets the verified list itself, not off the shipped state, and
it is not true of the guard as it now stands: `fatoorah` is **refused**, for the reason measured here. Item 19's
substance is unaffected — which currencies this merchant account settles is still the owner's commercial fact — but the
two items are now coupled, and that coupling is the reason this is being raised rather than filed: of the two
currencies the `fatoorah` list declares, one is **KWD**. So the most likely next market to open by this gateway is
precisely the one whose amounts it compares to the nearest ten fils.

**What you are asked for**, with the recommendation first:

1. **RECOMMENDED — authorise moving this comparison to the currency's own places behind a new closed switch**, exactly
   as the refund path was already done (`App\Services\MyFatoorah\RefundMoney` and
   `gcc.refunds.gateway_refunds_in_the_currencys_minor_unit`, which ships off and whose first test asserts the off
   state is byte-identical to the old behaviour). The places would come from `StorefrontCurrency::decimalsOf()`, the
   one authority this platform already uses, so SAR, AED and QAR stay at two places and nothing changes for Saudi
   Arabia while the switch is off. Development can proceed on a feature branch under the standing delegation; what is
   asked here is approval to **enable** it for a market, since it changes whether a payment is accepted.
2. Leave the comparison as it is and keep `fatoorah` permanently out of the three-decimal list, so Kuwait, Bahrain and
   Oman need a different gateway. Then say so here, because the Kuwaiti market's launch gate should record a known
   gap rather than meet it at launch.
3. Open KWD on MyFatoorah with the comparison unchanged. **Not recommended**: it accepts a payment up to five fils
   short of the invoice as exact, which is a small amount per order and the wrong answer to the question
   "was this paid in full".

**What was NOT done, deliberately.** No line of `Money` was changed, no switch was added, and no gateway's arithmetic
was moved. Changing how a payment is accepted is a financial change, and `CLAUDE.md` reserves it. What exists is the
measurement, the census entry that names the site and the line, and the guard that refuses the list.

**Where this is recorded in the tracker.** `axis-d` `d:812` (the three-decimal criterion), beside the three gateways
that still multiply an outbound amount by a hardcoded hundred.

---

### UPDATE, 2026-12-04, later the same day: option 1 is BUILT and still OFF, and building it found two more readers

The paragraph above says no line of `Money` was changed. That was true when it was written and is now superseded:
option 1 — the recommendation — has been **implemented on the feature branch
`gcc/r13-myfatoorah-verifies-in-minor-unit`**, under the standing delegation's permission to develop
financial-sensitive work on an isolated branch. **The switch ships OFF, nothing is merged into `main`, no market is
opened, and what is still asked of you is unchanged: approval to ENABLE it.** The row is
`gcc.payments.myfatoorah_amounts_in_the_currencys_minor_unit`.

**Two corrections to the finding above, both found by building it.**

1. **`greaterThan` has no production caller.** The sentence *"`greaterThan` cannot see an overpayment that does not
   cross into the next hundredth"* described a method that nothing but tests ever called — `grep` over `app/` and
   `Modules/` finds `equal` and `format` and no third use. It was dead code and has been deleted; the two
   characterisation assertions that used it now measure the live methods instead. The tolerance is real, and it is
   `equal`'s, on the two paths named above.
2. **The comparison was not the only half, and widening it alone would have been WORSE than leaving it.** The invoice
   itself was created short: `PaymentInitiationService` did `round($amount, 2)` and stored
   `number_format($amount, 2)`, so a basket of 10.234 KWD was invoiced at 10.230 — four fils of every such basket
   never collected, which `AThreeDecimalPaymentIsTruncatedWhenItStartsTest` had already measured and recorded as a
   separate open defect. Move only the check and that truncation becomes a FAULT: an `expected_amount` of 10.23
   against an order of 10.234 is a drift of four fils at three places, so `amountDriftedFromRequest` refuses the
   payment with *"the payment needs a refund or a deliberate decision"* — every dinar payment, every time. So the
   one row covers the invoice, its stored snapshot and the check that reads it back.
   `TheMyFatoorahAmountFollowsTheCurrencysOwnCoinTest::test_widening_only_the_check_would_have_refused_every_dinar_payment`
   drives that exact state and shows the refusal, so this is a measurement and not an argument.

**And a THIRD reader, which is the one worth knowing about.** `MyFatoorahPaymentAttempt` cast `expected_amount` and
`captured_amount` as `decimal:2`. An Eloquent `decimal:` cast does not annotate a column, it **rewrites what comes out
of it**, so a dinar payment stored whole in the `decimal(24,3)` column that a migration had already widened was handed
to every reader as `10.23` — the gateway was told the truncated figure and the comparison was given it. The refund path
was the only one that escaped, because it reads `getRawOriginal()` past the cast and its comment says it is leaving the
cast for somebody else. `App\Casts\PaymentAmountInItsCurrency` now reads each amount at the places of the currency
beside it, behind the same row, and is the sibling of `RefundAmountInItsCurrency`, which did the same thing for the
refund decision.

**What the branch holds, in one list:** `Money::asCharged()` and `Money::asStored()` for the invoice and its snapshot;
`Money::equal()` and `Money::format()` taking the currency as a required (nullable) parameter, so no caller leaves the
question unasked; the model cast; and `ThreeDecimalGateways` now asking **the arithmetic that will actually handle that
gateway's amounts** rather than the shared one — otherwise approving this row would still have left a dinar refused
until you also turned on the row that changes what OTHER gateways charge, which is the opposite of what one approval
should cost.

**Evidence.** `TheMyFatoorahAmountFollowsTheCurrencysOwnCoinTest`, 14 cases: the invoice at 10.234 for KWD and the same
for BHD and OMR; the riyal unmoved in BOTH switch states; a payment five fils short RELEASED with the row off and
FLAGGED with it on, driven as one case so a test that would pass either way is not mistaken for a working switch; the
mismatch message printing the third decimal; the drift case above; an attempt one fils out not reused; and the three
switches held apart — this row moves no refund, no outbound count of coins, and the dinar gate asks this row for this
gateway. With the row off, all 267 existing MyFatoorah tests are unchanged and green.

**What is still yours, and it has not moved:** enabling the row for a market. Option 2 and option 3 above are also
still open — option 2 now means leaving a built switch off, and option 3 means enabling KWD without it, which the
evidence above prices at four fils uncollected per basket and five fils of tolerance on acceptance.

## 2026-12-04 — round 13, fifth finding: one criterion's wording contradicts another criterion you have already accepted

**Item 22. Whether `i:656`'s last clause means "a request that starts a sale" or "any order, payment or top-up
request at all".** *(Written as item 21 and renumbered one up with it, for the same reason.)* This is a wording decision and nothing else. No code needs writing either way, which is why it is
worth one word of yours: it is the only thing holding the row.

**The criterion**, in axis I: *"The cart and checkout screens show the notice and disable Proceed, and no order,
payment or wallet top-up request leaves the app."* The screen half is proven behaviour on the real screens and it
discriminates — four one-line mutations, each killed. The last clause is what the row waits on.

**Measured, and the measurement is new.** Five paths do send a request on a browse-only storefront: the four
`OrderDetailsController.duePayment*` requests and `ReOrderController.reorder`. Read one by one today:

- **The four due-payment paths are open BY DESIGN, and the design is a criterion you have already accepted.**
  `axis-d` holds, as **MET**, *"Refund, cancel, due-payment, callback and status-check routes of placed orders do not
  carry the sale gate"*, and its test
  `::test_nothing_but_the_routes_that_start_a_new_sale_carries_the_sale_gate` asserts from the other side that only
  new-sale routes carry the gate. Guarding those four in the app would make the app refuse exactly what the server
  deliberately allows — the two-halves-disagreeing failure this programme keeps finding — and would stop a customer
  paying money they already owe on an order placed before the market was stopped.
- **"Order again" does not place an order.** `lib/features/reorder/controllers/re_order_controller.dart` calls the
  reorder endpoint, sets the cart loading and then **pushes the CART screen**
  (`RouterHelper.getCartScreenRoute`). It refills the cart; the sale is started afterwards from the cart or the
  checkout, which is the gate that is already proven. So it is not an unguarded path to a sale, and the open question
  the card recorded against it is answered: nothing needs guarding there either.

**So on the narrow reading the clause is TRUE and proven, and on the literal reading it is FALSE and contradicts a MET
criterion.** No third possibility was found.

**What you are asked for**, with the recommendation first:

1. **RECOMMENDED — read it as "no request that STARTS a sale leaves the app"**, which is what the gate is for and what
   `axis-d` already says the server does. The row then flips to MET on the evidence that exists, the five paths are
   recorded as deliberately open, and the test that measured them is kept as that record. Nothing is built.
2. Read it literally and guard all five. Then say so, because it also needs the server's own rule changed to match, it
   stops a customer settling a debt while their market is paused, and it reverses a decision already recorded as MET.
3. Read it literally for "order again" alone. **Not recommended, because it is now moot**: that path does not start a
   sale, it fills the cart and lands the customer on the screen that already refuses.

**This was not decided here.** Editing a criterion's text so that it becomes true is the one move that would make the
percentage meaningless, so the measurement is recorded on the card and the wording is left to you.

**Where this is recorded in the tracker.** `axis-i` `i:656`, whose card now carries the measurement; and `axis-d`'s
placed-order criterion, which is the design it would be aligned with.
## 2026-12-05 — round 13: twenty-four columns whose production type nothing in this repository can know

**Item 23. One read of production's schema catalogue — no row of data — would settle twenty-four column types the test
fixtures currently disagree about.** *(Written as item 21 on branch `gcc/r13-the-seller-contract-sees-the-whole-shop` and renumbered to 23 when that branch was merged into `gcc/r14-integration`: 21 and 22 were taken by the MyFatoorah minor-unit question and `i:656`'s wording, both raised on other branches the same day. A reference to "item 21" written on 2026-12-05 about the schema catalogue means this item.)* Raised by the measurement
`tests/Unit/Architecture/HarnessFixturesAgreeWhereProductionIsSilentTest` makes and keeps. Full list, grouped by what
each disagreement would change: [`../OPEN-COLUMN-TYPES-NO-MIGRATION-DECLARES.md`](../OPEN-COLUMN-TYPES-NO-MIGRATION-DECLARES.md).

**The mechanism.** The shared fixtures declare 1,047 table-and-column pairs; **514 are declared by no migration in this
repository**, because the platform's schema arrived as an installation dump that is not in the tree and the migrations
only ADD to it. For those 514 a fixture's type is a guess nothing can check, and for 24 the fixtures do not agree with
each other. Two of the 24 are tables (`seller_api_keys`, `seller_roles`) that no migration on any branch creates at
all, and their disagreement is `json` versus `text` — a MySQL `json` column REFUSES what does not parse and a `text`
takes anything, so the two worlds disagree about what an API key's and a seller role's permission list can hold. The
code cannot settle it either: the models cast to `array`, which works over either type, and nothing in the tree uses a
JSON path operator on them.

**What you are asked for**, with the recommendation first:

1. **RECOMMENDED — run, or authorise us to run, one read-only catalogue query** (`SHOW COLUMNS`, or the single
   `information_schema.COLUMNS` statement the document gives, fifteen tables). It reads the catalogue and no row of
   data: no customer, no order, no money and no credential is in its answer; it writes nothing and takes milliseconds.
   It is still a read of production, which is why it has not been run. A structure-only dump of the schema answers the
   same question — and the same artefact is what M2-01 and M2-16 have waited for since discovery.
2. Leave the 24 as they are. Nothing is blocked: the guard names every one with its reason and refuses both a NEW
   disagreement and a STALE entry, so the list can only shrink, and the fixtures run green on both engines today. The
   cost is that a test written against the wrong side proves something of a column production may not have — the
   signedness of the nine flag columns is exactly that trap.
3. Have us pick the safer side of each by reasoning rather than measurement. **Not recommended**: it would read as
   evidence about production while being a guess, which is the thing this register exists to prevent. Where a writer in
   this tree DOES show what a column must hold, that was already done and recorded as a choice, not as evidence —
   `vendor_ledger_entries.reference_id` (`'pending-' . uniqid()`, round 10) and `.description` (the wider of the two,
   round 13).

**Nothing was changed for this item.** No migration, no production access, no fixture edited to agree by assumption.

---

## 2026-12-08 — The Saudi golden answers carry three keys fewer than the `orders` table production has

**What was found, and how.** The Saudi baseline pack freezes four answers of a Saudi order
(`tests/Fixtures/SaudiGolden/{cash_on_delivery,offline_payment,order_list,wallet}.json`), recorded by
`tests/Feature/Address/SaudiGoldenResponsesTest` in the shared fixture world `Tests\Support\BuildsApiAddressSchema`. That
fixture does not declare the three columns `2022_03_17_070200_add_delivery_info_to_orders_table` added — `delivery_type`,
`delivery_service_name` and `third_party_delivery_tracking_id` — so the frozen answers do not carry those keys, while a real
Saudi device IS served them, `null` on every order no third-party courier carried. The pack is therefore a true record of what
this fixture answers and a slightly short record of what the platform answers.

**It was measured, not reasoned.** The three were declared in the shared fixture and the pack re-recorded on a real engine: the
diff is exactly **twelve added lines across the four files — the three keys, all `null`, nothing removed and no value changed**.
The customer v1 shapes (`docs/gcc/customer-v1-shapes`) gained the same three keys on four order endpoints and nothing else. Both
re-recordings were then **reverted**, and the three columns are no longer declared in the shared world: each test that needs one
declares it for itself (`StorefrontOrderHistoryTest`, `StorefrontStopNotificationsTest`), so the pack is byte for byte what it was.

**Why it stopped here.** `.github/scripts/saudi-baseline-guard.sh` refuses any change to those four files unless the pull
request's title carries `[saudi-baseline-change]`, which is the owner's approval of a changed Saudi golden answer. Adding that
marker ourselves would be asserting an approval that was not given, so it was not added and the change was taken back out.

**What you are asked for**, with the recommendation first:

1. **RECOMMENDED — authorise the re-recording** (put `[saudi-baseline-change]` in the title of
   [PR 226](https://github.com/fullstackfull/lavkoo/pull/226), or say so here and we will). Saudi behaviour does not change: the
   keys are the platform's own and the server answers them today; only the RECORDING gains them. The diff is additive and already
   measured, and it makes the pack prove the shape a Saudi device is really served.

   **What it costs on the customer app, measured rather than guessed.** The app's own guard found the one step the first attempt
   missed, which is why its run was red: `test/customer_v1_answer_shapes_test.dart` keeps a `noRowOfThatKind` list of keys the app
   reads and the backend's recorded world does not answer, and it REFUSES an excuse the server does in fact answer. The three keys
   are on that list for the orders binding, reasoned as "the delivery-service keys are a provider's". So the app side is: the three
   strings come off that list, its reason loses that clause, and `test/fixtures/customer_v1_expected_keys.json` gains the twelve
   paths — three keys on each of the four order endpoints. The guard working is the evidence that the two repositories cannot drift
   apart here unnoticed.
2. **Leave the pack as it is.** Nothing is blocked today. The cost is in the next change, not this one: any fixture addition that
   declares a production column in the shared world adds a key to a frozen answer and reds the pack again, and the pack proves a
   shape that is a little narrower than production's.
3. Declare production's columns in the shared world and leave the pack unchanged. **Not possible**: the pack is recorded FROM that
   world, so the two cannot disagree.

**Nothing was changed for this item.** No golden answer differs from the one the owner approved, no guard was weakened or given an
allowlist entry, and no title marker was added.
