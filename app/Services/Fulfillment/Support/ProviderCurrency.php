<?php

namespace App\Services\Fulfillment\Support;

use App\Models\Order;
use App\Services\Storefront\OrderStorefrontSnapshot;
use App\Services\Storefront\StorefrontCurrency;

/**
 * Converts an amount as the platform STORES it into the currency a provider is paid and collects in.
 *
 * The platform stores prices and order totals in a USD-based unit and converts for display
 * (`webCurrencyConverter`). A provider collecting cash must be told exactly the figure the customer saw,
 * so this applies the same rate — selected currency over USD — with the same rounding. It refuses
 * (returns null) rather than guess when the rate is unknown: a fulfillment with an unconvertible amount
 * is held, never sent with a wrong COD figure.
 *
 * A single-currency store whose default currency is the provider currency under another spelling (this store's riyal is "KSA")
 * needs no conversion: see CurrencyCode.
 *
 * **Whose money it converts** (c:350). Asked of nobody in particular it answers in the ONE currency the configuration names, which is how
 * every provider has been paid. {@see forOrder()} and {@see forMarket()} give the converter of one order, or of one market's goods before
 * there is an order, and those follow {@see WhatACourierIsPaidIn}: with `the_orders_market` in force, an order that records its own currency
 * at a rate of one is stored in that currency already, so its amounts are stated as they are. Any other recorded rate is refused rather than
 * guessed, and an order that records no currency is converted as it always was.
 *
 * **It rounds to the decimals the currency actually has** (C-15). The riyal has two and every amount this class has ever carried was a
 * riyal amount, so rounding to two was rounding to the riyal's smallest coin. The Kuwaiti and Bahraini dinar and the Omani rial have
 * three: rounding one of those to two decimals asks a courier for up to five fils that the order does not owe, and that figure is the one
 * the customer pays in cash. The decimals come from the one place that holds them, `gcc.storefronts.currency.decimals`, read through
 * {@see StorefrontCurrency::decimalsOf()} -- which answers two for every currency it is not told about, the riyal included.
 */
final class ProviderCurrency
{
    /** The only rate an order of a market with its own money records: its amounts are in that money, and were never converted. */
    private const STATED_AS_STORED = 1.0;

    /** The currency the amounts are stored in already, or null for the platform's own unit, which is converted into the configured currency. */
    private ?string $storedIn = null;

    /** An order that records a currency at a rate nothing here knows the meaning of: no amount of it can be stated. */
    private bool $rateIsUnknown = false;

    public function __construct(
        private readonly CurrencyRateSource $rates,
        private readonly StorefrontCurrency $currencies,
        private readonly OrderStorefrontSnapshot $markets,
    ) {
    }

    /** The same converter for many amounts of one piece of work: it asks for the rates once and not for every amount. */
    public function forManyAmounts(): self
    {
        $converter = new self(rates: new RatesReadOnce($this->rates), currencies: $this->currencies, markets: $this->markets);
        $converter->storedIn = $this->storedIn;
        $converter->rateIsUnknown = $this->rateIsUnknown;

        return $converter;
    }

    /** The converter of one order's amounts. */
    public function forOrder(?Order $order): self
    {
        $recorded = CurrencyCode::canonical($order?->currency_code);

        return $recorded === null || !self::followsTheOrder()
            ? $this
            : $this->storedIn(code: $recorded, rateIsUnknown: (float) $order->currency_rate !== self::STATED_AS_STORED);
    }

    /** The converter of one market's goods, for an amount that belongs to no order yet: the money an order of that market would record. */
    public function forMarket(?string $country): self
    {
        $recorded = $country !== null && self::followsTheOrder() ? CurrencyCode::canonical($this->markets->currencyToBeRecorded($country)) : null;

        return $recorded === null ? $this : $this->storedIn(code: $recorded);
    }

    private static function followsTheOrder(): bool
    {
        return WhatACourierIsPaidIn::rule() === WhatACourierIsPaidIn::THE_ORDERS_MARKET;
    }

    private function storedIn(string $code, bool $rateIsUnknown = false): self
    {
        $converter = clone $this;
        $converter->storedIn = $code;
        $converter->rateIsUnknown = $rateIsUnknown;

        return $converter;
    }

    /** How many decimals the currency a provider is paid in has: two for the riyal, three for the dinar and the rial. */
    public function decimals(): int
    {
        return $this->currencies->decimalsOf($this->code());
    }

    /** The ISO code the amounts are answered in. Never the store's own spelling of it ("KSA" for this store's riyal). */
    public function code(): string
    {
        return $this->storedIn ?? CurrencyCode::provider();
    }

    public function fromStored(float|int|string|null $stored): ?float
    {
        $amount = (float) $stored;

        if ($this->storedIn !== null) {
            return $this->rateIsUnknown ? null : round($amount, $this->decimals(), PHP_ROUND_HALF_UP);
        }

        $target = $this->code();

        if ($this->rates->model() === 'multi_currency') {
            $usd = $this->rates->rate('USD');
            $targetRate = $this->rates->rate($target);
            if ($usd === null || $usd <= 0.0 || $targetRate === null || $targetRate <= 0.0) {
                return null;
            }
            $amount = $amount * ($targetRate / $usd);
        } elseif (CurrencyCode::canonical($this->rates->defaultCode()) !== $target) {
            return null;
        }

        return round($amount, $this->decimals(), PHP_ROUND_HALF_UP);
    }

    /**
     * The inverse of fromStored(): an amount in the provider currency as the platform would STORE it.
     * Used only when a provider's price becomes one of our own (an imported product's price).
     */
    public function toStored(float|int|string|null $providerAmount): ?float
    {
        $amount = (float) $providerAmount;

        if ($this->storedIn !== null) {
            return $this->rateIsUnknown ? null : $amount;
        }

        $target = $this->code();

        if ($this->rates->model() === 'multi_currency') {
            $usd = $this->rates->rate('USD');
            $targetRate = $this->rates->rate($target);
            if ($usd === null || $usd <= 0.0 || $targetRate === null || $targetRate <= 0.0) {
                return null;
            }

            return $amount * ($usd / $targetRate);
        }

        return CurrencyCode::canonical($this->rates->defaultCode()) === $target ? $amount : null;
    }
}
