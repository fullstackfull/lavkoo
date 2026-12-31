<?php

namespace App\Services\Refund;

use App\Models\OrderDetail;
use App\Models\RefundRequest;
use App\Services\Platform\Policy;
use App\Services\Storefront\StorefrontCurrency;
use App\Utils\OrderManager;
use Illuminate\Support\Collection;

/**
 * One order line given back a few pieces at a time: how many are left to ask for, what they are worth, and which of the line's points go with them.
 *
 * The worth of the pieces is cut on a running total of the line, to the coin of the order's currency, and the last piece ends on that total. However a line of three
 * is asked back, the three together are exactly what the line gives back at once, with its tax and its shares of the coupon and the discounts in it.
 *
 * A piece that was refused counts as asked for, as a refused line always has: what is said against a refusal is said on that request.
 */
final class PiecesOfALine
{
    /** The name of the switch on the page of operating rules. */
    public const RULE = 'sent_back_by_the_piece';

    public function __construct(private readonly StorefrontCurrency $currencies)
    {
    }

    public static function mayBeSplit(): bool
    {
        return (bool) app(Policy::class)->get(self::RULE);
    }

    /** How many pieces of the line nobody has asked back yet. */
    public function left(OrderDetail $line): int
    {
        if ((int) $line->refund_request === 0) {
            return (int) $line->qty;
        }

        $requests = self::mayBeSplit() ? $this->requestsOf($line) : new Collection();

        return $requests->isEmpty() ? 0 : max(0, (int) $line->qty - $this->askedIn(line: $line, requests: $requests));
    }

    /** What the next pieces of the line give back, in the amounts the order is stored in. */
    public function worthOfTheNext(OrderDetail $line, int $quantity): float
    {
        $before = (int) $line->qty - $this->left($line);

        return $this->worthOf(line: $line, first: $before, quantity: $quantity);
    }

    /** @return list<float> what one, two, three and more of the pieces that are left give back */
    public function worthOfEachNumber(OrderDetail $line): array
    {
        $left = $this->left($line);
        $before = (int) $line->qty - $left;
        $whole = $this->wholeWorth($line);

        return array_map(fn (int $quantity): float => $this->share(line: $line, whole: $whole, upTo: $before + $quantity) - $this->share(line: $line, whole: $whole, upTo: $before), $left > 0 ? range(1, $left) : []);
    }

    /**
     * The points of the line that go back with one request: all of them for a request of the whole line, and otherwise its part of them in whole points.
     *
     * @param object|array<string, mixed> $refund
     */
    public function pointsOf(object|array $refund, float $pointsOfTheLine): float
    {
        $quantity = $refund['quantity'] ?? null;
        if ($quantity === null || $pointsOfTheLine <= 0) {
            return $pointsOfTheLine;
        }

        $line = OrderDetail::query()->find($refund['order_details_id']);
        if ($line === null || (int) $line->qty <= (int) $quantity) {
            return $pointsOfTheLine;
        }

        $before = $this->askedIn(line: $line, requests: $this->requestsOf($line)->where('id', '<', $refund['id']));
        $upTo = static fn (int $pieces): float => $pieces >= (int) $line->qty ? $pointsOfTheLine : floor($pointsOfTheLine * $pieces / (int) $line->qty);

        return $upTo($before + (int) $quantity) - $upTo($before);
    }

    private function worthOf(OrderDetail $line, int $first, int $quantity): float
    {
        $whole = $this->wholeWorth($line);

        return $this->share(line: $line, whole: $whole, upTo: $first + $quantity) - $this->share(line: $line, whole: $whole, upTo: $first);
    }

    private function wholeWorth(OrderDetail $line): float
    {
        return (float) OrderManager::getRefundDetailsForSingleOrderDetails(orderDetailsId: $line->id)['total_refundable_amount'];
    }

    /** What the first pieces of the line give back together. An amount is cut where the money it is shown in has its last coin, and kept in the money it is stored in. */
    private function share(OrderDetail $line, float $whole, int $upTo): float
    {
        if ($upTo < 1 || $upTo >= (int) $line->qty) {
            return $upTo < 1 ? 0.0 : $whole;
        }

        return $this->currencies->withinOrderCurrency(order: $line->order, callback: function () use ($line, $whole, $upTo): float {
            $rate = (float) defaultCurrencyRate() ?: 1.0;

            return round($whole * $rate * $upTo / (int) $line->qty, $this->currencies->decimalsKeptIn(getCurrencyCode())) / $rate;
        });
    }

    /** @return Collection<int, RefundRequest> */
    private function requestsOf(OrderDetail $line): Collection
    {
        return RefundRequest::query()->withoutGlobalScopes()->where('order_details_id', $line->id)->orderBy('id')->get();
    }

    /**
     * A request that names no number is of the whole line.
     *
     * @param Collection<int, RefundRequest> $requests
     */
    private function askedIn(OrderDetail $line, Collection $requests): int
    {
        return $requests->contains(static fn (RefundRequest $request): bool => $request->quantity === null) ? (int) $line->qty : (int) $requests->sum('quantity');
    }
}
