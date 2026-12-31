<?php

namespace App\Services\Wholesale;

use App\Models\Cart;
use Closure;
use Illuminate\Support\Collection;

/** What the goods of a basket have to come to before a member of a group may buy at its prices. A basket without such goods is asked for nothing. */
final readonly class SmallestWholesaleOrder
{
    public function __construct(private WholesaleBuyer $buyer, private WholesalePrices $prices)
    {
    }

    /**
     * Why these lines cannot be ordered yet, or null when they can.
     *
     * @param Closure(): Collection<int, Cart> $chosenLines each with its product and with what is taken off it, read only for a group that asks for a smallest order
     */
    public function refusalOf(Closure $chosenLines): ?string
    {
        $least = (float) $this->buyer->group()?->minimum_order;
        $lines = $least > 0 ? $chosenLines() : collect();
        if (!$lines->contains(fn (Cart $line): bool => $this->prices->ofALine(line: $line) !== null)) {
            return null;
        }

        $goods = $lines->sum(static fn (Cart $line): float => ((float) $line->price - (float) $line->discount) * $line->quantity);

        return $goods + 0.000001 >= $least ? null : strtr(translate('the_smallest_order_at_your_wholesale_prices_is_:amount'), [':amount' => webCurrencyConverter(amount: $least)]);
    }
}
