# What a seller can do, on the website and in the app

Read from the code on 2026-12-31. A cell names where the tool is. A cell without one says why, in words.

Paths of the web: `SC` is the Seller Center (`/seller`, `routes/seller/routes.php`), `panel` the classic panel (`/vendor`, `routes/vendor/routes.php`). Paths of the app are folders of `lib/features` in `lavkooappseller`.

## Products and sales

| Tool | Website | App |
|---|---|---|
| Products: list, look, switch on and off, delete | SC products; panel products | `product`, `product_details` |
| Add and change a product, its photographs and its barcode | panel products, add and update | `addProduct`; the barcode by camera or by hand, several photographs at once |
| Begin a product with one the shop has ("gallery") | panel product gallery | `addProduct`, "start from a product of the shop" |
| Bring products in from a sheet | panel bulk import | Not in the app: see the reason below |
| Print the barcodes of products | panel barcode page | `barcode` |
| Stock: what is there, what runs low, movements | SC inventory and movements; panel stock limit | `inventory` |
| Stock by warehouse, batches that expire | Not here: built in the workstream of the warehouse (`claude/stage3-warehouse`), so that it is not built twice | `inventory`, warehouses and batches |
| Requests to bring a product back | panel restock requests | `restock` |
| Prices: today's, a change, their history | SC pricing and history | `finance_control` |
| Changes of many products at once: what ran, what failed | SC bulk changes, read only. Starting one is in the workstream of the warehouse, which builds the bulk edit | `bulk_jobs` |
| Rules that work by themselves, their history and undoing | SC automation | `automation` |
| Opportunities | SC opportunities | Not in the app: the seller API does not serve them. What has gone wrong is in `control_tower` and `action_center` |
| Coupons | panel coupons | `coupon` |
| Offers of the platform: agree or decline | panel platform offers | `platform_offers` |
| Clearance sale | panel clearance sale | `clearance_sale` |
| Reviews and replies | panel reviews | `review` |
| Brand claims with their documents | SC brands | `brand_claims` |

## Orders

| Tool | Website | App |
|---|---|---|
| Orders: list, look, next step | SC orders; panel orders | `order`, `order_details` |
| Change what an order contains | panel, order page | `order_edit` |
| Settle what an edit left open: return the amount, mark as paid, collect in cash | panel, order page | `order_details`, the card of the amount |
| Labels for the parcels | SC orders, labels | `order`, the button above the list |
| Invoice | panel, order page | `order_details` |
| Export of the list of orders | SC orders, export | `reports`, the order report as a sheet or a PDF |
| Till | panel point of sale | `pos` |
| Refund requests | panel refund | `refund` |
| Returned parcels: on the way, received, refused | SC returns | `returns` |
| Messages with customers and riders | panel messages | `chat` |
| Own riders, their cash and withdrawals, emergency contacts | panel delivery men | `delivery_man`, `emergency_contract` |
| Ways of sending and their prices | panel shipping method | `shipping`, `settings` |

## Money and reports

| Tool | Website | App |
|---|---|---|
| Wallet and withdrawals | panel withdraw | `wallet` |
| Payouts | panel payouts | `seller_center`, payouts |
| Statement, on the screen and as a file | SC statements | `statement` |
| Reconciliation of payments | SC reconciliation | `finance_control` |
| What the platform's fees would be | SC fees | `finance_control` |
| Bank account | panel profile, bank info; panel payment information | `bank_info`, `shop` |
| Transactions and expenses | panel transaction | `transaction` for the orders; the expenses stand in the statement, which the app shows and exports |
| Figures of the shop | panel analytics; SC overview | `seller_center`, analytics; `dashboard` |
| Reports of orders, products and stock | panel report | `reports` |
| VAT | panel VAT report (`Modules/TaxModule`) | `vat_management` |

## The shop and its people

| Tool | Website | App |
|---|---|---|
| Shop page, holiday, closing for a while | panel shop | `shop` |
| Profile and password | panel profile | `profile` |
| Papers of the shop ("verification") | panel seller verification | `seller_center`, verification |
| Standing of the shop ("scorecard") | panel scorecard | `seller_center`, scorecard |
| Control tower and issues | SC control tower and issues | `control_tower`, `action_center` |
| Employees and roles | panel staff and roles | `security` |
| What was done, by whom | SC audit | `security`, activity |
| Search in everything of the shop | SC search | `menu`, which finds the tools; each list has a search of its own |
| Help | SC help | The pages of the shop (terms, about) in `menu`; the help of the Seller Center explains pages of the web, so it is not repeated |
| Keys and webhooks for other programs | No page: the API has them (`routes/rest_api/v3/seller.php`), and the connected-programs pages of the Seller Center are not built | Not in the app: a key is copied into another program, which is done at a computer |
| Notifications | panel notifications | `notification` |
| Notices on the phone while the app is closed | A browser shows them where the shop set up web push | The phone's own notifications |
| Close the account | On request to the platform: the panel has no such button | `profile`, delete account, which the app stores ask of an app |

## Why bringing products in from a sheet stays on the web

A sheet is filled in at a computer: its columns name categories, brands and pictures by number, which the seller looks up in the panel beside it, and a mistake is put right in the same sheet and sent again. On a phone the file would have to be
made somewhere else first. The app offers what suits a phone: a product that begins with one the shop has, photographs from the camera, several at once, and the barcode read by the camera.
