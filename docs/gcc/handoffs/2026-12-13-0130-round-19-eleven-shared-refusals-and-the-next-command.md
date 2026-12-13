# Handoff — round 19: eleven refusals two product forms made twice, and the next command

Written 2026-12-13, early. Every SHA, run id and job name below was read back from GitHub with
`gh api`, not from this session's memory. Nothing here is a secret, a credential or a hostname.

## 1. The last pushed commit, confirmed from GitHub

| | |
|---|---|
| Repository | `fullstackfull/lavkoo` |
| Branch | `gcc/r19-finish-the-remaining-code` |
| Branch tip | `db56f086f3d87eaa969371196bbbc85e050c1652` |
| Confirmed with | `gh api repos/fullstackfull/lavkoo/git/ref/heads/gcc/r19-finish-the-remaining-code --jq .object.sha` |
| Local HEAD | the same 40 characters; `git status` is clean |
| Ahead of `main` | 201 commits, 642 files, +64,721 / −7,327 |
| Pull request | [228](https://github.com/fullstackfull/lavkoo/pull/228) — open, **draft**, base `main`, 201 commits, 642 files |
| Previous handoff's tip | `3237858c` |

No force push, no reset, no history rewrite, nothing deleted. `main` is untouched.

## 2. What this stretch finished

**The duplicate net's largest pair in the repository, taken without collapsing the half that must
stay twice.** `ProductAddRequest::after()` (264 lines) and `ProductUpdateRequest::after()` (320)
shared **1,192 normalised runs**, and four earlier passes had each taken one defect out of them and
left the bodies alone.

- The two methods are NOT one method twice. The edit form reads the stored row on purpose — the
  stored `images` in place of the add form's `existing_images`, a `color_image` JSON diff in place of
  a tally of posted colour pictures, and `variant_key` set arithmetic against
  `$product->digitalVariation` so only a NEW digital combination is asked for a file. Collapsing them
  would be a defect, and a test now says so by name.
- **ELEVEN** blocks were byte-identical in both, ignoring indentation. Ten were read by hand. The
  eleventh — the 13-line `digital_product_price` loop — was found only after those ten had moved, by
  putting the two remaining bodies through a longest-common-run comparison. Reading found ten of
  eleven; the machine found the one reading missed.
- They now live in `app/Http/Requests/Concerns/RefusesWhatBothProductFormsRefuse`, one private method
  each, called in the same order and the same place in both forms. The trait declares the two
  collaborators it borrows (`theDiscountOff`, `getTaxSystemType`) as abstract requirements, so a class
  that takes it without `ReadsThePostedDiscount` and `VatTaxManagement` fails to compile rather than
  failing when a product is posted.
- The pair falls from 1,192 shared runs to **116**, out of the tool's top 40 (floor 247). The two forms
  lose 344 lines and gain 26.

**The order of work is the point, and it is the reason this one is safe.** The characterization test was
written and proved green on the UNEXTRACTED code first. The first extraction attempt then captured the
description block with a regex that closed at the `else`, leaving `if (empty($cleanedDescription))`
behind in both forms reading a variable that no longer existed — and `empty(null)` is true, so every
post on both forms was refused for `description`. The test reported 12 failures, all three
production-side files were reverted, and the extraction was redone against explicit brace-balanced
ranges located by their whole stripped content. Had the test been written after, that would have
shipped.

## 3. The files this stretch changed

| File | What |
|---|---|
| `app/Http/Requests/Concerns/RefusesWhatBothProductFormsRefuse.php` | NEW, 296 lines: the eleven refusals and two private accessors |
| `app/Http/Requests/ProductAddRequest.php` | −186: the eleven blocks replaced by eleven calls |
| `app/Http/Requests/ProductUpdateRequest.php` | −184: the same eleven, its own half untouched |
| `tests/Feature/Catalog/TheTwoProductFormsRefuseTheSamePostTheSameWayTest.php` | NEW, 217 lines: 14-post provider over both real request objects, plus two controls |
| `tests/Unit/Architecture/TheTwoProductFormsRefusalsHaveOneOwnerTest.php` | NEW, 177 lines: the source census |
| `docs/gcc/EXECUTION_STATE.md` | pass 128 |

## 4. Test results

| What | Result |
|---|---|
| `TheTwoProductFormsRefuseTheSamePostTheSameWayTest` alone, BEFORE the extraction | 17 tests / 40 assertions, OK |
| the same class, AFTER the extraction | 17 tests / 40 assertions, OK — the pass's one load-bearing measurement |
| with `TheTwoProductFormsRefusalsHaveOneOwnerTest` | 22 / 131, OK |
| the local net the tool names (`tests/Feature/Catalog Security StaffScope Storefront`, `tests/Unit/Architecture Ci Localization`) | **13,485 tests / 154,740 assertions / 185 skipped, 1 failure** |
| that one failure | `ADiscountThatIsNotAFigureIsRefusedNotCrashedTest::test_both_forms_ask_the_one_reader_and_neither_still_passes_the_post_on_untouched` — the pass-87 source census, whose four call sites moved into the concern. Widened, not weakened; 18 / 36 green |
| `tests/Feature/Catalog` with `tests/Unit/Architecture` re-run in full afterwards | **1,337 tests / 4,492 assertions / 152 skipped, OK** |
| the four gates on `db56f086` | all exit 0 — leak-guard, arabic-review-guard, language-files-unchanged, and documentation-only-change printing `false` |
| mechanical check of the move | each of the eleven calls expanded back inline matches its form's own `HEAD` text stripped of indentation: 327/327 and 390/390 |
| `php -l` | clean on all five files |

No production file changed after the 13,485-test net ran; the only edits after it were the two test files above.

## 5. What is still missing, by name

- **No completed green CI run is cited for this branch yet.** Every push cancels the run before it
  (`.github/workflows/ci.yml:23-27` cancels in-progress runs for the same ref on a `pull_request`
  event), so ~105 MET rows and the ALTER walk of `5eb513c3` still wait on one. A `workflow_dispatch`
  run survives pushes and skips the two deployment jobs.
- The expense report's four query-shape differences, its SQL chart line that totals the same money a
  sixth time, and the operator Excel export's unused `$referral_Discount` (pass 127 named all three).
- Task cards opened by this stretch and not started: #240 (a catalog fixture declares three of
  `system_tax_setups`' eight columns and shadows the correct shape when it runs first), #241 (nine
  inline copies of `digital_product_variations`), #242 (the v3 seller product add/update pair, the
  net's new largest at 1,078).
- The 56 non-paging methods of the `$request->offset`/`$request->limit` sweep; ~955 fixture/production
  nullability divergences; 1,198 keys with no translated text; `POSService::UpdateSessionWhenCustomerChange()`
  overwriting a held counter's lines (an owner design decision).

## 6. The two red CI jobs that are red by design

`Deployment overlay (artifact, deploys nothing)` and `What this change asks of a deployment` are
recorded as NEVER REQUIRED at `docs/gcc/BRANCH_PROTECTION.md:39` and are red on every branch that is
not the baseline hotfix line; `docs/gcc/CI_PER_HEAD.md` shows the pair red on PRs 209–225. Pull
request 228 already carries one comment explaining the family
(https://github.com/fullstackfull/lavkoo/pull/228#issuecomment-7652243105), so no second one is owed.

## 7. The first command the next session runs

Resolve the newest `pull_request` run for the branch rather than naming one, because the run named in
any handoff is cancelled by the push that commits it:

```bash
cd /home/user/lavkoo
RUN=$(gh api 'repos/fullstackfull/lavkoo/actions/runs?branch=gcc/r19-finish-the-remaining-code&per_page=5' \
  --jq '[.workflow_runs[] | select(.event == "pull_request")][0].id')
gh api "repos/fullstackfull/lavkoo/actions/runs/$RUN" \
  --jq '"\(.id) \(.head_sha) \(.status)/\(.conclusion // "-")"'
gh api "repos/fullstackfull/lavkoo/actions/runs/$RUN/jobs?per_page=100" \
  --jq '.jobs[] | select(.conclusion == "failure") | "RED \(.name) job=\(.id)"'
```

Then take task #242, in the order #239 proved: read both bodies and decide what is each method's own
BEFORE writing anything; find the shared blocks with a longest-common-run comparison, not by eye;
write the characterization test FIRST and prove it green on the unextracted code; extract; re-run for
the SAME numbers; add a source census; and prove the move mechanically by expanding each new call back
inline and diffing against the method's own `HEAD` text stripped of indentation.

## 8. The house rules this branch runs on

- **Four gates, run AFTER committing**: `php scripts/ci/leak-guard.php --base=origin/main`,
  `arabic-review-guard.php --base=origin/main`, `language-files-unchanged.php` (no base argument; it
  scans the WORKING TREE, so run it with no phpunit process alive or it reports a transient write),
  `documentation-only-change.php --base=origin/main` (always exits 0; its printed `true`/`false` is the
  answer, and it is `false` for this branch).
- **The local net is mechanical**: `php docs/gcc/tools/which_tests_name.php <changed files>` prints the
  directories to run. A phpunit run that prints no `Tests:` line ran nothing, whatever it exited with.
- **Never two phpunit processes at once.** `Tests\TestCase` remembers and restores `resources/lang`
  around every test, so two processes each restore the other's file and the language-files census goes
  red for no defect.
- **`graphify update .`** keeps a session's own graph answering but LOSES names from
  `graphify-out/.graphify_labels.json`; run `graphify cluster-only . --no-viz` before committing, check
  the label count has not gone down, and commit nothing from `graphify-out/` but
  `GRAPH_REPORT.md`, the named communities and the labels file.
- **`ping` is not installed and foreground `sleep` is blocked.** To wait on a run:
  `pid=$(pgrep -f "[p]hpunit ..." | head -1); timeout 170 tail -f --pid="$pid" /dev/null` in a loop.
- **Forbidden without separate owner approval**: merging into `main` beyond the standing
  pre-approval's conditions, production deploy or release, production DB access, real payments or
  shipping, credential rotation, force push or history rewrite, destructive financial or data changes,
  and weakening any security gate. G0 stays open.
