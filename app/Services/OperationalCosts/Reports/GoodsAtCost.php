<?php

namespace App\Services\OperationalCosts\Reports;

use App\Models\InventoryCostLayer;
use App\Models\Product;
use App\Services\Fulfillment\Support\CurrencyCode;
use App\Services\Fulfillment\Support\ProviderCurrency;
use App\Services\OperationalCosts\Support\Money;
use App\Services\Storefront\StorefrontCurrency;
use Illuminate\Support\Collection;

/**
 * The goods behind the cost layers, as a person knows them: the product with its picture, and what it sells for beside what it cost. And the goods nobody told the cost of.
 *
 * The price is the product's own, or its variant's, in the money of the market it is sold in and before any discount. It is set beside the cost only when both are in one currency:
 * no rate is applied here, because none of the page's figures is made of the difference.
 */
class GoodsAtCost
{
    public function __construct(private readonly StorefrontCurrency $currencies, private readonly ProviderCurrency $storeCurrency)
    {
    }

    /**
     * @param iterable<object> $rows whatever names a product by its `product_id`
     * @return Collection<int, Product> by id; a product that is gone, or that the reader may not see, is not among them
     */
    public function of(iterable $rows): Collection
    {
        return Product::query()->whereIn('id', Collection::make($rows)->pluck('product_id')->filter()->unique()->values())->get()->keyBy('id');
    }

    public function besideThePrice(InventoryCostLayer $layer, ?Product $product): CostBesidePrice
    {
        $cost = Money::of($layer->unit_cost);
        $stored = $product === null ? null : $this->storedPrice(product: $product, variantKey: (string) $layer->variant_key);
        if ($stored === null) {
            return new CostBesidePrice(cost: $cost, landed: Money::of($layer->landed_unit_cost ?? 0), price: null);
        }

        $asked = CurrencyCode::canonical($layer->currency);
        $price = withinTheMarketOfProduct(product: $product, callback: fn (): ?float => match (true) {
            $this->currencies->currencyCodeInForce() !== null => CurrencyCode::canonical($this->currencies->currencyCodeInForce()) === $asked ? usdToDefaultCurrency(amount: $stored) : null,
            default => $this->storeCurrency->code() === $asked ? $this->storeCurrency->fromStored($stored) : null,
        });

        return new CostBesidePrice(cost: $cost, landed: Money::of($layer->landed_unit_cost ?? 0), price: $price > 0 ? Money::of($price) : null);
    }

    /**
     * The platform's own goods that stand in stock and have no cost at all: no open layer anywhere, and no purchase price on the product, which is what an estimate falls back to.
     *
     * @return array{count: int, first: Collection<int, Product>} how many, and those with the most units
     */
    public function withoutACost(int $first): array
    {
        $goods = Product::query()->where('added_by', 'admin')->where('product_type', 'physical')->where('current_stock', '>', 0)
            ->where(static fn ($query) => $query->whereNull('purchase_price')->orWhere('purchase_price', '<=', 0))
            ->whereNotIn('id', InventoryCostLayer::query()->where('status', InventoryCostLayer::OPEN)->where('quantity_remaining', '>', 0)->select('product_id'));

        return ['count' => (clone $goods)->count(), 'first' => $goods->orderByDesc('current_stock')->orderBy('id')->limit($first)->get()];
    }

    private function storedPrice(Product $product, string $variantKey): string|int|float|null
    {
        if ($variantKey === '') {
            return $product->unit_price;
        }

        $variants = is_array($product->variation) ? $product->variation : json_decode((string) $product->variation, true);

        return collect($variants)->firstWhere('type', $variantKey)['price'] ?? null;
    }
}
