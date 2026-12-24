# LAVKOO GCC — code-completion handoff

**Written 2026-12-01 at the end of the code-completion pass of round 10.** It says what was written, what is CODED and waiting for proof,
what is still MISSING and for whose answer, and what a verification round should do first. Every figure here is from
`php docs/gcc/audits/2026-11-24-post-merge-assessment/count.php`, never typed by hand.

## 1. Where the figures stand

| | criteria |
|---|---:|
| MET (built and proved) | **1,483** |
| CODED (built, not yet proved) | **174** |
| MISSING | **101** |
| in code (MET + CODED) | **1,657 of 1,758 — 94%** |
| proven | **1,483 of 1,758 — 84%** |

At the start of this pass: 1,483 MET, 166 CODED, 111 MISSING (1,647 in code). Nothing moved into MET: **this pass wrote code and did not
prove it**, which is what the instruction asked for, so every criterion it closed went MISSING → CODED and no further.

Of the 101 that are still MISSING, **89 name a blocker that is not code** — an owner decision, production data or access, a device run, a
native Arabic reader, a licensed data set, or another repository — and the 12 that do not name one in those words state the condition itself: no staging environment, `main`'s CI not green, a native Arabic
reader's approval, the live seller-app version values, vendor documentation, the two verifier passes a container restart lost, and CI runs on
other repositories' heads. **Nothing programmable is left unattempted.** (Read again on 2026-12-22: the two verifier passes were not a
condition nobody here could meet. GitHub still answers for every head of that batch, and the CI re-read is finished:
[`CI_OF_THE_BATCH_OF_2026-11-17.md`](CI_OF_THE_BATCH_OF_2026-11-17.md). The completeness pass is finished as well: `docs/gcc/tools/data/completeness-pass.json`.)

## 2. What was written in this pass

Each of these is on `gcc/r10-integration` and pushed. Every one of them is **off by default**: the switch named ships off, the table it
reads starts empty, or the column it writes is only written where it exists — so the Saudi platform behaves exactly as it does today until
an operator turns one on.

| criterion | what was built | switch | tests |
|---|---|---|---|
| B-18 | `attribute_option_values` + `AttributeOptionValues`; both product forms offer recorded values beside the free-text tags field, adding a clicked value through the field's own API | `gcc.catalog.option_values.enabled` | `tests/Feature/Catalog/AttributeOptionValuesTest` (4) |
| G-16 | **a real runtime defect fixed**: a gateway or SMS credential save could not complete on any engine, because `AuditedBuilder` handed the query builder the array the model casts. The cast is now applied where the write leaves Eloquent | none (a defect, not a feature) | `tests/Feature/Security/CredentialBlobsAreWrittenTest` (3), red before the fix |
| D2-09 | Tabby and Tamara listed in the gateway capability register for all six markets, confirmed in none, so the absence is readable while nothing is granted | register ships `off`; no cell confirmed | `tests/Feature/Payments/BnplIsListedUnconfirmedTest` (5) |
| H1-11 | the other five markets' administrative divisions and principal cities (ISO 3166-2), and an importer that reads `_meta.country` instead of writing `SA` for every row | `address:import` is a console command, dry by default | `tests/Feature/Address/TheOtherFiveMarketsHaveTheirPlacesTest` (7) |
| H1-02 (part) | a region or city named for one of those five markets is checked against that market's own lists, and another market's region is refused because it exists; the forms offer that market's own list, and a place is required only on the channels the second setting names | `address.other_markets_places`, `address.other_markets_places_required_on` | `tests/Feature/Address/AnotherMarketsPlaceIsCheckedTest` (8), `AnAddressOfEachMarketIsJudgedOnTheWebsiteTest`, `AnAddressOfEachMarketIsJudgedInTheAppTest`, `AnAddressOfEachMarketIsJudgedInThePanelsTest` |
| A2-13 (part) | the registration form and the account page ask for the marketing choice and file it: registration grants and never refuses, the account page also withdraws, a no-op save writes nothing | `marketing.consent.ask_on_the_forms`, and the consent gate itself | `tests/Feature/Marketing/TheFormsAskForTheMarketingChoiceTest` (7) |
| M2-13 | a channel order is stamped with the market of the account it came through, and an account that names none has its dispatch refused rather than stamped with the default storefront | `gcc.sales_channels.dispatch.stamp_market` | `tests/Feature/SalesChannels/ChannelOrderLandsInItsMarketTest` (3) |
| d:383 | a marketplace order whose buyer ordered after our market stopped waits for a person, who lets it through with a reason; one placed before the stop is dispatched | `gcc.sales_channels.dispatch.an_order_placed_after_the_stop` | `tests/Feature/SalesChannels/AnOrderPlacedAfterTheStopWaitsForAPersonTest.php` |
| M3-02 (part) | `SaudiBackfill` + `gcc:storefront:backfill-saudi`: orders, wallet and loyalty rows marked with the default storefront in journalled batches, repeatable, `--verify` recomputing every fingerprint | dry by default; production refused without `--allow-production` | `tests/Feature/Storefront/SaudiBackfillTest` (8). **2026-12-23:** payments too, each run checked row by row and taken back with `--undo`, and `--expect-database` needed to write |
| M2-09 | `OPEN_QUESTIONS.md`, generated from the five source lists: 60 ids, 59 OPEN, 1 answered, plus all 29 P0 gap entries and the pull requests naming each | generated; `--check` in CI | `tests/Unit/Ci/OpenQuestionsRegisterIsCurrentTest` (4) |
| M1-04, M3-13 | `CI_PER_HEAD.md` and the two app tables, generated: a row per head and a row per job that is not success, each carrying the time it was read | read-only; dispatches nothing | `--check` fails on a moved head |
| M2-07 | a market may have an own-warehouse location of its own (`ensureOwnWarehouseFor()`, `channels:inventory:ensure-market-locations`) and read its shelf its own way (`own_warehouse_source_by_market`), with the default storefront's row never touched | `sales_channels.inventory.own_warehouse_per_market`; the per-market list ships empty | `tests/Feature/SalesChannels/OwnWarehousePerMarketTest` (5) |
| M3-15 | `MERGE_ORDER_BRANCHES.md`, generated by dry-run merge: of 22 branches ahead of `main`, 19 are contained in another, so the order is three merges — all three clean | read-only; merges nothing | — |

Tracker rows corrected where the recorded gap text was stale and the code already existed: **B-211** (the seller app's market picker and the
`X-Storefront` header), **B-73** (the customer app's storefront decimals; both halves are on `main`), **M1-09** (the customer app does send
a credential for a private digital file), and the wallet/loyalty reconcile row (the reconcilers exist; the missing thing is the measured
zero-difference result).

## 3. What was deliberately NOT built, and whose answer it needs

Recorded once each, in the criterion's own row:

- **GCC-20 levels 2 and 3** (axis L, five rows). The write levels of the platform-admin API. `LevelsTwoAndThreeAreNotBuiltTest` is the guard
  that holds them shut, and the charter reserves each action class for the owner's separate authorization. Opening it in code would weaken a
  security gate, so nothing was built.
- **The large-refund threshold and the second-approver policy** (G-14). What counts as a large refund is a finance answer and dual control is
  a policy; the step-up primitive they would use is built and applied to nine route families already.
- **Money rules** (axis E). Which balance is the authority (`OPEN-E01-WHICH-BALANCE-IS-THE-AUTHORITY.md`), one conversion helper across the
  four wallet writers, the points-per-market read. The market-keyed accounts and the mirror exist; switching a market over to read its own
  account is the owner's.
- **Credentials encrypted at rest** (G-16). Changing `Setting`'s cast rewrites stored live credentials: a migration over production secrets.
- **Who owns a promotion's market** (A1-13). `banners` and `flash_deals` have no market column and no derivation; giving either one is
  GCC-17's decision.
- **Payments have no storefront column**, so the backfill cannot fill one: a schema change that belongs with the D2 payment work. **2026-12-23:** built (`payment_requests.storefront_country`), and the backfill fills it.
- **A listing row per marketplace** (H2-17). One Amazon SKU in two marketplaces of one account is one row today; writing to the listing's
  marketplace needs that key changed. The platform refuses the ambiguous write, which is the safe half.
- **Tabby and Tamara adapters** (Q-09, Q-33). Listed unconfirmed; no adapter until the owner names the provider and the merchant account. **2026-12-24:** the owner chose both,
  for each country and each company by itself, and both adapters are built and ship off. What is left is each provider's contract and a trial through its test account.
- **The auction module** (B-04) is not in this repository at all — `Modules/` holds AI, Blog and TaxModule on this branch, on `main` and on
  `gcc/development` — so there is no auction product to scope.
- **Branch protection on `main`** (M3-09): `repos/{owner}/{repo}/rules/branches/main` is readable and answers **0 rules for all three
  repositories**, so no ruleset applies anywhere; the classic protection endpoint is 403 for this session's access, so a classic protection
  cannot be ruled out from here. All three repositories are **public**. Setting protection is a repository-admin action and the owner's.
- **Postal-code rules per country** (H1-02 remainder): no market has one, Saudi Arabia included, and which pattern to enforce is the owner's.

## 4. Tests deferred (what this pass did not run)

By instruction, no comprehensive CI run, no full PHPUnit suite and no full Flutter suite were run in this pass. What WAS run: each new
test file, the directory around it where that was cheap, and the CI contract tests (`tests/Unit/Ci`, 218) after every change that could
touch them. Six of the new suites were re-run on **MariaDB 10.11.14 with `DB_STRICT_TESTS=1`**, and `tests/Feature/Address` (1,277 tests)
and `tests/Feature/Marketing` (170) were run whole on SQLite.

Deferred, and in this order:

1. **A comprehensive CI run on one frozen head of `gcc/r10-integration`**, read job by job. Nothing in this pass has been through CI.
2. The money paths on a real engine: `tests/Feature/Marketing`, `tests/Feature/Storefront`, `tests/Feature/SalesChannels` and the wallet
   directories on MySQL 8 **and** MariaDB in strict mode.
3. `tests/Feature/Payments` whole on a real engine — the BNPL register change touches a file every payment screen reads.
4. The two Flutter suites, which were not run at all in this pass.

## 5. What a verification round should do first

1. Freeze `gcc/r10-integration`, dispatch ONE comprehensive CI run on that named SHA, and read it per job. Do not dispatch a second run on
   the same branch while the first is live: it cancels the first.
2. Re-read `CI_PER_HEAD.md` with its tool (`--check`, then regenerate): the table in the tree is a snapshot of 2026-12-01 09:15 UTC.
3. Prove the dormant switches one at a time on a copy, in this order: `address.other_markets_places`, `gcc.catalog.option_values.enabled`,
   `marketing.consent.ask_on_the_forms`, `gcc.sales_channels.dispatch.stamp_market`. Each is built so that off is today's behaviour, and that
   is the first thing to check for each.
4. (The steps are in `docs/gcc/E01-REHEARSAL-RUNBOOK.md`, section 3b.) Rehearse `gcc:storefront:backfill-saudi` on the authorised copy (P0-C) — dry run, then `--apply --batches=1`, then `--verify` — and read
   the journal. It must never be run against production without the owner's separate approval.
5. Take the owner's answers to the ten decisions of section 3. `OPEN_QUESTIONS.md` lists all 60 ids with their status; 59 read as open that
   day, and since 2026-12-22 the register reads the records that answer them, so take the figure from it and not from here.

## 6. Launch risks this pass did not remove

- **`main`'s own CI is not green**, and 169 of the 170 pull request heads have at least one job that is not success (`CI_PER_HEAD.md`). The
  seller app has 7 heads of 22 with no run at all and the customer app 1.
- **No staging environment exists**, so the release runbook and its rollback have never been rehearsed anywhere (M3-05, M3-06).
- **`main` is unprotected**: no required review, no required checks, no force-push protection (DR-4). **2026-12-24:** the owner keeps it so for now (his decision 11), as an open risk.
- **No market but Saudi Arabia is active**, and no switch built in this pass changes that. Activating one is the owner's.
- **The vendor-ledger `reference_id` type** is still open (`OPEN-VENDOR-LEDGER-REFERENCE-ID-TYPE.md`): the widening is prepared, tested and
  deliberately kept out of `database/migrations`.
- Every criterion in section 2 is **CODED, not MET**. 174 criteria are now in that state: code that exists and has not been proved on a real
  engine, in a real market, or against a real provider.

## 7. Where the work is

| repository | branch | head |
|---|---|---|
| `fullstackfull/lavkoo` | `gcc/r10-integration` | see `git log -1` — 759 commits ahead of `main` |
| `fullstackfull/lavkooapp` | `gcc/r10-customer-app` | `5d51a03` |
| `fullstackfull/lavkooappseller` | `gcc/r10-seller-app` | `b1c58fa` |

Nothing was merged into `main`, nothing was deployed, no production data was read or written, no market was activated, no real balance was
moved, no security or financial guard was weakened, and no history was rewritten.
