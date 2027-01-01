# Lines the part "Directory" proposes for lists kept by hand

These guards stay red until somebody who keeps these lists writes the lines. None is written by the part itself. They were tried together on this branch: with them the findings of this part are gone, and those of other parts stay.

## `docs/gcc/table-ownership.json`, at the end of `tables`

```json
        "geo_sources": {
            "scope": "global",
            "why": "Where the places of the directory come from, with licence and attribution. One list for the whole shop; a source belongs to no market."
        },
        "geo_releases": {
            "scope": "global",
            "why": "A release of reference data, its version and its fingerprint. It opens no market, and one release serves all of them."
        },
        "geo_release_countries": {
            "scope": "global",
            "why": "What one release did in one country of the world. `country_code` is the country whose places they are, which is not a market of the shop."
        },
        "geo_release_problems": {
            "scope": "global",
            "why": "The rows of a release that were set apart and why, for the person who imports. Reference data of the whole shop."
        },
        "geo_staged_places": {
            "scope": "global",
            "why": "The rows of a release before they are published. Reference data of the whole shop, emptied when the country is published."
        },
        "geo_places": {
            "scope": "global",
            "why": "One tree of the places of the world for the whole shop. `country_code` says where a place is and not who owns the row: most of these countries are no market."
        },
        "geo_place_names": {
            "scope": "global",
            "why": "The names of the places by language. They belong to the place and to no market."
        },
        "geo_place_keys": {
            "scope": "global",
            "why": "What a name is found by. Written anew from the names of the place."
        },
        "geo_place_refs": {
            "scope": "global",
            "why": "The number a source gives a place, as text beside ours. One list for the whole shop."
        },
        "geo_postcodes": {
            "scope": "global",
            "why": "The postcodes of the countries of the world, as a source gives them. One list for the whole shop."
        },
        "geo_place_postcodes": {
            "scope": "global",
            "why": "Which postcodes a place has. It belongs to the place and to no market."
        },
        "geo_countries": {
            "scope": "global",
            "why": "Which release the directory of one country of the world stands on. A country here is neither a market nor a destination."
        },
        "geo_country_levels": {
            "scope": "global",
            "why": "How many places of each level a country has, counted for the panel. Figures of the one directory."
        },
        "geo_country_templates": {
            "scope": "global",
            "why": "What a country calls its levels and which fields its address has, where a person wrote it in the panel. One form for the whole shop."
        },
        "geo_place_changes": {
            "scope": "global",
            "why": "Who changed a place, how and why. The history of the one directory."
        },
        "geo_legacy_places": {
            "scope": "global",
            "why": "Leads a region or a city of the standing lists to its place in the directory. Numbers of the one directory and of the one old list; no market has links of its own."
        },
        "geo_numbers": {
            "scope": "global",
            "why": "The next number the directory gives out. One row for places and one for postcodes."
        },
        "geo_works": {
            "scope": "global",
            "why": "What the panel asked of the directory and how far it is: an import, an update, a restore. Work on the one directory of the whole shop."
        }
```

## `PersonalColumns::STAYS`, under `'about goods, places or prices'`

```php
            // The directory of places: public points and the history of the directory, no person's.
            'geo_places.latitude', 'geo_places.longitude', 'geo_places.status_reason', 'geo_place_changes.before', 'geo_place_changes.after', 'geo_place_changes.reason', 'geo_sources.terms_note',
```

`geo_place_changes` and `geo_sources` hold what an employee wrote about a place or a licence. Should the reviewer see it otherwise, `reason` belongs under the owner's own notes.

## `EveryReaderOfTheStorefrontKeySaysWhichOfTheTwoItMeansTest::COUNTRY`

```php
        'app/Services/Geography/Coverage/Coverage.php' => 'the countries the shop sells in come first in a list of countries',
```

## `MigrationRegisterIsCompleteTest::NOT_A_COLUMN`

```php
        'primary' => 'a key of several columns; those are added by calls of their own',
```

## `scripts/ci/leak-guard-allow.json`, in `allow`

Sixteen false alarms in the commit `aff904c648`: the rows are gone from the tree, and history is not rewritten.

```json
        {
            "rule": "saudi-mobile-number",
            "path": "tests/Fixtures/geography/geonames/allCountries.txt",
            "line": 324,
            "reason": "The code of a division of Kuwait and the number of the row beside it, in the public place list of GeoNames that was a sample of the first commit of this branch. A later commit takes these rows out. It is nobody's number."
        },
        {
            "rule": "saudi-mobile-number",
            "path": "tests/Fixtures/geography/geonames/allCountries.txt",
            "line": 325,
            "reason": "The code of a division of Kuwait and the number of the row beside it, in the public place list of GeoNames that was a sample of the first commit of this branch. A later commit takes these rows out. It is nobody's number."
        },
        {
            "rule": "saudi-mobile-number",
            "path": "tests/Fixtures/geography/geonames/allCountries.txt",
            "line": 326,
            "reason": "The code of a division of Kuwait and the number of the row beside it, in the public place list of GeoNames that was a sample of the first commit of this branch. A later commit takes these rows out. It is nobody's number."
        },
        {
            "rule": "saudi-mobile-number",
            "path": "tests/Fixtures/geography/geonames/allCountries.txt",
            "line": 327,
            "reason": "The code of a division of Kuwait and the number of the row beside it, in the public place list of GeoNames that was a sample of the first commit of this branch. A later commit takes these rows out. It is nobody's number."
        },
        {
            "rule": "saudi-mobile-number",
            "path": "tests/Fixtures/geography/geonames/allCountries.txt",
            "line": 328,
            "reason": "The code of a division of Kuwait and the number of the row beside it, in the public place list of GeoNames that was a sample of the first commit of this branch. A later commit takes these rows out. It is nobody's number."
        },
        {
            "rule": "saudi-mobile-number",
            "path": "tests/Fixtures/geography/geonames/allCountries.txt",
            "line": 329,
            "reason": "The code of a division of Kuwait and the number of the row beside it, in the public place list of GeoNames that was a sample of the first commit of this branch. A later commit takes these rows out. It is nobody's number."
        },
        {
            "rule": "saudi-mobile-number",
            "path": "tests/Fixtures/geography/geonames/allCountries.txt",
            "line": 330,
            "reason": "The code of a division of Kuwait and the number of the row beside it, in the public place list of GeoNames that was a sample of the first commit of this branch. A later commit takes these rows out. It is nobody's number."
        },
        {
            "rule": "saudi-mobile-number",
            "path": "tests/Fixtures/geography/geonames/allCountries.txt",
            "line": 331,
            "reason": "The code of a division of Kuwait and the number of the row beside it, in the public place list of GeoNames that was a sample of the first commit of this branch. A later commit takes these rows out. It is nobody's number."
        },
        {
            "rule": "saudi-mobile-number",
            "path": "tests/Fixtures/geography/geonames/allCountries.txt",
            "line": 368,
            "reason": "The code of a division of Kuwait and the number of the row beside it, in the public place list of GeoNames that was a sample of the first commit of this branch. A later commit takes these rows out. It is nobody's number."
        },
        {
            "rule": "saudi-mobile-number",
            "path": "tests/Fixtures/geography/geonames/allCountries.txt",
            "line": 369,
            "reason": "The code of a division of Kuwait and the number of the row beside it, in the public place list of GeoNames that was a sample of the first commit of this branch. A later commit takes these rows out. It is nobody's number."
        },
        {
            "rule": "saudi-mobile-number",
            "path": "tests/Fixtures/geography/geonames/allCountries.txt",
            "line": 370,
            "reason": "The code of a division of Kuwait and the number of the row beside it, in the public place list of GeoNames that was a sample of the first commit of this branch. A later commit takes these rows out. It is nobody's number."
        },
        {
            "rule": "saudi-mobile-number",
            "path": "tests/Fixtures/geography/geonames/allCountries.txt",
            "line": 371,
            "reason": "The code of a division of Kuwait and the number of the row beside it, in the public place list of GeoNames that was a sample of the first commit of this branch. A later commit takes these rows out. It is nobody's number."
        },
        {
            "rule": "saudi-mobile-number",
            "path": "tests/Fixtures/geography/geonames/allCountries.txt",
            "line": 372,
            "reason": "The code of a division of Kuwait and the number of the row beside it, in the public place list of GeoNames that was a sample of the first commit of this branch. A later commit takes these rows out. It is nobody's number."
        },
        {
            "rule": "saudi-mobile-number",
            "path": "tests/Fixtures/geography/geonames/allCountries.txt",
            "line": 373,
            "reason": "The code of a division of Kuwait and the number of the row beside it, in the public place list of GeoNames that was a sample of the first commit of this branch. A later commit takes these rows out. It is nobody's number."
        },
        {
            "rule": "saudi-mobile-number",
            "path": "tests/Fixtures/geography/geonames/allCountries.txt",
            "line": 374,
            "reason": "The code of a division of Kuwait and the number of the row beside it, in the public place list of GeoNames that was a sample of the first commit of this branch. A later commit takes these rows out. It is nobody's number."
        },
        {
            "rule": "saudi-mobile-number",
            "path": "tests/Fixtures/geography/geonames/allCountries.txt",
            "line": 375,
            "reason": "The code of a division of Kuwait and the number of the row beside it, in the public place list of GeoNames that was a sample of the first commit of this branch. A later commit takes these rows out. It is nobody's number."
        }
```
