# Round 22, eighth pass — the spelling census learns to read a key out of a conditional (card #328)

**Date:** 2026-12-15
**Branch:** `claude/r22-seven-keys-the-widest-family-left`
**Last pushed head, confirmed from GitHub before this pass:** `faaa724a6ee29f65032ba512463840ba0fe6e196`
**`main` of record, confirmed from GitHub in the same breath:** `d6ab662b8f709c93a2834729b406fd2e09ba1914` (round 21, pull request 230, merged 2026-12-15T08:08:24Z) — **unchanged; round 22 is pushed, not merged, and has no merge approval**
**Head this pass leaves:** `644cd11cdf5b1f38898cdd5c202829cf8e0b3284` — read back from GitHub with `gh api .../git/ref/heads/...`, which also reports it as **5 files, +655/−52**

---

## What was blind, and the proof it mattered

`NoWordIsAskedForInASpellingNoTranslatorWroteTest` read a `translate()` key only where the call handed over a plain quoted
literal. A key written inside a conditional is a known constant string in a position neither collector could read, so
`translate($sort == 'ASC' ? 'low_to_high' : 'high_to_low')` was read as nothing at all. **Six passes of this census, and every
pin test of every family they corrected, were blind to those calls.**

The proof was found by the sixth pass's own scan, not by reasoning: `customer-view.blade.php:387` was still asking for
`'Shipping Address'` — one of the spellings that pass had just moved — while
`test_no_call_asks_again_for_a_spelling_the_themes_directory_was_hiding` asserted that nothing asked for it any more. It was
corrected by hand and could not be pinned, because the census could not report it.

## What is done

| | |
|---|---|
| One reader | `theLiteralKeysTheCallHandsOver()`, used by both collectors, now `theTranslateCallsPhpMakes()` and `theTranslateCallsABladeTemplateMakes()` |
| What it reads | a literal; a parenthesised literal; a ternary whose arms are both readable, to any depth. A ternary's CONDITION is never read — it decides which arm is taken and is not itself a key |
| What it refuses | `?:` and `??`, whose left operand is almost never a literal; a variable; a concatenation; a class constant; a method call. Six such shapes are pinned as unreadable by a test |
| Blade | a template cannot be tokenised whole (everything outside `<?php` is one `T_INLINE_HTML` token), so each call is found as text and the tail from it is tokenised as PHP, stopping at the call's own closing bracket |
| Cost | the plain literal is still read by the pattern this census always used, so the tokeniser is paid only where that finds nothing: the guard went 21.5s → 32.1s |
| The blind spot, counted | `callsWhoseKeyNoCensusCanRead()` reports every runtime-built key by file and line; `CALLS_WHOSE_KEY_IS_BUILT_AT_RUNTIME = 1550` is a ceiling on positions (eleven lines hand over two keys each, so 1,561 calls) |
| One free row corrected | `Pending_Products` → `pending_Products` at `vendor-views/product/list.blade.php:3`, pinned in `SPELLINGS_THE_CONDITIONAL_ARMS_FREED` |
| Five wording rows to the owner | **section 2c** of `docs/gcc/OWNER_DECISION_REGISTER.md`, with **register row 15** |
| `resources/lang` | untouched — 0 dirty files, checked after every run |

## What was measured, before anything moved

- The five directories make **35,998** `translate()` calls: **34,364** hand over one literal, **73** hand over literals inside a
  conditional, **1,561** build the key at runtime. The three add up to the whole.
- **The new reader loses nothing the old collectors read.** The two key multisets were compared file by file across all 6,623
  files: the old collector's keys are a subset at every one of them. **0 files of drift.**
- Reading the 73 added **52 distinct keys**, 14,090 → 14,142, and produced six findings: one free, five wording.
- `customer-view.blade.php:387`'s two arms produce **no** new census row, because both were already corrected by hand. What
  changes is that a revert of either now fails by name.

## The five rows that are the owner's (section 2c)

| Asked for as | Would move to | English today | English after | Sites | own language |
|---|---|---|---|---|---|
| `high_to_low` | `High_to_Low` | High to low | High to Low | 2 | 0/7 → 5/7 |
| `low_to_high` | `Low_to_High` | Low to high | Low to High | 2 | 0/7 → 5/7 |
| `approved_products` | `approved_Products` | approved products | approved Products | 2 | 4/7 → 5/7 |
| `Delivery_man_payment_has_been_approved_successfully!` | same without `!` | …successfully! | …successfully | 1 | 0/7 → 0/7 |
| `Delivery_man_payment_request_has_been_Denied_successfully!` | same without `!` | …successfully! | …successfully | 1 | 0/7 → 0/7 |

**5 keys, 8 call sites, 4 files.** Section 2c says plainly that the last two **gain nobody their own language**: neither spelling
is held anywhere, the destination is held by `en` alone in English, and the only change is the exclamation mark. They are listed
because the census reports them and because hiding a row whose gain is nil would be choosing for the owner.

## The teeth, each reversed by reversing the edit and never by `git checkout`

1. `'Billing_address'` → `'Billing Address'` in the customer-view ternary failed **two tests by name** —
   `test_no_call_asks_again_for_a_spelling_the_owner_answered_for_the_storefront` and the sibling clause's `$corrected` loop.
   **This is the pin the sixth pass could not have.** `md5sum -c` confirmed the reversal byte-identical.
2. `'pending_Products'` → `'Pending_Products'` failed `test_no_call_asks_again_for_a_spelling_the_conditional_arms_freed` by
   name, and the sibling clause as well.
3. Changing one destination in section 2c's table failed the new cross-check in the direction that catches a table drifting from
   the code.

## The gates, and the net

The four gates on `644cd11cdf5b1f38898cdd5c202829cf8e0b3284`, each run after the commit because three are revision-based:
**leak-guard exit 0**, **arabic-review-guard exit 0**, **language-files-unchanged exit 0**, **documentation-only `false`**. The
guard's own file: **35 tests, 656 assertions, 0 failures**.

The 11-directory net on that same head — `tests/Feature/{Catalog,Coupon,Localization,Pos,Security,Storefront,Wallet}` and
`tests/Unit/{Architecture,Ci,Localization,Storefront}` — ran **green**:

```
Time: 01:05:18.283, Memory: 4.76 GB

OK, but there were issues!
Tests: 15335, Assertions: 145026, PHPUnit Deprecations: 1, Skipped: 174.
```

`OK, but there were issues!` is PHPUnit's wording for a run that saw deprecations or skips and **no failures**; the log holds no
`FAILURES`, no `ERRORS`, no numbered failure block and no `Failed asserting` line. The single deprecation is the
repository-wide XML-schema notice that every run of this checkout reports.

## What is NOT done, and must not be done without an answer

- **Round 22 has NO merge approval.** *"Merge when green"* answered round 21 and nothing else; the two *"Move them all"* answers
  covered 33 and 47 translation keys and nothing else.
- **Section 2c is OPEN.** No session may move one of its five rows on its own judgement, and none may add the asked spelling to
  `resources/lang` to make it resolve — that would silence the census without a translator having written anything.
- G0 stays open. No production deploy, no production data, no real payments, no force-push, no seller app version change.
- **Card #325** is still open: the tests the 10 CODED axis-i rows say nobody wrote.

## The first executable next step

```
cd /home/user/lavkoo && git log --oneline -3 && \
  gh api repos/fullstackfull/lavkoo/git/ref/heads/claude/r22-seven-keys-the-widest-family-left --jq '.object.sha'
```

Then card **#325**: write the tests the 10 CODED axis-i rows say nobody wrote, then axis-m's 9 and axis-d's 5. A new test file
must be declared in `CiEveryTestDirectoryRunsOnARealEngineTest`, `TheChunkedGateCoversEveryTestDirectoryTest`,
`CiTheSqliteSuiteSplitRunsEveryTestTest` and `CiSalesChannelSplitCoversEveryTestTest`, or it runs in no CI job.
