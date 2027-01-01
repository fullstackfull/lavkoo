# The directory of places

Part "Directory" of [PROGRAM.md](PROGRAM.md), branch `claude/geo-directory`.

## How far it is

| Piece | State |
|---|---|
| Tables, permanent numbers, names with search keys, outside numbers, postcodes, statuses, merge with a forward | built |
| `FindsPlaces` and `DescribesCountries`, with an invented world for tests (`Tests\Support\InventsAWorld`) | built |
| Package of GeoNames, its import, resume, compare and restore, for one country and for the world | built, and run with the whole world on a local MariaDB |
| Panel: directory of the world, import and coverage, a file of one's own | built, off in every shop (`geography_directory_status`) |
| Look for a newer release once a month | built, off (`geography_monthly_refresh`) |
| Old regions and cities lead to places | built, by command; for the countries the old lists hold, the address form and the carriers still read those |
| Faults of `AddressImporter`, `AddressCatalog`, `CityAliasNamespace` | repaired |
| Overture Divisions | not brought in: its licence waits for the owner (below) |
| On a live shop | not switched on in production; no migration has run there |

**First step for whoever goes on:** nobody gets `FindsPlaces` from the container by itself: each asker says which list it means. The address form (`PlacesOfAnAddressForm`) asks the standing lists for the countries those hold and this directory for the others; the centre of the carriers asks the lists its links rest on. To move a country that the standing lists hold, run `geography:link-old` for it, let a person decide what waits, and give the two old columns from `StandingLists::numbersOf()`.

Lines this part proposes for lists kept by hand: [directory-proposed-lines.md](directory-proposed-lines.md).

## Commands

| Command | What it does |
|---|---|
| `geography:build` | fetches the files of GeoNames once and writes the package; `--update=EG` takes one country from its own small files, `--from=` a folder that has the files already, `--to=` where it is written |
| `geography:install {package}` | brings it in, country by country; the same call goes on after a cut; `--check` only says what would change, `--only=EG`, `--approve` for a country that waits because too much of it is missing |
| `geography:compare {older} {newer}` | what differs between two packages |
| `geography:restore {country}` | the release before |
| `geography:status` | coverage by country and level; `--count` counts anew, `--report=` writes it as a page |
| `geography:link-old` | leads old regions and cities to places; says what it would do, writes with `--apply`; `--city=` or `--region=` with `--place=` is a person's decision |
| `geography:go-on`, `geography:refresh` | the schedule's: work asked for in the panel, and the monthly look |

A web request never imports: the panel writes the wish into `geo_works`, and the schedule does it.

## The package

One ZIP: a manifest with version, sources, licences, attribution, counts and the SHA-256 of each file, and one file of places for each country. It holds no key, no person's data and no number of ours: each shop gives its own numbers, and the number of the source ties a place to them at the next release.

It is not in Git and is kept nowhere else yet. The one that was measured, `geonames-2026-12-31-s2` (175 MB), was on the machine of the session and goes with it. To make it again:

```
php artisan geography:build --to=/a/folder        # about 600 MB from download.geonames.org, 6 GB of free disk
php artisan geography:install /a/folder/<package>.zip
```

The other shops copy the same file and its `.sha256` and run the second line; they fetch nothing. Where the source cannot be reached, a package from another machine does the same. The files of GeoNames change daily, so a package made on another day has another version.

## Measured with the whole world

On a machine with 4 cores and MariaDB 10.11, memory limit of PHP 1 GB. Times are of an import that other work ran beside.

| Step | Time | Memory of PHP | Result |
|---|---|---|---|
| Package from the files | 197 s | 239 MB | 252 countries and territories, 175 MB |
| First import, killed during Indonesia and gone on with | 817 s | 296 MB | 5,779,481 places |
| The same package again | 739 s | 268 MB | nothing changed; 28 rows set apart the first time came in |
| A newer package | 960 s | 268 MB | 151,456 changed, 5,628,053 the same, none missing |
| Every country back to the release before | 1,154 s | 270 MB | 252 of 252; in eleven countries compared row by row nothing differs from that release |
| The newer package into an empty database, with the code as it is now | 1,405 s, beside two rounds of the tests | 304 MB | 5,779,509 places, nothing set apart |

- **Numbers stay.** 2,086,373 places were written down after the cut and the resume, by the number of the source and by ours. After the two later releases, and after going back from the last one, each of them still has its number; none is gone and none is doubled.
- **Size:** about 5.0 GB in the database, of it places 1.7 GB, keys 1.6 GB, outside numbers 0.8 GB, names 0.6 GB.
- **Counting the coverage** of all countries anew takes 134 s; an import counts each country as it is published.
- **Search with the network cut** (17 countries from Bahrain to China, 255 places taken by chance, limit 25): half of the answers within 7 ms, 95 of 100 within 30 ms, the slowest 75 ms. Each of the places taken is found by its own name; where a hundred others share the name, on a later page; and where its area is offered in its place, as that area.



## What the source gives, country by country

All 252 countries and territories by level, written from the clean install: [directory-coverage.md](directory-coverage.md).

Counted in the directory after the third release. "Known" is a count of somebody who decides it or records it, with its address in the panel; where there is none, the panel says so and shows no percentage.

| Country | First level, known | Second and third | Cities, towns, villages and districts with an Arabic name | What is missing at the source |
|---|---|---|---|---|
| SA | 13 of 13 | | 3,427 of 4,152 | 671 places hang right under the country |
| AE | 7 of 7 | | 1,886 of 2,107 | no postcodes: the country has none |
| KW | 6 of 6 | | 118 of 119 | blocks; an Arabic name for Mubarak al-Kabeer |
| QA | 8 of 8 | | 260 of 261 | an Arabic name for Al-Shahaniya |
| BH | 4 of 4 | | 119 of 119 | blocks |
| OM | 11 of 11 | | 5,358 of 5,545 | nearly all villages hang under the governorate, not the wilaya |
| EG | 27 of 27 | | 9,268 of 10,896 | 11,633 of 11,645 places hang under the governorate, not the markaz |
| SY | 14 of 14 | 61 of 62, 268 of 272 | 10,818 of 11,244 | 10,725 of 10,816 places hang under the governorate, not the nahiya |
| IQ | 19, no official count read | | 18,606 of 20,919 | |

Every active place has a point. Nothing is invented for what is missing: the form says that the data is not here, and a file of one's own fills it ("upload a file" in the panel). Of the 252 countries and territories, four have no inhabited place at the source: AN and CS exist no more, BV and HM are empty islands. 139 have postcodes.

"The file came in whole" and "the country is covered whole" are two columns of the page, and the second is said only against a known count.

## Decision: the old numbers stay, and the two lists are not mixed

`address_regions.id` and `address_cities.id` are written in saved addresses, in the copy an order keeps, and in the links of carriers. They are neither renumbered nor moved.

- A place of the new directory has a number of its own in `geo_places.id`. It is given out by `geo_numbers`, once, and never again, also when the place is merged or put away.
- The two kinds of number are never compared: a `city_id` stays a number of `address_cities`, and a place is kept in a column of its own, `place_id`, by whoever adds one.
- `geo_legacy_places` (`kind` `region` or `city`, `legacy_id`, `place_id`, `found_by`, `decided_by`) leads from an old row to its place. A row is there only where the link is certain or a person made it. No row means "not known", and the old address keeps working by its old number.
- The old Saudi rows came from files of SPL. They are linked to, and never copied into the new directory: no name, code or coordinate of theirs feeds it.
- `StandingLists` writes those links, by name within a country and, for a city, within its region: where one place answers to both names, or one place alone to either of them and its name has no word more. Of the lists of AE, BH, KW, OM and QA that stand in the repository 144 of 169 rows are linked so, and 25 wait for a person.
- Numbers of places begin at 2,000,000,001. The address form numbers the old regions from 1,000,000,000 on and cities from 1, so a number of one kind is never a number of the other, and all of them stay below what 32 bits hold.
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

## Decisions

- **A country is published whole, in one transaction.** A country that would lose more than 2% of its places, and more than 25, waits for a person. An empty or cut file changes nothing.
- **What a person wrote stays.** Each column a person changed is kept from the next release, and the release says what the source has now.
- **A place that a release no longer names is held, not removed**, and comes back with its number when the source names it again.
- **Ruins, abandoned and former places are `historic`**: found by who opens them, never offered to a customer.
- **Names under `ar` are in Arabic letters.** The source has Latin spellings filed under Arabic; they are kept for the search without a language.
- **A town is offered once.** Where the template lets a customer choose an area (Kuwait, the Emirates) and a town of its name lies at the same spot, the area is offered and is found by the names of both.
- **Same names are no fault.** Two villages of one name in one governorate are two places.
- **One file reader for the panel and the package.** An uploaded file goes through the same stage, check, comparison and release. It stays in the shop and goes into no package.
- **Overture Divisions is held.** Read on 2027-01-01 at docs.overturemaps.org/attribution and /guides/divisions: the theme is published under ODbL, which asks that a database made from it is passed on under the same terms. Its sources differ (OpenStreetMap and Microsoft ODbL; geoBoundaries, Esri and LINZ CC BY 4.0). A layer that seven shops copy and edit meets that duty, so the owner decides.
- **Syria's counts** are of OCHA's list COD-AB, whose licence is CC BY-IGO. Only the three counts are used.
