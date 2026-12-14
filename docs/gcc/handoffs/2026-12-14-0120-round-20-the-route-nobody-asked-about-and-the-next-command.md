# Handoff — the read with no principal, the census that could not see it, and the next command

Written 2026-12-14. Every push made on this branch was read back from GitHub before it was called done, and none used
`--force`, a reset or a history rewrite.

## 1. The last pushed commit, confirmed from GitHub

```
gh api repos/fullstackfull/lavkoo/git/ref/heads/claude/r20-the-stock-census-main-went-red-on-179717513021789 --jq '.object.sha'
```

**`bd49746b`** — the registration throttle. The ones before it in this stretch, each pushed and each read back the same
way:

| sha | what it was |
|---|---|
| `75c4f46c` | the credential-less census: nine routes counted nowhere, now partitioned |
| `5e045c26` | the wide verification run's figure, put where the commit before it said it would go |
| `ee6a5ef8` | the deployment overlay's named reason, read from the job rather than inferred |
| `eb734e04` | the signed barcode sheet is read in the markets its shop is granted (K-09) |
| `e063b105` | the fourth shard finished green, so its id is cited and the record holds 328 |
| `8b95e37b` | card 251's MET flip: the silent-column-read verdict measured over the whole suite |

35 commits ahead of `origin/main`. Draft PR **229** (base `main`), subscribed for its events.

## 2. What this stretch added

### `eb734e04` — the signed barcode sheet is bound to its shop's own grant (K-09, ratchet 5 → 4)

`ProductBarcodeSheetController::show` was the last of the five names on the market-bound ratchet that was a missing bound
rather than a question about what a figure means. Its route carries `signed:relative` alone
(`routes/rest_api/v3/seller.php:92`), deliberately outside both `seller_api_auth` and `seller_market`, because the app
answers the seller a bare link that the phone's browser opens with no token — so `SellerMarketScope::boundGrant()` reads
null there and `narrowQuery()` returned the query untouched.

The narrowing had to be a new shape: `SellerMarketScope::narrowQueryToTheShopGrant(Builder, int|string $sellerId, string
$column)`, with `grantOfShop()` behind it reading the SHOP's own grant rows by the id the signature names, applying the
same two branches as `grantInForce()`. Both narrowings now turn a grant into a clause through one private
`keepTheMarketsOf()`, so they cannot disagree about what `[]` means or what a table without the market column does.

It can only ever narrow: a staff member is held to their own rows and never past the shop's, so reading the shop's grant
keeps what the minting surface already allowed. Two holes close — the ten-minute window between minting a link and
narrowing a grant, and the LEGACY mint (`api/v2/seller`'s `barcode_generate` reads by the shop clause alone, and that
directory may name no market at all), which is why the driven case mints the link the way the legacy app mints it,
straight from `ProductBarcodeSheetService::getLink()`.

### `75c4f46c` — the route no census asked about, because it had no credential to ask for (K-09.2)

How did a product read of the seller API go through the whole market-bound programme with no census naming it? Because
both cases of `SellerMarketGateCoversTheWholeSellerApiTest` ask whether a route carries the market gate only of routes
that carry the TOKEN gate — the market gate reads the principal the token gate puts on the request — so each opens with
the same `continue`, and so did the count. A route with NEITHER gate fell through all three.

Measured by running a new case with an empty list and reading the failure: **nine routes reach `api/v3/seller` with no
seller credential at all.** Seven doors inside `throttle:auth`, the registration door, and the signed sheet.
`WITHOUT_A_SELLER_CREDENTIAL` names all nine with what authorises each in a credential's place, and
`test_every_route_of_this_api_is_counted_by_one_of_the_three_lists` states the partition that makes "counted nowhere"
unreachable:

```
265 routes  =  236 inside the market gate  +  20 named exceptions  +  9 with no credential
```

It had to be measured by running a case: `php artisan route:list` cannot run in this container (`AppServiceProvider`
reads settings from the database at boot — `SQLSTATE[HY000] [2002] Connection refused`, and with the testing env `no
such table: business_settings`), and a hand-rolled parser of the route file gave a WRONG answer, never popping
`Route::group` from its stack, so the one route outside every group was not reported.

### `bd49746b` — the door that creates a shop had no barrier, on both API versions

Writing down what authorises each of those nine is how this was found. `POST api/v3/seller/registration` and `POST
api/v2/seller/registration` each sat in a registration group declaring no middleware at all, one line below the group
whose own comment in the same file calls itself a brute-force target — so creating seller accounts was paced only by the
`api` group's `throttle:3000,1` flood ceiling. Every other account-creation door is throttled: the WEBSITE's seller
registration is nested inside the `vendor/auth` group that carries `throttle:auth`, and the customer's three
registration routes sit inside it on api/v1 under a comment calling the API ceiling "effectively none".

Both now carry `throttle:auth`: the operator's own figure (`auth_attempts_per_minute`, three a minute per source address
by default, 1 to 600). Nothing else touched — same handlers, validators and gates, and a seller registering once sees no
difference.

## 3. Last test results

| what | result |
|---|---|
| `tests/Feature/Security` + `Catalog` + `StaffScope` + `tests/Unit/Ci` (on the sheet's bound) | **7,157 tests / 120,503 assertions / 0 failures / 31 skipped / 22:47.289** |
| `tests/Unit/Marketplace` + `Unit/Architecture` + `Feature/Marketplace` + `Feature/SellerV3` | 929 / 3,650 / 0 failures / 150 skipped / 01:24.826 |
| `tests/Unit/Ci` (after each document edit) | 413 / 76,783 / 0 failures |
| the census class after the new half | 11 / 11 / 0 failures / 3 skipped (the VAT cases need a real engine) |
| the net's named files for the census change | 430 / 76,810 / 0 failures |
| `SellerRegistrationGatesTest` with the two throttle cases | 20 / 43 / 0 failures / 4 skipped |
| the net's named files for the throttle change | 207 / 4,718 / 0 failures |
| citation checker | `unresolved: 0 of 9263 followed` |
| the four gates on every commit | leak-guard, arabic-review-guard, language-files-unchanged (exit 0), documentation-only `false` |

Mutations, each applied alone with the source restored byte-identical after and the class re-run green:

- the sheet's bound reverted to the plain `Product::ofSeller(...)` read → `Expected response status code [404] but
  received 200`; swapped for the request-bound `narrowQuery()` → the same 200, which measures that the shop-grant read
  is what does the work;
- an ungated route added to the v3 file → the new census case named
  `GET|HEAD api/v3/seller/products/barcode/mutation-probe` and the partition failed 265 against 266;
- `seller_api_auth` added to the sheet's own route → the two lists failed in OPPOSITE directions, which measures that
  they are complementary;
- the throttle off the v3 group → the `api v3` case alone failed; off the v2 group → the `api v2` case alone. The
  website's case passed in both, which is the control doing its job.

## 4. What is still open

- **CI has not reported on this head.** Every `pull_request` run on this branch was cancelled by the next push (the
  workflow sets `cancel-in-progress: ${{ github.event_name == 'pull_request' }}`); a `workflow_dispatch` run that has
  STARTED survives them — 49173047884 on `59381c2b` has been in progress through a dozen pushes. Dispatch
  **49185590781** is queued on `75c4f46c`. Rule, measured twice: dispatch once, on the tip, and do not dispatch again
  until it has started, because a QUEUED dispatch is dropped when a newer run on the same ref arrives.
- **The deployment overlay stays red and is not this branch's.** Five heads have now reported it. The job's own words:
  `build-overlay: this release cannot be deployed as an overlay: - app/Traits/ErrorLogsTrait.php is deleted by the
  release`. That file is absent on `origin/main` AND on this branch, deleted by `b66ce0c1`, which
  `git merge-base --is-ancestor` confirms is already on `main`; `git diff --diff-filter=D --name-only origin/main...HEAD
  | wc -l` is 0. So the builder compares the release against the deployed baseline, not against `main` — the
  already-commented deployment-phase category. PR 229 carries that comment; later heads are not commented on again.
- **Two cards measured off the route table and NOT taken**, because neither was the card in hand and both change what a
  request is answered: #274, the operator policy `api_requests_per_minute` feeds the `global` limiter and
  `throttle:global` is declared by no route (the only hit is a comment), while the `api` group hardcodes
  `throttle:3000,1` — so the operator's number moves nothing, and its limiter has no `->by()`, which would make it one
  bucket for the whole platform while its label says `per_client`. And #276, the migration register's "N test files"
  column counts any test file that MENTIONS a column name: one migration claims 727 of the 1,885 test files in the tree.
- **The ratchet is four**, and all four are open by measurement rather than by a missing bound: two figures per shop
  (`SellerController::shop_info`, `SellerFinanceControlController::pricingPolicy`) and two name lookups over the shop's
  own rows (`SellerReturnController::productNames`, `SellerAnalyticsController::withProductNames`).

## 5. The next command

Read the dispatched run, which is the only thing standing between this branch and a merge-ready verdict:

```
gh api repos/fullstackfull/lavkoo/actions/runs/49185590781 --jq '{status,conclusion,head_sha:.head_sha[0:8]}'
```

If it is still `pending`, do NOT dispatch another: a queued dispatch is dropped by the next run on the ref. If it has
started, push freely — a started dispatch survives. When its four SQLite shards and the engine jobs report, cite the
job ids in `docs/gcc/cited-ci-ids.json` (re-collect with `php docs/gcc/tools/collect_cited_ci_ids.php
--since=docs/gcc/cited-ci-ids.json`, then raise `IDS_COLLECTED` in
`tests/Unit/Ci/EveryCiIdTheTrackerCitesIsRealAndGreenTest.php`) and flip the K-09 rows that wait only on a run.
