# Round 20, twenty-first to twenty-fourth passes — three closed cards, and the one real CI red among 13 known failures

**Written 2026-12-14 19:30 UTC. Branch `claude/r20-the-stock-census-main-went-red-on-179717513021789`, draft PR 229.**

## The head, read back from GitHub

```
gh api repos/fullstackfull/lavkoo/git/ref/heads/claude/r20-the-stock-census-main-went-red-on-179717513021789 --jq '.object.sha'
8d053cc583bdc639964e92ee2b0d10b8f17af7aa
```

Equal to local `HEAD`. **101 commits ahead of `origin/main` (`47b612a9`).** The commit that carries this file, the four
`EXECUTION_STATE.md` sections beside it and the CI fix described below is the 102nd, pushed straight after it with the same
four gates run on it.

| commit | subject |
| --- | --- |
| `f2137be9` | One middleware alias per key: `bootstrap/app.php` declared `storefront.wallet` twice (#301) |
| `6bcec74f` | The account-closing commission question reads the settlement rows, not a column that does not exist (#308) |
| `8d053cc5` | Write the admin un-pay question out for the owner, where its register row said it already was (#283) |

Each of the three was pushed on its own, and the branch ref was read back from GitHub and found equal to local after each
push. None of their runs completed: **each push cancels the previous run**, and the twelve most recent runs on this branch
all read `cancelled` -- `e0a481ca`, `7d63da80`, `643ff5e3`, `d44532df`, `ce58a497`, `1d1bd43b`, `29ce1b86`, `a5b103c9`,
`1165604d`, `f2137be9`, `6bcec74f`, and the run on `8d053cc5` which this pass's own push will cancel in turn. A job can still
fail before its run is cancelled, which is how `a5b103c9`'s two MySQL 8 failures were reported at all. That is this handoff's one open item, and it is addressed at the end.

## What the three passes did

**#301 — the duplicate alias.** `bootstrap/app.php` declared `'storefront.wallet'` twice, lines 178 and 181. PHP resolves a
duplicate literal key silently, last writer winning, and both wrote the same class, so nothing behaved differently. It was
proved rather than assumed: the application was booted and `router->getMiddleware()` dumped with the duplicate and without
it -- **identical, 49 aliases either way**. The fix is one deleted line; the pass's value is the guard,
`EveryMiddlewareIsWiredTest::test_no_middleware_alias_is_declared_twice()`, which reads every alias line out of the file and
counts them. Tooth: with the line put back it fails naming `0 => 'storefront.wallet'`.

**#308 — a predicate that refused nothing.** `ClosesASellerAccountOnlyWhenNothingIsOutstanding::adminCommissionIsCleared()`
compared a sum of commission against `SellerWallet::...->admin_commission`. **`seller_wallets` has no such column.** The
right-hand side was `null ?? 0`, every comparison was `$sum >= 0`, and a seller could close their account with the platform's
commission on a delivered order unpaid, leaving their coupons live. It now asks the question the monitoring panel already
asks (`PaymentsPanel::codNotDisbursed()`, finding F7): does a **delivered** order of this seller's have a transaction row that
is not yet `disburse`? `commission_given` was ruled out by measurement -- nothing clears a `hold` row when an order is
cancelled or returned, so a wallet-figure comparison would hold such an account open for ever. Tooth: the old comparison put
back fails **4 of the 22** tests.

**#283 — a citation with nothing behind it.** The one `OPEN` row of the refusal census cited
`OPEN-FINANCIAL-DECISIONS.md`, and that document **held no entry for it**. New section 12 is that entry: the four surfaces
measured (vendor panel `:906`, seller API v3 `:690`/`:783` and v2 `:449` all refuse with the same key; admin
`OrderController::updatePaymentStatus:1094` writes it), what an un-paid order then costs (the download refused, a courier
dispatched to collect the whole amount in cash), and three costed options. The recording half of G-14 needed no decision and
was already built (`OrderPaymentStatusByHand`), which the row now says.

## The CI red, and what it was

Thirteen of the sixteen queued PR notifications were the known `Deployment overlay (artifact, deploys nothing)` failure --
OWNER_DECISION_REGISTER section 0 row 12, already reported once on PR 229 as the rules require, and not re-reported. The other
two were real: **`Fulfillment + security tests, MySQL 8` (job 151756523708) and `Fulfillment, security and customer tests,
MySQL 8` (job 151756523888)** of run 49318815231, head `a5b103c9`. Both logs were downloaded and read. Each shows **exactly
one** failure, the same test, in 8,116 tests and 78,375 assertions:

```
1) Tests\Feature\Security\SellerStatusAccessTest::test_an_approved_seller_signing_in_on_the_app_is_given_the_setup_guide
Failed asserting that two arrays are identical.
-    'add_new_product' => 0,          (expected, second position)
+    'add_new_product' => 0,          (actual, fourth position)
```

**It is not the application.** `shops.setup_guide_app` is a native `json` column (`2025_05_19_125200`), and MySQL's JSON type
**normalises an object's keys** instead of storing the bytes it was handed: sorted by length, then by value. The writer,
`v3/seller/auth/LoginController::startTheSetupGuide()`, writes `shop_setup, add_new_product, order_setup, withdraw_setup,
payment_information`; MySQL hands back `shop_setup, order_setup, withdraw_setup, add_new_product, payment_information` --
10, 11, 14, 15, 19 characters, that rule exactly. SQLite's `json` is TEXT and the bytes survive. **The local server is MariaDB
10.11, whose `json` is `LONGTEXT` with a check constraint, so the bytes survive there too** -- the red cannot be reproduced on
this container at all, and the MySQL 8 job is the only place it exists.

`assertSame` over an associative array compares key order. Nothing in the application reads these keys in order:
`SellerController::updateSetupGuideApp()` decodes the object, sets one key **by name** and writes it back, and the panel's own
guide is built in `app/Utils/panel-helpers.php`, not from this column. So the assertion drops the one property the storage
owns and keeps both the key set and the types: `ksort($guide)` against a ksorted literal, with `assertIsArray` ahead of it so
a column holding no object still fails legibly rather than raising a `TypeError` inside `ksort`.

**The family was swept, and this is the only site.** The other 30-odd `json_decode` comparisons in `tests/` are immune by
construction: single-key objects (order cannot differ), JSON **arrays** (MySQL reorders object keys, never array elements),
scalar reads of one key, or values read from a file or from rendered HTML rather than through a column. No census was built,
because a census of one row is a sentence.

## Completed, with evidence

| pass | commit | tests run on it |
| --- | --- | --- |
| #301 | `f2137be9` | `tests/Unit/Architecture tests/Unit/Ci` -- 1,088 tests, 79,855 assertions, 0 failures, 150 skipped |
| #308 | `6bcec74f` | Catalog, Currency, Security, Storefront, Wallet + Unit -- 14,004 tests, 141,263 assertions, 0 failures |
| #283 | `8d053cc5` | ten Feature directories + Unit -- 16,803 tests, 154,653 assertions, 0 failures, 239 skipped |

All four gates (`leak-guard`, `arabic-review-guard`, `documentation-only-change`, `language-files-unchanged`) were run on each
of the three commits after it was made and before it was pushed, and all four were green each time. The migration register was
rebuilt after #308: no drift.

## Modified in the commit this handoff travels in

- `tests/Feature/Security/SellerStatusAccessTest.php` -- the order-free assertion and the docblock recording the measurement.
- `docs/gcc/EXECUTION_STATE.md` -- four new sections, the twenty-first to twenty-fourth passes.
- `docs/gcc/handoffs/2026-12-14-1930-round-20-three-closed-cards-and-the-one-ci-red.md` -- this file.

## Missing, and what is next

1. **No CI run on this branch has completed since the round began**, because every push cancels the previous run --
   thirteen consecutively. Round 20's application and test work ends at `a681f666`, which this handoff travelled in; two
   documentation commits followed it (`73e09964`, correcting my first reading of card #310, and the one correcting this very
   item, which had called `a681f666` the round's last commit). **The run to read is whichever one is on the branch's current
   head** -- no claim that a given commit is the final one survives the next push, so the rule is stated about the head
   rather than about a SHA. The tree a completing run measures must be the tree that merges.
2. Round 20 then merges to main as PR 229, on that run's evidence, and not before it.
3. **Card #310, opened by this pass and not started**, with a correction of my own first reading of it. I first wrote that
   nothing reads the tables a single test file builds inline. **That was wrong.**
   `InlineTablesDoNotDivergeFurtherFromProductionTest` reads exactly those, as a census of **316 divergences over 119 files**
   whose per-file counts may fall and never rise, and both files below are in it. Nothing was unseen.
   What this pass adds is a **second cost** for one of that census's four named groups. Its own reason for caring about
   *"31 `text` and 1 `longText` where production declares `json`"* is that MySQL validates a `json` column and refuses what
   does not parse. This red is the other direction: a `text` column does not **normalise** an object's keys and a `json`
   column does, so a fixture of the wrong kind **hides** an order-sensitive assertion MySQL would fail. Measured with the
   census's own scanner: **32 declarations across 23 files and 19 distinct columns** -- widest
   `withdraw_requests.withdrawal_method_fields` (5 files), `chattings.attachment` (3), `reviews.attachment` (3), and
   `shops.setup_guide`/`setup_guide_app` (2 each, in `VendorPanelTestCase:123-124` and `VendorShopOwnershipTest:116-117`).
   The caution the card carries: the conversion is not purely mechanical, because a real `json` column makes MySQL and
   MariaDB validate every write, so each column must be read against what the tests write before its declaration changes.
4. The 358-key spelling backlog (#298's family) is still open.

## First executable next step

```
gh api repos/fullstackfull/lavkoo/actions/runs?branch=claude/r20-the-stock-census-main-went-red-on-179717513021789 \
  --jq '.workflow_runs[0] | "\(.id) \(.head_sha[0:8]) \(.status) \(.conclusion)"'
```

Read the run on the head this handoff's commit creates. When it reports, the only failure that may stand is
`Deployment overlay (artifact, deploys nothing)`; anything else is a red to fix before the merge.
