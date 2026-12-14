# Handoff -- round 20, second pass: a gateway rule stays in the market it governs

**Written:** 2026-12-14 05:27 UTC (round 20, second pass)
**Repository:** `fullstackfull/lavkoo`
**Branch:** `claude/r20-the-stock-census-main-went-red-on-179717513021789`
**Pull request:** [229](https://github.com/fullstackfull/lavkoo/pull/229), draft, base `main`
**Remote HEAD when this was written:** `b87077d05cd921feb2d51894c567761c377a683c` (read back from GitHub with `gh api repos/fullstackfull/lavkoo/git/ref/heads/claude/r20-the-stock-census-main-went-red-on-179717513021789 --jq '.object.sha'`, equal to local HEAD, 47 commits ahead of `origin/main`, working tree clean)
**`main`:** `47b612a9` (round 19, PR 228, merged 2026-12-13). Nothing is deployed; the pilot server runs `698aa1e` of 2026-11-06 and G0 is open.

## What this pass did

Card #280 -- "A rule that hides another market's payment gateways is written by id, in a screen no
registry or census names" -- in one commit, `b87077d0` ("A gateway rule stays in the market it
governs, and two screens stay out on purpose", 12 files, +608 -20).

The gap. `admin/marketplace/payment-routing` writes `payment_routing_rules`, whose `storefront`
column names the market a rule governs. The screen carried **no** staff-country scope: an employee
restricted to Kuwait could read, rewrite and delete Saudi Arabia's routing rules, which decide which
payment gateways a shopper is offered. The screen was in no registry and in neither route survey, so
nothing measured its absence either.

What now holds, five teeth, each measured red when removed:

1. `PaymentRoutingController` registers `ScopeMarketplaceToStaffCountries` in its constructor.
2. `StaffMarketplaceRoutes` holds a rule for each of its four actions -- `index` is `list`, `store`
   is `payment_routing.posted`, `update` is `payment_routing.route:id` **and** `payment_routing.posted`
   (so a rule cannot be moved from one market into another, nor out by naming none), `destroy` is
   `payment_routing.route:id`.
3. `partIsCovered()` answers a `payment_routing.*` part by reading the market from the row itself
   (`DB::table('payment_routing_rules')->where('id', ...)->value('storefront')`) or from the posted
   `storefront`, and refuses when that market is not the employee's: `$market !== null &&
   $scope->allows(country: $market)`. A rule whose market cannot be read refuses; an unknown id is
   answered exactly as another market's rule, so the screen is not an id oracle.
4. `PaymentRoutingRule` carries a new global scope, `StaffCountryPaymentRoutingScope`, so the LIST is
   narrowed in SQL rather than in the view.
5. `index` offers the markets the employee holds, not every configured one:
   `$this->scope->narrow(StorefrontResolver::fromConfig()->configuredCountries())`.

The new scope is deliberately **not** `StaffCountryMarketRowScope`, and its docblock says why: in that
scope an unmarked row belongs to the DEFAULT storefront, so it is hidden from everyone else; here an
unmarked rule governs **every** market, so it must be SHOWN to every employee -- and still not be
writable by one, which is what the registry rules above enforce. The gate is half-closed on purpose.
It is an Eloquent scope rather than a `where` in the controller so that Laravel's parenthesising
cannot let another market's rule through an `or`.

`StorefrontMarketRows` gained `tableHasAMarketColumnNamed(table:, column:)`, the generalisation of its
own private `tableCarriesAMarket()`, which now delegates to it; the new scope asks it whether
`payment_routing_rules.storefront` is there at all, so the code stays dormant before the migration.

Two screens were looked at and deliberately left OUT, which is a decision and not an omission, and both
are now recorded in `docs/gcc/GCC-14C-STAFF-COUNTRY-SCOPES.md` under "Open owner decisions" (items 18
and 19) with a test method that checks the record:

- **The exchange rates** (`ExchangeRateController`, `currencies`). A rate is one number per currency for
  the whole platform; narrowing it per country would mean one employee's rate differing from another's
  for the same currency, which is not a scope question but a pricing-authority question. It stays with
  the permission, not the country. `POST admin/marketplace/exchange-rates/bulk-update` is named so the
  next reader knows exactly which action was weighed.
- **The address catalogue** (`AddressRegionController`). `address_regions.country_code` is a
  DESTINATION, not a market: it says where a parcel may go, not which shop front sells it. Editing the
  shared catalogue is the owner's, and it needs a permission, not a country.

The tracker's slice-5 MET criterion
(`docs/gcc/tracker/axis-g-admin-panel-and-staff-permissions.md`) gained a dated note: a THIRTEENTH
screen came inside the regime and the mark stays MET. The registry now holds 13 controllers and **64**
actions (was 60); `StaffScopeDocTest` and `StaffProductRouteInventoryTest` were moved with it, the
latter's rule-vocabulary pattern gaining `payment_routing` in both alternations and the controller
being added to `SCOPED_BUT_IN_NEITHER_SURVEY` beside `PayoutController`.

## What was run, and what it proved

| Command | Result |
| --- | --- |
| `phpunit tests/Feature/StaffScope/APaymentRoutingRuleStaysInTheMarketItGovernsTest.php` | **10 tests / 71 assertions, 0 failures** (SQLite, PHP 8.3) |
| the same file, `-c phpunit.mysql.xml`, `DB_STRICT_TESTS=1`, db `pharmacy_testing_pr` | **10 tests / 71 assertions, 0 failures** (MariaDB 10.11.14) |
| `phpunit tests/Feature/StaffScope tests/Unit/Marketplace` | **873 tests / 21,541 assertions, 0 failures, 12 skipped** (4m 02s) |
| `phpunit tests/Feature/Payments tests/Unit/Payments tests/Unit/Architecture` | **1,140 tests / 6,034 assertions, 0 failures, 150 skipped** (1m 58s) -- the new global scope leaves the checkout and storefront paths untouched |
| `phpunit tests/Unit/Ci` | **420 tests / 77,206 assertions, 0 failures** after regenerating the migration register |
| `php docs/gcc/tools/build_migration_register.php` | `docs/gcc/MIGRATION_REGISTER.md: 191 lines`, four honest count moves |
| `php -l` on every changed PHP file | clean |
| `php scripts/ci/leak-guard.php --base=origin/main` | EXIT 0 -- "nothing that looks like a secret or personal data was added" |
| `php scripts/ci/arabic-review-guard.php --base=origin/main` | EXIT 0 -- "every Arabic line this change adds is on the reader's list" |
| `php scripts/ci/documentation-only-change.php --base=origin/main` | prints `false` |

The five teeth, each mutation measured red and each file then restored byte-identical
(`md5sum -c` all OK):

| Mutation | Red |
| --- | --- |
| the controller stops registering the middleware | 7 failures |
| `update` judged by `payment_routing.route:id` alone | 2 failures |
| the model's `addGlobalScope` removed | 1 failure |
| the form offers every configured market | 1 failure |
| `$market !== null && $scope->allows(...)` flipped to `$market === null \|\| ...` | 3 failures |

The resolver assertion is worth naming, because a first draft of it was wrong. A routing rule's
`storefront` is the SHOP it governs; its `country` is the parcel's DESTINATION. A rule naming a shop
matches no shop-less caller (`PaymentRoutingRule::storefrontMatches()`), so the checkout resolver,
called with no storefront being served, is not narrowed by any of this:
`assertSame(['tap', 'paytabs'], app(PaymentRoutingService::class)->resolve(['paytabs', 'tap'], 0.0, 'KW'))`
plus the three rule ids is what proves the table was not narrowed under it.

## What is NOT done

- **The fourth gate, `php scripts/ci/language-files-unchanged.php`, has not been run against this
  commit.** It takes no `--base` and scans the WORKING TREE, so it cannot run while a phpunit run is
  live, and the 22-directory local net named by `docs/gcc/tools/which_tests_name.php` was still running
  when this was written. `git status --porcelain` was 0 at commit time, which is stricter evidence over
  the same ground, but the gate itself is still owed.
- **The 22-directory net's own result has not been read.** It covers
  `tests/Feature/{Address,Cart,Catalog,Concurrency,Currency,Fulfillment,Localization,Loyalty,Marketing,Payments,PlatformAdmin,Queue,Reports,SalesChannels,Security,StaffScope,Storefront,Theme,Wallet}`
  and `tests/Unit/{Architecture,Ci,Storefront}`. Anything it finds is this card's to fix.
- **CI has not judged `b87077d0`.** The one red check on PR 229 is `Deployment overlay (artifact,
  deploys nothing)`, failing at the step "Build the overlay from what the server runs to this pull
  request" -- the known by-design baseline backlog, answered on the PR by comment 7676025028
  (2026-12-13) and not this branch's to fix. Confirmed again on heads `fc72e991`, `eec99f39` and
  `b87077d0` (job 151416716746).
- **Card #282 is open**: `TheHubAndStatusDescribeTodayTest` cannot see a merge. Both documents every
  session reads first should name the newest `main` head that `docs/gcc/EXECUTION_STATE.md` itself
  records, found mechanically and network-free; how that head is found has to be settled first (a
  declared machine-readable line is the candidate). `COLLABORATION.md` and `DECISIONS.md` want the same
  check.
- Round 20's second pass is not yet recorded in `docs/gcc/EXECUTION_STATE.md`.

## The first executable next step

Once `pgrep -c -f "vendor/bin/phpunit"` answers nothing, read the net's `Tests:` line and then run the
gate this pass still owes:

```bash
cd /home/user/lavkoo && php scripts/ci/language-files-unchanged.php; echo "EXIT $?"
```

Fix whatever the net reports, then take card #282: decide how `main`'s newest head is named
machine-readably in `docs/gcc/EXECUTION_STATE.md`, and teach
`tests/Unit/Ci/TheHubAndStatusDescribeTodayTest.php` to read it, so a merge can no longer leave
`docs/gcc/STATUS.md` and `docs/gcc/README.md` naming a head two commits old.
