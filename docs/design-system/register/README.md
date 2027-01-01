# The register of the design

Every page, window, paper and letter this repository can draw, one row each, and what was composed there. `php scripts/design/register.php build` reads the templates again and writes the counts below; `tests/Unit/Architecture/EveryPageIsInTheDesignRegisterTest.php` fails when a page has no row, when a row said to be composed still wears the old look, and when more pages wait than before.

- **composed**: drawn anew by the rules of [the design system](../README.md), looked at in light and dark, Arabic and English, wide and on a phone. The row says in a sentence what stands there.
- **nothing to compose**: it hands on data to a script, a sheet or a machine. The row says why.
- **waiting**: still in the look it had before.

The screens of the two phone apps have a register of the same kind in `lavkooapp` and `lavkooappseller`.

| | pages | composed | nothing to compose | waiting | windows | forms | tables | fields | uploads |
|---|--:|--:|--:|--:|--:|--:|--:|--:|--:|
| **All** | 1082 | 1013 | 69 | 0 | 555 | 1388 | 252 | 4858 | 207 |
| [The platform panel](#the-platform-panel) | 675 | 649 | 26 | 0 | 396 | 1096 | 170 | 3669 | 140 |
| [The vendor panel](#the-vendor-panel) | 125 | 119 | 6 | 0 | 74 | 149 | 23 | 540 | 25 |
| [The website](#the-website) | 227 | 190 | 37 | 0 | 85 | 143 | 18 | 649 | 42 |
| [Letters and sheets](#letters-and-sheets) | 55 | 55 | 0 | 0 | 0 | 0 | 41 | 0 | 0 |

## The platform panel

| | pages | composed | nothing to compose | waiting | windows | forms | tables | fields | uploads |
|---|--:|--:|--:|--:|--:|--:|--:|--:|--:|
| [accounting](platform/accounting.json) | 17 | 17 | 0 | 0 | 6 | 40 | 5 | 95 | 0 |
| [address](platform/address.json) | 8 | 8 | 0 | 0 | 0 | 14 | 1 | 16 | 0 |
| [advertising](platform/advertising.json) | 1 | 1 | 0 | 0 | 1 | 3 | 0 | 6 | 0 |
| [ai](platform/ai.json) | 3 | 3 | 0 | 0 | 4 | 3 | 0 | 9 | 0 |
| [analytics](platform/analytics.json) | 20 | 20 | 0 | 0 | 1 | 6 | 15 | 24 | 0 |
| [app-builder](platform/app-builder.json) | 5 | 5 | 0 | 0 | 1 | 8 | 0 | 8 | 2 |
| [app-carousel](platform/app-carousel.json) | 1 | 1 | 0 | 0 | 0 | 1 | 0 | 3 | 1 |
| [attribute](platform/attribute.json) | 3 | 3 | 0 | 0 | 1 | 7 | 0 | 8 | 0 |
| [banner](platform/banner.json) | 4 | 4 | 0 | 0 | 0 | 4 | 0 | 35 | 4 |
| [blog](platform/blog.json) | 7 | 6 | 1 | 0 | 12 | 22 | 0 | 100 | 17 |
| [brand](platform/brand.json) | 3 | 3 | 0 | 0 | 2 | 5 | 0 | 15 | 8 |
| [business-settings](platform/business-settings.json) | 46 | 42 | 4 | 0 | 9 | 42 | 29 | 301 | 13 |
| [category](platform/category.json) | 4 | 4 | 0 | 0 | 4 | 6 | 0 | 49 | 16 |
| [chatting](platform/chatting.json) | 1 | 1 | 0 | 0 | 0 | 1 | 0 | 1 | 0 |
| [commerce](platform/commerce.json) | 5 | 5 | 0 | 0 | 4 | 13 | 1 | 36 | 0 |
| [contacts](platform/contacts.json) | 2 | 2 | 0 | 0 | 0 | 3 | 0 | 3 | 0 |
| [coupon](platform/coupon.json) | 4 | 4 | 0 | 0 | 1 | 4 | 1 | 37 | 0 |
| [courier-cash](platform/courier-cash.json) | 3 | 3 | 0 | 0 | 1 | 4 | 2 | 8 | 1 |
| [creator-advice](platform/creator-advice.json) | 1 | 1 | 0 | 0 | 0 | 2 | 0 | 1 | 0 |
| [creator-commissions](platform/creator-commissions.json) | 5 | 5 | 0 | 0 | 0 | 16 | 2 | 32 | 0 |
| [custom-role](platform/custom-role.json) | 2 | 2 | 0 | 0 | 4 | 4 | 0 | 10 | 0 |
| [customer](platform/customer.json) | 9 | 9 | 0 | 0 | 10 | 14 | 5 | 67 | 1 |
| [customer-messages](platform/customer-messages.json) | 3 | 3 | 0 | 0 | 0 | 6 | 0 | 18 | 0 |
| [deal](platform/deal.json) | 13 | 13 | 0 | 0 | 5 | 24 | 3 | 78 | 7 |
| [delivery-man](platform/delivery-man.json) | 14 | 12 | 2 | 0 | 6 | 14 | 5 | 41 | 2 |
| [doors](platform/doors.json) | 1 | 1 | 0 | 0 | 0 | 1 | 0 | 4 | 0 |
| [employee](platform/employee.json) | 4 | 4 | 0 | 0 | 3 | 4 | 0 | 18 | 2 |
| [file-manager](platform/file-manager.json) | 1 | 1 | 0 | 0 | 2 | 2 | 0 | 7 | 2 |
| [frame](platform/frame.json) | 15 | 6 | 9 | 0 | 7 | 6 | 1 | 6 | 0 |
| [fulfillment](platform/fulfillment.json) | 44 | 44 | 0 | 0 | 41 | 51 | 19 | 286 | 2 |
| [geography](platform/geography.json) | 6 | 6 | 0 | 0 | 0 | 11 | 2 | 36 | 2 |
| [inhouse-shop](platform/inhouse-shop.json) | 3 | 3 | 0 | 0 | 3 | 4 | 0 | 13 | 2 |
| [installation](platform/installation.json) | 9 | 9 | 0 | 0 | 0 | 5 | 0 | 22 | 0 |
| [integrations](platform/integrations.json) | 5 | 5 | 0 | 0 | 1 | 7 | 0 | 29 | 0 |
| [kohl](platform/kohl.json) | 2 | 2 | 0 | 0 | 2 | 2 | 2 | 37 | 4 |
| [long-sheets](platform/long-sheets.json) | 1 | 1 | 0 | 0 | 0 | 0 | 0 | 0 | 0 |
| [marketplace](platform/marketplace.json) | 36 | 36 | 0 | 0 | 20 | 92 | 8 | 193 | 1 |
| [monitoring](platform/monitoring.json) | 35 | 35 | 0 | 0 | 7 | 19 | 1 | 64 | 0 |
| [notification](platform/notification.json) | 2 | 2 | 0 | 0 | 0 | 3 | 0 | 14 | 2 |
| [notification-accounts](platform/notification-accounts.json) | 1 | 1 | 0 | 0 | 1 | 2 | 0 | 9 | 0 |
| [odoo](platform/odoo.json) | 44 | 43 | 1 | 0 | 25 | 127 | 11 | 319 | 7 |
| [operational-costs](platform/operational-costs.json) | 16 | 16 | 0 | 0 | 0 | 28 | 11 | 168 | 0 |
| [order](platform/order.json) | 7 | 7 | 0 | 0 | 22 | 21 | 9 | 68 | 1 |
| [pages-and-media](platform/pages-and-media.json) | 8 | 7 | 1 | 0 | 7 | 18 | 0 | 26 | 4 |
| [partials](platform/partials.json) | 3 | 2 | 1 | 0 | 0 | 0 | 0 | 2 | 0 |
| [payment-settlements](platform/payment-settlements.json) | 7 | 7 | 0 | 0 | 2 | 20 | 0 | 74 | 0 |
| [payments](platform/payments.json) | 31 | 30 | 1 | 0 | 13 | 52 | 1 | 166 | 1 |
| [pos](platform/pos.json) | 5 | 5 | 0 | 0 | 14 | 9 | 1 | 66 | 1 |
| [product](platform/product.json) | 19 | 19 | 0 | 0 | 14 | 26 | 9 | 199 | 14 |
| [product-cards](platform/product-cards.json) | 1 | 1 | 0 | 0 | 2 | 5 | 0 | 2 | 0 |
| [product-facts](platform/product-facts.json) | 2 | 2 | 0 | 0 | 0 | 2 | 0 | 7 | 0 |
| [profile](platform/profile.json) | 1 | 1 | 0 | 0 | 2 | 1 | 0 | 5 | 1 |
| [profiles](platform/profiles.json) | 13 | 13 | 0 | 0 | 0 | 28 | 3 | 62 | 4 |
| [push-notification](platform/push-notification.json) | 2 | 2 | 0 | 0 | 2 | 2 | 0 | 5 | 0 |
| [refund](platform/refund.json) | 4 | 4 | 0 | 0 | 8 | 5 | 0 | 16 | 1 |
| [refund-transaction](platform/refund-transaction.json) | 2 | 2 | 0 | 0 | 0 | 0 | 0 | 0 | 0 |
| [report](platform/report.json) | 9 | 9 | 0 | 0 | 0 | 9 | 8 | 24 | 0 |
| [reviews](platform/reviews.json) | 2 | 2 | 0 | 0 | 2 | 5 | 0 | 10 | 0 |
| [sales-channels](platform/sales-channels.json) | 13 | 13 | 0 | 0 | 13 | 46 | 0 | 147 | 0 |
| [seo-settings](platform/seo-settings.json) | 10 | 10 | 0 | 0 | 8 | 13 | 0 | 51 | 2 |
| [settings](platform/settings.json) | 6 | 6 | 0 | 0 | 5 | 9 | 0 | 24 | 0 |
| [shipping](platform/shipping.json) | 3 | 3 | 0 | 0 | 0 | 6 | 1 | 11 | 0 |
| [shipping-method](platform/shipping-method.json) | 2 | 2 | 0 | 0 | 0 | 6 | 0 | 19 | 0 |
| [storefronts](platform/storefronts.json) | 14 | 14 | 0 | 0 | 14 | 33 | 0 | 66 | 0 |
| [support-ticket](platform/support-ticket.json) | 2 | 2 | 0 | 0 | 0 | 4 | 0 | 4 | 0 |
| [system](platform/system.json) | 3 | 1 | 2 | 0 | 0 | 2 | 1 | 9 | 0 |
| [system-setup](platform/system-setup.json) | 17 | 16 | 1 | 0 | 16 | 26 | 1 | 69 | 2 |
| [telemetry](platform/telemetry.json) | 27 | 27 | 0 | 0 | 1 | 12 | 0 | 32 | 0 |
| [theme](platform/theme.json) | 4 | 4 | 0 | 0 | 0 | 21 | 1 | 33 | 4 |
| [theme-features](platform/theme-features.json) | 2 | 2 | 0 | 0 | 0 | 4 | 0 | 5 | 2 |
| [third-party](platform/third-party.json) | 18 | 17 | 1 | 0 | 62 | 43 | 1 | 137 | 2 |
| [transaction](platform/transaction.json) | 9 | 9 | 0 | 0 | 1 | 3 | 4 | 15 | 0 |
| [vat-tax](platform/vat-tax.json) | 2 | 0 | 2 | 0 | 0 | 1 | 0 | 7 | 0 |
| [vendor](platform/vendor.json) | 14 | 14 | 0 | 0 | 4 | 26 | 5 | 57 | 4 |
| [wholesale](platform/wholesale.json) | 4 | 4 | 0 | 0 | 0 | 8 | 1 | 25 | 1 |

## The vendor panel

| | pages | composed | nothing to compose | waiting | windows | forms | tables | fields | uploads |
|---|--:|--:|--:|--:|--:|--:|--:|--:|--:|
| [analytics](vendor/analytics.json) | 1 | 1 | 0 | 0 | 0 | 1 | 1 | 2 | 0 |
| [chatting](vendor/chatting.json) | 1 | 1 | 0 | 0 | 0 | 1 | 0 | 1 | 0 |
| [coupon](vendor/coupon.json) | 3 | 3 | 0 | 0 | 1 | 4 | 0 | 25 | 0 |
| [dashboard](vendor/dashboard.json) | 1 | 1 | 0 | 0 | 1 | 1 | 0 | 4 | 0 |
| [delivery-man](vendor/delivery-man.json) | 13 | 13 | 0 | 0 | 2 | 13 | 0 | 38 | 2 |
| [doors](vendor/doors.json) | 6 | 6 | 0 | 0 | 0 | 5 | 0 | 10 | 0 |
| [frame](vendor/frame.json) | 8 | 2 | 6 | 0 | 2 | 1 | 0 | 1 | 0 |
| [long-sheets](vendor/long-sheets.json) | 1 | 1 | 0 | 0 | 0 | 0 | 0 | 0 | 0 |
| [marketplace](vendor/marketplace.json) | 6 | 6 | 0 | 0 | 1 | 8 | 1 | 16 | 1 |
| [order](vendor/order.json) | 5 | 5 | 0 | 0 | 17 | 12 | 4 | 51 | 1 |
| [partials](vendor/partials.json) | 2 | 2 | 0 | 0 | 0 | 0 | 0 | 1 | 0 |
| [pos](vendor/pos.json) | 5 | 5 | 0 | 0 | 13 | 7 | 1 | 59 | 1 |
| [product](vendor/product.json) | 13 | 13 | 0 | 0 | 12 | 23 | 5 | 153 | 12 |
| [product-cards](vendor/product-cards.json) | 2 | 2 | 0 | 0 | 1 | 3 | 0 | 0 | 0 |
| [profile](vendor/profile.json) | 3 | 3 | 0 | 0 | 0 | 2 | 0 | 11 | 1 |
| [promotion](vendor/promotion.json) | 2 | 2 | 0 | 0 | 3 | 11 | 0 | 22 | 1 |
| [refund](vendor/refund.json) | 2 | 2 | 0 | 0 | 5 | 4 | 0 | 7 | 1 |
| [report](vendor/report.json) | 3 | 3 | 0 | 0 | 0 | 3 | 2 | 8 | 0 |
| [reviews](vendor/reviews.json) | 2 | 2 | 0 | 0 | 1 | 5 | 0 | 8 | 0 |
| [seller-center](vendor/seller-center.json) | 30 | 30 | 0 | 0 | 7 | 23 | 7 | 62 | 1 |
| [shipping-method](vendor/shipping-method.json) | 2 | 2 | 0 | 0 | 1 | 5 | 0 | 12 | 0 |
| [shop](vendor/shop.json) | 4 | 4 | 0 | 0 | 4 | 10 | 0 | 28 | 3 |
| [transaction](vendor/transaction.json) | 6 | 6 | 0 | 0 | 0 | 2 | 2 | 8 | 0 |
| [wholesale](vendor/wholesale.json) | 2 | 2 | 0 | 0 | 0 | 1 | 0 | 5 | 1 |
| [withdraw](vendor/withdraw.json) | 2 | 2 | 0 | 0 | 3 | 4 | 0 | 8 | 0 |

## The website

| | pages | composed | nothing to compose | waiting | windows | forms | tables | fields | uploads |
|---|--:|--:|--:|--:|--:|--:|--:|--:|--:|
| [blogs](website/blogs.json) | 4 | 4 | 0 | 0 | 0 | 2 | 0 | 2 | 0 |
| [cart](website/cart.json) | 2 | 2 | 0 | 0 | 0 | 2 | 1 | 7 | 0 |
| [checkout](website/checkout.json) | 5 | 5 | 0 | 0 | 0 | 8 | 2 | 46 | 0 |
| [customer-views](website/customer-views.json) | 9 | 8 | 1 | 0 | 0 | 8 | 0 | 20 | 0 |
| [errors](website/errors.json) | 12 | 12 | 0 | 0 | 0 | 2 | 0 | 2 | 0 |
| [order](website/order.json) | 5 | 5 | 0 | 0 | 2 | 9 | 0 | 21 | 3 |
| [pages](website/pages.json) | 5 | 5 | 0 | 0 | 1 | 2 | 0 | 6 | 0 |
| [partials](website/partials.json) | 13 | 9 | 4 | 0 | 0 | 2 | 1 | 10 | 0 |
| [payment](website/payment.json) | 9 | 9 | 0 | 0 | 0 | 4 | 1 | 2 | 0 |
| [payment-methods](website/payment-methods.json) | 1 | 1 | 0 | 0 | 0 | 0 | 0 | 2 | 0 |
| [pieces](website/pieces.json) | 37 | 6 | 31 | 0 | 43 | 33 | 2 | 213 | 12 |
| [products](website/products.json) | 5 | 5 | 0 | 0 | 4 | 8 | 1 | 41 | 0 |
| [profiles](website/profiles.json) | 3 | 3 | 0 | 0 | 0 | 4 | 0 | 9 | 0 |
| [seller-view](website/seller-view.json) | 3 | 3 | 0 | 0 | 0 | 4 | 0 | 29 | 2 |
| [system-partials](website/system-partials.json) | 1 | 0 | 1 | 0 | 0 | 0 | 0 | 0 | 0 |
| [taxmodule](website/taxmodule.json) | 12 | 12 | 0 | 0 | 6 | 9 | 9 | 24 | 0 |
| [theme-sections](website/theme-sections.json) | 66 | 66 | 0 | 0 | 0 | 4 | 1 | 5 | 0 |
| [users-profile](website/users-profile.json) | 25 | 25 | 0 | 0 | 29 | 34 | 0 | 181 | 23 |
| [web-views](website/web-views.json) | 10 | 10 | 0 | 0 | 0 | 8 | 0 | 29 | 2 |

## Letters and sheets

| | pages | composed | nothing to compose | waiting | windows | forms | tables | fields | uploads |
|---|--:|--:|--:|--:|--:|--:|--:|--:|--:|
| [letters](papers/letters.json) | 23 | 23 | 0 | 0 | 0 | 0 | 9 | 0 | 0 |
| [sheets](papers/sheets.json) | 32 | 32 | 0 | 0 | 0 | 0 | 32 | 0 | 0 |
