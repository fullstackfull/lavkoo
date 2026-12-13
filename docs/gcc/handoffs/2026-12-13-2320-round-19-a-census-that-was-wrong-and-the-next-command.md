# Handoff — a census that named five methods wrongly, the gap it was hiding, and the next command

Written 2026-12-13. Every push made on this branch was read back from GitHub before it was called done, and none used
`--force`, a reset or a history rewrite.

## 1. The last pushed commit, confirmed from GitHub

```
gh api repos/fullstackfull/lavkoo/git/ref/heads/claude/r20-the-stock-census-main-went-red-on-179717513021789 --jq '.object.sha'
```

**`5366e5d7`** — this stretch's docs. The ones before it, each pushed and each read back the same way:

| sha | what it was |
|---|---|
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
| gates against `5366e5d7` | leak-guard, arabic-review-guard, language-files-unchanged all green; documentation-only `false` |
| `check_citations.php` | unresolved 0 of 9,263 followed |

Both of `ae7b101c`'s fixes are proved by MUTATION, applied one at a time with the source restored byte-identical after:
the market bound removed answers two change rows where one is readable (`Failed asserting that 2 is identical to 1`), and
the table guard removed is `SQLSTATE[HY000]: General error: 1 no such table: product_price_changes`. The ungranted
market's change row carries this seller's own id in `product_price_changes.seller_id` on purpose, so the shop clause is
satisfied by it and only the market bound can keep it out.

## 4. What is still open

- **Card 251 — the silent-column-read verdict, turned on for every test.** Waiting on run **49173047884** (dispatched on
  `59381c2b`), whose four SQLite shards were still `in_progress` at 23:17. A shard that is green confirms the card; a
  shard that is red names a sixth shape, which is the finding.
- **No CI run has executed `ae7b101c` or `5366e5d7`.** The PR-event run on each head is cancelled by the next push (as
  `acb6863c`'s and `650fbaae`'s were), so the run to read is a `workflow_dispatch` one on the branch. The dispatch on
  `acb6863c` was cancelled deliberately: `5366e5d7` contains that tree plus both of this card's commits, so it was
  competing for runners with the one run that answers card 251.
- **The deployment overlay stays red and is not this branch's.** Re-measured on this head: the branch deletes 0 files
  versus `main`, and the intersection between its changed files and the 97 items `build-overlay.php` refuses on is 0.
  Already explained once in the comment on fullstackfull/lavkoo#229, which states later heads will not be commented on
  again.
- **The five names left on the ratchet** are a separate increment, each needing its own driven case: a signed-link sheet
  with no principal to ask (`ProductBarcodeSheetController::show`), two figures per shop (`SellerController::shop_info`,
  `SellerFinanceControlController::pricingPolicy`) and two name lookups over the shop's own rows
  (`SellerReturnController::productNames`, `SellerAnalyticsController::withProductNames`).

## 5. The next command

Dispatch a run on the branch tip, then read card 251's run:

```
gh api -X POST repos/fullstackfull/lavkoo/actions/workflows/ci.yml/dispatches -f ref=claude/r20-the-stock-census-main-went-red-on-179717513021789
```

```
gh api "repos/fullstackfull/lavkoo/actions/runs/49173047884/jobs?per_page=100" --jq '.jobs[] | select(.name | test("SQLite")) | {name, conclusion}'
```
