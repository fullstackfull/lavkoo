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
| Add and edit products of the platform | **Added**, without price and stock | `GET /own-products`, `POST /own-products` (hidden, no price, no stock), `POST /own-products/{id}/words` |
| Content and pictures of products | **Added** | `POST /own-products/{id}/words`, `/pictures`, `/visibility`. Removing a picture stays on the web |
| Price, stock, tax and discount of a product | **Waits for the owner** | A price is money and a stock count is what is sold against; neither is trivially safe on a phone. Needs: who may, a limit of the change, and whether a second person confirms |
| Commercial content, banners | **Added** | `GET /banners`, `POST /banners` (hidden), `POST /banners/{id}/words`, `/visibility`. A banner that also runs in a market the operator does not see is read only |
| Marketing campaigns | **Added** as drafts | `GET /campaign-drafts`, `POST /campaign-drafts`. Starting one is a publication and stays on the web |
| Offers and coupons as drafts | **Added** for coupons | `GET /coupon-drafts`, `POST /coupon-drafts`: switched off, and the checkout knows no code that is. One kind, borne by the platform |
| Switching a coupon or a campaign on | **Waits for the owner** | It gives money away. Needs a capability of its own and, perhaps, a second person |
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
| Preview of the ready-made templates | On the web | They are installed there; a version installed as a draft is previewed here like any other |
| Creating a draft | **Added** | `POST /theme-draft` |
| Pictures of the banners, texts, links | **Added** | `GET /theme-sections/{id}`, `POST /theme-sections/{id}/words`, `GET` and `POST /theme-pictures` |
| Choosing, showing, hiding and ordering sections | **Added** | `GET /theme-draft`, `POST /theme-draft/order`, `POST /theme-sections/{id}/visibility`. Adding a new section stays in the Theme Studio |
| Colours within the brand; some of the glass and the motion | **Added** | `GET` and `POST /theme-look`. A pair of colours nobody could read is refused |
| Versions | **Added**, to read | `GET /theme-versions`. Undo and redo of the draft: `POST /theme-draft/step` |
| **Publishing a theme, or bringing a version back** | **Waits for the owner** | GCC-20 does not authorise it, and the directive says to ask. What it would need: a capability of its own, the explicit confirmation, a fresh second factor, the line of the trail, and whether a second person approves |

## What the owner is asked

1. May a theme be **published** from the phone, and does a second person confirm it?
2. May a **price** or a **stock count** of a platform product be changed from the phone, and within which limit?
3. May an order be marked **delivered**, or **cancelled**, from the phone?
4. May a **coupon** or a **campaign** be switched on from the phone?
5. May the phone show **what a customer wrote** to support, and answer it?
6. Should the phone send **notifications** to customers or sellers, and which?

Until each is answered, the function is on the web and the phone says so by not offering it.
