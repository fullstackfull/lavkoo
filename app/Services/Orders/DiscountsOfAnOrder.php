<?php

namespace App\Services\Orders;

use App\Services\OperationalCosts\Support\Money;
use Illuminate\Support\Collection;

/**
 * What was taken off a whole order, on its goods line by line and on its delivery, as the basket counted it: a coupon and what an invitation gives lie on
 * the goods, in the shares of what each line cost after its own discount, and so does what a cashier takes off a counter sale. A delivery that is free over
 * an amount is taken off the delivery and off no goods.
 */
final readonly class DiscountsOfAnOrder
{
    private const A_COUNTER_SALE = 'POS';

    private const A_PERCENTAGE = 'percent';

    /** @param array<int, Money> $offTheLines by the number of the line */
    private function __construct(public array $offTheLines, public Money $offTheDelivery)
    {
    }

    /** @param Collection<int, object> $details the lines of the order, in the money the order is stored in */
    public static function of(object $order, Collection $details): self
    {
        $cost = $details->mapWithKeys(static fn (object $line): array => [(int) $line->id => self::costOf(line: $line)])->all();
        $goods = Money::sum($cost);
        $coupon = Money::of($order->discount_amount ?? 0);
        $extra = Money::of($order->extra_discount ?? 0);
        $isOffTheGoods = ($order->order_type ?? '') === self::A_COUNTER_SALE;
        $byTheCashier = match (true) {
            !$isOffTheGoods => Money::zero(),
            ($order->extra_discount_type ?? '') === self::A_PERCENTAGE => $goods->minus($coupon)->percent($extra),
            default => $extra,
        };
        $wanted = $coupon->plus($byTheCashier)->plus($order->refer_and_earn_discount ?? 0);
        $onTheGoods = $wanted->min($goods)->max(Money::zero());

        return new self(
            offTheLines: $cost === [] ? [] : array_combine(array_keys($cost), $onTheGoods->allocate(array_values($cost))),
            offTheDelivery: $wanted->minus($onTheGoods)->plus($isOffTheGoods ? 0 : $extra),
        );
    }

    /** What the units of a line cost after the discount of the line itself. */
    public static function costOf(object $line): Money
    {
        return Money::of($line->price ?? 0)->times((int) $line->qty)->minus($line->discount ?? 0);
    }

    public function offTheLine(int $line): Money
    {
        return $this->offTheLines[$line] ?? Money::zero();
    }

    public function whole(): Money
    {
        return Money::sum($this->offTheLines)->plus($this->offTheDelivery);
    }
}
