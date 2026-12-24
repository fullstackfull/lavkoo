# LAVKOO GCC: master implementation tracker

> **Correction of 2026-11-24.** The assessment below was made while every branch was an open draft. Since then all 185
> branches were merged into `main`, the 121 draft pull requests of the three repositories were closed, the unified tree
> was repaired and the whole suite runs green on it (19,346 tests; see
> `handoffs/2026-11-24-0730-the-unified-main-repaired-and-the-whole-suite-green-claude-intelligent-franklin.md`). So
> every sentence below of the form "nothing is merged", "draft PR N" or "on a branch from main" is stale: that code is
> in `main` now, and a requirement is not to be treated as missing because a card here says a draft holds it.
>
> What has NOT been re-assessed is the per-requirement gate of all 359 requirements. Re-stating those numbers without
> re-reading the code for each one would be inventing them, so the dashboard, the gate table and the percentages below
> still describe the drafts as they stood on 2026-11-23 and are marked stale rather than edited. They are corrected
> requirement by requirement as each is worked on, and the work since the merge is listed under "Work after the merge"
> at the end of this file.

As of 2026-11-23. Generated from the independent assessment of every requirement of the original multi-country plan (13 axes, A to M) against the state of GitHub, then checked by independent verifiers. It replaces any reading of the pull request list as progress: **a pull request that is open is not a requirement that is done.**

## The counted assessment of 2026-11-24 (read this before the dashboard below)

Every number below was written while each branch was an open draft. The branches are all in `main` now, and the plan has been **counted
again** from the per-requirement records: `docs/gcc/audits/2026-11-24-post-merge-assessment/README.md`.

| | |
|---|---:|
| requirements | 359 |
| acceptance criteria | 1,753 |
| met (implemented, with a named test) | 938 — 54% |
| coded (implemented, not proven) | 372 — 21% |
| missing | 443 — 25% |
| **development progress** (met + coded) | **75%** |
| **proven progress** (met) | **54%** |
| requirements proven end to end | 59 |
| requirements with every criterion addressed but something unproven | 76 |
| partially implemented | 211 |
| not started | 13 |
| waiting on an owner decision | 260 |
| waiting on a review (finance, security, legal, Arabic) | 267 |
| **launch-ready** (all criteria met, no open decision, no outstanding review) | **17 of 359 — 5%** |

Every figure in this table is printed by `php docs/gcc/audits/2026-11-24-post-merge-assessment/count.php`, which reads the tracker files and
nothing else. Run it to check them; run it to update them.

Development progress and launch readiness are different numbers and the gap is not code: 260 requirements wait on a decision and 267 on a
review, and **G0 is open**, which the charter puts before any release. The audit says how each number is counted, where the evidence of each
met or coded criterion was read (213 after the merge, 609 on a head that no longer exists, 464 naming no source), that all 114 test files
they cite exist, and that they run in `main`'s own green CI.

## 1. Read this first

- **Nothing here is merged, deployed or verified in production.** All 134 draft pull requests of `lavkoo`, 20 of `lavkooapp` and 17 of `lavkooappseller` are open; `main` has none of the GCC work. The live server is described by the release documents as running an older baseline (`698aa1e`), which no document proves from outside. No state in this document claims production.
- **A percentage is shown only where it is computed from acceptance criteria that a test could assert** (formulas in section 4). Code completion and release readiness are two different numbers and are never mixed: code can be 90% complete and still 0% released.
- **MET means a named test or CI job on a named head passed.** A limited unit test, a pull request body or a green job that does not cover the behaviour is not proof; the verifiers refuted such claims and the corrections are applied.
- The exposed keys and credentials stay in the register of unremediated risks (`DEFERRED_RISKS.md`, DR-1 and DR-2). Deferring their rotation does not close them.
- Every one of the 19 units was read by an independent verifier that tried to refute its states, tests and evidence; the corrections are applied or shown on the card. Work done after the assessors read the trees (new pull requests, CI results) is added as "Update after the assessment" on the cards it touches.

## 2. Dashboard by axis

**Stale as of 2026-11-24** (see the correction at the top): computed while nothing was merged. The two code figures are
still a fair reading of what code existed; the release-readiness column is not, because it scores travel along the
gates and the whole set has since passed the MERGED gate.

| Axis | Requirements | Criteria | MET | CODED | MISSING | Code completion | Proven by tests | Release readiness | Verified |
|---|---:|---:|---:|---:|---:|---:|---:|---:|---|
| [A. Six-country base and customer identity](tracker/axis-a-six-country-base-and-customer-identity.md) | 37 | 173 | 93 | 25 | 55 | 68% | 54% | 9% | all |
| [B. Catalogue and products](tracker/axis-b-catalogue-and-products.md) | 18 | 91 | 46 | 30 | 15 | 84% | 51% | 0% | all |
| [C. Inventory and fulfillment](tracker/axis-c-inventory-and-fulfillment.md) | 18 | 94 | 66 | 9 | 19 | 80% | 70% | 30% | all |
| [D. Orders, checkout and payments](tracker/axis-d-orders-checkout-and-payments.md) | 37 | 179 | 101 | 34 | 44 | 75% | 56% | 8% | all |
| [E. Wallets, loyalty and financial records](tracker/axis-e-wallets-loyalty-and-financial-records.md) | 18 | 88 | 42 | 7 | 39 | 56% | 48% | 7% | all |
| [F. Themes and brand](tracker/axis-f-themes-and-brand.md) | 16 | 77 | 42 | 13 | 22 | 71% | 55% | 4% | all |
| [G. Admin panel and staff permissions](tracker/axis-g-admin-panel-and-staff-permissions.md) | 20 | 102 | 59 | 13 | 30 | 71% | 58% | 15% | all |
| [H. Shipping and integrations](tracker/axis-h-shipping-and-integrations.md) | 34 | 157 | 79 | 13 | 65 | 59% | 50% | 16% | all |
| [I. Marketing, policies and operations](tracker/axis-i-marketing-policies-and-operations.md) | 37 | 185 | 87 | 46 | 52 | 72% | 47% | 3% | all |
| [J. Flutter customer app](tracker/axis-j-flutter-customer-app.md) | 20 | 98 | 49 | 30 | 19 | 81% | 50% | 5% | all |
| [K. Flutter seller app](tracker/axis-k-flutter-seller-app.md) | 23 | 104 | 48 | 25 | 31 | 70% | 46% | 3% | all |
| [L. GCC-20 Super Admin](tracker/axis-l-gcc-20-super-admin.md) | 18 | 94 | 49 | 14 | 31 | 67% | 52% | 7% | all |
| [M. Security, tests and deployment](tracker/axis-m-security-tests-and-deployment.md) | 63 | 311 | 106 | 118 | 87 | 72% | 34% | 3% | all |
| **All axes (pooled)** | **359** | **1753** | **867** | **377** | **509** | **71%** | **49%** | **8%** | |

The pooled row counts every criterion once; it is not weighted by importance or effort and is not a forecast. The two code figures are not release figures: with nothing merged, release readiness can only come from drafts and integration branches that have been tested.

### Requirements by gate

| Gate | Requirements |
|---|---:|
| NOT STARTED | 37 |
| IN PROGRESS | 252 |
| IMPLEMENTED IN DRAFT | 37 |
| INTEGRATED AND TESTED | 15 |
| READY FOR OWNER REVIEW | 0 |
| MERGED | 18 |
| DEPLOYED AND VERIFIED | 0 |

## 3. The three functional gaps that block a complete multi-country LAVKOO

Chosen from the table of requirements, not from the pull request list: each one is named by a completion criterion of the owner's directive, is mostly MISSING in the criteria, and has other requirements waiting on it. Numbers are read from this tracker.

### Gap 1. The money of a storefront is not yet end to end

- **Blocks:** orders with the right currency; prices that are the same in the app and on the web; wallets, coupons, shipping and tax that agree with the order.
- **Where it stands:** GCC-05 (draft PR 87, slices 1 to 4 and most of slice 5, off by default) makes a non-default storefront single-currency in its own currency with the right decimals, records the storefront and currency on the order, refuses a gateway that cannot take that currency, makes the admin product screens work in the product's country, gives the storefront its own minimum order and free-delivery threshold (never the platform's riyal figure), prices its shipping from the product alone, lets the panel edit of an order read all of these in the order's money, and gives a coupon its storefront (stored, narrowed on every customer finder, and typed in the storefront's currency through the admin routes). Still reading the platform's one currency: the admin coupon form, list and export, coupon budgets, the tax snapshot, refunds in the original currency, channel prices, invoices, e-mails and exports, and both apps' other formatters (the customer app has the price formatter and the currency it sends, lavkooapp #8 and #9).
- **Measured:** 20 requirements (2 not started), 100 criteria of which 38 MISSING (38%) as the assessors read it; slices 3 and 4 of PR 87 came after and are in the cards as updates. Requirements: B-02, B-03, D1-05, D1-06, D1-07, D1-10, D2-05, D2-10, E-16, H1-08, H1-09, H1-14, H2-08, I1-12, I1-14, J-05, K-10, L-08, M2-07, C-15.
- **First executable step:** Step 9 of the GCC-05 slice 5 plan on PR 87: the country select and currency labels on the admin coupon form, and the coupon list, quick view and export in the coupon's own money; then the readiness lines (step 10) and the tax and refund snapshot.

### Gap 2. Wallet and loyalty are one global balance

- **Blocks:** wallets and loyalty isolated per market; a customer app purchase paid from a wallet in the right currency.
- **Where it stands:** A customer has one wallet balance and one loyalty balance on the user row and one ledger without a market, currency or selling company. The writers are now safe (row lock, overdraft floor, atomic checkout, whole-cent debit: drafts PR 9 to 12, 34 to 36) and a read-only reconciliation of the balances against the ledgers now exists (draft PR 88, wallet:reconcile, classes A to F), but nothing separates balances by market and nothing migrates the Saudi balances into per-market accounts.
- **Measured:** 13 requirements (2 not started), 65 criteria of which 36 MISSING (55%). Requirements: E-01, E-02, E-03, E-04, E-05, E-06, E-07, E-08, E-13, E-14, E-15, J-09, M2-05.
- **First executable step:** The expand-only per-market account tables behind a switch, the ledger attribution columns (E-05), and a Saudi backfill command that refuses to run unless wallet:reconcile shows zero unexplained on a restored copy.

### Gap 3. There is no selling company (legal entity) dimension

- **Blocks:** orders with the right legal company; reports and money by company; per-company gateway accounts and accounting.
- **Where it stands:** The platform keys data by storefront country, shop and seller. A registry of selling companies (one for each country, empty until the owner supplies them) and an order stamp now exist in a draft (PR 90, behind GCC_LEGAL_ENTITIES), so an order can name its company and keep a frozen copy of its identity, and the three invoices print that company instead of the shop's settings. Still missing: the invoice currency and a number for each company, a company on the payment row, gateway accounts, ledger and settlement by company, an Odoo company per entity, staff scope by company, and the Super Admin money view grouped by company. The owner has not decided the entities (open question Q-11).
- **Measured:** 15 requirements (4 not started), 68 criteria of which 22 MISSING (32%). Requirements: D1-03, D1-04, D2-07, D2-08, D2-09, D2-16, E-17, F-14, G-12, H2-06, H2-10, H2-11, L-08, A2-09, A2-13.
- **First executable step:** The owner's rule for the invoice number of each company and the series on top of the registered key, then the company on the payment request and the accounts that follow it (D2, E, H2); the entities themselves are an owner decision.

Next in line (not in the top three because they depend on these, or are optional until the owner opens them):

- **Seller markets and the seller app:** sellers and seller staff have no market or entity scope (B-09, K-03, K-04, K-09, K-17); seller products are all Saudi today.
- **Per-storefront themes and brand:** a theme of its own for each storefront, its publish, schedule, preview and caches are built in drafts (PR 107 and 112, off by default); what is not started is the shared design identity with a brand override for each storefront (F-12.2, F-12.3, F-13), the copy of a theme between storefronts (F-11.2, F-11.3) and the banner rows of a draft (F-02.2).
- **Shipping eligibility and carriers:** the cross-border engine, carrier route declarations and regulated-goods refusal (H1-01 to H1-09, M2-09) are not started; cross-border stays off by default.
- **Notifications and consent per store:** sender accounts, templates, audiences and consent per store (I1-01 to I1-09, A2-13).

## 4. Formulas and definitions

- **Requirement:** one independently verifiable obligation of the plan, with a stable id (`<unit>-<number>`); `V` in the number marks one the verifier added because the assessor omitted it (counted as one placeholder criterion until its real criteria are written).
- **Acceptance criterion:** one observable behaviour a test could assert. States: `MET` (a named test or CI job on a named head passed and covers it), `CODED` (the code exists and no passing test is cited), `MISSING`.
- **Code completion** = (MET + CODED) / all criteria. **Proven by tests** = MET / all criteria. Both use the same denominator, so the gap between them is exactly the untested code.
- **Release readiness** = sum of gate points / (5 x requirements). Gate points: NOT STARTED and IN PROGRESS 0, IMPLEMENTED IN DRAFT 1, INTEGRATED AND TESTED 2, READY FOR OWNER REVIEW 3, MERGED 4, DEPLOYED AND VERIFIED 5. It measures travel along the gates, not quality.
- **States:** NOT STARTED (no code on any branch); IN PROGRESS (some code, at least one criterion MISSING); IMPLEMENTED IN DRAFT (all criteria coded in a draft pull request, not yet in a tested integration); INTEGRATED AND TESTED (inside an integration tree whose CI is green on the engines that matter); READY FOR OWNER REVIEW (nothing known open, evidence listed); MERGED; DEPLOYED AND VERIFIED.
- **Evidence:** every card carries evidence triples (repository, ref, file, text) that a script checked mechanically against the git objects: 359 requirements, 0 failures.

## 5. Blockers and decisions that are the owner's

276 requirements name at least one open owner decision; they are listed on the card of each requirement under "Open owner decisions" and by axis in [`tracker/owner-decisions.md`](tracker/owner-decisions.md). The reviews that gate a merge or a release are: finance review of the wallet and rounding rules, an independent security review of the platform admin (GCC-20), a native Arabic reader for every new `sa` string, a legal review before any compliance claim, and the owner's choice of legal entities and gateway accounts per country.

## 6. Next coding queue

Executable on an isolated branch without production access, ordered by the priority classes of the owner's directive (P0 security and release, P1 core six-country functions, P2 admin, themes, marketing, integrations, shipping, P3 apps and GCC-20, P4 end to end and release readiness) and then by the number of MISSING criteria. The first 25 are shown; the full text of every task is in item 10 of its card. Several tasks written by the assessors are stale after today's work (the card then carries an "Update after the assessment" and the task of today).

| Priority | Id | State | Missing | Requirement | Next coding task |
|---|---|---|---:|---|---|
| P0 | [M1-16](tracker/axis-m-security-tests-and-deployment.md) | IN PROGRESS | 4 | Protection of main and CI cost and reliability | All of the earlier list has landed: main is green, `.github/CODEOWNERS` and `docs/gcc/BRANCH_PROTECTION.md` are in the tree with a rule that can be applied and is guarded, the documentation-only filter is `scripts/ci/documentation-o (2026-12-22: the rule is approved, decision 40, and is applied in three steps, not before pull request 233 is merged)
| P0 | [M1-V1](tracker/axis-m-security-tests-and-deployment.md) | IN PROGRESS | 4 | Every P0 finding of the Discovery-02 security triage (23 explicit P0 plus 4 conditional P0 | See the criteria: the unmet ones name the file and the line that has to change. |
| P0 | [M1-13](tracker/axis-m-security-tests-and-deployment.md) | IN PROGRESS | 3 | Review and approval gates: finance, security of GCC-20, native Arabic reader | None: the code half is finished. `docs/gcc/REVIEW_GATES.md` names R1 to R6 and links a pack for each, `.github/CODEOWNERS` is in the tree, the Arabic reader's list is generated and enforced by a CI job, and the rule a person applies
| P0 | [M1-14](tracker/axis-m-security-tests-and-deployment.md) | IN PROGRESS | 3 | Staging environment with fake data for six countries | Branch gcc/staging-fake-data: add database/seeders/GccStagingSeeder (six storefronts, invented sellers, customers, products per country, orders, wallets, reusing the test world builders), a guard that refuses to seed unless APP_EN |
| P0 | [M1-01](tracker/axis-m-security-tests-and-deployment.md) | IN PROGRESS | 2 | Branch and PR ledger, CI read-only, truthful production claims | On claude/exciting-shannon-4mh2ok: commit docs/gcc/PR_LEDGER.md generated by a read-only script from the PR index and CI table (99 PRs), replace the stale STATUS.md section, and add a script that compares the ledger heads with git |
| P0 | [M1-V2](tracker/axis-m-security-tests-and-deployment.md) | IN PROGRESS | 2 | A secret and personal-data scan gates every repository's pull requests: the triage's urgen | See the criteria: the unmet ones name the file and the line that has to change. |
| P0 | [M1-03](tracker/axis-m-security-tests-and-deployment.md) | IN PROGRESS | 0 | Combined integration of the security set and the GCC chain, tested on three engines | Read the CI of run 288 (all-integration-ci, 515d5bfa) per job; fix any red job on the integration branch only, or on the pull request that owns the defect; add the result to docs/gcc/audits/2026-11-18-all-in-one-integration/README |
| P0 | [M1-07](tracker/axis-m-security-tests-and-deployment.md) | IN PROGRESS | 1 | Ownership, payment-identity and withdraw fixes that have no release path (PRs 7, 16, 20-23 | Read the CI of the all-in-one run 288; then decide with the owner which of these fixes join the staged hotfix as net changes (the method of the hotfix plan) and which wait for the merge of the main-based set. |
| P0 | [M1-09](tracker/axis-m-security-tests-and-deployment.md) | IN PROGRESS | 1 | Stage 4: uploads and files cannot store or serve code or other people's files | Add flag-guarded calls to the authenticated digital-file routes in both Flutter apps (unit tests with hand-written server answers) so DIGITAL_FILES_PRIVATE can be turned on; on PR 63 add a read-only command that counts stored scri |
| P0 | [M1-11](tracker/axis-m-security-tests-and-deployment.md) | IN PROGRESS | 1 | Deployment tooling: overlay build, drift check, apply, backup and rollback, and its CI job | Add a by-hand set to scripts/deploy: a manifest of files outside the six directories with baseline and new checksums, verify (CLEAN or DRIFTED), apply with backups and rollback, tested in tests/Unit/Deploy/OverlayDeploymentTest; k |
| P0 | [M1-15](tracker/axis-m-security-tests-and-deployment.md) | IN PROGRESS | 1 | Register of deferred risks: open, not remediated | None: the register is linked from `docs/gcc/README.md` and `STATUS.md`, each row says who decided it and when, and `DeferredRiskRegisterIsReachableTest` holds it to the closure map. |
| P0 | [M1-17](tracker/axis-m-security-tests-and-deployment.md) | IN PROGRESS | 0 | Saudi behaviour is unchanged while the GCC switches are off | Once the combined tree exists: run it with every switch off and add a Saudi golden-master pack (home, product list, cart, checkout, payment callback, order status, wallet) pinned byte for byte on SQLite, MySQL 8 and MariaDB; leave |
| P0 | [M1-18](tracker/axis-m-security-tests-and-deployment.md) | IN PROGRESS | 1 | Engineering safety rules: classify, preserve, extend, isolate, verify; no direct SQL; no w | For each GCC switch (storefronts, country-scoped codes, staff scopes, platform admin) write down what turning it off after use does, add tests that turn it off with two countries' data present and assert no cross-country exposure  |
| P1 | [E-07](tracker/axis-e-wallets-loyalty-and-financial-records.md) | CODED | 0 | Saudi balances migrated into per-market accounts without loss | Merged to main at d55b4646. Remaining is not code: a rehearsal of the backfill on a disposable copy, and the owner's approval to run it on real data. The per-market read switch is E-01's. |
| P1 | [E-13](tracker/axis-e-wallets-loyalty-and-financial-records.md) | CODED | 1 | Refunds, return amounts and cancellations paid to the wallet | Merged to main at 287ae061. Remaining is one owner decision (E04-F10): whether an admin-cancelled non-POS wallet-paid order should refund itself automatically. |
| P1 | [C-15](tracker/axis-c-inventory-and-fulfillment.md) | IN PROGRESS | 4 | Country defaults of the fulfillment config and adapters (SAR and Saudi assumptions) | The characterization is done (12.345 is rounded to 12.35, not held). The fix waits on the owner's answer about which currency a provider is paid in for a non-Saudi order, then it is the allocator in the currency's smallest unit, the four decimal(14,2) columns, and the stamp taken from the order |
| P1 | [D2-03](tracker/axis-d-orders-checkout-and-payments.md) | NOT STARTED | 4 | Tabby and Tamara reviewed; BNPL gateways only after owner approval and provider confirmati | After D2-05: list Tabby and Tamara in the gateway capability registry with confirmed=false for all six markets, and test that an unconfirmed gateway is never listed or accepted; build no adapter until Q-09 is answered. (Answered on 2026-12-24: both adapters are built and ship off.) |
| P1 | [E-14](tracker/axis-e-wallets-loyalty-and-financial-records.md) | IN PROGRESS | 4 | Loyalty redeem and earn: atomic conversion, one formula, one rule | Branch on PR 10: add one canonical points-to-USD helper (LF-1) used by CustomerManager, CustomerTrait and the web preview, one earn-rule service for admin, vendor, seller API and delivery-man deliveries, and a refund_order floor p |
| P1 | [E-15](tracker/axis-e-wallets-loyalty-and-financial-records.md) | IN PROGRESS | 4 | Referral rewards: once, to the referrer, one amount | On a branch from main merge PR 29 with PR 55 (both change OrderManager.php) and run the Referral, Address and Concurrency groups; once D15, D16 and D19 are decided, implement them with one test per path; credit through the market  |
| P1 | [A1-02](tracker/axis-a-six-country-base-and-customer-identity.md) | IN PROGRESS | 0 | Each market opens and closes on its own, with a safe way to switch one off | Make a market the lifecycle has opened reachable without a deploy, keeping StorefrontResolver a container-free value object. The flag-off question is settled (owner, 2026-11-24): legacy mode wins, the flag is not a kill switch, and gcc:storefront:safety plus a refusal on the actions that open a market keep anyone from operating in that state |
| P1 | [A1-03](tracker/axis-a-six-country-base-and-customer-identity.md) | CODED | 1 | Default storefront (GCC-19): Saudi Arabia first, changeable by the admin | The apps: make the customer and seller apps read default_country from GET /api/v1/storefronts instead of their own constant. Then, after the security review, a panel field calling the same service as gcc:storefront:default |
| P1 | [A1-05](tracker/axis-a-six-country-base-and-customer-identity.md) | CODED | 0 | Website paths /sa /ae /kw /qa /bh /om serve their market | On gcc/development behind GCC_STOREFRONT_PATHS (off); all four criteria met, and the absolute-link scan is done and clean. The market switcher belongs to A1-06 |
| P1 | [A1-06](tracker/axis-a-six-country-base-and-customer-identity.md) | CODED | 1 | Manual store choice outranks IP and is kept | On gcc/development: the website's choice is kept in the session, written only by POST /storefront, and the control is a dropdown in the top bar beside the currency and language pickers. Remaining: the seller APIs honouring the market the seller app chose, which is A1-11 |
| P1 | [A1-14](tracker/axis-a-six-country-base-and-customer-identity.md) | IN PROGRESS | 0 | Jobs, queue payloads, scheduled tasks and CLI: context carried, never leaked | Every acceptance criterion met on `gcc/development` (a job carries its market in its payload, a queued listener in its dispatcher middleware, two countries in one worker do not share one, and each market has a queue that `queue:work --queue=` works and `queue:pause` stops). Remaining: a per-market scheduled task, when a task is found that needs one (every other queued job is deliberately unbound, each for a recorded reason) |
| P1 | [A1-17](tracker/axis-a-six-country-base-and-customer-identity.md) | IN PROGRESS | 3 | Notifications are market-scoped (push topics, queued mail) | After the owner decides one topic or one per market: on #64 add a storefront suffix to the topic the backend sends to while the flag is on (sixvalley stays for SA), and in lavkooapp#7's branch subscribe to the topic of the chosen  |

## 7. Index of all requirements

`M/C/X` is the count of MET, CODED and MISSING criteria.

### A. Six-country base and customer identity

| Id | State | M/C/X | Requirement |
|---|---|---|---|
| [A1-01](tracker/axis-a-six-country-base-and-customer-identity.md) | INTEGRATED AND TESTED | 4/0/0 | Six GCC markets in one registry (SA, AE, KW, QA, BH, OM) |
| [A1-02](tracker/axis-a-six-country-base-and-customer-identity.md) | IN PROGRESS | 5/1/0 | Each market opens and closes on its own, with a safe way to switch one off |
| [A1-03](tracker/axis-a-six-country-base-and-customer-identity.md) | CODED | 3/1/1 | Default storefront (GCC-19): Saudi Arabia first, changeable by the admin |
| [A1-04](tracker/axis-a-six-country-base-and-customer-identity.md) | INTEGRATED AND TESTED | 4/0/0 | One resolver chooses the storefront; flag off resolves every request to the default country, and the catalogue is not na |
| [A1-05](tracker/axis-a-six-country-base-and-customer-identity.md) | CODED | 4/0/0 | Website paths /sa /ae /kw /qa /bh /om serve their market |
| [A1-06](tracker/axis-a-six-country-base-and-customer-identity.md) | CODED | 5/0/1 | Manual store choice outranks IP and is kept |
| [A1-07](tracker/axis-a-six-country-base-and-customer-identity.md) | INTEGRATED AND TESTED | 3/0/0 | A visitor for an inactive market sees the default store |
| [A1-08](tracker/axis-a-six-country-base-and-customer-identity.md) | IMPLEMENTED IN DRAFT | 5/0/0 | Old Saudi URLs and API contracts keep working unchanged |
| [A1-09](tracker/axis-a-six-country-base-and-customer-identity.md) | IN PROGRESS | 1/2/2 | Nine concepts kept apart; shop_id and seller_id are never a storefront key |
| [A1-10](tracker/axis-a-six-country-base-and-customer-identity.md) | IN PROGRESS | 3/1/2 | Data-ownership model: an owner scope for every table, no blanket country_id |
| [A1-11](tracker/axis-a-six-country-base-and-customer-identity.md) | IN PROGRESS | 4/1/1 | Store context in HTTP: web, API v1, panels, seller APIs, headers |
| [A1-12](tracker/axis-a-six-country-base-and-customer-identity.md) | IN PROGRESS | 2/0/2 | Sessions, cookies and sign-in carry no storefront by accident |
| [A1-13](tracker/axis-a-six-country-base-and-customer-identity.md) | IN PROGRESS | 4/0/2 | Checkout, payment callbacks and webhooks finish in the storefront they started in |
| [A1-14](tracker/axis-a-six-country-base-and-customer-identity.md) | IN PROGRESS | 6/0/0 | Jobs, queue payloads, scheduled tasks and CLI: context carried, never leaked |
| [A1-15](tracker/axis-a-six-country-base-and-customer-identity.md) | CODED | 4/1/0 | Cache keys that are not theme caches are market-scoped |
| [A1-16](tracker/axis-a-six-country-base-and-customer-identity.md) | IMPLEMENTED IN DRAFT | 4/0/0 | App-local caches in the Flutter apps are market-scoped |
| [A1-17](tracker/axis-a-six-country-base-and-customer-identity.md) | IN PROGRESS | 2/0/3 | Notifications are market-scoped (push topics, queued mail) |
| [A1-18](tracker/axis-a-six-country-base-and-customer-identity.md) | IN PROGRESS | 4/0/1 | Inventory is market-scoped: no shared stock between countries |
| [A1-V1](tracker/axis-a-six-country-base-and-customer-identity.md) | IN PROGRESS | 0/3/1 | One platform: one website, one customer Flutter app and one central control panel serve all six mark... |
| [A1-V2](tracker/axis-a-six-country-base-and-customer-identity.md) | NOT STARTED | 0/1/3 | SEO surfaces (canonical URL, hreflang, sitemap, robots, SEO redirects) are market-scoped. |
| [A2-01](tracker/axis-a-six-country-base-and-customer-identity.md) | IN PROGRESS | 2/1/2 | One customer record serves all six markets |
| [A2-02](tracker/axis-a-six-country-base-and-customer-identity.md) | IMPLEMENTED IN DRAFT | 2/2/0 | One login on the website and in the app |
| [A2-03](tracker/axis-a-six-country-base-and-customer-identity.md) | INTEGRATED AND TESTED | 5/0/0 | Code sign-in and password reset act only for the phone or account that proved itself |
| [A2-04](tracker/axis-a-six-country-base-and-customer-identity.md) | IN PROGRESS | 2/1/2 | Social login (OAuth) cannot confirm, detach or take over an account without provider proof |
| [A2-05](tracker/axis-a-six-country-base-and-customer-identity.md) | IN PROGRESS | 1/2/2 | One-time codes are random, expire, are rate-limited and are not logged |
| [A2-06](tracker/axis-a-six-country-base-and-customer-identity.md) | IN PROGRESS | 2/0/3 | Phone and e-mail identity matching across the six markets |
| [A2-07](tracker/axis-a-six-country-base-and-customer-identity.md) | IN PROGRESS | 4/0/1 | Request identity and order ownership come only from the authenticated principal |
| [A2-08](tracker/axis-a-six-country-base-and-customer-identity.md) | IMPLEMENTED IN DRAFT | 5/0/0 | An independent cart for each storefront |
| [A2-09](tracker/axis-a-six-country-base-and-customer-identity.md) | IN PROGRESS | 4/0/0 | Orders stay separate by storefront and selling company |
| [A2-10](tracker/axis-a-six-country-base-and-customer-identity.md) | IN PROGRESS | 1/2/2 | Order history across markets for the same customer |
| [A2-11](tracker/axis-a-six-country-base-and-customer-identity.md) | MERGED | 3/0/0 | Saved addresses belong to the account, and an order keeps an immutable copy |
| [A2-12](tracker/axis-a-six-country-base-and-customer-identity.md) | IN PROGRESS | 1/0/2 | Address eligibility checked per storefront |
| [A2-13](tracker/axis-a-six-country-base-and-customer-identity.md) | NOT STARTED | 0/3/1 | Marketing consents scoped by storefront, company and channel |
| [A2-14](tracker/axis-a-six-country-base-and-customer-identity.md) | IMPLEMENTED IN DRAFT | 4/0/0 | Existing accounts, ids and history are preserved |
| [A2-15](tracker/axis-a-six-country-base-and-customer-identity.md) | IN PROGRESS | 3/0/2 | Privacy of customer data: logs, payloads, retention and deletion |
| [A2-V1](tracker/axis-a-six-country-base-and-customer-identity.md) | IN PROGRESS | 2/0/2 | A local admin or employee of one market cannot see the customer's transactions of other markets with... |
| [A2-V2](tracker/axis-a-six-country-base-and-customer-identity.md) | IN PROGRESS | 0/3/1 | Policy consents are stored in the right scope: the explicit acceptance of a legal text is recorded a... |

### B. Catalogue and products

| Id | State | M/C/X | Requirement |
|---|---|---|---|
| [B-01](tracker/axis-b-catalogue-and-products.md) | IN PROGRESS | 4/0/2 | Country-owned products: each product row belongs to one country and a storefront shows only its own |
| [B-02](tracker/axis-b-catalogue-and-products.md) | IN PROGRESS | 2/1/1 | Independent local prices: each store prices its own copy, with no conversion or sync between countries |
| [B-03](tracker/axis-b-catalogue-and-products.md) | IN PROGRESS | 2/2/1 | Local price and availability display: a storefront shows its own market currency, decimals and stock |
| [B-04](tracker/axis-b-catalogue-and-products.md) | IN PROGRESS | 6/0/0 | SKU and barcode unique inside a country: form gates, seller APIs and importers (GCC-14b) |
| [B-05](tracker/axis-b-catalogue-and-products.md) | IN PROGRESS | 4/2/0 | SKU and barcode lookups are country-aware: POS scan, channel matcher, routing rules, provider pickers |
| [B-06](tracker/axis-b-catalogue-and-products.md) | IN PROGRESS | 2/2/0 | Variants: variant SKU, price and stock follow the product's country |
| [B-07](tracker/axis-b-catalogue-and-products.md) | IN PROGRESS | 1/4/1 | Deliberate cross-country product creation: explicit admin copy, no shared stock or price sync, nothing created automatic |
| [B-08](tracker/axis-b-catalogue-and-products.md) | IN PROGRESS | 5/0/1 | Admin product tools: choose, show and filter a product's country; staff limited to their countries (GCC-14a, 14c slice 1 |
| [B-09](tracker/axis-b-catalogue-and-products.md) | IN PROGRESS | 1/1/2 | Seller and vendor products belong to a market (seller markets) |
| [B-10](tracker/axis-b-catalogue-and-products.md) | IN PROGRESS | 1/2/1 | One central category tree for all countries: no parallel tree, depth examined |
| [B-11](tracker/axis-b-catalogue-and-products.md) | IN PROGRESS | 2/2/0 | Central brands: one brand table for all countries |
| [B-12](tracker/axis-b-catalogue-and-products.md) | IN PROGRESS | 0/2/2 | Reusable base attributes plus local attributes per country or store |
| [B-13](tracker/axis-b-catalogue-and-products.md) | NOT STARTED | 4/1/0 | Show or hide a category or brand per store without deleting its central origin |
| [B-14](tracker/axis-b-catalogue-and-products.md) | IN PROGRESS | 4/2/0 | Search and filters follow the storefront |
| [B-15](tracker/axis-b-catalogue-and-products.md) | IN PROGRESS | 5/0/0 | Banners per store |
| [B-16](tracker/axis-b-catalogue-and-products.md) | IN PROGRESS | 3/2/1 | Campaigns, deals and coupon display per store |
| [B-17](tracker/axis-b-catalogue-and-products.md) | NOT STARTED | 0/5/0 | SEO, canonical and hreflang per storefront: meta, structured data, sitemap |
| [B-18](tracker/axis-b-catalogue-and-products.md) | IN PROGRESS | 0/2/3 | Old product URLs, redirects, app links and deep links keep working next to the country paths |

### C. Inventory and fulfillment

| Id | State | M/C/X | Requirement |
|---|---|---|---|
| [C-01](tracker/axis-c-inventory-and-fulfillment.md) | IN PROGRESS | 3/1/1 | One fulfillment provider per product in a country storefront |
| [C-02](tracker/axis-c-inventory-and-fulfillment.md) | MERGED | 6/0/0 | No automatic fallback between fulfillment providers |
| [C-03](tracker/axis-c-inventory-and-fulfillment.md) | IN PROGRESS | 3/0/3 | Every product and listing tied to an explicit, visible source |
| [C-04](tracker/axis-c-inventory-and-fulfillment.md) | IN PROGRESS | 4/0/2 | Historical execution source frozen on order lines |
| [C-05](tracker/axis-c-inventory-and-fulfillment.md) | IN PROGRESS | 2/1/3 | Stock ownership per storefront and country, separate from seller_id |
| [C-06](tracker/axis-c-inventory-and-fulfillment.md) | MERGED | 5/0/0 | Inventory Locations and provider Inventory Sync retained and reused |
| [C-07](tracker/axis-c-inventory-and-fulfillment.md) | MERGED | 5/0/0 | Inventory Pools and Stock Safety Buffers retained |
| [C-08](tracker/axis-c-inventory-and-fulfillment.md) | MERGED | 5/0/0 | Reservations with idempotent holds retained |
| [C-09](tracker/axis-c-inventory-and-fulfillment.md) | MERGED | 5/0/0 | Transactional outbox for stock changes retained |
| [C-10](tracker/axis-c-inventory-and-fulfillment.md) | MERGED | 6/0/0 | Fulfillment adapters, provider preflight and kill switches retained |
| [C-11](tracker/axis-c-inventory-and-fulfillment.md) | IN PROGRESS | 5/1/0 | Idempotency, concurrency and oversell protection of stock writers |
| [C-12](tracker/axis-c-inventory-and-fulfillment.md) | IN PROGRESS | 2/0/3 | Room for country-specific fulfillment providers (UAE, Kuwait, Bahrain, Qatar, Oman) |
| [C-13](tracker/axis-c-inventory-and-fulfillment.md) | IMPLEMENTED IN DRAFT | 2/1/0 | No second inventory engine: country separation on the existing row |
| [C-14](tracker/axis-c-inventory-and-fulfillment.md) | IN PROGRESS | 5/0/1 | Fulfillment provider kept separate from sales channel; one source feeds every marketplace |
| [C-15](tracker/axis-c-inventory-and-fulfillment.md) | IN PROGRESS | 0/0/4 | Country defaults of the fulfillment config and adapters (SAR and Saudi assumptions) |
| [C-16](tracker/axis-c-inventory-and-fulfillment.md) | IN PROGRESS | 3/2/1 | Cross-country overlap, oversell and duplicate-reservation protection |
| [C-17](tracker/axis-c-inventory-and-fulfillment.md) | IN PROGRESS | 0/3/1 | Axis E map: the inventory and fulfillment flow and where countries can overlap |
| [C-18](tracker/axis-c-inventory-and-fulfillment.md) | INTEGRATED AND TESTED | 5/0/0 | Torod Point and M5AZN integrations preserved for the Saudi store |

### D. Orders, checkout and payments

| Id | State | M/C/X | Requirement |
|---|---|---|---|
| [D1-01](tracker/axis-d-orders-checkout-and-payments.md) | IN PROGRESS | 3/1/1 | One storefront per checkout and per order |
| [D1-02](tracker/axis-d-orders-checkout-and-payments.md) | IN PROGRESS | 4/1/0 | No cart or checkout mixing countries or selling companies |
| [D1-03](tracker/axis-d-orders-checkout-and-payments.md) | IN PROGRESS | 4/0/2 | One selling company (legal entity) per order, with frozen identity |
| [D1-04](tracker/axis-d-orders-checkout-and-payments.md) | IN PROGRESS | 2/1/0 | Country, storefront, legal entity, seller and shop kept as separate keys |
| [D1-05](tracker/axis-d-orders-checkout-and-payments.md) | IN PROGRESS | 3/2/0 | Local independent pricing at checkout, frozen on the order lines |
| [D1-06](tracker/axis-d-orders-checkout-and-payments.md) | IN PROGRESS | 0/2/3 | Order currency snapshot on orders, lines and money rows |
| [D1-07](tracker/axis-d-orders-checkout-and-payments.md) | IN PROGRESS | 7/0/1 | Order tax snapshot by country and selling company |
| [D1-08](tracker/axis-d-orders-checkout-and-payments.md) | MERGED | 3/1/0 | Address snapshot on every order |
| [D1-09](tracker/axis-d-orders-checkout-and-payments.md) | MERGED | 3/1/0 | Fulfillment source frozen on each order line |
| [D1-10](tracker/axis-d-orders-checkout-and-payments.md) | IN PROGRESS | 1/5/1 | Historical refunds in the original currency and merchant account |
| [D1-11](tracker/axis-d-orders-checkout-and-payments.md) | IMPLEMENTED IN DRAFT | 2/2/0 | Operations on placed orders survive store state and run once |
| [D1-12](tracker/axis-d-orders-checkout-and-payments.md) | IN PROGRESS | 4/0/1 | Multi-vendor and sub-order behaviour kept inside one storefront and company |
| [D1-13](tracker/axis-d-orders-checkout-and-payments.md) | IN PROGRESS | 3/2/1 | Checkout and order concurrency: stock locks and order numbers |
| [D1-14](tracker/axis-d-orders-checkout-and-payments.md) | IN PROGRESS | 2/0/3 | Order creation is idempotent |
| [D1-15](tracker/axis-d-orders-checkout-and-payments.md) | IN PROGRESS | 5/0/1 | Checkout and order operations act only for their owner |
| [D1-16](tracker/axis-d-orders-checkout-and-payments.md) | IN PROGRESS | 3/1/2 | Sale refusal for a storefront that may not sell yet |
| [D1-17](tracker/axis-d-orders-checkout-and-payments.md) | IN PROGRESS | 3/0/2 | Purchase depends on delivery-address eligibility, not on the visitor's country |
| [D2-01](tracker/axis-d-orders-checkout-and-payments.md) | IN PROGRESS | 0/3/1 | Paymob kept working for the Saudi baseline and pinned by tests |
| [D2-02](tracker/axis-d-orders-checkout-and-payments.md) | MERGED | 4/0/0 | MyFatoorah kept working for the Saudi baseline, suite green on three engines |
| [D2-03](tracker/axis-d-orders-checkout-and-payments.md) | NOT STARTED | 0/0/4 | Tabby and Tamara reviewed; BNPL gateways only after owner approval and provider confirmation |
| [D2-04](tracker/axis-d-orders-checkout-and-payments.md) | IN PROGRESS | 2/1/1 | One gateway registry, no duplicate gateway or class |
| [D2-05](tracker/axis-d-orders-checkout-and-payments.md) | IN PROGRESS | 0/1/3 | Gateway, method and currency offered only where the provider supports the market |
| [D2-06](tracker/axis-d-orders-checkout-and-payments.md) | IN PROGRESS | 1/1/3 | Order-level payment-method eligibility, including cross-border orders |
| [D2-07](tracker/axis-d-orders-checkout-and-payments.md) | NOT STARTED | 3/1/0 | Per-company gateway accounts bound to each payment |
| [D2-08](tracker/axis-d-orders-checkout-and-payments.md) | IN PROGRESS | 4/0/1 | Per-company gateway secrets and separate test and live environments |
| [D2-09](tracker/axis-d-orders-checkout-and-payments.md) | NOT STARTED | 3/0/0 | Per-company webhook settings and webhook scope |
| [D2-10](tracker/axis-d-orders-checkout-and-payments.md) | IN PROGRESS | 3/1/1 | Payment transaction records carry market, company, account and exact amount |
| [D2-11](tracker/axis-d-orders-checkout-and-payments.md) | IN PROGRESS | 3/2/1 | Redirect verification: the customer's return is confirmed with the provider |
| [D2-12](tracker/axis-d-orders-checkout-and-payments.md) | IN PROGRESS | 4/0/1 | Webhook verification: only authentic notifications, each processed once |
| [D2-13](tracker/axis-d-orders-checkout-and-payments.md) | IMPLEMENTED IN DRAFT | 3/1/0 | Idempotent settlement: one payment, one order, for the payer it names |
| [D2-14](tracker/axis-d-orders-checkout-and-payments.md) | IN PROGRESS | 5/0/1 | A payment is finished, and the customer returns, in the storefront it started in |
| [D2-15](tracker/axis-d-orders-checkout-and-payments.md) | IN PROGRESS | 4/0/2 | Refunds through the original account and currency, linked to the order |
| [D2-16](tracker/axis-d-orders-checkout-and-payments.md) | IN PROGRESS | 2/1/2 | Payment reconciliation per market and company |
| [D2-17](tracker/axis-d-orders-checkout-and-payments.md) | IN PROGRESS | 4/0/1 | Payment security constraints: logs, hosts, rate limits, ownership |
| [D2-18](tracker/axis-d-orders-checkout-and-payments.md) | IN PROGRESS | 0/1/2 | Payment lifecycle (axis F) pinned end to end per market |
| [D2-V1](tracker/axis-d-orders-checkout-and-payments.md) | IN PROGRESS | 1/2/1 | Payment currency is the storefront's currency: no automatic conversion and no silent fallback to the... |
| [D2-V2](tracker/axis-d-orders-checkout-and-payments.md) | NOT STARTED | 3/0/1 | Per-storefront on/off of payment methods that are not gateways (cash on delivery, offline payment, d... |

### E. Wallets, loyalty and financial records

| Id | State | M/C/X | Requirement |
|---|---|---|---|
| [E-01](tracker/axis-e-wallets-loyalty-and-financial-records.md) | IN PROGRESS | 1/0/3 | Customer wallet separate per market (storefront, company, currency) |
| [E-02](tracker/axis-e-wallets-loyalty-and-financial-records.md) | NOT STARTED | 1/0/3 | Loyalty points independent per market, sharing structure off |
| [E-03](tracker/axis-e-wallets-loyalty-and-financial-records.md) | CODED | 3/1/0 | No automatic transfer or conversion of balances between markets |
| [E-04](tracker/axis-e-wallets-loyalty-and-financial-records.md) | IN PROGRESS | 2/0/3 | Wallet and loyalty readers show one market's balance, API keys keep meaning |
| [E-05](tracker/axis-e-wallets-loyalty-and-financial-records.md) | IN PROGRESS | 2/2/2 | Ledger rows reconcilable: attribution, reference, actor, idempotency |
| [E-06](tracker/axis-e-wallets-loyalty-and-financial-records.md) | INTEGRATED AND TESTED | 5/0/0 | Historical balances reconciled against the ledgers (read-only proof) |
| [E-07](tracker/axis-e-wallets-loyalty-and-financial-records.md) | CODED | 5/0/0 | Saudi balances migrated into per-market accounts without loss |
| [E-08](tracker/axis-e-wallets-loyalty-and-financial-records.md) | IN PROGRESS | 3/0/0 | Old movements preserved: append-only ledgers, account deletion keeps records |
| [E-09](tracker/axis-e-wallets-loyalty-and-financial-records.md) | INTEGRATED AND TESTED | 3/1/0 | Balance writes serialised per customer (row lock), wallet and loyalty |
| [E-10](tracker/axis-e-wallets-loyalty-and-financial-records.md) | INTEGRATED AND TESTED | 5/0/0 | Overdraft floor inside the lock; callers honour a refused debit or credit |
| [E-11](tracker/axis-e-wallets-loyalty-and-financial-records.md) | IN PROGRESS | 5/1/0 | POS wallet sales: atomic, server total, guarded amount, idempotent |
| [E-12](tracker/axis-e-wallets-loyalty-and-financial-records.md) | IN PROGRESS | 6/0/0 | Seller wallet and withdrawals: scoped, locked, POST with CSRF, one conversion |
| [E-13](tracker/axis-e-wallets-loyalty-and-financial-records.md) | CODED | 5/0/1 | Refunds, return amounts and cancellations paid to the wallet |
| [E-14](tracker/axis-e-wallets-loyalty-and-financial-records.md) | IN PROGRESS | 1/0/4 | Loyalty redeem and earn: atomic conversion, one formula, one rule |
| [E-15](tracker/axis-e-wallets-loyalty-and-financial-records.md) | IN PROGRESS | 2/0/4 | Referral rewards: once, to the referrer, one amount |
| [E-16](tracker/axis-e-wallets-loyalty-and-financial-records.md) | IN PROGRESS | 1/0/3 | One currency unit and rounding for wallet debits and credits |
| [E-17](tracker/axis-e-wallets-loyalty-and-financial-records.md) | IN PROGRESS | 1/2/2 | Financial records by legal entity and currency (ledgers, settlements, summaries) |
| [E-V1](tracker/axis-e-wallets-loyalty-and-financial-records.md) | IN PROGRESS | 3/0/2 | Wallet top-up (add fund) by gateway and by admin, the 'add' sites of the plan line 368 review: one c... |

### F. Themes and brand

| Id | State | M/C/X | Requirement |
|---|---|---|---|
| [F-01](tracker/axis-f-themes-and-brand.md) | INTEGRATED AND TESTED | 4/0/0 | One active published theme per country storefront |
| [F-02](tracker/axis-f-themes-and-brand.md) | IN PROGRESS | 2/0/2 | Independent drafts, versions and publish per storefront |
| [F-03](tracker/axis-f-themes-and-brand.md) | IN PROGRESS | 2/2/1 | Web and customer-app customisation, per-platform publish |
| [F-04](tracker/axis-f-themes-and-brand.md) | IN PROGRESS | 4/1/1 | Theme caches isolated per storefront |
| [F-05](tracker/axis-f-themes-and-brand.md) | IMPLEMENTED IN DRAFT | 2/4/0 | Storefront context reaches the theme API and the web theme |
| [F-06](tracker/axis-f-themes-and-brand.md) | IN PROGRESS | 5/0/1 | Customer app theme cache follows the storefront and the language |
| [F-07](tracker/axis-f-themes-and-brand.md) | IN PROGRESS | 4/1/0 | Theme preview isolated from shoppers, caches and other storefronts |
| [F-08](tracker/axis-f-themes-and-brand.md) | IN PROGRESS | 4/0/1 | Scheduled publish and rollback, safe and per storefront |
| [F-09](tracker/axis-f-themes-and-brand.md) | IN PROGRESS | 5/0/1 | App-version compatibility of the theme contract |
| [F-10](tracker/axis-f-themes-and-brand.md) | IN PROGRESS | 2/1/3 | Shared section library serving each storefront's own data |
| [F-11](tracker/axis-f-themes-and-brand.md) | IN PROGRESS | 2/0/2 | Template library and optional theme copy between storefronts |
| [F-12](tracker/axis-f-themes-and-brand.md) | IN PROGRESS | 3/1/0 | Shared design identity with per-storefront override |
| [F-13](tracker/axis-f-themes-and-brand.md) | NOT STARTED | 0/0/4 | Brand name, logo and identity: global default, country override |
| [F-14](tracker/axis-f-themes-and-brand.md) | IN PROGRESS | 3/0/1 | Visible brand separate from the legal company name on invoices and contracts |
| [F-15](tracker/axis-f-themes-and-brand.md) | IN PROGRESS | 0/1/3 | Existing Theme Editor extended with a storefront selector, not rebuilt |
| [F-V1](tracker/axis-f-themes-and-brand.md) | IN PROGRESS | 0/2/2 | Builder draft mutations (ThemeBuilderService: add, update, duplicate, delete and reorder sections an... |

### G. Admin panel and staff permissions

| Id | State | M/C/X | Requirement |
|---|---|---|---|
| [G-01](tracker/axis-g-admin-panel-and-staff-permissions.md) | MERGED | 4/0/0 | Admin, AdminRole, module_access and the module gate stay the authorization base |
| [G-02](tracker/axis-g-admin-panel-and-staff-permissions.md) | INTEGRATED AND TESTED | 5/0/0 | Staff country scope: table, resolution rules, console assignment, default-off switch, the server decides |
| [G-03](tracker/axis-g-admin-panel-and-staff-permissions.md) | INTEGRATED AND TESTED | 6/0/0 | Product screens, pickers, import and moderation follow the employee's countries (GCC-14a, 14c slice 1) |
| [G-04](tracker/axis-g-admin-panel-and-staff-permissions.md) | INTEGRATED AND TESTED | 6/0/0 | Order, POS and refund screens follow the employee's countries (GCC-14c slice 2) |
| [G-05](tracker/axis-g-admin-panel-and-staff-permissions.md) | IMPLEMENTED IN DRAFT | 3/3/0 | Dashboard, reports, shared layout counters, tax reports and analytics follow the employee's countries (GCC-14c slice 3) |
| [G-06](tracker/axis-g-admin-panel-and-staff-permissions.md) | IN PROGRESS | 3/0/2 | The admin header search shows only what the role and the country scope allow |
| [G-07](tracker/axis-g-admin-panel-and-staff-permissions.md) | IN PROGRESS | 3/0/2 | A local manager cannot see a customer's transactions of other countries without permission |
| [G-08](tracker/axis-g-admin-panel-and-staff-permissions.md) | IN PROGRESS | 1/1/3 | Stock and inventory screens follow the employee's countries |
| [G-09](tracker/axis-g-admin-panel-and-staff-permissions.md) | IN PROGRESS | 1/0/4 | Screens that still show every country: promotions, content, reviews, marketplace, integrations, costs (slices 4 to 6) |
| [G-10](tracker/axis-g-admin-panel-and-staff-permissions.md) | IN PROGRESS | 3/0/2 | Exports carry the same scope as the screen they come from |
| [G-11](tracker/axis-g-admin-panel-and-staff-permissions.md) | IN PROGRESS | 3/0/2 | Bulk operations and background jobs honour the scope |
| [G-12](tracker/axis-g-admin-panel-and-staff-permissions.md) | NOT STARTED | 0/0/3 | Different permissions per country and a company (legal entity) dimension on staff scopes |
| [G-13](tracker/axis-g-admin-panel-and-staff-permissions.md) | INTEGRATED AND TESTED | 6/0/0 | API principals reach only the markets that both their grant and their staff scope allow |
| [G-14](tracker/axis-g-admin-panel-and-staff-permissions.md) | IN PROGRESS | 2/0/3 | Sensitive actions are scoped, confirmed and audited |
| [G-15](tracker/axis-g-admin-panel-and-staff-permissions.md) | IN PROGRESS | 1/1/4 | Audit logs: who changed what, and in which country |
| [G-16](tracker/axis-g-admin-panel-and-staff-permissions.md) | IN PROGRESS | 3/1/2 | Provider secrets in the admin panel: who may read or change them and what is shown |
| [G-17](tracker/axis-g-admin-panel-and-staff-permissions.md) | IN PROGRESS | 2/1/3 | Super admin rules and the management of employees and roles |
| [G-18](tracker/axis-g-admin-panel-and-staff-permissions.md) | INTEGRATED AND TESTED | 5/0/0 | Every admin route asks for the permission of its menu, or is listed with a reason |
| [G-V1](tracker/axis-g-admin-panel-and-staff-permissions.md) | IN PROGRESS | 0/4/0 | A written data-isolation design (the concept the plan asks for) with a rule for each of the eight la... |
| [G-V2](tracker/axis-g-admin-panel-and-staff-permissions.md) | IN PROGRESS | 2/2/0 | The current security systems around staff stay in force, in the same order, when scope code is added... |

### H. Shipping and integrations

| Id | State | M/C/X | Requirement |
|---|---|---|---|
| [H1-01](tracker/axis-h-shipping-and-integrations.md) | IN PROGRESS | 1/0/3 | Cross-border selling is allowed per storefront by setting, default off |
| [H1-02](tracker/axis-h-shipping-and-integrations.md) | NOT STARTED | 0/0/4 | A carrier declares the routes it serves; checkout and dispatch honour them |
| [H1-03](tracker/axis-h-shipping-and-integrations.md) | NOT STARTED | 0/0/3 | Product shipping, export and import permission; no permission means no foreign shipping |
| [H1-04](tracker/axis-h-shipping-and-integrations.md) | IN PROGRESS | 1/0/3 | Regulated health and pharmaceutical goods fail closed, whatever the courier covers |
| [H1-05](tracker/axis-h-shipping-and-integrations.md) | IN PROGRESS | 3/0/2 | Destination address accepted: country-aware rules and carrier serviceability |
| [H1-06](tracker/axis-h-shipping-and-integrations.md) | NOT STARTED | 0/0/5 | One shipping eligibility engine decides local or cross-border and refuses with reasons |
| [H1-07](tracker/axis-h-shipping-and-integrations.md) | IN PROGRESS | 1/2/1 | A foreign destination never changes the stock owner, seller or selling company |
| [H1-08](tracker/axis-h-shipping-and-integrations.md) | IN PROGRESS | 1/2/3 | Shipping cost per destination and route, in the store's currency |
| [H1-09](tracker/axis-h-shipping-and-integrations.md) | NOT STARTED | 0/0/4 | Tax and duties on a cross-border order |
| [H1-10](tracker/axis-h-shipping-and-integrations.md) | IN PROGRESS | 2/0/3 | Address-to-carrier city mapping that works in every country |
| [H1-11](tracker/axis-h-shipping-and-integrations.md) | IN PROGRESS | 1/0/4 | Carrier adapters open to providers in other countries |
| [H1-12](tracker/axis-h-shipping-and-integrations.md) | MERGED | 5/0/0 | Torod Point and M5AZN integrations kept working as carriers |
| [H1-13](tracker/axis-h-shipping-and-integrations.md) | IN PROGRESS | 2/0/2 | Shipping and tax trace for local and international orders, pinned by scenario tests |
| [H1-14](tracker/axis-h-shipping-and-integrations.md) | IN PROGRESS | 3/0/3 | Local shipping rules belong to a storefront and are never inherited |
| [H2-01](tracker/axis-h-shipping-and-integrations.md) | MERGED | 5/0/0 | Amazon integration kept and working for the Saudi marketplace |
| [H2-02](tracker/axis-h-shipping-and-integrations.md) | IN PROGRESS | 3/0/2 | Noon integration kept and operable from the admin panel |
| [H2-03](tracker/axis-h-shipping-and-integrations.md) | MERGED | 5/0/0 | Trendyol integration kept and working for the Gulf storefronts it already supports |
| [H2-04](tracker/axis-h-shipping-and-integrations.md) | IN PROGRESS | 4/0/1 | Odoo accounting integration kept and wired end to end (connect, preflight, map, draft, reconcile) |
| [H2-05](tracker/axis-h-shipping-and-integrations.md) | IN PROGRESS | 4/1/0 | Each channel and integration account is independent, with its own operating scope |
| [H2-06](tracker/axis-h-shipping-and-integrations.md) | IN PROGRESS | 2/0/3 | A channel account belongs to one storefront country and legal entity |
| [H2-07](tracker/axis-h-shipping-and-integrations.md) | IN PROGRESS | 2/0/3 | Each channel's market rules cover the six GCC markets it can serve |
| [H2-08](tracker/axis-h-shipping-and-integrations.md) | IN PROGRESS | 1/1/2 | Channel prices, currency and tax follow each market's currency and decimals |
| [H2-09](tracker/axis-h-shipping-and-integrations.md) | IN PROGRESS | 2/0/1 | The pharmacy (regulated-product) gate on channel listings follows each market's rules |
| [H2-10](tracker/axis-h-shipping-and-integrations.md) | IN PROGRESS | 3/0/3 | Odoo posts each legal entity's records into that entity's Odoo company |
| [H2-11](tracker/axis-h-shipping-and-integrations.md) | IN PROGRESS | 3/1/2 | Accounting separation by entity, currency and channel, with settlements reconciled |
| [H2-12](tracker/axis-h-shipping-and-integrations.md) | IN PROGRESS | 3/1/1 | Safety locks and kill switches |
| [H2-13](tracker/axis-h-shipping-and-integrations.md) | MERGED | 5/0/0 | Dry run (rehearsal) for every outward write |
| [H2-14](tracker/axis-h-shipping-and-integrations.md) | MERGED | 4/0/0 | Preflight checks before anything is switched on |
| [H2-15](tracker/axis-h-shipping-and-integrations.md) | MERGED | 4/0/0 | Protection of channel and Odoo secrets |
| [H2-16](tracker/axis-h-shipping-and-integrations.md) | IN PROGRESS | 4/0/1 | No unintended publishing or sending to a channel, provider or ledger |
| [H2-17](tracker/axis-h-shipping-and-integrations.md) | IN PROGRESS | 4/0/1 | One product on several marketplaces, its stock from the same fulfillment source |
| [H2-18](tracker/axis-h-shipping-and-integrations.md) | IN PROGRESS | 0/2/2 | Integration and pull-request dependency map (Report 07) |
| [H2-V1](tracker/axis-h-shipping-and-integrations.md) | MERGED | 1/2/0 | A fulfilment provider (Torod Point, M5AZN, own warehouse) and a sales channel are separate concepts:... |
| [H2-V2](tracker/axis-h-shipping-and-integrations.md) | IN PROGRESS | 0/1/3 | Listing content follows each marketplace's own requirements per market: the store's central categori... |

### I. Marketing, policies and operations

| Id | State | M/C/X | Requirement |
|---|---|---|---|
| [I1-01](tracker/axis-i-marketing-policies-and-operations.md) | NOT STARTED | 0/0/4 | E-mail sender account, shared or separate per store |
| [I1-02](tracker/axis-i-marketing-policies-and-operations.md) | NOT STARTED | 0/0/4 | SMS, WhatsApp and push profiles per store |
| [I1-03](tracker/axis-i-marketing-policies-and-operations.md) | IN PROGRESS | 0/1/4 | Notification templates: global, with country and language overrides |
| [I1-04](tracker/axis-i-marketing-policies-and-operations.md) | IN PROGRESS | 1/0/4 | Marketing audiences are isolated by store |
| [I1-05](tracker/axis-i-marketing-policies-and-operations.md) | IN PROGRESS | 0/2/3 | Push topics do not overlap between markets |
| [I1-06](tracker/axis-i-marketing-policies-and-operations.md) | NOT STARTED | 1/3/0 | Order notifications are built from the store that created the order |
| [I1-07](tracker/axis-i-marketing-policies-and-operations.md) | IN PROGRESS | 2/2/0 | Necessary notifications for old orders continue when a store stops selling |
| [I1-08](tracker/axis-i-marketing-policies-and-operations.md) | NOT STARTED | 1/3/0 | Marketing sends respect consent |
| [I1-09](tracker/axis-i-marketing-policies-and-operations.md) | IN PROGRESS | 0/2/3 | Notification sends are idempotent and logged |
| [I1-10](tracker/axis-i-marketing-policies-and-operations.md) | IN PROGRESS | 3/2/0 | Existing notification classes and senders are kept and pinned |
| [I1-11](tracker/axis-i-marketing-policies-and-operations.md) | IN PROGRESS | 4/1/1 | Coupon and CouponService logic is kept, its boundary pinned and its messages defined |
| [I1-12](tracker/axis-i-marketing-policies-and-operations.md) | IN PROGRESS | 3/2/0 | Coupon amounts in each store's currency; legacy conversions verified |
| [I1-13](tracker/axis-i-marketing-policies-and-operations.md) | IN PROGRESS | 3/1/1 | Coupons name their eligible products and store |
| [I1-14](tracker/axis-i-marketing-policies-and-operations.md) | IN PROGRESS | 2/0/3 | Per-store coupon limits and budget |
| [I1-15](tracker/axis-i-marketing-policies-and-operations.md) | IN PROGRESS | 1/0/4 | Campaigns: central ones choose stores, local ones belong to one store |
| [I1-16](tracker/axis-i-marketing-policies-and-operations.md) | IN PROGRESS | 2/1/3 | Languages per market |
| [I1-17](tracker/axis-i-marketing-policies-and-operations.md) | IN PROGRESS | 3/0/2 | Customer-facing text is translated per market, and tests never rewrite language files |
| [I1-18](tracker/axis-i-marketing-policies-and-operations.md) | IMPLEMENTED IN DRAFT | 0/3/0 | Communications audit (axis J): e-mail, SMS, WhatsApp, push, audiences, templates |
| [I2-01](tracker/axis-i-marketing-policies-and-operations.md) | IN PROGRESS | 4/0/2 | Per-country legal text store: versions, approval and effective dates, history |
| [I2-02](tracker/axis-i-marketing-policies-and-operations.md) | IN PROGRESS | 5/1/0 | Legal readiness: current effective approved text for every required type and locale |
| [I2-03](tracker/axis-i-marketing-policies-and-operations.md) | IN PROGRESS | 5/0/1 | Legal publishing workflow: template copy is a draft, local text never auto-published |
| [I2-04](tracker/axis-i-marketing-policies-and-operations.md) | INTEGRATED AND TESTED | 6/0/0 | Storefront shows its own country legal text on web and in the apps |
| [I2-05](tracker/axis-i-marketing-policies-and-operations.md) | IN PROGRESS | 3/1/2 | Acceptance receipts: proof of the legal text a customer accepted, tied to the order |
| [I2-06](tracker/axis-i-marketing-policies-and-operations.md) | IN PROGRESS | 0/3/1 | Legal pages kept separate from the PolicyRegistry operating rules |
| [I2-07](tracker/axis-i-marketing-policies-and-operations.md) | IN PROGRESS | 2/3/0 | No claim of legal compliance without an independent official review |
| [I2-08](tracker/axis-i-marketing-policies-and-operations.md) | IMPLEMENTED IN DRAFT | 4/2/0 | Sale gate on the customer API and web checkout for a storefront that may not sell |
| [I2-09](tracker/axis-i-marketing-policies-and-operations.md) | NOT STARTED | 0/3/1 | Sale gate on POS, seller API and marketplace order writers |
| [I2-10](tracker/axis-i-marketing-policies-and-operations.md) | IMPLEMENTED IN DRAFT | 4/2/0 | Customer app follows the server answer: browse-only storefront cannot order or pay |
| [I2-11](tracker/axis-i-marketing-policies-and-operations.md) | IN PROGRESS | 4/1/0 | Store lifecycle states Draft, Ready, Active, Paused, managed by admin |
| [I2-12](tracker/axis-i-marketing-policies-and-operations.md) | IN PROGRESS | 4/0/1 | Readiness preflight before a country is activated |
| [I2-13](tracker/axis-i-marketing-policies-and-operations.md) | IN PROGRESS | 4/1/0 | Stop mode Browse Only |
| [I2-14](tracker/axis-i-marketing-policies-and-operations.md) | IN PROGRESS | 5/0/0 | Stop mode Maintenance per storefront |
| [I2-15](tracker/axis-i-marketing-policies-and-operations.md) | IN PROGRESS | 2/0/3 | Stop mode Redirect to the default storefront |
| [I2-16](tracker/axis-i-marketing-policies-and-operations.md) | IN PROGRESS | 2/3/0 | Stop never loses earlier orders or breaks webhooks, refunds, settlements, shipments, support |
| [I2-17](tracker/axis-i-marketing-policies-and-operations.md) | IN PROGRESS | 4/0/2 | Saudi Arabia is the default storefront; a default must stay valid and operational |
| [I2-18](tracker/axis-i-marketing-policies-and-operations.md) | IN PROGRESS | 3/1/2 | Safe first-launch migration plan that confirms current Saudi work continues |
| [I2-V1](tracker/axis-i-marketing-policies-and-operations.md) | IMPLEMENTED IN DRAFT | 0/2/1 | Audit axis J, legal half: the legal documents and their versions are reviewed with file evidence (da... |

### J. Flutter customer app

| Id | State | M/C/X | Requirement |
|---|---|---|---|
| [J-01](tracker/axis-j-flutter-customer-app.md) | IN PROGRESS | 5/1/0 | Default storefront and manual choice precedence |
| [J-02](tracker/axis-j-flutter-customer-app.md) | IN PROGRESS | 5/1/0 | Country chooser and storefront switch |
| [J-03](tracker/axis-j-flutter-customer-app.md) | IN PROGRESS | 6/0/0 | X-Storefront header on every API request |
| [J-04](tracker/axis-j-flutter-customer-app.md) | IMPLEMENTED IN DRAFT | 4/1/0 | Caches and local storage keyed by storefront |
| [J-05](tracker/axis-j-flutter-customer-app.md) | IN PROGRESS | 3/0/1 | Per-storefront currency and price formatting |
| [J-06](tracker/axis-j-flutter-customer-app.md) | IMPLEMENTED IN DRAFT | 4/2/0 | Theme rendering per storefront and platform |
| [J-07](tracker/axis-j-flutter-customer-app.md) | IMPLEMENTED IN DRAFT | 5/0/0 | Cart and wishlist per storefront |
| [J-08](tracker/axis-j-flutter-customer-app.md) | IN PROGRESS | 4/2/0 | Sellable gate and paused-storefront modes |
| [J-09](tracker/axis-j-flutter-customer-app.md) | IN PROGRESS | 0/4/2 | Payment and wallet flows per storefront |
| [J-10](tracker/axis-j-flutter-customer-app.md) | IN PROGRESS | 0/1/4 | Deep links, App Links and old links |
| [J-11](tracker/axis-j-flutter-customer-app.md) | IN PROGRESS | 0/5/0 | Push topics and notifications per storefront |
| [J-12](tracker/axis-j-flutter-customer-app.md) | IMPLEMENTED IN DRAFT | 1/3/0 | One login across storefronts and auth security compatibility |
| [J-13](tracker/axis-j-flutter-customer-app.md) | IN PROGRESS | 1/3/0 | Order history across storefronts |
| [J-14](tracker/axis-j-flutter-customer-app.md) | NOT STARTED | 0/0/3 | Address eligibility per storefront |
| [J-15](tracker/axis-j-flutter-customer-app.md) | IN PROGRESS | 0/1/3 | Legal policy screens and consent scopes |
| [J-16](tracker/axis-j-flutter-customer-app.md) | IMPLEMENTED IN DRAFT | 3/2/0 | Language, RTL and strings |
| [J-17](tracker/axis-j-flutter-customer-app.md) | IN PROGRESS | 2/3/0 | Version gate and update flow (never bypassed) |
| [J-18](tracker/axis-j-flutter-customer-app.md) | IN PROGRESS | 4/0/2 | App tests, CI and device verification |
| [J-V1](tracker/axis-j-flutter-customer-app.md) | NOT STARTED | 1/1/1 | Draft theme preview in the customer app: the app renders an unpublished draft of a storefront's home... |
| [J-V2](tracker/axis-j-flutter-customer-app.md) | NOT STARTED | 1/0/3 | Loyalty points in the customer app (points ledger, earn rules, point-to-wallet conversion) belong to... |

### K. Flutter seller app

| Id | State | M/C/X | Requirement |
|---|---|---|---|
| [K-01](tracker/axis-k-flutter-seller-app.md) | IMPLEMENTED IN DRAFT | 4/0/0 | Seller market scope and X-Storefront header (default off) |
| [K-02](tracker/axis-k-flutter-seller-app.md) | IMPLEMENTED IN DRAFT | 4/1/0 | Seller market choice: storage and manual precedence |
| [K-03](tracker/axis-k-flutter-seller-app.md) | NOT STARTED | 4/0/0 | Market selector, live header update and market-switch hygiene |
| [K-04](tracker/axis-k-flutter-seller-app.md) | IN PROGRESS | 1/1/1 | Per-market data in seller screens (orders, products, stock, finance) |
| [K-05](tracker/axis-k-flutter-seller-app.md) | IN PROGRESS | 5/1/0 | POS scan with country-scoped codes |
| [K-06](tracker/axis-k-flutter-seller-app.md) | IN PROGRESS | 4/1/0 | POS sale safety: retries, offline outbox and customer id |
| [K-07](tracker/axis-k-flutter-seller-app.md) | IN PROGRESS | 5/0/0 | Order edit refusal handling and approved-only review average |
| [K-08](tracker/axis-k-flutter-seller-app.md) | IN PROGRESS | 1/3/1 | Seller owner and staff roles keep working; the app shows what a role may use |
| [K-09](tracker/axis-k-flutter-seller-app.md) | NOT STARTED | 0/3/1 | Country and entity scopes for sellers and seller staff (GCC-14, seller side) |
| [K-10](tracker/axis-k-flutter-seller-app.md) | IN PROGRESS | 5/0/0 | Per-market currency, decimals and no app-side conversion |
| [K-11](tracker/axis-k-flutter-seller-app.md) | IN PROGRESS | 2/0/3 | Seller push: tokens, topics, payload market and routing |
| [K-12](tracker/axis-k-flutter-seller-app.md) | IN PROGRESS | 3/0/2 | Session and token handling in the seller app |
| [K-13](tracker/axis-k-flutter-seller-app.md) | IN PROGRESS | 1/1/2 | Arabic strings awaiting a native reader |
| [K-14](tracker/axis-k-flutter-seller-app.md) | IN PROGRESS | 0/2/3 | Version gate and force-update flow (record only) |
| [K-15](tracker/axis-k-flutter-seller-app.md) | IN PROGRESS | 2/2/2 | Tests and CI of the seller app |
| [K-16](tracker/axis-k-flutter-seller-app.md) | IN PROGRESS | 4/1/1 | Seller workflows keep working (orders, products, stock, POS, withdrawals, reviews) |
| [K-17](tracker/axis-k-flutter-seller-app.md) | IN PROGRESS | 1/1/4 | Backend contracts and decisions the seller app depends on |
| [K-18](tracker/axis-k-flutter-seller-app.md) | IN PROGRESS | 1/2/0 | Seller-app theme and API impact of per-country themes (GCC-09 audit) |
| [K-V1](tracker/axis-k-flutter-seller-app.md) | NOT STARTED | 0/0/3 | Seller app compatibility with the open backend PRs that change seller v3 answers but were not read i... |
| [K-V2](tracker/axis-k-flutter-seller-app.md) | NOT STARTED | 0/2/2 | Sensitive actions of a seller or seller staff (payout and bank details, staff management, account de... |
| [K-V3](tracker/axis-k-flutter-seller-app.md) | IMPLEMENTED IN DRAFT | 1/0/2 | A queued POS sale that has failed ten replays is never dropped silently: it stays visible with its l... |
| [K-V4](tracker/axis-k-flutter-seller-app.md) | NOT STARTED | 0/3/1 | Seller app behaviour when a market is paused: maintenance or pause of one market keeps order handlin... |
| [K-V5](tracker/axis-k-flutter-seller-app.md) | NOT STARTED | 0/1/3 | The seller version gate can be switched off per platform without a release (the published status hon... |

### L. GCC-20 Super Admin

| Id | State | M/C/X | Requirement |
|---|---|---|---|
| [L-01](tracker/axis-l-gcc-20-super-admin.md) | IMPLEMENTED IN DRAFT | 5/0/0 | Separate platform principal and dedicated admin API |
| [L-02](tracker/axis-l-gcc-20-super-admin.md) | IMPLEMENTED IN DRAFT | 5/1/0 | Second factor (MFA) for the platform principal |
| [L-03](tracker/axis-l-gcc-20-super-admin.md) | IMPLEMENTED IN DRAFT | 4/1/0 | Short-lived sessions, device list and remote revocation |
| [L-04](tracker/axis-l-gcc-20-super-admin.md) | IMPLEMENTED IN DRAFT | 4/2/0 | Tamper-evident account audit trail |
| [L-05](tracker/axis-l-gcc-20-super-admin.md) | IN PROGRESS | 5/0/1 | Authorization matrix: nobody else reaches the admin API, the platform token reaches nothing else |
| [L-06](tracker/axis-l-gcc-20-super-admin.md) | IMPLEMENTED IN DRAFT | 2/2/0 | Seller-app shell: separate navigation and state per principal |
| [L-07](tracker/axis-l-gcc-20-super-admin.md) | IN PROGRESS | 3/2/1 | All-markets overview: market state, orders, returns, stock health |
| [L-08](tracker/axis-l-gcc-20-super-admin.md) | IN PROGRESS | 3/0/2 | Money by legal entity and currency, never summed |
| [L-09](tracker/axis-l-gcc-20-super-admin.md) | NOT STARTED | 0/0/4 | Operational health: payments, integrations, staff issues and approvals |
| [L-10](tracker/axis-l-gcc-20-super-admin.md) | IN PROGRESS | 4/1/1 | Global alerts with deep links, dedup and privacy |
| [L-11](tracker/axis-l-gcc-20-super-admin.md) | IN PROGRESS | 2/2/1 | Market selector, propagation and cache isolation |
| [L-12](tracker/axis-l-gcc-20-super-admin.md) | IMPLEMENTED IN DRAFT | 4/1/0 | Country-scoped permissions for country managers |
| [L-13](tracker/axis-l-gcc-20-super-admin.md) | IN PROGRESS | 1/0/5 | Country drill-down content and storefront activation state |
| [L-14](tracker/axis-l-gcc-20-super-admin.md) | NOT STARTED | 0/0/4 | Reports and exports per market |
| [L-15](tracker/axis-l-gcc-20-super-admin.md) | NOT STARTED | 0/0/5 | Levels 2 and 3: write actions, step-up and approvals |
| [L-16](tracker/axis-l-gcc-20-super-admin.md) | NOT STARTED | 0/0/4 | Admin push notifications on their own topics |
| [L-17](tracker/axis-l-gcc-20-super-admin.md) | IN PROGRESS | 3/1/2 | Safe rollout: flag, rollback, version gate, Saudi and three-repo regression |
| [L-18](tracker/axis-l-gcc-20-super-admin.md) | IN PROGRESS | 4/1/1 | Bounded performance and visible data freshness |

### M. Security, tests and deployment

| Id | State | M/C/X | Requirement |
|---|---|---|---|
| [M1-01](tracker/axis-m-security-tests-and-deployment.md) | IN PROGRESS | 1/4/2 | Branch and PR ledger, CI read-only, truthful production claims |
| [M1-02](tracker/axis-m-security-tests-and-deployment.md) | IN PROGRESS | 1/5/0 | Dependency and conflict map of all open PRs, and one safe merge order for main |
| [M1-03](tracker/axis-m-security-tests-and-deployment.md) | IN PROGRESS | 6/0/0 | Combined integration of the security set and the GCC chain, tested on three engines |
| [M1-04](tracker/axis-m-security-tests-and-deployment.md) | IN PROGRESS | 3/1/0 | Stage 0: open maintenance routes removed and one-time codes kept out of the log |
| [M1-05](tracker/axis-m-security-tests-and-deployment.md) | IMPLEMENTED IN DRAFT | 4/2/0 | Stage 1: account takeover closed for customer, delivery man, seller, website and app |
| [M1-06](tracker/axis-m-security-tests-and-deployment.md) | IMPLEMENTED IN DRAFT | 5/1/0 | Stage 2: sellers and customers act only on their own rows; hidden products stay hidden |
| [M1-07](tracker/axis-m-security-tests-and-deployment.md) | IN PROGRESS | 5/0/1 | Ownership, payment-identity and withdraw fixes that have no release path (PRs 7, 16, 20-23, 27, 32-34) |
| [M1-08](tracker/axis-m-security-tests-and-deployment.md) | IMPLEMENTED IN DRAFT | 5/0/0 | Stage 3: the permissions the admin menus promise are enforced |
| [M1-09](tracker/axis-m-security-tests-and-deployment.md) | IN PROGRESS | 5/0/1 | Stage 4: uploads and files cannot store or serve code or other people's files |
| [M1-10](tracker/axis-m-security-tests-and-deployment.md) | IMPLEMENTED IN DRAFT | 4/0/0 | Stage 5: unpublished business pages and blog posts are not public |
| [M1-11](tracker/axis-m-security-tests-and-deployment.md) | IN PROGRESS | 5/0/1 | Deployment tooling: overlay build, drift check, apply, backup and rollback, and its CI job |
| [M1-12](tracker/axis-m-security-tests-and-deployment.md) | IN PROGRESS | 0/6/0 | Security release plan and rollback plan: two routes, stages 0 to 5, runbook, smoke tests, what cannot be undone |
| [M1-13](tracker/axis-m-security-tests-and-deployment.md) | IN PROGRESS | 0/5/3 | Review and approval gates: finance, security of GCC-20, native Arabic reader |
| [M1-14](tracker/axis-m-security-tests-and-deployment.md) | IN PROGRESS | 0/1/3 | Staging environment with fake data for six countries |
| [M1-15](tracker/axis-m-security-tests-and-deployment.md) | IN PROGRESS | 0/3/1 | Register of deferred risks: open, not remediated |
| [M1-16](tracker/axis-m-security-tests-and-deployment.md) | IN PROGRESS | 1/1/4 | Protection of main and CI cost and reliability |
| [M1-17](tracker/axis-m-security-tests-and-deployment.md) | IN PROGRESS | 5/1/0 | Saudi behaviour is unchanged while the GCC switches are off |
| [M1-18](tracker/axis-m-security-tests-and-deployment.md) | IN PROGRESS | 1/4/1 | Engineering safety rules: classify, preserve, extend, isolate, verify; no direct SQL; no weakened protection |
| [M1-V1](tracker/axis-m-security-tests-and-deployment.md) | IN PROGRESS | 0/0/4 | Every P0 finding of the Discovery-02 security triage (23 explicit P0 plus 4 conditional P0 of 222 SE... |
| [M1-V2](tracker/axis-m-security-tests-and-deployment.md) | IN PROGRESS | 1/1/2 | A secret and personal-data scan gates every repository's pull requests: the triage's urgent item SEC... |
| [M2-01](tracker/axis-m-security-tests-and-deployment.md) | IN PROGRESS | 4/0/1 | Saudi continuity: the Saudi baseline stays as it was (test plan 1) |
| [M2-02](tracker/axis-m-security-tests-and-deployment.md) | IN PROGRESS | 4/0/1 | Isolation of the six countries (test plan 2) |
| [M2-03](tracker/axis-m-security-tests-and-deployment.md) | IN PROGRESS | 4/1/1 | Staff permissions and country scopes (test plan 3) |
| [M2-04](tracker/axis-m-security-tests-and-deployment.md) | IN PROGRESS | 4/0/2 | Unified customer account across countries (test plan 4) |
| [M2-05](tracker/axis-m-security-tests-and-deployment.md) | IN PROGRESS | 4/0/2 | Carts, wallets and loyalty per storefront (test plan 5) |
| [M2-06](tracker/axis-m-security-tests-and-deployment.md) | IN PROGRESS | 2/1/2 | Checkout in one store and one selling company (test plan 6) |
| [M2-07](tracker/axis-m-security-tests-and-deployment.md) | IN PROGRESS | 2/1/2 | Independent prices and currencies (test plan 7) |
| [M2-08](tracker/axis-m-security-tests-and-deployment.md) | IN PROGRESS | 3/0/3 | Concurrent stock reservation and sync (test plan 8) |
| [M2-09](tracker/axis-m-security-tests-and-deployment.md) | NOT STARTED | 0/0/4 | International shipping and product eligibility (test plan 9) |
| [M2-10](tracker/axis-m-security-tests-and-deployment.md) | IN PROGRESS | 4/0/1 | Themes and Flutter caches (test plan 10) |
| [M2-11](tracker/axis-m-security-tests-and-deployment.md) | IN PROGRESS | 3/0/2 | Payments, refunds and webhooks (test plan 11) |
| [M2-12](tracker/axis-m-security-tests-and-deployment.md) | IN PROGRESS | 2/0/3 | Sales channels and stock sync (test plan 12) |
| [M2-13](tracker/axis-m-security-tests-and-deployment.md) | IN PROGRESS | 3/1/1 | Notifications and legal policies (test plan 13) |
| [M2-14](tracker/axis-m-security-tests-and-deployment.md) | IN PROGRESS | 3/1/1 | Stopping a store and handling its earlier orders (test plan 14) |
| [M2-15](tracker/axis-m-security-tests-and-deployment.md) | IN PROGRESS | 4/0/2 | Six-country integration test matrix and CI gates |
| [M2-16](tracker/axis-m-security-tests-and-deployment.md) | IN PROGRESS | 0/4/2 | Migration files and change discipline: Preserve, Extend, Isolate, Verify |
| [M2-17](tracker/axis-m-security-tests-and-deployment.md) | IN PROGRESS | 1/3/2 | Historical Saudi data: ids preserved, backfill, reconciliation, staged upgrade, rollback |
| [M2-18](tracker/axis-m-security-tests-and-deployment.md) | IN PROGRESS | 4/0/2 | Operational services: logs, queues, scheduler, caches, search, storage, metrics, sync, rollback |
| [M2-19](tracker/axis-m-security-tests-and-deployment.md) | IN PROGRESS | 0/3/2 | Saudi assumptions, old links and integrations (axis L) |
| [M2-V1](tracker/axis-m-security-tests-and-deployment.md) | IN PROGRESS | 0/2/2 | Every existing Laravel and Flutter feature is classified as Reuse As-Is, Extend Existing, Refactor C... |
| [M2-V2](tracker/axis-m-security-tests-and-deployment.md) | IN PROGRESS | 0/3/0 | No quick production change and no direct SQL is used to settle an architectural problem: changes shi... |
| [M2-V3](tracker/axis-m-security-tests-and-deployment.md) | IN PROGRESS | 0/2/1 | Global data and per-market data are told apart in the migration plan and in code: every table the pl... |
| [M2-V4](tracker/axis-m-security-tests-and-deployment.md) | IN PROGRESS | 0/1/3 | The staged upgrade needs no downtime and no migration is created-and-run on live data: each step is ... |
| [M2-V5](tracker/axis-m-security-tests-and-deployment.md) | IN PROGRESS | 2/1/1 | Storage and rollback capabilities (axis K bullets) are audited and tested for six markets: private d... |
| [M2-V6](tracker/axis-m-security-tests-and-deployment.md) | NOT STARTED | 0/2/2 | Stock balances (current_stock, holds, outbox, provider stock) and prices of existing products reconc... |
| [M3-01](tracker/axis-m-security-tests-and-deployment.md) | IN PROGRESS | 0/3/1 | Report 01 Executive Assessment: state of the project and readiness for GCC, tagged Verified / Inferred / Unknown |
| [M3-02](tracker/axis-m-security-tests-and-deployment.md) | IN PROGRESS | 0/3/1 | Report 02 Current Architecture Map: browser and Flutter to Laravel APIs, services, storage, integrations |
| [M3-03](tracker/axis-m-security-tests-and-deployment.md) | IN PROGRESS | 0/2/1 | Report 03 Reuse Matrix: what exists, what to keep, what to extend, with file and SHA evidence |
| [M3-04](tracker/axis-m-security-tests-and-deployment.md) | IMPLEMENTED IN DRAFT | 0/4/0 | Report 04 GCC Data Ownership Matrix: owner, isolation level, impact, and the meanings of shop_id, seller_id, customer_id |
| [M3-05](tracker/axis-m-security-tests-and-deployment.md) | IN PROGRESS | 0/2/2 | Report 05 Proposed Target Architecture: shared systems, independent data, alternatives and reasons |
| [M3-06](tracker/axis-m-security-tests-and-deployment.md) | IMPLEMENTED IN DRAFT | 0/3/0 | Report 06 Database Migration Strategy: document present (content measured in M2) |
| [M3-07](tracker/axis-m-security-tests-and-deployment.md) | IN PROGRESS | 0/2/2 | Report 07 Integration and PR Dependency Map: ten integrations in five states, PR conflicts, merge order |
| [M3-08](tracker/axis-m-security-tests-and-deployment.md) | IN PROGRESS | 1/2/2 | Report 08 Security and Isolation Threat Model: nine threat classes |
| [M3-09](tracker/axis-m-security-tests-and-deployment.md) | IN PROGRESS | 0/3/2 | Report 09 Proposed Implementation Phases: small phases with scope, files, dependencies, risks, acceptance tests, rollbac |
| [M3-10](tracker/axis-m-security-tests-and-deployment.md) | IMPLEMENTED IN DRAFT | 0/3/0 | Report 10 Regression and Test Plan: document present (content measured in M2) |
| [M3-11](tracker/axis-m-security-tests-and-deployment.md) | IN PROGRESS | 0/4/1 | Report 11 Risks, Blockers and Unresolved Questions: P0/P1/P2, approved decisions not reopened |
| [M3-12](tracker/axis-m-security-tests-and-deployment.md) | IN PROGRESS | 0/2/2 | Report 12 Final Go / No-Go Recommendation: the seven answers and the state today |
| [M3-13](tracker/axis-m-security-tests-and-deployment.md) | IN PROGRESS | 0/4/1 | Quality rule: conclusions carry evidence (file, class or function, branch or SHA, line); reports in Arabic, not essays |
| [M3-14](tracker/axis-m-security-tests-and-deployment.md) | IMPLEMENTED IN DRAFT | 0/4/0 | Quality rule: existing, planned and open-branch code are never confused with production; green CI is not proof of a live |
| [M3-15](tracker/axis-m-security-tests-and-deployment.md) | IN PROGRESS | 0/3/1 | Quality rule: what could not be inspected is stated as a coverage gap |
| [M3-16](tracker/axis-m-security-tests-and-deployment.md) | IMPLEMENTED IN DRAFT | 1/4/0 | Quality rule: preserve existing work; no radical change before impact analysis on web, apps and current sales |
| [M3-17](tracker/axis-m-security-tests-and-deployment.md) | IN PROGRESS | 0/5/0 | Discovery stop conditions (end of task) are superseded by the owner charter; what the charter keeps |
| [M3-18](tracker/axis-m-security-tests-and-deployment.md) | IN PROGRESS | 1/4/1 | CI state of the open branches is read per head SHA, without re-running |

## 8. Method, verification and what was not inspected

Nineteen assessors (one per unit of the plan) read the original plan lines, `origin/main`, the draft pull request heads and the two CI-only integration trees, and wrote requirements with evidence triples. A second, independent verifier per unit then tried to refute every state, test claim and evidence line, and listed requirements the assessor missed. State refutations and criterion changes are applied; text corrections whose replacement is an instruction rather than a sentence are shown on the card as a verifier note and not applied. Units still waiting for their verifier are marked in the dashboard.

| Unit | Axis | Requirements | Verified | State or criterion changes applied | Requirements added by the verifier |
|---|---|---:|---|---:|---:|
| A1 | A | 20 | yes | 6 | 2 |
| A2 | A | 17 | yes | 5 | 2 |
| B | B | 18 | yes | 6 | 0 |
| C | C | 18 | yes | 2 | 0 |
| D1 | D | 17 | yes | 13 | 0 |
| D2 | D | 20 | yes | 7 | 2 |
| E | E | 18 | yes | 3 | 1 |
| F | F | 16 | yes | 6 | 1 |
| G | G | 20 | yes | 3 | 2 |
| H1 | H | 14 | yes | 3 | 0 |
| H2 | H | 20 | yes | 5 | 2 |
| I1 | I | 18 | yes | 3 | 0 |
| I2 | I | 19 | yes | 7 | 1 |
| J | J | 20 | yes | 7 | 2 |
| K | K | 23 | yes | 2 | 5 |
| L | L | 18 | yes | 2 | 0 |
| M1 | M | 20 | yes | 7 | 2 |
| M2 | M | 25 | yes | 6 | 6 |
| M3 | M | 18 | yes | 7 | 0 |

Coverage gaps (what no unit could inspect) are listed in [`tracker/coverage-gaps.md`](tracker/coverage-gaps.md). The common ones: production was not inspected, so no live setting is claimed; provider contracts, regulatory facts and customs rules are facts outside the repositories; CI logs are read per head, not re-run.

## 9. State of GitHub this was measured against

- `fullstackfull/lavkoo`: 96 open draft pull requests, none merged; `main` is `c5c04b7b` (2026-11-12). `fullstackfull/lavkooapp`: 9 open drafts. `fullstackfull/lavkooappseller`: 6 open drafts. [PR_LEDGER.md](PR_LEDGER.md) lists every pull request of `lavkoo` with its branch, base and head.
- CI-only integration trees (not merged when this was written. `main` was not built from them; on 2026-11-23, when it already carried their work, `33af99f2`, `dce25cf7` and `a2a5293f` joined them to its history without changing a file): the security set `gcc/release/security-integration` (PR 75, `47b78ab8`); the GCC stack `gcc/release/gcc-integration-ci` (PR 83, `8ff34109`); both together `gcc/release/security-gcc-integration-ci` (`f6fb03af`); and every main-based open pull request together, `gcc/release/all-integration-ci` (head `1365cdad`, which merges the later drafts 87 to 96; the four main-based pull requests not in it are the baseline hotfix line below). Its run 293 (on the earlier head `8598331b`, which already held PR 88 to 94 and the real-engine group of CI) is the latest proof of the tree: it is read per job in `audits/2026-11-18-all-in-one-integration/README.md`.
- The baseline hotfix line (cut from the server baseline `698aa1e`, deployed in stages): PR 78 `gcc/release/security-hotfix` (`fafa1a2e`), PR 81 `gcc/release/security-hotfix-ci` (`0f512114`), PR 85 `gcc/release/security-hotfix-stage0` (`b83fd189`), PR 86 `gcc/release/security-hotfix-ci-mariadb` (`49e170fe`).
- GCC-05, the currency of a storefront: PR 87 `gcc/p1-storefront-currency` (`44b53616`), slices 1 to 5 (the amounts a storefront compares with, its shipping, the panel order edit, the coupons of a storefront, the readiness lines, the minimum-order gate proof and the closed wallet), stacked on PR 64.
- Drafts of 2026-11-18, all dormant, tests or documents: lavkoo PR 88 `wallet:reconcile` (`b5a3b5d1`), PR 89 three statements a strict SQL server refuses (`ea6827da`), PR 90 the selling-company registry, the order stamp and the invoice that prints it (`26995055`, stacked on 87), PR 91 the branch protection rule and CODEOWNERS (`faa06167`, documents only), PR 92 every test starts from an empty database on a real server (`cdf825b2`), PR 93 the per-order debug file removed (`5e128f06`), PR 94 every test directory runs on a real engine or says why not (`a0289e75`), PR 95 the writers of the wallet and loyalty balances are guarded by a source scan (`ce4d2950`), PR 96 six-country isolation for every ordered pair and one customer across the storefronts (`6f55384e`, stacked on 87); lavkooapp #8 the price formatter of a storefront with its own currency (`97399d4f`, stacked on #7) and #9 the code and symbol the app sends and shows (`45bfed30`, stacked on #8).
- Documents: branch `claude/exciting-shannon-4mh2ok` (`docs/gcc/`), including this tracker, `STAGING_PLAN.md` and the audit of the all-in-one integration.

## 10. Changes since the assessors read the trees

- GCC-05 is **PR 87**. The assessors read the branch `gcc/p1-storefront-currency` at slice 3 (`25f83fe5`) when it had no pull request, so cards that say "no pull request" for it are out of date, and slices 4 and 5 are not in their reading. They touch B-02, B-03, D1-05, D1-06, D2-05, D2-10, E-01, H1-08, H1-14, I1-12 and I1-13; the verifiers of D1, D2 and H1 corrected the cards they read, and the others carry an "Update after the assessment" where it matters.
- The CI runs of the hotfix line were read per head: PR 78 (`fafa1a2e`): both SQLite suites, syntax checks and the secret scan green, the MySQL job cancelled by the baseline workflow's time limit, the overlay job red by design; PR 81 (`0f512114`, 45-minute limit): all test jobs green including MySQL 8; PR 86 (`49e170fe`): all test jobs green including MySQL 8 and MariaDB 11.4.2. In all three the overlay job refuses the release because 17 files lie outside the directories an overlay carries (`.htaccess`, three `Modules/*` areas and two public scripts); they are deployed by hand deliberately and listed in the release plan. **Read again, 2026-12-22:** the engine jobs ran four paths of the suite, 5,126 of 5,647 tests, and not the whole of it.
- The all-in-one integration branch `gcc/release/all-integration-ci` was built after the assessment. Of its 35 first merges, 15 conflicted (32 file instances, 28 files), all resolved in the branch only; a set of tests and one guarded document pinned behaviour that a sibling pull request changes on purpose, and each is reconciled and listed in [`audits/2026-11-18-all-in-one-integration/README.md`](audits/2026-11-18-all-in-one-integration/README.md). It found one real defect of the security set (a private digital file row read without its id raised a TypeError when serialized; fixed on PR 69 in `4096f1be`, still to be taken into stage 4 of the hotfix line). Run 279 (`c30390d1`) was read per job and showed three more things, all now in drafts of their own: test classes that only ever ran on SQLite collide on a real server (PR 92), two statements an ONLY_FULL_GROUP_BY server refuses in the coupon use count and the checkout cart group (PR 89, a defect of `main` itself), and two characterization tests of unfixed behaviour. The reconciled head `515d5bfa` runs as run 288, which is not read yet, so the criteria that rest on "a tree contains both sets and is green" (M1-03, M2-15) stay MISSING.
- Cards changed after the assessment (they show an "Update after the assessment"): E-01 (the wallet closed on a storefront with its own currency), E-03 (PR 95), E-06 (PR 88, `wallet:reconcile`, CI read in run 285), D1-03 and D1-04 (PR 90, the selling-company registry, the order stamp and the invoice), D1-05 and D1-06 (PR 87), I1-12 and I1-13 (the coupons of a storefront, PR 87), J-05 (lavkooapp #8 and #9, green in the app repository's own CI), M2-02 and M2-04 (PR 96), A2-15 (PR 93), M1-03, M1-07, M1-14 (the staging plan), M1-16 (PR 91) and M2-15.

## 7. Work after the merge

Each entry is code in `main` with the tests that hold it, written after the assessment above and correcting the cards it
touches.

| Date | Requirement | What was done | Commit |
|---|---|---|---|
| 2026-11-24 | E-13 (the delivery man's half) | A delivery man's withdrawal is decided once, under the wallet's row lock, by one settlement shared by the admin and vendor screens: the request's row is the gate, a repeat decides nothing, and a decision that is neither an approval nor a denial is refused. The same non-decision hole is closed on the seller approval. 16 tests on both engines, 4 of them racing on MariaDB. | `d3dd8143` |
| 2026-11-24 | E-07 | `wallet:backfill-market-accounts` carries the balances a customer holds into one market's accounts, once, expand only, and refuses to write while the keys are off, before the migration, or while one balance does not equal its ledger. 15 tests on both engines. | `5694ae6b` |
| 2026-11-24 | E-07 | Shadow mode: every movement of the one balance is mirrored into the account of the market it names, in the same transaction, and the two are compared. The mirror never opens an account and can never fail the write it follows; `wallet:reconcile` gained the per-market half of its report, which had no caller. 15 tests. All five E-07 criteria met. | `53c7e16f` |
| 2026-11-24 | E-13 | The four payments that a read, not a claim, used to guard are claimed by one conditional UPDATE inside the transaction that pays: the refund (RF-01, RF-11), the return amount on both panels (RF-03), the point-of-sale cancellation (RF-04) and the points of a delivery (IDEM-08). The four race cases of RefundConcurrencyTest are un-skipped and green. A refund credit names its refund (RF-02), which is also what lets the reconciliation see one paid twice. The vendor panel's return amount reached no wallet while clearing the debt all the same; it now pays the customer the order names, or clears nothing. | `pending` |
| 2026-11-25 | H1-13 | The cross-border trace is pinned end to end. `ShippingScenarioMatrixTest` asks the five shipping facts one question at a time across seven shapes of order and then walks ONE order the whole way: checkout, decision, duty quote (115.025 of goods, 5.751 of duty, the dinar's third decimal intact), dispatch, return, shelf. The matrix found the engine comparing a country's NAME with its two-letter CODE, which would have refused every order on the day it was switched on; `App\Services\Shipping\DestinationCountryCode` is now the one normaliser and the dispatcher asks the engine where a parcel is going instead of passing the selling market. The return half: `App\Services\Returns\CrossBorderReturn` restocks the shelf of the market that SOLD the goods -- a product belonging to another market is received, not restocked, writes no movement and leaves the line's claim alone -- and records the market, the currency the payment was taken in and the account that took it. All four criteria met. 17 tests, teeth checked both ways; dormant by default. | `e97ba253` and this commit |
| 2026-11-25 | H1-11 | A carrier for another Gulf country is now one adapter class plus one entry in `config/fulfillment.php`: `ProviderIdentity` is who a carrier is, `ProviderCode` implements it so all 827 call sites that name a case are untouched, `ConfiguredProvider` is a carrier declared only in configuration, and `ProviderRegistry` is the one resolver. Widened to accept any carrier: the adapter contract, the connection manager (its secret-key map is a default now, declarable per carrier), the router, the money assessment, the dispatcher, the webhook route and the fulfilment row -- whose `providerCode()` returned null for such a carrier, so every one of its shipments would have sat in `pending` for ever with nothing to say why. It also fixes the family of defect H1-13 found: the four places that tell a carrier where a parcel goes were asking for the market that SOLD the order, so a Saudi shop selling into Kuwait would have named Saudi Arabia and held the parcel over a perfectly good Kuwaiti number. 23 tests, teeth checked both ways. | this commit |
| 2026-11-25 | L-09 | `GET api/platform-admin/v1/health`: operational health per market, counts and timestamps only. Two signals of the four the requirement names -- payment attempts started and never confirmed (joined to the order's own market, so the market whose gateway took the payment is the one it counts in) and sales-channel sync health per account (accounts, resources failing three times in a row, resources with no success in the window, last success). Each figure carries a sentence saying what it MEANS, because a stuck attempt is not a failed one: a shopper who closed the tab leaves the same row. The capability is the first that a grant naming none does NOT get (`PlatformAdminGrant::NOT_GIVEN_BY_DEFAULT`), which answers this requirement's own open decision the conservative way -- an existing grant keeps exactly what it was given. 12 tests, one of which reads the whole body and asserts no amount, customer, gateway reference or credential is in it. **No criterion is counted as met**: each names more signals than are built, so the figures do not move. | this commit |
| 2026-11-25 | H1-14 | A shipping method belongs to a market and is inherited by none: `shipping_methods.storefront_country`, `ShippingMethod::scopeForStorefront` and `App\Services\Storefront\StorefrontShippingMethods` as the one place that knows the rule -- the default storefront lists its own and the unmarked ones (every method this platform has was made for it), every other market only what names it, so a market with none of its own is offered NONE rather than another market's. All four listing paths narrowed. The charging half with it: `shippingTypeInForce()` forced `product_wise` on any market with its own currency, so a market could own a method and never charge it; it now keeps `order_wise` where the market has methods that NAME it, and nowhere else. 15 tests, five of them inside the real money world because the config switch alone leaves `currencyInForce()` null and the test passes with the exception absent. Teeth both ways. 4,319 storefront tests green. | this commit |
