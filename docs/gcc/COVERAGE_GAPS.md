# Coverage gaps — what could not be inspected, and who can close each

Updated: 2026-12-01. Requirement **M3-15** of [the master tracker](./MASTER_IMPLEMENTATION_TRACKER.md): anything that could not be
inspected is named as a coverage gap. This is the **current** register. It is one table, it names a closing party for every row, and it says
when each was first recorded.

There were three registers before it and each was right about something and silent about the rest:
[`03a`](./audits/2026-11-12-1240-discovery-02-followup/03a-coverage-gaps-e01-e11.md) and
[`03b`](./audits/2026-11-12-1240-discovery-02-followup/03b-coverage-gaps-e12-e23.md) enumerate **286 gaps by id** (36 closed by inspection,
231 open, 19 partial — the arithmetic is
[`03-n1-n8` section 3.1](./audits/2026-11-12-1240-discovery-02-followup/03-n1-n8-and-coverage-gaps.md)) and 03a groups its open ones by the
party required, but they are dated 2026-11-12, before every draft; [`tracker/coverage-gaps.md`](./tracker/coverage-gaps.md) lists what each
assessment unit could not inspect, dated 2026-11-23, and names no closing party at all. **This register does not replace them**: they hold
the per-id detail, and every row below points at the one that does.

A gap is a CLASS here, not an id. 286 rows nobody rereads is a worse register than 23 somebody acts on, and every class below resolves to
ids or to named documents.

## Who can close a gap

| Party | What it means |
|---|---|
| **Owner** | A fact, a value or an access decision only the owner has. Nothing in a repository closes it. |
| **Owner (production read)** | A read-only read of the live server or database, with the owner's permission. [`SECURITY_RELEASE_PLAN.md`](./SECURITY_RELEASE_PLAN.md) H-0 and [`SERVER_PREFLIGHT.md`](./SERVER_PREFLIGHT.md) say how; `scripts/deploy/server-reading.php` takes the reading; it has never been run on that server. |
| **Owner (repository settings)** | GitHub settings the proxy will not serve to a session: secrets, variables, branch protection, required reviews. [`BRANCH_PROTECTION.md`](./BRANCH_PROTECTION.md) says exactly what to apply. |
| **A named person** | A finance owner, a security reviewer or a native Arabic reader. [`REVIEW_GATES.md`](./REVIEW_GATES.md) records that this repository has one collaborator, its owner. |
| **An outside party** | A provider, a carrier or a store: a merchant account, a contract, a published version. |
| **A CI run** | Readable without any new permission, once a run exists on a current head. |
| **A session** | Closable by reading or testing, by whoever takes the axis next. No permission needed. |

## What has left this register

A row that is CLOSED is taken OUT rather than marked closed: this is the register of what is still open, and its own guard refuses a row
whose closing party is "closed". What has left it is recorded here instead.

A row here must NOT begin with its number: the register's own reader takes any line starting `| <number> |` for an open gap, which is
how this table first broke it. The gap's number is named in the prose of its row instead.

| Gap | Closed | How |
|---|---|---|
| **was gap 19** — a strict-mode run of `tests/Feature/Storefront` (223 files) and `tests/Feature/Payments` | 2026-12-02 | **It was stale, not closed by this round's work.** Recorded 2026-11-29 when both were outside every strict-mode job; they are not any more and nobody came back to the row. `tests/Feature/Storefront` has a strict job of its own (`Strict-mode storefront tests, MariaDB 11.4.2`, the fourth, added in round 10 with `tests/Feature/Address`), and `tests/Feature/Payments` is in the main strict job's path list -- the one that is the union of the four `run:` keys an earlier merge had been silently overwriting. Read by name in run 46781990237 |

## The register

| # | Gap | Why it could not be inspected | Who can close it | Since | Detail |
|---|---|---|---|---|---|
| 1 | The commit, engine and `APP_MODE` the live server runs | No production access from any session; the overlay baseline `698aa1e` is 395 commits behind `main` by git and is itself unproven | **Owner (production read)** | 2026-11-12 | `SECURITY_RELEASE_PLAN.md` H-0; M1-01, M3-14 |
| 2 | The real Saudi schema: `installation/backup/database.sql` is **not tracked** (`git ls-files installation/` returns two route files and no dump) | The dump is created by the installer, so every table it makes and not a migration has an unverified shape | **Owner (production read)** | 2026-11-12 | `G1-E03-12` [OD]; M2-01, M2-16, M2-V4 |
| 3 | Production setting values: `business_settings`, `addon_settings`, `currencies`, `provider_*`, `currency_model`, `system_default_currency`, `decimal_point_settings`, the tax set-up | Read-only queries nobody has been allowed to run | **Owner (production read)** | 2026-11-12 | 03a section 6 [OD] (61 gaps); `G1-E13-06` |
| 4 | Whether legacy-shape channel-commission rows exist in `operational_cost_entries` | The check command exists and has never been run on real data | **Owner (production read)** | 2026-11-12 | `G1-E13-01`, `E21-F14`; report 04 line 187 |
| 5 | Repository secrets, variables, hooks and branch protection in all three repositories | The proxy refuses the settings endpoints, so no session can apply them. Of the branch rule a session reads what is in force -- `php docs/gcc/tools/compare_branch_protection.php`, no rule in any of the three on 2026-12-22 -- and not who may bypass it | **Owner (repository settings)** | 2026-11-17 | DR-4 in [`DEFERRED_RISKS.md`](./DEFERRED_RISKS.md); [`BRANCH_PROTECTION.md`](./BRANCH_PROTECTION.md); M1-16 |
| 6 | Whether a pull request that needs a review can be merged without it | It can, and it was: `main` is unprotected, and `REVIEW_GATES.md` lists every step of `main` and every pull request inside one with the gate it went in with. The CI job `The review gates this change touches are named` says which reviews a change needs and refuses once the owner has named a reviewer. What holds the merge itself is the required-review rule, a repository setting no session can apply; `.github/CODEOWNERS` is in the tree (`faa06167`) and does nothing until that rule is on | **Owner (repository settings)** | 2026-11-17 | `BRANCH_PROTECTION.md`, `.github/CODEOWNERS`; M1-13 |
| 7 | The state of the old pull requests #12 to #16 | `fullstackfull/pharmacyksa98` and `ksaapp98` are not readable from any session | **Owner** (read access, Q-30) | 2026-11-12 | `E21-F03`; report 04 lines 168, 191, 400–403; [`REUSE_CLASSIFICATION.md`](./REUSE_CLASSIFICATION.md) |
| 8 | The seller app's origin, its final identifiers and its store release state | No earlier repository is available; three commits and a mixed identity | **Owner** (statement, E21 questions 7 and 8) | 2026-11-12 | report 04 line 406 |
| 9 | The seller app version the server publishes as its minimum | `pubspec.yaml` on `main` reads `16.2.2+7` since the owner-approved merge of 2026-12-18 (`60b3efb4`), and **no document in the three repositories records the live value**; the test constant is not evidence of it. If production publishes a minimum above 16.2.2 the gate still holds every seller out, and only a production read can say | **Owner (production read)** | 2026-11-23 | [`tracker/owner-decisions.md`](./tracker/owner-decisions.md) open item 1; M2-10 |
| 10 | Whether either app behaves correctly on a device: caches, the market chooser, push topics, the private digital-file download | No device and no store build in any session; `flutter test` and `flutter analyze` run, a device does not | **Owner** or **an outside party** (a device, a store) | 2026-11-12 | M2-10, M1-09 |
| 11 | Provider capability per market: Tabby, Tamara, Paymob, MyFatoorah, Torod, M5AZN, LogesTechs — country, currency, methods, merchant eligibility, contract and company id | Not derivable from code; no sandbox account for the other five markets. Both pay-later providers have an adapter since 2026-12-24, and a page of the panel where an operator records what each one confirmed for one company's account | **An outside party** (Q-33, Q-09) | 2026-11-12 | 03a section 6 [OD]; report 04's limits; M2-09, H1-11 |
| 12 | The restricted security annexes (`SEC-E01-*` to `SEC-E11-*`, 12 referred items) | Unpublished. One discovery session says it read their structure, key sections and sampled claims (M3 in [tracker/coverage-gaps.md](./tracker/coverage-gaps.md)); it names no id. Nobody is recorded as having read them through. The [reading sheet](./reviews/restricted-annexes-reading-sheet.md) is ready | **A named person** (a security reviewer) | 2026-11-12 | 03a section 6 [SX] (12 gaps); M1-V1 |
| 13 | Whether the Arabic strings of the server and both apps read correctly to a native reader | A list exists (247 frozen server lines, 164 that rounds 15 to 20 merged, 71 on pull request 220's **closed** branch, 20 app lines) and **nobody has read any of it**. Figures re-read against [`ARABIC_TEXT_FOR_REVIEW.md`](./ARABIC_TEXT_FOR_REVIEW.md) on 2026-12-17: the second figure was 120 and three merges stale, and the third said "the one open pull request" -- that list's own correction of 2026-12-14 records pull request 220 as closed and unmerged, and 2026-12-17 counted **zero** open pull requests across the three repositories (`docs/gcc/pull-request-landscape.json`). **Re-measured 2026-12-19 it counts ONE** -- pull request 233, the review request this programme opened for its own branch, which adds three Arabic lines that [`ARABIC_TEXT_FOR_REVIEW.md`](./ARABIC_TEXT_FOR_REVIEW.md) already lists by hand, so the reader's list does not grow. The 71 lines stay on the reader's list because a closed branch's text is not on `main` and no reader has been given it | **A named person** (a native Arabic reader) | 2026-11-26 | [`ARABIC_TEXT_FOR_REVIEW.md`](./ARABIC_TEXT_FOR_REVIEW.md); M1-13 |
| 14 | Whether finance and security have accepted what the registers put to them | Every Requested and Outcome cell of the review register is empty | **A named person** (a finance owner, a security reviewer) | 2026-11-18 | `REVIEW_GATES.md`; M1-13, M1-V1 |
| 15 | A staging environment: its own `APP_KEY`, authentication, outbound channels at sinks, and a rehearsed release and rollback | No such machine exists | **Owner** | 2026-11-18 | M1-14 |
| 16 | Whether the gate is green on the current heads, per job | **Closed for round 16 and for `main`, 2026-12-07.** Round 16's own tree `0ccd50c1` ran as [47856323397](https://github.com/fullstackfull/lavkoo/actions/runs/47856323397) (60 success, 2 failures, both the deployment-overlay jobs that fail by design on a pull request), and `main` @ `dd06beaa` ran its own push as [47814839233](https://github.com/fullstackfull/lavkoo/actions/runs/47814839233) (59 success, 3 skipped by their own `if`, 0 red, 0 cancelled). Still unread: the run of `main`'s newest head `8feba418` ([47871530955](https://github.com/fullstackfull/lavkoo/actions/runs/47871530955), queued), and every head produced after it | **A CI run**, per head, for as long as heads keep moving | 2026-12-07 | [`PR_LEDGER.md`](./PR_LEDGER.md); M1-16, M3-18 |
| 17 | Every three-engine claim's **MySQL 8** half | Measured 2026-11-30: `mysql-server` 8.0.46 IS an apt candidate in the container, and installing it REMOVES the MariaDB 10.11.14 that the integration gate and four other worktrees share. So it is a resourcing choice, not an impossibility | **A session** given the container alone, or **a CI run** | 2026-11-30 | M2-05, M2-09, M1-03 |
| 18 | MariaDB **11.4.2** and the pilot server's own engine | Apt here offers 10.11.14; an `ALTER` measured on 10.11 is not a measurement on the pilot's engine | **A session** with that engine, or **Owner (production read)** | 2026-11-29 | M2-V4 |
| 20 | Whether the code of the five files PR 75 and PR 83 both change works together | No tree holds both; the overlap was computed from `git diff --name-only`, not from a merge | **A session** (merge them and run) | 2026-11-12 | `tracker/coverage-gaps.md` (A1), (A2), (C), (D1) |
| 21 | Views, themes and module routes not read for market dependence: `Modules/*` route by route, the Default and Aster Blade files beyond a country-chooser grep, webhook handlers outside `PANEL_PATHS`, 26 queued classes read as a count | Deferred static reading, not a permission | **A session** | 2026-11-12 | 03a section 6 [SD] (33 gaps); `tracker/coverage-gaps.md` (A1), (B) |
| 22 | Services and controllers read partially: `SettlementEngine`, `OdooMappingController`, `OdooReconciliationController`, `OrderRepository::manageWalletOnOrderStatusChange`, `SellerInventoryController`, `BatchService`, `WarehouseService`, the Odoo outbox | Deferred static reading | **A session** | 2026-11-12 | `G2-E13-01` to `G2-E13-04`; `tracker/coverage-gaps.md` (C) |
| 23 | Discovery counts that were never recounted at a current head: E08's 142 static product query starts and 67 raw `products` queries (2026-11-12); report 04's transcribed annex figures | Nobody re-ran the count | **A session** | 2026-11-12 | `tracker/coverage-gaps.md` (B); report 04's limits |
| 24 | The order the website's payment page offers its gateways in is the engine's, not the platform's: `payment_gateways()` carries no `order by`, so the same two switched-on gateways come back `paytabs` first on SQLite and `stripe` first on MariaDB 10.11 | Measured while driving `/checkout-payment` for D2-06 (`ARoutingRuleTakesAGatewayOffTheWebPaymentPageTest`), which reads the natural order rather than assuming one. Whether the offered order should be deliberate -- and by what, priority or name -- is not a question this criterion asks | **A session**, once the owner says what order a customer should see | 2026-12-01 | `app/Utils/Helpers.php` `payment_gateways()`; D2-06 |
| 25 | **CLOSED 2026-12-22** (`ProductService::getAddProductData` stamps the company registered for the product's country while legal entities are on, and `TwoCompaniesAreNeverOneCheckoutTest` drives it to the refusal). As it was written: which selling company a product belongs to: nothing in `app/` or `Modules/` writes `products.legal_entity_id`, although that column's own migration says "it is written by the admin product screens" | A documentation claim with no code behind it. The column is READ -- `StorefrontCatalog::sellingScopeOf()` compares it when an order is written, `LegalEntityRegistry` answers with it -- and the only path that would ever have filled it was the country copy, which filled it WRONGLY with the source country's company until round 12 stopped it. So the company half of D1-02's refusal cannot be observed through a real writer, and a test of that half is a test of a column the test filled | **Owner**, for what a product's company should be (the registered company of its country, the seller's own entity, or nothing until an operator says), then **a session** | 2026-12-02 | `database/migrations/2026_11_27_100200_add_legal_entity_to_products_table.php`; `app/Services/Catalog/ProductCopyToCountry.php`; D1-02, D1-03 |

## Corrected since the earlier registers

A register that keeps a closed gap open misleads exactly as badly as one that drops an open gap.

- **"The Discovery documents live on `origin/claude/exciting-shannon-4mh2ok`, not on main"** (`tracker/coverage-gaps.md`, unit A1) is no
  longer true. Measured 2026-11-30: `main` at `ce536e2a` carries the whole `docs/gcc/audits` tree, 211 files under `docs/gcc`, and the
  Discovery-01 README and report 04 are reachable from the hub by following links. See `REUSE_CLASSIFICATION.md`.
- **"Apt offers no MySQL"**, written in this programme's own notes, was wrong: row 17 above has the measurement.

## What this register does not do

- It closes nothing. Every row is open; a row that is closed leaves the table, with the evidence recorded where the work was done.
- It does not renumber or replace the 286 ids of 03a and 03b. Those registers stay as the per-id detail, and rows above point at them.
- It does not grade gaps. P0 / P1 / P2 for the 286 is
  [`03-n1-n8` section 3.2](./audits/2026-11-12-1240-discovery-02-followup/03-n1-n8-and-coverage-gaps.md) (8 P0, 148 P1, 123 P2, 7 INFO).

`tests/Unit/Ci/CoverageGapsRegisterTest` keeps this table honest: every row names a party from the list above, every document a row points
at exists, the counts quoted for 03a and 03b are the ones those files state, and the register stays reachable from the hub.
