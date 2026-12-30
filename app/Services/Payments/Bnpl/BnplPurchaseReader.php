<?php

namespace App\Services\Payments\Bnpl;

use App\Services\Payments\BasketAPaymentStartedWith;
use App\Services\Payments\PricesAPaymentStartedWith;
use App\Models\Cart;
use App\Models\PaymentRequest;
use App\Models\ShippingAddress;
use App\Models\User;
use App\Services\Address\AddressCountry;
use App\Services\Address\AddressSnapshot;
use App\Services\Checkout\BundleOffers;
use App\Services\Checkout\WhatTheCustomerPays;
use App\Services\Identity\CustomerPhone;
use App\Services\Payments\PaymentSettlementScope;
use App\Services\Storefront\PaymentStorefront;
use App\Services\Storefront\StorefrontCurrency;
use App\Utils\CartManager;
use App\Utils\OrderManager;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Closure;

/**
 * The purchase one stored payment is for, read the way its order will be (D2-09).
 *
 * A provider that lends the money decides on the goods, the person and the address, so what it is shown has to be what will be sold. The
 * basket is therefore read exactly as the payment's success hook reads it to build the order: in the storefront the payment was started in,
 * for the payer the payment names and nobody the request names, at the address the payment records, through
 * {@see OrderManager::processOrderGenerateData()}, which prices, discounts and taxes the lines of every order.
 *
 * **And its total has to be the stored amount.** A payment address can be opened again an hour later, by when the basket may hold something
 * else. A provider would be shown goods that do not cost what it is asked to pay for, and the order built afterwards would not be the one
 * anybody agreed to, so such a payment is not started: the customer goes through the checkout again, which writes a payment for the basket
 * as it is now.
 *
 * Nothing is built here, so the shopper's session and the request are given back as they were. The settlement this borrows its payer from
 * uses a coupon up, which is right once an order has it and would lose it to a customer who comes back unpaid.
 */
final class BnplPurchaseReader
{
    public const BASKET_CHANGED = 'the_basket_is_no_longer_the_one_this_payment_was_started_for';

    public const NOBODY_NAMED = 'the_payment_names_no_person_a_provider_could_decide_about';

    public function __construct(private readonly StorefrontCurrency $currencies)
    {
    }

    /** The purchase, or the reason there is none that may be shown to a provider. */
    public function of(PaymentRequest $payment, BnplStoredPayment $asked): BnplPurchase|string
    {
        $recorded = json_decode((string) $payment->additional_data, true) ?: [];

        return PaymentStorefront::within(
            additionalData: $recorded,
            callback: fn (): BnplPurchase|string => $this->leavingTheRequestAsItWas(fn (): BnplPurchase|string => $this->read($recorded, $asked)),
        );
    }

    /** @param array<string, mixed> $recorded what the payment recorded when it was started */
    private function read(array $recorded, BnplStoredPayment $asked): BnplPurchase|string
    {
        $payer = $this->registeredPayerOf($recorded);
        $guestId = $payer === null ? $this->guestOf($recorded) : null;
        $asTheHookAsks = [
            'customer_id' => $payer?->id ?? $guestId,
            'is_guest' => $recorded['is_guest'] ?? 0,
            'guest_id' => $guestId,
            'payment_request_from' => $recorded['payment_mode'] ?? 'web',
        ];
        request()->merge($asTheHookAsks + ['user' => $payer]);

        $basket = BasketAPaymentStartedWith::ofThePayment(additionalData: $recorded);
        if ($basket?->stillStands() === false) {
            return self::BASKET_CHANGED;
        }

        $settlement = new PaymentSettlementScope(
            registeredPayer: $payer,
            guestId: $guestId,
            addressId: $recorded['address_id'] ?? null,
            billingAddressId: $recorded['billing_address_id'] ?? null,
            newCustomer: null,
            bundleOffers: $recorded[BundleOffers::KEPT_WITH_A_PAYMENT_AS] ?? [],
            prices: new PricesAPaymentStartedWith(lines: $recorded[PricesAPaymentStartedWith::KEPT_WITH_A_PAYMENT_AS] ?? []),
            basket: $basket,
        );
        $sellers = $settlement->run(static fn (): array => OrderManager::processOrderGenerateData(data: [
            'coupon_code' => $recorded['coupon_code'] ?? null,
            'address_id' => $recorded['address_id'] ?? null,
            'billing_address_id' => $recorded['billing_address_id'] ?? null,
            'requestObj' => $asTheHookAsks,
        ]));

        $total = $this->inTheMoneyOf($asked->currency, WhatTheCustomerPays::ofTheOrders($sellers));
        if ($sellers === [] || !$asked->isWhatWasRequested(amount: $total, currency: $asked->currency)) {
            return self::BASKET_CHANGED;
        }

        $address = $this->addressOf($recorded);
        $customer = $this->customerOf($payer, $address);

        return $customer === null ? self::NOBODY_NAMED : new BnplPurchase(
            lines: $this->linesOf($sellers, $asked->currency),
            customer: $customer,
            deliveryAddress: $this->isDelivered($sellers) ? $this->deliveryTo($address) : null,
        );
    }

    /** @param array<string, mixed> $recorded */
    private function registeredPayerOf(array $recorded): ?User
    {
        return isset($recorded['is_guest']) && (int) $recorded['is_guest'] === 0 ? User::find($recorded['customer_id'] ?? null) : null;
    }

    /**
     * The guest whose basket it is. A website guest's id is not on the payment, and the address keeps the one the basket was made under.
     *
     * @param array<string, mixed> $recorded
     */
    private function guestOf(array $recorded): int|string|null
    {
        return ($recorded['customer_id'] ?? null) ?: $this->addressOf($recorded)?->customer_id;
    }

    /** @param array<string, mixed> $recorded */
    private function addressOf(array $recorded): ?ShippingAddress
    {
        return ShippingAddress::find($recorded['address_id'] ?? null) ?? ShippingAddress::find($recorded['billing_address_id'] ?? null);
    }

    /** The account's own name and contact, or, for a guest, the ones on the address. Null where that leaves nobody to decide about. */
    private function customerOf(?User $payer, ?ShippingAddress $address): ?BnplCustomer
    {
        $name = trim($payer === null ? (string) $address?->contact_person_name : $payer->f_name . ' ' . $payer->l_name);
        $phone = trim((string) ($payer ?? $address)?->phone);
        $email = trim((string) ($payer ?? $address)?->email);

        return $name === '' || $phone === '' ? null : new BnplCustomer(
            name: $name,
            // A provider writes to this number before it lends, and to nobody where it cannot tell the country of it.
            phone: CustomerPhone::canonical($phone) ?? $phone,
            email: $email === '' ? null : $email,
            registeredSince: $payer?->created_at?->toDateTimeImmutable(),
        );
    }

    private function deliveryTo(?ShippingAddress $address): ?BnplDeliveryAddress
    {
        if ($address === null) {
            return null;
        }

        $asAnOrderKeepsIt = AddressSnapshot::build($address);

        return new BnplDeliveryAddress(
            line: AddressSnapshot::streetLine($asAnOrderKeepsIt),
            city: AddressSnapshot::cityName($asAnOrderKeepsIt),
            region: AddressSnapshot::regionName($asAnOrderKeepsIt),
            postalCode: AddressSnapshot::zip($asAnOrderKeepsIt),
            country: AddressCountry::anyCountryIsoCode($address->country),
        );
    }

    /** @param list<array<string, mixed>> $sellers */
    private function isDelivered(array $sellers): bool
    {
        return collect($sellers)->pluck('cart_list')->flatten()->contains(static fn (Cart $item): bool => $item->product_type !== 'digital');
    }

    /**
     * @param list<array<string, mixed>> $sellers the basket, one entry per seller, as the order writer is given it
     *
     * @return list<BnplPurchaseLine>
     */
    private function linesOf(array $sellers, string $currency): array
    {
        $taxConfig = OrderManager::getTaxSystemType();
        $taxIsIncluded = !empty($taxConfig['is_included']);
        $lines = [];

        foreach ($sellers as $seller) {
            $items = collect($seller['cart_list'])->keyBy('id');

            foreach ($seller['applied_tax_cart_list'] as $line) {
                $item = $items[$line['cart_id']];
                $taxInside = $taxIsIncluded ? CartManager::getIncludedTaxAmount(
                    product: $item->product,
                    taxConfig: $taxConfig,
                    totalDiscountedPrice: $line['total_discounted_price'],
                    appliedDiscountedAmount: $line['applied_discounted_amount'],
                ) : 0;

                $lines[] = new BnplPurchaseLine(
                    name: (string) $item->name,
                    quantity: (int) $line['quantity'],
                    unitAmount: $this->inTheMoneyOf($currency, $line['discounted_price']),
                    taxAmount: $this->inTheMoneyOf($currency, $line['applied_tax_amount'] + $taxInside),
                    taxIsIncluded: $taxIsIncluded,
                    reference: (string) ($item->product?->code ?: $item->product_id),
                    category: $item->product?->category?->name,
                    isDelivered: $item->product_type !== 'digital',
                );
            }
        }

        return $lines;
    }

    /** A stored figure in the money of the payment, converted by the very function that turned the basket's total into the stored amount. */
    private function inTheMoneyOf(string $currency, float|int|string $stored): string
    {
        $amount = getWebConfig(name: 'currency_model') === 'multi_currency'
            ? usdToAnotherCurrencyConverter(currencyCode: $currency, amount: $stored)
            : $stored;

        return (string) BigDecimal::of((string) $amount)->toScale($this->currencies->decimalsOf($currency), RoundingMode::HALF_UP);
    }

    private function leavingTheRequestAsItWas(Closure $reading): BnplPurchase|string
    {
        $session = session()->all();
        $input = request()->all();

        try {
            return $reading();
        } finally {
            session()->flush();
            session()->put($session);
            request()->replace($input);
        }
    }
}
