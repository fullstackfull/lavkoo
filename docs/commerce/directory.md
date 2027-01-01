# The directory of places

Part "Directory" of [PROGRAM.md](PROGRAM.md), branch `claude/geo-directory`.

## How far it is

| Piece | State |
|---|---|
| Tables of places, names, keys, outside numbers, postcodes, releases | built |
| `FindsPlaces` and `DescribesCountries` with an invented world for tests (`Tests\Support\InventsAWorld`) | built |
| Import of GeoNames, package, commands | next |
| Panel: directory of the world, import and coverage | after it |
| Faults of `AddressImporter`, `AddressCatalog`, `CityAliasNamespace` | after it |

First step for whoever goes on: `app/Services/Geography/Directory`, then this page.

## Decision: the old numbers stay, and the two lists are not mixed

`address_regions.id` and `address_cities.id` are written in saved addresses, in the copy an order keeps, and in the links of carriers. They are neither renumbered nor moved.

- A place of the new directory has a number of its own in `geo_places.id`. It is given out by `geo_numbers`, once, and never again, also when the place is merged or put away.
- The two kinds of number are never compared: a `city_id` stays a number of `address_cities`, and a place is kept in a column of its own, `place_id`, by whoever adds one.
- `geo_legacy_places` (`kind` `region` or `city`, `legacy_id`, `place_id`, `found_by`, `decided_by`) leads from an old row to its place. A row is there only where the link is certain or a person made it. No row means "not known", and the old address keeps working by its old number.
- The old Saudi rows came from files of SPL. They are linked to, and never copied into the new directory: no name, code or coordinate of theirs feeds it.
- Going back is dropping the `geo_` tables. Nothing old has changed.

## What another part may rely on

- `FindsPlaces::search`, `children`, `find`. The country is always named. `next` of a page is handed back unread. A search without `levels` gives what a customer may choose; a division (governorate, markaz) is found only where its level is named in `levels`, or through `children`.
- `Place::$status` is `active`, `historic`, `merged` or `held`. `find` opens all of them; `mergedIntoId` is the place that stands for a merged one. Only an active one has `isSelectable`.
- `Place::$names` has the original name under `''` and the others by language.
- `DescribesCountries::form($country)`: levels with `state` `listed`, `not_here` or `none`, and the fields of an address. `countries()` says what is in the directory, never what is a market or a destination.
- A place may hang right under the country, and a district under a division, where the source knows no more. Nobody may take for granted that a level is there.
- `PlaceText::key` is for finding. Equal keys do not prove that two places are one.

## Levels

`country`, `admin1` to `admin5`, `area` (a division whose rank the source does not say), `locality` (city, town, village), `district` (part of a populated place), `block`. What a country calls them is in its template: `database/data/geography/templates.json`, or what the shop wrote in the panel.
