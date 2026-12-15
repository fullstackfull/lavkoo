# Handoff — round 22, third pass: the wording question is a table the owner can answer

**Written** 2026-12-15, after the pass's work was measured and before it was committed.
**Branch** `claude/r22-seven-keys-the-widest-family-left`.
**Last pushed SHA, confirmed from GitHub:** `ec3feb98533b102b2bd785b4b73538eb4c730fd7`
(`gh api repos/fullstackfull/lavkoo/git/ref/heads/claude/r22-seven-keys-the-widest-family-left`).
**`main` of record:** `d6ab662b8f709c93a2834729b406fd2e09ba1914` — round 21, pull request
[230](https://github.com/fullstackfull/lavkoo/pull/230), merged 2026-12-15T08:08:24Z. Unchanged by this pass.

---

## What this pass did

The previous pass closed everything in the spelling census a session may correct on its own judgement and left **33 rows that
are all one wording decision**. Fifteen were pinned by name in two constants of the census guard with their reasons in a
docblock. **The other eighteen were in no document at all.** A reader of `OWNER_DECISION_REGISTER.md` could not see the size
of the decision they were being asked for, and the only complete statement of it lived in a test file.

### Section 2a of `docs/gcc/OWNER_DECISION_REGISTER.md`

All 33 rows, in four groups by what moving each one does to the English:

| group | rows | what moving the call changes |
|---|---|---|
| A | 12 | a trailing full stop or exclamation mark is gained or lost |
| B | 19 | a capital changes inside the label (one of them also gains an ellipsis) |
| C | 1 | a trailing colon is lost |
| D | 1 | `LIVE`, which `.claude/rules/status.md` names by the shouted word |

Each row carries the key as the code asks for it, the sibling translators wrote, **the English today and the English if it
moved**, the call sites, how many of the seven locales read their own language now and would then, and whether a test already
pins it. Three ways to answer are written out — move them all, move only group A, leave them — **any of them complete**, and a
per-row answer is fine because the rows are independent. The question is also **row 13 of section 0's ranked list**, so it is
visible without reading as far as section 2a.

### The table is the census, not a snapshot of it

A table written once goes stale the first time a pass moves a row, and a stale table of a decision is worse than no table: it
invites an answer about rows that are already corrected. Three new tests in
`tests/Unit/Localization/NoWordIsAskedForInASpellingNoTranslatorWroteTest.php` check it against the live census:

| test | what it refuses |
|---|---|
| `test_every_spelling_the_census_still_reports_is_tabulated_where_the_owner_reads_it` | a row the census reports and the table does not carry |
| `test_the_owners_wording_table_names_no_spelling_the_census_has_stopped_reporting` | a row in the table the census has stopped reporting |
| `test_the_owners_wording_question_states_the_size_the_census_measures` | the sentence **"33 keys, 55 call sites, 47 files."** disagreeing with the measurement, in that order |

The file count is the distinct files behind the reported keys, read from `keysTheSourceAsksFor()` and not from the prose.

**Both directions were proved, by name.** Deleting the `LIVE` row: *"the census reports 33 spellings and section 2a of
docs/gcc/OWNER_DECISION_REGISTER.md tabulates 32; these are asked for in a spelling some locales never translated and appear
in no table the owner reads: LIVE"*. Planting a row for `a_row_already_corrected`: *"section 2a … still asks the owner to
decide the wording of spellings this census no longer reports, so the table is describing work that is already done"*. Both
planted changes were reverted and the register checked **byte-identical** against a checksum taken before them.

### A mistake worth carrying forward

Reverting the first planted change was done with `git checkout -- docs/gcc/OWNER_DECISION_REGISTER.md`. That restores the file
from the index, and section 2a was still **uncommitted** — so the whole section went with the planted row. It was rebuilt from
the generated table with the two measured corrections re-applied, and the second tooth was then proved by reversing the exact
edit instead. **The rule this programme already had for source files applies to documents too, and harder while the document
is uncommitted: restore a tooth by reversing the edit you made, never by `git checkout`.**

---

## Test results

| what | result |
|---|---|
| `tests/Unit/Localization/NoWordIsAskedForInASpellingNoTranslatorWroteTest.php` | **24 tests, 261 assertions, 0 failures** (21 / 251 before this pass) |
| the focused net (`tests/Unit/Localization`, `tests/Feature/Localization`, `tests/Fixtures/LanguageFileGuard`, `tests/Unit/Ci`, `tests/Unit/Architecture`) | see the commit message |
| `resources/lang` after every run | **unchanged** |

The one PHPUnit notice is repository-wide and pre-existing: the `phpunit.xml` schema deprecation.

---

## What this pass did NOT do

- **It corrected nothing.** All 33 rows are left exactly as they are; the ceiling stays 33 and the floor 25. Correcting one
  would be editing the owner's copy.
- **It did not merge anything.** *"Merge when green"* of 2026-12-15 names round 21 (section 0a of the register). **Round 22
  has no merge approval and must ask again.**
- It did not touch `resources/lang`, production data, payments, credentials, `PILOT_BASELINE` or the seller app's version.
- It did not change `readsTheSameToAnEnglishReader()`, which strips a trailing `.!?:;,…` and lowercases **by design**.

---

## State

| | |
|---|---|
| `main` | `d6ab662b8f709c93a2834729b406fd2e09ba1914` |
| branch | `claude/r22-seven-keys-the-widest-family-left`, cut from `d6ab662b` |
| last pushed branch head | `ec3feb98` (the fifteen corrections and the two census fixes) |
| this pass | committed on top of it; the commit message carries the SHA actually pushed |
| pull request for round 22 | **none opened yet** |
| branch upstream | **`origin/claude/r22-…`** now, after the first explicit-refspec push set it. The refspec below is still the safe form |

```bash
git push -u origin claude/r22-seven-keys-the-widest-family-left:refs/heads/claude/r22-seven-keys-the-widest-family-left
```

---

## First executable next step

**The spelling family is closed from a session's side.** Pick the next code card from the measured CODED backlog instead.
Measured on this head with `docs/gcc/audits/2026-11-24-post-merge-assessment/count.php`: **MET 1,583 / CODED 114 / MISSING 78
of 1,775** (96% in code, 89% proven). Of the 114 CODED rows, **27 say in their own text that no test covers them** — the
honest batch that needs no decision from anybody — and they sit at **axis-i 10, axis-m 9, axis-d 5, axis-a 1, axis-b 1,
axis-k 1**:

```bash
cd /home/user/lavkoo && grep -n '^\s*- \[CODED\]' docs/gcc/tracker/axis-i-marketing-policies-and-operations.md | grep -i 'no test'
```

Read the criterion's own tail, which names the specific missing thing, and write the test it asks for. Start with axis-i,
the largest group. Do **not** reword a criterion to move it, and do not raise a row to MET without a CI run that executed the
test on the head being cited.

---

## The four gates — commit FIRST, then gate (they are revision-based)

```bash
php scripts/ci/leak-guard.php --base=origin/main
```

```bash
php scripts/ci/arabic-review-guard.php --base=origin/main
```

```bash
php scripts/ci/language-files-unchanged.php
```

```bash
git diff --name-only origin/main...HEAD | php scripts/ci/documentation-only-change.php
```

`language-files-unchanged.php` takes no base argument: it scans the WORKING TREE.
`documentation-only-change.php` takes paths on argv or stdin, **not** `--base=`. Its `true` only makes CI skip heavy jobs on a
pull request; it never fails a run, and off a pull request it always answers `false`.

**A push cancels the in-flight CI run, with roughly ten minutes' delay.** That is deferred coverage, not lost coverage.
