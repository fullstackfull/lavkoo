# LAVKOO: the whole transformation of the look, and Theme Studio Pro

The one page that says what was built, where it lives, what was measured and what is still open.
Branch `feature/lavkoo-theme-studio-v2` in `lavkoo` and `lavkooapp`, `feature/lavkoo-seller-signature-glass` in `lavkooappseller`. Nothing is merged, published, deployed or switched on.

## Where it stands

| Phase | State | Read more |
|---|---|---|
| 1 Feature preservation | done: a baseline of every page, control and route, and a test in each repository that names whatever is lost | [FEATURE_PRESERVATION.md](FEATURE_PRESERVATION.md) |
| 2 Design system | done: one contract of tokens, three levels (customers, administration, daily selling) | "Three levels of one look" below |
| 3 Website | done | "The website" below |
| 4 Customer app | done, pull request 38 of `lavkooapp`, all its checks green, Android built and walked through on an emulator; a real phone is not | `docs/theme-v2/STATUS.md` of `lavkooapp` |
| 5 Administration and seller panels | done | "The panels" below |
| 6 Seller app and platform admin | done, pull request 33 of `lavkooappseller`, all its checks green | `docs/SIGNATURE_GLASS_STATUS.md` there |
| 7 Theme Studio Pro and the components | done | [THEME_STUDIO_PRO.md](THEME_STUDIO_PRO.md) |
| 8 Six ready-made themes | done | [STARTER_THEMES.md](STARTER_THEMES.md) |
| 9 Pictures and motion | done | [THEME_STUDIO_PRO.md](THEME_STUDIO_PRO.md) |
| 10 Acceptance of the builder | done in a browser: 60 of 60 components through every step; what was not looked at is listed there | [BUILDER_ACCEPTANCE.md](BUILDER_ACCEPTANCE.md) |
| 11 Regression and devices | automatic part done; a real phone and an iOS build are not | "Tests", "What only an outside test can close" |
| 12 Handover | this page | |
| 13 Beauty platform | built on top of this branch: a ready beauty shop, sections around the shop's own pages, picture guidance, one look in the website and the app | [BEAUTY_PLATFORM.md](BEAUTY_PLATFORM.md) |

**A release of this branch shows the new look at once**, on every market and in both panels, whether or not anybody opens the studio: a stored version without a look is drawn in Signature Glass.
Nothing stored is rewritten or deleted. The way back is the previous release, or, for the shop, the starter theme Classic.

**What did not change**: payment, orders, money, refunds, wallet, loyalty, stock, shipping, tax, signing in, permissions, the life of a market, integrations and the owning companies. No route was
renamed or lost its guard, except the ones named in the preservation test with their reason.

## Three levels of one look

Forest `#053522`, ivory `#F7F4EA`, sand `#C9A77E`, sage `#C7D3C2`, rose `#D9A3AD`, Tajawal and Montserrat, the official logo and the double O.

| Level | Where | How glass is used |
|---|---|---|
| Signature Glass | website, customer app | the bars, open menus and the caption of the first screen; cards are solid with a glass edge |
| Professional | administration and seller panels, platform admin | the frame of the page only; tables, amounts and forms lie on solid ground |
| Operational | point of sale, seller app | none under anything that is read or typed |

## The website

Every page has another layout, not only other colours. Before (`main`) on the left, after on the right.

| Pages | What is different | Before and after |
|---|---|---|
| Home, header, footer | a floating bar that stays while the page scrolls, one first screen with its caption on glass, categories as pictures, shelves with a title that leads | [desk](screenshots/before-after-home-desktop.webp), [phone](screenshots/before-after-mobile.webp) |
| List, search, categories, brands, shops, offers | filters in one column or a sheet, cards with one price line and one button, letters for brands | [list](screenshots/before-after-products-desktop.webp), [brands](screenshots/before-after-brands-desktop.webp), [shops](screenshots/before-after-sellers-desktop.webp) |
| Product | the picture keeps its place, price and choice beside it, a bar for buying that stays | [product](screenshots/before-after-product-desktop.webp) |
| Cart, address, payment, thanks | three steps, the sum beside them, payment as rows of one kind | [cart](screenshots/before-after-cart-desktop.webp), [paying](screenshots/before-after-payment.webp) |
| Account, orders, order, wallet, points, addresses, wish list, coupons, tickets, messages, returns | one sidebar, how far an order has come, money in its own panel, messages as people and conversation | [account](screenshots/before-after-account-desktop.webp), [orders](screenshots/before-after-orders-desktop.webp), [order](screenshots/before-after-order-details-desktop.webp), [wallet](screenshots/before-after-wallet-desktop.webp), [addresses](screenshots/before-after-addresses-desktop.webp), [messages and returns](screenshots/before-after-messages-and-returns.webp) |
| Sign in, new password, joining as a seller | numbered steps, one card, a scene of the brand | [joining and the journal](screenshots/before-after-joining-and-journal.webp) |
| Contact, questions, pages of the business, journal | one reading column, questions that open | [contact](screenshots/before-after-contact-desktop.webp), [questions](screenshots/before-after-questions-desktop.webp) |
| Not found, faults, maintenance | one calm card; no page says more than it should | [not found](screenshots/web-not-found.webp) |

More of the phone: [joining, messages, returns](screenshots/before-after-more-pages-mobile.webp).

Films, each of the real page: [the header while scrolling](recordings/header.mp4), [the bar at the foot of a phone](recordings/bottom-navigation.mp4), [a product's picture travels to its page](recordings/product-image.mp4),
[putting something into the cart](recordings/add-to-cart.mp4), [light and dark](recordings/light-and-dark.mp4).

## The panels

Every page of the administration (253 addresses) and of the seller's panel (84), and the Seller Center, stands in the same frame: a forest rail of areas, a menu that is searched by name, a glass bar, and
one page on solid ground. Names, addresses, fields and the rules behind them are the ones there were.

| Pages | What is different |
|---|---|
| Both dashboards | what has to be done next comes first (orders by stage, what needs attention, the wallet as a ledger); it was a wall of equal tiles |
| Lists of orders, products, people, coupons, refunds, transactions | one bar with search, filters and export, stages as chips with their number, actions that stay in sight while the columns move under them, an empty state that says what to do |
| Order details | the goods and the sum lead; payment, delivery and the customer stand beside them in the order of the work |
| Product editor and long settings | an index "On this page" at the side and one bar for saving |
| Thirty pages of a form over its list | the form stands beside the list |
| Roles, settings, withdrawals | titles at the side of their fields, rights in rows by what they belong to |
| Point of sale | large pictures and prices, the bill beside them in view, the same three buttons in the same place |
| Inbox and support tickets | people beside the conversation; a ticket shows its subject, which the list did not |
| Reports, analytics, monitoring, developer portal | figures in a strip, charts in the colours of the brand, dark included |
| Signing in, staff, forgotten password | one page of entry; it was six pages with 900 lines of their own styles and fonts from outside |

Pictures, before on the left: [administration](screenshots/panels/admin-dash.webp), [the same in the dark](screenshots/panels/admin-dash-dark.webp), [on a phone](screenshots/panels/admin-dash-phone.webp),
[orders](screenshots/panels/admin-orders.webp), [an order](screenshots/panels/admin-order.webp), [products](screenshots/panels/admin-products.webp), [the product editor](screenshots/panels/admin-product-add.webp),
[customers](screenshots/panels/admin-customers.webp), [settings](screenshots/panels/admin-settings.webp), [a report](screenshots/panels/admin-report.webp), [point of sale](screenshots/panels/admin-pos.webp),
[the seller's dashboard](screenshots/panels/vendor-dash.webp), [in Arabic](screenshots/panels/vendor-dash-ar.webp), [their orders](screenshots/panels/vendor-orders.webp); the others lie in `screenshots/panels/`.
Films: [the administration](recordings/panel-admin.mp4), [the seller's panel](recordings/panel-vendor.mp4).

Each of those addresses was opened by a browser in English and in Arabic, in light and in the dark, 1440 and 390 wide: what is written too pale, what runs over the edge, what fails in the script and what answers
other than 200 was read by the machine and repaired. Pages of an add-on that is not in this repository (Auction) could not be opened.

**Still in English in the Arabic panel**: the explanations of Monitoring and Telemetry (about 1,580 lines for whoever runs the server), and texts of the Auction add-on, which is not in this repository. They were in English before.
Some 2,600 lines that were in English, or translated word for word ("the wise system" for "per order"), are Arabic by meaning now: the daily pages, analytics, integrations, and what the platform answers when something succeeds or fails. They wait for the native reader like the rest.

## Theme Studio Pro

60 components in one registry, a definition and a view for each: a new one appears in the library, the inspector, the checks before publishing and the playground by itself.

| | Number |
|---|---|
| Components that went through the editor by hand of a browser, every step | 60 of 60 |
| Settings offered over all of them; kinds of cards, and their settings | 1,743; 25, with 144 |
| Settings without any effect: desk, tablet, phone, dark, app, motion, each arrangement, footer | 0 in all eight passes |
| Settings withdrawn because they did nothing where they were offered | 13 |
| Hostile values sent to every component (script, markup, style, addresses) | 59 of 59 drawn clean; the row that stands for the page itself takes no text |
| Screens of the studio read by axe-core in both languages; walks by keyboard alone | 22 without a finding; 6 |

The result of each component is in [BUILDER_ACCEPTANCE.md](BUILDER_ACCEPTANCE.md). Film: [from a ready-made theme to publishing and back](recordings/studio-design-to-publish.mp4) (82 seconds: choose a theme, add a section, change
pictures, colours and motion, reorder, copy, save, change the country, look at it as the app, publish on test data, restore). Pictures: [the editor](screenshots/studio-editor.webp), [the library of components](screenshots/studio-components.webp),
[the pictures](screenshots/studio-media.webp), [the playground](screenshots/studio-playground.webp), [the six themes](screenshots/starter-themes.webp), [before and after](screenshots/before-after-theme-builder.webp).

Where the customer app cannot follow a setting (a row on a phone has no arrows, for example), the editor says so beside it, with the reason.
The switch of the country appears in the editor when `GCC_STOREFRONTS_ENABLED` is on and more than one country is open; a theme of its own for each country needs `GCC_STOREFRONT_THEMES`. Neither was switched on.

## Performance

Lab only: headless Chromium in one container, the same machine and the same sample data for both. "Phone" is 390 by 844 with the processor slowed four times and about 1.6 Mbps with
150 ms. "Before" is `main`. "After" is this branch on 2026-12-25 with nothing else running, the median of seven loads. INP is the slowest answer to a few scripted taps, not a field value.

| Page | LCP before | LCP after | CLS before | CLS after | INP before | INP after | Weight before | Weight after |
|---|---|---|---|---|---|---|---|---|
| Home, desktop | 1068 ms | 616 ms * | 0.037 | 0.000 | 24 ms | 72 ms | 2031 KB | 1343 KB |
| Home, phone | 10716 ms | 2368 ms | 0.000 | 0.006 | 56 ms | 48 ms | 2145 KB | 1187 KB |
| Products, desktop | 624 ms | 492 ms | 0.000 | 0.001 | 24 ms | 32 ms | 1994 KB | 1244 KB |
| Products, phone | 3104 ms | 2408 ms | 0.000 | 0.000 | 24 ms | 32 ms | 2327 KB | 1161 KB |
| Product, desktop | 652 ms | 532 ms | 0.000 | 0.001 | 16 ms | 48 ms | 1604 KB | 1103 KB |
| Product, phone | 2816 ms | 2240 ms | 0.000 | 0.000 | 40 ms | 24 ms | 1930 KB | 976 KB |

\* The browser names no largest paint on this page, so this is the moment the opening picture is painted, the median of three loads.

Read with care:

* The targets (LCP 2.5 s, CLS 0.1, INP 200 ms) are met on every line. The phone's list and home page are the closest to theirs: single loads of the home page read up to 2.63 s, and any load on the same machine moves them past 2.5 s.
* The last measurement found a step back made by the redesign itself: the list had gone from 2.40 s to 3.05 s, because the second row of products became the largest thing on the screen and was asked for last.
  The opening picture of the home page was also painted at 3.1 s while the browser reported the logo at 2.2 s. Both are now asked for with the style sheets.
* The home pages do not show the same sections in both looks, so their difference is of two pages, not of one style. The list and the product are the fair comparison.
* A tap is answered later than before on most desktop pages. That is the price of the glass, and it stays under the target.
* No real phone and no field data were at hand. Safari and Firefox were not run.

## Accessibility

axe-core with the rules of WCAG 2.2 AA over 33 pages of the shop, light and dark, on a desk and on a phone (132 loads). It found nine kinds of faults on pages laid out last (states of an order too pale, buttons and
fields without a name); all are repaired and those pages were read again without a finding. The pages of both panels were read the same way, also for buttons whose spoken name differs from what is written on them; those that did are repaired. A machine finds only part of what matters: nobody has yet used the shop with a screen reader.

## Tests

| What | Result |
|---|---|
| Nothing lost | `TheRedesignLosesNoFunctionTest`: every page of both panels and the shop against `main`; what was replaced on purpose is listed there with its reason |
| Whole purchase, `main` and this branch side by side, each on its own test database | same cart, coupon, shipping and address: 134.00 less 11.70 less 12.23 plus 15.00 is 125.07 on both, and the same order at the end. Again on the size of a phone |
| The studio, the look and the pages | `tests/Feature/Theme`, `tests/Feature/Web`, `tests/Unit/Theme`, `tests/Unit/Architecture`: 1,089 passed on the last code; 208 skipped, because they need a database server and run in CI |
| Signing in, cart, checkout, coupons, loyalty, money, till, refunds, reports, shipping, wallet, stock, permissions, seller API | 7,917 passed, 68 skipped for the same reason |
| Payments, accounting, marketplaces, sales channels, migrations, security and all unit tests | payments, accounting, marketplaces, migrations and concurrency: 7,370 passed here with no failure before this page was written; the sales channels, security and the unit tests are left to CI |
| The rest of the PHP suite | run in groups on this branch; what failed was a test that named an old markup or an old line, and it was written anew without asking for less. The complete suite runs in CI for every push |

## Faults of before, found on the way

Not of the look, so none is hidden in this change.

| Fault | State |
|---|---|
| The first conversation of a customer's messages stayed empty when a shop and its seller have different numbers | repaired with a test in pull request 265 |
| A set of products (`bundle`) was written with a discount the basket did not take off | the basket takes it off, on the shop's own products, whenever it holds the whole set: basket, coupon, tax, payment, order, edit of an order and refund (`app/Services/Checkout/BundleDiscount.php`). **Needs a decision**: a seller's product in a set keeps its own price, because nobody has decided who pays for that discount |
| `/product-compare/index` answers 500: the theme in service has no such page | open, needs a decision: build the page or close the address |
| `/account-address-add` answers 500 for the same reason, also when an address of somebody else is opened for editing (nothing of it is shown) | open |
| `/vendor/auth/registration/index` answers 500 on an installation without the five settings of that page | open |
| The last step of an order answers 500 on an installation without a mail setting | open |
| The page of reviews of an order declares one name twice in its script; harmless | open |
| `/admin/pages-and-media/vendor-registration-settings/*` and `/admin/business-settings/inhouse-shop/setup` answer 500 on an installation without their settings rows, `/admin/report/vendor-tax-report` without a shop in the address, `/admin/third-party/sms-module` without the row of Firebase | open |
| On devices with touch, `common-script.js` calls a tooltip of Bootstrap 4 that is not loaded; the error stops nothing that was seen | open |
| The app never received the customers' reviews and the questions of a section, and a theme's own values for the app were written over by the shared ones | repaired here with a test (`TheAppIsSentWhatTheWebsiteReadsFromTheShopTest`) |
| About 1,290 texts of the administration, and answers customers read, had no Arabic | written in this change, for a native reader to confirm |

## Arabic

[ARABIC_REVIEW.md](ARABIC_REVIEW.md): what was reworded, the words in use, and the choices left to the owner. **No native reader has read it yet**, and R5 stays open until one does. To be read first among
the new ones: "الطلب في الطريق", "تجهيز الطلب للشحن", "معتمد", "التذييل", "البائعون", "رقم الطلب أو البريد غير صحيح".

## Putting it on the server

Nothing here deploys anything. When the owner decides to:

1. **Read the check "What this change asks of a deployment"** of the pull request.
2. **Build the package** with `scripts/deploy/build-overlay.php --base=<what the server runs> --head=<the release>` and `--outside=public` after reading what lies there (the pictures, styles and scripts of the look).
   This branch deletes no file, so a package holds all of it.
3. **Back up, install, run the one migration**, `2027_03_23_100000_create_theme_saved_parts_table`: it adds one table and touches nothing else. Until it has run, keeping a section for the team is not
   offered and everything else works. Then `php artisan optimize:clear`, as `docs/gcc/RELEASE_PATH_BEYOND_THE_OVERLAY.md` describes.
4. **Look at the shop and both panels**: home, list, product, cart, payment and an order, light and dark, on a phone and a desk; a day of work at the point of sale.
5. **The ready-made themes** are added as drafts from the panel, or with `php artisan theme:starters KW` (writes nothing) and `--apply`.
6. **Way back**: install the previous package and clear the caches. No data has to be restored; the table may stay.

**Why "Deployment overlay" is red, here and on every pull request.** That check does not judge this change. It packs everything between the commit the pilot server runs (`698aa1e`, of 2026-11-06) and the pull
request, and refuses because files deleted since then, `composer.json`, `composer.lock` and folders outside the application cannot be installed by copying. Its refusal is true and it stays as it is: neither the
check nor its base was touched. It turns green when the server is brought up to date and `PILOT_BASELINE` is set to that commit, a production step for the owner. It is recorded in
`docs/gcc/OWNER_DECISION_REGISTER.md`, section 0, row 12.

## What only an outside test can close

* A real phone, Android and iPhone: the smoothness of glass and motion, the camera of the barcode reader, a Bluetooth printer.
* An iOS build, which needs macOS and the owner's signing.
* Safari and Firefox.
* A native Arabic reader (R5), and somebody who uses a screen reader.
* Real photographs: the sample products are drawn pictures.

## Known limitations

* The text of a banner that is linked from Banner Setup has one language and wins over the text of the slide, as before.
* A browser without `backdrop-filter` gets solid panes, and one without cross-document transitions simply changes pages.

## Commits and checks

| Where | Pull request | State on 2026-12-25 |
|---|---|---|
| The platform | https://github.com/fullstackfull/lavkoo/pull/264 | its checks list the result for each push; `Deployment overlay` stays red until the pilot server is updated, see "Putting it on the server" |
| The customer app | https://github.com/fullstackfull/lavkooapp/pull/38 | its own `docs/theme-v2/STATUS.md` holds the numbers |
| The seller app and the platform admin | https://github.com/fullstackfull/lavkooappseller/pull/33 | `1a8a4b418`, 5 of 5 green |
| A fault of before: the first conversation | https://github.com/fullstackfull/lavkoo/pull/265 | apart from this change |

Compared with `main` at `d35f843a0` (platform), `d55d8b9` (customer app) and `05c7655` (seller app).

## What was studied, and what was done with it

Reference: `ecommerce-vendor`, branch `feat-storefront-glass-home` (identical to `stage`); `perf-efficiency-pass`, `perf-leftovers` and `fix-vendor-test-findings`
were read for what they change in the storefront only. No file, name, colour, key, text or rule of it was copied.

| Reference file or feature | What LAVKOO had | Decision |
|---|---|---|
| `styles_glass`, `styles_glass_pages`, `styles_glass_product` | Bootstrap 4 theme, plain cards | **Adapt.** The idea of one glass pane with a body, an edge and a gloss; rewritten as mixins driven by typed tokens (`_base.scss`) |
| `scripts_glass`: header that gathers, lite mode, hero turns, rise on arrival | sticky header, slider | **Adapt.** Header gathers with transform alone; weak devices get solid panes; the pointer-leaning hero is skipped (cost without meaning) |
| `header_glass`, `preference_toggles` | header with search, cart, account, language | **Improve.** The markup and every route of it stay; light and dark added |
| `page_motion`, `page_motion_styles` | none | **Adapt.** Cross-document view transitions and one travelling product photo; the header is named only while pages change, or its glass stops blurring |
| `opening_script`, `opening_styles`, `pages_script`, `browsing_script` (pages opened inside pages, prefetch) | full page loads | **Skip.** They keep pages of the shop in memory. Cart, price, country and session belong to the server here, and a kept page could show an old one |
| `view_memory` | none | **Adapt.** Only the light or dark choice, in `localStorage`; never currency, language or account |
| `home.blade`, `home_hero`, `home_rails`, `home_blocks`, `home_brands`, `home_promises` | section registry of the theme engine | **Reuse ours.** The sections, their schedule and markets exist; they gain the new look and three settings each |
| `product_card`, `gallery`, `buy_bar`, `actions`, `quick_view` | product card, gallery, quick view | **Improve.** Same markup and handlers; sticky buying bar and press feedback added |
| `ThemeEngineService`, `ThemeStarterPresets` | themes, versions, revisions, per-surface publishing, schedule, rollback | **Reuse ours**, which does more; its many themes become one |
| `WcagContrastValidator` | `PublishValidator` | **Improve.** Contrast of the look, light and dark, over glass, is checked before publishing |
| `ThemeStudioPage`, `theme-studio.blade` (Filament) | Theme Builder and App Builder | **Improve ours.** Filament is not brought in |
| `QuickEditSlots`, `quick_slot`, `quick_edit_assets` | click on a section selects it | **Adapt.** Empty places and "+" are put into the preview frame by the editor's script, so a visitor's page never carries them |
| `StorefrontContent`, `StorefrontBasicsPage` | business pages and settings | **Skip** |
| `perf-*` branches | own caches | **Skip** the page cache; keep the habit of sizes, lazy images and deferred scripts |

## How it works

* `app/Services/Theme/Experience/` holds the contract: every value has a group, a type, bounds and a default. A value it does not know, or out of bounds, is refused
  when it is saved and ignored when it is drawn. No text of a setting ever reaches the page as CSS, HTML or script.
* A look is stored sparse under `settings.experience` of a version: the changed values, and `app` for what differs in the customer app. A value that is
  absent is inherited: defaults, then the shared brand, then the market, then the app.
* The website receives typed custom properties and `data-lk-*` attributes; the app receives `tokens.experience`, beside the older `colors`, `typography` and `layout`, which
  are filled from the look so an app of an older build keeps working. The shape is in [experience-contract.json](experience-contract.json).
* Motion has four levels, one spelling everywhere: `off`, `subtle`, `elegant`, `enhanced`. The device's reduced motion wins over the theme.
* The studio edits a draft only. Undo and redo are kept for the draft on the server; a drag of a slider is one step.

## Decisions

* **Glass is live in few places** (header, bottom bar, open menus, the hero caption). Cards are solid with a glass edge, so a list of products costs no blur.
* **Prices, totals, payment and forms sit on solid surfaces.**
* **Pages are not kept or prefetched**, for the reason above.
* **The first publish of a storefront puts its theme in service**; from then on another theme takes its place only when somebody says so. A design from a file or from another market becomes a
  draft of that market's own theme, or a theme of its own where that is asked for.
* **The picture of the hero is framed in the studio**: how it fills its place, and the point that always stays in view, on every width.
* **The scoped employee** could not reach the studio's own controller; it now stands in the list of theme screens, behind the same market check as the builder.
* **A market follows the look of the brand only while it chose nothing itself.** A market with colours or measures of its own in the older settings stays as it is when another market
  publishes a look, until somebody chooses a look for it. While a look is worn, the older form shows those fields locked.
* **No migration** was needed.


The look is compiled by `scripts/build-look.sh` and its result is committed, so a release installs files and builds nothing.
