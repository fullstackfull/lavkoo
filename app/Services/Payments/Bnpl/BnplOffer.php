<?php

namespace App\Services\Payments\Bnpl;

use App\Models\Setting;
use App\Services\Payments\CheckoutCurrency;
use App\Services\Storefront\StorefrontCatalog;
use Illuminate\Support\Collection;

/**
 * Which pay-later methods one order is offered: on the page that lists the ways of paying, and again when the customer presses one (D2-09,
 * first criterion).
 *
 * {@see BnplEligibility} answers for a market, a currency and an amount; this knows which market, currency and amount an order has. The
 * currency is the one the ORDER's own money is written in ({@see CheckoutCurrency}), so an order that would be charged in another one, because
 * the gateway does not take the order's, is not offered the method at all: what is promised later has to be what was bought.
 *
 * With the switch off nothing here asks anything: the page's list is not touched and every payment goes on as it was.
 */
final class BnplOffer
{
    public function __construct(private readonly BnplMode $mode, private readonly BnplEligibility $eligibility)
    {
    }

    /**
     * The methods this order may be paid later with, as rows the payment page draws beside the platform's own gateways. These gateways have no
     * row of their own in the platform's settings, because the account is a company's; so the row is made here and is never saved.
     *
     * @param float $amount the order's total as the basket has it, before it is converted into the currency it is charged in
     *
     * @return Collection<int, Setting>
     */
    public function rowsFor(float $amount): Collection
    {
        if (!$this->mode->isOn()) {
            return collect();
        }

        $currency = CheckoutCurrency::forOrder(shoppingIn: session('currency_code'));
        $charged = getWebConfig(name: 'currency_model') === 'multi_currency'
            ? usdToAnotherCurrencyConverter(currencyCode: $currency, amount: $amount)
            : $amount;

        return collect($this->mode->gateways())
            ->filter(fn (string $gateway): bool => $this->isOffered(gateway: $gateway, currency: $currency, amount: $charged))
            ->map(fn (string $gateway): Setting => new Setting(['key_name' => $gateway, 'mode' => $this->mode->environment(), 'is_active' => 1]))
            ->values();
    }

    /** Must this payment be refused before it is written? Never for a gateway of any other kind, which this does not judge. */
    public function refusesToTake(string $gateway, string $chargedIn, float|string $amount, ?string $shoppingIn): bool
    {
        if (!$this->mode->concerns($gateway)) {
            return false;
        }

        return $chargedIn !== CheckoutCurrency::forOrder(shoppingIn: $shoppingIn)
            || !$this->isOffered(gateway: $gateway, currency: $chargedIn, amount: $amount);
    }

    /** Asked about the very figure the payment's row will be read at when it is started, which is the one the provider is asked for. */
    private function isOffered(string $gateway, string $currency, float|string $amount): bool
    {
        $asked = new BnplStoredPayment((object) ['payment_amount' => $amount, 'currency_code' => $currency]);

        return $this->eligibility->offers($gateway, (string) StorefrontCatalog::country(), $asked->currency, $asked->amount);
    }
}
