<?php

namespace App\Services\Catalog\Works;

use App\Models\Product;
use App\Models\ProductWork;
use App\Models\ProductWorkLine;
use App\Services\Catalogue\PostedProductFigures;

/**
 * New prices for many products: by a share, by an amount, or one price for all, rounded as the shop writes its prices.
 *
 * It is worked out in the money the product is shown in, so that a rounded price is round to whoever reads it, and kept in the money its row is kept in.
 * What a product sold in several kinds costs is its own price and the price of every kind, and they move together.
 */
final class WorkOnPrices implements KindOfWork
{
    public const MODES = ['up_percent', 'down_percent', 'up', 'down', 'set'];

    /** `exact` leaves the price as it comes; a figure is the step it is rounded to; `.95` is what it ends with. */
    public const ROUNDING = ['exact', '0.25', '0.5', '1', '5', '10', '.95', '.99'];

    /** The place of the product's own price among those of its kinds. */
    public const ITSELF = '';

    public function do(ProductWork $work, ProductWorkLine $line): array
    {
        $product = $this->lock(line: $line);
        if (!$product) {
            return ['ok' => false, 'reason' => 'bulk_reason_product_not_found'];
        }

        $plan = $this->plan(product: $product, settings: $work->settings);
        if ($plan['reason'] !== null) {
            return ['ok' => false, 'reason' => $plan['reason']];
        }
        $this->write(product: $product, prices: $plan['after']);

        return ['ok' => true, 'change' => ['before' => $plan['before'], 'after' => $plan['after']]];
    }

    public function takeBack(ProductWork $work, ProductWorkLine $line): array
    {
        $product = $this->lock(line: $line);
        if (!$product) {
            return ['ok' => false, 'reason' => 'bulk_reason_product_not_found'];
        }
        if (!$this->areTheSame($this->pricesOf(product: $product), $line->change['after'])) {
            return ['ok' => false, 'reason' => 'it_was_changed_again_since'];
        }
        $this->write(product: $product, prices: $line->change['before']);

        return ['ok' => true];
    }

    /**
     * What the product would cost, before anything is written.
     *
     * @param array{mode: string, value: float|string, rounding: string} $settings
     * @return array{before: array<string, float>, after: array<string, float>, reason: ?string}
     */
    public function plan(Product $product, array $settings): array
    {
        $before = $this->pricesOf(product: $product);
        $after = withinTheMarketOfProduct(product: $product, callback: fn (): array => array_map(
            fn (float $price): float => $this->priceAfter(stored: $price, settings: $settings, decimals: productPriceDecimals($product)),
            $before,
        ));

        return ['before' => $before, 'after' => $after, 'reason' => $this->whyNot(product: $product, after: $after)];
    }

    private function priceAfter(float $stored, array $settings, int $decimals): float
    {
        $value = (float) $settings['value'];
        $shown = (float) usdToDefaultCurrency(amount: $stored);
        $wanted = match ($settings['mode']) {
            'up_percent' => $shown * (1 + $value / 100),
            'down_percent' => $shown * (1 - $value / 100),
            'up' => $shown + $value,
            'down' => $shown - $value,
            default => $value,
        };

        return (float) PostedProductFigures::asStored(converted: currencyConverter(amount: $this->rounded(price: $wanted, how: (string) $settings['rounding'], decimals: $decimals)));
    }

    private function rounded(float $price, string $how, int $decimals): float
    {
        return match (true) {
            $how === '.95', $how === '.99' => ceil(round($price, 3)) - 1 + (float) ('0' . $how),
            is_numeric($how) => round($price / (float) $how) * (float) $how,
            default => round($price, $decimals),
        };
    }

    /** @param array<string, float> $after */
    private function whyNot(Product $product, array $after): ?string
    {
        $discount = (float) $product->discount;

        return match (true) {
            $product->product_type === 'digital' && $product->digitalVariation()->exists() => 'the_prices_of_its_files_are_set_on_its_page',
            min($after) <= 0 => 'bulk_reason_price_would_be_zero_or_less',
            $product->discount_type !== 'percent' && $discount > 0 && $discount >= min($after) => 'bulk_reason_discount_not_below_price',
            default => null,
        };
    }

    /** @return array<string, float> the product's own price, and that of each kind by its name */
    private function pricesOf(Product $product): array
    {
        $kinds = json_decode((string) $product->getRawOriginal('variation'), true);

        return [self::ITSELF => (float) $product->unit_price] + array_map(floatval(...), array_column(is_array($kinds) ? array_filter($kinds, static fn (mixed $kind): bool => isset($kind['type'], $kind['price'])) : [], 'price', 'type'));
    }

    /** @param array<string, float> $prices */
    private function write(Product $product, array $prices): void
    {
        $kinds = json_decode((string) $product->getRawOriginal('variation'), true);
        $product->forceFill(['unit_price' => $prices[self::ITSELF]] + (is_array($kinds) && $kinds !== [] ? [
            'variation' => json_encode(array_map(static fn (array $kind): array => isset($prices[$kind['type'] ?? '']) ? ['price' => $prices[$kind['type']]] + $kind : $kind, $kinds)),
        ] : []))->save();
    }

    private function lock(ProductWorkLine $line): ?Product
    {
        return Product::withoutGlobalScopes()->whereKey($line->product_id)->lockForUpdate()->first();
    }

    /**
     * @param array<string, float> $one
     * @param array<string, float|int> $other
     */
    private function areTheSame(array $one, array $other): bool
    {
        return array_diff_key($one, $other) === [] && array_diff_key($other, $one) === []
            && array_filter($one, static fn (float $price, string $kind): bool => abs($price - $other[$kind]) >= .0005, ARRAY_FILTER_USE_BOTH) === [];
    }
}
