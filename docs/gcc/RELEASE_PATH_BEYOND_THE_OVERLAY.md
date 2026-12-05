# The release path for changes an overlay cannot carry

**Written 2026-12-03 against `gcc/r13-integration` @ `5f0165b0`, from CI run 725's own refusal list
([job 144641219556](https://github.com/fullstackfull/lavkoo/actions/runs/47214758841/job/144641219556)).**
Nothing here deploys anything. Nothing here touches production, a production database or a real credential. G0 remains open and
this document does not close any part of it.

## 1. The question, and both halves of the answer

The `Deployment overlay (artifact, deploys nothing)` check is red, and the owner asked whether that is an intentional refusal of
the overlay mechanism or a problem to be solved in the release plan.

**It is both, and the two halves must not be confused.**

- **The refusal is the mechanism working exactly as designed, and it must not be softened.** `scripts/deploy/build-overlay.php`
  refuses, rather than guesses, whenever a release does something an overlay cannot do faithfully. Every one of the 25 lines it
  printed on `5f0165b0` is a case its own docblock already names, and each line states the remedy. A tool that had instead
  packaged these changes silently would be the defect.
- **The release plan did have a gap, and this document is it.** Nothing in the repository consumed that refusal list. The tool
  names a remedy per line; no ordered procedure existed that applied those remedies with a verification and a rollback for each.
  `docs/gcc/SECURITY_RELEASE_PLAN.md` is a runbook for a different release — the baseline hotfix of 24 security pull requests —
  and does not cover these categories.

## 2. What the job refuses: 36 lines, five categories — **37 after the tax `sql_mode` repair**

> **CORRECTED 2026-12-04. THIS SECTION SAID 25 LINES AND ELEVEN FILES UNDER `Modules/`, AND BOTH WERE UNDERCOUNTS OF THE SAME JOB.**
> The overlay job of run [725](https://github.com/fullstackfull/lavkoo/actions/runs/47214758841) on `5f0165b0` -- the run this
> section was written from -- refused **36** lines with **21** under `Modules/`, and so does run
> [726](https://github.com/fullstackfull/lavkoo/actions/runs/47229298739) on `efc3b23e`. The two are identical, and `Modules/` is
> byte-identical between those two heads, so nothing in the tree changed: eleven `Modules/` files and `.htaccess` were simply never
> read when this was written. The counts and both lists below are now the job's own output, read line by line. A grep of a log is
> not a read, which is the same lesson as "a green job is not a read" from the other direction.

| # | Category | Count | The tool's own remedy |
| --- | --- | --- | --- |
| A | Under `Modules/` | 21, **22 after the `sql_mode` repair** | `--outside=Modules`, after a person reads what changed |
| B | Under `public/` | 8 | `--outside=public`, same |
| C | Deleted by the release | 2 | by hand; an overlay adds and modifies, never deletes |
| D | Dependency list changed | 2 | `composer install`, which an overlay does not do |
| E | In no packaged directory | 3 | by hand, deliberately |

### A. The twenty-one files under `Modules/`, and the twenty-second added 2026-12-04

> **ADDED 2026-12-04 BY THE TAX `sql_mode` REPAIR, AND THIS COUNT IS A PREDICTION UNTIL A RUN READS IT.**
> `Modules/TaxModule/app/Http/Controllers/Api/v3/VendorTaxReportController.php` was NOT among the 21 of runs 725, 726 and 727 --
> measured, by reading run 727's own refusal lines -- because it was identical between the baseline and the branch. The repair that
> deletes its `SET sql_mode=(SELECT REPLACE(@@sql_mode,'ONLY_FULL_GROUP_BY',''))` changes it, so the job should refuse **22** files and
> **37** lines on the next head that carries it. Its sibling `.../Admin/Reports/VendorTaxReportController.php` was already in the 21, so
> it adds nothing. **The next reader of an overlay job must check this number against the log rather than against this sentence** -- the
> block at the top of this section exists because a count written from memory of a job was wrong twice.

`Modules/` is loaded by `nwidart/laravel-modules` exactly as `app/` is, so an overlay can install it faithfully; what it may not
do is decide on its own that a release meant to change it.

- `Modules/Blog/resources/views/admin-views/blog/draft-edit.blade.php`, `Modules/Blog/routes/admin/routes.php`
- `Modules/TaxModule/app/Http/Controllers/Admin/Reports/AdminTaxReportController.php`,
  `.../Reports/VendorTaxReportController.php`, `Modules/TaxModule/app/Http/Controllers/SystemTaxVatSetupController.php`
- `Modules/TaxModule/app/Models/SystemTaxSetup.php`, `Modules/TaxModule/app/Services/CalculateTaxService.php`,
  `Modules/TaxModule/app/Services/OrderTaxRowsReconciler.php`, `Modules/TaxModule/app/Traits/VatTaxManagement.php`
- `Modules/TaxModule/routes/vendor.php`, `Modules/TaxModule/routes/web.php`

**These are tax computation, tax reporting and tax routes.** The reading a person owes before adding the flag is a tax reading,
not a formality: what each file changes about how tax is computed, recorded and reported, for Saudi Arabia above all. Once
`--outside=Modules` names them they are packaged with their baseline checksums and get the same drift refusal, backup and
rollback as `app/` — the manifest records them as `outside` so a reader sees at a glance what the package carries beyond the
application directories.

**The eleven this section first missed, and what they have in common.** All eleven are IDENTICAL between `origin/main` and the
integration branch and all eleven DIFFER between the pilot baseline `698aa1e` and `origin/main`. So they are not this round's work
at all: they are `main`'s own divergence from the code the server is running, carried by every release package built from any
branch, and the overlay has been refusing them since the baseline was set. Measured per file, not inferred from the group.

- `Modules/AI/app/Services/AIContentGeneratorService.php`, `Modules/AI/routes/api.php`, `Modules/AI/routes/admin/routes.php`,
  `Modules/AI/routes/vendor/routes.php`
- `Modules/Blog/app/Http/Controllers/Admin/BlogController.php`, `.../BlogDownloadAppController.php`,
  `Modules/Blog/app/Http/Controllers/Web/FrontendBlogController.php`, `Modules/Blog/app/Models/Blog.php`,
  `Modules/Blog/app/Models/BlogCategory.php`, `Modules/Blog/app/Services/Frontend/FrontendBlogService.php`
- `Modules/TaxModule/app/Http/Controllers/Admin/Reports/VendorTaxReportController.php` -- worth naming on its own, because it was one
  of the two controllers that ran `SET sql_mode=(SELECT REPLACE(@@sql_mode,'ONLY_FULL_GROUP_BY',''))` per request. **That repair was
  made on 2026-12-04 and it did land under `Modules/`, exactly as this line predicted**: both statements are deleted, the seller API's
  copy joins this list as the twenty-second file, and a release carrying either needs `--outside=Modules` and a person reading it. What
  a reader owes here is now smaller than a tax reading: the diff is the deletion of one statement in each constructor, and
  `tests/Feature/StaffScope/TaxReportsNeedNoLooseSqlModeTest` drives both endpoints with rows to show the figures did not move.

### B. The eight files under `public/`

`public/` is the document root.

- `public/Modules/AI/module-assets/asset-version.php`, `public/Modules/AI/module-assets/thumbnail.png`
- `public/Modules/Auction/module-assets/thumbnail.png`
- `public/Modules/TaxModule/module-assets/asset-version.php`, `public/Modules/TaxModule/module-assets/thumbnail.png`
- `public/assets/front-end/js/custom.js`, `public/assets/new/back-end/js/translate.js`
- `public/firebase-messaging-sw.js`

Two `asset-version.php` files decide which cached asset a browser is given, so installing them without the assets they version,
or the assets without them, is the one ordering mistake in this category that a reader should look for.

### C. The two deletions, measured rather than assumed

The tool's message says "Remove it by hand after the deployment, once you are sure nothing needs it." Here is what being sure
actually consists of, for these two files, measured on this tree:

| File | What it is |
| --- | --- |
| `app/Http/Controllers/Payment/PaymeraController.php` | A **dead duplicate class declaration**, removed by `1a4d8730`. It declares `App\Http\Controllers\Payment_Methods\PaymeraController` — the **same fully-qualified class** as the file that stays — and it holds **four `dd()` calls, one of them `dd('test')`**. |
| `app/Services/PaymentRoutingService.php` | The same shape: a duplicate of the Marketplace service that checkout uses, removed by the same commit. |

Neither is a rename. Both the old and the new paths existed side by side at `698aa1e`, and this work removed the redundant copy;
`git diff --find-renames` reports a plain `D` for each. At `5f0165b0` nothing in `app/`, `routes/`, `config/`, `Modules/`,
`resources/` or `database/` references either removed path.

**The hazard I expected is not there, and the measurement is why.** `composer.json` sets `optimize-autoloader: true`, so every
`composer install` here builds an optimized classmap by scanning files for the classes they declare — which raised the question
of whether the leftover `dd()` copy could win that scan and be the `PaymeraController` a payment callback loads. It cannot.
Restoring the baseline file into this tree and running `composer dump-autoload -o` prints:

```
Class App\Http\Controllers\Payment_Methods\PaymeraController located in
./app/Http/Controllers/Payment/PaymeraController.php does not comply with
psr-4 autoloading standard (rule: App\ => ./app). Skipping.
```

and `vendor/composer/autoload_classmap.php` then holds **zero** entries pointing at that path, while the FQCN maps to
`app/Http/Controllers/Payment_Methods/PaymeraController.php`. PSR-4 compliance is checked before classmap order is ever
consulted, so the duplicate is excluded outright and the order of the delete and the `composer install` does not matter.

**What remains true after that measurement:** a payment-provider file containing `dd('test')` must not survive a release. It is
inert under the autoloader and, under the standard layout, is not under the document root and so is not reachable over HTTP —
the commit that removed it recorded that these copies "were reachable only by including them by path". So removing them is
cleanup with a security flavour, to be done and verified, not an emergency that changes the deployment's order.

### D. The two dependency files

`composer.json` and `composer.lock` differ from the baseline, so the release needs a `composer install` that an overlay does not
perform. This is deliberate: installing dependencies is a step with its own failure modes, its own rollback (the previous
`vendor/`) and its own need for a maintenance window.

### E. The three files in no packaged directory

- `robots.txt`
- `firebase-messaging-sw.js` **at the repository root**
- `.htaccess` **at the repository root** -- the server's own rewrite and header rules, which an overlay must never
  overwrite silently: it is the one file in this list where a wrong copy takes the site off the air rather than changing a page.

The root service worker is **byte-identical** to `public/firebase-messaging-sw.js` (835 bytes each, `diff` reports no
difference). Only the copy under the document root is served to a browser; the root copy is not reachable and is duplication
rather than configuration. Removing it is a code change for a later round, not a release step — noted here so that a reader of
the refusal list does not spend time deciding how to deploy a file that nothing serves.

## 3. The ordered path

Each step says what it proves and what it cannot undo. `deploy.php` needs only PHP — not Composer, git, artisan or a database —
and it never prints the contents of a file.

1. **Read the refusal list of the release you are shipping.** Run the builder with no flags, exactly as CI does, and keep the
   output. It is the complete, current list of what this release does beyond an overlay's reach. Do not skip to step 2 with the
   flags from a previous release: the list changes every round.
2. **Read what the out-of-scope files change**, category A and B above, file by file. This is the step the refusal exists to
   force. For the TaxModule files that means reading what they change about tax computation and reporting, and confirming the
   Saudi behaviour is unchanged.
3. **Build the package with the flags that name what you read**, e.g.
   `php scripts/deploy/build-overlay.php --base=<baseline> --head=<release> --out=build/overlay --outside=Modules --outside=public --archive`.
   Prefer naming individual files over a whole directory when the list is short enough to write out: `--outside=Modules` admits
   every `Modules/` change in the diff, including one added after you read the list.
4. **Take and verify a backup before anything is installed.** `scripts/deploy/backup.sh` and `verify-backup.sh` ship inside the
   package under `tools/` precisely so they cannot be forgotten; they are never copied into the application.
5. **`php deploy.php verify --app=…`.** Changes nothing. It reports drift: any file that differs from the baseline the release
   was built against. Resolve every drift by reading it, not by passing `--accept-drift` to make the report quiet.
6. **`php deploy.php apply --app=… --yes`.** Every replaced file is first copied to a backup directory outside the application
   tree; `applied.json` is written before each file is touched, so a killed run is still recoverable; language files are merged,
   never overwritten, because this application rewrites them at request time. A second `apply` is refused until an unfinished
   one has been rolled back.
7. **`composer install` for category D**, with the project's own optimize setting. This is the first step of the sequence that
   the overlay's rollback does not cover: its undo is the previous `vendor/`, which step 4's backup must therefore include.
8. **Remove the two category-C files by hand**, then confirm the removal: nothing references either path, and the surviving
   `Payment_Methods\PaymeraController` and `Marketplace\PaymentRoutingService` are the files the classmap names. Per the
   measurement in section 2, this may be done before or after step 7.
9. **Install the category-E files by hand if the release means to change them** — on this release, `robots.txt` only.
10. **Migrations, caches and restarts are separate, deliberate steps.** `deploy.php` does not run them, by design. They need
    their own decision, their own order and their own rollback, and **a migration against a production database is forbidden
    without the owner's explicit approval.**

## 4. Rollback, by category

| Category | How it is taken back | Covered by `deploy.php rollback`? |
| --- | --- | --- |
| A, B (with `--outside`) | the backup copy of each replaced file | **yes**, exactly as `app/` |
| Application directories | the same | **yes** |
| C (deletions) | restore the file from the release's `base/` copy or from git | **no** — a hand step, undone by hand |
| D (dependencies) | the previous `vendor/`, from the step-4 backup | **no** |
| E (unpackaged files) | the previous copy, from the step-4 backup | **no** |
| Migrations | their own `down()`, where one exists and is safe | **no**, and some are refused by design |

The categories the tool does not cover are exactly the ones that need the backup of step 4 to exist and to have been verified.
That is the whole reason `verify-backup.sh` travels inside the package.

## 5. One choice this leaves to the owner

**Should the CI check stay red-by-design, or report instead of fail?**

As it stands, the job runs the builder with no flags, so it fails on every pull request from the moment a release touches
`Modules/` or `public/` — which is true of every round since the TaxModule work. The failure carries real information: the
complete list above. But a check that is permanently red teaches readers to pass over it, and that is a slow way to lose the
information it carries.

- **Option 1 — leave it exactly as it is.** The guard is loud and nothing changes. Cost: a red check on every PR, explained in a
  comment each round, and a reader who stops looking.
- **Option 2 — split it in two: a report that lists the out-of-scope changes and passes, beside a guard test that asserts the
  builder still REFUSES to package them without the flags.** The deploy guard itself is untouched — it keeps refusing — and red
  then means something new has happened. Cost: a change to CI, and a reader must know that green no longer means "an overlay can
  carry this release".

**Recommended: option 2**, because it keeps the refusal and restores the signal, and because the guard test makes the refusal a
tested property rather than a side effect of how CI invokes the tool. **Not done here**: the owner's instruction for this task
was to determine what the failure is and document a safe path, and changing what a red check means is the owner's call, not a
by-product of writing the document.

### What was built beside this question on 2026-12-05, and what of it is still yours

**The question above is still open and is still yours.** The `Deployment overlay (artifact, deploys nothing)` job is
byte-identical to what it was: it still runs the builder with no flags, it still fails, and its list is still the complete
baseline report against the deployed commit. Nothing was suppressed, excluded or allow-listed, and `PILOT_BASELINE` was not
touched. Why it can never be green on a pull request, and why advancing that variable without a real deployment would make the
check lie, is [`OWNER_DECISION_REGISTER.md`](./OWNER_DECISION_REGISTER.md) section 0 row 12.

What was added is a **separate** check, `What this change asks of a deployment`, on the other question: what does THIS pull
request ask of a deployment? It is the same examination — `scripts/deploy/build-overlay.php --check-only` — run over the pull
request's own diff from the merge base, writing nothing and packaging nothing.

Measured across all 45 open pull requests, 2026-12-05:

| | The baseline job | This change's own diff |
|---|---|---|
| Verdict | **failure on all 26 that reached one**; 11 queued, 8 cancelled (register row 11), **0 passed** | **14 red, 31 green** |
| What it reports | 37 items, the same 37 on every pull request | 25 items across those 14, each owned by that pull request |

The 25, by cause and by path:

| Cause | Items | Paths |
|---|---|---|
| A file the change deletes, which an overlay never does | 14 | `files.txt` on nine branches; `app/Http/Middleware/AuthorizationToolMiddleware.php`, `app/Http/Middleware/SellerApiMiddleware.php` (188); `app/Http/Controllers/DeliverySyriaWebhookController.php`, `app/Services/DeliverySyriaService.php` (192); `app/Packages/PaystackGateway/NewPaystackController.php` (174) |
| A changed dependency list, which needs `composer install` | 4 | `composer.json` and `composer.lock` on 171 and 215, both based on `main` |
| Outside the application directories — **reported, not failed** | 7 | two `Modules/TaxModule` controllers on 171 and 215; `public/assets/back-end/js/{admin,vendor}/pos-script.js` on 205; `public/robots.txt` on 203, whose check is **green** |

None of those 25 is visible in the baseline report, because all 37 of its lines are on every pull request alike. The ninth
line of evidence that this matters is in the register already: a stray `files.txt`, committed by accident in `f1a05d53`, sat
inside that list on **ten** branches reading as one more standing item, and was found only by diffing the list against each
branch's own changes.

**Option 2's guard-test half now exists, whichever option you choose.** `OverlayDeploymentTest` asserts as a tested property —
not as a side effect of how CI invokes the tool — that a release build still REFUSES a `Modules/` or `public/` change until
`--outside` names it, and still refuses a deletion, a changed dependency list and a path in no packaged directory. If you pick
option 2 later, the part that makes it safe is in place.

**One judgement was taken here, and it is stated so you can reverse it in a line.** Inside the NEW check only, a `Modules/` or
`public/` change is printed and passes, while what an overlay cannot carry at all fails. The reasoning: an overlay *can* carry
those two as soon as somebody reads them, so they are an instruction for release day rather than a defect in the change, and
failing on them would rebuild inside the new check the very permanent red the check exists to escape. It changes nothing about
the deployment guard, which refuses both regardless. If you would rather the new check fail on them too, it is the tier of one
problem in `checkChange()`.

**A limit of the new check, stated rather than discovered later.** It measures the pull request's whole diff from the merge
base, which is what GitHub's Files tab shows. For a pull request based on `main` — 171 and 215 are — that diff is the whole
accumulated stack, 722 and 723 files, and the check reports on all of it. That is correct and it is that pull request's own
diff, but it is not "what this increment did".

## 6. What this document does not establish

- It does not deploy, and it does not make the release ready. It describes a path.
- It does not cover migrations beyond naming them as separate and owner-gated.
- It does not close any G0 gate. The provider, legal and financial approvals those gates need are untouched by it.
- It assumes the baseline is `698aa1e` because that is what CI pins as `PILOT_BASELINE`. A release built from a different
  baseline has a different refusal list, and step 1 exists so that nobody reuses this one.
