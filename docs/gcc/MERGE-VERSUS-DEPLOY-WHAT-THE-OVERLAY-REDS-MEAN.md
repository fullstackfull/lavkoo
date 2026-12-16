# The two overlay reds: what they stop, and what they do not

**Read on:** CI [`47653978352`](https://github.com/fullstackfull/lavkoo/actions/runs/47653978352) (875), head
`5928c85e`, base `ce536e2a` · **Written:** 2026-12-06

Three jobs were red on CI 875. One was the secret scan, settled in
[`SECRET-SCAN-CI-875-TRIAGE.md`](SECRET-SCAN-CI-875-TRIAGE.md). The other two are the deployment overlay and its
per-change sibling, and the owner's instruction about them was precise: read both, separate **what stops safe code
being merged in GitHub** from **what stops that code being deployed to Production**, weaken nothing, and claim nothing
about an overlay being able to deploy what it cannot.

That separation is the whole of this document, and the answer to the first half is **nothing**.

## 1. Neither job examines the code. Both examine a deployment method.

| job | question it answers | measured against |
|---|---|---|
| `Deployment overlay (artifact, deploys nothing)` | *what would a release package hold* | `PILOT_BASELINE` = **`698aa1e`**, the commit the pilot server runs, 2026-11-06 |
| `What this change asks of a deployment` | *what does THIS change ask a deployer to do by hand* | this pull request's own base, `ce536e2a` |

Neither runs a test. Neither reads behaviour. Both ask what a **file-copy overlay** can and cannot carry, and both go
red by **reporting work for a human**, which is what they were built to do. `ci.yml` says so in its own comments, and
`OWNER_DECISION_REGISTER.md` section 0 row 12 records the decision that created the second job.

So a red square here is not a defect in the store, and a green one would not be evidence that the code works. The
evidence that the code works is the 50 engine jobs on MySQL 8 and MariaDB 11.4.2, the two Saudi baseline jobs, and the
strict-mode runs — all of which were **green on `5928c85e`**.

## 2. `Deployment overlay` — red for every pull request alike, and known to be

Nothing has been deployed since `698aa1e` on 2026-11-06, so this job measures every branch against a month-old server
and reports the whole accumulated backlog. Its list is **the same list on a pull request that changes one comment**.
`ci.yml` records it as verified that way on PRs 183, 185, 196, 204, 205 and 206: the intersection between what it
reports and the pull request's own changed files was empty every time.

On CI 875 it reported, among the backlog: `.htaccess`, `firebase-messaging-sw.js`, and some two dozen `Modules/` and
`public/` files from the AI, Blog and Tax modules — almost none of which `gcc/r14-integration` touches.

**It is working as designed and is not a merge gate.** This document does not propose changing it, silencing it, or
passing `--outside` to make it green: `--outside` exists so a person states that they have *read* what a release writes
outside the application directories, and a session passing it to clear a red square would be exactly the "installed
itself because nobody looked" the tool's own message warns about.

## 3. `What this change asks of a deployment` — twelve true statements, every one about deployment

This one *is* scoped to the change, and everything it said on CI 875 is correct. Verified against the diff by hand:

### Seven it cannot do

| # | item | measured | why an overlay cannot |
|---|---|---|---|
| 1-5 | five deleted files: `DeliverySyriaWebhookController`, `AuthorizationToolMiddleware`, `SellerApiMiddleware`, `NewPaystackController`, `DeliverySyriaService` | `git diff --diff-filter=D` → exactly **5**, all five named | an overlay adds and modifies; it never deletes. The server keeps a deleted file until a person removes it |
| 6 | `composer.json` changes | **one line**: `"ext-bcmath": "*"` added to `require` | a dependency list change needs `composer install`, which a file copy does not run |
| 7 | `composer.lock` changes | 7 lines, the content hash following line 6 | same |

The five deletions are each the *removal of code that nothing reaches* — an unrouted duplicate Paystack controller
(`7a7a03a4`), middleware no route maps to (`aa2813ea`), the Syria delivery service and its webhook left from the
upstream product (`b02bb354`). Deleting them is a reduction in attack surface, and the overlay's inability to carry a
deletion is the overlay's limit, not a reason to keep dead code. Item 6 is a **declaration** of an extension the code
already uses and that CI already installs (`PHP_EXTENSIONS` has had `bcmath` in it all along); it adds no package.

### Five that need a human to say they were read

`Modules/TaxModule/…/VendorTaxReportController.php` (admin and v3), `public/assets/back-end/js/{admin,vendor}/pos-script.js`,
`public/robots.txt`. These are outside `app`, `bootstrap`, `config`, `database`, `resources`, `routes`, so a build must
be given `--outside=Modules` / `--outside=public` **by a person who has read them**. That is a deployment step, and it
is the step the flag exists to force.

## 4. The separation, stated

| | blocks merging this code into `main` on GitHub | blocks deploying it to Production |
|---|---|---|
| the 15 leak-guard findings | **no longer anything** — closed by reading the files ([triage](SECRET-SCAN-CI-875-TRIAGE.md)) | — |
| 5 deleted files | **no** | **yes**: a person removes them by hand after the deployment |
| `composer.json` / `.lock` | **no** | **yes**: `composer install` on the server |
| 5 files outside the application directories | **no** | **yes**: a person reads them, then the build is told `--outside` |
| the whole `698aa1e` backlog | **no** — it is not this change | **yes**, and it is a month of releases, not this one |
| the engine test evidence | would, and does not: 50 engine jobs green | — |

A merge into `main` moves commits between two refs on GitHub. It copies no file to a server, runs no migration, and
installs no dependency. **`main` is not the pilot server**, and this programme has never treated a push as a
deployment (`COLLABORATION.md`: "Git push is not deployment").

So the twelve items above are a **deployment runbook**, not a merge blocker. They are listed as one in §5, and
Production stays a separate, later, separately-approved phase — exactly as the owner's instruction requires.

## 5. What a deployment of this release will have to do, in order

Not now, and not under this authorisation. Recorded so that the next person does not re-derive it:

1. `composer install --no-dev --optimize-autoloader`, because `require` gained `ext-bcmath` and the lock hash moved.
2. Confirm `bcmath` is loaded on the server (`php -m`). It is a declaration of what the code already uses; if the
   extension is genuinely absent, money formatting is what breaks, and that is better found here than in a cart.
3. Install the five files outside the application directories, having read them: the two Tax-module vendor report
   controllers, the two POS scripts, `robots.txt`.
4. After the release is serving, remove the five dead files by hand. Nothing routes to them; removing them is cleanup,
   not a cutover step.
5. `php artisan optimize:clear`, then the migrations — which are their own gate and their own register
   (`MIGRATION_REGISTER.md`), and are **not** part of an overlay either.

## 6. What this document does not claim

- It does not claim either job passed, or should pass, or was made to pass. Both are expected to stay red on the merge
  pull request, and the merge proceeds on the evidence in §1 and the separation in §4.
- It does not claim an overlay can carry a deletion, a dependency change, or a file outside the application
  directories. It cannot, the tool says so, and nothing here was passed to it to pretend otherwise.
- It does not authorise, schedule or prepare a production deployment. §5 is a record, not a plan with a date.

## 7. Round 16 (pull request 225, head `ea24b311`): the same two reds, and a by-hand list made only of deletions

**Read on:** CI [`47828843995`](https://github.com/fullstackfull/lavkoo/actions/runs/47828843995) (957), head
`ea24b311`, base `dd06beaa` (main) · **Written:** 2026-12-07

Both jobs are red again, for the reason §1 and §3 give and for no new one. `build-overlay --check-only` reports **26
things an overlay cannot do and 2 files outside the application directories**, and this time the shape is simpler than
on CI 875: **all 26 are deleted files**, and nothing in the release changes a dependency — `composer.json` and
`composer.lock` are untouched, so items 6 and 7 of §3 have no counterpart here. Counted against the diff by hand:
`git diff --diff-filter=D --name-only dd06beaa..ea24b311 | wc -l` → **26**, the same 26 the job names.

| group | what is deleted | what reaches it |
|---|---|---|
| Laravel's scaffolding auth controllers | `Auth/{ConfirmPassword,ForgotPassword,Login,Register,ResetPassword,Verification}Controller.php`, and the second `LoginController.php` beside them | nothing: this application authenticates through its own controllers, and no route and no class named any of these |
| two files named `newcontroller.php` | `Customer/newcontroller.php`, `RestAPI/v3/newcontroller.php` | nothing: a scaffold left in the upstream product, one of them an empty class |
| four admin screens whose successor is elsewhere | `Admin/PaymentMethodController.php`, `Admin/ThirdParty/RecaptchaController.php` with `Enums/ViewPaths/Admin/Recaptcha.php`, `Admin/DeliverySyriaSettingController.php`, `Admin/TransactionController.php`, and the four Blade views only they rendered | nothing: each screen is served today by the controller that replaced it, and the census that found them is `Tests\Unit\Architecture\EveryControllerIsReachableTest` |
| the two module screens of the nine unserveable addresses (`6050b543`) | `Modules/AI/.../AIController.php`, `Modules/TaxModule/.../TaxModuleController.php`, and the two `index`/`master` views of each | nothing: their routes were among the nine addresses the platform served and could never answer, and the routes went with them |
| two more the census named | `Vendor/PaymentInformationController.php`, `Web/CompareController.php` | nothing: no route, and no class names either |

The two outside the application directories are **modified, not added**: `Modules/AI/routes/web.php` and
`Modules/Blog/routes/admin/routes.php`, each losing the route of a screen deleted above. They are the whole of what
`--outside` has to be said about for this release, and saying it is a person's step, not a session's (§2).

### What a deployment of round 16 will have to do, in order

Not now, and not under this authorisation. Recorded so that the next person does not re-derive it:

1. Install the two `Modules/` route files, having **read** them first: `--outside=Modules` (or the two paths
   separately). Each removes one route and adds none.
2. `php artisan optimize:clear`, so the route cache stops serving the two addresses those files no longer declare.
3. After the release is serving, remove the 26 dead files by hand. Nothing routes to them and nothing names them;
   removing them is cleanup, not a cutover step, and leaving them in place breaks nothing.
4. **No `composer install` for this release**: no dependency changed. Migrations remain their own gate and their own
   register (`MIGRATION_REGISTER.md`).

Nothing above blocks the merge, for the reasons set out in §1 and §4: neither job runs a test, and the evidence that
the code works is the engine, Saudi-baseline and strict jobs of run 957 read one by one. Nothing was passed to the
overlay to make either square green, and §6 still holds word for word.

## 8. Round 19 (pull request 228, head `5917fe94`): fourteen deletions, nine module files, and two corrections

**Read on:** CI run `48959424302`, job `150585010640`, *What this change asks of a deployment*, head `5917fe94`, base
`93551da3` (main) · **First written:** 2026-12-09 at head `c2daee61` from the checkout · **Re-read on CI:** 2026-12-12,
once the branch's 146 unpushed commits reached GitHub.

`--check-only` reports **322 files an overlay deploys as they are, 9 a build must be told to carry with `--outside`, and
14 it cannot deploy**. Counted against the diff by hand:
`git diff --diff-filter=D --name-only origin/main..HEAD | wc -l` → **14**, the same 14 the job names, and
`git diff --name-only origin/main..HEAD -- Modules public` → **9**, all under `Modules/` and none under `public/`.
`composer.json` and `composer.lock` are untouched, so items 6 and 7 of §3 again have no counterpart.

**Two corrections first.** This programme's own running notes had come to describe both overlay squares as red "by design
on every run and every base". That is true of `Deployment overlay` (§2) and **false of this one**: run with an empty
change, `--check-only --base=origin/main --head=origin/main` answers *"Nothing in this change is beyond what an overlay
can deploy"* and exits 0, measured. This square is red because of the twelve and the nine below and nothing else, and
writing it off as standing noise is how a real item in it would go unread — which is exactly what §2 says went wrong
with the other job. The distinction is restored here.

**And the green this job showed until 2026-12-12 meant nothing.** The newest head CI had seen was `05e728af`, and
`git diff --raw 93551da3 05e728af` is **25 files, every one of them under `.github/`, `docs/`, `scripts/` or `tests/`**
— so the job answered *"0 file(s) an overlay deploys as it is, 0 … 0 it cannot deploy"* and exited 0, as it should for a
change that asks a deployment for nothing. It was reading a 25-file branch, not this one. The red on run `48959424302`
is therefore the **first** CI reading of round 19's real diff, not a regression: nothing about the deployment changed
between the two runs, only how much of the branch GitHub could see.

That first real reading did find one item that was the tool's mistake and not the release's. Five of the nineteen it
named were `.graphifyignore` and four files under `graphify-out/` — the knowledge graph of this repository, written by
`graphify` and committed so a reading session need not spend minutes rebuilding it — reported as files to *"deploy by
hand, deliberately"*. No route, command or view can reach any of them, which is the test `DEV_ONLY` applies and the
reason it already names `.claude/`, `CLAUDE.md` and `.gitignore`; both prefixes were added to it, the rule it encodes
was written into its docblock, and `test_a_change_of_only_documentation_and_tests_is_not_a_finding` now commits a
`graphify-out/` file and asserts the same silence it asserts for `docs/` and `tests/`. Nothing was allow-listed and no
tier was softened: the count fell from 19 to 14 because five of the nineteen were never a deployment's business. The
fourteen below are, and they stay.

### Fourteen it cannot do: all fourteen are deleted files, and nothing reaches any of them

Twelve were deleted by `61490dee`, *"Six files that looked wired and were not, and the currency write that never
reached the apps"*, whose finding was that Laravel 11 moved this application's bootstrap into `bootstrap/app.php` and
left these behind as files the framework no longer loads. The two request classes joined the list afterwards, from the
two commits named in their row.

| group | deleted | what reaches it |
|---|---|---|
| the pre-Laravel-11 bootstrap | `app/Console/Kernel.php`, `app/Exceptions/Handler.php`, `app/Providers/EventServiceProvider.php` | nothing. `grep -rl 'App\\Console\\Kernel'` over `app/ bootstrap/ config/ routes/ public/ Modules/` → nothing; same for `EventServiceProvider`. The two hits for `App\Exceptions\Handler` are **comments in `bootstrap/app.php` and `AddressNotFound.php` explaining that it stopped being the handler** |
| five observers nothing registered | `app/Observers/{BusinessSettings,Currency,Order,Product,Translation}Observer.php` | nothing: `ObserverServiceProvider` registers a different set, and none of these five names appears anywhere outside `tests/` and `docs/` |
| a trait nothing used | `app/Traits/ErrorLogsTrait.php` | nothing |
| three route files nothing loads | `routes/console.php`, `routes/shared.php`, `routes/test.php` | nothing: `RouteServiceProvider` and `bootstrap/app.php` name neither path |
| two request classes nothing resolves | `app/Http/Requests/Admin/AnalyticsRequest.php` (`71d278bd`), `app/Http/Requests/Vendor/CategoryShippingCostRequest.php` (`0ca9d75c`) | nothing: `grep -rn` over `app/ bootstrap/ config/ routes/ Modules/ resources/ public/` finds neither name. Each controller action types the request it really resolves, and in both cases that is the class whose rules the screen is bound by — the deleted pair were copies no `use` statement pointed at |

As on CI 875 and round 16, every deletion is the removal of code nothing reaches, and the overlay's inability to carry
a deletion is the overlay's limit, not a reason to keep dead code.

### Nine that need a human to say they were read: all nine under `Modules/`, 34 lines added and 17 removed in total

| file(s) | what changed, and in which commit |
|---|---|
| `Modules/TaxModule/.../Api/v3/VendorTaxReportController.php`, `Modules/TaxModule/routes/api/v3/api.php` | the seller VAT report is bounded by the markets the token holds, and its route takes the market middleware (`67d34330`, 25 lines) |
| `Modules/Blog/app/Http/Controllers/Admin/BlogController.php`, `Modules/Blog/resources/views/admin-views/blog/{create,draft-edit,edit}.blade.php` | `translate()` asked for its words in the punctuation the translators wrote them in (`58d16830`, 18 lines) |
| `Modules/AI/.../GenerateTitleFromImageRequest.php`, `Modules/AI/resources/views/.../_ai-setup-view-guideline.blade.php` | the same punctuation correction (`58d16830`, 6 lines) |
| `Modules/AI/.../Blog/GenerateBlogTitleFromImageRequest.php` | a validation refusal asked for in the reader's language (`67b92c5c`, 1 line) |

Nine files, 51 changed lines, every one of them a word or a market boundary. `--outside=Modules` is what a build would
be given to carry them, and giving it is a person's step, not a session's (§2).

### What a deployment of round 19 will have to do, in order

Not now, and not under this authorisation. Recorded so that the next person does not re-derive it:

1. Install the nine `Modules/` files, having **read** them first: `--outside=Modules` (or the nine paths separately).
   The table above is what they change; none adds or removes a route address, and the TaxModule route change adds the
   market middleware to a route that already existed.
2. `php artisan optimize:clear`, so the view and route caches stop serving the old copies of the Blade files.
3. After the release is serving, remove the fourteen dead files by hand. Nothing loads any of them under Laravel 11;
   removing them is cleanup, not a cutover step, and leaving them in place breaks nothing.
4. **No `composer install` for this release**: no dependency changed. Migrations remain their own gate and their own
   register (`MIGRATION_REGISTER.md`).

Nothing above blocks the merge, for the reasons of §1 and §4, and §6 still holds word for word.


### Re-read twice as round 19 went on, and the counts moved by exactly the commits in between

| head | date | `--check-only` answered | deletions, counted by hand |
|---|---|---|---|
| `5917fe94` | 2026-12-12 | 322 as they are · 9 with `--outside` · **14** it cannot do | 14 |
| `e08a36c3` | 2026-12-12 | 324 · 9 · **14** | 14 |
| `f9ac9294` | 2026-12-12 | 322 · 9 · **16** | 16 |

The nine never moved: they are the same nine `Modules/` files of the table above, and nothing this branch has added
since writes outside the application directories. The two deletions added between `e08a36c3` and `f9ac9294` are
`app/Http/Requests/API/v3/{ProductAddRequest,ProductUpdateRequest}.php`, removed by `c51768d3` — two request classes
seller API v3 never resolved, found while measuring what actually bounds that API's uploads, and `grep -rn` over
`app/ bootstrap/ config/ routes/ Modules/ resources/` finds neither name today. They belong in the first group of the
fourteen-deletions table for the same reason the other sixteen do: a deletion is the removal of code nothing reaches,
and carrying one is beyond an overlay, not beyond a release.

**One more distinction, measured on `f9ac9294` and worth writing down because it explains the two squares' different
sizes.** The two jobs do not read the same distance. `What this change asks of a deployment` runs
`--base=origin/main`, so it describes this branch's own diff. `Deployment overlay (artifact, deploys nothing)` runs
with `BASELINE: ${{ vars.PILOT_BASELINE || '698aa1e' }}` — the tree the pilot server is actually serving, 395 commits
behind `main` — so it describes the whole undeployed backlog, rounds 15 through 19 together, and names `.htaccess`,
`robots.txt`, `public/**` and `composer.json`/`composer.lock` items that this branch does not touch. Reading its list
as a list of things this pull request did is the mistake §2 warns about, from the other direction. Pull request 228
carries one comment saying so, with both jobs' numbers, so that a reviewer who opens the checks tab first is not left
to work it out from the logs.

## 9. Round 23 (pull request 232, head `7d3bb40b`): one deletion, one module line, and a migration whose only change is a comment

**Read on:** CI run `49870165974`, job `153678166777`, *What this change asks of a deployment*, head `7d3bb40b`, base
`07699b5a` (main) · **Written:** 2026-12-16, after running the same command on the checkout and getting the same three
numbers.

`--check-only --base=origin/main` reports **17 files an overlay deploys as they are, 1 a build must be told to carry
with `--outside`, and 1 it cannot deploy**, and exits **1**. Run again on the checkout it prints that line character
for character. Counted against the diff by hand:
`git diff --diff-filter=D --name-only origin/main..HEAD` → **one path**, the one the job names, and
`git diff --name-only origin/main..HEAD -- Modules public` → **one path**, under `Modules/` with nothing under
`public/`. `composer.json` and `composer.lock` are untouched, so items 6 and 7 of §3 again have no counterpart.

**A correction this section exists to make.** While round 23 was being built, this session told the owner that the only
red to expect on pull request 232 was `Deployment overlay` (§2). That was wrong, and wrong in the exact way §8 warns
about: *What this change asks of a deployment* is red too, and has been since the fifth batch. Measured on the heads CI
reached: green through `f4d6431e`, `17b85947`, `ef6f89d0` and `d35a479f`, then red on `52e528f9`, `f5994e91`,
`14029f8a`, `7bb00900` and `7d3bb40b` — the commit that turned it is the one that deleted the file below, and nothing
since has added a second cause. Those four greens also measure the tiers apart: the `Modules/Blog` file of the next
heading has been in this branch's diff since `f4d6431e`, its very first commit, and the square was green for four heads
with it there. A file needing `--outside` is printed and the exit code stays 0; only something an overlay cannot do at
all turns it red. Calling the square standing noise is how a real item in it would go unread, which is §2's whole
subject; the owner has been told the count is two reds, not one.

### One it cannot do: a trait nothing used, while the captcha a visitor meets is a different file

| deleted | by | what reaches it |
|---|---|---|
| `app/Traits/RecaptchaTrait.php` (44 lines) | `52e528f9`, *"Nine reads that index a setting with no row, and the dead trait that was the tenth"* | nothing. `grep -rn 'RecaptchaTrait'` over `app/ bootstrap/ config/ routes/ Modules/ public/ database/` finds **no hit at all**, and no `use` statement anywhere named it. The two mentions left in the tree are prose about it: one sentence in `EveryPaymentStartReadsItsBrandingThroughAHelperTest`'s docblock saying the trait is gone, and the tracker line of an earlier round that listed `RecaptchaTrait:14` among the reads of the same shape left untouched — the list batch 5 then closed |

What the file held was a second, unreachable copy of the captcha work: `isGoogleRecaptchaValid()`,
`generateDefaultReCaptcha()` and `saveRecaptchaValueInSession()`. The captcha a visitor actually meets is
`app/Services/RecaptchaService.php` — `verify()`, `verificationStatus()`, `isEnforced()` — reached by the admin, vendor
and customer authentication controllers and by the Integrations monitoring panel. **Deleting the trait removes no
behaviour.** Its first line, `getWebConfig(name: 'recaptcha')['secret_key']`, was the tenth of the unguarded indexes
batch 5 closed, and the cheapest correct answer to an unguarded index inside code nothing calls is to stop shipping the
code rather than to guard it.

As on CI 875, round 16 and round 19, the deletion is the removal of code nothing reaches, and the overlay's inability to
carry a deletion is the overlay's limit, not a reason to keep dead code. **The exit 1 is the tool's right answer, and
round 23 left it alone**: `git diff --name-only origin/main..HEAD -- scripts/deploy` is empty. Editing
`build-overlay.php` so a deletion no longer exits 1 would be weakening a gate to get a square green — forbidden by §4
and by the standing authorisation alike, and it would blind the next release to the by-hand step this section exists to
record.

### One that needs a human to say it was read: a single line, under `Modules/Blog`

| file | what changed, and in which commit |
|---|---|
| `Modules/Blog/app/Services/Frontend/FrontendBlogService.php` | `foreach (getWebConfig('language') as $language)` became `foreach (webConfigList(name: 'language') as $language)` — `f4d6431e`, 1 line added, 1 removed |

That one line is the blog half of round 23's first batch. With no `language` row in `business_settings`,
`getWebConfig('language')` is `null`, `foreach (null)` is a fatal, and `/blog?locale=ar` answered a guest 500 on a fresh
install. `webConfigList(string $name): array` is the reader added by the same commit at `app/Utils/settings.php:78`,
which answers `[]` where the row is absent. The module file reaches it the same way every other caller does, through
the helper file Laravel autoloads; no route address, service binding or view moves. `--outside=Modules` (or the single
path) is what a build would be given to carry it, and giving it is a person's step, not a session's (§2).

### The 17 an overlay deploys as they are

| group | files | commits |
|---|---|---|
| the business setting with no row — batch 1's eleven reads and batch 5's nine — and the reader they now use | `app/Utils/settings.php` (+40), `app/Utils/Helpers.php`, `app/Utils/language.php`, `app/Traits/CacheManagerTrait.php`, `Admin/Settings/LanguageController.php`, `Web/UserProfileController.php`, `RestAPI/v1/ConfigController.php` | `f4d6431e`, `52e528f9` |
| the coupon that published itself when paused, and the writer that named no customer | `app/Services/CouponService.php` (+38), `RestAPI/v3/seller/CouponController.php` | `17b85947` |
| the admin PDF route that answered 500 on every request | `Admin/Report/RefundTransactionController.php`, `app/Services/RefundTransactionService.php`, `app/Traits/PdfGenerator.php`, `RestAPI/v1/CustomerController.php` | `d35a479f` |
| the category kind that reached no channel payload | `app/Services/SalesChannels/Listings/ChannelTaxonomyMap.php` | `14029f8a` |
| two views | `resources/themes/default/web-views/partials/_choose-payment-method-order-details.blade.php` (an unguarded `['status']` became `['status'] ?? false`), `resources/views/admin-views/refund-transaction/refund_transaction_summary_report_pdf.blade.php` (the refund summary printed the **expense** report's three figures; it now prints the refund total it is named for) | `f4d6431e`, `d35a479f` |
| one migration, comment-only | `database/migrations/2027_02_03_100000_create_channel_taxonomy_mappings_table.php` | `14029f8a` |

Seventeen files, 160 lines added and 98 removed. Every one is inside the directories an overlay carries without being
told, which is why the job names none of them.

### What a deployment of round 23 will have to do, in order

Not now, and not under this authorisation. Recorded so that the next person does not re-derive it:

1. Install the 17 above. They need no flag and no decision; the table says which finding each belongs to.
2. **Read** `Modules/Blog/app/Services/Frontend/FrontendBlogService.php` — one line, printed in full above — and install
   it with `--outside=Modules` (or with that single path). A release that starts writing to `Modules/` because nobody
   looked is the thing the flag exists to prevent.
3. `php artisan optimize:clear`. Two Blade files changed and one of them is a **printed document**: until the view cache
   is cleared, the refund summary PDF keeps printing the expense report's figures.
4. After the release is serving, remove `app/Traits/RecaptchaTrait.php` by hand. Nothing loads it, nothing `use`s it,
   and the live captcha is `app/Services/RecaptchaService.php`; leaving the file in place breaks nothing, so this is
   cleanup and not a cutover step.
5. **No `composer install` for this release**: no dependency changed.
6. **No migration to run for round 23.** The one migration in the diff is already on `main`, and its only change is the
   comment above `$table->string('kind', 16)`, which now says a `category` kind was removed and where to read why. The
   schema is identical byte for byte: `git diff origin/main..HEAD -- database/migrations/` is one hunk, one `//` line.
   Where the table has already been created nothing re-runs; where it has not, it is the same table `main` describes.
   Migrations remain their own gate and their own register (`MIGRATION_REGISTER.md`), unchanged by this round.

Nothing above blocks the merge, for the reasons of §1 and §4, and §6 still holds word for word.
