# Matching: the places of the carriers

Part "Matching" of `docs/commerce/PROGRAM.md`, branch `claude/geo-matching`. Everything is behind the switch `carrier_places_status` (Features, group connections), off in every shop. Switched off there is no menu entry, no page (404), no reading, no row, and a parcel is prepared as it was.

## What is done

| Piece | Where |
|---|---|
| Storage: a scope is a carrier, an account, its environment, the country of delivery, and a service or an origin where lists differ. A row of `scope_id` 0 is of the list that stood before, and keeps its meaning. | `2027_09_02_100000_keep_what_a_carrier_lists.php` |
| Reading page by page, set aside first, and written into the list in use only when it is proven whole | `CarrierListReader`, `ReadThePlacesOfACarrier`, `geography:carrier-places` |
| Linking by itself from the top level down; each link keeps its rule, evidence and version | `AutomaticLinks`, `LinkEvidence`, `ParentsOfAList` |
| Links that stand are checked at every whole reading, and held with the reason when what they point at changed | `LinkChecks` |
| One question per place and scope, only for places that are needed, with the orders waiting | `PlaceQuestions`, `WaitingOrders` |
| Decisions: approve, refuse, replace, not served, other name, undo; a page that is behind is refused | `PlaceDecisions` |
| The answer for a parcel: local, no network, four answers | `PlacesForCarriers` (`ResolvesPlacesForCarriers`) |
| A list that comes as a file: uploaded, its columns named by a person, then read like any other | `PlacesOfAFile`, `FilesOfCarriers`, `CarrierPlacesFileController`, `2027_09_02_100100_take_a_carriers_list_from_a_file.php` |
| Between two readings the needed places are looked at every hour, without asking a carrier | `CarrierPlacesWork::lookAgain` |
| The centre | `CarrierPlacesController`, `admin-views/fulfillment/places` |

All of `app/Services/Geography/Matching` is tested in `tests/Feature/Geography/Matching`.

## Two examples

**By itself.** The carrier lists `5 · جدة · Jeddah` under its region `2 · منطقة مكة المكرمة`. The region is linked first. In the whole list there is one Jeddah and its parent is that region, so our Jeddah is linked by `one_exact_name`. A later parcel gets `city_code` 5. Nobody was asked.

**By a person.** The carrier lists Riyadh twice, as `36189` and `230194`, both under the region of Riyadh. Nothing tells which is right, so nothing is linked. One question stands for Riyadh in this scope, with the number of orders that wait. A person approves `36189`; every later order in this scope uses it, and every later reading leaves it alone. Another account, environment or carrier is asked its own question.

## How a carrier gives its list

1. Write a class that implements `ListsPlacesOfACarrier` and tag it `geography.carriers`. It answers one page at a time and never decides whether the list is whole.
2. Say `proves_the_end` only where the carrier itself shows that nothing follows: an answer of 200, `returnAll=true` or a round number is no proof.
3. A carrier that gives no id leaves it empty. It is then linked by name and state, and is sent what it wrote.
4. Run the failure cases of `AListIsReadHonestlyTest` against it: ten rows whatever is asked, a page that comes twice, a total that changes, a cut answer.

## Decisions taken here, all of them reversible

- A new scope has the list key `scope:<id>`. Torod's scope reads the list that already stood, so the old matching page and the centre show the same links.
- Links stand on the numbers of `address_cities` (a region as `PlacesToLink::numberOfRegion()` gives it), as saved addresses and orders do. `geo_places.id` is another kind of number: read as one of ours it would name some other city. So the centre asks `PlacesOfTheAddressBook` and never what answers `FindsPlaces`, and `ResolvesPlacesForCarriers::resolve()` takes a `city_id` only. Linking places that are only in the directory needs a column of their own beside the links, not the same one.
- Accounts are read by `CarrierAccounts`: a row of `integration_settings`, or the `account_book` a carrier names in `config/fulfillment.php`. A number means an account only together with its carrier.
- The tabs "directory" and "import and coverage" appear when the routes `admin.geography.directory.index` and `admin.geography.import.index` exist.
- A list that shrank to less than half is not believed.
- A decision sends nothing: a held parcel goes on by `fulfillment:recover`, which stands already, with its own checks.
- An employee who is restricted to some countries sees and decides for the scopes of those countries; another country's is answered 404 (`StaffIntegrationRoutes`, `PlacesCentre`). This holds on a platform-wide account as well, because a scope names one country and a decision cannot leave it.

## A list that comes as a file

Offered for a connected account whose carrier has no adapter tagged `geography.carriers` and needs a linked place (`config/address_coverage.php`). The file is taken by the shelf of the directory (`Geography/Uploads`), so its size, kind and unpacking are limited there and no formula is run.

- It is whole only when a person says so, or when the number of cities the company states is reached. A number that is not reached links nothing, whatever is ticked. A file cut exactly at the end of a line looks whole: only the stated number shows it.
- Rows of another country are left out. A country that is not written in two letters, or a level nobody knows, fails the whole file with that reason.
- A parcel is sent the words of the file under the file's own heads (`City Code: RUH`).
- A file is read once. A newer one replaces it; what is no longer in it is marked, and its links are held.

## OTO

`OtoPlaces` is read like every other list, by account and environment. A city has no number at OTO: it is linked by its name and its state, and answered in the three words OTO sent (`country`, `state`, `city`). Passed on the simulator, never seen at OTO.

A parcel of OTO does not use these links yet: `OtoPlaces::linked()` reads `place_id` from the address of the order, and nothing writes it there. It has to read `city_id`. Until then OTO goes on by the same words, as it was built.

## What is not done

- No carrier of today needs the upload: Torod and OTO give a list, M5AZN takes names. It was tried with an invented carrier, never with a real company's file.
- An adapter for LogesTechs. Its known failures are played by `ScriptedCarrier`; nothing calls it.
- Nothing was verified at a provider. No live account was called.
- `ShippingEligibility::cityIsServed` still answers "served" for what is not known. It belongs to the part "Address".

## Lines proposed for lists that are kept by hand

These guards are red on this branch until their owner adds the lines:

| List | Line |
|---|---|
| `docs/gcc/table-ownership.json` | `carrier_place_scopes`: `provider_account`, by `account_id`. `carrier_place_arrivals`: `derived`, by `run_id`. `carrier_place_questions` and `carrier_place_names`: `provider_account`, by `scope_id` |
| `PersonalColumns::STAYS` | `carrier_place_questions.reason`, `provider_city_mappings.held_reason`: codes of ours, no person's words |
| `EveryReaderOfTheStorefrontKeySaysWhichOfTheTwoItMeansTest::COUNTRY` | `CarrierScopes.php`, `PlacesCentre.php`: a list is a country's, whichever shop of it sells |
| `EveryColumnAddedToOurOwnTablesRollsBackTest::REACHES_OUR_OWN_TABLES` | `2027_09_02_100000_keep_what_a_carrier_lists.php` |
| `StaffOrderInventory`; its row in `GCC-14C-STAFF-COUNTRY-SCOPES.md`; the count of controllers in `StaffSliceSixScreensTest` | `CarrierPlacesController`: lists the parcels waiting for a place, narrowed to the employee's orders; two controllers more in `StaffIntegrationRoutes` |
| `StaffJobInventory` | `ReadThePlacesOfACarrier`: one record, one scope; `geography:carrier-places` in the schedule, 68 entries |
| `EveryScheduledCommandDeclaresItsMarketTest`, `EveryScheduledTaskDeclaresItsMarketTest` (64 and 70 entries), `TheClockRunsEachTaskAtItsHourTest` (`*/5 * * * *`) | `geography:carrier-places`: every market, each scope by its own account and country |
| `EveryQueuedClassDeclaresItsMarketTest` | `ReadThePlacesOfACarrier`: the country of its scope |
| `NoWordIsAskedForInASpellingNoTranslatorWroteTest::CALLS_WHOSE_KEY_IS_BUILT_AT_RUNTIME` | 1406 in place of 1387: 19 keys made of our own codes, each proven to have its words by `EveryCodeHasItsWordsTest` |
| `.github/workflows/ci.yml` and `scripts/ci/gate-chunks.txt` | `tests/Feature/Geography`, beside `tests/Feature/Address`, in the strict job as well |

## First step for whoever goes on

Run `tests/Feature/Geography/Matching`, then read `CarrierPlacesWork::goOn()`: it is the whole way of a scope in one method. Not begun: an adapter for LogesTechs, and an agreement with "Directory" and "Address" on places that stand only in `geo_places`.
