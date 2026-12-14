# Round 20 — one reader for how many rows a page holds, and the 68 sites that each answered it

**Repository:** `fullstackfull/lavkoo`
**Branch:** `claude/r20-the-stock-census-main-went-red-on-179717513021789`
**Draft PR:** 229 (base `main`, subscribed)
**Verified remote HEAD:** `71f6922b58ba91a9452614054cf8e6633bc29d9c` — read back from GitHub with
`gh api repos/fullstackfull/lavkoo/git/ref/heads/<branch> --jq '.object.sha'`, **EQUAL to local**, 63 commits ahead of
`origin/main`, working tree 0 lines.
**`main` of record:** `47b612a9` (round 19, PR 228, merged 2026-12-13).

---

## What this pass did

Card **#286**, which the previous pass opened from #285's own happy-path test and left with one task: *measure how many other
call sites hand that same null to a non-nullable `$dataLimit`*. The answer is **68**, not the 35 the card first wrote, and they
do not all fail the same way.

`pagination_limit` is a `business_settings` row nothing seeds. It exists only once an operator opens Business Settings and
saves that page, so on a fresh installation `getWebConfig(name: 'pagination_limit')` returns NULL:

| shape | sites | what the absent setting did |
| --- | --- | --- |
| `dataLimit: getWebConfig(name: 'pagination_limit')` | 36 | `null` to a non-nullable `int\|string $dataLimit`: TypeError, so a 500 |
| `dataLimit: getWebConfig('pagination_limit')` | 25 | the same 500 |
| `->paginate(getWebConfig(name: 'pagination_limit'))` | 5 | Eloquent reads `?int $perPage = null` as "the model's own", so the list quietly answered 15 rows |
| `->paginate(perPage: getWebConfig(...))` | 1 | the same quiet 15 |
| `(int)(getWebConfig(...) ? getWebConfig(...) : 20)` | 1 | floored at TWENTY, read the setting twice to do it |

That last row is `Admin/Settings/DeliveryRestrictionController`. Read it twice: the method floors the figure at 20 on line 59,
and the `dataLimit:` read eleven lines below it, **in the same method**, floored at nothing at all.

A second reader, `Helpers::pagination_limit()`, queried `business_settings` itself and fell back to a 25 written into its own
body. Its twelve `->paginate()` callers always got the right figure — and it still meant the application held three answers to
one question, written down in three places, two of them disagreeing with the third.

**What was built.** `PagedList::sizeOrTheShopsDefault()` already owned this: card #245 built it for exactly this shape and
reached five sites. It gained `mixed $asked = null`, so a site that names no size of its own asks with no argument, and all 68
now do. `Helpers::pagination_limit()` delegates. Card #245's five callers still pass `$request['limit']` and are untouched.

**What was NOT done, deliberately.** `getListWhere()`'s parameter was not widened to accept null. That is card #160's recorded
anti-pattern, 243 repository methods declare `int|string $dataLimit` non-nullable, and the type is what caught this.

**One behaviour change, recorded rather than hidden.** On a shop with no page size saved, the delivery-restriction screen used
to page by 20 and now pages by 25. Where the setting is present nothing moves; where it was absent the five shapes above all
answered differently, so there was no single prior behaviour to preserve.

**The first grep missed one of its own shapes.** `dataLimit:getWebConfig(` — no space after the colon, in
`Vendor/DeliveryMan/DeliveryManWalletController` — is not matched by a pattern written with the space, so 36 sites read as 35.
The census guard therefore walks PHP **tokens**: it finds `getWebConfig` calls whose first argument is the setting, cannot be
fooled by whitespace, and does not read a docblock mention as a read.

---

## Commits of this pass

| SHA | what |
| --- | --- |
| `6c5532d1` | One reader for how many rows a page holds, and the 68 sites that each answered it (45 files, +583/−76) |
| `71f6922b` | Put the owner's import in the group it belongs to, in the seventeen files whose use block was unsorted (17 files, 17 lines) |

The second is pure placement: the mechanical pass inserted `use App\Enums\PagedList;` in sorted position where a file's use
block was already sorted and appended it where it was not, which left it below `Symfony\...` in seventeen files. Two files that
already carried the import from earlier cards were left exactly as they were.

## Files

- `app/Enums/PagedList.php` — `sizeOrTheShopsDefault(mixed $asked = null)`, with the four shapes and their counts in the docblock
- `app/Utils/Helpers.php` — `pagination_limit(): int` now returns `PagedList::sizeOrTheShopsDefault()`
- 37 panel controllers + `Modules/Blog/.../BlogController.php`, `BlogCategoryController.php`, `Modules/TaxModule/.../TaxVatController.php`
- `tests/Unit/Architecture/EveryPageSizeComesFromTheOneOwnerTest.php` — NEW, 5 tests, token-based reader with its own self-check
- `tests/Feature/Catalog/AProductPageIsServedWhereNoPageSizeIsConfiguredTest.php` — NEW, 6 tests
- `docs/gcc/EXECUTION_STATE.md` — +45 (14,314 lines)

## Test results of this pass

| what | result |
| --- | --- |
| `tests/Unit/Architecture/EveryPageSizeComesFromTheOneOwnerTest` | 5 tests, 17 assertions, 0 failures |
| `tests/Feature/Catalog/AProductPageIsServedWhereNoPageSizeIsConfiguredTest` | 6 tests, 19 assertions, 0 failures |
| Catalog, Catalogue, Reports, Pos, Refund, Coupon, Shipping, Customer, Wallet, Blog, Marketplace | **3,041 tests, 9,670 assertions, 0 failures, 16 skipped**, exit 0, 8:28 |
| `tests/Unit/Architecture` + the new behaviour test, after the import tidy | 566 tests, 2,365 assertions, 0 failures, 150 skipped |
| `php docs/gcc/tools/build_migration_register.php` | no drift |
| `php -l` | clean on all 44 files touched |

**Four teeth, each applied alone, every file restored byte-identical (`md5sum -c` OK):**

1. the seller's product page reading the setting raw again → **1 error + 2 failures**, the error being the card's own defect
   verbatim: `ReviewRepository::getListWhere(): Argument #5 ($dataLimit) must be of type string|int, null given, called in
   .../Vendor/Product/ProductController.php on line 540`
2. `Helpers::pagination_limit()` querying the table again → 2 failures
3. one module site left reading the setting raw → 1 failure on the census
4. a file calling the owner without importing it → 1 failure on the import guard

## Gates, on `71f6922b`

| gate | result |
| --- | --- |
| `leak-guard.php --base=origin/main` | EXIT 0 — "nothing that looks like a secret or personal data was added" |
| `arabic-review-guard.php --base=origin/main` | EXIT 0 — "every Arabic line this change adds is on the reader's list" |
| `documentation-only-change.php --base=origin/main` | `false` |
| `language-files-unchanged.php` (quiet tree) | EXIT 0 — "the run left `resources/lang` exactly as it was" |

**Worth knowing for the next session.** Mid-run, `resources/lang/en/new-messages.php` carried two keys written by a
product-form test (`The_minimum_order_quantity_is_required!`, `..._must_be_positive!`). They were **not** committed; the
`RestoresLanguageFiles` trait put them back when that test finished, and the gate was run afterwards on a quiet tree. The
fourth gate scans the WORKING TREE, so it cannot be believed while a phpunit run is live — this is the third round that has
had to say so.

## CI

Still **not** a complete matrix. On `0d48092f` the counts sat unchanged for 25 minutes — `{"failure":1,"pending":52,
"skipped":2,"success":10}` at 07:49 and again at 08:14 — with the single failure, on that head and on every head before it,
being `Deployment overlay (artifact, deploys nothing)`, the known baseline backlog already explained in PR 229's comment
**7676025028**. No second comment was posted. Holding pushes for that matrix had stopped paying, so this pass pushed on the
local suite's verdict instead; `71f6922b` has its own run now.

## State

- Cards #283, #284, #285, #286 built, driven by teeth, gated and pushed. **#286 is complete.**
- Card **#283 remains `in_progress` by its own instruction**: read CI on a head whose matrix is allowed to finish. Nothing in
  the code is outstanding for it.

## First executable next step

```bash
cd /home/user/lavkoo && gh api "repos/fullstackfull/lavkoo/commits/71f6922b58ba91a9452614054cf8e6633bc29d9c/check-runs?per_page=100" \
  --jq '[.check_runs[] | {name, conclusion}] | group_by(.conclusion) | map({(.[0].conclusion // "pending"): length}) | add'
```

If that is still mostly pending, do not wait on it: pick the next card and keep the pushes coming, as this pass did.

---

## Addendum, 08:17 — the matrix landed, on a head nineteen commits back

A `check_suite.completed` event named `eec99f39`, which is not PR 229's head (`b18e7f46`) nor its merge commit
(`abcae006`). It is **this branch's own commit of 04:51**, nineteen behind HEAD; a matrix queued hours ago had drained.

**It is the round's first near-complete matrix and the run that produced it has zero failures.** Per run, from
`/actions/runs/{id}/jobs`: **`workflow_dispatch` run 49215386150 — 60 success (28 MariaDB 11.4.2 shards, 23 MySQL 8 shards,
4 SQLite chunks, 5 meta-guards), 5 skipped, 0 failure.** The same sha's `pull_request` run 49215351895 reads 23 success,
39 cancelled, 2 skipped, 1 failure (the overlay); its shards were cancelled by the next push. The 68/27/5/0 figures first
written here came from `/commits/{sha}/check-runs`, whose `filter=latest` blends both suites by check name and so belongs to
neither run.

This **corrects** what the passes above recorded. The round had been saying no complete matrix had been read; what had been
read was a run of heads whose matrices were cancelled by the next push before the engine shards finished. Both real engines
do pass on this branch's code.

**Scope of that evidence.** The commit is documentation-only against its parent, but the suite runs the whole tree, which is
the branch through `fc72e991` — every card to #282. It does **not** cover cards #284, #285 or #286, which landed after it.

**The overlay question — and a correction to what this addendum first said.** It first claimed the skip came from
`ci.yml:195` gating "the five deployment jobs" on `documentation_only`. That is wrong twice over. Line 195 gates the **test**
matrix (and six further test jobs: 636, 795, 930, 999, 1084, 1160); the overlay's only condition is `ci.yml:574`,
`if: github.event_name == 'pull_request'`. This very sha proves it: its dispatch run **skipped** the overlay, its
pull-request run **failed** it — one tree, two answers, decided by the event alone. Nor could documentation-only apply: the
`decide` job diffs `github.event.pull_request.base.sha` (main) against HEAD, so every head of this branch reads as
code-bearing, and a non-pull-request event prints `documentation_only=false` outright. The conclusion stands on the right
mechanism: the overlay runs on every pull-request head and fails on the baseline backlog PR 229's comment 7676025028
describes; nothing in this branch's code decides it. Still no second comment posted.

**What card #283 still wants:** the same read on a head carrying #284–#286's code. `b18e7f46` has a matrix building now; to
let it finish, do not push over it.
