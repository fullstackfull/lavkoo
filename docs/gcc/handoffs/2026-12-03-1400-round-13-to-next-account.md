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
