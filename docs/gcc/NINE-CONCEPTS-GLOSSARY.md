# The nine concepts, and the table each one really is

**What this is.** A1-09's first criterion: a written glossary that maps the nine concepts
[`DECISIONS.md`](DECISIONS.md) keeps apart onto **today's tables**, and states the ban on using `shop_id` or
`seller_id` as a country key. `DECISIONS.md` names the concepts; it does not say where each one lives, and
Discovery 03 §1 and §2.3 mapped them before the row-per-country design existed. This is the map as the code is
now, and `tests/Unit/Architecture/NineConceptsGlossaryTest.php` resolves every table and class named below
against the tree, so it cannot quietly stop being true.

**Why nine and not one `country_id`.** Each row of the table below is a different question — *who sells it*,
*where it is*, *who we contract with*, *who is told about it* — and the answers do not coincide. The register
[`table-ownership.json`](table-ownership.json) classifies each table by which of these owns its rows, and
`DECISIONS` guardrail 3 forbids the shortcut of hanging a `country_id` on everything;
`TableOwnershipTest::test_no_migration_adds_a_blanket_country_id_and_no_entry_names_one` is the check.

## The nine

| # | Concept | What it is | Where it lives today | The rule that reads it |
|---|---|---|---|---|
| 1 | **Country** | A sovereign market the platform may trade in | `address_regions.country_code` is the only country master in the schema; the six markets themselves are `config/gcc.php` `gcc.storefronts.countries`. There is deliberately **no `countries` table** (`ARCHITECTURE_AS_BUILT.md` lists it as not built) | `App\Services\Storefront\StorefrontResolver` |
| 2 | **Storefront** | The shop a visitor is being served | **Keyed by its entry in `gcc.storefronts.countries`**, not by a row: there is no `storefronts` table either. The key of each of the six is the ISO code of its country; a second shop in a country has a key of its own and names the country it stands in. A row that belongs to one storefront carries that key in `storefront_country` (or `market`), and a row with none is the default storefront's | `App\Services\Storefront\StorefrontMarketRows`, `App\Services\Storefront\StorefrontContext`, `App\Services\Storefront\StorefrontCountry` |
| 3 | **Legal Entity** | The company that sells, invoices and is taxed | `legal_entities` (`2026_11_27_100000_create_legal_entities_table.php`), one row per country | `App\Services\Storefront\LegalEntityRegistry` |
| 4 | **Seller / Vendor** | A party that sells through the platform | `sellers` | the marketplace's own relations; **never a country** |
| 5 | **Shop** | A seller's storefront-facing presence | `shops` — a separate table from `sellers`, which is why the two are two concepts | the marketplace's own relations; **never a country** |
| 6 | **Warehouse / Inventory Location** | A place stock physically is | TWO tables, because there are two notions: `warehouses` (the marketplace's own) and `inventory_locations` (the integration's shelves, carrying `storefront_country` and `legal_entity_id` since `2026_12_27_100000_add_market_and_company_to_inventory_locations`) | `App\Services\SalesChannels\Inventory\InventoryLocationMarket`; `App\Services\Marketplace\WarehouseMarkets` derives a `warehouses` row's market from what is on it |
| 7 | **Fulfillment Provider Account** | One carrier contract | `integration_settings`, unique on (provider, country) — so one carrier code holds one account per country | `App\Services\Fulfillment\ProviderStorefrontCountry` and `ShipmentAccounts`, which says whose account a shipment travels under |
| 8 | **Sales Channel Account** | One marketplace seller account | `sales_channel_accounts`, carrying its own `storefront_country` | `App\Services\SalesChannels\Support\ChannelAccountCountry` |
| 9 | **Customer Identity** | One person, across all six markets | `users` — and the wallet and loyalty balances are COLUMNS of that row, which is why the customer row is the balance record and GCC-13 keeps it single across markets | `App\Services\Identity\CustomerPhone` and `CustomerEmail` canonicalise it; the number is also stored in one spelling, `users.canonical_phone` |

## The ban

**`shop_id` and `seller_id` are never a storefront or a country key.** They answer *who sells this*, and a
seller sells in one country today only because the platform has one; reading a country out of either would make
the country a property of the vendor and break the first time a vendor sells in two.

Banned in words by `DECISIONS.md` and checked by
`tests/Unit/Architecture/NoCountryFromSellerOrShopTest.php`, which scans app, Modules and routes in four shapes
of the mistake and is itself proved discriminating in both directions.

## How Country and Storefront are kept apart

**A storefront has an identity of its own, and it is not a row.** Each entry of `gcc.storefronts.countries` is a
storefront, and the entry may name the `country` it stands in. For the six the key IS the ISO code of the country, so
nothing stored had to move. A second shop in a country takes a code ISO 3166 leaves to its users (`XA` to `XZ`), which
fits every column that holds the key. `StorefrontContext` carries both, as `storefront` and as `country`, and
`StorefrontCountry` is the one place that reads a country out of a key.

**The COUNTRY decides** what is kept once for it: the address lists, the border question, the selling company, the tax
setup, the gateways of a market, phone and postal rules, the region of the search tags, an employee's countries, the
wallet and the points. **The STOREFRONT decides** the catalogue, prices, stock, theme, carts, cache, domain, path, the
key a row is stored under and the `X-Storefront` header.
`tests/Unit/Architecture/EveryReaderOfTheStorefrontKeySaysWhichOfTheTwoItMeansTest.php` lists every reader of the key
under one of the two with the reason, and a reader on neither list is red.

A `storefronts` table is still not built. What would call for one is a fact about a shop that an operator, and not a
deploy, has to change.
