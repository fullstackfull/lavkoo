# Verification handoff — round 11

Branch `gcc/r10-integration` (backend), `gcc/r10-customer-app` (customer Flutter), `gcc/r10-seller-app` (seller Flutter). Written
2026-12-01. This is the handoff for the VERIFICATION pass that followed round 10's code completion: what was proved, what was fixed to make
it provable, and what is left and whose it is.

## 1. The figures

| | before round 11 | now |
|---|---|---|
| TOTAL | 1,758 | 1,758 |
| MET (proven) | 1,483 | 1,493 |
| CODED | 174 | 166 |
| MISSING | 101 | 99 |
| in code | 1,657 (94%) | 1,659 (94%) |
| proven | 84% | 85% |

Counted with `php docs/gcc/audits/2026-11-24-post-merge-assessment/count.php`, which is the only figure any document here may quote.
`EXECUTIVE_ASSESSMENT.md` is regenerated from the tracker by `docs/gcc/tools/refresh_executive_assessment.php` and guarded by
`tests/Unit/Ci/ExecutiveAssessmentIsCurrentTest`.

## 2. CI — the first priority, and where it stands

**Customer app (`lavkooapp`): 6 of 6 jobs green**, head `016dc051`, and green again on `4c6c341`. Five jobs were failing. The root cause of
three of them was that `StorefrontCountry` had identity equality only, so once `resolve()` began reading the server's list before the
built-in constants a listed market was "not" the built-in market; it is now a value object comparing one signature. The others were the
stored-choice register not naming `stale_storefront_choice.dart`, one lint and one formatting finding. One case — "inert while storefronts
ship dark" — carries `skip: StorefrontConfig.enabled`, which is this repository's own convention for a case that can only hold in the dark
build; nothing else is skipped and no guard was weakened.

**Seller app (`lavkooappseller`): 4 of 4 jobs green**, head `bfbe0633`. One job was failing because the recorded contract
`seller_v3_expected_keys.json` asked for `entries.[].subject_id: int` while the server writes text; the app already read it with
`toString()`.

**Backend (`lavkoo`): run 46668168127 on the frozen head `11504f78` is GREEN — 52 jobs success, 2 skipped, zero failures.** The two skips
are by design: the deployment overlay, which deploys nothing, and the baseline-expectations check. Every job was read.

Three runs got there. **46626518660** on `8a5ee4ec` failed 18 jobs on the same thirteen tests (section 3). **46645173425** on `02d14681`
failed seven jobs on ONE cause: `SaudiRouteSurfaceTest` compares every route this chain adds against a list where each addition is written
out, and the four addresses of the option-values screen were not in it — the test was right to fail, and the four are now declared with the
note that each answers 404 while the switch is off. **46668168127** is the run with that declaration in it.

What the green run covers, by name: the whole suite on SQLite under PHP 8.2 and 8.3; `Storefront`, `Catalog`, `Payment`, `Staff scope`,
`Wallet`, `Marketplace and ledger`, `Checkout, payment and permission`, `Fulfillment + security`, `Notification and localization`,
`Marketing consent`, `Address`, `Till stock`, `Report pagination` and the `Saudi baseline pack` on **MySQL 8 and MariaDB 11.4.2**; the six
sales-channel and cost shards on both engines, the concurrency shard among them; and four strict-mode MariaDB jobs (general, storefront,
wallet, staff scope and platform).

## 3. What was wrong and was fixed at its cause

1. **A 500 on every staff and role form.** `resources/views/admin-views/custom-role/edit.blade.php` rendered `$direction`, which that file
   never defines — the other six places in it read `session('direction')`. Four `AdminStepUpTest` failures and one
   `AdminStorefrontRoleFormTest` failure were this one line.
2. **Three Saudi literals that did not need to exist.** `SaudiBackfill`, `InventoryLocationService` and the ensure-market-locations command
   each carried their own `'SA'` fallback for the configured default storefront. They now read one answer,
   `InventoryLocationService::defaultCountry()`, which falls back to the resolver's own default, so the literals left the code instead of
   joining the inventory the plan has to move.
3. **The first invoice of a company's series deadlocked.** `InvoiceNumberAllocator` takes a locking read of the highest number of the
   series; on an EMPTY series that read finds no row, so InnoDB holds the GAP of the unique key instead of a record and two allocations
   insert into each other's gap. The loser's `QueryException` came out of the allocator. The transaction is now `attempts: 5`, the
   convention `PoolAllocationService` already uses, and the work is idempotent so a retry takes the next number. **Found only by a real
   engine; invisible on SQLite, where `lockForUpdate` is a no-op.**
4. **Registers that had fallen behind this branch.** `docs/gcc/table-ownership.json` now classifies the five tables this branch's
   migrations create; the Saudi-literals, ledger-write, catalogue-price, legal-table and legal-configuration registers each name the files
   this branch added, with the reason each belongs there. `AttributeOptionValueController` and `ChannelTaxonomyMap` spell their tables out,
   because the ledger and module guards read one file at a time and cannot resolve another class's constant.
5. **Nine language keys this branch's screens render** were defined in no locale. All are now in `en`, `sa` and `ae`, hand-written, and the
   consent partial no longer composes a key at run time. The `translate()` baselines were NOT raised.

## 4. What was proved, and how

Each of these was CODED with a stated gap; the gap was closed by driving the behaviour rather than by rewording the card.

- **G1-11, the finance reader** (`TransactionsOfEveryCountryOnTheRealScreensTest`, 4 tests): the real
  `/admin/customer/wallet/report` and `/admin/customer/loyalty/report` screens, as one employee narrowed to Kuwait, first without the named
  permission and then with it — one row, then three. A role an operator switched off does not reach the screen at all, and in the very
  request in which the ledger is un-narrowed the employee's ORDERS are still narrowed. Teeth: neutralising the capability check turns 3 of
  the 4 red.
- **G1-13, a revoked scope mid-queue** (`ARealWorkerHonoursARevokedScopeTest`, 3 tests): `RebuildProductSearchIndex` dispatched from a
  request, written to the `jobs` table, the employee then narrowed or their role switched off, and `queue:work --once` — the worker's own
  code — taking the job. The index is a spy, so what is measured is whether the walk HAPPENED: zero rebuilds after a revocation, one when
  the scope is untouched, and the refused job leaves the queue rather than being retried. Teeth: deleting the guard turns 2 of the 3 red.
- **D1-03, one company's invoice series under load** (`InvoiceNumberConcurrencyTest`, 3 tests, through the existing worker-process
  harness and the shipped migration): four invoices of one company numbered at once take 1, 2, 3 and 4 with no duplicate and no gap; one
  order asked for by four processes at once gets ONE number and one row; two companies do not wait for each other and each series starts at
  1. All three failed with the deadlock of section 3 before the fix.
- **I2-09, the two panel tills** (`ThePanelTillsOfAStoppedMarketSellNothingTest`, 10 tests): `/admin/pos/order-place` and
  `/vendor/pos/order-place`, the routes the panels' own JavaScript posts to. A market nobody has made active and a market a person has
  paused each write NOTHING — no order, no line, no stock taken, no stock movement — while the default market, goods that name no market
  and the rule switched off each still sell. Teeth: replacing the rule's answer with null in both controllers turns 4 of the 10 red. This
  moved the row **MISSING → CODED**.
- **Four backend criteria → MET on the green run's evidence**: B-18's option-value screen (`Catalog tests` on both engines and SQLite);
  D-420's Paymob characterisation suite, whose only stated gap was that MySQL 8 is absent from this container and no CI run had been read
  (`Payment tests` on MySQL 8, MariaDB 11.4.2 and SQLite); and G1-11 and G1-13, whose deferrals were driven as described above
  (`Staff scope tests` on both engines plus the strict-mode staff-scope job).
- **Five app criteria → MET** with their own CI as the citation: `axis-b` 125 and 212 (seller app `test/pos_scan`, run 46626320742, job
  142568887189, `bfbe0633`); `axis-d` 328 and 630 and `axis-m` 224 (customer app run 46627290555, jobs 142572248589 and 142572248775,
  `4c6c341`).

Every PHP test above was run on SQLite **and** on MariaDB 10.11.14 with `-c phpunit.mysql.xml` and `DB_STRICT_TESTS=1`, except the
concurrency file, which needs a real engine and skips on SQLite by design (and FAILS rather than skips in a CI job that declares one).

## 5. The 100 MISSING criteria, classified

`docs/gcc/MISSING_CLASSIFICATION.md` sorts every MISSING row from its own card's words: **A 0, B 3 (two closed, one re-read as
needing production's own table shape), C 66, D 32**.

**A being empty is the finding.** Several cards say their older evidence text was stale, and each was re-read; in every case the card still
names a genuine remaining blocker, so the MISSING state is right even where the note needs refreshing.

**The 66 C rows are not programming tasks.** They are the owner's financial, tax, legal, pricing and market-activation decisions, gathered
in `OPEN_QUESTIONS.md` and `tracker/owner-decisions.md`; every money one waits on the single question of
`OPEN-E01-WHICH-BALANCE-IS-THE-AUTHORITY.md` — which balance is the authority. The 32 D rows need an act outside this repository: a
production read, a provider account, a device, a staging rehearsal, a named reviewer. None may be closed by inventing the data it asks for.

## 6. What is left, in order

1. ~~Read the final comprehensive backend run on the frozen head.~~ **Done: 46668168127 on `11504f78`, green, read job by job.** Any commit
   after that head needs its own run before the same can be said of it.
2. Of the three B rows, **two are closed** -- the per-integration pull-request table is generated and measured as empty, and I2-09's
   creator row moved MISSING -> CODED once the two panel tills were driven. The third, the ALTER measured on **MariaDB 11.4.2**, was
   re-read and is not independent after all: the engine exists here only as a CI service, and the measurement that matters is on a table
   shaped like production's (the runbook's was 200,000 products, 62 columns, 15 indexes), so it waits on P0-C's authorised structure-only
   copy like the other production-shape rows. A number taken on another engine, or on the test suite's narrower table, would not be the
   measurement the pilot needs, and publishing one as though it were would be worse than the gap.
3. The CODED rows whose only remaining gap was a CI citation have been cited and flipped (four of them, above). Rows whose gap is a device, a provider,
   production data, a market activation, an owner decision or another repository's half must stay CODED; the flip rule is in section 7.
4. Nothing here is a readiness statement. **No production readiness may be declared without staging, the launch gates and the owner's
   approval.** G0 remains open.

## 7. The rule used for every state change in this pass

A row moved to **MET** only with proof that can be re-run by somebody else: a named test, a named CI job, a named head. A row moved to
**CODED** only when its programming was complete. A row stayed where it was whenever the remaining gap was a device, a real provider,
production data, a market activation, an owner's decision, a human review or another repository's half — and the reason was written into
the card in the words of whoever has to answer it. Raising the percentage was never the goal: three rows in this pass were re-read, found
still blocked, and left exactly where they were.
