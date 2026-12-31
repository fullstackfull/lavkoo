# GCC-20 — What the platform owner can do from the phone, function by function

The list is the owner's, of 2026-12-25 (sections 14 and 15 of the directive on the beauty platform, its themes and its mobile administration). Each function is **there already**, **added** in this change, or
**waits for the owner**, with the route that answers it. The contract of every route is in [GCC-20-PLATFORM-ADMIN-API.md](./GCC-20-PLATFORM-ADMIN-API.md); paths are under `/api/platform-admin/v1`.

## Monitoring

| Function | State | Where |
|---|---|---|
| All markets at a glance; one market's dashboard | There already | `GET /overview?market=all`, `GET /overview?market=KW` |
| Sales reports, revenue, financial reports to read | There already | `GET /reports` |
| Orders, inventory, vendors | There already | `GET /orders`, `GET /returns`, `GET /inventory`, `GET /products`, `GET /sellers` |
| Customer activity, within privacy | There already, as counts | `GET /reports`, `GET /overview`. No route names a customer, and which personal data a phone may show is a decision not taken |
| Alerts | There already | `GET /alerts`, `GET /alerts/{id}` |
| System health, state of the integrations | There already | `GET /health`, `GET /logistics`, `GET /configuration` |
| Audit trail | There already | `GET /audit-logs` |

## Daily management

| Function | State | Where |
|---|---|---|
| Add and edit products of the platform | **Added** | `GET /own-products`, `POST /own-products` (hidden, no price, no stock), `POST /own-products/{id}/words`, `/details` (code, category, unit, least quantity) |
| Content and pictures of products | **Added** | `POST /own-products/{id}/words`, `/pictures`, `/visibility`. Removing a picture stays on the web |
| Price, discount and stock of a product | **Added**, allowed by the owner on 2026-12-26 | `GET /own-products/{id}/figures`, `POST /own-products/{id}/price`, `/stock`. The stock never goes below what is held for orders. Tax and cost stay on the web |
| Commercial content, banners | **Added** | `GET /banners`, `POST /banners` (hidden), `POST /banners/{id}/words`, `/picture`, `/visibility`. A banner that also runs in a market the operator does not see is read only |
| Marketing campaigns | **Added** as drafts | `GET /campaign-drafts`, `POST /campaign-drafts`. Starting one is a publication and stays on the web |
| Coupons | **Added** | `GET /coupon-drafts`, `POST /coupon-drafts` (one kind, borne by the platform, switched off); since the owner's decision of 2026-12-26 `GET /coupons`, `POST /coupons/{id}`, `POST /coupons/{id}/state` |
| Offers and sets of products | **Added**, allowed by the owner on 2026-12-26 | `GET /offers`, `POST /offers`, `POST /offers/{id}`, `/products`, `/state`; the same for `/product-sets`, which an operator of every market writes. The deal of the day and the clearance sale stay on the web |
| Switching a campaign on | **Waits for the owner** | It puts a campaign over a page customers see. The decision of 2026-12-26 names offers, sets and coupons |
| Support tasks | There already, and **added** | Assigning: `POST /support-issues/{id}/assignee`. Opening and closing: `POST /support-issues/{id}/status` |
| Reading and answering what a customer wrote | **Waits for the owner** | The phone shows no word of a customer; answering needs reading. It is a decision about personal data |
| Orders, and their daily steps | **Added** as far as "out for delivery" | `GET /orders/{id}/step`, `POST /orders/{id}/step` |
| Delivered, cancelled, returned, failed | **Waits for the owner** | Each settles money, points or stock, or gives money back |
| Review of vendors | There already | `GET /sellers`, `POST /seller-task-approvals`. Approving or suspending a shop is a permission and stays on the web |
| Following the stock | There already | `GET /inventory`, `POST /stock-reviews`. Nothing in the panel or here closes a review that was asked for (`platform_stock_reviews.closed_at` has no writer): found, not changed |
| Operational notes | There already | `GET` and `POST /market-notes` |
| Local operational settings that are not sensitive | There already | `GET` and `POST /market-settings`: the three named ones |
| Operational notifications | There already for the operator; **waits for the owner** for others | The alerts can be told to the operators' phones (off until the owner names severities and a project). No service sends one to customers or sellers without new rules |
| Preview of a market | **Added** | `GET /theme-preview`: the market's shop with its draft |
| Readiness of a country | **Added**, to read | `GET /market-readiness`. Opening or closing one is not on the phone |

## Themes

| Function | State | Where |
|---|---|---|
| The current theme of each market; choosing a market | **Added** | `GET /themes`. The markets come from the server, whichever they are |
| Preview of the home page, of a theme, before publishing | **Added** | `GET /theme-preview?version=` |
| Preview of the ready-made templates | **Added** on 2026-12-26 | `GET /theme-starts`: the picture, the pages and what would be left out of each. Once it is a draft it is previewed like any other |
| Creating a draft | **Added** | `POST /theme-draft`; and since 2026-12-26, for a market without a theme of its own, `POST /theme-starts`: from a ready-made theme, or from the theme of another market of the operator |
| Pictures of the banners, texts, links | **Added** | `GET /theme-sections/{id}`, `POST /theme-sections/{id}/words`, `GET` and `POST /theme-pictures` |
| Choosing, showing, hiding and ordering sections | **Added** | `GET /theme-draft`, `POST /theme-draft/order`, `POST /theme-sections/{id}/visibility`. Since 2026-12-26 a ready-made section is added with `GET` and `POST /theme-parts`; removing a section stays in the Theme Studio |
| Colours within the brand; some of the glass and the motion | **Added** | `GET` and `POST /theme-look`. A pair of colours nobody could read is refused |
| Versions | **Added** | `GET /theme-versions`, and `POST /theme-versions` to keep the draft under a name. Undo and redo of the draft: `POST /theme-draft/step` |
| **Publishing a theme, or bringing a version back** | **Added**, allowed by the owner on 2026-12-26 | `GET` and `POST /theme-publication`, `POST /theme-versions/{id}/restoration`: a capability each, an explicit confirmation of what is replaced, a second factor proved within two minutes, the line of the trail |

## What was added on 2026-12-26

A review of the administration against sections 13 to 16 and 20 of the owner's directive found three things missing. No new authorisation is claimed for them here: each is a function the directive lists, at level 2,
and what it leaves to the owner is still in the questions below.

| | |
|---|---|
| Three acts, a capability each | `banner_pictures` puts a new picture on a banner, `theme_starts` starts the first draft of a market that has no theme, `theme_additions` adds a ready-made section to a draft. All three are in `PlatformAdminGrant::NOT_GIVEN_BY_DEFAULT`, so no grant that exists has them |
| Two reads | `GET /theme-starts` and `GET /theme-parts`, under `themes`. What fits a picture (`guide`) is told with the banners, the products and the sections, from `config/media-specifications.php` |
| The same refusals as their neighbours | A fresh second factor, the limit of acts, the market, the employee's role at the panel, the line of the trail |
| One engine | `StarterThemeLibrary`, `ThemeCopyToMarket` and `ThemeParts`, which the panel uses |

**One thing the copier does is held back here.** A copy of a main banner or of a popup has a place of its own on the site, so it would be shown in the new market before anybody published its theme. On a request that
may change a draft alone the copy is a theme's banner, and a banner is never shared between the two markets, whatever `gcc.storefronts.themes.copy.banners` says. The panel is as it was.

Held by `PicturesFromThePhoneTest`, `ThemeStartsAndPartsFromThePhoneTest`, `DailyManagementIsScopedAndAuditedTest` and `DailyManagementContractFixturesTest`.

## What the owner allowed on 2026-12-26

Publishing a theme and bringing a version back, prices and stock, offers, sets of products and coupons. Section 5c of the API document is the contract. In short:

| | |
|---|---|
| Nineteen capabilities, one for each act | All in `PlatformAdminGrant::NOT_GIVEN_BY_DEFAULT`: no grant that exists has one |
| What the person saw travels with the act | A price, a stock, a version or a row that changed meanwhile is refused with what stands now, and nothing is written |
| The weighty four | Price, stock, publishing, bringing back: a second factor proved within `GCC_PLATFORM_ADMIN_WEIGHTY_STEP_UP_MINUTES`, and the old and the new figure in the trail |
| The panel's services | `PostedProductFigures` with `PriceChangeRecorder`, `InventoryService`, `ReservationService`, `CouponService`, `CollectionRuleRegistry`, `ThemeManager`, `PublishValidator` |

Held by `ProductFiguresFromThePhoneTest`, `OffersFromThePhoneTest`, `ThemePublicationsFromThePhoneTest` and `DailyManagementIsScopedAndAuditedTest`.

## What the owner is asked

1. May a theme be **published** from the phone, and does a second person confirm it? **Answered on 2026-12-26: yes**, with an explicit confirmation, a fresh second factor and the trail. No second person was asked for.
2. May a **price** or a **stock count** of a platform product be changed from the phone, and within which limit? **Answered on 2026-12-26: yes**, within the rules in force and never past what is held for orders. No other limit was named.
3. May an order be marked **delivered**, or **cancelled**, from the phone?
4. May a **coupon** or a **campaign** be switched on from the phone? **Answered on 2026-12-26: yes** for coupons, offers and sets of products. A campaign was not named and stays on the web.
5. May the phone show **what a customer wrote** to support, and answer it?
6. Should the phone send **notifications** to customers or sellers, and which?

3, 5 and 6 are open. Until each is answered, the function is on the web and the phone says so by not offering it.

**Added with the package "running the shop from the phone" (SEL-04).** The owner ordered 3 and 5 built: each behind a permission of its own that is off as shipped, with a confirmation and a fresh second factor. Appointing a rider and confirming a transfer were allowed with them.
Refund decisions stay out, and so does cancelling a paid order, which is one. Section 5d of the API document is the contract. 6 is still open.
