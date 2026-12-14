# Round 20 handoff — the reader's list regenerated, one judge for a coupon's figures, and the ceiling CI found

**Repository:** `fullstackfull/lavkoo`
**Branch:** `claude/r20-the-stock-census-main-went-red-on-179717513021789`
**Draft pull request:** 229 (base `main`)
**Head at the time of writing: `0e1f473ef6de787da8736add43b127bc19176ba2`**, read back from GitHub with
`gh api repos/fullstackfull/lavkoo/git/ref/heads/<branch>` and equal to local, 83 commits ahead of the branch point `75cf9f0d`.
**Previous head:** `f6a8a2252a29c96141e227ae222ab3ae5d34adf6` (passes 11-12).

This handoff covers passes **13, 14 and 15** of round 20. All three are recorded in full in `docs/gcc/EXECUTION_STATE.md`; this
file is the short form, plus what is still open and the next executable step.

## What these three passes did

**Pass 13 (card #294), `fce7c762f0345450d9d94038e02b4b97b173c780`** — the Arabic reader's list could not be kept current, and
had three merges of landed text filed as this branch's open work.

  * `docs/gcc/tools/list_arabic_strings.py` takes `--head <number>=<revision>`: one pull request's head is read from a local
    revision instead of its remote ref, which breaks the circle where a line reaches the list only after the push that
    `arabic-review-guard.php` refuses until the line is on the list. The run says which number was read from where.
  * `scripts/ci/arabic-review-guard.php` asks a SECOND question: every added Arabic line the BASE already holds must be filed
    in the merged part of the list, not under `## Open pull requests`. On the pre-change file that is exit 1 with 38 findings.
  * `docs/gcc/ARABIC_TEXT_FOR_REVIEW.md` regenerated: 744 -> 706 lines, part 2 now `--merged 7df7b0f0..47b612a9` (158 lines in 4
    merges, was 120 in 3), part 3 the 2026-12-14 run (75 lines in 2 pull requests, was 99 in 1), and both hand-written sections
    deleted.
  * Seven teeth; 13 + 3 + 8 tests green; the 21-file mechanical net at 179 tests / 6,788 assertions.

**Pass 14 (card #295), `8d84f16a4ffd1b4e235cc8d4a9c111c74c6270d3`** — six screens write a coupon's `discount` and
`min_purchase`, and the two rules that judge them were asked by two.

  * `app/Services/Coupon/CouponFigures` is the one judge (a translation key or null). The vendor panel's service asks both
    questions; the admin panel's two actions now ask both where they had an inline copy of one; the seller API's two ask the
    PERCENTAGE ceiling, which they had neither of.
  * The money was the percentage: `discount_type=percentage, discount=150` was writable from four of the six, and with the
    shipped setting (`gcc.coupons.percentage_of_the_eligible_total` off) a cart of 200 takes a discount of 300.
  * The amount rule is NOT added to the seller API. Round 15 measured that divergence, left it, and recorded it as the owner's
    question; a new case pins that the API still stores it, so this change cannot be read as having taken that question.
  * `EveryCouponWriterJudgesItsFiguresTest`: 8 tests / 50 assertions through the real route of each of the six.
    `tests/Feature/Coupon` green at 193 / 566. Three teeth.
  * `EveryPostedFigureNoRuleSetNamesIsAccountedForTest`'s NOT_YET_READ register is emptied in the same commit, as its own
    failure message asks: its last three lines were these comparisons.

**Pass 15 (card #296), `0e1f473ef6de787da8736add43b127bc19176ba2`** — the first CI run of this round that was allowed to finish
rather than being superseded found one failure in 6,573 tests, and it was a register this branch had made stale.

  * `d42b91cf` moved six fixtures' inline `taxes` onto `TaxesTable::createOnceAndWiden()`, which carries production's
    nullability, so six of `FixturesKeepProductionsNullabilityTest`'s per-file CEILINGS described files that had improved past
    them. Measured: 942 divergences live (laxer 696, stricter 246) against the register's 948 = 702 + 246. Two rows lowered with
    a dated note, four deleted at zero, both totals brought down.
  * Why it escaped: the net looks up a changed file's ancestor directories but only those with a slash, because a bare
    top-level name is also a config key, a disk name and a role name here -- `'app'` selects 125 test files, which is why the
    rule was rejected in an earlier pass. Both fixture censuses hold `private const TREE = 'tests'`, the one needle the rule
    forbade.
  * Measured 2026-12-14: `'tests'` quoted appears in 18 test files and all 18 WALK that tree, with no other reading of the word;
    `'app'` 125, `'public'` 60, `'routes'` 38, `'storage'` and `'database'` 29 each, `'config'` 26. So
    `BARE_TREES_THAT_ARE_ONLY_PATHS` holds `tests` alone, with that reading on the constant. The net's answer for a changed
    fixture goes 12 -> 26 and now holds both censuses.
  * `TheLocalTestNetFindsWhatNamesAChangeTest::test_a_changed_fixture_reaches_the_guards_whose_tree_is_the_whole_suite`, with
    the teeth of the rule it lifts asserted beside it (a change under `app/` still must not put `app` in the needles).

## Files these three passes changed

Pass 13: `docs/gcc/tools/list_arabic_strings.py`, `scripts/ci/arabic-review-guard.php`,
`docs/gcc/ARABIC_TEXT_FOR_REVIEW.md`, `tests/Unit/Ci/EveryArabicLineAddedIsOnTheReadersListTest.php`,
`tests/Unit/Ci/TheReadersListCanHoldALineBeforeItIsPushedTest.php` (new).

Pass 14: `app/Services/Coupon/CouponFigures.php` (new), `app/Services/CouponService.php`,
`app/Http/Controllers/Admin/Promotion/CouponController.php`,
`app/Http/Controllers/RestAPI/v3/seller/CouponController.php`, `app/Utils/OrderManager.php` (a docblock that was false),
`tests/Feature/Coupon/EveryCouponWriterJudgesItsFiguresTest.php` (new),
`tests/Feature/Coupon/AdminCouponMinimumMessageTest.php`, `tests/Feature/Coupon/CouponMessageKeysTest.php`,
`tests/Unit/Ci/EveryPostedFigureNoRuleSetNamesIsAccountedForTest.php`.

Pass 15: `docs/gcc/tools/which_tests_name.php`, `tests/Unit/Architecture/FixturesKeepProductionsNullabilityTest.php`,
`tests/Unit/Ci/TheLocalTestNetFindsWhatNamesAChangeTest.php`.

## Last test results

  * `tests/Feature/Coupon`: **193 tests, 566 assertions, 0 failures** (SQLite, PHP 8.3.6, PHPUnit 11.5.55).
  * **Pass 14's net was not run as the tool named it, and that is worth knowing.** `which_tests_name.php` answered all 1,529
    test files, because the diff touches `app/Utils/OrderManager.php` and `app/Services/CouponService.php`, whose helper chain
    runs through `tests/TestCase.php`, which every test extends. That run was started and stopped: after six minutes it was at
    531 of 28,379 tests, i.e. roughly five hours. `resources/lang` was checked clean after the kill (the hazard card #258
    measured). What ran instead was an honest substitute -- the ten files that name the changed classes DIRECTLY, plus the whole
    of `tests/Feature/Coupon` and `tests/Unit/Ci`: **817 tests, 82,795 assertions, 1 failure**, and that failure was the
    register emptied in the same commit.
  * Pass 15's net, as the tool named it: **36 files, 343 tests, 7,318 assertions, 0 failures** (72 seconds).
  * All four gates green on each of the three heads: `leak-guard`, `arabic-review-guard` (both questions),
    `documentation-only-change` (`false`), `language-files-unchanged`.
  * **CI run 49263289346 on `fce7c762`** (pass 13's head) is the only run of this round so far allowed to get past the early
    jobs; every run before it was cancelled by the next push. Two jobs failed: the standing
    `Deployment overlay (artifact, deploys nothing)`, which fails on every pull request of this round by design (owner decision
    register, section 0, row 12), and `Strict-mode tests, MariaDB 11.4.2 (fulfillment, costs and the rest)` (job 151562797061),
    whose single failure is the ceiling pass 15 fixed.
  * **CI run 49270045412 on `0e1f473e` is queued and has NOT been read.** Nothing in this handoff claims it is green.

## Still open, unchanged by these passes

  * **#287's decision (the owner's):** every installation upgraded through `14.0` stores `0` in all five throttle figures, so a
    stored zero is the normal state. Whether it means "the throttle is off" or should be refused with `min:1` is unresolved.
  * **The amount rule on the seller API (round 15's pin, re-read in pass 14):** the panels refuse an amount discount above the
    minimum purchase and the seller API stores it. Which surface is right is the owner's; both states are now pinned by a test.
  * Four of the five `*_is_required` throttle keys have no `sa` text; so does every label on that screen. Card #38 measured this
    condition programme-wide -- the `sa` locale is largely the humanised English key -- so it is a decision about scope, not a
    defect of one screen.
  * `seller_verification_documents` still has no migration in this repository, deliberately: its shape is in the installation
    dump, and a guessed migration would become the shape every fidelity guard compares fixtures against.
  * Merging round 20 to main waits on a green run of the round's final head.

## The next executable step

Read run 49270045412 when it reports:

```
gh api "repos/fullstackfull/lavkoo/actions/runs/49270045412/jobs?per_page=100" --jq '.jobs[] | select(.conclusion != "success" and .conclusion != "skipped") | "\(.conclusion // .status)  \(.name)  (\(.id))"'
```

Only `Deployment overlay (artifact, deploys nothing)` is expected to fail now that the ceiling is lowered. Then continue with
the next card: the remaining rows of `docs/gcc/tools/which_refusals_one_side_makes_alone.php` that have not been read
(`uploadDigitalFileAfterSell`, the four `Shipping/ShippingMethodController` actions,
`Promotion/ClearanceSaleController::updateDiscountAmount`, `DashboardController::getRealTimeActivities`,
`ProfileController::getUpdateView`, `POS/POSController::index`), saying of each whether it is "a role, a wording, or a check one
side never got" -- the census's own closing line. Two rows were read in this session and are a ROLE, not a missing check:
`Admin/Order/OrderController::orderReturnAmountToCustomer` and `::orderDueAmountSwitchToCOD` both validate
`order_id => required|exists:orders,id`, and the vendor's extra `Order_not_found` guards its own-order scope
(`seller_id => auth('seller')->id()`).

No secrets, credentials or personal data are in this file.
