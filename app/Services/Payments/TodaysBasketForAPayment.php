<?php

namespace App\Services\Payments;

use App\Models\Cart;
use App\Models\PaymentFollowUp;
use App\Models\PaymentRequest;
use App\Models\ShippingAddress;
use App\Models\User;
use App\Services\Checkout\BundleOffers;
use App\Services\Checkout\WhatTheCustomerPays;
use App\Services\Storefront\PaymentStorefront;
use App\Utils\CartManager;
use App\Utils\OrderManager;
use Illuminate\Support\Collection;

/**
 * For a paid payment that kept no basket: what its customer has in the basket today, as a hint for whoever looks at the case, and the order of it once
 * that person has seen the goods and said yes. What was seen is what is ordered: it is kept with the payment first, as a payment keeps its basket when it
 * starts, and a basket that changed since is refused.
 */
final readonly class TodaysBasketForAPayment
{
    public function __construct(private HookOfASettledPayment $hook, private WhatWasPaidMatchesTheOrder $money)
    {
    }

    public function mayBeOrderedFor(PaymentFollowUp $case): bool
    {
        $payment = $case->payment;

        return $case->state === PaymentFollowUp::UNBUILT && $payment !== null && (int) $payment->is_paid === 1 && PaymentThatKeptNoBasket::isOne(payment: $payment);
    }

    /** @return array{goods: list<array{name: string, quantity: int}>, worth: float, seen: string}|null what is chosen in the basket now, what it is worth in the money that was paid, and the mark to order it by; null for an empty basket. Reads only. */
    public function of(PaymentRequest $payment): ?array
    {
        $lines = $this->asThePayer(payment: $payment, do: static fn (): Collection => Cart::query()
            ->whereIn('cart_group_id', CartManager::get_cart_group_ids(type: 'checked'))
            ->where('is_checked', 1)
            ->whereHas('product', static fn ($product) => $product->active())
            ->with('product')
            ->orderBy('id')
            ->get());

        return $lines->isEmpty() ? null : [
            'goods' => $lines->map(static fn (Cart $line): array => ['name' => (string) ($line->product?->name ?? $line->name), 'quantity' => (int) $line->quantity])->all(),
            'worth' => $this->money->inTheMoneyOfThePayment(
                stored: (float) $lines->sum(static fn (Cart $line): float => ($line->price - $line->discount) * $line->quantity),
                currencyCode: $payment->currency_code,
            ),
            'seen' => $this->markOf(lines: $lines),
        ];
    }

    /** @return bool whether the basket was the one that was seen, and was given to the payment; the order, or why there is none, then stands in the case */
    public function order(PaymentRequest $payment, string $seen): bool
    {
        $kept = json_decode((string) $payment->additional_data, true) ?: [];
        $groups = $this->asThePayer(payment: $payment, do: fn (array $payer): array => OrderManager::processOrderGenerateData(data: [
            'coupon_code' => $kept['coupon_code'] ?? '',
            'address_id' => $kept['address_id'] ?? null,
            'billing_address_id' => $kept['billing_address_id'] ?? null,
            'requestObj' => $payer,
        ]));
        if ($groups === [] || !hash_equals($this->markOf(lines: collect($groups)->pluck('cart_list')->flatten(1)->sortBy('id')), $seen)) {
            return false;
        }

        $basket = BasketAPaymentStartedWith::toKeep(
            groups: $groups,
            charged: $this->money->inTheMoneyOfThePayment(stored: WhatTheCustomerPays::ofTheOrders($groups), currencyCode: $payment->currency_code),
            shippingAddressId: $kept['address_id'] ?? null,
            billingAddressId: $kept['billing_address_id'] ?? null,
        );
        $isKept = PaymentRequest::query()->where(['id' => $payment->id, 'additional_data' => $payment->additional_data])
            ->update(['additional_data' => json_encode([BasketAPaymentStartedWith::KEPT_WITH_A_PAYMENT_AS => $basket] + $kept)]) === 1;
        if ($isKept) {
            $this->hook->run(payment: $payment->refresh());
        }

        return $isKept;
    }

    /** @param callable(array<string, mixed>): mixed $do what is done in the storefront of the payment and with its payer, whoever is signed in */
    private function asThePayer(PaymentRequest $payment, callable $do): mixed
    {
        $kept = json_decode((string) $payment->additional_data, true) ?: [];
        $payer = isset($kept['is_guest']) && (int) $kept['is_guest'] === 0 ? User::query()->find($kept['customer_id'] ?? null) : null;
        // The address of a guest keeps the id the basket was made under.
        $guestId = $payer !== null ? null : (($kept['customer_id'] ?? null) ?: ShippingAddress::query()->where('is_guest', 1)->whereKey($kept['address_id'] ?? null)->value('customer_id'));
        $scope = new PaymentSettlementScope(
            registeredPayer: $payer,
            guestId: $guestId,
            addressId: $kept['address_id'] ?? null,
            billingAddressId: $kept['billing_address_id'] ?? null,
            newCustomer: null,
            bundleOffers: $kept[BundleOffers::KEPT_WITH_A_PAYMENT_AS] ?? [],
            prices: new PricesAPaymentStartedWith(lines: $kept[PricesAPaymentStartedWith::KEPT_WITH_A_PAYMENT_AS] ?? []),
        );
        $asked = ['customer_id' => $payer?->id ?? $guestId, 'is_guest' => $kept['is_guest'] ?? 0, 'guest_id' => $guestId, 'payment_request_from' => $kept['payment_mode'] ?? 'web', 'user' => $payer];

        return PaymentStorefront::ofThePayment(payment: $payment, callback: static fn (): mixed => $scope->run(static fn (): mixed => $do($asked)));
    }

    /** @param Collection<int, Cart> $lines in the order of their ids */
    private function markOf(Collection $lines): string
    {
        return hash('sha256', (string) json_encode($lines->map(static fn (Cart $line): array => [(int) $line->id, (int) $line->product_id, (string) $line->variant, (int) $line->quantity])->values()->all()));
    }
}
