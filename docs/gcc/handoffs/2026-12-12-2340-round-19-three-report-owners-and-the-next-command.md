# Handoff — round 19: three report owners, and the first command the next session runs

Written 2026-12-12, late. Every SHA, run id and job name below was read back from GitHub with
`gh api`, not from this session's memory. Nothing here is a secret, a credential or a hostname.

## 1. The last pushed commit, confirmed from GitHub

| | |
|---|---|
| Repository | `fullstackfull/lavkoo` |
| Branch | `gcc/r19-finish-the-remaining-code` |
| Branch tip | `e92ca19864adc09137a7252ada91b4681c6700dc` |
| Confirmed with | `gh api repos/fullstackfull/lavkoo/git/ref/heads/gcc/r19-finish-the-remaining-code --jq .object.sha` |
| Local HEAD | the same 40 characters; `git status` is clean |
| Ahead of `main` | 198 commits, 638 files, +63,653 / −7,019 |
| Pull request | [228](https://github.com/fullstackfull/lavkoo/pull/228) — open, **draft**, base `main`, 198 commits, 638 files |
| Previous handoff's tip | `e223b295`; the 48 commits since it are listed in `docs/gcc/EXECUTION_STATE.md` |

No force push, no reset, no history rewrite, nothing deleted. `main` is untouched.

## 2. What this stretch finished

Three reports in the admin and vendor panels were totalling the same money in more than one
place, and the copies disagreed. Each is now one owner, with the old shapes kept as test teeth.

**`3296d7f6` — the transaction report's three owners.** The screen, its summary PDF and the
per-order PDF each worked out the same figures, and the two documents did not total the
columns the screen shows. Collapsed behind one owner; the documents now print the screen's
own columns. Guarded by
`tests/Feature/Reports/ASummaryOfTheTransactionReportTotalsItsOwnColumnsTest`.

**`e92ca198` — the expense report's five implementations, and the fifth copy no route could
reach.** The card said "a screen, a document and an Excel sheet each total it". Reading the
code showed **five** implementations, and that the Excel sheets total nothing at all — they
hand rows to a view. What was measured, and what was done:

- A new owner, `app/Services/Admin/Reports/ExpenseReportService::expenseBorneBy()`, returns
  the six figures the surfaces print, from one pass over the orders.
- Three **live** surfaces now read it: the routed operator screen and its document (through
  `ExpenseTransactionReportController::getExpenseTransactionSummary`), the vendor screen and
  the vendor document. The blade keys are unchanged, so no view was touched.
- The routed operator surface was **double-counting**: a free-delivery coupon it bore was
  added to the free-delivery figure *and* to the coupon-discount figure, so the total printed
  it twice. It is counted once now.
- The **fifth copy** — 473 lines in `app/Http/Controllers/Admin/TransactionReportController.php`,
  lines 655–1125, eleven methods — is deleted. Two independent proofs that nothing could
  reach it: `routes/admin/routes.php:1002-1017` puts all four expense routes under
  `ExpenseTransactionReportController`, and `app/Services/Staff/StaffOrderRoutes.php:272-284`
  lists the same four expense methods under that controller and none under this one. The two
  imports the deletion orphaned went with it.
- Two vendor-document divergences were found and are **unreachable** from data this code
  writes: `app/Utils/OrderManager.php:1004-1013` sets `is_shipping_free` only inside the block
  that also sets `extra_discount` and the bearer, and `:1055` sets an in-house order's bearer
  to `admin` unconditionally. Written down rather than "fixed".
- Guarded by `tests/Feature/Reports/OneExpenseFigureForTheScreenAndItsDocumentTest`
  (11 tests, 48 assertions), including three source censuses: that no surface accumulates an
  expense figure of its own, that the deleted copy stays deleted while the routed one keeps
  its staff entries, and that every `$data[...]` each document's view reads is a key its own
  controller hands it.
- `tests/Feature/Reports/StableReportPaginationTest`'s census moved 12 → 11 paginated report
  screens, with the reason written into its docblock: the twelfth was the deleted screen.

**Earlier in the same stretch** (each already recorded in `EXECUTION_STATE.md`): `d6ba7c60`
a reminder repeated after a run that died between the claim and the send; `1189b918` a
correction — the star facet is handed rows and costs no query, only its UI was missing;
`e1071846` six red CI jobs from one fixture; `5eb513c3` the database-emptying test's unused
safety guard and the 29 rollbacks nobody had walked.

## 3. Files this stretch changed

`e92ca198`, nine files, +492 / −544:

| File | What |
|---|---|
| `app/Services/Admin/Reports/ExpenseReportService.php` | **new**, the one owner (113 lines) |
| `app/Http/Controllers/Admin/ExpenseTransactionReportController.php` | reads the owner; `getExpenseTransactionSummary` is no longer `static` |
| `app/Http/Controllers/Vendor/TransactionReportController.php` | screen and document both read the owner |
| `app/Http/Controllers/Admin/TransactionReportController.php` | −473, the unreachable fifth copy |
| `tests/Feature/Reports/OneExpenseFigureForTheScreenAndItsDocumentTest.php` | **new**, 11 tests / 48 assertions |
| `tests/Feature/Reports/StableReportPaginationTest.php` | census 12 → 11 with its reason |
| `docs/gcc/EXECUTION_STATE.md` | pass 127 |
| `docs/gcc/tracker/axis-m-security-tests-and-deployment.md` | the duplicate-net row, extended with what was measured |
| `docs/gcc/MIGRATION_REGISTER.md` | regenerated; the new test file moves a migration's count |

## 4. The last test results

Every figure below was produced in this container, on SQLite unless named otherwise, with
PHP 8.3.6 and PHPUnit 11.5.55.

| What was run | Result |
|---|---|
| `tests/Feature/Reports/OneExpenseFigureForTheScreenAndItsDocumentTest` alone | 11 tests / 48 assertions, green |
| `tests/Feature/StaffScope` + `tests/Unit/Architecture` | 1,337 / 23,371, 162 skipped, green |
| `tests/Feature/Reports` + `tests/Feature/Queue` | 161 / 832, 13 skipped |
| the three tracker guards | 19 / 414, green |
| **the local net** — `tests/Feature/{Queue,Reports,StaffScope,Storefront}` + `tests/Unit/{Architecture,Ci}` | **7,915 tests / 133,626 assertions / 179 skipped in 27m 11s, 1 failure** |
| the two files that failure named, alone afterwards | 15 / 61, green |
| the four gates on `e92ca198` | all exit 0 |

**The net's one failure, and why it is not a defect.** `StableReportPaginationTest::test_every_paginated_report_screen_orders_by_something_unique`
asserted 11 against 12. PHPUnit loads every test class when the run starts, and that file was
corrected to 11 *during* the run — so the copy in memory was the stale one. Run alone
afterwards, with `CiLanguageFilesStayUnchangedTest`, both are green: 15 tests / 61 assertions.

**A red that was concurrency, now settled.** `tests/Unit/Ci/CiLanguageFilesStayUnchangedTest`
failed once in an earlier run that overlapped the net. `Tests\TestCase` remembers and restores
`resources/lang` after every test, so two PHPUnit processes each restoring it interfere. It is
green both inside the net's single process and alone. **Do not run two PHPUnit processes at
once in this repository.** `resources/lang` was left untouched and the
`language-files-unchanged` gate passes.

**CI.** Run [49040291578](https://github.com/fullstackfull/lavkoo/actions/runs/49040291578) on
`e92ca198` was the first run carrying both new report test classes. It was still running when
this was written; at that point 10 jobs green, 2 red, 2 skipped, 51 queued or running, and the
two reds were the pair in section 6, red by design. The push that carries this handoff cancels
it — that is what this branch's workflow does on every push — and starts
[49041610126](https://github.com/fullstackfull/lavkoo/actions/runs/49041610126) on `f7d57780`,
which carries the same test classes. **No completed green run is cited yet**, so the roughly 105
MET rows and the ALTER walk still wait on one. Section 7 resolves the newest run rather than
naming one.

## 5. What is still missing, named exactly

**Named by this stretch's own measurements**, each a task of its own:

1. The expense report's four **query-shape** differences, which collapsing the arithmetic did
   not touch: the operator table query has `'coupon_discount_bearer' => 'inhouse'` commented
   out while its totals query keeps it; the routed operator query asks for no disbursed
   transaction where the vendor's does; its referral is summed per order over a query that
   requires an in-house coupon or admin free delivery, so a pure referral order's discount is
   not counted; and the vendor document query lacks its screen's
   `orWhere('coupon_discount_bearer', 'seller')`.
2. The vendor expense **chart** line, a sixth place that totals the same money, in SQL
   (`selectRaw` per day). Collapsing it into PHP would mean loading every order — a different
   question from a summary figure.
3. The operator Excel export computes a `$referral_Discount` it never uses.

**Still outstanding from earlier passes** (all recorded in the tracker, none started):

- The duplicate net's next rows: 1,158 shared runs `ProductAddRequest::after` ↔
  `ProductUpdateRequest::after`; 1,078 and 1,027 the v3/v2 seller product add ↔ update; 988
  the two panels' `updateStatus`; then 615, 557, 547, 510, 492.
- `ProductService::variantFromTheFieldsPostedFor()`, deferred by name.
- The 56 non-paging methods of the `$request->offset` / `$request->limit` sweep.
- ~955 fixture-versus-production nullability divergences.
- 1,198 keys with no translated text, and `paid_amount_is_less_than_total_amount` missing from
  `ae` and `es` — **the owner's wording decision, not a session's**.
- `POSService::UpdateSessionWhenCustomerChange()` overwriting a held counter's lines — an
  owner design decision.
- The shared variant/price extraction between `Web\CartController::addToCartPhysicalProduct()`
  and `CartManager::addToCartPhysicalProduct()`.
- The three-column `users` fixture in `WalletTables::create()`.
- The three coupon census rows CLAUDE.md forbids touching, and
  `OrderManager::getTotalCouponAmount()`'s `min_purchase > eligible total` condition, which
  must not change.
- `docs/gcc/OPEN-FINANCIAL-DECISIONS.md`: the loyalty point price, the courier settlement
  currency and refund behaviour are the owner's, and are not to be assumed.

**Waiting on a run, not on code:** roughly 105 MET rows and the ALTER walk of `5eb513c3` still
need a completed green CI run to cite.

## 6. The two CI jobs that are red by design

Every `pull_request` run on this branch, and on PRs 209–225 before it, ends with exactly two
red jobs:

- `Deployment overlay (artifact, deploys nothing)`
- `What this change asks of a deployment`

`docs/gcc/BRANCH_PROTECTION.md:39` records the first as **never required** and red by design
for any branch that is not the baseline hotfix line; `docs/gcc/CI_PER_HEAD.md` shows the pair
red across those PRs. They report deployment-phase facts — file deletions an overlay cannot
perform, `Modules/` files outside the application directories — not code defects. Both are
**skipped**, not run, on a `workflow_dispatch` run, because each is guarded by
`if: github.event_name == 'pull_request'`. A new session should expect them and not chase them.

## 7. The first executable step for the next session

Read the branch run for the current tip, and flip only what it proves:

```bash
cd /home/user/lavkoo
RUN=$(gh api 'repos/fullstackfull/lavkoo/actions/runs?branch=gcc/r19-finish-the-remaining-code&per_page=5' \
  --jq '[.workflow_runs[] | select(.event == "pull_request")][0].id')
gh api "repos/fullstackfull/lavkoo/actions/runs/$RUN" \
  --jq '"\(.id) \(.head_sha) \(.status)/\(.conclusion // "-")"'
gh api "repos/fullstackfull/lavkoo/actions/runs/$RUN/jobs?per_page=100" \
  --jq '.jobs[] | select(.conclusion == "failure") | "RED \(.name) job=\(.id)"'
```

It resolves the newest run rather than naming one, on purpose: `.github/workflows/ci.yml:23-27`
cancels an in-progress run for the same ref on a `pull_request` event, so **every push to this
branch cancels the run before it**. Run 49040291578, on `e92ca198`, was the first carrying both
new report test classes and was cancelled by the push that carries this handoff; the push itself
started 49041610126 on `f7d57780`, which carries the same classes and this record.

Two reds are expected — the pair in section 6. Any third red is this branch's own and is the
next thing to fix.

After it: take the next duplicate-net row (`ProductAddRequest::after` ↔
`ProductUpdateRequest::after`, 1,158 shared runs) the same way the three report rows were
taken — read both sides, write the characterization test first, then one owner.

## 8. House rules this session worked under

- The four non-test gates, run **after** committing, from the repository root:
  `php scripts/ci/leak-guard.php --base=origin/main`,
  `php scripts/ci/arabic-review-guard.php --base=origin/main`,
  `php scripts/ci/language-files-unchanged.php` (no base argument), and
  `php scripts/ci/documentation-only-change.php --base=origin/main` (always exits 0; its
  printed `true`/`false` is the answer, and it is `false` for this branch).
- `php docs/gcc/tools/which_tests_name.php <changed files>` prints the local test net
  mechanically. A changed `tests/` file yields no lookup, so only non-`tests/` files drive it.
- `php docs/gcc/tools/build_migration_register.php` regenerates `docs/gcc/MIGRATION_REGISTER.md`.
- `graphify` answers structural questions before any grep: `graphify def NAME`,
  `graphify callers NAME`, `graphify query "<question>"`. **Commit nothing that
  `graphify update .` writes** — it drops community names. Run `graphify cluster-only . --no-viz`
  before committing, and check
  `python3 -c 'import json; print(len(json.load(open("graphify-out/.graphify_labels.json"))))'`
  has not gone down.
- `ping` is not installed and a foreground `sleep` is blocked. To wait on a long run:
  `pid=$(pgrep -f "[p]hpunit ..." | head -1); timeout 170 tail -f --pid="$pid" /dev/null`.
- `Tests\TestCase` runs no migrations: every test builds its own tables, and `resources/lang`
  is remembered and restored after every test. Two PHPUnit processes at once both touch
  `resources/lang`, so **do not run two**.
- Still forbidden without separate owner approval: merging into `main` outside the standing
  pre-approval's conditions, production deploy or release, production database access,
  migration, export or backup, real payments or shipping, credential rotation, force push or
  history rewrite, destructive financial or data changes, and weakening any security gate.
