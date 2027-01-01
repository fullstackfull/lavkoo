# The engine

Part ENGINE of [PROGRAM.md](PROGRAM.md). Code `app/Services/Odoo/Engine`, tests `tests/Feature/Odoo/Engine`, tables `database/migrations/2027_07_01_100000_create_the_odoo_engine.php` and the two after it.

## Where it stands

Done, passed on MySQL 8.0.46, MariaDB 10.11 and SQLite against `tests/Support/Odoo/OdooInMemory.php` over JSON-2 and XML-RPC, and the doors, a walk and discovery passed on the simulator and **verified on a test Odoo 17.0, 18.0 and 19.0**. Both are asked the same lines, `MeetsAnOdooTestCase`: `OnTheSimulatorOfOdoo19Test` and its two sisters, and `AgainstARealOdooTest` with `ODOO_LAB_WHERE`. Not switched on in production:

- who this shop is, which Odoo database an account really leads to, several connections each with its own key, scopes, policies with a field and a write of their own, stops, links, references;
- the reading door, the writing door, the outbox and its worker, the walks through what changed and their worker, the preview, conflicts, approvals, the decision of a person on a write nobody knows the end of;
- discovery (release, companies, warehouses, models, rights) and per domain what was proved: looked at, signed in, reading proved, writing tried, not available, waiting for approval;
- a notice from Odoo at `/api/odoo-notices/{key}`, which only makes the next reading come earlier: nothing in it is believed;
- the centre at `/admin/accounting/odoo/shops`, a tab beside the books, whose own pages and links stay as they were.

Not tried: a real Odoo with many thousands of records (the long list below is the simulator's), and any Odoo with somebody's real data.

### A long list

100,000 contacts, 2,500 of them in each second, pages of 500, a hearer that does nothing with them (`ODOO_MANY=100000`, `ManyRecordsTest`; 2027-01-01, one busy container). The time is that of the engine and its database, without the answers of Odoo and without the work of the part.

| | calls | SQLite | MySQL 8.0.46 | most memory at once | kept at the end |
|---|---|---|---|---|---|
| first reading | 202 | 126 s | 394 and 445 s | 15 MB | 0.1 MB |
| the whole again after a day, nothing changed | 204 | 96 s | 215 s, and 316 s before the last change | 22 MB | not measured |

Each was taken once. A run of the clock lasts 50 seconds and the next goes on where it stopped, so at this speed a first reading of 100,000 is about nine runs on MySQL, and more by what the part does with each record.

Two places where the simulator lets through what a real Odoo does not: it makes a contact without a name, and it does not know the rights on `res.groups`.

**Next, first step for whoever goes on:** put the lines below into the hand-kept lists, if the owner of the lists agrees.

## The centre

| page | answers | route `admin.accounting.odoo.shops.` |
|---|---|---|
| overview | does it run, what is stopped, what waits; switch, stop, lift | `index`, `turn`, `stop`, `lift`, `settle` |
| connection | address and key, a look that only reads, company and market, may it write, the address for notices | `connections.*` |
| stream | fifteen domains: direction, first day, who decides, batch, rules for a field, switches of single acts, preview and its acceptance | `streams.*` |
| matching records | proposals and ties, one or many | `ties.*` |
| waits for a person | approvals, lost answers, conflicts, events, records | `waiting.*` |
| who changed what | the trail, with before and after | `trail` |

Whether the shops may write over a connection (`odoo_business`) is given on its page, with a reason, the password and the second person, by whoever holds `operational_costs`, and only after the server was looked at. It is one of `ChannelAccountService::EXTRA_SCOPES` and goes when the capability it belongs to goes; the pages of the sales channels do not offer it.

A stop asks for a reason and nothing else. Everything that opens something asks for the password again. An employee restricted to some countries does not reach these pages: a connection carries every market. Words of a code are in `Words`; an unknown code is shown as it came.

## What a part does

Ask for the contracts in the constructor; the provider of the engine binds them. A part tags its own classes in its own provider.

| to | implement | tag |
|---|---|---|
| tell Odoo what happened | `TellsOdoo`, and `ShopOutbox::record()` inside the transaction of the change | `odoo.tells` |
| write at all | `DeclaresOdooWrites`: name, domain, model, method of every write. What is not declared is refused | `odoo.writes` |
| take in what changed | `HearsOdoo` | `odoo.hears` |
| propose which record of ours is which of theirs | `ProposesTies`, giving `Data\TieProposal` | `odoo.ties` |
| run a command by the clock | `RunsByTheClock` | `odoo.clock` |
| stand in the sidebar of the panel | `StandsInTheSidebar`, giving `Data\SidebarLine` | `odoo.sidebar` |

Added to the contracts here: `DeclaresOdooWrites`, `NamesReferences` (the one maker of references), `WeighsChanges` (echo, change or conflict, by the values last agreed), `StatesAnAmount` (what the person who approves is shown), `Data\OdooOperation`, `Data\WeighedChanges`.

- `OdooOperation(hasOwnSwitch: true)` stays closed when its domain is opened: posting an invoice, recording a payment, everything that cannot be taken back.
- `wouldBeFoundBy()` and `is()` decide whether a lost answer is ever found. For `write` and for a business method they describe the record as it stands **after** it: `[['id', '=', 5]]` and `state === 'sale'`.
- A step is known by `name()` and `of()`. **A change needs a version** in `of()`, made of what it says and of the event it says it for. The same step again with the same values answers as before and sends nothing. With other values it is refused, `same_version_other_values`, and waits for a person. A create is the exception: a record is made once, whatever it would be made of later, and what changed since is a change of its own.
- `is()` may look only at fields that `mayFill()` or `alsoCompares()` names; no other field is read back. Whether it does cannot be seen when a write is declared, so it is told when it matters: a record that is the right one by a field nobody named ends as `proof_not_named`, and not as `found_something_else`.
- A model that the release has not (`product.packaging` is gone in 19, `product.uom` is not in 17) is left out by the preview and by the reading, and the others go on. The preview names it under `not_there`, and the page says so.
- Hearers do not touch each other. Each domain and model has its own place in the list, its own outcome for every record and its own retry, so the bills of the expenses and the invoices of the documents both read `account.move`, and one that fails takes nothing from the other. Two of the same domain **and** model are refused by name (`Hearers`), for the second would find the reading done.
- **Something has yet to be decided** (an account, a tax, a group): the teller throws `Data\WaitsForAChoice(choice: 'invoicing.journal', reason: '…')`. The event is held, costs no attempt and does not count as told. The part that keeps the choice calls `AsksAgain::choiceWasMade('invoicing.journal', $scope)` when it is saved, and the event is told at the next run; without that it is asked for once a day. Later events of the same order wait behind it in its own domain and in no other, and what a second teller has to say of the same event goes on.
- A write whose `is()` looks at something it does not fill (a state, a total that Odoo works out) also implements `ComparesMore`. Those fields are read back and are still refused in `values()`.
- The clock: `callAfterResolving(Schedule::class, …)` in a provider hides every other task from the monitoring page, which takes a schedule that holds anything for the whole of it. Use the tag.
- A paper stays in the stream it was told in (`ToldAlready`): an order invoiced in one stream gets no second invoice from a narrower one that is opened later. Where its stream is closed by now, a person says what becomes of it (`told_in_another_stream`). Records that every stream keeps for itself, as products and customers, are not meant.
- A stop on a country holds what is told of that country in every stream, also in one of every market.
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
| `Domain/Odoo` `CapabilityLadder`, `CapabilityDiscovery` | `Capabilities.php`, `Discovery.php` | adapted: what was proved by a real answer is told apart from what the rights only promise |

## Lists kept by hand that wait for a line

The guards are red and were not touched.

- `tests/Unit/SalesChannels/ChannelOperationsTest.php`, writes that finish a placed order: `'odoo.engine_write'`, after `'odoo.create_draft_entry'`.
- `tests/Feature/SalesChannels/ChannelHttpTest.php`, calls that are not a GET and only read: `'odoo.engine_read'`.
- `tests/Feature/SalesChannels/CredentialsNeverReachTheLogTest.php`, `$exercised`: `['odoo']` becomes `['odoo', 'odoo_shop']`. That the key of such a connection stands in no log is proved in `WhoLetsTheShopWriteTest`.
- `tests/Feature/Security/OneTimeCodesByAppModeTest.php`, RANDOM_DRAWS_THAT_ARE_NOT_ONE_TIME_CODES, before `RecoveryCodes.php`:
  `'app/Services/Odoo/Engine/Installation.php' => ['count' => 1, 'what' => 'a letter of the short name this shop puts before its references in Odoo, which authorises nothing'],`
  `'app/Services/Odoo/Engine/Line.php' => ['count' => 1, 'what' => 'the jitter of the rest a connection takes'],`
  `'app/Services/Odoo/Engine/TellingRun.php' => ['count' => 1, 'what' => 'the jitter of a retry pause'],`
  Tried with them, and with the two lines above, in place: `MakesOrdersOfOdoo.php` of the stock and the orders is the only one left, a delivery code for CODE_ISSUERS_THAT_NEVER_ASK_THE_MODE. The lines were taken out again.
- `tests/Feature/Queue/EveryScheduledCommandDeclaresItsMarketTest.php`: `odoo:hear` and `odoo:tell`, `THE_RECORD_IT_SWEEPS`, evidence `app/Models/Odoo/OdooScopeRow.php` / `storefront_country`; both in the list of those that consult the pause; the size 50 becomes 52.
- `docs/gcc/table-ownership.json`: the fifteen `odoo_*` tables of the migration. `odoo_installations`, `odoo_databases`, `odoo_connections`, `odoo_shapes`, `odoo_stops` belong to the platform; the others are of a scope and carry `scope_id`.
- `ACompanyIsWrittenFromItsCountryTest`: SOURCES `OdooScopeRow` (`$this->legal_entity_id`), `TellingRun` (`$event->legal_entity_id`), `Outbox` (`$event->legalEntityId`); `ScopeSettings` and `ConnectionController` (the company a person chose for the stream); READS_ONLY `OdooEvent`, `OdooScope`, `ShopEvent`, `ScopeBook`, `Centre`.
- `EveryReaderOfTheStorefrontKeySaysWhichOfTheTwoItMeansTest` and `tests/Fixtures/storefront-key-stored-readings.php`: `OdooScopeRow::asScope`, `Outbox::keep`, `TellingRun::asShopEvent`, one reading each; `ConnectionController::addStream`, `Centre::nameOf`, `ScopeSettings::add`, two each; `engine/centre.blade.php` four and `engine/connection.blade.php` three. All taken for the shop.
- `PersonalColumns`: every `odoo_*.reason` holds a code of ours or an employee's words, `odoo_databases.identity` a digest, `odoo_trail.before/after` settings without secrets.
- `EveryCredentialWriteOfThePanelAsksAgainTest`, OF_THE_PLATFORM: `POST admin/accounting/odoo/shops/connections` and `POST admin/accounting/odoo/shops/connections/{account}`, both with `api_key`; the size 32 becomes 34. Both ask for the password and for a second person already.
- `EveryColumnAddedToOurOwnTablesRollsBackTest`, REACHES_OUR_OWN_TABLES, last lines: `'2027_07_01_100100_hear_a_hint_of_odoo_and_keep_what_a_preview_found.php',` and `'2027_07_01_100200_say_which_choice_an_event_for_odoo_waits_for.php',`. Tried with both in place: this test and `EveryColumnAddedToTheInstallationsTablesRollsBackTest` are both green, so the migrations go back and come again. The lines were taken out again.
- `tests/Support/StaffJobInventory.php`, SCHEDULE_ENTRIES: 67 becomes 71, `odoo:tell`, `odoo:hear` and, of the trade, `odoo:trade-sweep` and `odoo:trade-prices`. No employee starts any of them. The scan reads the text of `ScheduleDefinition` alone, so it does not see what a part adds by the tag.
- `tests/Feature/StaffScope/StaffSliceSixScreensTest.php`, the controllers of the integrations: 22 becomes the number the test names: the five of the centre, `OdooTradeController`, `ShelfController`, `SaleSettingsController`, `SetAsideController` and what joins after them.
