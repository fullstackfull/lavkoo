# Identities and creators: where the building stands

Branch `claude/creators`, on top of stage 1. Everything new ships off or empty. No commission, no money, nobody signs in as a creator before A5.
Order: A0 mends, A1 engine, A2 panel, A3 cards and pages, A4 API and app, A5 sign-in and abilities, A6 personal storefront, A7 links and credit, A8 commission, A9 advice, A10 the six shops.

| Step | State |
|---|---|
| A0 | done: a vendor takes only a known status; every shop has a slug of its own (index, doubled ones parted); a follower counts once; checkout names who sells; `GET /api/v1/seller?slug=` answers for approved sellers only; a changed shop slug leads to `/vendor-shop/` |
| A1 | done, all off: tables, 9 types, `app/Services/Profiles/*` (settings with limits and `explain()`, draft / signed preview / publish / plan / history / go back, names, addresses, writer with audit lines), `php artisan profiles:from-shops [--write]` |
| A2 | done: Marketing > "المشاهير والمتاجر" in the panel. On and off, types and their names, profiles of a person or a shop with words in every language of the shop and pictures, all settings with where each value comes from, preview, publish, plan, history, go back, lists of products and their order |
| A3 | done, all off: lists `/creators` `/influencers` `/experts` `/stores` `/ambassadors` `/partners` `/people`, a page `/{kind}/{slug}` whose head follows its own look, all 12 card designs, recommended goods, "chosen by" on a product, words for search engines, map of the shop (tested as written), code to scan, sections `identity_rail` and `identity_feature` in the theme studio, people in the search |
| A4, server | done, all off: "shown in the app" in the settings and on each profile; `identities` in `/api/v1/config` only while it is on; `GET /api/v1/profiles?kind=&q=&page=`, `/profiles/{slug}`, `/profiles/who-chose/{product}` (404 while off); the two sections travel in `/theme/home` with their people, and the stamp of the page moves with them. Code: `ProfilesInTheApp`, `RestAPI/v1/ProfileController` |
| A4, app | done on branch `claude/creators` of the customer app (`lib/features/identities`): both home sections, the list of a kind, the page with its goods, "chosen by" on the product, people in the search, share. It asks for nothing while `identities` is absent from the config. Not in it: following, links that open the app. Red there and left: `every_section_is_asked_for_again_test` (its recorded list has no row for the two sections); `test/fixtures/experience_contract.json` is still the copy from before them |

How the owner starts: panel page, "types" (turn one on), "new profile", publish it, then "settings" and turn the feature on for the website. The home sections are added in the theme studio.

Where to read: `app/Http/Controllers/Web/ProfileController.php`, `app/Services/Profiles/` (`ProfileDirectory`, `ProfileCard`, `ProfileProducts`, `ProfileSections`), `app/Http/Controllers/Admin/Profiles/`, `resources/themes/default/web-views/profiles/`, look in `resources/assets/lavkoo/areas/people.scss` (built with `bash scripts/build-look.sh people`), tests in `tests/Feature/Profiles`.
A draft is opened with `?profile_preview=` and `ProfileSheets::previewToken()`.

Left on purpose: a unique key on `shop_followers` (count the doubles per shop first); refusing `approved` for an account without a shop belongs to A5, where such accounts begin.

Known gaps: a profile is not yet narrowed to a market of its own (`storefront_entity_visibility`); settings per market have no page; what is said beside a product is in one language; the owner cannot add a type of his own; a film is a link; applications, invitations and media approval come with A5.

Red because of this branch, each a list a person keeps and none touched:
- `EveryReaderOfTheStorefrontKeySaysWhichOfTheTwoItMeansTest`: `ProfileName`, `ProfileSettingSheet`, `ProfileNames`, `ProfileSettings`, `ProfileSheets`; they mean the storefront, and `ProfileSheets` line 137 asks the country for its audit line.
- `EveryRequiredAuditLineNamesItsMarketTest`: `ProfileWriter` 1 line, `ProfileGoods` 2; a profile belongs to every market.
- `CiStrictModeSplitRunsEveryDirectoryTest`: `tests/Feature/Profiles` was added to the strict-mode job and is not in `ADDED_SINCE_THE_SPLIT`.
- `StorefrontThemeAppContractTest`: `identity_rail` and `identity_feature` are not in its list `OF_THE_THIRD_ENGINE`; no installed build names them, so none is sent them.
- `NoWordIsAskedForInASpellingNoTranslatorWroteTest`: two calls of `ProfileNames` build their key from the type.

Red from stage 1 and not touched: `TheRedesignLosesNoFunctionTest`, `TableOwnershipTest` (`closed_customer_accounts`), `EveryAddressThatWritesOnAGetIsNamedTest`, `EveryAmountIsWrittenByTheSharedMoneyWriterTest`, `EveryWriterOfAPaidOrDeliveredOrderIsKnownTest`, `NoJobRemovesAHistoricalRecordByItsAgeTest`, `EveryRefusalOneSideMakesAloneIsReadTest`, `TheArabicTextsSpellAWordOneWayTest`, and lines of the first two lists above.
