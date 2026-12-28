# What was repaired while every page was drawn anew

Every page was opened and used while it was redrawn, and what did not work was put right in the same change. This page says how things are now, so that a
later reader knows which behaviour is meant. No rule about money, stock, tax, refunds or rights was changed.

## Figures and money

- A chart or a total of the panels never adds amounts of two currencies; each currency stands on its own. The last day of a period is counted.
- Money that a shop has already withdrawn, or that waits to be paid out, is not shown as available.
- The wallet of a rider shows what can be withdrawn. The purse of a shop says how each amount came about, and the lines of an order's earnings add up, with the tax on its own.
- Printed and exported amounts read "SAR 99.32"; a discount in percent reads "15%".
- An invoice says whether it has been paid, prints on a true A4 sheet, and is one paper for the platform, a shop and a customer.

## Forms and windows

- A shop's withdrawal window opens for every way of being paid. A coupon that already runs can be edited. A profile with a verified telephone can be saved. A rule of a shop's automation can be saved.
- What the server refuses is said under the field it is about, in the reader's language, on the forms of coupons, products, costs, sign-in and registration.
- An answer that does not come is said, the button comes back, and the page shows what the server holds. This holds for the basket, the tills, switches and lists.
- Resending a notification says whether it was sent. A second answer to a contact letter stands beside the first.
- Leaving the till keeps the sales that were held. A number typed at the till is told to the server before the order is placed.

## Lists, search and exports

- The filters that were chosen stay on the second page and in the exported sheet. The filters of shops, reviews and withdrawals narrow what they name.
- The search of the panels finds pages, orders, products and people by the words of the reader's language and opens only what the reader may open.
- A deal shows its own clock. "Asked for by customers" belongs to the product it stands on. A favourite is filled for the person who chose it.

## Languages

- A date, a waiting time and a counted noun are written in the language of the reader, in letters, papers, notices and both apps. A paper is read from the side of its language, also when an app asks for it.
- One thing has one name: about 150 things carried two Arabic names.
- The page of MTN Cash, the installer and the pages of a refusal speak the reader's language.

## What people see and may do

- Text that customers and shops write is shown as text everywhere, and a film on a product page comes from YouTube only.
- A person with few rights is not led to a page that would refuse them and sees no amounts without the right to them.
- A customer can still fetch a file they paid for after the product has left the shelf. The code for a download may be tried ten times a minute.
- A deleted product is still named in the orders that hold it.

## The theme editor

- The editor asks a section only about what it has: no manner of a heading where there is no heading, no shape of pictures where the section gives its pictures a shape of its own. What was stored before is kept, and the apps are sent the same fields.
- A chosen main colour also colours the light at the foot of the page. The newsletter follows the manner that was chosen for its heading.
- Articles in a grid take the shape of picture that was chosen for their section. The picker of shops begins with the shops that sell in the selected market.

## Speed

Pages that asked the database once for each row ask for all rows together. Measured on the same data, before and after:

| Page | Questions before | Questions now |
|---|---:|---:|
| Profit of a year | 20,156 | 90 |
| App builder, health of the app | 7,190 | 66 |
| Overview of the costs | 4,984 | 87 |
| Report on expenses | 3,360 | 42 |
| Report on wallets | 2,938 | 90 |
| Campaigns | 1,506 | 34 |
| Earnings of shops | 769 | 68 |

Tests hold these pages to a fixed number of questions however long the list is. The best sellers of the first page are kept for five minutes.

## To do once when this is deployed

`php artisan analytics:rollup --days=N`, with N at most the setting `analytics_retention_event_days`, fills the days before the deployment.
