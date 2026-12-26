# Theme Studio: acceptance of the builder

<!-- Written by tests/Browser/theme-builder/report.js from the results of the runs. Do not edit by hand. -->

Written on 2026-12-26 at 74b521bb5 from the last result of every run, on an isolated test shop with test products. How to repeat it: [tests/Browser/theme-builder/README.md](../../tests/Browser/theme-builder/README.md).

65 components, 1869 settings offered over all of them, 31 kinds of cards with 190 settings. 65 components went through the editor by hand of a browser, 65 of them without a failed step.

## The steps

| Step | Components that passed | Did not pass |
| --- | --- | --- |
| Add it to a page | 65 of 65 |  |
| Its own settings appear, and only those | 65 of 65 |  |
| Change every setting it offers | 65 of 65 |  |
| Change every setting of its cards | 26 of 26 |  |
| The change shows in the preview | 65 of 65 |  |
| Saved as a draft | 65 of 65 |  |
| Reopen the editor: every value is still there | 65 of 65 |  |
| Duplicate | 64 of 64 |  |
| Reorder, by keyboard | 64 of 64 |  |
| Hide and show | 64 of 64 |  |
| Delete from the draft, undo, redo | 64 of 64 |  |
| Desk, tablet and phone | 65 of 65 |  |
| Arabic and English | 65 of 65 |  |
| Light and dark | 65 of 65 |  |
| The website and the app | 65 of 65 |  |
| No error of a script on the way | 65 of 65 |  |
| The draft is not what customers see (once, for the page that holds all components) | yes |  |
| Published and shown to customers (once, for the page that holds all components) | yes |  |
| Customers see what the preview showed (once, for the page that holds all components) | yes |  |
| A published version cannot be edited (once, for the page that holds all components) | yes |  |
| An earlier version is restored (once, for the page that holds all components) | yes |  |
| The other themes are untouched (once, for the page that holds all components) | yes |  |
| The earlier theme is shown again (once, for the page that holds all components) | yes |  |

## Does every setting do something?

Each value is drawn beside the same component without it, and what a shopper sees of the two is compared.

| Pass | Components | Settings | Values | Settings without effect | Components with a script error |
| --- | --- | --- | --- | --- | --- |
| On a wide screen | 63 | 1599 | 2797 | 0 | 0 |
| Own value for a tablet | 62 | 284 | 506 | 0 | 0 |
| Own value for a phone | 62 | 303 | 525 | 0 | 0 |
| Own value in the dark palette | 62 | 19 | 19 | 0 | 0 |
| Own value for the app | 61 | 299 | 518 | 0 | 0 |
| Motion | 62 | 502 | 1314 | 0 | 0 |
| Again in each arrangement | 62 | 1261 | 1624 | 0 | 0 |
| Standing in the footer | 3 | 33 | 46 | 0 | 0 |

`shop_the_look.look_point.title`: the name of a card in the list of the editor. No shopper is meant to see it, and it is not counted as without effect.

Settings that work, with single values that changed nothing on the test shop. Each is the value the component wears already there, or a bound its content does not reach:

- `floating_strip.ends_on` = `2027-01-06T22:48` (on a wide screen)
- `editorial_collection.source_id` = `1` (on a wide screen)
- `editorial_collection.collection_id` = `1` (on a wide screen)
- `featured_product.product_id` = `1` (on a wide screen)
- `promotional_banner.banner.image_fit` = `cover` (on a wide screen)
- `split_banner.split.image_fit` = `cover` (on a wide screen)
- `store_banner.limit` = `24` (on a wide screen)
- `brand_slider.limit` = `24` (on a wide screen)
- `brand_directory.limit` = `400` (on a wide screen)
- `flash_deal.deal_id` = `1` (on a wide screen)
- `flash_deal.limit` = `24` (on a wide screen)
- `featured_deal.limit` = `24` (on a wide screen)
- `clearance_sale.limit` = `24` (on a wide screen)
- `interest_tiles.height` = `120` (on a wide screen)
- `blog_posts.limit` = `12` (on a wide screen)
- `vendor_showcase.limit` = `24` (on a wide screen)
- `image_gallery.picture.image_fit` = `cover` (on a wide screen)
- `content_columns.column.image_fit` = `cover` (on a wide screen)
- `hero_banner.slide.image_fit` = `cover` (on a wide screen)
- `category_grid.limit` = `24` (on a wide screen)
- `product_slider.source_id` = `1` (on a wide screen)
- `product_slider.collection_id` = `1` (on a wide screen)
- `banner_mosaic.mosaic_tile.image_fit` = `cover` (on a wide screen)
- `category_showcase.category_id` = `1` (on a wide screen)
- `category_showcase.limit` = `24` (on a wide screen)
- `offer_calendar.calendar_offer.starts_on` = `2026-01-01T10:00` (on a wide screen)
- `offer_calendar.calendar_offer.image_fit` = `cover` (on a wide screen)
- `brand_story.brand_id` = `1` (on a wide screen)
- `product_tabs.tab.source` = `new_arrival` (on a wide screen)
- `brand_showcase.brand_id` = `1` (on a wide screen)
- `brand_showcase.limit` = `24` (on a wide screen)
- `trending_searches.limit` = `24` (on a wide screen)
- `container.picture.image_fit` = `cover` (on a wide screen)
- `page_core.side` = `start` (on a wide screen: shop-products, shop-search, shop-vendor, shop-account, shop-wallet, shop-category, shop-brand, shop-product, shop-wishlist, shop-loyalty, shop-offers, shop-vendors, shop-orders, shop-contact)
- `page_core.columns` = `4` (on a wide screen: shop-products, shop-search, shop-vendor, shop-category, shop-brand, shop-offers)
- `page_core.side` = `end` (on a wide screen: shop-checkout)
- `interest_tiles.height_tablet` = `120` (own value for a tablet)
- `routine.columns_mobile` = `1` (own value for a phone)
- `testimonials.columns_mobile` = `1` (own value for a phone)
- `content_columns.columns_mobile` = `1` (own value for a phone)
- `offer_calendar.columns_mobile` = `1` (own value for a phone)
- `routine.columns_app` = `1` (own value for the app)
- `testimonials.columns_app` = `1` (own value for the app)
- `content_columns.columns_app` = `1` (own value for the app)
- `offer_calendar.columns_app` = `1` (own value for the app)
- `ticker.section_motion` = `none` (motion)
- `divider.section_motion` = `none` (motion)
- `button_group.section_motion` = `none` (motion)
- `floating_strip.ends_on` = `2027-01-06T22:49` (again in each arrangement: glass, solid, light)
- `editorial_collection.source_id` = `1` (again in each arrangement: side, over, wide)
- `editorial_collection.collection_id` = `1` (again in each arrangement: side, over, wide)
- `promotional_banner.banner.image_fit` = `cover` (again in each arrangement: tiles, rail, overlap, swipe)
- `store_banner.limit` = `24` (again in each arrangement: carousel, grid, mosaic, split, swipe)
- `brand_slider.limit` = `24` (again in each arrangement: marquee, grid, story)
- `brand_directory.limit` = `400` (again in each arrangement: names, logos)
- `flash_deal.deal_id` = `1` (again in each arrangement: strip, banner, grid)
- `flash_deal.limit` = `24` (again in each arrangement: strip, banner, grid)
- `featured_deal.limit` = `24` (again in each arrangement: rail, grid)
- `clearance_sale.limit` = `24` (again in each arrangement: rail, grid)
- `interest_tiles.height` = `120` (again in each arrangement: tiles, rail)
- `blog_posts.limit` = `12` (again in each arrangement: cards, list, featured)
- `vendor_showcase.limit` = `24` (again in each arrangement: rail, grid)
- `image_gallery.picture.image_fit` = `cover` (again in each arrangement: grid, masonry, rail)
- `content_columns.column.image_fit` = `cover` (again in each arrangement: plain, card, line)
- `hero_banner.slide.image_fit` = `cover` (again in each arrangement: theme, stage, editorial, immersive, split, centered, glass, fullscreen)
- `category_grid.limit` = `24` (again in each arrangement: circles, cards, tiles, chips, rail, mosaic, rows)
- `product_slider.source_id` = `1` (again in each arrangement: rail, grid, carousel, spotlight, list)
- `product_slider.collection_id` = `1` (again in each arrangement: rail, grid, carousel, spotlight, list)
- `banner_mosaic.mosaic_tile.image_fit` = `cover` (again in each arrangement: grid, swipe)
- `category_showcase.category_id` = `1` (again in each arrangement: rail, grid)
- `category_showcase.limit` = `24` (again in each arrangement: rail, grid)
- `brand_story.brand_id` = `1` (again in each arrangement: side, over)
- `brand_story.height` = `160` (again in each arrangement: over)
- `product_tabs.tab.source` = `new_arrival` (again in each arrangement: rail, grid)
- `brand_showcase.brand_id` = `1` (again in each arrangement: rail, grid)
- `brand_showcase.limit` = `24` (again in each arrangement: rail, grid)
- `trending_searches.limit` = `24` (again in each arrangement: chips, ranked)
- `container.picture.image_fit` = `cover` (again in each arrangement: plain, card)

## The look all pages wear

Every control of the panel "Look and motion" was changed in the browser, sent, and read again after the editor was opened anew.

| Controls | Changed and kept | Not |
| --- | --- | --- |
| Ready-made looks, worn by the preview | 6 of 6 |  |
| For the website and the app | 109 of 109 |  |
| For the app alone | 100 of 100 |  |
| Back to the ready-made look | 1 of 1 |  |

Each value was then laid beside the same pages without it (home, a list, a product, signing in; a desk, a tablet, a phone): 109 settings, 162 values, 2 settings without effect.

- `light.error`
- `dark.error`

Settings that work, with single values that changed nothing on these pages:

- `glass.header` = `inherit`
- `glass.mobile_nav` = `inherit`
- `glass.hero` = `inherit`
- `glass.buy_bar` = `inherit`
- `glass.max_live_layers` = `4`

## What a day at work does to an editor

| Case | Result |
| --- | --- |
| A number above and below its bounds is brought inside | yes |
| A change made while a request is under way is not lost | yes |
| Without a network the change waits and is sent when it is back | yes, meanwhile: لا يوجد اتصال. تعديلاتك محفوظة هنا وتُرسل عند عودته |
| A server that fails is said, and the change is kept | yes |
| It is kept as well when the section was still being read | yes |
| Leaving at once keeps the last change | yes |
| Closing the tab at once keeps the last change | yes |
| Two windows on one draft: the other window keeps its change | yes, asked with: حفظ تعديلي فوقها / تحميل المسودة الأحدث |
| Two windows on one draft: mine is written once I say so | yes, asked with: حفظ تعديلي فوقها / تحميل المسودة الأحدث |
| An address that is no link is refused | yes |
| A file that is no picture is refused | yes, told: drawing.svg: يحتوي ملف SVG على نصوص برمجية فلم يُقبل |
| A very large picture is taken in and the page stays as wide as it was | yes, in 4 sizes |
| A picture that cannot be fetched leaves the page standing | yes |

## Script, markup and style sent as a setting

Six attacks were put in every setting of 65 components and of their cards (2072 settings), and the document that was drawn was examined for what came to life of them. 62 components were clean:
- `page_core`: it was never drawn, so nothing was looked at
- `product_signs`: it was never drawn, so nothing was looked at
- `main_menu`: it was never drawn, so nothing was looked at

## Read by axe, and walked without a mouse

22 screens of the studio, in Arabic and English, against WCAG 2.2 A and AA: 22 without a finding.


| Without a mouse | Result |
| --- | --- |
| Every stop of the Tab key can be seen and has a name | yes |
| A component is found and added by the keyboard, and Escape gives the focus back | yes |
| The focus stays inside the library while it is open | yes |
| A section is opened, moved and its setting changed by the keyboard | yes |
| The tabs of a section are walked with the arrows | yes |
| Undo by the keyboard takes the component away again | yes |

## What the server refuses by itself

Proven without a browser, by tests that run on every change:

| Rule | Tests |
| --- | --- |
| A value of a kind or size the component does not know is refused, whatever sent it | `EveryComponentIsCompleteTest::test_what_it_starts_with_is_valid_and_what_is_not_valid_never_stays`<br>`EveryComponentIsCompleteTest::test_a_number_somebody_sets_is_brought_inside_its_bounds_and_one_that_was_there_before_is_left`<br>`ThemeStudioTest::test_a_value_the_contract_does_not_know_is_refused_by_name_and_nothing_is_saved` |
| Two people on one draft: nothing is written over without asking | `TheSectionsOfADraftAreKeptAndPutTest::test_a_change_to_a_draft_somebody_else_changed_is_not_written_until_its_author_says_so` |
| A deleted section takes its cards with it and undo returns both | `ThemeStudioTest::test_a_deleted_section_takes_its_cards_with_it_and_comes_back_with_them`<br>`ThemeStudioTest::test_going_back_and_forth_restores_the_look_and_the_sections_row_for_row` |
| A published version takes no edits, and publishing shows a theme only where that was asked for | `ThemeStudioTest::test_a_published_version_and_another_markets_theme_are_not_repainted`<br>`AdminThemeStorefrontSelectorTest::test_publishing_a_theme_shows_it_to_customers_only_where_that_was_asked_for` |
| Whoever holds the themes of one country works on no other | `AdminThemeStorefrontSelectorTest::test_an_employee_scoped_to_one_market_cannot_publish_restore_or_edit_another_markets_theme`<br>`AdminThemeStorefrontSelectorTest::test_every_builder_mutation_goes_through_the_same_gate`<br>`TheSectionsOfADraftAreKeptAndPutTest::test_a_section_kept_in_a_market_out_of_reach_is_neither_listed_nor_used_nor_removed`<br>`AThemeIsWorkedOnWithTheRoleOfItsStorefrontTest::test_a_theme_is_published_where_the_role_of_its_storefront_publishes_and_nowhere_else` |
| Who may not change the styles changes none | `ThemeStudioTest::test_whoever_may_not_manage_the_styles_changes_none` |
| Only pictures are taken in, and never over the limit | `ThePicturesOfAThemeAreManagedTest::test_what_is_no_picture_is_refused_and_leaves_nothing_behind`<br>`ThePicturesOfAThemeAreManagedTest::test_a_picture_over_the_limit_is_refused` |
| An exchange of a picture changes its address and nothing beside it; one in use is not deleted | `ThePicturesOfAThemeAreManagedTest::test_an_exchange_changes_the_address_in_the_draft_and_nothing_beside_it`<br>`ThePicturesOfAThemeAreManagedTest::test_a_picture_that_is_shown_anywhere_is_kept_and_one_that_is_not_goes_with_its_copies` |
| The ready-made themes arrive as drafts, once, and change nothing that was there | `TheReadyMadeThemesAreAddedAsDraftsTest::test_they_arrive_as_drafts_of_their_own_market_and_nothing_that_was_there_changes`<br>`TheReadyMadeThemesAreAddedAsDraftsTest::test_a_second_run_makes_nothing_twice_and_leaves_what_somebody_changed` |
| An app of before stays as it was, and an app is never sent what it says it cannot draw | `ThemeStudioTest::test_an_app_from_before_the_look_finds_everything_where_it_was`<br>`StorefrontThemeAppContractTest::test_a_client_that_names_the_section_types_it_can_draw_is_not_sent_the_others_and_is_told_why` |
| The preview of the app changes nothing a customer sees | `ThemeStudioTest::test_the_app_preview_leaves_what_the_app_is_sent_and_changes_nothing_a_customer_sees` |
| What a merchant sets for the menu is in the menu: links in their colour and season, pictures beside a department, the departments of a phone | `TheMenuOfTheWebsiteIsWhatTheMerchantSetTest::test_the_departments_of_a_phone_are_a_list_until_they_are_asked_for_beside_their_pictures`<br>`TheMenuOfTheWebsiteIsWhatTheMerchantSetTest::test_a_campaign_stands_over_the_departments_and_leads_where_it_was_told`<br>`TheMenuOfTheWebsiteIsWhatTheMerchantSetTest::test_a_link_of_the_merchant_stands_in_the_bar_in_its_colour_and_in_its_season`<br>`TheMenuOfTheWebsiteIsWhatTheMerchantSetTest::test_no_more_than_three_pictures_stand_by_the_department_they_were_set_for`<br>`TheMenuOfTheWebsiteIsWhatTheMerchantSetTest::test_nothing_is_added_to_the_menu_where_nothing_was_set` |
| A sign stands on the cards of the products it was written for, and on no others | `ACardDoesWhatTheLookOfTheShopAsksTest::test_a_card_wears_the_signs_the_merchant_wrote_for_it_and_no_more_than_two` |
| A section shows the brand or the department of the page it stands on, and one kept for some stands on their pages alone | `ASectionKnowsTheBrandAndTheDepartmentOfItsPageTest::test_the_brand_and_the_department_of_the_page_are_shown_and_nothing_where_there_is_none`<br>`ASectionKnowsTheBrandAndTheDepartmentOfItsPageTest::test_a_section_kept_for_some_stands_on_their_pages_alone`<br>`ASectionKnowsTheBrandAndTheDepartmentOfItsPageTest::test_the_editor_offers_each_choice_where_it_changes_something` |

## Component by component

`x` passed, `–` failed or not run, blank does not apply.

| Component | 1 | 2 | 3 | 4 | 5 | 6 | 7 | 8 | 9 | 10 | 11 | 12 | 13 | 14 | 15 | 16 | Settings changed | Settings that change what is seen |
| --- | --- | --- | --- | --- | --- | --- | --- | --- | --- | --- | --- | --- | --- | --- | --- | --- | --- | --- |
| `page_core` | x | x | x |  | x | x | x |  |  |  |  | x | x | x | x | x | 12 of 16 | 74 of 74 |
| `announcement_bar` | x | x | x |  | x | x | x | x | x | x | x | x | x | x | x | x | 4 of 6 | 6 of 6 |
| `ticker` | x | x | x | x | x | x | x | x | x | x | x | x | x | x | x | x | 23 of 26 | 28 of 28 |
| `product_signs` | x | x | x | x | x | x | x | x | x | x | x | x | x | x | x | x | 0 of 2 | 0 of 0 |
| `main_menu` | x | x | x | x | x | x | x | x | x | x | x | x | x | x | x | x | 4 of 6 | 0 of 0 |
| `hero_banner` | x | x | x | x | x | x | x | x | x | x | x | x | x | x | x | x | 27 of 31 | 48 of 48 |
| `campaign_takeover` | x | x | x |  | x | x | x | x | x | x | x | x | x | x | x | x | 38 of 41 | 41 of 41 |
| `floating_strip` | x | x | x |  | x | x | x | x | x | x | x | x | x | x | x | x | 10 of 12 | 12 of 12 |
| `video_banner` | x | x | x |  | x | x | x | x | x | x | x | x | x | x | x | x | 36 of 39 | 39 of 39 |
| `category_grid` | x | x | x |  | x | x | x | x | x | x | x | x | x | x | x | x | 26 of 32 | 32 of 32 |
| `product_slider` | x | x | x |  | x | x | x | x | x | x | x | x | x | x | x | x | 30 of 40 | 40 of 40 |
| `editorial_collection` | x | x | x |  | x | x | x | x | x | x | x | x | x | x | x | x | 36 of 43 | 43 of 43 |
| `featured_product` | x | x | x |  | x | x | x | x | x | x | x | x | x | x | x | x | 27 of 30 | 30 of 30 |
| `promotional_banner` | x | x | x | x | x | x | x | x | x | x | x | x | x | x | x | x | 28 of 34 | 46 of 46 |
| `split_banner` | x | x | x | x | x | x | x | x | x | x | x | x | x | x | x | x | 25 of 28 | 40 of 40 |
| `banner_mosaic` | x | x | x | x | x | x | x | x | x | x | x | x | x | x | x | x | 30 of 33 | 48 of 48 |
| `banner_strip` | x | x | x |  | x | x | x | x | x | x | x | x | x | x | x | x | 34 of 37 | 37 of 37 |
| `store_banner` | x | x | x |  | x | x | x | x | x | x | x | x | x | x | x | x | 30 of 34 | 34 of 34 |
| `usp_strip` | x | x | x | x | x | x | x | x | x | x | x | x | x | x | x | x | 23 of 26 | 31 of 31 |
| `brand_slider` | x | x | x |  | x | x | x | x | x | x | x | x | x | x | x | x | 25 of 28 | 28 of 28 |
| `brand_directory` | x | x | x |  | x | x | x | x | x | x | x | x | x | x | x | x | 29 of 32 | 32 of 32 |
| `flash_deal` | x | x | x |  | x | x | x | x | x | x | x | x | x | x | x | x | 29 of 32 | 32 of 32 |
| `category_showcase` | x | x | x |  | x | x | x | x | x | x | x | x | x | x | x | x | 31 of 34 | 34 of 34 |
| `countdown` | x | x | x |  | x | x | x | x | x | x | x | x | x | x | x | x | 30 of 33 | 33 of 33 |
| `offer_calendar` | x | x | x | x | x | x | x | x | x | x | x | x | x | x | x | x | 31 of 34 | 45 of 45 |
| `deal_of_the_day` | x | x | x |  | x | x | x | x | x | x | x | x | x | x | x | x | 25 of 28 | 28 of 28 |
| `featured_deal` | x | x | x |  | x | x | x | x | x | x | x | x | x | x | x | x | 27 of 30 | 30 of 30 |
| `clearance_sale` | x | x | x |  | x | x | x | x | x | x | x | x | x | x | x | x | 27 of 30 | 30 of 30 |
| `coupon_strip` | x | x | x |  | x | x | x | x | x | x | x | x | x | x | x | x | 26 of 29 | 29 of 29 |
| `shop_the_look` | x | x | x | x | x | x | x | x | x | x | x | x | x | x | x | x | 32 of 35 | 37 of 38 |
| `routine` | x | x | x | x | x | x | x | x | x | x | x | x | x | x | x | x | 28 of 32 | 37 of 37 |
| `stats_bar` | x | x | x | x | x | x | x | x | x | x | x | x | x | x | x | x | 26 of 29 | 34 of 34 |
| `bundle` | x | x | x |  | x | x | x | x | x | x | x | x | x | x | x | x | 26 of 29 | 29 of 29 |
| `interest_tiles` | x | x | x | x | x | x | x | x | x | x | x | x | x | x | x | x | 24 of 31 | 38 of 38 |
| `brand_story` | x | x | x |  | x | x | x | x | x | x | x | x | x | x | x | x | 34 of 37 | 37 of 37 |
| `stories` | x | x | x | x | x | x | x | x | x | x | x | x | x | x | x | x | 24 of 27 | 33 of 33 |
| `blog_posts` | x | x | x |  | x | x | x | x | x | x | x | x | x | x | x | x | 26 of 30 | 30 of 30 |
| `branches` | x | x | x | x | x | x | x | x | x | x | x | x | x | x | x | x | 24 of 28 | 33 of 33 |
| `shipping_cutoff` | x | x | x |  | x | x | x | x | x | x | x | x | x | x | x | x | 24 of 27 | 27 of 27 |
| `before_after` | x | x | x | x | x | x | x | x | x | x | x | x | x | x | x | x | 25 of 28 | 32 of 32 |
| `vendor_slider` | x | x | x |  | x | x | x | x | x | x | x | x | x | x | x | x | 27 of 32 | 32 of 32 |
| `vendor_showcase` | x | x | x |  | x | x | x | x | x | x | x | x | x | x | x | x | 31 of 34 | 34 of 34 |
| `testimonials` | x | x | x |  | x | x | x | x | x | x | x | x | x | x | x | x | 27 of 30 | 30 of 30 |
| `quote` | x | x | x |  | x | x | x | x | x | x | x | x | x | x | x | x | 26 of 29 | 29 of 29 |
| `faq` | x | x | x | x | x | x | x | x | x | x | x | x | x | x | x | x | 28 of 31 | 34 of 34 |
| `image_gallery` | x | x | x | x | x | x | x | x | x | x | x | x | x | x | x | x | 31 of 34 | 40 of 40 |
| `product_tabs` | x | x | x | x | x | x | x | x | x | x | x | x | x | x | x | x | 27 of 30 | 35 of 35 |
| `brand_showcase` | x | x | x |  | x | x | x | x | x | x | x | x | x | x | x | x | 30 of 33 | 33 of 33 |
| `rich_text` | x | x | x |  | x | x | x | x | x | x | x | x | x | x | x | x | 26 of 29 | 29 of 29 |
| `compare_products` | x | x | x |  | x | x | x | x | x | x | x | x | x | x | x | x | 30 of 33 | 33 of 33 |
| `content_columns` | x | x | x | x | x | x | x | x | x | x | x | x | x | x | x | x | 29 of 33 | 42 of 42 |
| `trending_searches` | x | x | x | x | x | x | x | x | x | x | x | x | x | x | x | x | 26 of 30 | 32 of 32 |
| `container` | x | x | x | x | x | x | x | x | x | x | x | x | x | x | x | x | 30 of 33 | 54 of 54 |
| `content_tabs` | x | x | x | x | x | x | x | x | x | x | x | x | x | x | x | x | 23 of 26 | 28 of 28 |
| `recently_viewed` | x | x | x |  | x | x | x | x | x | x | x | x | x | x | x | x | 27 of 30 | 30 of 30 |
| `app_download` | x | x | x |  | x | x | x | x | x | x | x | x | x | x | x | x | 28 of 31 | 31 of 31 |
| `social_links` | x | x | x |  | x | x | x | x | x | x | x | x | x | x | x | x | 24 of 27 | 27 of 27 |
| `price_tiles` | x | x | x | x | x | x | x | x | x | x | x | x | x | x | x | x | 24 of 27 | 31 of 31 |
| `custom_html` | x | x | x |  | x | x | x | x | x | x | x | x | x | x | x | x | 21 of 24 | 24 of 24 |
| `section_heading` | x | x | x |  | x | x | x | x | x | x | x | x | x | x | x | x | 27 of 30 | 30 of 30 |
| `button_group` | x | x | x | x | x | x | x | x | x | x | x | x | x | x | x | x | 24 of 27 | 30 of 30 |
| `newsletter` | x | x | x |  | x | x | x | x | x | x | x | x | x | x | x | x | 23 of 26 | 26 of 26 |
| `divider` | x | x | x |  | x | x | x | x | x | x | x | x | x | x | x | x | 24 of 27 | 27 of 27 |
| `spacer` | x | x | x |  | x | x | x | x | x | x | x | x | x | x | x | x | 14 of 16 | 16 of 16 |
| `footer_columns` | x | x | x | x | x | x | x | x | x | x | x | x | x | x | x | x | 6 of 8 | 26 of 26 |

The numbers above are the steps of the first table in their order. "Settings changed" is what could be changed in one arrangement: a setting that belongs to another arrangement is hidden there, and the second table tries it where it belongs.

## Only on the website

- `main_menu`: the app draws its own navigation chrome
- `footer_columns`: the app draws its own navigation chrome

The editor marks these in the list, in the library and in the inspector.

## What did not pass

Nothing failed in the runs above.

## Not looked at

- A physical phone or tablet, Safari and Firefox. The runs use Chromium at the sizes of a desk, a tablet and a phone.
- The apps drawing the components themselves. The studio's app preview is the website's drawing at the size of a phone; the customer app has tests of its own.
- Real photographs, films and prices. The test shop has test products and the placeholders that come with the themes.
- Screen readers. Names, keyboard use and focus are checked, how it sounds is not.
- The Arabic of the editor and of the ready-made themes, as a native reader reads it.
- What customers of a second country see after publishing for it alone. The run publishes for one shop; the film shows the editor changing from one country's theme to another's.
- Each single value of `main_menu` and `product_signs` beside the shop without it. The editor was used on both by hand and what they set was found on the list of products; the PHPUnit tests above cover the values.
