# Round 22, ninth pass — the blog page took a language and left its direction behind (card #325, axis-i:384)

**Date:** 2026-12-15
**Branch:** `claude/r22-seven-keys-the-widest-family-left`
**Last pushed head before this pass, confirmed from GitHub:** `f1183ebc20759eb3c5ddc08906c99b0534af8dd6`
**`main` of record, confirmed from GitHub in the same breath:** `d6ab662b8f709c93a2834729b406fd2e09ba1914` (round 21, pull request 230, merged 2026-12-15T08:08:24Z) — **unchanged; round 22 is pushed, not merged, and has no merge approval**
**Head this pass leaves:** `0fc34fca47cefe8612380361aa005798183100c0` — read back from GitHub with `gh api .../git/ref/heads/...`

---

## The card, and which of its ten rows this pass took

Card #325 is *"write the tests the 10 CODED axis-i rows say nobody wrote"*. The ten were read in full first, and they are not ten
pieces of the same work:

| row | what its tail actually says |
| --- | --- |
| 111 | push topics on Saudi apps; PR 122's own test exists, the gap is a CI citation |
| 259 | seller/vendor coupon ownership |
| 283 | a KW coupon stored, shown and redeemed in KWD |
| 330 | **not a test gap**: both halves are driven; CODED because owner question Q-04 is unmade |
| **384** | **taken by this pass** — the website half's three unproven clauses |
| 634 | the marketplace materializer; CODED because no owner rule exists to follow |
| 657 | Flutter customer app (`storefront_controller_test`) |
| 658 | Flutter customer app (`lavkooapp` #19) |
| 681 | permission-gated and audited changes |
| 855 | **not a test gap**: documents on a branch; no test in a repository can assert which branch a file is on |

384 was taken because its tail named a *reachable state a test could drive*, in this repository, and said in so many words that
nothing drove it: *"an audit probe on that head (Arabic the default, a session holding no direction) rendered it as `dir=""` ... a case
no test exercises"*.

## What driving it found

`getDefaultLanguage()` (`app/Utils/language.php:157`) fills `local` and `direction` together, but only on the branch where the session
holds **no** language. Once `local` is set it returns early and never looks at the direction again. So the writer of the language is
the writer of the direction, and a writer that sets one and not the other sets nothing for the rest of the visit.

A census over `app/` and `Modules/` finds six files that write `session('local')`. Five must write the direction with it; one is
exempt, with its reason. Four of the five did:

- `SharedController::changeLanguage` (`POST /change-language`) — `Session::put('direction', $selectedLanguage['direction'] ?? 'ltr')`
- `getDefaultLanguage()` and `Helpers::language_code()` — both default to `'ltr'`
- `Seller/PreferencesController::direction` — writes both, from the same decision

`FrontendBlogService::getCheckLocale`, which `GET /blog` and `GET /blog/{slug}` call for their `?locale=` parameter, wrote the
direction **only inside `if (array_key_exists('direction', $language))`**. Two consequences, both driven through the real route:

1. a visitor reading Arabic who opens `/blog?locale=bn` keeps `rtl` in the session while the language becomes Bengali, so the page is
   laid out right to left for a language the list does not call right to left;
2. a fresh session doing the same gets no direction at all.

The page is then left to its template, and **two of the five templates of the website that open a page had nothing to fall back on**:
`maintenance-mode.blade.php` wrote `dir="{{ session('direction') }}"` where the shop, auction and blog layouts write
`?? 'ltr'`; and `invoice.blade.php` read `Session::get('direction')` on the line **before** the `getDefaultLanguage()` call that fills
it, so on a cold session it read what was not there yet.

## What changed

- `Modules/Blog/app/Services/Frontend/FrontendBlogService.php` — `session()->put('direction', $language['direction'] ?? 'ltr');`
  unconditionally, the fallback its twin has always applied, with the reason in a comment.
- `resources/themes/default/web-views/maintenance-mode.blade.php` — `dir="{{ session()->get('direction') ?? 'ltr' }}"`.
- `resources/themes/default/web-views/order/invoice.blade.php` — the two `@php` lines swapped so `getDefaultLanguage()` runs first, and
  `?? 'ltr'` on the read.
- `tests/Feature/Localization/WebsiteDirectionTest.php` — six new tests, and the existing scan tightened: `session('direction')` with
  nothing after it is no longer an accepted `dir` expression, and the `$direction` form must carry the fallback.

No new test file, so none of the four CI split guards needed a new declaration: `tests/Feature/Localization` is already declared, and
`WebsiteDirectionTest` is the class axis-i:384 already cites.

## Teeth

Each was reversed by reversing the edit, never by `git checkout`.

1. The conditional direction write put back → `test_the_blog_language_switch_leaves_a_direction_behind_it_as_the_website_switch_does`
   red by name, `rtl` where `ltr` was asked for. **Only that one went red**, which is why the template fallback has a test of its own:
   with the templates fixed, the end-to-end page test stays green on the fallback alone.
2. `maintenance-mode.blade.php`'s fallback taken away → three red by name, including
   `test_a_page_opens_left_to_right_for_a_session_that_holds_a_language_and_no_direction`.
3. The invoice's two lines back in their old order → the ordering assertion red, with its own message.

The census's membership assertion was its own tooth on the first run: it reported `PreferencesController` missing from the found set
(the regex read `->put(` and not `Session::put(`) and `MessageLanguage` present, which is how the exempt writer got its reason written
down rather than assumed.

## The gates, and the net

The four gates on `0fc34fca47cefe8612380361aa005798183100c0`, each run after the commit because three are revision-based:
**leak-guard exit 0**, **arabic-review-guard exit 0**, **language-files-unchanged exit 0**, **documentation-only `false`**.

Before the commit: 12 tests / 78 assertions in the class, 42 / 249 in `tests/Feature/Localization`, and **2,055 tests / 82,413
assertions / 0 failures** over the net's named files together with `tests/Unit/{Architecture,Ci,Localization,Storefront}`.

The 11-directory net the tool named for this pass's four changed files — `tests/Feature/{Address,Catalog,Localization,Payments,Security,Storefront,Wallet}` and `tests/Unit/{Architecture,Ci,Localization,Storefront}` — ran **green** on that head:

```
Time: 01:11:21.426, Memory: 5.26 GB

OK, but there were issues!
Tests: 16626, Assertions: 152609, PHPUnit Deprecations: 1, Skipped: 175.
```

`OK, but there were issues!` is PHPUnit's wording for a run that saw deprecations or skips and **no failures**; the log holds no
`FAILURES`, no `ERRORS`, no numbered failure block and no `Failed asserting` line, checked by grep at count 0. The single
deprecation is the repository-wide XML-schema notice every run of this checkout reports.

## What is NOT done, and must not be done without an answer

- **Round 22 has NO merge approval.** *"Merge when green"* answered round 21 and nothing else.
- **Section 2c of the decision register is OPEN** — five translation keys whose English a reader sees. No session may move one on its
  own judgement, and none may add the asked spelling to `resources/lang` to make it resolve.
- G0 stays open. No production deploy, no production data, no real payments, no force-push, no seller app version change.

## What card #325 still has open

- axis-i **384's own remainder**: the shop, auction and blog layouts render in no test, the invoice in none at all, and the app half
  (`lavkooapp`) is untouched by this pass.
- **A finding recorded and not widened into**: `getCheckLocale` runs `foreach (getWebConfig('language') as ...)` with no `is_iterable`
  guard — the fatal `getDefaultLanguage()` carries a guard against, reachable on a fresh or partly configured install through any
  `?locale=`. It wants its own card, a reproducer first.
- The other actionable axis-i rows: **259**, **283**, **681**, and **111**'s citation half. **330**, **634** and **855** are not test
  gaps and say so themselves; **657** and **658** are the customer app's.
- Then axis-m's 9 and axis-d's 5.

## The first executable next step

```
cd /home/user/lavkoo && git log --oneline -3 && \
  gh api repos/fullstackfull/lavkoo/git/ref/heads/claude/r22-seven-keys-the-widest-family-left --jq '.object.sha'
```

Then axis-i **259** (`grep -n 'seller or vendor edits, switches and views only their own coupons' docs/gcc/tracker/axis-i-marketing-policies-and-operations.md`),
reading its tail for the clause it says nothing drives.
