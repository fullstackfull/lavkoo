<?php

namespace App\Services\Payments;

use App\Models\Cart;

/** The price and the discount of a unit each line of a basket had when its payment started: the order of a paid payment is written at these, whatever the product costs by then. */
final class PricesAPaymentStartedWith
{
    public const KEPT_WITH_A_PAYMENT_AS = 'line_prices';

    /**
     * @param iterable<array<string, mixed>> $vendorWiseCartList
     * @return list<array{line: int, product: int, price: float, discount: float}>
     */
    public static function ofTheBasket(iterable $vendorWiseCartList): array
    {
        return collect($vendorWiseCartList)
            ->flatMap(static fn (array $group): iterable => $group['cart_list'] ?? [])
            ->filter(static fn (mixed $line): bool => $line instanceof Cart && $line->product !== null)
            ->map(static fn (Cart $line): array => [
                'line' => (int) $line->id,
                'product' => (int) $line->product_id,
                'price' => (float) $line->price,
                'discount' => (float) getProductPriceByType(product: $line->product, type: 'discounted_amount', result: 'value', price: $line->price),
            ])
            ->values()
            ->all();
    }

    /** @param list<array{line: int, product: int, price: float, discount: float}> $lines none for a payment that kept none */
    public function __construct(private readonly array $lines)
    {
    }

    public function priceOfLine(int $line): ?float
    {
        $kept = collect($this->lines)->firstWhere('line', $line);

        return $kept === null ? null : (float) $kept['price'];
    }

    public function discountOfAUnit(int $product, float $price): ?float
    {
        $kept = collect($this->lines)->first(static fn (array $line): bool => $line['product'] === $product && abs($line['price'] - $price) < 0.000001);

        return $kept === null ? null : (float) $kept['discount'];
    }
}
