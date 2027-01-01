# Expenses: the running costs of each shop

Page "المصروفات" in the finance part of the panel, `/admin/odoo/expenses`. Everything in it is **off for every shop** until somebody opens it in its settings.

| | state |
|---|---|
| Draft by hand, from a phone with a picture, from a file, by import, from a contract, from a bill of Odoo | built, tested |
| Approvals, payments, division, budget, duplicates, papers, export, statement of a payee, effect on margin | built, tested, also with several processes at the same moment on MariaDB |
| To Odoo: supplier bill, `hr.expense`, the paper, posting | verified on test databases of Odoo 17.0, 18.0 and 19.0 |
| To Odoo: the tax of every line by the tax part, and no posting into a closed period | the same |
| From Odoo: bills written there | the same |
| Credit note, tie to what stands, lost answers, expenses of employees written in Odoo | tested against an Odoo in memory (`BooksInMemory`, `OdooInMemory`), not on a real one |
| Management app | the interface is built and tested; no screen of the app exists |
| Payroll, putting a cost into the price of goods, papers between two companies written by the shop | closed, see the questions |

**Next, first step for whoever goes on:** the lines at the end, then the screens of the management app in `fullstackfull/lavkooappseller` or wherever its owner puts them.

## The switches (`shop_expenses`, master administrator only)

`entry` opens the page; the others need it. `contracts` lets `expenses:contracts` write the draft of each period. `to_odoo` and `from_odoo` are the two doors and stay behind those of the engine.
`phone` opens the interface of the management app. `profit` shows what the expenses do to the margin.

Who may do what: the module `operational_costs` lets an employee write and see **their own**. Reading all, approving, paying, sending, posting, exporting belong to the roles the settings name, and to nobody until they are named. One company is never shown to an employee of another.

## The rules

- A company is its country. Total = net − discount + both taxes; cost = total − the tax that comes back. Money is a decimal string in the decimals of its currency, and the rate is frozen with its day.
- Assets, prepayments, deposits, stock, advances and transfers are written here and are **no cost**. Promotions that lowered an income are not here at all: `Admin/Reports/ExpenseReportService` stays as it was.
- An approval is given to a seal of amount, payee, company and division. When one of them changes the expense is a draft again. Every rule that fits (amount, currency, role, category, company) is asked; where none fits, one other person. Nobody approves what they wrote, changed, handed in or are repaid by.
- The states of approval, sending, posting, payment and matching are five columns and never stand for each other. A payment is written down here and made nowhere.
- The same paper: company, payee, kind, number and year; the same file; the same settlement; the contract of that period; or the same amount within three days. It is held until somebody who sees all of them says "two" or keeps it as a further paper of the first.
- A division adds up to the last decimal, the rest going to the largest part. A share of another company counts there only after a paper of its own.
- Papers lie on the private disk, are read only through the expense, and are sent to no outside reader. No field is suggested from a picture: that needs an approved reader.
- Corrected after posting: by a credit note, never by an edit.

## What Odoo is told

Only drafts. Posting is an ability of its own. A tax whose line has no account is booked by Odoo as part of the cost (`account_tax.py`), so a **recoverable tax needs an account on that tax**; the preflight of the settings cannot see every case, the matching does.
**Taxes.** Before an expense goes, `ExpenseTaxes` asks `TaxDesk` about every line (`Purchase`, the day of the paper, the line's part of the discount taken off). The switches are those of the [tax part](taxes.md), by company:
`decide` keeps the answers and changes nothing; with `hold` an open line, an untied tax or a tax other than the one on the paper holds the expense, and the lines carry the taxes of the ties. With `hold` off the one `purchase_tax` of the settings is used.
Held by name, never guessed: a category that does not say goods or service (`other`, `petty_cash`, `employee_claims`, `customs_duties`), and a credit note, because the shop does not know its first bill. A service also waits for a rule of the tax withheld, since the country of a supplier is not written anywhere.

**Closed periods.** Odoo posts a bill of a closed month into a later one without a word. Before posting, the month of the draft and the closing days of the company are read, and the bill is held if it would move.

A lost answer is looked for and never sent again. Incoming: posted documents of the company's named journals, after the first day, tied or shown as a difference; no figure of the shop is overwritten.

## The management app

Under `/api/platform-admin/v1`, by every rule of that interface (`docs/gcc/GCC-20-PLATFORM-ADMIN-API.md`, section 5e): level 2, one `market` named in each request, a trail of every act. `404` while the switch is off.

| | key | second factor |
|---|---|---|
| `GET /expenses-desk`, `GET /expenses`, `GET /expenses/{id}`, `GET /expenses/{id}/papers/{paper}` | `expenses` | |
| `POST /expenses`, `POST /expenses/{id}/papers`, `POST /expenses/{id}/submit` | `expense_entry` | fresh |
| `POST /expenses/{id}/decision` | `expense_approval` | weighty |
| `POST /expenses/{id}/payments` | `expense_payments` | weighty |

No grant has any of the four until somebody gives it, and the page that gives them offers them only while the switch is on. The roles of the settings are asked as well: a key opens nothing its holder may not do in the panel.

What the app needs:

1. A camera screen: one or more pictures (JPG, PNG, WebP or PDF), then category, payee, day, net and tax. `request_key` is a UUID made when the form opens and kept until an answer arrives; the same one is sent again after a cut.
2. `held_because` shown after "hand in": the draft is kept and the sentence says why it was not handed in.
3. A list by `view`, the counts of the desk as its tabs, and a page of one expense whose papers are loaded with the token and not stored on the phone.
4. Approval with the `seal` that was read. `409 not_possible` with the rule `expense_changed_since_you_read_it` reads the expense again and shows it before anything is asked.
5. The prompt for the second factor it already has, in both strengths.
6. What only the panel does, said so: whether two papers are one, contracts, rules, budgets, sending to Odoo.

## Questions for the owner

1. Papers between two companies: who writes them, at cost or with a margin, and with which tax? Until then a number, a day and an amount are written down by hand.
2. Which costs may enter the value of goods, and by which key? Closed.
3. Payroll: is there an approved payroll unit? Until then no category holds it.
4. May a picture be read by a service, and which one?
5. For the accountant: is the tax of an expense taken by the day of its paper (built so), or by another day?

## Lines for lists kept by hand

Red on purpose, not touched.

- `tests/Feature/PlatformAdmin/GrantModelTest.php`, the one list of daily management, after `'customer_answers'`: `'expenses', 'expense_entry', 'expense_approval', 'expense_payments'`, and 67 becomes 71. The same four end the list in `docs/gcc/platform-admin-fixtures/me.json`, and the copy of it that the app keeps.
- `tests/Support/DailyManagementRoutes.php`. READS: `platform_admin.expenses.desk`, `.view`, `.one`, `.paper` => `'expenses'`. ACTS: `.write`, `.papers`, `.submit` => `'expense_entry'`, `.decide` => `'expense_approval'`, `.pay` => `'expense_payments'`. WEIGHTY: `.decide`, `.pay`. OF_ONE_MARKET: the four reads. TABLES: `'shop_expenses', 'shop_expense_papers', 'shop_expense_payments', 'shop_expense_decisions', 'shop_expense_moments'`.
- With them the world of those tests (`BuildsDailyManagementWorld`, `DoesDailyManagement`, `DailyManagementIsScopedAndAuditedTest`, `DailyManagementContractFixturesTest`) needs the switch `phone` on, one expense with a paper, and a request for each of the five acts. `tests/Feature/PlatformAdmin/ExpensesFromThePhoneTest.php` holds all of these requests.
- `tests/Feature/Storefront/SaudiRouteSurfaceTest.php`: the nine addresses above and those of `routes/admin/odoo/expenses.php`.
- `docs/gcc/table-ownership.json`: the ten `shop_expense*` tables, of a company (`country`; the lines, shares, papers, payments, decisions and moments by their expense).
- `App\Services\Privacy` / `PersonalColumns`: `shop_expenses.party_name`, `shop_expense_contracts.party_name` and `shop_expenses.document_number` name whom the company paid, which may be a person: to be emptied in a copy, with `shop_expenses.note` and `shop_expense_decisions.reason`. `branch`, `sending_reason` and `likeness_reason` hold a place or a code of ours.
- `tests/Fixtures/money/amounts-written-without-the-shared-writer.php`: `partials/_strip.blade.php` twice (`$share($cost)`, a percentage) and `report.blade.php` three times (the words of a period, the name of a category, a percentage for a bar).
- `App\Services\Security\AddressesThatWriteOnAGet`: `admin/odoo/expenses/export` writes nothing; the word found is `ResourceBundle::create` of PHP.
- `EveryReaderOfTheStorefrontKeySaysWhichOfTheTwoItMeansTest`: `app/Services/Odoo/Expenses/ExpenseAccess.php` reads the country, because a company is its country.
- `tests/Support/DailyManagementRoutes.php` and `GrantModelTest.php` were tried with the lines above and taken back: `GrantModelTest`, `CapabilitiesTest`, `RoutesTest` and `LevelsTwoAndThreeAreNotBuiltTest` pass with them.
- `odoo_approvals.amount` of the engine has no decision in `EveryMoneyMovementHasADecisionTest`: it is the amount a person is asked about and moves nothing.
