<?php

namespace App\Services\Payments;

use App\Exceptions\PaidBasketCannotBeOrderedException;
use App\Models\Cart;
use App\Models\PaymentRequest;
use App\Models\Product;
use App\Services\Checkout\WhatTheCustomerPays;
use App\Services\DiscountShares\DiscountTerms;
use App\Utils\OrderManager;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * The basket the amount of a payment was worked out from, kept with the payment: what was paid for is what is ordered.
 *
 * The amount is fixed when the payment starts and the order is written when the gateway answers, minutes or days later, by when the basket may hold
 * something else, cost something else or be gone. So the groups {@see OrderManager::processOrderGenerateData()} answered then are kept as they
 * were -- lines, quantities, prices, discounts, taxes, delivery, coupon -- with a copy of both addresses, and are handed back in the same shape.
 *
 * What the customer put into the basket afterwards stays there for the next order ({@see takeFrom()}).
 */
final readonly class BasketAPaymentStartedWith
{
    public const KEPT_WITH_A_PAYMENT_AS = 'basket';

    /** The number is raised when the shape below changes, and a payment kept under another one is settled like one that kept none. */
    private const SHAPE = 1;

    /** Set where a person looked at the order the customer has besides and wants this one written as well. */
    private const ORDERED_ALL_THE_SAME = 'ordered_all_the_same';

    /** @param array<string, mixed> $kept */
    private function __construct(private array $kept)
    {
    }

    /**
     * @param iterable<array<string, mixed>> $groups what processOrderGenerateData() answered
     * @param float|string $charged the amount the gateway is asked for, in its own currency
     * @return array<string, mixed>
     */
    public static function toKeep(iterable $groups, float|string $charged, int|string|null $shippingAddressId, int|string|null $billingAddressId): array
    {
        return [
            'shape' => self::SHAPE,
            'started_at' => now()->toDateTimeString(),
            'total' => WhatTheCustomerPays::ofTheOrders($groups),
            'charged' => (float) $charged,
            'groups' => collect($groups)->map(static fn (array $group): array => [
                'cart_list' => collect($group['cart_list'])->map(self::lineToKeep(...))->values()->all(),
                'shipping_address_id' => $shippingAddressId ?: 0,
                'billing_address_id' => $billingAddressId ?: 0,
                'shipping_address_data' => OrderManager::getOrderAddressSnapshot(addressId: $shippingAddressId),
                'billing_address_data' => OrderManager::getOrderAddressSnapshot(addressId: $billingAddressId ?: $shippingAddressId),
            ] + $group)->values()->all(),
        ];
    }

    /** @param array<string, mixed> $additionalData what the payment recorded when it started */
    public static function ofThePayment(array $additionalData): ?self
    {
        $kept = $additionalData[self::KEPT_WITH_A_PAYMENT_AS] ?? null;

        return is_array($kept) && ($kept['shape'] ?? null) === self::SHAPE && ($kept['groups'] ?? []) !== [] ? new self(kept: $kept) : null;
    }

    /** A person has decided that this basket is ordered although the customer has another order for it. */
    public static function orderAllTheSame(PaymentRequest $payment): void
    {
        $additionalData = json_decode((string) $payment->additional_data, true) ?: [];
        if (self::ofThePayment(additionalData: $additionalData) === null) {
            return;
        }

        $additionalData[self::KEPT_WITH_A_PAYMENT_AS][self::ORDERED_ALL_THE_SAME] = true;
        $payment->additional_data = json_encode($additionalData);
        $payment->save();
    }

    /**
     * The groups the order is written from, each line with its product as it is in the shop now. A product that was taken off sale meanwhile is still sold:
     * it is paid for.
     *
     * @return list<array<string, mixed>>
     *
     * @throws PaidBasketCannotBeOrderedException where a product is gone altogether
     */
    public function groups(): array
    {
        $products = Product::query()->whereIn('id', $this->lines()->pluck('product_id')->unique())->get()->keyBy('id');

        return array_map(static fn (array $group): array => [
            'cart_list' => collect($group['cart_list'])->map(static fn (array $line): Cart => self::readBack(
                kept: $line,
                product: $products->get($line['row']['product_id']) ?? throw new PaidBasketCannotBeOrderedException(PaidBasketCannotBeOrderedException::PRODUCT_GONE),
            )),
        ] + $group, $this->kept['groups']);
    }

    /** What the product alone took off one unit when the payment started; what a set took off is beside it on the line. */
    public function discountOfOneUnit(Cart $line): float
    {
        return (float) $line->discount - ($line->bundleDiscount > 0 ? $line->bundleDiscount / max((int) $line->quantity, 1) : 0);
    }

    /** What a stored amount of these orders is in the money the gateway was asked for, by what the whole basket was charged at. Null for a basket that cost nothing. */
    public function inTheMoneyCharged(float $stored): ?float
    {
        return $this->kept['total'] > 0 ? $stored * $this->kept['charged'] / $this->kept['total'] : null;
    }

    /**
     * Whether the customer has bought this basket another way since the payment began: with cash because the page did not answer, or with a second payment.
     * Then a second order is not what they paid for, and a person decides. Only lines that are not in the basket any more are looked for, so an order for
     * something else, or for more of the same, stands in the way of nothing.
     *
     * Asked with the lines of the basket held, by locking reads of the orders and of their lines, so that an order written a moment ago is seen.
     *
     * @param array<string, mixed> $payer what getCustomerInfoForOrder() worked out
     */
    public function wasOrderedAnotherWay(array $payer): bool
    {
        if (!empty($this->kept[self::ORDERED_ALL_THE_SAME])) {
            return false;
        }

        $gone = $this->linesNotInTheBasket();
        $payers = collect([
            ['customer_id' => $payer['customer_id'] ?? null, 'is_guest' => empty($payer['is_guest']) ? 0 : 1],
            ['customer_id' => $payer['guest_id'] ?? null, 'is_guest' => 1],
        ])->filter(static fn (array $who): bool => !empty($who['customer_id']));

        if ($gone->isEmpty() || $payers->isEmpty()) {
            return false;
        }

        $orders = DB::table('orders')
            ->where(static fn ($query) => $payers->each(static fn (array $who) => $query->orWhere(static fn ($one) => $one->where($who))))
            ->where('created_at', '>=', $this->kept['started_at'])
            ->where('order_status', '!=', 'canceled')
            ->sharedLock()
            ->pluck('id');

        return $orders->isNotEmpty() && DB::table('order_details')
            ->whereIn('order_id', $orders)
            ->whereIn('product_id', $gone->pluck('product_id'))
            ->sharedLock()
            ->get(['product_id', 'variant'])
            ->contains(static fn (object $sold): bool => $gone->contains(static fn (array $line): bool => self::isTheSameThing(line: $line, other: $sold)));
    }

    /** Whether every line stands in the basket as it was. Asked before any money is taken: whoever changed their basket meanwhile starts a new payment. */
    public function stillStands(): bool
    {
        $now = $this->linesNow();

        return $this->lines()->every(static function (array $line) use ($now): bool {
            $row = $now->get($line['id']);

            return $row !== null && (int) $row->quantity === (int) $line['quantity'] && self::isTheSameThing(line: $line, other: $row);
        });
    }

    /** Takes what was ordered out of the basket and leaves the rest: a line that was added later, and the units a line has grown by. */
    public function takeFromTheBasket(): void
    {
        $now = $this->linesNow();

        foreach ($this->lines() as $line) {
            $row = $now->get($line['id']);
            if ($row === null || !self::isTheSameThing(line: $line, other: $row)) {
                continue;
            }

            $left = (int) $row->quantity - (int) $line['quantity'];
            $left > 0
                ? DB::table('carts')->where('id', $row->id)->update(['quantity' => $left, 'updated_at' => now()])
                : DB::table('carts')->where('id', $row->id)->delete();
        }
    }

    /** @return list<string> the groups of the basket that hold nothing any more, whose choice of delivery goes with them */
    public function groupsWithNothingLeft(): array
    {
        $groups = array_values(array_unique(array_column($this->kept['groups'], 'cart_group_id')));

        return array_values(array_diff($groups, DB::table('carts')->whereIn('cart_group_id', $groups)->distinct()->pluck('cart_group_id')->all()));
    }

    /** @return Collection<int, array<string, mixed>> the rows of the basket as they were */
    public function lines(): Collection
    {
        return collect($this->kept['groups'])->pluck('cart_list')->flatten(1)->pluck('row');
    }

    /** @return Collection<int, array<string, mixed>> the lines that are gone, that hold fewer units than were paid for, or that hold another thing now */
    private function linesNotInTheBasket(): Collection
    {
        $now = $this->linesNow();

        return $this->lines()->filter(static function (array $line) use ($now): bool {
            $row = $now->get($line['id']);

            return $row === null || (int) $row->quantity < (int) $line['quantity'] || !self::isTheSameThing(line: $line, other: $row);
        })->values();
    }

    /** @return Collection<int, object> */
    private function linesNow(): Collection
    {
        return DB::table('carts')->whereIn('id', $this->lines()->pluck('id'))->orderBy('id')->lockForUpdate()->get(['id', 'product_id', 'variant', 'quantity'])->keyBy('id');
    }

    /** @param array<string, mixed> $line */
    private static function isTheSameThing(array $line, object $other): bool
    {
        return (int) $line['product_id'] === (int) $other->product_id && (string) ($line['variant'] ?? '') === (string) ($other->variant ?? '');
    }

    /** @return array{row: array<string, mixed>, saved_by_sets: list<array{discount: float, terms: array<string, mixed>|null}>} */
    private static function lineToKeep(Cart $line): array
    {
        return [
            'row' => $line->getAttributes(),
            'saved_by_sets' => array_map(static fn (array $set): array => [
                'discount' => $set['discount'],
                'terms' => $set['terms']?->toArray(),
            ], $line->savingsOfItsSets),
        ];
    }

    /** @param array{row: array<string, mixed>, saved_by_sets: list<array{discount: float, terms: array<string, mixed>|null}>} $kept */
    private static function readBack(array $kept, Product $product): Cart
    {
        $line = (new Cart())->newFromBuilder($kept['row'])->setRelation('product', $product);
        $line->savingsOfItsSets = array_map(static fn (array $set): array => [
            'discount' => (float) $set['discount'],
            'terms' => $set['terms'] === null ? null : DiscountTerms::readBack($set['terms']),
        ], $kept['saved_by_sets']);
        $line->bundleDiscount = (float) array_sum(array_column($line->savingsOfItsSets, 'discount'));

        return $line;
    }
}
