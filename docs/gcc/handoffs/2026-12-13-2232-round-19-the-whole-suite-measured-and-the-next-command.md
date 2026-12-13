# Handoff — the whole suite measured, the verdict's five shapes, and where a fixture column belongs

Written 2026-12-13. Every push made on this branch was read back from GitHub before it was called done, and none used
`--force`, a reset or a history rewrite.

## 1. The last pushed commit, confirmed from GitHub

```
gh api repos/fullstackfull/lavkoo/git/ref/heads/claude/r20-the-stock-census-main-went-red-on-179717513021789 --jq '.object.sha'
```

**`59381c2b`** -- the census commit of this stretch. The ones before it, each pushed and each read back the same way:

| sha | what it was |
|---|---|
| `9bc6113f` | the handoff of the stretch before this one |
| `ea5bbf51` | the fidelity scanner could not read an owner class, for two reasons at once |
| `be959dc3` | the silent-column-read verdict is asked for by every test, not by whichever fixture remembered to |
| `7d3595b7` | the verdict read an unquoted alias and SQLite's upsert row as missing columns |
| `344069ee` | the switch that turns the verdict on was shipping on and undeclared |
| `8236373a` | the till priced and sold a product of a market its token cannot read (K-09) |
| `9f4be34e` | the money reports wrote SQL strings in double quotes, which SQLite reads as a column name first |

## 2. What this stretch added

### `9f4be34e` — a double-quoted SQL string is a column name to SQLite before it is a string

The local net on `8236373a` named ten failures in `OrderCurrencyOnEverySurfaceTest`, a class that commit does not touch:
the verdict naming `0`, ` `, ` (` and `)` as columns nothing declares, read by `CustomerRepository`'s customer picker.
SQLite reads a double-quoted word as an IDENTIFIER first and falls back to a string literal only when no object of that
name is in scope, so the statements answered correctly and the detector was right about what it saw. Ten distinct texts
are double-quoted inside raw SQL across `app/` and `Modules/`: five no shape test would call an identifier (`0`, the
empty string, a space, ` (`, `)`) and five every shape test would (`admin`, `seller`, `self_delivery`,
`inhouse_shipping`, `sellerwise_shipping`), so narrowing the detector by shape would silence one half and leave the other
red. The source was fixed instead -- 38 PHP string literals holding 75 double-quoted SQL strings re-delimited, 37 by
PHP's own tokeniser and the 38th by hand after the new guard named a site the regex census had missed. Nothing is broken
on a running store today (`config/database.php:59` sets `strict => false`, so the session mode is
`NO_ENGINE_SUBSTITUTION` alone and `ANSI_QUOTES` is off), but the right figures depended on a mode, a fallback and the
ABSENCE of a column: the day one of those tables gains a column named `seller`, MySQL compares column with column and the
report prints a different number silently. `EveryRawSqlStringLiteralIsSingleQuotedTest` holds the line over `app/`,
`Modules/`, `tests/` and `database/` for 18 raw-SQL entry points, with eight teeth on its own tokeniser.

### `59381c2b` — the whole suite measured, and the three shapes left in it

Run 49145791630 is the whole-suite measurement the verdict was turned on without. Its two SQLite shards are complementary
by construction (one `--filter`, one `--exclude-filter` of the same pattern), so together they are the whole suite:
**28,151 tests, 500 numbered failures which are 476 distinct test methods, and 475 of those 476 are the verdict.** The one
exception, red on both engines, is `EveryGccSwitchShipsOffUnlessItIsDeclaredOnTest::test_every_switch_with_a_boolean_default_ships_off`,
already closed by `344069ee`. The 929 verdict lines classify into five shapes with nothing left over: 399 lines / 116
tests an `AS` alias read back quoted and 312 / 293 SQLite's `excluded` (pass 154), 135 / 35 the double-quoted string
literal (`9f4be34e`), **49 / 15 an alias declared by juxtaposition** and **34 / 18 eleven columns no fixture declared**.
Plus 3 errors, which were the instrument's own footing.

- **Juxtaposition.** `YEAR(created_at) year, MONTH(created_at) month ... group by "year", "month"`, the orders variant
  adding `DAY`/`DAYNAME`, and the analytics panel's `COUNT(*) events, COUNT(DISTINCT visitor_id) visitors`. `aliasesIn()`
  now reads a bare word after a closing parenthesis when a comma, the statement's end or `from` follows, minus the 46
  words SQL spells itself with -- a word this reader collects counts as DECLARED, so a keyword through that door would
  HIDE a missing column rather than invent one. `order by field("status", ?) desc, "desc"` is that shape and is a tooth.
- **The three errors.** `everyNameThisWorldHas()` reads the schema with real queries, so the throwing `DB::listen` three
  cases of `LegacyCommissionSlotTest` arm -- to prove their own code survives a connection that went away -- fired inside
  `beforeApplicationDestroyed`. The connection's event dispatcher is unset around the detector's own reads and restored
  in a `finally`.
- **The eleven columns, and where a fixture column belongs.** Each is read by exactly ONE test class. The first placement
  put each in the shared fixture that builds the table; it passed the ten suites the shapes name and then the sweep over
  every test whose world reaches one of those fixtures answered **1,435 errors in 53 classes and 10 golden-answer
  failures**: ten fixtures and test classes already create the clearance pair with an unguarded `Schema::create` (591
  errors), five unguarded `Schema::table('sellers', ...)` top-ups already add `cm_firebase_token` (573), and
  `BuildsSellerMarketWorld`'s own opt-in method already adds `refund_request` (271) -- while `orders.checked` and
  `order_details.refund_request` appear in every serialised order, which moved ten golden answers of
  `SellerOrderMarketTest`. That fixture's docblock had already written the rule down: *opt-in and separate from the
  world's own `Schema::create`*. So each column is now declared where the one test that reads it lives, or asked for
  through the opt-in method that already declares it, with production's own nullability. Only the four columns nothing
  else declares stayed in a shared fixture -- and one of those was wrong too: `products.published` was declared `boolean`
  on the strength of `banners.published`, a different table, where no migration declares `products.published` at all and
  the dump and the cast both say `integer`.

## 3. Every check of this stretch, and what it said

| what was run | what it said |
|---|---|
| the net for the quote change, 431 test files | 7,681 tests, 63,597 assertions, **20 failures**, 56 skipped -- the ten `OrderCurrencyOnEverySurfaceTest` reds gone, all 20 left pre-existing and in the two then-open shapes |
| guard-reproducible counts at HEAD | 38 PHP literals, 75 double-quoted SQL strings, 22 distinct texts; the 10 distinct texts split exactly 5 identifier-shaped and 5 not |
| `EveryRawSqlStringLiteralIsSingleQuotedTest` + `tests/Feature/Reports` + `OrderCurrencyOnEverySurfaceTest` + `tests/Unit/Architecture` | 699 tests, 2,909 assertions, 0 failures, 163 skipped |
| the whole-suite census, dispatch run 49145791630 on `be959dc3` | the-rest **15,058 tests / 967,710 assertions / 208 failures / 3 errors / 447 skipped / 36:00**; storefront-security-channels **13,093 / 80,999 / 292 / 0 / 34 / 1:02:08**; strict-mode MariaDB **6,526 / 101,336 / 1 / 0 / 167 / 20:31** |
| the ten suites every shape names, after the fix | **134 tests, 1,040 assertions, 0 failures, 0 errors**, against 20 failures and 3 errors before |
| the needers plus a sample of all three collision families and the golden-answer class | **726 tests, 8,608 assertions, 0 failures, 0 errors**, 3 skipped |
| `tests/Unit/Architecture` + `tests/Unit/Ci` after the corrected placement | **966 tests, 79,082 assertions, 0 failures**, 150 skipped -- the nullability census, the fixture-agreement census, the inline-table census and the migration register all pass |
| the sweep: every one of 433 test files whose class hierarchy reaches `BuildsApiAddressSchema`, `BuildsFulfillmentSchema` or `BuildsSellerMarketWorld`, plus the detector's own test, `tests/Unit/Architecture` and `tests/Unit/Ci` | **10,261 tests, 137,307 assertions, 0 failures, 0 errors, 227 skipped, 01:02:08.420** -- against 1,435 errors and 17 failures on the same files before the placement was corrected |
| four mutations, each applied alone with the source restored byte-identical after | juxtaposition pattern removed -> **18 failures**; keyword list emptied -> **1** (the `desc` tooth); `unsetEventDispatcher()` removed -> **4 errors**; `cm_firebase_token` off the fixture -> **12 failures** |
| the local net's own 46 files, after the CI-id record was re-collected | **405 tests, 8,278 assertions, 0 failures**, 13 skipped |
| `php docs/gcc/tools/collect_cited_ci_ids.php --since=...` + `tests/Unit/Ci` | 322 -> **323 ids**, `IDS_COLLECTED` moved with it, **413 tests / 76,764 assertions / 0 failures** |
| `php docs/gcc/tools/check_citations.php` | **0 unresolved of 9,263 followed** |
| `php docs/gcc/tools/build_migration_register.php` | 191 lines; one count moved, 657 -> 658 test files |
| the four gates, against each commit | leak-guard clean, arabic-review-guard clean, language-files-unchanged clean, documentation-only `false` |

The 1 PHPUnit deprecation in every run is `Your XML configuration validates against a deprecated schema`, which predates
this branch and is left alone.

## 4. CI, measured not assumed

A PR run on this branch is cancelled by the next push -- `.github/workflows/ci.yml:23-27` cancels an in-progress run for
the same ref on a `pull_request` event -- so the run that matters is a `workflow_dispatch` one, which sits in group
`ci-refs/heads/<branch>` with cancel-in-progress false and survives pushes. Run **49145791630** on `be959dc3` is the
whole-suite census above; it ran the PRE-fix detector, which is what makes its SQLite shards a complete census. Every
GitHub notification read in this stretch was the same never-required `Deployment overlay (artifact, deploys nothing)`
failure, already written up in PR 229's single comment with the measured 0-of-97 path intersection, so no second comment
and no fix push.

## 5. What is still missing, by name

**Nine unbound seller-API reads**, the ratchet in
`TheSellerApiNarrowsEveryProductReadToTheGrantedMarketsTest::STILL_UNBOUND_ELSEWHERE`: two that are not product reads at
all (`SellerController::close_withdraw_request` and `::withdraw_request_update` read a `WithdrawRequest`, which the census
cannot tell from a product because both carry an `ofSeller` scope), six that are one figure per shop, and one reached by
a signed link with no principal to ask. Taking the two off needs the census to read the CLASS a scope is called on; check
the list does not GROW before taking it.

**The next code increment, triaged and written up** in this session's scratchpad (`triage-v2-pair.md`): the duplicate
net's 792-shared-run pair, `RestAPI/v2/seller/ProductController::add_new` against `::update`. Their figure rules are
already identical; what is left is a **dead message key at two sites** -- `'image.required'` is declared at
`v2/seller/ProductController.php:193` and `v3/seller/ProductController.php:632` where neither validator has a rule on a
field called `image` (the rule is on `thumbnail`), so the translated sentence is never shown -- and **one refusal with two
sentences**, `code.required` as `Code is required!` on add and `Product code sku is required!` on update.

**G0 stays open**, and merging into main beyond the standing pre-approval, production deploy, production DB access, real
payments and any seller app version change are all still outside what a session may do.

## 6. The first command the next session runs

```
gh api "repos/fullstackfull/lavkoo/actions/runs/49173047884/jobs?per_page=100" --jq '.jobs[] | select(.name | test("SQLite")) | {name, conclusion}'
```

**Run 49173047884** was dispatched on `59381c2b` and queued when this was written -- the census says the whole suite's reds were 475 verdict lines in
five shapes and one closed switch guard, so a shard that is green confirms card 251 and a shard that is red names a
SIXTH shape, which is the finding. Take the census rather than the list:

```
gh api "repos/fullstackfull/lavkoo/actions/jobs/<job_id>/logs" | grep -oE "^ +[a-z_][a-z0-9_]*  read by: " | sort | uniq -c | sort -rn
```

## 7. The house rules this branch works under

Pushed work only: every push on this branch was read back from GitHub with
`gh api repos/fullstackfull/lavkoo/git/ref/heads/<branch> --jq '.object.sha'` before it was called done, and no push used
`--force`, a reset or a history rewrite. The four gates run against a revision, so the order is commit first, then gate:
`php scripts/ci/leak-guard.php --base=origin/main`, `php scripts/ci/arabic-review-guard.php --base=origin/main`,
`php scripts/ci/language-files-unchanged.php` (no base argument; it reads the WORKING TREE, so it is red while any test
run is live) and `php scripts/ci/documentation-only-change.php --base=origin/main`, which always exits 0 and whose
printed `true`/`false` is the answer. The local net is mechanical:
`php docs/gcc/tools/which_tests_name.php $(git status --short | awk '{print $2}')` prints the exact `phpunit` command.
**It does not follow a trait through a class hierarchy**, which is why the fixture sweep of this stretch was built by
hand -- a `grep -rl` for the trait name found 330 files and the hierarchy closure found 433, and the 103 it missed are
the subclasses of six abstract test cases. Nothing from `graphify-out/` is committed but `GRAPH_REPORT.md`, the named
communities and `.graphify_labels.json`; `graphify update .` is for a session's own graph and
`graphify cluster-only . --no-viz` is what runs before a commit, after checking the label count has not gone down.
