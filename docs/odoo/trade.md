# Trade: catalogue, prices, customers and suppliers

Part TRADE of [PROGRAM.md](PROGRAM.md). Code `app/Services/Odoo/Trade`, tests `tests/Feature/Odoo/Trade`, tables `database/migrations/2027_07_02_100000_create_the_trade_with_odoo.php`.

## State

Status words are those of PROGRAM.md. Nothing is switched on in production.

| Piece | Shop → Odoo | Odoo → shop |
|---|---|---|
| Articles, variants, attributes, code, barcode, weight, archive | verified on a test Odoo 17.0, 18.0, 19.0 | verified on a test Odoo 17.0, 18.0, 19.0; that an article put away there is hidden here: built, tested in memory |
| Categories | verified on a test Odoo 17.0, 18.0, 19.0 | tied by a person, never made here |
| Units and packs | the unit is tied by a person | built, tested in memory |
| Chief picture | built, not tried on a server | built, not tried on a server |
| Name in other languages | built, not tried on a server | never |
| Prices: one list for a market, or the sales price | the list verified on a test Odoo 17.0, 18.0, 19.0 | the list verified on a test Odoo 17.0, 18.0, 19.0 |
| Offers with days | built, tested in memory | built, tested in memory |
| Prices from a quantity on | place kept for the wholesale | kept, used by nobody yet |
| Customers and their addresses | the customer verified on a test Odoo 17.0, 18.0, 19.0 | built, tested in memory |
| Suppliers | verified on a test Odoo 17.0, 18.0, 19.0 | verified on a test Odoo 17.0, 18.0, 19.0 |
| A person's answers: tie by hand, tie variants in pairs, tie all sure ones, make one, leave apart, choose a side, try again | built | tying by hand and choosing a side verified on a test Odoo 17.0, 18.0, 19.0 |
| Pages `admin/accounting/odoo/trade` and `/units`, and the state on the page of a product | built | built |
| Preview of the whole catalogue | | stopped because the engine ends at a model the release does not have (below) |
| An answer lost on the way, two workers at once, the same thing ten times | passed on the simulator | passed on the simulator |

**Next, first step for whoever goes on:** run `OnATestOdooTest::test_the_preview_of_the_catalogue_reads_it_all_and_changes_nothing` once the engine passes over absent models. Then pictures, other languages, packs and addresses against the laboratory, each as a journey in `tests/Feature/Odoo/Trade/JourneysOfTheTrade.php`, which runs on the simulator and on the servers alike.

## The matrix of fields

`App\Services\Odoo\Trade\TradeFields::MATRIX` is the source, and nothing that hears Odoo writes a column that is not in it. A policy narrows a way and cannot widen it.

| Field | Way | Here | In Odoo |
|---|---|---|---|
| `product.name` | both ways, Odoo → shop only with `names_from_odoo` | `products.name` | `product.template.name` |
| `product.code` | both ways | `products.code` | `product.product.default_code` |
| `product.barcode` | both ways | `products.barcode` | `product.product.barcode` |
| `product.variant_sku` | both ways | `products.variation`, `digital_product_variations.sku` | `product.product.default_code` |
| `product.category` | both ways | `products.category_id`, `products.sub_category_id`, `products.sub_sub_category_id`, `products.category_ids` | `product.template.categ_id` |
| `product.weight` | both ways | `products.weight_grams` | `product.template.weight`; of an article with attributes `product.product.weight` |
| `product.customs_code` | both ways | `products.hs_code` | `product.template.hs_code` |
| `product.unit` | shop → Odoo | `products.unit` | `product.template.uom_id` |
| `product.kind` | shop → Odoo | `products.product_type` | `product.template.type` |
| `product.variants` | shop → Odoo | `products.colors`, `products.choice_options`, `products.attributes` | `product.template.attribute_line_ids` |
| `product.picture` | both ways | `products.thumbnail`, `products.images` | `product.template.image_1920` |
| `product.archive` | both ways | `products.status` | `product.template.active` |
| `product.price` | both ways | `products.unit_price`, `products.variation` | `product.pricelist.item.fixed_price` |
| `product.offer` | shop → Odoo | `products.discount`, `products.discount_type` | `product.pricelist.item.fixed_price` |
| `product.name_in_other_languages` | shop → Odoo | `translations.value` | `product.template.name` |
| `product.details` | never | `products.details`, `products.tags` |  |
| `product.search_words` | never | `products.slug`, `products.meta_title`, `products.meta_description`, `products.meta_image` |  |
| `product.purchase_price` | never | `products.purchase_price` | `product.product.standard_price` |
| `product.stock` | never | `products.current_stock`, `products.variation` |  |
| `product.publishing` | never | `products.status`, `products.request_status`, `products.featured` |  |
| `product.seller` | never | `products.added_by`, `products.user_id`, `products.shop_id` |  |
| `category.name` | shop → Odoo | `categories.name`, `categories.parent_id` | `product.category.name` |
| `attribute.name` | shop → Odoo | `attributes.name`, `colors.name`, `colors.code` | `product.attribute.name` |
| `customer.name` | both ways, Odoo → shop only with `names_from_odoo` | `users.f_name`, `users.l_name` | `res.partner.name` |
| `customer.contact` | shop → Odoo | `users.email`, `users.phone` | `res.partner.email` |
| `customer.sign_in` | never | `users.email`, `users.phone`, `users.password`, `users.is_active` |  |
| `customer.money` | never | `users.wallet_balance`, `users.loyalty_point` |  |
| `address.place` | both ways | `shipping_addresses.address`, `shipping_addresses.city`, `shipping_addresses.zip`, `shipping_addresses.contact_person_name` | `res.partner.street` |
| `address.country` | shop → Odoo | `shipping_addresses.country` | `res.partner.country_id` |
| `address.national` | never | `shipping_addresses.region_id`, `shipping_addresses.city_id`, `shipping_addresses.national_address` |  |
| `supplier.name` | both ways | `suppliers.name` | `res.partner.name` |
| `supplier.contact` | both ways | `suppliers.email`, `suppliers.phone`, `suppliers.address` | `res.partner.email` |
| `supplier.tax_number` | both ways | `suppliers.tax_number` | `res.partner.vat` |
| `supplier.status` | both ways | `suppliers.status` | `res.partner.active` |
| `supplier.notes` | never | `suppliers.notes`, `suppliers.contact_name` |  |

`never` means that no policy opens it: descriptions, search words, stock (the part of the stock), publishing, the seller, sign-in, password, wallet, the National Address.

## How two sides meet

- Every value is compared with the one both held when they last agreed. Only one side moved: it wins. Both moved: the policy decides, or a person who sees both values. Their choice holds for these two values and not for a third.
- An empty answer empties nothing.
- A record is known by its link. A code or a barcode only proposes, and only when exactly one product of the market and one article of the company have it. Everything else waits for a person, and no second article is made.
- An article put away in Odoo is hidden here. Back in use there, it stays hidden until somebody shows it. The side that archived is the one that brings it back.
- An article that is brought in is hidden, without price and without pieces.
- A record that did not change in Odoo is not heard twice, so a tie puts the article, its variants, its packs and its lines of the price list among those that are read again (`HeardAgain`).

## Settings of a policy

| Domain | Setting | |
|---|---|---|
| catalogue | `goods_of_sellers` | goods of outside sellers are told too |
| | `tell_every_product` | the sweep tells products that never were |
| | `names_from_odoo` | the name may come from Odoo |
| | `languages` | `{"ar": "ar_001"}`: which language of Odoo is which |
| | `pictures` | the chief picture, both ways |
| | `tie_by_code` | a sure match is tied without a person |
| | `bring_in_products` | articles nobody has here come in, hidden |
| | `category_for_new`, `products_belong_to` | where such an article goes |
| prices | `prices_are_in` | `price_list` or `sales_price` |
| | `price_list` | its number in Odoo |
| | `tax_in_prices` | `as_in_the_shop`, said by a person; until then no price goes either way |
| partners | `every_customer` | also those who never bought |
| | `contact_of_customers` | e-mail and phone are told |
| | `names_from_odoo`, `bring_in_suppliers` | as above |

Fields narrower than their domain are named in the policy as in the matrix (`product.code`). The writing door asks by the name of Odoo as well (`default_code`).

## Decisions that can be taken back

1. A customer is told once they bought, with name and address; e-mail and phone only where the scope says so.
2. Closing an account puts the partner away in Odoo and changes nothing written there.
3. The shop has no sets, gifts or samples as goods of their own. Choices, kits and services of Odoo are refused by name; what is not for sale there is out of scope.
4. A price is compared as what a customer pays for one piece. Where a discount stands here, a price of Odoo does not push it aside: a person is asked.
5. A percentage, a formula or a rule over many articles is kept and named, and no price is worked out from it here.
6. Prices are never converted. The list must be in the currency of the market.
7. A price in another unit than the shop's is refused.
8. A weight is told only in whole ten grams, because Odoo keeps two decimals of a kilogram.
9. A size the shop no longer has stays in Odoo as a value; its variant is put away.
10. A variant's own barcode has no column here. It is kept as a pack of one piece, and `Packs::standsFor()` answers what was scanned and how many.
11. The reference of an article stands in its internal notes, in brackets, because the code belongs to the shop.
12. Odoo weighs an article with attributes by the variant, and its template says nought once one has a weight. The shop's one weight goes to every variant, and comes back when all of them have the same. Variants of different weights change nothing here. An Odoo that weighs in pounds is told and heard no weight.
13. An employee of some countries works with the scopes of their companies, by the rule each action has in `StaffIntegrationRoutes`, and ties only products of their countries.
14. The questions are answered with the permission of the books (`operational_costs`), as the other pages of Odoo are. The state on the page of a product asks for it too.
15. An answer holds for what was on the page: a question that changed meanwhile is shown again and not answered.
16. `odoo:trade-sweep` runs at 03:40 and `odoo:trade-prices` every ten minutes, and neither is on the schedule while `ODOO_ENABLED` is off.

## Prices of the wholesale

`claude/later-wholesale` (PR #304) was read and not merged. A line of the list with a quantity above one is kept as `quantity`, and `PriceRules::byQuantity()` gives those in force for a product and variant. The price for one piece never comes from them.

## For the other parts

- `TellsPartners::customer()`, `address()` and `supplier()` give the steps that make a partner sure before a document names them; `yield from` them.
- `Units::piecesOf()` turns a quantity of Odoo into pieces, or into nothing when that is no whole number.
- Names of links beyond SHARED_NAMES.md: `category`, `attribute` (number, `colours`, `digital_kinds`), `attribute_value` (its attribute, line = value), `unit` (the word of the shop), `price` and `offer` (product, line) to `product.pricelist.item`, `product_picture` (never tied).

## Asked of the engine

- `PreviewRun::run()`: pass over a hearer whose model the server does not have: `if ($hearer->domain() !== $domain || !$this->reader->has($scope, $hearer->model()))`. Tried in a copy: the preview of the whole catalogue then passes on 17.0, 18.0 and 19.0. Without it, it ends at `product.packaging` or `product.uom`, and a catalogue that was not previewed cannot be let in, so the catalogue opens on no release until then.
- `ProposesTies` ties one record to one record, and an article is tied with its variants in one step. So goods are tied on the page of this part, and nothing is offered to the page of the engine yet; categories and suppliers could be.

## Asked of the laboratory

The simulator does not work out `uom.uom.factor`, `factor_inv` and `sequence`, `product.template.weight_uom_name`, `res.partner.complete_name` and, on 19.0, `product.pricelist.item.company_id`, and a line of attributes is made without `active`. `OnTheSimulatorTest::sayWhatTheSimulatorDoesNotWorkOut()` says them until it does. The last of the worked-out ones cannot be said from outside, so the journey of the prices is left out on the simulator of 19.0 and held by the real one.

## Taken from Premier Dash (`96e71f59f49a82249df093f9176c9ff4bc8a3763`, read only)

| there | here | |
|---|---|---|
| `Sync/Mappers/ProductMapper.php` | `Catalogue/HearsTemplates.php`, `HearsVariants.php` | replaced: there a mirror that is read, here two sides that agree field by field |
| `Sync/Mappers/ProductCategoryMapper.php` | `Catalogue/HearsCategories.php` | replaced: categories are tied, not mirrored |
| `Sync/Mappers/UomMapper.php` | `Catalogue/HearsUnits.php` | adapted: ratio kept as two whole figures, both shapes of the model |
| `Sync/Mappers/PartnerMapper.php` | `Partners/HearsPartners.php` | adapted: only ours and suppliers are read |
| `Sync/Mappers/CurrencyMapper.php`, `CurrencyRateMapper.php` | none | left out: no price is converted |

## Tried on a test Odoo

```
scripts/odoo-lab/lab.sh where 19.0 > /tmp/odoo.json
ODOO_LAB=/tmp/odoo.json vendor/bin/phpunit tests/Feature/Odoo/Trade/OnATestOdooTest.php
```

## Question for the owner

When customers close their account, are their name and address emptied in Odoo too? Closed until answered: the partner is put away there and nothing written there changes.

## Lines for lists kept by hand

Red on purpose, not touched.

- `docs/gcc/table-ownership.json`: `odoo_trade_questions`, `odoo_trade_units`, `odoo_trade_packs`, `odoo_trade_price_rules`, each of a company by its `scope_id`.
- `App\Services\Privacy` / `PersonalColumns`: `odoo_trade_price_rules.reason` and `odoo_trade_questions.reason` hold a code of ours.
- `ACompanyIsWrittenFromItsCountryTest`: `app/Services/Odoo/Trade/RecordsTradeEvents.php` takes it from `$scope->legalEntityId`; `app/Services/Odoo/Trade/Questions/TradeBoard.php` only reads.
- `EveryReaderOfTheStorefrontKeySaysWhichOfTheTwoItMeansTest`, each "the column of a row": `TradePriceRule.php` 1; under `app/Services/Odoo/Trade`: `Catalogue/BringsInProducts.php` `create` 1, `Catalogue/FindsOurProduct.php` `namesInTheMarket` 1, `Catalogue/HearsVariants.php` `takenElsewhere` 1, `Catalogue/TellsCatalogue.php` `isTold` 1, `Prices/HearsPriceRules.php` `read` 1, `RecordsTradeEvents.php` outside a function 1 and `recordProduct` 1, `TradeSweep.php` `products` 1.
- `StaffProductInventory`: `OdooTradeController`, scoped by the company of the scope (`odoo_scope.input:scope`, `odoo_question.route:question`), and a tie by `StaffCountryScope::coversEveryProduct()`. It is one more controller in the count of `StaffSliceSixScreensTest`.
- `docs/gcc/GCC-14C-STAFF-COUNTRY-SCOPES.md`: the routes under `admin/accounting/odoo/trade` with these two rules.
- `StaffJobInventoryTest`: `odoo:trade-sweep` and `odoo:trade-prices`, two more jobs. They act for no employee.
