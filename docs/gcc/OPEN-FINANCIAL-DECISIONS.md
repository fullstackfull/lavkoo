# The money questions that are the owner's, with what each answer costs

**Status:** nothing in this file has been implemented. It exists because parts of the plan cannot be finished without an answer that
is not a technical one: each option moves real money in a different direction, and picking one myself would be deciding what the platform
pays its customers and its couriers. Every figure below is **measured**, with the test or the line of code that produced it named, so the
decision can be taken on numbers rather than on description.

Sections 7 (2026-11-25), 8 (2026-11-30), 10 (2026-12-09) and 12 (2026-12-14) are the ones whose **safe default is already running**:
each is listed because a property is open, not because money is waiting on it. Section 8 is the one place in this file where a figure a
reader is shown is measurably wrong today, and the reason it is a question rather than a fix is that correcting it moves that figure.
Section 12 is the one where what is open is a POWER rather than a figure, and where today's default is the permissive reading.

The owner's instruction of 2026-11-24: *do not assume the loyalty point price, the courier settlement currency, or change the refund
behaviour automatically; implement the independent safe parts and prepare the cases that need a decision with the impact of each option.*
The independent safe parts are done and named at the end of each section.

---

## 1. What a loyalty point is worth (E-14, findings LF-1 and LF-2)

### What the platform does today

The same 100 points buy **two different amounts of money**, depending on which client the customer converts them in. Measured in
`tests/Feature/Loyalty/PointsToWalletFormulaCharacterizationTest.php`, with the store's default currency SAR at 3.75 to the dollar and
`loyalty_point_exchange_rate` set to 100:

| Where the customer converts | Formula in the code | What 100 points credit |
|---|---|---|
| Mobile apps / REST (`WalletPosting::loyaltyPointsConvertedInTheApi`) | `(points / rate) * Convert::default(1)` | **1.00 stored unit = 1 USD = 3.75 SAR** |
| Website (`loyaltyPointToLocalCurrency`, `app/Utils/currency.php:204`) | `points / rate`, and under `multi_currency` `points * sessionRate / rate` | **0.267 stored units = 1.00 SAR** |

So a customer who converts in the app receives **3.75 times** what the same customer receives on the website. The factor is exactly the
USD rate of the store's default currency, so it is 3.75 for a Saudi store and would be 3.67 for an Emirati one, 0.30 for a Kuwaiti one.

### What the admin was promised

The field in Business Setup is labelled (`resources/views/admin-views/customer/customer-settings.blade.php:184`):

> **Equivalent Points Needed to Redeem** *{amount of 1 USD in the default currency, with its symbol}*

On a Saudi store that label reads "Equivalent Points Needed to Redeem 3.75 SAR". The number the admin types is therefore the points needed
for **one US dollar's worth** of wallet money — which is what the REST formula pays and 3.75 times what the website pays. On the evidence
of the label, the website path is the one that does not do what the setting says.

### The options

| | What it means | What it costs |
|---|---|---|
| **A. The app's reading is the rule** (recommended) | `rate` points = 1 USD = 1 stored unit, everywhere. The website's formula is corrected to the app's. | Website conversions become 3.75× more generous on a Saudi store, which is what the admin's own label promises. The cost per 100 points rises from 1.00 SAR to 3.75 SAR. **Historical question:** every customer who converted on the website was credited a quarter of what the label promised; whether to back-credit the difference is a second decision, and the ledger has the rows to compute it (`wallet_transactions` with `transaction_type = 'loyalty_point'`). |
| **B. The website's reading is the rule** | `rate` points = 1 unit of the currency in force. The app's formula is corrected to the website's, and the admin label is corrected to say "1 SAR". | App conversions become 3.75× less generous on a Saudi store. Customers who converted in the app were over-credited; clawing that back from a wallet is not something I would do automatically under any instruction. Cheaper for the platform going forward, and the harder one to explain to a customer who has already seen the app's figure. |
| **C. One new explicit setting** | A new setting states the money a point is worth in the **storefront's own currency**, per market, and both paths read it. The old rate stays only to convert existing balances. | The most work and the only option that is right for six markets at once: a point worth 0.01 SAR is not worth 0.01 KWD (about ten times as much). Needs a migration for the per-market setting, a rule for what each market starts at, and a statement of what happens to points earned before the change. |

### What is blocked until it is answered

- E-14's criterion "REST and web conversions credit the same wallet amount for the same points" — the only thing standing between the two
  formulas is which one is right.
- The per-market point value, which is part of the six-market design (a single platform-wide rate cannot be right in both Riyadh and
  Kuwait City). Option C answers both at once.

### Done already, needing no decision

The divergence is pinned by tests, so whichever answer is given, the change is one line in each formula and the tests fail loudly if a
third formula appears. `App\Services\Loyalty\PointsToWalletConversion` is the one place both paths already go through for the debit side.

Since 2026-11-25 the credit side goes through one place too, and the REST writer reads the exchange rate the way every other reader of the
four loyalty settings reads it — through `getWebConfig`, so a market with its own rate converts at ITS rate rather than at the platform's.
That was a straight defect and needed no decision: on a market with no rate of its own, and on every market while storefronts are off, the
figure is the one that line read before.

**One thing this uncovered, and it is not a decision either — it is a gap.** A per-market exchange rate cannot yet be observed through a
conversion at all, because the switch that makes a market answer its own loyalty settings (`gcc.storefronts.currency.enabled`) is the same
switch that CLOSES THE WALLET in a market trading in its own currency (GCC-05 slice 5b). Both loyalty controllers read `wallet_status`
through the storefront seam, which answers 0 there, so they refuse with 422 before any rate is read. Measured at 0 for Kuwait. Nothing about
this decision depends on it; it is why the per-market half of E-02 is tested at the writer and not at the endpoint.

### One more thing this decision held up

**Decided under the delegation, and not by the owner** (DECISIONS.md, "axis-d:146's last clause"): the rounding follows the default
currency behind a setting that ships at two decimals. What a point is worth is not decided by it. As it was written:

`Convert::default()` rounds every amount it converts to **two** decimals, in both currency models. Both loyalty formulas read it
(`($points / $rate) * Convert::default(1)`), so correcting that rounding to the decimals of the currency would change what points are worth
— which is this decision. On today's platform the default currency is the riyal and the rounding loses nothing; on an installation whose
default currency has three decimals it loses a tenth of a fils per unit. The commission, which read the same two decimals from a different
function, was separable and is fixed.

---

### Prepared, and waiting only on the answer — `4f349593`, **and a correction of 2026-11-25 that matters to the owner**

`App\Services\Loyalty\WhatAPointIsWorth` holds both formulas and hands each path its own. The setting
`gcc.loyalty.point_value` (`GCC_LOYALTY_POINT_VALUE`) names the three answers, and an unrecognised value is read as today's
behaviour, so a typo in an environment file cannot move money.

> **CORRECTION.** Until 2026-11-25 this section said the answer was one setting away. **It was not: the setting reached no
> customer.** `WhatAPointIsWorth` was read only by `App\Services\Customer\WalletPosting`, and nothing in the application
> calls that class — both loyalty controllers even import it and then use the older writers. The REST conversion went to
> `CustomerManager::create_wallet_transaction` and the website's to `CustomerTrait::createWalletTransaction`, each carrying its
> own copy of a formula. Answering LF-1 and setting the value would have changed nothing anybody was paid.
>
> Both writers now ask the one class, with the default rule reproducing each path's own formula to the digit — measured, not
> asserted: `PointsToWalletFormulaCharacterizationTest` still reads the same two figures through the real controllers.
> `TheLoyaltyDecisionReachesTheRealEndpointsTest` (12 tests) drives both endpoints and shows that option A makes both credit one
> dollar's worth, option B makes both credit one unit in force, and the two agree under either answer — which is the criterion
> this decision unblocks. So the answer IS now one setting, and the claim can be relied on.

- **Default, as it ships:** `as_each_path_does_today` — the apps keep the app formula, the website keeps the website's, to the digit.
  `PointsToWalletFormulaCharacterizationTest` still measures the same two figures, which is the proof that nothing was adopted.
- **To adopt option A:** set it to `one_dollar_per_rate`. Every path then credits `rate` points as one US dollar. On a Saudi store
  the website starts paying 3.75× what it pays today for the same points.
- **To adopt option B:** set it to `one_unit_in_force_per_rate`. Every path credits `rate` points as one unit of the currency in
  force. The apps then pay a third of what they pay today.

Either answer changes what a customer is paid for points they already hold, which is why nothing switches itself. **Not done, and
part of adopting either option:** deciding what happens to points already earned, and flipping the two characterization figures on
purpose in the same change.


### A THIRD reading, found 2026-12-12 — and this one is a promise, not a payment

The two formulas above are what a customer is **paid**. The loyalty screen also **quotes** a figure as the customer types, and that quote
was a third copy of the arithmetic: `Web\UserLoyaltyController::getLoyaltyCurrencyAmount()` carried `loyaltyPointToLocalCurrency()`'s
MULTI-CURRENCY branch inline — `sessionRate / rate × points` — and applied it whatever the currency model is. Measured on the same store
as the table above (SAR default at 3.75, rate 100, 100 points):

| store | what the screen quoted | what the platform's own display helper says | what the wallet credits |
|---|---|---|---|
| `multi_currency` | **4 SAR** | 4 SAR | 1.00 stored unit = 3.75 SAR |
| `single_currency` | **4 SAR** | **1 SAR** | 0.267 stored units = **1 SAR** |

On a single-currency store the screen therefore promised **3.75 times** what the wallet paid, and it is the helper — the figure the rest of
the website shows — that matches the payment. The same 3.75 as LF-1, this time between a promise and a payment rather than between two
payments, which is why it was never visible as a divergence: on a multi-currency store the two agree. (Corrected 2026-12-22: the table's last column is the apps' credit. The website credits 0.267 stored units, which is 1 SAR, so there the quote and the credit do not agree: `PointsToWalletFormulaCharacterizationTest`.)

**What was done, and it moves no figure.** The quote now asks `WhatAPointIsWorth::quoteInTheCurrencyInForce()`. Under the shipped default
`as_each_path_does_today` it reproduces the inline formula to the digit, so nothing a customer reads changes in this commit — pinned by
`TheLoyaltyQuoteComesFromOnePlaceTest::test_the_figure_the_screen_quotes_is_the_one_it_has_always_quoted` on both currency models. The
divergence itself is pinned, not corrected, because correcting it is choosing between the figures, which is this section's question. Under
either named answer the quote becomes `webCurrencyConverter(creditFor(points))` — literally the credit, shown in the currency in force — so
**answering section 1 closes this reading too, with no further decision** (since 2026-12-22 also for the line the page prints beside the box, and by reading the website's own posting). The four pairs each option would show are measured in that
test's `namedRules` provider.

**Two 500s went with it and were plain defects, not decisions.** The box is a free-text field on a GET route (`routes/web/routes.php:352`)
with no validator and no `customer` middleware, so `float * 'abc'` was `TypeError: Unsupported operand types: float * string`; a word now
quotes zero. And every formula in this family divides by `loyalty_point_exchange_rate`, whose admin field is `nullable|numeric|min:1`
(`app/Http/Requests/Admin/CustomerUpdateSettingsRequest.php:61`) — a shop that clears it stores the empty string, and `float / ''` was the
same TypeError on the quote, on the website conversion and on the API conversion alike. One place now reads that setting and says when it is
not a divisor (`WhatAPointIsWorth::pointsPerUnit()`), and a shop that has not priced its points quotes and credits nothing instead of
answering a 500.

---

## 2. Which currency a courier is paid in for a non-Saudi order (C-15, finding E11-F02)

### What the platform does today

Every provider shipment is stamped with the currency the **configuration** names, never the market the order was sold in:

```php
// app/Services/Fulfillment/FulfillmentRouter.php:153
'currency' => CurrencyCode::provider(),   // reads FULFILLMENT_CURRENCY, 'SAR' unless deployed otherwise
```

So a Kuwaiti order routed to a provider today would be sent a **SAR** figure and a SAR label, and the cash the courier collected would be
reconciled against a SAR amount (`TorodPointAdapter::cashMatches`). No non-Saudi provider account has ever been enabled, which is why this
has cost nothing so far; it is a precondition of the first non-Saudi shipment, not a live defect.

### The options

| | What it means | What it costs |
|---|---|---|
| **A. Keep the configured currency** | One currency for every provider, as today; a non-Saudi order's amount is converted into it. | No code changes and no new settings. But the courier collects cash from a Kuwaiti customer in dinars and is accounted in riyals, so every reconciliation carries an exchange-rate difference that somebody has to absorb, and the invoice the courier issues will not match the figure the platform sent. Workable only while all providers really are paid in one currency. |
| **B. The order's storefront currency** (recommended for the six markets) | The shipment carries the currency the customer was charged in: a Kuwaiti order is a KWD shipment. | Each provider account must be able to accept its market's currency, and three of those currencies have three decimals — which is now carried end to end (see below). Needs the order to record its currency, which the storefront snapshot already gives, and a per-provider-account statement of which currencies that account settles in. |
| **C. A currency per provider account** | Each provider account names its own settlement currency; the platform converts into it and records the rate used. | The most faithful to how courier contracts are actually written, and the most machinery: a conversion and a recorded rate per shipment, and a reconciliation that compares two currencies. Also the only option that handles a provider operating across two markets in one currency. |

### What is blocked until it is answered

- C-15's first criterion ("the currency stamped on a provider fulfilment is the order's storefront currency") and its last
  ("the Saudi account keeps today's values as explicit per-account defaults").
- Enabling any non-Saudi provider account. E11-F02 rates this P0 if that happens before the question is answered.

### Done already, needing no decision — landed

How many decimals a currency has is not the same question as which currency is used, so this part is finished and Saudi behaviour is
unchanged: the cash split now works in the smallest coin of the currency it is splitting (a halala for a riyal, a fils for the dinar and
the rial), the conversion rounds to that coin, the columns hold a third decimal, the model and the admin screens print the decimals the
row's own currency has, and the reconciliation tolerance is one smallest coin rather than one halala. Proved in
`tests/Feature/Fulfillment/FulfillmentMoneyThreeDecimalsTest.php`.

---

### Prepared, and waiting only on the answer — `8614ca13`

`App\Services\Fulfillment\Support\WhatACourierIsPaidIn` answers which currency a shipment is stamped with, for an order and a
provider. The setting `fulfillment.settlement_currency` (`FULFILLMENT_SETTLEMENT_CURRENCY`) names the three answers; today's is the
default, and an unrecognised value reads as the default.

- **Default, as it ships:** `as_configured_today` — one currency for every provider, exactly as now.
- **Option B:** `the_orders_market` — the currency the customer was charged in, from the order's own storefront snapshot. An order
  that names none (every order placed before the snapshot existed) keeps the configured currency.
- **Option C:** `the_provider_account` — each provider account states its currency in
  `fulfillment.providers.<code>.settlement_currency`; an account told nothing keeps the configured one.

**What is deliberately NOT done:** converting an order's money into a currency other than the configured one. So while option B or C
is in force, a shipment whose stamp is not the currency its figures were converted into is **held**, not sent — the existing
`hold_currency_unconvertible`, which an operator already knows and which releases itself. A right label over a wrong figure would be
worse than no shipment, because that figure is the cash the courier collects. Adopting an option therefore means one more step:
making `ProviderCurrency` convert per order, and giving each account the list of currencies it settles in.

**Both are written since 2026-12-22** (DECISIONS.md, `c:350`): `ProviderCurrency::forOrder()`, and `settlement_currencies` on each account. The hold asks whether
stamp, figures and account name one currency. The setting still ships as `as_configured_today`.

---

## 3. Whether an admin-cancelled wallet-paid order refunds itself (E-13, finding E04-F10)

### What the platform does today

Two cancellations behave differently, and the difference is deliberate rather than accidental:

- a **POS** order cancelled by an admin **does** return the wallet debit;
- a **non-POS** order cancelled by an admin **does not**: the customer's wallet keeps the debit until somebody refunds it by hand.

Five of E-13's six criteria are met and merged (`287ae061`); this is the sixth.

### The options

| | What it means | What it costs |
|---|---|---|
| **A. Refund automatically** | An admin cancelling a wallet-paid order credits the wallet back in the same transaction as the cancellation. | The customer gets their money back without asking, which is what most customers expect. It also means an operator's click moves money, so it needs the same idempotency the rest of the refund path has (one credit per cancellation, proved under concurrent clicks) and an audit line naming the operator. The POS path already does exactly this, so there is a shape to copy. |
| **B. Keep it manual, and make it visible** | Nothing moves automatically; the panel shows an outstanding wallet debit on every cancelled wallet-paid order until it is refunded, and a report lists them. | No new money movement at all, which is the safest change to make without an owner's signature. The money stays with the platform until a person acts, and a cancelled order whose refund is forgotten stays forgotten unless somebody reads the report. |
| **C. Automatic only where the payment was the wallet itself** | Automatic for a wallet payment, manual for a card or a gateway payment (where the money has to come back the way it came in). | Splits the difference and matches where the money actually is. Two paths to keep correct instead of one. |

### What is blocked until it is answered

E-13's last criterion, and nothing else: the refund machinery, its idempotency and its audit trail are implemented and merged.

### Done already, needing no decision

The behaviour as it stands is pinned by a test, so whichever way it is answered the change is visible: the test says a POS cancel refunds
and a non-POS cancel does not, and it fails the moment either one moves.

### Prepared, and waiting only on the answer — `00f7670c`

`App\Services\Refund\WhenACancellationRefundsTheWallet` holds the rule, the amount and the ledger reference, which the admin and
vendor panels asked separately and identically before it existed, so the answer lands in both at once. The setting is
`gcc.refunds.when_a_cancellation_refunds_the_wallet` (`GCC_CANCELLATION_REFUNDS_THE_WALLET`), and an unrecognised value reads as
today's behaviour.

- **Default, as it ships:** `manual_as_today` — only a POS sale paid with the wallet refunds itself.
- **Option A:** `every_paid_cancellation` — any cancelled order with money on it pays the wallet back, whatever it was paid with.
- **Option C:** `wallet_payments_only` — automatic where the money came from the wallet, by hand where it has to go back the way it
  came in.

Three things make an option safe to hold ready. A POS wallet sale keeps the figure cancelling it has always credited, and every
order an option newly covers is credited **what was actually paid**, capped at what it cost. The reference is keyed on what the
order is and never on the rule, so changing the rule cannot make one cancellation look like two. And paying once per cancellation is
the status claim's doing (RF-04), not the setting's, which the test proves under an option as well as under today's rule.

**Built on 2026-12-23:** the audit line naming who cancelled, the race test beside the POS one, and the rule for the orders a website or an
app takes, which the prepared version did not recognise. `App\Services\Refund\CancellationRefund` carries the answer out for the six places
that cancel, and `WhatAnOrderStillHolds` works the amount out, because no column holds it.

**Not done:** what happens to orders already cancelled and never refunded, which moves production money.

---

---

## 4. What a payment a gateway took is worth in the unit the platform stores money in (E-V1)

### DECIDED 2026-12-20 — B, `the_rate_of_the_currency_paid`, and IN FORCE

Under the owner's delegation of the open decisions, option **B** was taken and the shipped default moved: `config/gcc.php` now
defaults `gcc.payments.what_a_payment_is_worth` to `the_rate_of_the_currency_paid` and `.env.example` ships the same. It changed
nothing on any market as configured -- every market is single-currency, where the setting is never consulted, measured by
`WhatAPaymentIsWorthTest::test_the_whole_matrix_is_the_identity_on_a_single_currency_platform_under_either_reading` over all 60
matrix cases under both readings. What it ended is the state a `multi_currency` non-dollar store was left in, where a wallet
top-up was refused outright rather than credited at a figure nobody had decided. `as_today` stays selectable and still refuses
behind the guard, and an unrecognised value still falls back to it, so a typo lands on the refusal rather than on either figure.
Reverse with `GCC_WHAT_A_PAYMENT_IS_WORTH=as_today`. **Deliberately NOT done, because it is production data:** restating balances
already written at the old reading. The four required elements of the ruling -- the option taken, the option refused and why, what
changes in behaviour, and how to reverse it -- are in [`DECISIONS.md`](./DECISIONS.md), and the sections below are kept as the
costing the decision was taken from.

### What the platform does today

Under `multi_currency`, a customer who pays **100 riyals** into the wallet has **100** stored, and every screen reads that account back as
**375 riyals**. Measured end to end in `tests/Feature/Payments/WhatAPaymentIsWorthTest.php` and
`tests/Feature/Wallet/ATopUpCreditsWhatWasPaidTest.php`, with the riyal at 3.75 to the dollar.

The stored unit is the dollar: `usdToDefaultCurrency()` multiplies a stored figure by `default_rate / usd_rate` to show it, and
`usdToAnotherCurrencyConverter()` multiplies it by `code_rate / usd_rate` to charge it. The inverse of both is
`amount * usd_rate / rate_of_the_currency_paid`, and **26.67** is what 100 riyals is worth.

`Convert::usdPaymentModule()` does not compute that. It converts the payment into the store's **default currency** and stops:

```php
// app/Utils/Convert.php, before this work; now App\Services\Payments\WhatAPaymentIsWorth::asTheModuleHasAlwaysDoneIt()
$defaultAmount = ... ;                       // the amount in the DEFAULT currency, which this part gets right
$value = $defaultAmount * $usdRate;          // and here the division by the default rate is missing
```

So its answer is `default_rate` times the figure that should be stored — 3.75 times on a Saudi store, 3.67 in the Emirates, 0.31 in Kuwait.
A store whose default currency **is** the dollar takes an earlier branch and is correct, which is the shape of a missing final division
rather than of a deliberate rule.

**Superseded on 2026-12-22 (DECISIONS.md, financial decision 12): there is no pair any more.** As it was written: the remaining two conversions of the top-up cancel each other exactly (`usdToDefaultCurrency` multiplies by `default/usd`,
`Convert::usd` inside `create_wallet_transaction` divides by it again), so the stored figure is `usdPaymentModule`'s answer and nothing
else.

### Where that conversion is actually read — a correction to the earlier record

An earlier note in `docs/gcc/tracker/coverage-gaps.md` and in E-V1 said this conversion is on the path of **every** gateway payment. It is
not, and the difference matters to the size of the decision. Every caller, measured:

| caller | what it converts |
|---|---|
| `app/Utils/module-helper.php:258` | the wallet top-up's credit — the figure above |
| `app/Http/Controllers/Customer/PaymentController.php:577` | the amount a wallet top-up hands the gateway |
| `app/Http/Controllers/Customer/PaymentController.php:587` | the minimum and maximum top-up checks |
| `app/Utils/ProductManager.php:2390`, `:2394` | the website catalogue's price-range filter bounds |
| `app/Http/Controllers/RestAPI/v3/seller/ProductController.php:314`, `:318`, `:569`, `:573` | the same filter in the seller API |

An **order** payment does not go through it: `PaymentController::payment()` converts the already-stored order total with
`usdToAnotherCurrencyConverter()` (line 478), which is the correct arithmetic. So the money at stake is the wallet top-up; the filter
bounds are a search range and not a figure anybody is charged.

### The options

| | What it means | What it costs |
|---|---|---|
| **A. Keep today's reading** | A payment is stored as its value in the default currency, under a function named for dollars. | No code changes. But a top-up credits `default_rate` times what the customer paid — 3.75× on a Saudi store — so the day a market is switched to `multi_currency` the wallet becomes a money printer, and the price filter asks for a range 3.75× wider than the one that was typed. Workable only while the platform stays single-currency, where both readings are the identity. **Since 2026-12-05 it is not even workable as a silent default: a money path refuses rather than store a figure the two readings disagree about, so choosing A means choosing to switch the guard's setting deliberately.** |
| **B. Correct the conversion** (recommended) | `amount * usd_rate / rate_paid`, the exact inverse of the conversion that charged the gateway. A 100 riyal top-up stores 26.67 and reads back as 100 riyals. | One setting, already built and tested. It changes **what a stored unit is worth to a payment**, which is the same question as section 1 (what a loyalty point is worth), so the two should be answered together. **Historical question:** a platform that has already run `multi_currency` holds balances written at the old reading, and whether those are restated is a second decision; `wallet_transactions` carries `credit`, `balance` and, for rows written since E-05, the payment behind each one, so the difference is computable. |
| **C. Correct it and stop calling it dollars** | B, plus renaming the stored unit in the code so the next reader is not told a figure is in dollars when it is in the default currency. | The clearest, and the largest diff: `usd`, `usdPaymentModule`, `usdToDefaultCurrency`, `usdAmountInDefaultCurrency` and `bdtTousd` all carry the same assumption, and four of them are read from Blade. Not worth doing before B is answered, and not worth doing as part of it. |

### What is blocked until it is answered

- E-V1's criterion "a conversion credits what was paid" — its floor half is closed and measured; this is the other half.
- Switching any market to `multi_currency`. While the platform is single-currency both readings are the identity, which is why this has
  cost nothing so far; it is a precondition of the first multi-currency market, not a live defect.

### Until it is answered, no money moves at the undecided figure — `2026-12-05`

The owner's direction of round 14: this defect must not reach an active money path, and the wrong behaviour stays disabled behind a clear
guard until the money-unit model is decided and the fix is proven. So the two paths that MOVE money with this figure — the credit of a
confirmed top-up and the amount a top-up hands the gateway — ask for it through
`WhatAPaymentIsWorth::storedUnitsWhereMoneyMoves()`, which computes both readings and **refuses** instead of answering where they
disagree. The refusal is `App\Exceptions\PaymentConversionNotSettledException`, it carries the amount, the currency, the path and both
figures, and `Log::critical('payments.stored_unit_is_not_settled', ...)` records the same beside it.

It fails closed and leaves nothing behind. The refusal happens before `WalletTopUpRegister::creditOnce`, so no balance moves, no ledger row
is written and no register entry is made — and the payment it refused is still creditable the moment the reading is settled, which is
asserted rather than argued. Nothing already paid is reversed and nothing already stored is restated.

Three configurations pass through untouched, and they are every configuration this platform runs in:

- `single_currency`, where the conversion converts nothing and both readings are the same identity;
- a payment taken in dollars, or a store whose default currency IS the dollar, where the two readings agree arithmetically;
- the correction switched on, which **is** the owner taking this decision.

Reading the catalogue is deliberately not refused: a price-range bound that misreads shows the wrong products and moves no money, so the
filter keeps the plain reading. What this costs, said plainly: on a store running `multi_currency` with a non-dollar default, **adding funds
to a wallet is unavailable** until this decision is taken. That is the safe state, not the answer.

Proven in `tests/Feature/Payments/NoMoneyMovesAtAnUndecidedFigureTest` (13 tests), which includes an inventory so a new money path cannot
reach the conversion quietly. Teeth: neutering the comparison fails 6 cases across three files; putting a money path back on the unguarded
conversion fails 6 of the 10.

### Done already, needing no decision

The defect is pinned in two places and the dormant default is proved rather than assumed: a matrix of 60 cases — five amounts × four paid
currencies × three default currencies — compares the conversion in force against a frozen copy of the arithmetic as it stood, with
`assertSame` on the floats, so a figure differing in its last bit fails. The same matrix asserts that the two readings agree **only** where
the dollar is the default or the dollar was paid, so it is measuring the difference it claims to measure.

### Prepared, and waiting only on the answer

`App\Services\Payments\WhatAPaymentIsWorth` holds both readings and `Convert::usdPaymentModule()` is one line into it, so all nine call
sites move together or not at all. The setting is `gcc.payments.what_a_payment_is_worth` (`GCC_WHAT_A_PAYMENT_IS_WORTH`), and an
unrecognised value reads as today's behaviour.

- **Default, as it ships:** `as_today` — the module's own arithmetic, branch for branch, to the digit.
- **Option B:** `the_rate_of_the_currency_paid` — the correction. On a Saudi store a 100 riyal top-up then stores 26.67 and reads back as
  100 riyals.

**What is deliberately NOT done:** nothing restates a balance, and nothing is converted on a schedule. Turning the setting on changes new
payments only; existing balances keep the figure they were written with, and deciding what happens to those is part of adopting it.

---

## 5. What happens when a refund takes back more loyalty points than the customer still holds (E-14)

### What the platform does today

The balance goes **negative**. A customer holding 10 points whose order is refunded for 30 points ends on **-20**, and the next
order they place starts by paying that off. Pinned since this work began, in
`tests/Feature/Loyalty/LoyaltyPointCharacterizationTest::test_current_behaviour_a_refund_can_take_the_points_below_zero`.

Both writers of a point balance refuse a debit above the balance for a **conversion** -- a customer cannot convert points they
have not got -- and neither checks a **refund** debit at all:

```php
// app/Repositories/LoyaltyPointTransactionRepository.php and app/Utils/CustomerManager.php, the same two lines in each
$currentBalance = $user['loyalty_point'] + $credit - $debit;
if ($transactionType == 'point_to_wallet' && $currentBalance < 0) {
    return false;        // and `refund_order` falls straight through
}
```

It is a reachable state, by a narrower path than this section said until 2026-12-22. All four refund doors compare the points first
and refuse the whole refund when the customer holds fewer than it would take back, so the balance goes below zero when points are used
between that check and the write, or it is a balance older than the check.

The criterion itself was written with the three answers in it -- *"refuse, clamp or allow and report: owner choice"* -- so this
section is the costing of those three rather than a new question.

### The options

| | What it means | What it costs |
|---|---|---|
| **A. Allow and report** | Today's behaviour, kept on purpose, with the negative balance made visible to an operator rather than left to be discovered. | No money and no points move. But a customer with a negative balance earns nothing from their next orders until it is paid off, which the website's loyalty page explains to them since 2026-12-22, when the operator's two screens were built as well. |
| **B. Refuse** | The points row is refused and nothing is written. The refund's **money** is unaffected -- only the points side is refused. | The customer keeps points they were paid for goods they returned, which is a cost to the platform and the one case where it cannot reclaim them. It is also the shape the conversion guard already has, so the code is consistent with itself. This rule leaves the refund's money alone; the check at each refund door, which is older, already refuses the whole refund, money included, when the customer holds fewer points. |
| **C. Clamp to zero** (recommended) | The refund takes what is there and no more; the balance lands on zero and the row records the debit that was **actually taken**. | The platform reclaims everything it still can, no customer is ever in debt for points, and the ledger still adds up to the balance -- which a negative balance does too, but only if every reader expects one. The cost is that the figure on the points row is no longer the figure the refund asked for, so a reconciliation between a refund and its points has to read the row rather than recompute it. |

### What is blocked until it is answered

E-14's criterion "a refund cannot take points below zero", and nothing else. No money figure depends on it: the wallet credit of
a refund is computed and paid separately.

### Done already, needing no decision

The one question is asked in one place for both writers. Before this, the admin and vendor refund screens (the repository) and
the seller API (`CustomerManager`) each carried their own copy of the guard, and a repair applied to one and not the other
would have been a worse defect than the one it fixed -- which the teeth check measures: removing the call from one writer turns
exactly that writer's three cases red and no others.

### Prepared, and waiting only on the answer

`App\Services\Loyalty\WhenARefundWouldTakePointsBelowZero` holds all three answers and both writers ask it, inside the
customer's balance lock and with the balance that lock read, so two refunds of one customer cannot both clamp against the same
figure. The setting is `gcc.loyalty.when_a_refund_would_take_points_below_zero` (`GCC_REFUND_POINTS_BELOW_ZERO`), and an
unrecognised value reads as today's behaviour.

- **Default, as it ships:** `allow_as_today` -- the debit is written in full and the balance goes negative, to the point. The
  characterization test still measures -20, which is the proof that nothing was adopted.
- **Option B:** `refuse` -- no points row at all.
- **Option C:** `clamp_to_zero` -- the balance lands on zero and the row carries the debit that was taken.

A refund the customer **can** afford behaves identically under all three, which is asserted rather than assumed, and the
conversion guard is unreachable from this setting, which is asserted too.

**What is deliberately NOT done, and is part of adopting an option:** nothing restates a balance that is negative already. The "report"
half of option A is built since 2026-12-22: the operator sees it on the customer page and in a panel of the loyalty report.

---

## 6. What happens to the market accounts stamped with the wrong company (GCC-13, E-01)

### What the platform did, and what it does now

`App\Services\Wallet\CustomerMarketBalances` recorded the single platform-wide
`gcc.storefronts.legal.legal_entity` on EVERY market's wallet and loyalty account as it was opened, above a comment saying it would do so
until per-market entities existed. **They exist**: `legal_entities` holds one row per country, `country` is UNIQUE on it, and the
platform-admin market list, the health answer and the per-market reports all read it that way. The company on a money account is who the
customer's balance is a **liability of**, so one company's name on six markets' accounts is a false statement about whose money it is.

**The writer is corrected and nothing is back-filled.** From now on an account opened in a market the registry names carries that market's
own company; a market the registry does NOT name records **nothing**, rather than another company's name, because an absent answer is better
than a guessed one and the account still has to open (refusing a customer's credit over a missing company record would move a bookkeeping gap
onto their money). While the registry is off or not migrated — today's platform — the one platform-wide value is still recorded, so no Saudi
account changes. Proved in `tests/Feature/Wallet/`tests/Feature/Wallet/MarketAccountCompanyTest.php`` (9 tests), teeth at 5, 2 and 1 of 9.

### The decision

Accounts opened before this carry the platform-wide company whatever market they belong to. **Changing a stored legal entity on live balance
rows has legal meaning and is not a code fix**, so nothing here touches one. The figure the decision needs is read, not estimated:
`CustomerMarketBalances::companiesThatDoNotMatchTheirMarket()` counts, per market and per account kind, how many accounts carry a company
that is not the one their market's row names — and counts apart the accounts of a market the registry names no company for, because nothing
says what those should have carried. It writes nothing.

| | What it means | What it costs |
|---|---|---|
| **A. Leave them** | Every account keeps the company it was opened under. | The record then says that a Kuwaiti balance is a liability of the Saudi company, which is what it said when the account was opened and is not what anybody intended. Cheapest, and the one that leaves a wrong label on a money account. |
| **B. Restate them, per market** | Each account's `legal_entity` is set to the company its market's row names, in one migration, with the before and after recorded. | The record becomes true. It is a write to live balance rows with legal meaning, so it needs the owner's signature, a count taken first, and a statement of what happens to an account whose market still has no company. |
| **C. Restate only where the market has a company, and report the rest** | B for the markets the registry names; the others are listed for a person. | Splits the difference and leaves no guessed value behind. Two states to keep track of instead of one. |

### One schema question that comes with it

The account column is `legal_entity varchar(64)`; `legal_entities.legal_name` is `varchar(191)`. A company whose name is longer than 64
characters therefore **cannot be recorded faithfully**, and MySQL truncates silently while this application's connection is not strict — a
truncated company name is a different company to any reader. The writer now records **nothing** in that case and logs the market and the
length (`wallet.market_account_company_too_long_to_record`) rather than inventing a company. Widening the column is a migration on a money
table and is not done here.

---

## 7. Which sale a gateway refund of a multi-vendor payment belongs to (D2-15)

> **DECIDED 2026-12-21 under the owner's delegation of 2026-12-20 — option 7A, and its code half is written and in force.**
> `myfatoorah_refunds.order_group_id` is added by `2026_12_21_100000_carry_the_order_group_on_a_gateway_refund.php` (nullable, additive,
> indexed), `App\Services\Refund\GatewayRefundLink::of()` answers it as a third key, and the gateway refund screen records it. A refund
> of a multi-vendor payment still names no ORDER — that refusal is unchanged and still tested — and now names the PURCHASE. The record is
> `docs/gcc/DECISIONS.md`, "Financial decision 7". The options and reasoning below are kept as written.

### What the platform does today

Nothing could answer the question at all until this batch: `MyFatoorah\RefundService::request()` has always taken `$orderId` and
`$refundRequestId`, `myfatoorah_refunds` has always had the columns, and the only caller — the gateway screen's refund button — passed
**neither**. Every refund this platform has sent back through a gateway was therefore recorded against a payment attempt and against
nothing a customer, an accountant or a seller could find it by.

`App\Services\Refund\GatewayRefundLink` now works both links out from the payment itself, and for a payment that produced ONE order it
answers both. **The open question is the other case.** One payment becomes one order per vendor under one `order_group_id` — that is what
a multi-vendor basket is — and `myfatoorah_refunds.order_id` is a single column.

### What it does in that case, and why that is the safe default rather than the answer

It records **no order and no refund request**, and the refund still goes through. Naming one of three orders would file the refund against
an arbitrary vendor's sale, and a wrong link on a refund is worse than none: it is the row somebody reads a year later to answer "was this
customer paid back, and for what". A missing link never stops a customer being refunded.

### The options

- **7A — record the order GROUP.** Add `order_group_id` to the refund row (nullable, additive) and record it whenever the payment's orders
  share one. Every refund becomes findable from the purchase, including a multi-vendor one. Cost: a migration on a money table, and the
  group is not the order, so a reader still cannot say which vendor's goods came back.
- **7B — keep recording nothing for a multi-vendor payment** (today, after this batch). No migration, no wrong link, and the multi-vendor
  case stays unanswerable from the refund row — it can still be reached through the payment attempt by hand.
- **7C — split the gateway refund into one record per order, by each order's share of the payment.** Every order gets a link and a figure.
  Cost: the share is an arithmetic rule nobody has approved, a partial refund of a single line would be spread across vendors who sold
  nothing back, and it is the only one of the three that invents a number.

### What is blocked until it is answered

Nothing is blocked: D2-15's inbound criterion closed on 7B's behaviour. What is open is whether a multi-vendor gateway refund should be
findable from the purchase, which is a reporting and reconciliation property rather than a figure.

### Done already, needing no decision

The single-order case, which is every order of a one-vendor basket: the order and, where exactly one agreed line asks for exactly the
amount, the refund request are both recorded. The refusals are deliberate and tested — two identical returned lines record no request, a
`pending` or `denied` line is not treated as agreed, an order of another payment is never named, and an installation whose
`refund_requests` table has not been migrated records the order alone. `tests/Feature/Refund/TheGatewayRefundNamesItsOrderTest.php`,
22 tests since the group half landed (13 before it), green on SQLite and MariaDB 10.11.14.

### One thing this decision does NOT include

The **ledger**. The vendor and commission ledger is moved by the refund DECISION, once, under `RefundClaims::claimRefunded()` and capped by
`OrderItemCommission::reversed_amount`; the gateway send is the money leaving afterwards and moves nothing. That is settled, not open:
moving it at the send as well would reverse one refund twice — the seller debited for a return they gave back once — and the test holds
both ledger tables empty across the send to keep it that way.

## 8. Which date the dashboard's chart of a MONTH credits a day's takings to (M2-15, strict-SQL family 2)

### What the platform does today

One query feeds all three of the admin dashboard's order charts — `OrderRepository::getListWhereBetween`, grouped by
`year, month, day_of_week` — and the caller (`Admin\DashboardController::getOrderStatisticsData`) then picks the rows it wants out of that
one answer in PHP. For the YEAR chart it adds up whole groups, and for the WEEK chart it adds up whole groups: both are right. For the
MONTH chart (`?type=MonthEarn`) it looks a row up by `day`, **which is not one of the grouped expressions**. So one date of each weekday
carries that whole weekday's takings and every other date of the month reads zero.

Measured (`tests/Feature/Reports/MoneyReportsGroupOnlyWhatTheySelectTest::test_the_chart_of_one_month_still_puts_a_whole_weekdays_takings_under_one_date`,
MariaDB 10.11.14): two paid orders, 10.00 on Sunday 2026-01-04 and 30.00 on Sunday 2026-01-11, read as **40.00 on the 4th and 0.00 on the
11th**. The month total is right, which is why this has never been reported.

### Why it is listed rather than fixed

Because correcting it moves figures a reader is shown. The repair of the batch this came from was a strict-SQL one: the statement selected
`DAY(created_at)` while grouping by something else, which a server with `ONLY_FULL_GROUP_BY` refuses outright (error 1055) and a server
without it answers from an arbitrary row of the group. It now selects `MIN(DAY(created_at))`, which is that arbitrary value made explicit
and deterministic, changes no sum and no group, and — measured on MariaDB 10.11.14 — returns exactly the rows the lenient server already
returned, `day` included. That makes the screen legal under strict mode without deciding what it should show.

### The options

- **8A — group by the day as well** (`year, month, day, day_of_week`). The month chart becomes right: each date shows its own takings. The
  year and the week charts are arithmetically unchanged, because the caller sums whole groups and finer groups sum to the same figure.
  Cost: the bars of the month chart MOVE. Anyone comparing against a chart they read last week sees different numbers, and a figure moving
  without an explanation is how a reporting change becomes a support question.
- **8B — leave it as it is** (today). No figure moves. The month chart keeps showing a weekday's takings under one date of that weekday.

### DECIDED 2026-11-30 — 8A, and done

The owner took **8A**: group by the day as well. `OrderRepository::getListWhereBetween` now groups by
`year, month, day, day_of_week` and selects `DAY(created_at)` plainly -- a grouped expression may be selected plainly, so the aggregate
that only ever existed to be legal while ungrouped is gone, and the statement is strict-legal for the plain reason instead of the clever
one.

Measured after the change, on MariaDB 10.11.14 with `DB_STRICT_TESTS=1`: the 4th reads **10.00**, the 11th reads **30.00**, the month
total is the same **40.00** it always was, and no other date of the month carries anything. The weekday total a week chart adds up is
still 40.00, and the sum of every group is still 40.00 -- the claim 8A rested on, now asserted rather than reasoned about, because the
instruction was to move each day to its own date WITHOUT changing the financial total.

The characterisation test is rewritten to assert the fix, and the source guard beside it is inverted with it: it used to require
`MIN(DAY(created_at))` and now requires the grouping and the absence of the aggregate, because either half alone would let the other slip
back.

### Done already, needing no decision

The eight statements of this family, repaired and measured: `tests/Feature/StaffScope` went from **14 failures in 50 tests** of its three
report files to **778 tests and 0 failures** for the whole directory under `DB_STRICT_TESTS=1`. What each repair does and does not move is
in `docs/gcc/audits/2026-11-30-strict-sql-staff-scope/README.md`, which also counts the 33 statements of the same family that are only
reachable with `date_type=this_month`, `this_week` or `today` and were deliberately left for a batch that can measure them
(`tests/Feature/Reports/ReportsAStrictServerStillRefusesTest` is the register that keeps that number from growing unnoticed).

## 9. Whether a payment the gateway cannot take in the cart's currency is refused or converted (D2-V1)

### DECIDED 2026-12-24 by the owner — the customer's currency, else the market's, else refused, and IN FORCE

The owner's fifth decision of that day: the market's currency and the currencies the gateway's account takes, with no automatic
conversion to the dollar. So a payment is charged in the currency the customer shops in where the account takes it, in the market's
own where it does not, and refused before anything is written where the account takes neither. It is neither 9A nor 9B: 9A refused
the market's own currency too, and stays as the stricter choice behind the same switch, off as it ships; 9B is gone, and no setting
brings it back. The record, with how to undo it, is in [`DECISIONS.md`](./DECISIONS.md), and what follows is kept as the costing the
decision was taken from. What it calls "today" is how it was until that day.

### What the platform does today

Three places start a gateway payment -- the app and web checkout, the wallet top-up, and an order edit's due payment -- and all three
resolve a currency the gateway will accept and then CONVERT the amount into it. `PaymentGatewayTrait::getPaymentGatewayCurrencyCode()`
answers in this order: the currency the customer is browsing in if the gateway declares it and the store still prices in it; else the
gateway's only declared currency; else, for a gateway with several, `Currency::whereIn($declared)->where('status', 1)->first()` -- the
first active row, with no `ORDER BY`; else the literal `return 'USD';`.

Measured through the customer's own route, on a cart worth **375 SAR** (`tests/Feature/Payments/GatewayRefusesACurrencyItCannotTakeTest`):

| what the customer chose | what the gateway was asked to take |
| --- | --- |
| SSLCommerz, which takes Bangladeshi Taka and nothing else | **BDT 11,000** |
| Paystack, which takes six currencies and no Riyal | **USD 100** |
| MercadoPago Pix, which the catalogue declares nothing about | **USD 100** |
| the same, with the Taka row switched off | **USD 100** |

None of those figures is a currency the customer saw, and the last three are a currency nothing claims the gateway takes.

### Why it is listed rather than fixed

Because refusing a payment stops takings that some shop is collecting today. The engineering is finished and switched off:
`gateway_currency_refusal` (a `business_settings` row, shipped `0`) makes all three starters refuse before any payment row is
written, and -- since 2026-12-06 -- there is nothing left for a refusal to fall through to: a gateway the catalogue makes no claim about is
charged the currency the cart is priced in, and a payment nobody can price at all is refused rather than converted. With the switch off,
192 measured cells (7 entry points x 4 gateways x 3 money models x 3 ways of naming the currency) reproduce the figures above exactly.

What is NOT an engineering question is whether a shop would rather take 11,000 Taka from a Riyal cart than take nothing. A gateway whose
declared-currency list is incomplete in the catalogue would refuse payments it can really accept, and the operator is the only person who
knows which of the two costs them more.

### The options

- **9A -- refuse** (`gateway_currency_refusal` on). A payment in a currency the chosen gateway does not declare, or that the store has
  retired, is refused before anything is charged, and the customer is told in their own language. Cost: a gateway whose catalogue entry is
  missing a currency it really takes stops taking that currency until the entry is corrected. The catalogue is
  `App\Services\Payments\PaymentGatewayCatalog`, of the 39 gateways with a start route exactly one declares nothing, and no gateway in
  the shipped default list does.
- **9B -- convert** (today, and what ships). Nothing moves. A customer can be charged in a currency they never saw at the stored rate,
  which is the table above.
- **9C -- refuse, but only where the conversion changes the currency the customer was shown.** This is what 9A already does in every case
  the table lists, and it is written here because it is the reading of 9A that an operator may think they are choosing: a conversion that
  lands on the SAME currency the cart is priced in is never refused under 9A either.

### What is blocked until it is answered

D2-V1's criterion "no payment path falls back to USD or to the first active currency" (tracker row D803). With the switch on, no path
does; with the switch off, which is how the platform ships, every path in the table above still does. The criterion is about the platform
as shipped, so it stays MISSING until the default is the owner's answer rather than the pre-GCC behaviour.

### Done already, needing no decision

The guard, all three fall-throughs it used to have, and the screen that turns it on. An operator switches it from **Payment & Withdraw
Methods Setup** (`/admin/third-party/payment-method`), inside the panel gates that stand in front of every gateway's credentials; before
that the only way to turn it on was a settings row typed in by hand, which is a decision about customers' money that no operator could
reach. `tests/Feature/Payments/AnOperatorSwitchesTheCurrencyRefusalOnTest` drives the panel's own route and then the customer's, so the
measurement is that the payment changes BECAUSE the screen was used: 11,000 BDT before, refused after, 11,000 BDT again when the operator
switches it back.

## 10. Whether an order may be marked delivered while its money is not in (D1-11)

### What the platform does today

Marking an order delivered is not only a status. Every one of the five channels that writes it also writes `orders.payment_status = 'paid'`
and the same on every line, settles the shop and the platform's commission (`OrderRepository::manageWalletOnOrderStatusChange` ->
`DeliverySettlement`) and credits the courier. So a delivery written against a PREPAID order the gateway never captured books money nobody
received **and removes the only record that it is owed**: nothing afterwards says the order is unpaid, because the delivery said it was paid.

Three of the five channels do exactly that. Measured by `tests/Feature/Fulfillment/ADeliveryNeedsItsMoneyFirstTest`, which drives all five
against one order of 100 paid by card and left `unpaid`, and reads the order back afterwards:

| Channel | A prepaid order the gateway never captured | Cash on delivery, unpaid |
|---|---|---|
| admin panel (`Admin\Order\OrderController::updateStatus`) | **delivered and paid** | delivered and paid |
| vendor panel (`Vendor\Order\OrderController::updateStatus`) | refused, stays confirmed and unpaid | delivered and paid |
| seller API v2 (`RestAPI\v2\seller\OrderController::order_detail_status`) | refused | **refused** |
| seller API v3, the live seller app (`RestAPI\v3\seller\...::order_detail_status`) | **delivered and paid** | delivered and paid |
| courier's app (`RestAPI\v2\delivery_man\DeliveryManController::update_order_status`) | **delivered and paid** | delivered and paid |

Cash on delivery is unpaid until it is delivered, by definition, so the channel that refuses every unpaid order refuses every COD delivery:
that is seller API v2, and its message says what it wants -- "Before delivered you need to make payment status paid!" -- and the same app has
`update-payment-status` to record the cash with. It is a workflow, not an oversight, and nothing proposed here loosens it.

### The options

**10A. One rule: a prepaid order whose payment is not paid may not be marked delivered, on every channel.** This is the vendor panel's own
condition, applied to the other four. It is never more permissive than a channel is today, and it costs cash on delivery nothing on any
channel (measured: the COD column above is identical under both readings). What it costs is an operator's shortcut: an admin who has the
money in hand must record it first (`update-payment-status`, which the panel and the seller app both have), and **a courier cannot record a
payment at all**, so a prepaid order the office left unpaid sticks until somebody in the office clears it.

**10B. As each channel does today.** The three cells above stay as they are. The platform keeps booking a delivery of an uncaptured prepaid
order as paid, and the money is found, if it is found at all, by reconciling the gateway against the orders.

**10C. 10A everywhere except the courier's app.** The office channels refuse; the courier, who cannot fix a payment and is holding the
parcel, writes the delivery as today. This is the narrowest answer that stops an operator booking uncollected money while leaving no parcel
stuck in the field -- and it leaves the hole open on exactly one channel.

### What is blocked until it is answered

Nothing is blocked. The switch is one setting, `gcc.payments.when_a_delivery_needs_its_money_first`
(`GCC_WHEN_A_DELIVERY_NEEDS_ITS_MONEY_FIRST`), and the platform shipped on **10B** until the answer below, because 10A takes away
something an operator can do now. D1-11's criterion for this records the default and names the answer as the owner's.

### Answered (decision 3 of the master plan, 2026-12-30): 10A

A transfer or an online order is neither delivered nor paid before the gateway or the administration confirmed its money; cash on delivery is
as it was. `one_rule` is what ships now. The administration records the payment on the order and delivers it then, and who else may record
one is `App\Services\Payments\WhoConfirmsAPayment`: a shop and a rider write cash, and nothing but cash.

### Done already, needing no decision

The question is now asked in ONE place by all five channels -- `App\Services\Payments\WhenADeliveryNeedsItsMoneyFirst`, with the table
above measured in its docblock -- so the five cannot drift apart again, and 10A is one value of one key. `ADeliveryNeedsItsMoneyFirstTest`
(11 cases) pins each channel's answer under both readings, pins that the one rule loosens nothing and costs COD nothing, and asserts by
`git grep` that exactly those five files ask the reader, so a sixth channel cannot be added without answering the question.

## 11. What the first-order referral reward pays, when five writers disagree about the unit (E-16, finding R-039)

### What the platform does today

`ref_earning_exchange_rate` is a figure in the DEFAULT currency as far as the operator is concerned and a figure in USD as far as the
database is concerned. The admin screen labels the field with `getCurrencySymbol(type: 'default')`, shows `Convert::default($stored)` and
saves `currencyConverter($posted)`, which divides by the default currency's rate (`resources/views/admin-views/customer/customer-settings.blade.php`,
`Admin\Customer\CustomerController::customerSettings`). The wallet ledger is stored in USD too, and every wallet writer divides what it is
handed by that same rate (`CustomerWalletWriter` -> `WalletPosting::of` -> `Convert::usd`).

So what the referrer is paid depends on what each site hands its writer, and five sites hand it two different things. Measured by
`tests/Feature/Referral/EveryReferralWriterPaysOneFigureTest` and `ReferralRewardCharacterizationTest` on a store whose default currency is
SAR at 3.75 to the dollar, with the operator having typed **10**:

| Site | Hands the writer | The referrer is paid |
|---|---|---|
| `OrderManager::generateReferBonusForFirstOrder`, the shared writer | `usdToDefaultCurrency($stored)` | **10.00 SAR** |
| `Vendor\Order\OrderController::updateStatus` | `floatval($stored)` | **2.67 SAR** |
| `RestAPI\v3\seller\OrderController::order_detail_status`, the live seller app | `floatval($stored)` | **2.67 SAR** |
| `RestAPI\v3\seller\OrderController::updateOrderDetails` | `floatval($stored)` | **2.67 SAR** |
| `RestAPI\v2\delivery_man\DeliveryManController::update_order_status` | `floatval($stored)` | **10.00 SAR**, which is not its own figure: see below |

The shared writer is reached from six places -- the admin panel (`Admin\Order\OrderController::updateStatus`), seller API v2
(`RestAPI\v2\seller\OrderController::order_detail_status`), the website's order placement (`Web\WebController`), a module order's payment
callback (`Utils\module-helper.php`), seller API v3's order-detail status and the courier's app -- and the last two are the two routes that
call BOTH writers. `ReferralRewardService::creditOnce` allows one grant row per referral, so in those two routes **whichever call comes
first is the one that pays, and the other is dead code**: the inline credit is above the shared writer in seller API v3 (so the seller app
pays 2.67) and below it in the courier's app (so the courier pays 10.00). The same two calls, in the opposite order, pay a referrer two
different amounts. Measured by `ReferralRewardCharacterizationTest` and pinned under both readings by
`EveryReferralWriterPaysOneFigureTest`.

The referrer is paid the reward, or a little over a quarter of it, according to which surface marked the order delivered -- for the same
order, the same referrer and the same setting. The 10.00 row is the figure the admin screen's own label promises. **On a single-currency
store the rate is 1 and all five agree**, which is why this has never shown on the shipped configuration, and it does not arise in Saudi
Arabia while the riyal is the only currency.

### The options

**11A. One figure for every writer: the shared writer's.** Every site hands its writer the figure in the default currency, so the referrer
is paid what the operator typed, whichever surface marked the order delivered. It pays MORE than three of the five sites do today (10.00
against 2.67 on the fixture's store), so on a multi-currency store it raises what the vendor panel and the two seller API v3 routes have
been paying, retroactively for nobody and from the next delivery onwards for everybody. It leaves the other two surfaces exactly as they
are, which is asserted and not assumed.

**11B. As each writer does today.** The table above stays as it is. A referrer's reward keeps depending on which surface a seller or an
operator happened to use, and the gap stays invisible until somebody compares two referrals.

**11C. One figure for every writer: the stored figure.** The other reading of "one figure" -- the three sites' own, applied to the shared
writer too, so every referrer is paid 2.67 where the label says 10. This is internally consistent and makes the admin screen's label wrong
rather than three of its channels; it is listed because it is the only other way to make the five agree, not because anything recommends it.

### What is blocked until it is answered

Nothing is blocked, and no referrer's wallet moves while it is open. **Superseded: the platform has shipped on 11A since decision 11 was recorded.** As it was written: the platform ships on **11B**, which is what it does today, site by
site, to the halalah. 11A is one value of one setting, `gcc.referral.what_a_referral_reward_pays`
(`GCC_WHAT_A_REFERRAL_REWARD_PAYS`), and needs no code change to adopt.

E-16 ("One currency unit and rounding for wallet debits and credits") is the axis this belongs to, and this is the referral instance of its
question, not a separate one: an answer of 11A or 11C is an answer about the unit a wallet credit is stored in, and should be given with
E-16's other instances in mind rather than on its own.

### Done already, needing no decision

The question is now asked in ONE place by all five sites -- `App\Services\Referral\WhatAReferralRewardPays`, with the table above measured
in its docblock -- so the five cannot drift further apart, and an unrecognised value of the setting reads as today's behaviour.
`EveryReferralWriterPaysOneFigureTest` (15 cases) pins each site's figure under both readings, pins that the courier's app already pays the
shared writer's figure and that the reading moves nothing there, and pins that on a single-currency store the two readings agree -- which is
the whole reason no shipped installation moves when the owner answers. A site this class does not know is paid the shared writer's figure,
because a new path that credits a referrer has no history to preserve.

## 12. Whether an operator may take a recorded payment back out of the record (G-14, card #283)

### What the platform does today

Four surfaces write `orders.payment_status`, and three of them belong to the SHOP. All three refuse to move a PAID order back to unpaid,
and all three say the same sentence, `when_payment_status_paid_then_you_can\`t_change_payment_status_paid_to_unpaid`:

| Surface | Marking an unpaid order paid | Putting a paid order back to unpaid |
|---|---|---|
| vendor panel (`Vendor\Order\OrderController::updatePaymentStatus:906`) | written | refused |
| seller API v3, the live seller app (`RestAPI\v3\seller\OrderController:690` and `:783`) | written | refused |
| seller API v2, the older seller app (`RestAPI\v2\seller\OrderController::update_payment_status:449`) | written | refused since card #179; it wrote whichever word was posted before that |
| **admin panel (`Admin\Order\OrderController::updatePaymentStatus:1094`)** | written | **written** |

Measured by `tests/Feature/Fulfillment/APaidOrderIsNotPutBackToUnpaidTest` (10 cases), which drives all four and reads the order back.

**What an un-paid order costs, in the two places that read the column and act on it**, measured in that same test rather than described:

  - The customer loses the download they paid for. `RestAPI\v1\OrderController::digital_product_download()` answers
    `Payment_must_be_confirmed_first` to any order whose `payment_status !== 'paid'`, before it looks at the file, the buyer or the OTP.
  - A third-party courier is dispatched to collect the WHOLE order amount in cash on an order already paid by card. `OrderManager` works the
    figure out as `$order->payment_status === 'paid' ? 0 : (float) $order->order_amount`, so the buyer is asked to pay a second time at the
    door by a courier the platform cannot recall.

Neither cost is an argument for forbidding the correction. A payment marked in error is a real thing -- an offline transfer credited to the
wrong order, a gateway note read twice -- and the person who has to correct it is the operator. They are arguments for the change having a
name against it, which is what the code half already does.

### The options

**12A. As today: the admin may un-pay, and every un-pay writes an audit line.** The asymmetry stands as a role difference: a shop may say
money came in and may not say it did not; the platform's own operator may do both. This is what ships.

**12B. One rule: no surface may move a paid order back to unpaid.** The shop's own condition, applied to the admin panel. It costs nothing
that any surface can do today except the admin's correction -- and that correction then happens in the database instead, by somebody with a
console, where nothing at all records it. The column becomes one the platform can write and never unwrite.

**12C. 12A, with the refusal switch on: a correction that cannot be recorded is refused.** `gcc.staff.sensitive_actions.money_required`
(`GCC_ADMIN_MONEY_ACTION_AUDIT_REQUIRED`) already turns `AuditLogger`'s swallowed failure into a refusal, and
`OrderPaymentStatusByHand::change()` already runs the write and its line in one transaction on every installation, so with the switch on a
line that cannot be written takes the status change back with it. The cost is that an operator with a full or unreachable audit store cannot
make the correction at all. It needs no code change to adopt: it is one environment variable.

### What is blocked until it is answered

Nothing. The platform ships on **12A** with the line always written, because 12B takes away something an operator can do today and 12C can
refuse a correction somebody needs. G-14's audit-trail criterion is MET on 12A.

### Done already, needing no decision

The change records itself. `App\Services\Fulfillment\OrderPaymentStatusByHand` is the one place the admin panel's write goes through; it
records `order.payment_recorded_by_hand` or `order.payment_unrecorded_by_hand` with the two words that moved, the order amount, the payment
method, the order status, the customer, the seller and **the market of the ORDER** rather than of the request -- a panel request is bound to
no storefront on purpose, so without that the line of a Kuwaiti order would be filed under no market in a trail six markets share. A write
that changes nothing records nothing, because a line reading "paid to paid" is noise in a trail somebody reads to answer a question. Driven
by `tests/Feature/Security/AnOrderUnPaidByHandRecordsItselfTest` (11 cases). The reason the power stays is in that class's own docblock, so
a reader who finds the asymmetry finds the reason with it.

## 13. Whose tax a counter sale is charged when its goods stand in another market

### What the platform does today

A shop that works in several markets can sell at the counter goods that stand in any of them. All three tills — the administration's, the
shop's panel and the seller app — take the tax from the platform's own setup, which is the home market's, whatever market the goods stand
in. An order placed on the website is taxed by its own market. `DECISIONS.md` leaves this open and says the three tills move together.

### The options

- **13A** (recommended) — the tax of the market the goods stand in, in all three tills, for sales made from that day on.
- **13B** — as today: the platform's own setup for every counter sale.

### What is blocked until it is answered

Counter sales of a shop outside the home market. Nothing is changed in the code until the answer comes, and no sale already made is changed
by either answer.

## 14. Which figure a request for money from the older seller app is measured by

### What the platform does today

The panel and the new seller app measure a shop's request for its money by the ledger. The older address, which released versions of the app
still ask, measures it by the older total of the shop's wallet. Every request still waits for a person of the administration.

### The options

- **14A** (recommended) — the older address asks the ledger too, so one figure answers everywhere.
- **14B** — the older address is closed and the app of that day has to be updated.
- **14C** — as today, with the administration comparing the request with the ledger before paying.

### What is blocked until it is answered

Nothing else. Until then, compare a request with the ledger before it is paid.

## How to answer

One line each is enough, e.g. *"1A with no back-credit"*, *"2B"*, *"3A"*, *"4B, new payments only"*, *"5C"*, *"7B"*, *"8A"*, *"10C"*, *"11A"*, *"12A"*, *"13A"*, *"14A"*. Each answer is written
into `docs/gcc/DECISIONS.md` with the date, and the work it unblocks is listed above it.
