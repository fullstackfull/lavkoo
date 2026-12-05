# Round 13 → the next account

**Written 2026-12-03.** Read this file, then [`../EXECUTION_STATE.md`](../EXECUTION_STATE.md) round-13 section. Everything below
is checkable: every SHA, run id and figure in it was read from GitHub or printed by a tool in this repository, not remembered.

---

## 1. Where the work is

| repository | branch | head | state |
|---|---|---|---|
| `fullstackfull/lavkoo` | `gcc/r13-integration` | see §2 | round-13 work; draft PR [lavkoo#171](https://github.com/fullstackfull/lavkoo/pull/171) |
| `fullstackfull/lavkoo` | `gcc/r13-tracker` | same tip | **safety ref.** Every commit is pushed here first; see §6 for why |
| `fullstackfull/lavkooapp` | `gcc/r12-customer-app` | `a76131e3` | unchanged this round. Read, not written |
| `fullstackfull/lavkooappseller` | `gcc/r12-seller-app` | `637caf13` | unchanged this round. Read, not written |

`gcc/r13-integration` was cut from `gcc/r12-integration` @ `3f2c1e33`, which is the head the previous account handed over.
Both Flutter heads are exactly the ones the round-12 handoff named: verified against GitHub today, not assumed.

## 2. Figures and commits

**1,510 MET / 154 CODED / 95 MISSING** of 1,759, in code 1,664 (95%), proven 86%. Printed by
`php docs/gcc/audits/2026-11-24-post-merge-assessment/count.php` — note the path, it is *not* `docs/gcc/tools/count.php`.
`php docs/gcc/tools/check_citations.php` → `unresolved: 0`.

| commit | what |
|---|---|
| `cd10fb6d` | `abandoned_cart_reminders` classified `derived` in the table-ownership register (CI 717 failure A) |
| `6174d357` | the lifecycle screen test's clock ordering, with an assertion added (CI 717 failure B) |
| `d465b083` | A2-10 and the seller analyzer baseline raised CODED → MET |
| `56b67a8c` | round-13 state, refreshed assessment, the console identity examination |
| `f168e66b` | this handoff, and `MISSING_CLASSIFICATION` following the A2-10 flip |
| `71885a1b` | I2-16 lists one undriven flow fewer, because it was already driven |
| `3e8009d7` | the wallet race's loser now gets option B's refusal, so the list says so (CI 718) |
| `3641106b` | M1-14's CI clause closed, read off the job log; the row stays CODED |
| `722a6599` | **new test**: a refund of a stopped market's order is still decided and paid |
| `cbde0861` | **new test**: a settlement still runs while a market is stopped |
| `da52ad55` | round-13 state covers the I2-16 closure, the concurrency finding and M1-14 |
| `5d5cc6ae` | **production fix**: the branding reads on the wallet top-up and the due-payment start (item 17) |
| `b495f06d` | the branding defect written up in the owner register and the round-13 state |
| `e3bcc961` | **new tests**: C-04 driven through a real checkout, with both mutations |
| `6f8a4d68` | **new test**: the push payload pinned per key and user type; two keys resolve to nothing (item 18) |
| `ca06533a` | the schedule's pause census was green on a FALSE claim; measured and corrected |
| `d3ceeb08` | **new tests**: three of the four `no market of its own` declarations proved |
| `74f03bba` | **new test**: the fourth proved, and one inert mutation sharpened — M-504's last clause closed |

## 3. CI, read to the end

**Run 717** (`47105308350`, head `e2ab6099`) — the run the brief pointed at. Final: **46 success / 10 failure / 2 skipped**
jobs. The brief said "at least four failing jobs"; it was ten. But ten failing *jobs* is not ten failures: the job that runs
the whole suite, `Tests, SQLite (PHP 8.3)`, reported

```
Tests: 24404, Assertions: 915577, Failures: 2, PHPUnit Deprecations: 9, Skipped: 432.
```

so the run held **exactly two distinct failures**, and the other nine failing jobs are those same two tests reached through
narrower engine groups. Reading that one job is what settles the count — and it is the method to repeat, because a count of
red jobs over-reports by a factor of five here. (When you grep such a log for `N)` lines, note that PHPUnit lists skipped
tests in the same shape: 432 of them, nine being `MigrationsRunTwiceTest` data sets skipped with "it changed nothing on a
database built from the migrations alone". Those are not failures.)

**The round-12 handoff was wrong about the second failure** and this is the correction that matters: it said the failure was
specific to MariaDB in strict mode. The whole-suite SQLite job failed on it too. It was never an engine-specific problem.

**Run 718** (`47118536583`, head `6174d357`) finished **cancelled**: 43 success, 2 failure, **13 cancelled**. It was superseded on
purpose. Its concurrency job found a real failure (see below), which was fixed, and then the branch moved on twelve commits; pushing the
final tree started run **719** and GitHub's `cancel-in-progress` cut 718's remaining jobs. The thirteen cancelled ones include every job
that would have confirmed the two 717 fixes on a real engine — `Storefront tests` on both engines, `Strict-mode storefront tests`, and
both whole-suite SQLite jobs — so **718 never confirmed them, and nothing in this round should be read as saying it did.** Run **719**
(`47125944445`, head `908e3021`) is the comprehensive run on the final tree, and it is the one to read.

When you read either, **one job is red by design**: `Deployment overlay (artifact, deploys nothing)`. `scripts/deploy/build-overlay.php` exits 1 because the diff against
`PILOT_BASELINE=698aa1e` touches `Modules/`, `public/`, `robots.txt` and `.htaccess` and deletes two files, on the stated rule
that "a release that silently starts writing to Modules must not install itself because nobody looked". It deploys nothing and
runs only on pull requests. **Do not "fix" it into green** and do not report the backend as green without saying it is red.

## 4. The two CI 717 failures, and why neither fix weakened a test

**`TableOwnershipTest` — `abandoned_cart_reminders` classified nowhere.** The round-12 ledger migration landed without its
register entry. Classified **`derived`**: the table has no country column, and its market is read through
`cart_group_id -> carts.product_id -> products.storefront_country`, which is what `StorefrontCatalog::countryOfCartGroup()`
already does and the only place that answer lives. The entry records the derivation's known end — the `carts` rows are deleted
when the order is placed, so a row that had to answer for its market *after* that moment would need a column of its own.
All five of the guard's assertions were re-derived independently in Python before PHPUnit was run, because the guard is the
thing being satisfied and a test that passes is not evidence that the answer is right.

**`AdminStorefrontLifecycleScreenTest` — the readiness timestamp read `null`.** Not a defect in the code under test: a
**clock-ordering bug in the test**. `travelTo('2026-12-02 09:41:00')` ran *after* `meetThePrerequisitesOf()`, whose legal
texts `BuildsStorefrontLegalDocuments` dates `now()->subDay()`. Under the frozen clock no text was yet effective,
`StorefrontLegalReadiness` (line 137, `effective_from <= now()`) refused the market, `markReady` never ran, and the test then
read the `changed_at` of a change that was never made. `travelTo` moved before the prerequisites — the convention
`Tests\Support\SeedsPlatformMarketData` already follows — **and an assertion added that the ready step was actually taken**, so
the next time the step is refused the test says which prerequisite failed instead of reporting a null timestamp. The fix makes
the test stricter by one assertion; no time was stubbed.

**Teeth, both proved locally on SQLite.** Reverting the register entry turns `TableOwnershipTest` red on the unclassified
table. Reverting the clock order turns the lifecycle test red **at the new assertion**, with
`KW does not meet what it needs to sell: legal_texts` and `-'ready' +'draft'` — the failure the old test could not report.

**The lesson worth carrying:** a test that freezes the clock to an absolute moment must do it *before* building any fixture
dated relative to `now()`. Nothing in the suite enforces this, and the same mistake will land again.

## 5. The CODED pool: what is actually available, honestly

Two rows were raised this round, both by reading evidence that already existed rather than building anything:

- **A2-10** (order history filtered by market) — its card stated the condition in as many words: "BOTH halves are built and
  each has a named passing test on a named head". lavkoo run `46793670365` @ `bb70372d` (54 success / 2 skipped / 0 failures)
  and lavkooapp run `46786801534` @ `127aff96` (all six jobs) are that. The two caveats stay on the card: the feature ships
  dark, and what to show when no market is picked is the owner's.
- **the seller app's analyzer baseline** — the card said "STILL CODED and not MET for one reason only: the CI read on that
  head". lavkooappseller run `46935284108` (run 99) @ `637caf13`: `success`, four jobs success, the guard printing
  `39 issues found.` and `The analyzer found 39 findings (0 errors); the recorded state is 39.`, 39 `info` lines and zero
  `warning` lines, `tool/analyze_baseline.txt` = `39`.

**Then I surveyed all of the remaining pool, and this is the finding the next account should start from rather than repeat:**
the available set is small and the reason is structural, not lack of effort. The remaining CODED rows are held, in order of
frequency, by (a) an owner decision, (b) a staging host, a physical device or an external provider, (c) a pull request in
another repository that has not merged, (d) a clause that genuinely needs a test written. Only (d) is ours, and it is the
minority. **Several notes are stale and re-reading primary evidence is the cheapest honest progress available** — four were
found stale this round (`M2-13`'s "no checkout code calls it" is false: `OrderManager.php:2305` calls
`CheckoutLegalAcceptance`; `M2-08`'s fifth-writer note is false: `OrderEditManager::unitsThisEditMayGiveBack()` already asks
both questions off the locked row; and the two rows above). Re-reading a card against the code costs minutes and sometimes
closes it outright.

**`M1-14`, the staging seeder, is the shape to recognise.** Its note names two holds. One is now closable —
`tests/Feature/Seeders` *is* in a real-engine CI group since `25621bd0`, so "no CI job has ever run the directory" is no longer
true. The other is not: "the seeder has never run on a staging server or against the proprietary dump's schema" needs a host
nobody has given us. **The row stays CODED**, because a criterion is not raised while one of its clauses is unproven. Expect
this shape repeatedly; do not be tempted by the closable half.

## 6. Two mechanical things that will cost you time if you do not know them

**Pushing cancels CI.** `.github/workflows/ci.yml` sets `concurrency: group: ci-${{ github.ref }}` with
`cancel-in-progress: ${{ github.event_name == 'pull_request' }}`. So any push to a branch with an open PR **kills the run in
flight on it**. That collides with the owner's instruction to leave no local commit unpushed. The resolution used this round:
commit on `gcc/r13-integration`, and push the same tip to `gcc/r13-tracker` with
`git push origin gcc/r13-integration:gcc/r13-tracker`. Pushing a non-`main` branch with no PR triggers no run, so the work is
safe on the remote and the comprehensive run survives. Push to the PR branch when no run is in flight.

**This container has no bcmath, and that is how a real defect was found.** A local run of
`tests/Feature/{Refund,Marketplace,Fulfillment}` gave 7 errors — `Call to undefined function App\Services\Shipping\bccomp()` — and the
cause was not the container: `composer.json` never declared `ext-bcmath` and **no locked package requires it either**, while the shipping
money code uses bcmath for every amount. CI installs it through `PHP_EXTENSIONS`, so every job was green and the gap was invisible. It is
declared now, with a guard (`tests/Unit/Architecture/EveryExtensionTheCodeNeedsIsDeclaredTest`) that asks the real question — *would
composer refuse this install* — by reading the root `require` and every locked package together. **Lesson: run the suite locally even
though the container is incomplete. Its very incompleteness is a test of what the code assumes about its host.**

**bcmath CAN BE INSTALLED HERE, in one line, and it is worth the minute — round 13, later in the round.** The paragraph above says
this container has no bcmath, which is true of a fresh one and is how the missing `ext-bcmath` declaration was found. What it does not
say is that the package is in the distribution's own archive:

```
apt-get update -qq && apt-get install -y --no-install-recommends php8.3-bcmath
```

That took under a minute and no proxy allowance. It matters because without it a local run of the money classes does not merely skip:
it ERRORS, with twenty lines that name a property rather than the extension. `CrossBorderRouteRateScreenTest` alone gives 13 errors
and 7 failures, the first of them `Attempt to read property "id" on null`, and the actual cause is a 500 from
`Call to undefined function App\Services\Shipping\bcadd()` at `CrossBorderRouteRateBook.php:316`. Half an hour was spent in this
round reading that as an order dependence between test classes, because both MariaDB storefront jobs of run 722 are green on the same
tree. With the package installed the class is **32 tests / 84 assertions green standalone, nothing skipped**. Install it before
concluding anything about a money class that fails only here.

**And one weakness it exposed, not yet fixed:** that class writes through the real route and then asserts `assertSessionHasNoErrors()`,
which **passes on a 500** — a thrown request writes no session errors. So the first thing a reader is told is a null property twenty
lines later. A route-driving case wants `assertStatus` or `assertRedirect` beside it, and the same shape is worth looking for in the
other screen classes.

**`composer install` takes about 45 minutes in this container and `vendor/` is 4.6 GB.** `api.github.com` and
`codeload.github.com` both answer **403** through the egress proxy, so Composer falls back to `git clone --mirror` for every
package. `get_environment` reports the environment's network as already `"unrestricted"`, so this is session egress policy and
no allowlist change fixes it. **I deliberately did not propose a setup script**: the same 45 minutes would be paid on every
container build, which is worse than paying it once per session. If a future session has working `codeload` the dist path
returns and the install is minutes; check before assuming. **There is no MySQL, no MariaDB and no working Docker here**
(`sudo service docker start` fails with `ulimit: error setting limit (Operation not permitted)`), so **real-engine coverage
only exists in CI.** Run SQLite locally, then read CI.

## 7. I2-16 is finished except for a CI read — pick it up there

When this file was first written, section 7 listed the entry points for the three flows `I2-16` still had undriven, so the next account
would not repeat the survey. **They were then driven in the same round**, so this section now says where that leaves it instead.

The criterion — *for each stop mode, refunds, webhooks, settlements, shipments and support for earlier orders keep working* — had one
stated hold, worded identically in its card and in its own test's docblock: *"Not driven: a refund decision, a refund payout, the
submission of a shipment to a courier and a settlement run while a storefront is stopped."* All four are driven now:

| flow | where | locally |
|---|---|---|
| the submission of a shipment to a courier | `tests/Feature/Fulfillment/ShipmentsLeaveWhileAMarketIsStoppedTest` — **already existed**, written in round 9 *because of this very note*, then cited under axis-K instead of here | 16/16, 104 assertions. Teeth re-measured: a gate in `ProviderOrderDispatcher::dispatch` turns 9 red; the 7 green are exactly the 4 selling-neighbour cases plus the 3 controls |
| a refund decision, and a refund payout | `tests/Feature/Refund/RefundsAreDecidedWhileAMarketIsStoppedTest` — **new**. Real controllers via `Tests\Support\Refund\RefundFlows` | 8/8, 50 assertions. A stop check in either controller turns 6 of 8 red, controls green |
| a settlement run | `tests/Feature/Marketplace/SettlementsRunWhileAMarketIsStoppedTest` — **new**. Real `SettlementEngine` via `WritesSellerLedger` | 8/8, 98 assertions. A check in `calculate()` turns 6 of 8 red, controls green |

**So the row is one CI read from MET, and that is the whole of what is left on it.** Both new files sit in directories already in the
real-engine path lists (`tests/Feature/Refund` and `tests/Feature/Marketplace` at `.github/workflows/ci.yml:611`). When a run on a head
that carries them comes back green, flip `axis-i`:788 to MET citing the jobs by id — the card already says that is the only thing
between it and MET, so the flip needs no fresh judgement, only the citation.

**The method that produced three of these four, and the one to carry forward:** the cheapest honest progress in this programme is not
writing tests, it is **re-reading a card against the code**. One of the four flows was already driven and the card could not see it.
Four cards were found stale this round. Before building anything for a CODED row, read its evidence again.

**A finding worth keeping:** `vendor_ledger_entries` carries **no market**. The settlement test's first draft stamped the earning with
the stopped market and failed on `no such column: country` (the `country` on that schema helper is the customer's, on `users`). So an
earning cannot be tied to a storefront today, and "settling one market's earnings" is not something the schema can express. Relevant to
any future criterion about per-market settlement or per-market seller payouts.

**Also found by CI this round, and not a defect:** `WalletBalanceCurrencyConcurrencyTest` went red on MariaDB because the loser of the
wallet race is now refused with round 12's option B message (`OrderRefused::CART_CHANGED`) rather than the `500` the list was measured
against on 2026-11-30. The invariant held in that run — one order placed, one refused, balance exactly `0.000000`, stock 9: **no overdraw
and no double-spend** — so the fourth refusal shape was added to the accepted list, with the measurement and the date in the docblock.
If you touch that file, do not narrow the `500` branch: the docblock says why, and it is still true.

## 8. What this round built after this file was first written

Five pieces, each pushed on its own commit to `gcc/r13-tracker` as soon as it was reviewed. Two are findings that are now the owner's,
two are tests that close a clause, and one is a correction to this programme's own records.

**(a) A production defect, found by asking what a shop whose website-setup screen nobody has opened can pay with.** Three payment
starts read the shop's name and logo. `getCustomerPaymentRequest()` reads them through `getWebConfig()`; the wallet top-up read the name
off `BusinessSetting::...->first()->value` and the logo out of `getWebConfig('company_web_logo')['path']`, and the order-edit due payment
indexed the same null. A shop with no `company_name` row and no `company_web_logo` row therefore answered **four distinct 500s at the
moment the customer pressed pay**. Both starts now read it the way the checkout does, `getStorageImages()` answers a placeholder for a
shop with no logo, and `tests/Feature/Payments/EveryPaymentStartSurvivesAMissingBrandingRowTest` (7 tests / 29 assertions) drives each
start with the rows deleted, with the checkout beside them as the control that already survived.
`tests/Unit/Architecture/EveryPaymentStartReadsItsBrandingThroughAHelperTest` keeps a fourth start from being written the old way, and
its docblock names the **eight** other reads of the same shape that were left alone. Why a fix and not a reproducer-and-stop, which was
round 12's item 15 precedent: the charter at the top of `CLAUDE.md` supersedes the narrower Phase 0-B clause for isolated-branch coding,
and the change stays on the branch behind a draft PR. **Whether it merges is item 17 of the owner register.**

**(b) C-04 driven through a real checkout.** The card's own pinned absence was that no test placed an order and read the ownership row
it wrote. Three cases appended to `PaymentReachesFulfilmentAndRefundTest`: a real checkout freezes an in-house line with its source
named, the same checkout writes no ownership row while the switch is off, and naming the in-house source does not send the line to a
courier.

**(c) The push payload pinned per key and user type** — I1-02's first clause. All 33 entries of `pushNotificationMessage`'s map, each
seeded with a text that names it so a mis-pointed entry returns the WRONG text rather than no text; the payload per recipient through
the real events, because it is not the same for the four; and `deviceData()`'s fixed 20-key list, which is why a key a sender adds never
leaves the server. 43 tests / 71 assertions. **It also found two keys production code passes that the map does not carry** —
`refund_request_message` and `order_edit_due_payment_message` — so the lookup raises, `catch (Exception)` swallows it and the seller is
sent nothing. Today's behaviour is pinned rather than changed, because adding the entries would START sending two messages to real
sellers: **item 18 of the owner register.**

**(d) The schedule's pause census was green on a FALSE claim.** `test_no_scheduled_command_asks_whether_its_market_is_paused` asserted
that none of the 38 does, and passed — because it read each command's **own file**, and a command class names no market service
(`SendAbandonedCartReminders` mentions none of the four names once). The consultation is one call further in. M2-V7 contradicted itself
eleven sentences earlier, recording that `cart:remind-abandoned` already skips a market that may not sell, with the suite that proves it.
Measured now over everything a command CALLS — imports **and** the bare names resolved against the file's own namespace, which is the
half that was missing, because `StorefrontMarketingStop` reaches the gate through `StorefrontSellingGate` and the two share a namespace —
**five of the thirty-eight consult the pause, through two gates**: `cart:remind-abandoned` via the marketing stop (I1-07.2), and
`channels:amazon-reports`, `channels:decisions`, `odoo:drain` and `odoo:reconcile` via `ChannelHttp` → `ChannelAccountMarketStop`
(H2-12/I2-09). `StorefrontQueues` is deliberately **not** counted: a market's queue name is how its queued work is held by `queue:pause`,
which is the framework's pause of a *queue*, not the lifecycle's pause of a *market*, and counting it would have answered that most of
the schedule consults the pause. The suite also states what it does **not** claim — that the other thirty-three *cannot* reach the pause
— because a connector is chosen per channel at runtime and no static closure can see it. Corrected in `axis-m` 513 and 902,
`EXECUTION_STATE.md` and `VERIFICATION_HANDOFF.md`.

**(e) All four classes declared `no market of its own` are now proved**, which was M-504's last clause and the one it has been held by
since round 9. The existing census proves the *wiring* — that such a class binds no market — and says nothing about whether it is right
not to. Each is now driven with ONE market in force (what `ServeInItsStorefront` does for the 22 classes that do carry one) and shown to
reach every market anyway, and each is paired with a **control** that the bound market really would have narrowed, because a market bound
in a world where nothing narrows looks identical from outside. `TheSearchIndexRebuildReachesEveryMarketTest`,
`TheTwoListenersThatDeclareNoMarketAreAskedToProveItTest`, `TheStockDrainWorksEveryMarketsRowsInOnePassTest` — 13 tests / 26 assertions;
`tests/Feature/Queue` 62 → 75 tests / 588 assertions. **One mutation came back inert and was sharpened rather than accepted:** stamping
the market in force on every pool key still answered `pools === 2`, because two products make two keys whichever market is written on
them. The markets the drain actually *hands over* are now read, through `Tests\Support\RecordsThePoolsItWasGiven` — the real
`DirtyPoolRun` with the keys written down on the way through, so the publisher's behaviour is unchanged.

## 9. The five cards that are one CI read from MET

> **Superseded by section 14.** Three of the four rows open here are MET and cite their jobs; two remain. Read section 14's last
> paragraph for which.

Each of these says, in its own text, that the only thing left is a job on the two real engines reading what is already written and green
locally. Nothing else is outstanding on any of them. Flip them as the runs report, and cite the job ids.

| card | criterion | the evidence | the run that reads it |
|---|---|---|---|
| ~~`axis-d`:785~~ | ~~D2-18 criterion 3~~ **MET `68fa1841`** | `ACrossBorderPaymentUsesItsSourcesAccountAndItsRoutesMethodsTest` | **done**: run 720's `Payment tests` green on both engines |
| `axis-i`:788 | I2-16 — every stop mode keeps refunds, settlements, shipments working | `722a6599`, `cbde0861` | run **721**, head `68fa1841` |
| `axis-c`:102 | C-04 — an in-house line records an explicit source | `e3bcc961` | run **721**, head `68fa1841` |
| `axis-i`:234 | I1-02 — the push payload per key and user type | `6f8a4d68` | run **721**, head `68fa1841` |
| `axis-m`:513 | M-504 — orders, wallets, loyalty, queued mail, push and console runs carry the market | `d3ceeb08`, `74f03bba` | run **721**, head `68fa1841` |

Four flips left takes MET from **1,511 to 1,515** with no further code. Do not raise any of them before reading the named job: the whole
point of the clause is that local green on SQLite is not the claim the card makes.

**Why run 720 is not the run for I2-16, although it was reading the right directory.** The nine commits were pushed to
`gcc/r13-integration` while 720 still had six jobs going, and `.github/workflows/ci.yml` sets
`cancel-in-progress: ${{ github.event_name == 'pull_request' }}` on `concurrency: ci-${{ github.ref }}` — so updating PR 171's head
cancelled them: both `Tests, SQLite` jobs, `Fulfillment, security and customer tests, MySQL 8` and **both `Storefront tests` jobs**,
which are the ones `tests/Feature/Storefront` runs in. Nothing was lost: run **721** covers every directory 720 did, on a head that also
holds the round's nine commits, which is the single fixed SHA a comprehensive read wants anyway. D2-18 was already banked because its
four jobs had completed green before the push. **Fifty-five of 720's jobs succeeded and its only failure was the deployment overlay,
which is red by design against `PILOT_BASELINE`** — but a cancelled job proves nothing, so none of 720's reads are cited for new code
beyond the payment group.

## 10. With the owner, unchanged

- **E-01** suspended. The source of `users.wallet_balance` is not to change and market accounts are not the authoritative
  write source.
- **The console switch.** `GCC_STOREFRONT_STATE_REQUIRES_AN_EMPLOYEE` stays **OFF**. The examination the owner asked for is
  [`../CONSOLE_IDENTITY_AND_THE_AS_FLAG.md`](../CONSOLE_IDENTITY_AND_THE_AS_FLAG.md), written this round, changing no code.
  Its finding in one line: the switch is **authorization without authentication** — it proves the identity *named* by `--as`
  is an active admin holding the permission, and nothing authenticates the person typing it. It grants no new capability (a
  shell already reaches the database three shorter ways), so what it changes is what the audit trail *says*: closed, the row
  files `system` and is honest; open, the row names a specific human on the strength of an unverified string. Recommendation:
  leave it closed until shell access is itself per-person and attributed, and until a break-glass path exists so a market can
  still be paused during an incident.
- **`sent_at`** on the abandoned-cart ledger: still the owner's. A send attempt and a successful delivery are different
  facts; changing what an existing report means is their call. The register entry written this round records the column
  without deciding what it means.

## 11. Run 722, the comprehensive read on `e4c67b54`, and the one failure that cost two cards

Run **722** (`47140680446`) is the comprehensive read of this round, on the frozen head `e4c67b54`. Two jobs failed. One is the
`Deployment overlay (artifact, deploys nothing)`, which is red by design on a pull-request run against `PILOT_BASELINE`. The other is
real and worth reading carefully, because of what it blocked:

**`Notification and localization tests, MySQL 8` (job `144375419715`): 346 tests, 1,521 assertions, ONE failure.**

```
ThePushPayloadIsPinnedPerKeyAndUserTypeTest::test_the_payload_a_delivery_man_receives_carries_the_charge_and_the_date_and_no_message_key
-'2026-12-25'
+'2026-12-25 00:00:00'
```

The real cause is the FIXTURE and not the test. `PushNotificationTrait` sends a rider `$order['expected_delivery_date']` with no cast on
the model and no format, so the string a phone receives is whatever the column hands back, and the column's TYPE decides it. Production
declares that column `date` (`2022_10_18_084245_add_deliveryman_charge_and_expected_delivery_date`), which answers `2026-12-25`; three
shared harness builders declared it `dateTime`, and on MySQL a DATETIME answers `2026-12-25 00:00:00`. SQLite keeps whatever string it
was given whatever the column says, which is why this was green locally for as long as it existed and red only on the real engine. **The
test was right about production.** Fixed in `00025c7d` by aligning `BuildsApiAddressSchema`, `BuildsOrderPipelineSchema` and
`BuildsSellerApiOrders` with the migration; no fixture anywhere writes a time into that column, and the assertion the job failed on is
untouched. A guard went in beside it that asks the BUILT table what type the column actually is and compares that with the type read out
of the migration's own source — mutation-proved: with the builder put back to `dateTime` the guard reddens on SQLite while the payload
assertion stays green, which is exactly the gap it closes.

**What that one failure cost, and the mechanical lesson in it.** `tests/Feature/Queue` rides in the SAME matrix group as
`tests/Feature/Notifications` (`ci.yml:240`: Notifications, Retention, Localization, Queue). So a red in a notification file takes the
Queue read down with it, and **two cards** that were one CI read from MET — `axis-i`:234 (I1-02) and `axis-m`:513 (M-504) — could not be
flipped from 722's MySQL side although nothing of theirs was wrong. When you pick a card whose hold is a CI read, check which GROUP its
directory sits in, not just whether its own tests pass.

## 12. What this round built after section 8

**(f) The harness built the rider's date column as a DATETIME — `00025c7d`.** Above.

**(g) A payment start derives its currency from the storefront — `cf45c79d`, card updated in `20f73268`.** `axis-d`:799's hold, in its own
words, was that `GatewayCurrencyPolicyTest` passes `currency_code:` into `Payment::generate_link()` as an argument, so the derivation —
`app/Utils/settings.php`, `StorefrontCurrency::override()`, `Customer/PaymentController` — was never exercised, and a fixture cannot be
wrong. `tests/Feature/Storefront/APaymentStartTakesItsCurrencyFromTheStorefrontItStartsOnTest` (5 tests / 23 assertions) drives the
customer app's own checkout payment start, `POST /api/v1/digital-payment`, through its middleware with the storefront named in the header
and NO currency anywhere in the request: the Emirati storefront is charged AED although the platform's default is SAR. One gateway for
every case (`hyper_pay`, which declares all six markets' currencies) so only the storefront varies. Two mutations red, three controls
green.

Three things learned writing it, each worth keeping:

- **A hand-bound `StorefrontContext` does not survive a request.** The `storefront` middleware rebinds it per request, so a test that
  binds the context itself and then posts is measuring the DEFAULT storefront whatever it asked for. The first draft did exactly that and
  read SAR in the Emirates. Bind by hand only for reading a hook; name the storefront in the header for anything that goes through a
  route.
- **The wallet top-up cannot be the vehicle for a currency test.** `add_funds_to_wallet` is one of `StorefrontCurrency::CLOSED_SETTINGS`,
  so a storefront in force answers it CLOSED and `/api/v1/add-to-fund` refuses with 403 before any currency is derived. That is the
  platform's own rule, not a defect; the suite pins it with the Saudi wallet as the control so nobody spends an hour on it again.
- **The gateway currency refusal is off by default** (`gateway_currency_refusal` must be the single character `1`), but
  `BuildsSixStorefrontCheckoutWorld` switches it on, so a gateway that declares no dirham refuses an Emirati start in that world.

**(h) Eight more date-family drifts found by the same scan, and they are NOT fixed yet.** Comparing every `date`/`dateTime`/`timestamp`
declaration in `tests/Support` with the migrations' own, by table and column: 17 pairs meet, and 8 declarations disagree — all of them
`stock_clearance_setups.duration_start_date` and `duration_end_date`, built `date()` in `BuildsProductCatalog`, `BuildsStaffOrderWorld`,
`BuildsStaffScopeWorld` and `BuildsStorefrontAddressSchema` where production declares `timestamp()`
(`2024_11_02_075917_create_stock_clearance_setups_table.php:28-29`). It is not cosmetic: `ProductManager.php:2504` compares
`duration_end_date >= now()` raw, so a date-only column drops a clearance that ends TODAY while production's timestamp keeps it. It is
latent at the moment — no test outside `tests/Support` reads either value and most inserts omit them — which is why it is recorded here
rather than changed in the same breath as a CI fix.

**(i) A flip makes `EXECUTIVE_ASSESSMENT.md` stale, and a stale assessment REDDENS A CI JOB. Regenerate it in the same commit.**

`tests/Unit/Ci/ExecutiveAssessmentIsCurrentTest` runs `count.php` and compares its figures with the document's, and `tests/Unit/Ci` is in
the path list of the **strict-mode MariaDB** job (`ci.yml:611`) — the job that also runs `tests/Feature/Queue`,
`tests/Feature/Payments`, `tests/Feature/Refund`, `tests/Feature/Marketplace` and `tests/Unit/Architecture`. So an unrefreshed assessment
does not merely read wrong: it takes the strict-mode read of every one of those directories down with it.

Measured on `e4c67b54`, the head run 722 covers: `count.php` says **1,511 MET** and the document says **1,510**, because the D2-18 flip
(`68fa1841`) raised the count and nothing regenerated the document. Three of that test's eight cases fail on it. Fixed in `2b75c005`
(`php docs/gcc/tools/refresh_executive_assessment.php`, eight of eight green), which is why that commit has to be in the next push to the
PR branch before anything is cited from a strict-mode job.

The rule, for the next account: **a commit that changes a `  - [MET]`/`  - [CODED]`/`  - [MISSING]` line also regenerates the
assessment.** It takes one command and it is the difference between a green strict-mode job and a red one.

## 13. Before you finish your own round

`git status` clean in all worktrees, every branch pushed, `check_citations.php` at `unresolved: 0`, `count.php` re-run and the
figures in `EXECUTIVE_ASSESSMENT.md` refreshed with `php docs/gcc/tools/refresh_executive_assessment.php` (it takes its date
from the document's own `As of **YYYY-MM-DD**` line — update that line first or the figures will be stamped with the old
date). Then write the next one of these.

**G0 is still open.** Nothing merges to `main`, nothing deploys, no market opens, no production data is touched.

## 14. The batch after section 12: four rows raised, two CODED clauses built, one defect found

> **Section 15 continues after this one; read both.**

**Section 9's table is superseded by this section.** Three of its four open rows are now MET and cite their jobs; the two that remain
are named at the end.

### The figures, re-measured

`count.php` on `f12255b4`: **1,516 MET / 148 CODED / 95 MISSING** of 1,759, in code 1,664 (95%), proven 86%. `check_citations.php`
at `unresolved: 0`. `tests/Unit/Ci` 225 tests / 2,103 assertions green, `ExecutiveAssessmentIsCurrentTest` eight of eight.

### The rows raised, and the job that reads each

| row | commit | what closed it |
|---|---|---|
| `axis-m`:664 — one SKU in two markets, on both engines | `383ffcb5` | concurrency jobs `144375419102` (MySQL 8.0) and `144375419143` (MariaDB 11.4.2) — **and their skip lists**, because `CountryPoolPublishTest` skips its whole class on SQLite and a skipped class reports green |
| `axis-c`:102 — an in-house line records an explicit source | `383ffcb5` | `Payment tests` `144375419852` and `144375420791`, 440 tests each, nothing skipped in either |
| `axis-i`:788 — refunds, settlements and shipments survive every stop mode | `67abb085` | six jobs across the Checkout, Marketplace and Fulfillment groups on both engines, none of them skipping the three classes |
| `axis-i`:831 — the storefront runbook still states the four things an operator needs | `0c8af153` | not a run: a new guard, below |

### Two CODED clauses built rather than argued (M2-17)

**(j) A product that predates the storefront column — `7f0e413c`.** `axis-m`:876 said the inheritance clause was unproven, and
`StorefrontCatalogTest` *cannot* see it: its `setUp()` runs the migration before it inserts a product, so every product it has was
born with the column. `tests/Feature/Storefront/TheStorefrontColumnLeavesTheCatalogueItInheritsAloneTest` builds the world **before**
the migration — three products including a 20-decimal price, a zero-stock row and an id past 2^32 — then runs it. 5 tests / 43
assertions. One case asserts every inherited product reads `SA`; a separate case asserts **no row is rewritten** to get that answer,
by listening to `QueryExecuted` and collecting every `insert|update|delete|replace|truncate` the migration issues; a third asserts no
id moved and no column lost or gained a value, and says nothing about the new column on purpose, so a missing default reddens one case
and not three. The last case rolls back and compares the catalogue byte for byte with what the migration inherited.

**(k) The customer answer contract is now also asked by an app that names no market — `ffa287ab`.** `axis-m`:881's hold was that
`AnswersShapesTest` named `X-Storefront: SA` in every case, so **no case covered the app already in the stores**, which sends no such
header. The storefront is now a parameter and a second pass drives all eleven answers with no header at all, asserting the same
committed shapes. The recording path needed one change to make that honest: `ComparesRecordedAnswerShapes::assertAnswerIsTheRecordedShape()`
takes `bool $record = true`, and the second pass passes **false** — otherwise whichever pass ran last would become the committed
contract and the comparison would be an answer compared with itself. 22 tests / 220 assertions; the directory 25 / 228.

### A guard for the runbook, because prose rots silently

**(l) `tests/Unit/Ci/TheStorefrontRunbookStillTellsAnOperatorWhatToDoTest` — `0c8af153`.** 7 tests / 57 assertions. It reads
`docs/gcc/STOREFRONT_FLAG_RUNBOOK.md` and fails when: a command it tells an operator to run does not exist (every `$signature` any
class under `app/Console/Commands` declares is collected in PHP — **not** with `grep -o "\$signature"` through `shell_exec`, where the
shell expands `$signature` to nothing and the test silently reads an empty set); a config key it names is not a key `config/gcc.php`
has; a test it says pins a behaviour is gone; a section that should say something has shrunk below 300 characters; or the two
statements that keep the flag honest disappear — that it is **not** a kill switch, and that nothing in it was run on the pilot or on
production.

Worth keeping, because it is the ordinary way a mutation measurement lies: removing the **first** occurrence of "not a kill switch"
left the guard green, because the runbook says it twice. The mutation was wrong, not the test. Replacing every occurrence turns it
red. When a mutation comes back inert, check the mutation before you sharpen the test.

### A vacuous security test, and the real defect behind it (owner item 18)

**(m) `tests/Feature/Security/WhatTheVendorPasswordResetWritesToTheLogTest` — `20c5c6e2`.** `axis-m`:106 — *the vendor password
reset writes no code and no phone to the log*, the log half of A2-05 — was carried by `OtpLoggingTest`, which scans `app/Http/Controllers/Vendor/Auth/ForgotPasswordController.php` for a `Log::` call that writes a code.
**That controller makes no log call at all**, so the scan was over an empty set and would have stayed green through any change to the
code that actually logs. Two things were done and no production code was touched:

- `OtpLoggingTest` gained `test_the_vendor_password_reset_makes_no_log_call_at_all`, which asserts the empty set **is** empty, so the
  day that controller starts logging, the vacuity is reported instead of being passed over.
- A new class drives `ZenderOtpService::send()` — the sender the reset actually hands the code to — with `Event::listen` on
  `MessageLogged`, and asserts the code is nowhere in what was written. It also asserts, as current behaviour, that **both the SMS and
  the WhatsApp sender write the seller's phone number to the log** (`app/Services/ZenderOtpService.php:167` and `:265`; the WhatsApp
  path already hides the message body as `***HIDDEN***` and leaves `recipient` in place). 4 tests / 10 assertions; with
  `OtpLoggingTest`, 10 / 37.

The phone number in the log is a real finding, it is not a code, and masking it changes production behaviour, so it is
**owner item 18** in `docs/gcc/tracker/owner-decisions.md` with three options, the recommendation first (mask or digest the number in
both calls). No production file was edited.

### A claim three cards made that was not true

**(n) `216772d2`.** `axis-m`:802, `axis-i`:282 and `axis-i`:787 each said the strict-mode server job does not run
`tests/Feature/Storefront`, so a storefront claim could not be read on a real engine in strict mode. That is false twice over:
`ci.yml` has a dedicated **`Strict-mode storefront tests, MariaDB 11.4.2`** job running `tests/Feature/Storefront` and
`tests/Feature/Address`; and the strict-mode skip in `BuildsSixStorefrontCheckoutWorld::skipInStrictModeUntilTheCouponCountIsFixed()`
is now **self-disarmed**, because `OrderManager::countCouponUses()` landed with PR 89 and lives at `app/Utils/OrderManager.php:597`.
All three cards were corrected. A tracker sentence about CI is evidence like any other and goes stale the same way.

**(o) `axis-m`:802 is scoped, not closed — `f12255b4`.** Four of the five flows its card called untested are now driven, and the
configuration item is covered by `StorefrontStopContinuityTest::everyWayAMarketStopsBeingConfigured`, which already walks
`deactivated` and `removed`. What is left is one clause: refund, settlement and shipment **end to end on a single order**. That is a
fixture job, and the card now says what it costs: `Tests\Support\Refund\RefundFlows` and `RefundTables`, and
`Tests\Support\Wallet\WalletTables`, each `create()` **recreates** `users`, `business_settings`, `currencies`, `orders`,
`order_details` and `products`, so they cannot simply be mixed into the continuity world. The recipe on the card: add
`'QA' => ['id' => 4, 'price' => 45, 'currency' => 'QAR']` to `StorefrontStopContinuityTest::PRODUCTS`, build the refund side into
that world directly (`refund_statuses`, `refund_transactions`, `order_details_rewards`, `admin_wallets`, `seller_wallets`,
`order_transactions`, `referral_customers`, `wallet_transactions`, `loyalty_point_transactions` and four settings), then call
`RefundController::updateRefundStatus` on the checkout's own order.

### The two rows still held by a CI read, and nothing else

`axis-i`:234 (I1-02, the push payload per key and user type) and `axis-m`:513 (M-504, orders, wallets, loyalty, queued mail, push and
console runs carry the market). Both ride the **Notification/Queue matrix group**, which run 722 reported red on `e4c67b54` for the
harness date column fixed in `00025c7d` — a fixture, on a head that predates the fix. They are read by the run that covers the
integration push, with `axis-d`:799 and M2-17's two new clauses. Do not raise any of the five before reading the named job:
the whole point of each clause is that local green on SQLite is not the claim the card makes.

## 15. The batch after section 14: three CODED clauses closed, one owner finding, and a wall worth naming

> **Section 16 continues after this one; read both.**

Commits, in order, all on `gcc/r13-tracker` and all pushed as they were made:

| SHA | what |
|---|---|
| `b2cdfb19` | M2-14: one order from the checkout to the money back, and Qatar in the shared provider |
| `9489e994` | M2-14 card + owner item 19 |
| `6bce1018` | M1-05: every random draw of the application is classified |
| `ee58e57d` | M1-05 card |
| `a22284ec` | F-12: the real page head rendered, so the guard in front of the tokens is measured |
| `90396bc5` | F-12: and the head writes no variable that nothing compares |
| `73076f76` | F-12 card + `EXECUTIVE_ASSESSMENT.md` refreshed (cited test files 264 → 265) |

### (a) M2-14 — `axis-m`:802 — the end-to-end scenario, and it was smaller than the card feared

The card's own measurement of what was left was right: "ONE end-to-end scenario on ONE order and a market other than
Kuwait and the default". Both are done.

`StorefrontStopContinuityTest::test_one_order_placed_before_a_stop_is_shipped_delivered_settled_and_refunded_after_it`
takes one order the real API checkout placed and runs it to the end with the market stopped under it: courier holds it
→ last-mile webhook reports it on the way → the worker applies the stored notice → the customer's tracking says
`on_the_way` → delivered → `OrderRepository::manageWalletOnOrderStatusChange` books the earnings → the customer asks
for a refund through `refund-store` → **an administrator gives the money back through the real admin screen** → the
refund row is `refunded`, the line reads 4, the customer's wallet holds an `order_refund` credit of the line's own
money referenced `refund_request_<id>`, `refund_transactions` carries the row, `admin_wallets.inhouse_earning` is back
to 0, the order still carries its own market and currency — and the new sale the stop exists to refuse is still refused.

**The fixture obstacle the card named was the whole of the difficulty, and `tests/Support/DrivesTheAdminRefund` is the
answer to it.** `Tests\Support\Refund\RefundFlows` recreates `users`, `orders`, `order_details`, `products` and
`currencies` — that file's entire world — and seeds its own order by fixed id, so it cannot be laid on a checkout that
has already run. `DrivesTheAdminRefund` builds only the refund desk (`wallet_transactions`, `refund_statuses`,
`refund_transactions`, `seller_wallets`, the decision columns of `refund_requests` behind `Schema::hasColumn`, and the
signing administrator) and lays on top of an order that already exists. It is built **inside the one case** and not in
`setUp()`, so the other 95 cases keep the narrower world they were measured on.

Qatar went into the shared `everyStopAndItsControl` provider (stopped and as its own control), not only into the new
case, so nine of the ten driven flows now run on a market that is neither Kuwait nor the default. 65 tests → **103**,
2,247 assertions, 40 seconds on SQLite.

Teeth: a stop check in the admin refund decision reddens 5 of the 8 end-to-end cases and leaves its 3 controls green;
the platform keeping its earnings on a refunded line reddens 8 of 8; the wallet credit not naming the refund reddens
8 of 8; Qatar exempted from the sale gate reddens 9 cases, every one of them the Qatari stopped case.

### (b) M1-05 — `axis-m`:132 — "every one-time code" closed by a census, not by more routes

The two scans answered *is a fixed code written somewhere it should not be*. Neither could answer *is there a code
issuer nobody has looked at*, and the card had the proof: `(int) str_pad('9', 4, '9')` at the e-mail resend left all
27 cases green. So every `random_int(` in `app/` **and `Modules/`** is now counted per file and must be one of three
declared things — a mode decider (12 draws, 9 files), a code issuer that never asks the mode (**13 draws, 9 files**,
random in live because random in every mode), or a draw that is not a one-time code at all (14 draws, each named).
**39 draws, accounted for one by one.**

Two readings beside the census: each declared un-moded file really holds its draw and **no line of it reads
`app.mode`**; and the two deciders no case drives are **reached by no route at all** — the other hole this card named,
answered the stronger way round. The e-mail resend is driven behaviourally in live, demo and dev.

**One mode per case, and the reason is worth knowing before you write a case against `/api/v1/auth`:** that prefix
carries `throttle:auth` (`auth_attempts_per_minute` of the platform policy) and answers **429 from the fourth request
of a minute**. Nine requests in one case measured the limiter and not the draw — the first three codes differed and
the next six were the third code read back, which reads exactly like an issuer that has stopped being random.

Teeth: five mutations, the recorded escape among them, each reddening the case that should catch it.

### (c) F-12 — `axis-f`:269 — the real page head, and why nothing could have caught this

The card said a layout whose `@if` guard is always false passes all sixteen cases of
`StorefrontThemeDesignTokensTest`. It does, and **nothing else in the repository covered it either**, for two reasons
worth writing down because they will catch the next person who tries to render a storefront page in a test:

1. Every test that renders a storefront page renders it through
   `tests/Support/views/storefront/layouts/front-end/app.blade.php` — a **test-only stand-in** for the shell, written
   so a page's own markup can be drawn without the shell's database. The design tokens are not in it.
2. `ThemeServiceProvider::register()` adds the theme's view location only `if (!App::runningInConsole())`, so under
   PHPUnit the real shell is **not even on the view path**.

So the answer is not to render a page. `StorefrontThemeTokensReachThePageHeadTest` renders **the real layout's own two
lines**, located in the real file and handed to `Blade::render()`: the `@php` that asks
`publishedGlobalSettings`, the `@if` guard, the `@include`. They need the renderer and the partial and nothing of the
shell. 8 tests, 55 assertions. The guard mutation reddens 6 of 8; dropping the `@include` reddens 8 of 8.

The draft-preview branch is compared across both surfaces as well — the previewed head's variables are the tokens
`GET /api/v1/theme/home?preview=<token>` gives the app. **The order of those two reads matters:** a test request
replaces the request the container holds, and the head reads its token off `request()->query('theme_preview')`, so
asking the app first leaves the head reading the app's own request and writing the published colours. Render the head
first.

### (d) Owner item 19: four of the six markets cannot take the one gateway we have integrated

`App\Traits\PaymentGatewayTrait::getPaymentGatewaySupportedCurrencies()` declares `fatoorah` as taking exactly `KWD`
and `SAR`. `GatewayCurrencyPolicy` refuses a gateway whose declared list lacks the storefront's own currency — so a
Qatari storefront in QAR, an Emirati in AED, a Bahraini in BHD and an Omani in OMR **cannot start a MyFatoorah payment
at all**, and the customer app hides the method. The policy is behaving exactly as documented; the two-entry list is
the question, and which currencies this merchant account is verified to settle is a commercial fact the owner holds.
Not fixed here: widening a payment gateway's currency list is a production money change. Written up in
`tracker/owner-decisions.md` with three options, the recommendation first.

The two gateway cases of the continuity suite therefore run on
`everyStopAndItsControlWhereTheGatewayTakesTheMoney`, which says in the file itself why Qatar is not among them.

### (e) The wall, named so you do not spend a round rediscovering it

I went through the CODED pool looking for more clauses a test could close, and the honest finding is that **the three
above were the available ones**. Of the 148, 34 carry a phrase like "no test" or "not driven"; reading them, the
remainder divide into:

- **held by an owner decision** — `axis-i`:329 (Q-04 unmade, both halves built and driven, switches off),
  `axis-d`:53 (nothing writes `products.legal_entity_id` and what a product's company should be is the owner's),
  `axis-m`:775 (which document types need explicit acceptance);
- **held by the app repositories' own CI** — `axis-m`:130 and the five Dart tests of M2-14's first CODED clause, which
  belong to the app track and whose `flutter test` rewrites a lockfile this track does not own;
- **held by production or staging access** — `axis-m`:288, :332, :1011, :1148 (a rollback nobody has restored, an
  audit never run on a staging, a migration never applied);
- **process criteria no repository test can see** — `axis-m`:24, :45, :46, :48, :428, :1382, :1402 (what somebody
  typed at a shell, the order of approvals in git history, how CI was read on a given day).

That is not a reason to stop; it is a reason to **spend the next round's test effort where a test can still move a
row**, and to put the rest in front of the owner as decisions rather than as work. Sections 10 and the owner-decisions
tracker are where they go.

### (f) Three clauses are one CI read from MET

None of the three is pushed to `gcc/r13-integration` yet, because run **723** was in flight on `1c6d62ce` and a push
to a branch with an open PR cancels its run (`concurrency: cancel-in-progress` on `pull_request`). Once 723 has
finished: `git push origin gcc/r13-tracker:gcc/r13-integration`, read the Storefront groups (M2-14, F-12) and the
Fulfillment + security groups (M1-05) on **MySQL 8 and MariaDB 11.4.2**, then flip all three in one commit and refresh
`EXECUTIVE_ASSESSMENT.md` in the same commit — the freshness guard reddens every job whose path list holds
`tests/Unit/Ci` otherwise, and a card edit alone can trip it: this batch's F-12 edit moved the cited-test-file count
and the guard caught it.

Local evidence, all on SQLite unless said: `StorefrontStopContinuityTest` 103/2,247; `OneTimeCodesByAppModeTest`
33/134 with `tests/Feature/Security` 4,652 tests / 18,835 assertions / 18 documented skips green around it;
`StorefrontThemeTokensReachThePageHeadTest` 8/55 with 142 green across the four theme classes together;
`tests/Unit/Ci` 225/2,107; `tests/Unit/Customer` and `tests/Unit/Architecture` green (640 together); citations
`unresolved: 0`; counts unchanged at **MET 1,516 / CODED 148 / MISSING 95**.

---

## 16. The batch after section 15: two rows raised from run 723, and the seller contract's unguarded half

> **Section 17 continues after this one; read both.**

### Two rows raised, and the read that raised them

Run 723 ([47166228548](https://github.com/fullstackfull/lavkoo/actions/runs/47166228548)) on head `1c6d62ce` ran
`tests/Feature/Notifications`, `Retention`, `Localization` and `tests/Feature/Queue` as ONE group on both real engines --
jobs `Notification and localization tests, MySQL 8` (144467117149) and `... MariaDB 11.4.2` (144467117580), **347 tests /
1,529 assertions each with `--display-skipped`, success, one skip** and that skip is `MarketPushTopicCaseMismatchTest`'s
own documented one. The CI read was the last clause of two rows, so both are now MET (`1038f10a`):

- **I1-02** (`axis-i`:234, the push payload per order-status key and user type). All 33 resolver keys, five user-type
  payloads through real events, `deviceData()`'s fixed 20-key list, four discriminating mutations, and the two keys
  production passes that the map does not carry recorded as owner item 18 rather than fixed.
- **M-504** (`axis-m`:513, orders/wallets/loyalty/queued mail/push/console runs carry or honour the market). The engine
  was not a formality for this one: the stock drain RUNS the pool migration that re-keys the unique index its upsert
  names as a conflict target.

The judgement I1-02 turns on is written ON the card rather than left in a commit message: the 33 keys are proved through
the RESOLVER, the one code path every sender of a body uses, and not through 33 separate events. If you decide that is
too thin, the file to extend is named and the mark comes back down. **Counts: MET 1,516 -> 1,518, CODED 148 -> 146.**

### The seller contract was recording only one of two bodies, and nothing guarded the other

`tests/Feature/SellerV3/AnswerShapesTest` records 32 seller v3 answers. Reading it to settle `axis-m`:881's seller half
turned up what it does NOT ask: `sellerApi()` sends `Authorization` and `Accept` and nothing else, and the scope switch
is off, so every committed shape is the answer to an UNSCOPED, HEADERLESS request. Two things follow.

1. **The old seller build is already the recorded contract** -- which answers half of :881 for free, and is worth knowing
   before anybody writes a test for it. What was unguarded is the platform with the switch ON: both the build that names
   its market (`lavkooappseller` sends `AppConstants.storefrontHeader` from its market chooser and its till cart) and the
   older build that names none, which a scoped platform serves through a different branch
   (`SellerMarketScope::workingMarketOf`).
2. **Three of the 32 answers change body, and `seller-center-reports-orders` changes it in a way the contract cannot
   see.** `SellerReportController::money()` has two modes: more than one currency in the period gives `amounts`,
   `payments` and `chart.values` as **null** plus `amounts_by_currency`, `chart_by_currency` and
   `totals_refused_because`; one currency gives the single figures and **drops those three keys**. The recording world
   has several currencies, so the committed file holds the several-currency mode -- and the single-currency mode, which
   is what every one-market shop already gets today and what any market in force produces, was recorded nowhere and
   guarded by nothing.

So both states are now driven against the SAME committed files, comparing and never recording (`record: false`), and what
is compared is the DIFFERENCE: `WHAT_A_MARKET_IN_FORCE_CHANGES` declares, path by path, the three endpoints that move
and why, and every other endpoint must answer the contract's own key paths exactly. Equality would be red for a
documented mode; a subset check would let a key the app reads disappear. 34 tests -> 98.

**TEETH, three mutations, each discriminating, and one inert first attempt that was sharpened rather than accepted:**

| mutation | red | where |
| --- | --- | --- |
| `EnforceSellerMarketScope` refuses a request that names no market ("every build must name one") | **32** | all of them the old-build case; the market-naming case and the recorded case stay green |
| a headerless request resolved to a market the shop was never granted | **6** | all of them the old-build case |
| the single-currency branch of the order report loses its `payments` breakdown | **2** | one in each new case, and **the recorded case stays GREEN** -- which is the hole these cases exist to fill, demonstrated |

The inert one: `workingMarketOf()` resolving a headerless request to NO market instead of the grant's one market left all
98 green. That is the mutation's fault, and the fifth such this round. With a grant of one market `permissionsAcross()`
intersects a single set and so equals `permissionsIn()` for that market, which makes naming it and not naming it the same
request -- and is exactly why both new cases see the same three differences. Sharpened to an UNGRANTED market, it bites.

`tests/Support/BuildsSellerMarketWorld::sellerApi()` gained an optional `headers` parameter; the class also moved onto the
shared `ComparesRecordedAnswerShapes` trait and lost its private copies of `onTheEngineThePlatformRunsOn()` and
`keysOf()`, because two copies of a comparison are two comparisons and the one nobody updates is the one that passes.

### Rules this batch adds

- **A contract recorded from one world records one of its modes.** Before trusting a golden-shape file, ask what the
  recording world made true that a real one may not: here it was *more than one currency*, and the mode it hid is the
  mode every shop gets.
- **When two states of a contract must both hold, compare the DIFFERENCE and declare it**, rather than asserting equality
  (red for a documented mode) or a subset (silent when a key goes). The declared list is then the thing a reader argues
  with.
- The engine caveat is written into the file: the declared lists were measured on SQLite, the comparison is on key paths
  with leaf types stripped, but a path can still move with the DATA, and an undeclared difference on a real engine is to
  be READ, not quieted by widening a list.
- **Do not run two phpunit suites at once in this checkout, and do not believe a failure that came out of one.** Two
  concurrent runs here produced one error and one failure between them; the same selection re-run on its own is green at
  2,460 tests / 14,054 assertions with 8 documented skips, and the assertion COUNT differed between the two runs of the
  same selection, which is the tell. The database cannot be the cause -- `phpunit.xml` pins `DB_DATABASE=:memory:`, so
  each process has its own -- but `resources/lang`, `storage/framework/cache` and `bootstrap/cache` are one copy shared
  by both, and `translate()` writes language files (which is why `RestoresLanguageFiles` exists). A phantom failure of
  this shape costs a real debugging session if it is taken at face value. Serial, or separate worktrees. Confirmed twice:
  the whole `Fulfillment + security` group -- which is where the concurrent run put its one failure -- is **7,271 tests /
  30,846 assertions green with 57 documented skips** when it is the only thing running.


### Run 723 read to the end, and the one real failure in it

**56 success, 2 failure.** Every job a card was waiting on passed, and the reads raised five rows in all (I1-02, M-504,
D2-19, M2-17's migration clause, I1-02.1): **MET 1,516 -> 1,521, CODED 148 -> 143, MISSING 95.** Of the two failures one
is `Deployment overlay`, red by design against `PILOT_BASELINE` and not to be made green. The other was real.

**`Strict-mode tests, MariaDB 11.4.2` reported `TIMEOUT after 6600s in strict mode` and exited 124** (job 144467116033),
so the whole strict-mode read of `1c6d62ce` was lost. Its own comment had called its margin the second-tightest in the
workflow -- run 651 cancelled at exactly 110 minutes, run 682 measured 82.3 -- and the path list has grown by six
directories since. **The cause is the one the engine matrix job had, and this was the only real-engine job in the
workflow without the fix:** MariaDB 11.4 writes no binary log, which is why it is the faster engine here, but it still
ships `innodb_flush_log_at_trx_commit=1`, so a list that commits tens of thousands of times pays one fsync per commit.
Fixed in `cd94fac8` with the same tuning step, the caveat written beside it that MariaDB's share of the gain is the
smaller half (only the InnoDB flush is removed, not a binlog fsync as well), the bound raised 110 -> 140 and the ceiling
120 -> 150 as a belt, and the next step named in the comment in case the tuning is not enough: **split the path list into
two matrix entries the way the sales-channel group already is, which halves the wall clock instead of buying more of it.**
Proved the guard reads the new literals rather than skipping them: with the ceiling set equal to the bound,
`CiNoJobIsCancelledByItsOwnCeilingTest` reddens.

**And one stale comment in that job turned out to hide a coverage gap.** It says the list ends with
`tests/Feature/Wallet` "because it starts from an empty database and anything after it would find its own tables gone" --
and `tests/Feature/Wallet` is not in the list at all; `tests/Unit/Wallet` is, and the feature directory has a real-engine
group of its own. So **`tests/Feature/Wallet` has never run in strict mode.** Left out deliberately and recorded rather
than quietly added: the directory that empties the database is the wrong thing to add in the same breath as the change
meant to speed this job up. Give it its own strict-mode matrix entry when the list is split.

The measurement the sibling job gave, for whoever takes the raise back down: `Storefront tests, MySQL 8` went from "past
110 minutes without finishing" in run 722 to **76m07s** in run 723, 7,400 tests / 62,768 assertions, the same figures as
its MariaDB half. That is **one** run under the old bound. Two are wanted before 140/150 goes back to 110/120, in both
jobs, and the number belongs in `CiNoJobIsCancelledByItsOwnCeilingTest` when it does.

### What run 724 (`cd94fac8`) is for

Four rows wait on it, and so does the strict-mode measurement:

| row | file the job must read | job |
| --- | --- | --- |
| **M2-14** (`axis-m`:802) | `StorefrontStopContinuityTest`, 103 tests | Storefront groups, both engines |
| **F-12** (`axis-f`:269) | `StorefrontThemeTokensReachThePageHeadTest` | Storefront groups, both engines |
| **M1-05** (`axis-m`:132) | `OneTimeCodesByAppModeTest`, 33 tests | Fulfillment + security, both engines |
| **M2-17**'s staged-upgrade row (`axis-m`:881) | `SellerV3/AnswerShapesTest`, 98 tests | Fulfillment + security, both engines, and strict mode |

Read them job by job and mind the skip lists; a green job is not a read.

---

## 17. The batch after section 16: run 724 read, three rows raised, and two guards weaker than their own cards

> **Section 18 continues after this one; read both.**

> **Section 17 is the last one written. Read 14 through 17 together; each is the batch after the one before it.**

**MET 1,522 -> 1,524 of 1,759 (87%). CODED 143 -> 140. MISSING 95, unchanged.**

### The three rows raised, and what read them

| Row | What held it | What read it in run 724 (`cd94fac8`) |
|---|---|---|
| **M1-05** (`axis-m`:132) | a CI read of `OneTimeCodesByAppModeTest`, 33 tests | `Fulfillment + security tests`: MySQL 8 **7,272 / 30,865, 12 skipped**; MariaDB **7,272 / 30,868, 11 skipped** |
| **M2-17**'s staged-upgrade row (`axis-m`:881) | a CI read of `SellerV3/AnswerShapesTest`, 98 tests | the same two, plus strict-mode MariaDB **9,630 / 804,781, 155 skipped** |
| **M2-14**, **F-12** (`axis-m`:802, `axis-f`:269) | a CI read of the Storefront groups | MariaDB in; **`Storefront tests, MySQL 8` was still running when this section was written** |

Both engine skip lists were read in full for every one of these and none names the class in question. The
three-assertion difference between the two `Fulfillment + security` figures is the compressed-column case that only
MariaDB runs -- which is also the tell that the two jobs really ran different engines rather than the same one twice.

### The fsync tuning worked, and by more than the comment predicted

`Strict-mode tests, MariaDB 11.4.2` took **93m14s** (19:41:37 -> 21:14:51) where in run 723 it had not finished in
6,600s. The tuning is confirmed in the job rather than assumed: the step selects both variables back and printed `0  0`.
The ci.yml comment had guessed MariaDB's share of the gain would be the smaller half, since only the InnoDB flush is
removed and not a binlog fsync as well; the measured gain is at least 1,006s and really more, because the run it is
measured against never finished. **One run under 110 minutes is not two.** 140/150 stays until a second comes in, and
then both go back to 110/120 with the measurement recorded in `CiNoJobIsCancelledByItsOwnCeilingTest`.

### A published figure of mine was wrong, and the arithmetic is what found it

The M2-14 card and `EXECUTION_STATE.md` both said `StorefrontStopContinuityTest` went from 65 tests to 103. It went from
**79**. Both Storefront-carrying groups report exactly **+32** tests over run 723, and 24 new cases there plus 8 in the
theme-head file is 32, where the published figures implied +46 -- fourteen cases that never ran. So the discrepancy had
to be either a wrong count or a real gap in what CI reads, and only reading it said which. Corrected in `13aa801b`.
**Check a group's growth against the sum of its parts; do not trust either number alone.**

### Two guards weaker than their own cards, and one of them under a MET row

Both were found by asking what a guard would MISS rather than reading what it asserts. **If you take one thing from this
section, take that question.**

`OrderCreatorsAreAccountedForTest` exists to notice a sixth path that writes an order. It found them with three regular
expressions of its own, and a class put in `app/Services/Checkout` writing `$customer->orders()->create()` left all nine
of its tests GREEN while turning `StorefrontOrderWritersTest` red, naming the class and the spelling. Two registers of
order writers existed here with different rigour, and the weaker one was the one whose whole purpose is that. Fixed in
`c861aa50` by asking the scanner that already existed (`tests/Support/OrderWriterScanner`), `writersIn()` for a file that
makes the row and `callersIn()` for one that asks the shared creator -- which also follows the declared TYPE, where
`orderRepo->add(` matched one property name.

**The two censuses answer different questions on purpose, which is why the fix was not simply to use the other one.**
`OrderRepository::add()` makes the row for both panel tills, so a census of what MAKES rows names that file and not
theirs; this register asks which SALE recorded its market, and that belongs to the call site that knows what sale it is.
The repository is excluded and the tills are the entries, and that exclusion is now a test of its own instead of an
accident of a pattern list. On this tree both censuses agree on the same five files.

The card under it (`axis-d`:27, **MET**) also carried stale figures -- 6 tests / 13 assertions and "TEETH 3 of 3" were
its state before round 12 added the sale-rule half. Corrected in `ebeb4d91`, and the row stays MET: the criterion
asserts the five paths each get a storefront or an explicit exemption and all five do; what the guard adds is that the
claim stays true as the code changes, and that is where the hole was.

### A rule that cost two wrong measurements

**A mutation whose restore is `git checkout --` is only valid once the thing being mutated is committed.** Three
mutations of uncommitted work discarded the FIX along with the mutation, so two of them reported two reds and neither
measured what it meant to. Re-run against file snapshots they separated cleanly: one red each, in the right case. The
tell was a mutation in one file reddening a case that file cannot reach.

### Where the transaction-row export work stands

`axis-d`:142 names three export documents whose rows are TRANSACTION rows and which still printed every figure through
the session currency. All three are now on the per-cell `orderMoney(order, amount)` helper PR 153 built -- nineteen
cells across them -- with the before and after measured through the real routes:

| Document | Before | After |
|---|---|---|
| `order-transaction-report-export` (admin) | `112.50SAR, 0.00SAR, 937.50SAR` | `30.000KD, 0.000KD, 250.00AED, 0.00AED` |
| the same, the seller's own panel | `112.50SAR, 0.00SAR` | `30.000KD, 0.000KD` |
| `expense-transaction-report-export` | `18.75SAR` | `5.000KD` |
| `refund-transaction-report` | `112.50SAR` | `30.000KD` |

**What needed building was the ROW and not the printing.** The expense document's rows are orders; the refund document's
rows carry their own `currency_code` and `currency_rate`, so it reads the ROW and not its order, which is right for a
refund of an order whose record is later changed and is driven as such. The settlement document's rows knew nothing, and
there are TWO of them: the admin path hands the template a flat array from `TransactionReportService`, the vendor path
hands it the `OrderTransaction` records themselves. Both now carry the two columns, copied from the order already on the
relation at no extra query.

**A live HTTP 500 found by driving the refund route for the first time, recorded and NOT fixed.** Both of
`RefundTransactionController`'s reads call `getListWhere(dataLimit: getWebConfig(WebConfigKey::PAGINATION_LIMIT))` into
a parameter declared `int|string`, so an installation whose `pagination_limit` row is missing or empty gets
`Argument #5 ($dataLimit) must be of type string|int, null given` on both the list and the export. The dump has the row,
which is why nobody has met it; it is the same shape as the `getCurrencyCode()` fault that made the customer invoice a
500 until round 11. What an unset limit should mean is somebody's decision, so the fixture writes the row the dump has.

**Six mutations, each discriminating**, and a Saudi dormancy case of its own: an order recording no currency is printed
by all three documents exactly as before. 31 tests / 172 assertions in the class. **The wider suite run and the CI read
of this work were still outstanding when this section was written** -- do not cite it as proven until both are in.

### What to pick up first

1. `Storefront tests, MySQL 8` of run 724 settles **M2-14** and **F-12**. `axis-f`:269's remaining "ONE DESIGN FACT" is
   declared on the card as scope and not a gap, and the card says in terms that the clause flips on the CI read alone.
2. The transaction-row export work above needs its own comprehensive run read before anything is claimed of it there.
3. `delivery-man-order-history` is the one remaining export whose rows really are order money. The two EARNING reports
   are a harder, different question -- they aggregate over a period, so there is no single currency to put in force and
   they need the per-currency blocks the order report PDF got. `customer-transactions` is a wallet ledger and so is
   E-01's reserved question, not this one.

---

## 18. The batch after section 17: the last two CI-read rows raised, the matrix bound back down, and three mistakes of mine worth more than the fixes

**This is the last section written. Pushed state: `origin/gcc/r13-tracker` and `origin/gcc/r13-integration` are both at
`5f0165b0`, PR #171 (draft), and CI run 725 was launched on that SHA with nothing in flight to cancel.**

### The two rows

| Row | What its card demanded | The read |
| --- | --- | --- |
| M2-14 (`axis-m`:802) | a CI run reading the 103 tests on both engines | `Storefront tests`, run 724 |
| F-12 (`axis-f`:269) | a CI run reading the 8 tests on both engines | the same group, the same run |

Run 724 ([47187616928](https://github.com/fullstackfull/lavkoo/actions/runs/47187616928), head `cd94fac8`): MySQL 8 job
144544056805 and MariaDB 11.4.2 job 144544057590, **7,432 tests / 63,308 assertions, 18 skipped each**, both success,
both skip lists read in full and neither naming either class. The local SQLite run of the same four-directory selection
returned the same 7,432, which is the group-contains-the-directory proof doubled. **MET 1,524 -> 1,526 of 1,759 (87%);
CODED 140 -> 138; MISSING unchanged at 95.**

F-12's card also now records that its one design fact is SCOPE and not a clause: the page head writes variables for four
of the 23 tokens and none for the branding group, and whether the website should consume more of them is an owner's
design question no test can decide.

### The matrix bound came down on schedule

Round 13 raised `tests-mysql` to 140/150 as a belt beside the fsync tuning and wrote its own removal condition: two runs
under 110. Both are in -- 76m07s (run 723) and 86m34s (run 724) -- so it is **6600/120** again, recorded as
`MEASURED_IN_RUN_724` in `CiNoJobIsCancelledByItsOwnCeilingTest`. The honest reading is written at the bound: the two
measurements are 14% apart on the same tuned engine and the group grew 32 tests between them, so roughly 23 minutes of
head-room remain. **If it goes over again, split the group; do not raise it twice** -- the fsync gain is already taken,
and the cut that costs nothing is `tests/Feature/Storefront` in one matrix group and the other three directories in
another. The strict-mode job KEEPS 140/150: run 724 is only its first reading there.

### The money work

The three transaction-row export documents print each row in its own currency now, measured through the real routes
before and after: `112.50SAR 0.00SAR 937.50SAR` -> `30.000KD 0.000KD 250.00AED 0.00AED`, the seller's copy `112.50SAR
0.00SAR` -> `30.000KD 0.000KD`, the expense document `18.75SAR` -> `5.000KD`, the refund document `112.50SAR` ->
`30.000KD`. D1-06 STAYS CODED and its card says the CI read of this work was outstanding when it was written.

### Three mistakes, and why they are the useful part of this section

1. **`refund_transactions` put into `tests/Support/BuildsApiAddressSchema` turned 180 tests red.** Its own 31 cases
   stayed green. `RefundTables`, `BuildsStaffOrderWorld` and `DrivesTheAdminRefund` each create that table with a plain
   `Schema::create`, which throws once something else has made it. **A table added to a shared harness is an addition to
   every world that harness builds.** The fix was to stop building it: `BuildsOrderMoneyRowCurrency::createRefundWorld()`
   plus `runOrderMoneyRowCurrencyMigration()` is the world already built for this same criterion, every creation guarded.
2. **The first two regressions hid their own evidence**, because the command ended in `| tail -5`: the summary survived
   and the failure list PHPUnit prints before it did not. Two runs were spent before the errors were ever seen. **Do not
   pipe a diagnostic run through `tail`.**
3. **A register guard caught me, which is the only proof such a guard is load-bearing.**
   `OrderStorefrontSnapshotTest::test_this_service_is_the_only_place_in_the_application_that_names_the_rate_column`
   failed because my two new readers of `orders.currency_rate` were not written down in it. Its docblock now says they
   were added because the test failed and not because anyone remembered.

Also fixed: the settlement export case asserted a row ORDER nothing guarantees (`latest('created_at')`, both fixture
sales in the same second), which passed alone and failed in the suite with the orders swapped. It is
`assertEqualsCanonicalizing` now -- which figures, not what order -- and the mutation still reddens exactly that one case.

Regression after the fixes: **6,324 tests / 32,620 assertions, 0 failures, 0 errors, 4 skipped**, all four skips read and
every one an engine-capability skip.

### What to pick up first

1. **Read CI run 725** on `5f0165b0`. It is the first run covering the export work, the restored matrix bound and the two
   fixes. Read every job to the end and every skip list in full. If `Storefront tests, MySQL 8` comes back near 110
   minutes, the answer is the group split named above and not another raise.
2. **`delivery-man-order-history.blade.php:61`** -- `$item?->deliveryman_charge` inside `@foreach ($data['orders'])`, the
   last file-export document whose rows really are per-order money, and D1-06 names courier cash explicitly. Same
   `orderMoney()` fix; check first whether the row the controller hands the loop carries `currency_code`/`currency_rate`,
   because the settlement document needed both of its paths given them. Lines 25, 27 and 29 of that file are wallet
   aggregates and are NOT part of it.
3. **The two earning reports** (`admin-earning-report` 8 cells, `vendor-earning-report` 8) aggregate over a period, so
   `orderMoney` is the wrong tool. `app/Services/Reports/OrderReportTotals.php` already computes per-currency totals, and
   `PlatformSalesCombination`, `SellerRevenueCurrency` and `SellerLedgerStatementService` are the neighbours that already
   answer "totals of a period across currencies". Read those and reuse. One scope question needs settling first: whether
   a period mixing markets prints one block per currency or refuses to total at all.
4. **`customer-transactions` is E-01's reserved question**, not this work's: a wallet ledger's unit is the owner's.
5. **The three owner items are unchanged and none is code**: E-01 (`users.wallet_balance` authority), the terminal-command
   switch staying OFF, `sent_at` on the abandoned-cart ledger. Items 18 and 19 of section 16 also still stand --
   MyFatoorah declaring only `KWD`/`SAR`, and the two messages carried by no map entry.
