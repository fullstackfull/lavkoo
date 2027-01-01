# OTO: stock, packing and money — what its documents say

Read on **1 January 2027** from OTO's public pages, without an account. Nothing here was asked of an account of OTO, live or sandbox. How the shop uses it: [commerce/oto-stock-money.md](../commerce/oto-stock-money.md). All addresses below stand under `https://docs.tryoto.com/api-reference/` where no other host is named.

## The addresses used

| What is asked | Page | What the shop takes from it |
|---|---|---|
| `productList` | `products/product-list` | Pages of 100 with `productCount`. SKU, name and barcode. The example carries no id of the product, so the SKU is the key |
| `createProduct` | `products/create-product` | Price and tax amount are required, so a person types both. The same SKU sent again changes the product that stands there |
| `addBox` | `products/add-box` | Name and three sides. `OTO1147`: a box of this name stands already |
| `checkInventoryStock` | `stock-management/check-inventory-stock` | The stock of a SKU, for one `pickupLocationCode` or for all. A row may carry no place, and may be below zero |
| `checkGlobalStock` | `stock-management/check-global-stock` | The total of the account. Shown beside our sum, never added to it and never written |
| `updateStockQuantity` | `stock-management/update-stock-quantity` | Only `set`. See the first contradiction |
| `createInventoryOrder` | `stock-management/create-inventory-order` | A request to bring goods in or take them out. Its state stays `new` until the warehouse accepts it. Days are written `DD/MM/YYYY`; another form is ignored with a warning |
| `getPackingOrders`, `updatePackingStatus` | `stock-management/get-orders-ready-for-packing`, `…/update-packing-status` | What waits in a warehouse; `picked` and `packed` |
| `availableStoresForPickup` | `stock-management/check-available-stores-for-pickup` | `404` with `OTO1184` or `OTO1186` means that no branch has it |
| `creditTransactions` | `transactions/credit-transactions` | The wallet: what was charged, given back and put in |
| `shipmentTransactions` | `transactions/shipment-transactions` | The company's list of shipments with the number of the carrier's bill |
| `codTransactions` | `transactions/cod-transactions` | Cash: reports, transfers to the bank, moves to the wallet |
| `getShippingPriceTransactionsList` | `transactions/get-shipping-price-transactions-list` | Prices of the shop's own contracts. Shown, never booked |

Rights: `plan-based-api-access`. Errors: `error-codes`. Stock pages ask for the plan Starter or higher **and** the add-on WMS or Advanced WMS. Products, boxes and the three money lists are open to the free plan. `availableStoresForPickup` stands under the stock pages too; a place that is a branch and no warehouse can be made by Enterprise only. `OTO1150` is a plan that is too small; `OTO1080`, `OTO1088` and `OTO1212` a missing right; `OTO1105` and `OTO1143` too many questions.

**Never called:** `buyCredit` and `withdrawCOD` (`account/buy-credit`, `account/withdraw-cod-amount`). They move money.

## Where its pages disagree, and what is done

| Question | One page | Another page | What the shop does |
|---|---|---|---|
| Sign of `adjust` in `updateStockQuantity` | The page above: `-5` takes 5 away | `https://support.tryoto.com/stock-management-apis`, changed 7 October 2026: `5` takes 5 away | `adjust` is never sent. `set` means the same on both |
| Plan for the stock pages | `plan-based-api-access`: Starter and higher | The support page: Scale, Enterprise, Marketplaces | The account's own answer decides |
| Name of the list in `creditTransactions` | Prose: `orders` | Example: `transactions` | Both are read |

## What its pages do not say

- **Time zone** of the days and hours in the money lists. They are read in the platform's.
- **Currency** in `creditTransactions` and `codTransactions`. A person states the account's currency; without it a charge is shown and not booked.
- **Orders inside a transfer of cash.** `codTransactions` names none, so a transfer is compared as a whole with the parcels of its days. Its own example pays 449 of 450.
- **A charge with the state `revoked`**: whether it was ever taken. It is shown and not booked.
- **What `quantityForecasted` counts.** Shown as the company's word, and in no figure of ours.
- **A reference of ours** on `createInventoryOrder`. It is written into the description, and a request without an answer is settled by a person.
- **A bill of storage, receiving, picking or packing.** No address gives one. They come in as a statement that a person checks, through the bills of Operational Costs.

## Worth knowing

- At OTO the free stock falls when an order is given to a place, and the stock on hand when it leaves.
- "Return received" raises both at OTO at once. Here the units are not for sale until somebody has looked at them.
- `dcInvoiceNumber` can be longer than a machine's whole number. Read as a number it loses its last digits; then the shop shows no number of the bill.
- The signature of a wallet notice does not cover its amount, so a notice only says that it is time to read the list.
