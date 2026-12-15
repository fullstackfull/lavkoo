# Round 22, fourth pass — the owner answered "Move them all", and the census reads zero

**Date:** 2026-12-15
**Branch:** `claude/r22-seven-keys-the-widest-family-left`
**Last pushed head, confirmed from GitHub before this pass:** `62b1b1c41b0c6e8e6cb269d790b57c76470bae82`
**`main` of record, confirmed from GitHub:** `d6ab662b8f709c93a2834729b406fd2e09ba1914` (round 21, pull request 230, merged 2026-12-15T08:08:24Z)
**Head this pass leaves:** the commit this file is part of, read back from GitHub with `gh api .../git/ref/heads/...` after the push and recorded in `EXECUTION_STATE.md`.

---

## The owner's answer

Section 2a of `docs/gcc/OWNER_DECISION_REGISTER.md` put one question to the owner: move all 33 remaining spellings, move
only the twelve where a full stop moves, or leave them. **The owner answered, in their own words: "Move them all."**

All 33 were moved. **47 files, 55 call sites.** The English a reader sees changed exactly as the table's *English if moved*
column says, and one to four locales a row now read their own language where they read a humanised English key.

**The census that opened at 311 keys over 109 call sites in 83 files on 2026-12-13 measures `keys 0, sites 0, files 0`** —
against the four directories it reads, which is not the whole tree; see the new card below.

---

## What is done

| | |
|---|---|
| 33 call families repointed | 47 files, 55 call sites, three of them concatenation-aware |
| Two source-text pins updated | `tests/Unit/Architecture/TheTwoProductFormsRefusalsHaveOneOwnerTest`'s `SHARED` and `EACH_FORMS_OWN` |
| Two test expectations updated | `AdminMenuNamesRulesAndLegalApartTest` (`platform_policies`) and `StorefrontThemeAppCompatibilityTest` (`recently_viewed`, two lines) — both are call sites the census counts, in `tests/` |
| One section label moved | `app/Services/Theme/SectionRegistry.php` `'label' => 'Recently_Viewed'`, because the admin theme screen renders it through `translate($gap['label'])` — a key no census can see |
| One theme call site moved | `resources/themes/default/layouts/front-end/app.blade.php:243` still asked `something_went_wrong!` while the admin and vendor layouts had moved |
| Guard rewritten for zero | ceiling retired, floor retired, two held lists and three tests retired, one pinned record constant, two new tests |
| Section 2a rewritten | ANSWERED, tables kept as the record, checked both ways against the constant |
| Row 13 of the ranked table | reads ANSWERED |

## What is NOT done

- **Round 22 has no merge approval.** *"Merge when green"* answered round 21 and nothing else. Ask when the round is ready.
- **The `resources/themes` family is open, measured and not started** — task #327, figures below.
- Task #325 (the 10 CODED axis-i rows whose own text says no test covers them) is untouched.

---

## The pass's own finding: the census is blind to what PHP concatenates after the call

It compares the English of the key `translate()` is handed, in isolation. Three of the 33 were therefore not the wording
changes it called them:

| row | rendered before | rendered after | what it really was |
|---|---|---|---|
| `Digital_Product_variations_are_required` | `translate($key) . '!'` | `translate('..._required!')` | byte-identical, own 0/7 -> 4/7 |
| `discount_can_not_be_more_or_equal_to_the_price` | `translate($key) . '!'` | `translate('Discount_..._price!')` | byte-identical, own 0/7 -> 4/7 |
| `write_a_short_description_of_the_blog.` | `translate($key).' '` | `translate('..._blog').'. '` | byte-identical, own 1/7 -> 5/7 |

A naive key swap would have rendered `the price!!` and turned **four assertions of
`Tests\Feature\Catalog\BothV3ProductFormsRefuseTheSameTaxAndDiscountTest`** red, whose `DISCOUNT_REFUSAL` is the rendered
sentence. The rewrite dropped the `. '!'` with the key and moved the blog sentence's stop into the concatenation.

**The cousin of that blindness, found in the same scan:** a key handed to `translate()` through a VARIABLE is invisible too.
`resources/views/admin-views/theme/index.blade.php:230` renders `translate($gap['label'])`, and the label comes from
`SectionRegistry`'s `'label' => 'recently_viewed'`. Moving only the visible call sites would have left the storefront heading
reading *Recently Viewed* and the admin warning reading *Recently viewed*, from the same concept. The registry's label moved
with them, and the assertion on what the registry returns moved with it.

---

## NEW, measured, not started: the census never read `resources/themes` (task #327)

`DIRECTORIES_THAT_ASK_FOR_WORDS` is `['app', 'resources/views', 'Modules', 'tests']`. `resources/themes` asks for **1,617
keys** and has never been scanned. Merging it in: **89 more keys over 165 call sites in 61 files — 31 free, 58 wording**, and
**every one of the 89 is asked for only there**, so none overlaps the 33 answered. They are a different shape: keys written
as English phrases with spaces (`'Shipping Fee'`, `'Item condition'`, `'Product Type'`).

It is written into the guard's own docblock rather than left as session knowledge, so nobody reads "zero" as "the whole tree".
It was NOT opened in this commit: carrying out the owner's answer and opening a new 89-key family at once would hide each
behind the other.

---

## Verification

- Guard alone: **22 tests / 341 assertions / 0 failures** (was 24 / 261; three tests retired, two written).
- **Tooth, by reversing the edit and never by `git checkout`:** `translate('Digital_Product_variations_are_required!')` at
  `app/Http/Requests/ProductAddRequest.php:191` put back WITH its `. '!'`. Two tests failed by name — the clause's by-name
  loop and the new source-level pin. Reversed; `md5sum -c` confirmed the file byte-identical.
- `resources/lang` verified unchanged after every run of the pass (`git status --porcelain resources/lang` empty).
- **A mistake worth recording:** the first attempt ran two PHPUnit suites at once, and
  `CiLanguageFilesStayUnchangedTest::test_with_the_switch_on_the_test_that_wrote_the_key_is_the_one_that_fails` failed with
  *"Another test run (pid 1362) is live … Both runs write resources/lang, so neither can say which test wrote a key"*. That is
  the guard working, not a defect. **Never run two suites concurrently in this checkout**; run them one after the other.

- **Focused net** (`tests/Unit/Localization tests/Feature/Localization tests/Fixtures/LanguageFileGuard tests/Unit/Ci
  tests/Unit/Architecture`): **1,171 tests / 80,519 assertions / 0 failures / 150 skipped**, exit 0.

- **Touched-directory net** (`tests/Feature/Storefront tests/Feature/Catalog tests/Feature/OperationalCosts
  tests/Feature/SalesChannels Modules/TaxModule/tests`, none of which the focused net covers and all of which this change
  reaches): **9,695 tests / 67,198 assertions / 0 failures / 13 skipped**, exit 0, 1h 04m. `Modules/Blog` has no test
  directory; its views are covered by the guards under `tests/Unit/Architecture`, which the focused net ran.
- `docs/gcc/tools/which_tests_name.php` was run over the change and named almost the whole suite, because
  `resources/views/layouts/admin/app.blade.php` and `app/Http/Controllers/Web/WebController.php` are named by tests
  everywhere. The two nets above are the directories whose tests assert the moved TEXT or KEYS, which is what the
  three-part scan identified.

**The four gates, on the commit this file is part of** (they are revision-based, so the commit comes first and the gates
read it against `origin/main`):

| gate | answer |
|---|---|
| `leak-guard.php --base=origin/main` | *nothing that looks like a secret or personal data was added* — exit 0 |
| `arabic-review-guard.php --base=origin/main` | *every Arabic line this change adds is on the reader's list, and every line the base already holds is filed as text that has landed* — exit 0 |
| `language-files-unchanged.php` (no base; it reads the WORKING TREE) | *the run left `resources/lang` exactly as it was* — exit 0 |
| `git diff --name-only origin/main...HEAD \| documentation-only-change.php` | `false` — a code change, so CI's heavy jobs run

---

## The first executable next step

Task #327: add `'resources/themes'` to `DIRECTORIES_THAT_ASK_FOR_WORDS` in
`tests/Unit/Localization/NoWordIsAskedForInASpellingNoTranslatorWroteTest.php`, run the guard, and read what each of the
three clauses reports. The sibling clause goes from `assertSame([], $costly)` to 89 rows, so the new family needs a
deliberate ceiling with its reason written beside it — do not widen the assertion quietly. Then correct the 31 free rows with
the three-part scan and a tooth proved by reversing the edit, and tabulate the 58 wording rows for the owner the way section
2a tabulated the 33.

---

