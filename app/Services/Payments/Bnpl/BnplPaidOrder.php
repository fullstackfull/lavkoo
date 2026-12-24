<?php

namespace App\Services\Payments\Bnpl;

use App\Enums\Bnpl\Operation;
use App\Models\BnplPaymentAttempt;
use App\Models\Order;
use App\Services\Storefront\StorefrontCurrency;
use Brick\Math\BigDecimal;
use Illuminate\Support\Collection;

/**
 * An order that was paid later, the promise that pays for it, and every order that shares the promise (D2-09).
 *
 * A cart becomes one order per seller and is paid once, so one promise can pay for several orders and every amount here is the promise's.
 *
 * What may be done with it is answered in this one place for both who ask: the order page, which offers only what is possible, and
 * {@see BnplOrderDesk}, which refuses the rest. How much may be moved is judged once more, under a lock, by {@see BnplSettlement}; what is
 * added here is what only the orders know.
 */
final readonly class BnplPaidOrder
{
    /** `orders.order_status` of an order that will not be delivered. */
    public const CANCELLED = 'canceled';

    /** The statuses of an order nothing leaves the shop for. */
    public const DOES_NOT_GO_OUT = [self::CANCELLED, 'returned', 'failed'];

    /** @param Collection<int, Order> $orders every order the promise pays for, this one included */
    public function __construct(
        public Order $order,
        public BnplPaymentAttempt $promise,
        public Collection $orders,
    ) {
    }

    /** Money is taken for goods that go out. A cancelled order takes none, however much of the promise is left for the orders beside it. */
    public function mayBeCaptured(): bool
    {
        return !$this->isCancelled()
            && $this->promise->statusEnum()->isCapturable()
            && !$this->promise->hasUnanswered(Operation::Cancel)
            && $this->isSomething($this->promise->capturableRemainder());
    }

    /** Is there a part of the promise left that nobody is being asked about? Whether it may be given up is {@see BnplOrderDesk::mayGiveUp()}'s. */
    public function hasSomethingToGiveUp(): bool
    {
        return $this->promise->hasSomethingToGiveUp()
            && !$this->promise->hasUnanswered(Operation::Capture)
            && !$this->promise->hasUnanswered(Operation::Cancel);
    }

    public function mayBeRefunded(): bool
    {
        return $this->isSomething($this->promise->refundableRemainder());
    }

    public function isCancelled(): bool
    {
        return $this->order->order_status === self::CANCELLED;
    }

    public function everyOrderIsCancelled(): bool
    {
        return $this->orders->isNotEmpty() && $this->orders->every(static fn (Order $order): bool => $order->order_status === self::CANCELLED);
    }

    /** @return Collection<int, Order> the orders of the same cart, which the same promise pays for */
    public function othersOfTheSamePromise(): Collection
    {
        return $this->orders->reject(fn (Order $order): bool => $order->id === $this->order->id)->values();
    }

    /** The smallest amount the money of the promise has, which is what a form asks for an amount in steps of. */
    public function smallestAmount(): string
    {
        return (string) BigDecimal::ofUnscaledValue(1, app(StorefrontCurrency::class)->decimalsOf((string) $this->promise->authorised_currency));
    }

    private function isSomething(string $amount): bool
    {
        return BigDecimal::of($amount)->isPositive();
    }
}
