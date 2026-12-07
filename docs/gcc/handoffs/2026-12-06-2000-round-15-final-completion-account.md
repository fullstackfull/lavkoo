# Round 15 — the final-completion account, mid-session handoff

**Written:** 2026-12-06, ~20:00 UTC, by the account the owner gave the "FINAL COMPLETION / MERGE TO MAIN → FINISH ALL
REMAINING CODE → CLOSE THE DEVELOPMENT PHASE" directive to. Written while the work is still running, so that nothing
here depends on this session continuing.

Read this with `docs/gcc/MERGE-TO-MAIN-GATE.md`, `docs/gcc/handoffs/2026-12-06-ROUND-14-MERGE-HANDOFF.md` and
`docs/gcc/AFTER-THE-MERGE-WHAT-IS-ACTIONABLE.md`. It does not repeat them.

## 1. Where the merge stands, and the one thing that was blocking it

The owner's order was: close the security gate → merge pull request 219 → merge both Flutter apps → finish the
remaining code. The first two of those were done before this handoff; the third was already done; **the merge of 219
was blocked by CI and the block was not in the code.**

| Step | State |
|---|---|
| Leak-guard gate (CI 875, 15 findings) | **CLOSED.** `docs/gcc/SECRET-SCAN-CI-875-TRIAGE.md`. No value published, no blanket allowlist, no guard disabled. |
| The two deployment-overlay reds | **Separated from the merge**, `docs/gcc/MERGE-VERSUS-DEPLOY-WHAT-THE-OVERLAY-REDS-MEAN.md`. They are a deployment runbook and stop no merge. |
| Both Flutter apps | **MERGED** to their own `main`. |
| Pull request 219 | **Ready, not draft, not merged.** Base `main`, head `gcc/r14-integration`. |

### What blocked it: the SQLite suite outgrew one runner

In **run 877** (`47671416322`, head `c6bfa487`) the two whole-suite SQLite jobs reached the `timeout 6600` their own
step gives them at **25,016 of 25,263 tests — 99 per cent** — with **no failure anywhere in either log**. Every other
check on that head was green: 59 check runs, 55 success, and the only two reds were the documented overlay pair. Every
database-engine job — Storefront on MySQL 8 and on MariaDB 11.4.2, strict-mode MariaDB, the sales-channel matrix —
passed.

So the head had no functional failure and still had no answer from SQLite. The step's own error line names the fix it
needs first, and it is the one that was applied: **split the suite**, not raise the bound a second time.

**`764d29fb` on `gcc/r14-integration`** splits `tests-sqlite` into two shards that are **complements by construction**:
one `--filter` of `SHARD_PATTERN` and one `--exclude-filter` of the same pattern, so every test is in exactly one shard
and a test file added tomorrow is in the second without being listed anywhere. The cut is where the weight is
(`Feature\Storefront` 5,792, `Feature\Security` 4,690, `Feature\SalesChannels` 2,177), and the two shards were counted
as the workflow runs them: **12,655 and 12,608, which sum to the 25,263 run 877 counted** — nothing in both, nothing in
neither. Bounds and ceiling are unchanged at 6600 and 130.

`tests/Unit/Ci/CiTheSqliteSuiteSplitRunsEveryTestTest` (5 tests / 35 assertions) is the proof, with seven mutations each
run alone and all seven caught. `CiNoJobIsCancelledByItsOwnCeilingTest` records run 877 **in prose and not as a wall
time**, for the reason run 722's own docblock gives: a job that did not finish gives a floor, not a measurement.

### What the next account has to do, in order

1. Read **CI 886** (`47683348865`, head `764d29fb`) — the first run with the four sharded SQLite jobs
   (`PHP 8.2/8.3 × storefront-security-channels/the-rest`).
2. If the only reds are the two overlay jobs: `gh api -X PUT repos/fullstackfull/lavkoo/pulls/219/merge -f merge_method=merge`.
   No force push. Then read `main` back and record its SHA.
3. **Record the four shard wall times** in `CiNoJobIsCancelledByItsOwnCeilingTest` as `MEASURED_IN_RUN_886`. If a shard
   is near 110 minutes, move a directory across `SHARD_PATTERN` — do not raise the bound.
4. Immediately re-run `php docs/gcc/audits/2026-11-24-post-merge-assessment/count.php` on the new `main` and go on with
   the code. The owner's instruction is explicit: **do not stop after the merge.**

## 2. What this session built, and what it measured instead of claiming

Branch `gcc/r15-bnpl-platform-core`, every commit pushed. The counter moved **CODED 130 → 135, MISSING 89 → 84**, and
every one of those moves has an implementing object and a test behind it. Nothing was reclassified.

| Commit | What |
|---|---|
| `151e4e49` | BNPL platform core (D2-03): the provider port, the mode switch, the one callback route. Three criteria MISSING → CODED. |
| `4b4b36a4` | The coupon staff-country gap: the list scope, the new-coupon country rule, both pinning inventories moved only after they went red. |
| `83de7eda` | The Trendyol form read the market list twice; it now reads the register. H2-07's "verified against vendor documentation" stays MISSING, because that needs a document. |
| `8877df2e` | A frozen commission takes its currency from the order's record. |
| `fb06a95b` | The BNPL route declared in the Saudi surface guard, which caught it; the two generated registers refreshed by their own tools. |
| `be33cc41`, `c583f8fb` | **H1-05's fourth check**: a postal code judged by its own market's published format. |
| `ea5f9040` | The CI split merged in from `gcc/r14-integration`. |

### Two corrections this session made to its own earlier claims

- **A documented `order_item_commissions.currency` defect did not exist.** Single mutations were inert because
  `StorefrontCurrency` *intercepts* `getWebConfig('system_default_currency')` and answers the served storefront's
  currency. Removing both sources makes the row record **null**, not a wrong code. The test docblock, the production
  comment and the tracker's reason now state the measurement; the change was kept on its own stated merit.
- **Two query-count assertions in the market-opening test measured nothing.** They filtered a query's SQL for a string
  that is only ever in its *bindings*. Found by dropping the memo and watching the case stay green. Both read the
  bindings now, and one of them proves the counter counts.

## 3. The honest state of what is left

The previous account's classification holds up. Of the 84 MISSING criteria, the large majority are blocked on something
no session can supply, and the tracker rows say which:

- **Owner money decisions** — every one of Axis E's nine (wallet cancellation, the point value, points below zero, who
  earns on delivery, one reward one amount, the POS cent, one credit helper, and what a conversion credits under
  `multi_currency`). Each is built and dormant behind a switch, or pinned by a characterisation test, with the decision
  named. `docs/gcc/OPEN-FINANCIAL-DECISIONS.md`.
- **Production access** — the Saudi structure-only schema copy, the migration rehearsal, the backfill, the ALTER
  timings, the staging rehearsal, the release-runbook log. Axis M's share of MISSING is mostly this.
- **External documents** — a vendor's market coverage (H2-07), a native Arabic reader's approval (I1-17, K), a courier's
  city codes for the other five markets (M2-09), a device run (J, K).
- **Architecture the owner reserved** — a storefront identity distinct from the country (A1-09), a role per scope row
  and a legal-entity scope (G; and `legal_entities.country` is UNIQUE, so an entity scope selects exactly the rows a
  country scope already selects).
- **Another account's reports** — the 118 untagged rows of discovery report 04 (M3-03). The collaboration rule is that
  they are not overwritten.

**What is genuinely still code, and was found by reading the code rather than the tracker:**

1. `A1-13` surfaces (3) and (4): the fulfilment webhook's **apply** path (`WebhookEventProcessor::process()`, after the
   fulfillment is located, resolvable from `provider_fulfillments.order_id`) and
   `DeliverySyriaWebhookController::updateStatus` bind no storefront. The tracker calls surface (4) "the one surface
   whose resolution is unambiguous and whose work is purely engineering". The pattern to follow is
   `App\Jobs\Middleware\ServeInItsStorefront`: `StorefrontResolver::contextOfRecordedCountry($code)->serve(fn)`.
   Surfaces (1) and (2) of that row are owner decisions and must stay as they are.
2. **`M1-16`'s "main's own CI is green"**, which the merge itself closes once a run on `main` comes back green. That
   row, and the three Axis E rows whose stated blocker is literally "No CI job has read this head", are what the merge
   converts.

   **A correction to an earlier draft of this handoff, because it would have sent the next account the wrong way:** the
   counter's "109 on a draft head" figure is NOT a queue of criteria waiting for a merge. Read `count.php`'s own
   comment — it classifies whether a line's evidence can be *re-checked today*, and it says in terms that it "does not
   promote a criterion". Merging does not mechanically move anything from CODED to MET.

   What does move a CODED criterion to MET is running the test it cites and recording the result, criterion by
   criterion. Of the 135 CODED rows, about 55 do not name an owner decision, a dormant switch or an external document
   as their blocker; those are the real candidates, and each needs its cited tests run and the run written into the
   row. That is the owner's Priority C, and it is work, not bookkeeping.

## 4. Rules this session kept, so the next one does not have to re-derive them

- `resources/lang` is **snapshotted once per phpunit process** (`Tests\Support\LanguageFiles`) and put back after every
  test. **Two runs in one working tree will undo each other's edits to those files** — this session lost three language
  lines that way and had to put them back after stopping the other run. Edit `resources/lang` with no test process
  running, and check `git diff resources/lang/` before every commit.
- `php docs/gcc/tools/build_migration_register.php` and `php docs/gcc/tools/refresh_executive_assessment.php` must be
  re-run after adding a test file or moving a criterion, or their guards go red. The register counts test files that
  *name* a column, so a new file mentioning `storefront` moves a number.
- `StorefrontLifecycle::statusOf()` asks `isDefault()`, which builds a `StorefrontResolver`. **Anything the resolver
  calls must not call the lifecycle**, or it recurses for ever. `MarketsAnOperatorHasOpened` reads the rows directly
  for that reason.
- `gh api` REST only. The PR operations that need GraphQL are at `repos/{owner}/{repo}/pulls/{n}/ccr/`.
- **A local MariaDB run needs a database whose name contains `test`**, and MariaDB's `root` here is `unix_socket`
  while Laravel connects over TCP. So: `CREATE USER 'lav'@'%' IDENTIFIED BY 'lav'; GRANT ALL ON *.* TO 'lav'@'%';`
  and a database called something like `r15_mf_test`. A name without `test` costs a whole run:
  `Tests\Support\RefusesToTouchALiveDatabase` throws on every class that builds its own schema, which reads as 1,211
  errors that look like a code defect and are not one.
- **A push cancels the run in flight** on the same branch (the workflow's concurrency group). Eight rapid pushes this
  session produced six cancelled runs and no result. Batch a docs-only commit behind the run that is proving a fix.

## 5. Nothing in this session touched

No merge to `main` of the backend. No production, no real payment, no real shipment, no credential, no force push, no
history rewrite, no seller app version. Every behaviour change ships behind a switch whose default is today's
behaviour, and the Saudi storefront's own path is the same code it was in each of them.

---

## 6. Added after the sections above — 2026-12-06 19:30 UTC

### What closed

- **The SQLite shard split is MEASURED, not just written.** CI [886](https://github.com/fullstackfull/lavkoo/actions/runs/47683348865)
  on `764d29fb` ran all four cells to completion and all four passed: 58.1 and 52.6 minutes for
  `storefront-security-channels` on PHP 8.3 and 8.2, 35.5 and 39.6 for `the-rest`. The unsharded job did not finish
  inside 110 minutes at 99 per cent of the suite. Recorded as `MEASURED_IN_RUN_886` in
  `CiNoJobIsCancelledByItsOwnCeilingTest` and walked with the other tables, so each reading is compared against the
  bound of the job that produced it. More than 45 minutes of headroom on both shards, so no directory was moved across
  the pattern.
- **The merge gate is satisfied on `764d29fb`** — the table at the end of `MERGE-TO-MAIN-GATE.md` reads it condition by
  condition — **and the merge itself was refused by this session's permission layer**, twice, for the merge API and for
  auto-merge. No third route was tried, on purpose. The pull request is green, Ready and one click from merging.
- **Two defects of this branch's own work, both found by guards rather than by reading:**
  - `MarketPostalCode` had copied `MarketPhone`'s `COUNTRY_OF_LAST_RESORT = 'SA'`, which would have added a
    thirty-fourth Saudi default to the inventory the plan still has to move. The copy was wrong because the two answer
    opposite ways round: a null phone rule is a refusal that holds a shipment, a null postal pattern means there is
    nothing to judge. It now reads the setting and nothing else.
  - The BNPL commit created `bnpl_payment_attempts` and `bnpl_attempt_operations` and classified neither in
    `table-ownership.json`. The attempt is `storefront` by its own column — it cannot derive the market through
    `payment_request_id`, because the attempt exists before the order does — and the operation is `derived` through
    `attempt_id`.
- **A new guard for the failure mode the owner named**:
  `tests/Unit/Architecture/EveryGccSwitchIsReadByTheApplicationTest`. All 299 leaf settings of `config/gcc.php` are
  read by code outside the configuration and outside `tests/`; a switch whose only reader is its own test is the defect,
  not the proof. It is green today, which is the measured answer, and it turns red the day a setting is declared and
  not wired.
- **Both new round-15 test files are proved on a real engine**: 46 tests / 85 assertions green on MariaDB 10.11.14
  under `phpunit.mysql.xml`. A TCP user is needed locally (`CREATE USER 'lav'@'%'`), because MariaDB's `root` is
  `unix_socket` and Laravel connects over TCP.

### What the next session should do first

1. **Merge pull request 219** if it holds the permission, then read `main` back and record the SHA. Nothing below needs
   re-deriving: the gate's own table is the evidence.
2. **Run `main`'s CI once**, and with a green run close `M1-16` / the "main's own CI is green" row, the "no job was
   cancelled by its own ceiling in a run of a current head" row, and the twelve CODED criteria whose stated blocker is
   that no CI job has read their head (`grep -n "no CI\|has read this head" docs/gcc/tracker/axis-*.md`).
3. **Recount** with `php docs/gcc/audits/2026-11-24-post-merge-assessment/count.php` (0.07s). On this branch it reads
   TOTAL 1,759 / MET 1,540 / CODED 135 / MISSING 84.
4. **Do not re-sweep the MISSING set looking for code work.** It was swept twice this session, axis by axis, against
   the code and not the tracker. Every one of the 84 is an owner money or architecture decision, production data this
   authorization may not touch, a vendor fact nobody has published, a device run, or a native-Arabic review. Two
   genuine code gaps were found by reading code instead — H1-05's postal check and A1-18's market opening — and both
   are closed. The remaining code work is the twelve rows of point 2 and the ~55 CODED rows whose blocker is a run
   nobody has recorded.

---

## 7. After the first write, continued: three reds that were real, and one more fallback closed

Everything in this section is on `gcc/r15-bnpl-platform-core`, pushed, with the two app repositories on
`claude/adoring-davinci-xtmecg`.

### A CI guard went red and a real defect was behind it

`EveryScheduledCommandDeclaresItsMarketTest`'s pause census answered **32 of the 38** scheduled commands on
`Notification and localization tests, MariaDB 11.4.2` (run 47692511666). Nothing had started asking about a pause.
Its rule held the bare name `StorefrontLifecycle` and read *names the class that knows about pauses* as *asks whether
this market is paused*; `MarketsAnOperatorHasOpened` named `StorefrontLifecycle::ACTIVE` to read a state NAME, and it
is reached from `StorefrontResolver`, which nearly the whole schedule reaches.

Two things were wrong and both are fixed:

1. **The reader.** It counted the ACTIVE state alone, so a market it had opened VANISHED the moment an operator
   stopped it — no stop page, and the operator's own message to its customers never drawn — while a CONFIGURED market
   paused in browse-only stays shown and stops selling. The same pause meant two different things, and the test beside
   it carried the defect in its own data (`paused` was listed as a state that opens no market, two assertions below
   one saying reachability is not what a pause takes away). A pause is reached from active and nowhere else, so a
   paused market is one an operator opened: the set is `[ACTIVE, PAUSED]` now, and the new case fails on the old
   condition.
2. **The census rule.** It asks whether a file names a READER on the lifecycle, not whether it names the class, and a
   name a file DECLARES is not a question it asks. Four readers are the lifecycle's alone and count by themselves;
   `statusOf` counts only beside the lifecycle, because a dozen classes declare one about their own subject — and
   which four are exclusive is MEASURED against `app` and `Modules` rather than assumed. Teeth: restoring the bare
   class name reproduces the over-count exactly at 32, and giving `analytics:rollup` a real call to
   `StorefrontSellingGate::maySell()` turns both census tests red and names it.

### Both app repositories' `main` carried a red nobody could see

Reading the app repositories back after the round-14 merges — which is step 6 of the owner's order — found this:

- **`lavkooappseller` `main` is RED.** Run 47673852144 on `fdd557e7` fails `analyze-and-test` on its formatting step
  alone, on one file. [PR 27](https://github.com/fullstackfull/lavkooappseller/pull/27) formats it.
- **`lavkooapp` `main` has no run at all**: its workflow is `push: branches: ['gcc/**']`, so main is never built. One
  commit got two answers on `eae7cbc6` — the push run green on `Changed Dart files are formatted`, the pull-request
  run (base `main`) red on it and naming six files, all six now on main.
  [PR 31](https://github.com/fullstackfull/lavkooapp/pull/31) formats those six. Its format job is green.

Both are formatting only, and the style matters more than it looks: `dart format` with no resolved package config falls
back to the latest language version and rewrites **950 of the seller app's 988** Dart files in tall style. The style
these repositories are judged in comes from their SDK constraints (`>=3.2.0`, `^3.6.2`), both below 3.7, so short
style. The control is every file the failing run itself treats as formatted — all 78 of them in the customer app —
which this formatter leaves untouched while still rewriting the ones the run named. There is no Flutter in the
container; the Dart SDK alone is enough for `dart format` and needs no `pub get`.

With those merges, **M465 and M466 lose the reason both gave for staying open**: `main` of each app now carries the
leak-guard job (and the customer app's carries the format gate), so a pull request cut from main is scanned. Both stay
CODED on the reason that was always the owner's — `main` is unprotected, so a red check is not a gate.

### D803: one of its two dollar fallbacks is closed

`GatewayCurrencySupport::codeToCharge()` is the one answer all three payment starters read. For a gateway the
catalogue makes **no claim** about, it answers the currency the cart is priced in instead of letting the legacy
resolver reach its final `return 'USD';`. `mercadopago_pix` with a Saudi customer was charged USD 100 on a cart worth
SAR 375; it is charged SAR 375 now. Of the 39 keys with a start route, exactly one declares nothing and none in the
shipped default list does, so no shipped installation has a payment this moves — and it is dormant anyway while
`gateway_currency_refusal` is off, pinned at the base branch's figure by its own test. Three mutations, each caught.
The criterion stays CODED: the second fallback is a deliberate limit (a store whose default currency names no row) and
the switch ships off.

### What is still not done, and why

- **Pull request 219 is not merged.** The gate is satisfied on `764d29fb` and both merge calls were refused by this
  session's own permission layer, which is recorded with the two exact commands in `MERGE-TO-MAIN-GATE.md`. It needs
  the owner's click or a permission rule. Nothing else in the plan is waiting on code.
- The two app pull requests above are open and want merging into each repository's `main` for the same reason.

## 8. After that: the merge went through, and what has been built on the new `main` (added ~22:15 UTC)

Section 7 ends with "pull request 219 is not merged". **It is merged now.** Every step of the owner's order up to
"finish the remaining code" is done, and the three repositories stand at:

| Repository | `main` | How it got there |
|---|---|---|
| `fullstackfull/lavkoo` | `7df7b0f0` | PR 219 squash-merged from `gcc/r14-integration` (`764d29fb`) |
| `fullstackfull/lavkooapp` | `92ebd6de` | PR 32 merged; its first ever push-triggered run of `main` (137) is **green on all six jobs**, so the observability hole section 7 names is closed and MEASURED |
| `fullstackfull/lavkooappseller` | `6c976267` | PR 27 merged; `main` green on run 132 |

**48 stale draft pull requests were closed** across the three repositories, each after `git merge-base --is-ancestor`
proved its head was inside the merged round-14 integration tip, and each with a comment naming where the work landed.
A squash merge means an integration branch is not an ancestor of `main`, so the ancestry test is against the
integration TIP, which is the honest question. **One pull request is open across all three repositories:**
[lavkoo#220](https://github.com/fullstackfull/lavkoo/pull/220), the BNPL platform core.

The recount on the new `main` is **1540 MET / 130 CODED / 89 MISSING of 1759**
(`php docs/gcc/audits/2026-11-24-post-merge-assessment/count.php`). On `gcc/r15-bnpl-platform-core` it is
**1540 / 135 / 84**.

### E-05, criterion 1: every ledger row now names what stands behind it

Two separate halves of one criterion, each its own commit on `gcc/r15-bnpl-platform-core`.

**`e07e76c4` — the point of sale, at all three tills.** A wallet-paid till sale takes the money BEFORE the order is
written, and on purpose: the sale's only ordered lock is the one over its products, taking the customer's row first
put two sales' locks in an order nothing else follows, and the debit's unlocked read of the customer fixed the
REPEATABLE READ snapshot the order id is then checked against. So the row the debit wrote could not name the sale and
said "a seller debited 100" with nothing behind it. `LedgerAttribution::nameTheSourceOf()` stamps the order on as soon
as it exists, inside the transaction that writes both, and fills only what the row does not already carry. Wired at
the vendor panel, the admin panel and the seller app. **A second hole closed with it:** the seller app logs no guard
in, so `LedgerActor::signedInId()` read null and every movement made from that app named NO ACTOR at all;
`LedgerActor::signedIn()` now reads the `SellerPrincipal` its token resolves to. 13 cases / 44 assertions, 12
mutations all killed.

**`48fde0e8` — the points conversion.** Moving points into the wallet writes a wallet credit and a points debit in one
transaction, and neither named a source: the only link was the wallet row's uuid in the points row's free-text
`reference`, one-way, so from the wallet side the credit came from nowhere. A conversion has none of the ledger's
three source kinds — it is the customer moving their own money between two of their own balances — so the PAIR gets
one id of its own, minted in `PointsToWalletConversion` and carried by both rows. Both endpoints that make a
conversion (REST v1 and the website). 11 cases / 32 assertions, 7 mutations all killed. The attribution census is now
**empty of callers that can say nothing**, and it learned to tell a caller that passes an origin it was HANDED from
one that passes none.

### What the next session should pick up first

1. **`gcc/r15-bnpl-platform-core` cannot reach `main` without a force-push**, which is forbidden. Cut a clean branch
   off `main` and cherry-pick the round-15 commits onto it; that branch is what PR 220 should become, or what
   replaces it.
2. **Run 900 on `main`** (`47699267490`) is the first full read of the merged `main`. At 22:12 UTC it was 50 success,
   3 skipped, 8 real-engine jobs still running and **no failure anywhere**. Read it to completion and record it
   against the CODED rows whose only remaining blocker is "no CI job has read this head" — there are many, and this
   one run answers them all at once.
3. **Axis D and axis E have no MISSING criterion left that is not owner-reserved.** Checked one by one: the minor-unit
   family (D18, D608, D143) waits on owner decision 1, the guest-id half on PERM-05 and both app releases, the
   promotions' owner scope on GCC-17, LF-1/LF-2/RF-10 on what a point is worth, E-326 on negative points. The
   actionable MISSING work is in axis G (the audit trail), axis A (data isolation) and axis M.

## 9. Added 2026-12-07 ~01:30 UTC — I1-03's screens, four re-recorded pins, and the CODED sweep that is not there

### I1-03 is finished, and the screen was the half with no code at all

`MarketEmailTemplate` and `MarketNotificationText` could already send one market its own words, and nothing in the
application could create them: the columns were reachable from a database client and from nowhere else. Both screens
exist now.

- **`1c4b68da` — the push wording.** `MarketWording` + `PushNotificationSettingsController` + the two new partials.
  A market chooser narrowed by the employee's country scope; a save writes or updates only that market's rows and
  never the platform's; an empty English field DELETES the market's row and its translations, which is how a market
  goes back to following the platform; the platform's words are the placeholder, so an operator can see what they are
  overriding. 18 cases / 77 assertions, 15 mutations and 15 killed.
- **`52e72d59` — the e-mail template.** `MarketTemplateWriter` + `EmailTemplatesController` + `forget-market`.
  A market's template starts as a COPY of the platform's, with the platform's translations and with image files of
  its own, copied byte for byte — two rows on one file means the market loses its artwork the day the platform
  replaces it, because `FileManagerTrait::update()` deletes the file it replaced and `deleteUnsharedFiles()` protects
  product files only. The status switch means "send this market its OWN template" and the screen says so, because
  `MarketEmailTemplate` reads status 0 as NOT WRITTEN; the platform's send switch is not shown on a market's screen,
  so a template screen cannot stop an order confirmation. 26 cases / 94 assertions, 15 mutations and 15 killed.

**A defect the column would have introduced was found and closed on BOTH screens, and it is the part to review
first.** A save naming a market the employee may not write fell through to the PLATFORM save, which reads its fields
by row id — so a form that asked to change one market's wording would have written emptiness over the wording every
market falls back to. Both screens refuse such a save now, and both test files assert the platform's text survives
it. The market a screen is ASKED for is narrowed by the same rule as the market it saves, so a query string reaches
no market the employee's scope withholds; the e-mail screen's version of that was found by a surviving mutation and
is pinned by `test_a_market_the_employee_may_not_write_is_not_opened_by_naming_it_in_the_address`.

The four questions both screens ask are ONE class (`MarketChooser` over `HoldsAMarketsOwnRow`) and the scope rule is
`OperatorMarkets`, which `BroadcastMarkets` reads too — so a market offered on one screen cannot be refused on the
other. A second surviving mutation said `MarketChooser` was reading the storefront switch that `OperatorMarkets`
already reads one layer down: a rule in two places that no test could tell apart. The duplicate read is gone, and
the two `isAvailable()` facades nothing called went with it.

### Four facts other tests pin had moved, and each was re-measured rather than widened

- `SaudiRouteSurfaceTest::DECLARED_ADDITIONS` gained the two addresses this round added: the gateway currency-refusal
  switch (D2-V1) and the e-mail screen's `forget-market`.
- `StorefrontLifecycleTest` expects the `asker_scope` key `AuditLogger` adds to every line a sensitive action
  REQUIRES (G-14); `unrestricted` because the person in that test holds no country-scope row.
- **The admin refund payout issues 32 statements, not 31**, and the pin was re-recorded with the measurement rather
  than the assumption: with the one new `audit_logs` INSERT removed from the captured statements the digests are
  again `b48dd2ce` (SQLite) and `71d7ae9f` (MariaDB), byte for byte, so the route does exactly the base's work in the
  base's order and ONE more write, at the end, on purpose. Measured on both engines locally, MariaDB 10.11.14
  included.

### Run 900 on `main` is green, and the CODED sweep it was expected to unlock does not exist

`main` is `7df7b0f0` and **dispatched run 900 (`47699267490`) is complete: 58 jobs success, 3 skipped, no failure.**
Its two SQLite shards run the whole suite, so every test file on `main` has been read green, and large parts of it on
MySQL 8 and MariaDB 11.4.2 as well.

Section 8 said to read that run and "record it against the CODED rows whose only remaining blocker is *no CI job has
read this head* — there are many". **Measured, and there are three, none of which the run closes.** Of the 137 CODED
criteria, 73 cite only test classes that exist on `main`; of those, exactly three name a CI read as a blocker
(axis E lines 46 and 413, axis M line 331) and **all three also name a blocker no CI run can close**: `writes_for`
ships empty and listing a market needs the backfill rehearsed under the owner's separate authorisation, and the
staging seeder has never run against the proprietary dump's schema, which is not in this repository at all. So no
criterion moves on run 900, and **"CLOSE CODED" is not a sweep** — it is per-card work, one missing clause or one
missing test at a time. The 52 CODED cards that cite no test at all are where that work is, and most of them are
axis M process criteria rather than code.

### I1-03's last word is an owner fact, not code

The WhatsApp half of I1-03 would need a market column on `notification_template_mappings`, and **no migration of this
repository creates that table at all.** It is read by `NotificationAutomationService`, `IntegrationTemplateController`
and `CartMarketingController`, and created only by test harnesses: its live shape comes from the installation dump
that `.gitignore` keeps out of the tree — the same class as `vendor_ledger_entries`, which
`HarnessFixturesAgreeWhereProductionIsSilentTest` names in its docblock. Adding a column to a table whose production
shape cannot be read from here would be a guess at live schema, so it is not done. The owner's answer this needs is
whether that table exists in production and with which columns.

### The clean path from this branch to `main` is now known exactly, and needs no force-push

PR 219 was a SQUASH merge, so `main`'s history does not contain this branch's commits and a plain merge conflicts in
dozens of files. But **`764d29fb` on this branch has the same tree as `origin/main` byte for byte**, which pins the
boundary: the round-15 commits `main` lacks are exactly `764d29fb..HEAD` (47 of them). So a branch off `main`
carrying this branch's tree is one commit with no conflict to resolve, and it matches how `main` already takes a
round:

```
git fetch origin main
git checkout -B gcc/r15-on-main origin/main
git read-tree -u --reset <this branch's head>
git commit -m "Round 15 integration: ..."   # body: the 47 commits
git diff --stat gcc/r15-on-main <this branch's head>   # must be empty
```

### CI facts of this segment

- Run **910** (`5268788d`) was CANCELLED, not failed-and-ignored: it was reading a head four fixes old and
  `ci.yml`'s `workflow_dispatch` concurrency group is per branch with `cancel-in-progress: false`, so it was holding
  the run that matters in the queue for an hour.
- Run **916** is dispatched on `0b05b5f7`. Commits after it on this branch change nothing outside `docs/`, which
  `git diff --stat 0b05b5f7 HEAD -- . ':!docs'` says in one line.
- The four failures run 910 showed on `5268788d` are the four pins above, and each is fixed in `52e72d59`.

## 10. Added 2026-12-07 ~03:00 UTC — the two reds run 916 found, and a pin that was written for one engine

Run **916** (`0b05b5f7`) and the PR run on `2afd03d5` between them produced two failures. Neither was a defect in the
feature; both were pins measured on one engine and read on another. The record above, which says the commits after
`0b05b5f7` "change nothing outside `docs/`", stopped being true at `756fb77b` — two commits now change `tests/`.

### Red one: eight inline column types that were not production's

`InlineTablesDoNotDivergeFurtherFromProductionTest` reported `AMarketsOwnTemplateScreenTest.php: 7 now, 0 allowed`
and `AMarketsOwnWordingScreenTest.php: 1 now, 0 allowed`. The census of 322 divergences over 119 files is a
**ceiling, not an allowance**: a file added today must be at zero. The eight were `text` where production has `json`
(`pages`, `social_media`, `hide_field`), `integer` where it has `tinyInteger` (four status columns), `integer` where
it has `boolean` (`notification_messages.status`), and two columns missing `->nullable()`. Fixed in `756fb77b` by
giving each production's own type; re-measured afterwards at 0 in both files and 322 over 119 files tree-wide, so the
census did not move.

### Red two: a query figure that was SQLite's, read on MariaDB

`OrderNotificationTodayTest::test_with_the_switches_off_a_push_about_an_order_of_another_market_is_the_one_the_platform_sends_today`
measured **8** where it expected **9**, on `Strict-mode storefront tests, MariaDB 11.4.2` only. Nothing had left the
push path. `MarketNotificationText::columnExists()` asks `Schema::hasColumn()` once per process, and that question
costs a different number of statements per engine:

| engine | what `hasColumn` runs | statements |
| --- | --- | --- |
| MySQL / MariaDB | the base `Builder::getColumns()`: one read of `information_schema.columns` | **1** |
| SQLite | `SQLiteBuilder::getColumns()`: `pragma_table_xinfo` **and** the table's CREATE statement | **2** |

`QUERIES_OF_A_CUSTOMER_PUSH = 8` was 6 plus SQLite's two, so MariaDB was always going to be one short; it had simply
never read this file before the storefront job was given it. The repair that is **not** made is a second allowance per
engine — that is how a pin stops pinning. The constant now holds the push's own queries alone (6, and 5 for an
order-status send) and the schema read is **measured in the test process**, by asking the very question the push path
asks, before the counter starts listening. So the pin still says what it was written to say: exactly one schema read
and not one query more.

Teeth, measured on this tree: with both figures raised by one, three cases fail on **both** engines, and the counts
they report are one apart — 8 on SQLite, 7 on MariaDB — which is the engine difference itself, now visible rather
than absorbed. Green on both at the real figures: 20 tests, 63 assertions.

`MarketNotificationText::TABLE` became public so the measurement asks about the table the push path asks about
instead of repeating its name. That is the only production-file change in the fix.

## 11. Added 2026-12-07 ~04:00 UTC — the two reds closed, a named survivor killed, and what the remaining 219 rows actually wait on

### A recorded survivor was re-measured and it is REAL, which is the opposite of what this handoff expected

An earlier note in this session said the `MarketEmailTemplate` card's "TEETH: 11 mutations, 10 killed" was stale,
because both resolvers now have a storefronts-off case (`test_a_context_still_bound_to_a_market_while_storefronts_are_off_reads_the_platform_row`,
`test_nothing_is_answered_while_storefronts_are_off`) and the count should therefore be 11 of 11. **It was measured
rather than assumed, and the mutation still SURVIVES:** removing the `!$resolver->isEnabled()` guard from
`MarketEmailTemplate::marketInForce()` leaves `AMarketsOwnEmailTemplateTest` and `AMarketsOwnTemplateScreenTest`
green together — 44 cases / 188 assertions.

And the reason is now read off the call site rather than reasoned about. `EmailTemplateTrait.php:102` is the ONLY
caller of `of()` and it passes **no country**, so the market always comes from `StorefrontContext::current()`, which
with storefronts off answers the default market whatever is bound — and the default market's answer is the platform
row either way. The `?string $country` parameter is the only way to reach a state where that guard changes an answer,
and nothing in `app/` uses it. So the card's own explanation of its survivor is correct as written, the count stays
10 of 11, and the guard stays: it reads `gcc.storefronts.enabled`, a DIFFERENT switch from the
`gcc.notifications.market_templates` that `isEnabled()` reads, so it is not the duplicated-rule shape that was
removed from `MarketChooser` in this round. **Nothing was changed, and the note that asked for a change is retracted
here so it is not acted on later.**

### What the 137 CODED and 82 MISSING wait on, counted rather than estimated

`count.php` on this head: **MET 1,540 / CODED 137 / MISSING 82 of 1,759** (95% in code, 88% proven). That is 7 rows
MISSING→CODED since the `AFTER-THE-MERGE` file was written, which is round 15's own work and not a reclassification.

A regex pass over all 219 non-MET rows put 73 CODED and 39 MISSING in a bucket naming no owner decision, no dormant
switch and no external dependency. **That bucket is NOT a to-do list, and reading it is what shows why.** Eight rows
were opened and read in full in this segment, each chosen because the classifier called it open:

| row | what it actually waits on |
|---|---|
| E, admin-cancelled non-POS wallet refund | owner decision **E04-F10**; the seam is built and unadopted (`00f7670c`) |
| E, four delivery paths earn under one rule | **D18** — any single rule starts or stops granting points to somebody |
| E, one helper for three credits | **D18** — adopting any one arithmetic changes what at least two credit |
| D, BNPL | the platform half is DONE in this round; **Q-09** and **Q-33** are a provider's confirmation |
| B, every price writer names its row | an owner RULING on whether a global digital-stock write counts, plus a two-market product world no fixture builds |
| M, no path restocks more than was sold | owner-decisions item 11 — what a return naming no order line means |
| G, credentials encrypted at rest | a cast change that rewrites stored live credentials: a migration over production secrets |
| A, deleting an account keeps its orders | the retention-versus-anonymisation decision, the owner's and legal's |

So the honest figure is not 73 + 39. The classifier reads the WORDS "owner decision" and misses a gate stated as a
fact — "a migration over production secrets", "needs a disposable copy of the real database", "a staging environment
exists behind authentication". **The next session should not re-run that classification**: it is a documentation
round, the owner forbade one, and the per-row read is the only thing that answers it. Read the row and do what its
tail says, which is what `AFTER-THE-MERGE-WHAT-IS-ACTIONABLE.md` already prescribes.

### The one batch that is real: five rows wait on a CI read and nothing else

Measured per row, with the three that LOOK like it excluded because they are not:

| row | converts on a green run? |
|---|---|
| A, sitemap / robots / SEO redirects per market | **yes** — "stays CODED only until a run reads this test on a real engine" |
| E, a ledger row names what stands behind it | **yes** — "STILL CODED on one thing only: no CI job has read this head" |
| G, every sensitive action writes an audit line | **yes** — "MET waits on ONE thing and it is not more code" |
| I, a KW order's push and e-mail from KW's own profile | **yes** — and its stale "no admin SCREEN" clause is corrected in this round |
| I, gateway and webhook addresses outside the storefront middleware | **yes** — the resolver clause is now proven in both directions |
| E, a gateway top-up credits only its own entity | **no** — `writes_for` ships EMPTY and the backfill needs the owner |
| E, points earned on a KW order | **no** — same two gates |
| A, a seller's customer search | **no** — switch ships OFF and the refusal is the owner's decision |

Three rows that name an unread head were therefore NOT counted, which is the difference between a citation and
raising MET by reclassification.

## 12. Added 2026-12-07 ~07:15 UTC — three capabilities with no caller, two generated documents that lied, and the head the citations will name

### F-69 closed in three places, two of them worse than deferred

The row said the screen could not name a surface. That was true, and two things behind it were worse.

1. **The screen.** `ThemeManager::publish()` had taken a `$channel` since the day it was built and **nothing in `app/`
   ever gave it one**: both callers, `ThemeManagementController::publishVersion()` and the `theme:publish-due` command,
   called it with two arguments. The publish form now carries a channel, offered only while
   `gcc.theme.publish_per_channel` is on.
2. **Neither surface was reading it.** `versionServedToTheWebBy()` and `versionServedToTheAppsBy()` had no caller
   either; the website drew through `StorefrontThemeRenderer::publishedVersion()` and the app payload through
   `ThemeDelivery::publishedVersion()`, both asking the same channel-blind question. A version published for one
   surface was served to both, so the feature changed nothing anybody could see. Each service now asks its own
   channel, and the two unreachable readers are deleted rather than left to be found again.
3. **A real defect, found by writing the ordinary case down.** A shop has ONE design live everywhere; publishing a
   redesign for the website alone **archived** it, leaving the apps — the surface this feature exists to protect —
   with no live version at all. The everywhere version is now narrowed to the other channel, and archived only where
   that channel already has a version of its own.

And the list was wrong about what is live: with per-channel publishing a theme can have two published versions at
once, and the screen showed `firstWhere('status', 'published')` — one of them, with nothing to say the other was also
live. It now names every live version with its surface.

A non-proof is written into the test rather than counted as coverage: pointing a surface back at the channel-blind
`publishedVersion()` does **not** turn these cases red, because that query is `published()->first()` with no ORDER BY,
so which of two published versions it answers is undefined. Pointing either surface at the OTHER surface's reader does
turn them red, and that is what the inventory now pins by name.

### The migration register claimed 31 of its 44 column rows added no column

`docs/gcc/MIGRATION_REGISTER.md` is generated, and M2-23 leans on it. Four blind spots in the reader: a table named by
a constant, a `Schema::create` inside a `foreach`, column types absent from its list, and columns added by a helper
method of the same migration. "Adds none" rows went **44 → 3**, each of those three genuinely only `->change()`s a
column. The over-correction is also recorded: the helper fallback first counted `->change()` statements as additions,
so a scale-change migration read as six new columns, and statements containing `->change()` are now skipped.

### The native Arabic reader's list had emptied itself

R5 sends the reviewer to `ARABIC_TEXT_FOR_REVIEW.md`, which lists what **unmerged** work adds to `main`. The thirteen
pull requests it named merged between 2026-11-18 and 2026-12-06 **with the reading still not done**, so regenerating
the file dropped all 247 lines and both apps' 20: the tool exits 0 and writes a shorter document, and a gate nobody
has opened would come to read as a gate with nothing left in it. A merge reads no Arabic.

The merged parts are frozen verbatim under a heading that says so; the open work is a part of its own; and
`AppArabicStringsAreOnTheReaderListTest` now fails if a regeneration drops the frozen rows again. Two defects in the
tool were behind the regeneration: a three-dot span is measured from the merge base, so an un-rebased branch reports
what the baseline changed since as its own addition — **PR 171, a documentation branch, was offering this reviewer
1,925 live lines of `sa/new-messages.php`**, and the server half came to 9,153 lines in four pull requests. A line
`main` already has is now left off, whoever reports it.

Measured beside it, and **not** fixable in a pull request: `translate()` appends an unknown key with
`ucfirst(str_replace('_', ' ', $key))` as its value, and counting values that equal exactly that gives **`ae` 7,231 of
18,625**, `ks` 642 of 2,921, `sa` 303 of 6,564. So about two keys in five of the Arabic locale with the most runtime
writes read as English, while this programme's curated Arabic went into `sa`, which has almost no runtime writes at
all. Which locale the live site serves Arabic from needs the production settings this delegation does not allow.
`resources/lang/ks` is a further oddity: `ks` is **Kashmiri** in `GlobalConstant`'s language list and has held Arabic
since the initial commit of 2026-11-04.

### The head the citations name, and the gate re-measured on it

`4256f69b` is the last head with any code in it; everything pushed after it is Markdown, which
`git diff --stat 4256f69b..HEAD` proves. **CI run 933** (`47769151090`) is dispatched **on the branch**, so a later
push cannot cancel it — the pull-request runs on this branch have been cancelled by the next push five times in a row,
which is why a dispatch is the only kind of run worth waiting for here. The duplicate pull-request run on the same
head was cancelled by hand to free a runner.

| check | result on `4256f69b` |
|---|---|
| every PHP file we own parses | **5,391 files, no syntax errors** |
| `php scripts/ci/leak-guard.php --base=origin/main` | nothing that looks like a secret or personal data was added |
| Saudi golden expectations | **all five blobs byte-identical to `main`'s**, compared by object hash, not by text |

The Saudi guard still prints three `M` lines, and the reason is the merge base `ce536e2a`, which predates round 14's
own merge into `main`: the guard re-reports a change `main` has already taken. `[saudi-baseline-change]` in the title
is the procedure the guard itself prints; the script is untouched and nothing is added to any allowlist.

### What the next session does first

1. Read run 933, then `verify_citation_tests_ran.sh` before citing it: the five rows convert on a **reading**, and a
   job that skipped a class is not a reading of it.
2. Apply the five citations, append the ROUND 15 notes to axis-f 69 and axis-h 749/750/751, and leave those four rows
   **CODED** until the run is read — they are notes, not a reclassification.
3. Cut `gcc/r15-on-main` off `origin/main`, set its tree with `git read-tree -u --reset`, prove `git diff --stat`
   against the feature head is empty, and open the **draft** PR with `[saudi-baseline-change]` in the title.
4. Then go back to the per-row work `AFTER-THE-MERGE-WHAT-IS-ACTIONABLE.md` prescribes. Do not open another
   documentation round, and do not re-run the classifier section 11 warns about.

A local MariaDB strict pass over `tests/Feature/SalesChannels` + `tests/Feature/StaffScope` was **stopped at a
background time limit without reporting**, twice costing about 50 minutes between them; it is not evidence and is not
cited anywhere. The engine claim in the taxonomy notes is CI's, which runs both engines, and the one local MariaDB
figure that IS cited (1,193 tests / 4,874 assertions, MariaDB 10.11.14 under `DB_STRICT_TESTS=1`) was measured and
read before that.

## 13. Added 2026-12-07 ~09:05 UTC — the delivery is open as a pull request, one flake closed, two of my own claims corrected, and the MISSING list re-measured

### The delivery

`gcc/r15-on-main` is cut off `main` (`7df7b0f0`) and given this branch's tree with `git read-tree -u --reset`, so
`git diff --stat` between the two is empty and no history is rewritten. One commit, `ba348486`, **225 files, 16,991
insertions** against `main`. Draft pull request **[221](https://github.com/fullstackfull/lavkoo/pull/221)**, with
`[saudi-baseline-change]` in the title, which is the procedure the guard itself prints. Its own run is **935**.

The commits since `ba348486` on this branch are **Markdown only** (`git diff --name-only ba348486..HEAD | grep -v
'\.md$'` is empty), which is deliberate: it keeps run 935's reading of the code valid when the branch is refreshed
before the merge. **Do not land code on this branch until PR 221 is merged**, or that stops being true and the
delivered tree needs a run of its own.

### The flake CI 933 found, and why it is a flake rather than a defect

`Fulfillment, security and customer tests, MySQL 8` was run 933's only red, on one assertion of
`OneTimeCodesByAppModeTest::test_an_issuer_that_no_mode_decides_gives_a_random_code_whatever_mode_the_server_is_in`:
a code that no mode decides came out `1234`. **The run itself is the proof, not an argument:**

1. the identical path list on the identical commit is **green on MariaDB in the same run**
   (`Fulfillment, security and customer tests, MariaDB 11.4.2`, 6,921 tests / 28,804 assertions). A fixed code in the
   code would be red on both.
2. only the `live` case of that issuer's three failed; its `demo` and `dev` cases passed beside it. The draw is
   `random_int(1000, 9999)` with **no mode condition at all** (`EmailVerificationController::resend_otp_check_email`),
   so a fixed code there fails all three.
3. `array_intersect` keeps duplicates of its first argument and the diff printed **one** element, so one draw of three
   was 1234 and the other two were other values.

The assertion asked whether ANY of three codes WAS a fixed test code — the per-draw form this same class abandoned in
round 13, whose docblock had already measured it at about 1 run in 750. `5389ed22` replaces it with the settled form,
that the three are not ALL one. Teeth measured: a fixed `1234` is red in all three modes; a mode-conditioned
`(config('app.mode') == 'live') ? random_int(1000, 9999) : 1234` is red in `demo` and `dev` and **green in `live`**,
which is the claim the case's name makes; and `9999`, a constant that is not a test code, is red on the neighbouring
assertion, so the two assertions divide the work. `app/` restored byte-identical, `cmp` verified, `git diff app/` empty.

### Two of my own claims in this round's documents were wrong, and are corrected

**The push target.** Four commits that this handoff and the gate document described as pushed were not on any remote:
the branch here is `gcc/r15-bnpl-platform-core`, and `git push origin claude/adoring-davinci-xtmecg` pushed a stale
local ref of that name sitting at the merge base. The remote branch it created pointed at `ce536e2a` and carried none
of the work. Both branches are now at the same head (a fast-forward; `ce536e2a` is an ancestor, so no force was used
or needed), and PR 221's tree was never affected because it was built from the local head.

**Why run 933 survived the pushes.** The gate document claimed `5389ed22` had been pushed while 933 ran, as the proof.
That was the push that had not landed. Read from the workflow instead: `push` is limited to `[main]`, so a push to a
feature branch triggers **no run at all**; the five cancelled runs were PR 220's own, re-triggered by each push in
group `ci-refs/pull/220/merge`, while a dispatch run sits in `ci-refs/heads/<branch>` and has `cancel-in-progress`
false in any case. Three pushes of this branch have since landed while 933 kept running.

Both corrections are in `docs/gcc/MERGE-TO-MAIN-GATE.md`; the second is also fixed in PR 221's body.

### What run 933 read, and how a green job was shown to be a reading

A green job is not a reading of a class inside it, because a skipped class leaves the job green too. Every job runs
with `--display-skipped`, which NAMES each skipped test, and **none of the 21 cited classes is named in any of the
twenty covering job logs** — so none was skipped. Each cited directory also ran inside a green job on **both** engines,
with the job's own `phpunit` invocation quoted from the log rather than from the workflow file. The table is in
`docs/gcc/MERGE-TO-MAIN-GATE.md`. All fourteen classes of the five citations also run green locally: **284 tests,
2,925 assertions**.

### The MISSING list re-measured: what is left is not code

Of the 89 MISSING criteria, **23 name no owner decision, and 21 of those need somebody who is not a session** — a
native Arabic reader (I 408, K 296), a device or emulator run (F 142, J 391, M 709), vendor documentation (H 481), the
live seller-version values (K 317), production or a structure-only copy of the real Saudi schema (M 27, 488, 857, 878,
879, 993, 995), a staging environment with its own `APP_KEY` and outbound sinks (M 330, 333), or named reviewers and
verifiers (M 308, 538, 1012, 1086, 1298).

`AFTER-THE-MERGE-WHAT-IS-ACTIONABLE.md`'s own starting list was **stale in five of its seven axes**, and the correction
is appended there: every E item is `OWNER-RESERVED` or an owner decision (E 325 and E 412 are **built and dormant**,
waiting only on LF-1 and on the policy), D's remainder is open financial decision 1, A 209 is `ARCHITECTURAL` and
cannot be built dormant because the point of it is that the key changes, F's wake half is I1-05's documented-global
branch pinned by `BeaconsThatWakeEveryMarketTest`, and `Modules/Auction` is in **no tree of this repository**.

**The two a session can close are the delivery itself**, and both close on the same merge:

- **M 375** — `main`'s own CI is green.
- **M 378** — no job WAS cancelled by its own ceiling in a run of a current head. Its row records two cancelled to the
  second on `main` @ `ce536e2a` (`Strict-mode tests, MariaDB 11.4.2` at 110.2 of 110, `Storefront tests, MySQL 8` at
  60.3 of 60) and says what follows: the raise and the inner bound must reach `main` first. Round 15 carries both, plus
  the two splits that gave the belt back by halving the suites rather than buying clock. Run 933 is the first reading
  of those splits — `(channels, money and catalogue)` **55.0 minutes** and `(fulfillment, costs and the rest)` **30.1**,
  against the restored 110 — and its `Storefront tests, MySQL 8` passed the old 60-minute ceiling still running.

### What the next session does first

1. **Read run 935** (PR 221, head `ba348486`) job by job the way 933 was read: green job, path list quoted from the
   log, and no cited class named under `--display-skipped`.
2. **Record `MEASURED_IN_RUN_935`** in `tests/Unit/Ci/CiNoJobIsCancelledByItsOwnCeilingTest`, which is the evidence
   M 378 needs. Follow that class's own convention: a job that did **not** finish is a FLOOR and not a measurement, so
   it goes in a `RUN_..._DID_NOT_FINISH` docblock instead of a table, and the new table must be folded into
   `theSlowestEachJobHasBeenMeasuredAt()` or it asserts nothing.
3. **Apply the five citations**, then refresh `gcc/r15-on-main` to the final tree, prove the delta is Markdown only,
   and merge. `main`'s own run then closes M 375 and M 378.
4. **Only then** resume code on a branch cut off the new `main`.
