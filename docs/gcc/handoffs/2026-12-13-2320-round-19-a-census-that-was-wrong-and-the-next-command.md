# Handoff — a census that named five methods wrongly, the gap it was hiding, and the next command

Written 2026-12-13. Every push made on this branch was read back from GitHub before it was called done, and none used
`--force`, a reset or a history rewrite.

## 1. The last pushed commit, confirmed from GitHub

```
gh api repos/fullstackfull/lavkoo/git/ref/heads/claude/r20-the-stock-census-main-went-red-on-179717513021789 --jq '.object.sha'
```

**`8b95e37b`** — card 251's MET flip. The ones before it, each pushed and each read back the same way:

| sha | what it was |
|---|---|
| `58758bdd` | the measured figures applied to pass 159 and the K-09 row, and this handoff |
| `5366e5d7` | this stretch's docs |
| `ae7b101c` | a shop's pricing history is read in the markets its token is granted |
| `650fbaae` | the docs of the stretch before this one |
| `acb6863c` | a refusal the seller product forms declare is the one a seller is shown |
| `59381c2b` | the whole suite measured, and the three shapes left in it |

Branch: `claude/r20-the-stock-census-main-went-red-on-179717513021789`. Draft PR: fullstackfull/lavkoo#229, base `main`.

## 2. What this stretch added

### `acb6863c` — a refusal the forms declare is the one a seller is shown

Two findings in the v2/v3 seller product message arrays, both copied from the panel's own add form.

- **A key naming a field the validator has not got.** Both ADD halves declared `'image.required'` beside a rule set whose
  field is `thumbnail`. Laravel matches a custom message by `<field>.<rule>` exactly, so the one sentence anybody wrote
  for this refusal had never been shown: driven before the fix, both halves answer
  `{"errors":[{"code":"thumbnail","message":"The thumbnail field is required."}]}` — Laravel's own English, in all seven
  markets. The panel really does call the field `image`, so the array was right where it was copied from.
- **One refusal with two sentences.** `code.required` asked for `Code is required!` on add and `Product code sku is
  required!` on update. `translate()` decides which is right: `Code_is_required!` is held by five of seven locales,
  `Product_code_sku_is_required!` by none, and a key no file holds is WRITTEN into the active locale's
  `new-messages.php` and served. Both halves now ask for the add's key; `en` and `ae` were given its text (en from the
  spelling already in `messages.php:4166`, ae matching its three English siblings, no Arabic invented).

`EverySellerProductFormRefusalIsTheOneItDeclaresTest`: 10 tests / 26 assertions / 0 failures on the fixed tree, and
**7 of 10 red** on the unfixed controllers with the patch reverted.

### `ae7b101c` — the census was wrong, and it was hiding a K-09 gap

`TheSellerApiNarrowsEveryProductReadToTheGrantedMarketsTest` held nine methods as unbound. **Five of them do not read a
product.** `Product::` is a substring of `RestockProduct::` (`SellerAnalyticsController::activities`) and of
`AuctionProduct::` (`SellerController::getSellerInfo`); `ofSeller(` is a scope at least four tables carry —
`WithdrawRequest::ofSeller()` in `SellerController::close_withdraw_request` and `::withdraw_request_update`,
`StockMovement::ofSeller()` in `SellerInventoryController::overview`. So the docblock's account of the remainder was
wrong on its own terms: two were filed as "one figure per shop" for figures that are not products at all.

The model needle is now `/(?<![A-Za-z_])Product::/`, `ofSeller(` is gone, and `DB::table('products')` is added because a
read through the query builder names no model. Measured with `ofSeller(` dropped: no method of `OrderController` or
`RefundController` is read as a product read any more, which is what the `mayReadOrder(` entry of `THE_NARROWINGS`
existed to excuse — it stays, stating the rule, excusing nothing.

The new needle made two methods visible for the first time (9 → 6 before any fix), and one was a real gap.
**`SellerFinanceControlController::priceChanges`** answers a row per price change naming its product — previous price,
new price, who changed it and why — and carried the shop clause alone, so a token granted Saudi alone read the pricing
history of the same shop's products in every other market. Now through `SellerMarketScope::narrowQuery()`:

```
select count(*) as aggregate from "product_price_changes"
  where "product_id" in (select "id" from "products"
    where ("added_by" = seller and "user_id" = 1) and "products"."storefront_country" in (SA))
```

**Found in the same read:** no migration in this repository creates `product_price_changes`. `PriceChangeRecorder::record()`
and `PricingRiskProducer::extremeChanges()` both ask `Schema::hasTable` and do nothing without it; this read did not, so
the whole route was a 500 on any installation that has not created the table. It now answers 200 with
`state: not_installed` — the word `SellerAnalyticsController::index()` already uses — rather than an empty page, which
would say this shop's prices have never changed. The normal answer gained `state: 'ok'`.

`withProductNames` was read and deliberately left on the list with its measured reason: its ids come from the top-25 of a
report whose events are read `where('vendor_id', $vendorId)` and whose own figures are shop-wide by construction, so
narrowing the names alone would blank a name beside a figure that still counts the market it came from. The ratchet is
**NINE → FIVE**.

## 3. Last test results

| what | result |
|---|---|
| the two driven cases (`SellerMarketRowBoundTest`) | 2 tests / 10 assertions / 0 failures |
| the census class after the refinement | 32 / 189 / 0, 00:02.133 |
| `EverySellerProductFormRefusalIsTheOneItDeclaresTest` + neighbours + both localization dirs | 147 / 454 / 0, 00:31.287 |
| the local net for this stretch's three files (`tests/Feature/Currency`, `Marketing`, `Security`, `Wallet`, `tests/Unit/Architecture`, `Ci`) | **6,840 / 102,065 / 0 failures / 168 skipped / 16:45.684** |
| `git status` after that run | empty — `resources/lang` put back |
| gates against `5366e5d7`, `58758bdd` and `8b95e37b` | leak-guard, arabic-review-guard, language-files-unchanged all green; documentation-only `false` |
| `check_citations.php` | unresolved 0 of 9,263 followed |
| after the MET flip: `tests/Unit/Ci` + `tests/Unit/Architecture` | 966 / 79,101 / 0 failures / 150 skipped / 01:25.169, against the five failures the flip caused |
| after the fourth shard was cited: the net's own file list | **608 / 77,601 / 0 failures / 13 skipped / 01:12.946** |

Both of `ae7b101c`'s fixes are proved by MUTATION, applied one at a time with the source restored byte-identical after:
the market bound removed answers two change rows where one is readable (`Failed asserting that 2 is identical to 1`), and
the table guard removed is `SQLSTATE[HY000]: General error: 1 no such table: product_price_changes`. The ungranted
market's change row carries this seller's own id in `product_price_changes.seller_id` on purpose, so the shop clause is
satisfied by it and only the market bound can keep it out.

## 4. What is still open

- **Card 251 is CLOSED, not open.** All four SQLite shards of run **49173047884** finished green: the two PHP 8.2 shards
  are complementary by construction and sum to **28,173 tests / 0 failures with the verdict armed for every one**
  (jobs 151268083524 and 151268083437), and both PHP 8.3 shards agree on the same selections (jobs 151268083612 and
  151268083518, the latter 13,097 / 80,719 / 0 / 34 skipped / 01:09:14.534). The sixth shape the card was watching for
  does not exist, and there is no PHP-version difference. axis-m:429 is `[MET]`. **Eight MySQL and MariaDB jobs of that
  run were still in progress at 23:45**; each is a narrower selection of the same suite and none had failed, so nothing
  rests on them, but a reader who finds one red should start at pass 160.
- **No CI run has executed `ae7b101c`, `5366e5d7`, `58758bdd` or `8b95e37b`.** The PR-event run on each head is cancelled
  by the next push (as `acb6863c`'s and `650fbaae`'s were), so the run to read is a `workflow_dispatch` one on the branch.
  Two dispatches were superseded on purpose: the one on `acb6863c` (its tree is inside `5366e5d7`, and it was competing
  for runners with the run that answers card 251) and **49178193132** on `58758bdd`, which sat `pending` for 22 minutes
  without starting a job and was cancelled when the dispatch on the tip joined its concurrency group. **Measured, and
  worth knowing: `cancel-in-progress` is false for a dispatch (`.github/workflows/ci.yml:22-26`), but a dispatch that is
  still queued is dropped when a newer one on the same ref arrives** — only the newest queued run in a group survives. So
  dispatch once, on the tip, and do not dispatch again until it has started.
- **The run to read is 49180479496**, dispatched on `8b95e37b` at 23:43.
- **The deployment overlay stays red and is not this branch's.** Re-measured on this head: the branch deletes 0 files
  versus `main`, and the intersection between its changed files and the 97 items `build-overlay.php` refuses on is 0.
  **The job's own named reason, read 2026-12-14 from job 151294612225:** `app/Traits/ErrorLogsTrait.php is deleted by the
  release: an overlay adds and modifies files, it never deletes one.` That deletion is commit `b66ce0c1` ("A 404's
  redirect was applied to every market, and nothing ever logged one"), which `git merge-base --is-ancestor` confirms is
  already on `main` -- so the overlay is comparing the release against the deployed baseline, not against `main`, and the
  file it names left the tree in an earlier merged round. Four heads have now reported it (`58758bdd`, `8b95e37b`,
  `e063b105`, `eb734e04`) and none was commented on, which is what the first comment said would happen.
  Already explained once in the comment on fullstackfull/lavkoo#229, which states later heads will not be commented on
  again.
- **The five names left on the ratchet** are a separate increment, each needing its own driven case: a signed-link sheet
  with no principal to ask (`ProductBarcodeSheetController::show`), two figures per shop (`SellerController::shop_info`,
  `SellerFinanceControlController::pricingPolicy`) and two name lookups over the shop's own rows
  (`SellerReturnController::productNames`, `SellerAnalyticsController::withProductNames`).

## 5. The next command

Read the dispatched run on the tip — it is the first run to execute any of this stretch's four commits:

```
gh api "repos/fullstackfull/lavkoo/actions/runs/49180479496/jobs?per_page=100" --jq '[.jobs[] | select(.conclusion != "success" and .conclusion != "skipped") | {id, name, status, conclusion}]'
```

Then finish run 49173047884's eight engine jobs the same way:

```
gh api "repos/fullstackfull/lavkoo/actions/runs/49173047884/jobs?per_page=100" --jq '[.jobs[] | select(.conclusion == "failure") | {id, name}]'
```

With both green, the next increment is the five names left on the ratchet, in the order above: the signed-link sheet
first, because it is the only one of the five whose read has no principal to ask.
