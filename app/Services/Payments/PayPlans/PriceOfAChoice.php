<?php

namespace App\Services\Payments\PayPlans;

use App\Models\Color;
use App\Models\DigitalProductVariation;
use App\Models\Product;
use App\Services\Checkout\WholeCoins;

/**
 * What a product costs as it is chosen: its variant, as often as it is taken, after its discount. It is worked out as
 * {@see \App\Http\Controllers\Web\CartController::getVariantPrice()} works out the price the page shows; a test holds the two together.
 */
final class PriceOfAChoice
{
    private const MOST_PIECES = 100000;

    /**
     * @param array<string, mixed> $chosen the choices by the names the form of a product sends them under: `color`, each `choice_…`, `variant_key` of a digital
     *     product and `quantity`; or the finished name of the variant in `variant`, as the app knows it
     * @return float|null in the money the shop keeps its prices in; null where there is no such variant, or nothing to pay
     */
    public function of(Product $product, array $chosen): ?float
    {
        $unit = $this->unitPriceOf(product: $product, chosen: $chosen);
        if ($unit === null) {
            return null;
        }

        $quantity = min(max((int) ($chosen['quantity'] ?? 1), 1), self::MOST_PIECES);
        $discount = (float) getProductPriceByType(product: $product, type: 'discounted_amount', result: 'value', price: $unit);
        $price = $unit * $quantity - WholeCoins::of(amount: $discount * $quantity);

        return $price > 0 ? $price : null;
    }

    /** @param array<string, mixed> $chosen */
    private function unitPriceOf(Product $product, array $chosen): ?float
    {
        if ($product->product_type === 'digital' && filled($chosen['variant_key'] ?? null)) {
            $price = DigitalProductVariation::query()->where(['product_id' => $product->id, 'variant_key' => (string) $chosen['variant_key']])->value('price');

            return $price === null ? null : (float) $price;
        }

        $variant = filled($chosen['variant'] ?? null) ? (string) $chosen['variant'] : $this->variantOf(product: $product, chosen: $chosen);
        if ($variant === '') {
            return (float) $product->unit_price;
        }
        foreach (json_decode($product->variation ?? '[]') ?: [] as $variation) {
            if ($variation->type === $variant) {
                return (float) $variation->price;
            }
        }

        return null;
    }

    /** @param array<string, mixed> $chosen */
    private function variantOf(Product $product, array $chosen): string
    {
        $parts = filled($chosen['color'] ?? null) ? [(string) Color::query()->where('code', (string) $chosen['color'])->value('name')] : [];
        foreach (json_decode($product->choice_options ?? '[]') ?: [] as $choice) {
            $option = $chosen[$choice->name] ?? '';
            $parts[] = str_replace(' ', '', is_scalar($option) ? (string) $option : '');
        }

        return implode('-', array_filter($parts, static fn (string $part): bool => $part !== ''));
    }
}
