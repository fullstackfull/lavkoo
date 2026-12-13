# Handoff — the review and clearance surfaces bound, a killed run put right, and the next command

Written 2026-12-13, after four commits on this branch, each pushed and each read back from GitHub.

## 1. The last pushed commit, confirmed from GitHub

| | |
|---|---|
| Branch | `claude/r20-the-stock-census-main-went-red-on-179717513021789` |
| Head | `b16dce8e1110626ef5fdd053fb89fee3244b8e78` |
| Confirmed | `gh api repos/fullstackfull/lavkoo/git/ref/heads/claude/r20-the-stock-census-main-went-red-on-179717513021789` answered the same sha as `git rev-parse HEAD` |
| Pull request | [229](https://github.com/fullstackfull/lavkoo/pull/229), draft, base `main`, subscribed |
| `main` | `47b612a9dcddc11775d8a6556786fd30a57a8797` — the merge of pull request 228 |

The heads of this branch so far, oldest first: `d99ce014`, `ad32cb1b`, `1e2c1339`, `36cad0ce`, `e27bc9fb`, `361b3244`, `5a427f23`, `5efddbe6`, `b16dce8e`. No force-push and no reset: `git merge-base --is-ancestor d99ce014 HEAD` answers yes, and `d99ce014` is the branch's first commit, cut from the merged `main`. (A `git log -6` reading once made `d99ce014` look orphaned — the limit had truncated the oldest of seven commits. Nothing was rewritten.)

## 2. What this stretch finished

**The shop's three review endpoints answered every market's reviews (K-09)** — commit `361b3244`. `SellerController::shop_product_reviews`, `::shop_product_reviews_status` and `::shopProductReviewReply` reached a review through `Product::ofSeller()` — the shop clause — so a token granted Saudi alone read, approved and replied to the reviews of the shop's products in every other market. A review hangs off a product and carries no market of its own, so each of the five reaches now asks `SellerMarketScope::narrowQuery()` of the product it reads through. A dead `$product_ids = Product::where(...)->pluck('id')` was deleted from `shop_product_reviews` rather than narrowed: nothing read it.

**A run that is KILLED puts the language files back too** — commit `5efddbe6`. Task 258's premise was wrong, and the measurement says so twice: `Tests\TestCase::setUp` restores BEFORE every test as well as after it, and dispatch run 49127418726 showed the step "The run left the language files as they were" `success` in every completed job, the whole-suite shards included. What left three keys in `en/new-messages.php` was the 461-file run stopped BY HAND — PHP CLI runs no `tearDown` and no shutdown function on a signal. `LanguageFiles::remember()` now arranges, once per process and guarded by `function_exists`, for SIGINT and SIGTERM to restore and re-raise, so a killed run still dies of the signal it was sent. Driven in a child process that writes a key with production's own writer and SIGTERMs itself.

**The shop's clearance sale: five product reaches, one of them a shop-wide delete (K-09)** — commit `b16dce8e`. `ClearanceSaleController` reached its rows by `['added_by' => 'vendor', 'user_id' => $seller->id]`, so a token granted one market read, switched off, re-priced and DELETED the clearance rows of the shop's products in every other market. **`deleteAllClearanceProduct` named no product at all: one call took every other market's prices off sale** — the only row-destroying gap found on this axis. `SellerMarketScope::productIdsInTheGrant()` is now public (the product controller's private helper delegates to it instead of holding a second copy), `StockClearanceProductRepository::getListWhere()` and `::delete()` take `product_ids` as an additive `isset`-guarded `whereIn`, and `ownedClearanceProduct()` is the one bound the three single-product writes read their row through.

**The census needed a second look.** Adding `ownedClearanceProduct(` to `THE_NARROWINGS` lets the source census read those three writes as bound — but unlike `productOfThisShop(` and `ownsProduct(`, that helper reads a CLEARANCE row, so `unboundReadsIn()` never measures it: **taking its guard out left the census green** (measured). `test_the_clearance_helper_three_writes_trust_asks_the_grant_itself` now asserts its one line, and its three callers' refusal, by name.

## 3. The files this stretch changed

| File | What |
|---|---|
| `app/Http/Controllers/RestAPI/v3/seller/SellerController.php` | five review reaches narrowed; one dead query deleted |
| `app/Http/Controllers/RestAPI/v3/seller/ClearanceSaleController.php` | four `markets->` calls; `ownedClearanceProduct()` refuses first |
| `app/Http/Controllers/RestAPI/v3/seller/ProductController.php` | its private `productIdsInTheGrant()` delegates to the service |
| `app/Repositories/StockClearanceProductRepository.php` | `product_ids` as a bound in `getListWhere` and `delete` |
| `app/Services/Marketplace/SellerMarketScope.php` | `productIdsInTheGrant()` made public |
| `tests/Support/LanguageFiles.php` | SIGINT/SIGTERM restore-and-re-raise |
| `tests/Support/GrantsSellerMarkets.php` | `createTheReviewTables()`, `createTheClearanceTables()` |
| `tests/Feature/Security/SellerMarketRowBoundTest.php` | ten driven cases (four review, six clearance) |
| `tests/Feature/Localization/ATestRunLeavesTheLanguageFilesAloneTest.php` | the killed-run child, and both dispositions |
| `tests/Unit/Architecture/TheSellerApiNarrowsEveryProductReadToTheGrantedMarketsTest.php` | ratchet 19 -> 14; the helper guard |
| `docs/gcc/EXECUTION_STATE.md` | passes 147, 148, 149 |
| `docs/gcc/tracker/axis-k-flutter-seller-app.md` | K-09's two ROUND 19 notes |
| `docs/gcc/MIGRATION_REGISTER.md` | regenerated (`5a427f23`) |

## 4. Test results

| Run | Result |
|---|---|
| `tests/Feature/Security` (whole directory, after the review increment) | 4,876 tests / 19,434 assertions, 17 skipped, **exit 0** |
| `tests/Feature/Security` (whole directory, on the tree of `b16dce8e`) | **4,882 tests / 19,453 assertions**, 17 skipped, zero `F` and zero `E`, **exit 0** |
| `tests/Feature/Security/SellerMarketRowBoundTest` | **77 tests / 305 assertions** green (71 before the clearance cases) |
| `tests/Unit/Architecture/TheSellerApiNarrows...Test` | **31 tests / 146 assertions** green (30 before the helper guard) |
| `tests/Feature/Localization` | **15 tests / 50 assertions** green (13 before) |
| `tests/Feature/Localization tests/Unit/Ci` together | 449 tests / 74,800 assertions, 1 failure — the migration register, fixed in `5a427f23` and green after |
| `php docs/gcc/tools/check_citations.php` | **0 unresolved of 9,263 followed**, run after each pass |
| `php docs/gcc/tools/build_migration_register.php` | the committed register is what the tool produces (no diff) |
| The four gates against each pushed head | leak-guard, arabic-review-guard, language-files-unchanged all pass; documentation-only prints `false` |

**Teeth, each bound removed on its own and the file restored from a copy afterwards:** the clearance list 1 failure, the add 1, `ownedClearanceProduct()` 3 (its three callers), the shop-wide delete 1, the repository's `getListWhere` half 1, its `delete` half 1. For the review surface, taking the bound off the status write turned its case from 404 back to 200. For the killed run, removing the one call left the child's key in `en/new-messages.php` and made SIGINT read as an integer rather than a `Closure`.

## 5. What is still missing, by name

- **Fourteen unbound seller-API reads** in `STILL_UNBOUND_ELSEWHERE`, over nine controllers: `OrderController::details`, `::shipmentHolds`, `POSCartController::getTaxAmountCart`, `POSController::isDigitalProductExist`, `::ownedCartProduct`, `ProductBarcodeSheetController::show`, `SellerAnalyticsController::activities`, `SellerController::close_withdraw_request`, `::getSellerInfo`, `::shop_info`, `::withdraw_request_update`, `SellerFinanceControlController::pricingPolicy`, `SellerInventoryController::overview`, `SellerReturnController::productNames`. `shop_info` is deliberately on the list: whether a seller-centre header shows the shop's total or the granted market's is a question about what the screen MEANS.
- **Task 251.** The silent-column-read verdict is still off for every test; it needs a measured full-suite run.
- **Task 257's second half.** A test file's own directory literals are a third shape the local net cannot resolve. Measure how widely such a rule selects before building it — pass 142 rejected a named-directory rule for selecting 123 test files for any `app/` change.
- Duplicate-net pairs not yet taken: 792, 615, 557, 547, 510, 492, 477, 468, 453, 436, 435, 406 shared runs.

## 6. The CI jobs that are red by design

`Deployment overlay (artifact, deploys nothing)` fails on every head of this programme and is **NEVER REQUIRED** (`docs/gcc/BRANCH_PROTECTION.md:39`). Measured from the job log, not inferred: it prints `build-overlay: this release cannot be deployed as an overlay:` and **97 items** of three kinds — files the release deletes, files outside `app/bootstrap/config/database/resources/routes`, and `composer.json`/`composer.lock` changes. The 97 paths were extracted and intersected with this pull request's own 32 changed files (`git diff --name-only origin/main...HEAD`): **intersection 0**, re-checked after `git fetch origin main`. The baseline is `vars.PILOT_BASELINE || '698aa1e'` (2026-11-06), so the gap is between the SERVER's baseline and `main`, and only a deployment that moves `PILOT_BASELINE` clears it — a production release decision outside this branch's authority. The companion job `What this change asks of a deployment` is **success** on `361b3244`, and both are `if: github.event_name == 'pull_request'`, which is why run 49093163088 on main's `47b612a9` shows them skipped.

One comment states this on pull request 229: https://github.com/fullstackfull/lavkoo/pull/229#issuecomment-7676025028. Under the PR rules no second comment is owed for the same job.

## 7. The first command the next session runs

```
gh api "repos/fullstackfull/lavkoo/actions/runs?head_sha=$(git rev-parse HEAD)&per_page=10" --jq '.workflow_runs[] | {name,event,status,conclusion,id}'
```

Then, for the run it names:

```
gh api "repos/fullstackfull/lavkoo/actions/runs/<id>/jobs?per_page=100" --jq '.jobs[] | select(.conclusion=="failure") | {name,id,step:([.steps[]|select(.conclusion=="failure")|.name]|join("; "))}'
```

If the overlay job is the only failure, pull request 229 is green on every required job. The next increment is the next name on section 5's list of fourteen, taken the same way each of these three was: read the method, bind it at the call site, drive it in `SellerMarketRowBoundTest` with a row the grant does not reach, measure the teeth by removing the bound, strike the name from the ratchet in the same commit, write the pass and the K-09 note, run the four gates against the commit, push, and read the remote sha back.

Dispatch run [49127418726](https://github.com/fullstackfull/lavkoo/actions/runs/49127418726) on `36cad0ce` was last read at **57 success, 5 skipped, 3 in progress, zero failures** (the three are `Fulfillment + security tests, MySQL 8`, `Storefront tests, MySQL 8`, `Marketplace and ledger tests, MariaDB 11.4.2`). Read it to completion — it is the whole-suite evidence on five engines, and it is what closes task 251's measurement too.

## 8. The house rules this branch runs on

- No force-push, no history rewrite, no deletion of earlier work.
- Nothing is called pushed, merged, green or passing until the result has been read back — the remote sha from `gh api`, a CI conclusion from `gh api`.
- Code first. No documentation-only rounds; every pass carries a test that was red before it.
- No real payments, no production data, no production deploy, no credential rotation, no weakening of a security gate, no public allowlist, no disabling of leak-guard.
- Gates are revision-based: **commit first, then gate.** `leak-guard.php`, `arabic-review-guard.php` and `documentation-only-change.php` take `--base=origin/main`; `language-files-unchanged.php` takes no base and scans the working tree.
- `graphify update .` output is never committed; run `cluster-only` before a commit and check `.graphify_labels.json` has not shrunk.
- `OrderManager::getTotalCouponAmount()`'s `min_purchase > eligible total` is not changed, and admin's `min_purchase > discount amount` is a different rule.
- `translate()` must not write into `resources/lang` during tests. The restore has no gap; the WINDOW a killed run left is closed by `5efddbe6`.
- No secret, password or personal datum in any report.
