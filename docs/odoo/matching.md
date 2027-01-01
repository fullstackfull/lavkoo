# Matching and closing

The centre compares what each side says of one event, keeps the answer with its evidence, and shows what does not agree. It reads. It never writes to Odoo, to a ledger or to a document.

## State

| Piece | State |
|---|---|
| Comparison from both ends, by event and line, for document, stock, settlement, bank and tax | built, run on SQLite, MariaDB 10.11 and MySQL 8.0 |
| Shares: one payout of many orders, many payouts of one order, each amount once | built |
| Limits of rounding, by kind and currency, agreed to by two people | built |
| Differences by weight, amount and age, with person, reason, evidence, due day and trail | built |
| Corrections asked and agreed to by two, handed to the part that owns the document, compared again | built; no part takes corrections yet |
| Daily run, run of a whole month, frozen result, late events, approval of the shop's report | built |
| Locks and profit of the books | passed on the simulator of 17, 18 and 19; not run on a real Odoo |
| "Documents and matching" on the page of an order, a purchase and a vendor settlement | built |
| The same on the pages of expenses, supplier bills and channel settlements | waits for the parts that own those pages: one line, below |
| Real rows | `taxes`, `expenses` and the settlements of channels, gateways and carriers give them; the others are on their way. See "Open with other parts" |

Every switch is off for every company. Nothing is switched on in production.

First step for whoever goes on: `vendor/bin/phpunit tests/Unit/Odoo/Matching tests/Feature/Odoo/Matching`, then read `MatchingRuns` (when) and `EventComparison` (what it means).

## How a part joins

| The part has | It does |
|---|---|
| Records to compare | implements `GivesRowsToMatch`, tag `odoo.matching`, by the rules in [SHARED_NAMES.md](SHARED_NAMES.md) |
| A side that can be read to its end and be empty | also implements `SaysHowFarItRead`. Without it an empty needed side is "not read" |
| A switch of its own | also implements `MayBeSwitchedOff`. Without it a source that is off is "not read" and keeps every month from being approved |
| Documents it can correct | implements `TakesCorrections`, tag `odoo.corrections`; the number of a correction is taken once |
| A reason why two profits differ | implements `ExplainsTheProfit`, tag `odoo.profit_bridge`; its words are a code with the translation `odoo_matching_line_<code>` |
| A new kind | adds `odoo_matching_kind_<kind>` in every language |
| A page of a record | adds `@include('admin-views.odoo.matching._papers', ['type' => 'expense', 'record' => $id])` |
| A day it wants to write on | asks `ClosedMonths::firstOpenDay()` first |

## Open with other parts

- `TaxesToMatch` gives no row while its switch is off, and does not say so. Until it implements `MayBeSwitchedOff` (`isOnFor()` answers with its switch for the comparison), no month can be approved where that switch is off.
- `TaxesToMatch` names `tax_class` for the shop and not for Odoo. Equal taxes are therefore "no evidence", because nobody has shown that the class is the same. The ties of its rules to the taxes of Odoo can name the class on that side.
- `ExpenseRows` too gives no row while its switch is off and does not say so.
- `ExpenseRows` gives each payment of an expense as an event of its own (`expense_payment:<id>`) with a row of the shop alone, in a kind that needs Odoo. Each of them will stand as "here and not in Odoo". Payments need a kind of their own, or their row from Odoo or the bank.
- The page of an expense does not show "documents and matching" yet: the one line of the table above, with the type `expense`.
- The menu of the books (`accounting/odoo/_books-menu.blade.php`) has no entry for this centre yet. The pages are reached from each other, from the records and by address.

## What was found

- `OdooThreeWayReconciliation` compares sums of a period. Five more and five less are nothing there. It stays as it is; this centre compares event by event beside it.
- `Marketplace\ReconciliationService` and `SellerReconciliationService` compare the shop with itself. They stay and are not replaced.
- A profit in the shop is an estimate until its costs are recorded, and the books only know what was posted. They are not expected to be one figure.
- `res.company` has other locks in each release: `period_lock_date` in 17, `sale_`, `purchase_` and `hard_lock_date` from 18. Each name is asked for before it is read. Source: the shapes of the real releases in `tests/Support/Odoo`.

## Decisions that can be taken back

- The state of an event is the worst of its five. The difference is the other side minus ours.
- A percentage is given only when every needed side was read to its end, and is rounded down. Otherwise there is none.
- No evidence opens no case. It is counted, can be filtered, and keeps a month from being approved.
- A write to Odoo whose end nobody knows is an open difference of its company: it is shown above the list and keeps every month from being approved until a person decides in the engine. It counts for any month, because the month it would be in is not known either.
- A missing or doubled record cannot be "left as it is". A difference can, by two people, until a figure of it changes.
- A tie is made inside one kind, by two people, with a reason, for no more than is open. It cannot be taken back yet.
- A month counts as locked in Odoo only by the lock for everybody or the one for good. A lock of sales, purchases, tax, or one with exceptions is named and leaves it open.
- Money of another currency is compared only by the rate its own record carries.
- The bridge has one line of its own (recorded costs against estimated ones). What nobody explains is shown as unexplained. It is not worked out for two different currencies or more than 5,000 sales in a month.
- The daily run starts from the provider, each hour at :40, and compares a company once, in the early morning of its own day; on the first days of a month the month before, whole.
- The currency of a company is the one the shop has for its market.
- A company that was closed after it had been compared keeps its results readable.

## Not covered

- No real bank, channel, carrier or Odoo was read. No real Odoo verified the locks and the profit.
- The profit of the books adds the posted lines one by one, because the contract has no sum. A company with very many entries needs a grouped read from the engine.
- The pictures were drawn from the real pages with the panel's own styles, without its side menu: the data of an installation is not in this repository.

## From Premier Dash, commit 96e71f59f49a82249df093f9176c9ff4bc8a3763

Nothing was copied as it is; the thoughts were written again for this shop, in MySQL and for two people through the approvals that stand here.

| There, under `backend/app/Domain` | Here, under `app/Services/Odoo/Matching` | How | Why |
|---|---|---|---|
| `Fabric/Reconcile/Judgement`, `WhatDiffers` | `EventComparison`, `ComparisonContext` | adapted | five states apart, and no evidence is a state |
| `Fabric/Reconcile/Agreement`, `HowMuchIsTied` | `MatchingRuns`, `MatchingBoard` | adapted | counts by kind, no percentage without a whole read |
| `Fabric/Reconcile/Shares`, `AtTheBank`, `Tied` | `RecordShares` | adapted | every amount once, the rest open |
| `Fabric/Reconcile/Cases`, `Enterprise/Reconciled/CaseDesk` | `CaseBook`, `Trail` | adapted | one case for an event, opened and closed by its records |
| `Fabric/Reconcile/ByHand`, `SaidByASecond` | `Proposals` | replaced | the approvals of this shop ask the second person |
| `Fabric/Reconcile/ToleranceDesk`, `Tolerances` | `RoundingLimits` | adapted | by kind and currency, ended and never changed |
| `Fabric/Reconcile/RateOfTheDay` | `ComparisonContext::companyTotal` | replaced | only the frozen rate of the record itself |
| `Fabric/Reconcile/OneAtATime` | the turn in `MatchingRuns` | replaced | PostgreSQL's advisory lock became a row that is taken and expires |
| `Enterprise/Assurance/CameOnce` | `EventComparison::once` | adapted | one record read two ways is one; two records of one reference are a duplicate |
| `Fabric/Reconcile/SameSale`, `Tying`, `WhatFollows` | none | left | events carry their names here, so nothing is guessed from amounts and days |
| `tests/Feature/Enterprise/Reconcile` | `tests/Feature/Odoo/Matching` | written again | `ManyAtOnceTest` became `TwoAtOnceTest` with real processes |

## Guards that are red and were not touched

They are lists a person keeps, so the lines are proposed here. Whoever joins the parts writes them in.

| Guard | Line | Why |
|---|---|---|
| `docs/gcc/table-ownership.json` | the twelve tables `odoo_matching_cases`, `odoo_matching_closing_items`, `odoo_matching_closings`, `odoo_matching_items`, `odoo_matching_limits`, `odoo_matching_proposals`, `odoo_matching_reads`, `odoo_matching_refs`, `odoo_matching_runs`, `odoo_matching_settings`, `odoo_matching_shares`, `odoo_matching_steps`, owner: the company of the scope | each row carries `odoo_scope_id`, the company and the market |
| `ACompanyIsWrittenFromItsCountryTest` | SOURCES: `ItemBook.php` takes it from `$scope->legalEntityId`. READS_ONLY: `MatchingScopes.php` | the scope names its company, and nothing here chooses one |
| `EveryReaderOfTheStorefrontKeySaysWhichOfTheTwoItMeansTest` and its fixture | `ItemBook`, `MatchingScopes`, `ProfitBridge`: STORED, the shop. `MatchingScopes` also COUNTRY and STOREFRONT, for the time zone and the currency | the market of the scope is stored on the row |
| `EveryMoneyMovementHasADecisionTest` | `odoo_matching_items`, `_closing_items`, `_limits`, `_shares` move nothing | they repeat what others recorded |
| `EveryPersonalColumnOfACopyIsAnsweredForTest` | empty in a copy: `odoo_matching_cases.note`, `odoo_matching_steps.note`, `.before`, `.after`. Stay: each `reason` and `bank_state` of `odoo_matching_*` | the first hold what a person wrote, the others hold codes |
| `SaudiRouteSurfaceTest` | DECLARED_ADDITIONS: the eighteen routes `admin.accounting.odoo.matching.*` | pages of staff; each asks for the module and answers only for the companies the person may see |
| `EveryScheduledTaskDeclaresItsMarketTest`, `TheClockRunsEachTaskAtItsHourTest` | `odoo:match`, `40 * * * *`; its market is the one of each scope it goes over. One more entry in the count | off for every company, so it ends without a question |
| `tests/Support/PublicAnswers/WholeShop.php` | in `row()`, after `valueFor`: `if ($row[$name] === null && !$column['nullable']) { $row[$name] = str_ends_with($name, '_id') ? 1 : ''; }` | it stops at the first Odoo table with a required id, which stops every suite that opens the whole shop, also without this part. Tried here on six of them: green |
