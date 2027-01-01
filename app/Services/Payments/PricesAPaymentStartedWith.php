<?php

namespace App\Services\Payments;

use App\Models\Cart;
use App\Services\Wholesale\PriceOfAGroup;
use App\Services\Wholesale\WholesalePrices;
use App\Utils\CartManager;

/** The price and the discount of a unit each line of a basket had when its payment started: the order of a paid payment is written at these, whatever the product costs by then. */
final class PricesAPaymentStartedWith
{
    public const KEPT_WITH_A_PAYMENT_AS = 'line_prices';

    /**
     * @param iterable<array<string, mixed>> $vendorWiseCartList
     * @return list<array{line: int, product: int, price: float, discount: float, variant?: string, quantity?: int, wholesale?: array<string, mixed>}> the last three of a line
     *                                                                                                                                              sold at the price of a group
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
                'discount' => CartManager::discountOfTheProduct(line: $line),
            ] + self::soldByARule(line: $line))
            ->values()
            ->all();
    }

    /** @return array{}|array{variant: string, quantity: int, wholesale: array<string, mixed>} */
    private static function soldByARule(Cart $line): array
    {
        $rule = app(WholesalePrices::class)->ofALine(line: $line);

        return $rule === null ? [] : ['variant' => (string) $line->variant, 'quantity' => (int) $line->quantity, 'wholesale' => $rule->toArray()];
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

    public function hasLine(int $line): bool
    {
        return collect($this->lines)->contains('line', $line);
    }

    /** The rule a line was sold by, or null for one that was sold at the price of everybody. */
    public function wholesaleOfLine(int $line): ?PriceOfAGroup
    {
        return PriceOfAGroup::readBack(kept: collect($this->lines)->firstWhere('line', $line)['wholesale'] ?? null);
    }

    /** A line at the price of a group is told from another of the same product by its kind and its units, which its price hangs on. */
    public function discountOfAUnit(int $product, float $price, ?string $variant = null, int $quantity = 1): ?float
    {
        $ofTheProduct = collect($this->lines)->filter(static fn (array $line): bool => $line['product'] === $product && abs($line['price'] - $price) < 0.000001);
        $kept = $ofTheProduct->first(static fn (array $line): bool => isset($line['wholesale']) && $line['variant'] === (string) $variant && $line['quantity'] === $quantity)
            ?? $ofTheProduct->first(static fn (array $line): bool => !isset($line['wholesale']));

        return $kept === null ? null : (float) $kept['discount'];
    }
}
