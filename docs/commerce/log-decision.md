# Decision: accounts, roles, roads and who ships for whom

Branch `claude/log-decision`, off `claude/commerce-base`. Migrations dated 2027_09_10. What is here calls no company, opens nothing and changes nothing for a shop that has not written an account down: such a shop is known by its settings and its database is asked nothing.

## What the other parts build on

Everything is in `app/Services/Fulfillment/Decision`.

| What | Where |
|---|---|
| What a connector says of itself: branches, services, roles, operations and roads, each with its source and day, and what is missing | `Contracts/DescribesAConnector` → `Data/ConnectorDescription` |
| Prices kept here; what a company does not take | `Contracts/TellsPricesKeptHere`, `Contracts/RefusesAParcel`, both beside the first |
| Opening, changing, stopping and checking an account; its sealed keys; the public key of its messages | `Accounts/CarrierAccountBook::of('bosta')` |
| Giving a role, setting how far an operation goes, writing and choosing a road | `Accounts/WhatAnAccountMayDo` |
| Reading all that: `whyItCannotBook`, `whyNotInRole`, `modeOf`, `road` | `Accounts/StandingOfAccounts` → `StandingOfAnAccount` |
| Before a request leaves | `Accounts/OperationGate::mustBeOpen(account, operation, service, isApproved)` |
| Who ships a parcel | `Contracts/DecidesWhoShips::decide(ParcelAsked): WhoShips` |
| Reasons, with what can be repaired | `Data/Reason`, `text()` and `repair()` |

### An account

A row of `carrier_accounts`. Its numbers begin at 1 000 001, above every number of `integration_settings`, so the one number a shipment keeps means one account. A smaller number is an account that stood before; 0 is the account of a company for the whole platform while nobody set it up. `ProviderConnectionManager::forAccount(ProviderAccount::recorded(...))` opens either kind, and a country never picks a new one by itself.

`account_book` in `config/fulfillment.php` names the book where all accounts of a company are in it; `more_accounts` where one stood before (M5AZN).

The keys a person types are those of `secret_keys`. What the company issues for them is kept with `keepIssued`, and is thrown away when the keys change. The address follows from the branch and the environment; a trial account never has the live address.

### A road

Two countries, for one account and one service (`''` is the whole account), with three facts: `terms_say`, `is_proved`, `is_chosen`. Empty is "nobody said". All three and the days open it. Cash has its own three. A "no" for the whole account stands above any service. An old account where the owner chose nothing is read from `ProviderRouteSupport`; one the owner closed is never looked up there again.

### An operation

`closed`, `read_only`, `simulated`, `after_approval`, `by_itself`; without a row, closed. `dispatch_enabled`, `dry_run` and `auto_dispatch` of a new account follow from these, so the standing dispatcher reads them as it always did. `ProviderHttp` asks once more at the door for every new account: a request whose name is in no `DocumentedOperation::$calls`, or whose operation is closed, is not sent. The switches of the environment stand above.

`check_account` may be open while the account is still switched off, and is the only one.

### For who writes a connector

Change only the entry of your company in `config/fulfillment.php`: `connector` (a class), `adapter` when there is one, `secret_keys`, and `operations`, by which your calls are classed without touching `ExternalOperations`:

```php
'operations' => [
    'bosta_create_delivery' => ['write', ['POST']],
    'bosta_list_cities' => ['read', ['GET'], 'things'],   // 'things': nobody's name is in the answers
],
```

A name begins with the code of its company and an underscore; anything else is not read and counts as a write. Pass the number of the account to `ProviderHttp::send(accountId: ...)`.

### For tests

- `Tests\Support\Fulfillment\CarrierSimulator`: any company with an interface. `start(addresses, keyOf)`, `account`, `on`, `answerOnce`, `loseAnswerOf`, `dropBefore`, `callsTo`, `lastTo`. Two accounts never see each other.
- `Tests\Support\Fulfillment\SimulatedConnector::as('bosta', ...)`: a company that does what the test says.
- `Tests\Support\Fulfillment\OpensCarrierAccounts`: `carrierAccountTables()`, `carrierAccount()`, `opensRoad()`.

## Done

- The contracts and everything above.

## Next

- The rules of the owner with versions, the decision itself, "try an order"; then the basket, checkout, panel, app and queue ask it. Until then `decide` answers `as_before`.

**First step for whoever goes on:** `Decision/WhoShipsByTheOwnersRules.php`.

## Lines proposed for lists kept by hand

Left red on purpose; whoever keeps the lists decides.

- `docs/gcc/table-ownership.json`: `carrier_accounts`, `carrier_account_roles`, `carrier_account_operations`, `carrier_account_roads` → Fulfillment.
- `ACompanyIsWrittenFromItsCountryTest`, `READS_ONLY`: `app/Models/CarrierAccount.php` and `app/Services/Fulfillment/Decision/Data/SellerAsked.php`. The legal entity an account was signed by is typed by a person from the contract; no document is issued from it.
- `EveryPersonalColumnOfACopyIsAnsweredForTest`: `carrier_accounts.credentials` is emptied in a copy; `carrier_accounts.branch` is a branch of a company and nobody's.
- `tests/Fixtures/storefront-key-stored-readings.php`, under the shop: `app/Models/CarrierAccount.php` `-` 1; `CarrierAccountBook.php` `configOf` 2 and `write` 1. Which shop an account serves.
- `docs/gcc/INTEGRATION_MAP.md`: one row each for bosta, flextock, mylerz and aramex, written by who builds the connector.
