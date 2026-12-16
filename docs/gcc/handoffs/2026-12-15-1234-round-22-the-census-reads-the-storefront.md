# Round 22, sixth pass — the census reads the storefront at last, and 47 keys go to the owner

**Date:** 2026-12-15
**Branch:** `claude/r22-seven-keys-the-widest-family-left`
**Last pushed head, confirmed from GitHub before this pass:** `d8897fea17ac08d4ef32c70f469324c10cda9779`
**`main` of record, confirmed from GitHub:** `d6ab662b8f709c93a2834729b406fd2e09ba1914` (round 21, pull request 230, merged 2026-12-15T08:08:24Z)
**Head this pass leaves:** `76f0d33778d363f189d7383adbe3091ca9009028` — the 53-file pass commit, read back from GitHub with `gh api .../git/ref/heads/...` and recorded in `EXECUTION_STATE.md`. This file and the register row land in the follow-up commit on top of it.

---

## What this pass found

`DIRECTORIES_THAT_ASK_FOR_WORDS` named `app`, `resources/views`, `Modules` and `tests`. It had never named
**`resources/themes`** — the whole customer-facing storefront, which asks for **1,617 translation keys of its own**. Every
spelling clause of this round, and every family it corrected, was measured over a tree with the shop front missing. With the
directory added, the tree reports **14,131 distinct keys** asked for. This pass corrected **45** of the rows that opened
up; the three clauses are left reporting **56 rows naming 47 distinct keys over 75 call sites in 37 files**, which is
section 2b.

## What is done

| | |
|---|---|
| `resources/themes` added to the census | fifth directory; the tree now reports 14,131 distinct keys asked for |
| 45 rows corrected | **94 call sites in 49 files** — 48 under `resources/themes`, one under `resources/views` |
| `SPELLINGS_THE_THEME_COPY_NEVER_RECEIVED` | 16 rows: the key is already in a family constant of an earlier pass of this round, and the theme copy beside `resources/views` had never been carried across |
| `SPELLINGS_THE_THEMES_DIRECTORY_FREED` | 29 rows: the sibling renders byte-identical English, so only the key moved |
| Three rows rescued from the owner's question | the already-decided list was matched on the key as SPELLED, not as `translate()` LOOKS IT UP; `Due amount` / `Due_amount` are one lookup |
| Section 2b of `OWNER_DECISION_REGISTER.md` | **56 rows naming 47 keys over 75 call sites in 37 files**, every row with its English before and after, call sites, and locales now -> then |
| Three clause assertions converted | `assertSame([], ...)` became a comparison against the exact named list each clause may report |
| Two new tests | the 45-row source pin (90 assertions) and the section-2b cross-check, both directions |
| One orphaned docblock repaired | the fifth pass's insertion had left section 2a's record describing the themes test |
| One blind-spot site corrected by hand | `admin-views/customer/customer-view.blade.php:387`, shipping arm |
| Card #328 opened | the non-literal `translate()` key family, with its measurement |

## What is NOT done, and must not be done without an answer

- **Section 2b is OPEN.** 47 keys whose English changes. **Nothing in 2b may move without the owner's answer.** The three
  ways to answer are written in the section: move them all, move only the ten the code resolves to nothing, or leave them.
- **Round 22 has no merge approval.** *"Merge when green"* answered round 21 and nothing else. Ask when the round is ready.
- **Card #328 is not started.** 1,677 `translate()` calls hand over a key no census can read.
- **Card #325 is still pending**: the tests the 10 CODED axis-i rows say nobody wrote.

## The three rows the lookup rescued

The planning script matched the already-decided families against the key as the source spells it. `translate()` turns every
space into an underscore before it looks a key up, so these three fell past the constants, were classified afresh, and came
out as questions to ask. They were not questions: the destination was already in the tree.

| asked for as | same lookup as | destination, already shipped | sites | own language, now -> then |
|---|---|---|---|---|
| `Due amount` | `Due_amount` (2/7 family) | `Due_Amount` | 1 | 2/7 -> 5/7 |
| `Order status` | `Order_status` (3/7 family) | `Order_Status` | 1 | 3/7 -> 5/7 |
| `Shipping address` | `Shipping_address` (3/7 family) | `shipping_Address` | 2 | 3/7 -> 5/7 |

`web-views/order/tracking.blade.php` asks for `Due_Amount` at line 138 and asked for `Order status` at line 51, so leaving
them would have read 'Due Amount' over 'Order status' on one tracking page. Two of the four call sites carry
`text-capitalize`, so the browser was already rendering the capital the key now asks for. All three read the same to an
English reader by `readsTheSameToAnEnglishReader`; the strict `leaves_the_english_alone` flag calls them wording, which is
why they were caught in the owner's list in the first place, and why they are recorded as a wording change in the constant's
docblock rather than as free rows.

## The blind spot, and why it is a card and not part of this pass

`keysTheSourceAsksFor()` reads a key only where it is a plain quoted literal in the call. Measured over the five
directories on 2026-12-15: **1,677 call sites** whose first argument is not a plain literal, about **75** of them handing
`translate()` quoted literals inside a ternary — a known constant string in a position the regex cannot read.

This family has now been met twice. The fourth pass met it at
`app/Services/Theme/SectionRegistry.php`'s `'label' => 'Recently_Viewed'`, rendered through `translate($gap['label'])`, and
corrected that by hand. This pass met it at `resources/views/admin-views/customer/customer-view.blade.php:387`:

```
translate($address['is_billing'] == 0 ? 'Shipping Address' : 'Billing Address')
```

`'Shipping Address'` is one of the 45 this pass moved, so `test_no_call_asks_again_for_a_spelling_the_themes_directory_was_hiding`
asserted "nothing asks for it any more" while that call did. The shipping arm was corrected to `shipping_Address` — 7/7 held
either way, own language 4/7 -> 5/7, English byte-identical. The billing arm was **left**: its only better-covered sibling
`billing_address` reaches 5/7 but reads 'billing address', so it is wording. That call is **not pinned** and cannot be until
the collectors read a conditional, which is card #328. Teaching them will reveal new rows, each free (correct it) or wording
(tabulate it); `'Billing Address'` is already known to be one of the wording rows.

## Rules this round has proved, for whoever picks it up

1. **Match a pinned family's destination on the key `translate()` LOOKS UP, never on the key the source spells.** Cost one
   measurement in the fifth pass and three misfiled rows in the sixth.
2. **The free/wording split is `leaves_the_english_alone` — strict byte equality — not `readsTheSameToAnEnglishReader`**,
   which lowercases and strips trailing punctuation and is the test for whether a sibling is safe to PROPOSE.
3. **Prove a tooth by reversing the edit you made, never by `git checkout`**, which once discarded an uncommitted register
   section. Confirm the file byte-identical afterwards with `md5sum -c`.
4. **Run the four-part scan before committing**: old English as a substring; the old keys as quoted literals in `tests/` and
   `Modules/`; the touched files named by tests, by path and by basename; and the old keys as quoted literals across
   `app resources Modules config routes database storage public/json`. The fourth part found the blind spot above, and found
   two in the fourth pass.
5. **Never run two PHPUnit suites concurrently in this checkout.**
6. **Commit before the gates**, which are revision-based, except `language-files-unchanged.php`, which scans the working tree
   and takes no base argument.

## Last test results

| What was run | Result |
|---|---|
| `tests/Unit/Localization/NoWordIsAskedForInASpellingNoTranslatorWroteTest.php` | **27 tests, 489 assertions, 0 failures**; `resources/lang` left exactly as it was |
| The tooth, planted and reversed | `translate('Order status')` put back at `web-views/order/tracking.blade.php:51` failed **exactly two tests by name** -- the sibling clause and the themes pin -- and nothing else (27 tests, 377 assertions, 2 failures). Reversed; `md5sum -c` reports the file **OK**; the guard is back to 27/489 |
| The net: `tests/Unit/Localization tests/Feature/Localization tests/Fixtures/LanguageFileGuard tests/Unit/Ci tests/Unit/Architecture tests/Feature/Storefront tests/Feature/Address` | **8,540 tests, 122,335 assertions, 1 failure, 155 skipped**, about 32 minutes. The one failure is below |
| The four gates on `76f0d337` | leak-guard, arabic-review-guard, language-files-unchanged all green; documentation-only reports `false` |
| `php -l` | clean on all 49 touched files |

**The one red, and its fix.** `Tests\Unit\Ci\MigrationRegisterIsCompleteTest::test_the_register_is_what_its_tool_produces`
reported the committed register is not what its generator produces. Running
`php docs/gcc/tools/build_migration_register.php`, as the failure message instructs, rewrote **one line** of
`docs/gcc/MIGRATION_REGISTER.md`: the `storefront` column of
`2026_12_31_100000_add_storefront_to_payment_routing_rules.php`, `307 test files` -> `308 test files`. The drift is this
pass's own: the register counts test files that mention a column name as a word, and the guard file now carries
`storefront` in its section-2b prose. Same family as cards #95 and #276. The regenerated register is in the follow-up
commit. **A new test file in this repository moves that count, so regenerate the register in the same commit that adds
one.**

## The first executable next step

Pick up **card #328** — the only census work left that needs no owner answer — or **card #325**. Card #327's remaining half is
the owner's answer to section 2b and cannot be advanced from this side.

Read first: `docs/gcc/OWNER_DECISION_REGISTER.md` section 2b, then the sixth-pass section at the end of
`docs/gcc/EXECUTION_STATE.md`, then
`tests/Unit/Localization/NoWordIsAskedForInASpellingNoTranslatorWroteTest.php`'s constants, whose docblocks carry the
measurement behind every row.
