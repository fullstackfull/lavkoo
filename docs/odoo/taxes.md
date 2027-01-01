# Taxes: the decision of every line, and its evidence

Part of [the shops and Odoo](PROGRAM.md). Panel: `admin.accounting.odoo.taxes.index` (six pages: the file, who sells and who pays, a rule, the sources, the report, and one for a shop without a company).

What a customer is charged does not change. `order_taxes` stays what it is; this part says beside it what the rules of the company come to, and names the difference.

## State

| Piece | State |
|---|---|
| Registrations, rules, classes of goods, per company and country, by a person, with the trail | built |
| Who sells, who pays on each channel, goods of sellers, the side that works it out | built: answered in the panel, **nothing answered yet** |
| Decision of a line, its frozen copy, corrections by the original | built |
| Sales of the shop, orders of marketplaces, refunds | built: `php artisan odoo:taxes:decide` |
| Ties to taxes and fiscal positions of Odoo, and hearing that one changed | built; reading **verified on a test Odoo** (see below) |
| Comparing the tax of both sides, document by document | built; the same |
| Report by registration, period and currency | built |
| Settings for sending invoices to an authority | built as a rehearsal: it builds no official format and sends nothing |
| Register of sources | built: 210 leads and 38 proposed rules, each rule with what a search returned of its page; **no page was opened** |
| Supplier bills and expenses | each line is asked about, with the country written for the supplier |
| Imports, customs, withholding, excise | decided by the same rules when asked (see "How another part uses it") |
| Periodic and profit taxes | figures for the accountant only, in the report |

Not switched on in production. First step of the next session: the questions below.

## Switches

All off for every company, in `odoo_tax_switches`, changed from the page of the file:

| Switch | On, it |
|---|---|
| `decide` | lets a question be decided and kept. Off: no row |
| `hold` | lets a document without a decision be held back by whoever asks `TaxDesk::heldBecause()` |
| `compare` | gives the rows of taxes to the matching |
| `rehearse` | shows the rehearsal of sending |

Reading Odoo needs the switches of the engine as well: `taxes` from Odoo, its first day and an accepted preview. This part declares **no write** to Odoo: taxes, positions and accounts are made there by a person.

## How a line is decided

`TaxQuestion` holds everything known of a line; what is not known is `null`. `TaxDecider` answers with one of nine states:

`ordinary`, `zero_rated`, `exempt`, `outside_scope`, `not_registered`, `collected_by_platform`, `owed_by_seller`, `reverse_charge`, `not_decided`.

- **Not decided is never zero.** It has no amount, carries the code of what is missing (`App\Enums\Odoo\TaxGap`), and holds back its own document and no other.
- Only a rule a person wrote as documented decides. To be that, it needs its source, the day it was looked at, who looked, its first day, and examples worked out by hand on both edges that the engine reaches. A proposed rule is shown and decides nothing (`rule_only_proposed`).
- Two rules that fit alike are a conflict for a person. A rule that names more facts goes before one that names fewer.
- The registration is asked by day: a sale before the first day of a registration is `not_registered`, the one after it is taxed.
- Rule, rate, base, amount, rounding, facts and evidence are copied into `odoo_tax_decisions`. A later rate changes no row. A new decision of the same line stands beside the old one, which stays.
- What goes back is taxed by the original: its rule, its rate, its share; never more than is left of it. Half of 110 with 10% within is 50 and 5, also after the rate went up.
- Amounts are decimal text, never floats, in the decimals of the currency. Rounding by line or by document is a field of the rule; the tax of a document is shared over its lines by their part of it, so the lines add up to it.

## Who sells and who pays

`admin.accounting.odoo.taxes.who`, one tab for each country. Every answer is a row of `odoo_tax_answers` with the day it begins: a change adds a row, counts from its day, and touches no document that was decided. No answer is written by the program, and a missing one holds the document.

| Answer | Options | While it is missing |
|---|---|---|
| The company that sells in a shop | any written down in `odoo_tax_selling_companies`, with the country of its registration and its tax registrations | `selling_company_unknown`; `selling_company_not_in_the_books` for one that is not tied to the company whose books take the order |
| Who pays on a channel: website, app, Amazon, Noon, Trendyol, any other | the channel, our company, the seller, split by kind of sale | `collector_unknown` |
| Goods of a seller in our shop | our company, the seller, by the seller's registration; for a country, a shop or one seller, the narrowest wins | `collector_unknown`, or `seller_registration_unknown` with the list of those sellers on the page |
| The side that works the tax out | the shop, Odoo | the shop, as the owner decided |

- Split asks for our own goods, goods of a seller, sales to another country, delivery and the fees of the channel. Abroad goes before the kind of goods; when the country of the buyer is not known and it would matter, the sale waits (`buyer_place_unknown`).
- An order does not say whether it came by the website or the app. While their answers differ it waits (`website_or_app_unknown`).
- `owed_by_seller` has no tax of ours and puts none into a document in Odoo. Where the shop kept no amount, the rule of the country says what of the price is not tax.
- The answer about the fees of a channel is kept and nothing reads it yet: they are a bill of the channel, and the part of purchases has to ask.
- What was found in the pages of the channels is in `resources/data/odoo/tax-who-pays.json`, shown beside the options with its address and day, and never applied. For Trendyol outside AE, and for every channel in KW, QA, BH, OM, IQ and SY, nothing was found.
- A choice of Odoo as the side is carried in `TaxesOfADocument::of()['side']`; who sends the document has to follow it.

## How another part uses it

```php
$desk->ask([new TaxQuestion(of: new LocalRef(type: 'supplier_bill', id: '12', line: '3'), direction: TaxDirection::Purchase, subject: TaxQuestion::GOODS, …)]);
$desk->giveBack(legalEntityId: 1, original: $line, correction: $itsCorrection, amount: '55.00', taxDate: '2027-07-10');
$desk->heldBecause(legalEntityId: 1, type: 'order', id: '900');   // null, or the code of what is missing
$taxesOfADocument->of($scope, 'order', '900');                    // what the lines carry into Odoo, whole or not at all
```

- **Documents**: `TaxesOfADocument::of()` gives for every line the ids of its taxes in Odoo, `net`, `tax`, and `includes_tax_there`. Odoo reads a price by the setting of its tax: send `net` plus `tax` where that is true, `net` where it is false. Read the total back before posting. `tax_ids: []` is a decision that there is none. `held` is never to be passed by.
- A document whose tax stands beside the price and would come to another total than was charged is held (`tax_total_is_not_what_was_charged`): the customer's invoice may not ask for another sum than they paid.
- `tax` of `of()` is the tax the customer is charged. A tax withheld or excise carries its id and its own row.
- **Purchases and expenses**: ask with `TaxDirection::Purchase`; the part that may be taken back is kept apart (`deductible`), and is not decided while its percentage is not written in the rule. Imports give `facts: ['importer' => …, 'from' => …, 'to' => …]`.
- **Matching**: `TaxesToMatch` is tagged `odoo.matching`, kind `taxes`. A document that is not decided gives a row that is not final.

## What Odoo says

Read from its public source on the branches 17.0, 18.0 and 19.0, and asked of the [test Odoo](lab/README.md) with an invented 10%:

| Asked | 17.0 | 18.0 | 19.0 |
|---|---|---|---|
| A position names its taxes | through `account.fiscal.position.tax` | the same | directly; that model is gone |
| The company rounds, as it is installed | by line | by line | **by document** |
| 100 with 10% on top; 110 with it inside | 100 and 10; 100 and 10 | the same | the same |
| Credit note of 50, read as the matching reads it | −50 and −5 | the same | the same |
| A line without a tax | 100 and 0 | the same | the same |
| KWD: ten lines of 0.005 and 3 × 1.235, 10% on top | 3.820 and 0.382: the prices were cut to two decimals first | 3.755 and 0.381 | 3.755 and **0.376** |
| A tax of another company | not answered, so it cannot be tied | the same | the same |

**Verified on a test Odoo** 17.0 and 18.0 (XML-RPC) and 19.0 (JSON-2), on 2027-01-01, through the engine of the shop: reading taxes and positions, tying a rule, and the tax and net of five posted entries of each. Asked and answered there only by the simulator: hearing that a rate changed. **Passed on the simulator** of 17.0, 18.0 and 19.0 (`TheTaxOfAnInvoiceInOdooTest`): a decision goes into an invoice as `TaxesOfADocument` gives it, half comes back by a credit note, and both sides hold the same tax and net, on top of the price and inside it, and with three decimals. Worked out here by line and by document, the basket of KWD comes to the same 0.381 and 0.376.

So the same basket has another tax after an upgrade to 19.0 if nobody looks at the setting. A tie compares the rounding of the company in Odoo with that of the rule, and one that differs carries nothing (`rounding`).

Nothing asks for a release by its number: whether a model is there is asked of the server.

## A supplier's country, and a kind without a tax line

**Where a supplier or a seller is** decides whether a tax is withheld from what they are paid. A person writes it: in the form of the supplier (Suppliers), or on the settings page of the shop of a seller. It is kept in `odoo_tax_party_seats`; `PartySeats::countryOf()` gives it to whoever asks, as the fact `from`. While it is missing, a service or a fee that is bought waits with the gap `party_country_missing`. Withholding is asked only when the country is known and is another one than that of the tax. The expenses and the bills of suppliers hand it over; an expense that names no supplier from the list has no place for a country, and its service waits until one is chosen. Nobody asks with the country of a seller yet.

**No tax line in Odoo for a kind.** Exempt, zero-rated and out of scope have no rate, and some books in Odoo have no 0% tax for them. On the page of such a rule a person says so once: it counts for that set of books, for sales or for purchases, and for every rule of the kind (`odoo_tax_kinds_without_a_line`, `KindsWithoutALine`). Until it is said the document waits with `tax_not_tied`. A rule that was tied goes by its tie, and a kind with a rate always needs its tax. Whether a tax return needs the 0% line is a question for the accountant.

## Countries the seven shops name

Read in the configuration of each repository (`config/home.php`, `config/gcc.php`). What their servers set over it is not known here.

| Shop (repository) | Head read | Home country in the configuration |
|---|---|---|
| lavkoo | `b56e79b9` | SA |
| web_pharmacy_98 | `89cd1ec6` | SY |
| web_iraqcosmatic_98 | `b5be2469` | IQ |
| cartsyria_web_98 | `eb0195d1` | SY |
| adaralarous_web_98 | `1fad22b9` | KW |
| juilab_web_98 | `cb7d3785` | IT; a comment there says it sells in the European Union |
| kwit_web_98 | `cc67429f` | KW |

All seven list SA, AE, KW, QA, BH and OM as markets, each switched off unless it is the home; `home.php` also describes FR, which no shop names as its own. A country of a shop is not a company and not a registration: which company sells, where it is registered and since when is written by a person. A shop whose country has no file decides nothing.

## Sources

`resources/data/odoo/tax-proposals.json`: each lead has its country, topic, address, the day and **how it was read**. The sites of the authorities refuse connections from this container, so no page was opened. On 2027-01-01 the official page of each of the 38 rules was looked up by a search limited to the site of its authority: 35 rules have a page, its day and what the search returned of it (8 as an excerpt, 27 in the words of the search, and the row says which); none was contradicted. Everything stays a proposal until a person opens the page. Nothing in the code reads the file to work out a tax.

To look at first:

- **KW**: no official page was found that says whether there is a VAT (3 rules).
- **IT**: D.Lgs. 10/2026 takes the place of DPR 633/1972 from 2027-01-01. The rates were not seen to change, the numbers of the articles do.
- **IQ**: food and medicines had no customs duty from 2026-10-07 to 2026-12-31; whether that goes on was not found.
- **OM**: the search ties exports to article 52, the rule says 51 and 53.
- **BH**: the rate before 2022 was 5%.
- **SA**: from 2026-01-01 a marketplace owes the tax for a resident seller who is not registered, unless every one of several conditions is met.

## From Premier Dash

Read at `96e71f59f49a82249df093f9176c9ff4bc8a3763`, `backend/app/Domain/Tax`. Nothing depends on it and no file was copied.

| There | Here | |
|---|---|---|
| `TaxCategory`, `EnabledTaxCategories` | `App\Enums\Odoo\TaxTreatment`, `TaxKind` | adapted: an unknown class is a state of its own and is never dropped from a total |
| `TaxClassification` | `odoo_tax_goods_classes`, `TaxQuestion` | adapted: a class is given to goods by a person |
| `TaxRate` | `odoo_tax_rules` | replaced: a rate belongs to a rule with a source, days and a proof |
| `RecordedTax`, `TaxConsistency` | `odoo_tax_decisions`, `TaxReport` | adapted: what was charged stands beside what the rules say |
| `TaxReportVisibility` | `TaxCompanies` | replaced by the scope of staff that stands here |

It checks taxes that were recorded and decides none; the decision is new.

## Questions

For the qualified accountant of each company, before anything is switched on:

1. Which rules of the register are right, from which day, and for which goods?
2. On which day is a sale taxed? **Answered by the owner on 2027-01-01: the day of the order.** It counts for every company that has not chosen; the day of delivery can be chosen on the page of its file (`day`, `TaxPolicies`). A change counts for what is decided after it.
3. Is the tax rounded by line or by document?
4. Which part of the tax of purchases may be taken back?
5. Payments abroad: what is withheld, on which account, with which certificate?
6. Imports: who is the importer, and which paper gives the base of the customs?

Whose amount goes into the document? **Answered by the owner on 2027-01-01: the amount of the shop.** It counts until Odoo is chosen for a country on the page of who sells and who pays (`TaxAnswers::sideOn()`).

For the owner, all in the panel and none of them blocking the building: the selling company of each shop, who pays on each channel, and the goods of sellers.

## Lines proposed to others

- `docs/gcc/table-ownership.json`: `odoo_tax_answers`, `odoo_tax_party_registrations`, `odoo_tax_selling_companies`: scope `country`, by `country`. `odoo_tax_party_seats`: scope `platform`, a supplier or a seller is of no one shop. `odoo_tax_decisions`, `odoo_tax_goods_classes`, `odoo_tax_registrations`, `odoo_tax_rules`, `odoo_tax_sending_settings`, `odoo_tax_ties`, `odoo_tax_kinds_without_a_line`: scope `legal_entity`, by `legal_entity_id`.
- `ACompanyIsWrittenFromItsCountryTest`: the classes of `app/Services/Odoo/Taxes` and the four controllers of the file, who pays, its rules and the report; each takes the company from the question, the order or the chosen file, never from a default.
- `PersonalColumns`: `odoo_tax_rules.reason` and `odoo_tax_answers.reason`, why a rule or an answer is as it is, and `odoo_tax_selling_companies.note`, a note about a company; no data of a person. `odoo_tax_party_registrations.number` is encrypted.
- `storefront-key-stored-readings.php`: `OdooTaxReportController::period` and `Sources/TaxDays::inTheTimeOf`, one reading each, for the time zone of a country; `Sources/OrderTaxes::questionsOf`, STORED, the shop of the order; `Who/TaxShops`, STOREFRONT in `shopsOf` and COUNTRY in `countries`; `TaxWords::country`, STOREFRONT, whether a country has a name of its own.
- `ScheduleDefinition`, after `odoo:hear`: `$schedule->command('odoo:taxes:decide')->dailyAt('04:10')->withoutOverlapping(60)->runInBackground()->when((bool) config('odoo.enabled'));`, with its row in `ScheduleInWords` and in the two lists of `tests/Feature/Queue`. Not put in from the provider: those lists read only the schedule of `ScheduleDefinition`, and the line would stand outside them.
- `tests/Support/StaffExportInventory.php`: `OdooTaxReportController`, `admin/accounting/odoo/taxes/report/file`: the decisions of one company for a period, no data of a customer; settled by the company the employee was given.
- `.github/workflows/ci.yml` (`paths` of a group and the strict-mode job) and `scripts/ci/gate-chunks.txt`: `tests/Feature/Odoo`, for all parts at once.
- `SaudiRouteSurfaceTest::DECLARED_ADDITIONS`, under "The tax file of a company. Pages of staff; no address of a customer, and no amount that is charged changes.":

```php
'GET admin/accounting/odoo/taxes | admin.accounting.odoo.taxes.index',
'GET admin/accounting/odoo/taxes/report | admin.accounting.odoo.taxes.report',
'GET admin/accounting/odoo/taxes/report/file | admin.accounting.odoo.taxes.report.file',
'GET admin/accounting/odoo/taxes/rules/{rule} | admin.accounting.odoo.taxes.rule',
'GET admin/accounting/odoo/taxes/sources | admin.accounting.odoo.taxes.sources',
'GET admin/accounting/odoo/taxes/who | admin.accounting.odoo.taxes.who',
'POST admin/accounting/odoo/taxes/answers | admin.accounting.odoo.taxes.answers',
'POST admin/accounting/odoo/taxes/goods | admin.accounting.odoo.taxes.goods',
'POST admin/accounting/odoo/taxes/registration | admin.accounting.odoo.taxes.registration',
'POST admin/accounting/odoo/taxes/rules/{rule} | admin.accounting.odoo.taxes.rule.save',
'POST admin/accounting/odoo/taxes/rules/{rule}/approve | admin.accounting.odoo.taxes.rule.approve',
'POST admin/accounting/odoo/taxes/rules/{rule}/end | admin.accounting.odoo.taxes.rule.end',
'POST admin/accounting/odoo/taxes/rules/{rule}/no-line | admin.accounting.odoo.taxes.rule.no-line',
'POST admin/accounting/odoo/taxes/rules/{rule}/revise | admin.accounting.odoo.taxes.rule.revise',
'POST admin/accounting/odoo/taxes/rules/{rule}/switch | admin.accounting.odoo.taxes.rule.switch',
'POST admin/accounting/odoo/taxes/rules/{rule}/tie | admin.accounting.odoo.taxes.rule.tie',
'POST admin/accounting/odoo/taxes/sending | admin.accounting.odoo.taxes.sending',
'POST admin/accounting/odoo/taxes/sending/rehearse | admin.accounting.odoo.taxes.sending.rehearse',
'POST admin/accounting/odoo/taxes/sources | admin.accounting.odoo.taxes.sources.bring-in',
'POST admin/accounting/odoo/taxes/sources/{proposal}/adopt | admin.accounting.odoo.taxes.adopt',
'POST admin/accounting/odoo/taxes/switch | admin.accounting.odoo.taxes.switch',
'POST admin/accounting/odoo/taxes/who/channel | admin.accounting.odoo.taxes.who.channel',
'POST admin/accounting/odoo/taxes/who/choose | admin.accounting.odoo.taxes.who.choose',
'POST admin/accounting/odoo/taxes/who/company | admin.accounting.odoo.taxes.who.company',
'POST admin/accounting/odoo/taxes/who/registration | admin.accounting.odoo.taxes.who.registration',
'POST admin/accounting/odoo/taxes/who/seller/{seller} | admin.accounting.odoo.taxes.who.seat',
'POST admin/accounting/odoo/taxes/who/sellers | admin.accounting.odoo.taxes.who.sellers',
'POST admin/accounting/odoo/taxes/who/side | admin.accounting.odoo.taxes.who.side',
```
- The menu, a fixed list in `resources/views/layouts/admin/partials/v2/_side-bar.blade.php`, after `costs-odoo`: `['costs-odoo-taxes', 'tax_file', 'admin.accounting.odoo.taxes.index', 'admin/accounting/odoo/taxes*'],`
