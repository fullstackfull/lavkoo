# Round 22, seventh pass — the owner answered "Move them all" again, and the storefront's census reads zero

**Date:** 2026-12-15
**Branch:** `claude/r22-seven-keys-the-widest-family-left`
**Last pushed head, confirmed from GitHub before this pass:** `b369de0f7cf0ed8223eb984488aaef5e18886111`
**`main` of record, confirmed from GitHub in the same breath:** `d6ab662b8f709c93a2834729b406fd2e09ba1914` (round 21, pull request 230, merged 2026-12-15T08:08:24Z) — **unchanged; round 22 is pushed, not merged**
**Head this pass leaves:** `b7e6cbefe31c4ed53982441895bfbc237c9f32c8` — read back from GitHub with `gh api .../git/ref/heads/...`

---

## The owner's word, and exactly what it covers

Asked which way section 2b's **47 storefront spellings** should go, the owner answered **"Move them all"** on 2026-12-15 — the
same answer, in the same words, as section 2a's 33 the pass before. **That authorization covers these 47 translation keys and
nothing else.** It is not a merge approval, not a deploy, not production data, and not G0. Round 22 still asks for its own merge
when it is ready.

## What is done

| | |
|---|---|
| 47 keys repointed | **75 call sites in 37 files, every one under `resources/themes`** — one line per site |
| 3 corrected by hand | the ternary arm at `customer-view.blade.php:387`; the hardcoded JS fallback at `auction-common.js:424`; `_commission-withdraw-panel.understanding.md` |
| Three clause lists emptied | case (4 rows), punctuation (8), sibling (44) — each docblock now records the owner's answer and points at the new constant |
| `SPELLINGS_THE_OWNER_ANSWERED_BY_MOVING_THE_STOREFRONT_TOO` | the 47 as a pin; `$corrected` in clause three now merges **12** constants |
| Two new tests | the 47-row source pin (94 assertions, both directions per key) and `test_the_storefronts_answer_states_the_size_it_moved` |
| Section 2b rewritten | from the question into **ANSWERED**, all 47 data rows kept; register **row 14** marked answered |
| The census | **all three clauses report zero**, over all five directories; the tree asks for **14,090** distinct keys (was 14,131) |
| `resources/lang` | untouched — 0 dirty files, every commit of this round |

## What was measured before anything was touched

- 47 distinct keys, **no key proposes two destinations**, and **all 47 change the English** — none is a free correction.
- Three read the same to an English reader as well (`Paid by Wallet `, `Sub total `, `Variant :`).
- One row's held-locale count **falls**: `Starts At` -> `starts_at`, 5/7 -> 4/7. Reading the actual texts shows why it costs
  nobody: `bd` holds `Starts_At` with the **English string** `'Starts At'` in it, so that reader goes 'Starts At' -> 'Starts at'
  — a capital, not their language — while `sa` and `ae` go English -> Arabic.
- `Sub_total` and `Variant_:` are held by **no** locale today and by all seven after, five in their own language.
- `Log_In` -> `Log_in.`: `sa`, `bd` and `in` gain their own language, `ae` goes English -> English, `ks` keeps the same Arabic
  with a full stop.
- **No reader loses their own language on any of the 47.**

## The tooth

Planting `translate('Variant :')` back at `web-views/users-profile/account-restock-requests.blade.php:89` failed **exactly two
tests by name** — the punctuation clause and the new pin test, whose message read *"'Variant :' is asked for again. The owner
answered on 2026-12-15 that all 47 of the storefront's wording rows move to the spelling translators wrote, and this one belongs
at 'variant'"*. The edit was reversed **by reversing the edit, never by `git checkout`**; `md5sum -c` confirmed the file
byte-identical and the guard went back to 29 tests / 623 assertions.

## The four-part scan

Two real findings, both fixed (the JS fallback and the theme document). Everything else fell in an expected class:
`resources/lang/**` (the language files still hold the old key's own translation, untouched by design), gitignored
`storage/framework/views/*.php`, the guard's own pin constant, `tests/Fixtures/SaudiGolden/order_list.json`'s
`"delivery_man_review": null` (an API column name), `public/json/admin/lang/*.json` (the admin-JS translation system, separate and
out of scope) and `app/Traits/UpdateClass.php:1499` (`"Sign Up"` inside an English FAQ sentence).

Part 3 named **eight** test files that mention a touched file; all eight are unaffected. The one that matters is
`StorefrontMoneyAndSeoTest`, which lists `resources/themes/default/auction/layouts/partials/_header.blade.php` — a file this pass
**did** change — but renders only **lines 10-27**, the `@php($currency_model` to `@endif` region, while this pass's edits are at
208, 333, 336 and 377. `StaffLayoutTest` names the **admin** `_header.blade.php` files, which are different files.

Part 1 read the old English as a substring: **86 hits, 0 findings** — 23 PHP constants, 14 vendored `intl-tel-input` bundles, 6
docblocks, 4 longer keys matched by their prefix, and **4 hardcoded theme strings recorded and not fixed**:
`_acution-checkout.blade.php` is included by nothing at all (the live copy is `_claim-checkout.blade.php`, registered in
`resources/themes/default/file_names.php`), `_script-assets.blade.php:474` is a demo ApexCharts title over placeholder dates
`1/11/2000`, and `_auction-pending-product.blade.php:65` is a live but inert `href="#"` dropdown holding 32 untranslated strings.
All four are hardcoded English no reader ever saw translated — a `.claude/rules/translate.md` gap, not a census key. Wrapping
them would mint new keys with no text in seven locales.

## The gates, and the net

The four gates on `b7e6cbefe31c4ed53982441895bfbc237c9f32c8`, each run after the commit because three of them are
revision-based: **leak-guard exit 0**, **arabic-review-guard exit 0**, **language-files-unchanged exit 0**,
**documentation-only `false`**. The guard's own file is green on its own: **29 tests, 623 assertions, 0 failures**.

**The net was still running when this file was written, and nothing here claims it passed.** The command, from
`php docs/gcc/tools/which_tests_name.php` on this pass's 44 changed files, is 15 directories and **19,493 tests**:

```
./vendor/bin/phpunit tests/Feature/Address tests/Feature/Catalog tests/Feature/Coupon tests/Feature/Fulfillment \
  tests/Feature/Localization tests/Feature/Payments tests/Feature/Pos tests/Feature/Security tests/Feature/Storefront \
  tests/Feature/Wallet tests/Unit/Architecture tests/Unit/Ci tests/Unit/Fulfillment tests/Unit/Localization \
  tests/Unit/Storefront
```

A run that prints no `Tests:` line ran nothing, whatever it exited with. **Read the result before calling this pass verified**,
and record it in `EXECUTION_STATE.md` either way.

## What is NOT done, and must not be done without an answer

- **Round 22 has NO merge approval.** *"Merge when green"* answered round 21 and nothing else.
- G0 stays open. No production deploy, no production data, no real payments, no force-push, no seller app version change.
- **Card #328** is still open: `keysPhpAsksFor` cannot read a key out of a conditional, and `customer-view.blade.php:387`'s
  billing arm is the known uncovered site. It is corrected but **not pinned**.
- **Card #325** is still open: the tests the 10 CODED axis-i rows say nobody wrote.

## The first executable next step

```
cd /home/user/lavkoo && git log --oneline -3 && \
  gh api repos/fullstackfull/lavkoo/git/ref/heads/claude/r22-seven-keys-the-widest-family-left --jq '.object.sha'
```

Then card **#328**: teach `keysPhpAsksFor` and `keysABladeTemplateAsksFor` to read a key out of a conditional whose arms are all
plain literals, measured against the 1,677 non-literal call sites, and pin `customer-view.blade.php:387` once they can see it.

## Postscript, written after the net finished — it is green

The body above was written while the net ran and deliberately claimed nothing about it. It has since finished, after
**01:21:27** against `b7e6cbefe31c4ed53982441895bfbc237c9f32c8` with the working tree clean:

```
OK, but there were issues!
Tests: 19493, Assertions: 164406, PHPUnit Deprecations: 8, Skipped: 227.
```

`OK, but there were issues!` is PHPUnit's wording for a run with deprecations or skips and **no failures and no errors**: the
log holds no `FAILURES`, no `ERRORS`, no numbered failure block and no `Failed asserting` line, and it prints a `Tests:` line,
so it ran the suite. The eight deprecations are counted and not enumerated — the run did not pass `--display-deprecations` —
and the full repository suite was recorded at nine long before this round. The fuller record, including what is and is not
claimed about those eight, is the section *"Round 22, the net's result"* in `EXECUTION_STATE.md`.

**So this pass is verified: four gates exit 0, the guard green at 29/623, the net green at 19,493 tests. Still not merged, and
still without merge approval.**
