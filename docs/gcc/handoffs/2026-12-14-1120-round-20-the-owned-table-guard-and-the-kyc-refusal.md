# Round 20, eleventh and twelfth passes — one guard for every owned table, and a KYC submission nothing could hold (cards #292, #293)

**Written 2026-12-14 11:20 UTC. Branch `claude/r20-the-stock-census-main-went-red-on-179717513021789`, draft PR 229.**

## The head, read back from GitHub

```
gh api repos/fullstackfull/lavkoo/git/ref/heads/claude/r20-the-stock-census-main-went-red-on-179717513021789 --jq '.object.sha'
16dcc91b5cfe33b9a458e69936d0e19f439c4efb
```

Equal to local `HEAD`. **79 commits ahead of `origin/main`** (`47b612a9`). Working tree clean but for this file and the
`EXECUTION_STATE.md` section beside it.

| commit | subject |
| --- | --- |
| `a6db1eec` | Record the ninth and tenth passes of round 20 |
| `6743102c` | Ask of every owned table at once what three files asked of three (card #292) |
| `16dcc91b` | Refuse a KYC submission this installation cannot hold, before the file is stored (card #293) |

## What these passes did

**#292.** Four classes in `tests/Support` own a table outright, each written after several fixtures declared one table and
disagreed. Three had a guard of their own — `OneFixtureDeclares<Table>Test`, ~180 lines apiece asking the same four questions.
`TaxesTable`, written the day before for card #291, had none. Rather than a fourth copy, the shared questions are now asked
once over whatever owners the tree holds, discovered mechanically, so a fifth owner is covered the day it lands:
the owners are found and each names one table; no other file under `tests/` declares an owned table; an owner invents no column
its migration does not declare; a narrow table built FIRST ends with the owner's whole shape but for the columns stated as
unaddable (`taxes.name`, `digital_product_variations.product_id`, both NOT NULL with no default); and every owner is called.

It deliberately does not re-ask the type/width/nullability question (three existing guards hold `tests/Support` to production's
own through `ColumnTypeFidelity`) nor demand that an owner declare every production column (`ProviderFulfillmentsTable` omits
the money block and `generation` on purpose and says why).

**#293.** `seller_verification_documents` comes with the installation dump, not with a migration here. Every READ of it is
guarded; the WRITE was not, so a seller's submit was `SQLSTATE[42S02]` and a 500 on both surfaces — and because both store the
upload before writing the row, each attempt left a file of up to 5 MB on the private disk that nothing would ever name or
sweep. The service now answers `available()` and refuses in `submit()`; both controllers ask before storing the file; the screen
states the reason in place of a form nothing can accept.

## Completed, with evidence

| thing | evidence |
| --- | --- |
| one guard over every owner | 5 tests, 6 assertions; discovery finds all four tables |
| the twelfth declaration of `taxes` would now fail | tooth: a `Schema::create('taxes'` put back in a fixture → 1 failure |
| the shadowing itself is measured | tooth: `product_id` made genuinely widenable → 1 failure naming the gap |
| the guard cannot go quiet | tooth: `declare()` renamed → the discovery canary fails |
| a fifth owner is covered, and must be used | tooth: a throwaway owner nobody calls → 1 failure |
| the KYC 500 is gone on both surfaces | 10 tests, 27 assertions: panel redirect + error toast, app 403 with code `verification` |
| the orphaned upload is gone | `Storage::fake('local')`: `allFiles('seller/kyc')` is `[]` after each refusal, and 1 file with the row naming it when the table is there |
| no caller can bypass it | the service throws `RuntimeException(NOT_AVAILABLE)`; tooth: throw removed → 1 failure |
| the screen says why | tooth: the blade's `@if` removed → 1 failure |
| the refusal has words | `en`, `sa`, `ae`; tooth: the Arabic line off the reader's list → the gate names both files and the text |
| the mechanical net | 1,438 tests, 9,641 assertions, 0 failures (after regenerating the migration register) |
| four gates on `16dcc91b` | leak-guard, arabic-review-guard, documentation-only (`false`), language-files-unchanged |

## Test results of these passes

| net | result |
| --- | --- |
| `EveryTableAnOwnerClassOwnsIsOwnedInFactTest` | 5 tests, 6 assertions, 0 failures |
| `AKycSubmissionIsRefusedWhereNothingCanHoldItTest` | 10 tests, 27 assertions, 0 failures |
| the mechanical net on `16dcc91b`'s change | 1,438 tests, 9,641 assertions, 0 failures, 4 skipped |
| `MigrationRegisterIsCompleteTest` after regeneration | 12 tests, 1,199 assertions, 0 failures |
| the Catalog group on **MariaDB 10.11.14** (tenth pass, still the current measurement) | 1,148 tests, 3,274 assertions, 0 failures |

One PHPUnit deprecation throughout, pre-existing.

## Modified files

`tests/Unit/Architecture/EveryTableAnOwnerClassOwnsIsOwnedInFactTest.php` (new);
`app/Services/Marketplace/SellerVerificationService.php`;
`app/Http/Controllers/Vendor/Marketplace/SellerVerificationController.php`;
`app/Http/Controllers/RestAPI/v3/seller/SellerVerificationController.php`;
`resources/views/vendor-views/marketplace/seller-verification.blade.php`;
`tests/Feature/Security/AKycSubmissionIsRefusedWhereNothingCanHoldItTest.php` (new);
`resources/lang/{en,sa,ae}/new-messages.php`; `docs/gcc/ARABIC_TEXT_FOR_REVIEW.md`; `docs/gcc/MIGRATION_REGISTER.md`;
`docs/gcc/EXECUTION_STATE.md` and this file.

## CI as it stands

Dispatch run **49259352669** is queued on this exact head (`16dcc91b`) and is the authority for the round. Two duplicates were
cancelled rather than left to run the same tree twice: the pull-request run on this head, and a dispatch still pending on
`a6db1eec`. Run **49244038982** (on `027eb184`) remains the last full picture — 41 success, 6 failure, 5 skipped — and all six
of its failures are fixed on this branch, each reproduced locally first.

```
gh api "repos/fullstackfull/lavkoo/actions/runs/49259352669/jobs?per_page=100" --jq '[.jobs[] | .conclusion // .status] | group_by(.) | map({(.[0]): length}) | add'
```

## The first executable next step

Read that run. If it is green, round 20 is ready for the merge decision; if not, read it job by job the way the tenth pass did,
reproduce each failure locally before changing anything, and fix in a commit of its own.

## Still open, unchanged by these passes

- **#287's decision (the owner's):** every installation upgraded through `14.0` stores `0` in all five throttle figures, so a
  stored zero is the normal state. Whether it means "the throttle is off" or should be refused with `min:1` is unresolved.
- **The Arabic reader's list is stale**, and #293 worked around it rather than fixing it: its open-pull-requests section is the
  2026-12-07 run against `main` at `7df7b0f0` and its merged part stops at round 17. Until it is regenerated, every new Arabic
  line needs a hand-written entry like the `## PR 229` section this pass added.
- Four of the five `*_is_required` throttle keys have no `sa` text; so does every label on that screen. Card #38 measured this
  condition programme-wide — the `sa` locale is largely the humanised English key — so it is a decision about scope, not a
  defect of one screen.
- `seller_verification_documents` still has no migration in this repository, deliberately: its shape is in the installation
  dump, and a guessed migration would become the shape every fidelity guard compares fixtures against.
- Merging round 20 to main waits on a green run of the round's final head.

No secrets, credentials or personal data are in this file.
