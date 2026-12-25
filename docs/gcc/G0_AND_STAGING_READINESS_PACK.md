# The G0 and staging readiness pack

**What this is.** An index, not a new plan. The direction's section 10 lists ten things that have to exist before
staging and G0 — CI for all repositories, security / integration / concurrency / migration-rollback tests,
backup and rollback procedures, a deployment runbook, safe staging settings, health checks, error monitoring, the
G0 checklists, Saudi compatibility tests, the Flutter device plan and the provider verification procedures. Nine
of the ten already exist somewhere in this repository. What was missing is a single place that says **which
artefact answers each item, what its verdict is, and what the item is still waiting for** — because a list of ten
subjects spread over 113 documents and four test directories cannot be read as a state.

Nothing here is new work on the subjects themselves: where an item is short, this document names the gap and
leaves it named. The verdict vocabulary is the one `GO_NO_GO_TODAY.md` fixed — **MET**, **PARTLY MET**,
**NOT MET**, **UNKNOWN** (nobody here can see the answer), **BLOCKED** (waiting on the owner or on access, not on
work) — so the two documents can be read against each other.

## 1. The ten items of section 10

| # | item | verdict | where it lives | what it waits for |
|---|---|---|---|---|
| 1 | CI for all three repositories | **PARTLY MET** | this repo: the full matrix, SQLite under PHP 8.2/8.3 and every group on MySQL 8 + MariaDB 11.4.2. Both Flutter repos carry `ci.yml` on `main`, and the leak guard in it | the scan reads what a change adds: the history of this repository has not been swept, and the histories of the two apps, scanned once on 2026-11-25, still hold nine findings; see C2 |
| 2 | Security tests | **PARTLY MET** | `tests/Feature/Security/` — **229 files** | the triage of 222 findings: of its 27 P0 ids 11 are closed with a test and none is open, but 16 are described by nothing in the three repositories and wait for a reader of the restricted annex (DR-8), and the owner has signed none (C10 / M1-V1) |
| 3 | Integration tests | **PARTLY MET** | the all-in-one integration audit, the six-country matrices, `StaffSixCountryReportMatrixTest` | each repository passing alone is not integration; the cross-repo run needs a host (item 6) |
| 4 | Concurrency tests | **MET** | `tests/Feature/Concurrency/` — **54 files**, both engines | nothing |
| 5 | Migration rollback | **MET** | `MigrationsRunTwiceTest` (idempotent `up`, `down` restores, whole batch re-runs) and `EveryNewTableAppliesAndRollsBackTest` (applies, rolls back, re-applies, and every table kept on purpose carries a reason) | nothing |
| 6 | Backup and rollback procedures | **PARTLY MET** | `tests/Unit/Deploy/BackupScriptsTest` with a restore test; `OverlayDeploymentTest::test_a_rollback_puts_every_file_back_exactly_as_it_was` | **rehearsal.** The tooling is tested; it has never been run anywhere but a developer's throwaway database, because there is no staging host (C4) |
| 7 | Deployment runbook | **MET for what it covers** | `RELEASE_PATH_BEYOND_THE_OVERLAY.md` — the ordered path for what an overlay cannot carry (37 lines when it was written, 161 on 2026-12-24), by category, with the rollback of each; `STOREFRONT_FLAG_RUNBOOK.md` for the switches | one choice in its section 5 is the owner's |
| 8 | Safe staging settings | **MET** | `database/seeders/GccStagingSeeder.php` — six storefronts of invented data, refuses outside a disposable environment as its first act, reachable only by name, changes no setting and opens no market; `tests/Feature/Seeders/GccStagingSeederTest` | nothing, except somewhere to run it |
| 9 | Health checks and error monitoring | **PARTLY MET** | health endpoints exist (`admin.health`, and the platform-admin `health.view` behind `platform_admin_can:health`); monitoring has `FailedJobsSinkTest`, `StockReconciliationTest`, `TheIntegrityPanelListsTheMoneyThatDoesNotReconcileTest` | there is **no external error-monitoring sink configured** and no alerting: the integrity panel and the failed-jobs sink are read by a person who opens them |
| 10 | G0 checklists, Saudi compatibility, the device plan, provider verification | **PARTLY MET** | `GO_NO_GO_TODAY.md` C1–C10; the Saudi characterization golden-answer pack with a CI job that refuses a changed answer; `STAGING_PLAN.md` §5 (twelve customer-app checks, seven seller-app, the panels) and §6 (the log that makes a rehearsal count) | the owner has not accepted the characterization pack as the baseline in writing (C7); every device check needs a phone and a host |

## 2. The three things no amount of work here can close

These are not gaps in the pack. They are the pack's boundary, and the direction's section 10 draws it in the same
place: *without creating an external environment or handling real data except with independent approval.*

1. **A staging host** (C4, M1-14). Everything that would use one is built and tested: the seeder, the overlay
   build, the drift check, the apply, the rollback, the backup scripts. Nothing has been rehearsed on a host
   because there is no host. Until there is, items 3, 6 and 10 above cannot move, and
   `STAGING_PLAN.md` §7's definition of done cannot be satisfied.
2. **A restored copy of production** (C3, C5 first half, C6). The ancestry of pull requests 1–18, a
   structure-only schema snapshot, and the measurements M-01 to M-16 all need a read the charter forbids. Every
   test of this programme runs against a schema inferred from the models, and says so.
3. **The owner's signature** (C1 is met; C7, C8, C9, C10 are not). The characterization baseline, the D-01 to
   D-22 decisions, G0 itself and the 23 P0 security rows are each a signature, not a task.
   `OWNER_DECISION_REGISTER.md` holds them in one place with the question, the options, the impact, the risk, the
   recommendation and what can be built before each — including which can be developed while the answer is
   pending, which most can.

## 3. C7 as of 2026-12-04, which is the condition that keeps moving

`GO_NO_GO_TODAY.md` reads C7 against run **648** on `main` @ `287ae061`, which finished success. That remains the
last green comprehensive run on `main` and the sentence stays true. What has changed since is on the branch, not
on `main`:

* Run **727** on `gcc/r13-integration` @ `7f7c3123` finished failure with eight jobs down. Read to the end, they
  are **two causes, not eight**: seven test jobs on one register case
  (`OrderStorefrontSnapshotTest::test_this_service_is_the_only_place_in_the_application_that_names_the_rate_column`,
  naming `ReportController` and `VendorProductSaleReportController` as unregistered readers), fixed and pushed in
  `b9ead35c`; and the Deployment overlay, which fails by its own scope limitation and is what
  `RELEASE_PATH_BEYOND_THE_OVERLAY.md` exists to answer.
* Run **728** on `cde86b3c` carries that fix and is now **read to the end**:
  [47261575149](https://github.com/fullstackfull/lavkoo/actions/runs/47261575149), conclusion failure, **58 jobs,
  57 success, 1 failure**. The one failure is the **Deployment overlay**, and the register case that took seven
  jobs down in 727 is green on every engine. So 727's eight failures are closed, and what is left is the overlay
  guard alone.
* **The overlay guard's refusal is read, not assumed.** Its job log lists **37 refusal lines**, and they are the
  37 `RELEASE_PATH_BEYOND_THE_OVERLAY.md` §2 already carries, category for category: **22** under `Modules/`,
  **8** under `public/`, **2** deletions, **2** dependency files, **3** in no packaged directory. The 22nd
  `Modules/` file is `Modules/TaxModule/app/Http/Controllers/Api/v3/VendorTaxReportController.php`, which that
  section named in advance as the one the `sql_mode` repair would add. Nothing new appeared, no category is
  unaccounted for, and **the guard is not weakened**: the release path answers it with
  `--outside=Modules --outside=public`, a person reading each list, the two deletions by hand after the
  deployment, and a `composer install` the overlay does not do. Baseline `698aa1e`, release `cde86b3c`.
* **This does not make 728 a green run and does not raise C7.** A comprehensive run with a failing job is a
  failing run; what the read establishes is that the single failure is a scope statement about release packaging,
  not a defect in the release, and that it is documented rather than discovered.

So C7's verdict is unchanged — **PARTLY MET** — and for the reason it already gave: a branch ahead of the SHA that
was proved, each push earning its own run, and no written acceptance of the baseline.

## 4. What is actually launch-blocking, with its owner

The direction's section 13 asks that everything blocking launch be one specific list, each row with its owner and
the decision or evidence required. That list is **not** the 95 MISSING criteria and **not** the open CODED ones:
most of those are code, and code is not a launch gate. It is this:

| blocker | owner | what closes it |
|---|---|---|
| G0 itself (C9) | the owner | C2, C5, C7, C8 raised to MET and signed |
| 16 of the 27 P0 ids of the security triage (C10) | a security reviewer, then the owner | what those sixteen say, from the restricted annex or its authors (DR-8); the other 11 are closed with a test and wait for his signature |
| no staging host (C4) | the owner | a host, who may reach it, and that only invented data is used — `STAGING_PLAN.md` §8 |
| production ancestry and measurements (C3, C6) | the owner | access, which the charter forbids until granted |
| the characterization baseline (C7) | the owner | written acceptance of the golden-answer pack |
| what the histories held before the scans existed (C2) | the owner | rotation, which DR-1 defers; the scan itself is on `main` in all three repositories |
| no external error sink (item 9) | the owner | a decision on which service, and its credential, which never enters the repository |
| a market activation, a real payment, a real shipment | the owner | each is an act, not a decision — listed in `OWNER_DECISION_REGISTER.md` §4 |

Everything else on the programme's board is work, and work does not need a gate. That distinction is the whole
point of this document: **development completion and launch readiness are two different states**, and only the
second of them is waiting on anybody.
