# Handoff — round 19: the push is restored, and the repository now carries its own map

Written 2026-12-12, after the owner's "RESUME DEVELOPMENT + INSTALL THREE TOOLS + SAVE
EVERYTHING TO GITHUB" instruction. Everything below was read back from GitHub, not from
this session's memory.

## 1. The last pushed commit, confirmed from GitHub

| | |
|---|---|
| Repository | `fullstackfull/lavkoo` |
| Branch | `gcc/r19-finish-the-remaining-code` |
| Last code commit **when this was written** | `5b2b4cc1007da73f10be59e8862d0b4559de0cd9`, then `e223b295` which corrects it |
| Branch tip **now** | see Appendix 3 at the end, which names it and confirms it against the remote |
| Confirmed with | `gh api repos/fullstackfull/lavkoo/git/ref/heads/gcc/r19-finish-the-remaining-code` |
| Remote HEAD | the commit that adds this handoff, the branch tip after the push that carries it |
| Pull request | [228](https://github.com/fullstackfull/lavkoo/pull/228), draft, base `main` |

The 403 that blocked every push since 8 December is gone. The push that cleared it was a
fast-forward, `8fcf0495..679bebc7`, 112 commits, no force and no history rewrite; the
graphify commits followed it. PR 228 read 146 commits and 535 changed files immediately after
the first push, and `origin/main...HEAD` is now 555 files, 50,024 insertions, 5,162 deletions.
Local HEAD and remote HEAD were compared character by character after each push.

Nothing is left unpushed. `git status` is clean.

## 2. The work that is finished

The two passes that were stranded locally are now on GitHub.

**`b9bb74f0` — the admin till and a seller's goods (pass 86).** Twenty-two Storefront
failures were not defects: five test worlds sold a seller's product at the admin till, which
the code refuses by design (task #193's rule). The worlds were corrected to build the
counter's goods under the till they sell at, through a new
`BuildsPosSaleWorld::theCountersGoodsBelongToTheShopOf($tillClass)`. One query-count pin
moved 26/25/26 → 25/26/26 on measured SQL. `docs/gcc/MIGRATION_REGISTER.md` was regenerated
because the new test files move its counts.

**`679bebc7` — a discount that is not a figure (pass 87).** Both product forms answered a
500 instead of a refusal when the posted discount was a word, because Laravel runs an
`after()` closure even when the field's own rules have already failed, and the closure
handed the word to `getDiscountAmount()`, which is typed `float`. A physical product with no
discount at all crashed the same way. Closed by one owner of the posted discount,
`app/Http/Requests/Concerns/ReadsThePostedDiscount.php`, which both forms now use in place
of six open-coded `getDiscountAmount()` calls, and by `discount_type => required|in:percent,flat`,
whose two messages reuse keys that already exist in all seven locales, so the change adds no
word and no Arabic line. The same pass made the preview-file read honest
(`$this->file('preview_file')`, not `$this['preview_file']`) and lower-cased the extension
before comparing it, so `payload.PHP` is refused where it was accepted.

**`5b2b4cc1` — the map of this repository.** The three tools the owner asked for are
installed, and the one that produces shareable files now has those files in the repository.

## 3. The three tools, and what each one actually does here

| Tool | State | Note |
|---|---|---|
| `cc-plugin-you-should-know@builtin` | enabled | `claude plugin list` shows it enabled. |
| `handoff@kha-marketplace` | installed (user scope), configured | Marketplace `KHAEntertainment/marketplace`; the plugin is pinned to `https://github.com/KHAEntertainment/handoff.git` at ref `v0.2.1`. `thresholdPercent` 80, `autoCompact` true. |
| `graphify` (`graphifyy` 0.9.129) | installed, built, committed | `uv tool install graphifyy`; the binary lands at `/root/.local/bin/graphify`, so a shell needs `export PATH="$HOME/.local/bin:$PATH"`. |

The handoff plugin's source was read before it was trusted: `hooks/hooks.json` is
`{ "modules": ["./register.ts"] }`, and `register.ts` watches how full the context is and
asks the agent to write a handoff, then queues a compaction. It touches no git, runs no
shell command and writes nothing itself. Its handoff path is `~/.claude/handoffs/<session>.md`,
**outside the repository**, so it dies with the container: a plugin handoff is not a
substitute for this file, and the repository handoff stays the deliverable.

## 4. The map, and how to use it

`graphify-out/` is 354 MB on disk and almost all of it is cache. What is committed is the
text half:

- `graphify-out/GRAPH_REPORT.md`, 269,437 bytes: 3,169 named communities, openable by a reader.
- `graphify-out/.graphify_labels.json` and its signature: the community names themselves, so a
  rebuild's `graphify cluster-only . --no-viz` reuses them instead of paying an LLM to invent
  them again.
- `graphify-out/.graphify_build.json`: nineteen bytes recording that the build was code-only.

**`graph.json` is NOT committed, and the reason is a gate, not its size.** The sequence, in
full, because the next session should not repeat it:

1. 123 MB raw is over GitHub's 100 MB file limit, so an archive is the only candidate.
2. One 6.7 MB `graph.json.gz` is reported by leak-guard as `binary-not-scanned`: the guard
   expands a `.gz` and subjects it to every content rule, but refuses one that expands past
   8 MB, and this expands to 123 MB. A file nobody read is not a file that is clean, and an
   allow entry for an unread 123 MB blob is the hole the guard's own comment warns about.
3. Nineteen parts of under 7 MB each answer that -- every byte then goes through the content
   rules, and leak-guard passes. Measured, and the restore was proved byte-exact with `cmp`.
4. But `arabic-review-guard` reads the whole branch as ONE diff with `--text`, and has its own
   8 MB budget. This branch's text diff is 3,901,370 bytes; the parts take it to 11,009,286,
   and the guard stops running rather than reporting anything. A gate that cannot run is worse
   than one that complains.

Making it run again means changing the gate, which is the owner's call. Two ways, both cheap:
leave `*.gz` out of that guard's diff -- leak-guard still expands and reads every byte, and
nothing in an archive is rendered to a customer -- or land the archive on `main` in a change of
its own, after which no later branch diff carries it. **Until the owner picks one, a session
rebuilds the map, which costs nothing:**

```
uv tool install graphifyy && export PATH="$HOME/.local/bin:$PATH"
graphify . --no-viz --code-only
```

AST only, no API key, no cost; `.graphifyignore` is in the repository, so the rebuild is the
narrow 77,656-node graph and not the 170 MB one. Then `graphify def NAME`,
`graphify callers NAME`, `graphify tests NAME`, `graphify outline FILE`,
`graphify query "<question>"` -- all of which were driven here against this build, including
against a copy downloaded back from GitHub with `gh api … -H 'Accept: application/vnd.github.raw'`
and compared byte for byte before the archive was withdrawn.

`.gitignore` takes the whitelist form for this directory (`/graphify-out/*` and four
negations), so nothing graphify writes reaches the repository unless it is named: the 215 MB
extraction cache, `manifest.json` (keyed to this machine's mtimes), the analysis and
partition caches, `.graphify_root` (an absolute path) and `cost.json` all stay out, and so
will any file a later version of the tool adds.

`.graphifyignore` keeps the vendored front-end out of the graph. Without it the first build
indexed `public/assets`, `resources/assets` and 459 minified libraries and came to 170 MB
and 120,197 nodes; the narrowed build is 123 MB and 77,656 nodes of this repository's own
code, with 233,503 edges.

The three hooks `graphify install --project` wrote into `.claude/settings.json` were
hardened before they were committed. Each is now
`command -v graphify >/dev/null 2>&1 && graphify hook-guard <kind> || true`, so a clone
without the tool installed runs none of them, and no git operation, test or push depends on
the tool being present.

The map holds node names and `file:line` locations, never values. Three secret-shaped
patterns matched by name — `DB_PASSWORD` (a workflow and gate-script variable),
`APP_KEY` (one wait script) and `client_secret` (an Amazon connector test name) — and each
was read and confirmed to be a name.

## 5. The last test results

Pass 87, run locally on PHP 8.3.6 / PHPUnit 11.5.55, from the directory list
`docs/gcc/tools/which_tests_name.php` produced for the changed files:

| Shard | Result |
|---|---|
| `tests/Feature/{Catalog,Storefront}` | 6,650 passed, 6 skipped, 37,471 assertions, 0 failed |
| `tests/Feature/{Security,StaffScope}` | 5,680 passed, 29 skipped, 40,779 assertions, 0 failed |
| `tests/Unit/Localization` | 18 passed, 47 assertions (the key-spelling census) |
| `tests/Unit` (pass 86) | 3,206 passed, 151 skipped, 829,454 assertions, 0 failed |
| New test of pass 87 | `ADiscountThatIsNotAFigureIsRefusedNotCrashedTest`, 18 passed, 30 assertions |
| Pinned test of pass 87 | `AnOversizedReadyFileIsRefusedByOneLimitTest`, 7 passed, 11 assertions (3 of them red before the fix, proved twice) |

The four non-test gates are green on the pushed tree: `leak-guard`,
`arabic-review-guard`, `language-files-unchanged`, and `documentation-only-change`, which
prints `false`.

**CI:** run `48957518127` is queued on `5b2b4cc1` as this is written. The run on `679bebc7`
(`48955249430`) was cancelled by the concurrency group when the graphify commit landed, so
`5b2b4cc1`'s run is the one to read. The last real red on this branch remains
`Fulfillment + security tests, MySQL 8` on `05e728af` (run 48179846798, job 147879955064);
105 MET rows and E-06's five criteria (`axis-e:135–139`) are waiting on a green run.

## 6. The files this round changed

Pass 86 (`b9bb74f0`): `tests/Support/BuildsPosSaleWorld.php`,
`tests/Support/BuildsOrderMoneyRowCurrency.php`, four
`tests/Feature/Storefront/*` worlds, `tests/Feature/Security/OneTimeCodesComeFromASecureSourceTest.php`,
`docs/gcc/MIGRATION_REGISTER.md`, `docs/gcc/EXECUTION_STATE.md`.

Pass 87 (`679bebc7`): `app/Http/Requests/Concerns/ReadsThePostedDiscount.php` (new),
`app/Http/Requests/ProductAddRequest.php`, `app/Http/Requests/ProductUpdateRequest.php`,
`tests/Feature/Catalog/ADiscountThatIsNotAFigureIsRefusedNotCrashedTest.php` (new),
`tests/Feature/Catalog/AnOversizedReadyFileIsRefusedByOneLimitTest.php`,
`docs/gcc/EXECUTION_STATE.md`.

Graphify (`5b2b4cc1`, then `e223b295`): `.gitignore`, `.graphifyignore` (new), `CLAUDE.md`,
`.claude/CLAUDE.md` (new), `.claude/settings.json`, `.claude/skills/graphify/**` (new, 132 KB),
`graphify-out/GRAPH_REPORT.md`, `graphify-out/.graphify_labels.json(.sig)`,
`graphify-out/.graphify_build.json`, and two reasoned entries in
`scripts/ci/leak-guard-allow.json` for the withdrawn archive's blob, which stays in the history
of a branch that may not be rewritten, and for the label cache's one line, where a community
hash reads as a telephone number.

## 7. The work that is not finished

**Waiting on a green CI run, not on code:** 105 MET rows and the five criteria of E-06
(`axis-e:135–139`). Read run `48957518127` first.

**Measured, provable, and not yet closed** — each of these was found by a census that is in
the tree, so the evidence is reproducible:

1. The preview-file branch still names a fixed 10 MB where every other upload asks
   `getFileUploadMaxSize()`. Deliberately left out of pass 87 to keep that commit to one
   subject.
2. Three walk-in cart labels collide: `rand(10, 1000)` as a cart name, three times.
3. 956 nullability divergences between fixture and production columns
   (`tests/Unit` census reports them).
4. 1,198 keys with no translated text in any locale; the wording is the reader's, not a
   branch's, so this is an owner decision, not a defect.
5. `paid_amount_is_less_than_total_amount` is missing from `ae` and `es`.
6. `ProductUpdateRequest::messages()` declares `code.min` for a rule the form does not
   apply.

**Not started, and still forbidden without separate owner approval:** merging into `main`
outside the standing pre-approval's conditions, production deploy or release, production
database access, real payments or shipping, credentials rotation, force-push, and any seller
app version change. G0 remains open.

## 8. The first executable step for the next session

```
cd /home/user/lavkoo
git fetch origin && git status
uv tool install graphifyy && export PATH="$HOME/.local/bin:$PATH"
graphify . --no-viz --code-only
gh api repos/fullstackfull/lavkoo/actions/runs/48957518127 --jq '.status, .conclusion'
```

If that run is green, flip the 105 MET rows and E-06's five criteria against it and cite
the job ids. If it is red, read the failing job's log and fix what it names.

Then take item 1 of §7 — the fixed 10 MB in the preview-file branch — which is a single
narrow change with a test already beside it
(`tests/Feature/Catalog/AnOversizedReadyFileIsRefusedByOneLimitTest.php`), and continue
through §7 in order.

No secrets, credentials or production values appear in this handoff.

---

## Appendix 1, added the same day: the eight commits that landed after this handoff was written

This handoff was written at `e223b295`. The work did not stop there, and a reader who takes the
table in §1 as the current tip will be eight commits behind. Confirmed from GitHub with
`gh api repos/fullstackfull/lavkoo/git/ref/heads/gcc/r19-finish-the-remaining-code`, which answers
`f9ac9294bade6b7426ca701b0f158e495fca6971`, character for character the same as `git rev-parse HEAD`
in this checkout. Every push was a fast-forward; none was a force.

| SHA | what it closed |
|---|---|
| `e15467fe` | this handoff itself |
| `89da0502` | a pass-87 fixture let a column be empty that production refuses to leave empty |
| `5917fe94` | the sixth till world sold a seller's goods at the admin till, and lost two wallet assertions |
| `c8d810a7` | four product forms, six ways of refusing an upload: one owner, and the limit the server really has |
| `e08a36c3` | a knowledge graph is not a file to deploy by hand, and the green before it meant nothing |
| `9dd7151a` | a counter named by chance: the new tab that opens holding the last customer's goods |
| `c51768d3` | the seller app's upload rules are the inline ones, and they asked the size nothing at all |
| `f9ac9294` | seller API v2 bounded a product code by nothing, and three of the four seller paths named the wrong sentence for its length |

**The four gates were run on each of them after the commit, and were green each time:** `leak-guard.php
--base=origin/main`, `arabic-review-guard.php --base=origin/main`, `language-files-unchanged.php`, and
`documentation-only-change.php --base=origin/main` (which must print `false`, and does).

**What CI says about the tip, read rather than assumed.** Two squares are red on `f9ac9294` and both are
the overlay pair, which examines a deployment method and not this code; the numbers and the reasoning are
in `../MERGE-VERSUS-DEPLOY-WHAT-THE-OVERLAY-REDS-MEAN.md` §8, and pull request 228 carries one comment
saying the same, so that a reviewer opening the checks tab is not left to work it out from the logs. The
engine reds seen one commit earlier, on `9dd7151a` — Catalog on MySQL 8 and on MariaDB 11.4.2, and
strict-mode — are **one** error repeated three times: `SQLSTATE[42S22] Unknown column 'setup_by'`, from a
test fixture that builds `stock_clearance_setups` with 7 of the columns the migration declares. It is
invisible on the local SQLite engine, because SQLite reads a double-quoted identifier that resolves to
nothing as a string literal, and Laravel's SQLite grammar double-quotes identifiers — so a `where` on a
column that does not exist matches nothing instead of raising. That fix is the next commit on this branch.

**One CI habit worth keeping.** `.github/workflows/ci.yml` cancels in-progress runs for the same ref when
the event is `pull_request`, so on a branch that is pushed often *every* run is cancelled by the next push
and none ever finishes. A `workflow_dispatch` run sits in a different concurrency group and survives
pushes. Dispatch one deliberately when a full reading is wanted:
`gh api -X POST repos/fullstackfull/lavkoo/actions/workflows/ci.yml/dispatches -f ref=gcc/r19-finish-the-remaining-code`.

---

## Appendix 2, added later the same day: five more commits, and the tip is `74400bfa`

Appendix 1 ends at `f9ac9294` and is itself behind. Confirmed from GitHub with
`gh api repos/fullstackfull/lavkoo/git/ref/heads/gcc/r19-finish-the-remaining-code`, which answers
`74400bfa2ee030fe68f695514e5739110d2fdbef`, character for character the same as `git rev-parse HEAD` in
this checkout. Every push was a fast-forward; none was a force.

| SHA | what it closed |
|---|---|
| `042fdedf` | a column the catalogue fixture never declared: silent on SQLite, and the one error that failed three CI jobs |
| `721cdd4d` | the handoff named a tip eight commits old, and the overlay reds now have their numbers |
| `d9404bfc` | four seller API prices were bounded by their character count, and the discount arithmetic ran before the refusal |
| `120d8fe6` | a word cleared a coupon's minimum purchase by sorting after a digit, and the share of it was a 500 |
| `74400bfa` | a word was a valid exchange rate, and the census that should have caught it reads the wrong side |

The four gates were run on each after the commit and were green each time. `042fdedf` is the fix Appendix 1
names as "the next commit on this branch": the three engine reds were one missing fixture column, and the
nullability census moved with it (956 divergences to 955, 708 laxer to 707, 201 files to 200).

**Each of the last three is the same shape, and a reader taking this branch over should expect more of
them.** A figure arrives from a form or an app, nothing asks what it is, and PHP 8 then either compares it
as text or refuses to do arithmetic on it:

* `d9404bfc` — `min:`/`max:` measure a string's LENGTH unless the rule set also names `numeric`,
  `integer`, `decimal` or `digits`. Four seller API prices named neither.
* `120d8fe6` — a non-numeric string compared with a numeric one is compared as TEXT, so `'abc'` cleared a
  minimum purchase of fifty and was then divided by a hundred, which is a TypeError.
* `74400bfa` — the same text comparison let `'abc'` through a `<= 0` guard and into
  `currencies.exchange_rate`, the figure every price on the storefront is multiplied by.

**Two censuses now cover the family from both sides, and each has a register that must account for every
line it prints:**

| census | what it reads | register |
|---|---|---|
| `docs/gcc/tools/which_figures_are_asked_for_without_a_bound.php` | a field a validator NAMES with no bound on what it may hold (28 lines) | `tests/Unit/Ci/EveryUnboundedFigureIsAccountedForTest` |
| `docs/gcc/tools/which_figures_are_bounded_by_their_length.php` | a figure bounded by its character count rather than its value (0 lines) | `tests/Unit/Ci/EveryFigureBoundedByItsLengthIsAccountedForTest` |
| `docs/gcc/tools/which_posted_figures_no_rule_set_names.php` | a posted value USED as a number where no rule set names it (55 lines) | `tests/Unit/Ci/EveryPostedFigureNoRuleSetNamesIsAccountedForTest` |

The third is new in `74400bfa` and has 48 lines in its `NOT_YET_READ` list: each is a site to read, not a
defect that has been proved. **The first executable step for the next session** is the top of that list,
and the measurement is already done for it — see the clearance-screen entry below.

**What is known and waiting, measured rather than suspected:**

1. A posted figure handed straight to `currencyConverter(float|null $amount = 0)` is a TypeError on a word,
   and five clearance sites do exactly that: `Admin/Promotion/ClearanceSaleController::updateDiscountAmount`
   (:213 guard, :230 call), the Vendor twin (:223, :239, and :210 for the array form), and
   `RestAPI/v3/seller/ClearanceSaleController` (:164, :113, :234). The admin guard is
   `if ($request['discount_amount'] <= 0)`, which a word passes. All three screens then call
   `StockClearanceProductService::checkConditions`, which compares the figure three more ways — so one bound
   before that service runs closes four census lines at once. Read
   `Vendor::updateClearanceConfig`'s `ClearanceSaleSetupRequest` first: if it already bounds the field, its
   rules are the answer to copy.
2. The rule-set census has a second blind spot of its own: it reads only `'key' => 'rules'` pairs inside an
   array literal, so a rule written as an ASSIGNMENT — `$result['exchange_rate'] = [...]`, which is how
   `CurrencyAddRequest` writes its conditional rule — is invisible to it. Teaching it that form will change
   its count and therefore its register, which is why `74400bfa` left it alone.
3. 955 fixture/production nullability divergences; 1,198 keys with no translated text (the owner's wording
   decision, not a branch's); `paid_amount_is_less_than_total_amount` missing from `ae` and `es`; and
   `POSService::UpdateSessionWhenCustomerChange()` overwriting a held counter's lines when it renames one,
   which `9dd7151a` closed at the naming end and which needs an owner design decision at the renaming end.

**CI, read rather than assumed.** Dispatch run **48980058396** is on `d9404bfc` — the first run that reads
both `042fdedf`'s fixture column and `d9404bfc`'s price bounds — and was still running when this was
written: 9 jobs green, 17 in progress, 34 queued, 5 skipped by design, **zero failures**. The run before it,
48977478779 on `c51768d3`, reached 14 green with zero failures and survived two pushes, which is what proves
the dispatch habit Appendix 1 describes. Neither run covers `120d8fe6` or `74400bfa`; those two were
verified locally (14 and 12 tests, each red before the fix and green after, plus the net's own file list) and
want a run of their own.

**The one standing instruction this does not relax:** announce no push, merge or test as successful before
reading its result.

---

## Appendix 3, added 2026-12-12 afternoon: nine more commits, the tip is `8b9b8630`, and what the live CI run actually said

Appendix 2 ends at `74400bfa` and is itself behind by nine. The last CODE commit is `8b9b8630`; the branch tip is
the commit that carries this appendix, one beyond it, which is the same convention section 1 uses. `93af4df3` was
confirmed from GitHub with `git ls-remote origin gcc/r19-finish-the-remaining-code`, which answered
`93af4df3d7bf3910673f62431c2be07e349af77a`, character for character the same as `git rev-parse HEAD` in this
checkout. At `8b9b8630` the branch is **170 commits ahead of `origin/main`**, 171 with this appendix. Every push was
a fast-forward; none was a force.

| SHA | what it closed |
|---|---|
| `ad51ac58` | the execution log skipped nine passes, and this handoff's tip was five commits old |
| `caa4a325` | a clearance discount that was not a number reached a typed converter, and the judge was written twice |
| `821341af` | a cart worth nothing was divided by, and the two figures divided into it were never asked what they were |
| `2f3e669b` | a word was a valid extra discount at both tills, a negative one was added, and both refusals said the other thing |
| `87887e59` | four upload refusals were shown as the humanised key — the CI red of run 48980058396 |
| `555ad6de` | a till quantity was asked for three different ways, so a word 500ed all three |
| `ff7d6ce3` | whether a word was a cart quantity was decided by the shelf figure's first digit |
| `93af4df3` | a loyalty screen promised 3.75× what the wallet paid, and a word in its box was a 500 |
| `8b9b8630` | the two live reds of run 48980058396: the register my own test file moved, and the other half of the 966 flake |

The four gates were run on each after the commit and were green each time. Every pass has its section in
`docs/gcc/EXECUTION_STATE.md` (passes 97 to 103), with what was measured rather than assumed.

**The shape Appendix 2 told the next reader to expect did keep coming, five more times** — `caa4a325`,
`821341af`, `2f3e669b`, `555ad6de`, `ff7d6ce3` — and the useful news is that the net is now nearly through it.
`which_posted_figures_no_rule_set_names.php` opened at 55 lines and reports **41**, with 25 still unread, and
its register records why each of the 16 answered ones is answered, with a file and line. What is left is no
longer one family: three `ChatController::list offset` rows and two price filters are READS; `CouponService`,
`PayoutService` and `GatewayRefundLink` are money; the rest are stock and catalogue figures.

### CI, read rather than assumed — and the reason the dispatch run looked stuck

Appendix 2 cited dispatch run **48980058396** on `d9404bfc` as still running with zero failures. **It finished
with six failing jobs, and that is the honest reading of it:**

| job | failure |
|---|---|
| Tests, SQLite (PHP 8.3 and 8.2, the-rest) | `MigrationRegisterIsCompleteTest` + the four upload keys |
| Strict-mode, MariaDB 11.4.2 (fulfillment) | `MigrationRegisterIsCompleteTest` |
| Marketplace and ledger, MySQL 8 | `NoSaudiLiteralReachesAKuwaitiOrderTest` |
| Notification and localization, MySQL 8 and MariaDB 11.4.2 | the four upload keys |

Three distinct causes, all now closed: the four upload keys by `87887e59`; the register, which my own new test
files had moved, and the Saudi-literal red, both by `8b9b8630`. That second one was a **flake in the guard's own
question** — `order_group_id` is `rand(1000, 9999) . '-' . Str::random(5) . '-' . time()`, and
`9667-NTeo6-1797085156` begins with 966. `9966-bkJmw-1796389904` had already failed CI the other way round
and been "fixed" by requiring a run to BEGIN with the dialling code; both halves are the same mistake, that
four digits are not a telephone number, so the bound is now a phone number's LENGTH and both ids are pinned.

**A newly measured fact about this branch's CI that Appendix 2 did not have.** `workflow_dispatch` runs sit in
group `ci-refs/heads/<branch>` with `cancel-in-progress: false`, which means a second dispatch does not cancel
the first — **it queues behind it**. Run `48985685656` on `87887e59` showed `pending` with **zero jobs for
over fifty minutes** and looked broken; it was simply waiting for `48980058396` to finish. So the dispatch
habit buys a run that survives pushes, at the price of one run at a time, and dispatching again while one is
live achieves nothing. Meanwhile every `pull_request` run here is still cancelled by the next push:
`48985678661` (`87887e59`), `48986686158` (`555ad6de`) and `48988127053` (`ff7d6ce3`) were each cancelled that
way, the last of them 65 jobs in.

**Nothing on this branch is yet proved green by a completed run on a current head.** The last three commits
were verified locally — 46, 52 and 24 tests, each red before its fix and green after, plus the mechanical net's
own file list on each (159, 820 and 434 tests). That is what the next session should get: one dispatch run on
the tip, read to completion.

**The two deployment jobs are expected red and are not code defects.** They compare the deployed baseline
`93551da3` with the branch and report that 16 of 352 files are DELETIONS an overlay cannot perform —
`app/Console/Kernel.php`, `app/Exceptions/Handler.php`, the unregistered observers, `routes/test.php` and the
rest — plus 9 under `Modules/` that need `--outside`. That is the job doing its job.

**The one standing instruction this does not relax:** announce no push, merge or test as successful before
reading its result.

## Appendix 4, added 2026-12-12 evening: three more commits, the tip is `0b14e571`, and the net's one stale red

Appendix 3 named `8b9b8630` as the last code commit and was written on the commit after it. Three commits have
landed since, so Appendix 3's tip line is now behind by three in exactly the way its own opening sentence
describes. The last code commit is `0b14e571`; the branch tip is the commit that carries this appendix, one
beyond it. `0b14e571` was confirmed from GitHub with `git ls-remote origin gcc/r19-finish-the-remaining-code`,
which answered `0b14e5710cdfd36d83648c8ea6133f84d84cb54f`, character for character the same as
`git rev-parse HEAD` in this checkout. At `0b14e571` the branch is **173 commits ahead of `origin/main`**, 174
with this appendix. All three pushes were fast-forwards; none was a force.

| SHA | what it closed |
|---|---|
| `fdf6d492` | the execution log skipped eight passes, and Appendix 2 claimed a green run it had not read |
| `08d366e5` | four chat lists answered the LAST chat when asked for the first, and 500d on a word |
| `0b14e571` | fourteen list routes handed a word to the paginator, and page one was a 500 |

**What the two code commits share.** Both are the same defect in two populations. A posted `offset` or `limit`
that no rule set named reached `array_slice()` or `->paginate()`, where PHP 8 raises a `TypeError` on a word
(measured: `array_slice($a, 'banana' - 1, 2)` is `Unsupported operand types: string - int`) and SQLite and MySQL
alike refuse a bare `OFFSET` with no `LIMIT` (measured: `General error: 1 near "offset": syntax error`). The
difference between the two commits is which rule set is correct. The four chat lists already required paging
elsewhere in their own controller, so they got `PagedList::PAGE_RULES` and `SIZE_RULES`. The fourteen have
never asked for either field, and `->paginate(null, ..., null)` is fifteen rows of page one — read from
`vendor/laravel/framework/src/Illuminate/Database/Eloquent/Builder.php:1116`, not assumed — so requiring them
would have refused calls that work in production today. Those got two new constants,
`PagedList::PAGE_RULES_WHERE_PAGING_IS_OPTIONAL` and `SIZE_RULES_WHERE_PAGING_IS_OPTIONAL`, which differ from
the required pair in one word, `nullable` for `required`, and a test asserts exactly that one-word difference so
the pair cannot quietly diverge. The measurement the choice rests on is a test that stayed GREEN in the red run:
with the fix stashed, asking the coupon list for no paging at all already answered 200.

**The sweep is now a test, not a script.** `test_no_method_hands_an_unbounded_posted_figure_to_a_paginator`
walks every method body in `app/` and `Modules/` for seven sinks — `->paginate($request`, `'page', $request`,
`array_slice(...$request`, `->skip`, `->take`, `->offset`, `->limit` — and reports 14 before the fix and 0
after. A wider sweep, for any method reading `$request->offset` or `$request->limit` with no bound, reports
**70 methods**; the other 56 are not paging at all (a coupon usage limit, a barcode label count) and want a
census of their own with reasons, which this stretch did not write.

**The census fell further than planned.** 38 rows to 36, 20 unread. I recorded 38/22 in the register from
reasoning and then measured 36/20, because the two `Web/WebController` `offset +` rows left too: that file
refuses through `$request->validate()`, which names the fields, so the census stopped printing them. The
register's own text now carries that correction.

**The mechanical net on the final head: `Tests: 2250, Assertions: 17114, Failures: 1`.** The one failure is
`EveryPostedFigureNoRuleSetNamesIsAccountedForTest::test_no_line_of_this_register_describes_a_site_the_census_no_longer_reports`,
and it is **stale by construction, not a defect**: PHPUnit loaded the register file at the start of a 27-minute
run, I deleted those two `WebController` rows from it mid-run, and the census the test shells out to was read
live from the fixed tree. That one file re-ran on the committed tree at 75 tests and 1,112 assertions, green.
The other 106 files of the net are a real verdict on `0b14e571`.

**Still true, and the next session's first job.** Nothing on this branch is proved green by a *completed CI run
on a current head*. The dispatch run `48991670421` is on `fdf6d492`, two commits behind the tip, and a new
dispatch queues behind it rather than cancelling it. ~105 MET rows wait on nothing but that run.

## Appendix 5, added 2026-12-12 evening: four more commits, the tip is `3f090874`, and the red that was not the change's own

**Tip when this appendix was written.** `3f090874`. `265cb61d` was pushed and confirmed (175 commits ahead of
`origin/main`); `20b87ea6`, `2ecd7b3b` and `3f090874` were committed with all four gates green and are pushed
together with this appendix.

| commit | what it is |
| --- | --- |
| `265cb61d` | a withdrawal for `banana` refused by one line nothing proved: 39 tests, and 7 red with the `is_numeric` removed, three API routes answering **200** and filing a withdrawal for 0.0 |
| `20b87ea6` | the price filter: six copies behind one `PriceFilter`, the sixth found by the new test's own source sweep, where `?min_price=100` with no maximum asked for `unit_price between 100 and 0` |
| `2ecd7b3b` | the local net printed a command that ran **zero tests and exited 0**, because its file column could hold a `tests/Support` trait |
| `3f090874` | two review routes page from zero and were given the one-based floor, so `/review-list-product` answered a 422 to page one |

**The one real find, and how it was found.** `20b87ea6`'s own net came back
`Tests: 1697, Assertions: 11612, Failures: 6`, every failure saying
`{"message":"The offset must be at least 1."}`. The first job was to establish whose they were, which was done by
running the same file at `265cb61d` -- the same six fail there, so they are not the price filter's. They have been
live on this branch since the paging commit: `WebController::review_list_product` and `getShopReviewList` page by
`$request['offset'] + 1`, so their `offset=0` IS page one, and both were given `min:1`. `3f090874` gives them a
floor named for the convention and adds a census over all 31 methods that page on a posted offset, asserting in
both directions that the arithmetic and the floor agree: 29 one-based, 2 zero-based.

**The net itself was the other find.** The eighty-file list that net was built from held nine `tests/Support`
helper files, and phpunit answers `Class ... cannot be found`, runs nothing, and **exits 0**. The first run of that
net was a silent no-run reported as success. Had the exit code been trusted, neither the price filter nor the
paging floor would have been verified at all, and the six reds would have reached CI unexplained. The tool now
expands a helper to the tests that `use` it and prints a file list that is runnable as printed.

**The three CI check failures relayed to this session are the known deployment-phase signal, not new.** Both
`Deployment overlay (artifact, deploys nothing)` (on `0b14e571` and `dec2830f`) and
`What this change asks of a deployment` (on `dec2830f`) fail with `build-overlay: this change asks for 16 thing(s)
an overlay cannot do`, against `BASELINE: 698aa1e`, led by `app/Traits/ErrorLogsTrait.php is deleted by the
release`. That is the same 322/9/16 reading already set out in
https://github.com/fullstackfull/lavkoo/pull/228#issuecomment-7652243105, so no second comment was posted. Both
of those runs had in any case been cancelled by the next push.

**Still true, and the next session's first job, unchanged from Appendix 4.** Nothing on this branch is proved green
by a *completed CI run on a current head*. Worse than at Appendix 4: dispatch `48994335053` (on `dec2830f`) and PR
run `48995500943` (on `265cb61d`) have both sat **queued with no runner for over half an hour**, so the queue and
not the code is what the ~105 MET rows are waiting on. Read a run to completion before citing any of them.

---

## Appendix 6 -- three more commits, the tool that was eating its own output, and the state of the queue

**Tip when this appendix was written.** `049e383d`, pushed and verified by `git ls-remote`, 182 commits ahead of
`origin/main`. Appendix 5 ended at `3f090874` / `508e0776`.

| commit | what it is |
|---|---|
| `8194c4e2` | A ceiling spelled a fifth time, on a field the barcode sheet does not print from, refusing correct sheets |
| `9f0fb412` | `graphify update .` drops 345 of the community names the repository commits to keep; rule corrected and guarded |
| `049e383d` | One column, four answers: `current_stock` written by four doors that each judged it differently |

**The one a reader should look at first is `9f0fb412`, because the instruction that caused it is in CLAUDE.md and
every session follows it.** "After modifying code, run `graphify update .`" is correct advice for keeping your own
session's graph answering, and wrong advice before a commit. Measured, graph rebuilt at `508e0776`: `update` took
the committed label table from 3,169 names to 2,824 -- 345 lost, nothing added, nothing renamed -- and wrote a raw
symbol name for each loss into the untracked `.graphify_labels.pending.json`. `graphify cluster-only . --no-viz` on
the same graph lost none: 3,169 to 3,225, 56 added for the 56 new communities. Those names cost a pass the report
itself records as 1,256,480 input tokens, and the table is committed precisely so nobody pays for them twice. Had
the three modified files been committed as the hook left them, the loss would have looked like an ordinary
regeneration in the diff. `tests/Unit/Ci/TheCommittedGraphNamesEveryCommunityOnceTest.php` now fails on it, with a
floor as a constant rather than as "whatever is committed", and reads the files rather than git so it answers the
same in a bare container.

**`8194c4e2` overturned a deferral this branch had written on purpose, and that is the point of it.** The old pin
said the two seller API barcode routes were "deliberately left exactly as they were", to be changed only "with the
apps in hand". The apps were read:
`lavkooappseller/lib/features/barcode/domain/repositories/barcode_repository.dart` sends
`?id=$id&quantity=$quantity` and nothing else, and no caller in either repository sends `limit` at all. A deferral
with its condition written down can be discharged by meeting the condition; one without is just a gap. The old pin
was also weak -- `assertStringContainsString('limit', $source)` is satisfied by a comment -- and the replacement
asserts the absence of the comparison over comment-stripped source.

**`049e383d` found a family three times the size of the card.** Ten methods write `products.current_stock` from a
posted figure, in four shapes: four stock screens that now ask one judge; four product-form paths that take
`abs((int) $posted)`, so a word becomes 0 and a posted -5 becomes a shelf of FIVE; and two API edit paths that
write the figure raw. Those two also compute `$stock_count` above the write -- summing the variation quantities --
and never read it, so editing a product with variations throws the variation total away where the add path uses it.
The new test is a partition over all ten, so the six still unread cannot change shape unnoticed. **Task #226.**

**Two census corrections worth carrying forward.** A source census must strip comments before matching, or it reads
a file's own explanation of the clause it replaced as the clause: that happened twice this stretch, on the barcode
assertion and on the paging census, after happening once on the price filter. And a census over "methods that write
column X" must also require that the figure comes from the request, or it reports an `orderBy` that sorts and an
`if` that decides whether to send a notification. Both corrections are in the tests, with the failing first cut
described in the docblock.

**The queue, which is the actual blocker.** Dispatch `49000929975` (on `049e383d`) is the run in flight; PR run
`49000854953` is on the same head and will be cancelled by the next push, as every PR run on this branch is.
Appendix 5's note still holds and has not improved: `48994335053`, `48998123443` and `48999743254` were each
cancelled after sitting queued without a runner, two of them for over half an hour. So the ~105 MET rows are
waiting on runner availability, not on code. The two deployment jobs go RED on every run and are the documented
322/9/16 signal, already explained at
https://github.com/fullstackfull/lavkoo/pull/228#issuecomment-7652243105.

**Still the next session's first job, unchanged since Appendix 4.** Nothing on this branch is proved green by a
*completed CI run on a current head*. Read `49000929975` to completion before citing any MET row. Note the trap
this stretch kept walking into: every push invalidates the dispatch, so if you intend to cite a run, stop pushing
code and let one finish -- a documentation-only commit is the safe thing to land while a run is in flight, because
`documentation-only-change.php` prints `true` for it and the suite result still describes all the code.

### Appendix 6a -- the documentation commit, and the three guards it answered

Written after Appendix 6, in the same session, and pushed as the commit that carries this appendix.

Three of the repository's own guards went red on the documentation of this stretch, not on its code. Each named
its remedy in its failure message, and each remedy was mechanical:

| guard | what it saw | answer |
|---|---|---|
| `EveryTestACriterionNamesIsInTheTreeTest` | `docs/gcc/tracker/axis-k-flutter-seller-app.md:431` cited `test_the_old_limit_rule_still_refuses_with_a_403_and_no_link_is_made`, which `8194c4e2` deleted | the criterion now records that the `limit > 270` clause is gone and names the two tests that replaced the one pinning it |
| `MigrationRegisterIsCompleteTest` | the `payment_routing_rules` storefront row counted 719 test files, the tree holds 720 | `php docs/gcc/tools/build_migration_register.php` |
| `ExecutiveAssessmentIsCurrentTest` | 1,189 criteria read after the merge and 400 naming neither head, both one out | `php docs/gcc/tools/refresh_executive_assessment.php` |

The first is the one worth reading twice. That guard exists because a MET row may not cite a test that is not in
the tree, and the subject of the deleted test -- "the old limit rule still refuses" -- had itself been removed by
`8194c4e2`, so correcting the name alone would have left the criterion claiming a rule the code no longer has. The
criterion says what it now is.

`tests/Unit/Ci` whole, after all three: **401 tests, 73,787 assertions, green.**

The standing first job is unchanged by this commit, and that is the point of landing it: a documentation-only
commit does not invalidate a dispatch, so **dispatch `49000929975` (head `049e383d`) is still the run to read to
completion before citing any MET row.** This commit changes no file under `app/` or `tests/`, so the suite result
that run produces still describes all of this branch's code.
