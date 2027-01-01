# M5AZN's three branches, and Bosta, Flextock, Mylerz and Aramex

The owner's order of 1 January 2027. What stands goes on: the shipping engine in `app/Services/Fulfillment`, the accounts of OTO, the directory and the matching of places, the settlements, the tie with Odoo. Nothing of it is built a second time. **Every new account, road, role and rule starts closed and without an owner's choice; the order in which companies are named here is no order of use.** No company is asked anything in the owner's name, no live account is called, no market is opened. Egypt stays a market of Lavkoo alone; that a connector exists opens nothing.

## Parts

| Part | Branch | Owns | Migrations dated |
|---|---|---|---|
| Decision | `claude/log-decision` | accounts with their branch, legal entity and contract; roles; roads by account, service and branch; the modes of an operation; the rules "who ships for whom" with versions; the one decision the basket, the checkout, the panel, the app and the queue all ask; "try an order"; the shared simulator | 2027_09_10 |
| M5AZN | `claude/log-m5azn` | Saudi Arabia, the Emirates and Oman as three separate supplier accounts, and several accounts in one branch | 2027_09_11 |
| Bosta and Flextock | `claude/log-bosta-flextock` | `app/Services/Fulfillment/Providers/{Bosta,Flextock}` | 2027_09_12 |
| Mylerz and Aramex | `claude/log-mylerz-aramex` | `app/Services/Fulfillment/Providers/{Mylerz,Aramex}` | 2027_09_13 |
| Running | `claude/log-running` | from the order to the settlement: splitting, holds and batches, booking once, states, returns, cash at the door, statements, the report by company | 2027_09_14 |
| Pages | `claude/log-pages` | the centre in `/admin/fulfillment-providers`: account, role, the editor of rules, "try an order", history; what the customer, the seller and the apps see | 2027_09_15 |

Keys, fixed: `bosta` (two services, shipping and fulfilment, under one name), `flextock`, `mylerz`, `aramex`. `m5azn` stays the key it is.

## The agreement between the parts

Decision pushes these first, in `app/Services/Fulfillment/Decision`, and everybody builds on them:

- `DescribesAConnector`: the roles and operations a connector documents, each with its source, version and day, and what is missing to go on.
- an account is a row, never a country: the shop, the legal entity, the branch of the company, the contract number, the environment, currencies apart (catalogue cost, parcel, cash, settlement).
- a road is a pair of countries **for one account and one service**, with three separate facts: what the public terms say, what was proved on the account, what the owner chose. Only all that are asked for, together, open it. `ProviderRouteSupport` is asked as today where an old connection has no such rows; a road the owner closed never falls back to the configuration, and an empty list of a new account means none.
- `DecidesWhoShips::decide(parcel)`: first what is not allowed, then the owner's order. It answers the account, the role, the service and the way of booking, or the reason and what could be repaired. A tie is no choice. It never picks the first of a list.
- an operation of an account is closed, read only, simulated, after approval, or by itself. The switches of the environment (`ExternalOperations`) stand above all of them.

## Rules beside those of [WORKING_RULES.md](WORKING_RULES.md)

- One unit of stock is counted in one place. Goods a supplier sends (M5AZN) never make an Egyptian parcel or one of OTO.
- One parcel, one booking, one waybill, whatever the channel. An answer that got lost is looked up by its reference first; while it is unknown the parcel waits and nobody else is asked.
- The four examples of the owner's order are tests, never seeds.
- What no document of a company says is written as missing in the page and the report; no address of an interface, field or signature is guessed.
- SPL is not used for anything.
