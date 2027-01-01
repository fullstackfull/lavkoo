# Iraq as a market of this shop

State: Iraq can be laid as a draft beside Egypt and Syria, and it was taken from a draft to an open market to a stopped one **in test databases only**. **No market is opened, and nothing here opens one.** No provider, courier or SMS account was contacted.

Next: the answers of the owner at the end. First step after that: turn the switches on at the test server and lay the draft there.

## Where this stands, for whoever goes on

Branch `claude/market-iraq`, draft request 372 against `claude/payments-base`.

- **Done:** the draft with its places, the repair of the address form, the tests, the pictures, this page and the guide.
- **Tests:** `tests/Feature/PaymentEngine` (1,272), `tests/Feature/Payment`, `tests/Feature/Address` (1,459) and `tests/Unit/Address` pass. `tests/Unit/{Architecture,Localization,Payments}` fail in exactly the tests that fail on `claude/payments-base` (15, 8 and 3). `tests/Unit/Ci` had two failures more than the base, both in the migration register; its script wrote it again and they pass. `tests/Feature/Payments` has 11 failures here and 11 on the base.
- **Not done:** `tests/Feature/Storefront` was stopped before its end, so it has no result.
- **Next step:** join the three branches of the gateways and run `tests/Feature/PaymentEngine/Iraq` again with the real code of the six; run `tests/Feature/Storefront`.
- **Arabic for the reader:** `arabic-review-guard` counts 306 new lines (names of places, notes of the draft, test data). They belong in `docs/gcc/ARABIC_TEXT_FOR_REVIEW.md`, which `docs/gcc/tools/list_arabic_strings.py` writes; that is done once on the joined branch.

It uses what Egypt and Syria use: [markets.md](markets.md) describes the files, the command, the page and the switches. The six ways to pay are in [iraq.md](iraq.md). How to open and stop it, for the owner: [iraq-market-guide-ar.md](iraq-market-guide-ar.md).

## What the draft says

| | Iraq |
|---|---|
| Path, currency, clock | `/iq`, IQD, Asia/Baghdad |
| Languages | Arabic and English; Arabic is opened first |
| Mobile | +964 and ten digits beginning with 7. `0770…`, `770…`, `+964770…` and `00964770…` are one number: the zero is dropped once |
| Postal code | five digits, may be left empty |
| Places | 18 governorates and 315 cities and areas, chosen from a list |
| The dinar | three decimals in the books, as the configuration already said for IQD. 25,000 dinars are 25000 everywhere |

- Places: [OCHA, COD-AB Iraq](https://data.humdata.org/dataset/cod-ab-irq), from the Central Statistics Office of Iraq, licence CC BY-IGO, read 2027-01-01. Some Arabic spellings were changed to the daily ones.
- Postal code: the page of the Universal Postal Union on Iraq, of 2005, read 2027-01-01.
- Halabja became a governorate in 2025; the list of places still puts it in Sulaymaniyah, and so does the draft.

## What is missing before it opens

Nothing of this is filled with an invented value. The setup page of the market shows the same list and refuses "ready" while one of the first nine is open.

| Missing | Who decides | Stops the opening |
|---|---|---|
| The dinar among the currencies, with its sign | Finance manager | Yes |
| The company that sells in Iraq | Owner | Yes |
| Tax approved, or written that there is none | Tax adviser in Iraq | Yes |
| Legal texts published, in Arabic and English | Who may approve them | Yes |
| Legal review of them | Lawyer in Iraq | Yes |
| One way to pay, confirmed for Iraq | Finance manager | Yes |
| A way of sending with its price, confirmed for Iraq | Operations manager | Yes |
| A warehouse that sends to Iraq | Operations manager | Yes |
| One product with a price in dinars and stock | Shop manager | Yes |
| Smallest order, free delivery from | Finance manager | No |
| The wallets and points of Iraq opened (step "stock, prices and products") | Finance manager | No, but open them before the first sale |
| An SMS account for +964 | Technical manager | No, but no code is sent without it |
| Whether an e-mail is asked for | Owner | No. Undecided, the address form asks for it as it does elsewhere |
| Cities the courier reaches, days, where returns go | Operations manager | No, the system cannot check it |

Turn these on at the server as well, or check them first:

| Switch | Why |
|---|---|
| `GCC_STOREFRONTS_ENABLED`, `GCC_DYNAMIC_MARKETS`, `GCC_LIFECYCLE_OPENS_A_MARKET`, `GCC_STOREFRONT_PATHS`, `GCC_STOREFRONT_CURRENCY` | Without them `/iq` is not reached |
| `ADDRESS_OTHER_MARKETS_PLACES`, and the address system on | Without them the shopper writes the city by hand |
| `GCC_CROSS_BORDER_SHIPPING` | **While it is off an address in another country is accepted at the checkout of any market.** With it on, Iraq refuses a Kuwaiti address (tested) |
| The general number of decimals at 3 | The dinar is not ready with 2 |

A seller who sends by themselves needs a way of sending of their own for Iraq. Without it their goods stay in the basket and the page says that delivery is not available.

## The gateways

An account of Qi Card, ZainCash, FastPay, FIB, AsiaPay or Wayl is placed in Iraq from the present page of gateways. The code of the six comes with their own branches; here they are tested under their names with a stand-in. A placed account names this shop and its company only, and says nothing of another shop: whether the contract allows a second shop is the provider's answer, in writing.

## A fault that was found and repaired

The address form never showed the governorates of a market that was added from the register: it compares the country in small letters and was handed "Iraq". The free text city stood there instead. Egypt and Syria had the same fault and are repaired with it.

## What was tested

| Test | What it holds |
|---|---|
| `TheDraftOfIraqTest`, `TheMarketsThisShopPreparesTest` | Laid twice is one row; open, stopped and archived ones are not touched; the other markets and the country of the shop stay; phone, places, decimals |
| `TheJourneyOfIraqTest` | Refused while something is missing; 25,000 dinars ordered to Baghdad and to Erbil; change of country looks again at goods, price, coupon, stock and address; wallets apart; after a stop no sale, while tracking and returns go on |
| `TheWebsiteOfIraqTest` | The real pages: nothing outside before it opens, a product link opened directly, the choice kept, back to Saudi Arabia, stopped |
| `APaymentOfIraqIsFinishedAfterTheMarketStopsTest` | A payment that comes back after the stop is counted once, and part of it is refunded in dinars |
| `AGatewayIsPlacedInIraqFromThePanelTest` | The six keys placed in Iraq from the panel |

Then by hand, in a browser, on a local copy with made-up data (MariaDB 10.11): every step of the setup page, ready, opened, two orders paid on delivery (Baghdad and Erbil, 30,000 dinars with delivery), the invoice of one of them, stopped, tracked while stopped, resumed.

**Not done:**

- `installation/backup/database.sql` is not in the repository, its history or this machine, so it was not imported. The tables of the local copy came from the tests' own description of the shop and the migrations written since.
- In the browser no refund was made and no gateway was used; both are covered by the tests above with a stand-in.
- No real SMS was sent, and the two apps were not opened. What the server answers them is tested.
- The legal texts of the local copy were written by a script and not through their page.

## Pictures

All from that local copy; every name, company and price in them is made up.

| The draft | Before it opens |
|---|---|
| ![The draft in the panel](pictures/iraq-market-draft-list.webp) | ![What is missing](pictures/iraq-market-draft-readiness.webp) |
| ![/iq is not there for a visitor](pictures/iraq-market-hidden.webp) | ![Open, in the panel](pictures/iraq-market-open-panel.webp) |

| Open | |
|---|---|
| ![Product](pictures/iraq-market-product.webp) | ![Basket](pictures/iraq-market-basket.webp) |
| ![Address in Baghdad](pictures/iraq-market-address.webp) | ![Payment](pictures/iraq-market-payment.webp) |
| ![The order in the panel](pictures/iraq-market-order-panel.webp) | |

| Stopped | |
|---|---|
| ![What a visitor sees](pictures/iraq-market-stopped.webp) | ![An earlier order is still followed](pictures/iraq-market-track-stopped.webp) |

## Decisions that can be changed

- Arabic is the first language.
- Halabja stays in Sulaymaniyah until the official list moves it.
- Baghdad is a governorate and its areas (Al-Mansour, Karrada and so on) are its cities, as in the official list. "Baghdad" is chosen first and the area after it.
- A dinar is written as the shop writes its other dinars, with three decimals: `25,000.000`.

## Questions for the owner

1. Which company sells in Iraq, and is it registered there?
2. Who are the tax adviser and the lawyer?
3. Should a price be written `25,000` in Iraq instead of `25,000.000`? It would be a small change of its own.
4. Is the e-mail of a customer asked for in Iraq?
5. Which courier, which warehouse, and do both serve Erbil and Baghdad?
6. Which SMS provider sends codes to +964?
7. Do the providers allow their accounts in this shop, in writing?
8. Who from Iraq reads the names of the places once?
