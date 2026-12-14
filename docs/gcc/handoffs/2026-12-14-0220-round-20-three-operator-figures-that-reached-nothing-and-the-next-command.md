# Handoff — three operator figures that reached nothing, and the next command

Written 2026-12-14, succeeding `2026-12-14-0120-round-20-the-route-nobody-asked-about-and-the-next-command.md`, which
is kept as the record of its own moment. Every push on this branch was read back from GitHub before it was called done,
and none used `--force`, a reset or a history rewrite.

## 1. The last pushed commit, confirmed from GitHub

```
gh api repos/fullstackfull/lavkoo/git/ref/heads/claude/r20-the-stock-census-main-went-red-on-179717513021789 --jq '.object.sha'
```

**`91cccf9b6921581e72431249a19bba21bf552251`**, read back after the push and equal to the local `HEAD`. The four
commits of this stretch, each pushed and each read back the same way:

| sha | files, +/− | what it was |
|---|---|---|
| `618b7f3c` | 5, +334 −97 | the migration register's verification column counted words in sentences |
| `cefbd5c0` | 10, +551 −22 | the operator's API ceiling reached no route, and its one bucket was everyone's |
| `41692031` | 5, +413 −2 | a payout holding period an operator can set, and nothing that held |
| `91cccf9b` | 6, +391 −6 | the operations centre's default was "show them", and it had escaped twice |

**40 commits ahead of `origin/main`.** Draft pull request **229** (base `main`), subscribed for its events.

## 2. What this stretch added

### `cefbd5c0` — the API rate limit an operator sets now reaches the door, and the door is keyed

`api_requests_per_minute` (60..100,000, default 3,000) was read by one limiter named `global`, and **no route, group or
module declared it**: the `api` middleware group carried the literal `throttle:3000,1`. Worse, that limiter had no
`->by()` at all, so had anything ever declared it, one client could have shut the API for every other client. The group
now declares `throttle:api-requests`, and the limiter is keyed by Laravel's own partition written out
(`$request->user()?->getAuthIdentifier() ?? $request->route()?->getDomain() . '|' . $request->ip()`), so a platform on
the default sees no change and an operator who lowers the figure now changes something. One consequence was found
before it shipped: `AuthResolver::rateLimit()` reported a NAMED limiter with `requests => null`, which two readers skip,
so the switch would have emptied the developer portal's rate-limit section and dropped every 429 from the OpenAPI
document. A named limiter is now asked for its figure. Driven in
`tests/Feature/Security/TheApiCeilingIsTheOperatorsFigureTest` (7 cases), with a census in both directions: no limiter
is registered that nothing declares, and no route declares a limiter nothing registers.

### `41692031` — a payout holding period an operator can set, and nothing that held

`payout_holding_days` (int, 0..180, default 0, "a floor on top of the category return window") was named by **no file
outside the policy registry at all** — not a service, not a command, not a view. An operator could promise their
sellers a fourteen-day hold on the finance tab, save it, read it back, and every earning still matured on the
category's return window alone. `vendor_ledger_entries.available_at` is written at exactly two call sites, the earning
and its commission, both in `OrderManager::addOrderDetailsData` and sharing one timestamp on purpose; that expression
is now `max(0, $returnWindowDays, $holdingDays)` — a floor, not a replacement, because a marketplace cannot promise to
pay before the window in which the customer may still send the goods back. Default 0 leaves every platform as it was.
Driven in `tests/Feature/Marketplace/CommissionAndLedgerPerSubOrderLineTest` with two figures, 30 and 5. **And the
family is guarded**: `tests/Unit/Architecture/EveryPolicyTheRegistryOffersIsAppliedByTheApplicationTest` measures all
73 registry keys against the code that names them, stripping comments with `token_get_all()` — its first draft counted
the docblock above the fix and so stayed green on the very defect it was written for.

### `91cccf9b` — the operations centre's default was "show them"

`MonitoringPermissionService::capabilityForTab()` is the one gate on the monitoring area, and it ended in
`default => self::VIEW` while `monitoring_view` is implied by the coarse `system_settings` module. **34 tabs, 14 on that
default.** Three were misclassified by the map's own rules and moved: `application` and `timeline` to
`monitoring_infrastructure`, `integrations` to `monitoring_errors` (the outbound twin of `apis`). Only the first two
change who reads what, because `monitoring_errors` is implied by the module and `monitoring_infrastructure` is not. The
silent default is gone from this map and from `AnalyticsPermissionService::capabilityForSection()` (17 sections, 14 on
its default, none misclassified): every tab and section is named, and an unnamed one answers a sentinel that is **not in
`all()`**, so it cannot be granted and a new tab fails CLOSED. Driven in
`tests/Feature/Security/TheOperationsCentreClassifiesEveryTabItOffersTest` (12 cases).

### `618b7f3c` — the register's verification column counted words in sentences

`build_migration_register.php` credited any file that mentioned a column name as a word: `orders` matched
`order_details`, `reorder` and `OrdersTest`. 658 files were credited with verifying `widen_orders_transaction_ref`; the
honest figure is 527. A name now counts as a whole identifier, with one deliberate exception — a file that requires
the migration itself verifies what it made, which is how nine new tables are reached.

## 3. Last test results

All local, on SQLite + PHP 8.3.6, each run to completion rather than stopped:

| run | result |
|---|---|
| `tests/Feature/Security` (for `cefbd5c0`) | **4,906 tests / 19,534 assertions / 0 failures / 17 skipped / 12:09** |
| the eleven throttle-naming files, each alone | **196 / 2,576 / 0 failures** |
| the eight order-and-money directories (for `41692031`) | **2,044 / 51,187 / 0 failures / 1 skipped** |
| the five net directories (for `91cccf9b`) | **6,147 / 99,661 / 1 failure / 18 skipped** |
| `tests/Unit`, last, over the final documents | **3,483 / 833,417 / 0 failures / 151 skipped** |
| `tests/Unit/Ci` + the new class, after the register was regenerated | **426 / 77,202 / 0 failures** |

The one failure was this change's own paperwork: `MigrationRegisterIsCompleteTest` reported the register had drifted by
one number (527 → 528, because `MonitoringNavigation` has a tab called `orders` and the new test file therefore joins
that reachability count). `php docs/gcc/tools/build_migration_register.php` is the fix and that one line is the whole
diff.

**Gates, run against each commit after it was made** (they are revision-based, so the commit comes first):
`leak-guard --base=origin/main` EXIT=0, `arabic-review-guard --base=origin/main` EXIT=0,
`language-files-unchanged` EXIT=0 (working tree, run with no phpunit live), `documentation-only-change` prints `false`.
`php docs/gcc/tools/check_citations.php`: **unresolved: 0 of 9263 followed**.

## 4. What is still open

- **No completed green CI run is cited for this branch yet.** Run **49186517683** (`pull_request`, head `412414e7`)
  reached **56 success / 1 failure / 2 skipped** before the push cancelled its last six jobs; its one failure is the
  known `Deployment overlay (artifact, deploys nothing)`, and its completed jobs stay citable because citations are
  read per job. Run **49193607120** (`workflow_dispatch`, head `41692031`) is the live one: it sits in group
  `ci-refs/heads/<branch>` with `cancel-in-progress` false, so it survives pushes — read again as this was written,
  after two pushes, it stood at **15 success / 19 in progress / 26 queued / 5 skipped** of 65 jobs. `91cccf9b` has no
  run of its own yet.
- Because of that, `docs/gcc/cited-ci-ids.json` has not been re-collected and `IDS_COLLECTED` in
  `tests/Unit/Ci/EveryCiIdTheTrackerCitesIsRealAndGreenTest.php` still reads 328. The K-09 rows that wait only on a run
  still wait.
- `tests/Unit/Architecture/TheSellerApiNarrowsEveryProductReadToTheGrantedMarketsTest` holds four remaining ratchet
  names, each documented as a question of meaning rather than a missing bound.
- The finer capability services of the admin panel are under **no criterion of any axis** — G-01's rows are about the
  coarse `module:` gate. `91cccf9b`'s note says so on G-01's own next-task line.
- G0 is open; nothing in this stretch is merged, deployed or released.

## 5. The next command

```
gh api repos/fullstackfull/lavkoo/actions/runs/49193607120/jobs?per_page=100 --jq '[.jobs[] | .conclusion // .status] | group_by(.) | map("\(.[0]): \(length)") | .[]'
```

When that run completes, read it job by job, then
`php docs/gcc/tools/collect_cited_ci_ids.php --since=docs/gcc/cited-ci-ids.json`, raise `IDS_COLLECTED`, and flip the
rows that wait only on a run. Then dispatch a fresh run for `91cccf9b` (or whatever the head is by then), since a
dispatch run is the only kind here that survives the next push:

```
gh api -X POST repos/fullstackfull/lavkoo/actions/workflows/ci.yml/dispatches \
  -f ref=claude/r20-the-stock-census-main-went-red-on-179717513021789
```
