# Handoff — round 22, second pass: the census was asking the wrong question twice

**Written** 2026-12-15, after the pass's work was measured and before it was committed.
**Branch** `claude/r22-seven-keys-the-widest-family-left`.
**Last pushed SHA, confirmed from GitHub, not from a local reflog:** `79e4de1aeeeeb7574b4457a8c755273af1ca8266`
(`gh api repos/fullstackfull/lavkoo/git/ref/heads/claude/r22-seven-keys-the-widest-family-left`).
**`main` of record:** `d6ab662b8f709c93a2834729b406fd2e09ba1914` — round 21, pull request
[230](https://github.com/fullstackfull/lavkoo/pull/230), merged 2026-12-15T08:08:24Z. Unchanged by this pass.

---

## What this pass did

The card asked for seven keys. Measuring them first found that the instrument was wrong, twice, and following that was the
pass.

### Defect one — a sibling no English file holds was skipped

`spellingsThatCostAReaderTheirOwnLanguage()` compares the English a reader sees today against the English they would see under
a sibling spelling. The tenth pass taught it that a key `resources/lang/en` has no row for is shown `ucfirst()` of the key,
because that is what `translate()` manufactures — and applied the lesson to the asked spelling only. The sibling kept
`?? null` followed by `continue`.

```php
// before
$english = $textsByLocale['en'][$sibling] ?? null;
if ($english === null || $loosely($english) !== $loosely($lookup)) {
    continue;
}

// after
$english = $textsByLocale['en'][$sibling] ?? $this->theTextTranslateInventsFor($sibling);
if ($loosely($english) !== $loosely($lookup)) {
    continue;
}
```

Three keys were invisible because of it, each one translated by four locales under a sibling and by none under the spelling
the code asks for: `Digital_Product_variations_are_required`, `Minimum_Order_Amount`, `to_save_the_changes`. All three turn
out to be wording rows (the sibling gains an exclamation mark, loses two capitals, gains a full stop), so the fix moved no
work — but the census was reporting 44 where the truth was 47, and **a census that undercounts is the one failure a ceiling
cannot catch.**

### Defect two — the best sibling was ranked by locale count alone

Where a key had several translated siblings, the widest won, even when it cost the English reader a capital and a narrower one
cost nothing. Measured case, exact: `identify_Number`'s `en` text is 'Identify Number'; `identify_number` reaches `sa`, `bd`,
`in`, `ks` and reads 'Identify number'; `Identify_Number` reaches `sa`, `ae`, `ks` and reads 'Identify Number' — the label's
own text. The twelfth pass saw the four-locale proposal, saw the English change, and held the row as the owner's wording
question. **It was right to hold what it was shown and it was shown the wrong sibling**, so the row sat in that question for
two passes with a free correction beside it.

The ranking now prefers a byte-identical English first, then locale count, then the spelling that sorts first, and every row
carries the new fact `leaves_the_english_alone`. That flag replaces the by-hand split every pass from the eighth onward had
re-derived from `resources/lang/en/*.php`.

### Fifteen keys corrected, 36 call sites, 29 files

Three from the family the card named (`android`, `Category_name\t`, `identify_Number`, the last two reachable only because of
the two fixes above) and twelve the flag reported as free the moment the census could see them: `Campaigns`, `Items_total`,
`Platform`, `Reset_your_password`, `closed`, `icon_field_is_required`, `just_now`, `pos`, `product_Image`, `search_Criteria`,
`url`, and the robots.txt sentence. **Every pair was checked against `resources/lang/en/*.php` by hand, not taken from the
census**: `pos` -> `POS` is 'POS' both ways, `url` -> `URL` is 'URL' both ways, `search_Criteria` -> `Search_Criteria` is
'Search Criteria' both ways, and so on for all fifteen.

The only reader-visible change in the entire rewrite: `ks`, for the key carrying a stray tab, moves from `'اسم القسم'` to the
`'اسم الفئة'` that its four sibling spellings already hold — a locale file disagreeing with itself, settled toward its own
majority.

### The three-part scan, clean

1. **The old English text as a substring**, across every corrected pair at once: no other caller depends on it.
2. **The keys as quoted literals** under `tests/` and `Modules/*/tests`: 168 hits, read one by one. Every one a database
   column, order type, permission name, theme name, HTTP response field or status value. **Zero `translate()` calls in tests
   naming any of the fifteen**; two reads-as-text hits, both naming other files.
3. **The touched files by path AND by basename**: route paths and route names only, no fixture naming a view. (This third
   part exists because an earlier pass's key sat inside a longer census key and the literal scan missed it.)

---

## Numbers

| | keys | call sites | files |
|---|---|---|---|
| as the previous pass left it | 44 | 86 | 68 |
| once both defects were fixed | 47 | 90 | not measured |
| after the fifteen rewrites | **33** | **55** | **47** |

- Ceiling `SPELLINGS_THAT_COST_A_READER_THEIR_LANGUAGE`: **44 -> 33**.
- Floor `SPELLINGS_THE_CENSUS_MUST_STILL_FIND`: **25, untouched** — a floor that moves with the ceiling proves nothing.
- Held list `SPELLINGS_WHOSE_SIBLING_CHANGES_THE_ENGLISH_A_READER_SEES`: **15 -> 14 rows**; `identify_Number` leaves it as a
  row that was never a wording question, and the test is renamed to the number it checks.
- New constant `SPELLINGS_THE_CENSUS_LEARNT_TO_PREFER`: **15 rows**, merged into the ceiling test's by-name assertions.
- Guard: **19 tests / 231 assertions -> 21 tests / 251 assertions, 0 failures.**

**All 33 remaining rows answer `leaves_the_english_alone` false.** Fifteen are pinned by name with their reason (`LIVE`, which
`.claude/rules/status.md` names by its own spelling, and the fourteen whose sibling changes the English); the other 18 are the
same kind of row, unpinned only because no pass has put them to the owner. **There is nothing a session may correct on its own
judgement left in this census.**

---

## Test results

| what | result |
|---|---|
| `tests/Unit/Localization/NoWordIsAskedForInASpellingNoTranslatorWroteTest.php` | **21 tests, 251 assertions, 0 failures** |
| the focused net (`tests/Unit/Localization`, `tests/Feature/Localization`, `tests/Fixtures/LanguageFileGuard`, `tests/Unit/Ci`, `tests/Unit/Architecture`) | see the commit message — run after the documents were written |
| `resources/lang` after every run | **unchanged** (`git status --porcelain resources/lang` empty) |

The one PHPUnit notice is repository-wide and pre-existing: *"Your XML configuration validates against a deprecated schema"*,
from `phpunit.xml`, not from this pass.

### The rewrite tooth, proved and reverted

`translate('Identify_Number')` was put back to `translate('identify_Number')` in
`resources/views/admin-views/employee/add-new.blade.php`, and the guard refused it **by name**:

```
'identify_Number' is being asked for again where 'Identify_Number' is the spelling translators wrote for more readers;
this call was corrected once already
Failed asserting that an array does not have the key 'identify_Number'.
```

The call site was then restored and **all 29 touched files verified byte-identical** against a checksum taken before the
revert (`md5sum -c`, 29 of 29 OK).

---

## What this pass did NOT do

- **It did not merge anything.** The owner's *"Merge when green"* of 2026-12-15 names round 21 and is recorded as section 0a
  of [OWNER_DECISION_REGISTER.md](../OWNER_DECISION_REGISTER.md). **Round 22 has no merge approval and must ask again.**
- It did not answer the wording question. One decision by whoever owns the English clears all 33 rows at once.
- It did not touch `resources/lang`, production data, payments, credentials, `PILOT_BASELINE` or the seller app's version.
- It did not change `readsTheSameToAnEnglishReader()`, which strips a trailing `.!?:;,…` and lowercases **by design**. It
  PROPOSES rows this programme then HOLDS. It is not buggy; do not go hunting in it.

---

## State

| | |
|---|---|
| `main` | `d6ab662b8f709c93a2834729b406fd2e09ba1914` (round 21, PR 230) |
| branch | `claude/r22-seven-keys-the-widest-family-left`, cut from `d6ab662b` |
| last pushed branch head | `79e4de1a` (the merge record) |
| this pass | committed on top of it; see the commit message for the SHA actually pushed |
| pull request for round 22 | **none opened yet** |
| branch upstream | **`origin/main`** — `git checkout -b` set it, so a bare `git push` would go to `main`. Always push with the explicit refspec below. |

```bash
git push -u origin claude/r22-seven-keys-the-widest-family-left:refs/heads/claude/r22-seven-keys-the-widest-family-left
```

---

## First executable next step

Tabulate all 33 remaining rows for the owner in one table — key, sibling, English before, English after, call sites, locales
that read their own language now and under the sibling — and put it where the owner reads it, with the one question it asks.
This is now mechanical, because the census states which kind each row is:

```bash
php /tmp/claude-0/s/246064219848/scratchpad/census323.php > /tmp/claude-0/s/246064219848/scratchpad/census-table.json
```

Each row of `rows` carries `asked`, `sibling`, `sites`, `now`, `then`, `en_now`, `en_then`, `leaves_the_english_alone`. All 33
answer that last field false, so the table is the whole census, sorted however reads best. **One decision clears the family
that opened at 311 keys.**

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
