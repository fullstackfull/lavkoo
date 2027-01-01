# Plans under the price

What stands in the code of this part, what is next, and where whoever goes on starts. The rules are in [PROGRAM.md](PROGRAM.md). Everything is off in every shop: without a published version that shows a
company, no page, no answer and no list is another one.

## Where it stands

| Ability | State |
|---|---|
| One lender once whoever carries it (valU by three gateways), several plans of one lender, bank instalments apart, "see the plans when you pay" | built, tested with invented plans, looked at in a browser in Arabic and English, EGP |
| In the basket: the length that was chosen stays, and a plan that asks for other money is said before one goes on | built, tested, looked at in a browser; the checkout asks for approval again by itself (part Doors) |
| The plans for a product, variant and quantity, or for the basket: price worked out by the server, companies by the engine's own choice | built, tested on invented companies |
| A plan from the provider's calculator, its widget, or an approved and dated table; never a price divided by habit | built; the providers' own sources are of the part Pay later |
| Website: under the price, in quick view, in the basket; strip of companies, comparison as a window or a sheet | built, looked at in a browser: phone and computer, Arabic and English, SAR and KWD, light and dark |
| Panel: order, switches, conditions that only narrow, tables approved by a second person, logos, draft, versions, back, preview | built, tested |
| A widget a provider demands and "hide" contradict each other: publishing is refused | built, tested with an invented demand; no connector states one yet (`DemandsItsWidget`) |
| Logos | place to upload built; no file of a provider is in the repository, see below |
| `gateway_image` in `storefront_pay_later_methods`, and a company in one list only | built, tested |
| The customer app: product page, product sheet, basket, comparison, one row for a company named twice | built, tested, on `claude/pay-plans` of `fullstackfull/lavkooapp`; not seen on a real phone |
| A plan of a real provider | not tried: needs its test account |
| Switch in a live shop | not switched on in production |

**First step for whoever goes on:** run `tests/Feature/PaymentEngine/PayPlans`, then let each connector of the part Pay later say what its contract demands by `App\Services\Payments\Bnpl\Plans\DemandsItsWidget`.

## How it is put together

- `PayPlans/PriceBeingShown` works out the price and who asks. Nothing of an amount is taken from the browser. A choice without a price gets no answer.
- `PayPlans/PlansUnderAPrice` asks the engine who is eligible, then `WhatNarrows`, then one plan per company. `PlanThatStands` refuses a plan whose rows do not add up to its total.
- `PayPlans/PlansInWords` writes the sentences once, for the website, the preview and the app. "Every month" is said only when the dates are a month apart; "no fees" only when the provider said zero.
- A company that has to be asked is asked by a request of its own (`waiting`), so a slow one holds up nobody and one that is down is left out.
- `resources/assets/lavkoo/areas/pay-plans.js` is `<lk-later>`. It listens to `lk:price`, throws away an answer to a choice that was left and keeps an answer a minute at most.
- The basket is asked by POST: reading its prices refreshes the tax of its lines, as the page of the basket does, and a GET must not write.
- A lender inside a gateway is no gateway. `PayPlans/Data/WhoLends` names it as the engine does (`RoutingOffer::name()`, such as `pay_later:valu`), `PlansOfALender` asks the accounts that carry it by `decide()` and the contract `PlansOfAWay`; each plan keeps the account it came from. `PlansKeptAWhile` keeps an answer 60 seconds, apart by amount, currency, market, channel, account, its settings and the version of the rules.
- A plan carries `chosen_by`, the mark that ties it to its account and amount (`PlanMark`), and `promise`: its number of payments and a sign that is another as soon as the money is another.
- The lenders the gateways carry today say their plans only while one pays (see [egypt.md](egypt.md)), so they show no figure until one of them is given a source.
- Pressing a company starts nothing. It is remembered in the window of the browser as `lk.payLater` (a gateway or the name of a way) with the `promise` of its plan as `lk.payLater.plan`; the checkout may read them and need not follow them.

| Address | |
|---|---|
| `GET /pay-plans/product/{id}`, `POST /pay-plans/basket` | the website, answer already drawn |
| `GET /api/v1/pay-plans/product/{id}`, `POST /api/v1/pay-plans/basket` | the app, answer in figures and words. `/api/v1/config` carries `pay_plans: {product, cart}` only where a shop shows them, and an app that does not find it asks nothing |
| `admin/payments/plans`, `admin/payments/gateways/{gateway}/plans` | the panel |

## What it adds to a page

Measured on 2027-01-01 on a served trial shop (SQLite, one process), 24 requests of the product page each, off and on taking turns:

| | off | on |
|---|--:|--:|
| time of the server, middle value | 223 ms | 223.5 ms |
| questions to the database | 93 | 93 |
| size, not compressed | 115,048 bytes | 116,844 bytes |

The answer is asked when the browser is idle: 135 ms, 45 questions, 1.9 KB; once more for each company that has to be asked. Style and script: 1.3 KB and 3.3 KB compressed, fetched only where the part stands.

## Logos

No logo lies in the repository: it is public, and the files are given to merchants of a provider. Until somebody uploads one, the name stands as text. Nothing is drawn by hand or taken from another shop.
Looked up on 2027-01-01:

| Provider | Where its files are | What it says |
|---|---|---|
| Tabby | <https://docs.tabby.ai/marketing/ksa/logos>, with a file of all logos | the badge is the first choice, a "T payment badge" beside other ways to pay, at least 24 px high, clear space around it |
| Tamara | the merchant kit, <https://files.tamara.co/public/merchant/merchant-kit-10102025/tamara-merchant-kit-en.pdf> | only approved files; not stretched, recoloured or altered. The kit calls itself confidential, so ask before anything of it is published |
| Deema | none found; documentation <https://docs.deema.me> | ask the provider |
| Taly | none found; <https://taly.io> | ask the provider |
| Madfu | none found; <https://madfu.com.sa> | ask the provider |

The upload asks where the file is from and what the provider allows. Files for a light and a dark ground are kept apart.

## Pictures

Invented products, companies and plans.

![Phone: Kuwait in Arabic, Saudi Arabia in English](pictures/pay-plans-phone.webp)
![Computer](pictures/pay-plans-computer.webp)
![Egypt on a phone: a lender with two plans, the comparison, and the basket after the number changed](pictures/pay-plans-egypt-phone.webp)
![Egypt on a computer](pictures/pay-plans-egypt-computer.webp)
![Dark, and in the basket](pictures/pay-plans-dark-basket.webp)
![The panel](pictures/pay-plans-panel.webp)
