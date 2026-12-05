# Reading the documents instead of believing them: 46 criteria of axis M, and what re-measuring found

**Tree:** worktree of `gcc/r9-m`, cut at `34e1ee85` (`origin/gcc/r8-integration`). **Engines:** SQLite (PHP 8.3.6) and MariaDB
10.11.14 over `/run/mysqld/mysqld.sock`, database `pharmacy_testing_m`. **Nothing here was run against production, no migration was
run anywhere but that throwaway database, and no application file, migration, CI workflow or switch was changed.**

## Why this was done

Axis M stood at **160 MET / 120 CODED / 35 MISSING of 315 — 51% proven, the lowest of the thirteen axes.** The 120 CODED was the
largest pool of unproven work anywhere in the programme, and it split cleanly in two:

- 63 criteria about CODE, nearly all of which are CODED *deliberately*: the criterion is about a production change, an operator's
  hands, a real server or a device, and the card says in so many words why no test in a repository can see it. Those were left alone.
- 57 criteria about DOCUMENTS — the twelve dated Discovery-01 reports, the owner's charter and its three narrower approvals, the
  release plan, the pull-request guide, the handoffs, the two coverage-gap registers. Every one of them was CODED for the same
  reason: **the document existed and nothing read it.**

That second pool is where this round went. These documents are *dated artifacts that may not be rewritten* — which is exactly why
nothing was checking them, and exactly why something must: a document nobody checks and nobody is allowed to rewrite is the one that
gets edited quietly.

## What was built

Nine guard classes, 58 tests, 347 assertions, all green on SQLite PHP 8.3.6 and on MariaDB 10.11.14, all in `tests/Unit/Ci` and
`tests/Unit/Architecture`, which three CI jobs already run.

| Guard | Reads | Criteria |
| --- | --- | --- |
| `EveryDiscoveryReportStatesItsBaseAndItsUnknownsTest` | the twelve reports: base SHAs, limits-and-UNKNOWN section, evidence log, Arabic share, identifiers in Latin | M3-13, M3-15 |
| `ReportOneTagsEveryFindingAndCountsThePzerosTest` | report 01: sections 1/3/4/7, all 16 findings tagged and cited, the P0 table recomputed | M3-01 ×3 |
| `TheDiscoveryMatricesStillResolveAgainstTheMergedTreeTest` | reports 02, 03, 04, 08: the dependency graph, 76 ownership rows, 252 classified components, the impact matrix | M3-02 ×3, M3-03, M3-04 ×4, M3-16 |
| `ThePlansAndRegistersStillSayHowAndWhatIsOpenTest` | reports 05, 06, 07, 09, 11: nine phases, thirteen axes, the risk counts, 46 questions, the three-column lineage table | M3-06, M3-07, M3-10, M3-11 ×3 |
| `TheCharterStillSaysWhatItGrantsAndWhatItKeepsTest` | the charter and the three Phase 0 approvals: both halves of the grant | M3-06, M3-10, M3-11, M3-12, M3-16, M3-17 ×2 |
| `EveryGccSwitchShipsOffUnlessItIsDeclaredOnTest` | `config/gcc.php` as source: 66 boolean switches | M3-14 |
| `NoTestReachesALiveProviderTest` | the whole test tree against 29 provider endpoints | M3-10 |
| `TheCurrentDocumentsNeverClaimMoreThanTheyShowTest` | the guide, the release plan, the handoff, the two app audits | M3-13 ×2, M3-14 ×2, M3-16, M3-18 ×2 |
| `TheProposalsAndTheGoNoGoAreStillMarkedForWhatTheyAreTest` | reports 03/04 section 4, report 12, both dated gap registers | M3-05, M3-12, M3-15 |

`ImplementationRoadmapTest` was EXTENDED rather than duplicated (report 10's summary table, phase 0 and the ten production rules), and
`tests/Support/ReadsTheDiscoveryReports` was extracted once three classes needed the same reader.

**Axis M: 160 → 206 MET of 315. 51% → 65% proven. Platform: 1,319 → 1,365 of 1,758 (75% → 78%).** Every figure printed by
`php docs/gcc/audits/2026-11-24-post-merge-assessment/count.php`, never typed.

## The two checks worth more than the criteria they close

**`NoTestReachesALiveProviderTest`.** The charter grants isolated runs "with fake/mocked providers and no live financial/shipping/
customer interactions" and the release plan states every provider call in the tests is faked. Both were claims. The guard reads all
1,000-plus test files against the 29 real provider endpoints — MyFatoorah, Paymob, Trendyol, Amazon SP-API live *and sandbox*, Noon,
M5AZN, LogesTechs, SSLCommerz, SQS, FCM, Google Translate, Firebase identity, the Saudi national address service. 84 files name one
and fake it; five name one and are declared by name with the reason each is not a request. Its second rule is what keeps the first
true: every host in `config/` must be classified as an endpoint or as documentation, so a new provider cannot arrive without someone
deciding which it is.

Three limits of it, each found while building it and each written into the test:

1. only literal hosts are seen;
2. **seven of the endpoints are in no config at all** — `fcm.googleapis.com` is written into `app/Utils/Helpers.php:488`,
   `translate.googleapis.com` into `app/Utils/language.php`, the Firebase and social sign-in hosts into their services. That is the
   more dangerous half, because no review of the configuration would have found them;
3. `app/` and `Modules/` hold about a hundred more absolute hosts, nearly all the upstream product's catalogue of unused SMS and
   payment gateways. Classifying those is a job of its own.

**`EveryGccSwitchShipsOffUnlessItIsDeclaredOnTest`.** Dozens of tests assert "the switch ships off" for the switch they are about. A
NEW switch arrives with its own tests and nothing anywhere asked whether it arrived off — and one `true` in a two-thousand-line
config, under a sixty-line comment, is how the dormancy this whole programme rests on would end. All 66 boolean switches must default
false except two declared by name, each carrying at least 300 characters of reasoning beside its own line.

## Re-measurements: three recorded figures were wrong, and one check was the wrong instrument

- **M3-02, "the map is still true of the merged code (git diff --stat 7f42777 origin/main: 7 files, all docs or CLAUDE.md)".** That
  diff is now **2,026 files and 309,575 insertions**: `main` has since absorbed `gcc/development`. A file count never told anyone
  whether the map held. What does, and what the guard now checks, is that every backend file the edge table rests on is still in the
  tree and still long enough to hold the cited line: 15 of the 21 edges cite a `lavkoo` file and all 15 resolve.
- **M3-15, the dated gap registers.** The card said 149 and 137 gap rows; counting the rows whose first cell is a gap id gives **146
  and 137**. The floor is what can be counted the same way twice.
- **M3-01's tag figures** (VERIFIED on 40 lines, INFERRED on 3, UNKNOWN on 18) are line counts and say nothing about coverage. The
  guard counts the FINDINGS instead: all 16 of section 3 carry a tag and an evidence citation.
- **M3-09's third criterion needed no new code at all.** The appendix tests written earlier already assert the mapping from built work
  to phases, with every cited path, migration, test and switch resolved against the tree. They were never cited against the criterion.

## Two criteria deliberately left CODED after re-measuring, and one gap for the owner

- **M3-17, "each owner approval precedes the work it enables."** The recorded half is now proven — each approval carries `2026-11-12`,
  says it is APPROVED and says what it does not approve. The ORDER is a statement about git history, and a CI clone is shallow, so
  asserting it in a unit test would either pass vacuously or fail on a legitimate checkout. It belongs to a tool that reads history.
- **M3-17, "README, STATUS and CLAUDE.md no longer contradict the charter."** They almost do not. `docs/gcc/README.md` **line 41**, the
  GCC-20 paragraph, still ends `Discovery only; no application-code changes approved`, against the charter's section 3 item 2, which
  names GCC-20 among the code a session may write on an isolated branch. Lines 4 and 33 of the same file already mark the
  discovery-only wording historical. **Not corrected here on purpose:** it is a sentence about WHAT IS APPROVED, and rewriting it
  would widen a recorded authorization on a session's own judgement. **This needs the owner**, or a correction that keeps GCC-20 behind
  G0 for merge and release while saying isolated-branch work is covered by the charter.
- **One row of report 04 carries no class of the five:** `Delivery Syria`, whose cell reads `قرار مالك` (an owner decision), and it is
  not in `REUSE_CLASSIFICATION.md`'s Unknown register either. Declared in the test by name with that cell, so a SECOND row deferred to
  the owner fails: "the owner decides" is a sentence anything can be given.

## The measurement that is not a criterion: `Http::preventStrayRequests()`

`NoTestReachesALiveProviderTest` is a grep. The complete proof that no test reaches a provider is
`Http::preventStrayRequests()` in the base `TestCase`, which turns a stray request into a failure at runtime. It is **not** enabled,
and here is what was measured before deciding that:

- **Zero** test files call the `Http` facade without either `Http::fake()` or `Http::preventStrayRequests()`.
- **182 of the 241** files that fake already call `preventStrayRequests` themselves.
- The remaining **53 test files** that fake WITHOUT preventing — the ones that could rely on an unmatched URL answering an empty 200 —
  were run with the prevention injected into the base `TestCase`: **1,348 tests, 8,967 assertions, 0 failures, 7m38s.**
- **`tests/Unit` whole, with it injected: 2,818 tests, 755,957 assertions, 0 failures, 68 skipped, 2m25s.**
- A run of the WHOLE suite with it injected was started and stopped after 3,953 of 23,551 tests. It showed **one failure, at position
  ~502 of `tests/Unit`** -- and the `tests/Unit` run above, with the same prevention, passes that same position. The whole-suite run
  had foreground runs of mine going in the SAME WORKTREE at the time, which is the likely cause; it is recorded rather than explained
  away.
- So the prevention is measured as safe for `tests/Unit` entire and for every `tests/Feature` file at risk, and NOT measured for
  `tests/Feature` as a whole (about 20,700 tests). The base `TestCase` is left as it was.

**Next session:** add `\Illuminate\Support\Facades\Http::preventStrayRequests();` to `Tests\TestCase::setUp()` and run
`tests/Feature` with nothing else running in the worktree. If it is green, enable it: that turns M3-10's criterion from a grep into a
runtime guarantee, and it is the only thing that would catch a provider reached through a Guzzle client, `curl` or
`file_get_contents` rather than the `Http` facade.

## What was NOT done, and why

- **The 35 MISSING criteria of axis M were re-read and 33 of them wait on the owner**, not on an engineer: a staging environment, an
  authorised structure-only copy of the Saudi schema (P0-C), production facts (H-0), branch protection, the restricted security annex,
  review outcomes, device runs, the closure of the 222 SEC rows. Round 8's reading of this still holds.
- **M2-19, "the ALTER time is measured on EVERY engine in use."** The runbook records MySQL 8.0.46 with 200,000 products and says
  plainly that MariaDB 11.4.2, the pilot's engine, has not been run with the migration. This container cannot be given 11.4.2, so the
  gap cannot be closed from here; a 10.11.14 reading would be a different engine and is not a substitute.
- **M3-08's two criteria** (each threat class appears in the Discovery risk register; test axes exist for the classes) would need a
  per-class mapping from the nine classes to the `R-` ids of report 05 and the `A` axes of report 09, added to `THREAT_MODEL.md`.
  Three of the nine classes have no axis of their own and webhook mixing is covered only by baseline package B15, so the mapping is an
  audit judgement rather than a reading. **It is left for someone who will make that judgement deliberately rather than guess it.**

## How each guard was proven to have teeth

Thirty-one failures were produced deliberately, one per claim, and read before the guard was committed: a base SHA altered, a limits
heading renamed, a report machine-translated, an evidence log removed, a finding's tag struck, a P0 category row deleted so the rows no
longer summed to the stated total, C7 removed from report 12, an edge's citation pointed at a renamed controller, a VERIFIED tag
struck, a subsystem section deleted, a class cell set to a sixth word, the do-not-touch list emptied, `country_id` proposed where the
report refuses it, a migration phase deleted, a test axis removed, a P1 count changed, the options struck from a question, a production
cell set to VERIFIED, the merge-and-push boundary struck from the charter, `G0 remains OPEN` removed, the Saudi-routes sentence removed,
`disposable` removed from permission 4 alone, an approval's non-goals line struck, a switch flipped to a true default, the reasoning
above `at_the_till` cut to one line, the default country changed to `AE`, a new test naming `ksa.paymob.com` with no fake, a provider
host added to `config/` and classified as neither, the fakes removed from a support file, "nothing is merged or deployed" struck from
the guide, and `faked` reworded to `replaced` in the release plan.

Six readings had to be CORRECTED because the first version of a guard was wrong, and each correction is recorded in the test that
carries it. They are worth listing, because every one of them is the kind of false reading that gets a guard deleted instead of
trusted:

1. a section runs to the next heading **of its own depth** — report 07's nine phases are `###` under section 2, and the first reader
   called that section empty;
2. `.` and `s` together swallow the document: `/^## 1\..*$(.*?)/ms` matches to the last newline in the file;
3. report 11 numbers its limits heading (`## 6. حدود …`) where the other eleven write it bare;
4. a 20-character floor on a recommendation called Q-08's complete answer (`الخيار (أ).`) empty;
5. `disposable` read over the whole of section 3 passed on the word in the test permission after it was deleted from the migration one;
6. the MFA reasoning sits above `'mfa' => [`, a line further up than the `'required' =>` that reads the switch, so a reader stopping at
   the first non-comment line called the best-documented switch in the file undocumented.
