# Round 20 — a constant is not a query: the census red the wide net caught, and the four runs made with a quiet tree

**Repository:** `fullstackfull/lavkoo`
**Branch:** `claude/r20-the-stock-census-main-went-red-on-179717513021789`
**Draft PR:** [229](https://github.com/fullstackfull/lavkoo/pull/229) (base `main`, subscribed to its activity)

## Verified head

```
89f94b984d461dc197b984da996a1aa5c8580263
```

Read back from GitHub after the push, not from the local repository:

```bash
gh api repos/fullstackfull/lavkoo/git/ref/heads/claude/r20-the-stock-census-main-went-red-on-179717513021789 --jq '.object.sha'
```

`remote == local`, **56 commits ahead of `origin/main`**, working tree **0 lines**. `main` of record is `47b612a9` (round 19, PR 228,
merged 2026-12-13).

## What this pass did

Card #283's recorder was built, gated and pushed in the previous handoff (`1bb6b7c8`). This pass is its verification, and the one red that
verification found.

The wide local net over `tests/Feature/Security`, `tests/Feature/Refund` and `tests/Feature/Fulfillment` finished: **6,890 tests, 28,602
assertions, 69 skipped, 8 PHPUnit deprecations, 1 failure, 20m29s.** `git status --porcelain` was 0 lines afterwards, which is the
behaviour card #258 measured — a *completed* run leaves `resources/lang` alone.

The one failure was **the census, not the recorder**. `EveryReadOfAGuestBearingTableAsksBothHalvesTest` named
`app/Services/Fulfillment/OrderPaymentStatusByHand.php:95`. That line reads `Order::PAYMENT_STATUSES[0]` to choose between the two action
names. The census rooted statements on `Model::`, which matches a class-constant read as readily as a query; on a constant there is no
statement to collect, so the reading ran on for up to 25 lines and judged what it found — the audit context fourteen lines below, whose
`'customer_id' => $order['customer_id'] ?? null` is an **array key in a `record()` call**, not a filter on anything.

**Fifteen more constant reads were already in the source** before this branch — `Order::ORDER_STATUSES` and `Order::DELIVERY_CHARGE_RULES`
in both order panels and in all three seller APIs — and were silent only because no `customer_id` happened to sit within the 25 lines
after any of them. The shape was latent; the collision was a matter of time.

A query begins with a **method**, which is camelCase in Eloquent and in this codebase, where a constant is upper-case. The root now
requires a lower-case letter after `::`.

| measurement | value |
| --- | --- |
| roots with the old pattern | 515 |
| roots requiring a method after `::` | 499 |
| roots it stops counting | 16 — **every one a constant read** |
| the census's own floor | `> 200`, still cleared |
| `Order::class` | matches exactly as before |

Two fixes rejected, for the record: writing `'paid'` as a literal would put back the second copy of the status list that card #158
consolidated onto the model; an entry in `WITHOUT_THE_FLAG_ON_PURPOSE` would keep a false reason alive, because that map is for real reads
which need no flag, and its own guard would then go on exempting a line that is not a read at all.

## Files

| file | change |
| --- | --- |
| `tests/Feature/Security/EveryReadOfAGuestBearingTableAsksBothHalvesTest.php` | +52 −2 — root narrowed to a method call, docblock stating why, and `test_a_constant_of_those_models_is_not_a_query_root()` pinning four constant reads and six real queries |
| `docs/gcc/EXECUTION_STATE.md` | +22 — the red, the measurement, the two rejected fixes, and the four quiet-tree runs |

## Runs

| run | result |
| --- | --- |
| `tests/Feature/Security/EveryReadOfAGuestBearingTableAsksBothHalvesTest.php` | 4 tests, 13 assertions, 0 failures |
| the nine files the net's three directories do not cover | **394 tests, 18,631 assertions, 0 failures** |
| `tests/Unit/Ci` (full) | **423 tests, 77,227 assertions, 0 failures**, 50.9 s |
| `tests/Unit/Ci/TheHubAndStatusDescribeTodayTest` + `OwnerDecisionsCanBeApprovedByNumberTest` | 13 tests, 217 assertions, 0 failures |
| `php docs/gcc/tools/build_migration_register.php` | **no drift** — the census file already mentioned every column word the register counts |
| `php scripts/ci/leak-guard.php --base=origin/main` | EXIT 0, "nothing that looks like a secret or personal data was added" |
| `php scripts/ci/arabic-review-guard.php --base=origin/main` | EXIT 0, "every Arabic line this change adds is on the reader's list" |
| `php scripts/ci/documentation-only-change.php --base=origin/main` | `false` |
| `php scripts/ci/language-files-unchanged.php` | EXIT 0, "the run left `resources/lang` exactly as it was" |

The nine files are: `tests/Feature/Payment/PaymeraCallbackTest.php`, `tests/Feature/Security/SellerMarketRowBoundTest.php`,
`tests/Feature/Security/TheLegacySellerApiIsOutsideTheMarketGateTest.php`, all four of `tests/Feature/StaffScope/` (`StaffGatewaySettingsTest`,
`StaffOrderRoutesTest`, `StaffOrderScreensTest`, `StaffSixCountryMatrixTest` — the directory whose omission made `273672fb` red), and both
of `tests/Feature/Storefront/SellerWorkContinuesWhileAMarketIsStoppedTest.php`, `StorefrontStopContinuityTest.php`.

**The fourth gate ran honestly for the first time this round.** `language-files-unchanged.php` takes no base argument and scans the
*working tree*, so it cannot be believed while a phpunit process is live; through the previous passes its concern was answered from the
revision instead (`git diff --stat d3a3652e..HEAD -- resources/lang`, empty). With nothing writing, it ran and passed.

## The tooth

| mutation | result |
| --- | --- |
| the old root restored (`::` with no `[a-z]`), the new test left in place | **2 failures**: `test_a_constant_of_those_models_is_not_a_query_root` *and* `test_every_read_of_those_tables_asks_both_halves_of_the_question`, the latter naming line 95 again |

The file was restored from a byte copy and `md5sum -c` reported **OK**.

## What is NOT done

- **CI has not been read on `89f94b98`.** As last read on `1bb6b7c8` the tally was `{"failure":1,"queued":9,"skipped":2,"success":2}`, the
  one failure being `Deployment overlay (artifact, deploys nothing)` — the known baseline backlog, job 151456545071, failing step *Build
  the overlay from what the server runs to this pull request*. PR 229 already carries comment
  [7676025028](https://github.com/fullstackfull/lavkoo/pull/229#issuecomment-7676025028) explaining it, so no second comment was posted.
- **Card #283 is not closed.** Everything it asked for is built, driven, gated and pushed; what remains is reading the matrix on the final
  head.
- Cards **#284** (the vendor's Excel of the order-transaction report printing zero in ten money columns and crediting the seller the
  order's tax; the fix is a proven swap to `getOrderTransactionListFormatedData`, and the vendor controller already injects the service)
  and **#285** (the vendor's product view bouncing a stale link to the list with no message, where the admin says `product_not_found`) are
  measured and not started.

## Next step, directly executable

```bash
cd /home/user/lavkoo && gh api "repos/fullstackfull/lavkoo/commits/89f94b984d461dc197b984da996a1aa5c8580263/check-runs?per_page=100" \
  --jq '[.check_runs[] | {name, conclusion}] | group_by(.conclusion) | map({(.[0].conclusion // "pending"): length}) | add'
```

Then, for any failure that is not the overlay:

```bash
gh api "repos/fullstackfull/lavkoo/commits/89f94b984d461dc197b984da996a1aa5c8580263/check-runs?per_page=100" \
  --jq '.check_runs[] | select(.conclusion=="failure") | "\(.id)  \(.name)"'
```

Card #284 next, starting from the measurement already taken: the export template makes 23 distinct `$transaction['…']` reads and all 23
are keys of `TransactionReportService::getOrderTransactionListFormatedData()`'s row, so the swap loses nothing.
