# Round 20 — the seller's two surfaces, and the second guard this round whose reading was at fault

**Repository:** `fullstackfull/lavkoo`
**Branch:** `claude/r20-the-stock-census-main-went-red-on-179717513021789`
**Draft PR:** [229](https://github.com/fullstackfull/lavkoo/pull/229) (base `main`, subscribed to its activity)

## Verified head

```
16b0959744f57e17ae18df8313d80bb818e23e4b
```

Read back from GitHub after the push, not from the local repository:

```bash
gh api repos/fullstackfull/lavkoo/git/ref/heads/claude/r20-the-stock-census-main-went-red-on-179717513021789 --jq '.object.sha'
```

`remote == local`, **60 commits ahead of `origin/main`**, working tree **0 lines**. `main` of record is `47b612a9` (round 19, PR 228,
merged 2026-12-13).

## What this pass did

Two cards of the admin/vendor twin family, both from `docs/gcc/tools/which_refusals_one_side_makes_alone.php`, and one new card that the
second one's own test found.

### Card #284 — the seller's spreadsheet printed zeros, and credited them the tax

Four call sites format the order-transaction report's row. Three ask `TransactionReportService::getOrderTransactionListFormatedData()`:
the seller's SCREEN, the admin's screen and the admin's spreadsheet. The fourth,
`Vendor/TransactionReportController::orderTransactionExportExcel`, recomputed it inline in about forty lines — so a seller who opened
their own screen and their own export side by side was shown two different reports, and the export was the copy that was wrong.

**Ten money columns printed zero.** The document is shared by both panels' sheets and reads the SERVICE's field names. The inline copy set
none of `product_discount`, `coupon_discount`, `referral_discount`, `discounted_amount`, `shipping_charge`, `edit_due_amount`,
`edit_return_amount`, `deliveryman_incentive`, `admin_discount`, `vendor_discount`. Each read fell through to the `OrderTransaction`
model, whose table carries none of the ten, and `orderMoney()` tolerates a null amount and prints the symbol with a zero — not a 500
anybody reports, but a sheet of zeros a seller has no reason to disbelieve.

**The one figure both computed disagreed by the TAX.** The inline seller net income was `order_amount + tax - admin_commission`. The same
copy caught only `delivery_type == 'self_delivery'` where the service also catches an order whose delivery type was never written, and
never touched `shipping_cost` under in-house shipping, where the service takes it off the seller.

The fix is the swap, not new arithmetic. Whether the service's own seller-income rule is RIGHT — two of its terms are commented out — stays
the owner's call, as card #237 recorded.

**Why card #237's guard missed this copy, which is the part that generalises.**
`test_the_rows_of_the_transaction_report_are_built_in_one_place` read the four files for `'vendor_net_income' =>`, an array literal. The
surviving copy assigned by SUBSCRIPT, `$transaction['vendor_net_income'] = ...`, which that reading cannot see. **Measured: with the
inline copy restored and the old literal-only reading, the guard PASSES.** It now asks for the field by either means of writing it.

### Card #285 — a seller sent back to their list is told why

Both halves of `Product/ProductController::getView` refused a product that is not there, so that row was about the WORDS: the admin's
showed `product_not_found`, the seller's returned a bare redirect with no message at all. A seller following a stale link landed on their
own product list with nothing to say why — and so did a seller asking for a product that is someone else's, because the lookup is scoped
on `user_id` and `added_by`, so a product they may not see read exactly like one that no longer exists.

The refusal stays BELOW the tax read rather than moving to the top as the admin's is, and the method now says why: the lookup it refuses
on is the scoped one and its eager loads depend on that read, and the one lookup that could be asked first also requires `status`, so
refusing on it would take a seller's own OFF-SALE product away from them. That page renders on purpose, with its unavailable block hidden
at `resources/views/vendor-views/product/view.blade.php:89`, and a test holds it. Nothing in `resources/lang` moved.

### Card #286 — new, found by #285's own happy-path test

`Vendor/Product/ProductController::getView` ends by asking the reviews list for `getWebConfig(name: 'pagination_limit')`, and
`ReviewRepository::getListWhere()` declares `string|int $dataLimit`. With that setting absent the page is a TypeError — card #245's family
at a line that card did not reach. Reproduced here before the fixture seeded it. **Not yet measured, and the card's first task:** how many
other call sites hand that same null to a non-nullable `$dataLimit`.

## Files

| file | change |
| --- | --- |
| `app/Http/Controllers/Vendor/TransactionReportController.php` | +10 −43 — the inline row deleted, the service asked, `collect()` round the rows |
| `app/Http/Controllers/Vendor/Product/ProductController.php` | +11 — the sentence, and why the refusal is not moved above the tax read |
| `tests/Feature/Reports/TheVendorsSheetOfThisReportPrintsWhatItsScreenPrintsTest.php` | NEW, 7 tests |
| `tests/Feature/Reports/ASummaryOfTheTransactionReportTotalsItsOwnColumnsTest.php` | the one-place guard widened to either means of writing the field; the fixture moved out |
| `tests/Support/BuildsATransactionReportRow.php` | NEW — the in-memory settlement, unchanged, now used by both report tests |
| `tests/Feature/Catalog/BothProductViewsSayAProductIsNotThereTest.php` | NEW, 6 tests |
| `docs/gcc/EXECUTION_STATE.md` | +31 — the pass, the measurement and card #286 |

## Runs

| run | result |
| --- | --- |
| `tests/Feature/Reports` | **91 tests, 253 assertions, 0 failures** |
| `tests/Feature/Catalog` | **1,002 tests, 2,832 assertions, 0 failures** |
| `tests/Unit/Architecture` + `Storefront/OrderCurrencyOnEverySurfaceTest` | **617 tests, 2,708 assertions, 0 failures** |
| `tests/Unit/Ci` (twice) | **423 tests, 77,229 then 77,231 assertions, 0 failures** |
| `php docs/gcc/tools/build_migration_register.php` | no drift, for either card |
| `php docs/gcc/tools/which_refusals_one_side_makes_alone.php` | `getView` no longer among this pair's rows |
| the four gates, on each commit | leak-guard EXIT 0; arabic-review-guard EXIT 0; documentation-only `false`; language-files-unchanged "left `resources/lang` exactly as it was" |

## The teeth

| mutation | result |
| --- | --- |
| the inline report row restored | **2 failures** — the one-place guard and the one-builder test |
| the tax added back to the seller's income | 1 |
| only a named `self_delivery` charged the courier's fee | 1 |
| `shipping_charge` dropped from the row | 1 error and 1 failure — the document's read is named |
| in-house shipping not taken off the seller | 1 |
| the product-view sentence taken back out | 3 |

Every file restored from a byte copy, `md5sum -c` **OK** each time.

## What is NOT done

- **CI has not been read on `16b09597`.** Each push supersedes the last run by concurrency: on `67c9da8c` the tally was
  `{"cancelled":39,"failure":1,"pending":13,"skipped":2,"success":10}`, and on `96ffcf35` `{"failure":1,"pending":51,"skipped":2,"success":11}`.
  The one failure on every head read so far is `Deployment overlay (artifact, deploys nothing)` — the known baseline backlog, explained in
  PR 229's comment [7676025028](https://github.com/fullstackfull/lavkoo/pull/229#issuecomment-7676025028), so no second comment was posted.
  **To get a whole matrix, stop pushing and let this head's run finish.**
- **Cards #283, #284 and #285 are built, driven, gated and pushed; none is closed until that matrix is read.**
- **Card #286 is carded and not started.**

## Next step, directly executable

```bash
cd /home/user/lavkoo && gh api "repos/fullstackfull/lavkoo/commits/16b0959744f57e17ae18df8313d80bb818e23e4b/check-runs?per_page=100" \
  --jq '[.check_runs[] | {name, conclusion}] | group_by(.conclusion) | map({(.[0].conclusion // "pending"): length}) | add'
```

Then, for any failure that is not the overlay:

```bash
gh api "repos/fullstackfull/lavkoo/commits/16b0959744f57e17ae18df8313d80bb818e23e4b/check-runs?per_page=100" \
  --jq '.check_runs[] | select(.conclusion=="failure") | "\(.id)  \(.name)"'
```

Card #286 next, starting with the census it asks for:

```bash
cd /home/user/lavkoo && grep -rn "pagination_limit'" app/ Modules/ --include=*.php | grep -c "dataLimit:"
```
