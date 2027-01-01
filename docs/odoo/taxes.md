# Taxes: the decision of every line, and its evidence

Part of [the shops and Odoo](PROGRAM.md). Panel: `admin.accounting.odoo.taxes.index` (five pages: the file, a rule, the sources, the report, and one for a shop without a company).

What a customer is charged does not change. `order_taxes` stays what it is; this part says beside it what the rules of the company come to, and names the difference.

## State

| Piece | State |
|---|---|
| Registrations, rules, classes of goods, per company and country, by a person, with the trail | built |
| Decision of a line, its frozen copy, corrections by the original | built |
| Sales of the shop, orders of marketplaces, refunds | built: `php artisan odoo:taxes:decide` |
| Ties to taxes and fiscal positions of Odoo, and hearing that one changed | built; reading **verified on a test Odoo** (see below) |
| Comparing the tax of both sides, document by document | built; the same |
| Report by registration, period and currency | built |
| Settings for sending invoices to an authority | built as a rehearsal: it builds no official format and sends nothing |
| Register of sources | built: 193 leads and 38 proposed rules for 9 countries and the European Union, **none read at its source** |
| Supplier bills, fees, imports, customs, withholding, excise | decided by the same rules when asked; nobody asks yet (see "How another part uses it") |
| Periodic and profit taxes | figures for the accountant only, in the report |

Not switched on in production. First step of the next session: the questions below, then the purchases part calls `TaxDesk::ask()` for its bills.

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

`TaxQuestion` holds everything known of a line; what is not known is `null`. `TaxDecider` answers with one of eight states:

`ordinary`, `zero_rated`, `exempt`, `outside_scope`, `not_registered`, `collected_by_platform`, `reverse_charge`, `not_decided`.

- **Not decided is never zero.** It has no amount, carries the code of what is missing (`App\Enums\Odoo\TaxGap`), and holds back its own document and no other.
- Only a rule a person wrote as documented decides. To be that, it needs its source, the day it was looked at, who looked, its first day, and examples worked out by hand on both edges that the engine reaches. A proposed rule is shown and decides nothing (`rule_only_proposed`).
- Two rules that fit alike are a conflict for a person. A rule that names more facts goes before one that names fewer.
- The registration is asked by day: a sale before the first day of a registration is `not_registered`, the one after it is taxed.
- Rule, rate, base, amount, rounding, facts and evidence are copied into `odoo_tax_decisions`. A later rate changes no row. A new decision of the same line stands beside the old one, which stays.
- What goes back is taxed by the original: its rule, its rate, its share; never more than is left of it. Half of 110 with 10% within is 50 and 5, also after the rate went up.
- Amounts are decimal text, never floats, in the decimals of the currency. Rounding by line or by document is a field of the rule; the tax of a document is shared over its lines by their part of it, so the lines add up to it.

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

`resources/data/odoo/tax-proposals.json`: each lead has its country, topic, address, the day and **how it was read**. The sites of the tax authorities (SA, AE, KW, QA, BH, OM, IQ, SY, IT) and of the European Union refuse connections from this container, so nothing was read there: 185 leads were seen in the results of a search, 5 are names of a law without a text (IQ 3, SY 2), 3 were refused when opened (SA, BH, IT). A rate in that file is a proposal being checked. Nothing in the code reads it to work out a tax; taking one over from the page makes a proposed rule, which decides nothing until a person documents it.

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
2. On which day is a sale taxed: when it is placed or when it is delivered? (`day`; not answered: not decided)
3. Is the tax rounded by line or by document?
4. Which part of the tax of purchases may be taken back?
5. Payments abroad: what is withheld, on which account, with which certificate?
6. Imports: who is the importer, and which paper gives the base of the customs?

For the owner:

1. Which company sells in each shop, and where is it registered?
2. Each marketplace: does it collect the tax itself, or does the company? (`collector:<channel>`)
3. Goods of a seller: who owes the tax, the seller or the company?
4. Which side works the tax out, the shop or Odoo? (`side`; not answered: no document carries a tax into Odoo)

## Lines proposed to others

- `docs/gcc/table-ownership.json`: `odoo_tax_decisions`, `odoo_tax_goods_classes`, `odoo_tax_registrations`, `odoo_tax_rules`, `odoo_tax_sending_settings`, `odoo_tax_ties`: scope `legal_entity`, by `legal_entity_id`.
- `ACompanyIsWrittenFromItsCountryTest`: the classes of `app/Services/Odoo/Taxes` and the three controllers of the file, its rules and the report; each takes the company from the question, the order or the chosen file, never from a default.
- `HarnessMoneyColumnsMatchProductionTest::NOT_AN_AMOUNT`: `odoo_tax_rules.deductible_percent`, a percentage.
- `PersonalColumns`: `odoo_tax_rules.reason`, why a rule is as it is; no data of a person.
- `storefront-key-stored-readings.php`: `OdooTaxReportController::period` and `Sources/TaxDays::inTheTimeOf`, one reading each, for the time zone of a country.
- `StaffIntegrationRoutes`: rules for `admin.accounting.odoo.taxes.*`. Until then an employee limited to a country is refused, which is the safe side.
- `ScheduleDefinition`: `odoo:taxes:decide`, daily.
- `tests/Support/StaffExportInventory.php`: `OdooTaxReportController`, `admin/accounting/odoo/taxes/report/file`: the decisions of one company for a period, no data of a customer; settled by the company the employee was given.
- `.github/workflows/ci.yml` (`paths` of a group and the strict-mode job) and `scripts/ci/gate-chunks.txt`: `tests/Feature/Odoo`, for all parts at once.
- The menu of accounting: a link to `admin.accounting.odoo.taxes.index`.
