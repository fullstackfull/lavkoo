# Handoff — round 19 merged, main went red on one census, and the next command

Written 2026-12-13, after pull request 228 merged and its own run was read job by job.

## 1. The last pushed commit, confirmed from GitHub

| | |
|---|---|
| Branch | `claude/r20-the-stock-census-main-went-red-on-179717513021789` |
| Head | `d99ce014aad47d9d08f9ca1a7f1047107837f2b3` |
| Confirmed | `git ls-remote origin refs/heads/claude/r20-the-stock-census-main-went-red-on-179717513021789` answered the same sha as `git rev-parse HEAD` |
| Pull request | [229](https://github.com/fullstackfull/lavkoo/pull/229), draft, base `main`, subscribed |
| `main` | `47b612a9dcddc11775d8a6556786fd30a57a8797` — the merge of pull request 228 |

**Round 19's branch is merged and gone as a place to work.** `gcc/r19-finish-the-remaining-code` is at `75cf9f0d`, pull request 228 merged it at 09:31:55Z, and `75cf9f0d` is an ancestor of `main`. Force-push is forbidden on this programme, so the branch was NOT restarted: this stretch's work sits on a new branch cut from the merged `main`, and `git diff origin/main...d99ce014` is exactly the two commits below and nothing else.

`claude/adoring-davinci-xtmecg`, the branch this session's own configuration names, was measured before it was used and is a round-15-era branch: 949 files and 94,152 deletions away from `main`. Pushing this work there would have meant merging that distance in. It was left alone.

## 2. What this stretch finished

**The red `main` carries.** Run [49072485470](https://github.com/fullstackfull/lavkoo/actions/runs/49072485470) on `75cf9f0d` reported **seven failing test jobs** — `Tests, SQLite (PHP 8.2, the-rest)`, `Tests, SQLite (PHP 8.3, the-rest)`, `Storefront tests, MySQL 8`, `Storefront tests, MariaDB 11.4.2`, `Marketplace and ledger tests, MySQL 8`, `Marketplace and ledger tests, MariaDB 11.4.2`, `Strict-mode tests, MariaDB 11.4.2 (fulfillment, costs and the rest)` — each with **exactly one** failure, and the same one in all seven:

```
Tests\Unit\Storefront\NoSecondStockEngineTest::test_only_two_services_of_the_chain_name_the_stock_figure_at_all
```

C-15's chain scan asks which files of `app/Services/Storefront` and `app/Services/Catalog` name `current_stock` at all — at the level of a mention and not of a write, deliberately — and requires the set to equal a named list. The set grew by `app/Services/Catalog/TheVariantsASellerFormPosts.php`, which this programme added in the hundred and thirty-sixth pass. It names the **posted field** of that name, the shelf a seller's form states when it posts no variants, and answers it as `stock_count` for the caller to write; it reads and writes no product row. So it is neither a second place that stores a quantity nor a second writer of the figure, and what it needed was the census entry and its reason. The list's docblock now also says why a file naming the posted field is on it, because the scan cannot tell a request field from a column and narrowing it so it could would reopen the hole that paragraph closed.

**A posted `lang` that is not a list, in all four seller product halves.** All four index the posted text lists by the position of the asked locale in `lang` (v3 674, 686, 1029, 1063; v2 230, 261, 453, 484) and `array_search()` declares its haystack an `array`. The validator above asks only `'lang' => 'required'`, and each half's own refusal return stands BELOW the indexing. Measured against all four:

| posted as `lang` | what the four halves did with it |
|---|---|
| `sa` — one code, not a list | `TypeError: array_search(): Argument #2 ($haystack) must be of type array, string given` |
| `{"first":"sa",…}` — a map | `ErrorException: Undefined array key "first"` — the key found is the map's own key, and the row is written with a null name |
| `["sa",["en"]]` | the product row saves, then `QueryException: Array to string conversion` on the translations insert — a product half written |
| `[]` | v3 saved the FIRST posted locale's text and answered success; v2 refused, because v2 takes the field as an array and an empty one fails `required`, while v3 takes the json string `"[]"`, which does not |

The refusal cannot be answered by moving each half's `validationErrorProcessor` return above the indexing: v3 `add_new` registers `refuseAReadyDigitalFileTheInstallationWillNotTake` on the same validator further down, and a return above that call would swallow the refusal it makes. So the field is read where the list is first needed and refused there, in each half's own shape — 403 on v3, bare on v2.

**Pinned, not changed.** A list that IS a list of codes but does not carry the asked locale: `array_search()` answers `false`, PHP reads `false` as the index `0`, and the row takes the first posted locale's text. Two cases hold that still.

## 3. The files this stretch changed

| File | What |
|---|---|
| `tests/Unit/Storefront/NoSecondStockEngineTest.php` | the census entry `main` is red for, with its reason, and the docblock paragraph on a posted field of the same name |
| `app/Services/Catalog/TheLocaleListAProductFormPosts.php` | NEW: the posted locale list as a `list<string>` or null, and the refusal sentence |
| `app/Http/Controllers/RestAPI/v3/seller/ProductController.php` | the guard in both halves, at 651 and 997 |
| `app/Http/Controllers/RestAPI/v2/seller/ProductController.php` | the guard in both halves, at 231 and 465 |
| `tests/Feature/Catalog/APostedLanguageListIsAListInEverySellerFormTest.php` | NEW: four halves × five shapes, 44 cases |
| `resources/lang/{en,sa,ae}/new-messages.php` | the refusal key's text in the three locales the owned-surface rule covers |
| `docs/gcc/ARABIC_TEXT_FOR_REVIEW.md` | the two Arabic lines, and the section's count re-counted from its own rows: 34 → 40 |
| `docs/gcc/EXECUTION_STATE.md` | pass 143 |
| `docs/gcc/tracker/axis-m-security-tests-and-deployment.md` | row 429 extended |

## 4. Test results

| What was run | Result |
|---|---|
| `APostedLanguageListIsAListInEverySellerFormTest` | 44 cases: **20 errors and 18 failures before** the change, **green after** (44 tests, 88 assertions) |
| `tests/Feature/Catalog` + `tests/Feature/Localization` | **1013 tests, 2986 assertions, green**, 2 skipped |
| `tests/Unit/Ci` + `tests/Unit/Storefront` on the pushed head | **1104 tests, 75552 assertions, green** |
| `NoSecondStockEngineTest` alone | red before the entry, 6 tests / 32 assertions green after |
| The four gates on `50564d6b` | leak-guard, arabic-review-guard and language-files-unchanged green; documentation-only printed `false` |
| The Arabic gate against the list as it stood before | reported **exactly the two lines added**, so the gate is reading them and not passing blind |
| Both generators | `MIGRATION_REGISTER.md: 191 lines`, no diff; `EXECUTIVE_ASSESSMENT.md is current.` |

The 461-file local net was started and **stopped at 1,464 of 9,016 tests**, deliberately: pull request 229's own CI runs the whole suite on five engines, which is the stronger net, and the local run was writing into a language file (see section 5). It is not evidence of anything and is not cited as such.

## 5. What is still missing, by name

- **Task 258, measured here and not yet fixed.** A full-suite run appends three keys to `resources/lang/en/new-messages.php`: `Code_is_required!`, `The_minimum_order_quantity_is_required!`, `The_minimum_order_quantity_must_be_positive!`. All three are absent from both `en` files and all three are humanised forms of sentences the seller product validators ask for (v3 631/634/635 and the v2 twin), so any run that builds one of those validators with the locale at `en` writes them. This is the 148/150/155 family and predates this stretch: `tests/Feature/Catalog` + `tests/Feature/Localization` left the tree clean, and the new test carries `RestoresLanguageFiles`. **Watch pull request 229's per-shard `language-files-unchanged.php` first** — a red shard names the writer for free.
- **Task 257's second half.** `which_tests_name.php` could not reach `NoSecondStockEngineTest` when `TheVariantsASellerFormPosts.php` was added, because that guard names the DIRECTORIES `app/Services/Storefront` and `app/Services/Catalog` and no class, and the file's own name was named by other tests so the directory fallback never fired. Pass 142 taught the net to resolve directory literals inside GENERATOR scripts; a test file's own directory literals are a third shape. **Measure how widely such a rule selects before building it** — pass 142 rejected a named-directory rule for selecting 123 test files for any `app/` change.
- **Task 251.** The silent-column-read verdict is still off for every test; it needs a measured full-suite run.
- Nineteen unbound seller-API reads in `STILL_UNBOUND_ELSEWHERE`, and the duplicate-net rows not yet taken: 988, 615, 557, 547, 510, 492, 477, 468, 453, 436.

## 6. The two CI jobs that are red by design

`What this change asks of a deployment` and `Deployment overlay (artifact, deploys nothing)` fail on every head of this programme and are **NEVER REQUIRED** — `docs/gcc/BRANCH_PROTECTION.md:39` records that, and `docs/gcc/CI_PER_HEAD.md` shows the pair red on pull requests 209–228. Read from the log rather than inferred: the first fails at `Ask what a deployment would have to do by hand for this change`, the second at `Build the overlay from what the server runs to this pull request`, and the step exits 1 because the release DELETES files the server still has (`app/Http/Requests/API/v3/ProductAddRequest.php`, `app/Observers/OrderObserver.php`, `app/Traits/ErrorLogsTrait.php`, `routes/console.php`, `routes/shared.php`, `routes/test.php` among them) while "an overlay adds and modifies files, it never deletes one". The explaining comment is on pull request 228 (`fullstackfull`, 2026-12-12T13:16:16Z); under the PR rules no second comment is owed for the same pair.

**The seven jobs of section 2 are not in that set.** They are required test jobs, and they were red on the head that merged.

## 7. The first command the next session runs

```
gh api "repos/fullstackfull/lavkoo/actions/runs?head_sha=$(git rev-parse HEAD)&per_page=10" --jq '.workflow_runs[] | {name,event,status,conclusion,id}'
```

Then, for the run it names:

```
gh api "repos/fullstackfull/lavkoo/actions/runs/<id>/jobs?per_page=100" --jq '.jobs[] | select(.conclusion=="failure") | {name,id,step:([.steps[]|select(.conclusion=="failure")|.name]|join("; "))}'
```

If the only failures are the two of section 6, pull request 229 is green and the stock census is proved closed on five engines. If a shard fails on `language-files-unchanged`, that shard's file list answers task 258 without a search. Either way, section 5's list is the queue, task 257's second half first, and it begins with a measurement and not with a patch.

## 8. The house rules this branch runs on

- No force-push, no history rewrite, no deletion of earlier work. Round 19's branch merged; this work went onto a NEW branch cut from `main` rather than onto a restarted one, for exactly that reason.
- Nothing is called pushed, merged, green or passing until the result has been read back — the remote sha from `git ls-remote`, a CI conclusion from `gh api`.
- Code first. No documentation-only rounds; every pass carries a test that was red before it.
- No real payments, no production data, no production deploy, no credential rotation, no weakening of a security gate, no public allowlist, no disabling of leak-guard.
- `graphify update .` output is never committed; run `cluster-only` before a commit and check `.graphify_labels.json` has not shrunk.
- `OrderManager::getTotalCouponAmount()`'s `min_purchase > eligible total` is not changed, and admin's `min_purchase > discount amount` is a different rule.
- `translate()` must not write into `resources/lang` during tests — see task 258, which is that rule being broken somewhere in the suite.
- No secret, password or personal datum in any report.
