# Places, carriers and OTO in the seven shops: how the work is divided and what all of it rests on

One engine for the seven shops, built here and carried to the other six by script. What differs from shop to shop is a setting in its panel and never code. What is new is off until the owner opens it; what is on today stays on and works as it does today. The contracts of Tabby, Tamara and the other ways to pay later, and the plan under the price, are built on `claude/payments-base` and divided in `docs/payments/PROGRAM.md`.

The agreement between the parts is `app/Services/Geography/Contracts`, `Geography/Data` and `app/Enums/Geography`. The part "Directory" owns the first half of it and "Matching" the second; the others ask for a change, and go on with what does not wait.

## What stands already

`app/Services/Address` holds regions, cities, other names, the search, the address kept with an order and the check before paying. `app/Services/Fulfillment` holds carriers, their cities, the links with their history and runs, the router, dispatch, tracking, labels, stock ownership and money of carriers. `app/Services/Shipping` decides where a parcel may go. All of it is extended and none is written a second time; its tests keep passing unchanged. `docs/address/` tells the history.

## The rules every part keeps

1. **Our own directory is the truth.** A place has a number of ours that never changes. Numbers of a source or of a carrier are text beside it, never its key. Nothing outside is asked while somebody shops.
2. **SPL is not a source.** The new directory neither calls it, nor asks for its key, nor reads the files that came from it, nor falls back on it. Its importer stays out of the new screens, settings and schedule. Addresses and orders that stand keep their numbers and text.
3. **A country in the directory is not a market and not a destination.** Importing the world opens no market, no destination, no currency and no tariff. Market of the sale, country of the warehouse, country of delivery and country of a carrier's account are four things, and a name or code is never searched without its country.
4. **Levels are what the country has.** A tree of any depth, with a template for a country that names its levels and fields. No invented governorate, village, district, postcode or translation. "This country has no such level", "the data is not here" and "I cannot find my area" are three answers.
5. **An import is a release**: staged, checked, compared, published for a country as a whole, kept beside the one before it, resumed after a cut, and repeatable without doubling or renumbering. An empty or cut file removes nothing. What a person decided is never overwritten. Files are read as a stream.
6. **Source and licence are kept with the data**, and the attribution is shown where the licence asks for it. Layers with other terms stay apart. World files are never in Git or in an app; the package has a version and a fingerprint.
7. **Whole means proved.** A list of a carrier is whole only by its own evidence, for its account, environment, country and service. Less than that approves nothing and removes nothing, and is one problem of the source, not a thousand decisions.
8. **Linked by itself only when certain**: same country, level and parent, one candidate in the whole list, nothing against it, no decision of a person otherwise. Likeness only orders suggestions. A refusal stands. One question for a place and scope, never one for an order.
9. **A place found is not a place served.** `served`, `not served`, `needs a link` and `unknown` stay four answers up to the customer. Nothing is charged for what cannot be confirmed.
10. **An order is not rewritten.** It keeps its address as written, and a parcel keeps the account, service and identifiers it was sent with.
11. **One sender for each unit.** A unit of an order is reserved and sent by one party. An answer that was cut is looked for before anything is asked again. Booking, label, pick-up and cancelling are steps of their own, each with a switch of its own.
12. **Cash is collected once.** What was paid, or is paid later through a provider, carries no cash on delivery; parts of an order together collect what is owed and no more.
13. **Money is told once.** Fees, collections and transfers of a carrier go through the books that stand (operational costs, carrier settlements, and the work with Odoo); nothing here writes into Odoo by itself. A difference stays open until it is proved.
14. **Secrets** are encrypted, for the server only, test apart from live, and in no log, answer, app or address. No data of a customer goes into the directory, into a map service or to a model.
15. **Nothing is done at a provider by saving or testing.** Reading is allowed by name; a shipment, a plan, credit, a contract or a webhook is a person's act.
16. **Off means as today**, and a test holds it: no call, no row, no changed page or answer. Apps of older versions keep the answers they know.

## The parts

| Part | Branch | Owns | Migrations dated |
|---|---|---|---|
| Directory | `claude/geo-directory` | the places, names, codes, sources, templates of countries, releases, the import of the world, its package, editing in the panel, coverage; sections 4 and 5 | 2027_09_01 |
| Matching | `claude/geo-matching` | what a carrier lists, its scope and completeness, links, the centre "Addresses and matching of shipping", waiting orders, the simulation; Torod and LogesTechs on it; sections 6 and 7 | 2027_09_02 |
| Address | `claude/geo-address` | the address form: API, all pages of the website, the panel and till, the customer's and the seller's app, the country of delivery, the check before paying; section 8 | 2027_09_03 |
| OTO shipping | `claude/oto-shipping` | the connector `oto`, its accounts and abilities, cities, carriers, prices, pick-up places, booking, labels, tracking, cancelling, returns, notifications and their trust; 9.1 to 9.3 | 2027_09_04 |
| OTO stock and money | `claude/oto-stock-money` | warehouses and who owns the stock, products, packing, pick-up in a branch, the wallet, cash collected, fees and their matching; 9.4 and 9.5 | 2027_09_05 |

Each part branches from `claude/commerce-base`, has its tests in `tests/Feature/Geography/<Part>` or `tests/Feature/Fulfillment/Oto` and a page `docs/commerce/<part>.md`. A change to a file of another part is asked for, not made. Until another part is on the base, a part writes against the contracts with small stand-ins of its own.

**One owner for what is shared.** `ProviderStockOwnership`, `CodAllocator`, `CodPolicy` and the carrier settlements belong to "OTO stock and money"; `FulfillmentRouter`, `ProviderOrderDispatcher`, `ShipmentTracker`, `ProviderRegistry` and `config/fulfillment.php` to "OTO shipping"; `ProviderCityMappingService`, `TorodCityResolver` and the matching screens to "Matching"; `AddressImporter`, `AddressCatalog` and `CityAliasNamespace` to "Directory"; `ShippingEligibility`, `CheckoutAddressGuard`, `AddressCatalogController` and `StorefrontAddressService` to "Address".

## Where this meets other work

- **Paying later** (`claude/payments-base`): an order paid through Tabby, Tamara, deema, Madfu or Taly carries no cash on delivery, whoever sends it.
- **Odoo** (`claude/odoo-base`): settlements of carriers are kept by its part "Channels" and stock by "Stock and orders". Facts are given through what stands there when the bases meet; no second ledger is made here.
- **Egypt and Syria** are places in all seven shops and markets in Lavkoo alone.

## Words used for how far something is

`stood before` · `built` · `passed on the simulator` · `verified in the provider's sandbox` · `waits for a contract or an approval` · `not available` · `not switched on in production`.
