<?php

namespace App\Services\Payments\Bnpl;

use App\Models\Setting;
use App\Services\Payments\CheckoutCurrency;
use App\Services\Payments\PayPlans\MarksOfTheProviders;
use App\Services\Storefront\StorefrontCatalog;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * Which pay-later methods one order is offered: on the page that lists the ways of paying, and again when the customer presses one (D2-09,
 * first criterion). The customer app is told them before there is an order, each with the amounts it is for ({@see forTheApp()}).
 *
 * {@see BnplEligibility} answers for a market, a currency and an amount; this knows which market, currency and amount an order has. The
 * currency is the one the ORDER's own money is written in ({@see CheckoutCurrency}), so an order that would be charged in another one, because
 * the gateway does not take the order's, is not offered the method at all: what is promised later has to be what was bought.
 *
 * With the switch off nothing here asks anything: the page's list is not touched and every payment goes on as it was.
 */
final class BnplOffer
{
    public function __construct(
        private readonly BnplMode $mode,
        private readonly BnplEligibility $eligibility,
        private readonly BnplAmountRange $range,
        private readonly ChosenByTheEngine $engine,
        private readonly MarksOfTheProviders $marks,
    ) {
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
            ->pipe(fn (Collection $offered): Collection => $this->asRows(gateways: $offered->values()->all()));
    }

    /**
     * @param list<string> $gateways
     * @return Collection<int, Setting>
     */
    private function asRows(array $gateways): Collection
    {
        $pictures = $this->marks->filesOf(gateways: $gateways);

        return collect($gateways)->map(fn (string $gateway): Setting => new Setting([
            'key_name' => $gateway,
            'mode' => $this->mode->environment(),
            'is_active' => 1,
            ...isset($pictures[$gateway]) ? ['additional_data' => json_encode(['gateway_title' => Str::headline($gateway), 'gateway_image' => $pictures[$gateway]])] : [],
        ]));
    }

    /**
     * The methods this storefront's orders may be paid later with, in the shape of the platform's own list for the app and with the smallest and the
     * largest order each provider takes here. The app asks before there is an order, so leaving a method off an order it is not for is done there;
     * and whatever it starts is judged whole by {@see refusesToTake()}, as every start is.
     *
     * @return Collection<int, object> key_name, additional_datas, currency, minimum, maximum
     */
    public function forTheApp(): Collection
    {
        $country = (string) StorefrontCatalog::country();
        $currency = CheckoutCurrency::forOrder(shoppingIn: session('currency_code'));

        $gateways = $this->mode->isOn() ? $this->mode->gateways() : [];
        $pictures = $this->marks->filesOf(gateways: $gateways);

        return collect($gateways)
            ->filter(fn (string $gateway): bool => $this->engine->governs(gateway: $gateway)
                ? $this->engine->offerOf(gateway: $gateway, currency: $currency, amount: null) !== null
                : $this->eligibility->refusalFor($gateway, $country, $currency, amount: null) === null)
            ->map(fn (string $gateway): object => (object) [
                'key_name' => $gateway,
                'additional_datas' => ['gateway_title' => Str::headline($gateway), 'gateway_image' => $pictures[$gateway] ?? ''],
                'currency' => $currency,
                ...($this->engine->governs(gateway: $gateway)
                    ? $this->engine->limitsOf(gateway: $gateway, currency: $currency)
                    : (array) $this->range->recorded($gateway, $country, $currency)),
            ])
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

        if ($this->engine->governs(gateway: $gateway)) {
            return $this->engine->offerOf(gateway: $gateway, currency: $asked->currency, amount: $asked->amount) !== null;
        }

        return $this->eligibility->offers($gateway, (string) StorefrontCatalog::country(), $asked->currency, $asked->amount);
    }
}
