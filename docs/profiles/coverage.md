# People and shops with a page of their own: what was asked for, and where it stands

One engine for sellers, stores, creators, experts, brands, ambassadors and partners. Everything ships off: `system.on`, `system.web`, `system.app` in the settings of the profiles, and only the master role turns them. A shop that turns nothing on is what it was.

Short names used below: `Profiles` = `app/Services/Profiles`, tests without a folder = `tests/Feature/Profiles`, "customer app" and "seller app" = their own repositories.
**Built** = there and tested. **Part** = the rest is said beside it. **Not built** = nobody should look for it.

## 1, 2. One engine, and three things that do not hang together

| Asked | State | Where | Test |
|---|---|---|---|
| Existing parts are used, no second system for a kind of account | Built | a profile points at an account, a shop or a brand: `Profiles/ProfilesFromShops`, `app/Models/Profile` | `AProfilePointsAtAnAccountAndReplacesNothingTest` |
| The eight kinds and one free kind | Part | `profile_types`, shipped inactive; page `admin/profiles/types`. "Custom" is one kind with a name of the shop's own; a tenth kind is a row nobody can add in the panel | `TheSettingsOfTheProfilesTest` |
| What customers see, what an account may do and how it earns are apart | Built | type on the profile, abilities in `Profiles/Members`, agreements in `Profiles/Commission` | scenario 8, `AMemberIsNoSellerTest` |

## 3. Settings

| Asked | State | Where | Test |
|---|---|---|---|
| Whole system, each kind, web and app apart | Built | `Profiles/ProfileSettingRegistry`, `admin/profiles/settings`, `admin/profiles/types` | `TheSettingsOfTheProfilesTest`, `TheOwnerKeepsTheProfilesInThePanelTest` |
| Order: shop, country, theme, kind, one profile, limits last | Built; the page is a switch, `steps.on`, off | `ProfileSettings::explain` and `saidAtEach`; `ProfileSteps`, `admin/profiles/steps`: every country the shop serves and every theme has a sheet of its own, written on the page of the settings, with draft, look, day and way back as the others. A country may say what its customers see and none of the switches of the shop; a theme may say how the cards look. The same page answers which step wins, over what, and whether the limits of the shop held it back. Every drawn page, section and answer to the app asks for the theme its customers see by itself. Not built: a look at the profiles in a theme that is still a draft (that preview keeps the settings of the theme in force) | `ACountryAndAThemeSayOtherwiseTest`, `the_narrowest_step_wins_and_says_that_it_did`, `the_limits_of_the_shop_are_read_last` |
| Draft, look at it, publish, plan, bring back | Built | `Profiles/ProfileSheets` | `TheSettingsOfTheProfilesTest`, `a_draft_is_looked_at_published_and_taken_back` |
| Invitation only, or applications answered by hand | Built | `Profiles/Members/MemberAccounts`; `door.apply`, off: a form of its own at `/creators/apply` (`PageApplications`), a yes makes a draft page and a link to choose a password, and either answer deletes what was written; `door.applications`: whoever applied by the form of the sellers may be let in as a member | `SomebodyAsksForAPageTest`, `an_application_becomes_a_member_only_where_the_shop_allows_it` |
| Verified mark, order, hiding, days it is shown from and until | Built | `ProfileForm`, `admin/profiles/{profile}` | `only_who_may_be_seen_now_is_shown` |
| Which fields must be filled | Built, `filled.which`, nothing as shipped | `ProfileFilled`, for the shop and for each kind: picture, wide picture, short line, words, accounts on networks, a list with a product. What is missing is named where somebody shows a page or a member sends one in; what was written is kept, and a page that is shown already stays | `a_page_is_shown_once_it_has_what_the_shop_asks_for`, `a_member_sends_in_a_page_that_is_whole` |
| Accounts nobody uses are hidden | Built, `quiet.on`, off | `QuietProfiles`, `admin/profiles/quiet`: pages without a change, an opened link or an order for so many days are proposed and hidden where somebody ticks them. By themselves only with `quiet.by_itself`, off too (`profiles:hide-quiet`), and never where openings are not counted. Pages of shops are left out. The days a member signed in are not known and not looked at | `pages_nothing_happens_on_are_proposed_and_go_by_themselves_only_where_the_shop_says_so` |
| Settings taken out and in, copied to another shop | Built, switch `carry.on`, off | `Profiles/Carry`, `admin/profiles/settings-file`, the main administrator alone. The file holds the settings of the shop, its countries and its types, and what the types are called; no person, account, address or number of this database. What would change is shown first; what turns parts on, and what everybody or a type earns, are ticked apart, and an earning then waits for a second person. The file is kept with what stood before, and is taken back as one without touching what was changed after it. Not carried: settings of a theme (themes differ from shop to shop) and of one person | `TheSettingsGoIntoAnotherShopTest` |

## 4. Names and words

| Asked | State | Where | Test |
|---|---|---|---|
| One and many, for a woman and a man, title and text of a list, per language, without code | Built | `Profiles/ProfileNames`, `admin/profiles/types` | `the_shops_own_word_is_read_first_and_its_absence_gives_the_shipped_one` |
| Titles of sections | Built | the theme editor, for each section | `ThePeopleOfTheShopStandElsewhereTooTest` |
| Buttons, empty pages, messages | Part | the translations of the shop, not by kind | |
| E-mails and notifications | Built for the people of the pages, off | `Members/MemberLetters`, six switches `letters.*`: let in, stopped, a change (a product or a film too) approved, a change sent back with the reason, what the links brought (`creators:write-figures`, the first of the month, the figures of their own page and never one below the smallest that is shown), a payment recorded. One letter for one thing (`profile_letters`), in the language of the reader, by the mail account of the shop. Not built: push notices, and an invitation by e-mail (its link is still handed over by the administration). Nothing is sent to followers, who gave no consent to it | `ACreatorIsWrittenToTest` |
| Addresses of the pages | Part | seven words are shipped, one for each kind; the word is not typed by hand | `an_earlier_address_and_another_word_lead_to_the_page` |
| The seller on orders and invoices stays the seller | Built | nothing of an order reads a profile | scenario 5, scenario 6 |

## 5. Cards

| Asked | State | Where | Test |
|---|---|---|---|
| Twelve designs | Built | `resources/themes/default/web-views/profiles/_card.blade.php`; customer app `features/identities/widgets/identity_card.dart` | `every_design_is_drawn_as_itself`; customer app `the_people_and_shops_test` |
| Shape, ground, side, size of the name, colours, letters, what is shown | Built | groups `look` and `show` | scenario 4, `what_the_shop_does_not_want_shown_is_not_shown` |
| Corners, shadows, distances, order inside a card, other answers for a phone | Not built | they belong to the design; the number of columns of a section is set for each size of screen | |
| True number of followers | Built | customers counted once, nothing where there is none; `directory.followers`, off as shipped | `the_number_is_the_customers_who_follow_and_nothing_where_there_is_none` |
| Links to social networks on a card | Built | up to three on a card, `networks.on` and `show.networks_on_card` | `the_page_the_card_and_the_app_lead_there_and_say_nothing_of_the_shop` |
| Ratings and a code on a card | Not built | | |
| A look at it before it is published | Part | `admin/profiles/{profile}/look` opens the page as it would be, in a tab of its own; there is no frame that shows several screens beside each other | `TheOwnerKeepsTheProfilesInThePanelTest` |

## 6. Sections

| Asked | State | Where | Test |
|---|---|---|---|
| Several sections on a home page, each with settings of its own | Built | `identity_rail`, `identity_feature`, `Profiles/ProfileSections` | scenarios 1, 2, 3 |
| Ways to show them | Part | a rail that is swiped, a grid, a mosaic whose first person is large (`style`: `mosaic`, website and app), one person large with products; the cards make stories, magazine and film of them. **Not built:** a rail of films, chosen for one customer | `a_section_shows_them_only_while_the_owner_has_turned_them_on` |
| A list that goes on by itself | Built | `directory.endless`, off: `areas/people.js` fetches the next page near the end, three times, then the numbers stay so that the foot can be reached. The app has always done so | `TheListGoesOnAndTheFirstIsLargeTest` |
| Trending and most followed, for people and for their lists | Built, switch `trending.on`, off | `Profiles/ProfileTrends`: orders brought, or different visitors who opened a link, in the last days, and the customers who follow. Below `trending.least` (never under 5) nobody is named, so a section may be empty; a list of everybody puts them in front and loses nobody (`directory.order`). The section `identity_rail` shows people or their lists, website and customer app; an app of before shows nothing for a section of lists. Kept for half an hour | `WhatIsAskedForMostStandsFirstTest`; customer app `the_people_and_shops_test` |
| Only true figures | Built | counts come from rows | `the_figures_are_true_and_take_off_what_was_cancelled_and_given_back` |

## 7. The page of a person or shop

| Asked | State | Where | Test |
|---|---|---|---|
| Pictures, film, name, text, mark | Built | `profiles/show.blade.php`; the film is an address the administration enters | `the_head_of_the_page_wears_the_look_the_owner_gave_it_and_leads_to_the_film` |
| Share button with the person's own link, QR code | Built | `Credit/ProfileLinks::pageToShare`: `/go/CODE` while links are on and the person has one, else the address of the page. Website: the share window of the device, and copying where there is none. Customer app: the share sheet | `APageIsSentWithTheLinkOfItsPersonTest`; customer app `a page is sent with the link of its person` |
| Chosen products, lists, routines, sets | Built | `Profiles/ProfileGoods`, `ProfileProducts` | `ThePagesOfTheProfilesTest` |
| Addresses by kind, earlier ones lead on | Built | `Profiles/ProfileAddresses` | `an_address_that_was_left_leads_on_and_is_given_to_nobody_else` |
| Following | Built | `Profiles/ProfileFollowing`, `following.on`, off as shipped: a page that points at a shop has the followers of the shop (`shop_followers`), a person without one has their own (`profile_followers`). The list of a kind shows on request only those the customer follows. Nobody is written to. Customer app: the button, the number and "whom I follow" | `ACustomerFollowsSomebodyTest`; customer app `the_people_and_shops_test` |
| Links to social networks | Built | `Profiles/SocialNetworks`: eleven networks, an address is made again of the network's own host, the member writes them and the shop may ask for its yes (`networks.on`, off as shipped; `networks.approved`, `networks.which`). Shown in the customer app, edited in the seller app | `APersonIsFoundOnSocialNetworksTest`; customer app `the_people_and_shops_test`; seller app `what_a_member_sees_and_does_test` |
| Similar people | Built | `show.alike`, off: `AlikeProfiles` puts at the end of a page those who recommend the same products, the most of them first, then others of the kind; `alike` in the API, a row in the customer app. Nothing about a visitor is asked | `WhatThePartsBesideAPageDoTest`, `the_people_and_shops_test.dart` |
| Reviews of a person, tabs of one's own | Not built | | |

## 8. Products of a creator

| Asked | State | Where | Test |
|---|---|---|---|
| Products of the shop itself in lists, in an order, with a sentence | Built | `profile_collection_products` holds the number of the product and nothing of its price or stock | scenarios 5 and 7, `the_goods_stand_in_the_order_they_are_sent_and_only_goods_that_exist` |
| "Chosen by" on the page of a product | Built | `content.chosen_by`, `profiles/_chosen-by.blade.php` | `a_product_says_who_chose_it_when_the_shop_wants_it_said` |
| Nothing is said that nobody approved | Built | `Profiles/Members/MemberApproval` | `customers_see_a_change_only_after_the_shop_approved_it` |
| A film or picture at a product | Built | `Profiles/BesideAProduct`, `beside.on`, off as shipped, and `beside.what`: a picture or a film (mp4, webm) under the limits every upload of the shop has, or the address of a film on YouTube. One for each line, sent in with the list it stands in, so it always waits for the same yes. A film is fetched when it comes into view | `AFilmStandsBesideAProductTest` |
| Adding a whole category or brand | Built | `content.whole_groups`, off: `ProfileGoods::ofAGroup`, in the panel and on the page of a member. What is on sale now is added to the list, 200 at most, and can be taken out again; the list does not follow the category afterwards | `WhatThePartsBesideAPageDoTest` |
| A set with one price | Not built | a set is a list; a price for a set stays with the offers of the shop | |

## 9. Links, credit and commission

| Asked | State | Where | Test |
|---|---|---|---|
| Links, own codes, days, code or link first, several people | Built | `Profiles/Credit`, group `links` | `ALinkOfAPersonOpensAPageOfTheShopTest`, `AnOrderIsCreditedToWhoBroughtItTest` |
| A percent, an amount for each piece or order, both, steps by what was reached; for a product, list, brand, category, person, kind or the shop | Built | `Profiles/Commission/CommissionRules`. A campaign paid with one amount is an amount entered by hand, which a second person approves | `AnAgreementOfCommissionHoldsTest` |
| Cancelled orders and goods that come back in part | Built | `Profiles/Commission/CommissionLines` | scenario 10, `WhatAnOrderEarnsSomebodyTest`, `TheDoorsOfAnOrderTellWhatItEarnsTest` |
| Waiting days, a second person, statements, a ledger that is only added to | Built | `CommissionStatements`, `CommissionLedger`, `SecondPerson` | `ThePagesOfTheCommissionTest` |
| Nothing financial is on by itself | Built | `commission.trial`, then `commission.real`; the shop records a payment and pays nobody | `a_shop_starts_with_everything_off_and_asks_none_of_the_new_tables` |

## 10. The page area of a member

| Asked | State | Where | Test |
|---|---|---|---|
| Words, pictures, accounts on networks, look, lists, links, figures, earnings, by what was allowed | Built | `/my-page`; seller app `features/member` | `AMemberLooksAfterTheOwnPageTest`, `ALookAfterMemberInTheAppTest`; seller app `what_a_member_sees_and_does_test` |
| Sending the page, a list or a product to somebody | Built | `member.share`, `api/v3/member/share`; seller app: the share sheet | `a_person_sends_the_own_pages_and_a_link_is_made_only_where_the_shop_lets_them` |
| No customer, no order, no stock | Built | | `the_token_of_a_member_opens_no_other_address_of_the_apps`, `the_person_reads_only_true_figures_that_are_large_enough_and_no_customer` |
| Campaigns, growth of the audience | Not built | | |

## 11. The administration

| Asked | State | Where | Test |
|---|---|---|---|
| Accounts, applications, content before it is shown, codes, commission | Built | `app/Http/Controllers/Admin/Profiles` | `TheOwnerKeepsTheProfilesInThePanelTest`, `ThePagesOfTheCommissionTest` |
| Openings, orders, sales after returns, export | Built | `Credit/CreditFigures`, `admin/profiles/{profile}/links` | `the_administration_gives_a_coupon_reads_every_figure_and_takes_the_orders_along` |
| Comparing people in one table for a time: openings, orders, sales, returns, earnings, new and returning customers | Built, switch `compare.on`, off | `Credit/PeopleCompared` (the counting of `CreditFigures`), `/admin/profiles/compared`, put in order by a column, taken as a file by `Credit/PeopleComparedSheet`. Fewer customers than `links.least` stand as "fewer than". New = the first order that stands of an account; guests are neither. Amounts of two currencies are never added. Earnings only for whoever may read commissions | `PeopleStandBesideEachOtherTest` |
| Profit, drawn charts, a campaign as a thing of its own | Not built | | |

## 12. Advice from the figures

| Asked | State | Where | Test |
|---|---|---|---|
| Products, sets, a campaign read, a better page, the audience, falling results, people who fit, unusual patterns | Built | `Modules/AI/app/Services/CreatorAdvice`, page `admin/creator-advice` with a permission of its own | `TheFiguresSuggestAndAPersonDecidesTest` |
| No second engine; a provider only sums up in words | Built | `AIContentGeneratorService`, on a press, in the panel alone; a sum with a figure that is not in the findings is not shown | `a_provider_only_sums_up_when_asked_and_a_figure_of_its_own_is_never_shown` |
| Nothing is changed or published by itself | Built | every button opens a form that exists | `the_button_opens_the_form_with_the_products_in_it_and_nothing_is_kept` |
| The person reads it | Built | `/my-page/advice`; seller app `own_advice_screen.dart`. Without what concerns another person or an unusual pattern | `the_app_reads_the_advice_where_the_shop_shows_it`; seller app, group `advice` |

A "campaign" here is a link or a code of the person. Fewer than `links.least` orders (never under 5) say nothing. The findings are rules with fixed bounds, no forecast.

## 13, 14. Everywhere, and how well

| Asked | State | Where | Test |
|---|---|---|---|
| Website, home page, search, page of a product, theme editor, map of the site | Built | | `ThePeopleOfTheShopStandElsewhereTooTest`, `the_map_of_the_shop_names_the_pages_only_while_they_are_there` |
| Customer app | Built | `features/identities` | `TheAppIsToldOfTheProfilesTest`, `TheAppIsToldOfTheSmallShopsTest`; customer app `the_people_and_shops_test` |
| Links open the app | Part | `/go/CODE` does; addresses such as `/creators/...` are in the file for Apple devices with `open_app.on`, and the customer app opens the page of whoever the server names. Not yet in the Android manifest, so on Android a link from outside opens the browser | `an_app_is_told_whose_link_it_opened_and_is_counted_only_after_a_yes` |
| An app for the administration | Part | the administration works in the panel; the apps do not manage profiles | |
| Right to left, dark, less motion, a phone | Built | the kit of the website and of the apps | customer and seller app: the pages are laid out at 320 to 390 points in both directions |
| Changes are recorded | Built | `AuditLogger` | `what_is_published_is_kept_recorded_and_can_be_brought_back` |
| Every shop | Part | the engine knows no name of a shop or country; the other shops receive it with the next carrying over | `ProfilesTestCase` runs with a shop of its own |

## 15. The eleven scenarios

Each is one test with real requests in `TheElevenScenariosOfTheOwnerTest`, named by its number.

| | Scenario | Also in |
|---|---|---|
| 1, 2, 3 | Creators only, sellers only, both | |
| 4 | Another look for each account | |
| 5, 6 | A creator without a stock; a creator who sells | |
| 7 | One product, several creators, one stock | |
| 8 | Another identity, the same rights and dues | |
| 9 | One shop's settings leave another alone. Proven for two countries of one installation; two shops are two installations with two databases | |
| 10 | Link, coupon, and one part comes back | `WhatAnOrderEarnsSomebodyTest` |
| 11 | The apps are told what the website shows | customer app: `the settings of a shop are what its own app draws`; seller app: `two shops with other settings are two other apps`. No app was driven on a phone against a running server for it |

## 16. The small shop of a creator

| Asked | State | Where | Test |
|---|---|---|---|
| Own address, head, colours, search, products of the shop, way back over basket and checkout | Built | `Profiles/ProfileStorefront`, `StorefrontLook`, `StorefrontVisit` | `ASmallShopOfSomebodySellsThroughTheShopTest` |
| Who may have one, look allowed or not, looked at before, hidden without loss | Built | `system.storefronts`, `storefront.open`, `limits.*` | the same |
| Prices, stock, payment, delivery, invoices stay with the shop | Built | no second basket and no copy of a product | `the_basket_and_the_checkout_are_those_of_the_shop_with_one_line_that_leads_back` |
| Own title, sentence and picture for search engines and shared addresses, for the page and for the small shop | Built, `search.on`, off | written by the administration on the page of the person, in every language; `ShowsAProfile::saidOfThePage` | `a_page_says_its_own_words_to_search_engines` |
| Sharing, QR code, a link that opens the app | Built | as in 7 | `the_page_and_the_small_shop_are_shared_by_the_own_link_only_while_it_credits` |
| The coupon of a person stands in the basket by itself | Built for the website | `links.enter_code`, off: `ProfileCoupons::ofTheOpenedLink` writes the code of whoever's link was opened last into the field, the customer applies it, and every rule of the coupon is asked then. **Not built:** the same in the customer app | `WhatThePartsBesideAPageDoTest` |
| The addresses of the pages open the app | Part | `open_app.on`, off: `ProfileAddresses::thatOpenTheApp` puts them into the file for the phones and answers `identity` with the short name at `/api/v1/deep-link/resolve`. **Still needed:** the app has to open its page for `identity` (until then it opens the browser), and its Android manifest the same addresses | `WhatThePartsBesideAPageDoTest` |
| A theme of its own, banners, order of its sections, films, notifications, limits by category, a subdomain | Not built | colours and letters are chosen from ready pairs that were checked for contrast | |

## Before commission becomes money

The rate, how people are paid and the tax papers are for the owner and an accountant; marking what is recommended for money as advertising is for a lawyer.
