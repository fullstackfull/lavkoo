# Address: what the customer writes, and whether a parcel can go there

Part "Address" of [PROGRAM.md](PROGRAM.md). Branch `claude/geo-address` here, in the customer app and in the app of sellers and staff. Every ability is off in every shop.

## How far it is

| Piece | State |
|---|---|
| `GET api/v1/address/countries`, `form`, `places`, `places/{id}`, `POST missing-places`; the website has the same under `/address` | built, tested |
| `regions` and `cities` for the apps that are out | stood before, answer as before |
| The form by levels wherever `_unified-address-fields` stands: account, checkout of guest and customer, order of the panel, till, warehouse | built, tried in a browser |
| The same form in the two apps, behind `GCC_UNIFIED_ADDRESS` | built, in the requests of the two apps, which are not joined |
| A place of the directory in an address, a warehouse and the copy an order keeps | built, tested |
| Four answers about coverage, asked before money is taken and again before a parcel leaves | built, tested with invented carriers; no carrier was called |
| A route to a country that is not a market | built, tested; opens nothing by itself |
| The price of the shipping follows the address | built, tested |
| Size of a parcel against the limits of a service | not built: products hold no dimensions |

## The four switches

Panel, page of the address system. Enum `App\Enums\Address\AddressAbility`, read through `AddressAbilities::isOn()`.

| Switch | What it turns on |
|---|---|
| `PlacesForm` | the questions above and the form by levels. It works only while `unified_address_mode` is `soft` or `strict` |
| `DeliveryOutsideMarkets` | a route to a country the shop does not sell in, and the price that follows the address |
| `MissingPlaces` | a customer may say that a place is missing. Only the name, the country and the place above it are kept, and nobody's data |
| `CoverageInFourAnswers` | `PlaceService` decides instead of the old yes and no |

`unified_address_mode` can only be set to `soft` or `strict` where the standing lists hold an active city. A shop that has the directory alone must keep one list for now.

## Three kinds of number, which are never mixed

| Number | What it is | Where it is kept |
|---|---|---|
| `address_regions.id`, `address_cities.id` | the lists that stood before | `region_id`, `city_id` |
| `geo_places.id`, from 2,000,000,001 on | the directory | `geo_place_id`, on `shipping_addresses` and `warehouses` |
| the number in a form | `place_id`: the city as it is; a region + 1,000,000,000; a place of the directory as it is | it is turned into one of the two above |

`region_id` and `city_id` hold numbers of the standing lists everywhere: in a row, in an answer and in what a form sends. A place of the directory is told by `place_id` alone, with the other two empty, and one that is sent in `city_id` is refused. All doors send `place_id`: the website, the panel, the till, the warehouse and both apps.

Whoever reads `city_id` for a carrier never meets a place of the directory there. Such a place reaches a carrier only through `geo_legacy_places`, by itself or by what stands above it; without that link the answer is "needs a link", and nothing is charged.

## Which list answers

A country stays with the standing lists while they hold an active region of it. Otherwise the directory answers, where a release of it is published. A country is therefore moved by putting its standing regions away in the panel; addresses that were written before still open by their number, and it is moved back the same way.

A form asks in at most two steps: the first division of the country, and the place. What lies between them (a markaz, a subdistrict) is told beside the name, so that two places of one name can be told apart. A country without divisions has one step.

## What a form says when there is nothing to show

`no_such_level` (this country has no such level), `not_loaded` (the lists do not hold it yet: free text), `not_found` (nothing by that name: "my area is missing"), and a network that was cut, which offers to ask again and is never shown as an empty list.

## Measured

120,331 invented places in the directory's own tables (30 governorates, 300 centres, 120,000 towns, 721,033 words), on the machine of the session with nothing else running. Cold is the middle of five with every cache emptied; warm is the next question.

| Question | SQLite cold / warm | MariaDB 10.11 cold / warm | Answer |
|---|---|---|---|
| the form of a country | 5 / 3 ms | 11 / 5 ms | 0.4 KB |
| the governorates | 7 / 3 ms | 12 / 4 ms | 7.9 KB |
| first 30 towns of a governorate | 26 / 4 ms | 212 / 6 ms | 12.7 KB |
| a word, in a governorate | 13 / 12 ms | 36 / 31 ms | 12.9 KB |
| a word, in the whole country | 21 / 17 ms | 46 / 40 ms | 13.0 KB |
| an Arabic word, in the whole country | 18 / 17 ms | 45 / 40 ms | 13.0 KB |
| a word nobody is called | 6 / 5 ms | 12 / 7 ms | 0.1 KB |
| one place by its number | 6 / 5 ms | 12 / 9 ms | 0.4 KB |

- Between 16 and 36 questions to the database, settings included, and as many for thirty places as for one: a test holds that. It was 172 to 188 before.
- At most 0.3 MB of memory for an answer.
- A governorate of 4,000 towns, walked through in 40 pages: 1.1 s and 4.7 s, every town once.
- Not measured: MySQL itself, a weak phone, a slow network in the field.

## Decisions

- Where the lists of carriers by scope are switched off, the links that stand go on answering. Otherwise a checkout would stop on the day the base is joined.
- Coverage is judged for local lines too. Own delivery and digital goods ask no carrier.
- A country that is no market is priced in the currency of the market the goods are sold in. Seller's country, currency of the order and account of payment stay.
- Where the price of the shipping changed with the address, the website shows the new one before paying, and the API refuses once with `shipping_price_is_another_one_for_this_address`.
- A return, a pick-up and a replacement use the copy the order keeps. A warehouse may stay without a place.
- The district stays free text. National Address and postcode are checked for their form only, and no form says that an address was verified.

## Lines proposed for the lists kept by hand

They are not written by this part. Until whoever owns them has read them, these guards stay red.

| List | Line |
|---|---|
| `SaudiLiteralsAllowListTest` | `'config/address_forms.php' => ['SA' => ['count' => 1, 'category' => self::MARKET_LIST, 'owner' => 'config/address_forms.php', 'why' => 'one row of the countries whose form has fields of its own']]` |
| `EveryReaderOfTheStorefrontKey…Test`, the country | `'app/Services/Geography/Address/DeliveryCountries.php' => 'where the shop of a country may deliver to is asked of the country it stands in'` |
| the same, no longer readers | take out `ProductDestinationPermissionController.php` and `CrossBorderPolicy.php`: they ask `DestinationsOutsideMarkets` now |
| `ACountryIsOfferedOnlyWhereTheShopSellsInSeveralTest` | take out `ProductDestinationPermissionController.php` |
| `docs/gcc/table-ownership.json` | `"address_place_proposals": {"scope": "derived", "by": "country_code", "why": "A place a customer missed: its name, its country and what stands above it, and nothing of who wrote it."}` |
| `ShippingRefusalTextTest` | `HOW_MANY_REASONS` from 13 to 16: three answers about a place were added |
| `ThePanelLeadsAShopToNoPageOfAnotherCountryTest` | `assertCount(5, $itsPages)` to 6: the page of the four switches stands with the others. With 6 the whole test passes |
| `CustomerTablesAreNotRewrittenTest`, `NAMES_A_CUSTOMER_TABLE` | `'database/migrations/2027_09_03_100200_keep_the_place_of_the_directory_in_an_address.php (shipping_addresses)'`: one nullable number, `geo_place_id` |
| `SaudiRouteSurfaceTest` | the thirteen routes of `address/*`, `api/v1/address/*` and `admin/address-system/*` that the switches stand before |
| `lavkooapp`, `test/storefront_cache_inventory_test.dart` | `controllers`: `lib/features/address/controllers/address_places_controller.dart`; `keys`: the same file with `::AppConstants.addressDraft` |
| `lavkooapp`, `test/customer_v1_answer_shapes_test.dart`, "the address book" | `noRowOfThatKind`: `place_id`, answered only while `PlacesForm` is on |
| `lavkooappseller`, `test/seller_v3_answer_shapes_test.dart`, "the address an order was delivered to" | `noRowOfThatKind`: `city_id`, `district`, `geo_place_id`, `national_address`, `region_id`, kept in an order only where the address system is on |

## Next

- Links from `geo_places` to carriers, which belong to "Matching", and then `DeliveryCoverage::ofAPlaceOfTheDirectory` asks by them.
- Tried on a phone: nothing yet. Pictures are from Chromium and from Flutter's tests.

## First step for whoever goes on

Run `vendor/bin/phpunit tests/Feature/Geography/Address`, then read `PlacesOfAnAddressForm`, `PlaceOfAnAddress` and `DeliveryCoverage` in `app/Services/Geography/Address`.
