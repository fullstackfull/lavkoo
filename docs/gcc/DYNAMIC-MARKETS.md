# Dynamic markets: adding a country from the panel

Rows F-042, F-043 and F-044 of [FEATURE_CLASSES.md](./FEATURE_CLASSES.md), from the owner's directive "Dynamic Market Expansion" of 2026-12-25. Coded and tested on
synthetic data. **Nothing is switched on, no market is opened, no migration has run on live data.** Egypt and Jordan appear in tests only.

## What it is

| Question | Answer |
|---|---|
| Where the markets are described | `config/gcc.php` describes the six that ship. The table `markets` (model `Market`) describes any that a person adds. |
| What the platform reads | The same configuration keys as before. When the application boots, and before each job of a worker, `App\Services\Markets\MarketRegister` lays the rows into them: `gcc.storefronts.countries`, `.currency.decimals`, `.phone`, `.postal_code.markets`, `.language.by_country`, `.language.lists_by_country`, `.market_accounts.*`, the register of gateways and `address.markets_whose_places_are_checked`. No reader knows of a second source, because there is none. |
| Whether a market sells | The lifecycle, as before (draft, ready, active, paused): [I2-11-STORE-LIFECYCLE.md](./I2-11-STORE-LIFECYCLE.md). A row never says it: a market that was added is always laid with `active` false. |
| Shop, country, company | Three things. `code` is the key of the shop, `country` where it stands, and the company is a row of `legal_entities` of that country. A second shop in a country takes a code from `XA` to `XZ` and shares the company, the tax, the phone rule and the wallet of the country. |

## The switches

| Switch | Ships | What it does |
|---|---|---|
| `GCC_DYNAMIC_MARKETS` | off | Off: `config/gcc.php` is the whole answer, and no query is made for any market it describes. Only a record that names a market which is not in it makes the register be asked whether that market is one of its own. On without the table, or with an empty one: the same answers. |
| `GCC_STOREFRONTS_ENABLED` | off | As before: without it there is one storefront. |
| `GCC_LIFECYCLE_OPENS_A_MARKET` | off | Without it a market that a person took to "active" is active in the panel and **no visitor reaches it**. A market that was added can be opened in no other way. |
| `GCC_LEGAL_ENTITIES` and the switches of tax, currency and gateways | off | As before. The review of the setup names what is missing while they are off. |

### One switch in the panel for the ones a shop needs

A shop of one country keeps all of the above off, and nobody who buys, sells or works there is asked for a country. Its owner turns the whole set on from **Countries → Selling in several
countries** (a master account and its password), and off again. The switch is the setting `multi_country_mode` (`App\Services\Storefront\MultiCountryMode`): when the application boots,
and before each job of a worker, it turns on what `gcc.multi_country.turns_on` lists and the server left off. It refuses to turn off while another country holds products or orders, and it
says so instead of offering a switch where the server's own configuration turned the storefronts on. Which staff see which country is not part of it: that is decided per person.

Which country a shop is a shop of is one word, `STORE_HOME_COUNTRY`, read by `config/home.php`. It is chosen before the migrations run, because they write it on every row, and is not moved
afterwards.

## Why two descriptions cannot contradict each other

- Of a market of the file, a row may change **only** its name, its names per language, its time zone, its languages, the pattern of its mobile numbers, the pattern of its
  postal code and whether the places of an address are checked (`MarketRules::CHANGED_ON_A_SHIPPED_MARKET`). Its code, country, path, currency, decimals and dialling code
  stay the file's, whatever somebody types into the table.
- A row that contradicts an entry in force (a path or a dialling code that is taken, another count of decimals than the currency has, three letters that are no currency, a second shop in another currency than
  its country, an unknown time zone) is refused when it is written, and is left out and reported when it is read.
- The decimals of a currency are not asked. They are the minor units of ISO 4217, kept in `App\Services\Markets\WorldCurrency`; the number PHP's ICU gives is how amounts are written in
  shops (none for the dinar of Iraq, which has three), so only the list of codes is taken from there. The register keeps money of two and of three decimals, and refuses every other count.
- A dialling code is taken by one country, except where the ITU gave one code to several (the United States and Canada, Russia and Kazakhstan, and nine more in `MarketRules`) and their
  numbers are as long as each other. A number is kept as its code and its digits, which are then the same whichever of the two it is read for.
- `php artisan gcc:markets:compare` lists every difference between the rows and the file, and says which of them is a contradiction.
- The code of a market never changes. Its country, path, currency, decimals and dialling code can be put right until the first record names the market, and never afterwards.
- A fixed offset is refused as a time zone. `Africa/Cairo` moves its clock by itself.

## Adding a market

Panel, "Storefronts", "Register of markets", "Add a market". One page asks for identity, money, languages, time zone, phone and addresses, and writes a draft. The setup then has
eight steps, and each says what is there, what is missing and which existing screen does the work: identity; money; language, time zone, phone and addresses; company and tax; payment
and shipping; theme; stock, prices and products; review.

The shipping method is made on the screen the others are made on ("Shipping method"), which asks for the market once one was added. Its cost is typed, kept and shown in the currency of that
market, so it is refused until that currency is switched on. The six are not in that list: their methods are made as they always were. Making the warehouse and opening the wallets ask for
the password again and for a second person, where the shop's policy says so, and each leaves its line in the audit log.

A market that was added is ready only when all of this holds, and it stops selling when one of them is taken away:

1. its legal texts are published and approved, and their independent review is recorded;
2. its currency is in the list, switched on, and shown with all its decimals (Jordan needs `decimal_point_settings` of 3);
3. a company is registered for the country;
4. its tax is set and approved, or it is approved that there is none;
5. at least one way to pay is **confirmed for that country**;
6. at least one product can be sold there, with a price in its currency;
7. its theme is published on every surface;
8. at least one shipping method is confirmed for it;
9. it has a warehouse of its own.

The six are asked what they always were. A confirmation names who confirmed it, the reference and the day, is written to the audit log, and can be taken back.

**No provider is assumed.** A gateway that is confirmed for the six is laid for a new country as not confirmed. Cash on delivery and bank transfer, which are one switch for the whole
platform, are offered in a new market only after they are confirmed there. A marketplace or a courier whose map does not name the country does not serve it.

## Taking a market away

- **Retire**: nobody reaches the market or opens it, and everything sold there is read as before, in its currency and under its name. It can be taken back, and that opens nothing.
  Refused for the market the platform started in, for the storefront visitors see first, for one that sells, for one the configuration opens, and for a country with a second shop.
- **Delete**: only for a market that was added and that nothing names. Every text or JSON column of every table whose name speaks of a storefront, a market or a country is asked, and
  so are the settings and the audit trail. A setting counts when its key is about a storefront, a market or a country and ends in the code, or when its value holds the code in capital letters:
  `about_us` is not of the United States, and the language `in` is not India. The refusal names the tables. A list of tables was not written down on purpose: one would forget the table of tomorrow.

How it looks: [the register](./dynamic-markets/01-register.webp), [a new market](./dynamic-markets/02-new-market-filled.webp),
[payment and shipping](./dynamic-markets/07-payment_and_shipping.webp) and [the review](./dynamic-markets/10-review.webp). The data is synthetic.

## The migration plan

Nothing here has been carried out. Each step is the owner's, on a copy of the data first.

1. Take a backup and prove that it can be restored.
2. Deploy with `GCC_DYNAMIC_MARKETS` off. Nothing changes.
3. Run `2027_03_23_100000_create_markets_table`. It creates one table, touches no row and seeds nothing. The code works before it and after it.
4. Switch `GCC_DYNAMIC_MARKETS` on, cache the configuration again and restart the workers. An empty register changes nothing.
5. `php artisan gcc:markets:import` prints the plan. `--apply --by="<name>"` writes the six rows as the file has them. It can be repeated: a row that is there is left alone. This step is
   optional, because a market of the file gets its row with its first change.
6. `php artisan gcc:markets:compare` must say there is no difference.
7. Add the market as a draft and go through its steps.
8. Only then, by the owner's decision, `GCC_LIFECYCLE_OPENS_A_MARKET`, "ready" and "active" on the storefront screen, with the second person that screen asks for.

## The way back

| When | How | What is lost |
|---|---|---|
| Before any market was added | `GCC_DYNAMIC_MARKETS` off, configuration cached again, workers restarted | Nothing. The names, time zones and patterns changed for the six return to those of the file. |
| A market was added and never sold | The same. The rows stay in the table and are back with the switch. | Nothing. |
| A market has sold | **Do not switch the register off.** Pause the market, or pause and retire it. | Nothing. With the switch off its orders still say their shop and their currency code, with the right decimals, and the platform no longer knows that shop. What would count money there (finishing a payment, editing or taxing an order, its messages and its jobs) is **refused** with `MarketIsNotInForce` and is never done in riyals; a job that is refused can be run again once the register is back. The same holds while the register cannot be read. |
| Removing the table | `migrate:rollback` refuses while the table holds a row. | — |

## Where this departs from what was written before

- **Company, tax and their approval can be recorded from the panel, for a market that was added only.** For the six they stay with the console, as I2-07 decided. A country added from
  the panel "with no change of code and no deploy" could otherwise never be finished without a shell. The permissions are the existing ones of the legal side, who writes them is not who
  approves them, the approval asks for the password, and the audit line is the same. A second shop that is added inside one of the six changes neither of them for that country.
- **The new market form is one page and not three**, because no draft can be kept before the currency, the time zone and the phone rule are known. The eight steps stand from then on.
- **The review asks a new market for more than it asks the six** (warehouse, shipping, theme). Asking the six would have closed the Saudi shop on a missing row.
- **The catalogue is asked in the market's own context** (`StorefrontCatalogueReadiness`). Before, a visitor of one shop who asked whether another one sells was answered from his own shop's
  products, so an opened market looked empty. The answer for the shop the visitor is in did not change.

## What each part is proven by

| Statement | Test |
|---|---|
| Decimals, telephone numbers, shared dialling codes, what is history and what is not, and the refusal while the register is off or unreadable | `AMarketThatWasAddedIsRecordedAsItReallyIsTest` |
| Off, without the table, empty, and with the six imported: the same configuration, and no query while it is off | `TheRegisterOfMarketsIsLaidIntoTheConfigurationTest` |
| Adding, changing, retiring, taking back, deleting, and each refusal | `AMarketIsAddedChangedRetiredAndDeletedSafelyTest` |
| No fixed list answers for a new market | `NoListInTheCodeStandsInForAMarketThatWasAddedTest` |
| Readiness, asked one thing at a time, for Egypt, Jordan and a second Egyptian shop | `AMarketThatWasAddedSellsOnlyWhenEverythingItNeedsIsThereTest` |
| From an empty register to "active" by the forms of the panel, and every permission | `AMarketIsSetUpFromThePanelTest` |
| A real checkout in each of the three, own price, stock, tax, theme, wallet and points, and an unchanged history | `AMarketThatWasAddedIsAShopOfItsOwnTest`, `ThemeCopyToMarketTest`, `ProductCopyToCountryTest` |
| Both apps and the platform admin API are told the market and its name | `ASeventhMarketIsToldToBothAppsTest`, `tests/Feature/PlatformAdmin/MarketsTest` |

## What is not proven, or not there

- No provider was asked anything. No real payment, parcel or tax return exists for any new country.
- **Dinars need a gateway that was tested with three decimals.** `gcc.storefronts.currency.verified_three_decimal_gateways` is a list in the configuration, and it stays one on purpose.
- The sales channels, their couriers and the accounts of the fulfilment provider are described per country in `config/sales_channels.php`, `config/fulfillment.php` and
  `config/myfatoorah.php`, because each entry holds the address of a provider or the terms of a contract. A new country is "not offered" there until somebody who has the contract writes it.
- The amount above which a refund needs a second person is written per currency. A currency nobody wrote one for needs the second person for **every** refund as soon as any refund does.
- A market that was added keeps the balances of its customers under its own country from its first movement. A market of the file goes on using `wallet:prove-market-accounts`.
- Currencies without decimals (yen, won, CFA franc) are refused: no part of the platform was tested with whole units.
- Reports, orders and coupons count their days by the clock of the platform and not by the time zone of the market.
- An added market follows `default_policy` of the marketing consent (`opt_in` as it ships). Which rule a country's law asks for is a legal answer, and the panel does not offer a guess.
- A postal code is described by its number of digits. A country whose codes have letters is added with none, and its codes are then not checked.
- A new market starts without a theme of its own; one is copied from another market.
