# Round 21, fourth to sixth passes — the inline census closes down to the owner's question, and four runs recorded as MariaDB are corrected

**Written 2026-12-15 01:00 UTC. Branch `claude/r21-the-record-names-the-head-it-merged`, draft PR 230.**
**Supersedes nothing: it continues `2026-12-14-2345-round-21-the-json-group-closes-and-the-stale-first-line.md`, whose one
wrong claim is corrected both there and here.**

## The head, read back from GitHub

```
gh api repos/fullstackfull/lavkoo/git/ref/heads/claude/r21-the-record-names-the-head-it-merged --jq '.object.sha'
76c471a6e0db351733a79b9bc6716d7c2d9a8f7f
```

Equal to local `HEAD` at the moment this handoff was begun. **7 commits ahead of `origin/main` (`1a47e320`)**, 99 files,
+957/-378. Nothing in this round is stranded: every commit was gated, pushed on its own, and the branch ref read back from
GitHub and found equal to local after each push. This handoff is the eighth commit, and after it **nothing is pushed until
the run reports** — the lesson this round already paid for twice.

| commit | subject |
| --- | --- |
| `d05fed6a` | The record names the head it merged: round 20 is on main as 1a47e320 |
| `1f800797` | The reader's list after the merge: six live lines move out of the open part |
| `16ea0d6a` | The inline census's json group closes: 32 text declarations become json (#310) |
| `d5b0b00c` | Round 21's handoff: the head read back from GitHub, and the two runs that had not reported |
| `acc7b520` | The census's largest group closes: 88 fixture foreign keys take production's own integer (#312) |
| `60a3c2d3` | The census's four width groups close: 80 declarations take production's own width (#313) |
| `76c471a6` | Close the census's boolean family, and correct four runs recorded as MariaDB that ran on SQLite (#314) |

## The correction, first, because it is about figures already written down

`phpunit.xml` pins the driver with `<server name="DB_CONNECTION" value="sqlite"/>`, and a PHPUnit `<server>` entry **wins
over the environment**. So this, which four passes of this round used and the previous handoff printed as evidence, runs on
SQLite in memory:

```bash
DB_CONNECTION=mysql DB_HOST=127.0.0.1 DB_DATABASE=pharmacy_testing DB_STRICT_TESTS=1 ./vendor/bin/phpunit <paths>
```

The real-engine invocation adds one flag, and `phpunit.mysql.xml` exists for exactly this — it omits the DB_* `<server>`
pins:

```bash
DB_CONNECTION=mysql DB_HOST=127.0.0.1 DB_DATABASE=pharmacy_testing \
  DB_STRICT_TESTS=1 EXPECT_DB_DRIVER=mysql ./vendor/bin/phpunit -c phpunit.mysql.xml <paths>
```

**How it was found.** Narrowing `tests/Feature/Address/AddressDataLayerTest.php:57` from `string('city_id')` to
`unsignedBigInteger` did not fail the test one line below it, which inserts `['city' => 'جدة', 'city_id' => 'foreign-7']`
and asserts the row survives a rollback. A fixture that refuses a word cannot store `'foreign-7'`. A probe test asserting
`DB::connection()->getDriverName()` and `getDatabaseName()` settled it: `sqlite` / `:memory:` under the first command,
`mysql` / `pharmacy_testing` under the second, nothing else changed.

**CI never had this bug, and no CI figure this programme cites is affected.** All seven jobs that declare
`DB_CONNECTION: mysql` pass `-c phpunit.mysql.xml`; the workflow carries a comment saying why; and
`CiEveryTestDirectoryRunsOnARealEngineTest` counts a job as real-engine **only** if its command contains that file. What was
wrong is the local invocation, which nothing told a session about — so `docs/gcc/tools/which_tests_name.php` now prints the
engine command beside the plain one and says in one line that without the flag the run is SQLite whatever `DB_CONNECTION`
says. That is the durable half of this correction.

**What replaces the four figures.** The union of this round's four group lists — **137 files** — run together on the
engine: **3,212 tests, 24,684 assertions, 0 failures, 11 skipped**, EXIT=0. The 11 skips declare in their own messages that
they build tables no real server keeps. The four old figures (1,122 / 1,376 / 1,394 / 1,263) are **left in place and marked**
in the guard's docblock, in `EXECUTION_STATE.md` and in the previous handoff, rather than overwritten: a record that quietly
swaps a wrong number for a right one teaches the next session nothing.

## What the three passes did

**Pass 4 — card #312, the census's largest group.** 88 declarations over 28 files and 23 columns read
`unsignedBigInteger` where production declares a plain `int(11)`, every one of them a foreign key. Measured before being
believed: the widest id any of these tests writes is in the hundreds, and none writes a negative one, so nothing depended on
the width. All 88 now read `integer`, each at its own file and line with every other modifier untouched. Census **284 →
196**: fifteen rows down, thirteen gone. `FILES_WITH_A_DIVERGENCE_AT_LEAST` 100 → 95 — the first floor this programme has
lowered, and the reason it is allowed here and nowhere else is written beside the constant.

**Pass 5 — card #313, the four width groups.** 80 declarations over 49 files and 23 columns: 37 `text` → `longText`, 22
`string` → `text`, 16 `longText` → `text`, 5 `text` → `string`. The risk was the 21 narrowing ones, and it was run rather
than argued. Census **196 → 116**: twenty-five rows down, twenty-four gone; floor 95 → 71.

**Pass 6 — card #314, the boolean family and five stragglers.** 42 declarations over 25 files and 20 columns of 12 tables
where production declares `tinyint(1)` or a narrow `tinyint`: 27 `integer` → `boolean`, 11 `integer` → `tinyInteger`, 2
`tinyInteger` → `integer`, 1 `boolean` → `integer`, 1 `unsignedInteger` → `tinyInteger`. Nothing truncates either way — a
MySQL `boolean` IS a `tinyint(1)` — but signedness differs, and a fixture saying `integer` where production says
`tinyint(1)` accepts 300 where the engine refuses it. Five stragglers belonging to no group each mirror a shared fixture
rather than inventing a shape: `change_by_id` `string` → `unsignedBigInteger`, two `category_id` `unsignedBigInteger` →
`unsignedInteger`, `loyalty_point` `integer` → `decimal(40,20)`, `visit_count` `integer` → `bigInteger()->unsigned()`.
Census **116 → 74 → 69** over 46 rows; floor 71 → 49 → 46.

**Two rows were deliberately not touched.** `orders.is_pause` declares `boolean` where production declares a `string`: that
is the number-vs-string family, owner item 13, so it stays in the census. And `AddressDataLayerTest.php:57` keeps its
`string('city_id')`, because the test it sits in inserts a non-numeric `city_id` and asserts it survives a rollback — **"a
column the table already had is not ours to drop"** is what that test exists to prove, and narrowing the column would delete
the only test of that promise. It is the 69th divergence and the reason is written beside its census row.

## Completed, with evidence

| what | evidence |
| --- | --- |
| the engine's own refusals, typed into the `mysql` client | `int(11)` takes 2,147,483,647 and refuses 2,147,483,648 with `ERROR 1264 (22003)`; `bigint(20) unsigned` refuses `-7` with 1264; `varchar(255)` refuses 256 chars with `ERROR 1406 (22001)`; `text` refuses 65,536 bytes with 1406, `longtext` takes them; `tinyint(1)` takes 2, 127, -128 and refuses 128, -129 with 1264. Every scratch database dropped after |
| 210 declarations converted over the three passes | `git diff` on the files; census arithmetic 284 → 196 → 116 → 74 → 69, read back from the guard each time |
| all 137 files of the four groups, on the real engine | `DB_STRICT_TESTS=1 EXPECT_DB_DRIVER=mysql … -c phpunit.mysql.xml` — **3,212 tests, 24,684 assertions, 0 failures, 11 skipped**, EXIT=0 |
| the engine really was the engine this time | probe test asserting `getDriverName()`/`getDatabaseName()`: `sqlite`/`:memory:` without the flag, `mysql`/`pharmacy_testing` with it |
| the census guard still has teeth, each pass | #312: `unsignedBigInteger('product_id')` back at `VendorPosOwnershipTest.php:275` → `1 now, 0 allowed`. #313: `string('transaction_note')` back at `VendorWithdrawClosePostTest.php:322` → `2 now, 1 allowed`. #314: `integer('status')` back at `CampaignMarketTest.php:385` → `1 now, 0 allowed`. Each restored → green |
| the guards on the final tree | `tests/Unit/Ci tests/Unit/Architecture` on the tree as committed — **1,089 tests, 79,860 assertions, 0 failures, 150 skipped**, EXIT=0 |
| the net tool runs and is itself covered | `php -l` clean; `TheLocalTestNetFindsWhatNamesAChangeTest` green inside the 1,089 |
| `resources/lang` untouched by any run | `language-files-unchanged.php` EXIT=0 after every run; `git status --short resources/lang` empty |
| four gates on `76c471a6` | leak-guard EXIT=0 · arabic-review-guard EXIT=0 · `documentation-only-change` `false` · language-files-unchanged EXIT=0 |
| the head is not stranded | `76c471a6e0db351733a79b9bc6716d7c2d9a8f7f` read back from GitHub, equal to local, 7 ahead of `main` |

Nothing from `graphify-out/` is committed: these passes changed fixture type declarations only, and `graphify update .` is
the command that shrinks the tracked label table, so it was deliberately not run.

## Missing work, named exactly

1. **The run on this branch has not reported.** PR 230's runs so far — `1f800797`, `16ea0d6a`, `d5b0b00c`, `acc7b520` — each
   read `cancelled`, superseded by the next push; `60a3c2d3`'s was `in_progress` when `76c471a6` was pushed. The run to read
   is the one this handoff's own commit starts. **Read it before pushing anything else.**
2. **The census's remaining 69 are not a session's to close.** 68 of them are a fixture declaring a NUMBER where production
   declares a `string` — 34 `decimal`, 23 `unsignedBigInteger`, 7 `integer`, 3 `double`, 1 `boolean` — which is owner item
   13's `carts.customer_id` exactly: a strict server refuses the non-numeric value a varchar takes (1366) while a lenient
   one stores 0, and the platform has both behaviours live. A pass that "closed" them by editing types would be deciding
   that item rather than measuring it. The 69th is the deliberate `city_id` row.
3. **Round 21 is not merged.** PR 230 is a draft, and merging into `main` needs the owner.

## The first executable next step

```bash
gh api "repos/fullstackfull/lavkoo/actions/runs?branch=claude/r21-the-record-names-the-head-it-merged&per_page=3" \
  --jq '.workflow_runs[] | "\(.id) \(.head_sha[0:8]) \(.status) \(.conclusion // "-")"'
```

Read the run on this handoff's head. If it is green, the round is ready for the owner's merge decision. If a job is red, the
job's own log names the test; the four groups' files are listed in the scratchpad `*-sites.tsv` and `union.txt` and can be
re-run on the engine with the invocation at the top of this document.

**After that, the next code card is elsewhere:** the 358-key spelling backlog of
`NoWordIsAskedForInASpellingNoTranslatorWroteTest` (`SPELLINGS_THAT_COST_A_READER_THEIR_LANGUAGE = 358`, 696 call sites over
373 files). To see the families, set that ceiling temporarily to 0 so the guard prints its report, read it, and **restore the
constant before committing anything**.
