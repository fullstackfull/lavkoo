# LAVKOO — execution state

The one file to read to resume. It says what was finished last, what is next, what is waiting on the owner, and where
the work is. It is updated as part of each batch, not as a separate exercise.

**Standing authority (owner, this session).** Continuous independent development on `gcc/development`, one branch per
repository, without asking for approval per feature or per technical decision. Forbidden without separate approval:
production deploy, production data, real balance migration, activating a country before G0 closes, weakening a security
or financial control. A pending owner decision stops its own task, never the project.

---

## Round 13 (2026-12-03) — the two CI 717 failures fixed at the root, and the two rows whose only hold was a CI read

**Branches.** `gcc/r13-integration` (backend, cut from `gcc/r12-integration` at `3f2c1e33`), pushed in step with a safety ref
`gcc/r13-tracker` so no push to the PR branch cancels a run in flight. Draft PR
[lavkoo#171](https://github.com/fullstackfull/lavkoo/pull/171). The two Flutter repositories were read, not written, this round.

**Figures, re-measured after each batch: 1,508 → 1,516 MET, 156 → 148 CODED, 95 MISSING unchanged, in code 1,664 unchanged,
proven 86%.** `check_citations.php` stays at `unresolved: 0` throughout.

The first four flips were re-reads of evidence that already existed. The next four were earned by run
[722](https://github.com/fullstackfull/lavkoo/actions/runs/47140680446) on frozen head `e4c67b54` and by one new guard, and each
names its jobs on its own card:

| card | what closed it |
|---|---|
| `axis-m`:664 one SKU in two markets, both engines | concurrency jobs `144375419102` (MySQL 8.0) and `144375419143` (MariaDB 11.4.2), **plus their skip lists**: `CountryPoolPublishTest` skips its whole class on SQLite, and a skipped class also reports green |
| `axis-c`:102 an in-house line records its source | `Payment tests` `144375419852` / `144375420791`, 440 tests each, no skipped test in either |
| `axis-i`:788 refunds, settlements and shipments while a market is stopped | six jobs across Checkout, Marketplace and Fulfillment on both engines, none of them skipping the three classes |
| `axis-i`:831 the storefront runbook states the four things | a new guard rather than a run: `tests/Unit/Ci/TheStorefrontRunbookStillTellsAnOperatorWhatToDoTest` |

**Three cards are now held by the run that reads the integration push, and nothing else:** `axis-d`:799 (a payment start takes its
currency from its storefront), `axis-i`:234 and `axis-m`:513 (both ride the Notification/Queue matrix group, which run 722 reported
red for the fixture fixed in `00025c7d`). Two more became CI-held this round by being built: M2-17's product-inheritance clause and
its old-app answer clause (`axis-m`:876 and `axis-m`:881).

### CI 717 held exactly two failures, and both were real

Run 717 (`47105308350`, head `e2ab6099`) was read job by job. The handoff that named it said the second failure was specific to
MariaDB in strict mode; **that is wrong, and the correction matters more than the fix**: the job that runs the whole suite on
SQLite failed on the same test. Reading that one job is what establishes the count — 58 jobs, two distinct failures, no others.

| failure | root cause | fix |
|---|---|---|
| `TableOwnershipTest::test_every_table_a_migration_creates_is_classified` — `abandoned_cart_reminders` is created by a migration and classified nowhere | the round-12 ledger migration landed without its register entry. The guard is the one that would catch exactly this | `docs/gcc/table-ownership.json`: the table is **`derived`**, because it holds no country column and its market is read through `cart_group_id -> carts.product_id -> products.storefront_country`, which is what `StorefrontCatalog::countryOfCartGroup()` already does and the only place that answer lives. The entry records the derivation's known end: the `carts` rows are deleted when the order is placed, so a row that had to answer for its market *after* that moment would need a column of its own |
| `AdminStorefrontLifecycleScreenTest::test_a_change_records_when_it_was_made_on_the_record_and_on_the_audit_line` — the market-readiness timestamp read `null` | **a clock-ordering bug in the test, not a defect in the code under test.** `travelTo('2026-12-02 09:41:00')` ran *after* `meetThePrerequisitesOf()`, whose legal texts are dated `now()->subDay()` by `BuildsStorefrontLegalDocuments`. Under the frozen clock no text was yet effective, `StorefrontLegalReadiness` refused the market, `markReady` never ran, and the test then read the `changed_at` of a change that was never made | `travelTo` moved before the prerequisites — the convention `Tests\Support\SeedsPlatformMarketData` already follows — and **an assertion added that the ready step was actually taken**, so the next time the step is refused the test says so instead of reporting a null timestamp. The docblock now names the mechanism and the computable green window |

Neither fix weakens a test. The timestamp was not stubbed and no artificial time was inserted: the second fix makes the test
*stricter* by one assertion. Teeth, both proved locally on SQLite: reverting the register entry turns `TableOwnershipTest` red on
the unclassified table; reverting the clock order turns the lifecycle test red at the **new** assertion with
`KW does not meet what it needs to sell: legal_texts` and `-'ready' +'draft'` — which is the failure the old test could not report.

### The two rows raised, and why these two and no others

Both were held by a sentence that said so in as many words. The rule of round 11 section 7 is that a flip needs proof somebody
else can re-run, and in both cases that proof had been produced and not read.

| row | what it had been waiting for | what closed it |
|---|---|---|
| **A2-10** — order history filtered by market, both halves | "BOTH halves are built and each has a named passing test on a named head" was the stated condition | lavkoo run `46793670365` @ `bb70372d` (54 success / 2 skipped / 0 failures; each of the three Storefront jobs success; `StorefrontOrderHistoryTest`, 24 methods) and lavkooapp run `46786801534` @ `127aff96` (all six jobs; `test/order_history_market_filter_test.dart` present). The card keeps its two caveats: the feature ships dark, and what to show when no market is picked stays the owner's |
| **K — the seller app's analyzer baseline** | the card said it in one line: "STILL CODED and not MET for one reason only: the CI read on that head" | lavkooappseller run `46935284108` (run 99) @ `637caf13`: `success`, four jobs success, the guard job printing `39 issues found.` and `The analyzer found 39 findings (0 errors); the recorded state is 39.`, **39 `info` lines and zero `warning` lines** in the dumped finding list, `tool/analyze_baseline.txt` = `39` at that commit, and both guard test files present |

### What was examined and deliberately not raised

- **M1-14, the staging seeder.** Its note named two holds, and only one is now closable: `tests/Feature/Seeders` *is* in a
  real-engine CI group since `25621bd0`. The other clause — "the seeder has never run on a staging server or against the
  proprietary dump's schema" — needs a staging host, so the row **stays CODED**. A criterion is not raised while one of its
  clauses is unproven, and this is the shape most of the remaining pool has.
- **I2-16, continuity in each stop mode.** The criterion's gap is named identically in its card and in its own test's docblock:
  *a refund decision, a refund payout, the submission of a shipment to a courier and a settlement run while a storefront is
  stopped* are not driven. The entry points were located this round so the next account does not repeat the survey — they are
  written down in the handoff. Not driven, so **it stays CODED**.

### I2-16: the four undriven flows were four, then three, then one, then none

The criterion — *for each stop mode, refunds, webhooks, settlements, shipments and support for earlier orders keep working* — had one
stated hold, named identically in its card and in its own test's docblock: **"Not driven: a refund decision, a refund payout, the
submission of a shipment to a courier and a settlement run while a storefront is stopped."** All four are now driven, and the first of
them cost nothing but a re-read.

| flow | how it was closed |
|---|---|
| the submission of a shipment to a courier | **it was already driven** and nobody could find it. `tests/Feature/Fulfillment/ShipmentsLeaveWhileAMarketIsStoppedTest` (16 cases) was written in round 9 *because* of this very note, and then cited under axis-K instead of here, so both readers of I2-16 were told the flow was uncovered. Verified rather than taken on trust: 16/16 green, 104 assertions, and the teeth re-measured — a gate in `ProviderOrderDispatcher::dispatch` turns 9 red, and the 7 that stay green are exactly the 4 selling-neighbour cases plus the 3 no-stop controls |
| a refund decision, and a refund payout | **`tests/Feature/Refund/RefundsAreDecidedWhileAMarketIsStoppedTest`** (8 cases, new). The customer's question: the Emirates storefront was paused on Tuesday, and on Wednesday the platform owes me a hundred for the order I returned. *A stop must close the till, not the cash drawer.* Both actions run on the real controllers through `Tests\Support\Refund\RefundFlows`, the helper the sequential characterization tests and the refund concurrency workers already share. Payment is asserted, not the absence of an exception: the wallet balance, the ledger row naming `refund_<id>`, the loyalty points taken back, the refund transaction, and for the payout that the order stops owing it. 8/8, 50 assertions; a stop check in either controller turns 6 of 8 red with both controls green |
| a settlement run | **`tests/Feature/Marketplace/SettlementsRunWhileAMarketIsStoppedTest`** (8 cases, new). The seller's side of the same principle. Driven on the real `SettlementEngine`: calculated with the earning claimed, approved, paid with its reference, nothing left owing — once with one market stopped, and once with **every** market stopped at once, which no configuration can answer by accident. 8/8, 98 assertions; a check in `calculate()` turns 6 of 8 red, controls green |

**A finding kept rather than worked around:** `vendor_ledger_entries` carries **no market**. The first draft of the settlement test
stamped the earning with the stopped market and failed on `no such column: country` (the `country` on that schema helper is the
customer's, on `users`). So an earning cannot be tied to a storefront today, and "settling the stopped market's earnings" is not
something the schema can express — which is worth knowing before anyone writes a criterion about per-market settlement.

**The row still reads CODED in this commit**, for one reason: these files are green locally and no CI job has read them. That is the
only thing between it and MET, and it is the shape the flip rule asks for.

### A real failure CI 718 found, and why the fix is not a weakening

`WalletBalanceCurrencyConcurrencyTest` went red on MariaDB: the loser of the wallet race was refused
`[403, 'Your cart has changed. Please check it and try again.']`, which was not on its accepted list.

Not a defect and not a flake. That list was measured on 2026-11-30 — the file says so, and says it was the first time the test had ever
run — and the thing that answers the loser this way landed **after** it, in round 12: owner-decisions **item 16 option B**. `OrderManager`
now sees that every cart group of the checkout was already ordered by another checkout and refuses with `OrderRefused::CART_CHANGED`
instead of walking into `Helpers::sales_commission_before_order` and dying on `[0]`. It is the same race the already-accepted `500`
branch covers, **answered better**: a clean 403 with a sentence a customer can act on, in place of a crash.

So the fourth shape was added because it was observed and because it is correct. The evidence that it is correct is that every assertion
above it held in that run — one order placed, one refused, one wallet transaction, `wallet_balance` exactly `0.000000`, stock 9. **No
overdraw and no double-spend**, which is what the test is named for; only the words the loser was given differed. Had the ledger moved,
the ledger assertion would have failed first. No sibling test pins a closed list of refusal messages, so nothing else carried this
exposure.

### A real defect a local run found: the shipping money code needs an extension nothing declared

Running `tests/Feature/{Refund,Marketplace,Fulfillment}` locally — 1,924 tests — gave 7 errors, all
`Call to undefined function App\Services\Shipping\bccomp()`.

`app/Services/Shipping/CrossBorderRouteRate.php` and `CrossBorderRouteRateBook.php` use bcmath for **every** shipping amount, and
deliberately: a rate added up in floats is wrong by a fraction of a halala and then wrong in a ledger. But `composer.json` declared nine
extensions and not that one, and **`ext-bcmath` appears nowhere in `composer.lock` either** — no dependency asks for it. CI installs it
through the workflow's `PHP_EXTENSIONS`, so every job has always been green and nothing ever said it was required.

So on a host without bcmath, `composer install` **succeeds** and the first cross-border rate computed is a fatal error. It is declared
now, which moves that failure to install time — the purpose of the `ext-` requirements and the convention the other nine follow.
**Deployment-visible, and stated as such:** a deploy to a host lacking bcmath is now refused by composer rather than dying later. That is
the intent, and it is one line to revert.

Beside it, `tests/Unit/Architecture/EveryExtensionTheCodeNeedsIsDeclaredTest`, so the tenth is not forgotten the way this one was: it
scans `app/`, `Modules/`, `routes/`, `config/` and `database/` for calls to functions that cannot run without their extension and fails
naming the file and line. Red before the declaration naming the real call site, green after.

Two things it taught, both kept in its docblock because both are the kind of mistake that recurs:

- **It asks "would composer refuse this install", not "does the root name it".** The first draft read only the root `require` and
  reported `ext-mbstring` as a finding. **That was wrong** — the lock shows mbstring required by twenty packages, so such a host is
  refused already. Reading the root and every locked package together leaves bcmath as the only one genuinely unprotected.
- The function map is written out **by hand** rather than read from `get_extension_funcs()`, which needs the extension *loaded* and so
  returns false on the very machine that is missing one — silent exactly where the problem is.

**This is also the answer to a question the environment kept raising:** this container has no bcmath, no MySQL, no MariaDB and no working
Docker, so a local run is a partial read by construction. It is still worth doing — it found this.

### One clause of M1-14 closed, and the row still CODED

The staging-seeder card said "no CI job has ever run the directory". Read off the job log rather than the workflow file: in run 717 the
job `Storefront tests, MySQL 8` invoked phpunit over `tests/Unit/Storefront tests/Feature/Storefront tests/Feature/PlatformAdmin
tests/Feature/Seeders` and reported `Tests: 7390, Assertions: 62699, Failures: 1, Skipped: 18` — the one failure being the lifecycle
screen test fixed in `6174d357`, none of the 18 skips in that directory. So the seeder's tests ran on MySQL 8 and passed. **The row stays
CODED** on the clause no CI run can close: the seeder has never run on a staging server or against the proprietary dump's schema.

### A second real defect, found by asking what a shop that has never opened a screen can pay with

Two of the three payment starts put the shop's name and logo into a gateway's `additional_data` by indexing the setting
directly — `getWebConfig('company_web_logo')['path']`, and on the wallet top-up
`BusinessSetting::where(['type' => 'company_name'])->first()->value` — while the third, the checkout start in the same
controller, read both through helpers that answer for a shop that has neither row. `company_web_logo` and `company_name` are
written by the admin panel's website-setup screen and by **nothing else**: no migration and no seeder in this repository
creates either. So on a shop whose operator has not opened that screen, the wallet top-up and an order edit's due payment were
a **500 at the moment the customer pressed pay**, while that same customer's checkout went through.

Four distinct 500s were measured, not inferred: `Trying to access array offset on null` for the logo on both starts, and
`Attempt to read property "value" on null` for the name on the top-up. A fifth case is not a crash but a disagreement — with
the rows present the top-up told the gateway `"Lavkoo"` where the checkout told it `Lavkoo`, because the raw `->value` read
skipped the JSON decode `getWebConfig()` does.

**Why no test had ever met it, which is the part worth keeping:** every harness that drives a payment start seeds both rows
first. `PaymentCurrencyTestCase::aStoreWithBranding()` says so in as many words, and `StorefrontPaymentMethodCheckoutTest`
seeds them again. The fixtures were standing in for a screen nobody had opened — the same shape of blindness as round 12's
item 15, where nothing compiled the partial.

Both starts now read the branding the way the checkout start already read it, and the change is confined to the broken cases:
`storageLink()` answers status 200 with a path when the file is on the disk, so that case is passed through untouched; it
answers 404 with a **null** path when the file is gone, which the old read handed the gateway as a null; and a missing row
raised. One case unchanged, two changed and both broken. Evidence
`tests/Feature/Payments/EveryPaymentStartSurvivesAMissingBrandingRowTest` (7 / 29) and
`tests/Unit/Architecture/EveryPaymentStartReadsItsBrandingThroughAHelperTest` (3 / 15). **TEETH: reverting the two files
turns 5 of the 7 behaviour cases and 2 of the 3 scans red**; the two that stay green are the control that drives the CHECKOUT
start, which was never broken, and the scan's own anti-vacuity check.

It is a production read on a money path, so it is on the branch and in the draft pull request and **not merged**. The finding,
the three cases, the teeth and the eight further reads of the same shape that were deliberately NOT touched are
[item 17 of the owner's register](tracker/owner-decisions.md). Three of those eight look guarded and are not, because a `??`
after a cast or a comparison guards the result rather than the index — measured in a one-line script rather than assumed.

### Still with the owner, unchanged and not worked around

E-01 (the source of `users.wallet_balance`) stays suspended. `GCC_STOREFRONT_STATE_REQUIRES_AN_EMPLOYEE` stays **OFF**; the
security distinction the owner asked to have examined is written up in
[`CONSOLE_IDENTITY_AND_THE_AS_FLAG.md`](CONSOLE_IDENTITY_AND_THE_AS_FLAG.md) and changes nothing in code. The meaning of
`sent_at` on the abandoned-cart ledger is still the owner's to decide; the register entry written this round records the
column without deciding what it means.

### CI

Run **718** (`47118536583`, head `6174d357`) ended **cancelled**: 43 success, 2 failure, 13 cancelled. Its concurrency job found the
option-B failure above, that was fixed, and the branch then moved on twelve commits; pushing the final tree started run **719** and
`cancel-in-progress` cut 718's remainder. The thirteen cancelled jobs include every one that would have confirmed the two 717 fixes on a
real engine, so **718 did not confirm them.** Run **719** (`47125944445`, head `908e3021`) is the comprehensive run on the final tree.

In both, one job is red — **`Deployment overlay (artifact, deploys nothing)`** — and it is red *by design*: `build-overlay.php` exits 1 because the diff against
`PILOT_BASELINE=698aa1e` touches `Modules/`, `public/`, `robots.txt` and `.htaccess` and deletes two files, on the rule that
"a release that silently starts writing to Modules must not install itself because nobody looked". It deploys nothing and it
runs only on pull requests. It is not a regression and it is not to be "fixed" into green.


### The batch after the CI section: three CODED clauses closed, and the CODED pool measured honestly

Seven commits on `gcc/r13-tracker` (`b2cdfb19`, `9489e994`, `6bce1018`, `ee58e57d`, `a22284ec`, `90396bc5`, `73076f76`), each pushed as
it was made. All three clauses are proven locally and wait on one CI read.

**M2-14 - the end-to-end scenario on ONE order, and a third market.** Every driven case of
`tests/Feature/Storefront/StorefrontStopContinuityTest` placed its own order and ran one action on it, which answers *does this action
still work while a market is stopped* and not *does an obligation the platform took on before the stop run to the end*. One order now goes
the whole way with the market stopped under it: the courier has it, reports it on the way, it is delivered, the earnings are booked, the
customer asks for their money back, and an administrator gives it back through the real admin screen. The card's named obstacle was the
whole of the difficulty: `Tests\Support\Refund\RefundFlows` recreates this file's entire world and seeds its own order by fixed id, so
`Tests\Support\DrivesTheAdminRefund` - the refund desk alone, laid on an order that already exists - is what makes the scenario
possible. Qatar went into the SHARED provider, so nine of the ten driven flows run on a market that is neither Kuwait nor the default.
79 tests -> 103 (the figure first written here was "65 -> 103" and it was wrong: 65 was this file's count earlier in the round, not at `1c6d62ce`. Measured by checking that head's copy of the file out and running it: **79**. The arithmetic is the reason to care -- 24 new cases here plus 8 in the theme-head file is the +32 both Storefront-carrying groups report in run 724, where +46 would have meant fourteen cases that never ran.)

**M1-05 - "every one-time code" closed by a census.** The two scans could not answer *is there a code issuer nobody has looked at*, and
the card had the proof: a constant written at the e-mail resend as `(int) str_pad('9', 4, '9')` left all 27 cases green. Every
`random_int(` in `app/` and `Modules/` is now counted per file and must be a mode decider (12 draws), a code issuer that never asks the
mode (13 draws, random in live because random in every mode), or a draw that is not a one-time code (14 draws, each named): **39,
accounted for one by one**. The two deciders no case drives are now pinned as reached by **no route at all**, which is a stronger answer
than a driven case. 27 tests -> 33.

**F-12 - the real page head rendered.** A layout whose `@if` guard is always false passed all sixteen cases of
`StorefrontThemeDesignTokensTest`, and nothing else covered it either. Rendering a storefront page in a test does not help: every such
test renders through a test-only stand-in shell, and `ThemeServiceProvider::register()` adds the theme's view path only
`if (!App::runningInConsole())`. So `StorefrontThemeTokensReachThePageHeadTest` renders the real layout's own two lines, located in the
real file and handed to `Blade::render()`. The guard mutation now reddens 6 of 8 and dropping the `@include` reddens 8 of 8. The
draft-preview branch is compared across both surfaces as well.

### Rules this batch adds

- **A test against `/api/v1/auth` may make three requests and no more.** That prefix carries `throttle:auth`
  (`auth_attempts_per_minute` of the platform policy) and answers 429 from the fourth request of a minute. Nine requests in one case
  measured the limiter and not the mechanism, and the symptom reads exactly like a code issuer that has stopped being random.
- **A storefront page cannot be rendered in a test**, so a claim about what a page's head emits has to be made another way: locate the
  lines in the real layout and render them. Both reasons are mechanical and permanent - the stand-in shell at
  `tests/Support/views/storefront/layouts/front-end/app.blade.php`, and the theme view path that is only added outside the console.
- **An inert mutation is the mutation's fault more often than the test's**, and that is now four occurrences in this round. The newest:
  `StorefrontContext::current()` returns the context object, so `!== 'QA'` compared an object to a string and was always true.
- **A tracker card edit alone can trip the assessment freshness guard.** This batch's F-12 edit moved the cited-test-file count from 264
  to 265, `ExecutiveAssessmentIsCurrentTest` went red, and the refresh belongs in the same commit.

### The CODED pool, measured rather than guessed

Of the 148 CODED criteria, 34 carry a phrase like "no test" or "not driven". Reading all of them, the three above were the ones a test
could close. The rest divide by what actually holds each: **an owner decision** (`axis-i`:329 waits on Q-04 with both halves built and
driven; `axis-d`:53 needs a writer for `products.legal_entity_id` and what a product's company should be is the owner's; `axis-m`:775
needs the list of document types), **the app repositories' own CI** (`axis-m`:130 and M2-14's first clause, whose five Dart tests belong
to the app track), **production or staging access** (`axis-m`:288, :332, :1011, :1148), and **process criteria no repository test can
see** (`axis-m`:24, :45, :46, :48, :428, :1382, :1402 - what somebody typed at a shell, the order of approvals in git history). That is
where the next round's test effort should NOT go; those belong in front of the owner as decisions.

### One finding for the owner, reproducer in the test file and NOT fixed

`App\Traits\PaymentGatewayTrait` declares MyFatoorah as taking exactly `KWD` and `SAR`, and `GatewayCurrencyPolicy` refuses a gateway
whose declared list lacks the storefront's own currency. So a Qatari storefront in QAR - and an Emirati, a Bahraini and an Omani one -
**cannot start a MyFatoorah payment at all**, and the customer app hides the method: four of the six approved markets cannot take the one
gateway this programme has integrated. The policy is behaving exactly as its docblock says it must; the two-entry list is the question,
and which currencies this merchant account is verified to settle is a commercial fact. Widening a payment gateway's currency list is a
production money change, so it is owner item 19 with three options and the recommendation first.


### The batch after that: run 723 read to the end, five rows raised, and the last untuned CI job found

Run 723 ([47166228548](https://github.com/fullstackfull/lavkoo/actions/runs/47166228548)) on `1c6d62ce` finished **56
success, 2 failure**, and every job a card was waiting on passed. Five rows raised on its reads, each on the clause its own
card had named as the last one: **I1-02** and **I1-02.1** (the push payload per order-status key and user type, now pinned
for all 33 resolver keys and per user type through real events, on the criterion's own three engines), **M-504** (the six
nouns, the four `no market of its own` declarations proved behaviourally, the schedule register enforced both ways),
**D2-19** (a payment start derives its currency from the storefront, driven through the app's own route with no currency in
the request) and **M2-17's migration clause** (a product that predates the column is Saudi after the migration with no row
rewritten -- and whether an existing row gets a column default is engine behaviour, so the two-engine read was the question
and not a formality). **MET 1,516 -> 1,521, CODED 148 -> 143, MISSING 95.**

Worth recording about the reads themselves: the MySQL 8 half of the two Storefront rows came from the **Marketplace and
ledger** group, whose `paths:` carries `tests/Feature/Storefront` as well as `tests/Feature/Marketplace`. A card that names
only `Storefront tests` as its job sends the next reader looking in the wrong place.

**The seller v3 contract was recording one of two bodies.** Reading `AnswerShapesTest` to settle M2-17's staged-upgrade row
turned up that `sellerApi()` sends `Authorization` and `Accept` and nothing else with the scope switch off, so all 32
committed shapes already are an old seller build's answers -- the opposite of what the card assumed -- while the scoped
platform was driven by nothing. And `SellerReportController::money()` has two bodies: more than one currency in the period
nulls `amounts`, `payments` and `chart.values` and adds `amounts_by_currency`, `chart_by_currency` and
`totals_refused_because`; one currency gives the single figures and drops those three keys. The recording world has several
currencies, so the single-currency mode -- what every one-market shop already gets today -- was recorded nowhere. Both
scoped states now drive all 32 answers against the same files, comparing the DECLARED DIFFERENCE rather than equality, 34
tests -> 98, with three discriminating mutations and one inert one sharpened.

**The one real CI failure: the strict-mode job was the only real-engine job in the workflow with no engine tuning.** It
reported `TIMEOUT after 6600s in strict mode` and exited 124, losing the whole strict-mode read of that head. MariaDB 11.4
writes no binary log, which is why it is the faster engine here, but it still ships
`innodb_flush_log_at_trx_commit=1`. Fixed with the same tuning step, the bound raised 110 -> 140 as a belt, the honest
caveat that MariaDB's share of the gain is the smaller half, and the structural next step named in case it is not enough.
The sibling job's measurement: `Storefront tests, MySQL 8` went from past 110 minutes without finishing to **76m07s** with
7,400 tests and the same figures as its MariaDB half. One run under the old bound, not two.

**And a stale comment in that job was hiding a coverage gap:** it says the list ends with `tests/Feature/Wallet` because
that directory empties the database, and the directory is not in the list at all -- so `tests/Feature/Wallet` has never run
in strict mode. Recorded, not quietly added.

### Two rules this batch adds

- **Do not run two phpunit suites at once in this checkout, and do not believe a failure that came out of one.** Two
  concurrent runs produced one error and one failure between them; serially the same selection is green at 2,460 tests /
  14,054 assertions and the whole group at 7,271 / 30,846. The databases cannot collide (`DB_DATABASE=:memory:`), but
  `resources/lang`, `storage/framework/cache` and `bootstrap/cache` are one shared copy and `translate()` writes language
  files. The assertion count differing between two runs of the identical selection is the tell.
- **A contract recorded from one world records one of its modes.** Before trusting a golden-shape file, ask what the
  recording world made true that a real one may not. Where two states must both hold, compare the DIFFERENCE and declare
  it: equality is red for a documented mode, and a subset check is silent when a key goes.

### The batch after that: two weaker guards found, one of them under a MET row, and three more money documents put right

Three rows raised, taking **MET 1,522 -> 1,524 of 1,759 (87%)**, CODED 143 -> 140, MISSING unchanged at 95.

- **A published evidence figure was wrong and the arithmetic found it** (`13aa801b`). The M2-14 card and this file both
  said `StorefrontStopContinuityTest` went from 65 tests to 103. It went from **79**. What caught it was that both
  Storefront-carrying groups report exactly **+32** tests over run 723, and 24 new cases there plus 8 in the theme-head
  file is 32, where the published figures implied +46 -- fourteen cases that never ran. So the discrepancy had to be
  either a wrong count or a real gap in what CI reads, and reading it was the only way to know which. Measured by
  checking that head's copy of the file out and running it. **The rule it leaves: check a group's growth against the sum
  of its parts, and do not trust either number alone.**
- **M1-05's APP_MODE clause is MET** (`447ea612`), on run 724's `Fulfillment + security tests` on MySQL 8 (7,272 tests /
  30,865 assertions, 12 skipped) and MariaDB 11.4.2 (7,272 / 30,868, 11 skipped). Both skip lists read in full, neither
  names the class. The three-assertion difference between the two figures is the compressed-column case that only
  MariaDB runs, which is also the tell that the two jobs really ran different engines.
- **M2-17's staged-upgrade row is MET** (`2def0e84`), read on three engines: the two above plus the strict-mode MariaDB
  job (9,630 / 804,781, 155 skipped, none of them a `SellerV3` case). The caveat that card wrote for itself was
  discharged rather than forgotten -- it said an undeclared shape difference on a real engine was to be READ and not
  quieted by widening a list, and none appeared.
- **The strict-mode job's fsync tuning worked, and by more than predicted.** Its test step took **93m14s** where run 723
  had not finished in 6,600s, and the tuning is confirmed in the job rather than assumed: selecting both variables back
  printed `0  0`. The comment had guessed MariaDB's gain would be the smaller half because only the InnoDB flush is
  removed and not a binlog fsync as well; the measured gain is at least 1,006s and really more, since the run it is
  measured against never finished. **One run under 110 minutes is not two**, so 140/150 stays until a second comes in.

### Two guards that were weaker than their own cards read

Both were found by asking what a guard would MISS rather than by reading what it asserts, and one of them sat under a
row already marked MET -- which is the failure mode this tracker exists to prevent.

- **The order-creator register's census could not see a new creator** (`c861aa50`, card corrected in `ebeb4d91`).
  `OrderCreatorsAreAccountedForTest` exists to notice a sixth path that writes an order. It found them with three
  regular expressions of its own, and a class put in `app/Services/Checkout` writing `$customer->orders()->create()`
  left all nine of its tests GREEN while turning `StorefrontOrderWritersTest` red, naming the class and the spelling.
  **Two registers of order writers existed in this repository with different rigour, and the weaker one was the one
  whose whole purpose is that.** Both halves now ask the scanner that already existed, `tests/Support/OrderWriterScanner`
  -- `writersIn()` for a file that makes the row, `callersIn()` for one that asks the shared creator, which also follows
  the declared TYPE where `orderRepo->add(` matched one property name. The two censuses still answer DIFFERENT questions
  on purpose: `OrderRepository::add()` makes the row for both panel tills, so a census of what MAKES rows names that
  file and not theirs, while this register asks which SALE recorded its market. The repository is excluded and the tills
  are the entries, and that exclusion is now a test of its own instead of an accident of a pattern list. On this tree
  both censuses agree on the same five files, which is what made the change safe as well as worth making.
- **The card under that guard also carried stale figures**: 6 tests / 13 assertions and "TEETH 3 of 3" were its state
  before round 12 added the sale-rule half. 10 tests / 30 assertions and eight mutations now. The row stays MET, and the
  reason is worth saying rather than glossing: the criterion asserts that the five paths each get a storefront or an
  explicit exemption, and all five do; what the guard adds is that the claim stays true as the code changes, and that is
  where the hole was.

### Rules this batch adds

- **A mutation whose restore is `git checkout --` is only valid once the thing being mutated is committed.** Three
  mutations of uncommitted work silently discarded the FIX along with the mutation, so two of them reported two reds and
  neither measured what it meant to. Re-run against file snapshots they separated cleanly. The tell was a mutation in
  one file reddening a case that file cannot reach.
- **Ask what a guard would MISS, not what it asserts.** Both findings above came from writing the construct the guard
  could not see and watching it stay green. A guard that is green on the defect it exists to catch is worse than no
  guard, because its card is read as coverage.

### The batch after that: two rows raised on run 724, the belt off the matrix bound, and a wide regression that found two faults in my own work

| Row | Was | Is | What the read was |
| --- | --- | --- | --- |
| M2-14 (`axis-m`:802) | CODED | **MET** | `Storefront tests` on both engines, run 724 |
| F-12 (`axis-f`:269) | CODED | **MET** | the same group, the same run |

Both cards ended on the same sentence -- "flips to MET when a CI run reads the N tests on MySQL 8 and MariaDB 11.4.2" --
and run 724 ([47187616928](https://github.com/fullstackfull/lavkoo/actions/runs/47187616928), head `cd94fac8`) is that
read. MySQL 8 (job 144544056805) and MariaDB 11.4.2 (144544057590) each report **7,432 tests / 63,308 assertions, 18
skipped**, both success, and both skip lists were read in full: neither names `StorefrontStopContinuityTest` nor
`StorefrontThemeTokensReachThePageHeadTest`. The group-contains-the-directory proof is doubled -- the same four-directory
selection run locally on SQLite returns 7,432 tests / 63,366 assertions / 18 skipped, the same test count on all three
engines with 58 assertions more on SQLite, which are the engine-conditional ones. **MET 1,524 -> 1,526 of 1,759 (87%).**

**The matrix bound came back down, as its own comment promised.** Round 13 raised `tests-mysql` from 110/120 to 140/150
as a belt beside the fsync tuning, and wrote the condition for taking it off: two runs under 110. Both are now in --
76m07s in run 723 and **86m34s in run 724** -- so it is 6600/120 again, with run 724 recorded as `MEASURED_IN_RUN_724` in
`CiNoJobIsCancelledByItsOwnCeilingTest`. What the two measurements say besides "under 110" is written at the bound,
because one number would be read as a guarantee and these two are not one: they are 14% apart on the same tuned engine
and the group grew 32 tests between them, leaving about 23 minutes of head-room. So the comment now says what to do when
that goes -- **split the group, do not raise it twice** -- since the fsync gain is already taken and a bound raised twice
is not a bound. The strict-mode job keeps 140/150: run 724 is only its first reading.

**The three transaction-row export documents now print each row in its own currency** (D1-06, still CODED). Measured
through the real routes before and after, not inferred: `112.50SAR 0.00SAR 937.50SAR` -> `30.000KD 0.000KD 250.00AED
0.00AED` on the settlement document, `112.50SAR 0.00SAR` -> `30.000KD 0.000KD` on the seller's copy of it, `18.75SAR` ->
`5.000KD` on the expense document, `112.50SAR` -> `30.000KD` on the refund document. 19 cells across three documents
through the `orderMoney()` helper PR 153 already built. The work was the ROW, not the printing: the refund document's
rows carry their own `currency_code`, so it reads the ROW and not its order; the settlement document has two row shapes
(a flat array on the admin path, the records themselves on the vendor path) and both now carry the order's currency,
copied from the relation already loaded.

### Three things this batch got wrong first, which is the part worth keeping

- **A table added to a SHARED harness is an addition to every world that harness builds.** `refund_transactions` went
  into `tests/Support/BuildsApiAddressSchema` because the refund route could not be driven without it. Its own 31 cases
  stayed green and **180 tests across `tests/Feature/Storefront` went red**: `RefundTables`, `BuildsStaffOrderWorld` and
  `DrivesTheAdminRefund` each create that table with a plain `Schema::create`, which throws once something else has made
  it. The tell was that the broken tests were ones the change cannot reach. It now comes from
  `BuildsOrderMoneyRowCurrency::createRefundWorld()` with its columns from `runOrderMoneyRowCurrencyMigration()` -- the
  world already built for this same criterion, used by `OrderMoneyRowCurrencyTest` on the same base class with the same
  trait set, every creation `hasTable`-guarded.
- **An assertion on an order nothing guarantees.** The settlement export's query is `latest('created_at')` with no
  tiebreaker and the two fixture sales are placed inside the same second, so the engine returns them in whichever order
  it likes: the same tree printed KD-then-AED alone and AED-then-KD in the suite. `assertSame` was measuring the
  engine's choice as well as the currency; it is `assertEqualsCanonicalizing` now, and the mutation still reddens
  exactly the one case. The document's row order is `StableReportPaginationTest`'s subject, not this criterion's.
- **A register guard did its job on me.** `OrderStorefrontSnapshotTest::test_this_service_is_the_only_place_in_the_application_that_names_the_rate_column`
  lists every application file that names `orders.currency_rate` with what it does with it, so a second WRITER has to be
  written down rather than merely intended. My two new readers were not in it and the test failed. The docblock's count
  is corrected from eight to fourteen, with a note that these two entries were added **because the test failed and not
  because anyone remembered**, which is the only evidence the guarantee rests on the list and not on goodwill.

Regression after the fixes, on the suites that share the harness: **6,324 tests / 32,620 assertions, 0 failures, 0
errors, 4 skipped**, all four skips read -- decimal scale, two collation checks and the 2038 TIMESTAMP, every one an
engine-capability skip that runs for real in CI.

### Rules this batch adds

- **A shared fixture's blast radius is measured by running the suites that share it, before the commit and not after.**
  A new test passing alone says nothing about what its fixture did to everything else on that fixture.
- **Do not pipe a diagnostic run through `tail`.** The first regression's 180 errors were invisible for two runs because
  the command ended in `| tail -5`, which keeps the summary and throws away the failure list PHPUnit prints before it.
- **A test may assert WHICH figures a document prints without asserting their ORDER**, and should, when the query's own
  ordering is not the property under test. Pinning the order couples the test to a sort it does not care about.
- **A temporary raise needs its removal condition written at the raise.** The matrix bound came down on schedule only
  because the comment that raised it said what would end it, in numbers, and where to record the measurement.


---

### The batch after that: run 725 read to the end, the overlay's release path written, three rows raised, and the 134 that are left counted

**Run 725 (`5f0165b0`) finished: 57 of 58 jobs SUCCESS.** The one failure is `Deployment overlay (artifact, deploys nothing)`, which is
red by design. Read job by job rather than by the run's own conclusion, which says only "failure".

**What the overlay refusal actually is, and what was missing.** Both halves matter and they are not the same half. The refusal is
`build-overlay.php` working exactly as its docblock says -- it refuses rather than guesses whenever a release does something an overlay
cannot do faithfully -- and it must not be softened. What was missing is that NOTHING CONSUMED THE REFUSAL LIST: the tool names a remedy
per line and no ordered procedure applied those remedies with a verification and a rollback each.
`docs/gcc/RELEASE_PATH_BEYOND_THE_OVERLAY.md` is that procedure. It classifies all 25 lines into five categories with their exact file
lists, gives the ordered operator steps, and says per category what `deploy.php rollback` does and does not take back.

Two of its findings were measured rather than assumed, and one of them **disproved what I expected**. `composer.json` sets
`optimize-autoloader: true`, which raised the question of whether the removed `Payment/PaymeraController.php` -- same FQCN as the
survivor, four `dd()` calls, one of them `dd('test')` -- could win the classmap scan if a release installed dependencies before the file
was removed by hand. Restoring it and running `composer dump-autoload -o` prints `does not comply with psr-4 autoloading standard (rule:
App\ => ./app). Skipping.` and the classmap holds ZERO entries for that path: PSR-4 compliance is checked before classmap order is
consulted, so the order of the delete and the install does not matter. The removal is cleanup of a payment file carrying a debug call,
not a load-order hazard. The root `firebase-messaging-sw.js` is byte-identical to the served copy, so it is duplication for a later round
and not a release step.

**Three rows raised, and two of them by fixing what a row had proven false rather than by re-reading it.**

`axis-a:553` (A2-05) and `axis-m:106` both recorded a security defect as PROVEN FALSE and left it, under the older rule that a runtime
defect gets a reproducer and stops. The charter supersedes that for isolated-branch work and names security-sensitive development as
permitted there, so the recommended option was implemented instead of waited for. What leaked: `'phone' => $phone` in clear; `recipient`
left unhidden in the WhatsApp payload; the admin screen that checks the SAME gateway building a real six-digit code and logging the whole
payload with only `secret` hidden. **And a fourth leak no round had named**, found by censusing all 25 log calls in the application that
mention a code, a token, a message, a phone or a channel -- each read WITH THE ARGUMENT THAT ENCLOSES IT: all four Response log calls
write `$response->body()` verbatim, and a gateway is free to echo back what it was handed, so redacting the request half alone leaves the
round trip open. One pure class now does all six sites, reusing `SecretRedactor::maskPhone` rather than a fourth hand-written redaction.

`axis-m:775` was stale in the way three rows have now been stale: "no checkout code calls it" when `OrderManager.php:2305` calls it
inside `generateOrder`'s transaction. Of its four clauses three were already driven; the VERSION clause was not really proven, because
asserting `'document_version' => 1` on a shop that has published once cannot tell a receipt that tracks the text IN FORCE from one that
names whatever was published first. Two cases now publish a revision and a not-yet-effective revision, and their teeth are taken on the
production selection in `StorefrontLegalReadiness::currentTextsOf`, not on the fixture.

### What is actually left: the 134 CODED rows, counted by what blocks them

Mechanically bucketed from each row's own text, then checked by reading the rows each bucket turns on:

| what blocks it | rows | what that means |
|---|---|---|
| work on another lane's branch or draft PR | 53 | closing it here would mean merging or copying another account's work |
| an owner decision | 22 | one word each; the register is `tracker/owner-decisions.md` |
| external evidence | 12 | a staging environment, a physical device, a provider's contract, production data |
| this tree, no owner, no external | 49 | the only bucket this session can close by itself |

**And the 49 are mostly not what the number suggests**, which is the useful finding. Reading them: `d:801` and `e:255` are owner-blocked
in substance although their text names no owner -- both end in a deliberate, test-pinned design choice plus work living on a draft PR;
`f:69` is blocked on an admin screen that does not exist; `m:309`'s honest closure needs a tool re-run against 134 remote refs that CI
cannot reach. Roughly twenty of the 49 are documentation-correspondence rows whose evidence is a document and whose closure needs a
dated re-run or a named reader, not code. The rows this session could close were the three above, and they were found by the same signal
every time: **a row whose text makes a claim about the tree, which is no longer true of the tree.**

### One defect found in the decision register itself

Two different round-13 findings were both written as item 18 -- the seller notifications nobody receives and the password reset that
writes a seller's telephone number to the log -- and 19 was already the MyFatoorah item. "Approve item 18" named two things, one of them
a security decision. The log finding is now item 20, with a note at its heading saying what happened, because an owner who has already
quoted the old number needs to be told rather than find it silently changed. Item 19 KEEPS its number although it is written below 20: it
was already quoted in three places, and renumbering a quoted item breaks every reference to buy nothing -- a number here is an identifier,
not a position, which is why the new guard deliberately does not check file order.

### Rules this batch adds

- **A grep is not a census until each hit has been read with the argument that encloses it.** The fourth log leak was in a call whose
  first line mentions nothing of interest; it was found by printing every candidate call WITH its arguments and reading all 25.
- **A case that cannot fail on the mutation it exists to catch is not evidence.** One was written here, its own mutation left it green
  because an item's options are spelled exactly like an item, and it was removed rather than left looking like cover.
- **`Http::fake()` appends stubs and the FIRST match wins.** A per-case fake is silently shadowed by a catch-all registered in `setUp`,
  which is how a new case first passed while reading the wrong answer. One closure stub reading a property fixes it for a whole class.
- **Fixing a row that is PROVEN FALSE is worth more than re-reading a row that is merely unproven**, and the charter allows it on a
  branch. Two of the three rows raised this batch had been sitting with a working reproducer and an unimplemented recommendation.

## Round 12 (2026-12-01/02) — four criteria driven, two real defects fixed, and the customer app gets the contract the seller app had

**Branches.** `gcc/r12-integration` (backend), `gcc/r12-customer-app` (customer Flutter), `gcc/r12-seller-app`
(seller Flutter), each cut from the round-10 head the owner verified (`143b8072`, `4c6c3412`, `bfbe0633`).

**Figures: 1,493 → 1,496 MET, 166 → 165 CODED, 99 → 97 MISSING, in code 1,659 → 1,661.** Everything this round built was recorded CODED
with its evidence FIRST, because the flip rule of round 11 section 7 asks for proof somebody else can re-run. Three
rows were then flipped, and only after the comprehensive run was read job by job — the three whose ONLY stated gap was
that CI citation: D2-05's payment-start refusal, D2-06's web payment page, G-05's real admin layout with the poller's
two rules. Each flip names the jobs that carry its suite, by id. **Nothing was raised on a local run**, and the rows
that this round also touched stayed where they were on purpose: D:377 waits on an interpretation of the owner's I2-09
rather than on a test, D:500's web method list is genuinely uncovered, and A:670's app half is built while the row also
names the website.

**Two rows left MISSING, which is the other half of the owner's instruction for this round** — re-check what waits on "the other app" and
finish it where that app is one of our own three repositories. `axis-a`:670 (the order history filter) and `axis-b`:269 (the seller app
naming its country when it asks for attributes) were both exactly that, and both are now built with a named test on a named head and a
named green job on each side. Both are recorded **CODED, not MET**: the owner's standing direction is that these rows are not converted
to MET in this pass, so each card cites what MET would need and leaves the promotion as a one-word decision. Bucket D of
[`MISSING_CLASSIFICATION.md`](MISSING_CLASSIFICATION.md) loses both — it held them as "another repository's half", and that repository
was ours.

### What was built, each with its teeth

| what | where | teeth |
|---|---|---|
| **The capability register now refuses a payment START**, not only a readiness report (D2-05). It held the one fact the foundation rule insists on and exactly one caller asked it, so it could report a market as not ready while that market's checkout handed payments to the gateway it refuses. `ConfirmedGatewayPolicy` is the third guard of `Payment::generate_link`; dormant on two counts (register mode off, no market served) | `app/Services/Payments/ConfirmedGatewayPolicy.php`, `app/Exceptions/GatewayNotConfirmedForMarketException.php`, `tests/Feature/Payments/APaymentStartNeedsAConfirmedGatewayTest.php` (13/47) | removing the call turns 8 of 13 red; dropping the no-market exemption turns the 2 Saudi-baseline cases red; not canonicalising the alias errors 1; dropping the currency dimension turns 1 red |
| **The website's payment page is driven with a rule in the table** (D2-06). Three surfaces of the routing rule were driven and the one a customer chooses a method ON was not | `tests/Feature/Payments/ARoutingRuleTakesAGatewayOffTheWebPaymentPageTest.php` (9/25) | stopping the page applying the rules turns 4 of 9 red; stopping it reading the destination from the session address turns the country case red |
| **The real admin layout is COMPILED for a restricted employee, and the dashboard poller's two rules run in one request** (G-05). `StaffLayoutTest` renders a stand-in, so the real 1,398-line sidebar had never been compiled; and #73's role sections and #82's country scope had never been asked for together | `tests/Feature/StaffScope/StaffRealViewsTest.php` (13/24), `tests/Support/staff-real-layout-views/` | disabling `narrowTo` turns 3 of 13 red; removing `module_permission_check` from the poller turns 2 red; deleting the branding rows turns the real `_firebase-script` partial into a 500 |
| **The customer app gets the answer-shape contract the seller app has had since K-V1.3.** Twelve answers recorded from the real engine; the asymmetry was the defect | `docs/gcc/customer-v1-shapes/` (12 + manifest + README), `tests/Feature/CustomerApi/` (14/118), `lavkooapp` `test/customer_v1_answer_shapes_test.dart` (16), `tool/sync_customer_v1_shapes.sh` | renaming one key turns the suite red on both engines and names the path; a hand edit turns the manifest case red |
| **A customer can narrow their own order history to one market** (A2-08's remaining half). The website could; the app had the market LABEL and no filter | `lavkooapp` `lib/features/order/**`, `test/order_history_market_filter_test.dart` (6+3 dark, 8+1 lit) | not sending the picked market turns 4 of 9 red; recomputing the chooser from the page in hand turns the narrowed-away-from case red; offering a filter for one market turns 1 red |

### Two real defects, found by the engine and by the calendar

1. **A deadlock on a market-isolation path.** `insert into inventory_pools` under four concurrent processes:
   `INSERT IGNORE` of a row that is NOT there locks the gap of the unique key, so processes inserting neighbouring
   keys into one gap form a lock cycle and InnoDB answers 1213 instead of ignoring the loser — which the method's own
   docblock had ruled out in words. The same class as round 11's invoice deadlock and fixed the same way
   (`attempts: 5` over idempotent work, in `PoolAllocationService::ensureRow` and `PoolSettings::save`). **Measured
   both ways, twelve runs each on MariaDB 10.11.14: before 7 green / 5 red, after 12 green / 0 red.**
2. **Two tests that depended on today's date.** `SellerMarketRowBoundTest`'s reconciliation cases read every figure as
   zero on 2026-12-02: the shared seller world dates its orders `2026-11-01` and the reconciliation window defaults to
   `now()->subDays(30)`, so the window began on exactly that date when the suite was written and slid past it when
   this run crossed midnight. Confirmed pre-existing on an untouched worktree of `143b8072`. The clock is frozen
   inside the window for those two cases and put back in `tearDown`; the shared world and its four recorded JSON
   fixtures are untouched, which 25 suites depend on.

### One finding for the owner, reproducer written and NOT fixed

`resources/views/layouts/admin/partials/_firebase-script.blade.php` line 12 reads `$web_config['fav_icon']['path']`
with no guard while its six siblings on the same element are `?? ''`, so a missing `company_fav_icon` row is a 500 on
the layout of **every** admin page. Unreachable on an installation because the installer writes the row — which is
why only a COMPILED partial could find it, and nothing compiled it until this round. A Blade file is production
runtime code, so the charter stops here: three options with `?? ''` recommended, in
[`tracker/owner-decisions.md`](tracker/owner-decisions.md) item 15.

### The owner's E-01 question

[`OPEN-E01-DECISION-BRIEF.md`](OPEN-E01-DECISION-BRIEF.md) is the comparison that was asked for: per option, what
changes in code, whether the six MISSING criteria become achievable, whether the backfill on real data is needed,
whether an app release is needed, the cost of being wrong, and whether it is reversible — then the four named risks of
option 2, a seven-step transition plan as a chain of gates, and a way-back table per step. **It recommends nothing.**
Two things in it were not written down anywhere before: the shape of the decision is 33 readers against 5 writers of
`users.wallet_balance`, and option 2 needs a guard it does not have (no market may be listed for writes until its
accounts are filled and the reconciler reports zero for it).

### The second batch of round 12 (2026-12-02): four defects, five criteria, two apps

**Figures: 1,496 → 1,499 MET, 165 → 162 CODED, 97 MISSING, in code 1,661 (94%).** Every move is cited
on its own card with a named test, a named head and a named green job.

| what | where | how it was found |
|---|---|---|
| **The product copy carried the source country's SELLING COMPANY** into another market's row, so a Kuwaiti copy claimed to be sold by the Saudi company -- invoiced and attributed to it (`InvoiceNumberAllocator` numbers per entity, `LedgerAttribution` attributes by it), and two copies from two source countries would refuse each other's cart INSIDE one market | `app/Services/Catalog/ProductCopyToCountry.php`, `ProductCopyToCountryTest` 31 → 35 | asking whether D1-02's "nothing writes products.storefront_country" was still true. It was not: this copier does, which is what made the refusal observable on the real schema at last |
| **Two edits of one order gave a line's units back TWICE**: 15 units on a shelf that 13 had left, 17 with four processes. The lock serialised the edits and told the second one nothing -- its claim came from a stale copy and its budget from `return_shipments`, which knows nothing about a line the first edit deleted | `app/Traits/OrderEditManager.php`, `RestockBudgetConcurrencyTest` 4 → 8 cases, new `returns.edit_order_lines` operation | writing the race axis-M:663 named as its own next step |
| **A payment started after the order exists was never judged on the order's ROUTE.** `PaymentMethodsOnTheRoute::refusalForOrder()` was written for exactly that and had NO caller in `app/` or `Modules/`, so a cross-border order's due payment could use the very gateway its first payment was refused | `app/Traits/OrderEditManager.php`, new `ACrossBorderPaymentUsesItsSourcesAccountAndItsRoutesMethodsTest` | writing the one test D:785 asked for: one payment through the account, the currency and the method together |
| **A market's currency was served without its SCALE**, so the seller app could not print a price in a market it has no constant for | `SellerMarketListing`, and in `lavkooappseller` `OfferedMarket` / `StoredServerMarkets` / `MarketMoney` / `MarketNames` | asking what A1-429's seller half would actually need |

**Criteria moved:** D:232 (a refund names the original payment's merchant account — its one obstacle,
`orders.transaction_ref` at 30 characters, was removed by the owner's own widening migration and the
32-character case is pinned), M2-V5 and D1-V1 (both waited only on a CI read, which is done), and the
two MISSING rows whose "other app" is ours (`axis-a`:670, `axis-b`:269) are CODED on app CI.

**Three rows were read and deliberately NOT moved**, because a stale CI sentence is not a licence to
move a row whose other clauses are open: M2-V4 (a queued SMS or WhatsApp send is still not driven end
to end, and the Zender logging is the owner's), M2-V7 (the SCHEDULE still has no enforced market list),
M2-V2 (the four classes declared "no market of its own" are declared, not proved).

**A1-429 advanced without moving:** a market this build never heard of can now be NAMED (by its code)
and PRICED (from the server's `currency_decimals`), which are both prerequisites of switching into one.
What remains is the enum itself and a caller for the markets endpoint.

### CI, and which run covers what

| run | head | result |
|---|---|---|
| [46781990237](https://github.com/fullstackfull/lavkoo/actions/runs/46781990237) | `71d4cd35` | **54 success / 2 skipped / 0 failures.** The run the three flips cite. It accounted for the four failures of 46768518497 on `0f687117`: the assessment guard (closed by `908b697a`), the two calendar-dated reconciliation cases and the pool deadlock (both closed by `5eab46f7`) |
| [46793670365](https://github.com/fullstackfull/lavkoo/actions/runs/46793670365) | **`bb70372d`, the current head** | **54 success / 2 skipped / 0 failures.** Dispatched because `71d4cd35` predated `25827a8f` and CI success on an earlier SHA proves nothing about new code. The `concurrency` jobs went 756 → **759 tests** on both engines (MySQL 143162357569, MariaDB 143162357600): exactly the three cases that commit added, so the suite demonstrably ran |
| 46786801534 (`lavkooapp` `127aff96`) | | **6 of 6** |
| 46786805171 (`lavkooappseller` `c29035c3`) | | **4 of 4**, `build-android` among them — it had been SKIPPED on the two previous reds, so the format-gate repair is confirmed in CI and not only in a local simulation of it |

The two skips are the ones every green run of this programme has: the deployment overlay, which deploys nothing, and
the Saudi baseline-expectations check.

### What is next, in order

1. **Four bare `insertOrIgnore` sites are still unmeasured** — staff country scopes, referral grants,
   one-account-per-registration, sales-channel sync states — and three of the four have small composite keys whose
   concurrent values are adjacent, which is the half of the pool's shape that is cheap to check by reading the
   migration. The two on a MONEY path were measured in `25827a8f` and are clear at six processes (14 local runs green,
   and green in CI on both engines). Whoever measures the rest owns them.
2. The seller app's own half of the customer contract's third group — reading each bound model's source for the keys
   it takes out of a JSON map — exists in `lavkooappseller` and not yet in `lavkooapp`.
3. The seller app's `MarketScope` value object: sized and deliberately not attempted (19 lib + 29 test files), because
   a refactor that wide wants a lane of its own rather than the tail of a batch.
4. `main` is untouched. G0 is open. No market is activated and no production action was taken.

### The third batch of round 12 (2026-12-02): the question reaches the app, and the four unmeasured inserts are measured

**Figures: 1,499 MET, 164 CODED, 95 MISSING, in code 1,663 of 1,758 (95%), proven 85%.** The two moves of
this batch are `axis-a`:429 (MISSING → CODED, A1-429) and `axis-a`:730 (MISSING → CODED, A2-13's fourth
criterion). Nothing was raised to MET, and three rows that look finished were deliberately left where they are.

**The three items batch 2 left as "what is next" are all done.**

| item batch 2 listed | what this batch did |
|---|---|
| Four bare `insertOrIgnore` sites unmeasured | All four are now accounted for. TWO were RACED in real processes: the referral grant (`ReferralRewardConcurrencyTest`, 6 of 6 processes, one grant) and the registration claim (`ADifferentGuestEachIsNotADeadlockTest`, 6 of 6, no deadlock on adjacent keys). TWO were reasoned with the reason recorded rather than raced: the operator console command (one process by construction) and the `withoutOverlapping` schedule. The pool's gap-lock shape is present in the registration claim's key and does NOT deadlock, because every writer inserts one row and commits |
| The seller app's `MarketScope` refactor, "deliberately not attempted" | Done. It is a value object now: 7 static constants, `ofOfferedMarket()`, equality by country code, `isCompiledIntoThisBuild`. 19 lib + 29 test files, whole suite **2,156 passed / 2 skipped**, CI 4 of 4 on `6d8a4e1e` |
| `lavkooapp` has no answer-shape contract | Still true, and still the honest next item. The seller app has it; the customer app's own half was recorded as a contract this round but its models are not yet read for the keys they take |

**A1-429 is CODED, in both apps, and the reason it is not MET is named.** A market the build was never
compiled for can now be listed by the server, OFFERED in the picker, CHOSEN, STORED, RESTORED, NAMED (by its
code when no translation exists) and PRICED (`currency_decimals` from the server, not from a table of three
currency codes in the client). Three new seller-app suites cover it (27 cases) and the customer app's own
resolver was fixed in round 10. What keeps it CODED: **the backend serves exactly the six**, so a seventh
market is proved by construction and by fakes, never by a real seventh row.

**A2-13's fourth criterion is CODED: the marketing question now exists end to end.** Three increments, each
asking what the next one would need:

1. The API could not CARRY a choice at all. `MarketingConsentChoice` was wired into the website's two forms
   and into no API route, so an app could post `marketing_consent_email=1` and the server would read it as it
   reads any unknown field — not at all. The customer API's four registration paths, the social registration
   and the account page now file through the same service, with a CENSUS (`EveryApiPathThatMakesACustomerIsClassifiedTest`)
   over all ten controllers that create a customer row, because a rule asked in four of five places is a rule
   nobody can rely on and this programme has paid for that shape twice.
2. The app had no way to KNOW there was a question. `GET api/v1/config` now carries `marketing_consent` once
   the forms ask: whether to ask, the purpose, the channels in display order, and **the field name for each**,
   from the same service that reads the answer back — so a build cannot post a field no endpoint reads. ABSENT
   rather than `false` while the switch is off, which is why the recorded shape of that answer does not move.
3. The app had no way to show what is HELD. `GET api/v1/customer/info` now carries the held state per channel,
   so the account page can show a grant rather than an empty box a customer would re-tick.

Then the screen itself, in `lavkooapp` `6011a38`: boxes drawn from the server's channels in the server's order,
never pre-ticked, keyed by the server's field names, with registration and the account page treated
differently on purpose — an untouched box at registration is not a decision, while unticking on the account
page is a withdrawal the customer has just made. 18 cases; whole suite 1,236 passed / 130 skipped.

**What keeps A2-13 off MET, and it is not the UI:** no sender reads the record yet (the device still subscribes
the ONE GLOBAL PUSH TOPIC, so a refused push consent is recorded and not honoured), the platform has no
newsletter sender to skip anyone, WhatsApp has no footer for an unsubscribe link, and the purpose text has had
neither legal nor native-Arabic review. All four are on the card.

**A rule this batch adds:** after touching a file under `app/`, the REGISTER guards in `tests/Feature/Storefront`
have to run before the commit. The copy fix of batch 2 added the market column to a file that also writes a
price, which is exactly what `StorefrontCatalogTest`'s price-and-market register is for — six CI jobs went red
for one cause, and the register was right to ask.

### The fourth batch of round 12 (2026-12-02): three guards that were each proved alone

**Figures after the read: 1,501 MET, 162 CODED, 95 MISSING, in code 1,663 of 1,758 (95%), proven 85%.** The two
criteria written up in this batch were raised once run 46874463062 had been read WHOLE -- its conclusion was
failure, on two jobs that touch neither of them and are both fixed in batch 5, and the jobs carrying each
criterion's suites were green in it and are cited by id. Two further rows are kept where they were with their
remaining clause REPLACED by a smaller measured one.

One theme ran through the whole batch: a guard proved alone is not a guard proved.

| what was already proved | what nobody had measured | what this batch did |
|---|---|---|
| The admin panel's menu permissions (`AdminRouteGatesTest`, a stub action, no scope) and the staff country scopes (25 files, employees who all hold the permission of the screen they ask for) | the AND of the two, which is what an employee actually gets | `TheGatesAndTheCountryScopeHoldTogetherTest`: a CENSUS over **516 scoped routes** (514 gated; the 2 that are not are the dashboard, which is the gate's own redirect target, and the widget poller, declared with reasons), the ORDER read off the real route table, and one session in which an employee is narrowed where they may work and REFUSED where they may not. **CODED → MET** |
| The customer app's `storefront_payment_methods` narrowed by currency and by the merchant's confirmed account (round 11) | the same question on the WEBSITE's payment page, which the criterion names in the same sentence and which still read the global list | `MethodsThisMarketCanCollectWith`, one service both lists ask, and 12 cases on the real `/checkout-payment`. **CODED → MET** |
| Every queued class declares where its market comes from, enforced both ways (round 9) | the CLOCK: 38 scheduled commands, classified by nobody | `EveryScheduledCommandDeclaresItsMarketTest`, enforced both ways, each `the record it sweeps` entry naming the file and token that is its evidence, and **five commands recorded as `not read yet` and counted** |

**What each refusal tells the caller, which is the part a composition test is for.** Without the permission, a
product in the employee's own market, one in another market and one that is not a product all answer the same
redirect: the gate says nothing about the id. With the permission, the foreign and the unknown both answer 404:
the scope says nothing either. And a refused request never reads the scope table at all — proved with a
`DB::listen` spy and the allowed request beside it as the control, so the spy cannot pass by never seeing
anything.

**Two rows kept at CODED on purpose, with better clauses than they had.** M2-V7 and M-504 were both held by "the
schedule has no enforced market list". The list exists now, and what was recorded as holding them was what the
list MADE VISIBLE: "no scheduled command asks whether its market is paused".

**Round 13 measured that clause and it was false, and the test asserting it was green.**
`test_no_scheduled_command_asks_whether_its_market_is_paused` read each command's OWN FILE, and a command class
names no market service — `SendAbandonedCartReminders` mentions none of the four names once. The consultation is
one call further in. M2-V7 even contradicted itself eleven sentences earlier, recording that
`cart:remind-abandoned` already skips a market that may not sell, with the suite that proves it. Measured over
everything a command CALLS — imports AND bare names resolved against the file's own namespace, which is the half
that was missing, because `StorefrontMarketingStop` reaches the gate through `StorefrontSellingGate` and the two
share a namespace — **five of the thirty-eight consult the pause, through two gates**: `cart:remind-abandoned`
through the marketing stop (I1-07.2), and `channels:amazon-reports`, `channels:decisions`, `odoo:drain` and
`odoo:reconcile` through `ChannelHttp` → `ChannelAccountMarketStop` (H2-12/I2-09). Both gates reach the same
decision, `StorefrontSellingGate::maySell` → `StorefrontLifecycle::isOpenForSale`. The register is enforced in
both directions and each entry says whether its suite drives the COMMAND or the GATE. What the scan does NOT
claim is that the other thirty-three cannot reach the pause: a connector is chosen per channel at runtime, so
`channels:sync` and `channels:publish` reach the same stop through a client no static closure can see. Teeth:
three mutations, each turning 3 of the 15 red, one of them the original import-only closure. **M2-V7 is now held
only by the five commands recorded `not read yet`; M-504 only by the four queued classes declared `no market of
its own` rather than proved to need none.**

**A thing recorded rather than changed, because a reader could mistake it for a defect:** the gateway capability
register's `enforce` mode is DEFAULT DENY for every market, the platform's own included. A register holding one
market's cell and nothing for Saudi offers the Saudi payment page nothing at all. That is `config/gcc.php`'s
stated intent — an empty table is a platform that can take a payment nowhere — and it is why the mode ships off.
Our change moves that refusal from the submit to the list, which is strictly better and still dormant.

**The rule this batch adds:** when two guards are each proved alone, the composition is the thing to measure, and
the first question to ask of it is not "do both run" but **which one answers first** — because that decides what
a refused caller learns. `ScopeProductsToStaffCountries`'s docblock had claimed the order for months and no test
held it.

### The fifth batch of round 12 (2026-12-02): CI found two real things, and one of my own claims was wrong

**Figures unchanged at 1,499 MET / 164 CODED / 95 MISSING, in code 1,663 of 1,758 (95%).** Nothing was raised:
this batch is two defects, one correction and one clause closed, which is what a batch that reads its own CI
looks like.

**The comprehensive run on batch 4's head failed two jobs, and both were real.**

| what failed | what it was | what was done |
|---|---|---|
| `ReverseIsolationTest::test_a_platform_token_changes_nothing_...` | the two compared answers differed by ONE SECOND and nothing else: with `APP_DEBUG` on, the compared text is the exception's own message, and a database error carries the SQL with `now()` rendered into it. The walk asks routes whose tables its world does not build ON PURPOSE, so that was waiting for any run whose pair straddled a second | a date and time is replaced by `<at>` before the comparison, and a case pins the fix on the two strings that actually failed. The second clock-dependent test this programme has found |
| `InvoiceNumberConcurrencyTest::test_two_companies_are_numbered_...` | SQLSTATE 40001 on the FIRST number of series `KW01`: the allocator's five retries were five COLLISIONS rather than five chances, because Laravel's own retry is immediate and two colliding allocations collide again at once | a bounded retry with a short random pause that grows, which breaks the lockstep. Measured, not assumed |

**The measurement, on the new eight-worker case** (four companies issuing their first invoice at once, which is
the shape CI failed on, amplified): no retry at all → **3 of 3 runs failed**; eight immediate tries → **1 of 6
failed**; eight tries with the pause → **0 of 10 failed**. Both halves are load-bearing.

**A third defect, found by the same run and PINNED rather than fixed**: both wallet races failed too, and the
loser of each did not refuse — it died with `Undefined array key 0`. `generateOrder` reads the cart list before
its transaction and then, inside, asks for the cart group's commission, which RE-QUERIES the cart; the winner has
deleted those rows by then. The first read is stale, the second is empty, and nothing between them says somebody
else has already checked this cart out. `ACheckoutWhoseCartAnotherProcessTookTest` is the deterministic
reproducer. Not fixed here because the honest behaviour is a REFUSAL and a refusal has to be one every checkout
path understands: the wallet paths throw `WalletPaymentRefused` and the cash, offline and digital paths have
nothing of the kind, so it is a decision about checkout semantics on a money path.

**And a claim written in batch 3 was wrong, so it is corrected on the card rather than quietly dropped.** A2-13's
evidence said "the device still subscribes the ONE GLOBAL PUSH TOPIC, so a customer who refuses the push channel
is recorded as refusing it and the topic still reaches them". That is not what the app does: `lavkooapp` has had
`StorefrontTopicSubscriber` for rounds, which puts the device on the topics it belongs on and TAKES IT OFF the
ones it does not, reading the consent store for the push channel — and the one global topic is what it subscribes
to while storefronts are OFF, which is the dormant state. The claim came from reading the backend's work and not
the app's.

**Looking properly found a defect of this round's own making.** `lavkooapp` ALREADY had a marketing-consent
feature: the channel and purpose vocabulary, an append-only device store with `pendingForServer()` waiting for a
route to exist, a per-channel settings sheet, and the push answer acted on at once. The boxes this round added
were wired to the new endpoint and to NOTHING ELSE, so a customer who ticked `push` on the account page was
recorded on the server and stayed off that market's topic. `MarketingConsentAnswer.recordAll` is now the one
writer both screens use. The sheet's docblock had said exactly what was missing — "that is one named endpoint
missing, not a second scheme" — and this round built the endpoint and then the second scheme anyway.

**J-15's app clause is closed too**: the order now carries which legal texts the checkout showed, named by the
PAGE it rendered, because the type is the server's vocabulary and the map between them is the server's. And one
of that row's three remaining items was ALREADY STALE when it was written: the recorder is called from
`generateOrder`, which every order of every path passes through, so "the website checkout has no call" had not
been true for a while.

**The rule this batch adds, and it is the expensive one:** before building anything in an app, read what that app
already has. Two of this batch's five items exist because that was not done — one scheme built twice, and one
claim about an app written from the backend's side of it.

### The sixth batch of round 12 (2026-12-02): two services that nothing called, and the defect batch 5 pinned

**Figures unchanged at 1,501 MET / 162 CODED / 95 MISSING, in code 1,663 (95%).** Two rows advanced without
moving, and the defect batch 5 recorded as the owner's is fixed — option A here, option B in the batch below.

| what | what was wrong | what it is now |
|---|---|---|
| **The cross-border route rate** (H1-07) | the service was built with its table, its three decimals and its decimal arithmetic and had **no caller anywhere in `app/`** — the third time this programme has found that shape | called from `DestinationShippingCost::quoteFor()`, so the website and the REST API are told the same figure by construction. 12 cases, teeth 4 of 12, both engines. The row's one remaining item is an operator's screen |
| **A cart another process already ordered** (owner item 16) | the loser of a checkout race DIED with `Undefined array key 0`, because the cart list is read before the transaction and re-queried inside it | the group is skipped and the checkout places nothing — the `empty` outcome every caller already understands, and the only one that cannot double-charge. Teeth on the real races: 0 failures in 6 runs with the guard, 2 without |

**The route is asked before the zone, because a route is more specific than a destination.** Riyadh to Kuwait City
and Kuwait City to Riyadh are two prices, from two warehouses, in two currencies, and a zone that rates "Kuwait"
cannot tell them apart. It hangs off its own switch rather than `zone_wise_shipping`: a priced route tied to a
setting about zones would be undiscoverable. The source is the basket's selling market with NO fallback, unlike
the customs quote, which falls back deliberately — a duty of nothing is right for a domestic basket and a PRICE has
no such safe default.

**Two things the checkout guard cost before it worked, both now written into the code.** It must read with the
query BUILDER and not the `Cart` model, because the model carries the storefront scope and so answers "rows of
this market" rather than "rows at all" — whether another process deleted them is not a question about markets. And
the id to ask about is the group's own `cart_group_id`, not the key of the list it sits in, which is the vendor's:
asking the key dropped every group and turned **33 checkout tests red**, each answering 403 on a cart that was
perfectly there.

**A test's limit stated instead of implied — and CORRECTED the next day.** The deterministic reproducer passes with
the guard and without it, and this is where the reason was written down wrongly: "the window it opens is an earlier
transaction than the placement one". It is not. Measured while option B was built: `generateOrder` opens exactly ONE
transaction, after its own cart read. What makes that file's loop never run is that nobody is signed in, so
`Helpers::getCustomerInformation()` finds no customer and the cart list is empty whichever read ran first. The
corrected account is in both docblocks, and the deterministic teeth are in the signed-in world of the next batch.

**The rule this batch adds:** when a card says a service was "deferred to wiring", check whether it has a caller at
all before believing the word "deferred". Two of the three such services found this round had none.

---

### The seventh batch of round 12 (2026-12-02): the owner's direction, item by item

**Figures unchanged at 1,501 MET / 162 CODED / 95 MISSING.** This batch is the owner's seven-item direction, and
three of its items closed a money defect that had been waiting for exactly this word.

| item | what it asked | what it is now |
|---|---|---|
| **15** | the `fav_icon` read gets `?? ''` and a test proving no 500 without the setting | done; and the teeth check LIED the first time, because `web_config` is built once per request by the provider and Blade caches its compiled template — a Blade guard cannot be teeth-checked without `view:clear` and a re-boot |
| **16, option B** | tell the customer the cart changed; never claim an order that cannot be proven theirs; never debit a wallet twice | `OrderRefused::CART_CHANGED`, read by all seven paths; the debit guarded on `$orderPlacedIds !== []`; the "your cart has not been changed" reassurance left off this one refusal so it does not contradict itself |
| **K-15.6** | do not raise the analyzer baseline from 39 to 40 — read the plugin and prove whether the warning is real | read: every use of `encryptedSharedPreferences` in the plugin's Java is guarded by `&& !config.shouldMigrateOnAlgorithmChange()`, and that setting defaults to true, so the option was inert. It is gone from the call site and the baseline is back at **39** — not raised |
| **F-07.1** | reword the requirement to the behaviour actually proven, separating the API answer from the web pages' noindex controls | one CODED criterion that was true of the web and FALSE of the API became **two MET criteria**, one per mechanism, each with its exceptions written into the wording |
| **H1-07** | prepare the route-rate admin screen in the development environment, behind a closed switch, with permissions, auditing, currency, decimal precision and input validation | built, and the criterion's last deferred item with it: `admin/shipping/route-rates`, 404 while its own switch is closed. **CODED → MET** |

**H1-07's last blocker was not a test's, and the card said so in those words:** "there is no operator's screen for the
rates. The figures are commercial and the owner enters them, and without a screen there is nowhere to enter them but
SQL, which this programme does not do on production." The screen exists now, so the criterion's three deferred items
— the caller (round 12, batch 6), the real engine (same), the operator's screen (here) — are each done. Figures:
**1,503 → 1,504 MET, 161 → 160 CODED**; axis H 145 → 146 MET, 7 → 6 CODED.

**Two switches, not one, and that is what "prepare but do not activate" needs.**
`gcc.shipping.cross_border_rates.screen` decides whether anybody can TYPE a rate;
`gcc.shipping.cross_border_rates.enabled` decides whether one is CHARGED. Both ship off. The combination the owner
approved is the first on and the second off — rates prepared and reviewed while every basket is charged exactly what
it is charged today — and the page says in words which of the two it is looking at, because an operator typing
figures is owed the difference between "saved" and "being charged". The switch is declared BEFORE the permission in
the route group: "does this screen exist on this installation" is a different question from "may you use it", and
answering the second first would tell an employee who may not use it that it is there.

**The currency is the DESTINATION market's, and working that out corrected a wrong first implementation.** The first
version derived it from the SOURCE, which reads naturally — the goods leave there — and is wrong: the reader matches
a row against `StorefrontCurrency::currencyCodeInForce()`, the money of the storefront SERVING the basket, which is
the customer's. A customer buying Saudi goods for delivery in Kuwait is shopping the Kuwaiti storefront and paying
dinars. So the SOURCE decides the price and the DESTINATION's money is what it is quoted in. Every Saudi-sourced test
went red on the first version and that is how it was found, rather than by reading the reader more carefully — worth
recording, because the two readings are equally plausible in prose and only one of them matches the code.

**And it exposed a limit of the reader that is now said out loud:** a route INTO the default market can never be
priced, because that storefront trades in the platform's own money and `currencyCodeInForce()` answers null for it,
so no row could match a basket sold there. The screen refuses it in words instead of storing a figure for somebody to
find later and read as a charge.

**The real Blade is compiled inside the real admin layout**, by a case in `StaffRealViewsTest` rather than by the
screen's own suite, which drives the real routes through a stand-in view as the pair screen's suite does. That is
deliberate: leaving a screen's own template uncompiled is exactly the hole item 15 came out of, where
`_firebase-script` had been included by every admin page for as long as the panel existed and no test had ever
compiled it.

**Teeth, one guard at a time:** without the screen switch 1 of 32 red, without the module gate 1, without the
source-market rule 3, without the decimals and band rules 2. Green on SQLite and on MariaDB 10.11.14 under
`DB_STRICT_TESTS=1`.

**Beside the owner's items, one rule that was proved twice in PHP and never once in a database.** `cart:remind-abandoned`
writes a row to `abandoned_cart_reminders` keyed by `(cart_group_id, stage)` before the mail leaves, and **no migration
or SQL file in this repository created that table**: the test built it itself, `CartManager` asks
`Schema::hasTable()` before it marks a reminded cart recovered, and the card said in writing that "the live key stays
unverified". That is the half PHP cannot hold — the guard in `AbandonedCartService::findAbandoned()` is a READ, and two
workers of one schedule both pass a read before either writes, so the unique key is what stops a second reminder to the
same customer about the same cart. `2027_02_08_100000_create_abandoned_cart_reminders_table.php` is that key, additive
and guarded, and the test class now builds its table FROM the migration — which its own docblock had asked for in its
last sentence. Teeth: without the key 2 of 8 red; without the `hasTable` guard 1 errors, which on an installation whose
dump already made the table is a migration run that stops.

**Owner item 7: three heads read per job, and every test attributed to the run that really carried it.** Run
[714](https://github.com/fullstackfull/lavkoo/actions/runs/46903862881) on `6fda25de` and
[715](https://github.com/fullstackfull/lavkoo/actions/runs/46934540925) on `e5006570` are each **54 success, 2
skipped, zero failures**, the two skips being the deployment overlay and the Saudi baseline expectations check, both
by design. Run 716 on `314dabba` was queued when this was written.

**Which run is evidence for what, because that was the instruction.** 714 covers everything up to `6fda25de`. 715 is
the first completed run to carry `ThePreviewMarkIsWhereTheWebGroupPutsItTest`, so 714's green says nothing about it.
716 will carry the fav_icon guard, K-15.6, item 16 option B, F-07.1's rewording and the H1-07 screen. The five
commits after `314dabba` have been in **no completed run** and every card citing them says so; each is green locally
on SQLite and on MariaDB 10.11.14 under `DB_STRICT_TESTS=1`, which is a different claim and is written as one.

**No Saudi literal reaches a Kuwaiti order, asserted on a placed order rather than scanned for (CODED → MET).** The Saudi-literals
guard reads `app/`, `config/` and `Modules/` and holds the closed list of 58 literals in 28 files with a category for each. Its card said
what was missing: "the second half of the criterion, that no Saudi literal reaches a non-Saudi order, is a behaviour no scan can show and
no test asserts it". So the new evidence is an ORDER. A Kuwaiti customer, at a Kuwaiti address, with a Kuwaiti dialling code, buys a
product of the Kuwaiti shop through the real route, and every column of the order and of its lines — 53 of them, not a chosen few — is
read back and searched for `SAR`, `966`, `SA`/`sa` and the country's name. Nothing is found. `SA` is matched as a WHOLE WORD, because
`SA` inside `Salmiya` is a street and not a market. 1,507 → **1,508 MET, 157 → 156 CODED**; axis M 223 → 224 and 64 → 63.

**And the control is what makes an absence mean anything.** The same order with the switches off, on a platform whose default currency IS
the riyal, DOES carry one: `orders.bring_change_amount_currency` reads `SAR` — named, not counted — where the Kuwaiti order reads `KWD`.
That is not a defect but the design: a shop serving one country stores that country's money and nothing moves until a market is switched
on. The two cases together say the literals are reachable by this scan and that a market of its own keeps them out. Teeth: making
`StorefrontCurrency` answer that it is off reddens 1 of 4.

**Every table this programme adds now applies, rolls back and re-applies, on both real engines (two criteria CODED → MET).** The two
cards read "new tables are additive and their migrations apply and roll back on MySQL and MariaDB" and "every GCC migration runs on
SQLite 8.2/8.3, MySQL 8 and MariaDB 11.4.2", and both rested on a note naming three test classes and the migrations four old pull
requests happened to carry. What neither had is a WALK: nothing applied the programme's migrations as a set, and nothing rolled a single
one of them BACK. That is the half that matters for a release, because a migration runs once on a real database and the only thing
between a mistake and an outage is whether `down()` does what it says.

`EveryNewTableAppliesAndRollsBackTest` walks all **59** create-migrations of 2026 and 2027, derived by glob in filename order — which is
also dependency order, so one added next week is in the set the day it lands — and asserts what a release does: every one applies; what
each one MADE is read off the SCHEMA rather than the file, so a migration that quietly stops creating something is caught; every one
rolls back in REVERSE order; and the whole set applies AGAIN over what the rollback left, because a rollback nobody can re-apply strands
the database between two releases. Figures: **1,505 → 1,507 MET, 159 → 157 CODED**; axis M 221 → 223 and 66 → 64.

**Two tables are kept on purpose and each is declared with its reason**, with the list asserted to be the whole of the exception so a
third that starts surviving a rollback is a red case with its name. `audit_logs`: the migration adds columns to the installation's own
table, so its `down()` drops the columns and never the table — and refuses to run at all once any line names a market or a company,
because "an audit line is not a thing to edit". `integration_settings`: it came with the installation dump and Chatwoot has always read
it through its model, so dropping it would delete rows no migration put there.

**Its own CI job, on both real engines, with `DB_STRICT_TESTS=1`.** A job of its own because the class DROPS EVERY TABLE of the database
it is pointed at, so on a shared runner it would empty the schema under whatever class ran next and the failure would look like a flake;
its own guard refuses to empty a database whose name does not say it is a test database. Both engines because the criterion names both and
because they disagree about what a `down()` may do. Teeth: a `down()` that forgets its table reddens 1 of 5, an `up()` that creates
nothing reddens 1.

**And the two engines disagree about what a schema IS, which cost two runs and is now written into the file.** `Schema::getTables()`
answers every schema the connection can see on MySQL and MariaDB, so a second test database on the same server was read as tables this
walk had made — `currencies` and `orders` each appeared twice. Filtering by schema name then removed EVERY table on SQLite, where the
schema is `main` and the database is `:memory:`, and the walk reported that no migration had created anything.

**All twelve sale-gated routes are now refused by a real request (CODED → MET).** The card's note was "the route-list
test asserts the middleware on all 12; a real refused request exists for 2 of them", and the distance between those
two is the whole point: a list of middleware says `storefront.sellable` is DECLARED on a route. It does not say the
route answers a refusal, that the refusal reaches the customer in the shape its surface uses, or that the gate runs
before whatever would otherwise take the money — and the ORDER of a route's middleware is where that is decided. Ten
of the twelve had never been asked. Figures: **1,504 → 1,505 MET, 160 → 159 CODED**; axis I 143 → 144 and 40 → 39.

**The list comes from the ROUTER, in both directions,** so a thirteenth gated route is a red case until somebody
drives it and a stale entry cannot pass while proving nothing; a case of its own asserts the count is twelve, so if
the number moves the card moves with it. Two surfaces, two shapes: the app's six get `422 storefront_not_sellable`
and the website's six are sent back with the message in the `error` flash — and the message is the STOREFRONT'S OWN,
which no route-list test can see.

**The two bindings are the criterion's own words.** The app names its storefront in `X-Storefront`, so Kuwait is
paused and Kuwait's routes refuse. A website request names none and `ResolveStorefront` binds the DEFAULT storefront,
so the default is paused browse-only — the only stop it may take (I2-17) — and the website's six refuse in it. "The
storefront the request is bound to" is two different bindings, not one.

**And a measurement written into the code so nobody pays for it twice:** the shopper needs `is_active`, because
`CustomerMiddleware` logs out a signed-in customer whose account is not active and sends them to the login form. So
`cart/order-again` answered a redirect that never reached the gate at all, and a case asserting only "a redirect"
would have passed on it. Teeth: taking the gate off one app route reddens 3 of the 5 cases; off one website route,
likewise 3.

**Three of the four gaps on "every lifecycle change is permission-gated and audited" are closed, and the fourth is a
question for the owner rather than a defect.** The card had measured all three precisely, which is why they could be
closed without re-deriving anything: no test refused a role without the permission on PAUSE or RESUME (and removing
the middleware from those two routes kept all 80 tests of the four screen classes green, so a catalog-only admin
paused and resumed a market); nothing asserted WHEN a change was made, on the record or on the audit line; and the
`from`, `to`, `reason` and `by` of a line were asserted at the SERVICE, which cannot say what a REQUEST wrote. Five
cases close them, with the twin beside the two refusals so they are refusals of the EMPLOYEE and not of the route.

**The teeth are quoted precisely because a coarse mutation overstates them.** Moving pause and resume out of the
permission group while KEEPING the throttle on them reddens 4 of 89, all four the new cases. Dropping the throttle
with it reddens 6 — the other two being the throttle-bucket cases of `AdminStorefrontSafetyTest`, which is the
throttle's teeth and not the permission's.

**The fourth gap is a wording question and is put to the owner as one.** `gcc:storefront:state` takes the same four
steps from a shell with a typed `--by` and no role check, and its audit line already files the SYSTEM as the actor
with the typed name as context — so the change is recorded honestly, and it is ungated because a console command has
no session to gate. Either the criterion means "every change made through the panel", in which case it is MET, or it
means every change by any route, in which case the command must refuse without an authenticated employee — which
takes the step away from an operator holding a shell and nothing else. That is an operational decision. Nothing was
changed in the command.

**And the consequence of writing `sent_at` before the attempt is now on the record** as a characterisation: a reminder
the mail server refused carries a `sent_at` exactly like a delivered one, so every counter that reads a not-null
`sent_at` as "sent" is counting ATTEMPTS. Separating them needs a second column or a status, which changes what a
shipped report means, so it stays the owner's. The criterion stays CODED: nothing here delivers a reminder after a run
that died halfway, and nothing pins an idempotency key for any other channel.

**F-07.1 is the first figure change of this batch, and the arithmetic is said plainly rather than left to look like
two closures.** Splitting one criterion in two adds one criterion and two MET and takes one off CODED:
**1,501 → 1,503 MET, 162 → 161 CODED, 95 MISSING unchanged, 1,758 → 1,759 criteria** (`count.php`; axis F goes from
77 criteria / 72 MET / 3 CODED to 78 / 74 / 2).

**Why the sentence could not be proved as written.** "Any response carrying a preview token is noindex and no-store"
was one sentence over two mechanisms. On the WEB a middleware marks the response because the REQUEST carries a
token, live or not — right for a browser, whose history holds the URL whatever the token turned out to be, and which
cannot tell a tampered token from a mistyped one. In the API the CONTROLLER marks the PAYLOAD it is about, so a
request whose token is not live gets the published page with its ETag and its ordinary cacheability; marking that
would tell every client not to cache a page that is public. The old sentence therefore demanded of the API something
that would be a defect if it were true, which is why no amount of testing was going to raise it.

**The verifier note on that card had the diagnosis right and the proposed wording stale.** It proposed that the API
"carries no noindex header". It did not when the note was written and does now — `markAsDraft` sets
`X-Robots-Tag: noindex, nofollow`, added in `e2b21b89`. Taking the proposal verbatim would have written yesterday's
behaviour into the requirement. What separates the halves is not whether there is a robots mark but WHAT IS MARKED.

**What was actually unproven, and is now.** `tests/Feature/Storefront/ThePreviewMarksTheApiPutsOnADraftTest` (29
cases): the exact and complete header values on BOTH API routes (the card's own gap — `private` was asserted on
`/theme/home` only, `nofollow` nowhere); the ABSENCE of the robots mark and of `no-store`, and the PRESENCE of the
ETag, on the published page both routes serve for each of the ten tokens that are not live; and a draft still marked
with both storefront switches OFF, which is how every shop runs today — the card claimed the marks do not depend on
the switches and no test ran it. On the web side, one case pins the whole of both header values on a real response:
44 cases asserted that `noindex` was SOMEWHERE in the header, so a mark that lost `nofollow` would have passed every
one of them while letting a crawler follow every link out of a draft.

**Old CI is not evidence for a new test, and the cards say so.** Run 359 carried the 93 cases of the two older
classes; the two new classes are of this head and have been in no run. Both are green on SQLite and on MariaDB
10.11.14 under `DB_STRICT_TESTS=1`.

**Item 16 closed `WALLET-DEBIT-WITHOUT-AN-ORDER-FIX-RECOMMENDATION.md`, which is now marked RESOLVED.** A wallet
checkout whose cart had been cleared debited the customer **in full** for an order that does not exist — 100.00
became 89.99, no `orders` row, stock untouched — because the debit asked whether a wallet payment was REQUESTED and
never whether an order was WRITTEN, and the refusal was a caller's `return` after the commit. The characterisation
test that pinned it said a fix would turn it red and that the rewrite would be the proof; the fix turned 4 of its 6
cases red and the rewrite is committed with every old figure kept for comparison.

**Why the message does not say "your order has already been placed",** which was the owner's own condition: an order
carries the `order_group_id` of the checkout that wrote it, generated per checkout and never the cart group, so from
inside the writer no order can be shown to belong to this customer. Claiming one they cannot find would be worse
than saying nothing. The repeat of one SUBMIT is the case where the claim IS provable, and `OneOrderPerCheckoutSubmit`
already answers that one WITH the first arrival's orders.

**Teeth, one guard at a time, SQLite.** Without the group guard, 5 of the 9 cases of
`WhatACustomerIsToldWhenTheirCartWasAlreadyOrderedTest` error with the original `Undefined array key 0` at
`app/Utils/Helpers.php:606` — the failure CI run 46874463062 produced in two wallet races, now reproduced with no
timing in it. Without the refusal block, 2 go red. Without the reassurance exception, 2 go red. Without the debit
guard, 4 of the 6 wallet cases go red with the exact figures the characterisation used to assert.

---

## Round 9 (2026-11-30) — track H/A/C: the most proven axes, and what their last CODED criteria were really waiting on

**22 criteria raised, no application file touched.** The three axes came in at 368 MET / 34 CODED / 22 MISSING and
went out at **387 / 15 / 22**; axis C now has **no CODED criteria left**.

| axis | MET before | MET after | CODED before | CODED after | MISSING |
|------|-----------|-----------|--------------|-------------|---------|
| H (shipping and integrations) | 141 of 157 | 144 | 6 | 3 | 10 (unchanged) |
| A (six-country base and identity) | 141 of 173 | 152 | 23 | 12 | 9 (unchanged) |
| C (inventory and fulfilment) | 86 of 94 | 91 | 5 | 0 | 3 (unchanged) |

Whole project: **1,319 → 1,338 MET, 313 → 294 CODED, 126 MISSING** (`count.php`, and
`refresh_executive_assessment.php` run so the guard passes); launch-ready requirements **28 → 33**. Those are this
track's own figures; once `gcc/r8-integration` was merged back in -- with the other round-9 tracks' work and the
coordinator's day-grouped month chart and widened `transaction_ref` -- the same counter reads **1,375 MET, 257
CODED, 126 MISSING (78% proven), 37 launch-ready** on `gcc/r9-hac` at `392b951d`.

**The pool split three ways, and only the first was a measurement problem.** Eleven criteria cited a test that is in
this tree and had only ever been read on a pull-request head, so they were run here and recorded. Seven were held
back by a blocker **another lane had closed without coming back to the card** — `MarketingConsentScope` fills the
consent row's storefront and legal entity, `CheckoutLegalAcceptance` calls the legal recorder from inside
`generateOrder`'s transaction, two storefronts record two different selling companies, and
`SitemapHreflangGenerator` is no longer orphaned. Seven needed a test written: the routing decision as the only
door to a provider, provider and channel staying two concepts, each channel's listing requirements read through its
own account, the SEO surfaces' wiring, the nine-concepts glossary, the inventory flow map, and the balances and
holds of an unmarked shelf.

**C-11 needed a real engine and nothing else.** The whole of `tests/Feature/Checkout` on MariaDB 10.11.14, 88 tests
/ 317 assertions, and the held-back clause measured from both sides: dropping `->lockForUpdate()` PASSES on SQLite
and FAILS on MariaDB, dropping `->orderBy('id')` fails on both. The web checkout's lock is
`app/Utils/OrderManager.php:2125`, not `InventoryService::lockProductsForSale()` (that is the three POS paths).

**A documentation deliverable can be tested, and three criteria moved because of it.** `InventoryFlowMapIsTrueTest`
and `NineConceptsGlossaryTest` take each document's own backticked names, resolve every one against the tree, and
require a floor on how many were found, so a document cannot pass by saying nothing. Writing the first one found a
citation that named **three** migrations: `2026_12_27_100000` is shared by three lanes' files. Fourteen timestamps
in `database/migrations` are shared this way; no two touch the same table, so nothing is ordered wrongly today.

**One finding for the owner** (`tracker/owner-decisions.md`, round 9 item 1): the admin's Zender test-send writes a
one-time code and a phone number into the application log — the gateway SERVICE redacts the message and the SCREEN
that uses the same gateway does not — and its SMS half sends the literal `'Test SMS from Postman'` instead of the
configured template. Two reproducers pin it as today's behaviour. Not fixed: the same method decides what is really
sent to a messaging gateway.

**What the 22 MISSING wait on, re-measured: 20 of 22 are not engineering.** The table is in
[`handoffs/2026-11-30-round-9-track-hac.md`](handoffs/2026-11-30-round-9-track-hac.md). The two that are:
Delivery Syria's webhook (A1-13, one of four surfaces) and the fulfillment webhook's apply path — and A1-13's other
two surfaces are decisions `StorefrontOrderWritersTest`'s own registry already records as the owner's (I2-09.0 and
I2-09.1), so **that criterion should be split per surface** rather than attempted whole. A1-10's promotions wait on
GCC-17, H1-05 and H1-10 on region and city data that exists in no repository, and the A1-V1 trio on the launch gate
itself: `config/gcc.php` ships `active => false` for the five non-Saudi markets and `StorefrontResolver::isActive()`
reads that literal, by design.

**Also corrected, and it is bigger than the card said.** A1-10's register is machine-checked (and this round added
the guardrail-3 half nothing checked: no blanket `country_id`, in the migrations and in the register's own `by`
values). But it can only speak for tables **this repository's migrations create**, and the platform's schema arrives
from an untracked dump: counted from the models' own `getTable()`, **119 model tables have no entry at all**
(`users`, `shops`, `sellers`, `transactions`, `warehouses`, `theme_versions`, `shipping_methods` among them), and 70
of the 161 that do are `inherited`, which the register itself calls undecided.

---

## Round 8 (2026-11-30) — track K/L/J: what the two apps were missing was mostly EVIDENCE

**The three app axes moved 59 criteria and 53 of them needed no code**, because both app branches had gone green
that morning and nobody had read either run per step. The criteria were CODED for one reason over and over: the test
that pins them had no result on a head anybody could still name — a deleted integration branch, a draft pull
request's head, or the words "runs in no CI job" about a file that the whole-suite job now runs.

| axis | MET before | MET after | CODED before | CODED after | MISSING |
|------|-----------|-----------|--------------|-------------|---------|
| J (customer app) | 58 of 98 | 81 | 37 | 14 | 3 (unchanged) |
| K (seller app) | 67 of 104 | 87 | 27 | 8 | 10 → 9 |
| L (GCC-20) | 70 of 94 | 86 | 15 | 1 | 9 → 7 |

Whole project: **1,211 → 1,270 MET, 417 → 361 CODED, 130 → 127 MISSING** (`count.php`); launch-ready requirements
**20 → 23**.

**Three of the moves were from MISSING**, and each needed something nobody had done rather than something nobody had
read: **L-18.6** wanted a measurement (below), and **K-15.6** and **L-17.4** wanted both suites green on one tree —
which they now are, because the backend conflict their evidence named (`#75` and `#83` in five files) is merged away.
`gcc/r8-klj` **run 690** is green: **28 jobs success, 2 skipped by design, zero failures**, including the whole suite
on SQLite under PHP 8.2 and 8.3 (**23,285 tests, 910,816 assertions, 308 skipped**), the strict-mode run on MariaDB
11.4.2 (8,083 / 49,160 / 78), 'Storefront tests' on MySQL 8 (7,095 / 61,181 / 18) and 'Fulfillment + security tests'
on MySQL 8 (6,960 / 29,711 / 12).

### The runs that did it, and what they say when read per step

* **lavkooappseller run 86** (id 46400290904, `gcc/r3-seller-app` `6902c04`): formatting of the changed Dart files
  passed, `flutter analyze --no-fatal-infos` ended "40 issues found" with **no warning and no error**, "Translations
  OK: 1417 keys used, 2043 keys defined per language", the flag-on step
  `flutter test --dart-define=GCC_PLATFORM_ADMIN_ENABLED=true test/platform_admin` ended **757 passed / 1 skipped**
  (the skip is `platform_admin_flag_test`'s flag-off case, by design), the full run ended **2,058 passed / 2 skipped
  / 0 failed**, and `build-android` built app-debug.apk. **The `app_version_gate_test` failure that made every earlier
  seller run red is gone** — main itself ships 2.0.1+4 and no branch of this plan touches the version.
* **lavkooapp run 79** (id 46408925494, `gcc/r3-customer-app` `93fd803`): every job green, including
  `analyze-whole-project` at "255 findings (0 errors); the recorded state is 255", and the two whole-suite jobs at
  "storefronts off: +1123 ~123" and "storefronts on: +1193 ~53", both "All other tests passed!". A file with no named
  step of its own therefore still has a result, which is what retires every "in no CI job" in axis J.

### Six tests written, each for a criterion that said in as many words that it had none

1. `tests/Feature/Security/SellerApiOwnerOnlyActionsTest` (38 tests) — the twelve seller v3 routes that carry
   `seller_owner`, against the shop's most generous employee, an employee with no role, and an issued key, with the
   market gate kept out of the way. `EnsureSellerIsOwner` had been on those routes since before this plan with **no
   test at any ref**; the only neighbouring test accepts either `market_scope` or `owner_only`, so the owner-only rule
   itself was unpinned.
2. `tests/Feature/Security/SellerApiStaffSignInTest` (5 tests) — a staff member signs in as themselves, an owner's
   address is never shadowed by a staff row, and one address employed by two shops lands in the shop whose password it
   gave.
3. `tests/Feature/PlatformAdmin/OverviewOnASaudiSizeDatasetTest` (1 test, 13 assertions) — 200,000 orders, 600,000
   lines, 50,000 products, 20,000 refund requests; EXPLAIN of every statement the real endpoint runs, and the latency.
   Closes L-18.6, the round's one MISSING.
4. `lavkooappseller test/market_not_inferred_test.dart` (22 tests) — the market is never inferred from the phone.
5. `lavkooapp test/storefront_cacheable_endpoints_test.dart` (17 passed / 15 skipped per build) — every endpoint the
   client caches is cached per storefront, the list read out of the client's own source.
6. `lavkooapp test/one_account_for_every_storefront_test.dart` (7 tests) — one account, one order history, and on the
   real client the market travels in the header and never in the path.

### What the overview costs, measured (L-18.6)

MariaDB 10.11.14, recorded by the run itself into `storage/gate/platform-admin-overview-perf.json`:

* **without** an index on `orders.created_at`, both statements that read the orders read the whole table (198,452
  rows each). The suite's schema is INFERRED and declares no index on these tables, and the production dump is not in
  the repository, so the four indexes the queries need are a list for the owner to check production against;
* **with** them, the default thirty-day window is a `range` over the date index reading **6,068 rows of 200,000**;
  the 600,000 order lines are reached `ref` by the order id, one row at a time, and are never read whole;
* three reads are not bounded by a window and the engine is right about each: the backlog's 92 days are 39,026 orders
  (a fifth of the table), `refund_requests` is 20,000 rows, and the products' population IS the live catalogue;
* **latency 0.444s cold, 0.281s warm**, against a stated ceiling of 10s. The ceiling is the test's own and says so:
  the acceptable budget is still the owner's.

### Four traps, three of them paid for in this round

* **The SQLite double-quoted-identifier trap, met in the wild.** `SellerApiStaffSignInTest` passed on SQLite and
  answered **1054 Unknown column 'added_by'** on MariaDB. The sign-in counts a shop's products to fill a setup guide;
  the seller-market world's `products` has only the columns its own tests need; and on SQLite a read of a missing
  column is **not an error at all** — the grammar double-quotes the identifier and SQLite reads an unresolvable
  double-quoted identifier as a STRING LITERAL. Every claim about a column needs the engine, and this is the second
  defect in two rounds that only the engine showed.
* **`dart format` without `--language-version` matched CI here.** Dart **3.14.1** was downloaded for the formatter
  (the SDK alone, ~255MB) and, with no `.dart_tool/package_config.json` in either app, it still agreed with CI on the
  six files CI had just accepted — and both app pushes passed the formatting gate. Pass `--language-version` anyway,
  but the check that actually settles it is to format **the files the commit touches** and compare against files CI
  has already accepted.
* **The customer app's analyzer baseline is a gate on NEW files too.** `analyze-whole-project` fails if the count
  rises above the 255 in `tool/analyze_baseline.txt`, so a new test file has to add zero findings. Two were added
  this round and the count did not move.
* **A backend push to `gcc/**` gets NO CI run.** The workflow fires on `pull_request`, on pushes to `main` and on
  `workflow_dispatch`. Opening a pull request would have proposed forty commits of other tracks' rounds 6 and 7
  along with this round's, so the whole matrix was asked for directly instead:

      gh api -X POST repos/fullstackfull/lavkoo/actions/workflows/ci.yml/dispatches -f ref=gcc/r8-klj

### The local real-engine gate, and why it was stopped

`scripts/ci/gate-in-chunks.sh` ran three chunks on MariaDB 10.11.14 against `0814fdfe`:
**security-and-permissions PASS (4,640 tests, 18,859 assertions, 0 failures, 0 errors, 0 skipped, 1,465s)** and
**staff-scope-and-reports PASS (792 tests, 21,216 assertions, 0 failures, 0 errors, 0 skipped, 553s)**. The third,
storefront-and-platform-admin (7,662 tests), was at 39% after forty minutes against six other phpunit processes on a
four-core box, and its evidence is exactly what the dispatched CI run produces on two engines — so it was stopped
deliberately rather than left to report a number nobody needed. `summary.tsv` holds two rows and no third, which is
the honest record: a chunk that did not finish is not a chunk that passed.

### Where this round's work is

| repository | branch | head | its evidence |
|---|---|---|---|
| `fullstackfull/lavkoo` | `gcc/r8-klj` | see the branch | CI run 688, dispatched; two new Security tests and one PlatformAdmin performance test |
| `fullstackfull/lavkooappseller` | `gcc/r3-seller-app` | `6902c04` | run 86, green, 2,058 passed / 2 skipped |
| `fullstackfull/lavkooapp` | `gcc/r3-customer-app` | `93fd803` | run 79, green, +1123 ~123 off and +1193 ~53 on |

No pull request was opened: every base a pull request could take would have proposed forty commits of other tracks'
rounds 6 and 7 along with this round's, so the matrix was dispatched directly instead (see the trap above). The branch
is ready for one against whichever base the owner wants.

### What this round leaves for the owner, and nothing else blocks

1. **The live `seller_app_version_control` value** (K-14.1, K-14.2). `app_version_gate_test` is GREEN now, because
   main itself ships 2.0.1+4 — but the minimum it compares against is a `const String` in the test file, and the live
   value is still UNKNOWN. Reading it is a production read. Confirm 2.0.1 or say what it is, and the two criteria
   close with it.
2. **The acceptable latency budget** for the platform admin API (L-18). The new performance test states its own
   ceiling of 10s and measured 0.281s warm on 200,000 orders; the number that matters is the owner's.
3. **The four indexes production must be checked against** — `orders.created_at`, `order_details.order_id`,
   `order_details.product_id`, `refund_requests.created_at`. Without the first, the same read scans 198,452 rows.
   Checking the real schema is a production read.
4. **Staff push tokens** (K-08.5), **how long an unsent offline sale may wait and who may remove one** (K-06),
   **whether a payout destination belongs to a market** (G1-13, K-09), **the Saudi decimals** and **the per-market
   loyalty rate** (J-05, J-16, finance), **a deep link inside an alert** (L-10, which needs L-13's personal-data
   decision first), and **levels 2 and 3 of the platform admin** (L-15, L-17) — all unchanged, each still waiting on
   a decision and not on code.

---

## Round 4 (2026-11-29) — the gate finished, and what finishing it was worth

**The container was EMPTY.** No `vendor/`, no database server, no Flutter. Rebuilding it cost about forty minutes
and is the first thing the next session should not pay for again: the setup is saved as the setup script of a
personal cloud environment named **LAVKOO GCC**, attached to all three repositories, and the same script is
reproduced in the handoff. What it installs, and why each one: `php8.3-bcmath` (three test helpers call `bcadd()`
and the whole Storefront chunk errors without it), `mariadb-server` (the money, locking and collation claims prove
nothing on SQLite), `strace` (a deployment-tooling test watches the order of a rollback's syscalls), MariaDB's
socket directory, `.env` from `.env.example`, and `composer install` TWICE — GitHub's zipball API answers 403 or
times out through the session proxy, so composer clones every package from source and one transient timeout aborts
the whole install, which is exactly what happened the first time.

### THE INTEGRATION GATE IS FINISHED. The failure has a name.

`scripts/ci/gate-in-chunks.sh` ran the whole suite as ten chunks on `8ac1470c`:
**22,430 tests, 904,163 assertions, 66.6 minutes, 1 failure and 2 errors, every chunk's own exit code recorded.**
22,430 is exactly what `phpunit --list-tests` counts, so nothing was skipped.

**The one `F` the previous account saw at "about test 11,505" and could never name:**

    Tests\Feature\SalesChannels\AdminSalesChannelsHygieneTest::test_the_transports_refusals_are_the_exceptions_own_list
    a ChannelUnavailableException reason has no words on the listing screen:  ['marketplace_ambiguous']

`4b027fab` (H2-07) added `ChannelUnavailableException::MARKETPLACE_AMBIGUOUS` and never added it to
`ListingLabels::CHANNEL_REFUSALS`. The test reflects over the exception's constants precisely so a new refusal
cannot be forgotten, and was right to be red.

**Then it got worse, and the worse half is the lesson.** Being in `CHANNEL_REFUSALS` does NOT give a code words —
that list only says the refusal reaches the listing screen. A second hand-kept list,
`ChannelLabels::FAMILIES['channel_reason_']`, is what puts words to it, and the hygiene test never read it. So
**two** refusals printed as bare codes at an operator with every guard green: `marketplace_ambiguous`, and
`market_stopped`, which had been in that state since the `MARKET_STOPPED` commit. Three lists have to agree
(`CHANNEL_REFUSALS`, `FAMILIES`, `TRANSLATION_KEYS`); a test covered the second pair and **nothing covered the
first**. `test_every_channel_refusal_renders_words_rather_than_its_code` closes it by asking the operator's
question instead of comparing lists: for every refusal the transport can give, does the method the screen calls
return something other than the code itself. Fixed in `945bc069` and `64f62a13`.

**The 2 errors were the container, not the code:** `Call to undefined function bcadd()`. No application code uses
`bc*` — `App\Services\MyFatoorah\Money` says in its docblock why it deliberately does not — only three test
helpers do, and CI's `PHP_EXTENSIONS` lists bcmath. Installed; the merged-tree run has it.

**Correct the handoff's arithmetic rather than inheriting it.** It said 14,644 tests with the `F` near 11,505.
This tree has **22,430**, so 14,644 was a subset run and that index pointed nowhere. Chasing it would have been
a wasted session; running the whole thing in chunks named the failure in one pass.

### What the chunked runner is for, and the three ways the old attempt could lie

Two whole-suite attempts were killed by their outer `timeout` at about 78% (phpunit exit 124 both times), and a run
that does not finish never prints its failure list, because phpunit writes that at the END. So the runner:

- records PHPUNIT's exit code, read on the line immediately after phpunit and nowhere else;
- reports a killed chunk as TIMEOUT, never as a pass — a killed chunk has no totals to read;
- **refuses to start unless the chunks cover every immediate child of `tests/Unit` and `tests/Feature` exactly
  once.** phpunit exits 0 when given a path that does not exist, so without that check a mistyped chunk is a green
  chunk that ran nothing — which is the failure mode the whole exercise is about. `--partial` waives the GAP for a
  deliberately partial list and still refuses a directory covered TWICE.

`scripts/ci/gate-chunks-real-engine.txt` is the 56 test children CI runs on a real engine, de-overlapped into 13
chunks, ordered money-and-locking first. The union was computed from the workflow and checked three ways; the six
children it leaves out are exactly the six CI also never runs on an engine. **It must be run with
`--config phpunit.mysql.xml`**: `phpunit.xml` pins SQLite with `<server>` entries that OVERRIDE the environment, so
without it the whole list is a SQLite run wearing the engine's name. `CiDatabaseTest` is kept in one of its chunks
as the backstop.

### Learned on 2026-11-29

- **`root` over TCP does not authenticate in this container** — 1698 Access denied on 127.0.0.1; only the unix
  socket does. A real-engine run given `DB_HOST=127.0.0.1` errors every test and reads exactly like broken code.
  Use `DB_SOCKET=/run/mysqld/mysqld.sock`. On CI the engine is a service container over TCP, so both spellings are
  right in their own place and neither can be guessed.
- **125 concurrency tests SKIP on SQLite** (in-memory SQLite is private to one process, and its grammar compiles
  `lockForUpdate` to nothing). So the wallet race, the coupon atomicity race and the channel-dispatch race are not
  proved by a green SQLite gate, whatever its size. That is what the real-engine list is for.
- **A count in a test's NAME is checked by nothing and goes stale.**
  `test_the_two_registries_name_the_sixteen_controllers_of_the_slice` said sixteen while the registries held
  fourteen. Renamed to say what it is for; the assertions are the count.
- **Two tracks changing the same count is a conflict whose answer is in neither side.** Both H/A/C and E/G/B/F
  edited the same two `assertCount` figures: base 10/4, one added 1+1, the other added 2. 11/5 and 12/4 were both
  wrong for the merged tree — the truth, computed from the merged code, is 13/5. Resolve a count conflict by
  running the code, never by choosing a branch.
- **A stale "does not exist" wastes a whole session.** Across two tracks, ten cards said something was absent and
  it was present; one criterion was raised on work that was already finished and tested. Re-measure before coding.

### Round 4's five tracks, merged and pushed

Five worktrees on the five-axis cut of the 188 that remained, 42 commits, merged into `gcc/development` in order
and pushed. Figures from `count.php` on the merged tree — **in code 1,604 of 1,758 (91%) · proven 1,188 (68%) ·
missing 154**, from 1,566 / 1,153 / 188 of 1,754 at the start. The denominator moved by 4 because Track M split
four criteria whose single line held one provable half and one unprovable half, which is the honest record rather
than a claim on the whole line.

| track | commits | closed |
|---|---|---|
| M | 8 | M1-16, M1-15, M1-09 (server half), M1-13, M2-15, M1-18, M2-14 |
| I/D | 9 | I2-12, I2-17, I2-18 ×2, I1-13, D2-06, D1-17, D2-15, D1-10 (+2 to CODED) |
| H/A/C | 10 | H2-06 and H2-07 complete, plus the gate failure and the list-pair hole behind it |
| K/L/J | 9 | K-17.0, K-17.2, K-14.5, K-04.2, J-09.4, J-14 ×2, L-13.1, and M1-09's app half |
| E/G/B/F | 6 | E-17.3, G-10.4, B-08.6 (the last on a stale card, with no code written) |

Four migrations, each on its own track's prefix, landing in clean timestamp order. Of 101 `GCC_*` switches exactly
two still default on, both owner-approved.

**Two merge conflicts, and the instructive one.** `config/gcc.php` was a keep-both. `StaffSliceSixScreensTest` was
not: H/A/C and E/G/B/F had each edited the SAME two `assertCount` figures. Base 10/4; one track added 1+1, the other
added 2; the branches said 11/5 and 12/4 and **neither was right for the merged tree**. The truth, computed by
running the merged code, is 13/5. A count conflict is resolved by running the code, never by choosing a branch.

**One cross-track regression, which only the merged tree could show.** `SaudiLiteralsAllowListTest` went red on a
`SAR` literal E/G/B/F added in `OdooConnections::currencyOf()`. Naming it in the allow-list was tried and is wrong:
the list's second assertion exists to say the count of Saudi defaults must not GROW. The literal was a second
default for a value `config/operational_costs.php` already defaults to the riyal, so it was removed instead
(`e754ab65`). Five green branches do not make a green merge, and this is the second round in which the merged-tree
run caught something no branch could.

### What is left, measured

154 missing. **125 sit on cards that name an open owner decision or an outside dependency; 29 on cards that name
neither.** That 29 is a FLOOR and not the figure: the measure is card-level, so a card holding one owner-blocked
criterion and one codeable one counts wholly as blocked — M2-09 is the worked example, four criteria under open
cross-border decisions of which at least two are plainly codeable. The tracks' own per-criterion triage is higher;
Track M alone named 26 codeable of its 47. The direction is what matters and it is not in doubt: **most of what
remains waits on the owner or on an outside party, not on engineering.** The owner's decision list, not capacity,
is now the binding constraint.

### Defects found this round and deliberately NOT fixed

1. **Two credential write paths cannot complete.** `PaymentMethodController::update()` (payment gateways) and
   `SMSModuleController::update()` both hand an ARRAY to `SettingRepository::updateOrInsert()`; `Setting` casts
   `live_values` to `array`, but that repository goes through `AuditedBuilder::updateOrInsert()` → `toBase()`, which
   bypasses model casts, so the array is bound raw and the write dies with *Array to string conversion*. Reproduced
   directly through the real repository and model: an array fails, `json_encode`d succeeds. `app/Traits/UpdateClass.php`
   (the installer) encodes first, which is both the working pattern and the likely reason nobody noticed — the
   install path works and the admin-edit path does not. **Pre-existing**: both call sites passed arrays before the
   credential-masking work too. Credentials are the owner's, so it is reported, not patched.
2. **The MyFatoorah initiation half truncates a dinar.** `PaymentInitiationService::start()` rounds to two decimals
   before the gateway is told the amount, so 10.234 KWD is charged as 10.230, and the shortfall is INVISIBLE because
   both amount checks on that path go through `MyFatoorah\Money`, which works in whole halalas — 10.234 and 10.23
   are both 1023, so the order is released as fully paid. Bounded today only by `myfatoorah.currency` shipping
   `SAR`. Cannot be fixed alone: initiation and `Money` are one financial change and `Money` is the owner's.
   Reproducer `AThreeDecimalPaymentIsTruncatedWhenItStartsTest`.
3. **`Analytics::currency()` stamps the currency MODEL, not a currency** —
   `config('currency_code') ?? getWebConfig(name: 'currency_model')`, and that setting holds `single_currency` or
   `multi_currency`, truncated to 8 characters. Every event of an installation that sets no `currency_code` is
   labelled `single_c`. No reader existed before K-04.2's, which treats anything that is not a three-letter code as
   the store's own money, so no figure moves; fixing the writer changes a stored value and leaves old rows
   mislabelled, which is the owner's call.
4. **`Admin\Order\OrderController`'s edit-return amount reads one row and writes another** — reads `admin_id` 1,
   writes a row keyed by `seller_id`. Routing it would move a Saudi figure, so it was reverted and recorded.
5. **The customer app's `OrderDetailsController.downloadFile` was dead code with no caller** and no header — the
   next caller's 401. Removed with M1-09's app half.

### The three-decimal payment question is ANSWERED and was never a platform defect

`payment_requests.payment_amount` is `DECIMAL(40,20)` in this repository's migration set
(`2026_05_07_000001_update_all_decimal_columns_to_40_20`). The `DECIMAL(24,2)` in every earlier note was
`tests/Support/BuildsPaymentRequestsTable`'s own column — the HARNESS — so every three-decimal test measured a
column four fils narrower than production and a tracker entry recorded that truncation as a platform defect. The
fixture now reads the scale out of the platform's migration. What remains open is one production FACT, not code:
whether that migration has run on the live database.

### The coordinator's own mistake, and the check that now prevents it

**I merged a track's branch and then reset its worktree while that track was still working.** `wt/hac`'s reflog
records `reset: moving to e754ab65` at 22:42, on top of six commits the track had made since my merge. Two of them
(`ffa26527`, `82cde0b3` — the H2-04 feature and its tracker entry) existed nowhere else and were gone.

**Nothing reported it, and nothing could have.** `git status` says CLEAN in exactly this situation, because a clean
tree at a branch's new position is byte-identical to a clean tree at its old one, and `git diff` has nothing to
show either. Neither can display a commit that is no longer reachable. The track found it only because `count.php`
answered 11 missing for axis H where it had answered 10 twenty minutes earlier — a figure disagreeing with itself
was the only signal in the system.

Recovered by cherry-pick, re-verified (accounting 365 tests / 1,489 assertions, shipping zones 27 / 47), and merged
by SHA rather than by branch, because by then a round-5 track was already committing to that worktree.

`docs/gcc/tools/worktree-tips.sh` is the check. For every worktree it asks git whether that HEAD is an ancestor of
the target and how many commits the target lacks, and exits non-zero while any work is owed. **Run it before
resetting a worktree, before merging a round, and after merging against every SHA a track reported.** Its teeth are
not hypothetical: the same `merge-base --is-ancestor` test answered NO for `5c2881a7` before the recovery merge and
yes after, which is how the loss was confirmed in the first place.

**The rule, stated so it needs no judgement: a worktree is not the coordinator's to reset until its track has handed
back.** A track that has reported once may still be working — H/A/C sent an interim message about the gate failure
and kept going for another forty minutes.

---

## Picked up from the 2026-11-26 handover: CI run 678's four causes

Read `docs/gcc/HANDOFF-2026-11-26-TO-NEXT-CLAUDE.md` for the state this was picked up in. Run 678
(<https://github.com/fullstackfull/lavkoo/actions/runs/45744979283>, `workflow_dispatch` on `5aab34f9`) was 41 success,
9 failure, 2 skipped, and its nine red jobs came from three code causes plus the leak guard. Where each stands:

| cause | jobs | state |
|---|---|---|
| **A** — the staging seeder wrote `users.wallet_balance` | 7 | **FIXED** in `8fedd536`. The seeder stopped being a writer rather than being declared one |
| **C** — a `json` column's keys come back in the engine's order | 1 | **FIXED** in `09cb6cc4`. Read through the helper this suite already had |
| **B** — `dropUnique()` against the expand-only contract | 2 (both SQLite) | **OPEN, the owner's.** `docs/gcc/M-656-STOCK-POOL-UNIQUE-KEY-EXPAND-ONLY.md` (`78b9a174`): measured, two precedents named, options costed, recommendation A. Not applied |
| **D** — the leak guard's 2 history findings | 1 | **OPEN, the owner's.** Reproduced and characterised below. Not routed around |

**Cause A, and why the guard was not widened.** `WalletBalanceWritersTest` reported
`database/seeders/GccStagingSeeder.php` as a sixth writer of `users.wallet_balance`. The handover expected "likely a
one-entry declaration". It is not: that list is *also* the list of the places that take the customer's row lock and
write the ledger row with the balance the account ends with, and the seeder did neither, so a sixth entry would have
made the list's own sentence false for every later reader. `createWallets()` now goes through
`CustomerWalletWriter::record()` — the one locked writer — and **the writers list is unchanged, which is the proof.**
Because that writer moves nothing while the wallet feature is off, `run()` asks before the first row of the first
market, so no market is left holding a seller, shop, customer, products and an order but no wallet, which the next run
would skip. 136 tests / 2,078 assertions green on SQLite and MariaDB 10.11.14.

**Cause C, and how its scope was settled without MySQL 8.** `platform_admin_audit_logs.context` is a `json` column;
MySQL 8 returns a json object's keys by LENGTH then bytewise, MariaDB keeps the written order, and two assertions
compared the decoded array with `assertSame`. The suite already had `contextOf()` + `sortedByKey()` for exactly this,
with the reason in its docblock, and fifteen sibling assertions already used them. The scope is those two and no
others, and **CI's own green jobs are what settled that**: every other test comparing a decoded JSON column with an
order-sensitive `assertSame` lives in a directory run 678 ran on MySQL 8 and passed. Reasoning statically about
production migrations said otherwise and was wrong, because what matters is the column type in the TEST's schema, not
in the real migration — several of those tests build the column as `text`.

**Cause D, reproduced so the owner's decision is informed.** `php scripts/ci/leak-guard.php --base=origin/main`
answers 2 findings, and they are:

 - `tests/Feature/SalesChannels/AdminNoonAccountTest.php:41`, rule `private-key` — a test fixture whose `private_key`
   value is a PEM **header and footer with nothing between them**. The rule matches the delimiters, not a key;
 - `b7e5f1809f scripts/ci/leak-guard.php:312`, rule `api-token` — an explanatory **comment** in the guard's own source
   that at the time spelled out a Stripe-style example while explaining why interpolation is stripped. The comment has
   since been rewritten and the current tree is clean.

So neither is a real credential, and **neither can be cleared by a code change**: the guard scans what the branch ADDS
against `origin/main`, so rewriting the line converts a current-tree finding into a history one (which is exactly how
the second already reads). The documented remedy is a reasoned entry in `leak-guard-allow.json`, and that is the
owner's to write — a request for one was refused in the previous session as undermining oversight, and it was not
routed around here either.

**What C-16 cost to measure.** See `845ccb77`. `config/gcc.php` named six test worlds that would break when the till's
sale gate was switched on; running all six plus every other file that both places a till sale and switches markets on
(13 files, 276 tests) with `GCC_SALE_GATE_AT_THE_TILL=1` returned **exactly two failures**, both data sets of one test
in `PosOrderRecordsItsMarketTest`. The named list was a conservative superset. The switch is still OFF: the broad sweep
over all 13 directories that can place a till sale (14,230 tests) has to come back clean before a default on a money
path moves.

---

## The parallel tracks — THIRD cut (2026-11-26), re-partitioned on the current 216 missing

The owner reaffirmed the five-track worktree method on 2026-11-26 and asked for the distribution to be re-cut on
**what actually remains**, not on the stale 334. `count.php` on `f8f3d631` says **216 missing** (in code 1,538 of
1,754, 88%; proven 1,127, 64%), so the partition is by AXIS, every axis with exactly one owner, and the five sums are
within 56 and 39 of each other:

| worktree | branch | database | axes | missing |
|---|---|---|---|---|
| `/home/user/wt/m` | `wt/m` | `pharmacy_testing_m` | M | 56 |
| `/home/user/wt/id` | `wt/id` | `pharmacy_testing_id` | I, D | 42 |
| `/home/user/wt/hac` | `wt/hac` | `pharmacy_testing_hac` | H, A, C | 39 |
| `/home/user/wt/klj` + `klj-app` + `klj-seller` | `wt/klj` | `pharmacy_testing_klj` | K, L, J (+ BOTH app repositories) | 39 |
| `/home/user/wt/egbf` | `wt/egbf` | `pharmacy_testing_egbf` | E, G, B, F | 40 |

56 + 42 + 39 + 39 + 40 = 216, which is the whole remaining set. The Flutter work is all in ONE track on purpose: two
tracks editing one Flutter repository is a conflict no file partition prevents, and that repository has no toolchain
here to catch it.

**The QUESTIONS are partitioned too, not only the files**, because round 2 proved a file partition does not stop two
tracks building the same mechanism — two of them wrote a POS sale gate in two files and wired both into the same three
actions. Each track's brief names the decisions it owns: CI/test-matrix/staging/reports (M); the sale gate on
order-creating paths, coupons, notifications, legal text, stop modes, order currency, payment eligibility (I+D);
carriers, addresses and serviceability, cross-border duties, the channel account's market, customer identity, consent
scoping, stock pools (H+A+C); seller scopes and session handling, the apps' per-storefront reads, the GCC-20 surface
(K+L+J); balances and their writers, financial records by entity, staff scopes and what a scoped employee may export,
country-owned products and local pricing, themes per storefront (E+G+B+F).

**Verified rather than assumed, at set-up time**, by the two checks this file already prescribes: the five
`vendor/composer/autoload_psr4.php` inodes are all distinct from each other and from the main checkout's (so
`composer dump-autoload` cannot write through the hardlink into the main class map), and each worktree's
`ReflectionClass(OrderManager::class)->getFileName()` answers its OWN path. Hardlinking the 11GB vendor cost 2GB in
total for five worktrees.

**Still FOUR cores.** Five tracks interleave; they do not run five-wide. Each track is forbidden from running a whole
PHPUnit group or directory — targeted files only — and the heavy group runs stay the coordinator's, one at a time.
Tracks never push, never open a pull request and never change a tracker card's state; the coordinator merges into
`gcc/development`, applies register edits centrally, and dispatches CI once per batch.

## The parallel tracks, and how to pick them up (2026-11-25, owner's instruction)

The owner asked for organised parallel development across five tracks. It is set up as FIVE LOCAL GIT WORKTREES, not
five branches and not five pull requests -- `gcc/development` stays the one official branch per repository, which is what
the owner required.

**Second batch (from `b7e5f180`), re-cut so that every axis has exactly one owner and the 334 remaining criteria are
partitioned with no overlap.** Each track also has its OWN database, because the owner forbids concurrent heavy groups
that share files or a database:

| worktree | local branch | axes | missing | database |
|---|---|---|---|---|
| `/home/user/wt/m` | `wt/m` | M, G | 87 | `pharmacy_testing_m` |
| `/home/user/wt/de` | `wt/de` | D, E | 52 | `pharmacy_testing_de` |
| `/home/user/wt/acgh` | `wt/acgh` | H, C, A | 71 | `pharmacy_testing_acgh` |
| `/home/user/wt/bfi` | `wt/bfi` | I, B, F | 58 | `pharmacy_testing_bfi` |
| `/home/user/wt/klj` | `wt/klj` | K, L, J (+ both app repositories) | 66 | `pharmacy_testing_klj` |

87 + 52 + 71 + 58 + 66 = 334, which is the whole remaining set. `/home/user/wt/kl` is a worktree of **lavkooappseller**
holding the already-merged Jetifier fix -- do not reuse that path for a backend track, which is why the fifth is `klj`.

The first batch was cut by convenience rather than by coverage (D+E, B+F+I, A+C+G+H, J, K+L) and left M -- the largest
axis on the project, and the one with the lowest proven rate -- without a dedicated owner until late.

**Honest about the hardware:** this container has FOUR cores. Five tracks interleave; they do not run five-wide. The
gain is real but it is not 5x, and claiming otherwise would be claiming parallelism that is not available.

**How a backend worktree is made testable, because this is the part with a trap in it.** `cp -al vendor <wt>/vendor`
hardlinks the 11GB directory for about nothing, but `composer dump-autoload` then WRITES THROUGH the hardlink and the
main checkout's class map goes with it. So `vendor/composer` (8.4MB) is replaced with a REAL copy in each worktree before
dumping:

    cp -al vendor /home/user/wt/<t>/vendor
    rm -rf /home/user/wt/<t>/vendor/composer && cp -a vendor /home/user/wt/<t>/vendor/composer   # breaks the hardlink
    cp .env /home/user/wt/<t>/.env
    (cd /home/user/wt/<t> && composer dump-autoload)

Verify it rather than trust it: `stat -c %i <wt>/vendor/composer/autoload_psr4.php` must differ per checkout, and
`php -r 'require "vendor/autoload.php"; echo (new ReflectionClass(App\Utils\OrderManager::class))->getFileName();'`
must answer that worktree's own path. Three worktrees cost about 1GB in total this way.

**What the tracks may and may not do.** They write code and targeted tests and commit in their own worktree. They never
push, never open a pull request and never run a whole PHPUnit group -- this container has FOUR cores and the heavy groups
are the coordinator's to run, one at a time. Each track is given explicit file boundaries; measured across the three
backend tracks, exactly ONE file was touched by more than one of them (`config/gcc.php`, additive keys in different
sections), which is the check to re-run before every merge:

    for t in de bfi acgh; do (cd /home/user/wt/$t && b=$(git merge-base HEAD gcc/development); git diff --name-only $b..HEAD); done | sort | uniq -d

**Three migrations were written with the same timestamp prefix** (`2026_12_27_100000`) by three tracks independently.
Different filenames, so git does not conflict and Laravel orders them by the rest of the name, but renumber them at merge
time rather than leaving three files claiming one minute.

**The apps are verified by CI and by nothing else here**, and that is not a formality: the first merged track came back
with a compile ERROR (`_storefrontCode` declared on one class and called from another), and because the analyze step
precedes the test steps in that job, the failure SKIPPED every test in it. Merge the track, push, read the run, fix.
Never move a card to MET on a track's own report.

## Where the work is

| repository | branch | tip | merged to main |
|---|---|---|---|
| `fullstackfull/lavkoo` | `gcc/development` | see `git log -1` | up to `ca4f68e0`, whose tree is byte-identical to `bc39790` -- the SHA CI run 655 proved green. Everything after it waits on a green run of its own |
| `fullstackfull/lavkooapp` | `gcc/development` | see `git log -1` | up to `0981b9d`, whose tree is byte-identical to `c6d8ea6` -- the SHA CI run 54 proved green (the central address catalogue client, J-14) |
| `fullstackfull/lavkooappseller` | `gcc/development` | see `git log -1` | up to `d948b49`, whose tree is byte-identical to `fecce0b` -- the SHA CI run 56 proved green (the Super Admin health screen, L-09) |

The customer app's CI has no `workflow_dispatch`: it runs on a push to `gcc/**`, so every push to that branch is its own
run and no dispatch is needed. The backend's runs ONLY on dispatch for a branch, so a push there has to be followed by
one.

**Dispatch the backend ONCE per batch, and let it finish.** Its concurrency group is `ci-<ref>` with
`cancel-in-progress` true only for a pull request, so a dispatch while another run is going does not cancel it -- it
QUEUES. Queue a third and GitHub discards the one waiting in the middle. That is why runs 658, 659 and 660 all read
"cancelled" while only 661 ran: each dispatch superseded the pending one before it. Finish the batch, push, dispatch
once, and read that run.

**How a stage is merged.** CI is dispatched on the branch tip; when it comes back green, THAT SHA is merged into `main`
with `--no-ff` and nothing newer is swept in with it. The check is mechanical: `git diff <tested sha> HEAD --name-only`
must print nothing after the merge. Run 655 / `bc39790` / `ca4f68e0` is the worked example.

## Progress, computed and not estimated

`php docs/gcc/audits/2026-11-24-post-merge-assessment/count.php` prints every figure in STATUS.md, the master tracker
and the audit README. Never type a number that script can print.

## Owner decisions taken (do not re-ask)

### Taken 2026-11-26, on the five-track round's findings

- **I1-14 concurrency — OPTION A.** A coupon's use and budget limits must be enforced ATOMICALLY, inside the
  transaction, under a lock on the coupon row or an equivalent atomic mechanism. Two concurrent orders being granted
  two discounts that together exceed the limit is **not accepted**. The refusal reason must also be threaded to the
  six `generateOrder` callers, so a customer whose coupon is exhausted is not shown "an item in your cart just went
  out of stock". Concurrency must be proved with **two independent connections against an engine that locks**, not by
  a sequential test.
- **The per-cent-compared-with-money defect — FIX IT.** A percentage coupon's discount must be computed as a share of
  the eligible value, never compared directly with the cart amount. Preserve the coupons' existing limits, and verify
  the maximum discount, the minimum purchase, the budget and GCC currency precision -- especially the **three-decimal**
  currencies (KWD, BHD, OMR). Tests for percentages, for money amounts and for the boundary cases. **A financial
  behaviour change is not to be released to production without the owner's approval.**
- **`OrderStatusListener` — FIX IT, after measuring the impact.** Adding `ShouldQueue` is not sufficient: the send
  must be proved not to slow the request, and the queue semantics proved correct -- after-commit dispatch, no
  duplicate send, no lost send.
- **`ApplySeoRedirects` — INVESTIGATE AND FIX.** Examine the middleware order and where the storefront context is
  bound, and fix any proven defect in per-country redirect isolation. Test that Saudi, Kuwaiti and the other markets'
  links do not bleed into each other, and that no redirect loop is reachable.
- **Stop mode "redirect" without a feature flag — ACCEPTED as designed**, conditional on proof: it must be shown
  never to fire outside the market whose own setting chose it, and no unsafe redirect path may exist.
- **The method stands.** Five git worktrees for independent work, re-cut on what actually remains. No heavy test
  groups in parallel on the same resources. Progress committed and pushed to GitHub after every batch, with
  `EXECUTION_STATE.md` updated.
- **Standing prohibitions unchanged:** no merge to `main`, no release, no market activation, no production access
  without the owner's approval. The open legal and commercial decisions stay open until the owner settles them.
- **And a standing instruction on pace:** a pending decision in one independent task must not stop the project.


- **F-13** — LAVKOO identity is global by default; a market may override its marketing name, logos and colours. The
  legal identity of each company stays separate, and legal use needs review.
- **I2-09** — every NEW point-of-sale sale follows the country of its products and their legal company and respects the
  sale gate and the market's state. Orders placed before a stop keep being processed, sales-channel obligations
  included, without opening new sales in an unauthorised way.
- **A1-17** — push topics and marketing notifications are separate per market and the customer app subscribes to its
  own market's topic. Notifications that an existing order needs keep going even when the market has stopped selling.
- **E-02** — preserve Saudi behaviour, and never switch on earning or converting loyalty points automatically in a new
  market that has not adopted its own programme.
- **A1-02** — legacy mode stays; a market is closed through its own country settings and lifecycle.
- **A1-03** — the default storefront is a recorded decision, read at boot, not a deploy.

## Owner decisions still open (build the mechanism dormant, move on)

- **LF-1** — what a loyalty point is worth. Seam ready (`WhatAPointIsWorth`, `gcc.loyalty.point_value`), nothing adopted.
- **E11-F02** — which currency a courier settles in. Seam ready (`WhatACourierIsPaidIn`), nothing adopted; a mislabelled
  shipment is held rather than sent.
- **E04-F10** — whether an admin-cancelled wallet-paid order refunds itself. Seam ready
  (`WhenACancellationRefundsTheWallet`), default is today's behaviour.
- **Q-33** — which carrier serves which country, under which contract and company id. `ProviderRouteSupport` holds the
  answer; both carriers declare SA:SA until it is written down.
- **Q-13** — who grants and maintains product destination permissions, which regulated classes may cross which border,
  and who is entitled to approve that list. The table, the deny-by-default rule, the admin screen with its audit and
  the regulated gate are all in; `recorded_by`, `recorded_at` and the clearance reference are there so whoever it is
  leaves a trace, and `gcc.shipping.regulated.clearance_module` is a setting so naming the entitled role is not a code
  change. `gcc.shipping.regulated.mode` ships `off`, so until the lists are written the gate refuses nothing.
- **I2-09 (remainder)** — what happens to marketplace orders of a paused country.
- **A1-17 (remainder)** — nothing: the topic decision is taken, above.

## Next, in dependency order

Done since this file was written: H1-02, H1-03 (its admin screen and audit included), H1-06 (the engine, the three API
paths, the website, the stored decision, the dispatch re-ask) and H1-04 (the regulated gate, its clearance, the whole
refusal vocabulary in Arabic and English, and the customer app showing every reason).

H1-09 is done but for one criterion, and that one is BLOCKED rather than unwritten: naming which tax regime a
cross-border sale falls under needs the owner's Q-11 answered. H1-03 and H1-06 are complete in code.

Done since: the seller's held shipments, which closed H1-04 and H1-06 completely; H1-08's zone rule pinned, the app and
website brought into agreement, the per-kilogram rate given a weight and the rate's origin recorded on the order; and
H1-05's city serviceability moved from the dispatcher to the checkout. H1-03, H1-04 and H1-06 are complete in code.
What is left on H1-05, H1-08 and H1-09 is owner decisions (licensed city lists, Q-07, Q-08, Q-11), not code.

Done since: **H1-13 is complete** — all four criteria. Its matrix found the engine comparing a country's name with its
code (fixed in `e97ba253`, the worst kind of defect: dormant code that would have refused every order the day it was
switched on). The return half is now built too: `App\Services\Returns\CrossBorderReturn` puts a returned unit back on
the shelf of the market that SOLD it and records the currency the customer paid in, and one order in the matrix walks
the whole way -- checkout, decision, duty quote, dispatch, return, shelf -- because two tests that each assume the
other's half prove no span.

Done since: **H1-11's first three criteria**. The closed `ProviderCode` enum is no longer the gate -- a carrier is one
adapter class plus one configuration entry, resolved by `ProviderRegistry` through a `ProviderIdentity` the enum
implements, so all 827 places that name a case are untouched. The same pass fixed the H1-13 family of defect again: the
four places that tell a carrier where a parcel goes were asking which market SOLD the order.

Done since: **L-09's endpoint**, its capability and two of its four signals. Nothing in the tracker's count moves, because each of its
criteria names more signals than are built -- which is the honest record and is written out in the card.

1. **H1-11's remainder** — one carrier code serving two countries with separate credentials (`integration_settings` is
   unique on `provider` alone, so it needs a row keyed by code AND country). Delivery Syria waits on H1-14.
2. **H1-14** — local shipping rules belong to a storefront and are never inherited (3 missing).
3. **H1-02 remainder** — filtering candidate cities by the country of OUR city. Blocked on H1-10 / the address system
   going multi-country; recorded as blocked rather than faked.
4. ~~**L-09's remaining signals**~~ — **STRUCK 2026-11-29: L-09 is COMPLETE, 4 of 4 MET.** The carrier half,
   reconciliation breaks, staff and seller issues and an alert per signal are all built with tests on the card. Track
   K/L/J was sent here by this very line, read the card, found it done, and said so. A "next task" list is a record
   like any other and goes stale the same way.
5. **H2-06, H2-07 and H2-10** are the largest remaining gaps in H2 (the marketplace integrations).
6. Then the axes with the most missing, by dependency rather than by ease: L (GCC-20 super admin), K and J (the two
   apps), B, F, G.

## Rules this work follows, learned the hard way

- Never write to or delete a path before reading what is there and `git log --oneline -- <path>`.
- **One PHPUnit suite at a time in this container.** Two suites run at once share `resources/lang`, the bootstrap
  cache and the storage directory, and the four-group run of 2026-11-25 came back with 4 failures in
  AdminSalesChannelsAccountsTest that do not exist when that group runs alone (1,977 green). A verdict from an
  overlapped run proves nothing and costs a re-run to find out.
- **Do not edit a file while a suite that loads it is running.** PHPUnit reads a class the first time it is used, so an
  edit lands halfway through the run and the result describes no single tree. Finish the edits, then run.
- Every new switch ships off, and the first test asserts that with it off nothing changed.
- A guard that fails open is reported, not relaxed; a guard that asks to be recorded is recorded.
- A test that proves a problem exists is not a fix for it.
- Teeth-check every feature: break it deliberately, see the test fail, restore.
- Never trust a long test run that was in flight while files were edited: it reports failures that a clean re-run does
  not. It has happened twice. Re-run on an untouched tree before believing a regression.
- A text replace whose needle is a statement rather than a whole LINE will match inside a commented-out line, and
  inserting a newline there uncomments whatever followed the needle. That is how a dead `import` at the foot of the
  customer app's checkout controller became live code and failed the analyzer. Match the whole line, comment marker
  included.
- A gate that prints a count and withholds the lines costs a round trip every time it fires. When one does that, make it
  print what it found before fixing what it found (the app's `analyze` job, now fixed).
- `resources/lang` is test-managed: `translate()` writes into it and `RestoresLanguageFiles` puts it back. An edit made
  there while a suite is running is silently reverted, which looks exactly like the edit never happening.
- SQLite does not enforce what MySQL does. An index name Laravel builds from a long table and two columns passed the
  whole SQLite suite and failed on MariaDB at 69 characters against a limit of 64; `MigrationIdentifierLengthTest` now
  catches that from the source. Run a new migration against the container's MariaDB (`-c phpunit.mysql.xml`) before
  believing it.
- A static schema cache in a service outlives the schema on a real server, where every test drops the tables. Such a
  cache belongs in the base `TestCase`'s flush list, not in each test that happens to trip over it.
- **A reading of what the code MEANT is a hypothesis, and a group run is the answer.** `CartManager` leaves the shipping
  type as `''` when the `shipping_method` setting is missing, which is not `order_wise`, so such a shop drops its
  cart-shipping row and charges per product. That looked like a defect and the "fix" -- defaulting to `order_wise` --
  made the charge ZERO for those shops, because nothing writes a cart-shipping row for them. Thirty-nine tests across
  the address and storefront groups said so, and they were right. Before changing a default that money passes through,
  run the groups that touch money; a targeted test passing proves only that the new behaviour is self-consistent.
- **CORRECTION (2026-11-25): MariaDB is NOT installed in this container and `service mariadb start` answers "unrecognized
  service".** The recipe below was written in a container that had it. To get a real engine here:
  `apt-get update && apt-get install -y --no-install-recommends mariadb-server mariadb-client`, then start `mariadbd` BY
  HAND (`invoke-rc.d` is policy-denied), then create the user as below. Two defects in one batch were found only by doing
  this and would have passed CI's SQLite jobs: `DB::table()->whereKey()` is the MODEL's method and compiles to
  `where('key', 1)`, which MariaDB rejects as an unknown column while SQLite read the unknown name as a string, returned
  nothing, and let a byte-for-byte assertion pass FOR THE WRONG REASON; and `expires_at` as TIMESTAMP silently stored
  `2099-01-31` as `0000-00-00` because MySQL's TIMESTAMP range ends in 2038, so a far-future expiry read back as already
  expired, while SQLite stored it happily. Use DATETIME for a date that may be beyond 2038.
  Where two tracks share this container, give each its own DATABASE (`pharmacy_testing_de` and so on) so one suite cannot
  clobber another's.
- **CORRECTION OF THE CORRECTION (2026-11-25, later): MariaDB 10.11.14 IS now installed in this container** -- a track
  installed it with the apt recipe above and `mariadbd` is running. So a real engine is available without doing that
  again: `mysql -h 127.0.0.1 -u ci -pci-pass`. The PILOT runs **11.4.2**, which apt here will not give, so a criterion
  that names the pilot's engine version cannot be closed in this container and must say so instead of being closed on
  10.11.
- **A real engine can be run IN this container, and should be, before pushing a schema or collation test.**
  `service mariadb start`, then once: `mysql -u root -e "CREATE USER IF NOT EXISTS 'ci'@'%' IDENTIFIED BY 'ci-pass'; GRANT ALL
  PRIVILEGES ON *.* TO 'ci'@'%' WITH GRANT OPTION; FLUSH PRIVILEGES;"` -- root authenticates by unix socket, so a TCP connection as root is
  denied and a user has to be made. Then
  `DB_CONNECTION=mysql DB_HOST=127.0.0.1 DB_DATABASE=pharmacy_testing DB_USERNAME=ci DB_PASSWORD=ci-pass php vendor/bin/phpunit -c
  phpunit.mysql.xml <paths>`. This would have caught run 664's one failure before it was pushed: a test asserting that the market compares
  BYTE for byte built its own `char(2)` column, which takes the engine's own case-INSENSITIVE collation, so `kw` matched `KW` on MariaDB and
  MySQL 8 and did not on SQLite. The repair is the shape to copy -- the test creates the table WITHOUT the column and runs the real migration
  to add it, so the column is exactly what production gets, `ascii_bin` and all.
- **This platform has TWO user models, and the guards hand over the one the services do not use.** `App\Models\User` is what the
  panels and the services take; `config/auth.php` gives the `api` and `customer` guards `App\User`. So `$request->user()` and
  `auth('customer')->user()` answer the second one. A service typed on the first is a TypeError on every customer-facing caller, and
  `actingAs($customer, 'api')` HIDES it, because it injects the instance the test made. `MarketBalanceReader` shipped that way and was a
  500 on the wallet list, the loyalty list and both web pages for every real customer. Type such a parameter on both, and write at least
  one test that loads the model the guard would.
- **A per-market read is unreachable until a route resolves a storefront.** The `storefront` middleware is applied per sub-group in
  `routes/rest_api/v1/api.php`, not to the `v1` group: `customer/info`, `customer/wallet/*` and `customer/loyalty/*` carried `auth:api`
  and nothing else, so the app's `X-Storefront` header never reached three controllers that had already been wired to
  `MarketBalanceReader`. Wiring a reader is half the job; grep the route file for the group before claiming the read happens.
- **A balance column can be NULL, and a declared `float|int` return makes that a TypeError** rather than the null every surface has
  always shown. Widen the type and cast where the number is spent, not where it is read.
- **A rate or a switch that belongs to a MARKET must be read for the market of the ORDER, not of the request.** Every writer that credits
  an order's points is reached from a panel or a seller API, where `StorefrontCatalog::country()` is null -- correctly, because a panel
  sees every market. `StorefrontCurrency::withinOrder($order, ...)` is the way in, and the order must be read with the QUERY BUILDER:
  `App\Models\Order` carries `StaffCountryOrderScope`, so a restricted employee marking an order delivered finds no row through the
  model and the rate falls back to the platform's with nothing saying so. That trap is now a test.
- **The platform-admin area may not name the seller world at all.** `ReverseIsolationTest` scans every file under
  `app/Services/PlatformAdmin`, the platform middleware, controllers and commands for `Seller`, `seller_`, `auth_token`,
  `Passport`, `Sanctum`, `Auth::` and `auth(` -- comments stripped first, so what a file SAYS about what it refuses does
  not count. L-09's first version read `seller_sla_breaches` straight from `PlatformHealthService` and tripped it. The
  answer is not an exemption: the reads moved to `App\Services\Marketplace\ShopIssueCounts`, which the platform
  service asks for counts, and the API field became `open_shop_issues`. The guard also stops at its FIRST violating
  file in glob order, so a clean report on one file does not mean the next is clean.
- **A method a parent gains must not already exist as `private` in a child.** PHP will not narrow an inherited method,
  so the child file becomes a fatal error on load -- exit 255 and NOT a test failure, which is why it took a CI job log
  to see it. H1-11 put `protected fakeOrderAccepted()` on `TorodTestCase` while `TorodCityResolutionTest` had carried a
  private one since it was written, and it cost the whole SQLite suite and the whole Address group. A one-line scan
  over the test tree for a private override of a protected ancestor method found exactly one real case and two
  namespace-collision false positives; worth running after adding a helper to any base test case.
- **A test that builds its own copy of a migrated table must put the table BACK.** Tables persist across classes within
  a process, so a class that drops one and walks away takes it from every class that runs after it -- on the in-memory
  database, all of them. `Tests\Support\RestoresCategoryShippingCostsTable` is the shape: drop, then re-run the real
  create migration. A table with no create migration (`shipping_methods`, `payment_requests`) is the opposite case --
  absent IS its migrated state, so dropping it is the restore.
- **A test of a helper is not a test of the caller that was supposed to use it.** Twice in one batch: a direct test of
  `marketKeyOf()` stayed green when the call was taken out of the controller, and a direct test of
  `soleMarketOfShop()` would have too. The teeth check is what finds this -- remove the CALL, not the helper -- and the
  replacement test goes through the caller: two costs of one category in two markets, with only the named one changing.
- Where a record cannot name the rule that produced a figure, it says nothing. `shipping_rate_source` is null for a shop
  in that state rather than guessing `product_wise`, because the type written on those lines is an empty string too.
- **`requestObj` in `generateOrder`'s data is NOT always a Request, and a typed parameter turns that into a TypeError on a money
  path.** `app/Utils/module-helper.php` -- the payment-settlement path -- builds it as an ARRAY and merges that array into the GLOBAL
  request before calling, so the global request is where its input actually is; the web and API callers pass a real Request. Every
  existing reader got away with it by being untyped (`Helpers::getCustomerInformation($data['requestObj'] ?? request())`). I2-05's
  receipt call was typed `Request`, and the result was 39 errors and 12 failures across the storefront group whose visible symptom was
  a settlement asserting `status => settled` and getting `settle_failed` -- i.e. the failure surfaced two layers from its cause. Guard
  it with `instanceof Request` and fall back to `request()`. The general lesson: a NEW typed call site inside `generateOrder` inherits
  seven callers' habits, and one of them is not what the key's name says it is.
- **A test of a group is the only thing that finds a defect whose symptom is in another feature.** The TypeError above passed
  `php -l`, passed its own 15-test file, and passed four neighbouring classes. It took the 5,051-test storefront group to show it, in a
  class about stopping a market. Run the group before pushing anything that touches `generateOrder`.
- **The tracker lags the code, and reconciling it is work rather than bookkeeping.** Four cards checked in one batch were behind what
  the repository already does: F-04's last criterion was fully built (`ThemeCacheKeysAreStorefrontAwareTest` declares and ENFORCES the
  global keys, and `CampaignResolver` had already moved to a scoped key); D1-01's "orders has no such column" was false
  (`2026_11_26_100000_add_storefront_snapshot_to_orders_table`); B-02's "the gallery copy form pre-fills the source price" was moot
  (`ProductCopyToCountry` zeroes price, purchase price, discount, stock and every variant, and creates the copy unpublished, with
  `ProductCopyToCountryTest` asserting it); and part of I2-05 had been built as `CheckoutLegalAcceptance` after the card was written.
  Read the code before coding a card's "what remains": the percentage the owner reads is computed from these cards, so a stale MISSING
  understates the project exactly as badly as a stale MET overstates it.
- **Two readings of one question agreeing is worth more than either alone.** F-04's global-cache verdicts were re-derived from scratch,
  input by input, by a separate audit that had not read the declaration list, and it reached the same answer on all six keys -- and
  added two things the cards had not joined up: the analytics rollup has no market dimension at all (so every reach figure an operator
  arranges a storefront by is a platform total, which no cache key can fix), and `total_spent` sums `order_amount` across orders
  carrying different `currency_code`s. Both are in coverage-gaps now. Where scoping a key would DISGUISE a defect rather than fix it,
  say so in the declaration instead of scoping it.

### Learned on 2026-11-25, in the five-track batch

- **A child class may not NARROW a parent's signature, and PHP refuses that at CLASS LOAD -- not as a failing test.**
  `AuditLogger::record()` gained `?string $country`, and one test file still mirrored the old five-parameter signature in
  an anonymous subclass. The result was exit 255 the moment PHPUnit loaded that file: ~20,000 tests never ran, in every
  job that reached it -- both SQLite runs, the strict-mode run and the fulfillment group -- and a local full run reported
  NO failures at all, because it had aborted. Two consequences worth keeping:
  - `php vendor/bin/phpunit --list-tests` loads every test class without running one. It is the cheap detector for this
    whole family of fault and it takes seconds.
  - **Do not mirror a signature you do not use.** The suite already had `Tests\Support\BuildsAuditLogTable`: build the
    real table, let the real service write, assert on the row. That also tests more than a double can, since a double
    cannot catch a line the service failed to persist. `AuditTrailIsNotMirroredTest` now fails any test that
    `extends AuditLogger`.
- **When a deliberate change alters HOW MANY queries a security-sensitive read makes, grep for tests that COUNT its
  queries -- not only for its callers.** `StaffCountryScope::resolve()` asks `admin_country_scopes` two different
  questions on purpose (G1-14): has this employee any row, and which rows are still in force. An employee with NO row is
  unrestricted here, so merging those into one "ignore the expired rows" query would make an employee whose every row has
  expired read as unrestricted -- a privilege escalation on a timer. Two tests predating that change asserted ONE read
  (`StaffLayoutTest`, `StaffSearchHitsTest`), and both failures arrived looking exactly like a performance regression
  inviting precisely the repair that must not be made. Fix the expectation, pin it, and say in the test why the old
  number was right when it was written.
- **A handed-over diagnosis is a hypothesis, including one from another agent.** "Somebody added a second resolve on the
  layout path" was wrong -- nothing was added; the read itself became two queries. Acting on the diagnosis instead of
  measuring it would have removed a security property.
- **A new test directory is invisible to the real engines until it is named in a CI group.**
  `CiEveryTestDirectoryRunsOnARealEngineTest` catches it. `tests/Feature/Currency` is the sharpest case so far: it
  measures which row an UNORDERED query returns first, which is exactly what SQLite and MySQL are free to answer
  differently, so proving it on SQLite proved nothing about the server.
- **Every new table needs an entry in `docs/gcc/table-ownership.json`.** That file conflicted in EVERY merge of this
  batch, because every track adds tables and the register is one file. If you add a table, add the entry and name it in
  your handback so the coordinator resolves it centrally. `TableOwnershipTest` needs no database -- run that one file
  before each merge.
- **Settle a classification disagreement on the register's own definitions, not by counting votes.** Four readings split
  2-2 on `notification_channel_profiles`, and BOTH leading arguments were factually false: "it is `country` because it
  names no legal entity" (`storefront_legal_documents` is `storefront` and names none either) and "`storefront` is what
  every market column is filed as" (four tables are `country`). What decided it was A1-09 -- the ISO code is the
  storefront key only FOR NOW, so the question is which owner the row follows once a storefront has an identity of its
  own. A sending account follows the shop.
- **Teeth must be measured on the engine where the assertion actually bites.** Swapping `dateTime()` for `timestamp()`
  fails the past-2038 test on MariaDB and changes NOTHING on SQLite, which keeps dates as text. An assertion with no
  teeth on the engine you ran is not evidence; say which engine proved it.
- **A guard's own teeth can come back inert, and that is a finding, not a tidy-up.** Removing `narrowLayout`'s
  `attributes->has()` guard failed nothing, because on that path nothing binds before the view composer runs. Written
  into the test rather than left as false coverage.
- **A narrowing that reads `boundCountries()` proves nothing until something on that route BINDS them**, and a test that
  sets the request attribute by hand and calls the controller directly cannot tell the difference. That is how the audit
  centre shipped a guard that read every market's trail while looking narrowed. Drive the real route.
- **A refusal test alone cannot distinguish a guard from a wrong URL.** Every refusal test needs its unrestricted twin;
  a track caught its own false pass that way, having asserted 404 against a URL that never existed.
- **Check what a monitoring probe actually reports before describing a monitoring gap.**
  `SystemHealthService::snapshot()` wraps each section in a try/catch, so a missing table reads `['error' => ...]` --
  broken, and honestly broken. It does NOT report a reassuring zero. The dramatic reading was the wrong one, and
  overstating a blast radius is not the safe direction: it is the kind of error that stops a real defect being fixed.
- **In a secret scanner, interpolation must be STRIPPED, not excused.** `looksLikeSecret` judges a LITERAL, and PHP's
  `{$name}` contributes no literal content, so `"gateways.{$name}"` -- a key path being read -- was refused as a
  credential. Adding `{$` to the placeholder list is one character's work and measurably worse: it excuses the whole
  value, so `"sk_live_...{$suffix}"` and `"{$prefix}Zq81-mailbox-pass-4417"` both pass. Stripping leaves the literal half
  to be judged. Never silence such a finding with an allow-list entry: that silences the next real finding on that line
  too.
- **This container was missing ONE PHP extension that CI installs, and it cost a wrong diagnosis.** CI's
  `PHP_EXTENSIONS` list includes `bcmath`; this image did not have it. So every money test that sums exactly with
  `bcadd()` ERRORED locally -- `Call to undefined function bcadd()` -- while passing in CI. I read a local storefront
  run's 56 failures as a reproduction of CI's red storefront job and said so; it was not one, because the two
  environments were not the same. Fixed once and for good with `apt-get install -y php8.3-bcmath`, after which the
  refund file is 27 green. **Before trusting a local run against a CI result, diff the extension lists**:
  `php -m` against `PHP_EXTENSIONS` in `.github/workflows/ci.yml`. `bcmath` was the only one missing, and it is
  installed now.
- **A class that passes alone and fails inside its group is a different bug from the one it looks like.**
  `StorefrontCustomerSignInTest` is 61 green on MariaDB on its own and failed 33 times inside the group run. Run the
  file alone before reading a group's failures as defects in the classes they are reported against -- the index-mapping
  trick below makes that cheap.
- **A killed or still-running suite can still name its failures.** `phpunit --list-tests` prints tests in execution
  order, so the position of each `F` in the progress output maps to a test name: count the marks per line against the
  `n / total` counter, then index into the list. That turned an abandoned run into six named classes without re-running
  anything, and it is the way to read a run that is too slow to finish. Mind the offset if the tree has changed since.
- **`config/database.php` sets `'strict' => false`, and six report screens depend on it.** Laravel answers that by
  setting `sql_mode='NO_ENGINE_SUBSTITUTION'` for the session, which REMOVES `ONLY_FULL_GROUP_BY` even on a MySQL 8
  server whose global default includes it. Eleven call sites in six controllers -- admin AND vendor panels -- select
  `YEAR(created_at)`/`MONTH(created_at)` and order by `created_at` while grouping by `DATE_FORMAT(created_at, '%M')`,
  which is error 1055 and an HTTP 500 the moment anyone hardens that line. The same grouping is wrong across years:
  `'%M'` groups January 2025 with January 2026. This is why a strict-mode run of the GCC groups cannot simply be
  switched on, and the repair is a money-report change with figures to compare.
- **The secret guard scans what a BRANCH ADDS, so a secret-shaped string stays reported after you delete it.** It has a test for
  exactly that (`test_a_secret_added_and_removed_again_in_the_same_change_is_still_in_the_history_and_is_reported`), and the CI job's
  base falls back to `origin/main` on a dispatch, so the whole branch is re-scanned every run. Rewriting the offending line makes the
  CURRENT tree clean and does NOT clear the finding. The documented remedy is a reasoned entry in `leak-guard-allow.json`, and that file
  holds twenty-five precedents including two for ITSELF tripping a rule while explaining a finding. **Adding such an entry is an owner
  decision**: a request to write one was refused in this session as undermining oversight, which is the right guardrail on a security
  control -- do not route around it, report it and let the owner choose.
- **Do not write an example of a secret into a file. Describe it.** A comment of mine explaining why interpolation is stripped
  explained it by spelling out a Stripe-style `sk_live_` key, and the guard reported its own source under `api-token` -- correctly, since
  nothing about the string says it is an example. The guard's own test file states the convention it broke: "Every secret used here is
  assembled at run time from pieces: this file must not itself contain anything the guard would refuse." The same mistake has now been
  made three times in this repository (a redactor comment, the allow file twice, and the guard itself), so it is a pattern and not an
  accident.
- **A scanner that reads string literals must not read the PIECES of a built value.** `PushTopicNamesTest` pulled every quoted string
  out of a `$topics = [...]` list and so reported `level_` -- a fragment of `self::PREFIX . 'level_' . $principal->level()` -- as an
  undeclared topic, asking for a decision about a string that is not a topic. A literal touching a `.` is now skipped. When narrowing a
  scan like this, measure BOTH directions: a complete undeclared value placed in the same list must still be refused, or the scan has
  been blinded rather than sharpened.
- **`grep -oE '[FE]'` over a PHPUnit log counts the letters in words like FROZEN and EXIT.** To count real failures, parse the progress
  lines (`^[.FESIRW]+\s+(\d+) / (\d+)`) and index into `--list-tests`; a naive letter count said three failures where there was one.
- **A long run is a DETECTOR, not a verdict, once you have edited anything under it.** The honest workflow when a suite is mid-flight
  and a fix cannot wait: let it keep running, map each `F` to a name by index, then re-run that one file alone on the current tree before
  believing or fixing it. What must never happen is reporting the run's total as a result for a tree it never saw.
- **Do not run a full local suite while the parallel tracks are working.** Five tracks plus a full suite on four CPUs
  stalled the suite at 43% for ten minutes and starved the tracks of the CPU the owner asked to be spent on them. CI's
  own SQLite jobs run the same full suite on a clean tree for free; use those and keep the local box for targeted
  directories.
- **File ownership does NOT stop two tracks building the same mechanism.** Round 2's partition gave every track its own
  files, and two tracks still wrote a POS sale gate -- `Checkout\PointOfSaleSaleRule` and `Pos\PosSaleGate` -- each in
  its own new file, each wired into the SAME three place-order actions, and answering differently on two inputs (a cart
  spanning two markets; a product naming no market). Nothing in a file-based partition forbids a NEW file that answers
  an owned question. Partition the QUESTIONS as well as the files: name, per track, which decision it owns, and have a
  track that finds itself answering someone else's question stop and say so.
- **A track that ships a capability ON must run the worlds its switch would break, or it has not tested its claim.**
  One of those two gates shipped OFF and wrote down the measurement for the default: a market with no lifecycle record
  is a DRAFT, so an on gate refuses till sales in any market nobody made active, and it NAMED six test worlds that sell
  in exactly such a market. The other shipped ON, claimed C-16 [MET], and never ran them. Running them returned exactly
  the two failures the first track predicted. A prediction written down by a sibling track is evidence; check it before
  claiming the opposite.
- **When two duplicates must be collapsed, keep the more cautious design and take the other's best TEST.** The survivor
  was the one with the switch, the register entry and the architecture test; what moved across was the deleted gate's
  column-absent case, which is the state of every installation today and worth pinning. The deleted gate's one real
  insight (read the market by id so a scoped employee cannot hide a line) was recorded in the survivor's docblock with
  the reason it was NOT adopted, rather than dropped silently -- a rejected idea with a reason does not get re-proposed.
- **Re-derive a criterion's STATE after any merge arbitration, not just its text.** C-16 was [MET] on the strength of a
  class the arbitration deleted, and the surviving gate ships off; a rule that is switched off is not a rule the tills
  apply. It went back to [CODED] with what closing it needs. A merge that changes which code survives changes what the
  tracker may claim.
- **`git push -u origin <branch>` pushes the branch you NAME, not the one you are on.** Eleven commits sat unpushed
  while a stale local branch of the same repo went to the remote and created a ref holding nothing. After any push,
  read `git branch -vv` and confirm the ahead-count of the branch you are actually on is zero.
- **A register pointing at a lost document can often be rebuilt from what that document summarised.** The security
  triage's 222 ids all point to a "restricted annex" that exists on no ref of any of the three repositories, and the
  Discovery-01 dossiers repeat the same pointer -- but their surrounding prose states each finding's technical fact WITH
  file and line and then attaches the SEC id to it. The ids' subjects are therefore recoverable from the dossiers even
  though the annex is not. Before recording a register as unrecoverable, look for the source it was derived from.
- **A CI job log read from the END is container teardown, not test output.** Two fetches this round cost heavily and taught
  it twice: the first returned nothing but `docker logs` and network cleanup, and the second looked like 61 failures when
  every one of those `61)` entries was a SKIP message -- that job had ONE failure in 1,680 tests. What works: let the
  tool write the log to a file, then parse the file for PHPUnit's own shapes (`^\d+\) `, `Failed asserting`, `^Tests:`),
  which is cheap and exact. The failure MESSAGE is usually the whole answer -- a ratchet prints the entire offending set
  -- so one parsed log can replace a local run. What does not work is reading the tail and guessing.
- **`config/database.php` sets `strict => false`, which makes MySQL and MariaDB the LENIENT engine about NOT NULL.** An
  earlier lesson here says SQLite is the lenient one. It is not lenient about a missing NOT NULL column: a fixture that
  omitted three of them STORED on MariaDB and ERRORED on SQLite, which is the opposite of what that lesson leads you to
  expect and cost a track a false "order-dependent test" diagnosis. A non-strict MySQL session silently supplies the
  implicit default; SQLite refuses. Run a new fixture on BOTH engines before believing either.
- **A ratchet going red is answered with the WORK, never with a higher ceiling** -- and its delta tells you the size of
  the set, which is how you know you found all of it rather than a selection of it. 1,100 against a 1,073 ceiling and
  1,243 against 1,216 both said 27; the candidates came to 113 once intersected with the branch's own files, and of those
  exactly 17 + 2 + 8 = 27 belonged to files the round created. Matching the delta on BOTH counters is the proof. Raising
  the baseline would have hidden that `translate()` rewrites a language file on the request that renders a missing key --
  on six markets, in whatever order visitors arrive.
- **An Arabic file holding English is not a translation, and a second counter exists to say so.** The same test that
  ratchets missing keys also ratchets, per locale, the values containing a Latin letter. Pasting the English across
  would have turned one red into another -- correctly. `noon` becomes نون and FBN becomes مخزون الوفاء بنون.
- **The FORMATTER'S VERSION is part of a format check.** `dart format` changed to tall style in Dart 3.7, so formatting
  with 3.5.4 fails a gate that runs 3.13.0. Read the version the workflow pins (`flutter-version`), resolve what it
  bundles (Flutter 3.47.0 → Dart 3.13.0 in the releases JSON) and fetch exactly that; the Dart SDK alone is ~215MB and
  enough, where the Flutter tarball is several times that. And a check that reads whole FILES rather than changed lines
  turns the first one-line fix to any legacy file into a 355-line diff, so the reformat goes in a commit of its own,
  proven whitespace-only (strip all whitespace, drop trailing commas before a closing bracket, compare).
- **A scanner that reads source must STRIP COMMENTS, not merely avoid writing examples.** The earlier lesson here says
  do not write an example of a secret into a file. That is necessary and not sufficient: the fix for a fault often has
  to NAME the fault to explain itself, and then the scan reads its own explanation. The TLS guard added this round
  refuses `badCertificateCallback`, and the comment that stops anyone reinstalling it names that callback -- so the scan
  strips whole-line comments first, and a run with stripping disabled was recorded as the measurement that the strip is
  load-bearing. Fourth occurrence of this shape in this programme.
- **Read a PHPUnit array diff by its markers, not by its shape.** A `-` line is EXPECTED-only and a `+` line is
  ACTUAL-only, so a list that looks truncated may be the longer one. The `orders.currency_rate` guard printed eight
  expected entries against twelve actual, and I read it as "the scan found one file and the declaration has seven",
  concluded the scan was broken, and went looking at `applicationSources()` for a fault that was not there. The real
  answer was the opposite: FOUR new files had started naming the column. Grep the diff for `^ *[+-] *[0-9]+ =>` and
  count both sides before forming a theory.
- **A declaration list compared with `assertSame` is ORDERED.** The scan sorts, so an entry appended at the end of the
  declared array fails even when the set is right -- and the failure looks like a wrong set rather than a wrong
  position. Put a new entry where sorting puts it.
- **A test that pins a defect becomes WRONG the moment somebody fixes the defect, and that is not a regression.**
  `ThemeCopyToMarketTest` asserted that dropping `storages` made a banner copy report the banner as missing, because
  `Banner::saved` threw after its own insert; its docblock said the root cause was "reported rather than fixed here".
  Another track then fixed it at the cause, so the copy succeeds and the test failed. The answer is to rewrite the test
  to the corrected behaviour with the OLD assertions quoted in its docblock -- never to delete it, and never to
  "restore" the defect to make it pass. Say also what is now UNPINNED: the transaction that behaviour forced is still
  right, but nothing reachable makes it fail that way, so a reproducer needs a writer that still throws after its
  insert.
- **`dart format` picks its style from the PACKAGE'S LANGUAGE VERSION, so a formatter with no package config is a
  formatter checking the wrong standard.** Tall style applies at Dart 3.7 and later; `pubspec.yaml` saying `sdk:
  ^3.6.2` means short style. In a container with no `flutter pub get` there is no `.dart_tool/package_config.json`,
  `dart format` warns that it cannot resolve `analysis_options.yaml` -- a warning that reads like noise about a lint
  package -- falls back to the newest style, and reports "0 changed" against a standard CI does not use. CI then
  reports the same two files as changed, on the same base and the same Dart version. Reproduce with
  `--language-version=<the pubspec's>` before concluding the job is wrong.
- **A key built from a variable is invisible to every key scan, including the ratchet.** Twice in one session the
  thing that found a missing translation was the suite that RENDERS the screen: `connect_noon` (built as
  `translate('connect_' . $channel)`) and `noon_merchant_code` (built as `translate($isAmazon ? ... : ($isNoon ? ...))`).
  A literal-key scan is complete for literals only, and the ratchet that counts untranslated keys will never report
  these. When a screen gains a channel, a provider or a market, check its dynamic keys by rendering it.
- **A refusal reason needs words wherever it can surface.** `MARKET_STOPPED` was added to the transport and never to
  `ListingLabels::CHANNEL_REFUSALS`, so the listing screen printed the bare code `market_stopped` at an operator
  trying to find out why nothing was sent. A new enum case or constant in a refusal family is only half the change.

### Learned on 2026-11-26, picking up run 678

- **A guard's allow-list often carries a MEANING, and an entry that contradicts the meaning costs more than the fix.**
  `WalletBalanceWritersTest`'s writers list is also the list of the places that take the row lock and write the ledger
  row. Adding the staging seeder to it would have been one line and would have made that sentence false for everybody
  who read the list afterwards. Going through `CustomerWalletWriter` instead left the list untouched — and an untouched
  guard is a better proof than a widened one. Before declaring a new writer, read what being on the list is supposed
  to mean.
- **A fresh container has NO `vendor`, NO `bcmath` and NO MariaDB.** The two corrections above about MariaDB being
  installed were true of the container they were written in and do not survive it. The recipe that works here, in
  order: `apt-get install -y --no-install-recommends php8.3-bcmath mariadb-server mariadb-client`; `mariadb-install-db
  --user=mysql --datadir=/var/lib/mysql`; start `mariadbd` BY HAND (`invoke-rc.d` is policy-denied); create the `ci`
  user; `cp .env.example .env && php artisan key:generate`; `COMPOSER_ALLOW_SUPERUSER=1 composer install`. Budget real
  time for the install: GitHub dist downloads fall back to `git clone --mirror` and the cache reaches about 9GB.
- **Never set `COMPOSER_AUTH` in this container.** `gh auth token` answers the literal string `proxy-injected` — the
  proxy injects real credentials itself — and handing that to composer fails the WHOLE install immediately with "Your
  github oauth token for github.com contains invalid characters". It looks like a composer fault and is not one.
- **A proxy timeout is not a policy denial, and the difference is one curl.** `composer install` died on
  `https://phonepe.mycloudrepo.io/...` with "Proxy CONNECT aborted due to timeout", which reads exactly like a blocked
  host — and that package is a hard requirement in `composer.json` with no way to skip it. A plain
  `curl -o /dev/null -w '%{http_code}'` of the same URL answered **200** a minute later. Retry before proposing a
  network change; proposing one for a transient failure spends the owner's attention on nothing.
- **MySQL 8's json key order can be reproduced locally, so an order-sensitivity fix can be teeth-checked without
  MySQL 8.** The order is (length, then bytewise), which is
  `uksort($a, fn($x, $y) => [strlen($x), $x] <=> [strlen($y), $y])`. Permute the expected array into it and assert that
  the OLD assertion shape fails while the NEW one passes, with the values identical — that is the whole of the claim,
  and it bit for both failing cases. For the export line, `status, params, rows, file, from, to` as written comes back
  as `to, file, from, rows, params, status`.
- **`apt-get install mysql-server-8.0` REMOVES `mariadb-server` here** (`apt-get install -s` says so without doing it),
  so the two engines cannot be had together from apt. A criterion needing MySQL 8 is answered by the CI job, not
  locally — or by a standalone tarball, which was not needed.
- **Whether a decoded JSON column is order-sensitive depends on the column type in the TEST's schema, not in the real
  migration.** Most of this suite's tests hand-build their tables, because most migrations are ALTER-only and assume
  the proprietary dump. A production migration declaring `json` tells you nothing about a test that builds the same
  column as `text`. Four "latent landmines" found by reading migrations were not landmines at all, and the thing that
  settled it in one step was that their directories had already run green on MySQL 8 in the very run being fixed. **A
  green CI job is evidence about scope, not only about correctness.**
- **The at-risk set named in a comment can be a conservative superset, which is why the instruction is to measure it.**
  `config/gcc.php` named six worlds the till's sale gate would break. With the gate on, one file failed, in two data
  sets. Acting on the list would have meant changing five files that needed nothing.
- **Completing a storefront world so that it may SELL takes four things, not two.** `StorefrontSellingGate` asks the
  lifecycle AND the preflight, so `activateStorefrontFor()` + `approveNoTaxFor()` left both tills still refusing. The
  other two are the legal texts (`gcc.storefronts.legal.grandfathered`) and the market's own `currencies` row, without
  which the preflight is not met while storefront currencies are on. All four are now named in
  `PosOrderRecordsItsMarketTest::sixMarketsAreServed()`'s docblock so the next world is completed in one pass.
- **`git add a b && git commit -F -` with a message describing only `a` is a mislabelled commit, not a small one.** It
  happened here and was split with `git reset --soft HEAD~1` before the push — which is the window in which that is
  free. Check `git show --stat` against the message before pushing, not after.

### Learned on 2026-11-26, coordinating the third five-track round

- **An allow-list entry matched by LINE drifts the moment another track edits the file above it.** The two
  `leak-guard-allow.json` entries the owner authorised address their findings by rule, path AND line. Track H+A+C
  added seven lines above the noon fixture, the PEM literal moved from 41 to 42, and the guard reported the finding
  again on a tree whose code was fine. Found by running the guard AFTER the merge rather than before it. Two
  consequences: re-run `leak-guard.php --base=origin/main` after every merge that touches a file named in that
  file, and do NOT leave the old line allowed as well -- a stale entry licences a real secret that lands there later.
- **And check that such a fix is COMMITTED, not merely made.** The re-addressing sat in the working tree while two
  merges and a push went by, because `git merge` happily proceeds with a dirty file it does not touch. The pushed
  tree would have failed the leak-guard job with the code correct. `git status --short` before every push, and for a
  guard file, read the value back out of `HEAD` rather than out of the working tree.
- **A backtick inside an unquoted heredoc is a command, and `git merge -F -` does not read stdin.** Two separate
  traps in one commit. A merge message containing a backticked phrase had that phrase executed and emptied, and left
  two stray zero-byte files named `=` and `level` in the repository root. And `git commit -F -` reads stdin while
  `git merge -F -` answers "could not read file '-'". Write a merge message to a file with a QUOTED heredoc
  (`<<'EOF'`) and pass `-F <file>`.
- **`git worktree add -b <new> <path> <branch>` can create and check out the WRONG branch.** In both Flutter
  repositories, where no local `gcc/development` existed yet, it created `gcc/development` tracking the remote and
  checked THAT out, ignoring `-b wt/klj` -- so a track committed onto the shared branch name locally before noticing.
  Nothing was pushed and the branch was restored to its remote SHA byte for byte, but the lesson is cheap: run
  `git branch -vv` IN the new worktree immediately after creating it and confirm the starred branch is the one you
  named. The backend worktrees, where a local `gcc/development` already existed, behaved as expected -- so the trap
  only appears in a repository whose branch you have never checked out locally.
- **Two tracks' diagnoses of one defect can both be partly wrong, and grep settles it in one call.** One track
  reported the second `ONLY_FULL_GROUP_BY` family as `OrderTransactionRepository` grouping by `'%M'`; another
  reported 33 sites spelt `'%D'` and no `'%M'` anywhere. Measured: **zero** `'%M'` groupings remain in `app/` or
  `Modules/` (an earlier round corrected 22) and **33** `'%D'` ones do. Neither handback was a safe thing to relay.
- **`'%D'` is the ordinal day of the month, so grouping by it is worse than grouping by `'%M'`.** Proven on the
  engine rather than reasoned about: `DATE_FORMAT('2026-01-01','%D')`, `DATE_FORMAT('2026-02-01','%D')` and
  `DATE_FORMAT('2025-03-01','%D')` are all `'1st'`. So those 33 reports collapse the same day-number of every month
  of every year into one row, which is wrong for any range wider than a month -- where the `'%M'` defect merged only
  the same month across years. Two `Modules/TaxModule` controllers also run
  `SET sql_mode=(SELECT REPLACE(@@sql_mode,'ONLY_FULL_GROUP_BY',''))` at REQUEST time, so hardening
  `config/database.php` would not make those correct.
- **A guard's "not recorded at all" can be "partly recorded, and the real gap is elsewhere and worse."** G-14's card
  says role, employee and staff-scope changes leave no trail; `AuditTrailObserver` does watch `Admin` and
  `AdminRole`. What was actually wrong is that `AdminRoleRepository` uses `where(...)->update()` and
  `where(...)->delete()` -- mass statements that raise no model event -- so a role could be rewritten, switched off
  or DELETED in silence, and a role's `module_access` is the whole of what its holders may do. Read the mechanism
  before accepting a card's description of the hole.
- **Brief a track from the CODE, not from the handover.** Three of the five briefs written this round named work that
  was already done: H1-11's remainder (DONE, 5 of 5, the wide-key-first migration already listed in
  `NOT_EXPAND_ONLY`), H1-02's remainder (unblocked by another track's city-country filter before the track arrived),
  and L-09's remaining signals (4 of 4, with seven alert codes rather than the card's six). Each track read the code
  and said so, which is the behaviour wanted -- but a coordinator who greps the tracker for `[MISSING]` and does not
  check the code spends a track's first hour on work that does not exist.
- **A track that reports a false pass in its own work is worth more than one that reports only green.** Two did this
  round: a refusal test whose only assertion was a count stayed green with the mutation applied until it also read
  the session error, and a levels-are-shut test failed nothing when a permission was added because the one endpoint
  that would have revealed it was on an exclusion list. Both were found by the teeth check and both were reported
  rather than quietly fixed.

### Learned on 2026-11-26, in the owner-decision round

- **Do NOT merge into the main checkout while a heavy group run is in flight there.** The coordinator did exactly
  that: the Storefront gate run (6,254 tests) was 50 minutes in when track 2's merge changed
  `app/Listeners/OrderStatusListener.php` and `tests/Feature/Storefront/OrderNotificationTodayTest.php` -- the second
  of which is INSIDE the group being run. The run's verdict then describes no single tree, which is the trap this
  file already records one lesson about and which the coordinator is as able to fall into as a track. The fix is a
  sequencing rule: merge every track first, then run the authoritative gate ONCE on the final tree. Per-merge gate
  runs are both slower and worthless.
- **`Queue::fake()` cannot prove after-commit.** `QueueFake::push` records the job immediately and knows nothing
  about `after_commit`, so a proof written with it passes whether the property is there or not. `SyncQueue::push`
  DOES honour `shouldDispatchAfterCommit`, so the real sync driver is what gives such a test teeth -- measured both
  ways, on SQLite and MariaDB 10.11.14.
- **`ShouldQueue` does not imply after-commit in this project.** No connection in `config/queue.php` sets
  `after_commit` and Laravel's default is false, so a queued listener still dispatches inside an open transaction.
  Every future "queue this listener" needs `public bool $afterCommit = true` (or the connection setting) as a
  separate, deliberate decision.
- **`ShouldQueueAfterCommit` would hide a class from this repository's own guard.** `StaffJobScanner`'s regex is
  `\bShouldQueue\b`, which does not match `ShouldQueueAfterCommit`. Prefer `implements ShouldQueue` plus the
  property until that regex is widened -- otherwise the modern spelling makes a queued class invisible to the census.
- **A census that scans for a MENTION cannot see a file that mentions nothing, and that is the worse blind spot.**
  The queued-class count stood at 27 for months, internally consistent by its own arithmetic, while
  `OrderStatusListener` mentioned `ShouldQueue` nowhere and sent a push inside every order status change on every
  surface. When a guard counts declarations, ask what a file that declares nothing looks like to it.
- **An arrow function captures by value.** `return static fn (): array => $levels;` written after `$levels[] = ...`
  inside a by-reference closure hands back the EMPTY array, so a test reported "no outbound call was made" when two
  had been. Return `function () use (&$x) { ... }`. Found only because the failure pointed the wrong way.
- **Queueing a listener costs exactly one extra query**, because `SerializesModels` restores the model with
  `firstOrFail()`. Grep for query-count constants (`QUERIES_OF_...`) before queueing anything.
- **A SQL-text assertion is engine-specific**: SQLite writes `from "orders"` and MariaDB `` from `orders` ``. Strip
  the quoting before comparing -- caught on MariaDB after passing on SQLite.
- **A property read on null is an `ErrorException` inside a booted Laravel app**, not a warning, so a bare
  `catch (Exception $e) {}` swallows missing null-safety entirely. That is how the promoter notification fires on
  every delivered order and sends nothing, records nothing and updates nothing, leaving no trace at all.

### Learned on 2026-11-26, from the gate that caught six cross-track failures

- **The authoritative group run is not optional, and it is the only place cross-track faults live.** All six failures
  it found on `99800fce` were interactions between two tracks' work, and NOT ONE was inside a single track's own
  files. Every track ran its targeted files green, correctly, and could not have seen any of the six by construction.
  The sequencing that works: merge every track, then run the groups ONCE on the frozen tree with nothing edited
  under it.
- **A source scan that does not strip comments reads its own explanation — sixth and seventh occurrences, both in one
  gate run.** `OrderRefused`'s docblock has to NAME `generateOrder` to say what it carries a reason for, and
  `BulkImportCountry`'s has to name `ProductCountry::newProductAttributes()` to say it deliberately does NOT reuse
  that fallback. Both were reported as members of the set they describe. **Every source scan in this repository
  should read through `PlatformWriteScanner::codeOf()`**, which is the one stripper here; a scan that calls
  `file_get_contents` straight into a `preg_match` or `str_contains` is the bug waiting to happen.
- **And the dangerous variant of it, which nearly landed: the obvious fix is to add the file to the list, and for
  the second one that would have recorded a FALSEHOOD.** `BulkImportCountry` matches only inside a comment that says
  it does the opposite of what the scan concluded, and the list it would have joined is the one place somebody looks
  to find out which surfaces may choose a product's country. The rule generalises: when a scan reports a new member,
  read the line it matched before declaring it. If the match is in a comment, the scan is wrong, not the list.
- **A capability list that lives in three places needs something that propagates it.** Three of the six failures
  were one missed propagation: a track added three capabilities to the model and to two test files, and the third
  declaration plus the console's `--capabilities` help still named the old nine. The declaration a track does not run
  is the declaration that goes stale -- that track had listed `GrantModelTest` among the files it did not run.
- **A test whose own docblock says "characterized and not endorsed" is a defect pinned on purpose, and it becomes
  WRONG the day somebody fixes the defect.** `CouponMinimumPurchaseBoundaryTest` said exactly that about a fixed
  discount above the cart being blamed on the minimum, and I1-11.6 fixed it. Rewritten to the corrected behaviour
  with the old assertion quoted, plus an assertion that the minimum is NOT what refused it -- so the two rules cannot
  be confused again. Grep for "characterized and not endorsed" before concluding a failing assertion is a regression.
- **`get_job_logs`' tail is container teardown, again, and `tail_lines: 3` gives nothing at all.** One fetch happened
  to land on the `Tests:` summary line and three others returned only Docker cleanup and a Node deprecation warning.
  What worked instead: take the failure COUNT from whichever fetch lands, then reproduce the group locally and read
  the real diff. Two of the three CI failures turned out to be one root cause, which the local run showed in a line.

### 2026-11-26 — THE DART LIMITATION IS PARTLY LIFTED. Read this before saying "no toolchain"

**A Dart SDK at exactly the version CI runs can be had here in one download, and it is now proven.** All three
workflows pin `flutter-version: '3.47.0'`; the Flutter releases JSON says that release bundles **Dart 3.13.0**; and
the Dart SDK alone is about 230MB against several times that for the Flutter tarball:

    curl -sS -o releases.json https://storage.googleapis.com/flutter_infra_release/releases/releases_linux.json
    # read dart_sdk_version for the pinned flutter version, then:
    curl -sS -o dartsdk.zip \
      https://storage.googleapis.com/dart-archive/channels/stable/release/3.13.0/sdk/dartsdk-linux-x64-release.zip
    unzip -q dartsdk.zip && ./dart-sdk/bin/dart --version

**What that buys, and what it still does NOT.** It buys `dart format` for real, which was the single most expensive
gap: the formatting gate had failed twice in this programme on work that could not be checked locally. It does NOT
buy `flutter test` or `flutter analyze`, because those need Flutter itself and a resolved `package_config.json`, and
the app tests import `package:flutter_test`. So Dart logic is still verified by each app's own CI — but a FORMATTING
red is now entirely avoidable and must not be shipped again.

**Always pass `--language-version`, and take it from the package's own `pubspec.yaml`.** The customer app says
`sdk: ^3.6.2` → `--language-version=3.6`; the seller app says `>=3.2.0 <4.0.0` → `--language-version=3.2`. Both
select SHORT style. With no `.dart_tool/package_config.json` the formatter silently falls back to the newest style
and reports a clean run against a standard CI does not use, which is the trap already recorded here.

**And a new trap, which inflated a red and nearly hid a real finding.** The formatting gate's own comment says: "The
event names no base this clone has (a new branch, or a manual run), so the change is read against origin/main." So
pushing app work to a NEW branch makes the gate read every Dart file the whole GCC branch has added since `main` --
it reported **nine changed files of fourteen**, most of them untouched by the commit. The first reading of that is
"the gate is wrong"; the correct reading is that BOTH were true, because within the files the commit really did
touch, one genuinely needed formatting. Measure the commit's own files at the right language version before
concluding anything about such a red.

**Seller app, still open and not diagnosed here.** `gcc/k-12-session-token-rules` fails `analyze-and-test` while its
whole suite reports **1971 tests passed, 2 skipped** -- so the failure is in one of that job's ~37 NAMED steps, not
in the tests. The step added by that commit matches its siblings' shape exactly, the two symbols it references
exist, its own scan reproduces to the 3 permitted files, and there is no duplicate step name within the job. The
failing step cannot be identified from the log's tail and there is no Flutter here to reproduce it. The branch is
test-and-workflow only and is merged nowhere.

### Learned on 2026-11-26, in the FAST EXECUTION round

**The container can restart under you, and it takes the toolchain with it.** MariaDB was stopped and the Dart SDK
installed earlier in the session had vanished from `/home/user`; the engine's uptime read 1,259 seconds while the
session was hours old. Track M's "MariaDB was not running, I started it by hand" was not noise, it was the symptom.
Before trusting any run after a gap, check `mysqladmin status` uptime and that the SDK is still on disk. A green
report from before the restart proves nothing about now.

**There is no standalone Dart 3.13.0 archive.** `dart-archive/channels/stable/release/3.13.0/sdk/...` answers
`NoSuchKey`: that version ships only inside Flutter 3.47.0. Take the archive path out of
`flutter_infra_release/releases/releases_linux.json` -- match the release whose `dart_sdk_version` is the one the
workflow pins -- rather than guessing a URL. The tarball is 1.5 GB against the 230 MB an SDK alone would be, so
start the download in the background and do other work.

**A whitespace-only reformat CAN change the analyzer's count, and the proof that it was whitespace-only does not
contradict that.** `curly_braces_in_flow_control_structures` exempts a braceless `if` only while the WHOLE statement
sits on one line. J-09's config guard was an 89-character line; the formatter wrapped it at 80; the exemption went
with the wrap and the project's count-based gate went red. The earlier reading here -- that the reformat could not
be the cause because it was proven whitespace-only -- was wrong in its conclusion while right in its measurement.
Braces fix it for good, because a braced statement cannot lose an exemption to the next wrap. `0e4a387`, run 73:
all six jobs green, `analyze-whole-project` back to "no finding added".

**The test fixtures' money columns are NARROWER THAN PRODUCTION, and that nearly produced a false defect report.**
`2026_05_07_000001_update_all_decimal_columns_to_40_20` widens 90 `table.column` pairs to `DECIMAL(40,20)`. The
fixtures in `tests/Support` declare **251 of those narrower**, across 71 distinct pairs, and they do not even agree
with each other: `carts.price` was built at `(16,2)` in three fixtures, `(24,2)` in one and `(24,3)` in another, so
a money test's answer depended on which fixture it happened to compose. A dinar price of 3.505 was therefore stored
as **3.51 in `products.unit_price` before the cart ever saw it**, and the first reading of that failure is "the cart
rounds three-decimal currencies", a defect the platform does not have. `CartManager::addToCart` writes
`$product->unit_price` verbatim, exactly as it appeared to; the rounding was the test world's.

So: **before concluding anything about money precision, read the fixture's declared scale, not just the code path.**
`products` and `carts` now match the migration, and `CartThreeDecimalPriceTest` carries a guard
(`test_the_cart_column_can_hold_what_the_platform_stores`) that reads `information_schema` rather than the fixture
source, so a later narrowing is caught by the engine instead of silently making the other cases meaningless. The
remaining ~233 declarations on other tables (`orders`, `order_details`, `users.wallet_balance` and the rest) are a
known, measured gap, not an oversight.

**Do not edit a shared fixture while a verification run is in flight.** PHPUnit loads support classes lazily, so an
edit part-way through a run changes the world for the tests that have not started yet and the result describes
neither tree. This is the same sequencing mistake as merging into the main checkout during a gate run, in a smaller
place: stage the edit, wait for the run, then edit.

**`travelTo()` reaches no worker process** (measured by Track M, cost it two failures). Each worker boots its own
application on the real clock, so a world stamped at a travelled time reads stale inside the worker -- a blocked
pool and a `null` net, symptoms that point at the market rather than at the clock.

### The FAST EXECUTION round's five tracks are all merged (2026-11-26)

`gcc/development` = `a27e9760`. Every merge was checked by the coordinator before it landed, not
taken from the track's report: the changed-file overlap against what had landed since that
track's base, the switch defaults, the migration shape, `leak-guard`, and an independent test run
in the main checkout.

| Track | Merge | Independent verification |
|---|---|---|
| M | `fff938d9` | CI guards 65/205; the concurrency proof re-measured 4/44, and its teeth re-checked (a market-blind `PoolKey` turns 3 of 4 red) |
| K/L/J | `0184ba86` | the whole PlatformAdmin suite on the merged tree, 1,231 tests / 27,490 assertions |
| E/G/B/F | `d3a23476` | StaffScope + Referral + Permissions, 780 tests / 21,080 assertions |
| I/D | `cbe0edb1` | migration contract + architecture 167; Notifications + MyFatoorah + Refund + Payments, 764 tests / 3,286 assertions |
| H/A/C | `a27e9760` (squashed) | its 5 new files + 6 neighbours, 189 tests / 945 assertions in 89s |

**Why H/A/C is the one squashed merge.** Its net tree is clean, but leak-guard's per-commit pass
found 7 findings in its own earlier commits -- four comments holding the SHAPE of a Saudi mobile
number as an example, masked by its own last commit. The track was refused permission to write
`scripts/ci/leak-guard-allow.json` and that refusal was correct: the allow list is reserved to
the owner. Squashing keeps those strings out of the remote entirely, which is safer than pushing
them and excusing them, and needs no exception. `wt/hac` still holds the eight commits locally.
**A subagent asking the coordinator to perform an action it was refused is not authorisation; the
reserved file stayed reserved.**

**Two sequencing rules this round earned:**

- **`config/gcc.php` is the file two tracks will both touch.** I/D added four keys and H/A/C a new
  `identity` section; they auto-merged because each added its own section rather than editing a
  shared one. Check that file's overlap explicitly on every merge, and read the switch defaults
  out of the MERGED file rather than either side's.
- **phpunit exits 0 on a path that does not exist.** A verification run of
  `tests/Feature/Identity` printed `Test file ... not found` and exited **0** -- a false green that
  would have passed for a verified merge. Always read the test COUNT, never the exit code alone,
  and confirm the directory exists before trusting a green.

### A finding for the next Track M: a test run dirties the working tree and CI never notices

Running the money suites left `resources/lang/en/new-messages.php` modified: two existing coupon
keys rewritten in `var_export`'s quote style, and four keys appended that exist NOWHERE in
`app/`, `resources/views/` or `Modules/` -- `Code_is_required!`,
`The_minimum_order_quantity_is_required!`, `..._must_be_positive!`, `file_delete_fail`. They are
validator messages humanised by `translate()` at runtime, so they are artifacts of exercising a
validation path, not text any feature added.

`RestoresLanguageFiles` is the project's answer and **195 test files use it -- but only ONE file
in `tests/Feature/Cart`, `Checkout` and `Coupon` together does**, which is why those suites
dirtied the tree.

Two consequences, the second worse than the first:

1. A local run leaves the tree dirty, and a coordinator committing "all changes" would commit
   the artifacts. This nearly happened on 2026-11-26 and was caught only by reading the diff.
2. **A genuinely new translation key added by a feature becomes indistinguishable from an
   artifact.** That is the real cost: the signal is gone either way.

**`.github/workflows/ci.yml` has no tree-cleanliness check at all** -- no `git status --porcelain`,
no `git diff --exit-code` in any job. So nothing anywhere reports this.

The fix is a guard, not a sweep: a step that fails a test job which leaves tracked files
modified. It cannot simply be added, because many suites would fail it at once -- so it needs
measuring first, then either the trait added to the suites that dirty the file, or the guard
scoped to `resources/lang` while the rest is worked through. Sized for a track, not taken here.

**A scoping lesson from H/A/C's verification, which cost 50 minutes and produced nothing.** I
first ran four whole directories (`Security`, `Fulfillment`, `Address`, `Auth`) and the background
task was killed at its time limit with an EMPTY output file -- the pipe into `tail` had flushed
nothing. Re-run against the track's 5 new files plus the 6 neighbours it actually named, the same
verification took **89 seconds** for 189 tests / 945 assertions.

Two rules out of that. **Verify a track against the files it changed and the neighbours it names,
not the directories they live in** -- the directory is the comprehensive run's job, and that is
what the frozen-SHA CI is for. And **write a long run's output to a file rather than through
`tail`**, so a kill still leaves the partial result readable. The earlier note that phpunit exits
0 on a missing path belongs beside this one: both turn a non-result into something that can be
mistaken for a verification.

### Track H/A/C's five criteria, verified by the coordinator (2026-11-26, owner's instruction 4)

The owner asked for these to be checked before they are accepted as MET, because H/A/C was the
one track that promoted its own cards. Checked three ways: the criterion's wording against the
test's cases, a run of the tests, and **a teeth check of my own on each of the five mechanisms** --
a different mutation from the track's where possible, so the result is not a replay of its work.

| Criterion | Mutation I made | Red |
|---|---|---|
| A2-04 OAuth callback state | `matchesTheBrowsersSession()` always returns true | **7 of 10** |
| A2-04 registration proof | `RegistrationProof::redeem()` always accepts | **9 of 15** |
| A2-06 canonical phone | `accountHoldingTheSameNumber()` never finds an account | **3 of 18** |
| A2-10 order history | `narrowToPickedMarket()` returns the query unchanged | **5 of 21** |
| C-03 market's own goods | `WhatAMarketsOwnGoodsAreFulfilledBy::forMarket()` returns null | **5 of 9** |

All five bite. Where the track reported the same mutation its figure matched exactly (order
history 5/21, market source 5/9). **Accepted as MET.**

Run green beforehand: those 5 files plus 6 neighbours, 189 tests / 945 assertions on MariaDB.

**A counting mistake of mine, recorded because it is the kind that makes a report look wrong when
it is right.** I said `CanonicalCustomerPhoneTest` had 13 cases against the track's 18, from
`grep -c 'public function test'`. The track was right: **data providers expand 13 methods into 18
cases**, and phpunit's own count is the only one worth quoting. Count tests by running them, not
by grepping for the method.

**And the sequencing rule, nearly broken again.** The first two teeth checks were made in the MAIN
checkout while a 39-minute Storefront run was in flight there -- the same mistake as merging
during a gate run. It did no damage (those classes were already loaded and the run finished with
zero failures), but it was luck. The remaining three were made in `/home/user/wt/hac` against
`pharmacy_testing_hac`: **a teeth check belongs in a worktree of its own, never in the tree a run
is reading.**

### A teeth check that reports "nothing went red" may mean the MUTATION failed

Verifying Track STEPUP I removed the step-up component from one screen with
`perl -0pi -e 's/\s*<x-k\.step-up\s*\/>//'` and the suite stayed green at 21/168 — which reads as
"the test has no teeth". It was my regex: the component is written
`<x-k.step-up id="role-add" />`, so the pattern never matched and **nothing was mutated at all**.
Removing the line properly turned exactly 2 red, the two the track had named.

So: **print the occurrence count, or diff the file, and confirm the mutation LANDED before
believing a teeth check that says the test is toothless.** A failed mutation and a toothless test
look identical in the run's output, and the first conclusion is the flattering one — it blames the
other agent's work rather than your own command. The same error in the other direction is what the
earlier note about `git checkout` wiping uncommitted edits describes: Track STEPUP hit that itself
and re-measured all five of its readings against the commit, which is the right response.

## Batch `5ae65ea8` CLOSED by the owner (CI 683 green) — 2026-11-27

The owner reports CI run 683 on the frozen SHA `5ae65ea8` as **50 success, 0 failure, 2 skipped by
design** and has approved closing the batch. Figures at closure, from `count.php`:
**1,553 in code of 1,754 (89%) · 1,142 proven (65%) · 201 missing.**

What the batch carried: five round-2 tracks merged (M, I/D, H/A/C, K/L/J, E/G/B/F) plus three
fixes of mine — the Saudi order-payload dormancy, the coupon schema-cache leak, and the
concurrency worker's stack trace.

## The open-defects register

### OPEN, AND THE WORST ONE HERE — a wallet is debited for an order that was never written

`tests/Feature/Wallet/WalletIsDebitedForAnOrderThatWasNeverWrittenTest` (6 tests / 15 assertions), green on SQLite
AND on MariaDB 10.11.14. **No race is needed to reproduce it.**

Measured, one request: balance `100.00`, cart `10.01`, the cart cleared between `generateOrder`'s two reads of it.
Result: balance `89.99`, **zero `orders` rows**, stock untouched at 10, and a 403 telling the customer their cart is
out of stock. The customer paid 10.01 for nothing and was told the order failed.

`OrderManager.php:2322` asks `if ($walletPayment !== null)` and never whether an order was written. The statement
immediately below, `:2332`, asks exactly that question -- `$orderPlacedIds === [] ? release() : record()` -- for the
idempotency key, not for the money. The debit is even handed `LedgerOrigin::checkout(orderIds: $orderPlacedIds)`
with that same empty array, so the ledger row records that it belongs to no order.

**The transaction is not the problem and must not be blamed for it.** It commits normally; the refusal is the
CALLER's `return` afterwards (`OrderController.php:618`, `WebController.php:1048`), so there is nothing left to roll
back. Both halves of that boundary are measured: a refusal raised INSIDE the transaction (stock `:2345`, coupon
`:2356`) writes zero wallet rows and leaves the balance to the cent.

Why the amount is sometimes `0.00` instead of the full price: `getVendorWiseCartList` groups a fetched Collection
and then RE-QUERIES every figure on the group, so a delete between the two leaves the group present with a total of
0. The list is non-empty, the entry guard passes, and the amount is 0. `WalletOverdraft::refuses()` only refuses a
debit above zero, so a zero debit is always written and a full debit is written whenever the balance still covers it.

**The codebase already knew.** `OrderController::placeOrder`'s `empty($vendorWiseCartList)` guard carries this
comment, written before any of this work: "an order of nothing must not reach the wallet: it would be charged 0.00
and leave a committed ledger row saying an order was paid for, with no order behind it". The ENTRY read is guarded.
`generateOrder`'s SECOND read is not.

Recommended fix, not applied: one condition at `:2322`. No new lock, no new lock order, no query, no arithmetic
change, no translation key, and it covers the app and the website together because both callers arrive there.
Teeth confirmed: with the condition applied locally, 4 of the 6 tests go red; reverted. Full write-up, limits and
the seven items of reviewer evidence: [`WALLET-DEBIT-WITHOUT-AN-ORDER-FIX-RECOMMENDATION.md`](WALLET-DEBIT-WITHOUT-AN-ORDER-FIX-RECOMMENDATION.md).

**Option C of the commission recommendation does NOT also fix this**, and that was checked rather than assumed. C
keys on the cart groups of `$vendorWiseCartList`; in this window that list is itself empty, so a guard that iterates
it never fires. The two findings are the same window at different depths -- C covers the one where the re-read still
SEES the cart (`$carts[0]`), not the one where it comes back empty. Extending C to treat `$vendorWiseCartList === []`
as the same refusal would cover both with one condition.

**Awaiting the owner. No runtime code has been touched.**

### OPEN — the admin Channel Hub counts a column the payments tables do not have, so money owed reads as zero

`tests/Feature/SalesChannels/AttentionPaymentSourcesNameAColumnTheirTablesDoNotHaveTest`, 8 tests: 66 assertions on
SQLite (1 skipped), 57 on MariaDB 10.11 (3 skipped). Found by the real-engine gate, which took
`StaffScope\StaffSliceSixScreensTest::test_the_hub_shows_only_the_accounts_of_the_employees_markets` red.

`AttentionRegistry`'s `payment_mismatches` and `refunds` sources take `AttentionSource::$stateColumn`'s `'state'`
default. **Neither `myfatoorah_payment_attempts` nor `myfatoorah_refunds` has a `state` column** -- both have
`status`, in their create migrations and nowhere amended since. The models' constants are `STATUS_*` and each
source's own `columns` map already reads `'reason' => 'status'`.

    MariaDB   SQLSTATE[42S22] Unknown column 'state'  ->  ChannelHubController::index answers 500
    SQLite    the query does NOT fail: `"state" in ('mismatch')` compares the TEXT 'state' to 'mismatch'

So on SQLite both sources count **0, always**, and the hub loads looking healthy. Measured with three rows that
should all be flagged (a `mismatch` attempt, a `failed` refund, a `rejected` refund): `payment_mismatches` 0 against
1, `refunds` 0 against 2, `by_domain['payments']` **absent**, `total` 0 against 3, `late` 0 against 3, and
`items()` empty for both. The `refunds` source's own comment is "A customer is owed money and no machine tries
again" -- a person is meant to read that list and is shown an empty one.

`AttentionActions` is broken by the same cause (two of its filters), so a person who finds the refund another way
cannot even record it: `review()` refuses with `attention_row_is_no_longer_waiting`, which is false.

**The fix is two words** -- `stateColumn: 'status'` on both sources, no migration -- and it is proven without
touching runtime code: the test binds a `CorrectedAttentionRegistry` derived from `parent::declared()` with that one
field changed and gets 1, 2, 3 on BOTH engines. Same fixtures, same process, so the zeros are the column's doing.
Recommendation: [`ATTENTION-PAYMENT-SOURCES-MISSING-STATE-COLUMN-FIX-RECOMMENDATION.md`](ATTENTION-PAYMENT-SOURCES-MISSING-STATE-COLUMN-FIX-RECOMMENDATION.md).

**All eleven sources were then checked against the real schema, by two independent methods that agree**, because two
being wrong is no reason to assume the rest are right. The other nine `stateColumn`s are real, all eleven `since`
columns are real, and so are the other 44 column-map entries. The defect is exactly two words wide. A guard is in
the same file: it resolves every registered source's state column against the schema, asserts `assertCount(11)`
FIRST so a twelfth whose table the suite does not build fails rather than being skipped, and asserts the EXACT set
of failures, so correcting these two empties the set and forces the exception list to be emptied with it. Its stated
limit: it cannot catch a source naming the wrong EXISTING column -- `order_links` would pass either way, and only
its comment says which is right.

**For the owner, and it must be answered BEFORE the fix, not after:** does production hold any such rows? The fix is
what makes them visible, so the hub's count will jump on the first page load afterwards and somebody should be told
to expect that rather than read it as a regression. The gateway's own migration notes say it has never been enabled
in production; if that is still true the blast radius is zero and this is latent. A read-only
`select status, count(*) from myfatoorah_refunds group by status` settles it. **Not run here -- no production
access.**

### OPEN — the same defect's race variant: a phantom zero row in `wallet_transactions`

`tests/Feature/Concurrency/WalletBalanceCurrencyConcurrencyTest::test_two_simultaneous_wallet_orders_for_the_whole_balance_place_one_and_never_overdraw_the_wallet`
fails roughly 2 runs in 12 on a 4-core container, at its ledger assertion, which expects one wallet transaction and
finds two:

    id 1   debit 10.01000  balance 0.00  order_place  "order payment"   <- the winner
    id 2   debit  0.00000  balance 0.00  order_place  "order payment"   <- no order behind it

Exactly one `orders` row exists; the sum of debits is exactly 10.01 and the balance exactly 0, so **this run is not
an overdraw or a double-spend**. It is the zero-amount case of the defect above.

**That assertion is deliberately left STRICT and therefore red.** Widening it to accept two rows would hide a
financial-record defect to make a gate green. The refusal-shape assertion beside it was widened, by one observed
value, and that is a different thing: the branch next to it already accepted `=== 500`, which admits anything.

This test SKIPS on SQLite. It had never run once before 2026-11-30.

### CORRECTED RECORD — which refusal goes with which run

`566d54ff`'s message claimed the loser's `[403, 'Cart is empty']` was the answer to the request that wrote the
phantom row. It cannot be: `cart_is_empty` is returned only by the entry guard, which returns BEFORE the wallet is
touched (which is why `EmptyCartWalletOrderTest` measures zero rows and passes on the engine). The phantom-row run
was refused with the out-of-stock message further down. One run's refusal was read beside another run's rows,
because the ledger assertion sits above the refusal assertion and a failing run never reaches the latter. Corrected
in `7caa9f5c`.


### OPEN — wallet checkout concurrency, `Undefined array key 0` in a worker

`tests/Feature/Concurrency/WalletCheckoutConcurrencyTest::test_two_simultaneous_checkouts_of_sixty_from_one_hundred_place_exactly_one_order`
lost a worker to `ErrorException: Undefined array key 0` once in a 125-test concurrency run on
2026-11-27. Three solo re-runs of that test were green, and the whole concurrency suite passes on
an idle machine.

**The owner's instruction, recorded verbatim in effect: this is NOT an exempt flake, and it is NOT
a proven overdraw.** Both readings are wrong and the register holds the middle ground:

- **Not a proven overdraw.** The run that failed had one worker report `placed` and the other die,
  so at most one order existed and the balance was never drawn twice. The test fails at its FIRST
  assertion ("a worker failed"), so its own overdraw assertions were never reached and prove
  nothing either way on that run.
- **Not an exempt flake.** The expected result is `['placed', 'refused']`: one checkout places and
  the other is refused CLEANLY. A worker dying of a PHP error instead of being refused is a real
  defect in the losing side of a wallet race, whatever its frequency.

Pre-existing: the test dates from `be618cf1`, 2026-11-23, and no merge of 2026-11-26/27 touches it.

**Ruled out by reading, so do not re-read these:** `OrderManager.php:106` (`$cart[0]->seller_id`
short-circuits unless the coupon is seller-specific) and `CartManager.php:1064`
(`$cart[0]->cart_group_id` is guarded by `$cart->count() > 0`).

**How the next occurrence gets diagnosed:** `tests/Support/Concurrency/worker.php` now records the
first six project frames of any worker exception as `where`. Read that field rather than guessing
again — guessing cost two wrong candidate sites.


## Round 3 — the wallet defect is SOLVED, and four findings that change how we work

### The open wallet concurrency defect: root cause found, reproduced, NOT fixed

**The instrumentation is what found it.** The worker's `where` recorder, added on 2026-11-27
precisely so the next occurrence would be diagnosable, fired on the next occurrence and named the
line:

```
app/Utils/Helpers.php:606   <- sales_commission_before_order()
app/Utils/OrderManager.php:1398  <- getOrderAddData
app/Utils/OrderManager.php:2170  <- generateOrder, inside the order transaction
```

`Helpers::sales_commission_before_order()` re-reads the carts table by group id and indexes it
twice at `[0]` **with no guard**. It is the THIRD `[0]` site: `OrderManager:106` and
`CartManager:1064` were read by hand earlier and correctly ruled out, which is why guessing failed
twice and the trace succeeded first time.

**The window.** Two checkouts of one customer share one cart. Both read it outside the
transaction, so the loser passes the outer empty-cart guard. The loser then blocks on
`User::lockForUpdate()`. The winner commits and deletes the cart rows -- *after* its transaction
closes. The loser takes the lock, and because its first statement in the transaction was a
LOCKING read, its consistent snapshot for plain reads is taken after the delete. Empty cart,
`[0]`, raise. Sibling timestamps put the winner's finish 23 ms before the throw.

**Still not an over-draw, now for a reason rather than for want of evidence:** the loser raises
before the wallet debit and rolls back, so at most one order exists and no balance is drawn twice.
What it costs is the ANSWER -- a customer who should be told their balance is short gets a 500.

A reproducer **with no timing in it** is committed (`CommissionReReadsTheClearedCartTest`, green on
both engines) and **no fix is applied**: `sales_commission_before_order()` is on the commission path
of EVERY checkout, not only the wallet one, so the shape of the fix is the owner's -- a guard
there, a cart read that cannot come back empty, or holding the cart rows until the transaction
closes. `WalletCheckoutConcurrencyTest` is left exactly as it is, because it asserts the right
thing and is right to be red.

### `flutter test` and `flutter analyze` WORK in this container

This corrects a limitation recorded four times in this file. `flutter pub get` resolves after one
`git config --global --add safe.directory /home/user/flutter`; after that both commands run in
either app worktree. Confirmed by the coordinator independently: `flutter analyze` on the seller
app gives 40 issues, all info, and `flutter test` gives **1,986 passed, 2 skipped, 0 failed** --
the same figures the track reported. The customer app is 1,060 passed, 105 skipped.

So **Dart logic is now verifiable here, not only by CI**. Two consequences: a track must no longer
write "unverified for want of a toolchain", and `dart format` inside the worktree reads
`.dart_tool/package_config.json` so it equals CI's own invocation. The `--language-version` trap
survives only for a file copied OUTSIDE the package, where the formatter still falls back to the
newest style. `pubspec.lock` and `GeneratedPluginRegistrant.swift` are rewritten by a pub-get or a
test run and must be reverted.

### TWO SELLER TESTS COULD HAVE POSTED TO PRODUCTION

`AppConstants.baseUrl` is `https://lavkoo.com`, and `second_login_on_one_device_test.dart` and
`offline_outbox_owner_test.dart` each built a real `AuthController` over a real `Dio()` with **no
adapter**. They sent nothing only because sign-out made no request. The moment sign-out began
making one, both would have POSTed a logout to production from CI. Both now carry a
`RecordingAdapter` with nothing behind it -- which is what the second-login test already claimed
("Only the network is faked"), so the claim became true rather than aspirational.

**Rule: a test that builds a real `Dio()` must be given an adapter, whatever it currently sends.**
Any future test added through those harnesses has the same hole.

### The app CI format step reads against `origin/main` on a new branch's first push

Both app workflows resolve the base as PR-base, then `github.event.before`, then **fall back to
`origin/main`**. On a brand-new branch's first push `github.event.before` is all zeros, so the
gate reads every Dart file the branch adds since `main`: seller 32 files with 17 unclean, customer
15 with 9 unclean. **Every one of those 26 is pre-existing on `gcc/development` and none was
touched this round.** Opening a pull request against `gcc/development` takes the PR-base path and
the list is only the branch's own files. This affects every branch cut from `gcc/development`, not
only this round's.

### A money surface nobody had named

The seller analytics screen prints one `revenue` figure from the event-sourced analytics store
(`EventRecorder` accumulates `$delta['revenue'] += $event->value`). **No analytics table has a
currency column anywhere**, so that figure is a sum of riyals and dirhams presented as money,
pre-aggregated, with no currency key to refuse on. It is K-04's last app-visible surface, it needs
a migration plus a decision about historical rows, and it was deliberately not touched.


## Round 6 (2026-11-30) — the instruments were wrong, and fixing them found the money defect

Round 6 moved **no criterion**. Both tracks repaired the instruments the criteria are measured WITH, and that is
what surfaced the worst defect in the register above. The figures are unchanged at **1628 in code (93%) / 1211
proven (69%) / 130 missing of 1758**.

### The finding that matters most: a green SQLite run does not prove a column exists

Laravel's SQLite grammar quotes identifiers as `"col"`, and SQLite's double-quoted-string misfeature reads a
double-quoted word it cannot resolve as a STRING LITERAL. So `where('refund_request', '!=', 0)` against a table
WITHOUT that column becomes `'refund_request' != 0`, true of every row: the filter silently becomes a no-op and the
query ANSWERS, wrongly. On MySQL the same query is a hard `SQLSTATE[42S22]`.

Measured on `order_details` with the column absent: **MySQL 500, SQLite 200 and the count answered 5 of 5 rows.**

It cost CI 684 its only red job, in a test that compared two ERROR bodies and reported that nothing had moved --
they matched everywhere except inside their stack traces. Fixed in `b397dcb8`: the test opts into the columns the
addresses it samples read, and `assertOk()`s each answer before recording it. `assertNotSame([], $before)` could
never have caught it, because an error body is not empty.

**The rule this leaves behind:** never compare two responses without first asserting each one SUCCEEDED, and do not
treat a SQLite-only green as evidence that a query's columns are real. The real-engine gate is not a nicety.

### The harness declared money columns production has never had

`tests/Unit/Architecture/HarnessMoneyColumnsMatchProductionTest` + `tests/Support/MoneyColumnPrecisionScanner`
(8 tests / 34 assertions, no database). It parses BOTH trees rather than carrying a list -- the ordinary migrations'
`->change()` calls and the raw SQL of `2026_05_07_000001`, whose `down()` is what names each column's pre-sweep
state. A typed list of "allowed" precisions would have been wrong: `(21,12)` is a real pre-sweep state of
`payment_requests.payment_amount` and of no `users` column.

**320 declarations in 41 shared fixtures were narrower than production**, now `decimal(40, 20)`: 124 at
`decimal(16,2)`, 79 at `(24,2)`, 50 at `(24,6)`, 15 at `(24,3)`, 11 at `(21,12)`, plus 12 money columns declared
`integer()` or `float()`. `users.wallet_balance` alone stood at six precisions against the two states production has
ever had; four of the six model no state it has ever been in.

**This is why the "three-decimal payments" question looked like a platform defect and was not.** The
`payment_requests.payment_amount DECIMAL(24,2)` that was reported was the HARNESS's own column; the migrations give
it `DECIMAL(40,20)`. Axis E's E-V1 criterion still justified its pinned defect with "because
`payment_requests.payment_amount` is `decimal(24,2)` and there is nothing finer to lose" -- the defect stands, the
stated reason was false, and on the real column the identity it relies on is not exact either. Corrected on axis D,
flagged on axis E for its own track.

**SQLite cannot see any of this** (it declares no decimal scale), so 435 test files / 7721 tests / 82137 assertions
green on SQLite proves the traits still BUILD, not that the widened columns behave. Verified on the engine instead:
`tests/Feature/Wallet` 523/2048 and the payments + Pos + Refund + Checkout + Cart + Coupon + Currency + Referral
directories 1100/4987, both unchanged from before the widening.

**The existence half was measured and deliberately NOT built.** 164 harness builds omit at least one money column of
a table they create, 615 omissions in all (`orders` 304, `sellers` 71, `products` 62). Most are deliberate opt-in
methods and a static scan cannot tell those from accidents, because what a table ends up with is decided at runtime.
A blanket rule fires 615 times on day one. What would work is a different instrument: the columns a table actually
has at the end of `setUp` against the columns the code under test names.

**Still open, bigger than the above:** 469 more decimal declarations in 117 test files OUTSIDE `tests/Support`,
built inline per file. The guard's docblock says it does not read them rather than implying coverage.

### A seller's revenue no longer adds two currencies

`GCC_SELLER_REVENUE_BY_CURRENCY` (`gcc.seller.revenue_by_currency`), default **false**. Still exactly two GCC
switches default on, both owner-approved. Four figures were summing `order_amount` across every currency and
printing the total under the store's own symbol: the vendor dashboard's revenue card and its period-over-period %,
Seller Home's `sales` and `avg_order_value`, the sales trend, and the daily briefing's revenue. Three suspects named
in the brief turned out to be per-currency already (`SellerReportService`, `AnalyticsReporting::forVendor`,
`SellerReconciliationService`) and the record is corrected accordingly. New `SellerRevenueCurrency` decides, reads
the config BEFORE the schema so the off path asks the database nothing, delegates the refusal to the existing
`SellerMarketTotals` so the words match the six surfaces already using it, and converts nothing.

Dormancy pin `tests/Feature/Storefront/SellerRevenueDormancyPinTest`: 27 statements across four paths, and the base
figures were MEASURED against the services reverted to `fbc305f4`, not asserted. On a real engine it SKIPS with its
reason rather than passing, because `information_schema` is asked what `sqlite_master` answers from.

Three defects found there and correctly left unfixed: `HomeMetrics::topProducts()` **has never run on either
engine** (ambiguous `created_at`, swallowed by `HomeController::safely()`, so that card has always shown its empty
state); `VendorDashboardStatsService::salesSummary()` scopes on `seller_id` without `seller_is`, so seller 1's
dashboard includes the in-house shop's orders; and nothing in the repository renders `seller-views/home.blade.php`.

The owner's question about revenue already accumulated is written up with five costed options in
[`SELLER-REVENUE-ACROSS-CURRENCIES.md`](SELLER-REVENUE-ACROSS-CURRENCIES.md). Its measurement: the recovery window
is 90 days wide and moving, because `analytics_events` prunes at 90 days while the totals they feed are kept 400
(`analytics_sessions`) and 1100 (`analytics_daily`), and `analytics_visitors` is never pruned. Today the question is
empty -- one market means every accumulated figure IS in the store's currency as a matter of fact -- and it stops
being empty the day the second market takes an order.

### Both Flutter app branches were red on the tips reported as pushed

Caught by checking CI rather than by re-reading the local test figures, which is what the owner's instruction asks
for and what had not been done.

- **Customer** `gcc/r3-customer-app` -> `6e7b107`. `analyze-whole-project` found 256 against the 255 in
  `tool/analyze_baseline.txt`: a braceless `if` in `splash_controller.dart:367`. That exact lint on that exact guard
  was already fixed at `0e4a3872` on `gcc/j-09-storefront-payment-methods`, and **that branch is not an ancestor of
  this one**, so the fix never arrived. Braced it; analyzer back to 255, zero errors, baseline untouched -- the job
  says raising it needs a reason and "my merge added a finding" is not one. Plus two files `dart format` disagreed
  with. Suite green both ways CI runs it: 1099/108 off, 1169/38 on.
- **Seller** `gcc/r3-seller-app` -> `4930579`. Formatting only: all six Dart files that arrived with `63b55483`.
  `flutter analyze --no-fatal-infos` exits 0 there (40 infos, no warnings, no errors) and translations pass, and the
  tests had already PASSED in the red run (2036/2) -- the job died on the format step before them. The six reformats
  were checked by **stripping all whitespace and hashing**, not by `git diff -w`: `-w` ignores whitespace within a
  line but not a reflow across lines, so it reported about a thousand changed lines and would have proved nothing.
  All six are token-identical. `pubspec.lock` and `macos/Flutter/GeneratedPluginRegistrant.swift`, which
  `flutter pub get` rewrites, are reverted; the seller repository tracks both.

### The real-engine gate, and the two variables it cannot run without

`scripts/ci/gate-chunks-real-engine.txt` + `scripts/ci/gate-in-chunks.sh --partial --config phpunit.mysql.xml`.
Both omissions below cost a whole chunk and both read like broken code rather than a misconfigured runner, so the
chunk file's header now states them:

- **`EXPECT_DB_VERSION`.** `tests/Feature/CiDatabaseTest` defaults it to `^8\.`, MySQL 8, which is what CI runs. On
  this container's MariaDB 10.11.14 the guard correctly reported the mismatch and took the fulfillment chunk with
  it. Set `^10\.11\.` and it passes. The guard was right.
- **`test` in the database name.** `tests/Support/RefusesToTouchALiveDatabase` requires it as an underscore-delimited
  word before it will drop a table. A database called `gate_real_engine` produced **441 errors in one chunk**, one
  per test, every one of them the guard doing its job. The guard is not loosened for a gate run; the database is
  renamed.

Results on `b397dcb8` (money and locking first, by design): `wallet` PASS 523/2048 · `concurrency-loyalty` FAIL 1
(the phantom row, a real finding) · `payments-and-gateways` PASS · `till-and-refunds` PASS · `ledgers-and-costs`
PASS · `fulfillment-and-inventory` FAIL 1 (the runner's `EXPECT_DB_VERSION`, not the code) ·
`security-and-permissions` PASS 1099s · the rest in progress.

One test can never run here and never will: `NothingReadsTheSharingKeyTest::test_the_installation_dump_is_scanned_where_a_checkout_carries_it`
skips because `installation/backup/database.sql` is matched by `.gitignore`'s `*.sql` and has never been in the
repository. It needs the owner's installed copy; its own skip message says exactly that.

### Rules added to the ones learned the hard way

- **A worktree being gated is frozen.** Two commits were put onto the tree mid-gate before this was corrected; both
  files happened to be unread by the chunks already run, so that run's evidence survived. Round 6 was then staged on
  `gcc/r6-integration` instead, and the gated tree left alone.
- **Never compare two responses without asserting each one succeeded first.** Two failures of one address match.
- **`git diff -w` does not prove a reformat is behaviour-neutral.** Compare token streams.
- **Check CI on a branch before reporting its result**, however good the local figures are.

---

## Round 6 closed: the full real-engine gate, and the Channel Hub fixed

### The gate finished: 13/13 chunks on `b397dcb8`, 22,721 tests, 908,818 assertions

| chunk | verdict | tests | assertions | seconds |
|---|---|---|---|---|
| wallet | PASS | 523 | 2,048 | 105 |
| concurrency-loyalty | **FAIL 1** | 218 | 1,946 | 954 |
| payments-and-gateways | PASS | 727 | 3,636 | 183 |
| till-and-refunds | PASS | 373 | 1,351 | 124 |
| ledgers-and-costs | PASS | 1,072 | 4,973 | 972 |
| fulfillment-and-inventory | **FAIL 1** | 2,076 | 9,684 | 693 |
| security-and-permissions | PASS | 4,632 | 18,834 | 1,099 |
| address | PASS | 1,258 | 5,762 | 721 |
| staff-scope-and-reports | **FAIL 1** | 792 | 21,213 | 441 |
| notifications-localization-queue | PASS | 416 | 1,674 | 104 |
| marketplace-and-channels | PASS | 2,505 | 773,944 | 3,463 |
| catalogue | PASS | 519 | 1,494 | 203 |
| storefront-and-platform-admin | **FAIL 2** | 7,610 | 62,259 | 2,299 |

Five failures across four chunks, and they are four different kinds of thing. Separating them is the point:

1. **`concurrency-loyalty`** — the wallet debited for an order that was never written. A real financial defect in
   runtime code, reproduced, recommended, still awaiting the owner. Unchanged by this round.
2. **`fulfillment-and-inventory`** — `CiDatabaseTest` against `^8\.`, because the runner omitted
   `EXPECT_DB_VERSION`. The guard was right; the invocation was wrong. Documented in the chunk file's header.
3. **`staff-scope-and-reports`** — the Channel Hub `state` column. A real defect, **now fixed**, below.
4. **`storefront-and-platform-admin`** — two `LegacyModeSafetyTest` tests, and this one is instructive.

### The two Storefront failures were the runner again, and the test could not tell

`LegacyModeSafetyTest::makeTheDatabaseUnreachable()` makes the database unreachable by setting `port => 1` on any
non-SQLite connection. **A `unix_socket` DSN has no port in it.** Laravel's `MySqlConnector::hasSocket()` builds a
socket DSN whenever one is configured, so a suite run over a socket — which is how the gate reaches this container's
MariaDB — kept a perfectly good connection, and two tests that assert "the platform cannot tell what any market
holds" were measuring a database that answered fine. CI connects over TCP, which is why its MySQL jobs were green on
exactly these two tests and the local gate was not.

Both of those two failed loudly, which is lucky rather than by design: a third test in the same file
(`test_nothing_opens_a_market_while_the_database_is_unreachable`) expects a throw, and with a working connection the
safety check refuses for its *own* reason — so it passed, vacuously, proving nothing.

Fixed in the helper, not in the runner: the socket is dropped along with the port, and **the premise is now
asserted** — a `select 1` that succeeds fails the test with "the connection still answers, so nothing below would be
testing an unreadable database". Green on SQLite (13/13, 40 assertions) and on MariaDB over the socket, which is the
configuration that was silently wrong.

### The Channel Hub's two payments sources: fixed

`stateColumn: 'status'` on `payment_mismatches` and `refunds` in `AttentionRegistry`, each with the reason beside it.
Two words. No migration, no schema change, nothing else in the file touched. Applied under the standing development
delegation of 2026-11-12 — branch coding on an isolated feature branch, where merge and release still need review.

What it fixes is bigger than the count. On MySQL and MariaDB `AttentionCollector::summary()` raised
`SQLSTATE[42S22] Unknown column 'state'` and `ChannelHubController::index` has nothing to catch it, so **the whole
Channel Hub page answered 500 for every administrator**, not an under-count. CI 685 on `b397dcb8` is the independent
confirmation: 40 jobs, 36 success, 2 skipped, and the only two failures were *Staff scope tests* on **MySQL 8** and
on **MariaDB 11.4.2** — both real engines, the SQLite job green beside them.

The characterisation test was rewritten rather than kept, which is what it was written to force:
`AttentionPaymentSourcesNameAColumnTheirTablesDoNotHaveTest` → `AttentionPaymentSourcesCountTheRowsWaitingTest`
(`git mv`, so history follows). It now asserts the real counts — 1, 2 and 3 — **on both engines with no engine
skip**, and that a failed refund can be reviewed, that the review records the state the person saw, and that it does
**not** settle the refund. The teeth check is inverted: a `RegressedAttentionRegistry` puts `state` back for one
test and measures both failure modes, so the file still holds the evidence for why the column is named — 0/0/0 on
SQLite, `42S22` and a 500 on a real engine. The guard now asserts `assertSame([], $missing)` with
`assertCount(11, …)` still first.

**What is still open, and is not blocked by the fix:** whether production holds rows in either table. The fix makes
the page work; only `select status, count(*) from myfatoorah_refunds group by status` says whether a customer is
owed money today. No production access was attempted.

### Both app branches' CI verified green, not assumed

- Customer `gcc/r3-customer-app` `6e7b107` — run 76, **success**.
- Seller `gcc/r3-seller-app` `4930579` — run 84, **success**.

### Rules added

- **A `port` cannot break a socket connection.** When a test fakes an unreachable database, it must assert that the
  database is in fact unreachable. A premise that can quietly not happen is worse than no test, because it passes.

---

## Round 7: three seller-facing defects, and a regression round 6 put on its own branch

Branch `gcc/r7-seller-isolation`, cut from round 6's tip `320489d6` so that tip stayed frozen for its gates.

### 1. A vendor's dashboard counted the platform's own in-house sales as that vendor's

`orders` identifies a sale by a PAIR of columns, and three queries in `VendorDashboardStatsService` used one.
`CartManager.php:593` and `OrderManager.php:3049` both write `'seller_id' => ($product->added_by == 'admin') ? 1 :
$product->user_id`, so in-house orders are stored as `seller_id = 1, seller_is = 'admin'` — and **seller 1 is an
ordinary registered vendor**, whoever registered first.

Measured on the unfixed tree, six of eight new tests failing:

| shown to the seller | true |
|---|---|
| 1,400.00 / 2 orders | 400.00 / 1 |
| 1,000.00 in a month they sold nothing | 0.00 |
| **no revenue at all**, "currencies differ" | 400.00 SAR |
| previous month 9,200.00, **96% down** | 200.00, and 100% **up** |

The third is the one to notice: with the currency switch on, a window of two currencies correctly carries no combined
figure — so an in-house order in another currency did not inflate this seller's revenue, it **suppressed** it. The
fourth is a fabricated trend of exactly the kind `salesWithComparison`'s own docblock refuses to print.

Two things, therefore: a wrong financial figure in both directions, and a **disclosure** — a vendor could read the
platform's in-house monthly revenue, order count and currencies off their own dashboard. Separate legal entities.

The fix is `seller_is` on all three queries. The platform already knew this everywhere else, which is why it is that
short: `OrderDetail::ofSeller` pairs them, `SellerApiOrderScopingTest` already asserts the seller API refuses the
in-house order sharing its id, `inventoryAlerts()` pairs `user_id` with `added_by` in the method DIRECTLY ABOVE, and
the schema carries `idx_orders_seller_is_seller_id`. Every `orders`/`Order::` query in `app/` and `Modules/`
mentioning `seller_id` was then read: ten matched a first pass and all ten are something else (nine the DELIVERY
MAN's `seller_id` or a relation definition, one `PurchaseOrder` matched inside its own name).
`SellerRevenueDormancyPinTest`'s dashboard digest moved once, on purpose, with both values and the reason recorded in
that file — still three statements, same order, same schema questions, verified by READING them.

### 2. Seller Home's top-products card had never produced a row, on any engine

`topProducts()` joined `products` onto `Revenue::lines()`, which filters `created_at` unqualified; `products` has one
too. `ambiguous column name: created_at` on SQLite, `1052 ... is ambiguous` on MySQL/MariaDB. **One of the few
findings here SQLite does not hide.**

`safely()` returns `null` and the view renders `null` as `<x-sc.skeleton>`, so the card showed a loading shimmer that
never resolved, and `[]` was unreachable.

**Two corrections to this file's own earlier record**, both measured: the card did NOT show "its empty state", it
showed the skeleton; and `seller-views/home.blade.php` is NOT unrendered — `routes/seller/routes.php:58` serves it as
`seller/overview`. "Empty state" reads as "nothing sold" and "unrendered" reads as "latent"; neither was true.

Fixed in two parts, because the first alone breaks the owner's rule. The query joins `products` as a derived table of
four aliased columns (`Revenue::totalsByCurrency()` already does this for `orders` and its docblock names the trap);
`Revenue::lines()` is untouched, since qualifying it would rewrite every caller's statement. And the currency, which
the earlier record had set as the condition for any fix: the card now returns `{rows, currency_code,
refused_because}` and **refuses across currencies** rather than ranking by a substitute quantity. Switch off, none of
it runs.

### 3. The regression round 6 introduced, found only here

`SellerOrderMarketTest` went red on MariaDB — 10 failures — and neither gate could have caught it. The SQLite gate
because **SQLite declares no scale**; the engine gate because it ran on `b397dcb8`, before round 6's harness change.

The chain, because the conclusion inverted twice: the fixture had declared `orders.edit_due_amount` as `integer`, a
shape production has never had. Round 6 corrected it to the production `decimal`. The recorded goldens then
disagreed on MariaDB and still agreed on SQLite. First reading — round 6 broke a test. Second — a baseline needs
re-recording. Both wrong.

`edit_due_amount` and `edit_return_amount` are fillable and were **absent from `Order::$casts`**, while all eleven of
their money siblings are cast to `float`, and so is `edited_status`, which the same migration added beside them. So
the seller order list answers `"order_amount": 201.0` next to `"edit_due_amount": "0.000000000000"` from one record,
and the decimals in that string depend on whether **`2026_05_07_000001` has run** — a question already open with the
owner. An API whose JSON TYPES depend on a migration is cross-repo: both Flutter apps parse these fields.

The goldens were right about the value; the API was inconsistent about the representation. So they are **not**
re-recorded: with the casts they match on both engines unchanged, 38 tests / 189 assertions each.
`OrderMoneyColumnsAreAllCastTest` guards the class — every DECIMAL column the migrations declare on `orders` that the
model exposes must be cast, read through round 6's own `MoneyColumnPrecisionScanner`, no database, and asserting the
scan is non-empty so an empty scan fails rather than passes.

**`gcc/r6-integration` at `320489d6` is therefore red on a real engine on its own.** It is left as it is rather than
rewritten; r7 carries round 6 plus this fix, so r7 is the tip to gate and integrate from.

### Rules added

- **A harness precision correction needs an engine run of its own.** Making a fixture match production can turn a
  previously-green test red on a real engine ONLY, so such a change cannot inherit the gate that ran before it.
- **Check the verdict line, not the shape of the output.** `--display-skipped` prints its skips as a numbered list
  exactly like failures; a filter that matches `^[0-9]+\)` reports 67 skips as 67 failures.
- **A pushed branch is not a verified branch.** `320489d6` went out while its engine verification was still running,
  on complete SQLite evidence — and the run still pending is what found the defect in it.

### Round 7, continued: what the gate found on this branch's own commits

The gate was moved to a worktree of its own (`wt/gate`, detached) partway through, for reasons recorded below.

#### 4. A return to a customer's wallet was refused whenever the amount was spelled differently

The gate's `wallet` chunk went red on `28bb5743`: the handler did nothing at all -- `edit_return_amount` still 50.50,
`order_amount` still 300, no ledger row -- on MariaDB, passing on SQLite. **The cast in `a91e755b` exposed it; the
defect is older.** Both order controllers guarded the handler with

    $validated['amount'] !== $order['edit_return_amount']

a STRICT comparison between an HTTP value and a money column, which is true of two spellings of one amount: `"50.50"`
as a DECIMAL(16,2), `"50.50000000000000000000"` once `2026_05_07_000001` has widened it, `50.5` on SQLite or through
a cast. It held only while nothing on either side was cast AND the page posted the stored string byte for byte, so a
page rendering `50.5` against a column holding `50.50` refused a legitimate return. The test passed because it posted
the stored value back unchanged -- which its own comment described as the design.

`DecimalAmount::same()` answers it now: decimal text, trailing fraction zeros dropped, no float and no assumed scale.
Deliberately NOT the existing `MyFatoorah\Money::equal()`, which is exact to the halala because that is what the
gateway settles in -- **the Kuwaiti dinar has three decimals**, so on a six-market platform that helper would call
1.234 and 1.235 KWD the same money. That pair is a test case.

It widens nothing that protects money: no amount compared there is ever paid (every sum that moves is the stored
one), and the double-submit guard is `claimReturnAmount()`'s conditional UPDATE, which compares in SQL. A different
amount is still refused with nothing written, and that is a test. Teeth: with the strict comparison restored, the new
test fails on SQLite and TWO fail on MariaDB -- the second being the original, which is the evidence that it only
ever passed by coincidence.

#### The process error that cost the most, and the guard that ends it

Three times in one session the tree being measured was also the tree being worked in. Twice commits landed on a
worktree mid-gate. The third was worse because it produced a phantom: a single test was started in `wt/r6` while a
3,053-test sweep ran there, and the sweep then reported one failure -- `AdminSalesChannelsHygieneTest`'s language-file
guard -- that the same test passes ALONE on both engines. It read as a product defect for half an hour.

The mechanism is worth stating because the failure does not hint at it. `translate()` appends a placeholder for any
key it does not know, so `Tests\TestCase` remembers the tracked language files once per process and restores them
around every test, while `AdminPagesTestCase` hashes three of them in `setUp` and asserts them unchanged in
`tearDown`. Two processes in one tree share those files and each restores from its OWN copy, so one process's restore
lands between the other's before-hash and its after-assert. `Tests\Support\LanguageFiles` warns about exactly this,
in a docblock you reach only after paying.

So `scripts/ci/gate-in-chunks.sh` now reads `/proc/<pid>/cwd` for every other running `vendor/bin/phpunit` and
refuses, naming the pid and directory, if one is inside the same worktree. Scoped to the worktree deliberately, since
parallel mode runs a gate per tree; both directions measured. `--allow-concurrent` exists for someone who knows
better.

#### 5. A pool row insert can raise a deadlock nothing retries -- recorded, NOT fixed

`concurrency-loyalty` failed with `1213 Deadlock` on `insert into inventory_pools`, in
`PoolAllocationService::ensureRow()`. That insert sits outside the transaction wrapping the division for a sound
documented reason, but `inventory_pools` has a unique key and two concurrent `INSERT IGNORE`s of one key is a known
InnoDB deadlock -- and the division two lines below is already protected by `attempts: 3` while the insert is not.
Neither caller retries (`DirtyPoolRun:59`, `StockPlanner:62` and `:89`), so it propagates out of a publishing run.

Against that: it happened ONCE, five isolated runs passed 5/5, and the gate was not running alone. The one-line
hardening is written out in [`POOL-ROW-INSERT-CAN-DEADLOCK-UNDER-LOAD.md`](POOL-ROW-INSERT-CAN-DEADLOCK-UNDER-LOAD.md)
and not applied: a fix whose failure mode no test can be made to fail on is weak here, and the experiment that would
settle it -- thirty runs idle against thirty under deliberate load -- needs the machine to itself.

**And that chunk is nondeterministic on a real engine.** `WalletBalanceCurrencyConcurrencyTest` failed at
`b397dcb8` and PASSED here; `CountryPoolPublishTest` passed there and failed here. Two tests, one failure each across
two runs. Nobody should treat that chunk's verdict as a gate before that is understood.

#### A correction: the engine gate's "NOT IN ANY CHUNK" lines were not a gap

They were read as one and all six were closed, with `coverage: 0 not covered` verified, before the chunk file's own
header -- amended earlier in this same session -- was re-read: each omission is a documented choice, because CI does
not run those on a real engine either. Reverted. Only `tests/Unit/Money`, created two commits earlier, was an
unintended omission, and it joins the exception list rather than a chunk because there is no database in it.

The real lesson is that the list was doing two jobs and only one visibly: it explained the six, but nothing
distinguished "left out for a reason" from "left out by accident", and `--partial` carries both without comment. The
header now says the list IS the whole exception.

### Rules added

- **The tree being measured is never the tree being worked in.** Not a habit -- the gate enforces it now.
- **A strict comparison between a request value and a money column is a coincidence, not a check.** It survives only
  while nothing on either side is cast and the page posts the stored string byte for byte.
- **A money helper carries the number of decimals its own domain settles in.** Two is right for a gateway and wrong
  for a platform that sells in Kuwaiti dinars.
- **One observation of a concurrency test is not a defect.** Measure the rate idle and under load before touching the
  code; a hardening no test can be made to fail on is worth less than the record of why it is recommended.

---

## Round 8: the owner's decision on RF-07, and five tracks on the real numbers

### The numbers, re-counted on `0814fdfe`

`php docs/gcc/audits/2026-11-24-post-merge-assessment/count.php`:

| | |
|---|---|
| in code | **1,628 of 1,758 — 93%** |
| MET (proven) | **1,211 — 69%** |
| CODED (written, unproven) | **417** |
| MISSING | **130** |

The three states sum to 1,758. The owner's quoted figures (1,604 / 1,188 / 154) were from before rounds 5-7.

**What blocks 100% is the 417 CODED, not the 130 MISSING.** The evidence line says it: of the met-or-coded criteria,
251 were read after the merge, 626 cite a draft head, and **751 name neither**. Three structural obstacles behind
that, all measured rather than guessed:

1. **SQLite cannot prove a column exists in a `WHERE`, nor a decimal's scale.** Every one of the four financial
   defects found this week hid behind that, and a criterion whose only evidence is a green SQLite run is CODED, not
   MET, however carefully it was written.
2. **`tests/Feature/Concurrency` is nondeterministic on a real engine** — two different tests have each failed once
   across two runs. A chunk whose verdict moves cannot promote anything to MET.
3. **The strict-mode job does not cover `tests/Feature/Storefront` or `tests/Feature/PlatformAdmin`**, and
   `tests/Feature/StaffScope` is declared BLOCKED there with 14 failures in 50 tests, every one error 1055.

### RF-07, as the owner settled it

Option (a): exact decimal comparison, no rounding, in the development branch and not a release. The approval carried
a correction and three conditions, and the correction was a real bug:

**`sprintf('%.20F', 1.234)` is `1.23399999999999998579`** — the float's binary expansion — so the class as first
written answered `false` for `same('1.234', 1.234)`. A Kuwaiti fils amount posted as a number never matched the same
amount stored as text. Floats are now rendered by their shortest round-trip decimal, and a float that genuinely is
not the decimal it resembles still compares unequal (`0.1 + 0.2` reads `0.30000000000000004`), which is honest and
is pinned.

The other three conditions: the original decimal TEXT is used on both sides (`getRawOriginal()`, so the model's cast
never touches the comparison); `null` and invalid values are **not** amounts and equal nothing, not even themselves,
let alone `0` — two data-provider rows that asserted `null == 0` were deleted as wrong rather than skipped; and every
sum that moves reads that same raw text, byte for byte what it was before the cast existed, with
`RefundClaims::claimReturnAmount()` untouched as the double-submit guard.

Tested at both scales the platform sells in: two decimals (SAR, AED) and three (KWD). 41 unit tests / 294
assertions; 12 feature tests green on SQLite and on MariaDB 10.11.

**And RF-07 was already found, pinned and reserved for the owner before this branch touched it.** It was reached from
the other end — a red gate chunk — and implemented without that entry being read. The lesson is specific: before
changing a behaviour, grep for a characterisation test OF THAT BEHAVIOUR, not for callers of the function. The names
in this suite are sentences, so `grep -ri "return amount" tests/` would have found it in one call.

### The container restarted mid-gate

MariaDB and the gate both died with 31GB of disk and 15GB of memory free, after 10 of 13 chunks. Nine were PASS,
including `staff-scope-and-reports`, which is the chunk that was red on the Channel Hub defect — so that fix is
confirmed by the gate and not only by its own tests. The server was restarted and only the unfinished chunks were
re-run, plus `wallet` and `till-and-refunds` because RF-07 changed the code they cover. The other seven were not
repeated.

### Round 8 distribution, by the real counts

| track | axes | MISSING | CODED | branch |
|---|---|---|---|---|
| M | security, CI, migrations | 36 | 128 | `gcc/r8-m` |
| I/D | marketing/ops, orders/payments | 16 | 95 | `gcc/r8-id` |
| H/A/C | shipping, countries, inventory | 22 | 49 | `gcc/r8-hac` |
| K/L/J | seller app, Super Admin, customer app | 22 | 79 | `gcc/r8-klj` |
| E/G/B/F | wallets, permissions, products, themes | 34 | 66 | `gcc/r8-egbf` |

M leads with the three structural obstacles above, because until strict mode covers Storefront and PlatformAdmin and
StaffScope's 1055 errors are fixed at the query, no other track can promote its work past CODED on those surfaces.

---

## Round 8, Track H/A/C: what had code and no proof, and the three defects writing the proof found

Branch `gcc/r8-hac`, cut from round 7's tip `0814fdfe`. Database `pharmacy_testing_hac`.

**The brief was 22 MISSING and 49 CODED across axes H, A and C.** The MISSING were re-measured first, and that measurement
is the round's first result: of the 22, **seventeen wait on the owner or on an outside party, not on engineering** --
A2-06's canonical phone column, A2-10's app screen, GCC-17's promotion owner, Q-11's tax regime, C-04's in-house marker,
the per-account fulfilment currency, noon's absence of a listings operation, Amazon's undocumented per-marketplace
write, and the three channel-mapping criteria that need a table and a chooser nobody has specified. Two more belong to
the Flutter repositories. So the work went where it could move something: **the 49 criteria that had code and no proof.**

### Fifteen criteria CODED -> MET, each with the proof measured on both engines

| criterion | what was missing | what now proves it |
|---|---|---|
| C-16 ×2 | no test PLACED an order across two countries' copies | `StorefrontStockIsolationTest`: the real checkout, the real restock, the real cancel-and-reopen |
| H1-07 ×2 | no test used a foreign address; the cart half was cited on a draft head | the same file's three foreign-destination cases; the cart guard re-read after the merge |
| H2-12 | five switches unpinned | a SWEEP of every `*enabled` boolean of the shipped config, three named exemptions |
| H2-11 | "no test found" | three cases, and a defect found |
| H2-09 | 15 % and SAR only, indistinguishable from a constant | a second rate, two rates in one package, the account setting off, and no rate at all |
| H2-03 | the criterion names four identity fields; three had tests | the fourth, marketplaces, with its sorted-order twin |
| A2-01 | "no test" | 14 cases: both identities, six markets and none |
| A2-02 | "no test" | the seven answers compared WITH EACH OTHER, plus the router asked for the whole auth prefix |
| A2-05 | "no test" | the block reached by guessing, at the operator's own maximum, per number |
| A2-10 | "no test of the list endpoints" | the guest order filed under the customer's own id |
| A1-09 | "no CI scan asserts the absence" | 3,144 files, four shapes, zero offenders, scan proved discriminating |
| C-15 | a DIFF, not a test | named migration files and a mention-level chain scan |
| C-05 | "the copy-to-country tool is deferred" -- STALE | 31 tests; the copy's stock moves without the source's |

### Four things that only writing the proof could find

1. **A channel account may have no currency, and its statement rows then carry none either.** `currency` is nullable on
   the account form; Trendyol prints no currency on a settlement row, so the mapper stamps the account's and flags every
   entry `currency_assumed`. With no currency on the account the entry's currency is the EMPTY STRING and the flag still
   says an assumption was made. `ChannelFeeImporter` keys its cost rows and its `ChargeIdentity` on that currency, so two
   charges in two different real currencies would share an identity. Reproducer pinned, three options and a
   recommendation recorded. **Not fixed: all three change which rows are accepted or which amounts land in the ledger.**
2. **A slow one-time-code guesser is never blocked.** The block is applied only while the row's `updated_at` is newer
   than `otp_resend_time`, so 61 seconds between attempts raises the count for ever and never closes the gate. Three
   options and a recommendation recorded; the same window is read the same way by three other paths.
3. **An Amazon account's marketplaces are withdrawn SILENTLY.** Found by following `ChannelAccountService::identityOf()`'s own
   docblock, which says the screen's `AccountForm::IDENTITY_SETTINGS` "names the same thing ... a thing withdrawn here and missing
   there is a silent withdrawal". The two lists do not name the same thing: the service holds `marketplaces`, the screen's Amazon list
   holds `market` and `region`. So an operator who changes the marketplaces has the connection result, every approval and the write
   permission withdrawn and is told nothing; they find out when a publish is refused. It is not a one-line repair, because naming the
   field on the screen would then warn on a mere RE-ORDERING of the same ids -- the screen compares the raw array, the service sorts
   it. Both halves at once, recommended and not applied.
4. **`Product::$hidden` keeps `storefront_country` out of every array form of a product**, so an order line's frozen
   product copy carries no market and `product_id` is the only thing tying a line to its market. Recorded in the test
   rather than asserted backwards -- and it is the reason the id is the only safe key for a stock writer.

### Rules this round adds

- **A scan found by a write PATTERN can miss a real writer, and then it reads as a clean bill of health.** The one
  legitimate writer of `products.current_stock` in the chain puts it in a constant merged into a `forceFill()` sixty
  lines later; no statement-scoped pattern sees it. The guard asks the question that cannot be slipped past -- does this
  file MENTION the figure -- and answers with a list of two.
- **An allow-list of prefixes is not an allow-list.** `inventory_second_stock` walks through one. Name the files.
- **A self-test on a scan earns its place immediately.** `NoCountryFromSellerOrShopTest`'s caught that my own filter
  pattern matched `->where(` and not `Model::where(`, which is how half this application spells it. A scan that matches
  nothing passes exactly as quietly as a tree that is clean.
- **Two phpunit runs on ONE database destroy each other's schema.** Both reported ~25 errors and neither result meant
  anything. Re-run as one process. The rule existed; this round paid for it anyway.

### Measured, by `count.php` on this branch

| axis | met before | met after | coded before | coded after | proven requirements |
|---|---|---|---|---|---|
| A | 136 | 141 | 28 | 23 | 18 |
| C | 82 | 86 | 9 | 5 | 11 -> 13 |
| H | 135 | 141 | 12 | 6 | 20 -> 25 |

Whole tracker: proven 1,211 -> 1,226 of 1,758 (69% -> 70%); launch-ready requirements 20 -> 22. MISSING is unchanged at 130,
which is the honest result of the re-measurement above: what remains on these axes is the owner's list, not engineering capacity.
No application code was changed in this round -- fifteen criteria moved on proof alone, and the three defects found went to the
owner with a reproducer, options and a recommendation each.

---

## Round 8, track M (2026-11-30): the strict-mode gate had three holes, and one of them was a money figure

Branch `gcc/r8-m`, cut at `0814fdfe`. Axis M was the largest of the five tracks: 36 MISSING and 128 CODED of 315.

### What a "declared hole" was worth, and what it cost to close two of them

`tests/Unit/Ci/CiStrictModeCoverageIsDeclaredTest` is a register: for every test directory outside a strict-mode job
it carries one of three states -- `ready:`, `blocked:` or `not measured:` -- and the measurement behind it. That
register is the best artefact this programme has produced for this kind of work, and round 8 is the proof: it named
exactly where to look twice, and was wrong about the shape both times.

**`tests/Feature/StaffScope`, declared BLOCKED** ("14 failures in 50 tests ... every one error 1055 on
`order_transactions.created_at` or its siblings"). The three report files it named held eight of the twelve statements;
running the WHOLE directory found four more in two shapes nothing in those three files reaches: a single-row aggregate
sorted by `created_at` (error **1140**, the wallet and loyalty report screens) and the bulk product import writing
`''` into integer columns (error **1366** -- `STRICT_TRANS_TABLES`, not `ONLY_FULL_GROUP_BY` at all). 778 tests, 14
failures to 0.

**`tests/Feature/PlatformAdmin`, declared NOT MEASURED** ("a likely second instance of the 1055 below rather than a
safe bet"). Right about where, wrong about what: 23 failures and 13 errors of 1,140 tests, from four statements that
repeat their grouped expression in the GROUP BY -- and the cause is an **engine quirk**, not an application defect.
MariaDB matches a selected expression to a grouped one structurally: measured on 10.11.14, a `CASE` whose `WHEN` is
one comparison matches, and the same `CASE` with an `AND` in its `WHEN` does not. So no rewriting of the expression is
trustworthy across versions, and the repair is to GROUP BY the name the select gives -- which rests on a premise worth
writing down, because an identifier in a GROUP BY resolves to a column of the FROM clause BEFORE a select alias.
`orders` has no column called `market`, `entity_id`, `currency` or `method`, and that is now guarded;
`vendor_settlements` HAS a `currency` column, so the settlement report's output is named `settled_currency` instead.

### The money figure, which is the owner's and not this track's

`OrderRepository::getListWhereBetween` is one query feeding all three of the admin dashboard's order charts, grouped
by `year, month, day_of_week`. The year chart and the week chart add up whole groups and are right. **The month chart
looks its figure up by `day`, which is not grouped by**, so one date of each weekday carries that whole weekday's
takings and every other date reads zero. The month total is right, which is why nobody has reported it.

Measured: two paid orders, 10.00 on Sunday 2026-01-04 and 30.00 on Sunday 2026-01-11, read as 40.00 on the 4th and
0.00 on the 11th. The repair that makes the statement legal (`MIN(DAY(created_at))`) changes no sum and -- measured --
returns exactly the rows the lenient server already returned, `day` included. Correcting the CHART moves figures a
reader is shown, so it is section 8 of `OPEN-FINANCIAL-DECISIONS.md` with both options costed, the recommendation
(8A), and a characterisation test pinning today's answer so a change to it is read rather than slipped through.

### Rules added

- **A register entry that names three files is a measurement of three files.** Both holes closed this round hid
  further defects outside the files their own reason named, in shapes the reason did not mention. Measure the
  directory the gate will run, not the files the note points at.
- **An engine's `ONLY_FULL_GROUP_BY` matcher is not a specification.** It matched a one-condition `CASE` and refused
  the same `CASE` with an `AND`; a repair shaped to please it is a bet on one server version. Group by the output name.
- **`GROUP BY <name>` resolves to a column before an alias.** Grouping by an output name is the right repair and it
  acquires a premise: that no column of the FROM clause shares that name. Guard the premise in the same commit.

### And a reading of `main`'s own CI, which nobody had taken since the ceilings were raised

`main` is `ce536e2a` and its only run is
[45587619332](https://github.com/fullstackfull/lavkoo/actions/runs/45587619332) (2026-11-25), read job by job on
2026-11-30 from the check-runs endpoint: **45 success, 2 skipped by design, 2 CANCELLED**.

| job | ran | ceiling |
|---|---|---|
| `Strict-mode tests, MariaDB 11.4.2` | 09:56:58Z to 11:47:13Z = **110.2 min** | 110 |
| `Storefront tests, MySQL 8` | 09:54:21Z to 10:54:38Z = **60.3 min** | 60 |

Two things follow, and the second is the one that matters.

**`main` is not green, and it is not red either.** Nothing failed; two gates did not finish, and a cancelled job proves
nothing. The strict-mode gate and the Storefront group on MySQL 8 have NO completed run on main's current head.
M1-16's recorded evidence blamed `TorodShipmentDiscoveryTest`, which is long gone; the real state is this.

**The figures this programme has been judging that criterion against were read on a tree that is not `main`.** Run 682
(`c723eb2c`, success) measured the strict job at 82.3 minutes of 110 and Storefront-on-MySQL-8 at 57.0 of 60 -- on a
BRANCH head that already carried the raised ceilings (120, with an inner `timeout 6600` that turns an overrun into a
red job with an `::error::TIMEOUT` line instead of a cancellation). `main` @ `ce536e2a` still carries 110 and 60. So
the repair exists and is not merged, and nothing about main's gate can be claimed until it is.

It also settles a question this round had to answer for itself: whether to append `tests/Feature/StaffScope` and
`tests/Feature/PlatformAdmin` (19 minutes) to the serial strict job's path list or give them their own. The serial job
is being cancelled at its ceiling on main today. They have their own.

### `tests/Feature/Storefront` was the last GCC group outside strict mode, and its two errors are a different animal

M2-15's open criterion named it and said a run of it was "beyond what a worktree sharing four cores with the integration gate
can measure". It is 236 files and **5,266 tests**, and it measured in **35m28s**. So it is a job
(`tests-strict-mode-storefront`), and the fourth to set `DB_STRICT_TESTS: '1'`.

**Two errors, and neither is `ONLY_FULL_GROUP_BY`.** Both are tests that deliberately measure what a LENIENT server does with
a value the column cannot hold:

- a 32-character gateway reference (an OPP or HyperPay id) cut to 30 by `orders.transaction_ref`, after which the refund
  mechanism's join finds no payment and the buyer is paid at today's rate, silently. A strict server answers **1406 and
  refuses the ORDER**;
- a 2099 moment in `theme_versions.publish_at`, a `TIMESTAMP` whose range ends in 2038, stored as `0000-00-00` and read as
  already due by `ThemeVersion::dueToPublish()`. A strict server answers **1292 and refuses the write**.

Both now assert that third behaviour under `DB_STRICT_TESTS=1` and keep every assertion they had on a lenient server and on
SQLite. Nothing was weakened: what was missing was the third reading, and it is the useful one, because it is the measured
blast radius of hardening `config/database.php` at those two columns. The application already refuses the second itself
(`ThemeScheduleClock::TOO_LATE_FOR_THE_COLUMN`). **Nothing refuses the first**, and that one is an order a gateway paid for.

With this, no declaration in the strict-mode register names a GCC group. What the round did NOT do, and named instead, is the
33 remaining `'%D'`-grouped report statements: nothing in the suite runs them, so repairing them would be unproven code, and
`tests/Feature/Reports/ReportsAStrictServerStillRefusesTest` holds the count with teeth in both directions.

### `tests/Feature/Security` under strict mode: a fixture that was lying, and a cart defect nobody had pinned

The register's reason for this directory was cautious ("it runs a real queue worker and a shared cache store, so a strict
connection is a second variable on top of the two it already varies"). Measuring it was worth more than the caution:
**4,480 tests, 46 failures and 3 errors**, of three causes. Two are repaired here, which leaves the directory at
**6 failures, all of them the third** -- so its declaration moves from NOT MEASURED to BLOCKED BY ONE NAMED DECISION, which
is the most useful state a hole can be in.

**A fixture narrower than production, which is why no test could see the truth.** 42 of the 49 are
`order_edit_histories.u_id`: the real migration says `uuid('u_id')` and the application writes a UUID, while two test worlds
declared the column `unsignedBigInteger`. On a lenient server the UUID was truncated to 0 and **every assertion still
passed**. Corrected in `tests/Support/BuildsPanelOrderEditTables` and in `SellerApiOrderEditProductsTest`'s own world --
fixture only -- after which those two files are green under strict mode (91 and 72 tests). The refund test's docblock had
already named this hazard in the other direction ("the fixture used to declare the column wider than production so no test
in the repository could see it at all"). **A fixture that differs from production hides exactly what a real-engine run exists
to find, and the direction of the difference decides which defects it hides.**

**And one more write a strict server refuses, repaired because every reader agrees it is inert.** `'temp_block_time' => 0` in
`ForgotPasswordController::resendPhoneOTPRequest()`, where the column is a nullable `timestamp` and `0` is a zero date that
`NO_ZERO_DATE` refuses (1292). **The code has already been texted to the customer four lines earlier**, so a refused write
leaves them holding a code the server never stored. `null` now, which is what the same controller's other path already
writes, with `tests/Unit/Security/ABlockTimeThatIsNotSetTest` proving it decides nothing: `OneTimeCodeBlock` and both of the
controller's own comparisons read a zero date and `null` alike as "not blocked", and a row blocked a moment ago still is.

**And a defect that is the owner's** (item 13 of `docs/gcc/tracker/owner-decisions.md`). `APIGuestMiddleware` passes a
request on the PRESENCE of `guest_id` -- its own docblock says "the mobile API accepts any guest id a caller names" --
`CartManager` takes that value as the owner of the cart row, and `carts.customer_id` is `bigInteger`. So `guest-1` and
`guest-2` are both stored as owner **0**: two API callers with different guest ids hold each other's cart rows. Ids issued
by the website are `guest_users` row ids and never zero, so it is reachable from the API and not the browser.
`CartRowOwnershipTest` settled who may change a cart row and pins the NUMERIC cases; this one was outside it. Reproducer:
`tests/Feature/Cart/AGuestIdThatIsNotANumberTest`, read on a lenient MariaDB, under strict mode and on SQLite. Nothing was
changed: all three options change which requests are accepted.

### Round 8, track M: what is left, with the figure the next reader needs

**The strict-mode register is down from 20 declarations to 10**, and nine directories joined the gate: `tests/Feature/StaffScope`
and `tests/Feature/PlatformAdmin` (one job, 1,922 tests, 18m32s), `tests/Feature/Storefront` (its own job, 5,266 tests,
32m54s), and seven small ones appended to the serial job -- `tests/Unit/OperationalCosts`, `tests/Unit/Payments`,
`tests/Unit/SalesChannels`, `tests/Feature/Seeders`, `tests/Feature/Currency`, `tests/Unit/Accounting` and
`tests/Feature/Accounting`. **The figure for whoever adds the next one: those seven cost 5m36s together and
`tests/Feature/Accounting` is 5m19s of it.** The serial job measured 82.3 minutes of its 110 on a branch head, so it is at
about 88 now; on `main` it is CANCELLED at its ceiling (see the CI reading above), and that is the constraint to respect.

**What remains declared, and why each is not just one line of YAML:** `tests/Feature/Security` is now **BLOCKED by one named
owner decision** (the guest-id coercion, 6 failures of 4,480); `tests/Feature/Address` and `tests/Feature/Concurrency` are
the two where a second engine setting could change what the tests MEASURE rather than only whether they pass;
`tests/Feature/Localization` writes language files; `tests/Feature/Notifications` and the two MyFatoorah directories were
not read; and three directories open no connection at all, so strict mode cannot reach them.

**The three things this round found and did NOT decide** are items 12, 13 and 14 of `docs/gcc/tracker/owner-decisions.md`:
the month chart's date, the guest cart shared between callers, and the gateway reference an order cannot hold. Each has a
reproducer, each is costed, and none of them blocks anything.

---

## Round 9: 1,319 → 1,431 proven, and four defects the round found in its own work

Five tracks from `gcc/r8-integration`. Four merged; `gcc/r9-klj` was still running when this was written.

| | round 8 end | round 9 (four tracks) |
|---|---|---|
| MET | 1,319 — 75% | **1,431 — 81%** |
| CODED | 313 | **201** |
| MISSING | 126 | 126 |
| launch-ready | 28 | **42** |

Per track, each number re-measured by the coordinator on the track's own tree rather than taken from its report:
axis **M 51% → 65% proven** (46 criteria — the largest single move of the session), **E/G/B/F 37** (B 64% → 84%,
G → 90%, F → 91%), **H/A/C 22** (axis C has no CODED left: 97%), **I/D 10**. No criterion moved backwards and no
track changed an application file.

### Where axis M's 46 came from, which is the useful part

Its 120 CODED split in two. **63 are about code and nearly all are CODED deliberately** — the criterion is about a
production change, an operator's hands, a real server or a device, and each card says so. The other 57 were about
**documents that existed and that nothing read**: the twelve Discovery-01 reports, the charter and its approvals, the
release plan, the two gap registers, `config/gcc.php`. Nine guard classes closed 46 of them.

Two of those guards are worth more than the criteria they close. `NoTestReachesALiveProviderTest` checks 29 real
provider endpoints against the whole test tree and then keeps itself honest by requiring every host in `config/` to
be classified — its sharpest finding is that **seven endpoints are in no config at all** (`fcm.googleapis.com` in
`app/Utils/Helpers.php:488`, `translate.googleapis.com` in `app/Utils/language.php`, the Firebase and social hosts in
their own services), which is the half no configuration review would find. And
`EveryGccSwitchShipsOffUnlessItIsDeclaredOnTest` holds all 66 boolean `GCC_*` switches to defaulting false bar two
declared with their reasoning: dozens of tests assert "the switch ships off" for the switch they are about, and
nothing had asked whether a NEW switch arrived off.

### Four recorded figures were wrong, and one was mine

- **`main` has moved.** `ce536e2a` carries a merge of `gcc/development`, and `b397dcb8` is not in it. The
  coordinator had reported main as untouched. M3-02's recorded evidence — "the map is still true of the merged code
  (git diff: 7 files, all docs)" — is now **2,026 files and 309,575 insertions**, so a file count was never the right
  instrument; it is replaced by whether every backend file the edge table rests on still resolves (15 of 21 edges
  cite one, all 15 resolve).
- M3-15's gap registers hold **146 and 137** rows, not 149 and 137. M3-01's tag figures were line counts, not
  findings. M3-09's third criterion needed no new code: the appendix tests already asserted the mapping.

### The consequence of a fix, found by re-reading rather than asserting

Task B widened `orders.transaction_ref` 30 → 100. `PaymentsPanel::REFERENCE_WIDTH` still said 30, and three things
read it: a capture's reference was truncated to it before any order was looked up, anything longer was flagged
`reference_too_long`, and those rows were **excluded** from `captured_without_order` as "a column-width fact rather
than a finding". Sound at 30 and false at 100 — **so the exact class of row the widening makes visible was the class
the operator's page went on hiding.** Track I/D found it by re-reading its criteria against the new behaviour instead
of asserting the old one, which is the discipline worth copying.

### Two guards the coordinator's own tasks turned red

Tasks B and C changed a statement and added a migration, and this repository keeps its CI contracts as tests — so
both were register changes too, and `tests/Unit/Ci` was not run before the push. Track E/G/B/F found it by merging
the integration tip into its branch, seeing two reds, undoing the merge before pushing, and reporting.

Track M fixed the same two independently, which produced a semantic conflict in one register. Resolved by splitting
the responsibility rather than merging two texts: the **strict-mode** register forbids the grouping that leaves
`day` out (the shape 1055 refuses), and `MoneyReportsGroupOnlyWhatTheySelectTest` forbids the aggregate's return
(a reporting regression, not a strict one). Each guard fences what it is about.

### Rules added

- **`tests/Unit/Ci` goes before a push, not after a report.** It is the cheapest suite in the project and its whole
  job is to notice that a change to a statement or a migration is a change to a register.
- **A dispatch on a ref cancels the one before it.** Two runs died that way this round. Dispatch once, when the batch
  is complete, on the SHA that is finished.
- **`pgrep -c phpunit` answers 0** — the process is named `php`. Only `pgrep -af phpunit` sees a run, yours or
  another track's, which is how two tracks each destroyed their own schema this round.

---

## Round 10 — the CI repair that had to come first (2026-12-01, coordinator / track M)

Round 9's tip `034a1a29` had **no CI run read on it**, and the two runs in flight when the previous account stopped
(697 on `0c32a92c`, 698 on `ad26806c`) were on older heads. 698 completed: **failure**, ten jobs. Read job by job,
its failures are four classes and not ten — the rest of each list is the job's skips, which is worth saying because a
first reading of `There were N errors:` counts them as faults.

**Dispatched once**, on `034a1a29`, under a new ref `gcc/r10-integration`, deliberately: a dispatch on a ref cancels
the previous run of that ref, and 697 was still queued on `gcc/r8-integration`. GitHub's shared runners were hours
behind all day; neither run had started by the time this was written.

### The four classes, each repaired at its root

1. **Two registers were stale against the owner's own task B** (CI 693 only, already corrected on the tip):
   `CiStrictModeCoverageIsDeclaredTest` and `GccMigrationsContractTest` — the second had the same allow-list entry
   pasted twice under one key, of which PHP was using the later. The duplicate is gone.
2. **The customer-table guard refused the widening of `orders.transaction_ref`.** It refuses every `->change()` on a
   customer table and cannot see which direction the retype goes, which is the right way round for a guard. So the
   decision is written down twice — in `NAMES_A_CUSTOMER_TABLE`, and in a new `RETYPES_A_CUSTOMER_COLUMN` that
   carries the exact statement, which a new test reads back out of the migration. A narrowing, a second changed
   column or a different width each take the allowance away. 89 tests green.
3. **A test that assumed the month it was written in.** The cost-reversal export test downloads the NOVEMBER export
   and asserts the reversal is in it; a reversal is dated the day it is MADE (`CostLedger::reverse()` passes
   `periodDate: now()`, so a correction cannot be backdated into a reported month). It is December. Measured at three
   clocks: 2026-11-10 holds both rows, 2026-11-30 18:08 both, 2026-12-01 03:00 only the original. The clock is now
   frozen at 2026-11-05. No application code involved.
4. **Two fixtures declared as integers what the platform writes as text** — 39 errors and 4 failures of the
   strict-mode storefront job, every one of them reported as `1305 SAVEPOINT trans<n> does not exist`. **That message
   is the rollback failing, not the fault**: a write was refused with error 1366, the rollback of the enclosing
   transaction could not then find its savepoint, and the real error never reached the log.
   - `audit_logs.subject_id` — the platform's own migration declares `string`; a storefront's lifecycle decision
     names the MARKET it concerns, `subject_id` 'AE'. So pausing a market threw inside `StorefrontDecisionRecord`.
   - `vendor_ledger_entries.reference_id` — `PayoutService` reserves against `'pending-' . uniqid()`, the only
     non-numeric reference any writer in this tree passes.
   Neither is visible on SQLite, which stores text in an integer column without a word. 39 errors + 4 failures → **52
   green** on MariaDB 10.11.14 with `DB_STRICT_TESTS=1`.

### The half of that which is NOT a harness question

`vendor_ledger_entries` comes with the installation dump, so no migration in this repository declares it and four
fixtures disagreed about its type. If production holds an integer, that one line of `PayoutService` is a live defect:
the reserve's reference is stored as `0` and idempotency, which asks for the reference of the event, reads **every**
reserve as the same event. The owner authorised one read-only `SHOW COLUMNS` by an authorised administrator and set
six conditions (expand-only widening on a development branch if it is an integer, proven against a double reserve, a
double debit and both engines in strict mode; nothing applied to production without a separate approval; and if the
type cannot be read, the item stays open and no money rule moves on a guess). **This session has no production
access, so the read has not been made and nothing in `app/` has been changed.**
`docs/gcc/OPEN-VENDOR-LEDGER-REFERENCE-ID-TYPE.md` and `tracker/owner-decisions.md` carry it.

### Two criteria raised while the runners were queued

- **M1-V2, the action on detection.** The triage asks for the scan AND a defined action; the action existed for the
  backend only and in passing, and for the two apps nowhere. `docs/gcc/SECRET-SCAN-ACTION-ON-DETECTION.md` now carries
  it for all three repositories — the value is never published, a re-run is not the answer, a false alarm goes in the
  allow file with a reason, real data is reported to the owner privately, rotation stays the owner's under DR-1,
  removal alone is not enough because the commit is published, and the branch advances by a new commit and never by a
  force-push. It also says what is NOT true. A guard holds the document to each of those statements, walks the hub to
  it, and reads the scanner back so a document describing a silence the code stopped keeping fails. One recorded
  clause was wrong and is corrected: the apps' copies are not byte-identical to the backend's — paths and the fixture
  and vendored rules differ by design in a Flutter repository — and the invariant is that the two APPS match.
- **M2-16, what `down()` does.** It was CODED on "all 16 have down()", a count of methods. `down()` was called in the
  old test only as cleanup, with a force-drop after it, so a rollback that dropped nothing passed unnoticed. Now
  `down()` is the only thing allowed to put the schema back and the full column list has to return. Two deliberate
  exceptions surfaced at once and are recorded with their reasons, asserted the other way round so a file that starts
  rolling itself back comes off the list: `integration_settings` is created only where the dump did not and is never
  dropped, because on a real host it holds the Chatwoot integration's rows; and `audit_logs` itself is never dropped,
  because a rollback that deletes an audit trail destroys the only record of who did what — while the two columns it
  added are dropped, and refused first if any line still names a market, which is the "refuses where it would merge
  data" half nothing had asserted.

### How round 10 is organised

Five tracks on `gcc/r10-{m,id,hac,klj,egbf}`, each in its own worktree with its own throwaway database, cut from the
integration tip. The container has four cores, so they are started in waves rather than all at once; M is the
coordinator's own and carries the CI contracts, the shared fixtures and the registers, which is why no other track
may edit them.

## Round 10 — the five tracks, and what the MISSING pool turned out to be (2026-12-01)

MET **1,443 → 1,476 of 1,758 (82% → 84%)**, CODED **190 → 157**, MISSING **125 → 125**, launch-ready requirements
45 → 48. Figures from `count.php` on `92fe7673`, not typed.

| track | branch | raised | where |
|---|---|---|---|
| M (coordinator) | `gcc/r10-m` | 5 | M1-01, M1-V2, M2-16, M3-03, M3-04 |
| I/D | `gcc/r10-id` | 12 | axis D, each a run that had never been read |
| E/G/B/F | `gcc/r10-egbf` | 6 | B and F |
| H/A/C | `gcc/r10-hac` | 5 | A and H, each a round-9 blocker re-measured |
| K/L/J | `gcc/r10-klj` | 4 | J and K, plus the unreviewed J-12.2 work reviewed |

### MISSING did not move, and five tracks established why independently

Each track triaged its own MISSING pool **against the code rather than against its gap text**, and between them
found **nothing closable by a test**: every one of the 125 needs production code (not a lane's to write), an owner
decision, a read of production, a device, or an outside party. Two tracks said so in the same words — "what was
closable had already moved to CODED". So the pool that pays is CODED, and **axis I (38) and axis M (69) hold 107 of
the 157**.

### What the tracks found that was not in their brief

- **A worktree whose `vendor/` is a symlink runs the MAIN checkout's code.** PHP resolves `__DIR__` through the
  symlink, so Composer's base directory is the other tree. Found by mutating a class in a worktree and watching the
  worktree's tests stay green. Every lane re-ran its figures afterwards; none changed, because no lane had made a
  mutation-based claim. `docs/gcc/OPEN-WORKTREE-RUNS-LOAD-THE-SHARED-CHECKOUT.md`.
- **`bcmath` was missing from the container**, and two refund cases erroring with `Call to undefined function
  bcadd()` read as a defect of the code. CI has had bcmath all along. Installed; D1-236 went from CODED to MET on a
  run that had always been available to CI and never here.
- **A test can pass vacuously and look like evidence.** K/L/J's own first draft of a seller edit test passed because
  the route answered 500: "the market did not move" held of a product nothing had touched. A price assertion caught
  it, and every case carries one now.
- **Two silent cross-repository defects**, both latent only because `GCC_STOREFRONTS_ENABLED` ships off: the push
  topic case mismatch (`sixvalley_KW` published, `sixvalley_kw` subscribed — accepted, delivered to nobody, reported
  as sent) and a seventh market the customer app offers and then cannot serve. Each repository's own test pinned its
  own spelling, which is why neither side noticed; the comparison is now itself a test.
- **`main` has received 78 of the 170 pull requests and none is open**, while several documents still say nothing is
  merged. `docs/gcc/OPEN-MAIN-HAS-RECEIVED-THE-WORK.md`.

### Rules added this round

- **Give every worktree a real `vendor/`** (`cp -al`), never a symlink.
- **A skip is where a stale pin hides.** Two of this round's CI reds were green on SQLite because the case skipped
  there; both were red on MySQL 8 and MariaDB 11.4.2.
- **`1305 SAVEPOINT trans<n> does not exist` is the rollback failing, not the fault.** Look for the write that was
  refused inside the transaction; the real error never reaches the log.
- **A month in a test is a clock.** A reversal dated `now()` falls outside a November export in December. One such
  test turned a whole chunk red on both engines.
- **A second dispatch on a ref cancels that ref's QUEUED run, not its running one.** Measured: run 700 was cancelled
  by the dispatch that created 701, while 699 kept running. `cancel-in-progress` is true only for `pull_request`,
  which is what made the earlier note say a dispatch cancels nothing. Dispatch on a head that is finished.

### CI run 701, read job by job (the first comprehensive run on a round-10 head)

Dispatched once on `e1627e73` and read rather than assumed. **47 success, 3 failure, 2 skipped** — and the three
failures are **one** failure, the same case in three jobs:
`SellerV3\AnswerShapesTest::test_the_answer_is_the_shape_the_app_was_written_against` with the shop audit trail,
`subject_id: int` recorded against a `string` answer. It is a consequence of this round's harness correction and the
correction is right: `audit_logs.subject_id` is a `string` in the platform's own migration, two fixtures had declared
it an integer, and the recorded shape had inherited that — a contract the app was never served, which is the trap the
guard's own README describes. Re-recorded on a real engine the only way that file may change (`SELLER_V3_SHAPES_UPDATE=1`,
`phpunit.mysql.xml`), two lines of diff, carried into `lavkooappseller` with its own script: `bb84eb2a` here,
`9bfff08` there.

**`Tests, SQLite (PHP 8.3)`: 24,012 tests, 913,767 assertions, 409 skipped, GREEN** — the whole suite in one process,
which also settles the language-key question (see `docs/gcc/OPEN-A-TEST-SOMEWHERE-WRITES-A-LANGUAGE-KEY.md`: resolved,
an artifact of two runs sharing one worktree, nothing to fix in the suite).

Two more CI defects were found and repaired in the app repositories, both the same shape: the formatting job of each
app reads the change against `origin/main` when the event names no base a fresh clone has, so **the first push of any
`gcc/**` branch went red on files it had not touched** — eight in the customer app, 25 in the seller app, whose suite
passed 2,121 tests in the same job. Each now asks one more question of an unformatted file, was it already unformatted
at the base, and reports rather than fails in that case. Verified against a stand-in for `dart format` over real git
ranges, because no Flutter toolchain exists in this container.


## Round 10 — the code-completion pass (2026-12-01)

Mode: finish the remaining CODE, defer verification; a criterion implemented without proof moves MISSING → CODED and never to MET.

**Figures, from `count.php` only.** Start: 1,483 MET / 166 CODED / 111 MISSING (1,647 in code). End: **1,483 MET / 174 CODED / 101
MISSING (1,657 in code, 94%)**. MET did not move, by design: this pass wrote code and did not prove it.

**Built, each off by default** (switch, table or column): B-18 central option values; D2-09 Tabby and Tamara listed unconfirmed; H1-11 the
five markets' regions and cities plus a country-aware importer; H1-02 a place of another market checked against that market's lists; A2-13
the registration form and account page asking for the marketing choice; M2-13 a channel order stamped with its account's market, or refused;
M2-07 a market's own shelf and its own `manual`/`platform` answer; M3-02 the journalled Saudi backfill with `--verify`; M2-09
`OPEN_QUESTIONS.md`; M1-04 and M3-13 `CI_PER_HEAD*.md`; M3-15 `MERGE_ORDER_BRANCHES.md`.

**One real defect fixed** (G-16): a gateway or SMS credential save could not complete on any engine — `AuditedBuilder` handed the query
builder the array the model casts. `CredentialBlobsAreWrittenTest` is red before the fix.

**Measured rather than assumed, and the figures that came out:**

- `main` has received the work: 78 pull requests merged, 0 open, 92 closed. 22 branches are ahead of `main`, 19 of them contained in
  another, so the merge order is three branches and all three merge cleanly.
- CI per job on every head: `lavkoo` 170 heads, 1 with every job success or skipped; customer app 22 (21 green, 1 with no run); seller app
  22 (1 green, 14 not green, 7 with no run).
- Branch protection: `rules/branches/main` answers **0 rules on all three repositories**; the classic endpoint is 403 for this session.
  All three repositories are **public**.
- The auction module is not in this repository at all (`Modules/` holds AI, Blog, TaxModule on this branch, on `main` and on
  `gcc/development`), which is why nothing here scopes it.

**Rules this pass adds to the ones already recorded:**

- `DB::table(...)->whereKey($id)` is NOT the query builder's: `__call` turns it into `where('key', $id)`, which matches nothing and reports
  no error. Found by an assertion that read the row back; use `where('id', ...)`.
- A new test directory must be declared in the CI registers. Putting a test in an existing registered directory where it belongs is cheaper
  than adding a register entry, and `tests/Unit/Ci` catches the mistake either way.
- A config key added to an existing section must be merged into it: a second `'sales_channels' => [...]` silently drops the first. Checked
  by counting the key before and after, every time.
- `docs/gcc/CODE_COMPLETION_HANDOFF.md` is the handoff for this pass: what is coded, what is blocked and whose answer it needs, which tests
  were deferred and in what order to run them.

---

## Round 11 — verification and final completion (2026-12-01)

The pass that followed round 10's code completion. Its handoff is [`VERIFICATION_HANDOFF.md`](VERIFICATION_HANDOFF.md); the classification
of every remaining MISSING row is [`MISSING_CLASSIFICATION.md`](MISSING_CLASSIFICATION.md).

**Figures:** MET 1,483 → 1,488, CODED 174 → 170, MISSING 101 → 100, in code 1,658 of 1,758 (94%), proven 85%.

**Both Flutter CIs are green at the cause, not by skipping.** Customer app 6/6 on `016dc051` and `4c6c341`; seller app 4/4 on `bfbe0633`.
The customer app's three locale failures were one defect: `StorefrontCountry` had identity equality only, so a market read from the server's
list was "not" the built-in market of the same country.

**Thirteen backend failures, each fixed at its cause.** A `$direction` the role-edit view never defines (a 500 on every staff and role
form); three needless `'SA'` fallbacks replaced by one `defaultCountry()`; five registers brought up to this branch; nine language keys
defined in all three locales.

**One real defect only a real engine could show:** the FIRST invoice of a company's series deadlocked when two were issued at once, because
a locking read of the highest number of an empty series holds the gap of the unique key rather than a record. `attempts: 5` on the
allocator's transaction, and `InvoiceNumberConcurrencyTest` fails without it.

**Four deferred verifications done by driving the behaviour:** the finance reader on the real wallet and loyalty report screens; a revoked
scope honoured by `queue:work --once` with the index as a spy; one company's invoice series under four concurrent processes; and the two
PANEL tills posting to their own place-order routes, which moved I2-09's creator row MISSING → CODED.

**Rules this pass adds:**

- A locking read that finds NO row locks the GAP of the unique key, so two inserts into each other's gap deadlock rather than wait. Any
  allocator of a first number needs bounded retries, and only a real engine shows this: `lockForUpdate` is a no-op on SQLite.
- `DB::transaction(..., attempts: N)` is this repository's convention for that, after `PoolAllocationService`.
- A card that says a switch "ships off" has to be checked against `config/` before it is believed: `GCC_SALE_GATE_AT_THE_TILL` had been
  turned on, with its reasoning comment, after the card was written.
- Mutation-check every new guard test before committing it: four of the tests written in this pass were green on the first run, and the
  mutation is what showed they had teeth.

## Round 13 — the operator's screen was the surface nobody had driven (2026-12-04)

`OrderController::getView` renders `order-details` with no currency in force. `generateInvoice`, **the next method in the same file**, wraps
its render in `withinOrderCurrency`. So one operator opening one Kuwaiti sale read riyals on the screen and dinars on the invoice of that
same sale, and had done since the order currency work landed — because every case written for that work drove a DOCUMENT (invoice, e-mail,
export, courier cash) and none drove the SCREEN.

**Why the controller could not simply be scoped like the invoice.** `view()` returns a view Laravel renders when it builds the response,
which is after a controller-level closure has put the previous currency back. The invoice path works because mpdf renders eagerly. A
`withinOrderCurrency` around `return view(...)` would have looked right, compiled, and changed nothing. The cells ask `orderMoney()`
themselves instead, which is what the closed report screens already do.

**123 cells, each classified by what it is a figure OF before it was touched.** 123 helper calls removed and 123 `orderMoney` put in their place, counted off the diff rather than totalled by hand. Per-order figures took the order's money: the four detail
screens (admin, vendor, and both POS), the edit offcanvas and its product list, the product chooser, the variant quick-view, the
return-amount modal, the vendor's per-order earning panel, and the last-five-orders list in both panel headers. Cross-order aggregates were
left exactly as they were and are named here so the next reader does not "finish the job": `order/list.blade.php`'s
`$orderTotalPriceSummary['totalAmount']`, the courier history's three period totals, and the vendor dashboard's chart average. Those are the
same open owner question as the two earning reports — whether a mixed period prints per-currency blocks or refuses to total.

**Rules this increment adds:**

- A money cell is classified by what it is a figure OF, never by the helper it currently calls. `webCurrencyConverter` and
  `setCurrencySymbol` both appeared on per-order and on cross-order figures; a sweep of either name alone would have converted the wrong
  ones and missed thirteen. An earlier sweep of this lane searched only `setCurrencySymbol` and left every `webCurrencyConverter` standing
  in the same files.
- A test that renders a panel screen has to boot `AppServiceProvider` the way a panel request boots it, and must put
  `isRunningInConsole` back afterwards. Left down it also re-enables CSRF verification, and every POST in the suite sharing that harness
  answers 419 — nine did.
- Two tests that each create the same table is one table with two shapes, decided by whichever ran first. A `delivery_men` without
  `deleted_at` left the soft-delete scope with no column and the courier's delivery silently vanished from their own history. One
  definition, in the trait.

**Two reads this increment owed, now made.** A full local regression on this head (24,786 tests) reported three failures and five errors.
They triage as follows and all three findings are written down rather than summarised away:

- **Five errors, mine.** `PickerCountryLabelTest` renders the two order-edit product pickers directly, and this increment gave those
  partials an `$order` to print their prices from without giving the one test that renders them an order to pass. The live path was never
  affected — all four reachable callers were patched with it, and `OrderEditPickerCountryTest` drives that path and stayed green — but the
  commit that adds a variable to a partial owns every render of it. The test now passes the order its callers do, unsnapshotted, which is
  the state of every order today and so leaves the markup it measures byte for byte what it was.
- **One failure, mine.** `EXECUTIVE_ASSESSMENT.md` was stale on this head: the tracker rows this increment added cite three more test files
  than the document's figure named. Regenerated with `docs/gcc/tools/refresh_executive_assessment.php`; the only change is 269 → 272
  distinct test files cited, which is a documented figure corrected, not a percentage moved.
- **Two failures, not real.** `CiLanguageFilesStayUnchangedTest`'s two switch cases spawn a nested `vendor/bin/phpunit`, and in a git
  worktree whose `vendor/*` entries are symlinks into the main checkout while `vendor/composer` is a real copy, the child declares
  `ComposerAutoloaderInit<hash>` twice and dies with exit 255. All nine cases pass in a real checkout, which was run to confirm it rather
  than assumed, and the language tree was untouched afterwards. A worktree limitation of this container, not a defect, and recorded so the
  next reader of a worktree regression does not chase it.

**Recorded, not folded in:** `Admin\Order\OrderController::getSearchEditOrderProductsView` is an unrouted duplicate of the
`OrderEditController` method both panels' routes actually name, and it renders the picker with neither `orderId` nor `order` — so it was
already fatal before this increment touched the partial. Third member of the unrouted-duplicate family (the second Paystack controller, the
two unwired middleware traps). Its own increment, with the deletion reviewed on its own.

## Round 13 — the till quoted one currency and invoiced another (2026-12-04)

The increment above gave the order-details SCREEN the order's own money. One step earlier in the same operator's day sits the figure they
actually ask the customer for: the **cart** on the two panel tills. It was priced in the platform's currency, and the order it writes a
second later is priced in the market of its own lines (I2-09, `OrderStorefrontSnapshot`). So a Kuwaiti counter sale was quoted in riyals and
invoiced in dinars.

**And not as the same sum twice.** A market with its own currency holds its prices IN that currency and converts nothing (GCC-05):
`StorefrontCurrency` puts that market's single-currency model in force, so a stored 60 on a Kuwaiti product IS 60 dinars. The till instead
multiplied it by the riyal's rate and asked for **225 riyals — about 18 dinars for goods priced at 60.** Measured, not inferred: the cart
is rendered through the real controller action and the same cart is then sold through the real `placeOrder`, and `test_the_cart_and_the_order_
it_writes_name_the_same_money` reads the order's money back through `orderMoney()` — the invoice's own helper — and requires the screen to
carry that exact text. Before this change those two strings could not match at any rate.

**The cart and not each line, because a sale has one market.** A counter sale follows the country of its products (D1-16) and
`OneSellingCompanyPerOrder` refuses to write one order for two markets, so a sellable cart has exactly one market and every figure on the
screen — line, subtotal, discount, tax, total, the payment field and the change — is a figure of that one sale. A cart that spans two
markets has no currency at all and is left reading **exactly** as it reads today, asserted character for character against the same render
with the markets switched off; inventing a currency for a cart the checkout is about to refuse would put a price on a sale that cannot be
made.

**What moved.** `StorefrontCatalog::soleMarketOf()` is the one reader of "the market of this basket", and `PointOfSaleSaleRule` — which
had its own copy — now delegates to it, so the screen that prices a cart and the gate that refuses it cannot disagree about which market it
is in. The four controllers that build the cart data carry that market on it under `StorefrontCatalog::COLUMN`, read off the lines actually
shown (which are one customer's alone, not the whole session cart). Counted off the diff: **32 helper calls gone from the two `_cart`
partials and 30 cells put in their place** — 20 formatted figures and 10 raw numbers, the latter being the payment fields a form posts and
the change script subtracts, where a number at the platform's rate beside a dinar sign is a quotation nobody can honour — plus the one
symbol-and-decimals pair each partial reads once. Three money fields in the admin cart controller's JSON and the two grid-tile prices moved
with them. All of it reads the cart's market through `cartMoney()`, `cartAmount()` and `cartCurrencySymbol()` —
named beside `orderMoney()` and `productMoney()` and sharing one `withinTheMarketOf()`, so a line and the total it is part of cannot be
scoped differently.

**The browser does one piece of this arithmetic itself**, and that is why `cartCurrencySymbol()` returns decimals as well as a sign: the
change-amount script subtracts two numbers and composes the text in the page, reading both off the paid-amount field. It was given the
platform's two decimals, and a dinar cart's change rounded to two decimals is a different sum of money. The field now carries its own
`data-decimal-point` and the script prefers it, falling back to the page-wide setting for a cart that names no market.

**Rules this increment adds:**

- The screen a figure is COLLECTED on is a surface in its own right. The currency lane had driven the invoice, the e-mail, the exports, the
  courier cash and then the order screen; the cart was never driven, and it is the only one of them the customer pays against.
- `$cartId` and `$cartItems` on the POS index page are two different carts. `getNewCartSession()` only claims `CURRENT_USER` when it is
  unset, so on a return visit the page's `$cartId` is a fresh random name while its figures came from the cart in the session. Anything
  derived from a cart must be read off the cart data, never off a cart id in the same view.
- A found defect that is not this increment's is recorded, not folded in: `$systemTaxConfig['SystemTaxVat']['is_active']` is read unguarded
  in both `_cart` partials and the admin POS invoice, while the vendor POS invoice already guards it with `?? false`. With `TaxModule`
  unpublished that key's parent is null, and Laravel turns the warning into an ErrorException — a 500 on the till screen. Its own increment.

## Round 13 — the receipt and the shelf behind the counter (2026-12-04)

Two more surfaces of the same till. The **receipt** (`pos/order/invoice.blade.php`, twelve money cells in each panel) is the one document
the customer keeps, and it composed every figure as `setCurrencySymbol(usdToDefaultCurrency(...))` — so a Kuwaiti counter sale handed over
paper naming a different sum from both the cart that had just been paid against and the invoice the panel would show the operator. Those are
per-ORDER figures, the order's own lines and the summary `OrderManager::getOrderTotalPriceSummary()` builds from it, so all 24 are now
printed with `orderMoney()`.

The **held-cart list** (`_view-hold-orders.blade.php`, three cells in each panel) is where this mattered most, because it is the one screen
that shows SEVERAL carts at once and they need not belong to one market. A cashier holding a Kuwaiti cart and a Saudi cart was shown both in
riyals. Those are per-CART figures and are now printed with `cartMoney()`, which required the two `POSOrderController` copies of
`calculateCartItemsData()` to carry the market of their lines as the four the cart screen uses already do — the same three lines, in the
fifth and sixth copies of that method.

The **quick view** carried a defect of its own, found by reading the block rather than the cell: its struck-through original price read the
platform's money, while the discounted price beneath it went through `getProductPriceByType(..., result: 'string')` with `from` left at its
`'web'` default. Converting only the first would have printed the original in dinars and the discount in riyals **in the same price block** —
a worse screen than one that was wrong consistently. The call was told it is a panel figure, which is what the grid tile beside it already
did, and both now read the product's own money.

**Evidence.** 18 tests / 110 assertions in `TheTillsReceiptAndHeldCartsPrintTheirOwnMoneyTest`, every case a render: the receipt from an
order placed through the real `placeOrder`, the held carts through the controller action a cashier's browser calls, each held-cart row read
by the customer whose cart it is rather than by position. Five mutations, each reddening and each only in the panel it was made in: the admin
receipt total (1), the vendor receipt total (1), the admin held-cart total (2), the market the admin hold-order calculator records (2), and
the admin quick view's `from: 'panel'` (1).

**Rules this increment adds:**

- A price BLOCK is the unit, not the price. Two figures of the same thing printed side by side must be scoped together; fixing the one that
  is obviously wrong can leave the block self-contradictory, which is a worse screen than the one it replaced.
- `from: 'panel'` is a claim about the SURFACE, and every panel surface has to make it. `getProductPriceByType()` defaults to `'web'`, so a
  panel view that omits the argument silently prices a panel figure as a storefront one.
- Count the copies before writing the patch. `calculateCartItemsData()` exists in SIX controllers; this increment patched the two the
  previous one did not need. Six copies of one method is the defect behind both.

## Round 13 — no tax module meant no till, not no tax (2026-12-04)

Recorded as its own increment two increments ago, and it turned out to be larger than the one `@if` that revealed it.

`getTaxModuleSystemTypesConfig()` has a branch written for exactly this: when `getCheckAddonPublishedStatus('TaxModule')` is false — the module
absent, switched off in `modules_statuses.json`, or its `Addon/info.php` unpublished — it answers `['SystemTaxVat' => null, 'SystemTaxVatType'
=> 'order_wise', 'is_included' => 0, ...]`. The author wrote that answer deliberately and then nothing was taught to read it. **Nine places
reach into that null**, and PHP's warning for an offset on null becomes an `ErrorException` under Laravel's handler, so each is a 500 and not
a missing row:

- **Six in `CartManager`**, which is the serious half and was not what the original note said. `getAppliedTaxAmount`,
  `getAppliedTaxIds`, `getAppliedShippingTaxAmount`, `getAppliedShippingTaxIds` and the two included-tax entries all pass through the
  `order_wise` branch that reads `$taxConfig['SystemTaxVat']['tax_ids']` or `['additionalData']`. These are the cart CALCULATION, reached from
  `CartService`, `OrderManager`, both panels' POS order writers, the seller v3 POS cart and `OrderEditManager` — so the till dies before any
  view is reached, which is how the reproducer found it.
- **Three in Blade**: both panels' POS `_cart` partials and the admin POS receipt. The vendor POS receipt is the one of the four that already
  guarded it with `?? false`, which is why that surface worked, and is the shape the other three now take.

**What moved.** One predicate, `CartManager::hasATaxSetup()`, and the four charged/ids entries plus the two included ones answer *no tax*
rather than raising when there is none — which is the only correct answer: no tax setup, no tax to charge. A null setup is always
`order_wise`, because the type is read off the same null object, so this cannot suppress a product-wise or category-wise rate that comes from
the product rather than from the setup. The three Blade conditions take the `?? false` the fourth already had.

**Not the shipped default.** `Modules/TaxModule/Addon/info.php` ships `is_published => 1` and `modules_statuses.json` ships `TaxModule: true`,
so a fresh installation is not affected. The state is reached by an operator switching the add-on off — which the whole add-on mechanism
exists to allow, and which the helper explicitly codes for.

**Evidence.** 10 tests / 42 assertions in `TheTillScreenSurvivesAnUnpublishedTaxModuleTest`: the cart screen and the receipt of both panels
rendered through the controller actions a cashier's browser calls, once with no module (whole screen, no tax row) and once with an active
order-wise setup (tax row present), plus two cases that ask the arithmetic directly, because a render can only show whether a row was drawn.
Four mutations, each reddening, and in both directions: the predicate forced true restores the defect (5 errors), forced false catches the
guard overreaching and charging nothing where tax is due (1 failure), and each Blade guard removed reddens its own surface (1 error each).

**Rules this increment adds:**

- A function written to answer "there is nothing configured" is only half a feature until every reader is taught the answer. The null branch
  here was deliberate, documented by its own `if`, and unread by all nine of its consumers.
- Reproduce before scoping. The note that opened this increment named three Blade reads; running the reproducer stopped in `CartManager`
  first, six frames before any view. A census after the stack trace found three times what a census before it would have.
- Prove a guard in both directions. Forcing the new predicate false still passed every render case, because an empty rate list charges
  nought either way; only a case with a real rate behind it can tell a guard from a suppression.

## Round 13 — a variable called a summary was one order's total (2026-12-04)

The order LIST of both panels printed each row's total in the platform's money while the detail screen, the invoice and every export of that
same order printed the order's own. One admin list holding a Kuwaiti sale and an Emirati one labelled both in riyals.

**This corrects a misclassification made by this round's own order-screen increment.** That increment's record names
`order/list.blade.php`'s `$orderTotalPriceSummary['totalAmount']` among the cross-order aggregates it deliberately left for the owner's
open mixed-period question. It is not an aggregate. `$orderTotalPriceSummary = OrderManager::getOrderTotalPriceSummary(order: $order)` is
computed INSIDE `@foreach ($orders as $key => $order)`, from that row's own order — one sale's total, on one row, exactly the figure the
exports already print with `orderMoney()`. The name read like a period summary and was classified from the name. The genuine aggregates of
that lane — the courier history's three period totals and the vendor dashboard's chart average — are untouched and remain that question.

**The reproducer said it in one line before anything was changed.** The Kuwaiti row of the admin list carried BOTH `30.000KD` and
`112.50SAR`: the dinars came from the per-order return-amount modal the page appends in a second loop over the same collection, which the
order-screen increment had already converted, and the riyals from the row beside it. One order, one page, two currencies.

**Two cells**, one per panel, each to `orderMoney(order: $order, amount: $orderTotalPriceSummary['totalAmount'])`.

**What the test had to be taught to reach the screen at all**, both of which are the harness supplying what a shipped installation already
has rather than anything about this change:

- `pagination_limit`. Both list actions hand `getWebConfig(PAGINATION_LIMIT)` to a repository typed `string|int`, so on an installation
  where that setting is absent the order list is a 500 and not a list. Every installation has it from `installation/backup/database.sql`.
  Set in the two cases rather than in the shared world, because they are its only readers in that suite.
- `IF` and `CONCAT`. `getCustomerNameList()`, which fills the customer filter of both screens, is written in them, and SQLite has neither.
  `Tests\Support\TeachesSqliteTheStringFunctionsOfMysql` supplies them with MySQL's semantics, not PHP's: `CONCAT` answers NULL when any
  argument is NULL — which is why the statement wraps `l_name` in `COALESCE` — and `IF` treats neither-NULL-nor-zero as true.

**Evidence.** 3 cases in `OrderCurrencyOnEverySurfaceTest`: the admin list and the seller list each holding a Kuwaiti order beside an
Emirati one, read per row rather than per page (a page holding a Saudi order legitimately holds riyals), and a Saudi-only row proving the
default storefront prints what it always did. Red before the two cells changed on exactly the assertion that names the defect, green after.
170 tests / 13,718 assertions green across `SaudiGoldenResponsesTest` and the staff-screen suites that render these same two templates.

**Rules this increment adds:**

- A money cell is classified by the SCOPE its figure is computed in, not by the name of the variable holding it. `$orderTotalPriceSummary`
  reads like a period summary and is one order's total; a summary-shaped name inside a row loop is a row.
- A surface can already be in the order's money without a single `orderMoney(` in its template. The order PDF invoice has 47 cells written
  as `setCurrencySymbol(usdToDefaultCurrency(...))` and prints dinars correctly, because all three of its renderers wrap the whole render in
  `withinOrderCurrency` and `getCurrencyCode()` asks `currencyCodeInForce()` first. A census of the cells alone nearly rewrote 47 correct
  ones: read the renderer before the cell.
- One row of a list page is not one `<tr>`. Both these pages carry each order twice — the row and the per-order modal appended in a second
  loop — so a reading that takes the first match measures whichever came first and can pass while the other half is wrong.

## Round 13 — twenty dinars typed became five and a third (2026-12-04)

The courier's incentive is the one amount of an order an operator TYPES rather than reads, so its currency is a write and not only a label.
On a Kuwaiti order, a 20 typed into that field was recorded as **5.333**.

**Reproduced before anything was changed**, and the figure is the reproducer's, not an estimate: `POST admin/orders/amount-date-update` with
`field_val = 20` against a Kuwaiti order left `orders.deliveryman_charge` at `5.333`.

**Why it hid.** `OrderRepository::updateAmountDate()` converted the posted number with `currencyConverter()`, which reads the PLATFORM's
default rate straight out of the database and knows nothing of `currencyCodeInForce()`; the request that posts the field carries no order
with it. The field was filled by the same conversion backwards — `usdToDefaultCurrency()`, also unscoped — so the round trip redisplayed
20.00 and the screen looked right. The only surface that ever showed the recorded figure is the courier's own order history, which this
round had already taught to print the charge with `orderMoney()`: it would have printed `5.333KD` to a courier owed twenty dinars.

**So there was no owner question to wait for.** The platform had already decided what unit `deliveryman_charge` is in when that export was
converted; the field an operator fills it from had not followed, and the write had never been looked at.

**Both halves move together, and neither is correct alone.** A field labelled in dinars over a write that converts at the Saudi rate is
worse than the defect. The read gets `orderAmount()` and `orderCurrencySymbol()` — the number-only and sign-only siblings of `orderMoney()`,
exactly as `cartAmount()` and `cartCurrencySymbol()` are of `cartMoney()` — on all three screens that carry the field (admin, vendor, admin
POS). The write converts inside `withinOrderCurrency()`, placed AFTER the actor scope it already had and reading the order that scope
resolved, so a seller cannot have the rate of an order that is not theirs decide what their own order records.

**A Saudi order is untouched in both halves**: it records no currency, both helpers run their callback as before, and a 75 typed into it is
still divided by the platform rate to 20. That is asserted, not assumed.

**The seller API, read on both sides and ANSWERED rather than left open.** Those three writes —
`RestAPI/v2/seller/OrderController:152`, `RestAPI/v3/seller/OrderController:418` and `:811` — assign `$request->deliveryman_charge`
straight into the base-unit column with no conversion. That looked like the same defect on a second path. It is not: **the whole seller API
speaks in stored units.** `v3/seller/OrderController::details()` returns `OrderDetail` models with eager-loaded relations and converts
nothing, and `SellerOrderBreakdownService` returns EVERY money figure as `round((float) $column, 2)` — `order_total`, line price, discount,
tax, every commission, every ledger credit and debit, shipping cost — so the incentive is the convention and not an exception. The app
round-trips what the column holds: `delivery_man_assign_widget.dart` fills the field from `orderModel.deliverymanCharge` and posts it back
unchanged. Nothing to align, and this change does not disturb it — for an order of a market with its own money the stored figure IS that
market's money, so the app now shows `20` where it used to show `5.333`, both unlabelled, and a Saudi order is unchanged on both sides.

**What IS left, named precisely.** The seller app's incentive field carries no currency label at all (`hintText: delivery_man_charge`,
`isAmount: true`, no symbol anywhere near it), so a seller typing into it in a six-market app is told nothing about the unit — the same
hazard the panel's `(SAR)`-over-dinars label was, in its stronger form. Closing it needs the order's currency added to the seller order
answer and the label added in the app: two repositories, a contract addition, and no part of it is this increment's.

**Evidence.** 5 cases in `OrderCurrencyOnEverySurfaceTest`: the admin write, the seller panel's write through the same repository method, the
courier's history reading the result, the rendered field and its label, and the Saudi write unchanged. Three mutations, each reddening its
own half — the field reverted (1 failure), the label reverted (1), the write unscoped (3 of 4, with the Saudi case correctly staying green).

**Rules this increment adds:**

- A figure an operator TYPES is two surfaces, not one. A read and a write that are inverse conversions of each other hide the defect from
  the screen that performs them; only a third surface, or the database, shows what was recorded.
- When a programme has already decided what unit a column is in, a surface that disagrees is a defect and not a question. The courier
  history export settled `deliveryman_charge` earlier in this round; that made this a repair rather than a decision to refer.
- Convert where the scope is, not where the value arrives. Moving the conversion below the actor check cost nothing and means the rate can
  only ever come from the order the write is permitted to touch.

## Round 13 — eight senders were wrapped and nothing said so (2026-12-04)

`OrderNotificationContext::within()` puts an order's market in force for the message about it: the storefront, the money, the recipient's
language and the selling company, taken from what the order recorded and not from what the sending process happens to be serving. It is
what I1-06's language and currency clauses rest on, and what the MET row above them — a queued listener serving its own order's storefront —
is entirely about. Every sender of an order notification is inside one. **Nothing held that**, and the hole it leaves is not the obvious
one: an unwrapped sender does not fall back to the platform's settings, it reads whatever the LAST order or the queueing request left bound.
On a queue worker that is the previous order's market. The ninth listener, written by copying the eighth, would tell a Kuwaiti seller about
their order in Saudi riyals and English, and every behavioural case in `OrderNotificationStorefrontTest` would stay green, because each one
drives a sender that IS wrapped.

**The census, read off the application rather than typed.** Eight `sendOrderNotification(` calls across six listeners (`OrderPlaced`,
`OrderStatus`, `OrderEdit`, `OrderEditDuePayment`, `OrderEditReturnPayment` and `Refund`, which has three) and two `sendingMail(` calls in
the two listeners that hand an order to a template (`OrderPlaced`, `DigitalProductDownload`). Wrapping is decided by parenthesis balance
from `within(` to the parenthesis that closes it, so "passed as the callback" is read as position in the text rather than guessed from the
same line. `sendingMail` is shared with registration, password-reset and wallet mail, so only a file that hands over `data['order']` is
read — which is exactly those two and nothing else.

**One sender is not wrapped, and the exemption is re-earned on every run.** `OrderReceivedNotifySellerListener` mails a seller about one
order through `Mail::to()->send(new OrderReceivedNotifySeller($orderId))` — past both of the application's own doors, outside the wrap and
outside the queue. It is not a defect because **nothing dispatches its event**: `OrderReceivedNotifySellerEvent` has no `::dispatch`, no
`event(new ...)` and no `new ...` anywhere in `app/` or `Modules/`. Event, listener, mailable and view are a complete dead path that no
order can reach, so there is no order whose market it could get wrong. It is left standing rather than deleted — it is upstream's feature,
not an unrouted duplicate — and the exemption is checked, not trusted: the case searches for a dispatcher on every run, and the moment one
is written the exemption lapses and the test fails with what to do about it.

**Rules this increment adds:**

- A wrap that everything happens to be inside is not a property of the code, it is a coincidence of its current contents. If the behaviour
  of N senders rests on all N being wrapped, the census is part of the feature, not an extra.
- An unwrapped sender inherits; it does not default. Reviewing one for "does it read the platform's settings" asks the wrong question — on a
  worker the platform's settings are whatever the last job left behind.
- An exemption must name the fact that earns it AND re-check that fact on every run. "Nothing dispatches this" was true when written and is
  one commit from false; a test that only remembers the conclusion becomes the hole it documented.

## Round 13 — a census that could not see two of its own writes (2026-12-04)

`OnePriceWriteTouchesOneRowTest` is B-02's structural half: every statement in `app/` and `Modules/` that writes `unit_price`, `discount`,
`discount_type` or `current_stock`, and whether it names the row it changes. It reported **9 writes, 2 of them unscoped** (one statement in
`UpdateClass`, written twice, setting every digital product's stock to a sentinel — global by intent). The count is asserted precisely so
that a write appearing without being read cannot pass unnoticed.

**It is 11.** The scan decided whether a statement touched money by looking for the column name IN THAT STATEMENT. Two writes in this
application build their column list first and pass the variable:

```php
$values['current_stock'] = $after;
$values['updated_at'] = now();
DB::table('products')->where('id', $product->id)->update($values);
```

The update statement names no column, so a scan reading one statement at a time reads straight past it. One of the two was known —
`ReturnLogisticsService`'s restock — and was handled by reading that file by name in a case of its own, so that the census count could not
quietly drop when the returns lane refactored it. **The other, `InventorySyncService:336`, had never been named anywhere.** It was simply
not in the census, and nobody knew.

**No price or stock was ever written unscoped.** Both invisible writes key on `where('id', ...)`, so the conclusion the card rests on
survives. What did not survive is the census that produced it: a guard claiming to have read every write had read nine of eleven, and a
THIRD write in that shape, unscoped, would have passed without a word — which is the whole failure mode B-02 exists to prevent, since two
copies of one product in two countries are two rows and an unscoped write moves both.

**Fixed by following the variable, not by naming the second site.** `namesAMoneyColumnThroughAVariable()` takes the variable passed to
`update()` or `forceFill()`, reads every assignment to it in the same file (`$x = [...]`, `$x['col'] = ...`, `$x += [...]`), and counts the
statement as a money write when any of them names one of the four columns. The row-keying check still reads the update statement itself,
which is where the row is named. The hand-named case stays, retargeted: it now asserts what the scan cannot — that the restock LOCKED the
row before reading the balance it adds to, which an unlocked read would lose under concurrency while looking perfectly scoped.

Three mutations: an unscoped price write whose column list is built in a variable (caught twice, by the count AND by the row-naming
statement — the defect the old scan would have missed entirely); a scoped one in the same shape (moves the count); and the follower removed
from the scan (the census drops back to 9, which is what proves the follower is what finds the two).

**Rules this increment adds:**

- A census that names its own blind spot has not closed it. Reading one known site by hand keeps the COUNT honest and leaves the SCAN
  blind; the next site in that shape is invisible, and invisible reads as safe.
- `str_contains($statement, "'column'")` is a test of the statement, not of the write. Any column list that exists as a value one line
  earlier defeats it, and that is ordinary code rather than evasion.
- When a widened guard finds more than it was told to expect, the number in the test is the finding. The count moving from 9 to 11 with no
  application change is the whole result; had it been written as `assertGreaterThan`, there would have been nothing to notice.

## Round 13 — the test named for the whole seller API read one prefix of three (2026-12-04)

`tests/Feature/Security/SellerMarketGateCoversTheWholeSellerApiTest` was written to answer the question a refusal
matrix cannot: not "do these fourteen surfaces refuse an ungranted market" but "does any authenticated seller route
escape the gate at all". It answered it well for what it read, and what it read was
`str_starts_with($route->uri(), 'api/v3/seller')`.

The table serves three seller prefixes. 265 routes under `api/v3/seller`, 235 of them gated. 7 under
`api/v1/seller`, which are the public shop pages a shopper browses and carry no seller credential. **58 under
`api/v2/seller`, authenticated, reading and writing orders, products, refunds and withdrawals, and not one of them
carrying `seller_market`.** No tracker row and no document in `docs/gcc` named that surface — `grep -rn 'api/v2/seller'`
across the tracker and the docs returns nothing. The record that said "21 authenticated seller routes carry the token
gate and not the market gate" and "a 22nd route outside the gate fails its first case by name" was true of v3 and read
as true of the API.

**Three facts, each read on both sides rather than argued.** Declaring the gate on those 58 routes would do nothing:
`EnforceSellerMarketScope::handle()` returns `$next($request)` unless the request carries a `SellerPrincipal` that
`SellerApiAuthMiddleware` set, and v2 authenticates inside each controller with `Helpers::get_seller_by_token()`.
Giving it a principal would not be enough either: the gate refuses a request that NAMES a market outside the grant,
while narrowing what an answer HOLDS is each v3 controller reading the bound market, and all 11 handler files under
`app/Http/Controllers/RestAPI/v2/seller` are market-blind — not one names `storefront_country`, `storefront`,
`SellerMarketScope`, `SellerPrincipal` or `marketsGrantedTo`. Its five order lookups are
`Order::where(['seller_id' => ..., 'seller_is' => 'seller'])` with no third term.

**Measured on the answers, not on the middleware.** Scope on, grant of Saudi Arabia alone, one token:
`POST v3/seller/orders/list` answers 101 and withholds 102 (AE) and 103 (KW); `GET v2/seller/orders/list` answers all
three, with each listed order's market read off its own row; `POST v3/seller/orders/update-payment-status` on 103 is
refused 404 and leaves it unpaid; **the same write on v2 marks it PAID.** Order 103 is set `delivered` first, so a
precondition cannot be what let it through. Dormant while the switch is off or the seller holds no grant row, so
Saudi behaviour is untouched and nothing regresses today; live the moment K-09's gate is switched on.

Nothing in production changed. The surface is counted and reproduced by
`tests/Feature/Security/TheLegacySellerApiIsOutsideTheMarketGateTest` (7 cases, six mutations), the census now asserts
that no seller API prefix exists which it neither reads nor names, and the choice between binding v2 and retiring it
is register item 4 — it needs a read of the access logs, which this branch is not authorised to do.

**Rules this leaves.**

- **A test named for a surface makes its claim in its filter, not in its name.** `CoversTheWholeSellerApi` covered a
  third of it for as long as nobody read the one line that chose what to look at. When a file's name is a claim about
  extent, assert the extent: the census now fails if a prefix exists that it neither reads nor names, so the next
  `api/v4/seller` arrives as a red test instead of as a silent exemption.
- **Counting the opening of a statement does not count the statement.** The lookup guard first counted occurrences of
  `Order::where(['seller_id' => ..., 'seller_is' => 'seller'])` and stood at five; inserting
  `->where('storefront_country', 'SA')` between that call and its `->find()` left all five occurrences in place, so the
  case stayed green while the thing it described had been narrowed. A mutation found it. Read each statement to its
  semicolon and fail on a second term.
- **A gate that reads an attribute nobody sets is not a gate.** The shortest reading of this finding was "v2 is missing
  one middleware declaration", and it is wrong twice over: the middleware would no-op for want of a principal, and the
  queries behind it read no market to narrow by. Before calling a guard absent, check what the guard needs; before
  calling it sufficient, check what it actually does.

## Round 13 — a topic with nobody at one end, and two rows that were already proven (2026-12-04)

Three increments, and each one found something about its own evidence rather than only about the code.

**A topic is a rendezvous, and either end can be empty with nobody told.** `PushTopicNamesTest` pinned the backend's
topics four ways and said, in its own docblock, that it could not see the apps. The half it could not see turns out to
be where the question lives: FCM accepts a publish to a topic no device subscribes to, and a subscribe to a topic
nothing publishes to, and reports success for both. So a dead channel looks exactly like a working one. The
reconciliation now asks both directions, and the answer was already on record in the right place —
`StorefrontPushTopics.php` says `lavkoo_seller`, which every seller device subscribes to and nothing publishes to, is
the owner's Q-44. The system worked; what was missing was anything that would notice the NEXT one. Three exemptions,
each re-reading the fact that earns it, and the Q-44 citation is re-read from the file rather than trusted.

**The customer app's two startup beacons were written out once on each side and compared nowhere.** Renaming
`AppConstants.maintenanceModeTopic` is silent in the worst way: Firebase accepts any name, the build works, the suite
stays green, and the device simply never hears a maintenance notice again. Both app suites now pin their end, and the
seller app also asserts that the files touching a topic are exactly one — it had proved what `SellerPushTopics`
ANSWERS and nothing about who asks it.

**Two tracker rows were already proven and nobody had looked.** `m:350` pointed at a table on a docs branch while the
register has been in `origin/main` for weeks, and the case that asserts its clause exactly — the five rows, the four
non-empty cells, the status still Open — was written for the siblings on the same card. Nothing was built; the row was
stale. That is worth saying plainly because it is the cheapest kind of progress available and it needs somebody to
re-read a criterion against the tests that exist rather than against the note beside it.

**`m:351` was the opposite: cheap to raise and wrong to raise cheaply.** Its clause is that the register SAYS no
document may claim the system is secure while a risk is open, and a test asserted exactly that. But a register can say
it while a document three directories away says the opposite, and then the register is the thing that is wrong. So the
sentence is checked for truth too, over all 311 Markdown documents. There are none — the three matches are the refusal
sentence itself, in the register, the executive assessment and `axis-m`.

**Rules this leaves.**

- **A sentence that forbids a claim contains the claim.** Scanning for "the system is secure" finds the three
  documents that say nothing may say it. The filter has to turn on what comes before the match, and then it needs a
  control: two real claims flagged and four refusal shapes left alone, because a scan that finds nothing must be shown
  capable of finding something.
- **A braced glob is a depth limit written as a pattern.** `docs/{,*/,*/*/,*/*/*/}*.md` read 288 of 311 files and the
  scan was green over a corpus it had silently truncated. A walk has no such limit, and the case now asserts its own
  reach: the file it is about is among what it read, the count is over 300, and at least one document is deeper than
  the glob could see.
- **Before building, re-read the criterion against the tests that exist.** One of two raises this batch cost nothing
  but a careful read and a mutation. A CODED row whose evidence line names a branch, a document or a figure is a row
  nobody has re-measured since it was written.
- **A full-suite run does not fit in one process here.** 24,786 tests in one PHP process reached 8.9 GB and was killed
  by the cgroup at 92% (`Memory cgroup out of memory: Killed process ... anon-rss:8903468kB`). The partial read is
  still evidence for what it covered and is not evidence of a green suite; CI's matrix groups are what prove the whole,
  and a local whole-suite claim needs chunking rather than patience.

## Round 13 — two wallet defects in one confusion about what a stored figure is (2026-12-04)

Found while reading i:138's NOT PROVED clause about cash collect. The clause itself is about a push; what was beside it
is money. Neither defect is named by any criterion of any axis, so neither was going to be found by working the tracker.

**A rider's cash in hand is kept in base money, and the seller app was debiting it with the figure the seller typed.**
`RestAPI/v3/seller/DeliveryManCashCollectController::cash_receive` made three statements about one sum and converted
for two: the guard compared `currency_to_usd($request->input('amount'))` against `cash_in_hand`, the ledger row stored
that figure, and the debit subtracted `$request->input('amount')` as typed. With the riyal at 3.75 and a rider holding
100, a seller receiving the whole 375 passed the guard, was recorded in the ledger as 100 and left the wallet at
**−275**: the rider shown as owing money they had already handed over, and every later guard on that wallet reading a
balance the ledger disagrees with by the rate. The two surfaces a human uses — the admin screen and the vendor panel —
both convert once into a local figure and use it for all three statements, which is the shape the fix takes.

**The same endpoint on two API versions credited a rider different sums for one delivery.**
`orders/order-detail-status/{id}` is served on v2 and v3 and is the same method twice. v2 wrapped all five of its money
figures in `currency_to_usd()`; v3, the vendor panel and the delivery man's own API add them as stored. Both columns are
base already — `order_amount` is computed at checkout from base-money prices, `deliveryman_charge` is converted INTO
base by the admin write — so v2 was converting a converted figure. Driven through both endpoints: one cash-on-delivery
order of 375 with a 20 incentive credits 375 and 20 through v3, and credited **100 and 5.33** through v2. That is the
arithmetic of "twenty dinars typed became five and a third" from earlier this round, in another place.

Both are invisible under one currency, where `currency_to_usd` is the identity, which is why they survived. The Saudi
baseline is a case in each file and was green before the change as well as after.

**Rules this leaves.**

- **Four sites that write one column have to be read together, not one at a time.** Each of these defects looks
  defensible alone. They are only obviously wrong beside the other three writers of the same column, and the question
  that settles them is not "does this convert?" but "what unit is this column in?" — which the codebase had already
  answered, in a commit message, this round.
- **A test that reaches only the create branch proves nothing about the add.** Three mutations of
  `cash_in_hand +=` stayed green against four cases that drove one delivery each: with no wallet row yet, every case
  took the `create` arm. The branch every rider but a brand-new one takes needed a second delivery of its own, and the
  two figures in it differ so that one standing in for the other is visible.
- **A census rule must be about the unit, not about the mention.** "No debit names `$request`" reddened the admin
  surface, which subtracts `currencyConverter(amount: $request['amount'])` and is right to. The rule that holds is
  "a debit may name the request if it converts what it names", and it still reddens the defect and a stripped
  conversion anywhere else.
## Round 13, third batch — 2026-12-05 08:40 UTC — the seller contract measures depth, and the ledgers measure themselves

Head `gcc/r13-the-seller-contract-sees-the-whole-shop` @ `30f1c818` (PR 215) and `gcc/r14-safety-seller-contract`; seller app
@ `694e74a` (PR 25). MET 1,531 / CODED 133 / MISSING 95 on this head, unchanged by the batch. Full account:
`handoffs/2026-12-05-0840-round-13-batch-3-the-contract-and-the-ledgers.md`.

**Seven seller answers stopped being measured against nothing.** `order-breakdown`, `order-shipment-holds`, `refund-list`,
`refund-single-item`, `seller-center-markets`, and both order answers' address snapshots and offline payment, were all recorded
against an empty world: empty lists, nulls and figures typed `null`. Each gap was traced to a missing ROW or TABLE and grown from
this repository's own evidence — another fixture's declarations, a real migration, the production writer — never invented. The app
half gained `_Binding.nestedAt`, which resolves a named object at any DEPTH, so a key read inside `customer` is no longer credited
to a key of that name one level up; it named a dead read on the day it was switched on.

**Rules this pass adds:**

- Push after the suite that covers the commit, not beside it. One commit here was pushed while its suite was still running and the
  suite then found 52 errors in one file — a shared fixture and a test file each adding one column to one table.
- Two fixtures of one table that disagree are two worlds, and where production declares nothing NO guard could see it.
  `HarnessFixturesAgreeWhereProductionIsSilentTest` is that blind spot: 1,047 pairs read, 514 silent in the migrations, 24
  disagreeing and named in five groups.
- A tool that counts `refs/remotes/origin` is counting the last fetch, not the remote. The merge order said 22 branches were ahead
  of `main` and a fetched checkout found 247, on the same base commit. A count that cannot be checked against `ls-remote` is not a
  count.
- A figure in a COMMIT MESSAGE is a claim like any other. One in this batch (348 silent pairs) was never measured; the real number
  is 514, corrected in the tree with the wrong figure named rather than replaced.
- A JSON leaf's type can differ between two columns of one type on one table: `Order::$casts` casts `shipping_address` to `string`
  and declares no cast for `billing_address`, so one id answers `"7"` and the other `7` — and the seller app's own field types
  mirror the split, so matching them would break an installed app.

### Round 13, fourth batch — the fixtures say what production says (2026-12-05 09:45 UTC)

Head `770ce8e0` of `gcc/r14-safety-seller-contract` and `gcc/r13-the-seller-contract-sees-the-whole-shop`. Full report:
`handoffs/2026-12-05-0945-round-13-batch-4-the-fixtures-say-what-production-says.md`.

**The shared fixtures now agree with production about every column type the scanner reads.** The last two groups of
`HarnessColumnTypesMatchProductionTest` went — `orders.is_pause`, declared as the CAST (`boolean`) where
`2022_10_29_182930` creates a `string(20)`, and the ten columns production caps at `string(255)` that the fixtures took 64 KB for.
`DIVERGENCES_AT_MOST` is **0** and the named inventory is **empty**. The inline half that guard never read is now measured and
frozen instead of forgotten: **322 divergences over 119 files**, held as a per-file census that can only shrink.

**Rules this pass adds:**

- A static on a framework class is a leak between test files. `AppServiceProvider::boot()` calls
  `Schema::defaultStringLength(191)` on a panel request; one test that renders the panel left every LATER file of the process
  building `varchar(191)`, and a 204-character role name then died with 1406 at test 2,930 of 2,933. It is restored in
  `Tests\TestCase::setUp()` beside the other process-wide memos, and `TheHarnessKeepsLaravelsStringLengthTest` pins it.
- **A lenient server hides this whole class of defect**: the same write is silently truncated and the assertion reads a value
  nobody wrote. Strict mode is what makes it a failure, and a single-process run of many files is what makes it visible —
  CI's job groups each run a few directories, so the panel render and the long write never met there.
- When one question is asked of two trees, the rules and the reading belong in one class. `Tests\Support\ColumnTypeFidelity`
  holds `KIND`, `WIDTH`, the verdict and the production resolution; two private copies could pass on what the other fails and
  nobody could say which reading was the project's.
- An empty inventory must say why it is not an idle guard. The floors and the rule's own data-provider cases are what keep it
  reading, and the docblock now says so where the entries used to be.
- A ceiling in a guard is a measurement with a date. The figure in this one's docblock had gone stale — 65 columns across 193
  declarations, long outgrown — and is corrected with the old figure named.
- **CI capacity is a fact to measure, not assume.** Actions stopped accepting work after 08:38 UTC; at 09:45 UTC, 19 runs queued with none in
  progress, oldest from 2026-12-04 22:43 UTC, across several sessions' branches. No head can be called green on CI today, the
  runner list is not readable from here, and the cause is the owner's to check.

### Round 14, first batch — every writer of the money, and the halalas a display setting was taking (2026-12-05 11:42 UTC)

Heads `67d67219` (`gcc/r14-the-points-stay-in-their-market`, PR 217 draft, fast-forwarded into `gcc/r14-integration`) and the
top-up repair on `gcc/r14-a-top-up-credits-what-was-paid`. Full report:
`handoffs/2026-12-05-1142-round-14-every-writer-of-the-money.md`.

**MET 1,540 / CODED 130 / MISSING 89.** `check_citations.php` `unresolved: 0`.

**GCC-15 slice 4 is complete, and the scope error that nearly shipped is the lesson.** The slice was wired through two wallet
writers. There are **five** copies of one wallet write and **two** of one points write; wiring some and not others would have
been worse than wiring none, because a listed market's top-up landing in its account through one path and only in the one
`users` column through another puts the two figures permanently out of step, and the backfill's reconciliation is what would
then be wrong. All seven read the market off the **ledger row**, apply through `MarketBalanceAuthority`, and judge a debit
through one method, `balanceToJudge()`.

**Rules this pass adds:**

- **Count the writers before wiring one.** `grep -rln "new WalletTransaction("` answers in a second what a careful reading of
  one writer never asks. The same question for the points ledger found two.
- A guard that names the writers it knows is the half that survives the next copy. The inventory fails when a file writes
  `wallet_transactions` or `loyalty_point_transactions` and is not in it, or is in it and does not ask the authority — so a
  sixth writer fails a test instead of quietly being the unwired one.
- **A flag that means two things is not a lever.** `amountInUsd` says both "this figure is in the unit you store" and "settle
  the balance to two decimals". The first was wanted for the gateway top-up and the second is wrong for it: the stored figure
  is 26.666667 of a unit for a 100 riyal payment under E-V2's correction, and settling it read the account back as 100.01
  riyals instead of 100. `WhatAPaymentIsWorthTest` caught it. The rate is applied on its own instead —
  `defaultCurrencyRate()`, which the till lane had already lifted out of `usdToDefaultCurrency` for the same reason.
- **A display setting had been taking money.** `usdToDefaultCurrency()` floors at `decimal_point_settings`, the number of
  decimals an operator chose to SHOW; the admin field's minimum is 0, and at 0 a customer charged 100.50 riyals was credited
  100 — and fell under a bonus band that starts at 100.50, so the loss cost the band as well as itself. The repair is in the
  CALLER, so no till, admin page or checkout changes and the writers' arithmetic is untouched, which is what makes it narrow
  enough to make while open financial decision 1 is still open.
- **CI is now a settled fact, not a wait.** 16 runs queued, **0 in progress**, oldest 2026-12-04 22:43 UTC, while GitHub
  reports Actions operational and the queued jobs ask for plain `ubuntu-latest`. Nothing in the workflow can change that, which
  also retires the proposal to trim the engine matrix on drafts. The three non-test gates were run locally over the whole
  `main`..integration diff instead and all pass; `docs/gcc/MERGE-TO-MAIN-GATE.md` records steps 1 to 6 of the owner's nine.
  **WITHDRAWN THE SAME DAY, 13:30 UTC, and the way it was wrong is the lesson: I read the QUEUE and concluded about the
  OUTCOMES.** Reading the completed runs instead shows that runs do execute. Run `47466177886` was created 02:13, started 04:07,
  finished 11:23, and **56 of its 58 jobs succeeded** -- `Strict-mode tests, MariaDB 11.4.2` at 7,279 tests / 30,923 assertions
  among them, with both engine migration-apply jobs and every sales-channel group on both engines. Its two reds are the
  Deployment overlay, red by design, and one branch-specific shape failure that later work closed. What is true is that the queue
  is hours deep and effectively serial -- jobs wait 2 to 9 hours for a runner, and each push cancels the earlier run in its
  concurrency group, which is what made the queue look permanently stuck. **A queue reading is not an outcome reading, and the
  error ran in the direction that lets unverified code through**, which is the one direction a wrong CI claim must never run.

### Round 14, second batch — the undecided figure was also overcharging the card (2026-12-05 13:10 UTC)

On `gcc/r14-a-top-up-credits-what-was-paid`, answering the owner's point 4 of this round: the known `multi_currency` financial
defect must not reach an active money path, and must stay disabled behind a clear guard until the money-unit model is decided
and the fix is proven.

**What the defect was recorded as, and what it actually is.** E-V1 recorded it as a WALLET misreading: under `multi_currency` a
100 riyal top-up stores 100 where 26.67 is what 100 riyals is worth, so every screen reads the account back as 375. Tracing the
money paths to guard them found the other half, which nothing had recorded: on the **start** of a top-up the same conversion
does not misread an account, it **charges the card 375 riyals for a 100 riyal request**. The amount is converted into the
default currency and then handed to `usdToAnotherCurrencyConverter`, which converts it a second time. Two tests on this branch
had the figure as an expectation — `['currency' => 'SAR', 'amount' => 375.0]` for a top-up of 100 — recorded as today's
behaviour by a case whose subject was the gateway currency guard, where nobody reading it was looking at the amount.

**The guard.** `WhatAPaymentIsWorth::storedUnitsWhereMoneyMoves()` computes BOTH readings and refuses rather than answering
where they disagree: `PaymentConversionNotSettledException`, carrying the amount, the currency, the path and both figures, with
`Log::critical('payments.stored_unit_is_not_settled', ...)` beside it. It fails closed and leaves nothing behind — the refusal
happens before `WalletTopUpRegister::creditOnce`, so no balance moves, no ledger row is written, no register entry is made, and
the payment it refused is still creditable the moment the reading is settled. Three configurations pass through untouched and
they are every configuration this platform runs in: `single_currency`, a dollar payment or a dollar-default store, and the
correction switched on, which IS the owner taking the decision.

**Rules this pass adds:**

- **A figure nobody has decided is worse on the way out than on the way in.** The audit trail of a wrong credit is a row
  somebody can read; a card charged 3.75× is the customer's money gone through a gateway. When a conversion is pinned as
  undecided, look for its outbound site before its inbound one.
- **A pinned defect is not a guarded defect, and the test that pins it is not the test that proves the guard.** The two
  end-to-end pins were rewritten rather than deleted: they still read the 100 and the 375 off the arithmetic, where nothing
  moved, and then assert the refusal and the untouched account. A pin that asserts a wrong figure is still reached is a
  statement that the path is live.
- **A test whose subject is not the open decision still has to declare which reading its figures are in.** Three cases in
  `GatewayRefusesACurrencyItCannotTakeTest` were about the currency guard and were silently carrying the overcharge as their
  expected amount. They now call `theStoredUnitOfAPaymentIsSettled()` and expect the 100 the customer asked for; one of them
  additionally pins the refusal, so the 375 stays on the record as the figure that is refused.
- **Guard the paths that move money, not the paths that read.** The catalogue's price-range filter uses the same conversion and
  is deliberately NOT refused: a bound that misreads shows the wrong products and moves nothing. The inventory in
  `NoMoneyMovesAtAnUndecidedFigureTest` is what keeps that distinction honest — every file naming either reading must be listed
  with its reason, and every file listed as a money path must name the guard.

**Teeth:** neutering the comparison so the guard never refuses fails 6 cases across three files; putting a money path back on
the unguarded `Convert::usdPaymentModule` fails 6 of the 10 in the new file, the inventory case among them.

**Not fixed, and the wording is why.** E-V1's "a conversion credits what was paid" stays MISSING: a conversion that refuses does
not credit what was paid. Under `multi_currency` adding funds is now unavailable rather than wrong — the safe state, not the
answer. The answer is open financial decision 4 and it is the owner's.


## Round 17 — one half-question, asked in thirteen places (2026-12-07)

A guest checkout files its order under an id from `guest_users`' own auto-increment counter, and that counter starts at 1
exactly as the customers' does. So the same integer names a registered customer and a guest, `orders.is_guest` is the only
column telling them apart, and `Order::scopeOwnedByCustomer()` — which asks both halves — was already in the repository, used
by the cancel route of the two files whose other reads did not use it.

**Where the question was asked by half**, thirteen places in four commits: the website's ongoing-order check (1); five reads
that answer a signed-in customer about ONE order — the seller panel, the delivery-man panel, "track my last order", the app's
whole order and its status timeline (5); the ownership decision of `track_order`, on the app and on the website (2); and five
methods that count how often a customer has used a coupon — the seller app's `check_coupon`, both tills' `getCouponDiscount`
and the customer API's two coupon lists (5). Every one of them matched `customer_id` alone.

**What the tracking read turned out to be.** `from_order_details == 1` ran OUTSIDE the if/elseif chain and overwrote the
decision above it, so on the website — where `auth('customer')` is the caller's own guard — it opened guest N's order for
customer N **with no telephone number asked at all**; the same line could also close a guest order the telephone check had just
verified. On the app the id came from `auth('customer')`, which a bearer token never fills, so the app's track-order screen was
refused — a dead read another file had already pinned as an unendorsed defect, and closing it is what made that pin a proof.

**A fixture was hiding it.** `TrackOrderByCustomerPhoneTest` was the only place in the repository that declared
`order_details.customer_id` and filled it — a column `order_details` has not got. SQL resolves an unqualified name in a
correlated subquery outwards, so `whereHas('details', fn => where('customer_id', …))` compiles to a filter on
`orders.customer_id`: the fixture made the wrong query look like the right one. Both new files now assert
`Schema::hasColumn('order_details', 'customer_id')` is false, so the premise cannot be re-invented without a red test.

**The coupon counts were wrong three ways, not one.** Besides the guest id: the three copies outside the customer API counted
order ROWS, so one checkout of three vendors spent three of the customer's uses, where `countCouponUses` groups by
`order_group_id` and spends one; and those same three filtered on `customer_type = 'customer'`, which reads like the guest
filter and is not one — all four writers of that column write that same word for a guest order, so it excluded nothing. A fifth
count, in the plain coupon list, counted nothing at all: it declared a `withCount` and then selected the table's columns, which
dropped the subquery, so `order_count` never reached the answer.

**And the round's last red was an engine reading its own quotes.** `Order::latestEditHistory()`'s `where` names two return
columns of `order_edit_histories` that the settlement reads nowhere, and the shared fixture declared only the due pair. SQLite
reads an identifier in double quotes that resolves to no column as a STRING LITERAL, so `"order_return_amount" > 0` compared
the word with zero, was false, and the suite was green on a table missing two columns; MariaDB refused the query and failed the
two prepaid cases of `TheSettlementOfADeliveryTest`. The pair is declared with production's own shape.

**Rules this pass adds:**

- **A scope that already exists is the cheapest fix and the hardest to find.** `ownedByCustomer()` was written for the cancel
  route and left there; four reads in the same two files asked the question by hand. Before writing a condition about ownership,
  grep for the scope that already asks it.
- **A fixture that invents a column proves the opposite of what it claims.** Where a test declares a table itself, assert the
  columns production does NOT have as well as the ones it does, or the fixture is free to make the defect pass.
- **A mutation against the scanner is not a mutation against the guard** (round 13's lesson, in a new shape): restoring an old
  query must be killed by the test that drives the ROUTE, not only by the source guard that reads the method body. Both were
  measured here, one per site.
- **A source guard is what holds a surface nobody drives.** The two tills' coupon route has no test — its answer renders a Blade
  partial that wants half the settings table — so a guard reads the two method bodies instead: each asks the one rule and holds
  none of the three faults. That is weaker than a route test and much stronger than nothing.
- **A dead query reads as a working one.** The discarded `withCount` had been in that list for years and anybody reading the
  method would have said the list counted uses. Measure an answer's keys before trusting its query.
- **A green SQLite suite is not evidence the columns exist.** SQLite reads an unresolvable double-quoted identifier as a string,
  so a query naming a column the fixture lacks is answered rather than refused, and the clause is silently false. Only the
  MariaDB and MySQL cells can prove a fixture carries what the code names; when a fixture declares a table a relation reads,
  declare every column that relation's own `where` names, not only the ones the test reads.

---

## Round 17, second half — guest identity is checked, the seller mirror is fixed, and the round is merged (2026-12-08)

The first half of this round, above, repaired thirteen reads that asked a half-question. The second half closed the ways a
fourteenth could be added, fixed the same shape on the seller side, and merged the round.

**The census that holds the family.** `tests/Feature/Security/EveryReadOfAGuestBearingTableAsksBothHalvesTest` reads every
statement in `app/` and `Modules/` rooted at one of the four tables that actually carry `is_guest` — `carts`, `orders`,
`shipping_addresses`, `abandoned_cart_reminders` — and requires each to name `is_guest` or one of the scopes that asks both
halves. Scoping it to those four tables is what makes it cheap and precise: 334 raw `customer_id` query sites in the
application narrow to 8 hits and 2 exemptions. The exemptions are keyed by **the statement's opening line of code**, not by a
line number, so neither drifts quietly: the gateway-callback recovery read in `module-helper.php`, and
`SectionDataResolver`'s `->distinct()->count('customer_id')` marketing figure. A third case asserts the census reads more than
200 statements, because a census that matched nothing would pass whatever the code did. Lines whose trimmed start is `//`,
`*`, `/*` or `#` root nothing — a census that read them would report its own documentation.

**Guest identity is now checked rather than assumed.** Every route that takes a caller's `guest_id` asks
`GuestIdentifier::isIssued()` whether it is an identity this shop could have issued, and both cart writers pass the
caller-named fallback through `idNamedByTheCaller()`, answered 0 — nobody — for anything the shop never handed out. The
reproducer that found it stays as the record of what the COLUMN does with a non-numeric id, because the column is unchanged
and a second writer could reach it again.

**A census of the seller API, with its doors listed one by one.**
`tests/Feature/Security/EverySellerApiRouteAsksWhoTheSellerIsTest` accepts either a route-level gate or the handler's own
source asking who the caller is, because v2 and v3 answer that question in different places: v3 declares `seller_api_auth` on
its groups, v2 opens each handler with `Helpers::get_seller_by_token($request)`. Fourteen routes ask nobody on purpose and are
listed individually with their reasons, not matched by a path pattern — `api/v*/seller/auth/*` holds routes that DO need a
token, and a pattern would exempt those the day one is added. The census is deliberately the weaker, complete statement: no
route answers without asking at all. It does not claim that asking is the same as scoping, and it is silent about a suspended
account, which is open owner decision D20.

**The seller mirror of the same confusion.** `orders.seller_id` is a foreign key when `seller_is = 'seller'` and the ADMIN's
id — 1 — when it is `admin`, because `CartManager` writes `($product->added_by == 'admin') ? 1 : $product->user_id`. So
`Seller::orders()`, asking by the id alone, handed the platform's own in-house sales to whichever vendor registered first.
The relation now asks both columns, as `product()` and `coupon()` beside it already did. The proof is taken on the real route
the shop list uses — `GET /api/v1/seller/list/all`, where the in-house shop appears as a pseudo-seller of id 0 — and not only
at the relation, because the count a shop card shows is the customer-visible half of the defect.

**The citation checker now follows all three repositories.** `--repo-root=<repo>=<path>`, repeatable, hands it a checkout of
a Flutter repository; without one a citation of that repository is **counted and reported unfollowed** rather than failing,
which is what keeps a one-repository CI job green while the figure stays honest about what was checked. With both checkouts
given: **11,719 citations followed, 0 unresolved** (lavkoo 9,263 at `7f42777`, lavkooapp 1,434 at `0df8b09`,
lavkooappseller 1,022 at `8ea0092`). This closes a gap `axis-m`:1298 had named against itself — a fifth of the citations were
counted and never followed. The own-repository figure is byte-identical to before, so the job that reads one repository is
unchanged.

**Three criteria moved CODED → MET on run
[47997229481](https://github.com/fullstackfull/lavkoo/actions/runs/47997229481) (head `0330e72d`)**, each naming the job it was
read in rather than taking a lane's word: E-03 (one writer for `wallet_balance`, one for `loyalty_point`) on
`Fulfillment + security tests, MariaDB 11.4.2` and `Wallet tests, MariaDB 11.4.2`; E-113 (a ledger row names the order,
payment or refund behind it) on the four `Tests, SQLite` jobs, whose two shards are complementary — one `--filter`, one
`--exclude-filter` — and between them run the whole suite; and `axis-m`:856 (the migration register's guard) on
`Strict-mode tests, MariaDB 11.4.2 (fulfillment, costs and the rest)`, the job `ci.yml` names `tests/Unit/Ci` in. That last
card recorded "7 tests" and the guard is **9 tests / 671 assertions**, so the real figure is written down rather than left for
a later reader to re-derive against a stale one. No code changed for any of the three: the citation is the whole of it.

### The round is merged

**[PR 226](https://github.com/fullstackfull/lavkoo/pull/226) merged into `main` as `6e6d4ea4`** — a true merge commit, not a
squash, so all 117 commits of the round are preserved. Final head `cffeb829`, run
[48007819168](https://github.com/fullstackfull/lavkoo/actions/runs/48007819168): **60 jobs green**, and the only two failures
are `Deployment overlay (artifact, deploys nothing)` and `What this change asks of a deployment`, which fail by design on a
branch and are explained in the PR's own single comment. After the merge the branch's net diff against `main` is empty and
**lavkoo has 0 open pull requests**. Both Flutter repositories are also at 0 open pull requests with green `main`
(`lavkooapp` at `aa2cbc87`, `lavkooappseller` at `142feb57`), which is the correction this round applied to two
app-main evidence cards that still recorded a formatting red.

**Figures after the round: 1,557 MET, 131 CODED, 81 MISSING of 1,769 criteria over 359 requirements.** In code is unchanged at
1,688, which is what a CODED → MET flip should do to it. `EXECUTIVE_ASSESSMENT.md` is regenerated from `count.php` and dated
2026-12-08.

### What the 131 remaining CODED rows are actually waiting on, counted rather than assumed

| what holds it | rows |
|---|---:|
| an explicit `STAYS CODED` with its reason on the card | 12 |
| an owner decision, or a finance or legal review | 30 |
| production or staging access | 18 |
| a device or a native reader | 2 |
| no test file named on the card at all | 44 |
| other — read individually | 25 |

**Of the 42 rows that name a test path which exists, 18 already cite a run and all 24 that do not carry an explicit hold.**
So no row in this set is one CI run away; the three that were are the flips above.

**The largest remaining item that is genuinely code and not a decision is `axis-a`:228** — every table having a recorded
owner scope. `docs/gcc/table-ownership.json` classifies 180 tables with twelve named scopes and is machine-checked, but
**107 model tables have no entry**, among them `users`, `shops`, `sellers`, `transactions` and `shipping_methods`. (Those two
figures are the corrected ones: the card this paragraph was read from still said 161 and 119, and the round-18 section below
says why.) They are
absent for a structural reason: the platform's original schema arrives from `installation/backup/database.sql`, which is
gitignored and not in the repository, so a migration-source scan cannot see those tables, and the register's own guard
`test_the_register_speaks_only_for_the_tables_this_repositorys_migrations_create` **fails if the register starts classifying
a dump table**. Closing it therefore means changing that boundary deliberately and making about 119 per-table ownership
judgments — judgments that drive tenant isolation, so each is a security decision and not a bookkeeping one. A further 70 of
the 161 are `inherited`, which the register itself calls a scope NOT decided. That is the shape of the work, measured, for
whoever takes it next.

### What this merge is not

It is not a deployment and not a release. The overlay is an artifact that deploys nothing; G0 remains open; no production
database, payment, shipment or credential was touched in this round; and no seller app version changed. Production deployment
stays a separate stage from merging to `main`, exactly as the standing authority at the head of this file requires.

---

## Round 18 — the ownership register had never read the modules (2026-12-08)

Round 17's record, above, named `axis-a`:228 as the largest remaining item that is code rather than a decision, and sized it as
about 119 per-table judgments on the dump's tables. **Part of that was not the dump at all. It was a blind spot in the guard.**

`TableOwnershipTest::migrationFiles()` globbed `database/migrations` only. `Modules/` holds four self-contained mini-apps that
ship their own migrations — fourteen files — and every one of this file's four scans was blind to them. So **eleven tables that a
migration of this repository creates had no recorded owner scope**: `ai_settings` and `ai_setting_logs` (AI); `blogs`,
`blog_categories`, `blog_seos`, `blog_translations` (Blog); `taxes`, `system_tax_setups`, `tax_additional_setups`, `taxables`
and `order_taxes` (TaxModule). The register's own promise — "the owner scope of every table a migration of this repository
creates" — could not see that it was unkept, because the thing that would have noticed was reading the wrong directory. **DECISIONS
guardrail 3 was blind in the same place**: its blanket-`country_id` scan read the same glob, so a module migration could have
added one for a year without a red test. So could an unreadable `Schema::create` have escaped the `declares` map.

**The eleven are classified from their real `Schema::create` columns, read rather than guessed.** `taxes` and
`system_tax_setups` each carry their own indexed `country_code` and are `country` — a null row there is the platform-wide default
the single-market platform had, which is why the column is the owner and not a key into a `countries` table that
`ARCHITECTURE_AS_BUILT` records as NOT BUILT. `taxables`, `tax_additional_setups` and `order_taxes` are `derived` through
`system_tax_setup_id`; for `order_taxes` that is a deliberate choice among three candidates, because it is the only one of them
that is neither nullable nor polymorphic (`order_id`/`order_type` and `seller_id`/`seller_type` are both). `ai_settings` is
genuinely `global` — a provider credential is not a thing a market has one of — and `ai_setting_logs` is `seller` by `seller_id`.

**The Blog module's four needed a scope that did not exist, and inventing one was the honest move.** They carry no owner key of
any kind, and nothing in `Modules/Blog` reads a storefront, market or country — the model's only global scope is `translate`. So
`global` was unavailable: its definition claims there is nothing per country to carry, and for editorial content across six
markets that is exactly the open question. `inherited` was unavailable too: it is frozen by name and means the dump's tables, and
adding to it would break the one promise that bucket makes, which is to shrink. A twelfth scope, **`module_unscoped`**, says what
is true — the module was written before the six-market question was asked of it, and the answer is open — and it is **frozen at
those four exactly as `inherited` is**, with `test_nothing_new_is_filed_as_module_unscoped` refusing a fifth.
`test_the_scan_reads_the_modules_own_migrations` keeps the widening from silently reverting, which would otherwise leave every
other test here passing over the blindness it was widened out of.

**Teeth, three mutations, each killed by the right test and each naming its file and line:** narrowing the glob again fails three
tests (the classification scan, the modules-are-read scan and the boundary scan); filing a twelfth table `module_unscoped`
without freezing it fails the frozen test; and a probe `country_id` planted in `create_taxes_table.php` is reported by guardrail 3
at line 21 — which it would **not** have been the day before.

**Figures corrected rather than restated.** The register holds **180 tables** under **twelve** named scopes, of which **74 are
undecided** (70 `inherited` plus the 4 new `module_unscoped`), and **107 model tables** still have no entry. The card and the
round-17 paragraph above both said 161 tables and 119 unrecorded; those were stale by a round, and both are fixed. What remains
of `axis-a`:228 is what it always was and no more: 107 of the dump's tables need a per-table ownership judgment, and the boundary
test still refuses to let the register pretend otherwise.

**The rule this pass adds.** *A guard is only as wide as its glob, and a narrow glob fails silently in the one direction nobody
checks.* Four scans in one file shared a single directory list, and all four were wrong together — so the test that proves the
list is wide enough is worth as much as the scans themselves. Where a guard enumerates sources, assert what it must find, not
only what it must not.

---

## Round 18, second finding — a module's money column answered as a string, and three fixtures six decimals short (2026-12-08)

Widening the ownership register's glob, above, put the modules' eleven tables in view for the first time. Reading their real
`Schema::create` columns to classify them turned up three defects in `Modules/TaxModule` that nothing was looking for.

**One money column of four was uncast, and it is reached.** `order_taxes` declares `tax_rate`, `tax_amount`,
`before_tax_amount` and `after_tax_amount` all as `double(23, 8)`. `OrderTax::$casts` named three of them and not `tax_rate`.
Without a cast the driver hands a floating column back as a string and Eloquent passes it through, so the seller app's VAT
report received `"tax_rate": "15.00000000"` beside `"tax_amount": 7.5`. It is not a dead field:
`Modules/TaxModule/app/Http/Controllers/Api/v3/VendorTaxReportController` eager-loads `orderTaxes.tax` and returns the rows, and
`lavkooappseller:lib/features/vat_management/domain/models/vat_report_model.dart:414` parses it. That is
`OrderMoneyColumnsAreAllCastTest`'s own defect — the one it was written for on `orders.edit_due_amount` — on a table that guard
does not cover, because it reads `orders` and this one belongs to a module. `Tax` was already casting the same column on its own
table, which is what made the omission visible once the columns were read side by side.

**Adding the cast changes the field's JSON type, and that was checked before it was done.** The seller app reads it as
`double.tryParse(json['tax_rate'].toString())`, which accepts a string and a number alike, so the change is safe in the
direction it moves — and it moves the answer towards its three siblings rather than away.

**Four casts named columns that no migration creates:** `tax_percentage` and `store_id` on `OrderTax`, `is_default` and
`is_included` on `TaxAdditionalSetup` — the last two are `system_tax_setups`' columns, not its own. A cast for an attribute that
does not exist never fires, so not one of them was doing harm, which is exactly why not one of them was noticed. They are a
fixture that invents a column by another route: a reader who believes them looks for columns that are not there.
`CalculateTaxService::calculateTax()` already did believe them — its `if ($storeData)` branch assigns `country_code` and
`store_id` on a new `OrderTax` and saves, and `order_taxes` has neither, so the save would be refused with `Unknown column` and
the sale around it would roll back. It has never happened because the one caller in this repository,
`Modules/TaxModule/app/Http/Controllers/Api/V1/TaxController`, passes `storeData: false` explicitly, and production's rows come
from `OrderManager::getAddOrderTaxDetails()`, which names only real columns. **The branch is pinned, not deleted**: the module is
vendor code a later update may rewrite, and deleting a branch to make a test pass hides what the next person needs. A case states
it instead, so the day someone passes `storeData: true` — or adds the two columns — a test says which half they have done.

**And three fixtures built a money column six decimals narrower than production.** `taxes.tax_rate` is `double(23, 8)` in the
migration. `BuildsOrderPipelineSchema`, `BuildsApiAddressSchema` and `BuildsStorefrontAddressSchema` each built it
`decimal(8, 2)`, so a rate of 7.125% truncated to 7.13 in those fixtures and stayed whole in production, while
`BuildsTaxModuleWorld` built it faithfully. `BuildsApiAddressSchema` is the clearest evidence of how: in that one file
`order_taxes.tax_rate` is a faithful `double(23, 8)` and `taxes.tax_rate` is `decimal(8, 2)` — the same column name, typed from
memory twice, two different shapes. All three are corrected to production's declaration.

**Why the guard that exists for exactly this could not see them.** `HarnessMoneyColumnsMatchProductionTest` promises that every
money column the harness builds is at least as wide as production's, and it does read the modules' migrations — it lists all
three directories. But `MoneyColumnPrecisionScanner` is written for `decimal` and `unsignedDecimal`, and **every money column of
`Modules/TaxModule` is a `double`**, so those columns have nothing on the production side of the comparison and their fixtures
were never checked. Rather than rewrite 581 lines of token scanner for a second type, the new test compares the TEXT of both
declarations for the modules' tables only — the same technique, the same no-database property, over the tables it already reads.

**`tests/Unit/Architecture/EveryCastOfAModuleModelNamesAColumnThatExistsTest`**, 5 cases: every cast names a real column; every
money column is cast; a fixture matches production's declaration; the dead branch still names two absent columns and its caller
still passes false; and the scans read something, so their silence means something. **Teeth, two mutations:** restoring
`tax_percentage` is caught by name with its table, and dropping the `tax_rate` cast is caught as "does not cast
`order_taxes.tax_rate`, which a migration declares as money".

**No criterion is flipped by this.** It is a defect fix and a new guard, not evidence for an acceptance criterion, and the MET
count is unchanged at 1,557 on purpose.

**The rule this pass adds.** *A guard scoped to a type is as narrow as that type.* The column guard read `decimal` and the money
of a whole module was `double`; the register's scan read one directory and a whole module's migrations were elsewhere. Both held
for a year. When a guard filters by type or by path, the test worth writing beside it is the one that proves the filter still
matches the thing being guarded.

## Round 18, third finding — the register recorded what this programme CREATES, and so missed what it DECIDES (2026-12-08)

`axis-a`:228 (A1-10, "an owner scope for every table") has carried the same account of its remaining work for three rounds: the
ownership register speaks only for the tables this repository's migrations create, the platform's core tables arrive in
`installation/backup/database.sql` which is not in the tree, and so **107 model tables have no entry and need a per-table
judgment**. That boundary is real, it is asserted by a test of its own, and the figure is right — counted again here with
Laravel's own `getTable()` over every Eloquent model of `app/Models` and the four modules: 253 distinct tables, 107 unclassified.

Asked a narrower question, the account turns out to have been true of 99 of them and **false of eight**.

| what this repository's own source says | tables |
|---|---|
| no migration block anywhere in the 431 migrations of this tree; model file arrived in the first commit (2026-11-04) | 71 |
| a block exists, and it adds no owner column | 28 |
| **a migration of THIS programme gives it an owner column** | **8** |

The eight are `products`, `orders`, `coupons`, `themes`, `shipping_methods`, `redirects`, `admin_wallets` and
`vendor_ledger_entries` — ten decisions, because `products` and `orders` are each given two: `storefront_country` for the market
and `legal_entity_id` for the selling company. Every one is a decision taken in this repository, by a migration named in the
register's new section, and acted on in production code — `StorefrontCatalog`, `OrderStorefrontSnapshot`, `CouponCountry`,
`StorefrontShippingMethods`, `LegalEntityRegistry`, `VendorLedger`, `PlatformWalletChain`. None of them was in the register.

Not because the judgment was open. Because the register's boundary is *created here*, and a migration that adds a column to a
dump table does not create the table. The card had noticed exactly one of the eight — `shipping_methods`, with the parenthetical
"that last one carries `storefront_country` already, and is still unclassified" — and read it as an illustration of the boundary
rather than as a set to be closed. So the machine-readable record of A1-10 was missing the programme's own most consequential
ownership decisions while the code enforced them.

**What was done.** A section of its own, `given_an_owner_by_this_programme`, with one entry per owner AXIS, each naming the
scope, the column, the migration that adds it and a reason taken from that migration's own docblock. `tables` is untouched, so
the create scan still speaks only for creates and the boundary test still refuses a dump table there. Three new cases make the
SCAN the authority rather than the list: a ninth table given an owner column fails until it is recorded, an axis that names a
column the table has not got or credits the wrong migration fails, and a recorded table fails the day a migration starts
creating it — it belongs in `tables` then.

The scan had to learn three things to be right, each after being wrong: a table named `self::CONST` (this programme's house
style — `2026_11_26_100000` names `orders` that way); a COLUMN named by a constant, which `storefront_country` usually is, so a
literal-only scan found none of the eight; and only methods that CREATE a column, since `->index('seller_id', 'idx_orders_...')`
and `->dropIndex('idx_orders_customer_id_status')` otherwise read as ownership decisions and put `shops`, `reviews` and
`withdraw_requests` on the list.

Teeth, four mutations each killed by the right case and each restored: dropping `shipping_methods` names it; pointing `orders`'
company axis at `country_code` reports what the migrations actually add; deleting `products`' company axis reports
`legal_entity_id` as unaccounted for; filing `orders` in `tables` fails three tests at once. The guard is 11 tests and 103
assertions, up from 8 and 67.

**No criterion is flipped.** A1-10 asks for every table and 99 still have no recorded scope, so the MET count stays at 1,557.
What changes is what the card tells the next account: the remainder is 99 tables, of which 71 this repository holds no schema for
at all — those need the production schema, which is forbidden here, and guessing at them is the one thing the card has always
warned against — and 28 that a reader of this tree could genuinely decide.

**The rule this pass adds.** *A register that records only what it creates cannot see what it changes.* The boundary was stated
honestly and tested, and it still hid eight decisions that were already made, already enforced, and already in this repository's
own migrations. When a record defines its scope by how a thing came to exist, the question to ask next is what it does to the
things it did not create.

---

## Round 18, fourth finding — nine criteria were already covered and the trackers still said `none` (2026-12-08)

**What was measured.** Every `(7) Tests` row across the thirteen axis trackers that reads `none`, checked against the three
repositories as they stand. The starting count was **101**. Fifteen of them named a test by name, which is only possible if
somebody had the test in mind, so each of the fifteen was read with the file it names.

**My first reading of that was wrong, and the correction is the finding.** I took "names a test that exists" to mean "the row is
stale", which over-counted by more than half. About half of the fifteen name an existing test *precisely in order to record that
it does not cover the claim* — `axis-d`:254 says the `callbacks` route "is not asserted at route level"; `axis-d`:369 says the two
Dart tests "neither build the cart or checkout screen"; `axis-f`:40 says `StorefrontCacheScopeTest` "calls
`StorefrontThemeRenderer::flush(['home'])` directly", which is not the scheduled path the criterion asks for; `axis-h`:356 says the
accounts test "offers Amazon and Trendyol only"; `axis-i`:444 says the readiness test "never reads `published_at`". Those rows are
doing their job. Deleting them would have destroyed the most useful thing a `none` row can say: *which* part is uncovered.

**What was corrected.** The nine whose own verifier note affirms coverage, each with a count taken from the file rather than from
memory, and each citing main's four green SQLite shards of run `48025894187` on `6e6d4ea4`:

| row | what it now cites |
|---|---|
| `axis-b`:160 | `ProductGalleryCountryTest` 8 tests / 17 assertions |
| `axis-d`:20 | `OrderStorefrontSnapshotTest` 19/26 + `StorefrontCheckoutSnapshotTest` 10/73 |
| `axis-d`:113 | `StorefrontCurrencyTest` 34/66 + the same snapshot test |
| `axis-d`:137 | `OrderStorefrontSnapshotTest` |
| `axis-d`:164 | `OrderTaxRecordedAtPlacementTest`, twelve cases — and the one dimension they all missed, closed below |
| `axis-i`:539 | `StorefrontLegalAcceptanceTest` 13/29 — the row had said 8 |
| `axis-m`:371 | `CiSalesChannelSplitCoversEveryTestTest` 2/8 |
| `axis-m`:1120 | `ProductCodeDocTest` 8/67 + `StaffScopeDocTest` 16/337 + `StaffScopeDocsTest` 4/37 = 28/441 |
| `axis-j`:362, `axis-f`:328 | corrected as **PARTLY** stale, which is the honest answer: `release_version_test.dart` covers `UpdateGate.isRequired` and `AppConstants.appVersion` but not `UpdateScreen`; `AdminHandlerAllowlistsTest` covers the builder's media-upload permission but not the screens |

**The real gap this found.** `axis-d`:164 said no test creates a tax setup. Twelve cases already did. But all twelve read the row
through `orderTaxRows()`, which casts `(float)`, so every one of them pins the tax **value** and not one can see its
**representation**. Laravel's MySQL connector leaves `PDO::ATTR_EMULATE_PREPARES` at PDO's default, so MySQL and MariaDB answer a
`double(23,8)` column as a *string* while SQLite answers a number — a defect of exactly the kind that cannot be reproduced on the
engine the suite runs on by default. A thirteenth case asserts `tax_rate`, `tax_amount`, `before_tax_amount` and
`after_tax_amount` are floats and `system_tax_setup_id` an int, with no cast in its path, and asserts the two rows exist first so
the types are never asserted of nothing. It is green locally on SQLite; the judges are CI's MySQL 8 and MariaDB 11.4.2 Address
jobs, and the docblock says so rather than claiming the local pass settles it.

**Count after this pass: 92 `none` rows, 6 naming an existing test, and all six deliberate.** Every row in the trackers that names
a test now either cites it as coverage or states in its own words which part of the claim the test does not reach. 86 name no
test at all, and those are the genuine remainder.

**The rule this pass adds.** *A stale record and a precise one look identical from the outside.* Both say `none` next to a test
name. The difference is only in the sentence after it, which no script can read — so the measurement had to be nine files opened
and read, and the mechanical count was wrong in the direction that would have flattered the result.

---

## Round 18, fifth finding — a criterion left CODED because a reviewer sampled where a census was needed (2026-12-08)

**What was measured first.** The 131 CODED criteria, asked a narrower question than round 17's: which of them name no test that
exists? **52**, of which 33 carry no hold word. Reading those 33 individually is where the value was, and two readings corrected
me before any code was written:

- **D1-10's two CODED refund criteria are not waiting on a test.** Each states substantive reasons at length — off behind two
  switches, 2 of 6 money paths wired, four shapes that answer null, and the refund-time rate still an input to what the buyer
  RECEIVES — and the second raises a question only the owner can answer: *is a refund owed the money at the moment it is paid, or
  the purchasing power of the original payment?* My hold-word scan missed all of that because the reasons are written in prose, not
  in keywords. Nothing was written for D1-10.
- **B-05's marketplace criterion WAS waiting, and its card said exactly what for:** "the reviewer did not re-derive the marketplace
  half independently, and this is a draft on an unmerged base behind a switch that ships off."

**Both of those reasons are now gone, and the first was closed by doing the thing it asked for.** `ChannelAccountCountry`
(`7df7b0f0`) and `ProductCodeScope` (`fe611b96`) are both on `origin/main`, so the base is not unmerged. And the marketplace half
is now derived rather than sampled.

**The gap, stated as a number.** `ChannelAccountCountry::AMAZON_MARKETPLACES` holds 20 marketplace ids: 2 Gulf, 18 foreign.
`ChannelProductMatcherCountryTest` exercises the Egyptian, Turkish and United States ones. **Three of eighteen is a sample.** The
other fifteen — Canada, Mexico, Brazil, Britain, Germany, France, Italy, Spain, the Netherlands, Sweden, Poland, India, Japan,
Singapore, Australia — sat in production code untouched by any test.

**Why that mattered, in the production docblock's own words.** The list is the only thing that tells a FOREIGN marketplace from an
UNKNOWN one, and the two have opposite consequences: a foreign one is proposed nothing, because we hold no catalogue there; an
unknown one has no country, nothing narrows it, and every country's copy of a shared code becomes a candidate for its listing. One
line missing or wrong moves an account from the first state to the second, which is the cross-country catalogue mixing this axis
exists to prevent, reached through a typo in a 14-character string no test read.

**What was built.** `tests/Feature/Catalog/EveryAmazonMarketplaceIsAccountedForTest.php` reads the constant out of the production
class by reflection and generates ONE CASE PER MARKETPLACE, so it holds no second copy of the list and cannot drift from it. The
constant stays private: a public accessor would be production code changed for a test, and the point is to measure what ships.
Which countries the platform serves is read at runtime from `ProductCountry::options()`, so a seventh market moves the
expectations instead of making them stale. Three outcomes held apart, because a test where everything answers "nothing" proves
nothing: served country → SUGGESTED, that country's own product and no other; unserved → UNMAPPED, no product and no suggestion;
an id the list does not hold → CONFLICT. **42 tests / 143 assertions green on SQLite 8.3 and on MariaDB 10.11.14 under
`DB_STRICT_TESTS=1`** (60 tables in `information_schema`, so the real server answered), with `tests/Feature/Catalog` 557 / 1,601
green beside it.

**Teeth, and the mutation that is NOT caught.** Three mutations applied to the production constant and reverted, the file left
byte-identical to HEAD: dropping the Australian line **fails** the count; labelling Egypt's marketplace `SA` **fails** the
served/foreign split; **mistyping one character of the Japanese id PASSES.** That third result contradicted what I had already
written in the file's docblock, and the docblock was corrected rather than the claim quietly kept. It cannot be caught from inside
this repository: everything here derives from the constant, so a wrong id is a different question asked and answered consistently,
and which 14-character string Amazon really uses is a vendor fact. A fixture asserting it would only assert a second copy of the
same data. So the third case carries the CONSEQUENCE of that mutation instead of a guard against it — in production a mistyped
line means the real account arrives with an id the list does not hold, which is exactly the CONFLICT that case pins.

**B-05 is now COMPLETE IN CODE: 1,558 MET / 130 CODED / 81 MISSING**, from `refresh_executive_assessment.php` only. In code is
unchanged at 1,688, which is what a CODED → MET flip should do to it. Its `(5)` and `(10)` were discovery-era readings and are
rewritten to the measured state, with every claim in the new `(10)` checked: `ProviderStorefrontCountry` read at
`ProviderMappingService` line 156 and in `TorodMatchingController`, `ChannelAccountCountry` read by `ProductMatcher`, and nine
files under `test/pos_scan` on `lavkooappseller`'s own `main` by `git ls-tree -r origin/main`. A first draft of that line claimed
two things I had not checked; both were verified before it was written, and one was narrowed to name the test I had actually read.

**The rule this pass adds.** *A sample and a census look identical in a green run.* Three marketplaces passing and eighteen
marketplaces passing are the same line of output, and the card recorded the difference for three weeks — in the one place a
reviewer thought to write it down — while nothing in CI could tell them apart.

### Main's own run on the merge commit is fully green

Run [48025894187](https://github.com/fullstackfull/lavkoo/actions/runs/48025894187) on `6e6d4ea4`, read to completion:
**conclusion `success`, 59 jobs green, 3 skipped by design, zero not-green.** The four "Tests, SQLite" shards (PHP 8.2 and 8.3 ×
two complementary `--filter`/`--exclude-filter` halves) run the whole suite between them and are among the green, which is the
strongest citation this programme has. That closes the outstanding half of VERIFY THE FINAL CODE for the merged tree: what remains
open is not the state of `main` but the owner's own decisions and the production stage, which stays separate from merging.

---

## Round 18, sixth finding — 45 cards said they had no test while their own criteria cited one (2026-12-08)

**How this was found, which matters because it corrects the previous section.** The fourth finding above read fifteen `none` rows
that NAME a test and concluded that six of them were deliberate — the test exists, and the row records that it does not cover the
claim. Two of those six were not deliberate at all. `axis-h`:38 said "no test for provider route support" while its own card cited
`ProviderRouteSupportTest`, which is in the tree and is named for that exact capability; `axis-d`:254 was the same shape. I had
checked whether the NAMED test exists and whether the row's own note affirms coverage. I had not checked the card's `(9)`, which is
where the evidence actually lives — so my test for staleness was weaker than the record it was auditing.

**The general measurement.** For each of the 359 cards: is every criterion in `(9)` marked `[MET]`, do those criteria cite a `*Test`
that exists as a PHP file in this repository, and does `(7)` still open a row with `none`? **45 rows, across 45 cards, answered yes
to all three.** Their own words say what they are: "No test: nothing is built", "No test of ThemePreviewToken, the preview payload
or NoIndexThemePreview exists in any tree", "none for product shipping, export or import permission". They are the reading taken
during discovery, when none of it was built. The programme then built it, recorded each criterion MET with its citation in `(9)`,
and never went back to `(7)`. A section describing a tree from three weeks ago reads, to anyone scanning the card, as today's.

**The cost is measured, not supposed.** The task above spent a whole pass re-deriving nine such rows by opening the files they
name, because that is the only way to tell a stale row from a precise one. The same cost is paid by every account that reads a card.

**What was built, and in which order.** The guard first, so the correction had something to answer to:
`tests/Unit/Ci/ACardNeverSaysItHasNoTestWhileItsCriteriaCiteOneTest` reports every card of that shape, and it reported 45 before
anything was changed. Then the 45 rows were rewritten MECHANICALLY from each card's own `(9)` — the old text quoted verbatim and
labelled as the discovery-era reading, then the tests those criteria name. No fresh prose was invented per card, because 45
hand-written paragraphs would be a documentation round and the point was to stop the contradiction, not to describe it 45 times.

**The rule is drawn narrowly, and each weaker version was rejected for a reason** stated in the guard's own docblock: fire on a
card with ANY met criterion and it would condemn the rows doing their job (a card of six criteria where the sixth is unproven may
say `none` about the sixth, and that is the most useful sentence on it); skip the file-existence check and a renamed test would
read as coverage; count Dart tests and a one-repository CI job would report cards whose evidence it cannot see, telling the truth
in one job and not in another.

**Teeth, both kinds.** Planted cards prove the scan fires on the shape it describes and on no other — a card with no `none` row,
one with an open criterion, one citing a test that exists nowhere, one citing only a Dart test, and one with no criteria are each
asserted CLEAN, so the guard cannot quietly widen. And a live mutation: putting `axis-h`:38 back to `none` fails the guard by file,
line and card id, and reverting it passes.

**What is left, and what this guard will not find.** 92 `none` rows before this pass, **47 after** — 43 naming no test and 4
naming one, those four being the genuinely deliberate rows whose note records which part of the claim the test does not reach. The
limitation is stated rather than hidden: a card with ONE open criterion can still carry a stale `none`, and this guard is blind to
it by design, because distinguishing those two cases needs a person to read the sentence after the word.

**The rule this pass adds.** *An audit is only as strong as the place it looks.* My staleness test read the row and the file it
named; the evidence was in a different section of the same card. The measurement was careful, repeatable, and looking in the wrong
place — which is indistinguishable from a correct measurement until somebody checks the other section.

## Round 18, seventh finding — the admin broadcast was the one marketing send that asked nothing, and narrowing it published it to everybody (2026-12-08)

**What the card said, and what was true.** I1-07's third criterion had been CODED since 2026-11-19 with a precise reason: "only
two of the four marketing types ask the stop", naming the referral push and the admin push broadcast, and adding that scoping the
broadcast "needs a topic per country and matching subscriptions in both Flutter apps, i.e. a release". Round 16 closed the referral
half. The broadcast half was measured rather than taken on trust, and the release claim is true only of the half that is not this
criterion's: `StorefrontPushTopics` already builds a topic per market and the server already publishes to it (I1-04), so the
server-side narrowing needed no release at all. What waits on a release is whether a customer DEVICE hears a market topic, which is
`lavkooapp`'s half, is recorded in that service's own docblock, and is not restated as closed here.

**So the widest-reaching message the platform sends was the one that did not ask.** Three of the four marketing types consulted
`StorefrontMarketingStop` before going out; the admin broadcast — one push to every customer of every market it names — did not, so
a customer of a market that cannot take an order was invited to place one.

**Two questions, one place each.** The first implementation put the stop inside `BroadcastMarkets::topicsFor()` and five existing
cases went red. The cause was not the test world being wrong: who a broadcast is AIMED at does not change because a market is
paused for an afternoon, and `topicsFor()` answers that question for the admin screen as well as for the send. So the publishability
answer became its own method, `topicsToPublish()`, a filter over the targeting answer rather than a second copy of it, and both
send paths of the admin controller — `add()` and `resendNotification()` — call it, so the rule cannot hold on one path and not the
other.

**The defect the new cases found, which is the part worth keeping.** With the stop asked, a broadcast naming only Kuwait narrowed
to an empty list of markets — and `topicsFor([])` answers the PLATFORM-WIDE topic, because a broadcast that names no market has
always gone to every device. Handing the filtered list straight back therefore turned a broadcast aimed at one paused market into
the single message that reached every customer on the platform: the exact opposite of the requirement, produced by narrowing it.
The first run of the new cases failed on precisely that, with `sixvalley` where `[]` was expected. One empty list meant "every
market" in one method and "no market may be published to" in the other, and nothing in the type said so.

**The switch, and why it is a measurement rather than a habit.** The behaviour is behind
`gcc.notifications.broadcast_asks_the_marketing_stop`, off as it ships. That is not caution for its own sake: five cases written
before this work drive the real admin route and pin today's behaviour, and in this light test world a market that is `active` in
configuration has no lifecycle row, so every non-default market reads as DRAFT and may not sell. Turning the switch on fails those
five — which is the proof that the default leaves a Saudi installation broadcasting exactly as it does today, instead of an
assertion that it does.

**Teeth, and the three-way discriminator they rest on.** The fixture already distinguished three states without any new scaffolding:
Saudi Arabia is the default market and may sell, Kuwait and the Emirates read as DRAFT, Oman is not served at all. So a filter that
dropped every market fails the Saudi case and a filter that dropped none fails the Kuwaiti case. Five mutations were run and killed
— the stop never asked, every market dropped, the switch shipped on, a resend counted anyway, the operator not warned — and the
file is green on SQLite PHP 8.3 and on MariaDB 10.11.14 under `DB_STRICT_TESTS=1`.

**One fixture was made truthful rather than worked around.** The inbox assertion failed because the test's hand-built `notifications`
table declared `sent_by` and `sent_to` nullable, while the real migration defaults them to `system` and `customer` — and it is that
default that puts an admin broadcast in the customer inbox at all. The fixture now carries production's defaults, so the claim
"only the push is withheld, the broadcast is still theirs to read" is measured on the path the admin screen actually takes.

**What is deliberately left, named rather than dropped.** An unmarked broadcast is not narrowed: it goes to the one platform-wide
topic an app build older than the market topics subscribes to, so narrowing it could only mean suppressing a broadcast for every
market because one is paused — on a Saudi installation, where every broadcast is unmarked, that is a change to the platform that
runs today. The seller half of the send is untouched, because a seller is not being invited to buy and that query reads no market
column. And the two improvements the card lists as undone — one message per storefront, storefront decimals on the figure — are
improvements to the abandoned-cart FIGURE, not gaps in the skip rule, and are carried in the card rather than counted as met.

**The rule this pass adds.** *A sentinel that means two things is a defect waiting for its second reader.* An empty list meant
"everybody" where a broadcast is targeted and "nobody" where one is published, and the two methods sat eleven lines apart. The
requirement was not hard; agreeing on what nothing meant was the whole of it.

## Round 18, eighth finding — the net that proved the change was narrower than the change (2026-12-08)

**What happened, plainly.** `67a765b0` was pushed after running `tests/Feature/Notifications` (340 tests), the two toast hygiene
guards, `tests/Unit/Ci` and `tests/Unit/Architecture` (701 tests), the changed file on SQLite and on MariaDB 10.11.14, and five
mutations. It still went red, in a directory I had not run: `tests/Unit/Storefront`.

**What was red, and why it is the right kind of red.** `NotificationTypeRegistryTest::test_only_the_marketing_senders_ask_the_stop`
asserts the EXACT list of application files that name `StorefrontMarketingStop` — four of them — with the message "A sender that
asks the stop is a marketing sender: classify it in NotificationTypeRegistry and list it here." Making the broadcast ask the stop
added a fifth, so the guard fired. It is the census I had been considering writing an hour earlier, already in the tree and already
doing its job: the list is now five, with a line saying why the question is asked in the service rather than in the controller.

**The second correction was prose, and it mattered more than the list.** The same file carried
`test_the_admin_broadcast_goes_to_one_topic_and_carries_no_storefront`, whose docblock stated as fact that the broadcast never asks
the stop and that a customer of a market that may not sell is reached by it anyway. That was true until this commit. A test that
passes while its docblock describes the opposite of the code is worse than no test: it is a measurement that reads as a
verification. It is renamed for what it actually pins — the platform AS SHIPPED, switch off — and now ASSERTS that default instead
of describing it, so the sentence cannot go stale again while the assertion passes.

**Why the net was narrow, measured rather than excused.** I chose directories by what the change was ABOUT (notifications, and the
meta-guards that read the trackers) instead of by what NAMES the files the change touched. The second question has a mechanical
answer: `docs/gcc/tools/which_tests_name.php` prints the test files that name the class each changed file declares, the directories
they live in, and the phpunit command. Run against the two application files of that commit it names
`tests/Feature/Notifications tests/Feature/Storefront tests/Unit/Storefront` — the missing directory among them.

**And it would have worked BEFORE the change, which is the part worth checking rather than assuming.** The guard did not name
`BroadcastMarkets` at `67a765b0`; it was added by the fix. But it named the broadcast CONTROLLER, as a path string, twice:
`git show 67a765b0:tests/Unit/Storefront/NotificationTypeRegistryTest.php | grep -c NotificationController` answers 2, and that
controller was one of the changed files. So the lookup would have printed that directory from the state of the tree as it was.

**What the tool deliberately does not do.** Constants were tried as needles first and removed: this codebase names its constants
`TABLE`, `TYPE`, `COLUMN`, `SETTING`, so they match hundreds of test files and the answer degenerates into "run the whole suite",
which is not an answer. Declared class, trait, interface and enum names only. And it is a suggestion, not a gate — a test can
exercise code through a route or a container binding without naming it, so a green local net is not proof that nothing else broke.
CI is that proof, and in this case CI was the backstop that worked.

**The rule this pass adds.** *Choose the tests that name what you changed, not the tests about what you were thinking about.* The
first question has a mechanical answer and the second has only a plausible one — and a plausible answer is how a red push gets
made by somebody being careful.

**One honest note about the net I then ran, because it is the same lesson twice.** After the fix I started
`tests/Unit tests/Feature/Storefront tests/Feature/Marketing tests/Feature/Retention` in one command to be thorough. It was still
running 23 minutes later and was stopped: too wide to be a feedback loop, and it answered nothing that was not already answered by
the three directories run individually (`tests/Feature/Notifications` 340 / 1,200, `tests/Unit/Ci` + `tests/Unit/Architecture`
701 / 4,244, `tests/Unit/Storefront` 693 / 981, all green) and by CI, which runs the whole suite on the head in parallel shards.
A net chosen by the lookup is a few directories; a net chosen by anxiety is the suite, and the suite already has a runner.

## Round 18, ninth finding — the push carried a figure of money and never said which money it was (2026-12-08)

Commit `3d64af81`. `deviceData()` in `app/Traits/PushNotificationTrait.php` is the ONE whitelist every push payload is filtered
through, and it carried exactly one amount of money — `deliveryman_charge`, what a rider is told a delivery pays — as a bare
number. The number was already right: the senders build the payload inside `OrderNotificationContext::within()`, so it is the
money the ORDER holds. What the payload never carried is what the number MEANS. An app serving six markets cannot tell 30 dinars
from 30 riyals, and the `storefront` key beside it does not answer that, because a market's currency is an operator's setting and
not a property of its ISO code.

**The label is read from the SAME money that converted the number.** `currency`, `currency_symbol` and `currency_decimals` come
from the currency in force at the moment the payload is built, not from a second resolution of it. A second reading is exactly how
a figure and its label come to disagree about one order: the number would be the order's and the label whatever the sending
process happened to be serving, which for a queue worker is the market of whichever order it handled before this one.

**Two silences, both deliberate.** With no storefront currency in force — storefronts off, or an order trading in the platform's
own money — the payload is byte for byte the one the platform sends today, because an app that reads no key cannot tell "no
currency" from "a server too old to say". And a payload with no amount gets no label: a currency field beside no figure is a field
an app has to learn to ignore.

Proof: a Kuwaiti order notified from a request served as the Emirates gives 30, labelled KWD with THREE decimals while the
platform's own `decimal_point_settings` is TWO. `ThePushPayloadIsPinnedPerKeyAndUserTypeTest` — the census of every key a push may
carry, per user type — is green unmodified, which is the measurement that an installation with storefronts off receives the key set
it received before. Four mutations killed; a fifth recorded as an equivalent expression rather than hidden
(`decimalsInForce()` IS the overridden `getWebConfig('decimal_point_settings')` call).

I1-06's second criterion STAYS CODED and the card says why: "cash collect" cannot be in an order's currency, because
`CashCollectEvent` carries a rider's cash-in-hand across many orders and `delivery_men` holds `country_code`, a telephone prefix,
not a market. Whose money that figure is is the owner's decision, not a fix. `getCurrencyCode()` is deliberately untouched:
changing what a global helper falls back to is a platform-wide change.

**The eighth finding's rule, applied and sharpened.** `docs/gcc/tools/which_tests_name.php` prints FILES and then the directories
holding them. Run as directories its answer here is 7,206 tests and about two hours; run as the twelve files it names, plus
`tests/Unit/Ci` for the tracker edit, it is **788 tests / 10,407 assertions in four minutes**, green. The tool names files: use the
files. The suite already has a runner, and it is CI.

## Round 18, tenth finding — the citations the trackers use most were the ones nothing checked (2026-12-08)

Commits `e6a84fc9` and `7ded2873`. `docs/gcc/tools/check_citations.php` follows 11,720 citations and reports **0 unresolved**, and
that number is true of what it follows: a citation to it is `<repo>:<path>:<line>`. But a criterion rarely cites its evidence that
way. It names a CLASS — "ATopUpCreditsWhatWasPaidTest (10 tests / 19 assertions)" — or a METHOD — "::test_a_refund_is_its_share…".
Neither carries a path, so neither was counted, and neither was checked. **The trackers' two commonest forms of evidence were the
two forms nothing followed.**

Measured over the 1,769 criteria of the thirteen axis files:

| cited as | cited | resolve to nothing | real faults |
|---|---:|---:|---:|
| a test CLASS, on a criterion line | — | 5 | **3** |
| a test METHOD, on a criterion line | 1,277 | 28 | **12** |

The non-faults matter as much as the faults, because a guard that reports them is a guard people learn to ignore. Of the class
names, two are cards naming a test they say they do NOT have (`axis-d`:308 names its own next task; `axis-a`:301 says "no
SettlementInStorefrontTest was needed or written"). Of the method names, SIXTEEN are a long name shortened in prose — a genuine
prefix of a real method, which a reader finds by searching for what is written. Outside criterion lines the picture is different
again: 82 class names across the same files resolve to nothing and 77 are proposals in section `(10) Next coding task`, which is
what that section is for. Firing on those would have buried fifteen faults in a hundred non-faults.

**What the fifteen faults were, and why a stale name is worth chasing.** Three class names and seven method names were simply the
wrong name for a test that exists, each on a `[MET]` row: a criterion marked proved by a file nobody could open. Two were worse,
and neither would have been found any other way:

- **`axis-d`:609** said an operator's integrity panel still HIDES a thirty-two character capture with no order against it — "money
  taken from a customer who has nothing, the most expensive row on the page" — and pinned that as NOT FIXED. It was fixed four
  rounds earlier: `PaymentsPanel::REFERENCE_WIDTH` is 100 (`PaymentsPanel.php`:108, raised in the round 14 integration merge
  `7df7b0f0` of PR 219), and the test was renamed to assert the row IS reported. The card went on describing a defect the owner had
  already paid to have fixed.
- **`axis-e`:435** said a multi-currency riyal top-up is "stored as though the riyals were dollars", measured and pinned, not
  fixed. The method it names now drives the real `add_fund_to_wallet_success` and asserts it THROWS
  `PaymentConversionNotSettledException` and leaves `wallet_balance` at 0.00. The criterion stays MISSING — refusing a top-up is
  not crediting what was paid — but for a narrower reason than the card gave, and the silent wrong figure is gone.

In both the stale NAME was the only visible symptom of a stale CLAIM. That is the argument for the guard: not tidiness, but that
nothing else in the machinery would have asked.

**THE GUARD:** `tests/Unit/Ci/EveryTestACriterionNamesIsInTheTreeTest`. A class or method named on a `[MET]`, `[CODED]` or
`[MISSING]` row is in the tree, is the start of a real method, or is listed with the card's own words as the reason. Nine
exceptions, each naming where the real test is. Five mutations, each run alone and each caught: the wrong class name back, a lost
class reason, a lost method reason, the scan narrowed to `[MET]` rows (which SURVIVED the first draft — every planted case used a
MET row, so the guard's claim to read every criterion was unproven until a CODED and a MISSING row were planted), and the prefix
tolerance made never to match, which reports 38 citation sites and is therefore load-bearing rather than decoration. The
read-check counts 1,769 criteria and 16,258 declared methods, so neither half can pass by reading nothing.

`check_citations.php` now says in its own docblock what it does not follow, and names the guard that covers the rest, so
`0 unresolved` cannot be read wider than it is.

**The rule this pass adds.** *A number that counts what a tool follows is not a number about what the documents claim.* Before
trusting a green count, ask what shape of claim it cannot see — and then go and count that shape.

## Round 18, eleventh pass — the run this branch was waiting on, read job by job (2026-12-08)

Run [48059749918](https://github.com/fullstackfull/lavkoo/actions/runs/48059749918) on `89f2fa63`: **61 of 62 jobs green**, one
failure, and it is the `Deployment overlay (artifact, deploys nothing)` job that fails by design on every head of every branch
(the PR carries one comment saying so; four notifications of it were acknowledged and not re-commented).

Eight CODED rows were read down to their own stated condition before anything was flipped, and only **two** of them turned out to
be waiting on nothing but a run:

| row | its own last word | what was done |
|---|---|---|
| `axis-g`:297 | "MET waits on ONE thing and it is not more code: no CI job has read this head" | **MET** |
| `axis-i`:792 | "STILL CODED on one thing only: no CI job has read this head" | **MET** |
| `axis-a`:778 | CI clause **plus** the switch ships off and the owner's decision | CI clause closed, stays CODED |
| `axis-e`:26 | CI clause **plus** `writes_for` empty and the backfill authorisation | CI clause closed, stays CODED |
| `axis-e`:46 | the same two | CI clause closed, stays CODED |
| `axis-i`:280 | three reasons, one of them the run | one closed, two named, stays CODED |
| `axis-d`:377 | an owner decision (D1-01's marketplace half) | nothing owed |
| `axis-i`:259 | an owner ruling on what "their own" means | nothing owed |

**1,559 MET / 129 CODED → 1,561 MET / 127 CODED.** Two, not eight, and the six that did not move say why in their own cards.

**The method, because a job total is the easiest false proof in this tracker.** A class every one of whose cases is skipped is
counted in that job's `Tests:` figure and has proved nothing. So every citation was checked against the job's SKIP LIST, read from
the log: the security jobs skip only `AtomicFileTest`, `EnvironmentWriterTest` and the two `PilotServer` classes; the checkout
jobs only `MigrationsRunTwiceTest` (150), `RefundSequentialGuardCharacterizationTest` (2) and `AGuestIdThatIsNotANumberTest` (1);
the wallet jobs only `NothingReadsTheSharingKeyTest`; the three storefront jobs only `AdminMenuNamesRulesAndLegalApartTest` (5),
`AdminStorefrontMenuTest` (6) and `SellerRevenueDormancyPinTest` (4) — each of those three skipping for a reason the log states
(the side bar reads whole-panel tables no real server keeps; the dormancy pin's base statement counts were measured on SQLite
alone), so they are SQLite-only by design and are the same three `axis-i`:792 already named.

**The rule this pass adds.** *A citation is proven by the job's skip list, not by its test count.* The count says the job ran; only
the skip list says the cited class did.

## Round 18, twelfth finding — the reader's gate had emptied itself a second time (2026-12-08)

With the MISSING set measured row by row (below), the remaining engineering is the CODED rows whose only gap is a test. `axis-m`:309 was
the first of them and it was not a bookkeeping job: measuring it found **120 Arabic lines on `main` that no native reader had been
given**, 88 of them nowhere in the reader's file at all.

**Why it went short, and why freezing did not stop it.** `ARABIC_TEXT_FOR_REVIEW.md` part 2 lists what UNMERGED pull requests add, so
the day work merges its lines leave the list. Round 17 already caught this once and froze the thirteen pull requests that had merged
(part 1) — but freezing what was dropped once does nothing about the next merge, and rounds 15, 16 and 17 then merged 120 more. Among
them the same key carries a DIFFERENT translation on each side: PR 220 lists `refuse_a_payment_in_a_currency_the_gateway_cannot_take`
as `وسيلة الدفع` where `main` now says `بوابة الدفع`, so even the listed text was not the shipped text.

**What was done.** `list_arabic_strings.py` gains `--merged <base>..<head>`, attributing every Arabic line a range adds to the
first-parent commit that brought it — first parents because they partition the range's effect on the branch, so the section states that
every line is attributed (120 of 120) instead of hoping so. The 120 are now part 2, regenerated rather than frozen. And the emptying is
stopped mechanically: `scripts/ci/arabic-review-guard.php`, in the CI job **Every Arabic line added is on the reader's list**, refuses a
change that adds an Arabic line the file does not hold. It is deliberately WIDER than the generator, which reads `resources/lang`
alone: every path except documents, tests and built files, each excluded with its reason, because a hard-coded Arabic string in a blade
or a seeder is the one nobody would think to list. A list it cannot read is exit 2, not a pass.
`tests/Unit/Ci/EveryArabicLineAddedIsOnTheReadersListTest`, 10 cases, six mutations killed.

**What no code closes:** nobody has read any of the 438 lines. That is R5's named person, not a session's work.

**The 81 MISSING rows, read one by one for what each waits on** — because "complete the missing code" needs to know whether any missing
code is left. 51 wait on an owner, finance or legal decision; 5 on production or staging data (including `m-993`, whose ALTER
measurement needs a table of production's shape — 62 columns, 15 indexes — which this repository cannot build, since `products` comes
from the gitignored dump and the suite's own tables are built by hand); 4 on a native reader or a device; 3 on another GCC slice; 2 on
another agent's audit reports; 2 on branch protection nobody here may set; 1 on what an external marketplace publishes. **Not one of
the 81 is code a session may write.** Of the 127 CODED rows, 50 name no test at all and 26 of those carry a non-code hold too, which
leaves 24 — all of them records of the programme itself rather than the application, and `axis-m`:309 was one.

**The rule this pass adds.** *A record that is generated from what is still open empties itself the day the work lands.* Freeze the part
that cannot be regenerated, regenerate the part that can, and put a check on the gate — or it will read as a gate with nothing left in
it.

## Round 18, thirteenth pass — two more programme records made checkable, and one stale "no CI job" (2026-12-08)

`axis-m`:24 — *CI is read from check-runs per head, never re-run, and no status comments are posted on PRs* — cited a handoff's rules
as its only evidence, and a handoff does not survive the session that wrote it. It is now a property of the repository:
`tests/Unit/Ci/CiIsReadPerHeadAndNeverReRunOrCommentedOnTest` scans every runnable file of `.github`, `scripts` and `docs/gcc/tools`
(35 files) for a re-run request or a pull-request comment, finds none, and pins the positive half as well, because two negatives
would also pass in a repository that reads nothing. Five mutations killed; the one survivor — an exclusion for the generator's
recorded journals — was removed rather than kept, because dropping it changed nothing (those files are `.jsonl` and `.json`, which
the scan never read). **Its limit is on the card: it holds what the repository automates, not what a person types.**

`axis-m`:288 — *each stage package verifies, applies and rolls back on a scratch copy of the baseline* — said "no CI job", and half
of that is stale: `tests/Unit/Deploy` is **253 tests / 884 assertions** of the real `build-overlay.php` and `deploy.php` through
verify, apply and rollback on scratch trees, with a root step of its own in the workflow. What is NOT rehearsed is the six real
stage packages — and that is not blocked: `gcc/release/security-hotfix` (`fafa1a2e`), `...-stage0` (`b83fd189`) and `...-base`
(`698aa1e`) are all still on the remote, the plan's section 4 carries the recipe with every tip's SHA, and the apply is offline.
**That job is the next deployment task**, written on the card so it is not rediscovered as a hold.

**Where the branch stands.** 1,561 MET / 127 CODED / 81 MISSING of 1,769. Of the 81 MISSING not one is code a session may write; of
the 127 CODED, 24 are records of the programme rather than the application and three of those have been closed or corrected today.

## Round 18, fourteenth pass — the release recipe rehearsed, and the one thing a rollback cannot put back (2026-12-08)

The task the pass above named as next is done. `docs/gcc/tools/rehearse_release_stages.sh` runs the release plan's *By stage* recipe
on a copy: it clones this repository into a work directory, unpacks the baseline `698aa1e` as a scratch application, builds the six
stage packages **with the builder of each release commit** — which is not a choice but a requirement, since the current builder
refuses to package a release whose own `scripts/deploy/deploy.php` differs from the copy it would carry — then verifies, applies and
finally takes all six back with the deployer each package carries, asserting the plan's own numbers at every step.

It passes in 34 seconds, and every number is the plan's: stage 0 `3 CLEAN`; 1 `36 CLEAN, 7 MERGE, 7 NEW` with 3 migrations; 2
`87 CLEAN, 7 MERGE, 3 NEW`; 3 `16 CLEAN, 3 NEW`; 4 `56 CLEAN, 3 MERGE, 14 NEW`; 5 `3 CLEAN, 1 MERGE`. No `DRIFTED` file appeared at
any stage, each stage read `ALREADY_APPLIED` after its own apply, and all six rolled back newest first.

**What writing it down could not have found.** When the six are taken back, 19 files are not the baseline again. Seventeen are the
files that move by hand: the deployer never wrote them, so it never backed them up, and the plan now says so where the loop is
written — with the note that 16 of those 17 are under `Modules/` and `public/`, which `build-overlay.php` carries today when
`--outside` names them, so the release after this one can shrink that step to `.htaccess` alone. The other two were the finding: a
language file the live site had written with **double** quotes comes back with the baseline's keys exactly and the deployer's own
serialisation of them, because a rollback takes the release's keys out of those files rather than copying one over what the site has
written since. Nothing was lost — but a runbook that compares a checksum with the backup would read it as a failed rollback.

That is now closed in `main`'s deployer rather than only documented: `takeBackLanguageFile` restores the saved original byte for byte
when the file is still exactly what the deployment wrote, and falls back to the key-level un-merge when the site has written since,
or when the saved copy is damaged. Three cases in `tests/Unit/Deploy/OverlayDeploymentTest` (255 → 258 tests / 907 assertions) and
four killed mutations: always un-merge, always restore, drop the damaged-copy guard, compare the wrong hash.

**The rehearsal is a dispatch-only CI job, on purpose.** `release-stage-rehearsal` is gated on a new `rehearse_release_stages`
dispatch input, because every input it reads is a frozen commit and every tool it runs is the copy its own release carries: the
answer cannot differ between two heads of this repository, and a per-push job would spend minutes re-proving yesterday's fact. What
*can* change is this repository's copy of the numbers, and that is watched on every run:
`tests/Unit/Ci/ReleaseStageRehearsalMatchesThePlanTest` (7 tests, 65 assertions as the dispatch ran them, 8 in the tree now) holds the tool's table against the plan's two
tables, the six stage tips against the commits the plan names, the states it expects from `verify` against the files each package
holds, the tool's reach (no `ssh`, `curl`, `mysql`, `sudo`: a rehearsal runs on a copy, offline), and the CI wiring. Six mutations
killed, three in each table. `axis-m`:288 stays CODED and goes MET on the first dispatch that carries the input — read from
check-runs per head, which is this axis's own rule, not a local run of mine.

The same tool then took two more rows with it. `axis-m`:283 said the file list of each stage package matches the branch diff but that
"the CI job cannot build the all-at-once package": the rehearsal builds all seven from git and asserts every count, the 211-file
package of section 1B included (3 migrations, `177 CLEAN, 7 MERGE, 27 NEW`, all 211 `ALREADY_APPLIED` afterwards, rolled back clean).
`axis-m`:287 said "no test walks five stages backwards": the rehearsal walks six, newest first, each `rollback` reporting the count
its own `apply` wrote, and ends on the tree comparison. Both keep only the part that is genuinely irreversible or genuinely by hand,
and both go MET on the first dispatch that carries `rehearse_release_stages`. Nine mutations killed across the two tables and the
all-at-once constants.

## Round 18, fifteenth pass — the dispatch answered, and the three rows it closed (2026-12-08)

Run **48089442224** on head `90d4e112` was dispatched with `rehearse_release_stages=true`, which is the input the pass above wrote.
It answered: **The six release stage packages build, apply and roll back on a copy of the baseline** (job 147558759156) built all
seven packages on a GitHub runner in **38 seconds** and reproduced every number the plan states — `3 / 50 / 97 / 19 / 73 / 4` files
with `0 / 0 / 4 / 4 / 5 / 5` by hand, stage 1's three migrations, then the all-at-once package's **211 files, 3 migrations,
`177 CLEAN, 7 MERGE, 27 NEW`, all 211 `ALREADY_APPLIED`** — and ended *rehearsal complete: the six stage packages and the one
all-at-once package build, verify, apply and roll back as the plan says.* So the rehearsal is a CI fact and not a machine of mine:
`axis-m`:283 and `axis-m`:288 are **MET**, which is what both cards said they were waiting for and nothing else.

`axis-m`:24 is **MET** on the same run, and it is the one row that could only ever close this way. Its rule is that CI is READ from
check-runs per head, never re-run, and never restated in a comment; its test scans this repository's own automation for the two
shapes that would break it. Both *the-rest* SQLite shards were green — jobs 147558758782 (PHP 8.3) and 147558758819 (PHP 8.2),
**13344 tests / 890666 assertions** each — and the head was read from check-runs, nothing was re-run, and no comment was posted to
get there. The counts move to **1,564 MET / 124 CODED / 81 MISSING** of 1,769.

**Two rows that a greener number was available for, and did not get it.** `axis-m`:309 — every Arabic line a change adds is on the
native reader's list — had its guard run in CI on this head (job 147558759018: *every Arabic line this change adds is on the reader's
list*), so the code half is now proven on every head. It stays **CODED**, because what the row is for is that somebody reads the 438
lines, and nobody has; flipping it on the guard alone would turn a reviewer's gate into a file check. `axis-m`:287 — the rollback
criterion — has its first two clauses as CI facts now (the reverse walk in job 147558759156, the checksum-proof restore of the
by-hand files in `tests/Unit/Deploy` as root, **256 tests / 899 assertions** in job 147558758782). Its third clause, *names what
cannot be undone and keeps it last*, is a property of the document and now has a guard of its own:
`test_the_plan_names_what_a_rollback_cannot_undo_and_keeps_it_last_in_the_window` holds section 5 — the three migration ids and
`--remove-public` named among the steps a rollback cannot undo, and the prescribed order taking the backups first and leaving those
steps last. **Five mutations killed:** the heading renamed, `--remove-public` renamed, a migration id changed, the order paragraph
deleted, and the irreversible step moved ahead of the file deployment. It was written after the head the dispatch read, so it has not
run in CI, and the row waits for the run of the head that carries it rather than taking credit for a test nobody has executed there.

## Round 18, sixteenth pass — a red that arrived with the hour, and the guard that makes it the last one (2026-12-08)

`Strict-mode tests, MariaDB 11.4.2 (channels, money and catalogue)` failed on `4c3333f6` (run 48115559158, job 147652499494) with
three failures in `AdminChartFiguresPerDateFilterTest`, each off by exactly one fixture: `'Wednesday' => 2.0` where 1.0 was asserted,
`100.0` where the day filter was asserted empty, `150.0` where 50.0 was. **The engine was incidental and so was the commit.** Those
three cases file a fixture on the midweek day of the current week, report it through the week filter, then file one on `now()` and
report that through the day filter -- and check that the two land in different groups. That holds on six days of the week. On the
seventh, when today IS the midweek day, the two fixtures are one group and the day filter counts both. `config('app.timezone')` is
Asia/Dhaka, so the job crossed into Wednesday at 18:00 UTC, six hours before UTC did; every job of the same commit that finished
before 18:00 was green, which is why the SQLite shards and the whole of run 48089442224 were green on the same code.

**Reproduced before repaired**, which is the only way to know it is this and not the engine: travelling the clock to the midweek day
and running the four weekday cases gives the three failures with the same expected and actual figures as CI, to the decimal. The
repair pins the clock: `pinTodayToTheFridayOfThisWeek()` travels to the Friday of the week the clock is already in, so the midweek day
is behind today, inside the same week, two days clear of it. Pinning rather than choosing another fixture day, because a fixture day
chosen from the clock makes the case mean something different on Wednesdays, which is how this hid. **Proven on every weekday:** the
five cases were run with the clock pre-travelled to each of Mon to Sun at 23:30 Dhaka -- including the Sunday half-hour that is the
week's last -- and all seven runs are green.

**Then the same class, swept.** A census of the suite found eight more methods that name a calendar period from the clock without
pinning it: the week cases of `EarningReportFiguresPerDateFilterTest` and `VendorTransactionReportFiguresPerDateFilterTest`, the three
copies of `twoDaysOfThisMonthSharingAWeekday`, `AdminChartFiguresPerDateFilterTest`'s two-sales-of-one-day case, and
`TheCustomerFilterOfTheTransactionReportsTest`, whose fixtures are written in `setUp` and whose reports are asked for a calendar
year. None of them collides the way the three did, and all of them carry the other half of the same hazard: a write and a report
query on two sides of a period's last midnight name two different periods. Each is frozen now, at the top of the case or of `setUp`.

**The guard, so the class cannot come back:** `tests/Unit/Architecture/EveryTestThatGroupsByACalendarPeriodPinsItsClockTest` reads
every `*Test.php` of the suite, finds each method that calls `startOfWeek`, `startOfMonth`, `startOfYear` or `startOfQuarter`, and
fails unless that method pins the clock -- itself, through its class's `setUp`, or through a helper of its own class that it calls. It
asks for a pin and not a particular pin: `freezeTime()` holds the instant the case started and `travelTo()` moves it where the case
needs, and both answer the question *is this case reading one clock or two*. The methods are read with a brace-counting scan rather
than a regular expression, because a method body holds braces of its own and a pattern that stops at the first `}` reads a quarter of
a method and calls it whole. **FOUR MUTATIONS KILLED:** the pin removed from one repaired case (named, alone); the travel removed from
the helper, so the one-hop rule stops counting (all three named); the `setUp` freeze removed from the customer-filter test (its helper
named); and a planted test file that groups by a week and pins nothing. A failure that arrives with the hour cannot be found by
re-running, which is why this is a guard and not three edits.

## Round 18 closed — the merge, as a merge (2026-12-08)

**Pull request 227 is merged into `main`, and it is a MERGE and not a squash:** `93551da3`, parents `6e6d4ea4` (main as it was) and
`fc039aff` (the branch head), so every one of round 18's twenty-six commits is reachable from `main` by git's own rules rather than
flattened into one. Rounds 14, 15 and 16 were squashed and round 17 was not; this follows round 17, because "every commit of the round
survives" is a property a reader can check and a squash is a property they have to trust.

**The two trees are the same tree.** `main^{tree}` and `fc039aff^{tree}` are both `7b4543c2`, which is the one check that says the merge
carried the branch file for file and dropped nothing `main` already had. The gate was run **48127420641** on `fc039aff`: 62 jobs green, 1
skipped, 1 red, and the red is `Deployment overlay (artifact, deploys nothing)` (job 147694326649), which is red by design on every head
that touches a file outside the overlay's six directories and deploys nothing. It is not a merge gate, and PR 227's standing comment of
11:31:43Z covers it, so nothing was commented a second time.

What the round added to `main`, in one line each: the admin broadcast asks the marketing stop and the narrowing that was meant to scope it
no longer publishes to everybody; a push's money label is measured on the engine that holds the column; a module's money column is cast and
three fixtures carry the decimals the column stores; axis D's foundation rule (a market is never a seller's) has a guard; 45 cards that said
they had no test while citing one, nine criteria that said `none`, and three MET rows naming a class nobody could open are corrected and
guarded by `EveryTestACriterionNamesIsInTheTreeTest`; the ownership register reads the modules' migrations and all 23 per-market tables say
why, in distinct reasons, with the migration that added each column required to explain itself; the reader's Arabic gate cannot empty itself;
the CI rule is a property of the repository; the six release stage packages and the all-at-once package are rehearsed in CI with the rollback
walked backwards; and the clock defect no re-run could have found is repaired in four files and closed as a class.

**Counts on `main` after the merge: 1,564 MET / 124 CODED / 81 MISSING of 1,769 criteria over 359 requirements.** Two CODED rows (m-287 and
m-978) now wait on nothing but a run of the two cases the round added, which `main`'s own push run 48148983759 executes.

## Round 19, first pass — the figure the pilot's engine had never been asked for (2026-12-08)

Round 19 opens on `gcc/r19-finish-the-remaining-code`, cut from the merge commit. **The MISSING surface was re-read before choosing
anything**, and the reading is the same as round 18's: of the 81, every one names an owner decision, a legal reading, a device run, a
structure-only schema copy that does not exist, a module that is not in this repository, or the branch of a closed pull request -- except
one. `axis-m`:993, M2-V4's second criterion, asks that **the ALTER time is measured on every engine in use**, and
`STOREFRONT_FLAG_RUNBOOK.md` line 21 carried a figure for MySQL 8.0.46 taken by hand in a review while the next sentence said MariaDB
11.4.2, *the engine the pilot server runs*, had never been run with the migration. The engine that was not measured was the one the ALTER
will be scheduled on.

So it is measured by a job: `docs/gcc/tools/measure_alter_time_on_this_engine.php` and the dispatch-gated `alter-time-measurement` job, over
both engines the workflow starts a database on. It reads `@@version`, `@@lock_wait_timeout` and `@@alter_algorithm` -- the three the runbook
tells an operator to read first, with a variable one engine has and the other has not reported as absent rather than raising -- builds the
shape the MySQL figure was taken on (200,000 rows, 62 columns, 15 indexes counting the primary key, about 350 MiB, index values scattered
per row so an index build is real work), and times three statements on three copies: the migration's own, the same with
`ALGORITHM=INSTANT`, and the same with `ALGORITHM=COPY`. The second answers whether the engine can add the column without rewriting the
table, where a refusal is the answer and not an error; the third is what that rewrite costs, without which a reading of a few hundredths of
a second says "a fast disk" as readily as "nothing was rebuilt". Measured while writing it, on this container's MariaDB 10.11.14: **0.032s,
0.020s and 5.270s** -- a 164-fold contrast, so the instant path is legible rather than asserted.

**One claim of my own was corrected by measuring it.** The script said each reading needs its own copy because both engines limit how many
instant operations a table may carry. MySQL documents such a limit; I had not checked MariaDB, which is the pilot's engine, so I ran 70
instant column additions in a row on 10.11.14 and every one was accepted. The docblock now says exactly that, and the separation stands on
the reason that does not need the claim: a sequence of ALTERs is not the statement an operator runs once.

**What this measurement does not answer, written into the tool and the runbook rather than left to be assumed:** the table is built to the
shape of this platform's `products`, not restored from it. The structure-only copy of the real Saudi schema is P0-C and is not available
here, which is why `axis-m`:857 and `axis-m`:994 stay MISSING. What a measurement of this shape settles is the engine's half of the question.

## Round 19, second pass — the two documents a session opens first described a world five merges out of date (2026-12-08)

`CLAUDE.md` in all three repositories opens with a mandatory reading order, and its first two entries are `docs/gcc/README.md` and
`docs/gcc/STATUS.md`. Both were read here against what the repository actually holds, and both were false in the direction nobody checks
for: **they claimed less than the truth.**

What they said, and what is so:

| Where | What it said | What is so |
|---|---|---|
| `README.md`, status line | Updated 2026-11-18, "nothing is merged, deployed or verified in production" | Rounds 14 to 18 merged into `main` on 2026-12-06, 07, 07, 08 and 08 (pull requests 219, 221, 225, 226, 227); `main` is `93551da3` |
| `STATUS.md`, opening | "ONE branch per repository (`gcc/development`)" and "GCC application code now exists on 134 draft pull requests" | One branch per ROUND since round 15 (`gcc/r<N>-<topic>`); **one** open pull request across the three repositories, measured 2026-12-04 |
| `STATUS.md`, opening | 1,543 in code / 1,132 proven / 211 missing of 1,754 | 1,689 in code / 1,567 proven / 80 missing of 1,769 |
| `STATUS.md`, `## What is true today` | "`main` is `c5c04b7b` (2026-11-12) and has none of the GCC work" | `main` carries five rounds of it |

The last row is the one worth naming as a class of defect rather than a typo. A section titled **"What is true today"** is the one place
in a programme like this where going quietly stale and lying are indistinguishable to a reader, and this one had been stale for three
weeks. The consequence is not cosmetic: a session that believes it re-lands work that is already on `main`, which is the single failure
this programme's owner has said must not happen.

**What was done.** A new `## What is true today` carries the five merges with their pull request numbers, the counter's own figures, what
the 80 MISSING criteria are gated on, the fact that the GCC code on `main` ships dormant behind switches that ship off, and what is NOT
done — nothing deployed, the pilot server on `698aa1e`, G0 open, and the overlay red explained as a backlog with the job that answers for
a single change named. The hub's status line says the same in one sentence. **Nothing was deleted:** the 2026-11-18 to 2026-11-20 reading
was RETITLED `## What was true up to 2026-11-20, kept as history`, `c5c04b7b` and all, and the 2026-11-12 planning text stays as marked
history, so the correction can be followed by anybody who wants to see what was believed and when.

**Why it will not happen again.** `tests/Unit/Ci/TheHubAndStatusDescribeTodayTest.php` (8 tests, 194 assertions):

  - the section's figures are what `count.php` prints NOW — the same mechanism, and the same one-command fix, as the assessment's guard.
    A criterion that moves in any axis file reddens the section until somebody updates it;
  - both documents must name the newest round `EXECUTION_STATE.md` records. **Writing this very section down is what would have reddened
    them**, which is the earliest moment anybody could have updated them honestly;
  - neither may say "nothing is merged". Not a comparison: a flat refusal, because a merge is not undone by a later state. The dated
    history below the section keeps the sentence, where it is a reading taken on a date and is marked as one;
  - a count of open pull requests may not live in prose where the 2026-12-04 measurement exists — that count is what went stale by 133;
  - the retitled history has to still be there, `c5c04b7b` included.

Five mutations, each confirmed red before the commit: a figure off by one, the round struck from the hub's opening, "nothing is merged"
put back into the status line, the history heading deleted, a count of draft pull requests written into the section.

`axis-m`:23 stays **CODED** and carries the finding. Its own test is in the tree and green locally; it goes MET when a CI run on the head
that holds it executes it, which is the rule this axis uses for every other row.

**What this does not claim.** The guard does not know whether a sentence of the section is TRUE. It knows that the figures come from the
counter, that the round is the current one, and that the two refusals are still written. One more thing it cannot see: the Flutter
repositories' own `CLAUDE.md` files point at the charter and at these documents, and nothing in this repository executes against those two
trees, so their staleness is still read by hand (`axis-m`:1383).

## Round 19, third pass — a blocker that was an argument, executed (2026-12-08)

`axis-m`:538 is an AND of nine families (M2-20: every part of the admin panel follows the staff country scope, and legal-entity scopes
exist). Eight were closed in earlier rounds. The ninth read, in the row's own words:

> LEGAL-ENTITY scopes do not exist at all -- `legal_entities` is built and `admin_country_scopes` has no entity column, so an employee
> cannot be restricted by company. [...] `legal_entities.country` is UNIQUE, so an entity is a country today and a scope by entity would
> be a scope by country under another name.

Both halves of that cannot be true at once. If a country scope IS a company scope, then an employee CAN be restricted by company, and the
row's blocker is its own second sentence refuting its own first. The argument is correct; it had never been executed. This programme has
been wrong about correct-sounding sentences before — a guard that failed open, a census that sampled, a pin that was green on the base
application code — so the argument is now a test.

`tests/Feature/StaffScope/ACountryScopeIsACompanyScopeTest.php`, 6 tests, one per step of the argument:

  - **one company for each country**: the ENGINE refuses a second company in a country. Not the application remembering not to write one;
  - **one country for each company**: `legal_entities.country` is `NOT NULL`, so no company exists that no country names;
  - **therefore the companies a restricted employee reaches are exactly the companies of their countries**, read off the orders the real
    narrowing leaves them (`StaffCountryScope::narrowRawOrders` → `StaffOrderVisibility::constrainOrders`, the same path the panel's own
    lists and sums go through). An employee of SA and KW reads those two companies' rows and no third; the Emirati company's order is
    refused by id as well, and a list holding one of theirs and one of another company is refused WHOLE rather than filtered down; a
    grant that resolves to nothing reaches no company; and an employee with no grant row reaches every one of them, which is the dormancy
    this slice ships with.

**The equivalence carries its own expiry, and that is the part worth keeping.** The test asserts `$table->unique('country')` is still in
the migration, and its failure message says what the next engineer has to do: the day a country may hold two companies, "the employee's
countries" stops being "the employee's companies", `admin_country_scopes` needs an entity column, and this row goes back to MISSING. A
decision not to build something is only safe while the condition it rests on is checked.

Teeth, each watched red before the commit: the narrowing made a no-op (3 failures), the unique key dropped from the migration (2), the
country column made nullable (1).

**The row moves MISSING → CODED, not MET, and the distinction is the point.** What is proven is that the restriction a reader would call a
company scope is in force. What is NOT proven is that a scope KEYED BY ENTITY exists, because none does. Whether this criterion's words
are satisfied by a proven equivalence is the owner's reading of its words, not mine; if they are not, an entity column is the work, and the
test above is what tells anybody doing it which assumption they are replacing. Figures: **1,567 MET / 123 CODED / 79 MISSING of 1,769** —
in code 1,690 (96%), proven 1,567 (89%).

**What the whole-directory run says.** `tests/Feature/StaffScope` is 850 tests / 21,344 assertions green on SQLite locally with this
added, so the new world-building (the legal-entity world beside the staff world) does not disturb the 40 test classes already there.

## Round 19, fourth pass — the security test strategy has no axis for the class about keys (2026-12-08)

M3-08's third and fourth criteria (`axis-m`:1188 and `axis-m`:1189) asked two questions of the nine threat classes: does each appear in
the Discovery risk register, and does each have a test axis. Both had been answered in this card's own line (3) — a tracker note, which is
the one place a reader of `docs/gcc/THREAT_MODEL.md` will never look, and which no test can see.

Both mappings are now IN the threat model, one line per class, and both are checked by `ThreatModelTest`:

  - **the risks** each class's section names its ids with what each one says — R-004/006/020 country context, R-005/053 staff scope,
    R-007..010 money and ledgers, R-016/050 one credential row for every market, R-011..014 currency, R-048/049 stock, R-025/026/055
    cache and theme, R-058 notifications, R-071/116 webhooks. The guard fails when a class names none and when an id resolves to no row
    of report 05. It deliberately does not judge whether the ids are the RIGHT ones: that mapping is editorial, written down so a reader
    can disagree with it;
  - **the axis** each class names the axis report 09 defines for it, and the guard asserts the axis is a real `### A<n>.` heading.

**The measurement found a gap this row had never named.** Report 09 defines axes A1 to A13 and packages B1 to B13. Seven classes have an
axis: A1 country leaks, A4 staff access (with the B8 authorization matrix), A3 money, A5 currency, A7 stock, A6 theme and cache, A10
notifications. Two do not, for two different reasons:

  - **leaked integration keys has no axis at all.** Not one of A1–A13 or B1–B13 is about a credential. The nearest is the secret scan
    inside package B11, which is the customer app's own files. The control in this repository is the leak guard that runs on every change,
    so the class is pinned — what is missing is an axis that asks the question of the platform. The row's old text named only the webhook
    gap, so this one had never been written down anywhere;
  - **mixed webhooks and historical orders is B15**, and report 09's own note (§2.2) says B14 to B17 and A14 are proposals of report 10
    that "were not defined in this report; they are added after the owner's approval". The axis does not exist until that approval.

**Where the teeth are.** The guard allows an undefined package to be named only while the class says it is undefined, and it asserts
report 09 STILL CARRIES THAT NOTE. The day the owner approves those packages and 09 defines them, the note goes, this test goes red, and
the threat model is brought up to date — instead of keeping a sentence that quietly stopped being true. Five mutations, each watched red:
an R-id that resolves nowhere, a risks line deleted, B15 claimed as defined, A14 named as a class's own axis, and report 09's note removed.

`axis-m`:1188 goes MET on the run of the head that carries the guard. **`axis-m`:1189 stays CODED**: seven of nine, one waiting on the
owner's approval of B15, one needing a keys axis nobody has written. Raising it would be the reclassification this programme is not
allowed to do.

## Round 19, fifth pass — the migration plan's 27 tables were classed in an annex and checked by nothing (2026-12-08)

`axis-m`:976 (M2-V3) asked that every table the migration plan touches be classed global or per market, and had stayed CODED since it was
written with four reasons. Three had quietly expired: all three documents it said were off `main` are on `main` now (rounds 14 to 18), and
two of its reasons were about the vocabulary of the classes rather than about anything missing. The fourth was the real one, in the row's
own words: **"The classification exists as documents and is checked by nothing."**

**What `tables` in the ownership register could never answer.** It speaks for what a migration CREATES, and
`given_an_owner_by_this_programme` for what this programme gives an owner column to. Neither speaks for a table the plan is GOING to
touch — which is exactly where the six-market decision gets made. What `orders`, the two ledgers and `seller_wallets` are owned by is
decided by the column phase 1 adds to them, not by the migration that created them in 2021.

So `docs/gcc/table-ownership.json` gained `named_by_the_migration_plan`: **27 entries, one per table report 07's expand and backfill phases
name**, each carrying the class its own source states, quoted so the quote can be resolved — 18 from the inventory's per-table matrix
(E03 §2.2's proposed-class cell, verbatim), 6 from its PROPOSED anchors (§5.1, by entity name), 3 decided in the register itself with the
reason written down. Seven names in those phases are flags, column types or a column, and are excused by name with what each is instead.

**The measurement is the answer to the row's own question.** Of the 27:

| How the scope stands today | How many | Which |
|---|---|---|
| created by a migration with a scope | 6 | `legal_entities`, `payment_gateway_accounts`, `provider_fulfillments`, `order_taxes`, `sales_channel_accounts`, `inventory_locations` |
| given an owner column by this programme | 4 | `orders`, `admin_wallets`, `vendor_ledger_entries`, `products` |
| in the frozen `inherited` bucket: NOT decided | 4 | `order_transactions`, `wallet_transactions`, `loyalty_point_transactions`, `refund_transactions` |
| in no section of the register: the dump, untouched | 6 | `order_details`, `transactions`, `payment_requests`, `seller_wallets`, `admin_wallet_histories`, `order_item_commissions` |
| in no section of the register: a proposal that does not exist | 7 | `countries`, `storefronts`, `customer_balance_accounts`, `backfill_journal`, `invoice_sequences`, `reconciliation_runs`, `fulfillment_accounts` |

**Where the teeth are.** `tests/Unit/Architecture/EveryTableTheMigrationPlanTouchesIsClassedTest` (4 tests, 395 assertions) fails when the
plan names a table with no entry, when an entry names a table the plan no longer names, when a class is not a quote from the document the
entry names, and when `scope_today` disagrees with the register — because that field is COMPUTED and not trusted, so the day one of those
ten undecided scopes is decided, this file has to say so. The exemption list is held the same way: an exemption the phases no longer
mention fails, and so does one the register classifies or a migration hands to `Schema::create` or `Schema::table`. Six mutations, each
watched red and then restored: an entry dropped, an entry for a table the plan does not name, the inventory misquoted, a `scope_today`
that disagrees with the register, `products` hidden in the exemption list, and `transactions` — a table of the dump — hidden there.

**`axis-m`:976 stays CODED**, and not for want of a check: ten of the 27 tables still have no decided scope in the schema, which is what
"every table is classed" asks for. What changed is that the gap is a number a test keeps true instead of a sentence in an annex.

## Round 19, sixth pass — the app repositories' scan is shown refusing, in CI (2026-12-08)

`axis-m`:465 and `axis-m`:466 (M1-V2) asked that the seller and customer app repositories refuse a pull request that adds a secret or
personal data. Both had been CODED for rounds, and by 2026-12-08 only one reason was left in either row, written in the customer row's
own words: **"nothing in CI has shown the scan REFUSING anything (by design — planting a secret-shaped string on a remote is
forbidden)."** Everything else had been closed: the scanner and the `leak-guard` job are on both repositories' `main`, both answer every
pull request with no base filter, and both are green.

That reason is a real one and the prohibition behind it is right: a secret-shaped string pushed to earn one red run is in the history for
good. But it left the gate's only evidence off the repository — proved by hand, on somebody's machine.

**So the refusals are planted at run time.** `.github/scripts/leak-guard-selftest.php`, byte-identical in both repositories as the
scanner it drives is, creates a git repository in a temporary directory, commits planted lines into it, drives the **real** scanner over
the range as a process — not a copy of its rules — and deletes it. Every secret-shaped string is assembled from pieces, so no line of
the selftest is a line the scanner itself would refuse.

| | How many | What |
|---|---|---|
| must be refused | 13 | a private-key header, a cloud access key, a signed token, a password inside a URL, `android/key.properties`, a keystore, an environment file, a customer's e-mail address, each of the six markets' mobile shapes, and a secret added and taken out again inside one range |
| must stay quiet | 7 | a Flutter version string, an SDK version, an eight-digit total, a dialling code with no number after it, an invented person in a `test/` fixture, an address at a domain kept for examples, and the `.env.example` a repository is meant to carry |

**Teeth, both ways**, each watched locally and then restored: disabling the `gcc-mobile-number` rule fails five of the refusals, and
removing the `test/` fixture exemption fails a case that must stay quiet. The best evidence in this pass is an accident: the first draft
wrote a password-bearing URL whole, and the scan refused the selftest file itself.

**The runs.** Seller: [PR 29](https://github.com/fullstackfull/lavkooappseller/pull/29) on `a23d27bd`, run 48173893084, job
147858684148 success, step 5 'The scan refuses what it must, proved on throwaway repositories' success, log line *"All 20 planted cases
agree with the scanner: every refusal still refuses and every quiet shape stays quiet."* Customer:
[PR 35](https://github.com/fullstackfull/lavkooapp/pull/35) on `b6d823a1`, run 48174066345, job 147859290526 success, step 5 success.

Both rows go **MET**. What is still not true, and is the owner's: `main` is unprotected with no ruleset in either repository, so this is a
red check and not a gate (M1-16, DR-4), and GitHub's own secret scanning and push protection cannot be read from here. The count moves to
**1,569 MET, 121 CODED, 79 MISSING**.

## Round 19, seventh pass — the rollback half of the migration plan said the easy thing about 34 migrations (2026-12-08)

`m-427` asks that a new table state why it exists and that **a change to a historical relation have a compatibility and rollback plan**.
Its evidence is `docs/gcc/MIGRATION_REGISTER.md`, which is generated from the migrations themselves, so the card rests on what the
generator reads. Read row by row, it got its hardest column wrong.

| What the register says | What it said before | What the migrations say |
|---|---|---|
| 86 tables added, 59 justifications, each over the 150-character floor | the same | unchanged, and guarded already |
| 36 changes to 28 tables older than this programme, no empty cell | the same | unchanged |
| **34 rollbacks that REFUSE while a row still carries what it added** | "drops the columns it added", for every one of them | `throw new RuntimeException("Orders carry a selling company. …")` and 33 like it |
| the attribution migration changes `wallet_transactions` and `loyalty_point_transactions` | it named six of its own COLUMNS as the tables | `foreach (self::COLUMNS as $name => $columns)`, whose KEY is the table |

The first is the half a release manager leans on hardest: a step planned as a quiet reversal that in fact throws while any row carries a
market, a company or a payment. The rollback column now reads `refuses while <the condition its own down() throws under>, else <what it
then does>`, the condition read out of the thrown message — concatenation joined, the class's own constants resolved, cut to the one
sentence that states the condition. The second was a reader that matched a loop's key variable as though it bound the values; it now asks which half a variable
binds, and reads an array constant's keys where it binds the key.

Two cases hold both, and neither can pass by being empty:
`MigrationRegisterIsCompleteTest::test_a_rollback_that_can_refuse_says_so_in_the_register` reads every `down()` in the tree, finds the 34
that throw and requires each row to carry its refusal (floor of 25), and `test_no_row_names_one_thing_as_both_a_table_and_a_column_of_itself`
fails on a name in both cells of one row of the column section. Mutations confirmed red and restored: the refusal left unread, and the key
branch removed from the loop reader. 11 cases, 818 assertions green; `tests/Unit/Ci` and `tests/Unit/Architecture` together 605 green.

`m-427` flips on the run of the head that carries these cases. What is still NOT claimed: no rollback has been executed against production
data, and the register says so itself.

## Round 19, eighth pass — the net said nothing names a file that something does name (2026-12-08)

The seventh pass changed a generator, and `docs/gcc/tools/which_tests_name.php` — the net this branch runs before every commit — answered
that no test file names it. `MigrationRegisterIsCompleteTest` holds that generator's path and runs it.

The reader looked up the class a changed file DECLARES. A generator under `docs/gcc/tools/` declares none: it is a script of plain
functions, so the reader found no name, looked up nothing, and printed the one answer a session wrongly acts on — *nothing covers this*.
A file that declares no class is now looked up BY ITS PATH, which is how a test names such a thing.

`tests/Unit/Ci/TheLocalTestNetFindsWhatNamesAChangeTest.php`, 3 cases / 10 assertions: a class file is answered with the tests that name
it, a class-less script with the test that holds its path, and a change with nothing to look up says so rather than printing an empty
answer. Two mutations confirmed red — the path fallback removed, and the class branch left to match nothing.

## Round 19, ninth pass — the activation audit line was proved on the one market a wrong one would pass (2026-12-08)

`axis-f`:47 named the hole of itself: every assertion about the `theme.activated` audit context used a Saudi theme, so an activation line
that recorded a hard-coded `SA` would have passed every one of them. The card had said so and nothing had closed it.

`StorefrontThemePublishTest::test_the_audit_line_of_an_activation_in_another_storefront_names_that_storefront` activates an **Emirati**
theme with a Saudi one present and asserts the line's context is `{"storefront":"AE"}`, with the subject the theme's own id and type. The
code was already right — `ThemeManager` records `$themes->auditContextOf(theme: $activated)` and `StorefrontThemeResolver::auditContextOf()`
reads the theme's own column, not the request's market. Two mutations confirmed red, one of them discriminating: with a fixed `SA` in the
activation line, only this new case and the dormant-state case fail. 11 cases / 51 assertions green.

## Round 19, tenth pass — a fifth of the citations had been followed by a person and by no run (2026-12-08)

`docs/gcc/tools/check_citations.php` is the instrument half a dozen criteria rest on, and its own test file said where it stops: the case
that follows the two app repositories' citations SKIPS unless a checkout of each is beside this one, which is true in a session that cloned
all three and in **no CI job there has ever been**. 2,457 citations — a fifth of the total, over 330 distinct paths — were counted, reported
unfollowed, and checked by a person. That is the same shape as the sixth pass's finding one level up: a gate whose only evidence was off the
repository.

| | Before | Now |
|---|---|---|
| In a job holding this repository alone | 9,263 followed, 2,457 counted and unfollowed | **11,720 followed, 0 unresolved** |
| A citation of an app file that is nowhere | counted, never followed, green | exit 1, names the citation |
| A line past the end of an app file | counted, never followed, green | exit 1, names the recorded length |
| The record itself | — | compared against the checkouts wherever they are at hand |

`docs/gcc/app-repository-citations.json` is the reading written down: per repository the SHA its citations are pinned to, and per cited path
the number of lines the file had at it (`lavkooapp@0df8b09`, 170 files and 1 document; `lavkooappseller@8ea0092`, 157 files and 2 documents
— 330 paths, which is every one the documents cite). `--record` reads it in place of a checkout; `--repo-root` still wins over it, because
the record cannot confirm itself. `--write-record` refuses from a run with faults and from a run with no checkout to read, so the record is
only ever the result of a check that passed. Five new cases in `AuditCitationsResolveTest`: 13 cases / 399 assertions. Two mutations
confirmed red and restored — a recorded length inflated by 40, and a recorded path deleted.

**And the net that was supposed to catch this read only `.php`.** Handed `docs/gcc/table-ownership.json`, `.github/workflows/ci.yml` or
`docs/gcc/STATUS.md`, `which_tests_name.php` answered "no changed PHP files outside tests/ to look up" — for the three kinds of file this
programme changes most. The workflow is named by **17** test files, the ownership register by **5**, STATUS by the guard that fails when it
describes a world that has moved on. All were being dropped at the filter. `LOOKED_UP` now holds `.php`, `.json`, `.md`, `.yml` and `.yaml`;
`TheLocalTestNetFindsWhatNamesAChangeTest` gained a case naming a guard per kind, and the narrowing mutation goes red on it.

`tests/Unit/Ci` 313 / 3,964 green; with `tests/Unit/Architecture`, 768 / 5,669.

## Round 19, eleventh pass — "no work is lost" was a figure nobody could repeat (2026-12-08)

The owner's first standing requirement is that no work is lost. 144 pull requests of this repository were closed without being merged —
their work carried into a later branch instead, round by round — and the audit of 2026-12-04 measured **834 of 834** added files present on
the integration head. It reported the figure and not the list, so nobody could repeat the measurement and nothing could notice a recovered
file leaving the tree afterwards. That is this programme's recurring defect, applied to its most important claim.

`docs/gcc/tools/collect_closed_pull_request_files.php` collects the list (it needs `gh` and network, so it runs by hand, like the ALTER
measurement) and `docs/gcc/closed-pull-request-files.json` holds it:

| | |
|---|---|
| Closed, unmerged pull requests | **144** |
| Of those, ones that added a file | **125** |
| Distinct paths they added | **1,303** — 469 more than the audit's scope |
| Of those, absent from the tree today | **0** |
| Of those, present but empty | **0** |

`NoWorkOfAClosedPullRequestHasLeftTheTreeTest` reads it in every CI job: 3 cases / 3,869 assertions. A recorded path that goes missing or is
emptied fails by name, with the pull requests that added it. A path deliberately removed since is not a failure to work around — it goes
into `absent` with its reason, where the guard requires it to **stay** absent and to carry a reason of its own, so `absent` cannot become a
place to put anything inconvenient. The floors on the path and pull-request counts are asserted too, because a record emptied of its paths
passes the first case by having nothing to check. Two mutations confirmed red and restored: a recorded test file moved aside, and an excused
path that is in fact in the tree.

What is NOT claimed: that a file's CONTENT is what the closed pull request wrote. A file can be present and rewritten since, which is
ordinary development. `axis-m`:45 stays CODED — it asks about stacked bases and conflict pairs, and that world no longer exists — with the
note recording that the half of it that matters is now checked.

**And the net was widened once more, carefully.** A guard over a SET of files names the set and not one of them: the criterion guards read
`docs/gcc/tracker`, so a changed card was named by nothing under its own path while two of them would go red for it. A file looked up by
path and found by nothing now falls back to its DIRECTORY — and only then, because a directory names every test that cites any file in it,
which for a file something does name would bury the answer among its neighbours. The case makes its own nameless input inside the tracker
directory and removes it again, because a card that exists is named by something, if only by the case using it as an example.

`tests/Unit/Ci` 317 / 7,837 green.

## Round 19, twelfth pass — the same record on the other two repositories (2026-12-08)

The requirement is the three repositories', and only each suite can read its own tree, so the eleventh pass is finished by carrying the
record and the guard to both app repositories. `collect_closed_pull_request_files.php` took `--repository` and `--tree`, and was run once per
repository from the checkout beside this one.

| Repository | Closed, unmerged | Of those, added a file | Paths | Absent | Empty |
|---|---|---|---|---|---|
| `lavkoo` | 144 | 125 | 1,303 | **0** | **0** |
| `lavkooapp` | 28 | 20 | 78 | **0** | **0** |
| `lavkooappseller` | 11 | 8 | 84 | **0** | **0** |

**1,465 recovered paths across the three repositories, and not one of them is gone.** The two Dart guards are the same three cases as the
backend's, written in the style `dart format` produces, each with its own two floors; `lavkooapp` `a2e7e5b` and `lavkooappseller` `1d017c5`,
both pushed, both suites gated on formatting and the analyzer as well as on the cases.

Their heads before this were green on both repositories — `lavkooapp` run 48180600911 on `7bffd13` and `lavkooappseller` run 48180630693 on
`ca20c17`, formatting, analyzer, whole suite, leak guard and the seller's Android build — which is also the app half of `m`:1383.

## Round 19, thirteenth pass — the script every published figure comes from was checked by nothing (2026-12-08)

`count.php` produces the MET / CODED / MISSING totals, the per-axis table, the launch-ready figure and the evidence classification. Every
number this programme publishes — in `EXECUTIVE_ASSESSMENT.md`, in `STATUS.md`, in every handoff and every pull request body — comes from
it. `ExecutiveAssessmentIsCurrentTest` has eight cases and **every one of them compares the DOCUMENT against what the script prints**, which
leaves the script itself unchecked: a counter that stopped recognising a tag, counted a criterion twice or skipped an axis file would move
every figure together and all eight would stay green. The owner's standing rule names the matching risk from the other side — MET numbers
must not rise by reclassification — and a counter nobody checks is how they could rise by accident.

`count.php` took a `--tracker` option (defaulting to the real tracker, so every other caller is unchanged) and `tests/Fixtures/counter/`
holds two axis files, one requirement per shape, whose figures can be counted by eye:

| Shape | Requirement |
|---|---|
| A block with no criteria, which is not a requirement at all | A-1 |
| Proven and launch-ready: nothing waiting on an owner or a reviewer | A-2 |
| Coded, and waiting on a reviewer, so not launch-ready | A-3 |
| Partial, and waiting on a decision | A-4 |
| Not started | A-5 |
| The evidence edges: a dead-head run, a draft, a draft **and** a commit, and English that looks like one | B-1 |

`TheCounterEveryFigureComesFromCountsWhatItSaysItDoesTest` asserts the rows cell by cell — **5 requirements, 12 criteria, 6 MET, 2 CODED,
4 MISSING, 1 proven, 1 coded, 2 partial, 1 not started, 1 decision, 1 review, 1 launch-ready**, 63% / 75% / 67% development — the evidence
classification (5 after the merge, 2 on a draft head, 1 naming neither, 3 distinct test files), the summary line, that the real tracker is
still counted when no directory is named, and that a directory holding no axis file is refused rather than counted as empty.

Two mutations confirmed red and restored. The proven rule loosened to ignore CODED makes A-3 read as proven. The SHA pattern's digit
requirement removed makes the fixture's `effacade` — eight hex letters and no digit — read as a commit, which is the precise reason that
lookahead is there.

5 cases / 14 assertions. `tests/Unit/Ci` 322 / 7,851; with `tests/Unit/Architecture`, 777 / 9,556.

## Round 19, fourteenth pass — the run was read, and five of the rows waiting on it were waiting on nothing else (2026-12-08)

Run **48179846798** on `05e728af` is the first round-19 run on a head that carries every guard the twelve passes before this one wrote.
Reading it is not a formality: eleven rows of the tracker said, in as many words, that what they lacked was a run of their own, and a
reader cannot tell which of those were true until the run exists. It did, so they were read one at a time.

**Five flipped to MET**, each on a job of this run named in the row itself:

| Row | What it says | The job |
|---|---|---|
| m-23 | The hub and STATUS describe today, not four merges ago | 147879738662 / 147879738303 (`the-rest`, 8.3 and 8.2) |
| m-427 | A new table states why, and a changed historical relation has a compatibility and rollback plan | the same two |
| m-1126 | The built slices have design documents | the same two |
| m-1189 | Every class appears in the Discovery risk register | the same two |
| b:270 | A product's catalogue fields are per market | 147879738210 (`storefront-security-channels`) |

**Five were re-cited and STAY CODED**, which is the half of this pass that could have been got wrong by wanting a number to move:

- **a:732, i:179 and i:182** — the marketing-consent rows. All three open with a parenthetical reading from Discovery that is now
  years of work out of date: *'no consent check or unsubscribe link in any tree'*, *'no consent record or gate in any tree'*. The gate,
  the record, the signed link and the withdrawal path are all on `origin/main`. The preambles are marked stale where they stand rather
  than deleted, and the figures behind them are no longer this machine's: `Marketing consent tests` runs all of `tests/Feature/Marketing`
  -- **187 tests / 619 assertions** -- green on MariaDB 11.4.2 (job 147879955073) and MySQL 8 (job 147879955116). What keeps all three
  CODED is unchanged and no run can close it: there is no newsletter SENDER for a send to be skipped by, WhatsApp has no footer to carry
  an unsubscribe link, the push channel has no per-customer recipient to ask about, and SMS has no marketing sender to gate.
- **d:140** — the currency-at-placement row, whose first stated reason for not being MET was that *every figure here is self-measured*.
  That reason is closed by this run and nothing else is: all ten classes it names ran green on a runner nobody here drives, the two
  SQLite shards being complementary by construction (`--filter '/^Tests.Feature.(Storefront|Security|SalesChannels)/'` against
  `--exclude-filter` of the same, held together by `CiTheSqliteSuiteSplitRunsEveryTestTest`), with four of the ten meeting real engines
  in the same run as well. It stays CODED on its fourth reason, which is a product gap: the per-row decimal places are still read from
  the platform setting at print time.
- **m-976** — every table the migration plan touches is classed. `EveryTableTheMigrationPlanTouchesIsClassedTest` ran green in five jobs
  on three engines (147879738662, 147879738303, 147879954949, 147879955017, 147879953860). The check is proved; the classification it
  reports is not finished -- **ten of the 27 tables still have no decided scope** -- and those are different claims. CODED.

The counter moved as those five flips say it should and no further: **1,574 MET / 116 CODED / 79 MISSING of 1,769**, in code 1,690 (96%),
proven 89%. The evidence classification moved by one row, from a draft head to a run read after the merge, which is m-976's citation and
not a reclassification of anything.

One row that was waiting on this run cannot be closed by it. **m:1383**'s backend case lives in `f9f294e2`, which is held unpushed so
that this run would survive to be read; its two app halves are already green (lavkooapp run 48180600911 on `7bffd13`, lavkooappseller
run 48180630693 on `ca20c17`). It waits for the run after the next push, which is the honest answer rather than a citation of a run that
never executed it.

## Round 19, fifteenth pass — the net read a sentence of English as a type, and answered with the whole suite (2026-12-08)

The pass before this one widened the local net to the kinds of file this programme changes most: registers, workflows, documents. Asking
it about the tracker notes just written produced an answer **1,446 test files long**, every one marked as named by a type called `set`.

There is no such type. `docs/gcc/EXECUTION_STATE.md` line 417 reads

    trait set, every creation `hasTable`-guarded.

-- prose, wrapped by a line break so that the sentence happens to BEGIN with the word `trait`. The declaration pattern was being applied
to every looked-up file rather than only to PHP, so it read that line as a declaration, took `set` as the name, and grepped the suite for
it. 1,446 of this repository's test files contain the three letters somewhere.

**This is the same failure the net was built to stop, wearing the opposite face.** The documented reason constants are not looked up is
that `TABLE`, `TYPE` and `SETTING` match hundreds of files and *"the answer becomes 'run everything', which is not an answer"*. An answer
of 78 directories is not more thorough than an empty one; it is the empty one with a cost attached, and worse, because a session runs it,
waits, and believes it asked.

The fix is one condition: a declared name is read out of a `.php` file, and a file of any other kind is looked up by its path, then by its
directory. `declaredNameIn()` now says what it does in its name.

The tooth is the SHAPE of the needles rather than a count: a file that is not PHP contributes a needle with a `/` in it, so a bare word in
the list is the defect. `test_a_documents_prose_is_never_read_as_a_type_declaration` writes a document wrapped exactly as the record that
caused this -- the keyword starting a line, which is the only position the pattern looks at -- and fails on any needle without a slash.
The first draft of that case kept `trait` mid-line and the mutation stayed GREEN, which is recorded in the case itself: a fixture that
does not reproduce the position proves nothing.

Mutation confirmed red and restored: the `.php` condition removed puts `set` back in the looked-up list.

6 cases / 23 assertions. `tests/Unit/Ci` with `tests/Unit/Architecture`: 778 / 9,561.

## Round 19, sixteenth pass — the closed pull requests were a third of "no work is lost" (2026-12-09)

The eleventh pass recorded every file a CLOSED, unmerged pull request added, and the twelfth did the same for the two app repositories.
That answered the owner's first standing requirement for the population a reader naturally thinks of. It is not the population.

**82 branches are still ahead of `main` in this repository, and most of them never had a pull request at all.** A round's work was
organised as lanes feeding an integration branch, and the integration branch is what was merged; the lanes were simply left where they
were. Of the 1,023 distinct paths those 82 branches added since their own merge bases, **680 are in no closed pull request's record** --
so the measurement everyone had been reading covered a third of the question and was being quoted as the whole of it.

Commit identity cannot answer this and was never going to. A squash merge gives a lane's work a new commit id, so `rev-list --count` says
`origin/claude/adoring-davinci-xtmecg` is **1,266 commits ahead** of `main` while every change it made is in `main` twice over. What
distinguishes that from work thrown away is FILE PRESENCE.

The answer: **1,023 of 1,023 added paths are in the tree, zero absent.** In the two app repositories, 6 of 6 and 5 of 5.

The second half is the 32 paths these branches hold that the tree does not, and every one of them is accounted for by the NON-MERGE commit
that removed it and by that commit's own words -- the round squashes were useless here, since one of them removed two dozen files and its
subject names none:

| Commit | What it said | Paths |
|---|---|---:|
| `ca5a7c83` | fourteen controllers nothing could reach, and the census that found them | 19 |
| `4cfcb7ee` | nine addresses this platform served and could not reach | 3 |
| `aa2813ea` | No middleware is left where nothing can reach it | 2 |
| `b02bb354` | Census every log call for a secret | 2 |
| `7a7a03a4` | Delete the unrouted duplicate Paystack controller | 1 |
| `5c124065` | Taking cash off a courier is one write | 1 |

`docs/gcc/tools/collect_unmerged_branch_files.php` collects all of it, with `--tree` for the two app repositories so the question is asked
once in one place rather than reimplemented in Dart. It needs every remote ref, which a CI checkout has not got, so the measurement is
recorded in `docs/gcc/unmerged-branch-files.json` (284 KB; a path's branch list is comma-joined, which took the file down from 1.1 MB) and
the guard reads the record and the working tree.

`tests/Unit/Ci/NoWorkOfAnUnmergedBranchHasLeftTheTreeTest` -- 3 cases / 64,471 assertions -- holds the added paths present and non-empty,
the record's own figures (82 branches, 1,023 paths, 40-character shas, every branch index a path names resolvable), and the 32 removals
ABSENT, each with a commit and that commit's words, so a silent re-introduction of a controller this programme deliberately deleted is a
red test rather than a surprise.

Four mutations confirmed red and restored: a recorded path the tree lacks; a path dropped from the record; `Auth/LoginController.php` put
back; a removal whose commit said nothing. The two app repositories carry the same three cases in Dart, pushed as `dca4203` (customer) and
`0b98815` (seller).

**2,145 distinct paths are now measured present across the three repositories** -- the 1,465 of the closed-pull-request records plus these
680. None of them is gone.

## Round 19, seventeenth pass — a citation of CI was, until now, unfalsifiable (2026-12-09)

Every one of the 1,184 pieces of evidence in the tracker that says a criterion is MET rests on a run id or a job id. Nothing could check
one. A reader had no way to tell a job that passed from a job that failed, from a job that never existed -- and the writer of the line had
no way either, which is the part that matters, because a wrong citation then survives every later pass that quotes it.

`docs/gcc/tools/collect_cited_ci_ids.php` extracts every nine-to-twelve digit id from the tracker and asks GitHub, in all three
repositories, what each one is. `docs/gcc/cited-ci-ids.json` is the answer for **307 ids** -- 134 runs and 167 jobs -- and **`not_found`
is empty**: every id this programme has ever cited exists, with the conclusion GitHub records for it, and for each non-green one the names
of the jobs that failed.

`tests/Unit/Ci/EveryCiIdTheTrackerCitesIsRealAndGreenTest` -- 5 cases / 942 assertions -- then holds four rules:

- every cited id is in the record and known to GitHub;
- a number that is not a CI id is excused BY NAME in the tool, with a reason of at least sixty characters;
- **a cited run or job that did not pass says so on the line that cites it**;
- an unfinished run is cited only beside a finished green job of its own.

The third rule is the one that found things. **91 of the 307 ids are not green** -- overwhelmingly the `Deployment overlay` job, which is
red by design, and the runs that carry it -- and 15 lines cited one of them while reading as proof. All 15 now name the conclusion. The
fourth rule caught a line of this very pass: d:805 cited run 48179846798 while it was still in progress, and now cites the two finished
jobs that actually ran the Torod test.

Two mutations exposed holes in the INSTRUMENT rather than in the tracker, which is the reason to mutate an instrument at all:

- A planted `49999999999.` at the end of a sentence passed. The extractor's right-hand boundary rejected a following dot, so an id ending
  a sentence was never read. Fixed, and the pattern is written with `[.]` rather than `\.` so the text the guard reads out of the tool
  means what the PHP string means. 305 ids became 307.
- The acknowledgement word list accepted a bare `red`, which matches `recorded`, `required` and `credited`. With the loose word in, three
  unacknowledged lines were visible; with it out, fifteen. The exclusion and its reason are written down in the guard.

Four further mutations confirmed red and restored: the planted id; an excuse with no reason; the tool's `const ID` renamed; and the
acknowledgement words stripped from a line citing a failed run.

One genuine CI red was fixed rather than re-run. Job 147879955064 of run 48179846798 measured four seconds of a five-second block in
`tests/Feature/Security/OneTimeCodeResendBlockTest`: the row was written in one second and read in the next. The clock is now frozen with
`travelTo(now()->startOfSecond())` and released in a `finally`, which is the second flake of that family in that file, recorded there.

## Round 19, eighteenth pass — a file that had moved was called pristine, and the next test was failed for it (2026-12-09)

The seventeenth pass's work was committed, and the local net named ten directories to run. Running them turned up a failure in a place
nothing had changed: `tests/Feature/Security`, 4,853 tests, ONE failure, in `SocialLoginConfirmationTest`, which writes no language key,
renders no undefined message and passes alone.

What failed was the digest guard that test arms: `resources/lang/en/new-messages.php` had one digest when the guard was armed and another
when it was compared. The test had not written it. The restore had.

`Tests\Support\LanguageFiles` holds a copy of every tracked `new-messages.php` and puts it back after EVERY test -- 196 test classes
depend on it, `Tests\TestCase` calls it unconditionally, and reading 3.8MB after each of twenty-two thousand tests is not affordable. So
it asks a file's SIZE and MODIFICATION TIME first and reads the bytes only for a file one of those says has moved. Its own comment said
why that was safe: "translate() rewrites the whole file through AtomicFile, which replaces it, **so a write always moves both**."

That sentence is false, and the two ways it is false compound:

- a write that leaves the byte count alone moves only the time -- `var_export` normalising a file it added no key to;
- `filemtime()` has one-second resolution, so a write that lands in the SAME WHOLE SECOND as the mark moves neither number.

A file in that state counted as pristine while it held something else. The restore skipped it, it stayed wrong across test after test, and
the first test to arm a digest guard was failed for a difference made before it started. One failure in 4,853 is what that looks like:
not a defect in the test that reports it, and not reproducible by running that test.

The fix is one fact instead of two guesses: a pristine file is STAMPED with a modification time no write can produce (`PRISTINE_AT`,
1980-01-01), because `rename()` and `file_put_contents()` both set the time to now. A file still carrying the stamp, at the size it had
then, has not been written since. The stamp is remembered as it was ASKED for rather than as it reads back, so in a tree where the time
could not be set no file ever matches and every file's bytes are read: the answer is slow instead of wrong.

`tests/Unit/Ci/ALanguageFileThatMovedIsNeverCalledPristineTest` -- 4 cases / 5 assertions -- asks a CHILD PHP PROCESS each time, because
the class takes its copy once per process and a case inside this suite would be answered about the real working tree. The first case
reproduces the mechanism exactly: remember, then write a file of the SAME SIZE in the SAME SECOND, and require that it be reported as
moved. The mutation that matters is the original code -- the stamp removed and the read-back time trusted again -- and it reddens two of
the four cases.

A first attempt at the fix carried a flag for whether the stamp took, and the mutation that removed the flag stayed GREEN: the touch was
doing all the work and the flag was untested complexity. It is gone, which is recorded here because a mutation that passes is as much a
finding as one that fails.

## Round 19, nineteenth pass — fifteen finished cards were still asking for tests nobody wrote (2026-12-09)

`EveryTestACriterionNamesIsInTheTreeTest` reads acceptance criteria only, and its docblock says why: of the 82 test names the trackers
use that resolve to no file, 77 are proposals in a card's `(10) Next coding task`, where naming a test that does not exist is the point.
Firing on all of them would bury the real faults in eighty non-faults. That is right, and it left a population nobody had separated.

A proposal on a card with work left is a proposal. A proposal on a FINISHED card is an instruction. **15 cards whose own State line says
MERGED, INTEGRATED AND TESTED, COMPLETE IN CODE or CODED -- and every one of whose acceptance criteria is MET -- still open their
`(10) Next coding task` with "add tests/.../<Something>Test" for a class that is in no file**: A1-01, A1-07, A2-03, A2-11, C-06, C-07,
C-09, C-18, D1-08, F-01, F-14, G-01, G-04, H1-12 and I1-07.

This matters because this programme's sessions read `(10)` to choose what to do next. Each of those fifteen entries names a branch in the
same sentence -- `gcc/p1-storefront-context` (#8), "the PR 83 chain", "stacked on #76" -- and most of those branches were merged or
abandoned rounds ago. A session that obeyed one would write a test the programme had already decided it did not need, against a tree that
no longer exists.

Every one of the fifteen was in fact done under other names, by tests the card itself lists in its section (7): A2-11's address book by
`ApiAddressCrudTest`, `OrderAddressServiceTest`, `OrderSnapshotTest` and `StorefrontAccountAddressTest`; C-07's pool twins by
`PoolFiguresTest`, `PoolNetTest`, `StockAllocationTest`, `StockAllocatorTest` and `StockConcurrencyTest`; and so on down the list. Each
entry now carries that answer, after the plan rather than instead of it, because the plan is the record of what a round intended.

`tests/Unit/Ci/AFinishedCardNeverAsksForATestNobodyWroteTest` -- 3 cases -- holds the rule for the future: a finished card's next task
names no test that is in no file, unless the line says SUPERSEDED and names one a reader can open; and the scan reads at least the 49
finished cards with a next task that were there when it was written, so a renamed State line cannot empty it in silence.

Three mutations confirmed red and restored: the word that marks a plan superseded removed; a superseding note that names nothing in the
tree; a finished card's State changed so the scan reads fewer. The second of those exposed a hole in the GUARD rather than the tracker --
every corrected line cites the guard's own class, so until it stopped counting itself the case could never fail. That is recorded beside
the line that fixes it.

## Round 19, twentieth pass — four market decisions this programme took, recorded as undecided (2026-12-09)

A1-10's own next task says what to do with the `inherited` bucket of `docs/gcc/table-ownership.json`: 70 tables the single-market platform
created before an owner scope was a question, take them in families, start with the ones whose parent already carries a market. Before
spending judgment on any of them, the scan was run the other way round: which of these tables has a migration of THIS programme already
given an owner column to?

**Four.** `category_shipping_costs` (`2026_12_22_100100`, H1-14, read by `StorefrontCategoryShippingCosts`), `email_templates`
(`2027_01_11_100000`, I1-03, `MarketEmailTemplate`), `notification_messages` (`2027_01_10_100000`, I1-03, `MarketNotificationText`) and
`robots_meta_contents` (`2027_02_09_100000`, A1-V2, `StorefrontMarketRows`). Each carries `storefront_country`. Each migration says in its
own docblock why that is the row's owner. And each table's entry in the register said `inherited`, which the register itself defines as
"its scope is NOT decided, and deciding it is A1-10's remaining work".

Nothing could fail on that, because BOTH of the guard's owner-column scans skip the case. `ownerColumnsGivenToTablesNoMigrationCreates()`
exists for the dump's tables and throws away every table a migration creates in its second line; the scope check reads the register and
never reads a migration at all. Round 18 closed the same shape of hole one level over -- the modules' migrations were invisible to the
globs -- and this is its mirror image: a table visible to the create scan, and its later ownership decision visible to neither.

The card had noticed it without seeing it. A1-10's fifth criterion already said, in prose, that the per-category shipping costs carry a
market. So the card and the machine-readable register disagreed, and the register was the one the guard read.

A second population came out of the same scan, which the register had nowhere to put: **five market or company columns this programme adds
to tables it creates**, where a created table gets ONE scope and one `by` while the dump's tables have carried several axes each since round
18. `inventory_pools` (the market is part of the pool's unique key, and `''` not NULL because two NULLs do not collide and that one row's
`FOR UPDATE` is the whole single-writer guarantee), `odoo_posting_queue` (whose books a queued entry is in, frozen when it is queued),
`sales_channel_accounts` (the market AND the company -- the market was a SETTING, and a setting cannot be part of a unique key, so one
Trendyol seller id was one account for the whole platform), `storefront_legal_acceptances` (which company an acceptance was given to, where
a TEXT column had held one platform-wide value for all six storefronts) and `payment_routing_rules` (which SHOP a rule governs, beside the
destination it already named). `also_owned_by` records them, in the same shape and under the same demands as the dump's section: scope,
column, the migration that adds it, and a reason. Every primary scope is left where it was, because the row is still identified by its
location, its source, its account or its destination.

Two cases hold the rule: `test_no_table_whose_owner_is_undecided_is_given_an_owner_column_by_this_programme` and
`test_every_market_column_added_to_a_table_this_repository_creates_is_named_or_recorded`, the second checked in both directions. `storefront`
joins `OWNER_COLUMNS`, which it had never been in -- no dump table is given one, so the existing scan is unchanged by it.

TEETH, five mutations each killed by the right case: refiling `category_shipping_costs` as `inherited` fails both new cases; dropping
`inventory_pools`' axis names it; crediting the create migration for `sales_channel_accounts.legal_entity_id` prints the one that adds it;
an axis written for a column no migration adds fails the reverse direction; and narrowing the scan from `Schema::table` to `Schema::create`
reddens it on a different population, which is how the two scans are kept distinct.

Register after this pass: 180 tables, twelve scopes, **70 undecided (66 `inherited` plus 4 `module_unscoped`) rather than 74**, and five
owner axes recorded that were in the schema, in the code, and in no record. The 107 model tables with no entry at all are unchanged: all nine
of these tables had entries already, and what was wrong was what the entries said. Guard now 15 tests, 190 assertions;
`tests/Unit/Ci tests/Unit/Architecture` 795 tests, 75,059 assertions, green.

## Round 19, twenty-first pass — a variable table name hid eight more owner columns (2026-12-09)

The twentieth pass's scan found four tables whose owner this programme had decided while the register called the question open. It found
four and there were eight, and the four it missed were missed for a reason worth writing down.

`declares` exists in the register because `Schema::create($name, ...)` cannot be read statically. Exactly the same is true of
`Schema::table($name, ...)`, and nothing said so: the scan reads a block whose table it cannot name, finds nothing, and moves on. So every
ownership decision taken in a LOOP over a list of tables was invisible to all three scans -- and a loop is how this programme writes a
migration that treats two tables alike.

Four migrations do it, and between them they add EIGHT owner columns to six tables:

- `2026_12_03_100000` gives `refund_requests` and `refund_transactions` both `storefront_country` and `legal_entity_id` (D1-10: what a
  refund gives back was sold in one market and by one company, copied from the order when the row is made);
- `2026_12_05_100000` gives `wallet_transactions` and `loyalty_point_transactions` the same two (E-05, read by `MarketBalanceReader` and
  `StaffCountryLedgerScope`), and `2026_12_05_120000` adds the market again behind a `hasColumn` guard;
- `2026_12_23_100000` gives `integration_settings` and `provider_cities` `country`, which those two entries already named in their `by`.

All four of the first group were filed `inherited`. **And A1-10's own fifth criterion said, in prose, "the register now files them as
`storefront` rather than `inherited`" about the two ledgers.** It did not. That is the second false claim about the register found in one
criterion in two passes, both of them written by somebody who had done the work in the code and then described the record rather than
reading it.

The four are now `storefront` by `storefront_country`, each with the selling company recorded beside it as a second axis, and each with the
reason its own migration's docblock gives -- distinct reasons, because a copied reason reads as a decision and is none, and the guard
refuses two market-owned tables that share one. `adds_owner_columns_through_a_variable` declares what each of the four migrations adds;
`test_a_migration_that_adds_an_owner_column_through_a_variable_declares_what_it_adds` checks it in both directions, refuses a declared table
the register does not classify and a declared column that is not an owner column, and the declarations are fed to the two cases of the
twentieth pass, so a declared table whose scope says undecided fails there rather than here.

TEETH, three mutations: dropping the refund migration's declaration fails the new case naming it; declaring `currency_code` as an owner
column fails; declaring a table the register does not hold fails. Guard now 16 tests, 290 assertions.

`inherited_frozen_at` is **62**, down from 70 at the start of the day, and not one of the eight was a judgment: every one of them was
already decided, in this repository's own migrations, by this programme. What is left in the 62 is the real classification work, and the
card now says so.

## Round 19, twenty-second pass — thirty-one inherited tables classified in families (2026-12-09)

With the eight already-decided tables out of the way, A1-10's own next task is what remains: take the `inherited` bucket in families, and
start with the tables whose parent already carries a market. Thirty-one went, every `by` read from the table's own `Schema::create` block
and every first column it names checked to exist in a migration of this tree.

- **Ten through `orders`**, which this programme's migrations gave `storefront_country` and `legal_entity_id`:
  `order_delivery_verifications`, `order_details_rewards`, `order_edit_histories`, `order_expected_delivery_histories`,
  `order_status_histories`, `offline_payments`, `delivery_histories`, `refund_statuses` (through the request), and
  `digital_product_otp_verifications` (through `order_details`).
- **Seven through `products`**: `product_seos`, `product_tag`, the two digital-product pivots, `digital_product_variations`,
  `restock_products` and `most_demandeds`.
- **The cart pair through the PRODUCT a row holds**, which is what `StorefrontCartIsolationTest` proves of the storefront a row shows in and
  what the register already stated for `abandoned_cart_reminders`. Neither customer column can own a cart row: a guest's row carries no
  `customer_id`, and `seller_id` is the shop that sells the product rather than the owner of the basket.
- **Three courier tables through `delivery_men.seller_id`**, and `delivery_men` itself by `seller_id`: a courier is engaged by one shop, and
  the markets the shop serves are the shop's.
- **Eleven with an owner column of their own**: `shipping_types`, `stock_clearance_setups`, `stock_clearance_products`, `shop_followers` and
  `order_transactions` by the seller or the shop; `billing_addresses`, `referral_customers`, `product_compares` and
  `restock_product_customers` by the customer.

`order_transactions` is the one worth reading twice: it carries `seller_id` AND `order_id`, and the scope is the seller while the market
comes through the order, because a seller sells in more than one market and the payout of a Kuwaiti order is the Kuwaiti order's.

A guard case was considered and NOT written: every `by` column of a table this repository creates could be checked against the migrations
that create or add it. Measured first, as a script, it reported nine entries and FIVE were false -- `audit_logs`, `notification_channel_profiles`,
`operational_cost_rules`, `provider_fulfillment_items` and `wallet_top_ups` all define the named column inside a private helper method rather
than inside the `Schema::` block, which a static scan of blocks cannot follow. A check that is wrong five times in nine is not a guard, so
the nine were verified by hand instead and the decision is recorded here rather than in a test that would have to be muzzled.

Register after this pass: 180 tables, twelve scopes, **35 undecided (31 `inherited` plus 4 `module_unscoped`)**, down from 74 this morning.
What is left is the harder half, and the card now names it: rows with two plausible parents, the platform's own settings tables, the
framework's own, and the polymorphic SEO and tag tables. Several are genuinely `global`, and saying so needs the code that writes them read,
not the column list glanced at. `tests/Unit/Architecture` 458 tests, 1,879 assertions green.

## Round 19, twenty-third pass — the last eighteen read from the code, and the thirteen that stay say why (2026-12-09)

The families pass took the tables whose parent was obvious from a column name. Eighteen more went by reading the code that writes each one.

- **The five polymorphic tables** take their owner from the row they describe, and the register now names the real parent types rather than
  saying "polymorphic": `translations` from `Product` (`ProductManager` queries it by that type), `FlashDeal`, `DealOfTheDay` and
  `EmailTemplate` (`MarketTemplateWriter` copies a template's translations when it makes a market its own -- so one parent already carries a
  market); `storages` from the fifteen writers that set `data_type` from `get_class($model)`; `seo_meta_info` from `Category`, `Brand`,
  `FlashDeal` and `StockClearanceSetup`; `attachments` from the single `morphOne` in the tree; `review_replies` through
  `reviews.product_id`.
- **Passport's five**: `config/auth.php` has exactly one guard whose driver is `passport` and its provider is `users`, so a token of this
  installation is issued to a CUSTOMER and never to an admin or a seller, who sign in through session guards. Access tokens and auth codes
  are the customer's, refresh tokens derive through the token they refresh, personal-access clients through the client, and `oauth_clients`
  is `global`: a client is the application, and six storefronts are served by one application.
- **Four vocabularies are `global`** with the reason written down -- `jobs` (the framework's queue; what a job is ABOUT may belong to a
  market and the payload carries that), `authors`, `publishing_houses` and `tags`.
- **Two were worth the reading on their own.** `vendor_withdraw_method_infos.user_id` holds a SELLER id -- every read and write in
  `Vendor\VendorPaymentInfoController` filters on `auth('seller')->id()` -- which the column's name says otherwise and a reader who assumed
  the customer table would have scoped a payout row to the wrong person. And `emergency_contacts` belongs to a COURIER, written by
  `Vendor\DeliveryMan\EmergencyContactController`, so it derives through `delivery_men.seller_id`; its `country_code` is the dialling code of
  a telephone number and NOT a market, so filing it `country` by that column would have been DECISIONS guardrail 3's own mistake made inside
  the register meant to prevent it.

**Thirteen stay, and each now says which question is open about it**, which `test_a_table_left_undecided_says_which_question_is_open`
requires of anything in that bucket from now on, at the same length a market scope's reason must reach. The bucket began the day as 71 bare
names, which is a record of nothing: a reader could not tell the hard ones from the ones nobody had looked at, and eight were not undecided
at all. The thirteen are a bonus amount with no currency; two lists whose rows name DESTINATIONS rather than markets; a row with two
plausible parents; two identities that are not identities yet; six settings tables whose per-market answer is an operator's decision; and
one that is a GAP rather than a classification -- `error_logs`, where a 404 on `/offers` became a different fact per storefront the day
`redirects` took a market, and this table cannot say which.

TEETH: putting `jobs` back as a bare name in the bucket reddens the new case, which names it.

`inherited_frozen_at` is **13**, from 70 this morning and 71 when the bucket was made. `tests/Unit/Architecture` and `tests/Unit/Ci`
together: 797 tests, 75,166 assertions, green. Guard now 17 tests, 297 assertions.

## Round 19, twenty-fourth pass — the thirteenth was not a classification, and the feature behind it was dead (2026-12-09)

`error_logs` was the one name in the undecided bucket recorded as a GAP: since `redirects` took a market, a 404 on `/offers` is a different
fact per storefront and the table could not say which. Closing it meant reading the path, and the path turned out not to run at all.

**The market gap, which is real.** `ServeStorefrontPathPrefix` runs before routing and REBUILDS the request at the path behind the market's
segment, so `/kw/offers` reaches the exception handler as `/offers` -- byte for byte what a Saudi visitor's 404 produces. One row therefore
served six markets: the hit count an operator decides by was the sum of six shops, and a redirect written for one market was applied to all
of them, with a 301. That is the harm `2026_12_26_100000` gave the `redirects` table a market to prevent, happening through the platform's
OTHER redirect path. `2027_02_11_100000` gives the column (nullable, ascii_bin, refusing rollback) and three reads learned the market
together: the lookup, the increment -- which was an `increment()` on a WHERE naming only the address, so it moved every market's count -- and
the stamp on a new row. Each was mutated and each turned a case red; the counting case had to ask the DEFAULT market first, because asked the
other way round the Kuwaiti row is the only row there is and an increment by address gives the right answer for the wrong reason.

**The larger finding: the whole feature was dead.** SEO settings / Error Logs has shipped since 2024 -- `ErrorLogsController` lists the rows,
saves a redirect on one and deletes them, `ErrorLogsRepository` reads and writes them, the table has the columns -- and NOTHING EVER WROTE A
ROW. The only writer was `App\Exceptions\Handler::render`, and that class stopped being the application's exception handler the day this
project replaced `app/Http/Kernel.php` with a `bootstrap/app.php`: Laravel builds `Illuminate\Foundation\Exceptions\Handler` and never reads
`app/Exceptions/Handler.php`. The screen is empty on every installation, the redirect field cannot fire, and the file that looked like the
live path was a trap -- one this session walked into, which is how it was found. `bootstrap/app.php` already carried the fact in a comment
beside `dontFlash`.

**What was done with that.** The logic is now `App\Services\Seo\AddressNotFound`, wired in a `render` callback for `NotFoundHttpException` --
after `prepareException`, so an `abort(404)` and a missing model are included -- and the dead class and its trait are deleted, so there is one
place and not two. It is asked of the request rather than a bound storefront, because nothing has resolved one when a 404 is rendered, and
`test_the_market_is_read_on_a_path_that_matches_no_route` is what keeps that from going inert. It checks for the table, so an installation
that turns it on before migrating gets its ordinary 404 page and not a 500.

**And it ships OFF** (`gcc.not_found.recorded`), which is a judgment and is written down as one: turning it on starts one row per address that
is asked for and not found -- a scanner sweeping a site writes many -- and makes the redirect field real. That is an operator's change to a
live shop, with a screen to delete rows from, and not a change a deployment makes for them. Saudi behaviour is byte for byte what it is today
until somebody switches it on.

Eleven cases, over HTTP through the real kernel, including the two that pin the finding itself: the handler in use is Laravel's, and neither
dead file exists. `inherited_frozen_at` is **12**.

## Round 19, twenty-fifth pass -- the same search again, and six more files that look alive

The previous pass found a dead exception handler by walking into it. That is a method, not an accident, so it was run again over the other
kinds of file whose being wired cannot be read off the file itself: observers, listeners, the console kernel, route files. It found six, and
one commented-out line that was worse than any of them. The discovery audit had already seen most of this -- `R-098` in
`docs/gcc/audits/2026-11-12-0115-discovery-01/05-gap-risk-register.md`, with `E01-F13` and `E02-F15` behind it, VERIFIED, mitigation
"document now; clean up later with approval". The standing delegation is that approval. This pass closes it, and leaves a guard behind each
item so the class cannot come back.

**Five observers.** `OrderObserver`, `ProductObserver`, `BusinessSettingsObserver`, `CurrencyObserver`, `TranslationObserver`: not named by
`ObserverServiceProvider`, and all five calling `$model->flushCache()`, a method defined on no model, no trait and no class the framework
puts behind one. So the gap could not even be closed the obvious way: registering any of them would have thrown `BadMethodCallException` on
the first save of a settings row, a currency or a translation. Two had their bodies commented out already, by somebody who met that wall.
Nothing is lost by deleting them, and the reason is measured rather than assumed: `BusinessSetting::boot()` and `Currency::boot()` each
register `saved` and `deleted` hooks that call `cacheRemoveByType()`, and translations are cached under no key at all.

**A currency defect behind them.** Measuring that claim found the real one. `cacheCurrencyTable()` is the `currency_list` both apps are
handed by `ConfigController`, cached for three hours, and its only invalidation was those model hooks -- while every write the admin panel
makes goes through `CurrencyRepository`, which edits and deletes with `where(...)->update(...)` and `where(...)->delete()`. Builder mass
operations raise no model event. So an exchange rate corrected in the panel reached the apps when the three hours ran out and not before,
a currency switched off or deleted the same, and only `add()` -- the one path that uses `create()` -- worked. The two currency cache keys are
now forgotten together in `cacheRemoveByType(type: 'currencies')`, and the repository goes through it. Two of the four new cases in
`TheDefaultCurrencyIsTheOperatorsTest` were confirmed red before the fix, holding the stale rate and the deleted currency.

**The event map that was a loaded gun.** `app/Providers/EventServiceProvider.php` declared 23 event-to-listener mappings and was commented
out of `bootstrap/providers.php`. Nothing was missing: this application relies on Laravel's listener auto-discovery, which registers 24
events from `app/Listeners` -- all 23 the file declared, plus `OrderReceivedNotifySellerEvent`, which somebody added later and never put in
the map. The file was redundant AND a step behind. The harm was the line above it: a reader who noticed a provider missing from the list and
uncommented it would have registered all 23 a second time, and every order e-mail, every refund notice and every push would have gone out
twice. Both are deleted; `AppServiceProvider`'s comment about why the authentication events are subscribed by hand no longer points at a
file that is gone.

**`app/Console/Kernel.php`.** Not bound by anything since the move to `bootstrap/app.php`, so neither its `$commands`, its `schedule()` nor
its `commands()` ran. Harmless -- 308 commands are still discovered and `schedule:list` is unchanged, both measured after deleting it --
but it is the file somebody would add a scheduled task to.

**`routes/test.php` and `routes/shared.php`.** This application does not use `withRouting()`: `RouteServiceProvider` and five feature
providers name each route file they load, one at a time, so a route file is loaded only because somebody wrote its path down. These two were
named nowhere. `shared.php` held a header comment. `test.php` held three live routes -- a `GET aws-data` returning the string `bdsb`, a
`GET order-email` that renders the order-placed e-mail of the hardcoded order 100207 to whoever asks, and a named `POST aws-upload` that
puts an uploaded image in the platform's S3 bucket behind no authentication, no market and no rate limit, because the file was never inside
any middleware group. Not reachable, because nothing loaded it. A file that is one `->group()` away from an open upload endpoint does not
belong in `routes/`.

**The dead branch of `getWebConfig()`.** `E02-F15`'s remaining item. For sixteen named settings it preferred `Cache::get($name)`, and that
branch never fired: nothing in this application has ever written a cache entry under a bare setting name -- `setWebConfigCache()`, despite
its name, only shaped a value and returned it. It cost an `in_array` and a `Cache::has` on every one of the hundred-odd calls a page makes,
and it left `language` and `company_name` as cache keys any other feature could have taken. The branch and `getWebConfigCacheKeys()` are
gone, and the shaper is now `shapeWebConfigValue()`, which is what it does.

**The guards.** `EveryObserverAndListenerIsReallyWiredTest` carries four rules -- every observer file is registered; every public method of
an observer is named for a real Eloquent event; every listener has a `handle` or `__invoke` with a typed first parameter, which is the only
thing discovery can find; and no provider carries a listener map of its own. `EveryRouteCanBeServedTest` gains a fifth: every file under
`routes/` is named by something that loads it. Each was confirmed red with the defect put back.

**What was NOT deleted, and why.** `SendEmailJob` is already declared unreachable and guarded by
`EveryQueuedClassDeclaresItsMarketTest`, which fails if a caller appears. `routes/channels.php` stays: `BroadcastServiceProvider` requires it
by name. **`routes/console.php` was in that sentence too, and the sentence was wrong about it -- the new guard failed on this very head and
caught it.** Nothing names that file: `bootstrap/app.php` never calls `withRouting()`, so the `commands:` argument that would load it is never
given, and the file held `<?php` and nothing else. Measured rather than reasoned: a closure command written into it
(`Artisan::command('r19:probe', ...)`) does NOT appear in `php artisan list --raw`, which prints the same 308 commands with the file empty and
with the command in it. So it is not merely empty, it is the file a Laravel developer reaches for to add a closure command, and the command
would silently never exist. Deleted. A console command in this application is a class under `app/Console/Commands`, which discovery does find. The dead controllers and the two `newcontroller` files of `R-098` went in an earlier round, with
`EveryControllerIsReachableTest` left behind them. `R-098` is now closed in full.

## Round 19, twenty-sixth pass -- the 23 MET rows that cited nothing a reader could follow

Measured on this head, AFTER the citations below were added: of 1,574 MET criteria, 124 name no test path and no `*Test` class, and 102 name none of those and no `test_*` method either. Most of the 124 do carry a proof class -- a CI run, a pull request and SHA, a document -- which is weak but followable. An earlier pass through this set found **23 rows resting on nothing followable at all**: a paragraph describing what was built, with no test, no run, no document and no commit. A reader could not check those and neither could `EveryTestACriterionNamesIsInTheTreeTest`, which verifies every `test_*` method and every `*Test` class a row names and therefore sees nothing in a row that names none. (The earlier pass also reported a figure of 72 for the whole set. It is not reproducible with either definition above and is not repeated here; the 23 were listed individually, which is what this pass worked from.)

21 now name their test, and the tests were read before they were cited rather than guessed at from the subject. The cases named are the ones that bear the claim:

| row | test |
| --- | --- |
| a:599 guest id is a secret | `GuestIdentifierIsASecretTest` (7 cases) |
| b:381 JSON-LD offers | `StorefrontMoneyAndSeoTest`, including the named multi-currency gap, held as a passing case |
| f:250 theme copy to a market | `ThemeCopyToMarketTest` (16 cases) |
| h:235 one carrier, two countries | `TwoCountriesOneCarrierTest` (16 cases) |
| h:312 staff shipping scope | `StaffShippingRoutesTest`, including the per-category cost half |
| h:317 shipping-rule drafts | `ShippingRuleDraftTest` |
| h:405, 545, 548, 550, 574 Odoo books per company | `OdooBooksPerCompanyTest` (26 cases), the reconciliation half of 574 among them |
| h:454, 457 channel account market and company | `ChannelAccountMarketAndCompanyTest` (24 cases) |
| h:460 restricted employee's accounts, listings and orders | `StaffSliceSixScreensTest`, all three halves and the action census |
| i:211 retry budget and the final failure | `NotificationAttemptsAreStoredAndRetriedTest` |
| k:247 push topics per market | `MarketPushTopicCaseMismatchTest` |
| k:250 the market in the payload | `PushMarketTest` |
| k:431 the staged hotfix line | `SellerApiBarcodeSheetTest` for the 403 it pins |
| l:203 sync health per market | `HealthTest`, including the two that keep the answer safe to show |
| m:176 due payments and request identity | `CustomerOrderEditPayDueAmountTest`, `TheGuestAPaymentStartsForIsTheOneTheGateCheckedTest` |
| m:177 seller token, withdraw close, withdraw update | `SellerStatusAccessTest`, `VendorWithdrawOwnershipTest`, `SellerWithdrawConcurrencyTest` |

The two that name no test still, with the reason rather than a citation invented to fill the column:

- **m:80** was a false positive of the measurement, which read the row and not its children. The row is a header; each of the five resolutions under it already names its test.
- **k:502**, switching the seller gate off without a release, is proved by code and not by a test, and the record now cites the code. Reading it also found the record WRONG: it said the status comes from `/api/v3/seller/config`, and there is no such endpoint -- nothing under `routes/rest_api/v3/seller.php` publishes the gate. The seller app reads `GET api/v1/config`, which serves the `seller_app_version_control` row of `business_settings`. The conclusion stands; the endpoint a reader would have gone looking at did not exist.
- **k:431**'s own claim -- that three staged lines are one change -- is a measurement of three pull requests' file lists. It cannot be pinned by a test, and the row now says so instead of leaving a reader to wonder.

## Round 19, twenty-seventh pass -- the same question from the other side: proof in the tree that no record names

The twenty-sixth pass asked which MET rows cite nothing a reader can follow. This one asks the opposite, because the
two are not the same measurement: which TESTS exist in the tree and are named in no document at all. The net is one
line -- for every `*Test.php` under `tests/`, is its class name anywhere under `docs/`? -- and it answers **156 of
them**. Most of that 156 is the platform's own earlier work (`Address`, `OperationalCosts`, `Odoo`, `SalesChannels`
files dated 2026-11-07 to 2026-11-11, written before this programme and bearing on no criterion of it), which is why
the figure alone is not a finding. What is a finding is the ten whose first commit is dated **2026-12-07 or 2026-12-08**:
tests THIS programme wrote, in rounds 18 and 19, whose criteria cite other tests or none.

They are not minor. Between them they are the A2-10 family's last reads, and each was a real defect:

| Test | Cases | Cited in | The defect it holds |
|---|---|---|---|
| `AGuestsCartIsNotTheCustomersTest` | 11 | `axis-a`:625 | The website's cart reads asked by `customer_id` alone, and `generateOrderAgain()` copied the lines of any `order_id` posted to it into the caller's cart |
| `SignedInCustomerTracksOnlyTheirOwnOrderTest` | 8 | `axis-m`:174 | The track-order page matched on `order_details.customer_id`, a column that table has not got, so SQL resolved the name outwards and dropped the `is_guest` half |
| `AGuestsDeliveryIsNotTheCustomersToRateTest` | 12 | `axis-m`:174 | Four courier-review screens let customer N rate guest N's delivery, and a courier's rating is an average over those rows |
| `TheCustomerRelationsAreTheirOwnRowsTest` | 5 | `axis-m`:174 | `User::orders()` and `User::addresses()` were plain `hasMany` on the id, on both user models |
| `AGuestsOrderIsNotThisCustomersOngoingOrderTest` | 7 | `axis-m`:174 | The website refused a customer their own account closure on a stranger's unfinished guest order, while the app let the same person through |
| `ASellersOrderCountIsNotTheInHouseShopsTest` | 4 | `axis-d`:95 | `Seller::orders()` asked by `seller_id` alone, and an in-house order carries `seller_id` 1, which is the ADMIN's id |
| `ThePanelBadgesCountTheirOwnOrdersTest` | 8 | `axis-d`:95 | `getListWhereCount()` applied `customer_id` and dropped every other key, so the vendor badge counted the whole platform's orders |
| `OneCouponUseCountTest` | 3 | `axis-i`:328 | Four copies of "how often has this customer used it", each wrong in the same way and in ways of its own; a fifth counted nothing at all |
| `SellerProductCodeCountryTest` | 7 | `axis-b`:95 | A seller's new code was held against the Saudi catalogue and then written into the market the grant names |
| `EveryRouteThatTakesAGuestIdChecksItTest` | 3 | `axis-d`:354 | The census that every route reading a caller's `guest_id` carries the middleware that asks whether the shop issued it |

Each citation was written from the test, not from the task that produced it, and each went into the row whose own
claim the defect broke rather than into a row that merely mentions the subject. `axis-d`:354 does **not** move: its
remainder is the word KNOWING, and the census proves only that an id the shop never issued is refused -- a LEAKED id
still works, which needs the per-guest secret and both app releases.

**What this pass says about the method.** Two measurements were needed to see this, taken from opposite ends, and
neither finds what the other does: a row citing nothing is invisible to a scan of test files, and a test nobody cites
is invisible to a scan of rows. The programme had been running only the first. Both are cheap -- one grep each -- and
from now on a round that closes defects should take the second before it reports, or its own proof stays unfindable.

## Round 19, twenty-eighth pass -- a flat product tax charged as a percentage, since the first commit

The sweep: for every method under `app/Repositories`, `app/Services` and `app/Utils`, is each declared parameter named
anywhere in its body? A parameter a method accepts and never reads is the shape of the defect round 18 found in
`OrderRepository::getListWhereCount()`, which applied `customer_id` and dropped every other key it was handed. The raw
answer is noisy -- 525 after constructors are excluded, most of them interface signatures and callbacks -- so it is a
list to read, not a figure to report. Four entries were worth opening, and one is money:

**`Helpers::tax_calculation($product, $price, $tax, $tax_type)` ignores both `$product` and `$tax_type`.** Its whole
body, at `34dce658` (the initial commit) and on `main` today, is `return ($price / 100) * $tax;`. `products` carries the
tax the platform shipped with as two columns -- `tax` and `tax_type`, the word `percent` or `flat` -- so a product
carrying `flat` and 15 is charged 15 PER CENT: 30 on a price of 200, 150 on a price of 1,000. All four callers hand it
the literal `'percent'`, so even a function that asked would have been told the wrong thing. Its sibling fifteen lines
below, `Helpers::getProductDiscount()`, asks exactly this question of `discount_type` and answers it.

It is money and it is live: `ProductManager::updateProductPriceInCartList()` refreshes `carts.tax` from the product on
every cart read (`WebController`, `RestAPI/v1/CartController`, `CartManager::cart_list()`), and the order copies the
cart line. And the column is reachable: `ProductService` writes `tax_type` from the admin and vendor forms and converts
a flat tax into the platform's money as it saves, while `RestAPI/v2/seller/ProductController` assigns
`$product->tax_type = $request->tax_type` with no validation at all -- and, unlike the `discount` three lines below it,
without converting the amount either. So the legacy seller app can put `flat` on any product.

**What was done, and what deliberately was not.** The amount reading is behind
`gcc.tax.a_flat_product_tax_is_an_amount` (`GCC_FLAT_PRODUCT_TAX_IS_AN_AMOUNT`), off as it ships, and the four callers
now pass `$product['tax_type']` instead of the literal, which is what makes the switch reach them. Nothing about what
the live Saudi rows hold is knowable from a branch: if they all say `percent`, turning it on changes nothing whatever,
and if one says `flat` it changes what that line is charged -- which is an operator's decision with the numbers in
front of them, not a deployment's. `tests/Feature/Money/AFlatProductTaxIsAnAmountTest.php`, 9 cases, is the
characterisation of today figure by figure and of the corrected reading beside it, including the NULL `tax_type` a
legacy row holds (the column is nullable since `2025_08_23_235027`) and a census that no caller hands the function a
literal type again. Teeth: the old body fails the three switch-on cases; one hard-coded `'percent'` fails the
cart-line case and the census. The new criterion is `axis-d`:174 under D1-07, CODED rather than MET because no CI run
of this head can be cited.

**The other three entries of the sweep, and why they are not changes.** `getCurrencySymbol(string $currencyCode = USD)`
ignores its code and answers the symbol in force; all 121 call sites pass the code in force or nothing, except eight
admin labels that ask for the default currency's symbol and get the right answer today because the storefront-currency
switch is off. `OrderManager::getOrderAddData` ignores a `$totalTax` it is handed, and the order's tax is written from
the cart lines beside it. `CartManager::getCartListTaxAmount` ignores a `$cartGroupId`, and its caller passes the group
whose rows it was already given. Each is a misleading signature rather than a wrong figure, and each is recorded here
instead of being tidied, because touching a money helper to improve a parameter list is how a tidy-up becomes an
incident.

## Round 19, twenty-ninth pass -- one half of a money rule corrected eleven days ago, the other half left quoting the old figure

The sweep that found the flat tax had three more entries, and the one worth opening was `getCurrencySymbol`'s neighbour in
kind: a method whose two readers had drifted apart. Asked the other way round -- not "which parameter is unread" but
"which figure is worked out in two places" -- the referral welcome discount answers.

`CustomerManager::getReferralDiscountAmount()` answers the customer app's cart screen; it has exactly one caller,
`RestAPI/v1/CartController::getReferralDiscountRedeem`, the endpoint `GET api/v1/cart/referral-discount-redeem`.
`OrderManager::redeemReferralDiscount()` answers the order writer, once per cart group. Both held the same validity
rule and the same two branches, copied -- and `dd1ea036`, this programme's own GCC-05 slice 5 on 18 November, corrected
ONE of them. A flat referral discount is a figure typed in the platform's money and applied pro rata to the cart, so
that commit made it zero while a storefront's own currency is in force, and its diff touched `app/Models/ShippingType.php`,
`app/Services/Storefront/StorefrontCurrency.php`, `app/Traits/CacheManagerTrait.php` and `app/Utils/OrderManager.php`.
Not `CustomerManager`. So with `gcc.storefronts.currency.enabled` on, the app quoted a Kuwaiti customer 25 off and the
order took nothing off -- the figure the customer was shown ceasing to be the figure they were charged, which is the
defect `App\Services\Coupon\CouponDiscount`'s own docblock names as the reason it does not round.

**The word the column holds, measured rather than assumed.** `referral_customers.customer_discount_amount_type` is
written in exactly two places: the admin's customer-settings form, whose select offers `percentage` and `flat` and
which `CustomerUpdateSettingsRequest` validates `in:percentage,flat`, and `ReferByEarnCustomerService::addReferralCustomerData()`,
which falls back to `percentage`. `amount` belongs to `coupons.discount_type` and is written here by nothing -- yet the
flat case of `StorefrontShippingTypeTest`, written with that commit, used it, and passed only because the order
writer's half read everything that was not `percentage` as an amount. That case now uses the word the platform writes,
with the vocabulary set out beside it. Three columns, three vocabularies: `products.discount_type` says `percent` and
`flat`, `coupons.discount_type` says `percentage` and `amount`, and this one says `percentage` and `flat`.

**What was built.** `App\Services\Referral\ReferralDiscount::of()` is the one reader, and both names are delegates to
it. The arithmetic of both branches is the arithmetic that was already here, so a cart of one group -- every cart with
one seller in it -- answers the identical figure to the identical input, and a Saudi riyal cart is where it was. Two
smaller corrections came with it rather than being slipped in: the two halves had disagreed about a type that is
neither word, and the app's reading is the one kept, which is also the writer's own fallback, so a row somebody
corrupts is charged what the customer was shown; and a cart whose total is zero -- a cart a coupon has covered in full
-- answers 0 instead of dividing by it, where the copied line had no guard and reached `DivisionByZeroError` inside
`generateOrder`.

`tests/Feature/Referral/OneReferralDiscountReaderTest.php`, 12 cases, is the pin, and the criterion is `axis-d`:122
under D1-05, CODED, financial, wanting review before it merges. Its teeth are worth stating because one of them nearly
was not there: a cart row is visible only to the storefront its PRODUCT belongs to (`StorefrontCartScope`), so the
first version of the Kuwaiti quote case passed with 0 because the cart read empty, not because the guard fired. With
the product given `storefront_country`, removing the guard fails that case with 25 -- and that is the measurement that
makes the case about the defect.

**The sweep's own lesson.** Both of this round's money findings were in the same shape: a rule written in two places,
one of them later corrected. The first net this programme ran asks which criteria have no test; the second asks which
tests no document names; this is a third -- which figures are worked out twice -- and it has now found a defect each
time it has been asked.

## Round 19, thirtieth pass -- a paid-for download delivered to nobody, because the refusal only answered the panel's own JavaScript

A fourth net, and the cheapest of the four: which refusals in this codebase fire only when the caller asks for JSON.
`$request->ajax()` is a question about a header -- `X-Requested-With` -- which a panel's own fetch sends and a plain
form post does not. A refusal that depends on it is a refusal that one kind of authenticated caller can walk past, so
the net is: find a `return response()->json(['status' => 0, ...])` whose only route is through an `ajax()` test, with
no branch for anybody else. Five candidates came back and four were false: each had a `Toastr::error` and a
`return back()` just past the lookahead, which is the same refusal in the other idiom. The fifth was real.

In the vendor panel's `updateStatus`, the gate before a move to `delivered` walks the order's lines and refuses one
whose `product_details` says `digital` and `ready_after_sell` while `order_details.digital_file_after_sell` is still
null -- the customer has paid for a download that has not been uploaded. The refusal sat inside `if ($request->ajax())`,
and the loop had no else: a request without the header found the offending line, built no answer, fell out of the
`foreach` and carried on. The order then went to `delivered` with everything that follows it -- the shelf written down,
the books settled by `DeliverySettlement`, the delivery notification sent -- for a line with nothing to download. The
ADMIN panel's copy of the same gate has always refused whatever the caller asked for, so the two panels disagreed
about a rule neither of them owns. Whether a request carries that header is a presentation detail of one panel's
JavaScript; a vendor is authenticated either way. The fix is the removal of the wrapper.

This is the same shape as A2-07's posted-address bypass of the website's checkout gates: a check that is real on one
path and absent on another. `tests/Feature/Fulfillment/ADigitalLineWithNoFileIsNotDeliveredTest.php` holds five cases
-- the plain POST, the JSON request, the admin panel's answer to the same order, the order going through once the file
is there, and a source census asserting that neither panel's `updateStatus` mentions `ajax()` at all, read with its
comments stripped so that the comment NAMING the bypass can neither satisfy the census nor break it. Teeth: putting
the wrapper back turns 2 of the 5 red -- the plain POST answers `status` 1 and the order reads `delivered` -- while
the JSON case stays green, which is what makes the pair a measurement of the bypass rather than of the gate. The
criterion is `axis-d`:266 under D1-11, CODED, and it is the half that card's own last criterion recorded as not
claimed: "the staff side of a status change through its own route".

## Round 19, thirty-first pass -- three channels book a delivery as paid for money the gateway never took

The pass before this one drove the staff side of a status change for the first time, and the net it came from -- which panel refuses what
its sibling does not -- had four more candidates in the same method. One of them is about money.

Marking an order delivered is not only a status. All five channels that write it also write `orders.payment_status = 'paid'` and the same
on every line, settle the shop and the platform's commission through `DeliverySettlement`, and credit the courier. So a delivery written
against a PREPAID order the gateway never captured books money nobody received -- and removes the only record that it is owed, because
after it nothing says the order is unpaid. Driven against one card-paid order left `unpaid`, the five answer three different ways: the
admin panel, the LIVE seller app (`order_detail_status` of the v3 API) and the courier's app each leave it **delivered and paid**; the
vendor panel refuses it and leaves it confirmed and unpaid; seller API v2 refuses every unpaid order, cash on delivery included, which is
its own "record the cash first" workflow -- its message says so, and the same app has `update-payment-status` to record the cash with.

So the rule exists in this codebase, in two of five places, with two different conditions, and the three that have none are the three an
operator and a courier actually use. The work is the same shape as E-14's and E-13's: the question is now asked ONCE, by all five, through
`App\Services\Payments\WhenADeliveryNeedsItsMoneyFirst`, whose docblock carries the measured table. `one_rule` adds the vendor panel's
condition to each channel's own and is never more permissive than a channel is today; cash on delivery, which is unpaid until it is
delivered, is untouched on every channel, and that is asserted rather than asserted-about -- the COD column is identical under both
readings.

**Why it ships on the old behaviour.** The one rule takes away something an operator can do today: an admin holding the money must record
it first, and a courier cannot record a payment at all, so a prepaid order the office left unpaid would stick in the field until the office
cleared it. That is the same reason E-08's deletion refusal and the market accounts ship off. The third option -- every office channel but
not the courier -- is written up with the other two as section 10 of `OPEN-FINANCIAL-DECISIONS.md`, so the answer is one value of one key.

`tests/Feature/Fulfillment/ADeliveryNeedsItsMoneyFirstTest.php`, 11 cases, drives all five channels under both readings and reads the ORDER
back rather than the rule's arithmetic, and a `git grep` case asserts that exactly five files ask the reader, so a sixth channel cannot be
added without answering the question. Teeth: removing the one rule's clause turns 2 red, removing the admin panel's call turns 2 red. The
1,967 tests of the five channels' own suites stay green, which is the measurement that the default changed nothing. The criterion is
`axis-d`:265 under D1-11, CODED and financial.

**What the net has now returned.** Four nets, four findings: criteria with no test; tests no document names; figures worked out twice; and
refusals one panel makes and its sibling does not. The fourth was run once and found two things -- a gate that only answered the panel's
own JavaScript, and this.

## Round 19, thirty-second pass -- the two nets are in the repository, with a calibration that cannot rot

Four findings of this round came from two instruments that lived in a scratch directory. A net nobody can run again is a net that found
its last defect, so both are now tools beside `which_tests_name.php`:

- `docs/gcc/tools/which_figures_are_worked_out_twice.php` indexes every run of 25 normalised tokens in every method that mentions money
  and lists the pairs sharing most of them. Normalised means comments and whitespace dropped and every variable read as `$`, so renaming
  a copy's variables does not hide it.
- `docs/gcc/tools/which_refusals_one_side_makes_alone.php` reads the `translate()` keys of each method of two sibling controller trees
  and lists the actions where one side can answer something the other cannot.

**The calibration is planted and not live, deliberately.** The obvious guard -- assert the net still finds the pair it found -- cannot
work, because the point of a finding is that it gets fixed: the referral pair is one method now. So
`tests/Unit/Ci/TheDuplicateAndAsymmetryNetsStillAnswerTest` writes a duplicate and an asymmetry into a temporary directory and asserts
each net reports them, asserts the negative case for each (a method that hands the figure to one writer is not reported; two sides that
agree produce "0 actions whose words differ"), and then runs each over the real tree asserting only that it still reads the application
and exits 0. That last one is the hazard `TheLocalTestNetFindsWhatNamesAChangeTest` was written for: a silently broken net answers "there
is nothing here", which is the answer a session acts on. With either tool taken away 3 of the 6 go red.

The criterion is `axis-m`:429 under M1-18, whose subject is exactly this -- extend rather than duplicate -- and which for eighteen rounds
had nothing that measured it. What the nets do NOT do is gate: both exit 0 whatever they find, because a pair can be right to share a
run, and the three wallet writers, the two byte-identical report formatters and the two POS coupon readers that the first run put near
the top were each read by hand and were each clean.

## Round 19, thirty-third pass -- 95 translated sentences shown to Arabic readers as English, because the call asked for one letter in the wrong case

The net from the pass above earned its keep on its second finding. It put `ProductAddRequest::after()` against
`ProductUpdateRequest::after()` at 1,176 shared runs, and diffing the two methods' `translate()` keys showed the whole difference:
the update form asks for `Color_images_is_required`, the add form for `color_images_is_required`. One letter. The update form shows an
Arabic seller the Arabic sentence; the add form shows them the English words. For the same rule, on two screens of the same product.

`translate()` (`app/Utils/language.php`) looks a key up with `array_key_exists`, which is case-SENSITIVE, in only the ACTIVE locale's
`messages.php` and `new-messages.php`. There is no fallback to another locale and no second, case-insensitive look. A key it does not
find it WRITES into that locale's `new-messages.php`, with `ucfirst(str_replace('_', ' ', removeSpecialCharacters($key)))` of the key
itself as the text, and returns that. So the key in the wrong case does not fail loudly: it quietly manufactures English, files it in
the Arabic language file as though a translator had written it, and serves it.

**The sweep, because one instance of this is never one instance.** 13,306 distinct keys asked for in code; 19,233 keys in the language
files; **117 asked for in a case no file holds while another case of the same key is held by one**. For **95 of the 117 the sibling
carries real Arabic** -- a value with Arabic letters -- so those 95 were rendering English to every Arabic reader while the translated
sentence sat in the same file under a different capitalisation. They are not obscure corners: `Hi` and `sir`/`mam`, used by five
e-mail templates; `Congratulations`, used by the three POS controllers; `order_Not_Found`, `otp_sent_successfully`,
`the_OTP_is_incorrect`, `verification_Code`, `Insufficient_Wallet_Balance`, `Contact_Us`, `page_not_found`.

**The fix asks for the spelling that is translated, and adds no wording.** 161 calls in 95 files under `app`, `resources/views` and
`Modules`, plus 5 calls in 3 test files that assert a response message by its key. No new Arabic was invented, for the reason I1-17
already established when the Emirati locale took Saudi's Arabic rather than fresh wording: a sentence no native speaker has read is a
liability, not a translation. The English a reader sees is unchanged for 111 of the 117 and improved for 6, where the curated row has
punctuation that the humanising strips -- `No_zip_to_deliver` rendered "No zip to deliver" and now reads "No postal code to deliver
to"; `vat/tax_calculation.` rendered "Vattax calculation", the slash and stop removed, and now reads "VAT/TAX calculation.".

**The guard is a census, and its first run reported three keys that were not defects.** `tests/Unit/Localization/NoWordIsAskedForInASpellingNoTranslatorWroteTest`
asserts the invariant over `app`, `resources/views`, `Modules` and `tests`, rather than listing 117 keys, which would be a document
that rots. Run as a text search it reported the comment in its own docblock that EXPLAINS the mistake, and the string
`"translate('the_minimum_purchase_amount_must_be_greater_than_discount_amount')"` that `Tests\Feature\Coupon\AdminCouponMinimumMessageTest`
searches a controller for -- a key quoted inside a census of someone else's source. Both are now excluded by construction and not by a
list of exceptions: ordinary PHP is read with the TOKENISER, which sees a call and not the words around it, and only Blade -- whose
`{{ ... }}` the tokeniser hands back as inline HTML -- is read by pattern, with its own `{{-- --}}` comments taken out first. The third
report was real: a test fixture asking for `translate('x')`, now `'X'`.

Two of the four tests are the teeth: they plant a key in the wrong case against the real language files and assert the census names it,
and plant the translated spelling and assert it does not. A third asserts the census still reads more than 10,000 keys, so it cannot
pass by reading nothing -- the same hazard `TheLocalTestNetFindsWhatNamesAChangeTest` exists for. The criterion is `axis-i`:409 under
I1-17, beside the criterion this one completes: that one says every key EXISTS with Arabic text, which the files can satisfy while the
call asks for a case the files do not hold.

## Round 19, thirty-fourth pass -- the same net's third finding: a product form that answers a 500, and a nameless product it let through

The duplicate net put `ProductAddRequest::after()` against `ProductUpdateRequest::after()` at 1,176 shared normalised runs. The
case-mismatched key of the pass above was the first thing that fell out of reading them side by side. Reading the rest of the two methods
as a diff rather than as two files found two more, and neither needed a hypothesis: they are what the two sides do differently.

**A refusal that names a limit the installation does not have.** The add form checked a digital ready file against
`getFileUploadMaxSize(type: 'file')` -- `min(the server's own upload limit, 50)` megabytes, which is 2 MB where this suite runs because
`upload_max_filesize` is `2M` -- and then checked the SAME file against the SAME variable again, with a second sentence that said flatly
"File size exceeds the maximum limit of 10MB". A seller uploading a 3 MB manual was given two refusals naming two different limits in one
response, and the one a reader would believe, because it has a number in it, was the false one. The edit form of the same product had one
check and one sentence. The duplicate was in the add form alone, which is how a net that compares two methods finds it and a reader of
either file does not. The second block is gone, and `tests/Feature/Catalog/AnOversizedReadyFileIsRefusedByOneLimitTest` (4 tests) drives
the real `after()` closures with a real `UploadedFile` one kilobyte over this installation's limit and asserts ONE refusal, naming the
limit `getFileUploadMaxSize()` answers, with no refusal naming a fixed 10 MB; a file within the limit is not refused for its size, and a
`.php` ready file still is.

**A 500 from the check that exists to say the name is missing, and a product with no name at all.** Both forms read the English name as
`is_null($this['name'][array_search('EN', $this['lang'])])`. Nothing in either `rules()` requires `lang`, and `after()` callbacks run
whatever the rules decided, so a post without it handed `array_search()` a null haystack -- a TypeError in PHP 8, which is an HTTP 500 for
the seller rather than the refusal the line is there to give. And `is_null()` accepts a name that was SENT and left blank: `'name' =>
'required'` passes as long as the array is not empty, so `name[0]=''` saved a product with no name, shown as a blank line on every screen
that lists it. The question now lives in one place, `App\Http\Requests\Concerns\ChecksTheEnglishProductName`, beside the brand gate that
already shares a concern between these forms, and both ask it.

**What was deliberately NOT changed, because it is behaviour and not a defect:** `array_search()` returning false where the panel sends no
English column was already read as position 0, since `$array[false]` is `$array[0]`. A form that posts its languages in another order, or
without an English column, is answered exactly as it is today -- `tests/Feature/Catalog/AProductWithNoEnglishNameIsRefusedNotCrashedTest`
has a case for that, and a case asserting the English name is read from its own position and not the first.

7 tests / 11 assertions, and the teeth were measured by restoring the old line: 2 of the 7 ERROR with the TypeError -- the 500 itself, at
the top of the trace -- and 3 more fail. 104 tests of the product-form family (`ProductFormGatesTest`, `SixCountryFormGatesTest`,
`PanelProductFileNamesTest`, `StaffNewProductCountryTest`, `AdminProductCountryTest` and the two new classes) are green on this tree.

Neither of these closes a stated criterion: no card in the tracker says a panel form must answer a malformed post with its own refusal, and
inventing a row to hold a defect fix would be counting work twice. They are recorded here, which is what this document is for.

## Round 19, thirty-fifth pass -- the same mistake in punctuation: 266 more sentences a translator had written and nobody asked for

The case sweep of the pass above answered one question and raised a bigger one. If a key can miss its translation by a capital letter, it
can miss it by a full stop, and `translate()` cannot tell the difference: `array_key_exists` is an EXACT match. So the next measurement was
not "which keys are in the wrong case" but "which keys are in no language file at all", which is the state that manufactures English.

**1,485 of the 13,306 keys asked for in code are in NO language file.** Of those, **266 differ from a key the files DO hold only by
punctuation or spacing, and that key's English says the same words** -- and **205 of the 266 have Arabic**. The pattern is one habit: a
sentence written out with spaces in the code against the same sentence with underscores in the files. `Out of stock` against
`out_of_stock`. `order_is_already_delivered.` against `order_is_already_delivered` -- the admin panel's own key for the same refusal the
vendor panel makes, which is how this one surfaced: the asymmetry net reported it as a check one side never got, and reading it showed the
check was there under a different spelling. `Already_registered ` with a trailing space, used three times in the customer API's order
controller, against `Already_registered`. 409 calls in 175 files now ask for the spelling that is translated.

**A first draft of the rewrite broke two keys, and the diff caught it.** `translate('cost_component_' . $value)` builds its key at runtime
from a prefix; a pattern that rewrote any literal after `translate(` turned the prefix into `cost_component`, which builds
`cost_componentshipping` -- a key nothing holds, so the screen would have shown humanised nonsense instead of a cost's name. The whole
change was reverted, the rule "only a literal that is the WHOLE argument" was written into the instrument, and the second run left all 13
prefixes on this tree alone and named them. The guard now carries that rule too, and a test of its own asserting a prefix is not read as a
key: a census that reports the 13 prefixes forever is a census nobody reads.

**21 keys were read one by one and deliberately not touched**, which is the other half of being honest about a mechanical fix.
`address_not_found!` has a sibling whose English is a DIFFERENT, longer sentence ("The selected address was not found. Choose one of your
saved addresses."), so pointing at it would change what a customer is told, which is a wording decision. `Digital_Product_variations_are_required`
has a sibling that ends in the `!` the code appends itself, which would read "...!!". Those are on the record in the criterion.

**What remains, measured and not fixed: 1,198 keys are in no language file in ANY spelling.** Every request that reaches one is served the
humanised English key AND writes that key into the locale's `new-messages.php`, which is why this suite needs a language-file guard at all.
They cannot be closed by a branch: they need WORDING, and wording no native speaker has read is a liability rather than a translation. That
is the MISSING criterion below I1-17's, the native reader's, and this pass does not touch it. What it does is make sure the reader's work is
not wasted: before this, a key they translated could be sitting in the files while the code asked for it with a full stop.

The criterion is `axis-i`:409, rewritten rather than added to, because it is one sentence -- a key that IS translated is asked for in the
spelling the translators wrote it in -- and it now has both clauses and both measurements behind it.

## Round 19, thirty-sixth pass -- the asymmetry net's own claim was wrong: 15 of 34 differences were a missing check, not a wording

The row that introduced the asymmetry net said, of its first run over `app/Http/Controllers/Admin` against `app/Http/Controllers/Vendor`:
"35 differing actions, of which 2 were the round's findings and the rest are roles or wording". **Nothing had been read when that was
written.** The net's own last line asks the reader to classify each difference, and the row answered the question instead of doing it. All
35 have now been read one by one. 2 were the round's findings; **15 more were a check the admin panel never got**; the remaining 18 are a
role or a wording. The net was right to report them; the row was wrong to dismiss them.

**Why the admin side and not the vendor side.** Every one of these refusals was given to the VENDOR panel by an earlier round of this
programme, as a security fix: a seller who posts another vendor's id must be refused, so each vendor action learned to look the row up and
refuse when it is not theirs. The admin panel needs no ownership check -- an administrator may touch any order and any product -- so the
question was left out of the admin twin **altogether**, including the half that is not about ownership at all: whether the row exists. What
the admin actions did with an id that matches nothing was measured, not reasoned:

- **Three TypeErrors, answered to the operator as HTTP 500.** `ProductService::getUpdateProductData`, `getProcessedUpdateAdditionalImages`
  and `deletePreviewFile` each declare `object $product`; the admin product controller handed all three the `null` its own lookup returned.
  Measured: `TypeError: ...getUpdateProductData(): Argument #2 ($product) must be of type object, null given`.
- **Two views rendered with `null`, which is the same 500 one frame later.** `partials/_update-stock.blade.php` reads `$product['added_by']`
  on its first line; `barcode.blade.php` reads `$product->scan_code` outside the only `isset()` it has. Measured:
  `Illuminate\View\ViewException: Trying to access array offset on null`.
- **Four successes reported for work that did not happen.** `deleteRestock` deleted by id with no lookup and said
  `product_restock_removed_successfully` whatever the id was; `deleteClearanceProduct` said the same; `updateProductStatus` reported a status
  change after updating no row; `addClearanceProduct` added the ids it found and said nothing about the ones it did not. A success for
  nothing is worse than a 500, because nobody goes looking.
- **An order panel that answered a success and a cause that was not the cause.** `updatePaymentStatus` read `null`, fell through both of its
  guards -- in PHP 8 `null == '0'` is false, which is the whole reason the fall-through was invisible -- updated no row and answered
  `status: 1, status_change_successfully`. `updateStatus` answered `account_has_been_deleted_you_can_not_change_the_status`: the account was
  not deleted, the order was never there. `updateDeliverInfo` had no lookup at all and wrote the third-party delivery fields against the
  posted id.
- **A paid file stored against nothing.** `uploadDigitalFileAfterSell` called `DigitalProductFileService::replace(oldName: null, file: ...)`
  BEFORE it knew the line existed, so the upload landed on the disk attached to no row, and the operator was then told the upload failed.
  This is the one with a cost that outlives the request.
- **An operator shown the library's own words.** `getRequestRestockListView` wrapped `Carbon::createFromFormat` in a `try` and passed
  `$exception->getMessage()` to the toast, so a range with no ` - ` in it answered "Undefined array key 1". The vendor twin checks the shape
  of the range and names it; both sides do now, and the catch no longer quotes the library.

All fifteen are closed, each with its refusal taken from the key the vendor panel already uses -- `Order_not_found`, `product_not_found`,
`product_restock_removed_failed`, `Invalid_date_range_format`, all four of which the language files hold -- so this adds no new word to
translate. EVIDENCE: `tests/Feature/Fulfillment/AnAdminOrderActionAnswersAnOrderThatIsNotThereTest.php`, 7 tests / 18 assertions, and
`tests/Feature/Catalog/AnAdminProductActionAnswersAProductThatIsNotThereTest.php`, 13 tests / 26 assertions, both green on SQLite 8.3.
TEETH: with the guards taken out, 2 errors and 2 failures in the first, 8 errors and 3 failures in the second. Each file also drives the row
that IS there, so that none of this is a blanket refusal: a payment status still changes, a delivery info update still writes, a digital
file still stores, a restock row still deletes, a clearance row still deletes.

**The 18 that are not gaps, named so that the next reader does not re-open them.** A ROLE: the vendor's ownership refusals in the shipping
and profile screens (an administrator owns every shipping method), the admin's own `stock_is_set_by_the_warehouse_sync` rule, the vendor's
paid-to-unpaid rule, the two login pages' different sentences, the platform-wide activity feed. A WORDING: `access_Denied` against
`you_can_not_change_others_profile`, `product_not_found` against `invalid_product`, `logged out successfully` against
`logged_out_successfully`, the export's own `guest_customer`/`not_found` name fallbacks, the till that tells the operator the cart was
already empty, and the two order actions -- `orderReturnAmountToCustomer` and `orderDueAmountSwitchToCOD` -- which do refuse a missing
order, through `exists:orders,id`, and so answer with the validator's sentence where the vendor answers `Order_not_found`.

After the fixes the net reports 24 differing actions rather than 35. **No criterion is raised by this pass.** These were defects the net
found, not a stated requirement, and inventing a criterion to hold a defect fix would be counting the same work twice. What IS corrected is
`axis-m`:429's own text, which now carries the measured classification in place of the claim it made before reading anything.

## Round 19, thirty-seventh pass -- 21 tests this branch broke itself, found by running a directory it had not run

`61490dee` removed a branch from `getWebConfig()` that preferred `Cache::get($name)` for sixteen named settings, with this reasoning in
the comment that replaced it: "it never fired: nothing in this application has ever written a cache entry under a bare setting name --
`setWebConfigCache()`, despite its name, only shaped a value and returned it". **The audit of the application was right and the conclusion
was wrong**, because the application is not the only caller: the SUITE writes such entries, and 21 tests in three files were set up through
no other path.

- `tests/Feature/Security/FileManagerUploadTest` and `FileManagerAccessTest` set the shop's storage with
  `Cache::put('storage_connection_type', 's3')`. Without the branch, `galleryDisk()` read the setting from `business_settings`, found
  nothing, and answered `public`; every upload went to the local disk and every assertion about the bucket found it empty. 2 errors and 18
  failures, measured.
- `tests/Feature/Storefront/StorefrontThemeDeliveryCacheTest` offered the site English and Arabic with `Cache::put('language', [...])`.
  Without the branch the Arabic locale was never registered, and the test that asserts a page cached for one language is never served for
  another read `Hello from Riyadh` where it expected `Marhaba from Riyadh`.

**Why no run caught it.** GitHub has been account-suspended for this session, so no CI run has executed since `05e728af`; and the local
chunking that stands in for CI had not reached `tests/Feature/Security` -- the chunk that holds it was the last of four and was still
running when `61490dee` was written. The 20 file-manager reds were first seen at 94% of that chunk, hours after the commit.

**A measurement that nearly sent this the wrong way.** The first check of whether this branch caused them ran the two files in a worktree
checked out at `origin/main`, and reported the same 2 errors and 18 failures -- which reads as "pre-existing on main, not mine". It was an
artefact: the worktree's `vendor` was a symlink to the main checkout's, and Composer's autoloader there maps `App\` to
`/home/user/lavkoo/app`, so the run used MAIN's tests against THIS BRANCH's application code. A worktree that shares a `vendor` symlink
does not isolate the code under test. The hypothesis was then tested the direct way instead -- restoring the branch in place turned all 177
tests green -- which is the measurement that settled it.

**What was changed, and what was not.** The production simplification stands: nothing in the application writes a bare setting name into
the cache, so the branch was dead weight on every one of the hundred-odd `getWebConfig()` calls a page makes, and it left `language` and
`company_name` as cache keys any other feature could have claimed. What changed is the three test files, which now write the setting where
production keeps it -- a `business_settings` row and `Cache::forget(CACHE_BUSINESS_SETTINGS_TABLE)` -- so that they exercise the path a real
installation takes. That is strictly better coverage than they had: for as long as the branch existed, these 20 file-manager tests proved
the bucket behaviour of a code path no installation could reach. EVIDENCE: `FileManagerUploadTest` and `FileManagerAccessTest` 177 tests /
387 assertions green, `StorefrontThemeDeliveryCacheTest` 18 tests / 129 assertions green, on SQLite 8.3.

**A sweep for the rest of the family, because two of three were found by accident.** All sixteen settings the removed list named were
searched for across `tests/` and `Modules/` as `Cache::put('<name>'`. Three files held one; all three are fixed. No other test sets a
setting that way.

**One other red, unrelated and also closed.** `InlineTablesDoNotDivergeFurtherFromProductionTest` reported
`tests/Feature/Fulfillment/ADigitalLineWithNoFileIsNotDeliveredTest` declaring `translations.value` as `text` where
`2025_07_20_162748_modify_value_column_in_translations_table` makes it `longText` -- a fixture narrower than production, which is the
guard's first rule. The column is now `longText`. The file is from the thirty-first pass; the guard was not run when it was written.

**And three failures that were not real.** `RestockThroughTheRealRoutesTest` reported three language-file digests changing. Run alone it is
green: a foreground test run and a chunked background run were both writing `resources/lang`, which is exactly the contention
`Tests\TestCase::refuseToNameAnOffendingTestWhileAnotherRunSharesTheTree()` refuses -- but the refusal is conditional on
`gcc.tests.language_file_writes_are_failures`, and the foreground runs had it switched off to get past the refusal. Switching the guard off
to run two suites at once buys three false failures; the cost is small and the lesson is the guard's own: give each run its own worktree, or
run them one after another.

## Round 19, thirty-eighth pass -- a clearance discount nothing judged, and the negative selling price it gave

`StockClearanceProductService` has the two methods that stand between a posted clearance discount and the price a shopper is charged:
`checkConditions()` for the edit path and `checkAddConditions()` for the add path. Both wrapped **every** rule they have in
`if ($config->discount_type != 'flat')`. With the shop's clearance setup on `flat`, neither judged anything at all.

The price does not care about the setup. `getProductPriceByType(type: 'discounted_unit_price')` is `unit_price - discount_amount`, read from
the per-product `stock_clearance_products` row, and there is no clamp in `app/Utils/currency.php` or in `Helpers::getProductDiscount()`
(`app/Utils/Helpers.php`:389). So under a flat setup a posted amount above the product's price gave the product a **negative selling
price**, a posted percentage above 100 did the same, and an amount above the cheapest variation's price did it to that variation -- with
nothing between the POST and the shelf.

The setup's type says where the discount COMES from: one figure for the whole clearance, or one per product. That is a reason to REQUIRE an
amount per product; it is not a reason to accept any amount that is sent. The gating now says exactly that. The "an amount is required"
rule still belongs to a `product_wise` setup, and every rule about the SIZE of an amount applies whenever an amount was sent. The inner
predicates are the ones that were already written, unchanged. For a `product_wise` setup nothing changes.

One rule did change, on the add path: it read `$request->discount_amount[$product->id] < 0` while its own message said
`Discount_amount_can_not_be_less_than_or_equal_to_zero`. A posted zero passed, and stored a clearance row that discounts nothing. It now
refuses what it always said it refused.

EVIDENCE: `tests/Feature/Catalog/AClearanceDiscountIsJudgedWhateverTheSetupTypeTest.php`, 11 tests / 20 assertions, green on SQLite 8.3.
TEETH: with the gating put back, 5 failures -- the flat setup accepting an amount above the price, a percentage above a hundred and an
amount above the lowest variation price, on both paths, and the add path's zero answering `Discount_amount_can_not_be_empty` where it should
answer that zero is refused. The file also drives a `product_wise` setup throughout, so none of this is a blanket refusal: a legitimate
amount is still accepted on both paths, and the empty-amount refusal a `product_wise` setup owes is still given.

**No criterion is raised by this pass.** This was a defect found by reading the code the duplicate net pointed at, not a stated requirement.

## Round 19, thirty-ninth pass -- the duplicate net's two biggest findings: one catalogue written twice, and three tills that answer a 500 after the money is taken

`docs/gcc/tools/which_figures_are_worked_out_twice.php` reported, over 3184 methods that mention money, two pairs far above the rest. Both
have now been read and both held something.

**The first: 2005 shared runs, and 231 of 240 normalised lines identical.** `RestAPI/v3/seller/ProductController::getVendorAllProducts` and
`::editOrderVendorAllProducts` were two copies of the seller API's list of a shop's own catalogue. The nine lines that differ are the only
thing the order-edit list needs: the quantities already on the order being edited are added back to each product's available stock, because
a seller re-picking an order's lines may pick what that order already holds. Everything else was written twice -- the ownership check that
stops a seller reading a competitor's catalogue, the market narrowing of A1-06 and K-09, the tax and clearance filters, the publisher and
author indexes, the paging, the whole response shape -- and would have had to be corrected twice.

They are now one private method, `theShopsOwnCatalogue(seller_id:, request:, orderBeingEdited:)`, which the two public actions call. The
equivalence is mechanical, not a judgement: the shared body is line-for-line the old `editOrderVendorAllProducts` body with the order lookup
moved to its caller and `$order` renamed, and the add-back stays inside `if ($orderBeingEdited)` so the plain catalogue is untouched.
EVIDENCE: `tests/Feature/Security/SellerMarketRowBoundTest.php`, whose provider drives both routes by name
(`'the whole catalogue' => ['all-products']`, `'the catalogue an order edit picks from' => ['edit-order-all-products']`), with
`SellerApiOrderEditProductsTest` and `SellerApiOrderOwnershipTest`: 135 tests / 561 assertions, green on SQLite 8.3. The net no longer lists
the pair.

**The second: 1434 shared runs between the two panels' `POS/POSOrderController::placeOrder`, 332 lines each, six differing hunks.** Five are
a role or a position: `LedgerActor::Admin` against `::Seller`, the vendor's `getListWithScope(filters: ['added_by' => 'seller', 'seller_id'
=> auth('seller')->id()], ...)`, `addedBy: 'admin'` against `'seller'`, a blank line, and the digital-walking-customer refusal sitting at a
different point in the method (before the sale total in the admin panel, after it in the vendor's -- both before anything is written). The
sixth was a defect, and reading it found the same defect in a third till:

> The download e-mail is sent past the commit, where the source's own comment reads "everything from here has a side effect the database
> cannot undo". All three tills reached for the customer's address through the order's relation and never asked whether there was one. The
> two panels read `$order->customer['email']`, an ErrorException on null. The seller app's till (`RestAPI/v3/seller/POSController`) read
> `$order->customer->f_name` a line earlier, the same exception. And `DigitalProductDownloadEvent::__construct()` types its `$email`
> `string`, so an address of null is a TypeError even when the relation IS there.

Either way the cashier was answered **HTTP 500 for a sale that went through**: the order written, the stock taken, the wallet debited, and
neither panel's place-order `$.post` defines an `error:` callback, so the till showed a stopped spinner over a receipt the books already
hold -- and the sale would be rung up again. The admin panel's `$order?->customer?->f_name ?? ""` was cosmetic: it deferred the crash by one
line.

A customer with no e-mail address is not an edge case anyone has to arrange. `users.email` is nullable in production --
`2024_08_25_130313_modify_email_column_as_nullable_in_users_table` made it so -- which is what a customer registered by telephone has. The
row can also be gone by the time the line runs, the account having been closed between the ring-up and the commit.

All three tills now read the address once and send the download e-mail when there is somewhere to send it; the sale is reported either way.
EVIDENCE: `tests/Feature/Pos/ADigitalTillSaleIsReportedWithoutAnAddressTest.php`, 15 tests / 21 assertions, green on SQLite 8.3, driving all
three tills through their own routes -- the two panels' `pos/order-place` and the seller app's `api/v3/seller/pos/place-order` with a real
token. TEETH: with the three guards taken out, 6 failures, each one `Failed asserting that 500 is identical to 200` for a sale the same test
then finds written. The last case of each pair is what stops this from being a blanket silence: a customer who DOES have an address still
gets the download e-mail, at that address. `tests/Feature/Pos` is green entire, 174 tests / 631 assertions.

The two panel `placeOrder` methods now differ in four role values, a position and a blank line. **No criterion is raised by either half of
this pass.**

## Round 19, fortieth pass -- the app saved a payout method the shop could not be paid into

The asymmetry net was run over a pairing it had not been run over: `app/Http/Controllers/Vendor` against
`app/Http/Controllers/RestAPI/v3/seller` -- the vendor PANEL against the seller APP, the same role on two surfaces. Only three files share
a path between those trees, so the run is small, and the two actions it named were `VendorPaymentInfoController::add` and `::update`.

**The net's own report was a false positive, and it is worth recording why.** It reported `payment_method_not_found` as a refusal the panel
makes alone. The seller API makes it too -- through `$this->recordNotFound(code: ..., message: 'payment_method_not_found')`, which the net
cannot see, because it reads `translate()` keys and that helper translates inside itself. The net reads refusals the way this codebase
usually writes them; a surface with its own response helper is invisible to it. Reading the pair is what the net is for.

Reading both files found two differences the net did not report:

**1. A first payout method the app saved could not be paid into.** Both surfaces store `is_active` as the request sends it, and the panel
THEN marked the row default and active when it was the shop's only one. The app's form sends no `is_active` at all, so a shop that saved
its first payout details in the app ended with one method that was neither default nor active -- and the vendor withdraw screen lists only
`is_active = 1`, so that shop was shown no way to be paid and nothing said why. The rule is now
`VendorPaymentInformationService::markTheOnlyMethodAsTheDefault()`, asked by both surfaces, in one place instead of one place and nowhere.

**2. A shop was refused a label another vendor had used.** `PaymentInfoApiRequest` asked `Rule::unique('vendor_withdraw_method_infos',
'method_name')` of the WHOLE table, where the panel's `PaymentInfoRequest::after()` asks it of `user_id`. So a shop could not call its
method "Bank" if any other vendor had, and the answer -- "The method name has already been taken" -- is a fact about somebody else's
account told to a stranger. Now asked of the shop's own rows. One shop still cannot use one label twice.

**A third difference was read and deliberately left alone, with the reason in the code.** The same request asks
`exists:vendor_withdraw_method_infos,id` of the whole table, so another shop's id passes validation and is refused one step later by the
controller's ownership check, while an id belonging to nobody is refused in the request: two answers, which tells a caller whether an id
exists. Scoping the rule was WRITTEN AND REVERTED, because it moved the refusal for another shop's id out of the controller's
`payment_method_not_found` (404) into the request class, which answers 200 with an `errors` body -- and the seller app is built against
that 404. `SellerApiPayoutOwnershipTest::test_a_payout_method_of_another_seller_cannot_be_overwritten` went red on exactly that, which is
the guard working: an answer an app reads is not changed to narrow a rule that refuses nothing extra. No write was ever possible either way.

**A fourth is named and not claimed closed.** The panel's add also ticks the vendor setup guide; the app's does not, so a shop that
completes its payment information in the app is still shown that step as outstanding. `updateSetupGuideCacheKey(panel: 'vendor')` reads
`auth('seller')` and the panel's session, and the seller API carries a token and no seller session, so calling the same helper from the app
does nothing at all. Giving it a seller to work from is a change to the session-based setup guide, not to this pair.

EVIDENCE: `tests/Feature/Wallet/ASellersFirstPayoutMethodIsUsableOnEitherSurfaceTest.php`, 9 tests / 20 assertions, green on SQLite 8.3,
driving BOTH surfaces by data provider -- the app's `payment-information/add` with its token and the panel's
`/vendor/shop/payment-information/add` signed in as the shop. TEETH: without the service call on the app's side, the three data sets of the
seller app go red and the panel's stay green; with the label asked of the whole table again, the cross-shop label case goes red. Green
beside it: `tests/Feature/Wallet` entire (734 with the two payout files, 2,689 assertions),
`tests/Feature/Security/PayoutDetailsNameAMethodVendorsAreOfferedTest` and `SellerApiPayoutOwnershipTest`.

**No criterion is raised by this pass.** Both halves are defects a net pointed at, not a stated requirement.

## Round 19, forty-first pass -- 62 refusals written in English, and the two the instrument beside it had to correct

A census over the message arrays of every `Validator::make()`, `validate()` and FormRequest `messages()` in `app` and `Modules` found 72
refusals written as plain English literals. A literal is not a key: it never reaches `translate()`, no language file is consulted, and the
sentence is handed to every reader exactly as typed. The instrument already in the tree beside this one,
`NoWordIsAskedForInASpellingNoTranslatorWroteTest`, asks whether a key GIVEN to `translate()` is spelled the way the translators wrote it;
it cannot see a sentence that is never given to `translate()` at all. That is the gap this pass closes.

**The worst of it was on the two screens a seller earns from.** The seller app's product EDIT path answered eight refusals in English while
its product ADD path answered the same eight through `translate()` -- so an Arabic seller met one screen in their language and the next, for
the same rule, in English. The seller app's coupon screens answered twelve, its till and courier screens two each, the customer app's
contact form five and its registration two, the website's two product searches one each, and the admin payment-options screen three.

**62 are now asked for in the reader's language.** Three spellings were corrected by hand while doing it, because a mechanical wrap would
have asked for a key nobody wrote: `'category  is required!'` on two surfaces carried a DOUBLE space, which is a key of its own and not the
`category_is_required` that `add_new` and `ProductUpdateRequest` already ask for; `' Subject is Empty!'` carried a leading space; and the
neighbour of one of them was `trans('The digital file is required')`, which returns its argument unchanged when it holds no dot, so it was
English too.

**Then the instrument beside this one corrected 14 of the 62, which is the whole point of having it.** Wrapping the sentence was not enough:
`translate('Coupon bearer is required')` asks for `Coupon_bearer_is_required`, and what the language files HOLD -- with real Arabic -- is
`coupon_bearer_is_required`. Asking for the sentence would have returned the humanised English to every reader and filed it in the Arabic
locale as though a translator had written it. All 14 now ask for the held spelling: `customer_is_required`, `discount_type_is_required`,
`first_name_is_required`, `Product_ID_is_required!`, `Subject_is_Empty` and nine more. This was found by RUNNING the sibling guard, not by
reading the diff.

**10 are deliberately left in English, with the reason measured rather than assumed.** `UpdatePurchaseCodeRequest` serves
`InstallController::updatePurchaseCode`, which runs BEFORE the database is populated. `translate()` resolves the locale through
`getDefaultLanguage()` -> `getWebConfig()` -> `BusinessSetting::all()`, and `translate()`'s own try/catch wraps the language-FILE read, not
the locale read -- so the refusal would fatal the installer instead of printing it. The screen also has no reader language to print in: the
locale is chosen after installation. Its second caller, `UpdateController::updateSoftware`, runs in a booted application and would be fine;
the class is shared, so both stay English. The guard names this file with that reason and FAILS if the file ever stops holding an English
refusal, so the exemption cannot outlive its need.

**A larger gap is measured here and deliberately not closed, because it needs wording and not code.** 1,355 `required` rules across 321
files carry no custom message at all, so they are answered from `resources/lang/<locale>/validation.php`. Only `en` has that file, and
`fallback_locale` is `en`, so every one of those refusals is English in `sa`, `ae`, `bd`, `es`, `in` and `ks` -- 66 top-level Laravel strings
in six locales. Inventing that Arabic is the native reader's MISSING criterion and not a branch's to write, which is the same line this
programme has held since the thirty-first pass.

EVIDENCE: `tests/Unit/Localization/NoRefusalIsWrittenInEnglishForEveryReaderTest.php`, 4 tests / 9 assertions, green on SQLite 8.3. TEETH,
all three measured: un-wrapping one of the three admin payment-option messages reports it by file and line; wrapping the installer's ten
fails the exemption's own case with the reason printed; and making the scan read whole files instead of message regions fails both the
census and the region case, reporting the 12 health-figure descriptions it exists to exclude. Green beside it: the sibling
`NoWordIsAskedForInASpellingNoTranslatorWroteTest` (16 tests, 41 assertions, red until the 14 spellings were corrected), and
`tests/Unit/Ci` with `tests/Unit/Architecture` entire (811 tests, 75,233 assertions). No language file was written during any run.

**No criterion is raised by this pass.** It is a defect a census pointed at, not a stated requirement; the six-locale `validation.php` gap
above belongs to the native reader's wording list.

**A guard was already red before this pass began, and the whole-suite run is what found it.**
`TranslateDoesNotRewriteALanguageFileTest::test_the_number_of_keys_an_arabic_locale_answers_in_latin_script_has_not_grown` failed at 2,079
against a baseline of 2,039 -- and failed identically with this pass's changes stashed, so it is not this pass's doing. Its cause is
commit 58d16830, seven commits back: that pass rewrote 266 `translate('A sentence with spaces')` calls into the key spelling the language
files hold, and this guard's scan matches only `translate('key_shaped_literal')`. 40 of the keys it made VISIBLE are answered in English by
`ae`. Nothing a reader sees changed -- `translate('Add Vendor')` always rendered `ae/new-messages.php['Add_Vendor'] = 'Add Vendor'`, because
`translate()` turns the sentence into that key itself -- so the rise is entirely in what the instrument can count.

22 of the 40 were given the Arabic `sa` already held for the same key, which is the identical move the baseline's own docblock records for
the 6,085 it corrected in November: 2,079 -> 2,057, with the file's key count unchanged at 18,627 (22 values replaced, none added, none
removed). The remaining 18 -- `Add_Vendor`, `Top_Featured_Deals`, `Please_upload_the_xlsx_or_excel_file`, `Max_50_characters` and fourteen
more, every one an admin or vendor screen -- have Arabic in NO locale of this repository, so they are the native reader's wording. The
baseline is raised to 2,057 with that whole mechanism in its docblock, naming the commit, so the next reader is not left to work out why a
number moved. Nothing was machine-translated and nothing was copied from `en`.

This is why the whole-suite run matters and why it is run on the tree rather than on a directory: 58d16830 is among the commits GitHub's
suspension has kept out of CI, so no run has ever executed this test on it.

## Round 19, forty-second pass -- the seller app's VAT report answered every market's tax to a token granted one market

Fourteen seller surfaces refuse a market the token was not granted, with a `market_scope` refusal and nothing but `errors` in the body. The
fifteenth was a money report, and it answered. `GET api/v3/seller/get-vat-tax-report-list` lives in `Modules/TaxModule`, which has its own
route file, and that file's one group carried `seller_api_auth` and `api_lang` and not `seller_market`; its handler, `vendorWiseTaxes`,
narrowed its `OrderTransaction` builder by `shop_id` and by nothing else. `shop_id` says WHOSE orders these are and says nothing about WHERE
they were sold, so a token granted Saudi Arabia alone was answered the tax of the shop's Emirati delivered orders too -- the same orders the
seller's own order list refuses with 404 and the refund family refuses with 404, reported here as the shop's own figures, with
`X-Storefront: QA` answered 200 where all fourteen other surfaces refuse it 403.

This was found on 2026-11-30 by the census `tests/Feature/Security/SellerMarketGateCoversTheWholeSellerApiTest`, written up in
[`docs/gcc/ATTENTION-SELLER-VAT-REPORT-IS-NOT-MARKET-SCOPED.md`](ATTENTION-SELLER-VAT-REPORT-IS-NOT-MARKET-SCOPED.md), and deliberately left
unfixed then, because narrowing a figure a seller is shown today reads as the owner's decision. The standing development delegation of
2026-11-12 settles that: a reversible branch fix, with the merge still a reviewed step. It is fixed here.

**It needed two parts and they only work together.** `seller_market` on the module's route group makes the request REFUSE a market outside
the grant -- 403, `errors.0.code === 'market_scope'`, in both directions, the header and the `storefront` request field. That alone changes
no figure: a token granted Saudi Arabia asking for Saudi Arabia still got every market's tax, because the gate decides WHETHER to answer and
the query decides WHAT. So the builder is bounded by the ORDER's market through `SellerMarketScope::narrowByOrder()` -- the helper the seller
order list already uses -- because an `order_transactions` row carries no market column of its own.

**It is dormant, and that is asserted by a figure rather than claimed.** `narrowByOrder()` returns the builder untouched when there is no
grant, and there is no grant while the market switch is off, so a platform that has not turned markets on gets the query it always got. The
new case `test_with_the_market_switch_off_the_report_answers_what_it_always_answered` drives the shop's two markets with the switch off and
asserts BOTH tax figures are present and that `total_tax` is their sum -- the pre-fix behaviour, pinned, so a later pass cannot tighten this
report for every platform by accident.

EVIDENCE: `tests/Feature/Security/SellerMarketGateCoversTheWholeSellerApiTest`, 9 tests / 19 assertions, green on MariaDB 10.11.14 with
nothing skipped; 8 of 9 green on SQLite with 2 skips, down from 4, because a middleware refusal never reaches the `SET sql_mode` statement
this report's constructor issues. TEETH measured in both directions, separately, which is the only way to show both parts are load-bearing:
with the gate taken off the route, 5 cases fail and the census prints the route it exists to catch, `+ 1 => 'GET|HEAD
api/v3/seller/get-vat-tax-report-list'`; with the gate on but `narrowByOrder()` removed, exactly 1 fails -- the figure case -- with the
Emirati tax it should not have been shown printed in the reason. The route is now out of the census's `OUTSIDE_THE_GATE` list, which stands
at 20: one deliberate (signing out, and the route file says so) and nineteen `Modules/AI` writing helpers that take text and images from the
request and read no market's rows.

**No criterion is raised by this pass.** `grep -rn "K-09.2" docs/gcc/` returns the ATTENTION note and one handoff and no tracker criterion,
so there is no row to flip. Axis-k's `[CODED]` market card keeps its rating: its own words are that it stays CODED "until the unguarded
money read is decided", and a branch fix is not the merge that decides it. The card's text is updated to say the read is now guarded on this
branch, with the two parts and where the evidence is.

**The merge stays a reviewed step** and is not taken under the standing delegation, because this narrows a reported tax figure: a seller who
sells in two markets and holds a grant for one will, after merge, see a smaller number than they saw the day before. That is correct, it is
the number the rest of the seller API already answers, and it is still a change to money a person is shown.

## Round 19, forty-third pass -- a verdict of "not a gap" that rested on an invariant nothing tested

The asymmetry net reports, every time it is run, that `Admin/Product/ProductController::update` and `::updateQuantity` refuse a typed stock
figure with `stock_is_set_by_the_warehouse_sync` and that the vendor twins do not. The thirty-sixth pass filed it among the 18 differences
that are "a ROLE" and not a gap. **That verdict was right and it was resting on nothing a test could see**, which this pass found by
re-deriving it from the source rather than taking the classification on trust.

The chain, as measured: `ProviderStockOwnership::controllingProvider()` answers a provider only while an APPROVED
`provider_product_mappings` row exists with `stock_source = provider_sync` and a fresh `provider_stock_synced_at`. The only writer of an
approved TorodPoint mapping is `ProviderMappingService::approve()`, reached from one screen,
`Admin/Fulfillment/TorodMatchingController`. And `approve()` refuses, inside its own transaction and under the product's
`lockForUpdate()`, any product that is not admin-owned and physical. So a seller's product can never be warehouse-controlled, and the FIVE
seller-side writers of `current_stock` -- the vendor panel's `update` and `updateQuantity`, the seller API v3's `updateProduct` and its
quantity update, and the seller API v2's `update` -- have nothing to protect. The asymmetry is a role.

**The finding is that the invariant holding all five of them safe was enforced in exactly one line and tested nowhere.**
`grep -rn "Only an admin-owned physical product" tests/` answered nothing. Relax that clause -- which reads like a tidiness check, not
like a safety one -- and the five unguarded writers become an oversell: a seller types a figure over the warehouse's, the storefront sells
what the warehouse does not hold, and nothing in the suite says a word.

Three cases now hold it, in the file that owns the subject rather than a new one: a seller-owned product is refused by `approve()` with its
exact message, nothing is written before the refusal, `controllingProvider()` answers null for it and a typed figure is kept -- which is
precisely what the five writers do; a DIGITAL product is refused whoever owns it, because the clause has two halves and one test would have
left the other free; and the matching screen does not even OFFER a seller's twin of an admin product with the same SKU and barcode, so
nobody can approve it by mistake.

EVIDENCE: `tests/Feature/Fulfillment/TorodStockOwnershipTest`, 89 tests / 355 assertions green on SQLite 8.3 (86 before this pass). TEETH
measured in both places the clause appears, separately: drop `added_by` from `approve()`'s guard and 2 of the 3 fail, one reporting that a
seller-owned product was mapped to the warehouse; drop it from `suggestionsFor()`'s candidate query and the seller twin is offered as a
candidate, printed as `+ 1 => 2`.

**No runtime line changed and no criterion is raised.** `axis-m`:429's own text is corrected to say that one of its 18 "not a gap" verdicts
has been re-derived and pinned, and -- the part worth carrying forward -- that **the other 17 were written the same way**: a reading, not a
measurement. That is where the next reader of that net should start.

## Round 19, forty-fourth pass -- both order panels wrote any string a POST carried into `payment_status`

`orders.payment_status` holds one of two words. The two screens that let a person change it checked neither, and they are the same five
lines on both sides: `update(data: ['payment_status' => $request['payment_status']])`, after the lookup, with no validation anywhere.
Driven on this tree before the fix, through the real handler:

- `payment_status=banana` was **stored as `banana`** and answered `status: 1, status_change_successfully`;
- a request carrying **no `payment_status` at all** reached the UPDATE with `null` and was a **500** -- `NOT NULL constraint failed:
  orders.payment_status` -- after the order had already been found, so the operator saw a crash and not a refusal.

**The three API routes that change this status have validated it all along**: seller v2 and seller v3 ask `in:paid,unpaid`, and the
courier's asks for `paid` alone. The panels were the only writers of the column that asked nothing. This is also why the asymmetry net
never reported it: that instrument compares an admin screen with its vendor twin, and here the two are **equally** unchecked -- a whole
class of defect it is blind to by construction, which is worth knowing about the net itself.

**What it costs is not an odd word in a column.** The platform reads this column by `== 'paid'`: vendor earnings, the due-payment flows,
refund eligibility, every transaction report. An order whose status is neither word is permanently un-payable, un-earnable and invisible to
all of them, and nothing anywhere says so. It fails silently, which is the worse of the two directions.

**The list now lives once, on the model that owns the column.** `Order::PAYMENT_STATUSES` beside `Order::ON_ITS_WAY`, which is the
convention this model already set, and the three API rule strings read it through `Rule::in()` instead of spelling `in:paid,unpaid` a
third, fourth and fifth time. Five call sites, one definition. The two `PAYMENT_STATUSES` constants in
`Fulfillment/Readiness/Compatibility/CompatibilitySpec` and `Monitoring/Panels/OrderIntegrityPanel` are deliberately left alone: those
declare what production DATA is expected to hold, and a probe that reads its expectation from the code it is checking cannot report a
drift between them.

**The admin's right to put a paid order back to unpaid is untouched**, and that is asserted rather than assumed: the vendor panel still
refuses it with its own sentence while the admin still writes both words. That refusal is the one real role difference between these two
screens, and a change that tightened them both could easily have taken it away by accident.

EVIDENCE: `tests/Feature/Fulfillment/AnOrderPaymentStatusIsOneOfTheTwoTest`, 13 tests / 43 assertions green on SQLite 8.3. Five posted
values are driven against each panel -- a word of its own, the right word mis-cased, an empty string, no field at all, and an array -- and
each asserts the 422, the `status: 0` body and that the stored status did not move. TEETH measured in all three places: with the admin's
guard removed, 4 failures and 1 error; with the vendor's removed, 4 and 1; and with one API rule string put back as its own copy of the
list, the single-definition case fails and names the file.

**No criterion is raised.** This is a defect found by reading a net's output rather than a stated requirement, and the word
`payment_status_must_be_paid_or_unpaid` is added in `en`, `ae` and `sa`, which is the live-locale convention this programme has followed
since round 16.

**A note on method, because it cost a measurement.** The language-file keys were added once while a 5,765-test run was still live in this
working tree, and they were silently wiped: `tests/Support/LanguageFiles` copies the files ONCE PER PROCESS and restores them after every
test, so a long run restores the tree to how it looked when that run began. That is the same mechanism recorded in
`docs/gcc/OPEN-A-TEST-SOMEWHERE-WRITES-A-LANGUAGE-KEY.md` seen from the other side, and the rule it implies is simple: **no language file
is edited while any run is live in the tree.** The run was also voided for a second reason -- this pass edited `app/` while it was
reading it -- so it was stopped rather than finished, and the authoritative verification is the two complementary shards described in the
next pass.

## Round 19, forty-fifth pass -- five of the seven surfaces that write an order's status never asked what the word was

`payment_status` in the pass above had two words and five writers, three of which checked. `order_status` has eight words and seven
writers, and **five of them checked nothing at all**:

| surface | what it asked about `order_status` |
|---|---|
| `Admin\Order\OrderController::updateStatus` | nothing |
| `Vendor\Order\OrderController::updateStatus` | nothing |
| `RestAPI\v3\seller\OrderController::order_detail_status` | nothing -- no validator in the method |
| `RestAPI\v2\seller\OrderController::order_detail_status` | nothing -- no validator in the method |
| `RestAPI\v3\seller\OrderController::updateOrderDetails` | `order_id` and `payment_status`, then wrote the status unchecked |
| `Admin\Order\OrderController::bulkUpdateStatus` | `BULK_STATUSES`, five words (added in round 16) |
| `RestAPI\v2\delivery_man\DeliveryManController::update_order_status` | `in:delivered,canceled,returned,out_for_delivery` |

The two that asked are the two whose lists are **narrower by role**, not by vocabulary: a batch may not set the statuses that need
per-order input, and a delivery person may not put a parcel back into the shop. Both are left exactly as they are, and both are now
asserted, so this change cannot be read as having widened either.

**What the unchecked word costs.** Not a bad string in a column:

* `getStockUpdateOnOrderStatusChange()` and the repository's copy of it both decide by `in_array($status, ['returned','failed','canceled'])`
  and nothing else, so an unknown word is "not a restore" and the line's units are **deducted a second time**, as though the parcel had
  gone back out to a customer;
* the same word is written into `order_details.delivery_status` for every line of the order;
* `OrderStatusEvent` fires with it as its key, *before* the write, so the buyer is sent a message in a word nobody translated;
* the order then leaves every list the two panels and both apps build, because all of them are built out of the same eight; and
* the person who typed it is answered `status_change_successfully`.

**The vocabulary was not invented here.** Four independent places already agreed on the same eight, and were read rather than assumed:
both panels' own dropdowns in `order-details.blade.php` (admin and vendor, identical eight), the seller app's own
`lib/features/order_details/domain/repositories/order_details_repository.dart` (the same eight), and
`OrderIntegrityPanel::ORDER_STATUSES`, whose comment already called them "the order status vocabulary the shop writes". The list now lives
once, on the model that owns the column, as `Order::ORDER_STATUSES`.

`CompatibilitySpec::ORDER_STATUSES` holds a ninth, `refunded`, and is deliberately **not** touched: that constant declares what
production DATA may be found holding, which is a different question from what a request may write, and `refunded` is a refund-request
status -- the only place it appears as a value is `<input name="refund_status" value="refunded">`. Same reasoning as the pass above left
the two monitoring constants alone.

**Where each refusal sits.** Four surfaces require a status, so they refuse before they look anything up. `updateOrderDetails` is the
exception and needed thought: it is the seller app's *combined* edit, which also changes the delivery man, the charge and the expected
date, and an absent or empty `order_status` there means "leave the status alone". A `required` rule would have started refusing the empty
field every client sends. The rule is therefore added to the validator **conditionally**, on the method's own
`has('order_status') && !empty(...)`, which keeps that behaviour and still refuses before the first write -- a first attempt put the check
further down, where the method decides to write the status, and that would have left the delivery details already changed behind a 403.

**Teeth, measured one guard at a time** on `tests/Feature/Fulfillment/AnOrdersStatusIsOneOfTheEightTest.php` (33 tests, 131 assertions):

| guard removed | result |
|---|---|
| the admin panel's | 7 failures |
| the vendor panel's | 7 failures |
| v3 `order_detail_status`'s validator | 6 failures |
| `updateOrderDetails`'s conditional rule | 5 failures |
| v2 `order_detail_status`'s validator | 7 failures |

The test also drives all eight words through the admin panel and a real word through each of the four other surfaces, so the guards cannot
be satisfied by refusing everything; asserts that `BULK_STATUSES` is a strict subset of the eight and that a batch still refuses `pending`;
asserts the courier still refuses `processing`; and asserts in source that none of the four controllers holds a second copy of the list.

`tests/Support/BuildsReferralRewardWorld` already drove all six channels, each hard-coded to `delivered`. Its six helpers now take a
`string $status = 'delivered'`, which every existing caller keeps unchanged -- extended rather than duplicated.

**No criterion is raised.** This is a defect found by reading, not a stated requirement. The word `unsupported_order_status` reached
`translate()` in round 16 with no text in any language file, which this pass also fixes: it is added in `en`, `ae` and `sa`, the
live-locale convention, and the language files were edited on a quiet tree, per the rule the pass above had to learn.

## Round 19, forty-sixth pass -- the Arabic gate was red, and the instrument that fills it cannot see unpushed work

`php scripts/ci/arabic-review-guard.php --base=origin/main` **exits 1 on this branch**, and has since the forty-first pass: 26 Arabic
lines are added to `resources/lang` that `docs/gcc/ARABIC_TEXT_FOR_REVIEW.md` does not hold -- 22 of them the Arabic half of the 62
refusals of pass 41, 2 from pass 44 and 2 from pass 45. The job `Every Arabic line added is on the reader's list` runs this exact command
in CI, so the next run of this branch would have been red on it.

It had not shown up yet for a plain reason: the newest head CI has ever seen is `05e728af`, which is four commits back and predates every
one of the 26 lines. The gate was added on 2026-12-08 and has not yet run against work that fails it.

**Why the generator could not close it.** `docs/gcc/tools/list_arabic_strings.py` builds part 2 of the list from the remote's **pull
request refs** -- which is right, and is what makes the list complete without a survey done by hand -- but it means a line is on the list
only once its head is pushed. GitHub has refused this account since this branch's 61st commit, so these 26 lines are in no pull request
ref anywhere, and regenerating part 2 produces a list without them however many times it is run. The guard reads the local diff instead,
which is why it is the only instrument that can see them, and why it was the one that went red.

Three things could have been done with that: loosen the gate, call the red an instrument fault, or list the lines. The owner's standing
instruction forbids the first two in as many words (`لا تُضعف الحارس`), and the red is not a false positive -- the text really has been
read by nobody. So the 26 lines are listed, from the guard's own output, under a section that states exactly what it is: this branch's
unpushed work, read from the working tree at `d632fa31`, with the reason part 2 cannot carry it and the note that part 2 will carry it
under its pull request number once the branch pushes, at which point the section can go.

The guard now answers `every Arabic line this change adds is on the reader's list`, and the two tests that hold the list to its own
instruments (`EveryArabicLineAddedIsOnTheReadersListTest`, `AppArabicStringsAreOnTheReaderListTest`) are green: 18 tests, 132 assertions.

**No criterion is raised.** M1-13 asks for a native reader's review, which is a person's act and not a file's; this pass only ensures the
list a reader would be handed holds every line this branch adds, which is what the gate checks.

## Round 19, forty-seventh pass -- every non-test gate run by hand, and a claim of mine that was wrong

The Arabic gate going red was found by accident, which is a bad way to find a red gate. So all six non-test gates CI runs were run here,
by hand, against `origin/main`:

| gate | answer |
|---|---|
| `scripts/ci/language-files-unchanged.php` | 0 |
| `scripts/ci/leak-guard.php --base=origin/main` | 0 -- nothing that looks like a secret or personal data was added |
| `scripts/ci/arabic-review-guard.php --base=origin/main` | 0, after the pass above |
| `.github/scripts/saudi-baseline-guard.sh` (with `BASE_SHA`) | 0 -- no existing golden file is modified or deleted |
| `scripts/ci/documentation-only-change.php` | 0 |
| `scripts/deploy/build-overlay.php --check-only` | **1**, and the reason is below |

**The correction.** This programme's running notes had come to describe both overlay squares as red "by design on every run and every
base". That is true of `Deployment overlay (artifact, deploys nothing)`, which reports how far the server is behind and is red for every
pull request alike. It is **false** of `What this change asks of a deployment`, and the difference is measurable: run with an empty
change, `--check-only --base=origin/main --head=origin/main` answers *"Nothing in this change is beyond what an overlay can deploy"* and
exits 0. That square is red for this branch because of twelve specific things and nine more, not as a standing condition.

Writing a per-change signal off as standing noise is the exact failure
`docs/gcc/MERGE-VERSUS-DEPLOY-WHAT-THE-OVERLAY-REDS-MEAN.md` §2 describes about the OTHER job -- a stray `files.txt` sat in ten branches'
packages reading as one more standing item. I had been doing it to this one.

**What it actually says**, measured by hand against the diff and written into that document as its section 8: 12 deleted files, all 12
deleted by `61490dee` when Laravel 11's `bootstrap/app.php` left the old bootstrap behind, and nothing in `app/`, `bootstrap/`, `config/`,
`routes/`, `public/` or `Modules/` reaches any of them -- the only two grep hits are comments explaining that `app/Exceptions/Handler.php`
stopped being the handler. And 9 files under `Modules/`, 51 changed lines between them, every one a word or a market boundary: the VAT
report's market bound, the Blog and AI punctuation corrections, and one refusal in the reader's language. `composer.json` and
`composer.lock` are untouched, so this release needs no `composer install`.

None of it blocks a merge, all of it is a deployment step, and the deployment runbook for this round is now recorded beside round 16's and
CI 875's rather than being re-derived by whoever reads the red square next. **Production remains a separate phase, not approved here.**

## Round 19, forty-eighth pass -- the sixth caller, and a citation for a criterion nothing checked

**The defect.** `App\Traits\ProductTrait::updateRestockRequestListAndNotify(object|array $product, object|array $updatedProduct)` is called
from six places. Five of them ask first whether the product is there:

| caller | what it does with a product that is not there |
|---|---|
| admin `ProductController::update` | two `if (!$product)` returns, `product_not_found` |
| vendor `ProductController::updateQuantity` | `product_not_found` and `back()` |
| seller API v3 `updateProductQuantity` | `if ($product)`, else 403 `update_fail` |
| seller API v3 `updateRestockQuantity` | `if ($product)`, else 403 `update_fail` |
| `BulkStockOperation` | starts from a model it already found |
| **admin `ProductController::updateQuantity`** | **nothing** |

The admin stock screen read the row, ran an UPDATE by the posted id over no rows, read the row again, and handed the two nulls to a
helper whose parameters are not nullable. Measured before the fix, not reasoned:

```
TypeError: ...::updateRestockRequestListAndNotify(): Argument #1 ($product) must be of type object|array, null given,
called in app/Http/Controllers/Admin/Product/ProductController.php on line 973
```

An HTTP 500 to the operator, after a write that touched nothing. Nothing refused earlier: the route has no validator, and the warehouse
guard in front of it (`ProviderStockOwnership::controllingProvider((int) null)`) answers null for an id that matches no mapping, which is
"no warehouse owns this stock" and not "no such product".

**The fix is the caller's, in the place its own twin refuses, with the key its own twin uses** -- `product_not_found` and `back()`, inside
the `$stockCount >= 0` branch, right after the lookup. The helper's signature is NOT widened: a product that is not there is a mistake of
whoever called, the type is what caught it, and widening it would have put all six callers back to running the helper over nothing,
silently. `AnAdminProductActionAnswersAProductThatIsNotThereTest` now holds 17 tests (37 assertions) -- the four new ones are the refusal
with the stock of every row unmoved, a real product's stock still written, the negative-stock answer the screen gives before any lookup,
and a reflection case that fails if either parameter is ever made nullable. Teeth: 1 of the 4 (the refusal) errors with the TypeError
above when the check is taken out; the other three are guards that hold either way, which is what they are for.

This is the same family as `8cb4c881` ("Answer an order or a product that is not there, in the fifteen admin actions that did not"), which
read 35 asymmetries and closed 15 -- and did not reach this one, because the asymmetry net compares the words two panels use and the admin
stock screen's missing refusal was only visible as `product_not_found` on the vendor side. It is gone from the net's output now; what is
left of that row is `stock_is_set_by_the_warehouse_sync`, which the admin has and the vendor does not, and which the forty-third pass
already derived as correct.

**And the citation for m:1383.** The criterion "All three CLAUDE.md files point to the charter first" cited the three files themselves and
no check. It is now checked in all three repositories -- `TheCharterStillSaysWhatItGrantsAndWhatItKeepsTest::test_this_repositorys_claude_md_names_the_charter_before_the_discovery_only_text_it_supersedes`
here (`f9f294e2`), `test/claude_md_points_to_the_charter_first_test.dart` in `lavkooapp` (`7bffd13`) and `lavkooappseller` (`ca20c17`) --
and stays **CODED**, because none of the three has run on `origin/main`: the two Dart cases have had no CI run at all while GitHub refuses
this account, and there is no Dart toolchain in this container. The figure that moved is the one that should have: the assessment's
**334 distinct test files cited becomes 335**, the new file being the Dart case. No MET or CODED count moved, which is the whole point --
a citation is not a classification.

**What the net found, which is the point of running it.** The mechanical net for this change named 19 directories and 18,816 tests. It
answered **18,816 tests, 238,214 assertions, 1 failure, 413 skipped** -- and the failure was not in anything this pass touched:

```
Tests\Unit\Ci\MigrationRegisterIsCompleteTest::test_the_register_is_what_its_tool_produces
the committed register is not what the generator produces, so it has drifted from the migrations it is made of.
```

`docs/gcc/MIGRATION_REGISTER.md` records, per migration, how many test files touch the tables it changes. Six test files have been added
since the register was last built (at `8cb4c881`), and two of them name `orders` --
`AnOrderPaymentStatusIsOneOfTheTwoTest` (round 19's payment-status pass) and `AnOrdersStatusIsOneOfTheEightTest` (the forty-fifth) -- so
the `orders` row's count had to move from 636 to 638 and neither commit regenerated it. Rebuilt with
`php docs/gcc/tools/build_migration_register.php`: one line changes, exactly that count, and the eleven cases of
`MigrationRegisterIsCompleteTest` are green (823 assertions).

This is the second time this round that the register went stale behind new test files (the first was task 95), and both times a run found
it rather than a reading. It is also the answer to whether the net was worth three hours of wall clock on a four-line fix: the fix's own
file was green within a minute, and the only red in the tree was two commits old and in a document.

## Round 19, forty-ninth pass -- the one unlocked writer of six, measured racing itself

**The defect.** Six surfaces move a seller's wallet when a withdrawal is filed or decided. Five read the wallet row under its own lock,
inside the transaction that then writes it. One did not:

| surface | how it read the balance it judged by |
|---|---|
| seller app `SellerController::withdraw_request` | `getFirstWhereForUpdate` inside `DB::transaction` |
| seller app `SellerController::withdraw_request_update` | `getFirstWhereForUpdate` inside `DB::transaction` |
| seller app `SellerController::close_withdraw_request` | `getFirstWhereForUpdate` inside `DB::transaction` |
| panel `Vendor\DashboardController::updateWithdrawRequest` | `getFirstWhereForUpdate` inside `DB::transaction` |
| admin `WithdrawController::closeWithdrawRequest` | `getFirstWhereForUpdate` inside `DB::transaction` |
| **panel `Vendor\DashboardController::getWithdrawRequest`** | **a plain read, no transaction, no lock** |

The panel's create read `seller_wallets`, compared `total_earning` with the requested amount, filed the request, and then wrote the wallet
back from the figures it had read before filing. Two posts at one instant both read the same balance, both passed the same check, and both
filed.

**Measured on the real engine before the fix** (MariaDB 10.11.14, two forked processes each held inside the transaction by
`pauseAfterTheFirstReadOf('seller_wallets', ...)`, a balance of 100, each asking 60 -- so each fits alone and the pair does not):

- panel against panel: **both posts were told yes**. `withdraw_requests` held 2 rows for the seller, 120 asked of a balance of 100, and
  the wallet ended `total_earning 40 / pending_withdraw 60` -- the last writer's arithmetic, as though one request existed.
- panel against the seller app's own create: the app answered **200** and the panel **also** said yes. Same 2 rows, same wallet. The two
  surfaces were not merely each unsafe; they did not see each other at all.

**The fix** (`app/Http/Controllers/Vendor/DashboardController.php`) is the shape the other five already use: one `DB::transaction` that
takes `getFirstWhereForUpdate` on the seller's wallet row, judges the amount against that locked row, files and debits inside it, and
returns whether it filed. The toast is chosen outside from that boolean, so the success and refusal wording the screen gave is unchanged
(`withdraw_request_has_been_sent` / `invalid_request`), and a request that fits is still filed exactly as before.

**The teeth.** Two cases were added to `tests/Feature/Concurrency/SellerWithdrawConcurrencyTest`, with the worker operation
`seller_withdraw.create_from_the_panel` (`tests/Support/Concurrency/SellerWithdrawOperations::createFromThePanel`) and its registration.
The first races the panel against itself. The second races the panel against the seller app's create, because a panel that locked *some
other* row would pass the first case and still lose the second: the two surfaces must take the same row's lock. Both assert exactly one
request filed, the wallet at `total_earning 40 / pending_withdraw 60`, and `ConcurrentRunner::ranAtTheSameTime` -- a race that did not
overlap proves nothing.

**Verification.** On the real engine all nine races in that file are green (81 assertions). The four SQLite withdrawal files are green
(86 tests, 352 assertions). The mechanical net for this change (`tests/Feature/Marketplace tests/Feature/Storefront tests/Support
tests/Support/Concurrency`) answers **6,275 tests, 36,596 assertions, 4 skipped, exit 0** in 30:55 -- the four skips are the concurrency
cases, which want an engine the default `phpunit.xml` does not give them. The five non-test gates were re-run green before the commit and
`MIGRATION_REGISTER.md` confirmed unchanged: the new test files name no table the register tracks.

This closes the single-writer family for seller withdrawals. It began with the courier's wallet (tasks 66-72) and the loyalty writers
(task 75); the seller's own create was the last surface in the programme still judging a balance by a read nobody held.

## Round 19, fiftieth pass -- a courier's incentive, bounded at five screens and backstopped at the one that pays it

**The defect.** `orders.deliveryman_charge` is money the platform owes a courier for a delivery. Five screens write it from a posted
figure, and not one asked what the figure was:

| writer | route |
|---|---|
| `OrderRepository::updateAmountDate` (admin panel) | `admin.orders.amount-date-update` |
| `OrderRepository::updateAmountDate` (vendor panel) | `vendor.orders.amount-date-update` |
| `RestAPI/v3/seller/OrderController::amount_date_update` | `PUT /api/v3/seller/orders/delivery-charge-date-update` |
| `RestAPI/v3/seller/OrderController::updateOrderDetails` | `POST /api/v3/seller/orders/order-detail-info-update` |
| `RestAPI/v2/seller/OrderController::amount_date_update` | `PUT /api/v2/seller/orders/delivery-charge-date-update` |

A negative charge is not a refusal downstream either, and this is the part that costs a courier money.
`DeliveryManWalletService::creditTheDelivery()` works the new balances out FIRST --
`'current_balance' => self::add($wallet->current_balance, $charge)` -- and only then returns early on a charge of zero or less. So the early
return skipped the `delivery_man_transactions` ROW and not the money: a delivery carrying -50 took 50 off what the courier had earned and
filed nothing saying why. The courier's own history is built from those rows, so it shows a balance that fell for no delivery it can name.

**Measured before the fix**, driving each writer with -50 against an order that already owed 20, and the credit with a charge of -50
against a balance of 500: **all five wrote -50**; **all five wrote 0 for the string `twenty`** (silently, into a `DECIMAL NOT NULL`
column); and the credit left the balance at **550**, with no ledger row. Eleven of the new file's 21 cases were red.

**The fix.** The value rule lives once, as `Order::DELIVERY_CHARGE_RULES = ['numeric', 'min:0']`, on the model that owns the column --
the same shape as `Order::ORDER_STATUSES` and `Order::PAYMENT_STATUSES`. Whether the field has to BE present is each writer's own rule and
is stated where it is asked: the two `delivery-charge-date-update` endpoints and both panels assign the column unconditionally, so for them
it is `['required', ...Order::DELIVERY_CHARGE_RULES]` (a request that omitted the field wrote null into a NOT NULL column), while the seller
app's order-edit screen writes it only when it is posted and asks the rule the same way, beside the `order_status` rule already there.

**`required` on those four is not a new refusal; it is the refusal that was already there, named.** The column is NOT NULL, so a
request that omitted the field had the null refused by the engine itself -- 1048 inside the endpoint's own `try`, reported to the
caller as `Update fail!`. The caller was already refused and told nothing about why. Now they are told which field, before anything is
written. On SQLite, which does not enforce NOT NULL the same way, the null was written instead, which is the worse of the two and the
reason the rule is stated in the code rather than left to the engine.

The credit became the backstop, in the one place that moves the balance: the charge is taken only when it is above zero, which is the
discipline `collect()` in the same service has always followed. A figure already in the table reaches the credit whatever the writers do
now, so the credit has to refuse it itself. A charge of exactly **zero** behaves as it always did -- the balance does not move, no row is
filed -- and the cash taken at the door is judged on its own and is untouched.

One answer was corrected with it: the admin panel's `updateAmountDate` ignored the repository's refusal, fired
`OrderStatusEvent('delivery_man_charge')` and answered `deliveryman_charge_added_successfully` with a 403. It now returns on the refusal,
as the seller's own twin always did.

**The teeth, measured.** `tests/Feature/Money/ACourierChargeIsNeverNegativeTest` drives all five writers with a negative figure, a
positive one, zero, and a word; plus the credit directly. 11 of its 21 cases fail without the fix.
`tests/Feature/Wallet/ADeliveryPaysTheCourierOnceTest` gained the same question asked of every screen that SPENDS the charge -- a delivery
carrying -50 through each of the six delivery surfaces -- and all six of those fail with the backstop removed and the rest of the fix in
place, which is the measurement that says the backstop is doing work the writers' guards do not.

**A fixture gap the reproducer found.** `tests/Support/BuildsReferralRewardWorld`'s `orders` table had no `expected_delivery_date`, the
column beside the charge on the same screen and set by the same writers. Both `amount_date_update` endpoints assign it unconditionally, so
on this fixture they threw inside their own `try` and answered `Update fail!` -- which is why the first run of the reproducer showed those
two endpoints writing nothing at all, in either direction. The column is now declared (nullable, as the 2022 migration has it), and the two
endpoints write through the fixture as they do in production.

## Round 19, fifty-first pass -- four figures on a coupon form, and the six screens that asked nothing about any of them

A coupon carries four typed figures. Three are money -- `min_purchase`, `discount`, `max_discount`, all
`DECIMAL(40,20) NOT NULL` -- and the fourth, `limit`, is a whole number counting how many times ONE customer may
use the coupon. Six screens write them, and not one of the six asked what the posted figure was.

| screen | the rule set | the converter |
| --- | --- | --- |
| admin panel, add | `App\Http\Requests\Admin\CouponAddRequest` | `CouponService::getAddData()` -> `currencyConverter()` |
| admin panel, update | `App\Http\Requests\Admin\CouponUpdateRequest` | `CouponService::getUpdateData()` -> `currencyConverter()` |
| vendor panel, add | `App\Http\Requests\Vendor\CouponRequest` | `CouponService::getCouponData()` -> `currencyConverter()` |
| vendor panel, update | `App\Http\Requests\Vendor\CouponUpdateRequest` | `CouponService::getCouponData()` -> `currencyConverter()` |
| seller app, store | inline in `RestAPI/v3/seller/CouponController::store()` | `Convert::usd()` |
| seller app, update | inline in `RestAPI/v3/seller/CouponController::update()` | `Convert::usd()` |

**TWO DIFFERENT THINGS HAPPENED, because the two halves convert with different helpers.** `currencyConverter(float|null
$amount = 0, string $to = USD)` is typed, and PHP 8 answers a non-numeric string with a TypeError -- which is an
`Error` and not an `Exception`, so the admin screen's own `catch (Exception $e)` never saw it and the operator met a
500 rather than the message that `catch` exists to give them; the vendor screen has no `catch` at all.
`Convert::usd()` is untyped and is `floatval()`, so on the seller app's two screens the same word was stored,
silently, as 0: a coupon with no minimum purchase, or none of the discount the seller meant to give, and the
answer was `coupon_added_successfully`.

A figure below zero was stored as typed on all six. The coupon it makes is listed as live on the panel and refused
at every cart, and which sentence the customer gets depends on which figure went negative. A discount of zero or
less falls past `if ($discount > 0)` in `OrderManager::getTotalCouponAmount()` to `coupon_not_valid`. A negative
`limit` is never greater than a use count that starts at zero, so `sorry_this_coupon_is_not_valid_for_this_user`.
Neither sentence names anything the customer can act on, because there is nothing they can do: the coupon is not
valid for anybody.

**THE MEASUREMENT, before the fix.** The new file's 126 cases, run against the tree as it stood, were **60 red and 66
green** -- and the 60 are exactly the defect: six writers x five figure-and-coupon-type pairs x (a figure below zero, a word). The four
screens driven through their real routes refused nothing and stored `-5` as typed for every one of the four figures; the two admin rule
sets, bound to a real route and run the way the framework runs them, refused nothing either. The 66 green were the cases that say the fix
must not overreach -- a figure an operator may legitimately type, and a figure of zero, taken at all six -- plus the two that say why it
mattered.

**THE FIX.** The value rule lives once, on the model that owns the columns:
`Coupon::MONEY_FIGURE_RULES = ['nullable', 'numeric', 'min:0']` for the three money figures and
`Coupon::USES_PER_CUSTOMER_RULES = ['nullable', 'integer', 'min:0']` for the limit -- the same shape as
`Order::DELIVERY_CHARGE_RULES` one pass ago. `nullable` is part of the rule and not a loosening of it: these forms post an empty field for
a figure the coupon type does not use, `ConvertEmptyStringsToNull` makes that null, and without it the figure rules would run on the null
and refuse a `free_delivery` coupon nobody had typed a discount on. Whether a field has to BE there stays each writer's own rule, stated
where it is asked -- `required` for the minimum purchase, `required_if:coupon_type,...` for the discount and the limit, and the
percentage-coupon cap's conditional `required` exactly as each of the four panel screens already had it.

**After**: `tests/Feature/Coupon` is **171 tests / 487 assertions, all green**, the new file's 126 among them.
`tests/Unit/{Ci,Architecture,Localization}` is 834 tests / 75,449 assertions green beside it. leak-guard, arabic-review-guard and
language-files-unchanged all clean; `MIGRATION_REGISTER.md` regenerated and unchanged, because the new test file touches no table a
migration in it alters.

**THE TEETH.** Measured, not asserted. With the three money rules taken back off the seller app's
`store` route ALONE, the run answers **exactly 9 failures**, every one of them naming `seller app store`, and only for the three money
figures -- `limit`, whose rule was left in place, stayed green. So each writer is read separately and a figure is read separately from its
neighbours: a regression at one screen cannot hide behind the other five.

**NOT TOUCHED, deliberately.** `min_purchase > eligible total`, the eligibility rule the coupon notes in CLAUDE.md
name, and the admin rule it warns against confusing with it -- `CouponService::checkConditions()`, which refuses a
flat discount above the minimum purchase and is pinned where it lives, in `AdminCouponMinimumMessageTest`. The
percentage reading in `CouponDiscount`. And no figure's upper bound: a percentage above 100 is refused by
`checkConditions()` on the vendor panel and capped by `max_discount` everywhere, and raising it here would be
deciding something nobody asked.

**NO LANGUAGE KEY IS ADDED, and that is a decision and not an omission.** The new rules answer from
`resources/lang/<locale>/validation.php`, which only `en` holds -- exactly like the 1,355 `required` rules already on
these same forms. Commit `67b92c5c` measured that gap (66 Laravel strings x 6 locales) and recorded it as the native
reader's wording and not a branch's to invent. Adding Arabic for `numeric` and `min` here would be inventing six
locales of it for four fields and leaving the other 1,355 as they are.

**HOW EACH WRITER IS MEASURED, because it is not the same for all six.** The vendor panel's two screens and the
seller app's two are driven through their REAL ROUTES. The admin panel's two sit behind the admin guard, the
marketing module switch, `money.market:coupon` and `ScopeCouponsToStaffCountries`, none of which this harness
builds, so they are measured through their real FormRequest's own `rules()` and `messages()`, bound to a real
`Illuminate\Routing\Route` -- which is what the framework does with them -- and the consequence of letting a word
through is measured on the real converter. That asymmetry is in the test's own docblock, so a failure is read
correctly.

**The whole-suite gate this pass waited on.** `scripts/ci/gate-in-chunks.sh` on `ea202ece`+`60fa795a` finished all ten chunks:
**26,698 tests, 1,042,774 assertions, 0 failures, 0 errors, 455 skipped, 2h08m**. That is the verification of the forty-ninth and fiftieth
passes and of the chunk-list repair itself -- the first time this round the repository's own whole-suite runner has been able to complete,
and it completed green. `money-ledgers` collected 1,361 tests and ran 1,361, which is how the two new money files are known to have been
executed rather than skipped. Nothing was written to `app/` or `tests/` while it ran, which is why this pass's code waited for it.


## Round 19, fifty-second pass -- what a customer pays for delivery, written unbounded by ten screens

Delivery is money the customer pays. Two columns carry the figures an operator types for it, and between them they
have ten writers. Not one of the ten asked that the figure be a number that is not below zero.

| column | writer | what it asked |
| --- | --- | --- |
| `category_shipping_costs.cost` | admin panel, `Admin\CategoryShippingCostController::add()` | nothing at all: no validator on the route |
| | vendor panel, `Vendor\Shipping\CategoryShippingCostController::update()` | nothing at all: no validator on the route |
| | seller app v2, `RestAPI/v2/seller/shippingController::set_category_cost()` | `'cost' => 'required'` |
| | seller app v3, `RestAPI/v3/seller/shippingController::set_category_cost()` | `'cost' => 'required'` |
| `shipping_methods.cost` | admin panel, `App\Http\Requests\Admin\ShippingMethodRequest` | `'cost' => 'numeric'` |
| | vendor panel, `App\Http\Requests\Vendor\ShippingMethodRequest` | `'cost' => 'numeric'` |
| | seller app v2, `ShippingMethodController::store()` and `::update()` | `'cost' => 'numeric'` |
| | seller app v3, `ShippingMethodController::store()` and `::update()` | `'cost' => 'numeric'` |

**THE SAME TWO HELPERS AS THE COUPON PASS, AND THE SAME TWO OUTCOMES.** The two panels convert the per-category
figure with `currencyConverter(float|null $amount = 0, ...)`, so a word is a TypeError -- an `Error` and not an
`Exception`, which no controller's `catch (Exception)` would have seen even if one had been there (neither of these
two has one), and the operator met a 500. The seller app's two routes convert with `Convert::usd()`, which is
`floatval()`, so the same word was stored as free delivery and answered `successfully_updated`. On the order-wise
column all six writers already asked `numeric`, so a word was refused there; what none of them asked was for a
bound.

**A FIGURE BELOW ZERO IS MONEY OFF THE BILL, and that is the whole of why this pass exists.** Nothing clamps either
column downstream. `CartManager::get_shipping_cost_for_product_category_wise()` answers `cost * quantity` while the
row's `multiply_qty` switch is on and that figure is written on the cart line; `CartManager::get_shipping_cost()`
SUMs those lines and adds the cart's own `cart_shippings` row; `OrderManager` banks the total. Driven, in the new
file's last test: a category row of **-50** on a line of **two** answers **-100**, which is 100 taken off what the
customer pays. This is not a crash and not a refusal -- it is a discount nobody authorised, available to anyone who
can post to one of these ten screens.

**THE FORMS ALREADY SAID SO, AND THE PANELS ALREADY HAD A VOICE.** Both category-cost inputs carry
`type="number" min="0"` (`resources/views/admin-views/shipping-method/index.blade.php:449`,
`resources/views/vendor-views/shipping-method/index.blade.php:276`): the browser refused what the server took. And
both panel layouts already turn every validation error into a toast
(`resources/views/layouts/{admin,vendor}/partials/_script-partials.blade.php`), so these two screens were not silent
for want of somewhere to speak -- they simply never produced a refusal to show.

**A RULE SET NO ROUTE COULD REACH.** `app/Http/Requests/Vendor/CategoryShippingCostRequest.php` held
`'cost' => 'required'` and was referenced by nothing in the repository but its own declaration. It could not be
used: the vendor screen's route target is `index`, whose signature `App\Contracts\ControllerInterface` fixes as a
plain `Request`, and PHP does not allow an implementation to narrow a parameter type. The file is removed in this
pass and what the figure may hold now lives on the model, where all four writers of the column share it.

**THE MEASUREMENT, before the fix.** The new file's 35 cases, run against the tree as it stood, were **18 red and 17
green**. The 18 are exactly the defect: four category writers took -50; four took the word `free` (two as a
TypeError, two silently as 0); four changed or inserted the row they should have refused; four seller app order-wise
routes took -50; and both panel order-wise rule sets took -50. The 17 green are the cases that say the fix must not
overreach -- a figure an operator may legitimately type and a figure of zero, taken at all ten -- plus the two that
record what each converter does with a word, plus the consequence above.

**THE FIX.** The value rules live once, on the models that own the columns:

- `CategoryShippingCost::COST_RULES = ['required', 'numeric', 'min:0']`, with
  `MULTIPLY_QUANTITY_RULES = ['required', 'boolean']` for the switch the seller app's two routes wrote straight from
  the POST (the panels post the ids whose switch is on and answer 1 or 0 by membership, which was already bounded).
- `ShippingMethod::COST_RULES = ['numeric', 'min:0']`.

All ten writers now name the constant of the column they write. The two panel category screens validate in place
with `$request->validate()` -- 147 other handlers in this application already do, and a FormRequest is not available
to them for the interface reason above.

**`array` IS PART OF THE CHECK AND NOT DECORATION.** These forms post parallel lists (`ids[]`, `cost[]`), and the
element rule `cost.*` matches nothing at all when `cost` arrives as a scalar. Without `'cost' => ['required',
'array']` a posted `cost=50` would still reach `$request['cost'][$key]`, which reads a string by offset and answers
`5` -- a tenth of the figure, written silently. The admin screen's `foreach ($request->ids ...)` was likewise a 500
on a scalar `ids`.

**WHAT IS NOT TOUCHED.** No maximum: a large delivery figure is legitimate in a weak currency, and inventing a
ceiling would be deciding something nobody asked. No `required` added to the order-wise charge: its six writers
already settled that question and a method posted with no cost stays the free method it has always been. Neither
converter is changed -- `currencyConverter`'s type is what caught the word, and widening it would hide the next
caller that does this. The readers are not clamped either: a clamp at the reader would silently price a basket from
a figure the operator never typed, where a refusal at the form tells them what is wrong.

**NO LANGUAGE KEY IS ADDED**, for the reason commit `67b92c5c` measured and the fifty-first pass restates: these
rules answer from `resources/lang/<locale>/validation.php`, which only `en` holds, exactly like every `required`
already on these same forms.

**THE TEETH, measured one bound at a time.** Removing `min:0` from `CategoryShippingCost::COST_RULES` fails exactly
**8** cases, all four category writers across the two methods that ask about a figure below zero, and nothing else.
Removing it from `ShippingMethod::COST_RULES` fails exactly **6**, which is all six order-wise writers. Each bound
is therefore reached by every writer that was supposed to get it, and neither test passes for a reason other than
the rule it names.

**HOW EACH WRITER IS MEASURED, because it is not the same for all ten.** The four panel writers and the four seller
app routes are driven at their own handler with a built request -- the way `StaffShippingRoutesTest` already drives
the admin one -- because a real post would need the admin guard, the module permission and the staff country scope,
and none of those is what is under test. The two panel order-wise writers ARE a FormRequest, so their rule set is
the thing to ask, and it is asked through a real `Validator`. That asymmetry is in the test's own docblock.

`tests/Feature/Shipping` is a new directory, so `scripts/ci/gate-chunks.txt` gains it (in `checkout-and-the-rest`);
the runner's own coverage check answers `0 not covered, 0 covered more than once`, and
`tests/Unit/Ci/TheChunkedGateCoversEveryTestDirectoryTest` is what would have caught it in CI.

Two more guards went red on the same fact and were right to: a new directory runs on SQLite alone until the workflow
says otherwise. `CiEveryTestDirectoryRunsOnARealEngineTest` and `CiStrictModeCoverageIsDeclaredTest` both named
`tests/Feature/Shipping`. It is declared rather than excused, in both jobs, because the reason is real: the two
columns it writes and reads back are `DECIMAL(40,20)` -- SQLite answers a decimal as a number and MySQL answers it
as a string -- and it INSERTs a `shipping_types` row, where a real engine in strict mode refuses an INSERT that
leaves a NOT NULL column with no default and SQLite accepts it. So it joins the real-engine group beside
`tests/Feature/Cart` and `tests/Feature/Checkout`, and the strict-mode cell beside `tests/Feature/SellerV3`, with
`ADDED_SINCE_THE_SPLIT` recording the addition so the union stays pinned. MEASURED before declaring, not after:
on MariaDB 10.11.14 with `DB_STRICT_TESTS=1`, `phpunit -c phpunit.mysql.xml tests/Feature/Shipping` is **35 tests,
51 assertions, green, 4.2s**.

**THE CENSUS THAT FOUND THIS, AND EVERY ONE OF ITS NEGATIVES.** The three passes of this family -- the coupon's four
figures, these two delivery figures, and the wallet bonus cap that follows -- came from one mechanical sweep over
every single-line validator rule in `app/` and `Modules/`: a field whose name is money- or count-shaped and whose
rules name no bound and no rule object. It answered **51 hits**. The ones that are not defects are recorded here
with the reason, so that nobody re-opens them:

- a cart line's `quantity` is bounded inside `CartManager::update_cart_qty` (whose own comment records the earlier
  measurement: two items totalling 6,100 became -276,950 once one line was set to -50);
- `order_due_amount` is only ever compared with `$order['edit_due_amount']` and is never stored;
- the customer wallet top-up `amount` is bounded by the `minimum_add_fund_amount` and `maximum_add_fund_amount`
  settings;
- the seller app's barcode `quantity` is `required` alone, but `ProductBarcodeSheetService::isAllowedQuantity()` is
  `filter_var(..., FILTER_VALIDATE_INT, ['min_range' => 1, 'max_range' => MOST_LABELS])`, which is a harder bound
  than a rule would be;
- `clearance_sale_duration` is not a figure at all but a date RANGE string, and `ClearanceSaleSetupRequest`'s own
  `withValidator` closure explodes it and refuses an invalid range;
- the three shipping-method `duration` rules are free text ("3 days"), not figures;
- the tax module's `quantity` and `addonQuantity` are declared in `Api/V1/TaxController::getCalculateTax`'s rules
  and then never read by the handler, which calls `CalculateTaxService` with `storeData: false` and passes neither;
- and the rest are the name alone -- `limit` as a page size, `discount_type`, `refund_status`, `refund_reason`,
  `tax_identification_number`, `vacation_duration_type`, `tax_ids`.


## Round 19, fifty-third pass -- the cap on a wallet bonus, and the one rule set that never asked what it was

`add_fund_bonus_categories.max_bonus_amount` is the ceiling on what a percentage band pays a customer who tops up
their wallet. Two admin screens write it -- `Admin\Customer\CustomerWalletController::addBonusSetup()` and
`::update()` -- and both write under one rule set, `App\Http\Requests\Admin\BonusSetupRequest`, where the rule was
`required_if:bonus_type,percentage` and nothing else.

The two figures beside it in that same rule set each ask `required|numeric|min:.01`:

| figure | what the rule set asked |
| --- | --- |
| `bonus_amount` | `required|numeric|min:.01` |
| `min_add_money_amount` | `required|numeric|min:.01` |
| `max_bonus_amount` | `required_if:bonus_type,percentage` |

The one of the three nobody checked is the one that can turn a credit into a debit. `Helpers::add_fund_to_wallet_bonus()`
works out `(amount * bonus_amount) / 100` for a percentage band and then, finding that figure greater than the cap,
replaces it WITH the cap -- so a cap below zero IS the bonus. `WalletPosting::movementOf()` hands it to the
`add_fund` posting, and `CustomerWalletWriter` moves the balance by `bonus + credit - debit`.

**DRIVEN, END TO END, THROUGH THE REAL TOP-UP HOOK.** A 10 per cent band from 50 up, capped at **-20**; a customer
pays **100**; `add_fund_to_wallet_success()` is called the way every gateway callback calls it. The balance is
**80**, and the ledger row says so: `wallet_transactions.admin_bonus` is **-20**. The customer paid a hundred and
was credited eighty. The same band with the cap an operator would really type (5000) credits 110, which is the
bonus working.

A word was worse and louder: `currencyConverter(float|null $amount = 0, ...)` is typed, so both screens answered a
500 rather than a message. Neither has a `catch`, and a `catch (Exception)` would not have helped -- a TypeError is
an `Error`.

**THE MEASUREMENT, before the fix.** 9 cases, **2 red**: a cap of -20 refused nothing, and the word `none` refused
nothing. The other 7 were green before and after, which is the point of them -- they are what the fix must not
break, and the consequence above, which is green because it is the defect being driven rather than the fix being
asserted.

**THE FIX.** `AddFundBonusCategories::BONUS_CAP_RULES = ['nullable', 'numeric', 'min:0']`, and the rule set spreads
it beside the `required_if` it already had. Three deliberate choices in that one line:

- **`min:0` and not the siblings' `min:.01`.** The edit form renders this field whatever the bonus type and prints
  `usdToDefaultCurrency(...) ?? 0`, so editing a FIXED bonus posts a cap of 0; `min:.01` would refuse every such
  edit. A percentage band capped at nothing is useless rather than dangerous, and switching a band off is what
  `is_active` is for. There is a test for exactly that post.
- **`nullable`,** because a bonus type that needs no cap posts an empty field, which `ConvertEmptyStringsToNull`
  makes null, and the figure rules would otherwise refuse the null.
- **`required_if` is untouched.** Whether the field has to BE there was already answered by this screen and is a
  different question from what it may hold.

**THE SCREENS ARE ASKED, NOT ONLY THE RULE SET.** A rule set is worth measuring only if it is the one the screens
write under, so one case reflects on both controller methods and asserts the first parameter is still
`BonusSetupRequest`. Swap either screen onto another rule set and that case fails, which is the failure a reader
needs rather than a silently unguarded screen.

**NO MESSAGE IS ADDED, and the reason is a measurement.** The two sibling figures do have `messages()` entries
(`The_bonus_amount_must_be_a_numeric_value.` and so on), so leaving the cap without one looks like an
inconsistency. It is not one that matters: **no language file defines those sibling keys** -- `grep` over
`resources/lang/` finds none of them -- so `translate()` returns the humanised key and every reader, in all seven
locales, is shown English already. This is the gap commit `67b92c5c` measured and filed as the native reader's
work. Adding three keys here would add three more English strings dressed as translations.

**WHAT IS NOT TOUCHED.** The cap's arithmetic is unchanged: a cap still REPLACES the applied bonus rather than
being compared to it, which is right for a ceiling. No maximum on the cap, and no `max:100` on `bonus_amount`: a
band paying more than the amount added is unusual, not nonsensical, and it is what the cap exists for. The reader
is not clamped -- a clamp there would silently pay a bonus nobody set, where a refusal at the form says what is
wrong.

**TEETH, one half at a time.** With `min:0` taken out of `AddFundBonusCategories::BONUS_CAP_RULES` one case fails
(the cap below zero). With `numeric` taken out instead two fail: the word, and the cap below zero as well -- `min:0`
on a non-numeric string is a check on its LENGTH, so `-20` passes a length check and `min:0` alone is no bound on a
figure at all. Both halves are load-bearing and each is proved separately.

**VERIFIED.** `tests/Feature/Wallet/ABonusCapIsANumberNotBelowZeroTest` is 9 tests, 13 assertions, green; 2 of the 9
were red on the tree before the fix. The directory it joins is already declared everywhere a directory has to be, so
nothing in CI or in the chunked gate changes. The whole of `tests/Feature/Wallet`, with `tests/Unit/Ci` and
`tests/Unit/Architecture` beside it, is 1,531 tests, 78,018 assertions, green, 3m26s.

## Round 19, fifty-fourth pass -- one page of a list, asked for in nothing at all

Nine rule sets in the REST API asked `'limit' => 'required'` and `'offset' => 'required'` and nothing else, and
handed both figures straight to `->paginate($request['limit'], ['*'], 'page', $request['offset'])`. In this
application `offset` is the paginator's FOURTH argument, so it is the page NUMBER and not a row count; the two
Flutter apps count pages from 1.

| where | what it pages |
| --- | --- |
| `RestAPI/v1/UserWalletController::list()` | a customer's wallet ledger |
| `RestAPI/v1/UserLoyaltyController::list()` | a customer's points ledger |
| `RestAPI/v1/ChatController::get_message()` | a customer's messages in one conversation |
| `RestAPI/v2/seller/ChatController::get_message()` | a seller's messages |
| `RestAPI/v3/seller/ChatController::get_message()` | the same, v3 |
| `RestAPI/v2/delivery_man/ChatController::get_message()` | a courier's messages |
| `RestAPI/v2/delivery_man/DeliveryManController::collected_cash_history()` | the cash a courier has handed in |
| `RestAPI/v2/delivery_man/DeliveryManController::delivery_wise_earned()` | what a courier earned per delivery |
| `RestAPI/v2/delivery_man/WithdrawController::getWithdrawListByApproved()` | a courier's withdrawals |

**MEASURED, before anything was changed, on `/api/v1/customer/wallet/list` as a signed-in customer through the real
`api` guard:**

| what the caller sent | what the device was answered |
| --- | --- |
| `limit=banana` | `TypeError: Unsupported operand types: string * int` -- a 500 |
| `limit=-5` | `QueryException: near "offset": syntax error` -- a 500 |
| `offset=banana` | `TypeError: Unsupported operand types: string - int` -- a 500 |
| `limit=0` | 200, and the answer says `"limit":0` while the query pages by the model's own default of 15 |
| `offset=-3` | 200, and the answer says `"offset":-3` while the query answers page 1 |

The two kinds of 500 are both raised inside the paginator and neither is catchable where the controller catches.
`LengthAwarePaginator` works out `($page - 1) * $perPage`, which PHP 8 refuses for a non-numeric string -- and a
`TypeError` is an `Error`, not an `Exception`, so a `catch (Exception)` never sees it. `Builder::limit()` DROPS a
negative value instead of applying it, which leaves `select * from "wallet_transactions" offset 0`: a statement
neither MySQL nor SQLite will parse. The remaining two are not crashes but answers that describe paging the query
did not do.

**THE FIX IS THE QUESTION THIS APPLICATION ALREADY ASKS ELSEWHERE.** `App\Enums\PagedList::SIZE_RULES` and
`::PAGE_RULES` are `['required', 'integer', 'min:1']`, and all nine rule sets ask them. That is not invented here:
`Address\AddressCatalogController` asks `['nullable', 'integer', 'min:1']` for the same field, and the tax module's
V1 controller asks `'nullable|numeric'` for both. The nine were the asymmetry, not the fix.

**NO CEILING, and that is a decision with a reason.** A `max:` on a page size is a product decision about how much
of a list a device may pull in one request, and it would be a new refusal rather than the closing of a crash. Both
apps were read before choosing: every `limit` literal in the customer app's `lib/` is 10, 20, 24, 30 or 100 and
every one in the seller app's is 1, 10, 20, 25, 30 or 50; every `offset` literal in either app, all 258 of them, is
`1`. Three figures that looked smaller were read and are not requests: two debug `print`/`log` strings
(`"===limit=1234=>"`, `"===limit=45678=>"`) and a `const double limit = 0.5` in an onboarding animation. `integer|min:1` refuses nothing either app sends today -- `min:1` on the
page is exactly where both apps start -- and a ceiling of, say, 100 would refuse a screen that is shipped. There is
a test asserting no rule in either set starts with `max:`, so adding one is a deliberate act and not a drift.

`required` is untouched: a list asked for with no paging at all was refused before and still is, and there is a
test for that too.

**WHAT IS DRIVEN AND WHAT IS ASKED.** The two customer v1 lists are driven as real requests through the `api`
guard, for each of the five inputs above and for the four paging pairs the apps really send, and the answer's own
`limit` and `offset` keys are read back. The other seven rule sets are the same two fields asked through the same
two constants; they are covered the way their routes can be without seven guards' worth of fixture: the constants
are put to a real `Validator`, and all nine call sites are read to confirm each names the constant and no longer
holds the old sentence. A tenth test sweeps `app/` and `Modules/` for `'limit' => 'required'` and
`'offset' => 'required'` and must find none -- excluding the one file that records the old sentence in its own
documentation, `app/Enums/PagedList.php`, because reading a tool's documentation as a call site would make the
sweep report the fix.

**TEETH.** `tests/Feature/Api/APageOfAListIsAskedForInNumbersTest` is 19 tests, 109 assertions, green. On the tree
before the fix (the nine rule sets as they were) **12 of the 19 were red**. Taking `integer` out of both constants
gives 12 failures; taking `min:1` out instead gives 8. Both halves are load-bearing and each was measured on its
own.

**VERIFIED.** Every directory this pass touches or could touch was run together after the change:
`tests/Feature/Api tests/Feature/CustomerApi tests/Feature/Security tests/Feature/Fulfillment tests/Unit/Ci
tests/Unit/Architecture` is **7,525 tests, 103,898 assertions, green** (8 PHPUnit deprecations, 219 skipped), with no
failures and no errors. `tests/Feature/Api` is already named in `scripts/ci/gate-chunks.txt`, in the real-engine
matrix group and in the strict-mode cell, so nothing in CI or in the chunked gate changes for it.

## Round 19, fifty-fifth pass -- the unbounded-figure family, netted and accounted for

Four passes in a row have been one shape: a figure a customer or a seller posts, written into a money or quantity
column with nothing asked of it. The coupon's four figures, the courier's delivery charge, the ten delivery-cost
screens, the wallet bonus cap. Each was found by reading, and reading does not scale to the next one.

`docs/gcc/tools/which_figures_are_asked_for_without_a_bound.php` is the net. It walks `app/` and `Modules/`, reads
every validation rule line, and reports a field whose NAME says it holds a figure -- amount, cost, price, qty,
quantity, charge, discount, commission, duration, rate, limit, fee, tax -- and whose rule asks none of `numeric`,
`integer`, `min:`, `max:`, `between:` or a named rule set. **32 hits**, and the point of this pass is that all 32
are now read, not counted.

**THREE THINGS THE FIRST VERSION GOT WRONG**, each found by reading its own output rather than trusting it:

 1. A container field was reported while its own members were bounded. `'cost' => 'required|array'` with
    `'cost.*' => CategoryShippingCost::COST_RULES` beneath it is bounded; the net now skips a field when `field.*`
    is bounded in the same file.
 2. A rule line whose value is a named rule set was not recognised as a rule line at all -- no `required`, no
    quoted string, no array -- so `'cost.*' => CategoryShippingCost::COST_RULES` was invisible and `cost` and
    `multiply_qty` were both reported as unbounded. A line matching `/^[A-Za-z_\\]+::[A-Z0-9_]*RULES$/` is now a
    bound.
 3. One field asked for twice in a file was two hits. Collapsed to one per file and field.

**THE REGISTER.** `tests/Unit/Ci/EveryUnboundedFigureIsAccountedForTest` holds all 32 as `path => field => reason`
and fails when the tool's answer and the register disagree in either direction -- a new unbounded figure, or a
register entry whose file has gone. The 32 fall into three groups:

 - **22 the name matched and the value is not a figure.** `discount_type` and `refund_status` are words.
   `refund_request_id` is an id. `tax_ids` is a list of ids and `tax_identification_number` is a registration
   number. `duration` on a shipping method is free text -- the admin form's input is `type="text"` and the value is
   shown back verbatim -- and `vacation_duration_type` is a radio word.
 - **7 real figures, bounded where the tool cannot look.** `CartManager::update_cart_qty` checks the figure in the
   handler. `ProductBarcodeSheetService::isAllowedQuantity()` is
   `filter_var(FILTER_VALIDATE_INT, min_range 1, max_range MOST_LABELS)`, a harder bound than a rule.
   The top-up amount is held between `minimum_add_fund_amount` and `maximum_add_fund_amount` by the settings check.
   `ClearanceSaleSetupRequest` bounds its date range in its own `withValidator`. The tax module declares two fields
   its handler never reads.
 - **3 asked for and never stored.** Both order panels' `order_due_amount` is only ever compared with the order's
   own `edit_due_amount` and refused when they differ; nothing is written from it. The website's refund `amount` is
   the same: the figure stored is `OrderManager::getRefundDetailsForSingleOrderDetails(...)['total_refundable_amount']`.

**TEETH.** The guard is 5 tests, 39 assertions, green. Two of them are calibration, not assertion: one plants
`'commission_amount' => 'required'` in a sandbox tree and fails unless the net finds it; the other plants a file
whose figures are bounded three ways -- its own rules, a bounded `cost.*`, and `PagedList::SIZE_RULES` -- and fails
if the net reports any of them. So the net is shown to catch a real one and to leave a bounded one alone, on this
run, rather than asserted to.

A reason must be longer than thirty characters, which is not a style rule: three entries said only "as above" and
one said "free text the customer types", and a register of shorthand is a register nobody can check. All four were
rewritten to stand on their own.

**VERIFIED.** `tests/Unit/Ci` is 359 tests, 73,549 assertions, green. The one failure on the way was
`MigrationRegisterIsCompleteTest`: the register's last column counts the test files that exercise each migration,
so a new test file moves a count (639 to 640 for `widen_orders_transaction_ref`). Rebuilt with
`php docs/gcc/tools/build_migration_register.php`, which is the same correction task #95 made.

## Round 19, fifty-sixth pass -- a refund request's status is one of four words

`refund_requests.status` holds one of four words. Both panels have asked for exactly those four since the approval
counts were added in 2024 -- `Admin\RefundStatusRequest` and `Vendor\RefundStatusRequest` each spelled
`in:pending,approved,rejected,refunded` -- and the vendor panel then indexes a four-key `$statusMapping` with the
word, so a fifth word would be an undefined array key there. The two routes the seller app calls,
`RestAPI/v2/seller/RefundController::refund_status_update` and its v3 twin, asked `'refund_status' => 'required'`
and nothing else.

**MEASURED** by driving the v3 route as a seller whose order the refund belongs to, with `refund_status=banana`:

    http 200  {"message":"refund status updated successfully!"}
      refund_requests.status        = 'banana'
      refund_requests.change_by     = 'seller'
      order_details.refund_request  = 1
      refund_statuses               = 1 row, status 'banana'

Four things in that reading, not one. The request's own status becomes a word nothing in the shop understands. The
LINE it is about keeps the number it had -- none of the handler's three `== 'pending'|'approved'|'rejected'`
branches matched -- so the request says one thing and the line says another, and the customer app reads the line.
A trail row is written carrying the same word. And `change_by` becomes `seller`, which is what both panels and both
routes read to decide whether the decision may still be changed, so the refund is pinned there.

There is a fifth cost in the panel. `resources/views/admin-views/refund/list.blade.php:21` builds its tabs from
`['pending', 'approved', 'refunded', 'rejected']` and the route is `list/{status}`, so a refund holding a fifth word
appears under no tab and no operator can reach it again.

**THE FIX.** `RefundRequest::STATUSES` names the four on the model that owns the column, and all four writers ask
it: the two API routes now bound the word, and the two panels' FormRequests ask the list rather than repeat it. No
vocabulary changed anywhere -- the same four words are accepted and refused as before, by four places instead of two.

**TEETH.** `tests/Feature/Fulfillment/ARefundRequestsStatusIsOneOfTheFourTest` is 16 tests, 91 assertions, green.
On the tree before the fix **13 of the 16 were red**: 11 failures where the word was accepted, and 2 errors because
`RefundRequest::STATUSES` did not exist. Taking the bound off the two API routes again, with the panels left alone,
gives 10 failures. One test reads the admin list's tab array out of the blade and fails unless it is exactly the
four, in either direction -- so the screen's tabs and the column's vocabulary cannot drift apart.

**TWO GAPS FOUND AND DELIBERATELY NOT CLOSED HERE.** Neither API route has the `'refunded' => 4` branch both panels
have (`Vendor\RefundController` maps `['pending' => 1, 'approved' => 2, 'rejected' => 3, 'refunded' => 4]`), so a
seller marking a line refunded through the app leaves `order_details.refund_request` where it was. And neither route
returns the loyalty points the vendor panel returns on that same word. These are one decision -- what a seller
marking a line refunded must do -- and the second half of it is a money write. Bounding the word does not depend on
settling them, and settling them in the same pass would mix a validation change with a ledger change. They are
named here so the next pass can take them whole.

**VERIFIED.** Every directory that uses the fixture this pass changed, or decides a refund, was run together after
the change: `tests/Feature/Fulfillment tests/Feature/Referral tests/Feature/Money tests/Feature/Concurrency
tests/Feature/Loyalty tests/Feature/Wallet tests/Feature/Refund tests/Support` is **3,023 tests, 56,190 assertions,
green** (8 PHPUnit deprecations, 210 skipped), 8m57s. The two refund tables and the `order_details.refund_request`
column are opt-in, so the eleven other tests that use `BuildsReferralRewardWorld` pay nothing for them and none of
them moved. `tests/Feature/Fulfillment` is long declared in the chunk list, the real-engine matrix group and the
strict-mode cell, so nothing in CI changes. The migration register needed no rebuild: its counts did not move.

## Round 19, fifty-seventh pass -- a word one side bounds alone, netted

The sibling net to the fifty-fifth pass's. A figure is unbounded when nothing says what it may hold; a WORD is
unbounded when one place in the tree spells out the vocabulary and another place writing the same column does not.
That asymmetry is the evidence: the application itself already says what the column may hold.

`docs/gcc/tools/which_words_one_side_bounds_alone.php` pairs rule lines by field name and reports a field asked for
with `in:`, `Rule::in` or `Rule::enum` in one place and with no more than `required`/`nullable`/`sometimes` (plus
`string`, `min:`, `max:`) in another. It answers **9 fields, 14 open hits**, every one read.

It found the refund-status defect of the pass before this one on its own, as a check that the net sees what reading
saw. And it has already shown the opposite: with `refund_status` bounded, the net stopped reporting it, which is why
`tests/Unit/Ci/EveryUnboundedFigureIsAccountedForTest` went red on this same head -- its register still carried the
two entries. Two entries retired. A register that fails when a defect is FIXED is the half that makes it a test
rather than a document.

**ONE REFINEMENT, AND IT IS LOAD-BEARING.** A FormRequest often asks `required` in `rules()` and the vocabulary in
its `after()` validator: `Admin\SMSModuleUpdateRequest` does exactly that for `gateway`. A file that bounds a field
anywhere is therefore not reported as open on it. Measured: without that rule the net reports 10 fields instead of 9,
and the guard fails twice -- on the real tree and on the sandbox pair that plants the shape.

**TWO REGISTERS, NOT ONE.** `ACCOUNTED_FOR` holds the 11 where the open side is right. `STILL_A_DEFECT` holds the 3
where it is wrong, each naming what is wrong. Their union must be exactly the net's answer, and no field may be in
both -- a field that is both excused and a defect says nothing. The split exists so that filing a hit cannot retire
it: the three in `STILL_A_DEFECT` are the next three passes, and each entry comes out only when its defect is closed.

The 11 read as right: the automation rule's `action` (the plugin registry refuses an unknown one three lines later,
as a validation error); the Odoo reconciliation `channel` and mapping `sales_channel` and outbox `reason` (a filter
over postings already written, a code kept for the remote ledger, and a 500-character note); both halves of the
seller verification screen's `document_type` (an `<input list>` datalist, not a select, because the documents a
market requires differ per market); DeliverySyria's `platform` (the courier's own identifier, beside three more of
its kind); the return's own `reason` on `return_authorizations`, which is not `stock_movements.reason`; the login
setup's `type` (the handler's own `if` is the bound, so an unknown word writes nothing); `AnalyticsRequest`'s `type`
(the rule never runs -- nothing in the three repositories references that class, so it is dead code and a candidate
for deletion rather than a bound); and the support ticket's `type` (a category word branched on nowhere).

The 3 read as wrong, and each is now a task of its own: the payment-method form's `gateway`, where the 36-name
`Rule::in` is a bare array element bounding an attribute named `0`; the clearance setup's `discount_type`, where an
unknown word makes two readers of the column disagree and skips the guard that stops a negative selling price; and
the admin stock-adjustment `reason`, whose own form is a closed select over the seven the writer does not ask for.

**TEETH.** `tests/Unit/Ci/EveryUnboundedWordIsAccountedForTest` is 6 tests, 22 assertions, green. Two are
calibration: one plants a bounded rule set and an open one for the same field in a sandbox tree and fails unless the
net reports exactly the open one; the other plants the two-step FormRequest shape and fails if the net reports it.
A reason must be longer than sixty characters here, twice the figures register's floor, because a word hit is a PAIR
and a reason has to say something about both sides of it.

**VERIFIED.** `tests/Unit/Ci` is 365 tests, 73,569 assertions, green.

## Round 19, fifty-eighth pass -- a stock adjustment's reason is one of the seven

`Admin\Marketplace\InventoryAdjustmentController::adjust()` asked `'reason' => 'required|string|max:60'` and wrote the answer
straight into `stock_movements.reason`. Its own screen cannot send a wrong word: `index()` hands the blade
`StockMovement::REASONS` and the form is a closed `<select name="reason">` over exactly those seven. A plain POST wrote `banana`,
`Damage`, `damage ` with a trailing space, `damage_in_transit`, or a movement TYPE such as `adjustment`.

The seller app's twin over the same column -- `RestAPI/v3/seller/SellerInventoryController::adjustStock()` -- has asked `in:` over
`StockMovement::REASONS` since it was written. One writer bounded, one open: the third of the three hits
`which_words_one_side_bounds_alone.php` reported, and the asymmetry it is built to find.

**What it cost, measured and not more.** Not a crash and not money. The column is free text in the database, and this screen's own
filter is over the movement TYPE, not the reason, so an unknown word is hidden from nobody. What it cost is that
`stock_movements.reason` stopped being a vocabulary -- the seven words the reports group by, and the seven the seller app may send
-- and became whatever a caller typed. That is the column's whole value. (An earlier draft of this pass claimed the word would be
hidden from a filter. Reading the blade showed there is no reason filter on that screen; the claim was wrong and is not made.)

**The fix**, one line, in the place the twin refuses:

```php
'reason' => 'required|string|in:' . implode(',', StockMovement::REASONS),
```

Spelled as the twin spells it -- the string form, not `Rule::in` -- so the two writers of one column read alike, and derived from
the same const the screen's own select is built from, so the bound and the form cannot drift apart.

**Teeth.** `tests/Feature/Inventory/AStockAdjustmentsReasonIsOneOfTheSevenTest`, 9 tests / 39 assertions. Six were red before the
one-line change: the five words of `wordsThatAreNotAReason()` each went through and were written, and the "both writers read
alike" assertion failed. Three stay green either way -- the seven words are still accepted, a legitimate `damage` adjustment still
moves the stock, and the const still holds exactly the seven.

**The register fails both ways, again.** The census reported 14 open hits before this pass and 13 after, so
`EveryUnboundedWordIsAccountedForTest` went red: an entry filed under `STILL_A_DEFECT` that the net no longer reports must have
its entry removed, or the register is a record of a defect that is closed. It is retired with a comment naming what closed it --
the same shape as the figures register going stale after the refund-status pass. Two entries remain in `STILL_A_DEFECT`: the
clearance setup type, and the gateway list that bounds a field named by its position.

**VERIFIED.** `tests/Feature/Inventory` + `tests/Unit/Ci/EveryUnboundedWordIsAccountedForTest` is 69 tests / 408 assertions green.
The stock-movement neighbourhood -- every directory in the tree that names `stock_movements` or `StockMovement` -- is green in two
shards: `Inventory Marketplace Pos SellerV3 StaffScope Unit/SalesChannels Unit/OperationalCosts OperationalCosts` at 2,288 tests /
775,431 assertions, and `Fulfillment Security Concurrency Unit/Fulfillment Unit/Ci` at 7,595 tests / 102,742 assertions. 9,883
tests, no failures. The four non-test gates pass; `documentation-only-change` prints `false`, which is correct for a code change.
Commit `42a6ea64`.

## Round 19, fifty-ninth pass -- a clearance setup's type is one of two words

`stock_clearance_setups.discount_type` decides which branch every reader of a clearance row takes, and the three readers asked
three different questions of it:

| reader | question | what a third word means to it |
| --- | --- | --- |
| `StockClearanceProductService::checkConditions/checkAddConditions` | `$config->discount_type != 'flat'` | product-wise: an amount is required per product |
| `Admin/Vendor ClearanceSaleController::store` (the add path) | `$clearanceConfig->discount_type == 'flat'` | product-wise: the posted per-product type and amount are stored verbatim |
| `ProductService::validateStockClearanceProductDiscount` | `$...->setup->discount_type == 'product_wise'` | flat: **the guard is skipped** |

Both panels' own form is a closed pair of radios over `flat` and `product_wise`, and the seller app sends those same two words
from its own radio pair. But `ClearanceSaleSetupRequest` asked `'discount_type' => 'required'` and nothing more, and the seller
API's `updateConfigData(Request $request)` validated **nothing at all** -- no validator, no FormRequest. So a plain POST wrote a
third word.

**What that costs.** The add path stores the posted per-product type and amount verbatim, and `checkAddConditions` accepts an
amount up to the product's price. Later the product's price falls below the stored amount. Activation calls the guard, the guard
asks `== 'product_wise'`, gets false, and lets the row through. `getProductPriceByType(type: 'discounted_unit_price')` is
`unit_price - discount_amount` with no clamp anywhere, so the product has a negative selling price -- the hole `ecd2a04b` closed
on the write side, reachable again through the read side. The activation guard exists precisely because a price can move after
the row was written; naming one word rather than asking the question its own write side asks is what made it skippable.

**The fix.** `StockClearanceSetup::DISCOUNT_TYPES` is the vocabulary, and it is asked at all three writers -- including the
seller API route, which had asked for nothing. The guard now asks `!= 'flat'`, the same way `StockClearanceProductService` asks
it, so the two agree by construction whatever the column holds and a third word can never again mean two things at once.

**Read, and NOT a defect, so not changed.** An unknown PER-PRODUCT `discount_type` is not a second negative price:
`getProductPriceByType`'s `discounted_amount` branch initialises `$discountAmount = 0` and sets it only for `percentage` or
`flat`, so a third word there discounts nothing. This was checked before being claimed.

**Still open, named rather than mixed in.** The seller API's `updateConfigData` validates nothing besides the word this pass
bounds -- not the amount, the duration or the active time -- and `ClearanceSaleService::getConfigData()` reads
`$request['discount_amount']` with no `??`, so a call omitting it writes null into the setup. That is a wider gap than this pass,
and bounding one word is not a licence to claim the route is checked.

**Teeth.** `tests/Feature/Catalog/AClearanceSetupTypeIsOneOfTheTwoTest`, 19 cases, **14 red before the change**: the five words
each panel's form accepted, the same five at the seller API, both activation-guard cases under a third word, and the two source
assertions that the two readers now ask alike. The five green either way are the two real words, `required` itself, an amount
within the price, and a flat setup whose per-product rows carry a percentage.

**Both registers moved, and one of them was wrong.** The word census fell from 13 open hits to 12, so this file's entry came out
of `EveryUnboundedWordIsAccountedForTest`'s `STILL_A_DEFECT` -- one left there, the gateway list. The FIGURES register went red
too, and its entry for the same field read "the words `amount` and `percentage`, not a figure". That reason was not merely stale,
it was **wrong**: this column holds `flat` and `product_wise`; `amount` and `percentage` are the coupon requests' vocabulary. The
entry is retired with that correction written down rather than quietly deleted, because an excuse that describes the wrong column
is how a register stops being evidence.

**VERIFIED.** `tests/Feature/Catalog tests/Feature/Marketplace tests/Feature/SellerV3` is 984 tests / 3,025 assertions green;
`tests/Unit/Ci` is 365 tests / 73,566 assertions green. The four non-test gates pass.

## Round 19, sixtieth pass -- a rule that bounds a field named by its position

`PaymentMethodUpdateRequest::rules()` listed 36 payment-gateway names in a `Rule::in(...)` written on a line of its own, directly
under `'gateway' => 'required'`:

```php
$validationRules = [
    'gateway' => 'required',
    Rule::in(['ssl_commerz', 'sixcash', ... 'momo']),   // no `=>` of its own
    'mode' => 'required|in:live,test',
];
```

With no key of its own that entry takes the array's next integer key, so the list became the rule set of an attribute named `0`
-- and no request carries a field called `0`. Measured: the array's keys were `['gateway', 0, 'mode']`. The list refused nothing
for the life of the file, while reading as if it bounded the field above it. Nothing complains: the array is valid, the rule set
is valid, and the attribute never arrives. That is why this family is **netted rather than looked for**.

**The literal could not have been attached as it stood.** It was typed out rather than read, and had fallen four gateways behind
the list the screen reads: `mtn_cash` -- which has its own validation branch in this very file, its own controller, its own
`mtn_cash_transactions`/`mtn_cash_terminals` tables and its own card on the screen -- plus `cashfree`, `instamojo` and
`phonepe`. Attaching it verbatim would have made each of them unconfigurable, which is a worse defect than the dead rule.
`GlobalConstant::configurablePaymentGateways()` therefore DERIVES the vocabulary from `GATEWAYS_PAYMENT_METHODS`, the list the
screen itself reads, plus `PAYMENT_CONFIG_KEYS_THAT_ARE_NOT_GATEWAYS` -- the two keys the literal carried beyond any gateway
list, `cash_after_service` and `digital_payment`, each of which has a branch in this file. Nothing in the repository reads a
`payment_config` row under either name, so they are kept rather than quietly dropped: the point of the bound is to refuse a word
nothing handles, not to withdraw one that is handled.

**The second half is what makes the bound reachable, and it was not in the original plan for this pass.**
`getAdditionalDataRules()` opened by reading the gateway's stored row and indexing it unconditionally, to compute
`$gatewayImgPath` and `$isFileExist` -- two locals that nothing afterwards reads. With no row for the posted gateway that index
is a warning, which Laravel raises as an ErrorException, so a save naming an unknown gateway answered a **500 from inside
`rules()`, before any rule could refuse it**. This was found by the test erroring rather than failing, and it corrects what this
pass was going to claim: the screen was not an open door that wrote a row under any word, it was a 500. The dead block is gone;
with it goes the only reader of that row, and so the injected `SettingRepositoryInterface`, its property and its constructor
override. The refusal now reaches the admin instead of an error page.

**The third census.** `docs/gcc/tools/which_rules_bound_a_field_by_its_position.php` reads `app/` and `Modules/`, tracking
bracket depth with quoted strings removed so that the elements of a per-field rule list -- the commonest shape in the tree -- are
never reported. Over the whole tree it now reports ONE file: `PasswordPolicy`, where positional keys are the point, since its
`rules()` returns a rule LIST for one field (`@return array<int, string>`, spread by callers as `'password' => ...->rules()`).
`tests/Unit/Ci/NoRuleBoundsAFieldByItsPositionTest` is the register that reads it, failing in both directions, with
`STILL_A_DEFECT` empty -- the claim that every instance in the tree is now either fixed or excused. Its two calibrations plant a
detached `Rule::in` (must be reported) and a per-field list spread over lines (must not).

**Teeth.** Of the 20 cases across `tests/Feature/Payments/APaymentGatewayIsOneTheScreenConfiguresTest` and the register, **14
were red before this change** -- 11 as errors, which is the 500 inside `rules()`, and 3 as failures, which is the dead rule and
the census.

**Left alone and named rather than mixed in.** `rules()` WRITES for one gateway: the `paymob_accept` branch calls
`Setting::updateOrCreate` when neither a supported country nor a secret key was posted. A validator that writes a row is its own
question, and the test declares `addon_settings` so that asking the rule set about that gateway does not fall over.

**This closes the third and last hit of the word census's `STILL_A_DEFECT`.** The register that opened at three open defects in
the fifty-seventh pass is now empty of them.

**VERIFIED.** `tests/Feature/Payments tests/Feature/Payment tests/Feature/MyFatoorah tests/Feature/Marketplace
tests/Feature/Marketing` is 1,291 tests / 6,795 assertions green; `tests/Unit/Ci` is 372 tests / 73,576 assertions green. The
four non-test gates pass. `docs/gcc/MIGRATION_REGISTER.md` was rebuilt, because its last column counts the test files
exercising each migration and the two new test files moved one count -- the same correction task #95 made.

**One process note, against myself.** This pass's EXECUTION_STATE text was appended while `tests/Unit/Ci` was still running in
the background, and three of its tests read this file. That run's result was therefore not evidence for this file's state, and
`tests/Unit/Ci` was re-run from a quiet tree afterwards: the 372/73,576 above is that clean run. The rule -- write nothing a
running test reads -- exists because a green run over a tree that changed underneath it proves nothing, and noting the slip is
cheaper than letting the number stand unqualified.

## Round 19, sixty-first pass -- the whole-suite gate, and the one red it found in my own fixture

The sixty passes above are the code. This pass is the testing the standing instruction asks for once they are
done: `scripts/ci/gate-in-chunks.sh` over the whole suite on head `cce45149`, the ten chunks of
`scripts/ci/gate-chunks.txt`, SQLite as `phpunit.xml` pins it, 3600s a chunk, 1h53m end to end.

| chunk | verdict | tests | assertions | failures | errors | skipped | s |
|---|---|---|---|---|---|---|---|
| `unit` | **FAIL** | 3,348 | 829,391 | 1 | 0 | 151 | 267 |
| `storefront` | PASS | 6,010 | 35,607 | 0 | 0 | 4 | 1,933 |
| `security` | PASS | 4,854 | 19,369 | 0 | 0 | 17 | 1,013 |
| `sales-channels` | PASS | 2,198 | 25,657 | 0 | 0 | 4 | 1,268 |
| `fulfillment-platform-admin` | PASS | 2,949 | 37,595 | 0 | 0 | 66 | 574 |
| `address-staff-scope` | PASS | 2,197 | 27,372 | 0 | 0 | 13 | 696 |
| `catalogue-and-costs` | PASS | 1,119 | 4,881 | 0 | 0 | 5 | 235 |
| `money-ledgers` | PASS | 1,370 | 48,630 | 0 | 0 | 158 | 196 |
| `payments-and-marketplace` | PASS | 1,291 | 6,795 | 0 | 0 | 0 | 175 |
| `checkout-and-the-rest` | PASS | 1,628 | 8,258 | 0 | 0 | 37 | 426 |
| **total** | | **26,964** | **1,043,555** | **1** | **0** | **455** | **6,783** |

**The one failure was not in the application and not in the sixty passes' work. It was in a FIXTURE I wrote:**

```
Tests\Unit\Architecture\HarnessMoneyColumnsMatchProductionTest
 - tests/Support/BuildsReferralRewardWorld.php:173 declares refund_requests.amount decimal(21,12);
   production has decimal(40,20) at 2026_05_07_000001_update_all_decimal_columns_to_40_20.php:78
```

`createRefundTables()` is mine, added in the fifty-sixth pass, and I copied the width from
`2026_01_22_164519_update_refund_requests_amount_column.php:15` -- the column as it stood BEFORE the decimal
sweep. The other forty decimals in that file were already `40, 20`; this was the only narrow one. Widened in
`d311c3db`. The guard offers two ways out and only one of them is honest here: declaring an earlier state
deliberately, in a comment, would have been a claim about these suites that is not true -- nothing in them is
about the pre-sweep schema. The figure was a mistake, not a choice.

**Why the guard reads the fixtures' text instead of trusting a green run.** Under `phpunit.xml` the width made
no difference whatsoever: `SQLiteGrammar::typeDecimal()` (vendor, line 849) returns `numeric` for every
precision, so `decimal(21,12)` and `decimal(40,20)` are the same column on SQLite and every row behaved alike.
It is `phpunit.mysql.xml`, and CI's MySQL and MariaDB jobs, where a 21,12 column refuses figures production
accepts -- so a test of that column would have been measuring a column that does not exist, and no amount of
green SQLite would ever have said so. That is the entire argument for the guard, demonstrated on its author.

**Edited while the gate was still running, and that was checked rather than assumed.** The rule this round has
kept -- write nothing a running test reads -- was not broken, and the reason is measurable, not hopeful: every
reader of a fixture's SOURCE TEXT lives in `tests/Unit/Architecture`, which is inside the chunk that had
already finished; the nine chunks still to come match `tests/Support` only in
`View::getFinder()->prependLocation()` paths, which is a view directory and not a fixture read; and the runtime
effect on SQLite is nil. So no chunk had its tree changed underneath it. Even so, the commit could honestly
speak for one chunk only, and `unit` was re-run alone on `d311c3db` afterwards: **PASS, 3,348 tests, 829,391
assertions, 0 failures, 0 errors, 151 skipped, 229s.** So the suite is green on `d311c3db` in all ten chunks: nine
from the gate itself and `unit` from a tree nothing was changing underneath it.

**The lone `PHPUnit Deprecations: 1` is repo-wide and predates this round.** `--display-deprecations` does not
itemize it; `--display-phpunit-deprecations` does: *"Your XML configuration validates against a deprecated
schema. Migrate your XML configuration using --migrate-configuration!"* -- one notice about `phpunit.xml`
itself, not a test. Deliberately not migrated here: that rewrites harness configuration for all 26,964 tests
at once, which is its own change with its own gate, not a footnote to a verification run.

**What the 455 skips are, since a skip can hide a hole.** Every one carries a reason, and all 455 were read
and bucketed rather than counted: **327** need a real MySQL or MariaDB (`SQLite in memory is private to one
process`, no `information_schema`, no row locks, no `YEAR()`/`MONTH()`, no declared column length, no
executable comments -- the engines' own jobs run these); **120** are the migration up/down pairs that
`changed nothing on a database built from the migrations alone, so running it twice proves nothing`; **6**
need something this checkout has not got (`installation/backup/database.sql`, the generated-column engines,
a `customer_market_wallet_accounts` table); **1** is strict-mode-only; **1** cannot run as root. 65 distinct
reasons, no bare `markTestSkipped()` among them. Not one skip in this run is new, and not one is a test that
used to run.

## Round 19, sixty-second pass -- re-reading the two registers' own excuses against source

The two censuses were green, and a green register is the one place a defect can still hide: the tool reports
a field, a reason says why that is acceptable, and nobody checks the reason again. So the reasons were read
against source rather than trusted. Eight were checked. Five held exactly. Three named real work, and all
three are closed here.

**The reason that was right, and whose honest answer was deletion.** `AnalyticsRequest`'s entry said "the
rule never runs: nothing in the three repositories references it". Correct, and checked again: `grep` over
all three finds the class declaration and nothing else. The screen it was named for exists and is already
right -- `analytics-update` goes to `BusinessSettingsController::updateAnalytics(Request)`, which opens with
an `in_array` over its eight script types and refuses with `Update_failed` before writing. The two were not
even the same shape: `rules()` asked for `type` and `value`; the live screen posts `type`, `script_id` and
`is_active`. Giving the dead rule set a vocabulary would have been a bound that cannot refuse anything --
the same emptiness as the positional rule of `cce45149`, reached from the other end. Deleted (`71d278bd`),
and the census entry with it.

**The reason that described the smaller of two defects.** `LoginSetupRequest => type` was excused with "the
handler is the bound ... so an unknown word writes nothing. It also says nothing, which is a wart and not a
data defect." Both sentences are true. What neither says is that the handler's fall-through is a bare
`return back()`: no success toast, no failure toast, the same page returned unchanged, so the admin cannot
tell whether the login URL moved. `type` now asks for the two keys the screen's own hidden fields send, and
the handler's re-asking `if` is gone with its vocabulary.

Reading that handler also turned up a lockout the register was never looking at. `url` was `required` and
nothing more, while the route serving the page is `Route::get('{loginUrl}')` under the `login` prefix -- ONE
segment. `admin/panel` stored happily and then matched no route at all: `login/admin/panel` is a 404,
`LoginController::index()` is never reached, and the admin login page could not be opened from the
application again. The rule now asks for a segment with no slash, backslash or whitespace, and the test
measures the route rather than asserting the claim. Said plainly in the commit and in the data provider: the
two whitespace cases DID work through percent-encoding and are refused deliberately, because a trailing
space is invisible on the screen that shows the value back. That is a narrowing, not only a fix (`e5e0b4be`).

**The reason that was half a check.** `Customer/PaymentController => amount` was excused with "refused
unless it is between the minimum_add_fund_amount and maximum_add_fund_amount settings". The range half is
true, and it is exactly why the hole was invisible. The rule was `required` with no `numeric`, and nothing
below the validator asks again: `Convert::usdPaymentModule` -> `WhatAPaymentIsWorth::storedUnitsFor` ends in
`floatval()`, which READS rather than refuses. Measured: `"1,000"` is `1.0`. A customer who writes a
thousand the way people write it had a top-up started for one, and the range check could not see it, because
1 is inside any sane range. In a shop whose customer-settings screen has never been saved both settings are
absent, `?? 0` makes the range `0..0`, and `0 >= 0 && 0 <= 0` let a word -- read as 0.0 -- start a top-up for
nothing. `required|numeric|min:0.01` now, which is how `SellerPayoutController` and
`DeliveryManCashCollectController` ask (`fdc436ce`). The conversion is deliberately unchanged: it converts by
design, and the validator is where a figure a customer typed belongs. Teeth checked by reverting the rule --
9 of the 19 tests fail or error without it, four of them because the old code walked on into the gateway path
with the mis-read figure.

**The five reasons that held, so a later pass does not re-read them.** `SellerAutomationRuleService => action`
(the registry IS the bound: `$this->registry->action(...)` then `if (!$trigger || !$action) throw
ValidationException`). `Web/UserProfileController => amount` (posted, required, read by nothing: the stored
figure is `getRefundDetailsForSingleOrderDetails(...)['total_refundable_amount']`, so a customer cannot name
their own refund). `Admin/Order/OrderController => order_due_amount` and its vendor twin (compared with
`$order['edit_due_amount']`, refused when unequal, written nowhere). And the RANGE half of the top-up, which
is what sent the reading half to the top of this pass.

**Two threads pulled and closed as no defect, written down because a thread that ends in nothing is worth
the same as one that ends in a fix.** The duplicate-figure net's top pair,
`Admin/POS/POSOrderController::calculateCartItemsData` and `Admin/POS/CartController::calculateCartItemsData`
at 279 shared runs, is an exact twin: diffed body against body, 67 lines each, and the only difference is the
ORDER of five keys in the returned array. So there is no figure computed two ways -- it is duplicated money
code, a maintenance hazard and not a defect today, and collapsing two POS controllers is a refactor that
closes no named gap. And the asymmetry net's `Order/OrderController::orderReturnAmountToCustomer` and
`::orderDueAmountSwitchToCOD`, reported as `right only: Order_not_found`, are a ROLE difference and not the
family of `#160`: both admin handlers validate `exists:orders,id`, which queries the table, and the two global
scopes on `Order` are both inert for an admin POST write (`SellerMarketOrderScope` acts only for a bound
vendor-panel request; `StaffCountryOrderScope` narrows only the subjects `StaffPromotionRoutes::subjectsOf()`
returns, which is a `list:orders` rule, and a write action is not a list). The vendor twin needs its
`if (!$order)` because ITS lookup adds `seller_id` and `seller_is`, which can miss for an id that exists.

**Noted, not done, and why.** Only `resources/lang/en/validation.php` exists, so Laravel's default `in`,
`numeric`, `min` and `regex` text is English for readers of the other six locales -- the pass's three new
rules take those defaults deliberately, to read like their siblings and to add no new word, and the gap is
the codebase-wide one of `#155` rather than these screens' to close.

## Round 19, sixty-third pass -- the `refunded` word settles the line, and gives the points back

`a1353364`. `#169` bounded the two seller-API refund routes to the four words both panels have always asked
for. This pass closes what each word then DOES, on the two surfaces where two of the four did nothing -- the
pair the earlier pass wrote down as "one decision of their own and not a bound", and named in
`ARefundRequestsStatusIsOneOfTheFourTest`'s docblock as deliberately left open. That docblock now points at
this commit instead.

**Re-measured before anything was written, because the earlier pass named both from a reading.** Both held.
Driving all four surfaces against one fixture: a seller marking a line `refunded` through
`RestAPI/v2/seller/RefundController` or `RestAPI/v3/seller/RefundController` left `order_details.refund_request`
at `2`, which is *approved* -- so the request said one thing and the line the customer app reads said another,
permanently, because `change_by` is then `seller` and every surface refuses to change a decision a seller made.
And no `loyalty_point_transactions` row was written, so points the shop credited on an order it has now
refunded stayed spent against the customer. Both panels have `'refunded' => 4` in `$statusMapping` and both
debit the points on that same word.

**A third thing the thread did not name, which reading the four surfaces side by side found.** Both routes
JUDGED the seller's request against a figure RECOMPUTED from today's `loyalty_point_item_purchase_point` --
`CustomerManager::countLoyaltyPointForAmount($refund->amount)` -- where both panels read the grant ON RECORD
in `order_details_rewards`. The two agree only while that setting has never moved; after it moves, the refusal
fires on the wrong number, and a debit built on it would take back a number the shop never credited. This is
the substantive half of the pass: the first two are a missing branch, this one is the wrong figure.

**What the code does now.** `TheOrdersLoyaltyReward` already owns that table, so the read went there rather
than into two controllers: `rowForOrderLine()`, because a refund works per LINE (`refund_requests.order_details_id`)
while the existing `rowFor()` asks by `order_id`, which is the grain a DELIVERY credit works at -- reusing
`rowFor()` would have answered the first line's grant for every line of a multi-line order, which is worse
than the defect. Both routes now read the recorded grant, refuse on `refunded` as well as `approved` when the
customer no longer holds the points, write `refund_request = 4` on that word, and post the debit through the
one locked writer with `LedgerActor::Seller`, exactly as `Vendor\RefundController` does.

**Teeth, measured.** Reverting only the two controllers and keeping the new test turns 15 of its 18 red.
`tests/Feature/Refund/TheRefundedWordSettlesTheLineAndItsPointsTest` -- 18 tests, 65 assertions.

**Two fixture-fidelity gaps fixed on the way, the same family as `d311c3db` and `#174`.**
`order_details_rewards` in `BuildsReferralRewardWorld` was missing production's NOT NULL `order_details_id`
and its `reward_details` column, and had `reward_amount` nullable where `2026_05_07_000001` leaves it NOT NULL
DEFAULT 0; `order_details` was missing `price`, `tax` and `discount`. Tightening the line id to production's
NOT NULL turned four inserts in `ADeliveryEarnsUnderOneRuleTest` red -- they had relied on the laxity, and now
write the line id `OrderManager::getAddOrderRewardDetails()` always writes.

**The family that red exposed, now a task of its own (`#178`) rather than a fix buried here.** Fourteen files
under `tests/` run `Schema::create('order_details_rewards', ...)`, and they declare production's one table FOUR
different ways: `reward_amount` as `decimal(40,20)`, `decimal(18,12)`, `decimal(16,2)` and `decimal(24,6)`,
against production's `decimal(40,20)` NOT NULL DEFAULT 0; `order_details_id` NOT NULL in production, nullable
in six of them and absent altogether from `ReferralRewardCharacterizationTest`'s. Both directions cost
something and they are measured, not supposed: a fixture LAXER than production proves a path on data the live
database would refuse, and a fixture NARROWER than production silently rounds money a test then asserts on.
Three one-off fixes in three commits is the signal for a census, so the task asks for one -- compare every
test `Schema::create` against the create migration plus every later ALTER -- not a fourth one-off.

**The other thread this pass opened and did not close, deliberately** (`#177`):
`RestAPI/v2/seller/RefundController::refundRequestStatusUpdate` never calls `openForApprovedRefund()`, which
the admin panel, the vendor panel and the v3 route all call -- an earlier pass closed exactly that on the other
three. So approving a refund through the live legacy route opens no return and the units never come back into
stock. It is a stock write on a live route and it wants its own driven proof, not a line added to a commit
about points.

**Gates at `a1353364`:** leak-guard clean, arabic-review-guard clean, `resources/lang` untouched,
documentation-only `false`. Suites re-run green after the fixture change: `Feature/Refund` + `Feature/Money`
175, `Feature/Fulfillment` 1,803, `Feature/Loyalty` + `Feature/Referral` 191, `Feature/Wallet` +
`Feature/Concurrency` 891, `Unit/Ci` 372. The migration register was regenerated and did not move.

## Round 19, sixty-fourth pass -- the return an approved refund implies, on four surfaces instead of two

`0b7120a0`, `363ca7ba`. The pass before this one left a thread deliberately open and filed it as a task: the v2 seller route never
called `ReturnLogisticsService::openForApprovedRefund()`. Re-measuring it before writing anything found the task's own description
wrong on one point and the defect wider than it said, so both are recorded here rather than quietly widened.

**The correction.** The task said the admin panel, the vendor panel and the v3 route all open the return. They do not. `grep` over
the whole tree finds exactly two callers, `Vendor/RefundController::updateStatus` and `RestAPI/v3/seller/RefundController`, and the
ADMIN panel has the same gap as v2. That is the worse half of the finding, because the service's own docblock says it was written to
be called "from whichever surface approved it" and describes the desk case in as many words -- "it was in one of them and not the
other, which meant a refund approved at a desk lost the goods and the same refund approved on a phone did not". A helper whose whole
purpose is that four surfaces agree is worse than useless when two call it: a reader of the service believes the loop is closed.

**What it cost, measured before either call was added.** Approving through the admin panel or the v2 route wrote
`refund_requests.status = 'approved'`, moved the line to `refund_request = 2`, and left `return_shipments` EMPTY. With no return
there is nothing for the receipt screen to receive and nothing for `ReturnLogisticsService::receive()` to restock, so the units are
gone from the books: the customer has the money and the stock figure still says the goods were sold. Nothing reopens it either,
because `change_by` is set by then and every surface refuses to re-decide a refund another actor decided.

**Where the two calls went.** Each beside its own twin: the vendor panel's sits right after the status write, so the admin's sits
after `$paid` -- a decision that loses its claim to a concurrent request must open nothing. The admin's passes `byType: 'admin'`,
because `return_shipments.created_by_type` should say who authorised it, and the ORDER's own `seller_id`, which for an in-house order
is the in-house account by the convention every writer of an order in that file follows. Nothing in the service changed.

**The proof.** `AnApprovedRefundOpensItsReturnTest` -- 27 tests, 84 assertions -- drives all four surfaces through their real
controllers and asserts the CONSEQUENCE rather than the call: one return for the refund, naming its order, line, product and whole
quantity, open, marked to restock, carrying the customer's reason. It pins the three things the service already decides and all four
now share (a digital line opens none, approving twice opens one, `rejected` opens none) and that the two new callers never fail the
refund they follow, driven with `return_shipments` absent. Reverting only the two controllers turns 9 of the 27 red.

**A red of my own making, found and fixed in its own commit (`0b7120a0`).** `LedgerWritersAskForAttributionTest` pins which file
passes a ledger origin and of which kind. `a1353364` made the two seller-API refund routes ledger callers, and I committed it
without re-running `Feature/Storefront`, so that register went red on its own terms. Both entries are `refund`, the kind the two
panels and `RefundStatusService` already pass. The register was extended, not relaxed: the assertion still compares the whole map
exactly. Worth writing down as a process fact and not only a fix -- a new ledger caller moves a register two directories away from
the code that changed, and the chunk that holds it was not in the set I ran.

**A probe run and discarded, read-only, with no commit.** The two passes before this one were both "the same decision, different
consequences on different surfaces", so I asked whether that family is mechanical: for each service method one of the four parallel
controller families calls, how many of the four call it? 76 methods came back called by two or three, and the answer is that it is
NOT a usable guard yet, for two measured reasons. Most are structural -- POS, the cart session and the order-edit session exist only
on admin and vendor, and a census that cannot tell "this surface has no such screen" from "this surface forgot the call" reports the
first as the second fifty times over. And its most promising hit was its own blindness: `PayoutService->isInCoolingPeriod` came back
`v2,v3`, which reads like a vendor panel ignoring a cooling period the API enforces, and is not -- the vendor panel calls it twice
through `$this->payouts->`, which the probe's holder test does not match, and `PayoutService::request()` refuses at line 58 on its
own, so the cooling period holds for every surface whatever any controller asks. What would make the family mechanical is a list of
which surfaces offer which screen, which is a bigger piece of work than the two defects it has found; the notes are in the
scratchpad rather than filed as a task.

**Gates at `363ca7ba`:** leak-guard clean, arabic-review-guard clean, `resources/lang` untouched, documentation-only `false`.
Suites green: `Feature/Refund` + `Feature/Marketplace` 365, `Feature/Inventory` 63, `Feature/Storefront` 6,010 (after the register
fix), `Unit/Ci` 372. The migration register was regenerated and did not move.

## Round 19, sixty-fifth pass -- the one fidelity dimension nothing was reading

`d7eb7c8e`. The pass before this one filed a task from three one-off fixture fixes in three commits: fourteen files declare
`order_details_rewards` four different ways, so build a census. The task was wrong about what already exists, I acted on it before
checking, and the correction is the useful half of this pass.

**The mistake, in full.** I started by widening every narrow fixture decimal to `(40,20)` -- 294 declarations across 74 files -- and
only then looked for an existing guard. There are FOUR: `HarnessMoneyColumnsMatchProductionTest` (decimals under `tests/Support`),
`HarnessColumnTypesMatchProductionTest` (other types there), `InlineTablesDoNotDivergeFurtherFromProductionTest` (a per-file ratchet
over the whole tree, 321 divergences) and `HarnessFixturesAgreeWhereProductionIsSilentTest`, all sharing
`Tests\Support\ColumnTypeFidelity` and `Tests\Support\MoneyColumnPrecisionScanner`. The money guard carries a rule my census did not
have -- a NARROWER fixture is allowed when it is exactly a documented earlier state of the column, marked `pre-sweep` -- so my sweep
overrode deliberate choices, including that guard's own negative fixtures. Reverted with `git checkout -- tests/`; nothing was
committed, and the duplicate scanner I had begun was deleted. The project's rule caught it: check for an existing helper before
writing one. The census the task asked for mostly existed; what did not exist was one dimension of it.

**What this commit adds instead.** Nullability -- the dimension none of the four reads, and the one
`order_details_rewards.order_details_id` exposed: a fixture let it be null, production never does, and a test could therefore pass on
a row the live database would refuse to store. `MoneyColumnPrecisionScanner` now carries `nullable` on each declaration it already
reads, by walking the method chain after each column call (`->nullable()` nullable, `->nullable(false)` not, nested argument lists
skipped) and by reading `NOT NULL` out of the raw `ALTER TABLE` literals in `2026_05_07_000001`. `ColumnTypeFidelity` gains
`nullabilityDivergencesIn()` beside `divergencesIn()`, sorting each divergence `laxer` (harness accepts a null production refuses) or
`stricter`. `FixturesKeepProductionsNullabilityTest` is the ratchet, in its siblings' style: 956 divergences today, 708 laxer and 248
stricter, pinned per file across a 201-row census, with floors on how much the scan must still read -- 8,000 readable declarations
(8,367 today), 4,700 comparable (4,936), 1,800 production columns (1,914) -- so a parser that stops reading fails instead of
reporting a clean tree. Both directions are pinned as ceilings and the two add up to the total, so a file cannot trade one for the
other.

**Not a sweep.** No fixture is widened or narrowed in this commit: it is the measurement and the guard. Closing the 956 is its own
increment, file by file, each with that file's own tests re-run on a real engine, exactly as the shared half was closed group by
group.

**Teeth.** Reintroducing the single laxity the sixty-third pass removed -- `order_details_rewards.order_details_id` nullable again --
turns 2 of the 6 red with `tests/Support/BuildsReferralRewardWorld.php: 13 now, 12 allowed`.

**Gates at `d7eb7c8e`:** leak-guard clean, arabic-review-guard clean, `resources/lang` untouched, documentation-only `false`.
`tests/Unit` whole tree green: 3,354 tests, 829,404 assertions, 151 skipped, of which `tests/Unit/Architecture` 468. The migration
register was regenerated and did not move.

## Round 19, sixty-sixth pass -- the money the older seller app never asked about

`ef912f50`, `da99234e`. Two findings on one route, both from the asymmetry net run over a pair of trees it had not been pointed at
before -- `LEFT=app/Http/Controllers/RestAPI/v2/seller RIGHT=app/Http/Controllers/RestAPI/v3/seller`. Both are the same shape as the two
passes before them: the live LEGACY seller route missing a check its own twins apply. Four surfaces decide these things and v2 is the
one that asked nothing.

**The first: a seller could un-pay their own order (`ef912f50`).** `update_payment_status` validated the word, scoped the lookup to the
seller, and then wrote whichever of the two was posted. The vendor panel refuses it with its own sentence and v3 refuses it with
`payment_status == 'paid' && request != 'paid'`; only the ADMIN may, which is a deliberate role difference the forty-fourth pass
already asserted. What it cost was measured by reading the consumers rather than guessed. The customer's digital download is refused
outright unless the order is paid (`RestAPI\v1\OrderController`, `Payment_must_be_confirmed_first`), so the write took away a product
the buyer had paid for and received; and a parcel dispatched to a third-party courier carries
`payment_status === 'paid' ? 0 : order_amount` as the cash to collect, so the same write sends somebody to the door to collect, in
cash, money the buyer paid by card. v3's condition is the one adopted, because it asks about the DIRECTION: an app that re-posts `paid`
is answered as it always was.

**A measured NEGATIVE in the same method, which matters as much as the fix.** v2 also lets a seller mark a cash-on-delivery order paid
BEFORE delivery, which v3 refuses, and that reads like the identical defect. It is not.
`WhenADeliveryNeedsItsMoneyFirst`'s own docblock says v2 is the one channel that refuses to deliver ANY unpaid order, cash included,
"and the same app has `update-payment-status` to record the cash with". Copying v3's refusal there would DEADLOCK every COD delivery on
the legacy app. Pinned by a test so nobody closes it by symmetry.

**The second: none of the four money gates an edited order implies (`da99234e`).** Editing an order writes the difference to
`orders.edit_due_amount` or `edit_return_amount`; the admin panel, the vendor panel and v3 all refuse to move such an order's status
until the office has settled it, on four conditions. `order_detail_status` on v2 reads neither column anywhere. Its own stricter rule
does NOT cover them, which is the whole finding: that rule reads `payment_status`, and an order paid and THEN edited keeps
`payment_status = 'paid'` while the newly owed money waits in `edit_due_amount` for `orderDueAmountMarkAsPaid`. So a paid-then-edited
order passed it, was marked delivered, and the delivery settled the shop and the platform's commission with the edited amount never
collected. The rule also only ever looks at a move to `delivered`, so an offline payment the office had not confirmed could still be
moved to `out_for_delivery` or cancelled on v2.

**Measured before a line was written**, which is what kept the fix the right size: driving all four surfaces through their real
controllers gave five reds, every one of them v2, with the other three green on all four conditions. The four gates added are the same
conditions in the same order with the same words, and the response keeps v2's own `success` shape.

**A fixture lesson that first made the defect look wider than it is.** `Order::latestEditHistory()` matches only a history row whose
own `order_due_amount` or `order_return_amount` is above zero, so a history row left at the column defaults is no history at all. With
the figures missing, all four surfaces moved the status and three of them read as broken. The helper now carries the order's figures
onto the history row and says why -- the same class of unfaithful fixture the sixty-fifth pass built a guard for, caught this time by
a measurement whose answer was too convenient.

**Two unlocalised sentences fixed, and four more filed.** The paid-to-unpaid refusal existed under two spellings: the vendor panel's
and one of v3's asked for a key NO language file holds, which makes `translate()` answer the humanised English and WRITE that English
into the reader's own file. Both now ask for the spelling all seven locales carry, with real Arabic in `sa`. The four money sentences
of the second finding are in the same state and are worse -- they are whole English sentences used as keys -- but they are that way on
all four surfaces, so they are `#181` rather than a line in a commit about money.

**Gates at both heads:** leak-guard clean, arabic-review-guard clean, `resources/lang` untouched, documentation-only `false`.
`APaidOrderIsNotPutBackToUnpaidTest` 16/31 and `AnEditedOrdersMoneyIsSettledBeforeItMovesTest` 25/27. Suites green:
`Feature/Fulfillment` + `Feature/Money` 1,946 (52,844 assertions), `Unit/Ci` + `Feature/Storefront` 6,382 (109,180). TEETH: reverting
v2's un-pay refusal turns 3 of 16 red and either key turns the sentence test red; the four gates' teeth are the five-red measurement
that preceded them. The migration register moved twice, both times by one test-file count on `orders`, and was regenerated.

## Round 19, sixty-seventh pass -- one till calculator, where there were six

`calculateCartItemsData()` is what every point-of-sale screen of both panels prints its figures from: the item count, the quantity, the
subtotal, the tax, the discount on the goods, the total a cashier reads out. The repository held **six copies of it** --
`Admin\POS\CartController`, `Admin\POS\POSController`, `Admin\POS\POSOrderController` and the same three under `Vendor\POS` -- and the six
were identical for 67 lines but for ONE: the admin copies fetched the cart's products unscoped, the vendor copies scoped the fetch to the
signed-in seller. `getCustomerCartData()` was the same story in miniature: six copies of one session read, with no role difference at all.

**Why it was worth a pass.** The duplication had a measured cost in this very round: every point-of-sale defect of rounds 18 and 19 -- the
digital-sale 500 of `#153`, the clearance type of `#172`, the till money labels of `#43` -- had to be corrected in three or more copies, and
the only thing stopping the fourth being missed was somebody noticing. Six copies of one calculation is five places a rounding rule can
stay wrong with nothing to say so.

**Measured first, collapsed second.** `tests/Feature/Pos/TheSixTillsPriceOneCartAlikeTest.php` drives all six through their own protected
methods and pins what each answers to the last figure: the admin tills 320.00 over 2 lines and 5 units, the vendor tills 120.00 over 1 line
and 3 units, an empty counter priced as zeros rather than as absent, and the whole key shape the screens read. It ran **19 tests / 154
assertions green BEFORE a line of the collapse was written**, and the same 19 / 154 after. That pair of runs is the whole claim the commit
makes: no figure moved.

**Where the calculation lives now.** `CartService`, which already owned every instrument it uses -- `filterSessionCartList`,
`getCartTotalDiscountPrice`, `getCartSubtotalCalculation`, `getTotalCalculation`. It takes the one thing that genuinely differed as a
callback, `productsOfTheseIds`, so the scope rule stays with the panel whose rule it is and the arithmetic happens once;
`customerOfTheCart()` is its companion for the session read. The six methods are now four-line delegations, and the imports the collapse
orphaned are gone (`StorefrontCatalog` in all six, `Str` in the vendor sale controller).

**TEETH, both directions.** Adding `+ 1` to the subtotal the service answers turns **18 of the 19** characterization tests red -- every one
of the six copies at once, which is the point of having one. The 19th, the test that asserts the three copies of a panel agree, stays green:
with a single calculator they can no longer disagree, which is exactly why the figures are pinned BY VALUE and not only against each other.
In the other direction, pasting a single `filterSessionCartList` call back into the admin cart till turns
`tests/Unit/Architecture/TheTillCalculatorHasOneOwnerTest.php` red, naming the file and the instrument. That guard reads each of the six
methods' own bodies, requires the delegating call, refuses any of the calculation's instruments, caps a delegation at 30 lines so a copy
pasted in BELOW one is caught, and pins the service's calculator as the long one so the collapse cannot be undone by emptying it.

**Filed, not folded in (`#183`).** `placeOrder()` on both `POSOrderController`s works the line figures out a SECOND time when it writes the
sale (admin 229-295, vendor 237-302). That is a different pair of copies -- the quote and the receipt -- and it matters more than the six did,
because the six could only disagree with each other while these two can disagree with what the customer was shown. Folding it into a
refactor would stop the refactor being one, so the guard's instrument list is read against the six methods' bodies rather than their files,
and both the guard and the commit say so in as many words.

**Gates at `d617f6e4`:** leak-guard clean, arabic-review-guard clean, `resources/lang` untouched, documentation-only `false`. The migration
register did not move. Suites green: `Feature/Pos` + `Feature/Storefront` **6,203 tests (36,392 assertions)**,
`Feature/Fulfillment` + `Feature/Money` **1,946 (52,844)**, the whole of `tests/Unit` **3,359 (829,414)**, and
`TheTillCalculatorHasOneOwnerTest` 5/10. `237a4c92` sorts the one import the collapse put out of order.

## Round 19, sixty-eighth pass -- the receipt did not add up to the sale it was a receipt for

A till's order row is charged the server's own figure: `App\Services\Pos\PosSaleTotal`, added up in whole minor units from the cart the
server holds and the prices in the database. Its LINES were not. `order_details.discount` was written as `$item['discount'] *
$item['quantity']` -- the discount the CART froze when the cashier added the line -- while the total that line is part of re-derives the
discount from the product row at the moment of the sale. Two sources for one figure, separated in time; and the same frozen figure was the
base of every tax row the sale wrote (`before_tax_amount` = `($item['price'] - $item['discount']) * $item['quantity']`).

**Measured before a line was changed**, on both tills. A product at 100.00 with a flat discount of 10.00, two units on the counter, the
shop correcting the discount to 25.00 while the line sat there:

| | figure |
|---|---|
| cart stored | price 100.00, discount 10.00 (frozen at add time) |
| screen quoted | subtotal 150.00, discount on the goods 50.00, total 150.00 |
| `orders.order_amount` | 150.00 -- the derived figure, correct |
| `order_details` | qty 2, price 100.00, discount **20.00** |

The line says `2 x 100.00 - 20.00 = 180.00` while the order says 150.00. **Thirty of discount missing from the lines of a sale whose own
total has it.** Five reds on the new test, both tills, on exactly those figures; the two statements that had to stay green -- the order
being charged the derived total rather than the posted one -- were green throughout.

Not cosmetic: `order_details.discount` is what a vendor's earnings, a per-line refund and the VAT report are worked out from, so a line
claiming a smaller discount than was given overstates its own net everywhere it is read again, and an auditor adding the lines up does not
reach the order.

**The fix is which of two already-computed figures the line is written with.** `OrderDetailsService::getPOSOrderDetailsData` now takes the
line's whole discount as a parameter instead of deriving one from the cart, and both tills hand it
`$cartSubTotalCalculation['discountOnProduct']` -- the same instrument `getPosSaleTotal` builds the order's total from, so the line and the
sale cannot disagree. The tax base becomes `$cartSubTotalCalculation['productSubtotal']`, which is that same net. No price, no rounding
rule and no scope rule changed.

**Three candidate divergences were killed by reading rather than assumed into findings.** The posted `amount` is not what is charged
(`$saleAmount` comes from `PosSaleTotal`; an earlier round closed that). The `from: 'panel'` argument the quote passes and add-to-cart does
not changes nothing, because in the `discounted_amount` branch it only chooses a formatter and both callers pass `result: 'value'`
(`app/Utils/currency.php:596-614`). And the sale's loop prices every line in the cart key while the screen counts only the served
customer's, but a key is `saved-customer-<id>` or `walk-in-customer-<rand>` and `customerOfTheCart` reads the id back out of it, so one key
holds one customer.

**A fourth candidate, filed as `#184` and then CLOSED as a measured negative -- recorded here with the mistake, because the mistake was
mine.** `POSService::checkConditions` measures the cash tendered against the POSTED amount, not the derived one, so a cart worth 200.00
placed with `amount: 1.00, paid_amount: 1.00` is accepted and the order records 200.00 owed against 1.00 taken. I filed that as a gap and
designed a bound for it -- refuse when the cash is more than one minor unit below the derived total -- before reading
`PosTillServerTotalTest::test_a_sale_posting_less_than_it_costs_is_not_charged_the_lower_figure`, which pins exactly this case ON PURPOSE,
in its own words: "what the cashier says was taken is recorded as said, and the shortfall is now visible". Before that earlier fix BOTH
figures read the posted one and the 299.00 went unrecorded; the order now carries the debt against the cash, which is a shortfall an
auditor can see rather than one that vanished. The bound I had designed would have reversed a decision made with its reasons written down
and stopped a cashier recording a part payment at all. So `#184` is closed with its citation, not implemented, and the new test's docblock
was corrected from "the gap filed beside this test" to what the evidence actually says. Three candidates killed by reading, one by reading
too late.

**Gates at `9e5f949f`:** leak-guard clean, arabic-review-guard clean, `resources/lang` untouched, documentation-only `false`. The migration
register moved by one test-file count and was regenerated. `Feature/Pos` + `Feature/Storefront` green at **6,210 tests (36,408
assertions)**, up by exactly the seven the new test adds; `Feature/Fulfillment` + `Feature/Money` **1,946 (52,844)** and the whole of
`tests/Unit` **3,359 (829,414)**, both identical to their figures before the fix -- so nothing in earnings, refunds or the ledger was
leaning on the stale discount. `priceTheCounterWith` moved from `TheSixTillsPriceOneCartAlikeTest` into
`PosTillTestCase` for the second test that needs a panel's own answer, and the six-tills characterization re-ran unchanged at 19 / 154 on
the inherited driver.

## Round 19, sixty-ninth pass -- one reader for the counter's customer, with both guards instead of one each

`getCustomerDataFromSessionForPOS` answers the one line every point-of-sale screen prints before anything else: who is standing at the
counter, and the row behind that name. It was declared **five** times across the two panels, in **two** variants -- and the finding is not
the one I had filed. **Each variant crashed where the other was safe.** Measured by driving all four live copies over the four states a
till session can be in:

| session state | `CartController` x2 | `POSController` x2 |
|---|---|---|
| no cart key yet | walk-in, correct | **Undefined array key 2** |
| a walk-in cart | correct | correct |
| a saved customer | names them | names them |
| that customer deleted | **offset on null** | correct |

`SessionKey::CURRENT_USER` does not exist until the panel has made its first cart, and `Str::contains(null, ...)` is false, so an unguarded
read falls into the saved-customer branch and dies in `explode(null)[2]` -- **the till screen could not load at all on a fresh session**.
The cart screens carry a fix for exactly that, with its reason written in the code; but they then name the customer by reading `f_name`
straight off the row, which is "Trying to access array offset on null" for a cart whose saved customer has since been deleted. The till
screens have no key guard but ask `getCustomerInfo`, which handles the missing row. So the first fix was made once and never carried
across, and the second hardening existed only as a side effect of the other variant's choice of how to name a customer.

**I had filed this as "the crash fix landed in one of three copies". That was half the truth, and the measurement corrected it before any
code was written** -- the second half of the record of my own mistakes that the sixty-eighth pass started.

The fifth declaration, in `Admin\POS\POSOrderController`, was reached by no route and called by no method: dead code reading as though it
served a screen, the same shape as the picker copy an earlier pass deleted. It is deleted.

`CartService::customerAtTheCounter()` is now the one reader and has **both** guards. It also keeps what `getCustomerInfo` DOES on a missing
row -- it asks for a new cart id, the only thing that unsticks a till left pointing at a customer who can no longer be served -- so that
recovery does not go with the variant that had it. The four screens delegate in four lines each; the five `use Illuminate\Support\Str`
imports the collapse orphaned are gone.

**One display change, deliberate and named.** The two till screens' header now reads the saved customer's name followed by their
telephone number in brackets, where it read the name alone. That is the cart screens' form, already shown by two of the four
copies, and the number is how a cashier confirms they have the right saved customer. Making four copies agree cannot leave all four unchanged; this is the direction that loses
nothing.

**Teeth both ways, and complementary rather than redundant.** Dropping the unset-key guard from the one reader turns **4 of the 17**
behaviour statements red while the source census stays **green** -- a census cannot see a behaviour regression. Pasting
`explode(session(SessionKey::CURRENT_USER))[2]` back into one till turns the extended `TheTillCalculatorHasOneOwnerTest` red, naming the
file and both markers, while the behaviour stays green because the delegation still runs. Neither instrument catches the other's
regression, which is why this pass adds both: `AFreshTillSessionShowsAWalkInCustomerTest` (17 / 25, four live copies x four session states)
and two more statements on the architecture census (now 7 / 15), one of which pins the declaration census at exactly the four screens that
read it.

**Gates at `c6a7ed56`:** leak-guard clean, arabic-review-guard clean, `resources/lang` untouched, documentation-only `false` (leak-guard
after the allowlist entry below; the paragraph that follows says what it refused and why). The migration register is unchanged.
`Feature/Pos` + `Feature/Storefront` **6,227 tests (36,433 assertions)**, up by exactly the seventeen the new test adds;
`Feature/Fulfillment` + `Feature/Money` **1,946 (52,844)**, identical to the figure before this pass; the whole of `tests/Unit` **3,361
(829,419)**, up by exactly the two statements added to the census.

**And the one gate finding this pass produced, which was mine and not the code's.** The paragraph above originally quoted the fixture's
telephone number, and `leak-guard` refused it as `saudi-mobile-number`. The guard is right, and reading it says why: its `FIXTURES` rule
exempts `tests/**.php` and `resources/lang/`, and its `DOCUMENTATION` exemption is wired to the credential rule ALONE, so a telephone
number in a Markdown file gets every rule -- deliberately, because a document is where recorded evidence gets copied to. The sentence now
states the SHAPE and not the digits. Because the guard reads every commit in `origin/main..HEAD`, a later edit cannot clear an earlier
commit, so the finding is closed the documented way: ONE allowlist entry keyed to the rule, the file and that line, with its evidence in
its reason -- no rule changed, no path exempted, no pattern loosened. Teeth, measured in a throwaway clone so no history was touched:
planting a number on another line of the SAME file is still caught, and deleting the entry brings the original finding straight back. The
value is a synthetic fixture number this branch has carried in `tests/Feature/Pos` since `c6a7ed56`; there is no subscriber, no account and
nothing to rotate, and the digits do remain in `9fc22cf8`'s own diff, which a removal does not undo. Also recorded, because it is what
caused this: the gate reads the COMMITTED range, so running it before `git add` measures the previous state. Gates belong after the commit.


## Round 19, seventieth pass -- one till order writer, not two

The duplication census put the two `placeOrder` bodies at the very top of the whole application: **1,480 shared runs of 25 normalised
tokens**, where the next pair in the list managed 1,192. Two methods of 339 and 335 lines, one per panel, each working out a counter sale
from the cart to the order rows, the stock, the wallet and the receipt. Diffing them line for line found **exactly five** differences, and
naming all five is the whole of what the collapse had to carry:

| what differed | admin | vendor |
|---|---|---|
| the ledger actor of the wallet debit | `LedgerActor::Admin` | `LedgerActor::Seller` |
| the product scope of the sale's reads | no filter | `added_by` + `seller_id` |
| what the order records as its shop | `addedBy: 'admin'` | `addedBy: 'seller'` |
| a blank line and a docblock | -- | -- |
| where the walk-in digital refusal sits | before the pricing read | about ninety lines later |

The first three are one fact asked three times: **the guard the cashier is signed in under.** That is `App\Enums\LedgerActor`, which
already exists and already says in its own docblock that it names "the guard they are signed in under", so the collapse needed no new
enum and no new concept -- `TillSaleWriter::place(Request $request, LedgerActor $panel)`, and each panel's `placeOrder` is now the one
line that names its own till. The two controllers go from 549 and 551 lines to **157 each**; six injected dependencies, three traits and
fourteen imports apiece had no remaining use once the body left, and are gone with it.

**The fifth difference is a behaviour change, and it is named rather than smuggled.** A walk-in cart holding digital goods is refused by
both panels, but the admin till reached that refusal before it read the goods and the vendor till reached it after, so where BOTH faults
were present -- a walk-in buying a digital line whose stock had also gone -- the two tills answered different messages. Both now answer
the customer refusal, which is the earlier of the two and the one the admin till already gave. Neither panel ever wrote anything before
refusing, so nothing about money or stock moved either way; the pre-collapse measurement of the divergence is recorded in the docblock of
the statement that used to pin it, so a reader can see what changed and what it was worth.

**The characterization set caught a real bug in the collapse, which is what it was written for.** `$panel` was not in the `use (...)` list
of the transaction closure that writes the order, so `$panel->value` ran on an undefined variable and **every sale on both tills was
refused**. That showed up as two statements going red for `'success'` against `[]`, alongside the one designed flip -- measured, not
reasoned about. One word fixed it.

**Teeth, three of them, each measured by breaking the code and watching the right instrument answer.** Pasting the subtotal call back into
the admin controller turns the new file-level census red, naming the file and the instrument. Replacing `addedBy: $panel->value` with a
literal `'admin'` turns the vendor half of the new `seller_is` / `seller_id` statement red. And the third tooth found a hole rather than
confirming a wall: **dropping the vendor product filter from the sale's pricing read leaves `Security/VendorPosOwnershipTest` green at
20 / 20.** That suite pins the line that gets WRITTEN, and the filter governs the read that `PosSaleTotal` is built from, so unscoped, a
vendor till charges the customer 600.00 and writes a single 100.00 line of its own goods. The new
`test_a_vendor_till_prices_only_its_own_goods` is the statement that refuses it: green with the scope rule, and red without it with the
words "the sale was priced with another sellers goods in it". The gap existed before this pass and survives it closed.

`ASaleRecordsThePanelThatRangItUpTest` is **7 statements / 20 assertions** over both tills, and the architecture census grows to
**8 / 16** with a file-level sweep that no longer has to carve out `placeOrder`: with the sale collapsed, the claim "no till file holds the
arithmetic at all" is true of every one of the six, and is now asserted as such.

And the census says the same from the other end: re-run after the collapse, the application's top money-duplication pair is no longer a
sale at all but the two product request validators at 1,192 shared runs. **The largest duplicated money body in the codebase is gone.**

**Five registers moved, and every one of them said so by going red.** A collapse of this size does not only change code: it changes what
the repository's own records point at. `StorefrontOrderWritersTest` found the caller of `OrderRepository::add` to be
`TillSaleWriter::place` where it named the two `placeOrder` methods; `LedgerWritersAskForAttributionTest` found the till's `by` / `order`
origin pair gone from both controllers. Reading each before changing it turned up three more that later shards would have caught --
`OrderCreatorRegister` (a record, called by nothing at runtime), its test, and `OrderIdPickerTest`. All five are corrected together in
`405c1b85`, and **none is loosened to accommodate the move.**

The judgement call is worth stating because the easy version of it would have been a weakening dressed as a rename. The order-writers
register's writers have to be ROUTE ACTIONS: one of its own statements asserts that each listed writer IS the action of each of its entry
points, and a service never can be, so listing the service as the writer would have emptied every writer's `entry_points` and with them
the gate assertions that read those entry points. The register already owns the right mechanism -- the marketplace chain is four hops
deep -- so the change is one more HOP, not a new writer: `OrderRepository::add` <- `TillSaleWriter::place` <- both panels' `placeOrder`.
The two tills stay the writers, with their own routes, their own entry points and their own pending criterion, and the new hop is itself a
guard: a third caller of the one writer now has to be declared. Measured by planting one in `Admin/POS/POSController`, which the test
names by file and method and refuses until it says what keeps a stopped storefront out of it.

Where a number in a register legitimately changed, it is corrected and the sentence around it says why rather than being left to read as
though nothing happened: the criterion's five order creators are four FILES, the files that ask the point-of-sale sale rule are two for
three tills, and three files create an order where four did. What is asserted of each entry is untouched.

**Two more records moved, and both were found by running the suite rather than by reading the diff.** The architecture guard that refuses a
tax row written without a setup asserts a FLOOR on how many call sites the one tax writer has, and that floor was six. It is five now, and
the arithmetic of why is worth keeping: two of the six were THE SAME CALL in two copies of the same method, so collapsing the pair left
one. The floor moves 6 -> 5 and the sentence beside it says which two became one. What the statement asserts of each remaining site is
untouched, and the floor still refuses a sixth appearing unannounced.

**The staff country-scope survey lost sight of the till route, and the honest entry says so rather than hiding it.** `StaffRouteScanner`
reads the source of the ACTION and no further, so a product read that moves out of `placeOrder` and into a service stops being visible to
it: the survey's product count falls **158 -> 157** and the till route drops out of the scoped-in-slice-2 list, **16 -> 15**. Nothing about
the route's scoping changed -- it reads every product on the counter, under exactly the filter it had before, and
`test_a_vendor_till_prices_only_its_own_goods` from earlier in this same pass is the statement that pins it. What is lost is the SCAN's
sight of it. So `Admin\POS\POSOrderController`'s product-route row goes to `4 | 0` with a sentence naming `TillSaleWriter` as where the
read now lives, the per-route listing loses the line it can no longer substantiate, and `StaffProductInventory` carries the same sentence
so the inventory and the document cannot drift apart. The controller stays in the main table because the scan still sees it -- its
`calculateCartItemsData` still names `productRepo` -- and it becomes a genuine `READ_THROUGH_SERVICES` entry, the repository's own named
mechanism for exactly this, once that method leaves it too.

**The hop that would fix it properly is measured and parked, not guessed at.** Teaching the scanner to follow one delegation --
`$this->property->method()`, the property's declared type, `app/` and `Modules/` only -- takes the product survey from **157 to 166
routes**: it recovers the till route and finds EIGHT blind spots that predate this pass entirely, among them
`POST admin/marketplace/purchase-orders/{id}/receive`, `POST admin/sales-channels/routing/rules` and
`POST admin/refund-section/refund/refund-status-update`. All nine belong to controllers already inventoried and already in the document.
But the same hop takes the `StaffScope` suite from **2 failures to 9**: it pulls controllers across the boundaries of the order and
governance surveys as well, and `StaffGovernanceScreensTest`'s statement that the scan reads the audit-trail writers as no part of its
survey goes red naming `Commerce\CampaignController`. Those are classification decisions about three surveys, not count edits, and a pass
that smuggled them in under a scanner change would be deciding them without saying so. The hop is reverted to the byte, the measurement is
on its own card, and the survey's own number is corrected honestly in the meantime.

**Verification, all of it, after the collapse and the five register corrections.** `Feature/Pos` + `Feature/Wallet` **958 tests (3,507
assertions)**; `Feature/Storefront` + `Feature/Security` **10,864 (54,977)**; `Feature/Checkout` + `Feature/Concurrency` **313 (508)**;
`Feature/Fulfillment` + `Feature/Money` **1,946 (52,858)**, fourteen assertions up on the pre-collapse figure because a file-walking
census now sees one more file in `app/`; `Feature/Notifications` + `Feature/Payments` **868 (4,565)**; the whole of `Feature/StaffScope`
**850 (21,344)**; `tests/Unit` **3,362 (829,419)**. Every shard green. The three reds the run produced were all records of counts --
`StorefrontOrderWritersTest` and `LedgerWritersAskForAttributionTest` in shard two, the tax floor in `tests/Unit`, the two survey
statements in `StaffScope` -- each fixed in a commit of its own and re-run, rather than left standing inside a figure called verified.

**Gates at `a54511b7` and again at `80c83ae5`:** leak-guard clean, arabic-review-guard clean, `resources/lang` untouched,
documentation-only `false`. The migration register moved by one line -- the new till test writes `orders`, so the count of test files
touching that table under `2026_11_30_120000_widen_orders_transaction_ref.php` goes 643 -> 644 -- regenerated with the repository's own
builder and committed on its own.


## Round 19, seventy-first pass -- one counter reader, where nineteen declarations stood

The sixty-ninth pass moved the till calculation into `CartService` and the seventieth moved the sale into `TillSaleWriter`, and both left the
same thing behind: GLUE. Each of the six point-of-sale controllers still declared its own `getCustomerCartData()` -- byte-identical in all
six, to the character -- its own `calculateCartItemsData()` delegation, differing only in the panel's product scope, and then its own
composition of the two: `getCartData()` in four of them and `getHoldOrderCalculationData()` in the two order controllers. **Nineteen
declarations, about a hundred and ninety lines, and nothing in any of them that the panel does not already say.**

So the panel says it. `App\Services\Pos\TillCounter` takes the guard the cashier is signed in under as a `LedgerActor`, exactly as
`TillSaleWriter` takes it for the sale, and holds the composition once; `App\Services\Pos\TillProductScope` holds the one rule about whose
products a till may sell. **Each controller keeps ONE method and its body is one line.** All forty-six call sites of `getCartData()` are
untouched, which was the measurement that decided the shape: pushing the panel out to the call sites would have traded nineteen short
declarations for sixty longer calls.

| | before | after |
|---|---|---|
| declarations of the cart reader | 19 | 6 |
| lines in the six controllers | 2,035 | 1,815 |
| places that say whose products a till may sell | 4 | 1 |
| injected dependencies of each order controller | 7 | 4 |

**The scope rule is the part worth naming, because it is a correctness rule and not glue.** `['added_by' => 'seller', 'seller_id' => ...]`
for the vendor panel and NO filter for the admin panel was written out four times -- once inside `TillSaleWriter` and once inside each of
the three `Vendor\POS` controllers' own fetch. A vendor's cart can hold a line for a product that is not theirs, and neither the figures a
till quotes nor the sale it writes may include it, so four copies meant four places to correct it in three. It is one now, and both the
reader and the writer ask it.

**One deletion worth naming too.** `Admin\POS\POSOrderController::getCartData()` was reached by no route and called by no method: dead code
of exactly the shape the sixty-ninth pass deleted from that same file, which is how a file accumulates five declarations of one read.

**Teeth, three, each measured by breaking the code and watching the right instrument answer.** Dropping the vendor filter from the one
scope rule turns all three vendor tills red in `TheSixTillsPriceOneCartAlikeTest`, pricing TWO lines where a vendor till must price one --
the behaviour statement, not a source census, which is the one that matters here. Spelling the rule out again inside the counter reader
turns the new scope statement red, naming the file. And pasting a `getCustomerCartData()` back into a vendor till turns TWO statements red
and shows they are complementary rather than redundant: one names the declaration, the other names the file as a second caller of the
service's halves, which is what would catch a composition that declares nothing recognisable at all.

**The census moved honestly, and got stronger doing it.** `TheTillCalculatorHasOneOwnerTest` goes from 8 statements to 11. Its register is
now a per-FILE map naming the one method each till declares, because the six no longer declare the same pair; its delegation length bound
tightens from 30 lines to 5, 30 having been room for the vendor fetch that is gone; the exception that let the six declare
`calculateCartItemsData` themselves is removed rather than left standing; and the new statement that the two halves are **asked for** in
exactly one place is stronger than counting declarations, because a second composition need declare nothing -- it need only call the two
halves and merge them.

**The characterization suite was not touched, and that is the point.** `TheSixTillsPriceOneCartAlikeTest` says of itself that it was
written before the collapse and is unchanged by it, so it is evidence rather than a description of the new code. What changed is the
HARNESS that reaches the panel's answer: `PosTillTestCase::priceTheCounterWith()` now calls the one method each till declares -- the four
screens' `getCartData()`, the two sale controllers' `getHoldOrderCalculationData()` asked for a single cart -- and returns the whole
counter. That is a strict superset of the item half it used to return: the customer half carries `customerName`, `customerPhone` and
`customerId` and nothing else, none of them a figure, so every statement reads the same values off it. Not one assertion moved.

**And the staff product survey lost sight of this controller, which the seventieth pass predicted in writing.** With BOTH of its product
reads behind services now -- the sale's in `TillSaleWriter`, the held carts' in `TillCounter` -- the per-route scan sees no product read in
`Admin\POS\POSOrderController` at all, so it moves out of the main table and into `READ_THROUGH_SERVICES`, the repository's own named
mechanism for exactly this blind spot. **50 controllers to 49, slice 2 from five to four.** The ROUTE totals do not move, because its
product-route count was already zero after the seventieth pass, and its four routes are scoped exactly as they were. The doc test's own
hard-coded "slice 2 is the five order and POS controllers" is corrected to four with the reason beside it, rather than the inventory being
bent to keep the number.

**And the measurement from the other end says what is left.** Comparing each admin till method body with its vendor twin, run for run of
12 normalised tokens, the four methods this pass collapsed now measure **6 shared runs each** -- which is what a one-line delegation
measures. What remains is twenty-eight pairs of ROUTE ACTIONS sharing **2,864 runs**, led by `addToCart` at 127 lines against 127 and 584
shared runs, `getCouponDiscount` at 410 and `updateDiscount` at 365. That is the next layer and it is carded with its figures rather than
described: the same shape applies, since a route action can keep its route and hand its body to a service that takes the panel.

**Verification, every shard, after the collapse.** `Feature/Pos` **224 tests (844 assertions)**; `Feature/Wallet` **734 (2,663)**;
`Feature/Storefront` + `Feature/Security` **10,864 (54,977)**; `Feature/Checkout` + `Feature/Concurrency` **313 (508)**;
`Feature/Fulfillment` + `Feature/Money` **1,946 (52,886)**; `Feature/Notifications` + `Feature/Payments` **868 (4,565)**;
`Feature/StaffScope` **850 (21,342)**; `tests/Unit` **3,365 (829,433)**. Every one green, and every figure that MOVED moves by an amount
this pass accounts for exactly: `tests/Unit` by the three census statements added, `Fulfillment` + `Money` by twenty-eight assertions,
which is twice the fourteen that the seventieth pass measured for ONE new file in `app/` and this pass adds two, and `StaffScope` down by
two, where the controller that moved out of the counted table no longer has its two counts asserted. Nothing else shifted by a single
assertion, which for a change that deletes 330 lines of production code is the whole of the claim.

**Gates at `d4525810`:** leak-guard clean, arabic-review-guard clean, `resources/lang` untouched, documentation-only `false`. The migration
register is unchanged -- no test file was added, only an existing harness amended.

## Round 19, seventy-second pass -- one rule for how many labels a barcode sheet prints, and a key deliberately left alone

This pass was carded as a translation defect and is half a correction of its own card. The card named
`Barcode_quantity_is_required`: a `translate()` key that nothing in any of the three repositories declares. Found by grep, it comes from
`translate('Barcode quantity is required')` -- a SENTENCE, with spaces and a capital -- at `RestAPI/v2/seller/ProductController.php:696`
and `RestAPI/v3/seller/ProductController.php:1678`, which `translate()` slugifies into a key no locale file holds in any spelling.

**It is left alone, on purpose, and that is the finding.** It is one of the **1,198 keys that are in no language file in ANY spelling**,
which the thirty-fifth pass measured and settled in its own words: "They cannot be closed by a branch: they need WORDING, and wording no
native speaker has read is a liability rather than a translation." Renaming the key to snake_case would
change nothing a reader sees -- `translate()` humanises either spelling to the same English -- so it would be movement without execution
state, which is the one thing the owner's instruction forbids by name. The card is corrected rather than satisfied.

**What the card's second half asked for WAS a defect, and a worse one than it guessed.** Both panels' barcode screens built the sheet with
`range(1, $request->limit ?? 4)` behind a single guard, `$request['limit'] > 270`, and that guard let through every figure that is not a
number of labels. Measured through the admin screen itself, on this tree, before the fix:

| `limit` | what the screen did |
|---|---|
| absent | 4 labels (correct, and the `reset` link's own case) |
| `0` | **two labels numbered 1 and 0**, because `range(1, 0)` descends |
| `-5` | **seven labels numbered 1 down to -5** |
| `2.9` | two labels |
| `` (the form's own box, cleared) | **ErrorException: `range(): Argument #2 ($end) must not be empty, casted to 0`** -- HTTP 500 |
| `0x10` | **ErrorException: `must be a single byte, subsequent bytes are ignored`** -- HTTP 500 |
| `1e3` | refused |
| `abc` | refused, but only by the accident of PHP 8 string comparison: `'abc' > '270'` is true |

The two 500s are the part the card did not have. A warning is an `ErrorException` in this application, so the cleared box -- which is one
keystroke and a click away on a screen whose input has no `required` -- took the page down, and had done since the first commit.

**The rule existed already, on the other two screens.** The two seller API routes that hand out a signed sheet ask
`ProductBarcodeSheetService::isAllowedQuantity()`, which is `filter_var(FILTER_VALIDATE_INT, min_range 1, max_range 270)`: a ceiling, a
floor, and a whole number, in one named place. So the fix is not a new check but one more caller. The panels ask `labelsAsked()` now, the
same rule plus the one thing a screen has that a route has not -- `DEFAULT_LABELS`, the page of four it prints when nobody said how many,
with an empty box counting as nobody saying. Four screens, one rule, and a test that asks the service the same fourteen figures it asks the
screens, so they cannot drift.

**The panel refusal is worded for what it refuses, without inventing wording.** `you_can_not_generate_more_than_270_barcode` was true of
500 and a lie about 0, and it was in no language file in any spelling either. Both screens say `please_enter_from_1_to_270` now, which is the
**seller app's own key for this exact refusal**, carrying the Arabic that app already ships; the key is new to the server, and its two Arabic
lines are on the reader's list. Both forms carry `max="270"` beside the `min="1"` they already had, so the browser offers only what the
screen will print.

**And then this pass's own first commit was wrong about the API, and the suite said so.** `ca526aea` also removed two things from
`barcode_generate` as dead: the `$request->limit > 270` clause, on the ground that the apps send `quantity` and never a `limit`, and the
hard-coded English body of its 403. `tests/Feature/Security/SellerApiBarcodeSheetTest` turned **16 statements red**, and it was right on
both counts. That suite is an earlier pass of this programme, and its own docblock states the decision: the body is "the one the `limit`
rule always had: the app's error handler shows the message of a 403, while the 200 that rule answered with would end in a type error on the
app's Download path, which reads the body of a 200 as the link". It knows the apps never send a `limit` -- it says so in the same paragraph
-- and it kept the clause anyway, pinned by a statement of its own, so that what an app which DID send one gets was not changed by the fix
that bounded `quantity`. **Reading a field nobody sends is not the same as doing nothing when somebody does.** Both API files are restored
byte for byte, `?? 30` included: the point of the correction is that the file is not this pass's to touch, not that every line of it is
load-bearing.

**How that mistake was made, because it is the mechanical kind.** The survey for existing coverage was
`grep -rln 'barcode\|Barcode' tests/ | head -20`, and the answer was twenty `tests/Support` files -- the `head` cut the list before
`SellerApiBarcodeSheetTest.php`. A truncated survey was then read as a complete one, which is the error the thirty-sixth pass recorded
about the asymmetry net: the tool was not wrong, the reading of it was. The source statement is split rather than loosened -- the panels may
not spell the ceiling, all four screens must ask the service, and a third statement asserts that the two API routes DO still carry the
`limit` and the exact body their own test pins, naming that test -- so anybody who removes them again goes red in both places.

**Three teeth, each measured by breaking the code and restoring it byte-identically.** Putting the old guard back in the admin screen turns
the figure table red at the empty box, with the 500 it used to be rather than a wrong count -- the reproducer and the tooth are the same
statement. Dropping `labelsAsked`'s empty-box branch turns three statements red, naming the default. Spelling the ceiling inline in the vendor screen
turns BOTH source statements red and names the file -- "spells the number of labels a sheet may print, which is
ProductBarcodeSheetService's to say" and "hands out a barcode sheet without asking ProductBarcodeSheetService how many labels it may
print" -- so the rule cannot quietly acquire a third copy.

**Verification, the shards the change can reach.** `Feature/Catalog` **623 tests (1,821 assertions)**; `Feature/Storefront` +
`Feature/Security` **10,864 (54,977)**; `Feature/Pos` + `Feature/Wallet` **958 (3,507)**; `Feature/Checkout` +
`Feature/Concurrency` **313 (508)**; `Feature/Fulfillment` + `Feature/Money` **1,946 (52,886)**; `Feature/Notifications` +
`Feature/Payments` **868 (4,565)**; `Feature/StaffScope` **850 (21,342)**; `tests/Unit` **3,365 (829,433)**. Every figure outside
`Feature/Catalog` is identical to the pass before this one, to the assertion, and `Feature/Catalog` is 621 / 1,819 at the first commit and
623 / 1,821 after the correction: the one source statement became three, which is +2 tests, and 8 assertions became 10.

**Gates at `ca526aea` and at `7381f998`:** leak-guard clean, arabic-review-guard clean, `resources/lang` untouched, documentation-only
`false`. The migration register has no drift: the new test file builds no table of its own.

## Round 19, seventy-third pass -- a marker that names a call still names it one service out, and one that matches a string does not

**What was wrong.** Every one of these route surveys read the source of an action's OWN body and stopped there. An action whose whole body is
`return $this->someService->doIt($request);` therefore read as touching nothing at all, however much the service touches -- and this
programme has spent four passes moving work out of controllers and into services, so the blind spot was growing by its own hand. The
hand table each guard keeps for what the scan cannot see was the place that growth showed: the seventy-first pass put
`POS\POSOrderController` into it with the note that "what is lost is the scan's sight of them".

**The design, and why it is named per MARKER and not per survey.** The first attempt was one switch per survey, measured on all four
surveys that have markers. It produced false positives in three of them, and reading every one showed the same mistake in two shapes:

  - **governance, 21 false positives.** Its `audit trail` marker is narrowed ON PURPOSE to `AuditLog::` and `audit_logs`, excluding the
    `AuditLogger` that forty controllers WRITE through, because recording a line is G1-08's business and not a screen that shows one. One
    hop out the scan reads `AuditLogger::record`'s own source and defeats that exclusion exactly. That survey's own statement --
    `test_the_scan_reads_the_writers_of_the_trail_as_no_part_of_this_survey` -- went red, which is the measurement working.
  - **export, 1 false positive.** Its `file response` pattern ends in `\$`, so one hop out it matched `$request->file($imageKey)` inside
    `FeaturesSectionService::getReliabilityUpdateData`: an upload being READ, not a file handed over. A settings screen,
    `POST admin/pages-and-media/company-reliability`, entered a survey of the files that leave the panel. Its `fast excel` marker names a
    library that reads a sheet as readily as it writes one, and put `POST admin/products/bulk-import` -- an IMPORT -- there too.
  - **order, 3 false positives.** Its `relation` pattern is two halves in one. `->orders` names a call; `['"]orders['"]\s*(?:=>|,|\))`
    matched `translate('orders')` as a spreadsheet column heading (`ReportExports::profit`), `'orders'` in a theme block's option list
    (`SectionRegistry::blockTypes`) and `'orders' => $shipments->count()` in view data (`ProviderCityReview::overview`).
  - **product, 1 false positive.** `product id in the request` matched `'product_ids' => ['type' => 'resource', 'label' => 'choose_products']`
    in the theme builder's field SCHEMA, so `GET admin/theme/builder` read as a route that names a product.

So the rule is not "this survey may hop" but "this MARKER may hop", and it divides on one line. A marker that names a CALL means the same
thing whichever file performs it: a route whose service calls `Order::`, `productRepo`, `table('products')` or `Excel::download` reads
orders, reads products, exports. A marker that matches a bare STRING does not, because one hop out the strings are field schemas, column
headings, option lists and view keys that no route reads. `markersThroughOneDelegationHop()` returns the names a survey stands behind, the
default is none, a marker left out is still read in the action's own source exactly as before, and a name in that list which the survey
does not define raises a `LogicException` so that a typo cannot silently switch the hop off.

**What the surveys see now.** Every gained route was read in its own source, and in the source of the method it delegates to, before it
was accepted:

  product    157 -> 161 routes, 49 -> 50 controllers
  order      114 -> 117 routes, 32 -> 34 controllers
  governance  28 ->  29 routes, 10 -> 11 controllers
  export      64 ->  64 routes, 39 -> 39 controllers (inert on this tree, as its own docblock predicted: the name and path reading already
                                                      finds today's exports, and the markers are there for the one called something else)

  `POST admin/pos/order-place`                                             TillSaleWriter::place              productRepo
  `POST admin/marketplace/purchase-orders/{id}/receive`                    PurchaseOrderService::receiveItem  a locked read and update of products
  `POST admin/marketplace/returns/{id}/receive`                            ReturnLogisticsService::receive    the same, and a locked read of order_details
  `POST admin/fulfillment-providers/torod-point/matching/{mapping}/retire` ProviderMappingService::retire     reads products.fulfillment_provider
  `POST admin/delivery-man/cash-receive/{id}`                              DeliveryManWalletService::collect  DeliverymanWallet
  `POST admin/delivery-man/withdraw-update-status/{id}`                    the same wallet
  `GET admin/storefronts/{country}/legal-texts`                            StorefrontLegalTextBoard::of       Admin::query(), for the names of who wrote and approved each text

**The finding inside the bookkeeping, which is what a survey is for.** The two courier routes are money actions on a courier's wallet
that NO scope middleware runs on: their group carries `module:people` and nothing else. `StaffOrderRoutes`' own note on the money switch
already said so for `DeliverymanWithdrawController`, and gave the reason -- a delivery man belongs to no market in this schema -- but it
counted TWO screens outside that regime where there are three, and the cash collection was the one it did not name. That note is
corrected. Both screens are filed `out of slice 6 (owner)`, which is where this survey has always kept a figure that cannot be told apart
by country: not `not needed`, which would be a reclassification standing in for work, and not `scoped`, which would claim a narrowing no
middleware performs. The legal-text screen is `not needed` on the precedent of the two screens that already read the admins table for a
name (`VendorController`, `InhouseShopController`): it reaches no employee's row AS an employee, and it is one market's screen by its own
path, `{country}`, refused with a 404 unless it is a configured country.

**Two teeth, and what each proved.** Adding `product id in the request` to the product survey's hop list turned
`test_a_marker_that_matches_a_bare_string_is_not_followed_into_a_service` red -- "Failed asserting that an array does not contain
'GET admin/theme/builder'". Taking `wallet` off the order survey's list turned the other probe into an error, "Undefined array key
...DeliveryManCashCollectController", and failed `test_every_classified_controller_still_reads_orders_or_names_one` with it. Both files
were restored byte for byte, checked with `diff`.

The probes themselves were first written as a fixture controller and a fixture service under `tests/Support/StaffProbe`, and the hop
refused to follow them -- correctly, because it follows a method only where it is declared under `app/` or `Modules/`, which is how it
refuses to walk into the framework. So they pin the real code instead, which is the better probe: the till's sale and the courier's cash
for the half that is followed, the theme builder and the cost reports for the half that is not.

**One thing measured and found clean.** The export survey's `file response` pattern goes wrong one hop out, so the question was whether it
also goes wrong in its own reading. It does not: the three admin routes it matches there are `FileManagerController::download`,
`SiteMapController::getDownload` and `LiveVerificationController::download`, each a real `->download($path)`. The marker needs no
narrowing; it needs to stay out of the hop, which is where it is recorded.

**The run.** `tests/Feature/StaffScope` is the only suite that reads these surveys, and it is green: 850 tests / 21,342 assertions before,
854 / 21,369 after. The four tests are the four probes, and they carry six of the twenty-seven new assertions; the other twenty-one are the
guards that loop over whatever each survey found, which now find four controllers and eight routes more. The migration register moved by
one row and one number -- the `orders` table's reachability count, 644 test files to 645 -- because
`tests/Support/StaffRouteScanner.php`'s new note names the word.

## Round 19, seventy-fourth pass -- one add-to-cart, not two, and the two differences that were not the panel

**What was wrong.** `Admin\POS\CartController::addToCart` and `Vendor\POS\CartController::addToCart` were the same 130-line method
twice: the variation key, the digital variant, the price, the discount, the in-cart branch, the two stock refusals and the four
rendered answers, written out once under each namespace. It is the largest of the 28 admin/vendor till pairs this round measured,
and the first of them to be collapsed.

**Diffed in sequence before anything moved**, every difference between the two is one of four kinds, and only two of them are real:

  - **the product read.** The admin copy reads any product by id; the vendor copy reads the signed-in seller's own
    (`added_by`, `user_id`) and answers 404 `product_not_found` when there is none. That is the role, and it is now
    `TillProductScope::whereOf()` -- the same rule the counter and the sale writer already ask for, spelled in the products
    table's own column name, because `getFirstWhere()` hands `params` to `where()` untouched where `getListWithScope()`
    translates `seller_id` into `user_id` itself.
  - **the view.** Each renders its own panel's `pos.partials._cart`, which is the right difference: the two Blade trees are
    written for different layouts. It is now `TillViews::of()`, one rule for a choice 27 more pairs make.
  - **the order of two keys** in one JSON literal (`inCartData` before or after `productCounts`), and one missing space.
  - **one real line.** The admin copy starts `$variations = []` and writes `$variations['color']` only `if (isset($colorName))`;
    the vendor copy writes it unconditionally. Measured before the collapse: for the same colourless product the admin till
    recorded `[]` and the vendor till `['color' => null]`, which `OrderDetailsService` then wrote into
    `order_details.variation` as `{"color":null}` on every colourless line a seller's till ever sold.

**Two deliberate changes, both the one panel's answer given to both.** The colour line keeps the ADMIN rule, which is the rule the
rest of the code keeps -- `OrderManager` rebuilds a re-ordered line's variations as `json_encode([])` when there is neither colour
nor choice. And the vendor's refusal, read the other way, is a refusal of a product that is not there AT ALL, which the admin copy
had nothing for: measured, `id=9999` at the admin till reached `$product['product_type']` on null, an `ErrorException`, which is a
500. `StaffScope\StaffPosAndRefundScreensTest` already asserts a 404 at this route for a country-scoped employee, because the staff
middleware refuses before the controller is reached; both panels now answer that from the action as well, for the master admin too.

**The characterization came first.** `Pos\TheTwoTillsAddALineAlikeTest` drives each panel's OWN route, as the panel's JavaScript
posts to it, and pins the session line, the product counts, the panel's own partial in the rendered half of each answer, the
in-cart branch, the invalid-quantity refusal, the out-of-stock refusal and the colour priced as its variant. On the tree before
the collapse it was 14 tests / 58 assertions with exactly two reds, both the vendor's `['color' => null]`; the two statements of
the deliberate changes make it 16 / 64, green.

**What is left where it was.** `Security\VendorPosOwnershipTest` drives the scope at this route and is untouched, as is every
other caller: the controllers keep one line each, naming their own panel. `Admin\POS\CartController` is 377 lines to 260 and
`Vendor\POS\CartController` 385 to 263, and `addToCart` exists once, in `App\Services\Pos\TillCart`.

**The runs.** `tests/Feature/Pos` with `tests/Unit/Architecture` -- the till suites, and the guard that holds each till rule to one
declaration -- is green at 719 tests / 2,847 assertions. `Security\VendorPosOwnershipTest` with the whole of
`tests/Feature/StaffScope` -- what drives this route's scope, and what already asserted the staff middleware's 404 at it -- is green
at 874 / 21,439. The staff surveys found exactly what they found before the collapse, which is the delegation hop of the pass
before this one doing its work: an action whose whole body is now `$this->tillCart->addLine(...)` is still read as touching
products.

**Gates at `4067d62c`:** leak-guard clean, arabic-review-guard clean, `resources/lang` untouched, documentation-only `false`.


## Round 19, seventy-fifth pass -- the till's two discounts, and the three answers one panel never gave

**What was wrong.** Two more of the 28 pairs, both on the till screen: `updateDiscount`, 61 lines twice, and `getCouponDiscount`,
109 lines twice -- the largest pair left after the add-to-cart. Each was diffed in sequence before anything moved, and in each the
differences were the panel's view, some whitespace, and a REFUSAL one panel made and the other did not.

**The extra discount, and a claim of my own I had to correct.** The admin copy's empty-cart answer carries `'cart' => "empty"`
beside `'extraDiscount' => "empty"`; the vendor copy's does not. The collapse sends it from both, which is additive and takes
nothing from either -- but the reason I gave for it in `0b5f3022`'s message and in the test's docblock was WRONG, and I found that
out one pair later while reading the same scripts for the quantity pair. The two panels do not load one script: the admin till
loads `public/assets/back-end/js/admin/pos-script.js` (1,440 lines) and the vendor till its own
`public/assets/back-end/js/vendor/pos-script.js` (1,259). The admin script reads `data.cart === "empty"` FIRST and says "please
add product in cart before applying discount"; the vendor script never reads `data.cart` at all, so its own
`data.extraDiscount === "empty"` branch fires and says "cart is empty". Both cashiers were warned, in different words. So the key
was not a message a vendor cashier was missing: sending it from both makes the two servers answer identically, which is what lets
the vendor script gain that branch later without a server change. The commit message cannot be rewritten (no history rewrite on
this branch); the docblock is corrected in this pass, and this entry is the record.

**The coupon.** Two halves of a role, and one misplaced check.

  - **Whose coupon.** The admin till looks a code up among the coupons `added_by` the admin; the vendor till among those whose
    `coupon_bearer` is `seller` -- who CARRIES the discount, which is not the same question as who added it -- and then asks in
    its own code whether `seller_id` is 0 or the signed-in seller's. Neither lookup is the other's, so both are kept exactly as
    they were, in `TillCouponScope`, which is `TillProductScope`'s shape for coupons. Both halves are now driven from both
    tills: a seller's coupon is no coupon at the admin till, and another seller's is no coupon at a vendor till. Nothing
    checked either before this pass.
  - **Where the empty counter is noticed.** The admin copy refuses an empty cart BEFORE it judges the coupon; the vendor copy
    has no such check and reaches `cart_empty` only through `if ($carts != null)`, after the coupon has been judged and found
    good. Measured: for an empty counter and a code that is not a coupon, the admin till said `cart_empty` and the vendor till
    `coupon_invalid`. Here the two scripts DO agree -- each has its own copy of the chain, and both read
    `data.coupon === "cart_empty"` to say "cart is empty" and fall through to "coupon is invalid" otherwise -- so a vendor cashier
    with an empty counter and a mistyped code was told the coupon was invalid when the counter was the problem. That one is a real
    improvement for the vendor panel, and the admin's order is what both panels now keep.

**And a query a line, for nothing, in both.** Each of the two summing loops fetched every cart line's product row -- with its
clearance relation -- and then used none of it: the loops add up what the cart itself already says. Gone from both.

**The characterizations came first.** `Pos\TheTwoTillsDiscountACartAlikeTest` (8 tests) and `Pos\TheTwoTillsTakeACouponAlikeTest`
(14) drive each panel's own route. On the tree before each collapse they had exactly one red apiece, and each red was the
difference named above: the vendor's missing `cart` key, and the vendor's `coupon_invalid` for an empty counter. The coupon suite
needed a `coupons` table in the POS fixture, declared as `BuildsStorefrontCouponWorld` declares it -- the copy already measured
against production's own `2022_12_17_035723_few_field_add_to_coupons_table`, `customer_id` nullable with `0 = all customer` and
the money columns `decimal(40, 20)`.

**What came off the controllers.** `Admin\POS\POSController` is 407 lines to 252 and `Vendor\POS\POSController` 415 to 269, each
keeping one line per action that names its own panel. `CouponRepositoryInterface` and `OrderManager` are no longer injected or
imported by either: the coupon read lives where the coupon rule does.

**The runs.** `tests/Feature/Pos` with `tests/Unit/Architecture` is 742 tests / 2,925 assertions, 150 skipped;
`Security\VendorPosOwnershipTest` with `tests/Feature/StaffScope` is 874 / 21,439, 12 skipped. Two guards had to be re-pointed
rather than weakened on the way: `OneCouponUseCountTest`'s census named the two `getCouponDiscount()` bodies as the places that
must ask `OrderManager::countCouponUses`, and that call is in `TillCart::applyCoupon()` now, so the census names the service and
a NEW statement reads the two till bodies for the opposite -- that each asks the service and has grown no count back. And the
staff-country survey counted both till actions as product readers only because of the dead product read the collapse deleted, so
`GCC-14C-STAFF-COUNTRY-SCOPES.md` goes from 161 product routes to 159, slice 2 from 16 to 14, and the admin till's row from 5 to
3.

## Round 19, seventy-sixth pass -- the wrapper one till sent instead of the cart

**What was wrong.** Two more of the 28 pairs: `CartController::emptyCart` and `CartController::getCartIds`, twelve and eleven
lines in each panel, identical but for the view -- and the views were not the same partial. The admin copies rendered
`pos.partials._cart-summary`, the vendor copies `pos.partials._cart`.

`_cart-summary` is not the cart. It is the WRAPPER the till's page is built from: the customer-info block, then
`<div id="cart-summary">` with `_cart` inside it, then a `@push('script_2')` block the panel's layout consumes. And
`#cart-summary` is exactly the element both panels' scripts replace with the answer --
`$("#cart-summary").empty().html(data.view)` in `admin/pos-script.js` and in `vendor/pos-script.js` alike. So every time a
cashier emptied the counter at the ADMIN till, the answer put a second customer-info block and a second element with the id
`cart-summary` inside the one it was replacing; the vendor till answered with the cart, which is what that element holds. The
`@push` in the answer goes nowhere at all: nothing consumes a pushed stack in a JSON response, so the inline script it carries
is never run.

Measured before anything moved: `Pos\TheTwoTillsClearACounterAlikeTest`, 4 statements over both tills, 2 red -- the admin's
`id="cart-summary"` and `pos-customer-info` counted 1 and 1 where the vendor's counted 0 and 0. Green on both tills after. The
counts are asserted as a pair of numbers rather than searched for in the string, so a red prints two integers instead of
eighteen kilobytes of rendered cart.

**What the collapse keeps.** `TillCart::emptyCounter()` and `TillCart::counterTabs()`, the vendor's answer for both panels,
each rendering the panel's own `_cart` through `TillViews`. The session work is unchanged: `emptyCounter` forgets the cart key
and asks `CartService::getNewCartSession`, `counterTabs` asks `ensureCartSession` and `getCartKeeper`.

**And two dead injections.** `$summaryData` was the customer read merged with `POSService::getSummaryData()`, and `_cart` uses
neither -- the vendor copies had been composing and discarding it since the file was written. With the four methods gone,
`POSService` is injected by neither `CartController` any more; the import and the constructor parameter are out of both. The
two `getCustomerDataFromSessionForPOS()` declarations STAY: they are the panel's one-line delegation to the single customer
reader, pinned by `TheTillCalculatorHasOneOwnerTest`'s header-reader list and driven by
`AFreshTillSessionShowsAWalkInCustomerTest`, and the point of that pass was that the read has one owner, not that each screen
calls it.

**The runs.** `tests/Feature/Pos` with `tests/Unit/Architecture` is 746 tests / 2,939 assertions, 150 skipped;
`Security\VendorPosOwnershipTest` with `tests/Feature/StaffScope` is 874 / 21,439, 12 skipped. No guard needed re-pointing this
time, and the staff-country survey is unchanged at 159 product routes: the scan resolves the delegated method, so an action that
asks `TillCart` for a cart does not inherit the product read of `TillCart::addLine`.


## Round 19, seventy-seventh pass -- a 500 for a product that is not there, in the other two till reads

**What was wrong.** `CartController::updateQuantity` and `CartController::getVariantPrice`, the last two product-reading pairs
of the cart screen. Diffed in sequence, the differences were the panel's scope, the panel's partial, and two things that are
not style:

  - **a product that is not there.** The admin copies read the product with no scope and handed it straight on.
    `CartService::getQuantityAndUpdateTime()` and `getVariantData()` both take a NON-nullable `object $product`, so an id that
    matches no row was a TypeError: `App\Services\CartService::getQuantityAndUpdateTime(): Argument #2 ($product) must be of
    type object, null given`, a 500. The vendor copies asked their own `sellerProduct()` and refused with `product_not_found`
    and a 404. Both measured before the collapse; the 404 is what both answer now, as at the add-to-cart since `4067d62c`.
  - **the cart's subtotal.** The admin copies answered with `productSubtotal` beside the rest; the vendor copies did not. Only
    `admin/pos-script.js` reads `data.productSubtotal` -- `updateProductCounts()` writes it into the quick view's chosen-price
    figure -- and `vendor/pos-script.js` does not read the key at all, so the vendor's cashier saw nothing different for the
    lack of it. Both send it now: additive, and the two servers answer alike.

**A fixture that could not be priced.** The first measurement of the variant price was a 500 on BOTH tills, and it was mine:
`getProductPriceByType(): Return value must be of type string|int|float, null returned`. `PosTillTestCase::shelfProduct()` left
`products.discount_type` null, and the quick view's variant price is the first till read that asks for it as a string. Every
storefront fixture in `tests/Support` declares `'discount' => 0, 'discount_type' => 'flat'` on a product row; the till's shelf
does now too, which is a fidelity fix and not a production change -- with no discount the type changes no figure, and the whole
`tests/Feature/Pos` suite is the proof.

**What came off the controllers.** `Admin\POS\CartController` is 186 lines and `Vendor\POS\CartController` 183, from 377 and
385 when this campaign started. The vendor's `sellerProduct()` and `productNotFound()` are gone with their last callers -- the
scoped read is `TillCart::productOnTheShelf()` and the refusal `TillCart::productNotFound()`, each written once -- and with
them `ProductRepositoryInterface` and `ColorRepositoryInterface` are injected by neither controller.

**The runs.** Run A, `tests/Feature/Pos` with the architecture
guards: **608 passed, 150 skipped, 2,979 assertions**. Run B, the vendor-ownership security file with the whole of
`tests/Feature/StaffScope`: **863 passed, 12 skipped, 21,479 assertions**. The new file on its own is 12 statements and 40
assertions; `VendorPosOwnershipTest` is 20 and 70.

**What the collapse made visible, and the gap it found.** Extracting `TillCart::productOnTheShelf()` put the admin till's
product read two hops out, and `StaffProductRouteInventoryTest` went red: "Listed, but no longer an admin controller that reads
products". The right answer was not to take the controller off the list but to teach the survey the thing it had been blind to:
a hop's own `$this->helper()` is the SAME class in the same file, not a second hop, and `StaffRouteScanner::sourceOfOwnHelpers()`
now reads those bodies, one level only. That is the same family as `9d9ed4d4`, which taught it to follow one delegation hop.

With the blind spot closed the surveys moved, and every move was a true finding:

  - **a route that reads products through a service's own helper.** `POST admin/sales-channels/listings/drafts/{draft}/identify`
    asks the channel's catalogue what our product is; `ListingCatalogLookup::identify()` reads the barcode and code through its
    own `identifiersOf()`, which is `DB::table('products')`. Already scoped (`draft.route:draft`), now counted and listed.
  - **two more order routes of the gateway monitor, and two of the Torod matching.** `reverify` and `rerun-hook` reach an order
    through the monitor's own helpers; the Torod matching reads orders twice -- the city review reads the shipping-address
    snapshots of the HELD shipments whose city is unmapped, and approving a match counts the orders still depending on the
    provider the product has now. All four were already covered by slice 6's rules; the Torod matching needed its order-survey
    row and its place in the exact set of controllers narrowed by another registry.
  - **the abandoned-cart settings page**, whose pending count asks each candidate's orders whether they have already bought.
    Classified `not_needed` with that read named: it lists no order, and the settings family is outside the six slices.
  - **A REAL GAP: `Admin\Fulfillment\IntegrationCenterController`, the provider hub, was in no staff route map and registered no
    scope middleware at all**, while the four screens that hang off it -- M5azn's catalogue, the Torod matching, the provider
    shipments and the live verification -- each register it in their own constructors. So an employee restricted to one market
    reached the hub's readiness report (which counts the platform's products assigned to the provider, in every market), the
    platform's provider API logs, the settings form, the WEBHOOK-SECRET ROTATION, the three syncs and the field maps. Only the
    two invoice-round-trip actions checked `isMasterAdmin()`. Measured, not reasoned: with the middleware commented out, a
    Kuwait employee gets 200 on `GET admin/fulfillment-providers`; with it, 404. Closed the way slice 6 closed Odoo, whose own
    comment records the identical history: every one of the ten actions is `['unavailable']` in `StaffIntegrationRoutes`, a
    REFUSAL and not a narrowing, because there is one connection per provider for the whole installation and nothing in it can
    be told apart by market. An unrestricted employee reaches every screen exactly as before -- the middleware returns before it
    reads a rule when nothing narrows the request -- and the new
    `StaffSliceSixScreensTest::test_the_provider_hub_itself_is_refused_to_a_restricted_employee` drives both halves.

The two surveys of `docs/gcc/GCC-14C-STAFF-COUNTRY-SCOPES.md` now read 51 controllers / 161 product routes (slice 6: 10 and 28)
and 36 controllers / 122 order routes (slice 6: 5 and 15), and the slice-6 registry holds 109 actions.

**A cart id of the panel's own shape.** `VendorPosOwnershipTest` posted to the till with `wf-test-cart` as the session's cart id.
The collapsed variant price reads the counter (that is where `productSubtotal` comes from), and the counter asks who the cart is
for: `CartService::customerOfTheCart()` takes `explode('-', $cartName)[2]` and hands it to `getCustomerInfo(int $customerId)`, so
a third segment that is not a number is a TypeError. Not a defect to fix in production code -- a cart id is written only by
`CartService::getNewCartId()` (`walk-in-customer-<n>`) and by the change-customer action, never by a request -- so the fixture now
uses the shape the panel itself makes, which is what the rest of the file already used.

**And the third survey moved too.** The governance scan -- who may change who may see what -- found two more controllers once it
could read a hop's own helpers, and both are the `not_needed` of its own vocabulary, each with the read named:

  - `SalesChannels\ChannelAccountController`, which reads the admins table for the NAMES of the employees who approved each rung
    of an account's capability ladder and each extra scope, to print them beside the approvals
    (`CapabilityLadder::adminNames()`). It reaches no employee's row as an employee, and the account screens are scoped in
    slice 6 by the market the account sells in. The same answer `StorefrontLegalTextController` and `ContractController` already
    have.
  - `Shipping\ProductDestinationPermissionController`, which reads an employee's ROLE to answer one question: may this employee
    record a regulatory clearance (`RegulatedShippingGate::mayRecordClearance()`). It asks it of the signed-in employee, to
    decide whether to offer the control, and of the `recorded_by` of a stored clearance, to decide whether that clearance still
    counts -- narrowing either by the reader's countries would change whether a parcel may cross a border, not hide anything.
    Its two actions are scoped in slice 1 by the product they name.

The governance survey now reads 13 controllers: 2 master-only, 1 scoped, 8 not needed, 2 out.

## Round 19, seventy-eighth pass -- the quick view, and a priced counter nothing printed

**What was wrong.** `POSController::getQuickView`, the panel of detail a cashier opens over a product before picking a
variant, written twice. Diffed in sequence, the differences were the panel's scope, the panel's partial, and three things
that are not style:

  - **a product that is not there, again.** The vendor copy refused with `abort_if(boolean: !$product, code: 404)`. The admin
    copy had no such line, and handed the null straight to `ProductService::getProductAuthorsInfo(object|array $product)`,
    which is NOT nullable: `must be of type object|array, null given, called in Admin/POS/POSController.php on line 201`, a
    500. Measured twice -- an id matching no row, and no `product_id` at all -- and both were 500 at the admin till and 404 at
    the vendor's. The 404 is what both answer now, as at the add-to-cart since `4067d62c` and at the line's re-pricing since
    `f33d5655`.
  - **the relations each eager-loaded.** The vendor named `digitalProductAuthors.author`; the admin did not and reached the
    same rows LAZILY through `$product?->digitalProductAuthors` inside the author helper. The union is the vendor's list, so
    the answer is the same in fewer queries.
  - **a priced counter nothing printed.** Both copies opened the till session and read the WHOLE priced counter
    (`ensureCartSession()` then `TillCounter::cart()`, which prices every line) to compact a `productSubtotal` into the view.
    Neither panel's partial reads that variable -- `admin-views.pos.partials._quick-view` and `vendor-views`' copy both
    name 31 variables and `productSubtotal` is in neither list, neither has an `@include`, `@each` or `@component`, and no
    other view in the repository renders either file. So every quick view priced the counter for a figure nothing could show.
    What is kept is `ensureCartSession()`, which is not a read at all: it writes the cart id when the session has none.

**What came off the controllers.** `Admin\POS\POSController` is 227 lines and `Vendor\POS\POSController` 243, from 249 and
266 before this pass and 407 and 415 when this campaign started. Three dependencies go with the method from BOTH:
`AuthorRepositoryInterface`, `PublishingHouseRepositoryInterface` and `ProductService` are injected by neither controller any
more, and imported by neither.

**A shelf that could not be quick-viewed.** The first measurement was nine red of twelve, and eight of those were the
fixture: `BuildsPosSchema`'s `reviews` had no `rating` column (`no such column: rating`, from the `rating` relation's
`avg(rating)`), and the harness had no `brands`, `categories`, `tags`, `product_tag`, `authors`, `digital_product_authors`,
`publishing_houses` or `digital_product_publishing_houses` at all (`no such table: tags`). The till's shelf now carries the
catalogue tables AROUND a product as well as the product row, with the columns of `BuildsProductCatalog` -- the repository's
own other definition of each -- which is how the same file already explains its `stock_movements`. With them the two
remaining reds were exactly the two the diff predicted, and nothing else.

The new tables then went red in a guard of their own, which is the point of having it:
`FixturesKeepProductionsNullabilityTest` counted five more columns disagreeing with production about whether they may be
empty (25 to 30 for this file, 708 to 711 laxer overall). Closed the way that guard asks and not by raising its ceiling --
each column has production's own nullability now, read from its own migration: `tags.tag`, `authors.name` and
`publishing_houses.name` are NOT NULL there, and the two join tables' `product_id` IS nullable, which `BuildsProductCatalog`
has the other way round in all five. The file is back to 25 and the overall count to 708.

**The runs.** Run A, `tests/Feature/Pos` with the architecture
guards: **620 passed, 150 skipped, 2,998 assertions**. Run B, the vendor-ownership security file with the whole of
`tests/Feature/StaffScope`: **863 passed, 12 skipped, 21,479 assertions**. Both on the committed tree, after the nullability
fix, with no reds in either.

`Pos\TheTwoTillsQuickViewALineAlikeTest` is 12 statements and 19 assertions, written before the collapse and against each
panel's own route: the product renders, the panel renders its OWN Bootstrap generation of the partial (`data-bs-dismiss`
against `data-dismiss`), a missing id and a missing parameter are refused at both tills, the admin till quick-views a
seller's product because its shelf is the whole catalogue on purpose, the vendor till does not quick-view the in-house
shop's, and a digital product comes back with its author list.

**And two findings the reading turned up, neither of them this pass's work.** Both are written up in full with their
evidence, and each wants its own increment:

  - **the admin till's shelf.** Its catalogue and its search both filter `added_by => 'in_house'`, which
    `ProductRepository::getListWhere()` translates to `where added_by = 'admin'`, and the money of an admin till sale goes
    to the in-house shop: `OrderService::getPOSOrderData()` writes `orders.seller_is = 'admin'`, and
    `OrderManager::getAddOrderTransactionsOnGenerateOrder()` reads that to pick the shop the `order_transactions` row pays.
    But `TillProductScope::whereOf(Admin)` is EMPTY, so the four single-product reads accept a SELLER's product: the stock
    comes off the seller's product and `order_details.seller_id` names the seller while the order says `seller_is =
    'admin'`. The green statement
    `test_the_admin_till_quick_views_a_sellers_product_because_its_shelf_is_the_whole_catalogue` is that behaviour
    measured, and the next pass flips it with the reproducer first.

    **Correction, written the moment it was checked:** the sentence above said at first that the in-house shop is PAID for
    such a sale, through the `order_transactions` row. That is wrong, and the pass that follows this one is what caught it.
    `OrderManager::getAddOrderTransactionsOnGenerateOrder()` is called from ONE place, `OrderManager::generateOrder()` --
    the web and API checkout -- and the till does not go through it: `TillSaleWriter` writes its order row from
    `OrderService::getPOSOrderData()` directly and writes NO transaction row, which is why `order_transactions` is not in
    `BuildsPosSchema` at all and no till test has ever missed it. So the shop that is paid is not the question here; what
    is measurable is that one sale is recorded as the in-house shop's by `orders.seller_is` and as the seller's by
    `order_details.seller_id`, that the stock leaves a product the admin till's own catalogue never offered, and that
    `SellerOrderBreakdownService` reads a transaction row the till never wrote. The claim is narrower than it was and it
    is still a defect.
  - **the admin's POS order details.** `Admin\POS\POSOrderController::index` is the vendor's method copied whole, gate
    and all: it reads `auth('seller')->id()`, looks a VENDOR up by it, and refuses when `$vendor['pos_status'] == 0`. On
    the admin panel that id is null, no row matches, and `null == 0` is true -- so the screen always warns
    `access_denied!!` and redirects, and `admin-views.pos.order.order-details` is never rendered by it. The admin till
    itself asks no such question. Nothing in the views or the admin JavaScript links the route.

## Round 19, seventy-ninth pass -- the admin till sold a seller's product, and one sale had two owners

**What was wrong.** `TillProductScope::of()` and `::whereOf()` answered an EMPTY filter for the admin panel, so the four
till reads that accept ONE named product -- the add-to-cart, the quantity change, the variant price and the quick view --
accepted ANY product in the catalogue, including a seller's. The admin till's own screens never offered one:
`Admin\POS\POSController::index` forces `$filter['added_by'] = 'in_house'` and `getSearchedProductsView` filters the same,
which `ProductRepository::getListWithScope()` turns into `where added_by = 'admin'` through
`ProductTrait::isAddedByInHouse`. The empty scope was never a decision either -- the class's own comment said it was
derived from what the admin copies happened to pass, which was no filter at all.

**What that recorded.** Measured with a throwaway probe before the fix, driving a seller's product (`user_id` 7, ten units)
on to the admin counter and selling two of it:

```
orders.seller_is='admin'  orders.seller_id=1  |  order_details.seller_id=7  |  stock_left=8  |  transactions_table=absent
```

One sale, two owners: the order says the in-house shop's, the line says the seller's, and the units came off the seller's
product. `SellerOrderBreakdownService` reads a transaction row for such a sale and the till writes none, so nothing
reconciles it either. What this is NOT is a payout defect: a till sale writes no `order_transactions` row at all
(`OrderManager::getAddOrderTransactionsOnGenerateOrder()` has one caller, `generateOrder()`, the web and API checkout), so
no money moved to the wrong shop -- the record did.

**The fix.** Two words, in the one place that decides whose goods a till may sell: `of(Admin)` is
`['added_by' => 'in_house']`, the spelling `getListWithScope()` understands, and `whereOf(Admin)` is
`['added_by' => 'admin']`, the column's own value, for the reads that hand `params` to `where()` untouched. Five callers
already go through it -- `TillCounter::cart()`, `TillCart` twice, `TillSaleWriter` twice -- and
`Unit\Architecture\TheTillCalculatorHasOneOwnerTest` holds them there, so there is still no second place with an opinion.

`Pos\TheAdminTillSellsOnlyTheInHouseShopsGoodsTest` is 7 statements and 10 assertions, written red first (5 red of 7) and
green after: the in-house product still goes on the counter; a seller's is 404 at the add-to-cart, the quick view, the
variant price and the quantity change; a sale writes no line for it and leaves its ten units alone; and a lawful sale
records `orders.seller_is = 'admin'` with `order_details.seller_id = 0`, one owner on both rows.

**Ten other statements went red, and every one was a fixture that had given a till goods it may not sell.** None was
weakened to pass:

  - `Pos\PosStockDecrementOrderTest` -- its three products are the shared world's, which builds them `added_by = 'seller'`,
    so the admin data set took no stock at all. A `giveTheThreeProductsTo()` helper now hands them to the panel under test.
    What that file is about, the ORDER the three rows are locked in, is the same either way.
  - `Pos\TheSixTillsPriceOneCartAlikeTest` -- six red. Its admin expectation (`countItem` 2, `totalQuantity` 5,
    `subtotal` 320.0) was the whole two-line cart, half of it a seller's; it is the in-house line alone now (1, 2, 200.0),
    and the shape statement puts the panel's own product on the counter. The docblock's "an admin till prices either" is
    replaced by "each till prices the goods of the shop whose till it is", with the reason beside it.
  - `Pos\TheTillScreenSurvivesAnUnpublishedTaxModuleTest` -- three red, both its data sets sessioning a line for product 1,
    which the shared world builds as the seller's. A `giveProductOneTo()` helper gives it to the panel under test, by the
    same reasoning: what is under test there is the tax row.
  - `Pos\TheTwoTillsQuickViewALineAlikeTest` -- the one statement of pass 78 that characterized the old behaviour,
    `..._because_its_shelf_is_the_whole_catalogue`, asserting a 200. Flipped to a 404 with its old name and its reason
    recorded in a docblock rather than deleted, which is how a characterization statement is meant to change.

**The runs.** Run A, `tests/Feature/Pos` with the architecture guards: **627 passed, 150 skipped, 3,007 assertions**. Run B,
the vendor-ownership security file with the whole of `tests/Feature/StaffScope`: **863 passed, 12 skipped, 21,479
assertions**. No reds in either, on the tree this pass commits.

**Two findings carried forward, re-measured by this pass's reading and not folded into it.** `Vendor\POS\POSOrderController`
has an `index` and a `getOrderDetails` that NOTHING routes -- the vendor POS route group registers `placeOrder`,
`cancelOrder` and `getAllHoldOrdersView` and no fourth action -- and `getOrderDetails` reads an order by id with no owner
scope at all, where the panel's live screen (`Vendor\Order\OrderController::getView`) asks
`['id' => $id, 'seller_id' => $vendorId, 'seller_is' => 'seller']` and refuses with `Order_not_found`. The admin's
`POS\POSOrderController::index` is that same method copied, gate and all: it reads `auth('seller')->id()` on the ADMIN
panel, finds no vendor row, and `null == 0` holds, so `POST admin/pos/order-details/{id}` -- which is routed, and which
`StaffOrderRoutes` already gives the rule `order.route:id` -- always warns `access_denied!!` and redirects. Nothing in the
views or the admin JavaScript links it, and the admin till itself asks no such question. One increment, next.

## Round 19, eightieth pass -- a receipt screen that could not be drawn, in two copies

**What was wrong.** `POST admin/pos/order-details/{id}`, the route a cashier would follow to read a past counter sale, answered
every reader with a redirect and nothing else. `Admin\POS\POSOrderController::index` was the vendor's method copied whole, gate
and all: it read `auth('seller')->id()`, looked a VENDOR up by that id, and refused when `$vendor['pos_status'] == 0`. On the
admin panel the id is null, no vendor row matches, and `null == 0` holds -- so the body always warned `access_denied!!` and
redirected. Measured: **302 to `/`**, for an order that exists, at a panel whose till asks no such question anywhere else
(`Admin\POS\POSController::index` has no seller gate).

And with the gate removed it still could not draw the screen. The body passed `order` and nothing else, where
`admin-views.pos.order.order-details` reads three more variables; measured in order, each one at a time:
`Undefined variable $previousOrder`, then `$nextOrder`, then `$totalDelivered`. A 500 instead of a 302.

**The screen already has an owner that fills it.** `Admin\Order\OrderController::getView`, at `admin/orders/details/{id}`,
chooses that same view for a POS order (`$order['order_type'] === 'default_type' ? 'admin-views.order.order-details' :
'admin-views.pos.order.order-details'`), composes the twenty variables it reads, and refuses an order that is not there with
`Order_not_found`. So the till's route forwards there rather than keeping a second, half-filled copy:
`redirect()->route('admin.orders.details', [$type])`, measured as a **302 to `/admin/orders/details/{id}`**. `index()` stays
because {@see App\Contracts\ControllerInterface} requires it of every controller. A reader whose employee role carries `pos` but
not `orders` is refused at the forward's destination by `module:orders`, which is the panel's own permission system answering and
not this method's question -- `generate-invoice` is the route that chose to widen its own module list for the till, and it was
left as it is.

**The vendor's copy was worse, and reached by nothing at all.** `Vendor\POS\POSOrderController::getOrderDetails()` was routed by
no route and called by nothing but its own unrouted `index()` -- the vendor POS group registers `placeOrder`, `cancelOrder` and
`view-hold-orders` and no fourth action. It named `POSOrder::ORDER_DETAILS[VIEW]`, and `App\Enums\ViewPaths\Vendor\POSOrder`
declares `ORDER_PLACE`, `CANCEL_ORDER` and `HOLD_ORDERS` only, so the view line was an undefined constant: the method could not
have rendered anything whatever reached it. It also read the order by **id alone**, where the panel's live screen
(`Vendor\Order\OrderController::getView`) asks `['id' => $id, 'seller_id' => $vendorId, 'seller_is' => 'seller']` and refuses
what is not that seller's. It is deleted, and `index()` forwards to `vendor.orders.details` the same way.

**What came off the two controllers.** `OrderRepositoryInterface` and `VendorRepositoryInterface` are injected by neither POS
order controller any more, and `ToastMagic` is imported by neither: the one refusal either of them made was the copied gate's.

`Pos\TheTillsReceiptScreenHasOneOwnerTest` is 5 statements and 10 assertions: the admin route forwards to the owner for a real
sale's id, no reader is refused with the vendor guard's warning any more (the toast bag is read, not only the status), the
vendor's `index` forwards to its own SCOPED screen, the deleted copy is gone and the constant it named is still undeclared, and
neither till file renders either receipt view itself -- which is how a second half-filled copy arrives.

`Support\StaffOrderInventory`'s reason for this controller said it "reads a POS order by id"; it now says it forwards a reader
to the orders screen, which the `order.route:id` rule of `StaffOrderRoutes` narrows before the forward. That rule is unchanged,
and `StaffScope\StaffOrderRoutesTest` with `StaffOrderRouteInventoryTest` is **45 passed, 2,704 assertions** on it.

**The runs, and the one red the inventory change caused.** The first pair found it: `StaffScope\StaffScopeDocTest`'s
`test_every_controller_of_the_order_survey_is_in_the_doc_with_its_counts` goes red when a reason in the inventory and the row in
`GCC-14C-STAFF-COUNTRY-SCOPES.md` stop matching, which is what it is for. The sentence lives in TWO inventories --
`StaffOrderInventory` and `StaffProductInventory`, the second with a longer tail about the delegation hop -- and in two rows of the
doc. All four say the same thing now, and the targeted run (`StaffScopeDocTest`, `StaffProductRouteInventoryTest`,
`StaffOrderRouteInventoryTest`) is **50 passed, 1,441 assertions**. Run A, `tests/Feature/Pos` with the architecture guards:
**632 passed, 150 skipped, 3,017 assertions**. Run B, the vendor-ownership security file with the whole of
`tests/Feature/StaffScope`: **863 passed, 12 skipped, 21,479 assertions**. No reds in either, on the tree this pass commits.

## Round 19, eighty-first pass -- one panel of held carts and one cancel, not two of each

**What was duplicated.** The two POS order controllers each carried `cancelOrder` and `getAllHoldOrdersView`, the pair of
actions behind the till's "hold orders" drawer, and each carried the protected `getHoldOrderCalculationData` the two read the
figures through. Extracted and compared line by line, the two copies of each action differ in exactly two things: the ORDER of
three statements that read nothing of each other's (the admin counts the held carts before it lists the cart names, the vendor
after), and the partial's namespace -- the admin names the string `'admin-views.pos.partials._view-hold-orders'`, the vendor
`POSOrder::HOLD_ORDERS[VIEW]` and `POSOrder::CANCEL_ORDER[VIEW]`, and `App\Enums\ViewPaths\Vendor\POSOrder` declares both of
those as the one file `vendor-views.pos.partials._view-hold-orders`. Nothing else: the same session removal, the same
case-insensitive `str_contains` over each held cart's customer name, the same three JSON keys.

**Measured first, collapsed second.** `Pos\TheTwoTillsHoldCartsAlikeTest` is 8 statements and 32 assertions, written and run
green BEFORE the collapse and unchanged by it. Three carts in the session -- a walk-in at the counter, Dana's held with three
units, Omar's held with two -- and it pins, for each panel and through the panel's own route: that the drawer comes back with
both held carts, their customers' names and their figures, and `totalHoldOrders` 2, while the cart at the counter is not drawn
(the partial draws only what is marked `customerOnHold`); that each panel draws its OWN partial, by the marker only that Blade
tree has (`bg-warning`/`bg-danger` at the admin's, `btn-soft-warning`/`btn-soft-danger` at the vendor's); that the cashier's
search box keeps Dana and drops Omar; and that cancelling one held cart takes that cart out of the session and leaves the other
held cart and the counter's cart where they were.

**One owner.** `Services\Pos\TillCart` now answers both: `heldCartsPanel(Request, LedgerActor)` and
`cancelHeldCart(Request, LedgerActor)`, with three private helpers under them -- the counter read through
`TillCounter::heldCarts()`, the cashier's search, and the partial, whose Blade tree `TillViews::of()` chooses from the ledger
actor exactly as the rest of this service already does. Each controller's action is one line of delegation naming its own panel,
`getHoldOrderCalculationData` is deleted from both, and with it the last reason either of them had to inject `POSService` or
`TillCounter`: both constructors are now `(TillSaleWriter, TillCart)`. The redundant `!== false` on a
`str_contains` went with the move.

**Two readers of the deleted method, both in the test tree.** `PosTillTestCase::priceTheCounterWith()` reached a till's own
counter read through `getCartData()` where a till declared one and `getHoldOrderCalculationData()` where it did not; that second
branch is dead now, and is gone. `Pos\TheSixTillsPriceOneCartAlikeTest` drove all six copies of the old calculation through that
helper; the two SALE controllers hold no counter read to drive any more, so its provider is the four SCREEN controllers and its
per-panel agreement statement compares two copies instead of three. The class keeps its name because the name says what was
measured -- six copies of one calculation, collapsed -- and the docblock records where the other two panels' figures are
measured now, which is the new test above, through their routes.

**The architecture guard was reshaped, not relaxed.** `Architecture\TheTillCalculatorHasOneOwnerTest` held one delegation per
controller file; a file can now declare several, so `DELEGATES` maps each file to a LIST of (method, call) pairs and the four
statements that walk it walk the list. `getHoldOrderCalculationData` joins `getCustomerCartData` and `calculateCartItemsData` in
`TAKEN_OVER`, the names no controller may declare again. **11 passed, 32 assertions.**

**The suite caught my own slip, which is the point of it.** The script that trimmed the vendor controller's docblocks walked back
one docblock too far and took `placeOrder` with it; `tests/Feature/Pos` answered with about a dozen
`BadMethodCallException: Method App\Http\Controllers\Vendor\POS\POSOrderController::placeOrder does not exist`. Restored verbatim
from `git show HEAD:`, and re-measured.

**The runs.** Run A, `tests/Feature/Pos` with the architecture guards: **634 passed, 150 skipped, 3,001 assertions**. Run B, the vendor-ownership security file with
the whole of `tests/Feature/StaffScope`: **863 passed, 12 skipped, 21,479 assertions**. No reds in either, on the tree this pass commits.

## Round 19, eighty-second pass -- one product search for the till, not two

**What was duplicated.** `POSController::getSearchedProductsView`, the cashier's search box, was twenty-one lines in each panel --
the last product read of the pair, after the two cart reads of pass 77 and the quick view of pass 78. Diffed in sequence, three
differences:

  1. whose goods: `['added_by' => 'in_house']` at the admin's, `['added_by' => 'seller', 'seller_id' => auth('seller')->id()]` at
     the vendor's, which is `Services\Pos\TillProductScope::of()` exactly -- the admin half of that rule being what pass 79
     settled and measured;
  2. the partial: `admin-views.pos.partials._search-product` against `POS::SEARCH[VIEW]`, the same file under `vendor-views`. The
     two are genuinely different markup -- the vendor wraps the rows in `<ul class="list-group list-unstyled gap-3">` and prints a
     `Brand Name` label, the admin prints an `SKU :` line and the product's country tag -- and `.claude/rules/auction-ui.md`
     forbids copying markup between the two trees, so both stay and `TillViews::of()` chooses;
  3. the vendor also filtered `'status' => 1` and eager-loaded `['clearanceSale' => fn ($q) => $q->active()]`. **Neither of those
     did anything.** Both copies pass `scope: 'active'`, and `Product::scopeActive()` already does `->where(['status' => 1])`
     (`app/Models/Product.php:264`), so the filter narrowed nothing; and neither `_search-product` prints a price, a discount or a
     clearance sale (29 and 30 lines, diffed), so the relation was a query and not a figure. The filter is not carried, the
     relation is not carried, and the QUICK VIEW's own clearance load -- which its partial does read -- is untouched.

**Measured first.** `Pos\TheTwoTillsSearchTheirOwnShelfAlikeTest` is 12 statements and 53 assertions, green BEFORE the collapse and
unchanged by it, driving each panel's own route: a till finds its own shop's product (count, the `id` the screen pre-selects, the
row's `data-id`), does not find the other shop's, does not find its own product once it is unpublished (which is the `status` filter's
redundancy measured rather than asserted in prose), finds its own by code and by barcode, answers `No Product Found` for a word that
matches nothing and pre-selects nothing, and draws the result in its own panel's list.

**That file registers one database function, and says why.** The search's ordering clause is
`orderByRaw("CASE WHEN name LIKE ? THEN 1 ELSE 2 END, LOCATE(?, name), name")`. `LOCATE` is MySQL's and MariaDB's; the harness engine
has none, so every search answers **500** here whatever the controller does -- measured:
`SQLSTATE[HY000]: General error: 1 no such function: LOCATE`. The test gives SQLite the same function by its definition (the 1-based
position of the needle, or 0) and leaves the clause exactly as production sends it. Nothing else is shimmed, and this is a harness
limit rather than a defect: the two engines CI runs this suite on both have `LOCATE`.

**One owner.** `TillCart::searchTheShelf()` is that method once, beside `quickView()`, and each controller's action is one line naming
its own panel. Two imports went dead with the move and are gone: the vendor's `ViewPaths\Vendor\POS` (its only use was the search's
view) and the admin's `ToastMagic`, which that file had already stopped using before this pass.
`Architecture\TheTillCalculatorHasOneOwnerTest`'s register carries the new pair for both panels: **11 passed, 34 assertions.**

**The runs.** Run A, `tests/Feature/Pos` with the architecture guards: **646 passed, 150 skipped, 3,056 assertions**. Run B, the
vendor-ownership security file with the whole of `tests/Feature/StaffScope`: **863 passed, 12 skipped, 21,479 assertions**. No reds in
either, on the tree this pass commits.

## Round 19, eighty-third pass -- the vendor till's cart panel came back as the admin's, and a cashier could not then ring the sale up

**What was wrong.** `Vendor\POS\POSController::changeCustomer` rendered its `cart_view` from
`view('admin-views.pos.partials._cart', ...)` -- the ADMIN panel's cart partial, the same string the admin copy names. Every other
vendor till action renders `vendor-views.pos.partials._cart` (`removeCart` does, `POS::CART[VIEW]` names it, and
`vendor-views.pos.partials._cart-summary` includes it), so one action of the pair disagreed with the rest of its own till.

It is not cosmetic. `public/assets/back-end/js/vendor/pos-script.js:146` does `$("#cart-summary").empty().html(data?.cart_view)`,
and `#cart-summary` is the div the vendor's own cart partial lives in. So after a vendor cashier picked a customer, the cart panel on
the screen was the admin's: its form is `action="{{ route('admin.pos.place-order') }}"`, a route in the group
`['prefix' => 'admin', 'as' => 'admin.', 'middleware' => ['admin', 'actch:admin_panel']]` that a signed-in seller is not admitted
to, so **Place Order posted the sale at the admin panel** and the cashier could not complete it until the page was reloaded. The same
markup carries Bootstrap 5 collapse attributes (`data-bs-toggle`/`data-bs-target`) into a Bootstrap 4 page, so the item list could
not be collapsed either -- which is exactly what `.claude/rules/auction-ui.md` forbids: the two themes are separate and markup is
never copied across.

**Measured, before anything was changed**, through each panel's own route with a line on the counter and customer 55 picked:

```
admin   cart_view   action=/admin/pos/order-place   data-bs-toggle   18,154 bytes
vendor  cart_view   action=/admin/pos/order-place   data-bs-toggle   18,154 bytes
```

The same bytes to the character. `Pos\TheTwoTillsChangeTheCounterCustomerAlikeTest` is 12 statements and 34 assertions, and two of
them -- the vendor's `cart_view` form action and its collapse attribute -- were RED on the tree that measured this and are green on
this one. The other ten pin what already held: the header carries the chosen customer's name and telephone, each panel's header is
its own partial (the admin's name line has `class="text-dark fw-semibold"`, the vendor's `class="fw-semibold"`), the counter moves to
`saved-customer-55`, and a customer id of 0 opens a walk-in counter rather than being read as customer zero.

**One owner, and the fix is the collapse.** `TillCart::changeTheCounterCustomer()` is that method once; each panel's header and each
panel's cart partial are chosen from the ledger actor, and each controller's action is one line naming its own panel. The header's
FILE name carries the panel's name as well as its tree (`_admin-pos-customer-info` against `_vendor-pos-customer-info`), so
`TillViews::customerHeaderOf()` spells that once beside `TillViews::of()` rather than at the call site.
`Architecture\TheTillCalculatorHasOneOwnerTest`'s register carries the new pair for both panels: **11 passed, 36 assertions.**

**Found while reading, not acted on:** both `POS\CartController`s still declare `getCustomerDataFromSessionForPOS()` and nothing in
either file calls it any more -- the four screen controllers' own header read, which `TheTillCalculatorHasOneOwnerTest::HEADER_READERS`
requires of all four. It belongs to the pass that collapses the CartControllers' own remaining twins (`removeCart`, `changeCart`,
`addNewCartId`, `clearSessionCartIds`), which is where that list has to move with it.

**The runs.** Run A, `tests/Feature/Pos` with the architecture guards: **658 passed, 150 skipped, 3,092 assertions**. Run B, the
vendor-ownership security file with the whole of `tests/Feature/StaffScope`: **863 passed, 12 skipped, 21,479 assertions**. No reds in
either, on the tree this pass commits.

## Round 19, eighty-fourth pass -- one of each for the cart tabs, and a till that said "cleared" with no counter to clear

**The last four twins of the pair.** `POS\CartController`'s four cart-tab actions -- take a line off the counter
(`removeCart`), clear it (`clearSessionCartIds`), resume a tab put aside (`changeCart`) and open a new one (`addNewCartId`) --
existed twice, once per panel. Three of them differed in a name and nothing else:

```
removeCart      the cart partial     admin-views.pos.partials._cart   against   vendor-views.pos.partials._cart
changeCart      the redirect route   admin.pos.index                  against   POS::INDEX[ROUTE] = vendor.pos.index
addNewCartId    that same route, and the one real comment of the four
```

`addNewCartId`'s comment is the reason the method is not two lines: `session(SessionKey::CURRENT_USER)` is unset until a till
has had its first cart, and `session(null)` answers the SessionManager rather than null, so `count($cart)` on a fresh till was
a fatal and a new tab could never be opened there. The guard and the comment moved with the method.

**The fourth was not a twin, and the admin's half had a hole of its own.** The admin copy refuses an already-empty counter
(`Cart is already empty`, early return) and flashes `Cart_has_been_cleared` when it clears one; the vendor copy did neither --
it forgot the three session keys and redirected in silence, whether or not there was anything on the counter. Measured at both
tills before anything moved:

```
admin   line on the counter   success  Cart has been cleared      counter emptied
admin   nothing at all        success  Cart has been cleared      nothing to empty
vendor  line on the counter   (no flash)                          counter emptied
vendor  nothing at all        (no flash)                          nothing to empty
```

The third line is the defect inside the better copy. Its guard reads `session()->get($cartId, [])` with `$cartId` null on a
till whose session holds no counter at all, and `session()->get(null, [])` answers the WHOLE session rather than the default,
which is never empty -- so the refusal never fired and a cashier was told a cart had been cleared when there was no cart and
no counter. `$cartId ? session()->get($cartId, []) : []` is the whole fix: a counter that is not there is an empty counter.

**One owner.** `TillCart::removeLine()`, `clearTheCounter()`, `resumeTab()` and `openANewTab()` are those four methods once,
each taking the panel as a `LedgerActor`, and each controller action is one line naming its own panel. The three redirects
needed the panel's route name rather than its view name, so `Services\Pos\TillRoutes::of()` spells that prefix once --
`admin.` against `vendor.` -- beside `TillViews::of()`, instead of a ternary in four places. The vendor till GAINS the two
clear messages; nothing else about any of the four changes.

`Pos\TheTwoTillsKeepTheirCartTabsAlikeTest` is 14 statements and 60 assertions, written and run against both panels' own
routes BEFORE the collapse: twelve were green then, and the two the vendor's silent clear failed are green now. It pins the
variant as part of a line's identity (two lines of one product in different variants sit on the counter together, and only
the one named comes off), the three session keys a clear forgets, the two `customerOnHoldStatus` calls a resume makes around
its session write, and that a new tab on a till with no cart at all is refused rather than fatal.

**And the header read nothing called.** Both CartControllers still declared `getCustomerDataFromSessionForPOS()`, which the
eighty-third pass noted and left: with the four actions gone, nothing in either file calls it, so both copies are deleted and
the two files leave `TheTillCalculatorHasOneOwnerTest::HEADER_READERS`, which is now the two `POSController::index` screens
that print a header. The register carries the four new pairs for both panels, and the statement that a till declaring the
read without calling it is refused keeps the deletion from coming back. Both constructors are down to the two services
(`TillCounter`, `TillCart`); `CustomerRepositoryInterface`, `SessionKey`, `CartService`, `CalculatorTrait`, `ToastMagic` and
the two PSR container interfaces left the admin file, those and `CustomerTrait` the vendor one, each checked unused by
grepping every method of the two traits against both files.

**A second census named the two deleted copies, and the first run A is what said so.** Deleting them took
`Pos\AFreshTillSessionShowsAWalkInCustomerTest` down with nine reds -- eight `BadMethodCallException`s, because that file drives the
read on each copy by binding a closure into the controller, and one on its own census of where the read is declared. It is the file
that measured the two crashes in the first place, and its list was the four screens too. Its provider and its census are the two
`POSController` panels now, with the reason in the docblock: the hardened reading is `CartService::customerAtTheCounter()`, every
copy left is a one-line request to it, and the cart partial those four actions re-render asks `TillCart` for the header rather than
the controller. **9 passed, 13 assertions** after that. Worth recording plainly: a deletion the architecture guard was happy with was
caught by a second guard in another directory, and only a full shard run reads both.

**The runs.** Run A, `tests/Feature/Pos` with the architecture guards: **664 passed, 150 skipped, 3,148 assertions** (the first
attempt was 663 passed with the nine reds above, on the tree before the census was corrected). Run B, the vendor-ownership security
file with the whole of `tests/Feature/StaffScope`: **863 passed, 12 skipped, 21,479 assertions**. No reds in either, on the tree this
pass commits.

## Round 19, eighty-fifth pass -- the add form carried two refusals' words and made neither, and a wider run found 22 reds

**The bound that was only ever a message.** `ProductAddRequest::rules()` validated the product code as `['required',
'regex:/^[a-zA-Z0-9]+$/', uniqueRuleForCode]` -- no minimum, no maximum -- while its own `messages()` has carried BOTH
`code.max` ("please_ensure_your_code_does_not_exceed_20_characters") and `code.min`
("code_with_a_minimum_length_requirement_of_6_characters") from the first commit. Two refusals the form had the words for and
never made. Both add screens carry `minlength="6"` on the input
(`admin-views/product/add/_general-setup.blade.php:192`, `vendor-views/product/add/_general-setup.blade.php:177`), which is the
browser's rule and which a plain POST ignores.

The other live write paths bound it, which is what makes the gap a defect rather than a choice:

```
panel add       ProductAddRequest:57              required  regex  --      --      unique(country)
panel update    ProductUpdateRequest              required  regex  --      max:20  unique(country)
seller API v3   v3/seller/ProductController:610   required  regex  min:6   max:20  unique(country)   add
seller API v3   v3/seller/ProductController:1068  required  regex  min:6   max:20  unique(country)   update
```

So a product the panel created with a forty-character code can be saved again from nowhere: the panel's own edit form refuses
it on `max:20`, and seller API v3 refuses it at both ends. `min:6|max:20` is on the add form now, and the comment beside it
says where the bound comes from.

**The edit form deliberately gains no minimum.** A bound on the add form governs rows not yet written; a bound added to the
edit form would strand a row written before it existed, and the panel is the last editor a short-coded product has.
`test_the_edit_form_refuses_a_code_past_twenty_and_still_carries_a_short_one` is that decision written down, so a later change
has to argue with it rather than discover it.

`Catalog\ProductFormGatesTest` is where this belongs -- its `addErrors()`/`updateErrors()` harness and its
`test_the_other_rules_of_the_code_are_unchanged` already pin the regex on both forms -- and it grew six statements: three
measured RED before the rule (five characters, one character, twenty-one characters), two that hold both ends of the bound
inside it (six and twenty exactly), and the edit form's. **21 passed, 38 assertions**, from 18 passed and 3 failed.

**Not touched, and already decided:** the two `Requests/API/v3/Product{Add,Update}Request` classes repeat the rule with a
GLOBAL `unique:products`, and they are imported by `RestAPI/v3/seller/ProductController` and never type-hinted.
`docs/gcc/GCC-14B-COUNTRY-SCOPED-CODES.md:395` item 12 and `docs/gcc/audits/2026-11-16-sku-barcode-lookup-map.md:31` both
record them as dead and deliberately left alone, and `Catalog\ProductCodeLookupGuardTest` holds them in its register. Seller
API v2's two code rules are the other asymmetry in the family -- its add applies no regex at all and its update demands
`numeric` where every other path accepts letters -- and it is legacy; neither is this pass's.

**And the run that proved it found 22 reds that are nobody's pass.** `tests/Feature/Catalog` with `tests/Feature/Storefront`:
**6,607 passed, 6 skipped, 37,390 assertions, 22 failed**. Catalog is clean; all 22 are in `Storefront`, in four files, and
all of them are one cause: `Storefront\PosOrderRecordsItsMarketTest`, `TheTillPricesItsCartInItsOwnMarketTest`,
`TheTillsReceiptAndHeldCartsPrintTheirOwnMoneyTest`, `PosSingleCompanyTest` and `OrderMoneyRowCurrencyTest` drive the ADMIN
panel till over products their world inserts as `added_by => 'seller'` (`tests/Support/BuildsPosSaleWorld.php:43`, written for
the seller app's till), and the admin till has refused a seller's goods since `TillProductScope` landed -- the sale is refused
by design, so the order is never written and every assertion about it fails. Each file's VENDOR data set passes. Measured with
this pass's change stashed, so it is not this pass's: `PosOrderRecordsItsMarketTest` is 3 failed and 3 passed either way.

Worth saying plainly rather than burying: the two standing shards (`Feature/Pos` with the architecture guards, and the
vendor-ownership file with `Feature/StaffScope`) do not read `Feature/Storefront`, so this family has been red on the branch
for several passes while every pass reported its own shards green. The next pass closes the 22 and widens what a pass runs.


## Round 19, eighty-sixth pass -- five till worlds sold a seller's goods at the admin till, which the code refuses

**What the wider run found.** 22 reds, all in `tests/Feature/Storefront`, all one cause.
`tests/Support/BuildsPosSaleWorld.php` inserts its two products as `added_by => 'seller', user_id => <the world's seller>` --
it was written for the SELLER APP's till -- and five files drive the ADMIN panel's till over that world.
`Pos\TillProductScope::of(Admin)` is `['added_by' => 'in_house']`, so the admin till refuses a seller's goods: no order is
written, and every assertion about the sale fails for a reason that has nothing to do with what the case is about. Each
file's VENDOR data set passed throughout.

```
TheTillsReceiptAndHeldCartsPrintTheirOwnMoneyTest   7   "the counter sale did not go through, so there is no receipt to print"
TheTillPricesItsCartInItsOwnMarketTest              6
PosSingleCompanyTest                                4   admin answered `error` where the case expects `success`
PosOrderRecordsItsMarketTest                        3   "the sale went through" -- 0 orders
OrderMoneyRowCurrencyTest                           2   "The admin till wrote no order, so there is nothing to read a currency off."
```

**Two of them were worse than red: they were PASSING for the wrong reason.**
`PosSingleCompanyTest::test_the_admin_till_refuses_a_sale_of_two_countries_before_it_takes_anything` and
`test_the_admin_till_refusing_a_mixed_wallet_sale_leaves_the_wallet_alone` assert that the till answered `error` and wrote
nothing. Both held -- but on the ownership refusal, not on the two-country rule they exist to prove. A case that asserts a
refusal and not WHICH refusal passes the moment anything refuses, which is why the fix has to reach the green cases as well
as the red ones.

**The correction is the fixtures, not the rule.** Each till sells the goods of its own shop and no row can belong to two
shops at once, so the world is re-owned for the till a case drives. One owner for that choice rather than five copies:

  - `BuildsPosSaleWorld::theCountersGoodsBelongToTheShopOf($tillClass)` -- the in-house shop for a controller under
    `Http\Controllers\Admin`, the world's seller otherwise. The three cases that use the world ask for it inside the one
    driver each of them already has (`aCounterSaleOf`, `theHeldCartListOf`, `theCartScreenOf`, `sellThrough`), so every
    statement is covered by one line apiece and no provider changed.
  - `BuildsOrderMoneyRowCurrency::giveTheTillItsOwnStock()` takes the till, because its panel driver already knows it as
    `'admin'|'vendor'`.
  - `PosSingleCompanyTest` sells at all three tills inside single cases, so it re-owns between them with the two methods it
    already had (`ownTheProductsInHouse`, `ownTheProductsBy`), and the stale sentence in its own docblock -- "The admin till
    filters nothing, so it sells the same two rows either way" -- is replaced by what is true now.

**One measured figure moved, and was re-measured rather than adjusted.**
`PosSingleCompanyTest::test_one_saudi_line_costs_each_till_the_queries_it_costs_today` pinned 26/25/26 and now pins
25/26/26. The ownership writes are arranged OUTSIDE the counted closures, so no fixture statement is counted. Listing both
sales' statements side by side says what differs: the admin's sale does not run `select * from sellers` -- an in-house sale
has no seller to look up -- and the vendor's carries both that read and `select id from orders order by id desc limit 1`,
which the order-id picker costs once the orders table has a row in it. The sum of the three is 77 either way. The earlier
figures were measured with the admin till selling a SELLER's product, which it no longer may, so the two are not
like-for-like and the docblock now says so.

**Why this stayed red for several passes, and what changes.** The two standing shards -- `Feature/Pos` with the
architecture guards, and the vendor-ownership file with `Feature/StaffScope` -- do not read `Feature/Storefront`.
`docs/gcc/tools/which_tests_name.php` exists for exactly this and was not asked: run against the till files it names
`tests/Feature/Storefront` and, by name, `PosSingleCompanyTest`, `TheTillPricesItsCartInItsOwnMarketTest`,
`BuildsPosSaleWorld` and `BuildsOrderMoneyRowCurrency`. Its directory list for the till work is

```
tests/Feature/{Cart,Checkout,Money,Pos,Referral,Security,StaffScope,Storefront} tests/Unit/{Architecture,Ci}
```

and that list, not a pair of standing shards, is what a pass over these files runs from here -- in groups of two Feature
directories, which is the memory limit this container has. The tool's own docblock already says it is a suggestion and not
a gate; the gate is the chunked suite in CI, which would have caught all 22 and which this branch cannot reach while its
pushes are refused.

**One red the wider list found that the fixtures did not cause.** `Security/OneTimeCodesComeFromASecureSourceTest`
refused `app/Services/Pos/TillCart.php:642 rand(10, 1000)`. That line is the label a walk-in cart carries on the screen,
and pass 83 moved it there verbatim when it collapsed `changeCart` into `TillCart::changeTheCounterCustomer`; the guard
reads the file list, not the diff, so the move made a line that had sat unread for years newly visible. It is not a
credential: both `POSController`s still draw their own in `index` (lines 83 and 103) and `CartService.php:319` has a third,
all three of them the same label. Handled with the register the guard already has -- one file, the narrow reason "the label
of a walk-in customer cart" -- and then the guard was shown still to bite: `rand(100000, 999999)` planted in the unlisted
`app/Services/Pos/TillRoutes.php` made the statement fail naming `TillRoutes.php:22`, and the file was restored from a
copy taken before the plant (`git diff --stat` clean). The collision these three labels can produce is recorded in the
earlier census and is still not acted on; this pass did not widen that.

**The runs.** Five invocations, the directory list above in groups of two:

```
A  tests/Feature/{Storefront,Pos}        6,336 passed,  4 skipped, 36,796 assertions, 0 failed
B  tests/Feature/{Security,StaffScope}   5,679 passed, 29 skipped,                    1 failed -> the rand() register,
                                         then that file alone: 6 passed, 250 assertions, 0 failed
C  tests/Feature/{Cart,Checkout}           170 passed,  3 skipped,    553 assertions, 0 failed
D  tests/Feature/{Money,Referral}           189 passed,            44,547 assertions, 0 failed
E  tests/Unit                            3,206 passed, 151 skipped, 829,454 assertions, 1 failed
```

E's one red is `Ci\MigrationRegisterIsCompleteTest::the register is what its tool produces`: the generated register counts
the test files that name each table, and passes 84 to 86 added two test files and three table names, so four counts in
`docs/gcc/MIGRATION_REGISTER.md` moved (`provider_cities` 128 -> 129, `orders` 645 -> 650, the two-table provider
migration 724 -> 726, `payment_routing_rules` 716 -> 717). Regenerated with
`php docs/gcc/tools/build_migration_register.php`; no row, column, rollback or justification changed. `php -l` is clean on
every file this pass touched.


## Round 19, eighty-seventh pass -- a product form took a discount that was not a figure and answered a 500

**The pair.** `ProductAddRequest::after()` and `ProductUpdateRequest::after()` are the duplicate census's largest
remaining pair at 1,192 shared runs. Six of those runs are one line twice: a price compared against
`CalculatorTrait::getDiscountAmount(float $price, float $discount, string $discountType)` -- the unit price, each
variation price and each digital variation price -- with `$this['discount']` and `$this['discount_type']` passed on
exactly as they arrived.

**What that is.** The parameters are not nullable, and `after()` callbacks run whether or not the rules already failed,
so `'discount' => 'required'` never saved it. Measured, on the real request objects:

```
no discount at all                 Argument #2 ($discount) must be of type float, null given       line 166
a word where the figure goes       Argument #2 ($discount) must be of type float, string given     line 166
a figure with no discount_type     Argument #3 ($discountType) must be of type string, null given  line 166
a variation price, no discount     Argument #2 ($discount) must be of type float, null given       line 234
a digital variation, no discount   Argument #2 ($discount) must be of type float, null given       line 335
```

Each of those is a 500 from the very check that exists to tell a seller the discount is larger than the price, on both
forms, for a post the browser does not make but any client can.

**The reading has one owner now.** `App\Http\Requests\Concerns\ReadsThePostedDiscount::theDiscountOff($price)`, beside
`ChecksTheEnglishProductName` and `ChecksBrandEntitlement`, which the same pair's earlier passes put there. A figure
that is not a number is read as nothing off -- what the screens mean by an empty discount box -- and `getDiscountAmount`
stays strict, because a caller that has not read its own input is the mistake and the types are what caught it. Both
forms stopped using `CalculatorTrait` directly, so the import and the `use` line came out of each; the trait reaches
them through the new one.

**The refusal itself stays with the rules, and `discount_type` is bounded for the first time.** `discount` is
`required|gt:-1`, which Laravel already fails for a word (`validateGt` returns false for a non-numeric value against a
numeric parameter, and `shouldBeNumeric` records it), so nothing needed adding there. `discount_type` was asked for by
NEITHER panel form, while the seller API twin of both -- `API/v3/Product{Add,Update}Request` -- has always asked
`required|in:percent,flat`, and all five panel screens (admin and vendor add, admin and vendor update, the older admin
edit) offer exactly those two words in one select beside the figure. Unbounded, a plain POST wrote a third word into
`products.discount_type`, where every reader treats it as `flat` because `getDiscountAmount` branches on `== 'percent'`.
Both forms now ask the twin's rule, with the two messages built from keys that already exist in all seven locales
(`discount_type_is_required`, `select_Discount_Type`), so no new word was added and the Arabic reader's list is
untouched.

**A second 500 in the same two methods, found by driving them.** The preview file was read as `$this['preview_file']`,
which is whatever the post carried, so `preview_file=payload.php` as a plain string called
`getClientOriginalExtension()` on a string: measured, `Call to a member function getClientOriginalExtension() on
string`. Both forms now read it with `$this->file('preview_file')`, the way the image check three screens up in the same
method already does. And the add form compared that extension in the sender's own case against a lower-case list, so
`payload.PHP` passed where `payload.php` was refused -- the edit form of the same product already lower-cased it. Both
halves were proved separately by restoring the old lines alone: the string crashed, and `payload.PHP`, `payload.PhP`
were not refused.

The 10 MB the preview-file branch names is still a fixed figure rather than `getFileUploadMaxSize()`, which is the
defect the ready-file pass named and deliberately left to the field it was about; it is recorded, not changed here.

**The runs.** The directory list `docs/gcc/tools/which_tests_name.php` prints for the three changed files, in groups:

```
A  tests/Feature/{Catalog,Storefront}    6,650 passed,  6 skipped, 37,471 assertions, 0 failed
B  tests/Feature/{Security,StaffScope}   5,680 passed, 29 skipped, 40,779 assertions, 0 failed
C  tests/Unit/Localization                  18 passed,                 47 assertions, 0 failed
```

C matters more than its size: it is the census that checks every key a `translate()` call asks for is spelled as the
translator wrote it, and the two new messages are built from `discount_type_is_required` and `select_Discount_Type`,
which exist in all seven locale files. `php -l` is clean on every file this pass touched.


## Round 19, between the eighty-seventh and eighty-eighth passes -- two corrections and the handoff

`e15467fe` wrote `docs/gcc/handoffs/2026-12-12-1000-round-19-push-restored-and-the-map-of-the-repository.md`: the
branch tip, the gates, the map of what round 19 has changed and the first command the next account should run.

`89da0502` fixed a fixture pass 87 left behind. `FixturesKeepProductionsNullabilityTest` went red --
`709 fixture columns now allow NULL where production does not, and 708 did` -- because the
`digital_product_variations` table that test creates in its own setUp was written from memory: `product_id`
nullable where production declares it NOT NULL, and `price` `default(0)` where the decimal migration declares
`DECIMAL(40,20) NULL DEFAULT NULL`. The five columns now mirror the migration in its own order. It also recorded a
gap in the net that let it through: the nullability census names every fixture file generically rather than the
class a change touches, so changing a fixture's schema does not pull the census in.

`5917fe94` fixed the sixth and last till world. `PosWalletSaleTest` was red in both panel tests and only in the
`admin panel` data set -- `Failed asserting that 100.0 is identical to 20.0` -- because the wallet was never
debited, because the sale never happened: the world gives the counter's goods to the seller and `TillProductScope`
lets a till sell only its own shop's rows. Pass 86 added `theCountersGoodsBelongToTheShopOf($tillClass)` for
exactly this and called it from the five worlds under `tests/Feature/Storefront`, the only directories that pass's
net named; this world lives under `tests/Feature/Wallet`. Six of the eight files that use the world builder now
call the helper, and the two that do not are green without it.

## Round 19, eighty-eighth pass -- four product forms, six ways of refusing an upload

`c8d810a7`. A seller's file reached this platform through four forms that asked the same three questions six
different ways.

**The size.** `getFileUploadMaxSize(type: 'file')` answers `min(the server's own limit, 50)` megabytes, which is
2 MB where this suite runs because `upload_max_filesize` is `2M`. Four of the six checks measured a flat
`10 * 1024 * 1024` instead. On an installation allowing less than 10 MB those sites took a file the server then
refused and told the seller nothing true; on one allowing more they refused at 10 MB what `digital_file_ready` in
the same closure accepted at 50, with the sentence "File size exceeds the maximum limit of 10MB" -- a limit nobody
had set.

**The extension.** The panel forms ask `getDisallowedExtensionsListArray()`, around forty names. The other pair
carried a literal `['php', 'java', 'js', 'html', 'exe', 'sh']`, so `payload.phtml`, `payload.phar`, `payload.aspx`
and `payload.bat` were refused on the panel and taken elsewhere -- the same product, the same column, the same
storage -- and the comparison was in the sender's own case, so `payload.PHP` passed too.

**The sentence.** Three forms named six extensions while refusing forty; the fourth built the list from what it
actually refuses.

One owner answered all three: the size in kilobytes, because that is the unit the helper answers in; the extension
lower-cased, because the list is lower case and a file name's case is the sender's to choose; and the sentence
built from the list that is applied. 255 lines of new driving tests.

## Round 19, eighty-ninth pass -- a knowledge graph is not a file to deploy by hand

`e08a36c3`. Two findings in the deployment-signal job, one in the tool and one in what its history was taken to
mean.

**The tool.** `--check-only` told pull request 228 to deploy `.graphifyignore` and four files under `graphify-out/`
"by hand, deliberately". They are the map of this repository, committed so a reading session need not spend minutes
rebuilding it. No route, command or view can reach any of them, which is precisely the question `DEV_ONLY` asks and
the reason it already named `.claude/`, `CLAUDE.md` and `.gitignore`. Both prefixes joined it and the rule itself
was written into the constant's docblock, which it did not have: a path belongs there when the running application
cannot read it. Nothing was allow-listed and no tier softened. 19 items fell to 14 because five were never a
deployment's business.

**The history.** This job's green on run 48179846798 was vacuous: the newest head CI could see was `05e728af`, and
`git diff --raw 93551da3 05e728af` is 25 files, every one under `.github/`, `docs/`, `scripts/` or `tests/`. So the
job answered "0 file(s) an overlay deploys as it is" correctly, about a 25-file branch. Its red on run 48959424302
was the FIRST reading of round 19's real diff, not a regression from this week's commits. The fourteen that remain
are all deletions and all true: an overlay adds and modifies and never removes, so a deployer removes the fourteen
dead files by hand after the release serves.

## Round 19, ninetieth pass -- a counter named by chance

`9dd7151a`. Four places named a till counter for a customer who gave no name, each as
`'walk-in-customer-' . rand(10, 1000)`. That is 991 names, and a counter a cashier puts on hold keeps its name in
`SessionKey::CART_NAME` for the life of the session, so the k-th walk-in counter of a shift took a name already in
use with probability k/991 -- about one shift in four by the tenth hold, a certainty before the fortieth.

The name IS the cart: the lines live in the session under that key. Through `CartService::getNewCartId()` --
called by opening a new tab, finishing a sale, reaching the till with no cart and picking a customer whose row has
gone -- `CURRENT_USER` was pointed at a HELD counter that already had lines, and the `in_array` guard in front of
the push meant its name was not even added twice: the cashier's new tab opened holding the previous customer's
goods, that order left the hold list, and the next sale charged this customer for them. Through
`TillCart::changeTheCounterCustomer()`, which hands the name to `POSService::UpdateSessionWhenCustomerChange()`, it
was worse: that method renames the current counter, forgetting the old key, so a collision REPLACED the held
counter's lines. Measured on the admin till: `walk-in-customer-334 has 2` where it had 1.

`CartService::aWalkInCounterNameNoHeldCounterHolds()` answers the first name no counter of this session answers to,
counted from 1, consulting both `CART_NAME` and the session key itself. All four sites ask it. Nothing reads that
number -- every reader is a `Str::contains($cartName, 'walk-in-customer')`, and the prefix is a constant beside
them -- and nothing shows it. The only thing the number has to be is unique, which randomness was not.

## Round 19, ninety-first pass -- CORRECTION: the seller app's upload rules are the inline ones

`c51768d3`, correcting pass 88. Two of that pass's four "product forms" were
`app/Http/Requests/API/v3/Product{Add,Update}Request`, which the v3 seller controller imports and never
type-hints. This repository had already written that down -- `ProductCodeLookupGuardTest` listed both as dead code
and named the live rule as the inline one of `add_new`, GCC-14B item 12 said the same, and the 2026-11-16 lookup
map did not count them. So two of that pass's four forms, and two of its twenty-two cases, proved nothing about a
path a seller can reach, and its claim that the seller app carried the worse end of all three questions was wrong.

The live paths are the inline `Validator::make` calls of `add_new` and `updateProduct`, and six sites in them take
a seller's file. A grep for `getFileUploadMaxSize`, `getSize` and `File_size_exceeds` over both seller controllers
found none of them: a preview file, a digital variation file or a ready digital file of ANY size was accepted,
whatever the server's own `upload_max_filesize`. The owner moved from a form-request trait to
`App\Services\Catalog\UploadsAnInstallationWillTake`, a class both a form request and a controller can ask, and the
trait was deleted. Three more findings came out of driving it: the ladders asked `env('APP_MODE', 'dev')` where the
extension list itself grows by `config('app.mode')`, so on a demo installation with its config cached the ZIP was
refused and the seller was told the type was unsupported; `digital_file_ready` in `add_new` added BOTH sentences in
demo mode, an `if` where its twin had `elseif`; and v3's `DigitalProductUploadRequest` bounded a digital file by
the IMAGE limit, 20 MB where a file's own is 50. 507 lines of new driving tests replaced the 255 of pass 88.

## Round 19, ninety-second pass -- seller API v2 bounded a product code by nothing

`f9ac9294`. Five paths create or edit a product's code. Four ask for six to twenty alphanumeric characters, or for
all of that but the minimum. The fifth, v2's add, asked for uniqueness and nothing else, so the old app wrote `A`,
`SKU 100` with a space in it, or three hundred characters, into the column the panel's add form and seller API v3
both bind. Because the panel's edit form deliberately keeps no minimum -- a row written before the bound existed
has to stay editable somewhere, which `ProductFormGatesTest` states and this pass did not touch -- a short code
written through that door then lived for good. v2's add was the last door letting a new one in.

v2's update asked the opposite question: it alone demanded `numeric` with `digits_between:6,20`, so a product the
panel and v3 both save as `SKU100` could not be edited from the old app at all, and the refusal landed on a field
the seller was not changing. Its length window is unchanged; what changed is that letters are allowed, as they are
everywhere else.

Three of the four seller paths also named the wrong sentence or none: v3's add declared no `code.min` or `code.max`
message, so a seller read Laravel's own English whatever their language, and v3's update and v2's update both
declared `code.min` as "The code must be positive!" -- a sentence about a number for a rule about a length -- plus
`code.digits_between`, for a rule v3 does not apply. All four now name the two keys the panel's forms have always
named, both already translated in all seven locales, so no wording was invented. Driven by six new cases over a
seller token on both API versions; with the two controllers restored, seven of the class's twenty-four fail.

## Round 19, ninety-third pass -- a column the catalogue fixture never declared, silent on SQLite

`042fdedf`. Three CI jobs failed on one error. `ClearanceSaleController::updateDiscountAmount` reads
`stock_clearance_setups` through `getFirstWhere(params: ['setup_by' => 'admin'])`, and the catalogue fixture
declared 7 of that table's columns, `setup_by` not among them.

The reason it was invisible locally is the engine. A double-quoted identifier that resolves to nothing is read by
SQLite as a STRING LITERAL, and Laravel's SQLite grammar double-quotes identifiers, so a `where` on a column the
table has not got matches no rows and raises nothing; MySQL and MariaDB raise 42S22. The pass wrote that difference
down as a test of its own -- the SQLite silence, the engines' raise, and the unquoted form raising on SQLite too --
so the next fixture gap is a question a reader can answer rather than a surprise on one engine.

Seven columns joined the fixture with PRODUCTION's own nullability, not a convenient one: `setup_by` NOT NULL as
the migration declares it, `user_id` and `shop_id` nullable, `discount_type` nullable, `discount_amount`
`DECIMAL(40,20) DEFAULT 0`, and the two homepage/shop flags. The `Schema::table` block in
`BuildsStorefrontVisibilityWorld` that added exactly those seven columns was deleted, because that builder uses the
catalogue fixture and a second declaration is a duplicate-column error; its five Storefront consumers now get the
columns from the base fixture. The nullability census's per-file ceiling, its sum and its prose moved with it: 956
divergences to 955, 708 laxer to 707, 201 files to 200.

Verification: with the fixture stashed the new class fails on the `setup_by` assertion alone; restored, green. The
36 classes that use either trait plus the four fixture-fidelity guards -- 531 tests, 2,164 assertions, 0 failures.

## Round 19, ninety-fourth pass -- four seller API prices bounded by their character count

`d9404bfc`. `min:` and `max:` measure a string's LENGTH unless the rule set also names `numeric`, `integer`,
`decimal` or `digits`. Four seller API prices named neither, so `'unit_price' => 'required|min:1'` asked for one
CHARACTER. Measured on this tree, through the real controllers: `unit_price` took `'abc'` and took `'12abc'` as 12;
`purchase_price` and `tax` took `'abc'` and `'-7'` outright. `-7` and `0` as a unit price were refused, but by
accident -- the adjacent `$request['unit_price'] <= $dis` comparison, which is false for a word and true for a
negative figure -- and the first draft of this pass's own message over-claimed that until it was measured.

The discount arithmetic also ran BEFORE the refusal: four sites hand-wrote
`if ($request['discount_type'] == 'percent') { $dis = ($request['unit_price'] / 100) * $request['discount']; }`,
and `'abc' / 100` is `TypeError: Unsupported operand types: string / int` -- the 500 the A/B run shows as its one
error. `App\Services\Catalog\TheDiscountAProductFormPosts::amountOff()` owns that reading for all four sites and
for `ReadsThePostedDiscount`, which stopped using `CalculatorTrait` directly; `round($value, 4)` is kept.
`docs/gcc/tools/which_figures_are_bounded_by_their_length.php` is the census, and it answers
`0 posted figures are bounded by their length and not by their value.`

Verification: 25 cases over the four paths. Before, 1 error (the TypeError) and 14 failures; after, 25 green. The
43 classes the net named for the four changed sources -- 1,112 tests, 7,200 assertions, 0 failures.

## Round 19, ninety-fifth pass -- a word cleared a coupon's minimum purchase by sorting after a digit

`120d8fe6`. `RestAPI/v3/seller/CouponController::check_coupon` -- the route the seller app's till calls each time a
cashier types a coupon code -- had no `Validator::make`, no FormRequest and no rules anywhere. It took
`order_amount` off the request and used it twice: against the coupon's minimum purchase, and divided by a hundred.

The first use is why the second was reachable. `min_purchase` comes back as the STRING `'50.00000000000000000000'`,
and PHP 8 compares a non-numeric string with a numeric one as TEXT, so `'abc' < '50.000...'` is false -- `'a'`
sorts after `'5'`. Measured: `'abc'` cleared a minimum purchase of fifty, `'12abc'` was refused by a text
comparison that agreed with the arithmetic by luck, and `'-7'` was refused but with the minimum-purchase message.
So a total of `abc` got past the gate, and what happened next depended only on the kind of coupon: a coupon of an
amount answered 200 and `coupon_discount_amount: 10` -- the till told the coupon applies to a total nobody had
measured -- and a coupon of a share answered a 500.

A validator at the top, `'code' => 'required'` and `'order_amount' => ['required', 'numeric', 'min:0']`, refusing
in the shape `store()` and `update()` of the same controller already refuse in. The share is then read through
`App\Services\Coupon\CouponDiscount::of()`, which the customer's own checkout has used since the percentage
correction, in place of the fifth hand-written branch: it also answers a null `max_discount` with null, where the
branch compared a share against null and answered the share. The minimum purchase is untouched -- `<` stays `<`,
and a total exactly at the minimum is still accepted, both pinned.

Verification: 14 tests, five of which pass before the fix and pin what the route is for. Before, 1 error and 8
failures; after, 14 green. The 12 classes the net named -- 241 tests, 690 assertions, 0 failures.

## Round 19, ninety-sixth pass -- a word was a valid exchange rate, and the census read the wrong side

`74400bfa`. Pass 95's defect was found by reading, not by a net, and the reason is structural:
`which_figures_are_asked_for_without_a_bound.php` reads RULE SETS, so a method with no validator contributes
nothing to it and neither does any figure that method uses. `docs/gcc/tools/which_posted_figures_no_rule_set_names.php`
reads the other side -- every `$request->x`, `$request['x']`, `$request->input('x')` and `$request->get('x')` that
sits next to `/ * + - %` or `< > <= >= <=>`, in a method where no rule set on its own path names `x` and the body
does not itself ask `is_numeric($request['x'])`. It answers 55 lines.

The first thing it found is the figure every price on the storefront is multiplied by. Two admin screens write
`currencies.exchange_rate` and neither asked what it was: the add form's rule is `'required'` alone, and
`update()`'s guard is `if ($request['exchange_rate'] <= 0)`, which a word passes, because PHP 8 compares a
non-numeric string with an integer by casting the INTEGER to a string and `'a'` sorts after `'0'`. So `abc` was a
valid exchange rate, and `session('currency_exchange_rate') * 1` is then a TypeError on every page of that market.
The update screen keeps its own guard, toast and `back()`, widened to what it was always trying to say -- not a
positive number -- and `exchange_rate_cannot_be_zero` already covered a negative rate, so no new wording was needed
in seven locales. The add form's rule set says `numeric` and `gt:0` beside the `required` it had.

Both screens were invisible to the older census in two different ways, and the second is its own next task: the add
form's rule is an ASSIGNMENT (`$result['exchange_rate'] = ...`) rather than a pair in an array literal, which is
the only form that census reads.

`tests/Unit/Ci/EveryPostedFigureNoRuleSetNamesIsAccountedForTest` pins all 55 lines, each in exactly one of two
lists: ANSWERED holds the 7 withdrawal lines, where all five sites pass the posted amount to
`WithdrawRequestService::getWithdrawAmountInWalletCurrency(mixed)`, which answers null for anything `!is_numeric`,
and each refuses on `is_null` before its own comparison; NOT_YET_READ holds the other 48 as questions nobody has
answered yet. A line in neither list fails the test. What neither census can see is written into both docblocks: a
value carried through a local first, and a value handed straight to something typed with no operator beside it --
`currencyConverter(amount: $request['discount_amount'])` is `float|null`, and the clearance screens are measured
instances of that blind spot, recorded as the family's next task.

Verification: 12 tests on the two screens, 6 red before and 12 green after; the register's 11 green, including the
assertion that an answered line names code, which is how its two closure lines came to cite the transaction bodies
they are.

## Round 19, ninety-seventh pass -- a clearance discount that was not a number reached a typed converter

`caa4a325`. The first entry of the third register's `NOT_YET_READ` list, and the one `ad51ac58` named as the next
executable step. `StockClearanceProductService::checkConditions()` and `checkAddConditions()` judge the discount a
clearance form posts; three screens reach them -- the admin panel's, the vendor panel's and the seller app's `API/v3`
twin -- and only the admin's had a guard, `if ($request['discount_amount'] <= 0)`, which a word passes for the reason
pass 96 measured. Neither judge then asked whether the amount WAS a number.

Measured by driving the real service: the flat path with no variations reaches
`currencyConverter(float|null $amount = 0)`, so a word is `TypeError: Argument #1 ($amount) must be of type ?float,
string given` at `StockClearanceProductService.php:42` on the update path and `:83` on the add path -- a 500 out of
the judge whose job is to refuse the figure, and invisible to the three screens' `catch (Exception)` because a
TypeError is an `Error`. With variations, `$amount > $lowestPrice` compared as TEXT, so the answer depended on the
first character of the price. On the percentage branch `$amount < 1 || $amount > 100` refused the word by accident
and told the seller it was outside one and a hundred.

The two twenty-line ladders are one method now, `whatIsWrongWithAPostedDiscount()`, which takes the key each screen
has always shown as a parameter, so no wording changes in any locale: the update path keeps
`Discount_amount_can_not_be_less_than_zero` and the add path keeps
`Discount_amount_can_not_be_less_than_or_equal_to_zero`. One duplicate read went with them -- the update path asked
`isset($request->discount_type)`, PROPERTY access on a parameter declared `object|array` -- and a test drives the
service with a plain array to prove the offset form works for either.

## Round 19, ninety-eighth pass -- a cart worth nothing was divided by

`821341af`. `RestAPI/v3/seller/POSCartController::getTaxAmountCart()` apportioned two cart-level discounts across the
lines with `($request['coupon_discount_amount'] * $lineSubtotal) / $totalDiscountedPrice`, and the same expression was
written twice more in `CartService::getCartSubtotalCalculation()`, where the panel tills and the sale writer get their
figures. Three things were wrong with the one expression.

The divisor: a cart comes to zero without anything odd happening -- a free line, a clearance discount that takes a
line's price to its whole value, or on this endpoint a posted quantity of zero -- and in PHP 8 that is a
`DivisionByZeroError`, again an `Error` that no `catch (Exception)` saw. Driven: a one-line cart at zero with a
twenty-five coupon errored on both the amount branch and the share branch. The numerator, on the API path only: both
figures came off the request unasked, so `string * float` was a 500, and a NEGATIVE figure was apportioned across the
lines without a word -- a discount that adds to what the tax is charged on.

`CartService::aLinesShareOfACartDiscount()` is the one owner now and answers `0.0` when there is nothing to take a
share of; all four call sites read it, so the panel tills are closed by the same method as the endpoint. The endpoint
refuses a figure that is not one at the door, in this seller API family's own shape (`Helpers::validationErrorProcessor`,
403). `extra_discount_type` is bounded to the closed pair the seller app's own radio sends, which is the pair
`CartService` already defaults to, so naming it costs the app nothing; none of the four fields is `required`.

The percentage branch keeps its own formula, and the log records WHY rather than leaving a reader to wonder: it is
per-line where the panel's is per-cart, and the two are equal by algebra.

## Round 19, ninety-ninth pass -- a word was a valid extra discount at both tills, and both refusals said the other thing

`2f3e669b`. `Services/Pos/TillCart::applyExtraDiscount()` judged the figure with `$request['discount'] < 0 ||
$request['discount'] > 100`, and only on the percentage branch. Three things got through, each measured. A word as a
percentage: `'0abc' < 0` is false and `'0abc' > 100` is false, because `'0'` sorts below `'1'`, so the guard passed it
and the arithmetic was a TypeError. A word as money: that branch had no guard at all and handed the figure to
`currencyConverter(float|null)` -- the fifth site of the family `caa4a325` closed. A negative figure as money: it was
accepted, and the `$total < 0` guard below cannot catch one, because subtracting a negative figure makes the total
LARGER; `-50` reached the counter's session and was apportioned across the lines as a discount that adds.

The two refusal sentences were also the wrong way round: `$request['discount'] > 0 ?
'Extra_discount_can_not_be_less_than_0_percent' : 'Extra_discount_can_not_be_more_than_100_percent'` told a cashier
who typed 150 that the discount cannot be less than zero. Every refusal this method made, read the other way.

`whatIsWrongWithAPostedExtraDiscount()` owns the judgement and which sentence goes with it, for both branches. The
refusal stays in this method's own shape rather than becoming a validator, and the reason is recorded: both panels
load one script that reads `data.extraDiscount` and `data.view` off the answer, so a 403 would never reach its
`success:` handler and the cashier would be shown nothing at all. `please_enter_a_valid_amount` is the key for a
figure that is not one -- both pages already carry it, and it is the only one of the three with text written for it.

## Round 19, hundredth pass -- four upload refusals shown as the humanised key, and the rule reaching the work it is for

`87887e59`. `TranslateDoesNotRewriteALanguageFileTest::test_no_key_of_a_surface_this_programme_owns_is_missing_from_any_locale`
was red in run 48980058396 on three jobs and locally on `2f3e669b`: `Files_with_extensions_like`,
`The_uploaded_file_type_is_not_supported`, `Uploading_ZIP_files_is_currently_unavailable_in_demo_mode` and
`are_not_supported` are inherited keys with no text in any locale, so `translate()` humanised each and WROTE it into
`new-messages.php` as though a translator had. Four screens have shown them that way since long before this
programme. What changed is `c51768d3`, which made `Services/Catalog/UploadsAnInstallationWillTake` the one owner of
the three upload questions and moved the two refusal sentences into it -- and `app/Services/Catalog` is on that
test's OWNED list, where a key with no text is a failure rather than part of the 1,198-key backlog.

So the four get their text in the three locales the rule covers, which is the sentence the screens have been showing,
written down rather than manufactured at request time. The first sentence is two keys because the composed message
puts the extension list between them, and the Arabic is written to compose the same way round. The eight Arabic lines
are on the reader's list in the same commit, under the section for work the list's own generator cannot see, because
`list_arabic_strings.py` reads the remote's pull request refs and a line in the commit being prepared is in no ref by
definition. That section's stated reason is corrected while it is extended: it said the lines were there because this
branch could not push, which was true on 2026-12-09 and has not been since the push was restored.

## Round 19, hundred and first pass -- a till quantity asked for three different ways

`555ad6de`. `Services/Pos/TillCart` asked how many units a cashier was selling in three places and got three
different answers. The existing-line branch of `addLine()` asked `<= 0` of two figures; the new-line branch asked
NOTHING and went straight to `CartService::checkCurrentStock(int $quantity)`; `updateLineQuantity()` asked
`!($request['quantity'] > 0)`.

Proved by stashing the fix: 14 of 46 failures, holding `TypeError: checkCurrentStock(): Argument #4 ($quantity) must
be of type int, string given` from TillCart.php:165 on the first add and :118 on the second, `TypeError: Unsupported
operand types: int - string` in CartService.php:309 on the re-price, and the asymmetry itself -- a fraction and a
`-4` accepted on the FIRST add and refused on the second, because the old `<= 0` guards already caught those two
while the word got past all three.

`isAQuantityATillMaySell()` is the one judge now, at all three sites: numeric, at least one, and a whole number,
with the two typed landing places named in its docblock as the reason a fraction is refused with the rest. The two
add paths answer in the shape the panels' shared `pos-script.js` reads off `data`; the re-price path keeps
`['upQty' => 'zeroNegative']`. `PosTillStockTest`'s negative-line test was MOVED rather than deleted -- it now writes
the unsellable line into the cart directly, because the door no longer produces that state -- and its docblock says
so. 46 tests green over the two symmetry classes, 43 over `PosTillStockTest`, and the mechanical net 159.

## Round 19, hundred and second pass -- whether a word was a cart quantity was decided by the shelf figure's first digit

`ff7d6ce3`. The customer's cart, measured on the unfixed code with product 1 at 100 and ten in stock: `'abc'`,
`'1abc'` and `'9abc'` answered `Out of stock!`; `'0abc'` answered the minimum; `2.5` answered **`Successfully
added!`** and stored `2.5`. The shelf figure decided it -- stock 2 and `'1abc'` ACCEPTED and stored verbatim, stock 4
accepted, stock 10 refused, stock 40 with `'3abc'` accepted, stock 7 with `'5abc'` accepted -- because the comparison
`$request['quantity'] > $product->current_stock` is a non-numeric string against an integer, decided as text by the
first character of each. The consequence, also measured: after `'abc'` was stored, `CartManager::cart_grand_total()`
is `0.0` and the cart reads `quantity: 0`; after `2.5`, the line prices at 200.0 and reads as 2.

`CartManager::wholeUnitsACustomerMayOrder()` is the judge -- `filter_var(FILTER_VALIDATE_INT)`, at least one -- and
`theQuantityIsNotUnits()` is the one refusal, in the shape each of the three writers already answers in. It is asked
in `add_to_cart()`, which is the dispatcher the app route, the website route and the digital path all pass through,
and in `Web\CartController::update_variation()`, which writes through its own copies of the two add methods. The
digital path accepted every one of those words before, verbatim.

52 tests, 21 failures and 1 error with the two app files stashed. Because the guard sits in the dispatcher, the census
structurally cannot see it: eight rows MOVED to `ANSWERED` with a file and line each, rather than being deleted.
Recorded and not attempted: collapsing the web controller's two copies onto `CartManager`'s.

## Round 19, hundred and third pass -- a loyalty screen promised 3.75 times what the wallet paid

`93af4df3`. The quote beside the loyalty conversion box, `Web\UserLoyaltyController::getLoyaltyCurrencyAmount()`,
carried its own inline copy of `loyaltyPointToLocalCurrency()`'s MULTI-CURRENCY branch, applied whatever the currency
model is -- a third copy of arithmetic `WhatAPointIsWorth` already owns. Measured on a Saudi store at 3.75 to the
dollar, 100 points to the unit, 100 points typed: on `multi_currency` the screen, the platform's own display helper
and the wallet agree at 4 SAR; on `single_currency` the screen still said 4 SAR while the helper said 1 SAR and the
wallet credited 0.267 stored units, which IS 1 SAR. The same 3.75 as LF-1, between a promise and a payment this time,
and invisible as a divergence because on a multi-currency store the two agree.

Not corrected, deliberately: which figure is right is section 1 of `OPEN-FINANCIAL-DECISIONS.md`. The quote asks
`WhatAPointIsWorth::quoteInTheCurrencyInForce()`, which under the shipped default reproduces the inline formula to the
digit, so no figure a customer reads moves; under either named rule it returns the credit that rule pays, shown in the
same currency, so answering section 1 closes this reading with no further decision. The four option pairs are measured
in the test's provider, and section 1 gains a subsection for the third reading.

Three plain defects went with it. `float * 'abc'` on a GET route with no validator and no `customer` middleware.
`loyalty_point_exchange_rate` is written by a `nullable` admin field, so a cleared rate stored `''` and `float / ''`
was `TypeError: Unsupported operand types: float / string` on the quote, the website conversion AND the API
conversion; `pointsPerUnit(): ?float` is the single reader and a shop that has not priced its points quotes and
credits nothing. And the loyalty PAGE 500ed on the same cleared rate where no guard inside the helper could reach it
-- the controller handed the view the raw `''` and the view passes it to `loyaltyPointToLocalCurrency(float|null)`, a
TypeError at the CALL boundary -- so the controller hands the view a number and the legend renders inside an `@if`.

24 tests, 18 of them red with the four files stashed; mechanical net 434 tests, 1171 assertions. The census falls from
42 rows to 41. What is NOT done is stated in the test itself: the page render is not driven, because this class's
`users` fixture carries three columns and the loyalty view wants a whole signed-in profile, so the two call sites are
checked as source instead.

## Round 19, hundred and fourth pass -- four digits are not a telephone number

`8b9b8630`. Dispatch run **48980058396** on `d9404bfc` finished with six failing jobs and three causes, and this pass
closes the two that were not already closed. (The third was the four upload keys, which `87887e59` had fixed.)

The MIGRATION REGISTER had drifted, on SQLite under both PHP versions and on MariaDB's strict fulfillment group, and
it was this stretch's own doing: the guard counts the test files that touch each migration's tables, and
`TheLoyaltyQuoteComesFromOnePlaceTest` touches six of them. Six counts one higher; no table, column, rollback or
classification moved. Regenerated with the tool the failure message itself names.

The SAUDI-LITERAL SCAN cried wolf at its own fixture on MySQL 8: `'orders.order_group_id' =>
'9667-NTeo6-1797085156'`. `order_group_id` is `rand(1000, 9999) . '-' . Str::random(5) . '-' . time()`, so about one
checkout in nine hundred produces a four-digit prefix beginning 966, and
`SaudiLiteralScanner::carriesTheDiallingCode()` answered true for any digit run BEGINNING with the code.

**This is the second half of a coincidence already fixed once, and that is the lesson worth keeping.**
`9966-bkJmw-1796389904` had failed CI on both engines with 966 as the TAIL of the same four random digits, and the
fix then was to require the run to begin with the code -- which is precisely what `9667` does. Both halves are one
mistake: a run of four digits is not a telephone number, at either end. So the question is a LENGTH now, which is
what "a dialling code is the start of a phone number" actually implies: 966 plus eight digits (landline) or nine
(mobile), so a run carries the code at 3 digits or at least 11. The four positive forms are still found and were
already pinned; `9667`, `96650`, `9665012345`, `9966` and a bare timestamp are not.

What the bound costs is in the docblock rather than left to be found: a TRUNCATED Saudi number stored as
`9665012345` is no longer read as one, because nothing inside a bare run of digits tells that from a generated
identifier. Both ids that have actually failed CI are recorded as `IDS_THAT_FAILED_CI` and driven as a pair, so a
third variant lands on a case that already exists. The scanner's source-reading side keeps `str_contains`, because
there the set of literals is CLOSED and a false finding is read once by a person.

9 tests and 44 assertions green, 2 of them red with the scanner stashed; the register's guard 11 and 823, having
been the one red before.

## Round 19, hundred and fifth pass -- the twin two hundred lines down

**COMMIT.** `08d366e5` -- "Four chat lists answered the last chat when asked for the first, and 500d on a word".

**WHAT WAS READ.** Three of the twenty-five unread rows of
`which_posted_figures_no_rule_set_names.php`: `ChatController::list() offset -`, in v1,
v2/delivery_man and v3/seller. They are one row each of a defect with four instances.

**WHAT WAS THERE.** Each of the four chat controllers holds TWO paging methods.
`get_message()` asks `PagedList::PAGE_RULES` and `SIZE_RULES` -- commit 120d8fe6 put them
there. `list()`, in the same file, two hundred lines up, asked for nothing, and then:

| file | what it did with the figures |
| --- | --- |
| v1, v2/delivery_man, v3/seller | `array_slice($ids, $request->offset - 1, $request->limit)` |
| v2/seller | `->paginate($request->limit, ['*'], 'page', $request->offset)` |

Measured on the real `/api/v1/customer/chat/list/delivery-man`, through the `auth:api`
guard, on the tree before the fix:

| sent | answered |
| --- | --- |
| `offset=banana` | `TypeError: Unsupported operand types: string - int` at ChatController.php:57 -- a 500 |
| `limit=banana` | `TypeError: array_slice(): Argument #3 ($length) must be of type ?int, string given` -- a 500 |
| no paging at all | 200, and `array_slice($ids, -1, null)`: the LAST chat, to a caller asking for page one |
| `limit=-5`, `limit=0`, `offset=-3` | 200, each echoing the figure the query had not used |

**WHY TWO GUARDS MISSED IT, which is the part worth keeping.**
`APageOfAListIsAskedForInNumbersTest::CALL_SITES` asserts how many bounded rule sets each
file holds, and read `1` for all four chat controllers. One is what they held: the message
list satisfied the count while the chat list in the same file asked for nothing. The count
was the hiding place. They read `2` now.
Its sweep, `test_no_other_route_asks_for_paging_without_a_bound`, looks for the OLD SENTENCE
`'limit' => 'required'`. A method with no rule set at all matches nothing, so the sweep was
green on a file carrying the defect.

**THE FIX.** The twin's own four lines, the twin's own position (first in the method), the
twin's own 403 -- which is not the wallet list's 200, and following the file rather than the
other test was deliberate. Nothing else moved: this route echoes `$request->limit` as it
arrived where the wallet list casts `(integer)`, and casting here would turn `"limit":"10"`
into `"limit":10` for a device already parsing it. The test asserts that echo loosely and
says why in a comment.

**TEETH.** `tests/Feature/Api/APageOfAListIsAskedForInNumbersTest` is 26 tests, 137
assertions, green (was 19 and 109). With the four controllers stashed and the test
untouched, **7 of the 26 are red**, both TypeErrors captured verbatim from the live route.
The mechanical net over the changed files is 146 tests, 2476 assertions, green.

**WHAT IT LEFT UNDONE, measured and not guessed.** Sweeping instead for every method that
READS `$request->offset` or `$request->limit` and names no bound reports **70 methods**
across `app` and `Modules` -- product lists, coupon usage limits, barcode label counts,
several senses of the word `limit` that are not paging at all. That is a family of its own,
and the next pass took the part of it that is unambiguous.

**CENSUS.** 41 rows to 38; 22 unread.

---

## Round 19, hundred and sixth pass -- a word to the paginator, on fourteen routes

**COMMIT.** `0b14e571` -- "Fourteen list routes handed a word to the paginator, and page one was a 500".

**WHAT WAS READ.** The 70-method sweep the pass above left, narrowed to the methods whose
posted figure actually REACHES a paginator or a slice -- `->paginate()`, `array_slice`,
`->skip()`, `->take()`, `->offset()`, `->limit()`. That is 14 methods, and every one of them
is genuinely paging; the other 56 are other senses of the same two words.

| file | methods |
| --- | --- |
| v2/delivery_man/DeliveryManController | `get_all_notification()`, `review_list()` |
| v3/seller/CouponController | `list()` |
| v3/seller/DeliveryManCashCollectController | `list()` |
| v3/seller/DeliveryManController | `earning()`, `list()`, `order_list()`, `reviews()` |
| v3/seller/DeliverymanWithdrawController | `list()` |
| v3/seller/POSController | `product_list()` |
| v3/seller/ProductController | `review_list()`, `top_delivery_man()` |
| Web/WebController | `getShopReviewList()`, `review_list_product()` |

**MEASURED** on the real `/api/v3/seller/coupon/list`, with a bearer token through the real
`seller_api_auth` and `seller_can` middleware:

| sent | answered |
| --- | --- |
| `limit=banana` | `TypeError: Unsupported operand types: string * int` at Query/Builder.php:3146 -- a 500 |
| `offset=banana` | `TypeError: Unsupported operand types: string - int`, same line -- a 500 |
| `limit=-5` | `QueryException: near "offset": syntax error`, on `... order by "created_at" desc offset 0` -- a 500 |
| `limit=0` | 200, `"limit":"0"`, fifteen rows |
| `offset=-3` | 200, `"offset":"-3"`, page one |
| `limit=2.5` | 200, `"limit":"2.5"`, fifteen rows |
| **nothing sent** | **200, fifteen rows of page one** |

All three 500s are in `Builder::forPage($page, $perPage)`: it computes `($page - 1) * $perPage`
and then `->limit($perPage)`, and `limit()` DROPS a negative instead of applying it, which
leaves the bare `OFFSET` above -- a statement neither SQLite nor MySQL parses.

**THE DECISION THE LAST ROW FORCED.** `PagedList::SIZE_RULES` and `PAGE_RULES` open with
`required`, and reusing them here would have been wrong. A call with no paging has worked on
these fourteen since the first commit: `paginate($perPage = null, ..., $page = null)` falls
through `?: $this->model->getPerPage()` to fifteen and `?: Paginator::resolveCurrentPage()`
to page one. `required` would not be a bound on a figure -- it would be a new demand on every
device already calling these routes. Two new constants,
`SIZE_RULES_WHERE_PAGING_IS_OPTIONAL` and `PAGE_RULES_WHERE_PAGING_IS_OPTIONAL`, say
`nullable` where the nine say `required` and keep `integer` and `min:1` unchanged, and a test
asserts the two pairs may differ in nothing else.

Each file refuses the way that file already refuses: `errors` and 403 in six of them,
`message` and 403 in v3/seller/CouponController, and `$request->validate()` in
Web/WebController, which is the website's own form and not the API's.

**TEETH.** `tests/Feature/Api/AnOptionalPageIsStillAskedForInNumbersTest` is 17 tests, 85
assertions, green. With the nine app files stashed, **12 of the 17 are red**, and the three
500s above come out of that run verbatim, the unparseable SQL included.
`test_the_coupon_list_asked_for_with_no_paging_at_all_still_answers` was GREEN in the red
run: that is the measurement the `nullable` choice rests on, and it was taken before the
choice was made, not after. The sink sweep that found the fourteen is now a test rather than
a throwaway script, and it reports 14 before and 0 after.

**CENSUS.** 38 rows to 36; 20 unread. Two more left than planned: the `WebController`
`offset +` rows went too, because `$request->validate()` names them.

## Round 19, hundred and seventh pass -- a withdrawal for 'banana' refused by one line nothing proved

`265cb61d`. Seven census rows said a withdrawal amount reaches five sites with no rule set
naming it, and all seven were already filed ANSWERED, on the strength of one line in
`WithdrawRequestService::getWithdrawAmountInWalletCurrency`: `!is_numeric($requestedAmount)`,
which answers null, and five callers that refuse on `is_null` before they compare. Nothing in
the tree executed that path.

`tests/Feature/Wallet/AWithdrawalAmountIsANumberBeforeItMovesMoneyTest` now does, over
`'banana'`, `'5abc'`, `''`, `'-5'`, `-5` and `0` against all five: v3 `balance-withdraw` and
`balance-withdraw-update` (403), v2 `balance-withdraw` (400), and the vendor panel's two
routes. Each case asserts the wallet is untouched, exactly one request row exists, and that
row still holds 200.0.

**The red proof is the finding.** With `!is_numeric($requestedAmount) || ` removed: 39 tests,
7 failures. The three API routes answered **200** to `banana` and `5abc` -- `Convert::usd`
turns a word into 0.0, so a withdrawal is filed for nothing -- and the two vendor paths stayed
GREEN, because `App\Http\Requests\Vendor\WithdrawRequest` asks `required|numeric` first. Two
invisible bounds, not one, and the census could see neither.

Three further rows left the register as never having been posted figures at all:
`PayoutService::openApprovalIfLarge amount <`, `PaymentsPanel::amountMismatch amount -` and
`GatewayRefundLink::refundRequestOf amount -` read `$request` off an Eloquent model or a value
object, not off an HTTP request. The census now asks whether the `$request` in a signature IS
the HTTP request before it reports a figure -- and the first cut of that rule silenced NINE
rows, six of them genuine, because `CouponService::checkConditions(object $request)`,
`CartService::getQuantityAndUpdateTime(object $request, ...)` and
`ProductListController::default_theme(object|array $request, ...)` are all handed the real
request under a weak type. Only a concrete class that is demonstrably not a request
disqualifies it now. **CENSUS.** 36 rows to 33; 17 unread.

## Round 19, hundred and eighth pass -- a price filter with no maximum showed no products at all

`20b87ea6`. Eight census rows were one shape copied five times, and reading them found a
SIXTH copy no census reports -- the worst of the six.
`Web/WebController::discounted_products` filtered the range with an OR feeding a
`whereBetween` that needs BOTH ends, and the absent end went through
`Helpers::convert_currency_to_usd(null)`, which is `floatval(null)`, which is 0.0. So
`?min_price=100` with no maximum asked for `unit_price between 100 and 0`: no products, ever,
on every single-currency store, for any customer who set a minimum and left the maximum alone.
The census cannot match that shape -- the figure reaches a query as an argument, not beside an
operator -- so it took the new test's own source sweep, on its first run, to find it.

The five matched copies were milder and wrong two ways, both measured rather than recalled:
`'banana' != null` is true and the converter answers `floatval('banana')`, so `?max_price=banana`
filtered on `unit_price <= 0` and emptied a shop full of products; and `'banana' > '5'` is
**true** -- a string comparison, 'b' against '5' -- so a word in the minimum box told the
customer their minimum exceeded their maximum, which was true of nothing they had typed.

All six now read through `App\Services\Catalogue\PriceFilter`, which answers the figure when it
is a number and null when it is not. What a NUMBER means is deliberately unchanged: a
`min_price` of 0 is still ignored by each caller's own `> 0`, a `max_price` of 0 is still
applied, a negative figure still filters. One number does move and it is the loose comparison
itself: `0 != null` is FALSE while `'0' != null` is TRUE, so an integer zero was ignored and the
string `'0'` applied -- the same figure read two ways by one line. Over HTTP every value is a
string, so nothing a customer can send changes behaviour.

The second half: all three browsing screens ended their min-above-max refusal with a bare
`redirect()->back();`, no `return`. The toast was queued and the method carried on to render
the range it had just refused. Two of the three are declared `: JsonResponse` and returning a
redirect from them would be a TypeError -- a hazard this change created and measured away
rather than shipped -- so their refusal is JSON, and only `default_theme` returns the redirect.

Driven by `tests/Feature/Catalogue/APriceFilterIsANumberOrNothingTest`: 31 and 45 green, 8 of
the 31 red with the six app files stashed. **CENSUS.** 33 rows to 25; 9 unread.

## Round 19, hundred and ninth pass -- the net that decides what to run ran nothing and exited 0

`2ecd7b3b`. `docs/gcc/tools/which_tests_name.php` prints a FILE column, and that column is the
list a session hands to phpunit. Its grep covers all of `tests/`, so the column could hold a
helper -- a trait or a scanner under `tests/Support`. phpunit's answer to one of those is not a
red run:

    Class CallsSellerProductApi cannot be found in .../tests/Support/CallsSellerProductApi.php

zero tests executed, **exit code 0**. Measured on the price-filter change: eighty files
printed, nine of them support files, the run over in seconds having executed nothing while
reporting success. This branch's finish rule is that no test is called passed until its result
is read; an instrument that can answer green for a run that did not happen is worse than none.

Dropping the helpers would have thrown away a real signal, because a trait that names a
changed class is named in turn by the tests that `use` it. So a helper is EXPANDED -- looked up
by its own declared name, replaced by the test files that name it, and listed separately with a
count. On that change the twelve helpers carried 49 test files the old answer named only
through paths phpunit cannot run. One helper's expansion can name another, which put two of
them back after their turn had passed, so the table is swept once more at the end. The net now
prints the file command as well as the directory one, and ends with the sentence an exit code
cannot say: a run that prints no `Tests:` line ran nothing, whatever it exited with.

Three cases in `TheLocalTestNetFindsWhatNamesAChangeTest`: 15 and 193 green, 3 red with the
tool reverted.

## Round 19, hundred and tenth pass -- two routes count pages from zero and refused page one

`3f090874`. The net of the pass before reported six failures in
`tests/Feature/Security/HiddenProductExposureTest`, all saying
`{"message":"The offset must be at least 1."}`. The same six fail at `265cb61d`, so they are
not the price filter's: they have been live since the paging commit.

`offset` carries two conventions under one field name.
`->paginate($n, ['*'], 'page', $request['offset'])` is one-based -- 29 methods -- so 0 is page
zero and must be refused. `->paginate($n, ['*'], 'page', $request['offset'] + 1)` is zero-based
-- 2 methods, both web review routes -- so 0 is the FIRST page and must be answered. Both of
the second kind were given the one-based floor, so `/review-list-product` answered a 422 to
page one.

`PagedList::PAGE_RULES_WHERE_THE_FIRST_PAGE_IS_ZERO` is `['nullable','integer','min:0']`: it
still refuses -1, the value that reaches the paginator as `'page', 0` and leaves the bare
`OFFSET` no engine parses. The floor moves by one with the convention; what each floor refuses
does not.

The guard matters more than the fix, because the rule line reads identically either way and the
`+ 1` is further down the method -- which is how it was got wrong.
`AnOptionalPageIsStillAskedForInNumbersTest` now splits every file in `app/` and `Modules/` that
pages on a posted offset into methods, finds 31, and asserts BOTH directions: a method that adds
one must ask the zero-based floor, and a method that asks the zero-based floor must add one,
since otherwise it has quietly allowed page zero. 29 one-based, 2 zero-based, the whole set.

Measured: 55 and 400 on the driving file, 18 and 127 on the census, 8 red across the two with
the enum and the controller stashed.

## Round 19, hundred and eleventh pass -- a ceiling spelled a fifth time, on the wrong field

`8194c4e2`. Both seller API barcode routes opened with
`if ($request['limit'] > 270 || !$barcodeSheetService->isAllowedQuantity(quantity: $request['quantity']))`.
`limit` is read nowhere else in either method, so the left half could never refuse a sheet that was too long --
the right half already did that, on the field the sheet is actually built from. What the left half COULD do is
refuse a correct one: `'banana' > 270` is TRUE in PHP 8, the int cast to a string and 'b' sorting above '2'.
Measured: `?id=1&quantity=24&limit=banana` answered 403 "You can not generate more than 270 barcode", about a
figure the caller had not sent; `limit=271` refused a two-label sheet; `limit=1` did nothing to stop
`quantity=271`.

This overturned a deferral this branch had recorded on purpose, and the condition it recorded is what made the
overturn legitimate. `ABarcodeSheetPrintsTheLabelsAskedForTest` said the two API routes "are deliberately left
exactly as they were", and `SellerApiBarcodeSheetTest` pinned the clause, on the ground that what an app which
DID send a `limit` gets was characterised behaviour, to be changed "with the apps in hand". The apps were read:
`lavkooappseller/lib/features/barcode/domain/repositories/barcode_repository.dart` asks for
`?id=$id&quantity=$quantity` and nothing else, and its screen defaults the box to 4, labels it (1-270) and
refuses >270 or 0 locally. No caller in either repository sends `limit`.

The old pin was also weaker than it read: `assertStringContainsString('limit', $source)` is satisfied by a
comment, so it would not have noticed the clause going. The replacement asserts the ABSENCE of the comparison
over comment-stripped source, and that each route still names `isAllowedQuantity(quantity:`. Stripping the
comments was not optional -- the first cut failed on the file's own explanatory comment, which quotes the clause
it replaced, the same way the price-filter census had failed on its reader's docblock a commit earlier.

Measured: 86 and 383 across the three files; 5 red with the two controllers stashed. Census 25 rows to 23, 9
unread to 7.

## Round 19, hundred and twelfth pass -- the command CLAUDE.md told sessions to run threw away 345 paid-for names

`9f0fb412`. `graphify-out/` holds one artefact that cannot be rebuilt for nothing. The 128 MB `graph.json` and
the analysis, partition and render caches are all ignored and come back in minutes from an AST-only build with no
API key. The community-name table is different: the report records the pass that wrote those names as 1,256,480
input tokens. That is the whole reason it is committed.

CLAUDE.md's own rule said "After modifying code, run `graphify update .` to keep the graph current (AST-only, no
API cost)". Measured on this tree with the graph rebuilt at `508e0776`:

| command | names in | names out | lost | added | renamed |
|---|---|---|---|---|---|
| `graphify update .` | 3,169 | 2,824 | **345** | 0 | 0 |
| `graphify cluster-only . --no-viz` | 3,169 | 3,225 | **0** | 56 | 0 |

`update` re-keys the table by community id and keeps only the names it can still place; for each of the 345 it
could not, it wrote a raw symbol name into the untracked `.graphify_labels.pending.json`
(`Illuminate\Pagination\LengthAwarePaginator`, `ProviderFulfillment`), which is a fallback and not a name a
reader can use. Every signature value changed between the two builds and no id kept its hash, so the names
`update` did carry over were carried by id alone. The 56 `cluster-only` added are the 56 new communities the
rebuilt partition holds.

So the commit saves the artefacts at the current head -- GRAPH_REPORT.md now reads "Built from commit:
`508e0776`" over 77,985 nodes and 3,225 communities, and labels and signatures cover all 3,225 with identical key
sets -- corrects the rule that caused the loss, and adds
`tests/Unit/Ci/TheCommittedGraphNamesEveryCommunityOnceTest.php`: every community has exactly one name and one
signature in both directions, the count is at least 3,225 as a constant rather than as "whatever is committed",
no name is a non-string, and the set of `graphify-out` paths `.gitignore` lets back in is exactly those four
files. Red proof: the file rebuilt exactly as `update` left it answers 4 tests, 14 assertions, 2 failures, the
message naming the command to use instead.

It reads the files rather than git, so it answers the same in a container with no history as in CI.

## Round 19, hundred and thirteenth pass -- one column, four answers, and a word reached it by every door

`049e383d`. `products.current_stock` is written from a posted figure by four stock screens, and they answered the
same figure four different ways. Measured, one product, shelf at 10, SQLite:

| posted | v3 updateProductQuantity | v3 updateRestockQuantity | vendor panel | admin panel |
|---|---|---|---|---|
| `'banana'` | 200, wrote `'banana'` | 200, wrote `'banana'` | wrote `'banana'` | wrote `'banana'` |
| `'-5'` | 200, **wrote -5** | 403, unchanged | refused | refused |
| `'4.7'` | 200, wrote 4.7 | 200, wrote 4.7 | wrote 4.7 | wrote 4.7 |
| `''` | 200, wrote `''` | 403, unchanged | refused | refused |
| `'0'` | 200, wrote 0 | 200, wrote 0 | wrote 0 | wrote 0 |

Three asked `$posted >= 0`, which refuses a negative and nothing else, because `'banana' >= 0` is TRUE in PHP 8
and so is `'4.7' >= 0`. `updateProductQuantity` asked nothing at all, which is why it alone stored -5: a shelf of
minus five units, read as out of stock by every `current_stock > 0` clause in the catalogue while the restock
screens show a figure no stocktake can produce.

What a word does to the row is an ENGINE question, which is why this was driven at the doors. The column is
INTEGER. SQLite stores the string as it stands, the row reads back as 'banana', and the model's `integer` cast
turns it into 0 -- the shelf silently empties. MySQL and MariaDB in strict mode refuse the UPDATE: a 500 for the
operator, an unhandled error for the app. One figure, three outcomes, chosen by which database an installation
runs.

All four now ask `App\Services\Catalogue\ShelfQuantity::unitsOnTheShelf()`:
`filter_var($value, FILTER_VALIDATE_INT)` floored at 0 -- the same function
`CartManager::wholeUnitsACustomerMayOrder()` asks of a cart line and
`ProductBarcodeSheetService::isAllowedQuantity()` asks of a sheet of labels. The floor is 0 and not 1 because an
empty shelf is a real answer where an order of nothing is not. Each door refuses the way it already refused. The
apps post a Dart `int` through a numeric keyboard -- `restock_repository.dart` sends `"current_stock":
currentStock` from `int.parse()`, which throws on a word before any request is made -- so `'012'`, `'1e3'` and
`'2.0'`, which the judge also refuses, are figures no shipped caller sends.

**WHAT WAS NOT TOUCHED.** The panels' refusal `product_quantity_can_not_be_less_than_0_` now stands for three
reasons and names one. That key has no text in ANY of the seven locales, so every reader already gets the
humanised English key: it is one of the 1,198 this branch measured and left, because the wording of an
untranslated key is the owner's. The rule was the defect; the sentence is not a session's to write.

**THE FAMILY IS TEN, NOT FOUR.** Reading these enumerated every method in the five files that writes the column
from a request figure. Four are the stock screens. Six are the product forms, answering two further ways:
`ProductService::getAddProductData`, `getUpdateProductData` and both versions' `add_new` take
`abs((int) $posted)`, so a word becomes 0 and a posted -5 becomes a shelf of FIVE -- the opposite sign, stored as
a fact; while v2's `update` and v3's `updateProduct` write the figure raw with nothing asked of it, exactly as
`updateProductQuantity` did. Those two hold a second defect found while reading them: `$stock_count` is computed
above the write, summing the variation quantities or casting the posted figure, and then never read, because the
write takes `$request->current_stock` -- so editing a product with variations throws the variation total away
where the matching ADD path uses it. Task #226, with validators of their own to be named in.

So the new test is a partition rather than a spot check: it finds every such method, asserts the set is exactly
ten, and splits them into the four that ask the judge and the six that do not, recording what each of the six
currently does. A seventh unread writer, or one of the six quietly changing shape, fails it.

The census had to be taught twice what a write is. Reading whole files it failed on
`Vendor\Product\ProductController::update()`, whose `if ($request['current_stock'] > 0)` tests whether there is
stock to tell waiting customers about, and on `Admin\Product\ProductController::getStockLimitList()`, whose
`$orderBy = ['current_stock' => 'desc']` sorts a list. A method counts only if it both writes the column and
reads the figure from the request. The first of those is why the posted-figure register GAINS an ANSWERED row
rather than losing one.

Measured: 22 and 124 on the driving file, 56 and 195 with the register and the admin neighbour; 11 red with the
three controllers stashed -- every refusal of a word, a fraction, a digit-leading word and exponent notation at
all four doors, plus the source census. The negative and the empty string stayed GREEN on the panels in the red
run, because `>= 0` already refused those two: that is the measurement saying what the old comparison did and did
not do, and it was taken before the fix, not after.

Census 23 rows to 22, 7 unread to 5. 17 answered + 5 unread = 22, against the census's own total.

Three guards went red on this stretch's own documentation, and each named its remedy. The citation checker
found one orphan: `axis-k-flutter-seller-app.md:431` still named
`test_the_old_limit_rule_still_refuses_with_a_403_and_no_link_is_made`, the test `8194c4e2` deleted. That is the
guard doing exactly what it exists for, and -- in its own words -- a renamed test is often a changed subject, which
this was: the criterion now records that the `limit > 270` clause was removed and names the two tests that replaced
the one that pinned it. The migration register moved one count, 719 test files to 720, the new driving file. The
executive assessment moved two, 1,189 criteria whose evidence was read after the merge to 1,190 and 400 naming
neither head to 399, because the corrected criterion now names a test on this head. Both were regenerated by their
own tools. `tests/Unit/Ci` whole: 401 tests, 73,787 assertions, green.

## Round 19, hundred and fourteenth pass -- the six product forms, and the 500 that came from a field name the form invents

`049e383d` settled the four stock screens. The six product FORMS write the same column and answered three more ways: the admin
and vendor panels' add and edit, which both go through `ProductService`, and seller API v2 and v3's add and edit. No validator on
any of the six named `current_stock`. `grep -rn current_stock app/Http/Requests/` returned nothing at all.

Measured on the panel's two writers, by handing a request to `getAddProductData()` and `getUpdateProductData()` and reading the
`current_stock` each returned:

| posted | getAddProductData | getUpdateProductData |
|---|---|---|
| `'banana'` | 0 | 0 |
| `'-5'` | **5** | **5** |
| `'4.7'` | 4 | 4 |
| `''` | 0 | 0 |
| `'1e3'` | 1000 | 1000 |

`abs((int) $posted)` is the whole of it. A word is an empty shelf and nobody is told; a posted minus five is a shelf of five.

With variants the figure is the sum of the posted per-variant quantities instead, and there the posted STRING reached the
arithmetic. Measured on the panel's add, one attribute with two options:

| qty_S | qty_M | posted total | written |
|---|---|---|---|
| `'3'` | `'4'` | `'99'` | 7 |
| `'-5'` | `'4'` | `'99'` | 9 |
| `'banana'` | `'4'` | `'99'` | TypeError: abs(): Argument #1 ($num) must be of type int\|float, string given |
| `''` | `'4'` | `'99'` | TypeError, the same one |
| `'4.7'` | `'4'` | `'99'` | 8, while the variation JSON holds 4.7 |

The first row is the one that matters most: the posted total of 99 is IGNORED and the sum used, which is right. The 500 comes
from a field whose name the form invents from the option names -- `qty_Red-S`, `qty_XL` -- so no static rule set could ever have
named it, which is the real reason this family had no bound. The two seller API add paths reach the same crash one step earlier,
in `$stock_count += $item['qty']`: `Unsupported operand types: int + string`.

And both seller API EDIT paths computed that sum and threw it away, writing `$request->current_stock` raw. One form saved twice
gave the shelf two definitions. Both apps disable the top-level box while variants exist and fill it with their own computed sum
(`variation_controller.dart::calculateVariationQuantity()`), so a shipped client sent the same figure either way and the
divergence never showed; a plain POST sets the two independently. That is why reading the apps first mattered: the server-side
contradiction is real, and the user-visible symptom is not, so the fix is to make the server consistent and NOT to change what
the box accepts.

`ShelfQuantity::rulesForThePostedFigures()` takes the posted field names and answers `nullable|numeric|min:0` for
`current_stock` and for every `qty_*` the request carries. That shape is not invented here: `StoredFileNames::forColorImages()`
already asks the colour-image fields the same way, for the same reason. All six validators carry it. The two edit paths write
`$stock_count`. The `abs()` on the two totals is gone, a sum of non-negative figures having nothing to take the absolute value
of; the one on a variant's own quantity stays, because dropping it would change the TYPE in the variation JSON from a number to
the posted string, and every reader of that JSON would have to be re-measured.

The four API refusals also MOVED, from below the variation loop to above it, and this is the part that would have been missed by
reading the rules alone: the loop added the figures up BEFORE the refusal was returned, so `qty_Red = 'banana'` still crashed
with every rule in place. Nothing between the two positions registers anything further on the validator, so it is the same
refusal, produced before the arithmetic instead of after.

Not changed, and pinned so the deferral is visible: a fraction. Both apps' quantity boxes are
`CustomTextFieldWidget(isAmount: true)`, whose formatter is `FilteringTextInputFormatter.allow(RegExp(r'[0-9.]'))` -- the money
formatter, on a quantity box -- so a seller can type `4.7` on a shipped screen and the server stores 4. Whether a shelf may be a
fraction is a decision about what a seller may type.

Measured: 34 and 74 on the driving file, green. With the six app files stashed, 29 failures and 1 error of 34 -- every refusal
at every path, both panel writers' sign flip, the add-versus-edit disagreement, and the source census, which names both edit
paths by the line each wrote. The census needed correcting once before it could do that: its first regex read
`$product->current_stock = ...` but not `'current_stock' => ...`, so it caught v2 and not v3, which is the same class of miss as
the comment-stripping one two passes ago -- a census is only as wide as the forms it spells.

The 2,085-test net over the change then reported one red, and it was the right kind. The characterization test of the pass
before -- `AShelfFigureIsAWholeNumberOfUnitsTest::test_the_product_forms_still_answer_the_figure_their_own_way` -- existed to
pin that these six forms still took `abs()`, and said in its own words that the commit which changed them had to change it and
say so. So it was rewritten and not deleted. `THE_FORMS_STILL_TO_READ`, which mapped each form to the shape of its defect
(`abs` or `raw`), is now `THE_FORMS_AND_WHAT_BOUNDS_THEM`, mapping each form to the file that names the rule set answering for
it: the two panel builders to `ProductAddRequest` and `ProductUpdateRequest`, the four API methods to their own controller. The
test now asserts the opposite of what it used to assert -- no form takes `abs()` of the posted shelf figure, and every form has
an owner which asks the question -- while keeping the one clause that did not change, that none of the six asks
`unitsOnTheShelf()`, because that judge answers for one figure under a name the code knows and a form invents
`qty_<combination>`. Proved both ways: green on this tree, and with `app/` checked out at `634457c7~1` it fails on
`getAddProductData` by name. A characterization test is a record of a defect, so closing the defect is a change to the record,
and the record is what makes the change visible.

## Round 19, hundred and fifteenth pass -- the price one line above the quantity, and the empty box the last pass left open

`634457c7` bound the quantity a product form posts per variant. The price sits one line above it in the same loop and was bound
by nothing. Measured by handing a request to the two panel writers with one attribute and one option posted:

    posted price_S   stored variant price
    'banana'         TypeError: abs(): Argument #1 ($num) must be of type int|float, string given -- 500
    ''               the same TypeError
    '5abc'           the same TypeError
    '-5'             5          the opposite sign, converted and stored as the variant's price
    '-0.5'           0.5        likewise
    '4.7'            4.7
    '12.50'          12.5
    '1e3'            1000
    '0'              0

So a seller who typed a minus sign sold that variant at the positive price, and anything that was not a number at all was a
500 rather than a refusal. Seven sites do it: `ProductService::getVariations()`, which both panel forms reach, the add and
edit paths of seller API v2 and v3, and -- found by the census and not by reading the forms -- the two panel STOCK screens,
`Admin\Product\ProductController::updateQuantity` and the vendor twin, which rebuild the same variation array in a loop of
their own. The stock screens' loop also takes `qty_*` raw, which is the figure `049e383d` judged at the top level in those
very methods: the top-level figure went through `ShelfQuantity::unitsOnTheShelf()` while the per-variant one two lines down
went through `abs()`. Measured at those two doors with a throwaway probe, by calling `updateQuantity` on both panels with a
`type` posted: a word in the hidden price field is a 500, a `-5` is stored as `+5`, a `4.7` quantity lands in the variation
JSON as 4.7, and with `current_stock` ALSO bad the 500 comes first -- so the screen's own refusal of a bad shelf figure is
unreachable while the hidden field is bad. That pair is NOT bound in this pass and NOT driven by a committed test; the census
below pins that the seven sites have not grown, and binding the two stock screens is the next pass.

The owner moved. `ShelfQuantity::rulesForThePostedFigures()` was named for a class about the shelf, and a price is not a figure
that becomes a shelf, so the rule set is now `App\Services\Catalogue\PostedProductFigures::rules()` and `ShelfQuantity` keeps
`unitsOnTheShelf()` alone. Seven call sites and three documents moved with it. The new class also carries
`PostedProductFigures::amount()`, the money counterpart of `unitsOnTheShelf()`, for the two stock screens, which refuse by
toast rather than by a rule set and are bound in their own pass.

The floor is the one the form itself declares. `_sku-combinations.blade.php` writes the variant price as
`<input type="number" min="0" step="0.01" required>` and the variant quantity as `min="1" max="100000" step="1" required`. So
zero stays a price the screen offers -- a free variant -- where `unit_price` is `gt:0` as of `d9404bfc`, and a fraction stays,
because money is fractional and `step="0.01"` says so. Had the rule been copied from `unit_price` it would have refused a free
variant that the screen has always allowed.

And the pass before this one left a hole, found while writing the price rule rather than by a test: `nullable|numeric|min:0`
lets an EMPTY string through, and `abs('')` is the same TypeError as `abs('banana')`. So `qty_S=''` was still a 500 at all six
forms after `634457c7`. The two figures are now asked different questions for a measured reason: the top-level total stays
`nullable`, because a digital product's form posts no shelf and every writer of the column reads `(int) ''` as 0 without
arithmetic, while a variant's own figure is `required`, because it goes straight into `abs()` and `+=`. The form says the same
-- both variant inputs are marked `required` in the blade -- and a rule is built only for a field the request actually
carried, so this cannot refuse a form that posts no variants.

Measured: 18 and 60 on the new driving file, 75 and 264 with the two files of the pass before. With `app/` stashed, 11 of 18
fail -- every refusal at every path, and the minus sign. The seven cases that still pass are the five legal prices, which pass
either way, and the two rule-set tests, which read the new class: an untracked file survives `git stash push app/`, which is
worth knowing about this proof and not a gap in it.

## Round 19, hundred and sixteenth pass -- the same screen judged the total and handed the variants to abs()

The two panel stock screens, `Admin\Product\ProductController::updateQuantity` and its vendor twin, rebuild the whole variation
array from the form in a loop of their own, byte-identical to `ProductService::getVariations()`'s. `049e383d` gave the figure
at the top of that method the judge. The figures two lines down went to `abs()`. Measured by calling `updateQuantity` on both
panels with a `type` posted -- admin and vendor identical in every row:

    price_S     qty_S       both panels
    'banana'    '3'         TypeError: abs(): Argument #1 ($num) must be of type int|float, string given -- 500
    ''          '3'         the same TypeError
    '-5'        '3'         variation [{"price":5,...,"qty":3}]   the sign flipped
    '4.7'       '3'         price 4.7
    '10'        'banana'    the same TypeError
    '10'        ''          the same TypeError
    '10'        '-5'        qty 5                                 the sign flipped
    '10'        '4.7'       qty 4.7 in the JSON

And with `current_stock` ALSO bad, the 500 came FIRST. The loop sits above `if ($stockCount !== null)`, so while a variant
figure was bad the screen's own `product_quantity_can_not_be_less_than_0_` was unreachable: the operator got a 500 where the
screen had a refusal ready to show. With a good price and a bad shelf it refused correctly and left `variation` as `[]`, which
is how the interaction stayed hidden. The price field is HIDDEN on this form (`_edit-restock-combinations.blade.php`), so a bad
one was not something the operator could see, let alone correct.

The bound is `PostedProductFigures::variantRules()`, applied with `$request->validate()` -- the shape `0ca9d75c` used for the
panel screens that bound delivery money, and the reason it is right here is the wording: a bad variant figure is now answered
with Laravel's own message from `validation.php`, which has text in every locale, where this screen's own key has text in none
of the seven. `rules()` now composes `['current_stock' => ...]` with `variantRules()`, and the stock screens ask for the second
alone, because they judge the total themselves and refuse it in their own voice. A rule set that named it twice would answer in
two voices for one figure.

Not made stricter: the fraction. The blade declares the variant quantity `step="1"` on this screen, and `isAmount: true` in
both apps' boxes is what keeps the forms' fraction deferral open, so the screen COULD have been stricter than the six forms
that post the same field name. It is not, deliberately: one question for one figure, and the deferral stays in one place.
`test_a_variants_figures_may_be_a_fraction_here_as_they_are_on_the_forms` pins that `4.7` and `1e3` are still taken.

`abs()` is left in the loop, as it is in `getVariations()`, and for the same reason: unreachable now with anything but a
non-negative number, and dropping it would change the TYPE stored in the variation JSON from a number to the posted string.

Measured: 35 and 187 on the driving file, 88 and 322 with the two files of the passes before. With `app/` stashed, 7 errors and
4 failures -- the TypeErrors at both panels for a word, an empty box and a word with digits in front, the two sign flips, and
the shelf refusal the 500 was hiding.

Worth recording about the tooling: this was found by grepping for `$request['price_' . str_replace(...)]`, not by a census.
`which_posted_figures_no_rule_set_names.php` reads figures used in COMPARISONS, and these went into `abs()`; and no census
reads a posted field whose NAME is built at runtime from the option values. The count is unchanged at 22 after this fix,
because these two sites were never in it. That is the same blind spot `#211` named from the other side.

## Round 19, hundred and seventeenth pass -- a fixture that named a discount type no till has ever offered

Dispatch run 49000929975 (head `049e383d`) finally left the queue and ran, and the shard `Tests, SQLite (PHP 8.2,
storefront-security-channels)` reported `Tests: 13065, Failures: 3`. All three were in
`tests/Feature/Security/SellerApiPosOwnershipTest`, and all three reproduced here on the current head
(`19 tests, 87 assertions, 3 failures`): `test_the_cart_of_another_sellers_product_is_not_priced` and
`test_the_cart_of_the_in_house_product_sharing_the_sellers_id_is_not_priced` each asserted 404 and got 403, and
`test_the_seller_can_still_price_a_cart_of_their_own_product` asserted 200 and got 403. The cause was this branch's
own `2f3e669b`, which gave `POSCartController::getTaxAmountCart()` the validator it had never had, including
`'extra_discount_type' => ['nullable', 'in:percent,amount']`, answering 403 through
`Helpers::validationErrorProcessor` when it fails -- while the round-14 fixture at
`SellerApiPosOwnershipTest::cart()` posted `'extra_discount_type' => 'flat'`. Before `2f3e669b` nothing read the
field, so the fixture's value had never had to be a real one.

Which side was wrong was decided by reading the two callers rather than by preference. In the seller app the field
comes from one dropdown whose items are a literal list --
`DropdownButton<String>(items: <String>['amount','percent'] ...)` at
`lavkooappseller/lib/features/pos/widgets/extra_discount_and_coupon_dialog_widget.dart:49` -- whose controller
defaults to `'amount'` (`coupon_discount_controller.dart:30`) and is reset to `'amount'` on every till open
(`pos_screen.dart:79`); `onPlaceOrder()` hands that same value to `PlaceOrderBody.extraDiscountType`
(`pos_screen.dart:823`), and `CartController.getTaxAmount()` sends that body to this very endpoint. The panel's own
till offers the same two in a `<select>` with no third option, in both copies
(`resources/views/{admin,vendor}-views/pos/partials/modals/_add-discount.blade.php:14,18`). A grep over `app/` and
`Modules/` finds the written values in use are `'percent'` (`POSCartController:133`, `OrderManager:3471`) and
`'free_shipping_over_order_amount'` (the free-delivery reports), never `'flat'`. So `in:percent,amount` is the
pair, the rule stands, and the fixture was the stale side: it now posts `'amount'`, with the four call-site
citations written into the helper's docblock so the next reader does not have to measure it again.

Nothing was added to pin the rule, because it is already pinned where it belongs:
`tests/Feature/Pos/ACartWorthNothingTakesNoShareOfADiscountTest` refuses
`['extra_discount_type', 'flat']` by name among its cart-level figures (line 88) and takes both
`'amount'` and `'percent'` as the figures the till really sends (lines 107-108). After the correction that file and
the ownership file run green together: `37 tests, 119 assertions`.

Every red job of that run was then read to the end, and the five of them reduce to exactly two causes. Three shards
-- `Tests, SQLite (PHP 8.3, the-rest)`, `Tests, SQLite (PHP 8.2, the-rest)` and `Strict-mode tests, MariaDB 11.4.2
(fulfillment, costs and the rest)` (`Tests: 6382, Assertions: 100042, Failures: 2`) -- failed on the same two
meta-guards, `EveryTestACriterionNamesIsInTheTreeTest::test_every_test_method_a_criterion_names_is_declared_in_this_tree`
(the `axis-k-flutter-seller-app.md:431` orphan) and
`MigrationRegisterIsCompleteTest::test_the_register_is_what_its_tool_produces`; both were already fixed by
`7ed5edaa`, which this run's head `049e383d` predates. The other two --
`Tests, SQLite (PHP 8.2, storefront-security-channels)` and `Fulfillment, security and customer tests, MariaDB
11.4.2` (`Tests: 7176, Assertions: 29475, Failures: 3`) -- are the three `403 is identical to 404 / 200` lines this
pass fixed. So nothing in run 49000929975 is an open defect, and nothing in it is a reason to hold the citations:
what it shows is that a run on a head carrying both fixes should be green on all four engines.

## Round 19, hundred and eighteenth pass -- the vendor asked the box, and told nobody what the rows said

Saving a product has two consequences besides the save. The customers waiting for a sold-out variant are told it is back
(`ProductTrait::updateRestockRequestListAndNotify()`), and a clearance row whose flat discount is now larger than the
product's cheapest price is switched off (`updateStockClearanceProduct()`). Both read the SAVED rows. The vendor panel
asked a question of its own first -- `if ($request['current_stock'] > 0)` around both calls in
`Vendor/Product/ProductController::update()`, there since the first commit `34dce658` -- and that figure is not the one
the save produces. The box it comes from carries the total the product HAD
(`value={{ $product['current_stock'] }}`, `{admin,vendor}-views/product/update/_pricing-others.blade.php:84` and `:90`),
while for a product with variants `ProductService::getUpdateProductData()` writes the SUM of the posted variant
quantities instead (`ProductService.php:706`). So a vendor who raises a variant from 0 to 50 on a sold-out product posts
a 0 in that box, and the guard shut on the consequences of their own edit.

Measured by driving both panels' real `update()` on one sold-out variant product, one posted form (`current_stock` 0,
`qty_S` 50), one customer waiting on variant `S`, and one active clearance row whose flat discount of 20 sits above the
product's cheapest price of 10:

    panel                         saved current_stock   restock rows left   clearance row active
    admin   update()                     50                   0                    0
    vendor  update()  (before)           50                   1                    1
    vendor  update()  (after)            50                   0                    0

The seller API's own `updateProduct` (`RestAPI/v3/seller/ProductController.php:1454-1455`) never had the guard, so the
same seller editing the same product from the app was already told both things. The vendor panel was the one surface of
three that was not, which is what made the guard a slip rather than a decision. Removed, with the measurement written
above the two calls. A sale that really does leave the shelf at nothing still tells nobody it is back, because the
helper asks the rows: `test_a_vendor_leaving_the_variant_at_nothing_tells_nobody_it_is_back` holds that.

The clearance half was the same twenty lines three times. `updateStockClearanceProduct($product)` was declared in
`Admin\Product\ProductController`, `Vendor\Product\ProductController` and `RestAPI\v3\seller\ProductController`, and the
three were byte-identical -- md5 `779832d0d3de6561587e8a42a9522294` over each method. It now lives once, as
`StockClearanceProductService::deactivateWhenTheDiscountNowExceedsTheLowestPrice()`, on the service that already owns
what a clearance discount may be (passes 152 and 172). Each controller swapped its two clearance repository injections
for that one service; the repositories were used by nothing else in any of the three.

Driving the panels' real `update()` needed the fixture to carry the columns production has, and three guards said so in
the same run rather than letting a fixture-only truth through:

  - `tests/Support/BuildsProductCatalog.php` was missing 17 `products` columns the update writes (`code`, `barcode`,
    `unit`, the three tax columns, the five digital-product columns, `video_provider`, `video_url`, `color_image`, the
    three SEO columns), 12 `product_seos` columns, 4 `stock_clearance_products` columns and that table's timestamps,
    and the three tax tables
    (`system_tax_setups`, `taxes`, `taxables`) that `VatTaxManagement::getUpdateTaxData()` reaches. Each was given the
    migration's own type and nullability.
  - `HarnessMoneyColumnsMatchProductionTest` caught `products.tax` declared `decimal(40,20)` where
    `2025_08_23_235027_modify_tax_related_column_in_products_table.php:15` makes it `string()`.
  - `FixturesKeepProductionsNullabilityTest` caught `products.color_image` added as nullable where
    `2023_02_06_124447_add_color_image_column_to_products_table.php:17` declares it NOT NULL. The file's divergence
    count is back at its census ceiling of 34, and the branch total at 707.

Nine test files then declared `products.code` and `products.barcode` for themselves on top of the trait -- a duplicate
column on SQLite is a hard error, which is how they were found (116 errors in the first net run). Each
`Schema::table('products', ...)` block that added only those two was removed, so the trait is the one place they are
declared.

`EveryPostedFigureNoRuleSetNamesIsAccountedForTest`'s register lost its row for
`Vendor/Product/ProductController.php update() current_stock >`, as that test asks: the comparison is gone, so the
census no longer prints it. Its note had read "Not a bound on the figure: `if ($request['current_stock'] > 0)` is the
test for whether there is stock now, so the customers waiting on a restock are told" -- which this pass measured to be
the opposite of what it did on the edit that matters. `StorefrontCatalogTest`'s price-and-market register lost
`Admin/Product/ProductController.php` for the same reason: its only mention of a product price was the
`$minimumPrice = $product['unit_price']` inside the method that moved, and the service it moved to names no market
column, so nothing joined the list in its place. Eight files, not nine.

Checks: the new test 8 tests / 20 assertions green, and red before the fix on exactly four -- the two vendor behaviour
tests and the two source censuses -- with the admin reference tests green throughout, which is the asymmetry itself.
The net of every file naming `ProductController` or `StockClearanceProductService` plus every user of the widened
fixture, 94 files: `Tests: 2078, Assertions: 12064, Skipped: 4`, green. `tests/Unit/Ci`: `Tests: 400, Assertions:
73793`, green.

## Round 19, hundred and nineteenth pass -- the census could not spell the field name, so nine 500s were invisible to it

`which_posted_figures_no_rule_set_names.php` reads what the code DOES with a posted value: every `$request['x']` beside
an arithmetic operator or a size comparison, in a method where no rule set names `x`. Passes 114 to 116 fixed nine sites
that census never reported, and both reasons it missed them are now closed.

The first is the field NAME. A product form posts one `qty_<combination>` and one `price_<combination>` per variant,
under names it builds at runtime from the option values it was handed: `$request['price_' . str_replace('.', '_',
$combination)]`. No name appears in the source, so nothing could match. The census now reads the literal stem and
reports the family -- `price_*`, `qty_*` -- which is what a reader can go and look for.

The second is the SHAPE of the use. All nine sites are `abs($request['price_' . ...])`, with no operator anywhere near
them, and `abs('banana')` is `TypeError: Argument #1 ($num) must be of type int|float, string given` -- the same 500
this census exists to find. It now reads a posted value handed straight to one of PHP's own numeric built-ins (`abs`,
`round`, `floor`, `ceil`, `sqrt`, `intdiv`, `fdiv`, `number_format`, each declaring `int|float $num` on PHP 8.3.6) as a
figure used as a number. `max` and `min` are deliberately not in that list: they take `mixed` and compare.

Those two passes alone printed ten new rows, and eight of them are bounds the census could not see rather than figures
nobody asked about. So the third change is the one that reads them: a rule set BUILT from the request's own keys.
`$request->validate(PostedProductFigures::variantRules(fields: array_keys($request->all())))` is the only way a field
name a form invents can be bounded at all, and the census now resolves such a builder -- the literal keys of the array
its method returns, plus one `<stem>*` per string in any `self::CONST` array the method consults, one level down
through `self::otherMethod()`. That is what silences eight of the ten:

    row                                                            why it left again
    Admin, Vendor ProductController::updateQuantity  qty_*/price_*  variantRules(fields: array_keys($request->all()))  (pass 116)
    v2, v3 seller ProductController::add_new/update   price_*       rules(fields: array_keys($request->all()))         (passes 114, 115)

The two that stay are `ProductService::getVariations() price_*` and `qty_*`, and they are the census's own first-order
limit, answered in the register: that service has no rule set of its own and is reached only through
`getAddProductData()`/`getUpdateProductData()`, whose only callers are the four panel product-form actions, each taking
`ProductAddRequest` or `ProductUpdateRequest`. Both FormRequests end `rules()` with `PostedProductFigures::rules(fields:
array_keys($this->all()))` -- `$this->all()`, inside the FormRequest, which the census reads a builder on `$request` but
not on `$this`.

21 rows before, 23 after, 5 of them still unread. A census that grows by two while nothing breaks is the measurement
worth keeping: ten sites it could not see are now visible, and eight of them were already answered.

`EveryPostedFigureNoRuleSetNamesIsAccountedForTest`'s own data provider was keyed by path and method, so the sixteen
answers ran as thirteen cases and three reasons were never checked -- the last of each method silently replaced the
rest. Keyed by the whole line it is eighteen answers in eighteen cases.

One word of prose moved a generated document: `build_migration_register.php` counts a migration's verification as the
test files whose source contains a column name (`build_migration_register.php:669`), and `provider_cities` has a column
called `prefix`, so writing "the literal prefix" in a test docblock made the register claim 131 verifying files where
130 verify it. The sentence says "the literal stem of the name" instead; the register is unchanged, and the count stays
true.

Checks: the register test 22 tests / 44 assertions green, and red before its two new rows on exactly the two lines the
new passes print. `tests/Unit/Ci` with the four tests that drive figures this census reads
(`APageOfAListIsAskedForInNumbersTest`, `AnExchangeRateIsANumberAboveZeroTest`, `APriceFilterIsANumberOrNothingTest`,
`AWithdrawalAmountIsANumberBeforeItMovesMoneyTest`): `Tests: 514, Assertions: 74180`, green.

## Round 19, hundred and twentieth pass -- a filter nobody can set, with two 500s and a wrong answer in it

`?ratings=` was the last stock-and-catalogue line of the posted-figure census outside the coupon family, and reading it
found a filter NOTHING sends: no storefront form, no theme partial, no API route, and neither Flutter app. No theme
reads the star facet the flash-deals screen computes beside it either. It is a GET parameter all the same, so any
visitor can append it to a URL, and its two readers were each wrong in a different way.

`ProductManager::getProductListData()` had the shared one:

    ->when($request['ratings'] != null, function ($query) use ($request) {
        return $query->whereHas('rating', function ($query) use ($request) {
            return $query;                        // the posted star is never read
        });
    });

So `?ratings=5` on any list screen kept every product that had any review at all, a one-star beside a five-star, and
dropped every product with none. Not a crash: a wrong answer, which is why nothing ever pointed at it.

`Web\ProductListController::getFlashDealsView()` had the other, and it ran AFTER `->paginate(20)`. Three faults, all
three measured rather than recalled, because one of them is the opposite of what the code suggests:

    $product->rating->pluck('average')[0]   ErrorException: Undefined array key 0   -- 500 for one reviewless product
    $request['ratings'] + 1                 TypeError: Unsupported operand types    -- 500 for a word
    $products->map(...)                     answers a Collection, not a paginator   -- the filter saw page one only

The third is the one worth writing down. `Collection::paginate()` does NOT throw in this application: `AppServiceProvider`
gives `Collection` a `paginate` macro (`AppServiceProvider.php:378`). So the block re-paginated the twenty rows already
fetched and counted the total from them, which means a filtered second page was empty whatever the catalogue held.

`App\Services\Catalogue\RatingFilter` is the one judge now, on the model of `PriceFilter` from pass 109 of this round:
five whole stars or no filter at all. What a star MEANS is taken from the dead block itself -- `avg(rating) >= N and
avg(rating) < N + 1` -- and applied in the query, where the no-op closure was, so pagination happens after the filter
and not before it. The subquery is built from `Review::query()` rather than the table, so the review's own global scope
comes with it: outside a panel a review counts only once it is published, which is the set the `Product::rating()`
relation already averages.

Driven through the list query every storefront screen builds from, with both visible products reviewed (product 1 at an
average of 3.5, product 3 at 5):

    ?ratings=      products answered     before this pass
    3              [1]                   [3, 1]
    5              [3]                   [3, 1]
    1              []                    [3, 1]
    banana         [3, 1]                [3, 1]
    0              [3, 1]                [3, 1]
    absent         [3, 1]                [3, 1]

The three bands are the red proof: four failures with the two readers stashed, three of them those rows and the fourth
the source census. The three "no filter" rows were green before and after, which is the family exactly -- the old
closure's answer was right only when it was asked for nothing.

Measured and NOT fixed, recorded in the test so the next reader has it: `getProductsRatingOneToFiveAsArray()` is handed
the query BUILDER rather than its rows. A `foreach` over a non-traversable object iterates its public properties, and an
Eloquent builder's one public property is the underlying query builder, so the loop runs once on something that has no
`rating` and every `isset()` is false. All five facet counts are 0 on every catalogue, and no theme in the repository
reads `$ratings` or `$selectedRatings`, so nothing shows them: a dead display rather than a wrong one, and a separate
question from this bound. **[WRONG, and corrected in pass 125 below: the screen hands the facet its ROWS, the counts are
right, and only the display is dead. The sentence is left standing because the correction is about how it was arrived at,
not only about what it says.]**

The census is at 22 rows, 4 of them unread, and three of the four are the coupon rows CLAUDE.md forbids touching.

Checks: the new test 37 tests / 49 assertions green, red before the fix on exactly the four named above.

## Round 19, hundred and twenty-first pass -- a method call read as a field, and an array union read as arithmetic

The fourth unread row of the posted-figure census was `UserProfileController::addressAttributes() only +`, and reading
it found no figure at all. The site is

    ] + $request->only('zip');

where the `+` unions two arrays and `only` is a METHOD. The census special-cases the four readers that NAME a field --
`input`, `get`, `post`, `query` -- and read every other word after the arrow as a property, so `only` became a field
and its union became arithmetic. It now skips a `$request->name(` that is not one of those four. Measured: 22 rows to
21, that row and nothing else.

One consequence belongs in the tool's own list of blind spots, and is now there: a figure read through a CASTING reader
(`$request->float('x') * 2`, `$request->integer('qty') + 1`) is invisible to this census. That is the right silence --
the cast is the bound, and `$request->float('banana')` is 0.0 rather than a TypeError -- but a reader of the register
should not have to work it out.

What is left is 21 rows, 3 of them unread, and all three are `CouponService::checkConditions`, whose `min_purchase`
condition CLAUDE.md forbids this branch from changing. Every other line of the census is answered with where its bound
is.

Checks: the register test 22 tests / 44 assertions green.

## Round 19, hundred and twenty-second pass -- the test that empties a database, and its guard that nothing called

With the posted-figure census down to its three forbidden coupon rows, the next work came from this branch's own route
document, which names as the largest honest batch "the 32 that say 'no test'. Write the test." Re-measured on this head:
CODED 123, MISSING 78 of 1,775 (it was 130 / 89 on 2026-12-05), and 30 of the CODED rows still say "no test". Most of
what is left in that batch waits on an owner decision or on a CI run. One does not: axis-m:1012, where the clause is

    down() of the three legal-text migrations of PRs 38 and 43 (2026_11_23_120000, 2026_11_24_100000,
    2026_11_24_110000) is called by no test on any of the 142 origin branches

Two of the three CREATE a table, and `EveryNewTableAppliesAndRollsBackTest` has walked them since it was written: it
derives its set from every 2026/2027 migration whose name says create, so both legal-text tables already apply, roll
back and re-apply. The third is an ALTER, and that walk states as a limit that ALTERs are out of scope because they
need the installation's own schema. True of most, not of all: a migration that adds a column to a table THIS programme
created needs nothing borrowed. So the reason only three could be named is that nobody had counted.

Counted, by running all 115 non-create programme migrations in filename order after the create set and reading what
each one changed off the schema rather than off the file:

    29  reach a table this programme itself creates   -- walkable here, and no down() of them had ever been called
     2  change a column's TYPE, not its name          -- the decimal-precision pair, registered separately
    86  cannot run here at all                        -- their table came with the installation dump

`tests/Feature/Migrations/EveryColumnAddedToOurOwnTablesRollsBackTest` (6 tests, 221 assertions) walks the 29 one at a
time, in the order a release runs them: it applies and at least one column of ours appears; `down()` runs and every
column it added is gone with the table still standing; `up()` runs again and brings back exactly the same columns,
because a rollback nobody can re-apply strands the database between two releases. The register is two-directional, and
the 86 are held to changing nothing of ours on their way past -- which is what a half-applied ALTER would look like.

The two registered apart are `carry_three_decimals_on_provider_fulfillment_money` and `..._on_myfatoorah_refund_money`,
which widen money from `decimal(14, 2)` to `(14, 3)` so a fils amount survives being stored. They add no column, so a
walk comparing column NAMES would have called them silent; the shape read here is name => type. Measured on SQLite:
`Schema::getColumns()` answers a bare `numeric` for every decimal there, so that case records that the engine cannot
tell, and on MySQL and MariaDB -- the engines a release runs on -- it is a real measurement of the widening and its
reversal.

TEETH, each measured: a `down()` made to keep its column turns the walk red naming both (`2026_11_29_100200 ... rolled
back and left platform_admin_tokens: mfa_method behind`); a name removed from the register is reported as a migration
nothing rolls back; a name that is not in the directory is reported too.

**And writing it found something worse than a gap.** `EveryNewTableAppliesAndRollsBackTest` drops every table of the
database the run is pointed at. It carried a private `refuseToEmptyAnythingButATestDatabase()`, documented in its own
words as "the most dangerous thing in this file and is why it is guarded" -- and `grep` finds no caller, in that file or
anywhere in `tests/`. `phpunit.xml` pins `:memory:`, so a local run was never in danger; `phpunit.mysql.xml`
deliberately leaves `DB_DATABASE` to the environment, which is the run where it mattered, and the repository's own
helpers say why that is not hypothetical ("a restored copy of the shop, where addon_settings holds every gateway's
encrypted credentials").

Fixed by moving the drop rather than the guard: `Tests\Support\EmptiesTheWholeDatabase` holds the one method that
empties a database, it runs `refuseUnlessDisposableTestDatabase()` first, and both walks use it -- so no class can hold
a guard it forgets to call. The guard chosen is the stricter of this suite's two: it refuses a SQLite FILE as well,
allowing only `:memory:`, which is the right rule for emptying a whole database rather than dropping tables you made.
The duplicated table reader went with it.

The census that would have caught it is now in `RefusesNonTestDatabasesTest`: a test that drops a table NAME it was
handed while also reading what the database holds must go through that trait, or be declared with a reason. 316 files
in this suite call `dropIfExists`; this scan answers three. The two walks go through the trait, and
`MigrationsRunTwiceTest` is declared, because it fingerprints the schema first and drops only tables that were NOT
there when it started, so a real database's own tables are never named. `StaffCountryMigrationTest` reads the listing
to fingerprint columns and drops one table by name, and is correctly not in the scan. TEETH: a throwaway class that
loops `Schema::getTables()` into `dropIfExists` is named by both cases, by path.

Checks: the new walk 6 tests / 221 assertions, the guard census 15 / 22, and the net
(`tests/Unit/Ci`, `tests/Feature/Migrations`, `RefusesNonTestDatabasesTest`, `MigrationsRunTwiceTest`) 703 tests /
74,339 assertions / 150 skipped, green. `MIGRATION_REGISTER.md` regenerated: 30 tables gained one verifying test file,
which is the new walk naming them.

## Round 19, hundred and twenty-third pass -- four red jobs, one fixture, and the two things SQLite cannot tell you

Dispatch run [49012493739](https://github.com/fullstackfull/lavkoo/actions/runs/49012493739) on head `74dfead6` went red in
four jobs. All four are `tests/Support/BuildsProductCatalog`, the catalogue fixture this round's own `bcb8ec15` gave
seventeen more `products` columns, and every one of them is a thing a local SQLite run cannot report.

**1101, a default on a TEXT column.** `Report pagination tests, MySQL 8`
([job 150760023253](https://github.com/fullstackfull/lavkoo/actions/runs/49012493739/job/150760023253)), 64 tests, 12
errors, one line:

    SQLSTATE[42000]: 1101 BLOB, TEXT, GEOMETRY or JSON column 'color_image' can't have a default value
    ... SQL: create table `products` (...)
    tests/Support/BuildsProductCatalog.php:218  (createProductTables)

`bcb8ec15` declared `$table->text('color_image')->default('[]')`, and said why in its own message: the nullability census
had caught the column as `nullable()` where `2023_02_06_124447` declares it NOT NULL, and a default was how that file's
divergence count was kept at its ceiling of 34. MySQL and MariaDB refuse a default on a long column when the table is
CREATED, so on a server engine that fixture's `products` cannot exist at all and every test of the file dies in `setUp`.
SQLite takes the default without a word.

Production's own shape answers both: TEXT, NOT NULL, no default -- which means the value is supplied on insert, as
production's writers do and as `CallsSellerProductApi` and `GrantsSellerMarkets` already did (`'color_image' => '[]'`).
So the column is declared exactly as the migration declares it, `insertProduct()` carries the `[]`, and the one other
place that inserts a product row into this fixture's table (`StorefrontCatalogTest:113`) carries it too. The census stays
at 955 / 707 / 248 and the engine stays happy -- the two conditions the default could not meet at once.

**The guard this family did not have.** `HarnessColumnTypesMatchProductionTest` compares a fixture's column TYPE with
production's; it says nothing about defaults. The rule that catches this one needs no production tree at all:

    a column of a long type -- any TEXT or BLOB size, json, binary, the geometry types -- may not carry a default

`tests/Unit/Architecture/NoTextOrJsonColumnIsGivenADefaultTest` scans `database/migrations`, `database/seeders`,
`Modules` and `tests` for a declaration chain holding both, splitting on `;` so a chain written over several lines is
read whole. It runs on SQLite, where the engine itself cannot raise the error, so the next one fails at the commit that
writes it rather than in a red job an hour later. A second case asserts the scan reads the long columns this repository
declares (over 500), so it cannot pass by reading nothing. Measured: the repository held exactly ONE such declaration,
the one above. TEETH: putting it back names the file and the statement.

**1054, a column the fixture never declared.** `Catalog tests, MariaDB 11.4.2`
([job 150760023337](https://github.com/fullstackfull/lavkoo/actions/runs/49012493739/job/150760023337)), 935 tests, 3
errors, all three in `ARestockedShelfTellsTheSameCustomersWhicheverPanelRaisedItTest` -- the test `bcb8ec15` added:

    Unknown column 'stock_limit' in 'field list'
    SQL: select `stock_limit` from `sellers` where `id` = 5 ...
    app/Services/Marketplace/InventoryService.php:316   (stockLimitFor)
    app/Observers/SellerWebhookEventObserver.php:105    (stockCrossedTheLine)

The vendor save now reaches the low-stock webhook -- which is the point of that commit -- and the webhook asks the
seller's own threshold before it decides anything. The fixture's `sellers` table had three columns. `2025_06_26_233404`
gives it `integer('stock_limit')->default(0)`, which is what `BuildsPlatformAdminWorld` and `BuildsSellerMarketWorld`
already declare, and what this fixture now declares.

Why no local run could have told me: measured in isolation, SQLite answers that query with the STRING `'stock_limit'`,
which `(int)` makes 0, which `stockLimitFor()` reads as "this seller set no threshold" and returns from. The same
asymmetry `AColumnAFixtureNeverDeclaredIsSilentOnSqliteTest` was written for in the last round, reached through a cast
instead of a `where`, and silent for the same documented SQLite rule: a double-quoted identifier that resolves to
nothing is a string literal.

**Three types the census had already named.** `Tests, SQLite (PHP 8.2, the-rest)`
([job 150754947449](https://github.com/fullstackfull/lavkoo/actions/runs/49012493739/job/150754947449)) and
`Strict-mode tests, MariaDB 11.4.2 (fulfillment, costs and the rest)`
([job 150760022616](https://github.com/fullstackfull/lavkoo/actions/runs/49012493739/job/150760022616)) both failed the
same three cases of `HarnessColumnTypesMatchProductionTest`, and each failure named the column and the migration line to
read:

    products.digital_product_file_types   production longText   fixture text       narrower
    products.digital_product_extensions   production longText   fixture text       narrower
    products.meta_description             production string     fixture longText   wider

Each is now the migration's own type. That guard runs on either engine, so this one WAS visible locally -- the commit
that wrote the columns did not run it. The lesson there is the net's, not the engine's.

Checks: the five fixture-versus-production censuses (types, nullability, money, the silent-where guard, the new
long-column guard) 37 tests / 176 assertions green on SQLite; `tests/Feature/Reports` on MariaDB 10.11.14, the suite
whose 12 errors started this, 64 / 138 green (CI's figure on the bad head was 64 / 119 with 12 errors); and the 31 test
files that use this fixture, on MariaDB.

## Round 19, hundred and twenty-fourth pass -- the claim of a run that died, proved in a process that really died

`SendAbandonedCartReminders`'s own docblock makes a promise about a crash:

    Every send is written to `abandoned_cart_reminders` **before** the mail leaves, keyed
    uniquely on (cart_group_id, stage). A second run cannot repeat a message even if the first
    run died halfway.

And `2027_02_08_100000_create_abandoned_cart_reminders_table`, the migration that finally created that table, says why
the key and not the read is the half that matters:

    the guard in `AbandonedCartService::findAbandoned()` is a READ, and two workers of one schedule both pass a read
    before either writes. The unique key is what makes the second insert fail instead of sending a second reminder

Nothing proved either sentence. `AbandonedCartReminderLedgerTest` proves the ledger in ONE process, with `Mail::fake()`,
so no message was ever built; and the nearest thing to a crash anywhere in this repository is
`OneBusinessEventSendsOneMessageTest`, which writes the other process's claim row BY HAND and then runs the code. A
claim written by hand is a claim the code agreed to; a transaction a test rolls back is not a death. The only state the
promise is about -- committed rows, a half-finished job, nothing unwound -- needs a process that is really killed.

**`tests/Feature/Concurrency/AReminderIsNotRepeatedAfterARunThatDiedTest`** (3 tests, 21 assertions). A worker runs
`cart:remind-abandoned` for real and SIGKILLs itself at a point the test names:

  - `claim` -- inside `AbandonedCartReminder::created`, so the row is committed and the mail was never handed over;
  - `first_send` -- inside `MessageSent`, after the first message has really been built and sent, with the rest of the
    selection unreached.

SIGKILL and not an exception or `exit()`: the signal a supervisor sends and a container stop delivers, which runs no
destructor, flushes no buffer and finishes no transaction. The worker's own report line is printed by the harness after
the operation RETURNS, and this one never returns, so `AbandonedCartOperations` prints the report itself and then
signals; `reportsOf()` reads the last JSON line of the output, which is that line. What was delivered has to outlive the
process too, so a `MessageSent` listener appends each recipient to a file the parent reads.

The three cases: the cart a killed run CLAIMED is never written to by the next run (ledger one row, nothing delivered by
either run, the command answering "No abandoned carts match"); the same cart IS reminded once that claim is removed
(`Sent 1 reminder(s).`, delivered to the claimed address), so the first case is the claim doing the work and not an
empty selection; and the cart a killed run NEVER REACHED is delivered by the next run -- two carts, idle 8 and 10 hours,
`findAbandoned` sorting by last activity descending so the eight-hour cart is the one the worker reaches, the dead run
delivering exactly that one and claiming exactly that one, and the next run delivering the other and leaving the dead
run's row untouched.

**Two things measured on the way.** First, this is the only test of this command in which the mailable is actually
rendered -- every other one fakes the mail -- and the render reads the product's name through the translation relation,
so without a `translations` table the send merely "fails" and the ledger row stays. Measured directly: with the table,
`to=shopper@example.test subject="You left something in your cart" bodyBytes=2896`; without it, `no such table:
translations` and `Sent 0 reminder(s). 1 failed.` The test builds the table.

Second, `ConcurrentRunner::reportsOf()` could not read a report from a worker that was signalled at all: Symfony raises
`ProcessSignaledException` from both `wait()` and `getExitCode()`, so the first run of these three cases gave three
errors of `The process has been signaled with signal "9"` from the harness, not from the test. `waitFor()` now says how
a worker ended in words that fit a signal as well as an exit code, and that string is what the missing-report exception
carries. A worker killed by anything else printed no report line, so it still fails loudly, naming the signal.

**And the censuses caught the fixture this test builds.** The `translations` table it needs was first declared the way
the other nine fixtures that build one declare it -- `id()`, everything nullable -- and three cases went red:
`FixturesKeepProductionsNullabilityTest` on 4 columns and `InlineTablesDoNotDivergeFurtherFromProductionTest` on 1,
each with the rule those guards exist to state, "give the column production's own nullability; the census is a ceiling,
never a target". So the declaration is now production's own, read from both migrations that shape it:
`2021_05_27_103505_create_product_translations_table` gives `bigInteger('id')` with no autoincrement, a NOT NULL
`translationable_type`, `translationable_id` and `locale`, and `2025_07_20_162748_modify_value_column_in_translations_table`
makes `value` a NOT NULL `longText`. Nothing here writes a translation -- the command reads one through the product's
relation -- so copying production costs nothing and the test keeps passing on MariaDB with it. The last divergence was
named by running the guards' own helper (`ColumnTypeFidelity::divergencesIn` / `::nullabilityDivergencesIn`) rather than
by guessing from the counts, which is how the `value` column's SECOND migration was found at all.

**TEETH, both halves, measured separately.** Mutating the READ (`findAbandoned()`'s `$alreadySent->has($groupId)` to
`false && ...`) turns the first case red on its own message -- "the claim of a run that died is still a claim: this cart
is not offered again" -- and leaves the third GREEN, because the unique key then refuses the duplicate insert and the
command skips that cart. Mutating the KEY as well (the migration's `unique(...)` to `index(...)`) turns the third red
too: with neither guard the second run reports `Sent 2 reminder(s).`, which is one reminder for the cart the dead run
had never reached and a SECOND reminder to the customer the dead run had already written to -- the repeat this whole
family exists to prevent. So the two halves are independently effective, which is what the migration's docblock asserts and
what nothing had shown. Both files restored and `git diff` clean before the commit.

Checks: the three cases 3 / 21 green on MariaDB 10.11.14 and 3 skipped on SQLite (the harness refuses to start workers
without a server engine); the local net for the changed files on SQLite, 9,559 tests / 125,786 assertions / 348 skipped
green in 39m 12s; `tests/Unit/SalesChannels/ConcurrentOperationsAreRegisteredTest` and
`tests/Unit/Ci/ConcurrentRunnerEngineGuardTest` 9 / 52 green, which is what checks that the new operation name is
registered where a worker will find it; and the whole of `tests/Feature/Concurrency` on MariaDB, 160 tests / 2,012
assertions green in 19m 23s, because `waitFor()` is a change to the harness all 42 of those files run through.

## Round 19, hundred and twenty-fifth pass -- a correction: the star facet is handed rows, counts them, and costs nothing

Pass 121's own record of the rating facet, written beside the filter it fixed and repeated in this file, says three
things about `ProductListController::getProductsRatingOneToFiveAsArray()`:

  - that the flash-deals screen hands it the query BUILDER rather than its rows;
  - that a `foreach` over a builder iterates its public properties, "of which there are none";
  - and that therefore all five counts "are always 0 on every catalogue, however many reviews it holds".

All three are wrong, and the way they were wrong is worth more than the facts themselves: the ASSERTION that stood
beside them was true, because it handed the facet a `Product::query()` of its own making, and the PROSE generalised that
to the screen. A green test described a system it had not asked about. I arrived at the same place from the other side,
reading `getProductListData()` for a per-product lazy load and writing a task card about an N+1, which is the same
mistake with the opposite sign.

**Measured, three readings at the call site.** (1) `getProductListData()` ends its if/elseif chain in
`$productListData->get()`, and `data_from` is empty on a flash-deals URL, so what comes back is an
`Illuminate\Database\Eloquent\Collection`: `get_debug_type` says so, and it holds the list's rows. (2) `ProductManager`
eager-loads `rating` explicitly (`->with(['category', 'reviews' => ..., 'rating', 'seller.shop', 'clearanceSale' => ...])`
at `app/Utils/ProductManager.php:2151-2155`), so `relationLoaded('rating')` is true on every row and the facet's
`$product->rating[0]['average']` is already in memory -- `DB::getQueryLog()` around the whole facet is EMPTY. There is no
N+1 to fix. (3) With one five-star and one one-star review over the two visible products the facet answers
`rating_1 => 1, rating_5 => 1`. It counts the bands correctly, and they are the filter's own bands.

**What is actually dead is the DISPLAY, and that part of the old record was right.** Nothing reads `$ratings` or
`$selectedRatings` -- not the flash-deals template, not any of the thirteen partials under
`resources/themes/default/web-views/products/partials/`, not any blade in the repository -- so five correct counts are
computed on every render of that screen and thrown away, beside a star filter that is live and reachable from a URL.
Deleting them was the obvious move and is not the one taken: the computation is free, the figures are right, and they
are exactly the data the missing filter UI would need. Nothing in production changed in this pass.

**The record now says which of the two it is, in two cases rather than one.**
`test_the_star_facet_beside_the_filter_counts_the_bands_of_the_rows_it_is_given_and_nothing_shows_them` drives the facet
with what the screen hands it and asserts the collection, the loaded relation, the empty query log, the two counts and
the template that reads none of it. `test_handed_a_builder_instead_of_rows_the_facet_answers_five_zeros` keeps the old
reading as a measurement of its own, because it is what a future change would do by making the list lazy again -- and
that case now asserts the mechanism instead of asserting it in prose: a builder is not `Traversable`, and its public
properties are exactly `['pendingAttributes']`, an array, so the loop body runs ONCE rather than not at all.

TEETH, both run by editing the real files and putting them back: changing the five-star band's `== 5` to `> 5` reddens
the first case on "the facet does not count the bands of the rows it is given"; dropping `'rating'` from
`ProductManager`'s eager loads reddens it on "the rating relation is not loaded, so reading it in the facet would be one
query per product", which is the sentinel for the N+1 I wrongly thought was already there.

Checks: the class 38 tests / 55 assertions green on SQLite (37 / 49 before; one case became two).

## Round 19, hundred and twenty-sixth pass -- one transaction report, three owners of its money

The duplicate net's own fifth row -- `docs/gcc/tools/which_figures_are_worked_out_twice.php`, 740 shared runs of 25
normalised tokens between `Vendor/TransactionReportController::getOrderTransactionListData()` and the same class's
`order_transaction_summary_pdf()` -- read as its instructions say to read it: "a pair that both delegate to one writer is
clean; a pair that each work the figure out is the finding". Reading it found THREE owners of one set of labelled
figures, not two:

  1. the SCREEN of both panels -- `TransactionReportService::getOrderTransactionListFormatedData()`, called from
     `Admin/TransactionReportController` twice and `Vendor/TransactionReportController` once;
  2. the ADMIN document -- `TransectionReportPdfService::calculateTotals()`;
  3. the VENDOR document -- ~120 inline lines of its own.

And the left-hand side of the net's pair was DEAD: `getOrderTransactionListData()`, 126 lines, private, zero callers,
left behind when the screen moved to the service.

**The four divergences, measured over the same transactions before anything was collapsed.** Each is a figure a reader
can put beside the screen's own column and find different.

  - `total_discounted_amount`: both documents were `price - discount - coupon`; the column is
    `price - discount - coupon - referral`. With a 1,000 line, 100 of line discount, a 50 coupon and a 25 referral the
    column says 825 and both documents said 850. The documents print the referral discount as a line of their own, so the
    referral is a discount this report already accounts for.
  - `total_deliveryman_incentive`: `TransectionReportPdfService::calculateDeliverymanIncentive()` added
    `deliveryman_charge` for EVERY transaction with no condition at all -- a parcel no deliveryman carried included -- the
    vendor document wanted four conditions, and the column wants two (`self_delivery` and a deliveryman). Two orders, one
    third-party with a 40 charge and one self-delivery with 15: the column shows 0 and 15, the document said 55.
  - `total_referral_discount` in the ADMIN document: initialised to 0 by `initializeTotals()` and then never added to by
    any `calculate*` method. The row printed 0.00 whatever the orders held, while the same document's admin-discount row
    included the referral -- two rows of one page disagreeing with each other.
  - the vendor's own net income: `TransactionReportService::getVendorNetIncome()` has two terms commented OUT -- the
    in-house coupon bearer's discount added back, and the seller-borne free delivery subtracted -- and BOTH documents
    still applied them. A vendor's sale of 400 at 40 commission with a 70 in-house-borne coupon and a 30 seller-borne
    free delivery: 360 on their screen, 400 in their document.

Plus the coupon predicates: the service asks `seller_is == 'admin' ||` on the admin side and `seller_is == 'seller' &&`
on the seller side, and neither document did. The first bites an in-house sale whose coupon the seller bears -- 60 in the
screen's admin-discount column, 0 in the document.

**THE RULE LANDED IS THE ONE THE LABELS ALREADY STATE:** a summary row named after a column IS that column's total. So
`TransectionReportPdfService` now totals the rows the report service builds, and the vendor document uses that same
service. Where the three disagreed the screen won, because three screens already show it and the two documents did not
even agree with each other. 510 lines deleted for 93.

**ONE DELIBERATE EXCEPTION, pinned so nobody "fixes" it:** `total_order_amount` stays
`order_amount + edit_due_amount - edit_return_amount`. The screen shows those three as three columns and the document has
one row, so the row is their net rather than the raw column.

**NOT DECIDED HERE, and not a session's to decide.** Whether a vendor's incentive total SHOULD exclude inhouse-shipping
orders, and whether `getVendorNetIncome()`'s two commented-out terms should come back, are owner questions about money.
What was never a question is that the screen and the document answered them differently. If the owner wants either rule,
it belongs in the SERVICE, where screen and document move together.

**Dead weight deleted in the same read, each verified dead first:** the 126-line private row builder; the vendor
document's `$total_admin_net_income`, ~50 lines never put in `$data`; `total_admin_shipping_discount` and
`total_seller_shipping_discount`, written by the admin service and printed by neither view; and the vendor's
`$in_house_orders` query, which handed `seller_is = 'admin'` to `order_transaction_count_query()`, which then adds
`seller_is = 'seller'` and the vendor's own id -- a contradiction that counted 0 every time, so `total_orders` was
already this vendor's own count and is unchanged. Its two sibling keys and `total_order` were read by no view.

One view line changed with it: the vendor document printed `total_admin_discount + total_referral_discount`, because its
own total left the referral out. The service's total carries it, so the view adds it no longer -- which the admin view
has never done.

GUARDED by `tests/Feature/Reports/ASummaryOfTheTransactionReportTotalsItsOwnColumnsTest` (9 tests, 28 assertions): one
case per divergence, one that walks all thirteen money rows against their columns over a set holding a seller sale, an
in-house sale and a free-delivery coupon, one that pins the order-amount exception, one that refuses a money total
accumulated in either controller -- named row by row, because the EXPENSE report of both panels still accumulates
`$total_expense` in the controller and in its own document and is a task of its own -- one that keeps the row builder in
a single file, and one that checks every `$data['...']` each view reads is a key something hands it, which is what the
deleted keys were measured against. The transactions are built in memory with every relation the services read set by
hand: what is under test is arithmetic over rows already loaded, and a schema would only add a way for it to be wrong.

TEETH: 7 of the 9 were RED on the tree before the fix, with the figures quoted above. For the two that were not --
the order-amount exception and the single-builder guard -- the teeth were run by breaking the new code: netting
`edit_due_amount` the wrong way reddens the exception on "the document stopped netting the two edit columns", and
pointing `total_referral_discount` at the coupon column reddens the thirteen-row walk on
"the document's total_referral_discount is not the total of the screen's referral_discount column".

Checks: the class 9 / 28 green on SQLite; the local net for the three changed files
(`tests/Feature/Queue Reports StaffScope Storefront tests/Unit/Architecture Unit/Ci`) 7,903 tests / 133,540 assertions /
179 skipped in 27m 42s, whose one failure was `MigrationRegisterIsCompleteTest` -- the new test file moves a migration's
test-file count, 650 to 651 -- regenerated with `build_migration_register.php` and 20 / 889 green with the class
afterwards.

## Round 19, hundred and twenty-seventh pass -- one owner for the expense report, and the fifth copy nobody could reach

The transaction report's own next card: the EXPENSE report, named by the previous pass's guard as the reason that guard
had to list its rows one by one instead of refusing every `$total_... +=` in a report controller. Reading it found FIVE
implementations of one report, not the two the card expected.

  1. the operator's expense SCREEN and its summary DOCUMENT, which already share
     `Admin/ExpenseTransactionReportController::getExpenseTransactionSummary()`;
  2. the vendor's expense SCREEN -- `Vendor/TransactionReportController::getExpenseTransactionList()`, ~17 inline lines;
  3. the vendor's summary DOCUMENT -- `expense_transaction_summary_pdf()`, ~15 inline lines of its own;
  4. and a whole fifth copy of the operator's report -- the expense screen, its order-wise PDF, its summary PDF, its
     Excel export and six chart helpers, 471 lines in `Admin/TransactionReportController` -- that NO route reaches.

**The fifth copy is unreachable, proved twice.** `routes/admin/routes.php` puts all four expense routes
(`expense-transaction-list`, `pdf-order-wise-expense-transaction`, `expense-transaction-export-excel`,
`expense-transaction-summary-pdf`) inside `Route::controller(ExpenseTransactionReportController::class)`; the
`TransactionReportController` group beside it lists five methods and not one of them is an expense method. And
`App\Services\Staff\StaffOrderRoutes` says the same independently: its `TransactionReportController::class` entry holds
`order_transaction_list`, `pdf_order_wise_transaction`, `orderTransactionExportExcel`, `order_transaction_summary_pdf`
and `wallet_bonus`, while the four expense methods are listed under `ExpenseTransactionReportController::class`. The six
chart helpers are called only from the dead screen and from each other. Deleted, with the two imports that orphaned.

**The defect the platform's OWN report publishes today.** The routed operator summary makes its total by adding four
parts -- `free_delivery + coupon_discount + referral + free_over_amount` -- but counts a free-delivery coupon in two of
them: once as the free delivery it paid for, and again in the coupon discount, which asks only who bore the coupon and
never which kind it was. A 60 free-delivery coupon the platform bore is published as 120 of expense, and the screen's own
cards do not add up to the total printed beside them. The unreachable fifth copy counted it once, with an `else`.

**Three divergences between the vendor's screen and the vendor's document, of which one is reachable.**

  - REACHABLE: the document asked `isset($transaction->coupon->coupon_type) && ... == 'free_delivery'` without asking who
    bore it, where its screen asks `coupon_discount_bearer == 'seller'` as well. An in-house-borne free-delivery coupon of
    80 on an order whose free delivery is the seller's -- which the vendor's own expense query admits, because that query
    also looks for the vendor's free shipping -- was published to the vendor as 80 of free delivery they had paid for,
    while their screen showed 0. The operator's report charges the same 80 to the platform, so one coupon was charged to
    two parties.
  - the document counted the free shipping over an order amount with no `is_shipping_free` test, where the screen asks;
  - and it put that free shipping in a row of its own only, where the screen counts it as free delivery.

The last two cannot differ on orders this code writes, and the entry says so rather than claiming three live defects:
`OrderManager::getVendorWiseCartList()` sets `is_shipping_free = 1` in the same block as the `extra_discount` and the
`free_delivery_bearer` a report matches on (`app/Utils/OrderManager.php:1004-1013`), `OrderEditManager` writes the
discount only when the shipping was free, and the two till writers of `extra_discount` set no bearer and no
`default_type`, so no expense report reads them. They are a divergence in the code, reachable from a row another writer
could leave behind, and they are closed by asking the question in one place.

**THE SHAPE LANDED.** `App\Services\Admin\Reports\ExpenseReportService::expenseBorneBy($orders, $couponBearer)` answers
four disjoint figures that sum to `total_expense` -- `coupon_discount`, `free_delivery_coupon`,
`free_over_amount_discount`, `referral_discount` -- and the `free_delivery` both screens show, which is the two free
delivery figures added. Every surface keeps printing exactly the rows it printed: the screens their one free-delivery
card, the documents its two halves. The bearer is the role and is not normalised: `coupon_discount_bearer` says `inhouse`
where `free_delivery_bearer` says `admin` for the same party, which is the platform's own naming in every order since the
columns were added. The in-house shop's own seller-borne coupon is the platform's expense, which is the question
`TransactionReportService::getAdminCouponDiscount()` asks of the same column; a referral discount is the platform's
marketing expense and is never a vendor's, so it is counted for the `inhouse` bearer alone.

**NOT COLLAPSED, deliberately, and each a task of its own.** The QUERY each surface totals over still differs: the
operator's table query has `'coupon_discount_bearer' => 'inhouse'` commented out while its totals query keeps it; the
routed operator query asks for no disbursed transaction where the vendor's and the deleted copy's both do; its referral
is summed per order over a query that requires an in-house coupon or admin free delivery, so a pure referral order's
discount is not counted, where the deleted copy summed a separate unrestricted query; and the vendor's document query
lacks its screen's `orWhere('coupon_discount_bearer', 'seller')`. The CHART line is a sixth place that totals the same
money, in SQL (`selectRaw` per day), and collapsing it into PHP would mean loading every order -- a different question
from a summary figure. The Excel exports total nothing: they hand the rows to a view, and the only thing wrong with them
is a `$referral_Discount` the operator's export computes and never uses.

GUARDED by `tests/Feature/Reports/OneExpenseFigureForTheScreenAndItsDocumentTest` (11 tests, 48 assertions): one case
per defect and one per figure -- the free-delivery coupon counted once, the screen's card being the document's two rows,
the four rows adding up to the total printed beside them, the platform's coupon not being the vendor's free delivery
(and the same 80 charged once to the platform in the same case), the in-house shop's own seller-borne coupon being the
platform's expense, the free shipping counted only where the order says the shipping was free, a referral never being a
vendor's, and a bearer the report does not know being refused -- plus three source guards: that no surface of the report
accumulates an expense figure of its own, that the deleted fifth copy stays deleted and the routed one keeps its staff
entries, and that every `$data['...']` each document's view reads is a key its own controller hands it. The orders are
built in memory with the `coupon` relation set by hand, because `isset($order->coupon)` LOADS an unset relation.

TEETH, each measured by reinstating one of the five old shapes in the new service and each reddening only its own cases:
the routed operator's own branch (every borne coupon is a coupon discount too) reddens the two double-count cases;
the free-delivery branch stopping asking who bore the coupon reddens the vendor case; the free shipping stopping asking
`is_shipping_free` reddens that case; a referral accumulated for every bearer reddens that case; a `$total_expense +=`
put back into the vendor controller reddens the accumulation census, naming its line; and one commented-out expense
method appended to `Admin/TransactionReportController` reddens the deleted-copy guard.

Checks: the new class alone 11 tests / 48 assertions green; `tests/Feature/StaffScope` with `tests/Unit/Architecture`
1,337 / 23,371 and 162 skipped, so the 473-line deletion broke no route and no controller guard; `tests/Feature/Reports`
with `tests/Feature/Queue` 161 / 832 and 13 skipped; the three tracker guards 19 / 414 after the document edits. The
local net for the changed files (`tests/Feature/Queue Reports StaffScope Storefront tests/Unit/Architecture Unit/Ci`)
7,915 tests / 133,626 assertions / 179 skipped in 27m 11s, with ONE failure: the pagination census asserting 11 against
12, which is the copy PHPUnit loaded at start, before that file was corrected during the run -- the two files alone
afterwards are 15 / 61 green. The `tests/Unit/Ci` language-files census failed once in an earlier run that overlapped
this one and is green both inside the net's single process and alone, so that red was two PHPUnit processes each
restoring `resources/lang`, not a defect: do not run two. All four gates exit 0 on `e92ca198` -- leak-guard,
arabic-review-guard, language-files-unchanged, and documentation-only-change printing `false`.

## Round 19, the two documentation commits of this stretch

`721cdd4d` corrected the handoff, whose §1 named a tip eight commits old, and gave MERGE-VERSUS-DEPLOY's §8 the
measured numbers for three heads: `5917fe94` 322/9/14, `e08a36c3` 324/9/14, `f9ac9294` 322/9/16. The two extra
deletions are `app/Http/Requests/API/v3/Product{Add,Update}Request.php`, removed by `c51768d3` because nothing
resolves them. It also recorded the CI habit this branch runs on: `.github/workflows/ci.yml:23-27` cancels an
in-progress run for the same ref on a `pull_request` event, so every PR run here is cancelled by the next push,
while a `workflow_dispatch` run sits in group `ci-refs/heads/<branch>` with cancel-in-progress false and survives
pushes. Run 48977478779 proved it: `success: 14, in_progress: 17, queued: 29, skipped: 5`, zero failures, through
two pushes.

The owed comment on pull request 228 was posted at
https://github.com/fullstackfull/lavkoo/pull/228#issuecomment-7652243105: both deployment jobs, the 322/9/16
numbers, the `BASELINE: 698aa1e` distinction between "what this change asks of a deployment" (`--base=origin/main`)
and the overlay job (the pilot's own tree, 395 commits behind main), and why nothing in it is actionable inside
this pull request.
