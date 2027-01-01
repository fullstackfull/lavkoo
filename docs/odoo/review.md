# The independent review of the tie with Odoo

Part of [the shops and Odoo](PROGRAM.md). Done on the branch `claude/odoo-review`, begun from `15101a768` of `claude/odoo-base`, by a session that built none of it. Nothing here was taken from a report: a line says "proved" where a test or a run was seen to show it.

A weakness that is not repaired is **not** written here. It goes to the session that leads the work by message.

## Found, seen to fail first, and repaired

| Found | Repaired in | Test that failed before |
|---|---|---|
| A run that was still sending a write lost its mark to another one, and the write could go out twice | `d67189ea` | `Engine/TheWritingDoorTest` |
| A stopped country did not stop a stream that serves every market | `a3824614` | `Engine/TellingOdooTest` |
| A narrower stream opened later made a second invoice of an order that was told already | `73fb19b9` | `Documents/AnInvoiceIsToldOnceAndToTheLastUnitTest` |
| A day of the tills of one market was taken for that of another | `ab2e569e` | `Documents/ADayOfTheTillsIsToldOnceTest` |
| A stream could be opened without saying which company sells; older ones told the papers of every company | `e1295d03`, `a18e10ed` | `Engine/TheCentreTest` |
| An expense whose bill somebody had typed into Odoo got a second bill | `1576d6f9` | `Expenses/ExpenseOdooTest` |
| A frozen month was approved although a difference had come after the freeze | `10d8b71c` | `Matching/AMonthIsFrozenTest` |
| A refund the gateway refused or never answered was booked as money that left | `54cb48c4` | `Documents/ARefundSentAtTheGatewayIsToldOnceTest` |
| A short transfer in another currency settled the whole payout; a settlement without a document never agreed | `762eba2c` | `Channels/SettlementsAndOdooTest` |
| One transfer to a supplier could be written twice under two kinds; a bill in a currency of three decimals passed with up to 0.01 open | `14742a9f` | `tests/Feature/DirectSupply/WhatASupplierOwesUsBackTest` |
| The tax of a channel's fee was written although Odoo would work out another amount | `a18e10ed` | `Channels/SettlementsAndOdooTest` |
| A bill kept among the cost invoices and among the expenses reached the books as entries and as a bill | `38fdb328` | `Expenses/OneBillIsToldOneWayTest` |
| A refused form of a connection left the typed key in the session | `29b45bef` | `Engine/TheCentreTest` |

Added without a finding: `Engine/EveryPageOfOdooIsForThePanelAloneTest` (sellers and customers reach no page of Odoo; a creator has no case of their own there), and in `StockAndOrders/SalesToldToOdooTest` an order that is changed and changed back.

## The mandatory tests of the order

Paths are below `tests/Feature/Odoo`. "Lab" ran on a test Odoo 17.0, 18.0 and 19.0 (Community, invented data) by the sessions that built it; this review ran only the simulator, SQLite and MySQL, and had no Odoo.

| Test of the order | Proof | State |
|---|---|---|
| The tie is off | `Engine/TellingOdooTest` and the "everything off" tests of Documents, Channels, Trade, Purchases | proved |
| Two shops with order 100 and cost 7 in one database | Lab acceptance, `EngineOnAnOdooTest`; `Documents` | proved |
| Two accounts, databases and companies with the same ids | `FakeOdooServerTest`, `Engine/TheWritingDoorTest` | proved on the simulator; not on two real servers |
| Variants and a repeated barcode | `Trade`; Lab | proved |
| Ten, two sold, eight told | `StockAndOrders/NetStockFromOdooTest` | proved |
| Two shops want the last piece at one moment | `StockAndOrders/CentralHoldTest`, `SalesToldToOdooTest` | proved one after the other; **not proved** with two processes of two shops at once |
| Cut after an order or invoice, told ten times | Lab; `Documents`; `Engine/TwoAtOnceTest` on MySQL | proved |
| A creator's order sent in part, cancelled in part, returned in part | `Documents/APartOfACreatorsOrderComesBackTest`, `StockAndOrders/AnOrderIsSoldSentInvoicedAndPaidTest` | proved |
| Two prices, and an edit on both sides | `Trade/PricesGoBothWaysTest`, `ChangesOfBothSidesTest` | proved |
| Cut, empty and late answers, and one second shared | `Engine/HearingOdooTest` | proved |
| Unsupported release, missing module, right taken away | Lab; simulator | proved |
| Read only | Lab (a job queued while writing was open) | proved |
| Every direction of every domain | the tests of each part | **partly**: no one matrix says it |
| Independence of Premier | `RunsWithoutPremierDashTest` | proved |
| Dropshipping 100 / 60 / 5 / 10 / 4 leaves 21 | Lab; `tests/Feature/DirectSupply` | proved |
| A basket from our shelf and two suppliers | Lab; `tests/Feature/DirectSupply` | proved |
| A late collective bill and a return | Lab; `tests/Feature/DirectSupply` | proved |
| Mediation only, and a creator's front | `Purchases/ARequestToASupplierInOdooTest` | proved for the mediation; the commission of an **imported** order rests on a unique key of the line, **without a test** |
| Statement of 730, 720 arrived, 50 held | `Channels/WhatIsOwedAndWhatArrivedTest`, `StatementOfAMarketTest` | proved |
| One fee in four papers | `Channels/OneFeeToldBySeveralCountsOnceTest` | proved; not tried for each channel |
| A channel not connected, a missing statement | the same; `Matching` | proved |
| Expense of 120, 75% and 25%, 70 paid | `Expenses/ExpenseMoneyTest`; Lab | proved |
| Employee expense sent twice, changed after approval, renewals | `Expenses/ExpenseMoneyTest`, `ExpensesTwoAtOnceTest` on MySQL | proved |
| Tax of 10% on 110 and on 100, half refunded | Lab; `Documents`; `Taxes` | proved |
| Registration in the middle, exempt, zero, the market collects, no rules, rounding | `Taxes` | proved |
| +5 and −5, an expense only in Odoo, a payout without a bank | `Matching`, `Expenses/ExpenseOdooTest` | proved |
| A settlement in two transfers, one for two, two currencies | `Channels/WhatIsOwedAndWhatArrivedTest` | proved |
| The answer is lost and two try again | `Engine/TwoAtOnceTest` on MySQL, `TheWritingDoorTest` | proved |
| For each shop: from the panel to the document and back | lavkoo only, in parts | **not proved** for the other six shops; nothing is carried over |
| Rights from the admin app | there is no page of Odoo in that app but the expenses | **not proved** |
| An employee of one country sees no other country's pages | `Channels/SettlementPagesTest`, `Matching/ThePagesOfTheCentreTest`, `Taxes/AnEmployeeOfOneCountrySeesNoOtherCompanysTaxesTest`; the other pages are closed to them unless a rule opens one | proved |
| Seller, creator and customer see no bills, margins or statements | `Engine/EveryPageOfOdooIsForThePanelAloneTest` | proved for the pages of Odoo |

## The operation of the project: covered by what

The flows, one by one, with event, service and document are in [coverage.md](coverage.md); every kind of event with its reason is in [financial-events.md](financial-events.md).

| Operation | Covered by | State |
|---|---|---|
| Sale in the shop, its tax, discount and delivery | sales order, customer invoice | covered |
| Card, gateway, cash at the door, wallet, parts | customer payment | covered; wallet and parts on the simulator only |
| Return, cancellation, cheaper after an edit | credit note and payment out, against the first invoice | covered; money that leaves only once the gateway carried it out |
| Till | one invoice a day, market and currency | covered; the drawer is not counted |
| Sale of a seller | receipt or invoice, by the choice "whose sale is it" | covered, held until chosen |
| Commission, earning and payout of a seller | invoice, bill, payment | covered; payout on the simulator only |
| Creator | bill of the statement, and its payment | covered |
| Dropshipping | request, bill, claim, margin | covered |
| Purchases and bills of suppliers | purchase order, bill tied or made once | covered |
| Expenses | bill, expense of an employee, payments | covered, told one way only |
| Costs of operation | draft entries of the older door (`odoo:enqueue`) | covered; cost of goods and supplier bills left out of it |
| Fees, holds and payouts of marketplaces and gateways | settlement, tied to what stands | covered |
| Stock | counted in one place, by the choice for each place | covered |
| Riders, bonuses, rewards, points | entries | simulator only, held until the owner chooses |
| Fees and fines by hand, wallet credit by hand, bank transfer of a customer | shown as open | held, by design |
| Free delivery share, cash a seller keeps | shown as open | held: the owner says which book decides |
| Difference at closing a till, gift cards, auctions, bad debts | nothing | not covered; the reasons are in coverage.md |

## Not proved against a real Odoo

- Enterprise, Odoo.sh and Odoo Online; electronic invoicing; webhooks; several workers behind a proxy.
- Two servers with the same ids; an answer cut in half; a key taken away in the middle.
- Many thousands of records, and anybody's real data.
- The locks and the profit of the books that the monthly matching reads.
- Every row marked "sim" in [coverage.md](coverage.md).
- The repairs of this review: each ran on the simulator only.

## Read

All of `app/Services/Odoo` and `app/Services/Accounting/Odoo` but small helpers, the money of `app/Services/DirectSupply`, the routes and the controllers of the panel. Not read: `docs/odoo/taxes.md`, `trade.md` and the pages of the lab for each release.

## Run

Every part of `tests/Feature/Odoo`, `tests/Feature/DirectSupply`, `tests/Feature/Accounting` and the unit tests of Odoo: green. The tests of two at once and of the frozen month also ran on MySQL. Red: eleven guards under `tests/Unit/Localization` and `tests/Unit/Architecture`, `tests/Unit/Storefront/NoSecondStockEngineTest`, two of `tests/Feature/StaffScope` (`EveryIntegrationSettingsRouteSaysWhoseItIsTest`, `StaffScopeDocTest`) and `tests/Feature/Security/EveryCredentialWriteOfThePanelAsksAgainTest`. The routes and tables they miss were all there before this branch. Their lists are kept by hand, so they were left as they are.

## Next step

1. Somebody reads the draft request and the base takes it in.
2. The lab runs the repairs on Odoo 17, 18 and 19.
3. Two tests are still to be written: two processes of two shops for the last piece, and the commission of an imported order.
4. The lists of the red guards are brought up to date.
5. The engine is carried to the other six shops, each with its own journey from the panel and back.
