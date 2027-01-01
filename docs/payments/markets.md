# Egypt and Syria as markets of this shop

Iraq is laid by the same draft file: [iraq-market.md](iraq-market.md).

State: the drafts, their page, the list of who decides what, the amounts of a market, the rule of the customer's e-mail and the unit of a currency that has two are built. **No market is opened, and nothing here opens one.** Nothing of this was tried with a provider: there is no test account yet.

Next: the owner's answers to the questions at the end. First step after that: number 1 below, on the test server.

## What belongs to this shop alone

| File | What it is |
|---|---|
| `database/data/only-in-this-shop/markets.json` | The drafts (Egypt, Syria and Iraq): names, path, currency, clock, languages, phone and postal code |
| `database/data/only-in-this-shop/places/*.json` | 27 governorates and 314 cities of Egypt, 14 governorates and 272 subdistricts of Syria, 18 governorates and 315 cities of Iraq |
| `database/data/only-in-this-shop/README.md` | Why the folder is not carried |

Whoever carries the core to the other six shops leaves the folder `database/data/only-in-this-shop/` out. `scripts/ci/drift-from-the-core.php` does not call it missing in a shop, and does call it drift where a shop has it. A shop without the folder has no page of drafts (404), no link to it, and no market, company, warehouse or place from it: `DraftsOfMarketsInThePanelTest` and `MarketDraftsAreLaidSafelyTest` prove it.

## What the drafts say, and from where

| | Egypt | Syria |
|---|---|---|
| Path, currency, clock | `/eg`, EGP, Africa/Cairo (it moves in summer) | `/sy`, SYP, Asia/Damascus |
| Mobile | +20, ten digits beginning 10, 11, 12 or 15 | +963, nine digits beginning 9 |
| Postal code | seven digits | none in use |
| Smallest coin | two decimals | two decimals |

Read on 2026-12-31: postal codes from the Universal Postal Union ([Egypt](https://www.upu.int/UPU/media/upu/PostalEntitiesFiles/addressingUnit/egyEn.pdf), of 2023; [Syria](https://www.upu.int/UPU/media/upu/PostalEntitiesFiles/addressingUnit/syrEn.pdf), of 2004); Syrian numbers from the [ITU bulletin 1344](https://www.itu.int/dms_pub/itu-t/opb/sp/T-SP-OB.1344-2026-OAS-PDF-E.pdf); Egyptian numbers from libphonenumber, which is not an official source; places from OCHA (CC BY-IGO). The source has the Egyptian places in English only: their Arabic names were written for this shop and somebody from Egypt has to read them once.

**The Syrian pound changed on 1 January 2026.** One new pound is 100 old ones and the code is still SYP. [Which pound](#new-or-old-pounds) is asked in the panel. This rests on a search result that quotes the UN Treasury page of rates; the page itself could not be read from here, so the finance manager confirms it.

A postal code is checked only in the markets named in `GCC_POSTAL_CODE_ENFORCED_IN` or its general switch. It ships off, and an empty code is always accepted.

## The customer's e-mail

Each market has one setting, in its setup under language, phone and addresses. It is kept in `business_settings` under `customer_email_of_markets`; there is no migration.

| Value | What is asked |
|---|---|
| Not decided | As before this setting. Every market but Egypt is here |
| `always` | Before every order, every payment and every top-up of the wallet. The draft of Egypt is born with it |
| `when_the_way_to_pay_needs_it` | Only for a gateway in `CustomerEmailRule::GATEWAYS_THAT_NEED_IT` |
| `not_required` | Never, and a guest may leave it out of the address |

The server asks (`storefront.email` on the twelve routes that place an order or start a payment). It looks in the account, then in the address of the order, then in the other saved addresses of that customer. Only when none has one does it want the field `customer_email` beside the order:

- The app is answered 403 with `errors[0].code = customer_email`; the website is sent back with the message, or answered `{"status":0,"code":"customer_email"}` where it asked without leaving the page.
- What is typed is kept with the address of the order, so it is asked for once. It is never written into the account: there it would be a way to sign in that nobody proved.
- A till, the payment of what is left of an order that exists, and the answer of a provider are not asked.

The list of gateways that need it stands on their documents and was **not tried with the provider**.

## New or old pounds

A draft may say `currency_has_two_units`. The setup of that market then asks, in the step of the money, which pound the prices are in and which one each gateway that may collect there and each way of sending counts in. Nothing is chosen beforehand.

Until all of them say the same, the currency is not ready: the market cannot be marked ready, and one that is open stops selling the moment a new courier or gateway is added that has not said it. Nothing is converted. A provider that counts in the other pound is not used there.

## Laying the drafts

- In the panel: Storefronts, Register of markets, **Drafts of new markets**. The page shows what would be added and what stays. The button writes.
- On the server: `php artisan gcc:markets:draft` shows the plan; `--apply --by="name of the person"` writes.

A second run changes nothing. A draft that is there is given only what is empty in it; what a person wrote stays and is shown as different. A market that is ready, open, stopped or retired is not touched, and neither is one the configuration describes. The switch of this ability is the register of markets itself together with the folder: with either missing nothing can be laid.

## What each switch does

| Switch | Alone it does | What a visitor sees of a draft |
|---|---|---|
| `GCC_STOREFRONTS_ENABLED` | Lets more than one market be in force | Nothing |
| `GCC_DYNAMIC_MARKETS` | Makes the rows of the register known to the panel, to pages, commands and workers | Nothing |
| `GCC_LIFECYCLE_OPENS_A_MARKET` | Lets a market a person opened be reached | Nothing |
| `GCC_STOREFRONT_PATHS` | Gives reached markets their address, `/eg` | Nothing: `/eg` answers 404 |

All sixteen combinations are tested. An open market is reached only with the first three on, and turning them on brings no other market with it.

**Look before turning on the third.** A market of the Gulf that was once opened and then stopped becomes visible again *as stopped*, with its message, and sells nothing. One that was never opened stays out. `php artisan gcc:storefront:state` lists the state of each.

The panel's one button "sell in several countries" turns the same switches on and empties the cache. When they are changed on the server instead: cache the configuration again, clear the cache and restart the workers. A worker reads the register again before each job, but its own switches only when it starts. `STORE_HOME_COUNTRY` and `config/home.php` are not touched.

## Opening one market: the steps of the owner

Each market goes this way alone. Every step is on the setup page of the market, which names what is missing and who decides it.

1. Lay the drafts and read both identities.
2. Money: add the currency under Currencies with a rate the finance manager gives, then the smallest order and the free shipping amount. Empty means none. In Syria, say which pound the prices are in.
3. Company and tax: the owner names the company that sells; a tax adviser of the country approves the tax, or approves in writing that there is none.
4. Legal texts written, approved, and read by a lawyer of the country.
5. Payment: at least one way confirmed for this country, by a person, with a reference. A gateway confirmed elsewhere does not count, and an empty list is never filled from another country.
6. Shipping: a method for this market with its price, confirmed; the courier says which cities it reaches and in how many days.
7. Warehouse, then a product with a price in the money of the market.
8. Theme looked at.
9. Storefronts page: **Mark as ready** (one person, with a reason). Nothing opens.
10. Storefronts page: **Activate** (with the reference of the approval). From here visitors see it.

To stop it: **Pause** on the same page, with a message. Only this market stops selling; the customer still follows, returns and asks about earlier orders, and the other markets go on. **Resume** asks for all the prerequisites again.

## What was checked and what was not

- Offers, coupons (in the basket, the till, the seller's and the admin's lists, campaigns and profiles) and the bonus of the wallet end at midnight of the market in a market that was added. The six keep the day of the platform's clock, as before.
- An address in each of the two, city included, is saved and ordered to: seven digits in Egypt, no postal code in Syria. The rule of the postal code speaks only while the address system and its own switch are on.
- All tests of this part pass on SQLite and on MariaDB 10.11 in strict mode.
- The full test world (`scripts/staging-world`) was not run: it needs `installation/backup/database.sql`, which is not in the repository. The scenario `tests/Browser/validation/add-the-two-markets.js` was therefore not run; it is ready, with the postal codes of the two countries. Its prices are invented.
- No provider, courier or SMS account of either country was contacted.

## Questions for the owner

1. Which company sells in each country, and is it registered there?
2. Who are the tax adviser and the lawyer for each country?
3. Which SMS provider sends the codes to +20 and +963, and under which approved sender name?
4. Which courier delivers in each country, and where do returns go?
5. Who from Egypt reads the Arabic names of the places?
