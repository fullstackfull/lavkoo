# Who pays for a discount

**Status:** on a feature branch, as F-046. The owner's decision 2 of 2026-12-26. Starts with migration `2027_03_25_100000_say_who_pays_for_a_discount`; until it has run every order is placed, settled and
reported as before. `GCC_DISCOUNT_SHARES=false` stops recording new orders. An order that has the record keeps to it either way.

## The rules

1. **Whoever makes a discount pays for it.** A coupon the shop made is the shop's. A coupon or a set the platform made is the platform's, unless it says otherwise.
2. **The platform may ask a shop to pay**, all of it or a per cent fixed beforehand (`shared`). Until the shop has agreed, the platform pays all of it. Nothing on the customer's side changes: the price is the
   same whoever bears the discount.
3. **A shop agrees to exact terms.** The terms are known by a hash of all of them: who pays, the per cent, the discount and its ceiling, the smallest basket, the limits, the products of the set, the market, the
   dates. Change one and it is another offer, asked again. The agreement keeps who gave it, when, from where (panel or app) and the terms word for word. Decisions are only added, never changed; the last one on the
   same terms counts.
4. **A shop may agree beforehand** to percentage offers within a highest discount, a highest share and a last day no more than a year away. Only the holder of the account may, and may end it at any time. An answer
   to one offer goes before it. An amount off and a free delivery have no per cent to hold against the bounds, so they are always asked for by themselves.
5. **The agreement is looked for when the order is placed.** Agreeing later changes no order that exists; refusing later takes nothing back from the platform.
6. **A shop never pays for goods it did not sell**, and what the platform sells itself is always the platform's.
7. **Who may answer.** The shop, or its staff with `promotions.manage`. A seller API key reads the offers and cannot answer. The platform's staff see the answers and cannot give one for a shop.

## How an amount is divided

- **A set of several shops.** What the set takes off each line is that line's own discount: the per cent of the set on that line's price. Each line is shared between the platform and the shop that sold it, by
  that shop's own answer. One shop may have agreed and the next not.
- **A coupon on several lines** has no line of its own. It is laid on the lines by what each comes to after its discount, tax included, which is also how a refund gives it back.
- **Whole coins, by the largest remainder.** Halalas for the riyal, fils for the dinar. Every line gets the whole coins of its exact part, and the coins left over go to the largest remainders, the first line
  first when they are equal. The parts are the discount again, always.
- **The shop's part is settled once for the discount**, as its per cent rounded to the nearest coin (25% of 15.90 is 3.98), **and then laid on the lines**, so ten small lines cost the shop no more than one line of
  the same discount.
- **A discount that ends in less than a coin**, as a per cent of a price can, leaves that part of a coin with the platform when it is shared.

`order_discount_shares` keeps one row for each discount on each line: what was asked, what was applied, the agreement it rests on, the discount, the platform's part and the shop's part.
Its `source` is `coupon`, `set` or `referral`.

## What it does to the money

| | |
|---|---|
| Commission | charged on what the customer paid for the goods, after every discount, whoever bears it. A free delivery leaves it as it is |
| The shop's due | what the customer paid for the goods, less the commission, plus the platform's part of the discounts |
| Seller ledger | the platform's part is a credit of its own, `discount_share`, beside the sale and the commission, and matures with them |
| Wallet and transactions | `coupon_discount` and `set_discount`, one row for each party that bore something |
| Referral discount | in neither figure above: the shop is paid for its goods as if there were none, and the commission is charged on that. The platform's expense is `referral_discount` |
| Refund, whole | the platform's part goes back to the platform with the goods; the shop keeps none of it |
| Refund, in part | the same per cent of each share as of the money returned, in whole coins; the last refund takes exactly what is left. `order_discount_returns` keeps it, so a share is never taken back twice |
| An edited order | divided again by the terms it was placed under, never by today's. The old rows stay and say when they stopped counting. The coupon stays with the order as it was sold: its dates, its switch, its shop and its customer are not asked again, a percentage is taken of what the order holds now, and an amount stays what it was |

A tax is not touched: it was worked out on the price after the discount, and still is.

## Examples

**One shop, two discounts, in riyals** (order 100962 of the browser proof). Goods of 53.00 in a set at 10%, which the shop was asked to share and has not answered; then a coupon of 10%, 40% of it the shop's,
which it agreed to.

| | Discount | Platform | Shop |
|---|---|---|---|
| Set | 5.30 | 5.30 | 0.00 |
| Coupon, on 47.70 | 4.77 | 2.86 | 1.91 |

The customer paid 42.93 for the goods. Commission 12%: 5.15. The shop is due 42.93 − 5.15 + 8.16 = **45.94**. Without a discount it would have been 53.00 − 6.36 = 46.64.

**A set of three owners.** The set takes 10% and asks shops for 25%. Shop A agreed, shop B did not, the third product is the platform's.

| Line | Price | Discount | Platform | Shop |
|---|---|---|---|---|
| Shop A | 53.00 | 5.30 | 3.97 | 1.33 |
| Shop B | 50.50 | 5.05 | 5.05 | 0.00 |
| Platform | 216.00 | 21.60 | 21.60 | 0.00 |

**A coupon in dinars.** 5.000 KWD off an order of 12.345, 7.250 and 3.105, 33.33% of it the shop's.

| Line | Discount | Platform | Shop |
|---|---|---|---|
| 12.345 | 2.719 | 1.813 | 0.906 |
| 7.250 | 1.597 | 1.064 | 0.533 |
| 3.105 | 0.684 | 0.456 | 0.228 |
| **Sum** | **5.000** | **3.333** | **1.667** |

Return the first line and the platform gets 1.813 back. Return the other two and it gets 0.456 and 1.064: 3.333, and not a fils more.

## Which offers have to say who pays

| Offer | Who pays | Where it is set |
|---|---|---|
| Coupon of the platform | platform, shop or shared | the coupon screen, *discount bearer* |
| Coupon of a shop | the shop | nowhere: it is the shop's own |
| Set of products (`bundle` section) | platform, shop or shared | the section in Theme Studio. A set that says nothing takes its discount off the platform's own products only, as before |
| Flash deal, feature deal, deal of the day | the owner of the product | they take nothing off a price; they show products with the discount those already carry. The screens say so |
| Clearance sale | whoever sells the goods | made by the shop for its own goods and by the platform for its own |
| Bought together | nobody | it recommends and discounts nothing |
| Referral discount | the platform, always | unchanged at the sale. It goes back to the platform on a refund, and a shop that takes the money itself is paid it: see [below](#the-referral-discount) |
| Free delivery over an amount | the bearer it already has | unchanged. A free-delivery **coupon** follows the rules above |
| Sale at a till | as before | a till writes no record |

## Screens and API

- Admin: the coupon form (`shared` and the shop's per cent), *Answers of the shops* beside the coupons, the set in Theme Studio, the lines of who paid on an order. Publishing a theme warns when a set asks shops that
  have not agreed.
- Shop: *Offers of the platform* under promotions: what is asked, who answered and when, agree, refuse, stop, an agreement beforehand, the history.
- API of the seller: `GET /api/v3/seller/platform-offers` (`amounts` are written in the money of the coupon's market), `GET …/platform-offers/history`, `POST …/platform-offers/answer`, `PUT` and
  `DELETE …/platform-offers/standing-agreement`.
- App of the seller: *Offers of the platform* in the menu and over the coupons, shown while `is_offered` is true and the role manages promotions: the same list, answers, agreement beforehand and history. Who paid
  for each discount stands with the earning of an order.
- Reports: the expense, transaction and earning reports count each party's own part. A report shows a discount as it was given at the sale; what a refund took back is on the refund and in the ledger.

`coupon_discount_bearer` of an order may now be `shared`. Neither released app branches on the value.

## What changes for a coupon that exists

A coupon of the platform that names the shop as its bearer is, from the day the migration runs, paid for by the platform until the shop agrees. That is the rule of the decision, and it costs the platform money
from day one. Before the migration, look in the coupon list for the platform's coupons that the vendor bears, and end those that should not go on. After it, *Answers of the shops* lists them, and each shop
finds its own in its panel.

For orders with the record, a refund takes the platform's part back from the shop. The rule of 2026-12-23, by which the shop kept it, stays for the orders without one.

## The referral discount

The discount a customer gets for having been referred is the platform's, always. The owner decided two things about it on 2026-12-26, both for new orders only.

1. **It goes back with the goods.** Asked, in Arabic: the "invite a friend" discount is paid by the platform; when the customer returns the whole order it stays with the shop today (goods 100, 10 off, the shop is left
   10 richer); should it go back to the platform like the coupons, for new orders only? Answered: «نعم».
2. **A shop that takes the money itself is paid it.** Asked: a shop that ships itself and collects the cash receives 90 of goods of 100, and the platform does not make up the 10, while it does for a coupon it pays;
   «هل تدفع المنصة خصم «دعوة صديق» للبائع الذي يوصل بنفسه ويستلم النقد، للطلبات الجديدة فقط؟» Answered: «نعم للطلبات الجديدة».

**New and old are told apart by the order, not by a date.** An order placed from now on has a row of source `referral` in `order_discount_shares` for each line. An order without one was placed before, and is settled,
returned and reported as before, also when it is delivered or returned later. An edit never gives an older order the record.

Goods of 100.00, 10.00 off for the referral, commission 7.5%, the commission of a refund given back, what the shop holds without the delivery charge:

| | Older order: delivered | returned whole | New order: delivered | returned whole |
|---|---|---|---|---|
| The platform holds the money | 92.50 | 10.00 | 92.50 | 0.00 |
| The shop ships and takes the money (cash, or paid outside the platform) | 82.50 | 0.00 | 92.50 | 0.00 |

- Returned in part, the platform gets back the same per cent of each share as of the money returned, in whole coins, and the last refund takes exactly what is left.
- The refund asks a shop for the discount only when the order was settled with it, so never for more than it was paid.
- In the seller ledger a line has always stood at its price before this discount. The sale therefore needs no entry of its own, and on a refund the discount is a part of the entry of the refund.
- **An edited order keeps the discount.** An edit used to leave it on the order and charge the customer without it: goods of 100.00 with 10.00 off, saved again unchanged, cost 100.00. A shop that takes the money itself would
  then hold the 100.00 and be paid the 10.00 too. A new order costs the goods less the discount after an edit too, and no less than nothing. An older order is edited as before.

## Proof

`tests/Unit/DiscountShares` and `tests/Feature/DiscountShares`. `ManyRandomOrdersAreAccountedForTest` places, delivers and refunds random orders in two- and three-decimal currencies and holds every one of them to
its parts, its ledger and its wallet.
