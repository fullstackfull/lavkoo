# Track E/G/B/F — round 9: thirty-seven CODED criteria closed, and the one defect among them was a deadlock nobody could recognise

Worktree `/home/user/wt/egbf`, branch **`gcc/r9-egbf`**, from `origin/gcc/r8-integration` `34e1ee85`. Pushed after every completed
task; nothing was left local. No merge, no production access, no migration outside this lane's own test databases, no market
activated, no balance moved, no force push.

## The numbers

| axis | start | end | proven |
|---|---|---|---|
| **B** catalogue and products | 58 MET / 26 CODED / 7 MISSING | **76 / 8 / 7** | 64% -> **84%** |
| **E** wallets, loyalty, financial records | 63 / 10 / 15 | **68 / 5 / 15** | 72% -> **78%** |
| **G** admin panel and staff permissions | 86 / 8 / 9 | **93 / 1 / 9** | 83% -> **90%** |
| **F** themes and brand | 63 / 11 / 3 | **70 / 4 / 3** | 82% -> **91%** |

**37 criteria moved CODED -> MET. No criterion moved the other way, and no MISSING was re-litigated** — round 8 measured that all 34
were one clause short of an owner decision and that measurement is not repeated here.

Counted from the cards: the four axes end at **307 MET / 18 CODED / 34 MISSING**. Platform-wide the cards now count
**1,356 MET / 276 CODED / 126 MISSING**.

## Why so many moved without new code

Most of these criteria were not waiting for engineering. They were waiting for one of three things, and each was checked rather than
assumed:

1. **A base that is now merged.** Fourteen axis-B criteria, three axis-G ones and one axis-F one said in their own words "a draft on
   an unmerged base". PR 146, 147, 148, 82, 83's work is on `gcc/r8-integration` now. **But "the base is merged" does not close a
   criterion that also named a defect**, and three of them did — see below.
2. **A run nobody had read.** Three axis-E criteria said it in five words: "CI not read, which is what holds this at CODED". They
   are read now, on MariaDB 10.11.14 in this lane's own database, beside `tests/Feature/CiDatabaseTest`, which asserts the engine's
   version and that the database name says test.
3. **A note that was stale.** Two said "no test" and the test existed (B-12's base attribute, E-17's seller ledger entry).

Where the blocker was real engineering, it was done: six new or extended test classes and one production fix.

## The production fix: E-09, a deadlock that reached the caller as a missing savepoint

The record had been corrected from MET to CODED by a reviewer who measured, 3 of 3 on a real engine, that the caller receives
`PDOException SQLSTATE[42000] 1305 SAVEPOINT trans2 does not exist` and **not** the deadlock. It set its own bar: *"MET needs the
rollback to survive a real engine's full rollback — or the criterion rewritten to claim only what a fabricated exception can prove."*

**Reproduced before fixed.** `tests/Feature/Concurrency/BalanceLockDeadlockConcurrencyTest` arranges the interleaving rather than
hoping for it: two processes credit two wallets inside ONE outer transaction in opposite orders, each held at a `Rendezvous` until
both hold their first row lock — a row lock belongs to the transaction and not to the savepoint `apply()` opens, which is what makes
the second request a cycle. On the unfixed code it is 2 of 3 red and quotes the defect verbatim. **It also measured a consequence the
earlier record had reasoned away:** the OUTER caller's own `DB::rollBack()` fails too, for the same missing savepoint, so the nesting
is left non-zero. The earlier note had argued the escaping exception *is* handled because both live callers roll back on `Throwable`;
on a real engine their rollback is the second casualty.

**The fix** (`app/Services/Customer/CustomerBalanceLock.php`): classify BEFORE the undo, because an exception raised inside a catch
block replaces the one being handled; and make the undo survive an engine that has already undone everything — ask for the ordinary
`DB::rollBack()` first, which is what every other failure needs and what keeps an outer transaction that a **lock-wait timeout** left
alive (that rolls back the statement only, and discarding the caller's work for one would throw away writes the engine kept), and only
when that fails is the whole transaction already gone, in which case the one thing left is to make the connection agree with it. Both
failures are logged with `info()`, the way this class already logs what it swallows, and neither escapes.

No money moves differently — the engine's own rollback undoes the victim's credit either way, and the test asserts the balances. With
the fix: 3 tests / 33 assertions green, 4 / 39 with CiDatabaseTest, on MariaDB 10.11.14.

## The three criteria whose "merged base" hid a real defect

- **B-03's price criterion** ended: *"the price filter's SIGN is one of this criterion's own surfaces, and
  `_filter-product-price.blade.php` swapped `session('currency_symbol')` for `getCurrencySymbol(type: 'web')`, so with the feature OFF
  on a cold session the live Saudi page renders `placeholder="SAR0"` where the base renders `placeholder="0"`. NO TEST IN THE
  REPOSITORY RENDERS THAT PARTIAL ... this criterion should not be read as settled until the partial is in the snapshot."* Both halves
  are now true: the partial falls back to the session symbol, and it is in `saudiSnapshot()` under `rendered_price_filter`, rendered in
  BOTH session states and pinned absolutely — no `SAR` anywhere on a first request.
- **B-06's variant-SKU gate** was held open because the same slice's copy action manufactured the state the gate refuses.
  `ProductCopyToCountry` now routes every variant SKU through the holder lookup and blanks the ones the target country holds, which is
  the cure that note itself prescribed, and two tests drive the breach it used to leave behind.
- **B-14's facet criterion** left two items in flight and both landed. The exposed one was `_claim-checkout.blade.php` feeding the
  visitor's picked currency **into the payment path** with no currency-model guard; it now asks
  `StorefrontCurrency::purchaseCurrencyCode(picked: ...)`, the same question the checkout and the v1 endpoints ask.

## What was built

| what | closes | teeth, measured |
|---|---|---|
| `tests/Feature/Storefront/ThemeBuilderWritesOnlyToADraftTest` — all **thirteen** builder mutators, each refused on a published version AND performed on the draft, with the row read back from the database after every refusal | F-V1.1 | dropping the draft half of `isEditable()` turns **15 of 16** red |
| `tests/Feature/Storefront/TheCustomerAppsListsAskTheirOwnStorefrontTest` — the customer app's four lists over REAL HTTP with the `X-Storefront` header it sends | B-13.4 | reducing `contextOfUnboundRequest()` to the default context turns **8 of 10** red |
| `tests/Feature/Storefront/ThemeRoutesStorefrontTest` — the three theme endpoints asked with the market header, two markets given different published themes so each answer is read for whose theme it is | F-05.1, F-05.3, F-05.5 | taking `storefront` off the theme group turns **5 of 9** red; dropping the duplicate check in `varyByHeader()` turns 1 red |
| two cases in `MarketPathProductPageTest` — a Kuwaiti product's slug asked for on the Saudi storefront's own bare address | B-18.2 | dropping the country predicate turns **2 of 6** red |
| two tests in `StorefrontThemeProductRailTest` — the rail's category and brand endpoints with NOTHING bound before them | F-10.1 | reducing the lookup turns exactly **2** red while the other 17 stay green — the record's own sentence inverted |
| `BalanceLockDeadlockConcurrencyTest` + `BalanceLockOperations` | E-09.1 | without the fix, **2 of 3** red, naming the defect |
| **The eight layers of the isolation design** at the top of `docs/gcc/GCC-14C-STAFF-COUNTRY-SCOPES.md` | G-V1.1 to G-V1.4 | `StaffScopeDocTest` and `StaffScopeDocsTest` stay green, 20 / 374 |

## Two harness traps that reverse results, recorded because each produced a green worthless test first

1. **`withHeaders()` is sticky.** It merges into the test client's DEFAULT headers, so a header named once keeps being sent for the
   rest of the test. With it, the two `ThemeRoutesStorefrontTest` tests that ask what a HEADER-LESS request is answered were served the
   Emirati theme and failed. Both new classes now pass headers per request. **Any future test whose subject is "a request that names no
   market" must do the same.**
2. **A PHPUnit process is a console.** `StorefrontCatalog::contextOfUnboundRequest()` — the only thing that reads `X-Storefront` on a
   v1 route that no middleware bound — asks `!app()->runningInConsole()` first. A test that leaves that flag as PHPUnit sets it proves
   the OPPOSITE of what it looks like: measured, the Kuwaiti request IS served the Saudi storefront's hidden category and hidden brand,
   in a green test. Both new classes switch it off the way `BuildsStorefrontCatalog::serveAsHttpRequest` does.

## For the owner

Nothing here needs a decision to be safe; these are the questions the lane refused to answer for the owner.

1. **A draft's banner edit reaches a live storefront before publish.** Pinned as a characterisation test, not endorsed:
   `ThemeBuilderWritesOnlyToADraftTest::test_a_draft_banner_edit_reaches_the_published_blocks_banner_row_today` writes a draft block's
   link through `updateBlock` and reads the changed URL back out of the shared `banners` row that the PUBLISHED version's block of the
   same `banner_id` draws. The published block's own settings are untouched — what travels is the row. `ThemeBannerLink`'s docblock
   calls it "edit in either place, last editor wins per field", so it may be the intent. **Changing it decides which edits a customer
   sees.**
2. **Three Amazon marketplaces are absent from the map** (B-05, re-derived independently this round). `ChannelAccountCountry`
   lists twenty marketplace ids and all twenty read correctly; Belgium, Ireland and South Africa appear to be missing, so an account of
   one of those reads as "country unknown" and is matched against every country's products — the exact shape the list exists to
   prevent. It is today's behaviour and not a regression, and the ids were not added because adding one from memory could cut off a
   real account. **Someone with the published list should confirm the three ids**; the alternative — making an unknown marketplace
   fail closed — changes which listings get matched and is an owner decision.
3. **E-05's "each row carries storefront, legal entity and currency" cannot be MET as worded**: a loyalty row carries no currency *by
   design* and a default-storefront row keeps the market columns empty while the switches are off. That is a ruling about what the
   requirement means.
4. **E-05's "a ledger row names the order, payment or refund behind it"** needs point-of-sale debits and points conversions to name an
   origin. That is a write into money records and was not done on this lane's own judgement.
5. **E-11 and E-17.2** each name their own owner decisions in their cards; neither was touched.
6. **G-V1.4, findability**: the design is where a reader of this tracker is reading, and it is **not on `origin/main`**. If the owner
   reads the criterion as "on main", it returns to CODED with that one word as its whole blocker.

## Two things the next reader should not mistake for defects

- **`PaidCallbackConcurrencyTest::test_without_the_register_the_same_two_deliveries_register_the_guest_twice` is a flaky NEGATIVE
  CONTROL on this machine.** It failed in a 785-test run and again in a solo re-run of 20 tests, both times with its own message: *"If
  this is 1 the race did not happen and the test above proves nothing."* The positive test beside it passes. So the register works and
  the control is not discriminating here. It is not this lane's file and was not touched.
- **Three other concurrency failures in that run were artefacts of my own two suites competing for one MariaDB server**
  (`StockConcurrencyTest`, `WalletBalanceCurrencyConcurrencyTest`, `WalletCheckoutConcurrencyTest`). All three are GREEN in the solo
  re-run — 20 tests / 398 assertions, the one failure above. **Do not run a second suite against the same server while
  `tests/Feature/Concurrency` is running**; its rendezvous and its 6-second boot barriers are timing-sensitive.

## What is left CODED on these four axes (18)

- **E (5):** E-03 (the balance-writer scanner's prefilter loses five of thirteen split spellings — **parked by the owner's
  feature-completion directive**, which this round honoured), E-05.2, E-05.5, E-11.1, E-17.2.
- **B (8):** B-02.4 (three of five price writers are covered by a structural guard and not driven), B-05.1 (the three marketplaces
  above), B-05.2 and B-09.2 (the seller Flutter app, `lavkooappseller`, local runs only), B-07.4, B-14.1 (per-endpoint search),
  B-16.1 and B-16.2 (flash and featured deals).
- **F (4):** F-07.1, F-12.1, F-15.1, F-V1.2 (the builder's permission gate is enforced at the route and nothing pins it; the handlers
  do not call `canEdit()` themselves, which is needed the day a role can hold the module without the edit capability).
- **G (1):** G-05.3 (the real layout, dashboard and people pages render for a restricted employee, and the dashboard poller combines
  the role's sections — the tests render pages to nothing).

## Runs read on this head, all on MariaDB 10.11.14 beside `tests/Feature/CiDatabaseTest`

| what | result |
|---|---|
| `tests/Feature/Catalog` (37 files) | 486 tests / 1,397 assertions, 0 failures |
| `StorefrontMoneyAndSeoTest` | 32 / 253, 0 failures |
| `tests/Feature/Catalogue` + the visibility, attribute and search-index classes | 81 / 344, 0 failures |
| `MarketPathProductPageTest`, `tests/Feature/DeepLink`, both SEO-redirect classes, `ThemeRoutesStorefrontTest`, `VendorLedgerEntryTest`, `StorefrontCacheScopeTest`, `ResolveStorefrontMiddlewareTest` | 123 / 762, 0 failures |
| `tests/Feature/Wallet` + `tests/Feature/Concurrency` + `SalesPerCompanyAndCurrencyTest` + four `StaffScope` classes | 785 / 4,753, 4 failures, **all four in Concurrency and all four explained above** |
| the four of them solo | 20 / 398, 1 failure, the flaky negative control |
| `StorefrontThemeProductRailTest`, `ThemeRoutesStorefrontTest`, `TheCustomerAppsListsAskTheirOwnStorefrontTest`, `MarketPathProductPageTest` | 45 / 427, 0 failures |
| `ThemeBuilderWritesOnlyToADraftTest` + `AdminThemeStorefrontSelectorTest` | 34 / 111, 0 failures |
| `BalanceLockDeadlockConcurrencyTest` | 4 / 39 with the fix; 2 of 3 red without it |

| `tests/Unit` + `tests/Feature/Catalogue` + `Wallet` + `Refund` + `Loyalty` (the round's regression) | 3,447 / 758,181, 3 failures, all three the executive-assessment tripwire, fixed by its own one command; `tests/Unit/Ci` 142 / 1,425 green after it |

`php scripts/ci/leak-guard.php --base=origin/main` was run before every push and reported nothing every time.

## Two reds that are on `origin/gcc/r8-integration` itself, not on this branch

The coordinator's two newest commits (`b87ff08d` the month chart, `90b875b9` the widened `transaction_ref`) make two CI guards red,
and both are in coordinator-owned files, so this lane changed nothing and reports instead. **Verified at the integration tip itself**,
not inferred from a merge: `git show origin/gcc/r8-integration:app/Repositories/OrderRepository.php | grep -c 'MIN(DAY(created_at))
day'` answers `0`, and the new migration's line 41 is `$table->string('transaction_ref', self::WIDTH)->nullable()->change();`.

1. **`CiStrictModeCoverageIsDeclaredTest::test_the_directory_that_was_blocked_is_in_a_job_and_its_statements_are_repaired`**: the
   register still expects `MIN(DAY(created_at)) day` in `OrderRepository.php`, which the month-chart fix replaced, and it also reports
   the new form as one "a strict server refuses". That second half is **no longer true**: `DAY(created_at)` is now IN the `GROUP BY`,
   so the statement is legal under `ONLY_FULL_GROUP_BY` for the plain reason rather than the clever one — exactly as the fix's own
   comment says. The REGISTER needs updating to the new form, and the guard must not be relaxed.
2. **`GccMigrationsContractTest::test_no_migration_of_this_programme_drops_renames_or_changes_on_the_way_up`**: the new migration uses
   `change()`, which that contract forbids on the way up unless the file is listed in `NOT_EXPAND_ONLY` with the decision that allowed
   it. Widening a `varchar(30)` to `varchar(100)` is an expand and the owner decided it, so what is missing is the entry and its
   reason, not a different migration.

**A merge of the integration tip into this branch was made and then undone locally, before any push**, once it turned out to import
those two reds: the branch's pushed history is untouched and `gcc/r9-egbf` is provably green on its own. Merging is the coordinator's
step, and these two guards are waiting on the other side of it.

## The coordinator's question, answered

*"If any axis E or G criterion you are proving cites that chart's figures, it may now need re-reading."* **None does.** The only test
in the repository that reads that query is `tests/Feature/Reports/MoneyReportsGroupOnlyWhatTheySelectTest`, which is
coordinator-owned and already updated with it (`grep -rln` over `tests/Feature/StaffScope` and `tests/Feature/Reports` for
`getDashboardOrders`, `day_of_week` and the chart's own names finds that file and nothing else). The four classes the axis-G criteria
cite -- `StaffReportScreensTest`, `StaffSixCountryReportMatrixTest`, `StaffTaxAndAnalyticsTest`, `StaffProductListScopeTest` -- do not
touch it, and axis E's summary criterion reads `PlatformMarketFigures` and `SettlementTotals`, which are different services.
