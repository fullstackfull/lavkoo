<?php

use App\Services\Payments\PaymentSettlementScope;
use App\Models\Currency;
use App\Services\Checkout\WholeCoins;
use App\Services\Localization\AmountInWords;
use App\Services\Loyalty\WhatAPointIsWorth;
use App\Services\Storefront\CurrenciesReadForAMarket;
use App\Services\Storefront\ProductCountry;
use App\Services\Storefront\StorefrontCatalog;
use App\Services\Storefront\StorefrontCurrency;
use App\Services\Theme\StorefrontThemeRenderer;
use App\Services\Wallet\WalletRowMoney;
use App\Services\Wholesale\WholesalePrices;
use App\Utils\RequestArea;
use Brick\Math\BigDecimal;
use Illuminate\Support\Collection;
use Illuminate\Support\HtmlString;

if (!function_exists('getActiveCurrencies')) {
    /**
     * The active currency list shown in the storefront header on every page.
     * Cached because the header otherwise queried it per page view; the cache
     * is forgotten by CurrencyRepository on every add/update/delete, so the
     * one-hour TTL is only a backstop.
     */
    function getActiveCurrencies(): \Illuminate\Support\Collection
    {
        return app(CurrenciesReadForAMarket::class)->active();
    }
}

if (!function_exists('loadCurrency')) {
    /**
     * @return void
     */
    function loadCurrency(): void
    {
        $defaultCurrency = getWebConfig(name: 'system_default_currency');
        $currentCurrencyInfo = session('system_default_currency_info');
        if (!session()->has('system_default_currency_info') || $defaultCurrency != $currentCurrencyInfo['id']) {
            $id = getWebConfig(name: 'system_default_currency');
            $currency = app(CurrenciesReadForAMarket::class)->ofId(id: $id);
            session()->put('system_default_currency_info', $currency);
            session()->put('currency_code', $currency->code);
            session()->put('currency_symbol', $currency->symbol);
            session()->put('currency_exchange_rate', $currency->exchange_rate);
            session()->forget('usd');
            session()->forget('default');
            $usd = app(CurrenciesReadForAMarket::class)->rateOf(currencyCode: USD);
            session()->put('usd', $usd);
        }
    }
}

if (!function_exists('currencyConverter')) {
    /** system default currency to usd convert
     * @param float|null $amount
     * @param string $to
     * @return float|int
     */
    function currencyConverter(float|null $amount = 0, string $to = USD): float|int
    {
        $amount = is_null($amount) ? 0 : $amount;
        $currencyModel = getWebConfig('currency_model');
        if ($currencyModel == MULTI_CURRENCY) {
            // The display shape, and it is `BackEndHelper::usd_to_currency()`'s, whose docblock carries the reason: a page that
            // prints an unconverted figure is wrong, a page that is a 500 prints nothing at all. The USD side has read a missing
            // rate as 1 all along through `exchangeRate()`; THIS side was a bare property on a `find()` that answers null where
            // `system_default_currency` names a currency with no row, so every storefront price was a 500 in such a store.
            $default = Currency::find(getWebConfig('system_default_currency'))?->exchange_rate ?? 1;
            $exchangeRate = exchangeRate($to);
            // ASK BEFORE DIVIDING, which is what this function's own test file is named for and what the round that gave the
            // default-currency read its `?? 1` did NOT finish. `exchangeRate()` coalesces a row that is NOT THERE to 1; a row that IS
            // there holding a rate of 0 comes back as 0, and this line divided by it. The guard below reads the QUOTIENT, so it could
            // never run -- the division had already raised `DivisionByZeroError`. Measured on MySQL 8 by run 50701401548.
            $rate = floatval($exchangeRate) == 0.0 ? 0 : $default / $exchangeRate;
            if ($amount == 0 || floatval($rate) == 0.0) {
                $value = $amount;
            } else {
                $value = $amount / floatval($rate);
            }
        } else {
            $value = $amount;
        }
        return $value;
    }
}

if (!function_exists('usdAmountInDefaultCurrency')) {
    /**
     * A stored amount in the money in force, before it is cut to the decimals of that money: multiplied by the rate of the default
     * currency under the multi-currency model, and the amount itself under the single-currency one.
     * @param float|int|null $amount
     * @return float|int
     */
    function usdAmountInDefaultCurrency(float|int|null $amount = 0): float|int
    {
        $currencyModel = getWebConfig('currency_model');
        if ($currencyModel != MULTI_CURRENCY) {
            return $amount ?? 0;
        }

        if (session()->has('default')) {
            $default = session('default');
        } else {
            // The same display shape as currencyConverter() above, and the session keeps whatever it is given, so the shape the
            // key `default` is written in does not change: `usd_to_currency()` reads the same two keys.
            $default = app(CurrenciesReadForAMarket::class)->ofId(id: getWebConfig('system_default_currency'))?->exchange_rate ?? 1;
            session()->put('default', $default);
        }

        if (session()->has('usd')) {
            $usd = session('usd');
        } else {
            $usd = app(CurrenciesReadForAMarket::class)->rateOf(currencyCode: USD);
            session()->put('usd', $usd);
        }

        // The same zero as in currencyConverter(): a USD row holding 0 is not a missing row, so `exchangeRate()` does not coalesce it.
        // A display answers rather than raises, and the figure it answers where no rate can be worked out is the amount itself.
        if (floatval($usd) == 0.0) {
            return $amount ?? 0;
        }

        return $amount * ($default / $usd);
    }
}

if (!function_exists('usdToDefaultCurrency')) {
    /**
     * system usd currency to default convert
     * @param float|int|null $amount
     * @return float|int
     */
    function usdToDefaultCurrency(float|int|null $amount = 0): float|int
    {
        $value = $amount * defaultCurrencyRate();

        $factor = pow(10, defaultCurrencyDecimalPoints());

        // The round() is the whole of the fix reviewer A found, and it is a money defect in its own right: `floor()`
        // of a binary double is NOT idempotent, so this function did not return the figure handed to it even when that
        // figure was already an exact number of minor units. 0.58 came back 0.57, because the double nearest 0.58 is a
        // shade below it and 0.58 * 100 is 57.99999999999999289. Measured over the first 100000 exact minor-unit
        // figures: 4586 of them (4.59 %) came back one unit low at two decimal places and 741 (0.74 %) at three.
        //
        // That is what made the panel's cart show, post and demand one minor unit less than the sale costs, and this
        // lane's first version answered it by recording the gap on the order row (order_amount 0.58, paid_amount 0.57,
        // payment_status 'paid') instead of closing it. Rounding at six digits below a minor unit — the grain
        // PosSaleTotal already uses, far coarser than binary noise and far finer than any money figure — leaves every
        // genuinely fractional figure flooring DOWN as it always did (272.849 is still 272.84, 13.5675 still 13.56)
        // and moves only the figures the floor had already lost.
        return floor(round($value * $factor, MONEY_NOISE_DIGITS)) / $factor;
    }
}

if (!function_exists('usdToDefaultCurrencyForEditing')) {
    /**
     * The amount an editable field is filled with. A form posts back the figure it shows, so a field that shows one unit of the smallest
     * denomination less than the stored amount saves that lower amount the next time the form is submitted, and the amount drops again on
     * every edit after it. 4.35 is 4.34999999999999964 in binary and its floor at two decimals is 4.34, so the repair is to scale first and
     * only then cut: the same repair the money of a storefront already makes, made for every storefront.
     *
     * A reader that only shows an amount keeps usdToDefaultCurrency() and the truncation the platform has always displayed, and a stored
     * amount carrying more digits than the currency holds is still truncated here, never rounded up.
     * @param float|int|null $amount
     * @return float|int
     */
    function usdToDefaultCurrencyForEditing(float|int|null $amount = 0): float|int
    {
        $factor = pow(10, moneyDecimalsHeld());

        return floor(round(usdAmountInDefaultCurrency(amount: $amount) * $factor, 6)) / $factor;
    }
}

if (!function_exists('webCurrencyConverter')) {
    /**
     * currency convert for web panel
     * @param string|int|float|null $amount
     * @return float|string
     */
    function webCurrencyConverter(string|int|float|null $amount = 0): float|string
    {
        loadCurrency();
        $currencyModel = getWebConfig('currency_model');
        if ($currencyModel == MULTI_CURRENCY) {
            if (session()->has('usd')) {
                $usd = session('usd');
            } else {
                $usd = Currency::where(['code' => 'USD'])->first()->exchange_rate;
                session()->put('usd', $usd);
            }
            $myCurrency = session('currency_exchange_rate');
            $rate = $myCurrency / $usd;
        } else {
            $rate = 1;
        }
        return setCurrencySymbol(amount: round($amount * $rate, moneyDecimals(type: 'web')), currencyCode: getCurrencyCode(type: 'web'), type: 'web');
    }
}

if (!function_exists('localToDefaultCurrency')) {
    /** system default currency to usd convert
     * @param float|null $amount
     * @param string $type
     * @return float|int|string
     */
    function localToDefaultCurrency(float|null $amount = 0, string $type = 'default'): float|int|string
    {
        $value = is_null($amount) || $amount != 0 ? $amount / session('currency_exchange_rate') : 0;
        if ($type == 'web') {
            return setCurrencySymbol(amount: $value, currencyCode: getCurrencyCode(type: 'web'), type: 'web');
        }
        return $value;
    }
}

if (!function_exists('loyaltyPointToLocalCurrency')) {
    /** system default currency to usd convert
     * @param float|null $amount
     * @param string $type
     * @return string
     */
    function loyaltyPointToLocalCurrency(float|null $amount = 0, string $type = 'default'): string
    {
        $currencyModel = getWebConfig(name: 'currency_model');
        // One place reads the setting and says when it is not a divisor: the admin field is nullable, and an empty string divided
        // into a float raised `TypeError: Unsupported operand types: float / string` on every path that converts points.
        $loyaltyPointExchangeRate = WhatAPointIsWorth::pointsPerUnit();
        if ($loyaltyPointExchangeRate === null) {
            return (string) ($type == 'web' ? setCurrencySymbol(amount: 0, currencyCode: session('currency_code'), type: 'web') : 0);
        }
        if ($currencyModel != 'multi_currency') {
            $value = $amount / $loyaltyPointExchangeRate;
        } else {
            $value = ((session('currency_exchange_rate') * 1) / $loyaltyPointExchangeRate) * $amount;
        }
        if ($type == 'web') {
            return setCurrencySymbol(amount: $value, currencyCode: session('currency_code'), type: 'web');
        }
        return $value;
    }
}

if (!function_exists('webCurrencyConverterOnlyDigit')) {
    /**
     * currency convert for web panel
     * @param string|int|float|null $amount
     * @return float|string
     */
    function webCurrencyConverterOnlyDigit(string|int|float|null $amount = 0): float|string
    {
        loadCurrency();
        $currencyModel = getWebConfig('currency_model');
        if ($currencyModel == MULTI_CURRENCY) {
            if (session()->has('usd')) {
                $usd = session('usd');
            } else {
                $usd = Currency::where(['code' => 'USD'])->first()->exchange_rate;
                session()->put('usd', $usd);
            }
            $myCurrency = session('currency_exchange_rate');
            $rate = $myCurrency / $usd;
        } else {
            $rate = 1;
        }

        return round($amount * $rate, moneyDecimals(type: 'web'));
    }
}

if (!function_exists('usdToAnotherCurrencyConverter')) {
    /**
     * currency convert for web panel
     * @param string $currencyCode
     * @param string|int|float|null $amount
     * @return float|string
     */
    function usdToAnotherCurrencyConverter(string $currencyCode, string|int|float|null $amount = 0): float|string
    {
        if ($currencyCode == 'USD') {
            return $amount;
        }
        $usd = Currency::where(['code' => 'USD'])->first()->exchange_rate;
        $myCurrency = Currency::where(['code' => $currencyCode])->first()->exchange_rate;
        $rate = $myCurrency / $usd;
        return round($amount * $rate, app(StorefrontCurrency::class)->decimalsWrittenIn($currencyCode));
    }
}

if (!function_exists('exchangeRate')) {
    /**
     * @param string $currencyCode
     * @return float|int
     */
    function exchangeRate(string $currencyCode = USD): float|int
    {
        return Currency::where('code', $currencyCode)->first()->exchange_rate ?? 1;
    }
}

if (!function_exists('getCurrencySymbol')) {
    /**
     * @param string $currencyCode
     * @param string $type
     * @return float|int|string
     */
    function getCurrencySymbol(string $currencyCode = USD, string $type = 'default'): float|int|string
    {
        loadCurrency();

        // A visitor may pick a currency from the header, and the pick is kept in the session across storefronts. A storefront that trades in its
        // own currency (GCC-05) shows the amounts of its own catalogue, so printing another storefront's sign beside them would say a Kuwaiti
        // price is Saudi money. While such a storefront serves the request its sign wins over the pick; everywhere else the session stands.
        $symbolInForce = app(StorefrontCurrency::class)->symbolInForce();

        if ($symbolInForce !== null) {
            return $symbolInForce;
        }

        if ($type == 'web' && session()->has('currency_symbol')) {
            $currentSymbol = session('currency_symbol');
        } else {
            $systemDefaultCurrencyInfo = session('system_default_currency_info');
            $currentSymbol = $systemDefaultCurrencyInfo->symbol;
        }
        return $currentSymbol;
    }
}

if (!function_exists('spaceBesideCurrencySymbol')) {
    /**
     * A currency written in letters stands apart from its amount, SAR 56.00 and not SAR56.00, on the pages of the panels and on those a look draws. The
     * space never breaks a line. The apps' answers and a store without a look read the amount as it was written before.
     */
    function spaceBesideCurrencySymbol(string $symbol): string
    {
        $apart = preg_match('/\p{L}/u', $symbol) === 1
            && !RequestArea::isApi()
            && (RequestArea::isPanel() || app(StorefrontThemeRenderer::class)->drawsALook());

        return $apart ? "\u{00A0}" : '';
    }
}

if (!function_exists('moneyDecimals')) {
    /**
     * How many decimals the money of this request is written with: those of the currency whose sign stands beside the amount (F-045).
     *
     * On the website that is the currency a visitor picked from the list where the platform converts, and one number for the shop wrote a dinar with the
     * decimals of the riyal.
     */
    function moneyDecimals(string $type = 'default'): int
    {
        $currencies = app(StorefrontCurrency::class);

        return $type === 'web' && $currencies->currencyCodeInForce() === null
            ? $currencies->decimalsWrittenIn(getCurrencyCode(type: 'web'))
            : $currencies->decimalsInForce();
    }
}

if (!function_exists('moneyDecimalsHeld')) {
    /** How many decimals the money of this request is kept with, where a figure is saved or typed again: never fewer than it is written with ({@see StorefrontCurrency::decimalsHeldInForce()}). */
    function moneyDecimalsHeld(): int
    {
        return app(StorefrontCurrency::class)->decimalsHeldInForce();
    }
}

if (!function_exists('amountInFigures')) {
    /**
     * An amount with so many decimals and nothing beside it, as the readers of this page write one: "1,234.50", "1 234,50" in French, "1.234,50" in Italian. Where
     * its currency is named, a whole amount of one whose coins nobody uses has none ({@see StorefrontCurrency::decimalsShownOf()}).
     */
    function amountInFigures(string|int|float|null $amount, int $decimals, ?string $currencyCode = null): string
    {
        $shown = $currencyCode === null ? $decimals : app(StorefrontCurrency::class)->decimalsShownOf(amount: $amount, decimals: $decimals, currencyCode: $currencyCode);

        return app(AmountInWords::class)->figure(amount: $amount, decimals: $shown);
    }
}

if (!function_exists('percentInFigures')) {
    /** A part of a hundred as the readers of this page write one, the decimals it came with and no more: "12.5%", "12,5 %" in French. */
    function percentInFigures(string|int|float|null $figure): string
    {
        return app(AmountInWords::class)->percent(figure: $figure);
    }
}

if (!function_exists('setCurrencySymbol')) {
    /**
     * The one place an amount and the sign of its currency are put together, in the hand of the reader's language ({@see AmountInWords}).
     *
     * @param string|int|float|null $amount
     * @param string $currencyCode
     * @param string $type
     * @return string
     */
    function setCurrencySymbol(string|int|float|null $amount = 0, string $currencyCode = USD, string $type = 'default'): string
    {
        $symbol = getCurrencySymbol(currencyCode: $currencyCode, type: $type);

        return app(AmountInWords::class)->besideItsSign(
            figure: amountInFigures(amount: $amount, decimals: moneyDecimals(type: $type), currencyCode: currencyCodeIfNamed(type: $type)),
            sign: $symbol,
            isSignFirst: getWebConfig('currency_symbol_position') === 'left',
            gap: spaceBesideCurrencySymbol(symbol: $symbol),
        );
    }
}

if (!function_exists('getCurrencyCode')) {
    /**
     * @param string $type default,web
     * @return string
     */
    function getCurrencyCode(string $type = 'default'): string
    {
        return currencyCodeIfNamed(type: $type);
    }
}

if (!function_exists('currencyCodeIfNamed')) {
    /** The same code, and null where the shop has named no currency yet: a figure can be written without one. */
    function currencyCodeIfNamed(string $type = 'default'): ?string
    {
        $codeInForce = app(StorefrontCurrency::class)->currencyCodeInForce();

        if ($codeInForce !== null) {
            return $codeInForce;
        }

        if ($type == 'web') {
            // The session holds the currency a visitor is being shown, and loadCurrency() is what puts it there. getCurrencySymbol() calls it
            // before reading the same session; this reader did not, and returned null against a ": string" return type. The customer's invoice
            // template asks for the code before any converter has run, so that document was an error page instead. Only this one branch reads
            // the session, so only this one branch loads it.
            loadCurrency();
            $currencyCode = (string) session('currency_code');
        } else {
            if (session()->has('system_default_currency_info')) {
                $currencyCode = session('system_default_currency_info')?->code;
            } else {
                $currencyId = getWebConfig('system_default_currency');
                $currencyCode = app(CurrenciesReadForAMarket::class)->ofId(id: $currencyId)?->code;
            }
        }
        return $currencyCode;
    }
}

if (!function_exists('orderMoney')) {
    /**
     * One amount of one order, written in the money that order was sold in: the figure that was charged and the currency it was charged in.
     *
     * For the documents that list many orders at once — the order, report and list exports — where one currency cannot be put in force for the
     * whole page because each row is its own sale. An order that records no currency reads exactly as it read before: the same two helpers, in
     * the same order, with the same arguments. A row whose order is missing is written exactly as it was written before too.
     *
     * @param object|array<string, mixed>|null $order
     */
    function orderMoney(object|array|null $order, string|int|float|null $amount = 0): string
    {
        return app(StorefrontCurrency::class)->withinOrderCurrency(
            order: $order,
            callback: fn (): string => setCurrencySymbol(amount: usdToDefaultCurrency(amount: $amount), currencyCode: getCurrencyCode()),
        );
    }
}

if (!function_exists('webOrderMoney')) {
    /**
     * `orderMoney()` where a page of the website or an e-mail would have asked `webCurrencyConverter()`: an amount whose record names no currency is written by that
     * same helper, exactly as it was.
     *
     * @param object|array<string, mixed>|null $order
     */
    function webOrderMoney(object|array|null $order, string|int|float|null $amount = 0): string
    {
        return app(StorefrontCurrency::class)->withinOrderCurrency(
            order: $order,
            callback: fn (): string => (string) webCurrencyConverter(amount: $amount),
        );
    }
}

if (!function_exists('orderAmount')) {
    /**
     * The same figure as `orderMoney()` with no symbol and no formatting: the number a panel's form field is filled with, and compared
     * against when it is posted back.
     *
     * It exists because the courier's incentive is the one amount of an order an operator TYPES rather than reads, so its currency is a
     * write and not only a label. `cartAmount()` is this for a till's cart, for the same reason and in the same shape.
     *
     * An order that records no currency reads exactly as it read before: the same helper, with the same argument.
     *
     * @param object|array<string, mixed>|null $order
     */
    function orderAmount(object|array|null $order, string|int|float|null $amount = 0): float|int
    {
        return app(StorefrontCurrency::class)->withinOrderCurrency(
            order: $order,
            callback: fn (): float|int => usdToDefaultCurrency(amount: $amount),
        );
    }
}

if (!function_exists('orderCurrencySymbol')) {
    /**
     * The sign of the money one order was sold in, for a label that stands beside a figure rather than carrying one: the `(SAR)` in a form
     * field's caption.
     *
     * A label in one currency over a field in another is the whole defect, so the two are read through the same scope and cannot disagree.
     *
     * @param object|array<string, mixed>|null $order
     */
    function orderCurrencySymbol(object|array|null $order): string
    {
        return app(StorefrontCurrency::class)->withinOrderCurrency(
            order: $order,
            callback: fn (): string => (string) getCurrencySymbol(),
        );
    }
}

if (!function_exists('orderCurrencyCode')) {
    /**
     * The CODE of the money one order was sold in -- `SAR`, `KWD` -- for a caption that names a block of figures rather than standing beside
     * one: the heading over a per-currency total in a report document.
     *
     * It is the code and not the symbol because a caption's whole job here is to tell one block from another, and two markets can print the
     * same sign. Read through the same scope as `orderMoney()`, so a block's caption and its figures cannot name different money: an order
     * whose recorded currency the platform will not honour is captioned in the panel's own currency AND printed in it.
     *
     * @param object|array<string, mixed>|null $order
     */
    function orderCurrencyCode(object|array|null $order): string
    {
        return app(StorefrontCurrency::class)->withinOrderCurrency(
            order: $order,
            callback: fn (): string => getCurrencyCode(),
        );
    }
}

if (!function_exists('walletMoney')) {
    /**
     * The credit or the debit of one movement of a customer's wallet, written in the money that movement was made in.
     *
     * `orderMoney()` for a row of `wallet_transactions`, for a document that lists the movements of more than one market at once. {@see WalletRowMoney} knows
     * whether the currency the row names is the one its amount is counted in; an amount that is not prints exactly what it printed before.
     *
     * @param object|array<string, mixed>|null $movement
     */
    function walletMoney(object|array|null $movement, string|int|float|null $amount = 0): string
    {
        return orderMoney(order: WalletRowMoney::of($movement), amount: $amount);
    }
}

if (!function_exists('walletBalanceMoney')) {
    /**
     * The balance one movement of a customer's wallet leaves, or a bonus the platform adds to it, written in the money that balance is kept in.
     *
     * Not `walletMoney()`: 100 riyals and a refund of 5.505 dinars are one balance of 105.505 until the market keeps a balance of its own, and the row of the refund
     * would name all of it dinars ({@see WalletRowMoney::ofTheBalance()}).
     *
     * @param object|array<string, mixed>|null $movement
     */
    function walletBalanceMoney(object|array|null $movement, string|int|float|null $amount = 0): string
    {
        return orderMoney(order: WalletRowMoney::ofTheBalance($movement), amount: $amount);
    }
}

if (!function_exists('webWalletBalanceMoney')) {
    /**
     * The same balance for the customer it belongs to, written while one market is being served: a top-up is settled, and its e-mail is written, in the
     * storefront it was paid in. A balance over every market is in the platform's own money there too, and not in that market's.
     *
     * @param object|array<string, mixed>|null $movement
     */
    function webWalletBalanceMoney(object|array|null $movement, string|int|float|null $amount = 0): string
    {
        return app(StorefrontCurrency::class)->withinOrder(
            order: [],
            callback: fn (): string => webOrderMoney(order: WalletRowMoney::ofTheBalance($movement), amount: $amount),
        );
    }
}

if (!function_exists('productMoney')) {
    /**
     * One amount of one product, written in the money that product's catalogue is priced in.
     *
     * A storefront other than the default one prices its catalogue in its own currency, and nothing is converted between storefronts
     * (GCC-05), so a document that lists the products of more than one country at once cannot put a single currency in force for the
     * whole page: each row is priced in its own market's money, exactly as `orderMoney()` is each row's own sale. The admin product
     * list screen already did this inline; this is that same expression, in one place, for the screen and the sheets it exports.
     *
     * A product whose country is not recorded — every product while the column does not exist or the storefronts are off, and any
     * product that was never given one — reads exactly as it read before: the same two helpers, in the same order, with the same
     * arguments, under whatever money the request already had in force. Nothing is converted here and no rate is introduced.
     *
     * @param object|array<string, mixed>|null $product
     */
    function productMoney(object|array|null $product, string|int|float|null $amount = 0): string
    {
        return withinTheMarketOfProduct(
            product: $product,
            callback: fn (): string => setCurrencySymbol(amount: usdToDefaultCurrency(amount: $amount), currencyCode: getCurrencyCode()),
        );
    }
}

if (!function_exists('withinTheMarketOfProduct')) {
    /**
     * Runs a callback with the money of one product's own market in force, or untouched when the product names none.
     *
     * The half of `productMoney()` that decides whose money it is, for a figure of a product that is not one plain amount: its discount is
     * a share of the price or an amount off it, and only the second is money.
     *
     * @param object|array<string, mixed>|null $product
     */
    function withinTheMarketOfProduct(object|array|null $product, Closure $callback): mixed
    {
        return withinTheMarketOf(
            market: ProductCountry::isTracked() ? data_get($product, StorefrontCatalog::COLUMN) : null,
            callback: $callback,
        );
    }
}

if (!function_exists('productPriceDecimals')) {
    /**
     * How many decimals a price of one product keeps when it is worked out — a percentage taken off it, a margin put on its cost (d:146).
     *
     * Those of the money `productMoney()` prints the product in, and never fewer than the two the platform has always kept: a dinar price of 12.345
     * that a seller only meant to put a discount beside came back as 12.35.
     *
     * @param object|array<string, mixed>|null $product
     */
    function productPriceDecimals(object|array|null $product): int
    {
        $currencies = app(StorefrontCurrency::class);

        return withinTheMarketOfProduct(
            product: $product,
            callback: static fn (): int => $currencies->decimalsKeptIn($currencies->currencyCodeInForce()),
        );
    }
}

if (!function_exists('withinTheMarketOf')) {
    /**
     * Runs a callback with one market's money in force, or untouched when there is no market to put in force.
     *
     * The shared half of `productMoney()`, `cartMoney()`, `cartAmount()` and `cartCurrencySymbol()`: each decides WHOSE market it is
     * printing in, and all of them put it in force the same way, so a line and the total it is part of cannot be scoped differently.
     * `StorefrontCurrency::within()` is itself inert while the currency switch or the storefronts are off, so every one of them reads
     * exactly as it read before on the platform as it stands.
     */
    function withinTheMarketOf(mixed $market, Closure $callback): mixed
    {
        return is_string($market) && trim($market) !== ''
            ? app(StorefrontCurrency::class)->within(country: $market, callback: $callback)
            : $callback();
    }
}

if (!function_exists('withinTheCurrencyOf')) {
    /**
     * Runs a callback in one named currency: its sign, and the decimals its coins have.
     *
     * For the money of a seller's account, which is kept in the currency it was earned in and belongs to no one order, product or market. The store's
     * own currency puts nothing in force, and neither does a row that names none: what they print is what the callback alone printed.
     */
    function withinTheCurrencyOf(?string $currencyCode, Closure $callback): mixed
    {
        $code = strtoupper(trim((string) $currencyCode));

        return $code === '' || $code === getCurrencyCode()
            ? $callback()
            : app(StorefrontCurrency::class)->withinCurrency(currencyCode: $code, callback: $callback);
    }
}

if (!function_exists('accountMoney')) {
    /**
     * One amount of a seller's account — a balance, an entry of the ledger, a payout — in the currency the account keeps it in (K-04.2, d:146).
     *
     * An account kept in dinars was printed as the store's own money: 12.345 read "12.35" beside the riyal's sign.
     */
    function accountMoney(?string $currencyCode, string|int|float|null $amount = 0): string
    {
        return withinTheCurrencyOf(
            currencyCode: $currencyCode,
            callback: static fn (): string => setCurrencySymbol(amount: $amount, currencyCode: getCurrencyCode()),
        );
    }
}

if (!function_exists('accountMoneyOfEach')) {
    /**
     * One figure of a seller's account in every currency the account holds, side by side and never added. An account with nothing on it is a zero of the
     * store's own money.
     *
     * @param array<string, array<string, float>> $account what `VendorLedger::account()` answers
     */
    function accountMoneyOfEach(array $account, string $figure): string
    {
        return sideBySide(array_map(
            static fn (string|int $code): string => accountMoney(currencyCode: (string) $code, amount: $account[$code][$figure] ?? 0),
            array_keys($account ?: ['' => []]),
        ));
    }
}

if (!function_exists('riderMoney')) {
    /**
     * One amount of a rider's: a hand-over of cash, a withdrawal, a figure of a balance, in the currency its row names. A row that names none is the
     * platform's own money, and prints what it always printed.
     */
    function riderMoney(?string $currencyCode, string|int|float|null $amount = 0): string
    {
        return withinTheCurrencyOf(
            currencyCode: $currencyCode,
            callback: static fn (): string => setCurrencySymbol(amount: usdToDefaultCurrency(amount: $amount), currencyCode: getCurrencyCode()),
        );
    }
}

if (!function_exists('riderMoneyOfEach')) {
    /**
     * One figure of what a rider holds, a line for each currency and never added: null while a rider's money is not kept apart, for the screen to print the
     * one balance it has.
     *
     * @param Collection<int, array<string, mixed>>|null $account what `DeliveryManBalanceService::accountOf()` answers
     */
    function riderMoneyOfEach(?Collection $account, string $figure): ?HtmlString
    {
        return $account === null ? null : new HtmlString($account->map(static fn (array $line): string => e(riderMoney(
            currencyCode: $line['is_platform_money'] ? null : $line['currency_code'],
            amount: $line[$figure],
        )))->implode('<br>'));
    }
}

if (!function_exists('amountWithoutCode')) {
    /**
     * An amount with nothing beside it, for a column or a card whose currency is named elsewhere: "1,234.50" of a riyal, "12.345" of a dinar. A row that
     * names no currency is the store's own money.
     */
    function amountWithoutCode(string|int|float|null $amount, ?string $currencyCode = null): string
    {
        return amountInFigures(
            amount: (float) $amount,
            decimals: blank($currencyCode) ? moneyDecimals() : app(StorefrontCurrency::class)->decimalsWrittenIn($currencyCode),
            currencyCode: blank($currencyCode) ? currencyCodeIfNamed() : $currencyCode,
        );
    }
}

if (!function_exists('amountForAFile')) {
    /** The same amount for a program to read, a file that is opened in a spreadsheet or a line of a log: no separator between the thousands, in any language. */
    function amountForAFile(string|int|float|null $amount, ?string $currencyCode = null): string
    {
        return str_replace(',', '', app(AmountInWords::class)->asAFileKeepsThem(
            callback: static fn (): string => amountWithoutCode(amount: $amount, currencyCode: $currencyCode),
        ));
    }
}

if (!function_exists('amountWithCode')) {
    /**
     * An amount with the code of its currency, to that currency's decimals: "1,234.50 SAR", "12.345 KWD". On the pages of the panels the code stands on the side
     * the platform puts its sign, so that one page writes its money in one way.
     */
    function amountWithCode(string|int|float|null $amount, ?string $currencyCode): string
    {
        return besideItsCode(written: amountWithoutCode(amount: $amount, currencyCode: $currencyCode), currencyCode: $currencyCode);
    }
}

if (!function_exists('besideItsCode')) {
    /** The same for an amount that is written already. */
    function besideItsCode(string $written, ?string $currencyCode): string
    {
        $isCodeFirst = RequestArea::isWebPanel() && getWebConfig('currency_symbol_position') === 'left';

        return app(AmountInWords::class)->besideItsSign(
            figure: $written,
            sign: blank($currencyCode) ? '' : $currencyCode,
            isSignFirst: $isCodeFirst,
            gap: $isCodeFirst ? "\u{00A0}" : ' ',
        );
    }
}

if (!function_exists('amountOfEach')) {
    /**
     * One figure in every currency it was counted in, side by side and never added, for a card that prints an amount with no sign: bare in the store's
     * own money, as such a card always was, and with the code of each currency where any of them is another. Nothing counted is a zero.
     *
     * @param array<string, array<string, float|null>> $byCurrency currency code => named figures
     */
    function amountOfEach(array $byCurrency, string $figure): string
    {
        $storesOwn = getCurrencyCode();
        $isTheStoresOwn = array_diff(array_filter(array_keys($byCurrency)), [$storesOwn]) === [];

        return sideBySide(array_map(
            static fn (string|int $code): string => $isTheStoresOwn
                ? amountWithoutCode(amount: $byCurrency[$code][$figure] ?? 0, currencyCode: $storesOwn)
                : amountWithCode($byCurrency[$code][$figure], (string) $code),
            array_keys($byCurrency ?: ['' => []]),
        ));
    }
}

if (!function_exists('cartMoney')) {
    /**
     * One amount of one till cart, written in the money of the single market its goods belong to.
     *
     * A counter sale follows the country of its products (D1-16, owner decision I2-09) and the order it writes records that market, so its
     * invoice and its order screen print that market's money. The cart screen the cashier reads BEFORE the sale printed the platform's
     * default currency instead, which is the figure the cashier asks the customer to pay: a Kuwaiti sale was quoted in riyals and invoiced
     * in dinars. This is the same amount in the same money the sale is about to be written in.
     *
     * The market is `StorefrontCatalog::soleMarketOf()` over the cart's own products, carried on the cart data under
     * `StorefrontCatalog::COLUMN` by whichever controller built it. A cart that spans two markets names none, and then every figure here
     * reads exactly as it reads today — such a cart has no single currency, and `OneSellingCompanyPerOrder` refuses to write it as one
     * order a moment later.
     *
     * @param object|array<string, mixed>|null $cart
     */
    function cartMoney(object|array|null $cart, string|int|float|null $amount = 0): string
    {
        return withinTheMarketOf(
            market: data_get($cart, StorefrontCatalog::COLUMN),
            callback: fn (): string => setCurrencySymbol(amount: usdToDefaultCurrency(amount: $amount), currencyCode: getCurrencyCode()),
        );
    }
}

if (!function_exists('cartAmount')) {
    /**
     * The same figure as `cartMoney()` with no symbol and no formatting: the number a till's payment field is filled with and compared
     * against.
     *
     * It exists because those fields are a NUMBER and not text — the form posts them and the change-amount script subtracts them — and a
     * number converted at the platform's rate beside a symbol that says dinars is a quotation no one can honour. The two helpers put the
     * same market in force, so the field and the label beside it cannot disagree.
     *
     * @param object|array<string, mixed>|null $cart
     */
    function cartAmount(object|array|null $cart, string|int|float|null $amount = 0): float|int
    {
        return withinTheMarketOf(
            market: data_get($cart, StorefrontCatalog::COLUMN),
            callback: fn (): float|int => usdToDefaultCurrency(amount: $amount),
        );
    }
}

if (!function_exists('asTheTillRoundsIt')) {
    /**
     * A figure of the counter before `cartMoney()` prints it.
     *
     * The platform's own money is rounded to its smallest coin here. A market that sells in its own money is left to the screen, which cuts
     * a figure where the sale cuts it: rounded to two first, a tax of 3.837 dinars was shown as 3.840.
     *
     * @param object|array<string, mixed>|null $cart
     */
    function asTheTillRoundsIt(object|array|null $cart, float|int $amount): float|int
    {
        $isInTheMarketsOwnMoney = withinTheMarketOf(
            market: data_get($cart, StorefrontCatalog::COLUMN),
            callback: static fn (): bool => app(StorefrontCurrency::class)->currencyCodeInForce() !== null,
        );

        return $isInTheMarketsOwnMoney ? $amount : round($amount, max(2, moneyDecimals()));
    }
}

if (!function_exists('cartCurrencySymbol')) {
    /**
     * The sign of the money a till's cart is priced in, and how many decimals that money is written with.
     *
     * For the one place the browser does the arithmetic instead of the server: the change-amount script reads both off the paid-amount
     * field and composes the text itself, so it has to be told the cart's currency rather than the platform's. Three decimals matter here
     * and not only cosmetically — a dinar cart's change rounded to two decimals is a different sum of money.
     *
     * @param object|array<string, mixed>|null $cart
     * @return array{symbol: string, decimals: int}
     */
    function cartCurrencySymbol(object|array|null $cart): array
    {
        return withinTheMarketOf(
            market: data_get($cart, StorefrontCatalog::COLUMN),
            callback: fn (): array => [
                'symbol' => (string) getCurrencySymbol(),
                'decimals' => moneyDecimals(),
            ],
        );
    }
}

if (!function_exists('getFormatCurrency')) {
    /**
     * @param string|int|float $amount
     * @param int|null $decimals how many a figure below a thousand is written out with; those of the money in force where none are named
     * @param string|null $currencyCode what the amount is in; the money in force where neither is named
     * @return string
     */
    function getFormatCurrency(string|int|float $amount, ?int $decimals = null, ?string $currencyCode = null): string
    {
        $suffixes = ["1t+" => 1000000000000, "B+" => 1000000000, "M+" => 1000000, "K+" => 1000];
        foreach ($suffixes as $suffix => $factor) {
            if ($amount >= $factor) {
                $div = $amount / $factor;
                $formattedValue = app(AmountInWords::class)->asItsReadersWrite(written: number_format($div, 1)) . $suffix;
                break;
            }
        }

        if (!isset($formattedValue)) {
            $formattedValue = amountInFigures(amount: $amount, decimals: $decimals ?? moneyDecimals(), currencyCode: $currencyCode ?? ($decimals === null ? getCurrencyCode() : null));
        }

        return $formattedValue;
    }
}

if (!function_exists('orderMoneyAbbreviated')) {
    /**
     * The same figure as `orderMoney()` where there is room for a few characters, as in the middle of a ring chart: `SR7.2K+` from a thousand
     * up, with its symbol always in front but for a reader who writes it last.
     *
     * Below a thousand it is written out, with the decimals of the currency it is in: the dinars and the Omani rial have three, and a total
     * cut to two is not the sum of the amounts listed beside it.
     *
     * @param object|array<string, mixed>|null $order
     */
    function orderMoneyAbbreviated(object|array|null $order, string|int|float|null $amount = 0): string
    {
        $currencyCode = orderCurrencyCode(order: $order);
        $decimals = app(StorefrontCurrency::class)->decimalsWrittenIn($currencyCode);

        $symbol = orderCurrencySymbol(order: $order);

        return app(AmountInWords::class)->besideItsSign(
            figure: getFormatCurrency(amount: orderAmount(order: $order, amount: $amount), decimals: $decimals, currencyCode: $currencyCode),
            sign: $symbol,
            isSignFirst: true,
            gap: spaceBesideCurrencySymbol(symbol: $symbol),
        );
    }
}

if (!function_exists('getProductPriceByType')) {
    /**
     * What a product costs, is lowered by, or is lowered how, for whoever buys now: a member of a wholesale group may pay less, and then the difference is a plain amount
     * ({@see WholesalePrices}).
     *
     * @param string|null $variant the kind that is chosen, where there is one
     * @param bool $isPublic what everybody pays, whoever asks: for a feed, a search engine, an advertiser
     */
    function getProductPriceByType($product, $type, $result = 'value', $price = 0, $from = 'web', ?string $variant = null, int $quantity = 1, bool $isPublic = false): float|int|string
    {
        $ofTheGroup = $isPublic || $from == 'panel' ? null : app(WholesalePrices::class)->of(
            product: $product, listPrice: (float) ($price ?: ($product['unit_price'] ?? 0)), variant: $variant, quantity: $quantity,
        );

        if ($type == 'discount' && $ofTheGroup !== null) {
            return $result == 'value' ? $ofTheGroup->discount() : webCurrencyConverter(amount: $ofTheGroup->discount());
        }

        if ($type == 'discount_type' && $ofTheGroup !== null) {
            return 'flat';
        }

        if ($type == 'discount') {
            if ((isset($product['clearanceSale']) && $product['clearanceSale']) || isset($product['clearance_sale']) && $product['clearance_sale']) {
                $clearanceSale = $product['clearanceSale'] ?? $product['clearance_sale'];
                if ($clearanceSale['discount_type'] == 'percentage') {
                    $amount = round($clearanceSale['discount_amount'], (!empty($decimalPointSettings) ? $decimalPointSettings : 0));
                    return $result == 'value' ? $amount : percentInFigures(figure: $amount);
                } else if ($clearanceSale['discount_type'] == 'flat') {
                    return $result == 'value' ? $clearanceSale['discount_amount'] : webCurrencyConverter(amount: $clearanceSale['discount_amount']);
                }
            } else if (isset($product['discount_type']) && $product['discount_type'] == 'percent') {
                $amount = round($product['discount'], (!empty($decimalPointSettings) ? $decimalPointSettings : 0));
                return $result == 'value' ? $amount : percentInFigures(figure: $amount);
            } else if (isset($product['discount_type']) && $product['discount_type'] == 'flat') {
                return $result == 'value' ? $product['discount'] : webCurrencyConverter(amount: $product['discount']);
            }
        }

        if ($type == 'discount_type') {
            $discountType = $product['discount_type'];
            if ((isset($product['clearanceSale']) && $product['clearanceSale']) || isset($product['clearance_sale']) && $product['clearance_sale']) {
                $clearanceSale = $product['clearanceSale'] ?? $product['clearance_sale'];
                $discountType = $clearanceSale['discount_type'];
            }
            return $discountType;
        }

        if ($type == 'discounted_unit_price') {
            $unitPrice = $price != 0 ? $price : $product['unit_price'];
            if ((isset($product['clearanceSale']) && $product['clearanceSale']) || isset($product['clearance_sale']) && $product['clearance_sale']) {
                $amount = $unitPrice - getProductPriceByType(product: $product, type: 'discounted_amount', result: 'value', price: $unitPrice, variant: $variant, quantity: $quantity, isPublic: $isPublic);
            } else {
                $amount = $unitPrice - (getProductDiscount(product: $product, price: $unitPrice));
            }
            $amount = $ofTheGroup?->price ?? $amount;

            if ($from == 'panel') {
                return $result == 'value' ? $amount : productMoney(product: $product, amount: $amount);
            }
            return $result == 'value' ? $amount : webCurrencyConverter(amount: $unitPrice - WholeCoins::of(amount: $unitPrice - $amount));
        }

        if ($type == 'discounted_amount') {
            $discountOfThePayment = $isPublic ? null : PaymentSettlementScope::current()?->prices->discountOfAUnit(product: (int) ($product['id'] ?? 0), price: (float) $price, variant: $variant, quantity: $quantity);
            if ($discountOfThePayment !== null && $result == 'value') {
                return $discountOfThePayment;
            }

            if ((isset($product['clearanceSale']) && $product['clearanceSale']) || isset($product['clearance_sale']) && $product['clearance_sale']) {
                $clearanceSale = $product['clearanceSale'] ?? $product['clearance_sale'];
                $discountAmount = 0;
                if ($clearanceSale['discount_type'] == 'percentage') {
                    $discountAmount = ($price * getProductPriceByType(product: $product, type: 'discount', result: 'value', isPublic: true)) / 100;
                } else if ($clearanceSale['discount_type'] == 'flat') {
                    $discountAmount =  $clearanceSale['discount_amount'];
                }

                $amount = floatval($discountAmount);
            } else {
                $amount = getProductDiscount(product: $product, price: $price);
            }
            $amount = $ofTheGroup?->discount() ?? $amount;
            if ($from == 'panel') {
                return $result == 'value' ? $amount : productMoney(product: $product, amount: $amount);
            }
            return $result == 'value' ? $amount : webCurrencyConverter(amount: $amount);
        }

        return 0;
    }
}

// The point-of-sale total adds a sale up in whole minor units and converts ONCE, so it needs the rate and the exponent as
// figures of their own rather than a second copy of the conversion. Lifted out of usdToDefaultCurrency by the till lane
// (E-11); usdToDefaultCurrency itself keeps the arithmetic main already had, including the storefront-money rounding and
// the separate usdToDefaultCurrencyForEditing that a form posting its own figure back needs.

if (!function_exists('defaultCurrencyRate')) {
    /**
     * The multiplier from the base figures the store holds to the system default currency.
     *
     * Exactly one in single-currency mode, so a figure multiplied by it is unchanged. Lifted out of
     * usdToDefaultCurrency because the point-of-sale total has to add a sale up in whole minor units and then
     * convert once; reading the rate here means it reads the SAME rate rather than a second copy of it.
     *
     * @return float
     */
    function defaultCurrencyRate(): float
    {
        if (getWebConfig('currency_model') != MULTI_CURRENCY) {
            return 1.0;
        }

        if (session()->has('default')) {
            $default = session('default');
        } else {
            // The third and last copy of this read, same display shape, same session keys.
            $default = app(CurrenciesReadForAMarket::class)->ofId(id: getWebConfig('system_default_currency'))?->exchange_rate ?? 1;
            session()->put('default', $default);
        }

        if (session()->has('usd')) {
            $usd = session('usd');
        } else {
            $usd = app(CurrenciesReadForAMarket::class)->rateOf(currencyCode: USD);
            session()->put('usd', $usd);
        }

        // The third site of the same zero. This function already answers 1.0 where there is nothing to convert (single currency), so
        // that is the honest answer where the rate cannot be worked out either -- and it is a float, as the return type says.
        if (floatval($usd) == 0.0) {
            return 1.0;
        }

        return $default / $usd;
    }
}

if (!function_exists('defaultCurrencyDecimalPoints')) {
    /**
     * How many decimal places the system default currency is shown and charged in: those its definition names, or those of the market or
     * order whose money is in force ({@see moneyDecimals()}).
     *
     * The bound a guarded integer grid needs is applied where that grid lives, in App\Services\Pos\PosSaleTotal, and NOT here: a currency
     * nothing defines answers the number the operator typed, which `BusinessSettingRequest` validates with no maximum.
     *
     * @return int
     */
    function defaultCurrencyDecimalPoints(): int
    {
        return moneyDecimals();
    }
}

if (!function_exists('smallestUnitOf')) {
    /** The smallest sum of money a currency has, which nothing charged in it can be less than: "0.01" of a riyal, "0.001" of a dinar. */
    function smallestUnitOf(string $currencyCode): string
    {
        return (string) BigDecimal::ofUnscaledValue(1, app(StorefrontCurrency::class)->decimalsOf($currencyCode));
    }
}

if (!function_exists('smallestUnitOfTheDefaultCurrency')) {
    /**
     * The smallest amount a money field may be typed in, as an HTML `step`: "0.01" at two decimals, "0.001" at three, "1" at none.
     *
     * On a page that works in no single market, a new product whose country is still to be chosen, it is the unit of the finest money the platform sells
     * in: a step of the riyal has the browser refuse the third decimal of a dinar before the server is asked.
     */
    function smallestUnitOfTheDefaultCurrency(): string
    {
        return smallestUnitAt(decimals: app(StorefrontCurrency::class)->finestDecimals());
    }
}

if (!function_exists('smallestUnitAt')) {
    /** The smallest amount that can be written with a number of decimals, as an HTML `step`. */
    function smallestUnitAt(int $decimals): string
    {
        return $decimals <= 0 ? '1' : '0.' . str_repeat('0', $decimals - 1) . '1';
    }
}
