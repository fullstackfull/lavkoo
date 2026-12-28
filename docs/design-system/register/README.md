# The register of the design

Every page, window, paper and letter this repository can draw, one row each, and what was composed there. `php scripts/design/register.php build` reads the templates again and writes the counts below; `tests/Unit/Architecture/EveryPageIsInTheDesignRegisterTest.php` fails when a page has no row, when a row said to be composed still wears the old look, and when more pages wait than before.

- **composed**: drawn anew by the rules of [the design system](../README.md), looked at in light and dark, Arabic and English, wide and on a phone. The row says in a sentence what stands there.
- **nothing to compose**: it hands on data to a script, a sheet or a machine. The row says why.
- **waiting**: still in the look it had before.

The screens of the two phone apps have a register of the same kind in `lavkooapp` and `lavkooappseller`.

| | pages | composed | nothing to compose | waiting | windows | forms | tables | fields | uploads |
|---|--:|--:|--:|--:|--:|--:|--:|--:|--:|
| **All** | 858 | 150 | 45 | 663 | 468 | 938 | 557 | 3819 | 203 |
| [The platform panel](#the-platform-panel) | 495 | 111 | 13 | 371 | 300 | 704 | 381 | 2712 | 144 |
| [The vendor panel](#the-vendor-panel) | 109 | 0 | 0 | 109 | 72 | 117 | 92 | 497 | 28 |
| [The website](#the-website) | 205 | 39 | 32 | 134 | 96 | 117 | 48 | 610 | 31 |
| [Letters and sheets](#letters-and-sheets) | 49 | 0 | 0 | 49 | 0 | 0 | 36 | 0 | 0 |

## The platform panel

| | pages | composed | nothing to compose | waiting | windows | forms | tables | fields | uploads |
|---|--:|--:|--:|--:|--:|--:|--:|--:|--:|
| [accounting](platform/accounting.json) | 5 | 0 | 0 | 5 | 2 | 11 | 3 | 21 | 0 |
| [address](platform/address.json) | 7 | 0 | 0 | 7 | 0 | 12 | 6 | 15 | 0 |
| [ai](platform/ai.json) | 3 | 0 | 0 | 3 | 4 | 3 | 0 | 7 | 0 |
| [analytics](platform/analytics.json) | 18 | 0 | 0 | 18 | 1 | 4 | 20 | 17 | 0 |
| [app-builder](platform/app-builder.json) | 5 | 5 | 0 | 0 | 1 | 8 | 0 | 8 | 2 |
| [app-carousel](platform/app-carousel.json) | 1 | 1 | 0 | 0 | 0 | 1 | 0 | 3 | 1 |
| [attribute](platform/attribute.json) | 3 | 0 | 0 | 3 | 0 | 5 | 2 | 6 | 0 |
| [banner](platform/banner.json) | 4 | 4 | 0 | 0 | 0 | 4 | 0 | 29 | 4 |
| [blog](platform/blog.json) | 7 | 0 | 0 | 7 | 9 | 22 | 4 | 85 | 16 |
| [brand](platform/brand.json) | 3 | 0 | 0 | 3 | 5 | 6 | 2 | 24 | 13 |
| [business-settings](platform/business-settings.json) | 46 | 0 | 0 | 46 | 12 | 42 | 12 | 305 | 14 |
| [category](platform/category.json) | 4 | 0 | 0 | 4 | 8 | 13 | 3 | 65 | 21 |
| [chatting](platform/chatting.json) | 1 | 0 | 0 | 1 | 1 | 2 | 0 | 2 | 2 |
| [commerce](platform/commerce.json) | 5 | 0 | 0 | 5 | 0 | 13 | 5 | 17 | 0 |
| [contacts](platform/contacts.json) | 2 | 0 | 0 | 2 | 0 | 3 | 2 | 5 | 0 |
| [coupon](platform/coupon.json) | 4 | 3 | 0 | 1 | 1 | 4 | 4 | 35 | 0 |
| [custom-role](platform/custom-role.json) | 2 | 0 | 0 | 2 | 4 | 4 | 1 | 20 | 0 |
| [customer](platform/customer.json) | 9 | 8 | 0 | 1 | 10 | 14 | 5 | 67 | 1 |
| [deal](platform/deal.json) | 13 | 0 | 0 | 13 | 5 | 25 | 7 | 113 | 7 |
| [delivery-man](platform/delivery-man.json) | 15 | 0 | 0 | 15 | 6 | 15 | 8 | 48 | 2 |
| [doors](platform/doors.json) | 1 | 0 | 0 | 1 | 0 | 1 | 0 | 4 | 0 |
| [employee](platform/employee.json) | 4 | 0 | 0 | 4 | 3 | 4 | 1 | 18 | 2 |
| [file-manager](platform/file-manager.json) | 1 | 0 | 0 | 1 | 2 | 2 | 1 | 7 | 2 |
| [frame](platform/frame.json) | 15 | 5 | 9 | 1 | 7 | 1 | 1 | 6 | 0 |
| [fulfillment](platform/fulfillment.json) | 8 | 0 | 0 | 8 | 5 | 9 | 15 | 93 | 0 |
| [inhouse-shop](platform/inhouse-shop.json) | 3 | 0 | 0 | 3 | 3 | 4 | 0 | 13 | 2 |
| [installation](platform/installation.json) | 9 | 9 | 0 | 0 | 0 | 5 | 0 | 22 | 0 |
| [integrations](platform/integrations.json) | 5 | 0 | 0 | 5 | 1 | 7 | 1 | 29 | 0 |
| [kohl](platform/kohl.json) | 2 | 2 | 0 | 0 | 2 | 2 | 2 | 36 | 4 |
| [marketplace](platform/marketplace.json) | 32 | 15 | 0 | 17 | 9 | 78 | 22 | 155 | 0 |
| [monitoring](platform/monitoring.json) | 35 | 0 | 0 | 35 | 0 | 20 | 103 | 61 | 0 |
| [notification](platform/notification.json) | 2 | 2 | 0 | 0 | 0 | 3 | 0 | 6 | 2 |
| [notification-accounts](platform/notification-accounts.json) | 1 | 0 | 0 | 1 | 1 | 2 | 2 | 9 | 0 |
| [operational-costs](platform/operational-costs.json) | 16 | 0 | 0 | 16 | 0 | 28 | 26 | 163 | 0 |
| [order](platform/order.json) | 6 | 5 | 0 | 1 | 22 | 17 | 20 | 56 | 1 |
| [pages-and-media](platform/pages-and-media.json) | 8 | 0 | 0 | 8 | 10 | 18 | 3 | 31 | 4 |
| [partials](platform/partials.json) | 3 | 2 | 1 | 0 | 0 | 0 | 0 | 2 | 0 |
| [pos](platform/pos.json) | 6 | 0 | 0 | 6 | 14 | 7 | 12 | 65 | 1 |
| [product](platform/product.json) | 19 | 10 | 0 | 9 | 14 | 23 | 13 | 248 | 25 |
| [profile](platform/profile.json) | 1 | 0 | 0 | 1 | 2 | 1 | 0 | 5 | 1 |
| [push-notification](platform/push-notification.json) | 2 | 2 | 0 | 0 | 2 | 2 | 0 | 5 | 0 |
| [refund](platform/refund.json) | 3 | 1 | 0 | 2 | 10 | 3 | 2 | 13 | 0 |
| [refund-transaction](platform/refund-transaction.json) | 2 | 0 | 0 | 2 | 0 | 1 | 1 | 1 | 0 |
| [report](platform/report.json) | 9 | 9 | 0 | 0 | 0 | 9 | 8 | 24 | 0 |
| [reviews](platform/reviews.json) | 1 | 1 | 0 | 0 | 2 | 3 | 0 | 9 | 0 |
| [sales-channels](platform/sales-channels.json) | 13 | 0 | 0 | 13 | 13 | 46 | 16 | 147 | 0 |
| [seo-settings](platform/seo-settings.json) | 10 | 0 | 0 | 10 | 4 | 12 | 6 | 52 | 2 |
| [settings](platform/settings.json) | 3 | 0 | 0 | 3 | 2 | 2 | 0 | 12 | 0 |
| [shipping](platform/shipping.json) | 3 | 0 | 0 | 3 | 0 | 6 | 3 | 11 | 0 |
| [shipping-method](platform/shipping-method.json) | 2 | 0 | 0 | 2 | 0 | 6 | 2 | 17 | 0 |
| [storefronts](platform/storefronts.json) | 13 | 0 | 0 | 13 | 13 | 28 | 2 | 62 | 0 |
| [support-ticket](platform/support-ticket.json) | 2 | 0 | 0 | 2 | 1 | 3 | 0 | 5 | 1 |
| [system](platform/system.json) | 3 | 1 | 2 | 0 | 0 | 2 | 1 | 8 | 0 |
| [system-setup](platform/system-setup.json) | 17 | 0 | 0 | 17 | 16 | 29 | 4 | 93 | 2 |
| [telemetry](platform/telemetry.json) | 27 | 0 | 0 | 27 | 1 | 10 | 14 | 28 | 0 |
| [theme](platform/theme.json) | 4 | 4 | 0 | 0 | 0 | 21 | 1 | 33 | 4 |
| [theme-features](platform/theme-features.json) | 2 | 2 | 0 | 0 | 0 | 4 | 0 | 5 | 2 |
| [third-party](platform/third-party.json) | 18 | 11 | 1 | 6 | 62 | 43 | 2 | 145 | 2 |
| [transaction](platform/transaction.json) | 9 | 9 | 0 | 0 | 1 | 3 | 4 | 15 | 0 |
| [vat-tax](platform/vat-tax.json) | 2 | 0 | 0 | 2 | 0 | 1 | 0 | 7 | 0 |
| [vendor](platform/vendor.json) | 16 | 0 | 0 | 16 | 9 | 27 | 9 | 99 | 4 |

## The vendor panel

| | pages | composed | nothing to compose | waiting | windows | forms | tables | fields | uploads |
|---|--:|--:|--:|--:|--:|--:|--:|--:|--:|
| [analytics](vendor/analytics.json) | 1 | 0 | 0 | 1 | 0 | 0 | 1 | 0 | 0 |
| [chatting](vendor/chatting.json) | 1 | 0 | 0 | 1 | 1 | 2 | 0 | 2 | 2 |
| [coupon](vendor/coupon.json) | 4 | 0 | 0 | 4 | 2 | 5 | 2 | 32 | 0 |
| [dashboard](vendor/dashboard.json) | 1 | 0 | 0 | 1 | 1 | 1 | 1 | 7 | 0 |
| [delivery-man](vendor/delivery-man.json) | 13 | 0 | 0 | 13 | 3 | 11 | 7 | 38 | 2 |
| [doors](vendor/doors.json) | 5 | 0 | 0 | 5 | 0 | 5 | 0 | 10 | 0 |
| [frame](vendor/frame.json) | 7 | 0 | 0 | 7 | 2 | 1 | 0 | 1 | 0 |
| [marketplace](vendor/marketplace.json) | 5 | 0 | 0 | 5 | 0 | 7 | 4 | 16 | 1 |
| [order](vendor/order.json) | 4 | 0 | 0 | 4 | 15 | 9 | 23 | 59 | 1 |
| [partials](vendor/partials.json) | 2 | 0 | 0 | 2 | 0 | 0 | 0 | 1 | 0 |
| [pos](vendor/pos.json) | 6 | 0 | 0 | 6 | 13 | 7 | 12 | 59 | 1 |
| [product](vendor/product.json) | 14 | 0 | 0 | 14 | 13 | 20 | 18 | 152 | 16 |
| [profile](vendor/profile.json) | 3 | 0 | 0 | 3 | 0 | 2 | 0 | 10 | 1 |
| [promotion](vendor/promotion.json) | 3 | 0 | 0 | 3 | 3 | 12 | 4 | 26 | 1 |
| [refund](vendor/refund.json) | 2 | 0 | 0 | 2 | 8 | 3 | 2 | 6 | 0 |
| [report](vendor/report.json) | 3 | 0 | 0 | 3 | 0 | 3 | 3 | 8 | 0 |
| [reviews](vendor/reviews.json) | 1 | 0 | 0 | 1 | 3 | 3 | 1 | 9 | 0 |
| [seller-center](vendor/seller-center.json) | 19 | 0 | 0 | 19 | 0 | 5 | 4 | 3 | 0 |
| [shipping-method](vendor/shipping-method.json) | 2 | 0 | 0 | 2 | 1 | 5 | 2 | 12 | 0 |
| [shop](vendor/shop.json) | 5 | 0 | 0 | 5 | 4 | 10 | 2 | 30 | 3 |
| [transaction](vendor/transaction.json) | 6 | 0 | 0 | 6 | 0 | 2 | 2 | 8 | 0 |
| [withdraw](vendor/withdraw.json) | 2 | 0 | 0 | 2 | 3 | 4 | 4 | 8 | 0 |

## The website

| | pages | composed | nothing to compose | waiting | windows | forms | tables | fields | uploads |
|---|--:|--:|--:|--:|--:|--:|--:|--:|--:|
| [blog](website/blog.json) | 2 | 0 | 0 | 2 | 0 | 0 | 0 | 0 | 0 |
| [blogs](website/blogs.json) | 4 | 0 | 0 | 4 | 0 | 2 | 0 | 2 | 0 |
| [cart](website/cart.json) | 2 | 0 | 0 | 2 | 0 | 2 | 1 | 14 | 0 |
| [checkout](website/checkout.json) | 4 | 0 | 0 | 4 | 2 | 8 | 0 | 53 | 0 |
| [customer-views](website/customer-views.json) | 9 | 0 | 0 | 9 | 0 | 8 | 0 | 43 | 0 |
| [errors](website/errors.json) | 11 | 0 | 0 | 11 | 0 | 0 | 0 | 0 | 0 |
| [order](website/order.json) | 4 | 0 | 0 | 4 | 2 | 4 | 19 | 10 | 0 |
| [pages](website/pages.json) | 5 | 1 | 0 | 4 | 1 | 2 | 1 | 5 | 0 |
| [partials](website/partials.json) | 9 | 0 | 0 | 9 | 1 | 2 | 0 | 9 | 0 |
| [payment](website/payment.json) | 8 | 0 | 0 | 8 | 0 | 3 | 1 | 0 | 0 |
| [payment-methods](website/payment-methods.json) | 1 | 0 | 0 | 1 | 0 | 0 | 0 | 2 | 0 |
| [pieces](website/pieces.json) | 37 | 3 | 31 | 3 | 43 | 31 | 2 | 216 | 12 |
| [products](website/products.json) | 6 | 0 | 0 | 6 | 4 | 6 | 0 | 43 | 0 |
| [seller-view](website/seller-view.json) | 3 | 0 | 0 | 3 | 2 | 4 | 0 | 35 | 4 |
| [system-partials](website/system-partials.json) | 1 | 0 | 1 | 0 | 0 | 0 | 0 | 0 | 0 |
| [taxmodule](website/taxmodule.json) | 12 | 0 | 0 | 12 | 6 | 13 | 15 | 31 | 0 |
| [theme-sections](website/theme-sections.json) | 64 | 35 | 0 | 29 | 0 | 4 | 1 | 5 | 0 |
| [users-profile](website/users-profile.json) | 22 | 0 | 0 | 22 | 35 | 28 | 8 | 142 | 15 |
| [web-views](website/web-views.json) | 1 | 0 | 0 | 1 | 0 | 0 | 0 | 0 | 0 |

## Letters and sheets

| | pages | composed | nothing to compose | waiting | windows | forms | tables | fields | uploads |
|---|--:|--:|--:|--:|--:|--:|--:|--:|--:|
| [letters](papers/letters.json) | 18 | 0 | 0 | 18 | 0 | 0 | 5 | 0 | 0 |
| [sheets](papers/sheets.json) | 31 | 0 | 0 | 31 | 0 | 0 | 31 | 0 | 0 |
