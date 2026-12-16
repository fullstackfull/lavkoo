# Handoff — round 22, tenth pass: the owner's third "Move them all" (the five conditional-arm spellings)

**Written** 2026-12-15 18:46 UTC
**Branch** `claude/r22-seven-keys-the-widest-family-left`
**Last pushed SHA** `ea0f0e6ee8563eed49b1769c59591b240305b77b` — read back from GitHub with
`gh api repos/fullstackfull/lavkoo/git/ref/heads/claude/r22-seven-keys-the-widest-family-left --jq .object.sha`
after the push, and equal to the local head.
**`main`** `d6ab662b8f709c93a2834729b406fd2e09ba1914` (round 21, PR 230, merged 2026-12-15T08:08:24Z) — re-read from
GitHub after this push and **unchanged**. Nothing in this pass touched it.
**No pull request is open for round 22, and round 22 has no merge approval.**

---

## What the owner decided, and what was done with it

Section 2c of `docs/gcc/OWNER_DECISION_REGISTER.md` put five translation keys to the owner as a wording question, with
three answers offered: move all five, move only the three that gain a reader their own language, or leave all five. The
owner answered **"Move them all"** — the same answer given to 2a's 33 rows and to 2b's 47.

This pass carries out that answer at **8 call sites in 4 files** and does nothing else. `resources/lang` is untouched:
every destination is a spelling a translator had already written, and not one asked spelling was added to a language
file to make the census resolve it.

| Asked for as | Moved to | Sites | own language, now -> then |
|---|---|---|---|
| `high_to_low` | `High_to_Low` | 2 | 0/7 -> 5/7 |
| `low_to_high` | `Low_to_High` | 2 | 0/7 -> 5/7 |
| `approved_products` | `approved_Products` | 2 | 4/7 -> 5/7 |
| `Delivery_man_payment_has_been_approved_successfully!` | same without the `!` | 1 | 0/7 -> 0/7 |
| `Delivery_man_payment_request_has_been_Denied_successfully!` | same without the `!` | 1 | 0/7 -> 0/7 |

The last two gained nobody their own language. They were put to the owner with that written down as nil and with the
honest recommendation that they were the least worth moving of the five; the owner moved them with the other three.

**Every one of the five figures above was re-derived by hand from `resources/lang/*/[^.bak]*.php` before it was
published** (`/tmp/claude-0/s/246064219848/scratchpad/c330-verify.php`), and every one matched what the section had
already claimed.

### Deliberately left alone

`resources/themes/default/auction/web-views/partials/_product-list-header.blade.php:88-89` holds a `high_to_low` and a
`low_to_high` that are **not translation keys**: one is an `<option value>`, the other a `request('sort_by')`
comparison. Moving them would break the sort parameter of the auction product list. The register says so in its own
"Deliberately not touched" row, so the next session cannot mistake them for rows the owner's answer missed.

---

## Files this pass changed

| File | What changed |
|---|---|
| `resources/views/file-exports/product-stock-report.blade.php:19` | `? 'low_to_high' : 'high_to_low'` -> `? 'Low_to_High' : 'High_to_Low'` |
| `resources/views/file-exports/product-wishlisted-report.blade.php:17` | the same substitution |
| `resources/views/vendor-views/product/list.blade.php:11,20` | `?'approved_products':` -> `?'approved_Products':`, both sites |
| `app/Http/Controllers/RestAPI/v3/seller/DeliverymanWithdrawController.php:120-122` | both `Delivery_man_payment_..._successfully!` keys lose the `!` |
| `tests/Unit/Localization/NoWordIsAskedForInASpellingNoTranslatorWroteTest.php` | the three clause lists emptied; the five rows pinned; two tests renamed and repointed; one test added |
| `docs/gcc/OWNER_DECISION_REGISTER.md` | section 2c OPEN -> ANSWERED, and index row 15 with it |

## What the guard says now

**The three clause lists are empty.** `SPELLINGS_THE_CASE_CLAUSE_PUTS_TO_THE_OWNER`,
`SPELLINGS_THE_PUNCTUATION_CLAUSE_PUTS_TO_THE_OWNER` and `SPELLINGS_THE_SIBLING_CLAUSE_PUTS_TO_THE_OWNER` are all `[]`.
Every row any of the three ever reported has now been answered by the owner, so the report's own sentence was rewritten
to say it: *"The three clause lists are empty -- every row they have reported has been answered -- so any key reported
here at all is a NEW question."* A session that sees the census report a key from here on is looking at something no
owner has yet seen.

The five rows are pinned by name in a fourteenth constant,
`SPELLINGS_THE_OWNER_ANSWERED_BY_MOVING_THE_CONDITIONALS_TOO`. Three tests hold them:

- `test_no_call_asks_again_for_a_spelling_the_owner_answered_for_the_conditionals` — fails if any of the five old
  spellings is asked for again **and** if any destination stops being asked for, so a revert and a further move both
  fail by name. All five of these calls sit inside a conditional, the position no census could read before card #328,
  so this is the first pin of the family that can see its own rows.
- `test_the_conditionals_answer_is_recorded_row_for_row_where_the_owner_reads_it` — checks the register's own table
  against that list in both directions.
- `test_the_conditionals_answer_states_the_size_it_moved` — checks the sentence **5 keys, 8 call sites, 4 files**
  against the table's own rows.

## Three teeth, each reversed by reversing the edit

| Tooth | What was reverted | What went red, by name |
|---|---|---|
| 1 | `High_to_Low` back to `high_to_low` at one call site | `test_no_call_asks_again_for_a_spelling_the_owner_answered_for_the_conditionals`, plus three census tests |
| 2 | `approved_Products` -> `Approved_Products` in section 2c's table | `test_the_conditionals_answer_is_recorded_row_for_row_where_the_owner_reads_it` |
| 3 | the size sentence raised from 8 call sites to 9 | `test_the_conditionals_answer_states_the_size_it_moved`: *"section 2c says 9 call sites and its own rows add up to 8"* |

Each was reversed by reversing the edit — never by `git checkout` — and `md5sum -c` against
`/tmp/claude-0/s/246064219848/scratchpad/c330-after.md5` confirmed all six files byte-identical after each.

## Checks on the pushed head

| Check | Result |
|---|---|
| `NoWordIsAskedForInASpellingNoTranslatorWroteTest` | **36 tests, 671 assertions, 0 failures** |
| `tests/Unit/Ci` (the document guards, run because the register changed) | **512 tests, 77,474 assertions, 0 failures** |
| `php scripts/ci/leak-guard.php --base=origin/main` | exit 0 |
| `php scripts/ci/arabic-review-guard.php --base=origin/main` | exit 0 |
| `php scripts/ci/language-files-unchanged.php` | exit 0 — *"the run left resources/lang exactly as it was"* |
| `git diff --name-only origin/main...HEAD \| php scripts/ci/documentation-only-change.php` | exit 0, `false` |
| `git status --porcelain resources/lang \| wc -l` | **0**, at every check of this pass |

## The net

`php docs/gcc/tools/which_tests_name.php` named sixteen directories for the six changed files, and they ran on the
pushed head `ea0f0e6e`:

```
Time: 01:01:01.003, Memory: 5.13 GB
OK, but there were issues!
Tests: 16436, Assertions: 167676, PHPUnit Deprecations: 1, Skipped: 199.
```

**0 failures, 0 errors** -- grepped for `FAILURES|ERRORS|^[0-9]+\) |Failed asserting|Errors:|Failures:` over the whole
log, count 0. The lone deprecation is this checkout's pre-existing XML-schema notice.

---

## What is NOT done

- **Round 22 has no merge approval, and a draft pull request is now asked for.** Two separate things, and a later reader
  must not run them together. The owner's "Merge when green" of 2026-12-15 was for round 21 (PR 230) and section 0a
  records it as spent, saying in its own words that it names round 21 and that a future round asks again. Asked at the
  end of this pass whether round 22 should be held on the branch or get a pull request prepared when the round was
  ready, the owner answered **"Prepare PR when ready"** — recorded as section 0b. That authorizes opening ONE DRAFT pull
  request and nothing else: not merging it, not marking it ready for review, not auto-merge.
- **Card #325 is not finished.** axis-i row 384 is done and pushed (the blog page's direction). Rows **259, 283, 681 and
  111's citation half remain**, then axis-m's 9 rows and axis-d's 5. Rows 330, 634 and 855 are not test gaps, and 657
  and 658 are the customer app's.
- **A finding recorded and not widened into.** `FrontendBlogService::getCheckLocale()` runs
  `foreach (getWebConfig('language') as ...)` with no `is_iterable` guard — the same fatal `getDefaultLanguage()` carries
  a guard against, reachable on a fresh or partly configured install through any `?locale=`. It wants a card of its own,
  with a reproducer written first.
- Still open from axis-i:384: the shop, auction and blog layouts render in no test, the invoice in none at all, and the
  app half (`lavkooapp`) is untouched.

## The draft pull request asked for by section 0b is already open -- do not open a second

**[231](https://github.com/fullstackfull/lavkoo/pull/231)** was opened after this handoff was written, from
`claude/r22-seven-keys-the-widest-family-left` into `main`: `draft: true`, `auto_merge: null`, `state: open`, base
`d6ab662b8f709c93a2834729b406fd2e09ba1914`, head `66bdb77c9842c0b85888160bdcfd90e25070aa5d`, 17 commits, 163 files,
+4,167 / -473. The session is subscribed to its activity. **Section 0b's authorization is spent**: marking 231 ready for
review, enabling auto-merge on it, merging it and opening any further pull request for round 22 each ask the owner again.
Check before doing anything with it:

```bash
gh api repos/fullstackfull/lavkoo/pulls/231 --jq '{state,draft,auto_merge,base:.base.sha,head:.head.sha}'
```

## The first executable next step

Pick up card #325 at axis-i row **259** (one reader for what a referral reward pays, the half the row still asks for).
Read the row first, in full:

```bash
cd /home/user/lavkoo && php - <<'PHP'
$rows = file('docs/gcc/tracker/axis-i-marketing-policies-and-operations.md');
echo $rows[258];
PHP
```

Then the same discipline as every pass of this round: write the test that fails on today's code **before** the fix,
reverse each fix on its own to see its own test go red by name, commit, run the four revision-based gates **after** the
commit, push, read the ref back from GitHub, and run the net `php docs/gcc/tools/which_tests_name.php` names.

**Rules that do not move:** do not add an asked spelling to `resources/lang`; do not force-push, reset hard or delete
earlier work; do not merge, deploy, touch production data or enable real payments; do not print secrets in a report;
and do not commit what `graphify update .` writes.
