# Handoff — the order reads were never unbound, the fixture I copied was wrong, and the next command

Written 2026-12-13. The branch carries fourteen commits over `main`; every push made on it was read back from GitHub before it was called done.

## 1. The last pushed commit, confirmed from GitHub

| | |
|---|---|
| Branch | `claude/r20-the-stock-census-main-went-red-on-179717513021789` |
| Head | `6742e5910a806d488170a11f6d927bde2e71ce10` |
| Confirmed | `gh api repos/fullstackfull/lavkoo/git/ref/heads/claude/r20-the-stock-census-main-went-red-on-179717513021789 --jq '.object.sha'` answered the same sha as `git rev-parse HEAD` |
| Pull request | [229](https://github.com/fullstackfull/lavkoo/pull/229), draft, base `main`, subscribed |
| `main` | `47b612a9dcddc11775d8a6556786fd30a57a8797` — the merge of pull request 228 |

The three commits before it. `b07c371e` went up in the same push as the head, so the one sha read back for both is the head's:

| sha | what it was |
|---|---|
| `b16dce8e1110626ef5fdd053fb89fee3244b8e78` | the shop's clearance sale bound to the grant — five seller API reaches, one of them a shop-wide delete |
| `bb4406a0699a3184c016a48d3c0d59ef9124efa1` | the handoff for that stretch |
| `b07c371e` | the two order reads: a census correction, not a new bound |

## 2. What this stretch added

### `b07c371e` — two "unbound" order reads were the census reading an order line as a product

`OrderController::details` and `::shipmentHolds` were the next two names on the seller API's ratchet, and **neither
was a gap**. Both already refuse through `SellerMarketScope::mayReadOrder()`. The census was measuring them as
unbound because `A_PRODUCT_READ` holds `ofSeller(`, and `OrderDetail::ofSeller()` matches that token as readily as
`Product::ofSeller()` — so an order-LINE read was being measured as a product read, and the bound an order-line read
needs is the ORDER's, which `THE_NARROWINGS` did not name.

So the commit is a correction with its own teeth, not a new bound:

| what | why |
|---|---|
| `mayReadOrder(` added to `THE_NARROWINGS`, ratchet 14 → 12 | the bound an order read carries, named where the census can see it |
| `test_every_order_read_that_asks_the_grant_also_refuses_on_its_answer` | a token added to `THE_NARROWINGS` could otherwise be gamed by a method that CALLS the guard and ignores its answer. The new test asserts every method whose body holds `mayReadOrder(` also holds `order_not_found`, and asserts the asker list by name: `breakdown`, `details`, `invoice`, `shipmentHolds` |
| `%d/shipment-holds` added to `singleOrderReads` | the fourth order-read shape the provider drives. `orders/details/{id}` was tried and is **not a route** — `routes/rest_api/v3/seller.php:179` is `products/details/{id}` on `ProductController`; the provider's docblock records that |
| `test_the_reason_a_shipment_is_held_is_told_only_for_the_granted_markets` | `SellerHeldShipments::ofOrder()` answers `[]` when `provider_fulfillments` is absent, so a 404-only case would pass with no bound at all. This one builds the table, holds `PF-101` on the granted order and `PF-102` on an ungranted one, and asserts the ungranted hold's reason appears nowhere in the answer |

Files: `tests/Unit/Architecture/TheSellerApiNarrowsEveryProductReadToTheGrantedMarketsTest.php`,
`tests/Feature/Security/SellerMarketRowBoundTest.php`, `docs/gcc/EXECUTION_STATE.md` (pass 150),
`docs/gcc/tracker/axis-k-flutter-seller-app.md` (K-09's note), `docs/gcc/MIGRATION_REGISTER.md` (one count).

### `6742e591` — a copied fixture declared two columns nullable that production refuses to leave empty

**The verification run of `b07c371e` failed two tests, and both were about the fixture that commit added.**
`FixturesKeepProductionsNullabilityTest` reported `tests/Feature/Security/SellerMarketRowBoundTest.php: 2 now, 0
allowed`, and the laxer total at 706 where 704 were allowed: the `provider_fulfillments` table it built declared
`reference` and `provider` NULLABLE, where production's
`database/migrations/2026_11_05_100000_create_provider_fulfillment_tables.php:44,46` declares neither nullable. A test
that can write such a row proves whatever it proves of data the live database would refuse.

It was a **copy** — verbatim from `SellerApiOrderLineOwnershipTest`, which had the same two columns nullable and every
string at Laravel's default 255 where production states a length, inside a census row that already allowed five. The
guard did not catch a typo; it caught a shape spreading, which is what a per-file ceiling can see and an inventory
cannot.

| what | why |
|---|---|
| `tests/Support/ProviderFulfillmentsTable.php`, the one declaration | production's own nullability and widths for the columns the hold paths read, plus the four production refuses to leave empty, so a row it writes is a row production would take. The money block is left out on purpose: that precision is stated by one migration and widened by `2026_12_14_100000_carry_three_decimals_on_provider_fulfillment_money.php`, and a fixture carrying a stale precision is the defect closed in nine files earlier this round |
| `createFresh()`, with no widening path | both callers dropped the table first already; nine world builders shared `digital_product_variations`, two shared this |
| `OneFixtureDeclaresProviderFulfillmentsTest` | the check is RUN, not read: it builds the table and compares the BUILT column against `ColumnTypeFidelity::production()`, refuses a row missing each of the four, and keeps the one-owner rule with the needle composed so the guard need not exempt itself from it |
| census row 5 → 3, `DIVERGENCES_TODAY` 950 → 948, `LAXER_TODAY` 704 → 702 | that total is asserted against the rows, so lowering one means lowering all three |

**The finding that outlasts the fix: an owner class is invisible to all four fidelity guards.** MEASURED, not inferred.
`ColumnTypeFidelity::declarationsUnder('tests/Support')` attributes **zero** declarations to `provider_fulfillments`,
and of the 13 it attributes to `digital_product_variations` **none** come from `DigitalProductVariationsTable` — they
come from `BuildsApiAddressSchema`, `BuildsOrderPipelineSchema`, `BuildsPosSchema` and `BuildsSellerApiOrders`. The
scanner takes a declaration's table from the `Schema::create` that encloses it, and an owner class declares its columns
in a `declare(Blueprint $table)` method that the create CALLS. So the collapse that makes a shape right also moves it
out of sight of the guards for kind, width, precision and nullability — which is why lowering one census row by two
raised no other count. Pinned as `test_the_fidelity_scanner_still_cannot_see_an_owner_classs_declaration`, which goes
red the day the scanner follows the call and then says what to re-measure.

## 3. Every check, and what it said

| check | result |
|---|---|
| architecture census, after the correction | **32 tests / 189 assertions**, green |
| `SellerMarketRowBoundTest`, whole file | **79 tests / 316 assertions**, green (77 before the order cases) |
| teeth: `shipmentHolds` loses `mayReadOrder` | **2 failures** |
| teeth: `details` loses `mayReadOrder` | **1 failure** |
| teeth: one caller's `order_not_found` renamed | the new census guard goes red and names `shipmentHolds()` |
| probe: `mayReadOrder(` in `THE_NARROWINGS` | flips **exactly** `OrderController::details` and `::shipmentHolds`, nothing else (14 → 12). Probe reverted and confirmed reverted |
| `php docs/gcc/tools/check_citations.php` | **0 unresolved of 9,263 followed** |
| `tests/Unit/Ci/MigrationRegisterIsCompleteTest` | 11 tests / 823 assertions, green |
| `tests/Unit/Architecture` after the fixture fix | **536 tests / 2,301 assertions** green (531 before, +5 the new guard) |
| `tests/Unit/Ci` after the fixture fix | **413 tests / 74,593 assertions** green |
| `SellerMarketRowBoundTest` + `SellerApiOrderLineOwnershipTest` together | **111 tests / 421 assertions** green |
| teeth: `provider` made nullable again in the owner | exactly **2** failures — the nullability comparison, naming `2026_11_05_100000_create_provider_fulfillment_tables.php:46`, and the row-refusal case. Owner restored from a backup afterwards |
| `tests/Feature/Security` + `tests/Unit/Architecture` + `tests/Unit/Ci` on the pushed tree | **5,833 tests, 96,358 assertions, 0 failures, 0 errors, 167 skipped, 1 PHPUnit deprecation** in 17m 13s. Run on the pushed tree, after the two nullability failures `b07c371e` produced were fixed |
| the four gates against `b07c371e` and `6742e591` | leak-guard: nothing that looks like a secret or personal data was added. arabic-review-guard: every Arabic line this change adds is on the reader's list. language-files-unchanged: the run left `resources/lang` exactly as it was. documentation-only: `false` |

## 4. CI, measured not assumed

| run | head | what it says |
|---|---|---|
| [49127418726](https://github.com/fullstackfull/lavkoo/actions/runs/49127418726) (dispatch) | `36cad0ce` | **COMPLETED, conclusion `success`** — 60 success, 5 skipped, 0 failures. This is the whole-suite green run across five engines |
| [49135232998](https://github.com/fullstackfull/lavkoo/actions/runs/49135232998) (pull request) | `5efddbe6` | **cancelled**, not failed as a whole: 18 success, 1 failure, 2 skipped and **44 cancelled** when the next push superseded it. The one failure is `Deployment overlay (artifact, deploys nothing)`, the never-required job, with the measured 0-of-97 path intersection written up in the single PR comment |
| [49137914300](https://github.com/fullstackfull/lavkoo/actions/runs/49137914300), [49137980247](https://github.com/fullstackfull/lavkoo/actions/runs/49137980247) | `b16dce8e`, `bb4406a0` | both **cancelled** the same way, each superseded by the next push. No pull-request run on this branch has been left to finish since the dispatch run above |
| [49141809065](https://github.com/fullstackfull/lavkoo/actions/runs/49141809065) (pull request) | `6742e591` | **in flight** at 17:56Z, on the head this handoff names: 18 success, 2 skipped, 44 not yet reported, and the one failure is `Deployment overlay (artifact, deploys nothing)` again -- the never-required job, already written up in the PR's one comment, so it gets no second one. Pull request 229 is subscribed, so the rest arrives as events |

The five skipped jobs of the dispatch run are the five that are skipped by design: the deployment overlay, the six
release stage packages, the storefront-flag ALTER matrix, "What this change asks of a deployment", and "Saudi
baseline expectations unchanged".

## 5. What is still missing, by name

**Twelve seller API product reads carry no market bound**, over eight controllers — the exact contents of
`STILL_UNBOUND_ELSEWHERE` in the census:

| controller | methods |
|---|---|
| `POSCartController` | `getTaxAmountCart` |
| `POSController` | `isDigitalProductExist`, `ownedCartProduct` |
| `ProductBarcodeSheetController` | `show` |
| `SellerAnalyticsController` | `activities` |
| `SellerController` | `close_withdraw_request`, `getSellerInfo`, `shop_info`, `withdraw_request_update` |
| `SellerFinanceControlController` | `pricingPolicy` |
| `SellerInventoryController` | `overview` |
| `SellerReturnController` | `productNames` |

`ProductController.php` is skipped by the ratchet and covered by a named provider instead.

**The fidelity scanner cannot read an owner class's declaration**, so every shape that has been collapsed into
`tests/Support` is unmeasured by the four guards: 30 declarations across `ProviderFulfillmentsTable`,
`DigitalProductVariationsTable` and `SystemTaxSetupsTable`. Carded as 265, with the two reads it needs and the
measurement of what they change written out in section 6 -- which is nothing, so the commit is the scanner and its
guard, not a census sweep.

**The silent-column-read verdict is still opt-in** (card 251). It is wired into one fixture trait and two test
files; it is not on for the suite. Pass 134 names what the switch waits on and both halves are now answerable:
the two false-positive families it measured are closed and pinned as cases, and the dispatch run above is the
first whole-suite green run on this branch — but it was measured with the verdict OFF, so it is not the
measurement the card asks for.

**Duplicate-net pairs not yet taken**: 792, 615, 557, 547, 510, 492, 477, 468, 453, 436, 435, 406 shared runs.

## 6. The first command the next session runs

```
cd /home/user/lavkoo && git log --oneline -3 && gh api repos/fullstackfull/lavkoo/git/ref/heads/claude/r20-the-stock-census-main-went-red-on-179717513021789 --jq '.object.sha'
```

Then, in this order, two increments that are planned rather than guessed.

**First, the scanner gap this stretch measured** (card 265). `MoneyColumnPrecisionScanner::tableNamedBefore()` names a
table from "the first string argument of the call whose closure takes a Blueprint", so an owner class's
`declare(Blueprint $table)` method -- nobody's second argument -- has every column it declares dropped. The resolution
does not have to cross files: an owner holds both halves, `Schema::create('t', static fn (Blueprint $table) =>
self::declare($table))` in one method and `declare()` in the next. **Two reads, both measured on a patched copy of the
scanner in the scratchpad before any of it was written into the tree:**

1. collect, in the same pass, the table in force at every `self::m(`/`static::m(` call, and give a null-table
   declaration the table of the method it was declared in when that method is called under exactly one table. Alone
   this resolves 11 of the 171 unattributed declarations in `tests/Support` -- the `addOne()` arms of
   `DigitalProductVariationsTable` and `SystemTaxSetupsTable`.
2. read a method name the tokenizer did not give as `T_STRING`. `declare` is a reserved word, so
   `public static function declare(Blueprint $table)` is `T_DECLARE`, and `methodNameAt()` returned null for it --
   which is why `ProviderFulfillmentsTable`'s seven columns had no method either, not just no table. With both reads,
   30 declarations across the three owner classes are attributed, and `tests/Support` falls from 171 unattributed
   to 141.

**The measurement that decides the size of the commit:** with both reads in place, `production()` is unchanged at 1,914
columns (migrations delegate to nothing, so 25 unattributed before and after), type divergences stay at **0** in
`tests/Support` and **319** in `tests`, and nullability stays at **948** -- 702 laxer, 246 stricter, over the same 200
files, with not one census row moving. The three owner classes were written against production's own shape, so closing
the gap costs no census churn at all; it means the NEXT owner class is measured instead of trusted. Reproduce that
measurement in the commit before touching a census: `/tmp/claude-0/s/246064219848/scratchpad/p265/` holds the patched
copy and the two probes, but the scratchpad does not survive, so the probes are worth rewriting as a throwaway script
rather than looked for.

**Then card 251:**

1. give `Tests\Support\RefusesASilentColumnRead` the disarm hatch pass 134 says the switch needs — a test that
   reads a missing column ON PURPOSE declares it, and `ASilentColumnReadIsRefusedLocallyTest::test_the_engine_either_answers_the_name_or_refuses_the_read`
   is the one test in the tree that does;
2. give the verdict on SQLite alone, for the measured reason rather than out of caution: a connection's own query
   grammar wraps `sellers.stock_limit` as `"sellers"."stock_limit"` on SQLite and as `` `sellers`.`stock_limit` `` on
   MySQL (measured from the grammars themselves), and the detector reads DOUBLE-QUOTED identifiers — which is what makes
   the mistake silent on SQLite in the first place. So on MySQL and MariaDB it has nothing to see, and nothing to do:
   the engine refuses the read itself with `Unknown column`;
3. wire it into `tests/TestCase::setUp()` behind `gcc.tests.silent_column_reads_are_failures`, and drop the two
   explicit calls that become redundant;
4. measure: the detector's own file, then the four directories pass 134 measured (Refund, Wallet, Coupon, Money —
   1,178 tests, which failed 159 before the two families were closed), then the whole suite in the background;
5. a census over the hatch's users, asserted with `assertSame`, so a new one must be declared in the same commit.

## 7. The house rules this branch works under

- No force push, no `reset --hard`, no history rewrite, and no earlier work deleted. A rejected push is merged
  with `git fetch origin <branch> && git merge --no-edit FETCH_HEAD`, never forced.
- Commit first, then run the gates: `leak-guard`, `arabic-review-guard` and `documentation-only-change` are all
  `--base=origin/main` and read a revision; `language-files-unchanged` takes no base and scans the working tree.
- No push is announced before `gh api .../git/ref/heads/...` has answered the same sha as `git rev-parse HEAD`.
- No merge into `main`, no production deploy, no production database access, no real payments or shipping, no
  credential rotation, no weakening of a security gate. G0 stays open.
- `graphify update .` writes files that are not committed: run `graphify cluster-only . --no-viz` before a commit
  and check `.graphify_labels.json` has not shrunk.
