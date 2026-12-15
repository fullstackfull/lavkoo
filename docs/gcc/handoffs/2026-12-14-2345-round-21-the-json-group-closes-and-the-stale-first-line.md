# Round 21, first to third passes — the inline census's `json` group closes, and the first line a reader sees was read by nothing

**Written 2026-12-14 23:45 UTC. Branch `claude/r21-the-record-names-the-head-it-merged`, draft PR 230.**

## The head, read back from GitHub

```
gh api repos/fullstackfull/lavkoo/git/ref/heads/claude/r21-the-record-names-the-head-it-merged --jq '.object.sha'
16ea0d6ac7a03ed907d640d3a66cda9554b1bf09
```

Equal to local `HEAD`. **3 commits ahead of `origin/main` (`1a47e320`).** Nothing in this round is stranded: each of the
three was gated, pushed on its own, and the branch ref read back from GitHub and found equal to local after each push.

| commit | subject |
| --- | --- |
| `d05fed6a` | The record names the head it merged: round 20 is on main as 1a47e320 |
| `1f800797` | The reader's list after the merge: six live lines move out of the open part |
| `16ea0d6a` | The inline census's json group closes: 32 text declarations become json (#310) |

26 files, 285 insertions, 85 deletions against `main`.

## What the three passes did

**Pass 1 — the record names the head it merged.** Round 20 merged as PR 229; `main` moved `47b612a9` → `1a47e320`. The
round's own guard (`TheHubAndStatusDescribeTodayTest`) reads the RECORD, not git, so the declared head was stale until it was
written down. Tooth proved before the commit: `47b612a9` put back into `EXECUTION_STATE.md`'s declared line fails exactly two
tests — `test_both_documents_name_the_main_head_the_record_declares` and `test_no_canonical_document_names_a_different_main_head`
— and restoring it (md5 identical) returns `OK, 11 tests, 213 assertions`.

**Pass 2 — the reader's list after the merge.** `arabic-review-guard.php` went **RED** on pass 1's own commit: six Arabic
lines that `main` already holds were still filed under `## Open pull requests` as PR 229's. Both generated parts were
regenerated with the tool (`--merged 7df7b0f0..1a47e320`, then the plain run against `main`): the six rows moved into the
merged part under `### Merge pull request #229`, the `## PR 229` section went, and the diff was read in full at `-U2` —
**20 insertions, 18 deletions, the six rows moved and nothing else lost.** The guard then ran EXIT=0 and the four tests that
read the list ran **32 tests, 191 assertions, 0 failures**. Two facts were checked by hand and written into the prose rather
than left for the next reader: 229's old summary row said four lines while its own table listed six (trust the table), and
**PR 220 is `state=closed`, `merged=false`** — the heading that implied otherwise now says so, and GitHub reports no open
pull request at all besides 230.

**Pass 3 — card #310, the `json` group of the inline census.** Measured first, not assumed: **32 `text`/`longText`
declarations over 20 files and 19 columns** name a column that production declares `json` (the card said 23 files; it is 20,
and the correction is in the record). Each was converted at its own file and line to `->json(...)->nullable()`. The engine
cost was proved by hand before trusting it: MariaDB 10.11 declares `json` as `longtext … CHECK (json_valid(...))`, so
`INSERT … VALUES ('{"a":1}')` is accepted and `VALUES ('wallet')` is refused with `ERROR 4025 (23000): CONSTRAINT 't.payload'
failed`. That is a real teeth change for tests: a test that writes a bare word into one of these columns now fails where it
used to pass, and a test that reads one **must sort the keys or name them one at a time** — MySQL 8's native `json` sorts an
object's keys by length then value, so no test may assert a whole object in a written order. Both rules are in the guard's
docblock. Census **316 → 284** (12 rows lowered, 8 deleted, 116 → 108 rows); `FILES_WITH_A_DIVERGENCE_AT_LEAST = 100` was
left alone and still holds.

Pass 3 also fixed what the net turned up on the way: **`STATUS.md`'s opening was five rounds stale** — it still read
"Rounds 14 to 18 are merged into `main` and round 19 is open" — because the guard reads the section below and the hub's
opening, and nothing read the first line a reader sees. The line is corrected, the reason is written out beside it, and a
**seventh property** now reads that opening:
`test_the_status_opening_names_the_newest_round_as_well_as_the_section()`.

## Completed, with evidence

| what | evidence |
| --- | --- |
| 32 declarations converted, 20 files | `git diff` on the 20 test files; census arithmetic 316 → 284, json-kind 32 → 0 |
| the engine really refuses a bare word | MariaDB 10.11.14 scratch database, `ERROR 4025 (23000): CONSTRAINT 't.payload' failed`; database dropped after |
| the 56 affected files on the real engine | `DB_CONNECTION=mysql … DB_STRICT_TESTS=1` — 1,122 tests, 9,305 assertions, 0 failures, EXIT=0, 04:07. **CORRECTED 2026-12-15: that run was SQLite — see the correction note below** |
| the census guard still has teeth | reverting `VendorShopOwnershipTest.php:116` to `->text('setup_guide')` fails `tests/Feature/Security/VendorShopOwnershipTest.php: 1 now, 0 allowed`; restored → 3 tests, 7 assertions green |
| the new STATUS property has teeth | the stale sentence put back fails exactly `test_the_status_opening_names_the_newest_round_as_well_as_the_section`; restored → **12 tests, 218 assertions** |
| the mechanical net | `Catalog Security Storefront Wallet` + `Unit/Architecture Ci Localization` — **13,980 tests, 141,230 assertions, 0 failures, 174 skipped**, EXIT=0, 53:38 |
| the guards on the final tree | the net started before the last document edits, so `tests/Unit/Ci tests/Unit/Architecture` was re-run on the tree as committed — **1,089 tests, 79,860 assertions, 0 failures, 150 skipped** |
| `resources/lang` untouched by any run | `language-files-unchanged.php` EXIT=0 after both runs; `git status --short resources/lang` empty |
| four gates on `16ea0d6a` | leak-guard EXIT=0 · arabic-review-guard EXIT=0 · `documentation-only-change` `false` · language-files-unchanged EXIT=0 |

**CORRECTION, added 2026-12-15.** The row above claiming "the real engine" is wrong about the engine, and the row below it
is not: the `ERROR 4025` was typed into the `mysql` client, but the phpunit run was SQLite. `phpunit.xml` pins
`<server name="DB_CONNECTION" value="sqlite"/>`, and a `<server>` entry wins over the environment, so
`DB_CONNECTION=mysql … ./vendor/bin/phpunit` runs in memory on SQLite however the DB_* variables are set. The real-engine
invocation adds `-c phpunit.mysql.xml`, which omits those pins. CI never had the bug — every MySQL job passes that flag and a
guard asserts it. The 56 files were re-run correctly as part of this round's 137-file union: **3,212 tests, 24,684
assertions, 0 failures, 11 skipped**, EXIT=0. The figure above is left in place rather than overwritten, because a record
that quietly swaps a wrong number for a right one teaches the next session nothing. Full account: EXECUTION_STATE's "Round
21, sixth pass".

Two production facts were read rather than guessed, because the census depends on them: `offline_payments.payment_info` is
`->json()` and cast `'json'`; `refund_requests.payment_info` is `->longText()` and cast `'string'` — so
`tests/Support/Refund/RefundFlows.php:134`'s bare `'wallet'` is safe and the census correctly does not flag it.

**Gate invocation, corrected for the next session:** `documentation-only-change.php` takes **paths on argv or stdin, not
`--base=`**. The right call is `git diff --name-only origin/main...HEAD | php scripts/ci/documentation-only-change.php`.
Called with `--base=origin/main` it reads the flag as a path and prints `false` whatever the diff holds.

## Modified in this round

Documents: `docs/gcc/EXECUTION_STATE.md` (three new sections), `docs/gcc/ARABIC_TEXT_FOR_REVIEW.md` (both generated parts
regenerated), `docs/gcc/STATUS.md` (the stale opening), `docs/gcc/README.md`.

Guards: `tests/Unit/Architecture/InlineTablesDoNotDivergeFurtherFromProductionTest.php` (census 284, 108 rows, the shape
table), `tests/Unit/Ci/TheHubAndStatusDescribeTodayTest.php` (seventh property).

The 20 converted test files: `Api/ApiDuePaymentOwnershipTest` · `Catalog/ProductCopyToCountryTest` ·
`Catalog/ProviderAndAccountCountryTest` · `Notifications/MarketMessagingAccountTest` ·
`Payment/CustomerOrderEditPayDueAmountTest` · `Security/SellerApiDeliveryManOwnershipTest` ·
`Security/SellerApiOrderScopingTest` · `Security/SellerApiPayoutOwnershipTest` · `Security/SellerProductOwnershipTest` ·
`Security/VendorCouponChatAndPosShopOwnershipTest` · `Security/VendorOrderEditProductsTest` ·
`Security/VendorPanelTestCase` · `Security/VendorShopOwnershipTest` · `Security/VendorWithdrawOwnershipTest` ·
`Storefront/OrderNotificationTestCase` · `Storefront/SellerWorkContinuesWhileAMarketIsStoppedTest` ·
`Storefront/StorefrontByIdReadsTest` · `Storefront/StorefrontStopContinuityTest` · `Wallet/VendorWithdrawClosePostTest` ·
`Wallet/WithdrawBoundaryCharacterizationTest`.

Nothing from `graphify-out/` is committed. `graphify update .` was deliberately **not** run: the change is type declarations
with no AST-structure change, and `update` dirties the tracked `.graphify_labels.json` the rules forbid committing.

## Missing, and what is next

1. **Two CI runs had not reported when this was written.** `main`'s own run on `1a47e320`
   ([49408436527](https://github.com/fullstackfull/lavkoo/actions/runs/49408436527)) stood at **40 success, 5 skipped,
   17 in progress, 3 queued, `failures: []`** at its last read — still `in_progress` at 23:41. It matters because main's
   previous run `49093163088` on `47b612a9` was red on seven required jobs, every one of them on
   `NoSecondStockEngineTest::test_only_two_services_of_the_chain_name_the_stock_figure_at_all`, which round 20 carries the fix
   for; the storefront jobs that hold that test were still in progress at the last read. PR 230's run on `16ea0d6a`
   ([49421397598](https://github.com/fullstackfull/lavkoo/actions/runs/49421397598)) was **queued**; its predecessor on
   `1f800797` reads `cancelled`, which is the concurrency rule, not a failure. **One sentence in `STATUS.md` and one in
   `EXECUTION_STATE.md` say "that run had not reported when this line was written" and are to be completed once it does.**
2. **The `unsignedBigInteger <- integer` group** is the next census group and the largest: **88 declarations over 28 files.**
   It is the one that changes what a test can prove, because a signed `integer` key accepts a negative id the production
   column cannot hold.
3. **The spelling backlog.** `NoWordIsAskedForInASpellingNoTranslatorWroteTest` carries
   `SPELLINGS_THAT_COST_A_READER_THEIR_LANGUAGE = 358` over 696 call sites in 373 files; the ceiling may only fall. Measuring
   the widest families needs the ceiling set to 0 to print the report, then restored in the same pass.

## First executable next step

```
gh api repos/fullstackfull/lavkoo/actions/runs/49408436527 --jq '{status,conclusion}'
gh api "repos/fullstackfull/lavkoo/actions/runs/49408436527/jobs?per_page=100" --jq '[.jobs[]|select(.conclusion=="failure")|.name]'
```

If that list is empty when the run completes, finish the two sentences named above — `main` cleared the stock-engine red that
`47b612a9` carried. If it is not, read the named job's log before writing anything down.
