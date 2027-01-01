<?php

namespace App\Services\Payments\Doors;

use App\Enums\Payments\PaymentChannel;
use App\Models\Order;
use App\Models\ShippingAddress;
use App\Services\Payments\CheckoutCurrency;
use App\Services\Payments\Engine\Data\PaymentContext;
use App\Services\Payments\Engine\Sellers\WhoSells;
use App\Services\Shipping\DestinationCountryCode;
use App\Services\Storefront\StorefrontCurrency;

/**
 * What a payment is chosen for, at each place of the shop where somebody is about to pay. Everything in it is worked out here, from the basket, the order
 * and the request's market; a customer names a gateway and nothing else.
 */
final readonly class ContextOfADoor
{
    public function __construct(
        private WhoSells $sellers,
        private StorefrontCurrency $currencies,
    ) {
    }

    /** The market being shopped in, whether or not something bound one for this request. */
    public function market(): string
    {
        return $this->sellers->marketServed();
    }

    public function marketOfTheOrder(Order $order): string
    {
        return $this->sellers->marketOf(order: $order);
    }

    /**
     * @param float|null $amount as the shop keeps money, before it is turned into the customer's currency; null while there is nothing to pay yet
     * @param list<int>|null $goods the products paid for, none for money that goes to a wallet, null where nobody knows them yet
     */
    public function here(PaymentChannel $channel, ?float $amount, ?string $shoppingIn, int|string|null $addressId = null, ?array $goods = null): PaymentContext
    {
        $currency = CheckoutCurrency::forOrder(shoppingIn: $shoppingIn);
        $market = $this->market();

        return new PaymentContext(
            market: $market,
            company: $this->sellers->in(market: $market),
            currency: $currency,
            amount: $this->written(amount: $amount, currency: $currency),
            channel: $channel,
            deliverTo: $addressId ? DestinationCountryCode::of(ShippingAddress::query()->whereKey($addressId)->value('country')) : null,
            goods: $goods,
            site: self::siteOf(channel: $channel),
        );
    }

    /** What an order that was changed still owes, in the market it was sold in, wherever the customer stands now. */
    public function ofTheOrder(Order $order, PaymentChannel $channel, ?string $shoppingIn): PaymentContext
    {
        $currency = CheckoutCurrency::forOrder(shoppingIn: $shoppingIn);
        $market = $this->marketOfTheOrder($order);
        $address = $order->shipping_address_data;

        return new PaymentContext(
            market: $market,
            company: $this->sellers->of(order: $order),
            currency: $currency,
            amount: $this->written(amount: (float) $order->edit_due_amount, currency: $currency),
            channel: $channel,
            deliverTo: DestinationCountryCode::of(data_get($address, 'country')),
            order: $order->id === null ? null : (int) $order->id,
            site: self::siteOf(channel: $channel),
        );
    }

    /** An amount somebody typed in their own currency, as the wallet is filled up with. */
    public function ofATypedAmount(PaymentChannel $channel, string $typed, ?string $shoppingIn): PaymentContext
    {
        $context = $this->here(channel: $channel, amount: null, shoppingIn: $shoppingIn);

        return new PaymentContext(
            market: $context->market,
            company: $context->company,
            currency: $context->currency,
            amount: $this->inPlacesOf(amount: (float) $typed, currency: $context->currency),
            channel: $channel,
            goods: [],
            site: $context->site,
        );
    }

    public function addressOf(mixed $addressId, int|string|null $customerId, bool $isGuest): ?int
    {
        return $addressId && $customerId
            ? ShippingAddress::query()->whereKey($addressId)->where(['customer_id' => $customerId, 'is_guest' => (int) $isGuest])->value('id')
            : null;
    }

    /** The domain the customer stands in, as the start of the payment tells it to the engine too. */
    private static function siteOf(PaymentChannel $channel): ?string
    {
        return $channel === PaymentChannel::WEB ? request()->getHost() : null;
    }

    private function written(?float $amount, string $currency): ?string
    {
        if ($amount === null) {
            return null;
        }

        return $this->inPlacesOf(
            amount: (float) (getWebConfig(name: 'currency_model') === 'multi_currency' ? usdToAnotherCurrencyConverter(currencyCode: $currency, amount: $amount) : $amount),
            currency: $currency,
        );
    }

    private function inPlacesOf(float $amount, string $currency): string
    {
        return number_format(num: $amount, decimals: $this->currencies->decimalsWrittenIn($currency), decimal_separator: '.', thousands_separator: '');
    }
}
