# Matching: the places of the carriers

Part "Matching" of `docs/commerce/PROGRAM.md`, branch `claude/geo-matching`. Everything is behind the switch `carrier_places_status`, off in every shop.

## What is done

- **Storage** (`2027_09_02_100000`): a scope is a carrier, an account, its environment, the country of delivery, and a service or an origin where lists differ. `provider_cities`, `provider_city_mappings` and `provider_city_sync_runs` are widened; a row of `scope_id` 0 is of the list that stood before.
- **Reading** (`CarrierListReader`): page by page, aside, and written into the list in use only when it is whole.
- **Linking** (`AutomaticLinks`), **checks of standing links** (`LinkChecks`), **questions** (`PlaceQuestions`), **decisions** (`PlaceDecisions`), **the answer for a parcel** (`PlacesForCarriers`).

## What is next

The tests of linking and decisions, the centre in the panel, the words in every language, MariaDB, pictures.

## First step for whoever goes on

Run `tests/Feature/Geography/Matching`, then read `CarrierPlacesWork::goOn()`: it is the whole way of a scope in one method.
