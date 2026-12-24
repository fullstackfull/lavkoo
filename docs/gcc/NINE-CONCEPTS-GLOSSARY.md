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
| 2 | **Storefront** | The shop a visitor is being served | **Keyed by the ISO country code**, not by a row: there is no `storefronts` table either. A row that belongs to one storefront carries `storefront_country` (or `market`), and a row with none is the default storefront's | `App\Services\Storefront\StorefrontMarketRows`, `App\Services\Storefront\StorefrontContext` |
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

## What is NOT settled here

**Storefront has no identity of its own.** The storefront key is the ISO country code, so Country and Storefront
are one row's worth of information in practice even though they are two concepts in the design. That is A1-09's
open owner decision (a `storefronts` table, or the code staying the key), and it is recorded as MISSING on the
card rather than papered over here. Everything above is written so that giving Storefront its own identity is a
change to row 2 and to `StorefrontMarketRows`, and not to the other eight rows.
