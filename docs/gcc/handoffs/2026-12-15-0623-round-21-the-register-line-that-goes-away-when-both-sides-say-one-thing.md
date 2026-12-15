# Round 21, thirteenth pass — the 0/7 → 3/7 family, and a register line that goes away when both sides say one thing

**Written** 2026-12-15 06:23 UTC. **Branch** `claude/r21-the-record-names-the-head-it-merged`.
**Draft PR** [230](https://github.com/fullstackfull/lavkoo/pull/230). **`origin/main`** `1a47e320`.

## The head

| where | SHA | how to read it |
| --- | --- | --- |
| local | the commit this handoff is committed into | `git rev-parse HEAD` |
| GitHub | `abc282e8` until this is pushed, then the same | `gh api repos/fullstackfull/lavkoo/git/ref/heads/claude/r21-the-record-names-the-head-it-merged --jq .object.sha` |

**The two differ on purpose while CI run 49477438108 is in flight on `abc282e8`.** A push cancels the run in flight,
with about ten minutes' delay, and five runs of this round were lost that way. The commit this handoff is in is held
locally until that run reads out. **Check both commands agree before believing this file.** With this handoff the
branch is 26 commits ahead of `main`.

## What this pass did

The family at own 0/7 → 3/7 was the widest actionable group the census reported: **10 keys / 20 call sites / 16
files**. All ten gain the same three readers — `sa`, `ae`, `ks` — and none is read by any locale as asked.

**Five corrected, 13 call sites in 9 files** — the five whose sibling leaves the English byte-identical:
`description_is_required` (5 sites: two request classes, three vendor-registration views), `Invalid_withdraw_request`
(4: every refusal of `RestAPI/v3/seller/SellerController`), `condition` (2: the monitoring alerts view), `Appearance`
(1: `SettingsIndexService`), `subscription_Date` (1: the subscriber-list export).

Census **49 → 44 keys, 99 → 86 sites, 76 → 68 files** — exactly those five gone, none newly reported. Ceiling 49 → 44,
floor 30 → 25.

**Five held**, because the sibling changes what an English reader sees: `Method_For`, `tax_rate_is_required!`,
`Customer_App`, `open_theme_builder`, `product_Barcode`. `tax_rate_is_required!` LOSES an exclamation mark where the
twelfth pass's held refusal would have GAINED one. They join
`SPELLINGS_WHOSE_SIBLING_CHANGES_THE_ENGLISH_A_READER_SEES`, which goes ten → **fifteen**, under the test renamed to
`test_the_fifteen_spellings_whose_sibling_would_change_the_english_are_still_asked_for_as_they_are`.

**Sixteen of the 44 keys the census reports are held on purpose** — those fifteen plus `LIVE`. Actionable remainder:
**28 keys in seven families**, widest now own 1/7 → 5/7 at 7 keys / 17 sites / 12 files.

## The lesson of this pass, which changes the method

Rewriting `Invalid_withdraw_request` CLOSED an asymmetry between seller API v2 and v3, and
`tests/Unit/Ci/EverySellerApiAndWebRefusalOneSideMakesAloneIsReadTest.php` carried two hand-written lines explaining
that asymmetry. With both sides saying one thing, the census prints neither, and
`test_no_line_of_this_register_describes_a_difference_the_census_no_longer_reports` went red naming both. **The
register's own failure message states the remedy** — "A line goes away when the two sides are made to say one thing,
which is usually the fix: delete it in the same commit" — so both lines were deleted here. That register is green again
at 42 tests / 93 assertions (was 44 / 97; the two lines were two data sets).

**This was caught before the commit, by a scan the earlier passes did not run.** The quoted-literal scan over `tests/`
missed it: the key sits inside a longer double-quoted census key, so `"Invalid_withdraw_request"` as a literal never
matched. What found it was scanning the tests for the nine touched FILES, by path and by basename. So a rewrite's scan
now has **three** parts, not two:

1. the old English text as a SUBSTRING, across every corrected pair of every family at once;
2. the keys as quoted literals in `tests/` and `Modules/*/tests`;
3. **the touched files by path and basename** — and read every hit, because a census register keyed by file name is
   not a quoted key.

## Completed, with evidence

- Rewriter: `files changed: 9`, `sites rewritten: 13`, `keys placed: 5 of 5`, both refusal lists empty. `php -l`
  clean on all nine.
- Guard: **19 tests / 231 assertions**, 0 failures (was 19 / 221).
- Refusal register after the deletion: **42 tests / 93 assertions**, green.
- **Tooth proved**: `SettingsIndexService.php` reverted to `translate('Appearance')` failed the guard by name at
  19 / 227 / 1; restored, `md5sum -c` OK, back to 231 assertions.
- Pre-rewrite scans: the five keys as quoted literals in `tests/` and `Modules/*/tests` — only `condition` hit, all
  noise (fixture array keys, a security test's own data structure); the touched-files scan found the register above and
  three other tests naming `SellerController.php`, each read and dismissed (they key on `withdraw_request` figures and
  wallet totals, not on the message key).
- **Nothing under `resources/lang` was touched**, checked before and after every run.

## Not verified yet

- **CI on this head.** Run **49477438108** on `abc282e8` was still running when this was written: 11 success,
  2 skipped, 1 failure — `Deployment overlay (artifact, deploys nothing)`, head-independent, already explained in a
  comment on PR 230 and recorded as section 0 row 12 of `OWNER_DECISION_REGISTER.md`; it needs no second comment. The
  previous run, 49459756667 on `5c6eb0cc`, finished `failure=1 skipped=2 success=62` with nothing cancelled.
- The focused local net over Localization ×2, LanguageFileGuard, `tests/Unit/Ci`, Wallet, Money and Architecture was
  still running: `/tmp/claude-0/s/246064219848/scratchpad/r21-321-net.log`, ending at `EXIT=`.

## Missing work, named exactly

The seven actionable families of the 28 keys that remain, widest first:

| own → sibling | keys | sites | files |
| --- | --- | --- | --- |
| 1/7 → 5/7 | 7 | 17 | 12 |
| 0/7 → 2/7 | 6 | 14 | 13 |
| 2/7 → 3/7 | 6 | 11 | 10 |
| 0/7 → 1/7 | 4 | 11 | 10 |
| 3/7 → 4/7 | 3 | 10 | 8 |
| 1/7 → 4/7 | 1 | 2 | 2 |
| 2/7 → 4/7 | 1 | 1 | 1 |

Plus the three held groups, which are NOT work: 0/7 → 4/7 (ten rows, 10 sites in 6 files), 0/7 → 3/7 (five rows,
7 sites in 7 files) and 2/7 → 5/7 (`LIVE`, 3 sites in 3 files).

## The first next step, executable as written

```bash
cd /home/user/lavkoo
gh api repos/fullstackfull/lavkoo/actions/runs/49477438108/jobs --paginate --jq '.jobs[] | "\(.conclusion // .status) \(.name)"' | sort | uniq -c
```

Once that run has read out and nothing but the overlay is red, push this commit, then verify:

```bash
git rev-parse HEAD
gh api repos/fullstackfull/lavkoo/git/ref/heads/claude/r21-the-record-names-the-head-it-merged --jq .object.sha
```

Then take **own 1/7 → 5/7, 7 keys / 17 sites / 12 files**, with the same harness, the same split rule, and the
three-part scan above.

## The merge question, still open

Round 21 is 26 verified commits in draft PR
[230](https://github.com/fullstackfull/lavkoo/pull/230). `docs/gcc/AUTONOMOUS_DEVELOPMENT_CHARTER.md` line 45 forbids a
session merging into `main`, and `docs/gcc/OWNER_DECISION_REGISTER.md` holds no pre-approval. **Does the owner want
round 21 merged into `main` once CI is green, or kept as a draft?** Asked since the eighth pass, unanswered.

A second question now stands beside it, and it is smaller but concrete: **fifteen spelling rows are held because
moving them would change the English a reader sees** — four help sentences would lose a full stop, one refusal would
gain an exclamation mark and another would lose one, and eight labels would change a capital. Each is tabulated in the
guard with its before and after. Whoever owns the English can clear them in one decision.
