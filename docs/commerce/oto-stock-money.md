# OTO: stock, packing and money

The part `claude/oto-stock-money` of [PROGRAM.md](PROGRAM.md): sections 9.4 and 9.5 of the owner's file. What OTO's pages say, where each was read and where they disagree: [oto-stock-and-money.md](../integrations/oto-stock-and-money.md).

## How far

No account of OTO was used. "Passed on the simulator" means the two stand-ins for OTO in `tests/Support/Fulfillment`: `SimulatedOto` for goods, stock and money, `OtoSimulator` for orders and parcels, and both as one account in the test of the whole way.

| What | How far |
|---|---|
| Places of an account with what each is: our warehouse, a branch that sends, a branch that hands over, a contracted warehouse, a warehouse in OTO's system | passed on the simulator |
| Whose count is true: for the account, a place, one product of it | passed on the simulator |
| A contract with a warehouse is typed in, and counts as proved only when a person writes where the proof is | passed on the simulator |
| Matching of products and variants, making one there, boxes, packing units | passed on the simulator |
| Stock by place, compared with the total; the units promised to a parcel; coming in, unfit, back and not looked at | passed on the simulator |
| Changing the stock there; a change without an answer waits for a person or a later reading | passed on the simulator |
| Goods sent in and taken out, counted when they arrive, with batch and expiry | passed on the simulator |
| Packing, and branches that have a product | passed on the simulator |
| Cash on delivery: the parcels of an order together collect exactly what is owed, one collector for each | built, with the tests of every carrier that stood |
| The wallet as the cost of a parcel; the list of shipments and the price list beside it; a later bill takes its place | passed on the simulator |
| Cash paid over against what was collected and against the bank, with a difference that stays open until somebody proves it | passed on the simulator |
| Places, products, stock and money in the panel | built |
| The same through OTO shipping's client, accounts and switches | passed on the simulator, one account for the whole way |
| Any call to an account of OTO | waits for a contract or an approval |
| All of it in a live shop | not switched on in production |

## One OTO with `claude/oto-shipping`

- **One client.** `AsksThroughTheClient` asks through `OtoClient`: the same accounts, tokens, switches, plans and register of calls. The stand-in `OtoIsNotConnected` is gone. What the desk may do takes two switches, the desk's own and the one of OTO's account (Storage, Stock writing, Collecting, Matching).
- **One record of a parcel.** `OtoParcelsAtTheDesk` tells the desk which units are in a parcel, which place it leaves from and under which number it comes back. A line that leaves in two parcels is promised once for each.
- **Tabs.** `OtoPanel::TABS` holds Stock and Money. Both open the desk of that account, and its way back leads to the account.
- **Messages about money.** OTO's signature does not cover the amount, so a message only leads to a reading of the lists: one for all that wait, at most every 15 minutes, by `OtoSweep` within `fulfillment:poll`. While the desk does not read money, or OTO is silent, they wait and are counted among what needs attention.
- **The whole way**, goods to the line of the bank, in one test: `tests/Feature/Fulfillment/Oto/TheWholeWayOfAParcelAndItsMoneyTest.php`.

`OtoSimulator` of that part writes a charge with a minus. OTO's example writes it without a sign, and a negative charge is kept here as unclear and not booked. The test of the whole way uses OTO's form.

## Lists kept by hand

Five guards are red on this branch because lists that only a person changes do not name the new tables and screens: the owners of the thirteen tables, the two staff inventories, the count of the integration registry (22 to 28, two of them of the other parts) and the controllers that another registry narrows. The exact lines are in `docs/commerce/oto-stock-money-lists.patch`; with it applied those guards pass.

## Decided here, and easy to change

1. Places live in the tables stock lives in already (`inventory_locations`, balances and reservations). Nothing sells from them and no channel is shown them.
2. Only `set` is sent to OTO. Its pages disagree on the sign of `adjust`.
3. Returned units are kept out of what is free from the moment the return is approved until somebody has looked at them and put them back.
4. Where the count is ours, a reading of OTO is compared and changes nothing. Goods that were counted in change no stock by themselves.
5. A contracted place needs a proved contract that runs today before anything is written or sent there. Reading is allowed.
6. A SKU matches by itself only when it stands once on both sides and the barcode does not say otherwise. An equal barcode is a suggestion. A name never is.
7. Price and tax for a product made there are typed by a person.
8. What the wallet took is booked per parcel and service. A carrier's bill for the same parcel takes its place by a reversal. A price list is never booked.
9. Without a currency, and for a charge that was revoked without a refund, nothing is booked.
10. Cash on delivery is not offered where the account says that it does not collect.
11. What the company still holds is not stated while it has reported nothing collected.
12. The base has a second page of places, the matching of cities. Ours is `CarrierStockPlacesController`, and a place keeps its code as `place_code`.

## What the owner decides, later

Three lists of answers per account, on the page of places under what the account is used for. Each says "not decided yet" until somebody chooses, can be changed at any time, and holds nothing up.

| Question | Answers | What the answer does |
|---|---|---|
| Whose goods are in the contracted warehouse | our company, the seller, the warehouse company | shown at the stock of a contracted place. No ledger of stock is written here |
| Tax in the wallet's charges | included, not included, no tax | shown with the money, and kept beside each cost booked from then on. The amount stays as charged, and what is booked already is not written again |
| Who enters the monthly storage and packing bills | the accountant, the warehouse employee, there are none | shown with the money. OTO has no address for them; they are typed in under Operational costs, Invoices. It gives nobody a permission and sends no reminder |

## Next

With a sandbox account: the sign of `adjust`, the time zone, the sign and the currency of the money lists, and what `revoked` means.

**First step for whoever goes on:** `vendor/bin/phpunit tests/Feature/Fulfillment/Oto`.
