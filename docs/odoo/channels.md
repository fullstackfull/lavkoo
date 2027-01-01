# Settlements of marketplaces, gateways and carriers, and the bank

Part CHANNELS of [the work with Odoo](PROGRAM.md). Code in `app/Services/Odoo/Channels`, pages under `/admin/accounting/odoo/settlements`, tests in `tests/Feature/Odoo/Channels`. Everything is off until its switch is turned on, and nothing here calls a channel, a bank or Odoo by itself.

## State

| | |
|---|---|
| Stood before | Fees of Amazon and Trendyol read into the cost ledger; `ManualStatementImporter`, `ChargeOverlapMatcher`; statements of sellers and of gateways compared with orders |
| Built | The four stages below, six templates, six pages and the preview, the bank book, a draft bill of fees, the reader of Odoo's bank lines, rows for the matching centre |
| Passed on the simulator | The tests of this part with invented files; the draft bill and the bank lines through the real engine and `OdooInMemory`, over JSON-2 and XML-RPC; the draft bill and the tie of a bill written by hand in the simulated 17, 18 and 19. Reading the bank there waits for `amount_currency` of a bank line in the simulator |
| Verified on a test Odoo | Community 17.0, 18.0 and 19.0 of the laboratory, on 2027-01-01 (`TheBillOfFeesInOdooTest`): the draft bill written once although its answer was lost; a bill written by hand proposed, tied, and no second one written; a bank line read once |
| Not switched on in production | All of it |

**Next:** compare each template with a real file of its channel and write the day into `StatementTemplates` (`checkedOn`). **First step for whoever continues:** `ODOO_LAB_WHERE="$(scripts/odoo-lab/lab.sh where 19.0)" vendor/bin/phpunit tests/Feature/Odoo/Channels/TheBillOfFeesInOdooTest.php`.

## What a file needs

Every source has a page with the columns without which its file is refused, the columns that help, and an invented example to download (`WhatAFileNeeds`; the needs and the example stand in `StatementTemplates`). A person hands it to the support of the channel. The reader goes by the same needs: a file of another shape is refused with the name of the missing column, also where the person named the column otherwise. The example of every template is read by the reader in a test.

## The four stages

1. **The sale in the channel**: a line of the statement with its order number (`channel_statement_lines`).
2. **The statement** (`channel_statements`): opening balance, signed movements, closing balance, what is held. Every line has a kind (`MovementKind`) or stands aside.
3. **The payout announced, then the money that arrived**: `channel_payouts` and its parts by statement; `channel_bank_lines` and `channel_bank_uses`, by which a line pays a payout, a fee, or is undone by another line.
4. **The documents in Odoo**: found through the link book of the engine.

1,000 sold, 100 returned, 90 commission, 30 fees and 50 held are 730 owed. When 720 arrive, 10 stay open; the 50 stay held and are no fee; the transfer is no sale.

What holds always:

- A line counts once. The same file under another name, in another order or as XLSX is the same file. Where a source numbers its statements, a line that is in two of them waits for a person; where it does not, only the new lines of an overlapping file are taken.
- One fee told by the statement, the interface, a fee invoice and the bank counts once, in that order. Where they differ, the page says so and nothing is made equal.
- An unknown label stands under no heading, and its statement cannot be approved until a person names it. The answer is kept for that source only.
- Without a line of the bank for those days the state is "nothing shows it arrived", never "matched".
- An amount alone ties nothing: it offers a payout, and a person decides.
- A fee of the bank is written only from what the bank says. The rate and its day are frozen with the use, and the exchange difference stands apart from the fee.
- What may mean two things (1,234 · 03/04/2027 · fees without a sign and nothing beside them) is refused with the reason.

## Switches (all off)

| Setting | What it opens |
|---|---|
| `ChannelMoney::STATEMENTS` | the pages and the statements |
| `ChannelMoney::BANK` | the lines of the bank; needs the first |
| `ChannelMoney::COSTS` | the fees of an approved statement go to the cost ledger, only where the connector does not read fees itself |

## Register of the channels

| Source | Ships | What can be read | State of the connector | Where there is none |
|---|---|---|---|---|
| Amazon | FBA, seller | settlement entries by interface; V2 flat file | ready to be tried | file |
| Trendyol | channel, seller | account entries by interface; account export | ready to be tried | file |
| noon | FBN, FBP | Statement Detail Report only; no interface for money was found that is permitted | by file | file |
| Gateways | | settlement file | by file here; the gateway services of the shop stay as they are | file |
| Carriers | | COD and fee statement | by file here; the carrier services stay as they are | file |
| Any other marketplace | | one line for each movement | by file | the person names the columns |

"Connected" is said only of an account whose last read of the money ended well and whose sign-in works. No account was called in this work, so none is called connected.

**Not read.** `helpcenter.noon.partners`, `developers.trendyol.com` and `developer-docs.amazon.com` cannot be opened from the build machine. The names of the columns come from search summaries and from the code that stood; no template says it was checked, the page says so to the person, and a person can name the columns.

## Towards Odoo

Settings of the domain `settlements`, chosen for a scope: `document` (`draft_bill`), `partners`, `journal`, `products` by kind of fee, `tax_of_fees`, `bank_accounts` (journal => account here). While one is missing the work is held with the reason (`settlement_journal_not_chosen` and the like) and goes on by itself once it is chosen. The bill is a draft, asks for approval, holds fees only and carries our reference in `invoice_origin`, so a bill somebody wrote by hand for the same statement stops it for a person. A bill somebody wrote by hand is proposed on the page of ties (`StatementTies`) by the number of the statement, and is certain with the chosen partner and the same currency; once tied, no bill is written for that statement. The scope must name the company of the source. Fees that go by the cost ledger are not billed a second time.

Odoo 17, 18 and 19 post the entry of a bank statement line when the line is made (read in their source), so writing bank lines stays closed: they are only read.

**Closed until the owner or the accountant decides:** the account of held amounts; whether sales of a marketplace are recorded by order or by statement; the tax of fees from abroad; the accounts of exchange differences and bank fees; what becomes of an open remainder such as the 10 above.

## Decisions

- Gateways and carriers are matching kinds of their own (`gateway_settlements`, `carrier_settlements`), one row for each statement.
- The tax of fees is shown and not handed to the cost ledger.
- A bill is refused while a product or a tax is not chosen, rather than sent in part.
- A line that came from a file and from Odoo waits for a person.
- Bank lines that belong to nothing are shown on the page of the account and not given to the matching centre.
- A file that waits for its preview is kept 24 hours, on the private disk, for the person who brought it.

## With the payments part

One import, one store of lines and one bank stand here; what is particular to a gateway stands in the part Settlements of the payments.

- Here: sources, files, statements, lines, payouts, the bank, and their pages.
- There: tariffs, the expected net, the tie from a line to a payment, the rows `gateway_payments` (one for each payment), the events `gateway_settlement.*`, and the real fee against its estimate in the costs. So a gateway's fees are neither handed to the costs nor billed from here.
- `HearsOfStatements`, tag `StatementBook::HEARERS`: told inside the transaction when a statement is taken, changed by a person, approved or taken back.
- In a gateway's file `item_reference` is the reference of the gateway and `order_reference` ours.
- `original_currency`, `original_amount` and `provider_rate` stand on the one line of a row that the customer paid or got back, and not on its fees. A column `transaction_amount` is the original only where a settled amount stands beside it.
- `SourcesOfStatements::open()` takes `legal_entity_id` for a gateway: who holds the merchant account.

## Evidence pack (invented)

`SettlementTestCase::A_WEEK` is the statement. `WhatIsOwedAndWhatArrivedTest` holds the figures worked by hand: one settlement over two transfers, one transfer for several, two currencies with a fee. `OneFeeToldBySeveralCountsOnceTest` holds one fee from four sides, for each channel.

## Taken from Premier Dash

Read at commit `96e71f5`; ideas only, no file copied and no dependency left.

| There | Here | Why |
|---|---|---|
| `Connect/Adapters/AmazonSeller` | adapted in `StatementReader`, `StatementsFromTheInterface` | parts are used only when they add up; deferred money is left out |
| `Connect/Adapters/TrendyolSeller` | adapted in `StatementTemplates` | moved = credit − debit, so two signs are one operation |
| `Connect/Adapters/NoonOrder` | replaced by the template of the detail report | it reads orders, not money |
| `Enterprise/Treasury` | adapted in `PayoutBook`, `WhereAPayoutStands` | states of a payout and its expected day |
| `Fabric/Reconcile/AtTheBank` | adapted in `BankBook` | booked and not reversed is what arrived |
| `Enterprise/Assurance/CameOnce` | adapted in `FeesOfAStatement`, unique keys of the tables | one effect however many tell of it; MySQL has no partial index, so `in_force` carries the key |

## Lines proposed for the lists kept by hand

These guards stay red until somebody who keeps the list agrees. `docs/gcc/table-ownership.json`, section `tables`:

```json
"channel_statement_sources": {"scope": "channel_account", "by": "account_id, legal_entity_id, storefront_country", "why": "Who sends the shop statements: one account, company, country and currency each."},
"channel_statement_files": {"scope": "derived", "by": "source_id -> channel_statement_sources, or bank_account_id -> channel_bank_accounts", "why": "One file that was taken, of a source or of a bank account."},
"channel_statements": {"scope": "derived", "by": "source_id -> channel_statement_sources", "why": "One statement of a source."},
"channel_statement_lines": {"scope": "derived", "by": "source_id -> channel_statement_sources", "why": "One signed movement of a statement."},
"channel_payouts": {"scope": "derived", "by": "source_id -> channel_statement_sources", "why": "One payout a source announced."},
"channel_payout_parts": {"scope": "derived", "by": "payout_id -> channel_payouts", "why": "What of a payout is for which statement."},
"channel_bank_accounts": {"scope": "legal_entity", "by": "legal_entity_id, storefront_country", "why": "An account of one company at its bank; only its last four signs are kept."},
"channel_bank_lines": {"scope": "derived", "by": "bank_account_id -> channel_bank_accounts", "why": "One line the bank wrote."},
"channel_bank_uses": {"scope": "derived", "by": "bank_line_id -> channel_bank_lines", "why": "What an amount of a line paid."}
```

| Guard | Line | Reason |
|---|---|---|
| `ACompanyIsWrittenFromItsCountryTest` SOURCES | `BankBook`, `SourcesOfStatements`, `StatementBook` | the company of the country by `LegalEntityRegistry`, that of the channel account, or that of the source |
| the same, READS_ONLY | the other files it names | they compare or hide, and write none |
| `EveryReaderOfTheStorefrontKeySaysWhichOfTheTwoItMeansTest` | the files it names, as the stored COUNTRY | money of a company belongs to a country, not to a second shop |
| `EveryPersonalColumnOfACopyIsAnsweredForTest` | `bank_account_id`, `bank_line_id`, `bank_fee` as ids and an amount; `channel_statement_sources.identity` as a hash of ids | they name nobody. The text of a bank line can, so `PersonalDataScrub` empties it in a copy |
| `PolicyRegistryLegalSeparationTest` | the three switches, group `finance` | off by default |
| `SaudiRouteSurfaceTest`, `EveryIntegrationSettingsRouteSaysWhoseItIsTest` | the routes `admin.accounting.odoo.settlements.*` | the rows are narrowed by `ScopeStatementsToStaffCountries` |
| `CiEveryTestDirectoryRunsOnARealEngineTest`, `CiStrictModeCoverageIsDeclaredTest`, `gate-chunks.txt` | `tests/Feature/Odoo` | one line for all parts |

`TheCentreTest::test_what_is_ticked_is_tied_and_a_tie_is_undone_with_a_reason` (the engine's) opens the page of ties without naming a part and takes the first for its own. With `StatementTies` the settlements stand first. Proposed for lines 255 and 262: `$this->to('ties.index', ['part' => 'customer,res.partner'])`.

`SettlementEvents` takes the place of what the documents part had proposed for `channel.payout_received`, because the line of the bank is its one source now. `EveryMoneyMovementHasADecisionTest` stays red for `odoo_approvals.amount`, a table of the engine.
