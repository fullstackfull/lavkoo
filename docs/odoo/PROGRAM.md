# The shops and Odoo: how the work is divided and what all of it rests on

One engine for the seven shops, built here and carried to the other six by script. Settings, never code, differ by shop, company, country and channel. Everything is off until the owner opens it, and nothing here is a permission to connect, post, pay or ship.

This page is the agreement between the parts. A contract in `app/Services/Odoo/Contracts` is changed only by the engine's owner; the others ask for a change and go on with what does not wait for it.

## What stands already, and stays

`app/Services/Accounting/Odoo` drafts settled costs, with its preflight, account map, outbox, undo links and three-way report. Its behaviour, tables, references (`PKSA-COST-…`) and tests are not changed. The new engine uses its transport (`OdooClient` behind `ChannelOperations`) and extends it; there is no second client. The rules of [odoo-accounting.md](../sales-channels/odoo-accounting.md) hold: a write is fenced before it leaves, only proof lifts the fence, a posted entry is corrected by a reversal, costs are worked out in `OperationalCosts` and nowhere else. What that page keeps closed because it was undocumented may be opened only after it was proved on a test Odoo of that release, and by a switch of its own.

## The rules every part keeps

1. **One source for one effect.** Before anything is made in Odoo, the part says which record is the one source of the amount and what Odoo makes by itself (invoice of an order, valuation of a delivery, purchase order of a drop shipment). What exists is tied; only what is missing is made.
2. **A scope is named, never guessed.** `OdooScope` = this installation + the Odoo database + the company + market and channel. Every link, cursor, event, lock and cache key carries it. Two shops with an order 100 in one database never meet.
3. **References.** What we write carries a reference of the engine that names installation and scope, short enough for the field. An old reference is found and never written again under a new name.
4. **Reading and writing are two doors.** `ReadsOdoo` cannot change anything. `WritesToOdoo` takes an `OdooWrite` of ours. No route takes the name of a model, a method or a field list from a browser.
5. **An unknown answer stays unknown.** It is searched by reference and identity (company, partner, amount), and otherwise waits for a person. It is not tried again, nor over another protocol.
6. **Events are recorded in the transaction of the change** through `ShopOutbox`, and told afterwards by a worker. A page of the shop never waits for Odoo; the one exception is asking for a hold on stock, with a short limit and a stated answer when Odoo is silent.
7. **An echo is not a change.** The values last agreed are kept with the link. Independent fields are merged; the same field changed on both sides is a conflict with both values shown. "Newest wins" is never used for money, stock or the state of an order.
8. **A short or empty answer deletes nothing and sets nothing to zero.**
9. **Money** is a decimal string through the classes the shop has; no float is added, compared or stored. Three-decimal currencies are tested. The rate and its day are frozen with the transaction.
10. **Nothing is closed silently.** No balancing entry, no difference that disappears, no "matched" where evidence is missing.
11. **A status from Odoo starts no payment, refund, shipment, message, stock hold or commission by itself.**
12. **Permission is asked again when the work is done**, not only when it was queued. An employee sees the countries and companies they work in; a seller, a creator and a customer never see a supplier's bill, a margin or anybody else's statement.
13. **Off means as today**: no call, no row, no changed page, price or answer, and a test holds that.
14. **Unknown is said.** A tax that is not decided is not zero, an estimate is not a bill, a simulator is not a test Odoo, and a test Odoo is not the customer's.

## The parts

| Part | Branch | Owns | Migrations dated |
|---|---|---|---|
| Engine | `claude/odoo-engine` | connections, discovery, scopes, policies, links, outbox, inbox, cursors, conflicts, approvals, webhooks, the centre at `/admin/accounting/odoo`, the wizard, the contracts | 2027_07_01 |
| Lab | `claude/odoo-lab` | a real test Odoo from its public source, `tests/Support/Odoo/FakeOdooServer`, the journeys of acceptance, the proof per release | none |
| Trade | `claude/odoo-trade` | catalogue, prices, customers and suppliers, both ways | 2027_07_02 |
| Stock and orders | `claude/odoo-stock-orders` | stock, holds, orders, fulfilment, physical returns, both ways | 2027_07_03 |
| Documents | `claude/odoo-documents` | invoices, credit notes, payments, refunds, balances and cards, tills, commissions; the register of financial events and its guard | 2027_07_04 |
| Purchases | `claude/odoo-purchases` | purchase orders, supplier bills, goods sent straight from the supplier | 2027_07_05 |
| Channels | `claude/odoo-channels` | settlements of marketplaces, gateways and carriers, statement files, the bank | 2027_07_06 |
| Expenses | `claude/odoo-expenses` | running costs, their approval, division and payment | 2027_07_07 |
| Taxes | `claude/odoo-taxes` | the tax decision and its evidence | 2027_07_08 |
| Matching | `claude/odoo-matching` | the matching and closing centre, "documents and matching" on every record | 2027_07_09 |

Each part branches from `claude/odoo-base`, has a provider in `app/Providers/Odoo`, a route file in `routes/admin/odoo`, code in `app/Services/Odoo/<Part>`, pages in `resources/views/admin-views/odoo/<part>`, tests in `tests/Feature/Odoo/<Part>`, and a page `docs/odoo/<part>.md` with what was found, what was decided, what is covered, what is not and why. It registers its classes by tag in its own provider (`odoo.tells`, `odoo.hears`, `odoo.financial_events`, `odoo.matching`), so that no two parts edit one file. A change to a file of another part is asked for, not made.

Until the engine's implementation is on `claude/odoo-base`, a part writes against the contracts and binds small fakes in its own tests. When it is there, the part merges `claude/odoo-base` and runs against the engine and the simulator.

## Code taken from Premier Dash

Source: `hisham7961/premier-dash`, read only, commit `96e71f59f49a82249df093f9176c9ff4bc8a3763` (`main`, 2026-12-29); compared with `claude/optimistic-ramanujan-uwm3kg` at `76e195bf5d582d577881018ac9c81dc4f4d5ed08`. The owner allowed copying from it. Nothing there is changed, and nothing here needs it to run. Every part lists in its own page: file there, file here, taken as it is, adapted or replaced by a service the shop has, and why. That project runs PHP 8.3 with Laravel 13 on PostgreSQL; here it is Laravel 12 on MySQL and MariaDB, and a query that was moved is run on both.

## Words used for how far something is

`stood before` · `built` · `passed on the simulator` · `verified on a test Odoo <release>` · `stopped because …` · `not switched on in production`.
