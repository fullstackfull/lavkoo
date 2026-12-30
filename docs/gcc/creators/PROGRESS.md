# Identities and creators: where the building stands

Branch `claude/creators`, on top of stage 1. Everything new ships off or empty. No commission, no money, nobody signs in as a creator before A5.
Order: A0 mends, A1 engine, A2 panel, A3 cards and pages, A4 API and app, A5 sign-in and abilities, A6 personal storefront, A7 links and credit, A8 commission, A9 advice, A10 the six shops.

| Step | State |
|---|---|
| A0 | done: a vendor takes only a known status; every shop has a slug of its own (index, doubled ones parted); a follower counts once; checkout names who sells; `GET /api/v1/seller?slug=` answers for approved sellers only; a changed shop slug leads to `/vendor-shop/` |
| A1 | done, all off: tables, 9 types, `app/Services/Profiles/*` (settings with limits and `explain()`, draft / signed preview / publish / plan / history / go back, names, addresses, writer with audit lines), `php artisan profiles:from-shops [--write]` |
| A3 | first half done, all off: lists `/creators` `/influencers` `/experts` `/stores` `/ambassadors` `/partners` `/people`, a page `/{kind}/{slug}` (also under `/vendors/` and `/brands/`, whose lists stay as they were), 7 of the 12 card designs drawn (`ProfileCard` draws the nearest of them for the other 5), recommended goods, "chosen by" on a product, words for search engines, the map of the shop, code to scan |
| A3, rest | next: the sections `identity_rail` and `identity_feature` on the home page, people in the search, the 5 other card designs |
| A2 | with it: the panel page of the settings, types, names, profiles and their goods. Until then nobody can turn it on or fill it but from the console |

Where to read: `app/Http/Controllers/Web/ProfileController.php`, `app/Services/Profiles/` (`ProfileDirectory`, `ProfileCard`, `ProfileProducts`), `resources/themes/default/web-views/profiles/`, look in `resources/assets/lavkoo/areas/people.scss` (built with `bash scripts/build-look.sh people`), tests in `tests/Feature/Profiles`.
A draft is opened with `?profile_preview=` and `ProfileSheets::previewToken()`.

Left on purpose: a unique key on `shop_followers` (count the doubles per shop first); refusing `approved` for an account without a shop belongs to A5, where such accounts begin.

Known gaps: a profile is not yet narrowed to a market of its own (`storefront_entity_visibility`); applications, invitations and media approval come with A2 / A5.

Red because of this branch, each a list a person keeps and none touched:
- `EveryReaderOfTheStorefrontKeySaysWhichOfTheTwoItMeansTest`: `ProfileName`, `ProfileSettingSheet`, `ProfileNames`, `ProfileSettings`, `ProfileSheets`; they mean the storefront, and `ProfileSheets` line 137 asks the country for its audit line.
- `EveryRequiredAuditLineNamesItsMarketTest`: `ProfileWriter`, 1 line; a profile belongs to every market.
- `CiStrictModeSplitRunsEveryDirectoryTest`: `tests/Feature/Profiles` was added to the strict-mode job and is not in `ADDED_SINCE_THE_SPLIT`.
- `NoWordIsAskedForInASpellingNoTranslatorWroteTest`: two calls of `ProfileNames` build their key from the type.

Red from stage 1 and not touched: `TheRedesignLosesNoFunctionTest`, `TableOwnershipTest` (`closed_customer_accounts`), `EveryAddressThatWritesOnAGetIsNamedTest`, `EveryAmountIsWrittenByTheSharedMoneyWriterTest`, `EveryWriterOfAPaidOrDeliveredOrderIsKnownTest`, `NoJobRemovesAHistoricalRecordByItsAgeTest`, `EveryRefusalOneSideMakesAloneIsReadTest`, `TheArabicTextsSpellAWordOneWayTest`, and lines of the first two lists above.
