# The engine

Part ENGINE of [PROGRAM.md](PROGRAM.md). Code `app/Services/Odoo/Engine`, tests `tests/Feature/Odoo/Engine`, tables `database/migrations/2027_07_01_100000_create_the_odoo_engine.php`.

## Where it stands

Done, passed on MariaDB 10.11 and SQLite against `tests/Support/Odoo/OdooInMemory.php` over JSON-2 and XML-RPC, and the two doors and a walk **verified on a test Odoo 19.0 and 18.0** (`AgainstARealOdooTest`, with `ODOO_LAB_WHERE`). Not switched on in production:

- who this shop is, which Odoo database an account really leads to, scopes, policies with a field and a write of their own, stops, links, references;
- the reading door, the writing door, the outbox and its worker, the walks through what changed and their worker, the preview, conflicts, approvals, the decision of a person on a write nobody knows the end of.

Not done: discovery and capability states, webhooks, the pages at `/admin/accounting/odoo`, credentials of a second connection.

**Next, first step for whoever goes on:** `Capabilities` in the engine: per account and domain `signed in`, `reading proved`, `writing tried`, `not available`, `waiting for approval`, each with its reason, from `Shapes`, `OdooConnection` and `odoo_writes`.

## What a part does

Ask for the contracts in the constructor; the provider of the engine binds them. A part tags its own classes in its own provider.

| to | implement | tag |
|---|---|---|
| tell Odoo what happened | `TellsOdoo`, and `ShopOutbox::record()` inside the transaction of the change | `odoo.tells` |
| write at all | `DeclaresOdooWrites`: name, domain, model, method of every write. What is not declared is refused | `odoo.writes` |
| take in what changed | `HearsOdoo` | `odoo.hears` |

Added to the contracts here: `DeclaresOdooWrites`, `NamesReferences` (the one maker of references), `WeighsChanges` (echo, change or conflict, by the values last agreed), `StatesAnAmount` (what the person who approves is shown), `Data\OdooOperation`, `Data\WeighedChanges`.

- `OdooOperation(hasOwnSwitch: true)` stays closed when its domain is opened: posting an invoice, recording a payment, everything that cannot be taken back.
- `wouldBeFoundBy()` and `is()` decide whether a lost answer is ever found. For `write` and for a business method they describe the record as it stands **after** it: `[['id', '=', 5]]` and `state === 'sale'`.
- `OdooStoppedHere` is thrown by reading when it may not or could not. A teller and a hearer let it pass: the work is held and goes on by itself.
- `asked_by` is kept with an event. `facts['needs_right'] = '<permission>'` has the employee's right asked again when it is told; for an act in Odoo, not for a sale that happened.
- A result `conflict`, `needs_tying` or `refused` waits for a person until the record changes in Odoo or the person decides.
- Tests: `use BuildsSalesChannelSchema, BuildsOdooWorld, OpensOdooScopes;` and `OdooInMemory`, whose `$shapes` a part extends by its models. `TheWritingDoorTest` shows it.

## What holds it

Off until all of these are open: `ODOO_ENABLED`, the engine, the scope, the direction of the domain, its first day, for reading the accepted preview, and for writing `ODOO_EXTERNAL_WRITES_ENABLED`, the write switch of the account and its approval `odoo_business`. With `ODOO_ENABLED` off, recording an event costs no query. Stops (everything, account, company, scope, country, domain, direction) freeze: events go on being kept.

## Decisions, each of which can be taken back

1. A refusal proves that nothing was done over JSON-2 alone, whose documentation says that the transaction is discarded. Over XML-RPC the record is looked for, and what is not found waits for a person.
2. A write that is unknown is only looked for, however long. A person says "it is not there" or "it is this one".
3. A method that answers with a window (`ir.actions.…`) is done when the record is found as it should be, and otherwise not.
4. A walk is read again from ten minutes before its end, and whole once a day, for what no date tells (a line taken away). Odoo dates a write by the start of its transaction, so one that ran for longer than ten minutes is found by the daily reading.
5. The database is told by `database.uuid`, which only an administrator may read, else by the address and the first company. If it changes, everything over that account is held.
6. A database copied to another address (`APP_URL`) writes nothing until a person says that the shop moved.
7. Partners (`customer`, `customer_address`, `supplier`, `seller`, `creator`) are referenced by company, everything else by scope.
8. The engine's calls are logged without their bodies: they carry people.

## Taken from Premier Dash (`96e71f59f49a82249df093f9176c9ff4bc8a3763`, read only)

| there | here | |
|---|---|---|
| `Domain/Sync/SyncRunner.php` `after()`, `cursorOf()` | `Walk.php` | adapted: the later seconds are asked for as `>= S + 1s`, a walk ends at an empty page |
| `Domain/Odoo` `ServerIdentity` | `DatabaseIdentity.php` | adapted: tied to an account, holds it when it changes |
| `Domain/Odoo` `CircuitBreaker` | `Line.php` | replaced: kept in the row of the connection, no Redis |
| `Domain/Odoo` `CapabilityLadder`, `CapabilityDiscovery` | next step | |

## Lists kept by hand that wait for a line

The guards are red and were not touched.

- `tests/Unit/SalesChannels/ChannelOperationsTest.php`, writes that finish a placed order: `'odoo.engine_write'`, after `'odoo.create_draft_entry'`.
- `tests/Feature/SalesChannels/ChannelHttpTest.php`, calls that are not a GET and only read: `'odoo.engine_read'`.
- `tests/Feature/Queue/EveryScheduledCommandDeclaresItsMarketTest.php`: `odoo:hear` and `odoo:tell`, `THE_RECORD_IT_SWEEPS`, evidence `app/Models/Odoo/OdooScopeRow.php` / `storefront_country`; both in the list of those that consult the pause; the size 50 becomes 52.
- `docs/gcc/table-ownership.json`: the fifteen `odoo_*` tables of the migration. `odoo_installations`, `odoo_databases`, `odoo_connections`, `odoo_shapes`, `odoo_stops` belong to the platform; the others are of a scope and carry `scope_id`.
- `ACompanyIsWrittenFromItsCountryTest`: SOURCES `OdooScopeRow` (`$this->legal_entity_id`), `TellingRun` (`$event->legal_entity_id`), `Outbox` (`$event->legalEntityId`); READS_ONLY `OdooEvent`, `OdooScope`, `ShopEvent`, `ScopeBook`.
- `EveryReaderOfTheStorefrontKeySaysWhichOfTheTwoItMeansTest` and `tests/Fixtures/storefront-key-stored-readings.php`: `OdooScopeRow::asScope`, `Outbox::keep`, `TellingRun::asShopEvent`, one reading each, taken for the shop.
- `PersonalColumns`: every `odoo_*.reason` holds a code of ours or an employee's words, `odoo_databases.identity` a digest, `odoo_trail.before/after` settings without secrets.
