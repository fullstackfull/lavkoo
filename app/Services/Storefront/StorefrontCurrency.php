<?php

namespace App\Services\Storefront;

use App\Models\Currency;
use App\Services\Markets\MarketRegister;
use App\Services\Markets\WorldCurrency;
use App\Services\Settings\TablesOfTheShop;
use App\Services\Wallet\MarketBalanceAuthority;
use Closure;
use Illuminate\Container\Attributes\Singleton;

/**
 * The money of a storefront (GCC-05). A storefront other than the default one trades in its own currency: the prices of its catalog are
 * entered and shown in that currency, and nothing is converted from another storefront's amounts. While it is switched on and a request is
 * served from such a storefront, the three business settings the money helpers read answer for that storefront alone: the platform's default
 * currency becomes the storefront's currency, the currency model becomes the single-currency model (an amount is shown as it is stored), and
 * the decimals become those of the currency (three for the dinar and the rial). Every converter, symbol and formatter that asks getWebConfig()
 * then follows, without a change of its own.
 *
 * Switched off, and for the default storefront, nothing changes: the platform's own settings are read as they always were. A storefront whose
 * currency is missing or inactive keeps the platform's settings, so it never shows another storefront's rate, and it may not sell.
 */
#[Singleton]
final class StorefrontCurrency
{
    /** The business settings that hold the currency a storefront trades in. */
    public const CURRENCY_SETTINGS = ['system_default_currency', 'currency_model', 'decimal_point_settings'];

    /**
     * The business settings that hold an amount of money: the minimum order, the free-delivery thresholds and the limits of a wallet top-up.
     * The platform's own rows are typed in the platform's money, so a storefront with its own currency may not read them; it reads what an
     * operator gave it (STOREFRONT_AMOUNTS) or, when it has been given nothing, the neutral value.
     */
    public const AMOUNT_SETTINGS = ['minimum_order_amount', 'free_delivery_over_amount', 'free_delivery_over_amount_seller', 'minimum_add_fund_amount', 'maximum_add_fund_amount'];

    /** The amounts an operator may give a storefront (gcc:storefront:money). The others answer the neutral value while its money is in force. */
    /**
     * The amounts an operator can give one market, in that market's own currency.
     *
     * The two top-up limits joined them once E-01 gave a market a wallet of its own (D2-V2): before that they answered a flat 0 in every
     * market but the default one, which closed top-ups there rather than limiting them, because there was no wallet to limit. A market that
     * has not been given its own limits still answers 0, so nothing changes until an operator sets them -- and whether a market's wallet is
     * OPEN at all is still `wallet_status` and `add_funds_to_wallet`, which are not settable here: a limit on a closed wallet is never read.
     */
    public const STOREFRONT_AMOUNTS = ['minimum_order_amount', 'free_delivery_over_amount', ...self::TOP_UP_LIMITS];

    /** The limits of a top-up, which belong to the wallet and so to the COUNTRY: a customer has one wallet there, whichever of its shops they are in. */
    public const TOP_UP_LIMITS = ['minimum_add_fund_amount', 'maximum_add_fund_amount'];

    /**
     * The settings that open the wallet. While a country keeps no balance of its own (GCC-15), the one balance a customer has is in the platform's money, so nothing
     * may be paid from it or put into it in the currency of a storefront that trades in its own: both answer closed there. Once it keeps its own
     * ({@see \App\Services\Wallet\MarketBalanceAuthority}) they answer what the platform's own settings say.
     */
    public const CLOSED_SETTINGS = ['wallet_status', 'add_funds_to_wallet'];

    /**
     * The loyalty programme of one market (E-02): whether it runs, what an order earns, how many points buy one unit of money, and how few
     * may be converted. A market in another country has a programme only once an operator ADOPTS one for it, by setting its status with
     * `gcc:storefront:money`: until then it earns nothing and converts nothing. What an adopted programme does not name is the platform's.
     */
    public const LOYALTY_SETTINGS = ['loyalty_point_status', 'loyalty_point_item_purchase_point', 'loyalty_point_exchange_rate', 'loyalty_point_minimum_point'];

    /** Points per one unit of the market's money: a rate typed against another currency is the wrong rate, so it is guarded like an amount. */
    private const POINTS_PER_UNIT = 'loyalty_point_exchange_rate';

    /** Whether a market runs a loyalty programme at all, which is what adopting one sets. */
    private const PROGRAMME_STATUS = 'loyalty_point_status';

    private const NO_PROGRAMME = '0';

    /** The business settings a storefront answers for itself while it trades in its own currency. */
    public const OVERRIDDEN_SETTINGS = [...self::CURRENCY_SETTINGS, ...self::AMOUNT_SETTINGS, ...self::CLOSED_SETTINGS, ...self::LOYALTY_SETTINGS];

    /**
     * The settings an order's own record answers while that order's figures are printed. The platform's default currency is deliberately not one
     * of them: loadCurrency() reads it and writes its answer into the session, so a reader who opened a Kuwaiti invoice would be left looking at
     * the rest of the site in dinars. The model and the decimals are all the converters and the formatters need; the code and the symbol come
     * from {@see currencyCodeInForce()} and {@see symbolInForce()}, which write nothing.
     */
    private const ORDER_CURRENCY_SETTINGS = ['currency_model', 'decimal_point_settings'];

    /** No minimum, no free delivery, no top-up (a maximum of zero refuses every amount) and a closed wallet: a value that cannot be in the wrong currency. */
    public const NEUTRAL_AMOUNT = '0';

    /** The shipping type a storefront with its own currency uses: the cost typed on each product, in that storefront's currency. */
    public const PRODUCT_WISE_SHIPPING = 'product_wise';

    /** The shipping type that charges a shipping method, which is one of the two a market can own (H1-14). */
    public const ORDER_WISE_SHIPPING = 'order_wise';

    /** The shipping type that charges the per-category costs, which is the other (H1-14). */
    public const CATEGORY_WISE_SHIPPING = 'category_wise';

    private const SINGLE_CURRENCY_MODEL = 'single_currency';

    /**
     * What loadCurrency() keeps in the session about the money in force. A market switch re-fills them from the default currency setting the
     * market overrides, so they are put back with the market: localToDefaultCurrency() and loyaltyPointToLocalCurrency() read the rate out of
     * the session without reloading it, and would otherwise answer one storefront's rate for the rest of the visitor's session.
     */
    private const MONEY_KEPT_IN_THE_SESSION = ['system_default_currency_info', 'currency_code', 'currency_symbol', 'currency_exchange_rate', 'usd', 'default'];

    public const DEFAULT_DECIMALS = 2;

    private ?bool $currenciesTableExists = null;

    /** While this is set, override() answers nothing, so a reader judging the PLATFORM is not handed one market's own value. */
    private bool $readsThePlatform = false;

    private ?string $market = null;

    /** The currency an order was sold in while its own figures are being printed; nothing else may answer for those figures. */
    private ?Currency $orderCurrency = null;

    /** @var array<string, Currency|false> the currency row of a code, false when there is none: an order's record is read once per document, not once per figure */
    private array $currencyOfCode = [];

    /** @var array<int, ?string> the code of a currency row, by its id: every amount on a page asks for the platform's own */
    private array $codeOfCurrency = [];

    public function isEnabled(): bool
    {
        return (bool) config('gcc.storefronts.currency.enabled') && StorefrontResolver::fromConfig()->isEnabled();
    }

    /**
     * The value a storefront gives to a business setting, or null while the platform's own value stands. The storefront is the one whose
     * products the request sees (StorefrontCatalog::storefront()), so a price is never shown in a currency other than its catalog's: a panel,
     * a seller API, a queue and a console command, which see every country, read the platform settings.
     */
    public function override(string $setting): string|int|null
    {
        if ($this->readsThePlatform || !in_array($setting, self::OVERRIDDEN_SETTINGS, true)) {
            return null;
        }

        if ($this->orderCurrency !== null && in_array($setting, self::ORDER_CURRENCY_SETTINGS, true)) {
            return $this->orderSettingOf(setting: $setting, currency: $this->orderCurrency);
        }

        if ($setting === self::PROGRAMME_STATUS) {
            return $this->programmeStatus();
        }

        $served = $this->inForce();

        if ($served === null) {
            return $setting === 'decimal_point_settings' ? $this->definedDecimalsOf($this->platformCurrencyCode()) : null;
        }

        $currency = $served['currency'];

        // A minimum order and a free delivery are the shop's own. A top-up limit and the points programme are the COUNTRY's: a customer has one wallet
        // and one count of points there (docs/gcc/DECISIONS.md), whichever of its shops they are in.
        return match ($setting) {
            'system_default_currency', 'currency_model', 'decimal_point_settings' => $this->currencySettingOf(setting: $setting, currency: $currency),
            'minimum_order_amount', 'free_delivery_over_amount' => $this->amountOf(owner: $served['storefront'], setting: $setting, currencyCode: $currency->code),
            'minimum_add_fund_amount', 'maximum_add_fund_amount' => $this->amountOf(owner: $served['country'], setting: $setting, currencyCode: $currency->code),
            'loyalty_point_item_purchase_point', 'loyalty_point_exchange_rate', 'loyalty_point_minimum_point' => $this->loyaltySettingOf(country: $served['country'], setting: $setting, currencyCode: $currency->code),
            'wallet_status', 'add_funds_to_wallet' => app(MarketBalanceAuthority::class)->appliesTo($served['country']) ? null : self::NEUTRAL_AMOUNT,
            default => self::NEUTRAL_AMOUNT,
        };
    }

    /** Whether the storefront being served has a wallet to pay from: every one without a currency of its own, and those whose country keeps its own balances. */
    public function hasAWallet(): bool
    {
        return $this->override(setting: self::CLOSED_SETTINGS[0]) === null;
    }

    /**
     * What a setting answers while an ORDER's own currency is in force: the single-currency model, so a stored amount is printed as it was stored, and the
     * decimals that currency is written with. A stored figure finer than its currency is not touched by that: only its writing ends at the smallest coin.
     */
    private function orderSettingOf(string $setting, Currency $currency): string|int|null
    {
        return $setting === 'currency_model' ? self::SINGLE_CURRENCY_MODEL : $this->definedDecimalsOf($currency->code);
    }

    /** What the three currency settings answer while one currency is in force: that currency, shown as it is stored, with its own decimals. */
    private function currencySettingOf(string $setting, Currency $currency): string|int
    {
        return match ($setting) {
            'system_default_currency' => (int) $currency->id,
            'currency_model' => self::SINGLE_CURRENCY_MODEL,
            default => $this->decimalsWrittenIn($currency->code),
        };
    }

    /**
     * Runs the callback in the money an order was sold in, as the order's own record names it, so a document of that order states the figures
     * that were charged and the currency they were charged in: the invoice, the order e-mail and the exports read this.
     *
     * The record is the authority, not the request: the e-mail is written by a queue worker that has no storefront and no session at all, and
     * an invoice or an export is read in a panel that sees every country, so neither can be allowed to re-convert a sold amount at today's rate
     * and label it with today's currency. It is not read through the storefront switch either — an order charged in dinars was charged in
     * dinars whatever the settings say afterwards — and the currency row is read whether or not it is still active, because whether a currency
     * may still be sold in says nothing about what an order was already sold for.
     *
     * An order that records no currency (every order placed before the snapshot columns, and the default storefront on a platform that converts
     * from a base currency), and a row whose order has gone, run the callback untouched: every such document is what it was, byte for byte.
     */
    public function withinOrderCurrency(object|array|null $order, Closure $callback): mixed
    {
        $currency = $this->currencyRecordedOn($order);

        if ($currency === null) {
            return $callback();
        }

        $previous = $this->orderCurrency;
        $this->orderCurrency = $currency;

        try {
            return $callback();
        } finally {
            $this->orderCurrency = $previous;
        }
    }

    /**
     * Runs the callback in one named currency, for amounts that are kept in it and belong to no order: what is on a seller's account. They stand in it as
     * the amounts of an order stand in the order's, so it is put in force the same way, whatever the switch says and whether or not it may still be sold in.
     */
    public function withinCurrency(string $currencyCode, Closure $callback): mixed
    {
        return $this->withinOrderCurrency(order: ['currency_code' => $currencyCode, 'currency_rate' => 1], callback: $callback);
    }

    /**
     * The currency an order's own figures are in, from the order's record, or null when that record cannot be honoured.
     *
     * currency_rate is the rate that turns a stored amount into that currency. Every order recorded so far holds its amounts in its own
     * currency, so its rate is one, and that is the only rate a document is printed under: what any other rate means for a stored amount is an
     * open decision, and an order is not re-scaled by a guess. An unknown currency code is left alone for the same reason.
     */
    private function currencyRecordedOn(object|array|null $order): ?Currency
    {
        $code = data_get($order, 'currency_code');
        $rate = data_get($order, 'currency_rate');

        if (!is_string($code) || trim($code) === '' || !is_numeric($rate) || abs((float) $rate - 1.0) > 0.0) {
            return null;
        }

        return $this->currencyOf(strtoupper(trim($code)));
    }

    /** The currency row of a code, active or not, or null when the platform has no such currency. */
    private function currencyOf(string $currencyCode): ?Currency
    {
        $this->currenciesTableExists ??= app(TablesOfTheShop::class)->has('currencies');

        if (!$this->currenciesTableExists) {
            return null;
        }

        $this->currencyOfCode[$currencyCode] ??= Currency::query()->whereRaw('UPPER(code) = ?', [$currencyCode])->first() ?? false;

        return $this->currencyOfCode[$currencyCode] ?: null;
    }

    /**
     * Runs the callback with the money of one market in force, whatever the request is narrowed to: an admin screen that works on the rows of one
     * country, whose amounts are in that country's currency, reads and writes them as they are stored. An unknown country, a market that is the
     * default one, and a time while the switch is off change nothing. The market in force before is put back, even when the callback throws, and
     * with it what the money helpers keep in the session, so a switch of market is as invisible to a later reader as it is to the market itself.
     */
    public function within(?string $country, Closure $callback): mixed
    {
        $previous = $this->market;
        $this->market = $country === null || trim($country) === '' ? null : strtoupper(trim($country));
        $moneyMoves = $this->isEnabled() && $this->market !== $previous;
        $money = $moneyMoves ? session()->only(self::MONEY_KEPT_IN_THE_SESSION) : [];

        try {
            return $callback();
        } finally {
            $this->market = $previous;

            if ($moneyMoves) {
                session()->forget(self::MONEY_KEPT_IN_THE_SESSION);
                session()->put($money);
            }
        }
    }

    /** Whether a callback is being run in the money of one market, which puts back what the session kept when it ends. */
    public function isWithinAMarket(): bool
    {
        return $this->market !== null;
    }

    /**
     * Whether the market being served owns the rows that THIS type would charge, so that the amounts are in its own money.
     *
     * One question per type, from the table that type reads. A type that reads no table (`product_wise`, or a value the platform does not know) owns
     * nothing to charge and is priced from the product, which is what it already means.
     */
    private function marketOwnsWhatThisTypeCharges(?string $stored): bool
    {
        return match ($stored) {
            self::ORDER_WISE_SHIPPING => app(StorefrontShippingMethods::class)->marketHasOwnMethods(),
            self::CATEGORY_WISE_SHIPPING => app(StorefrontCategoryShippingCosts::class)->marketHasOwnCosts(),
            default => false,
        };
    }

    /**
     * The shipping type the request prices shipping with.
     *
     * The platform's shipping tables -- a cost for each category and each zone -- are typed in the platform's money, so a storefront that trades in its own
     * currency prices shipping from the product alone: the cost typed on the product, in that storefront's currency, and nothing from the tables.
     * Everywhere else the stored type stands.
     *
     * **One exception, and it is the point of H1-14.** A shipping METHOD now belongs to a market
     * (`App\Services\Storefront\StorefrontShippingMethods`), so a market that has methods of its own has costs that are already in its own money, and
     * `order_wise` prices them correctly. Without this a market could own a method and never charge it: the type was forced to `product_wise` before the
     * method was ever read, which is "lists but cannot charge" -- half of what the requirement asks for.
     *
     * Both of the types that read a table now answer that way, each from its own table: `order_wise` charges a shipping METHOD and `category_wise` the
     * per-category costs, and a market may own either, both or neither. What it may NEVER do is charge the unmarked rows: those are the default
     * storefront's, typed in the platform's money, and charging them in another currency is the very mistake the override exists to prevent. A market
     * with its own currency that owns nothing of the kind a type charges prices shipping exactly as it did, from the product.
     */
    public function shippingTypeInForce(?string $stored): ?string
    {
        if ($this->currencyInForce() === null) {
            return $stored;
        }

        return $this->marketOwnsWhatThisTypeCharges($stored) ? $stored : self::PRODUCT_WISE_SHIPPING;
    }

    /**
     * Runs the callback in the money of an order: the storefront its record names, or the default storefront for an order that has none (one placed
     * before the records, or with the switches off), so that an edit in a panel, which sees every country, never takes the money of whichever
     * storefront the editor's own request happens to be served from. The panel edit compares an order's amounts with the minimum order and the
     * free-delivery threshold and prices its shipping, and those are read in the order's own currency.
     */
    public function withinOrder(object|array $order, Closure $callback): mixed
    {
        $country = data_get($order, 'storefront_country');
        $storefronts = StorefrontResolver::fromConfig();
        $storefronts->refuseAMarketThatIsNotInForce(storefront: is_string($country) ? $country : null);

        return $this->within(
            country: is_string($country) && trim($country) !== '' ? $country : $storefronts->defaultCountry(),
            callback: $callback,
        );
    }

    /** The code of the currency the request's storefront trades in, or null while the platform's own settings stand. */
    public function currencyCodeInForce(): ?string
    {
        return $this->currencyInForce()?->code;
    }

    /**
     * The storefront in ANOTHER COUNTRY than the default one's that the request, or the market a panel runs a callback in, is served from, whatever the state of its
     * money: the tax follows it even while the currency switch is off or the storefront has no active currency, because the platform's tax is the Saudi one and is
     * never a substitute for another country's. Null for the default storefront, for a request that serves none and while storefronts are off.
     *
     * Null as well in a second shop of the default storefront's own country. The platform's settings ARE that country's: how its money is stored and shown, its
     * wallet, its points and its tax. Were its amounts kept in any other way, the one wallet a customer has in the country could not pay for them.
     */
    public function storefrontInForce(): ?string
    {
        $resolver = StorefrontResolver::fromConfig();
        $storefront = $this->market ?? StorefrontCatalog::storefront();

        if ($storefront === null || !$resolver->isEnabled() || !in_array($storefront, $resolver->configuredCountries(), true)) {
            return null;
        }

        return $resolver->countryOf($storefront) === $resolver->defaultCountry() ? null : $storefront;
    }

    /** The country {@see storefrontInForce()} stands in, which is what a rule of the COUNTRY is read by: its tax setup, its top-up limits and its points programme. */
    public function countryInForce(): ?string
    {
        $storefront = $this->storefrontInForce();

        return $storefront === null ? null : StorefrontCountry::of($storefront);
    }

    /**
     * The currency a purchase is made in: the storefront's own while it trades in its own currency, and otherwise the code the caller would
     * have used anyway — the visitor's pick, the field the client sent, or the platform's default, each exactly as that surface reads it today.
     *
     * The checkout page, the order that is written and the payment that is taken all ask this one question, so none of them can name a currency
     * another of them is not in: a pick a visitor made on one market cannot label an order of a market that trades in different money. While no
     * storefront trades in its own currency the answer is the caller's own value, unchanged, including when that value is nothing.
     */
    public function purchaseCurrencyCode(?string $picked): ?string
    {
        return $this->currencyCodeInForce() ?? $picked;
    }

    /** The symbol of that currency, or null while the platform's own settings stand. Read by getCurrencySymbol() so no surface prints another storefront's sign. */
    public function symbolInForce(): ?string
    {
        return $this->currencyInForce()?->symbol;
    }

    /**
     * The one answer to "what money is this amount, in the storefront serving this request": the number every surface shows, the currency it is
     * in, that currency's decimals, its symbol and the formatted text. The product page, the listing, the filter facets, the price filter, the
     * JSON-LD offer, the sitemap and the customer API all read this one method, so none of them can state a different number or a different
     * currency from another.
     *
     * It reports today's answer rather than inventing one: the number and the text come from the money helpers the storefront has always used,
     * which read the three currency settings through getWebConfig() and so through {@see override()}. While the switch is off, and on the default
     * storefront, every field is exactly what the page prints today. Nothing stored is re-scaled or re-rounded here.
     *
     * @return array{amount: float|string, currency: string, decimals: int, symbol: string, formatted: string}
     */
    public function money(string|int|float|null $amount = 0): array
    {
        loadCurrency();
        $currencyCode = getCurrencyCode(type: 'web');

        return [
            'amount' => webCurrencyConverterOnlyDigit(amount: $amount),
            'currency' => $currencyCode,
            'decimals' => $this->decimalsInForce(),
            'symbol' => (string) getCurrencySymbol(currencyCode: $currencyCode, type: 'web'),
            'formatted' => webCurrencyConverter(amount: $amount),
        ];
    }

    /**
     * The money block an API answer carries while the storefront serving it trades in its own currency: the currency, its symbol, the
     * decimals that currency is written with and where the symbol goes, and, when an amount is given, that amount and its text.
     *
     * Nothing at all otherwise, so a client of the platform as it stands reads byte for byte the answer it reads today, and a client
     * that does read this never has to work a storefront's currency out from a numeric setting.
     *
     * @return array{storefront_money?: array<string, mixed>}
     */
    public function apiMoney(string|int|float|null $amount = null): array
    {
        if ($this->currencyCodeInForce() === null) {
            return [];
        }

        $money = $this->money(amount: $amount ?? 0);

        return ['storefront_money' => [
            'currency' => $money['currency'],
            'symbol' => $money['symbol'],
            'decimals' => $money['decimals'],
            'symbol_position' => getWebConfig('currency_symbol_position') ?? 'right',
        ] + ($amount === null ? [] : ['amount' => $money['amount'], 'formatted' => $money['formatted']])];
    }

    /**
     * The decimals of every active currency by its code, for the app of a storefront that keeps the platform's money: there the customer may read prices in any
     * currency of the platform's list, so one number for the storefront would write a dinar with the decimals of the riyal. A storefront that trades in its own
     * currency is told its decimals by {@see apiMoney()} and nothing here.
     *
     * The switch ships on (F-045). Off, nothing is added, and the answer is byte for byte the one older builds of the app were made for.
     *
     * @return array{currency_decimals?: array<string, int>}
     */
    public function apiDecimals(): array
    {
        if (config('gcc.storefronts.currency.app_writes_decimals') !== true || $this->currencyCodeInForce() !== null) {
            return [];
        }

        $decimals = [];
        foreach (Currency::query()->where('status', 1)->orderBy('id')->pluck('code') as $currencyCode) {
            $decimals[strtoupper((string) $currencyCode)] = $this->decimalsWrittenIn((string) $currencyCode);
        }

        return $decimals === [] ? [] : ['currency_decimals' => $decimals];
    }

    /**
     * One amount written in a currency with its sign at either side, for the page on which the side is chosen.
     *
     * @return array{left: string, right: string}
     */
    public function sampleOf(Currency $currency): array
    {
        $written = number_format(num: 1249.5, decimals: $this->decimalsWrittenIn(currencyCode: $currency->code));
        $gap = preg_match('/\p{L}/u', (string) $currency->symbol) === 1 ? "\u{00A0}" : '';

        return ['left' => $currency->symbol . $gap . $written, 'right' => $written . $gap . $currency->symbol];
    }

    /**
     * How many decimals an amount of a currency is WRITTEN with, on every surface (owner's decision 1 of 2026-12-26, F-045): those its definition names, which is
     * the configuration, the register of markets that is laid over it, and ISO 4217 for every other currency there is. The number an operator types under
     * "digit after decimal point" is asked only for a currency nothing defines, and by a shop that writes its money as it is typed ({@see isWrittenAsTyped()}).
     *
     * It is about writing alone. {@see decimalsOf()} stays the smallest coin an amount is counted and charged in.
     */
    public function decimalsWrittenIn(?string $currencyCode): int
    {
        return $this->definedDecimalsOf($currencyCode) ?? $this->decimalsTheOperatorTyped();
    }

    /**
     * How many of its decimals ONE amount shows: none for a whole amount of a currency whose coins nobody uses (`gcc.storefronts.currency.written_whole`), else
     * every one it is written with. A shop that writes its money as it is typed keeps the number it typed.
     */
    public function decimalsShownOf(string|int|float|null $amount, int $decimals, ?string $currencyCode): int
    {
        $code = strtoupper(trim((string) $currencyCode));
        $isWrittenWhole = in_array($code, (array) config('gcc.storefronts.currency.written_whole'), true) && !$this->isWrittenAsTyped($code);

        return $isWrittenWhole && fmod(round((float) $amount, $decimals), 1.0) === 0.0 ? 0 : $decimals;
    }

    private function definedDecimalsOf(?string $currencyCode): ?int
    {
        $code = strtoupper(trim((string) $currencyCode));

        return $code === '' || $this->isWrittenAsTyped($code) ? null : $this->configuredDecimalsOf($code) ?? WorldCurrency::decimalsOf($code);
    }

    /**
     * Whether the number typed in the panel stands for this currency. A shop asks for it in `config/home.php`: for everything it sells in while it sells in one
     * country, and for its own currency alone where other countries trade in theirs.
     */
    private function isWrittenAsTyped(string $code): bool
    {
        return HomeCountry::writesDecimalsAsTyped() && (!$this->isEnabled() || $code === strtoupper((string) $this->platformCurrencyCode()));
    }

    private function decimalsTheOperatorTyped(): int
    {
        return $this->asThePlatform(static function (): int {
            $typed = getWebConfig('decimal_point_settings');

            return is_numeric($typed) ? (int) $typed : self::DEFAULT_DECIMALS;
        });
    }

    /** Runs the callback on the platform's own rows, whatever market or order the request is in. */
    private function asThePlatform(Closure $callback): mixed
    {
        $previous = $this->readsThePlatform;
        $this->readsThePlatform = true;

        try {
            return $callback();
        } finally {
            $this->readsThePlatform = $previous;
        }
    }

    /** How many decimals the money of this request is written with: those of the currency in force, or of the platform's own where none is. */
    public function decimalsInForce(): int
    {
        $decimals = getWebConfig('decimal_point_settings');

        return is_numeric($decimals) ? (int) $decimals : self::DEFAULT_DECIMALS;
    }

    /**
     * How many decimals an amount of this request is HELD with, in a field that is saved again or a sum that is kept. They are those it is written with, except in a
     * shop that writes its money as it is typed ({@see isWrittenAsTyped()}): there a price of 2.75 may be shown as 3 and is 2.75 all the same, so it is never cut
     * below the two decimals the platform has always kept.
     */
    public function decimalsHeldInForce(): int
    {
        return HomeCountry::writesDecimalsAsTyped()
            ? max($this->decimalsInForce(), $this->decimalsKeptIn($this->currencyCodeInForce() ?? $this->platformCurrencyCode()))
            : $this->decimalsInForce();
    }

    /**
     * How many decimals hold every amount of this request, for a box that is typed in and for a sum that does not say what it is in: those of the market the
     * page works in, or of the finest money the platform sells in where it works in none.
     */
    public function finestDecimals(): int
    {
        if (!$this->isEnabled() || $this->market !== null || $this->currencyCodeInForce() !== null) {
            return $this->decimalsHeldInForce();
        }

        return max($this->platformDecimals(), ...array_values(array_map(
            fn (array $storefront): int => $this->decimalsWrittenIn((string) ($storefront['currency'] ?? '')),
            StorefrontResolver::configuredStorefronts(),
        )));
    }

    /** The decimals the PLATFORM's own currency is written with, whatever market the request is served from. */
    public function platformDecimals(): int
    {
        return $this->decimalsWrittenIn($this->platformCurrencyCode());
    }

    /**
     * The code of the currency the PLATFORM sells in, whatever market the request is served from, or null where none is named.
     *
     * For what is typed on a screen that sees every country and read again inside one of them: `system_default_currency` is a setting a market
     * overrides, so inside a Kuwaiti request it answers the dinar.
     */
    public function platformCurrencyCode(): ?string
    {
        $defaultCurrency = $this->asThePlatform(static fn (): int => (int) getWebConfig('system_default_currency'));

        if (array_key_exists($defaultCurrency, $this->codeOfCurrency)) {
            return $this->codeOfCurrency[$defaultCurrency];
        }

        $this->currenciesTableExists ??= app(TablesOfTheShop::class)->has('currencies');

        return $this->codeOfCurrency[$defaultCurrency] = $this->currenciesTableExists ? Currency::query()->find($defaultCurrency)?->code : null;
    }

    /** Drops the currency rows kept here: a worker outlives the change of a row. */
    public function forgetTheCurrencies(): void
    {
        $this->currencyOfCode = [];
        $this->codeOfCurrency = [];
    }

    /**
     * Whether an amount of a currency is written with every coin it is counted in. Always, where the currency is defined; where nothing defines it the
     * number the operator typed is what it is written with, and too few of them would hide what a figure holds and lose it on the next save.
     */
    public function showsEnoughDecimalsFor(string $currencyCode): bool
    {
        return $this->decimalsWrittenIn($currencyCode) >= $this->decimalsOf($currencyCode);
    }

    /**
     * Whether a storefront has the currency it trades in, and the platform writes all its decimals. Every storefront is ready while
     * the switch is off, and so is the default one.
     *
     * The decimals clause is Owner-register decision §3.18 of 2026-12-21. The owner's decision 1 of 2026-12-26 answered the conflict it refused: every
     * surface writes a currency by its definition, so it can only refuse a currency that nothing defines ({@see showsEnoughDecimalsFor()}).
     */
    public function isReady(string $country, string $currencyCode): bool
    {
        if (!$this->isEnabled() || !$this->tradesInOwnCurrency($country)) {
            return true;
        }

        if ($this->activeCurrency($currencyCode) === null) {
            return false;
        }

        return !$this->refusesTooFewDecimals() || $this->showsEnoughDecimalsFor($currencyCode);
    }

    /**
     * Whether the decimals clause of §3.18 is switched on. ASKED BY BOTH THE GATE AND THE REPORT, because the first version asked it in
     * `isReady()` alone: the report then printed "decimals: raise ..." for a market the gate was calling ready, and
     * `gcc:storefront:currency` exits 1 on any row that is not "ready", so twenty-one readiness-command cases failed on a contradiction
     * inside one class. A report and a gate that disagree about the same market are worse than either answer.
     */
    private function refusesTooFewDecimals(): bool
    {
        return (bool) config('gcc.storefronts.sale_gate.needs_the_decimals_its_currency_uses');
    }

    /**
     * The currency the amounts of an order of this storefront are in, or null when it cannot be told: the storefront has no active currency,
     * or it is the default storefront on a platform that converts from a base currency, where the currency an order is shown in is the
     * visitor's own choice. The default storefront is read from the platform settings, so call this from a request that is not served from
     * another storefront.
     */
    public function currencyOfSales(string $country): ?Currency
    {
        $resolver = StorefrontResolver::fromConfig();
        $code = strtoupper($country);

        if ($this->tradesInOwnCurrency($code)) {
            return in_array($code, $resolver->configuredCountries(), true) ? $this->activeCurrency($resolver->currencyOf($code)) : null;
        }

        if (getWebConfig('currency_model') !== self::SINGLE_CURRENCY_MODEL) {
            return null;
        }

        return Currency::query()->find((int) getWebConfig('system_default_currency'));
    }

    /**
     * What each configured storefront has of its currency, for the readiness command.
     *
     * @return list<array{country: string, active: bool, currency: string, decimals: int, status: string}>
     */
    public function report(): array
    {
        $rows = [];

        foreach (StorefrontResolver::configuredStorefronts() as $country => $storefront) {
            $currencyCode = (string) ($storefront['currency'] ?? '');

            $rows[] = [
                'country' => $country,
                'active' => ($storefront['active'] ?? false) === true,
                'currency' => $currencyCode,
                'decimals' => $this->decimalsOf($currencyCode),
                'status' => $this->statusOf(country: $country, currencyCode: $currencyCode),
            ];
        }

        return $rows;
    }

    public function decimalsOf(string $currencyCode): int
    {
        return $this->configuredDecimalsOf($currencyCode) ?? $this->decimalsOfAMarketThatIsNotInForce(strtoupper(trim($currencyCode))) ?? self::DEFAULT_DECIMALS;
    }

    /**
     * The decimals of a currency only a market of the register trades in, while the register is off or cannot be read: a dinar that was sold there is refunded in
     * thousandths whatever the switch says. Null for every currency of two decimals and for one no market of the register trades in.
     */
    private function decimalsOfAMarketThatIsNotInForce(string $currencyCode): ?int
    {
        $decimals = WorldCurrency::decimalsOf($currencyCode);

        return in_array($decimals, [null, self::DEFAULT_DECIMALS], true) || !app(MarketRegister::class)->mayTradeIn(currency: $currencyCode) ? null : $decimals;
    }

    /**
     * How many decimals a figure WORKED OUT in a currency keeps: a commission, a line of a statement, a total. The currency's own, and never fewer
     * than the two the platform has always kept (C-15, d:146).
     *
     * `decimalsOf()` says how small the coin of a currency is. This says where a figure may be cut, and the floor is what leaves every figure of a
     * two-decimal currency the figure it is, whatever the configuration names. A code nobody names answers two.
     */
    public function decimalsKeptIn(?string $currencyCode): int
    {
        return max(self::DEFAULT_DECIMALS, $this->decimalsOf(trim((string) $currencyCode)));
    }

    /** The decimals the configuration names for a currency (ISO 4217 gives the dinar and the rial three), or null where it names none. */
    private function configuredDecimalsOf(string $currencyCode): ?int
    {
        $decimals = config('gcc.storefronts.currency.decimals')[strtoupper($currencyCode)] ?? null;

        return $decimals === null ? null : (int) $decimals;
    }

    /**
     * What an operator gave a storefront, as the readers see it, for the readiness report: the two amounts (null when none is given, so the neutral
     * value stands) and the currency a row is tagged with when that is not the currency the storefront trades in, which makes the whole row ignored.
     *
     * @return array{minimum_order_amount: ?string, free_delivery_over_amount: ?string, ignored_tag: ?string}
     */
    public function amountsGiven(string $country): array
    {
        $row = getWebConfig(self::amountRowName($country));
        $resolver = StorefrontResolver::fromConfig();
        $currencyCode = in_array(strtoupper($country), $resolver->configuredCountries(), true) ? $resolver->currencyOf(strtoupper($country)) : '';

        if (!is_array($row)) {
            return ['minimum_order_amount' => null, 'free_delivery_over_amount' => null, 'ignored_tag' => null];
        }

        $tag = (string) ($row['currency'] ?? '');

        if (strcasecmp($tag, $currencyCode) !== 0) {
            return ['minimum_order_amount' => null, 'free_delivery_over_amount' => null, 'ignored_tag' => $tag === '' ? '(none)' : $tag];
        }

        return [
            'minimum_order_amount' => $this->plainAmount($row['minimum_order_amount'] ?? null),
            'free_delivery_over_amount' => $this->plainAmount($row['free_delivery_over_amount'] ?? null),
            'ignored_tag' => null,
        ];
    }

    /** The name of the business setting that holds the amounts an operator gave one storefront (a JSON object tagged with its currency). */
    public static function amountRowName(string $country): string
    {
        return 'storefront_money_' . strtolower($country);
    }

    private function statusOf(string $country, string $currencyCode): string
    {
        if (!$this->tradesInOwnCurrency($country)) {
            return (StorefrontCountry::isASecondShop($country) ? "default storefront's country" : 'default storefront') . ': the platform currency settings stand';
        }

        $this->currenciesTableExists ??= app(TablesOfTheShop::class)->has('currencies');

        if (!$this->currenciesTableExists) {
            return 'missing: there is no currencies table';
        }

        $row = Currency::query()->whereRaw('UPPER(code) = ?', [strtoupper($currencyCode)])->first();

        return match (true) {
            $row === null => 'missing: add the currency in the admin panel',
            !$row->status => 'inactive: switch the currency on in the admin panel',
            $this->refusesTooFewDecimals() && !$this->showsEnoughDecimalsFor($currencyCode) => 'decimals: raise decimal_point_settings to ' . $this->decimalsOf($currencyCode)
                . ' (the platform shows ' . $this->decimalsWrittenIn($currencyCode) . ', and ' . strtoupper($currencyCode) . ' needs '
                . $this->decimalsOf($currencyCode) . ')',
            default => 'ready',
        };
    }

    private function currencyInForce(): ?Currency
    {
        return $this->orderCurrency ?? $this->inForce()['currency'] ?? null;
    }

    /** @return array{storefront: string, country: string, currency: Currency}|null the storefront whose money is in force, its country and its currency, or null while the platform's settings stand */
    private function inForce(): ?array
    {
        if (!(bool) config('gcc.storefronts.currency.enabled')) {
            return null;
        }

        $storefront = $this->storefrontInForce();

        if ($storefront === null) {
            return null;
        }

        $currency = $this->activeCurrency(StorefrontResolver::fromConfig()->currencyOf($storefront));

        return $currency === null ? null : ['storefront' => $storefront, 'country' => StorefrontCountry::of($storefront), 'currency' => $currency];
    }

    /**
     * What an operator gave one storefront, or the country it stands in, for an amount, verbatim, or the neutral value. The row counts only while it is tagged
     * with the currency the storefront is configured to trade in (a row written for another currency is ignored, never converted) and the amount is a plain
     * number that is not negative; anything else reads as nothing given. getWebConfig reads the row through the settings cache like any other setting, and the row's name is
     * not in OVERRIDDEN_SETTINGS, so it cannot ask itself.
     */
    private function amountOf(string $owner, string $setting, string $currencyCode): string
    {
        $row = getWebConfig(self::amountRowName($owner));

        return is_array($row) && strcasecmp((string) ($row['currency'] ?? ''), $currencyCode) === 0
            ? $this->plainAmount($row[$setting] ?? null) ?? self::NEUTRAL_AMOUNT
            : self::NEUTRAL_AMOUNT;
    }

    /**
     * What one market's loyalty programme says, or null when it says nothing and the platform's programme stands (E-02).
     *
     * Null rather than zero, which is the opposite of an amount: a market with no minimum order has NO minimum, while a programme that was
     * adopted without an earn rate of its own earns at the platform's. Whether it was adopted is {@see programmeStatus()}.
     *
     * The exchange rate is points per one unit of the market's money, so a row typed against another currency holds the wrong rate and is
     * read as nothing; the earn rate and the minimum are a percentage and a count of points, neither of them money.
     */
    private function loyaltySettingOf(string $country, string $setting, string $currencyCode): string|int|null
    {
        $row = getWebConfig(self::amountRowName($country));

        if (!is_array($row) || !array_key_exists($setting, $row)) {
            return null;
        }

        if ($setting === self::POINTS_PER_UNIT && strcasecmp((string) ($row['currency'] ?? ''), $currencyCode) !== 0) {
            return null;
        }

        return $this->plainAmount($row[$setting] ?? null);
    }

    /**
     * Whether the market in force runs a loyalty programme: the platform's own answer in the default storefront's country, and in every other
     * country what an operator set for it, which is nothing until they do (E-02, the owner's: never switch on earning or converting points in
     * a new market that has not adopted its own programme).
     *
     * Asked before the currency and not after it. A market whose currency switch is off, or whose currency is not active, still has not
     * adopted a programme, and reading the platform's there would switch one on.
     */
    private function programmeStatus(): ?string
    {
        $country = $this->countryInForce();

        if ($country === null) {
            return null;
        }

        $row = getWebConfig(self::amountRowName($country));

        return $this->plainAmount(is_array($row) ? $row[self::PROGRAMME_STATUS] ?? null : null) ?? self::NO_PROGRAMME;
    }

    /** The amount as text when it is a plain number that is not negative, else null. */
    private function plainAmount(mixed $amount): ?string
    {
        $text = is_int($amount) || is_float($amount) ? (string) $amount : (is_string($amount) ? $amount : '');

        return preg_match('/^\d+(\.\d+)?$/', $text) === 1 ? $text : null;
    }

    /** Whether a storefront's money is its own and not the platform's: the platform's is the money of the default storefront's country, so of every shop there. */
    private function tradesInOwnCurrency(string $country): bool
    {
        return StorefrontCountry::of($country) !== StorefrontResolver::fromConfig()->defaultCountry();
    }

    private function activeCurrency(string $currencyCode): ?Currency
    {
        $this->currenciesTableExists ??= app(TablesOfTheShop::class)->has('currencies');

        if (!$this->currenciesTableExists) {
            return null;
        }

        return getActiveCurrencies()->first(fn (Currency $currency): bool => strcasecmp($currency->code, $currencyCode) === 0);
    }
}
