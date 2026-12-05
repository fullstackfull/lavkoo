# Handoff — round 13, fourth batch — 2026-12-05 09:45 UTC

Written from `/home/user/wt/sla`, a detached worktree of `fullstackfull/lavkoo` pushed to the two branch names
`gcc/r14-safety-seller-contract` and `gcc/r13-the-seller-contract-sees-the-whole-shop` (PR 215, draft).

Nothing here was merged, nothing was deployed, no migration was added and no production access was taken.

## 1. Figures — unchanged by this batch, and read the head they are counted on

`php docs/gcc/audits/2026-11-24-post-merge-assessment/count.php` on this branch:

- **MET 1,531 / CODED 133 / MISSING 95**, of 1,759 criteria over 359 requirements: **in code 95%, proven 87%**.

Identical to the third batch's reading, and that is the honest answer rather than a disappointing one: this batch
bought fidelity and two guards in the TEST HARNESS, which no criterion is phrased about. Round 13's raises are spread
over some thirty parallel branches and are counted where they land.

## 2. What was pushed

### `fullstackfull/lavkoo` — head `770ce8e0`, three commits

| commit | what it is |
|---|---|
| `fc06fedb` | `orders.is_pause` reads as production declares it in all seven shared fixtures; the inventory's last `string declared boolean` entry deleted, ceiling 28 → 21; `docs/gcc/OPEN-COLUMN-TYPES-NO-MIGRATION-DECLARES.md` and owner-register **item 21** |
| `0d093a11` | the sticky `defaultStringLength(191)` leak, fixed in `Tests\TestCase::setUp()` and pinned by `TheHarnessKeepsLaravelsStringLengthTest` |
| `770ce8e0` | `Tests\Support\ColumnTypeFidelity`: the rules and the reading both fidelity guards need, in one place |

Neither Flutter repository was touched this batch; their heads stand where the third batch left them
(`lavkooappseller` `694e74a`, `lavkooapp` PR 29).

## 3. The finding of this batch, which was found rather than inherited

**One admin-panel render narrows every string column every later test builds, for the rest of the process.**

`AppServiceProvider::boot()` ends its panel branch — `if (!App::runningInConsole() && (Request::is('admin') ||
Request::is('admin/*')))` — with `Schema::defaultStringLength(191)`. That is a **static** on
`Illuminate\Database\Schema\Builder`: it outlives the request, the test and the application instance, and the
framework never puts it back. A PHPUnit process is a console whatever address it calls, so the branch is dead in
tests — except in the eight files that switch `isRunningInConsole` off deliberately to exercise that very boot path,
of which `tests/Feature/StaffScope/StaffRealViewsTest` renders the real panel.

Reproduced in three files on MariaDB 10.11.14 under `DB_STRICT_TESTS=1`:

1. `StaffRealViewsTest` — green;
2. a probe reading the static — **191**, not 255;
3. `tests/Unit/Http/Middleware/ModulePermissionMiddlewareTest` — **ERROR, `SQLSTATE[22001] 1406 Data too long for
   column 'name'`**, on `BuildsAdminEmployees`' 204-character role name.

With the restore in place the same three files are 41 of 41 and the probe reads 255.

**Two things about it are worth carrying.** First, **on a lenient server there is no error at all**: the name is
truncated to 191 characters and whatever a test asserts about it reads a value nobody wrote — so this class of defect
is invisible except under strict mode, which is why it survived. Second, **CI could not have shown it**:
`tests/Feature/StaffScope` is its own job group and `tests/Unit/Http` is in another, so the panel render and the long
write never shared a process there. It took a 2,933-test single-process run to surface, at test 2,930 of 2,933.

Production is deliberately unchanged: it never builds a table while serving a request, so narrowing the default there
costs nothing, and `StaffRealViewsTest` must keep switching the flag off — that is the behaviour it exists to prove.

## 4. What else the batch did

- **The shared fixtures now agree with production about every column type the scanner reads.** The last two groups
  went: `orders.is_pause` (seven declarations) and the ten columns production caps at `string(255)` that the fixtures
  took 64 KB for (21 declarations, plus the 17 inline declarations of the same ten columns). `DIVERGENCES_AT_MOST` is
  **0** and `NAMED_DIVERGENCES` is **empty** — and the docblock now says why an empty inventory is not an idle guard:
  three floors and the rule's own data-provider cases keep it reading.
- **The inline half is now measured and frozen**, which the shared guard's docblock has always said it did not read:
  **322 divergences over 119 files**, largest single file 40. A new guard holds that as a per-file CENSUS — a count
  that rises fails, a new file fails, and a row higher than its file fails, so the backlog can only shrink. Both teeth
  were checked.
- **A figure in the shared guard's own docblock was stale and is corrected**: it said 65 columns across 193
  declarations, which the named groups had long outgrown. The old figure is named rather than quietly replaced.

## 5. Evidence

| what | result |
|---|---|
| the 102 files sharing the `is_pause` fixtures + the new guard, MariaDB 10.11.14, `DB_STRICT_TESTS=1` | **2,938 tests / 27,881 assertions green**, 1 skip |
| the same 102 files BEFORE the string-length fix | 2,933 tests / 27,868 assertions, **1 error** — the 1406 above |
| the three-file reproducer, strict | 191 and an ERROR before; **41 of 41** and 255 after |
| `TheHarnessKeepsLaravelsStringLengthTest` teeth (restore commented out) | 1 failure (191 ≠ 255) **and** 1 error (1406 on the 204-character name) |
| `tests/Unit/Architecture` after the extraction | **373 tests / 988 assertions green**, 144 skipped |
| `HarnessColumnTypesMatchProductionTest` at ceiling 0 | 15 of 15; teeth: widening `products.category_ids` in a fixture fails 2 cases by name |
| the inline census guard | 3 of 3; teeth: a new divergence fails by file and count, a too-high row fails as stale |
| the 186 files sharing the ten narrowed columns' fixtures, strict | **running when this was written — see section 7** |

## 6. CI cannot be read for any head right now, and that is a measurement

GitHub Actions stopped accepting work at some point after **08:38 UTC**, when `CI_PER_HEAD.md` had last been generated
and PR 214's head still had jobs `in_progress`. As of 09:45 UTC: **19 workflow runs queued, none in progress**, the oldest
created **2026-12-04 22:43 UTC** — and they belong to several sessions' branches, not only this one. PR 215
(`770ce8e0`), PR 213 (`5965e586`) and PR 183 (`b38f501b`) each hold 8 queued check-runs.

The runner list is not readable from here (`actions/runners` is refused by the proxy), so the cause is not established
— exhausted Actions capacity for the account is the obvious candidate and is the **owner's** to check. What follows
from it for the work: **no head can be called green on CI today**, the local strict runs above are the only evidence
this batch has, and pushing more only lengthens the queue, since a push to a PR cancels that PR's earlier run.

## 7. Next tasks, in the order I would take them

1. Read the 186-file strict run to the end; if green, commit the narrowing with the ceiling at 0 and the inline census
   guard, and push. **If it is red, each red is a finding**: production caps these ten columns at 255 and a test that
   needed more room was storing what production cannot.
2. Regenerate `CI_PER_HEAD.md` after the narrowing is pushed. **Done once already at 09:43 UTC** — 216 heads read, 1
   green, 214 not green, **1 with no run: PR 215's own new head `44003032`**, for which GitHub has created no check run
   at all while the queue stands still. That is a different state from a head whose jobs are queued, and the ledger
   keeps the two apart rather than merging them.
3. Close the first file of the inline census — `tests/Feature/Security/SellerProductOwnershipTest` holds 40 of the 322
   — and lower its row. One file is one increment.
4. The 93 `unsignedBigInteger`-where-production-has-`integer` declarations are the inline group that can change what a
   test proves; they were closed in the shared fixtures already, so the method is known.

## 8. Still the owner's, and silence is not approval

- **Item 21, new this batch:** one read-only catalogue query would settle the 24 column types no migration in this
  repository declares — among them `seller_api_keys.scopes` and `seller_roles.permissions`, `json` in one fixture and
  `text` in another, on tables no migration creates at all. `docs/gcc/OPEN-COLUMN-TYPES-NO-MIGRATION-DECLARES.md`
  gives the query and says plainly that it is still a read of production.
- Everything the third batch listed as the owner's remains the owner's: nothing in it was answered, and nothing here
  treats the absence of an answer as one.

## Independent verification of this batch

Re-measured rather than re-read, after the commits were written:

- `ColumnTypeFidelity` reproduces both guards' figures independently of them: 21 shared divergences over 14 files
  before the narrowing (which is exactly what `DIVERGENCES_AT_MOST` stood at) and 0 after; 339 inline before and 322
  after, by a scratch tool first and the class second.
- The census total in the new guard is asserted against its own rows, so the 322 in its docblock cannot drift from the
  table beneath it.
- The three-file reproducer was run twice, before the fix and after, and the before-run is kept in
  `/tmp/.../logs/is_pause2.log` with the 1406 and its stack.
- The teeth of all three guards touched this batch were checked by making the defect they describe, not by reasoning
  about it.

## Further findings of the independent check

- **The `admin_roles.name` width nobody can read.** The 1406 lands on a column whose production type comes from the
  installation dump: `admin_roles` has no `CREATE TABLE` migration in this repository, so whether production's own
  `name` is 191, 255 or something else is unknown here. The harness now builds 255 and the fixtures agree with each
  other; the dump's answer is part of item 21.
- **The other seven files that switch `isRunningInConsole` off are not equivalent to the eighth.** The panel branch
  needs `Request::is('admin')`, and the storefront files call storefront addresses, so `StaffRealViewsTest` is the one
  that reaches the narrowing today. That is a fact about the current files, not a rule: a storefront test that renders
  a panel page would reach it too, which is the reason the restore is in `setUp` rather than in that one file.
