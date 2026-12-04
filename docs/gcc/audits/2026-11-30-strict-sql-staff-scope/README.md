# The second family of money statements a strict server refuses, and what it cost to measure it

**Tree:** worktree of `gcc/r8-m`, branch cut at `0814fdfe`. **Engine:** MariaDB 10.11.14 (`/run/mysqld/mysqld.sock`), database
`pharmacy_testing_m`, `DB_STRICT_TESTS=1`, `vendor/bin/phpunit -c phpunit.mysql.xml`. **Nothing here was run against production, and no
migration was run anywhere but that throwaway database.** The pilot runs MariaDB 11.4.2, which this container cannot be given, so every
reading below is evidence that the SQL is acceptable to a strict MariaDB and is not a substitute for the CI job itself.

## Why this was done

`tests/Unit/Ci/CiStrictModeCoverageIsDeclaredTest` declared `tests/Feature/StaffScope` **BLOCKED**: "14 failures in 50 tests under strict
mode on MariaDB 10.11.14, every one error 1055 on `order_transactions.created_at` or its siblings". A directory declared blocked needs code
changed before it can join a strict-mode job, and the register deliberately refuses to call that one line of YAML. The application's own
connection is not strict (`config/database.php` sets `strict => false`, which makes Laravel send
`sql_mode='NO_ENGINE_SUBSTITUTION'` and so REMOVES `ONLY_FULL_GROUP_BY` even on a MySQL 8 server whose own default has it), so none of
these statements 500s today — they answer with a value taken from an arbitrary row of the group.

**Twelve statements in nine files**, in five shapes. The first pass measured only the three report files the register's entry named, which
found eight of the twelve; running the WHOLE directory found four more in two shapes that are not `ONLY_FULL_GROUP_BY` at all. That is the
lesson of this batch: a register entry that names three files is a measurement of three files.

## What the 14 failures were

Measured before any change (`tests/Feature/StaffScope/StaffReportScreensTest`, `StaffSixCountryReportMatrixTest`,
`StaffTaxAndAnalyticsTest`): **50 tests, 14 failures, 210 assertions, 33s**. Five distinct statements, counted by the error the engine
reported:

| Error 1055 on | Statement | Where |
| --- | --- | --- |
| `order_transactions.created_at` (4) | `select IFNULL(sum(seller_amount),0) sums, YEAR(), MONTH(), DAY(), DAYNAME() … group by year, month` | `OrderTransactionRepository::getListWhereBetween` |
| `orders.created_at` (5) | the same four date parts `… group by year, month, day_of_week` | `OrderRepository::getListWhereBetween` |
| `order_details.id` (3) | `select *, sum(qty*price), sum(discount) … group by order_id` | `Admin\TransactionReportController`, `Vendor\TransactionReportController` (eager-load closure) |
| `orders.id` (1) | `withSum('details','tax')`, whose subquery correlates on `orders`.`id`, `… group by seller_id` | `Admin\VendorProductSaleReportController::exportVendorReport` |
| `orders.created_at` | `select sum(discount_amount) …, YEAR(), MONTH() … group by seller_id order by created_at desc` | `Admin\ReportController` (vendor earning report, **four** statements of this shape) |

Screens behind them: `/admin/dashboard`, `/admin/dashboard/earning-statistics`, `/admin/dashboard/order-statistics`,
`/admin/transaction/order-transaction-list` and its Excel export, `/admin/report/vendor-earning-excel-export`,
`/admin/report/vendor-report-export`, and the seller panel's and seller API's own earning charts.

## What running the WHOLE directory then found: 4 more failures, two shapes 1055 would never have caught

**778 tests, 4 failures, 21,172 assertions, 10m17s.** Neither failure is a GROUP BY problem, and neither was reachable from the three
report files:

| Error | Statement | Where | Screen |
| --- | --- | --- | --- |
| **1140** "Mixing of GROUP columns … illegal if there is no GROUP BY clause" (2) | `selectRaw('sum(credit) as total_credit, sum(debit) as total_debit')` … `->latest()` — an aggregate over the whole filtered set, with no GROUP BY, sorted by `created_at` | `WalletTransactionRepository::getListWhereSelect`, `LoyaltyPointTransactionRepository::getListWhereSelect` | the wallet and loyalty report screens (`StaffLedgerScopeTest`) |
| **1366** `Incorrect integer value: '' for column products.sub_category_id` (2 tests, 6 inserts) | the bulk product import writes the empty cell of `sub_category_id`, `sub_sub_category_id` and `brand_id` straight into integer columns | `ProductService::getImportBulkProductData` → `ProductRepository::addArrayAndGetIds` | `/admin/products/bulk-import` (`StaffBulkImportTest`) |

The 1366 is the one that is **not** about `ONLY_FULL_GROUP_BY` but about `STRICT_TRANS_TABLES`, which `DB_STRICT_TESTS=1` also switches on.
Those three cells are explicitly allowed to be empty (`$skip` in the import), so this is the ordinary path of a sheet that has no
sub-category, not an edge case.

## What was changed, and why each change moves no money

Every repair makes the statement legal by naming what it already meant, not by relaxing anything. `config/database.php` is **not**
touched: the application connection stays lenient and the test connection stays the strict one, which is what the register assumes.

1. **`OrderTransactionRepository::getListWhereBetween`** now selects the date parts of the grouping it was given and no others
   (`month` → year and month, `day` → month and day, `day_of_week` → the day's name). Nothing read the others: every caller
   (`Admin\DashboardController`, `Vendor\DashboardController`, `RestAPI/v3/seller/SellerController`) hands the rows to
   `DashboardService::getDateWiseAmount()` or its USD twin, which read `sums` and the one key they grouped by. Same groups, same sums.
2. **`OrderRepository::getListWhereBetween`** selects `MIN(DAY(created_at)) day` instead of `DAY(created_at) day`. The grouping
   (`year, month, day_of_week`) is unchanged, so every `sums` is unchanged. See the open question below: this makes the statement legal
   and the value deterministic, and it does not make the per-day chart right.
3. **Both `TransactionReportController`s** select `order_id` and the two sums instead of `*`. These rows are one aggregate per order, so
   every other column of them was already an arbitrary line's; the only columns anything reads are
   `order_details_sum_price` and `order_details_sum_discount` (`TransactionReportService`, `TransectionReportPdfService`, the two
   `order_wise_pdf` views) plus the key the relation matches on.
4. **`exportVendorReport`**: `withSum('details', 'tax')` is removed. `resources/views/file-exports/vendor-report.blade.php` shows the
   order total, the commission and the refund rate and never reads `details_sum_tax`. The column was dead, and it could not have been
   right: correlated on one order's id under a grouping by seller, it was one arbitrary order's tax standing for a seller's whole period.
   Adding a tax column to that export is a product decision and belongs in a request for one.
5. **`Admin\ReportController`**, four statements (coupon discount borne by the admin, deliveryman incentive, tax, refund): the year and
   month of an arbitrary order are no longer selected (no table built from these rows reads them — each keeps the owner's id and the sum),
   and `latest('created_at')` becomes `orderByRaw('max(created_at) desc')`, which is the newest row OF EACH GROUP. Same groups, same sums.
6. **`WalletTransactionRepository` and `LoyaltyPointTransactionRepository`**, `getListWhereSelect`: the `->latest()` is removed. These
   statements are two sums over the whole filtered set with no GROUP BY, which is **one** row; sorting one row changes nothing, and sorting
   an implicit group by a column it does not name is what error 1140 is. `latest()` is left alone everywhere else in both files, which is
   why the guard reads the statement rather than the file.
7. **`ProductService`**, the bulk import row: `sub_category_id`, `sub_sub_category_id` and `brand_id` are cast with `(int)`. That writes
   what a lenient server already stores for an empty cell — **0** — so no imported row changes. Whether an absent sub-category or brand
   should be stored as `NULL` instead, which is what the form path stores, is a data question and **not** decided here: it would change
   stored values, and the strict-mode blocker does not require it. The `category_ids` JSON of the same row already records those positions
   as `''`, so 0 is also the value the rest of the row is consistent with.

## What it measures at now

- The three report files: **50 tests, 0 failures, 515 assertions** under `DB_STRICT_TESTS=1` on MariaDB 10.11.14, and the same 50/515 on
  SQLite, so nothing was traded for it. (Before: 50 tests, 14 failures, 210 assertions.)
- `tests/Feature/StaffScope` whole, under `DB_STRICT_TESTS=1` on MariaDB 10.11.14: **778 tests, 0 failures, 21,182 assertions, 8m41s**.
  (Before: 778 tests, 4 failures, 21,172 assertions, 10m17s.)
- The directory now has its own CI job, `tests-strict-mode-staff-scope` ("Strict-mode staff scope tests, MariaDB 11.4.2"), rather than a
  line appended to the serial strict run, which measured 82.3 of its 110 minutes in run 682 and whose own comment says to split rather than
  raise the bound. It is the third job to set `DB_STRICT_TESTS: '1'`, and
  `CiStrictModeCoverageIsDeclaredTest::test_every_strict_mode_job_really_puts_the_connection_in_strict_mode` now declares three.
- New: `tests/Feature/Reports/MoneyReportsGroupOnlyWhatTheySelectTest` — the figures of the two repositories under each grouping, the
  characterisation below, and a source guard per repaired shape, in a directory a strict-mode job already runs.

## Then `tests/Feature/PlatformAdmin`, which the register called a likely second instance of the same 1055

It said: "sixty files, and the platform overview reads the same money reports the staff scope does, so it is a likely second instance of the
1055 below rather than a safe bet". Right about where to look, wrong about which defect: **1,140 tests, 23 failures and 13 errors**, all of
them error 1055 on `orders.currency_code` or `vendor_settlements.currency`, from four statements that repeat their grouped expression in the
GROUP BY.

**The cause is an engine quirk, not a defect in the application, and that matters for how it is repaired.** MariaDB's
`ONLY_FULL_GROUP_BY` check matches a selected expression against the grouped ones **structurally**, not by what they compute. Measured on
10.11.14 in a probe database:

| Statement | Answer |
| --- | --- |
| `SELECT CASE WHEN c IS NOT NULL THEN UPPER(TRIM(c)) END … GROUP BY CASE WHEN c IS NOT NULL THEN UPPER(TRIM(c)) END` | runs |
| the same with two conditions (`c IS NOT NULL AND rate = 1`) | **1055** |
| the same with the condition in a nested `CASE … = 1` | **1055** |
| `IF(rate = 1 AND c IS NOT NULL, UPPER(TRIM(c)), NULL)` repeated | **1055** |
| `SELECT <any of those> AS currency … GROUP BY currency` | runs |

So a repair that rewrites the expression into a shape the matcher happens to like is a bet on one engine version, and the pilot runs 11.4.2,
which this container cannot be given. Grouping by the NAME the select gives needs no matcher, is the same grouping, and works on MySQL 8 too.
That is the repair, in `PlatformMarketFigures::sales()`, `paymentsOfMarket()` and `taxOfMarket()`, and in
`PlatformSettlementFigures::forMarket()`.

**It rests on one premise, and the premise is the interesting part.** An identifier in a GROUP BY resolves to a column of the FROM clause
**before** a select alias. So if `orders` ever gained a column called `market`, `entity_id`, `currency` or `method`, those statements would
silently group by that column and the figures would change with nothing failing. For `orders` the premise holds and is now guarded
(`tests/Feature/PlatformAdmin/MarketFiguresGroupByOutputNamesTest`: no migration adds one of those four, the schema the tests build has
none, and two currencies of one company still come back as two rows). For `vendor_settlements` it does **not** hold -- that table has a
`currency` column -- so the settlement report's output is named `settled_currency` instead, which no column is, and the key the API answers
is unchanged.

`pricedOrder()` also stopped being `CASE WHEN … THEN 1 ELSE 0 END` compared with 1 and became the bare condition, in all seven places that
read it. Which orders count is unchanged, including when the condition is NULL: a `CASE` with no `ELSE` answers NULL either way, and a
`SUM`'s `ELSE 0` takes 0 either way.

After the repairs: **1,144 tests** (the four of the new guard included), **0 failures**, 29,003 assertions, 9m51s, `DB_STRICT_TESTS=1`, MariaDB 10.11.14. The two
directories are one CI job, `tests-strict-mode-staff-scope`, 1,922 tests, 18m32s measured on one shared four-core box (8m41s and 9m51s).

## Then `tests/Feature/Storefront`, the hole M2-15 names, and the two errors in it are a different animal

M2-15's open criterion said it: "`tests/Feature/Storefront` ... where five of the six journey stages live ... is 223 files, which is beyond
what a worktree sharing four cores with the integration gate can measure". It is 236 files and **5,266 tests**, and it measured in
**35m28s** -- so it is a job (`tests-strict-mode-storefront`, 120 minutes over a 110-minute `timeout`) and not a coordinator's errand.
After the two tests below were given their third reading: **5,266 tests, 0 failures, 0 errors, 29,338 assertions, 32m54s**, 15 skipped.

**Two errors, and neither is `ONLY_FULL_GROUP_BY`.** Both are tests that deliberately measure what a LENIENT server does with a value the
column cannot hold, and a strict server refuses instead of coercing:

| Test | What it measures on a lenient server | What a strict server does |
| --- | --- | --- |
| `RefundGivesBackTheOriginalPaymentTest::test_a_gateway_reference_longer_than_the_order_can_hold_is_paid_as_before_and_records_nothing` | a 32-character gateway reference (an OPP or HyperPay id) is cut to 30 by `orders.transaction_ref`, so the refund mechanism's join finds no payment and the buyer is paid at today's rate, silently | **error 1406, and the ORDER IS REFUSED** |
| `ThemeScheduleMarketClockTest::test_the_column_really_does_store_zero_and_the_runner_reads_zero_as_due` | a 2099 moment in `theme_versions.publish_at` (a `TIMESTAMP`, whose range ends in 2038) is stored as `0000-00-00`, which `ThemeVersion::dueToPublish()` reads as already due | **error 1292, and the write is refused** |

Both tests now assert that third behaviour under `DB_STRICT_TESTS=1` and keep every assertion they had on a lenient server and on SQLite
(29 tests: 181 assertions strict, 187 lenient, 184 on SQLite with one skip). Nothing was weakened to make the directory green: what was
missing was the third reading, and the third reading is the useful one, because it is the **measured blast radius of hardening
`config/database.php`** at those two columns -- an order refused where one is silently shortened today, and a theme schedule refused where
one silently becomes due. The application already refuses the second itself (`ThemeScheduleClock::TOO_LATE_FOR_THE_COLUMN`); nothing
refuses the first.

## And `tests/Feature/Security`, where strict mode found a fixture lying and a guest-id defect nobody had pinned

The register's reason for this directory was cautious -- "it runs a real queue worker and a shared cache store, so a strict connection is a
second variable on top of the two it already varies" -- and measuring it was worth more than the caution: **4,480 tests, 46 failures and 3
errors**, of three causes and not one. Two are repaired here and the third is the owner's, so the directory's declaration moves from NOT
MEASURED to **BLOCKED by one named decision**, measured after the repairs: **4,480 tests, 6 failures, 18,018 assertions, 19m59s** --
`HiddenProductExposureTest` four times and `SellerApiSearchScopeTest` twice, every one of them that single defect.

**1. A fixture that was narrower than production, which is why no test could see the truth.** 42 of the 49 are
`1265 Data truncated for column 'u_id'` / `1366 Incorrect integer value: '<a UUID>'` on `order_edit_histories.u_id`. The real migration
(`2026_01_11_211839_create_order_edit_histories_table`) declares `uuid('u_id')` and the application writes a UUID; two test worlds declared
it `unsignedBigInteger`. On a lenient server the UUID was silently truncated to 0 and **every assertion still passed**. Corrected in
`tests/Support/BuildsPanelOrderEditTables` and in `SellerApiOrderEditProductsTest`'s own world, which is a fixture correction and not a
behaviour change: `VendorOrderEditProductsTest` 91 tests and `SellerApiOrderEditProductsTest` 72 tests are green under strict mode after it.
This is the same class of defect the refund test's docblock already warned about ("the fixture used to declare the column wider than
production so no test in the repository could see it at all") -- in the other direction.

**1b. And one more write a strict server refuses, repaired because every reader agrees it is inert.** The seventh failure was
`CustomerPasswordResetWebTest::test_the_code_sent_again_by_the_website_resets_the_password`, and the cause is
`'temp_block_time' => 0` in `ForgotPasswordController::resendPhoneOTPRequest()`: the column is a nullable `timestamp`, and `0` is a zero
date, which `NO_ZERO_DATE` -- part of what Laravel's strict mode asks for -- refuses with error 1292. **The code has already been TEXTED to
the customer four lines earlier**, so a refused write leaves them holding a code the server never stored, and the reset cannot be
completed. Written as `null` now, which is what the same controller's other path already writes for the same state, and
`tests/Unit/Security/ABlockTimeThatIsNotSetTest` is the proof that it decides nothing: `OneTimeCodeBlock` and both of the controller's own
comparisons answer "not blocked" for a zero date and for `null` alike, and a row blocked a moment ago is still blocked. Read in all three
modes (34 tests with the two existing files, green on strict MariaDB, lenient MariaDB and SQLite).

**2. A defect nobody had pinned, and it is the owner's.** The remaining failures are
`1366 Incorrect integer value: 'guest-1' for column carts.customer_id`, through `POST /api/v1/cart/add`.
`APIGuestMiddleware` passes a request on the PRESENCE of `guest_id` -- its own docblock says "the mobile API accepts any guest id a caller
names" -- `CartManager` takes that value as the owner of the cart row, and `carts.customer_id` is `bigInteger`. So on the server as it runs
today:

- `guest-1` and `guest-2` are both stored as owner **0**: two API callers with different guest ids hold each other's cart rows. Ids issued
  by the WEBSITE are row ids of `guest_users` and are never zero, so this is reachable from the API and not from the browser;
- an id beginning with digits is cut at the first non-digit, which lands on a number the website does issue to a real guest.

`tests/Feature/Cart/CartRowOwnershipTest` settled who may change a cart row and pins the NUMERIC cases (a guest id that is a customer's id,
a guest who shares a customer's number). This one is outside it. **The reproducer is
`tests/Feature/Cart/AGuestIdThatIsNotANumberTest`** (5 cases: the middleware's own check, the writer and the column type, the two coercions
on a lenient MariaDB, and the refusal under strict mode -- read in all three modes), and it changes nothing.

**Recommended, for the owner to decide, because each option changes which requests are accepted:**

- **A -- refuse a `guest_id` that is not a positive integer** in `APIGuestMiddleware`, with the 401 it already answers when the field is
  absent. Smallest change, and it closes the collision at the door. Cost: a client that has been sending a non-numeric id stops working,
  and nobody here knows whether a released app does.
- **B -- give guests their own column** (a string `guest_token`), leaving `customer_id` to customers. Correct, and a migration on a hot
  table plus every cart read.
- **C -- leave it.** Then the API's guest carts are shared between callers whose ids are not numbers, and `strict => false` must stay.

## What hardening `strict => false` would now cost, as far as it has been measured

| Found | Where | State |
| --- | --- | --- |
| 16 statements in 11 files, errors 1055, 1140 and 1366 | the staff scope and platform admin screens | **repaired** on this branch |
| 33 statements, error 1055 | the six report controllers, reachable only with `date_type=this_month`, `this_week` or `today` | **15 REPAIRED 2026-12-04** (`Admin\ReportController`, measured by `EarningReportFiguresPerDateFilterTest`); the other 18 counted and bounded (`ReportsAStrictServerStillRefusesTest`), not repaired |
| 1 order write refused | `orders.transaction_ref` is varchar(30) and gateway ids are longer | measured here; no fix, and the application does not notice today |
| 1 schedule write refused | `theme_versions.publish_at` is a `TIMESTAMP` and the tables have no migration | measured here; the application refuses it itself already |
| 2 endpoints that would undo the hardening | the TaxModule vendor tax report, admin screen and seller API, which `SET sql_mode` per request | recorded by the M track of 2026-11-25; guarded by `NoDirectSqlOutsideMigrationsTest`'s allow-list, not repaired |
| every guest cart write of the mobile API whose `guest_id` is not a number | `carts.customer_id` is `bigInteger` and the API accepts any id a caller names | measured here, reproducer written, **three options for the owner** above; today those callers share one cart |
| 2 test worlds that hid a truncation rather than a defect | `order_edit_histories.u_id` declared an integer where production says `uuid` | **corrected** on this branch (fixture only) |

Everything else in `tests/Feature/StaffScope`, `tests/Feature/PlatformAdmin` and `tests/Feature/Storefront` -- **7,188 tests** of the three
directories together -- runs under `ONLY_FULL_GROUP_BY` and `STRICT_TRANS_TABLES` with nothing else to say.

## The one open question for the owner

**Which date the admin dashboard's chart of a MONTH credits a day's takings to.** `OrderRepository::getListWhereBetween` is one query
feeding all three charts, grouped by `year, month, day_of_week`; the caller then filters the rows in PHP by the key of the chart it is
drawing. For the year chart and the week chart it adds up whole groups and is right. For the month chart it looks a row up by `day` —
which is not grouped — so **one date of each weekday carries that whole weekday's takings and every other date of the month reads zero**.
The month total is right, which is why this has gone unnoticed.

Measured (`MoneyReportsGroupOnlyWhatTheySelectTest::test_the_chart_of_one_month_still_puts_a_whole_weekdays_takings_under_one_date`): two
paid orders, 10.00 on Sunday 2026-01-04 and 30.00 on Sunday 2026-01-11, read as 40.00 on the 4th and 0.00 on the 11th.

- **Option A — group by the day as well** (`year, month, day, day_of_week`). The month chart becomes right: each date shows its own
  takings. The year and week charts are arithmetically unchanged (finer groups, summed in PHP by the caller). Cost: the figures the month
  chart shows MOVE — a reader who screenshotted yesterday's chart sees different bars — and that is a figure a reader is shown, so it is
  not this track's decision.
- **Option B — leave it as it is** (today, after this batch). `MIN(DAY(created_at))` is the arbitrary value made explicit and
  deterministic: measured on MariaDB 10.11.14 the lenient server already answered exactly these rows, `day` included. No figure moves, and
  the month chart stays wrong in the way it has always been wrong.

Nothing is blocked by this: `tests/Feature/StaffScope` is strict-clean either way. Option A is the recommendation.

## The family this did NOT touch, counted and bounded

One shape of this defect runs through the six report controllers and is reached by no test in the suite, because every report screen opens
on `this_year` and only `date_type=this_month`, `this_week` or `today` goes near it:

| Shape | Count |
| --- | --- |
| `groupBy(DB::raw("DATE_FORMAT(created_at, '%D')"))` while the select names `YEAR()`, `MONTH()`, `DAY()` or a `'%W'` day name, and the order names `created_at` | **0** (was 33) |
| `selectRaw("*, ...")` **with an aggregate** over a GROUP BY | **0** |

By file: `Admin\ReportController` **0 (was 15)**, `Vendor\TransactionReportController` **0 (was 6)**,
`Admin\OrderReportController` **0 (was 3)**, `Admin\ProductReportController` **0 (was 3)**,
`Admin\TransactionReportController` **0 (was 3)**, `Admin\VendorProductSaleReportController` **0 (was 3)**.
**NONE REMAIN: the whole family of thirty-three is repaired, 2026-12-04, each with its figures measured on both sides.** All six keys stay
in the register at zero so a report written the old way tomorrow makes a count too high.

### 2026-12-04 — fifteen of the thirty-three repaired, and the measurement that made it possible

`Admin\ReportController`'s fifteen are gone, five each in `getEarningDataForToday`, `earningReportThisWeek` and
`earningReportSameMonth`. The file stays in the register's list at zero so a return cannot pass unnoticed.

What was missing was never the repair but the measurement, which is what the paragraphs below correctly insisted on.
`tests/Feature/Reports/EarningReportFiguresPerDateFilterTest` supplies it: it calls `earningReportCommonFilter()` once per date filter and
asserts every non-zero figure of its buckets, with a fixture holding two delivered orders **seven days apart in the same month**, so they
share a weekday and a wrong repair would merge them.

| | before the repair | after |
| --- | --- | --- |
| figures, SQLite and MariaDB 10.11.14 | `earn_from_order [1 => 90, 8 => 180]`, `commission [1 => 1, 8 => 2]`, `total_tax [1 => 10, 8 => 20]` | identical |
| `DB_STRICT_TESTS=1`, MariaDB 10.11.14 | **3 of 4 cases ERROR** — today, this_week, this_month; the this_year control passes | **4 of 4 pass** |

The repair was figure-preserving by construction, which is why these fifteen could go first while the other eighteen cannot:

- **ten statements** (today, this_week) selected `DATE_FORMAT(created_at, '%W')`, the weekday NAME their consumers key on, so the grouping
  became `'%W'`. One group within a day; seven distinct weekdays within a week. Nothing merges.
- **five statements** (this_month) selected `YEAR(created_at), MONTH(created_at), DAY(created_at)`, and their consumer keys on the day
  NUMBER, so the grouping became those three. Within one month the day number and the day ordinal are one for one. Nothing merges.

All fifteen also now order by `max(created_at) desc` rather than `latest('created_at')`, which named a column no group named -- the repair
the four vendor-earning statements already carried. `MoneyReportsGroupOnlyWhatTheySelectTest` counts nineteen of them in this file now,
up from four, with the composition written at the assertion.

### 2026-12-04 — six more, and the "harder half" prediction was wrong about them

`Vendor\TransactionReportController`'s six are gone too: three in the order chart and three in the expense chart, each the same three
shapes (`*_same_month`, `*_this_week`, `getFor*Today`). These came before the admin panel's remaining twelve because this is a
**seller-facing** screen. The file stays in the register at zero.

**The prediction that these would be the harder half is false, and the dispatchers are why.** Both
`order_transaction_chart_filter` and `expense_transaction_chart_filter` reach the month method only when
`$from_year == $to_year` AND `$from_month == $to_month`; a wider range goes to `*_same_year` or `*_different_year`, and `this_month` is
built as `date('Y-m-01')` to `date('Y-m-t')`. So the month branch never sees two months and `YEAR/MONTH/DAY` groups exactly as `'%D'` did.
The week and today statements select the weekday NAME and their consumers compare against the weekday NAME, so `'%W'` is the grouping they
already described.

| | before the repair | after |
| --- | --- | --- |
| figures, SQLite and MariaDB 10.11.14 | 7 cases, 10 assertions | identical, both engines |
| `DB_STRICT_TESTS=1`, MariaDB 10.11.14 | **6 of 7 cases ERROR** with 1055 on `orders.created_at` — the ORDER BY no group names | **7 of 7 pass** |

Measured by `tests/Feature/Reports/VendorTransactionReportFiguresPerDateFilterTest`, which also records **the one real difference from the
admin report**: these consumers ASSIGN (`$order_amount[$inc] = $match[...]`) where the admin's accumulate (`+=`). So a grouping that split
one of the admin's buckets would still add up, while here the last matching row would simply win. That makes the single-month guarantee
load-bearing rather than incidental, which is why it was checked at the dispatcher instead of being taken from the method's name.

**The twelve that remained needed a figure each**, and the "a range can span a month" prediction had to be re-tested per controller
rather than assumed for the group, because it had been wrong once. Both were done the same day: the section below is that work.

### 2026-12-04 — the last twelve, in four admin controllers, and every one of the thirty-three now has a figure

`Admin\OrderReportController` 3, `Admin\ProductReportController` 3, `Admin\TransactionReportController` 3 and
`Admin\VendorProductSaleReportController` 3 are gone, which closes the family. Measured by
`tests/Feature/Reports/AdminChartFiguresPerDateFilterTest`, in two passes, because the order-report three went first and the other nine
followed:

| pass | `DB_STRICT_TESTS=1`, MariaDB 10.11.14, before | after |
| --- | --- | --- |
| `Admin\OrderReportController` (3) | **5 of 6 cases ERROR**, the `this_year` control passing | 6 of 6 pass |
| the other nine, in three controllers | **6 of 12 cases ERROR** — exactly the six belonging to the three unrepaired controllers, while the six already repaired passed | **12 of 12 pass** |

and the figures, which are what the repair had to leave alone: **19 assertions, identical on SQLite, MariaDB 10.11.14 lenient and
MariaDB 10.11.14 strict, before and after.** The 1055 in all six was on `created_at` — `products.created_at` for the product chart,
`orders.created_at` for the other two — raised by the ORDER BY that no group named, which is why the sort is half of every one of these
repairs.

**The "harder half" prediction was wrong about all eighteen outside `Admin\ReportController`, and each was re-tested rather than grouped
with the six that disproved it first.** Every one of the four dispatchers here carries the same guard the vendor pair does —
`all_product_chart_filter`, `order_transaction_chart_filter`, `expense_transaction_chart_filter` and `seller_report_chart_filter` reach
their month method only when `$from_year == $to_year` AND `$from_month == $to_month` — and `this_month` is `date('Y-m-01')` to
`date('Y-m-t')` in each. So the month branch never sees two months, and `YEAR/MONTH/DAY` groups exactly as `'%D'` did.

**What the fixture had to prove, and what it cost to prove it.** These four consumers ASSIGN, like the vendor's and unlike the admin
earning report's, so each month case puts **two sales of one day** in the fixture and asserts their SUM: a grouping that split that day
would keep the last row and lose the other, silently. The product chart also forced a harness decision worth recording — it counts rows
through the `Product` MODEL, whose global scopes eager-load translations and reviews and whose locale comes from a business setting, so a
bare `products` table answers `no such table: business_settings`. Rather than copy a product world, the file reuses
`Tests\Support\BuildsProductCatalog`, the builder the storefront visibility tests already maintain; the three money charts need none of
it and keep their own two tables.

`MoneyReportsGroupOnlyWhatTheySelectTest` now holds the sort half of all eighteen outside `Admin\ReportController` in a per-file census
(6 / 3 / 3 / 3 / 3), beside the nineteen it already counted in that file, so a revert of any one of them fails a test rather than waiting
for a strict server to find it.

### 2026-12-04 — and the two endpoints that stripped the mode themselves, deleted the same day

`Modules/TaxModule`'s admin and seller-API tax reports each ran `SET sql_mode=(SELECT REPLACE(@@sql_mode,'ONLY_FULL_GROUP_BY',''))` in
their CONSTRUCTOR, on every request. Both statements are deleted, and the measurement is that neither query ever needed one: every
`groupBy` in the module but one is a COLLECTION `groupBy` done in PHP after the rows are fetched, the one SQL grouping
(`OrderTaxRowsReconciler::recordedTaxOf`) groups by `order_id` and selects `order_id, SUM(tax_amount)`, and the only aggregate in either
controller has no `GROUP BY` and selects nothing else.

`tests/Feature/StaffScope/TaxReportsNeedNoLooseSqlModeTest` drives the real path of both — the admin screen's query and raw shop sum, and
the seller API v3 `GET get-vat-tax-report-list` — and asserts the order ids, the totals (2 orders, 300.0, 15.0) and the per-tax figures.

| | statements present | deleted |
| --- | --- | --- |
| SQLite | **1 ERROR + 1 failure** | **4 of 4**, 7 assertions |
| MariaDB 10.11.14, `DB_STRICT_TESTS=1` | 1 failure; the data cases passed only because the statement had just stripped the mode | **4 of 4**, 7 assertions, the mode enforced |
| MariaDB 10.11.14 lenient | — | **4 of 4**, 7 assertions |

The SQLite ERROR is a second defect the deletion fixes: the seller API's statement had NO driver guard, so it threw `near "SET": syntax
error` and that endpoint could not be CONSTRUCTED on any connection but MySQL or MariaDB. It lives in `tests/Feature/StaffScope` so the
strict-mode MariaDB job runs it.

**What this does NOT license.** `config/database.php` keeps `'strict' => false`. Both reasons it had to stay are now gone — this family is
repaired and that pair is deleted — but nobody has established that the WHOLE application is strict-conformant: the strict CI jobs run
named directories, not every suite. So hardening it is an owner decision whose evidence is a full strict-mode run that does not exist yet,
and `ReportsAStrictServerStillRefusesTest` asserts the setting so it cannot change silently instead.

**A correction to this document's own first draft, measured rather than argued.** It said the second shape numbered 20, counted as
`selectRaw("*` occurrences. That number is wrong and the real one is **zero**: all twenty of those statements are plain row selects with
one computed column and NO grouping, which a strict server accepts without complaint, and the two that did carry a `GROUP BY` are the ones
repaired above. Counting a pattern is not the same as counting a defect, so what is now held at zero is the PAIR -- `select *`, an
aggregate, and a grouping.

`ReportGroupingMatchesWhatItSelectsTest` repaired the `'%M'` and `'%Y'` members of this family across eleven call sites and measured that
the figures of every reachable path were unchanged. **These thirty-three were already measured and recorded by the M track of
2026-11-25**, in `docs/gcc/tracker/coverage-gaps.md` ("MEASURED, NOT FIXED"), and that record is more careful than the obvious argument, so
it is adopted here rather than restated: the dispatchers do route a range by span, so a `'%D'`-grouped method is single-month by contract --
but **several of these sites SELECT the weekday name (`'%W'`) while grouping by the day of the month with its ordinal suffix (`'%D'`), and
their consumers key on the weekday name**, so whether a given site merges anything differs site by site and each needs its own figure
measured before and after. Thirty-three sites with thirty-three figure checks is a batch of its own, and it is the money lane's.

Nothing in this suite ran them either, and that is no longer true of the fifteen: `EarningReportFiguresPerDateFilterTest` runs them, which
is what made their repair provable. Every report screen still opens on `this_year`, and `tests/Feature/Reports` is in the serial
strict-mode job and green -- now including that file, which before the repair would have made it red. `tests/Feature/Reports/ReportsAStrictServerStillRefusesTest` is what this round adds -- not a repair and not a second
analysis, but a count with teeth in both directions (a new statement makes a count too high; a repair makes one too low and has to be
recorded in the coverage-gaps entry, in the tracker and there, with the figures it measured), the `select *` pair held at zero, and the
dispatcher's routing read out of the source rather than asserted in prose.

### And two endpoints that remove the rule from their own session

`Modules/TaxModule/.../Admin/Reports/VendorTaxReportController.php:42` and `.../Api/v3/VendorTaxReportController.php:39` both execute, at
REQUEST time, `SET sql_mode=(SELECT REPLACE(@@sql_mode,'ONLY_FULL_GROUP_BY',''))` -- found and recorded by the M track of 2026-11-25, in
the coverage-gaps register and in `NoDirectSqlOutsideMigrationsTest`'s allow-list, labelled **"DEFECT, recorded not accepted"** so the
guard is honest about what is there. It matters to the table above: **hardening `config/database.php` would not make those two endpoints
correct.** They would remove the protection again for their own session, and one of them is a seller-facing API rather than an admin
screen.
